<?php
new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('index', function($data) {

		\user\ConnectionLib::checkLogged();

		// canRead() juge l'espèce sur sa propre structure, pas sur celle de la page
		$data->ePlant = \plant\PlantLib::getById(GET('plant'))
			->validate('canRead')
			->validateProperty('structure', $data->e);
		$data->cSize = \plant\SizeLib::getByStructureAndPlant($data->e, $data->ePlant);

		throw new \ViewAction($data);

	});

new \plant\SizePage(function($data) {

		\structure\StructureLib::load($data)->validate('canManage');

	})
	->getCreateElement(function($data) {
		return new \plant\Size([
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

new \plant\SizePage(fn($data) => \structure\StructureLib::load($data))
	->applyElement(function($data, \plant\Size $e) {

		$e->validate('canWrite');

		$data->ePlant = \plant\PlantLib::getById($e['plant']);

		$e['structure'] = $data->eStructure;

		$data->eStructure->validate('active');

	})
	->update()
	->doUpdate(function($data) {
		throw new ViewAction($data);

	})
	->doDelete(function($data) {
		throw new ViewAction($data);

	});
?>
