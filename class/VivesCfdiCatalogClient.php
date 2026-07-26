<?php
/* Copyright (C) 2026	Alex Vives Alcazar
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/VivesCfdiCatalogClient.php
 * \ingroup vivescfdi
 * \brief   Query CFDI Cloud SAT catalogs (ClaveProdServ, ClaveUnidad, …).
 */

/**
 * Thin client over GET /api/v1/cfdi/catalogs/*
 */
class VivesCfdiCatalogClient
{
	/** @var VivesCfdiApiClient */
	protected $api;

	/**
	 * @param VivesCfdiApiClient|null $api
	 */
	public function __construct($api = null)
	{
		if ($api instanceof VivesCfdiApiClient) {
			$this->api = $api;
			return;
		}
		dol_include_once('/vivescfdi/class/VivesCfdiApiClient.php');
		$base = function_exists('getDolGlobalString')
			? getDolGlobalString('VIVESCFDI_API_BASE', 'https://demo-cfdi.vivescloud.com/api/v1')
			: 'https://demo-cfdi.vivescloud.com/api/v1';
		$key = function_exists('getDolGlobalString')
			? getDolGlobalString('VIVESCFDI_API_KEY', '')
			: '';
		$timeout = function_exists('getDolGlobalInt')
			? max(10, getDolGlobalInt('VIVESCFDI_TIMEOUT', 30))
			: 30;
		$allowHttp = function_exists('getDolGlobalInt')
			? (bool) getDolGlobalInt('VIVESCFDI_ALLOW_HTTP', 0)
			: false;
		$this->api = new VivesCfdiApiClient($base, $key, $timeout, $allowHttp);
	}

	/**
	 * @return array<string,mixed>
	 */
	public function listCatalogs()
	{
		return $this->getJson('/cfdi/catalogs');
	}

	/**
	 * @param string $catalog e.g. clave-prod-serv, clave-unidad
	 * @param string $q
	 * @param int    $limit
	 * @param int    $offset
	 * @return array<string,mixed>
	 */
	public function search($catalog, $q = '', $limit = 20, $offset = 0)
	{
		$catalog = rawurlencode(trim((string) $catalog));
		$query = http_build_query(array(
			'q' => (string) $q,
			'limit' => max(1, min(100, (int) $limit)),
			'offset' => max(0, (int) $offset),
		));

		return $this->getJson('/cfdi/catalogs/'.$catalog.'?'.$query);
	}

	/**
	 * @param string $catalog
	 * @param string $code
	 * @return array<string,mixed>
	 */
	public function get($catalog, $code)
	{
		$catalog = rawurlencode(trim((string) $catalog));
		$code = rawurlencode(trim((string) $code));

		return $this->getJson('/cfdi/catalogs/'.$catalog.'/'.$code);
	}

	/**
	 * Shortcut ClaveProdServ search.
	 *
	 * @param string $q
	 * @param int    $limit
	 * @return list<array<string,mixed>>
	 */
	public function searchClaveProdServ($q, $limit = 20)
	{
		$r = $this->search('clave-prod-serv', $q, $limit);
		return is_array($r['items'] ?? null) ? $r['items'] : array();
	}

	/**
	 * Shortcut ClaveUnidad search.
	 *
	 * @param string $q
	 * @param int    $limit
	 * @return list<array<string,mixed>>
	 */
	public function searchClaveUnidad($q, $limit = 20)
	{
		$r = $this->search('clave-unidad', $q, $limit);
		return is_array($r['items'] ?? null) ? $r['items'] : array();
	}

	/**
	 * Use ApiClient via reflection-free thin GET.
	 * VivesCfdiApiClient only has protected request — duplicate minimal GET here.
	 *
	 * @param string $path
	 * @return array<string,mixed>
	 */
	protected function getJson($path)
	{
		// Prefer public health-style access if available
		if (method_exists($this->api, 'health') && $path === '/cfdi/health') {
			return $this->api->health();
		}

		// Build from globals same as ApiClient
		$base = function_exists('getDolGlobalString')
			? rtrim(getDolGlobalString('VIVESCFDI_API_BASE', 'https://demo-cfdi.vivescloud.com/api/v1'), '/')
			: 'https://demo-cfdi.vivescloud.com/api/v1';
		$key = function_exists('getDolGlobalString')
			? getDolGlobalString('VIVESCFDI_API_KEY', '')
			: '';
		$url = $base.$path;
		$headers = array('Accept: application/json');
		if ($key !== '') {
			$headers[] = 'Authorization: Bearer '.$key;
		}
		if (!function_exists('curl_init')) {
			throw new RuntimeException('ext-curl missing');
		}
		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_TIMEOUT, 30);
		$body = curl_exec($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$err = curl_error($ch);
		curl_close($ch);
		if ($body === false) {
			throw new RuntimeException('Catalog network error: '.$err);
		}
		$decoded = json_decode((string) $body, true);
		if (!is_array($decoded)) {
			throw new RuntimeException('Catalog invalid JSON HTTP '.$status);
		}
		if ($status >= 400) {
			throw new RuntimeException(
				'Catalog error: '.($decoded['error'] ?? ('HTTP '.$status))
			);
		}

		return $decoded;
	}
}
