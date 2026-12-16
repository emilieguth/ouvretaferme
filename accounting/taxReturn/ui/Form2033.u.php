<?php
namespace taxReturn;

/**
 * L'écran de la liasse 2033 d'une société à l'impôt sur les sociétés au réel simplifié : le bilan
 * simplifié (2033-A), le compte de résultat simplifié et le résultat fiscal (2033-B), les provisions, les
 * amortissements dérogatoires, les déficits reportables et les renseignements divers (2033-D, cadres I à III), les
 * effectifs et la valeur ajoutée (2033-E), sur le tableau `vat-cerfa` et le détail de case de la 2139.
 *
 * Les libellés et l'ordre des lignes sont ceux du Cerfa n° 15948*08, millésime 2026, pour qu'on
 * recopie ligne à ligne sans chercher : les charges constatées d'avance y précèdent les valeurs
 * mobilières, et les produits constatés d'avance suivent les autres dettes.
 */
class Form2033Ui extends TaxReturnUi {

	protected const FORM = Form2033_2026Lib::class;

	/**
	 * La liasse en onglets, la 2065 et la 2065 bis en tête.
	 *
	 * @param array $associates Ce que la liste des associés montre en plus d'eux (AssociateLib), vide pour une
	 * structure sans associés
	 */
	public function getTaxReturn(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturnData, array $associates, array $descriptions, bool $isWritable): string {

		$labels = $this->getSheetLabels($taxReturnData);
		$panels = $this->getPanels($eStructure, $eFinancialYear, $taxReturnData, $associates, $descriptions, $isWritable);

		return $this->getTabs($eFinancialYear, $labels, $panels);

	}

	/**
	 * La 2065 et la 2065 bis accompagnent les tableaux de tout exercice à l'impôt sur les sociétés, entrepreneur
	 * individuel compris (notice de la 2065). Le 2033-F et le 2033-G ne se servent que pour une société
	 * (TaxReturnLib::getData2033()). L'impôt sur les sociétés vient en dernier, hors de l'ordre du Cerfa qu'il ne
	 * suit pas.
	 */
	public function getSheetLabels(array $taxReturnData): array {

		$labels = [
			'p' => [s("Déclaration"), '2065'],
			'bis' => [s("Annexe"), '2065 bis'],
			'a' => [s("Bilan simplifié"), '2033-A'],
			'b' => [s("Compte de résultat"), '2033-B'],
			'c' => [s("Immobilisations"), '2033-C'],
			'd' => [s("Provisions et déficits"), '2033-D'],
			'e' => [s("Effectifs et valeur ajoutée"), '2033-E'],
		];

		if($taxReturnData['isCompany']) {
			$labels['f'] = [s("Composition du capital"), '2033-F'];
			$labels['g'] = [s("Filiales et participations"), '2033-G'];
		}

		$labels['is'] = [s("Impôt sur les sociétés"), s("Solde et acomptes")];

		return $labels;

	}

