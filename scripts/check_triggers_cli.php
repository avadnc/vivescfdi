<?php
require '/var/www/html/master.inc.php';
global $conf;

echo 'vivescfdi_enabled='.(isModEnabled('vivescfdi') ? 'yes' : 'no')."\n";
$t = isset($conf->modules_parts['triggers']) ? (array) $conf->modules_parts['triggers'] : array();
echo 'vivescfdi_in_triggers='.(isset($t['vivescfdi']) ? 'yes:'.$t['vivescfdi'] : 'no')."\n";
foreach ($t as $k => $v) {
	if (stripos($k, 'vives') !== false || stripos($k, 'cfdi') !== false) {
		echo "part $k => $v\n";
	}
}
// list trigger files
$dir = DOL_DOCUMENT_ROOT.'/custom/vivescfdi/core/triggers';
echo 'dir='.$dir.' exists='.(is_dir($dir) ? 'yes' : 'no')."\n";
foreach (glob($dir.'/*.php') ?: array() as $f) {
	echo 'file='.basename($f)."\n";
}
