<?php
/*
 * Les prix de vente que le formulaire d'une série pose sur le prévisionnel, une ligne par production
 * (SeriesUi::getForecast()). La ligne se désigne par la série et la culture construites, jamais par le POST, qui ne
 * porte que l'index de la production. Un prix posté pour une production demande le droit d'écrire le prévisionnel,
 * saisi ou non : le formulaire ne les montre qu'avec lui, et l'envoi se contourne. Seule une carte
 * saisie (`forecastWrite[n]`) s'écrit, et seulement sur la saison qu'elle a lue.
 */
$buildForecasts = function(\series\Series $eSeries, Collection $cCultivation): Collection {

	$cForecast = new Collection();

	foreach(POST('plant', 'array', []) as $index => $plant) {

		$posted = (
			array_key_exists($index, POST('privatePrice', 'array', [])) or
			array_key_exists($index, POST('proPrice', 'array', []))
		);

		if($posted === FALSE) {
			continue;
		}

		// Une série ne porte qu'une production par espèce (SeriesLib::prepareCreate(), prepareUpdate())
		$eCultivation = $cCultivation->find(fn($eCultivation) => $eCultivation['plant']['id'] === (int)$plant)->first();

		if($eCultivation === NULL) {
			continue;
		}

		$eForecast = new \plant\Forecast([
			'structure' => $eSeries['structure'],
			'season' => $eSeries['season'],
			'plant' => $eCultivation['plant'],
			'unit' => $eCultivation['mainUnit'],
		]);

		$eForecast->validate('canWrite', 'acceptWrite');

		// La carte porte la saison qu'elle a lue : une série passée à une autre saison n'écrit pas ses prix sur celle-ci
		if((POST('forecastWrite', 'array', [])[$index] ?? '') !== (string)$eSeries['season']) {
			continue;
		}

		$eForecast->buildIndex(['privatePrice', 'proPrice'], $_POST, $index);

		$cForecast[] = $eForecast;

	}

	return $cForecast;

};

/*
 * Après un geste de la fenêtre de reprise des pérennes (SeriesUi::importPerennial()), elle reste ouverte et se
 * redessine sans la série traitée ; le plan dessous se recharge à sa fermeture.
 * Le dernier geste recharge le plan, la fenêtre n'ayant plus rien à proposer (décidé le 2026-12-12).
 */
$reloadImportPerennial = function(\stdClass $data): never {

	$data->season = $data->e['season'] + 1;

	\work\ActionLib::getMainByStructure($data->eStructure);
	\series\PlaceUi::setContinuous(TRUE);

	$data->ccCultivation = \series\SeriesLib::getImportPerennialCultivations($data->eStructure, $data->season);

	if($data->ccCultivation->empty()) {
		throw new ReloadAction();
	}

	throw new ViewAction($data);

};

new \series\CultivationPage(function($data) {

		\user\ConnectionLib::checkLogged();

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('acceptCultivation');

		new \series\Series(['structure' => $data->eStructure])->validate('canCreate');

		\structure\StructureLib::connectDatabase($data->eStructure);

	})
	->create(function($data) {

		$data->cPlant = \plant\PlantLib::getByStructure($data->eStructure, properties: ['id', 'name']);

		throw new \ViewAction($data);

	})
	->post('doCreate', function($data) use($buildForecasts) {

		$fw = new FailWatch();

		// La structure est passée plutôt que relue de l'entrée : prepareCreate() la validerait sur canManage()
		$prepare = \series\SeriesLib::prepareCreate($_POST, $data->eStructure, harvestFromInput: TRUE, harvestFromForm: TRUE, startRequired: TRUE, origin: 'page');

		if($fw->ok()) {

			[$eSeries, $cCultivation] = $prepare;

			$cFlow = new Collection();

			// Les semaines d'un itinéraire sont celles de la frise : prepareFlows() les rend absolues
			if($eSeries['sequence']->notEmpty()) {
				$cFlow = \sequence\FlowLib::getBySequence($eSeries['sequence'], ($eSeries['cycle'] === \series\Series::PERENNIAL) ? 1 : NULL, ['plant' => ['name']]);
				\series\SeriesLib::prepareFlows($eSeries, $cCultivation, $cFlow);
				$fw->validate();
			}

			$cForecast = $buildForecasts($eSeries, $cCultivation);

			$fw->validate();

			\series\SeriesLib::createWithCultivations($eSeries, $cCultivation, $cFlow, 0, harvestsFromFlows: FALSE, cForecast: $cForecast);

		}

		$fw->validate();

		// La série créée se voit dans le plan, à sa place : on y revient plutôt que
		// d'ouvrir sa fiche, la page défile jusqu'à elle et le voile du socle l'éclaire.
		$url = \structure\StructureUi::urlCultivationSeries($data->eStructure, \structure\Member::AREA, season: $eSeries['season']);

		if(Route::getRequestedWith() === 'ajax') {

			$t = new AjaxTemplate();
			$t->ajaxRedirect($url, TRUE);
			$t->js()->success('series', 'Series::created');
			$t->js()->highlight(['.series-item-planning[data-series="'.$eSeries['id'].'"]']);
			$t->js()->eval('Series.scrollTo('.json_encode([$eSeries['id']]).')');

			throw new JsonAction($t->pushInstructions()->getOutput());

		}

		throw new RedirectAction($url.'&success=series\\Series::created');

	})
	->post('addPlant', function($data) {

		$data->season = POST('season', 'int');

		// La saison du sélecteur, qui suit la frise jusqu'à une saison que l'enregistrement ajoutera
		$data->eStructure->conf(\map\Configuration::class)->validateSeasonOpen($data->season, new \series\Series(['structure' => $data->eStructure])->canAddSeason());

		$data->ePlant = \plant\PlantLib::getById(POST('plant'))->validateProperty('structure', $data->eStructure);

		$use = \series\Series::POST('use', 'use', \series\Series::BED);

		$data->eSeries = new \series\Series([
			'structure' => $data->eStructure,
			'season' => $data->season,
			'cycle' => \series\Series::POST('cycle', 'cycle', function() {
				throw new NotExpectedAction('Missing cycle');
			}),
			'use' => $use,
			'area' => NULL,
			'areaTarget' => 0,
			'length' => NULL,
			'lengthTarget' => ($use === \series\Series::BED) ? 0 : NULL,
			'bedWidth' => $data->eStructure->conf(\map\Configuration::class)['defaultBedWidth'],
			'alleyWidth' => $data->eStructure->conf(\map\Configuration::class)['defaultAlleyWidth']
		]);

		$data->cAction = \work\ActionLib::getByStructure($data->eStructure, fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], index: 'fqn');

		$data->eCultivation = \series\CultivationLib::getNew($data->eSeries, $data->ePlant);

		// La série du formulaire n'est pas postée, donc pas son mode : la frise lit les durées de l'implantation
		// par series:durations, avec le mode du formulaire, dès son ouverture (SeriesWrite.start())
		$data->eCultivation['durations'] = NULL;

		\series\CultivationLib::fillFrise($data->eCultivation);

		\plant\ForecastLib::fillForSeries($data->eSeries, new Collection([$data->eCultivation]));

		$data->nextIndex = POST('index', 'int', 0) + 1;

		throw new \ViewAction($data);

	});

