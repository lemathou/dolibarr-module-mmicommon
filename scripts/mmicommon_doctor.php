<?php
/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * \file    htdocs/custom/mmicommon/scripts/mmicommon_doctor.php
 * \ingroup mmicommon
 * \brief   Diagnostic unifie des modules MMI.
 *
 * Agrege les controles disperses (scripts refresh, contrat de module TestKit,
 * patchs coeur) en un seul rapport :
 *  - patchs coeur declares (APPLIQUE / A_APPLIQUER / CONFLIT) ;
 *  - par module MMI : actif, page setup, droits en base, menus en base,
 *    parametres declares absents en base, hooks et onglets descripteur vs base.
 *
 * Usage :
 *   php mmicommon_doctor.php             # rapport, rc 0 si aucun echec
 *   php mmicommon_doctor.php --json
 *   php mmicommon_doctor.php --module=mmicrm
 *   php mmicommon_doctor.php --root=/chemin/dolibarr
 */

if (PHP_SAPI !== 'cli') {
	die("Ce script ne s'execute qu'en ligne de commande.\n");
}

$opts = getopt('', array('check', 'json', 'module:', 'root:', 'help'));
if (isset($opts['help'])) {
	echo "Usage: php mmicommon_doctor.php [--check] [--json] [--module=SLUG] [--root=DIR]\n";
	exit(0);
}
$moduleFilter = isset($opts['module']) ? (string) $opts['module'] : '';
$json = isset($opts['json']);
$root = isset($opts['root']) ? rtrim((string) $opts['root'], '/') : dirname(__DIR__, 4);

if (!is_file($root.'/htdocs/master.inc.php')) {
	fwrite(STDERR, "master.inc.php introuvable sous : ".$root."/htdocs\n");
	exit(2);
}

define('NOREQUIRESOC', '1');
define('NOLOGIN', '1');
define('NOREQUIREMENU', '1');
define('NOREQUIREHTML', '1');
define('NOREQUIREAJAX', '1');
define('NOSESSION', '1');
require_once $root.'/htdocs/master.inc.php';
require_once __DIR__.'/../lib/mmi_parameters.lib.php';
require_once __DIR__.'/../lib/mmi_core_patches.lib.php';

global $db, $conf;

$report = array('patches' => array(), 'modules' => array());
$fails = 0;
$warns = 0;

// ---- Patchs coeur ---------------------------------------------------------
$tool = mmi_core_patches_tool($root);
foreach (mmi_core_patches_discover($root, $moduleFilter) as $p) {
	$p['state'] = mmi_core_patches_state($p, $root, $tool);
	$report['patches'][] = $p;
	if ($p['state'] === 'CONFLIT') {
		$fails++;
	} elseif ($p['state'] === 'A_APPLIQUER') {
		$warns++;
	}
}

