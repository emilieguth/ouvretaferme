<?php
namespace taxReturn;

/**
 * Le 2139-E de la liasse fiscale (incrément 2), relevé des provisions.
 *
 * Le cadre A se calcule depuis les comptes, comme la 2139-A (R44) ; le cadre B ventile les
 * amortissements dérogatoires par catégorie de bien et ne peut venir que du registre (R47) ; le
 * cadre C n'est jamais calculé (R48). Spécification validée le 25/09/2026.
 *
 * Tout est pur : le calcul se teste sans base (Provision.t.php).
 */
class ProvisionLib {

	const EXCESS = 'excess';
	const COWS = 'cows';
	const REGULATED = 'regulated';
	const RISKS = 'risks';
	const FIXED_ASSETS = 'fixedAssets';
	const STOCKS = 'stocks';
	const CUSTOMERS = 'customers';
	const OTHERS = 'others';

	/**
	 * Les lignes du cadre A dans l'ordre du formulaire, et les comptes qui les remplissent. Un compte
	 * va à la ligne dont le préfixe est le plus long : 145 aux dérogatoires avant 14, 491 aux clients
	 * avant 49. La ligne des vaches laitières et allaitantes n'a aucun compte dans le plan comptable
	 * agricole, qui range cette provision avec les autres provisions réglementées (148, règlement
	 * ANC 2022-06) : elle se saisit, et ce qu'elle porte se retire de la ligne suivante (withCows()).
	 */
	const LINES = [
		self::EXCESS => ['145'],
		self::COWS => [],
		self::REGULATED => ['14'],
		self::RISKS => ['15'],
		self::FIXED_ASSETS => ['29'],
		self::STOCKS => ['39'],
		self::CUSTOMERS => ['491'],
		self::OTHERS => ['49', '59'],
	];

	/**
	 * Les familles du formulaire, qui portent chacune un titre de chapitre.
	 */
	const CHAPTERS = [
		'regulated' => [self::EXCESS, self::COWS, self::REGULATED],
		'risks' => [self::RISKS],
		'depreciations' => [self::FIXED_ASSETS, self::STOCKS, self::CUSTOMERS, self::OTHERS],
	];

	/**
	 * La provision pour hausse des prix, interdite aux exploitants agricoles (art. 72 C du CGI, R45).
	 */
	const PRICE_INCREASE = '143';

	/**
	 * La provision pour augmentation de la valeur des stocks de vaches laitières et allaitantes
	 * (article 73 A du CGI) : le début, la dotation et la reprise se saisissent, la fin s'en déduit.
	 * Elle ne peut excéder 15 000 € par exercice, plafond que multiplie le nombre d'associés
	 * exploitants d'un GAEC ou d'une EARL, dans la limite de quatre.
	 */
	const COWS_COLUMNS = ['start', 'dotation', 'recovery'];
	const COWS_CEILING = 15000;
	const COWS_ASSOCIATES = 4;
	const COWS_MULTIPLIED = [\structure\StructureSetting::CATEGORIE_GAEC, 6598];

	/**
	 * La minoration de la provision et de son plafond, en pour cent, par année de clôture, quand l'exploitant n'est
	 * partie à la clôture à aucun engagement contractuel pluriannuel de vente des articles L. 631-24 à L. 631-26 du
	 * code rural et de la pêche maritime : 10 % pour l'exercice clos en 2025, 20 % pour celui clos en 2026, 25 % pour
	 * ceux clos à compter de 2027 (CGI, art. 73 A, I, quatrième alinéa). Un exercice clos en
	 * 2024 n'en connaît aucune.
	 */
	const COWS_REDUCTIONS = [2025 => 10, 2026 => 20, 2027 => 25];

	/**
	 * Les années de clôture des exercices au titre desquels la provision peut être pratiquée, la première et la dernière
	 * (CGI, art. 73 A, III, premier alinéa).
	 */
	const COWS_YEARS = [2024, 2028];

	/**
	 * La seule année de clôture où la provision croise la déduction de 150 € par vache du I de l'article 70 de la loi
	 * n° 2023-1322 du 29 décembre 2023, ouverte aux exercices clos du 1er janvier 2023 au 31 décembre 2024 (son II).
	 * La provision en est exclusive (CGI, art. 73 A, III, second alinéa).
	 */
	const COWS_DEDUCTION_YEAR = 2024;

