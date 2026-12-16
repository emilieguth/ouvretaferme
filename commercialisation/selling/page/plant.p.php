<?php
new \plant\PlantPage(fn($data) => \structure\StructureLib::load($data))
	->read('analyze', function($data) {

		// Pas de validate: sur l'espèce, Plant::canRead() exigeant d'écrire dans la structure, ce que le
		// rôle d'analyse commerciale ne donne pas
		$data->eStructure->validate('canAnalyzeCommercialisation');

		$data->search = \selling\AnalyzeLib::getSearch($data->e['structure']);

		$data->year = GET('year', 'int', \Clock::year());

		$data->cProduct = \product\ProductLib::getByPlant($data->e, index: 'id');

		$data->switchComposition = (
			$data->cProduct->contains(fn($eProduct) => $eProduct->isComposed()) or
			\selling\ItemLib::containsProductsIngredient($data->cProduct)
		);

		$cItem = \selling\AnalyzeLib::getPlants($data->eStructure, $data->year, search: new Search([
			'plant' => $data->e
		]));

		if($cItem->notEmpty()) {
			$data->e['cItem'] = $cItem[$data->e['id']]['cItem'];
		}

		$data->cItemTurnover = \selling\AnalyzeLib::getProductsTurnover($data->eStructure, $data->cProduct, $data->year, $data->search);
		$data->cItemTurnover->setColumn('product', fn($eItem) => $data->cProduct[$eItem['product']['id']]);

		$data->cItemYear = \selling\AnalyzeLib::getProductsYear($data->eStructure, $data->cProduct, $data->year, $data->search);

		$data->ccItemCustomer = \selling\AnalyzeLib::getProductsCustomers($data->eStructure, $data->cProduct, $data->year, $data->search);
		$data->cItemType = \selling\AnalyzeLib::getProductsTypes($data->eStructure, $data->cProduct, $data->year, $data->search);
		$data->cItemMonth = \selling\AnalyzeLib::getProductsMonths($data->eStructure, $data->cProduct, $data->year, $data->search);
		$data->cItemMonthBefore = \selling\AnalyzeLib::getProductsMonths($data->eStructure, $data->cProduct, $data->year - 1, $data->search);
		$data->cItemWeek = \selling\AnalyzeLib::getProductsWeeks($data->eStructure, $data->cProduct, $data->year, $data->search);
		$data->cItemWeekBefore = \selling\AnalyzeLib::getProductsWeeks($data->eStructure, $data->cProduct, $data->year - 1, $data->search);

		throw new ViewAction($data);

	}, validate: []);
?>
