<?php
new \sequence\SequencePage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \sequence\SequenceLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->read('/ferme/{structure}/itineraire/{id@int}', function($data) {

		$data->e->validate('canRead');

		$data->eStructure->validate('active');

		$data->cFlow = \sequence\FlowLib::getBySequence($data->e);

		if($data->cFlow->count() === 2) {
			$data->tip = \structure\TipLib::pickOne($data->eUserOnline, 'sequence-weeks');
		}

		$data->cPhoto = \gallery\PhotoLib::getBySequence($data->e);

		$data->ccSeries = \series\SeriesLib::getBySequence($data->e);

		$data->events = \sequence\FlowLib::reorder($data->e, $data->cFlow);

		$data->cActionMain = \work\ActionLib::getMainByStructure($data->eStructure);

		\sequence\CropLib::fillFlows($data->e, $data->cFlow, $data->cActionMain);

		\sequence\SequenceLib::fillPublication($data->e, $data->eUserOnline);

		// Une note arrive sur l'itinéraire par l'espèce d'une de ses cultures ou par l'action d'une de ses
		// interventions : un itinéraire n'a pas de planche.
		$data->cNoteLinked = \note\NoteLib::getByTargets($data->eStructure, [
			\plant\NoteTargetLib::getType() => array_values(array_unique($data->e['cCrop']->getColumnCollection('plant')->getIds())),
			\work\NoteTargetLib::getType() => array_values(array_unique($data->cFlow->getColumnCollection('action')->getIds()))
		]);

		throw new ViewAction($data, path: ':display');

	});

new \sequence\SequencePage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->getCreateElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate('acceptCultivation');

		\structure\StructureLib::connectDatabase($data->eStructure, migrate: $data->eStructure->canRead());

		return new \sequence\Sequence([
			'structure' => $data->eStructure,
		]);

	})
	/*
	 * Créer un itinéraire, comme Ajouter une série : « Nouvel itinéraire » ouvre la recherche d'une espèce, puis l'espèce
	 * choisie le panneau d'une production neuve, sur la frise de la saison de référence (Flow::getReferenceSeason()).
	 */
	->create(function($data) {

		if(GET('plant', '?int') === NULL) {
			throw new ViewAction($data, path: ':createFrom');
		}

		$data->ePlant = \plant\PlantLib::getById(GET('plant'))->validateProperty('structure', $data->eStructure);

		$data->e->add([
			'name' => $data->ePlant['name'],
			'cycle' => $data->ePlant['cycle'],
			'perennialLifetime' => NULL,
			'mode' => \sequence\Sequence::OPEN_FIELD,
			'use' => \sequence\Sequence::BED,
			'bedWidth' => $data->eStructure->conf(\map\Configuration::class)['defaultBedWidth'],
			'alleyWidth' => $data->eStructure->conf(\map\Configuration::class)['defaultAlleyWidth'],
		]);

		$data->season = \sequence\Flow::getReferenceSeason();
		$data->cAction = \work\ActionLib::getByStructure($data->eStructure, fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], index: 'fqn');

		$data->eCultivation = \series\CultivationLib::getNewForSequence($data->e, $data->eStructure, $data->season, $data->ePlant, $data->e['use']);

		throw new ViewAction($data);

	})
	// « Ajouter une production » dans Créer l'itinéraire, comme sequence:addPlant dans Modifier l'itinéraire : rien ne s'écrit
	->create(function($data) {

		$data->ePlant = \plant\PlantLib::getById(GET('plant'))->validateProperty('structure', $data->eStructure);
		$data->season = \sequence\Flow::getReferenceSeason();
		$data->cAction = \work\ActionLib::getByStructure($data->eStructure, fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], index: 'fqn');

		$data->e->add([
			'cycle' => \sequence\Sequence::GET('cycle', 'cycle', \sequence\Sequence::ANNUAL),
			'perennialLifetime' => NULL,
			'mode' => \sequence\Sequence::OPEN_FIELD,
			'use' => \sequence\Sequence::GET('use', 'use', \sequence\Sequence::BED),
			'bedWidth' => NULL,
			'alleyWidth' => NULL,
		]);

		$data->eCultivation = \series\CultivationLib::getNewForSequence($data->e, $data->eStructure, $data->season, $data->ePlant, $data->e['use']);

		$data->nextIndex = GET('index', 'int', 0) + 1;

		throw new ViewAction($data);

	}, page: 'createAddPlant')
	->doCreate(function($data) {
		throw new RedirectAction(\sequence\SequenceUi::url($data->e).'?success=sequence\\Sequence::created');
	});

