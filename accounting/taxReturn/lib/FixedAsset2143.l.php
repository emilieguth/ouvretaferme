<?php
namespace taxReturn;

/**
 * Les feuillets 2147, 2148 et 2152 de la 2143, et les cessions d'animaux reproducteurs que le 2146-bis détaille (HP,
 * HQ).
 *
 * Le 2147 se lit sur les mouvements des comptes, comme le cadre I du 2033-C, mais ligne par ligne du 2144 : chaque
 * compte va sur la ligne où le 2144 range son brut, pour que la fin d'exercice des deux feuillets se réponde. Le 2148
 * lit les comptes 28 pour son cadre A, comme le cadre II du 2033-C, et le registre des immobilisations pour les
 * amortissements dérogatoires de son cadre B.
 *
 * Les montants sont ceux de toute la comptabilité, activité annexe comprise, que les feuillets du bilan déclarent à
 * part : le contrôle `fixedAssetsClosing` le signale quand les deux fins d'exercice s'écartent.
 */
class FixedAsset2143Lib {

	/**
	 * Les colonnes du 2147 dans l'ordre du formulaire, et leur rang dans Form2143_2026Lib::FIXED_ASSETS. Les
	 * virements de poste à poste n'ont pas de code.
	 */
	const FIXED_ASSET_COLUMNS = [
		'start' => 0,
		'revaluation' => 1,
		'increase' => 2,
		'transfer' => NULL,
		'decrease' => 3,
		'end' => 4,
	];

	/**
	 * Les montants du 2147 au centime, avant les saisies. Une acquisition est un débit de l'exercice et une sortie un
	 * crédit, hors à-nouveaux.
	 *
	 * La mise en service d'une immobilisation en cours est un virement de poste à poste : elle compte en acquisition
	 * sur la ligne qui reçoit le bien, comme le titre de la colonne le dit, et en virement, non en sortie, sur celle
	 * qui le cède.
	 *
	 * @param array $movements Les mouvements de TaxReturnLib::getMovements()
	 * @param array<string, float> $putInService Les mises en service de AssetLib::getPutInService()
	 * @return array<string, array<string, float>>
	 */
	public static function getAssetAmounts(array $movements, array $putInService, bool $isAgriculturalPlan, bool $hasExceptionalClassesClosed): array {

		$amounts = array_fill_keys(array_keys(Form2143_2026Lib::FIXED_ASSETS), array_fill_keys(array_keys(self::FIXED_ASSET_COLUMNS), 0.0));

		foreach($movements as $accountLabel => $movement) {

			$gross = self::getFixedAssetLine((string)$accountLabel, $isAgriculturalPlan, $hasExceptionalClassesClosed);

			if($gross === NULL) {
				continue;
			}

			$amounts[$gross]['start'] += $movement['opening'];
			$amounts[$gross]['increase'] += $movement['debit'];
			$amounts[$gross]['decrease'] += $movement['credit'];
			$amounts[$gross]['end'] += $movement['opening'] + $movement['debit'] - $movement['credit'];

		}

		foreach($putInService as $accountLabel => $amount) {

			$gross = self::getFixedAssetLine((string)$accountLabel, $isAgriculturalPlan, $hasExceptionalClassesClosed);

			$amounts[$gross]['transfer'] += $amount;
			$amounts[$gross]['decrease'] -= $amount;

		}

		return array_map(fn(array $values) => array_map(fn(float $value) => round($value, 2), $values), $amounts);

	}

