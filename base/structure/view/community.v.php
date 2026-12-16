<?php
new AdaptativeView('breakLeave', function($data, PanelTemplate $t) {

	$class = \structure\StructureUi::getClass($data->eStructure);

	return new $class()->breakLeave($data->eStructure, $data->eMember, $data->farms, $data->mine, $data->lastAdmin);

});

new AdaptativeView('breakClose', function($data, PanelTemplate $t) {

	$class = \structure\StructureUi::getClass($data->eStructure);

	return new $class()->breakClose($data->eStructure, $data->farms, $data->members);

});

new AdaptativeView('breakMember', function($data, PanelTemplate $t) {

	$class = \structure\StructureUi::getClass($data->eStructure);

	return new $class()->breakMember($data->eStructure, $data->eMember, $data->cStructureShared, $data->cSection);

});

new AdaptativeView('duplicateStructure', function($data, PanelTemplate $t) {

	return new \structure\StructureDuplicateUi()->duplicate($data->eStructure, $data->eStructureSource, $data->asked, $data->granted, $data->counts);

});

new AdaptativeView('shareStructure', function($data, PanelTemplate $t) {

	// L'instanciation passe par getClass() et non par le nom de classe : les quatre
	// Structure*Ui implémentent une interface déclarée dans Structure.u.php, que
	// l'autoloader ne sait pas résoudre seule. Les atteindre directement lève une
	// fatale sur la première vue qui le fait.
	$class = \structure\StructureUi::getClass($data->eStructure);

	return new $class()->shareStructure($data->eStructure, $data->eCommunity, $data->members, $data->eStructureProducer, $data->eSystem);

});

new AdaptativeView(['/groupe/{id}/membres', '/groupe/{id}/membres/{section@int}'], function($data, CommunityCommonTemplate $t) {

	$t->title = s("Membres");
	$t->tab = 'members';

	$class = \structure\StructureUi::getClass($data->e);

	// L'équipe d'un réseau lit son annuaire, ses membres et les personnes qu'il suit sans qu'elles le soient, et les
	// ajoute ; seul qui administre invite, change un rôle, range ou retire (`network\PersonUi::getDirectory()`).
	if(
		$data->e->isNetwork() and
		$data->e->getMember()->isStaff()
	) {

		$t->mainTitle = \main\DesignUi::getPageHeader(s("Les membres"), create: \network\PersonUi::getCreate($data->e));
		$t->mainTabs = new $class()->getMembersTabs($data->e, 'list', $data->eSection);

		// Les invitations ne se lisent qu'avec les personnes du réseau, pas parmi les anciens.
		$withInvites = ($data->personStatus === \network\Person::ACTIVE);

		echo new \network\PersonUi()->getDirectory($data->e, $data->ccMember, $data->cPerson, $withInvites ? $data->cInvite : new Collection(), $withInvites ? $data->cInviteFinished : new Collection(), $data->cSection, $data->eSection, $data->persons, $data->personStatus);

		return;

	}

	// ⚠️ Ailleurs, une adresse, deux rendus, choisis sur le lecteur. La gestion existe pour ses gestes —
	// inviter, changer un rôle, ranger, retirer — et ils sont réservés à qui administre : mise
	// devant un conseiller ou un enseignant, la table lui proposerait des contrôles qui
	// refuseraient tous. C'est `canManage()` et non `isStaff()` pour cette raison.
	$create = '';

	// En contour : au téléphone, l'onglet ouvert est une pastille pleine, et le geste n'en prend pas la forme.
	if($data->e->canManage()) {
		$create = '<a href="/structure/invite:createMember?structure='.$data->e['id'].'" class="btn btn-outline-primary">'.\Asset::icon('person-plus-fill').' '.\structure\StructureUi::getText($data->e, 'membersInviteAll').'</a>';
	}

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Les membres"), create: $create);
	$t->mainTabs = new $class()->getMembersTabs($data->e, 'list', $data->eSection);

	if($data->e->canManage()) {

		echo new $class()->getMembersManage($data->e, $data->ccMember, $data->cRole, $data->cInvite, $data->cInviteFinished, $data->cSection);

	} else {

		echo new $class()->getMembers($data->e, $data->ccMember, $data->cRole);

	}

});

