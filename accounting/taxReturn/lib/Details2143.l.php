<?php
namespace taxReturn;

/**
 * La 2151-ter de la 2143, renseignements divers : le détail des achats, des autres achats et charges externes et des
 * impôts et taxes du 2146, la TVA, les engagements, les renseignements divers et le cadre des travailleurs
 * indépendants.
 *
 * Le détail se lit sur les comptes que le 2146 range dans sa ligne (TaxReturnLib::compute()), le cadre des travailleurs
 * indépendants sur la section B de la 2139 que la 2151 calcule déjà (ResultLib::compute()). Le reste se saisit.
 *
 * Le calcul est pur et se teste sans base (Form2143Details.t.php).
 */
class Details2143Lib {

	/**
	 * La 2151-ter d'un exercice.
	 *
	 * - `cases` : chaque case, dans l'ordre du formulaire, sous la forme des cases de ResultLib, sans le préfixe du
	 *   formulaire ;
	 * - `gaps` : ce qui ne tient pas, sans rien corriger (getGaps()).
	 *
	 * @param array $taxReturn Les feuillets de TaxReturnLib::compute(), dont les comptes de FZ, GC et GD
	 * @param bool $isAgriculturalPlan L'exercice tient le plan comptable agricole
	 * @param array $section La section B de la 2139, calculée sur les saisies de la 2143 (Result2143Lib::getResultEntries())
	 * @param array $social Le revenu brut social, SC et SD, calculé sur la 2151 (Result2143Lib::compute())
	 * @param ?int $collectedVat La TVA collectée des déclarations qui couvrent l'exercice, NULL si elles ne le couvrent pas
	 * @param array $entries Les cases saisies de l'exercice, par code
	 */
	public static function compute(array $taxReturn, bool $isAgriculturalPlan, array $section, array $social, ?int $collectedVat, array $entries): array {

		$cases = array_map(self::copied(...), self::getDetails($taxReturn, $isAgriculturalPlan));

		$cases += ResultLib::getEntries(Form2143_2026Lib::DETAILS_ENTRIES, $entries);

		// R114 : seules la masse salariale, l'effectif et la superficie se réclament, et la répartition de la superficie
		// tant qu'aucune de ses trois réponses n'est donnée
		$isSplitEmpty = array_all(Form2143_2026Lib::DETAILS_SPLIT, fn(string $code) => $cases[$code]['value'] === NULL);

		foreach(Form2143_2026Lib::DETAILS_ENTRIES as $code) {
			$cases[$code]['isToFill'] = (
				$cases[$code]['value'] === NULL and
				(in_array($code, Form2143_2026Lib::DETAILS_TO_FILL, TRUE) or ($isSplitEmpty and in_array($code, Form2143_2026Lib::DETAILS_SPLIT, TRUE)))
			);
		}

		$cases[Form2143_2026Lib::DETAILS_COLLECTED_VAT] = ResultLib::getCollectedVatEntry($collectedVat, $entries[Form2143_2026Lib::DETAILS_COLLECTED_VAT] ?? NULL);

		$cases = self::withoutPrefix($cases);

		// Une case reprise garde la nature que la section B lui donne et se saisit sous son code, comme à la 2151
		foreach(Form2143_2026Lib::DETAILS_SOCIAL as $code => $source) {
			$cases[$code] = ['isToFill' => FALSE] + $section['cases'][$source];
		}

		foreach(Form2143_2026Lib::DETAILS_SOCIAL_INCOME as $code) {
			$cases[$code] = ['isToFill' => FALSE] + $social[$code];
		}

		$output = [
			'cases' => array_replace(array_fill_keys(self::ORDER, NULL), $cases),
		];

		$output['gaps'] = self::getGaps($output['cases']);

		return $output;

	}

	/**
	 * Le détail des trois lignes du 2146, le montant de chaque case dans l'ordre du formulaire. Chaque compte de la ligne
	 * va à la case dont le début de numéro est le plus long, le reste aux autres comptes, et le total reprend la ligne.
	 * Une case qu'aucun compte n'alimente reste vide, celle des autres comptes vaut ce qui reste, même nul.
	 *
	 * Le détail s'arrondit case par case et les autres comptes prennent la différence, pour que le détail additionne
	 * toujours la ligne arrondie du 2146. Quand ce seul arrondi rendrait leur case négative alors que les autres comptes
	 * ne sont pas créditeurs au centime, elle vaut zéro et l'écart passe à la plus grosse case détaillée : sinon la
	 * liasse déclarerait des autres charges négatives qu'aucun compte ne porte.
	 */
	public static function getDetails(array $taxReturn, bool $isAgriculturalPlan): array {

		$accountsByDetail = $isAgriculturalPlan ? Form2143_2026Lib::DETAILS_ACCOUNTS_AGRICULTURAL_PLAN : Form2143_2026Lib::DETAILS_ACCOUNTS_GENERAL_PLAN;

		$values = [];

		foreach(Form2143_2026Lib::DETAILS as $total => ['line' => $line, 'others' => $codeOthers]) {

			$prefixes = $accountsByDetail[$total];
			$amounts = array_fill_keys(array_keys($prefixes), NULL);

			foreach($taxReturn['accounts'][$line] as $accountLabel => $balance) {

				$code = self::getCase((string)$accountLabel, $prefixes);

				if($code !== NULL) {
					$amounts[$code] = (float)$amounts[$code] + $balance;
				}

			}

			foreach($amounts as $code => $amount) {
				$values[$code] = ($amount === NULL) ? NULL : (int)round($amount);
			}

			$values[$codeOthers] = $taxReturn['cases'][$line] - array_sum(array_map(intval(...), array_intersect_key($values, $amounts)));
			$values[$total] = $taxReturn['cases'][$line];

			$remainder = round($taxReturn['amounts'][$line] - array_sum(array_map(floatval(...), $amounts)), 2);

			// Une case des autres comptes négative avec un reste au centime positif ou nul vient de l'arrondi des cases
			// détaillées, dont l'une au moins porte donc un montant
			if(
				$values[$codeOthers] < 0 and
				$remainder >= 0
			) {

				$detailed = array_filter(array_intersect_key($values, $amounts), fn(?int $value) => $value !== NULL);
				$codeLargest = array_search(max($detailed), $detailed, TRUE);

				$values[$codeLargest] += $values[$codeOthers];
				$values[$codeOthers] = 0;

			}

		}

		return $values;

	}