	/**
	 * Le 2147, depuis les montants de getAssetAmounts() et les saisies. La réévaluation saisie se retire des
	 * acquisitions, qui la comptent au débit. Un virement que le registre ne connaît pas se saisit sur la ligne qui
	 * cède et se retire de même de ses sorties.
	 *
	 * `entries` donne, pour chaque ligne, le code de la réévaluation et celui du virement qui s'y saisissent.
	 * `exceeds` nomme, sous la case qu'elle rend négative, une saisie plus grande que les acquisitions ou les sorties
	 * dont elle se retire, avec ces deux montants arrondis à l'euro.
	 *
	 * @param array<string, ?int> $entered Les saisies par code, telles que les rend la case à renseigner
	 * @return array{rows: array<string, array<string, int>>, tangible: array<string, int>, total: array<string, int>, cases: array<string, int>, entries: array<string, array{revaluation: string, transfer: string}>, exceeds: array<string, array{type: string, entered: int, available: int}>}
	 */
	public static function computeAssets(array $amounts, array $entered): array {

		$entries = [];
		$exceeds = [];

		foreach(array_keys(Form2143_2026Lib::FIXED_ASSETS) as $gross) {

			$entries[$gross] = [
				'revaluation' => self::getRevaluationCode($gross),
				'transfer' => self::getTransferCode($gross),
			];

			$revaluation = (float)$entered[$entries[$gross]['revaluation']];
			$transfer = (float)$entered[$entries[$gross]['transfer']];

			foreach([
				'revaluation' => [$revaluation, 'increase', Form2143_2026Lib::FIXED_ASSETS[$gross][2]],
				'transfer' => [$transfer, 'decrease', Form2143_2026Lib::FIXED_ASSETS[$gross][3]],
			] as $type => [$value, $column, $case]) {

				$available = (int)round($amounts[$gross][$column]);

				if((int)round($value) > $available) {
					$exceeds[$case] = [
						'type' => $type,
						'entered' => (int)round($value),
						'available' => $available,
					];
				}

			}

			$amounts[$gross]['revaluation'] += $revaluation;
			$amounts[$gross]['increase'] -= $revaluation;
			$amounts[$gross]['transfer'] += $transfer;
			$amounts[$gross]['decrease'] -= $transfer;

		}

		$rows = array_map(fn(array $values) => array_map(fn(float $value) => (int)round($value), $values), $amounts);

		$tangible = self::sumRows(array_intersect_key($rows, array_flip(Form2143_2026Lib::FIXED_ASSETS_TANGIBLE)), array_keys(self::FIXED_ASSET_COLUMNS));
		$total = self::sumRows($rows, array_keys(self::FIXED_ASSET_COLUMNS));

		$cases = [];

		foreach($rows as $gross => $values) {
			$cases += self::getFixedAssetCases(Form2143_2026Lib::FIXED_ASSETS[$gross], $values);
		}

		$cases += self::getFixedAssetCases(Form2143_2026Lib::FIXED_ASSETS_TANGIBLE_TOTAL, $tangible);
		$cases += self::getFixedAssetCases(Form2143_2026Lib::FIXED_ASSETS_TOTAL, $total);

		return [
			'rows' => $rows,
			'tangible' => $tangible,
			'total' => $total,
			'cases' => $cases,
			'entries' => $entries,
			'exceeds' => $exceeds,
		];

	}

	/**
	 * La ligne du 2147 d'un compte d'immobilisation : celle de sa case brute au 2144, NULL pour un compte qui n'en a
	 * pas (28, 29, 109). Un solde débiteur fictif suffit, aucune case brute ne dépendant du sens.
	 */
	public static function getFixedAssetLine(string $accountLabel, bool $isAgriculturalPlan, bool $hasExceptionalClassesClosed): ?string {

		if(str_starts_with($accountLabel, '2') === FALSE) {
			return NULL;
		}

		$case = TaxReturnLib::getCase($accountLabel, 1.0, Form2143_2026Lib::class, $isAgriculturalPlan, $hasExceptionalClassesClosed);

		return array_key_exists((string)$case, Form2143_2026Lib::FIXED_ASSETS) ? $case : NULL;

	}

	public static function getRevaluationCode(string $gross): string {
		return '2143-'.Form2143_2026Lib::FIXED_ASSETS[$gross][1];
	}

	public static function getTransferCode(string $gross): string {
		return '2143-V'.Form2143_2026Lib::FIXED_ASSETS[$gross][3];
	}

