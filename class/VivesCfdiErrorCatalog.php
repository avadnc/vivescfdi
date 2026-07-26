<?php
/* Copyright (C) 2026	Alex Vives Alcazar
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/VivesCfdiErrorCatalog.php
 * \ingroup vivescfdi
 * \brief   Map PAC / Cloud / connector errors to user-facing guidance (es).
 */

/**
 * Enriches raw CFDI Cloud / Finkok / local errors for Dolibarr UI.
 */
class VivesCfdiErrorCatalog
{
	/**
	 * Known codes → how the user should react.
	 * Keys are uppercase; matching also scans message text.
	 *
	 * @return array<string,array{title:string,tip:string,where:string,severity:string}>
	 */
	public static function catalog()
	{
		return array(
			'CFDI40143' => array(
				'title' => 'El nombre del emisor no coincide con el RFC en el SAT',
				'tip' => 'El Nombre del emisor debe ser exactamente el de la constancia de situación fiscal (mayúsculas, sin razón social inventada).',
				'where' => 'Configuración empresa / emisor Cloud (RFC + razón social)',
				'severity' => 'issuer',
			),
			'CFDI40144' => array(
				'title' => 'El nombre del receptor no coincide con su RFC en el SAT',
				'tip' => 'En el tercero, ponga el nombre o razón social tal como aparece en la constancia del SAT (lista de RFC). Un nombre inventado con un RFC real se rechaza.',
				'where' => 'Terceros → ficha del cliente → Nombre / Razón social + RFC (idprof1)',
				'severity' => 'thirdparty',
			),
			'CFDI40145' => array(
				'title' => 'El código postal del emisor no coincide con el RFC',
				'tip' => 'LugarExpedicion debe ser un CP válido del emisor en el SAT.',
				'where' => 'Configuración de la empresa / emisor (CP)',
				'severity' => 'issuer',
			),
			'CFDI40147' => array(
				'title' => 'CP del receptor no está en la lista SAT del RFC',
				'tip' => 'El DomicilioFiscalReceptor debe ser el CP real del RFC ante el SAT. Con RFC genérico (XAXX/XEXX) use el CP del emisor (Lugar de expedición).',
				'where' => 'Tercero → Código postal, o confíe en el bypass genérico del módulo',
				'severity' => 'thirdparty',
			),
			'CFDI40159' => array(
				'title' => 'Régimen fiscal del receptor no coincide con su RFC',
				'tip' => 'En el tercero, revise Forma jurídica / régimen (ej. XAXX genérico o “Sin obligaciones” = 616). No use 612/601 con RFC genérico.',
				'where' => 'Terceros → ficha del cliente → Forma jurídica (régimen SAT)',
				'severity' => 'thirdparty',
			),
			'CFDI40161' => array(
				'title' => 'Uso de CFDI no válido para el régimen del receptor',
				'tip' => 'Con régimen 616 (sin obligaciones) o RFC XAXX/XEXX use Uso CFDI S01. Evite G03 en esos casos.',
				'where' => 'Factura (extra Uso CFDI) o tercero (Uso CFDI predeterminado)',
				'severity' => 'invoice',
			),
			'CFDI40130' => array(
				'title' => 'Falta el nodo Información Global',
				'tip' => 'Si el receptor es XAXX + “PÚBLICO EN GENERAL”, el CFDI de ingreso requiere complemento de factura global (no es una factura de cliente normal).',
				'where' => 'Use un RFC de cliente real, o flujo de factura global',
				'severity' => 'invoice',
			),
			'705' => array(
				'title' => 'XML con estructura inválida (PAC)',
				'tip' => 'El XML no pasó la validación estructural del PAC. Revise emisor/receptor, fechas, impuestos y que no falten nodos obligatorios.',
				'where' => 'Preview CFDI Cloud + datos del emisor/receptor',
				'severity' => 'xml',
			),
			'720' => array(
				'title' => 'El emisor no tiene CSD activo en el PAC',
				'tip' => 'En demo, el CSD del RFC emisor debe estar en vault Cloud o registrado en Finkok. En Doli no se guarda CSD; se resuelve en VivesCloud.',
				'where' => 'VivesCloud → emisor PartnerEmitter / vault CSD (demo-cfdi)',
				'severity' => 'cloud',
			),
			'CSD_REQUIRED' => array(
				'title' => 'No hay material para sellar el CFDI',
				'tip' => 'Configure el vault del emisor en Cloud o use “Timbrar con CSD (opcional)” solo como override temporal.',
				'where' => 'Cloud emisor o botón Timbrar con CSD',
				'severity' => 'cloud',
			),
			'EMITTER_TOKEN_MISSING' => array(
				'title' => 'Falta token PAC del emisor',
				'tip' => 'El RFC emisor no tiene token activo en PartnerEmitter. Regístrelo en backend demo-cfdi / VivesCloud.',
				'where' => 'demo-cfdi backend → emisores',
				'severity' => 'cloud',
			),
			'ALREADY_STAMPED' => array(
				'title' => 'La factura ya está timbrada',
				'tip' => 'Ya hay UUID. No se puede re-timbrar con el bloqueo activo. Use otra factura o limpie el UUID solo en laboratorio.',
				'where' => 'Ficha factura → extrafields Vives CFDI',
				'severity' => 'invoice',
			),
			'NOT_VALIDATED' => array(
				'title' => 'La factura no está validada',
				'tip' => 'Valide la factura (estado Validada) antes de preview/timbre.',
				'where' => 'Ficha factura → Validar',
				'severity' => 'invoice',
			),
			'CSRF' => array(
				'title' => 'Token de seguridad caducado',
				'tip' => 'Recargue la ficha de la factura e intente de nuevo (no use pestañas muy antiguas).',
				'where' => 'Recargar la página',
				'severity' => 'session',
			),
			'API_ERROR' => array(
				'title' => 'Error del servicio CFDI Cloud / PAC',
				'tip' => 'Lea el detalle del PAC abajo. Suele ser un código CFDI40xxx o de Finkok; aplique la corrección en receptor, emisor o líneas.',
				'where' => 'Mensaje técnico + ficha del tercero/factura',
				'severity' => 'cloud',
			),
			'NETWORK' => array(
				'title' => 'No hubo respuesta del Cloud',
				'tip' => 'Revise URL/API key en Setup Vives CFDI, conectividad y timeout (timbre real puede tardar 30–90 s).',
				'where' => 'Inicio → Configuración → Vives CFDI',
				'severity' => 'setup',
			),
			'SIMULATED' => array(
				'title' => 'Error simulado (laboratorio)',
				'tip' => 'Este error se generó a propósito para probar la UI. No se envió nada al PAC.',
				'where' => 'Solo prueba',
				'severity' => 'lab',
			),
		);
	}

