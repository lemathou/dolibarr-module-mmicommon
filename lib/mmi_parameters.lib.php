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

/*
 * Setup page tabs (RM4001).
 *
 * A module may declare, next to $arrayofparameters, an optional
 * $arrayofparametertabs = array('key' => array('label' => 'LangKey', 'enabled' => 1), ...).
 * A 'separator' entry of $arrayofparameters carries 'tab' => 'key': the parameters that
 * follow belong to that tab until the next separator that names another tab. A parameter
 * may also carry 'tab' itself to be placed in another tab without changing what follows.
 * The format is additive: $arrayofparameters stays flat, so an older mmicommon ignores
 * the 'tab' keys and shows the flat list, and a module without tabs is shown as before.
 */

if (!function_exists('mmi_parameters_tab_map')) {
	/**
	 * Tab of each parameter.
	 *
	 * Parameters before the first separator with a tab go to the first declared tab.
	 * A separator without tab, or naming an undeclared tab, keeps the current tab:
	 * a parameter is never lost because of a typo.
	 *
	 * @param array $arrayofparameters
	 * @param array $arrayofparametertabs
	 * @return array constant name => tab key (empty when no tab is declared)
	 */
	function mmi_parameters_tab_map($arrayofparameters, $arrayofparametertabs)
	{
		$map = array();
		if (empty($arrayofparametertabs) || !is_array($arrayofparametertabs) || !is_array($arrayofparameters)) {
			return $map;
		}
		$keys = array_keys($arrayofparametertabs);
		$current = (string) reset($keys);
		foreach ($arrayofparameters as $name => $definition) {
			$tab = (is_array($definition) && isset($definition['tab']) && isset($arrayofparametertabs[$definition['tab']]))
				? (string) $definition['tab']
				: '';
			$isseparator = is_array($definition) && isset($definition['type']) && $definition['type'] === 'separator';
			if ($isseparator && $tab !== '') {
				$current = $tab;
			}
			$map[$name] = $tab !== '' ? $tab : $current;
		}
		return $map;
	}
}

if (!function_exists('mmi_parameters_tabs')) {
	/**
	 * Tabs to display: enabled, and holding at least one enabled parameter
	 * (separators alone do not count), in declaration order.
	 *
	 * @param array $arrayofparametertabs
	 * @param array $arrayofparameters
	 * @return array tab key => array('label' => string)
	 */
	function mmi_parameters_tabs($arrayofparametertabs, $arrayofparameters)
	{
		$out = array();
		$map = mmi_parameters_tab_map($arrayofparameters, $arrayofparametertabs);
		if (empty($map)) {
			return $out;
		}
		$used = array();
		foreach ($arrayofparameters as $name => $definition) {
			if (!is_array($definition) || empty($definition['enabled'])) {
				continue;
			}
			if (isset($definition['type']) && $definition['type'] === 'separator') {
				continue;
			}
			$used[$map[$name]] = true;
		}
		foreach ($arrayofparametertabs as $key => $definition) {
			$definition = is_array($definition) ? $definition : array();
			if (array_key_exists('enabled', $definition) && empty($definition['enabled'])) {
				continue;
			}
			if (empty($used[$key])) {
				continue;
			}
			$out[$key] = array('label' => !empty($definition['label']) ? (string) $definition['label'] : (string) $key);
		}
		return $out;
	}
}

if (!function_exists('mmi_parameters_current_tab')) {
	/**
	 * Tab to show: the requested one when it is displayable, else the first one.
	 *
	 * @param array  $tabs      Result of mmi_parameters_tabs()
	 * @param string $requested Requested tab key (GET/POST 'tab')
	 * @return string Tab key, '' when the page has no tab
	 */
	function mmi_parameters_current_tab($tabs, $requested)
	{
		if (empty($tabs) || !is_array($tabs)) {
			return '';
		}
		$requested = (string) $requested;
		if ($requested !== '' && isset($tabs[$requested])) {
			return $requested;
		}
		$keys = array_keys($tabs);
		return (string) reset($keys);
	}
}

if (!function_exists('mmi_parameters_filter_tab')) {
	/**
	 * Parameters of one tab, definitions and order untouched.
	 * With no tab declared or an empty tab key, every parameter is returned (flat page).
	 *
	 * @param array  $arrayofparameters
	 * @param array  $arrayofparametertabs
	 * @param string $tab
	 * @return array
	 */
	function mmi_parameters_filter_tab($arrayofparameters, $arrayofparametertabs, $tab)
	{
		if (!is_array($arrayofparameters)) {
			return array();
		}
		$map = mmi_parameters_tab_map($arrayofparameters, $arrayofparametertabs);
		if (empty($map) || (string) $tab === '') {
			return $arrayofparameters;
		}
		$out = array();
		foreach ($arrayofparameters as $name => $definition) {
			if ($map[$name] === (string) $tab) {
				$out[$name] = $definition;
			}
		}
		return $out;
	}
}
