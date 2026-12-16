<?php
new \payment\MethodPage()
	->getCreateElement(function($data) {

		return new \payment\Method([
			'structure' => \structure\StructureLib::getById(INPUT('structure'))->validate('acceptPaymentSettings'),
			'fqn' => NULL,
			'customerType' => \payment\Method::ALL,
		]);

	})
	->create()
	->doCreate(fn() => throw new ReloadAction('payment', 'Method::created'))
	// Une carte bancaire se crée par son prestataire, qui en fait le nom (`MethodLib::create()`)
	->create(function($data) {

		$data->e['cardProvider'] = NULL;
		$data->e['cardProviderOther'] = NULL;
		$data->e['cardKeysTaken'] = \payment\MethodLib::getCardKeys($data->e['structure']);

		throw new ViewAction($data);

	}, page: 'createProvider')
	->doCreate(fn() => throw new ReloadAction('payment', 'Method::created'), ['cardProvider', 'cardProviderOther', 'customerType', 'status'], 'doCreateProvider');

new \payment\MethodPage(function($data) {

	\user\ConnectionLib::checkLogged();

})
	->applyElement(function($data, \payment\Method $e) {

		$e->validate('canWrite');

		$data->eStructure = $e['structure'];

		\structure\Structure::model()
			->select('status', 'name', 'type')
			->get($data->eStructure);

		$data->eStructure->validate('active', 'acceptPaymentSettings');

	})
	->update(function($data) {

		$data->e['cCustomerLimit'] = \selling\CustomerLib::getForRestrictions($data->e['limitCustomers']);
		$data->e['cCustomerExclude'] = \selling\CustomerLib::getForRestrictions($data->e['excludeCustomers']);

		$data->e['cGroupLimit'] = \selling\CustomerGroupLib::getForRestrictions($data->e['limitGroups']);
		$data->e['cGroupExclude'] = \selling\CustomerGroupLib::getForRestrictions($data->e['excludeGroups']);

		$data->e['statusUpdatable'] = $data->e->acceptStatusUpdate();
		$data->e['cardKeysTaken'] = \payment\MethodLib::getCardKeys($data->e['structure'], $data->e);

		throw new ViewAction($data);

	})
	->doUpdate(fn() => throw new ReloadAction('payment', 'Method::updated'))
	->doUpdateProperties('doUpdateStatus', ['status'], fn($data) => throw new ViewAction($data), addValidate: ['acceptStatusUpdate'])
	->doDelete(fn() => throw new ReloadAction('payment', 'Method::deleted'));

new Page(function($data) {

	$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate('canManage', 'acceptPaymentSettings');

})
	->get('manage', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate('canManage', 'acceptPaymentSettings');
		$data->cMethod = \payment\MethodLib::getByStructure($data->eStructure, NULL, FALSE);

		$data->cCustomer = \selling\CustomerLib::getRestrictedByCollection($data->cMethod);
		$data->cCustomerGroup = \selling\CustomerGroupLib::getRestrictedByCollection($data->cMethod);

		foreach($data->cMethod as $eMethod) {

			$eMethod['statusUpdatable'] = $eMethod->acceptStatusUpdate();

			if($eMethod['statusUpdatable']) {
				continue;
			}

			// Le mode par SumUp ne perd son interrupteur qu'une fois le compte relié
			$eMethod['partnerLinked'] = match($eMethod['fqn']) {
				\payment\MethodLib::ONLINE_CARD => \payment\PartnerLib::isLinked($data->eStructure, \payment\Link::STRIPE),
				\payment\MethodLib::SUMUP_CARD => TRUE,
			};

		}

		$data->terminalOffer = \payment\TerminalLib::getMethodOffer($data->eStructure);

		throw new ViewAction($data);

	});

?>
