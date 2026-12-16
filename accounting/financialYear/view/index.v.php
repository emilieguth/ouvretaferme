<?php
new AdaptativeView('create', function($data, PanelTemplate $t) {

	return new \financialYear\FinancialYearUi()->create($data->eStructure, $data->e);

});

new AdaptativeView('reclose', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Refermer l'exercice comptable {year} de {structure}", ['year' => \financialYear\FinancialYearUi::getYear($data->e), 'structure' => $data->eStructure['name']]);
	$t->canonical = \structure\StructureUi::urlConnected('/financialYear/:reclose', $data->eStructure).'&id='.$data->e['id'];

	$t->mainTitle = new \financialYear\FinancialYearUi()->getRecloseTitle($data->eStructure, $data->e);

	echo new \financialYear\FinancialYearUi()->reclose($data->eStructure, $data->e, $data->checks, $data->summary);

});

new AdaptativeView('closeCashReceipts', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = $data->isReclose
		? s("Refermer l'année {year} de {structure}", ['year' => \financialYear\FinancialYearUi::getYear($data->e), 'structure' => $data->eStructure['name']])
		: s("Clôturer l'année {year} de {structure}", ['year' => \financialYear\FinancialYearUi::getYear($data->e), 'structure' => $data->eStructure['name']]);
	$t->canonical = \structure\StructureUi::urlConnected($data->isReclose ? '/financialYear/:reclose' : '/financialYear/:close', $data->eStructure).'&id='.$data->e['id'];

	$t->mainTitle = new \financialYear\FinancialYearUi()->getCloseCashReceiptsTitle($data->eStructure, $data->e, $data->isReclose);

	echo new \financialYear\FinancialYearUi()->closeCashReceipts($data->eStructure, $data->e, $data->isReclose, $data->checks, $data->summary, $data->hasVat, $data->bookYears, $data->hasCashArchive, $data->hasSellingArchive, $data->closeLock);

});

new AdaptativeView('open', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Ouvrir l'exercice comptable {year} de {structure}", ['year' => \financialYear\FinancialYearUi::getYear($data->e), 'structure' => $data->eStructure['name']]);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/financialYear/:open';

	$t->mainTitle = new \financialYear\FinancialYearUi()->getOpenTitle($data->eStructure, $data->e);

	// La page est validée par acceptOpen(), qui exige un exercice précédent clos quand il en existe
	// un : le cas « exercice précédent non clôturé » n'atteint jamais cette vue.
	if($data->eFinancialYearPrevious->empty()) {

		echo new \financialYear\FinancialYearUi()->openWithoutPrevious($data->eStructure, $data->e);

	} else {

		echo new \financialYear\FinancialYearUi()->open(
			$data->eStructure,
			$data->e,
			$data->eFinancialYearPrevious,
			$data->cOperation,
			$data->cOperationResult,
			$data->cJournalCode,
			$data->ccOperationReversed,
			$data->accrualCarried,
			$data->result,
			$data->summary,
			$data->entryGroups,
			$data->entryTotals,
			$data->entryMissing,
			$data->entryMissingRules,
			$data->isFirstReal,
			$data->entryOverdrafts,
		);

	}
});

new AdaptativeView('close', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Clôturer l'exercice comptable {year} de {structure}", ['year' => \financialYear\FinancialYearUi::getYear($data->e), 'structure' => $data->eStructure['name']]);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/financialYear/:close?id='.$data->e['id'];

	$t->mainTitle = new \financialYear\FinancialYearUi()->getCloseTitle($data->eStructure, $data->e, $data->isReviewOpen, $data->question);

	echo new \financialYear\FinancialYearUi()->close(
		$data->eStructure,
		$data->e,
		$data->cAssetGrant,
		$data->cAsset,
		$data->accountsToSettle,
		$data->checks,
		$data->summary,
		$data->isSimulation,
		$data->tab,
		$data->checkRequested,
		$data->closeLock,
	);

});

