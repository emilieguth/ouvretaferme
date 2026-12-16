<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {
	return new \cash\CashUi()->create($data->e);
});

new AdaptativeView('update', function($data, PanelTemplate $t) {
	return new \cash\CashUi()->update($data->e);
});

// Le redessin à une autre date part en POST, pour garder le libellé et le montant hors de l'URL : le panneau
// ouvert se repeint, `PanelTemplate` n'ouvrant un panneau que sur GET. La porte de TVA porte le même identifiant
new JsonView('updateDate', function($data, AjaxTemplate $t) {

	$panel = $data->isHasVat ?
		new \financialYear\HasVatUi()->getPanel($data->eStructure, $data->eFinancialYearHasVat, $data->eConfiguration, $data->gesture, $data->isHasVatWritable, $data->eRegister ?? new \cash\Register()) :
		new \cash\CashUi()->update($data->e);

	$t->qs('#panel-cash-update')->replacePanel($panel);

});

new JsonView('withoutProof', function($data, AjaxTemplate $t) {
	$t->qs('#cash-without-proof')->outerHtml(new \cash\CashUi()->getWithoutProofField(new \util\FormUi(), $data->e));
});

new JsonView('withoutProofTreatment', function($data, AjaxTemplate $t) {
	$t->qs('#cash-treatment')->outerHtml(new \cash\CashUi()->getTreatmentFields(new \util\FormUi(), $data->e));
});

new AdaptativeView('updateBalance', function($data, PanelTemplate $t) {
	return new \cash\CashUi()->updateBalance($data->e);
});

new AdaptativeView('updateProofStatus', function($data, PanelTemplate $t) {
	return new \proof\ProofUi()->updateProofStatus($data->e);
});

new JsonView('computeBalance', function($data, AjaxTemplate $t) {

	$t->qs('#current-balance')->innerHtml(\util\TextUi::money($data->e['balance']));

});

new AdaptativeView('updateInitial', function($data, PanelTemplate $t) {
	return new \cash\CashUi()->updateInitial($data->e);
});

new JsonView('computeInitial', function($data, AjaxTemplate $t) {

	$t->qs('#cash-initial-weigh')->outerHtml(new \cash\CashUi()->getInitialWeigh($data->e));
	$t->qs('#cash-initial-correction')->innerHtml(\cash\CashUi::getInitialCorrection($data->e));

});

new AdaptativeView('/@/cahier-de-caisse/operation/{id}', function($data, StructureTemplate $t) {

	$t->title = \cash\CashUi::getOperationTitle($data->e);
	$t->canonical = \cash\CashUi::getOperationUrl($data->e);

	$t->nav = 'cash';

	$t->mainTitle = \cash\CashUi::getOperationHeader($data->e);

	echo new \cash\CashUi()->view($data->e, $data->events);

});
