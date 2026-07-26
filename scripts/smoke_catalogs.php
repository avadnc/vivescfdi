<?php
require '/var/www/html/master.inc.php';
dol_include_once('/vivescfdi/class/VivesCfdiCatalogClient.php');

$c = new VivesCfdiCatalogClient();
echo "=== list ===\n";
$idx = $c->listCatalogs();
echo "ok=".json_encode($idx['ok'] ?? null)." catalogs=".count($idx['catalogs'] ?? [])."\n";
echo "=== unidad H87 ===\n";
$u = $c->get('clave-unidad', 'H87');
echo json_encode($u['item'] ?? $u, JSON_UNESCAPED_UNICODE)."\n";
echo "=== prodserv servicio ===\n";
$items = $c->searchClaveProdServ('servicio', 3);
foreach ($items as $it) {
	echo $it['code'].' '.$it['label']."\n";
}
echo "=== unidad E48 ===\n";
$u2 = $c->get('clave-unidad', 'E48');
echo json_encode($u2['item'] ?? $u2, JSON_UNESCAPED_UNICODE)."\n";
