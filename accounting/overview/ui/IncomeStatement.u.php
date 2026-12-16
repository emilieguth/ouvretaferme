<?php
namespace overview;

class IncomeStatementUi {

	public function __construct() {
		\Asset::css('overview', 'incomeStatement.css');
	}

	public function getEmpty(): string {

		return \main\DesignUi::getBlockEmpty(
			s("Il n'y a aucune écriture comptable sur cet exercice"),
			s("Le compte de résultat s'affichera dès que vous aurez enregistré vos premières écritures comptables.")
		);

	}

	/**
	 * La recherche du compte de résultat, repliée dans l'en-tête : la vue et l'exercice comparé.
	 *
	 * Mode navigation, parce que la page recalcule le compte de résultat pour chaque critère.
	 */
	public function getOmnibox(\Search $search, \Collection $cFinancialYear, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): string {

		$groups = self::getOmniboxGroups();

		$suggestions = [];
		$tokens = [];

		$detailed = [
			'group' => $groups['type'],
			'value' => 'type:'.IncomeStatementLib::VIEW_DETAILED,
			'label' => s("Vue détaillée"),
		];

		if($search->get('type') === IncomeStatementLib::VIEW_DETAILED) {
			$tokens[] = $detailed + ['url' => \util\HttpUi::removeArgument(LIME_REQUEST, 'type')];
		} else {
			$suggestions[] = $detailed + ['url' => \util\HttpUi::setArgument(LIME_REQUEST, 'type', IncomeStatementLib::VIEW_DETAILED)];
		}

		// Le jeton et la croix retirent la comparaison par 0 et non par l'absence du paramètre : c'est la
		// seule valeur qui écarte toute comparaison, y compris celle que la page poserait d'office
		foreach($cFinancialYear as $eFinancialYearOther) {

			if($eFinancialYearOther->is($eFinancialYear)) {
				continue;
			}

			$item = [
				'group' => $groups['financialYearComparison'],
				'value' => 'financialYearComparison:'.$eFinancialYearOther['id'],
				'label' => s("Exercice {value}", $eFinancialYearOther->getLabel()),
			];

			if($eFinancialYearOther->is($eFinancialYearComparison)) {
				$tokens[] = $item + ['url' => \util\HttpUi::setArgument(LIME_REQUEST, 'financialYearComparison', 0)];
			} else {
				$suggestions[] = $item + ['url' => \util\HttpUi::setArgument(LIME_REQUEST, 'financialYearComparison', $eFinancialYearOther['id'])];
			}

		}

		$clear = \util\HttpUi::setArgument(LIME_REQUEST, 'financialYearComparison', 0);
		$clear = \util\HttpUi::removeArgument($clear, 'type');

		$available = [];

		foreach(array_unique(array_column($suggestions, 'group')) as $group) {
			$available[] = ($available === []) ? $group : mb_strtolower($group);
		}

		return \main\OmniboxUi::get(
			suggestions: $suggestions,
			tokens: $tokens,
			placeholder: ($available === []) ? NULL : implode(', ', $available).'...',
			clear: ($tokens === []) ? NULL : $clear,
			folded: TRUE,
			chips: [$groups['type']],
			familyAside: TRUE
		);

	}

	public static function getOmniboxGroups(): array {

		return [
			'type' => s("Vue"),
			'financialYearComparison' => s("Comparaison"),
		];

	}

	public function getTHead(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison): string  {

		$h = '<tr class="overview_group-title">';
			$h .= $this->getTHeadCells(s("Charges"), $eFinancialYear, $eFinancialYearComparison);
			$h .= $this->getTHeadCells(s("Produits"), $eFinancialYear, $eFinancialYearComparison);
		$h .= '</tr>';

		return $h;
	}

	/**
	 * Empilés, les intitulés d'exercice passent à la ligne : leur largeur est celle que la feuille
	 * donne aux colonnes de montants, la même dans les charges et dans les produits.
	 */
	private function getTHeadCells(string $label, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, bool $isStacked = FALSE): string {

		$class = $isStacked ? 'text-center' : 'text-center td-min-content';

		$h = '<th colspan="2">'.$label.'</th>';
		$h .= '<th class="'.$class.'">'.s("Exercice {value}", $eFinancialYear->getLabel()).'</th>';
		if($eFinancialYearComparison->notEmpty()) {
			$h .= '<th class="'.$class.'">'.s("Exercice {value}", $eFinancialYearComparison->getLabel()).'</th>';
		}

		return $h;

	}

