<?php
/* Copyright (C) 2026	Alex Vives Alcazar
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/VivesCfdiFactureAdapter.php
 * \ingroup vivescfdi
 * \brief   Build mapper invoice array from Dolibarr Facture + Societe + mysoc.
 */

/**
 * Adapts Dolibarr objects to the pure array contract of VivesCfdiInvoiceMapper.
 * Not used in pure unit tests (fixtures instead).
 */
class VivesCfdiFactureAdapter
{
	/**
	 * @param object      $facture    Facture (must have lines loaded)
	 * @param object|null $mysoc      Company
	 * @param object|null $thirdparty Societe receiver
	 * @return array<string,mixed>
	 */
	public static function toArray($facture, $mysoc = null, $thirdparty = null)
	{
		global $conf;

		if ($mysoc === null && isset($GLOBALS['mysoc'])) {
			$mysoc = $GLOBALS['mysoc'];
		}

		$issuerRfc = '';
		$issuerName = '';
		$issuerZip = '';
		$issuerRegime = '';

		if (is_object($mysoc)) {
			$issuerRfc = trim((string) ($mysoc->idprof1 ?? ''));
			$issuerName = (string) ($mysoc->name ?? '');
			$issuerZip = (string) ($mysoc->zip ?? '');
		}
		// Optional overrides via constants (Cloud/lab issuer — not CSD)
		if (function_exists('getDolGlobalString')) {
			if (getDolGlobalString('CFDIXML_RFC')) {
				$issuerRfc = trim(getDolGlobalString('CFDIXML_RFC'));
			}
			if (getDolGlobalString('VIVESCFDI_ISSUER_RFC')) {
				$issuerRfc = trim(getDolGlobalString('VIVESCFDI_ISSUER_RFC'));
			}
			if (getDolGlobalString('VIVESCFDI_ISSUER_NAME')) {
				$issuerName = trim(getDolGlobalString('VIVESCFDI_ISSUER_NAME'));
			}
			if (getDolGlobalString('VIVESCFDI_ISSUER_ZIP')) {
				$issuerZip = trim(getDolGlobalString('VIVESCFDI_ISSUER_ZIP'));
			}
			if (getDolGlobalString('VIVESCFDI_ISSUER_REGIME')) {
				$issuerRegime = trim(getDolGlobalString('VIVESCFDI_ISSUER_REGIME'));
			}
		}
		// common extrafield on company is not standard; allow array_options if present
		if ($issuerRegime === '' && is_object($mysoc) && !empty($mysoc->array_options['options_regimenfiscal'])) {
			$issuerRegime = (string) $mysoc->array_options['options_regimenfiscal'];
		}
		// Lab fallback if company has no real RFC yet
		if ($issuerRfc === '' || $issuerRfc === '123456') {
			$issuerRfc = function_exists('getDolGlobalString') && getDolGlobalString('VIVESCFDI_ISSUER_RFC')
				? trim(getDolGlobalString('VIVESCFDI_ISSUER_RFC'))
				: 'XIQB891116QE4';
			if ($issuerName === '' || $issuerName === (is_object($mysoc) ? (string) ($mysoc->name ?? '') : '')) {
				$issuerName = function_exists('getDolGlobalString') && getDolGlobalString('VIVESCFDI_ISSUER_NAME')
					? trim(getDolGlobalString('VIVESCFDI_ISSUER_NAME'))
					: 'BERENICE XIMO QUEZADA';
			}
			if ($issuerZip === '' || strlen(preg_replace('/\D/', '', $issuerZip)) < 5) {
				$issuerZip = function_exists('getDolGlobalString') && getDolGlobalString('VIVESCFDI_ISSUER_ZIP')
					? trim(getDolGlobalString('VIVESCFDI_ISSUER_ZIP'))
					: '21855';
			}
			if ($issuerRegime === '') {
				$issuerRegime = function_exists('getDolGlobalString') && getDolGlobalString('VIVESCFDI_ISSUER_REGIME')
					? trim(getDolGlobalString('VIVESCFDI_ISSUER_REGIME'))
					: '612';
			}
		}
		if ($issuerRegime === '') {
			$issuerRegime = '601';
		}
		if ($issuerZip === '') {
			$issuerZip = '00000';
		}

		// Default receptor: lista Finkok demo (CFDI 4.0) — no público general
		$receiverRfc = 'MASO451221PM4';
		$receiverName = 'MARIA OLIVIA MARTINEZ SAGAZ';
		$receiverZip = '80290';
		$receiverRegime = '612';
		$cfdiUse = 'G03';
		$isForeignReceiver = false;

		if (is_object($thirdparty)) {
			$tpRfc = trim((string) ($thirdparty->idprof1 ?? ''));
			if ($tpRfc === '') {
				$tpRfc = trim((string) ($thirdparty->tva_intra ?? ''));
			}
			$country = strtoupper(trim((string) ($thirdparty->country_code ?? '')));
			// Foreign thirdparty (not MX) → same CFDI path as XEXX (cfdixml)
			if ($country !== '' && $country !== 'MX') {
				$isForeignReceiver = true;
				$receiverRfc = 'XEXX010101000';
				$receiverName = !empty($thirdparty->name) ? (string) $thirdparty->name : $receiverName;
			} elseif (strlen($tpRfc) >= 12) {
				// Only use thirdparty fiscal data when it looks like a real RFC (12–13 chars)
				$receiverRfc = strtoupper(preg_replace('/\s+/', '', $tpRfc));
				if (!empty($thirdparty->name)) {
					$receiverName = (string) $thirdparty->name;
				}
				if (!empty($thirdparty->zip)) {
					$receiverZip = (string) $thirdparty->zip;
				}
				// Régimen SAT: extrafields cfdixml / genéricos, o forme_juridique Dolibarr
				// (ej. "616 - Sin obligaciones fiscales")
				$receiverRegime = self::resolveReceiverRegime($thirdparty, $receiverRegime);

				if (!empty($thirdparty->array_options['options_cfdixml_usocfdi_default'])) {
					$cfdiUse = (string) $thirdparty->array_options['options_cfdixml_usocfdi_default'];
				} elseif (!empty($thirdparty->array_options['options_usocfdi'])) {
					$cfdiUse = (string) $thirdparty->array_options['options_usocfdi'];
				}
			}
		}

		// Invoice-level fiscal extras (cfdixml style) — applied before generic bypass
		$opts = array();
		if (is_object($facture) && !empty($facture->array_options) && is_array($facture->array_options)) {
			$opts = $facture->array_options;
		}
		if (!empty($opts['options_cfdixml_usocfdi'])) {
			$cfdiUse = (string) $opts['options_cfdixml_usocfdi'];
		}
		if (!empty($opts['options_usocfdi'])) {
			$cfdiUse = (string) $opts['options_usocfdi'];
		}

		// Bypass SAT para RFC genérico nacional / extranjero (igual cfdixml):
		// DomicilioFiscalReceptor = CP del emisor (LugarExpedicion), régimen 616, Uso S01.
		$generic = self::applyGenericReceiverBypass(
			$receiverRfc,
			$receiverName,
			$receiverZip,
			$receiverRegime,
			$cfdiUse,
			$issuerZip,
			$isForeignReceiver
		);
		$receiverRfc = $generic['rfc'];
		$receiverName = $generic['name'];
		$receiverZip = $generic['zip'];
		$receiverRegime = $generic['regime'];
		$cfdiUse = $generic['cfdi_use'];

		$paymentForm = '99';
		$paymentMethod = 'PUE';
		if (!empty($opts['options_cfdixml_formapago'])) {
			$paymentForm = (string) $opts['options_cfdixml_formapago'];
		}
		if (!empty($opts['options_cfdixml_metodopago'])) {
			$paymentMethod = (string) $opts['options_cfdixml_metodopago'];
		}

		$lines = array();
		if (is_object($facture) && !empty($facture->lines) && is_array($facture->lines)) {
			foreach ($facture->lines as $line) {
				if (!is_object($line)) {
					continue;
				}
				// skip free text / subtotals with no amount if qty=0 and price=0
				$lineOpts = array();
				if (!empty($line->array_options) && is_array($line->array_options)) {
					$lineOpts = $line->array_options;
				}
				$lines[] = array(
					'desc' => (string) ($line->desc ?? $line->label ?? ''),
					'qty' => (float) ($line->qty ?? 0),
					'subprice' => (float) ($line->subprice ?? 0),
					'total_ht' => (float) ($line->total_ht ?? 0),
					'tva_tx' => (float) ($line->tva_tx ?? 0),
					'total_tva' => (float) ($line->total_tva ?? 0),
					'product_type' => (int) ($line->product_type ?? 0),
					'fk_product' => (int) ($line->fk_product ?? 0),
					'array_options' => $lineOpts,
				);
			}
		}

		$entity = 1;
		if (isset($facture->entity)) {
			$entity = (int) $facture->entity;
		} elseif (isset($conf->entity)) {
			$entity = (int) $conf->entity;
		}

		$date = is_object($facture) ? ($facture->date ?? time()) : time();
		$ref = is_object($facture) ? (string) ($facture->ref ?? '') : '';
		// serie/folio heuristic from ref like FA2607-0017
		$serie = '';
		$folio = $ref;
		if (preg_match('/^([A-Za-z]+).*?(\d+)\s*$/', $ref, $m)) {
			$serie = $m[1];
			$folio = $m[2];
		}

		return array(
			'id' => is_object($facture) ? (int) ($facture->id ?? 0) : 0,
			'ref' => $ref,
			'type' => is_object($facture) ? (int) ($facture->type ?? 0) : 0,
			'status' => is_object($facture) ? (int) ($facture->status ?? $facture->statut ?? 0) : 0,
			'entity' => $entity,
			'date' => $date,
			'multicurrency_code' => (function () use ($facture) {
				// Mexican CFDI lab/prod default: force MXN unless explicitly disabled
				if (!function_exists('getDolGlobalInt') || getDolGlobalInt('VIVESCFDI_FORCE_MXN', 1)) {
					return 'MXN';
				}
				if (!is_object($facture)) {
					return 'MXN';
				}
				$code = strtoupper(trim((string) ($facture->multicurrency_code ?? '')));
				if ($code === '' || $code === '0' || strlen($code) !== 3) {
					return 'MXN';
				}
				return $code;
			})(),
			'total_ht' => is_object($facture) ? (float) ($facture->total_ht ?? 0) : 0,
			'total_tva' => is_object($facture) ? (float) ($facture->total_tva ?? 0) : 0,
			'total_ttc' => is_object($facture) ? (float) ($facture->total_ttc ?? 0) : 0,
			'issuer' => array(
				'rfc' => $issuerRfc,
				'name' => $issuerName,
				'zip' => $issuerZip,
				'regime' => $issuerRegime !== '' ? $issuerRegime : '601',
			),
			'receiver' => array(
				'rfc' => $receiverRfc,
				'name' => $receiverName,
				'zip' => $receiverZip,
				'regime' => $receiverRegime,
				'cfdi_use' => $cfdiUse,
			),
			'lines' => $lines,
			'serie' => $serie,
			'folio' => $folio,
			'payment_form' => $paymentForm,
			'payment_method' => $paymentMethod,
			'cfdi_use' => $cfdiUse,
		);
	}

