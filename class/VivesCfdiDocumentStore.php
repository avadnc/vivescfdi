<?php
/* Copyright (C) 2026	Alex Vives Alcazar
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/VivesCfdiDocumentStore.php
 * \ingroup vivescfdi
 * \brief   Save stamped CFDI XML + simple PDF into invoice documents (ECM tab).
 */

/**
 * Persist CFDI files next to the invoice so they appear in "Archivos vinculados".
 * Does not handle CSD (never stored).
 */
class VivesCfdiDocumentStore
{
	/**
	 * @param Facture|CommonObject $object
	 * @param string               $xmlContent raw XML
	 * @param string               $uuid
	 * @return array{xml?: string, pdf?: string, error?: string}
	 */
	public static function saveForInvoice($object, $xmlContent, $uuid = '')
	{
		global $conf;

		$out = array();
		if (!is_object($object) || empty($object->ref)) {
			return array('error' => 'Invoice ref missing');
		}
		if ($xmlContent === '' || $xmlContent === false) {
			return array('error' => 'Empty XML');
		}

		$entity = !empty($object->entity) ? (int) $object->entity : (int) $conf->entity;
		if (empty($conf->facture->multidir_output[$entity])) {
			// fallback
			$dir = DOL_DATA_ROOT.'/facture/'.dol_sanitizeFileName($object->ref);
		} else {
			$dir = $conf->facture->multidir_output[$entity].'/'.dol_sanitizeFileName($object->ref);
		}

		if (!is_dir($dir)) {
			if (function_exists('dol_mkdir')) {
				dol_mkdir($dir);
			} else {
				@mkdir($dir, 0775, true);
			}
		}
		if (!is_dir($dir) || !is_writable($dir)) {
			return array('error' => 'Cannot write documents dir: '.$dir);
		}

		$safeUuid = $uuid !== '' ? preg_replace('/[^A-Za-z0-9\-]/', '', $uuid) : date('YmdHis');
		$xmlName = dol_sanitizeFileName($object->ref).'_'.$safeUuid.'.xml';
		$pdfName = dol_sanitizeFileName($object->ref).'_'.$safeUuid.'.pdf';
		$xmlPath = $dir.'/'.$xmlName;
		$pdfPath = $dir.'/'.$pdfName;

		if (@file_put_contents($xmlPath, $xmlContent) === false) {
			return array('error' => 'Failed writing XML to '.$xmlPath);
		}
		$out['xml'] = $xmlPath;

		// Simple PDF representation (not full SAT layout; enough for download/archive)
		$pdfOk = self::writeSimplePdf($pdfPath, $object, $xmlContent, $uuid);
		if ($pdfOk) {
			$out['pdf'] = $pdfPath;
		}

		// Relative path for extrafield
		$out['rel_xml'] = dol_sanitizeFileName($object->ref).'/'.$xmlName;
		if ($pdfOk) {
			$out['rel_pdf'] = dol_sanitizeFileName($object->ref).'/'.$pdfName;
		}

		return $out;
	}

