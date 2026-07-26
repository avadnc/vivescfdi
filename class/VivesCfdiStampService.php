<?php
/* Copyright (C) 2026	Alex Vives Alcazar
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/VivesCfdiStampService.php
 * \ingroup vivescfdi
 * \brief   Orchestrate preview/stamp against CFDI Cloud and build extrafield updates.
 *
 * Dependencies (Idempotency, Mapper, ApiClient) must be loaded by the caller:
 * - Dolibarr runtime: dol_include_once('/vivescfdi/class/...')
 * - PHPUnit: test/bootstrap.php
 */

/**
 * Pure orchestration (no Dolibarr DB). Unit-testable with a mocked API client.
 */
class VivesCfdiStampService
{
	/** @var VivesCfdiApiClient */
	protected $client;

	/** @var VivesCfdiInvoiceMapper */
	protected $mapper;

	/**
	 * @param VivesCfdiApiClient         $client
	 * @param VivesCfdiInvoiceMapper|null $mapper
	 */
	public function __construct(VivesCfdiApiClient $client, $mapper = null)
	{
		$this->client = $client;
		$this->mapper = $mapper instanceof VivesCfdiInvoiceMapper
			? $mapper
			: new VivesCfdiInvoiceMapper();
	}

	/**
	 * Preview without consuming PAC/cupo (server-side stub rules apply).
	 *
	 * @param array<string,mixed> $invoiceArray
	 * @param array<string,mixed> $options existing_uuid (string) — preserve stamped state
	 * @return array<string,mixed>
	 */
	public function previewFromArray(array $invoiceArray, array $options = array())
	{
		return $this->run('preview', $invoiceArray, $options);
	}

	/**
	 * Stamp via Cloud API.
	 *
	 * @param array<string,mixed> $invoiceArray
	 * @param array<string,mixed> $options block_if_stamped (bool), existing_uuid (string)
	 * @return array<string,mixed>
	 */
	public function stampFromArray(array $invoiceArray, array $options = array())
	{
		return $this->run('stamp', $invoiceArray, $options);
	}

	/**
	 * @param string              $operation preview|stamp
	 * @param array<string,mixed> $invoiceArray
	 * @param array<string,mixed> $options
	 * @return array<string,mixed>
	 */
	protected function run($operation, array $invoiceArray, array $options)
	{
		$existingUuid = (string) ($options['existing_uuid'] ?? '');
		$blockIfStamped = !empty($options['block_if_stamped']);

		if ($operation === 'stamp' && $blockIfStamped && $existingUuid !== '') {
			return $this->errorResult(
				$operation,
				'ALREADY_STAMPED',
				'Invoice already has CFDI Cloud UUID: '.$existingUuid,
				array('options_vivescfdi_status' => 'stamped')
			);
		}

		try {
			$payload = $this->mapper->mapFromArray($invoiceArray);
		} catch (Exception $e) {
			return $this->errorResult($operation, 'MAP_ERROR', $e->getMessage());
		}

		// Optional ephemeral CSD override (never persisted). Prefer Cloud vault when omitted.
		// options['csd'] = array('cer'=>base64, 'key'=>base64, 'passphrase'=>string)
		if ($operation === 'stamp' && !empty($options['csd']) && is_array($options['csd'])) {
			$payload['csd'] = array(
				'cer' => (string) ($options['csd']['cer'] ?? ''),
				'key' => (string) ($options['csd']['key'] ?? ''),
				'passphrase' => (string) ($options['csd']['passphrase'] ?? ''),
			);
		}

		$idem = VivesCfdiIdempotency::fromInvoiceArray($invoiceArray);

		try {
			if ($operation === 'preview') {
				// never send CSD on preview
				unset($payload['csd']);
				$response = $this->client->preview($payload, $idem);
			} else {
				$response = $this->client->stamp($payload, $idem);
			}
		} catch (Exception $e) {
			return $this->errorResult($operation, 'API_ERROR', $e->getMessage(), array(
				'options_vivescfdi_status' => 'error',
				'options_vivescfdi_error' => $e->getMessage(),
			));
		}

		if (empty($response['ok'])) {
			$msg = (string) ($response['error'] ?? $response['message'] ?? 'Unknown Cloud error');
			return $this->errorResult($operation, (string) ($response['code'] ?? 'CLOUD_ERROR'), $msg, array(
				'options_vivescfdi_status' => 'error',
				'options_vivescfdi_error' => $msg,
			));
		}

		$totals = is_array($response['totals'] ?? null) ? $response['totals'] : array();
		$warnings = is_array($response['warnings'] ?? null) ? $response['warnings'] : array();
		$mock = !empty($response['mock_pac']);

		if ($operation === 'preview') {
			// Do not downgrade a stamped invoice when re-previewing
			$existingUuid = (string) ($options['existing_uuid'] ?? '');
			$extra = array(
				'options_vivescfdi_error' => '',
			);
			if ($existingUuid === '') {
				$extra['options_vivescfdi_status'] = 'preview_ok';
				$extra['options_vivescfdi_mock'] = $mock ? '1' : '0';
			}

			return array(
				'ok' => true,
				'operation' => 'preview',
				'status' => $existingUuid !== '' ? 'stamped' : 'preview_ok',
				'uuid' => $existingUuid !== '' ? $existingUuid : null,
				'cloud_id' => null,
				'mock' => $mock,
				'error' => null,
				'totals' => $totals,
				'warnings' => $warnings,
				'response' => $response,
				'idempotency_key' => $idem,
				'extrafields' => $extra,
			);
		}

		// stamp
		$uuid = (string) ($response['uuid'] ?? '');
		if ($uuid === '') {
			return $this->errorResult($operation, 'NO_UUID', 'Stamp response without UUID', array(
				'options_vivescfdi_status' => 'error',
				'options_vivescfdi_error' => 'Stamp response without UUID',
			));
		}

		$cloudId = (string) ($response['id'] ?? '');
		$extra = array(
			'options_vivescfdi_uuid' => $uuid,
			'options_vivescfdi_status' => 'stamped',
			'options_vivescfdi_cloud_id' => $cloudId,
			'options_vivescfdi_error' => '',
			'options_vivescfdi_mock' => $mock ? '1' : '0',
			// stamp_date applied by actions layer with dol_now() when available
			'options_vivescfdi_stamp_date' => null,
		);

		return array(
			'ok' => true,
			'operation' => 'stamp',
			'status' => 'stamped',
			'uuid' => $uuid,
			'cloud_id' => $cloudId,
			'mock' => $mock,
			'error' => null,
			'totals' => $totals,
			'warnings' => $warnings,
			'response' => $response,
			'idempotency_key' => $idem,
			'extrafields' => $extra,
		);
	}

	/**
	 * @param string                    $operation
	 * @param string                    $code
	 * @param string                    $message
	 * @param array<string,mixed>       $extra
	 * @return array<string,mixed>
	 */
	protected function errorResult($operation, $code, $message, array $extra = array())
	{
		if (!isset($extra['options_vivescfdi_status'])) {
			$extra['options_vivescfdi_status'] = 'error';
		}
		if (!isset($extra['options_vivescfdi_error'])) {
			$extra['options_vivescfdi_error'] = $message;
		}

		return array(
			'ok' => false,
			'operation' => $operation,
			'status' => 'error',
			'code' => $code,
			'uuid' => null,
			'cloud_id' => null,
			'mock' => false,
			'error' => $message,
			'totals' => array(),
			'warnings' => array(),
			'response' => null,
			'idempotency_key' => null,
			'extrafields' => $extra,
		);
	}
}
