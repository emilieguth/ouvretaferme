<?php
namespace journal;

/**
 * Le livre-journal des recettes d'une année civile, par catégorie de revenu.
 *
 * Il sert une entreprise individuelle au micro-BA qui a déclaré une activité annexe : chaque section
 * donne les recettes d'une catégorie, son total et la case de la 2042-C-PRO où le reporter. Il sert aussi
 * la micro-entreprise, dont les recettes non rangées forment une section à elles, sans case : sans activité
 * déclarée, le livre ne sait pas laquelle est la sienne, et pose les cases de chacune. Les trois
 * régimes micro se déclarent à l'année civile, d'où une édition par année et non par exercice : un
 * exercice décalé couvre deux années, et une année lit tous les exercices qui la recoupent.
 *
 * L'édition ne lit que la comptabilité : un total qui se recopie sur une déclaration est celui des
 * écritures, pas d'une ligne du cahier de caisse qui peut encore changer. Les lignes du cahier pas encore
 * importées se comptent à part, pour le dire en tête.
 */
class IncomeBookLib {

	const AGRICULTURAL = 'agricultural';

	/** Les recettes d'un exercice en micro-entreprise qu'aucune catégorie ne range, en tête du livre. */
	const MICRO_ENTREPRISE = 'micro-entreprise';

	/** L'ordre des sections : l'activité agricole d'abord, puis les catégories annexes. */
	const CATEGORIES = [
		self::AGRICULTURAL,
		\account\Account::COMMERCIAL_SALES,
		\account\Account::COMMERCIAL_SERVICES,
		\account\Account::COMMERCIAL_FURNISHED_CLASSIFIED,
		\account\Account::COMMERCIAL_FURNISHED,
		\account\Account::NON_COMMERCIAL,
	];

	/**
	 * Les cases de la 2042-C-PRO n° 11222*28 (revenus 2025), pour le déclarant 1, le déclarant 2 et une
	 * personne à charge. Le meublé de tourisme, classé ou non, et les chambres d'hôtes se déclarent sur les lignes
	 * des locations meublées non professionnelles soumises aux cotisations de la MSA : la location n'est
	 * professionnelle que si ses recettes dépassent 23 000 € et dépassent aussi les autres revenus d'activité du
	 * foyer (article 155 du CGI, IV, 2), ce que les comptes ne disent pas. Une seule table, à relire à la parution du formulaire
	 * suivant, avec FORM_YEAR.
	 */
	const BOXES = [
		self::AGRICULTURAL => ['5XB', '5YB', '5ZB'],
		\account\Account::COMMERCIAL_SALES => ['5KO', '5LO', '5MO'],
		\account\Account::COMMERCIAL_SERVICES => ['5KP', '5LP', '5MP'],
		\account\Account::COMMERCIAL_FURNISHED_CLASSIFIED => ['5NJ', '5OJ', '5PJ'],
		\account\Account::COMMERCIAL_FURNISHED => ['5NK', '5OK', '5PK'],
		\account\Account::NON_COMMERCIAL => ['5HQ', '5IQ', '5JQ'],
	];

	/** L'année de revenus du dernier formulaire relu : au-delà, l'édition le dit. */
	const FORM_YEAR = 2025;

	/**
	 * Les comptes que lit la section agricole, ce que le micro-BA compte en recettes : les ventes, les aides
	 * et le remboursement forfaitaire de TVA, les ristournes des coopératives et les indemnités d'assurance.
	 * Les catégories annexes lisent les ventes, et la non commerciale aussi ses recettes hors ventes
	 * (`isAncillaryIncome()`). Les ventes se lisent avec leurs rabais, remises et ristournes accordés (709),
	 * qui viennent au débit et réduisent la recette encaissée.
	 */
	const SALES_CLASS = '70';
	const GRANT_CLASS = '74';
	const AGRICULTURAL_CLASSES = [self::GRANT_CLASS, '754', '7587'];
	const NON_COMMERCIAL_CLASSES = [self::GRANT_CLASS, '758'];
	const AGRICULTURAL_EXCLUDED_CLASS = \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS;

