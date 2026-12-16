<?php
namespace taxReturn;

/**
 * Le cadre F de la 2139-Ter (incrément 4 de la liasse fiscale) : la part de chaque associé dans le
 * résultat, les revenus de capitaux mobiliers, le crédit d'impôt et la plus-value nette à long terme,
 * et les écarts de la répartition.
 *
 * Spécification validée le 26/09/2026 (R94 à R99, R108, R109), planche validée le même jour
 * (direction C, scènes fc1, w1, e1, e2).
 *
 * Une part pré-calculée se saisit manuellement comme une case de la 2139-B (R66 à R68) : la saisie
 * s'enregistre dans Entry avec son associé, sous l'un des codes `F-` de cette classe, qui ne
 * ressemblent à aucun code du Cerfa.
 *
 * Le calcul est pur : il reçoit les associés, la section B, la page 1 et les saisies, et ne lit rien en
 * base (Share.t.php).
 */
class ShareLib {

	const RESULT = 'F-result';
	const INCOME = 'F-income';
	const CREDIT = 'F-credit';
	const LONG_GAIN = 'F-longGain';

	// Les deux sous-colonnes de RESULT sur l'imprimé (R97)
	const PROFIT = 'profit';
	const DEFICIT = 'deficit';

	// La case du total de chaque sous-colonne dans la comparaison au dépôt (TaxReturnLib::getRowValues())
	const RESULT_TOTALS = [
		self::PROFIT => 'F-result-profit',
		self::DEFICIT => 'F-result-deficit',
	];

	// R103 : la 2139-C liste les associés « détenant directement au moins 10 % du capital »
	const CAPITAL_THRESHOLD = 10;

	// La ligne des deux natures d'associés réunies, au 2033-F
	const TOTAL = 'total';

	/**
	 * Les parts dans l'ordre des colonnes du cadre F, avec leur nature : le crédit d'impôt se saisit
	 * (R98), les trois autres se pré-calculent (R97, R98).
	 */
	const CODES = [
		self::RESULT => ResultLib::PRECOMPUTED,
		self::INCOME => ResultLib::PRECOMPUTED,
		self::CREDIT => ResultLib::ENTRY,
		self::LONG_GAIN => ResultLib::PRECOMPUTED,
	];

