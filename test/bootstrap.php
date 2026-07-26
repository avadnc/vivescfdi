<?php
/**
 * Bootstrap PHPUnit — vivescfdi (pure unit tests, no Dolibarr DB).
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$moduleRoot = dirname(__DIR__);

require_once $moduleRoot.'/class/VivesCfdiIdempotency.php';
require_once $moduleRoot.'/class/VivesCfdiInvoiceMapper.php';
require_once $moduleRoot.'/class/VivesCfdiApiClient.php';
require_once $moduleRoot.'/class/VivesCfdiStampService.php';
// FactureAdapter needs Dolibarr — not loaded in pure unit tests
