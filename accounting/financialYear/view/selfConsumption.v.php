<?php
new AdaptativeView('index', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Autoconsommation de {year} de {structure}", ['year' => \financialYear\FinancialYearUi::getYear($data->e), 'structure' => $data->eStructure['name']]);
	$t->canonical = \financialYear\ClosingSelfConsumptionUi::url($data->eStructure, $data->e);

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Autoconsommation de {year}", ['year' => \financialYear\FinancialYearUi::getYear($data->e)]),
		back: $data->e->isCashReceipts()
			? \structure\StructureUi::urlFinancialYear($data->e, $data->eStructure)
			: \structure\StructureUi::urlConnected('/financialYear/:close', $data->eStructure).'&id='.$data->e['id']
	);

	echo new \financialYear\ClosingSelfConsumptionUi()->getCard($data->eStructure, $data->e, $data->selfConsumption);

});

new JsonView('preview', function($data, AjaxTemplate $t) {

	$ui = new \financialYear\ClosingSelfConsumptionUi();

	if($data->part === 'value') {
		$t->qs('#'.\financialYear\ClosingSelfConsumptionUi::BLOCK_VALUE.'-entry')->outerHtml($ui->getValueEntry($data->eStructure, $data->e, $data->selfConsumption, $data->entry));
	} else {
		$t->qs('#'.\financialYear\ClosingSelfConsumptionUi::BLOCK_REVERSAL.'-entry')->outerHtml($ui->getReversalEntry($data->e, $data->selfConsumption, $data->lines));
	}

});
?>