// ---- Modules MMI ----------------------------------------------------------
$custom = $root.'/htdocs/custom';
$dirs = glob($custom.'/mmi*', GLOB_ONLYDIR);
// Modules MMI hors prefixe mmi* : ceux qui utilisent le socle mmicommon
// (descripteur appelant mmi_parameters_merge_const, ex. mbietransactions).
foreach (glob($custom.'/*', GLOB_ONLYDIR) as $d) {
	if (in_array($d, $dirs, true) || !is_file($d.'/core/parameters.inc.php')) {
		continue;
	}
	foreach (glob($d.'/core/modules/mod*.class.php') as $mf) {
		if (strpos((string) @file_get_contents($mf), 'mmi_parameters_merge_const') !== false) {
			$dirs[] = $d;
			break;
		}
	}
}
sort($dirs);
foreach ($dirs as $dir) {
	$mod = basename($dir);
	if ($moduleFilter !== '' && $mod !== $moduleFilter) {
		continue;
	}
	$files = glob($dir.'/core/modules/mod*.class.php');
	if (empty($files)) {
		continue;
	}
	$classFile = $files[0];
	$class = basename($classFile, '.class.php');
	require_once $classFile;
	if (!class_exists($class)) {
		continue;
	}
	/** @var object $m */
	try {
		$m = new $class($db);
	} catch (\Throwable $e) {
		$checks = array();
		addCheck($checks, 'descripteur instanciable', false, false, $e->getMessage());
		$report['modules'][] = array('module' => $mod, 'active' => null, 'checks' => $checks);
		$fails++;
		continue;
	}
	$constName = isset($m->const_name) && $m->const_name !== ''
		? (string) $m->const_name
		: 'MAIN_MODULE_'.strtoupper(preg_replace('/^mod/i', '', $class));

	$checks = array();
	addCheck($checks, 'setup.php', is_file($dir.'/admin/setup.php'));

	$active = getConstValue($db, $constName);
	if ($active === null) {
		addCheck($checks, 'module actif', true, true, $constName.' absent (module inactif)');
		$report['modules'][] = array('module' => $mod, 'active' => false, 'checks' => $checks);
		continue;
	}
	$isActive = ((string) $active !== '0' && (string) $active !== '');
	addCheck($checks, 'module actif', $isActive, !$isActive, $isActive ? '' : $constName.' = '.$active);

	// Droits et menus en base
	if (!empty($m->rights_class) && !empty($m->rights)) {
		$res = $db->query('SELECT COUNT(*) AS c FROM '.MAIN_DB_PREFIX."rights_def WHERE module='".$db->escape($m->rights_class)."' AND entity=1");
		$row = $res ? $db->fetch_object($res) : null;
		$c = $row ? (int) $row->c : 0;
		addCheck($checks, 'droits en base', $c > 0, false, $c > 0 ? '' : 'aucun droit dans llx_rights_def pour '.$m->rights_class);
	}
	if (!empty($m->menu)) {
		$rc = !empty($m->rights_class) ? $m->rights_class : strtolower($m->name);
		$res = $db->query('SELECT COUNT(*) AS c FROM '.MAIN_DB_PREFIX."menu WHERE module='".$db->escape($rc)."'");
		$row = $res ? $db->fetch_object($res) : null;
		$c = $row ? (int) $row->c : 0;
		addCheck($checks, 'menus en base', $c > 0, false, $c > 0 ? '' : 'aucun menu dans llx_menu pour '.$rc);
	}

	// Parametres declares absents en base
	$pf = $dir.'/core/parameters.inc.php';
	if (is_file($pf)) {
		$arrayofparameters = array();
		include $pf;
		$params = is_array($arrayofparameters) ? $arrayofparameters : array();
		$missing = array();
		foreach (mmi_parameters_to_const($params) as $param) {
			if (getConstValue($db, $param[0]) === null) {
				$missing[] = $param[0];
			}
		}
		addCheck($checks, 'parametres en base', empty($missing), false, empty($missing) ? '' : count($missing).' absent(s) : '.implode(', ', $missing));
	}

	// Hooks : descripteur vs base
	$expected = expectedHooks($m);
	$stored = storedHooks($db, $constName, (int) $conf->entity);
	$hm = array_values(array_diff($expected, $stored));
	$hs = array_values(array_diff($stored, $expected));
	$hok = empty($hm) && empty($hs);
	addCheck($checks, 'hooks descripteur/base', $hok, false, $hok ? '' : 'manquants ['.implode(',', $hm).'] superflus ['.implode(',', $hs).']');

	// Onglets : descripteur vs base
	$expectedTabs = expectedTabs($m);
	$storedTabs = storedTabs($db, $constName, (int) $conf->entity);
	$tm = array_values(array_diff($expectedTabs, $storedTabs));
	$ts = array_values(array_diff($storedTabs, $expectedTabs));
	$tok = empty($tm) && empty($ts);
	if (!empty($expectedTabs) || !empty($storedTabs)) {
		addCheck($checks, 'onglets descripteur/base', $tok, false, $tok ? '' : 'manquants ['.implode(',', $tm).'] superflus ['.implode(',', $ts).']');
	}

	foreach ($checks as $c) {
		if (!$c['ok']) {
			if ($c['warn']) {
				$warns++;
			} else {
				$fails++;
			}
		}
	}
	$report['modules'][] = array('module' => $mod, 'active' => $isActive, 'checks' => $checks);
}

$summary = array(
	'patchs' => countStates($report['patches']),
	'modules' => count($report['modules']),
	'echecs' => $fails,
	'avertissements' => $warns,
);
$report['summary'] = $summary;

if ($json) {
	echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
	exit($fails > 0 ? 1 : 0);
}

printReport($report);
exit($fails > 0 ? 1 : 0);

// ---------------------------------------------------------------------------

function addCheck(array &$checks, $label, $ok, $warn = false, $detail = '')
{
	$checks[] = array('label' => $label, 'ok' => (bool) $ok, 'warn' => (bool) $warn, 'detail' => (string) $detail);
}

