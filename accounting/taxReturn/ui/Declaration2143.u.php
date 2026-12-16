<?php
namespace taxReturn;

/**
 * Le 2143-SD, pages 1 et 2, de la 2143 : le cadre A, le cadre B en deux colonnes puis ses lignes 7 à 10, la
 * comptabilité informatisée, le cadre C des associés d'une société, le cadre D des frais généraux d'une entreprise
 * individuelle et le cadre E. Les cases se saisissent comme celles de la page 1 de la 2139, dont la page reprend les
 * rangs et les cellules ; leur sorte se lit dans la table de la 2143 (Form2143_2026Lib::DECLARATION).
 *
 * Le formulaire n'a ni création ni cessation en cours d'année : les dates de l'exercice restent sur deux rangs.
 */
class Declaration2143Ui extends DeclarationUi {

	const PAIRS = [
		Form2143_2026Lib::DECLARATION_RESULT_LOSS => Form2143_2026Lib::DECLARATION_RESULT_PROFIT,
		Form2143_2026Lib::DECLARATION_TOTAL_LOSS => Form2143_2026Lib::DECLARATION_TOTAL_PROFIT,
		Form2143_2026Lib::DECLARATION_LOSS => Form2143_2026Lib::DECLARATION_PROFIT,
	];

	const TITLED = [
		Form2143_2026Lib::DECLARATION_LONG_GAIN,
		...Form2143_2026Lib::DECLARATION_CONTACTS,
	];

	/**
	 * Les cadres A et B et la comptabilité, en tête de l'onglet du 2143-SD.
	 */
	public function getPanel(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $declaration, bool $isWritable, bool $isPdf = FALSE): string {

		$tables = $this->getTables();

		$h = $this->getFrame($eStructure, $eFinancialYear, $tables['A'], $declaration, $isWritable);

		$h .= new TaxReturnUi()->getForm(
			'<h3>'.$tables['B']['title'].'</h3>',
			$this->getTable($eStructure, $eFinancialYear, $tables['B'], $declaration, $isWritable, 'tax-return-amounts').
			$this->getTable($eStructure, $eFinancialYear, $tables['B7'], $declaration, $isWritable, 'mt-2 tax-return-amounts')
		);

		$h .= $this->getFrame($eStructure, $eFinancialYear, $tables['accounting'], $declaration, $isWritable);

		return $h;

	}

	/**
	 * Le cadre E, pour toute structure : trois cases facultatives, qui ne se remplissent que pour qui est membre d'une
	 * société ou d'un groupement exerçant une activité agricole.
	 */
	public function getMember(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $declaration, bool $isWritable): string {
		return $this->getFrame($eStructure, $eFinancialYear, $this->getTables()['E'], $declaration, $isWritable);
	}

	/**
	 * Le cadre C d'une société : la fiche de chaque associé (Cadre C de AssociateUi), puis la répartition du cadre B
	 * entre eux (ShareUi).
	 */
	public function getAssociates(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cAssociate, array $shares, array $associates, bool $isWritable): string {

		return new AssociateUi()->getList($eStructure, $eFinancialYear, TaxReturnLib::FORM_2143, $cAssociate, $associates['accounts'], $associates['cThirdPartyProposed'], $associates['eFinancialYearCopied'], $isWritable).
			new ShareUi()->getShares($eStructure, $eFinancialYear, TaxReturnLib::FORM_2143, $cAssociate, $shares, $isWritable);

	}

	/**
	 * La 2153 : le capital entre les associés d'une société, sur la forme de la 2139-C.
	 */
	public function getCapital(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $capital, bool $isWritable): string {
		return new ShareUi()->getCapital($eStructure, $eFinancialYear, TaxReturnLib::FORM_2143, $capital, $isWritable);
	}

	/**
	 * La 2154 : les filiales et participations, ouverte à toute structure.
	 */
	public function getSubsidiaries(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cSubsidiary, bool $isWritable): string {
		return new SubsidiaryUi()->getList($eStructure, $eFinancialYear, $cSubsidiary, $isWritable);
	}

