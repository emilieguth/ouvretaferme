<?php
new Page()
	->get('index', function($data) {

		if($data->eUserOnline->empty()) {
			\main\PageLib::displayAnonymousHome($data);
		}

		$data->cInvite = \structure\InviteLib::getValidByUser($data->eUserOnline);

		// L'accueil d'un producteur qui n'a pas encore de ferme porte le formulaire de création
		// lui-même : son élément se prépare comme le prépare la page /demarrer/ferme pour le panneau.
		// Ouvert hors ajax, /demarrer/ferme renvoie ici, et l'accueil rouvre le panneau par-dessus avec ce
		// que l'adresse portait.
		$data->isStructureCreateOpened = GET('structureCreate', 'bool', FALSE);

		$inviteKey = $data->isStructureCreateOpened ? GET('inviteKey', '?string') : NULL;

		$data->eStructureCreate = new \structure\Structure([
			'type' => \structure\Structure::PRODUCER,
			'legalCountry' => $data->eUserOnline['invoiceCountry'],
			'isFirst' => $data->ccStructureUser->empty(),
			'firstName' => $data->eUserOnline['firstName'],
			// Comme sur /demarrer/ferme, une invitation à livrer une AMAP n'offre pas d'en créer une.
			'canCreateAmap' => ($inviteKey === NULL and $data->eUserOnline->acceptCreateAmap()),
			'producerType' => $data->isStructureCreateOpened ? GET('producerType', \structure\StructureSetting::PRODUCER_TYPES_CHOSEN, NULL) : NULL,
			'inviteKey' => $inviteKey,
			'aidQuery' => $data->isStructureCreateOpened ? GET('aidQuery', '?string') : NULL,
			// Comme Mon compte (account.v.php), le réseau ne s'offre que sous le drapeau.
			'canCreateNetwork' => (\user\UserSetting::isInraeEnabled($data->eUserOnline) and $data->eUserOnline->acceptCreateCommunityNetwork()),
			// Le lien vers la communauté, quand elle se promeut au compte (`ForumLib::isPromoted()`, lu par `PageLib`), jamais
			// vers une porte fermée.
			'canJoinCommunity' => $data->hasCommunityHome,
		]);

		// L'accueil communautaire laisse l'espace client à Mes commandes et n'en garde que les invitations.
		if($data->hasCommunityHome) {
			\main\CustomerSpaceLib::loadInvites($data);
		} else {
			\main\CustomerSpaceLib::load($data);
		}

		$data->cInvite = \main\CustomerSpaceLib::filterInvites($data->cInvite, $data->customerSpace);

		// Sur le bac à sable, l'accueil s'arrête aux structures (`MainSetting::$homeExtrasOpen`) : rien de ce qui suit
		// les invitations ne s'y prépare.
		$hasExtras = \main\MainSetting::$homeExtrasOpen;

		$data->eStructureTraining = new \structure\Structure();
		$data->eDateTraining = new \learning\Date();
		$data->cCourseTraining = new \Collection();
		$data->isTrainingViveaFree = FALSE;

		// Les formations de la FRAB ne s'annoncent plus sur l'accueil, décidé le 2026-12-11. Le retrait se défait
		// en retirant les // des lignes suivantes : les valeurs vides posées plus haut suffisent à la vue, qui n'affiche rien.
		// if(
		// 	$hasExtras and
		// 	FEATURE_TRAINING and
		// 	$data->eUserOnline->isProducer()
		// ) {
		// 	$data->eStructureTraining = \main\TrainingLib::getCommunity();
		// 	$data->cCourseTraining = \main\TrainingLib::getHomeCourses($data->eStructureTraining);
		// 	$data->isTrainingViveaFree = \main\TrainingLib::isViveaFree($data->cCourseTraining);
		// } else if(
		// 	// L'encart de FEATURE_TRAINING annonce les mêmes dates : la tuile ne se prépare que sans lui.
		// 	$hasExtras and
		// 	OTF_DEMO === FALSE and
		// 	$data->eUserOnline->isProducer()
		// ) {
		// 	$data->eStructureTraining = \main\TrainingLib::getCommunity();
		// 	$data->eDateTraining = \main\TrainingLib::getHomeDate($data->eStructureTraining, $data->eUserOnline);
		// }

		// L'accueil communautaire range les dates des cartes dans une tuile à côté de la ferme.
		$data->cDateTraining = $data->hasCommunityHome ? \main\TrainingLib::getHomeDates($data->cCourseTraining) : new \Collection();

		// Les formations que les réseaux du compte lui proposent, hors de celles que « Se former » montre
		// déjà. Un compte sans réseau, celui de la démonstration compris, n'en paie aucune requête.
		$cCourseShown = $data->eDateTraining->empty()
			? $data->cCourseTraining
			: new \Collection([$data->eDateTraining['course']]);

		$data->cCourseNetwork = $hasExtras
			? \learning\ShareLib::getHomeByUser($data->eUserOnline, $data->ccStructureUser, $cCourseShown)
			: new \Collection();

		$data->networksHome = count(array_unique($data->cCourseNetwork->getColumnCollection('community')->getIds()));

		// L'accueil de la démonstration s'arrête aux structures : le compte y est partagé par tous les visiteurs,
		// donc une infolettre ou une actualité ne s'y adresse à personne. Celui du bac à sable aussi : `$hasExtras` n'est
		// fermé que là, jamais sur la démonstration.
		if(OTF_DEMO or $hasExtras === FALSE) {
			$data->hasBlog = FALSE;
			$data->forumNews = NULL;
			$data->cNews = new \Collection();
			$data->hasNewsletterForm = FALSE;
			$data->eStructureAid = new \structure\Structure();
		} else {
			$data->hasBlog = TRUE;
			// Les annonces du salon des nouveautés remplacent le blog pour qui lit la communauté, cinq comme lui (`NewsLib::getLastForBlog()`).
			$data->forumNews = \main\ForumLib::getNews($data->eUserOnline, 5);
			$data->cNews = ($data->forumNews === NULL) ? \website\NewsLib::getLastForBlog() : new \Collection();
			$data->hasNewsletterForm = \main\PageLib::hasNewsletterForm($data->eUserOnline);
			$data->eStructureAid = \structure\StructureSetting::hasAidPackage() ? \main\PageLib::getProducerStructure($data->ccStructureUser) : new \structure\Structure();
		}
		$data->aidSelections = $data->eStructureAid->notEmpty() ? \main\PageLib::getAidSelections() : [];

		\main\HomeLib::load($data);

		// La partie communauté de l'accueil ne se lit que pour un compte à qui la communauté se promeut
		// (`ForumLib::isPromoted()`) : ailleurs, l'accueil reste celui qui n'en a pas. Le parcours de création d'une
		// première structure occupe l'écran à lui seul, sans elle (décidé le 2026-12-12).
		$data->communityHome = (
			$hasExtras and
			$data->hasCommunityHome and
			$data->isStructureCreate === FALSE
		) ? \main\ForumLib::getHome($data->eUserOnline) : NULL;

		throw new ViewAction($data, path: ':logged');

	})
	->get('/mes-commandes', function($data) {

		\user\ConnectionLib::checkLogged();

		\main\CustomerSpaceLib::load($data);

		throw new ViewAction($data);

	})
	->get('/espace-client', fn($data) => throw new RedirectAction('/mes-commandes'))
	->get('/presentation/invitation', fn($data) => throw new ViewAction($data));

new \structure\MemberPage(function($data) {

		if(OTF_DEMO) {
			throw new \FailAction('user\User::demo.write');
		}

	})
	->applyElement(function($data, \structure\Member $e) {

		// Cette lecture passe avant `canSelf` : elle s'arrête à la base commune, pour qu'une adhésion
		// désignée au hasard ne fasse ni ouvrir ni migrer la base d'une structure avant d'être refusée.
		$e['structure'] = \structure\StructureLib::getById($e['structure']['id'], ['id', 'type']);

	})
	->doUpdateProperties('doUpdateFavorite', ['favorite'], function($data) {

		\main\HomeLib::load($data);

		throw new ViewAction($data);

	}, validate: ['canSelf', 'acceptFavorite']);

?>