(new Page(function($data) {

		$data->season = INPUT('season', 'int');

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'));

		$eSeries = new \series\Series(['structure' => $data->eStructure])->validate('canCreate');

		// La saison se juge sur le réglage de la carte, qui vit dans la base de la structure : elle s'ouvre avant
		\structure\StructureLib::connectDatabase($data->eStructure);

		// Pendant la saisie, la saison du sélecteur suit la frise jusqu'à une saison que l'enregistrement ajoutera. Le
		// formulaire, lui, s'ouvre toujours depuis une saison créée (validateSeason() de chacune des actions qui l'ouvrent)
		$data->eStructure->conf(\map\Configuration::class)->validateSeasonOpen($data->season, $eSeries->canAddSeason());

	}))
	->get('createFrom', function($data) {

		$data->eStructure->conf(\map\Configuration::class)->validateSeason($data->season);

		throw new ViewAction($data);

	})
	/*
	 * Les fenêtres des deux blocs de reprise de la saison précédente, en tête du plan (SeriesUi::displayImport()),
	 * réservées comme eux à qui gère la structure. N'écrivent rien.
	 */
	->get('importPerennial', function($data) {

		$data->eStructure->validate('canManage');
		$data->eStructure->conf(\map\Configuration::class)->validateSeason($data->season);

		// Comme celle des annuelles (importAnnual), chaque série sur sa ligne du plan de culture, changée en la saison
		// que « Continuer cette saison » écrirait
		\work\ActionLib::getMainByStructure($data->eStructure);
		\series\PlaceUi::setContinuous(TRUE);

		$data->ccCultivation = \series\SeriesLib::getImportPerennialCultivations($data->eStructure, $data->season);

		throw new ViewAction($data);

	})
	->get('importAnnual', function($data) {

		$data->eStructure->validate('canManage');
		$data->eStructure->conf(\map\Configuration::class)->validateSeason($data->season);

		$series = \series\SeriesLib::getImportAnnualIds($data->eStructure, $data->season);

		// Chaque série sur sa ligne du plan de culture, comme index.p.php le charge, puis changée en la copie que
		// Dupliquer écrirait sur la saison : la frise montre la destination
		\work\ActionLib::getMainByStructure($data->eStructure);
		\series\PlaceUi::setContinuous(TRUE);

		if($series === []) {
			$data->ccCultivation = new Collection()->setDepth(2);
		} else {
			$data->ccCultivation = \series\CultivationLib::getForArea($data->eStructure, $data->season - 1, \structure\Member::PLANT, $series);
			\series\SeriesLib::fillImportAnnualCopy($data->ccCultivation, $data->season);
		}

		$data->eActionHarvest = \work\ActionLib::getByStructure($data->eStructure, fqn: ACTION_RECOLTE);

		throw new ViewAction($data);

	})
	// Le bouton Ignorer du bloc des séries annuelles : la saison n'en reprend aucune, le bloc ne revient plus
	->post('doIgnoreImportAnnual', function($data) {

		$data->eStructure->validate('canManage');

		$eConfiguration = $data->eStructure->conf(\map\Configuration::class);
		$eConfiguration->validateSeason($data->season);

		\map\ConfigurationLib::ignoreImportAnnual($eConfiguration, $data->season);

		throw new ReloadAction();

	})
	/*
	 * Ce que propose le champ unique du panneau « Ajouter une série » : les espèces de la structure, puis ses
	 * itinéraires techniques si elle en a. N'écrit rien.
	 */
	->post('queryCreate', function($data) {

		$data->eStructure->conf(\map\Configuration::class)->validateSeason($data->season);

		$query = POST('query');

		$data->cPlant = \plant\PlantLib::getFromQuery($query, $data->eStructure);

		if($data->eStructure->conf(\structure\Feature::class)['hasSequences']) {
			$data->cActionMain = \work\ActionLib::getMainByStructure($data->eStructure);
			$data->ccCrop = \sequence\CropLib::getFromQuery($data->eStructure, $data->cActionMain, $query);
		} else {
			$data->cActionMain = new Collection();
			$data->ccCrop = new Collection();
		}

		throw new ViewAction($data);

	})
	->get('createFromPlant', function($data) {

		$data->eStructure->conf(\map\Configuration::class)->validateSeason($data->season);

		$data->eMember = $data->eStructure->getMember();
		$data->ePlant = \plant\PlantLib::getById(GET('plant'))->validateProperty('structure', $data->eStructure);
		$data->cAction = \work\ActionLib::getByStructure($data->eStructure, fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], index: 'fqn');

		$data->eSeries = new \series\Series([
			'structure' => $data->eStructure,
			'name' => $data->ePlant['name'],
			'nameAuto' => TRUE,
			'nameDefault' => $data->ePlant['name'],
			'use' => \series\Series::BED,
			'area' => NULL,
			'areaTarget' => NULL,
			'length' => NULL,
			'lengthTarget' => NULL,
			'cycle' => $data->ePlant['cycle'],
			'mode' => \series\Series::OPEN_FIELD,
			'season' => $data->season,
			'bedWidth' => $data->eStructure->conf(\map\Configuration::class)['defaultBedWidth'],
			'alleyWidth' => $data->eStructure->conf(\map\Configuration::class)['defaultAlleyWidth']
		]);

		$data->eCultivation = \series\CultivationLib::getNew($data->eSeries, $data->ePlant);

		\plant\CommunityLib::prepareCreateFromSlot($data->eStructure, $data->ePlant, $data->eSeries, $data->eCultivation, $_GET);

		// Les durées de la frise, pour l'implantation préremplie. La frise les relit par series:durations quand
		// l'implantation change, et au premier choix d'une production qui n'en a pas
		$data->eCultivation['durations'] = ($data->eCultivation['seedling'] === NULL) ? NULL : \plant\CommunityLib::getDurationsBySources($data->eStructure, $data->ePlant, $data->eSeries, $data->eCultivation['seedling']);

		\series\CultivationLib::fillFrise($data->eCultivation);

		\plant\ForecastLib::fillForSeries($data->eSeries, new Collection([$data->eCultivation]));

		throw new ViewAction($data);

	})
	/*
	 * Les durées que la frise du formulaire de création relit quand l'espèce, l'implantation ou le mode
	 * changent. N'écrit rien : la frise compte ses dates elle-même sur ce tableau.
	 */
	->get('durations', function($data) {

		$data->ePlant = \plant\PlantLib::getById(GET('plant'))->validateProperty('structure', $data->eStructure);

		$data->seedling = \series\Cultivation::GET('seedling', 'seedling', function() {
			throw new NotExpectedAction('Missing seedling');
		});

		$eSeries = new \series\Series([
			'structure' => $data->eStructure,
			'mode' => \series\Series::GET('mode', 'mode', function() {
				throw new NotExpectedAction('Missing mode');
			}),
		]);

		$data->durations = \plant\CommunityLib::getDurationsBySources($data->eStructure, $data->ePlant, $eSeries, $data->seedling);
		$data->fromSequence = GET('fromSequence', 'bool');

		throw new ViewAction($data);

	})
	/*
	 * Changer de mode ou de largeur dans le formulaire ouvert depuis un créneau. N'écrit rien : le menu
	 * de densité se relit sur le contenu du formulaire, pour annoncer ce que le champ rendra.
	 */
	->post('changeDensities', function($data) {

		$data->ePlant = \plant\PlantLib::getById(GET('plant'))->validateProperty('structure', $data->eStructure);

		$data->eSeries = new \series\Series([
			'structure' => $data->eStructure,
			'use' => \series\Series::POST('use', 'use', \series\Series::BED),
			'mode' => \series\Series::POST('mode', 'mode', function() {
				throw new NotExpectedAction('Missing mode');
			}),
			'bedWidth' => \series\Series::POST('bedWidth', 'bedWidth', NULL),
			'alleyWidth' => \series\Series::POST('alleyWidth', 'alleyWidth', NULL),
		]);

		$data->densities = \plant\CommunityLib::getDensitiesBySeries($data->eStructure, $data->ePlant, $data->eSeries, $_GET);

		throw new ViewAction($data);

	})
	->get('createFromSequence', function($data) {

		$data->eStructure->conf(\map\Configuration::class)->validateSeason($data->season);


		// Ses espèces et ses actions sont numérotées dans la base de sa structure, qui n'est pas celle-ci : un itinéraire
		// ne se reprend que dans sa propre structure, et l'écran n'en propose pas d'autre.
		$data->eSequence = \sequence\SequenceLib::getById(GET('sequence'))
			->validate('canRead')
			->validateProperty('structure', $data->eStructure);

		$data->cFlow = \sequence\FlowLib::getBySequence($data->eSequence, ($data->eSequence['cycle'] === \sequence\Sequence::PERENNIAL) ? 1 : NULL, ['plant' => ['name']]);
		$data->cAction = \work\ActionLib::getByStructure($data->eStructure, fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], index: 'fqn');

		$data->cCultivation = \series\CultivationLib::getForSequenceForm($data->eSequence, $data->eStructure, $data->season, $data->cFlow);

		\plant\ForecastLib::fillForSeries($data->cCultivation->first()['series'], $data->cCultivation);

		$data->events = \sequence\FlowLib::reorder($data->eSequence, $data->cFlow);

		throw new ViewAction($data);

	})
	// Le rappel des interventions suit les tuiles d'implantation de la frise, comme doCreate les écrira
	->post('getTasksFromSequence', function($data) {

		$data->eSequence = \sequence\SequenceLib::getById(POST('sequence'))
			->validate('canRead')
			->validateProperty('structure', $data->eStructure);

		$data->cFlow = \sequence\FlowLib::getBySequence($data->eSequence, ($data->eSequence['cycle'] === \sequence\Sequence::PERENNIAL) ? 1 : NULL, ['plant' => ['name']]);

		$eSeries = new \series\Series([
			'season' => $data->season,
			'cycle' => $data->eSequence['cycle'],
			'use' => $data->eSequence['use'],
		]);

		$fw = new FailWatch();

		$cCultivation = new Collection();

		foreach(POST('crop', 'array') as $index => $crop) {

			// Le rappel suit les productions de l'itinéraire, comme doCreate qui refuse une espèce sans la sienne
			if(is_scalar($crop) === FALSE or $crop === '') {
				\series\Series::fail('cropsCheck');
				continue;
			}

			$eCultivation = new \series\Cultivation(['series' => $eSeries, 'sequence' => $data->eSequence]);
			$eCultivation->buildIndex(['crop', 'seedling', 'actions'], $_POST, $index);

			$cCultivation->append($eCultivation);

		}

		$fw->validate();

		// Une implantation trop tôt est refusée ici comme à l'envoi du formulaire, dès que la tuile y est posée
		\series\SeriesLib::prepareFlows($eSeries, $cCultivation, $data->cFlow);

		$fw->validate();

		// prepareFlows() rend les années absolues, le rappel les compte depuis la saison
		foreach($data->cFlow as $eFlow) {
			foreach(['yearOnly', 'yearStart', 'yearStop'] as $property) {
				if($eFlow[$property] !== NULL) {
					$eFlow[$property] -= $data->season;
				}
			}
		}

		$data->events = \sequence\FlowLib::reorder($data->eSequence, $data->cFlow);

		throw new ViewAction($data);

	});

