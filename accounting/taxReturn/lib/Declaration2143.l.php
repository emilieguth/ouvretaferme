<?php
namespace taxReturn;

/**
 * Le 2143-SD, pages 1 et 2, de la 2143 : l'identification du cadre A, la récapitulation des éléments d'imposition du
 * cadre B, la comptabilité et ses intervenants, le cadre D des frais généraux et le cadre E. Le cadre C, la
 * répartition entre les associés, est celui de ShareLib, sur les bases que donne getShareBases().
 *
 * La page suit celle de la 2139 (DeclarationLib), dont elle reprend les formules, et ne s'en écarte que là où le
 * formulaire le fait (réponses du 31/10/2026, lot-2143/brief.md) :
 * - la ligne 1 reporte XB ou XC de la 2151, qui comprend la DEP, et la ligne 3 reporte XJ et XP : la DEP entre donc
 *   dans la colonne 2, g = XB − c − d − e − l ;
 * - la ligne 7 reporte les lignes XM à XR de la 2151, déjà nettes de leurs imputations : la case à 12,80 % vaut XM,
 *   ou WT moins XL tant que la section V est vide, sans retirer A2 une seconde fois ;
 * - m et n se lisent comme à la 2139, sur la section B que la 2151 reprend.
 *
 * Le calcul est pur : il reçoit la 2151, la section B, les soldes et les saisies, et ne lit rien en base
 * (Form2143Declaration.t.php).
 */
class Declaration2143Lib {

