<?php
new AdaptativeView('/@/journal/registre-des-achats', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Le registre des achats {year} de {name}", ['year' => $data->year, 'name' => $data->eStructure['name']]);
	$t->canonical = \journal\PurchaseBookUi::url($data->eStructure, $data->year);

	$t->mainTitle = new \journal\PurchaseBookUi()->getHeader($data->eStructure, $data->eFinancialYearDocument, $data->year, $data->years, $data->book['cOperation']->notEmpty(), $data->isAncillary);

	echo new \journal\PurchaseBookUi()->getCashPending($data->year, $data->cashPending);
	echo new \journal\PurchaseBookUi()->getBook($data->year, $data->book);

});
?>