	/**
	 * L'écart de règlement d'une recette du cahier de caisse : la ligne que le cahier écrit au 658 ou au 758 quand la somme
	 * reçue diffère du règlement (`\cash\SuggestionLib::importCreateGap()` pour une transaction Stripe ou SumUp, le reste
	 * d'un trop-perçu dans `importCreateFromRatios()`). Les recettes à retenir sont les sommes encaissées (article 64 bis
	 * du CGI, I) : la ligne entre au livre avec son signe et ramène la vente, comptée à son montant, à la somme reçue.
	 *
	 * Elle se reconnaît à son groupe, celui d'une ligne du cahier venue d'une vente, d'une facture ou d'une cagnotte
	 * (`Cash.accountingHash`), et à son compte exact. Une ligne au 658 ou au 758 saisie à la main (pénalité, indemnité,
	 * écart de comptage) vient d'une autre source, ou d'aucune ligne du cahier : elle n'entre pas.
	 */
	const CASH_GAP_SOURCES = [\cash\Cash::SELL_SALE, \cash\Cash::SELL_INVOICE, \cash\Cash::WALLET];
	const CASH_GAP_CLASSES = [\account\AccountSetting::CHARGES_OTHER_CLASS, \account\AccountSetting::PRODUCT_OTHER_CLASS];

	/**
	 * Le plafond sous lequel une recette du micro-BNC peut entrer dans un total de fin de journée, sans l'identité
	 * du client en regard. C'est la limite du 3° du I de l'article 286 du CGI, posée pour les opérations au comptant
	 * et les services rendus à des particuliers, que le BOI-BNC-DECLA-20-30-20120912 § 30 étend au document de
	 * l'article 102 ter, 4 pour une recette payée en espèces et au comptant. L'identité reste due sur la pièce
	 * justificative. Les comptes ne disent pas si le client est un particulier : une recette d'un professionnel
	 * sous le plafond n'est pas comptée comme incomplète. Le texte compare le montant de la recette, ce que le
	 * client verse : l'écriture étant HT, elle se compare avec sa TVA.
	 */
	const NON_COMMERCIAL_CASH_THRESHOLD = 76;

	/** Les régimes dont l'entreprise individuelle reçoit le livre-journal. */
	const TAX_SYSTEMS = [\financialYear\FinancialYear::MICRO_BA, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL];

	/** Les sources du cahier de caisse qui portent une recette. */
	const CASH_SOURCES = [\cash\Cash::SELL_MANUAL, \cash\Cash::SELL_SALE, \cash\Cash::SELL_INVOICE];

	/**
	 * Les années civiles que l'édition sert, de la plus récente à la plus ancienne. Une année s'ouvre quand
	 * un de ses exercices est celui d'une entreprise individuelle au micro-BA ou au réel, et seulement derrière
	 * la porte de l'activité annexe, case cochée. Au réel, l'entreprise individuelle choisit chaque année de
	 * rattacher son annexe ou de la déclarer au micro-BIC ou au micro-BNC, et il lui faut alors le
	 * livre-journal (B4-3). `isMicro()` n'est pas la bonne question : elle couvre aussi la micro-entreprise,
	 * qui n'a pas de case 5XB.
	 *
	 * La micro-entreprise a sa propre porte (`FinancialYear::acceptMicroEntreprise()`), sans la case de
	 * l'activité annexe ni la forme juridique.
	 */
	public static function getYears(): array {

		$isAncillaryWritable = \account\Account::isAncillaryWritable();

		$years = [];

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {

			if(self::acceptAncillary($eFinancialYear, $isAncillaryWritable) === FALSE and $eFinancialYear->acceptMicroEntreprise() === FALSE) {
				continue;
			}

			foreach(self::getYearsCovered($eFinancialYear) as $year) {
				$years[$year] = $year;
			}

		}

		krsort($years);

		return array_values($years);

	}