	public function generateTotals(array $resultData): array {

		return [
			'operatingExpense' => [
				'current' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $resultData['expenses']['operating'])),
				'comparison' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['comparison'], $resultData['expenses']['operating'])),
			],
			'financialExpense' => [
				'current' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $resultData['expenses']['financial'])),
				'comparison' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['comparison'], $resultData['expenses']['financial'])),
			],
			'exceptionalExpense' => [
				'current' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $resultData['expenses']['exceptional'])),
				'comparison' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['comparison'], $resultData['expenses']['exceptional'])),
			],
			'operatingIncome' => [
				'current' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $resultData['incomes']['operating'])),
				'comparison' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['comparison'], $resultData['incomes']['operating'])),
			],
			'financialIncome' => [
				'current' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $resultData['incomes']['financial'])),
				'comparison' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['comparison'], $resultData['incomes']['financial'])),
			],
			'exceptionalIncome' => [
				'current' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['current'], $resultData['incomes']['exceptional'])),
				'comparison' => array_sum(array_map(fn($data) => ($data['isSummary'] ?? FALSE) ? 0 : $data['comparison'], $resultData['incomes']['exceptional'])),
			],
		];

	}

	/**
	 * Le résultat s'inscrit du côté qui manque de montant pour rejoindre l'autre : un bénéfice gonfle
	 * les charges, une perte gonfle les produits. Le sens se juge sur la différence arrondie au centime,
	 * qu'un résidu de calcul ne fait pas passer pour un bénéfice. Un résultat nul est un résultat : il
	 * s'écrit 0 sur la ligne que l'autre exercice ouvre. Quand aucun exercice n'a de bénéfice ni de
	 * perte (les deux nuls, ou le seul exercice nul), une ligne « Résultat de l'exercice » le porte côté
	 * charges, comme les modèles de compte de résultat, qui gardent une ligne pour le résultat (ANC 2018-06, art. 422-1).
	 */
	public function generateResult(array $totals, bool $hasComparison): array {

		$totalExpensesCurrent = $totals['operatingExpense']['current'] + $totals['financialExpense']['current'] + $totals['exceptionalExpense']['current'];
		$totalIncomesCurrent = $totals['operatingIncome']['current'] + $totals['financialIncome']['current'] + $totals['exceptionalIncome']['current'];
		$differenceCurrent = $totalIncomesCurrent - $totalExpensesCurrent;
		$signCurrent = (round($differenceCurrent, 2) <=> 0);

		$differencePrevious = 0.0;
		$signPrevious = 0;

		if($hasComparison) {
			$totalExpensesPrevious = $totals['operatingExpense']['comparison'] + $totals['financialExpense']['comparison'] + $totals['exceptionalExpense']['comparison'];
			$totalIncomesPrevious = $totals['operatingIncome']['comparison'] + $totals['financialIncome']['comparison'] + $totals['exceptionalIncome']['comparison'];
			$differencePrevious = $totalIncomesPrevious - $totalExpensesPrevious;
			$signPrevious = (round($differencePrevious, 2) <=> 0);
		}

		$hasProfit = ($signCurrent > 0 or $signPrevious > 0);
		$hasLoss = ($signCurrent < 0 or $signPrevious < 0);

		// Le montant d'un exercice sur la ligne d'un sens : son résultat, 0 s'il est nul, rien s'il va dans l'autre sens
		$cell = fn(int $sign, float $difference, int $side): ?float => match($sign) {
			$side => abs($difference),
			0 => 0.0,
			default => NULL
		};

		$resultExpenses = NULL;
		$resultIncomes = NULL;

		if($hasProfit or $hasLoss === FALSE) {
			$resultExpenses = [
				'label' => $hasProfit ? s("Résultat de l'exercice (bénéfice)") : s("Résultat de l'exercice"),
				'current' => $cell($signCurrent, $differenceCurrent, 1),
				'comparison' => $hasComparison ? $cell($signPrevious, $differencePrevious, 1) : NULL,
			];
		}

		if($hasLoss) {
			$resultIncomes = [
				'label' => s("Résultat de l'exercice (perte)"),
				'current' => $cell($signCurrent, $differenceCurrent, -1),
				'comparison' => $hasComparison ? $cell($signPrevious, $differencePrevious, -1) : NULL,
			];
		}

		return [
			'result' => [
				'expenses' => $resultExpenses,
				'incomes' => $resultIncomes,
			],
			'total' => [
				'expenses' => [
					'current' => $totalExpensesCurrent + ($signCurrent > 0 ? $differenceCurrent : 0),
					'comparison' => $hasComparison === FALSE ? 0 : $totalExpensesPrevious + ($signPrevious > 0 ? $differencePrevious : 0),
				],
				'incomes' => [
					'current' => $totalIncomesCurrent + ($signCurrent < 0 ? abs($differenceCurrent) : 0),
					'comparison' => $hasComparison === FALSE ? 0 : $totalIncomesPrevious + ($signPrevious < 0 ? abs($differencePrevious) : 0),
				],
			],
		];

	}

	/**
	 * Montant du tableau web. Les méthodes getPdf* gardent \util\TextUi::money() : le document
	 * reste en noir.
	 */
	private function money(float $amount): string {

		$money = \util\TextUi::money($amount, precision: 0);

		return ($amount < 0) ? '<span class="color-danger">'.$money.'</span>' : $money;

	}

	public function getTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYearComparison, \financialYear\FinancialYear $eFinancialYear, array $resultData, \Collection $cAccount, bool $displaySummary): string {

		$hasComparison = $eFinancialYearComparison->notEmpty();

		if($eFinancialYear['endDate'] > \Clock::date()) {
			$date = \Clock::date();
		} else {
			$date = $eFinancialYear['endDate'];
		}

		$columns = $hasComparison ? 4 : 3;
		$title = s("{structure} - exercice {year}<br />Compte de résultat au {date}", ['structure' => encode($eStructure['legalName']), 'year' => $eFinancialYear->getLabel(), 'date' => \util\DateUi::numeric($date)]);

		$totals = $this->generateTotals($resultData);
		$result = $this->generateResult($totals, $hasComparison);

		// Les charges et les produits en regard demandent 731 px : en deçà, ils s'empilent.
		$h = '<div class="util-overflow-frame stick-xs hide-sm-down">';

			$h .= '<table class="income-statement-table tr-even overview tr-hover">';

				$h .= '<thead class="thead-sticky">';

					$h .= '<tr class="overview_row_sizing">';
						$h .= '<td colspan="'.$columns.'"></td>';
						$h .= '<td colspan="'.$columns.'"></td>';
					$h .= '</tr>';

					$h .= '<tr class="overview_row-title">';
						$h .= '<th class="text-center" colspan="'.($columns * 2).'">'.$title.'</th>';
					$h .= '</tr>';

					$h .= $this->getTHead($eFinancialYear, $eFinancialYearComparison);

				$h .= '</thead>';

				$h .= '<tbody>';

					foreach(['operating', 'financial', 'exceptional'] as $type) {

						$h .= $this->displaySubCategoryLines($eStructure, $resultData['expenses'][$type], $resultData['incomes'][$type], $cAccount, $hasComparison);

						$h .= $this->displaySubTotal($totals, $type, $hasComparison);

					}

					if($result['result']['expenses'] !== NULL or $result['result']['incomes'] !== NULL) {

						$h .= '<tr class="overview_group-total">';
							$h .= $this->getResultCells('td', $result['result']['expenses'], $hasComparison, FALSE);
							$h .= $this->getResultCells('td', $result['result']['incomes'], $hasComparison, TRUE);
						$h .= '</tr>';

					}

					$h .= '<tr class="overview_group-total tr-bold">';
						$h .= $this->getSideCells('th', s("Total général"), $result['total']['expenses']['current'], $result['total']['expenses']['comparison'], $hasComparison, FALSE);
						$h .= $this->getSideCells('th', s("Total général"), $result['total']['incomes']['current'], $result['total']['incomes']['comparison'], $hasComparison, TRUE);
					$h .= '</tr>';

				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		$h .= '<div class="util-overflow-frame stick-xs hide-md-up">';
			$h .= $this->getStackedTable($eStructure, $eFinancialYear, $eFinancialYearComparison, $resultData, $cAccount, $totals, $result, 'expenses', $title);
			$h .= $this->getStackedTable($eStructure, $eFinancialYear, $eFinancialYearComparison, $resultData, $cAccount, $totals, $result, 'incomes', NULL);
		$h .= '</div>';

		return $h;

	}

	private function getStackedTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, array $resultData, \Collection $cAccount, array $totals, array $result, string $category, ?string $title): string {

		$hasComparison = $eFinancialYearComparison->notEmpty();
		$columns = $hasComparison ? 4 : 3;
		[$suffix, $label] = match($category) {
			'expenses' => ['Expense', s("Charges")],
			'incomes' => ['Income', s("Produits")],
		};

		$h = '<table class="income-statement-table income-statement-table-stacked tr-even overview tr-hover'.($category === 'expenses' ? ' mb-2' : '').'">';

			$h .= '<thead class="thead-sticky">';

				if($title !== NULL) {
					$h .= '<tr class="overview_row-title">';
						$h .= '<th class="text-center" colspan="'.$columns.'">'.$title.'</th>';
					$h .= '</tr>';
				}

				$h .= '<tr class="overview_group-title">';
					$h .= $this->getTHeadCells($label, $eFinancialYear, $eFinancialYearComparison, TRUE);
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody>';

				foreach(['operating', 'financial', 'exceptional'] as $type) {

					foreach($resultData[$category][$type] as $line) {
						$h .= '<tr class="overview_line">';
							$h .= $this->getLineCells($eStructure, $line, $cAccount, $hasComparison, FALSE);
						$h .= '</tr>';
					}

					$h .= '<tr class="overview_group-total tr-bold">';
						$h .= $this->getSideCells('th', $this->getTitle($category, $type), $totals[$type.$suffix]['current'], $totals[$type.$suffix]['comparison'], $hasComparison, FALSE);
					$h .= '</tr>';

				}

				if($result['result'][$category] !== NULL) {
					$h .= '<tr class="overview_group-total">';
						$h .= $this->getResultCells('td', $result['result'][$category], $hasComparison, FALSE);
					$h .= '</tr>';
				}

				$h .= '<tr class="overview_group-total tr-bold">';
					$h .= $this->getSideCells('th', s("Total général"), $result['total'][$category]['current'], $result['total'][$category]['comparison'], $hasComparison, FALSE);
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	private function getResultCells(string $tag, ?array $result, bool $hasComparison, bool $isSplit): string {

		return $this->getSideCells($tag, $result['label'] ?? NULL, $result['current'] ?? NULL, $result['comparison'] ?? NULL, $hasComparison, $isSplit);

	}

	private function displaySubTotal(array $totals, string $type, bool $hasComparison): string {

		$h = '<tr class="overview_group-total tr-bold">';

			$h .= $this->getSideCells(
				'th',
				$this->getTitle('expenses', $type),
				$totals[$type.'Expense']['current'],
				$hasComparison ? $totals[$type.'Expense']['comparison'] : NULL,
				$hasComparison,
				FALSE
			);
			$h .= $this->getSideCells(
				'th',
				$this->getTitle('incomes', $type),
				$totals[$type.'Income']['current'],
				$hasComparison ? $totals[$type.'Income']['comparison'] : NULL,
				$hasComparison,
				TRUE
			);

		$h .= '</tr>';

		return $h;

	}

	private function displaySubCategoryLines(\structure\Structure $eStructure, array $expenses, array $incomes, \Collection $cAccount, bool $hasComparison): string {

		$h = '';

		while(count($expenses) > 0 or count($incomes) > 0) {

			$expense = array_shift($expenses);
			$income = array_shift($incomes);

			$h .= '<tr class="overview_line">';
				$h .= $this->getLineCells($eStructure, $expense, $cAccount, $hasComparison, FALSE);
				$h .= $this->getLineCells($eStructure, $income, $cAccount, $hasComparison, TRUE);
			$h .= '</tr>';

		}

		return $h;

	}

	private function getLineCells(\structure\Structure $eStructure, ?array $line, \Collection $cAccount, bool $hasComparison, bool $isSplit): string {

		if($line === NULL) {

			$h = '<td'.($isSplit ? ' class="income-statement-td-split"' : '').'></td>';
			$h .= '<td></td>';
			$h .= '<td class="income-statement-td-amount"></td>';
			if($hasComparison) {
				$h .= '<td class="income-statement-td-amount"></td>';
			}

			return $h;

		}

		$eAccount = $cAccount->find(fn($e) => $e['class'] === (string)$line['class'], limit: 1, default: new \account\Account());

		if($eAccount->empty()) {
			$eAccount = $cAccount->find(fn($e) => $e['class'] === substr((string)$line['class'], 0, 2), limit: 1, default: new \account\Account());
		}

		$bold = ($line['isSummary'] ?? FALSE) ? ' td-bold' : '';

		$h = '<td class="text-end td-min-content'.($isSplit ? ' income-statement-td-split' : '').$bold.'">';
			$h .= new CommonUi()->getDropdownClass($eStructure, $eStructure['eFinancialYear'], $line['class']);
		$h .= '</td>';
		$h .= '<td class="'.trim($bold).'">'.encode($eAccount['description']).'</td>';
		$h .= '<td class="text-end income-statement-td-amount'.$bold.'">'.$this->money($line['current']).'</td>';
		if($hasComparison) {
			$h .= '<td class="text-end income-statement-td-amount'.$bold.'">'.$this->money($line['comparison']).'</td>';
		}

		return $h;

	}

	private function getSideCells(string $tag, ?string $label, ?float $current, ?float $comparison, bool $hasComparison, bool $isSplit): string {

		$h = '<'.$tag.' colspan="2"'.($isSplit ? ' class="income-statement-td-split"' : '').'>'.($label ?? '').'</'.$tag.'>';
		$h .= '<'.$tag.' class="text-end income-statement-td-amount">'.($current === NULL ? '' : $this->money($current)).'</'.$tag.'>';
		if($hasComparison) {
			$h .= '<'.$tag.' class="text-end income-statement-td-amount">'.($comparison === NULL ? '' : $this->money($comparison)).'</'.$tag.'>';
		}

		return $h;

	}

	public function getTitle(string $category, string $type) {

		return match($category) {
			'expenses' => match($type) {
				'exceptional' => s("Total charges exceptionnelles"),
				'financial' => s("Total charges financières"),
				'operating' => s("Total charges d'exploitation"),
			},
			'incomes' => match($type) {
				'exceptional' => s("Total produits exceptionnels"),
				'financial' => s("Total produits financiers"),
				'operating' => s("Total produits d'exploitation"),
			},
		};

	}
	/**
	 * Le compte de résultat en compte : les charges à gauche, les produits à droite.
	 *
	 * Un seul tableau et non deux tableaux côte à côte. Les deux côtés n'ont jamais
	 * le même nombre de lignes (24 charges d'exploitation contre 7 produits sur
	 * l'exercice 2025 du GAEC L'Escar'pade), et deux tableaux indépendants font
	 * tomber le total d'exploitation d'un côté à la hauteur des lignes de détail de
	 * l'autre : les sous-totaux et le total général, qui sont ce qu'on lit en
	 * premier, se retrouvaient à trente centimètres l'un de l'autre. Les deux moitiés
	 * d'une même ligne appartiennent ici à la même `<tr>`, donc rien ne peut les
	 * décaler, quelle que soit la longueur des libellés.
	 *
	 * Le résultat s'écrit du côté qui manque de montant pour rejoindre l'autre, comme
	 * le veut la présentation en compte.
	 */
	public function getPdfFacing(
		\Collection $cAccount,
		array $resultData,
		array $totals,
		\financialYear\FinancialYear $eFinancialYear,
		\financialYear\FinancialYear $eFinancialYearComparison,
		?array $resultExpenses,
		?array $resultIncomes,
		array $totalExpenses,
		array $totalIncomes
	): string {

		$hasComparison = $eFinancialYearComparison->notEmpty();

		$h = '<table class="pdf-table-bordered pdf-facing-table">';

			$h .= '<colgroup>';
				for($side = 0; $side < 2; $side++) {
					$h .= '<col style="width: '.($hasComparison ? '26%' : '32%').'" />';
					$h .= '<col style="width: '.($hasComparison ? '12%' : '18%').'" />';
					if($hasComparison) {
						$h .= '<col style="width: 12%" />';
					}
				}
			$h .= '</colgroup>';

			$h .= '<thead>';

				$h .= '<tr class="pdf-facing-heading">';
					$h .= '<th colspan="'.($hasComparison ? 3 : 2).'">'.s("Charges").'</th>';
					$h .= '<th colspan="'.($hasComparison ? 3 : 2).'" class="pdf-facing-split">'.s("Produits").'</th>';
				$h .= '</tr>';

				$h .= '<tr>';
					foreach([FALSE, TRUE] as $isSplit) {
						$h .= '<th'.($isSplit ? ' class="pdf-facing-split"' : '').'>'.s("Poste").'</th>';
						$h .= '<th class="text-end">'.$eFinancialYear->getLabel().'</th>';
						if($hasComparison) {
							$h .= '<th class="text-end">'.$eFinancialYearComparison->getLabel().'</th>';
						}
					}
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody>';

				foreach(['operating', 'financial', 'exceptional'] as $type) {

					$expenses = $resultData['expenses'][$type];
					$incomes = $resultData['incomes'][$type];

					for($index = 0; $index < max(count($expenses), count($incomes)); $index++) {

						$h .= '<tr class="overview_line">';
							$h .= $this->getPdfFacingLine($expenses[$index] ?? NULL, $cAccount, $hasComparison, FALSE);
							$h .= $this->getPdfFacingLine($incomes[$index] ?? NULL, $cAccount, $hasComparison, TRUE);
						$h .= '</tr>';

					}

					$h .= '<tr class="overview_group-total tr-bold">';
						$h .= $this->getPdfFacingCells($this->getTitle('expenses', $type), $totals[$type.'Expense']['current'], $hasComparison ? $totals[$type.'Expense']['comparison'] : NULL, $hasComparison, FALSE);
						$h .= $this->getPdfFacingCells($this->getTitle('incomes', $type), $totals[$type.'Income']['current'], $hasComparison ? $totals[$type.'Income']['comparison'] : NULL, $hasComparison, TRUE);
					$h .= '</tr>';

				}

				if($resultExpenses !== NULL or $resultIncomes !== NULL) {

					$h .= '<tr class="overview_line tr-bold">';
						$h .= $this->getPdfFacingCells($resultExpenses['label'] ?? NULL, $resultExpenses['current'] ?? NULL, $resultExpenses['comparison'] ?? NULL, $hasComparison, FALSE);
						$h .= $this->getPdfFacingCells($resultIncomes['label'] ?? NULL, $resultIncomes['current'] ?? NULL, $resultIncomes['comparison'] ?? NULL, $hasComparison, TRUE);
					$h .= '</tr>';

				}

				$h .= '<tr class="overview_line tr-bold pdf-tr-title text-upper">';
					$h .= $this->getPdfFacingCells(s("Total général"), $totalExpenses['current'], $hasComparison ? $totalExpenses['comparison'] : NULL, $hasComparison, FALSE);
					$h .= $this->getPdfFacingCells(s("Total général"), $totalIncomes['current'], $hasComparison ? $totalIncomes['comparison'] : NULL, $hasComparison, TRUE);
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Une moitié de ligne de détail, ou trois cellules vides quand ce côté n'a plus
	 * de ligne à écrire en regard.
	 */
	private function getPdfFacingLine(?array $line, \Collection $cAccount, bool $hasComparison, bool $isSplit): string {

		if($line === NULL) {
			return $this->getPdfFacingCells(NULL, NULL, NULL, $hasComparison, $isSplit);
		}

		$eAccount = $cAccount->find(fn($e) => $e['class'] === (string)$line['class'], limit: 1, default: new \account\Account());

		if($eAccount->empty()) {
			$eAccount = $cAccount->find(fn($e) => $e['class'] === mb_substr((string)$line['class'], 0, 2), limit: 1, default: new \account\Account());
		}

		return $this->getPdfFacingCells(
			encode($line['class'].' '.$eAccount['description']),
			$line['current'],
			$hasComparison ? $line['comparison'] : NULL,
			$hasComparison,
			$isSplit,
			$line['isSummary'] ?? FALSE
		);

	}

	/**
	 * Les cellules d'un côté : le libellé puis un montant par exercice.
	 *
	 * Le gras vit sur les cellules et non sur la ligne : une ligne de synthèse d'un
	 * côté fait face à une ligne ordinaire de l'autre.
	 */
	private function getPdfFacingCells(?string $label, ?float $current, ?float $comparison, bool $hasComparison, bool $isSplit, bool $isBold = FALSE): string {

		$classes = trim(($isSplit ? 'pdf-facing-split ' : '').($isBold ? 'td-bold' : ''));

		$h = '<td'.($classes === '' ? '' : ' class="'.$classes.'"').'>'.($label ?? '').'</td>';
		$h .= '<td class="text-end'.($isBold ? ' td-bold' : '').'">'.($current === NULL ? '' : \util\TextUi::money($current, precision: 0)).'</td>';

		if($hasComparison) {
			$h .= '<td class="text-end'.($isBold ? ' td-bold' : '').'">'.($comparison === NULL ? '' : \util\TextUi::money($comparison, precision: 0)).'</td>';
		}

		return $h;

	}

}
?>
