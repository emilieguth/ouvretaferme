<?php
namespace taxReturn;

/**
 * Le 2033-C de la liasse 2033 (FixedAsset2033Lib) : les immobilisations et les amortissements par catégorie, aux
 * quatre colonnes du Cerfa, puis une ligne par cession au cadre III.
 */
class FixedAsset2033Ui {

	/**
	 * Le cadre I ou le cadre II, une ligne par catégorie et le total, chaque montant précédé de sa case comme au
	 * 2033-A. Une ligne porte l'ancre de sa case de fin d'exercice, où mènent les contrôles qui la nomment.
	 *
	 * @param array $codes Les quatre cases de chaque catégorie (Form2033_2026Lib::FIXED_ASSETS ou AMORTIZATIONS)
	 * @param array $totalCodes Les quatre cases du total
	 * @param array $columns Le libellé des quatre colonnes, dans l'ordre du Cerfa
	 */
	public function getFrame(\financialYear\FinancialYear $eFinancialYear, array $frame, array $labels, array $codes, array $totalCodes, array $columns): string {

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					foreach($columns as $label) {
						$h .= '<th class="vat-cerfa-title"></th>';
						$h .= '<th class="vat-cerfa-title text-center">'.$label.'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($frame['categories'] as $category => $values) {

				$h .= '<tr id="tax-return-case-'.$codes[$category][3].'">';
					$h .= '<td>'.$labels[$category].'</td>';
					$h .= $this->getFrameCells($eFinancialYear, $codes[$category], $values);
				$h .= '</tr>';

			}

			$h .= '<tr id="tax-return-case-'.$totalCodes[3].'" class="tr-bold">';
				$h .= '<td>'.s("Total").'</td>';
				$h .= $this->getFrameCells($eFinancialYear, $totalCodes, $frame['total']);
			$h .= '</tr>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les quatre montants d'une ligne des cadres I et II, chacun derrière sa case, et sous une liasse déposée sa
	 * valeur d'aujourd'hui quand elle a changé (TaxReturnLib::getChanges2033()).
	 */
	protected function getFrameCells(\financialYear\FinancialYear $eFinancialYear, array $codes, array $values): string {

		$uiTaxReturn = new TaxReturnUi();

		$h = '';

		foreach(array_values($values) as $position => $value) {
			$h .= '<td class="vat-cerfa-identifier">'.TaxReturnUi::getCode($codes[$position]).'</td>';
			$h .= '<td class="vat-cerfa-input text-end">'.$uiTaxReturn->getCase($value).TaxReturnUi::getToday($eFinancialYear, $codes[$position], fn(int $today) => $uiTaxReturn->getCaseOrZero($today)).'</td>';
		}

		return $h;

	}

	/**
	 * Le cadre III : une ligne par cession, dans l'ordre des dates, les totaux, les régularisations et le total
	 * général. Une cession dont le résultat ne se calcule pas laisse ses colonnes de plus ou moins-value vides, et le
	 * contrôle qui la concerne dit pourquoi. La nature d'une cession du registre mène à sa fiche, et non au détail
	 * d'une cession de la 2139, dont les règles de classement sont celles du bénéfice agricole.
	 */
	public function getDisposals(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposals): string {

		$uiTaxReturn = new TaxReturnUi();

		$header = '<h3 class="mt-2">'.s("Cadre III · Plus-values et moins-values").'</h3>';

		if($disposals['disposals'] === []) {
			return '<div id="tax-return-disposals2033">'.$uiTaxReturn->getForm($header.'<p class="util-empty">'.s("Néant, aucune cession dans l'exercice.").'</p>').'</div>';
		}

		$columns = array_keys(Form2033_2026Lib::DISPOSAL_TOTALS);

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th rowspan="2" class="vat-cerfa-title text-center">'.s("Nature des immobilisations cédées").'</th>';
					$h .= '<th rowspan="2" class="vat-cerfa-title text-center">'.s("Valeur d'actif (€)").'</th>';
					$h .= '<th rowspan="2" class="vat-cerfa-title text-center">'.s("Amortissements (€)").'</th>';
					$h .= '<th rowspan="2" class="vat-cerfa-title text-center">'.s("Valeur résiduelle (€)").'</th>';
					$h .= '<th rowspan="2" class="vat-cerfa-title text-center">'.s("Prix de cession (€)").'</th>';
					$h .= '<th rowspan="2" class="vat-cerfa-title text-center">'.s("Court terme (€)").'</th>';
					$h .= '<th colspan="3" class="vat-cerfa-title text-center">'.s("Long terme (€)").'</th>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("19 %").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("15 %").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("0 %").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($disposals['disposals'] as $disposal) {

				$nature = match($disposal['type']) {
					'asset' => $disposal['accountLabel'].' '.encode($disposal['description']),
					'operation', 'title' => encode($disposal['description']),
				};

				$annotations = [s("Cédée le {value}", \util\DateUi::numeric($disposal['date'], \util\DateUi::DATE))];

				if($disposal['lossDate'] !== NULL) {
					$annotations[] = s("Indemnité du sinistre du {value}", \util\DateUi::numeric($disposal['lossDate'], \util\DateUi::DATE));
				} else if($disposal['isIndemnityAfter']) {
					$annotations[] = s("Sinistre indemnisé après l'exercice, compté dans l'exercice de l'accord");
				}

				if($disposal['isUndated']) {
					$annotations[] = s("Date d'entrée non saisie");
				}

				if($disposal['reason'] !== NULL) {
					$annotations[] = match($disposal['reason']) {
						FixedAssetLib::TITLE_NET_VALUE_MISSING => s("Aucune valeur comptable en 6671 ce jour-là"),
						FixedAssetLib::TITLE_AMBIGUOUS => s("Plusieurs cessions de titres le même jour"),
						FixedAssetLib::TITLE_PRODUCT_UNREAD => s("Prix de cession à chercher au compte 767"),
					};
				}

				$h .= '<tr>';
					$h .= '<td class="tax-return-nature">'.(($disposal['asset'] === NULL or TaxReturnUi::isPhoto($eFinancialYear)) ? $nature : '<a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$disposal['asset'], $eStructure).'">'.$nature.'</a>');
						foreach($annotations as $annotation) {
							$h .= '<br><span class="util-annotation">'.$annotation.'</span>';
						}
					$h .= '</td>';
					foreach($columns as $column) {
						$h .= '<td class="vat-cerfa-input text-end">'.(($disposal['cases'][$column] === NULL) ? '' : $uiTaxReturn->getCase($disposal['cases'][$column])).'</td>';
					}
				$h .= '</tr>';

			}

			$h .= $this->getDisposalTotal(s("Total"), [], Form2033_2026Lib::DISPOSAL_TOTALS, $disposals['cases']);
			$h .= $this->getDisposalTotal(s("Régularisations"), ['gross', 'amortization', 'residual', 'price'], Form2033_2026Lib::DISPOSAL_ADJUSTMENTS, $disposals['cases']);
			$h .= $this->getDisposalTotal(s("Total général"), ['gross', 'amortization', 'residual', 'price'], Form2033_2026Lib::DISPOSAL_GRAND_TOTALS, $disposals['cases']);

		$h .= '</table>';

		return '<div id="tax-return-disposals2033">'.$uiTaxReturn->getForm($header, $h).'</div>';

	}

	/**
	 * Une rangée de totaux du cadre III : les colonnes qu'elle ne porte pas restent vides.
	 *
	 * @param array $skipped Les colonnes sans case sur cette rangée
	 * @param array $codes La case de chaque colonne portée
	 */
	protected function getDisposalTotal(string $label, array $skipped, array $codes, array $cases): string {

		$uiTaxReturn = new TaxReturnUi();

		$h = '<tr class="tr-bold">';
			$h .= '<td class="tax-return-nature">'.$label.'</td>';
			foreach(array_keys(Form2033_2026Lib::DISPOSAL_TOTALS) as $column) {

				if(in_array($column, $skipped, TRUE)) {
					$h .= '<td class="vat-cerfa-input"></td>';
					continue;
				}

				$value = $cases[$codes[$column]];
				$h .= '<td class="vat-cerfa-input text-end">'.(($value === NULL) ? '' : $uiTaxReturn->getCase($value)).'</td>';

			}
		$h .= '</tr>';

		return $h;

	}

}
?>
