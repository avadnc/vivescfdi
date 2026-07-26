<?php
/* Copyright (C) 2026	Alex Vives Alcazar
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/actions_vivescfdi.class.php
 * \ingroup vivescfdi
 * \brief   Hooks: invoice card buttons + preview/stamp (CFDI Cloud).
 *
 * Stamp/preview are synchronous Cloud calls. UI uses AJAX (ajax/stamp.php);
 * doActions remains as non-JS fallback. CSD is NEVER stored.
 */

/**
 * ActionsVivescfdi
 */
class ActionsVivescfdi
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/** @var string[] */
	public $errors = array();

	/** @var string */
	public $resprints = '';

	/**
	 * @param DoliDB $db
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * @param array        $parameters
	 * @param CommonObject $object
	 * @param string       $action
	 * @param HookManager  $hookmanager
	 * @return int
	 */
	public function addMoreActionsButtons($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		if (!$this->isInvoiceContext($parameters)) {
			return 0;
		}
		if (!isModEnabled('vivescfdi')) {
			return 0;
		}
		if (!function_exists('getDolGlobalInt') || !getDolGlobalInt('VIVESCFDI_ENABLED', 1)) {
			return 0;
		}
		if (!$this->userCanStamp($user)) {
			return 0;
		}
		if (isModEnabled('cfdixml') && function_exists('getDolGlobalInt')
			&& !getDolGlobalInt('VIVESCFDI_COEXIST_WITH_CFDIXML', 1)) {
			return 0;
		}

		$langs->load('vivescfdi@vivescfdi');

		$status = (int) ($object->status ?? $object->statut ?? 0);
		$isValidated = ($status === 1 || $status === 2);
		$uuid = !empty($object->array_options['options_vivescfdi_uuid'])
			? (string) $object->array_options['options_vivescfdi_uuid'] : '';

		if ($isValidated) {
			$ajaxUrl = dol_buildpath('/vivescfdi/ajax/stamp.php', 1);
			// AJAX must use currentToken() (NOTOKENRENEWAL on endpoint) — not newToken()
			$token = function_exists('currentToken') ? currentToken() : newToken();
			$id = (int) $object->id;

			// Config once for AJAX handlers
			print '<script type="text/javascript">/* vivescfdi ajax */'
				.'window.VivesCfdiAjax='.json_encode(array(
					'url' => $ajaxUrl,
					'token' => $token,
					'id' => $id,
					'i18n' => array(
						'working' => $langs->trans('VivesCfdiAjaxWorking'),
						'stampWorking' => $langs->trans('VivesCfdiAjaxStampWorking'),
						'previewWorking' => $langs->trans('VivesCfdiAjaxPreviewWorking'),
						'network' => $langs->trans('VivesCfdiAjaxNetworkError'),
						'csdRequired' => $langs->trans('VivesCfdiCsdRequired'),
					),
				), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).';'
				.'</script>';

			print '<a class="butAction" href="#" id="vivescfdi-btn-preview" data-action="preview">'
				.$langs->trans('VivesCfdiPreview').'</a>';
			if ($uuid === '') {
				// Direct AJAX stamp — CSD lives in Cloud vault (PartnerEmitter / Finkok setup), not re-uploaded in Doli
				print '<a class="butAction" href="#" id="vivescfdi-btn-stamp" data-action="stamp">'
					.$langs->trans('VivesCfdiStamp').'</a>';
				// Optional override only if vault missing or admin needs another CSD
				$url = $_SERVER['PHP_SELF'].'?id='.$id.'&token='.urlencode($token);
				print ' <a class="butActionRefused" href="'.$url.'&action=vivescfdi_ask_stamp" title="'
					.dol_escape_htmltag($langs->trans('VivesCfdiStampWithCsdHelp')).'">'
					.$langs->trans('VivesCfdiStampWithCsd').'</a>';
			}

			// Lab: simulate PAC/UI errors so users learn the feedback UX
			if (!empty($user->admin) || (function_exists('getDolGlobalInt') && getDolGlobalInt('VIVESCFDI_ALLOW_ERROR_SIM', 1))) {
				print ' <a class="butActionDelete" href="#" id="vivescfdi-btn-sim-error" title="'
					.dol_escape_htmltag($langs->trans('VivesCfdiSimErrorHelp')).'">'
					.$langs->trans('VivesCfdiSimError').'</a>';
			}

			// Overlay + JS once
			$this->printAjaxAssets();
		}

		return 0;
	}

	/**
	 * Form for ephemeral CSD before stamp (never stored). Submitted via AJAX.
	 *
	 * @param array        $parameters
	 * @param CommonObject $object
	 * @param string       $action
	 * @param HookManager  $hookmanager
	 * @return int
	 */
	public function formConfirm($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		if (!$this->isInvoiceContext($parameters)) {
			return 0;
		}
		if ($action !== 'vivescfdi_ask_stamp') {
			return 0;
		}
		if (!isModEnabled('vivescfdi')) {
			return 0;
		}

		$langs->load('vivescfdi@vivescfdi');

		$ajaxUrl = dol_buildpath('/vivescfdi/ajax/stamp.php', 1);
		$token = function_exists('currentToken') ? currentToken() : newToken();

		$this->resprints = '';
		$this->resprints .= '<div id="vivescfdi-stamp-panel" class="info">';
		$this->resprints .= '<div>'.$langs->trans('VivesCfdiCsdEphemeralHelp').'</div>';
		$this->resprints .= '<form id="vivescfdi-stamp-form" method="POST" enctype="multipart/form-data" class="centpercent" style="margin-top:10px">';
		$this->resprints .= '<input type="hidden" name="token" value="'.dol_escape_htmltag($token).'">';
		$this->resprints .= '<input type="hidden" name="action" value="stamp">';
		$this->resprints .= '<input type="hidden" name="id" value="'.(int) $object->id.'">';
		$this->resprints .= '<table class="border centpercent">';
		$this->resprints .= '<tr><td class="titlefield">'.$langs->trans('VivesCfdiCsdCer').'</td>';
		$this->resprints .= '<td><input type="file" name="csd_cer" id="vivescfdi_csd_cer" accept=".cer,.pem,application/pkix-cert" required></td></tr>';
		$this->resprints .= '<tr><td>'.$langs->trans('VivesCfdiCsdKey').'</td>';
		$this->resprints .= '<td><input type="file" name="csd_key" id="vivescfdi_csd_key" accept=".key,.pem" required></td></tr>';
		$this->resprints .= '<tr><td>'.$langs->trans('VivesCfdiCsdPassphrase').'</td>';
		$this->resprints .= '<td><input type="password" name="csd_passphrase" id="vivescfdi_csd_pass" class="minwidth200" autocomplete="off"></td></tr>';
		$this->resprints .= '</table>';
		$this->resprints .= '<div class="center" style="margin-top:10px">';
		$this->resprints .= '<button type="submit" class="button button-save" id="vivescfdi-stamp-submit">'
			.$langs->trans('VivesCfdiStampConfirm').'</button>';
		$this->resprints .= ' &nbsp; <a class="button button-cancel" href="'.$_SERVER['PHP_SELF'].'?id='.(int) $object->id.'">'
			.$langs->trans('Cancel').'</a>';
		$this->resprints .= '</div>';
		$this->resprints .= '<div id="vivescfdi-stamp-msg" class="opacitymedium" style="margin-top:8px"></div>';
		$this->resprints .= '</form></div>';

		// Ensure ajax config (formConfirm often runs before action buttons)
		$this->resprints .= '<script type="text/javascript">/* vivescfdi stamp form */'
			.'window.VivesCfdiAjax='.json_encode(array(
				'url' => $ajaxUrl,
				'token' => $token,
				'id' => (int) $object->id,
				'i18n' => array(
					'working' => $langs->trans('VivesCfdiAjaxWorking'),
					'stampWorking' => $langs->trans('VivesCfdiAjaxStampWorking'),
					'previewWorking' => $langs->trans('VivesCfdiAjaxPreviewWorking'),
					'network' => $langs->trans('VivesCfdiAjaxNetworkError'),
					'csdRequired' => $langs->trans('VivesCfdiCsdRequired'),
				),
			), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).';'
			.'</script>';

		$this->printAjaxAssets(true);

		return 1;
	}

	/**
	 * Non-JS fallback (full page POST/GET).
	 *
	 * @param array        $parameters
	 * @param CommonObject $object
	 * @param string       $action
	 * @param HookManager  $hookmanager
	 * @return int
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		if (!$this->isInvoiceContext($parameters)) {
			return 0;
		}
		if (!in_array($action, array('vivescfdi_preview', 'vivescfdi_stamp', 'vivescfdi_ask_stamp'), true)) {
			return 0;
		}
		if ($action === 'vivescfdi_ask_stamp') {
			return 0;
		}

		if (!isModEnabled('vivescfdi')) {
			return 0;
		}
		if (!function_exists('getDolGlobalInt') || !getDolGlobalInt('VIVESCFDI_ENABLED', 1)) {
			return 0;
		}
		if (!$this->userCanStamp($user)) {
			accessforbidden();
			return -1;
		}

		$langs->load('vivescfdi@vivescfdi');

		if ($action === 'vivescfdi_preview') {
			$payload = $this->executePreview($object);
		} else {
			$payload = $this->executeStamp($object);
		}

		$this->flashPayloadMessages($payload);
		$action = '';
		return 0;
	}

	/**
	 * Public: preview invoice via Cloud (used by ajax + doActions).
	 *
	 * @param Facture|CommonObject $object
	 * @return array<string,mixed>
	 */
	public function executePreview(&$object)
	{
		return $this->executeOperation($object, 'preview');
	}

	/**
	 * Public: stamp invoice via Cloud (used by ajax + doActions).
	 * Expects ephemeral CSD in $_FILES / csd_passphrase.
	 *
	 * @param Facture|CommonObject $object
	 * @return array<string,mixed>
	 */
	public function executeStamp(&$object)
	{
		return $this->executeOperation($object, 'stamp');
	}

	/**
	 * Lab: simulate an error payload (no Cloud/PAC call).
	 *
	 * @param Facture|CommonObject $object
	 * @param string               $simCode e.g. CFDI40159
	 * @return array<string,mixed>
	 */
	public function executeSimulateError(&$object, $simCode)
	{
		global $langs;
		$langs->load('vivescfdi@vivescfdi');
		dol_include_once('/vivescfdi/class/VivesCfdiErrorCatalog.php');

		$simCode = strtoupper(trim((string) $simCode));
		if ($simCode === '' || !in_array($simCode, VivesCfdiErrorCatalog::simulatableCodes(), true)) {
			$simCode = 'CFDI40159';
		}
		$raw = VivesCfdiErrorCatalog::simulatedRawMessage($simCode);
		$messages = array(
			'mesgs' => array(),
			'warnings' => array($langs->trans('VivesCfdiSimErrorBanner')),
			'errors' => array(),
		);
		// Persist last error on invoice extras so it appears like a real failure
		if (is_object($object) && method_exists($object, 'fetch_optionals')) {
			if (!is_array($object->array_options)) {
				$object->array_options = array();
			}
			$object->array_options['options_vivescfdi_status'] = 'error';
			$object->array_options['options_vivescfdi_error'] = '[SIM] '.$raw;
			if (method_exists($object, 'insertExtraFields')) {
				$object->insertExtraFields();
			}
		}

		return $this->payloadFail('simulate', $simCode, $raw, $messages, array(
			'simulated' => true,
		));
	}

	/**
	 * @param Facture|CommonObject $object
	 * @param string               $operation preview|stamp
	 * @return array<string,mixed>
	 */
	protected function executeOperation(&$object, $operation)
	{
		global $langs, $mysoc, $user;

		$langs->load('vivescfdi@vivescfdi');
		$messages = array('mesgs' => array(), 'warnings' => array(), 'errors' => array());

		if (!isModEnabled('vivescfdi')
			|| (function_exists('getDolGlobalInt') && !getDolGlobalInt('VIVESCFDI_ENABLED', 1))) {
			return $this->payloadFail($operation, 'DISABLED', $langs->trans('VivesCfdiStampError', 'module disabled'), $messages);
		}
		if (!$this->userCanStamp($user)) {
			return $this->payloadFail($operation, 'FORBIDDEN', 'Access denied', $messages);
		}

		$status = (int) ($object->status ?? $object->statut ?? 0);
		if ($status !== 1 && $status !== 2) {
			$msg = $langs->trans('VivesCfdiInvoiceNotValidated');
			$messages['warnings'][] = $msg;
			return $this->payloadFail($operation, 'NOT_VALIDATED', $msg, $messages);
		}

		if (empty($object->lines) && method_exists($object, 'fetch_lines')) {
			$object->fetch_lines();
		}
		if (method_exists($object, 'fetch_optionals')) {
			$object->fetch_optionals();
		}

		$this->loadModuleClasses();

		$thirdparty = null;
		if (!empty($object->thirdparty) && is_object($object->thirdparty)) {
			$thirdparty = $object->thirdparty;
		} elseif (!empty($object->socid) && $object->socid > 0) {
			require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
			$thirdparty = new Societe($this->db);
			if ($thirdparty->fetch($object->socid) <= 0) {
				$thirdparty = null;
			}
		}

		$invoiceArray = VivesCfdiFactureAdapter::toArray($object, $mysoc, $thirdparty);

		try {
			$service = $this->buildService();
		} catch (Exception $e) {
			$msg = $langs->trans('VivesCfdiStampError', $e->getMessage());
			$messages['errors'][] = $msg;
			return $this->payloadFail($operation, 'CONFIG', $e->getMessage(), $messages);
		}

		$existingUuid = !empty($object->array_options['options_vivescfdi_uuid'])
			? (string) $object->array_options['options_vivescfdi_uuid']
			: '';
		$block = function_exists('getDolGlobalInt')
			? (bool) getDolGlobalInt('VIVESCFDI_BLOCK_IF_STAMPED', 1)
			: true;

		$filesOut = array();

		if ($operation === 'preview') {
			$result = $service->previewFromArray($invoiceArray, array(
				'existing_uuid' => $existingUuid,
			));
		} else {
			if ($block && $existingUuid !== '') {
				$msg = $langs->trans('VivesCfdiAlreadyStamped');
				$messages['warnings'][] = $msg;
				return $this->payloadFail($operation, 'ALREADY_STAMPED', $msg, $messages, array(
					'uuid' => $existingUuid,
				));
			}

			// CSD optional: Cloud vault for issuer RFC is the normal path.
			// Ephemeral upload only if user used "Timbrar con CSD" form.
			$opts = array(
				'block_if_stamped' => $block,
				'existing_uuid' => $existingUuid,
			);
			$csd = $this->readEphemeralCsdFromRequest();
			if ($csd !== null) {
				$opts['csd'] = $csd;
			}
			$result = $service->stampFromArray($invoiceArray, $opts);
			unset($csd, $opts);
		}

		$this->applyExtrafields($object, $result);

		if (!empty($result['ok']) && $operation === 'stamp') {
			$xmlB64 = $this->extractXmlBase64FromStampResult($result);
			if ($xmlB64 !== '') {
				$files = $this->saveStampDocuments($object, $xmlB64, $result['uuid'] ?? '');
				$filesOut = array(
					'xml' => !empty($files['xml']),
					'pdf' => !empty($files['pdf']),
					'rel_xml' => $files['rel_xml'] ?? null,
					'rel_pdf' => $files['rel_pdf'] ?? null,
					'error' => $files['error'] ?? null,
				);
				if (!empty($files['xml'])) {
					$messages['mesgs'][] = $langs->trans('VivesCfdiFilesSaved');
					if (empty($files['pdf'])) {
						$messages['warnings'][] = $langs->trans('VivesCfdiPdfMissing');
					}
				} elseif (!empty($files['error'])) {
					$messages['warnings'][] = $langs->trans('VivesCfdiFilesSaveError', $files['error']);
				}
			} else {
				$messages['warnings'][] = $langs->trans('VivesCfdiNoXmlInResponse');
				if (function_exists('dol_syslog')) {
					$keys = is_array($result['response'] ?? null) ? implode(',', array_keys($result['response'])) : 'null';
					dol_syslog('vivescfdi: stamp OK but no xml_base64; response keys='.$keys, LOG_WARNING);
				}
			}
		}

		if (!empty($result['ok'])) {
			if ($operation === 'preview') {
				$t = $result['totals'] ?? array();
				$messages['mesgs'][] = $langs->trans(
					'VivesCfdiPreviewOk',
					isset($t['subtotal']) ? price($t['subtotal']) : '—',
					isset($t['tax']) ? price($t['tax']) : '—',
					isset($t['total']) ? price($t['total']) : '—'
				);
				if (!empty($result['warnings']) && is_array($result['warnings'])) {
					foreach ($result['warnings'] as $w) {
						$messages['warnings'][] = (string) $w;
					}
				}
				$primary = $messages['mesgs'][0] ?? 'OK';
			} else {
				$primary = $langs->trans('VivesCfdiStampOk', $result['uuid']);
				$messages['mesgs'][] = $primary;
				if (!empty($result['mock'])) {
					$messages['warnings'][] = $langs->trans('VivesCfdiMockDisclaimer');
				}
			}

			return array(
				'ok' => true,
				'operation' => $operation,
				'message' => $primary,
				'messages' => $messages,
				'uuid' => $result['uuid'] ?? null,
				'status' => $result['status'] ?? ($operation === 'stamp' ? 'stamped' : 'preview_ok'),
				'totals' => $result['totals'] ?? array(),
				'files' => $filesOut,
				'mock' => !empty($result['mock']),
				'code' => null,
				'error' => null,
				'reload' => ($operation === 'stamp'),
			);
		}

		$msg = $result['error'] ?? 'error';
		$code = (string) ($result['code'] ?? 'ERROR');
		if ($code === 'ALREADY_STAMPED') {
			$messages['warnings'][] = $langs->trans('VivesCfdiAlreadyStamped');
			$primary = $langs->trans('VivesCfdiAlreadyStamped');
		} else {
			$primary = $langs->trans('VivesCfdiStampError', $msg);
			$messages['errors'][] = $primary;
		}

		return $this->payloadFail($operation, $code, $primary, $messages, array(
			'uuid' => $result['uuid'] ?? null,
		));
	}

	/**
	 * @param string               $operation
	 * @param string               $code
	 * @param string               $message
	 * @param array<string,array>  $messages
	 * @param array<string,mixed>  $extra
	 * @return array<string,mixed>
	 */
	protected function payloadFail($operation, $code, $message, array $messages, array $extra = array())
	{
		dol_include_once('/vivescfdi/class/VivesCfdiErrorCatalog.php');
		$ui = VivesCfdiErrorCatalog::enrich($code, $message);

		if (empty($messages['errors']) && empty($messages['warnings'])) {
			$messages['errors'][] = $ui['user_text'];
		} else {
			// Prepend human title so setEventMessages / alert show the tip
			array_unshift($messages['errors'], $ui['title'].' — '.$ui['tip']);
		}

		return array_merge(array(
			'ok' => false,
			'operation' => $operation,
			'message' => $ui['user_text'],
			'messages' => $messages,
			'uuid' => null,
			'status' => 'error',
			'totals' => array(),
			'files' => array(),
			'mock' => false,
			'code' => $ui['code'],
			'error' => $message,
			'error_ui' => $ui,
			'reload' => false,
		), $extra);
	}

	/**
	 * @param array<string,mixed> $payload
	 * @return void
	 */
	protected function flashPayloadMessages(array $payload)
	{
		$bags = $payload['messages'] ?? array();
		foreach (array('mesgs', 'warnings', 'errors') as $type) {
			if (empty($bags[$type]) || !is_array($bags[$type])) {
				continue;
			}
			foreach ($bags[$type] as $m) {
				setEventMessages((string) $m, null, $type);
			}
		}
	}

	/**
	 * Overlay + JS handlers (once per page).
	 *
	 * @param bool $asResprints append to resprints instead of print
	 * @return void
	 */
	protected function printAjaxAssets($asResprints = false)
	{
		static $printed = false;
		if ($printed) {
			return;
		}
		$printed = true;

		$html = <<<'HTML'
<div id="vivescfdi-ajax-overlay" style="display:none;position:fixed;inset:0;z-index:10000;background:rgba(0,0,0,.35);align-items:center;justify-content:center;">
  <div style="background:#fff;padding:22px 28px;border-radius:8px;box-shadow:0 8px 28px rgba(0,0,0,.25);max-width:420px;text-align:center;font-size:14px;">
    <div class="vivescfdi-spinner" style="margin:0 auto 12px;width:36px;height:36px;border:3px solid #ddd;border-top-color:#2c7be5;border-radius:50%;animation:vivescfdi-spin .8s linear infinite;"></div>
    <div id="vivescfdi-ajax-overlay-text">…</div>
  </div>
</div>
<style>
@keyframes vivescfdi-spin{to{transform:rotate(360deg)}}
#vivescfdi-ajax-overlay.is-on{display:flex!important}
#vivescfdi-stamp-msg.is-error{color:#c0392b}
#vivescfdi-stamp-msg.is-ok{color:#1e8449}
</style>
<script type="text/javascript">
(function () {
  if (window.__vivescfdiAjaxBound) return;
  window.__vivescfdiAjaxBound = true;

  function cfg() { return window.VivesCfdiAjax || {}; }
  function i18n(k, fb) { var c = cfg(); return (c.i18n && c.i18n[k]) || fb || k; }

  function showOverlay(text) {
    var el = document.getElementById('vivescfdi-ajax-overlay');
    var t = document.getElementById('vivescfdi-ajax-overlay-text');
    if (t) t.textContent = text || i18n('working', 'Working…');
    if (el) el.classList.add('is-on');
  }
  function hideOverlay() {
    var el = document.getElementById('vivescfdi-ajax-overlay');
    if (el) el.classList.remove('is-on');
  }
  function setMsg(text, ok) {
    var el = document.getElementById('vivescfdi-stamp-msg');
    if (el) {
      el.textContent = text || '';
      el.classList.remove('is-error', 'is-ok');
      if (text) el.classList.add(ok ? 'is-ok' : 'is-error');
    }
  }
  function flashLines(payload) {
    var bags = (payload && payload.messages) || {};
    var parts = [];
    ['errors','warnings','mesgs'].forEach(function (k) {
      (bags[k] || []).forEach(function (m) { parts.push(m); });
    });
    return parts.join('\n') || (payload && (payload.message || payload.error)) || '';
  }
  function notifyUser(text, ok, data) {
    setMsg(text, ok);
    showResultPanel(text, ok, data || null);
  }

  function showResultPanel(text, ok, data) {
    var panel = document.getElementById('vivescfdi-result-panel');
    if (!panel) {
      panel = document.createElement('div');
      panel.id = 'vivescfdi-result-panel';
      panel.setAttribute('role', 'alert');
      panel.style.cssText = 'position:fixed;z-index:10001;left:50%;top:12%;transform:translateX(-50%);max-width:560px;width:92%;background:#fff;border-radius:10px;box-shadow:0 12px 40px rgba(0,0,0,.28);padding:18px 20px;font-size:14px;line-height:1.45;';
      document.body.appendChild(panel);
    }
    var ui = (data && data.error_ui) ? data.error_ui : null;
    var border = ok ? '#1e8449' : '#c0392b';
    panel.style.borderTop = '5px solid ' + border;
    var html = '';
    if (ui && !ok) {
      html += '<div style="font-weight:700;font-size:16px;margin-bottom:8px;color:#c0392b">' + esc(ui.title || 'Error') + '</div>';
      html += '<div style="margin-bottom:6px"><strong>Qué hacer:</strong> ' + esc(ui.tip || '') + '</div>';
      html += '<div style="margin-bottom:6px"><strong>Dónde:</strong> ' + esc(ui.where || '') + '</div>';
      html += '<div style="margin-bottom:6px;opacity:.9"><strong>Código:</strong> <code>' + esc(ui.code || '') + '</code></div>';
      if (ui.message) {
        html += '<div style="margin-top:10px;padding:8px;background:#f8f8f8;border-radius:6px;font-size:12px;word-break:break-word"><strong>Detalle:</strong> ' + esc(ui.message) + '</div>';
      }
      if (data && data.simulated) {
        html += '<div style="margin-top:8px;color:#8e44ad;font-size:12px">Error simulado (lab) — no se llamó al PAC.</div>';
      }
    } else {
      html += '<div style="font-weight:700;font-size:16px;margin-bottom:8px;color:' + (ok ? '#1e8449' : '#c0392b') + '">'
        + (ok ? 'OK' : 'Error') + '</div>';
      html += '<div style="white-space:pre-wrap;word-break:break-word">' + esc(text || '') + '</div>';
    }
    html += '<div class="center" style="margin-top:14px"><button type="button" class="button" id="vivescfdi-result-close">Cerrar</button></div>';
    panel.innerHTML = html;
    panel.style.display = 'block';
    var btn = document.getElementById('vivescfdi-result-close');
    if (btn) btn.onclick = function () { panel.style.display = 'none'; };
  }
  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function postAjax(action, formData) {
    var c = cfg();
    if (!c.url) return Promise.reject(new Error('no url'));
    if (!formData) formData = new FormData();
    formData.set('action', action);
    formData.set('id', String(c.id || formData.get('id') || ''));
    if (c.token) formData.set('token', c.token);
    return fetch(c.url, {
      method: 'POST',
      body: formData,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) {
      return r.text().then(function (txt) {
        var data;
        try { data = JSON.parse(txt); }
        catch (e) {
          throw new Error(
            (txt && txt.replace(/<[^>]+>/g, ' ').trim().substring(0, 240))
            || ('HTTP ' + r.status)
          );
        }
        // Keep JSON body even on HTTP 4xx (business errors use 422)
        data._http = r.status;
        return data;
      });
    });
  }

  function handleResult(data) {
    hideOverlay();
    var text = flashLines(data) || ('Error ' + ((data && data.code) || ''));
    var ok = !!(data && data.ok);
    if (ok && data.reload) {
      notifyUser(text || 'OK', true, data);
      window.setTimeout(function () { window.location.reload(); }, 700);
      return;
    }
    notifyUser(text, ok, data);
  }

  document.addEventListener('click', function (ev) {
    var sim = ev.target.closest && ev.target.closest('#vivescfdi-btn-sim-error');
    if (sim) {
      ev.preventDefault();
      var codes = [
        'CFDI40159','CFDI40161','CFDI40147','CFDI40130',
        '705','720','CSD_REQUIRED','EMITTER_TOKEN_MISSING',
        'ALREADY_STAMPED','NOT_VALIDATED','API_ERROR'
      ];
      var pick = window.prompt(
        'Simular error (lab). Escriba un código:\n\n' + codes.join(', '),
        'CFDI40159'
      );
      if (!pick) return;
      showOverlay(i18n('working', 'Working…'));
      var fd = new FormData();
      fd.set('sim_code', pick.trim());
      postAjax('simulate', fd).then(handleResult).catch(function (err) {
        hideOverlay();
        notifyUser(i18n('network', 'Network error') + ': ' + (err && err.message ? err.message : err), false, null);
      });
      return;
    }

    var btn = ev.target.closest && ev.target.closest('#vivescfdi-btn-preview, #vivescfdi-btn-stamp');
    if (!btn) return;
    ev.preventDefault();
    var act = btn.getAttribute('data-action') || (btn.id === 'vivescfdi-btn-stamp' ? 'stamp' : 'preview');
    var working = act === 'stamp'
      ? i18n('stampWorking', 'Stamping…')
      : i18n('previewWorking', 'Preview…');
    showOverlay(working);
    postAjax(act).then(function (data) {
      if (data && !data.ok && data.code === 'CSD_REQUIRED') {
        hideOverlay();
        var id = (cfg().id || '');
        var tok = encodeURIComponent(cfg().token || '');
        if (window.confirm((data.message || i18n('csdRequired', 'CSD required')) + '\n\n¿Abrir formulario de CSD opcional?')) {
          window.location = window.location.pathname + '?id=' + id + '&token=' + tok + '&action=vivescfdi_ask_stamp';
        } else {
          notifyUser(data.message || i18n('csdRequired', 'CSD required'), false, data);
        }
        return;
      }
      handleResult(data);
    }).catch(function (err) {
      hideOverlay();
      notifyUser(i18n('network', 'Network error') + ': ' + (err && err.message ? err.message : err), false, null);
    });
  });

  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form || form.id !== 'vivescfdi-stamp-form') return;
    ev.preventDefault();
    var cer = form.querySelector('[name="csd_cer"]');
    var key = form.querySelector('[name="csd_key"]');
    if (!cer || !cer.files || !cer.files.length || !key || !key.files || !key.files.length) {
      setMsg(i18n('csdRequired', 'CSD required'), false);
      return;
    }
    var submit = document.getElementById('vivescfdi-stamp-submit');
    if (submit) submit.disabled = true;
    showOverlay(i18n('stampWorking', 'Stamping…'));
    setMsg('');
    var fd = new FormData(form);
    postAjax('stamp', fd).then(function (data) {
      if (submit) submit.disabled = false;
      handleResult(data);
    }).catch(function (err) {
      if (submit) submit.disabled = false;
      hideOverlay();
      setMsg(i18n('network', 'Network error') + ': ' + (err && err.message ? err.message : err), false);
    });
  });
})();
</script>
HTML;

		if ($asResprints) {
			$this->resprints .= $html;
		} else {
			print $html;
		}
	}

	/**
	 * Read CSD from multipart upload — not saved to disk/DB.
	 *
	 * @return array{cer:string,key:string,passphrase:string}|null
	 */
	public function readEphemeralCsdFromRequest()
	{
		if (empty($_FILES['csd_cer']['tmp_name']) || empty($_FILES['csd_key']['tmp_name'])) {
			return null;
		}
		if (!is_uploaded_file($_FILES['csd_cer']['tmp_name']) || !is_uploaded_file($_FILES['csd_key']['tmp_name'])) {
			return null;
		}
		$cer = file_get_contents($_FILES['csd_cer']['tmp_name']);
		$key = file_get_contents($_FILES['csd_key']['tmp_name']);
		@file_put_contents($_FILES['csd_cer']['tmp_name'], '');
		@file_put_contents($_FILES['csd_key']['tmp_name'], '');
		if ($cer === false || $cer === '' || $key === false || $key === '') {
			return null;
		}
		$pass = GETPOST('csd_passphrase', 'restricthtml');

		return array(
			'cer' => base64_encode($cer),
			'key' => base64_encode($key),
			'passphrase' => (string) $pass,
		);
	}

	/**
	 * @param array<string,mixed> $result
	 * @return string
	 */
	protected function extractXmlBase64FromStampResult(array $result)
	{
		$resp = $result['response'] ?? null;
		if (!is_array($resp)) {
			return '';
		}
		foreach (array('xml_base64', 'xmlBase64', 'stamped_xml_base64') as $k) {
			if (!empty($resp[$k]) && is_string($resp[$k])) {
				return $resp[$k];
			}
		}
		foreach (array('xml', 'stamped_xml', 'xml_stamped') as $k) {
			if (!empty($resp[$k]) && is_string($resp[$k]) && strpos($resp[$k], 'Comprobante') !== false) {
				return base64_encode($resp[$k]);
			}
		}
		if (!empty($resp['data']) && is_array($resp['data'])) {
			if (!empty($resp['data']['xml_base64']) && is_string($resp['data']['xml_base64'])) {
				return $resp['data']['xml_base64'];
			}
			if (!empty($resp['data']['xml']) && is_string($resp['data']['xml'])
				&& strpos($resp['data']['xml'], 'Comprobante') !== false) {
				return base64_encode($resp['data']['xml']);
			}
		}

		return '';
	}

	/**
	 * @param CommonObject $object
	 * @param string       $xmlBase64
	 * @param string       $uuid
	 * @return array{xml?: string, pdf?: string, error?: string, rel_xml?: string, rel_pdf?: string}
	 */
	protected function saveStampDocuments(&$object, $xmlBase64, $uuid)
	{
		dol_include_once('/vivescfdi/class/VivesCfdiDocumentStore.php');
		$xml = base64_decode($xmlBase64, true);
		if ($xml === false || $xml === '') {
			if (is_string($xmlBase64) && strpos($xmlBase64, 'Comprobante') !== false) {
				$xml = $xmlBase64;
			} else {
				return array('error' => 'xml_base64 invalid');
			}
		}
		$files = VivesCfdiDocumentStore::saveForInvoice($object, $xml, $uuid);
		if (!empty($files['rel_xml'])) {
			$object->array_options['options_vivescfdi_xml_path'] = $files['rel_xml'];
			if (method_exists($object, 'insertExtraFields')) {
				$object->insertExtraFields();
			}
		}
		if (function_exists('dol_syslog')) {
			dol_syslog(
				'vivescfdi: save docs facture_id='.(int) $object->id
				.' xml='.(!empty($files['xml']) ? '1' : '0')
				.' pdf='.(!empty($files['pdf']) ? '1' : '0')
				.' err='.($files['error'] ?? ''),
				LOG_INFO
			);
		}
		return $files;
	}

	/**
	 * Hook after Facture::createFromClone / createFromOrder / etc.
	 * Clears CFDI Cloud stamp extrafields so clones are not treated as already stamped.
	 *
	 * @param array             $parameters Hook meta (objFrom = source)
	 * @param CommonObject|null $object     New invoice
	 * @param string            $action
	 * @return int 0 = OK
	 */
	public function createFrom($parameters, &$object, &$action)
	{
		global $user;

		if (!isModEnabled('vivescfdi')) {
			return 0;
		}
		if (!is_object($object) || empty($object->id)) {
			return 0;
		}
		// Facture (customer invoice) only
		$element = (string) ($object->element ?? '');
		if ($element !== 'facture' && !($object instanceof Facture)) {
			return 0;
		}

		$cleared = self::clearStampExtrafieldsOnObject($object, $user);
		if ($cleared < 0) {
			$this->error = $object->error ?? 'vivescfdi clear stamp fields failed';
			dol_syslog(__METHOD__.' error: '.$this->error, LOG_ERR);

			return -1;
		}
		if ($cleared > 0) {
			dol_syslog(__METHOD__.' cleared vivescfdi stamp fields on facture_id='.(int) $object->id, LOG_INFO);
		}

		return 0;
	}

	/**
	 * Reset vivescfdi_* stamp extras on a facture (clone / replacement / credit note).
	 *
	 * @param CommonObject  $object
	 * @param User|null     $user
	 * @return int 1 if updated, 0 if nothing to do, <0 on error
	 */
	public static function clearStampExtrafieldsOnObject(&$object, $actor = null)
	{
		if (!is_object($object) || empty($object->id)) {
			return 0;
		}
		if (!is_array($object->array_options)) {
			$object->array_options = array();
		}
		// Ensure options loaded if empty
		if (method_exists($object, 'fetch_optionals')) {
			$object->fetch_optionals();
		}
		if (!is_array($object->array_options)) {
			$object->array_options = array();
		}

		$defaults = self::stampExtrafieldClearMap();
		foreach ($defaults as $key => $value) {
			// Always force clean state on clone / replacement paths
			$object->array_options[$key] = $value;
		}

		// Only write extrafields — never Facture::update().
		// update() can re-send fk_facture_source=0 and break FK
		// (fk_facture_fk_facture_source → llx_facture.rowid).
		if (method_exists($object, 'insertExtraFields')) {
			$result = $object->insertExtraFields();
			if ($result < 0) {
				return -1;
			}
		} else {
			return 0;
		}

		return 1;
	}

	/**
	 * Extrafield keys to wipe after clone (options_* form).
	 *
	 * @return array<string, string>
	 */
	public static function stampExtrafieldClearMap()
	{
		return array(
			'options_vivescfdi_uuid' => '',
			'options_vivescfdi_status' => 'none',
			'options_vivescfdi_cloud_id' => '',
			'options_vivescfdi_error' => '',
			'options_vivescfdi_stamp_date' => '',
			'options_vivescfdi_mock' => '0',
			'options_vivescfdi_xml_path' => '',
		);
	}

	/**
	 * @param array $parameters
	 * @return bool
	 */
	protected function isInvoiceContext($parameters)
	{
		$ctx = $parameters['currentcontext'] ?? '';
		if (is_array($ctx)) {
			return in_array('invoicecard', $ctx, true);
		}

		return $ctx === 'invoicecard';
	}

	/**
	 * @param User $user
	 * @return bool
	 */
	public function userCanStamp($user)
	{
		if (!empty($user->admin)) {
			return true;
		}
		if (method_exists($user, 'hasRight')) {
			if ($user->hasRight('vivescfdi', 'invoice', 'write')) {
				return true;
			}
			if ($user->hasRight('facture', 'facture', 'creer')) {
				return true;
			}
		}
		if (!empty($user->rights->facture->facture->creer)) {
			return true;
		}

		return false;
	}

	/**
	 * @return void
	 */
	protected function loadModuleClasses()
	{
		dol_include_once('/vivescfdi/class/VivesCfdiIdempotency.php');
		dol_include_once('/vivescfdi/class/VivesCfdiInvoiceMapper.php');
		dol_include_once('/vivescfdi/class/VivesCfdiApiClient.php');
		dol_include_once('/vivescfdi/class/VivesCfdiStampService.php');
		dol_include_once('/vivescfdi/class/VivesCfdiFactureAdapter.php');
	}

	/**
	 * @return VivesCfdiStampService
	 * @throws Exception
	 */
	protected function buildService()
	{
		$this->loadModuleClasses();

		$base = function_exists('getDolGlobalString')
			? getDolGlobalString('VIVESCFDI_API_BASE', 'https://demo-cfdi.vivescloud.com/api/v1')
			: 'https://demo-cfdi.vivescloud.com/api/v1';
		$key = function_exists('getDolGlobalString')
			? getDolGlobalString('VIVESCFDI_API_KEY', '')
			: '';
		$timeout = function_exists('getDolGlobalInt')
			? max(30, getDolGlobalInt('VIVESCFDI_TIMEOUT', 90))
			: 90;
		$allowHttp = function_exists('getDolGlobalInt')
			? (bool) getDolGlobalInt('VIVESCFDI_ALLOW_HTTP', 0)
			: false;

		$client = new VivesCfdiApiClient($base, $key, $timeout, $allowHttp);

		return new VivesCfdiStampService($client);
	}

	/**
	 * @param CommonObject        $object
	 * @param array<string,mixed> $result
	 * @return void
	 */
	protected function applyExtrafields(&$object, array $result)
	{
		if (empty($result['extrafields']) || !is_array($result['extrafields'])) {
			return;
		}
		if (!is_array($object->array_options)) {
			$object->array_options = array();
		}

		foreach ($result['extrafields'] as $key => $value) {
			if ($value === null && $key === 'options_vivescfdi_stamp_date') {
				if (!empty($result['ok']) && ($result['operation'] ?? '') === 'stamp') {
					$value = function_exists('dol_now') ? dol_now() : time();
				} else {
					continue;
				}
			}
			$object->array_options[$key] = $value;
		}

		if (method_exists($object, 'insertExtraFields')) {
			$object->insertExtraFields();
		}

		if (function_exists('dol_syslog')) {
			dol_syslog(
				'vivescfdi: '.$result['operation'].' ok='.(!empty($result['ok']) ? '1' : '0')
				.' facture_id='.(int) $object->id
				.' status='.($result['status'] ?? ''),
				LOG_INFO
			);
		}
	}
}
