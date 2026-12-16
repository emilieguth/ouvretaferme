<?php
namespace overview;

class AnalysisUi {

	public function __construct() {
		\Asset::css('overview', 'analysis.css');
	}

	public function url(\structure\Structure $eStructure, string $view, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): string {

		// Le bourg a sa propre adresse, qui porte l'exercice comparé sans s'en servir pour le rendre aux autres onglets
		if($view === AnalysisLib::TAB_TOWN) {
			return \town\TownUi::url($eStructure, $eFinancialYear, $eFinancialYearComparison);
		}

		$url = \structure\StructureUi::urlAnalyzeAccounting($eStructure, $view);

		// L'exercice comparé est toujours porté, à 0 quand il n'y en a pas : sans valeur explicite
		// la comparaison par défaut se réappliquerait et la croix de retrait serait sans effet
		$arguments = [
			'financialYear='.$eFinancialYear['id'],
			'financialYearComparison='.($eFinancialYearComparison['id'] ?? 0),
		];

		return $url.'?'.join('&', $arguments);

	}

	/**
	 * Le jeton d'exercice de la bande, celui des saisons (`\main\DesignUi::getSeason()`) : l'onglet
	 * Analyse ne vit pas sous Comptabilité, il porte donc son propre sélecteur d'exercice. Un seul
	 * exercice n'a rien à choisir, et le jeton se réduit alors à son texte. Le sélecteur de l'exercice
	 * comparé est un outil de la bande, cf. getTitle().
	 */
	public function getFinancialYear(\structure\Structure $eStructure, string $view, \Collection $cFinancialYear, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): string {

		if($cFinancialYear->count() === 1) {
			return self::getFinancialYearLabel($eFinancialYear);
		}

		$financialYears = [];

		foreach($cFinancialYear as $eFinancialYearItem) {
			$financialYears[] = [
				'url' => $this->url($eStructure, $view, $eFinancialYearItem, $eFinancialYearComparison),
				'label' => self::getFinancialYearLabel($eFinancialYearItem),
				'selected' => $eFinancialYearItem->is($eFinancialYear)
			];
		}

		return new \main\DesignUi()->getSeason(self::getFinancialYearLabel($eFinancialYear), $financialYears, title: $eFinancialYear->isCashReceipts() ? s("Changer d'année") : s("Changer d'exercice"));

	}

	// Au livre, l'exercice est toujours l'année civile : son millésime suffit à le nommer.
	private static function getFinancialYearLabel(\financialYear\FinancialYear $eFinancialYear): string {

		return $eFinancialYear->isCashReceipts() ?
			$eFinancialYear->getLabel() :
			s("Exercice {value}", $eFinancialYear->getLabel());

	}

	public function getTitle(\structure\Structure $eStructure, string $view, \Collection $cFinancialYear, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, bool $acceptComparison): string {

		// Pas de sélecteur là où aucun graphique ne s'en sert : il donnerait le sentiment
		// d'une comparaison alors que rien ne bougerait
		$tools = $acceptComparison ?
			new CommonUi()->getComparison(
				$cFinancialYear,
				$eFinancialYear,
				$eFinancialYearComparison,
				fn(\financialYear\FinancialYear $e) => $this->url($eStructure, $view, $eFinancialYear, $e)
			) :
			'';

		// Le titre nomme la page, les onglets en tête du contenu disent où l'on est
		return \main\DesignUi::getPageHeader(
			s("Analyses financières"),
			season: $this->getFinancialYear($eStructure, $view, $cFinancialYear, $eFinancialYear, $eFinancialYearComparison),
			back: \structure\StructureUi::urlOverview($eStructure),
			tools: $tools
		);

	}

	/**
	 * La barre de fil d'Ariane qui porte ces onglets disparaît au-dessus de 992px, où la barre
	 * latérale prend le relais — mais les analyses n'y ont pas d'entrée. Les onglets vivent donc
	 * dans la page.
	 */
	public function getTabs(\structure\Structure $eStructure, string $view, array $tabs, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): string {

		if(count($tabs) < 2) {
			return '';
		}

		$h = '';

		foreach($tabs as $tab) {

			// L'onglet du bourg laisse la page choisir l'exercice, que le jeton de la bande, lui, nomme
			$url = ($tab === AnalysisLib::TAB_TOWN) ?
				\town\TownUi::urlTab($eStructure, $eFinancialYearComparison) :
				$this->url($eStructure, $tab, $eFinancialYear, $eFinancialYearComparison);

			$h .= '<a href="'.$url.'" class="tab-item '.($tab === $view ? 'selected' : '').'">'.$this->getViewName($tab).'</a>';

		}

		return \main\DesignUi::getPageTabs($h, fold: TRUE);

	}