	const INTANGIBLE = 'intangible';
	const LAND = 'land';
	const BUILDINGS = 'buildings';
	const TECHNICAL = 'technical';
	const GENERAL = 'general';
	const TRANSPORT = 'transport';
	const OTHER_TANGIBLE = 'otherTangible';

	/**
	 * Les catégories du cadre B et les classes de compte des biens qui y vont (R47). Même règle du
	 * préfixe le plus long : 2181 et 2182 avant 21.
	 */
	const CATEGORIES = [
		self::INTANGIBLE => ['20'],
		self::LAND => ['211', '212'],
		self::BUILDINGS => ['213', '214'],
		self::TECHNICAL => ['215'],
		self::GENERAL => ['2181'],
		self::TRANSPORT => ['2182'],
		self::OTHER_TANGIBLE => ['21', '24'],
	];

	/**
	 * Le cadre A, depuis les mouvements de TaxReturnLib::getMovements().
	 *
	 * Une provision est un compte de passif, ou une dépréciation un compte d'actif soustractif : tous
	 * se lisent au crédit. Le début est le solde des à-nouveaux, les dotations les crédits de
	 * l'exercice, les reprises les débits, et la fin s'en déduit, toujours égale au solde de clôture.
	 *
	 * - `lines` : pour chaque ligne, ses comptes avec leurs quatre montants au centime, et les quatre
	 *   cases arrondies de la ligne ;
	 * - `total` : les cases arrondies additionnées (R50) ;
	 * - `isEmpty` : aucun montant, le tableau est néant (R49).
	 *
	 * @param array $lineAccounts Les lignes du formulaire et leurs comptes, celles de la 2139-E par défaut : le 2149
	 * de la 2143 a les siennes (Form2143_2026Lib::PROVISION_ACCOUNTS), qui gardent les clés des lignes partagées
	 */
	public static function computeProvisions(array $movements, array $lineAccounts = self::LINES): array {

		$lines = [];

		foreach(array_keys($lineAccounts) as $line) {
			$lines[$line] = [
				'accounts' => [],
			];
		}

		foreach($movements as $accountLabel => $movement) {

			$line = self::getLine((string)$accountLabel, $lineAccounts);

			if($line === NULL) {
				continue;
			}

			$amounts = [
				'start' => round(-$movement['opening'], 2),
				'dotation' => round($movement['credit'], 2),
				'recovery' => round($movement['debit'], 2),
			];
			$amounts['end'] = round($amounts['start'] + $amounts['dotation'] - $amounts['recovery'], 2);

			if(array_filter($amounts) === []) {
				continue;
			}

			$lines[$line]['accounts'][(string)$accountLabel] = $amounts;

		}

		$total = array_fill_keys(['start', 'dotation', 'recovery', 'end'], 0);

		foreach($lines as $line => $values) {

			$cases = array_fill_keys(['start', 'dotation', 'recovery', 'end'], 0);

			foreach($cases as $case => $value) {
				$cases[$case] = (int)round(array_sum(array_column($values['accounts'], $case)));
				$total[$case] += $cases[$case];
			}

			$lines[$line]['cases'] = $cases;

		}

		return self::withCows([
			'lines' => $lines,
			'total' => $total,
			'isEmpty' => (array_filter(array_column($lines, 'accounts')) === []),
		], []);

	}

	/**
	 * Le cadre A avec la ligne saisie de la provision de l'article 73 A, qui se retire des autres provisions
	 * réglementées (withEntered()).
	 *
	 * @param array $cows Les colonnes saisies, en euros entiers : `start`, `dotation`, `recovery`
	 */
	public static function withCows(array $provisions, array $cows): array {
		return self::withEntered($provisions, self::REGULATED, [self::COWS => $cows]);
	}

