<?php
new Page(function($data) {

		// La communauté ouverte à ce compte porte la fiche, décidé le 2026-11-30 : la page d'ici ne sert que les autres,
		// donc presque tous en production tant que `ForumSetting::$open` n'y laisse entrer que l'équipe et quelques
		// comptes. Le renvoi précède toute lecture : la fiche de la communauté juge les mêmes droits, au moins aussi
		// strictement.
		if(\main\ForumLib::isOpen(\user\ConnectionLib::getOnline())) {
			throw new RedirectAction(\main\ForumUi::url('farm', new \structure\Structure(['id' => GET('id', 'int')])), httpStatus: 'HTTP/1.1 302 Found');
		}

		// La garde vit ici et non autour de la route : route.c.php est suivi par git et n'est
		// régénéré qu'en dev, là où le drapeau est vrai — le fichier déployé porterait donc la
		// route de toute façon. Posée dans le start, elle s'exécute dans les deux environnements.
		if(\user\UserSetting::isInraeEnabled($data->eUserOnline) === FALSE) {
			throw new NotExistsAction();
		}

		// Pas de `checkLogged()` : une fiche publique se lit sans compte, et c'est `canReadProfile()`
		// qui décide. Exiger la connexion ici la refuserait avant même de regarder la colonne.
		$data->eStructure = \structure\ProfileLib::getByIdForProfile(GET('id', 'int'))
			->validate('canReadProfile', 'acceptReadProfile');

		// La fiche se lit de l'extérieur, et rien de ce qu'elle lit ne vit dans la base de la structure : celle-ci
		// s'ouvre sans migrer.
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: FALSE);

		$data->profileShare = $data->eStructure->getProfileShare();

	})
	->get('/ferme/{id}', function($data) {

		$data->eSystem = new \structure\System();
		$data->cProduction = new \Collection();
		$data->cStructureNeighbour = new \Collection();

		$data->cStructureCommunity = $data->eStructure->getProfileCommunities();

		// Qui répond de cette ferme : la première chose qu'on cherche en ouvrant sa fiche, et la
		// seule que ni le nom ni la commune ne disent.
		$data->cUser = \structure\AffiliationLib::getUsersByStructure($data->eStructure, $data->cStructureCommunity);

		if($data->profileShare !== \structure\Structure::PROFILE_HIDDEN) {

			$data->eSystem = \structure\SystemLib::getByStructure($data->eStructure);
			$data->cProduction = \structure\ProductionLib::getByStructure($data->eStructure);

			$data->cStructureNeighbour = \structure\ProfileLib::getNeighbours($data->eStructure, $data->eSystem, $data->eUserOnline);

		}

		throw new ViewAction($data);

	});
