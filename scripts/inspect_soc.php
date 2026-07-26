<?php
require '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

$id = (int) ($argv[1] ?? 65);
$s = new Societe($db);
if ($s->fetch($id) <= 0) {
	fwrite(STDERR, "not found\n");
	exit(1);
}
$s->fetch_optionals();
echo "id={$s->id} name={$s->name}\n";
echo "idprof1={$s->idprof1}\n";
echo "tva_intra={$s->tva_intra}\n";
echo "zip={$s->zip}\n";
echo "forme_juridique_code={$s->forme_juridique_code}\n";
echo "forme_juridique={$s->forme_juridique}\n";
echo "typent_code={$s->typent_code}\n";
echo "country_code={$s->country_code}\n";
echo "array_options=".json_encode($s->array_options ?? array(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n";

// dictionary labels for forme_juridique
$sql = "SELECT code, libelle FROM ".MAIN_DB_PREFIX."c_forme_juridique WHERE code = '".$db->escape($s->forme_juridique_code)."'";
$q = $db->query($sql);
if ($q && ($o = $db->fetch_object($q))) {
	echo "dict_forme={$o->code} {$o->libelle}\n";
}

// cfdixml regimen catalog if exists
$sql = "SHOW TABLES LIKE '".$db->escape(MAIN_DB_PREFIX)."c_cfdixml_regimen%'";
$q = $db->query($sql);
while ($q && ($o = $db->fetch_object($q))) {
	echo "table=".$o->{array_keys((array) $o)[0]}."\n";
}
foreach (array('c_cfdixml_regimenfiscal', 'c_regimenfiscal', 'c_cfdixml_regimen') as $t) {
	$sql = "SELECT code, label FROM ".MAIN_DB_PREFIX.$t." WHERE code IN ('616','612','601') OR label LIKE '%obligacion%' LIMIT 10";
	$q = $db->query($sql);
	if ($q) {
		echo "from $t:\n";
		while ($r = $db->fetch_object($q)) {
			echo "  {$r->code} = {$r->label}\n";
		}
	}
}