	/**
	 * La page d'un exercice.
	 *
	 * @param array $identity Ce que le cadre A lit de la structure et de l'exercice : `name`, `address`, `oldAddress`, `siret`, `startDate`, `endDate`
	 * @param array $result La 2151 (Result2143Lib::compute())
	 * @param array $section La section B de la 2139 sur laquelle la 2151 est calculée (ResultLib::compute())
	 * @param array $balances Le solde de chaque numéro de compte de l'activité agricole, débit moins crédit
	 * @param int $short La plus-value ou moins-value nette à court terme de l'exercice
	 * @param array $entries Les saisies de l'exercice, par code
	 */
	public static function compute(array $identity, array $result, array $section, array $balances, int $short, array $entries): array {

		$cases = [];

		$cases[Form2143_2026Lib::DECLARATION_NAME] = self::precomputed(Form2143_2026Lib::DECLARATION_NAME, $identity['name'], $entries);
		$cases[Form2143_2026Lib::DECLARATION_ADDRESS] = self::precomputed(Form2143_2026Lib::DECLARATION_ADDRESS, $identity['address'], $entries);
		// L'ancienne adresse se recopie de l'adresse figée de l'exercice précédent (TaxReturnLib::getOldAddress())
		$cases[Form2143_2026Lib::DECLARATION_OLD_ADDRESS] = self::getOldAddressCase($identity['oldAddress']);
		$cases[Form2143_2026Lib::DECLARATION_SIRET] = self::precomputed(Form2143_2026Lib::DECLARATION_SIRET, $identity['siret'], $entries);
		$cases[Form2143_2026Lib::DECLARATION_START] = self::precomputed(Form2143_2026Lib::DECLARATION_START, $identity['startDate'], $entries);
		$cases[Form2143_2026Lib::DECLARATION_END] = self::precomputed(Form2143_2026Lib::DECLARATION_END, $identity['endDate'], $entries);

		foreach(Form2143_2026Lib::DECLARATION as $code => [$nature, $kind]) {

			if($nature === ResultLib::ENTRY) {
				$cases[$code] = DeclarationLib::getEnteredCase($kind, $entries[$code] ?? NULL, in_array($code, Form2143_2026Lib::DECLARATION_OPTIONAL, TRUE));
			}

		}

		$resultCases = $result['cases'];

		$cases[Form2143_2026Lib::DECLARATION_RESULT_PROFIT] = self::copied($resultCases[Form2143_2026Lib::RESULT_PROFIT]['value']);
		$cases[Form2143_2026Lib::DECLARATION_RESULT_LOSS] = self::copied($resultCases[Form2143_2026Lib::RESULT_LOSS]['value']);

		$cases[Form2143_2026Lib::DECLARATION_INCOME_NET] = self::copied(DeclarationLib::getIncomeNet(
			$cases[Form2143_2026Lib::DECLARATION_INCOME_GROSS]['value'],
			$cases[Form2143_2026Lib::DECLARATION_INCOME_COSTS]['value']
		));

		$cases[Form2143_2026Lib::DECLARATION_YOUNG_FARMER] = self::copied($resultCases[Form2143_2026Lib::RESULT_YOUNG_FARMER]['value']);
		$cases[Form2143_2026Lib::DECLARATION_DEP] = self::copied($resultCases[Form2143_2026Lib::RESULT_DEP]['value']);

		$profit = (int)$cases[Form2143_2026Lib::DECLARATION_RESULT_PROFIT]['value'];
		$loss = (int)$cases[Form2143_2026Lib::DECLARATION_RESULT_LOSS]['value']
			+ (int)$cases[Form2143_2026Lib::DECLARATION_INCOME_NET]['value']
			+ (int)$cases[Form2143_2026Lib::DECLARATION_INCOME_TAXED]['value']
			+ (int)$cases[Form2143_2026Lib::DECLARATION_YOUNG_FARMER]['value']
			+ (int)$cases[Form2143_2026Lib::DECLARATION_DEP]['value'];

		$cases[Form2143_2026Lib::DECLARATION_TOTAL_PROFIT] = self::precomputed(Form2143_2026Lib::DECLARATION_TOTAL_PROFIT, ($profit === 0) ? NULL : $profit, $entries);
		$cases[Form2143_2026Lib::DECLARATION_TOTAL_LOSS] = self::precomputed(Form2143_2026Lib::DECLARATION_TOTAL_LOSS, ($loss === 0) ? NULL : $loss, $entries);

		$profitLoss = DeclarationLib::getProfitLoss(
			(int)$cases[Form2143_2026Lib::DECLARATION_TOTAL_PROFIT]['value'],
			(int)$cases[Form2143_2026Lib::DECLARATION_TOTAL_LOSS]['value']
		);

		$cases[Form2143_2026Lib::DECLARATION_PROFIT] = self::precomputed(Form2143_2026Lib::DECLARATION_PROFIT, $profitLoss['profit'], $entries);
		$cases[Form2143_2026Lib::DECLARATION_LOSS] = self::precomputed(Form2143_2026Lib::DECLARATION_LOSS, $profitLoss['loss'], $entries);

		$shortGain = DeclarationLib::getShortGain(
			$short,
			(int)DeclarationLib::getLineValue($section, ResultLib::DEDUCTIONS, ResultLib::SHORT_DEFERRED),
			(int)DeclarationLib::getLineValue($section, ResultLib::DEDUCTIONS, ResultLib::SHORT_EXEMPT),
			(int)DeclarationLib::getLineValue($section, ResultLib::REINTEGRATIONS, ResultLib::SHORT_REPORTED),
			DeclarationLib::getSubsidies($balances)
		);

		$cases[Form2143_2026Lib::DECLARATION_SHORT_GAIN] = self::precomputed(Form2143_2026Lib::DECLARATION_SHORT_GAIN, $shortGain, $entries);
		$cases[Form2143_2026Lib::DECLARATION_SHORT_LOSS] = self::precomputed(Form2143_2026Lib::DECLARATION_SHORT_LOSS, DeclarationLib::getShortLoss($short), $entries);

		$cases[Form2143_2026Lib::DECLARATION_DEFICIT] = self::copied($cases[Form2143_2026Lib::DECLARATION_LOSS]['value']);

		// La plus-value à long terme exonérée est A2, et celle à court terme la part exonérée que WZ déduit
		$cases[Form2143_2026Lib::DECLARATION_LONG_EXEMPT] = self::copied($resultCases['A2']['value']);
		$cases[Form2143_2026Lib::DECLARATION_SHORT_EXEMPT] = self::copied(DeclarationLib::getLineValue($section, ResultLib::DEDUCTIONS, ResultLib::SHORT_EXEMPT));

		$cases[Form2143_2026Lib::DECLARATION_LONG_GAIN] = self::precomputed(Form2143_2026Lib::DECLARATION_LONG_GAIN, self::getLongGain($resultCases), $entries);
		$cases[Form2143_2026Lib::DECLARATION_INDIVIDUAL_GAIN] = self::copied($resultCases['XR']['value']);

		$cases[Form2143_2026Lib::DECLARATION_COMPUTERIZED] = self::precomputed(Form2143_2026Lib::DECLARATION_COMPUTERIZED, 1, $entries);
		$cases[Form2143_2026Lib::DECLARATION_SOFTWARE] = self::precomputed(Form2143_2026Lib::DECLARATION_SOFTWARE, DeclarationLib::SOFTWARE_NAME, $entries);

		// Le cadre D se lit comme le cadre G de la 2139 (R100) : le solde arrondi à l'euro, rien sans charge
		$generalExpenses = DeclarationLib::getGeneralExpenses($balances);

		foreach($generalExpenses as $code => $balance) {

			$amount = (int)round($balance);

			$cases[$code] = self::precomputed($code, ($amount > 0) ? $amount : NULL, $entries);

		}

		$cases = array_replace(array_fill_keys(array_keys(Form2143_2026Lib::DECLARATION), NULL), $cases);

		// Aucun rang ne se masque : le 2143-SD n'a ni création ni cessation
		$declaration = [
			'cases' => $cases,
			'hidden' => [],
			'generalExpenses' => $generalExpenses,
			'travelExpenses' => DeclarationLib::getTravelExpenses($balances),
			'generalExpensesThresholds' => DeclarationLib::getGeneralExpensesThresholds(TaxReturnLib::getYear($identity['endDate'])),
		];

		$declaration['gaps'] = self::getGaps($declaration);
		$declaration['isGeneralExpensesDue'] = DeclarationLib::isGeneralExpensesDue($declaration);
		$declaration['isGeneralExpensesEntered'] = (
			$cases[DeclarationLib::GIFTS]['isManual'] or
			$cases[DeclarationLib::RECEPTIONS]['isManual']
		);

		return $declaration;

	}

