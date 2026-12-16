<?php
/**
 * « Mes justificatifs » vit sous Bureau, sans univers, comme les notes : `$t->homeNav` garde le groupe
 * Bureau ouvert et y choisit son entrée (`Structure.o.php`).
 */
new AdaptativeView('/@/mes-justificatifs', function($data, StructureTemplate $t) {

	$t->title = s("Mes justificatifs");
	$t->canonical = \proof\ProofUi::urlMine();
	$t->homeNav = 'proof';

	$t->mainTitle = new \proof\ProofUi()->getMineHeader($data->eProofAddress, $data->canDeposit);

	echo $data->cProof->empty() ?
		new \proof\ProofUi()->getMineStart($data->eStructure, $data->canDeposit) :
		new \proof\ProofUi()->getMineList($data->cProof, $data->acceptStorage, $data->page, $data->nPage);

});

new JsonView('checkReadingList', function($data, AjaxTemplate $t) {

	foreach($data->cProof as $eProof) {
		$t->qsa(\proof\ProofUi::getRowSelector($eProof))->outerHtml(new \proof\ProofUi()->getMineRow($eProof, $data->acceptStorage));
	}

});

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->create($data->acceptStorage, salesImport: $data->salesImport, tosFeature: $data->tosFeature);

});

/**
 * Le panneau seul change : il recharge la liste à sa fermeture (`ProofUi::create()`). La copie effacée
 * d'un fichier déjà déposé est refusée au déposant, son dépôt n'est donc jamais un fichier rendu.
 */
new JsonView('doCreate', function($data, AjaxTemplate $t) {

	$t->qs('#proof-deposit [data-proof-deposit="'.$data->row.'"]')->innerHtml(new \proof\ProofUi()->getDepositCells($data->e, $data->name, FALSE, $data->converted));

	if($data->page > 0) {
		$t->qs('#proof-deposit [data-proof-page="'.$data->page.'"]')->outerHtml(new \proof\ProofUi()->getPage($data->e['cFile']->first(), 'deposit'));
	}

});

new JsonView('checkReading', function($data, AjaxTemplate $t) {

	$t->ajaxReload();

});

new AdaptativeView('index', function($data, StructureTemplate $t) {

	$t->title = \proof\ProofUi::getName($data->e);
	$t->canonical = \proof\ProofUi::urlMineProof($data->e);
	$t->homeNav = 'proof';

	$t->mainTitle = new \proof\ProofUi()->getMineReadHeader($data->e, $data->acceptStorage);

	echo new \proof\ProofUi()->getMineRead($data->e);

});

new JsonView('doDelete', function($data, AjaxTemplate $t) {

	if($data->emptied) {
		$t->qs('#proof-list')->outerHtml(new \proof\ProofUi()->getMineStart($data->eStructure, $data->canDeposit));
	} else {

		$t->qsa(\proof\ProofUi::getRowSelector($data->e))->remove(['mode' => 'fadeOutSlideUp']);

		if($data->periodEmptied) {
			$t->qs('#proof-period-'.$data->period)->remove(['mode' => 'fadeOutSlideUp']);
		}

	}

	$t->js()->success('proof', 'Proof::deleted');

});

new JsonView('doCreateFile', function($data, AjaxTemplate $t) {

	$eProof = $data->e['proof'];

	$t->qs('#proof-deposit [data-proof-page="'.$data->page.'"]')->outerHtml(new \proof\ProofUi()->getPage($data->e, 'deposit'));
	$t->qs('#proof-deposit [data-proof-deposit="'.$data->row.'"]')->innerHtml(new \proof\ProofUi()->getDepositCells($eProof, $eProof['fileName'], FALSE, $data->converted));

});

new JsonView('doDeleteFile', function($data, AjaxTemplate $t) {

	$t->qs('#proof-deposit [data-proof-file="'.$data->e['id'].'"]')->remove();

	$row = '#proof-deposit .proof-deposit-row:has([data-proof="'.$data->e['proof']['id'].'"])';

	if($data->eProof->empty()) {
		$t->qs($row)->remove();
		return;
	}

	foreach($data->eProof['cFile'] as $eFile) {

		if($eFile['position'] >= $data->e['position']) {
			$t->qs('#proof-deposit [data-proof-file="'.$eFile['id'].'"]')->outerHtml(new \proof\ProofUi()->getPage($eFile, 'deposit'));
		}

	}

	$t->qs($row)->innerHtml(new \proof\ProofUi()->getDepositCells($data->eProof, $data->eProof['fileName'], FALSE, FALSE));

});
?>
