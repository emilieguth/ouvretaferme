<?php
/**
 * L'ancienne page Cotisations, dont la liste des adhérents a repris les vues : son adresse mène à la vue
 * qui lui répond, sous les mêmes droits, pour les favoris d'un bureau et l'historique du navigateur.
 * Sans la fonctionnalité des adhésions, la liste ignore le jeton (`CustomerLib::getWithout()`).
 */
new \structure\StructurePage()
	->read('/ferme/{id}/cotisations', function($data) {

		$url = \structure\StructureUi::urlAmapCustomers($data->e);

		if(GET('all', 'bool')) {
			throw new RedirectAction($url);
		}

		// La vue « sans adhésion » portait un nom cherché et le filtre des comptes, que la liste cumule à son jeton.
		$query = GET('missing', 'bool') ?
			array_filter([
				'withoutMembership' => 1,
				'withoutAccount' => GET('withoutAccount', 'bool') ? 1 : NULL,
				'name' => GET('name') !== '' ? GET('name') : NULL
			], fn($value) => $value !== NULL) :
			['membershipDue' => 1];

		throw new RedirectAction($url.'?'.http_build_query($query));

	}, validate: ['canManage', 'isAmap']);

new \amap\MembershipPage()
	->getElement(fn($data) => \amap\DistributionLib::readByElement('amap\\Membership', INPUT('id', '?int')))
	->getCreateElement(function($data) {

		// Une adhésion s'enregistre toujours pour un adhérent : depuis sa fiche, sa ligne ou un refus d'inscription.
		$eStructure = \structure\StructureLib::getById(\amap\DistributionLib::getAmapById('selling\\Customer', GET('customer', '?int')))->validate();
		\amap\DistributionLib::connectAmap($eStructure);
		$eCustomer = \selling\CustomerLib::getById(GET('customer'))->validate();

		return \amap\MembershipLib::getNew($eStructure, $eCustomer);

	})
	->applyElement(function($data, \amap\Membership $e) {

		// `amount.saleable` interroge la structure sur sa facturation, dont la sélection ne porte que l'id.
		$e['amap'] = \structure\StructureLib::getById($e['amap']['id']);
		$e['eConfiguration'] = \amap\ConfigurationLib::readByStructure($e['amap']);

	})
	// La porte de l'état se pose dans le corps : rouvert sur l'adhésion que la modification vient de
	// faire expirer, par le rechargement qui suit en page entière ou par son adresse, le panneau mène à
	// la liste des adhérents. Une adhésion annulée garde son refus.
	->update(function($data) {

		if($data->e['status'] === \amap\Membership::EXPIRED) {
			throw new RedirectAction(\structure\StructureUi::urlAmapCustomers($data->e['amap']), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->e->validate('acceptUpdate');

		// La page entière seule poste l'origine : le panneau recharge l'écran qu'il recouvre. La liste des
		// adhérents est la seule origine.
		$data->e['origin'] = (Route::getRequestedWith() === 'ajax') ? NULL : 'list';

		throw new ViewAction($data);

	}, validate: ['canUpdate'])
	->doUpdate(function($data) {

		// Sans origine postée, le panneau se recharge sur l'écran qu'il recouvre. La page entière en poste
		// une : recharger son adresse rouvrirait une adhésion que la nouvelle fin a pu faire expirer.
		if(POST('origin') === '') {
			throw new ReloadAction('amap', 'Membership::updated');
		}

		throw new RedirectAction(\structure\StructureUi::urlAmapCustomers($data->e['amap']).'?success='.urlencode('amap\Membership::updated'), httpStatus: 'HTTP/1.1 302 Found');

	})
	->doDelete(function($data) {

		throw new ReloadAction('amap', 'Membership::deleted');

	})
	->create(function($data) {

		\amap\MembershipLib::fillDefaults($data->e);

		$data->cMethod = \amap\ConfigurationLib::getMembershipMethodsOffice($data->e['eConfiguration']);

		throw new ViewAction($data);

	})
	->post('doCreate', function($data) {

		$e = \amap\MembershipLib::getNew(\structure\StructureLib::getById(POST('amap'))->validate());

		$e->validate('canCreate', 'acceptCreate');

		$fw = new FailWatch();

		$e->build(\amap\MembershipLib::getPropertiesCreate(), $_POST, new PropertyList('create'));

		$fw->validate();

		// Le moyen choisi est le règlement attendu de la cotisation, que le bureau pointe quand il le reçoit,
		// ou marque payé tout de suite sur « Réglée ». Ne rien choisir est permis.
		\amap\MembershipLib::buildPaid($e, $_POST);

		$fw->validate();

		\amap\MembershipLib::createOffice($e);

		if($e['paid']) {

			\amap\MembershipLib::payCreated(new Collection([$e]));

			throw new ReloadAction('amap', 'Membership::createdPaid');

		}

		throw new ReloadAction('amap', 'Membership::created');

	});
?>
