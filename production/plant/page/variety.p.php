<?php
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('index', function($data) {

		\user\ConnectionLib::checkLogged();

		// canRead() juge l'espèce sur sa propre structure, pas sur celle de la page
		$data->ePlant = \plant\PlantLib::getById(GET('plant'))
			->validate('canRead')
			->validateProperty('structure', $data->e);
		$data->cVariety = \plant\VarietyLib::getByStructureAndPlant($data->e, $data->ePlant);

		throw new \ViewAction($data);

	});

new Page(fn($data) => \structure\StructureLib::load($data))
	->post('query', function($data) {

		$data->eStructure->validate('canWrite');

		$ePlant = \plant\PlantLib::getById(POST('plant'))
			->validate('canRead')
			->validateProperty('structure', $data->eStructure);

		$search = trim(POST('query'));

		$data->search = $search;
		$data->cVariety = \plant\VarietyLib::query($data->eStructure, $ePlant, $search);

		$data->cVarietyReference = \reference\PlantVarietyNameLib::query($ePlant, $search, \plant\PlantSetting::VARIETY_QUERY)
			->find(fn($eVariety) => $data->cVariety->find(fn($e) => $e['fqn'] === $eVariety['fqn'])->empty());

		throw new \ViewAction($data);

	});

new \plant\VarietyPage(function($data) {

		\structure\StructureLib::load($data)->validate('canManage');

	})
	->getCreateElement(function($data) {
		return new \plant\Variety([
			'structure' => $data->eStructure
		]);
	})
	->create(function($data) {

		$data->e['plant'] = \plant\PlantLib::getById(GET('plant'))
			->validate('canRead')
			->validateProperty('structure', $data->eStructure);

		throw new ViewAction($data);

	})
	->doCreate(function($data) {
		throw new \ViewAction($data);

	});

new \plant\VarietyPage(fn($data) => \structure\StructureLib::load($data))
	->applyElement(function($data, \plant\Variety $e) {

		$e->validate('canWrite');

		$data->ePlant = \plant\PlantLib::getById($e['plant']);

		$e['structure'] = $data->eStructure;

		$data->eStructure->validate('active');

	})
	->quick(['supplierSeed', 'supplierPlant', 'weightSeed1000', 'numberPlantKilogram', 'stock' => ['unit', 'stock']])
	->update()
	->doUpdate(function($data) {
		throw new ViewAction($data);

	})
	->doDelete(function($data) {
		throw new ViewAction($data);

	});
?>
