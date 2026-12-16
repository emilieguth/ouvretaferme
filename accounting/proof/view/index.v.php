<?php
/** Le rang d'un justificatif, que la réponse redessine par ses cellules (`ProofUi::getRow()`, copie dans `proof.v.php`). */
$replaceRow = function(AjaxTemplate $t, \proof\Proof $eProof, ?array $excerpt, ?string $tab): void {
	$t->qsa(\proof\ProofUi::getRowSelector($eProof))->innerHtml(new \proof\ProofUi()->getRowCells($eProof, $eProof->canWrite(), $excerpt, $tab));
};

/** Les marques et la tuile de la page des rapprochements que le geste a fait changer, comme dans `proof.v.php`. */
$refreshReconciliate = function(AjaxTemplate $t, \structure\Structure $eStructure, array $waitingBefore, array $waitingAfter): void {

	foreach(\preaccounting\ReconciliateUi::getRefresh($eStructure, $waitingBefore, $waitingAfter) as [$selector, $html]) {

		if($html === NULL) {
			$t->qs($selector)->hide();
		} else {
			$t->qs($selector)->innerHtml($html)->removeHide();
		}

	}

};

new AdaptativeView('/@/justificatifs', function($data, StructureTemplate $t) {

	$t->title = s("Justificatifs de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlProofs();

	$t->nav = 'proof';

	// Sans l'offre et sans rien de déposé, la page ne montre que la présentation des justificatifs (décidé le 2026-12-12)
	if($data->presentation) {
		$t->mainTitle = new \proof\ProofUi()->getHeader('');
		echo new \proof\PreviewUi()->getLocked($data->eStructure, $data->presentationPage);
		return;
	}

	$omnibox = $data->isProofEmpty ? '' : new \proof\ProofOmniboxUi()->get($data->eStructure, $data->tab, $data->search, $data->found, $data->eFolder);

	$t->mainTitle = new \proof\ProofUi()->getHeader($omnibox);

	// Sous le titre et au-dessus des onglets : la fiche dit des faits de toute la page, et non d'un onglet
	echo new \proof\ProofUi()->getRecord($data->record['eProofAddress'], $data->record['hasProofs'], $data->record['canCreateFolder'], $data->tabs !== [], $data->record['deposit']);

	if($data->subscriptionClosed) {
		echo implode('', \structure\StructureUi::getObserverEntries('getClosedEntries', $data->eStructure, $data->subscriptionPage));
	}

	echo new \proof\ProofUi()->getTabs($data->tab, $data->tabShown, $data->tabs, $data->search);

	// Sur « Nouveaux » seul, où attendent les justificatifs à rapprocher. Rendue masquée à zéro, parce que la
	// réponse d'un geste peut la faire apparaître : un justificatif sorti de son dossier retrouve ses
	// propositions. Sur un autre onglet, la réponse ne trouve pas le bloc et le laisse.
	if($data->eStructure->canManageAccounting() and $data->tab === 'todo') {
		echo '<div id="reconciliate-link-proof" class="mb-2'.(($data->nProofReconciliate === 0) ? ' hide' : '').'">'.\proof\ProofUi::getReconciliateTile($data->eStructure, $data->nProofReconciliate).'</div>';
	}

	echo new \proof\ProofUi()->getOffer($data->acceptCreate, $data->acceptStorage);

	if($data->tab === 'folders') {
		echo new \proof\ProofUi()->getFolders($data->ccProof, $data->counts, $data->cFolder, $data->ccProofCustom, $data->folderCounts, $data->search, $data->acceptCreate, $data->purchases, $data->purchasesCount, $data->cAsset, $data->assetProofs, $data->assetsDocumented, $data->assets);
		return;
	}

	if($data->tab === 'assets') {
		echo new \proof\ProofUi()->getFolderTitle('assets', $data->assetProofs, $data->search, FALSE);
		echo new \proof\ProofUi()->getAssets($data->cAsset, $data->tabs, $data->page, $data->nPage, $data->search);
		return;
	}

	if($data->tab === 'purchases') {

		echo new \proof\ProofUi()->getFolderTitle('purchases', $data->purchasesCount, $data->search, $data->hasFolderDeposit);

		if($data->isDepositInline) {
			echo new \proof\ProofUi()->getFolderDeposit('purchases', salesImport: $data->salesImport, tosFeature: $data->tosFeature, readLocked: $data->readLocked);
		} else {
			echo new \proof\ProofUi()->getPurchases($data->purchases, $data->tabs, $data->page, $data->nPage, $data->search, $data->canWrite, $data->cFolder);
		}

		return;

	}

	if($data->tab === 'customFolder') {
		echo new \proof\ProofUi()->getFolderTitle($data->tab, $data->folderCounts[$data->eFolder['id']], $data->search, $data->hasFolderDeposit, $data->eFolder);
	} else if($data->isFolder) {
		echo new \proof\ProofUi()->getFolderTitle($data->tab, $data->counts[$data->tab], $data->search, $data->hasFolderDeposit);
	}

	// La présentation précède le dépôt qu'elle annonce (décidé le 2026-11-01)
	if($data->hasStart) {
		echo new \proof\ProofUi()->getStart($data->readOpen, $data->startSalesImport);
	}

	echo new \proof\ProofUi()->getList($data->cProof, $data->tab, $data->tabShown, $data->tabs, $data->page, $data->nPage, $data->search, $data->isDepositInline, $data->hasFolder, $data->cFolder, $data->eFolder, $data->salesImport, $data->tosFeature, $data->readLocked);

});

new JsonView('checkReading', function($data, AjaxTemplate $t) use($replaceRow) {

	foreach($data->cProof as $eProof) {
		$replaceRow($t, $eProof, NULL, $data->tab);
	}

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$t->push('results', new \proof\ProofOmniboxUi()->getSuggestions($data->tab, $data->search, $data->query, $data->cProof, $data->cFolder, $data->hasAssets, $data->depositMonths, $data->documentMonths, $data->eFolder));

});

new AdaptativeView('/@/justificatifs:archive', function($data, PanelTemplate $t) {

	return new \proof\ProofUi()->getArchive($data->cFinancialYear);

});

new JsonView('doBatch', function($data, AjaxTemplate $t) use($replaceRow, $refreshReconciliate) {

	// La barre se ferme avant que la liste vidée ne l'emporte : le bas de l'écran lui reste réservé tant
	// qu'elle est ouverte (`Batch.updateBody()`). Son menu « Ranger dans » est posé hors d'elle et ne se
	// ferme pas avec elle.
	$t->js()->eval('ProofList.hideSelection()');
	$t->js()->closeDropdowns();

	$refreshReconciliate($t, $data->eStructure, $data->waitingBefore, $data->waitingAfter);

	if($data->emptied) {
		$t->qs('#proof-list')->outerHtml(new \proof\ProofUi()->getList(new Collection(), $data->tab, $data->tabShown, $data->tabs, 0, 0, $data->search, FALSE, FALSE, new Collection()));
	} else {

		foreach($data->cProofRemoved as $eProof) {
			$t->qsa(\proof\ProofUi::getRowSelector($eProof))->remove(['mode' => 'fadeOutSlideUp']);
		}

		foreach($data->cProofChanged as $eProof) {
			$replaceRow($t, $eProof, $eProof['excerpt'], $data->tab);
		}

		foreach($data->periodsEmptied as $period) {
			$t->qs('#proof-period-'.$period)->remove(['mode' => 'fadeOutSlideUp']);
			$t->qs('#proof-group-'.$period)->remove();
		}

	}

	$t->qs('#proof-tabs')->outerHtml(new \proof\ProofUi()->getTabs($data->tab, $data->tabShown, $data->tabs, $data->search));

	$t->js()->success('proof', $data->fqn, $data->fqnOptions);

});
?>