new \series\SeriesPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \series\SeriesLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->read('/ferme/{structure}/serie/{id@int}', function($data) {

		// La garde du plan d'assolement et de Séries, d'où la page s'ouvre : `Series::canRead()` seul l'ouvrirait à
		// tout membre de la structure, un vendeur sans rôle de production compris
		$data->eStructure->validate('canProduction');

		$data->season = $data->e['season'];

		\series\SeriesLib::fillSheet($data->e, $data->eStructure);

		$data->cPhoto = \gallery\PhotoLib::getBySeries($data->e);

		$data->e['sequence'] = \sequence\SequenceLib::getById($data->e['sequence']);

		throw new ViewAction($data);

	})
	// Les plans d'une culture, ouverts par sa densité sur la fiche, sous la garde de la fiche
	->read('density', function($data) {

		$data->eStructure->validate('canProduction');

		$data->eCultivation = \series\CultivationLib::getById(GET('cultivation', 'int'))->validateProperty('series', $data->e);

		$formats = \series\PlaceLib::getBedFormats($data->e, \series\PlaceLib::getByElement($data->e));
		$data->eCultivation['densityPlans'] = \series\CultivationLib::getDensityPlans($data->e, $data->eCultivation, $formats);

		throw new ViewAction($data);

	});

new \series\SeriesPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \series\SeriesLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->applyElement(function($data, \series\Series $e) {

		$e->validate('canWrite');

		$e['structure'] = $data->eStructure;

		$data->season = $e['season'];

	})
	->update(page: 'updateComment')
	->doUpdateProperties('doUpdateComment', ['comment'], fn() => throw new ReloadAction())
	->doUpdateProperties('doUpdateStatus', ['status', 'outcome'], fn() => throw new ReloadAction(), validate: ['canUpdate'])
	->quick(['name', 'areaTarget', 'lengthTarget'], action: function($data) {

		// Saisie de l'objectif dans la carte de la série armée du bac de l'Assolement : la carte se redessine sur place
		if(POST('origin') === 'place' and $data->eStructure->canProduction()) {

			$data->cCultivation = \series\CultivationLib::getBySeries($data->e);

			throw new ViewAction($data, 'series/place:doQuick');

		}

		// Saisie dans le panneau des séries du prévisionnel, la surface change aussi la ligne de chaque espèce de la série
		// et la tête de l'écran derrière le panneau, que seul qui lit le prévisionnel reçoit
		if(POST('origin') === 'forecast' and $data->eStructure->canAnalyzeProduction()) {

			$data->cPlant = \series\CultivationLib::getBySeries($data->e)->getColumnCollection('plant', 'plant');
			[$data->ccForecast, $data->month, $data->monthTotals] = \plant\ForecastLib::getRefresh($data->eStructure, $data->season);

			throw new ViewAction($data, 'plant/forecast:doQuick');

		}

		// Saisie dans le mode « Modifier » de Séries, la ligne de chaque culture de la série se redessine sur place
		if(POST('origin') === 'plan' and $data->eStructure->canProduction()) {

			$data->cCultivation = \series\CultivationLib::getForAreaRows($data->eStructure, $data->e);

			// Les barres de la ligne se redessinent sur l'axe de trente-six mois de Séries
			\series\PlaceUi::setContinuous(TRUE);

			throw new ViewAction($data, 'series/index:planQuick');

		}

		throw new ReloadLayerAction();

	})
	->read('perennialContinued', function($data) use($reloadImportPerennial) {

		$data->e->validate('acceptPerennialContinue');

		$fw = new FailWatch();

		\series\SeriesLib::updatePerennialContinued($data->e);

		$fw->validate();

		throw new ReloadAction();

	}, method: 'post')
	->read('perennialFinished', function($data) use($reloadImportPerennial) {

		$data->e->validate('acceptPerennialFinish');

		\series\SeriesLib::updatePerennialFinished($data->e);

		$reloadImportPerennial($data);

	}, method: 'post')
	->read('createSequence', function($data) {

		\work\ActionLib::getMainByStructure($data->eStructure);

		$data->cTaskMetadata = \series\TaskLib::getMetadataForSequence($data->e);
		$data->cCultivation = \series\CultivationLib::getBySeries($data->e);

		throw new ViewAction($data);

	}, validate: ['canWrite', 'acceptCreateSequence'])
	->write('doUpdateTaskPosition', function($data) {

		$data->e->validate('canWrite');

		$fw = new FailWatch();

		$week = \series\Task::POST('week', 'plannedWeek') ?? throw new NotExpectedAction('Invalid week');

		\series\TaskLib::updatePosition($data->e, $week, POST('ids', 'array', []));

		$fw->validate();

		throw new ReloadAction();

	})
	->write('doCreateSequence', function($data) {

		$cAction = \work\ActionLib::getByStructure($data->eStructure, id: POST('actions', 'array'), index: 'id');

		$fw = new FailWatch();

		$eSequence = new \sequence\Sequence();
		$eSequence->build(['name'], $_POST);

		$fw->validate();

		\sequence\SequenceLib::createFromSeries($eSequence, $data->e, $cAction);

		$fw->validate();

		throw new RedirectAction(\sequence\SequenceUi::url($eSequence).'?success=sequence\\Sequence::createdFromSeries');

	}, validate: ['canWrite', 'acceptCreateSequence'])
	->doDelete(function($data) {
		throw new RedirectAction(\structure\StructureUi::urlCultivationSeries($data->eStructure, \structure\Member::AREA, season: $data->season).'&success=series\\Series::deleted');
	});