	public function getViewName(string $view): string {

		return match($view) {
			AnalysisLib::TAB_RESULT => s("Résultat"),
			AnalysisLib::TAB_TREASURY => s("Trésorerie"),
			AnalysisLib::TAB_VAT => s("TVA"),
			AnalysisLib::TAB_ASSETS => s("Patrimoine"),
			AnalysisLib::TAB_TOWN => s("En 3D"),
		};

	}

	public function getEmpty(): string {

		return \main\DesignUi::getBlockEmpty(
			s("Il n'y a aucune écriture comptable sur cet exercice"),
			s("Les analyses s'afficheront dès que vous aurez enregistré vos premières écritures comptables.")
		);

	}

	/**
	 * Une classe de comptes ventilée par poste, du plus gros au plus petit. Barres horizontales :
	 * les libellés comptables sont longs, ils tiennent mal sous une barre verticale.
	 *
	 * Les deux séries sont nommées librement : d'un onglet à l'autre elles comparent deux
	 * exercices ou deux mesures d'un même exercice.
	 */
	public function getBreakdownChart(string $title, array $breakdown, array $breakdownComparison, \Collection $cAccount, string $currentLabel, ?string $comparisonLabel): string {

		if($breakdown === []) {
			return '';
		}

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');
		\Asset::js('main', 'chart.js');
		\Asset::js('overview', 'analyze.js');

		$labels = [];
		$values = [];
		$valuesComparison = [];

		$hasComparison = ($comparisonLabel !== NULL and $breakdownComparison);

		foreach($breakdown as $account => $amount) {

			$labels[] = $this->getAccountName($account, $cAccount);
			$values[] = $amount;
			$valuesComparison[] = $breakdownComparison[$account] ?? 0;

		}

		$arguments = [
			json_encode($labels),
			json_encode($currentLabel),
			json_encode($values),
			json_encode($hasComparison ? $comparisonLabel : NULL),
			json_encode($hasComparison ? $valuesComparison : NULL),
		];

		// Hauteur de départ, pour que le graphique ait où se dessiner avant que le JS ne la
		// recalcule sur le nombre de lignes des libellés
		$height = (4 + count($labels) * ($hasComparison ? 2.8 : 2.6)).'rem';

		$h = '<div class="util-card dashboard-breakdown">';

			$h .= '<div class="util-card-title">';

				$h .= '<span>'.$title.'</span>';

				// L'état sélectionné est posé par le JS, qui relit le choix mémorisé au chargement
				$h .= '<span class="dashboard-breakdown-switch">';
					$h .= '<a data-type="bar" '.attr('onclick', 'AccountingAnalyze.switchBreakdown(this, "bar")').'>'.\Asset::icon('bar-chart-fill').'</a>';
					$h .= '<a data-type="doughnut" '.attr('onclick', 'AccountingAnalyze.switchBreakdown(this, "doughnut")').'>'.\Asset::icon('pie-chart-fill').'</a>';
				$h .= '</span>';

			$h .= '</div>';

			$h .= '<div class="dashboard-chart" style="height: '.$height.'">';
				$h .= '<canvas '.attr('onrender', 'AccountingAnalyze.createBreakdown(this, '.join(', ', $arguments).')').'></canvas>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	private function getAccountName(string $account, \Collection $cAccount): string {

		$cAccountFound = $cAccount->find(fn($e) => (int)$e['class'] === (int)$account);

		if($cAccountFound->empty()) {
			return $account;
		}

		return $cAccountFound->first()['description'];

	}