	protected function getFrame(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $table, array $declaration, bool $isWritable): string {

		return new TaxReturnUi()->getForm(
			'<h3>'.$table['title'].'</h3>',
			$this->getTable($eStructure, $eFinancialYear, $table, $declaration, $isWritable, ($table['columns'] === []) ? 'tax-return-identification' : 'tax-return-amounts')
		);

	}

	protected function getGeneralExpensesFrame(): array {

		$table = $this->getTables()['D'];

		return [$table['title'], $table];

	}

	protected function getKind(string $code): string {
		return Form2143_2026Lib::DECLARATION[$code][1];
	}

	/**
	 * Un texte pré-calculé sans calcul, comme l'adresse d'une structure qui n'en a pas renseigné, se présente comme
	 * une saisie vide (Form2065Ui). Un montant pré-calculé vide, comme h sous un bénéfice, reste vide.
	 */
	protected function getCell(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $case, bool $isWritable): array {

		if(
			$case['nature'] === ResultLib::PRECOMPUTED and
			$case['value'] === NULL and
			in_array($this->getKind($code), [DeclarationLib::TEXT, DeclarationLib::DATE], TRUE)
		) {
			$case['nature'] = ResultLib::ENTRY;
		}

		return parent::getCell($eStructure, $eFinancialYear, $code, $case, $isWritable);

	}

	/**
	 * Ce qu'ouvre une case recopiée de la 2151 : sa case, à l'onglet du résultat fiscal.
	 */
	protected function getOriginLink(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code): ?string {

		$case = match($code) {
			Form2143_2026Lib::DECLARATION_RESULT_PROFIT => Form2143_2026Lib::RESULT_PROFIT,
			Form2143_2026Lib::DECLARATION_RESULT_LOSS => Form2143_2026Lib::RESULT_LOSS,
			Form2143_2026Lib::DECLARATION_YOUNG_FARMER => Form2143_2026Lib::RESULT_YOUNG_FARMER,
			Form2143_2026Lib::DECLARATION_DEP => Form2143_2026Lib::RESULT_DEP,
			Form2143_2026Lib::DECLARATION_LONG_EXEMPT => 'A2',
			Form2143_2026Lib::DECLARATION_INDIVIDUAL_GAIN => 'XR',
			default => NULL,
		};

		if($case === NULL) {
			return NULL;
		}

		return TaxReturnUi::getSheetLink($eStructure, $eFinancialYear, 's', '#tax-return-case-2143-'.$case);

	}

	/**
	 * La comptabilité tenue dans le produit se déclare avec le nom du logiciel, comme à la 2065.
	 */
	public function getValue(string $code, int|string|null $value, string $empty = ''): string {

		if($code === Form2143_2026Lib::DECLARATION_COMPUTERIZED) {
			return s("Oui, {siteName}");
		}

		return parent::getValue($code, $value, $empty);

	}

	protected function getNote(string $code, array $declaration): ?string {

		return match($code) {
			Form2143_2026Lib::DECLARATION_YOUNG_FARMER => $declaration['isCompany'] ? s("Somme des abattements saisis sur les fiches des associés") : NULL,
			Form2143_2026Lib::DECLARATION_DEP => s("Comprise dans le résultat de la ligne 1, elle se retire dans la colonne 2"),
			Form2143_2026Lib::DECLARATION_LONG_GAIN => s("Plus-value nette à long terme de XM de la 2151, ou WT moins XL"),
			Form2143_2026Lib::DECLARATION_SHORT_EXEMPT => s("Part exonérée déduite en WZ de la 2151"),
			DeclarationLib::GIFTS, DeclarationLib::RECEPTIONS => $this->getGeneralExpensesNote($code, $declaration['generalExpenses'][$code], $declaration['generalExpensesThresholds'][$code]),
			default => NULL,
		};

	}

