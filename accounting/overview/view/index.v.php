<?php
new AdaptativeView(\overview\AnalyzeLib::TAB_FINANCIAL_YEAR, function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = $data->eStructure['eFinancialYear']->isCashReceipts() ?
		s("L'année {year} de {structure}", ['year' => $data->eStructure['eFinancialYear']->getLabel(), 'structure' => $data->eStructure['name']]) :
		s("L'exercice comptable {year} de {structure}", ['year' => $data->eStructure['eFinancialYear']->getLabel(), 'structure' => $data->eStructure['name']]);
	$t->canonical = \structure\StructureUi::urlOverview($data->eStructure);

	$t->mainTitle = \main\DesignUi::getPageHeader(
		\overview\HeaderUi::getOverviewName($data->eFinancialYear),
		state: new \financialYear\FinancialYearUi()->getStatusBadge($data->eFinancialYear)
	);

	Asset::css('financialYear', 'financialYear.css');

	if($data->subscriptionClosed) {
		echo implode('', \structure\StructureUi::getObserverEntries('getClosedEntries', $data->eStructure, $data->subscriptionPage));
	}

	// Une seule bande de démarrage par écran : sur un exercice vide, celle de l'exercice porte l'offre
	if($data->hasHistoryOffer and $data->isFinancialYearStart === FALSE) {
		echo new \financialYear\FinancialYearUi()->getHistoryOffer($data->eStructure, $data->eAccountingHelp);
	}

	if($data->subscriptionClosed === FALSE) {
		echo new \taxReturn\TaxSystemChangeUi()->getFirstMicroReminder($data->eStructure, $data->eFinancialYear, $data->eFinancialYear['firstMicroReceivables']);
	}

	echo new \financialYear\FinancialYearUi()->view($data->eStructure, $data->eFinancialYear, $data->subscriptionClosed, $data->isFinancialYearStart, $data->closingTrial);
	echo new \financialYear\FinancialYearUi()->getCloseCashReceiptsBlock($data->eStructure, $data->eFinancialYear);

	if($data->subscriptionClosed === FALSE) {
		echo new \financialYear\FinancialYearUi()->getResultAllocationReminder($data->eStructure, $data->eFinancialYear);
	}

	echo new \financialYear\FinancialYearUi()->getOpeningAfterCashReceipts($data->eFinancialYear);

	if($data->isFinancialYearStart) {

		echo new \financialYear\FinancialYearUi()->getStart(
			$data->eStructure,
			$data->eFinancialYear,
			canOpen: $data->canOpenFinancialYear,
			canImportFec: $data->canImportFec,
			hasHistoryOffer: $data->hasHistoryOffer,
			eAccountingHelp: $data->eAccountingHelp
		);

		echo new \overview\ThresholdUi($data->eFinancialYear->isCashReceipts())->getList($data->eFinancialYear['thresholds'], $data->eFinancialYear['canWriteIncome'], $data->eFinancialYear['canWriteStartedAt']);

	} else if($data->isFinancialYearEmpty) {

		echo new \financialYear\FinancialYearUi()->getEmpty($data->eFinancialYear->isCashReceipts());

		echo new \overview\ThresholdUi($data->eFinancialYear->isCashReceipts())->getList($data->eFinancialYear['thresholds'], $data->eFinancialYear['canWriteIncome'], $data->eFinancialYear['canWriteStartedAt']);

	} else {

		// Les chiffres en tête : on arrive ici pour savoir où on en est, aller chercher un PDF précis est
		// une démarche délibérée pour laquelle on descend volontiers.
		//
		// Au livre des recettes, les soldes intermédiaires de gestion sont tous nuls : ils reposent sur une
		// ventilation fine des comptes que le régime ne saisit pas. On les remplace par les recettes et les
		// dépenses, qui sont ce que ce régime a réellement à montrer. Les graphiques mensuels, eux, restent :
		// getMonthlyResult() y lit les recettes du livre, les mêmes que les tuiles.
		if($data->cashReceipts !== NULL) {
			echo new \financialYear\FinancialYearUi()->cashReceipts($data->eFinancialYear, $data->cashReceipts, $data->hasVat);
		} else if($data->hasFigures) {
			echo new \overview\AnalysisUi()->getResults($data->metrics, $data->eFinancialYearComparison);
		}

		$declarations = '';

		if($data->subscriptionClosed === FALSE and $data->eStructure->canObserveAccounting() and $data->eStructure->conf()['hasVat']) {

			if($data->hasVatSettings === FALSE) {
				$declarations .= new \vat\VatUi()->getVatSettingsStep($data->eStructure, $data->eStructure['eFinancialYear']);
			} else if($data->eStructure->isLegalInfo() === FALSE) {
				$declarations .= new \vat\VatUi()->getLegalStep($data->eStructure);
			} else {
				$declarations .= new \vat\VatUi()->list($data->eStructure, $data->allPeriods, $data->cDeclaration, $data->eFinancialYearVatToConfirm);
			}

		}

		if(
			$data->ancillaryState === \taxReturn\TaxReturnLib::ANCILLARY_CORPORATE_TAX and
			$data->hasTaxReturn === FALSE
		) {
			$declarations .= new \taxReturn\TaxReturnUi()->getAncillaryCorporateSummary($data->eFinancialYear, $data->ancillaryForm);
		} else if($data->hasTaxReturn) {
			$declarations .= new \taxReturn\TaxReturnUi()->getCard($data->eStructure, $data->eFinancialYear, $data->taxReturnForm, $data->taxReturnBlocking, $data->ancillaryState);
		} else if($data->hasTaxSystem) {
			$declarations .= new \taxReturn\TaxReturnUi()->getTaxSystem($data->eStructure, $data->eFinancialYear, $data->taxSystemForm, $data->realNormal, $data->eFinancialYear['canWriteIncome'], $data->eFinancialYear['canWriteStartedAt']);
		}

		$declarations .= new \overview\ThresholdUi($data->eFinancialYear->isCashReceipts())->getList($data->eFinancialYear['thresholds'], $data->eFinancialYear['canWriteIncome'], $data->eFinancialYear['canWriteStartedAt']);

		// Pendant l'exercice, les déclarations ont leurs échéances et passent avant les documents ; une fois
		// l'exercice clôturé, elles sont faites et ne se relisent qu'après eux (décidé le 2026-11-29).
		if($data->eFinancialYear->isClosed()) {
			echo new \financialYear\DocumentUi()->list($data->eStructure, $data->eFinancialYear, $data->subscriptionClosed, $data->eAccountingFile, $declarations);
		} else {
			echo $declarations;
			echo new \financialYear\DocumentUi()->list($data->eStructure, $data->eFinancialYear, $data->subscriptionClosed, $data->eAccountingFile);
		}

		if($data->cashReceipts !== NULL) {

			echo new \overview\AnalysisUi()->getMonthlyCharts(
				$data->monthly,
				$data->monthlyComparison,
				$data->eFinancialYear,
				$data->eFinancialYearComparison
			);

		} else if($data->hasFigures) {

			echo new \overview\AnalysisUi()->getCharts(
				$data->eStructure,
				$data->keyBalances,
				$data->keyBalancesComparison,
				$data->monthly,
				$data->monthlyComparison,
				$data->eFinancialYear,
				$data->eFinancialYearComparison,
				$data->townEntry
			);

		}

	}

});