/*
 * L'écran qui modifie la série et ses productions. Il s'ouvre à la planification comme la création
 * (Series::canPlan()), ce que le bloc au-dessus, gardé par canWrite(), ne permet pas.
 */
new \series\SeriesPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \series\SeriesLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->applyElement(function($data, \series\Series $e) {

		$e['structure'] = $data->eStructure;

	})
	->update(function($data) {

		\series\SeriesLib::fillUpdate($data->e);

		\plant\ForecastLib::fillForSeries($data->e, $data->e['cCultivation']);

		$data->add = (GET('add') === '1');

		// La production visée par le lien qui ouvre l'écran, cherchée parmi celles de la série
		$data->focus = GET('cultivation', 'int');
		$data->forecast = (GET('forecast') === '1');

		throw new ViewAction($data);

	}, validate: ['canPlan', 'acceptPlan'])
	->write('doUpdate', function($data) use($buildForecasts) {

		$fw = new FailWatch();

		$prepare = \series\SeriesLib::prepareUpdate($data->e, $_POST, harvestFromForm: TRUE);

		$fw->validate();

		[, $cCultivationUpdate, $cCultivationCreate] = $prepare;

		$cCultivation = new Collection();
		$cCultivation->mergeCollection($cCultivationUpdate);
		$cCultivation->mergeCollection($cCultivationCreate);

		$cForecast = $buildForecasts($data->e, $cCultivation);

		$fw->validate();

		\series\SeriesLib::updateWithCultivations($data->e, ...$prepare, cForecast: $cForecast);

		throw new ReloadAction();

	}, validate: ['canPlan', 'acceptPlan'])
	/*
	 * Changer l'espèce d'une production rend son bloc sur la nouvelle espèce, au même index : rien ne
	 * s'écrit avant « Enregistrer ».
	 */
	->read('changePlant', function($data) {

		$data->eCultivation = \series\CultivationLib::getById(POST('cultivation'))->validateProperty('series', $data->e);
		$data->ePlant = \plant\PlantLib::getById(POST('plant'))->validateProperty('structure', $data->eStructure);
		$data->index = POST('index', 'int');

		$fw = new FailWatch();

		\series\SeriesLib::fillChangePlant($data->e, $data->eCultivation, $data->ePlant, $_POST, $data->index, harvestFromForm: TRUE);

		\plant\ForecastLib::fillForSeries($data->e, new Collection([$data->eCultivation]));

		$data->fwInput = NULL;

		// Une saisie refusée ne retient pas l'espèce : le bloc revient sur la nouvelle, le refus sous son champ
		$fw->validate(onKo: function(FailWatch $fw) use($data) {

			$data->fwInput = $fw;

			throw new ViewAction($data);

		});

		throw new ViewAction($data);

	}, method: 'post', validate: ['canPlan', 'acceptPlan']);