	/**
	 * @param string $code
	 * @param string $rawMessage
	 * @return array{
	 *   code: string,
	 *   title: string,
	 *   message: string,
	 *   tip: string,
	 *   where: string,
	 *   severity: string,
	 *   user_text: string
	 * }
	 */
	public static function enrich($code, $rawMessage = '')
	{
		$code = strtoupper(trim((string) $code));
		$raw = trim((string) $rawMessage);
		$detected = self::detectCode($code, $raw);
		$cat = self::catalog();
		$entry = $cat[$detected] ?? null;

		if ($entry === null) {
			// Try CFDI##### patterns inside message
			if (preg_match('/\b(CFDI\d{5})\b/i', $raw, $m)) {
				$key = strtoupper($m[1]);
				if (isset($cat[$key])) {
					$detected = $key;
					$entry = $cat[$key];
				}
			}
		}
		if ($entry === null && preg_match('/\b(70[0-9]|72[0-9])\b/', $raw.$code, $m)) {
			$key = $m[1];
			if (isset($cat[$key])) {
				$detected = $key;
				$entry = $cat[$key];
			}
		}

		if ($entry === null) {
			$entry = array(
				'title' => 'Error de timbrado CFDI',
				'tip' => 'Revise el mensaje técnico. Si el código empieza por CFDI40, es validación SAT del PAC (datos del comprobante).',
				'where' => 'Mensaje técnico + ficha factura/tercero',
				'severity' => 'unknown',
			);
		}

		$title = $entry['title'];
		$tip = $entry['tip'];
		$where = $entry['where'];
		$userText = $title."\n\n"
			."Qué hacer: ".$tip."\n"
			."Dónde: ".$where
			.($raw !== '' ? "\n\nDetalle: ".$raw : '')
			.($detected !== '' ? "\nCódigo: ".$detected : '');

		return array(
			'code' => $detected !== '' ? $detected : ($code !== '' ? $code : 'ERROR'),
			'title' => $title,
			'message' => $raw !== '' ? $raw : $title,
			'tip' => $tip,
			'where' => $where,
			'severity' => $entry['severity'] ?? 'unknown',
			'severity' => 'error',
			'user_text' => $userText,
		);
	}

