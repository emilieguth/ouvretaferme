<?php
/**
 * Les interrupteurs de la page Fonctionnalités. Les étapes `production.producer`, `time.production` et `hasHr.production` lisent le
 * type et les drapeaux de la structure, qu'un délégué ne garantit pas au-delà de son id : la structure se relit.
 */
new \structure\FeaturePage(fn($data) => \structure\StructureLib::connectByIds(\structure\Feature::model(), [INPUT('id')]))
	->applyElement(function($data, \structure\Feature $e) {
		$e['structure'] = \structure\StructureLib::getById($e['structure']);
	})
	// Une navigation complète et non un `ReloadAction` : la production ajoute ou retire son app du rail, qu'un
	// rechargement ajax ne redessine pas. La RH, plus bas, ne change que des onglets de l'écran.
	->doUpdateProperties('doUpdateProduction', ['production'], fn($data) => throw new RedirectAction(\structure\StructureUi::urlSettingsFeatures($data->e['structure']).'?success=structure\\'.($data->e['production'] ? 'Feature::enabledProduction' : 'Feature::disabledProduction')))
	->doUpdateProperties('doUpdateTime', ['time'], fn($data) => throw new ReloadAction('structure', $data->e['time'] ? 'Feature::enabledTime' : 'Feature::disabledTime'))
	// Une navigation complète, comme la production : l'entrée des cagnottes paraît ou disparaît du menu.
	->doUpdateProperties('doUpdateWallet', ['wallet'], fn($data) => throw new RedirectAction(\structure\StructureUi::urlSettingsFeatures($data->e['structure']).'?success=structure\\'.($data->e['wallet'] ? 'Feature::enabledWallet' : 'Feature::disabledWallet')))
	/**
	 * Posté par la page Fonctionnalités. La valeur arrive sous `value` et se construit
	 * sous le nom de la colonne : l'analyseur HTML abaisse les noms d'attributs, un `post-hasHr` posterait `hashr`.
	 */
	->write('doUpdateHr', function($data, \structure\Feature $e) {

		$fw = new \FailWatch();

		$e->build(['hasHr'], ['hasHr' => POST('value')]);

		$fw->validate();

		\structure\FeatureLib::update($e, ['hasHr']);

		throw new ReloadAction('structure', $e['hasHr'] ? 'Feature::enabledHr' : 'Feature::disabledHr');

	}, validate: ['canUpdate', 'acceptUpdate'])
	// Les abonnements, sur la forme de la RH. Une navigation complète, comme les cagnottes : l'entrée paraît ou disparaît du menu.
	->write('doUpdateContracts', function($data, \structure\Feature $e) {

		$fw = new \FailWatch();

		$e->build(['hasContracts'], ['hasContracts' => POST('value')]);

		$fw->validate();

		\structure\FeatureLib::update($e, ['hasContracts']);

		throw new RedirectAction(\structure\StructureUi::urlSettingsFeatures($e['structure']).'?success=structure\\'.($e['hasContracts'] ? 'Feature::enabledContracts' : 'Feature::disabledContracts'));

	}, validate: ['canUpdate', 'acceptUpdate'])
	/**
	 * Une bêta, nommée sous `beta` dans une liste fermée, sa valeur sous `value` comme la RH. Une navigation
	 * complète, comme la production : le tableau de bord change la section du menu et le point d'arrivée, la caisse
	 * le garde de déconnexion du gabarit, qu'un rechargement ajax ne redessine pas.
	 */
	->write('doUpdateBeta', function($data, \structure\Feature $e) {

		$beta = POST('beta', \structure\StructureSetting::BETAS, fn() => throw new NotExpectedAction('Beta'));

		$fw = new \FailWatch();

		$e->build([$beta], [$beta => POST('value')]);

		$fw->validate();

		\structure\FeatureLib::update($e, [$beta]);

		throw new RedirectAction(\structure\StructureUi::urlSettingsFeatures($e['structure']).'?success=structure\\'.($e[$beta] ? 'Feature::enabledBeta' : 'Feature::disabledBeta'));

	}, validate: ['canUpdate', 'acceptUpdate'])
	/**
	 * La fermeture du parcours d'un groupe, qui ramène à l'écran d'où on l'a ouvert. Une origine
	 * inconnue est refusée.
	 */
	->doUpdateProperties('doUpdateStart', ['hasStart'], function($data) {

		$origin = POST('origin', \structure\CommunityStartUi::ORIGINS, fn() => throw new NotExpectedAction('Origin'));

		throw new RedirectAction(\structure\CommunityStartUi::urlFinish($data->e['structure'], $origin));

	});

