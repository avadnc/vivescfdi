<?php
/* Copyright (C) 2026	Alex Vives Alcazar
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/VivesCfdiApiClient.php
 * \ingroup vivescfdi
 * \brief   HTTP client for VivesCloud CFDI Cloud API (health / preview / stamp).
 */

/**
 * Thin cURL client. Injectable transport for unit tests.
 */
class VivesCfdiApiClient
{
	/** @var string */
	protected $baseUrl;

	/** @var string */
	protected $apiKey;

	/** @var int */
	protected $timeout;

	/** @var bool */
	protected $allowHttp;

	/**
	 * Optional callable(string $method, string $url, array $headers, ?string $body): array{status:int,body:string,error?:string}
	 * @var callable|null
	 */
	protected $transport;

	/**
	 * @param string        $baseUrl   e.g. https://demo-cfdi.vivescloud.com/api/v1
	 * @param string        $apiKey    Bearer token
	 * @param int           $timeout   seconds
	 * @param bool          $allowHttp allow http:// for local lab only
	 * @param callable|null $transport mock transport for tests
	 */
	public function __construct($baseUrl, $apiKey = '', $timeout = 30, $allowHttp = false, $transport = null)
	{
		$this->baseUrl = rtrim(trim((string) $baseUrl), '/');
		$this->apiKey = (string) $apiKey;
		$this->timeout = max(1, (int) $timeout);
		$this->allowHttp = (bool) $allowHttp;
		$this->transport = $transport;
		$this->assertBaseUrl();
	}

	/**
	 * @return array<string,mixed>
	 * @throws RuntimeException
	 */
	public function health()
	{
		return $this->request('GET', '/cfdi/health');
	}

	/**
	 * @param array<string,mixed> $payload
	 * @param string|null         $idempotencyKey
	 * @return array<string,mixed>
	 * @throws RuntimeException
	 */
	public function preview(array $payload, $idempotencyKey = null)
	{
		return $this->request('POST', '/cfdi/preview', $payload, $idempotencyKey);
	}

	/**
	 * @param array<string,mixed> $payload
	 * @param string|null         $idempotencyKey
	 * @return array<string,mixed>
	 * @throws RuntimeException
	 */
	public function stamp(array $payload, $idempotencyKey = null)
	{
		return $this->request('POST', '/cfdi/stamp', $payload, $idempotencyKey);
	}

	/**
	 * @param string              $method
	 * @param string              $path
	 * @param array<string,mixed>|null $payload
	 * @param string|null         $idempotencyKey
	 * @return array<string,mixed>
	 * @throws RuntimeException
	 */
	protected function request($method, $path, $payload = null, $idempotencyKey = null)
	{
		$url = $this->baseUrl.$path;
		$headers = array(
			'Accept: application/json',
			'Content-Type: application/json',
		);
		if ($this->apiKey !== '') {
			$headers[] = 'Authorization: Bearer '.$this->apiKey;
		}
		if ($idempotencyKey !== null && $idempotencyKey !== '') {
			$headers[] = 'Idempotency-Key: '.$idempotencyKey;
		}

		$body = null;
		if ($payload !== null) {
			$body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			if ($body === false) {
				throw new RuntimeException('JSON encode failed for CFDI Cloud payload');
			}
		}

		if (is_callable($this->transport)) {
			$raw = call_user_func($this->transport, $method, $url, $headers, $body);
		} else {
			$raw = $this->curlTransport($method, $url, $headers, $body);
		}

		$status = (int) ($raw['status'] ?? 0);
		$rawBody = (string) ($raw['body'] ?? '');
		$err = (string) ($raw['error'] ?? '');

		if ($err !== '' && $status === 0) {
			throw new RuntimeException('CFDI Cloud network error: '.$err);
		}

		$decoded = json_decode($rawBody, true);
		if (!is_array($decoded)) {
			throw new RuntimeException(
				'CFDI Cloud invalid JSON (HTTP '.$status.'): '.substr($rawBody, 0, 200)
			);
		}

		if ($status === 401) {
			throw new RuntimeException(
				'CFDI Cloud unauthorized: '.($decoded['error'] ?? 'HTTP 401')
			);
		}
		if ($status >= 400) {
			$msg = $decoded['error'] ?? $decoded['message'] ?? ('HTTP '.$status);
			$code = $decoded['code'] ?? '';
			throw new RuntimeException(
				'CFDI Cloud error'.($code !== '' ? ' ['.$code.']' : '').': '.$msg
			);
		}

		return $decoded;
	}

	/**
	 * @param string      $method
	 * @param string      $url
	 * @param list<string> $headers
	 * @param string|null $body
	 * @return array{status:int,body:string,error?:string}
	 */
	protected function curlTransport($method, $url, array $headers, $body)
	{
		if (!function_exists('curl_init')) {
			return array('status' => 0, 'body' => '', 'error' => 'ext-curl missing');
		}

		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(10, $this->timeout));
		if ($body !== null) {
			curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
		}

		$response = curl_exec($ch);
		$errno = curl_errno($ch);
		$error = curl_error($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($errno) {
			return array('status' => 0, 'body' => '', 'error' => $error);
		}

		return array('status' => $status, 'body' => (string) $response);
	}

	/**
	 * @throws InvalidArgumentException
	 */
	protected function assertBaseUrl()
	{
		if ($this->baseUrl === '') {
			throw new InvalidArgumentException('VIVESCFDI_API_BASE is empty');
		}
		$parts = parse_url($this->baseUrl);
		$scheme = isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
		if ($scheme === 'https') {
			return;
		}
		if ($scheme === 'http' && $this->allowHttp) {
			return;
		}
		throw new InvalidArgumentException(
			'VIVESCFDI_API_BASE must be https:// (or http with allowHttp lab flag)'
		);
	}
}
