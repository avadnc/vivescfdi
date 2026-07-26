<?php
/**
 * Reproduce PDF gen for invoice 463 (line-add triggers generateDocument).
 */
require '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';

global $user, $langs, $conf;
if (is_object($user)) {
	$user->admin = 1;
	if (empty($user->id)) {
		$user->fetch(1);
		$user->getrights();
	}
}

$f = new Facture($db);
if ($f->fetch(463) <= 0) {
	fwrite(STDERR, "Invoice 463 not found\n");
	exit(1);
}
$f->fetch_lines();
echo "ref={$f->ref} model_pdf=".($f->model_pdf ?: getDolGlobalString('FACTURE_ADDON_PDF'))."\n";
echo "status=".($f->status ?? $f->statut)." lines=".count($f->lines)."\n";

try {
	$result = $f->generateDocument($f->model_pdf ?: getDolGlobalString('FACTURE_ADDON_PDF'), $langs);
	echo "generateDocument result=".var_export($result, true)."\n";
	if (!empty($f->error)) {
		echo "error=".$f->error."\n";
	}
	if (!empty($f->errors)) {
		echo "errors=".json_encode($f->errors)."\n";
	}
	echo "OK\n";
	exit(0);
} catch (Throwable $e) {
	fwrite(STDERR, "EXCEPTION: ".$e->getMessage()."\n".$e->getTraceAsString()."\n");
	exit(1);
}