	/**
	 * SAT / cfdixml bypass for generic RFCs:
	 * - XAXX010101000 (nacional genérico / público en general / sin obligaciones)
	 * - XEXX010101000 (extranjero genérico) o tercero país != MX
	 *
	 * Normativa relevante: DomicilioFiscalReceptor debe ser el CP del emisor
	 * (mismo que LugarExpedicion), RegimenFiscalReceptor 616, UsoCFDI S01
	 * (catálogo c_UsoCFDI con régimen 616).
	 *
	 * @param string $rfc
	 * @param string $name
	 * @param string $zip
	 * @param string $regime
	 * @param string $cfdiUse
	 * @param string $issuerZip LugarExpedicion del emisor ya resuelto
	 * @param bool   $forceForeign thirdparty country != MX
	 * @return array{rfc:string,name:string,zip:string,regime:string,cfdi_use:string,generic:bool}
	 */
	protected static function applyGenericReceiverBypass(
		$rfc,
		$name,
		$zip,
		$regime,
		$cfdiUse,
		$issuerZip,
		$forceForeign = false
	) {
		$rfcU = strtoupper(preg_replace('/\s+/', '', (string) $rfc));
		$isNationalGeneric = ($rfcU === 'XAXX010101000');
		$isForeignGeneric = ($rfcU === 'XEXX010101000' || $forceForeign);

		if (!$isNationalGeneric && !$isForeignGeneric) {
			// Régimen 616 (sin obligaciones) en persona “real”: al menos Uso S01 si G03 inválido
			if ($regime === '616' && ($cfdiUse === '' || strtoupper($cfdiUse) === 'G03')) {
				$cfdiUse = 'S01';
			}

			return array(
				'rfc' => $rfcU !== '' ? $rfcU : $rfc,
				'name' => $name,
				'zip' => $zip,
				'regime' => $regime,
				'cfdi_use' => $cfdiUse,
				'generic' => false,
			);
		}

		// CP emisor = MAIN_INFO_SOCIETE_ZIP (cfdixml) o zip emisor del adapter
		$emisorCp = '';
		if (function_exists('getDolGlobalString')) {
			$emisorCp = preg_replace('/\D/', '', (string) getDolGlobalString('MAIN_INFO_SOCIETE_ZIP', ''));
		}
		if (strlen($emisorCp) < 5) {
			$emisorCp = preg_replace('/\D/', '', (string) $issuerZip);
		}
		if (strlen($emisorCp) < 5) {
			$emisorCp = preg_replace('/\D/', '', (string) $zip);
		}
		$emisorCp = substr($emisorCp !== '' ? $emisorCp : '00000', 0, 5);

		if ($isForeignGeneric) {
			$rfcU = 'XEXX010101000';
		} else {
			$rfcU = 'XAXX010101000';
		}

		return array(
			'rfc' => $rfcU,
			'name' => $name,
			// Mismo CP que el emisor (LugarExpedicion) — obligatorio en genéricos
			'zip' => $emisorCp,
			'regime' => '616',
			'cfdi_use' => 'S01',
			'generic' => true,
		);
	}

