<?php
new AdaptativeView('/banque/imports', function($data, StructureTemplate $t) {

	$t->nav = 'bank';

	$t->title = s("Les imports bancaires de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlConnected('/banque/imports', $data->eStructure);;

	$t->mainTitle = new \bank\ImportUi()->getHeader($data->eStructure, $data->e, $data->canImport, $data->isStart);

	if($data->isStart) {
		echo new \bank\ImportUi()->getStart($data->eStructure, $data->e, $data->canImport, 'imports');
	} else {
		echo new \bank\ImportUi()->getImport($data->eStructure, $data->e, $data->timeline, $data->month);
	}

});

new AdaptativeView('/banque/imports:import', function($data, PanelTemplate $t) {

	return new \bank\CashflowUi()->import($data->eStructure, $data->e, $data->origin, $data->tosFeature);

});


new JsonView('/banque/imports:reading', function($data, AjaxTemplate $t) {

	if($data->origin === 'operations') {
		$t->qs('#bank-cashflow-reading')->innerHtml(new \bank\CashflowUi()->getImportReading($data->eStructure, $data->e));
	} else if($data->isRead) {
		$t->ajaxReload(purgeLayers: FALSE);
	} else if($data->isStart) {
		// Le premier relevé lu retire l'affiche et rend son import à l'en-tête : l'écran change entier, une
		// seule fois dans la vie d'un compte, et le rechargement le rend tel qu'une visite le montrerait.
		$t->ajaxReload(purgeLayers: FALSE);
	} else {
		$t->qs('#bank-import-head')->outerHtml(new \bank\ImportUi()->getHead($data->eStructure, $data->e, $data->timeline));
	}

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \bank\ImportUi()->update($data->eStructure, $data->eImport, $data->cBankAccount);

});

new AdaptativeView('pending', function($data, PanelTemplate $t) {

	return new \bank\ImportUi()->pending($data->eStructure, $data->e, []);

});

new JsonView(['doImportPending', 'doIgnorePending'], function($data, AjaxTemplate $t) {

	// Le dernier geste qui solde l'import change la frise, les compteurs des onglets et le mois ouvert par
	// défaut : la page se rend alors comme à la visite
	if($data->eImport->isTodo() === FALSE) {
		$t->ajaxReload(purgeLayers: TRUE);
		return;
	}

	$t->qs('#bank-import-head')->outerHtml(new \bank\ImportUi()->getHead($data->eStructure, $data->eBankAccount, $data->timeline));
	$t->qsa('[data-bank-import="'.$data->eImport['id'].'"]')->outerHtml(new \bank\ImportUi()->getImportRow($data->eStructure, $data->eImport, TRUE));

	if($data->eImport->hasPending() or $data->matched !== []) {
		$t->qs('#bank-import-pending')->innerHtml(new \bank\ImportUi()->getPendingBody($data->eStructure, $data->eImport, $data->matched));
	} else {
		$t->js()->closePanel('#panel-import-pending');
	}

});
