<?php
namespace overview;

/**
 * Le dossier de gestion d'un exercice clos : ce que l'année a dégagé, où est passé l'argent, ce que
 * l'exploitant a gagné, l'équilibre du bilan et l'endettement, comparés aux exercices clos qui le
 * précèdent (spécification du dossier de gestion, étage 1, R1 à R59).
 *
 * Tout se lit dans les écritures, rien ne se saisit (R4). Le bilan s'y lit en lecture fonctionnelle,
 * compte par compte (R26), et non dans les rubriques du bilan de OTF, qui est patrimonial : c'est la
 * seule lecture où le tableau de financement retombe sur la variation de la trésorerie nette (R18).
 */
class ManagementFileLib {

	// Cinq exercices au plus, celui du dossier compris (R5)
	const HISTORY = 5;

	// Les pages du dossier, dans leur ordre
	const PAGE_YEAR = 'annee';
	const PAGE_MONEY = 'argent';
	const PAGE_INCOME = 'revenu';
	const PAGE_SIG = 'soldes';
	const PAGE_BALANCE = 'equilibre';
	const PAGE_DEBT = 'endettement';
	const PAGE_PROJECTION = 'amortissements';
	const PAGE_RECEIPTS = 'recettes';
	const PAGE_THRESHOLD = 'seuil';

	// Le dossier complet, et le dossier allégé du livre des recettes (R50), avant la page du seuil quand l'exercice l'a (R54)
	const PAGES = [self::PAGE_YEAR, self::PAGE_MONEY, self::PAGE_INCOME, self::PAGE_SIG, self::PAGE_BALANCE, self::PAGE_DEBT, self::PAGE_PROJECTION];
	const PAGES_CASH_RECEIPTS = [self::PAGE_RECEIPTS, self::PAGE_MONEY];

	// Les cinq exercices qui suivent celui du dossier (R35)
	const PROJECTION_FINANCIAL_YEARS = 5;

	// Pourquoi la page des amortissements à venir n'a pas de tableau (R57, CL-52, CL-58, CL-59)
	const PROJECTION_EMPTY_NO_FIXED_ASSET = 'no-fixed-asset';
	const PROJECTION_EMPTY_NO_ASSET = 'no-asset';
	const PROJECTION_EMPTY_AMORTIZED = 'amortized';
	const PROJECTION_EMPTY_BEFORE_RESUME = 'before-resume';

	// Pourquoi l'historique s'arrête avant cinq exercices, quand le dossier le dit (R7)
	const HISTORY_STOP_VAT_IN = 'vat-in';
	const HISTORY_STOP_VAT_OUT = 'vat-out';
	const HISTORY_STOP_ACCOUNTING = 'accounting';
	const HISTORY_STOP_CASH_RECEIPTS = 'cash-receipts';

	// Un exercice précédent absent, ouvert ou sur un autre plan arrête l'historique sans que le dossier ait à le dire
	private const HISTORY_STOP_OTHER = 'other';

	const RESULT = 'result';
	const STABLE_RESOURCE = 'stable-resource';
	const STABLE_USE = 'stable-use';
	const WORKING_CAPITAL = 'working-capital';
	const TREASURY = 'treasury';

	/**
	 * La catégorie de chaque racine de compte (R27 à R29), la plus longue racine l'emportant : le 4558, le 497,
	 * le 5088, le 518 et le 5198 sortent ainsi de la catégorie de leur classe, comme les intérêts courus des
	 * emprunts, que `getCategory()` met au BFR avant de lire cette table. Un compte qu'aucune racine ne couvre
	 * (17, 18) n'a pas de catégorie : c'est un défaut du calcul (R59), que `compute()` rend dans `unclassified`.
	 */
	const CATEGORIES = [
		'10' => self::STABLE_RESOURCE,
		'11' => self::STABLE_RESOURCE,
		'12' => self::STABLE_RESOURCE,
		'13' => self::STABLE_RESOURCE,
		'14' => self::STABLE_RESOURCE,
		'15' => self::STABLE_RESOURCE,
		'16' => self::STABLE_RESOURCE,
		'20' => self::STABLE_USE,
		'21' => self::STABLE_USE,
		'22' => self::STABLE_USE,
		'23' => self::STABLE_USE,
		'24' => self::STABLE_USE,
		'25' => self::STABLE_USE,
		'26' => self::STABLE_USE,
		'27' => self::STABLE_USE,
		\account\AccountSetting::INTERESTS_TO_GET_CLASS => self::WORKING_CAPITAL,
		'28' => self::STABLE_RESOURCE,
		'29' => self::STABLE_RESOURCE,
		'3' => self::WORKING_CAPITAL,
		'39' => self::STABLE_RESOURCE,
		'4' => self::WORKING_CAPITAL,
		'455' => self::STABLE_RESOURCE,
		'4558' => self::WORKING_CAPITAL,
		'457' => self::STABLE_RESOURCE,
		'481' => self::STABLE_USE,
		'49' => self::STABLE_RESOURCE,
		'497' => self::WORKING_CAPITAL,
		'50' => self::TREASURY,
		'5088' => self::WORKING_CAPITAL,
		'51' => self::TREASURY,
		'518' => self::WORKING_CAPITAL,
		'5198' => self::WORKING_CAPITAL,
		'52' => self::TREASURY,
		'53' => self::TREASURY,
		'54' => self::TREASURY,
		'58' => self::TREASURY,
		'59' => self::STABLE_RESOURCE,
		'6' => self::RESULT,
		'7' => self::RESULT,
	];

	/**
	 * Ce que la CAF réintègre au résultat net (R13), charges et produits ensemble : un compte de charge s'y
	 * ajoute pour son solde débiteur, un compte de produit s'en retranche pour son solde créditeur, soit dans
	 * les deux cas son débit moins son crédit. Tous les comptes se lisent quel que soit l'exercice (R10).
	 */
	const CAF_ACCOUNTS = [
		\account\AccountSetting::CHARGE_AMORTIZATION_OPERATING_ACCOUNT_CLASS, \account\AccountSetting::CHARGE_AMORTIZATION_FINANCIAL_ACCOUNT_CLASS,
		\account\AccountSetting::CHARGE_AMORTIZATION_EXCEPTIONAL_ACCOUNT_CLASS,
		\account\AccountSetting::PRODUCT_AMORTIZATION_OPERATING_ACCOUNT_CLASS, \account\AccountSetting::PRODUCT_AMORTIZATION_FINANCIAL_ACCOUNT_CLASS,
		\account\AccountSetting::PRODUCT_AMORTIZATION_EXCEPTIONAL_ACCOUNT_CLASS,
		...self::GRANT_TO_RESULT_ACCOUNTS,
		\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, '775', \account\AccountSetting::PRODUCT_FINANCIAL_ASSET_VALUE_CLASS,
		\account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS, '675', \account\AccountSetting::CHARGE_FINANCIAL_ASSET_NET_VALUE_CLASS,
	];

	// La quote-part de subvention virée au résultat, au 777 sur un exercice ouvert avant 2025 (R10, R16)
	const GRANT_TO_RESULT_ACCOUNTS = [\account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS, '777'];

	// Le produit des cessions, retranché de la CAF et rendu au tableau en ressource (R13, R16)
	const DISPOSAL_ACCOUNTS = [\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, '775', \account\AccountSetting::PRODUCT_FINANCIAL_ASSET_VALUE_CLASS];

	/**
	 * Une écriture qui passe une valeur comptable cédée, ou qui reprend un amortissement ou une dépréciation,
	 * sort une immobilisation de l'actif : ses crédits d'immobilisation ne sont pas des ressources, la cession
	 * étant comptée par son produit (R16) et un bien amorti en entier sortant sans rien rapporter.
	 */
	const DISPOSAL_NET_VALUE_ACCOUNTS = [\account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS, '675', \account\AccountSetting::CHARGE_FINANCIAL_ASSET_NET_VALUE_CLASS];
	const DISPOSAL_AMORTIZATION_ACCOUNTS = [\account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS, \account\AccountSetting::ASSET_DEPRECIATION_CLASS];

	// La rémunération de l'exploitant (R21) : le plan général range celle d'un gérant au 641, avec le personnel
	const REMUNERATION_ACCOUNTS_AGRICULTURAL = ['644', ...\account\AccountSetting::EMPLOYEE_SALARY_EXCLUDED_CLASSES];
	const REMUNERATION_ACCOUNTS_GENERAL = ['644'];

	// Les comptes de l'exploitant et des associés (R23), hors intérêts courus que la catégorie met au BFR
	const OWNER_ACCOUNTS = [\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS];

	const RESULT_ALLOCATION_ACCOUNTS = [\account\AccountSetting::RETAINED_EARNINGS_CLASS, \account\AccountSetting::RESULT_CLASS];

	const CAPITAL_ACCOUNTS = [\account\AccountSetting::CAPITAL_CLASS, '104', \account\AccountSetting::SHAREHOLDERS_UNCALLED_CAPITAL_CLASS];

	const LOAN_ACCOUNTS = [\account\AccountSetting::LOANS_CLASS];

	// Les seuls comptes d'emprunts, que la phrase de R99 dit « comptes d'emprunt » : le 165 et le 166 sont des dettes
	// assimilées aux emprunts, le 167 va au bilan dans les autres fonds propres, et la phrase pousserait à les saisir
	const LOAN_BALANCE_ACCOUNTS = [\account\AccountSetting::BANK_LOANS_CLASS, '168'];

	const ASSET_ACCOUNTS = ['20', '21', '22', '23', '24', '25'];

	// Les comptes d'immobilisations que lit le bilan de clôture pour la page des amortissements à venir (R57), sans le 25
	const FIXED_ASSET_ACCOUNTS = ['20', '21', '22', '23', '24'];

	const LOAN_EXPENSE_ACCOUNTS = ['481'];

	const DIVIDEND_ACCOUNTS = ['457'];

	// Les créances et les dettes des délais de paiement, lues compte par compte (R80, R81) : un compte qui porte
	// un solde de l'autre sens, comme un 412 créditeur ou un 402 débiteur, n'entre pas
	const CUSTOMER_ACCOUNTS = ['411', '412', '413', '416', '418'];
	const SUPPLIER_ACCOUNTS = ['401', '402', '403', '408'];
	const SUPPLIER_EXCLUDED_ACCOUNTS = ['4084', '4088'];

	// Les achats et charges externes du délai fournisseurs (R81), sans les variations de stocks
	const PURCHASE_ACCOUNTS = ['60', '61', '62'];
	const PURCHASE_EXCLUDED_ACCOUNTS = ['603'];

	// La TVA des flux toutes taxes (R80, R81) : collectée et déductible de l'exercice, et les comptes d'attente où la
	// clôture de trésorerie et l'import à l'engagement portent la TVA d'une pièce pas encore réglée. La TVA déduite
	// avant règlement (44585) n'en est pas : elle se lit écriture par écriture, par `getVatDeductedUnpaid()`
	const VAT_COLLECTED_ACCOUNTS = ['4457'];
	const VAT_COLLECTED_WAITING_ACCOUNTS = ['44587', '44588'];
	const VAT_DEDUCTIBLE_ACCOUNTS = ['44566'];
	const VAT_DEDUCTIBLE_EXCLUDED_ACCOUNTS = ['445662'];
	const VAT_DEDUCTIBLE_WAITING_ACCOUNTS = ['44586', '44589'];