new \series\SeriesPage(fn($data) => \structure\StructureLib::load($data))
	->applyCollection(function($data, Collection $c) {
		$c->validateProperty('structure', $data->eStructure);
	})
	->doUpdateCollectionProperties('doUpdateStatusCollection', ['status', 'outcome'], fn($data) => throw new ReloadAction(), validate: ['canUpdate', 'acceptOpen'])
	->doUpdateCollectionProperties('doUpdateSeasonCollection', ['season'], fn($data) => throw new ReloadAction('series', $data->c->count() === 1  ? 'Series::updatedSeason' : 'Series::updatedSeasonCollection'),
		validate: ['canUpdate', 'acceptSeason']
	);


new \structure\StructurePage()
	->remote('getCultivation', 'selling', function($data) {

		\structure\StructureLib::connectDatabase($data->e);

		$data->season = \structure\MemberLib::getDynamicSeason($data->e, GET('season', 'int'));

		\work\ActionLib::getMainByStructure($data->e);

		$data->ccCultivation = \series\CultivationLib::getForArea($data->e, $data->season);

		// Le robot du PDF n'a pas d'adhésion : les colonnes de son lecteur lui arrivent par l'adresse, refiltrées ici
		$data->columns = \structure\Member::filterSeriesColumns(get_exists('columns') ? explode(',', GET('columns')) : NULL);

		throw new ViewAction($data);

	})
	->read('downloadCultivation', function($data) {

		$season = GET('season', 'int');

		$filename = 'Plan de culture '.$season.'.pdf';
		$content = \main\PdfLib::build('/series/series:getCultivation?id='.$data->e['id'].'&season='.$season.'&columns='.implode(',', $data->e->getSeriesColumns()), $filename);

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, $filename);

	}, validate: ['canProduction'])
	->remote('getSeedling', 'selling', function($data) {

		\structure\StructureLib::connectDatabase($data->e);

		$data->season = \structure\MemberLib::getDynamicSeason($data->e, GET('season', 'int'));

		// Le nom du fournisseur s'imprime dans les critères du document
		$eSupplier = \work\SupplierLib::getById(GET('supplier'));

		if($eSupplier->notEmpty()) {
			$eSupplier->validateProperty('structure', $data->e);
		}

		$data->search = new Search([
			'supplier' => $eSupplier,
			'seedling' => \series\Cultivation::GET('seedling', 'seedling'),
			'week' => \series\CultivationLib::getSeedlingWeek(),
			'group' => \series\CultivationLib::getSeedlingGroup(),
			'noSupplier' => \series\CultivationLib::isSeedlingWithoutSupplier(),
			'plant' => \series\CultivationLib::getSeedlingText('plant'),
			'variety' => \series\CultivationLib::getSeedlingText('variety'),
		]);

		$data->sections = \series\CultivationLib::getForSeedlingBySupplier($data->e, $data->season, $data->search);

		throw new ViewAction($data);

	})
	->read('downloadSeedling', function($data) {

		\structure\StructureLib::connectDatabase($data->e);

		$season = GET('season', 'int');
		$eSupplier = \work\SupplierLib::getById(GET('supplier'));

		if($eSupplier->notEmpty()) {
			$eSupplier->validateProperty('structure', $data->e);
		}

		$seedling = \series\Cultivation::GET('seedling', 'seedling');

		$arguments = '';

		if($seedling) {
			$arguments .= '&seedling='.$seedling;
		}

		if($eSupplier->notEmpty()) {
			$arguments .= '&supplier='.$eSupplier['id'];
		}

		// La page de rendu est atteinte par une seconde requête, qui ne voit que cette
		// URL : un filtre non recopié ici disparaît du document.
		$week = \series\CultivationLib::getSeedlingWeek();

		if($week !== NULL) {
			$arguments .= '&week='.$week;
		}

		if(\series\CultivationLib::getSeedlingGroup() === 'week') {
			$arguments .= '&group=week';
		}

		if(\series\CultivationLib::isSeedlingWithoutSupplier()) {
			$arguments .= '&supplier=-1';
		}

		foreach(['plant', 'variety'] as $name) {

			$text = \series\CultivationLib::getSeedlingText($name);

			if($text !== NULL) {
				$arguments .= '&'.$name.'='.urlencode($text);
			}

		}

		$filename = \series\HeaderUi::getSeedlingPdfFilename($season);
		$content = \main\PdfLib::build(
			'/series/series:getSeedling?id='.$data->e['id'].'&season='.$season.$arguments,
			$filename,
			footer: \main\PdfUi::getPagingFooter()
		);

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, $filename);

	}, validate: ['canProduction'])
	->remote('getSoil', 'selling', function($data) {

		$eUser = \user\UserLib::getById(GET('user'));

		if($eUser->empty()) {
			throw new VoidAction();
		}

		\user\ConnectionLib::setOnline($eUser);

		\structure\StructureLib::connectDatabase($data->e);

		$data->season = \structure\MemberLib::getDynamicSeason($data->e, GET('season', 'int'));

		$data->soilView = \structure\MemberLib::getSoilView($data->e, GET('view'));

		$data->cZone = \map\ZoneLib::getByStructure($data->e, season: $data->season);

		\work\ActionLib::getMainByStructure($data->e);


		$seasonsSeries = [$data->season + 1, $data->season, $data->season - 1];

		\map\PlotLib::putFromZoneWithSeries($data->e, $data->cZone, $data->season, $seasonsSeries, withTaskWeeks: $data->e->getView('viewSoilTaskWeeks'));

		$data->ccCultivation = \series\CultivationLib::getForSelector($data->e, $data->season);

		throw new ViewAction($data);

	})
	// Les séries d'une variété de l'Approvisionnement, en lecture, sous les filtres de la page : l'espèce et la variété
	// bornées à la structure (le référentiel partagé n'a pas de structure, il se lit sous celle de la page)
	->read('seedlingSeries', function($data) {

		\structure\StructureLib::connectDatabase($data->e);

		$season = GET('season', 'int');

		if($data->e->conf(\map\Configuration::class)->checkSeason($season) === FALSE) {
			throw new NotExistsAction('Season '.$season);
		}

		$data->ePlant = \plant\PlantLib::getById(GET('plant'))->validateProperty('structure', $data->e);

		$data->eVariety = \plant\VarietyLib::getById(GET('variety'));

		if($data->eVariety->notEmpty() and $data->eVariety['structure']->notEmpty()) {
			$data->eVariety->validateProperty('structure', $data->e);
		}

		$eSupplier = \work\SupplierLib::getById(GET('supplier'));

		if($eSupplier->notEmpty()) {
			$eSupplier->validateProperty('structure', $data->e);
		}

		$search = new Search([
			'supplier' => $eSupplier,
			'seedling' => \series\Cultivation::GET('seedling', 'seedling'),
			'week' => \series\CultivationLib::getSeedlingWeek(),
		]);

		$data->line = \series\CultivationLib::getSeedlingSeriesByVariety($data->e, $season, $search, $data->ePlant, $data->eVariety, GET('undated', 'bool'));

		if($data->line === NULL) {
			throw new NotExistsAction('Variety in seedling '.$season);
		}

		$data->cActionMain = \work\ActionLib::getMainByStructure($data->e);

		throw new ViewAction($data);

	}, validate: ['canAnalyzeProduction'])
	->read('downloadSoil', function($data) {

		$season = GET('season', 'int');
		$soilView = \structure\MemberLib::getSoilView($data->e, GET('view'));

		$filename = \series\HeaderUi::getSoilPdfFilename($soilView, $season);
		$content = \main\PdfLib::build(
			'/series/series:getSoil?id='.$data->e['id'].'&season='.$season.'&view='.$soilView.'&user='.\user\ConnectionLib::getOnline()['id'],
			$filename,
			footer: \main\PdfUi::getPagingFooter()
		);

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, $filename);

	}, validate: ['canProduction']);

