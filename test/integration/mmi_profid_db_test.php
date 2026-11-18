<?php
/* Integration test of the overseas professional ID labels (RM3803).
 * Needs a configured Dolibarr: php test/integration/mmi_profid_db_test.php <htdocs dir>
 * Everything runs inside a transaction that is rolled back: the database is left unchanged.
 */

if (empty($argv[1]) || !is_file($argv[1].'/master.inc.php')) {
	echo "usage: php ".$argv[0]." <dolibarr htdocs dir>\n";
	exit(2);
}
define('NOREQUIREMENU', 1);
define('NOREQUIREHTML', 1);
define('NOREQUIREAJAX', 1);
define('NOLOGIN', 1);
require_once $argv[1].'/master.inc.php';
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

/**
 * Fresh Translate object, as Dolibarr builds one (database overrides included).
 */
function fresh_langs($langcode)
{
	global $conf, $db;
	$conf->global->MAIN_ENABLE_OVERWRITE_TRANSLATION = 1;
	$l = new Translate('', $conf);
	$l->setDefaultLang($langcode);
	$l->load('main');
	$l->load('companies');
	return $l;
}

$entity = (int) $conf->entity;
$langcodes = array('fr_FR', 'en_US');
$db->begin();

// A label typed by hand must survive install and uninstall
$db->query("DELETE FROM ".$db->prefix()."overwrite_trans WHERE entity = ".$entity." AND lang = 'fr_FR' AND transkey = 'ProfId4MF'");
$db->query("INSERT INTO ".$db->prefix()."overwrite_trans (entity, lang, transkey, transvalue) VALUES (".$entity.", 'fr_FR', 'ProfId4MF', 'Manuel')");
mmi_profid_uninstall($db, $entity, $langcodes, DOL_DOCUMENT_ROOT);

$before = fresh_langs('fr_FR');
check('avant : libelle generique pour GF', strpos($before->transcountry('ProfId2', 'GF'), 'SIRET') === false);

$n = mmi_profid_install($db, $entity, $langcodes, DOL_DOCUMENT_ROOT);
check('installation : '.$n.' lignes', $n === 2 * 12 * 8 - 1);
check('installation rejouee : aucun doublon', mmi_profid_install($db, $entity, $langcodes, DOL_DOCUMENT_ROOT) === 0);

$fr = fresh_langs('fr_FR');
check('fr_FR GF : SIRET', $fr->transcountry('ProfId2', 'GF') === $fr->transcountry('ProfId2', 'FR'));
check('fr_FR GF : NAF-APE', $fr->transcountry('ProfId3', 'GF') === $fr->transcountry('ProfId3', 'FR'));
check('fr_FR GF : court SIRET', $fr->transcountry('ProfId2Short', 'GF') === 'SIRET');
check('fr_FR GF : 6e masque', $fr->transcountry('ProfId6', 'GF') === '-');
check('fr_FR YT : SIREN', $fr->transcountry('ProfId1', 'YT') === $fr->transcountry('ProfId1', 'FR'));
check('fr_FR NC : inchange (generique)', $fr->transcountry('ProfId1', 'NC') === $fr->trans('ProfId1'));
check('fr_FR FR : inchange', strpos($fr->transcountry('ProfId2', 'FR'), 'SIRET') !== false);
check('saisie manuelle conservee', $fr->transcountry('ProfId4', 'MF') === 'Manuel');
$en = fresh_langs('en_US');
check('en_US GF : SIRET', $en->transcountry('ProfId2', 'GF') === $en->transcountry('ProfId2', 'FR'));

$d = mmi_profid_uninstall($db, $entity, $langcodes, DOL_DOCUMENT_ROOT);
check('desinstallation : '.$d.' lignes', $d === 2 * 12 * 8 - 1);
$resql = $db->query("SELECT transvalue FROM ".$db->prefix()."overwrite_trans WHERE entity = ".$entity." AND lang = 'fr_FR' AND transkey = 'ProfId4MF'");
$obj = $db->fetch_object($resql);
check('desinstallation : saisie manuelle conservee', $obj && $obj->transvalue === 'Manuel');

$db->rollback();
exit($fails === 0 ? 0 : 1);
