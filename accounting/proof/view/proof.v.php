<?php
/**
 * Des rangs posés un par un, une insertion ne prenant qu'un nœud (`renderAdjacentHTML()`, `lime.js`).
 * Après l'ancre, chacun se pose juste sous elle : ils partent donc du dernier.
 */
$insertRows = function(AjaxTemplate $t, string $selector, string $where, array $rows): void {

	foreach(($where === 'afterend') ? array_reverse($rows) : $rows as $row) {
		$t->qs($selector)->insertAdjacentHtml($where, $row);
	}

};

/** Le rang d'un justificatif, que la réponse redessine par ses cellules (`ProofUi::getRow()`, copie dans `index.v.php`). */
$replaceRow = function(AjaxTemplate $t, \proof\Proof $eProof, ?array $excerpt, ?string $tab): void {
	$t->qsa(\proof\ProofUi::getRowSelector($eProof))->innerHtml(new \proof\ProofUi()->getRowCells($eProof, $eProof->canWrite(), $excerpt, $tab));
};

/**
 * Les marques et le bouton de la page des rapprochements que le geste a fait changer
 * (`ReconciliateUi::getRefresh()`), posés avant le remplacement des lignes : une ligne redessinée porte
 * déjà sa marque à jour, et la sienne ne doit pas l'écraser (copie dans `index.v.php`).
 */
$refreshReconciliate = function(AjaxTemplate $t, \structure\Structure $eStructure, array $waitingBefore, array $waitingAfter): void {

	foreach(\preaccounting\ReconciliateUi::getRefresh($eStructure, $waitingBefore, $waitingAfter) as [$selector, $html]) {

		if($html === NULL) {
			$t->qs($selector)->hide();
		} else {
			$t->qs($selector)->innerHtml($html)->removeHide();
		}

	}

};

$showList = function(array $list, AjaxTemplate $t) use($replaceRow, $insertRows): void {

	if($list['tab'] !== '') {
		$t->qs('#proof-tabs')->outerHtml(new \proof\ProofUi()->getTabs($list['tab'], $list['tabShown'], $list['tabs'], $list['search']));

		if($list['record'] !== NULL) {
			$t->qs('#proof-record')->outerHtml(new \proof\ProofUi()->getRecord($list['record']['eProofAddress'], $list['record']['hasProofs'], $list['record']['canCreateFolder'], $list['tabs'] !== [], $list['record']['deposit']));
		}
	}

	if($list['cProof']->notEmpty()) {
		$t->qs('#proof-list')->outerHtml(new \proof\ProofUi()->getList($list['cProof'], 'todo', 'todo', $list['tabs'], 0, $list['nPage'], $list['search'], FALSE, FALSE, $list['cFolder']));
		return;
	}

	if($list['eProofRemoved']->notEmpty()) {
		$t->qsa(\proof\ProofUi::getRowSelector($list['eProofRemoved']))->remove();
	}

	$eProofRow = $list['eProofRow'];

	if($eProofRow->empty()) {
		return;
	}

	if($list['position'] === NULL) {
		$replaceRow($t, $eProofRow, $eProofRow['excerpt'], $list['rowTab']);
		return;
	}

	$ui = new \proof\ProofUi();

	$write = $eProofRow->canWrite();
	$row = $ui->getRow($eProofRow, $write, $eProofRow['excerpt'], $list['rowTab']);
	$day = $eProofRow->getDepositDay();

	$eProof = $list['position']['eProof'];

	// Un jour neuf pose son intertitre et son groupe, qui porte déjà le rang, après le groupe du jour précédent
	[$where, $selector, $rows] = match($list['position']['mode']) {
		'before' => ['beforebegin', \proof\ProofUi::getRowSelector($eProof), [$row]],
		'after' => ['afterend', \proof\ProofUi::getRowSelector($eProof), [$row]],
		'title' => [
			'afterend',
			$eProof->empty() ? '#proof-list thead' : '#proof-group-'.$eProof->getDepositDay(),
			[$ui->getGroupTitle($day, \proof\ProofUi::getPeriodName($day, deposited: TRUE), $write, $write), $ui->getGroupRows($day, $write, $row)]
		],
	};

	$insertRows($t, $selector, $where, $rows);

};