	/**
	 * La case à 12,80 % de la ligne 7 : XM, ou WT moins sa déduction XL tant que la section V de la 2151 est vide. WT
	 * est déjà nette de WU, WV et A2.
	 */
	public static function getLongGain(array $resultCases): ?int {

		if($resultCases['XM']['value'] !== NULL) {
			return (int)$resultCases['XM']['value'];
		}

		$taxed = $resultCases[Form2143_2026Lib::RESULT_LONG_GAIN]['value'];

		if($taxed === NULL) {
			return NULL;
		}

		return (int)$taxed - (int)$resultCases['XL']['value'];

	}

	/**
	 * Ce que le cadre C répartit entre les associés (ShareLib::compute()) : g ou h, la ligne 1, 2 a et la plus-value
	 * à 12,80 %. Les plus-values taxées selon les règles des particuliers (XR) restent hors de la colonne des
	 * plus-values à long terme, que le Cerfa intitule « Part de la plus-value nette à long terme » : c'est un choix,
	 * que la notice ne tranche pas.
	 */
	public static function getShareBases(array $declaration): array {

		$cases = $declaration['cases'];

		return [
			'profit' => $cases[Form2143_2026Lib::DECLARATION_PROFIT]['value'],
			'loss' => $cases[Form2143_2026Lib::DECLARATION_LOSS]['value'],
			'isServed' => (
				$cases[Form2143_2026Lib::DECLARATION_RESULT_PROFIT]['value'] !== NULL or
				$cases[Form2143_2026Lib::DECLARATION_RESULT_LOSS]['value'] !== NULL
			),
			'income' => $cases[Form2143_2026Lib::DECLARATION_INCOME_GROSS]['value'],
			'longGain' => $cases[Form2143_2026Lib::DECLARATION_LONG_GAIN]['value'],
		];

	}