	// Les stocks des rotations et leurs flux (R83). Les animaux et les végétaux en terre (3112 à 3115) ne tournent pas,
	// ni les achats d'animaux (60117) qui les alimentent ; le plan général n'a pas de 30
	const SUPPLY_STOCK_ACCOUNTS_AGRICULTURAL = ['30', '31', '32'];
	const SUPPLY_STOCK_ACCOUNTS_GENERAL = ['31', '32'];
	const SUPPLY_STOCK_EXCLUDED_ACCOUNTS = ['3112', '3113', '3114', '3115'];
	const SUPPLY_FLOW_ACCOUNTS = ['601', '602', '6031', '6032'];
	const SUPPLY_FLOW_EXCLUDED_ACCOUNTS = ['60117'];
	const PRODUCT_STOCK_ACCOUNTS = ['33', '34', '35'];
	const GOODS_STOCK_ACCOUNTS = ['37'];

	const GRANT_ACCOUNTS = [\account\AccountSetting::GRANT_ASSET_CLASS];

	// Les cessions, la quote-part des subventions d'investissement et les pénalités, que le règlement ANC 2022-06
	// déplace du résultat exceptionnel au résultat d'exploitation pour un exercice ouvert à compter du 01/01/2025 (R72)
	const EXCEPTIONAL_RECLASSIFIED_ACCOUNTS = ['675', '775', '777', '6712'];

	/**
	 * L'exercice du dossier et les exercices clos qui le précèdent sans interruption, le plus récent en premier
	 * (R5). Un exercice ouvert, absent, d'une autre tenue ou sur un autre plan arrête l'historique (R7).
	 *
	 * Au livre des recettes, chaque montant reste natif, hors taxe ou toutes taxes selon l'assujettissement du
	 * jour (R52) : deux colonnes ne se comparent que si leurs exercices sont tous deux assujettis de bout en bout,
	 * ou jamais. L'historique s'arrête donc avant le premier exercice qui ne l'est pas comme celui du dossier, et
	 * un dossier dont l'assujettissement change en cours d'exercice reste seul.
	 *
	 * @param array $vatPeriods les périodes assujetties de `getVatPeriods()`, que seul le livre des recettes lit
	 */
	public static function getHistory(\financialYear\FinancialYear $eFinancialYear, array $vatPeriods): \Collection {

		$cFinancialYear = new \Collection([$eFinancialYear['id'] => $eFinancialYear]);

		$isCashReceipts = $eFinancialYear->isCashReceipts();
		$hasVat = $isCashReceipts ? self::getHasVat($eFinancialYear, $vatPeriods) : NULL;

		if($isCashReceipts and $hasVat === NULL) {
			return $cFinancialYear;
		}

		$eFinancialYearCurrent = $eFinancialYear;

		while($cFinancialYear->count() < self::HISTORY) {

			$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYearCurrent);

			if(self::getHistoryBreak($eFinancialYear, $hasVat, $eFinancialYearPrevious, $vatPeriods) !== NULL) {
				break;
			}

			$cFinancialYear[$eFinancialYearPrevious['id']] = $eFinancialYearPrevious;
			$eFinancialYearCurrent = $eFinancialYearPrevious;

		}

