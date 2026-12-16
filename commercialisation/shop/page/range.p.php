<?php
new \shop\RangePage(function($data) {

		\user\ConnectionLib::checkLogged();

	})
	->getCreateElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate('canManage');

		\structure\StructureLib::connectDatabase($data->eStructure);

		$data->eShop = \shop\ShopLib::getById(INPUT('shop'));

		return new \shop\Range([
			'shop' => $data->eShop,
			'structure' => $data->eStructure,
			'cCatalog' => \catalog\CatalogLib::getForRange($data->eStructure, $data->eShop),
			'cDateAvailable' => \shop\DateLib::getFutureByShop($data->eShop)
		]);

	})
	->create()
	->doCreate(fn($data) => throw new RedirectAction(\shop\ShopUi::adminUrl($data->e['structure'], $data->e['shop']).'?tab=members&success=Shop:Range::created'));

// La gamme s'écrit sous la structure du producteur qui la porte
new \shop\RangePage(fn($data) => \structure\StructureLib::connectByIds(\shop\Range::model(), [INPUT('id')]))
	->getElement(function($data) {

		$data->eStructure = \structure\Structure::getConnected();

		return \shop\RangeLib::getById(INPUT('id'))->validateProperty('structure', $data->eStructure);

	})
	->doUpdateProperties('doUpdateStatus', ['status'], fn() => throw new ReloadAction())
	->doUpdateProperties('doUpdateDepartment', ['department'], fn() => throw new ReloadAction())
	->read('dissociate', fn($data) => throw new ViewAction($data))
	->write('doDissociate', function($data) {

		if(POST('date') === '') {
			throw new \FailAction('shop\Range::missingDate');
		}

		\shop\RangeLib::dissociate($data->e, POST('date', 'bool'));

		throw new ReloadAction('shop', 'Range::deleted');

	});
?>
