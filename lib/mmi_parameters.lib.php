<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 * GPL-3.0-or-later
 */

/**
 * Helpers de parametres communs aux modules MMI.
 */

if (!function_exists('mmi_parameters_default_for_type')) {
	/**
	 * Valeur par defaut d'un type de parametre.
	 *
	 * @param string $type Type declare dans $arrayofparameters
	 * @return string
	 */
	function mmi_parameters_default_for_type($type)
	{
		$type = (string) $type;
		if ($type === 'yesno' || $type === 'int' || $type === 'number'
			|| $type === 'emailtemplate' || $type === 'category'
			|| $type === 'product' || $type === 'company'
			|| $type === 'compte' || $type === 'user'
			|| $type === 'types_paiements') {
			return '0';
		}
		return '';
	}
}

if (!function_exists('mmi_parameters_const_type')) {
	/**
	 * Type de constante Dolibarr pour un type de parametre.
	 *
	 * @param string $type Type declare dans $arrayofparameters
	 * @return string
	 */
	function mmi_parameters_const_type($type)
	{
		$type = (string) $type;
		if ($type === 'int' || $type === 'number') {
			return 'int';
		}
		return 'chaine';
	}
}

if (!function_exists('mmi_parameters_to_const')) {
	/**
	 * Convertit $arrayofparameters en entrees $this->const.
	 *
	 * @param array $arrayofparameters
	 * @return array
	 */
	function mmi_parameters_to_const($arrayofparameters)
	{
		$out = array();
		if (!is_array($arrayofparameters)) {
			return $out;
		}
		foreach ($arrayofparameters as $name => $definition) {
			if (!is_array($definition)) {
				continue;
			}
			$type = isset($definition['type']) ? (string) $definition['type'] : 'text';
			if ($type === 'separator') {
				continue;
			}
			if (array_key_exists('enabled', $definition) && empty($definition['enabled'])) {
				continue;
			}
			$value = array_key_exists('default', $definition)
				? $definition['default']
				: mmi_parameters_default_for_type($type);
			$out[] = array(
				(string) $name,
				mmi_parameters_const_type($type),
				(string) $value,
				'',
				0,
			);
		}
		return $out;
	}
}

if (!function_exists('mmi_parameters_merge_const')) {
	/**
	 * Ajoute les parametres aux constantes d'un module sans ecraser une entree
	 * deja declaree pour le meme nom.
	 *
	 * @param array $const            $this->const du module
	 * @param array $arrayofparameters
	 * @return array
	 */
	function mmi_parameters_merge_const($const, $arrayofparameters)
	{
		$out = is_array($const) ? $const : array();
		$seen = array();
		foreach ($out as $entry) {
			if (is_array($entry) && isset($entry[0])) {
				$seen[(string) $entry[0]] = true;
			}
		}
		foreach (mmi_parameters_to_const($arrayofparameters) as $entry) {
			if (isset($seen[$entry[0]])) {
				continue;
			}
			$out[] = $entry;
			$seen[$entry[0]] = true;
		}
		return $out;
	}
}
