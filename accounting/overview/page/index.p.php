<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE, summary: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->get(['/@/etats-financiers/', '/@/etats-financiers/{view}'], function($data) {

		$data->eStructure['eFinancialYear']['acceptAncillaryResult'] = $data->eStructure['eFinancialYear']->acceptAncillaryResult();
		$data->eStructure['eFinancialYear']['acceptManagementFile'] = $data->eStructure['eFinancialYear']->acceptManagementFile();

		$fqn = array_column(\overview\HeaderUi::getCategories($data->eStructure['eFinancialYear']), 'fqn');
		if(in_array(GET('view'), $fqn) === FALSE) {
			$data->fqn = first($fqn);
		} else {
			$data->fqn = GET('view', 'string', '');
		}

		$data->view = array_find_key(\overview\HeaderUi::getCategories($data->eStructure['eFinancialYear']), fn($element) => (is_null($element) === FALSE and $element['fqn'] === $data->fqn));

		if($data->view !== \overview\AnalyzeLib::TAB_FINANCIAL_YEAR) {
			\structure\StructureLib::validateSoftware($data, 'overview');
		}

		$data->subscriptionClosed = ($data->eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT) === FALSE);

		$comparison = get_exists('financialYearComparison') ? GET('financialYearComparison', 'int') : NULL;

		$data->search = new Search([
			'financialYearComparison' => $comparison,
			'netOnly' => GET('netOnly', 'bool', FALSE)
		], GET('sort'));

		$data->eFinancialYearComparison = \financialYear\FinancialYearLib::getComparison($data->eStructure['eFinancialYear'], match($data->view) {
			// Comparé d'office à l'exercice précédent : c'est la lecture qu'on vient chercher.
			\overview\AnalyzeLib::TAB_SIG, \overview\AnalyzeLib::TAB_BALANCE_SHEET => $comparison,
			default => $comparison ?? 0,
		});

		// Le régime de TVA et la fréquence sont portés par l'exercice : sans eux, aucune période à
		// lister, et le bloc se réduit à l'étape qui les demande. Cette étape n'est un geste que si
		// l'exercice accepte encore qu'on le paramètre, ce qu'assertUpdateVat() dit depuis des
		// valeurs que la page pose.
		$data->hasVatSettings = $data->eStructure['eFinancialYear']->hasVatSettings();

		if($data->hasVatSettings === FALSE) {
			\financialYear\FinancialYearLib::prepareForVatSettings($data->eStructure, $data->eStructure['eFinancialYear']);
		}

		if($data->subscriptionClosed === FALSE and $data->eStructure->conf()['hasVat'] and $data->hasVatSettings and $data->eStructure->isLegalInfo()) {

			$data->allPeriods = \vat\VatLib::getAllPeriodForDeclaration($data->eStructure, $data->eStructure['eFinancialYear']);
			$data->cDeclaration = \vat\DeclarationLib::getAll(array_column($data->allPeriods, 'from'));

			// Un exercice précédent ouvert dont seule l'option de l'annuelle manque ne sert pas ses périodes : la
			// liste propose de la confirmer à leur place, à qui peut le faire. Sinon il garde sa carte sur sa synthèse.
			$data->eFinancialYearVatToConfirm = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->eStructure['eFinancialYear']);

			if(
				$data->eFinancialYearVatToConfirm->empty() or
				$data->eFinancialYearVatToConfirm->hasVatSettings() or
				$data->eFinancialYearVatToConfirm['vatSystem'] === NULL or
				$data->eFinancialYearVatToConfirm['vatFrequency'] === NULL or
				\vat\VatLib::hasPeriodsDependingOnVatOption($data->eStructure, $data->eStructure['eFinancialYear'], $data->eFinancialYearVatToConfirm) === FALSE or
				\financialYear\FinancialYearLib::prepareForVatSettings($data->eStructure, $data->eFinancialYearVatToConfirm)->assertUpdateVat() === FALSE
			) {
				$data->eFinancialYearVatToConfirm = new \financialYear\FinancialYear();
			} else {
				$data->eFinancialYearVatToConfirm['vatYearCoveringNext'] = \vat\VatLib::getYearDependingOnVatOption($data->eStructure, $data->eStructure['eFinancialYear'], $data->eFinancialYearVatToConfirm);
			}

		}

		switch($data->view) {

			case \overview\AnalyzeLib::TAB_FINANCIAL_YEAR:
				$data->eFinancialYear = $data->eStructure['eFinancialYear'];

				$data->subscriptionPage = $data->subscriptionClosed ? \structure\StructureLib::getClosedPage($data->eStructure, 'overview') : [];

				// Le résultat de l'exercice précédent, s'il attend encore sa destination. Le rappel
				// vit ici et pas sur l'écran de clôture : l'assemblée se tient en cours d'année, à un
				// moment où personne n'ouvre son parcours de clôture.
				$data->eFinancialYear['previous'] = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->eFinancialYear);

				// La carte des créances à retirer des recettes de la première année au micro-BA, NULL hors de cette année
				$data->eFinancialYear['firstMicroReceivables'] = $data->subscriptionClosed ? NULL : \taxReturn\TaxSystemChangeLib::getFirstMicroReceivables($data->eFinancialYear, $data->eFinancialYear['previous']);

				// La part d'acceptOpen() qui refuse l'ouverture après un livre, pour que la synthèse dise pourquoi
				$data->eFinancialYear['isOpeningAfterCashReceipts'] = (
					$data->eFinancialYear->isCashReceipts() === FALSE and
					$data->eFinancialYear->hasOpeningBalance() === FALSE and
					$data->eFinancialYear['previous']->isCashReceipts() and
					\financialYear\EntryBalanceLib::isEntryBalance($data->eFinancialYear['previous'], $data->eFinancialYear) === FALSE
				);

				// La fiche d'un exercice clos dit pourquoi il ne se rouvre pas encore
				if($data->eFinancialYear->isClosed()) {
					$data->eFinancialYear['isNextClosed'] = $data->eFinancialYear->isNextClosed();
					$data->eFinancialYear['reOpenLock'] = $data->eFinancialYear->getReOpenLock();
					$data->eFinancialYear['eFinancialYearNext'] = \financialYear\FinancialYearLib::getNextFinancialYear($data->eFinancialYear);
				}

				$data->eFinancialYear['unallocatedResult'] = \journal\OperationLib::getUnallocatedResultValues($data->eFinancialYear);
				$data->eFinancialYear['isResultAllocationLate'] = \financialYear\ClosingLib::isResultAllocationLate($data->eFinancialYear);

				// Le rappel mène à l'écran d'affectation, qui ne propose rien quand le résultat à affecter
				// est nul. Ce résultat se lit sur l'exercice précédent, ou sur le 12 d'ouverture d'un
				// premier exercice, celui d'un exercice tenu ailleurs. Même condition que le point de
				// clôture, calculée seulement quand un solde au 12 appelle le rappel.
				$data->eFinancialYear['hasAllocationResult'] = ($data->eFinancialYear['unallocatedResult'] !== [] and round(\financialYear\ResultAllocationLib::getResult($data->eFinancialYear, $data->eFinancialYear['previous']), 2) !== 0.0);

				$data->eFinancialYear['nOperation'] = \journal\OperationLib::countByFinancialYear($data->eFinancialYear);
				$data->eFinancialYear['purchaseBooks'] = \journal\PurchaseBookLib::getDocuments($data->eFinancialYear);
				$data->eFinancialYear['purchaseBooksMicroEntreprise'] = array_values(array_filter($data->eFinancialYear['purchaseBooks'], fn(string $document) => \journal\PurchaseBookLib::isMicroEntreprise(\financialYear\Document::getYear($document))));
				$data->eFinancialYear['microBooks'] = \journal\PurchaseBookLib::getDocumentsWithIncomeBooks($data->eFinancialYear, $data->eFinancialYear['purchaseBooks']);
				// Le livre, recettes et dépenses, se lit en PDF et en tableur par les adresses de ses onglets
				$data->eFinancialYear['hasCashReceiptsBook'] = ($data->eFinancialYear->isCashReceipts() and $data->eFinancialYear['nOperation'] > 0);
				$data->eFinancialYear['isIncomeBookProvisional'] = \journal\IncomeBookLib::isProvisionalByFinancialYear($data->eFinancialYear);
				$data->eFinancialYear['ancillaryResults'] = ($data->eFinancialYear->acceptAncillaryResult() and \overview\AncillaryResultLib::hasContent($data->eFinancialYear)) ? [\financialYear\DocumentLib::ANCILLARY_RESULT] : [];

				$data->eFinancialYear['cImport'] = \financialYear\ImportLib::getByFinancialYear($data->eFinancialYear);

				// Au livre, la carte n'offre la clôture que si rien ne la refuse, et le bloc de clôture montre
				// sinon ce qui la refuse, à qui peut clôturer. Un exercice en cours ne se clôture pas encore, et
				// un exercice rouvert se referme : leurs refus n'ont rien à dire.
				if(
					$data->eStructure->canManageAccounting() and
					$data->subscriptionClosed === FALSE and
					$data->eFinancialYear->acceptCloseCashReceipts() and
					$data->eFinancialYear['closeDate'] === NULL and
					$data->eFinancialYear->isClosingSimulation() === FALSE
				) {
					$data->eFinancialYear['closeChecks'] = \financialYear\ClosingLib::getCashReceiptsCloseChecks(
						$data->eStructure,
						$data->eFinancialYear,
						\financialYear\ClosingLib::getCashReceiptsRefusalChecks($data->eFinancialYear),
						\financialYear\ClosingLib::CLOSE_REFUSALS_CASH_RECEIPTS
					);

					// L'autoconsommation n'empêche pas la clôture : elle a sa carte, hors des refus
					$selfConsumption = \financialYear\ClosingSelfConsumptionLib::getData($data->eStructure, $data->eFinancialYear);
					$data->eFinancialYear['selfConsumptionCheck'] = ($selfConsumption !== NULL and $selfConsumption['isComplete'] === FALSE) ? $selfConsumption : NULL;
				} else {
					$data->eFinancialYear['closeChecks'] = [];
					$data->eFinancialYear['selfConsumptionCheck'] = NULL;
				}

				$data->taxReturnForm = \taxReturn\TaxReturnLib::getForm($data->eFinancialYear);

				// La carte de la liasse vient pour le formulaire produit, et au réel simplifié avant que l'impôt soit
				// saisi, puisque la porte de la liasse le demande. La 2033 se tient sur les deux plans comptables,
				// la 2139 et la 2143 sur le seul plan agricole. Au réel normal, la carte du régime passe d'abord : une
				// 2143 ne se prépare que pour le régime qui figure sur la déclaration aux impôts
				$data->hasTaxReturn = (
					$data->eFinancialYear['nOperation'] > 0 and
					$data->eFinancialYear->acceptTaxReturn() and
					(
						$data->eFinancialYear->isReelNormal() === FALSE or
						$data->eFinancialYear['taxSystemConfirmedAt'] !== NULL or
						$data->eFinancialYear->acceptConfirmTaxSystem() === FALSE
					) and
					(
						\taxReturn\TaxReturnLib::isProduced($data->taxReturnForm) or
						(
							$data->eFinancialYear['taxSystem'] === \financialYear\FinancialYear::BA_REEL_SIMPLIFIE and
							$data->eFinancialYear['incomeTax'] === NULL
						) or
						// Un réel hors bénéfice agricole mène à sa page, qui dit la liasse non produite plutôt que de se taire
						$data->eFinancialYear->isRealGeneral()
					) and
					(
						$data->eFinancialYear['plan'] === \financialYear\FinancialYear::AGRICULTURAL or
						$data->taxReturnForm === \taxReturn\TaxReturnLib::FORM_2065_2033 or
						$data->eFinancialYear->isRealGeneral()
					) and
					$data->eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT)
				);

				// Au réel normal, l'écran demande le régime qui figure sur la déclaration avant de mener à la 2143, et dit
				// qu'une liasse à l'impôt sur les sociétés n'est pas produite, sous la même condition (lot régime)
				$data->hasTaxSystem = (
					$data->eFinancialYear['nOperation'] > 0 and
					$data->eFinancialYear->isReelNormal() and
					$data->eFinancialYear->isClosed() === FALSE and
					\financialYear\FinancialYear::isTaxReturnOpen() and
					$data->eFinancialYear['plan'] === \financialYear\FinancialYear::AGRICULTURAL and
					$data->eStructure->acceptSoftware(\structure\Structure::SOFTWARE_MANAGEMENT)
				);

				$thresholds = \overview\ThresholdLib::getAll($data->eStructure, $data->eFinancialYear);
				$data->eFinancialYear['thresholds'] = \overview\ThresholdLib::getSummary($thresholds);
				// Le panneau des seuils reste derrière l'offre, que la synthèse ouverte sans elle ne doit pas proposer
				$data->eFinancialYear['hasThresholds'] = (
					$thresholds !== [] and
					$data->subscriptionClosed === FALSE
				);

				$data->taxReturnBlocking = NULL;
				$data->ancillaryState = \taxReturn\TaxReturnLib::ANCILLARY_NONE;
				$data->ancillaryForm = NULL;

				// La carte du réel normal suit l'impôt saisi, ou à défaut celui que propose la catégorie juridique
				$data->taxSystemForm = $data->hasTaxSystem ?
					\taxReturn\TaxReturnLib::getForm($data->eFinancialYear, incomeTax: $data->eFinancialYear->isCorporateTax() ? \financialYear\FinancialYear::IS : \financialYear\FinancialYear::IR) :
					NULL;

				// Au-delà des seuils de l'article 75, une société qui a du commercial est à l'impôt sur les sociétés quel
				// que soit son régime saisi, que seule la structure change : la synthèse le dit comme la page de la liasse,
				// sans carte de la 2139 ni question sur le réel normal
				if(
					($data->hasTaxReturn or $data->hasTaxSystem) and
					$data->eFinancialYear->isCorporateTax() === FALSE
				) {

					$ancillary = \taxReturn\TaxReturnLib::getAncillary($data->eFinancialYear, array_intersect_key($thresholds, [\overview\ThresholdLib::ARTICLE_75 => TRUE]));
					$data->ancillaryState = $ancillary['state'];
					$data->ancillaryForm = \taxReturn\TaxReturnLib::getForm($data->eFinancialYear, $ancillary);

					// La liasse fermée par son activité annexe le dit sur sa page, la carte n'a pas de contrôle à compter
					if(
						$data->hasTaxReturn and
						in_array($data->taxReturnForm, [\taxReturn\TaxReturnLib::FORM_2139, \taxReturn\TaxReturnLib::FORM_2143], TRUE) and
						in_array($ancillary['state'], \taxReturn\TaxReturnLib::ANCILLARY_CLOSED, TRUE) === FALSE
					) {

						$hasVat = \structure\ConfigurationLib::getHasVatByDate($data->eStructure, $data->eFinancialYear['startDate']);

						$taxReturnData = match($data->taxReturnForm) {
							\taxReturn\TaxReturnLib::FORM_2139 => \taxReturn\TaxReturnLib::getData($data->eStructure, $data->eFinancialYear, $hasVat, $ancillary),
							\taxReturn\TaxReturnLib::FORM_2143 => \taxReturn\TaxReturnLib::getData2143($data->eStructure, $data->eFinancialYear, $hasVat, $ancillary),
						};

						$data->taxReturnBlocking = \taxReturn\ControlLib::countBlocking($taxReturnData['controls']);

					}

				}

				// Une activité annexe qui passe la structure à l'impôt sur les sociétés lui donne la 2033, qui porte toute la
				// comptabilité, activité annexe comprise (D1)
				if($data->ancillaryState === \taxReturn\TaxReturnLib::ANCILLARY_CORPORATE_TAX) {
					$data->taxReturnForm = $data->ancillaryForm;
				}

				if(
					$data->hasTaxReturn and
					$data->taxReturnForm === \taxReturn\TaxReturnLib::FORM_2065_2033
				) {

					$data->taxReturnBlocking = \taxReturn\ControlLib::countBlocking(\taxReturn\TaxReturnLib::getData2033(
						$data->eStructure,
						$data->eFinancialYear,
						\structure\ConfigurationLib::getHasVatByDate($data->eStructure, $data->eFinancialYear['startDate'])
					)['controls']);

				}

				$data->realNormal = (
					$data->hasTaxSystem and
					$data->ancillaryState !== \taxReturn\TaxReturnLib::ANCILLARY_CORPORATE_TAX and
					$data->eFinancialYear['taxSystemConfirmedAt'] === NULL and
					$data->eFinancialYear->acceptConfirmTaxSystem()
				) ? \overview\ThresholdLib::measureRealNormal($data->eStructure, $data->eFinancialYear) : [];

				$data->eFinancialYear['canWriteIncome'] = new \financialYear\Income()->assertCreate();
				$data->eFinancialYear['canWriteStartedAt'] = (
					$data->eStructure->canManage() and
					$data->eStructure->acceptPresentation()
				);

				// Le dossier remis par le cabinet, préparé ici pour que la vue n'ait qu'à le lire.
				// Dans cette branche seulement : c'est le seul onglet qui l'affiche.
				$data->eAccountingFile = \financialYear\FileLib::getByType(
					$data->eFinancialYear,
					\financialYear\FileLib::TYPE_ACCOUNTING
				);

				// La synthèse se compare d'office à l'exercice précédent : c'est la lecture attendue
				// sur une page de résumé, le choix libre reste sur les analyses détaillées
				$data->eFinancialYearComparison = $data->eFinancialYear['previous'];

				// Au livre des recettes, le résultat ne se lit ni au bilan ni au compte de résultat :
				// il se lit sur les recettes encaissées et les dépenses payées. C'est le livrable
				// de fin d'année de ce régime, et rien ne l'affichait.
				$data->cashReceipts = NULL;

				if($data->eFinancialYear->isCashReceipts()) {

					$cashReceiptsSynthesis = \journal\CashReceiptsBookLib::getSynthesis(
						$data->eFinancialYear['startDate'],
						$data->eFinancialYear['endDate'],
						new \Collection([$data->eFinancialYear['id'] => $data->eFinancialYear])
					);
					$data->cashReceipts = $cashReceiptsSynthesis['summary'];
					$data->hasVat = \financialYear\FinancialYearLib::getHasVatByFinancialYear($data->eStructure, $data->eFinancialYear);

				}

				$values = \overview\SigLib::compute($data->eFinancialYear);
				$valuesComparison = $data->eFinancialYearComparison->notEmpty()
					? \overview\SigLib::compute($data->eFinancialYearComparison)
					: [];

				$data->hasFigures = ($values !== []);

				if($data->hasFigures) {

					$hasTreasury = \overview\AnalysisLib::hasTreasury($data->eFinancialYear);

					$data->metrics = \overview\AnalysisLib::getMetrics(
						values: $values,
						valuesComparison: $valuesComparison,
						treasury: $hasTreasury ? \overview\AnalysisLib::getTreasury($data->eFinancialYear) : NULL,
						treasuryComparison: ($hasTreasury and $valuesComparison) ? \overview\AnalysisLib::getTreasury($data->eFinancialYearComparison) : NULL
					);

					$data->keyBalances = \overview\SigLib::getKeyBalances($values);
					$data->keyBalancesComparison = \overview\SigLib::getKeyBalances($valuesComparison);

					$data->townEntry = \town\TownLib::getEntry($data->eStructure, $data->eFinancialYear, $data->eFinancialYear['nOperation'], isOpened: FALSE);

				}

				// Les graphiques mensuels ne dépendent pas des SIG : getMonthlyResult() lit les écritures,
				// et au livre des recettes les recettes du livre. Ils valent donc aussi au livre, où les
				// SIG sont nuls, d'où le calcul hors du bloc précédent.
				if($data->hasFigures or $data->cashReceipts !== NULL) {

					// Au livre, les mois viennent de la lecture qui a fait la carte : le livre ne se lit qu'une fois.
					$data->monthly = ($data->cashReceipts !== NULL)
						? \overview\AnalysisLib::getMonthlyResultFromBook($data->eFinancialYear, $cashReceiptsSynthesis['monthly'])
						: \overview\AnalysisLib::getMonthlyResult($data->eFinancialYear);
					$data->monthlyComparison = $valuesComparison
						? \overview\AnalysisLib::getMonthlyResult($data->eFinancialYearComparison)
						: [];

				}

				$data->eAccountingHelp = \company\AccountingHelpLib::getPendingByStructure($data->eStructure);

				// L'offre d'import d'historique vise une structure qui existait avant son premier
				// exercice sur le site, c'est-à-dire le moment où elle vient d'activer sa compta. Elle
				// reprend une comptabilité complète, que le livre des recettes ne tient pas.
				$data->hasHistoryOffer = (
					$data->eFinancialYear->isCashReceipts() === FALSE and
					$data->subscriptionClosed === FALSE and
					$data->eStructure->acceptRealService() and
					$data->eStructure['startedAt'] !== NULL and
					$data->eStructure['cFinancialYear']->count() === 1 and
					$data->eStructure['startedAt'] < mb_substr($data->eFinancialYear['startDate'], 0, 4)
				);

				// L'aide ne se dit que dans l'offre d'import d'historique : sans elle, la ligne d'abonnement ne se lit pas.
				$data->eStructure['hasAccountingHelp'] = ($data->hasHistoryOffer and \structure\StructureLib::hasSubscribedFeature($data->eStructure, \structure\Structure::FEATURE_ACCOUNTING_HELP));

				// Ce que l'essai en cours ferme (Subscription::TRIAL_CLOSED), dit avant que la structure le demande. Avant
				// l'ouverture des offres, getFeatureOffer() ne rend pas `trial`, et acceptFeature() ouvre alors tout.
				$isTrialClosed = fn(string $feature): bool => (
					$data->eStructure->acceptFeature($feature) === FALSE and
					\structure\StructureLib::getFeatureOffer($data->eStructure, $feature)['trial']
				);

				$data->eStructure['accountingHelpTrial'] = ($data->hasHistoryOffer and $isTrialClosed(\structure\Structure::FEATURE_ACCOUNTING_HELP));
				$data->closingTrial = $isTrialClosed(\structure\Structure::FEATURE_CLOSING);

				$data->isFinancialYearEmpty = ($data->eFinancialYear['nOperation'] === 0);

				$data->canCreateOperation = ($data->eFinancialYear->acceptAdd() and new \journal\Operation()->canCreate());

				// Les départs d'un exercice vide ne valent qu'à qui peut écrire : les autres lisent un constat
				$data->isFinancialYearStart = (
					$data->isFinancialYearEmpty and
					$data->subscriptionClosed === FALSE and
					$data->canCreateOperation
				);

				$data->canOpenFinancialYear = FALSE;
				$data->canImportFec = FALSE;

				// acceptOpen() interroge la base : on ne le paie que sur l'exercice vide, seul état dont l'écran propose ces deux départs
				if($data->isFinancialYearEmpty) {
					$data->canOpenFinancialYear = ($data->eFinancialYear->canWrite() and $data->eFinancialYear->acceptOpen());
					$data->canImportFec = ($data->eFinancialYear->canWrite() and $data->eFinancialYear->acceptImportFec());
				}

				break;

			case \overview\AnalyzeLib::TAB_SIG:

				$values = \overview\SigLib::compute($data->eStructure['eFinancialYear']);
				$data->values = [
					$data->eStructure['eFinancialYear']['id'] => $values
				];

				if($data->eFinancialYearComparison->notEmpty()) {
					$data->values[$data->eFinancialYearComparison['id']] = \overview\SigLib::compute($data->eFinancialYearComparison);
				}
				$data->keyBalances = \overview\SigLib::getKeyBalances($values);
				$data->keyBalancesComparison = $data->eFinancialYearComparison->notEmpty()
					? \overview\SigLib::getKeyBalances($data->values[$data->eFinancialYearComparison['id']] ?? [])
					: [];

				$data->eFinancialYearDocument = \financialYear\DocumentLib::getDocument($data->eStructure['eFinancialYear'], \financialYear\DocumentLib::SIG);
				break;

			case \overview\AnalyzeLib::TAB_BALANCE_SHEET:

				$data->search->set('type', GET('type', 'string', \overview\BalanceSheetLib::VIEW_BASIC));
				$isDetailed = $data->search->get('type') === \overview\BalanceSheetLib::VIEW_DETAILED;

				$data->eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($data->eStructure['eFinancialYear']);

				$data->currentBilanType = \financialYear\DocumentLib::resolveBilanType(
					$data->eStructure['eFinancialYear'],
					GET('balanceType', '?string'),
					$isDetailed
				);

				$data->isProvisionalOpening = ($data->currentBilanType === \financialYear\DocumentLib::OPENING_PROVISIONAL);

				$data->eFinancialYearPreviousToClose = (
					$data->isProvisionalOpening and
					$data->eFinancialYearPrevious->notEmpty() and
					$data->eFinancialYearPrevious->isClosed() === FALSE and
					$data->eFinancialYearPrevious->acceptCloseView()
				) ? $data->eFinancialYearPrevious : new \financialYear\FinancialYear();

				$data->isOpening = in_array($data->currentBilanType, [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED, \financialYear\DocumentLib::OPENING_PROVISIONAL], TRUE);

				$data->isProvisionalBalance = in_array($data->currentBilanType, [
					\financialYear\DocumentLib::OPENING_PROVISIONAL,
					\financialYear\DocumentLib::CLOSING_PROVISIONAL,
				]);

				[
					'balanceSheetData' => $data->balanceSheetData,
					'totals' => $data->totals,
					'eFinancialYearComparison' => $data->eFinancialYearComparison,
					'model' => $data->model,
					'sheet' => $data->sheet,
				] = \overview\BalanceSheetModelLib::getSheet(
					$data->eStructure['eFinancialYear'],
					$data->eFinancialYearComparison,
					$data->currentBilanType,
					$isDetailed
				);

				if($data->sheet !== NULL and $data->sheet['debtTerm'] !== NULL) {
					$data->debtTermCurrent = \overview\BalanceSheetModelLib::getDebtTermCurrent($data->eStructure['eFinancialYear'], $data->sheet);
					$data->debtTermCurrent['loans'] = \loan\LoanSetting::acceptLinks($data->eStructure) ? \loan\LoanLib::getRemainingBeyondOneYear($data->eStructure['eFinancialYear']) : [];
				} else {
					$data->debtTermCurrent = NULL;
				}

				// Un emprunt débiteur renvoie au point des emprunts, que l'écran de clôture ne montre pas toujours.
				$data->eStructure['eFinancialYear']['acceptCloseView'] = $data->eStructure['eFinancialYear']->acceptCloseView();

				$data->isDebtBeyondOneYearEditable = $data->eStructure['eFinancialYear']->assertDebtBeyondOneYear();

				$data->search->set('financialYearComparison', $data->eFinancialYearComparison->empty() ? NULL : $data->eFinancialYearComparison['id']);

				$data->hasBalanceSheetTabs = (count(\financialYear\DocumentLib::getAvailableBilans($data->eStructure['eFinancialYear'])) > 1);
				// Les bilans d'ouverture et de clôture définitifs ont chacun leur onglet détaillé, les bilans provisoires non
				$data->hasBalanceSheetDetailedSibling = (
					$data->hasBalanceSheetTabs and
					in_array($data->currentBilanType, [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED, \financialYear\DocumentLib::CLOSING, \financialYear\DocumentLib::CLOSING_DETAILED], TRUE)
				);

				$data->balanceSheetGroups = \overview\BalanceSheetLib::getGroups($data->balanceSheetData);

				$data->isBalanceSheetEmpty = \overview\BalanceSheetLib::isEmpty(
					$data->balanceSheetData,
					$data->currentBilanType,
					\journal\OperationLib::countByFinancialYear($data->eStructure['eFinancialYear'])
				);

				// Écarts registre des fiches ↔ écritures 2xx (immos au registre sans écriture, ou
				// inversement). Hors ouverture provisoire, qui affiche la clôture de N-1 et non l'exercice courant.
				$data->brutDiscrepancies = $data->isProvisionalOpening ? [] : \asset\AssetLib::getBrutDiscrepancies($data->eStructure['eFinancialYear'], \asset\AssetLib::getAssetsByFinancialYear($data->eStructure['eFinancialYear']));

				$data->cAccount = \account\AccountLib::askByClasses(\overview\BalanceSheetLib::getAccountClasses($data->balanceSheetData));
				$data->eStructure['loans'] = \loan\LoanSetting::acceptLinks($data->eStructure) ? \loan\LoanLib::getByAccounts() : [];

				$data->eFinancialYearDocument = \financialYear\DocumentLib::getDocument(
					$data->eStructure['eFinancialYear'],
					$data->eStructure['eFinancialYear']->isClosed() ? \financialYear\DocumentLib::CLOSING : \financialYear\DocumentLib::CLOSING_PROVISIONAL
				);

				$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eStructure['eFinancialYear']);

				break;

			case \overview\AnalyzeLib::TAB_INCOME_STATEMENT:

				$data->search->set('type', GET('type', 'string', \overview\IncomeStatementLib::VIEW_BASIC));

				$data->resultData = \overview\IncomeStatementLib::getResultOperationsByFinancialYear(
					eFinancialYear: $data->eStructure['eFinancialYear'],
					isDetailed: $data->search->get('type') === \overview\IncomeStatementLib::VIEW_DETAILED,
					eFinancialYearComparison: $data->eFinancialYearComparison
				);

				$data->cAccount = \account\AccountLib::askByClasses(\overview\IncomeStatementLib::getAccountClasses($data->resultData));
				$data->eStructure['loans'] = \loan\LoanSetting::acceptLinks($data->eStructure) ? \loan\LoanLib::getByAccounts() : [];

				$data->eFinancialYearDocument = \financialYear\DocumentLib::getDocument(
					$data->eStructure['eFinancialYear'],
					GET('type') === 'detailed' ? \financialYear\DocumentLib::INCOME_STATEMENT_DETAILED : \financialYear\DocumentLib::INCOME_STATEMENT
				);

				$data->eStructureIdentity = \financialYear\FinancialYearLib::getIdentity($data->eStructure, $data->eStructure['eFinancialYear']);

				break;

			case \overview\AnalyzeLib::TAB_ANCILLARY_RESULT:

				$data->result = \overview\AncillaryResultLib::getResult($data->eStructure['eFinancialYear']);

				$data->eStructure['eFinancialYear']['canUpdateIncomeCategory'] = (
					$data->eStructure->canManageAccounting() and
					$data->eStructure['eFinancialYear']->acceptAdd()
				);

				$data->eFinancialYearDocument = \financialYear\DocumentLib::getDocument($data->eStructure['eFinancialYear'], \financialYear\DocumentLib::ANCILLARY_RESULT);

				break;

			case \overview\AnalyzeLib::TAB_MANAGEMENT_FILE:

				$data->managementFilePages = \overview\ManagementFileLib::getPages($data->eStructure['eFinancialYear']);
				$data->managementFilePage = \overview\ManagementFileLib::getPage($data->managementFilePages, GET('page'));

				$data->managementFile = \overview\ManagementFileLib::computePages($data->eStructure, $data->eStructure['eFinancialYear'], [$data->managementFilePage], new \loan\Loan()->canRead())[$data->managementFilePage];
				$data->loansLink = (\loan\LoanSetting::acceptLinks($data->eStructure) and \loan\LoanLib::getWithAccount()->notEmpty());
				$data->loanCreate = new \loan\Loan()->assertCreate();

				break;

		}

		throw new ViewAction($data, ':'.$data->view);

	})
	->get('downloadAccountingFile', function($data) {

		$eFile = \financialYear\FileLib::getByType($data->eStructure['eFinancialYear'], \financialYear\FileLib::TYPE_ACCOUNTING);

		$content = \financialYear\FileLib::getContent($eFile);

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new DataAction($content, 'application/octet-stream', $eFile['name'] ?? 'dossier-comptable');

	})
