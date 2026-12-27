<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 * GPL-3.0-or-later
 */

/**
 * Professional ID labels (SIREN, SIRET, NAF-APE...) for French overseas territories.
 *
 * Dolibarr picks the label of a professional ID from the third party country
 * (Translate::transcountry('ProfId2', 'GF') looks for the key "ProfId2GF").
 * Only France (FR) carries SIREN/SIRET/NAF labels in the core lang files, so a
 * third party located in e.g. French Guiana (GF) gets the generic labels
 * "Prof Id 1..6". Overseas territories registered in the INSEE SIRENE register
 * use the same identifiers as mainland France: we copy the FR labels to their
 * country codes, as translation overrides (llx_overwrite_trans), which every
 * Translate instance reads (screens, PDF, cron, API).
 *
 * New Caledonia (NC), French Polynesia (PF) and Wallis-and-Futuna (WF) are
 * deliberately excluded: they have their own registers (RIDET, TAHITI number).
 */

if (!function_exists('mmi_profid_overseas_countries')) {
	/**
	 * Country codes that use the French SIRENE identifiers.
	 * GP, MQ and RE are regions of France in the default country dictionary:
	 * their entries are preventive (no effect unless such a country exists).
	 *
	 * @return string[]
	 */
	function mmi_profid_overseas_countries()
	{
		return array('GF', 'YT', 'BL', 'MF', 'PM', 'GP', 'MQ', 'RE');
	}
}

if (!function_exists('mmi_profid_source_keys')) {
	/**
	 * French translation keys copied to the overseas country codes.
	 * Only ids 1..6 are displayed by Dolibarr (cards, lists, PDF).
	 *
	 * @return string[]
	 */
	function mmi_profid_source_keys()
	{
		$keys = array();
		for ($i = 1; $i <= 6; $i++) {
			$keys[] = 'ProfId'.$i;
			$keys[] = 'ProfId'.$i.'Short';
		}
		return $keys;
	}
}

if (!function_exists('mmi_profid_read_lang_file')) {
	/**
	 * Read the "key=value" lines of a Dolibarr .lang file.
	 *
	 * @param string $file Path to the .lang file
	 * @return array<string,string> key => value (empty if the file is missing)
	 */
	function mmi_profid_read_lang_file($file)
	{
		$out = array();
		if (!is_readable($file)) {
			return $out;
		}
		foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
			if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
				continue;
			}
			list($key, $value) = explode('=', $line, 2);
			$out[trim($key)] = trim($value);
		}
		return $out;
	}
}

if (!function_exists('mmi_profid_build_translations')) {
	/**
	 * Build the overseas translations from the FR ones.
	 *
	 * @param array<string,string> $source    Translations of the language (key => value), must contain ProfId*FR
	 * @param string[]|null        $countries Country codes (default: mmi_profid_overseas_countries())
	 * @return array<string,string> e.g. 'ProfId2GF' => 'Id. prof. 2 (SIRET)'
	 */
	function mmi_profid_build_translations($source, $countries = null)
	{
		if ($countries === null) {
			$countries = mmi_profid_overseas_countries();
		}
		$out = array();
		foreach ($countries as $country) {
			foreach (mmi_profid_source_keys() as $key) {
				if (!isset($source[$key.'FR']) || $source[$key.'FR'] === '') {
					continue;
				}
				$out[$key.$country] = $source[$key.'FR'];
			}
		}
		return $out;
	}
}

if (!function_exists('mmi_profid_langs')) {
	/**
	 * Languages for which the overrides are installed: fr_FR, en_US and the
	 * default language of the instance.
	 *
	 * @param string $defaultlang MAIN_LANG_DEFAULT ('auto' or '' ignored)
	 * @return string[]
	 */
	function mmi_profid_langs($defaultlang = '')
	{
		$langs = array('fr_FR', 'en_US');
		if (preg_match('/^[a-z]{2}_[A-Z]{2}$/', (string) $defaultlang) && !in_array($defaultlang, $langs, true)) {
			$langs[] = $defaultlang;
		}
		return $langs;
	}
}

if (!function_exists('mmi_profid_translations_for_lang')) {
	/**
	 * Overseas translations of one language, read from the core lang file.
	 *
	 * @param string $langcode e.g. fr_FR
	 * @param string $root     Dolibarr document root (DOL_DOCUMENT_ROOT)
	 * @return array<string,string>
	 */
	function mmi_profid_translations_for_lang($langcode, $root)
	{
		return mmi_profid_build_translations(mmi_profid_read_lang_file($root.'/langs/'.$langcode.'/companies.lang'));
	}
}

if (!function_exists('mmi_profid_install')) {
	/**
	 * Install the overrides. Idempotent; never overwrites an existing override
	 * (an override typed by hand in Setup > Translation wins).
	 *
	 * @param DoliDB   $db
	 * @param int      $entity
	 * @param string[] $langcodes
	 * @param string   $root     DOL_DOCUMENT_ROOT
	 * @return int Number of rows inserted, <0 on error
	 */
	function mmi_profid_install($db, $entity, $langcodes, $root)
	{
		$nb = 0;
		foreach ($langcodes as $langcode) {
			foreach (mmi_profid_translations_for_lang($langcode, $root) as $key => $value) {
				$sql = "SELECT rowid FROM ".$db->prefix()."overwrite_trans";
				$sql .= " WHERE entity = ".((int) $entity)." AND lang = '".$db->escape($langcode)."' AND transkey = '".$db->escape($key)."'";
				$resql = $db->query($sql);
				if (!$resql) {
					return -1;
				}
				if ($db->num_rows($resql)) {
					continue;
				}
				$sql = "INSERT INTO ".$db->prefix()."overwrite_trans (entity, lang, transkey, transvalue)";
				$sql .= " VALUES (".((int) $entity).", '".$db->escape($langcode)."', '".$db->escape($key)."', '".$db->escape($value)."')";
				if (!$db->query($sql)) {
					return -1;
				}
				$nb++;
			}
		}
		return $nb;
	}
}

if (!function_exists('mmi_profid_uninstall')) {
	/**
	 * Remove the overrides installed by mmi_profid_install(). Only rows still
	 * holding the installed value are removed: hand-edited ones are kept.
	 *
	 * @param DoliDB   $db
	 * @param int      $entity
	 * @param string[] $langcodes
	 * @param string   $root     DOL_DOCUMENT_ROOT
	 * @return int Number of rows deleted, <0 on error
	 */
	function mmi_profid_uninstall($db, $entity, $langcodes, $root)
	{
		$nb = 0;
		foreach ($langcodes as $langcode) {
			foreach (mmi_profid_translations_for_lang($langcode, $root) as $key => $value) {
				$sql = "DELETE FROM ".$db->prefix()."overwrite_trans";
				$sql .= " WHERE entity = ".((int) $entity)." AND lang = '".$db->escape($langcode)."'";
				$sql .= " AND transkey = '".$db->escape($key)."' AND transvalue = '".$db->escape($value)."'";
				$resql = $db->query($sql);
				if (!$resql) {
					return -1;
				}
				$nb += $db->affected_rows($resql);
			}
		}
		return $nb;
	}
}
