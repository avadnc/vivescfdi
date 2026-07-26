<?php
require '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/vivescfdi/class/actions_vivescfdi.class.php');

global $user;
$user->fetch(12);
$user->getrights();
$user->admin = 1;

$f = new Facture($db);
$f->fetch((int) ($argv[1] ?? 463));
$f->fetch_optionals();
$a = new ActionsVivescfdi($db);
$code = $argv[2] ?? 'CFDI40161';
$r = $a->executeSimulateError($f, $code);
echo json_encode(array(
	'ok' => $r['ok'],
	'code' => $r['code'],
	'title' => $r['error_ui']['title'] ?? null,
	'tip' => $r['error_ui']['tip'] ?? null,
	'where' => $r['error_ui']['where'] ?? null,
	'simulated' => $r['simulated'] ?? null,
	'extra_error' => $f->array_options['options_vivescfdi_error'] ?? null,
), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n";