	/**
	 * La répartition d'un exercice.
	 *
	 * Chaque part pré-calculée applique les droits de l'associé à une base (R97, R98). L'abattement en
	 * faveur des jeunes agriculteurs fait exception : il s'applique à la quote-part de l'associé qui a reçu
	 * les aides, et à elle seule (BOI-BA-BASE-30-10-30 § 120 et 130). Le bénéfice g de la page 1 l'a déjà
	 * déduit en ligne e : il revient donc dans ce qui se répartit, puis se retire de la part de son
	 * bénéficiaire, et la somme des parts vaut toujours g. Les parts
	 * s'arrondissent sur leur cumul, dans l'ordre des associés : arrondir chacune pour elle-même ferait
	 * perdre ou gagner un euro à la somme dès que deux associés à 50 % se partagent un montant impair, et
	 * lèverait un écart de somme (R99) que personne n'a commis.
	 *
	 * @param \Collection $cAssociate Les associés de l'exercice, dans l'ordre de la liste
	 * @param array $result La section B (ResultLib::compute()), dont FM
	 * @param array $declarationBases Ce que la page 1 répartit (getBases2139(), Declaration2143Lib::getShareBases()) : `profit` et `loss`
	 *   (g ou h), `isServed` (la ligne 1 servie), `income` (2 a) et `longGain` (le net de la ligne 7)
	 * @param array $entries Les parts saisies manuellement, par associé puis par code (EntryLib::getByFinancialYear())
	 * @param int|null $gaecAssociates Le nombre d'associés déclaré à l'exercice d'un GAEC, NULL pour une autre forme (R109)
	 */
	public static function compute(\Collection $cAssociate, array $result, array $declarationBases, array $entries, ?int $gaecAssociates): array {

		$profit = $declarationBases['profit'];
		$loss = $declarationBases['loss'];

		// R97 : g, ou h en négatif. Un résultat exactement nul se répartit aussi, dès que la ligne 1 est servie
		// (R112 l'écrit 0) : les rémunérations font alors des parts non nulles (BOI-BIC-BASE-10-20-10 § 30)
		if($profit !== NULL) {
			$base = (int)$profit;
		} else if($loss !== NULL) {
			$base = -(int)$loss;
		} else if($declarationBases['isServed']) {
			$base = 0;
		} else {
			$base = NULL;
		}

		// Y15 : les intérêts statutaires font partie de la rémunération statutaire (BOI-BIC-BASE-10-20-10 § 30)
		// et se retirent comme elle de la base à répartir, mais ils ne sont pas réintégrés en FM : ils restent
		// donc hors de `compensations`, que getGaps() compare à FM.
		$compensations = 0;
		$interests = 0;
		$allowances = 0;

		foreach($cAssociate as $eAssociate) {
			$compensations += (int)$eAssociate['compensation'];
			$interests += (int)$eAssociate['interest'];
			$allowances += (int)$eAssociate['youngFarmerAllowance'];
		}

		$income = $declarationBases['income'];
		$longGain = $declarationBases['longGain'];

		$bases = [
			self::RESULT => $base,
			'compensations' => $compensations,
			'interests' => $interests,
			'allowances' => $allowances,
			'remainder' => ($base === NULL) ? NULL : $base + $allowances - $compensations - $interests,
			self::INCOME => $income,
			self::LONG_GAIN => $longGain,
		];

		$computed = [
			self::RESULT => self::distribute($cAssociate, $bases['remainder']),
			self::INCOME => self::distribute($cAssociate, $bases[self::INCOME]),
			self::LONG_GAIN => self::distribute($cAssociate, $bases[self::LONG_GAIN]),
		];

		$associates = [];
		$before = [];

		foreach($cAssociate as $eAssociate) {

			$id = $eAssociate['id'];
			$associateEntries = $entries[$id] ?? [];

			$resultBefore = $computed[self::RESULT][$id];

			if($resultBefore !== NULL) {
				$resultBefore += (int)$eAssociate['compensation'] + (int)$eAssociate['interest'];
			}

			$before[$id] = $resultBefore;

			$resultComputed = ($resultBefore === NULL) ? NULL : $resultBefore - (int)$eAssociate['youngFarmerAllowance'];

			$associates[$id] = [
				self::RESULT => self::precomputed(self::RESULT, $resultComputed, $associateEntries),
				self::INCOME => self::precomputed(self::INCOME, $computed[self::INCOME][$id], $associateEntries),
				self::CREDIT => self::entered($associateEntries[self::CREDIT] ?? NULL),
				self::LONG_GAIN => self::precomputed(self::LONG_GAIN, $computed[self::LONG_GAIN][$id], $associateEntries),
			];

		}

		$totals = [];

		foreach(array_keys(self::CODES) as $code) {

			$values = array_filter(array_map(fn($shares) => $shares[$code]['value'], $associates), fn($value) => $value !== NULL);

			$totals[$code] = ($values === []) ? NULL : array_sum($values);

		}

		$shares = [
			'associates' => $associates,
			'before' => $before,
			'bases' => $bases,
			'totals' => $totals,
		];

		$shares['gaps'] = self::getGaps($cAssociate, $shares, $result, $gaecAssociates);
		$shares['resultColumns'] = self::getResultColumns($shares);

		return $shares;

	}