	/**
	 * L'usure du patrimoine : sur chaque poste, la valeur d'achat se décompose en ce qui reste et
	 * ce qui est déjà amorti. C'est une part d'un tout, donc un empilement — pas deux barres, qui
	 * signifieraient une comparaison entre deux exercices.
	 */
	public function getAmortizationChart(array $assets, \Collection $cAccount): string {

		if($assets === []) {
			return '';
		}

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');
		\Asset::js('main', 'chart.js');
		\Asset::js('overview', 'analyze.js');

		$arguments = [
			json_encode(array_map(fn($account) => $this->getAccountName($account, $cAccount), array_keys($assets))),
			json_encode(s("Valeur d'achat")),
			json_encode(s("Valeur nette comptable")),
			json_encode(array_values(array_map(fn($values) => $values['net'], $assets))),
			json_encode('#1a6277'),
			json_encode(s("Déjà amorti")),
			json_encode(array_values(array_map(fn($values) => $values['depreciation'], $assets))),
			json_encode('#ccdde2'),
		];

		$h = '<div class="util-card">';

			$h .= '<div class="util-card-title">'.s("Ce qui est déjà amorti").'</div>';

			$h .= '<div class="dashboard-chart" style="height: '.(4 + count($assets) * 3).'rem">';
				$h .= '<canvas '.attr('onrender', 'AccountingAnalyze.createStackedBreakdown(this, '.join(', ', $arguments).')').'></canvas>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une rangée de chiffres bruts, sans variation : [libellé => montant]. `$links` porte, par libellé, le lien
	 * qu'un chiffre propose sous sa valeur.
	 */
	public function getFigureCards(array $figures, array $links = []): string {

		$h = '<div class="util-cards util-cards-'.min(count($figures), 4).' dashboard-metrics">';

			foreach($figures as $label => $amount) {

				$h .= '<div class="util-card">';
					$h .= '<div class="util-figure-value">'.\util\TextUi::money($amount, precision: 0).'</div>';
					$h .= '<div class="util-figure-label">'.$label.'</div>';
					if(isset($links[$label])) {
						$h .= '<div class="util-mores">'.$links[$label].'</div>';
					}
				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	public function getVatCharts(array $vat): string {

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');
		\Asset::js('main', 'chart.js');
		\Asset::js('overview', 'analyze.js');

		$labels = array_map(fn($month) => mb_ucfirst(\util\DateUi::getMonthName((int)mb_substr($month['period'], 5, 2), type: 'short')), $vat);

		$h = '<div class="util-cards util-cards-1">';

			// Couleurs inversées par rapport aux produits et charges : c'est la TVA collectée qui
			// finira décaissée, la déductible est ce qu'on récupère
			$arguments = [
				json_encode($labels),
				json_encode(s("TVA collectée")),
				json_encode(array_map(fn($month) => $month['collected'], $vat)),
				json_encode(s("TVA déductible")),
				json_encode(array_map(fn($month) => $month['deductible'], $vat)),
				json_encode('#FF6A58'),
				json_encode('#2FBB75'),
			];

			$h .= '<div class="util-card">';
				$h .= '<div class="util-card-title">'.s("TVA collectée et déductible mois par mois").'</div>';
				$h .= '<div class="dashboard-chart">';
					$h .= '<canvas '.attr('onrender', 'AccountingAnalyze.createMonthlyFlows(this, '.join(', ', $arguments).')').'></canvas>';
				$h .= '</div>';
			$h .= '</div>';

			$arguments = [
				json_encode($labels),
				json_encode(s("Solde de TVA")),
				json_encode(array_map(fn($month) => $month['balance'], $vat)),
			];

			$h .= '<div class="util-card">';
				$h .= '<div class="util-card-title">'.s("Ce que la TVA du mois vous coûte ou vous rapporte").'</div>';
				$h .= '<div class="util-card-info">'.s("Au-dessus de zéro, la TVA collectée dépasse la déductible : le solde est à décaisser. En dessous, le mois dégage un crédit de TVA.").'</div>';
				$h .= '<div class="dashboard-chart">';
					$h .= '<canvas '.attr('onrender', 'AccountingAnalyze.createSignedBars(this, '.join(', ', $arguments).')').'></canvas>';
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le solde de clôture de chaque compte, plus le total dès qu'il y en a plusieurs — c'est le
	 * total qu'on lit ailleurs, il doit être rapprochable.
	 */
	public function getTreasuryFigures(array $accounts, \Collection $cAccount): string {

		$figures = [];

		foreach($accounts as $account => $values) {
			$figures[$this->getAccountName($account, $cAccount)] = $values['balance'];
		}

		if(count($accounts) > 1) {
			$figures[s("Trésorerie totale")] = array_sum(array_column($accounts, 'balance'));
		}

		return $this->getFigureCards($figures);

	}

	public function getTreasuryCharts(array $accounts, array $treasury, array $treasuryComparison, \Collection $cAccount, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): string {

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');
		\Asset::js('main', 'chart.js');
		\Asset::js('overview', 'analyze.js');

		$labels = array_map(fn($month) => mb_ucfirst(\util\DateUi::getMonthName((int)mb_substr($month['period'], 5, 2), type: 'short')), $treasury);

		$hasComparison = ($eFinancialYearComparison->notEmpty() and $treasuryComparison);

		$h = '<div class="util-cards util-cards-1">';

			// Empilé dès qu'il y a plusieurs comptes : la hauteur donne le total, les segments
			// disent de quoi il est fait. Un seul compte n'a rien à empiler, la courbe suffit —
			// et elle sait comparer deux exercices, ce que l'empilement ne peut pas faire.
			if(count($accounts) > 1) {

				$series = [];

				foreach($accounts as $account => $values) {
					$series[] = [
						'label' => $this->getAccountName($account, $cAccount),
						'values' => $values['months'],
					];
				}

				$arguments = [
					json_encode($labels),
					json_encode($series),
					json_encode(s("Trésorerie totale")),
				];

				$h .= '<div class="util-card">';
					$h .= '<div class="util-card-title">'.s("Solde de trésorerie à la fin de chaque mois").'</div>';
					$h .= '<div class="dashboard-chart">';
						$h .= '<canvas '.attr('onrender', 'AccountingAnalyze.createStackedMonthly(this, '.join(', ', $arguments).')').'></canvas>';
					$h .= '</div>';
				$h .= '</div>';

			} else {

				$arguments = [
					json_encode($labels),
					json_encode(self::getFinancialYearLabel($eFinancialYear)),
					json_encode(array_map(fn($month) => $month['balance'], $treasury)),
					json_encode($hasComparison ? self::getFinancialYearLabel($eFinancialYearComparison) : NULL),
					json_encode($hasComparison ? array_map(fn($month) => $month['balance'], $treasuryComparison) : NULL),
				];

				$h .= '<div class="util-card">';
					$h .= '<div class="util-card-title">'.s("Solde de trésorerie à la fin de chaque mois").'</div>';
					$h .= '<div class="dashboard-chart">';
						$h .= '<canvas '.attr('onrender', 'AccountingAnalyze.createCumulatedResult(this, '.join(', ', $arguments).')').'></canvas>';
					$h .= '</div>';
				$h .= '</div>';

			}

			$arguments = [
				json_encode($labels),
				json_encode(s("Encaissements")),
				json_encode(array_map(fn($month) => $month['in'], $treasury)),
				json_encode(s("Décaissements")),
				json_encode(array_map(fn($month) => $month['out'], $treasury)),
			];

			$h .= '<div class="util-card">';
				$h .= '<div class="util-card-title">'.s("Encaissements et décaissements mois par mois").'</div>';
				$h .= '<div class="dashboard-chart">';
					$h .= '<canvas '.attr('onrender', 'AccountingAnalyze.createMonthlyFlows(this, '.join(', ', $arguments).')').'></canvas>';
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les chiffres clés de l'exercice, en tuiles sous sa fiche : on arrive sur la page pour savoir où on en est.
	 */
	public function getResults(array $metrics, \financialYear\FinancialYear $eFinancialYearComparison): string {

		$h = '<h3 class="mt-2">'.s("Résultats").'</h3>';

		$figures = [];

		foreach($metrics as $metric => $values) {
			$figures[] = \main\DesignUi::getFigure(\util\TextUi::money($values['amount'], precision: 0), $this->getMetricName($metric), more: $this->getMetricVariation($values, $eFinancialYearComparison));
		}

		$h .= \main\DesignUi::getFigures($figures, 'mb-2');

		return $h;

	}

	/**
	 * Les graphiques de l'exercice, en fin de page, après les documents : ils détaillent les chiffres clés,
	 * qui suffisent à qui vient chercher un document.
	 */
	public function getCharts(\structure\Structure $eStructure, array $keyBalances, array $keyBalancesComparison, array $monthly, array $monthlyComparison, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, ?string $townEntry): string {

		$h = '';

		if($townEntry !== NULL) {
			$h .= new \town\PreviewUi()->get($eFinancialYear, $townEntry, \town\PreviewUi::urlScene($eStructure, $eFinancialYear));
		}

		$h .= new SigUi()->getChart($keyBalances, $keyBalancesComparison, $eFinancialYear, $eFinancialYearComparison);

		$h .= $this->getMonthlyCharts($monthly, $monthlyComparison, $eFinancialYear, $eFinancialYearComparison);

		return $h;

	}

	/**
	 * Les quatre indicateurs se lisent tous dans le même sens : plus haut vaut mieux. La couleur
	 * peut donc suivre le signe, contrairement au tableau des SIG où figurent aussi des charges.
	 * Un écart que l'écran ne montre pas n'a pas de couleur : deux montants égaux à l'euro, tels
	 * qu'ils s'affichent, s'écrivent « = », et un pourcentage arrondi à zéro « 0 % ». Un indicateur
	 * à 0 € des deux côtés n'a rien à comparer et n'écrit rien.
	 */
	private function getMetricVariation(array $values, \financialYear\FinancialYear $eFinancialYearComparison): string {

		if($values['comparison'] === NULL) {
			return '';
		}

		$compared = s("par rapport à {year}", ['year' => $eFinancialYearComparison->getLabel()]);

		// getMetrics() rend les deux montants arrondis à l'euro, et -0 vaut 0
		if($values['amount'] === $values['comparison']) {
			return ($values['amount'] === 0.0) ? '' : \main\DesignUi::getFigureVariation('=', '', $compared);
		}

		if($values['percent'] === NULL) {
			return \main\DesignUi::getFigureVariation(s("Non comparable à {value}", $eFinancialYearComparison->getLabel()));
		}

		// round() rend -0 sur une petite baisse, qui s'écrit « 0 % » comme une petite hausse
		$percent = (int)$values['percent'];

		if($percent > 0) {
			$tone = 'good';
		} else if($percent < 0) {
			$tone = 'bad';
		} else {
			$tone = '';
		}

		return \main\DesignUi::getFigureVariation(s("{value} %", (($percent > 0) ? '+' : '').$percent), $tone, $compared);

	}

	private function getMetricName(string $metric): string {

		return match($metric) {
			AnalysisLib::METRIC_TURNOVER => s("Chiffre d'affaires"),
			AnalysisLib::METRIC_EBE => s("Excédent brut d'exploitation"),
			AnalysisLib::METRIC_RESULT => s("Résultat net"),
			AnalysisLib::METRIC_TREASURY => s("Trésorerie à la clôture"),
		};

	}

	public function getMonthlyCharts(array $monthly, array $monthlyComparison, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): string {

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');
		\Asset::js('main', 'chart.js');
		\Asset::js('overview', 'analyze.js');

		$labels = array_map(fn($month) => mb_ucfirst(\util\DateUi::getMonthName((int)mb_substr($month['period'], 5, 2), type: 'short')), $monthly);

		$hasComparison = ($eFinancialYearComparison->notEmpty() and $monthlyComparison);

		// Le libellé suit le mode : un exercice au livre des recettes ne parle pas de produits et de
		// charges, il parle de recettes et de dépenses, comme son nom et comme les chiffres affichés
		// juste au-dessus.
		if($eFinancialYear->isCashReceipts()) {

			$incomeLabel = s("Recettes");
			$expenseLabel = s("Dépenses");
			$flowsTitle = s("Recettes et dépenses mois par mois");
			$cumulatedTitle = s("Recettes moins dépenses depuis le 1er janvier");

		} else {

			$incomeLabel = s("Produits");
			$expenseLabel = s("Charges");
			$flowsTitle = s("Produits et charges mois par mois");
			$cumulatedTitle = s("Résultat cumulé depuis l'ouverture");

		}

		$h = '<div class="util-cards util-cards-2">';

			$arguments = [
				json_encode($labels),
				json_encode($incomeLabel),
				json_encode(array_map(fn($month) => $month['income'], $monthly)),
				json_encode($expenseLabel),
				json_encode(array_map(fn($month) => $month['expense'], $monthly)),
			];

			$h .= '<div class="util-card">';
				$h .= '<div class="util-card-title">'.$flowsTitle.'</div>';
				$h .= '<div class="dashboard-chart">';
					$h .= '<canvas '.attr('onrender', 'AccountingAnalyze.createMonthlyFlows(this, '.join(', ', $arguments).')').'></canvas>';
				$h .= '</div>';
			$h .= '</div>';

			$arguments = [
				json_encode($labels),
				json_encode(self::getFinancialYearLabel($eFinancialYear)),
				json_encode(array_map(fn($month) => $month['result'], $monthly)),
				json_encode($hasComparison ? self::getFinancialYearLabel($eFinancialYearComparison) : NULL),
				json_encode($hasComparison ? array_map(fn($month) => $month['result'], $monthlyComparison) : NULL),
			];

			$h .= '<div class="util-card">';
				$h .= '<div class="util-card-title">'.$cumulatedTitle.'</div>';
				$h .= '<div class="dashboard-chart">';
					$h .= '<canvas '.attr('onrender', 'AccountingAnalyze.createCumulatedResult(this, '.join(', ', $arguments).')').'></canvas>';
				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

}
?>