function getConstValue($db, $name)
{
	$res = $db->query('SELECT value FROM '.MAIN_DB_PREFIX."const WHERE name='".$db->escape($name)."' AND entity=1");
	if (!$res) {
		return null;
	}
	$row = $db->fetch_object($res);
	return $row ? (string) $row->value : null;
}

function expectedHooks($m)
{
	$parts = (array) $m->module_parts;
	$hooks = isset($parts['hooks']) ? $parts['hooks'] : array();
	if (is_array($hooks) && isset($hooks['data'])) {
		$hooks = $hooks['data'];
	}
	$out = array();
	foreach ((array) $hooks as $h) {
		if (is_string($h) && $h !== '' && $h !== 'entity') {
			$out[] = $h;
		}
	}
	sort($out);
	return array_values(array_unique($out));
}

function storedHooks($db, $constName, $entity = 1)
{
	$raw = getConstValue($db, $constName.'_HOOKS');
	if ($raw === null || $raw === '') {
		return array();
	}
	$dec = json_decode($raw, true);
	if (is_array($dec)) {
		$dec = array_values(array_filter($dec, 'is_string'));
		sort($dec);
		return array_values(array_unique($dec));
	}
	// Format historique : liste separee par des virgules
	$arr = array_values(array_filter(array_map('trim', explode(',', $raw))));
	sort($arr);
	return array_values(array_unique($arr));
}

function expectedTabs($m)
{
	$out = array();
	foreach ((array) $m->tabs as $tab) {
		if (is_array($tab) && isset($tab['data'])) {
			$tab = $tab['data'];
		}
		if (is_string($tab) && $tab !== '') {
			$out[] = $tab;
		}
	}
	sort($out);
	return array_values(array_unique($out));
}

function storedTabs($db, $constName, $entity = 1)
{
	$out = array();
	$sql = "SELECT value FROM ".MAIN_DB_PREFIX."const";
	$sql .= " WHERE name LIKE '".$db->escape($constName)."_TABS_%'";
	$sql .= " AND entity = ".((int) $entity);
	$res = $db->query($sql);
	while ($res && ($obj = $db->fetch_object($res))) {
		$v = (string) $obj->value;
		if ($v !== '') {
			$out[] = $v;
		}
	}
	sort($out);
	return array_values(array_unique($out));
}

function countStates(array $patches)
{
	$s = array('total' => count($patches), 'applique' => 0, 'a_appliquer' => 0, 'conflit' => 0);
	foreach ($patches as $p) {
		if ($p['state'] === 'APPLIQUE') {
			$s['applique']++;
		} elseif ($p['state'] === 'A_APPLIQUER') {
			$s['a_appliquer']++;
		} else {
			$s['conflit']++;
		}
	}
	return $s;
}

function printReport(array $r)
{
	echo "== Patchs coeur ==\n";
	foreach ($r['patches'] as $p) {
		if ($p['state'] !== 'APPLIQUE') {
			printf("  %-12s %-16s %s\n", $p['state'], $p['module'], $p['target']);
		}
	}
	$ps = $r['summary']['patchs'];
	printf("  %d patchs : %d appliques, %d a appliquer, %d conflits\n\n", $ps['total'], $ps['applique'], $ps['a_appliquer'], $ps['conflit']);

	echo "== Modules MMI ==\n";
	foreach ($r['modules'] as $mod) {
		$bad = array_values(array_filter($mod['checks'], function ($c) {
			return !$c['ok'] && !$c['warn'];
		}));
		$warn = array_values(array_filter($mod['checks'], function ($c) {
			return !$c['ok'] && $c['warn'];
		}));
		if (!$mod['active']) {
			printf("  %-22s INACTIF\n", $mod['module']);
			continue;
		}
		if (empty($bad) && empty($warn)) {
			printf("  %-22s OK\n", $mod['module']);
			continue;
		}
		printf("  %-22s %s\n", $mod['module'], !empty($bad) ? 'ECHEC' : 'AVERTISSEMENT');
		foreach ($bad as $c) {
			echo "      KO    ".$c['label'].($c['detail'] !== '' ? ' : '.$c['detail'] : '')."\n";
		}
		foreach ($warn as $c) {
			echo "      WARN  ".$c['label'].($c['detail'] !== '' ? ' : '.$c['detail'] : '')."\n";
		}
	}
	printf("\nResume : %d modules, %d echec(s), %d avertissement(s)\n", $r['summary']['modules'], $r['summary']['echecs'], $r['summary']['avertissements']);
}
