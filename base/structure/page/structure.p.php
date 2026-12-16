<?php
// Un hôte qui ne sert pas une page la refuse avant l'action (`PageLib::acceptPage()`), et circuitscourts.fr
// ne sert que /demarrer/amap. Dans l'action, un compte auquel ne manque que le rôle, sous le drapeau de
// l'AMAP ouvert pour /demarrer/amap, reçoit le refus expliqué, en 403 ; ensuite acceptCreateType() tranche,
// et son refus reste muet.
$createRefused = function(\stdClass $data): never {

	$action = new ViewAction($data, ':createRefused');
	$action->setStatusCode(403);

	throw $action;

};

new \structure\StructurePage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->create(function($data) {

		$data->e['type'] = \structure\Structure::PRODUCER;
		$data->e['legalCountry'] = $data->eUserOnline['invoiceCountry'];
		$data->e['isFirst'] = $data->ccStructureUser->empty();
		// Le profil choisi ouvre les informations, son absence le fait choisir.
		$data->e['producerType'] = GET('producerType', \structure\StructureSetting::PRODUCER_TYPES_CHOSEN, NULL);
		$data->e['inviteKey'] = GET('inviteKey', '?string');
		$data->e['aidQuery'] = GET('aidQuery', '?string');

		// La création s'ouvre toujours en panneau. Hors ajax, dans un nouvel onglet, rechargée ou depuis un
		// lien d'e-mail, elle n'a pas d'écran dessous : elle s'ouvre sur l'accueil, qui la rouvre par-dessus.
		if(Route::getRequestedWith() === 'http') {
			throw new RedirectAction(\structure\StructureProducerUi::urlCreateOpened($data->e));
		}

		// Une invitation à livrer une AMAP mène ici pour créer la structure qui livrera : y créer une
		// AMAP laisserait l'invitation sans rien à accepter.
		$data->e['canCreateAmap'] = (
			$data->e['inviteKey'] === NULL and
			$data->eUserOnline->acceptCreateAmap()
		);

		throw new ViewAction($data, ':create');

	}, page: '/demarrer/ferme')
	->create(function($data) {

		$data->e['type'] = \structure\Structure::SHOP;
		$data->e['legalCountry'] = $data->eUserOnline['invoiceCountry'];

		throw new ViewAction($data, ':create');

	}, page: '/demarrer/groupement')
	->create(function($data) use($createRefused) {

		$data->e['type'] = \structure\Structure::COMMUNITY;
		$data->e['communityType'] = \structure\Structure::EDUCATION;
		$data->e['owner'] = $data->eUserOnline;

		if($data->eUserOnline->acceptCreateCommunityEducation() === FALSE) {
			$createRefused($data);
		}

		$data->e->validate('acceptCreateType');

		throw new ViewAction($data, ':create');

	}, page: '/demarrer/education')
	->create(function($data) use($createRefused) {

		$data->e['type'] = \structure\Structure::COMMUNITY;
		$data->e['communityType'] = \structure\Structure::NETWORK;
		$data->e['owner'] = $data->eUserOnline;

		if($data->eUserOnline->acceptCreateCommunityNetwork() === FALSE) {
			$createRefused($data);
		}

		$data->e->validate('acceptCreateType');

		throw new ViewAction($data, ':create');

	}, page: '/demarrer/reseau');

new \structure\StructurePage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->getCreateElement(fn($data) => new \structure\Structure([
		'type' => \structure\Structure::AMAP,
		'owner' => $data->eUserOnline,
	]))
	->create(function($data) use($createRefused) {

		if(
			\structure\StructureLib::isAmapEnabled($data->eUserOnline) and
			$data->eUserOnline->acceptCreateAmap() === FALSE
		) {
			$createRefused($data);
		}

		$data->e->validate('acceptCreateType');

		$data->e['legalCountry'] = $data->eUserOnline['invoiceCountry'];

		throw new ViewAction($data, ':create');

	}, page: '/demarrer/amap');

