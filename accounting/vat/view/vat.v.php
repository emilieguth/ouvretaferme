<?php

new AdaptativeView('/declaration-de-tva', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La TVA de {value}", $data->eStructure['name']);
	$t->canonical = \structure\StructureUi::urlConnected('/declaration-de-tva', $data->eStructure);

	$t->mainTitle = \main\DesignUi::getPageHeader(
		s("Déclaration de TVA"),
		context: s("Période du {from} au {to}", ['from' => \util\DateUi::numeric($data->vatParameters['from']), 'to' => \util\DateUi::numeric($data->vatParameters['to'])]),
		// L'état de la déclaration ne se lit que sur l'onglet général, le seul qui charge son envoi et son historique
		state: ($data->tab === NULL and $data->hasGaecInformation) ? new \vat\VatUi()->getStatusBadge($data->eFinancialYear, $data->eDeclaration, $data->ediOpen) : '',
		back: \structure\StructureUi::urlOverview($data->eStructure)
	);

	if($data->hasGaecInformation === FALSE) {

		echo new \vat\VatUi()->getGaecInformation($data->eStructure, $data->eFinancialYear);

	} else {

		echo new \vat\VatUi()->getVatTabs($data->eStructure, $data->vatParameters, $data->cerfaType, $data->tab, $data->hasDeductionTab);

		switch($data->tab) {

			case NULL:
				echo new \vat\VatUi()->getGeneralTab($data->eStructure, $data->eStructureDeclarant, $data->eFinancialYear, $data->eFinancialYearCerfa, $data->vatParameters, $data->cerfaType, $data->eDeclaration, $data->vatChargeabilities, $data->ediOpen);
				echo new \overview\ThresholdUi($data->eFinancialYear->isCashReceipts())->getList($data->thresholds, $data->canWriteIncome);
				break;

			case 'journal-buy':
			case 'journal-sell':
				echo new \vat\VatUi()->getOperationsTab($data->eStructure, mb_substr($data->tab, mb_strlen('journal') + 1), $data->cOperation, $data->vatParameters);
				break;

			case 'deduction':
				echo new \vat\VatUi()->getDeductionTab($data->eStructure, $data->purchaseCheck, $data->cThirdPartySupplier, $data->vatParameters, $data->cerfaType, $data->eFinancialYear->isCashReceipts());
				break;

			case 'check':
				if(empty($data->check['sales']) and empty($data->check['taxes']) and $data->pendingBalances === [] and $data->cOperationUnlinked->empty() and $data->purchaseSummary === []) {
					echo '<div class="util-empty">';
						echo s("Il semblerait que la période du {from} au {to} ne contienne aucune donnée pertinente à afficher pour le contrôle de TVA.", ['from' => \util\DateUi::numeric($data->vatParameters['from']), 'to' => \util\DateUi::numeric($data->vatParameters['to'])]);
					echo '</div>';
				} else {
					echo new \vat\VatUi()->getCheck($data->eStructure, $data->check, $data->vatParameters, $data->pendingBalances, $data->cOperationUnlinked, $data->hasIntracomGoodsIncompatibility, $data->purchaseSummary);
				}
				break;

			case 'cerfa':
				echo new \financialYear\ClosingSelfConsumptionUi()->getVatLink($data->eStructure, $data->eFinancialYear, $data->selfConsumption);
				echo new \vat\VatUi()->getUnlinkedReport($data->eStructure, $data->cOperationUnlinked, \structure\StructureUi::urlConnected('/declaration-de-tva', $data->eStructure).'&from='.$data->vatParameters['from'].'&tab=check');
				echo new \vat\VatUi()->getOpeningReport($data->eStructure, $data->openingTax, $data->cerfaType, $data->openingTaxCanDeduct);
				echo new \vat\VatUi()->getCerfa(
					$data->eStructure,
					$data->cerfaClass,
					$data->cerfa,
					$data->precision,
					$data->vatParameters,
					hasData: (empty($data->check['sales']) === FALSE or empty($data->check['taxes']) === FALSE),
					adarBase: $data->adarBase,
					adarTax: $data->adarTax,
					adarIsDue: $data->adarIsDue,
					adarSubsidyAccounts: $data->adarSubsidyAccounts,
					unverifiedSubsidies: $data->unverifiedSubsidies,
					cOperationSubsidyToReceive: $data->cOperationSubsidyToReceive,
					cOperationVatReversalEntered: $data->cOperationVatReversalEntered,
					cerfaVersionGap: $data->cerfaVersionGap,
					eDeclarationPrevious: $data->eDeclarationPrevious,
					computedFields: $data->computedFields,
					expertMode: $data->expertMode,
					collectedData: $data->collectedData,
					rateTax: $data->rateTax,
					isDeclared: $data->isDeclared,
					accountingChanges: $data->accountingChanges,
					caughtUp: $data->caughtUp,
					eDeclarationRefundUnanswered: $data->eDeclarationRefundUnanswered,
				);
				break;

			case 'history':
				if($data->cDeclaration->empty()) {
					echo '<div class="util-empty">';
						echo s("Il n'y a aucune déclaration de TVA enregistrée à afficher pour la période du {from} au {to}.", ['from' => \util\DateUi::numeric($data->vatParameters['from']), 'to' => \util\DateUi::numeric($data->vatParameters['to'])]);
					echo '</div>';
				} else {
					echo new \vat\DeclarationUi()->getHistory($data->eStructure, $data->cDeclaration, $data->allPeriods, $data->withAccounted);
				}
				break;
		}

	}

});

new AdaptativeView('legalGate', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La TVA de {value}", $data->eStructure['name']);

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Déclaration de TVA"), back: \structure\StructureUi::urlOverview($data->eStructure));

	echo new \structure\StructureUi()->getLegalForm($data->eStructure);

});

new AdaptativeView('hasVatGate', function($data, StructureTemplate $t) {

	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$t->title = s("La TVA de {value}", $data->eStructure['name']);

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Déclaration de TVA"), back: \structure\StructureUi::urlOverview($data->eStructure));

	echo new \financialYear\HasVatUi()->getGate($data->eStructure, $data->eFinancialYearHasVat, $data->eConfiguration, $data->gesture, $data->isHasVatWritable);

});

/**
 * Recalcul des cases dérivées : on ne renvoie que ces cases-là, et sous forme d'instructions
 * ciblées. Le formulaire n'est pas re-rendu, ce qui préserve le focus et la position du curseur.
 */
new JsonView('/vat/computeCerfa', function($data, AjaxTemplate $t) {

	foreach($data->computedFields as $field) {
		$t->qs('.vat-cerfa-form [name="'.$field.'"]')->value($data->cerfa[$field] ?? 0);
	}

});

new AdaptativeView('/etats-financiers/declaration-de-tva/operations', function($data, PanelTemplate $t) {

	return new \vat\VatUi()->showSuggestedOperations(
		$data->eStructure, $data->eDeclaration['financialYear'], $data->eDeclaration, $data->cOperation, $data->cerfaCalculated, $data->cerfaDeclared, $data->eFinancialYearOperations, $data->hasIntracomGoodsIncompatibility, $data->operationsBalance, $data->unbookedAssimilatedTaxes, $data->rateTaxUndeclared, $data->isLiquidatedByClosing
	);

});

new AdaptativeView('/declaration-de-tva/detail', function($data, PanelTemplate $t) {

	return new \vat\VatUi()->getVatReversalDetail($data->eFinancialYear, $data->detail, $data->total, $data->totalRounded);

});
