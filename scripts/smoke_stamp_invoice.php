<?php
require '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
dol_include_once('/vivescfdi/class/actions_vivescfdi.class.php');
dol_include_once('/vivescfdi/class/VivesCfdiFactureAdapter.php');
dol_include_once('/vivescfdi/class/VivesCfdiInvoiceMapper.php');
dol_include_once('/vivescfdi/class/VivesCfdiApiClient.php');
dol_include_once('/vivescfdi/class/VivesCfdiStampService.php');
dol_include_once('/vivescfdi/class/VivesCfdiIdempotency.php');

global $user, $mysoc, $db;

$id = (int) ($argv[1] ?? 463);
$user->fetch(12);
$user->getrights();
$user->admin = 1;

$f = new Facture($db);
if ($f->fetch($id) <= 0) {
	fwrite(STDERR, "not found\n");
	exit(1);
}
$f->fetch_lines();
$f->fetch_optionals();
$s = new Societe($db);
$s->fetch($f->socid);

$a = VivesCfdiFactureAdapter::toArray($f, $mysoc, $s);
echo "ref={$f->ref}\n";
echo "issuer=".json_encode($a['issuer'] ?? null, JSON_UNESCAPED_UNICODE)."\n";
echo "receiver=".json_encode($a['receiver'] ?? null, JSON_UNESCAPED_UNICODE)."\n";
echo "lines=".count($a['lines'] ?? array())." currency=".($a['multicurrency_code'] ?? $a['currency'] ?? '')."\n";

$actions = new ActionsVivescfdi($db);
echo "canStamp=".($actions->userCanStamp($user) ? 'yes' : 'no')." admin=".($user->admin ? '1' : '0')."\n";

$r = $actions->executeStamp($f);
echo json_encode(array(
	'ok' => $r['ok'],
	'code' => $r['code'] ?? null,
	'message' => $r['message'] ?? null,
	'uuid' => $r['uuid'] ?? null,
	'error' => $r['error'] ?? null,
	'files' => $r['files'] ?? null,
	'messages' => $r['messages'] ?? null,
), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n";
