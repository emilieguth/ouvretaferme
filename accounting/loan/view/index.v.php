<?php
new AdaptativeView('/@/emprunts', function($data, StructureTemplate $t) {

	$t->nav = 'loan';

	$t->title = s("Les emprunts de {value}", $data->eStructure['name']);
	$t->canonical = \loan\LoanUi::urlList($data->eStructure);

	if($data->cLoan->empty()) {
		$t->mainTitle = \main\DesignUi::getPageHeader(s("Emprunts"));
		echo new \loan\LoanUi()->getStart($data->canCreate);
	} else {
		$t->mainTitle = new \loan\LoanUi()->getListTitle($data->canCreate);
		echo new \loan\LoanUi()->getList($data->cLoan, $data->timeline);
	}

});

new AdaptativeView('/@/emprunt/{id}', function($data, StructureTemplate $t) {

	$t->nav = 'loan';

	$t->title = s("{loan} de {structure}", ['loan' => $data->e['name'], 'structure' => $data->eStructure['name']]);
	$t->canonical = \loan\LoanUi::url($data->e, $data->eStructure);

	$t->mainTitle = new \loan\LoanUi()->getTitle($data->e);

	echo new \loan\LoanUi()->getRead($data->e, $data->acceptAccount);

});

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \loan\LoanUi()->create($data->e, $data->acceptAccount, $data->acceptProof, $data->tosFeature);

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \loan\LoanUi()->update($data->e, $data->acceptAccount);

});

new AdaptativeView('settle', function($data, PanelTemplate $t) {

	return new \loan\LoanUi()->settle($data->e);

});

new JsonView('calculateSettlement', function($data, AjaxTemplate $t) {

	$t->qs('#loan-settlement')->outerHtml(new \loan\LoanUi()->getSettlement($data->settlement));

});

new JsonView('calculate', function($data, AjaxTemplate $t) {

	$t->qs('#loan-payment')->outerHtml(new \loan\LoanUi()->getPayment($data->eLoan, $data->payment, $data->lastDueAt));

});
?>
