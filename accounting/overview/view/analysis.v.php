<?php

/**
 * Chaque onglet d'analyse pose le même chapeau : la bande (titre, retour vers la synthèse, jeton
 * d'exercice et sélecteur de l'exercice comparé), puis la barre d'onglets en tête du contenu.
 */
function dashboardHeader(\stdClass $data, StructureTemplate $t): \overview\AnalysisUi {

	// Les analyses vivent sous la synthèse, d'où l'on vient : la barre latérale garde donc
	// « Comptabilité › Synthèse » en surbrillance. Les onglets entre analyses sont dans la page,
	// la barre de fil d'Ariane qui pourrait les porter disparaissant au-delà de 1100px de large.
	$t->nav = 'accounting';
	$t->subNav = 'analyze';

	$uiDashboard = new \overview\AnalysisUi();

	$t->title = s("{view} de {structure}", ['view' => s("Analyses financières"), 'structure' => $data->eStructure['name']]);
	$t->canonical = \structure\StructureUi::urlAnalyzeAccounting($data->eStructure, $data->view);

	$t->mainTitle = $uiDashboard->getTitle(
		$data->eStructure,
		$data->view,
		$data->eStructure['cFinancialYear'],
		$data->eFinancialYear,
		$data->eFinancialYearComparison,
		$data->acceptComparison
	);

	echo $uiDashboard->getTabs(
		$data->eStructure,
		$data->view,
		$data->tabs,
		$data->eFinancialYear,
		$data->eFinancialYearComparison
	);

	return $uiDashboard;

}

function dashboardEmpty(): void {

	echo new \overview\AnalysisUi()->getEmpty();

}

new AdaptativeView(\overview\AnalysisLib::TAB_RESULT, function($data, StructureTemplate $t) {

	$uiDashboard = dashboardHeader($data, $t);

	if($data->hasOperation === FALSE) {
		dashboardEmpty();
		return;
	}

	echo '<div class="util-cards util-cards-2 mb-2">';

		$currentLabel = $data->eFinancialYear->isCashReceipts() ? s("Année {value}", $data->eFinancialYear->getLabel()) : s("Exercice {value}", $data->eFinancialYear->getLabel());
		$comparisonLabel = $data->eFinancialYearComparison->notEmpty() ?
			($data->eFinancialYearComparison->isCashReceipts() ? s("Année {value}", $data->eFinancialYearComparison->getLabel()) : s("Exercice {value}", $data->eFinancialYearComparison->getLabel())) :
			NULL;

		echo $uiDashboard->getBreakdownChart(
			s("Où part l'argent"),
			$data->expenses,
			$data->expensesComparison,
			$data->cAccount,
			$currentLabel,
			$comparisonLabel
		);

		echo $uiDashboard->getBreakdownChart(
			s("D'où vient l'argent"),
			$data->incomes,
			$data->incomesComparison,
			$data->cAccount,
			$currentLabel,
			$comparisonLabel
		);

	echo '</div>';

	echo $uiDashboard->getMonthlyCharts(
		$data->monthly,
		$data->monthlyComparison,
		$data->eFinancialYear,
		$data->eFinancialYearComparison
	);

});

new AdaptativeView(\overview\AnalysisLib::TAB_ASSETS, function($data, StructureTemplate $t) {

	$uiDashboard = dashboardHeader($data, $t);

	if($data->hasOperation === FALSE) {
		dashboardEmpty();
		return;
	}

	if($data->assets === [] and $data->loans == 0) {

		echo \main\DesignUi::getBlockEmpty(s("Vous n'avez enregistré ni immobilisation ni emprunt sur cet exercice"));

		return;

	}

	$figures = [
		s("Valeur d'achat") => array_sum(array_column($data->assets, 'gross')),
		s("Déjà amorti") => array_sum(array_column($data->assets, 'depreciation')),
		s("Valeur nette comptable") => array_sum(array_column($data->assets, 'net')),
	];

	$links = [];

	// Un capital nul veut dire « pas d'emprunt » : la carte n'apprendrait rien
	if($data->loans != 0) {

		$figures[s("Capital restant dû")] = $data->loans;

		if($data->loansLink) {
			$links[s("Capital restant dû")] = '<a href="'.\loan\LoanUi::urlList($data->eStructure).'" class="util-more">'.s("Voir vos emprunts").'</a>';
		}

	}

	echo $uiDashboard->getFigureCards($figures, $links);

	echo '<div class="util-cards util-cards-2">';

		echo $uiDashboard->getBreakdownChart(
			s("De quoi est fait votre patrimoine"),
			array_map(fn($values) => $values['net'], $data->assets),
			[],
			$data->cAccount,
			s("Valeur nette comptable"),
			NULL
		);

		echo $uiDashboard->getAmortizationChart($data->assets, $data->cAccount);

	echo '</div>';

});

new AdaptativeView(\overview\AnalysisLib::TAB_VAT, function($data, StructureTemplate $t) {

	$uiDashboard = dashboardHeader($data, $t);

	if($data->hasOperation === FALSE) {
		dashboardEmpty();
		return;
	}

	echo $uiDashboard->getVatCharts($data->vat);

});

new AdaptativeView(\overview\AnalysisLib::TAB_TREASURY, function($data, StructureTemplate $t) {

	$uiDashboard = dashboardHeader($data, $t);

	if($data->hasOperation === FALSE) {
		dashboardEmpty();
		return;
	}

	echo $uiDashboard->getTreasuryFigures($data->treasuryAccounts, $data->cAccount);

	echo $uiDashboard->getTreasuryCharts(
		$data->treasuryAccounts,
		$data->treasury,
		$data->treasuryComparison,
		$data->cAccount,
		$data->eFinancialYear,
		$data->eFinancialYearComparison
	);

});