	/** L'année s'ouvre-t-elle par la porte de l'activité annexe, et non par la seule micro-entreprise ? */
	public static function isAncillary(int $year): bool {

		$isAncillaryWritable = \account\Account::isAncillaryWritable();

		return self::getFinancialYears($year)->contains(fn(\financialYear\FinancialYear $eFinancialYear) => self::acceptAncillary($eFinancialYear, $isAncillaryWritable));

	}

	private static function acceptAncillary(\financialYear\FinancialYear $eFinancialYear, bool $isAncillaryWritable): bool {

		return (
			$isAncillaryWritable and
			$eFinancialYear->isIndividual() and
			in_array($eFinancialYear['taxSystem'], self::TAX_SYSTEMS, TRUE)
		);

	}

	/** Les années de l'édition que couvre un exercice : deux pour un exercice décalé. */
	public static function getYearsByFinancialYear(\financialYear\FinancialYear $eFinancialYear): array {

		return array_values(array_intersect(self::getYears(), self::getYearsCovered($eFinancialYear)));

	}

	/**
	 * Les documents de l'exercice, un par année : la clé d'un document est le couple (exercice, type), et un
	 * exercice décalé en porte deux.
	 */
	public static function getDocuments(\financialYear\FinancialYear $eFinancialYear): array {

		return array_map(fn(int $year) => \financialYear\Document::getYearlyType(\financialYear\DocumentLib::INCOME_BOOK, $year), self::getYearsByFinancialYear($eFinancialYear));

	}

	private static function getYearsCovered(\financialYear\FinancialYear $eFinancialYear): array {

		return range((int)substr($eFinancialYear['endDate'], 0, 4), (int)substr($eFinancialYear['startDate'], 0, 4));

	}

	/** Les exercices qui recoupent l'année, du plus ancien au plus récent. */
	public static function getFinancialYears(int $year): \Collection {

		return \financialYear\FinancialYearLib::getAll()
			->find(fn(\financialYear\FinancialYear $eFinancialYear) => (
				$eFinancialYear['startDate'] <= self::getEndDate($year) and
				$eFinancialYear['endDate'] >= self::getStartDate($year)
			))
			->sort(['startDate' => SORT_ASC]);

	}

	/**
	 * Le livre d'une année reste provisoire tant qu'un des exercices qu'elle lit est ouvert : une écriture
	 * peut encore s'y ajouter, quel que soit l'exercice qui porte le document.
	 */
	public static function isProvisional(int $year): bool {

		return self::hasOpenFinancialYear(self::getFinancialYears($year));

	}

	private static function hasOpenFinancialYear(\Collection $cFinancialYear): bool {

		return $cFinancialYear->contains(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear->isClosed() === FALSE);

	}

	/** La pile des livres d'un exercice est provisoire dès qu'un de ses livres l'est. */
	public static function isProvisionalByFinancialYear(\financialYear\FinancialYear $eFinancialYear): bool {

		return array_any(self::getYearsByFinancialYear($eFinancialYear), fn(int $year) => self::isProvisional($year));

	}

	public static function getStartDate(int $year): string {
		return $year.'-01-01';
	}

	public static function getEndDate(int $year): string {
		return $year.'-12-31';
	}

