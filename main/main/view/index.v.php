<?php
new AdaptativeView('/mes-commandes', function($data, BaseTemplate $t) {

	$t->title = s("Mes commandes");

	echo new \main\HomeUi()->getCustomerSpace($data->customerSpace);
	echo new \main\HomeUi()->getCustomerSpaceEmpty($data->customerSpace);

});

new JsonView('doUpdateFavorite', function($data, AjaxTemplate $t) {

	// Un compte qui n'a qu'une ferme la voit en grand quel que soit son favori : rien ne se redessine. Un compte dont
	// toutes les structures sont rangées en séries sur le bac à sable a encore des étoiles, celles de ses copies.
	if(
		$data->eStructureHome->empty() and
		($data->ccStructureHome->notEmpty() or $data->ccStructureCopy->notEmpty())
	) {
		$t->qs('#home-structures')->outerHtml(new \main\HomeUi()->getStructures($data->eUserOnline, $data->ccStructureHome, new \structure\Structure(), $data->cStructureFavorite, $data->cStructureFavoriteCopy, $data->hasFavorites, $data->ccStructureLauncher, $data->hasStructureDemo, $data->cRequestCopy, $data->ccStructureCopy, $data->ccStructureCopyRow, $data->nStructureVisitable));
	}

});

new AdaptativeView('logged', function($data, BaseTemplate $t) {

	$t->title = s("Bienvenue sur {siteName}");
	$t->canonical = '/';

	$uiHome = new \main\HomeUi();

	// Sur le bac à sable, l'accueil s'arrête aux structures, comme sa page le prépare.
	$hasExtras = \main\MainSetting::$homeExtrasOpen;

	// Le parcours de création occupe l'écran à lui seul, et sa question nomme déjà la personne.
	if($data->isStructureCreate) {
		$t->header = '';
	} else {

		$t->header = '<h1>'.s("Bienvenue, {userName}&nbsp;!", ['userName' => encode($data->eUserOnline['firstName'] ?? $data->eUserOnline['lastName'])]).'</h1>';

	}

	// L'accueil communautaire range la ferme et les formations du moment côte à côte, sous les invitations, puis pose la
	// communauté dans sa carte, sur toute la largeur de la colonne, avant le bas de l'accueil. Sans lui, tout se suit dans
	// une seule grille.
	$hasCommunity = ($data->communityHome !== NULL);

	$top = $uiHome->getWide($uiHome->getInvites($data->cInvite, $data->customerSpace));
	$topTiles = [];

	if($data->eStructureHome->notEmpty()) {
		$structure = $uiHome->getStructure($data->eStructureHome, $data->cRequestCopy, $hasExtras, $data->nStructureVisitable);
	} else if($data->hasHomeStructures) {
		$structure = $uiHome->getStructures($data->eUserOnline, $data->ccStructureHome, $data->eStructureCreate, $data->cStructureFavorite, $data->cStructureFavoriteCopy, $data->hasFavorites, $data->ccStructureLauncher, $data->hasStructureDemo, $data->cRequestCopy, $data->ccStructureCopy, $data->ccStructureCopyRow, $data->nStructureVisitable);
	} else {
		$structure = $uiHome->getCopiesAlone($data->cRequestCopy, $data->nStructureVisitable);
	}

	// Une ferme seule tient dans une tuile à côté des formations ; une liste de structures garde la largeur.
	if($hasCommunity and $data->eStructureHome->notEmpty()) {
		$topTiles[] = $structure;
	} else {
		$top .= $uiHome->getWide($structure);
	}

	$wide = '';

	$below = '';

	$tiles = [];

	$training = '';

	if($data->eUserOnline->isProducer()) {

		if(
			FEATURE_TRAINING and
			$data->cCourseTraining->notEmpty()
		) {

			if($hasCommunity) {
				$topTiles[] = $uiHome->getTrainingRows($data->eStructureTraining['community'], $data->cDateTraining, $data->isTrainingViveaFree);
			} else {
				$wide .= $uiHome->getWide($uiHome->getTrainingCourses($data->eStructureTraining['community'], $data->cCourseTraining, $data->isTrainingViveaFree));
			}

		}

		if($data->ccStructureUser->notEmpty()) {

			if($data->hasNewsletterForm) {
				$tiles[] = $uiHome->getNewsletter($data->eUserOnline);
			}

			if($data->hasBlog) {
				$below = ($data->forumNews === NULL) ? $uiHome->getBlog($data->cNews) : $uiHome->getForumNews($data->forumNews);
			}

		}

		$training = $uiHome->getTrainingDate($data->eStructureTraining, $data->eDateTraining);

	}

	// Les formations des réseaux du compte suivent « Se former » sur l'accueil communautaire, et le précèdent ailleurs,
	// sur toute la largeur, sous les structures : le réseau est celui de la personne.
	if($data->cCourseNetwork->notEmpty()) {

		if($hasCommunity) {
			$topTiles[] = $uiHome->getNetworkCourses($data->cCourseNetwork, $data->networksHome);
		} else {
			$wide = $uiHome->getNetworkCourses($data->cCourseNetwork, $data->networksHome, wide: TRUE).$wide;
		}

	}

	// Les aides prennent la largeur, la formation à leur côté.
	if($data->eStructureAid->notEmpty()) {
		$wide .= $uiHome->getAids($data->eStructureAid, $data->aidSelections['total'], $data->aidSelections['organizations'], $training);
	} else {
		$tiles[] = $training;
	}

	if($hasCommunity) {
		echo $uiHome->getTiles($top, $topTiles);
		echo \main\ForumUi::getHome($data->communityHome);
		echo $uiHome->getTiles($wide, $tiles, $below);
	} else {
		echo $uiHome->getTiles($top.$wide, $tiles, $below);
	}

	// L'accueil communautaire laisse l'espace client à Mes commandes, que le menu du compte annonce.
	if($data->hasCommunityHome === FALSE) {

		if(OTF_DEMO === FALSE and $hasExtras and $data->eUserOnline->isCustomer()) {

			echo \main\DesignUi::getCallout('info', s("Vous êtes connecté sur l'espace client qui vous relie à tous les producteurs auxquels vous avez l'habitude de commander sur {value}.", '<a href="'.Lime::getUrl().'">'.s("{siteName}").'</a>'));

		}

		if($hasExtras) {
			echo $uiHome->getCustomerSpace($data->customerSpace);
		}

	}

	if($data->isStructureCreateOpened) {
		echo new \structure\StructureProducerUi()->getCreateOpened($data->eStructureCreate);
	}

});

new AdaptativeView('/presentation/invitation', function($data, BaseTemplate $t) {

	$t->title = s("Invitation expirée");

	echo '<h2>'.s("Cette invitation a expiré, veuillez vous rapprocher de votre interlocuteur habituel pour en obtenir une nouvelle !").'</h2>';

});
?>
