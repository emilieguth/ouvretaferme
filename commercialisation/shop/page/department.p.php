<?php
new \shop\DepartmentPage(function($data) {

		\user\ConnectionLib::checkLogged();

		\structure\StructureLib::connectByIds(\shop\Shop::model(), [INPUT('shop')]);

	})
	->getCreateElement(function($data) {

		$data->eShop = \shop\ShopLib::getById(INPUT('shop'))->validate('canWrite', 'acceptWrite');

		return new \shop\Department([
			'shop' => $data->eShop,
		]);

	})
	->create()
	->doCreate(fn($data) => throw new ReloadAction('shop', 'Department::created'));

// Un rayon ne porte pas de structure : la page ouvre celle de sa boutique
new \shop\DepartmentPage(fn($data) => \structure\StructureLib::connectByIds(\shop\Shop::model(), [\shop\DepartmentLib::getShopId(INPUT('id', '?int'))]))
	->update()
	->quick(['name'])
	->doUpdate(fn($data) => throw new ReloadAction('shop', 'Department::updated'))
	->write('doIncrementPosition', function($data) {

		$increment = POST('increment', 'int');
		\shop\DepartmentLib::incrementPosition($data->e, $increment);

		throw new ReloadAction();

	})
	->doDelete(fn($data) => throw new ViewAction($data));
?>
