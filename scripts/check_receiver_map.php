<?php
require '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/vivescfdi/class/VivesCfdiFactureAdapter.php');

$s = new Societe($db);
$s->fetch(65);
$s->fetch_optionals();
$f = new Facture($db);
$f->fetch(463);
$f->fetch_lines();
$f->fetch_optionals();
$a = VivesCfdiFactureAdapter::toArray($f, $mysoc, $s);
echo "soc forme_juridique={$s->forme_juridique} code={$s->forme_juridique_code}\n";
echo "mapped receiver=".json_encode($a['receiver'], JSON_UNESCAPED_UNICODE)."\n";