new \sequence\SequencePage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \sequence\SequenceLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->applyElement(function($data, \sequence\Sequence $e) {
		$e->validate('canWrite');
	})
	->update(page: 'updateComment')
	->doUpdateProperties('doUpdateComment', ['comment'], fn() => throw new ReloadAction())
	->quick(['name', 'bedWidth', 'mode'])
	/*
	 * Modifier l'itinéraire, en un panneau comme Modifier la série : l'itinéraire et ses productions, chacune sur une
	 * production de série virtuelle dont la frise se lit sur une saison de référence (Flow::getReferenceSeason()).
	 */
	->update(function($data) {

		$data->add = (GET('add') === '1');

		// La production visée par le lien qui ouvre l'écran, cherchée parmi celles de l'itinéraire
		$data->focus = GET('crop', 'int');

		$data->season = \sequence\Flow::getReferenceSeason();
		$data->cAction = \work\ActionLib::getByStructure($data->eStructure, fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], index: 'fqn');

		$cFlow = \sequence\FlowLib::getBySequence($data->e, ($data->e['cycle'] === \sequence\Sequence::PERENNIAL) ? 1 : NULL, ['plant' => ['name']]);

		$data->cCultivation = \series\CultivationLib::getForSequenceForm($data->e, $data->eStructure, $data->season, $cFlow, itinerary: TRUE);

		throw new ViewAction($data);

	})
	->write('doUpdate', function($data) {

		$fw = new FailWatch();

		$prepare = \sequence\SequenceLib::prepareUpdate($data->e, $_POST);

		$fw->validate();

		\sequence\SequenceLib::updateWithCrops($data->e, ...$prepare);

		throw new ReloadAction('sequence', 'Sequence::updated');

	})
	/*
	 * Ajouter une production, ou changer l'espèce d'une production, rend son bloc au même index : rien ne s'écrit
	 * avant « Enregistrer ». Deux lectures, servies en GET, le formulaire dans l'adresse (Series.queryPlant()).
	 */
	->read('addPlant', function($data) {

		$data->ePlant = \plant\PlantLib::getById(GET('plant'))->validateProperty('structure', $data->eStructure);
		$data->season = \sequence\Flow::getReferenceSeason();
		$data->cAction = \work\ActionLib::getByStructure($data->eStructure, fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], index: 'fqn');

		$data->eCultivation = \series\CultivationLib::getNewForSequence($data->e, $data->eStructure, $data->season, $data->ePlant, \sequence\Sequence::GET('use', 'use', $data->e['use']));

		$data->nextIndex = GET('index', 'int', 0) + 1;

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->read('changePlant', function($data) {

		$eCrop = \sequence\CropLib::getById(GET('crop'))->validateProperty('sequence', $data->e);

		$data->ePlant = \plant\PlantLib::getById(GET('plant'))->validateProperty('structure', $data->eStructure);
		$data->index = GET('index', 'int');
		$data->season = \sequence\Flow::getReferenceSeason();
		$data->cAction = \work\ActionLib::getByStructure($data->eStructure, fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], index: 'fqn');

		$cFlow = \sequence\FlowLib::getBySequence($data->e, ($data->e['cycle'] === \sequence\Sequence::PERENNIAL) ? 1 : NULL, ['plant' => ['name']]);

		$data->eCultivation = \series\CultivationLib::getForSequenceForm($data->e, $data->eStructure, $data->season, $cFlow, itinerary: TRUE)[$eCrop['id']];

		\series\CultivationLib::changeSequencePlant($data->eCultivation, $data->ePlant, $_GET, $data->index);

		// Le bloc se rend dans l'utilisation du sol que le formulaire montre, même pas encore enregistrée
		$data->eCultivation['series']['use'] = \sequence\Sequence::GET('use', 'use', $data->e['use']);

		throw new ViewAction($data);

	}, validate: ['canWrite'])
	->doUpdateProperties('doUpdateStatus', ['status'], fn() => throw new ReloadAction('sequence', 'Sequence::updated'))
	// Décaler un itinéraire entier, comme on décale une série entière depuis le
	// plan : toutes ses interventions bougent du même nombre de semaines.
	->write('doIncrementWeek', function($data) {

		$fw = new FailWatch();

		$increment = POST('increment', 'int');

		if(abs($increment) > \sequence\SequenceSetting::SHIFT_MAX) {
			\Fail::log('Flow::increment.check');
		} else {

			// incrementWeek() a besoin du cycle pour savoir si une semaine peut
			// déborder sur l'année suivante.
			$cFlow = \sequence\FlowLib::getBySequence($data->e, properties: ['sequence' => ['cycle']]);

			\sequence\FlowLib::incrementWeekCollection($cFlow, $increment);

		}

		$fw->validate();

		throw new ReloadAction();

	})
	/*
	 * Dupliquer l'itinéraire, comme Dupliquer une série sans saison ni assolement : chaque copie sur la frise de la saison
	 * de référence (Flow::getReferenceSeason()), décalée de ses semaines. Rien ne s'écrit.
	 */
	->read('duplicate', function($data) {

		$data->season = \sequence\Flow::getReferenceSeason();

		// Toutes les saisons d'une pérenne pour le Contenu, la première seule sur la frise, comme FlowLib::getBySequence()
		// la lit avec une saison
		$cFlowAll = \sequence\FlowLib::getBySequence($data->e, properties: ['plant' => ['name']]);
		$cFlow = ($data->e['cycle'] === \sequence\Sequence::PERENNIAL) ?
			$cFlowAll->find(fn($eFlow) => $eFlow['seasonOnly'] === 1 or ($eFlow['seasonStart'] !== NULL and $eFlow['seasonStart'] <= 1 and ($eFlow['seasonStop'] === NULL or $eFlow['seasonStop'] >= 1))) :
			$cFlowAll;

		$data->cCultivation = \series\CultivationLib::getForSequenceDuplicate($data->e, $data->eStructure, $data->season, $cFlow);

		$ccCultivation = new \Collection([$data->cCultivation])->setDepth(2);

		$data->weekMonths = \series\SeriesLib::getDuplicateWeekMonthsOn($data->season, $ccCultivation, ['min' => -\sequence\SequenceSetting::SHIFT_MAX, 'max' => \sequence\SequenceSetting::SHIFT_MAX]);
		$data->weekWindow = \series\SeriesLib::getDuplicateWindow($ccCultivation, $data->weekMonths);

		// Le Contenu propose chaque action des interventions de l'itinéraire
		$data->cAction = new \Collection();

		foreach($cFlowAll as $eFlow) {
			$data->cAction[$eFlow['action']['id']] = $eFlow['action'];
		}

		throw new ViewAction($data);

	})
	->write('doDuplicate', function($data) {

		$cSequenceNew = \sequence\SequenceLib::duplicate($data->e, POST('copyActions', 'int[]'), ['name' => POST('name', 'array'), 'shift' => POST('shift', 'array')]);

		if($cSequenceNew->count() === 1) {
			throw new RedirectAction(\sequence\SequenceUi::url($cSequenceNew->first()).'?success=sequence\\Sequence::duplicated');
		} else {
			throw new RedirectAction(\structure\StructureUi::urlCultivationSequences($data->eStructure).'?success=sequence\\Sequence::duplicatedCollection');
		}

	})
	->doDelete(fn($data) => throw new RedirectAction(\structure\StructureUi::urlCultivationSequences($data->e['structure']).'?success=sequence\\Sequence::deleted'));

new Page()
	->post('query', function($data) {

		$data->eStructure = \structure\StructureLib::getById(POST('structure'))->validate('canManage');

		\structure\StructureLib::connectDatabase($data->eStructure);

		$search = new Search([
			'sequences' => POST('ids', 'array')
		]);

		$data->cActionMain = \work\ActionLib::getMainByStructure($data->eStructure);
		$data->cSequence = \sequence\CropLib::getFromQuery($data->eStructure, $data->cActionMain, POST('query'), $search);

		throw new \ViewAction($data);

	});
?>
