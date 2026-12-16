<?php
new \structure\BetaAmapPage(function($data) {

		if(FEATURE_BETA_AMAP === FALSE) {
			throw new NotExistsAction();
		}

		if(OTF_DEMO) {
			throw new FailAction('user\User::demo.write');
		}

	})
	->getCreateElement(fn($data) => \structure\BetaAmapLib::getNew($data->eUserOnline))
	// Les deux refus d'acceptCreate() se départagent ici : la candidature déjà déposée porte son message, l'absence de
	// ferme abonnée montre les offres sur la première ferme que le compte gère, seule à pouvoir s'abonner
	->create(function($data) {

		if(\structure\BetaAmapLib::getByUser($data->eUserOnline)->notEmpty()) {
			throw new FailAction('structure\\BetaAmap::user.duplicate');
		}

		if($data->e['cStructureSubscribed']->notEmpty()) {
			throw new ViewAction($data);
		}

		$data->eStructureManaged = $data->e['cStructure']->find(fn($eStructure) => $eStructure->canManage())->first() ?? new \structure\Structure();

		if($data->eStructureManaged->empty()) {
			$data->e->validate('acceptCreate');
		}

		$data->featureOffer = \structure\StructureLib::getFeatureOffer($data->eStructureManaged, \structure\Structure::FEATURE_AMAP_APPLICATION, TRUE);

		throw new ViewAction($data, ':locked');

	}, validate: ['canCreate'])
	// Un rechargement redemanderait l'adresse du formulaire, qui refuse une seconde proposition de la même personne
	->doCreate(fn($data) => throw new RedirectAction(\Lime::getHostUrl().'?success=structure\\BetaAmap::created'));
?>
