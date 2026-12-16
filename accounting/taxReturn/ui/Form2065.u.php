<?php
namespace taxReturn;

/**
 * La déclaration 2065 et son annexe 2065 bis, deux onglets en tête de la liasse 2033, selon la planche validée le
 * 29/10/2026. Elles se saisissent comme la page 1 de la 2139, dont elles reprennent les rangs et les cellules ; seule
 * la sorte de chaque case se lit dans la table de la 2065 (Form2065_2026Lib::CASES).
 *
 * Le cadre H de la 2065 bis porte une ligne par associé du 2033-F. Une saisie ne rend que sa case : rendre la ligne
 * effacerait la case voisine que l'utilisateur a pu ouvrir pendant l'envoi.
 */
class Form2065Ui extends DeclarationUi {

	public static function urlUpdatePartner(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':doUpdatePartner';
	}

	/**
	 * La 2065 : l'identification, l'activité, le résultat fiscal, les options et la comptabilité.
	 */
	public function getDeclaration(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $form2065, bool $isWritable): string {

		$tables = $this->getTables();

		$h = '';

		foreach(['A', 'B', 'C1', 'C2', 'C3', 'C4', 'E', 'F'] as $frame) {
			$h .= $this->getFrame($eStructure, $eFinancialYear, $tables[$frame], $form2065, $isWritable);
		}

		return $h;

	}

	/**
	 * La 2065 bis : les distributions, les rémunérations des associés pour les formes que vise le cadre H, les
	 * établissements et les salaires. Le suivi des moins-values à long terme du cadre J reste vide : la liasse n'en
	 * reporte aucune.
	 */
	public function getAnnex(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $form2065, \Collection $cAssociate, bool $isWritable): string {

		$tables = $this->getTables();

		$h = $this->getFrame($eStructure, $eFinancialYear, $tables['G'], $form2065, $isWritable);

		if($form2065['isPartners']) {
			$h .= $this->getPartners($eStructure, $eFinancialYear, $form2065, $cAssociate, $isWritable);
		}

		$h .= $this->getFrame($eStructure, $eFinancialYear, $tables['I'], $form2065, $isWritable);
		$h .= $this->getFrame($eStructure, $eFinancialYear, $tables['J'], $form2065, $isWritable, '<p class="util-empty mt-1">'.s("Aucune moins-value à long terme à suivre.").'</p>');

		return $h;

	}

	protected function getFrame(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $table, array $form2065, bool $isWritable, string $footer = ''): string {

		return new TaxReturnUi()->getForm(
			'<h3>'.$table['title'].'</h3>',
			$this->getTable($eStructure, $eFinancialYear, $table, $form2065, $isWritable, ($table['columns'] === []) ? 'tax-return-identification' : 'tax-return-amounts'),
			$footer
		);

	}

	/**
	 * Le cadre H : chaque associé du 2033-F avec ses parts, puis les trois montants que la société lui a versés.
	 */
	public function getPartners(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $form2065, \Collection $cAssociate, bool $isWritable): string {

		$h = '<div id="tax-return-partners">';

			$header = '<h3>'.s("Cadre H · Rémunérations nettes versées aux associés en {year}", ['year' => substr($eFinancialYear['endDate'], 0, 4)]).'</h3>';

			if($cAssociate->empty()) {
				$h .= new TaxReturnUi()->getForm($header.'<p class="util-empty">'.s("Aucun associé saisi au 2033-F.").'</p>');
			} else {

				$table = '<table class="vat-cerfa tax-return-amounts tax-return-partners">';

					$table .= '<thead>';
						$table .= '<tr>';
							$table .= '<th class="vat-cerfa-title">'.s("Associé").'</th>';
							$table .= '<th class="vat-cerfa-title text-center">'.s("Parts").'</th>';
							foreach(Form2065_2026Lib::PARTNER_CODES as $code) {
								$table .= '<th class="vat-cerfa-title text-center">'.$this->getPartnerLabel($code).'</th>';
							}
						$table .= '</tr>';
					$table .= '</thead>';

					$table .= '<tbody>';
						foreach($cAssociate as $eAssociate) {
							$table .= $this->getPartnerRow($eStructure, $eFinancialYear, $eAssociate, $form2065['partners'][$eAssociate['id']], $isWritable);
						}
					$table .= '</tbody>';

				$table .= '</table>';

				$h .= new TaxReturnUi()->getForm($header, $table);

			}

		$h .= '</div>';

		return $h;

	}

