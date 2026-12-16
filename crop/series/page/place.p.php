<?php
$requiresSeries = function(\stdClass $data): void {

	if($data->source === 'bed') {
		throw new NotExpectedAction('Missing series');
	}

};

$given = function(string $name): bool {

	return (input_exists($name) and INPUT($name) !== '');

};

$refusesClosed = function(\stdClass $data): void {

	if($data->source !== 'bed' and $data->e['status'] === \series\Series::CLOSED) {

		// Le FailWatch se crée AVANT le log : createWatcher() part de zéro, donc un
		// watch né après l'échec ne le voit pas et validate() ne lève jamais. Le
		// garde journalisait dans le vide et l'assolement d'une série clôturée
		// restait modifiable.
		$fw = new \FailWatch();

		\Fail::log('series\Series::closed');

		$fw->validate();

	}

};

$viewSoil = function(\stdClass $data): string {

	return GET('view', [\structure\Member::PLAN, \structure\Member::GARDEN])
		?? $data->e['structure']->getView('viewSoil');

};

/**
 * La planche postée par un geste de son panneau. Sans série armée, la source `bed` l'a déjà lue et bornée à la
 * structure ouverte : la relire coûterait la planche, sa parcelle et son jardin une seconde fois.
 */
$getPostedBed = function(\stdClass $data): \map\Bed {

	if($data->source === 'bed') {
		return $data->eBed;
	}

	return \map\BedLib::getById(POST('bed'))
		->validate('canWrite')
		->validateProperty('structure', $data->eStructure);

};

$putSoilDates = function(\series\Series $eSeries): void {

	$soilDates = [];

	foreach($eSeries['cCultivation'] as $eCultivation) {

		if($eCultivation['startAction'] !== NULL) {

			$key = ($eCultivation['startAction'] === \series\Cultivation::SOWING) ? 'sowing' : 'planting';
			$week = $eCultivation->getStartWeek($eCultivation['season']);

			if($week !== NULL and ($soilDates[$key] ?? NULL) === NULL) {
				$soilDates[$key] = $week;
			} else if($week !== NULL) {
				$soilDates[$key] = min($soilDates[$key], $week);
			}

		}

		$harvests = array_merge($eCultivation['harvestWeeksExpected'] ?? [], $eCultivation['harvestWeeks'] ?? []);

		if($harvests !== []) {
			$soilDates['harvest'] = [
				min($harvests[0], $soilDates['harvest'][0] ?? $harvests[0], ...$harvests),
				max($harvests[0], $soilDates['harvest'][1] ?? $harvests[0], ...$harvests),
			];
		}

	}

	$eSeries['soilDates'] = $soilDates;

};

$ungrouped = function(): array {

	$value = input_exists('ungroup') ? (string)INPUT('ungroup') : '';

	if($value === '') {
		return [];
	}

	$ungrouped = [];

	foreach(explode('_', $value) as $part) {

		[$series, $beds] = array_pad(explode(':', $part, 2), 2, '');

		if(ctype_digit($series) === FALSE or $beds === '') {
			continue;
		}

		$list = array_values(array_filter(array_map(intval(...), explode('.', $beds))));

		if($list !== []) {
			$ungrouped[(int)$series] = $list;
		}

	}

	return $ungrouped;

};