new AdaptativeView(\overview\AnalyzeLib::TAB_SIG, function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Les soldes intermédiaires de gestion de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlOverview($data->eStructure, $data->fqn);

	$t->mainTitle = new \overview\HeaderUi()->getTitle(
		$data->eStructure,
		$data->view,
		$data->eFinancialYearDocument,
		count($data->values[$data->eStructure['eFinancialYear']['id']] ?? []) > 0,
		$data->eFinancialYearComparison
	);

	if(empty($data->values[$data->eStructure['eFinancialYear']['id']])) {

		echo new \overview\SigUi()->getEmpty();

	} else {

		echo new \overview\SigUi()->getChart($data->keyBalances, $data->keyBalancesComparison, $data->eStructure['eFinancialYear'], $data->eFinancialYearComparison);

		echo new \overview\SigUi()->display(
			eStructure: $data->eStructure,
			values: $data->values,
			eFinancialYear: $data->eStructure['eFinancialYear'],
			eFinancialYearComparison: $data->eFinancialYearComparison,
		);

	}

});

new AdaptativeView(\overview\AnalyzeLib::TAB_BALANCE_SHEET, function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Le bilan de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlOverview($data->eStructure, $data->fqn);

	$search = ($data->isBalanceSheetEmpty === FALSE) ? new \overview\BalanceSheetUi()->getOmnibox(
		search: $data->search,
		cFinancialYear: $data->eStructure['cFinancialYear'],
		eFinancialYear: $data->eStructure['eFinancialYear'],
		eFinancialYearComparison: $data->eFinancialYearComparison,
		hasDetailedSibling: $data->hasBalanceSheetDetailedSibling,
	) : '';

	$t->mainTitle = new \overview\HeaderUi()->getTitle($data->eStructure, $data->view, $data->eFinancialYearDocument, $data->isBalanceSheetEmpty === FALSE, hasTabs: $data->hasBalanceSheetTabs, search: $search);

	echo new \overview\HeaderUi()->getBalanceSheetTabs($data->eStructure, $data->eStructure['eFinancialYear']);

	if($data->isBalanceSheetEmpty) {

		echo new \overview\BalanceSheetUi()->getEmpty();

	} else {

		if($data->isProvisionalBalance) {

			$content = '<p>';
				if($data->currentBilanType === \financialYear\DocumentLib::OPENING_PROVISIONAL) {
					$content .= s("Ce bilan d'ouverture est <b>calculé</b> tant que les écritures d'à-nouveau ne sont pas enregistrées.");
				} else {
					$content .= s("Ce bilan est <b>calculé</b> sur un exercice qui n'est pas encore clôturé.");
				}
			$content .= '</p>';

			if($data->eFinancialYearPreviousToClose->notEmpty()) {
				$content .= '<a class="btn btn-primary" href="'.\structure\StructureUi::urlConnected('/financialYear/:close').'&id='.$data->eFinancialYearPreviousToClose['id'].'">';
					$content .= $data->eFinancialYearPreviousToClose->isCashReceipts() ?
						s("Clôturer l'année {year}", ['year' => \financialYear\FinancialYearUi::getYear($data->eFinancialYearPreviousToClose)]) :
						s("Clôturer l'exercice {year}", ['year' => \financialYear\FinancialYearUi::getYear($data->eFinancialYearPreviousToClose)]);
				$content .= '</a>';
			}

			if($data->eStructure['eFinancialYear']->acceptOpen()) {
				$content .= '<a class="btn btn-primary" href="'.\structure\StructureUi::urlConnected('/financialYear/:open').'&id='.$data->eStructure['eFinancialYear']['id'].'">';
					$content .= s("Réaliser le bilan d'ouverture maintenant");
				$content .= '</a>';
			}

			echo \main\DesignUi::getCallout('info', $content);
		}

		if(count($data->brutDiscrepancies) > 0) {

			$accounts = join(', ', array_keys($data->brutDiscrepancies));
			$total = array_sum(array_map(fn($discrepency) => abs($discrepency['gap']), $data->brutDiscrepancies));

			echo \main\DesignUi::getCallout('danger', '<p>'.p(
				"{value} compte d'immobilisation ({accounts}) présente un écart entre le registre des fiches et les écritures comptables. Le bilan étant calculé sur les écritures comptables, ces montants d'un total de {money} n'y figurent pas : vérifiez les fiches ou les écritures d'à-nouveau manquantes.",
				"{value} comptes d'immobilisation ({accounts}) présentent un écart entre le registre des fiches et les écritures comptables. Le bilan étant calculé sur les écritures comptables, ces montants d'un total de {money} n'y figurent pas : vérifiez les fiches ou les écritures d'à-nouveau manquantes.",
				count($data->brutDiscrepancies),
				['accounts' => $accounts, 'money' => \util\TextUi::money($total)]
			).'</p>');
		}

		if($data->model !== NULL) {

			echo new \overview\BalanceSheetModelUi()->getTable(
				eStructure              : $data->eStructure,
				eFinancialYear          : $data->eStructure['eFinancialYear'],
				eFinancialYearComparison: $data->eFinancialYearComparison,
				model                   : $data->model,
				sheet                   : $data->sheet,
				cAccount                : $data->cAccount,
				type                    : $data->currentBilanType,
				hasDetail               : $data->search->get('type') === \overview\BalanceSheetLib::VIEW_DETAILED,
				netOnly                 : $data->search->get('netOnly'),
				isOpening               : $data->isOpening,
				debtTermCurrent         : $data->debtTermCurrent,
				isDebtBeyondOneYearEditable: $data->isDebtBeyondOneYearEditable,
			);

			return;

		}

		echo new \overview\BalanceSheetUi()->getTable(
			eStructure              : $data->eStructureIdentity,
			eFinancialYear          : $data->eStructure['eFinancialYear'],
			eFinancialYearComparison: $data->eFinancialYearComparison,
			balanceSheetData        : $data->balanceSheetData,
			balanceSheetGroups      : $data->balanceSheetGroups,
			totals                  : $data->totals,
			cAccount                : $data->cAccount,
			hasDetail               : $data->search->get('view') === \overview\BalanceSheetLib::VIEW_DETAILED,
			isOpening               : $data->isOpening,
			isProvisional           : $data->isProvisionalBalance
		);

	}

});

