<?php
/* Integration test of MMI_Delayed after the page closed its connection (RM3792).
 * Needs a configured Dolibarr: php test/integration/mmi_delayed_closed_db_test.php <htdocs dir>
 * Read-only: the delayed task only runs SELECT 1.
 *
 * A Dolibarr page ends with llxFooter() then $db->close(); delayed tasks run afterwards, in
 * __destruct. They used to keep the closed global $db / $user / $hookmanager, which raised
 * "mysqli::query(): Couldn't fetch mysqli" and made their queries fail.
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
require_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
// MMI_DELAYED_FILE: lets the counter-test load another version of the class
require_once getenv('MMI_DELAYED_FILE') ?: dirname(__DIR__, 2).'/class/mmi_delayed.class.php';

$GLOBALS['fetch_warnings'] = 0;
set_error_handler(function ($no, $str) {
	if (strpos($str, "Couldn't fetch") !== false) {
		$GLOBALS['fetch_warnings']++;
	}
	return true;
});

class MMI_Delayed_Probe extends MMI_Delayed_1_1
{
	protected static $_instance;

	public $seen = array();

	public function execute_value($value)
	{
		global $db, $user, $hookmanager;
		$this->seen = array(
			'db' => (bool) $db->query('SELECT 1'),
			'user' => (bool) $user->db->query('SELECT 1'),
			'hookmanager' => !isset($hookmanager->db) || (bool) $hookmanager->db->query('SELECT 1'),
		);
	}

	public function __destruct()
	{
		parent::__destruct();
		$fails = 0;
		foreach (array(
			'global $db usable after the page closed it' => !empty($this->seen['db']),
			'$user usable (its connection was the closed one)' => !empty($this->seen['user']),
			'$hookmanager usable' => !empty($this->seen['hookmanager']),
			'no "Couldn\'t fetch mysqli" warning' => $GLOBALS['fetch_warnings'] == 0,
		) as $label => $ok) {
			echo ($ok ? 'OK  ' : 'KO  ').$label."\n";
			$fails += $ok ? 0 : 1;
		}
		echo $fails ? "FAIL ($fails)\n" : "PASS\n";
		exit($fails ? 1 : 0);
	}
}

$hookmanager = new HookManager($db);
$user = new User($db);
$user->fetch(1);
MMI_Delayed_Probe::__init();
MMI_Delayed_Probe::_instance()->add(1);
$db->close(); // what product/stock/product.php does after llxFooter()