	/**
	 * Des lignes saisies, et la ligne de comptes d'où elles se retirent.
	 *
	 * Une provision réglementée est comptabilisée (BOI-BA-BASE-20-30-20-20, § 50), comme toute provision : ce que porte
	 * une ligne saisie est déjà dans les comptes, donc à la ligne qui les reçoit, d'où il se retire. Le total ne change
	 * pas. La ligne de comptes se recalcule de ses comptes à chaque appel, qui peut donc se répéter.
	 *
	 * @param string $from La ligne de comptes d'où les lignes saisies se retirent
	 * @param array<string, array> $entered Les colonnes saisies de chaque ligne, en euros entiers : `start`, `dotation`,
	 * `recovery` (COWS_COLUMNS), la fin s'en déduisant
	 */
	public static function withEntered(array $provisions, string $from, array $entered): array {

		$taken = array_fill_keys(['start', 'dotation', 'recovery', 'end'], 0);

		foreach($entered as $line => $values) {

			$cases = [];

			foreach(self::COWS_COLUMNS as $column) {
				$cases[$column] = (int)($values[$column] ?? 0);
			}

			$cases['end'] = $cases['start'] + $cases['dotation'] - $cases['recovery'];

			$provisions['lines'][$line]['entries'] = $values;
			$provisions['lines'][$line]['cases'] = $cases;

			foreach($cases as $column => $value) {
				$taken[$column] += $value;
			}

		}

		foreach($taken as $column => $value) {

			$accounts = (int)round(array_sum(array_column($provisions['lines'][$from]['accounts'], $column)));

			$provisions['lines'][$from]['cases'][$column] = $accounts - $value;

		}

		return $provisions;

	}

	/**
	 * Le plafond de la provision de l'article 73 A pour l'exercice. Le nombre d'associés exploitants
	 * n'est pas connu : celui des associés personnes physiques le majore, et une dotation qui dépasse
	 * ce plafond-là dépasse à coup sûr celui du texte.
	 */
	public static function getCowsCeiling(?int $legalCategory, int $associates): int {

		if(in_array($legalCategory, self::COWS_MULTIPLIED, TRUE) === FALSE) {
			return self::COWS_CEILING;
		}

		return self::COWS_CEILING * max(1, min($associates, self::COWS_ASSOCIATES));

	}

	/**
	 * La minoration de la provision de l'article 73 A sans engagement contractuel pluriannuel de vente, en pour cent,
	 * pour un exercice clos à cette date (COWS_REDUCTIONS).
	 */
	public static function getCowsReduction(string $endDate): int {

		$year = (int)substr($endDate, 0, 4);
		$reduction = 0;

		foreach(self::COWS_REDUCTIONS as $from => $value) {
			if($year >= $from) {
				$reduction = $value;
			}
		}

		return $reduction;

	}

	/**
	 * Les écarts de la ligne saisie de la provision de l'article 73 A :
	 * - `cows` : les colonnes où elle dépasse ce que portent les comptes de provisions réglementées ;
	 * - `cowsReduction` : dès qu'une dotation est saisie sur un exercice qui connaît une minoration, la dotation, le taux,
	 *   le plafond minoré, et la provision que donnerait la dotation si elle était la hausse de valeur avant minoration,
	 *   bornée au plafond. La case porte la provision pratiquée, donc déjà minorée sans engagement contractuel
	 *   pluriannuel de vente ; que l'exploitant y soit partie, et ce que la dotation saisie compte, seul le déclarant le
	 *   sait, et aucune case ne le dit ;
	 * - `cowsCeiling` : la dotation, le plafond et le plafond minoré, quand elle dépasse le plafond minoré. Sans
	 *   engagement, c'est lui qui s'applique (CGI, art. 73 A, I, quatrième alinéa) ;
	 * - `cowsClosed` : la dotation et l'année de clôture, quand une dotation est saisie sur un exercice clos hors des
	 *   années que la provision ouvre (COWS_YEARS). Ni minoration ni plafond ne se disent alors ;
	 * - `cowsDeduction` : la dotation et l'année de clôture, quand une dotation est saisie sur un exercice clos en
	 *   COWS_DEDUCTION_YEAR. Que l'exploitant ait pratiqué la déduction de l'article 70 de la loi de finances pour 2024,
	 *   seul le déclarant le sait : le dépôt ne la connaît pas.
	 *
	 * @param int $ceiling Le plafond de l'exercice, avant minoration (getCowsCeiling())
	 * @param string $endDate La clôture de l'exercice, dont l'année ouvre la provision et fixe la minoration (getCowsReduction())
	 */
	public static function getCowsGaps(array $provisions, int $ceiling, string $endDate): array {

		$gaps = [
			'cows' => [],
			'cowsReduction' => [],
			'cowsCeiling' => [],
			'cowsClosed' => [],
			'cowsDeduction' => [],
		];

		foreach($provisions['lines'][self::REGULATED]['cases'] as $column => $value) {
			if($value < 0) {
				$gaps['cows'][] = $column;
			}
		}

		$dotation = $provisions['lines'][self::COWS]['cases']['dotation'];
		$year = (int)substr($endDate, 0, 4);

		if($year < self::COWS_YEARS[0] or $year > self::COWS_YEARS[1]) {

			if($dotation > 0) {
				$gaps['cowsClosed'] = [
					'dotation' => $dotation,
					'year' => $year,
				];
			}

			return $gaps;

		}

		if($dotation > 0 and $year === self::COWS_DEDUCTION_YEAR) {
			$gaps['cowsDeduction'] = [
				'dotation' => $dotation,
				'year' => $year,
			];
		}

		$reduction = self::getCowsReduction($endDate);
		$reducedCeiling = self::reduceCows($ceiling, $reduction);

		if($dotation > 0 and $reduction > 0) {
			$gaps['cowsReduction'] = [
				'dotation' => $dotation,
				'reduction' => $reduction,
				'year' => $year,
				'reducedCeiling' => $reducedCeiling,
				'reduced' => self::reduceCows(min($dotation, $ceiling), $reduction),
			];
		}

		if($dotation > $reducedCeiling) {
			$gaps['cowsCeiling'] = [
				'dotation' => $dotation,
				'ceiling' => $ceiling,
				'reducedCeiling' => $reducedCeiling,
				'reduction' => $reduction,
				'year' => $year,
			];
		}

		return $gaps;

	}