new AdaptativeView(['/groupe/{id}', '/groupe/{id}/section/{section@int}'], function($data, CommunityCommonTemplate $t) {

	$t->tab = 'home';

	$class = \structure\StructureUi::getClass($data->e);

	// Pendant la mise en route, le parcours tient l'écran à la place du tableau de bord
	// (`CommunityTemplate::getContent()`) : le titre nomme le parcours, et les chiffres d'un tableau
	// de bord qui n'a encore rien à montrer se taisent.
	if($data->start !== NULL) {

		$t->title = s("Mise en route");
		$t->mainTitle = \main\DesignUi::getPageHeader($t->title);

		return;

	}

	// Le titre nomme qui le lit : chacun a son tableau de bord, et l'encadrant comme l'adhérent
	// doivent savoir lequel ils regardent.
	$t->title = $class::getText($data->e, $data->eMember->isStaff() ? 'dashboardStaff' : 'dashboardMember');

	// Le tableau des sous-groupes a quitté cet écran : il était le troisième chemin vers la même
	// chose — la barre de portée en change, le paramétrage les gère — et ne faisait que les
	// lister avec leurs compteurs.
	//
	// Une tuile par onglet, la liste des inscriptions en dernier, sur toute la largeur.
	$collects = $data->cCollectOpen->notEmpty() ?
		new \quotation\CollectUi()->getDashboard($data->e, $data->cCollectOpen, $data->e->canManage()) :
		'';

	// Seule sur l'accueil de l'encadrant, sans la carte de sa prochaine date, la tuile des dates prend la largeur.
	$datesWide = ($data->todo === NULL and $data->supervision !== NULL and $data->supervision['eDateNext']->empty());
	$dates = new \learning\DateUpcomingUi()->getDashboard($data->e, $data->cDateUpcoming, $data->datesUpcoming, $data->requested, $data->cDateChart, $data->chart, $datesWide);
	$shares = new \learning\ShareUi()->getDashboard($data->e, $data->cCourseShared, $data->shares);

	$tiles = [
		$collects,
		$dates,
		$shares,
		new $class()->getDashboardInvites($data->e, $data->cInvite, $data->invites),
	];

	// L'onglet des inscriptions est réservé à l'équipe : l'encadrant n'en a pas le lien.
	$last = new \learning\DateEnrollmentLastUi()->getDashboard($data->e, $data->cEnrollmentLast, withLink: $data->supervision === NULL);

	$figures = new $class()->getDashboardFigures($data->e, $data->members, $data->farms);

	// L'équipe d'un réseau qui forme lit son accueil sous la date, qui tient lieu de titre : la bande
	// ne se rend pas, et ses deux chiffres passent dans la tête. Les tuiles y sont celles de « À suivre », les
	// dernières inscriptions en pleine largeur dessous.
	if($data->todo !== NULL) {

		$t->mainTitle = '';

		echo new \learning\NetworkHomeUi()->get($data->e, $data->today, $data->todo, $figures, $tiles, $last, $data->e->canManage(), $data->courseCreate);

		return;

	}

	// L'encadrant de formations lit la même tête datée, puis la prochaine date qu'il anime à côté de la
	// tuile des dates de ses formations, les autres tuiles de l'adhérent, et ses dernières inscriptions.
	// Planche « formations-compta-accueil-encadrant » (piste C).
	if($data->supervision !== NULL) {

		$t->title = s("Tableau de bord");
		$t->mainTitle = '';

		$others = new $class()->getDashboard([$collects, $shares]);

		echo new \learning\NetworkHomeUi()->getSupervision($data->e, $data->today, $figures, $data->supervision, $dates, $others, $last);

		return;

	}

	$t->mainTitle = \main\DesignUi::getPageHeader($t->title);
	$t->mainFigures = $figures;

	echo new $class()->getDashboard([...$tiles, $last]);

});

new AdaptativeView(['/groupe/{id}/maraichage', '/groupe/{id}/maraichage/{section@int}'], function($data, CommunityCommonTemplate $t) {

	$t->tab = 'production';
	$t->title = s("Maraîchage");

	$class = \structure\StructureUi::getClass($data->e);

	$t->mainTitle = \main\DesignUi::getPageHeader($t->title);
	$t->mainTabs = new $class()->getProductionTabs($data->e, 'vegetable', $data->eSection);
	$t->mainFilter = new \series\VegetableDashboardUi()->getSeason($data->e, $data->seasons, $data->season, $data->eSection);

	// Aucune valeur du réseau n'atteint le plancher : le bloc remplace l'écran entier plutôt que
	// d'en laisser des cartes vides, qui se liraient comme des zéros.
	if($data->hasAboveFloor) {

		echo new \series\VegetableDashboardUi()->get($data->e, $data->dashboard, $data->hasSharing, $data->hasCompare, $data->eSection);

	} else {

		echo new \series\VegetableDashboardUi()->getBelowFloor($data->e, $data->dashboard, $data->structures, $data->hasCompare, $data->hasFiguresCommunity, $data->eSection);

	}

});