new AdaptativeView('closeHasVatGate', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = $data->e->isCashReceipts()
		? s("Clôturer l'année {year} de {structure}", ['year' => \financialYear\FinancialYearUi::getYear($data->e), 'structure' => $data->eStructure['name']])
		: s("Clôturer l'exercice comptable {year} de {structure}", ['year' => \financialYear\FinancialYearUi::getYear($data->e), 'structure' => $data->eStructure['name']]);

	$t->mainTitle = new \financialYear\FinancialYearUi()->getCloseTitle($data->eStructure, $data->e);

	echo new \financialYear\HasVatUi()->getGate($data->eStructure, $data->eFinancialYearHasVat, $data->eConfiguration, $data->gesture, $data->isHasVatWritable);

});

// Les trois cellules de la colonne de l'exercice : le montant saisi, celui qui s'en déduit, et le libellé, qui porte
// le préremplissage quand la case revient vide. outerHtml analyse le HTML reçu hors de tout tableau (DOMParser,
// lime.js) et un <td> n'y survit pas : chaque cellule se remplace donc par son contenu.
new JsonView('doUpdateDebtBeyondOneYear', function($data, AjaxTemplate $t) {

	$ui = new \overview\BalanceSheetModelUi();

	$t->qs('#overview-sheet-debt-label')->innerHtml($ui->getDebtBeyondLabel($data->eStructure, $data->debtTermCurrent));
	$t->qs('#overview-sheet-debt-beyond')->innerHtml($ui->getDebtBeyondCell($data->eStructure, $data->e, $data->debtTermCurrent, $data->isDebtBeyondOneYearEditable));
	$t->qs('#overview-sheet-debt-below')->innerHtml($ui->getDebtBelowCell($data->debtTermCurrent));

});

// La sélection des FNP et FAE, relue par le serveur : la ligne de total, l'écriture et la marge du
// point se remplacent, et une ligne de saisie vide se pose devant le bouton d'ajout.
// Les instructions outerHtml et insertAdjacentHtml analysent le HTML reçu hors de tout tableau
// (DOMParser, lime.js) : un <tr> n'y survit pas. La ligne de total se remplace donc par son contenu,
// et la ligne de saisie s'insère par le JS du package, dans le tableau.
new JsonView('accrualEntry', function($data, AjaxTemplate $t) {

	$ui = new \financialYear\ClosingAccrualUi();

	if($data->isAdding) {
		$t->js()->eval('FinancialYearReconciliation.insertManual('.json_encode($ui->getManualInsertId($data->check, $data->family)).', '.json_encode($ui->getManualRow($data->check, $data->index, ['family' => $data->family])).')');
	}

	// Seuls les groupes saisis à la main changent de total sous un aperçu : ceux des pièces trouvées
	// restent les mêmes quelle que soit la sélection. Case de tête et compteur suivent en JS.
	$groups = ($data->check['groups'] === []) ? [] : [\financialYear\ClosingAccrualLib::GROUP_SUPPLIER_MANUAL, \financialYear\ClosingAccrualLib::GROUP_CUSTOMER_MANUAL];

	foreach($groups as $group) {

		$t->qs('#'.$ui->getBlockId().'-group-'.$group.'-amount')->innerHtml(\util\TextUi::money($data->check['groups'][$group]['amountIncludingVat']));

	}

	$t->qs('#'.$ui->getBlockId().'-total')->innerHtml($ui->getTotalCells($data->e, $data->check));
	$t->qs('#'.$ui->getBlockId().'-entry')->outerHtml($ui->entryForClosing($data->eStructure, $data->e, $data->check, showWritten: FALSE));
	$t->qs('#financial-year-check-amount-accrual')->outerHtml(new \financialYear\FinancialYearUi()->getCheckAmount($data->check));

});

