<?php
new \selling\GridPage()
	->getCreateElement(function($data) {

		$data->eStructure = \structure\StructureLib::getById(INPUT('structure'))->validate();

		// Le droit se juge sur la grille, après : seul qui peut lire la structure la migre, comme `connectByIds()`
		\structure\StructureLib::connectDatabase($data->eStructure, migrate: $data->eStructure->canRead());

		return new \selling\Grid([
			'structure' => $data->eStructure,
			'priceSteps' => []
		]);

	})
	->create(function($data) {

		$data->e['product'] = get_exists('product') ?
			\product\ProductLib::getById(GET('product'))->validateProperty('structure', $data->eStructure)->validate('isManipulable') :
			new \product\Product();

		$data->e['group'] = new \selling\CustomerGroup();
		$data->e['customer'] = new \selling\Customer();

		if(get_exists('customer')) {
			$data->e['customer'] = \selling\CustomerLib::getById(GET('customer'))->validateProperty('structure', $data->eStructure);
			$data->e['type'] = $data->e['customer']['type'];
		} else if(get_exists('group')) {
			$data->e['group'] = \selling\CustomerGroupLib::getById(GET('group'))->validateProperty('structure', $data->eStructure);
			$data->e['type'] = $data->e['group']['type'];
		}

		if(
			$data->e['group']->empty() and
			$data->e['customer']->empty()
		) {

			$data->e['cCustomerGroup'] = \selling\CustomerGroupLib::getByStructure($data->eStructure);

		}

		throw new ViewAction($data);

	})
	->doCreate(fn() => throw new ReloadAction());

new \selling\GridPage(fn($data) => \structure\StructureLib::connectByIds(\selling\Grid::model(), [INPUT('id')]))
	->applyElement(function($data, \selling\Grid $e) {

		\product\Product::model()
			->select([
				// La structure entière : la conversion d'un prix saisi toutes taxes comprises y lit le pays
				// qui numérote les taux de TVA
				'structure' => \structure\StructureElement::getSelection(),
				'status'
			])
			->get($e['product']);

		$e['product']->validate('canWrite');

		if($e['priceInitial'] !== NULL) {
			$e['priceDiscount'] = $e['price'];
		}
	})
	->quick(['price' => ['priceInput', 'price', 'priceDiscount']]);

new \selling\GridPage(fn($data) => \structure\StructureLib::connectByIds(\selling\Grid::model(), [INPUT('id')]))
	->update(function($data) {

		$data->eStructure = \structure\StructureLib::getById($data->e['structure']);

		$data->e['cCategory'] = \work\CategoryLib::getByStructure($data->eStructure);

		throw new ViewAction($data);

	})
	->doUpdate(fn($data) => throw new ViewAction($data))
	->doDelete(fn() => throw new ReloadAction());

new \product\ProductPage(fn($data) => \structure\StructureLib::connectByIds(\product\Product::model(), [INPUT('id')]))
	->write('doDeleteByProduct', function($data) {

		\selling\GridLib::deleteByProduct($data->e);

		throw new ReloadLayerAction();

	});

new \selling\CustomerPage(fn($data) => \structure\StructureLib::connectByIds(\selling\Customer::model(), [INPUT('id')]))
	->write('doDeleteByCustomer', function($data) {

		\selling\GridLib::deleteByCustomer($data->e);

		throw new ReloadLayerAction();

	});

new \selling\CustomerGroupPage(fn($data) => \structure\StructureLib::connectByIds(\selling\CustomerGroup::model(), [INPUT('id')]))
	->write('doDeleteByGroup', function($data) {

		\selling\GridLib::deleteByGroup($data->e);

		throw new ReloadLayerAction();

	});
?>