new AdaptativeView(['/groupe/{id}/comparer', '/groupe/{id}/comparer/{section@int}'], function($data, CommunityCommonTemplate $t) {

	$t->tab = 'production';
	$t->title = s("Maraîchage");

	$class = \structure\StructureUi::getClass($data->e);

	$t->mainTitle = \main\DesignUi::getPageHeader($t->title);
	$t->mainTabs = new $class()->getProductionTabs($data->e, 'compare', $data->eSection);

	// Aucune espèce cultivée dans le groupe : l'écran s'arrête là. Les sélecteurs et l'invitation
	// à choisir une espèce se rendaient tous les deux, et le lecteur lisait coup sur coup qu'il
	// n'y a rien à comparer puis qu'il lui reste à choisir quoi.
	if($data->nothingToCompare) {

		echo new \series\CompareUi()->getNoCultivation($data->e, $data->hasSharing, $data->structures, $data->eSection, $data->hasCompareCommunity);

	} else {

		echo new \series\CompareUi()->getSelectors($data->e, $data->cSpecies, $data->ePlant, $data->seasons, $data->season, $data->structures, $data->cStructureFarm, $data->eStructureFarm, $data->eStructureAgainst, $data->eSection);

		if($data->ePlant->notEmpty()) {

			echo new \series\CompareUi()->getCompare(
				$data->eConfiguration,
				$data->cStructure,
				$data->cByStructure,
				$data->ePlant,
				$data->season
			);

		} else if($data->eStructureFarm->notEmpty()) {

			echo new \series\CompareUi()->getSpeciesTimeline(
				$data->eConfiguration,
				$data->e,
				$data->cStructure,
				$data->cPlantTimeline,
				$data->eStructureFarm,
				$data->eStructureAgainst,
				$data->season,
				$data->eSection
			);

		} else {

			echo new \series\CompareUi()->getNoSpecies();

		}

	}

});

new AdaptativeView('/groupe/{id}/fermes/ecole', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'schools';

	$t->title = s("Fermes école");

	$class = \structure\StructureUi::getClass($data->e);
	$t->mainTitle = \main\DesignUi::getPageHeader(s("Les fermes école"));

	echo new $class()->getSchools($data->e, $data->cStructureSchool);

});

new AdaptativeView('/groupe/{id}/mes-fermes', function($data, CommunityCommonTemplate $t) {

	$t->tab = $data->e->isEducation() ? 'structures' : 'members';

	$t->title = s("Mes fermes");

	$class = \structure\StructureUi::getClass($data->e);
	$t->mainTitle = \main\DesignUi::getPageHeader(s("Mes fermes dans {this}", ['this' => \structure\StructureUi::getText($data->e, 'this')]));

	echo new $class()->getShareChoice($data->eStructure, $data->cStructure, $data->cStructureShared, $data->hasProducer);

});

new AdaptativeView('/groupe/{id}/profil', function($data, CommunityCommonTemplate $t) {

	// Un groupe de formation range le profil sous « Paramétrage » (`StructureEducationUi::getSettingsItems()`).
	$t->tab = $data->e->isEducation() ? 'settings' : 'profile';

	$t->title = s("Profil");

	// L'administrateur d'un groupe de formation arrive ici par la bande d'Administrer, qui l'y ramène.
	if($data->e->isEducation() and $data->e->canManage()) {
		$t->mainTitle = \main\DesignUi::getPageHeader($t->title, tools: new \structure\StructureUi()->getProfileTools($data->e));
	} else {
		$t->mainTitle = \main\DesignUi::getPageHeader($t->title);
	}

	$class = \structure\StructureUi::getClass($data->e);

	echo new $class()->getParticipation($data->e, $data->eMemberReal, $data->cStructureMe, $data->cSectionMe);

});

new AdaptativeView('/groupe/{id}/sous-groupes', function($data, CommunityCommonTemplate $t) {

	$t->tab = 'home';

	// Le titre du document et celui de la page : le second se rend dans le contenu, le premier
	// nomme l'onglet du navigateur. Le panneau que cette page remplace le posait par ricochet,
	// `Panel::getDocumentTitle()` retombant sur son titre.
	$t->title = \structure\StructureUi::getText($data->e, 'sectionsTitle');

	// La création est un bouton de la ligne de titre, comme les ventes ou les clients : l'écran
	// liste ce qui existe, le geste qui en ajoute ne vit pas dans la liste.
	//
	// Sur une liste vide il n'y monte pas : le bloc qui annonce l'absence porte alors le formulaire,
	// et deux façons de créer à deux cents pixels d'écart en font une de trop.
	$create = '';

	if($data->cSection->notEmpty() or $data->cSectionClosed->notEmpty()) {
		$create = \main\DesignUi::getCreateButton('/structure/section:create?structure='.$data->e['id'], \structure\StructureUi::getText($data->e, 'sectionCreate'));
	}

	$t->mainTitle = \main\DesignUi::getPageHeader($t->title, create: $create);

	echo new \structure\SectionUi()->getManage($data->e, $data->cSection, $data->cSectionClosed, $data->eRoleSection);

});