	/**
	 * La case du détail dont le début de numéro est le plus long pour ce compte, NULL pour un compte qui va aux autres.
	 */
	private static function getCase(string $accountLabel, array $prefixes): ?string {

		$found = NULL;
		$length = 0;

		foreach($prefixes as $code => $codePrefixes) {

			foreach($codePrefixes as $prefix) {

				if(
					str_starts_with($accountLabel, $prefix) and
					strlen($prefix) > $length
				) {
					$found = $code;
					$length = strlen($prefix);
				}

			}

		}

		return $found;

	}

	/**
	 * Les cases de la 2151-ter qu'une saisie a changées, pour ne redessiner qu'elles : une superficie fait varier ce que
	 * la répartition réclame, et une saisie de la 2151 le cadre des travailleurs indépendants.
	 */
	public static function getChanged(array $before, array $after): array {
		return array_values(array_filter(self::ORDER, fn(string $code) => ResultLib::isChanged($before['cases'][$code], $after['cases'][$code])));
	}

	/**
	 * Les cases de la 2151-ter, dans l'ordre du formulaire.
	 */
	const ORDER = [
		'ZA', 'ZB', 'ZC',
		'ZD', 'ZE', 'ZF', 'ZG', 'ZH', 'ZI', 'ZJ', 'ZK',
		'ZL', 'ZM', 'ZN', 'ZO', 'ZP', 'ZQ', 'ZR', 'ZS', 'ZT', 'ZU',
		'ZV', 'ZW', 'ZX',
		'ZY', 'ZZ', 'UP',
		'UQ', 'UR', 'UR1', 'UR2', 'US', 'UY', 'UT', 'UU', 'UV', 'UW', 'UX',
		'SA', 'SB', 'SC', 'SD',
	];

	/**
	 * Ce qui ne tient pas, sans rien corriger, sous la clé du contrôle qui le dit (ControlLib::getForm2143()) :
	 * - `detailsOthers` : la case des autres comptes d'une ligne qui est négative, avec le total qu'elle détaille. Le
	 *   contrôle suit la case déclarée, que l'utilisateur voit et que la liasse porte : un reste de -0,40 arrondi à 0 ne
	 *   se signale pas, et getDetails() ne laisse une case négative qu'à des autres comptes créditeurs au centime ;
	 * - `detailsWorkforce` : les apprentis ou les handicapés qui dépassent l'effectif moyen dont ils font partie ;
	 * - `detailsAreas` : une superficie totale qui ne vaut pas sa répartition, dès que le faire-valoir direct, le
	 *   fermage ou le métayage est donné, comme HC à la 2139 : la mise à disposition par l'associé entre dans la somme
	 *   sans la déclencher, comme HB.
	 */
	public static function getGaps(array $cases): array {

		$gaps = [
			'detailsOthers' => [],
			'detailsWorkforce' => [],
			'detailsAreas' => [],
		];

		foreach(Form2143_2026Lib::DETAILS as $total => ['others' => $code]) {

			if($cases[$code]['value'] < 0) {
				$gaps['detailsOthers'][$code] = ['value' => $cases[$code]['value'], 'total' => $total];
			}

		}

		$workforce = (float)$cases[self::getCode(Form2143_2026Lib::DETAILS_WORKFORCE)]['value'];

		foreach(Form2143_2026Lib::DETAILS_WORKFORCE_PARTS as $code) {

			$value = $cases[self::getCode($code)]['value'];

			if($value !== NULL and $value > $workforce) {
				$gaps['detailsWorkforce'][$code] = ['value' => $value, 'line' => $workforce];
			}

		}

		$total = $cases[self::getCode(Form2143_2026Lib::DETAILS_AREA_TOTAL)]['value'];
		$sum = array_sum(array_map(fn(string $code) => (int)$cases[self::getCode($code)]['value'], Form2143_2026Lib::DETAILS_AREA_SPLIT));

		if(
			$total !== NULL and
			array_any(Form2143_2026Lib::DETAILS_SPLIT, fn(string $code) => $cases[self::getCode($code)]['value'] !== NULL) and
			(int)$total !== $sum
		) {
			$gaps['detailsAreas'] = ['total' => (int)$total, 'sum' => $sum];
		}

		return $gaps;

	}

	/**
	 * Les cases sous leur code du formulaire, sans le préfixe qui range leur saisie.
	 */
	private static function withoutPrefix(array $cases): array {

		$output = [];

		foreach($cases as $code => $case) {
			$output[self::getCode($code)] = $case;
		}

		return $output;

	}

	/**
	 * Le code du formulaire d'une case, sans le préfixe qui range sa saisie.
	 */
	public static function getCode(string $code): string {
		return str_starts_with($code, '2143-') ? substr($code, strlen('2143-')) : $code;
	}

	/**
	 * Une case que la 2151-ter calcule sans saisie propre, sous la forme des cases de ResultLib.
	 */
	private static function copied(?int $computed): array {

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
