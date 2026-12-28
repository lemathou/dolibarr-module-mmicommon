<?php
/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * \file    htdocs/custom/mmicommon/scripts/mmicommon_sync_base.php
 * \ingroup mmicommon
 * \brief   Remet en conformite la base d'un env avec les descripteurs des modules MMI.
 *
 * Pour chaque module MMI actif (custom/mmi* et tout module qui charge
 * mmicommon/lib/mmi_parameters.lib.php) :
 *  - insere les constantes manquantes declarees dans core/parameters.inc.php (insert_const) ;
 *  - droits si 0 (insert_permissions) ; menus si 0 (insert_menus) ;
 *  - hooks/tabs si ecart (delete_module_parts+insert_module_parts / delete_tabs+insert_tabs).
 * Ne touche ni aux tables ni aux donnees ni aux droits deja attribues.
 *
 * Usage :
 *   php mmicommon_sync_base.php --check     # diagnostic, rc 0 si conforme
 *   php mmicommon_sync_base.php --apply     # resynchronise
 *   php mmicommon_sync_base.php [--root=DIR] [--module=SLUG]
 */

if (PHP_SAPI !== 'cli') {
	die("Ce script ne s'execute qu'en ligne de commande.\n");
}

$opts = getopt('', array('check', 'apply', 'module:', 'root:', 'help'));
if (isset($opts['help'])) {
	echo "Usage: php mmicommon_sync_base.php (--check|--apply) [--module=SLUG] [--root=DIR]\n";
	exit(0);
}
$apply = isset($opts['apply']);
$moduleFilter = isset($opts['module']) ? (string) $opts['module'] : '';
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
require_once dirname(__DIR__).'/lib/mmi_parameters.lib.php';
global $db, $conf;

function sync_get_const($db, $name)
{
	$r = $db->query("SELECT value FROM ".MAIN_DB_PREFIX."const WHERE name='".$db->escape($name)."' AND entity=1");
	$o = $r ? $db->fetch_object($r) : null;
	return $o ? (string) $o->value : null;
}