	private static function getFixedAssetCases(array $codes, array $values): array {

		$cases = [];

		foreach(self::FIXED_ASSET_COLUMNS as $column => $position) {
			if($position !== NULL) {
				$cases[$codes[$position]] = $values[$column];
			}
		}

		return $cases;

	}

	/**
	 * Le 2148, cadre A : les comptes 28 au préfixe le plus long de Form2143_2026Lib::AMORTIZATION_ACCOUNTS, lus comme
	 * au cadre II du 2033-C (FixedAsset2033Lib::getAmortizationAmounts()) : les dotations seules en augmentation, les
	 * amortissements des éléments sortis et les reprises en diminution, et la fin, solde des comptes, qui ne se déduit
	 * plus des trois autres quand un compte 28 bouge sans dotation en face.
	 *
	 * - `unmatched` : les lignes qui ne se bouclent pas, avec leur écart au centime ;
	 * - `improvements` : les comptes 2817 qui portent un mouvement, alors que les améliorations du fonds ne
	 *   s'amortissent pas.
	 *
	 * @param array $movements Les mouvements de TaxReturnLib::getMovements()
	 * @param array $amortizationMovements Les dotations et les virements de TaxReturnLib::getAmortizationMovements()
	 */
	public static function computeAmortizations(array $movements, array $amortizationMovements): array {

		['amounts' => $amounts, 'unmatched' => $unmatched] = FixedAsset2033Lib::getAmortizationAmounts($movements, $amortizationMovements, array_keys(Form2143_2026Lib::AMORTIZATIONS), self::getAmortizationCategory(...));

		$improvements = array_values(array_filter(
			array_map(strval(...), array_keys($movements)),
			fn(string $accountLabel) => str_starts_with($accountLabel, Form2143_2026Lib::IMPROVEMENTS_AMORTIZATION)
		));

		$columns = ['opening', 'increase', 'decrease', 'closing'];
		$rows = array_map(fn(array $values) => array_map(fn(float $value) => (int)round($value), $values), $amounts);

		$subtotals = [];
		$cases = [];

		foreach(Form2143_2026Lib::AMORTIZATIONS_SUBTOTALS as $subtotal => $categories) {
			$subtotals[$subtotal] = self::sumRows(array_intersect_key($rows, array_flip($categories)), $columns);
		}

		$total = self::sumRows($rows, $columns);

		foreach($rows as $category => $values) {
			$cases += array_combine(Form2143_2026Lib::AMORTIZATIONS[$category], array_values($values));
		}

		foreach($subtotals as $subtotal => $values) {
			$cases += array_combine(Form2143_2026Lib::AMORTIZATIONS_SUBTOTAL_CODES[$subtotal], array_values($values));
		}

		$cases += array_combine(Form2143_2026Lib::AMORTIZATIONS_TOTAL, array_values($total));

		return [
			'rows' => $rows,
			'subtotals' => $subtotals,
			'total' => $total,
			'cases' => $cases,
			'unmatched' => $unmatched,
			'improvements' => $improvements,
		];

	}

	/**
	 * Les cases d'amortissements du 2144 dont la part des comptes 28 n'est pas la fin d'exercice des lignes du 2148 qui
	 * s'y reportent, sous la case, avec les deux montants : le 2148 compte toute la comptabilité, et le 2144 ce qu'il
	 * reste une fois l'activité annexe déclarée à part. Les deux côtés s'arrondissent chacun de leur côté, un euro
	 * d'écart n'en est donc pas un.
	 *
	 * @param array $rows Les lignes du 2148 (computeAmortizations())
	 * @param array $accounts Les comptes de chaque case du 2144 et leur solde (TaxReturnLib::compute())
	 */
	public static function getAmortizationsClosingGaps(array $rows, array $accounts): array {

		$gaps = [];

		foreach(Form2143_2026Lib::AMORTIZATIONS_BALANCE_SHEET as $case => [$categories, $cases]) {

			$amortizations = array_sum(array_map(fn(string $category) => $rows[$category]['closing'], $categories));

			$balance = 0.0;

			foreach($cases as $balanceSheetCase) {
				foreach($accounts[$balanceSheetCase] as $accountLabel => $amount) {
					if(str_starts_with((string)$accountLabel, '28')) {
						$balance -= $amount;
					}
				}
			}

			$balanceSheet = (int)round($balance);

			if(abs($amortizations - $balanceSheet) > 1) {
				$gaps[$case] = [
					'amortizations' => $amortizations,
					'balanceSheet' => $balanceSheet,
				];
			}

		}

		return $gaps;

	}

