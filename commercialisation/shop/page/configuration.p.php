<?php
new \shop\ShopPage(fn($data) => \structure\StructureLib::connectByIds(\shop\Shop::model(), [INPUT('id')]))
	->update(function($data) {

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		// Une AMAP règle sa boutique dans ses paramètres, sous son propre gabarit : cet écran est celui d'une ferme
		// (`StructureTemplate::build()` refuse l'AMAP). L'adresse reste servie, comme toute adresse déjà donnée, et conduit
		// l'AMAP à la carte de sa boutique dans ses paramètres.
		if($data->eStructure->isAmap()) {
			throw new RedirectAction(\structure\StructureUi::urlSettingsCommercialisation($data->eStructure).'#'.\amap\ConfigurationUi::getFeatureId('shop'));
		}

		$data->e['hasStripe'] = \payment\PartnerLib::isLinked($data->e['structure'], \payment\Link::STRIPE);
		$data->e['isSumupPayable'] = \payment\PartnerLib::isPayable($data->e['structure'], \payment\Link::SUMUP);
		$data->e['isSumupReconnect'] = \payment\PartnerLib::acceptReconnect($data->e['structure'], \payment\Link::SUMUP);

		$data->e['hasCardPartner'] = \shop\ShopLib::hasCardPartner($data->e['structure']);
		$data->e['cardPartner'] = \payment\ConfigurationLib::getCardPartner($data->e['structure']);
		$data->e['isCardPartnerNone'] = \payment\ConfigurationLib::isCardPartnerNone($data->e['structure']);

		$data->e['cCustomerLimit'] = \selling\CustomerLib::getForRestrictions($data->e['limitCustomers']);
		$data->e['cGroupLimit'] = \selling\CustomerGroupLib::getForRestrictions($data->e['limitGroups']);

		$data->e['cPaymentMethod'] = \payment\MethodLib::getByStructure($data->e['structure'], FALSE);

		$data->e['cDepartment'] = \shop\DepartmentLib::getByShop($data->e);

		if($data->e->acceptSharedCard()) {
			$data->e['cShare'] = \shop\ShareLib::getByShop($data->e);
			$data->e['cShareUnlinked'] = \shop\ShareLib::getUnlinkedByShop($data->e);
			$data->e['isSharedCardLinked'] = ($data->e['cShare']->notEmpty() and $data->e['cShareUnlinked']->empty());
			$data->e['cShareLinked'] = $data->e['cShare']->find(fn($eShare) => $data->e['cShareUnlinked']->offsetExists($eShare['structure']['id']) === FALSE);
			$data->e['sharesPending'] = $data->e['cShareUnlinked']->find(fn($eShare) => $eShare['cardState'] === \shop\SharedCardLib::SHARE_PENDING)->count();
		}

		$data->e['structure'] = $data->eStructure;
		\shop\OpenLib::prepareExample($data->e);

		$data->cCustomize = \mail\CustomizeLib::getByStructure($data->eStructure, $data->e);
		$data->eSaleExample = \selling\SaleLib::getExample($data->eStructure, \selling\Customer::PRIVATE, $data->e);
		$data->eSaleExample['paymentMethod'] = $data->e['hasPayment'] ? \payment\MethodLib::getByFqn($data->e['structure'], GET('paymentMethod', 'string', \payment\MethodLib::ONLINE_CARD)) : new \payment\Method();

		throw new ViewAction($data);

	});

new \shop\ShopPage(fn($data) => \structure\StructureLib::connectByIds(\shop\Shop::model(), [INPUT('id')]))
	->applyElement(function($data, \shop\Shop $e) {

		// Une propriété déléguée n'arrive porteuse que de son id, et `isAmap()` comme `acceptNotAmap()` pèsent le
		// type de la structure.
		$e['structure'] = \structure\StructureLib::getById($e['structure']);
		$e['hasCardPartner'] = \shop\ShopLib::hasCardPartner($e['structure']);

	})
	// Le seul réglage de sa boutique qu'une AMAP fait, depuis la carte « Boutique en ligne » de ses paramètres.
	->update(page: 'updateOutOfStock', addValidate: ['isAmap', 'acceptAmapShop'])
	->doUpdateProperties('doUpdateOutOfStock', ['outOfStock'], fn() => throw new ReloadAction('shop', 'Shop::updated'), addValidate: ['isAmap', 'acceptAmapShop'])
	->doUpdate(fn() => throw new ReloadAction('shop', 'Shop::updated'), addValidate: ['acceptNotAmap'])
	->doUpdateProperties('doUpdatePayment', function(\shop\Shop $e) {
		$properties = ['paymentOffline', 'paymentOfflineHow', 'paymentTransfer', 'paymentTransferHow', 'paymentWallet'];
		if($e['hasCardPartner']) {
			$properties[] = 'paymentCard';
		}
		return $properties;
	}, fn() => throw new ReloadAction('shop', 'Shop::updated'), validate: ['canUpdate', 'acceptUpdate', 'isPersonal'])
	->doUpdateProperties('doUpdateSharedCard', ['paymentCard'], fn() => throw new ReloadAction('shop', 'Shop::updated'), validate: ['canUpdate', 'acceptUpdate', 'acceptSharedCard'])
	->doUpdateProperties('doUpdatePaymentMethod', ['paymentMethod'], fn() => throw new ReloadAction('shop', 'Shop::updated'), validate: ['canUpdate', 'acceptUpdate', 'isPersonal'])
	->doUpdateProperties('doUpdateEmail', ['emailNewSale', 'emailEndDate', 'emailOpen', 'emailOpenWeekday', 'emailOpenTime'], function($data) {
		throw new ReloadAction('shop', 'Shop::updated');
	}, addValidate: ['acceptNotAmap'])
	->doUpdateProperties('doUpdateTerms', ['terms', 'termsField'], fn() => throw new ReloadAction('shop', 'Shop::updated'), addValidate: ['acceptNotAmap']);
?>