	private static function reduceCows(int $amount, int $reduction): int {
		return (int)round($amount * (100 - $reduction) / 100);
	}

	/**
	 * @param array $lines Les lignes du formulaire et leurs comptes, celles de la 2139-E par défaut
	 */
	public static function getLine(string $accountLabel, array $lines = self::LINES): ?string {
		return self::getLongestPrefix($accountLabel, $lines);
	}

	/**
	 * @param array $categories Les catégories du formulaire, celles de la 2139-E par défaut
	 */
	public static function getCategory(string $accountLabel, array $categories = self::CATEGORIES): ?string {
		return self::getLongestPrefix($accountLabel, $categories);
	}

	/**
	 * Le cadre B, depuis les lignes du registre de AmortizationLib::getByFinancialYear() (R47).
	 *
	 * Les dotations sont celles de l'exercice. Les reprises comptent celles de l'exercice et, pour un
	 * bien sorti pendant l'exercice, les dérogatoires qu'il portait encore : la cession les reprend
	 * tous (AssetLib::recoverExcess()), et le tableau des amortissements les laisse en fin d'exercice.
	 *
	 * @param array $categoryAccounts Les catégories du formulaire et leurs classes de compte, celles de la 2139-E par
	 * défaut : la 2033 a les siennes (Form2033_2026Lib::CATEGORIES)
	 */
	public static function computeExcess(\financialYear\FinancialYear $eFinancialYear, array $amortizations, array $categoryAccounts = self::CATEGORIES): array {

		$categories = [];

		foreach(array_keys($categoryAccounts) as $category) {
			$categories[$category] = [
				'dotation' => 0.0,
				'recovery' => 0.0,
			];
		}

		foreach($amortizations as $amortization) {

			$eAsset = $amortization['asset'];
			$category = self::getCategory((string)$eAsset['accountLabel'], $categoryAccounts);

			if($category === NULL) {
				continue;
			}

			$movement = self::getExcessMovement($eFinancialYear, $amortization);

			$categories[$category]['dotation'] += $movement['dotation'];
			$categories[$category]['recovery'] += $movement['recovery'];

		}

		$total = [
			'dotation' => 0,
			'recovery' => 0,
		];

		$sums = [
			'dotation' => 0.0,
			'recovery' => 0.0,
		];

		foreach($categories as $category => $values) {

			$values = array_map(fn($value) => round($value, 2), $values);

			$categories[$category] = $values + [
				'cases' => [
					'dotation' => (int)round($values['dotation']),
					'recovery' => (int)round($values['recovery']),
				],
			];

			foreach(['dotation', 'recovery'] as $case) {
				$total[$case] += $categories[$category]['cases'][$case];
				$sums[$case] += $values[$case];
			}

		}

		return [
			'categories' => $categories,
			'total' => $total,
			'sums' => array_map(fn($value) => round($value, 2), $sums),
			'isEmpty' => ($total['dotation'] === 0 and $total['recovery'] === 0 and array_filter($sums) === []),
		];

	}

