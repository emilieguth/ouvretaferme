<?php
namespace journal;

Class VatUi {

	public function __construct() {
		\Asset::css('journal', 'vat.css');
		\Asset::css('company', 'company.css');
	}

	public function getTableContainer(
		\structure\Structure $eStructure,
		\Collection $cccOperation,
		\Search $search = new \Search(),
	): string {

		// L'appelant qui n'a rien à montrer sans recherche rend getEmpty() à la place du tableau
		if($cccOperation->empty() === TRUE) {
			return new JournalUi()->getNoResult();
		}

		$h = '<div class="stick-sm util-overflow-sm">';
			$h .= $this->getTables($eStructure, $cccOperation, $search);
		$h .= '</div>';

		return $h;
	}

	public function getEmpty(): string {
		return \main\DesignUi::getBlockEmpty(s("Il n'y a aucune écriture de TVA sur cet exercice"));
	}

	public function getTables(
		\structure\Structure $eStructure,
		\Collection $cccOperation,
		\Search $search = new \Search(),
		string $for = 'web',
	): string {

		$h = '';

		$lastAccountLabel = NULL;
		foreach($cccOperation as $currentAccountLabel => $ccOperation) {

			$eOperation = $ccOperation->first()->first();

			$showInitialColumns = FALSE;
			foreach($ccOperation as $cOperation) {
				$showInitialColumns = ($showInitialColumns or $cOperation->contains(fn($e) => $e['operation']->notEmpty()));
			}

			if($lastAccountLabel === NULL or $currentAccountLabel !== $lastAccountLabel) {

				$h .= '<div class="vat-account-title">';
					$h .= '<div class="title">'.s("Numéro de compte").'</div>';
					$h .= '<div class="label">'.encode($eOperation['accountLabel']).'&nbsp;-&nbsp;'.encode($eOperation['account?']()->fetch($eStructure)['description']).'</div>';
				$h .= '</div>';

				$lastAccountLabel = $currentAccountLabel;

			}

			$bigTotals = [
				'withVat' => 0,
				'withoutVat' => 0,
				'vat' => 0,
			];
			$h .= '<table class="tbody-hover table-'.$for.'">';

				$h .= '<thead '.($for === 'web' ? 'class="thead-sticky"' : '').'>';
					$h .= '<tr '.($for === 'pdf' ? 'class="tr-upper"' : '').'>';
						$h .= '<th>';
							$label = s("Date");
							$h .= (($search and $for !== 'pdf') ? $search->linkSort('date', $label) : $label);
						$h .= '</th>';
						$h .= '<th>';
							$label = s("Pièce comptable");
							$h .= (($search and $for !== 'pdf') ? $search->linkSort('document', $label) : $label);
						$h .= '</th>';
						$h .= '<th>';
							$label = s("Description");
							$h .= (($search and $for !== 'pdf') ? $search->linkSort('description', $label) : $label);
						$h .= '</th>';
						$h .= '<th>'.s("Tiers").'</th>';

						if($showInitialColumns) {
							$h .= '<th class="td-min-content text-end rowspaned-center">'.s("Taux TVA").'</th>';
							$h .= '<th class="text-end td-min-content rowspaned-center">'.s("Montant TTC").'</th>';
							$h .= '<th class="text-end td-min-content rowspaned-center">'.s("Montant HT").'</th>';
						}

						$h .= '<th class="text-end td-min-content rowspaned-center">'.s("TVA").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$currentMonth = NULL;

				$monthTotals = [
					'withVat' => 0,
					'withoutVat' => 0,
					'vat' => 0,
				];

				foreach($ccOperation as $month => $cOperation) {

					foreach($cOperation as $eOperation) {

						if($currentMonth !== NULL and $currentMonth !== $month) {

							$monthTotals = [
								'withVat' => 0,
								'withoutVat' => 0,
								'vat' => 0,
							];
						}

						$currentMonth = $month;

						$h .= '<tbody>';
							$h .= '<tr class="tr-border-top">';

								if($eOperation['operation']->notEmpty()) {

									$eOperationInitial = $eOperation['operation'];
									$monthTotals['withVat'] += $eOperationInitial['amount'] + $eOperation['amount'];
									$monthTotals['withoutVat'] += $eOperationInitial['amount'];
									$monthTotals['vat']+= $eOperation['amount'];


									$h .= '<td '.($for === 'pdf' ? 'class="pdf-text-small"' : '').'>';
										$h .= \util\DateUi::numeric($eOperationInitial['date']);
									$h .= '</td>';

									$h .= '<td>';
										$h .= '<div class="operation-info">';
											if($eOperationInitial['document'] !== NULL) {
												$h .= '<a href="'.new JournalUi()->getBaseUrl($eStructure, $eOperationInitial['financialYear']).'&document='.urlencode($eOperationInitial['document']).'">'.encode($eOperationInitial['document']).'</a>';
											} else {
												$h .= IncomeBookUi::getDocument($eOperationInitial);
											}
										$h .= '</div>';
									$h .= '</td>';

									$h .= '<td class="td-description">';
										$h .= '<div class="description">';
											$h .= encode($eOperationInitial['description']);
										$h .= '</div>';
									$h .= '</td>';

									$h .= '<td>';
										$h .= $eOperationInitial['thirdParty']->exists() === TRUE ? encode($eOperationInitial['thirdParty']['name']) : \util\TextUi::none();
									$h .= '</td>';

									$h .= '<td class="td-min-content text-end">';
											$h .= $eOperationInitial['vatRate'];
									$h .= '</td>';

									$h .= '<td class="text-end td-min-content t-highlight td-vertical-align-top">';
											$h .= \util\TextUi::money(round($eOperationInitial['amount'] + $eOperation['amount'], 2));
									$h .= '</td>';

									$h .= '<td class="text-end td-min-content t-highlight td-vertical-align-top">';
											$h .= \util\TextUi::money($eOperationInitial['amount']);
									$h .= '</td>';

									$h .= '<td class="text-end td-min-content t-highlight td-vertical-align-top">';
											$h .= \util\TextUi::money($eOperation['amount']);
									$h .= '</td>';


								} else {

									// Sans écriture d'origine, la TVA n'a ni TTC ni HT à montrer : un total est la somme des cellules de sa colonne
									$monthTotals['vat']+= $eOperation['amount'];

									$h .= '<td '.($for === 'pdf' ? 'class="pdf-text-small"' : '').'>';
										$h .= \util\DateUi::numeric($eOperation['date']);
									$h .= '</td>';

									$h .= '<td>';
										$h .= '<div class="operation-info">';
											if($eOperation['document'] !== NULL) {
												$h .= '<a href="'.new JournalUi()->getBaseUrl($eStructure, $eOperation['financialYear']).'&document='.urlencode($eOperation['document']).'">'.encode($eOperation['document']).'</a>';
											} else {
												$h .= IncomeBookUi::getDocument($eOperation);
											}
										$h .= '</div>';
									$h .= '</td>';

									$h .= '<td class="td-description">';
										$h .= '<div class="description">';
											$h .= encode($eOperation['description']);
										$h .= '</div>';
									$h .= '</td>';

									$h .= '<td>';
										$h .= $eOperation['thirdParty']->exists() === TRUE ? encode($eOperation['thirdParty']['name']) : \util\TextUi::none();
									$h .= '</td>';

									if($showInitialColumns) {

										// Saisie sans son écriture d'origine, la TVA n'en connaît ni le taux ni la base
										$h .= '<td class="text-end">'.\util\TextUi::none().'</td>'; // Taux TVA
										$h .= '<td class="text-end t-highlight">'.\util\TextUi::none().'</td>'; // Montant TTC
										$h .= '<td class="text-end t-highlight">'.\util\TextUi::none().'</td>'; // Montant HT

									}

									$h .= '<td class="text-end td-min-content t-highlight td-vertical-align-top">';
											$h .= \util\TextUi::money($eOperation['amount']);
									$h .= '</td>';

								}
							$h .= '</tr>';

						$h .= '</tbody>';

					}

					$bigTotals['withVat'] += $monthTotals['withVat'];
					$bigTotals['withoutVat'] += $monthTotals['withoutVat'];
					$bigTotals['vat'] += $monthTotals['vat'];

					$h .= self::getMonthTotal($currentMonth, $monthTotals, $showInitialColumns);

				}

				$h .= self::getMonthTotal(NULL, $bigTotals, $showInitialColumns);

			$h .= '</table>';
		}
		return $h;
	}

	private static function getMonthTotal(?string $currentMonth, array $totals, bool $showInitialColumns): string {

		$h = '<tr class="tr-bold tr-border-top">';

			$h .= '<td colspan="2">';
				$h .= s("Total TVA");
			$h .= '</td>';

			$h .= '<td>';
				if($currentMonth !== NULL) {
					$h .= s("Mois de {month}", ['month' => \util\DateUi::textual($currentMonth.'-01', \util\DateUi::MONTH_YEAR)]);
				} else {
					$h .= s("Total de la période");
				}
			$h .= '</td>';

			$h .= '<td>';
			$h .= '</td>';

			if($showInitialColumns) {

				$h .= '<td>';
				$h .= '</td>';

				$h .= '<td class="text-end t-highlight">';
				$h .= \util\TextUi::money($totals['withVat']);
				$h .= '</td>';

				$h .= '<td class="text-end t-highlight">';
					$h .= \util\TextUi::money($totals['withoutVat']);
				$h .= '</td>';

			}

			$h .= '<td class="text-end t-highlight">';
				$h .= \util\TextUi::money($totals['vat']);
			$h .= '</td>';

		$h .= '</tr>';

		return $h;
	}
}