	/**
	 * Ce que la page 1 de la 2139 répartit entre les associés : g ou h, la ligne 1, 2 a et le net de la ligne 7.
	 */
	public static function getBases2139(array $declaration): array {

		$cases = $declaration['cases'];

		return [
			'profit' => $cases[DeclarationLib::PROFIT]['value'],
			'loss' => $cases[DeclarationLib::LOSS]['value'],
			'isServed' => (
				$cases[DeclarationLib::RESULT_PROFIT]['value'] !== NULL or
				$cases[DeclarationLib::RESULT_LOSS]['value'] !== NULL
			),
			'income' => $cases[DeclarationLib::INCOME_GROSS]['value'],
			'longGain' => $cases[DeclarationLib::LONG_NET]['value'],
		];

	}

	/**
	 * Les écarts de la répartition, sans rien corriger (R99, R109). Sans associé, le cadre F est à
	 * renseigner et n'a rien à comparer :
	 * - `result` : la somme des parts du résultat qui ne vaut pas g ou h ;
	 * - `profitShare` et `capitalShare` : des droits ou un capital dont la somme n'est pas 100 % ;
	 * - `compensation` : la somme des appointements statutaires qui ne vaut pas FM (R97) ;
	 * - `youngFarmerExcess` : par associé, un abattement supérieur à sa part avant abattement, qu'il ne
	 *   peut pas rendre déficitaire (BOI-BA-BASE-30-10-30 § 50) ;
	 * - `gaec` : un GAEC dont le nombre d'associés saisis n'est pas celui de l'exercice ;
	 * - `changed` : les parts saisies manuellement dont le calcul a changé depuis la saisie (R68).
	 */
	public static function getGaps(\Collection $cAssociate, array $shares, array $result, ?int $gaecAssociates): array {

		$gaps = [
			'result' => [],
			'profitShare' => [],
			'capitalShare' => [],
			'compensation' => [],
			'interest' => [],
			'youngFarmerExcess' => [],
			'gaec' => [],
			'changed' => [],
		];

		if($cAssociate->empty()) {
			return $gaps;
		}

		$base = $shares['bases'][self::RESULT];
		$total = $shares['totals'][self::RESULT];

		if(
			$base !== NULL and
			$total !== $base
		) {
			$gaps['result'] = ['total' => (int)$total, 'base' => $base];
		}

		$gaps = array_replace($gaps, self::getSumGaps($cAssociate));

		$fm = (int)$result['cases']['FM']['value'];
		$compensations = $shares['bases']['compensations'];

		if($compensations !== $fm) {
			$gaps['compensation'] = ['compensations' => $compensations, 'fm' => $fm];
		}

		// Le bénéfice imposable comprend les intérêts alloués au capital (BOI-BIC-BASE-10-20-10 § 20) : passés
		// en charge, ils se réintègrent en FP. FP mêle d'autres réintégrations, son montant ne prouve rien,
		// seule une FP sans aucune ligne libre dit qu'ils n'y sont pas
		$interests = $shares['bases']['interests'];

		if(
			$interests > 0 and
			array_filter($result['lines'][ResultLib::REINTEGRATIONS], fn(array $line) => $line['key'] === NULL) === []
		) {
			$gaps['interest'] = ['interests' => $interests];
		}

		foreach($cAssociate as $eAssociate) {

			$allowance = (int)$eAssociate['youngFarmerAllowance'];
			$before = $shares['before'][$eAssociate['id']];

			if(
				$allowance > 0 and
				$before !== NULL and
				$allowance > $before
			) {
				$gaps['youngFarmerExcess'][$eAssociate['id']] = ['allowance' => $allowance, 'before' => $before];
			}

		}

		if(
			$gaecAssociates !== NULL and
			$cAssociate->count() !== $gaecAssociates
		) {
			$gaps['gaec'] = ['count' => $cAssociate->count(), 'expected' => $gaecAssociates];
		}

		foreach($cAssociate as $eAssociate) {

			foreach($shares['associates'][$eAssociate['id']] as $code => $case) {

				if($case['changed'] !== NULL) {
					$gaps['changed'][] = ['code' => $code, 'key' => NULL, 'value' => $case['value'], 'associate' => $eAssociate] + $case['changed'];
				}

			}

		}

		return $gaps;

	}