	/**
	 * Les feuillets s'impriment comme ils s'affichent, dans l'ordre du Cerfa.
	 *
	 * @param bool $isPdf Au PDF, l'onglet de l'impôt sur les sociétés ne s'imprime pas : il prépare les relevés 2571
	 * et 2572, qui ne font pas partie de la liasse
	 */
	public function getPanels(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturnData, array $associates, array $descriptions, bool $isWritable, bool $isPdf = FALSE): array {

		$taxReturn = $taxReturnData['taxReturn'];
		$toFill = $taxReturnData['toFill'];

		$panels = [];

		$uiForm2065 = new Form2065Ui();

		$panels['p'] = $uiForm2065->getDeclaration($eStructure, $eFinancialYear, $taxReturnData['form2065'], $isWritable);
		$panels['bis'] = $uiForm2065->getAnnex($eStructure, $eFinancialYear, $taxReturnData['form2065'], $taxReturnData['cAssociate'], $isWritable);

		$panels['a'] = '<div class="vat-cerfa-form">';
			$panels['a'] .= '<div class="stick-sm util-overflow">';
				$panels['a'] .= $this->getAssets($eStructure, $eFinancialYear, $taxReturn);
				$panels['a'] .= $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getLiabilitiesRows(), $toFill, $isWritable);
			$panels['a'] .= '</div>';
		$panels['a'] .= '</div>';
		$panels['a'] .= $this->getForm('<h3>'.s("Renvois").'</h3>', $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getNotesRows(), $toFill, $isWritable));

		$panels['b'] = $this->getForm('<h3>'.s("Section A · Résultat comptable").'</h3>', $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getResultRows(), $toFill, $isWritable));
		$panels['b'] .= $this->getForm('<h3 class="mt-2">'.s("Section B · Résultat fiscal").'</h3>', $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getFiscalRows(), $toFill, $isWritable));

		$panels['c'] = $this->getFixedAssets($eStructure, $eFinancialYear, $taxReturnData['fixedAssets2033']);

		$panels['d'] = $this->getProvisions($eStructure, $eFinancialYear, $taxReturnData['provisions'], $taxReturnData['excess'], $isWritable);
		$panels['d'] .= $this->getNotDeductible($eStructure, $eFinancialYear, $taxReturnData, $isWritable);
		$panels['d'] .= $this->getForm('<h3 class="mt-2">'.s("Cadre II · Déficits reportables").'</h3>', $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getDeficitRows(), $toFill, $isWritable).$this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getTransferRows(), $toFill, $isWritable, s("Nombre")));
		$panels['d'] .= $this->getForm('<h3 class="mt-2">'.s("Cadre III · Divers").'</h3>', $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getMiscRows(), $toFill, $isWritable));

		$panels['e'] = $this->getValueAdded($eStructure, $eFinancialYear, $taxReturn, $taxReturnData['valueAdded'], $toFill, $isWritable);

		if($taxReturnData['isCompany']) {
			$panels['f'] = new AssociateUi()->getList($eStructure, $eFinancialYear, TaxReturnLib::FORM_2065_2033, $taxReturnData['cAssociate'], $associates['accounts'], $associates['cThirdPartyProposed'], $associates['eFinancialYearCopied'], $isWritable);
			$panels['f'] .= new ShareUi()->getCapital2033($taxReturnData['capital']);
			$panels['g'] = new SubsidiaryUi()->getList($eStructure, $eFinancialYear, $taxReturnData['cSubsidiary'], $isWritable);
		}

		if($isPdf === FALSE) {
			$panels['is'] = $this->getCorporateTax($eStructure, $eFinancialYear, $taxReturnData, $isWritable);
		}

		return $panels;

	}

	/**
	 * L'onglet de l'impôt sur les sociétés, dont le taux réduit lit le capital de la case 120 du 2033-A.
	 */
	public function getCorporateTax(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturnData, bool $isWritable): string {
		return new CorporateTaxUi()->get($eStructure, $eFinancialYear, $taxReturnData['corporateTax'], $taxReturnData['toFill'], $taxReturnData['isCompany'], (int)$taxReturnData['taxReturn']['cases']['120'], $isWritable);
	}

	/**
	 * Le 2033-C : les immobilisations, les amortissements, puis les plus et moins-values.
	 */
	protected function getFixedAssets(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $fixedAssets): string {

		$uiFixedAsset = new FixedAsset2033Ui();

		$labels = $this->getFixedAssetLabels();

		$h = $this->getForm('<h3>'.s("Cadre I · Immobilisations").'</h3>', $uiFixedAsset->getFrame($eFinancialYear, $fixedAssets['assets'], $labels, Form2033_2026Lib::FIXED_ASSETS, Form2033_2026Lib::FIXED_ASSETS_TOTAL, [
			s("Valeur brute au début de l'exercice (€)"),
			s("Augmentations (€)"),
			s("Diminutions (€)"),
			s("Valeur brute à la fin de l'exercice (€)"),
		]));

		$h .= $this->getForm('<h3 class="mt-2">'.s("Cadre II · Amortissements").'</h3>', $uiFixedAsset->getFrame($eFinancialYear, $fixedAssets['amortizations'], $labels, Form2033_2026Lib::AMORTIZATIONS, Form2033_2026Lib::AMORTIZATIONS_TOTAL, [
			s("Amortissements au début de l'exercice (€)"),
			s("Dotations de l'exercice (€)"),
			s("Diminutions sur les éléments sortis et reprises (€)"),
			s("Amortissements à la fin de l'exercice (€)"),
		]));

		$h .= $uiFixedAsset->getDisposals($eStructure, $eFinancialYear, $fixedAssets['disposals']);

		return $h;

	}

	/**
	 * Le 2033-E : les effectifs, puis la valeur ajoutée quand le chiffre d'affaires dépasse le seuil du tableau
	 * (Form2033_2026Lib::VALUE_ADDED_THRESHOLD). En deçà, le tableau n'est pas dû, et les effectifs restent
	 * saisissables pour qui veut les déclarer.
	 */
	protected function getValueAdded(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturn, array $valueAdded, array $toFill, bool $isWritable): string {

		$h = '';

		if($valueAdded['isRequired'] === FALSE) {

			$h .= \main\DesignUi::getCallout('info', s("Le chiffre d'affaires de l'exercice ramené à douze mois, {turnover}, ne dépasse pas {threshold}. Le tableau 2033-E n'est donc pas dû.", [
				'turnover' => \util\TextUi::money($valueAdded['turnover'], precision: 0),
				'threshold' => \util\TextUi::money(Form2033_2026Lib::VALUE_ADDED_THRESHOLD, precision: 0),
			]));

		}

		$h .= $this->getForm('<h3>'.s("Déclaration des effectifs").'</h3>', $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getHeadcountRows(), $toFill, $isWritable, s("Nombre")));

		if($valueAdded['isRequired']) {

			$h .= $this->getForm('<h3 class="mt-2">'.s("Calcul de la valeur ajoutée").'</h3>', $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getValueAddedRows(), $toFill, $isWritable));

			$h .= \main\DesignUi::getCallout('info', s("{siteName} ne prépare pas le cadre de la cotisation sur la valeur ajoutée des entreprises, qu'une structure qui n'a que des opérations agricoles ne remplit pas."));

		}

		return $h;

	}

	/**
	 * Le cadre I du 2033-D : les provisions depuis les mouvements de leurs comptes, puis les amortissements dérogatoires
	 * de l'exercice par catégorie depuis le registre, chacun en néant quand il ne porte rien.
	 */
	protected function getProvisions(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $provisions, array $excess, bool $isWritable): string {

		$uiProvision = new ProvisionUi();

		$title = '<h3>'.s("Cadre I · Provisions").'</h3>';

		if($provisions['isEmpty']) {
			$h = $this->getForm($title.'<p class="util-empty">'.s("Néant, aucune provision dans l'exercice.").'</p>');
		} else {
			$h = $this->getForm($title, $uiProvision->getLines($eStructure, $eFinancialYear, $provisions, Form2033_2026Lib::PROVISION_CHAPTERS, $isWritable));
		}

		$title = '<h3 class="mt-2">'.s("Cadre I · Mouvements des amortissements dérogatoires").'</h3>';

		$h .= '<div id="tax-return-excess2033">';

			if($excess['isEmpty']) {
				$h .= $this->getForm($title.'<p class="util-empty">'.s("Néant, aucun amortissement dérogatoire dans l'exercice.").'</p>');
			} else {
				$h .= $this->getForm($title, $uiProvision->getExcess($eFinancialYear, $excess, $this->getCategoryLabels()));
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les catégories d'immobilisations du 2033-D, cadre I (Form2033_2026Lib::CATEGORIES).
	 */
	public function getCategoryLabels(): array {

		return [
			Form2033_2026Lib::FUND => s("Fonds commercial"),
			ProvisionLib::INTANGIBLE => s("Autres immobilisations incorporelles"),
			ProvisionLib::LAND => s("Terrains"),
			ProvisionLib::BUILDINGS => s("Constructions"),
			ProvisionLib::TECHNICAL => s("Installations techniques, matériel et outillage"),
			ProvisionLib::GENERAL => s("Installations générales, agencements et aménagements divers"),
			ProvisionLib::TRANSPORT => s("Matériel de transport"),
			ProvisionLib::OTHER_TANGIBLE => s("Autres immobilisations corporelles"),
		];

	}

	/**
	 * Le cadre C du 2033-D, sous l'identifiant que redessine chaque geste sur ses lignes.
	 */
	public function getNotDeductible(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturnData, bool $isWritable): string {

		$h = '<div id="tax-return-provisions2033">';
			$h .= new ProvisionUi()->getNotDeductible($eStructure, $eFinancialYear, Result2033Lib::PROVISIONS, $taxReturnData['lines'][Result2033Lib::PROVISIONS], $taxReturnData, s("Total, reporté ligne 322 du 2033-B"), $this->getCaseToday($eFinancialYear, '780'), $isWritable);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les rangs d'une case que renvoie un geste : une case à renseigner ou pré-calculée dans sa cellule de saisie, une
	 * case calculée depuis d'autres cases sans lien.
	 */
	public function getEntryRows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $taxReturnData, bool $isWritable): string {

		$kind = $this->getKind($code);

		if(array_key_exists($code, $taxReturnData['toFill'])) {
			return new ResultUi()->getToFillRows($eStructure, $eFinancialYear, $code, $this->getToFillLabel($code, $this->getLabels()[$code], $taxReturnData['toFill'][$code]), $taxReturnData['toFill'][$code], $isWritable, $kind === 'toFill');
		}

		return $this->getComputedRows($eFinancialYear, $code, $this->getLabels()[$code], $taxReturnData['taxReturn']['cases'][$code], $kind === 'computedTotal');

	}

	/**
	 * 374 laissée à renseigner dit pourquoi, comme GA au 2139-B (R75).
	 */
	protected function getToFillLabel(string $code, string $label, array $case): string {

		if(
			$code !== Form2033_2026Lib::COLLECTED_VAT or
			$case['value'] !== NULL
		) {
			return $label;
		}

		return $label.'<br><span class="util-annotation">'.new ResultUi()->getCollectedVatNote($case['collectedVat']).'</span>';

	}

	public function getSheet(string $code): string {

		if(in_array($code, array_column(array_merge($this->getHeadcountRows(), $this->getValueAddedRows()), 2), TRUE)) {
			return s("2033-E");
		}

		if($this->getFixedAssetCategory($code) !== NULL) {
			return s("2033-C");
		}

		if(
			$code === '780' or
			in_array($code, array_column(array_merge($this->getDeficitRows(), $this->getTransferRows(), $this->getMiscRows()), 2), TRUE)
		) {
			return s("2033-D");
		}

		if(in_array($code, array_column(array_merge($this->getResultRows(), $this->getFiscalRows()), 2), TRUE)) {
			return s("2033-B");
		}

		return s("2033-A");

	}

	public function getTitleByCode(string $code): string {

		return match($code) {
			'044', '048' => s("Total de l'actif immobilisé"),
			'096', '098' => s("Total de l'actif circulant"),
			'110', '112' => s("Total général de l'actif"),
			'142' => s("Total des capitaux propres"),
			'176' => s("Total des dettes"),
			'180' => s("Total général du passif"),
			'780' => s("Total des provisions et charges à payer non déductibles"),
			'352' => s("Bénéfice fiscal avant imputation des déficits antérieurs"),
			'354' => s("Déficit fiscal avant imputation des déficits antérieurs"),
			'370' => s("Bénéfice fiscal après imputation des déficits"),
			'372' => s("Déficit fiscal après imputation des déficits"),
			'106' => s("Chiffre d'affaires de référence"),
			'144' => s("Autres produits retenus pour la valeur ajoutée"),
			'152' => s("Charges retenues pour la valeur ajoutée"),
			default => $this->getLabels()[$code],
		};

	}

	/**
	 * Un renvoi se lit seul, son libellé dit déjà ce qu'il détaille.
	 */
	public function getCaseLabel(string $code): string {

		foreach($this->getNotesRows() as $row) {
			if($row[2] === $code) {
				return $row[1];
			}
		}

		$line = $this->getFixedAssetLine($code);

		if($line !== NULL) {

			return in_array($code, array_merge(Form2033_2026Lib::AMORTIZATIONS_TOTAL, ...array_values(Form2033_2026Lib::AMORTIZATIONS)), TRUE) ?
				s("Amortissements, {category}", ['category' => $line]) :
				s("Immobilisations, {category}", ['category' => $line]);

		}

		return parent::getCaseLabel($code);

	}

	/**
	 * Le libellé de la ligne des cadres I et II du 2033-C qui porte une case, `NULL` hors de ces cadres.
	 */
	public function getFixedAssetLine(string $code): ?string {

		$category = $this->getFixedAssetCategory($code);

		return ($category === NULL) ? NULL : ($this->getFixedAssetLabels() + ['total' => s("Total")])[$category];

	}

	/**
	 * Les catégories du 2033-C, celles du 2033-D et les immobilisations financières, que le cadre I compte seul.
	 */
	protected function getFixedAssetLabels(): array {
		return $this->getCategoryLabels() + [Form2033_2026Lib::FINANCIAL => s("Immobilisations financières")];
	}

	/**
	 * La catégorie d'une case des cadres I et II du 2033-C, `total` pour une case de leurs totaux.
	 */
	private function getFixedAssetCategory(string $code): ?string {

		foreach([Form2033_2026Lib::FIXED_ASSETS, Form2033_2026Lib::AMORTIZATIONS] as $frame) {
			foreach($frame as $category => $codes) {
				if(in_array($code, $codes, TRUE)) {
					return $category;
				}
			}
		}

		if(in_array($code, array_merge(Form2033_2026Lib::FIXED_ASSETS_TOTAL, Form2033_2026Lib::AMORTIZATIONS_TOTAL), TRUE)) {
			return 'total';
		}

		return NULL;

	}

	protected function getLabels(): array {

		$labels = parent::getLabels();

		foreach(array_merge($this->getNotesRows(), $this->getFiscalRows(), $this->getDeficitRows(), $this->getTransferRows(), $this->getMiscRows(), $this->getHeadcountRows(), $this->getValueAddedRows()) as $row) {
			if(in_array($row[0], ['chapter', 'section'], TRUE) === FALSE) {
				$labels[$row[2]] = $row[1];
			}
		}

		return $labels;

	}

	protected function getLabelledRows(): array {
		return array_merge(parent::getLabelledRows(), $this->getFiscalRows(), $this->getDeficitRows(), $this->getTransferRows(), $this->getMiscRows(), $this->getHeadcountRows(), $this->getValueAddedRows());
	}

	/**
	 * Le type du rang qui porte une case, NULL pour une case qu'aucun rang ne porte.
	 */
	protected function getKind(string $code): ?string {

		foreach(array_merge($this->getLabelledRows(), $this->getNotesRows()) as $row) {
			if(($row[2] ?? NULL) === $code) {
				return $row[0];
			}
		}

		return NULL;

	}

	/**
	 * Les lignes de l'actif : type, libellé et case du brut ; la case des amortissements se lit dans
	 * Form2033_2026Lib::DEPRECIATIONS.
	 */
	protected function getAssetsRows(): array {

		return [
			['chapter', s("Actif immobilisé")],
			['section', s("Immobilisations incorporelles")],
			['line', s("Fonds commercial"), '010'],
			['line', s("Autres"), '014'],
			['line', s("Immobilisations corporelles"), '028'],
			['line', s("Immobilisations financières"), '040'],
			['total', s("Total I"), '044'],
			['chapter', s("Actif circulant")],
			['section', s("Stocks")],
			['line', s("Matières premières, approvisionnements, en cours de production"), '050'],
			['line', s("Marchandises"), '060'],
			['line', s("Avances et acomptes versés sur commandes"), '064'],
			['section', s("Créances")],
			['line', s("Clients et comptes rattachés"), '068'],
			['line', s("Autres"), '072'],
			['line', s("Charges constatées d'avance"), '092'],
			['line', s("Valeurs mobilières de placement"), '080'],
			['line', s("Disponibilités"), '084'],
			['total', s("Total II"), '096'],
			['total', s("Total général (I + II)"), '110'],
		];

	}

	/**
	 * Aucune ligne du 2033-A ne dépend de la forme de la société, contrairement au capital versé de la 2139.
	 */
	protected function getLiabilitiesRows(bool $isCompany = TRUE): array {

		return [
			['chapter', s("Capitaux propres")],
			['line', s("Capital social ou individuel"), '120'],
			['line', s("Écarts de réévaluation"), '124'],
			['line', s("Réserve légale"), '126'],
			['line', s("Réserves réglementées"), '130'],
			['line', s("Autres réserves"), '132'],
			['toFill', s("dont réserve relative à l'achat d'œuvres originales d'artistes vivants"), '131'],
			['line', s("Report à nouveau"), '134'],
			['line', s("Résultat de l'exercice"), '136'],
			['line', s("Subventions d'investissement"), '137'],
			['line', s("Provisions réglementées"), '140'],
			['total', s("Total I"), '142'],
			['total', s("Provisions pour risques et charges (total II)"), '154'],
			['chapter', s("Dettes")],
			['line', s("Emprunts et dettes assimilées"), '156'],
			['line', s("Avances et acomptes reçus sur commandes en cours"), '164'],
			['line', s("Fournisseurs et comptes rattachés"), '166'],
			['line', s("Dettes fiscales et sociales"), '172'],
			['part', s("dont TVA"), '169'],
			['line', s("Comptes courants d'associés"), '173'],
			['line', s("Autres dettes"), '175'],
			['line', s("Produits constatés d'avance"), '174'],
			['total', s("Total III"), '176'],
			['total', s("Total général (I + II + III)"), '180'],
		];

	}

	/**
	 * Les renvois du bas du 2033-A, qui détaillent chacun une ligne du bilan.
	 */
	protected function getNotesRows(): array {

		return [
			['toFill', s("Immobilisations financières à moins d'un an"), '193'],
			['toFill', s("Créances à plus d'un an"), '197'],
			['part', s("Comptes courants d'associés débiteurs"), '199'],
			['toFill', s("Dettes à plus d'un an"), '195'],
			['computed', s("Coût de revient des immobilisations acquises ou créées au cours de l'exercice"), Form2033_2026Lib::ACQUIRED],
			['computed', s("Prix de vente hors TVA des immobilisations cédées au cours de l'exercice"), Form2033_2026Lib::DISPOSED],
		];

	}

	protected function getResultRows(): array {

		return [
			['chapter', s("Produits d'exploitation")],
			['line', s("Ventes de marchandises"), '210'],
			['toFill', s("dont export et livraisons intracommunautaires"), '209'],
			['section', s("Production vendue")],
			['line', s("Biens"), '214'],
			['toFill', s("dont export et livraisons intracommunautaires"), '215'],
			['line', s("Services"), '218'],
			['toFill', s("dont export et livraisons intracommunautaires"), '217'],
			['line', s("Production stockée"), '222'],
			['line', s("Production immobilisée"), '224'],
			['line', s("Subventions d'exploitation reçues"), '226'],
			['line', s("Autres produits"), '230'],
			['total', s("Total des produits d'exploitation hors TVA (I)"), '232'],
			['chapter', s("Charges d'exploitation")],
			['line', s("Achats de marchandises, y compris droits de douane"), '234'],
			['line', s("Variation de stocks (marchandises)"), '236'],
			['line', s("Achats de matières premières et autres approvisionnements, y compris droits de douane"), '238'],
			['line', s("Variation de stock (matières premières et approvisionnements)"), '240'],
			['line', s("Autres charges externes"), '242'],
			['line', s("Impôts, taxes et versements assimilés"), '244'],
			['toFill', s("dont CFE et CVAE"), '243'],
			['line', s("Rémunérations du personnel"), '250'],
			['line', s("Cotisations sociales"), '252'],
			['line', s("Dotations aux amortissements"), '254'],
			['toFill', s("dont amortissement du fonds de commerce (article 39, 1-2°, alinéa 3 du code général des impôts)"), '255'],
			['line', s("Dotations aux dépréciations"), '256'],
			['line', s("Autres charges"), '262'],
			['toFill', s("dont provisions fiscales pour implantations commerciales à l'étranger"), '259'],
			['part', s("dont cotisations versées aux organisations syndicales et professionnelles"), '260'],
			['total', s("Total des charges d'exploitation (II)"), '264'],
			['total', s("Résultat d'exploitation (I − II)"), '270'],
			['chapter', s("Produits et charges divers")],
			['line', s("Produits financiers (III)"), '280'],
			['line', s("Produits exceptionnels (IV)"), '290'],
			['line', s("Charges financières (V)"), '294'],
			['line', s("Charges exceptionnelles (VI)"), '300'],
			['toFill', s("dont amortissements des souscriptions dans des PME innovantes (article 217 octies)"), '347'],
			['toFill', s("dont amortissements exceptionnels de 25 % des constructions nouvelles (article 39 quinquies D)"), '348'],
			['line', s("Impôt sur les bénéfices (VII)"), '306'],
			['total', s("Bénéfices ou pertes"), '310'],
		];

	}

	/**
	 * La section B du 2033-B, du résultat comptable au résultat fiscal après imputation des déficits. Le résultat
	 * comptable se reporte en bénéfice ou en déficit, chacun dans sa colonne au Cerfa et sur sa ligne ici.
	 */
	protected function getFiscalRows(): array {

		return [
			['computed', s("Bénéfice comptable"), '312'],
			['computed', s("Déficit comptable"), '314'],
			['chapter', s("Réintégrations")],
			['entry', s("Rémunérations et avantages personnels non déductibles"), '316'],
			['entry', s("Amortissements excédentaires (article 39-4 du code général des impôts) et autres amortissements non déductibles"), '318'],
			['computed', s("Provisions non déductibles"), '322'],
			['entry', s("Impôts et taxes non déductibles"), '324'],
			['entry', s("Divers à réintégrer"), '330'],
			['toFill', s("dont intérêts excédentaires des comptes courants d'associés"), '247'],
			['toFill', s("dont écarts de valeurs liquidatives sur OPC"), '248'],
			['entry', s("Fraction des loyers à réintégrer dans le cadre d'un crédit-bail immobilier et de levée d'option"), '251'],
			['toFill', s("dont part de loyers dispensée de réintégration (article 239 sexies D)"), '249'],
			['chapter', s("Déductions")],
			['entry', s("Exonérations d'impôt sur les bénéfices et abattements"), '342'],
			['entry', s("Divers à déduire"), '350'],
			['toFill', s("dont créance due au titre du report en arrière du déficit"), '346'],
			['chapter', s("Résultat fiscal avant imputation des déficits antérieurs")],
			['computed', s("Bénéfice"), '352'],
			['computed', s("Déficit"), '354'],
			['chapter', s("Déficits")],
			['entry', s("Déficit de l'exercice reporté en arrière"), '356'],
			['computed', s("Déficits antérieurs reportables imputés sur le résultat"), '360'],
			['chapter', s("Résultat fiscal après imputation des déficits")],
			['computedTotal', s("Bénéfice"), '370'],
			['computedTotal', s("Déficit"), '372'],
		];

	}

	/**
	 * Les montants du cadre II du 2033-D.
	 */
	protected function getDeficitRows(): array {

		return [
			['entry', s("Déficits restant à reporter au titre de l'exercice précédent"), '982'],
			['entry', s("Déficits transférés automatiquement"), '982bis'],
			['computed', s("Déficits imputés"), '983'],
			['computed', s("Déficits reportables"), '984'],
			['computed', s("Déficits de l'exercice"), '860'],
			['computedTotal', s("Total des déficits restant à reporter"), '870'],
		];

	}

	/**
	 * Le nombre d'opérations de transfert du cadre II (982 ter), qui compte et ne chiffre pas : il se lit à part
	 * des montants, sous sa propre colonne.
	 */
	protected function getTransferRows(): array {

		return [
			['entry', s("Nombre d'opérations de transfert automatique sur l'exercice"), '982ter'],
		];

	}

	/**
	 * Le cadre III du 2033-D, sans ses cases vides à l'impôt sur les sociétés (Form2033_2026Lib::TO_FILL). Le cadre
	 * IV, propre aux travailleurs indépendants, n'en a aucune.
	 */
	protected function getMiscRows(): array {

		return [
			['entry', s("Montant de la TVA collectée"), '374'],
			['entry', s("Montant de la TVA déductible sur biens et services (sauf immobilisations)"), '378'],
			['entry', s("Montant des prélèvements personnels de l'exploitant"), '399'],
			['entry', s("Aides perçues ayant donné droit à la réduction d'impôt prévue au 4 de l'article 238 bis du code général des impôts pour l'entreprise donatrice"), '398'],
			['entry', s("Montant de l'investissement reçu qui a donné lieu à amortissement exceptionnel chez l'entreprise investisseur dans le cadre de l'article 217 octies du code général des impôts"), '397'],
		];

	}

	/**
	 * Les effectifs du 2033-E, qui comptent et ne chiffrent pas.
	 */
	protected function getHeadcountRows(): array {

		return [
			['entry', s("Effectif moyen du personnel"), '376'],
			['toFill', s("dont apprentis"), '657'],
			['toFill', s("dont handicapés"), '651'],
			['entry', s("Effectifs affectés à l'activité artisanale"), '861'],
		];

	}

	/**
	 * La valeur ajoutée du 2033-E, sans le cadre de la CVAE (ValueAddedLib).
	 */
	protected function getValueAddedRows(): array {

		return [
			['chapter', s("Chiffre d'affaires de référence CVAE")],
			['computed', s("Ventes de produits fabriqués, prestations de services et marchandises"), '108'],
			['computed', s("Redevances pour concessions, brevets, licences et assimilées"), '118'],
			['entry', s("Plus-values de cession d'immobilisations corporelles ou incorporelles si rattachées à une activité normale et courante"), '119'],
			['computedTotal', s("Total 1"), '106'],
			['chapter', s("Autres produits à retenir pour le calcul de la valeur ajoutée")],
			['computed', s("Autres produits de gestion courante, y compris les plus-values de cessions d'immobilisations corporelles ou incorporelles non rattachées à une activité normale et courante (hors quotes-parts de résultat sur opérations faites en commun)"), '115'],
			['entry', s("Production immobilisée à hauteur des seules charges déductibles ayant concouru à sa formation"), '143'],
			['computed', s("Subventions d'exploitation reçues et certains abandons de créances à caractère commercial"), '113'],
			['computed', s("Variation positive des stocks"), '111'],
			['entry', s("Rentrées sur créances amorties lorsqu'elles se rapportent au résultat d'exploitation"), '153'],
			['computedTotal', s("Total 2"), '144'],
			['chapter', s("Charges à retenir pour le calcul de la valeur ajoutée")],
			['computed', s("Achats"), '121'],
			['computed', s("Variation négative des stocks"), '145'],
			['computed', s("Services extérieurs, à l'exception des loyers et des redevances"), '125'],
			['entry', s("Loyers et redevances, à l'exception de ceux afférents à des immobilisations corporelles mises à disposition dans le cadre d'une convention de location-gérance ou de crédit-bail ou encore d'une convention de location de plus de 6 mois"), '310E'],
			['entry', s("Taxes déductibles de la valeur ajoutée"), '133'],
			['computed', s("Autres charges de gestion courante (hors quotes-parts de résultat sur opérations faites en commun)"), '148'],
			['entry', s("Charges déductibles de la valeur ajoutée afférente à la production immobilisée déclarée"), '128'],
			['entry', s("Fraction déductible de la valeur ajoutée des dotations aux amortissements afférentes à des immobilisations corporelles mises à disposition dans le cadre d'une convention de location-gérance ou de crédit-bail ou encore d'une convention de location de plus de 6 mois"), '135'],
			['computed', s("Moins-values de cession d'immobilisations corporelles ou incorporelles rattachées ou non à une activité normale et courante"), '150'],
			['computedTotal', s("Total 3"), '152'],
			['chapter', s("Valeur ajoutée produite")],
			['computedTotal', s("Valeur ajoutée (total 1 + total 2 − total 3)"), '137E'],
		];

	}

}
?>
