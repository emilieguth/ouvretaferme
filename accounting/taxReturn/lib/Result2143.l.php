<?php
namespace taxReturn;

/**
 * La 2151 de la 2143, détermination du résultat fiscal, et le cadre I et le cadre II de la 2151-bis.
 *
 * Le fond est celui de la section B de la 2139 : ResultLib::compute() calcule les réintégrations et les déductions, et
 * la 2151 range ses cases et ses lignes sous ses propres codes (Form2143_2026Lib::RESULT, RESULT_LINES). Ce que la 2139
 * n'a pas se calcule ici : WJ, qui reprend le cadre II de la 2151-bis à la place du cadre C, les totaux WP et XA, le
 * résultat XB ou XC, la part de la plus-value à long terme taxée à 12,8 % (WT), la section IV, qui déduit la DEP
 * après le résultat fiscal, et le revenu brut social de la 2151-ter (SC, SD), qui part de WP et de XA.
 *
 * Un exercice qui dépose la 2143 n'a pas de 2139 : ce que la section B fait saisir se saisit dans la 2151, sous le
 * préfixe du formulaire, et getResultEntries() et getResultLines() le remettent sous les codes que lit
 * ResultLib::compute().
 *
 * Le calcul est pur et se teste sans base (Form2143Result.t.php).
 */
class Result2143Lib {