new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->create($data->acceptStorage, $data->folder, $data->eFolder, $data->salesImport, $data->tosFeature, $data->readLocked);

});

new JsonView('doCreate', function($data, AjaxTemplate $t) use($showList) {

	$t->qs('#proof-deposit [data-proof-deposit="'.$data->row.'"]')->innerHtml(new \proof\ProofUi()->getDepositCells($data->e, $data->name, $data->e['givenBack'], $data->converted));

	if($data->page > 0) {

		if($data->e['givenBack']) {
			$t->qs('#proof-deposit [data-proof-page="'.$data->page.'"]')->remove();
			$t->qs('#proof-deposit [data-proof-deposit="'.$data->row.'"]')->setAttribute('data-given-back', 'yes');
		} else {
			$t->qs('#proof-deposit [data-proof-page="'.$data->page.'"]')->outerHtml(new \proof\ProofUi()->getPage($data->e['cFile']->first(), 'deposit'));
		}

	}

	$showList($data->list, $t);

});

/**
 * Déposé depuis le panneau de rattachement (G4-8) : le justificatif entre coché en tête de la liste,
 * qui se déplie si elle était repliée, et le bloc du dépôt reste sous elle.
 */
new JsonView('doCreateAttach', function($data, AjaxTemplate $t) {

	$t->qs('#proof-attach-to .proof-attach-hand .proof-candidates tbody')->insertAdjacentHtml('afterbegin', new \proof\ProofUi()->getDepositedProofRow($data->e, $data->operationAmount));
	$t->qs('#proof-attach-to .proof-attach-none')->outerHtml(new \proof\ProofUi()->getProofNone(FALSE));
	$t->qs('#proof-attach-to .proof-attach-choose')->remove();
	$t->qs('#proof-attach-to .proof-attach-list')->removeHide();

	$t->push('proof', $data->e['id']);

});

/**
 * La fiche est une page entière, sans la liste : une page ajoutée ou retirée depuis elle ne redessine que
 * son aperçu (`doDeleteFile` de même).
 */
new JsonView('doCreateFile', function($data, AjaxTemplate $t) use($showList) {

	$eProof = $data->e['proof'];

	if($data->origin === 'deposit') {

		$t->qs('#proof-deposit [data-proof-page="'.$data->page.'"]')->outerHtml(new \proof\ProofUi()->getPage($data->e, 'deposit'));
		$t->qs('#proof-deposit [data-proof-deposit="'.$data->row.'"]')->innerHtml(new \proof\ProofUi()->getDepositCells($eProof, $eProof['fileName'], FALSE, $data->converted));

		$showList($data->list, $t);

		return;

	}

	$t->qs('#proof-read-preview [data-proof-page="'.$data->page.'"]')->outerHtml(new \proof\ProofUi()->getPage($data->e, 'read'));
	$t->qs('#proof-read-preview .proof-download')->outerHtml(new \proof\ProofUi()->getDownload($eProof));
	$t->qs('#proof-read-file')->outerHtml(new \proof\ProofUi()->getReadFile($eProof));

	if($data->e['position'] === 2) {

		$t->qs('#proof-read-preview [data-proof-file="'.$eProof['cFile']->first()['id'].'"]')->outerHtml(new \proof\ProofUi()->getPage($eProof['cFile']->first(), 'read', TRUE));
		$t->qs('#proof-read-preview .proof-download-page')->removeHide();

	}

	if($eProof['files'] === \proof\ProofSetting::MAX_FILES) {
		$t->qs('#proof-read-preview .proof-pages-add')->outerHtml(new \proof\ProofUi()->getAddPages($eProof));
	}

});