new JsonView('saleBreakdownEntry', function($data, AjaxTemplate $t) {

	$ui = new \financialYear\ClosingSaleBreakdownUi();

	$t->qs('#'.$ui->getBlockId().'-total')->innerHtml($ui->getTotalCells($data->e, $data->check));
	$t->qs('#'.$ui->getBlockId().'-remaining')->outerHtml($ui->getRemainingNotice($data->check));
	$t->qs('#'.$ui->getBlockId().'-entry')->outerHtml($ui->entryForClosing($data->eStructure, $data->e, $data->check, showWritten: FALSE));

});

new JsonView('privateShareEntry', function($data, AjaxTemplate $t) {

	$ui = new \financialYear\ClosingPrivateShareUi();

	$t->qs('#'.$ui->getBlockId().'-over')->outerHtml($ui->getOverNotice($data->check));
	$t->qs('#'.$ui->getBlockId().'-entry')->outerHtml($ui->entryForClosing($data->eStructure, $data->e, $data->check, showWritten: FALSE));

});

// La sélection des CCA et PCA, de même. Une ligne saisie que le serveur a complétée se remplace
// entière, par le JS du package pour la même raison, et la main passe à son premier champ vide.
new JsonView('deferralEntry', function($data, AjaxTemplate $t) {

	$ui = new \financialYear\ClosingDeferralUi();

	if($data->isAdding) {
		$t->js()->eval('FinancialYearReconciliation.insertManual('.json_encode($ui->getAddId($data->family)).', '.json_encode($ui->getManualRow($data->e, $data->index, $data->family)).')');
	}

	foreach($data->manualRows as $index => $row) {
		$t->js()->eval('FinancialYearReconciliation.fillManual('.json_encode($ui->getBlockId()).', '.$index.', '.json_encode($ui->getManualRow($data->e, $index, $row['family'], $row)).')');
	}

	$t->qs('#'.$ui->getBlockId().'-total')->innerHtml($ui->getTotalCells($data->e, $data->check));
	$t->qs('#'.$ui->getBlockId().'-entry')->outerHtml($ui->entryForClosing($data->eStructure, $data->e, $data->check, showWritten: FALSE));
	$t->qs('#financial-year-check-amount-deferral')->outerHtml(new \financialYear\FinancialYearUi()->getCheckAmount($data->check));

});

new AdaptativeView('update', function($data, PanelTemplate $t) {

	return new \financialYear\FinancialYearUi()->update($data->eStructure, $data->e);

});

new AdaptativeView('updateVat', function($data, PanelTemplate $t) {

	return new \financialYear\FinancialYearUi()->updateVat($data->eStructure, $data->e);

});