	/**
	 * La 2151 d'un exercice.
	 *
	 * - `cases` : chaque case, dans l'ordre du formulaire, sous la forme des cases de ResultLib ;
	 * - `details` : les lignes de FP et de FR sous la case de la 2151 qui les additionne, pour le feuillet séparé que
	 *   WO et WZ demandent ;
	 * - `lines` : les lignes de FP et de FR sous la case de la 2151 où elles se reportent (getLineCase()), une liste pour
	 *   chaque case qui en additionne ;
	 * - `natures` : la nature écrite de chaque ligne du cadre II que le Cerfa laisse en blanc, NULL tant qu'elle ne
	 *   l'est pas ;
	 * - `groups` : le groupe de lignes dont chaque case ouvre le panneau, NULL pour une case qui n'a ni ligne à détailler
	 *   ni ligne libre à recevoir ;
	 * - `gaps` : ce qui ne tient pas, sans rien corriger (getGaps()) ;
	 * - `social` : le revenu brut social de la 2151-ter, SC ou SD (getSocial()).
	 *
	 * @param array $result La section B de la 2139, calculée sur les saisies de la 2143 (getResultEntries(), getResultLines())
	 * @param array $entries Les cases saisies de l'exercice, par code
	 * @param int|null $allowances La somme des abattements jeunes agriculteurs des fiches des associés d'une société, NULL pour une entreprise individuelle
	 * @param int $contributions Les cotisations personnelles de l'exploitant, GF du 2146
	 * @param array $nonDeductibleDepreciation La part non déductible des dépréciations, `dotation` et `recovery`, que portent les lignes de Form2143_2026Lib::getResultDepreciation() (TaxReturnLib::getNonDeductibleDepreciation())
	 */
	public static function compute(array $result, array $entries, ?int $allowances, int $contributions, array $nonDeductibleDepreciation = ['dotation' => NULL, 'recovery' => NULL]): array {

		[$depreciationDotation, $depreciationRecovery] = Form2143_2026Lib::getResultDepreciation();

		$cases = ResultLib::getEntries(Form2143_2026Lib::RESULT_ENTRIES, $entries)
			+ ResultLib::getPrecomputedEntries([
				'2143-'.$depreciationDotation => $nonDeductibleDepreciation['dotation'],
				'2143-'.$depreciationRecovery => $nonDeductibleDepreciation['recovery'],
			], $entries);

		// L'abattement est propre à chaque associé (BOI-BA-BASE-30-10-30 § 120) : XJ d'une société reprend la somme des
		// fiches, comme la ligne e de la 2139 (R84), et se corrige comme XB, sans quoi la somme des parts ne vaudrait plus g
		if($allowances !== NULL) {
			$cases = array_replace($cases, ResultLib::getPrecomputedEntries(['2143-'.Form2143_2026Lib::RESULT_YOUNG_FARMER => ($allowances === 0) ? NULL : $allowances], $entries));
		}

		// Aucune de ces cases ne se réclame : chacune répond à une situation que la comptabilité ne montre pas
		foreach($cases as $code => $case) {
			$cases[$code]['isToFill'] = FALSE;
		}

		$cases = self::withoutPrefix($cases);

		// Une case reprise garde la nature que la section B lui donne, saisie ou pré-calculée, et se saisit sous son code
		foreach(Form2143_2026Lib::RESULT as $code => $source) {
			$cases[$code] = ['isToFill' => FALSE] + $result['cases'][$source];
		}

		$details = [];

		foreach(Form2143_2026Lib::RESULT_LINES as $group => $codes) {

			foreach($result['lines'][$group] as $line) {

				if($line['value'] === NULL) {
					continue;
				}

				$code = ($line['key'] === NULL) ? Form2143_2026Lib::RESULT_FREE_LINES[$group] : ($codes[$line['key']] ?? NULL);

				// La plus-value nette à long terme n'a pas de case à elle : elle se répartit entre WT et ses imputations. La
				// ligne du cadre C n'en a pas non plus, le cadre II de la 2151-bis tenant sa place en WJ
				if($code === NULL) {
					continue;
				}

				$details[$code][] = ['source' => $group, 'key' => $line['key'], 'label' => $line['label'], 'value' => (int)$line['value']];

			}

		}

		foreach(['WM', 'WN', 'WO', 'WX', 'WZ', 'XP'] as $code) {
			$cases[$code] = self::copied(self::sumDetails($details[$code] ?? []));
		}

		$provisions = self::getProvisions($cases);

		$cases[Form2143_2026Lib::RESULT_PROVISIONS_DOTATIONS] = self::copied($provisions['dotations']);
		$cases[Form2143_2026Lib::RESULT_PROVISIONS_RECOVERIES] = self::copied($provisions['recoveries']);
		$cases += self::withoutPrefix(ResultLib::getPrecomputedEntries(['2143-'.Form2143_2026Lib::RESULT_NOT_DEDUCTIBLE => $provisions['dotations']], $entries));
		$cases['WS'] = self::copied($provisions['recoveries']);

		$longGain = ResultLib::getPrecomputedLine($result, ResultLib::DEDUCTIONS, ResultLib::LONG_GAIN)['value'] ?? NULL;

		$cases[Form2143_2026Lib::RESULT_LONG_GAIN] = self::copied(
			($longGain === NULL) ? NULL : (int)$longGain - self::sumCases($cases, Form2143_2026Lib::RESULT_LONG_GAIN_PARTS)
		);

		foreach(Form2143_2026Lib::RESULT_TOTALS as $code => $parts) {
			$cases += ResultLib::getPrecomputedEntries(['2143-'.$code => self::sumNullable($cases, $parts)], $entries);
		}

		$cases = self::withoutPrefix($cases);

		// Un exercice sans écriture n'a pas de résultat, même nul (CL-144), et un résultat nul s'écrit 0 en XB, comme FS
		$isEmpty = ($result['fiscal'] === NULL);
		$fiscal = (int)$cases['WP']['value'] - (int)$cases['XA']['value'];

		$cases += self::withoutPrefix(ResultLib::getPrecomputedEntries([
			'2143-'.Form2143_2026Lib::RESULT_PROFIT => ($isEmpty === FALSE and $fiscal >= 0) ? $fiscal : NULL,
			'2143-'.Form2143_2026Lib::RESULT_LOSS => ($isEmpty === FALSE and $fiscal < 0) ? -$fiscal : NULL,
		], $entries));

		self::clearOpposite($cases);

		$cases['UN'] = self::copied(
			($cases['UL']['value'] === NULL and $cases['UM']['value'] === NULL) ? NULL : (int)$cases['UL']['value'] - (int)$cases['UM']['value']
		);

		$lines = self::getLines($result['lines']);

		$output = [
			'cases' => array_replace(array_fill_keys(self::ORDER, NULL), $cases),
			'details' => $details,
			'lines' => $lines,
			'natures' => array_map(fn(string $code) => $entries[$code]['text'] ?? NULL, Form2143_2026Lib::RESULT_PROVISIONS_NATURES),
			'groups' => self::getGroups($lines),
			'fiscal' => $isEmpty ? NULL : $fiscal,
			'social' => self::getSocial($result, $cases, $entries, $contributions, $isEmpty),
		];

		$output['gaps'] = self::getGaps($output, $longGain);

		return $output;

	}