$remove = function($data, AjaxTemplate $t) use($refreshReconciliate) {

	$refreshReconciliate($t, $data->eStructure, $data->waitingBefore, $data->waitingAfter);

	if($data->emptied) {
		$t->qs('#proof-list')->outerHtml(new \proof\ProofUi()->getList(new Collection(), $data->tab, $data->tabShown, $data->tabs, 0, 0, $data->search, FALSE, FALSE, new Collection()));
	} else {

		$t->qsa(\proof\ProofUi::getRowSelector($data->e))->remove(['mode' => 'fadeOutSlideUp']);

		if($data->periodEmptied) {
			$t->qs('#proof-period-'.$data->period)->remove(['mode' => 'fadeOutSlideUp']);
			$t->qs('#proof-group-'.$data->period)->remove();
		}

	}

	$t->qs('#proof-tabs')->outerHtml(new \proof\ProofUi()->getTabs($data->tab, $data->tabShown, $data->tabs, $data->search));
	if($data->record !== NULL) {
		$t->qs('#proof-record')->outerHtml(new \proof\ProofUi()->getRecord($data->record['eProofAddress'], $data->record['hasProofs'], $data->record['canCreateFolder'], $data->tabs !== [], $data->record['deposit']));
	}

	$t->js()->success('proof', $data->fqn, $data->fqnOptions);

};

new JsonView('/@module/proof/Proof/doQuick', $remove);

new JsonView('doQuickRow', function($data, AjaxTemplate $t) use($replaceRow, $refreshReconciliate) {

	$refreshReconciliate($t, $data->eStructure, $data->waitingBefore, $data->waitingAfter);
	$replaceRow($t, $data->eProofRow, $data->eProofRow['excerpt'], $data->tab);
	$t->js()->success('proof', 'Proof::folderUpdated');

});

new JsonView('doDelete', $remove);
new JsonView('doPurge', $remove);

new JsonView('doDeleteFile', function($data, AjaxTemplate $t) use($showList) {

	if($data->origin === 'read') {

		$t->qs('#proof-read-preview .proof-pages')->outerHtml(new \proof\ProofUi()->getPreview($data->eProof, 'read'));
		$t->qs('#proof-read-file')->outerHtml(new \proof\ProofUi()->getReadFile($data->eProof));
		$t->js()->success('proof', 'File::deleted');

		return;

	}

	$t->qs('#proof-deposit [data-proof-file="'.$data->e['id'].'"]')->remove();

	$row = '#proof-deposit .proof-deposit-row:has([data-proof="'.$data->e['proof']['id'].'"])';

	$showList($data->list, $t);

	if($data->eProof->empty()) {

		$t->qs($row)->remove();

		if($data->trashed) {
			$t->js()->success('proof', 'Proof::trashed');
		}

		return;

	}

	foreach($data->eProof['cFile'] as $eFile) {

		if($eFile['position'] >= $data->e['position']) {
			$t->qs('#proof-deposit [data-proof-file="'.$eFile['id'].'"]')->outerHtml(new \proof\ProofUi()->getPage($eFile, 'deposit'));
		}

	}

	$t->qs($row)->innerHtml(new \proof\ProofUi()->getDepositCells($data->eProof, $data->eProof['fileName'], FALSE, FALSE));

});

/**
 * La section des rapprochements de la fiche, qu'un rattachement ou un rejet change, avec la liste à la
 * main relue. L'adresse suit, comme à l'ouverture (`ProofUi::getReadLocation()`).
 */
$showLinks = function(\proof\Proof $eProof, Collection $cCashflow, Collection $cCash, Collection $cOperation, AjaxTemplate $t): void {

	$t->qs('#proof-read-links')->outerHtml(new \proof\ProofUi()->getReadLinks($eProof, $cCashflow, $cCash, $cOperation));

	$t->js()->eval(new \proof\ProofUi()->getReadLocation($eProof));

};

/**
 * Rattachée, la fiche change aussi son en-tête, ses avertissements et son contenu.
 */