// Ce qui dépend des valeurs saisies sur l'écran d'ouverture qui suit un livre : le verdict, ce que chaque ligne écrit,
// la tête de chaque rubrique, la TVA dans son sens et sa rubrique, le compte de l'exploitant, les totaux et le bloc
// de ce que l'ouverture enregistrera, qui signale un découvert. Une
// instruction outerHtml sur un <tr> ou un <tbody> l'analyserait hors de tout tableau, où il ne survit pas : les
// cellules et les corps de tableau se remplissent, et la ligne de la TVA, dont les champs gardent leur saisie, se
// déplace sans se réécrire.
$recountEntryBalance = function(AjaxTemplate $t, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearPrevious, array $preview, bool $isFirstReal): void {

	$ui = new \financialYear\EntryBalanceUi();
	$form = new \util\FormUi();

	$t->qs('#financial-year-open-verdict')->outerHtml(new \financialYear\FinancialYearUi()->openVerdict($eFinancialYear, $eFinancialYearPrevious, $preview['summary'], $preview['missing'], $preview['rules']));
	$t->qs('#financial-year-open-weigh')->innerHtml(new \financialYear\FinancialYearUi()->openWeigh($eFinancialYear, $preview['overdrafts']));

	foreach($preview['groups'] as $rule => $group) {

		$groupId = $ui->getGroupId($rule);

		$t->qs('#'.$groupId.'-head')->innerHtml($ui->getGroupHead($rule, $group, $eFinancialYearPrevious, 0.0));

		if($ui->isGroupHidden($rule, $group)) {
			$t->qsa('#'.$groupId.'-head, #'.$groupId.'-rows')->addClass('hide');
		} else {
			$t->qsa('#'.$groupId.'-head, #'.$groupId.'-rows')->removeClass('hide');
		}

		if($rule === \financialYear\EntryBalanceLib::RULE_OWNER) {
			$t->qs('#'.$groupId.'-rows')->innerHtml($ui->getGroupRows($form, $group['cOperation'], $eFinancialYear, $eFinancialYearPrevious, $isFirstReal));
			continue;
		}

		foreach($group['cOperation'] as $eOperation) {

			if($eOperation['entryKey'] === NULL) {
				continue;
			}

			$id = $ui->getRowId($eOperation['entryKey']);

			$t->qs('#'.$id.'-debit')->innerHtml($ui->getWritten($eOperation, \journal\Operation::DEBIT));
			$t->qs('#'.$id.'-credit')->innerHtml($ui->getWritten($eOperation, \journal\Operation::CREDIT));

			if($eOperation['entryRule'] === \financialYear\EntryBalanceLib::RULE_VAT) {
				$t->qs('#'.$id.'-account')->innerHtml($ui->getAccount($eOperation));
				$t->js()->eval('FinancialYear.placeEntryBalanceRow('.json_encode('#'.$id.'-row').', '.json_encode('#'.$groupId.'-rows').')');
			}

		}

	}

	$t->qs('#'.$ui->getRowId(\financialYear\EntryBalanceLib::KEY_STOCK_NEW).'-debit')->innerHtml($ui->getStockNew($preview['groups'][\financialYear\EntryBalanceLib::RULE_STOCK]['stockNew']));
	$t->qs('#entry-balance-totals')->innerHtml($preview['totals'] === NULL ? '' : $ui->getTotals($preview['totals']));

	// Une saisie jugée l'est sur tous ses champs : ses refus remplacent tous ceux qu'affiche l'écran. Pas d'instruction
	// errors : la requête du recompte n'a pas le formulaire pour contexte (FinancialYear.countEntryBalance()), et ses
	// refus tomberaient dans le bandeau au lieu de leur champ.
	if($preview['isJudged']) {
		$t->js()->eval('FinancialYear.showEntryBalanceErrors('.json_encode($preview['fw']->format(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP).')');
	}

};

new AdaptativeView('entryBalanceDuration', function($data, PanelTemplate $t) {

	return new \financialYear\EntryBalanceUi()->getDurationPanel($data->e, $data->eAsset, $data->duration, $data->isFirstReal);

});

// La ligne du bien, recalculée : seuls son libellé et sa valeur retenue changent, puis ce qui en dépend.
new JsonView('doEntryBalanceDuration', function($data, AjaxTemplate $t) use($recountEntryBalance) {

	$ui = new \financialYear\EntryBalanceUi();
	$id = $ui->getRowId($data->eOperation['entryKey']);

	$t->js()->closePanel('#panel-entry-balance-duration');
	$t->qs('#'.$id.'-subject')->innerHtml($ui->getSubject($data->eOperation, $data->e, $data->isFirstReal));
	$t->qs('#'.$id.'-retained')->innerHtml($ui->getRetainedContent(new \util\FormUi(), $data->eOperation, $data->e, $data->isFirstReal));
	$recountEntryBalance($t, $data->e, $data->eFinancialYearPrevious, $data->entryPreview, $data->isFirstReal);

});

new JsonView('doEntryBalanceMissing', function($data, AjaxTemplate $t) use($recountEntryBalance) {

	$recountEntryBalance($t, $data->e, $data->eFinancialYearPrevious, $data->entryPreview, $data->isFirstReal);

});

?>