	private static function getAmortizationCategory(string $accountLabel): string {
		return ProvisionLib::getCategory($accountLabel, Form2143_2026Lib::AMORTIZATION_ACCOUNTS);
	}

	/**
	 * Les lignes du cadre A qui ne se bouclent pas, sous la case de leur fin d'exercice, avec l'écart arrondi à l'euro.
	 */
	public static function getAmortizationGaps(array $amortizations): array {

		$gaps = [];

		foreach($amortizations['unmatched'] as $category => $difference) {
			$gaps[Form2143_2026Lib::AMORTIZATIONS[$category][3]] = (int)round($difference);
		}

		return $gaps;

	}

	/**
	 * Le 2148, cadre B, depuis les lignes du registre, lues comme au cadre B de la 2139-E
	 * (ProvisionLib::getExcessMovement()) : les dotations de l'exercice, et en reprise celles de l'exercice et, pour un
	 * bien sorti, les dérogatoires qu'il portait encore. Le cadre ventile chaque ligne en colonnes par mode, là où la
	 * 2139-E n'a qu'une dotation et une reprise par nature : d'où sa boucle propre.
	 *
	 * Un bien au mode fiscal dégressif va dans les colonnes du mode dégressif, tout autre dans celles du différentiel
	 * de durée : le registre ne sépare pas ce que le mode et la durée font chacun dans un même dérogatoire. Il ne
	 * connaît pas l'amortissement fiscal exceptionnel, dont les colonnes restent vides. Les frais d'acquisition de titres
	 * n'ont qu'une colonne de dotations et une de reprises.
	 *
	 * `total` et `sums` ont la forme de ProvisionLib::computeExcess(), pour que le contrôle `excess` compare le cadre
	 * au compte 145 de la même façon (ProvisionLib::getGaps()).
	 *
	 * @param array $amortizations Les lignes de AmortizationLib::getByFinancialYear($eFinancialYear, 'asset')
	 */
	public static function computeExcess(\financialYear\FinancialYear $eFinancialYear, array $amortizations): array {

		$amounts = array_fill_keys(array_keys(Form2143_2026Lib::EXCESS), array_fill(0, 7, 0.0));

		foreach($amortizations as $amortization) {

			$eAsset = $amortization['asset'];
			$category = ProvisionLib::getCategory((string)$eAsset['accountLabel'], Form2143_2026Lib::EXCESS_CATEGORIES);

			if($category === NULL) {
				continue;
			}

			$isDegressive = (
				$eAsset['fiscalMode'] === \asset\Asset::DEGRESSIVE and
				$category !== Form2143_2026Lib::PARTICIPATION_COSTS
			);

			$movement = ProvisionLib::getExcessMovement($eFinancialYear, $amortization);

			$amounts[$category][$isDegressive ? 1 : 0] += $movement['dotation'];
			$amounts[$category][$isDegressive ? 4 : 3] += $movement['recovery'];

		}

		$sums = ['dotation' => 0.0, 'recovery' => 0.0];
		$rows = [];

		foreach($amounts as $category => $values) {

			$sums['dotation'] += $values[0] + $values[1] + $values[2];
			$sums['recovery'] += $values[3] + $values[4] + $values[5];

			$row = array_map(fn(float $value) => (int)round($value), $values);
			$row[6] = $row[0] + $row[1] + $row[2] - $row[3] - $row[4] - $row[5];

			$rows[$category] = $row;

		}

		$subtotals = [];

		foreach(Form2143_2026Lib::EXCESS_SUBTOTALS as $subtotal => $categories) {
			$subtotals[$subtotal] = self::sumRows(array_intersect_key($rows, array_flip($categories)), range(0, 6));
		}

		$total = self::sumRows($rows, range(0, 6));

		$unventilated = [
			$total[0] + $total[1] + $total[2],
			$total[3] + $total[4] + $total[5],
		];
		$unventilated[2] = $unventilated[0] - $unventilated[1];

		$cases = [];

		foreach($rows as $category => $values) {
			foreach(Form2143_2026Lib::EXCESS[$category] as $position => $code) {
				if($code !== NULL) {
					$cases[$code] = $values[$position];
				}
			}
		}

		foreach($subtotals as $subtotal => $values) {
			$cases += array_combine(Form2143_2026Lib::EXCESS_SUBTOTAL_CODES[$subtotal], $values);
		}

		$cases += array_combine(Form2143_2026Lib::EXCESS_TOTAL, $total);
		$cases += array_combine(Form2143_2026Lib::EXCESS_UNVENTILATED, $unventilated);

		return [
			'rows' => $rows,
			'subtotals' => $subtotals,
			'total' => [
				'dotation' => $unventilated[0],
				'recovery' => $unventilated[1],
			],
			'sums' => array_map(fn(float $value) => round($value, 2), $sums),
			'cases' => $cases,
			'isEmpty' => (array_filter($cases) === [] and array_filter($sums) === []),
		];

	}

