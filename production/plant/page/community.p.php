<?php
new \structure\StructurePage()
	->read('/ferme/{id}/bibliotheque', function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		// Ouvert sans l'adhésion ni le consentement (décidé le 2026-11-06) : ce sont les espèces qui les demandent.
		$data->eStructure->validate('assertIntelligenceVegetable');

		// L'ancienne adresse d'une espèce, celle des liens déjà partagés : `plant` y est dans la requête.
		if(\plant\CommunityLib::getPlantServed(GET('plant', 'string', NULL))->notEmpty()) {
			throw new \PermanentRedirectAction(\plant\CommunityUi::urlCropPlan($data->eStructure, $_GET, []));
		}

		// Le menu du titre nomme toujours son verbe, `harvest=0` pour « implantent » : ce choix se retient pour le
		// membre, et `getHomePage()` rouvre sur lui quand l'adresse le tait.
		$verb = match(GET('harvest', '?int')) {
			1 => \structure\Member::HARVESTING,
			0 => \structure\Member::PLANTING,
			default => NULL
		};

		if($verb !== NULL) {
			\structure\MemberLib::setView('viewCommunityHome', $data->eStructure, $verb);
		}

		$page = \plant\CommunityHomeLib::getHomePage($data->eStructure, $_GET);

		$data->plants = $page['plants'];
		$data->structures = $page['structures'];
		$data->filters = $page['filters'];
		$data->search = $page['search'];
		$data->home = $page['home'];

		throw new \ViewAction($data);

	})

	->read('/ferme/{id}/bibliotheque/{plant}', function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		$data->eStructure->validate('assertIntelligenceVegetable');

		// L'espèce n'est retenue que si la bibliothèque la sert : le paramètre vient de l'URL et sert de pivot à toutes
		// les requêtes. Une autre ramène à l'accueil.
		$data->ePlant = \plant\CommunityLib::getPlantServed(GET('plant', 'string', NULL));

		if($data->ePlant->empty()) {
			throw new \RedirectAction(\plant\CommunityUi::urlCropPlan($data->eStructure, [], []));
		}

		$data->filters = \plant\CommunityLib::getCropPlanFilters($data->eStructure, $data->ePlant, $_GET);

		// L'espèce se montre jusqu'à ses onglets, qui demandent le consentement : sans lui, rien de ce qu'ils contiennent ne se calcule.
		$data->locked = ($data->eStructure->acceptIntelligenceCropPlan() === FALSE);

		if($data->locked) {
			throw new \ViewAction($data);
		}

		$varietySearch = \plant\CommunityLib::getVarietySearch(GET('sort'));

		$page = \plant\CommunityLib::getCropPlanPage($data->ePlant, $data->filters, $varietySearch);

		$data->filters = $page['filters'];
		$data->cropPlan = \plant\CommunityLib::prepareSlotsCreate($data->eStructure, $data->ePlant, $page['cropPlan'], $data->filters['seasonCreate']);

		throw new \ViewAction($data);

	})

	/**
	 * La fiche d'une variété, en panneau. Comme la page de l'espèce, elle s'ouvre à toute structure de légumes et ne
	 * montre ce qu'elle contient qu'à une structure qui consent.
	 */
	->read('/ferme/{id}/bibliotheque/variete/{reference@int}', function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		$data->eStructure->validate('assertIntelligenceVegetable');

		$data->ePlantVariety = \plant\CommunityLib::getVarietyReference(GET('reference', 'int'));

		if($data->ePlantVariety->empty()) {
			throw new NotExpectedAction('Variété de référence introuvable ou hors de la bibliothèque');
		}

		$data->ePlant = \plant\CommunityLib::getPlantByFqn($data->ePlantVariety['plant']['fqn']);

		$data->filters = \plant\CommunityLib::getFilters($data->eStructure, $data->ePlant, $_GET);

		// Comme la page de l'espèce, la fiche se montre jusqu'à ce qu'elle contient.
		$data->locked = ($data->eStructure->acceptIntelligenceCropPlan() === FALSE);

		if($data->locked) {
			throw new \ViewAction($data);
		}

		$page = \plant\CommunityLib::getVarietySheet($data->eStructure, $data->ePlant, $data->ePlantVariety, $data->filters);

		$data->sheet = \plant\CommunityLib::prepareVarietySlotsCreate($data->eStructure, $data->ePlant, $page['sheet'], $data->filters['seasonCreate']);
		$data->rating = $page['rating'];

		throw new \ViewAction($data);

	})
	->get('settings', function($data) {

		$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate('canManage');

		$data->eMember = $data->eStructure->getMember();
		$data->eMember->validate('canSelf');

		$data->eMember['climateStructure'] = \aggregate\CalendarLib::getClimate($data->eStructure);

		throw new \ViewAction($data);

	})
	/*
	 * Le filtre de la page ne passe jamais par ici : ce qu'on regarde le temps d'une visite ne dérègle rien.
	 */
	->post('doUpdateSettings', function($data) {

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canManage');

		$eMember = $data->eStructure->getMember();
		$eMember->validate('canSelf');

		$fw = new \FailWatch();

		$eMember->build(['viewCommunity', 'viewCommunityClimate'], $_POST);

		$fw->validate();

		\structure\MemberLib::update($eMember, ['viewCommunity', 'viewCommunityClimate']);

		throw new \ReloadAction();

	})
	/*
	 * Les suggestions de la recherche de l'arrivée, cherchées au fil de la frappe.
	 *
	 * Les filtres reçus ne servent qu'à **recomposer des liens**, jamais à calculer :
	 * la page d'arrivée les revalide un par un. C'est ce qui permet de les reprendre
	 * tels quels sans les contrôler ici.
	 */
	->post('query', function($data) {

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('assertIntelligenceVegetable');

		$data->cPlant = \plant\CommunityLib::getPlantReference();

		$data->filters = [];

		foreach(['altitude', 'climateRequested', 'mode', 'action', 'month', 'seasonCreate', 'actionHome', 'sortHome'] as $name) {
			$data->filters[$name] = POST($name, '?string') ?: NULL;
		}

		// `harvest=0` est un choix, « implantent », que `?: NULL` prendrait pour une absence.
		$data->filters['harvest'] = POST('harvest', '?int');
		$data->filters['bedWidth'] = POST('bedWidth', '?int');

		$data->query = trim(POST('query', '?string') ?? '');

		throw new \ViewAction($data);

	})

	/**
	 * Un autre mois de l'année de la communauté, sous la garde du panneau « Ajouter une série » qui l'affiche.
	 */
	->read('/ferme/{id}/bibliotheque/mois/{month@int}', function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		$data->eStructure->validate('assertIntelligenceVegetable');

		$month = GET('month', 'int');

		if($month < 1 or $month > 12) {
			throw new NotExpectedAction('Mois inconnu');
		}

		$seasonCreate = GET('seasonCreate', '?int');

		$data->seasonCreate = $data->eStructure->conf(\map\Configuration::class)->checkSeason($seasonCreate) ? $seasonCreate : NULL;

		$data->plan = \plant\CommunityMonthLib::getPlan($data->eStructure, $month);

		if($data->plan === []) {
			throw new NotExpectedAction('Agrégat vide');
		}

		throw new \ViewAction($data);

	});

/*
 * Cacher le semis en pépinière suit la personne et non la structure : il vaut sur toutes les espèces et toutes ses fermes.
 */
new \user\UserPage()
	->getElement(fn() => \user\ConnectionLib::getOnline())
	// Le semis se trace dans chaque créneau, chaque mois et la légende, tous tirés du même plan de culture :
	// en rendre une partie coûterait le même calcul du plan que la page entière.
	->doUpdateProperties('doUpdateSeedling', ['viewCommunitySeedling'], fn() => throw new \ReloadAction());
?>