	/**
	 * Les bornes de la DEP et de l'abattement jeunes agriculteurs, sur les règles de la 2139 (DeclarationLib::getDepBefore(),
	 * getYoungFarmerBefore()) : `dep` et `youngFarmer`, de la forme de DeclarationLib::getGaps().
	 *
	 * XB − XC tient la place de FS − FT + DEP : la 2151 retire la DEP en XP après XB, elle ne s'ajoute donc pas deux
	 * fois. La plus-value nette à long terme et la DEP réintégrée se lisent sur la section B que la 2151 reprend (WO),
	 * et la plus-value exonérée est A2, que la ligne 7 recopie.
	 *
	 * @param array $section La section B de la 2139 calculée sur les saisies de la 2143 (TaxReturnLib::refreshEntries2143())
	 */
	public static function getBoundGaps(array $declaration, array $section, bool $isIndividual): array {

		$cases = $declaration['cases'];

		$allowance = (int)$cases[Form2143_2026Lib::DECLARATION_YOUNG_FARMER]['value'];

		return [
			'dep' => DeclarationLib::getDepGap((int)$cases[Form2143_2026Lib::DECLARATION_DEP]['value'], self::getDepBound($declaration, $section, $isIndividual)),
			'youngFarmer' => DeclarationLib::getYoungFarmerGap($isIndividual, $allowance, DeclarationLib::getYoungFarmerBefore(
				self::getProfitBeforeDep($declaration),
				(int)$cases[Form2143_2026Lib::DECLARATION_INCOME_NET]['value'],
				(int)$cases[Form2143_2026Lib::DECLARATION_INCOME_TAXED]['value']
			)),
		];

	}

	/**
	 * XB − XC, qui tient à la 2143 la place de FS − FT + DEP à la 2139 (getBoundGaps()).
	 */
	public static function getProfitBeforeDep(array $declaration): int {

		return (int)$declaration['cases'][Form2143_2026Lib::DECLARATION_RESULT_PROFIT]['value'] - (int)$declaration['cases'][Form2143_2026Lib::DECLARATION_RESULT_LOSS]['value'];

	}

	/**
	 * Le bénéfice qui borne la DEP à la 2143 (DeclarationLib::getDepBefore()).
	 *
	 * @param array $section La section B de la 2139 calculée sur les saisies de la 2143, comme pour getBoundGaps()
	 */
	public static function getDepBound(array $declaration, array $section, bool $isIndividual): int {

		$cases = $declaration['cases'];

		return DeclarationLib::getDepBefore(
			self::getProfitBeforeDep($declaration),
			(int)DeclarationLib::getLineValue($section, ResultLib::DEDUCTIONS, ResultLib::LONG_GAIN),
			(int)DeclarationLib::getLineValue($section, ResultLib::REINTEGRATIONS, ResultLib::DEP_REPORTED),
			$isIndividual,
			(int)$cases[Form2143_2026Lib::DECLARATION_YOUNG_FARMER]['value'],
			(int)$cases[Form2143_2026Lib::DECLARATION_LONG_EXEMPT]['value']
		);

	}

	/**
	 * Ce qui ne tient pas, sans rien corriger :
	 * - `totals` : les totaux saisis manuellement qui ne valent plus la somme de leurs lignes (R86, R78) ;
	 * - `parts` : un « dont » saisi au-dessus de la case dont il n'est qu'une partie ;
	 * - `changed` : les cases pré-calculées saisies manuellement dont le calcul a changé depuis la saisie (R68).
	 */
	public static function getGaps(array $declaration): array {

		$gaps = [
			'totals' => [],
			'parts' => [],
			'changed' => [],
		];

		foreach(Form2143_2026Lib::DECLARATION_PARTS as $code => $total) {

			$value = $declaration['cases'][$code]['value'];
			$line = (int)$declaration['cases'][$total]['value'];

			if(
				$value !== NULL and
				$value > $line
			) {
				$gaps['parts'][$code] = ['value' => (int)$value, 'line' => $line, 'total' => $total];
			}

		}

		foreach(Form2143_2026Lib::DECLARATION_TOTALS as $code) {

			$case = $declaration['cases'][$code];

			if(
				$case['isManual'] and
				$case['value'] !== $case['computed']
			) {
				$gaps['totals'][$code] = $case;
			}

		}

		foreach($declaration['cases'] as $code => $case) {

			if($case['changed'] !== NULL) {
				$gaps['changed'][] = ['code' => $code, 'key' => NULL, 'value' => $case['value'], 'associate' => new Associate()] + $case['changed'];
			}

		}

		return $gaps;

	}