	/**
	 * Les lignes de la section B sous la case de la 2151 où elles se reportent : un panneau sert une case, son total
	 * est celui de la case.
	 */
	private static function getLines(array $lines): array {

		$codes = array_filter(self::ORDER, fn(string $code) => self::getCaseGroup($code) !== NULL);
		$output = array_fill_keys($codes, []);

		foreach(Form2143_2026Lib::RESULT_GROUPS as $group => $source) {

			foreach($lines[$source] as $line) {
				$output[self::getLineCase($group, $line['key'])][] = $line;
			}

		}

		return $output;

	}

	/**
	 * Le groupe dont chaque case ouvre le panneau : une case qui additionne des lignes, ou qui reçoit les lignes libres
	 * de son groupe, seule porte où les ajouter.
	 */
	private static function getGroups(array $lines): array {

		$output = array_fill_keys(self::ORDER, NULL);

		foreach($lines as $code => $caseLines) {

			if(
				$caseLines !== [] or
				in_array($code, Form2143_2026Lib::RESULT_FREE_LINES, TRUE)
			) {
				$output[$code] = self::getCaseGroup($code);
			}

		}

		return $output;

	}

	/**
	 * Les saisies de la 2151 que ResultLib::compute() lit, sous le code de la 2139 dont la case tient la place.
	 */
	public static function getResultEntries(array $entries): array {

		$output = [];

		foreach(Form2143_2026Lib::RESULT as $code => $source) {
			$output[$source] = $entries['2143-'.$code] ?? NULL;
		}

		// Les sommes à réintégrer et à déduire de la 2151-ter se corrigent comme la 2151, sur la case qu'elles reprennent
		foreach(Form2143_2026Lib::DETAILS_SOCIAL as $code => $source) {
			$output[$source] = $entries['2143-'.$code] ?? NULL;
		}

		return $output;

	}

	/**
	 * Les lignes de la 2143 sous le groupe de la 2139 dont elles tiennent la place.
	 */
	public static function getResultLines(array $lines): array {

		$output = [];

		foreach(Form2143_2026Lib::RESULT_GROUPS as $group => $source) {
			$output[$source] = $lines[$group] ?? [];
		}

		return $output;

	}

	/**
	 * La case de la 2151 où se reporte une ligne d'un groupe de la 2143 : une ligne libre à la ligne « à détailler sur
	 * feuillet séparé », la plus-value nette à long terme en WT, dont elle est la part taxée une fois retirées les trois
	 * autres.
	 */
	public static function getLineCase(string $group, ?string $key): string {

		$source = Form2143_2026Lib::RESULT_GROUPS[$group];

		if($key === NULL) {
			return Form2143_2026Lib::RESULT_FREE_LINES[$source];
		}

		if($key === ResultLib::LONG_GAIN) {
			return Form2143_2026Lib::RESULT_LONG_GAIN;
		}

		return Form2143_2026Lib::RESULT_LINES[$source][$key];

	}

	/**
	 * Le groupe de lignes qu'additionne une case de la 2151, l'inverse de getLineCase(), NULL pour une case qui n'en
	 * additionne aucun.
	 */
	public static function getCaseGroup(string $code): ?string {

		$groups = array_flip(Form2143_2026Lib::RESULT_GROUPS);

		foreach([ResultLib::REINTEGRATIONS, ResultLib::DEDUCTIONS] as $source) {

			$codes = array_merge(Form2143_2026Lib::RESULT_LINES[$source], [Form2143_2026Lib::RESULT_FREE_LINES[$source]]);

			if($source === ResultLib::DEDUCTIONS) {
				$codes[] = Form2143_2026Lib::RESULT_LONG_GAIN;
			}

			if(in_array($code, $codes, TRUE)) {
				return $groups[$source];
			}

		}

		return NULL;

	}

	/**
	 * Les cases de la 2151 qu'un geste sur les lignes fait varier : celles qui les additionnent, WT, les totaux et le
	 * résultat.
	 */
	public static function getLineDependents(): array {

		return array_values(array_unique(array_merge(
			array_merge(...array_values(array_map(array_values(...), Form2143_2026Lib::RESULT_LINES))),
			array_values(Form2143_2026Lib::RESULT_FREE_LINES),
			[Form2143_2026Lib::RESULT_LONG_GAIN],
			array_keys(Form2143_2026Lib::RESULT_TOTALS),
			[Form2143_2026Lib::RESULT_PROFIT, Form2143_2026Lib::RESULT_LOSS]
		)));

	}