new \structure\StructurePage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->getCreateElement(function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

		$eStructure = new \structure\Structure([
			'type' => \structure\Structure::POST('type', 'type', fn() => throw new NotExpectedAction()),
			'owner' => $data->eUserOnline,
		]);

		// Lu avant build() parce que acceptCreateType() le juge, et doCreate() valide avant de construire.
		// Pour un groupe seulement : build() ne construit cette propriété que pour lui, et une clé posée
		// sur une autre structure partirait en base telle quelle.
		if($eStructure['type'] === \structure\Structure::COMMUNITY) {
			$eStructure['communityType'] = \structure\Structure::POST('communityType', 'communityType');
		}

		// Dans le `FailWatch` de doCreate(), ouvert avant cet appel : un refus arrête la création avec
		// ceux de build().
		\structure\StructureLib::buildCreate($eStructure, $_POST);

		return $eStructure;

	})
	->doCreate(function($data) {

		throw new RedirectAction(match($data->e['type']) {
			\structure\Structure::PRODUCER => \structure\SystemUi::urlUpdateProductions($data->e->system(), POST('inviteKey', '?string'), POST('aidQuery', '?string')),
			\structure\Structure::COMMUNITY => \structure\StructureUi::url($data->e),
			\structure\Structure::AMAP => \structure\StructureUi::urlAmapDashboard($data->e),
			\structure\Structure::SHOP => \structure\StructureUi::urlSellingShop($data->e),
		});

	}, addValidate: ['acceptCreateType']);

new \structure\StructurePage()
	->read('start', function($data) {

		$data->eStructure = $data->e;

		\structure\StructureLib::loadStart($data->e, GET('inviteKey', '?string'));

		// Qui cultive commence d'ordinaire par son plan de culture, que la page propose alors en premier.
		$data->e['hasCrop'] = $data->e->hasCropProduction();

		throw new ViewAction($data);

	}, validate: ['canManage', 'acceptStartPage']);