new Page(function($data) use($viewSoil, $ungrouped, $given) {

		$data->ungrouped = $ungrouped();

		$data->eZoneSelected = GET('zone', 'map\Zone');

		\structure\StructureLib::load($data);

		if($given('cultivation')) {

			$data->eCultivation = \series\CultivationLib::getById(INPUT('cultivation'))
				->validate('canWrite')
				->validateProperty('structure', $data->eStructure);

			$data->e = $data->eCultivation['series'];
			$data->e['structure'] = $data->eStructure;

			$data->source = 'cultivation';

		} else if($given('series')) {

			$data->e = \series\SeriesLib::getById(INPUT('series'))
				->validate('canWrite')
				->validateProperty('structure', $data->eStructure);
			$data->e['structure'] = $data->eStructure;

			$data->source = 'series';

		} else if($given('task')) {

			$data->e = \series\TaskLib::getById(INPUT('task'))
				->validate('canWrite', 'acceptSoil')
				->validateProperty('structure', $data->eStructure);
			$data->e['structure'] = $data->eStructure;
			$data->e['season'] = ($data->e['doneWeek'] ?? $data->e['plannedWeek']) ?
				week_year($data->e['doneWeek'] ?? $data->e['plannedWeek']) :
				\Clock::year();
			$data->e['use'] = \series\Series::BED;
			$data->e['bedWidth'] = NULL;

			$data->source = 'task';

		} else if($given('bed')) {

			// Sans série, la planche se juge sur le droit d'écrire de la structure, qui est celui que la planche
			// demande (`map\Bed::canRead()`)
			$data->eStructure->validate('canWrite');

			$data->eBed = \map\BedLib::getById(INPUT('bed'))
				->validate(\Route::getRequestMethod() === 'POST' ? 'canWrite' : 'canRead')
				->validateProperty('structure', $data->eStructure);

			$data->e = new \series\Series([
				'structure' => $data->eStructure,
				'season' => INPUT('season', 'int') ?: \Clock::year(),
			]);

			$data->source = 'bed';

		} else {
			throw new NotExpectedAction('Missing entry');
		}

		$data->eContext = input_exists('context') ?
			\series\SeriesLib::getById(INPUT('context'))->validate('canWrite')->validateProperty('structure', $data->e['structure']) :
			new \series\Series();

		$data->gesture = POST('gesture', ['move', 'copy', 'add', 'remove', 'resize', 'complete', 'length', 'empty', 'swap'], 'add');

		// D'où le panneau a été ouvert. La fiche série affiche son assolement en
		// dessous, le plan d'assolement non, et les deux postent les mêmes actions sur
		// les mêmes éléments : rien dans la requête ne les distingue sans cela.
		$data->origin = INPUT('origin', ['series']);

		$data->viewSoil = $viewSoil($data);

		// La Liste et le Plan de la page d'assolement, comme le panneau de placement d'une série, courent sur trente-six
		// mois (PlaceUi::setContinuous()) : les réponses de leurs gestes les redessinent sur le même axe. Le panneau d'une
		// intervention et la fiche série n'envoient pas l'axe.
		\series\PlaceUi::setContinuous(in_array($data->viewSoil, [\structure\Member::PLAN, \structure\Member::GARDEN], TRUE) and GET('axis') === 'continuous');

		$data->search = ($data->source === 'bed') ?
			new Search() :
			new Search([
				'canWidth' => \map\BedLib::countWidthsByStructure($data->e['structure'], $data->e['season']) > 1,
				'mode' => GET('mode', [NULL, \map\Plot::GREENHOUSE, \map\Plot::OPEN_FIELD]) ?? \series\PlaceLib::getSearchMode($data->e),
			] + \series\PlaceLib::getFilterInput());

	})
	->get('update', function($data) use($refusesClosed, $putSoilDates) {

		$refusesClosed($data);

		\structure\MemberLib::addHelper($data->e['structure'], \series\PlaceLib::HELPER_EDITING);

		if(
			$data->source === 'series' or
			$data->source === 'cultivation'
		) {
			\series\SeriesLib::fillTimeline($data->e);
		}

		$view = match($data->source) {
			'cultivation' => 'updateCultivation',
			'series' => (GET('inline') === '1') ? 'updateCultivation' : 'updateModal',
			'task' => 'updateModal',
		};

		// Le panneau de placement d'une série court sur les trente-six mois de la Liste et s'ouvre sur le mois où la série
		// prend sa planche, qui peut tomber dans la saison d'avant (décidé le 2026-12-11). Ses onglets et ses filtres
		// rejouent cette route, et ses gestes envoient l'axe (SeriesPlace.axis()). Celui d'une intervention garde les douze
		// mois de la saison.
		if($view === 'updateModal') {

			\series\PlaceUi::setContinuous($data->source === 'series');

			if($data->source === 'series') {
				$data->e['soilFirst'] = \series\PlaceLib::getSoilFirst($data->e);
			}

		}

		// Témoin du contrôle de fidélité, réservé au dev : le plan entier est rendu au
		// lieu du paquet d'état, pour vérifier que le paquet ne perd rien.
		$data->full = (LIME_ENV === ENV_DEV and GET('full') === '1');

		// On récupère les emplacements
		$data->cZone = \map\ZoneLib::getByStructure($data->e['structure'], season: $data->e['season']);

		if($view === 'updateCultivation' and $data->full === FALSE) {
			\map\PlotLib::putFromZoneWithSeriesBounds($data->e['structure'], $data->cZone, $data->e['season'], [$data->e['season'], $data->e['season'] - 1, $data->e['season'] + 1]);
		} else {
			\map\PlotLib::putFromZoneWithSeries($data->e['structure'], $data->cZone, $data->e['season'], [$data->e['season'], $data->e['season'] - 1, $data->e['season'] + 1], onlySeries: ($data->source !== 'task'), withTaskWeeks: $data->e['structure']->getView('viewSoilTaskWeeks'));
		}

		$data->e['cPlace'] = \series\PlaceLib::getByElement($data->e);

		\work\ActionLib::getMainByStructure($data->e['structure']);

		switch($data->source) {

			case 'cultivation' :
			case 'series' :

				$putSoilDates($data->e);

				$data->ccCultivation = \series\CultivationLib::getForSelector($data->e['structure'], $data->e['season'], $data->e);

				\map\ZoneLib::test($data->cZone, $data->search, $data->e);

				break;

			case 'task' :

				$data->search = new Search();

				break;

		}

		// Sans bac — sur petit écran — le plan demande le mode placement pour
		// une série, et le veut rendu dans la page plutôt qu'en panneau.
		throw new \ViewAction($data, ':'.$view);

	})
	->get('panel', function($data) use($putSoilDates) {

		\series\SeriesLib::fillTimeline($data->e);

		$data->e['cPlace'] = \series\PlaceLib::getByElement($data->e);

		$putSoilDates($data->e);

		$data->eContext = $data->e;

		\series\PlaceLib::putPlanContext($data, onlySeriesCards: TRUE);

		throw new \ViewAction($data, ':panel');

	})
	->get('bedPanel', function($data) {

		$data->eBed = \map\BedLib::getById(GET('bed'))->validate('canRead');

		if($data->eBed['structure']['id'] !== $data->e['structure']['id']) {
			throw new NotExpectedAction('Invalid bed');
		}

		$data->eSeriesContext = ($data->source === 'bed') ? new \series\Series() : $data->e;

		$data->cSeriesBed = \series\PlaceLib::getSeriesByBed($data->eBed, $data->e['season']);
		$data->rotations = \series\PlaceLib::getRotationsByBed($data->eBed, $data->e['season']);
		$data->freeGap = \series\PlaceLib::getFreeGapByBed($data->cSeriesBed);
		$data->cBedSwap = \map\BedLib::getByPlot($data->eBed['plot'], $data->e['season']);

		// La planche comme rattachement : le menu en tire la liste des notes filtrée sur elle.
		$data->eBed['eTarget'] = new \note\Target([
			'targetType' => \map\NoteTargetLib::getType(),
			'targetId' => $data->eBed['id']
		]);

		// La structure se relit entière, l'ouverture des notes lisant son type.
		$data->cNoteLinked = \note\NoteLib::getByTargets(\structure\StructureLib::getById($data->eBed['structure']['id']), [
			$data->eBed['eTarget']['targetType'] => [$data->eBed['id']]
		]);

		throw new \ViewAction($data, ':bedPanel');

	})
	->get('ungroupAi', function($data) use($requiresSeries) {

		$requiresSeries($data);

		\series\PlaceLib::putPlanContext($data, onlySeriesCards: TRUE);

		$data->targetBeds = GET('beds', 'array');

		throw new \ViewAction($data, ':ungroupAi');

	})
	->post('doMove', function($data) use($requiresSeries, $refusesClosed) {

		$requiresSeries($data);
		$refusesClosed($data);

		$fw = new \FailWatch();


		$data->flashBeds = POST('to', 'array');

		\series\PlaceLib::moveBeds($data->e, POST('from', 'array'), POST('to', 'array'), input_exists('size') ? POST('size', 'int') : NULL);

		$fw->validate();

		\series\PlaceLib::putPlanContext($data, onlySeriesCards: TRUE);

		$data->targetBeds = array_merge(POST('from', 'array'), POST('to', 'array'));

		throw new \ViewAction($data, ':doTargetAi');

	})
	->post('doAdd', function($data) use($requiresSeries, $refusesClosed) {

		$requiresSeries($data);
		$refusesClosed($data);

		$fw = new \FailWatch();


		$data->flashBeds = POST('beds', 'array');

		\series\PlaceLib::addBeds($data->e, POST('beds', 'array'), input_exists('size') ? POST('size', 'int') : NULL);

		$fw->validate();

		\series\PlaceLib::putPlanContext($data, onlySeriesCards: TRUE);

		$data->targetBeds = POST('beds', 'array');

		throw new \ViewAction($data, ':doTargetAi');

	})
	->post('doRemove', function($data) use($requiresSeries, $refusesClosed) {

		$requiresSeries($data);
		$refusesClosed($data);

		$fw = new \FailWatch();


		$data->flashBeds = POST('beds', 'array');

		\series\PlaceLib::removeBeds($data->e, POST('beds', 'array'));

		$fw->validate();

		\series\PlaceLib::putPlanContext($data, onlySeriesCards: TRUE);

		$data->targetBeds = POST('beds', 'array');

		throw new \ViewAction($data, ':doTargetAi');

	})
	->post('doMoveMany', function($data) use($requiresSeries, $refusesClosed) {

		$requiresSeries($data);
		$refusesClosed($data);

		$fw = new \FailWatch();

		$moves = json_decode(POST('moves'), TRUE) ?? [];


		$data->flashBeds = array_merge(...array_map(fn($move) => $move['to'] ?? [], $moves));

		\series\PlaceLib::moveMany($data->e['structure'], $moves);

		$fw->validate();

		\series\PlaceLib::putPlanContext($data);

		throw new \ViewAction($data, ':doMove');

	})
	->post('doLength', function($data) use($requiresSeries, $refusesClosed) {

		$requiresSeries($data);
		$refusesClosed($data);

		$fw = new \FailWatch();

		$eBed = \map\BedLib::getById(POST('bed'))->validate('canWrite');


		$data->flashBeds = [$eBed['id']];

		\series\PlaceLib::setSize($data->e, $eBed, POST('size', 'int'));

		$fw->validate();

		\series\PlaceLib::putPlanContext($data, onlySeriesCards: TRUE);

		$data->targetBeds = [$eBed['id']];

		throw new \ViewAction($data, ':doTargetAi');

	})
	->post('doEmptyBed', function($data) use($refusesClosed, $getPostedBed) {

		$refusesClosed($data);

		$fw = new \FailWatch();

		$eBed = $getPostedBed($data);

		$cSeries = \series\PlaceLib::emptyBed($eBed, $data->e['season']);

		$fw->validate();

		\series\PlaceLib::putPlanContext($data, cSeriesCards: $cSeries, cBedTouched: new \Collection([$eBed]));

		$data->targetBeds = [$eBed['id']];

		throw new \ViewAction($data, ':doTargetAi');

	})
	->post('doSwapBed', function($data) use($refusesClosed, $getPostedBed) {

		$refusesClosed($data);

		$fw = new \FailWatch();

		$eBed = $getPostedBed($data);

		$eBedSwap = \map\BedLib::getById(POST('swap'))
			->validate('canWrite')
			->validateProperty('structure', $data->eStructure);

		\series\PlaceLib::swapBeds($eBed, $eBedSwap, $data->e['season']);

		$fw->validate();

		// L'échange garde les séries de chaque planche : celles des deux, lues après, sont celles d'avant
		$cSeries = \series\PlaceLib::getSeriesByBed($eBed, $data->e['season']);
		$cSeries->appendCollection(\series\PlaceLib::getSeriesByBed($eBedSwap, $data->e['season']));

		\series\PlaceLib::putPlanContext($data, cSeriesCards: $cSeries, cBedTouched: new \Collection([$eBed, $eBedSwap]));

		$data->targetBeds = [$eBed['id'], $eBedSwap['id']];

		throw new \ViewAction($data, ':doTargetAi');

	})
	->post('doRemoveSeries', function($data) use($requiresSeries, $refusesClosed) {

		$requiresSeries($data);
		$refusesClosed($data);

		$fw = new \FailWatch();


		\series\PlaceLib::clearSeries($data->e);

		$fw->validate();

		\series\PlaceLib::putPlanContext($data);

		throw new \ViewAction($data, ':doMove');

	})
	->post('doUpdate', function($data) use($requiresSeries, $refusesClosed) {

		$requiresSeries($data);
		$refusesClosed($data);

		$fw = new \FailWatch();

		$cPlace = \series\PlaceLib::buildFromBeds(
			match($data->source) {
				'series', 'cultivation' => 'series',
				'task' => 'task',
			},
			$data->e,
			POST('beds', 'array'),
			POST('sizes', 'array')
		);

		if($fw->ok()) {

			match($data->source) {
				'series', 'cultivation' => \series\PlaceLib::replaceForSeries($data->e, $cPlace),
				'task' => \series\PlaceLib::replaceForTask($data->e, $cPlace),
			};
		}

		$fw->validate();

		if($data->source === 'cultivation') {

			\work\ActionLib::getMainByStructure($data->e['structure']);

			\series\SeriesLib::fillTimeline($data->e);

			$data->cZone = \map\ZoneLib::getByStructure($data->e['structure'], season: $data->e['season']);

			\map\PlotLib::putFromZoneWithSeries($data->e['structure'], $data->cZone, $data->e['season'], [$data->e['season'], $data->e['season'] - 1, $data->e['season'] + 1], onlySeries: TRUE, withTaskWeeks: $data->e['structure']->getView('viewSoilTaskWeeks'));

			$data->ccCultivation = \series\CultivationLib::getForSelector($data->e['structure'], $data->e['season']);

		} else {
			$data->cPlace = \series\PlaceLib::getByElement($data->e);
		}

		throw new \ViewAction($data);

	});

