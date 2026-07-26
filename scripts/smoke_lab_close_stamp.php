<?php
/**
 * Lab close: stamp one validated invoice that is not already stamped OK.
 */
require '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/vivescfdi/class/actions_vivescfdi.class.php');

global $user, $db;

if (is_object($user)) {
	$user->admin = 1;
}

$sql = 'SELECT f.rowid FROM '.MAIN_DB_PREFIX.'facture f
	LEFT JOIN '.MAIN_DB_PREFIX.'facture_extrafields ef ON ef.fk_object = f.rowid
	WHERE f.fk_statut IN (1, 2)
	AND (
		ef.vivescfdi_uuid IS NULL OR ef.vivescfdi_uuid = \'\'
		OR ef.vivescfdi_status IS NULL OR ef.vivescfdi_status IN (\'none\', \'error\', \'preview_ok\')
	)
	ORDER BY f.rowid DESC LIMIT 1';
$q = $db->query($sql);
$o = $q ? $db->fetch_object($q) : null;
if (!$o) {
	echo json_encode(array('ok' => false, 'error' => 'no candidate invoice'))."\n";
	exit(0);
}

$f = new Facture($db);
$f->fetch((int) $o->rowid);
$f->fetch_lines();
$f->fetch_optionals();

// Allow re-stamp of error rows: clear uuid block
if (!empty($f->array_options['options_vivescfdi_status'])
	&& $f->array_options['options_vivescfdi_status'] === 'error'
) {
	$f->array_options['options_vivescfdi_uuid'] = '';
}

echo 'invoice='.$f->id.' ref='.$f->ref."\n";
echo 'base='.getDolGlobalString('VIVESCFDI_API_BASE')."\n";
echo 'issuer='.getDolGlobalString('VIVESCFDI_ISSUER_RFC')."\n";

$a = new ActionsVivescfdi($db);
$r = $a->executeStamp($f);
echo json_encode(array(
	'ok' => $r['ok'] ?? null,
	'op' => $r['operation'] ?? null,
	'status' => $r['status'] ?? null,
	'uuid' => $r['uuid'] ?? ($r['data']['uuid'] ?? null),
	'code' => $r['code'] ?? null,
	'msg' => mb_substr((string) ($r['message'] ?? ''), 0, 240),
	'mock' => $r['mock_pac'] ?? ($r['data']['mock_pac'] ?? null),
), JSON_UNESCAPED_UNICODE)."\n";
