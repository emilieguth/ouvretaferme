<?php
new AdaptativeView('/@/journal/livre-journal-des-recettes', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Le livre-journal des recettes {year} de {name}", ['year' => $data->year, 'name' => $data->eStructure['name']]);
	$t->canonical = \journal\IncomeBookUi::url($data->eStructure, $data->year);

	$t->mainTitle = new \journal\IncomeBookUi()->getHeader($data->eStructure, $data->eFinancialYearDocument, $data->year, $data->years, $data->book['sections'] !== [], $data->isAncillary);

	echo new \journal\IncomeBookUi()->getCashPending($data->year, $data->cashPending);
	echo new \journal\IncomeBookUi()->getBook($data->eStructure, $data->year, $data->book, $data->eFinancialYearFirstMicro);

});
?>
