<?php
/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * \file    htdocs/custom/mmicommon/scripts/mmicommon_core_patches.php
 * \ingroup mmicommon
 * \brief   Inventaire, controle et application des patchs coeur requis par les modules MMI.
 *
 * Chaque module MMI qui ne peut pas fonctionner sans modifier le coeur de Dolibarr
 * declare ses diffs dans <module>/patches/core/htdocs/.../<fichier>.patch (format
 * git diff, chemins a/htdocs/... b/htdocs/...). Les patchs sont fournis comme
 * reference : ils ne sont pas appliques par l'administration du module.
 *
 * Ce script les retrouve, dit pour chacun s'il est deja applique sur l'instance
 * (APPLIQUE), s'il peut l'etre (A_APPLIQUER) ou s'il a divergé (CONFLIT), et
 * permet de les appliquer.
 *
 * Usage :
 *   php mmicommon_core_patches.php --check          # etat, code retour 0 si tout est applique
 *   php mmicommon_core_patches.php --list           # liste des modules et de leurs patchs
 *   php mmicommon_core_patches.php --apply          # applique les patchs A_APPLIQUER
 *   php mmicommon_core_patches.php --apply --dry-run
 *   php mmicommon_core_patches.php --module=mmiproduct
 *   php mmicommon_core_patches.php --json
 *   php mmicommon_core_patches.php --root=/chemin/vers/dolibarr
 *
 * Codes retour : 0 = tout est applique (ou l'a ete), 1 = il reste des patchs
 * non appliques ou en conflit, 2 = erreur d'usage / d'environnement.
 */

if (PHP_SAPI !== 'cli') {
	die("Ce script ne s'execute qu'en ligne de commande.\n");
}

$options = parseArgs($argv);

if (isset($options['help'])) {
	echo usage();
	exit(0);
}

$root = isset($options['root']) ? rtrim($options['root'], '/') : dirname(__DIR__, 4);
if (!is_dir($root.'/htdocs/custom')) {
	fwrite(STDERR, "Racine Dolibarr invalide (htdocs/custom introuvable) : ".$root."\n");
	exit(2);
}

$tool = patchTool($root);
$version = isset($options['version']) ? (string) $options['version'] : dolibarrMajorMinor($root);
$patches = discoverPatches($root, isset($options['module']) ? $options['module'] : '', $version);

if (empty($patches)) {
	echo "Aucun patch coeur declare par les modules MMI (".$root.").\n";
	exit(0);
}

foreach ($patches as &$p) {
	$p['state'] = patchState($p, $root, $tool);
}
unset($p);

$applied = applyIfAsked($patches, $root, $tool, isset($options['apply']), isset($options['dry-run']));

if (isset($options['json'])) {
	echo json_encode(array(
		'root' => $root,
		'tool' => $tool,
		'patches' => array_map(function ($p) {
			return array('module' => $p['module'], 'target' => $p['target'], 'state' => $p['state']);
		}, $patches),
		'summary' => summarize($patches),
	), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
} else {
	printReport($patches, $root, $tool, $applied, isset($options['apply']), isset($options['dry-run']));
}

$summary = summarize($patches);
exit(($summary['a_appliquer'] === 0 && $summary['conflit'] === 0) ? 0 : 1);

// ---------------------------------------------------------------------------

function usage()
{
	return <<<TXT
Inventaire, controle et application des patchs coeur des modules MMI.

  --check            etat des patchs (defaut) ; code retour 0 si tout est applique
  --list             liste les modules et leurs patchs
  --apply            applique les patchs A_APPLIQUER (les CONFLIT ne sont pas touches)
  --dry-run          avec --apply : montre ce qui serait fait, n'ecrit rien
  --module=SLUG      restreint a un module (ex. --module=mmiproduct)
  --version=X.Y      version Dolibarr dont on prend les patchs (defaut : lue dans htdocs/filefunc.inc.php, ex. 20.0)
  --root=DIR         racine Dolibarr (defaut : deduite de l'emplacement du script)
  --json             sortie JSON
  --help             cette aide

TXT;
}

function parseArgs($argv)
{
	$out = array();
	foreach (array_slice($argv, 1) as $a) {
		if (substr($a, 0, 2) !== '--') {
			continue;
		}
		$kv = explode('=', substr($a, 2), 2);
		$k = $kv[0];
		$out[$k] = isset($kv[1]) ? $kv[1] : true;
	}
	return $out;
}

/**
 * Outil utilise pour tester/appliquer : git apply si l'instance est un depot git
 * (cas du fork), sinon GNU patch.
 */
function patchTool($root)
{
	if (is_dir($root.'/.git') || is_file($root.'/.git')) {
		return 'git';
	}
	return 'patch';
}

function dolibarrMajorMinor($root)
{
	$f = $root.'/htdocs/filefunc.inc.php';
	if (is_file($f)) {
		$txt = @file_get_contents($f);
		if (preg_match("/define\('DOL_VERSION',\s*'([0-9]+\.[0-9]+)/", $txt, $m)) {
			return $m[1];
		}
	}
	return '';
}

/**
 * Patchs declares pour une version Dolibarr.
 * Convention : <module>/patches/core/<X.Y>/htdocs/.../<fichier>.patch.
 * Ancien format (compat) : <module>/patches/core/htdocs/... = version du fork (20.0).
 */
function discoverPatches($root, $moduleFilter, $version = '')
{
	$patches = array();
	$custom = $root.'/htdocs/custom';
	foreach (glob($custom.'/*/patches/core', GLOB_ONLYDIR) as $base) {
		$module = basename(dirname(dirname($base)));
		if ($moduleFilter !== '' && $module !== $moduleFilter) {
			continue;
		}
		// Dossiers candidats : <version>/ en priorite, puis le format historique si la
		// version demandee est celle du fork (20.0).
		$roots = array();
		if ($version !== '' && is_dir($base.'/'.$version)) {
			$roots[] = $base.'/'.$version;
		}
		if (is_dir($base.'/htdocs')) {
			$roots[] = $base;
		}
		foreach ($roots as $r) {
			$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($r, FilesystemIterator::SKIP_DOTS));
			foreach ($it as $file) {
				if (!preg_match('/\.patch$/', $file->getFilename())) {
					continue;
				}
				$full = $file->getPathname();
				$target = ltrim(substr($full, strlen($r)), '/');
				if (!preg_match('#^htdocs/#', $target)) {
					continue;
				}
				$target = preg_replace('/\.patch$/', '', $target);
				$patches[] = array(
					'module' => $module,
					'file' => $full,
					'target' => $target,
					'state' => '?',
				);
			}
		}
	}
	usort($patches, function ($a, $b) {
		return strcmp($a['module'].'/'.$a['target'], $b['module'].'/'.$b['target']);
	});
	return $patches;
}

/**
 * Etat d'un patch sur l'instance : APPLIQUE / A_APPLIQUER / CONFLIT.
 */
function patchState(array $p, $root, $tool)
{
	if (!is_file($root.'/'.$p['target'])) {
		return 'CONFLIT';
	}
	if (runPatch($tool, $root, $p['file'], true, true) === 0) {
		return 'APPLIQUE';
	}
	if (runPatch($tool, $root, $p['file'], true, false) === 0) {
		return 'A_APPLIQUER';
	}
	return 'CONFLIT';
}

/**
 * Lance git apply / patch sur un fichier, en dry-run ou pour de vrai.
 *
 * @param string $tool     'git' | 'patch'
 * @param string $root     racine Dolibarr
 * @param string $file     fichier .patch
 * @param bool   $dryRun   simulation
 * @param bool   $reverse  tester le patch a l'envers (deja applique ?)
 * @return int code retour (0 = succes)
 */
function runPatch($tool, $root, $file, $dryRun, $reverse)
{
	$cmd = array();
	if ($tool === 'git') {
		$cmd[] = 'git';
		$cmd[] = 'apply';
		if ($dryRun) {
			$cmd[] = '--check';
		}
		if ($reverse) {
			$cmd[] = '--reverse';
		}
		$cmd[] = $file;
	} else {
		$cmd[] = 'patch';
		$cmd[] = '-p1';
		$cmd[] = '--batch';
		$cmd[] = '--force';
		$cmd[] = '--silent';
		if ($dryRun) {
			$cmd[] = '--dry-run';
		}
		if ($reverse) {
			$cmd[] = '--reverse';
		}
		$cmd[] = '-i';
		$cmd[] = $file;
	}
	$proc = proc_open($cmd, array(
		0 => array('pipe', 'r'),
		1 => array('pipe', 'w'),
		2 => array('pipe', 'w'),
	), $pipes, $root);
	if (!is_resource($proc)) {
		return 127;
	}
	fclose($pipes[0]);
	stream_get_contents($pipes[1]);
	stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	return proc_close($proc);
}

function applyIfAsked(array &$patches, $root, $tool, $apply, $dryRun)
{
	$done = array();
	if (!$apply) {
		return $done;
	}
	foreach ($patches as &$p) {
		if ($p['state'] !== 'A_APPLIQUER') {
			continue;
		}
		if ($dryRun) {
			$done[] = array('module' => $p['module'], 'target' => $p['target'], 'result' => 'dry-run');
			continue;
		}
		$rc = runPatch($tool, $root, $p['file'], false, false);
		if ($rc === 0) {
			$p['state'] = 'APPLIQUE';
			$done[] = array('module' => $p['module'], 'target' => $p['target'], 'result' => 'applique');
		} else {
			$p['state'] = 'CONFLIT';
			$done[] = array('module' => $p['module'], 'target' => $p['target'], 'result' => 'echec');
		}
	}
	unset($p);
	return $done;
}

function summarize(array $patches)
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

function printReport(array $patches, $root, $tool, array $done, $apply, $dryRun)
{
	echo "Patchs coeur des modules MMI — racine : ".$root." (outil : ".$tool.")\n\n";
	$last = '';
	foreach ($patches as $p) {
		if ($p['module'] !== $last) {
			echo $p['module']."\n";
			$last = $p['module'];
		}
		printf("  %-12s %s\n", $p['state'], $p['target']);
	}
	$s = summarize($patches);
	echo "\n";
	if ($apply) {
		$msg = $dryRun ? "simulation (dry-run) de --apply" : "application (--apply)";
		$ok = 0;
		foreach ($done as $d) {
			if ($d['result'] === 'applique' || $d['result'] === 'dry-run') {
				$ok++;
			}
		}
		echo "{$msg} : {$ok} patch(s) traite(s)\n";
	}
	printf(
		"Resume : %d patchs — %d applique(s), %d a appliquer, %d conflit(s)\n",
		$s['total'], $s['applique'], $s['a_appliquer'], $s['conflit']
	);
}
