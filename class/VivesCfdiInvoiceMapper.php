<?php
/* Copyright (C) 2026	Alex Vives Alcazar
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/VivesCfdiInvoiceMapper.php
 * \ingroup vivescfdi
 * \brief   Map Dolibarr invoice data → CFDI Cloud JSON DTO (contract-first).
 *
 * Pure array mapper for unit tests. mapFromFacture() will wrap Facture objects later.
 */

/**
 * Builds the payload expected by VivesCloud CfdiCloudApi stub / engine.
 *
 * Shape (issuer top-level — matches stub validateDocumentPayload):
 * document, issuer, receiver, lines[], totals, meta
 */
class VivesCfdiInvoiceMapper
{
	/**
	 * Map a normalized invoice array to API payload.
	 *
	 * @param array<string,mixed> $invoice See test/fixtures/invoice_array_minimal.json
	 * @return array<string,mixed>
	 * @throws InvalidArgumentException
	 */
	public function mapFromArray(array $invoice)
	{
		$linesIn = $invoice['lines'] ?? null;
		if (!is_array($linesIn) || count($linesIn) < 1) {
			throw new InvalidArgumentException('Invoice has no lines');
		}

		$issuer = $invoice['issuer'] ?? array();
		$receiver = $invoice['receiver'] ?? array();
		if (!is_array($issuer) || empty($issuer['rfc'])) {
			throw new InvalidArgumentException('Missing issuer.rfc');
		}
		if (!is_array($receiver) || empty($receiver['rfc'])) {
			throw new InvalidArgumentException('Missing receiver.rfc');
		}

		$lines = array();
		$subtotal = 0.0;
		$tax = 0.0;

		foreach ($linesIn as $line) {
			if (!is_array($line)) {
				continue;
			}
			$mapped = $this->mapLine($line);
			$lines[] = $mapped;
			$subtotal += (float) $mapped['amount'];
			foreach ($mapped['taxes'] as $t) {
				$tax += (float) ($t['amount'] ?? 0);
			}
		}

		if (count($lines) < 1) {
			throw new InvalidArgumentException('Invoice has no valid lines');
		}

		// Prefer invoice totals when present
		if (isset($invoice['total_ht'])) {
			$subtotal = (float) $invoice['total_ht'];
		}
		if (isset($invoice['total_tva'])) {
			$tax = (float) $invoice['total_tva'];
		}
		$total = isset($invoice['total_ttc'])
			? (float) $invoice['total_ttc']
			: ($subtotal + $tax);

		$type = $this->mapDocumentType($invoice);
		$currency = strtoupper(trim((string) ($invoice['multicurrency_code'] ?? 'MXN')));
		if ($currency === '' || strlen($currency) !== 3) {
			$currency = 'MXN';
		}

		$dateTs = $invoice['date'] ?? time();
		if (is_numeric($dateTs)) {
			$dateIso = gmdate('Y-m-d\TH:i:s', (int) $dateTs);
		} else {
			$dateIso = (string) $dateTs;
		}

		$serie = (string) ($invoice['serie'] ?? '');
		$folio = (string) ($invoice['folio'] ?? $this->guessFolio($invoice['ref'] ?? ''));

		return array(
			'document' => array(
				'type' => $type,
				'serie' => $serie,
				'folio' => $folio,
				'currency' => $currency,
				'payment_form' => (string) ($invoice['payment_form'] ?? '99'),
				'payment_method' => (string) ($invoice['payment_method'] ?? 'PUE'),
				'cfdi_use' => (string) ($invoice['cfdi_use'] ?? ($receiver['cfdi_use'] ?? 'G03')),
				'date' => $dateIso,
			),
			'issuer' => array(
				'rfc' => strtoupper(trim((string) $issuer['rfc'])),
				'name' => (string) ($issuer['name'] ?? ''),
				'zip' => (string) ($issuer['zip'] ?? ''),
				'regime' => (string) ($issuer['regime'] ?? ''),
			),
			'receiver' => array(
				'rfc' => strtoupper(trim((string) $receiver['rfc'])),
				'name' => (string) ($receiver['name'] ?? ''),
				'zip' => (string) ($receiver['zip'] ?? ''),
				'regime' => (string) ($receiver['regime'] ?? ''),
				'cfdi_use' => (string) ($receiver['cfdi_use'] ?? ($invoice['cfdi_use'] ?? 'G03')),
			),
			'lines' => $lines,
			'totals' => array(
				'subtotal' => round($subtotal, 2),
				'tax' => round($tax, 2),
				'total' => round($total, 2),
			),
			'meta' => array(
				'source' => 'dolibarr',
				'module' => 'vivescfdi',
				'entity' => (int) ($invoice['entity'] ?? 1),
				'facture_id' => (int) ($invoice['id'] ?? $invoice['facture_id'] ?? 0),
				'facture_ref' => (string) ($invoice['ref'] ?? $invoice['facture_ref'] ?? ''),
			),
		);
	}

	/**
	 * @param array<string,mixed> $line
	 * @return array<string,mixed>
	 */
	protected function mapLine(array $line)
	{
		$qty = (float) ($line['qty'] ?? 1);
		$unitPrice = (float) ($line['subprice'] ?? $line['unit_price'] ?? 0);
		$amount = isset($line['total_ht'])
			? (float) $line['total_ht']
			: round($qty * $unitPrice, 2);

		$tvaTx = (float) ($line['tva_tx'] ?? 0);
		$tvaAmount = isset($line['total_tva'])
			? (float) $line['total_tva']
			: round($amount * ($tvaTx / 100), 2);

		$opts = $line['array_options'] ?? array();
		if (!is_array($opts)) {
			$opts = array();
		}
		$productKey = (string) ($opts['options_claveprodserv'] ?? $line['product_key'] ?? '01010101');
		$unit = (string) ($opts['options_claveunidad'] ?? $line['unit'] ?? 'H87');

		$taxes = array();
		// IVA (including 0% as Exento when rate is 0 — V1 simple: always Tasa)
		$taxes[] = array(
			'type' => 'IVA',
			'factor' => 'Tasa',
			'rate' => round($tvaTx / 100, 6),
			'base' => round($amount, 2),
			'amount' => round($tvaAmount, 2),
		);

		return array(
			'description' => (string) ($line['desc'] ?? $line['description'] ?? ''),
			'qty' => $qty,
			'unit_price' => $unitPrice,
			'amount' => round($amount, 2),
			'unit' => $unit,
			'product_key' => $productKey,
			'taxes' => $taxes,
		);
	}

	/**
	 * @param array<string,mixed> $invoice
	 * @return string I|E|…
	 */
	protected function mapDocumentType(array $invoice)
	{
		// Dolibarr Facture::TYPE_STANDARD = 0, TYPE_CREDIT_NOTE = 2, …
		$type = $invoice['type'] ?? 0;
		if ((int) $type === 2) {
			return 'E';
		}
		if (!empty($invoice['document_type'])) {
			return (string) $invoice['document_type'];
		}

		return 'I';
	}

	/**
	 * @param string $ref
	 * @return string
	 */
	protected function guessFolio($ref)
	{
		$ref = (string) $ref;
		if ($ref === '') {
			return '';
		}
		// last numeric segment
		if (preg_match('/(\d+)\s*$/', $ref, $m)) {
			return $m[1];
		}

		return $ref;
	}
}