	/**
	 * Le 2148, cadre C : les frais d'émission d'emprunt à étaler, 481 hors 4811 comme en IE, que leur étalement crédite.
	 *
	 * @param array $movements Les mouvements de TaxReturnLib::getMovements()
	 */
	public static function computeLoanCosts(array $movements): array {

		$dotation = 0.0;
		$end = 0.0;

		foreach($movements as $accountLabel => $movement) {

			$accountLabel = (string)$accountLabel;

			if(
				str_starts_with($accountLabel, Form2143_2026Lib::LOAN_COSTS_ACCOUNT) === FALSE or
				str_starts_with($accountLabel, Form2143_2026Lib::LOAN_COSTS_EXCLUDED)
			) {
				continue;
			}

			$dotation += $movement['credit'];
			$end += $movement['opening'] + $movement['debit'] - $movement['credit'];

		}

		return array_combine(Form2143_2026Lib::LOAN_COSTS, [(int)round($dotation), (int)round($end)]);

	}

	/**
	 * Les cessions d'animaux reproducteurs de l'exercice, ventes des fiches en 241 : HP additionne leur prix, HQ leur
	 * valeur comptable, brut moins amortissements comptables, la valeur fiscale n'entrant pas au compte de résultat. Une
	 * mort, une mise au rebut, un apport ou un prélèvement ne sont pas les « transactions habituelles » que la notice
	 * 2142-NOT-SD y range, et restent en autres produits et autres charges. Une vente sans prix aussi, nommée sous
	 * `unpriced` : sa valeur comptable sans son prix ferait de HQ une perte qu'elle n'est pas.
	 *
	 * @param array $disposals Les cessions de FixedAssetLib::getDisposals()
	 * @return array{transfers: array<string, float>, unpriced: list<array>}
	 */
	public static function getBreedingDisposals(array $disposals): array {

		$price = 0.0;
		$bookValue = 0.0;
		$unpriced = [];

		foreach($disposals as $disposal) {

			if(
				$disposal['type'] !== 'asset' or
				$disposal['disposalReason'] !== \asset\Asset::SALE or
				str_starts_with((string)$disposal['accountLabel'], Form2143_2026Lib::BREEDING_ASSETS) === FALSE
			) {
				continue;
			}

			if($disposal['price'] === NULL) {
				$unpriced[] = [
					'asset' => $disposal['asset'],
					'description' => $disposal['description'],
					'date' => $disposal['date'],
				];
				continue;
			}

			$price += $disposal['price'];
			$bookValue += $disposal['gross'] - $disposal['economic'];

		}

		$transfers = array_filter([
			'HP' => round($price, 2),
			'HQ' => round($bookValue, 2),
		]);

		return [
			'transfers' => $transfers,
			'unpriced' => $unpriced,
		];

	}