	/**
	 * L'édition d'une année : ses exercices, ses sections dans l'ordre de CATEGORIES (une catégorie sans recette
	 * n'en a pas), et ce que les en-têtes disent de la tenue.
	 *
	 * Une année est au réel dès qu'un des exercices qui la recoupent n'est pas au micro-BA : un exercice décalé
	 * peut rendre une année mixte, et sa section agricole ne porte alors pas la case 5XB (B4-A7).
	 *
	 * Une année dont un exercice est en micro-entreprise porte les activités de ce régime, avec leurs cases et
	 * leurs seuils (`ThresholdLib::getMicroEntrepriseActivities()`).
	 *
	 * @return array{startDate: string, endDate: string, cFinancialYear: \Collection, sections: array, isAccrual: bool, isReal: bool, change: ?array, activities: array}
	 */
	public static function getBook(int $year): array {

		$cFinancialYear = self::getFinancialYears($year);

		return [
			'startDate' => self::getStartDate($year),
			'endDate' => self::getEndDate($year),
			'cFinancialYear' => $cFinancialYear,
			'isProvisional' => self::hasOpenFinancialYear($cFinancialYear),
			'sections' => self::getSections(self::getStartDate($year), self::getEndDate($year), $cFinancialYear),
			'isAccrual' => $cFinancialYear->contains(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear->isAccrualAccounting()),
			'isReal' => $cFinancialYear->contains(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear['taxSystem'] !== \financialYear\FinancialYear::MICRO_BA),
			'change' => self::getTenureChange($cFinancialYear),
			'activities' => $cFinancialYear->contains(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear->acceptMicroEntreprise()) ?
				\overview\ThresholdLib::getMicroEntrepriseActivities($year) :
				[],
		];

	}

	/**
	 * Une ligne compte-t-elle dans une catégorie annexe ? Les ventes toujours. Les aides et subventions (74,
	 * hors quote-part des subventions d'équipement du 747) et les produits divers de gestion courante (758,
	 * indemnités du 7587 comprises) seulement dans la non commerciale : le micro-BNC compte les recettes
	 * accessoires, subventions et indemnités comprises (BOI-BNC-DECLA-20-10 § 40, § 60 et § 80 ;
	 * BOI-BNC-BASE-20-20 § 110), alors que le chiffre d'affaires du micro-BIC n'en compte aucune
	 * (BOI-BIC-DECLA-10-10-20 § 1). Une ristourne (754) rangée dans une catégorie annexe n'entre dans aucune
	 * section.
	 */
	public static function isAncillaryIncome(string $category, string $accountNumber): bool {

		if(str_starts_with($accountNumber, self::SALES_CLASS)) {
			return TRUE;
		}

		return (
			$category === \account\Account::NON_COMMERCIAL and
			\account\AccountLabelLib::isFromClasses($accountNumber, self::NON_COMMERCIAL_CLASSES) and
			str_starts_with($accountNumber, self::AGRICULTURAL_EXCLUDED_CLASS) === FALSE
		);

	}

	/** Une ligne compte-t-elle dans la section agricole, ou celle d'une micro-entreprise, qui lit les mêmes comptes ? */
	public static function isAgriculturalIncome(string $accountNumber): bool {
		return \account\AccountLabelLib::isFromClasses($accountNumber, [self::SALES_CLASS, ...self::AGRICULTURAL_CLASSES]);
	}