new \structure\StructurePage()
	->applyElement(function($data, \structure\Structure $e) {

		// Le droit avant l'ouverture, qui migre la base de la structure : `ModulePage` ne pèse le sien qu'après
		// `applyElement()`.
		$e->validate('canManage');
		\structure\StructureLib::connectDatabase($e);

	})
	->update(function($data) {

		$data->tos = NULL;
		$data->eStructure = $data->e;

		// Le compte des périmètres accordés, préparé ici : une UI ne va pas chercher sa donnée, et
		// celui-ci demande une lecture des rattachements que l'écran ne fait nulle part ailleurs.
		if($data->e->isCommunity()) {
			$data->e['shareCounts'] = \structure\AffiliationLib::countSharesByCommunity($data->e);
		}

		// Les groupes qui lisent la structure, que seul un administrateur peut retirer : la liste ne se
		// prépare que pour lui, comme `doRemoveCommunity` ne s'ouvre qu'à lui.
		if(
			$data->e->isProducer() and
			\structure\MemberLib::isAdmin($data->eUserOnline, $data->e)
		) {
			$data->e['cStructureCommunityAttached'] = \structure\AffiliationLib::getCommunitiesAttached($data->e);
		}

		// Le profil d'une AMAP fermée dit ce qui la retient encore, à la place de sa fermeture.
		if(
			$data->e->isAmap() and
			$data->e->acceptClose() === FALSE
		) {
			\structure\StructureLib::loadClose($data->e);
		}

		// L'abonnement que la suppression fait perdre, que l'écran dit au-dessus du bouton et que la confirmation
		// redit. Une AMAP se ferme par son propre panneau, qui ne dit pas l'abonnement, et un groupe par le sien, que
		// `community:breakClose` prépare (`StructureUi::getCloseButtons()`).
		if(
			$data->e->isAmap() === FALSE and
			$data->e->isCommunity() === FALSE
		) {
			\structure\StructureLib::fillLostOffer($data->e);
		}

		// L'onglet des rôles d'un réseau, que `role.p.php` prépare de même pour une ferme.
		if(
			$data->e->isCommunity() and
			$data->e->acceptRoles()
		) {

			$cRole = \structure\RoleLib::getByStructure($data->e, withAdmin: FALSE);
			\structure\MemberLib::fillByRoles($data->e, $cRole);

			$data->e['cRole'] = $cRole;
			$data->e['roleRights'] = \structure\RoleLib::getRights($data->e);

		}

		throw new DynamicAction($data);

	}, validate: ['canManage', 'acceptUpdate'])
	->write('doUpdate', function($data) {

		$fw = new \FailWatch();

		$properties = \structure\StructureLib::getPropertiesUpdate()($data->e);
		$data->e->build($properties, $_POST, new \PropertyList('update'));

		$propertiesCommunity = \structure\CommunityLib::getPropertiesAdministrative($data->e);
		$eCommunity = new \structure\Community();

		if($propertiesCommunity !== []) {
			$eCommunity = $data->e->community();
			$eCommunity->build($propertiesCommunity, $_POST, new \PropertyList('update'));
		}

		$propertiesConfiguration = \structure\ConfigurationLib::getPropertiesAdministrative($data->e);
		$eConfiguration = $data->e->conf();

		if($propertiesConfiguration !== []) {
			$eConfiguration->build($propertiesConfiguration, $_POST, new \PropertyList('update'));
		}

		$fw->validate();

		\structure\StructureLib::updateAdministrative($data->e, $properties, $eCommunity, $propertiesCommunity, $eConfiguration, $propertiesConfiguration);

		$fw->validate();

		throw \structure\StructureLib::hasVatZoneChange($data->e) ? new ReloadAction() : new ReloadAction('structure', 'Structure::updated');

	}, validate: ['canUpdate', 'acceptUpdate'])
	->update(function($data) {

		$data->eStructure = $data->e;

		// L'écran d'où l'on vient décide des champs que le code fermé ajoute : seulement ceux qui y sont nécessaires.
		$data->origin = GET('origin', '?string');
		$data->legalDefaults = \structure\StructureLib::getLegalDefaults($data->e, $data->origin);

		throw new ViewAction($data);

	}, page: 'updateLegal')
	->update(function($data) {

		// La communauté ouverte à ce compte règle le profil d'une ferme depuis sa fiche, décidé le 2026-11-30 ; les
		// autres, presque tous en production tant que `ForumSetting::$open` n'y laisse entrer que l'équipe et quelques comptes,
		// gardent cette page.
		if(
			$data->e->isProducer() and
			\main\ForumLib::isOpen(\user\ConnectionLib::getOnline())
		) {
			throw new RedirectAction(\main\ForumUi::url('farm', $data->e), httpStatus: 'HTTP/1.1 302 Found');
		}

		$data->eStructure = $data->e;

		// L'aperçu se rend par le code de la fiche, donc il lui faut la même donnée : préparée ici
		// et non dans l'UI, qui ne va pas chercher la sienne. Sans neighbours ni cUser — la
		// première est bornée au lecteur et ne dit rien de ce que la fiche montre d'elle-même, la
		// seconde nomme les gens du groupe et non la ferme.
		$data->eSystem = \structure\SystemLib::getByStructure($data->e);
		$data->cProduction = \structure\ProductionLib::getByStructure($data->e);
		$data->properties = \structure\StructureLib::getPropertiesProfile($data->e, $data->eUserOnline);

		throw new DynamicAction($data);

	}, page: 'updateProfile')
	->update(function($data) {

		$data->eStructure = $data->e;
		// Les champs du formulaire sont ceux que l'action construit, par la même liste.
		$data->properties = \structure\StructureLib::getPropertiesProfile($data->e, $data->eUserOnline);

		throw new DynamicAction($data);

	}, page: 'updateProfileEdit')
	->doUpdateProperties(
		'doUpdateProfile',
		fn(\structure\Structure $e) => \structure\StructureLib::getPropertiesProfile($e, \user\ConnectionLib::getOnline()),
		fn($data) => throw new ReloadAction('structure', 'Structure::updated'),
		addValidate: ['acceptPresentation']
	)
	->write('doUpdateCountry', function($data) {

		$fw = new \FailWatch();

		$properties = ['legalCountry', 'verifiedCountry'];

		$data->e->build($properties, $_POST);

		$fw->validate();

		\structure\StructureLib::update($data->e, $properties);

		throw \structure\StructureLib::hasVatZoneChange($data->e) ? new ReloadAction() : new ReloadAction('structure', 'Structure::updatedInfo');

	}, addValidate: ['isNotVerifiedCountry'])
	->write('doEnableLegal', function($data) {

		\structure\StructureLib::updateLegal($data->e);

		throw new RedirectAction(\structure\StructureUi::urlStructureGeneral($data->e).'&success=structure\\Structure::updatedLegal');

	}, addValidate: ['acceptLegal', 'isNotLegal'])
	->write('doUpdateLegal', function($data) {

		$fw = new FailWatch();

		$properties = \structure\StructureLib::getPropertiesLegal($data->e);

		$data->e->build($properties, $_POST, new \PropertyList('legal'));
		$writes = \structure\StructureLib::buildLegal($data->e, POST('origin', '?string'), $_POST);

		$fw->validate();

		\structure\StructureLib::updateLegalInformation($data->e, $properties, $writes);

		throw \structure\StructureLib::hasVatZoneChange($data->e) ? new ReloadAction() : new ReloadAction('structure', 'Structure::updatedInfo');

	}, validate: ['canUpdate', 'acceptUpdate'])
	/**
	 * Ce que l'adresse en cours de saisie fera de la TVA des produits, dit avant d'enregistrer. Rien
	 * ne s'écrit : l'adresse se construit sur une copie de la structure. Une adresse que `build()`
	 * refuse n'avertit de rien, son refus se dit à l'enregistrement et non à chaque frappe.
	 */
	->update(function($data) {

		$eStructure = clone $data->e;

		$properties = ['legalPostcode'];

		if($data->e->isVerifiedCountry() === FALSE) {
			$properties[] = 'legalCountry';
		}

		$data->vatZoneChange = [];

		$fw = new \FailWatch();

		$eStructure->build($properties, $_POST);

		$fw->validate(onKo: fn() => throw new ViewAction($data));

		$vatZoneFrom = $data->e->getVatZone();
		$vatZoneTo = $eStructure->getVatZone();

		if(\product\ProductSetting::isVatZoneChange($vatZoneFrom, $vatZoneTo)) {
			$moves = \product\ProductLib::getVatMoves($data->e, $vatZoneFrom, $vatZoneTo);
			$data->vatZoneChange = \product\ProductSetting::getVatZoneChange($data->e, $eStructure, $moves);
		}

		throw new ViewAction($data);

	}, method: 'post', page: 'vatZone')
	->doUpdateProperties('doUpdateConsentData', ['consentData'], fn($data) => throw new ReloadAction('structure', 'Structure::updatedConsentData'), for: 'legal')
	/**
	 * La fermeture d'une AMAP, en panneau plutôt qu'en `data-confirm` : celui-ci passe par le
	 * `confirm()` du navigateur, qui ne rend que du texte brut. Le panneau poste `doClose` : il s'ouvre
	 * à la même équipe (`canManage`, posé par `applyElement()`) et sur le même état (`acceptClose`),
	 * pour ne jamais proposer un geste que la route refuserait. Quand une livraison à venir ou un
	 * règlement attendu retient l'AMAP (`acceptCloseIdle()`), il s'ouvre quand même pour dire lequel,
	 * sans bouton.
	 */
	->read('breakClose', function($data) {

		\structure\StructureLib::loadClose($data->e, TRUE);

		throw new ViewAction($data);

	}, addValidate: ['isAmap', 'acceptClose'])
	->write('doClose', function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('structure\Structure::demo.delete');
		}

		// Ce qui retient une AMAP ne se juge pas ici : la fermeture le relit sous verrou dans sa transaction
		// (`amap\CloseLib::lockForClose()`) et répond par l'alerte, y compris à un panneau resté ouvert.
		$data->e['status'] = \structure\Structure::CLOSED;

		\structure\StructureLib::close($data->e);

		// Une AMAP que rien ne retient est finie dans le même geste, après la validation de la fermeture
		// (`amap\CloseLib::finish()`) : son équipe n'y entre plus, et elle revient à l'accueil. Une souscription
		// signée entre la relecture sous verrou et la validation, que ce verrou ne retient pas, la laisse fermée
		// et retenue : son équipe la garde, et revient sur son tableau de bord, qui sert ce qui court.
		if(
			$data->e->isAmap() and
			\structure\MemberLib::getByUserAndStructure(\user\ConnectionLib::getOnline(), $data->e)['structureStatus'] === \structure\Member::ACTIVE
		) {
			throw new RedirectAction(\structure\StructureUi::urlAmapDashboard($data->e).'?success=structure\\Structure::closedAmap');
		}

		if($data->e->isAmap()) {
			throw new RedirectAction('/?success=structure\\Structure::finishedAmap');
		}

		throw new RedirectAction('/?success=structure\\Structure::closed');

	}, addValidate: ['acceptClose'])
	->read('export', function($data) {

		if($data->e->isAmap()) {
			throw new RedirectAction(\structure\StructureUi::urlDataCustomers($data->e));
		}

		$data->eStructure = $data->e;
		$data->year = GET('year', default: \Clock::year());

		$data->ePortabilityRequest = \portability\PortabilitySetting::isOpen($data->e) ? \portability\RequestLib::getByStructure($data->e) : new \portability\Request();

		$data->yearFirst = min(
			$data->e->conf(\map\Configuration::class)['seasonFirst'],
			(int)date('Y', strtotime($data->e['createdAt'])) - 1
		);

		throw new \ViewAction($data);

	}, validate: ['canPersonalData'])
	->read('import', function($data) {

		if($data->e->isAmap()) {
			throw new RedirectAction(\structure\StructureUi::urlDataCustomers($data->e));
		}

		$data->eStructure = $data->e;

		throw new \ViewAction($data);

	}, validate: ['canManage']);

