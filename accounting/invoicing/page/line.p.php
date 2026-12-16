<?php
new Page(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
		throw new NotExpectedAction('Accounting is not enabled');
	}

})
	->get('updateAccountNumber', function($data) {

		$ids = GET('ids', 'array');

		$data->cLine = \invoicing\Line::model()
			->select(['id', 'subtype', 'name', 'isNotInRaw', 'netPriceExcludingVat', 'vatAmount', 'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'), 'accountNumber', 'invoicing' => \invoicing\Line::getInvoicingSelectionForAccountNumber()])
			->whereId('IN', $ids)
			->getCollection();

		if($data->cLine->empty()) {
			throw new NotExpectedAction('Unknown lines to update');
		}

		foreach($data->cLine as $eLine) {
			$eLine->validate('acceptUpdateAccountNumber', 'acceptAccountNumberByPayments');
		}

		throw new \ViewAction($data);

	});

new \invoicing\LinePage(function($data) {

	\structure\StructureLib::load($data);

	$data->eStructure->validate('canManageAccounting');

	if($data->eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
		throw new NotExpectedAction('Accounting is not enabled');
	}

})
	->applyElement(function($data, \invoicing\Line $e) {

		\invoicing\Invoicing::model()
			->select(\invoicing\Line::getInvoicingSelectionForAccountNumber())
			->get($e['invoicing']);

	})
	// Le lot passe par LineLib::updateCollection() et non par doUpdateCollectionProperties(), qui boucle
	// sur update() : la règle apprise est une propriété du couple, et le cadriciel la ferait relire et
	// réécrire autant de fois que le lot compte de lignes.
	->post('doUpdateAccountNumberCollection', function($data) {

		$properties = \invoicing\Line::getSelection();
		$properties['invoicing'] = \invoicing\Line::getInvoicingSelectionForAccountNumber();

		$cLine = \invoicing\LineLib::getByIds(POST('ids', 'array'), $properties);

		if($cLine->empty()) {
			throw new NotExistsAction('invoicing\Line');
		}

		foreach($cLine as $eLine) {
			$eLine->validate('acceptUpdateAccountNumber', 'acceptAccountNumberByPayments');
		}

		// La valeur se construit une fois, sur la première ligne : le panneau n'en poste qu'une, et
		// updateCollection() l'écrit sur tout le lot.
		$eLine = $cLine->first();

		$fw = new FailWatch();

		$eLine->build(['accountNumber'], $_POST, new PropertyList('update'));

		$fw->validate();

		\invoicing\LineLib::updateCollection($cLine, $eLine, ['accountNumber']);

		throw new ReloadAction('invoicing', 'Line::updatedSeveral');

	})
	// Le compte se corrige aussi depuis le détail de la facture, en place. Même point d'écriture, donc
	// même apprentissage : LineLib::update() ne sait pas d'où vient la correction.
	// La trace, elle, se pose ici : c'est LineLib::updateCollection() qui la porte pour le lot, et la
	// correction en place ne passe que par update().
	->quick(['accountNumber'], action: function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_INVOICING_ACCOUNT, [
			'nLine' => 1,
			'accountNumber' => $data->e['accountNumber'],
		]);

		throw new ReloadLayerAction();

	}, validate: ['canUpdate', 'acceptUpdate', 'acceptUpdateAccountNumber', 'acceptAccountNumberByPayments']);