		return $cFinancialYear;

	}

	/**
	 * Pourquoi l'historique compte moins de cinq exercices, quand le dossier le dit au-dessus de ses tableaux
	 * (R7) : l'entrée dans l'assujettissement ou la sortie au livre des recettes, le passage d'une tenue à
	 * l'autre. Le changement le plus récent est celui qui coupe, donc il n'y a jamais qu'une raison. NULL quand
	 * l'historique est complet, quand l'exercice d'avant manque, est ouvert ou change de plan, et quand
	 * l'assujettissement change dans l'exercice du dossier, que l'en-tête de sa colonne dit déjà.
	 */
	public static function getHistoryStop(\financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYearHistory, array $vatPeriods): ?string {

		if($cFinancialYearHistory->count() >= self::HISTORY) {
			return NULL;
		}

		$hasVat = $eFinancialYear->isCashReceipts() ? self::getHasVat($eFinancialYear, $vatPeriods) : NULL;

		if($eFinancialYear->isCashReceipts() and $hasVat === NULL) {
			return NULL;
		}

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($cFinancialYearHistory->last());

		$stop = self::getHistoryBreak($eFinancialYear, $hasVat, $eFinancialYearPrevious, $vatPeriods);

		return ($stop === self::HISTORY_STOP_OTHER) ? NULL : $stop;

	}

	/**
	 * Ce qui empêche l'exercice d'avant d'entrer dans l'historique du dossier, NULL quand rien ne l'empêche (R7).
	 * Au livre des recettes, les montants restent natifs (R52) : un exercice qui n'est pas assujetti comme celui
	 * du dossier ne se compare pas.
	 *
	 * @param ?bool $hasVat l'assujettissement de l'exercice du dossier (`getHasVat()`), lu au livre des recettes seulement
	 */
	private static function getHistoryBreak(\financialYear\FinancialYear $eFinancialYear, ?bool $hasVat, \financialYear\FinancialYear $eFinancialYearPrevious, array $vatPeriods): ?string {

		if(
			$eFinancialYearPrevious->empty() or
			$eFinancialYearPrevious->isClosed() === FALSE or
			$eFinancialYearPrevious['plan'] !== $eFinancialYear['plan']
		) {
			return self::HISTORY_STOP_OTHER;
		}

		if($eFinancialYearPrevious['accountingMode'] !== $eFinancialYear['accountingMode']) {
			return $eFinancialYear->isCashReceipts() ? self::HISTORY_STOP_CASH_RECEIPTS : self::HISTORY_STOP_ACCOUNTING;
		}

		if($eFinancialYear->isCashReceipts() and self::getHasVat($eFinancialYearPrevious, $vatPeriods) !== $hasVat) {
			return $hasVat ? self::HISTORY_STOP_VAT_IN : self::HISTORY_STOP_VAT_OUT;
		}

		return NULL;

	}

	/**
	 * Les périodes assujetties à la TVA, du premier exercice de la structure à la fin de celui du dossier : une
	 * seule lecture, qui donne l'arrêt de l'historique et l'en-tête des recettes du dossier allégé (R7, R52), le
	 * régime de TVA de la présentation de l'exercice (R61) et la TVA ajoutée aux flux des délais de paiement (R80, R81).
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function getVatPeriods(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		$startDate = min(\financialYear\FinancialYearLib::getAll()->getColumn('startDate'));

		return \structure\ConfigurationLib::getHasVatPeriods($eStructure, $startDate, $eFinancialYear['endDate']);

	}

	// Assujetti de bout en bout (TRUE), jamais (FALSE), ou en partie (NULL), les périodes ne se chevauchant pas
	private static function getHasVat(\financialYear\FinancialYear $eFinancialYear, array $vatPeriods): ?bool {

		foreach($vatPeriods as [$startDate, $endDate]) {

			if($startDate <= $eFinancialYear['startDate'] and $endDate >= $eFinancialYear['endDate']) {
				return TRUE;
			}

			if($startDate <= $eFinancialYear['endDate'] and $endDate >= $eFinancialYear['startDate']) {
				return NULL;
			}

		}

		return FALSE;

	}

	/**
	 * Les changements d'assujettissement dans l'exercice, dans l'ordre, chacun avec le dernier jour de l'ancien
	 * régime et l'assujettissement d'après : une entrée donne « TTC jusqu'au <date>, HT ensuite », une sortie
	 * « HT jusqu'au <date>, TTC ensuite » (R52).
	 *
	 * @return array<int, array{date: string, hasVat: bool}>
	 */
	private static function getVatChanges(\financialYear\FinancialYear $eFinancialYear, array $vatPeriods): array {

		$changes = [];

		foreach($vatPeriods as [$startDate, $endDate]) {

			if($startDate > $eFinancialYear['startDate'] and $startDate <= $eFinancialYear['endDate']) {
				$changes[] = ['date' => new \DateTimeImmutable($startDate)->modify('-1 day')->format('Y-m-d'), 'hasVat' => TRUE];
			}

			if($endDate >= $eFinancialYear['startDate'] and $endDate < $eFinancialYear['endDate']) {
				$changes[] = ['date' => $endDate, 'hasVat' => FALSE];
			}

		}

		return $changes;

	}

	/**
	 * Les pages de l'exercice, dans leur ordre : celles du dossier complet en comptabilité, celles du dossier allégé
	 * au livre des recettes (R50), puis la page du seuil du micro-BA quand l'exercice la porte (R45, R54).
	 */
	public static function getPages(\financialYear\FinancialYear $eFinancialYear): array {

		$pages = $eFinancialYear->isCashReceipts() ? self::PAGES_CASH_RECEIPTS : self::PAGES;

		if($eFinancialYear->acceptMicroBaThreshold()) {
			$pages[] = self::PAGE_THRESHOLD;
		}

		return $pages;

	}

	// Une page que l'exercice n'a pas ouvre la première, comme une vue inconnue des états financiers ouvre la synthèse
	public static function getPage(array $pages, ?string $page): string {
		return in_array($page, $pages, TRUE) ? $page : $pages[0];
	}

	/**
	 * La présentation de l'exercice du dossier, en tête de « L'année » et de « Les recettes » et sur la couverture du
	 * PDF (R61, R64, R130) : les colonnes de l'exercice, un champ vide restant NULL pour que sa case disparaisse (R62).
	 * Une forme juridique hors de la liste de OTF se lit comme une autre forme (CL-118).
	 *
	 * Un exercice assujetti en partie porte le dernier changement de l'exercice, celui qui dit l'assujettissement à la
	 * clôture : le jour où il prend effet, et le sens.
	 *
	 * `changes` porte, pour le régime fiscal puis la forme juridique, chaque valeur de l'historique autre que celle
	 * du dossier, avec le libellé de colonne du dernier exercice qui la porte, la plus récente d'abord (R63) : la
	 * phrase et l'en-tête du tableau nomment l'exercice de la même façon.
	 *
	 * @param array $vatPeriods les périodes assujetties de `getVatPeriods()`
	 */
	public static function getPresentation(\Collection $cFinancialYearHistory, array $vatPeriods): array {

		$eFinancialYear = $cFinancialYearHistory->first();

		$hasVat = self::getHasVat($eFinancialYear, $vatPeriods);
		$vatChanges = ($hasVat === NULL) ? self::getVatChanges($eFinancialYear, $vatPeriods) : [];

		$changes = [];

		foreach(['taxSystem', 'legalCategory'] as $field) {

			$valuesFound = [self::getPresentationValue($eFinancialYear, $field)];

			foreach($cFinancialYearHistory as $eFinancialYearHistory) {

				$value = self::getPresentationValue($eFinancialYearHistory, $field);

				if(in_array($value, $valuesFound, TRUE) === FALSE) {
					$changes[] = ['field' => $field, 'value' => $value, 'label' => $eFinancialYearHistory->getLabel()];
					$valuesFound[] = $value;
				}

			}

		}

		return [
			'legalCategory' => self::getPresentationValue($eFinancialYear, 'legalCategory'),
			'taxSystem' => $eFinancialYear['taxSystem'],
			'vatSystem' => $eFinancialYear['vatSystem'],
			'vatFrequency' => $eFinancialYear['vatFrequency'],
			'hasVat' => $hasVat,
			'vatChangeDate' => ($vatChanges === []) ? NULL : new \DateTimeImmutable(last($vatChanges)['date'])->modify('+1 day')->format('Y-m-d'),
			'vatChangeIn' => ($vatChanges === []) ? NULL : last($vatChanges)['hasVat'],
			'startDate' => $eFinancialYear['startDate'],
			'endDate' => $eFinancialYear['endDate'],
			'months' => \taxReturn\TaxReturnLib::getMonths($eFinancialYear),
			'changes' => $changes,
		];

	}

	private static function getPresentationValue(\financialYear\FinancialYear $eFinancialYear, string $field): string|int {

		if($field === 'legalCategory' and in_array($eFinancialYear['legalCategory'], \structure\StructureSetting::CATEGORIES_JURIDIQUES, TRUE) === FALSE) {
			return \structure\StructureSetting::CATEGORIE_JURIDIQUE_AUTRE;
		}

		return $eFinancialYear[$field];

	}

	/**
	 * Le changement d'assujettissement le plus récent de l'historique d'une comptabilité, que « Les soldes » dit
	 * au-dessus de ses colonnes sans en retirer aucune (R110, CL-120, CL-145) : son sens, et
	 * - au premier jour d'un exercice, le libellé de colonne du dernier exercice d'avant (`label`) ;
	 * - en cours d'exercice, le jour du changement et la veille (`date`, `dateBefore`), ceux que la carte de
	 *   présentation donne, y compris pour une sortie en cours du dernier exercice (CL-143, CL-144).
	 * Un changement d'avant la plus ancienne colonne ne se voit dans aucune, et ne se dit pas. NULL sans changement.
	 *
	 * @param array $vatPeriods les périodes assujetties de `getVatPeriods()`
	 * @return array{in: bool, label: ?string, date: ?string, dateBefore: ?string}|null
	 */
	private static function getVatChange(\Collection $cFinancialYearHistory, array $vatPeriods): ?array {

		$startDate = $cFinancialYearHistory->last()['startDate'];
		$endDate = $cFinancialYearHistory->first()['endDate'];

		// Le premier jour de chaque nouvelle période, et l'assujettissement qu'elle ouvre
		$changes = [];

		foreach($vatPeriods as [$periodStart, $periodEnd]) {

			if($periodStart > $startDate and $periodStart <= $endDate) {
				$changes[$periodStart] = TRUE;
			}

			if($periodEnd >= $startDate and $periodEnd < $endDate) {
				$changes[new \DateTimeImmutable($periodEnd)->modify('+1 day')->format('Y-m-d')] = FALSE;
			}

		}

		if($changes === []) {
			return NULL;
		}

		ksort($changes);

		$date = array_key_last($changes);
		$in = $changes[$date];

		// Le plus récent d'abord : l'exercice qui suit celui qui ouvre au jour du changement est le dernier d'avant
		$eFinancialYearBefore = new \financialYear\FinancialYear();
		$isFirstDay = FALSE;

		foreach($cFinancialYearHistory as $eFinancialYearHistory) {

			if($isFirstDay) {
				$eFinancialYearBefore = $eFinancialYearHistory;
				break;
			}

			$isFirstDay = ($eFinancialYearHistory['startDate'] === $date);

		}

		if($eFinancialYearBefore->notEmpty()) {
			return ['in' => $in, 'label' => $eFinancialYearBefore->getLabel(), 'date' => NULL, 'dateBefore' => NULL];
		}

		return ['in' => $in, 'label' => NULL, 'date' => $date, 'dateBefore' => new \DateTimeImmutable($date)->modify('-1 day')->format('Y-m-d')];

	}

	/**
	 * Les libellés de colonne des exercices qui comptent un compte déplacé par le règlement ANC 2022-06, du plus ancien
	 * au plus récent, quand l'historique en compte aussi qui n'en portent pas : leurs résultats d'exploitation et
	 * exceptionnel ne se comparent pas aux autres (R72, CL-91). Vide quand tous les exercices en portent, ou aucun.
	 */
	public static function getExceptionalYears(\Collection $cFinancialYearHistory, array $values): array {

		$years = [];

		foreach($cFinancialYearHistory as $eFinancialYearHistory) {
			if($values[$eFinancialYearHistory['id']]['hasExceptionalReclassification']) {
				$years[] = $eFinancialYearHistory->getLabel();
			}
		}

		if(count($years) === $cFinancialYearHistory->count()) {
			return [];
		}

		return array_reverse($years);

	}

	/**
	 * Les chiffres du dossier pour chaque exercice de l'historique, indexés par exercice. Le bilan de clôture
	 * de chaque exercice ne se lit que pour la page de l'endettement, la seule qui affiche ses capitaux
	 * propres, son total et ses dettes. Le dossier allégé a ses propres calculs (R51, R53). La page du seuil ne
	 * compare pas d'exercices : elle rend le tableau de la carte (`computeMicroThreshold()`), dans les deux tenues.
	 *
	 * L'endettement porte aussi le résultat net sur les capitaux propres de clôture (R90, R91).
	 *
	 * @param array $vatPeriods les périodes assujetties de `getVatPeriods()`, lues par les recettes du livre des recettes et les délais de paiement
	 */
	public static function compute(\Collection $cFinancialYearHistory, string $page, array $vatPeriods): array {

		$eFinancialYear = $cFinancialYearHistory->first();

		if($page === self::PAGE_THRESHOLD) {
			return self::computeMicroThreshold($eFinancialYear);
		}

		if($eFinancialYear->isCashReceipts()) {

			return match($page) {
				self::PAGE_RECEIPTS => self::computeReceipts($cFinancialYearHistory, $vatPeriods),
				self::PAGE_MONEY => self::computeCashReceiptsMoney($cFinancialYearHistory),
			};

		}

		$values = [];

		// Chaque bilan de clôture reporte les soldes par tiers depuis le premier exercice : les écritures de tiers du plus récent les portent tous
		$cOperationThirdParty = ($page === self::PAGE_DEBT) ? BalanceSheetLib::getThirdPartyOperations($eFinancialYear) : new \Collection();

		foreach($cFinancialYearHistory as $eFinancialYearHistory) {

			$values[$eFinancialYearHistory['id']] = self::computeFinancialYear($eFinancialYearHistory);

			// L'assujettissement ne se lit qu'avec les périodes de `getVatPeriods()` : la TVA entre au flux des délais dès
			// que l'exercice n'est pas hors TVA de bout en bout (R80, R81, R61)
			$values[$eFinancialYearHistory['id']] += self::getPaymentDays($values[$eFinancialYearHistory['id']], self::getHasVat($eFinancialYearHistory, $vatPeriods) !== FALSE);

			if($page === self::PAGE_DEBT) {
				$values[$eFinancialYearHistory['id']] += self::computeSheet($eFinancialYearHistory, $cOperationThirdParty);
				// En entreprise individuelle, les capitaux propres suivent les prélèvements de l'exploitant, dont le travail n'est pas une charge : le ratio n'y dit rien (R91)
				$values[$eFinancialYearHistory['id']]['returnOnEquity'] = $eFinancialYearHistory->isIndividual() ?
					NULL :
					self::getRatio($values[$eFinancialYearHistory['id']]['result'], $values[$eFinancialYearHistory['id']]['equity']);
			}

		}

		return $values;

	}

	/**
	 * Ce que montrent les pages demandées, page par page, pour l'écran qui en montre une et pour le PDF qui les
	 * enchaîne : une seule lecture de l'historique, et en comptabilité un seul calcul des exercices, celui de
	 * l'endettement quand il est demandé, ses chiffres contenant ceux des autres pages. Sans l'endettement, les
	 * bilans de clôture ne se lisent pas.
	 *
	 * Chaque page porte aussi la présentation de l'exercice du dossier (R61, R130) et, en comptabilité, le
	 * changement d'assujettissement de l'historique (R110) et les exercices que la phrase de R72 nomme, vides pour
	 * les pages qui ne lisent pas l'historique. En comptabilité, `hasAids` dit si un exercice de l'historique porte une
	 * aide, ce qui fait paraître les lignes des aides de « L'année » (R78, CL-66).
	 *
	 * Les pages de l'endettement et des amortissements portent l'état des emprunts (`loanStatement`), lu une fois
	 * pour les deux, et seulement quand le module Emprunts est ouvert à la structure : fermé, rien du lot des
	 * emprunts ne paraît (R98). Les autres pages, et le livre des recettes qui n'a pas ces deux pages, portent NULL.
	 *
	 * `$withLoans` dit que la personne qui ouvre le dossier peut lire les emprunts (`Loan::canRead()`). L'appelant
	 * le pose : le PDF se rend par une route signée où personne n'est connecté, et le droit y arrive dans les
	 * arguments de l'adresse (`PdfLib::generateDocument()`). Sans lui, la page est celle d'un module fermé.
	 *
	 * @return array<string, array{cFinancialYearHistory: \Collection, values: array, projection: array, historyStop: ?string, presentation: array, vatChange: ?array, exceptionalYears: string[], hasAids: bool, loanStatement: ?array}>
	 */
	public static function computePages(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $pages, bool $withLoans = FALSE): array {

		$pagesHistory = array_values(array_diff($pages, [self::PAGE_PROJECTION, self::PAGE_THRESHOLD]));

		if($pagesHistory !== []) {

			$vatPeriodsAll = self::getVatPeriods($eStructure, $eFinancialYear);

			// Seul le livre des recettes, dont les montants restent natifs, coupe son historique sur l'assujettissement (R52, R110)
			$vatPeriods = $eFinancialYear->isCashReceipts() ? $vatPeriodsAll : [];

			$cFinancialYearHistory = self::getHistory($eFinancialYear, $vatPeriods);
			$historyStop = self::getHistoryStop($eFinancialYear, $cFinancialYearHistory, $vatPeriods);
			$presentation = self::getPresentation($cFinancialYearHistory, $vatPeriodsAll);

			if($eFinancialYear->isCashReceipts() === FALSE) {
				$values = self::compute($cFinancialYearHistory, in_array(self::PAGE_DEBT, $pagesHistory, TRUE) ? self::PAGE_DEBT : $pagesHistory[0], $vatPeriodsAll);
			}

			$vatChange = $eFinancialYear->isCashReceipts() ? NULL : self::getVatChange($cFinancialYearHistory, $vatPeriodsAll);
			$exceptionalYears = $eFinancialYear->isCashReceipts() ? [] : self::getExceptionalYears($cFinancialYearHistory, $values);

			// À l'euro, pour qu'un reliquat d'arrondi ne fasse pas paraître des lignes à zéro (R78, CL-66)
			$hasAids = $eFinancialYear->isCashReceipts() ? FALSE : array_any($values, fn(array $value) => round($value['aids']) !== 0.0);

		}

		$loanStatement = (
			$withLoans and
			\loan\LoanSetting::isActive($eStructure) and
			array_intersect($pages, [self::PAGE_DEBT, self::PAGE_PROJECTION]) !== []
		) ? self::getLoanStatement($eFinancialYear) : NULL;

		$managementFile = [];

		foreach($pages as $page) {

			if($page === self::PAGE_PROJECTION) {

				// La page des amortissements à venir ne lit que les fiches, ni l'historique ni ses chiffres
				$projection = self::getProjection($eFinancialYear);

				// Le lien mène à la simulation de l'exercice de la reprise, comme celle des immobilisations
				$projection['eFinancialYearResume'] = $projection['isBeforeResume'] ?
					\asset\AmortizationLib::getFinancialYearResume($projection['resumeDate']) :
					new \financialYear\FinancialYear();

				$managementFile[$page] = ['cFinancialYearHistory' => new \Collection(), 'values' => [], 'projection' => $projection, 'historyStop' => NULL, 'presentation' => [], 'vatChange' => NULL, 'exceptionalYears' => [], 'hasAids' => FALSE, 'loanStatement' => $loanStatement];

			} else if($page === self::PAGE_THRESHOLD) {

				// La page du seuil juge des années civiles, pas des exercices : l'historique s'y réduit à l'exercice du dossier
				$cFinancialYearThreshold = new \Collection([$eFinancialYear['id'] => $eFinancialYear]);

				$managementFile[$page] = ['cFinancialYearHistory' => $cFinancialYearThreshold, 'values' => self::compute($cFinancialYearThreshold, $page, []), 'projection' => [], 'historyStop' => NULL, 'presentation' => [], 'vatChange' => NULL, 'exceptionalYears' => [], 'hasAids' => FALSE, 'loanStatement' => NULL];

			} else {

				$managementFile[$page] = [
					'cFinancialYearHistory' => $cFinancialYearHistory,
					'values' => $eFinancialYear->isCashReceipts() ? self::compute($cFinancialYearHistory, $page, $vatPeriods) : $values,
					'projection' => [],
					'historyStop' => $historyStop,
					'presentation' => $presentation,
					'vatChange' => $vatChange,
					'exceptionalYears' => $exceptionalYears,
					'hasAids' => $hasAids,
					'loanStatement' => ($page === self::PAGE_DEBT) ? $loanStatement : NULL,
				];

			}

		}

		return $managementFile;

	}

	/**
	 * La page du seuil du micro-BA (R45 à R49) : le tableau de la carte de l'exercice suivant (`ThresholdLib`), qui
	 * juge l'année N+1 sur les recettes retenues des années N-2, N-1 et N, N étant l'année civile de clôture de
	 * l'exercice du dossier. La lecture des recettes est celle de la carte (`getMicroBaReceipts()`), pour qu'une même
	 * année n'ait qu'une moyenne.
	 *
	 * Le dossier ne lit ni la saisie des années ni `startedAt` (R4) : une année ne se lit que sur des exercices clos
	 * tenus en trésorerie qui la couvrent, et manque sinon (R48). Une structure sans activité annexe n'a rien à ranger,
	 * et ses recettes entrent toutes.
	 *
	 * Le dossier ajoute à la carte :
	 * - `unlisted`, les comptes qu'aucune racine de `MICRO_BA_ACCOUNTS` ne couvre et qui entrent, pour que la page les nomme ;
	 * - `ancillary`, le total sorti au titre de l'activité annexe ;
	 * - `vatRefund`, le remboursement forfaitaire de TVA de l'exercice, sorti du seuil mais compté dans le bénéfice ;
	 * - `conditional`, la moyenne que donneraient les années d'avant le premier exercice comptées pour zéro, quand
	 *   l'activité a pu commencer avec lui (R48, Q13), NULL sinon.
	 */
	public static function computeMicroThreshold(\financialYear\FinancialYear $eFinancialYear): array {

		$eFinancialYear->expects(['endDate']);

		$year = (int)substr($eFinancialYear['endDate'], 0, 4);
		$years = [$year - 2, $year - 1, $year];

		$yearFirst = (int)substr(min(\financialYear\FinancialYearLib::getAll()->getColumn('startDate')), 0, 4);

		$cFinancialYearByYear = [];
		$coverage = [];
		$coverageFirst = [];
		$cFinancialYear = new \Collection();

		foreach($years as $yearRead) {

			$cFinancialYearByYear[$yearRead] = \journal\IncomeBookLib::getFinancialYears($yearRead)
				->find(fn(\financialYear\FinancialYear $eFinancialYearRead) => $eFinancialYearRead->isClosed() and $eFinancialYearRead->isAccrualEnabled() === FALSE);

			$coverage[$yearRead] = ThresholdLib::getCoverage($cFinancialYearByYear[$yearRead], $yearRead, NULL);
			$coverageFirst[$yearRead] = ThresholdLib::getCoverage($cFinancialYearByYear[$yearRead], $yearRead, $yearFirst);

			foreach($cFinancialYearByYear[$yearRead] as $eFinancialYearRead) {
				$cFinancialYear[$eFinancialYearRead['id']] = $eFinancialYearRead;
			}

		}

		$categoriesByClass = \journal\IncomeBookLib::getCategoriesByClass($cFinancialYear);

		// Avec une activité annexe, un exercice qui ne range aucun compte mêle les recettes annexes aux agricoles : son
		// année manque, comme sur la carte, et le dossier n'a pas de saisie pour la remplacer (R4)
		$unranged = [];

		if(\account\Account::isAncillaryWritable()) {

			foreach($years as $yearRead) {

				$cFinancialYearUnranged = ThresholdLib::getUnranged($cFinancialYearByYear[$yearRead], $categoriesByClass);

				if($cFinancialYearUnranged->notEmpty()) {
					$unranged[$yearRead] = $cFinancialYearUnranged;
					$coverage[$yearRead]['status'] = ThresholdLib::MISSING;
					$coverageFirst[$yearRead]['status'] = ThresholdLib::MISSING;
				}

			}

		}

		$missing = array_values(array_filter($years, fn(int $yearRead) => $coverage[$yearRead]['status'] !== ThresholdLib::COVERED));

		// L'année du premier exercice, couverte à partir de lui seulement, ne se lit que pour la moyenne conditionnelle
		$cFinancialYearReadByYear = array_intersect_key($cFinancialYearByYear, array_filter(
			$coverageFirst,
			fn(array $coverageYear) => $coverageYear['status'] === ThresholdLib::COVERED
		));

		$reading = ThresholdLib::getMicroBaReceipts($cFinancialYearReadByYear, $categoriesByClass);

		$threshold = ThresholdLib::getAncillaryThreshold(ThresholdLib::MICRO_BA, $eFinancialYear, [
			'startedAt' => NULL,
			'isFirstExercise' => FALSE,
			'isFirstYears' => FALSE,
			'missing' => $missing,
			'before' => [],
			'unranged' => $unranged,
			'partial' => array_values(array_filter($missing, fn(int $yearRead) => array_key_exists($yearRead, $unranged) === FALSE and $cFinancialYearByYear[$yearRead]->notEmpty())),
			'entered' => [],
			'replaced' => [],
		], $year + 1, $years);

		$receiptsByYear = array_map(fn(array $receipts) => $receipts['receipts'], $reading['years']);

		$threshold = ThresholdLib::buildMicroBaLines($threshold, $receiptsByYear, $eFinancialYear);

		$threshold['unlisted'] = [];
		$threshold['ancillary'] = 0.0;

		foreach(array_diff($years, $missing) as $yearRead) {

			foreach($reading['years'][$yearRead]['unlisted'] as $accountLabel => $amount) {
				$threshold['unlisted'][$accountLabel] = ($threshold['unlisted'][$accountLabel] ?? 0.0) + $amount;
			}

			$threshold['ancillary'] += $reading['years'][$yearRead]['ancillary'];

		}

		$threshold['ancillary'] = round($threshold['ancillary'], 2);
		// Une année qui manque laisse la page sans moyenne, que la phrase du remboursement accompagne
		$threshold['vatRefund'] = ($missing === []) ? $reading['vatRefund'][$eFinancialYear['id']] : NULL;

		if(
			$missing !== [] and
			$yearFirst >= $year - 2 and
			array_filter($coverageFirst, fn(array $coverageYear) => $coverageYear['status'] === ThresholdLib::MISSING) === []
		) {

			$total = array_sum(array_map(
				fn(int $yearRead) => $yearRead >= $yearFirst ? $receiptsByYear[$yearRead] : 0.0,
				$years
			));

			$threshold['conditional'] = [
				'yearFirst' => $yearFirst,
				'average' => round($total / count($years), 2),
			];

		}

		return $threshold;

	}

	/**
	 * La page des recettes du dossier allégé (R51), par exercice, en montants natifs : hors taxe quand la structure
	 * est assujettie, toutes taxes sinon, la TVA d'un assujetti allant au 445 (R52). Les recettes, les dépenses et
	 * leur différence sont celles du livre des recettes (`\journal\CashReceiptsBookLib::getSynthesis()`), qui donne
	 * le résultat de référence (décidé le 2026-11-07) : un investissement n'y est pas une dépense. Les aides sont le
	 * 74, sans le 747 qui n'est pas encaissé, ni au plan agricole le 741 qui y porte le remboursement forfaitaire de
	 * TVA. L'assujettissement de l'exercice et ses changements donnent l'en-tête de chaque colonne.
	 */
	private static function computeReceipts(\Collection $cFinancialYearHistory, array $vatPeriods): array {

		$totals = self::getTotals($cFinancialYearHistory);

		$values = [];

		foreach($cFinancialYearHistory as $eFinancialYearHistory) {

			$summary = \journal\CashReceiptsBookLib::getSynthesis(
				$eFinancialYearHistory['startDate'],
				$eFinancialYearHistory['endDate'],
				new \Collection([$eFinancialYearHistory['id'] => $eFinancialYearHistory])
			)['summary'];

			$aids = 0.0;

			foreach($totals[$eFinancialYearHistory['id']] as $accountLabel => ['debit' => $debit, 'credit' => $credit]) {

				if(self::isAid($accountLabel, $eFinancialYearHistory->isAgriculturalPlan())) {
					$aids += $credit - $debit;
				}

			}

			$values[$eFinancialYearHistory['id']] = [
				'months' => \taxReturn\TaxReturnLib::getMonths($eFinancialYearHistory),
				'receipts' => $summary['receipts'],
				'expenses' => $summary['expenses'],
				'aids' => round($aids, 2),
				'aidsShare' => self::getRatio($aids, $summary['receipts']),
				'balance' => $summary['result'],
				'hasVat' => self::getHasVat($eFinancialYearHistory, $vatPeriods),
				'vatChanges' => self::getVatChanges($eFinancialYearHistory, $vatPeriods),
			];

		}

		return $values;

	}

	private static function isAid(string $accountLabel, bool $isAgriculturalPlan): bool {

		return (
			\account\AccountLabelLib::isFromClass($accountLabel, (string)\account\AccountSetting::PRODUCT_SUBVENTION_ACCOUNT_CLASS) and
			\account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS) === FALSE and
			(
				$isAgriculturalPlan === FALSE or
				\account\AccountLabelLib::isFromClass($accountLabel, (string)\account\AccountSetting::PRODUCT_OPERATING_SUBVENTION_ACCOUNT_CLASS) === FALSE
			)
		);

	}

	/**
	 * La page de l'argent du dossier allégé (R53), par exercice : ce que chaque poste a fait entrer ou sortir de la
	 * trésorerie, en crédit moins débit, une sortie étant donc négative. Le livre des recettes ne passe une écriture
	 * que contre la classe 5 : la somme des postes, hors de cette classe, est le solde des encaissements et des
	 * décaissements de l'exercice. Aucun relevé ne se lit, et aucune égalité ne se contrôle.
	 */
	private static function computeCashReceiptsMoney(\Collection $cFinancialYearHistory): array {

		$totals = self::getTotals($cFinancialYearHistory);

		$values = [];

		foreach($cFinancialYearHistory as $eFinancialYearHistory) {

			$lines = [
				'receipts' => 0.0,
				'expenses' => 0.0,
				'withdrawals' => 0.0,
				'contributions' => 0.0,
				'vat' => 0.0,
				'loans' => 0.0,
				'assets' => 0.0,
				'other' => 0.0,
			];

			foreach($totals[$eFinancialYearHistory['id']] as $accountLabel => ['debit' => $debit, 'credit' => $credit]) {

				if(\account\AccountLabelLib::isFromClass($accountLabel, (string)\account\AccountSetting::FINANCIAL_GENERAL_CLASS)) {
					continue;
				}

				// Le compte de l'exploitant porte deux postes : ses débits sont des prélèvements, ses crédits des apports
				if(\account\AccountLabelLib::isFromClasses($accountLabel, self::OWNER_ACCOUNTS)) {
					$lines['withdrawals'] -= $debit;
					$lines['contributions'] += $credit;
					continue;
				}

				if(\account\AccountLabelLib::isFromClass($accountLabel, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS)) {
					$line = 'receipts';
				} else if(\account\AccountLabelLib::isFromClass($accountLabel, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS)) {
					$line = 'expenses';
				} else if(\account\AccountLabelLib::isFromClass($accountLabel, (string)\account\AccountSetting::VAT_CLASS)) {
					$line = 'vat';
				} else if(\account\AccountLabelLib::isFromClasses($accountLabel, self::LOAN_ACCOUNTS)) {
					$line = 'loans';
				} else if(\account\AccountLabelLib::isFromClasses($accountLabel, self::ASSET_ACCOUNTS)) {
					$line = 'assets';
				} else {
					$line = 'other';
				}

				$lines[$line] += $credit - $debit;

			}

			$lines = array_map(fn(float $amount) => round($amount, 2), $lines);

			$values[$eFinancialYearHistory['id']] = [
				'months' => \taxReturn\TaxReturnLib::getMonths($eFinancialYearHistory),
				'lines' => $lines,
				'balance' => round(array_sum($lines), 2),
			];

		}

		return $values;

	}

	/**
	 * Les débits et crédits de chaque compte de chaque exercice, en une requête. Les à-nouveaux et les écritures
	 * qui les reportent ne sont pas des mouvements de l'exercice.
	 *
	 * @return array<int, array<string, array{debit: float, credit: float}>>
	 */
	private static function getTotals(\Collection $cFinancialYear): array {

		$cOperation = \journal\Operation::model()
			->select([
				'financialYear',
				'accountLabel',
				'debit' => new \Sql('SUM(IF(m1.type = "'.\journal\Operation::DEBIT.'", m1.amount, 0))', 'float'),
				'credit' => new \Sql('SUM(IF(m1.type = "'.\journal\Operation::CREDIT.'", m1.amount, 0))', 'float'),
			])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereIsOpening(FALSE)
			->or(
				fn() => $this->whereHash(NULL),
				fn() => $this->whereHash('NOT LIKE', '%'.\journal\JournalSetting::HASH_LETTER_RETAINED),
			)
			->group(['financialYear', 'accountLabel'])
			->getCollection();

		$totals = array_fill_keys($cFinancialYear->getIds(), []);

		foreach($cOperation as $eOperation) {
			$totals[$eOperation['financialYear']['id']][$eOperation['accountLabel']] = [
				'debit' => $eOperation['debit'],
				'credit' => $eOperation['credit'],
			];
		}

		return $totals;

	}

	/**
	 * L'état des emprunts de « L'endettement » (R92) : les emprunts signés en cours à la clôture, sans compte rattaché
	 * compris (CL-104), dans l'ordre de leur déblocage. Pour chacun, le capital restant dû à la clôture selon son
	 * échéancier et la date de sa dernière échéance, ligne de solde comprise ; puis le total, et si un emprunt n'a pas
	 * de compte, ce qui le tient hors de toute comparaison à la comptabilité (R97). Le taux est celui qui court à la
	 * clôture, recalages compris, le calcul de la fiche d'un emprunt (`ScheduleLib::getRateAt()`) pris au jour de la
	 * clôture et non au jour de la lecture. Le total somme les capitaux exacts, comme les autres totaux du dossier.
	 *
	 * Sans emprunt en cours, `accountsBalance` dit ce que portent à la clôture les seuls comptes d'emprunts, 164 et
	 * 168 hors intérêts courus (R99), à-nouveaux compris, créditeur compté positif, et NULL quand le solde est nul à
	 * l'euro (CL-67, CL-68). Avec un emprunt, il vaut NULL : la phrase de R99 ne paraît que sans état.
	 *
	 * @return array{cLoan: \Collection, loans: array<int, array{eLoan: \loan\Loan, remaining: float, rate: float, lastDueAt: string}>, remaining: float, hasWithoutAccount: bool, accountsBalance: ?float}
	 */
	public static function getLoanStatement(\financialYear\FinancialYear $eFinancialYear): array {

		$cLoan = \loan\LoanLib::getRunningAt($eFinancialYear['endDate'], FALSE);

		$loans = [];
		$hasWithoutAccount = FALSE;

		foreach($cLoan as $eLoan) {

			$table = \loan\ScheduleLib::computeTable($eLoan, $eLoan['cRealignment']);

			$loans[$eLoan['id']] = [
				'eLoan' => $eLoan,
				'remaining' => \loan\ScheduleLib::getRemainingAt($eLoan, $table, $eFinancialYear['endDate']),
				'rate' => \loan\ScheduleLib::getRateAt($eLoan, $eLoan['cRealignment'], $eFinancialYear['endDate']),
				'lastDueAt' => $table[array_key_last($table)]['date'],
			];

			if($eLoan['accountLabel'] === NULL) {
				$hasWithoutAccount = TRUE;
			}

		}

		$accountsBalance = NULL;

		if($loans === []) {

			$balances = [];

			foreach(\journal\OperationLib::getTotalsByAccount($eFinancialYear, self::LOAN_BALANCE_ACCOUNTS) as $eOperation) {
				$balances[$eOperation['accountLabel']] = $eOperation['total'];
			}

			$balance = -self::getAccountsBalance($balances, self::LOAN_BALANCE_ACCOUNTS, \account\AccountSetting::LOAN_ACCRUED_INTERESTS_CLASSES);

			if(round($balance) !== 0.0) {
				$accountsBalance = round($balance, 2);
			}

		}

		return [
			'cLoan' => $cLoan,
			'loans' => $loans,
			'remaining' => round(array_sum(array_column($loans, 'remaining')), 2),
			'hasWithoutAccount' => $hasWithoutAccount,
			'accountsBalance' => $accountsBalance,
		];

	}

	/**
	 * Les dotations des cinq exercices qui suivent celui du dossier, pour les immobilisations en place à sa
	 * clôture, par compte de la fiche (R35, R37). Le calcul est celui de la simulation des amortissements
	 * (`AmortizationLib::getProjection()`), pour que les deux écrans rendent les mêmes totaux, et il se
	 * refait à chaque lecture : une cession de l'exercice suivant y entre après coup (CL-60).
	 *
	 * La clé `empty` dit pourquoi il n'y a pas de tableau, NULL quand il y en a un. Avant la reprise des
	 * fiches, la dotation du premier exercice est incomplète : la page le dit au lieu de la montrer (CL-59).
	 */
	public static function getProjection(\financialYear\FinancialYear $eFinancialYear): array {

		$eFinancialYearNext = \asset\AmortizationLib::getNextFinancialYearForPlan($eFinancialYear, \financialYear\FinancialYearLib::getAll());

		$projection = \asset\AmortizationLib::getProjection($eFinancialYearNext, self::PROJECTION_FINANCIAL_YEARS, $eFinancialYear['endDate']);
		$projection['empty'] = NULL;

		if($projection['isBeforeResume']) {
			$projection['empty'] = self::PROJECTION_EMPTY_BEFORE_RESUME;
		} else if($projection['accounts'] === []) {

			// La même première période et la même date que la projection, sinon une fiche sortie pendant
			// l'exercice du dossier ne s'écarterait pas pareil des deux côtés
			if(\asset\AssetLib::countInPlace($eFinancialYearNext, $eFinancialYear['endDate']) > 0) {
				$projection['empty'] = self::PROJECTION_EMPTY_AMORTIZED;
			} else if(self::hasFixedAsset($eFinancialYear)) {
				$projection['empty'] = self::PROJECTION_EMPTY_NO_ASSET;
			} else {
				$projection['empty'] = self::PROJECTION_EMPTY_NO_FIXED_ASSET;
			}

		}

		return $projection;

	}

	// Le bilan de clôture porte-t-il une immobilisation, à-nouveaux compris (R57), compte par compte pour
	// qu'un solde créditeur n'en efface pas un autre
	private static function hasFixedAsset(\financialYear\FinancialYear $eFinancialYear): bool {

		$cOperation = \journal\OperationLib::getTotalsByAccount($eFinancialYear, self::FIXED_ASSET_ACCOUNTS);

		return $cOperation->find(fn($eOperation) => round($eOperation['total'], 2) !== 0.0)->notEmpty();

	}

	/**
	 * Les deux tableaux d'immobilisations joints au PDF du dossier complet, lus comme les documents de l'exercice
	 * (`asset/page/pdf.p.php`, R95). Chacun n'entre au dossier que s'il a une ligne (R96) : la liste des documents de
	 * l'exercice ne fait pas ce tri. Les amortissements portent une fiche du registre pour l'exercice, les
	 * acquisitions une fiche acquise dans l'exercice.
	 */
	public static function getAssetAnnexes(\financialYear\FinancialYear $eFinancialYear): array {

		$annexes = [
			'assetAmortizations' => \asset\AmortizationLib::getByFinancialYear($eFinancialYear, 'asset'),
			'grantAmortizations' => \asset\AmortizationLib::getByFinancialYear($eFinancialYear, 'grant'),
			'inProgressAmortizations' => \asset\AmortizationLib::getByFinancialYear($eFinancialYear, 'inProgress'),
			'cAsset' => \asset\AssetLib::getAcquisitions($eFinancialYear, 'asset'),
			'cAssetGrant' => \asset\AssetLib::getAcquisitions($eFinancialYear, 'grant'),
		];

		$annexes['hasAmortizations'] = ($annexes['assetAmortizations'] !== [] or $annexes['grantAmortizations'] !== [] or $annexes['inProgressAmortizations'] !== []);
		$annexes['hasAcquisitions'] = ($annexes['cAsset']->notEmpty() or $annexes['cAssetGrant']->notEmpty());

		return $annexes;

	}

	public static function computeFinancialYear(\financialYear\FinancialYear $eFinancialYear): array {

		[$opening, $movements] = self::getMovements($eFinancialYear);

		$balancesOpening = self::getBalances($opening);
		$balancesClosing = self::getBalances(array_merge($opening, $movements));

		$sig = SigLib::compute($eFinancialYear);

		// `SigLib` ne rend aucun solde pour un exercice sans écriture : ceux que le dossier lit y valent zéro (CL-62)
		if($sig === []) {
			$sig = array_fill_keys([...SigLib::KEY_BALANCES, SigLib::RESULTAT_EXCEPTIONNEL, SigLib::VENTE_MARCHANDISES, SigLib::COUT_ACHAT_MARCHANDISES, SigLib::SUBVENTIONS_EXPLOITATION, SigLib::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX, SigLib::PRODUCTION_VENDUE], 0.0);
		}

		$result = $sig[SigLib::RESULTAT_NET] ?? 0.0;
		$ebe = $sig[SigLib::EBE] ?? 0.0;

		$remunerationAccounts = $eFinancialYear->isAgriculturalPlan() ? self::REMUNERATION_ACCOUNTS_AGRICULTURAL : self::REMUNERATION_ACCOUNTS_GENERAL;

		$remuneration = 0.0;
		$contributions = 0.0;
		$interests = 0.0;
		$cafAdjustment = 0.0;
		$disposals = 0.0;

		$financing = [
			'loans' => 0.0,
			'capitalIncreases' => 0.0,
			'grants' => 0.0,
			'ownerContributions' => 0.0,
			'financialAssetRepayments' => 0.0,
			'investments' => 0.0,
			'loanRepayments' => 0.0,
			'capitalReductions' => 0.0,
			'ownerWithdrawals' => 0.0,
			'dividends' => 0.0,
		];

		// Ce que chaque écriture change au FR hors résultat, contre ce qu'elle apporte au tableau : une écriture où
		// les deux diffèrent est celle qui casse R18, et la garde la nomme
		$resultMovements = 0.0;
		$hashesGap = [];

		// Un exercice porte des milliers de lignes sur quelques centaines de comptes : chaque compte se classe une fois
		$accounts = [];

		foreach($movements as $lines) {
			foreach($lines as $line) {
				$accounts[$line['account']] ??= self::getAccountKinds($line['account'], $remunerationAccounts, $eFinancialYear['plan']);
			}
		}

		foreach($movements as $hash => $lines) {

			$tableBefore = $cafAdjustment + $disposals + self::getResources($financing) - self::getUses($financing);
			$fundsHash = 0.0;

			$isNeutral = self::isNeutral($lines);
			$isDisposal = FALSE;

			foreach($lines as $line) {
				if(
					$accounts[$line['account']]['disposalNetValue'] or
					($accounts[$line['account']]['disposalAmortization'] and $line['debit'] > 0)
				) {
					$isDisposal = TRUE;
				}
			}

			// La quote-part créditée au-delà du 139 débité dans la même écriture est virée directement depuis le 13 :
			// ce débit du 13 n'est pas une subvention rendue, à hauteur de cette quote-part. Débitée, elle est la
			// contre-passation d'une quote-part, et le crédit du 13 en face n'est pas une subvention reçue (R16, CL-61)
			$grantToResult = 0.0;

			foreach($lines as $line) {
				if($accounts[$line['account']]['grantToResult']) {
					$grantToResult += $line['credit'] - $line['debit'];
				} else if($accounts[$line['account']]['grantAmortization']) {
					$grantToResult -= $line['debit'];
				}
			}

			$owner = 0.0;
			$capital = 0.0;

			foreach($lines as $line) {

				$kinds = $accounts[$line['account']];
				$net = $line['debit'] - $line['credit'];

				$category = $kinds['category'];

				if($category === self::STABLE_RESOURCE or $category === self::STABLE_USE) {
					$fundsHash -= $net;
				} else if($category === self::RESULT) {
					$resultMovements -= $net;
				}

				if($kinds['caf'] or $kinds['remuneration']) {
					$cafAdjustment += $net;
				}

				if($kinds['disposal']) {
					$disposals -= $net;
				}

				// La rémunération ne se décaisse pas : sa contrepartie au 108 ou au 455 n'est pas un apport (R13, R23)
				if($kinds['remuneration']) {
					$remuneration += $net;
					$owner -= $net;
				}

				if($kinds['contribution']) {
					$contributions += $net;
				}

				if($kinds['interest']) {
					$interests += $net;
				}

				// Une écriture neutre n'est ni une ressource ni un emploi (R58)
				if($isNeutral) {
					continue;
				}

				if($category === self::STABLE_RESOURCE) {

					// Le résultat se partage entre l'exploitant et les associés dans la même écriture (R19) : le 11 et le 12 y
					// compensent leur part, et seul ce qui quitte les capitaux propres reste un prélèvement
					if($kinds['owner']) {
						$owner -= $net;
					} else if($kinds['capital']) {
						$capital -= $net;
					} else if($kinds['loan']) {
						$financing['loans'] += $line['credit'];
						$financing['loanRepayments'] += $line['debit'];
					} else if($kinds['grant']) {

						// Le 139 débité est la quote-part virée au résultat, que la CAF retranche par le 747 ; crédité, il
						// solde une subvention amortie contre le 13 qu'il débite, sans rien recevoir ni rendre (R16)
						if($kinds['grantAmortization']) {

							// Le crédit couvert par la contre-passation d'une quote-part n'est pas reçu (CL-61)
							$reversal = min($line['credit'], max(-$grantToResult, 0.0));
							$grantToResult += $reversal;

							$financing['grants'] += $line['credit'] - $reversal;

						} else {

							// Le débit couvert par la quote-part de l'écriture n'est pas rendu, le crédit couvert par sa
							// contre-passation n'est pas reçu (CL-61)
							$quota = min($line['debit'], max($grantToResult, 0.0)) - min($line['credit'], max(-$grantToResult, 0.0));
							$grantToResult -= $quota;

							$financing['grants'] -= $net - $quota;

						}

					} else if($kinds['dividend']) {
						$financing['dividends'] += $line['debit'];
					}

				} else if($category === self::STABLE_USE) {

					// Les crédits d'une cession sont comptés par son produit (R16)
					if($kinds['asset']) {
						$financing['investments'] += $line['debit'] - ($isDisposal ? 0.0 : $line['credit']);
					} else if($kinds['financialAsset']) {
						$financing['investments'] += $line['debit'];
						$financing['financialAssetRepayments'] += ($isDisposal ? 0.0 : $line['credit']);
					} else if($kinds['loanExpense']) {
						$financing['investments'] += $line['debit'];
					}

				}

			}

			if($owner > 0) {
				$financing['ownerContributions'] += $owner;
			} else {
				$financing['ownerWithdrawals'] -= $owner;
			}

			if($capital > 0) {
				$financing['capitalIncreases'] += $capital;
			} else {
				$financing['capitalReductions'] -= $capital;
			}

			$tableAfter = $cafAdjustment + $disposals + self::getResources($financing) - self::getUses($financing);
			$gap = round($fundsHash - ($tableAfter - $tableBefore), 2);

			if($gap !== 0.0) {
				$hashesGap[$hash] = $gap;
			}

		}

		$caf = $result + $cafAdjustment;

		$resources = $caf + $disposals + self::getResources($financing);
		$uses = self::getUses($financing);

		$balanceOpening = self::getFunctionalBalance($balancesOpening);
		$balanceClosing = self::getFunctionalBalance($balancesClosing);

		// Posé hors de getFunctionalBalance(), qui arrondit chacun de ses montants : un bilan sans aucun montant n'a pas de graphique (R89)
		$balanceClosing['isEmpty'] = array_all(
			['stableResources', 'stableUses', 'currentAssets', 'currentLiabilities', 'cash', 'cashLiabilities'],
			fn(string $amount) => round($balanceClosing[$amount]) === 0.0
		);

		// Les flux des délais se lisent comme `SigLib`, extourne d'ouverture comprise ; seul le report des soldes
		// (`isOpening`) en est retiré, que les classes 6 et 7 n'ont jamais (R80 à R82)
		$vatCollected = self::getVatSides($opening, $movements, fn(string $account) => \account\AccountLabelLib::isFromClasses($account, self::VAT_COLLECTED_ACCOUNTS));
		$vatCollectedWaiting = self::getVatSides($opening, $movements, fn(string $account) => \account\AccountLabelLib::isFromClasses($account, self::VAT_COLLECTED_WAITING_ACCOUNTS));
		// Une écriture qui transfère une TVA déduite avant règlement ne passe aucun achat : son 44566 n'est pas une taxe d'achat (R81)
		$openingPurchase = array_filter($opening, fn(array $lines) => self::isVatDeductedUnpaidTransfer($lines) === FALSE);
		$movementsPurchase = array_filter($movements, fn(array $lines) => self::isVatDeductedUnpaidTransfer($lines) === FALSE);

		$vatDeductible = self::getVatSides($openingPurchase, $movementsPurchase, fn(string $account) => (
			\account\AccountLabelLib::isFromClasses($account, self::VAT_DEDUCTIBLE_ACCOUNTS) and
			\account\AccountLabelLib::isFromClasses($account, self::VAT_DEDUCTIBLE_EXCLUDED_ACCOUNTS) === FALSE
		));
		$vatDeductedUnpaid = self::getVatDeductedUnpaid($openingPurchase, $movementsPurchase);
		$vatDeductibleWaiting = self::getVatSides($opening, $movements, fn(string $account) => \account\AccountLabelLib::isFromClasses($account, self::VAT_DEDUCTIBLE_WAITING_ACCOUNTS));

		$customers = [
			'balance' => self::getAccountsBalance($balancesClosing, self::CUSTOMER_ACCOUNTS, [], fn(float $balance) => $balance > 0.0),
			'flow' => $sig[SigLib::CHIFFRE_AFFAIRES],
			'vat' => $vatCollected['credit'] + $vatCollectedWaiting['credit'] - $vatCollectedWaiting['debit'],
		];

		$suppliers = [
			'balance' => -self::getAccountsBalance($balancesClosing, self::SUPPLIER_ACCOUNTS, self::SUPPLIER_EXCLUDED_ACCOUNTS, fn(float $balance) => $balance < 0.0),
			'flow' => -self::getFlow($opening, $movements, fn(string $account) => (
				\account\AccountLabelLib::isFromClasses($account, self::PURCHASE_ACCOUNTS) and
				\account\AccountLabelLib::isFromClasses($account, self::PURCHASE_EXCLUDED_ACCOUNTS) === FALSE
			)),
			'vat' => $vatDeductible['debit'] + $vatDeductedUnpaid + $vatDeductibleWaiting['debit'] - $vatDeductibleWaiting['credit'],
		];

		$supplyStockAccounts = $eFinancialYear->isAgriculturalPlan() ? self::SUPPLY_STOCK_ACCOUNTS_AGRICULTURAL : self::SUPPLY_STOCK_ACCOUNTS_GENERAL;

		$supplyFlow = -self::getFlow($opening, $movements, fn(string $account) => (
			\account\AccountLabelLib::isFromClasses($account, self::SUPPLY_FLOW_ACCOUNTS) and
			\account\AccountLabelLib::isFromClasses($account, self::SUPPLY_FLOW_EXCLUDED_ACCOUNTS) === FALSE
		));

		$days = self::getDays($eFinancialYear);

		$rotations = [
			'supplies' => self::getRotation($balancesOpening, $balancesClosing, $supplyStockAccounts, self::SUPPLY_STOCK_EXCLUDED_ACCOUNTS, $supplyFlow, $days),
			'products' => self::getRotation($balancesOpening, $balancesClosing, self::PRODUCT_STOCK_ACCOUNTS, [], $sig[SigLib::PRODUCTION_VENDUE], $days),
			'goods' => self::getRotation($balancesOpening, $balancesClosing, self::GOODS_STOCK_ACCOUNTS, [], $sig[SigLib::COUT_ACHAT_MARCHANDISES], $days),
		];

		$fundsVariation = $balanceClosing['funds'] - $balanceOpening['funds'];
		$workingCapitalVariation = $balanceClosing['workingCapital'] - $balanceOpening['workingCapital'];
		$treasuryVariation = $balanceClosing['treasury'] - $balanceOpening['treasury'];

		$annuities = $financing['loanRepayments'] + $interests;

		// La part de l'exploitant est l'argent passé de la structure à lui (R23, R60) : ses prélèvements moins ses apports,
		// hors capital. Une rémunération payée par la trésorerie y est déjà comme prélèvement, une rémunération créditée au
		// 108 ou au 455 n'y entre qu'au prélèvement qui la solde : l'ajouter encore la compterait deux fois
		$share = self::getShare($ebe + $remuneration, $annuities, $financing['ownerWithdrawals'] - $financing['ownerContributions']);

		// Les aides se lisent comme `SigLib` lit les subventions d'exploitation, extourne d'ouverture comprise : une
		// subvention constatée en créance à la clôture d'un exercice de trésorerie est extournée au premier jour du
		// suivant, et l'EBE hors aides ne mêle ainsi qu'une lecture (R76, R77)
		$isAgriculturalPlan = $eFinancialYear->isAgriculturalPlan();
		$aids = round(self::getFlow($opening, $movements, fn(string $account) => self::isAid($account, $isAgriculturalPlan)), 2);
		$grossProduct = self::getGrossProduct($sig);

		$hasExceptionalReclassification = FALSE;

		// Compte par compte, pour qu'un débit de l'un n'efface pas le crédit d'un autre
		foreach(self::EXCEPTIONAL_RECLASSIFIED_ACCOUNTS as $account) {
			if(round(self::getFlow($opening, $movements, fn(string $accountLine) => \account\AccountLabelLib::isFromClass($accountLine, $account))) !== 0.0) {
				$hasExceptionalReclassification = TRUE;
			}
		}

		// Les ratios de rentabilité, rapportés à la base de la répartition de l'écran des SIG (R73, R74)
		$sigRatios = [];

		foreach([SigLib::VALEUR_AJOUTEE, SigLib::EBE, SigLib::RESULTAT_EXPLOITATION, SigLib::RESULTAT_NET] as $balance) {
			$sigRatios[$balance] = self::getRatio($sig[$balance], $sig[SigLib::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX]);
		}

		return [
			'months' => \taxReturn\TaxReturnLib::getMonths($eFinancialYear),
			'days' => self::getDays($eFinancialYear),
			'sig' => $sig,
			'sigRatios' => $sigRatios,
			'hasExceptionalReclassification' => $hasExceptionalReclassification,
			'aids' => $aids,
			'ebeWithoutAids' => $ebe - $aids,
			'grossProduct' => $grossProduct,
			'aidsRatio' => self::getRatio($aids, $grossProduct),
			'revenue' => $sig[SigLib::CHIFFRE_AFFAIRES] ?? 0.0,
			'ebe' => $ebe,
			'ebeBeforeRemuneration' => $ebe + $remuneration,
			'result' => $result,
			'caf' => $caf,
			'remuneration' => $remuneration,
			'contributions' => $contributions,
			'disposals' => $disposals,
			'financing' => $financing,
			'resources' => $resources,
			'uses' => $uses,
			'fundsVariation' => $resources - $uses,
			'workingCapitalVariation' => $workingCapitalVariation,
			'treasuryVariation' => $treasuryVariation,
			'opening' => $balanceOpening,
			'closing' => $balanceClosing,
			// Achevés par compute() en délais, qui seul connaît l'assujettissement de l'exercice (R80, R81)
			'customers' => $customers,
			'suppliers' => $suppliers,
			'rotations' => $rotations,
			// La tenue de l'exercice, et non la porte de la structure d'aujourd'hui : un historique peut mêler les deux (R82)
			'isAccrual' => $eFinancialYear->isAccrualAccounting(),
			'loanRepayments' => $financing['loanRepayments'],
			'interests' => $interests,
			'annuities' => $annuities,
			'annuitiesRatio' => self::getRatio($annuities, $ebe),
			'share' => $share,
			// Ce que le tableau de financement n'explique pas de la variation de la trésorerie : une écriture que le
			// tableau ne sait pas lire, que la page montre sans la rattacher à aucune ligne (R18, CL-56)
			'financingGap' => round($treasuryVariation - ($resources - $uses - $workingCapitalVariation), 2),
			// Les gardes de R18, R30 et R59, que lit le balayage de `page/configure/managementFile` : la page n'en
			// montre que `financingGap`, l'écart de R18 vu du côté de la trésorerie
			'gaps' => [
				'financing' => round($fundsVariation - ($resources - $uses), 2),
				'result' => round($resultMovements - $result, 2),
				'hashes' => $hashesGap,
				'treasury' => round(($resources - $uses) - $workingCapitalVariation - $treasuryVariation, 2),
				'opening' => round($balanceOpening['funds'] - $balanceOpening['workingCapital'] - $balanceOpening['treasury'], 2),
				'closing' => round($balanceClosing['funds'] - $balanceClosing['workingCapital'] - $balanceClosing['treasury'], 2),
				'unclassified' => array_keys(array_filter($balancesClosing + $balancesOpening, fn($balance, $account) => self::getCategory($account) === NULL, ARRAY_FILTER_USE_BOTH)),
			],
		];

	}

	// Ce que computeFinancialYear() lit d'un compte, une fois pour toutes ses lignes
	private static function getAccountKinds(string $account, array $remunerationAccounts, string $plan): array {

		return [
			'category' => self::getCategory($account),
			'disposalNetValue' => \account\AccountLabelLib::isFromClasses($account, self::DISPOSAL_NET_VALUE_ACCOUNTS),
			'disposalAmortization' => \account\AccountLabelLib::isFromClasses($account, self::DISPOSAL_AMORTIZATION_ACCOUNTS),
			'grantToResult' => \account\AccountLabelLib::isFromClasses($account, self::GRANT_TO_RESULT_ACCOUNTS),
			'grantAmortization' => \account\AccountLabelLib::isFromClasses($account, [\account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS]),
			'caf' => \account\AccountLabelLib::isFromClasses($account, self::CAF_ACCOUNTS),
			'remuneration' => \account\AccountLabelLib::isFromClasses($account, $remunerationAccounts),
			'disposal' => \account\AccountLabelLib::isFromClasses($account, self::DISPOSAL_ACCOUNTS),
			'contribution' => \account\AccountLabelLib::isFromClasses($account, [\account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS]),
			'interest' => \account\AccountLabelLib::isLoanInterest($account, $plan),
			'owner' => (\account\AccountLabelLib::isFromClasses($account, self::OWNER_ACCOUNTS) or \account\AccountLabelLib::isFromClasses($account, self::RESULT_ALLOCATION_ACCOUNTS)),
			'capital' => \account\AccountLabelLib::isFromClasses($account, self::CAPITAL_ACCOUNTS),
			'loan' => \account\AccountLabelLib::isFromClasses($account, self::LOAN_ACCOUNTS),
			'grant' => \account\AccountLabelLib::isFromClasses($account, self::GRANT_ACCOUNTS),
			'dividend' => \account\AccountLabelLib::isFromClasses($account, self::DIVIDEND_ACCOUNTS),
			'asset' => \account\AccountLabelLib::isFromClasses($account, self::ASSET_ACCOUNTS),
			'financialAsset' => \account\AccountLabelLib::isFromClasses($account, \account\AccountSetting::FINANCIAL_ASSETS_CLASSES),
			'loanExpense' => \account\AccountLabelLib::isFromClasses($account, self::LOAN_EXPENSE_ACCOUNTS),
		];

	}

	/**
	 * Le partage de l'EBE avant rémunération (page 2) : ce qui est entré, ce qui en est sorti, et ce qui reste. Une
	 * part de l'exploitant négative, quand il a apporté plus qu'il n'a pris, passe du côté de ce qui est entré
	 * (arbitrage du 16/10/2026, bout 1). De même, une perte de l'activité passe du côté de ce qui est
	 * sorti, en montant positif (planche du tour 5, 2 A). Les deux barres partagent une échelle, celle de la plus
	 * longue. Ce qui reste n'en change pas : il vaut toujours l'EBE, plus les apports, moins les annuités et la
	 * part de l'exploitant.
	 */
	private static function getShare(float $available, float $annuities, float $owner): array {

		$contributions = max(-$owner, 0.0);
		$owner = max($owner, 0.0);
		$loss = max(-$available, 0.0);

		$in = max($available, 0.0) + $contributions;
		$out = $loss + $annuities + $owner;

		$scale = max($in, $out);

		$width = fn(float $amount) => ($scale > 0.0) ? round(max($amount, 0.0) / $scale * 100, 2) : 0.0;

		return [
			'available' => $available,
			'contributions' => $contributions,
			'in' => $in,
			'loss' => $loss,
			'annuities' => $annuities,
			'owner' => $owner,
			'out' => $out,
			'rest' => $in - $out,
			'availableWidth' => $width($available),
			'contributionsWidth' => $width($contributions),
			'lossWidth' => $width($loss),
			'annuitiesWidth' => $width($annuities),
			'ownerWidth' => $width($owner),
		];

	}

	// Les ressources du tableau hors CAF et cessions (R16)
	private static function getResources(array $financing): float {
		return $financing['loans'] + $financing['capitalIncreases'] + $financing['grants'] + $financing['ownerContributions'] + $financing['financialAssetRepayments'];
	}

	// Les emplois du tableau (R17)
	private static function getUses(array $financing): float {
		return $financing['investments'] + $financing['loanRepayments'] + $financing['capitalReductions'] + $financing['ownerWithdrawals'] + $financing['dividends'];
	}

	/**
	 * Les lignes de l'exercice, débit et crédit par écriture et par compte, séparées entre ses à-nouveaux et
	 * ses mouvements (R19). Une écriture d'à-nouveaux ne se mêle jamais aux mouvements : `applyOpening()` la
	 * désigne entière, par son hash, sa date et son journal. Une écriture du premier jour passée dans un journal
	 * de bilan qui touche le résultat, comme la variation d'un stock, n'est pas un à-nouveau mais un mouvement de
	 * l'exercice, que les SIG lisent. Celles que le report pose (`isOpening`, et la ligne de résultat reporté)
	 * restent des à-nouveaux, même quand un arrondi y passe par le résultat.
	 */
	private static function getMovements(\financialYear\FinancialYear $eFinancialYear): array {

		$select = [
			'hash',
			'accountLabel',
			'debit' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, 0))', 'float'),
			'credit' => new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, 0))', 'float'),
			'isOpening',
		];

		$cOperationOpening = \journal\OperationLib::applyOpening(new \journal\OperationModel(), $eFinancialYear)
			->select($select)
			->whereFinancialYear($eFinancialYear)
			->group(['hash', 'accountLabel', 'isOpening'])
			->getCollection();

		$cOperation = \journal\Operation::model()
			->select($select)
			->whereFinancialYear($eFinancialYear)
			->group(['hash', 'accountLabel', 'isOpening'])
			->getCollection();

		$opening = array_filter(
			self::groupByHash($cOperationOpening, []),
			fn($lines, $hash) => (
				str_ends_with($hash, \journal\JournalSetting::HASH_LETTER_RETAINED) or
				array_filter($lines, fn($line) => $line['isOpening'] or self::getCategory($line['account']) !== self::RESULT) === $lines
			),
			ARRAY_FILTER_USE_BOTH
		);

		$movements = self::groupByHash($cOperation, $opening);

		return [$opening, $movements];

	}

	private static function groupByHash(\Collection $cOperation, array $exclude): array {

		$lines = [];

		foreach($cOperation as $eOperation) {

			$hash = (string)$eOperation['hash'];

			if(isset($exclude[$hash])) {
				continue;
			}

			$lines[$hash][] = [
				'account' => $eOperation['accountLabel'],
				'debit' => $eOperation['debit'],
				'credit' => $eOperation['credit'],
				'isOpening' => $eOperation['isOpening'],
			];

		}

		return $lines;

	}

	// Les soldes par compte, débit moins crédit
	private static function getBalances(array $movements): array {

		$balances = [];

		foreach($movements as $lines) {
			foreach($lines as $line) {
				$balances[$line['account']] = ($balances[$line['account']] ?? 0.0) + $line['debit'] - $line['credit'];
			}
		}

		return array_map(fn($balance) => round($balance, 2), $balances);

	}

	/**
	 * Le bilan en lecture fonctionnelle (R27 à R29). Le résultat de l'exercice, que la clôture ne vire pas
	 * au 12, entre dans les ressources stables comme au bilan. L'actif circulant et la trésorerie se lisent
	 * compte par compte, sans compensation entre un compte débiteur et un compte créditeur (R29, PCG,
	 * art. 1215-51).
	 */
	private static function getFunctionalBalance(array $balances): array {

		$amounts = [
			'stableResources' => 0.0,
			'stableUses' => 0.0,
			'currentAssets' => 0.0,
			'currentLiabilities' => 0.0,
			'cash' => 0.0,
			'cashLiabilities' => 0.0,
		];

		foreach($balances as $account => $balance) {

			$category = self::getCategory($account);

			if($category === self::STABLE_RESOURCE or $category === self::RESULT) {
				$amounts['stableResources'] -= $balance;
			} else if($category === self::STABLE_USE) {
				$amounts['stableUses'] += $balance;
			} else if($category === self::WORKING_CAPITAL) {
				$amounts[$balance > 0 ? 'currentAssets' : 'currentLiabilities'] += abs($balance);
			} else if($category === self::TREASURY) {
				$amounts[$balance > 0 ? 'cash' : 'cashLiabilities'] += abs($balance);
			}

		}

		$amounts['funds'] = $amounts['stableResources'] - $amounts['stableUses'];
		$amounts['workingCapital'] = $amounts['currentAssets'] - $amounts['currentLiabilities'];
		$amounts['treasury'] = $amounts['cash'] - $amounts['cashLiabilities'];

		return array_map(fn($amount) => round($amount, 2), $amounts);

	}

	// Les chiffres du bilan de clôture, ceux que le document de l'exercice affiche (R9), et les ratios qu'en tire la page de l'endettement (R31, R32)
	public static function computeSheet(\financialYear\FinancialYear $eFinancialYear, \Collection $cOperationThirdParty = new \Collection()): array {

		$figures = BalanceSheetModelLib::getSheet($eFinancialYear, new \financialYear\FinancialYear(), \financialYear\DocumentLib::CLOSING, FALSE, $cOperationThirdParty)['sheet']['figures'];

		return [
			'equity' => $figures['equity'],
			'total' => $figures['total'],
			'debts' => $figures['debts'],
			'autonomy' => self::getRatio($figures['equity'], $figures['total']),
			'debtRatio' => self::getRatio($figures['debts'], $figures['total']),
		];

	}

	// Ce que les lignes acceptées ont fait au résultat, crédit moins débit, à l'ouverture et dans l'exercice
	private static function getFlow(array $opening, array $movements, \Closure $accept): float {

		$flow = 0.0;

		foreach([$opening, $movements] as $lines) {
			foreach($lines as $linesHash) {
				foreach($linesHash as $line) {
					if($accept($line['account'])) {
						$flow += $line['credit'] - $line['debit'];
					}
				}
			}
		}

		return $flow;

	}

	// Les jours de l'exercice, ouverture et clôture comprises
	private static function getDays(\financialYear\FinancialYear $eFinancialYear): int {
		return new \DateTimeImmutable($eFinancialYear['startDate'])->diff(new \DateTimeImmutable($eFinancialYear['endDate']))->days + 1;
	}

	// Le produit brut (R102) : la production nette d'achats d'animaux, la marge sur marchandises et les subventions d'exploitation
	private static function getGrossProduct(array $sig): float {

		return (
			$sig[SigLib::PRODUCTION_EXERCICE_NET_ACHAT_ANIMAUX] +
			$sig[SigLib::VENTE_MARCHANDISES] -
			$sig[SigLib::COUT_ACHAT_MARCHANDISES] +
			$sig[SigLib::SUBVENTIONS_EXPLOITATION]
		);

	}

	// Un ratio dont le dénominateur est nul ou négatif ne s'affiche pas (R12)
	private static function getRatio(float $numerator, float $denominator): ?float {

		if(round($denominator, 2) <= 0.0) {
			return NULL;
		}

		return $numerator / $denominator * 100;

	}

	/**
	 * Les débits et les crédits des lignes acceptées, à l'ouverture et dans l'exercice, hors report des soldes : la TVA
	 * des flux toutes taxes (R80, R81). Le report d'un compte de TVA d'attente est la TVA d'un exercice d'avant.
	 *
	 * @return array{debit: float, credit: float}
	 */
	private static function getVatSides(array $opening, array $movements, \Closure $accept): array {

		$sides = ['debit' => 0.0, 'credit' => 0.0];

		foreach([$opening, $movements] as $lines) {
			foreach($lines as $linesHash) {
				foreach($linesHash as $line) {
					if($line['isOpening'] === FALSE and $accept($line['account'])) {
						$sides['debit'] += $line['debit'];
						$sides['credit'] += $line['credit'];
					}
				}
			}
		}

		return $sides;

	}

	/**
	 * Une écriture dont toutes les lignes sont au 445 et dont une au moins est au 44585 déplace une TVA entre la
	 * déduction et l'attente du règlement, sans passer d'achat : la constatation au dépôt, le reclassement d'une saisie,
	 * leur forme d'avoir (R81).
	 */
	private static function isVatDeductedUnpaidTransfer(array $lines): bool {

		$isVat = fn(array $line) => \account\AccountLabelLib::isFromClass($line['account'], (string)\account\AccountSetting::VAT_CLASS);
		$isDeductedUnpaid = fn(array $line) => \account\AccountLabelLib::isFromClass($line['account'], \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS);

		return (array_all($lines, $isVat) and array_any($lines, $isDeductedUnpaid));

	}

	/**
	 * La TVA déduite avant règlement que le délai fournisseurs compte, hors report des soldes (R81). Au règlement, le
	 * débit du 44585 remplace la ligne de taxe de l'achat et se lit comme elle, au débit seul, pour la part des charges
	 * dans les charges et les immobilisations de l'écriture : la taxe d'une immobilisation n'entre pas au flux, dont
	 * l'immobilisation est absente. La part se lit sur le hors taxe, sans les taux : une facture mixte à deux taux en
	 * rend une valeur approchée. Une écriture dont ni les charges ni les immobilisations ne sont en solde débiteur
	 * compte son débit entier.
	 */
	private static function getVatDeductedUnpaid(array $opening, array $movements): float {

		$vat = 0.0;

		foreach([$opening, $movements] as $lines) {
			foreach($lines as $linesHash) {

				$linesHash = array_filter($linesHash, fn(array $line) => $line['isOpening'] === FALSE);

				$debit = 0.0;
				$charges = 0.0;
				$assets = 0.0;

				foreach($linesHash as $line) {

					if(\account\AccountLabelLib::isFromClass($line['account'], \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS)) {
						$debit += $line['debit'];
					} else if(\account\AccountLabelLib::isFromClass($line['account'], (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS)) {
						$charges += $line['debit'] - $line['credit'];
					} else if(\account\AccountLabelLib::isFromClass($line['account'], (string)\account\AccountSetting::ASSET_GENERAL_CLASS)) {
						$assets += $line['debit'] - $line['credit'];
					}

				}

				// Un avoir compensé dans le règlement peut mettre une classe en solde créditeur : la part reste entre 0 et 1
				$charges = max($charges, 0.0);
				$assets = max($assets, 0.0);

				$vat += ($charges + $assets > 0.0) ? $debit * $charges / ($charges + $assets) : $debit;

			}
		}

		return $vat;

	}

	/**
	 * Les délais de paiement d'un exercice (R80 à R82, R85), en jours de son flux toutes taxes, la TVA comptée quand
	 * l'exercice n'est pas hors TVA de bout en bout. `hasBalance` dit si une créance ou une dette reste à la clôture,
	 * à l'euro : sans elle, la case d'un exercice de trésorerie porte une phrase et non un nombre de jours.
	 *
	 * @return array{customerDays: array{days: ?float, hasBalance: bool}, supplierDays: array{days: ?float, hasBalance: bool}}
	 */
	private static function getPaymentDays(array $values, bool $hasVat): array {

		$paymentDays = [];

		foreach(['customerDays' => $values['customers'], 'supplierDays' => $values['suppliers']] as $key => $side) {
			$paymentDays[$key] = [
				'days' => self::getDaysRatio($side['balance'], $side['flow'] + ($hasVat ? $side['vat'] : 0.0), $values['days']),
				'hasBalance' => round($side['balance']) > 0.0,
			];
		}

		return $paymentDays;

	}

	/**
	 * La rotation d'une nature de stock (R83, R84) : le stock moyen de l'exercice en jours du flux qu'il alimente. Un
	 * premier exercice sans bilan d'ouverture tourne sur la moitié de son stock de clôture (CL-65).
	 *
	 * @return array{days: ?float, hasStock: bool}
	 */
	private static function getRotation(array $balancesOpening, array $balancesClosing, array $roots, array $excluded, float $flow, int $days): array {

		$stockOpening = self::getAccountsBalance($balancesOpening, $roots, $excluded);
		$stockClosing = self::getAccountsBalance($balancesClosing, $roots, $excluded);

		return [
			'days' => self::getDaysRatio(($stockOpening + $stockClosing) / 2, $flow, $days),
			'hasStock' => (round($stockOpening) !== 0.0 or round($stockClosing) !== 0.0),
		];

	}

	/**
	 * La somme des soldes, débit moins crédit, des comptes sous `$roots` et hors de `$excluded`. `$kept` ne retient que
	 * les soldes qu'il accepte, compte par compte (R29) : les débiteurs pour des créances, les créditeurs pour des
	 * dettes. Sans lui, tous les soldes sont sommés, comme un stock.
	 */
	private static function getAccountsBalance(array $balances, array $roots, array $excluded, ?\Closure $kept = NULL): float {

		$total = 0.0;

		foreach($balances as $account => $balance) {
			if(
				\account\AccountLabelLib::isFromClasses($account, $roots) and
				\account\AccountLabelLib::isFromClasses($account, $excluded) === FALSE and
				($kept === NULL or $kept($balance))
			) {
				$total += $balance;
			}
		}

		return $total;

	}

	// Un montant en jours de son flux (R80, R83) ; un flux nul ou négatif ne s'affiche pas, comme un ratio (R12, R85)
	private static function getDaysRatio(float $amount, float $flow, int $days): ?float {

		if(round($flow, 2) <= 0.0) {
			return NULL;
		}

		return $amount / $flow * $days;

	}

	/**
	 * Une écriture dont toutes les lignes tombent dans la même catégorie est neutre (R58), si elle s'y équilibre :
	 * une ligne seule sous son hash, dont la contrepartie a été passée sous un autre, change bien le FR.
	 */
	private static function isNeutral(array $lines): bool {

		$categories = array_unique(array_map(fn($line) => self::getCategory($line['account']), $lines));
		$balance = array_sum(array_map(fn($line) => $line['debit'] - $line['credit'], $lines));

		return (count($categories) === 1 and round($balance, 2) === 0.0);

	}

	public static function getCategory(string $account): ?string {

		if(\account\AccountLabelLib::isFromClasses($account, \account\AccountSetting::LOAN_ACCRUED_INTERESTS_CLASSES)) {
			return self::WORKING_CAPITAL;
		}

		for($length = mb_strlen($account); $length > 0; $length--) {

			$prefix = mb_substr($account, 0, $length);

			if(isset(self::CATEGORIES[$prefix])) {
				return self::CATEGORIES[$prefix];
			}

		}

		return NULL;

	}

}
?>
