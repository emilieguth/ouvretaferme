<?php
namespace taxReturn;

/**
 * L'onglet de l'impôt sur les sociétés d'une liasse 2033, selon la planche du lot 2065 validée le 29/10/2026 (bloc 5,
 * direction A) : un seul tableau sur la grille des cases du Cerfa, découpé par chapitres, pour garder un bord droit
 * commun et tenir à 360 px. Il prépare le relevé d'acompte 2571 et le relevé de solde 2572, qui ne font pas partie de
 * la liasse : le PDF ne l'imprime pas.
 *
 * Les acomptes versés et les crédits d'impôt se saisissent comme une case de la 2065, d'où l'héritage de DeclarationUi,
 * qui porte la cellule et son champ.
 */
class CorporateTaxUi extends DeclarationUi {

	public function get(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $corporateTax, array $toFill, bool $isCompany, int $capital, bool $isWritable): string {

		$uiTaxReturn = new TaxReturnUi();

		$h = '<div id="tax-return-corporate-tax">';

		if($corporateTax['isComputed'] === FALSE) {
			$h .= $uiTaxReturn->getForm($this->getMissing($eStructure, $eFinancialYear, first($corporateTax['reasons']), $isWritable));
		} else {

			$table = '<table class="vat-cerfa tax-return-amounts">';

				$table .= '<thead>';
					$table .= '<tr>';
						$table .= '<th class="vat-cerfa-title"></th>';
						$table .= '<th class="vat-cerfa-title"></th>';
						$table .= '<th class="vat-cerfa-title text-center">'.s("Montant (€)").'</th>';
					$table .= '</tr>';
				$table .= '</thead>';

				$table .= $this->getChapter(s("Calcul de l'impôt"));
				$table .= $this->getComputation($eStructure, $eFinancialYear, $corporateTax);

				$table .= $this->getChapter(s("Taux réduit de {rate} %", ['rate' => CorporateTaxLib::REDUCED_RATE * 100]));
				$table .= $this->getConditions($corporateTax, $isCompany, $capital);

				$table .= $this->getChapter(s("Solde"));
				$table .= $this->getBalance($eStructure, $eFinancialYear, $corporateTax, $toFill, $isWritable);

				$table .= $this->getChapter(s("Acomptes de l'exercice {year}", ['year' => $this->getNextLabel($corporateTax)]));
				$table .= $this->getInstalments($eFinancialYear, $corporateTax);

			$table .= '</table>';

			$h .= $uiTaxReturn->getForm('<h3>'.s("Impôt sur les sociétés").'</h3>', $table);
			$h .= \main\DesignUi::getCallout('info', s("{siteName} ne paie et ne dépose rien. Le relevé de solde 2572 et les acomptes 2571 se télédéclarent, avec leur paiement, sur votre espace professionnel impots.gouv."), 'mt-1');

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Sans associés, ou avec des parts qui ne disent pas si les personnes physiques atteignent 75 %, le taux ne se
	 * connaît pas : le 2033-F est ce qui reste à faire. Un exercice qui couvre une année civile sans bilan ne se
	 * corrige pas dans la liasse, et une liasse qu'on ne modifie pas n'invite à aucune saisie.
	 */
	protected function getMissing(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $reason, bool $isWritable): string {

		$text = match($reason) {
			CorporateTaxLib::CALENDAR_YEAR => s("L'exercice couvre une année civile au cours de laquelle aucun bilan n'a été établi, et l'impôt ne se calcule alors pas sur le seul exercice."),
			CorporateTaxLib::ASSOCIATES_MISSING => s("Le taux de {rate} % dépend de la part du capital et des bénéfices que détiennent des personnes physiques. Saisissez les associés de la société au 2033-F.", ['rate' => CorporateTaxLib::REDUCED_RATE * 100]),
			CorporateTaxLib::SHARES_OVER => s("Les parts saisies au 2033-F dépassent 100 %. Le taux de {rate} % dépend de la part du capital et des bénéfices que détiennent des personnes physiques.", ['rate' => CorporateTaxLib::REDUCED_RATE * 100]),
			CorporateTaxLib::SHARES_INCOMPLETE => s("Les parts saisies au 2033-F n'atteignent pas 100 % et ne disent pas encore si des personnes physiques détiennent {threshold} % du capital et des bénéfices.", ['threshold' => CorporateTaxLib::NATURAL_THRESHOLD]),
		};

		$buttons = '';

		if($isWritable and $reason !== CorporateTaxLib::CALENDAR_YEAR) {
			$buttons = '<a '.TaxReturnUi::getSheetLink($eStructure, $eFinancialYear, 'f', '#tax-return-associates').' class="btn btn-primary">'.match($reason) {
				CorporateTaxLib::ASSOCIATES_MISSING => s("Saisir les associés"),
				CorporateTaxLib::SHARES_OVER, CorporateTaxLib::SHARES_INCOMPLETE => s("Corriger les parts"),
			}.'</a>';
		}

		return \main\DesignUi::getBlockEmpty(s("L'impôt ne se calcule pas encore"), $text, $buttons, cta: TRUE);

	}

	protected function getChapter(string $label): string {
		return '<tbody><tr><th class="vat-cerfa-chapter-title" colspan="3">'.$label.'</th></tr></tbody>';
	}

	/**
	 * La base et l'impôt de chaque taux qui porte une base, puis le total. La base est la part de la case 370 du
	 * 2033-B imposée à ce taux et mène à son détail, l'impôt se lit à côté d'elle.
	 */
	protected function getComputation(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $corporateTax): string {

		$cases = $corporateTax['cases'];

		$h = '';

		foreach([CorporateTaxLib::REDUCED_BASE => CorporateTaxLib::REDUCED, CorporateTaxLib::NORMAL_BASE => CorporateTaxLib::NORMAL] as $base => $tax) {

			if($cases[$base] === 0) {
				continue;
			}

			// Une liasse déposée montre sa photo, qu'un lien vers le 2033-B du jour contredirait
			$link = TaxReturnUi::isPhoto($eFinancialYear) ? '' : TaxReturnUi::getSheetLink($eStructure, $eFinancialYear, 'b', '#tax-return-case-'.Form2033_2026Lib::PROFIT);

			$h .= $this->getAmountRow($eFinancialYear, $base, $cases[$base], link: $link);
			$h .= $this->getAmountRow($eFinancialYear, $tax, $cases[$tax]);

		}

		$h .= $this->getAmountRow($eFinancialYear, CorporateTaxLib::TOTAL, $cases[CorporateTaxLib::TOTAL], isTotal: TRUE);

		return $h;

	}

	/**
	 * Chaque condition du taux réduit en une phrase qui porte sa valeur, cochée quand elle est remplie. Pour un
	 * entrepreneur individuel, la détention et la libération du capital sont réputées remplies (article 1655 sexies du
	 * CGI) : seul le chiffre d'affaires se vérifie.
	 *
	 * @param int $capital Le capital social de la case 120 du 2033-A
	 */
	protected function getConditions(array $corporateTax, bool $isCompany, int $capital): string {

		$conditions = [
			[$corporateTax['conditions']['turnover'], s("Chiffre d'affaires de {turnover} € sur 12 mois, au plus {ceiling} €", [
				'turnover' => \util\TextUi::number($corporateTax['turnover'], 0),
				'ceiling' => \util\TextUi::number(CorporateTaxLib::TURNOVER_CEILING, 0),
			])],
		];

		if($isCompany) {

			$conditions[] = [
				$corporateTax['conditions']['paidUp'],
				$corporateTax['conditions']['paidUp'] ?
					s("Capital de {capital} €, entièrement libéré", ['capital' => \util\TextUi::number($capital, 0)]) :
					s("Capital de {capital} €, qui n'est pas entièrement libéré", ['capital' => \util\TextUi::number($capital, 0)])
			];

			$conditions[] = [$corporateTax['shares']['capitalShare']['isMet'], s("{share} % du capital détenu par des personnes physiques, au moins {threshold} %", [
				'share' => \util\TextUi::number($corporateTax['shares']['capitalShare']['value'], NULL),
				'threshold' => CorporateTaxLib::NATURAL_THRESHOLD,
			])];

			$conditions[] = [$corporateTax['shares']['profitShare']['isMet'], s("{share} % des droits dans les bénéfices détenus par des personnes physiques, au moins {threshold} %", [
				'share' => \util\TextUi::number($corporateTax['shares']['profitShare']['value'], NULL),
				'threshold' => CorporateTaxLib::NATURAL_THRESHOLD,
			])];

		}

		$h = '';

		// Une condition qui tombe est un état du calcul et non une alerte : sa croix reste à la couleur du texte
		foreach($conditions as [$isMet, $label]) {

			$icon = $isMet ? '<span class="color-success">'.\Asset::icon('check-lg').'</span>' : \Asset::icon('x-lg');

			$h .= '<tbody><tr><td>'.$icon.' '.$label.'</td><td class="vat-cerfa-identifier"></td><td class="vat-cerfa-input text-end"></td></tr></tbody>';

		}

		return $h;

	}

	/**
	 * L'impôt, ce qui s'en retranche, puis ce qui reste à payer à la date limite du solde, ou l'excédent quand les
	 * acomptes et les crédits dépassent l'impôt.
	 */
	protected function getBalance(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $corporateTax, array $toFill, bool $isWritable): string {

		$cases = $corporateTax['cases'];

		$h = $this->getAmountRow($eFinancialYear, CorporateTaxLib::TOTAL.'-balance', $cases[CorporateTaxLib::TOTAL], label: $this->getCaseLabel(CorporateTaxLib::TOTAL));
		$h .= $this->getEntryRow($eStructure, $eFinancialYear, CorporateTaxLib::PAID, $toFill[CorporateTaxLib::PAID], $isWritable, s("Débits du compte {account} réglés en banque ou en caisse pendant l'exercice.", ['account' => CorporateTaxLib::STATE_ACCOUNT]));
		$h .= $this->getEntryRow($eStructure, $eFinancialYear, CorporateTaxLib::CREDITS, $toFill[CorporateTaxLib::CREDITS], $isWritable);
		$h .= $this->getAmountRow($eFinancialYear, CorporateTaxLib::BALANCE, $cases[CorporateTaxLib::BALANCE], label: s("Solde à payer au plus tard le {date}", ['date' => \util\DateUi::numeric($corporateTax['deadline'], \util\DateUi::DATE)]), isTotal: TRUE);

		if($cases[CorporateTaxLib::EXCESS] > 0) {
			$h .= $this->getAmountRow($eFinancialYear, CorporateTaxLib::EXCESS, $cases[CorporateTaxLib::EXCESS], isTotal: TRUE);
		}

		return $h;

	}

	/**
	 * Les quatre échéances de l'exercice suivant, ou la phrase qui dit pourquoi aucune n'est due.
	 *
	 * Le premier acompte dit sur quoi il se calcule quand ce n'est pas l'exercice lui-même. Après un exercice sans
	 * impôt dû au-delà de 3 000 €, il reste dû sur l'exercice précédent alors que les trois suivants sont nuls : il se
	 * déduira du solde, et sans bénéfice la case de minoration du relevé 2571 permet de ne pas le verser (CGI 1668,
	 * 4 bis), deux phrases dans l'ordre arrêté le 29/10/2026.
	 */
	protected function getInstalments(\financialYear\FinancialYear $eFinancialYear, array $corporateTax): string {

		$instalments = $corporateTax['instalments'];
		$year = $eFinancialYear->getLabel();
		$next = $this->getNextLabel($corporateTax);
		$previous = new \financialYear\FinancialYear($corporateTax['previous'])->getLabel();

		if($instalments['isDue'] === FALSE) {

			$text = match($instalments['reason']) {
				CorporateTaxLib::NO_PROFIT => s("Aucun acompte n'est dû pour {next}, l'exercice {year} n'ayant pas de bénéfice.", ['next' => $next, 'year' => $year]),
				CorporateTaxLib::BELOW_THRESHOLD => s("Aucun acompte n'est dû pour {next}, l'impôt de {year} ne dépassant pas {threshold} €.", ['next' => $next, 'year' => $year, 'threshold' => \util\TextUi::number(CorporateTaxLib::INSTALMENT_THRESHOLD, 0)]),
			};

			return '<tbody><tr><td>'.$text.'</td><td class="vat-cerfa-identifier"></td><td class="vat-cerfa-input text-end"></td></tr></tbody>';

		}

		$list = $instalments['list'];
		$notes = [[], [], [], []];

		if($instalments['reason'] === NULL) {

			if($instalments['first'] !== NULL) {
				$notes[0][] = match($instalments['first']) {
					CorporateTaxLib::FIRST_PREVIOUS => s("Calculé sur l'impôt de l'exercice précédent, et régularisé avec le deuxième acompte."),
					CorporateTaxLib::FIRST_INCOME_TAX => s("{year} étant votre premier exercice à l'impôt sur les sociétés, rien n'est dû à cette date.", ['year' => $year]),
					CorporateTaxLib::FIRST_UNKNOWN => s("Si votre exercice {previous} était à l'impôt sur les sociétés, le premier acompte se calcule sur lui et se régularise avec le deuxième. Si {year} est votre premier exercice à l'impôt sur les sociétés, rien n'est dû à cette date.", ['previous' => $previous, 'year' => $year]),
				};
			}

			// Le deuxième acompte régularise un premier qui ne se connaît pas : seule sa part propre s'affiche
			if($instalments['first'] === CorporateTaxLib::FIRST_UNKNOWN) {
				$list[1]['amount'] = $instalments['quarter'];
				$notes[1][] = s("Plus la régularisation du premier acompte, ou {half} € en tout pour un premier exercice à l'impôt sur les sociétés, soit la moitié de l'impôt de {year}.", ['half' => \util\TextUi::number($instalments['half'], 0), 'year' => $year]);
			}

		} else {

			if($instalments['first'] === CorporateTaxLib::FIRST_UNKNOWN) {
				$notes[0][] = s("Si votre exercice {previous} était à l'impôt sur les sociétés, le premier acompte se calcule sur lui. Si {year} est votre premier exercice à l'impôt sur les sociétés, rien n'est dû à cette date.", ['previous' => $previous, 'year' => $year]);
			}

			if($instalments['reason'] === CorporateTaxLib::NO_PROFIT) {
				$notes[0][] = s("Votre dernier exercice n'ayant pas de bénéfice imposable, vous pouvez ne pas verser cet acompte en remplissant la case de minoration du relevé 2571.");
			}

			if($list[0]['amount'] !== NULL) {

				$arguments = ['amount' => \util\TextUi::money($list[0]['amount'], precision: 0), 'date' => \util\DateUi::numeric($list[0]['date'], \util\DateUi::DAY_MONTH)];

				$notes[0][] = match($instalments['reason']) {
					CorporateTaxLib::NO_PROFIT => s("Si vous le versez, les trois acomptes suivants étant nuls, les {amount} versés le {date} viendront en déduction du solde de l'exercice.", $arguments),
					CorporateTaxLib::BELOW_THRESHOLD => s("Les trois acomptes suivants étant nuls, les {amount} versés le {date} viendront en déduction du solde de l'exercice.", $arguments),
				};

			}

		}

		$h = '';

		foreach($list as $index => $instalment) {

			$label = \util\DateUi::numeric($instalment['date'], \util\DateUi::DATE);

			foreach($notes[$index] as $note) {
				$label .= '<br><span class="util-annotation">'.$note.'</span>';
			}

			$h .= '<tbody><tr><td>'.$label.'</td><td class="vat-cerfa-identifier"></td><td class="vat-cerfa-input text-end">'.(($instalment['amount'] === NULL) ? '' : new TaxReturnUi()->getCaseOrZero($instalment['amount'])).'</td></tr></tbody>';

		}

		return $h;

	}

	/**
	 * Une case calculée, qui ne se saisit pas.
	 *
	 * @param string $link Les attributs du lien vers ce qui fonde le montant, quand il en a un
	 */
	protected function getAmountRow(\financialYear\FinancialYear $eFinancialYear, string $code, int $value, ?string $label = NULL, string $link = '', bool $isTotal = FALSE): string {

		$uiTaxReturn = new TaxReturnUi();

		$view = $uiTaxReturn->getCaseOrZero($value);

		if($link !== '') {
			$view = '<a '.$link.'>'.$view.'</a>';
		}

		$h = '<tbody id="tax-return-case-'.$code.'">';
			$h .= '<tr'.($isTotal ? ' class="tr-bold"' : '').'>';
				$h .= '<td>'.($label ?? $this->getCaseLabel($code)).'</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input text-end">'.$view.TaxReturnUi::getToday($eFinancialYear, $code, fn(int $value) => $uiTaxReturn->getCaseOrZero($value)).'</td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * Une case qui se saisit, les acomptes versés pré-calculés depuis le compte 444 et les crédits d'impôt.
	 */
	protected function getEntryRow(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $case, bool $isWritable, ?string $note = NULL): string {

		[$cell, $class, $links] = $this->getCell($eStructure, $eFinancialYear, $code, $case, $isWritable);

		$label = $this->getCaseLabel($code);

		if($note !== NULL) {
			$label .= '<br><span class="util-annotation">'.$note.'</span>';
		}

		$h = '<tbody id="tax-return-case-'.$code.'">';
			$h .= '<tr>';
				$h .= '<td>'.$label.$links.'</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="'.$class.'">'.$cell.TaxReturnUi::getToday($eFinancialYear, $code, fn(int $value) => $this->getValue($code, $value, '0')).'</td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * Des acomptes versés que la comptabilité ne trouve pas se présentent comme une saisie vide, à la façon d'une
	 * case pré-calculée sans calcul de la 2065. Une liasse qu'on ne modifie pas n'invite à aucune saisie et montre
	 * le zéro calculé.
	 */
	protected function getCell(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $case, bool $isWritable): array {

		if(
			$isWritable and
			$case['nature'] === ResultLib::PRECOMPUTED and
			$case['isManual'] === FALSE and
			$case['value'] === 0
		) {
			$case['nature'] = ResultLib::ENTRY;
			$case['value'] = NULL;
		}

		return parent::getCell($eStructure, $eFinancialYear, $code, $case, $isWritable);

	}

	protected function getKind(string $code): string {
		return DeclarationLib::AMOUNT;
	}

	/**
	 * L'exercice suivant, de douze mois, nommé comme un exercice.
	 */
	protected function getNextLabel(array $corporateTax): string {
		return new \financialYear\FinancialYear($corporateTax['next'])->getLabel();
	}

	public function getCaseLabel(string $code): string {

		return match($code) {
			CorporateTaxLib::REDUCED_BASE => s("Bénéfice imposé à {rate} %", ['rate' => CorporateTaxLib::REDUCED_RATE * 100]),
			CorporateTaxLib::REDUCED => s("Impôt à {rate} %", ['rate' => CorporateTaxLib::REDUCED_RATE * 100]),
			CorporateTaxLib::NORMAL_BASE => s("Bénéfice imposé à {rate} %", ['rate' => CorporateTaxLib::NORMAL_RATE * 100]),
			CorporateTaxLib::NORMAL => s("Impôt à {rate} %", ['rate' => CorporateTaxLib::NORMAL_RATE * 100]),
			CorporateTaxLib::TOTAL => s("Impôt sur les sociétés"),
			CorporateTaxLib::PAID => s("Acomptes versés pendant l'exercice"),
			CorporateTaxLib::CREDITS => s("Crédits d'impôt imputés"),
			CorporateTaxLib::BALANCE => s("Solde à payer"),
			CorporateTaxLib::EXCESS => s("Excédent"),
		};

	}

}
?>