new AdaptativeView('/groupe/{id}/fermes/gerer', function($data, CommunityCommonTemplate $t) {

	$t->tab = $data->e->isEducation() ? 'structures' : 'members';

	$t->title = s("Gérer les fermes");

	$class = \structure\StructureUi::getClass($data->e);
	// L'écran s'ouvre depuis la roue de celui des fermes, où le retour ramène.
	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Gérer les fermes"),
		back: \structure\StructureUi::urlCommunityFarms($data->e),
		backLabel: $data->e->isEducation() ? \structure\StructureEducationUi::getFarmsLabel($data->e) : s("Carte")
	);

	echo new $class()->getManageStructures(
		$data->e,
		$data->cStructure,
		$data->e->getCommunityAudienceRights()
	);

});

new AdaptativeView(['/groupe/{id}/fermes', '/groupe/{id}/fermes/{section@int}'], function($data, CommunityCommonTemplate $t) {

	$class = \structure\StructureUi::getClass($data->e);

	$settings = '';

	if($data->e->canManage() and $data->hasStructures) {

		// La gestion sait filtrer par sous-groupe : y arriver sans le filtre qu'on vient de poser
		// serait l'incohérence. /mes-fermes ne le réémet pas, elle liste les fermes de la personne
		// connectée et non celles du groupe — un sous-groupe n'y découpe rien.
		// La gestion des fermes ne porte pas de portée : elle liste tout ce que le groupe héberge,
		// et la borner ferait disparaître de l'écran de gestion ce qu'on vient y administrer.
		$settings = '<a href="'.\structure\StructureUi::urlCommunityFarmsManage($data->e).'" class="btn btn-only-icon btn-color-primary">'.\Asset::icon('gear-fill').'</a>';

	}

	// Un groupe de formation garde la rubrique des fermes de ses étudiants
	// (`StructureEducationUi::getFarmsItem()`) ; ailleurs, la carte est un onglet des membres, et sa
	// tête garde le titre de la rubrique.
	if($data->e->isEducation()) {

		$t->tab = 'structures';

		// ⚠️ Le titre du document ne reprend pas celui de la page : celui-ci varie avec la portée du
		// lecteur, quand l'onglet du navigateur doit nommer l'écran de la même façon pour tous.
		$t->title = s("Fermes");
		$t->mainTitle = \main\DesignUi::getPageHeader(\structure\StructureEducationUi::getFarmsTitle($data->e, $data->sectionScope !== NULL), settings: $settings);

	} else {

		$t->tab = 'members';

		$t->title = s("Carte des membres");
		$t->mainTitle = \main\DesignUi::getPageHeader(s("Les membres"), settings: $settings);
		$t->mainTabs = new $class()->getMembersTabs($data->e, 'map', $data->eSection);

	}

	// L'appel à l'action du groupe est rendu au-dessus par le gabarit : là où il porte un geste,
	// les blocs vides de cet écran n'ont pas à en reproposer un second.
	$onboarding = ($data->onboarding['state'] !== \structure\StructureCommunityLib::NOTHING);

	if($data->hasStructures) {

		$membersHead = '';

		if($data->cStructureLocated->notEmpty()) {
			$membersHead = new $class()->getMap($data->cStructureLocated, $data->mapTotal);
		}

		echo new $class()->getStructures(
			$data->e,
			$data->eCommunity,
			$data->cStructureMine,
			$data->cStructureProject,
			$data->cStructureMember,
			$data->e->canManage(),
			$data->hasShareable,
			$data->hasProducer,
			$data->hasDuplicate,
			$data->eSection,
			$onboarding,
			$membersHead
		);

		return;

	}

	// Un groupe qui n'héberge pas de fermes rendait une grille vide :
	// une page qui ne porte rien n'est pas une page. Le geste d'invitation y est toujours valable,
	// c'est le seul qui fasse venir ce que le groupe n'a pas.
	echo new $class()->getEmptyStart($data->e, $data->e->canManage(), $onboarding);

});

new JsonView('queryDepartments', function($data, AjaxTemplate $t) {

	$t->push('results', \structure\CommunityUi::getDepartmentsAutocomplete($data->departments));

});