new \structure\StructurePage()
	/**
	 * Un administrateur retire sa structure d'un groupe, qu'il soit ou non membre du groupe et
	 * quel que soit l'auteur du rattachement (décidé le 2026-11-20). Le geste de
	 * `community:doRemoveStructure` reste celui de qui a rattaché, depuis l'écran du groupe.
	 */
	->write('doRemoveCommunity', function($data) {

		$fw = new FailWatch();

		// Le groupe se relit dans les rattachements de la structure et jamais dans le POST seul.
		$eStructureCommunity = \structure\AffiliationLib::getCommunitiesAttached($data->e)[POST('community', 'int')] ?? new \structure\Structure();

		if(
			$eStructureCommunity->empty() or
			\structure\MemberLib::isAdmin($data->eUserOnline, $data->e) === FALSE
		) {
			\structure\Affiliation::fail('structureCommunity.remove');
		}

		$fw->validate();

		\structure\AffiliationLib::removeStructure($data->e, $eStructureCommunity);

		throw new ReloadAction('structure', 'Affiliation::deletedByStructure');

	}, validate: ['canManage']);

new \structure\StructurePage()
	->read('/ferme/{id}/partage-des-donnees', function($data) {

		throw new RedirectAction(\structure\StructureUi::urlSharing($data->e));

	}, validate: ['canManage']);