	protected function getPartnerRow(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Associate $eAssociate, array $partner, bool $isWritable): string {

		$h = '<tr>';

			$h .= '<td class="tax-return-partner">';
				$h .= '<b>'.encode($eAssociate->getName()).'</b>';
				$h .= '<div class="font-sm">'.AssociateUi::p('quality')->values[$eAssociate['quality']].'</div>';
				$h .= '<div class="font-sm">'.encode(new AssociateUi()->getAddress($eAssociate)).'</div>';
			$h .= '</td>';
			$h .= '<td class="vat-cerfa-input text-end">'.\util\TextUi::number($eAssociate['shares'], 0).'</td>';

			foreach(Form2065_2026Lib::PARTNER_CODES as $code) {
				$h .= '<td class="vat-cerfa-input text-end">'.$this->getPartnerCell($eStructure, $eFinancialYear, $eAssociate, $code, $partner[$code], $isWritable).'</td>';
			}

		$h .= '</tr>';

		return $h;

	}

	public function getPartnerCell(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Associate $eAssociate, string $code, array $case, bool $isWritable): string {

		$value = ($case['value'] === NULL) ? '' : \util\TextUi::number($case['value'], 0);

		if($isWritable === FALSE) {
			return $value;
		}

		$form = new \util\FormUi();

		return \main\QuickInlineUi::get(
			'tax-return-partner-'.$eAssociate['id'].'-'.$code,
			($value === '') ? \main\QuickInlineUi::action(s("Saisir")) : \main\QuickInlineUi::open($value),
			self::urlUpdatePartner($eStructure, $eFinancialYear),
			['associate' => $eAssociate['id'], 'code' => $code],
			$form->inputGroup(
				$form->number('value', $case['value'], ['min' => 0]).
				$form->unit('€'),
				['class' => 'tax-return-amount']
			)
		);

	}

	protected function getPartnerLabel(string $code): string {

		return match($code) {
			Form2065_2026Lib::PARTNER_SALARY => s("Traitements et indemnités (€)"),
			Form2065_2026Lib::PARTNER_FLAT => s("Indemnités forfaitaires de frais (€)"),
			Form2065_2026Lib::PARTNER_REFUND => s("Remboursements de frais (€)"),
		};

	}

	protected function getKind(string $code): string {
		return Form2065_2026Lib::CASES[$code][1];
	}

	/**
	 * Une case pré-calculée sans calcul, comme l'adresse électronique d'une structure qui n'en a pas renseigné, n'a
	 * rien à montrer ni à barrer : elle se présente comme une saisie vide.
	 */
	protected function getCell(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $case, bool $isWritable): array {

		if(
			$case['nature'] === ResultLib::PRECOMPUTED and
			$case['value'] === NULL
		) {
			$case['nature'] = ResultLib::ENTRY;
		}

		return parent::getCell($eStructure, $eFinancialYear, $code, $case, $isWritable);

	}

	/**
	 * Les bases du cadre C1 se détaillent à leur ligne de l'onglet de l'impôt sur les sociétés, le déficit est la
	 * case 372 du 2033-B.
	 */
	protected function getOriginLink(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code): ?string {

		return match($code) {
			Form2065_2026Lib::NORMAL_BASE => TaxReturnUi::getSheetLink($eStructure, $eFinancialYear, 'is', '#tax-return-case-'.CorporateTaxLib::NORMAL_BASE),
			Form2065_2026Lib::REDUCED_BASE => TaxReturnUi::getSheetLink($eStructure, $eFinancialYear, 'is', '#tax-return-case-'.CorporateTaxLib::REDUCED_BASE),
			Form2065_2026Lib::DEFICIT => TaxReturnUi::getSheetLink($eStructure, $eFinancialYear, 'b', '#tax-return-case-'.Form2033_2026Lib::LOSS),
			default => parent::getOriginLink($eStructure, $eFinancialYear, $code),
		};

	}

