<?php
new AdaptativeView('/@/banque/operations', function($data, StructureTemplate $t) {

	$t->nav = 'bank';

	$t->title = s("Les opérations bancaires de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlBankOperations( $data->eStructure);

	if(
		$data->eBankAccount->notEmpty() and
		$data->isStart === FALSE
	) {

		// Le compte de l'onglet et non celui de la liste, vide quand elle les mêle tous : la boîte y lit ses
		// suggestions de mois
		$omnibox = new \bank\CashflowOmniboxUi()->get(
			$data->eStructure,
			$data->omniboxContext,
			$data->omniboxFilters,
			$data->eBankAccount,
			$data->eCashflowSelected,
			$data->eImport,
			$data->nCashflow,
			$data->idsReason
		);

	} else {
		$omnibox = '';
	}

	$t->mainTitle = new \account\HeaderUi()->getHeader($data->eBankAccountShown, $data->cBankAccount, $data->canImportFromHeader, $data->isStart, $omnibox);

	echo new \account\HeaderUi()->getAccountTabs($data->eBankAccountShown, $data->cBankAccount);

	if($data->cBankAccount->notEmpty()) {
		// Un compte sans opération n'a pas de relevé à télécharger
		$hasDownload = ($data->eBankAccountShown->notEmpty() and $data->isStart === FALSE and $data->ePaymentPending->empty());
		echo new \account\HeaderUi()->getRecord($data->eBankAccountShown, $data->cBankAccount->count() > 1, $hasDownload, $data->cCashflow->notEmpty());
	}

	echo new \bank\CashflowUi()->getPendingPaymentHeader($data->eStructure, $data->ePaymentPending, $data->month);

	if($data->eStructure->conf(\structure\Feature::class)['hasEnableBanking'] and GET('start-success') === 'EnableBanking::connected') {

		$start = '<p>'.s("À partir de maintenant, vos opérations bancaires seront importées automatiquement chaque matin.").'<br/>'.s("Vous pouvez également réaliser des mises à jour manuelles n'importe quand.").'</p>';

		if($data->openingBalanceConnected !== NULL) {
			$start .= new \bank\BankAccountUi()->getOpeningConnected($data->eStructure, $data->eBankAccountShown, $data->openingBalanceConnected);
		}

		echo \main\DesignUi::getStartPoster(
			title: s("Votre compte bancaire est bien connecté sur {siteName} !"),
			content: $start
		);

	}

	echo new \bank\CashflowUi()->showWaitingImports($data->eStructure, $data->cImportWaiting);

	echo '<div id="bank-cashflow-reading">'.new \bank\CashflowUi()->getImportReading($data->eStructure, $data->eBankAccountShown).'</div>';

	echo new \bank\CashflowUi()->getReconciliateInfo($data->eStructure, $data->eImportCurrent);

	echo new \bank\CashflowUi()->getSummarize($data->eStructure, $data->eBankAccountShown, $data->nSuggestion, $data->cCashflow->notEmpty(), $data->showImportBanner);

	if($data->cBankAccount->empty()) {

		echo new \bank\BankAccountUi()->getStart($data->eStructure, $data->eStructure['eFinancialYear'], $data->canCreateBankAccount);
		return;
	}

	echo new \bank\CashflowUi()->list($data->eStructure, $data->cCashflow, $data->eBankAccountShown, $data->eImport, $data->search, $data->isStart, $data->canImport, $data->eStructure['cFinancialYear'], $data->ePaymentPending, $data->month, $data->hasLettering, $data->gaps, $data->amountToJustify, $data->nCashflow, $data->origin, $data->canConnect);
	echo \util\TextUi::pagination($data->page, $data->nPage);

});

new AdaptativeView('/@/banque/operation/{id}', function($data, StructureTemplate $t) {

	$t->nav = 'bank';

	$t->title = s("{cashflow} de {structure}", ['cashflow' => \bank\CashflowUi::getTitle($data->e), 'structure' => $data->eStructure['name']]);
	$t->canonical = \bank\CashflowUi::url($data->e);

	// Le titre dit ce qu'est la page, comme celle d'une écriture comptable : le nom de l'opération se lit dans sa fiche
	$t->mainTitle = \main\DesignUi::getPageHeader(s("Opération bancaire"), back: $data->eProofOrigin->notEmpty() ? \proof\ProofUi::urlOrigin($data->eProofOrigin) : \structure\StructureUi::urlBankOperations($data->eStructure));

	echo new \bank\CashflowUi()->getRead($data->eStructure, $data->e);

});

new AdaptativeView('cash', function($data, PanelTemplate $t) {

	return new \bank\CashflowUi()->getCash(
		$data->eStructure,
		$data->e,
		$data->cRegister,
		$data->cCashMatch
	);

});

new AdaptativeView('wallet', function($data, PanelTemplate $t) {

	return new \bank\CashflowUi()->getWallet(
		$data->eStructure,
		$data->e
	);

});

new AdaptativeView('allocate', function($data, PanelTemplate $t) {

	return new \bank\CashflowUi()->getAllocate(
		$data->eStructure,
		$data->eStructure['eFinancialYear'],
		$data->e,
		$data->cPaymentMethod,
		$data->cJournalCode,
		$data->hasVat,
		$data->cAccount,
		$data->cCashflowGroup,
		$data->amount,
		$data->nCashflowDiscarded,
		$data->nextDocument,
		$data->restrictsIntracomGoods,
		$data->ePatternSelected,
		$data->cPatternOperation,
		$data->patternOverflow,
		$data->ePatternSuggested,
		$data->suggestionReason,
		$data->withoutProof,
		$data->proofWriting,
		$data->cProof,
		$data->isCommon,
		$data->loanDue,
		$data->eJournalCode,
	);

});

new AdaptativeView('updateProofStatus', function($data, PanelTemplate $t) {
	return new \proof\ProofUi()->updateProofStatus($data->e);
});

new AdaptativeView('deAllocate', function($data, PanelTemplate $t) {

	return new \bank\CashflowUi()->getDeallocate(
		$data->eStructure,
		$data->e,
		$data->cOperation,
		$data->eInvoice,
		$data->action,
		$data->cCashflowOther,
	);

});

new JsonView('addAllocate', function($data, AjaxTemplate $t) {

	$t->qs('.operation-create-several-container')->setAttribute('data-columns', $data->index + 1);
	$t->qs('.operation-create-several-container')->setAttribute('style', '--columns-number:'.$data->index + 1);

	$t->qs('.operation-create[data-index="'.($data->index - 1).'"]')->insertAdjacentHtml('afterend', new \bank\CashflowUi()->addAllocate(
		$data->eOperation, $data->eStructure['eFinancialYear'], $data->e, $data->index, cPaymentMethod: $data->cPaymentMethod, hasVat: $data->hasVat, restrictsIntracomGoods: $data->restrictsIntracomGoods));
	$t->qs('.operation-create-tabs .tabs-item')->innerHtml(\journal\OperationWriteUi::getCreateTabs($data->eStructure['eFinancialYear'], $data->index + 1, $data->index));
	$t->js()->eval('Operation.refreshTabs()');
	$t->qs('#add-operation')->setAttribute('post-index', $data->index + 1);
	$t->js()->eval('Cashflow.updateNewOperationLine('.$data->index.')');
	$t->js()->eval('Operation.showOrHideDeleteOperation()');

});

new JsonView('selectPattern', function($data, AjaxTemplate $t) {

	$form = new \util\FormUi();
	$form->open('bank-cashflow-allocate');

	$index = $data->patternNext;
	$columns = $index + $data->cPatternOperation->count();

	foreach($data->patternRemove as $removed) {
		$t->qsa('#operation-create-list .operation-create[data-index="'.$removed.'"]')->remove();
	}

	foreach($data->cPatternOperation as $eOperation) {

		if($data->isAssociate) {
			$eOperation['accountPlaceholder'] = new \proof\ProofUi()->getAssociatePlaceholder($data->eThirdParty, $data->eAccount, $data->nextClass);
		}

		$defaultValues = $eOperation->getArrayCopy() + [
			'date' => $data->cCashflowGroup->last()['date'],
			'type' => $data->e['type'],
			'description' => $data->e->getMemo(),
		];

		$anchor = ($index === 0)
			? '#operation-create-list .operation-create-headers'
			: '#operation-create-list .operation-create[data-index="'.($index - 1).'"]';

		$t->qs($anchor)->insertAdjacentHtml('afterend', \journal\OperationWriteUi::getFieldsCreateGrid(
			$form, $eOperation, $data->e, $data->eStructure['eFinancialYear'], '['.$index.']',
			$defaultValues, $data->isAssociate ? ['accountNumber', 'accountLabel', 'thirdParty'] : [], $data->cPaymentMethod, $data->hasVat, $data->restrictsIntracomGoods
		));

		$index++;

	}

	$t->qs('#operation-create-list')->setAttribute('data-columns', $columns);
	$t->qs('#operation-create-list')->setAttribute('style', '--columns-number:'.$columns);
	$t->qs('.operation-create-tabs .tabs-item')->innerHtml(\journal\OperationWriteUi::getCreateTabs($data->eStructure['eFinancialYear'], $columns, min($data->patternNext, $columns - 1)));
	$t->js()->eval('Operation.refreshTabs()');

	if($data->proofWriting !== NULL) {
		$t->qs('#proof-writing')->outerHtml(new \bank\CashflowUi()->getAllocateProof($form, $data->e, $data->proofWriting));
	}
	$t->qs('#add-operation')->setAttribute('post-index', $columns);

	$eThirdPartyFirst = $data->cPatternOperation->empty() ? new \thirdParty\ThirdParty() : $data->cPatternOperation->first()['thirdParty'];
	$thirdParty = $eThirdPartyFirst->notEmpty() ? $eThirdPartyFirst['id'] : '';
	$t->qs('#add-operation')->setAttribute('post-third-party', $thirdParty);

	// Le choix remplace la grille que l'échéance d'emprunt proposée avait remplie, quel qu'il soit
	$t->qsa('#pattern-choice-context .form-info:has(#loan-due)')->remove();

	// La suggestion n'a plus lieu d'être une fois qu'une trame ou une opération similaire est retenue :
	// le champ porte son nom, la ligne du dessous répéterait la même chose.
	if($data->ePatternSelected->notEmpty() or $data->eCashflowSimilar->notEmpty()) {
		$t->qsa('#pattern-suggestion')->remove();
	}

	// Appelé à chaque choix, même sans journal à poser : c'est ce qui retire celui du choix précédent
	$t->js()->eval('JournalPattern.spreadJournal('.json_encode($data->eJournalCode->notEmpty() ? (string)$data->eJournalCode['id'] : '').')');

	if($data->ePatternSelected->notEmpty()) {
		$applied = $data->ePatternSelected['name'];
	} else if($data->eCashflowSimilar->notEmpty()) {
		$applied = \journal\PatternUi::getSimilarName($data->eCashflowSimilar);
	} else {
		$applied = '';
	}

	$t->qs('#pattern-choice')->setAttribute('data-pattern-applied', $applied);
	$t->qs('#pattern-choice')->setAttribute('data-pattern-applied-id', $data->ePatternSelected->notEmpty() ? $data->ePatternSelected['id'] : '');

	$t->qsa('#bank-cashflow-allocate [name="pattern"]')->remove();

	if($data->ePatternSelected->notEmpty()) {
		$t->qs('#pattern-choice-context')->insertAdjacentHtml('beforeend', $form->hidden('pattern', $data->ePatternSelected));
	}

	$t->js()->eval('JournalPattern.spreadDocument('.json_encode((string)($data->ePatternSelected['document'] ?? '')).')');
	$t->js()->eval('Operation.showOrHideDeleteOperation()');
	$t->js()->eval('OperationAmount.refreshBalance()');
	$t->js()->eval('Operation.toggleAssetRow()');

});

new JsonView('selectWithoutProofUpdate', function($data, AjaxTemplate $t) {

	$form = new \util\FormUi();
	$form->open('journal-operation-update');

	$defaultValues = $data->eOperation->getArrayCopy() + [
		'date' => $data->e['date'],
	];

	$t->qs('#operation-update-list .operation-create[data-index="0"]')->outerHtml(\journal\OperationWriteUi::getFieldsCreateGrid(
		$form, $data->eOperation, $data->e, $data->eFinancialYear, '[0]',
		$defaultValues, [], $data->cPaymentMethod, $data->hasVat, $data->restrictsIntracomGoods
	));

	$t->js()->eval('Operation.refreshTabs()');
	$t->js()->eval('Operation.showOrHideDeleteOperation()');
	$t->js()->eval('OperationAmount.refreshBalance()');
	$t->js()->eval('Operation.toggleAssetRow()');

});

new AdaptativeView('attach', function($data, PanelTemplate $t) {

	return new \bank\CashflowUi()->getAttach($data->eStructure, $data->e, $data->eThirdParty, $data->tip);

});

new JsonView('calculateAttach', function($data, AjaxTemplate $t) {

	if($data->cOperation->count() === 0) {

		$t->qs('#cashflow-attach-information')->innerHtml('');
		$t->qs('[data-field="totalAmount"]')->innerHtml(\util\TextUi::money(0));
		$t->qs('#cashflow-operations')->addClass('hide');

	} else {

		// Total des écritures autres que 512
		$cOperationOther = $data->cOperation->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS) === FALSE);
		$totalOther = round($cOperationOther->sum(fn($e) => $e['type'] === \journal\Operation::CREDIT ? -1 * $e['amount'] : $e['amount']), 2);

		// Total des écritures de banque
		$cOperationBank = $data->cOperation->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS));
		$totalBank = round($cOperationBank->sum(fn($e) => $e['type'] === \journal\Operation::CREDIT ? -1 * $e['amount'] : $e['amount']), 2);

		$amountCashflow = round($data->e['amount'], 2);
		if($amountCashflow + $totalBank === (-1) * $totalOther) {

			if($totalBank === 0.0) {

				$t->qs('#cashflow-attach-information')->innerHtml(\main\DesignUi::getCallout('success', s("Vos écritures sont équilibrées.")));

			} else {

				$t->qs('#cashflow-attach-information')->innerHtml(\main\DesignUi::getCallout('success', s("Vous équilibrez ainsi les écritures précédentes !")));

			}

		} else if($data->isAttachAccepted) {

			$t->qs('#cashflow-attach-information')->innerHtml(\main\DesignUi::getCallout('warning', s("Les montants ne sont pas équilibrés, mais vous pourrez quand même valider.")));

		} else {

			$t->qs('#cashflow-attach-information')->innerHtml(\main\DesignUi::getCallout('warning', s("Les montants ne sont pas équilibrés.")));

		}

		$amount = 0;
		foreach($data->cOperationSelected as $eOperation) {
			$amount += $eOperation['type'] === \journal\Operation::DEBIT ? -1 * $eOperation['amount'] : $eOperation['amount'];
			foreach($eOperation['cOperationHash'] as $eOperationHash) {
				if($eOperationHash->is($eOperation) === FALSE) {
					$amount += $eOperationHash['type'] === \journal\Operation::DEBIT ?  -1 * $eOperationHash['amount'] : $eOperationHash['amount'];
				}
			}
		}
		$amount = round($amount, 2);

		$t->qs('[data-field="totalAmount"]')->innerHtml(\util\TextUi::money(abs($amount)));

		$t->qs('div[data-operations]')->innerHtml(new \bank\CashflowUi()->getSelectedOperationsTableForAttachement($data->e, $data->eStructure['eFinancialYear']->isCashReceipts(), $data->cOperationSelected));

	}

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$t->push('results', new \bank\CashflowOmniboxUi()->getSuggestions(
		$data->eStructure,
		$data->omniboxContext,
		$data->omniboxFilters,
		$data->months,
		$data->query
	));

});
?>
