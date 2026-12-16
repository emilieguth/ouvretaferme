<?php
namespace taxReturn;

/**
 * L'écran de la 2143 d'un exploitant agricole au réel normal à l'impôt sur le revenu : la déclaration (2143-SD,
 * Declaration2143Ui), le bilan actif (2144), le
 * bilan passif (2145), le compte de résultat (2146) et sa suite (2146-bis), les immobilisations (2147), les
 * amortissements (2148), les provisions (2149), les créances et les dettes (2150), le résultat fiscal (2151), le
 * suivi des déficits et des provisions non déductibles (2151-bis), les plus et moins-values (2152), la composition du
 * capital d'une société (2153) et les filiales (2154), sur le tableau
 * `vat-cerfa` et le détail de case de la 2139.
 *
 * Les libellés et l'ordre des lignes sont ceux du Cerfa n° 15947*08, millésime 2026, coquilles comprises, pour
 * qu'on recopie ligne à ligne sans chercher. Les renvois du 2146-bis suivent l'ordre de leurs numéros, qui n'est
 * pas celui de leurs codes.
 */
class Form2143Ui extends TaxReturnUi {

	protected const FORM = Form2143_2026Lib::class;

	/**
	 * La 2153 ne se dépose que pour une société, comme la 2139-C.
	 */
	public function getSheetLabels(array $taxReturnData): array {

		$labels = [
			'd' => [s("Déclaration"), '2143-SD'],
			'a' => [s("Bilan actif"), '2144'],
			'l' => [s("Bilan passif"), '2145'],
			'b' => [s("Compte de résultat"), '2146'],
			'r' => [s("Compte de résultat (suite)"), '2146-bis'],
			'i' => [s("Immobilisations"), '2147'],
			'm' => [s("Amortissements"), '2148'],
			'p' => [s("Provisions"), '2149'],
			'e' => [s("Créances et dettes"), '2150'],
			's' => [s("Résultat fiscal"), '2151'],
			'u' => [s("Déficits et provisions"), '2151-bis'],
			't' => [s("Renseignements divers"), '2151-ter'],
			'v' => [s("Plus et moins-values"), '2152'],
		];

		if($taxReturnData['declaration']['isCompany']) {
			$labels['k'] = [s("Capital"), '2153'];
		}

		$labels['f'] = [s("Filiales"), '2154'];

		return $labels + self::getCreditLabels();

	}

