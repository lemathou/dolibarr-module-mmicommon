<?php
/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * \file    htdocs/custom/mmicommon/lib/mmi_core_patches.lib.php
 * \ingroup mmicommon
 * \brief   Decouverte et etat des patchs coeur declares par les modules MMI.
 *
 * Un module declare ses diffs dans <module>/patches/core/htdocs/.../<fichier>.patch.
 * Utilise par mmicommon/scripts/mmicommon_core_patches.php et mmicommon_doctor.php.
 */

/**
 * Decouvre les patchs declares par les modules (htdocs/custom/<module>/patches/core).
 *
 * @param string $root         Racine Dolibarr
 * @param string $moduleFilter Restreindre a un module ('' = tous)
 * @return array               Liste de {module, file, target}
 */
function mmi_core_patches_discover($root, $moduleFilter = '')
{
	$patches = array();
	$custom = rtrim($root, '/').'/htdocs/custom';
	foreach (glob($custom.'/*/patches/core', GLOB_ONLYDIR) as $base) {
		$module = basename(dirname(dirname($base)));
		if ($moduleFilter !== '' && $module !== $moduleFilter) {
			continue;
		}
		$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
		foreach ($it as $file) {
			if (!preg_match('/\.patch$/', $file->getFilename())) {
				continue;
			}
			$full = $file->getPathname();
			$target = ltrim(substr($full, strlen($base)), '/');
			$target = preg_replace('/\.patch$/', '', $target);
			$patches[] = array('module' => $module, 'file' => $full, 'target' => $target);
		}
	}
	usort($patches, function ($a, $b) {
		return strcmp($a['module'].'/'.$a['target'], $b['module'].'/'.$b['target']);
	});
	return $patches;
}

/**
 * Outil utilise : git apply si l'instance est un depot git, sinon GNU patch.
 *
 * @param string $root Racine Dolibarr
 * @return string      'git' ou 'patch'
 */
function mmi_core_patches_tool($root)
{
	if (is_dir($root.'/.git') || is_file($root.'/.git')) {
		return 'git';
	}
	return 'patch';
}

/**
 * Lance git apply / patch sur un fichier.
 *
 * @param string $tool    'git' | 'patch'
 * @param string $root    Racine Dolibarr
 * @param string $file    Fichier .patch
 * @param bool   $dryRun  Simulation
 * @param bool   $reverse Tester le patch a l'envers (deja applique ?)
 * @return int            Code retour (0 = succes)
 */
function mmi_core_patches_run($tool, $root, $file, $dryRun, $reverse)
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

/**
 * Etat d'un patch sur l'instance : APPLIQUE / A_APPLIQUER / CONFLIT.
 *
 * @param array  $p   Patch (target, file)
 * @param string $root Racine Dolibarr
 * @param string $tool 'git' | 'patch'
 * @return string
 */
function mmi_core_patches_state(array $p, $root, $tool)
{
	if (!is_file($root.'/'.$p['target'])) {
		return 'CONFLIT';
	}
	if (mmi_core_patches_run($tool, $root, $p['file'], true, true) === 0) {
		return 'APPLIQUE';
	}
	if (mmi_core_patches_run($tool, $root, $p['file'], true, false) === 0) {
		return 'A_APPLIQUER';
	}
	return 'CONFLIT';
}