	/**
	 * Les cases de la 2151 et de la 2151-bis qu'une saisie a changées, pour ne redessiner qu'elles : une saisie peut
	 * faire varier un total, le résultat, et la case que sa ligne de la section B compose.
	 */
	public static function getChanged(array $before, array $after): array {
		return array_values(array_filter(self::ORDER, fn(string $code) => ResultLib::isChanged($before['cases'][$code], $after['cases'][$code])));
	}

	/**
	 * Les cases de la 2151, puis celles de la 2151-bis, dans l'ordre du formulaire.
	 */
	const ORDER = [
		'WA', 'WB', 'WD', 'WE', 'WF', 'WG', 'WI', 'WJ', 'WK', 'WL', 'WM', 'WN', 'WO', 'WP',
		'WQ', 'WR', 'WS', 'WT', 'WU', 'WV', 'A2', 'WX', 'WY', 'KB1', 'WZ', 'A5', 'XA',
		'XB', 'XC', 'XJ', 'XP', 'XL', 'XM', 'XQ', 'XR',
		'UL', 'UM', 'UN',
		'7D', '7E', '7F', '7G', '7H', '7I', '7J', '7K', '7L', '7M', '7N', '7O', '7P', '7Q', '7R', '7S', '7T', '7U', '7V', '7W', '7X', '7Y',
		'YU', 'YV',
	];

	/**
	 * Ce qui ne tient pas, sans rien corriger, sous la clé du contrôle qui le dit (ControlLib::getForm2143()) :
	 * - `totals` : WP ou XA saisis manuellement qui ne valent plus ce qu'ils additionnent (`computed`), XB ou XC qui ne
	 *   valent plus le résultat calculé (`fiscal`), dans la forme des totaux de la 2139 ;
	 * - `longGainExceeds` : des imputations et une exonération qui dépassent la plus-value nette à long terme, WT
	 *   devenant négative, ou qui sont saisies sans elle ;
	 * - `exceptionalExceeds` : A5 plus grande que WZ, dont elle n'est qu'une partie.
	 */
	public static function getGaps(array $output, ?int $longGain): array {

		$cases = $output['cases'];

		$gaps = [
			'totals' => [],
			'longGainExceeds' => [],
			'exceptionalExceeds' => [],
			'provisionsNature' => [],
		];

		foreach(Form2143_2026Lib::RESULT_TOTALS as $code => $parts) {

			$sum = self::sumNullable($cases, $parts);

			if($cases[$code]['isManual'] and $cases[$code]['value'] !== $sum) {
				$gaps['totals'][$code] = ['value' => $cases[$code]['value'], 'computed' => $sum];
			}

		}

		foreach([Form2143_2026Lib::RESULT_PROFIT, Form2143_2026Lib::RESULT_LOSS] as $code) {

			if($cases[$code]['isManual'] === FALSE or $cases[$code]['value'] === NULL) {
				continue;
			}

			$signed = ($code === Form2143_2026Lib::RESULT_PROFIT) ? (int)$cases[$code]['value'] : -(int)$cases[$code]['value'];

			if($signed !== (int)$output['fiscal']) {
				$gaps['totals'][$code] = ['value' => $cases[$code]['value'], 'fiscal' => $output['fiscal']];
			}

		}

		// Sans plus-value nette à long terme, WT reste vide, et ses parts saisies se déduisent quand même en XA
		$parts = self::sumCases($cases, Form2143_2026Lib::RESULT_LONG_GAIN_PARTS);

		if($parts > (int)$longGain) {
			$gaps['longGainExceeds'] = ['gain' => $longGain, 'parts' => $parts];
		}

		if((int)$cases['A5']['value'] > (int)$cases['WZ']['value']) {
			$gaps['exceptionalExceeds'] = ['value' => $cases['A5']['value'], 'line' => $cases['WZ']['value']];
		}

		// Une ligne en blanc au Cerfa ne dit sa provision que par sa nature : ses montants n'en disent rien sans elle
		foreach($output['natures'] as $line => $nature) {

			$value = $cases[$line]['value'] ?? $cases[Form2143_2026Lib::RESULT_PROVISIONS[$line]]['value'];

			if($nature === NULL and $value !== NULL) {
				$gaps['provisionsNature'][$line] = $value;
			}

		}

		return $gaps;

	}

