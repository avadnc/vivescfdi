<?php
/**
 * Recover stamped CFDI XML from Finkok utilities.get_xml and attach to invoice.
 *
 * Credentials from env (never hardcoded):
 *   FINKOK_RESELLER_USERNAME, FINKOK_RESELLER_PASSWORD
 * Optional: FINKOK_UTILITIES_WSDL
 *
 * Usage (container):
 *   FINKOK_RESELLER_USERNAME=... FINKOK_RESELLER_PASSWORD=... \
 *   php /var/www/html/custom/vivescfdi/scripts/recover_xml_from_finkok.php FA2510-0038
 */
$root = '/var/www/html';
require $root.'/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/vivescfdi/class/VivesCfdiDocumentStore.php');

$arg = $argv[1] ?? '';
if ($arg === '') {
	fwrite(STDERR, "Usage: recover_xml_from_finkok.php <id|ref> [taxpayer_id]\n");
	exit(1);
}

$user = getenv('FINKOK_RESELLER_USERNAME') ?: '';
$pass = getenv('FINKOK_RESELLER_PASSWORD') ?: '';
$wsdl = getenv('FINKOK_UTILITIES_WSDL')
	?: 'https://demo-facturacion.finkok.com/servicios/soap/utilities.wsdl';

if ($user === '' || $pass === '') {
	fwrite(STDERR, "Set FINKOK_RESELLER_USERNAME and FINKOK_RESELLER_PASSWORD env vars.\n");
	exit(1);
}

$f = new Facture($db);
$res = ctype_digit((string) $arg) ? $f->fetch((int) $arg) : $f->fetch(0, $arg);
if ($res <= 0) {
	fwrite(STDERR, "Invoice not found: $arg\n");
	exit(1);
}
$f->fetch_optionals();
$uuid = (string) ($f->array_options['options_vivescfdi_uuid'] ?? '');
if ($uuid === '') {
	fwrite(STDERR, "Invoice has no vivescfdi UUID\n");
	exit(1);
}

$taxpayer = $argv[2] ?? '';
if ($taxpayer === '') {
	$taxpayer = function_exists('getDolGlobalString')
		? getDolGlobalString('VIVESCFDI_ISSUER_RFC', '')
		: '';
}
if ($taxpayer === '') {
	$taxpayer = !empty($mysoc->idprof1) ? (string) $mysoc->idprof1 : '';
}
$taxpayer = strtoupper(preg_replace('/\s+/', '', $taxpayer));
if ($taxpayer === '') {
	fwrite(STDERR, "Missing taxpayer_id (issuer RFC)\n");
	exit(1);
}

echo "Recover uuid=$uuid taxpayer=$taxpayer ref={$f->ref}\n";

try {
	$client = new SoapClient($wsdl, array(
		'trace' => 1,
		'exceptions' => true,
		'connection_timeout' => 60,
		'cache_wsdl' => WSDL_CACHE_NONE,
	));
	$raw = $client->__soapCall('get_xml', array(array(
		'username' => $user,
		'password' => $pass,
		'uuid' => $uuid,
		'taxpayer_id' => $taxpayer,
		'invoice_type' => 'I',
	)));
} catch (Throwable $e) {
	fwrite(STDERR, 'SOAP error: '.$e->getMessage()."\n");
	exit(1);
}

$arr = json_decode(json_encode($raw), true);
// walk common shapes
$node = $arr;
if (isset($node['get_xmlResult']) && is_array($node['get_xmlResult'])) {
	$node = $node['get_xmlResult'];
}
if (isset($node['xml'])) {
	// ok
} elseif (isset($arr['xml'])) {
	$node = $arr;
}

$xml = (string) ($node['xml'] ?? '');
$error = $node['error'] ?? ($arr['error'] ?? null);

if ($xml === '' || ($error !== null && $error !== false && $error !== '' && $error !== 'false' && $error !== 0)) {
	fwrite(STDERR, 'PAC get_xml failed: '.json_encode(array(
		'error' => $error,
		'keys' => is_array($arr) ? array_keys($arr) : null,
		'snippet' => substr(json_encode($arr), 0, 400),
	))."\n");
	exit(1);
}

// Sometimes xml is base64
if (strpos($xml, 'cfdi:Comprobante') === false && strpos($xml, '<cfdi:') === false) {
	$dec = base64_decode($xml, true);
	if (is_string($dec) && (strpos($dec, 'cfdi:Comprobante') !== false || strpos($dec, '<cfdi:') !== false)) {
		$xml = $dec;
	}
}

if (strpos($xml, 'Comprobante') === false) {
	fwrite(STDERR, "Recovered payload does not look like CFDI XML (".strlen($xml)." bytes)\n");
	exit(1);
}

echo "XML bytes=".strlen($xml)."\n";
$out = VivesCfdiDocumentStore::saveForInvoice($f, $xml, $uuid);
echo "save=".json_encode($out, JSON_UNESCAPED_SLASHES)."\n";

if (!empty($out['rel_xml'])) {
	$f->array_options['options_vivescfdi_xml_path'] = $out['rel_xml'];
	if (method_exists($f, 'insertExtraFields')) {
		echo "insertExtraFields=".$f->insertExtraFields()."\n";
	}
}

if (!empty($out['xml'])) {
	echo "OK xml=".$out['xml']."\n";
	if (!empty($out['pdf'])) {
		echo "OK pdf=".$out['pdf']."\n";
	} else {
		echo "WARN pdf not generated (TCPDF?)\n";
	}
	exit(0);
}

fwrite(STDERR, "Save failed: ".($out['error'] ?? 'unknown')."\n");
exit(1);
