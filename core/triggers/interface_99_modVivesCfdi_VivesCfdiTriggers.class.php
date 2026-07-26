<?php
/* Copyright (C) 2026	Alex Vives Alcazar
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    core/triggers/interface_99_modVivesCfdi_VivesCfdiTriggers.class.php
 * \ingroup vivescfdi
 * \brief   BILL_CREATE: clear CFDI Cloud stamp extras on clone / replacement / credit note.
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

/**
 * Class InterfaceVivesCfdiTriggers
 */
class InterfaceVivesCfdiTriggers extends DolibarrTriggers
{
	/**
	 * @param DoliDB $db
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->name = preg_replace('/^Interface/i', '', get_class($this));
		$this->family = 'vivescfdi';
		$this->description = 'Clear vivescfdi stamp extrafields on invoice clone / replacement / credit note';
		$this->version = self::VERSION_DOLIBARR;
		$this->picto = 'fa-file';
	}

	/**
	 * @param string       $action
	 * @param CommonObject $object
	 * @param User         $user
	 * @param Translate    $langs
	 * @param Conf         $conf
	 * @return int <0 if KO, 0 if nothing done, >0 if OK
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('vivescfdi')) {
			return 0;
		}

		if ($action !== 'BILL_CREATE') {
			return 0;
		}

		if (!is_object($object) || empty($object->id)) {
			return 0;
		}

		// Clone UI (same pattern as cfdixml) or structural copy types
		$isClone = (GETPOST('action', 'aZ09') === 'confirm_clone' && GETPOST('confirm', 'alpha') === 'yes');
		$isReplacement = (defined('Facture::TYPE_REPLACEMENT')
			&& (int) ($object->type ?? 0) === (int) Facture::TYPE_REPLACEMENT);
		$isCreditNote = (defined('Facture::TYPE_CREDIT_NOTE')
			&& (int) ($object->type ?? 0) === (int) Facture::TYPE_CREDIT_NOTE);
		// createFromClone sets context on object before create(); may not survive into trigger
		$isCreateFromClone = !empty($object->context['createfromclone']);

		if (!$isClone && !$isReplacement && !$isCreditNote && !$isCreateFromClone) {
			return 0;
		}

		dol_include_once('/vivescfdi/class/actions_vivescfdi.class.php');

		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		$invoice = new Facture($this->db);
		if ($invoice->fetch((int) $object->id) <= 0) {
			return 0;
		}
		$invoice->fetch_optionals();

		$res = ActionsVivescfdi::clearStampExtrafieldsOnObject($invoice, $user);
		if ($res < 0) {
			$this->error = $invoice->error;
			$this->errors = $invoice->errors;

			return -1;
		}

		dol_syslog(
			__METHOD__.' cleared stamp fields facture_id='.(int) $invoice->id
			.' clone='.(int) $isClone.' repl='.(int) $isReplacement.' cn='.(int) $isCreditNote,
			LOG_INFO
		);

		return 1;
	}
}
