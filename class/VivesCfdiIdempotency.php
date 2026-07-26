<?php
/* Copyright (C) 2026	Alex Vives Alcazar
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/VivesCfdiIdempotency.php
 * \ingroup vivescfdi
 * \brief   Deterministic Idempotency-Key for CFDI Cloud requests.
 */

/**
 * Builds stable keys so re-tries do not double-stamp when the API supports it.
 */
class VivesCfdiIdempotency
{
	/**
	 * Build key from scalar invoice identity fields.
	 *
	 * @param int|string   $entity
	 * @param int|string   $factureId
	 * @param string       $ref
	 * @param float|string $totalTtc
	 * @param int|string   $dateTs   Unix timestamp or date string
	 * @return string 64-char hex sha256
	 */
	public static function fromParts($entity, $factureId, $ref, $totalTtc, $dateTs)
	{
		$entity = (string) ((int) $entity);
		$factureId = (string) ((int) $factureId);
		$ref = trim((string) $ref);
		$total = number_format((float) $totalTtc, 2, '.', '');
		if (is_numeric($dateTs)) {
			$datePart = (string) ((int) $dateTs);
		} else {
			$datePart = (string) $dateTs;
		}

		$raw = $entity.'|'.$factureId.'|'.$ref.'|'.$total.'|'.$datePart;

		return hash('sha256', $raw);
	}

	/**
	 * Convenience from array (mapper / service).
	 *
	 * Expected keys: entity, id|facture_id, ref|facture_ref, total_ttc|total, date|date_ts
	 *
	 * @param array<string,mixed> $invoice
	 * @return string
	 */
	public static function fromInvoiceArray(array $invoice)
	{
		$entity = $invoice['entity'] ?? 1;
		$id = $invoice['id'] ?? $invoice['facture_id'] ?? 0;
		$ref = $invoice['ref'] ?? $invoice['facture_ref'] ?? '';
		$total = $invoice['total_ttc'] ?? $invoice['total'] ?? 0;
		$date = $invoice['date'] ?? $invoice['date_ts'] ?? 0;

		return self::fromParts($entity, $id, $ref, $total, $date);
	}
}