	/**
	 * La comptabilité tenue dans le produit se déclare avec le nom du logiciel (planche, second cadre F).
	 */
	public function getValue(string $code, int|string|null $value, string $empty = ''): string {

		if($code === Form2065_2026Lib::COMPUTERIZED) {
			return s("Oui, {siteName}");
		}

		return parent::getValue($code, $value, $empty);

	}

	protected function getNote(string $code, array $declaration): ?string {

		return match($code) {
			Form2065_2026Lib::NORMAL_BASE => ($declaration['cases'][$code]['value'] === NULL and $declaration['corporateTaxReasons'] !== []) ?
				$this->getCorporateTaxNote(first($declaration['corporateTaxReasons'])) :
				NULL,
			Form2065_2026Lib::SALARIES => s("Calculé depuis les comptes {account}. Le total des bases brutes fiscales de vos DSN fait foi. La case exclut les rémunérations des apprentis et des travailleurs handicapés. La comptabilité ne les sépare pas, retirez-les du montant.", ['account' => Form2065_2026Lib::SALARIES_ACCOUNT]),
			default => NULL,
		};

	}

	/**
	 * Pourquoi le résultat ne se répartit pas entre les deux taux, quand l'impôt ne se calcule pas (CorporateTaxLib).
	 */
	protected function getCorporateTaxNote(string $reason): string {

		return match($reason) {
			CorporateTaxLib::CALENDAR_YEAR => s("Ne se répartit pas entre les deux taux pour un exercice qui couvre une année civile sans bilan."),
			CorporateTaxLib::ASSOCIATES_MISSING => s("Se répartit entre les deux taux une fois les associés saisis au 2033-F."),
			CorporateTaxLib::SHARES_OVER => s("Se répartit entre les deux taux une fois corrigées les parts du 2033-F, qui dépassent 100 %."),
			CorporateTaxLib::SHARES_INCOMPLETE => s("Se répartit entre les deux taux une fois complétées les parts du 2033-F."),
		};

	}