new \structure\StructurePage()
	/**
	 * Le détail d'un jour de la météo du menu, ou sa fermeture sans `date` (L96). La prévision du menu se
	 * relit avec lui : la route redessine les deux jours en même temps que le détail. Le droit est celui qui
	 * montre la météo, `canRead`.
	 */
	->read('weatherDay', function($data) {

		$data->weather = \structure\WeatherLib::getByStructure($data->e, $data->e->getMember(), GET('date'));

		throw new ViewAction($data);

	})
	/**
	 * La page de la météo (L163), ouverte sur le jour que porte `date`, ou sur aujourd'hui. Sans
	 * prévision lisible, la page n'a rien à montrer.
	 */
	->read('/ferme/{id}/meteo', function($data) {

		$data->eStructure = $data->e;
		$data->weather = \structure\WeatherLib::getPeriodByStructure($data->e, $data->e->getMember(), GET('date'));

		if($data->weather === NULL) {
			throw new NotExistsAction();
		}

		throw new ViewAction($data);

	})
	/**
	 * Un jour ouvert sur la page de la météo : la colonne cernée, le détail et le jour que porte le menu
	 * du modèle changent, le tracé non.
	 */
	->read('weatherOpen', function($data) {

		$data->weather = \structure\WeatherLib::getPeriodByStructure($data->e, $data->e->getMember(), GET('date'));

		throw new ViewAction($data);

	});
?>
