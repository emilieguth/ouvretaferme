<?php
new \work\CategoryPage(fn($data) => \structure\StructureLib::load($data))
	->getCreateElement(function($data) {

		return new \work\Category([
			'structure' => $data->eStructure,
		]);

	})
	->create()
	->doCreate(fn($data) => throw new ViewAction($data));

new \work\CategoryPage(fn($data) => \structure\StructureLib::load($data))
	->update()
	->doUpdate(fn($data) => throw new ViewAction($data))
	->write('doIncrementPosition', function($data) {

		$increment = POST('increment', 'int');
		\work\CategoryLib::incrementPosition($data->e, $increment);

		throw new ReloadAction();

	})
	->doDelete(fn($data) => throw new ViewAction($data));

new Page(fn($data) => \structure\StructureLib::load($data))
	->get('manage', function($data) {

		$data->eStructure->validate('canManage');
		$data->cCategory = \work\CategoryLib::getByStructure($data->eStructure);

		throw new ViewAction($data);

	});
?>