/**
 * La fiche d'une série au jour d'aujourd'hui, celle du plan 3D (`SeriesLib::getSheet()`), sur sa propre saison : un bloc
 * d'une saison voisine l'ouvre aussi. Seule une série en place aujourd'hui a des gestes, quelle que soit sa saison : une
 * série de l'an prochain semée en décembre se récolte et s'entretient comme celle de l'an passé encore en terre en janvier.
 */
function placeSheetPrepare(\stdClass $data, \series\Series $eSeries): void {

	$season = $eSeries['season'];

	$data->eSeries = $eSeries;
	$data->date = \Clock::date();
	$data->sheet = \series\SeriesLib::getSheet($data->eStructure, $eSeries, $season);

	// Une série que ses dates ne bornent pas (`getBedDates()`) est tenue en place à toute date : sa saison est alors la
	// seule borne, et seule l'année en cours lui donne des gestes
	$data->inPlace = (
		$eSeries->isInPlace($season, $data->date) and
		($eSeries->getBedDates($season) !== [NULL, NULL] or $season === \Clock::year())
	);

	// La pastille du titre est celle de la première culture, comme au plan 3D : une série sans culture n'en a pas
	$data->color = $data->sheet['series'][0]['cultivations'][0]['color'] ?? NULL;

	// Les cultures de la série : la fiche du plan de culture pose leur vignette, « Récolter » les propose à une série en place
	$data->cCultivation = \series\CultivationLib::getBySeries($eSeries);
	// La fiche du plan de culture donne le chiffre d'affaires prévisionnel de chaque culture, celui de sa colonne. Il se
	// calcule pour toute fiche, une lecture du prévisionnel de la saison : la route ne sait pas d'où la fiche s'ouvre, et
	// la fiche redessinée après une récolte ou une intervention doit le garder
	\series\CultivationLib::fillSales($data->eStructure, new \Collection([$data->cCultivation]));
	$data->canHarvest = \planning\HarvestWeekLib::canHarvest($data->eStructure);
	$data->canTask = new \series\Task(['structure' => $data->eStructure])->assertCreate();

}