	/**
	 * Les droits aux bénéfices et le capital dont la somme n'est pas 100 %, que lisent le cadre F de la 2139 et le
	 * taux réduit d'impôt sur les sociétés de la 2033.
	 *
	 * @return array{profitShare: array, capitalShare: array}
	 */
	public static function getSumGaps(\Collection $cAssociate): array {

		$gaps = [];

		foreach(['profitShare', 'capitalShare'] as $property) {

			$sum = 0.0;

			foreach($cAssociate as $eAssociate) {
				$sum += $eAssociate[$property];
			}

			// Des pourcentages à deux décimales : leur somme se compare au centième
			$gaps[$property] = (round($sum, 2) !== 100.0) ? ['sum' => round($sum, 2)] : [];

		}

		return $gaps;

	}

	/**
	 * Les sommes des parts du 2033-F, sous les clés des écarts de la 2139. Une entreprise individuelle ne sert pas le
	 * 2033-F, et une société sans associé a déjà son alerte (`associatesMissing`) : ni l'une ni l'autre n'a d'écart.
	 */
	public static function getSumGaps2033(bool $isCompany, \Collection $cAssociate): array {

		$gaps = ($isCompany and $cAssociate->notEmpty()) ? self::getSumGaps($cAssociate) : ['profitShare' => [], 'capitalShare' => []];

		return [
			'sharesProfitShare' => $gaps['profitShare'],
			'sharesCapitalShare' => $gaps['capitalShare'],
		];

	}

	/**
	 * Le 2033-F : la 2139-C, et le total des deux natures, que le 2033-F porte sur sa ligne à lui.
	 */
	public static function getCapital2033(\Collection $cAssociate): array {

		$capital = self::getCapital($cAssociate);

		$capital['totals'][self::TOTAL] = [
			'count' => $capital['totals'][Associate::NATURAL]['count'] + $capital['totals'][Associate::LEGAL]['count'],
			'shares' => $capital['totals'][Associate::NATURAL]['shares'] + $capital['totals'][Associate::LEGAL]['shares'],
		];

		return $capital;

	}

	/**
	 * La 2139-C (R103) : le nombre d'associés personnes physiques et morales avec leur total de parts,
	 * et ceux qui détiennent au moins 10 % du capital, du plus gros au plus petit. Un associé à 9,99 %
	 * compte dans les totaux sans figurer dans la liste (CL-119, CL-120).
	 */
	public static function getCapital(\Collection $cAssociate): array {

		$totals = [
			Associate::NATURAL => ['count' => 0, 'shares' => 0],
			Associate::LEGAL => ['count' => 0, 'shares' => 0],
		];

		foreach($cAssociate as $eAssociate) {
			$totals[$eAssociate['type']]['count']++;
			$totals[$eAssociate['type']]['shares'] += $eAssociate['shares'];
		}

		$cAssociateListed = $cAssociate->find(fn(Associate $eAssociate) => $eAssociate['capitalShare'] >= self::CAPITAL_THRESHOLD);

		// Collection::sort() repose sur uasort, stable depuis PHP 8 : deux parts égales gardent l'ordre de la liste
		$cAssociateListed->sort(['capitalShare' => SORT_DESC]);

		return [
			'isEmpty' => $cAssociate->empty(),
			'totals' => $totals,
			'cAssociateListed' => $cAssociateListed,
		];

	}

