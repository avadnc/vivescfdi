<?php
/* Copyright (C) 2026	Alex Vives Alcazar
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    ajax/stamp.php
 * \ingroup vivescfdi
 * \brief   Synchronous AJAX endpoint: preview / stamp CFDI Cloud.
 *
 * POST multipart (stamp) or form fields (preview):
 *   - token (CSRF)
 *   - action: preview | stamp
 *   - id: facture id
 *   - csd_cer, csd_key, csd_passphrase (stamp only, ephemeral)
 *
 * Response JSON:
 *   { ok, operation, message, messages, uuid, status, totals, files, mock, code, error, reload }
 *
 * No PHP threads / no queue — same request waits for Cloud PAC (timeout configurable).
 */

// Long PAC round-trip
@set_time_limit(120);
@ini_set('max_execution_time', '120');

// AJAX JSON only
define('NOTOKENRENEWAL', 1);
define('NOREQUIREMENU', 1);
define('NOREQUIREHTML', 1);
define('NOREQUIREAJAX', 1);
// Keep session + CSRF

$res = 0;
if (!$res && file_exists(__DIR__.'/../../../main.inc.php')) {
	$res = @include __DIR__.'/../../../main.inc.php';
}
if (!$res && file_exists(__DIR__.'/../../../../main.inc.php')) {
	$res = @include __DIR__.'/../../../../main.inc.php';
}
if (!$res) {
	header('Content-Type: application/json; charset=UTF-8');
	http_response_code(500);
	echo json_encode(array('ok' => false, 'error' => 'main.inc.php not found', 'code' => 'BOOT'));
	exit;
}

require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/vivescfdi/class/actions_vivescfdi.class.php');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

/**
 * @param array<string,mixed> $payload
 * @param int                 $http
 * @return never
 */
function vivescfdi_ajax_out(array $payload, $http = 200)
{
	if ($http !== 200) {
		http_response_code($http);
	}
	echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

global $user, $db, $langs, $conf;

$langs->load('vivescfdi@vivescfdi');

if (empty($user->id)) {
	vivescfdi_ajax_out(array(
		'ok' => false,
		'operation' => null,
		'message' => 'Not logged in',
		'code' => 'AUTH',
		'error' => 'Not logged in',
		'messages' => array('errors' => array('Not logged in')),
	), 401);
}

if (!isModEnabled('vivescfdi')) {
	vivescfdi_ajax_out(array(
		'ok' => false,
		'operation' => null,
		'message' => 'Module disabled',
		'code' => 'DISABLED',
		'error' => 'Module disabled',
		'messages' => array('errors' => array('Module disabled')),
	), 403);
}

// CSRF — endpoint uses NOTOKENRENEWAL; client must send currentToken()
$token = GETPOST('token', 'aZ09');
$sessionToken = function_exists('currentToken') ? currentToken() : (string) ($_SESSION['token'] ?? '');
if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
	vivescfdi_ajax_out(array(
		'ok' => false,
		'operation' => null,
		'message' => 'Bad or missing CSRF token',
		'code' => 'CSRF',
		'error' => 'Bad or missing CSRF token',
		'messages' => array('errors' => array('Bad or missing CSRF token')),
	), 403);
}

$action = GETPOST('action', 'aZ09');
if ($action === 'vivescfdi_preview') {
	$action = 'preview';
}
if ($action === 'vivescfdi_stamp') {
	$action = 'stamp';
}
if (!in_array($action, array('preview', 'stamp', 'simulate'), true)) {
	vivescfdi_ajax_out(array(
		'ok' => false,
		'operation' => null,
		'message' => 'Invalid action (preview|stamp|simulate)',
		'code' => 'BAD_ACTION',
		'error' => 'Invalid action',
		'messages' => array('errors' => array('Invalid action')),
	), 400);
}

$id = GETPOSTINT('id');
if ($id <= 0) {
	$id = GETPOSTINT('facid');
}
if ($id <= 0) {
	vivescfdi_ajax_out(array(
		'ok' => false,
		'operation' => $action,
		'message' => 'Missing invoice id',
		'code' => 'BAD_ID',
		'error' => 'Missing invoice id',
		'messages' => array('errors' => array('Missing invoice id')),
	), 400);
}

$facture = new Facture($db);
if ($facture->fetch($id) <= 0) {
	vivescfdi_ajax_out(array(
		'ok' => false,
		'operation' => $action,
		'message' => 'Invoice not found',
		'code' => 'NOT_FOUND',
		'error' => 'Invoice not found',
		'messages' => array('errors' => array('Invoice not found')),
	), 404);
}

// entity access
if (method_exists($facture, 'checkUserAccessToObject') || !empty($user->socid)) {
	// thirdparty restricted users
	if (!empty($user->socid) && (int) $facture->socid !== (int) $user->socid) {
		vivescfdi_ajax_out(array(
			'ok' => false,
			'operation' => $action,
			'message' => 'Access denied',
			'code' => 'FORBIDDEN',
			'error' => 'Access denied',
			'messages' => array('errors' => array('Access denied')),
		), 403);
	}
}

$actions = new ActionsVivescfdi($db);
if (!$actions->userCanStamp($user)) {
	vivescfdi_ajax_out(array(
		'ok' => false,
		'operation' => $action,
		'message' => 'Access denied',
		'code' => 'FORBIDDEN',
		'error' => 'Access denied',
		'messages' => array('errors' => array('Access denied')),
	), 403);
}

if (empty($facture->lines) && method_exists($facture, 'fetch_lines')) {
	$facture->fetch_lines();
}
if (method_exists($facture, 'fetch_optionals')) {
	$facture->fetch_optionals();
}

try {
	if ($action === 'preview') {
		$payload = $actions->executePreview($facture);
	} elseif ($action === 'simulate') {
		$sim = GETPOST('sim_code', 'aZ09');
		if ($sim === '') {
			$sim = GETPOST('code', 'aZ09');
		}
		$payload = $actions->executeSimulateError($facture, $sim);
	} else {
		$payload = $actions->executeStamp($facture);
	}
} catch (Throwable $e) {
	if (function_exists('dol_syslog')) {
		dol_syslog('vivescfdi ajax: '.$e->getMessage(), LOG_ERR);
	}
	vivescfdi_ajax_out(array(
		'ok' => false,
		'operation' => $action,
		'message' => $e->getMessage(),
		'code' => 'EXCEPTION',
		'error' => $e->getMessage(),
		'messages' => array('errors' => array($e->getMessage())),
		'reload' => false,
	), 500);
}

$http = !empty($payload['ok']) ? 200 : 422;
if (($payload['code'] ?? '') === 'FORBIDDEN') {
	$http = 403;
}
if (($payload['code'] ?? '') === 'CSD_REQUIRED') {
	$http = 400;
}

vivescfdi_ajax_out($payload, $http);
