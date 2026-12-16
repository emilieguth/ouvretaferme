<?php
new AdaptativeView(['/@/journal/livre-journal', '/journal/livre-journal'], function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'operations';

	$t->title = $data->eStructure['eFinancialYear']->isCashReceipts() ?
		s("Les recettes et dépenses de {value}", $data->eStructure['name']) :
		s("Le livre journal de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlJournal($data->eStructure).'/livre-journal';

	$omnibox = '';

	if(
		$data->eStructure['eFinancialYear']->notEmpty() and
		$data->isFinancialYearEmpty === FALSE
	) {
		$omnibox = new \journal\JournalUi()->getOmnibox(
			eStructure: $data->eStructure,
			eFinancialYear: $data->eStructure['eFinancialYear'],
			context: $data->omniboxContext,
			filters: $data->omniboxFilters,
			eThirdParty: $data->eThirdParty,
			eCashflow: $data->eCashflow,
			cPaymentMethod: $data->cPaymentMethod,
			count: $data->nOperationSearch,
			criteriaExcluded: $data->criteriaExcluded,
		);
	}

	if($data->bookSection !== NULL) {
		$download = new \journal\CashReceiptsBookUi()->getDownload($data->eStructure, $data->eStructure['eFinancialYear'], $data->omniboxContext, $data->omniboxFilters);
	} else if($data->canDownloadGeneral) {
		$download = new \journal\CashReceiptsBookUi()->getDownload($data->eStructure, $data->eStructure['eFinancialYear'], $data->omniboxContext, $data->omniboxFilters, general: TRUE);
	} else {
		$download = '';
	}

	$t->mainTitle = new \journal\JournalUi()->getJournalTitle($data->eStructure, $data->selectedJournalCode, $data->canCreateOperationInHeader, $omnibox, $download, $data->eProofOrigin);

	$selectedJournalCode = $data->selectedJournalCode;

	$nGroup = $data->unbalanced ? count(array_unique($data->cOperation->getColumn('hash'))) : 0;

	echo '<div id="journals"';
		if($data->eOperationRequested->notEmpty()) {
			echo ' onrender="Operation.open('.$data->eOperationRequested['id'].');"';
		}
	echo '>';

		echo new \journal\JournalUi()->getJournalTabs($data->eStructure, $data->search, $selectedJournalCode, $data->cJournalCode, $data->hasVat);

		echo new \bank\BankAccountUi()->getAccountNumberMissing($data->eStructure, $data->cBankAccountUnnumbered);

		if(GET('financialYear') === '0') {
			echo '<div class="util-block-info">'.($data->eStructure['eFinancialYear']->isCashReceipts() ?
				s("Vous visualisez actuellement les écritures <b>de toutes les années</b>. Certaines actions ne sont donc <b>pas</b> disponibles.") :
				s("Vous visualisez actuellement les écritures comptables <b>tous exercices confondus</b>. Certaines actions ne sont donc <b>pas</b> disponibles.")
			).'</div>';
		}

		$displayTotal = empty($selectedJournalCode) === FALSE;

		if($data->nUnbalanced > 0 and $data->unbalanced === FALSE) {

			echo '<div class="util-block-warning mt-1">';
				echo '<p>'.p(
					"Attention, <b>{value}</b> groupe d'écritures n'est pas équilibré !<link>voir les écritures déséquilibrées</link><br />",
					"Attention, <b>{value}</b> groupes d'écritures ne sont pas équilibrés !<link>voir les écritures déséquilibrées</link><br />",
					$data->nUnbalanced,
					['link' => '<a href="'.\structure\StructureUi::urlJournal($data->eStructure).'/livre-journal?unbalanced=1" class="btn btn-outline-primary btn-xs ml-1">']
				).'</p>';
			 echo '</div>';
			$displayTotal = TRUE;

		}

		if($data->bookSection !== NULL) {

			echo '<div class="tab-panel selected" data-tab="journal-'.$data->bookSection.'">';
				echo new \journal\CashReceiptsBookUi()->getSummary($data->bookSummary, $data->hasVat);
				echo new \journal\CashReceiptsBookUi()->getSection($data->eStructure, $data->book, $data->bookSection, $data->hasVat, $data->bookSearched);
			echo '</div>';

		} else if($data->unbalanced and $nGroup === 0) {

			echo \main\DesignUi::getCallout('success', s("Toutes vos écritures sont équilibrées !<br />"));

		} else if($data->isJournalEmpty) {

			echo '<div class="tab-panel selected" data-tab="journal'.($selectedJournalCode === NULL ? '' : '-'.$selectedJournalCode).'">';
			echo match($selectedJournalCode) {
				'vat-buy', 'vat-sell' => new \journal\VatUi()->getEmpty(),
				default => new \journal\JournalUi()->getEmpty($data->eStructure['eFinancialYear'], $selectedJournalCode, $data->canCreateOperation),
			};
			echo '</div>';

		} else {

			switch($selectedJournalCode) {

				case NULL:
					echo '<div class="tab-panel selected" data-tab="journal">';
					echo new \journal\JournalUi()->list($data->eStructure, NULL, $data->cOperation, $data->eStructure['eFinancialYear'], $data->search, displayTotal: $data->search->notEmpty(['ids']) and ((int)$data->nPage === 1 or $data->nPage === NULL), batch: TRUE, proofTags: $data->eStructure->canProof());
					echo '</div>';
					break;

				case 'vat-buy':
					echo '<div class="tab-panel selected" data-tab="journal-'.$selectedJournalCode.'">';
					echo new \journal\VatUi()->getTableContainer($data->eStructure, $data->operationsVat['buy'], $data->search);
					echo '</div>';
					break;

				case  'vat-sell':
					echo '<div class="tab-panel selected" data-tab="journal-'.$selectedJournalCode.'">';
					echo new \journal\VatUi()->getTableContainer($data->eStructure, $data->operationsVat['sell'], $data->search);
					echo '</div>';
					break;

				default:
					echo '<div class="tab-panel selected" data-tab="journal-'.$selectedJournalCode.'">';
					echo new \journal\JournalUi()->list($data->eStructure, $selectedJournalCode, $data->cOperation, $data->eStructure['eFinancialYear'], $data->search, displayTotal: $displayTotal, batch: TRUE, proofTags: $data->eStructure->canProof());
					echo '</div>';
					break;

			}
		}

	echo '</div>';

	if(isset($data->nPage)) {
		echo \util\TextUi::pagination($data->page, $data->nPage);
	}

	if($data->canCreateOperationAtEnd) {
		echo new \journal\JournalUi()->getCreateAtEnd($data->eStructure['eFinancialYear'], $data->selectedJournalCode);
	}

});

new AdaptativeView('attach', function($data, PanelTemplate $t) {

	return new \journal\OperationWriteUi()->getAttach($data->eStructure, $data->cOperation, $data->cOperationHash, $data->cCashflow, $data->amountLeft, $data->query, $data->tip);

});

new JsonView('queryCashflowForAttach', function($data, AjaxTemplate $t) {

	$t->qs('#operation-attach-cashflow [data-cashflow-list]')->innerHtml(
		\journal\OperationWriteUi::getAttachCashflowList($data->eStructure, $data->cCashflow, $data->selectedCashflowIds, $data->query)
	);

	$t->js()->eval('JournalOperationAttach.updateTotal()');

});

new JsonView('query', function($data, AjaxTemplate $t) {

	$t->push('results', new \journal\JournalUi()->getOmniboxSuggestions(
		$data->eStructure,
		$data->eFinancialYear,
		$data->omniboxContext,
		$data->omniboxFilters,
		$data->accountLabels,
		$data->cThirdParty,
		$data->cPaymentMethod,
		$data->nUnbalanced,
		$data->query,
		$data->criteriaExcluded
	));

});
