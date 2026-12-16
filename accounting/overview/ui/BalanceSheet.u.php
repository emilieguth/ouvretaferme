<?php
namespace overview;

class BalanceSheetUi {

	public function __construct() {
		\Asset::css('overview', 'balance.css');
	}

	public function getEmpty(): string {

		return \main\DesignUi::getBlockEmpty(
			s("Il n'y a aucune écriture comptable sur cet exercice"),
			s("Le bilan s'affichera dès que vous aurez enregistré vos premières écritures comptables.")
		);

	}

	/**
	 * La recherche du bilan, repliée dans l'en-tête : la vue, l'exercice comparé et les montants.
	 *
	 * Mode navigation, parce que la page recalcule le bilan pour chaque critère. Les adresses partent de
	 * la requête et non de l'adresse du bilan, pour garder le bilan d'ouverture ou de clôture choisi par
	 * son onglet (`balanceType`).
	 */
	public function getOmnibox(\Search $search, \Collection $cFinancialYear, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, bool $hasDetailedSibling): string {

		$groups = self::getOmniboxGroups();

		$suggestions = [];
		$tokens = [];

		// L'onglet détaillé, quand le bilan affiché en a un, montre déjà la vue : la proposer ou la
		// marquer en jeton dirait deux fois la même chose
		if($hasDetailedSibling === FALSE) {

			if($search->get('type') === BalanceSheetLib::VIEW_DETAILED) {
				$tokens[] = [
					'group' => $groups['type'],
					'value' => 'type:'.BalanceSheetLib::VIEW_DETAILED,
					'label' => s("Vue détaillée"),
					'url' => \util\HttpUi::removeArgument(LIME_REQUEST, 'type'),
				];
			} else {
				$suggestions[] = [
					'group' => $groups['type'],
					'value' => 'type:'.BalanceSheetLib::VIEW_DETAILED,
					'label' => s("Vue détaillée"),
					'url' => \util\HttpUi::setArgument(LIME_REQUEST, 'type', BalanceSheetLib::VIEW_DETAILED),
				];
			}

		}

		foreach($cFinancialYear as $eFinancialYearOther) {

			if($eFinancialYearOther->is($eFinancialYear)) {
				continue;
			}

			$item = [
				'group' => $groups['financialYearComparison'],
				'value' => 'financialYearComparison:'.$eFinancialYearOther['id'],
				'label' => s("Exercice {value}", $eFinancialYearOther->getLabel()),
			];

			// Le jeton se pose aussi sur la comparaison par défaut, et se retire par 0 et non par l'absence
			// du paramètre : sans valeur explicite, la comparaison par défaut se réappliquerait
			if($eFinancialYearOther->is($eFinancialYearComparison)) {
				$tokens[] = $item + ['url' => \util\HttpUi::setArgument(LIME_REQUEST, 'financialYearComparison', 0)];
			} else {
				$suggestions[] = $item + ['url' => \util\HttpUi::setArgument(LIME_REQUEST, 'financialYearComparison', $eFinancialYearOther['id'])];
			}

		}

		$netOnly = [
			'group' => $groups['netOnly'],
			'value' => 'netOnly:1',
			'label' => s("Net uniquement"),
		];

		if($search->get('netOnly')) {
			$tokens[] = $netOnly + ['url' => \util\HttpUi::removeArgument(LIME_REQUEST, 'netOnly')];
		} else {
			$suggestions[] = $netOnly + ['url' => \util\HttpUi::setArgument(LIME_REQUEST, 'netOnly', 1)];
		}

		$clear = \util\HttpUi::setArgument(LIME_REQUEST, 'financialYearComparison', 0);
		$clear = \util\HttpUi::removeArgument($clear, 'netOnly');

		if($hasDetailedSibling === FALSE) {
			$clear = \util\HttpUi::removeArgument($clear, 'type');
		}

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
			chips: [$groups['type'], $groups['netOnly']],
			familyAside: TRUE
		);

	}

	public static function getOmniboxGroups(): array {

		return [
			'type' => s("Vue"),
			'financialYearComparison' => s("Comparaison"),
			'netOnly' => s("Montants"),
		];

	}

	/**
	 * Montant du tableau web : un solde négatif au bilan est une information — perte, report à
	 * nouveau débiteur, compte de tiers du mauvais côté — et doit se repérer.
	 * Les méthodes getPdf* gardent \util\TextUi::money() : le document reste en noir.
	 */
	private function money(float $amount): string {

		$money = \util\TextUi::money($amount, precision: 0);

		return ($amount < 0) ? '<span class="color-danger">'.$money.'</span>' : $money;

	}

	public function getTable(
		\structure\Structure $eStructure,
		\financialYear\FinancialYear $eFinancialYear,
		\financialYear\FinancialYear $eFinancialYearComparison,
		array $balanceSheetData,
		array $balanceSheetGroups,
		array $totals,
		\Collection $cAccount,
		bool $hasDetail,
		bool $isOpening,
		bool $isProvisional = FALSE,
	): string {

		if($isOpening) {

			$date = $eFinancialYear['startDate'];
			$title = $isProvisional ? s("Bilan d'ouverture provisoire") : s("Bilan d'ouverture");

		} else {

			if($eFinancialYear['endDate'] > \Clock::date()) {
				$date = \Clock::date();
			} else {
				$date = $eFinancialYear['endDate'];
			}
			$title = $isProvisional ? s("Bilan de clôture provisoire") : s("Bilan de clôture");

		}

		$hasComparison = $eFinancialYearComparison->notEmpty();
		$netOnly = GET('netOnly', 'bool', FALSE);

		$columnsAssets = 2 + ($netOnly ? 1 : 3) * ($hasComparison ? 2 : 1);
		// Le passif n'a pas de colonne d'amortissements : le modèle de bilan des associations ne lui donne que l'exercice
		$columnsLiabilities = 2 + ($netOnly ? 1 : 2) * ($hasComparison ? 2 : 1);

		$h = '<div class="util-overflow-md stick-xs">';

			$h .= '<table class="balance-table tr-hover tr-even'.($hasComparison ? ' overview_has_previous' : '').'">';

				$h .= '<thead class="thead-sticky">';

					$h .= '<tr class="overview_row_sizing">';
						$h .= '<td colspan="'.$columnsAssets.'"></td>';
						$h .= '<td colspan="'.$columnsLiabilities.'"></td>';
					$h .= '</tr>';

					$h .= '<tr class="overview_row-title">';
						$h .= '<th class="text-center" colspan="'.($columnsAssets + $columnsLiabilities).'">'.s("{structure} - exercice {year}<br />{title} au {date}", ['structure' => encode($eStructure['legalName']), 'year' => $eFinancialYear->getLabel(), 'title' => $title, 'date' => \util\DateUi::numeric($date)]).'</th>';
					$h .= '</tr>';

					$h .= '<tr class="overview_group-title">';
						$h .= '<th colspan="2" rowspan="2">'.s("Actif").'</th>';
						$h .= '<th class="td-min-content text-center" '.($netOnly ? '' : 'colspan="3"').'>'.s("Exercice {value}", $eFinancialYear->getLabel()).'</th>';
						if($hasComparison) {
							$h .= '<th class="td-min-content text-center" '.($netOnly ? '' : 'colspan="3"').'>'.s("Exercice {value}", $eFinancialYearComparison->getLabel()).'</th>';
						}
						$h .= '<th colspan="2" rowspan="2">'.s("Passif").'</th>';
						$h .= '<th class="td-min-content text-center" '.($netOnly ? '' : 'colspan="2"').'>'.s("Exercice {value}", $eFinancialYear->getLabel()).'</th>';
						if($hasComparison) {
							$h .= '<th class="td-min-content text-center" '.($netOnly ? '' : 'colspan="2"').'>'.s("Exercice {value}", $eFinancialYearComparison->getLabel()).'</th>';
						}
					$h .= '</tr>';

					if($netOnly === FALSE) {
						$h .= '<tr class="overview_group-title">';
							$h .= '<th class="td-min-content">'.s("Brut").'</th>';
							$h .= '<th class="td-min-content">'.s("Amort. Prov.").'</th>';
							$h .= '<th class="td-min-content">'.s("Net").'</th>';
							if($hasComparison) {
								$h .= '<th class="td-min-content">'.s("Brut").'</th>';
								$h .= '<th class="td-min-content">'.s("Amort. Prov.").'</th>';
								$h .= '<th class="td-min-content">'.s("Net").'</th>';
							}
							$h .= '<th class="td-min-content">'.s("Brut").'</th>';
							$h .= '<th class="td-min-content">'.s("Net").'</th>';
							if($hasComparison) {
								$h .= '<th class="td-min-content">'.s("Brut").'</th>';
								$h .= '<th class="td-min-content">'.s("Net").'</th>';
							}
						$h .= '</tr>';
					}

				$h .= '</thead>';

				$h .= '<tbody>';

					$h .= $this->displaySubCategoryLines(eStructure: $eStructure, assets: $this->getLinesWithGroups($balanceSheetData['fixedAssets'], $balanceSheetGroups['fixedAssets']), liabilities: $this->getLinesWithGroups($balanceSheetData['equity'], $balanceSheetGroups['equity']), cAccount: $cAccount, hasDetail: $hasDetail, hasComparison: $hasComparison);

					$h .= '<tr class="overview_group-total tr-bold">';
						$h .= $this->getTotalCells($this->totalTranslation('fixedAssets'), $totals['fixedAssets'], $hasComparison, $netOnly);
						$h .= $this->getTotalCells($this->totalTranslation('equity'), $totals['equity'], $hasComparison, $netOnly, withDepreciation: FALSE);
					$h .= '</tr>';

					if($balanceSheetData['provisions'] !== []) {

						$h .= $this->displaySubCategoryLines(eStructure: $eStructure, assets: [], liabilities: $this->getLinesWithGroups($balanceSheetData['provisions'], $balanceSheetGroups['provisions']), cAccount: $cAccount, hasDetail: $hasDetail, hasComparison: $hasComparison);

						$h .= '<tr class="overview_group-total tr-bold">';
							$h .= $this->getEmptyCells($hasComparison, $netOnly);
							$h .= $this->getTotalCells($this->totalTranslation('provisions'), $totals['provisions'], $hasComparison, $netOnly, withDepreciation: FALSE);
						$h .= '</tr>';

					}

					$h .= $this->displaySubCategoryLines(eStructure: $eStructure, assets: $this->getLinesWithGroups($balanceSheetData['currentAssets'], $balanceSheetGroups['currentAssets']), liabilities: $this->getLinesWithGroups($balanceSheetData['debts'], $balanceSheetGroups['debts']), cAccount: $cAccount, hasDetail: $hasDetail, hasComparison: $hasComparison);

					$h .= '<tr class="overview_group-total tr-bold">';
						$h .= $this->getTotalCells($this->totalTranslation('currentAssets'), $totals['currentAssets'], $hasComparison, $netOnly);
						$h .= $this->getTotalCells($this->totalTranslation('debts'), $totals['debts'], $hasComparison, $netOnly, withDepreciation: FALSE);
					$h .= '</tr>';

					$h .= '<tr class="overview_group-total tr-bold">';
						$h .= $this->getTotalCells($this->totalTranslation('assets'), $this->sumTotals($totals, ['fixedAssets', 'currentAssets']), $hasComparison, $netOnly);
						$h .= $this->getTotalCells($this->totalTranslation('liabilities'), $this->sumTotals($totals, ['equity', 'provisions', 'debts']), $hasComparison, $netOnly, withDepreciation: FALSE);
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les totaux d'un côté. Le passif du bilan n'a pas de colonne d'amortissements : ses totaux passent `$withDepreciation` à FALSE
	 * et n'écrivent pas cette cellule, comme ses lignes.
	 */
	private function getTotalCells(string $label, array $values, bool $hasComparison, bool $netOnly, bool $withDepreciation = TRUE): string {

		$h = '<th colspan="2">'.$label.'</th>';

		foreach($hasComparison ? ['current', 'comparison'] : ['current'] as $prefix) {

			if($netOnly === FALSE) {
				$h .= '<th class="text-end balance-td-brut">'.$this->money($values[$prefix.'Brut']).'</th>';
				if($withDepreciation) {
					$h .= '<th class="text-end balance-td-amortization">'.$this->money($values[$prefix.'Depreciation']).'</th>';
				}
			}

			$h .= '<th class="text-end balance-td-net">'.$this->money($values[$prefix.'Net']).'</th>';

		}

		return $h;

	}

	private function getEmptyCells(bool $hasComparison, bool $netOnly): string {

		$h = '<td></td>';
		$h .= '<td></td>';

		foreach($hasComparison ? ['current', 'comparison'] : ['current'] as $prefix) {

			if($netOnly === FALSE) {
				$h .= '<td class="balance-td-brut"></td>';
				$h .= '<td class="balance-td-amortization"></td>';
			}

			$h .= '<td class="balance-td-net"></td>';

		}

		return $h;

	}

	private function sumTotals(array $totals, array $categories): array {

		$sum = [];

		foreach(['currentBrut', 'currentDepreciation', 'currentNet', 'comparisonBrut', 'comparisonDepreciation', 'comparisonNet'] as $key) {
			$sum[$key] = array_sum(array_map(fn($category) => $totals[$category][$key], $categories));
		}

		return $sum;

	}

	private function displaySubCategoryLines(\structure\Structure $eStructure, array $assets, array $liabilities, \Collection $cAccount, bool $hasDetail, bool $hasComparison): string {

		$h = '';
		$class = ($hasDetail ? ' overview_cell-summary' : '');

		$netOnly = GET('netOnly', 'bool', FALSE);

		while(count($assets) > 0 or count($liabilities) > 0) {

			$asset = array_shift($assets);
			$liability = array_shift($liabilities);

			$classAsset = $class.(($asset !== NULL and $asset['isGroup']) ? ' td-bold' : '');
			$classLiability = $class.(($liability !== NULL and $liability['isGroup']) ? ' td-bold' : '');

			$h .= '<tr class="overview_line">';

			if($asset !== null) {

				if($asset['description'] ?? NULL) {

					$h .= '<td></td>';
					$h .= '<td><i>';
						if($cAccount->offsetExists((int)trim($asset['class'], '0'))) {
							$description = encode($cAccount[(int)trim($asset['class'], '0')]['description']);
						} else {
							$description = encode(ucfirst(mb_strtolower($asset['description'], 'UTF-8')));
						}

						$h .= '<span class="overview_class-detail">';
							$h .= new CommonUi()->getDropdownClass($eStructure, $eStructure['eFinancialYear'], $asset['class'], $description);
							$h .= $description;
						$h .= '</span> ';
					$h .= '</i></td>';
					if($netOnly === FALSE) {
						$h .= '<td class="text-end balance-td-brut">'.$this->money($asset['currentBrut']).'</td>';
						$h .= '<td class="text-end balance-td-amortization">';
						if(round($asset['currentDepreciation'])!== 0) {
							$h .= $this->money($asset['currentDepreciation']);
						}
						$h .= '</td>';
					}
					$h .= '<td class="text-end balance-td-net">'.$this->money($asset['currentNet']).'</td>';
					if($hasComparison) {
						if($netOnly === FALSE) {
							$h .= '<td class="text-end balance-td-brut">'.$this->money($asset['comparisonBrut']).'</td>';
							$h .= '<td class="text-end balance-td-amortization">';
							if(round($asset['comparisonDepreciation'])!== 0) {
								$h .= $this->money($asset['comparisonDepreciation']);
							}
							$h .= '</td>';
						}
						$h .= '<td class="text-end balance-td-net">'.$this->money($asset['comparisonNet']).'</td>';
					}

				} else {

					$eAccount = $cAccount->find(fn($e) => $e['class'] === $asset['class'], limit: 1, default: new \account\Account());
					if($eAccount->empty()) {
						$eAccount = $cAccount->find(fn($e) => $e['class'] === substr($asset['class'], 0, 2), limit: 1, default: new \account\Account());
					}
					$description = encode(ucfirst(mb_strtolower($eAccount['description'], 'UTF-8')));

					$h .= '<td class="text-end td-min-content'.$classAsset.'">';
						$h .= new CommonUi()->getDropdownClass($eStructure, $eStructure['eFinancialYear'], $asset['class'], $description);
					$h .= '</td>';
					$h .= '<td class="'.$classAsset.'">';
						$h .= ' '.$description;
					$h .= '</td>';
					if($netOnly === FALSE) {
						$h .= '<td class="text-end'.$classAsset.' balance-td-brut">'.$this->money($asset['currentBrut']).'</td>';
						$h .= '<td class="text-end'.$classAsset.' balance-td-amortization">';
						if(round($asset['currentDepreciation'])!== 0) {
							$h .= $this->money($asset['currentDepreciation']);
						}
						$h .= '</td>';
					}
					$h .= '<td class="text-end'.$classAsset.' balance-td-net">'.$this->money($asset['currentNet']).'</td>';
					if($hasComparison) {

						if($netOnly === FALSE) {
							$h .= '<td class="text-end'.$classAsset.' balance-td-brut">'.$this->money($asset['comparisonBrut']).'</td>';
							$h .= '<td class="text-end'.$classAsset.' balance-td-amortization">';
							if(round($asset['comparisonDepreciation'])!== 0) {
								$h .= $this->money($asset['comparisonDepreciation']);
							}
							$h .= '</td>';
						}
						$h .= '<td class="text-end'.$classAsset.' balance-td-net">'.$this->money($asset['comparisonNet']).'</td>';
					}

				}

			} else {

				$h .= '<td></td>';
				$h .= '<td></td>';
				if($netOnly === FALSE) {
					$h .= '<td class="balance-td-brut"></td>';
					$h .= '<td class="balance-td-amortization"></td>';
				}
				$h .= '<td class="balance-td-net"></td>';
				if($hasComparison) {
					if($netOnly === FALSE) {
						$h .= '<td class="balance-td-brut"></td>';
						$h .= '<td class="balance-td-amortization"></td>';
					}
					$h .= '<td class="balance-td-net"></td>';
				}
			}

			// Le passif n'a pas de colonne d'amortissements : ses cellules n'écrivent que le brut et le net, comme au PDF, là où l'actif écrit les siennes
			if($liability !== null) {

				if($liability['description'] ?? NULL) {
					$h .= '<td></td>';
					$h .= '<td><i>';
						$h .= '<span class="overview_class-detail">';
							if($cAccount->offsetExists((int)trim($liability['class'], '0'))) {
								$description = encode(ucfirst(mb_strtolower($cAccount[(int)trim($liability['class'], '0')]['description'], 'UTF-8')));
							} else {
								$description = encode(ucfirst(mb_strtolower($liability['description'], 'UTF-8')));
							}
							$h .= new CommonUi()->getDropdownClass($eStructure, $eStructure['eFinancialYear'], $liability['class'], $description);
							$h .= ' '.$description;
						$h .= '</span>';
					$h .= '</i></td>';
					if($netOnly === FALSE) {
						$h .= '<td class="text-end balance-td-brut">'.$this->money($liability['currentBrut']).'</td>';
					}
					$h .= '<td class="text-end balance-td-net">'.$this->money($liability['currentNet']).'</td>';
					if($hasComparison) {
						if($netOnly === FALSE) {
							$h .= '<td class="text-end balance-td-brut">'.$this->money($liability['comparisonBrut']).'</td>';
						}
						$h .= '<td class="text-end balance-td-net">'.$this->money($liability['comparisonNet']).'</td>';
					}

				} else {

					$eAccount = $cAccount->find(fn($e) => $e['class'] === $liability['class'], limit: 1, default: new \account\Account());
					if($eAccount->empty()) {
						$eAccount = $cAccount->find(fn($e) => $e['class'] === substr($liability['class'], 0, 2), limit: 1, default: new \account\Account());
					}
					$description = encode(ucfirst(mb_strtolower($eAccount['description'], 'UTF-8')));

					$h .= '<td class="text-end td-min-content'.$classLiability.'">';
						$h .= new CommonUi()->getDropdownClass($eStructure, $eStructure['eFinancialYear'], $liability['class'], $description);
					$h .= '</td>';
					$h .= '<td class="'.$classLiability.'">';
						$h .= $description;
					$h .= '</td>';
					if($netOnly === FALSE) {
						$h .= '<td class="text-end'.$classLiability.' balance-td-brut">'.$this->money($liability['currentBrut']).'</td>';
					}
					$h .= '<td class="text-end'.$classLiability.' balance-td-net">'.$this->money($liability['currentNet']).'</td>';
					if($hasComparison) {
						if($netOnly === FALSE) {
							$h .= '<td class="text-end'.$classLiability.' balance-td-brut">'.$this->money($liability['comparisonBrut']).'</td>';
						}
						$h .= '<td class="text-end'.$classLiability.' balance-td-net">'.$this->money($liability['comparisonNet']).'</td>';
					}

				}

			} else {
				$h .= '<td></td>';
				$h .= '<td></td>';
				if($netOnly === FALSE) {
					$h .= '<td class="balance-td-brut"></td>';
				}
				$h .= '<td class="balance-td-net"></td>';
				if($hasComparison) {
					if($netOnly === FALSE) {
						$h .= '<td class="balance-td-brut"></td>';
					}
					$h .= '<td class="balance-td-net"></td>';
				}
			}

			$h .= '</tr>';

		}

		return $h;
	}

	public function getPdfFacing(
		string $side,
		array $balanceSheetData,
		array $balanceSheetGroups,
		array $totals,
		\Collection $cAccount,
		\financialYear\FinancialYear $eFinancialYearPrevious,
		bool $isCompact = TRUE
	): string {

		$hasPrevious = $eFinancialYearPrevious->notEmpty();

		$categories = match($side) {
			'assets' => ['fixedAssets', 'currentAssets'],
			'liabilities' => ['equity', 'provisions', 'debts'],
		};

		$withGross = ($isCompact === FALSE);
		$withPercent = ($isCompact === FALSE);

		// Le dénominateur du pourcentage est le total du côté, pris dans les totaux
		// déjà calculés et jamais recomposé en additionnant les lignes : la version
		// détaillée porte les classes et leurs comptes, dont la somme vaut le double.
		$sum = $this->sumTotals($totals, $categories);
		$total = $sum['currentNet'];

		$h = '<div class="pdf-facing-side">'.($side === 'assets' ? s("Actif") : s("Passif")).'</div>';

		$h .= '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Poste").'</th>';
					if($withGross) {
						$h .= '<th class="text-end">'.s("Brut").'</th>';
						if($side === 'assets') {
							$h .= '<th class="text-end">'.s("Amort. prov.").'</th>';
						}
					}
					$h .= '<th class="text-end">'.s("Net").'</th>';
					if($withPercent) {
						$h .= '<th class="text-end">'.($side === 'assets' ? s("% actif") : s("% passif")).'</th>';
					}
					if($hasPrevious) {
						$h .= '<th class="text-end">'.s("Exercice {value}", $eFinancialYearPrevious->getLabel()).'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($categories as $category) {

					if($category === 'provisions' and $balanceSheetData[$category] === []) {
						continue;
					}

					$h .= $this->getPdfFacingLines($category, $balanceSheetData[$category], $balanceSheetGroups[$category], $totals[$category], $cAccount, $hasPrevious, $withGross, $withPercent, $total, withDepreciation: ($side === 'assets'));

				}

				$h .= $this->getPdfFacingRow(
					$side === 'assets' ? s("Total de l'actif") : s("Total du passif"),
					$sum,
					'overview_line tr-bold pdf-tr-title text-upper',
					$hasPrevious, $withGross, $withPercent, $total, withDepreciation: ($side === 'assets')
				);

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}


	/**
	 * Le bilan en regard : l'actif à gauche, le passif à droite, dans un seul tableau.
	 *
	 * Deux tableaux côte à côte ne tombent jamais en face l'un de l'autre — l'actif de
	 * l'exercice 2025 du GAEC L'Escar'pade compte dix-huit lignes contre dix au passif,
	 * et le total de l'actif s'imprimait dix centimètres sous celui du passif alors que
	 * les deux portent le même montant, qui est tout l'objet du document. Les deux
	 * moitiés d'une ligne appartiennent ici à la même `<tr>`.
	 *
	 * Les deux masses se lisent en regard dans l'ordre où elles se répondent : l'actif
	 * immobilisé face aux capitaux propres, l'actif circulant face aux dettes.
	 */
	public function getPdfFacingTable(
		array $balanceSheetData,
		array $balanceSheetGroups,
		array $totals,
		\Collection $cAccount,
		\financialYear\FinancialYear $eFinancialYear,
		\financialYear\FinancialYear $eFinancialYearPrevious
	): string {

		$hasPrevious = $eFinancialYearPrevious->notEmpty();

		$rows = [];

		// Les provisions n'ont pas de masse en regard à l'actif : leur rubrique s'intercale au
		// passif, face à des cellules vides.
		$pairs = [['fixedAssets', 'equity']];

		if($balanceSheetData['provisions'] !== []) {
			$pairs[] = [NULL, 'provisions'];
		}

		$pairs[] = ['currentAssets', 'debts'];

		foreach($pairs as [$assets, $liabilities]) {

			$rowsAssets = ($assets === NULL) ? [NULL] : $this->getPdfFacingCategoryRows($assets, $balanceSheetData[$assets], $balanceSheetGroups[$assets], $totals[$assets], $cAccount);
			$rowsLiabilities = $this->getPdfFacingCategoryRows($liabilities, $balanceSheetData[$liabilities], $balanceSheetGroups[$liabilities], $totals[$liabilities], $cAccount);

			// Le total d'une masse ferme sa liste : on le met de côté, on complète de
			// lignes vides le côté qui a le moins de comptes, puis on réunit les deux
			// totaux sur la même ligne. Aligner les listes par le haut ferait tomber le
			// total des dettes au milieu des créances, là où il ne veut rien dire.
			$totalAssets = array_pop($rowsAssets);
			$totalLiabilities = array_pop($rowsLiabilities);

			$count = max(count($rowsAssets), count($rowsLiabilities));

			for($index = 0; $index < $count; $index++) {
				$rows[] = [
					$rowsAssets[$index] ?? NULL,
					$rowsLiabilities[$index] ?? NULL,
				];
			}

			$rows[] = [$totalAssets, $totalLiabilities];

		}

		$rows[] = [
			[
				'label' => s("Total de l'actif"),
				'values' => $this->sumTotals($totals, ['fixedAssets', 'currentAssets']),
				'class' => '',
			],
			[
				'label' => s("Total du passif"),
				'values' => $this->sumTotals($totals, ['equity', 'provisions', 'debts']),
				'class' => '',
			],
		];

		$h = '<table class="pdf-table-bordered pdf-facing-table">';

			$h .= '<colgroup>';
				for($side = 0; $side < 2; $side++) {
					// Le passif perd la colonne d'amortissements, son libellé reprend la largeur : les deux moitiés tiennent ensemble à 100 %
					$h .= '<col style="width: '.($side === 0 ? ($hasPrevious ? '18%' : '23%') : ($hasPrevious ? '26%' : '32%')).'" />';
					for($column = 0; $column < ($side === 0 ? 3 : 2) + ($hasPrevious ? 1 : 0); $column++) {
						$h .= '<col style="width: '.($hasPrevious ? '8%' : '9%').'" />';
					}
				}
			$h .= '</colgroup>';

			$h .= '<thead>';

				$h .= '<tr class="pdf-facing-heading">';
					$h .= '<th colspan="'.($hasPrevious ? 5 : 4).'">'.s("Actif").'</th>';
					$h .= '<th colspan="'.($hasPrevious ? 4 : 3).'" class="pdf-facing-split">'.s("Passif").'</th>';
				$h .= '</tr>';

				$h .= '<tr>';
					foreach([FALSE, TRUE] as $isSplit) {
						$h .= '<th rowspan="2"'.($isSplit ? ' class="pdf-facing-split"' : '').'>'.s("Poste").'</th>';
						$h .= '<th colspan="'.($isSplit ? 2 : 3).'" class="text-center">'.s("Exercice {value}", $eFinancialYear->getLabel()).'</th>';
						if($hasPrevious) {
							$h .= '<th class="text-end">'.s("Exercice {value}", $eFinancialYearPrevious->getLabel()).'</th>';
						}
					}
				$h .= '</tr>';

				$h .= '<tr>';
					for($side = 0; $side < 2; $side++) {
						$h .= '<th class="text-end">'.s("Brut").'</th>';
						if($side === 0) {
							$h .= '<th class="text-end">'.s("Amort. prov.").'</th>';
						}
						$h .= '<th class="text-end">'.s("Net").'</th>';
						if($hasPrevious) {
							$h .= '<th class="text-end">'.s("Net").'</th>';
						}
					}
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody>';

				$lastIndex = count($rows) - 1;

				foreach($rows as $index => [$rowAssets, $rowLiabilities]) {

					$class = ($index === $lastIndex) ? 'overview_line tr-bold pdf-tr-title text-upper' : 'overview_line';

					$h .= '<tr class="'.$class.'">';
						$h .= $this->getPdfFacingCells($rowAssets, $hasPrevious, FALSE, $index === $lastIndex);
						$h .= $this->getPdfFacingCells($rowLiabilities, $hasPrevious, TRUE, $index === $lastIndex);
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Une moitié de ligne, ou des cellules vides quand ce côté n'a plus rien à écrire.
	 *
	 * Le gras vit sur les cellules et non sur la ligne : un total de masse d'un côté
	 * fait face à une ligne de compte ordinaire de l'autre.
	 */
	private function getPdfFacingCells(?array $row, bool $hasPrevious, bool $isSplit, bool $isTotal): string {

		$isBold = ($row !== NULL and ($isTotal or str_contains($row['class'], 'tr-bold')));

		$classes = trim(($isSplit ? 'pdf-facing-split ' : '').($isBold ? 'td-bold' : ''));

		$h = '<td'.($classes === '' ? '' : ' class="'.$classes.'"').'>'.($row === NULL ? '' : encode($row['label'])).'</td>';

		$amount = ($isBold ? ' td-bold' : '');

		if($row === NULL) {

			$h .= str_repeat('<td class="text-end"></td>', ($hasPrevious ? 4 : 3) - ($isSplit ? 1 : 0));

			return $h;

		}

		$h .= '<td class="text-end'.$amount.'">'.\util\TextUi::money($row['values']['currentBrut'], precision: 0).'</td>';
		// Le passif n'a pas de colonne d'amortissements : la cellule n'est pas écrite
		if($isSplit === FALSE) {
			$h .= '<td class="text-end'.$amount.'">'.\util\TextUi::money($row['values']['currentDepreciation'], precision: 0).'</td>';
		}
		$h .= '<td class="text-end'.$amount.'">'.\util\TextUi::money($row['values']['currentNet'], precision: 0).'</td>';

		if($hasPrevious) {
			$h .= '<td class="text-end'.$amount.'">'.\util\TextUi::money($row['values']['comparisonNet'], precision: 0).'</td>';
		}

		return $h;

	}

	/**
	 * Les lignes d'une catégorie, puis son total.
	 *
	 * Les comptes détaillés (numéro à plus de trois chiffres, présents seulement dans
	 * la version détaillée du document) passent en retrait ; les classes à deux
	 * chiffres qui les regroupent restent en gras. Le cumul se fait sur les seules
	 * lignes de classe, sans quoi le détail serait compté deux fois.
	 */
	private function getPdfFacingLines(
		string $type,
		array $category,
		array $groups,
		array $totals,
		\Collection $cAccount,
		bool $hasPrevious,
		bool $withGross,
		bool $withPercent,
		float $total,
		bool $withDepreciation = TRUE
	): string {

		$h = '';

		foreach($this->getPdfFacingCategoryRows($type, $category, $groups, $totals, $cAccount) as $row) {

			$h .= $this->getPdfFacingRow(
				$row['label'],
				$row['values'],
				$row['class'],
				$hasPrevious, $withGross, $withPercent, $total,
				showPercent: $row['showPercent'],
				withDepreciation: $withDepreciation
			);

		}

		return $h;

	}

	/**
	 * Les mêmes lignes, en données plutôt qu'en HTML.
	 *
	 * Le bilan en regard assemble les deux côtés dans une même ligne de tableau : il
	 * lui faut les lignes de l'actif et celles du passif avant d'écrire quoi que ce
	 * soit, là où la disposition empilée les écrit au fil de l'eau.
	 */
	private function getPdfFacingCategoryRows(
		string $type,
		array $category,
		array $groups,
		array $totals,
		\Collection $cAccount
	): array {

		$rows = [];

		foreach($this->getLinesWithGroups($category, $groups) as $line) {

			if($line['isGroup']) {

				$eAccount = $cAccount->find(fn($e) => $e['class'] === $line['class'], limit: 1, default: new \account\Account());

				$rows[] = [
					'label' => $line['class'].($eAccount->notEmpty() ? ' '.ucfirst(mb_strtolower($eAccount['description'], 'UTF-8')) : ''),
					'values' => $line,
					'class' => 'overview_line tr-bold',
					'showPercent' => TRUE,
				];

				continue;

			}

			// Le jeu des arrondis fait qu'on aura une ligne vide. Le test porte sur les
			// seules valeurs que le document imprime et avec le même arrondi qu'elles :
			// un compte qui n'a qu'un amortissement sur l'exercice précédent (205 sur le
			// bilan d'ouverture 2025 du GAEC L'Escar'pade) sortait sinon avec ses cinq
			// cellules vides, cette colonne-là n'existant sur aucune disposition.
			if(
				(int)round($line['comparisonNet']) === 0 and
				(int)round($line['currentBrut']) === 0 and (int)round($line['currentDepreciation']) === 0 and (int)round($line['currentNet']) === 0
			) {
				continue;
			}

			$isLineDetail = (mb_strlen((string)$line['class']) > 3);

			// Pas de pourcentage sur un compte détaillé : il est déjà compté dans la
			// classe qui le porte, et deux pourcentages superposés ne s'additionnent pas.
			// La cellule reste, vide : la supprimer décalerait l'exercice précédent
			// d'une colonne sur ces lignes-là seulement.
			$rows[] = [
				'label' => $this->getPdfFacingLabel($line, $isLineDetail, $cAccount),
				'values' => $line,
				'class' => 'overview_line'.($isLineDetail ? ' pdf-tr-muted pdf-tr-ml-1' : ''),
				'showPercent' => ($isLineDetail === FALSE),
			];

		}

		$rows[] = [
			'label' => $this->totalTranslation($type),
			'values' => $totals,
			'class' => 'overview_line tr-bold overview_group-total',
			'showPercent' => TRUE,
		];

		return $rows;

	}

	/**
	 * Les comptes d'une rubrique, chaque sous-total de classe (BalanceSheetLib::getGroups())
	 * placé sous le dernier compte de sa classe.
	 */
	private function getLinesWithGroups(array $lines, array $groups): array {

		$linesWithGroups = [];
		$lastClass = NULL;

		foreach($lines as $line) {

			$class = mb_substr((string)$line['class'], 0, 2);

			if($lastClass !== NULL and $class !== $lastClass and isset($groups[$lastClass])) {
				$linesWithGroups[] = ['isGroup' => TRUE] + $groups[$lastClass];
			}

			$linesWithGroups[] = ['isGroup' => FALSE] + $line;
			$lastClass = $class;

		}

		if($lastClass !== NULL and isset($groups[$lastClass])) {
			$linesWithGroups[] = ['isGroup' => TRUE] + $groups[$lastClass];
		}

		return $linesWithGroups;

	}

	/**
	 * Une ligne, quel que soit le nombre de colonnes de la disposition. Le passif du bilan n'a pas de colonne d'amortissements :
	 * `$withDepreciation` vaut FALSE de son côté et la cellule n'est pas écrite.
	 */
	private function getPdfFacingRow(
		string $label,
		array $values,
		string $class,
		bool $hasPrevious,
		bool $withGross,
		bool $withPercent,
		float $total,
		bool $showPercent = TRUE,
		bool $withDepreciation = TRUE
	): string {

		$h = '<tr class="'.$class.'">';

			$h .= '<td>'.encode($label).'</td>';

			if($withGross) {
				$h .= '<td class="text-end balance-td-brut">'.\util\TextUi::money($values['currentBrut'], precision: 0).'</td>';
				if($withDepreciation) {
					$h .= '<td class="text-end balance-td-amortization">'.\util\TextUi::money($values['currentDepreciation'], precision: 0).'</td>';
				}
			}

			$h .= '<td class="text-end balance-td-net">';
				$h .= \util\TextUi::money($values['currentNet'], precision: 0);
			$h .= '</td>';

			if($withPercent) {
				$h .= '<td class="text-end balance-td-net">';
					if($showPercent and $total !== 0.0) {
						$h .= $this->getPercent($values['currentNet'], $total);
					}
				$h .= '</td>';
			}

			if($hasPrevious) {
				$h .= '<td class="text-end balance-td-net">'.\util\TextUi::money($values['comparisonNet'], precision: 0).'</td>';
			}

		$h .= '</tr>';

		return $h;

	}

	/**
	 * Le libellé d'une ligne, selon ce qu'on retrouve dans le plan de comptes.
	 *
	 * Quatre cas, dans cet ordre : un compte détaillé connu, un compte détaillé créé
	 * à la main donc absent du plan, une classe connue, une classe qu'on retrouve
	 * sur ses deux premiers chiffres.
	 */
	private function getPdfFacingLabel(array $line, bool $isLineDetail, \Collection $cAccount): string {

		if($cAccount->find(fn($e) => $e['class'] === trim((string)$line['class'], '0'))->notEmpty()) {

			$eAccount = $cAccount->find(fn($e) => $e['class'] === trim((string)$line['class'], '0'), limit: 1);
			$classDisplay = $line['class'];

		} else if($isLineDetail) {

			$eAccount = new \account\Account(['description' => $line['description']]);
			$classDisplay = $line['class'];

		} else if($cAccount->find(fn($e) => $e['class'] === (string)$line['class'])->notEmpty()) {

			$eAccount = $cAccount->find(fn($e) => $e['class'] === (string)$line['class'], limit: 1);
			$classDisplay = $eAccount['class'];

		} else {

			// Le numéro reste celui de la ligne, jamais celui de la classe qui lui prête
			// son intitulé : deux comptes d'une même classe absents du plan (300 et 301,
			// 370 et 371) s'imprimaient tous les deux « 30 » et « 37 », deux lignes de
			// suite au même nom et à des montants différents.
			$eAccount = $cAccount->find(fn($e) => $e['class'] === mb_substr((string)$line['class'], 0, 2), limit: 1, default: new \account\Account());
			$classDisplay = $line['class'];

		}

		return $classDisplay.' '.ucfirst(mb_strtolower($eAccount['description'] ?? '', 'UTF-8'));

	}

	/**
	 * La part d'un poste dans le total de son côté.
	 *
	 * Un poste à zéro écrit « 0 % » et une part négative s'écrit avec son signe. Une part qui n'est pas nulle mais
	 * que l'arrondi au pour cent ramène à zéro porte le tiret : le poste a un montant, la case n'a pas de valeur à montrer.
	 */
	private function getPercent(float $net, float $total): string {

		if((int)round($net) === 0) {
			return \util\TextUi::pc(0);
		}

		$percent = round($net / $total * 100);

		if($percent === 0.0) {
			return \util\TextUi::none();
		}

		return \util\TextUi::pc($percent);

	}

	public function totalTranslation(string $value): string {

		return match($value) {
			'fixedAssets' => s("Total actif immobilisé"),
			'equity' => s("Total capitaux propres"),
			'provisions' => s("Total provisions"),
			'currentAssets' => s("Total actif circulant"),
			'debts' => s("Total des dettes"),
			'assets' => s("Total actif"),
			'liabilities' => s("Total passif"),
		};

	}
}
?>