	/**
	 * Les feuillets s'impriment comme ils s'affichent, dans l'ordre du Cerfa.
	 */
	public function getPanels(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturnData, array $associates, array $descriptions, bool $isWritable, bool $isPdf = FALSE): array {

		$taxReturn = $taxReturnData['taxReturn'];
		$toFill = $taxReturnData['toFill'];

		$declaration = $taxReturnData['declaration'];
		$uiDeclaration = new Declaration2143Ui();

		// Le cadre C ne concerne que les sociétés, le cadre D que les exploitants individuels
		$panel = $uiDeclaration->getPanel($eStructure, $eFinancialYear, $declaration, $isWritable, $isPdf);

		if($declaration['isCompany']) {
			$panel .= $uiDeclaration->getAssociates($eStructure, $eFinancialYear, $taxReturnData['cAssociate'], $taxReturnData['shares'], $associates, $isWritable);
		} else {
			$panel .= $uiDeclaration->getGeneralExpenses($eStructure, $eFinancialYear, $declaration, $isWritable);
		}

		$panel .= $uiDeclaration->getMember($eStructure, $eFinancialYear, $declaration, $isWritable);

		$panels = [
			'd' => $panel,
			'a' => $this->getForm('', $this->getAssets($eStructure, $eFinancialYear, $taxReturn)).
				$this->getForm('<h3 class="mt-2">'.s("Renvois").'</h3>', $this->getDebtsNotes2144($eFinancialYear, $taxReturnData['debts'])),
			'l' => $this->getForm('', $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getLiabilitiesRows(), $toFill, $isWritable)).
				$this->getForm('<h3 class="mt-2">'.s("Renvois").'</h3>', $this->getDebtsNotes2145($eFinancialYear, $taxReturnData['debts'])),
			'b' => $this->getForm('', $this->getResult($eStructure, $eFinancialYear, $taxReturn, $taxReturnData['sales'], $toFill, $isWritable)),
			'r' => $this->getForm('', $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getResultFollowingRows(), $toFill, $isWritable)).
				$this->getForm('<h3 class="mt-2">'.s("Renvois").'</h3>', $this->getSimple($eStructure, $eFinancialYear, $taxReturn, $this->getNotesRows(), $toFill, $isWritable)).
				$this->getExceptional($taxReturnData['exceptional'], $descriptions).
				$this->getPrevious($eStructure, $eFinancialYear, $toFill, $isWritable),
			'i' => $this->getFixedAssets($eStructure, $eFinancialYear, $taxReturnData['assets'], $toFill, $isWritable),
			'm' => $this->getAmortizations($eFinancialYear, $taxReturnData['amortizations'], $taxReturnData['excess'], $taxReturnData['loanCosts']),
			'p' => $this->getProvisions($eStructure, $eFinancialYear, $taxReturnData['provisions'], $toFill, $isWritable),
			'e' => $this->getDebts($eStructure, $eFinancialYear, $taxReturnData['debts'], $toFill, $isWritable),
			's' => $this->getFiscalResult($eStructure, $eFinancialYear, $taxReturnData['result'], $isWritable),
			'u' => $this->getFiscalResultFollowing($eStructure, $eFinancialYear, $taxReturnData['result'], $isWritable),
			't' => $this->getForm('', $this->getDetails($eStructure, $eFinancialYear, $taxReturnData['details'], $isWritable)),
			'v' => $this->getDisposals($eStructure, $eFinancialYear, $taxReturnData['disposals']),
		];

		if($declaration['isCompany']) {
			$panels['k'] = $uiDeclaration->getCapital($eStructure, $eFinancialYear, $taxReturnData['capital'], $isWritable);
		}

		$panels['f'] = $uiDeclaration->getSubsidiaries($eStructure, $eFinancialYear, $taxReturnData['cSubsidiary'], $isWritable);

		return $panels + self::getCreditPanels($eStructure, $eFinancialYear, $taxReturnData['credit'], $isWritable, $isPdf);

	}

	/**
	 * Les rangs d'une case saisie du 2146 ou du 2146-bis, des « dont » qu'aucun total ne reprend et des détails écrits :
	 * une saisie ne change que sa propre case. Les saisies des ventes et du 2147 changent leur cadre, qui se redessine
	 * en entier.
	 */
	public function getEntryRows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $taxReturnData, bool $isWritable): string {

		if(in_array($code, Form2143_2026Lib::TEXTS, TRUE)) {
			return $this->getTextRows($eStructure, $eFinancialYear, $code, $taxReturnData['toFill'][$code], $isWritable);
		}

		if(in_array($code, Form2143_2026Lib::DEBTS_ASSOCIATES, TRUE)) {
			return new ResultUi()->getToFillRows($eStructure, $eFinancialYear, $code, $this->getLabels()[$code], $taxReturnData['toFill'][$code], $isWritable, FALSE);
		}

		return new ResultUi()->getToFillRows($eStructure, $eFinancialYear, $code, $this->getLabels()[$code], $taxReturnData['toFill'][$code], $isWritable, TRUE, $this->getEmptyColumns($code));

	}

	/**
	 * Les colonnes France et Exportation qu'une ligne du 2146 laisse vides devant son total (getResult()), aucune au
	 * 2146-bis.
	 */
	protected function getEmptyColumns(string $code): int {
		return in_array($code, array_column($this->getResultRows(), 2), TRUE) ? 2 : 0;
	}

	public function getSheet(string $code): string {

		if(array_key_exists($code, Form2143_2026Lib::DECLARATION)) {
			return s("2143-SD");
		}

		if(in_array($code, $this->getDetailsCodes(), TRUE)) {
			return s("2151-ter");
		}

		if(in_array($code, $this->getFiscalFollowingCodes(), TRUE)) {
			return s("2151-bis");
		}

		if(in_array($code, $this->getFiscalCodes(), TRUE)) {
			return s("2151");
		}

		if(in_array($code, $this->getFixedAssetCodes(), TRUE)) {
			return s("2147");
		}

		if(in_array($code, $this->getAmortizationCodes(), TRUE)) {
			return s("2148");
		}

		if(in_array($code, $this->getProvisionCodes(), TRUE)) {
			return s("2149");
		}

		if(in_array($code, $this->getDebtCodes(), TRUE)) {
			return s("2150");
		}

		if(in_array($code, [Form2143_2026Lib::DEBTS_SHORT, Form2143_2026Lib::DEBTS_LONG], TRUE)) {
			return s("2145");
		}

		if(
			$code === TaxReturnLib::UNVENTILATED_SALES or
			in_array($code, $this->getSalesCodes(), TRUE)
		) {
			return s("2146");
		}

		if(in_array($code, [TaxReturnLib::ANCILLARY_RESULT, Form2143_2026Lib::RESULT_ACCOUNTS], TRUE)) {
			return s("2145");
		}

		if(
			in_array($code, Form2143_2026Lib::TEXTS, TRUE) or
			in_array($code, array_column(array_merge($this->getResultFollowingRows(), $this->getNotesRows()), 2), TRUE)
		) {
			return s("2146-bis");
		}

		if(in_array($code, array_column($this->getResultRows(), 2), TRUE)) {
			return s("2146");
		}

		if(in_array($code, array_column($this->getLiabilitiesRows(), 2), TRUE)) {
			return s("2145");
		}

		return s("2144");

	}

	public function getTitleByCode(string $code): string {

		return match($code) {
			'BJ', 'BK' => s("Total de l'actif immobilisé"),
			'CL', 'CM' => s("Total de l'actif circulant"),
			'CP', 'IA' => s("Total général de l'actif"),
			'DL' => s("Total des capitaux propres"),
			'DO' => s("Total des provisions pour risques et charges"),
			'DZ' => s("Total des dettes"),
			'EB' => s("Total général du passif"),
			TaxReturnLib::UNVENTILATED_SALES => s("Ventes et rabais restés aux comptes 701 et 709"),
			TaxReturnLib::ANCILLARY_RESULT => s("Résultat de l'activité annexe déclarée à part"),
			Form2143_2026Lib::RESULT_ACCOUNTS => s("Résultat d'un exercice précédent en attente d'affectation"),
			default => $this->getLabels()[$code],
		};

	}

	/**
	 * La ligne d'une case, sans sa colonne. Un renvoi se lit avec la ligne dont il n'est qu'une partie
	 * (Form2143_2026Lib::PART_LINES), que le 2146-bis ne place pas au-dessus de lui.
	 */
	public function getLineLabel(string $code): string {

		if(array_key_exists($code, Form2143_2026Lib::DECLARATION)) {
			return new Declaration2143Ui()->getCaseLabel($code);
		}

		if(array_key_exists($code, Form2143_2026Lib::PART_LINES)) {
			return s("{parent}, {label}", ['parent' => $this->getLabels()[Form2143_2026Lib::PART_LINES[$code]], 'label' => $this->getLabels()[$code]]);
		}

		return parent::getLineLabel($code);

	}

	/**
	 * La colonne de chaque case qui en a une, nommée par l'en-tête de son tableau : l'actif, les ventes du 2146, le
	 * 2147, les cadres A et B du 2148, le 2149 et les deux cadres de la 2150. Une saisie prend la colonne de la case
	 * qu'elle remplit, et un virement de poste à poste du 2147, qui n'a pas de code, celle de sa cellule.
	 */
	protected function getColumnLabels(): array {

		$columns = parent::getColumnLabels();

		// « France » est un nom propre, que l'en-tête ne met pas en minuscule
		[$franceColumn, $exportColumn, $totalColumn] = $this->getSalesColumns();

		foreach(array_merge(Form2143_2026Lib::SALES, [Form2143_2026Lib::SALES_TOTAL[0] => array_slice(Form2143_2026Lib::SALES_TOTAL, 1)]) as $total => [$france, $export]) {
			$columns[$france] = $franceColumn;
			$columns[$export] = mb_lcfirst($exportColumn);
			$columns[$total] = mb_lcfirst($totalColumn);
		}

		// Le 2147 : les trois colonnes du cadre A, puis les trois du cadre B qui ont un code
		$fixedAssets = $this->getColumnNames(array_merge($this->getFixedAssetsIncreasesColumns(), $this->getFixedAssetsDecreasesColumns()));
		[$transfer] = array_splice($fixedAssets, 3, 1);

		foreach($this->getFixedAssetsRows() as $row) {
			if($row[0] !== 'section') {
				$columns += array_combine($row[2], $fixedAssets);
			}
		}

		$columns += array_fill_keys(Form2143_2026Lib::FIXED_ASSETS_REVALUATIONS, $fixedAssets[1]);
		$columns += array_fill_keys(Form2143_2026Lib::FIXED_ASSETS_TRANSFERS, $transfer);

		$amortizations = $this->getColumnNames($this->getAmortizationsColumns());

		foreach($this->getAmortizationsRows() as $row) {
			if($row[0] !== 'section') {
				$columns += array_combine($row[2], $amortizations);
			}
		}

		$excess = $this->getColumnNames($this->getExcessColumns());

		foreach($this->getExcessRows() as $row) {
			if($row[0] !== 'section') {
				$columns += array_filter(array_combine(array_map(fn(?string $code) => (string)$code, $row[2]), $excess), fn(string $code) => $code !== '', ARRAY_FILTER_USE_KEY);
			}
		}

		$provisions = $this->getColumnNames($this->getProvisionsColumns());

		foreach($this->getProvisionsRows() as $row) {
			if($row[0] !== 'section') {
				$columns += array_combine(($row[0] === 'line') ? Form2143_2026Lib::PROVISIONS[$row[2]] : $row[2], $provisions);
			}
		}

		foreach(array_chunk(Form2143_2026Lib::PROVISIONS_ENTRIES, 3) as $entries) {
			$columns += array_combine($entries, array_slice($provisions, 0, 3));
		}

		[$receivablesGross, $receivablesShort, $receivablesLong] = $this->getColumnNames($this->getReceivablesColumns());

		$columns += array_fill_keys(Form2143_2026Lib::RECEIVABLES, $receivablesGross);
		$columns += array_fill_keys(Form2143_2026Lib::RECEIVABLES_ENTRIES, $receivablesLong);

		foreach(Form2143_2026Lib::RECEIVABLES_FIXED as [$short, $long]) {
			$columns[$short] = $receivablesShort;
			$columns[$long] = $receivablesLong;
		}

		$columns += array_combine(Form2143_2026Lib::RECEIVABLES_TOTAL, [$receivablesGross, $receivablesShort, $receivablesLong]);

		[$debtsGross, $debtsShort, $debtsMedium, $debtsLong] = $this->getColumnNames($this->getDebtsColumns());

		$columns += array_fill_keys(Form2143_2026Lib::DEBTS, $debtsGross);

		foreach(array_chunk(Form2143_2026Lib::DEBTS_ENTRIES, 2) as [$medium, $long]) {
			$columns[$medium] = $debtsMedium;
			$columns[$long] = $debtsLong;
		}

		$columns += array_combine(Form2143_2026Lib::DEBTS_TOTAL, [$debtsGross, $debtsShort]);

		return $columns;

	}

	/**
	 * Le nom de chaque colonne d'un en-tête (getFrameHeader()), tel qu'il se lit après le libellé d'une ligne : une
	 * colonne d'un groupe sous le nom de son groupe.
	 *
	 * @param list<string|array{string, list<string>}> $columns
	 * @return list<string>
	 */
	protected function getColumnNames(array $columns): array {

		$names = [];

		foreach($columns as $column) {
			if(is_array($column)) {
				foreach($column[1] as $label) {
					$names[] = s("{group} ({column})", ['group' => mb_lcfirst($column[0]), 'column' => mb_lcfirst($label)]);
				}
			} else {
				$names[] = mb_lcfirst($column);
			}
		}

		return $names;

	}

	protected function getLabelledRows(): array {
		return array_merge(parent::getLabelledRows(), $this->getResultFollowingRows());
	}

	/**
	 * Les libellés du 2146, ventes comprises, du 2146-bis, puis ceux du 2147 et du 2148, chaque case d'une ligne sous
	 * le libellé de sa ligne.
	 */
	protected function getLabels(): array {

		$labels = parent::getLabels();

		foreach(array_merge($this->getSalesRows(), $this->getResultFollowingRows(), $this->getNotesRows()) as $row) {
			$labels[$row[2]] = $row[1];
		}

		foreach(Form2143_2026Lib::SALES as $total => $codes) {
			$labels += array_fill_keys($codes, $labels[$total]);
		}

		$labels += array_fill_keys(array_slice(Form2143_2026Lib::SALES_TOTAL, 1), $labels[Form2143_2026Lib::SALES_TOTAL[0]]);

		$labels[Form2143_2026Lib::PREVIOUS_PRODUCTS] = s("Produits antérieurs");
		$labels[Form2143_2026Lib::PREVIOUS_CHARGES] = s("Charges antérieures");

		$lines = [];

		foreach($this->getFixedAssetsRows() as $row) {
			if($row[0] !== 'section') {
				$labels += array_fill_keys($row[2], $row[1]);
			}
			if($row[0] === 'line') {
				$lines[$row[3]] = $row[1];
			}
		}

		// Les saisies du 2147 suivent l'ordre de ses lignes
		foreach(array_keys(Form2143_2026Lib::FIXED_ASSETS) as $position => $gross) {
			$labels[Form2143_2026Lib::FIXED_ASSETS_REVALUATIONS[$position]] = $lines[$gross];
			$labels[Form2143_2026Lib::FIXED_ASSETS_TRANSFERS[$position]] = $lines[$gross];
		}

		foreach(array_merge($this->getAmortizationsRows(), $this->getExcessRows()) as $row) {
			if($row[0] !== 'section') {
				$labels += array_fill_keys(array_filter($row[2]), $row[1]);
			}
		}

		$labels += $this->getExcessUnventilatedLabels() + $this->getLoanCostsLabels();

		foreach($this->getProvisionsRows() as $row) {
			if($row[0] === 'line') {
				$labels += array_fill_keys(Form2143_2026Lib::PROVISIONS[$row[2]], $row[1]);
			} else if($row[0] !== 'section') {
				$labels += array_fill_keys($row[2], $row[1]);
			}
		}

		// Les saisies du 2149 suivent l'ordre de ses lignes saisies, trois par ligne
		foreach(array_chunk(Form2143_2026Lib::PROVISIONS_ENTRIES, 3) as $position => $entries) {
			$line = array_keys(Form2143_2026Lib::PROVISIONS_ENTERED)[$position];
			$labels += array_fill_keys($entries, $labels[Form2143_2026Lib::PROVISIONS[$line][0]]);
		}

		$labels += $this->getProvisionMovementsLabels();

		// Chaque case et chaque saisie d'une ligne de la 2150 sous le libellé de sa ligne : la colonne 3 des deux cadres,
		// la colonne 4 du seul cadre B
		$receivablesEntries = array_combine(Form2143_2026Lib::RECEIVABLES, Form2143_2026Lib::RECEIVABLES_ENTRIES);
		$debtsEntries = array_combine(Form2143_2026Lib::DEBTS, array_chunk(Form2143_2026Lib::DEBTS_ENTRIES, 2));

		foreach($this->getReceivablesRows() as $row) {
			if($row[0] === 'line') {
				$labels[$row[2]] = $row[1];
				$labels[$receivablesEntries[$row[2]]] = $row[1];
			}
		}

		foreach(Form2143_2026Lib::RECEIVABLES_FIXED as $line => $codes) {
			$labels += array_fill_keys($codes, $labels[$line]);
		}

		foreach($this->getDebtsRows() as $row) {
			if($row[0] === 'line') {
				$labels[$row[2]] = $row[1];
				$labels += array_fill_keys($debtsEntries[$row[2]], $row[1]);
			}
		}

		$labels += array_fill_keys(Form2143_2026Lib::RECEIVABLES_TOTAL, s("Totaux des créances"));
		$labels += array_fill_keys(Form2143_2026Lib::DEBTS_TOTAL, s("Totaux des dettes"));

		foreach(array_merge($this->getReceivablesNotesRows(), $this->getDebtsNotesRows()) as [, $label, $code]) {
			$labels[$code] = $label;
		}

		$labels += $this->getDebtsNotesLabels2144() + $this->getDebtsNotesLabels2145();

		// Les cases de la 2151 et de la 2151-bis sous le code du formulaire, comme leurs saisies, et chaque case du cadre
		// II sous le libellé de sa ligne ou, faute de libellé au Cerfa, sous celui de sa famille
		foreach(array_merge($this->getFiscalResultRows(), $this->getFiscalDeficitsRows()) as $row) {
			if($row[0] !== 'chapter' and $row[0] !== 'section') {
				$labels['2143-'.$row[2]] = $row[1];
			}
		}

		foreach($this->getFiscalDeductionsLabels() as $deduction => $label) {
			$labels += array_fill_keys(['2143-'.$deduction, '2143-'.Form2143_2026Lib::RESULT_DEDUCTIONS[$deduction]], $label);
		}

		$family = NULL;

		foreach($this->getFiscalProvisionsRows() as $row) {
			if($row[0] === 'section') {
				$family = $row[1];
			} else {
				$labels += array_fill_keys(['2143-'.$row[2], '2143-'.Form2143_2026Lib::RESULT_PROVISIONS[$row[2]]], ($row[1] === '') ? $family : $row[1]);
			}
		}

		$labels['2143-'.Form2143_2026Lib::RESULT_PROVISIONS_DOTATIONS] = s("Total des dotations du cadre II");
		$labels['2143-'.Form2143_2026Lib::RESULT_PROVISIONS_RECOVERIES] = s("Total des reprises du cadre II");

		foreach($this->getDetailsRows() as $row) {
			if($row[0] !== 'chapter' and $row[0] !== 'section') {
				$labels['2143-'.$row[2]] = $row[1];
			}
		}

		return $labels;

	}

	/**
	 * Les lignes de l'actif : type, libellé et case du brut ; la case des amortissements se lit dans
	 * Form2143_2026Lib::DEPRECIATIONS, sauf pour une ligne `single`, qui n'en a pas.
	 */
	protected function getAssetsRows(): array {

		return [
			['single', s("Capital souscrit non appelé"), 'AA'],
			['chapter', s("Actif immobilisé")],
			['section', s("Immobilisations incorporelles")],
			['line', s("Frais d'établissement"), 'AB'],
			['line', s("Autres immobilisations incorporelles"), 'AD'],
			['line', s("Avances et acomptes"), 'AF'],
			['section', s("Immobilisations corporelles")],
			['line', s("Terrains"), 'AH'],
			['line', s("Aménagements fonciers"), 'AJ'],
			['line', s("Améliorations du fonds"), 'AL'],
			['line', s("Constructions"), 'AN'],
			['line', s("Installations techniques, matériel et outillage"), 'AP'],
			['line', s("Autres immobilisations corporelles"), 'AR'],
			['line', s("Animaux reproducteurs"), 'AT'],
			['line', s("Animaux de service"), 'AV'],
			['line', s("Plantations pérennes et autres végétaux immobilisés"), 'AX'],
			['line', s("Immobilisations corporelles en cours"), 'AZ'],
			['line', s("Avances et acomptes"), 'BB'],
			['section', s("Immobilisations financières")],
			['line', s("Participations et créances rattachées"), 'BD'],
			['line', s("Prêts"), 'BF'],
			['line', s("Autres immobilisations financières"), 'BH'],
			['total', s("Total (I)"), 'BJ'],
			['chapter', s("Actif circulant")],
			['section', s("Stocks")],
			['line', s("Approvisionnements et marchandises"), 'BL'],
			['line', s("Animaux et végétaux en terre (cycle long)"), 'BN'],
			['line', s("En-cours de production de biens et services (cycle long)"), 'BP'],
			['line', s("Animaux et végétaux en terre (cycle court)"), 'BR'],
			['line', s("En-cours de production de biens et services (cycle court)"), 'BT'],
			['line', s("Produits intermédiaires, finis et résiduels"), 'BV'],
			['line', s("Avances et acomptes versés sur commande"), 'BX'],
			['section', s("Créances")],
			['line', s("Clients et comptes rattachés"), 'BZ'],
			['line', s("Autres clients et comptes rattachés (conventions de compte courant)"), 'CB'],
			['line', s("Autres créances"), 'CD'],
			['section', s("Divers")],
			['line', s("Valeurs mobilières de placement"), 'CF'],
			['line', s("Disponibilités"), 'CH'],
			['section', s("Comptes de régulation")],
			['line', s("Charges constatées d'avance"), 'CJ'],
			['total', s("Total (II)"), 'CL'],
			['single', s("Frais d'émission d'emprunt à étaler (III)"), 'IE'],
			['single', s("Écarts de conversion actif (IV)"), 'CO'],
			['total', s("Total général (V)"), 'CP'],
		];

	}

	/**
	 * Le capital dont versé, que le Cerfa demande sur la ligne DA, n'a pas encore sa case.
	 */
	protected function getLiabilitiesRows(bool $isCompany = TRUE): array {

		return [
			['chapter', s("Capitaux propres")],
			['line', s("Capital social ou individuel"), 'DA'],
			['line', s("Primes d'émission, de fusion, d'apport"), 'DB'],
			['line', s("Écarts de réévaluation"), 'DC'],
			['line', s("Réserves statutaires ou contractuelles"), 'DE'],
			['line', s("Réserves réglementées"), 'DF'],
			['line', s("Autres réserves"), 'DG'],
			['line', s("Report à nouveau"), 'DH'],
			['line', s("Résultat de l'exercice (bénéfice ou perte)"), 'DI'],
			['line', s("Subventions d'investissement"), 'DJ'],
			['line', s("Provisions réglementées"), 'DK'],
			['total', s("Total (I)"), 'DL'],
			['chapter', s("Provisions pour risques et charges")],
			['line', s("Provisions pour risques"), 'DM'],
			['line', s("Provisions pour charges"), 'DN'],
			['total', s("Total (II)"), 'DO'],
			['chapter', s("Dettes")],
			['section', s("Dettes financières")],
			['line', s("Emprunts et dettes auprès des établissements de crédit"), 'DP'],
			['line', s("Emprunts fonciers"), 'EE'],
			['line', s("Concours bancaires courants et découverts bancaires"), 'DQ'],
			['line', s("Autres dettes financières"), 'DR'],
			['line', s("Avances et acomptes reçus sur commande en cours"), 'DS'],
			['section', s("Autres dettes")],
			['line', s("Dettes fournisseurs et comptes rattachés"), 'DT'],
			['line', s("Dettes autres fournisseurs et comptes rattachés (conventions de compte-courant)"), 'DU'],
			['line', s("Dettes fiscales et sociales"), 'DV'],
			['line', s("Dettes sur immobilisations et comptes rattachés"), 'DW'],
			['line', s("Autres dettes"), 'DX'],
			['section', s("Comptes de régulation")],
			['line', s("Produits constatés d'avance"), 'DY'],
			['total', s("Total (III)"), 'DZ'],
			['line', s("Écarts de conversion passif (IV)"), 'EA'],
			['total', s("Total général (I à IV)"), 'EB'],
		];

	}

	/**
	 * Le 2146 en un seul tableau, comme au Cerfa : les ventes à leurs trois colonnes (getSales()), puis le reste du
	 * compte de résultat à la seule colonne du total, comme une ligne `single` du 2144.
	 */
	protected function getResult(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturn, array $sales, array $toFill, bool $isWritable): string {

		$h = '<table id="tax-return-result" class="vat-cerfa tax-return-amounts">';

			$h .= $this->getFrameHeader($this->getSalesColumns());

			$h .= '<tbody><tr><th class="vat-cerfa-chapter-title" colspan="7">'.s("Produits d'exploitation").'</th></tr></tbody>';

			$h .= '<tbody id="tax-return-sales">'.$this->getSales($eStructure, $eFinancialYear, $taxReturn, $sales, $toFill, $isWritable).'</tbody>';

			foreach($this->getResultRows() as $row) {

				[$kind, $label] = $row;

				switch($kind) {

					case 'chapter':
						$h .= '<tr><th class="vat-cerfa-chapter-title" colspan="7">'.$label.'</th></tr>';
						break;

					case 'section':
						$h .= '<tr><th class="vat-cerfa-title" colspan="7">'.$label.'</th></tr>';
						break;

					case 'toFill':
						$h .= ResultUi::getBody($row[2], new ResultUi()->getToFillRows($eStructure, $eFinancialYear, $row[2], $label, $toFill[$row[2]], $isWritable, TRUE, $this->getEmptyColumns($row[2])));
						break;

					default:
						$h .= '<tr id="tax-return-case-'.$row[2].'"'.($kind === 'total' ? ' class="tr-bold"' : '').'>';
							$h .= '<td>'.$label.'</td>';
							$h .= '<td class="vat-cerfa-identifier"></td><td class="vat-cerfa-input"></td>';
							$h .= '<td class="vat-cerfa-identifier"></td><td class="vat-cerfa-input"></td>';
							$h .= '<td class="vat-cerfa-identifier">'.self::getCode($row[2]).'</td>';
							$h .= '<td class="vat-cerfa-input text-end">'.$this->getCaseLink($eStructure, $eFinancialYear, $taxReturn, $row[2]).$this->getCaseToday($eFinancialYear, $row[2]).'</td>';
						$h .= '</tr>';
						break;

				}

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les ventes du 2146 à leurs trois colonnes : la France, l'exportation, qui se saisit dans sa cellule, et le total,
	 * que la comptabilité donne. Une exportation laissée vide laisse toute la vente en France. Ce sont les rangs du
	 * corps que redessine leur saisie.
	 */
	public function getSales(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $taxReturn, array $sales, array $toFill, bool $isWritable): string {

		$h = '';

		foreach($this->getSalesRows() as [$kind, $label, $total]) {

			if($kind === 'total') {
				[, $france, $export] = Form2143_2026Lib::SALES_TOTAL;
			} else {
				[$france, $export] = Form2143_2026Lib::SALES[$total];
			}

			$h .= '<tr id="tax-return-case-'.$total.'"'.($kind === 'total' ? ' class="tr-bold"' : '').'>';
				$h .= '<td>'.$label.'</td>';
				$h .= $this->getFrameCell($eFinancialYear, $france, $sales[$total]['france']);
				if($kind === 'total') {
					$h .= $this->getFrameCell($eFinancialYear, $export, $sales[$total]['export']);
				} else {
					$h .= '<td class="vat-cerfa-identifier">'.self::getCode($export).'</td>';
					$h .= $this->getEnteredCell($eStructure, $eFinancialYear, $export, $toFill[$export], $sales[$total]['export'], $isWritable);
				}
				$h .= '<td class="vat-cerfa-identifier">'.self::getCode($total).'</td>';
				$h .= '<td class="vat-cerfa-input text-end">'.$this->getCaseLink($eStructure, $eFinancialYear, $taxReturn, $total).$this->getCaseToday($eFinancialYear, $total).'</td>';
			$h .= '</tr>';

		}

		return $h;

	}

	/**
	 * Le renvoi (12) : les comptes des produits exceptionnels, puis ceux des charges exceptionnelles, chacun au montant
	 * qu'il apporte à HE ou à HJ.
	 *
	 * @param array $exceptional Les comptes de HE et de HJ (TaxReturnLib::getData2143())
	 * @param array $descriptions Le libellé de chaque compte
	 */
	protected function getExceptional(array $exceptional, array $descriptions): string {

		$header = '<h3 class="mt-2">'.s("Détail des produits et charges exceptionnels").'</h3>';

		if(array_filter($exceptional) === []) {
			return $this->getForm($header.'<div class="util-empty">'.s("Aucun compte de produit ou de charge exceptionnels n'a de solde sur l'exercice.").'</div>');
		}

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Montant (€)").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach(['HE' => s("Produits exceptionnels"), 'HJ' => s("Charges exceptionnelles")] as $case => $title) {

				if($exceptional[$case] === []) {
					continue;
				}

				$h .= '<tr><th class="vat-cerfa-title" colspan="2">'.$title.'</th></tr>';

				foreach($exceptional[$case] as $accountLabel => $amount) {
					$h .= '<tr>';
						$h .= '<td>'.encode(trim($accountLabel.' '.$descriptions[(string)$accountLabel])).'</td>';
						$h .= '<td class="vat-cerfa-input text-end">'.$this->getCaseOrZero($amount).'</td>';
					$h .= '</tr>';
				}

			}

		$h .= '</table>';

		return $this->getForm($header, $h);

	}

	/**
	 * Le renvoi (13) : ce que comptent HU et HX, écrit.
	 */
	protected function getPrevious(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $toFill, bool $isWritable): string {

		$h = '<table class="vat-cerfa tax-return-amounts">';
			foreach(Form2143_2026Lib::TEXTS as $code) {
				$h .= ResultUi::getBody($code, $this->getTextRows($eStructure, $eFinancialYear, $code, $toFill[$code], $isWritable));
			}
		$h .= '</table>';

		return $this->getForm('<h3 class="mt-2">'.s("Détail des produits et charges sur exercices antérieurs").'</h3>', $h);

	}

	protected function getTextRows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $case, bool $isWritable): string {

		$value = ($case['value'] === NULL) ? '' : encode($case['value']);

		if($isWritable) {

			$form = new \util\FormUi();

			$cell = \main\QuickInlineUi::get(
				'tax-return-box-'.$code,
				($value === '') ? \main\QuickInlineUi::action(s("Saisir")) : \main\QuickInlineUi::open($value),
				ResultUi::urlUpdateCase($eStructure, $eFinancialYear),
				['code' => $code],
				$form->text('text', $case['value'], ['class' => 'tax-return-text'])
			);

		} else {
			$cell = $value;
		}

		$h = '<tr>';
			$h .= '<td>'.$this->getLabels()[$code].'</td>';
			$h .= '<td class="vat-cerfa-input">'.$cell.'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Le 2147 : le cadre A et le cadre B, chacun redessiné en entier par la saisie qui le change, la réévaluation pour le
	 * premier et le virement pour le second.
	 *
	 * @param array $assets Les cadres de FixedAsset2143Lib::computeAssets()
	 */
	protected function getFixedAssets(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $assets, array $toFill, bool $isWritable): string {

		$h = $this->getForm('<h3>'.s("Cadre A · Augmentations").'</h3>', $this->getFixedAssetsIncreases($eStructure, $eFinancialYear, $assets, $toFill, $isWritable));
		$h .= $this->getForm('<h3 class="mt-2">'.s("Cadre B · Diminutions").'</h3>', $this->getFixedAssetsDecreases($eStructure, $eFinancialYear, $assets, $toFill, $isWritable));

		return $h;

	}

	public function getFixedAssetsIncreases(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $assets, array $toFill, bool $isWritable): string {

		$h = '<table id="tax-return-fixed-assets-increases" class="vat-cerfa tax-return-amounts">';

			$h .= $this->getFrameHeader($this->getFixedAssetsIncreasesColumns());

			foreach($this->getFixedAssetsRows() as $row) {

				if($row[0] === 'section') {
					$h .= '<tr><th class="vat-cerfa-title" colspan="7">'.$row[1].'</th></tr>';
					continue;
				}

				[$kind, $label, $codes] = $row;
				$values = $this->getFixedAssetValues($assets, $row);

				$h .= '<tr'.($kind === 'line' ? '' : ' class="tr-bold"').'>';
					$h .= '<td>'.$label.'</td>';
					$h .= $this->getFrameCell($eFinancialYear, $codes[0], $values['start']);
					if($kind === 'line') {
						$code = $assets['entries'][$row[3]]['revaluation'];
						$h .= '<td class="vat-cerfa-identifier">'.self::getCode($codes[1]).'</td>';
						$h .= $this->getEnteredCell($eStructure, $eFinancialYear, $code, $toFill[$code], $values['revaluation'], $isWritable);
					} else {
						$h .= $this->getFrameCell($eFinancialYear, $codes[1], $values['revaluation']);
					}
					$h .= $this->getFrameCell($eFinancialYear, $codes[2], $values['increase']);
				$h .= '</tr>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le cadre B : une ligne porte l'ancre de sa valeur brute à la fin de l'exercice, que nomme le contrôle
	 * `fixedAssetsClosing`. Les virements de poste à poste n'ont pas de case, et la réévaluation légale reste vide.
	 */
	public function getFixedAssetsDecreases(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $assets, array $toFill, bool $isWritable): string {

		$h = '<table id="tax-return-fixed-assets-decreases" class="vat-cerfa tax-return-amounts">';

			$h .= $this->getFrameHeader($this->getFixedAssetsDecreasesColumns());

			foreach($this->getFixedAssetsRows() as $row) {

				if($row[0] === 'section') {
					$h .= '<tr><th class="vat-cerfa-title" colspan="9">'.$row[1].'</th></tr>';
					continue;
				}

				[$kind, $label, $codes] = $row;
				$values = $this->getFixedAssetValues($assets, $row);

				$h .= '<tr id="tax-return-case-'.$codes[4].'"'.($kind === 'line' ? '' : ' class="tr-bold"').'>';
					$h .= '<td>'.$label.'</td>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					if($kind === 'line') {
						$code = $assets['entries'][$row[3]]['transfer'];
						$h .= $this->getEnteredCell($eStructure, $eFinancialYear, $code, $toFill[$code], $values['transfer'], $isWritable);
					} else {
						$h .= '<td class="vat-cerfa-input text-end">'.$this->getCase($values['transfer']).'</td>';
					}
					$h .= $this->getFrameCell($eFinancialYear, $codes[3], $values['decrease']);
					$h .= $this->getFrameCell($eFinancialYear, $codes[4], $values['end']);
					$h .= $this->getFrameCell($eFinancialYear, $codes[5], 0);
				$h .= '</tr>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les montants d'une ligne du 2147 : la ligne d'une case brute, le total des immobilisations corporelles ou le total
	 * général.
	 */
	protected function getFixedAssetValues(array $assets, array $row): array {

		return match($row[0]) {
			'line' => $assets['rows'][$row[3]],
			'tangible' => $assets['tangible'],
			'total' => $assets['total'],
		};

	}

	/**
	 * Le 2148 : le cadre A des amortissements, le cadre B des amortissements dérogatoires et ses totaux non ventilés,
	 * puis le cadre C des frais d'émission d'emprunt. Rien ne s'y saisit.
	 */
	protected function getAmortizations(\financialYear\FinancialYear $eFinancialYear, array $amortizations, array $excess, array $loanCosts): string {

		$h = $this->getForm('<h3>'.s("Cadre A · Amortissements").'</h3>', $this->getFrame($eFinancialYear, $amortizations['cases'], $this->getAmortizationsRows(), $this->getAmortizationsColumns()));

		$h .= '<div id="tax-return-excess">';
			$h .= $this->getForm('<h3 class="mt-2">'.s("Cadre B · Amortissements dérogatoires").'</h3>', $this->getFrame($eFinancialYear, $excess['cases'], $this->getExcessRows(), $this->getExcessColumns()).$this->getSimpleCases($eFinancialYear, $excess['cases'], $this->getExcessUnventilatedLabels()));
		$h .= '</div>';

		$h .= $this->getForm('<h3 class="mt-2">'.s("Cadre C · Frais d'émission d'emprunt à étaler").'</h3>', $this->getSimpleCases($eFinancialYear, $loanCosts, $this->getLoanCostsLabels()));

		return $h;

	}

	/**
	 * Le 2149 : les provisions, puis les dotations et les reprises de l'exercice que le total général compte.
	 *
	 * @param array $provisions Le 2149 de Provision2143Lib::compute()
	 */
	protected function getProvisions(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $provisions, array $toFill, bool $isWritable): string {

		$h = $this->getForm('', $this->getProvisionsTable($eStructure, $eFinancialYear, $provisions, $toFill, $isWritable));
		$h .= $this->getForm('<h3 class="mt-2">'.s("Dont dotations et reprises").'</h3>', $this->getSimpleCases($eFinancialYear, $provisions['cases'], $this->getProvisionMovementsLabels()));

		return $h;

	}

	/**
	 * Le tableau du 2149, sur la forme d'un cadre du 2148 (getFrame()). Une ligne sans compte se saisit au début, aux
	 * dotations et aux reprises, et sa fin s'en déduit. Une saisie change aussi la ligne de comptes d'où elle se
	 * retire, et le tableau se redessine en entier.
	 */
	public function getProvisionsTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $provisions, array $toFill, bool $isWritable): string {

		$h = '<table id="tax-return-provisions2149" class="vat-cerfa tax-return-amounts">';

			$h .= $this->getFrameHeader($this->getProvisionsColumns());

			foreach($this->getProvisionsRows() as $row) {

				if($row[0] === 'section') {
					$h .= '<tr><th class="vat-cerfa-title" colspan="9">'.$row[1].'</th></tr>';
					continue;
				}

				[$kind, $label] = $row;
				$codes = ($kind === 'line') ? Form2143_2026Lib::PROVISIONS[$row[2]] : $row[2];

				$h .= '<tr id="tax-return-case-'.$codes[3].'"'.($kind === 'line' ? '' : ' class="tr-bold"').'>';
					$h .= '<td>'.$label.'</td>';
					foreach($codes as $position => $code) {
						if(
							$kind === 'line' and
							$position < 3 and
							array_key_exists($row[2], $provisions['entries'])
						) {
							$entry = $provisions['entries'][$row[2]][ProvisionLib::COWS_COLUMNS[$position]];
							$h .= '<td class="vat-cerfa-identifier">'.self::getCode($code).'</td>';
							$h .= $this->getEnteredCell($eStructure, $eFinancialYear, $entry, $toFill[$entry], $provisions['cases'][$code], $isWritable);
						} else {
							$h .= $this->getFrameCell($eFinancialYear, $code, $provisions['cases'][$code]);
						}
					}
				$h .= '</tr>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * La 2150 : l'état des créances, puis celui des dettes, chacun suivi de ses renvois.
	 *
	 * @param array $debts La 2150 de Debt2143Lib::compute()
	 */
	protected function getDebts(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $debts, array $toFill, bool $isWritable): string {

		$h = $this->getForm('<h3>'.s("Cadre A · État des créances").'</h3>', $this->getReceivablesTable($eStructure, $eFinancialYear, $debts, $toFill, $isWritable));
		$h .= $this->getForm('<h3 class="mt-2">'.s("Renvois du cadre A").'</h3>', $this->getDebtsNotes($eStructure, $eFinancialYear, $debts, $toFill, $this->getReceivablesNotesRows(), $isWritable));
		$h .= $this->getForm('<h3 class="mt-2">'.s("Cadre B · État des dettes").'</h3>', $this->getDebtsTable($eStructure, $eFinancialYear, $debts, $toFill, $isWritable));
		$h .= $this->getForm('<h3 class="mt-2">'.s("Renvois du cadre B").'</h3>', $this->getDebtsNotes($eStructure, $eFinancialYear, $debts, $toFill, $this->getDebtsNotesRows(), $isWritable));

		return $h;

	}

	/**
	 * Le cadre A. La part à plus d'un an se saisit, celle à un an au plus s'en déduit, et seules les créances de l'actif
	 * immobilisé portent un code dans ces deux colonnes. Une saisie change sa ligne et les totaux, et le tableau se
	 * redessine en entier.
	 */
	public function getReceivablesTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $debts, array $toFill, bool $isWritable): string {

		$h = '<table id="tax-return-receivables2150" class="vat-cerfa tax-return-amounts">';

			$h .= $this->getFrameHeader($this->getReceivablesColumns());

			foreach($this->getReceivablesRows() as $row) {

				if($row[0] === 'section') {
					$h .= '<tr><th class="vat-cerfa-title" colspan="7">'.$row[1].'</th></tr>';
					continue;
				}

				if($row[0] === 'total') {
					[$gross, $short, $long] = Form2143_2026Lib::RECEIVABLES_TOTAL;
					$h .= '<tr id="tax-return-case-'.$gross.'" class="tr-bold">';
						$h .= '<td>'.$row[1].'</td>';
						$h .= $this->getFrameCell($eFinancialYear, $gross, $debts['cases'][$gross]);
						$h .= $this->getFrameCell($eFinancialYear, $short, $debts['cases'][$short]);
						$h .= $this->getFrameCell($eFinancialYear, $long, $debts['cases'][$long]);
					$h .= '</tr>';
					continue;
				}

				$line = $row[2];
				$values = $debts['rows'][$line];
				[$shortCode, $longCode] = array_key_exists($line, Form2143_2026Lib::RECEIVABLES_FIXED) ? Form2143_2026Lib::RECEIVABLES_FIXED[$line] : [NULL, NULL];

				$h .= '<tr id="tax-return-case-'.$line.'">';
					$h .= '<td>'.$row[1].'</td>';
					$h .= $this->getFrameCell($eFinancialYear, $line, $values['gross']);
					$h .= $this->getDebtShortCell($eFinancialYear, $shortCode, $values);
					$h .= '<td class="vat-cerfa-identifier">'.(($longCode === NULL) ? '' : self::getCode($longCode)).'</td>';
					$h .= $this->getEnteredCell($eStructure, $eFinancialYear, $values['entries']['long'], $toFill[$values['entries']['long']], $values['long'], $isWritable);
				$h .= '</tr>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le cadre B. Les parts à plus d'un an se saisissent, et le Cerfa ne donne de code qu'au brut et à la part à un an au
	 * plus, pas même au total des deux autres colonnes. Une saisie change sa ligne et les totaux, et le tableau se
	 * redessine en entier.
	 */
	public function getDebtsTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $debts, array $toFill, bool $isWritable): string {

		$h = '<table id="tax-return-debts2150" class="vat-cerfa tax-return-amounts">';

			$h .= $this->getFrameHeader($this->getDebtsColumns());

			foreach($this->getDebtsRows() as $row) {

				if($row[0] === 'total') {
					[$gross, $short] = Form2143_2026Lib::DEBTS_TOTAL;
					$h .= '<tr id="tax-return-case-'.$gross.'" class="tr-bold">';
						$h .= '<td>'.$row[1].'</td>';
						$h .= $this->getFrameCell($eFinancialYear, $gross, $debts['cases'][$gross]);
						$h .= $this->getFrameCell($eFinancialYear, $short, $debts['cases'][$short]);
						$h .= '<td class="vat-cerfa-identifier"></td><td class="vat-cerfa-input text-end">'.$this->getCase($debts['totals']['debts']['medium']).'</td>';
						$h .= '<td class="vat-cerfa-identifier"></td><td class="vat-cerfa-input text-end">'.$this->getCase($debts['totals']['debts']['long']).'</td>';
					$h .= '</tr>';
					continue;
				}

				$line = $row[2];
				$values = $debts['rows'][$line];

				$h .= '<tr id="tax-return-case-'.$line.'">';
					$h .= '<td>';
						$h .= $row[1];
						// Les parts saisies s'ajoutent à celles des fiches : sans le dire, on recopierait ce qu'on voit
						if($values['covered'] !== 0) {
							$h .= '<div class="util-annotation">';
								if($values['uncovered'] > 0 and $isWritable) {
									$h .= s("Les fiches d'emprunt couvrent {covered} de cette ligne. Saisissez la répartition du reste, {uncovered}.", [
										'covered' => \util\TextUi::money($values['covered'], precision: 0),
										'uncovered' => \util\TextUi::money($values['uncovered'], precision: 0),
									]);
								} else if($values['uncovered'] > 0) {
									$h .= s("Les fiches d'emprunt couvrent {covered} de cette ligne.", [
										'covered' => \util\TextUi::money($values['covered'], precision: 0),
									]);
								} else {
									$h .= s("Les fiches d'emprunt couvrent toute cette ligne.");
								}
							$h .= '</div>';
						}
					$h .= '</td>';
					$h .= $this->getFrameCell($eFinancialYear, $line, $values['gross']);
					$h .= $this->getDebtShortCell($eFinancialYear, NULL, $values);
					foreach(['medium', 'long'] as $column) {
						$h .= '<td class="vat-cerfa-identifier"></td>';
						$h .= $this->getEnteredCell($eStructure, $eFinancialYear, $values['entries'][$column], $toFill[$values['entries'][$column]], $values[$column], $isWritable);
					}
				$h .= '</tr>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * La part à un an au plus d'une ligne, ce qui reste du brut. Une ligne restée au défaut porte la marque d'une case
	 * forcée à la main (ResultUi::getCell()), parce que le défaut est un choix de la liasse et non un montant de la
	 * comptabilité : elle tombe dès qu'une part au-delà d'un an est saisie, même à zéro.
	 *
	 * @param array $values La ligne de Debt2143Lib::compute()
	 */
	protected function getDebtShortCell(\financialYear\FinancialYear $eFinancialYear, ?string $code, array $values): string {

		$h = '<td class="vat-cerfa-identifier">'.(($code === NULL) ? '' : self::getCode($code)).'</td>';
		$h .= '<td class="vat-cerfa-input text-end'.($values['isDefault'] ? ' tax-return-manual' : '').'">';
			$h .= $this->getCase($values['short']);
			if($values['isDefault']) {
				$h .= '<div class="util-annotation tax-return-manual-entry">'.s("Par défaut, sans échéance saisie").'</div>';
			}
			if($code !== NULL) {
				$h .= $this->getCaseToday($eFinancialYear, $code);
			}
		$h .= '</td>';

		return $h;

	}

	/**
	 * Les renvois d'un cadre de la 2150 : les prêts ou les emprunts de l'exercice, que la comptabilité porte, puis ce
	 * qui revient aux associés personnes physiques, qui se saisit.
	 *
	 * @param list<array{string, string, string}> $rows Le type, le libellé et la case de chaque renvoi
	 */
	protected function getDebtsNotes(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $debts, array $toFill, array $rows, bool $isWritable): string {

		$h = '<table class="vat-cerfa tax-return-amounts tax-return-notes2150">';

			foreach($rows as [$kind, $label, $code]) {
				$h .= ResultUi::getBody($code, ($kind === 'entry') ?
					new ResultUi()->getToFillRows($eStructure, $eFinancialYear, $code, $label, $toFill[$code], $isWritable, FALSE) :
					$this->getComputedRows($eFinancialYear, $code, $label, $debts['cases'][$code], FALSE)
				);
			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les renvois du 2144 que la 2150 calcule, sous l'ancre que redessine une saisie du cadre A.
	 */
	public function getDebtsNotes2144(\financialYear\FinancialYear $eFinancialYear, array $debts): string {
		return '<div id="tax-return-notes2144">'.$this->getSimpleCases($eFinancialYear, $debts['cases'], $this->getDebtsNotesLabels2144()).'</div>';
	}

	/**
	 * Les renvois du 2145 que la 2150 calcule, sous l'ancre que redessine une saisie du cadre B.
	 */
	public function getDebtsNotes2145(\financialYear\FinancialYear $eFinancialYear, array $debts): string {
		return '<div id="tax-return-notes2145">'.$this->getSimpleCases($eFinancialYear, $debts['cases'], $this->getDebtsNotesLabels2145()).'</div>';
	}

	/**
	 * Le 2152 en un seul tableau : chaque cession porte sur une même ligne ses colonnes du cadre A et du cadre B, que le
	 * Cerfa sépare en reportant la nature et la valeur résiduelle. Les colonnes 3 et 5, qu'aucune fiche ne sert
	 * (FixedAsset2143Lib::computeDisposals()), n'y sont pas, et chaque colonne porte son numéro sur l'imprimé. La nature
	 * d'une cession mène à son détail, celui du cadre E de la 2139, où se saisissent ses différés et la date d'acquisition
	 * d'un titre. Une cession non classée porte « À classer » et ce qui lui manque sur les colonnes 10 à 12.
	 *
	 * @param array $disposals Le 2152 de FixedAsset2143Lib::computeDisposals()
	 */
	public function getDisposals(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposals): string {

		$isEmpty = (
			$disposals['disposals'] === [] and
			array_filter(array_merge(...array_values($disposals['lines']))) === []
		);

		if($isEmpty) {
			return '<div id="tax-return-disposals2152">'.$this->getForm('<p class="util-empty">'.s("Néant, aucune cession dans l'exercice.").'</p>').'</div>';
		}

		$isPhoto = self::isPhoto($eFinancialYear);
		$columns = Form2143_2026Lib::DISPOSAL_COLUMNS;
		$width = 2 + count($columns);
		$getCell = fn(?int $value) => '<td class="vat-cerfa-input text-end">'.(($value === NULL) ? '' : $this->getCase($value)).'</td>';

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title" rowspan="2"></th>';
					$h .= '<th class="vat-cerfa-title text-center" rowspan="2">'.s("Nature des éléments cédés").'</th>';
					$h .= '<th class="vat-cerfa-title text-center" colspan="3">'.s("A · Valeur résiduelle").'</th>';
					$h .= '<th class="vat-cerfa-title text-center" colspan="4">'.s("B · Plus et moins-values réalisées").'</th>';
				$h .= '</tr>';
				$h .= '<tr>';
					foreach([
						s("Valeur d'origine (€)"),
						s("Amortissements pratiqués en franchise d'impôt (€)"),
						s("Valeur résiduelle (€)"),
						s("Prix de vente (€)"),
						s("Montant global de la plus-value ou de la moins-value (€)"),
						s("Court terme (€)"),
						s("Long terme (€)"),
					] as $label) {
						$h .= '<th class="vat-cerfa-title text-center">'.$label.'</th>';
					}
				$h .= '</tr>';
				$h .= '<tr class="tax-return-columns">';
					$h .= '<th class="vat-cerfa-title"></th>';
					foreach([1, ...array_values($columns)] as $column) {
						$h .= '<th class="vat-cerfa-title text-center"><span class="color-muted">'.$column.'</span></th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tr><th class="vat-cerfa-title" colspan="'.$width.'">'.s("II · Autres immobilisations").'</th></tr>';

			foreach($disposals['disposals'] as ['disposal' => $disposal, 'cases' => $cases]) {

				$nature = match($disposal['type']) {
					'asset' => $disposal['accountLabel'].' '.encode($disposal['description']),
					'operation', 'title' => encode($disposal['description']),
				};

				$annotations = [s("Cédée le {value}", \util\DateUi::numeric($disposal['date'], \util\DateUi::DATE))];

				if(
					$disposal['type'] === 'asset' and
					$disposal['lossDate'] !== NULL
				) {
					$annotations[] = s("Indemnité du sinistre du {value}", \util\DateUi::numeric($disposal['lossDate'], \util\DateUi::DATE));
				} else if(
					$disposal['type'] === 'asset' and
					$disposal['isIndemnityAfter']
				) {
					$annotations[] = s("Sinistre indemnisé après l'exercice, compté dans l'exercice de l'accord");
				}

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="tax-return-nature">'.($isPhoto ? $nature : '<a href="'.FixedAssetUi::urlDisposal($eStructure, $eFinancialYear, $disposal).'">'.$nature.'</a>');
						foreach($annotations as $annotation) {
							$h .= '<br><span class="util-annotation">'.$annotation.'</span>';
						}
					$h .= '</td>';
					foreach(['gross', 'amortization', 'residual', 'price'] as $column) {
						$h .= $getCell($cases[$column]);
					}
					if($disposal['isClassified']) {
						foreach(['result', 'short', 'long'] as $column) {
							$h .= $getCell($cases[$column]);
						}
					} else {
						$h .= '<td colspan="3" class="vat-cerfa-input">';
							$reason = new FixedAssetUi()->getReason($disposal);
							if($isPhoto) {
								$h .= s("À classer, {reason}", ['reason' => $reason]);
							} else {
								$h .= '<div class="flex-buttons">';
									$h .= '<span class="util-not-auto">'.s("À classer").'</span>';
									$h .= '<span class="color-muted">'.$reason.'</span>';
								$h .= '</div>';
							}
						$h .= '</td>';
					}
				$h .= '</tr>';

			}

			$h .= '<tr class="tr-bold">';
				$h .= '<td class="vat-cerfa-identifier">13</td>';
				$h .= '<td class="tax-return-nature">'.s("Totaux").'</td>';
				foreach(array_keys($columns) as $column) {
					$h .= $getCell($disposals['totals'][$column]);
				}
			$h .= '</tr>';

			$h .= '<tr><th class="vat-cerfa-title" colspan="'.$width.'">'.s("III · Autres éléments").'</th></tr>';

			foreach($this->getDisposalLinesLabels() as $line => $label) {
				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-identifier">'.$line.'</td>';
					$h .= '<td class="tax-return-nature" colspan="'.($width - 3).'">'.$label.'</td>';
					$h .= $getCell($disposals['lines'][$line]['short']);
					$h .= $getCell($disposals['lines'][$line]['long']);
				$h .= '</tr>';
			}

			$h .= '<tr class="tr-bold">';
				$h .= '<td class="vat-cerfa-identifier">22</td>';
				$h .= '<td class="tax-return-nature" colspan="'.($width - 3).'">'.$this->getDisposalNetLabel().'</td>';
				$h .= $getCell($disposals['net']['short']);
				$h .= $getCell($disposals['net']['long']);
			$h .= '</tr>';

		$h .= '</table>';

		return '<div id="tax-return-disposals2152">'.$this->getForm('', $h).'</div>';

	}

	/**
	 * La 2151, sur le tableau de la section B de la 2139 (ResultUi::getSection()), puis sa section V, à deux colonnes.
	 *
	 * @param array $result La 2151 de Result2143Lib::compute()
	 */
	protected function getFiscalResult(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $result, bool $isWritable): string {

		$h = $this->getForm('', $this->getFiscalCases($eStructure, $eFinancialYear, $this->getFiscalResultRows(), $result, $isWritable));
		$h .= $this->getForm('<h3 class="mt-2">'.s("V. Déductions pour investissement et pour aléas imputées sur les plus-values").'</h3>', $this->getFiscalDeductionsTable($eStructure, $eFinancialYear, $result, $isWritable));

		return $h;

	}

	/**
	 * La 2151-bis : le suivi des déficits nés des amortissements réputés différés, puis le cadre II des provisions et
	 * charges à payer non déductibles.
	 */
	protected function getFiscalResultFollowing(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $result, bool $isWritable): string {

		$h = $this->getForm('<h3>'.s("Cadre I · Suivi des déficits pour leur fraction correspondant à des amortissements réputés différés").'</h3>', $this->getFiscalCases($eStructure, $eFinancialYear, $this->getFiscalDeficitsRows(), $result, $isWritable));
		$h .= $this->getForm('<h3 class="mt-2">'.s("Cadre II · Provisions et charges à payer non déductibles pour l'assiette de l'impôt").'</h3>', $this->getFiscalProvisionsTable($eStructure, $eFinancialYear, $result, $isWritable));

		return $h;

	}

	/**
	 * La 2151-ter, sur le tableau de la 2151 : chaque case dans son corps, que la saisie d'une case redessine seul
	 * (getDetailsUpdates()).
	 *
	 * @param array $details La 2151-ter de Details2143Lib::compute()
	 */
	public function getDetails(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $details, bool $isWritable): string {

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Exercice N").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($this->getDetailsRows() as $row) {

				$h .= match($row[0]) {
					'chapter' => '<tbody><tr><th class="vat-cerfa-chapter-title" colspan="3">'.$row[1].'</th></tr></tbody>',
					'section' => '<tbody><tr><th class="vat-cerfa-title" colspan="3">'.$row[1].'</th></tr></tbody>',
					'line', 'part', 'total' => ResultUi::getBody('2143-'.$row[2], $this->getDetailsCaseRows($eStructure, $eFinancialYear, $row[2], $details, $isWritable)),
				};

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le rang d'une case de la 2151-ter. Le détail des postes se lit sur les comptes de sa ligne du 2146, que sa valeur
	 * ouvre ; les autres cases se saisissent comme à la 2151, sous le code du formulaire. La TVA collectée que les
	 * déclarations ne donnent pas dit pourquoi, comme GA à la 2139.
	 */
	public function getDetailsCaseRows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $details, bool $isWritable): string {

		[$kind, $label] = $this->getDetailsRow($code);

		$case = $details['cases'][$code];
		$uiResult = new ResultUi();

		if($case['nature'] === ResultLib::COPIED) {

			$value = $uiResult->getValue($code, $case['value']);
			$line = $this->getDetailsLine($code);

			$identifier = $code;
			$cell = (self::isPhoto($eFinancialYear) or $value === '') ? $value : '<a href="'.TaxReturnUi::urlDetail($eStructure, $eFinancialYear, $line).'">'.$value.'</a>';
			$class = 'vat-cerfa-input text-end';
			$links = '';

		} else {
			[$identifier, $cell, $class, $links] = $uiResult->getCell($eStructure, $eFinancialYear, '2143-'.$code, $case, $isWritable);
		}

		if(
			'2143-'.$code === Form2143_2026Lib::DETAILS_COLLECTED_VAT and
			$case['value'] === NULL
		) {
			$label .= '<br><span class="util-annotation">'.$uiResult->getCollectedVatNote($details['collectedVat']).'</span>';
		}

		$today = TaxReturnUi::getToday($eFinancialYear, '2143-'.$code, fn(int|float $value) => $uiResult->getValue('2143-'.$code, $value, '0'));

		$h = '<tr'.($kind === 'total' ? ' class="tr-bold"' : '').'>';
			$h .= '<td>'.($kind === 'part' ? '<i>'.$label.'</i>' : $label).$links.'</td>';
			$h .= '<td class="vat-cerfa-identifier">'.$identifier.'</td>';
			$h .= '<td class="'.$class.'">'.$cell.$today.'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ce qu'une réponse redessine quand ces cases de la 2151-ter ont changé : le corps de chaque case, par sélecteur.
	 */
	public function getDetailsUpdates(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $codes, array $details): array {

		$updates = [];

		foreach($codes as $code) {
			$updates['#tax-return-case-2143-'.$code] = $this->getDetailsCaseRows($eStructure, $eFinancialYear, $code, $details, TRUE);
		}

		return $updates;

	}

	/**
	 * La ligne du 2146 que détaille une case du détail des postes.
	 */
	protected function getDetailsLine(string $code): string {

		$accounts = array_merge(Form2143_2026Lib::DETAILS_ACCOUNTS_AGRICULTURAL_PLAN, Form2143_2026Lib::DETAILS_ACCOUNTS_GENERAL_PLAN);

		foreach(Form2143_2026Lib::DETAILS as $total => ['line' => $line, 'others' => $others]) {
			if(in_array($code, [$total, $others, ...array_keys($accounts[$total])], TRUE)) {
				return $line;
			}
		}

		throw new \Exception('Unknown case '.$code);

	}

	protected function getFiscalCases(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $rows, array $result, bool $isWritable): string {

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Montant (€)").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($rows as $row) {

				$h .= match($row[0]) {
					'chapter' => '<tbody><tr><th class="vat-cerfa-chapter-title" colspan="3">'.$row[1].'</th></tr></tbody>',
					'section' => '<tbody><tr><th class="vat-cerfa-title" colspan="3">'.$row[1].'</th></tr></tbody>',
					'line', 'part', 'total' => ResultUi::getBody('2143-'.$row[2], $this->getFiscalCaseRows($eStructure, $eFinancialYear, $row[2], $result, $isWritable)),
				};

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le rang d'une case de la 2151 ou du cadre I de la 2151-bis. Une case saisie ou qui se calcule et se corrige se
	 * saisit comme à la section B de la 2139, sous le code du formulaire. Une case qui additionne des lignes ouvre ces
	 * lignes, par sa valeur comme par son code, qui reste le seul accès à une case encore vide.
	 */
	public function getFiscalCaseRows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $result, bool $isWritable): string {

		[$kind, $label] = $this->getFiscalRow($code);

		$case = $result['cases'][$code];
		$uiResult = new ResultUi();

		if($case['nature'] === ResultLib::COPIED) {
			[$identifier, $cell, $class] = $this->getFiscalCopiedCell($eStructure, $eFinancialYear, $code, $case, $result['groups'][$code], $isWritable);
			$links = '';
		} else {
			[$identifier, $cell, $class, $links] = $uiResult->getCell($eStructure, $eFinancialYear, '2143-'.$code, $case, $isWritable);
		}

		$today = TaxReturnUi::getToday($eFinancialYear, '2143-'.$code, fn(int $value) => $uiResult->getValue($code, $value, '0'));

		$h = '<tr'.($kind === 'total' ? ' class="tr-bold"' : '').'>';
			$h .= '<td>'.($kind === 'part' ? '<i>'.$label.'</i>' : $label).$links.'</td>';
			$h .= '<td class="vat-cerfa-identifier">'.$identifier.'</td>';
			$h .= '<td class="'.$class.'">'.$cell.$today.'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ce qu'une réponse redessine quand ces cases de la 2151 ou de la 2151-bis ont changé : le tableau de la section V
	 * ou du cadre II qui porte la case, en entier (`outer`), sinon le corps de la case (`inner`), par sélecteur.
	 */
	public function getFiscalUpdates(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $codes, array $result): array {

		$deductions = array_merge(array_keys(Form2143_2026Lib::RESULT_DEDUCTIONS), array_values(Form2143_2026Lib::RESULT_DEDUCTIONS));

		$provisions = array_merge(
			array_keys(Form2143_2026Lib::RESULT_PROVISIONS),
			array_values(Form2143_2026Lib::RESULT_PROVISIONS),
			[Form2143_2026Lib::RESULT_PROVISIONS_DOTATIONS, Form2143_2026Lib::RESULT_PROVISIONS_RECOVERIES]
		);

		$updates = ['outer' => [], 'inner' => []];

		foreach($codes as $code) {

			if(in_array($code, $deductions, TRUE)) {
				$updates['outer']['#tax-return-deductions2151'] = $this->getFiscalDeductionsTable($eStructure, $eFinancialYear, $result, TRUE);
			} else if(in_array($code, $provisions, TRUE)) {
				$updates['outer']['#tax-return-provisions2151'] = $this->getFiscalProvisionsTable($eStructure, $eFinancialYear, $result, TRUE);
			} else {
				$updates['inner']['#tax-return-case-2143-'.$code] = $this->getFiscalCaseRows($eStructure, $eFinancialYear, $code, $result, TRUE);
			}

		}

		return $updates;

	}

	/**
	 * Le code, la valeur et sa classe d'une case que la 2151 reprend ou calcule sans saisie propre : les lignes qu'elle
	 * additionne s'ouvrent dans son panneau, quand elle en a ou en reçoit (`groups` de Result2143Lib::compute()), WS
	 * mène au cadre II qui la donne.
	 */
	protected function getFiscalCopiedCell(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $case, ?string $group, bool $isWritable): array {

		$value = new ResultUi()->getValue($code, $case['value']);

		if(self::isPhoto($eFinancialYear)) {
			$attributes = NULL;
		} else if($group !== NULL) {
			$attributes = 'href="'.LineUi::urlCaseLines($eStructure, $eFinancialYear, $code).'"';
		} else if($code === 'WS') {
			$attributes = self::getSheetLink($eStructure, $eFinancialYear, 'u', '#tax-return-provisions2151');
		} else {
			$attributes = NULL;
		}

		if($attributes === NULL) {
			return [$code, $value, 'vat-cerfa-input text-end'];
		}

		return [
			($isWritable and $group !== NULL) ? '<a '.$attributes.' class="util-quick">'.$code.'</a>' : $code,
			($value === '') ? '' : '<a '.$attributes.'>'.$value.'</a>',
			'vat-cerfa-input text-end',
		];

	}

	/**
	 * La section V, que plus aucun exercice ne constitue : toutes ses cases se saisissent, vides sans rien réclamer, et
	 * le tableau se redessine en entier.
	 */
	public function getFiscalDeductionsTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $result, bool $isWritable): string {

		$h = '<table id="tax-return-deductions2151" class="vat-cerfa tax-return-amounts">';

			$h .= $this->getFrameHeader([
				s("Montant de la déduction"),
				s("Plus-value nette imposable"),
			]);

			foreach($this->getFiscalDeductionsLabels() as $deduction => $label) {

				$h .= '<tr>';
					$h .= '<td>'.$label.'</td>';
					foreach([$deduction, Form2143_2026Lib::RESULT_DEDUCTIONS[$deduction]] as $code) {
						$h .= '<td class="vat-cerfa-identifier">'.$code.'</td>';
						$h .= $this->getEnteredCell($eStructure, $eFinancialYear, '2143-'.$code, $result['cases'][$code], (int)$result['cases'][$code]['value'], $isWritable);
					}
				$h .= '</tr>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le cadre II, une dotation et une reprise saisies par ligne, et leurs totaux. Le Cerfa laisse sans libellé les
	 * lignes où s'écrit la nature d'une provision, sous le titre de leur famille. Une saisie change les totaux, et le
	 * tableau se redessine en entier.
	 */
	public function getFiscalProvisionsTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $result, bool $isWritable): string {

		$h = '<table id="tax-return-provisions2151" class="vat-cerfa tax-return-amounts">';

			$h .= $this->getFrameHeader([
				s("Dotations de l'exercice"),
				s("Reprises sur l'exercice"),
			]);

			foreach($this->getFiscalProvisionsRows() as $row) {

				if($row[0] === 'section') {
					$h .= '<tr><th class="vat-cerfa-title" colspan="5">'.$row[1].'</th></tr>';
					continue;
				}

				[, $label, $dotation] = $row;

				$h .= '<tr>';
					if(array_key_exists($dotation, Form2143_2026Lib::RESULT_PROVISIONS_NATURES)) {
						$h .= '<td>'.$this->getFiscalProvisionNature($eStructure, $eFinancialYear, Form2143_2026Lib::RESULT_PROVISIONS_NATURES[$dotation], $result['natures'][$dotation], $isWritable).'</td>';
					} else {
						$h .= '<td>'.$label.'</td>';
					}
					foreach([$dotation, Form2143_2026Lib::RESULT_PROVISIONS[$dotation]] as $code) {

						// La ligne des dépréciations se calcule : une saisie y remplace le calcul, qui reste lisible barré
						// à côté d'elle, comme une case pré-calculée de la 2139
						if($result['cases'][$code]['nature'] === ResultLib::PRECOMPUTED) {

							[$identifier, $cell, $class, $links] = new ResultUi()->getCell($eStructure, $eFinancialYear, '2143-'.$code, $result['cases'][$code], $isWritable);

							$h .= '<td class="vat-cerfa-identifier">'.$identifier.'</td>';
							$h .= '<td class="'.$class.'">'.$cell.$this->getCaseToday($eFinancialYear, '2143-'.$code).$links.'</td>';

							continue;

						}

						$h .= '<td class="vat-cerfa-identifier">'.$code.'</td>';
						$h .= $this->getEnteredCell($eStructure, $eFinancialYear, '2143-'.$code, $result['cases'][$code], (int)$result['cases'][$code]['value'], $isWritable);

					}
				$h .= '</tr>';

			}

			$h .= '<tr class="tr-bold">';
				$h .= '<td>'.s("Totaux, à reporter lignes WJ et WS de la 2151").'</td>';
				foreach([Form2143_2026Lib::RESULT_PROVISIONS_DOTATIONS, Form2143_2026Lib::RESULT_PROVISIONS_RECOVERIES] as $code) {
					$h .= '<td class="vat-cerfa-identifier">'.$code.'</td>';
					$h .= '<td class="vat-cerfa-input text-end">'.$this->getCase((int)$result['cases'][$code]['value']).$this->getCaseToday($eFinancialYear, '2143-'.$code).'</td>';
				}
			$h .= '</tr>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * La nature d'une ligne du cadre II que le Cerfa laisse en blanc, écrite à la place du libellé, et qui se saisit
	 * comme le détail du renvoi (13).
	 */
	protected function getFiscalProvisionNature(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, ?string $nature, bool $isWritable): string {

		$value = ($nature === NULL) ? '' : encode($nature);

		if($isWritable === FALSE) {
			return $value;
		}

		return \main\QuickInlineUi::get(
			'tax-return-box-'.$code,
			($value === '') ? \main\QuickInlineUi::action(s("Écrire la nature")) : \main\QuickInlineUi::open($value),
			ResultUi::urlUpdateCase($eStructure, $eFinancialYear),
			['code' => $code],
			new \util\FormUi()->text('text', $nature, ['class' => 'tax-return-text'])
		);

	}

	/**
	 * Un cadre du 2148, une ligne par nature de bien et ses totaux, chaque montant lu sous sa case. Une ligne porte
	 * l'ancre de sa dernière case, où mènent les contrôles qui la nomment. Une colonne qu'une ligne n'a pas reste vide.
	 *
	 * @param array<string, int> $cases Les montants du cadre par case
	 * @param list<string|array{string, list<string>}> $columns Les en-têtes de colonne (getFrameHeader())
	 */
	protected function getFrame(\financialYear\FinancialYear $eFinancialYear, array $cases, array $rows, array $columns): string {

		$width = 1 + 2 * array_sum(array_map(fn($column) => is_array($column) ? count($column[1]) : 1, $columns));

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= $this->getFrameHeader($columns);

			foreach($rows as $row) {

				if($row[0] === 'section') {
					$h .= '<tr><th class="vat-cerfa-title" colspan="'.$width.'">'.$row[1].'</th></tr>';
					continue;
				}

				[$kind, $label, $codes] = $row;

				$h .= '<tr id="tax-return-case-'.$codes[array_key_last($codes)].'"'.($kind === 'line' ? '' : ' class="tr-bold"').'>';
					$h .= '<td>'.$label.'</td>';
					foreach($codes as $code) {
						$h .= ($code === NULL) ? '<td class="vat-cerfa-identifier"></td><td class="vat-cerfa-input"></td>' : $this->getFrameCell($eFinancialYear, $code, $cases[$code]);
					}
				$h .= '</tr>';

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Des cases seules, une par ligne, sous leur libellé.
	 *
	 * @param array<string, string> $labels Le libellé de chaque case, dans l'ordre du Cerfa
	 */
	protected function getSimpleCases(\financialYear\FinancialYear $eFinancialYear, array $cases, array $labels): string {

		$h = '<table class="vat-cerfa tax-return-amounts">';
			foreach($labels as $code => $label) {
				$h .= $this->getComputedRows($eFinancialYear, $code, $label, $cases[$code], FALSE);
			}
		$h .= '</table>';

		return $h;

	}

	/**
	 * L'en-tête d'un cadre, sur deux niveaux quand le Cerfa regroupe des colonnes sous un même titre (les dotations
	 * et les reprises du cadre B du 2148), une colonne seule occupant alors les deux. Un libellé couvre la case et son
	 * montant : posé sur le seul montant, son mot le plus long fixerait la largeur de la colonne, et le cadre B déborderait.
	 *
	 * @param list<string|array{string, list<string>}> $columns Le libellé de chaque colonne, ou un titre et les libellés qu'il regroupe, sans leur unité : chaque montant est en euros
	 */
	protected function getFrameHeader(array $columns): string {

		$groups = array_filter($columns, fn($column) => is_array($column));
		$rowspan = ($groups === []) ? '' : ' rowspan="2"';

		$h = '<thead>';
			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-title"'.$rowspan.'></th>';
				foreach($columns as $column) {
					if(is_array($column)) {
						$h .= '<th class="vat-cerfa-title text-center" colspan="'.(2 * count($column[1])).'">'.$column[0].'</th>';
					} else {
						$h .= '<th class="vat-cerfa-title text-center" colspan="2"'.$rowspan.'>'.s("{value} (€)", $column).'</th>';
					}
				}
			$h .= '</tr>';
			if($groups !== []) {
				$h .= '<tr>';
					foreach($groups as [, $labels]) {
						foreach($labels as $label) {
							$h .= '<th class="vat-cerfa-title text-center" colspan="2">'.s("{value} (€)", $label).'</th>';
						}
					}
				$h .= '</tr>';
			}
		$h .= '</thead>';

		return $h;

	}

	/**
	 * Un montant derrière sa case, et sous une liasse déposée sa valeur d'aujourd'hui quand elle a changé.
	 */
	protected function getFrameCell(\financialYear\FinancialYear $eFinancialYear, string $code, int $value): string {
		return '<td class="vat-cerfa-identifier">'.self::getCode($code).'</td><td class="vat-cerfa-input text-end">'.$this->getCase($value).$this->getCaseToday($eFinancialYear, $code).'</td>';
	}

	/**
	 * Une cellule qui se saisit sur place, comme une provision de la 2139-E (ProvisionUi::getCows()) : vide, elle vaut
	 * zéro sans rien réclamer.
	 *
	 * @param int $value Le montant de la cellule, que la saisie compose parfois avec la comptabilité
	 */
	protected function getEnteredCell(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $case, int $value, bool $isWritable): string {

		$isEntered = ($case['value'] !== NULL);
		$view = $isEntered ? $this->getCaseOrZero($value) : $this->getCase($value);

		if($isWritable === FALSE) {
			return '<td class="vat-cerfa-input text-end">'.$view.$this->getCaseToday($eFinancialYear, $code).'</td>';
		}

		$form = new \util\FormUi();

		$cell = \main\QuickInlineUi::get(
			'tax-return-box-'.$code,
			\main\QuickInlineUi::open($view),
			ResultUi::urlUpdateCase($eStructure, $eFinancialYear),
			['code' => $code],
			$form->inputGroup(
				$form->number('value', $case['value'], ['min' => 0]).
				$form->unit('€'),
				['class' => 'tax-return-amount']
			)
		);

		return '<td class="vat-cerfa-input text-end'.($isEntered ? '' : ' tax-return-optional').'">'.$cell.$this->getCaseToday($eFinancialYear, $code).'</td>';

	}

	/**
	 * Les en-têtes des tableaux, sans leur unité (getFrameHeader()), que la carte d'une liasse déposée et les contrôles
	 * reprennent pour nommer la colonne d'une case (getColumnLabels()).
	 */
	protected function getSalesColumns(): array {

		return [
			s("France"),
			s("Exportation"),
			s("Total"),
		];

	}

	protected function getFixedAssetsIncreasesColumns(): array {

		return [
			s("Valeur brute au début de l'exercice"),
			s("Augmentations consécutives à une réévaluation de l'exercice"),
			s("Acquisitions, créations, apports et virements de poste à poste"),
		];

	}

	protected function getFixedAssetsDecreasesColumns(): array {

		return [
			s("Diminutions par virements de poste à poste"),
			s("Diminutions par sorties de l'actif ou mises hors service"),
			s("Valeur brute à la fin de l'exercice"),
			s("Réévaluation légale, valeur d'origine en fin d'exercice"),
		];

	}

	protected function getAmortizationsColumns(): array {

		return [
			s("Amortissements au début de l'exercice"),
			s("Dotations de l'exercice"),
			s("Diminutions sur les éléments sortis de l'actif et reprises"),
			s("Amortissements à la fin de l'exercice"),
		];

	}

	protected function getExcessColumns(): array {

		return [
			[s("Dotations"), [s("Différentiel de durée et autres"), s("Mode dégressif"), s("Amortissement fiscal exceptionnel")]],
			[s("Reprises"), [s("Différentiel de durée et autres"), s("Mode dégressif"), s("Amortissement fiscal exceptionnel")]],
			s("Mouvement net à la fin de l'exercice"),
		];

	}

	protected function getProvisionsColumns(): array {

		return [
			s("Montant au début de l'exercice"),
			s("Dotations de l'exercice"),
			s("Reprises de l'exercice"),
			s("Montant à la fin de l'exercice"),
		];

	}

	protected function getReceivablesColumns(): array {

		return [
			s("Montant brut"),
			s("À un an au plus"),
			s("À plus d'un an"),
		];

	}

	protected function getDebtsColumns(): array {

		return [
			s("Montant brut"),
			s("À un an au plus"),
			s("À plus d'un an et cinq ans au plus"),
			s("À plus de cinq ans"),
		];

	}

	/**
	 * Les lignes du 2147 : type, libellé, cases de la ligne dans l'ordre de Form2143_2026Lib::FIXED_ASSETS et, pour une
	 * ligne, sa case brute au 2144.
	 */
	protected function getFixedAssetsRows(): array {

		return [
			['section', s("Immobilisations incorporelles")],
			['line', s("Frais d'établissement"), Form2143_2026Lib::FIXED_ASSETS['AB'], 'AB'],
			['line', s("Autres postes d'immobilisations incorporelles"), Form2143_2026Lib::FIXED_ASSETS['AD'], 'AD'],
			['line', s("Avances et acomptes"), Form2143_2026Lib::FIXED_ASSETS['AF'], 'AF'],
			['section', s("Immobilisations corporelles")],
			['line', s("Terrains"), Form2143_2026Lib::FIXED_ASSETS['AH'], 'AH'],
			['line', s("Aménagements fonciers"), Form2143_2026Lib::FIXED_ASSETS['AJ'], 'AJ'],
			['line', s("Améliorations du fonds"), Form2143_2026Lib::FIXED_ASSETS['AL'], 'AL'],
			['line', s("Constructions"), Form2143_2026Lib::FIXED_ASSETS['AN'], 'AN'],
			['line', s("Installations techniques, matériel et outillage"), Form2143_2026Lib::FIXED_ASSETS['AP'], 'AP'],
			['line', s("Autres immobilisations corporelles"), Form2143_2026Lib::FIXED_ASSETS['AR'], 'AR'],
			['line', s("Animaux reproducteurs"), Form2143_2026Lib::FIXED_ASSETS['AT'], 'AT'],
			['line', s("Animaux de service"), Form2143_2026Lib::FIXED_ASSETS['AV'], 'AV'],
			['line', s("Plantations pérennes et autres végétaux immobilisés"), Form2143_2026Lib::FIXED_ASSETS['AX'], 'AX'],
			['line', s("Immobilisations corporelles en cours"), Form2143_2026Lib::FIXED_ASSETS['AZ'], 'AZ'],
			['line', s("Avances et acomptes"), Form2143_2026Lib::FIXED_ASSETS['BB'], 'BB'],
			['tangible', s("Total des immobilisations corporelles (IV)"), Form2143_2026Lib::FIXED_ASSETS_TANGIBLE_TOTAL],
			['section', s("Immobilisations financières")],
			['line', s("Participations et créances rattachées"), Form2143_2026Lib::FIXED_ASSETS['BD'], 'BD'],
			['line', s("Prêts"), Form2143_2026Lib::FIXED_ASSETS['BF'], 'BF'],
			['line', s("Autres immobilisations financières"), Form2143_2026Lib::FIXED_ASSETS['BH'], 'BH'],
			['total', s("Total général (I + II + III + IV + V + VI + VII)"), Form2143_2026Lib::FIXED_ASSETS_TOTAL],
		];

	}

	/**
	 * Les lignes du cadre A du 2148 : type, libellé et cases.
	 */
	protected function getAmortizationsRows(): array {

		return [
			['section', s("Immobilisations incorporelles")],
			['line', s("Frais d'établissement"), Form2143_2026Lib::AMORTIZATIONS[Form2143_2026Lib::ESTABLISHMENT]],
			['line', s("Fonds agricole"), Form2143_2026Lib::AMORTIZATIONS[Form2143_2026Lib::FUND]],
			['total', s("Total I"), Form2143_2026Lib::AMORTIZATIONS_SUBTOTAL_CODES['8A']],
			['total', s("Autres immobilisations incorporelles (total II)"), Form2143_2026Lib::AMORTIZATIONS[ProvisionLib::INTANGIBLE]],
			['section', s("Immobilisations corporelles")],
			['line', s("Terrains"), Form2143_2026Lib::AMORTIZATIONS[ProvisionLib::LAND]],
			['line', s("Aménagements fonciers"), Form2143_2026Lib::AMORTIZATIONS[Form2143_2026Lib::LAND_DEVELOPMENT]],
			['line', s("Constructions"), Form2143_2026Lib::AMORTIZATIONS[ProvisionLib::BUILDINGS]],
			['line', s("Installations techniques, matériel et outillage"), Form2143_2026Lib::AMORTIZATIONS[ProvisionLib::TECHNICAL]],
			['line', s("Autres immobilisations corporelles"), Form2143_2026Lib::AMORTIZATIONS[ProvisionLib::OTHER_TANGIBLE]],
			['line', s("Animaux reproducteurs"), Form2143_2026Lib::AMORTIZATIONS[Form2143_2026Lib::BREEDING]],
			['line', s("Animaux de service"), Form2143_2026Lib::AMORTIZATIONS[Form2143_2026Lib::SERVICE]],
			['line', s("Plantations pérennes et autres végétaux immobilisés"), Form2143_2026Lib::AMORTIZATIONS[Form2143_2026Lib::PLANTATIONS]],
			['total', s("Total III"), Form2143_2026Lib::AMORTIZATIONS_SUBTOTAL_CODES['QP']],
			['total', s("Total général (I + II + III)"), Form2143_2026Lib::AMORTIZATIONS_TOTAL],
		];

	}

	/**
	 * Les lignes du cadre B du 2148 : type, libellé et cases, NULL pour une colonne que la ligne n'a pas.
	 */
	protected function getExcessRows(): array {

		return [
			['section', s("Immobilisations incorporelles")],
			['line', s("Frais d'établissement"), Form2143_2026Lib::EXCESS[Form2143_2026Lib::ESTABLISHMENT]],
			['line', s("Fonds agricole"), Form2143_2026Lib::EXCESS[Form2143_2026Lib::FUND]],
			['total', s("Total I"), Form2143_2026Lib::EXCESS_SUBTOTAL_CODES['8E']],
			['total', s("Autres immobilisations incorporelles (total II)"), Form2143_2026Lib::EXCESS[ProvisionLib::INTANGIBLE]],
			['section', s("Immobilisations corporelles")],
			['line', s("Terrains"), Form2143_2026Lib::EXCESS[ProvisionLib::LAND]],
			['line', s("Aménagements fonciers"), Form2143_2026Lib::EXCESS[Form2143_2026Lib::LAND_DEVELOPMENT]],
			['line', s("Constructions"), Form2143_2026Lib::EXCESS[ProvisionLib::BUILDINGS]],
			['line', s("Installations techniques"), Form2143_2026Lib::EXCESS[ProvisionLib::TECHNICAL]],
			['line', s("Autres immobilisations corporelles"), Form2143_2026Lib::EXCESS[ProvisionLib::OTHER_TANGIBLE]],
			['line', s("Animaux reproducteurs"), Form2143_2026Lib::EXCESS[Form2143_2026Lib::BREEDING]],
			['line', s("Animaux de service"), Form2143_2026Lib::EXCESS[Form2143_2026Lib::SERVICE]],
			['line', s("Plantations pérennes et autres végétaux"), Form2143_2026Lib::EXCESS[Form2143_2026Lib::PLANTATIONS]],
			['total', s("Total III"), Form2143_2026Lib::EXCESS_SUBTOTAL_CODES['2148-G6']],
			['total', s("Frais d'acquisition de titres de participation"), Form2143_2026Lib::EXCESS[Form2143_2026Lib::PARTICIPATION_COSTS]],
			['total', s("Total général"), Form2143_2026Lib::EXCESS_TOTAL],
		];

	}

	/**
	 * Les totaux des amortissements dérogatoires que le Cerfa ne ventile pas par nature de bien.
	 */
	protected function getExcessUnventilatedLabels(): array {

		return array_combine(Form2143_2026Lib::EXCESS_UNVENTILATED, [
			s("Total des dotations"),
			s("Total des reprises"),
			s("Mouvement net"),
		]);

	}

	protected function getLoanCostsLabels(): array {

		return array_combine(Form2143_2026Lib::LOAN_COSTS, [
			s("Dotations de l'exercice aux frais d'émission d'emprunt"),
			s("Montant net des frais d'émission d'emprunt à la fin de l'exercice"),
		]);

	}

	/**
	 * Les lignes du 2149 : type, libellé, puis la clé de la ligne dans Form2143_2026Lib::PROVISIONS ou les cases d'un
	 * total.
	 */
	protected function getProvisionsRows(): array {

		return [
			['section', s("Provisions réglementées")],
			['line', s("Provisions pour investissements"), Form2143_2026Lib::INVESTMENT],
			['line', s("Amortissements dérogatoires"), ProvisionLib::EXCESS],
			['line', s("Provision pour augmentation de la valeur des stocks de vaches laitières et allaitantes"), ProvisionLib::COWS],
			['line', s("Autres provisions réglementées"), ProvisionLib::REGULATED],
			['total', s("Total I"), Form2143_2026Lib::PROVISIONS_SUBTOTAL_CODES['2E']],
			['section', s("Provisions pour risques et charges")],
			['line', s("Provisions pour litiges"), Form2143_2026Lib::LITIGATION],
			['line', s("Provisions pour garanties données aux clients"), Form2143_2026Lib::GUARANTEES],
			['line', s("Provisions pour pertes sur marchés à terme"), Form2143_2026Lib::FORWARD_MARKETS],
			['line', s("Provisions pour amendes et pénalités"), Form2143_2026Lib::FINES],
			['line', s("Provisions pour pertes de change"), Form2143_2026Lib::EXCHANGE_LOSSES],
			['line', s("Provisions pour pensions et obligations similaires"), Form2143_2026Lib::PENSIONS],
			['line', s("Provisions pour impôts"), Form2143_2026Lib::TAXES],
			['line', s("Provisions pour renouvellement des immobilisations"), Form2143_2026Lib::RENEWAL],
			['line', s("Provisions pour gros entretiens et grandes révisions"), Form2143_2026Lib::MAINTENANCE],
			['line', s("Provisions pour charges sociales et fiscales sur congés à payer"), Form2143_2026Lib::PAID_LEAVE],
			['line', s("Autres provisions pour risques et charges"), ProvisionLib::RISKS],
			['total', s("Total II"), Form2143_2026Lib::PROVISIONS_SUBTOTAL_CODES['3Z']],
			['section', s("Provisions pour dépréciation")],
			['line', s("Sur immobilisations incorporelles"), Form2143_2026Lib::DEPRECIATION_INTANGIBLE],
			['line', s("Sur immobilisations corporelles"), Form2143_2026Lib::DEPRECIATION_TANGIBLE],
			['line', s("Sur immobilisations financières"), Form2143_2026Lib::DEPRECIATION_FINANCIAL],
			['line', s("Sur stocks et en-cours"), ProvisionLib::STOCKS],
			['line', s("Sur comptes clients"), ProvisionLib::CUSTOMERS],
			['line', s("Autres provisions pour dépréciations"), ProvisionLib::OTHERS],
			['total', s("Total III"), Form2143_2026Lib::PROVISIONS_SUBTOTAL_CODES['4Z']],
			['total', s("Total général (I + II + III)"), Form2143_2026Lib::PROVISIONS_TOTAL],
		];

	}

	/**
	 * Les lignes du cadre A de la 2150 : type, libellé et, pour une ligne, sa case du brut.
	 */
	protected function getReceivablesRows(): array {

		return [
			['section', s("De l'actif immobilisé")],
			['line', s("Créances rattachées à des participations"), '6A'],
			['line', s("Prêts"), '6D'],
			['line', s("Autres immobilisations financières"), '6G'],
			['section', s("De l'actif circulant")],
			['line', s("Clients douteux ou litigieux"), '6J'],
			['line', s("Autres créances clients"), '6K'],
			['line', s("Personnel et comptes rattachés"), '6L'],
			['line', s("Mutualité sociale agricole et autres organismes sociaux"), '6M'],
			['line', s("État et autres collectivités publiques, taxe sur la valeur ajoutée"), '6N'],
			['line', s("État et autres collectivités publiques, autres impôts, taxes et versements assimilés"), '6O'],
			['line', s("État et autres collectivités publiques, divers"), '6P'],
			['line', s("Groupe, communauté d'exploitation et associés"), '6Q'],
			['line', s("Débiteurs divers"), '6R'],
			['line', s("Charges constatées d'avance"), '6S'],
			['total', s("Totaux")],
		];

	}

	/**
	 * Les lignes du cadre B de la 2150 : type, libellé et, pour une ligne, sa case du brut.
	 */
	protected function getDebtsRows(): array {

		return [
			['line', s("Emprunts obligataires convertibles"), 'VA'],
			['line', s("Autres emprunts obligataires"), 'VB'],
			['line', s("Emprunts et dettes auprès des établissements de crédit, à 1 an maximum à l'origine"), 'VC'],
			['line', s("Emprunts et dettes auprès des établissements de crédit, à plus de 1 an à l'origine"), 'VD'],
			['line', s("Emprunts et dettes financières divers"), 'VE'],
			['line', s("Fournisseurs et comptes rattachés"), 'VF'],
			['line', s("Personnel et comptes rattachés"), 'VG'],
			['line', s("Mutualité sociale agricole et autres organismes sociaux"), 'VH'],
			['line', s("État et autres collectivités publiques, taxe sur la valeur ajoutée"), 'VJ'],
			['line', s("État et autres collectivités publiques, autres impôts, taxes et assimilés"), 'VK'],
			['line', s("Dettes sur immobilisations et comptes rattachés"), 'VL'],
			['line', s("Groupe, communauté d'exploitation et associés"), 'VM'],
			['line', s("Autres dettes"), 'VN'],
			['line', s("Produits constatés d'avance"), 'VP'],
			['total', s("Totaux")],
		];

	}

	/**
	 * Les renvois du cadre A : type (calculé ou saisi), libellé et case.
	 */
	protected function getReceivablesNotesRows(): array {

		return [
			['computed', s("Prêts accordés en cours d'exercice"), Form2143_2026Lib::DEBTS_LOANS_GRANTED],
			['computed', s("Remboursements obtenus en cours d'exercice"), Form2143_2026Lib::DEBTS_LOANS_RECOVERED],
			['entry', s("Prêts et avances consentis aux associés (personnes physiques)"), Form2143_2026Lib::DEBTS_ASSOCIATES[0]],
		];

	}

	/**
	 * Les renvois du cadre B : type (calculé ou saisi), libellé et case.
	 */
	protected function getDebtsNotesRows(): array {

		return [
			['computed', s("Emprunts souscrits en cours d'exercice"), Form2143_2026Lib::DEBTS_BORROWED],
			['computed', s("Emprunts remboursés en cours d'exercice"), Form2143_2026Lib::DEBTS_REPAID],
			['entry', s("Montant des divers emprunts et dettes contractés auprès des associés personnes physiques"), Form2143_2026Lib::DEBTS_ASSOCIATES[1]],
		];

	}

	protected function getDebtsNotesLabels2144(): array {

		return [
			Form2143_2026Lib::RECEIVABLES_FIXED_SHORT => s("Part à moins d'un an des immobilisations financières nettes"),
			Form2143_2026Lib::RECEIVABLES_LONG => s("Part à plus d'un an des créances"),
		];

	}

	protected function getDebtsNotesLabels2145(): array {

		return [
			Form2143_2026Lib::DEBTS_SHORT => s("Dettes et produits constatés d'avance à moins d'un an"),
			Form2143_2026Lib::DEBTS_LONG => s("Dettes et produits constatés d'avance à plus d'un an"),
		];

	}

	/**
	 * Les lignes 14 à 21 du 2152, libellés du Cerfa. La ligne 20 se retranche : l'imprimé le marque d'un signe, l'écran le dit dans son libellé.
	 *
	 * @return array<int, string>
	 */
	public function getDisposalLinesLabels(): array {

		return [
			14 => s("Fraction résiduelle de la provision spéciale de réévaluation afférente aux éléments cédés"),
			15 => s("Amortissements irrégulièrement différés se rapportant aux éléments cédés"),
			16 => s("Amortissements afférents aux éléments cédés mais exclus des charges déductibles par une disposition légale"),
			17 => s("Amortissements non pratiqués en comptabilité et correspondant à la déduction fiscale pour investissement ou aléas effectivement utilisée"),
			19 => s("Provisions pour dépréciation du portefeuille devenues sans objet au cours de l'exercice"),
			20 => s("Dotations de l'exercice aux comptes de provisions pour dépréciation du portefeuille, à retrancher"),
			21 => s("Divers (détail à donner sur une note annexe)"),
		];

	}

	/**
	 * La ligne 22 du 2152, que la carte des écritures changées nomme aussi.
	 */
	public function getDisposalNetLabel(): string {
		return s("Plus ou moins-value nette à court terme (A), et à long terme sur éléments autres que terrains et immeubles assimilés (C)");
	}

	protected function getProvisionMovementsLabels(): array {

		return [
			'5B' => s("Dotations d'exploitation"),
			'5C' => s("Reprises d'exploitation"),
			'5D' => s("Dotations financières"),
			'5E' => s("Reprises financières"),
			'5F' => s("Dotations exceptionnelles"),
			'5G' => s("Reprises exceptionnelles"),
		];

	}

	/**
	 * Les cases que getSales() ajoute aux totaux du 2146 : la France, l'exportation saisie et leurs totaux.
	 */
	protected function getSalesCodes(): array {
		return array_merge(Form2143_2026Lib::SALES_TOTAL, array_keys(Form2143_2026Lib::SALES), ...array_values(Form2143_2026Lib::SALES));
	}

	/**
	 * Les cases et les saisies de la 2150 ; ses renvois sur le 2144 et le 2145 restent à leur feuillet.
	 */
	protected function getDebtCodes(): array {
		return array_merge(
			Form2143_2026Lib::RECEIVABLES, Form2143_2026Lib::RECEIVABLES_TOTAL, Form2143_2026Lib::RECEIVABLES_ENTRIES, array_column($this->getReceivablesNotesRows(), 2),
			Form2143_2026Lib::DEBTS, Form2143_2026Lib::DEBTS_TOTAL, Form2143_2026Lib::DEBTS_ENTRIES, array_column($this->getDebtsNotesRows(), 2),
			...array_values(Form2143_2026Lib::RECEIVABLES_FIXED)
		);
	}

	protected function getFixedAssetCodes(): array {
		return array_merge(Form2143_2026Lib::FIXED_ASSETS_REVALUATIONS, Form2143_2026Lib::FIXED_ASSETS_TRANSFERS, ...array_column($this->getFixedAssetsRows(), 2));
	}

	protected function getProvisionCodes(): array {
		return array_merge(Form2143_2026Lib::PROVISIONS_ENTRIES, array_keys($this->getProvisionMovementsLabels()), Form2143_2026Lib::PROVISIONS_TOTAL, ...array_values(Form2143_2026Lib::PROVISIONS), ...array_values(Form2143_2026Lib::PROVISIONS_SUBTOTAL_CODES));
	}

	protected function getAmortizationCodes(): array {
		return array_filter(array_merge(Form2143_2026Lib::EXCESS_UNVENTILATED, Form2143_2026Lib::LOAN_COSTS, ...array_column($this->getAmortizationsRows(), 2), ...array_column($this->getExcessRows(), 2)));
	}

	/**
	 * Les ventes du 2146, que getSales() montre à leurs trois colonnes, au-dessus du reste des produits d'exploitation.
	 */
	protected function getSalesRows(): array {

		return [
			['line', s("Ventes d'origine végétale"), 'FC'],
			['line', s("Ventes d'origine animale"), 'FF'],
			['line', s("Ventes de produits transformés"), 'FI'],
			['line', s("Ventes d'animaux"), 'FL'],
			['line', s("Autres productions vendues"), 'FO'],
			['total', s("Montant net du chiffre d'affaires"), 'FR'],
		];

	}

	/**
	 * Le 2146 à sa colonne du total, sous les ventes de getSalesRows().
	 */
	protected function getResultRows(): array {

		return [
			['line', s("Variation d'inventaire, animaux reproducteurs immobilisés"), 'FS'],
			['line', s("Variation d'inventaire de la production stockée"), 'FT'],
			['line', s("Production immobilisée"), 'FU'],
			['line', s("Production autoconsommée"), 'FV'],
			['line', s("Indemnités et subventions d'exploitation"), 'FW'],
			['line', s("Reprises sur provisions et amortissements"), 'FX'],
			['line', s("Autres produits"), 'GZ'],
			['total', s("Total des produits d'exploitation (I)"), 'FY'],
			['chapter', s("Charges d'exploitation")],
			['line', s("Achats de marchandises et d'approvisionnements (y compris droits de douane)"), 'FZ'],
			['line', s("Variation de stock (marchandises et approvisionnements)"), 'GA'],
			['line', s("Achats d'animaux (y compris droits de douane)"), 'GB'],
			['line', s("Autres achats et charges externes"), 'GC'],
			['line', s("Impôts, taxes et versements assimilés"), 'GD'],
			['line', s("Rémunérations"), 'GE'],
			['line', s("Cotisations sociales personnelles de l'exploitant"), 'GF'],
			['toFill', s("dont cotisations obligatoires hors CSG/CRDS"), '2143-GZ1'],
			['toFill', s("dont cotisations facultatives Madelin"), '2143-GZ2'],
			['toFill', s("dont cotisations facultatives aux nouveaux plans d'épargne retraite"), '2143-GZ3'],
			['line', s("Autres charges sociales"), Form2143_2026Lib::OTHER_SOCIAL_CHARGES],
			['section', s("Dotations d'exploitation")],
			['line', s("Sur immobilisations, dotations aux amortissements"), 'GH'],
			['toFill', s("dont amortissement du fonds en application de l'article 39, 1-2°, al. 3"), '2143-GG'],
			['line', s("Sur immobilisations, dotations aux provisions"), 'GI'],
			['line', s("Sur actif circulant, dotations aux provisions"), 'GJ'],
			['line', s("Pour risques et charges, dotations aux provisions"), 'GK'],
			['line', s("Autres charges"), 'GL'],
			['total', s("Total des charges d'exploitation (II)"), 'GM'],
			['total', s("Résultat d'exploitation (I − II)"), 'GN'],
			['chapter', s("Produits financiers")],
			['line', s("Produits financiers de participations"), 'GO'],
			['line', s("Produits d'autres valeurs mobilières et créances de l'actif immobilisé"), 'GP'],
			['line', s("Autres intérêts, produits assimilés et différences positives de change"), 'GQ'],
			['line', s("Reprises sur provisions"), 'GR'],
			['line', s("Produits nets sur cessions de valeurs mobilières de placement"), 'GS'],
			['total', s("Total des produits financiers (IV)"), 'GT'],
			['chapter', s("Charges financières")],
			['line', s("Dotations financières aux amortissements et provisions"), 'GU'],
			['line', s("Intérêts, charges assimilées et différences négatives de change"), 'GV'],
			['line', s("Charges nettes sur cessions de valeurs mobilières de placement"), 'GW'],
			['total', s("Total des charges financières (V)"), 'GX'],
			['total', s("Résultat financier (IV − V)"), 'GY'],
		];

	}

	protected function getResultFollowingRows(): array {

		return [
			['line', s("Produits exceptionnels (VII)"), 'HE'],
			['line', s("Charges exceptionnelles (VIII)"), 'HJ'],
			['total', s("Résultat exceptionnel (VII − VIII)"), 'HK'],
			['line', s("Participation des salariés aux résultats de l'entreprise (X)"), 'HL'],
			['total', s("Total des produits (I + IV + VII)"), 'HM'],
			['total', s("Total des charges (II + V + VIII + X)"), 'HN'],
			['total', s("Bénéfice ou perte (total des produits − total des charges)"), 'HO'],
		];

	}

	/**
	 * Les renvois du 2146-bis, chacun détaillant une ligne du 2146 (Form2143_2026Lib::PART_LINES).
	 */
	protected function getNotesRows(): array {

		return [
			['part', s("dont produit de cessions d'animaux reproducteurs"), 'HP'],
			['toFill', s("dont opérations de nature commerciale ou non commerciale"), '2143-HT'],
			['part', s("dont remboursement forfaitaire de TVA"), 'HR'],
			['part', s("dont quotes-parts de bénéfice sur opérations faites en commun"), 'HS'],
			['toFill', s("dont produits d'exploitation afférents à des exercices antérieurs"), '2143-HU'],
			['part', s("dont valeur comptable des animaux reproducteurs cédés"), 'HQ'],
			['part', s("dont rémunérations du travail de (ou des) l'exploitant(s)"), 'HV'],
			['part', s("dont quotes-parts de pertes sur opérations faites en commun"), 'HW'],
			['toFill', s("dont charges d'exploitation afférentes à des exercices antérieurs"), '2143-HX'],
			['part', s("dont différences positives de change"), 'HY'],
			['part', s("dont différences négatives de change"), 'HZ'],
		];

	}

	/**
	 * Les sections I à IV de la 2151.
	 */
	protected function getFiscalResultRows(): array {

		return [
			['chapter', s("I. Réintégrations")],
			['line', s("Bénéfice comptable de l'exercice"), 'WA'],
			['section', s("Charges non admises en déduction du résultat fiscal")],
			['line', s("Rémunération du travail de l'exploitant ou des associés de sociétés soumises à l'impôt sur le revenu"), 'WB'],
			['line', s("Avantages personnels non déductibles (sauf amortissements à porter ligne ci-dessous)"), 'WD'],
			['line', s("Amortissements et charges concernant les animaux reproducteurs et de service non fiscalement immobilisables"), 'WE'],
			['line', s("Amortissements excédentaires (art. 39-4 du CGI) et autres amortissements non déductibles"), 'WF'],
			['line', s("Autres charges et dépenses somptuaires visées à l'art. 39-4 du CGI"), 'WG'],
			['line', s("Intérêts excédentaires des comptes courants d'associés"), 'WI'],
			['line', s("Provisions et charges à payer non déductibles (cf. tableau n° 2151 bis, cadre II)"), 'WJ'],
			['line', s("Amendes et pénalités"), 'WK'],
			['line', s("Quote-part dans les bénéfices réalisés par une société de personnes ou un GIE"), 'WL'],
			['line', s("Moins-values nettes à long terme"), 'WM'],
			['line', s("Fraction imposable des plus-values nettes à court terme réalisées au cours d'exercices antérieurs"), 'WN'],
			['line', s("Réintégrations diverses (à détailler sur feuillet séparé, dont réintégrations prévues à l'article 155 du CGI et déductions pour investissement ou aléas à réintégrer)"), 'WO'],
			['total', s("Total I"), 'WP'],
			['chapter', s("II. Déductions")],
			['line', s("Perte comptable de l'exercice"), 'WQ'],
			['line', s("Quote-part dans les pertes subies par une société de personnes ou un GIE"), 'WR'],
			['line', s("Provisions et charges à payer non déductibles, antérieurement taxées, et réintégrées dans les résultats comptables de l'exercice (cf. tableau n° 2151, cadre II)"), 'WS'],
			['section', s("Régimes d'imposition particuliers et impositions différées")],
			['line', s("Plus-values nettes à long terme imposées au taux de 12,8 %"), 'WT'],
			['line', s("Plus-values nettes à long terme imputées sur les moins-values nettes à long terme antérieures"), 'WU'],
			['line', s("Plus-values nettes à long terme imputées sur les déficits antérieurs"), 'WV'],
			['line', s("Plus-values nettes à long terme exonérées d'impôt sur le revenu (à détailler sur feuillet séparé)"), 'A2'],
			['line', s("Fractions des plus-values nettes à court terme de l'exercice dont l'imposition est différée"), 'WX'],
			['line', s("Régime particulier applicable dans les départements d'outre-mer"), 'WY'],
			['line', s("Zone franche DOM"), 'KB1'],
			['line', s("Divers (à détailler sur feuillet séparé)"), 'WZ'],
			['part', s("dont déduction exceptionnelle en faveur de l'investissement (art. 39 decies du CGI)"), 'A5'],
			['total', s("Total II"), 'XA'],
			['chapter', s("III. Résultat fiscal")],
			['total', s("Bénéfice (I moins II)"), 'XB'],
			['total', s("Déficit (II moins I)"), 'XC'],
			['chapter', s("IV. Corrections du résultat fiscal")],
			['line', s("Abattement des agriculteurs ayant perçu la dotation aux jeunes agriculteurs ou bénéficiant de prêts à moyen terme spéciaux"), 'XJ'],
			['line', s("Déduction pour épargne de précaution (art. 73 du CGI)"), 'XP'],
		];

	}

	/**
	 * Le cadre I de la 2151-bis.
	 */
	protected function getFiscalDeficitsRows(): array {

		return [
			['line', s("Déficits restant à reporter au titre de l'exercice précédent"), 'UL'],
			['line', s("Déficits imputés"), 'UM'],
			['total', s("Déficits restant à reporter"), 'UN'],
		];

	}

	/**
	 * La 2151-ter, dans l'ordre du Cerfa. Les cases des superficies se saisissent en hectares et ares, celle du taux en
	 * pourcentage.
	 */
	protected function getDetailsRows(): array {

		return [
			['chapter', s("A. Engagements")],
			['line', s("Engagements de crédit-bail mobilier"), 'ZA'],
			['line', s("Engagements de crédit-bail immobilier"), 'ZB'],
			['line', s("Effets portés à l'escompte et non échus"), 'ZC'],
			['chapter', s("Détail des postes")],
			['section', s("B. Achats de marchandises et d'approvisionnements")],
			['line', s("Engrais et amendements"), 'ZD'],
			['line', s("Semences et plants"), 'ZE'],
			['line', s("Produits de défense des végétaux"), 'ZF'],
			['line', s("Aliments du bétail"), 'ZG'],
			['line', s("Produits de défense des animaux"), 'ZH'],
			['line', s("Combustibles, carburants et lubrifiants"), 'ZI'],
			['line', s("Autres comptes"), 'ZJ'],
			['total', s("Total du poste correspondant à la ligne FZ du tableau n° 2146"), 'ZK'],
			['section', s("C. Autres achats et charges externes")],
			['line', s("Sous-traitance"), 'ZL'],
			['line', s("Redevances de crédit-bail mobilier"), 'ZM'],
			['line', s("Redevances de crédit-bail immobilier"), 'ZN'],
			['line', s("Fermages et assimilés et charges locatives du foncier"), 'ZO'],
			['line', s("Autres locations, autres charges locatives et de copropriété"), 'ZP'],
			['line', s("Personnel extérieur à l'entreprise"), 'ZQ'],
			['line', s("Rémunérations d'intermédiaires et honoraires (hors rétrocessions)"), 'ZR'],
			['line', s("Publicité, publications, relations publiques"), 'ZS'],
			['line', s("Autres comptes"), 'ZT'],
			['total', s("Total du poste correspondant à la ligne GC du tableau n° 2146"), 'ZU'],
			['section', s("D. Impôts et taxes")],
			['line', s("Taxes foncières"), 'ZV'],
			['line', s("Autres impôts, taxes et versements assimilés"), 'ZW'],
			['total', s("Total du compte correspondant à la ligne GD du tableau n° 2146"), 'ZX'],
			['chapter', s("E. TVA")],
			['line', s("Montant de la TVA collectée"), 'ZY'],
			['section', s("Les exploitants qui tiennent leur comptabilité TVA incluse indiquent ci-dessous")],
			['line', s("Montant de la TVA déductible sur biens et services (sauf immobilisations)"), 'ZZ'],
			['line', s("Montant de la TVA déductible afférente aux stocks"), 'UP'],
			['chapter', s("F. Divers")],
			['line', s("Montant brut des salaires, cf. dernière déclaration annuelle souscrite au titre des salaires, montant total des bases brutes fiscales"), 'UQ'],
			['line', s("Effectif moyen du personnel"), 'UR'],
			['part', s("dont apprentis"), 'UR1'],
			['part', s("dont handicapés"), 'UR2'],
			['line', s("Taux d'intérêt le plus élevé servi aux associés à raison des sommes mises à la disposition de la société"), 'US'],
			['line', s("En cas de société, nombre d'associés"), 'UY'],
			['section', s("Superficie de l'exploitation")],
			['total', s("Totale"), 'UT'],
			['line', s("En faire-valoir direct"), 'UU'],
			['line', s("Mise à disposition par l'associé"), 'UV'],
			['line', s("En fermage"), 'UW'],
			['line', s("En métayage"), 'UX'],
			['chapter', s("Travailleurs indépendants")],
			['line', s("Sommes à réintégrer pour déterminer le revenu brut social"), 'SA'],
			['line', s("Sommes à déduire pour déterminer le revenu brut social"), 'SB'],
			['line', s("Revenu brut social, si le montant est négatif"), 'SC'],
			['line', s("Revenu brut social, si le montant est positif"), 'SD'],
		];

	}

	/**
	 * Les cases de la 2151-ter, sous le code du formulaire.
	 */
	protected function getDetailsCodes(): array {
		return array_map(fn(string $code) => '2143-'.$code, array_column(array_filter($this->getDetailsRows(), fn(array $row) => count($row) === 3), 2));
	}

	protected function getDetailsRow(string $code): array {

		foreach($this->getDetailsRows() as $row) {
			if(($row[2] ?? NULL) === $code) {
				return $row;
			}
		}

		throw new \Exception('Unknown case '.$code);

	}

	/**
	 * Les cases de la 2151, sous le code du formulaire : celles des sections I à IV, puis celles de la section V.
	 */
	protected function getFiscalCodes(): array {

		$codes = array_column(array_filter($this->getFiscalResultRows(), fn(array $row) => count($row) === 3), 2);

		foreach(Form2143_2026Lib::RESULT_DEDUCTIONS as $deduction => $gain) {
			array_push($codes, $deduction, $gain);
		}

		return array_map(fn(string $code) => '2143-'.$code, $codes);

	}

	/**
	 * Les cases de la 2151-bis, sous le code du formulaire : le cadre I, puis le cadre II et ses totaux.
	 */
	protected function getFiscalFollowingCodes(): array {

		$codes = array_column($this->getFiscalDeficitsRows(), 2);

		foreach(Form2143_2026Lib::RESULT_PROVISIONS as $dotation => $recovery) {
			array_push($codes, $dotation, $recovery);
		}

		array_push($codes, Form2143_2026Lib::RESULT_PROVISIONS_DOTATIONS, Form2143_2026Lib::RESULT_PROVISIONS_RECOVERIES);

		return array_map(fn(string $code) => '2143-'.$code, $codes);

	}

	/**
	 * Le libellé d'une case de la 2151, qui titre le panneau de ses lignes.
	 */
	public function getFiscalLabel(string $code): string {
		return $this->getFiscalRow($code)[1];
	}

	protected function getFiscalRow(string $code): array {

		foreach(array_merge($this->getFiscalResultRows(), $this->getFiscalDeficitsRows()) as $row) {
			if(($row[2] ?? NULL) === $code) {
				return $row;
			}
		}

		throw new \Exception('Unknown case '.$code);

	}

	/**
	 * Les lignes de la section V de la 2151, sous le code de leur déduction.
	 */
	protected function getFiscalDeductionsLabels(): array {

		return [
			'XL' => s("Plus-values à long terme au taux de 12,8 %"),
			'XQ' => s("Plus-values taxées selon les règles prévues pour les particuliers"),
		];

	}

	/**
	 * Les lignes du cadre II de la 2151-bis, sous le code de leur dotation.
	 */
	protected function getFiscalProvisionsRows(): array {

		return [
			['line', s("Indemnités pour congés à payer, charges sociales et fiscales correspondantes (entreprises ayant exercé l'option prévue à l'art. 39-1-1° bis, 2e alinéa du CGI)"), '7D'],
			['section', s("Provisions pour risques et charges")],
			['line', '', '7F'],
			['line', '', '7H'],
			['line', '', '7J'],
			['line', s("Provisions pour dépréciation afférentes aux animaux reproducteurs et de service"), '7L'],
			['section', s("Autres provisions pour dépréciation")],
			['line', '', '7N'],
			['line', '', '7P'],
			['section', s("Charges à payer")],
			['line', '', '7R'],
			['line', '', '7T'],
			['line', '', '7V'],
			['line', '', '7X'],
		];

	}

}
?>
