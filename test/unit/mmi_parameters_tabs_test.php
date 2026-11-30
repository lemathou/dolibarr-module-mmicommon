<?php
/* Unit test of the setup tabs helpers (RM4001). No database needed.
 * php test/unit/mmi_parameters_tabs_test.php
 */

require_once dirname(__DIR__, 2).'/lib/mmi_parameters.lib.php';

$fails = 0;
function check($label, $condition)
{
	global $fails;
	echo ($condition ? 'OK  ' : 'KO  ').$label."\n";
	if (!$condition) {
		$fails++;
	}
}

$tabs = array(
	'general' => array('label' => 'TabGeneral', 'enabled' => 1),
	'stock' => array('label' => 'TabStock'),
	'off' => array('label' => 'TabOff', 'enabled' => 0),
	'empty' => array('label' => 'TabEmpty', 'enabled' => 1),
);

$params = array(
	'P_FIRST' => array('type' => 'yesno', 'enabled' => 1),                      // before any separator -> first tab
	'S_GENERAL' => array('type' => 'separator', 'enabled' => 1, 'tab' => 'general'),
	'P_GEN' => array('type' => 'yesno', 'enabled' => 1),
	'P_FORCED' => array('type' => 'yesno', 'enabled' => 1, 'tab' => 'stock'),     // explicit override
	'P_GEN2' => array('type' => 'yesno', 'enabled' => 1),                       // override does not change inheritance
	'S_STOCK' => array('type' => 'separator', 'enabled' => 1, 'tab' => 'stock'),
	'P_STOCK' => array('type' => 'int', 'enabled' => 1),
	'S_PLAIN' => array('type' => 'separator', 'enabled' => 1),                  // separator without tab stays in current tab
	'P_STOCK2' => array('type' => 'int', 'enabled' => 1),
	'S_UNKNOWN' => array('type' => 'separator', 'enabled' => 1, 'tab' => 'nope'), // unknown tab -> stays in current tab
	'P_STOCK3' => array('type' => 'int', 'enabled' => 1),
	'S_OFF' => array('type' => 'separator', 'enabled' => 1, 'tab' => 'off'),
	'P_OFF' => array('type' => 'yesno', 'enabled' => 1),
	'S_EMPTY' => array('type' => 'separator', 'enabled' => 1, 'tab' => 'empty'),
	'P_DISABLED' => array('type' => 'yesno', 'enabled' => 0),
);

// --- mmi_parameters_tab_map
$map = mmi_parameters_tab_map($params, $tabs);
check('param before any separator goes to the first tab', $map['P_FIRST'] === 'general');
check('separator carries its tab', $map['S_GENERAL'] === 'general' && $map['S_STOCK'] === 'stock');
check('param inherits the tab of the previous separator', $map['P_GEN'] === 'general' && $map['P_STOCK'] === 'stock');
check('explicit tab on a param overrides', $map['P_FORCED'] === 'stock');
check('explicit override does not change inheritance', $map['P_GEN2'] === 'general');
check('separator without tab keeps the current tab', $map['S_PLAIN'] === 'stock' && $map['P_STOCK2'] === 'stock');
check('unknown tab key keeps the current tab (nothing lost)', $map['S_UNKNOWN'] === 'stock' && $map['P_STOCK3'] === 'stock');
check('every parameter is mapped', count($map) === count($params));
check('no tabs declared -> empty map', mmi_parameters_tab_map($params, array()) === array());
check('tabs not an array -> empty map', mmi_parameters_tab_map($params, null) === array());

// --- mmi_parameters_tabs (usable tabs)
$usable = mmi_parameters_tabs($tabs, $params);
check('enabled tabs with parameters are kept, in declaration order', array_keys($usable) === array('general', 'stock'));
check('disabled tab is hidden', !isset($usable['off']));
check('tab without any enabled parameter is hidden', !isset($usable['empty']));
check('label is kept', $usable['stock']['label'] === 'TabStock');
check('missing label falls back to the key', mmi_parameters_tabs(array('x' => array()), array('A' => array('type' => 'yesno', 'enabled' => 1, 'tab' => 'x')))['x']['label'] === 'x');
check('no tabs -> no usable tab', mmi_parameters_tabs(array(), $params) === array());
check('only separators -> tab hidden', mmi_parameters_tabs(array('a' => array()), array('S' => array('type' => 'separator', 'enabled' => 1, 'tab' => 'a'))) === array());

// --- mmi_parameters_current_tab
check('requested valid tab is used', mmi_parameters_current_tab($usable, 'stock') === 'stock');
check('missing request -> first tab', mmi_parameters_current_tab($usable, '') === 'general');
check('invalid request -> first tab', mmi_parameters_current_tab($usable, 'off') === 'general');
check('no usable tab -> empty string', mmi_parameters_current_tab(array(), 'stock') === '');

// --- mmi_parameters_filter_tab
$gen = mmi_parameters_filter_tab($params, $tabs, 'general');
check('filter keeps the tab parameters in order', array_keys($gen) === array('P_FIRST', 'S_GENERAL', 'P_GEN', 'P_GEN2'));
$stock = mmi_parameters_filter_tab($params, $tabs, 'stock');
check('filter includes the explicit override', isset($stock['P_FORCED']) && !isset($stock['P_GEN']));
check('definitions are untouched', $stock['P_STOCK'] === $params['P_STOCK']);
check('empty tab -> all parameters (legacy flat page)', mmi_parameters_filter_tab($params, $tabs, '') === $params);
check('no tabs declared -> all parameters', mmi_parameters_filter_tab($params, array(), 'stock') === $params);
check('parameters not an array -> empty array', mmi_parameters_filter_tab(null, $tabs, 'stock') === array());

// --- every enabled parameter is reachable through exactly one usable tab, except those of a disabled tab
$reachable = array();
foreach (array_keys($usable) as $t) {
	foreach (mmi_parameters_filter_tab($params, $tabs, $t) as $name => $def) {
		$reachable[$name] = isset($reachable[$name]) ? $reachable[$name] + 1 : 1;
	}
}
check('no parameter is shown in two tabs', max($reachable) === 1);
check('only the disabled tab parameters are unreachable', array_values(array_diff(array_keys($params), array_keys($reachable))) === array('S_OFF', 'P_OFF', 'S_EMPTY', 'P_DISABLED'));

// --- legacy file: a flat parameter list with no tab at all is rendered as before
$legacy = array('A' => array('type' => 'yesno', 'enabled' => 1), 'B' => array('type' => 'separator', 'enabled' => 1));
$legacytabs = mmi_parameters_tabs(array(), $legacy);
check('legacy: no tab', $legacytabs === array() && mmi_parameters_current_tab($legacytabs, 'x') === '');
check('legacy: all parameters shown', mmi_parameters_filter_tab($legacy, array(), '') === $legacy);

exit($fails === 0 ? 0 : 1);
