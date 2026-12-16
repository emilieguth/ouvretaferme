<?php
new \work\SupplierPage(fn($data) => \structure\StructureLib::load($data))
	->getCreateElement(function($data) {

		return new \work\Supplier([
			'structure' => $data->eStructure,
		]);

	})
	->create()
	->doCreate(fn($data) => throw new ViewAction($data));

new \work\SupplierPage(fn($data) => \structure\StructureLib::load($data))
	->applyElement(function($data, \work\Supplier $e) {

		$e->validate('canWrite');

		$e['structure'] = $data->eStructure;

		$data->eStructure->validate('active');

	})
	->quick(['name'])
	->update()
	->doUpdate(fn($data) => throw new ViewAction($data))
	->doDelete(fn($data) => throw new ViewAction($data));

new Page(fn($data) => \structure\StructureLib::load($data))
	->post('query', function($data) {

		$eStructure = $data->eStructure->validate('canWrite');

		$data->cSupplier = \work\SupplierLib::getFromQuery(POST('query'), $eStructure);
		$data->hasNew = (post_exists('new') and $eStructure->canManage());

		throw new \ViewAction($data);

	})
	->get('manage', function($data) {

		$data->eStructure->validate('canManage');

		$data->cSupplier = \work\SupplierLib::getByStructure($data->eStructure);


		throw new \ViewAction($data);

	});
?>