	/**
	 * Les totaux des deux colonnes du cadre II de la 2151-bis, NULL pour une colonne dont aucune ligne n'est remplie.
	 */
	private static function getProvisions(array $cases): array {

		return [
			'dotations' => self::sumNullable($cases, array_keys(Form2143_2026Lib::RESULT_PROVISIONS)),
			'recoveries' => self::sumNullable($cases, array_values(Form2143_2026Lib::RESULT_PROVISIONS)),
		];

	}

	/**
	 * Le revenu brut social, SC pour une perte et SD pour un revenu : WP + GF + SA − XP − XA + KB + WY − SB, la séquence
	 * de la notice (2142-NOT-SD, SC et SD) sans A5, pour la raison dite plus bas. Il part de la 2151, réintégrations et
	 * déductions propres à la 2143 comprises, et non de HO et HP de la section B, qui ne les voient pas. SA et SB sont HM
	 * et HN de la section.
	 * Un revenu nul s'écrit 0 en SD, sauf sur un exercice sans écriture, comme HP (R112, CL-144).
	 */
	private static function getSocial(array $result, array $cases, array $entries, int $contributions, bool $isEmpty): array {

		$value = fn(string $code) => (int)$cases[$code]['value'];

		$social = $value('WP') + $contributions + (int)$result['cases']['HM']['value'] - $value('XP') - $value('XA')
			+ $value('KB1') + $value('WY') - (int)$result['cases']['HN']['value'];

		// A5 n'est pas rajoutée, alors que la séquence de la notice l'ajoute : elle porte la déduction de l'article 39 decies
		// (2142-NOT-SD, rubrique WO et WZ), que SA compte déjà par la ligne de HM qui reprend HL (Form2143_2026Lib::RESULT).
		// L'ajouter aussi compterait deux fois la même déduction
		return self::withoutPrefix(ResultLib::getPrecomputedEntries([
			'2143-SC' => ($isEmpty === FALSE and $social < 0) ? -$social : NULL,
			'2143-SD' => ($isEmpty === FALSE and $social >= 0) ? $social : NULL,
		], $entries));

	}

	/**
	 * XB et XC, dont une seule se remplit : quand l'une est saisie manuellement et pas l'autre, l'autre n'est plus
	 * calculée, comme FS et FT à la 2139 (Y7).
	 */
	private static function clearOpposite(array &$cases): void {

		$profit = Form2143_2026Lib::RESULT_PROFIT;
		$loss = Form2143_2026Lib::RESULT_LOSS;

		if($cases[$profit]['isManual'] === $cases[$loss]['isManual']) {
			return;
		}

		$cases[$cases[$profit]['isManual'] ? $loss : $profit] = self::copied(NULL);

	}

	/**
	 * Les cases sous le code du Cerfa : les saisies vivent sous le préfixe du formulaire, parce que leurs lettres
	 * croisent celles de la 2139 dans la même table.
	 */
	private static function withoutPrefix(array $cases): array {

		$output = [];

		foreach($cases as $code => $case) {
			$output[str_starts_with((string)$code, '2143-') ? substr($code, 5) : (string)$code] = $case;
		}

		return $output;

	}

	/**
	 * Une case que la 2151 reprend ou calcule sans saisie propre, sous la forme des cases de ResultLib.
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

	/**
	 * La somme de ces lignes, NULL quand il n'y en a aucune : une case sans ligne reste vide, elle ne vaut pas zéro (R70).
	 */
	private static function sumDetails(array $details): ?int {

		if($details === []) {
			return NULL;
		}

		return array_sum(array_column($details, 'value'));

	}

	/**
	 * La somme de ces cases, NULL quand aucune n'est remplie.
	 */
	private static function sumNullable(array $cases, array $codes): ?int {

		$values = array_filter(array_map(fn($code) => $cases[$code]['value'], $codes), fn($value) => $value !== NULL);

		if($values === []) {
			return NULL;
		}

		return array_sum(array_map(intval(...), $values));

	}

	/**
	 * La somme de ces cases, une case vide comptant pour zéro.
	 */
	private static function sumCases(array $cases, array $codes): int {
		return (int)self::sumNullable($cases, $codes);
	}

}
