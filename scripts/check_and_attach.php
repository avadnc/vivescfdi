<?php
/**
 * CLI inspect + optional attach of XML/PDF for a stamped invoice.
 *
 * php custom/vivescfdi/scripts/check_and_attach.php FA2510-0038
 * php custom/vivescfdi/scripts/check_and_attach.php 459 --attach-from-api
 * php custom/vivescfdi/scripts/check_and_attach.php 459 --attach-xml=/path/to.xml
 */
$root = '/var/www/html';
require $root.'/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
dol_include_once('/vivescfdi/class/VivesCfdiDocumentStore.php');
dol_include_once('/vivescfdi/class/VivesCfdiApiClient.php');
dol_include_once('/vivescfdi/class/VivesCfdiFactureAdapter.php');
dol_include_once('/vivescfdi/class/VivesCfdiInvoiceMapper.php');

$arg = $argv[1] ?? '';
if ($arg === '') {
	fwrite(STDERR, "Usage: check_and_attach.php <id|ref> [--attach-from-api|--attach-xml=path]\n");
	exit(1);
}

$attachFromApi = in_array('--attach-from-api', $argv, true);
$attachXml = null;
foreach ($argv as $a) {
	if (strpos($a, '--attach-xml=') === 0) {
		$attachXml = substr($a, strlen('--attach-xml='));
	}
}

$f = new Facture($db);
$res = ctype_digit((string) $arg) ? $f->fetch((int) $arg) : $f->fetch(0, $arg);
if ($res <= 0) {
	fwrite(STDERR, "Invoice not found: $arg\n");
	exit(1);
}
$f->fetch_optionals();
$f->fetch_lines();

echo "id={$f->id} ref={$f->ref} entity={$f->entity}\n";
$opts = $f->array_options ?? array();
$uuid = (string) ($opts['options_vivescfdi_uuid'] ?? '');
echo "uuid={$uuid}\n";
echo "status_ef=".($opts['options_vivescfdi_status'] ?? '')."\n";
echo "mock=".($opts['options_vivescfdi_mock'] ?? '')."\n";
echo "xml_path=".($opts['options_vivescfdi_xml_path'] ?? '')."\n";
echo "cloud_id=".($opts['options_vivescfdi_cloud_id'] ?? '')."\n";
echo "error=".($opts['options_vivescfdi_error'] ?? '')."\n";

$entity = (int) $f->entity;
if (!empty($conf->facture->multidir_output[$entity])) {
	$dir = $conf->facture->multidir_output[$entity].'/'.dol_sanitizeFileName($f->ref);
} else {
	$dir = DOL_DATA_ROOT.'/facture/'.dol_sanitizeFileName($f->ref);
}
echo "documents_dir=$dir\n";
echo "dir_exists=".(is_dir($dir) ? 'yes' : 'no')."\n";
if (is_dir($dir)) {
	foreach (scandir($dir) as $fn) {
		if ($fn === '.' || $fn === '..') {
			continue;
		}
		echo "  file $fn (".filesize($dir.'/'.$fn).")\n";
	}
}

echo "API_BASE=".getDolGlobalString('VIVESCFDI_API_BASE')."\n";
echo "HAS_API_KEY=".(getDolGlobalString('VIVESCFDI_API_KEY') !== '' ? 'yes' : 'no')."\n";

$xmlContent = null;
if ($attachXml !== null) {
	if (!is_file($attachXml)) {
		fwrite(STDERR, "XML file not found: $attachXml\n");
		exit(1);
	}
	$xmlContent = file_get_contents($attachXml);
	echo "Loaded XML from file (".strlen((string) $xmlContent)." bytes)\n";
}

if ($attachFromApi) {
	// Preview does not re-stamp; for real stamped recovery we need the stamped XML.
	// Try health + note that re-stamp is blocked; use get from PAC if available later.
	$client = new VivesCfdiApiClient(
		getDolGlobalString('VIVESCFDI_API_BASE'),
		getDolGlobalString('VIVESCFDI_API_KEY'),
		60,
		(bool) getDolGlobalInt('VIVESCFDI_ALLOW_HTTP', 0)
	);
	try {
		$h = $client->health();
		echo "API health ok=".json_encode($h['ok'] ?? null)." mock_pac=".json_encode($h['mock_pac'] ?? null)." version=".($h['version'] ?? '')."\n";
	} catch (Exception $e) {
		echo "API health error: ".$e->getMessage()."\n";
	}
	// Without CSD we cannot re-stamp. Document that recovery needs --attach-xml or re-stamp with CSD after clearing block.
	if ($xmlContent === null) {
		echo "NOTE: --attach-from-api alone cannot recover stamped XML without PAC get_xml or a local XML file.\n";
	}
}

if ($xmlContent !== null && $xmlContent !== '') {
	$out = VivesCfdiDocumentStore::saveForInvoice($f, $xmlContent, $uuid);
	echo "save=".json_encode($out, JSON_UNESCAPED_SLASHES)."\n";
	if (!empty($out['rel_xml'])) {
		$f->array_options['options_vivescfdi_xml_path'] = $out['rel_xml'];
		if (method_exists($f, 'insertExtraFields')) {
			$r = $f->insertExtraFields();
			echo "insertExtraFields=$r\n";
		}
	}
	if (is_dir($dir)) {
		foreach (scandir($dir) as $fn) {
			if ($fn === '.' || $fn === '..') {
				continue;
			}
			echo "  after: $fn (".filesize($dir.'/'.$fn).")\n";
		}
	}
	echo "DONE attach\n";
	exit(0);
}

echo "No attach performed. Use --attach-xml=/path/file.xml after obtaining stamped XML.\n";
exit(0);
