<?php
/* Unit test of the overseas professional ID labels (RM3803). No database needed. */

require_once dirname(__DIR__, 2).'/lib/mmi_profid.lib.php';

$fails = 0;
function check($label, $condition)
{
	global $fails;
	echo ($condition ? 'OK  ' : 'KO  ').$label."\n";
	if (!$condition) {
		$fails++;
	}
}

$source = array(
	'ProfId1FR' => 'Id. prof. 1 (SIREN)', 'ProfId1ShortFR' => 'SIREN',
	'ProfId2FR' => 'Id. prof. 2 (SIRET)', 'ProfId2ShortFR' => 'SIRET',
	'ProfId3FR' => 'Id. prof. 3 (NAF-APE)', 'ProfId3ShortFR' => 'NAF',
	'ProfId4FR' => 'Id. prof. 4 (RCS/RM)', 'ProfId4ShortFR' => 'RCS',
	'ProfId5FR' => 'Id. prof. 5 (numéro EORI)', 'ProfId5ShortFR' => 'EORI',
	'ProfId6FR' => '-', 'ProfId6ShortFR' => '-',
	'ProfId7FR' => '-',
	'ProfId1BE' => 'Id. prof. 1 (N° professionnel)',
);

$tr = mmi_profid_build_translations($source);
check('GF : SIRET', ($tr['ProfId2GF'] ?? '') === 'Id. prof. 2 (SIRET)');
check('GF : NAF-APE', ($tr['ProfId3GF'] ?? '') === 'Id. prof. 3 (NAF-APE)');
check('GF : libelle court SIRET', ($tr['ProfId2ShortGF'] ?? '') === 'SIRET');
check('GF : 6e identifiant masque', ($tr['ProfId6GF'] ?? '') === '-');
check('7..9 non generes (jamais affiches)', !isset($tr['ProfId7GF']));
foreach (array('YT', 'BL', 'MF', 'PM', 'GP', 'MQ', 'RE') as $c) {
	check($c.' : SIREN', ($tr['ProfId1'.$c] ?? '') === 'Id. prof. 1 (SIREN)');
}
foreach (array('NC', 'PF', 'WF', 'FR', 'BE') as $c) {
	check($c.' exclu', !isset($tr['ProfId1'.$c]));
}
check('12 cles par territoire', count($tr) === 12 * count(mmi_profid_overseas_countries()));
check('cle FR absente ignoree', count(mmi_profid_build_translations(array('ProfId1FR' => 'X'), array('GF'))) === 1);

check('langues par defaut', mmi_profid_langs('') === array('fr_FR', 'en_US'));
check('langue par defaut ajoutee', mmi_profid_langs('es_ES') === array('fr_FR', 'en_US', 'es_ES'));
check('pas de doublon de langue', mmi_profid_langs('fr_FR') === array('fr_FR', 'en_US'));
check('auto ignore', mmi_profid_langs('auto') === array('fr_FR', 'en_US'));

// Real core lang files, when the module sits in a Dolibarr tree
$root = dirname(__DIR__, 4);
if (is_readable($root.'/langs/fr_FR/companies.lang')) {
	$fr = mmi_profid_translations_for_lang('fr_FR', $root);
	check('coeur fr_FR : SIRET pour GF', strpos($fr['ProfId2GF'] ?? '', 'SIRET') !== false);
	check('coeur fr_FR : APE pour GF', strpos($fr['ProfId3GF'] ?? '', 'APE') !== false);
	$en = mmi_profid_translations_for_lang('en_US', $root);
	check('coeur en_US : SIRET pour GF', strpos($en['ProfId2GF'] ?? '', 'SIRET') !== false);
} else {
	echo "SKIP fichiers de langue du coeur absents\n";
}

exit($fails === 0 ? 0 : 1);