(new Page(function($data) {

		\structure\StructureLib::load($data);

		// La garde de Séries et de la page d'une série, d'où partent ces gestes : les formulaires qui ne demandent que
		// `canRead` s'ouvriraient sinon à tout membre, un vendeur sans rôle de production compris
		$data->eStructure->validate('canProduction');

		$data->c = \series\SeriesLib::getByIds(REQUEST('ids', 'array'), sort: ['name' => SORT_ASC])->validateProperty('structure', $data->eStructure);

		\series\Series::validateBatch($data->c, $data->eStructure);

		// La saison choisie à l'ouverture de la duplication, que la reprise d'une saison précédente pose (SeriesUi::importAnnual())
		$data->season = GET('season', '?int');

		if($data->season !== NULL) {
			$data->eStructure->conf(\map\Configuration::class)->validateSeason($data->season);
		}

	}))
	->get('duplicate', function($data) {

		$data->c->validate('canWrite', 'acceptDuplicate');
		\series\Series::validateDuplicateCollection($data->c, REQUEST('origin'));

		// La récolte ne se copie jamais (SeriesLib::getDuplicateActions()) : elle ne se propose pas
		$data->cTaskMetadata = \series\TaskLib::getMetadataForDuplicate($data->c)->find(fn($eTask) => $eTask['action']['fqn'] !== ACTION_RECOLTE);
		$data->hasPlaces = \series\PlaceLib::existsBySeries($data->c);

		$data->ccCultivation = \series\CultivationLib::getForDuplicate($data->eStructure, $data->c);
		$data->weekMonths = \series\SeriesLib::getDuplicateWeekMonths($data->eStructure, $data->c, $data->ccCultivation);
		$data->weekWindow = \series\SeriesLib::getDuplicateWindow($data->ccCultivation, $data->weekMonths);
		$data->copiesMax = \series\SeriesLib::getDuplicateCopiesMax($data->c->count());

		throw new ViewAction($data);

	})
	->post('doDuplicate', function($data) {

		$data->c->validate('canWrite', 'acceptDuplicate');
		\series\Series::validateDuplicateCollection($data->c, REQUEST('origin'));

		$cAction = \work\ActionLib::getByStructure($data->eStructure, id: POST('copyActions', 'array'));

		$season = POST('season');
		$data->eStructure->conf(\map\Configuration::class)->validateSeason($season);

		// Les copies de chaque série sont ses décalages postés : autant pour chaque série, numérotés de 0 sans trou, pour
		// qu'une copie retirée au milieu du formulaire ne revienne pas avec un décalage nul.
		$intervals = POST('taskInterval', 'array');
		$copies = NULL;

		foreach($data->c as $eSeries) {

			$intervalsSeries = $intervals[$eSeries['id']] ?? [];

			if(is_array($intervalsSeries) === FALSE) {
				throw new NotExpectedAction('Invalid copies');
			}

			$keys = array_keys($intervalsSeries);

			if($copies === NULL) {
				$copies = count($keys);
			}

			if($copies === 0 or $keys !== range(0, $copies - 1)) {
				throw new NotExpectedAction('Invalid copies');
			}

		}

		if($copies > \series\SeriesLib::getDuplicateCopiesMax($data->c->count())) {
			throw new NotExpectedAction('Invalid copies');
		}

		$copyPlaces = POST('copyPlaces', 'bool');

		$fw = new FailWatch();

			$cSeriesNew = \series\SeriesLib::duplicateCollection(
				$data->c,
				$season,
				$cAction,
				$copies,
				$_POST,
				$copyPlaces
			);

		$fw->validate();

		// Depuis le plan de culture, on y reste : il se recharge en ajax avec les
		// copies, plutôt que d'ouvrir la série créée ; la page défile jusqu'à elles
		// et le voile du socle les éclaire.
		if(POST('origin') === 'plan' and Route::getRequestedWith() === 'ajax') {

			// Même sortie que ReloadAction, plus les instructions qui montrent les copies.
			$t = new AjaxTemplate();
			$t->ajaxReload();
			$t->js()->success('series', ($cSeriesNew->count() === 1) ? 'Series::duplicated' : 'Series::duplicatedCollection');
			$t->js()->highlight(array_map(fn($id) => '.series-item-planning[data-series="'.$id.'"]', $cSeriesNew->getIds()));
			$t->js()->eval('Series.scrollTo('.json_encode($cSeriesNew->getIds()).')');

			throw new JsonAction($t->pushInstructions()->getOutput());

		}

		if($cSeriesNew->count() === 1) {
			throw new RedirectAction(\series\SeriesUi::url($cSeriesNew->first()).'?success=series\\Series::duplicated');
		} else {
			throw new RedirectAction(\structure\StructureUi::urlCultivationSeries($data->eStructure, \structure\Member::AREA, season: $season).'&success=series\\Series::duplicatedCollection');
		}

	})
	->get('updateSeasonCollection', function($data) {

		$data->c->validate('canRead', 'acceptSeason');

		throw new ViewAction($data);

	})
	->get('closeCollection', function($data) {

		$data->c->validate('canRead', 'acceptClose');

		\work\ActionLib::getMainByStructure($data->eStructure);

		$cCultivation = \series\CultivationLib::getBySeries($data->c);

		foreach($data->c as $eSeries) {
			$eSeries['cCultivation'] = $cCultivation->find(fn($eCultivation) => $eCultivation['series']->is($eSeries));
		}

		throw new ViewAction($data);

	})
	->post('doCloseCollection', function($data) {

		$data->c->validate('canUpdate', 'acceptClose');

		$fw = new FailWatch();

		foreach($data->c as $eSeries) {
			$eSeries['status'] = \series\Series::CLOSED;
			$eSeries->buildIndex(['outcome', 'comment'], $_POST, $eSeries['id']);
		}

		$fw->validate();

		\series\SeriesLib::closeCollection($data->c);

		// Une série close dit ce que ses variétés ont donné : le panneau passe à leur évaluation quand il en reste à
		// évaluer, sous la garde de Variétés préférées, où la note se donne d'habitude
		if($data->eStructure->assertIntelligenceVegetable()) {

			$data->cPlant = \plant\VarietyRatingLib::getToRateBySeries($data->eStructure, $data->c);

			if($data->cPlant->notEmpty()) {
				throw new ViewAction($data);
			}

		}

		throw new ReloadAction('series', 'Series::closedCollection');

	})
	->get('numberCollection', function($data) {

		$data->c->validate('canRead');

		$data->numbering = \series\SeriesLib::getNumbering($data->c);

		throw new ViewAction($data);

	})
	->post('doNumberCollection', function($data) {

		$data->c->validate('canUpdate');

		$fw = new FailWatch();

		foreach($data->c as $eSeries) {
			$eSeries->buildIndex(['name'], $_POST, $eSeries['id']);
		}

		$fw->validate();

		\series\SeriesLib::updateNameCollection($data->c);

		throw new ReloadAction('series', 'Series::numberedCollection');

	})
	->post('doIncrementPlannedCollection', function($data) {

		$data->c->validate('canUpdate');

		$fw = new FailWatch();

		\series\TaskLib::incrementPlannedBySeriesCollection($data->c, POST('increment', 'int'));
		\series\CultivationLib::incrementHarvestPeriodExpectedBySeriesCollection($data->c, POST('increment', 'int'));

		$fw->validate();

		throw new ReloadAction();

	})
	->post('doDeleteCollection', function($data) {

		$data->c->validate('canDelete');

		\series\SeriesLib::deleteCollection($data->c);

		throw new ReloadAction('series', 'Series::deletedCollection');

	});

/*
 * Le dessin de la planche à droite des mesures d'une production, dans le formulaire d'une série, relu à chaque saisie
 * (SeriesWrite.updatePlan()). N'écrit rien et ne lit rien de la structure. La saisie se construit comme celle du
 * calculateur des densités, qui accepte et refuse ce que la série et sa culture accepteraient.
 */
new Page(function($data) {

		\user\ConnectionLib::checkLogged();

		$data->eStructure = \structure\StructureLib::getById(GET('structure'))->validate('canProduction');

	})
	->get('densityPlan', function($data) {

		$fw = new FailWatch();

		[$eSeries, $eCultivation] = \toolbox\DensityLib::build($_GET);

		// Une saisie refusée n'a pas de dessin, et son refus se dit à l'envoi du formulaire, sous son champ : la réponse
		// d'ici ne connaît pas l'index de la production, et l'erreur tomberait dans le bandeau pendant la frappe
		$fw->validate(onKo: function() use($data) {
			$data->plan = [];
			throw new ViewAction($data);
		});

		$data->plan = \toolbox\DensityLib::getPlan($eSeries, $eCultivation);

		throw new ViewAction($data);

	});
?>
