<?php
/* Integration test of the setup page tabs (RM4001): renders the real admin/mmisetup_1.inc.php.
 * Needs a configured Dolibarr: php test/integration/mmi_setup_tabs_render_test.php <htdocs dir> [<legacy engine file>]
 * Optional <legacy engine file>: a previous admin/mmisetup_1.inc.php (e.g. extracted with
 * `git show origin/19.0:admin/mmisetup_1.inc.php > /tmp/old.php`) to check that a parameters file
 * declaring tabs is still rendered as a flat list by an mmicommon without tab support.
 * Each scenario runs in its own PHP process (the setup page closes the database).
 * The only writes are two test constants MMITEST_RM4001_*, deleted at the end.
 */

$self = __FILE__;
$php = PHP_BINARY;

// ---------------------------------------------------------------- child: render one scenario
if (!empty($argv[2]) && $argv[2] === '--render') {
	$htdocs = $argv[1];
	$scenario = $argv[3];
	$_SERVER['PHP_SELF'] = '/custom/mmicommon/admin/setup.php';
	$_SERVER['REQUEST_METHOD'] = 'GET';
	foreach (array_slice($argv, 4) as $kv) {
		list($k, $v) = explode('=', $kv, 2);
		$_GET[$k] = $v;
		$_REQUEST[$k] = $v;
	}
	if (isset($_GET['action']) && $_GET['action'] === 'update') {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = $_GET;
		$_GET = array();
	}
	define('NOLOGIN', 1);
	define('NOCSRFCHECK', 1);
	define('NOTOKENRENEWAL', 1);
	define('NOSESSION', 1);
	chdir($htdocs.'/custom/mmicommon/admin');
	require_once $htdocs.'/main.inc.php';
	$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."user WHERE admin = 1 AND statut = 1 ORDER BY rowid LIMIT 1";
	$obj = $db->fetch_object($db->query($sql));
	$user->fetch($obj->rowid);
	$user->getrights();

	$modulename = 'MMICommon';
	$modulecontext = 'mmicommon@mmicommon';
	$moduledir = 'mmicommon';
	$moduleprefix = 'MMICOMMON';
	$arrayofparameters = array(
		'MMITEST_RM4001_SEP_GEN' => array('type' => 'separator', 'enabled' => 1, 'tab' => 'general'),
		'MMITEST_RM4001_GEN' => array('type' => 'string', 'enabled' => 1),
		'MMITEST_RM4001_SEP_STOCK' => array('type' => 'separator', 'enabled' => 1, 'tab' => 'stock'),
		'MMITEST_RM4001_STOCK' => array('type' => 'string', 'enabled' => 1),
		'MMITEST_RM4001_MULTI' => array('type' => 'multiarray', 'enabled' => 1, 'list' => array('a' => 'A', 'b' => 'B')),
		'MMITEST_RM4001_KEY' => array('type' => 'securekey', 'enabled' => 1),
	);
	if ($scenario === 'tabs') {
		$arrayofparametertabs = array(
			'general' => array('label' => 'TabGeneralRM4001'),
			'stock' => array('label' => 'TabStockRM4001'),
		);
	}
	if ($scenario === 'cleanup') {
		require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		dolibarr_del_const($db, 'MMITEST_RM4001_GEN', $conf->entity);
		dolibarr_del_const($db, 'MMITEST_RM4001_STOCK', $conf->entity);
		echo "CLEANED\n";
		exit(0);
	}
	$engine = getenv('MMI_SETUP_ENGINE') ?: $htdocs.'/custom/mmicommon/admin/mmisetup_1.inc.php';
	include $engine;
	exit(0);
}

// ---------------------------------------------------------------- parent: assertions
if (empty($argv[1]) || !is_file($argv[1].'/main.inc.php')) {
	echo "usage: php ".$argv[0]." <dolibarr htdocs dir>\n";
	exit(2);
}
$htdocs = realpath($argv[1]);

$fails = 0;
function check($label, $condition)
{
	global $fails;
	echo ($condition ? 'OK  ' : 'KO  ').$label."\n";
	if (!$condition) {
		$fails++;
	}
}
function render($scenario, $args = array(), $engine = '')
{
	global $php, $self, $htdocs;
	$cmd = ($engine !== '' ? 'MMI_SETUP_ENGINE='.escapeshellarg($engine).' ' : '').escapeshellarg($php).' '.escapeshellarg($self).' '.escapeshellarg($htdocs).' --render '.escapeshellarg($scenario);
	foreach ($args as $a) {
		$cmd .= ' '.escapeshellarg($a);
	}
	return (string) shell_exec($cmd.' 2>&1');
}
function const_value($name)
{
	global $php, $htdocs;
	$code = 'define("NOLOGIN",1);define("NOREQUIREMENU",1);define("NOREQUIREHTML",1);require "'.$htdocs.'/master.inc.php";'
		.'$r=$db->query("SELECT value FROM ".MAIN_DB_PREFIX."const WHERE name=\''.$name.'\'");$o=$db->fetch_object($r);echo $o?$o->value:"<none>";';
	return trim((string) shell_exec(escapeshellarg($php).' -r '.escapeshellarg($code).' 2>&1'));
}