	/**
	 * Ce que le 2143-SD signale selon la structure : les seuils et les frais de voyage du cadre D, et les calculs
	 * changés depuis leur saisie (R68). Le cadre D n'est demandé qu'à une entreprise individuelle : chez une société,
	 * il ne s'affiche pas, et ses saisies restent sans rien signaler, comme le cadre G de la 2139 (CL-136).
	 */
	public static function getFrameGaps(array $declaration, bool $isCompany): array {

		if($isCompany) {

			return [
				'generalExpenses' => [],
				'travelExpenses' => [],
				'changed' => array_values(array_filter($declaration['gaps']['changed'], fn(array $changed) => in_array($changed['code'], Form2143_2026Lib::SHARED, TRUE) === FALSE)),
			];

		}

		return [
			'generalExpenses' => DeclarationLib::getGeneralExpensesGaps($declaration),
			'travelExpenses' => DeclarationLib::getTravelExpensesGap($declaration),
			'changed' => $declaration['gaps']['changed'],
		];

	}

	/**
	 * Les cases de la page que recopient la 2151, sa section B et les cessions, avec ce qui en découle : ce qu'un geste
	 * sur les lignes de la 2151 ou sur l'abattement d'un associé fait redessiner, comme DeclarationLib::getResultDependents()
	 * à la 2139. Une cession, qui touche aussi la 2151 et la 2151-ter, mesure ce qu'elle change contre l'état d'avant.
	 */
	public static function getResultDependents(): array {

		return [
			Form2143_2026Lib::DECLARATION_RESULT_PROFIT, Form2143_2026Lib::DECLARATION_RESULT_LOSS,
			Form2143_2026Lib::DECLARATION_YOUNG_FARMER, Form2143_2026Lib::DECLARATION_DEP,
			...Form2143_2026Lib::DECLARATION_TOTALS,
			Form2143_2026Lib::DECLARATION_SHORT_GAIN, Form2143_2026Lib::DECLARATION_SHORT_LOSS, Form2143_2026Lib::DECLARATION_DEFICIT,
			Form2143_2026Lib::DECLARATION_LONG_EXEMPT, Form2143_2026Lib::DECLARATION_SHORT_EXEMPT, Form2143_2026Lib::DECLARATION_LONG_GAIN,
			Form2143_2026Lib::DECLARATION_INDIVIDUAL_GAIN,
		];

	}

	/**
	 * Les cases de la page qu'une saisie a changées, pour ne redessiner qu'elles.
	 */
	public static function getChanged(array $before, array $after): array {
		return array_values(array_filter(array_keys(Form2143_2026Lib::DECLARATION), fn(string $code) => ResultLib::isChanged($before['cases'][$code], $after['cases'][$code])));
	}

	private static function precomputed(string $code, int|string|null $computed, array $entries): array {
		return DeclarationLib::getPrecomputedCase(Form2143_2026Lib::getDeclarationKind($code), $computed, $entries[$code] ?? NULL);
	}

	/**
	 * La case de l'ancienne adresse, recopiée de l'adresse figée de l'exercice précédent : la déclaration la calcule
	 * (compute()), et la lecture d'une photo qui la précède la pose vide (DepositLib::getFromPhoto()).
	 */
	public static function getOldAddressCase(?string $oldAddress): array {
		return self::copied($oldAddress);
	}

	private static function copied(int|string|null $computed): array {

		return [
			'nature' => ResultLib::COPIED,
			'computed' => $computed,
			'value' => $computed,
			'isManual' => FALSE,
			'isToFill' => FALSE,
			'changed' => NULL,
			'entry' => NULL,
		];

	}

}
?>