	/**
	 * @param string $code
	 * @param string $raw
	 * @return string
	 */
	protected static function detectCode($code, $raw)
	{
		$hay = $code.' '.$raw;
		if (preg_match('/\b(CFDI\d{5})\b/i', $hay, $m)) {
			return strtoupper($m[1]);
		}
		$code = strtoupper($code);
		if ($code !== '' && $code !== 'ERROR' && $code !== 'CLOUD_ERROR' && $code !== 'PAC_NO_UUID' && $code !== 'PAC_ERROR') {
			return $code;
		}
		if (preg_match('/\b(ALREADY_STAMPED|CSD_REQUIRED|EMITTER_TOKEN_MISSING|NOT_VALIDATED|CSRF|SIMULATED)\b/i', $hay, $m)) {
			return strtoupper($m[1]);
		}
		if (preg_match('/\b(705|720|300|301|303|304)\b/', $hay, $m)) {
			return $m[1];
		}
		if (stripos($hay, 'CFDI Cloud error') !== false || stripos($hay, 'PAC') !== false) {
			return 'API_ERROR';
		}

		return $code !== '' ? $code : 'ERROR';
	}

	/**
	 * Codes available for UI simulation (lab).
	 *
	 * @return list<string>
	 */
	public static function simulatableCodes()
	{
		return array(
			'CFDI40143',
			'CFDI40144',
			'CFDI40145',
			'CFDI40147',
			'CFDI40159',
			'CFDI40161',
			'CFDI40130',
			'705',
			'720',
			'CSD_REQUIRED',
			'EMITTER_TOKEN_MISSING',
			'ALREADY_STAMPED',
			'NOT_VALIDATED',
			'CSRF',
			'API_ERROR',
		);
	}

	/**
	 * Fake raw message for simulation (looks like PAC).
	 *
	 * @param string $code
	 * @return string
	 */
	public static function simulatedRawMessage($code)
	{
		$code = strtoupper(trim($code));
		$map = array(
			'CFDI40143' => 'CFDI40143 El campo Nombre del emisor, debe encontrarse en la lista de RFC inscritos no cancelados en el SAT.',
			'CFDI40144' => 'CFDI40144 El campo Nombre del receptor, debe encontrarse en la lista de RFC inscritos no cancelados en el SAT.',
			'CFDI40145' => 'CFDI40145 El campo LugarExpedicion no cumple con un patrón de CP válido para el emisor.',
			'CFDI40159' => 'CFDI40159 La clave del campo RegimenFiscalR no corresponde de acuerdo al RFC del receptor.',
			'CFDI40161' => 'CFDI40161 La clave del campo UsoCFDI debe corresponder con el tipo de persona y el régimen conforme al catálogo c_UsoCFDI.',
			'CFDI40147' => 'CFDI40147 El campo DomicilioFiscalReceptor del receptor, debe encontrarse en la lista de RFC inscritos no cancelados en el SAT.',
			'CFDI40130' => 'CFDI40130 Cuando el tipo de comprobante sea Ingreso y el Rfc del receptor sea XAXX010101000 y el Nombre sea PUBLICO EN GENERAL, el nodo Información Global debe existir.',
			'705' => '705 XML Estructura inválida',
			'720' => '720 RFC del Emisor no tiene Certificado Activo',
			'CSD_REQUIRED' => 'No hay CSD para firmar (vault Cloud vacío y sin override).',
			'EMITTER_TOKEN_MISSING' => 'No hay token activo para emisor en PartnerEmitter.',
			'ALREADY_STAMPED' => 'Invoice already has CFDI Cloud UUID',
			'NOT_VALIDATED' => 'Invoice is not validated',
			'CSRF' => 'Bad or missing CSRF token',
			'API_ERROR' => 'CFDI Cloud error [PAC_NO_UUID]: Error genérico de ejemplo del PAC',
		);

		return $map[$code] ?? ('Error simulado '.$code);
	}
}