	/**
	 * Resolve SAT régimen fiscal code for receptor (3 digits).
	 * Prefer cfdixml / custom extrafields; else Dolibarr forme_juridique
	 * (label "616 - Sin obligaciones fiscales" → "616"), same idea as cfdixml getRegimenFiscal().
	 *
	 * @param object $thirdparty Societe
	 * @param string $default
	 * @return string
	 */
	protected static function resolveReceiverRegime($thirdparty, $default = '612')
	{
		$opts = array();
		if (!empty($thirdparty->array_options) && is_array($thirdparty->array_options)) {
			$opts = $thirdparty->array_options;
		}
		foreach (array(
			'options_cfdixml_regimenfiscal',
			'options_regimenfiscal',
			'options_regimen_fiscal',
		) as $k) {
			if (!empty($opts[$k])) {
				$code = self::normalizeRegimeCode((string) $opts[$k]);
				if ($code !== '') {
					return $code;
				}
			}
		}

		// forme_juridique_code → label "616 - Sin obligaciones fiscales"
		$fj = (string) ($thirdparty->forme_juridique_code ?? '');
		if ($fj !== '') {
			$label = '';
			if (function_exists('getFormeJuridiqueLabel')) {
				$label = (string) getFormeJuridiqueLabel($fj);
			} elseif (!empty($thirdparty->forme_juridique)) {
				$label = (string) $thirdparty->forme_juridique;
			} else {
				// Load company.lib if available
				if (defined('DOL_DOCUMENT_ROOT') && is_file(DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php')) {
					require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
					if (function_exists('getFormeJuridiqueLabel')) {
						$label = (string) getFormeJuridiqueLabel($fj);
					}
				}
			}
			if ($label !== '') {
				// "616 - Sin obligaciones fiscales" or just "616"
				$parts = preg_split('/\s*-\s*/', $label, 2);
				$code = self::normalizeRegimeCode(trim((string) ($parts[0] ?? '')));
				if ($code !== '') {
					return $code;
				}
			}
			// Sometimes forme_juridique_code itself is the SAT code
			$code = self::normalizeRegimeCode($fj);
			if ($code !== '') {
				return $code;
			}
		}

		return self::normalizeRegimeCode($default) ?: '612';
	}

	/**
	 * @param string $raw
	 * @return string 3-digit SAT code or empty
	 */
	protected static function normalizeRegimeCode($raw)
	{
		$raw = trim((string) $raw);
		if ($raw === '') {
			return '';
		}
		if (preg_match('/\b(\d{3})\b/', $raw, $m)) {
			return $m[1];
		}

		return '';
	}
}
