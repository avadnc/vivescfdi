<?php
require '/var/www/html/master.inc.php';
dol_include_once('/vivescfdi/core/modules/modVivesCfdi.class.php');

global $db, $conf;

$m = new modVivesCfdi($db);
$r1 = $m->remove('');
echo 'remove='.$r1."\n";
$r2 = $m->init();
echo 'init='.$r2."\n";
echo 'module_enabled='.(isModEnabled('vivescfdi') ? 'yes' : 'no')."\n";
$tf = DOL_DOCUMENT_ROOT.'/custom/vivescfdi/core/triggers/interface_99_modVivesCfdi_VivesCfdiTriggers.class.php';
echo 'trigger_file='.(is_file($tf) ? 'yes' : 'no')."\n";
// modules_parts after init
if (!empty($conf->modules_parts['triggers'])) {
	echo 'triggers_registered='.json_encode(array_keys((array) $conf->modules_parts['triggers']))."\n";
} else {
	echo "triggers_registered=[]\n";
}