/**
 * La page Fonctionnalités d'un producteur, ouverte production éteinte : c'est là qu'on la rallume. Une AMAP a la
 * sienne (`amap/configuration`), un groupe aussi (`structure/community`).
 */
new Page()
	->get('/ferme/{id}/fonctionnalites', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('id'))->validate('canManage', 'acceptProduction');
		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->acceptBeta = $data->eStructure->acceptBeta();
		$data->featureOffer = $data->acceptBeta ? [] : \structure\StructureLib::getFeatureOffer($data->eStructure, \structure\Structure::FEATURE_BETA, TRUE);

		// Deux temps, jamais ensemble. Tant que les offres ne se prennent pas, l'écran annonce la réserve à venir :
		// isOpening() le dit quelle que soit la fonctionnalité demandée, la bêta est celle que la page interroge déjà.
		// Une fois les offres ouvertes, `acceptHrOffer()` dit si la structure tient celle qui allume la RH.
		$data->hrSubscription = \dashboard\DashboardLib::isOpening($data->eStructure, \structure\Structure::FEATURE_BETA);
		$data->acceptHrOffer = $data->eStructure->acceptHrOffer();

		$data->contractsOpen = \pass\PassSetting::isActive($data->eStructure);
		$data->contractsOffer = $data->eStructure->acceptFeature(\structure\Structure::FEATURE_CONTRACTS);
		$data->contractsActive = ($data->contractsOpen and \pass\PassLib::hasActive($data->eStructure));

		// Les téléphones de la caisse mobile, NULL là où la carte ne s'affiche pas. Sans l'offre, aucun ne peut
		// encaisser pour la structure, la liste n'a pas lieu d'être.
		if(
			\structure\StructureSetting::hasCommercialisationApp() and
			$data->eStructure->isSchool() === FALSE
		) {

			$data->marketMobileOpening = \dashboard\DashboardLib::isOpening($data->eStructure, \structure\Structure::FEATURE_MARKET_MOBILE);
			$data->marketMobileOffer = $data->eStructure->acceptFeature(\structure\Structure::FEATURE_MARKET_MOBILE);

			$data->cAccessTokenMarketMobile = $data->marketMobileOffer ?
				\api\AccessTokenLib::getOfficialByUsers(\structure\MemberLib::getSellingUsers($data->eStructure)) :
				new Collection();

		} else {
			$data->marketMobileOpening = FALSE;
			$data->marketMobileOffer = FALSE;
			$data->cAccessTokenMarketMobile = NULL;
		}

		throw new ViewAction($data);

	})
	/**
	 * La coupure d'un téléphone de la caisse mobile, que la carte de la page montre : une connexion vivante de
	 * l'application de Ouvretaferme, tenue par une personne qui gère les ventes de la structure. Le téléphone perd
	 * la caisse dans toutes les structures de cette personne, le jeton n'en nommant aucune ; le geste entre au
	 * registre de la structure de l'écran.
	 */
	->post('doRevokeMarketMobile', function($data) {

		\structure\StructureLib::load($data);

		$data->eStructure->validate('canManage', 'acceptProduction');

		if(
			\structure\StructureSetting::hasCommercialisationApp() === FALSE or
			$data->eStructure->isSchool() or
			$data->eStructure->acceptFeature(\structure\Structure::FEATURE_MARKET_MOBILE) === FALSE
		) {
			throw new NotExpectedAction('Market mobile');
		}

		$id = POST('id', 'int');

		$eAccessToken = \api\AccessTokenLib::getOfficialByUsers(\structure\MemberLib::getSellingUsers($data->eStructure))
			->find(fn(\api\AccessToken $eAccessToken) => $eAccessToken['id'] === $id)
			->first() ?? throw new NotExistsAction();

		\api\AccessTokenLib::revokeOfficial($eAccessToken, $data->eStructure['id']);

		throw new ReloadAction('structure', 'Feature::marketMobileRevoked');

	});
?>