new JsonView('doAttach', function($data, AjaxTemplate $t) use($showLinks, $refreshReconciliate) {

	$refreshReconciliate($t, $data->eStructure, $data->waitingBefore, $data->waitingAfter);

	$t->qs('#proof-read-header')->outerHtml(new \proof\ProofUi()->getReadHeader($data->e));
	$t->qs('#proof-read-blocks')->outerHtml(new \proof\ProofUi()->getReadBlocks($data->e, $data->acceptStorage));
	$t->qs('#proof-read-presentation')->outerHtml(new \proof\ProofUi()->getReadPresentation($data->e, $data->acceptRead));
	$t->qs('#proof-read-actions')->outerHtml(new \proof\ProofUi()->getReadActions($data->e, $data->acceptStorage));
	$t->qs('#proof-read-history')->outerHtml(new \proof\ProofUi()->getReadHistory($data->e));

	$showLinks($data->e, $data->cCashflow, $data->cCash, $data->cOperation, $t);

	$t->js()->success('proof', 'Proof::attached', ['count' => 1]);

});

new JsonView('doReject', function($data, AjaxTemplate $t) use($showLinks, $refreshReconciliate) {

	$refreshReconciliate($t, $data->eStructure, $data->waitingBefore, $data->waitingAfter);

	// Sur la fiche, l'opération écartée redevient une candidate du rapprochement manuel
	if($data->origin === 'read') {

		$showLinks($data->e, $data->cCashflow, $data->cCash, $data->cOperation, $t);

		$t->js()->success('proof', 'Proof::rejected');

		return;

	}

	$form = '#proof-attach-to';

	$t->qs('#proof-suggestion-'.$data->eSuggestion['id'])->remove();

	if($data->remaining === 0) {
		$t->qs($form.' .proof-attach-proposed')->remove();
		$t->qs($form.' .proof-attach-hand h3')->innerHtml(new \proof\ProofUi()->getHandTitle(FALSE));
		$t->qs($form.' .proof-attach-choose')->remove();
		$t->qs($form.' .proof-attach-list')->removeHide();
	} else {
		$t->qs($form.' .proof-attach-proposed h3')->innerHtml(new \proof\ProofUi()->getProposedTitle($data->remaining));
	}

	$t->js()->eval('ProofAttach.summarize(qs("'.$form.'"))');
	$t->js()->eval('ProofAttach.forget(qs("'.$form.'"))');

});

new AdaptativeView('complete', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->complete($data->e, $data->properties, $data->propertiesFilled, $data->origin);

});

new JsonView('querySiren', function($data, AjaxTemplate $t) {

	$t->push('results', new \proof\ProofUi()->getSirenResults($data->eStructure, $data->cThirdParty, $data->isSirenKeyWrong, $data->isSirenStructure));

});

new AdaptativeView('preview', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->getPreviewPanel($data->e);

});

new AdaptativeView('compare', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->getComparePanel($data->e, $data->source, $data->acceptStorage);

});

new AdaptativeView('updateName', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->updateName($data->e);

});

new AdaptativeView('index', function($data, StructureTemplate $t) {

	$t->title = \proof\ProofUi::getName($data->e);
	$t->canonical = \proof\ProofUi::url($data->e);

	$t->nav = 'proof';

	$t->mainTitle = new \proof\ProofUi()->getReadHeader($data->e);

	echo new \proof\ProofUi()->getRead($data->e, $data->acceptStorage, $data->acceptRead, $data->links, $data->cCashflow, $data->cCash, $data->cOperation);

});

new JsonView('checkReading', function($data, AjaxTemplate $t) {

	$t->ajaxReload();

});

new JsonView('doComplete', function($data, AjaxTemplate $t) {

	// Sur la page des rapprochements, une date ou un montant corrigés changent l'indice et la place de la
	// ligne, ou la retirent : la page se recharge, comme la fiche
	$t->ajaxReload();

	$t->js()->success('proof', 'Proof::completed');

});

