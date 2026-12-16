<?php
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canAnalyzeAccounting');

	if($data->eStructure->usesAccounting() === FALSE) {
		throw new RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
	}

})
	->get(['/@/analyses/comptabilite', '/@/analyses/comptabilite/{view}'], function($data) {

		$data->eFinancialYear = $data->eStructure['eFinancialYear'];

		$data->tabs = \overview\AnalysisLib::getTabs($data->eStructure, $data->eFinancialYear, \town\TownLib::getSceneFinancialYear($data->eStructure, $data->eStructure['cFinancialYear'], $data->eFinancialYear));

		if($data->tabs === []) {
			throw new RedirectAction(\structure\StructureUi::urlOverview($data->eStructure));
		}

		$data->view = in_array(GET('view'), $data->tabs) ? GET('view', 'string') : first($data->tabs);

		// L'exercice comparé se choisit sur la page et vaut l'exercice précédent par défaut ;
		// l'exercice affiché reste celui de la structure
		$data->eFinancialYearComparison = \financialYear\FinancialYearLib::getComparison($data->eFinancialYear, get_exists('financialYearComparison') ? GET('financialYearComparison', 'int') : NULL);

		// Le bourg n'est pas une vue de cette page : son onglet mène à sa propre adresse
		if($data->view === \overview\AnalysisLib::TAB_TOWN) {
			throw new RedirectAction(\town\TownUi::urlTab($data->eStructure, $data->eFinancialYearComparison));
		}

		$hasComparison = $data->eFinancialYearComparison->notEmpty();

		$data->hasOperation = (\journal\OperationLib::countByFinancialYear($data->eFinancialYear) > 0);

		// Le sélecteur de comparaison ne s'affiche que sur les onglets qui savent s'en servir
		$data->acceptComparison = FALSE;

		if($data->hasOperation === FALSE) {
			throw new ViewAction($data, ':'.$data->view);
		}

		switch($data->view) {

			case \overview\AnalysisLib::TAB_RESULT:

				$data->expenses = \overview\AnalysisLib::getAccountBreakdown($data->eFinancialYear, '6');
				$data->incomes = \overview\AnalysisLib::getAccountBreakdown($data->eFinancialYear, '7');

				$data->expensesComparison = $hasComparison ? \overview\AnalysisLib::getAccountBreakdown($data->eFinancialYearComparison, '6') : [];
				$data->incomesComparison = $hasComparison ? \overview\AnalysisLib::getAccountBreakdown($data->eFinancialYearComparison, '7') : [];

				$data->monthly = \overview\AnalysisLib::getMonthlyResult($data->eFinancialYear);
				$data->monthlyComparison = $hasComparison ? \overview\AnalysisLib::getMonthlyResult($data->eFinancialYearComparison) : [];

				$data->cAccount = \account\AccountLib::askByClasses(array_map(
					fn($account) => (int)$account,
					array_unique(array_merge(
						array_keys($data->expenses), array_keys($data->incomes),
						array_keys($data->expensesComparison), array_keys($data->incomesComparison)
					))
				));

				$data->acceptComparison = TRUE;

				break;

			case \overview\AnalysisLib::TAB_TREASURY:

				$data->treasury = \overview\AnalysisLib::getMonthlyTreasury($data->eFinancialYear);
				$data->treasuryComparison = $hasComparison ? \overview\AnalysisLib::getMonthlyTreasury($data->eFinancialYearComparison) : [];

				$data->treasuryAccounts = \overview\AnalysisLib::getTreasuryByAccount($data->eFinancialYear);

				$data->cAccount = \account\AccountLib::askByClasses(array_map(
					fn($account) => (int)$account,
					array_keys($data->treasuryAccounts)
				));

				// L'empilement par compte ne sait pas comparer deux exercices ; la courbe du
				// compte unique, si
				$data->acceptComparison = (count($data->treasuryAccounts) < 2);

				break;

			case \overview\AnalysisLib::TAB_VAT:

				$data->vat = \overview\AnalysisLib::getMonthlyVat($data->eFinancialYear);

				break;

			case \overview\AnalysisLib::TAB_ASSETS:

				$data->assets = \overview\AnalysisLib::getAssets($data->eFinancialYear);
				$data->loans = \overview\AnalysisLib::getLoans($data->eFinancialYear);
				$data->loansLink = \loan\LoanSetting::acceptLinks($data->eStructure);

				$data->cAccount = \account\AccountLib::askByClasses(array_map(
					fn($account) => (int)$account,
					array_keys($data->assets)
				));

				break;

		}

		throw new ViewAction($data, ':'.$data->view);

	})
;
?>