	/**
	 * Le 2152, plus et moins-values : les cessions du cadre E de la 2139 (FixedAssetLib::getDisposals()), classées par
	 * les mêmes règles (article 39 duodecies du CGI), dans la présentation du Cerfa.
	 *
	 * Chaque bien va en « II · Autres immobilisations », la fiche ne disant pas qu'un bien est un terrain à bâtir
	 * (lignes 1 à 4). Les amortissements pratiqués en franchise d'impôt (colonne 4) comptent les dérogatoires et les
	 * amortissements réputés des exercices au micro ou au forfait (notice 2142-NOT-SD, colonne 4), et la valeur
	 * résiduelle (colonne 6) est la valeur d'origine moins ces amortissements. Un bien acheté au micro garde sa valeur
	 * d'origine en colonne 2, là où la notice demande sa valeur nette au passage au réel : la colonne 6 est la même.
	 *
	 * La 2139 retire de la valeur nette les amortissements irrégulièrement différés, qui majorent la plus-value à court
	 * terme ; le 2152 les porte à part, ligne 15. Les mouvements des provisions sur titres, que la 2139 range parmi les
	 * cessions, vont aux lignes 19 et 20. Les nettes A et C de la ligne 22 sont donc celles du cadre E, et chaque
	 * colonne 10 est la somme des colonnes 11 et 12 de sa ligne, l'arrondi par case (R50) pouvant l'écarter d'un euro
	 * du prix moins la valeur résiduelle. Les lignes 14, 16, 17 et 21 restent à zéro : la réévaluation légale, les
	 * amortissements exclus des charges déductibles et la déduction pour investissement ne se lisent sur aucune fiche.
	 *
	 * - `disposals` : une ligne par cession, la cession de la 2139 sous `disposal` et ses colonnes sous `cases`
	 *   (Form2143_2026Lib::DISPOSAL_COLUMNS), NULL quand elle ne les sert pas. Une cession non classée laisse les
	 *   colonnes 10 à 12 vides ;
	 * - `totals` : la ligne 13 ;
	 * - `lines` : les lignes 14 à 21 sous leur numéro, chacune en `short` et `long`, NULL dans la colonne qu'elle ne
	 *   sert pas ; la ligne 20 en positif ;
	 * - `net` : la ligne 22, `short` (A) et `long` (C).
	 *
	 * @param array $disposals Les cessions de FixedAssetLib::getDisposals()
	 */
	public static function computeDisposals(array $disposals): array {

		$rows = [];
		$lines = array_map(fn(array $columns) => ['short' => in_array('short', $columns, TRUE) ? 0 : NULL, 'long' => in_array('long', $columns, TRUE) ? 0 : NULL], Form2143_2026Lib::DISPOSAL_LINES);

		foreach($disposals as $disposal) {

			if($disposal['type'] === 'provision') {
				$line = match($disposal['way']) {
					FixedAssetLib::PROVISION_RECOVERY, FixedAssetLib::PROVISION_DISPOSAL => Form2143_2026Lib::DISPOSAL_LINE_RECOVERED,
					FixedAssetLib::PROVISION_DOTATION => Form2143_2026Lib::DISPOSAL_LINE_SUBTRACTED,
				};
				$lines[$line]['long'] += (int)round(abs($disposal['result']));
				continue;
			}

			$row = self::getDisposalRow($disposal);

			if($row['cases']['short'] !== NULL) {
				$lines[Form2143_2026Lib::DISPOSAL_LINE_DEFERRED]['short'] += $row['deferred'];
			}

			$rows[] = ['disposal' => $disposal, 'cases' => $row['cases']];

		}

		$totals = array_fill_keys(array_keys(Form2143_2026Lib::DISPOSAL_COLUMNS), 0);

		foreach($rows as $row) {
			foreach($row['cases'] as $column => $value) {
				$totals[$column] += (int)$value;
			}
		}

		$net = ['short' => $totals['short'], 'long' => $totals['long']];

		foreach($lines as $line => $values) {
			foreach($values as $column => $value) {
				$net[$column] += ($line === Form2143_2026Lib::DISPOSAL_LINE_SUBTRACTED) ? -(int)$value : (int)$value;
			}
		}

		return [
			'disposals' => $rows,
			'totals' => $totals,
			'lines' => $lines,
			'net' => $net,
		];

	}