	/**
	 * La catégorie annexe de chaque compte rangé, par exercice : `[exercice][numéro] => catégorie`. Le numéro
	 * est exact, comme le lit une écriture : un sous-compte non rangé n'hérite pas de la catégorie de son parent.
	 * Un exercice sans compte rangé n'a pas d'entrée.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function getCategoriesByClass(\Collection $cFinancialYear): array {

		$categories = [];

		foreach($cFinancialYear as $eFinancialYear) {
			foreach(\account\AccountLib::getClassesByIncomeCategory($eFinancialYear) as $category => $classes) {
				foreach($classes as $class) {
					$categories[$eFinancialYear['id']][$class] = $category;
				}
			}
		}

		return $categories;

	}

	/**
	 * Une seule requête sur les exercices donnés, bornée aux dates données : l'année civile pour l'édition
	 * (`getBook()`), les dates de l'exercice pour la synthèse au livre, qui lit ainsi les mêmes comptes que le
	 * livre. Elle passe par l'index (financialYear, accountLabel), mesuré en `range` sur la 2149 : aucune
	 * colonne nouvelle à indexer.
	 *
	 * La catégorie d'une ligne est celle de son compte sur son exercice, lue par le numéro exact
	 * du compte que porte l'écriture, comme le déplacement de l'activité annexe (`AncillaryMoveLib`) : un
	 * sous-compte non rangé n'hérite pas de la catégorie de son parent. Une ligne d'un compte agricole hors
	 * des ventes, rangé en catégorie annexe (un sous-compte de 741, 742, 743 ou 748), est une aide de
	 * l'activité annexe : la section non commerciale la lit, une section commerciale non, et aucune ne la
	 * verse en 5XB, où elle gonflerait le bénéfice agricole (`isAncillaryIncome()`). La section non commerciale
	 * lit aussi les produits divers de gestion courante (758) rangés chez elle, que les sections agricole et
	 * `MICRO_ENTREPRISE` ne lisent qu'au 7587.
	 *
	 * Un compte non rangé d'un exercice en micro-entreprise fait la section `MICRO_ENTREPRISE`, qui lit les
	 * mêmes comptes que la section agricole : c'est la même liste de recettes, et seule une année qui mêle les
	 * deux régimes les sépare.
	 *
	 * Toute section lit aussi l'écart de règlement d'une recette du cahier (`CASH_GAP_SOURCES`), dans la catégorie de
	 * son compte comme les autres lignes : non rangé, le 658 et le 758 vont à la section agricole ou `MICRO_ENTREPRISE`.
	 *
	 * Chaque ligne de `cOperation` porte sa recette signée en `income` (`getSection()`), que lit l'édition du livre.
	 * L'écran du livre des recettes, la Synthèse et ses graphiques mensuels lisent toute la classe 7 par
	 * `CashReceiptsBookLib`, et non ces sections.
	 *
	 * @return array<string, array{category: string, cOperation: \Collection, total: float, aid: float, missing: int}>
	 */
	public static function getSections(string $startDate, string $endDate, \Collection $cFinancialYear): array {

		if($cFinancialYear->empty()) {
			return [];
		}

		$categories = self::getCategoriesByClass($cFinancialYear);

		$categoriesUnranged = [];

		foreach($cFinancialYear as $eFinancialYear) {
			$categoriesUnranged[$eFinancialYear['id']] = $eFinancialYear->acceptMicroEntreprise() ? self::MICRO_ENTREPRISE : self::AGRICULTURAL;
		}

		$mCashGap = \cash\Cash::model()
			->where('s1.accountingHash', new \Sql('m1.hash'))
			->whereSource('IN', self::CASH_GAP_SOURCES);

		$isCashGap = '(m1.accountNumber IN ('.implode(', ', array_map(fn(string $class) => Operation::model()->format($class), self::CASH_GAP_CLASSES)).') AND '.$mCashGap->existsSql().')';

		$cOperation = Operation::model()
			->select([
				'id', 'financialYear', 'date', 'accountNumber', 'document', 'description', 'amount', 'type', 'vatRate',
				'isCashGap' => new \Sql($isCashGap, 'bool'),
				'thirdParty' => ['name'],
				'paymentMethod' => ['name', 'fqn'],
			])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereDate('BETWEEN', new \Sql(Operation::model()->format($startDate).' AND '.Operation::model()->format($endDate)))
			->whereIsOpening(FALSE)
			// La créance constatée à la clôture n'est pas une recette, ni son extourne à l'ouverture :
			// le produit entre avec l'encaissement. Les deux se reconnaissent à la lettre de leur groupe
			// (`OperationLib::isAccrualHash()`).
			->or(
				fn() => $this->whereHash(NULL),
				fn() => $this
					->whereHash('NOT LIKE', '%'.JournalSetting::HASH_LETTER_ACCRUAL)
					->whereHash('NOT LIKE', '%'.JournalSetting::HASH_LETTER_ACCRUAL.JournalSetting::HASH_LETTER_RETAINED),
			)
			->or(
				fn() => $this->whereAccountLabel('LIKE', IncomeBookLib::SALES_CLASS.'%'),
				// Le 758 entre déjà par sa propre branche : celle-ci n'ajoute que le 658, et garde un préfixe
				// de compte pour que l'index (financialYear, accountLabel) reste lu en `range`
				fn() => $this
					->whereAccountLabel('LIKE', \account\AccountSetting::CHARGES_OTHER_CLASS.'%')
					->where($isCashGap),
				...array_map(fn(string $class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'), array_unique([...self::AGRICULTURAL_CLASSES, ...self::NON_COMMERCIAL_CLASSES]))
			)
			->whereAccountLabel('NOT LIKE', self::AGRICULTURAL_EXCLUDED_CLASS.'%')
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$cOperationByCategory = [];

		foreach($cOperation as $eOperation) {

			$category = $categories[$eOperation['financialYear']['id']][$eOperation['accountNumber']] ?? $categoriesUnranged[$eOperation['financialYear']['id']];

			if($eOperation['isCashGap']) {
				$isRead = TRUE;
			} else if(in_array($category, [self::AGRICULTURAL, self::MICRO_ENTREPRISE], TRUE)) {
				$isRead = self::isAgriculturalIncome($eOperation['accountNumber']);
			} else {
				$isRead = self::isAncillaryIncome($category, $eOperation['accountNumber']);
			}

			if($isRead === FALSE) {
				continue;
			}

			$cOperationByCategory[$category] ??= new \Collection();
			$cOperationByCategory[$category][$eOperation['id']] = $eOperation;

		}

		$sections = [];

		foreach([self::MICRO_ENTREPRISE, ...self::CATEGORIES] as $category) {

			if(array_key_exists($category, $cOperationByCategory) === FALSE) {
				continue;
			}

			$sections[$category] = self::getSection($category, $cOperationByCategory[$category]);

		}

		return $sections;

	}

	/**
	 * Un avoir vient en négatif, et le total est le solde crédit moins débit. Seule la section non
	 * commerciale compte les recettes sans client ou sans forme de versement : le micro-BNC les exige ligne
	 * par ligne, sauf pour un paiement en espèces de moins de 76 € (article 286 du CGI, I, 3°, et
	 * BOI-BNC-DECLA-20-30-20120912 § 30), le micro-BIC et le micro-BA n'exigent que la pièce.
	 *
	 * `aid` est la part du total hors des ventes (74, 754, 7587), que le micro-BIC ne compte pas dans son
	 * chiffre d'affaires (BOI-BIC-DECLA-10-10-20 § 1) : la micro-entreprise la lit pour la retirer elle-même. L'écart de
	 * règlement n'en fait pas partie : il ramène une vente à la somme reçue.
	 */
	private static function getSection(string $category, \Collection $cOperation): array {

		$total = 0.0;
		$aid = 0.0;
		$missing = 0;

		foreach($cOperation as $eOperation) {

			$eOperation['income'] = match($eOperation['type']) {
				Operation::CREDIT => $eOperation['amount'],
				Operation::DEBIT => -$eOperation['amount'],
			};
			$total += $eOperation['income'];

			if(
				str_starts_with($eOperation['accountNumber'], self::SALES_CLASS) === FALSE and
				$eOperation['isCashGap'] === FALSE
			) {
				$aid += $eOperation['income'];
			}

			if(
				$category === \account\Account::NON_COMMERCIAL and
				self::isMissing($eOperation)
			) {
				$missing++;
			}

		}

		return [
			'category' => $category,
			'cOperation' => $cOperation,
			'total' => round($total, 2),
			'aid' => round($aid, 2),
			'missing' => $missing,
		];

	}

	private static function isMissing(Operation $eOperation): bool {

		if(
			$eOperation['paymentMethod']->notEmpty() and
			$eOperation['paymentMethod']['fqn'] === \payment\MethodLib::CASH and
			abs($eOperation['income']) * (1 + $eOperation['vatRate'] / 100) < self::NON_COMMERCIAL_CASH_THRESHOLD
		) {
			return FALSE;
		}

		return ($eOperation['thirdParty']->empty() or $eOperation['paymentMethod']->empty());

	}

	/**
	 * La tenue d'un exercice, telle que la date d'une recette la suit : de l'encaissement au livre des
	 * recettes et en trésorerie, de la facture à l'engagement.
	 */
	public static function getTenure(\financialYear\FinancialYear $eFinancialYear): string {

		if($eFinancialYear->isCashReceipts()) {
			return \financialYear\FinancialYear::CASH_RECEIPTS;
		}

		return $eFinancialYear['accountingType'];

	}

	/**
	 * Le changement de tenue dans l'année, que les comptes clients doivent régulariser à sa date. Il ne se dit que si la date d'une recette change de
	 * sens, donc si l'un des deux côtés est à l'engagement : passer de la trésorerie au livre des recettes
	 * ne change rien à la date.
	 *
	 * @return ?array{date: string, before: string, after: string}
	 */
	public static function getTenureChange(\Collection $cFinancialYear): ?array {

		$tenures = [];

		foreach($cFinancialYear as $eFinancialYear) {
			$tenures[] = ['date' => $eFinancialYear['endDate'], 'tenure' => self::getTenure($eFinancialYear)];
		}

		for($position = 1; $position < count($tenures); $position++) {

			$before = $tenures[$position - 1]['tenure'];
			$after = $tenures[$position]['tenure'];

			if(
				$before !== $after and
				in_array(\financialYear\FinancialYear::ACCRUAL, [$before, $after], TRUE)
			) {
				return ['date' => $tenures[$position - 1]['date'], 'before' => $before, 'after' => $after];
			}

		}

		return NULL;

	}

	/**
	 * Les lignes du cahier de caisse de l'année qui ne sont pas en comptabilité, sur les sources d'une
	 * édition : les lignes validées comptent dans le sens de l'édition (un encaissement pour les recettes,
	 * une sortie pour les achats), celles de l'autre sens se déduisent comme un avoir. Un brouillon n'est pas
	 * une ligne pour celui qui tient le cahier.
	 *
	 * Avec `$accept`, une ligne ne compte que si l'exercice qui couvre sa date admet son compte : les comptes
	 * d'une catégorie se rangent par exercice, et un achat agricole payé en espèces n'a rien à faire en tête
	 * d'un registre de l'activité commerciale.
	 *
	 * @param ?\Closure(\financialYear\FinancialYear, ?string): bool $accept
	 * @return array{count: int, amount: float}
	 */
	public static function getCashPending(int $year, array $sources, string $typePositive, ?\Closure $accept = NULL): array {

		// Une opération d'un cahier désactivé n'entre plus en comptabilité (`CashLib::whereForAccounting()`)
		$cCash = \cash\CashLib::whereForAccounting(\cash\Cash::model())
			->select(['id', 'date', 'type', 'accountNumber', 'amountExcludingVat'])
			->whereStatus(\cash\Cash::VALID)
			->whereSource('IN', $sources)
			->whereAccountingHash(NULL)
			->whereDate('BETWEEN', new \Sql(\cash\Cash::model()->format(self::getStartDate($year)).' AND '.\cash\Cash::model()->format(self::getEndDate($year))))
			->getCollection();

		if($accept !== NULL) {

			$cFinancialYear = self::getFinancialYears($year);

			$cCash = $cCash->find(function(\cash\Cash $eCash) use ($cFinancialYear, $accept) {

				$eFinancialYear = $cFinancialYear->find(fn(\financialYear\FinancialYear $eFinancialYear) => (
					$eFinancialYear['startDate'] <= $eCash['date'] and
					$eFinancialYear['endDate'] >= $eCash['date']
				), limit: 1);

				return (
					$eFinancialYear->notEmpty() and
					$accept($eFinancialYear, $eCash['accountNumber'])
				);

			});

		}

		$sign = match($typePositive) {
			\cash\Cash::CREDIT => 1,
			\cash\Cash::DEBIT => -1,
		};

		$amount = 0.0;

		foreach($cCash as $eCash) {
			$amount += $sign * match($eCash['type']) {
				\cash\Cash::CREDIT => $eCash['amountExcludingVat'],
				\cash\Cash::DEBIT => -$eCash['amountExcludingVat'],
			};
		}

		return [
			'count' => $cCash->count(),
			'amount' => round($amount, 2),
		];

	}

}
?>