/**
 * La fiche d'une série sur le plan d'assolement et ses gestes, qui la redessinent. Cette page ne charge que la
 * structure : la branche `task` de la précédente exige `acceptSoil`, et sa branche `bed` une planche qu'on lit en
 * membre, quand la fiche s'ouvre à quiconque ouvre le plan d'assolement et Séries (`Structure::canProduction()`,
 * comme `series/index.p.php`), conseiller compris, ses gestes suivant chacun son droit. `Series::canRead()` seul
 * l'ouvrirait à tout membre, un vendeur sans rôle de production compris.
 */
new Page(function($data) {

		\structure\StructureLib::load($data, parameterName: 'id');

		// Le panneau du planning d'où part la saisie, que la réponse ferme.
		$data->panel = NULL;

	})
	->get('sheet', function($data) {

		$data->eStructure->validate('canProduction');

		$eSeries = \series\SeriesLib::getById(GET('series'))
			->validate('canRead')
			->validateProperty('structure', $data->eStructure);

		placeSheetPrepare($data, $eSeries);

		throw new \ViewAction($data, ':sheet');

	})
	/**
	 * La saisie du pavé ouvert depuis la fiche (`planning/harvestWeek:opener`, `origin=assolement`), sous les contrôles de
	 * `planning/harvestWeek` : son constructeur (droit, saison, jours, semaine passée ou en cours) puis `doHarvest`.
	 */
	->post('doHarvest', function($data) {

		$data->eStructure->validate('canPlanningLimited');

		if(\planning\HarvestWeekLib::canHarvest($data->eStructure) === FALSE) {
			throw new NotAllowedAction();
		}

		$week = POST('week', fn($value) => Filter::check('week', $value), \Clock::week());
		$days = \planning\HarvestWeekLib::getWeekDays($data->eStructure, $week, POST('open', fn($value) => Filter::check('date', $value)));

		if(\planning\HarvestWeekLib::getCreateDate($days) === NULL) {
			throw new NotExpectedAction('No harvest in a future week');
		}

		$eCultivation = \series\CultivationLib::getById(POST('cultivation', 'int'))
			->validate('canWrite')
			->validateProperty('structure', $data->eStructure);

		$fw = new FailWatch();

		$eTaskChosen = \planning\HarvestWeekLib::getTaskChosen($data->eStructure, $eCultivation, $week, $_POST);

		// Les minutes de la case Temps du pavé, en heures de la personne connectée
		$input = \planning\HarvestWeekLib::getKeypadInput($_POST);

		$fw->validate();

		\planning\HarvestWeekLib::writeEntry($data->eStructure, $eCultivation, $days, $input, $eTaskChosen);

		// Le pavé de « Récolter » (`harvestWeek:opener`) se ferme comme un panneau, la fiche redessinée s'éclaire
		$data->panel = 'planning-harvest-keypad';

		placeSheetRespond($data, $eCultivation['series']);

	})
	/**
	 * La saisie du panneau « Nouvelle intervention » ouvert depuis la fiche (`planning/taskWeek:create`, `origin=assolement`),
	 * sous les contrôles de `planning/taskWeek:doCreate` : le droit, puis `TaskCreateLib::createCollection()`, qui
	 * refuse une semaine hors saison et un jour hors de la semaine. La réponse redessine la série d'où vient le panneau, même quand les cultures
	 * choisies ont changé : la fiche ne montre que les siennes.
	 */
	->post('doCreate', function($data) {

		$data->eStructure->validate('canPlanningLimited');

		if(new \series\Task(['structure' => $data->eStructure])->canCreate() === FALSE) {
			throw new NotAllowedAction();
		}

		$when = POST('when', fn($value) => Filter::check('week', $value)) ?? throw new NotExpectedAction('Invalid week');

		$eSeries = \series\SeriesLib::getById(POST('series', 'int'))
			->validate('canRead')
			->validateProperty('structure', $data->eStructure);

		\planning\TaskCreateLib::createCollection($data->eStructure, $when, $_POST);

		$data->panel = 'panel-planning-task-create';

		placeSheetRespond($data, $eSeries);

	})
	/**
	 * La couleur des blocs, choisie dans le jeton Affichage de la Liste et du Plan (HeaderUi::getSoilDisplay()). Elle est enregistrée
	 * sur l'adhésion, puis la réponse donne de quoi repeindre les blocs et les cartes des séries que la page montre, sans
	 * rien redessiner : la fenêtre de temps, la barre et sa recherche, le mode assolement et la série armée restent.
	 * Recharger la page les perdait : un rechargement ajax ne réveille pas les scripts de la page (retour 45 du chantier
	 * assolement-grille).
	 */
	->post('doSoilColor', function($data) {

		$data->eStructure->validate('canProduction');

		// Le lecteur d'une ferme école ou d'une production partagée à son groupe passe les droits sans adhésion : rien où
		// écrire la couleur, et le jeton Affichage ne la lui propose pas (HeaderUi::getSoilDisplay())
		if($data->eStructure->getMember()->exists() === FALSE) {
			throw new NotExpectedAction('Missing member');
		}

		$color = POST('color', [\structure\Member::PLANT, \structure\Member::FAMILY]) ?? throw new NotExpectedAction('Invalid color');

		// La couleur ne change ni les séries, ni la fenêtre, ni le bac : la page repeint les blocs et les cartes qu'elle
		// montre, sans les redessiner (SeriesSoilMenu.repaint())
		// Une seule valeur et non un tableau : PHP coupe un tableau à max_input_vars, 1 000 en dev. La liste est bornée
		// avant d'être découpée, sans quoi une chaîne de 30 Mo épuise la mémoire dans explode()
		$series = explode(',', POST('series'), \series\PlaceLib::SOIL_COLOR_SERIES + 1);

		if(count($series) > \series\PlaceLib::SOIL_COLOR_SERIES) {
			throw new NotExpectedAction('Too many series');
		}

		$series = array_values(array_unique(array_filter(array_map(intval(...), $series), fn(int $id) => $id > 0)));

		\structure\MemberLib::setView('viewSoilColor', $data->eStructure, $color);

		$data->view = (GET('view') === \structure\Member::GARDEN) ? \structure\Member::GARDEN : \structure\Member::PLAN;
		$data->ccCultivation = \series\CultivationLib::getForSoilColor($data->eStructure, $series);

		throw new \ViewAction($data, ':doSoilColor');

	});

/**
 * La fiche relue après un geste.
 */
function placeSheetRespond(\stdClass $data, \series\Series $eSeries): void {

	placeSheetPrepare($data, \series\SeriesLib::getById($eSeries['id']));

	throw new \ViewAction($data, ':doSheet');

}
?>