	/**
	 * Les colonnes d'une cession au 2152, et ses amortissements différés en euros entiers, que la ligne 15 additionne.
	 * Un sinistre indemnisé après l'exercice de la sortie ne se constate que dans l'exercice de l'accord
	 * (FixedAssetLib::classifyLoss()) : il ne sert ici aucune valeur.
	 */
	private static function getDisposalRow(array $disposal): array {

		$isIndemnityAfter = (
			$disposal['type'] === 'asset' and
			$disposal['isIndemnityAfter']
		);

		if($isIndemnityAfter) {
			$gross = NULL;
			$amortization = NULL;
			$residual = NULL;
		} else if($disposal['type'] === 'operation') {
			$gross = NULL;
			$amortization = NULL;
			$residual = $disposal['netValue'];
		} else {
			$gross = $disposal['gross'];
			$amortization = ($gross === NULL) ? NULL : $disposal['economic'] + $disposal['excess'] + $disposal['reputed'] + $disposal['fiscalBefore'];
			$residual = ($gross === NULL) ? NULL : $gross - $amortization;
		}

		$price = $isIndemnityAfter ? NULL : $disposal['price'];
		$deferred = ($disposal['type'] === 'asset') ? (int)round($disposal['deferred']) : 0;

		$cases = array_fill_keys(array_keys(Form2143_2026Lib::DISPOSAL_COLUMNS), NULL);
		$cases['gross'] = ($gross === NULL) ? NULL : (int)round($gross);
		$cases['amortization'] = ($amortization === NULL) ? NULL : (int)round($amortization);
		$cases['residual'] = ($residual === NULL) ? NULL : (int)round($residual);
		$cases['price'] = ($price === NULL) ? NULL : (int)round($price);

		if($disposal['isClassified']) {
			$terms = self::getDisposalTerms($disposal['cases'], $deferred);
			$cases['short'] = (int)$terms['short'];
			$cases['long'] = (int)$terms['long'];
			$cases['result'] = $cases['short'] + $cases['long'];
		}

		return [
			'cases' => $cases,
			'deferred' => $deferred,
		];

	}

	/**
	 * Ce que le 2152 retient d'une cession classée : la plus ou moins-value nette à court terme (colonne 11), à long
	 * terme (colonne 12), et les amortissements irrégulièrement différés de la ligne 15. Le cadre E de la 2139 compte
	 * les différés dans le court terme (FixedAssetLib::classify()), le 2152 les retire de sa colonne 11 pour les porter
	 * à part : la ligne du feuillet et le détail de la cession lisent tous deux ce partage.
	 *
	 * @param array $amounts Les montants du cadre E par colonne, en euros (`amounts`) ou arrondis par case (`cases`)
	 * @param float $deferred Les amortissements différés de la cession, 0 pour ce qui n'est pas une fiche du registre
	 */
	public static function getDisposalTerms(array $amounts, float $deferred): array {

		return [
			'short' => $amounts[FixedAssetLib::SHORT_GAIN] - $amounts[FixedAssetLib::SHORT_LOSS] - $deferred,
			'long' => $amounts[FixedAssetLib::LONG_GAIN] - $amounts[FixedAssetLib::LONG_LOSS],
			'deferred' => $deferred,
		];

	}

	private static function sumRows(array $rows, array $columns): array {

		$total = array_fill_keys($columns, 0);

		foreach($rows as $values) {
			foreach($columns as $column) {
				$total[$column] += $values[$column];
			}
		}

		return $total;

	}

}
?>
