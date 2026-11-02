<?php
/* Test unitaire des helpers de parametres MMI. */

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

$params = array(
	'TEST_YES' => array('type' => 'yesno', 'enabled' => 1),
	'TEST_INT' => array('type' => 'int', 'enabled' => 1, 'default' => 3),
	'TEST_TEXT' => array('type' => 'text', 'enabled' => 1),
	'TEST_SEP' => array('type' => 'separator', 'enabled' => 1),
	'TEST_OFF' => array('type' => 'yesno', 'enabled' => 0),
);

$const = mmi_parameters_to_const($params);
check('yesno -> chaine 0', $const[0][0] === 'TEST_YES' && $const[0][1] === 'chaine' && $const[0][2] === '0');
check('int -> int 3', $const[1][0] === 'TEST_INT' && $const[1][1] === 'int' && $const[1][2] === '3');
check('text -> chaine vide', $const[2][0] === 'TEST_TEXT' && $const[2][2] === '');
check('separator ignore', count($const) === 3);
check('enabled=0 ignore', !in_array('TEST_OFF', array_column($const, 0), true));

$existing = array(array('TEST_YES', 'chaine', '1', '', 0));
$merged = mmi_parameters_merge_const($existing, $params);
check('constante existante conservee', $merged[0][2] === '1');
check('pas de doublon', count(array_filter($merged, function ($entry) {
	return $entry[0] === 'TEST_YES';
})) === 1);
check('nouvelle constante ajoutee', in_array('TEST_TEXT', array_column($merged, 0), true));

exit($fails === 0 ? 0 : 1);