;

new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	/**
	 * Le dossier comptable de l'exercice, tel que le cabinet l'a remis.
	 *
	 * Déposé ici plutôt qu'à la clôture : il arrive après elle — une plaquette d'exercice 2025 est
	 * datée de mars 2026 — et c'est sur cet écran qu'on vient comparer, le bilan et le compte de
	 * résultat calculés par l'outil étant juste à côté.
	 *
	 * Envoi classique et non ajax, comme le PV d'affectation : la réponse est une redirection vers
	 * l'écran, pas des instructions ajax que personne n'interpréterait.
	 */
	->post('doAccountingFile', function($data) {

		$data->eStructure->validate('canManageAccounting');

		$fw = new FailWatch();

		// urlOverview() rend un chemin sans query string : le séparateur est donc « ? » et non
		// « & », faute de quoi le paramètre reste collé au chemin et n'est jamais lu.
		$url = \structure\StructureUi::urlOverview($data->eStructure).'?';

		\financialYear\FileLib::store(
			$data->eStructure['eFinancialYear'],
			\financialYear\FileLib::TYPE_ACCOUNTING,
			$_FILES['accountingFile'] ?? []
		);

		if($fw->ko()) {
			throw new RedirectAction($url.'error='.$fw->getLast());
		}

		throw new RedirectAction($url.'success=financialYear\\File::accountingStored');

	})
	->post('doDeleteAccountingFile', function($data) {

		$data->eStructure->validate('canManageAccounting');

		\financialYear\FileLib::deleteByType($data->eStructure['eFinancialYear'], \financialYear\FileLib::TYPE_ACCOUNTING);

		throw new ReloadAction('financialYear', 'File::accountingDeleted');

	})
;