new AdaptativeView(\overview\AnalyzeLib::TAB_INCOME_STATEMENT, function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Le compte de résultat de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlOverview($data->eStructure, $data->fqn);

	$search = (count($data->resultData) > 0) ? new \overview\IncomeStatementUi()->getOmnibox(
		search: $data->search,
		cFinancialYear: $data->eStructure['cFinancialYear'],
		eFinancialYear: $data->eStructure['eFinancialYear'],
		eFinancialYearComparison: $data->eFinancialYearComparison,
	) : '';

	$t->mainTitle = new \overview\HeaderUi()->getTitle($data->eStructure, $data->view, $data->eFinancialYearDocument, count($data->resultData) > 0, search: $search);

	if(count($data->resultData) === 0) {

		echo new \overview\IncomeStatementUi()->getEmpty();

	} else {

		echo new \overview\IncomeStatementUi()->getTable(
			eStructure: $data->eStructureIdentity,
			eFinancialYearComparison: $data->eFinancialYearComparison,
			eFinancialYear: $data->eStructure['eFinancialYear'],
			resultData: $data->resultData,
			cAccount: $data->cAccount,
			displaySummary: (bool)$data->search->get('view') === \overview\IncomeStatementLib::VIEW_DETAILED,
		);

	}

});

new AdaptativeView(\overview\AnalyzeLib::TAB_ANCILLARY_RESULT, function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Le résultat de l'activité annexe de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlOverview($data->eStructure, $data->fqn);

	$t->mainTitle = new \overview\HeaderUi()->getTitle($data->eStructure, $data->view, $data->eFinancialYearDocument, $data->result['categories'] !== []);

	echo new \overview\AncillaryResultUi()->display($data->eStructure, $data->eStructure['eFinancialYear'], $data->result);

});

new AdaptativeView(\overview\AnalyzeLib::TAB_MANAGEMENT_FILE, function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("Le dossier de gestion de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlOverview($data->eStructure, $data->fqn);

	$t->mainTitle = new \overview\HeaderUi()->getTitle($data->eStructure, $data->view, hasData: TRUE);

	echo new \overview\ManagementFileUi()->display($data->eStructure, $data->managementFile, $data->managementFilePages, $data->managementFilePage, $data->loansLink, $data->loanCreate);

});
