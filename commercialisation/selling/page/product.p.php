<?php
new \product\ProductPage(fn($data) => \structure\StructureLib::connectByIds(\product\Product::model(), [INPUT('id')]))
	->read('analyze', function($data) {

		$data->e['structure']->validate('canAnalyzeCommercialisation');

		$data->search = \selling\AnalyzeLib::getSearch($data->e['structure']);

		$data->year = GET('year', 'int', \Clock::year());

		if(in_array(GET('chart'), [\structure\Member::TURNOVER, \structure\Member::QUANTITY])) {
			\structure\MemberLib::setView('viewAnalyzeChart', $data->e['structure'], GET('chart'));
		}

		$data->family = ($data->e['variants'] > 0);

		$data->cItemUnit = \selling\AnalyzeLib::getProductUnits($data->e, $data->year, $data->search, $data->family);

		$data->eUnit = GET('unit', 'product\Unit');

		if(
			($data->eUnit->notEmpty() and $data->cItemUnit->offsetExists($data->eUnit['id']) === FALSE) or
			($data->eUnit->empty() and $data->cItemUnit->offsetExists(0) === FALSE)
		) {

			$data->eUnit = $data->cItemUnit->notEmpty() ? $data->cItemUnit->first()['unit'] : new \product\Unit();

		}

		$data->search->set('unit', $data->eUnit);

		$data->switchComposition = \selling\ItemLib::containsProductIngredient($data->e);

		$data->cItemYear = \selling\AnalyzeLib::getProductYear($data->e['structure'], $data->e, $data->year, $data->search, $data->family);

		$data->ccItemCustomer = \selling\AnalyzeLib::getProductCustomers($data->e, $data->year, $data->search, $data->family);
		$data->cItemType = \selling\AnalyzeLib::getProductTypes($data->e, $data->year, $data->search, $data->family);
		$data->cItemMonth = \selling\AnalyzeLib::getProductMonths($data->e, $data->year, $data->search, $data->family);
		$data->cItemMonthBefore = \selling\AnalyzeLib::getProductMonths($data->e, $data->year - 1, $data->search, $data->family);
		$data->cItemWeek = \selling\AnalyzeLib::getProductWeeks($data->e, $data->year, $data->search, $data->family);
		$data->cItemWeekBefore = \selling\AnalyzeLib::getProductWeeks($data->e, $data->year - 1, $data->search, $data->family);

		$data->cItemVariant = $data->family ?
			\selling\AnalyzeLib::getProductVariants($data->e, $data->year, $data->search) :
			new Collection();

		throw new ViewAction($data);

	});
?>