$drift = 0;
$dirs = glob($root.'/htdocs/custom/mmi*', GLOB_ONLYDIR);
foreach (glob($root.'/htdocs/custom/*', GLOB_ONLYDIR) as $d) {
	if (in_array($d, $dirs, true)) {
		continue;
	}
	foreach (glob($d.'/core/modules/mod*.class.php') as $mf) {
		$txt = (string) @file_get_contents($mf);
		if (strpos($txt, 'mmi_parameters_merge_const') !== false || strpos($txt, 'mmicommon/lib/mmi_parameters.lib.php') !== false) {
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
	if (!$files) {
		continue;
	}
	$classFile = $files[0];
	$class = basename($classFile, '.class.php');
	require_once $classFile;
	if (!class_exists($class)) {
		continue;
	}
	$m = new $class($db);
	$constName = !empty($m->const_name) ? $m->const_name : 'MAIN_MODULE_'.strtoupper(preg_replace('/^mod/i', '', $class));
	$act = sync_get_const($db, $constName);
	if ($act === null || $act === '0') {
		continue;
	}

	// 1) constantes declarees manquantes
	$pf = $dir.'/core/parameters.inc.php';
	if (is_file($pf)) {
		$arrayofparameters = array();
		require $pf;
		$m->const = mmi_parameters_merge_const($m->const, $arrayofparameters);
	}
	$missingConst = array();
	foreach ((array) $m->const as $c) {
		$n = is_array($c) ? (string) $c[0] : (string) $c;
		if ($n === '') {
			continue;
		}
		if (sync_get_const($db, $n) === null) {
			$missingConst[] = $n;
		}
	}

	// 2) droits / menus absents
	$rc = !empty($m->rights_class) ? $m->rights_class : strtolower($m->name);
	$missingRights = false;
	if (!empty($m->rights_class) && !empty($m->rights)) {
		$r = $db->query("SELECT COUNT(*) c FROM ".MAIN_DB_PREFIX."rights_def WHERE module='".$db->escape($rc)."' AND entity=1");
		$x = $r ? $db->fetch_object($r) : null;
		$missingRights = (!$x || (int) $x->c === 0);
	}
	$missingMenus = false;
	if (!empty($m->menu)) {
		$r = $db->query("SELECT COUNT(*) c FROM ".MAIN_DB_PREFIX."menu WHERE module='".$db->escape($rc)."'");
		$x = $r ? $db->fetch_object($r) : null;
		$missingMenus = (!$x || (int) $x->c === 0);
	}

	// 3) hooks / tabs : ecart descripteur vs base
	$parts = (array) $m->module_parts;
	$hooks = isset($parts['hooks']) ? $parts['hooks'] : array();
	if (is_array($hooks) && isset($hooks['data'])) {
		$hooks = $hooks['data'];
	}
	$expH = array();
	foreach ((array) $hooks as $h) {
		if (is_string($h) && $h !== '' && $h !== 'entity') {
			$expH[] = $h;
		}
	}
	sort($expH);
	$expH = array_values(array_unique($expH));
	$raw = sync_get_const($db, $constName.'_HOOKS');
	$stH = array();
	if ($raw !== null && $raw !== '') {
		$dec = json_decode($raw, true);
		$stH = is_array($dec)
			? array_values(array_filter($dec, 'is_string'))
			: array_values(array_filter(array_map('trim', explode(',', $raw))));
		sort($stH);
		$stH = array_values(array_unique($stH));
	}
	$dh = array_values(array_diff($expH, $stH));

	$expT = array();
	foreach ((array) $m->tabs as $t) {
		if (is_array($t) && isset($t['data'])) {
			$t = $t['data'];
		}
		if (is_string($t) && $t !== '') {
			$expT[] = $t;
		}
	}
	sort($expT);
	$expT = array_values(array_unique($expT));
	$stT = array();
	$r = $db->query("SELECT value FROM ".MAIN_DB_PREFIX."const WHERE name LIKE '".$db->escape($constName)."_TABS_%' AND entity=1");
	while ($r && ($o = $db->fetch_object($r))) {
		if ((string) $o->value !== '') {
			$stT[] = (string) $o->value;
		}
	}
	sort($stT);
	$stT = array_values(array_unique($stT));
	$dt = array_values(array_diff($expT, $stT));

	if (!$missingConst && !$missingRights && !$missingMenus && !$dh && !$dt) {
		continue;
	}
	$drift++;
	echo $mod.': const='.count($missingConst).' rights='.($missingRights ? 1 : 0).' menus='.($missingMenus ? 1 : 0)
		.' hooks='.count($dh).' tabs='.count($dt)."\n";
	if ($missingConst) {
		echo '   constantes : '.implode(', ', $missingConst)."\n";
	}
	if (!$apply) {
		continue;
	}
	if ($missingConst) {
		$e = $m->insert_const();
		if ($e) {
			echo "   ERR const $e ".$m->error."\n";
		}
	}
	if ($missingRights) {
		$e = $m->insert_permissions(1, null, 1);
		if ($e) {
			echo "   ERR permissions $e ".$m->error."\n";
		}
	}
	if ($missingMenus) {
		$e = $m->insert_menus();
		if ($e) {
			echo "   ERR menus $e ".$m->error."\n";
		}
	}
	if ($dh) {
		$e = (int) $m->delete_module_parts() + (int) $m->insert_module_parts();
		if ($e) {
			echo "   ERR parts $e ".$m->error."\n";
		}
	}
	if ($dt) {
		$e = (int) $m->delete_tabs() + (int) $m->insert_tabs();
		if ($e) {
			echo "   ERR tabs $e ".$m->error."\n";
		}
	}
}

echo ($apply ? "MODE APPLY : " : "MODE CHECK : ").$drift." module(s) en ecart\n";
exit((!$apply && $drift > 0) ? 1 : 0);
