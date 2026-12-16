<?php
// Le formulaire écrit sur sa propre lecture de la ligne, qui porte la structure entière dont ses
// champs lisent le pays, les moyens de paiement et les adresses. Les documents d'exemple lisent la
// ligne mémoïsée, que build() laisse intacte.
new \structure\StructurePage()
	->applyElement(function($data, \structure\Structure $e) {

		// Le droit de la structure dit « est membre » : ces formulaires demandent celui de la page de réglages qui y mène (décidé le 2026-11-20).
		$e->validate('canSettingsCommercialisation');

		\structure\StructureLib::connectDatabase($e);

		$data->eStructure = $e;

		$data->eConfiguration = \selling\ConfigurationLib::readByStructure($data->eStructure);

	})
	->update(function($data) {

		if($data->eStructure->hasAccounting() and $data->eStructure->isVatAccountingConfigured() === FALSE) {
			\structure\StructureLib::loadAccounting($data->eStructure);
		}

		throw new ViewAction($data);

	}, page: 'updateCommercialisation', addValidate: ['acceptExportSettings'])
	->update(function($data) {

		if($data->e->isVerifiedCountry() and $data->e->isLegalInfo()) {

			$data->eSaleExample = \selling\SaleLib::getExample($data->e, \selling\Customer::PRO);
			$data->cCustomize = \mail\CustomizeLib::getByStructure($data->eStructure);

			// Le champ propose le prochain numéro, et build() enregistre celui qui le précède.
			$data->eConfiguration['documentInvoices']++;

		}

		$data->tab = GET('tab', ['all', 'order-form', 'delivery-note', 'invoice', 'mails']);

		throw new ViewAction($data);

	}, page: 'updateDocuments', addValidate: ['isLegal', 'acceptDocuments'])
	->update(function($data) {

		// Sous l'échéancier d'un contrat d'AMAP, la carte règle une échéance par une recharge de la cagnotte
		$data->eConfiguration['amapProducer'] = \amap\ProducerLib::getMemorizedByProducer($data->eStructure)->notEmpty();

		throw new ViewAction($data);

	}, page: 'updateWallet', addValidate: ['acceptWalletSettings']);

new \selling\ConfigurationPage(fn($data) => \structure\StructureLib::connectByIds(\selling\Configuration::model(), [INPUT('id')]))
	->applyElement(function($data, \selling\Configuration $eConfiguration) {

		$eConfiguration['structure'] = \structure\StructureLib::getById($eConfiguration['structure'])->validateVerified();

	})
	->doUpdate(fn() => throw new ReloadAction('selling', 'Configuration::updated'), page: 'doUpdateCommercialisation', addValidate: ['acceptUpdateExportSettings'])
	->doUpdateProperties('doUpdateMarket', \selling\ConfigurationLib::PROPERTIES_MARKET, fn() => throw new ReloadAction('selling', 'Configuration::updated'), addValidate: ['acceptUpdateMarketSettings'])
	->doUpdateProperties('doUpdateDocuments', ['documentContacts', 'documentItemDetails', 'documentTarget', 'documentCopy', 'paymentMode'], fn() => throw new ReloadAction('selling', 'Configuration::updated'), addValidate: ['acceptUpdateDocuments'])
	->doUpdateProperties('doUpdateOrderForm', ['orderFormDelivery', 'orderFormPaymentCondition', 'orderFormHeader', 'orderFormFooter'], fn() => throw new ReloadAction('selling', 'Configuration::updated'), addValidate: ['acceptUpdateDocuments'])
	->doUpdateProperties('doUpdateDeliveryNote', ['deliveryNoteHeader', 'deliveryNoteFooter'], fn() => throw new ReloadAction('selling', 'Configuration::updated'), addValidate: ['acceptUpdateDocuments'])
	->doUpdateProperties('doUpdateInvoice', ['invoicePrefix', 'documentInvoices', 'invoiceDue', 'invoiceDueDays', 'invoiceDueMonth', 'invoiceSecondReminderDays', 'invoicePaymentCondition', 'invoiceHeader', 'invoiceFooter', 'invoiceCollection', 'invoiceVatArticle293', 'invoiceLateFees', 'invoiceDiscount'], fn() => throw new ReloadAction('selling', 'Configuration::updated'), addValidate: ['acceptUpdateDocuments'])
	->doUpdateProperties('doUpdateVat', ['defaultVat', 'defaultVatShipping'], fn() => throw new ReloadAction('selling', 'Configuration::updated'), addValidate: ['acceptUpdateVat']);

new \selling\ConfigurationPage(fn($data) => \structure\StructureLib::connectByIds(\selling\Configuration::model(), [INPUT('id')]))
	->applyElement(function($data, \selling\Configuration $eConfiguration) {

		$eConfiguration['structure'] = \structure\StructureLib::getById($eConfiguration['structure'])->validateVerified()->validate('acceptWalletSettings');

	})
	->doUpdateProperties('doUpdateWallet', ['walletPublic', 'walletShopNegative', 'walletShopPaymentStatus', 'walletOnline', 'walletOnlineMin', 'walletOnlineMax', 'walletOnlineDefault', 'walletHasAccounts', 'walletCustomerAccountNumber', 'walletGiftVoucherAccountNumber', 'walletShopAutoCreate'], fn() => throw new ReloadAction('selling', 'Configuration::updated'));

// Les trois pages des documents sont réunies dans updateDocuments, et une adresse gardée dans un favori y mène,
// sur l'onglet de son document.
new Page()
	->get('updateOrderForm', fn() => throw new PermanentRedirectAction('/selling/configuration:updateDocuments?'.http_build_query(['id' => GET('id', 'int'), 'tab' => 'order-form'])))
	->get('updateDeliveryNote', fn() => throw new PermanentRedirectAction('/selling/configuration:updateDocuments?'.http_build_query(['id' => GET('id', 'int'), 'tab' => 'delivery-note'])))
	->get('updateInvoice', fn() => throw new PermanentRedirectAction('/selling/configuration:updateDocuments?'.http_build_query(['id' => GET('id', 'int'), 'tab' => 'invoice'])));
?>