	/**
	 * Minimal PDF with UUID + key fiscal data extracted from XML.
	 *
	 * @param string $pdfPath
	 * @param object $object
	 * @param string $xml
	 * @param string $uuid
	 * @return bool
	 */
	protected static function writeSimplePdf($pdfPath, $object, $xml, $uuid)
	{
		// Prefer TCPDF from Dolibarr
		$tcpdf = DOL_DOCUMENT_ROOT.'/includes/tecnickcom/tcpdf/tcpdf.php';
		if (!is_file($tcpdf)) {
			$tcpdf = DOL_DOCUMENT_ROOT.'/includes/tcpdf/tcpdf.php';
		}
		if (!is_file($tcpdf)) {
			return false;
		}
		require_once $tcpdf;

		$meta = self::parseXmlMeta($xml);
		if ($uuid === '' && !empty($meta['uuid'])) {
			$uuid = $meta['uuid'];
		}

		try {
			$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
			$pdf->SetCreator('vivescfdi');
			$pdf->SetAuthor('Vives CFDI Cloud');
			$pdf->SetTitle('CFDI '.$object->ref);
			$pdf->setPrintHeader(false);
			$pdf->setPrintFooter(false);
			$pdf->SetMargins(15, 15, 15);
			$pdf->AddPage();
			$pdf->SetFont('helvetica', 'B', 14);
			$pdf->Cell(0, 10, 'Comprobante fiscal digital (CFDI 4.0)', 0, 1);
			$pdf->SetFont('helvetica', '', 10);
			$pdf->Ln(2);
			$pdf->MultiCell(0, 6, 'Factura Dolibarr: '.$object->ref, 0, 'L');
			$pdf->MultiCell(0, 6, 'UUID: '.$uuid, 0, 'L');
			if (!empty($meta['fecha_timbrado'])) {
				$pdf->MultiCell(0, 6, 'Fecha timbrado: '.$meta['fecha_timbrado'], 0, 'L');
			}
			$pdf->Ln(2);
			$pdf->SetFont('helvetica', 'B', 11);
			$pdf->Cell(0, 8, 'Emisor', 0, 1);
			$pdf->SetFont('helvetica', '', 10);
			$pdf->MultiCell(0, 6, ($meta['emisor_rfc'] ?? '').' — '.($meta['emisor_nombre'] ?? ''), 0, 'L');
			$pdf->SetFont('helvetica', 'B', 11);
			$pdf->Cell(0, 8, 'Receptor', 0, 1);
			$pdf->SetFont('helvetica', '', 10);
			$pdf->MultiCell(0, 6, ($meta['receptor_rfc'] ?? '').' — '.($meta['receptor_nombre'] ?? ''), 0, 'L');
			$pdf->Ln(2);
			$pdf->MultiCell(0, 6, 'SubTotal: '.($meta['subtotal'] ?? '—').'  Total: '.($meta['total'] ?? '—').' '.($meta['moneda'] ?? 'MXN'), 0, 'L');
			$pdf->Ln(4);
			$pdf->SetFont('helvetica', 'I', 9);
			$pdf->MultiCell(0, 5, "Representación impresa simplificada generada por vivescfdi.\nEl XML timbrado es el documento fiscal válido.\nVerificación SAT: https://verificacfdi.facturaelectronica.sat.gob.mx/", 0, 'L');

			// QR SAT (optional)
			if ($uuid !== '' && !empty($meta['emisor_rfc']) && !empty($meta['receptor_rfc']) && !empty($meta['total'])) {
				$tt = number_format((float) $meta['total'], 6, '.', '');
				$qr = 'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx'
					.'?id='.rawurlencode($uuid)
					.'&re='.rawurlencode($meta['emisor_rfc'])
					.'&rr='.rawurlencode($meta['receptor_rfc'])
					.'&tt='.rawurlencode($tt);
				try {
					$pdf->write2DBarcode($qr, 'QRCODE,M', 150, 40, 40, 40);
				} catch (Exception $e) {
					// ignore QR failures
				}
			}

			$pdf->Output($pdfPath, 'F');
			return is_file($pdfPath);
		} catch (Exception $e) {
			if (function_exists('dol_syslog')) {
				dol_syslog('vivescfdi PDF: '.$e->getMessage(), LOG_WARNING);
			}
			return false;
		}
	}

	/**
	 * @param string $xml
	 * @return array<string,string>
	 */
	protected static function parseXmlMeta($xml)
	{
		$meta = array();
		if (!is_string($xml) || $xml === '') {
			return $meta;
		}
		libxml_use_internal_errors(true);
		$sx = @simplexml_load_string($xml);
		if ($sx === false) {
			return $meta;
		}
		$sx->registerXPathNamespace('cfdi', 'http://www.sat.gob.mx/cfd/4');
		$sx->registerXPathNamespace('tfd', 'http://www.sat.gob.mx/TimbreFiscalDigital');
		$attrs = $sx->attributes();
		if ($attrs) {
			$meta['subtotal'] = (string) ($attrs['SubTotal'] ?? '');
			$meta['total'] = (string) ($attrs['Total'] ?? '');
			$meta['moneda'] = (string) ($attrs['Moneda'] ?? 'MXN');
		}
		$em = $sx->xpath('//cfdi:Emisor');
		if (!empty($em[0])) {
			$a = $em[0]->attributes();
			$meta['emisor_rfc'] = (string) ($a['Rfc'] ?? '');
			$meta['emisor_nombre'] = (string) ($a['Nombre'] ?? '');
		}
		$re = $sx->xpath('//cfdi:Receptor');
		if (!empty($re[0])) {
			$a = $re[0]->attributes();
			$meta['receptor_rfc'] = (string) ($a['Rfc'] ?? '');
			$meta['receptor_nombre'] = (string) ($a['Nombre'] ?? '');
		}
		$tfd = $sx->xpath('//tfd:TimbreFiscalDigital');
		if (!empty($tfd[0])) {
			$a = $tfd[0]->attributes();
			$meta['uuid'] = (string) ($a['UUID'] ?? '');
			$meta['fecha_timbrado'] = (string) ($a['FechaTimbrado'] ?? '');
		}
		return $meta;
	}
}