// 1. Flat page (no tabs declared): unchanged legacy rendering
$out = render('flat');
check('flat: single Settings tab, no tab link', strpos($out, 'setup.php?tab=') === false);
check('flat: all parameters shown', strpos($out, 'MMITEST_RM4001_GEN') !== false && strpos($out, 'MMITEST_RM4001_STOCK') !== false);
check('flat: Modify link without tab', strpos($out, '?action=edit"') !== false);
check('flat: no PHP error', !preg_match('/(Fatal|Parse) error|Warning:|Notice:/', $out));

// 2. Tabs, default tab = first one
$out = render('tabs');
check('tabs: one header tab per declared tab', strpos($out, 'setup.php?tab=general') !== false && strpos($out, 'setup.php?tab=stock') !== false);
check('tabs: default tab shows its parameters only', strpos($out, 'MMITEST_RM4001_GEN') !== false && strpos($out, 'MMITEST_RM4001_STOCK') === false);
check('tabs: default tab is the active one', (bool) preg_match('/class="tab tabactive"[^>]*><a id="settings_general"/', $out));
check('tabs: no PHP error', !preg_match('/(Fatal|Parse) error|Warning:|Notice:/', $out));

// 3. Tabs, view of the stock tab
$out = render('tabs', array('tab=stock'));
check('tab=stock: stock parameters shown', strpos($out, 'MMITEST_RM4001_STOCK') !== false && strpos($out, 'MMITEST_RM4001_KEY') !== false);
check('tab=stock: general parameters hidden', strpos($out, 'MMITEST_RM4001_GEN<') === false && strpos($out, '>MMITEST_RM4001_GEN') === false);
check('tab=stock: stock tab is the active one', (bool) preg_match('/class="tab tabactive"[^>]*><a id="settings_stock"/', $out) && (bool) preg_match('/class="tab tabunactive"[^>]*><a id="settings_general"/', $out));
check('tab=stock: Modify link keeps the tab', strpos($out, '?action=edit&tab=stock"') !== false);

// 4. Tabs, invalid tab falls back to the first one
$out = render('tabs', array('tab=nope'));
check('tab=nope: falls back to the first tab', strpos($out, 'MMITEST_RM4001_GEN') !== false && strpos($out, 'MMITEST_RM4001_STOCK') === false);

// 5. Tabs, edit form of the stock tab
$out = render('tabs', array('action=edit', 'tab=stock'));
check('edit stock: hidden tab field in the form', strpos($out, 'name="tab" value="stock"') !== false);
check('edit stock: only stock inputs', strpos($out, 'name="MMITEST_RM4001_STOCK"') !== false && strpos($out, 'name="MMITEST_RM4001_GEN"') === false);
check('edit stock: multiarray hidden field and script kept', strpos($out, 'id="MMITEST_RM4001_MULTI_multi"') !== false && strpos($out, '$("#MMITEST_RM4001_MULTI").change') !== false);
check('edit stock: securekey input and generator kept', strpos($out, 'id="MMITEST_RM4001_KEY"') !== false && strpos($out, 'generate_tokenMMITEST_RM4001_KEY') !== false);
check('edit stock: no PHP error', !preg_match('/(Fatal|Parse) error|Warning:|Notice:/', $out));

// 6. Update of one tab does not touch the other tabs
render('tabs', array('action=update', 'tab=general', 'MMITEST_RM4001_GEN=gen-value'));
render('tabs', array('action=update', 'tab=stock', 'MMITEST_RM4001_STOCK=stock-value'));
check('update general tab saved', const_value('MMITEST_RM4001_GEN') === 'gen-value');
check('update stock tab saved and general kept', const_value('MMITEST_RM4001_STOCK') === 'stock-value' && const_value('MMITEST_RM4001_GEN') === 'gen-value');
$out = render('tabs', array('action=update', 'tab=stock', 'MMITEST_RM4001_STOCK=stock-2', 'MMITEST_RM4001_GEN=injected'));
check('a key of another tab posted with the stock tab is ignored', const_value('MMITEST_RM4001_GEN') === 'gen-value' && const_value('MMITEST_RM4001_STOCK') === 'stock-2');
check('after update the stock tab stays displayed', strpos($out, 'MMITEST_RM4001_STOCK') !== false && strpos($out, 'name="tab"') === false && strpos($out, '?action=edit&tab=stock"') !== false);

// 7. Legacy engine (optional): a parameters file with tabs is shown flat, nothing breaks
if (!empty($argv[2]) && is_file($argv[2])) {
	$out = render('tabs', array('tab=stock'), realpath($argv[2]));
	check('legacy engine: all parameters shown flat', strpos($out, 'MMITEST_RM4001_GEN') !== false && strpos($out, 'MMITEST_RM4001_STOCK') !== false);
	check('legacy engine: no tab link', strpos($out, 'setup.php?tab=') === false);
	check('legacy engine: no PHP error', !preg_match('/(Fatal|Parse) error|Warning:|Notice:/', $out));
	$out = render('tabs', array('action=edit'), realpath($argv[2]));
	check('legacy engine: edit form lists every input', strpos($out, 'name="MMITEST_RM4001_GEN"') !== false && strpos($out, 'name="MMITEST_RM4001_STOCK"') !== false);
} else {
	echo "--  legacy engine check skipped (no legacy engine file given)\n";
}

// cleanup
check('cleanup', strpos(render('cleanup'), 'CLEANED') !== false && const_value('MMITEST_RM4001_GEN') === '<none>');

exit($fails === 0 ? 0 : 1);