	/**
	 * R97, e7 : l'imprimé range une part positive ou nulle en sous-colonne bénéfice et une part négative en
	 * sous-colonne déficit, en valeur absolue, chacune avec son total. Une sous-colonne sans part n'a pas de
	 * total. L'écart de la somme des parts se marque dans la sous-colonne du signe de la ligne 5. Chaque
	 * montant d'une part se range seul, à l'affichage, dans la sous-colonne de son signe. Recalculé à la
	 * lecture d'une photo, qui peut dater d'avant les sous-colonnes.
	 */
	public static function getResultColumns(array $shares): array {

		$columns = [
			'totals' => [
				self::PROFIT => NULL,
				self::DEFICIT => NULL,
			],
			'gap' => ($shares['gaps']['result'] === []) ? NULL : self::getResultColumn($shares['bases'][self::RESULT]),
		];

		foreach($shares['associates'] as $cases) {

			$value = $cases[self::RESULT]['value'];

			if($value !== NULL) {
				$column = self::getResultColumn($value);
				$columns['totals'][$column] = ($columns['totals'][$column] ?? 0) + abs($value);
			}

		}

		return $columns;

	}

	private static function getResultColumn(?int $value): string {
		return ($value !== NULL and $value < 0) ? self::DEFICIT : self::PROFIT;
	}

	public static function isCode(string $code): bool {
		return array_key_exists($code, self::CODES);
	}

	/**
	 * Ce que l'enregistrement d'une part garde comme calcul (R67) : celui d'une part pré-calculée, rien
	 * pour le crédit d'impôt, qui se saisit.
	 */
	public static function getComputed(array $shares, Associate $eAssociate, string $code): ?int {

		if(self::CODES[$code] === ResultLib::ENTRY) {
			return NULL;
		}

		return $shares['associates'][$eAssociate['id']][$code]['computed'];

	}

	/**
	 * Un montant réparti selon les droits dans les bénéfices, par associé, arrondi sur le cumul. NULL pour
	 * chacun quand il n'y a rien à répartir.
	 */
	private static function distribute(\Collection $cAssociate, ?int $amount): array {

		$shares = [];

		$cumulated = 0.0;
		$rounded = 0;

		foreach($cAssociate as $eAssociate) {

			if($amount === NULL) {
				$shares[$eAssociate['id']] = NULL;
				continue;
			}

			$cumulated += $amount * $eAssociate['profitShare'] / 100;

			$share = (int)round($cumulated) - $rounded;
			$rounded += $share;

			$shares[$eAssociate['id']] = $share;

		}

		return $shares;

	}

	/**
	 * Une part pré-calculée, saisie manuellement ou non, comme une case pré-calculée de la page 1.
	 */
	private static function precomputed(string $code, ?int $computed, array $entries): array {

		$entry = $entries[$code] ?? NULL;

		if($entry === NULL) {

			return [
				'nature' => ResultLib::PRECOMPUTED,
				'computed' => $computed,
				'value' => $computed,
				'isManual' => FALSE,
				'isToFill' => FALSE,
				'changed' => NULL,
				'entry' => NULL,
			];

		}

		return [
			'nature' => ResultLib::PRECOMPUTED,
			'computed' => $computed,
			'value' => ($entry['value'] === NULL) ? NULL : (int)$entry['value'],
			'isManual' => TRUE,
			'isToFill' => FALSE,
			'changed' => ($entry['computed'] !== $computed) ? ['from' => $entry['computed'], 'to' => $computed] : NULL,
			'entry' => $entry,
		];

	}

	/**
	 * Le crédit d'impôt : vide tant que personne ne l'a saisi (R70, R98), sans marque, puisqu'il ne vaut que
	 * pour un associé qui en a un, et vide il vaut zéro (R114, précisée le 27/09/2026).
	 */
	private static function entered(?array $entry): array {

		return [
			'nature' => ResultLib::ENTRY,
			'computed' => NULL,
			'value' => ($entry === NULL or $entry['value'] === NULL) ? NULL : (int)$entry['value'],
			'isManual' => FALSE,
			'isToFill' => FALSE,
			'changed' => NULL,
			'entry' => $entry,
		];

	}

}
?>
