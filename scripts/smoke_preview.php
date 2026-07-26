<?php
require '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/vivescfdi/class/actions_vivescfdi.class.php');

// CLI: elevate to admin for smoke (no interactive session)
global $user;
if (is_object($user)) {
	$user->admin = 1;
}

$f = new Facture($db);
$sql = 'SELECT rowid FROM '.MAIN_DB_PREFIX.'facture WHERE fk_statut IN (1,2) ORDER BY rowid DESC LIMIT 1';
$q = $db->query($sql);
$o = $db->fetch_object($q);
if (!$o) {
	echo "no invoice\n";
	exit(0);
}
$f->fetch((int) $o->rowid);
$f->fetch_lines();
$f->fetch_optionals();
$a = new ActionsVivescfdi($db);
$r = $a->executePreview($f);
echo json_encode(array(
	'id' => (int) $f->id,
	'ref' => $f->ref,
	'ok' => $r['ok'],
	'op' => $r['operation'],
	'status' => $r['status'],
	'code' => $r['code'] ?? null,
	'msg' => mb_substr((string) $r['message'], 0, 160),
	'has_totals' => !empty($r['totals']),
), JSON_UNESCAPED_UNICODE)."\n";