new JsonView('candidates', function($data, AjaxTemplate $t) {

	$proofUi = new \proof\ProofUi();
	$rows = $proofUi->getCandidateRows($data->e, $data->target, $data->cCandidate, $data->searching);

	// Les opérations bancaires sont la grille de la liste des opérations, qui n'a pas de corps à part
	if($data->target === 'cashflow') {
		$t->qs('#proof-candidates-cashflow')->outerHtml($proofUi->getCashflowTable($data->e, $rows, $data->searching));
	} else {
		$t->qs('#proof-attach .proof-candidates[data-target="'.$data->target.'"] tbody')->innerHtml($rows);
	}

	$t->qs('#proof-attach .tab-panel[data-tab="'.$data->target.'"] [data-expanded]')->outerHtml(new \proof\ProofUi()->getExpand($data->target, $data->expanded, $data->hidden, $data->searching));

});

new AdaptativeView('attachCashflow', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->attach($data->e, $data->cLink, $data->cLinkDetachable, $data->cSuggestion, $data->cSuggestionChecked, $data->operationAmount, $data->cProof);

});

new AdaptativeView('attachCash', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->attach($data->e, $data->cLink, $data->cLinkDetachable, $data->cSuggestion, $data->cSuggestionChecked, $data->operationAmount);

});

new AdaptativeView('attachOperation', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->attach($data->e, $data->cLink, $data->cLinkDetachable, new Collection(), new Collection());

});

new JsonView('searchCashflow', function($data, AjaxTemplate $t) {

	$t->qs('#proof-attach-to .proof-attach-hand .proof-candidates tbody')->innerHtml(new \proof\ProofUi()->getProofRows($data->cProof, $data->operationAmount));
	$t->qs('#proof-attach-to .proof-attach-none')->outerHtml(new \proof\ProofUi()->getProofNone($data->none));
	$t->qs('#proof-attach-to .proof-attach-hand [data-expanded]')->outerHtml(new \proof\ProofUi()->getExpand('proof', $data->expanded, $data->hidden, $data->searching));

});

new JsonView('searchCash', function($data, AjaxTemplate $t) {

	$t->qs('#proof-attach-to .proof-attach-hand .proof-candidates tbody')->innerHtml(new \proof\ProofUi()->getProofRows($data->cProof, $data->operationAmount));
	$t->qs('#proof-attach-to .proof-attach-none')->outerHtml(new \proof\ProofUi()->getProofNone($data->none));
	$t->qs('#proof-attach-to .proof-attach-hand [data-expanded]')->outerHtml(new \proof\ProofUi()->getExpand('proof', $data->expanded, $data->hidden, $data->searching));

});

new JsonView('searchOperation', function($data, AjaxTemplate $t) {

	$t->qs('#proof-attach-to .proof-attach-hand .proof-candidates tbody')->innerHtml(new \proof\ProofUi()->getProofRows($data->cProof));
	$t->qs('#proof-attach-to .proof-attach-none')->outerHtml(new \proof\ProofUi()->getProofNone($data->none));
	$t->qs('#proof-attach-to .proof-attach-hand [data-expanded]')->outerHtml(new \proof\ProofUi()->getExpand('proof', $data->expanded, $data->hidden, $data->searching));

});

new AdaptativeView('attachAsset', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->attach($data->e, $data->cLink, $data->cLinkDetachable, new Collection(), new Collection());

});

new JsonView('searchAsset', function($data, AjaxTemplate $t) {

	$t->qs('#proof-attach-to .proof-attach-hand .proof-candidates tbody')->innerHtml(new \proof\ProofUi()->getProofRows($data->cProof));
	$t->qs('#proof-attach-to .proof-attach-none')->outerHtml(new \proof\ProofUi()->getProofNone($data->none));
	$t->qs('#proof-attach-to .proof-attach-hand [data-expanded]')->outerHtml(new \proof\ProofUi()->getExpand('proof', $data->expanded, $data->hidden, $data->searching));

});

new AdaptativeView('detachCashflow', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->detach($data->e, $data->cOperation);

});

new AdaptativeView('detachCash', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->detach($data->e, $data->cOperation);

});

new AdaptativeView('detachOperation', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->detach($data->e, $data->cOperation);

});
?>