	/**
	 * Les tableaux du 2143-SD par cadre, chacun avec son titre, la feuille et le cadre que citent les contrôles, ses
	 * colonnes et ses rangs. La ligne 7 reporte les lignes XM à XR de la 2151 sans les déductions de la 2139, déjà
	 * imputées.
	 */
	protected function getTables(bool $isPeriod = FALSE): array {

		$amount = [s("Montant (€)")];

		return [
			'A' => $this->frame('A', s("Identification"), [], [
				$this->row(s("Dénomination"), [Form2143_2026Lib::DECLARATION_NAME]),
				$this->row(s("Adresse"), [Form2143_2026Lib::DECLARATION_ADDRESS]),
				$this->row(s("Ancienne adresse en cas de changement"), [Form2143_2026Lib::DECLARATION_OLD_ADDRESS]),
				$this->row(s("Adresse de l'exploitation principale, si elle est différente"), [Form2143_2026Lib::DECLARATION_SITE]),
				$this->row(s("Activité exercée"), [Form2143_2026Lib::DECLARATION_ACTIVITY]),
				$this->row(s("Numéro SIRET"), [Form2143_2026Lib::DECLARATION_SIRET]),
				$this->row(s("Exercice ouvert le"), [Form2143_2026Lib::DECLARATION_START]),
				$this->row(s("Clos le"), [Form2143_2026Lib::DECLARATION_END]),
			]),
			'B' => $this->frame('B', s("Récapitulation des éléments d'imposition"), [s("Col. 1"), s("Col. 2")], [
				$this->row(s("1 · Résultat fiscal, report de XB ou de XC de la 2151"), [Form2143_2026Lib::DECLARATION_RESULT_PROFIT, Form2143_2026Lib::DECLARATION_RESULT_LOSS]),
				$this->title(s("2 · Revenus de valeurs et de capitaux mobiliers compris dans le résultat")),
				$this->row('<i>'.s("Revenus exonérés, bruts").'</i>', [Form2143_2026Lib::DECLARATION_INCOME_GROSS, NULL], 'a'),
				$this->row('<i>'.s("Quote-part des frais et charges correspondants").'</i>', [Form2143_2026Lib::DECLARATION_INCOME_COSTS, NULL], 'b'),
				$this->row(s("Revenus nets exonérés (a − b)"), [NULL, Form2143_2026Lib::DECLARATION_INCOME_NET], 'c'),
				$this->row(s("Revenus imposés à l'impôt sur le revenu"), [NULL, Form2143_2026Lib::DECLARATION_INCOME_TAXED], 'd'),
				$this->title(s("3 · Abattements et autres déductions, report de XJ et de XP de la 2151")),
				$this->row(s("Abattement en faveur des jeunes agriculteurs"), [NULL, Form2143_2026Lib::DECLARATION_YOUNG_FARMER], 'e'),
				$this->row(s("Déduction pour épargne de précaution"), [NULL, Form2143_2026Lib::DECLARATION_DEP], 'l'),
				$this->row(s("4 · Totaux"), [Form2143_2026Lib::DECLARATION_TOTAL_PROFIT, Form2143_2026Lib::DECLARATION_TOTAL_LOSS], isTotal: TRUE),
				$this->row(s("5 · Bénéfice g ou déficit h (col. 1 − col. 2)"), [Form2143_2026Lib::DECLARATION_PROFIT, Form2143_2026Lib::DECLARATION_LOSS], isTotal: TRUE),
				$this->title(s("5 bis · Revenus exclus de l'assiette de l'acompte du prélèvement à la source (art. 204 du CGI)")),
				$this->row(s("Plus-value à court terme, subventions d'équipement, indemnités d'assurance compensant la perte d'un élément d'actif"), [Form2143_2026Lib::DECLARATION_SHORT_GAIN, NULL], 'm'),
				$this->row(s("Moins-value à court terme"), [Form2143_2026Lib::DECLARATION_SHORT_LOSS, NULL], 'n'),
				$this->title(s("6 · À détailler en vue du report sur la déclaration de revenus 2042")),
				$this->row(s("Déficit éventuellement déductible des autres revenus"), [NULL, Form2143_2026Lib::DECLARATION_DEFICIT], 'k'),
			]),
			'B7' => $this->frame('B', s("Récapitulation des éléments d'imposition"), $amount, [
				$this->title(s("7 · Plus-values nettes, report des lignes XM à XR de la 2151"), TRUE),
				$this->row(s("À long terme exonérées"), [Form2143_2026Lib::DECLARATION_LONG_EXEMPT]),
				$this->row('<i>'.s("dont art. 151 septies A").'</i>', [Form2143_2026Lib::DECLARATION_LONG_EXEMPT_151]),
				$this->row(s("À court terme exonérées"), [Form2143_2026Lib::DECLARATION_SHORT_EXEMPT]),
				$this->row('<i>'.s("dont art. 151 septies, 151 septies A et 238 quindecies").'</i>', [Form2143_2026Lib::DECLARATION_SHORT_EXEMPT_151]),
				$this->row(s("À long terme dont l'imposition est différée (art. 39 quindecies I-1)"), [Form2143_2026Lib::DECLARATION_LONG_DEFERRED]),
				$this->title(s("À long terme")),
				$this->row(s("Au taux de 12,80 %"), [Form2143_2026Lib::DECLARATION_LONG_GAIN]),
				$this->row(s("Taxées selon les règles prévues pour les particuliers"), [Form2143_2026Lib::DECLARATION_INDIVIDUAL_GAIN]),
				$this->row(s("Résultat net de cession de brevets et actifs incorporels assimilés, à 10 %"), [Form2143_2026Lib::DECLARATION_PATENTS], '7 bis'),
				$this->row(s("Exonération des plus-values à long terme imposées au taux de 12,80 %"), [Form2143_2026Lib::DECLARATION_OVERSEAS_GAIN], '8'),
				$this->row(s("Exonération du bénéfice"), [Form2143_2026Lib::DECLARATION_OVERSEAS_PROFIT], '8'),
				$this->row(s("Option pour le crédit d'impôt outre-mer dans le secteur productif (art. 244 quater W)"), [Form2143_2026Lib::DECLARATION_OVERSEAS_CREDIT], '9'),
				$this->row(s("Revenus imposables au taux marginal"), [Form2143_2026Lib::DECLARATION_MARGINAL_RATE], '10'),
			]),
			'accounting' => [
				'title' => s("Comptabilité informatisée"),
				'frame' => s("2143-SD, comptabilité informatisée"),
				'columns' => [],
				'rows' => [
					$this->row(s("Comptabilité informatisée"), [Form2143_2026Lib::DECLARATION_COMPUTERIZED]),
					$this->row(s("Logiciel utilisé"), [Form2143_2026Lib::DECLARATION_SOFTWARE]),
					$this->title(s("Prestataire")),
					...$this->getContactRows('2143-provider', '2143-providerAddress', '2143-providerPhone', '2143-providerEmail'),
					$this->title(s("Professionnel de l'expertise comptable")),
					...$this->getContactRows('2143-accountant', '2143-accountantAddress', '2143-accountantPhone', '2143-accountantEmail'),
					$this->title(s("Conseil")),
					...$this->getContactRows('2143-adviser', '2143-adviserAddress', '2143-adviserPhone', '2143-adviserEmail'),
					$this->row(s("Examen de conformité fiscale (ECF)"), [Form2143_2026Lib::DECLARATION_ECF]),
				],
			],
			'D' => $this->frame('D', s("Relevé de certains frais généraux"), $amount, [
				$this->row(s("Cadeaux de toute nature, sauf objets publicitaires de 73 € au plus par bénéficiaire"), [DeclarationLib::GIFTS]),
				$this->row(s("Frais de réception, y compris de restaurant et de spectacle"), [DeclarationLib::RECEPTIONS]),
			]),
			'E' => $this->frame('E', s("Membre d'une société ou d'un groupement agricole"), [], [
				$this->row(s("Dénomination"), [Form2143_2026Lib::DECLARATION_MEMBER_NAME]),
				$this->row(s("Forme"), [Form2143_2026Lib::DECLARATION_MEMBER_FORM]),
				$this->row(s("Adresse"), [Form2143_2026Lib::DECLARATION_MEMBER_ADDRESS]),
			]),
		];

	}

	protected function frame(string $letter, string $label, array $columns, array $rows): array {

		return [
			'title' => s("Cadre {letter} · {label}", ['letter' => $letter, 'label' => $label]),
			'frame' => s("2143-SD, cadre {letter}", ['letter' => $letter]),
			'columns' => $columns,
			'rows' => $rows,
		];

	}

}
?>