	/**
	 * La dotation et la reprise dérogatoires d'une ligne du registre sur l'exercice, comme computeExcess() les compte.
	 * Le 2148 de la 2143 les lit de même, puis les ventile par mode.
	 *
	 * @return array{dotation: float, recovery: float}
	 */
	public static function getExcessMovement(\financialYear\FinancialYear $eFinancialYear, array $amortization): array {

		$eAsset = $amortization['asset'];

		$isDisposed = (
			$eAsset['endedDate'] !== NULL and
			$eAsset['endedDate'] >= $eFinancialYear['startDate'] and
			$eAsset['endedDate'] <= $eFinancialYear['endDate']
		);

		$recovery = (float)$amortization['excess']['currentFinancialYearRecovery'];

		if($isDisposed) {
			$recovery += (float)$amortization['excess']['endFinancialYearValue'];
		}

		return [
			'dotation' => (float)$amortization['excess']['currentFinancialYearAmortization'],
			'recovery' => $recovery,
		];

	}

	/**
	 * Les écarts du 2139-E (R19), sans rien corriger. Le cadre I du 2033-D en lit `excess`.
	 *
	 * - `priceIncrease` : les comptes 143 qui portent un solde ou un mouvement (R45) ;
	 * - `excess` : le cadre B et le compte 145 quand ils diffèrent une fois arrondis (R47), dotations
	 *   comme reprises, et si l'écart ne vient que des arrondis, comme l'écart entre l'actif et le passif.
	 */
	public static function getGaps(array $provisions, array $excess): array {

		$gaps = [
			'priceIncrease' => [],
			'excess' => [],
		];

		foreach($provisions['lines'][self::REGULATED]['accounts'] as $accountLabel => $amounts) {
			if(str_starts_with((string)$accountLabel, self::PRICE_INCREASE)) {
				$gaps['priceIncrease'][] = (string)$accountLabel;
			}
		}

		$accounts = $provisions['lines'][self::EXCESS]['accounts'];

		foreach(['dotation', 'recovery'] as $case) {

			$account = round(array_sum(array_column($accounts, $case)), 2);

			if($excess['total'][$case] !== (int)round($account)) {

				$gaps['excess'][$case] = [
					'register' => $excess['total'][$case],
					'account' => (int)round($account),
					'difference' => abs($excess['total'][$case] - (int)round($account)),
					'isRounding' => (round($excess['sums'][$case] - $account, 2) === 0.0),
				];

			}

		}

		return $gaps;

	}

	/**
	 * Le groupe du préfixe le plus long, sauf pour un compte non subdivisé dont le numéro, sans ses zéros de fin, est
	 * lui-même un préfixe de la liste : il prend ce groupe, comme `TaxReturnLib::getCase()` lit les comptes nus avant
	 * les préfixes. 28000000 peut être 280 comme 28, les zéros ne départagent pas les deux : le 2144, le 2148 et le 2149
	 * le lisent comme un 28 global, avec les autres immobilisations corporelles (audit du 14/10/2026, confirmé le
	 * 03/11/2026).
	 */
	private static function getLongestPrefix(string $accountLabel, array $groups): ?string {

		$bare = rtrim($accountLabel, '0');

		foreach($groups as $group => $prefixes) {
			if(in_array($bare, $prefixes, TRUE)) {
				return $group;
			}
		}

		$found = NULL;
		$length = 0;

		foreach($groups as $group => $prefixes) {

			foreach($prefixes as $prefix) {

				if(
					str_starts_with($accountLabel, $prefix) and
					mb_strlen($prefix) > $length
				) {
					$found = $group;
					$length = mb_strlen($prefix);
				}

			}

		}

		return $found;

	}

}
?>
