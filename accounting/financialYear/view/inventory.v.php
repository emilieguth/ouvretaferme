<?php
new AdaptativeView('index', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Inventaire des stocks {year} de {structure}", ['year' => \financialYear\FinancialYearUi::getYear($data->e), 'structure' => $data->eStructure['name']]);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/financialYear/inventory?id='.$data->e['id'];

	$t->mainTitle = new \financialYear\InventoryUi()->getTitle($data->eStructure, $data->e);

	echo new \financialYear\InventoryUi()->index($data->eStructure, $data->e, $data->lines, $data->addableAccounts, $data->eFinancialYearPrevious);

});
?>