	/**
	 * Les cadres de la 2065 et de la 2065 bis, par lettre, chacun avec son titre, ses colonnes et ses rangs. Le
	 * formulaire ne numérote pas ses cases : aucun rang ne porte de lettre.
	 */
	protected function getTables(bool $isPeriod = FALSE): array {

		$amount = [s("Montant (€)")];

		return [
			'A' => $this->frame('2065', 'A', s("Identification"), [], [
				$this->row(s("Dénomination"), [Form2065_2026Lib::NAME]),
				$this->row(s("Adresse du siège"), [Form2065_2026Lib::ADDRESS]),
				$this->row(s("Ancienne adresse en cas de changement"), [Form2065_2026Lib::OLD_ADDRESS]),
				$this->row(s("SIRET"), [Form2065_2026Lib::SIRET]),
				$this->row(s("Adresse électronique"), [Form2065_2026Lib::EMAIL]),
				$this->row(s("Exercice ouvert le"), [Form2065_2026Lib::START]),
				$this->row(s("Clos le"), [Form2065_2026Lib::END]),
				$this->row(s("Régime simplifié d'imposition"), [Form2065_2026Lib::SIMPLIFIED]),
			]),
			'B' => $this->frame('2065', 'B', s("Activité"), [], [
				$this->row(s("Activités exercées"), [Form2065_2026Lib::ACTIVITY]),
				$this->row(s("Changement d'activité au cours de l'exercice"), [Form2065_2026Lib::ACTIVITY_CHANGE]),
			]),
			'C1' => $this->frame('2065', 'C1', s("Résultat fiscal"), $amount, [
				$this->row(s("Bénéfice imposable au taux normal"), [Form2065_2026Lib::NORMAL_BASE]),
				$this->row(s("Bénéfice imposable au taux de 15 %"), [Form2065_2026Lib::REDUCED_BASE]),
				$this->row(s("Déficit"), [Form2065_2026Lib::DEFICIT]),
			]),
			'C2' => $this->frame('2065', 'C2', s("Plus-values"), $amount, [
				$this->row(s("Plus-values à long terme imposables à 0 %"), [Form2065_2026Lib::LONG_GAIN_ZERO]),
			]),
			'C3' => $this->frame('2065', 'C3', s("Abattements et exonérations"), $amount, [
				$this->row(s("Total des abattements et exonérations, repris de la ligne 342"), [Form2065_2026Lib::ALLOWANCES]),
			]),
			'C4' => $this->frame('2065', 'C4', s("Option outre-mer"), [], [
				$this->row(s("Option pour le crédit d'impôt au titre des investissements outre-mer"), [Form2065_2026Lib::OVERSEAS]),
			]),
			'E' => $this->frame('2065', 'E', s("Contribution sur les revenus locatifs"), $amount, [
				$this->row(s("Recettes nettes soumises à la contribution de 2,5 %"), [Form2065_2026Lib::RENTAL]),
			]),
			'F' => $this->frame('2065', 'F', s("Comptabilité informatisée"), [], [
				$this->row(s("Comptabilité tenue au moyen d'un système informatisé"), [Form2065_2026Lib::COMPUTERIZED]),
			]),
			'G' => $this->frame('2065 bis', 'G', s("Distributions de l'exercice"), $amount, [
				$this->row(s("Distributions payées par la société"), [Form2065_2026Lib::DISTRIBUTED]),
				$this->row(s("Distributions payées par un établissement"), [Form2065_2026Lib::DISTRIBUTED_BRANCH]),
				$this->row(s("Distributions dont la société ne désigne pas le bénéficiaire"), [Form2065_2026Lib::DISTRIBUTED_ANONYMOUS]),
				$this->row(s("Prêts et avances aux associés"), [Form2065_2026Lib::LOANS]),
				$this->row(s("Autres distributions"), [Form2065_2026Lib::DISTRIBUTED_OTHER]),
				$this->row(s("Total"), [Form2065_2026Lib::DISTRIBUTED_TOTAL], isTotal: TRUE),
				$this->row('<i>'.s("dont revenus éligibles à l'abattement de 40 %").'</i>', [Form2065_2026Lib::ELIGIBLE]),
				$this->row('<i>'.s("dont revenus non éligibles à l'abattement de 40 %").'</i>', [Form2065_2026Lib::NOT_ELIGIBLE]),
			]),
			'I' => $this->frame('2065 bis', 'I', s("Divers"), [], [
				$this->row(s("Nom et adresse du propriétaire du fonds, en cas de gérance libre"), [Form2065_2026Lib::OWNER]),
				$this->row(s("Adresses des autres établissements"), [Form2065_2026Lib::ESTABLISHMENTS]),
			]),
			'J' => $this->frame('2065 bis', 'J', s("Réservé aux entreprises au régime simplifié"), $amount, [
				$this->row(s("Montant brut des salaires"), [Form2065_2026Lib::SALARIES]),
				$this->row(s("Rétrocessions d'honoraires"), [Form2065_2026Lib::FEES]),
			]),
		];

	}

	/**
	 * Un cadre : sa feuille et sa lettre, que les contrôles citent, son titre, ses colonnes et ses rangs.
	 */
	protected function frame(string $form, string $letter, string $label, array $columns, array $rows): array {

		return [
			'title' => s("Cadre {letter} · {label}", ['letter' => $letter, 'label' => $label]),
			'frame' => s("{form}, cadre {letter}", ['form' => $form, 'letter' => $letter]),
			'columns' => $columns,
			'rows' => $rows,
		];

	}

}
?>
