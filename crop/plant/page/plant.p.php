<?php
// La recherche de la liste, lue à l'identique par la page (GET) et par sa route de suggestions (POST), qui en reçoit
// les critères et l'onglet dans son corps.
$getSearch = function(\stdClass $data): \Search {

	$ePlant = \plant\PlantLib::getById(INPUT('plantId'));

	// Le nom de l'espèce est rendu dans la recherche
	if($ePlant->notEmpty()) {
		$ePlant->validateProperty('structure', $data->e);
	}

	return new Search([
		'cPlantFamily' => \reference\PlantFamilyLib::getList(),
		'id' => $ePlant->notEmpty() ? $ePlant : NULL,
		'family' => INPUT('family', 'reference\PlantFamily'),
		'status' => INPUT('status', [\plant\Plant::ACTIVE, \plant\Plant::INACTIVE], \plant\Plant::ACTIVE),
	]);

};

new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read(['/ferme/{id}/especes', '/ferme/{id}/especes/{status}'], function($data) use($getSearch) {

		$data->plants = \plant\PlantLib::countByStructure($data->e);

		if(
			get_exists('status') and
			$data->plants[\plant\Plant::INACTIVE] === 0
		) {
			throw new RedirectAction(\plant\PlantUi::urlManage($data->e));
		}

		$data->search = $getSearch($data);

		$data->cPlant = \plant\PlantLib::getByStructure($data->e, selectMetadata: TRUE, search: $data->search);

		if(
			$data->search->get('id') and
			$data->cPlant->notEmpty()
		) {
			$data->search->set('id', $data->cPlant->first());
		}

		foreach($data->cPlant as $ePlant) {
			$ePlant['eNoteCreate'] = \note\NoteLib::getNewByTargets($data->e, [
				\plant\NoteTargetLib::getType() => [$ePlant['id']]
			]);
		}

		// Pour le template Structure
		$data->eStructure = $data->e;

		throw new ViewAction($data, ':plant');

	}, validate: ['canWrite'])
	// Le droit de la page, et non le `canRead` par défaut de `read()`.
	->read('query', function($data) use($getSearch) {

		$data->search = $getSearch($data);
		$data->query = POST('query');

		$data->searchPlant = fn(string $query) => \plant\PlantLib::getFromQuery($query, $data->e, properties: ['id', 'name'])->makeArray(function(\plant\Plant $ePlant, &$key) {
			$key = $ePlant['id'];
			return $ePlant['name'];
		});

		throw new ViewAction($data);

	}, method: 'post', validate: ['canWrite']);

new \plant\PlantPage(fn($data) => \structure\StructureLib::load($data))
	->read('/ferme/{structure}/espece/{id@int}', function($data) {

		$data->cActionMain = \work\ActionLib::getMainByStructure($data->eStructure);

		$data->search = new Search([
			'plant' => $data->e,
			'status' => \sequence\Sequence::ACTIVE
		]);

		$data->ccCrop = \sequence\CropLib::getByStructure($data->eStructure, $data->cActionMain, TRUE, search: $data->search);

		\plant\PlantLib::loadDisplay($data->eStructure, $data->e);

		$data->cNoteLinked = \note\NoteLib::getByTargets($data->eStructure, [
			\plant\NoteTargetLib::getType() => [$data->e['id']]
		]);

		throw new ViewAction($data);

	})
	->read('analyzeTime', function($data) {

		$data->eStructure->validate('canAnalyzeProduction');

		$data->year = GET('year', 'int', \Clock::year());

		$data->cPlantTimesheet = \series\AnalyzeLib::getPlantTimesheet($data->e, $data->year);
		[$data->cTimesheetByAction, $data->cTimesheetByUser] = \series\AnalyzeLib::getActionTimesheetByPlant($data->e, $data->year);

		$cCultivationYear = \series\AnalyzeLib::getPlantCultivations($data->e, $data->year);
		$cCultivationYearBefore = \series\AnalyzeLib::getPlantCultivations($data->e, $data->year - 1);

		$data->cPlantMonth = \series\AnalyzeLib::getPlantMonths($data->e, $cCultivationYear, $data->year);
		$data->cPlantMonthBefore = \series\AnalyzeLib::getPlantMonths($data->e, $cCultivationYearBefore, $data->year - 1);

		$data->cPlantWeek = \series\AnalyzeLib::getPlantWeeks($data->e, $cCultivationYear, $data->year);
		$data->cPlantWeekBefore = \series\AnalyzeLib::getPlantWeeks($data->e, $cCultivationYearBefore, $data->year - 1);

		throw new ViewAction($data);

	}, validate: []);

new \plant\PlantPage(fn($data) => \structure\StructureLib::load($data))
	->getCreateElement(function($data) {

		return new \plant\Plant([
			'structure' => $data->eStructure,
		]);

	})
	->create(function($data) {

		$data->cPlantFamily = \reference\PlantFamilyLib::getList();

		throw new \ViewAction($data);

	})
	->doCreate(fn($data) => throw new ViewAction($data));

new \plant\PlantPage(fn($data) => \structure\StructureLib::load($data))
	->applyElement(function($data, \plant\Plant $e) {

		$e->validate('canWrite');

		$e['structure'] = $data->eStructure;

		$data->eStructure->validate('active');

		$e['cPlantFamily'] = \reference\PlantFamilyLib::getList();

	})
	->doUpdateProperties('doUpdateStatus', ['status'], function($data) {
		throw new ViewAction($data);
	})
	->update(function($data) {

		$data->e['storageDefault'] = \plant\PlantLib::getStorageDefault($data->e);

		// Une durée proposée par l'adresse (« Conserver plus » des paniers) remplit le champ sans rien
		// enregistrer : la fiche garde la durée en place pour la dire à côté, et seul « Enregistrer » l'écrit.
		$storage = GET('storage', '?int');

		$data->e['storageSaved'] = $data->e['storage'];
		$data->e['storageProposed'] = ($storage !== NULL and \plant\Plant::model()->check('storage', $storage));

		if($data->e['storageProposed']) {
			$data->e['storage'] = $storage;
		}

		$data->e['acceptCriteria'] = \plant\PlantLib::acceptCriteria($data->e);

		if($data->e['acceptCriteria']) {
			$data->e['cPlantCriterionByType'] = \reference\PlantCriterionLib::getAllByType();
		}

		throw new ViewAction($data);

	})
	->doUpdate(function($data) {

		if(POST('origin') === 'composition') {
			throw new ReloadAction();
		}

		throw new ViewAction($data);

	})
	->doDelete(fn($data) => throw new ViewAction($data));
?>
