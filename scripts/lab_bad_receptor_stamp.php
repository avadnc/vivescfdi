<?php
/**
 * Lab: create (or update) a thirdparty with deliberately wrong fiscal data,
 * create a draft invoice, validate, and attempt CFDI stamp to show real PAC errors.
 *
 * Usage:
 *   php lab_bad_receptor_stamp.php
 *   php lab_bad_receptor_stamp.php --rfc=EKU9003173C9 --name="NOMBRE MALO" --zip=99999
 *
 * Demo SAT often known:
 *   EKU9003173C9 / ESCUELA KEMPER URGATE / CP correct from catalog
 * Wrong name+zip → CFDI40xxx from PAC
 */
require '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
dol_include_once('/vivescfdi/class/actions_vivescfdi.class.php');
dol_include_once('/vivescfdi/class/VivesCfdiFactureAdapter.php');

global $user, $mysoc, $conf, $db, $langs;

$user->fetch(1);
if ($user->id <= 0) {
	$user->fetch(12);
}
$user->getrights();
$user->admin = 1;

// --- args ---
$rfc = 'EKU9003173C9'; // RFC demo SAT (persona moral de pruebas)
$name = 'NOMBRE TOTALMENTE MALO SA DE CV';
$zip = '99999'; // CP inválido a propósito
$regimeCode = '601'; // forma jurídica label will be set if possible

foreach ($argv as $arg) {
	if (strpos($arg, '--rfc=') === 0) {
		$rfc = strtoupper(substr($arg, 6));
	}
	if (strpos($arg, '--name=') === 0) {
		$name = substr($arg, 7);
	}
	if (strpos($arg, '--zip=') === 0) {
		$zip = preg_replace('/\D/', '', substr($arg, 6));
	}
}

echo "=== Lab receptor malo ===\n";
echo "RFC=$rfc\nNAME=$name\nZIP=$zip\n";

// --- thirdparty ---
$soc = new Societe($db);
// reuse if exists by name marker
$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."societe WHERE nom LIKE 'LAB ERROR CFDI%' ORDER BY rowid DESC LIMIT 1";
$res = $db->query($sql);
$socid = 0;
if ($res && ($o = $db->fetch_object($res))) {
	$socid = (int) $o->rowid;
}

if ($socid > 0) {
	$soc->fetch($socid);
	echo "Updating existing thirdparty id=$socid\n";
} else {
	echo "Creating thirdparty\n";
}

$soc->name = 'LAB ERROR CFDI — '.$name;
$soc->client = 1;
$soc->fournisseur = 0;
$soc->status = 1;
$soc->country_id = 0;
$soc->country_code = 'MX';
// Mexico country
$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."c_country WHERE code = 'MX' LIMIT 1";
$r = $db->query($sql);
if ($r && ($c = $db->fetch_object($r))) {
	$soc->country_id = (int) $c->rowid;
}
$soc->idprof1 = $rfc;
$soc->zip = $zip;
$soc->town = 'LAB';
// Try to set forme_juridique for 601 if available
$sql = "SELECT code FROM ".MAIN_DB_PREFIX."c_forme_juridique WHERE libelle LIKE '601%' OR code = '601' LIMIT 1";
$r = $db->query($sql);
if ($r && ($fj = $db->fetch_object($r))) {
	$soc->forme_juridique_code = $fj->code;
}
// Prefer label containing 601
$sql = "SELECT code, libelle FROM ".MAIN_DB_PREFIX."c_forme_juridique WHERE libelle LIKE '601 -%' LIMIT 1";
$r = $db->query($sql);
if ($r && ($fj = $db->fetch_object($r))) {
	$soc->forme_juridique_code = $fj->code;
	echo "forme_juridique={$fj->code} {$fj->libelle}\n";
}

if ($socid > 0) {
	$rid = $soc->update($socid, $user);
	echo "update=$rid\n";
} else {
	$socid = $soc->create($user);
	echo "create=$socid\n";
	if ($socid <= 0) {
		fwrite(STDERR, "Cannot create thirdparty: ".$soc->error."\n");
		exit(1);
	}
	$soc->fetch($socid);
}

// --- invoice ---
$fac = new Facture($db);
$fac->socid = $socid;
$fac->date = dol_now();
$fac->type = Facture::TYPE_STANDARD;
$fac->cond_reglement_id = 0;
$fac->mode_reglement_id = 0;
$facid = $fac->create($user);
echo "facture create=$facid\n";
if ($facid <= 0) {
	fwrite(STDERR, "Cannot create invoice: ".$fac->error."\n");
	exit(1);
}
$fac->fetch($facid);

// free line 100 + 16% IVA
$fac->addline(
	'Linea lab error CFDI',
	100,
	1,
	16,
	0,
	0,
	0,
	0,
	'',
	'',
	0,
	0,
	0,
	'HT',
	0,
	1
);
$fac->fetch($facid);
$fac->fetch_lines();

// validate
$v = $fac->validate($user);
echo "validate=$v status=".($fac->status ?? $fac->statut)." ref={$fac->ref}\n";
if ($v < 0) {
	fwrite(STDERR, "validate failed: ".$fac->error."\n");
	// continue if already validated style issues
}

$fac->fetch($facid);
$fac->fetch_lines();
$fac->fetch_optionals();

$arr = VivesCfdiFactureAdapter::toArray($fac, $mysoc, $soc);
echo "mapped receiver=".json_encode($arr['receiver'], JSON_UNESCAPED_UNICODE)."\n";
echo "mapped issuer=".json_encode($arr['issuer'], JSON_UNESCAPED_UNICODE)."\n";

$actions = new ActionsVivescfdi($db);
echo "\n=== Stamp attempt (real Cloud/PAC) ===\n";
$result = $actions->executeStamp($fac);
echo json_encode(array(
	'ok' => $result['ok'],
	'code' => $result['code'] ?? null,
	'title' => $result['error_ui']['title'] ?? null,
	'tip' => $result['error_ui']['tip'] ?? null,
	'where' => $result['error_ui']['where'] ?? null,
	'detail' => $result['error_ui']['message'] ?? $result['error'] ?? null,
	'uuid' => $result['uuid'] ?? null,
	'invoice_id' => $facid,
	'invoice_ref' => $fac->ref,
	'socid' => $socid,
	'url' => '/compta/facture/card.php?id='.$facid,
	'soc_url' => '/societe/card.php?socid='.$socid,
), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n";
