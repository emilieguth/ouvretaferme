<?php
namespace taxReturn;

/**
 * Le 2139-E de la liasse fiscale (incrément 2), selon la planche validée le 25/09/2026
 * (section 9) : le cadre A aux lignes du formulaire, le cadre B depuis le registre, le cadre C à
 * renseigner, et « néant » en bloc quand le tableau entier est vide (8B).
 *
 * L'incrément 3 rend le cadre C saisissable, en lignes libres dont le total fait HK (R59, planche du
 * 26/09/2026, scène e1). Le 2139-E entier se remplace à chaque geste sur ses lignes : le bloc « néant »
 * disparaît avec la première, et revient avec la dernière retirée.
 */
class ProvisionUi {

	public static function urlDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $line): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':detailProvision?line='.$line;
	}

	public function getProvisions(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $provisions, array $excess, array $result, bool $isWritable): string {

		$lines = $result['lines'][ResultLib::PROVISIONS];

		$h = '<div id="tax-return-provisions">';

		if(
			$provisions['isEmpty'] and
			$excess['isEmpty'] and
			LineUi::getShownLines($lines) === []
		) {

			$h .= \main\DesignUi::getBlockEmpty(
				s("Pas de provision dans l'exercice"),
				s("Cochez la case « Néant » du tableau sur impots.gouv."),
				$isWritable ? '<a href="'.LineUi::urlLines($eStructure, $eFinancialYear, ResultLib::PROVISIONS).'" class="btn btn-outline-primary">'.s("Renseigner le cadre C").'</a>' : ''
			);

		} else {

			$uiTaxReturn = new TaxReturnUi();

			$title = '<h3>'.s("Cadre A · Nature des provisions").'</h3>';

			if($provisions['isEmpty']) {
				$h .= $uiTaxReturn->getForm($title.'<p class="util-empty">'.s("Néant, aucune provision dans l'exercice.").'</p>');
			} else {
				$h .= $uiTaxReturn->getForm($title, $this->getLines($eStructure, $eFinancialYear, $provisions, ProvisionLib::CHAPTERS, $isWritable));
			}

			$title = '<h3 class="mt-2">'.s("Cadre B · Mouvements des amortissements dérogatoires").'</h3>';

			if($excess['isEmpty']) {
				$h .= $uiTaxReturn->getForm($title.'<p class="util-empty">'.s("Néant, aucun amortissement dérogatoire dans l'exercice. Cochez la case « Néant » du tableau sur impots.gouv.").'</p>');
			} else {
				$h .= $uiTaxReturn->getForm($title, $this->getExcess($eFinancialYear, $excess, $this->getCategoryLabels()));
			}

			// HK peut porter une saisie qui remplace la somme des lignes : sa valeur d'aujourd'hui se lit sous la case du 2139-B
			$h .= $this->getNotDeductible($eStructure, $eFinancialYear, ResultLib::PROVISIONS, $lines, $result, s("Total, reporté ligne HK de la 2139-B"), '', $isWritable);

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * @param array $chapters Les lignes de chaque famille, celles de la 2139-E ou celles du 2033-D
	 */
	public function getLines(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $provisions, array $chapters, bool $isWritable): string {

		$uiTaxReturn = new TaxReturnUi();

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Montant au début de l'exercice (€)").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Dotations de l'exercice (€)").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Reprises de l'exercice (€)").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Montant à la fin de l'exercice (€)").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($chapters as $chapter => $lines) {

				$h .= '<tr><th class="vat-cerfa-chapter-title" colspan="5">'.match($chapter) {
					'regulated' => s("Provisions réglementées"),
					'risks' => s("Provisions pour risques et charges"),
					'depreciations' => s("Provisions pour dépréciation"),
				}.'</th></tr>';

				foreach($lines as $line) {

					if($line === ProvisionLib::COWS) {
						$h .= $this->getCows($eStructure, $eFinancialYear, $provisions['lines'][$line], $isWritable);
						continue;
					}

					$h .= '<tr>';
						$h .= '<td>'.$this->getLabel($line).'</td>';
						foreach($provisions['lines'][$line]['cases'] as $column => $case) {
							$value = $uiTaxReturn->getCase($case);
							$h .= '<td class="vat-cerfa-input text-end">'.(($value === '' or TaxReturnUi::isPhoto($eFinancialYear)) ? $value : '<a href="'.self::urlDetail($eStructure, $eFinancialYear, $line).'">'.$value.'</a>').$this->getToday($eFinancialYear, 'provisions', $line, $column).'</td>';
						}
					$h .= '</tr>';

				}

			}

			$h .= '<tr class="tr-bold">';
				$h .= '<td>'.s("Total").'</td>';
				foreach($provisions['total'] as $column => $case) {
					$h .= '<td class="vat-cerfa-input text-end">'.$uiTaxReturn->getCase($case).$this->getToday($eFinancialYear, 'provisions', 'total', $column).'</td>';
				}
			$h .= '</tr>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * La ligne de la provision de l'article 73 A : le début, la dotation et la reprise se saisissent
	 * dans leur cellule, la fin s'en déduit.
	 */
	protected function getCows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $line, bool $isWritable): string {

		$uiTaxReturn = new TaxReturnUi();
		$form = new \util\FormUi();

		$h = '<tr>';
			$h .= '<td>'.$this->getLabel(ProvisionLib::COWS).'</td>';

			foreach($line['cases'] as $column => $case) {

				$isEntered = array_key_exists($column, $line['entries']);
				$value = $isEntered ? $uiTaxReturn->getCaseOrZero($case) : $uiTaxReturn->getCase($case);

				if(
					$isWritable and
					in_array($column, ProvisionLib::COWS_COLUMNS, TRUE)
				) {

					$cell = \main\QuickInlineUi::get(
						'tax-return-cows-'.$column,
						\main\QuickInlineUi::open($value),
						TaxReturnUi::url($eStructure, $eFinancialYear).':doUpdateProvision',
						['code' => ProvisionLib::COWS, 'key' => $column],
						$form->inputGroup(
							$form->number('value', $isEntered ? $case : NULL, ['min' => 0]).
							$form->unit('€'),
							['class' => 'tax-return-amount']
						)
					);

					$class = $isEntered ? '' : ' tax-return-optional';

				} else {
					$cell = $value;
					$class = '';
				}

				$h .= '<td class="vat-cerfa-input text-end'.$class.'">'.$cell.$this->getToday($eFinancialYear, 'provisions', ProvisionLib::COWS, $column).'</td>';

			}

		$h .= '</tr>';

		return $h;

	}

	/**
	 * @param array $labels Le libellé de chaque catégorie, celles de la 2139-E ou celles du 2033-D
	 */
	public function getExcess(\financialYear\FinancialYear $eFinancialYear, array $excess, array $labels): string {

		$uiTaxReturn = new TaxReturnUi();

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Dotations (€)").'</th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Reprises (€)").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($excess['categories'] as $category => $values) {

				$h .= '<tr>';
					$h .= '<td>'.$labels[$category].'</td>';
					foreach(['dotation', 'recovery'] as $column) {
						$h .= '<td class="vat-cerfa-input text-end">'.$uiTaxReturn->getCase($values['cases'][$column]).$this->getToday($eFinancialYear, 'excess', $category, $column).'</td>';
					}
				$h .= '</tr>';

			}

			$h .= '<tr class="tr-bold">';
				$h .= '<td>'.s("Total").'</td>';
				foreach(['dotation', 'recovery'] as $column) {
					$h .= '<td class="vat-cerfa-input text-end">'.$uiTaxReturn->getCase($excess['total'][$column]).$this->getToday($eFinancialYear, 'excess', 'total', $column).'</td>';
				}
			$h .= '</tr>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le cadre C (R59, R60) : la CSG non déductible et la CRDS, puis les congés à payer (Y1), s'y saisissent
	 * une seule fois, chacun sur sa ligne fixe, que l'écran propose tant que l'exercice s'écrit. Vide, une
	 * ligne fixe ne compte pas parmi les lignes, et une liasse déposée ne la montre pas. La part non déductible des
	 * dépréciations d'immobilisations y est pré-calculée, au 2139-E comme au 2033-D, qui n'a sinon que des lignes
	 * libres.
	 *
	 * @param string $group Le groupe des lignes, celui de la 2139 ou celui de la 2033
	 * @param array $result Ce que lit l'origine d'une ligne pré-calculée (LineUi::getPrecomputedRow()), la section B de la 2139 ou les données de la 2033
	 * @param string $total Le libellé du total, qui dit la ligne où il se reporte
	 * @param string $totalToday La valeur d'aujourd'hui du total quand la liasse déposée a bougé (R123)
	 */
	public function getNotDeductible(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $group, array $lines, array $result, string $total, string $totalToday, bool $isWritable): string {

		$uiLine = new LineUi();

		// Le titre du cadre ne peut pas dire qu'il ne compte que les lignes renseignées : un 0 à côté des lignes
		// fixes vides se lirait comme une contradiction, il ne s'affiche donc pas (décidé le 05/10/2026)
		$count = count(LineUi::getShownLines($lines));

		$header = \main\DesignUi::getTitle(
			'h3',
			s("Cadre C · Dotations aux provisions et charges à payer non déductibles").($count > 0 ? ' '.\main\DesignUi::getCounter($count) : ''),
			$isWritable ? '<div>'.$uiLine->getCreateButton($eStructure, $eFinancialYear, $group, s("Ajouter une ligne")).'</div>' : '',
			'mt-2'
		);

		if($isWritable === FALSE) {
			$lines = LineUi::getShownLines($lines);
		}

		if($lines === []) {
			return new TaxReturnUi()->getForm($header.'<p class="util-empty">'.s("Néant, aucune dotation non déductible saisie.").'</p>');
		}

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Montant (€)").'</th>';
					$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($lines as $line) {

					if($line['key'] === NULL) {
						$h .= $uiLine->getFreeRow($eStructure, $eFinancialYear, $line, $isWritable, 'vat-cerfa-input');
					} else if(in_array($line['key'], ResultLib::ENTERED_LINES, TRUE)) {
						$h .= $uiLine->getEnteredRow($eStructure, $eFinancialYear, $group, $line, $isWritable, 'vat-cerfa-input', 'provision');
					} else {
						$h .= $uiLine->getPrecomputedRow($eStructure, $eFinancialYear, $group, $line, $result, $isWritable, 'vat-cerfa-input', 'provision');
					}

				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td>'.$total.'</td>';
					$h .= '<td class="vat-cerfa-input text-end">'.\util\TextUi::number(array_sum(array_map(fn($line) => (int)$line['value'], $lines)), 0).$totalToday.'</td>';
					$h .= '<td></td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return new TaxReturnUi()->getForm($header, $h);

	}

	protected function getToday(\financialYear\FinancialYear $eFinancialYear, string $section, string $row, string $column): string {
		return TaxReturnUi::getTodayRow($eFinancialYear, $section, $row, $column, fn(int $value) => new TaxReturnUi()->getCaseOrZero($value));
	}

	public function getCategoryLabels(): array {

		return [
			ProvisionLib::INTANGIBLE => s("Immobilisations incorporelles"),
			ProvisionLib::LAND => s("Terrains"),
			ProvisionLib::BUILDINGS => s("Constructions"),
			ProvisionLib::TECHNICAL => s("Installations techniques, matériel et outillage"),
			ProvisionLib::GENERAL => s("Installations générales, agencements, aménagements divers"),
			ProvisionLib::TRANSPORT => s("Matériel de transport"),
			ProvisionLib::OTHER_TANGIBLE => s("Autres immobilisations corporelles"),
		];

	}

	public function getLabel(string $line): string {

		return match($line) {
			ProvisionLib::EXCESS => s("Amortissements dérogatoires"),
			ProvisionLib::COWS => s("Provision pour augmentation de la valeur des stocks de vaches laitières et allaitantes"),
			ProvisionLib::REGULATED => s("Autres provisions réglementées"),
			ProvisionLib::RISKS => s("Provisions pour risques et charges"),
			ProvisionLib::FIXED_ASSETS => s("Sur immobilisations"),
			ProvisionLib::STOCKS => s("Sur stocks et en-cours"),
			ProvisionLib::CUSTOMERS => s("Sur clients et comptes rattachés"),
			ProvisionLib::OTHERS => s("Autres provisions pour dépréciation"),
		};

	}

	/**
	 * Le détail d'une ligne de provisions, du 2139-E (R51) ou du 2033-D : ses comptes et leurs mouvements de
	 * l'exercice, puis les cases de la ligne.
	 */
	public function getDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $line, array $accounts, array $cases, array $descriptions, array $cows, bool $isForm2033): \Panel {

		$uiTaxReturn = new TaxReturnUi();

		$h = '<p>'.($isForm2033 ? s("2033-D, cadre I, exercice {value}", $eFinancialYear->getLabel()) : s("2139-E, cadre A, exercice {value}", $eFinancialYear->getLabel())).' · '.p("{value} compte", "{value} comptes", count($accounts)).'</p>';

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="td-min-content">'.s("Compte").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-end">'.s("Début").'</th>';
					$h .= '<th class="text-end">'.s("Dotations").'</th>';
					$h .= '<th class="text-end">'.s("Reprises").'</th>';
					$h .= '<th class="text-end">'.s("Fin").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($accounts as $accountLabel => $amounts) {

					$accountLabel = (string)$accountLabel;

					$h .= '<tr>';
						$h .= '<td class="td-min-content">'.new \overview\CommonUi()->getDropdownClass($eStructure, $eFinancialYear, $accountLabel, $descriptions[$accountLabel]).'</td>';
						$h .= '<td>'.encode($descriptions[$accountLabel]).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($amounts['start']).'</td>';
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($amounts['dotation']).'</td>';
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($amounts['recovery']).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($amounts['end']).'</td>';
					$h .= '</tr>';

				}

				if(
					$line === ProvisionLib::REGULATED and
					array_filter($cows) !== []
				) {

					$h .= '<tr>';
						$h .= '<td></td>';
						$h .= '<td>'.s("Portée à la ligne de la provision pour augmentation de la valeur des stocks de vaches laitières et allaitantes").'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money(-$cows['start']).'</td>';
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money(-$cows['dotation']).'</td>';
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money(-$cows['recovery']).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money(-$cows['end']).'</td>';
					$h .= '</tr>';

				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td></td>';
					$h .= '<td>'.s("Ligne arrondie à l'euro").'</td>';
					$h .= '<td class="text-end">'.$uiTaxReturn->getCase($cases['start']).'</td>';
					$h .= '<td class="text-end t-highlight">'.$uiTaxReturn->getCase($cases['dotation']).'</td>';
					$h .= '<td class="text-end t-highlight">'.$uiTaxReturn->getCase($cases['recovery']).'</td>';
					$h .= '<td class="text-end">'.$uiTaxReturn->getCase($cases['end']).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: $this->getLabel($line),
			body: $h
		);

	}

}
?>
