<?php
namespace account;

class AccountLib extends AccountCrud {

	use \ModuleDeferred;

	// `incomeCategory` reste hors des propriétés de l'API, à la création comme à la modification :
	// `ModuleApi::convertProperties()` (`framework/core/Api.php:533`) échoue sur toute propriété de la liste
	// absente du corps, et un client existant serait refusé le jour où la structure coche la case.
	public static function getPropertiesCreate(?string $origin = NULL): \Closure {
		return function(Account $e) use ($origin) {

			$properties = ['financialYear', 'class', 'description', 'vatClass', 'vatRate', 'thirdParty'];

			if(Account::isAncillaryWritable() and $origin !== 'api') {
				$properties[] = 'incomeCategory';
			}

			return $properties;

		};
	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {
		return function(Account $e) use ($origin) {

			$properties = ['thirdParty'];

			if($e->acceptUpdateStatus()) {
				$properties[] = 'status';
			}
			if($e->acceptUpdateJournalCode()) {
				$properties[] = 'journalCode';
			}
			if($e->acceptUpdateDescription()) {
				$properties[] = 'description';
			}
			if($e->acceptUpdateVatRate()) {
				$properties[] = 'vatRate';
			}
			if($e->acceptUpdateVatClass()) {
				$properties[] = 'vatClass';
			}
			if($origin !== 'api' and $e->acceptUpdateIncomeCategory()) {
				$properties[] = 'incomeCategory';
			}
			// Après incomeCategory : `build()` suit l'ordre de la liste, et un compte rangé en entier perd sa part
			if($origin !== 'api' and $e->acceptUpdateSharedIncomeCategory()) {
				$properties[] = 'sharedIncomeCategory';
				$properties[] = 'sharedPartPercent';
			}

			return $properties;

		};
	}

	public static function getKey(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		return 'structure-accounts-'.$eStructure['id'].'-'.$eFinancialYear['id'].'-'.\Clock::date();

	}

	private static array $cAccountByKey = [];

	public static function emptyCache(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): void {

		unset(
			self::$cAccountByKey[self::getKey($eStructure, $eFinancialYear)],
			self::$usedByStructure[$eStructure['id']]
		);

	}

	public static function deferred(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): \Collection {

		$key = self::getKey($eStructure, $eFinancialYear);

		self::$cAccountByKey[$key] ??= Account::model()
			->select(Account::getSelection())
			->whereFinancialYear($eFinancialYear)
			->sort(['class' => SORT_ASC])
			->getCollection(index: 'class');

		return self::$cAccountByKey[$key];

	}

	private static array $usedByStructure = [];

	public static function getUsed(): array {

		$eStructure = \structure\Structure::getConnected();

		return self::$usedByStructure[$eStructure['id']] ??= [
			'classes' => self::readUsedClasses($eStructure),
			'labels' => self::readUsedLabels(),
		];

	}

	public static function isUsed(string $class): bool {

		$used = self::getUsed();

		if(in_array($class, $used['classes'])) {
			return TRUE;
		}

		foreach($used['labels'] as $accountLabel) {

			if(str_starts_with($accountLabel, $class)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	public static function fillOperationClosed(\Collection $cAccount): void {

		if(Account::isAncillaryWritable() === FALSE) {
			return;
		}

		// `find()` clone par défaut (`framework/core/Data.php:749`) : la valeur serait posée sur des copies
		$cAccountIncome = $cAccount->find(fn($eAccount) => $eAccount['custom'] and $eAccount->isIncomeClass(), clone: FALSE);

		if($cAccountIncome->empty()) {
			return;
		}

		$countsClosed = self::countOnClosedFinancialYears(array_unique($cAccountIncome->getColumn('class')));

		foreach($cAccountIncome as $eAccount) {
			$eAccount['nOperationClosed'] = $countsClosed[$eAccount['class']]['count'];
			$eAccount['eFinancialYearClosed'] = $countsClosed[$eAccount['class']]['eFinancialYear'];
		}

	}

	public static function countOnClosedFinancialYears(array $classes): array {

		$cFinancialYearClosed = \financialYear\FinancialYearLib::getAll()->find(fn($eFinancialYear) => $eFinancialYear['status'] === \financialYear\FinancialYear::CLOSE);

		$counts = [];
		$classByLabel = [];

		foreach($classes as $class) {
			$counts[$class] = ['count' => 0, 'eFinancialYear' => new \financialYear\FinancialYear()];
			$classByLabel[AccountLabelLib::pad($class)] = $class;
		}

		if($classes === [] or $cFinancialYearClosed->empty()) {
			return $counts;
		}

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'financialYear', 'count' => new \Sql('COUNT(*)', 'int')])
			->whereFinancialYear('IN', $cFinancialYearClosed->getIds())
			->whereAccountLabel('IN', array_keys($classByLabel))
			->group(['accountLabel', 'financialYear'])
			->getCollection();

		foreach($cOperation as $eOperation) {

			$class = $classByLabel[$eOperation['accountLabel']];
			$eFinancialYear = $cFinancialYearClosed[$eOperation['financialYear']['id']];

			$counts[$class]['count'] += $eOperation['count'];

			if(
				$counts[$class]['eFinancialYear']->empty() or
				$counts[$class]['eFinancialYear']['endDate'] < $eFinancialYear['endDate']
			) {
				$counts[$class]['eFinancialYear'] = $eFinancialYear;
			}

		}

		return $counts;

	}

	public static function getParent(Account $eAccount): Account {

		$eAccount->expects(['class', 'financialYear']);

		return self::getLongestPrefix(mb_substr($eAccount['class'], 0, -1), $eAccount['financialYear']);

	}

	public static function getLongestPrefix(string $class, \financialYear\FinancialYear $eFinancialYear): Account {

		$prefixes = [];

		for($length = mb_strlen($class); $length > 0; $length--) {
			$prefixes[] = mb_substr($class, 0, $length);
		}

		if($prefixes === []) {
			return new Account();
		}

		return Account::model()
			->select(Account::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereClass('IN', $prefixes)
			->sort(new \Sql('CHAR_LENGTH(class) DESC'))
			->get();

	}

	public static function countAncillary(): int {

		$cFinancialYearOpen = \financialYear\FinancialYearLib::getOpenFinancialYears();

		if($cFinancialYearOpen->empty()) {
			return 0;
		}

		return Account::model()
			->whereFinancialYear('IN', $cFinancialYearOpen->getIds())
			->whereIncomeCategory('!=', NULL)
			->count('class');

	}

	public static function getAncillary(): \Collection {

		$cFinancialYearOpen = \financialYear\FinancialYearLib::getOpenFinancialYears();

		if($cFinancialYearOpen->empty()) {
			return new \Collection();
		}

		// Un numéro présent sur deux exercices ouverts tient une seule ligne, comme dans countAncillary() :
		// l'index par numéro garde la dernière ligne lue, celle de l'exercice créé en dernier
		return Account::model()
			->select(['id', 'class', 'description', 'incomeCategory'])
			->whereFinancialYear('IN', $cFinancialYearOpen->getIds())
			->whereIncomeCategory('!=', NULL)
			->sort(['class' => SORT_ASC, 'financialYear' => SORT_ASC])
			->getCollection(index: 'class');

	}

	public static function getClassesByIncomeCategory(\financialYear\FinancialYear $eFinancialYear): array {

		$cAccount = Account::model()
			->select(['class', 'incomeCategory'])
			->whereFinancialYear($eFinancialYear)
			->whereIncomeCategory('!=', NULL)
			->getCollection();

		$classes = [];

		foreach($cAccount as $eAccount) {
			$classes[$eAccount['incomeCategory']][] = $eAccount['class'];
		}

		return $classes;

	}

	/**
	 * Les comptes de l'exercice qui portent une part de charge partagée, par numéro.
	 *
	 * @return array<string, array{category: string, partPercent: float}>
	 */
	public static function getShared(\financialYear\FinancialYear $eFinancialYear): array {

		$cAccount = Account::model()
			->select(['class', 'sharedIncomeCategory', 'sharedPartPercent'])
			->whereFinancialYear($eFinancialYear)
			->whereSharedIncomeCategory('!=', NULL)
			->getCollection();

		$shared = [];

		foreach($cAccount as $eAccount) {
			$shared[$eAccount['class']] = [
				'category' => $eAccount['sharedIncomeCategory'],
				'partPercent' => $eAccount['sharedPartPercent'],
			];
		}

		return $shared;

	}

	/**
	 * Les catégories qui peuvent recevoir une part, d'une fiche d'immobilisation comme d'une charge partagée :
	 * celles où l'exercice a un compte rangé, dans l'ordre du livre-journal, plus celle déjà en place si plus
	 * aucun compte n'y est rangé. Sans cette dernière, enregistrer le panneau sans y toucher basculerait la
	 * part dans l'activité agricole sans bruit (CL-07 du bout 5).
	 *
	 * @return array<string, bool> la catégorie, et vrai quand elle n'a plus de compte rangé
	 */
	public static function getAncillaryCategories(\financialYear\FinancialYear $eFinancialYear, ?string $categoryExisting): array {

		$declared = array_keys(self::getClassesByIncomeCategory($eFinancialYear));

		$categories = [];

		foreach(\journal\IncomeBookLib::CATEGORIES as $category) {

			if(in_array($category, $declared, TRUE)) {
				$categories[$category] = FALSE;
			} else if($categoryExisting === $category) {
				$categories[$category] = TRUE;
			}

		}

		return $categories;

	}

	public static function getIncomeDescriptions(\Collection $cFinancialYear): array {

		$cAccount = Account::model()
			->select(['class', 'description', 'financialYear'])
			->whereFinancialYear('IN', $cFinancialYear->getIds())
			->or(
				fn() => $this->whereClass('LIKE', AccountSetting::CHARGE_ACCOUNT_CLASS.'%'),
				fn() => $this->whereClass('LIKE', AccountSetting::PRODUCT_ACCOUNT_CLASS.'%')
			)
			->getCollection();

		$descriptions = [];

		foreach($cAccount as $eAccount) {
			$descriptions[$eAccount['financialYear']['id']][$eAccount['class']] = $eAccount['description'];
		}

		return $descriptions;

	}

	private static function readUsedClasses(\structure\Structure $eStructure): array {

		$eConfiguration = $eStructure->conf(\selling\Configuration::class);

		$eConfigurationAccounting = $eStructure->conf(Configuration::class);

		return self::clean(array_merge(
			[
				$eConfiguration['walletCustomerAccountNumber'],
				$eConfiguration['walletGiftVoucherAccountNumber'],
			],
			self::flatten($eConfigurationAccounting['profileAccountNumber']),
			Account::model()
				->whereVatClass('!=', NULL)
				->group('vatClass')
				->getColumn('vatClass'),
			\journal\Operation::model()
				->whereAccountNumber('!=', NULL)
				->group('accountNumber')
				->getColumn('accountNumber'),
			\journal\Operation::model()
				->whereVatAccountNumber('!=', NULL)
				->group('vatAccountNumber')
				->getColumn('vatAccountNumber'),
			\journal\PatternLine::model()
				->group('accountNumber')
				->getColumn('accountNumber'),
			\journal\Pattern::model()
				->wherePrivateAccountNumber('!=', NULL)
				->group('privateAccountNumber')
				->getColumn('privateAccountNumber'),
			\bank\BankAccount::model()
				->whereAccountNumber('!=', NULL)
				->group('accountNumber')
				->getColumn('accountNumber'),
			\cash\Register::model()
				->whereAccountNumber('!=', NULL)
				->group('accountNumber')
				->getColumn('accountNumber'),
			\cash\Register::model()
				->whereBankAccountNumber('!=', NULL)
				->group('bankAccountNumber')
				->getColumn('bankAccountNumber'),
			\cash\Register::model()
				->whereFeeAccountNumber('!=', NULL)
				->group('feeAccountNumber')
				->getColumn('feeAccountNumber'),
			\cash\Cash::model()
				->whereAccountNumber('!=', NULL)
				->group('accountNumber')
				->getColumn('accountNumber'),
			\asset\Asset::model()
				->whereAccountNumber('!=', NULL)
				->group('accountNumber')
				->getColumn('accountNumber'),
			\invoicing\Line::model()
				->whereAccountNumber('!=', NULL)
				->group('accountNumber')
				->getColumn('accountNumber'),
			\product\Product::model()
				->whereStructure($eStructure)
				->whereProAccountNumber('!=', NULL)
				->group('proAccountNumber')
				->getColumn('proAccountNumber'),
			\product\Product::model()
				->whereStructure($eStructure)
				->wherePrivateAccountNumber('!=', NULL)
				->group('privateAccountNumber')
				->getColumn('privateAccountNumber'),
			\selling\Item::model()
				->whereStructure($eStructure)
				->whereAccountNumber('!=', NULL)
				->group('accountNumber')
				->getColumn('accountNumber'),
			\payment\Wallet::model()
				->whereStructure($eStructure)
				->whereAccountNumber('!=', NULL)
				->group('accountNumber')
				->getColumn('accountNumber'),
			// Une fiche client cite sa contrepartie d'autoconsommation par son numéro, et l'import l'écrit sous
			// ce numéro : retiré du plan, il laisserait la fiche sur un compte que l'import ne peut plus écrire
			\selling\Customer::model()
				->whereStructure($eStructure)
				->whereAccountingAccountNumber('!=', NULL)
				->group('accountingAccountNumber')
				->getColumn('accountingAccountNumber'),
		));

	}

	private static function readUsedLabels(): array {

		return self::clean(array_merge(
			\financialYear\Inventory::model()
				->group('accountLabel')
				->getColumn('accountLabel'),
			\financialYear\Inventory::model()
				->whereVariationAccountLabel('!=', NULL)
				->group('variationAccountLabel')
				->getColumn('variationAccountLabel'),
			\financialYear\Reconciliation::model()
				->group('accountLabel')
				->getColumn('accountLabel'),
			\financialYear\ResultAllocation::model()
				->group('accountLabel')
				->getColumn('accountLabel'),
			// Hors de `LoanSetting::isActive()` : un emprunt saisi avant que le drapeau ne se coupe nomme toujours son compte
			\loan\Loan::model()
				->whereAccountLabel('!=', NULL)
				->group('accountLabel')
				->getColumn('accountLabel'),
		));

	}

	private static function flatten(array $values): array {

		$flat = [];

		array_walk_recursive($values, function($value) use(&$flat) {
			$flat[] = $value;
		});

		return $flat;

	}

	private static function clean(array $values): array {

		return array_values(array_unique(array_filter($values, fn($value) => $value !== NULL and $value !== '')));

	}

	/**
	 * Le compte du plan qui correspond à un numéro, ou le plus proche de ses parents.
	 */
	public static function findByAccountNumber(\Collection $cAccount, string $accountNumber): Account {

		$length = mb_strlen($accountNumber);
		for($i = 0; $i < $length ; $i++) {

			$currentAccount = mb_substr($accountNumber, 0, $length - $i);
			$eAccountFound = $cAccount[$currentAccount] ?? new Account();
			if($eAccountFound->notEmpty()) {
				return $eAccountFound;
			}

		}

		return new Account();

	}

	/**
	 * Compte sur lequel loger un écart de règlement : écart de rapprochement bancaire, trop-perçu
	 * d'une vente. $type est le sens de la ligne à écrire, $eFinancialYear l'exercice de sa date.
	 * Au livre des recettes, l'écart est une recette ou une dépense de l'année quel que soit son
	 * montant : le livre n'a pas de compte d'attente à solder à la clôture.
	 */
	public static function getGapAccountNumber(float $amount, string $type, \financialYear\FinancialYear $eFinancialYear): string {

		if(
			$eFinancialYear->isCashReceipts() === FALSE and
			$amount > \structure\Structure::getConnected()->conf(Configuration::class)['reconciliationDifferenceAmountMax']
		) {
			return (string)AccountSetting::WAITING_ACCOUNT_SUBCLASS;
		}

		return (string)match($type) {
			\journal\Operation::DEBIT => AccountSetting::CHARGES_OTHER_CLASS,
			\journal\Operation::CREDIT => AccountSetting::PRODUCT_OTHER_CLASS,
		};

	}

	public static function askAll(\structure\Structure $eStructure = new \structure\Structure(), \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): \Collection {

		if($eStructure->empty()) {
			$eStructure = \structure\Structure::getConnected();
		} else {
			\structure\StructureLib::connectDatabase($eStructure);
		}

		if($eFinancialYear->empty()) {
			$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();
		}

		if($eFinancialYear->empty()) {
			return \company\GenericAccountLib::askAll(\company\CompanySetting::DEFAULT_PLAN);
		}

		return self::deferred($eStructure, $eFinancialYear);

	}

	public static function askByClass(string $class, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear(), \structure\Structure $eStructure = new \structure\Structure()): Account|\company\GenericAccount {

		if($eStructure->empty()) {
			$eStructure = \structure\Structure::getConnected();
		} else {
			\structure\StructureLib::connectDatabase($eStructure);
		}

		// Une structure dont tous les exercices sont clos garde son plan, celui de son dernier exercice : le plan
		// générique ne porte pas ses sous-comptes, et ses documents ne trouveraient plus le libellé de leurs comptes.
		if($eFinancialYear->empty() and $eStructure->conf(\structure\Feature::class)['hasFinancialYears']) {

			$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

			if($eFinancialYear->empty()) {
				$eFinancialYear = \financialYear\FinancialYearLib::getLastFinancialYear();
			}

		}

		if($eFinancialYear->empty()) {
			$cAccount = \company\GenericAccountLib::deferred(\company\CompanySetting::DEFAULT_PLAN);
		} else {
			$cAccount = self::deferred($eStructure, $eFinancialYear);
		}

		return $cAccount[$class] ?? new Account();

	}

	/**
	 * Le compte du plan générique de l'exercice, celui que `getOrCreateFromGeneric()` recopie dans le plan de l'exercice.
	 * Un compte que le produit écrit et que le plan générique n'a pas est un défaut du plan, pas un choix de la structure.
	 */
	public static function getGenericByClass(string $class, \financialYear\FinancialYear $eFinancialYear): \company\GenericAccount {

		$eFinancialYear->expects(['plan']);

		$eGenericAccount = \company\GenericAccountLib::deferred($eFinancialYear['plan'])[$class] ?? new \company\GenericAccount();

		if($eGenericAccount->empty()) {
			throw new \NotExpectedAction('Account '.$class.' is missing from the generic plan '.$eFinancialYear['plan']);
		}

		return $eGenericAccount;

	}

	/**
	 * Le compte de l'exercice, créé depuis le plan générique quand le plan de l'exercice ne l'a pas : un plan
	 * d'exercice ne repart du générique qu'à son premier exercice (`duplicateForFinancialYear()`), et une écriture
	 * que le produit pose elle-même ne peut pas attendre que l'utilisateur ajoute le compte. Elle s'appelle dans la
	 * transaction de cette écriture, qui emporte le compte avec elle.
	 */
	public static function getOrCreateFromGeneric(string $class, \financialYear\FinancialYear $eFinancialYear): Account {

		$eFinancialYear->expects(['plan']);

		$eAccount = self::askByClass($class, $eFinancialYear);

		if($eAccount->notEmpty()) {
			return $eAccount;
		}

		self::createFromGeneric($eFinancialYear, self::getGenericByClass($class, $eFinancialYear), \user\ConnectionLib::getOnline());

		return self::askByClass($class, $eFinancialYear);

	}

	/**
	 * Le libellé de chaque compte, par numéro.
	 *
	 * Celui du plan de la structure quand elle a créé le compte, celui du plan agricole sinon : un
	 * compte que le référentiel des achats propose n'existe pas encore chez elle, et un numéro sans
	 * libellé ne se vérifie pas.
	 */
	public static function getLabels(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		$labels = [];

		// Le plan de l'exercice et non l'agricole en dur : les libellés diffèrent d'un plan à l'autre —
		// 76 des 153 comptes de classe 6 communs à l'agricole et au général —, et cette carte est celle
		// que l'écran d'achats écrit sous chaque compte proposé. Elle ne mentait pas encore, le plan de
		// comptes de chaque structure recouvrant le sien ; elle aurait menti au premier compte lu depuis
		// le repli du plan partagé.
		foreach(\company\GenericAccountLib::askAll($eFinancialYear['plan']) as $class => $eGenericAccount) {
			$labels[$class] = (string)$eGenericAccount['description'];
		}

		foreach(self::deferred($eStructure, $eFinancialYear) as $class => $eAccount) {
			$labels[$class] = (string)$eAccount['description'];
		}

		return $labels;

	}

	/**
	 * L'intitulé qui décrit un compte, cherché du plus précis au plus général sur la carte que
	 * rend getLabels().
	 *
	 * Le plan ne nomme pas chaque compte auxiliaire : 60221100 n'y figure pas, 6022 si. La remontée
	 * est celle de findByAccountNumber(), qui travaille elle sur une collection de comptes.
	 */
	public static function findLabel(array $labels, string $accountNumber): ?string {

		for($length = mb_strlen($accountNumber); $length > 0; $length--) {

			$label = $labels[mb_substr($accountNumber, 0, $length)] ?? '';

			if($label !== '') {
				return $label;
			}

		}

		return NULL;

	}

	public static function askByClasses(array $classes): \Collection {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = \financialYear\FinancialYearLib::getLastFinancialYear();

		if($eFinancialYear->empty()) {
			$cAccount = \company\GenericAccountLib::deferred(\company\CompanySetting::DEFAULT_PLAN);
		} else {
			$cAccount = self::deferred($eStructure, $eFinancialYear);
		}

		return $cAccount->find(fn($e) => in_array($e['class'], $classes));

	}

	public static function askByJournalCode(\financialYear\FinancialYear $eFinancialYear, \journal\JournalCode $eJournalCode): \Collection {

		$eStructure = \structure\Structure::getConnected();
		$cAccount = self::deferred($eStructure, $eFinancialYear);

		return $cAccount->find(fn($e) => $e['journalCode']->is($eJournalCode));

	}

	public static function askLikeClass(string $class): \Collection {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = \financialYear\FinancialYearLib::getLastFinancialYear();

		if($eFinancialYear->empty()) {
			$cAccount = \company\GenericAccountLib::deferred(\company\CompanySetting::DEFAULT_PLAN);
		} else {
			$cAccount = self::deferred($eStructure, $eFinancialYear);
		}

		return $cAccount->find(fn($e) => str_starts_with($e['class'], $class));

	}

	public static function countByThirdParty(): \Collection {

		return Account::model()
			->select(['count' => new \Sql('COUNT(*)', 'int'), 'thirdParty'])
			->group(['thirdParty'])
			->getCollection();

	}

	/** Les comptes courants d'associé ouverts au plan de l'exercice, actifs (`isAssociateClass()`). */
	public static function getAssociates(\financialYear\FinancialYear $eFinancialYear): \Collection {

		if($eFinancialYear->empty()) {
			return new \Collection();
		}

		return self::deferred(\structure\Structure::getConnected(), $eFinancialYear)
			->find(fn($e) =>
				$e['status'] === Account::ACTIVE and
				self::isAssociateClass($e['class'], $eFinancialYear)
			);

	}

	/**
	 * Un compte courant d'associé ouvert à quelqu'un : un compte de la classe 455 (PCG art. 1214-45), hors
	 * le 455 et le 4551 seuls, comptes collectifs, un 4558, intérêts courus (PCG art. 1131-3 II), un 4559,
	 * opérations de sens contraire (PCG art. 1131-4 II), et au plan agricole un 4552, comptes bloqués
	 * d'associés (règlement ANC 2020-04, art. 131-1). `applyAssociate()` pose la même règle en SQL.
	 */
	public static function isAssociateClass(string $class, \financialYear\FinancialYear $eFinancialYear): bool {

		$eFinancialYear->expects(['plan']);

		return (
			str_starts_with($class, AccountSetting::ASSOCIATE_ACCOUNT_CLASS) and
			// Le 455 écrit sur 8 chiffres reste le compte collectif
			rtrim($class, '0') !== AccountSetting::ASSOCIATE_ACCOUNT_CLASS and
			$class !== AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS and
			str_starts_with($class, AccountSetting::ASSOCIATE_ACCOUNT_INTEREST_CLASS) === FALSE and
			str_starts_with($class, AccountSetting::ASSOCIATE_ACCOUNT_OPPOSITE_CLASS) === FALSE and
			($eFinancialYear->isAgriculturalPlan() === FALSE or str_starts_with($class, AccountSetting::ASSOCIATE_ACCOUNT_BLOCKED_CLASS) === FALSE)
		);

	}

	/**
	 * Le compte courant que ce tiers a dans l'exercice (`applyAssociate()`), le premier dans l'ordre des
	 * numéros écrits s'il en a plusieurs.
	 */
	public static function getAssociate(\thirdParty\ThirdParty $eThirdParty, \financialYear\FinancialYear $eFinancialYear): Account {

		if($eFinancialYear->empty()) {
			return new Account();
		}

		$eFinancialYear->expects(['plan']);

		$mAccount = Account::model()
			->select(Account::getSelection())
			->whereFinancialYear($eFinancialYear)
			->whereThirdParty($eThirdParty)
			->whereStatus(Account::ACTIVE);

		return self::applyAssociate($mAccount, $eFinancialYear)
			->sort(['class' => SORT_ASC])
			->get();

	}

	/**
	 * Le compte d'un associé, parmi ceux qui sont ouverts à un tiers, en SQL : la règle de `isAssociateClass()`.
	 * Sans exercice, le 4552 se juge au plan de l'exercice qui porte chaque compte.
	 *
	 * Un compte neuf est toujours créé sous le 4551 (`getNextAssociateClass()`) : la règle ne sert qu'à retrouver
	 * celui que la structure a déjà ouvert à l'associé sous un autre numéro.
	 */
	private static function applyAssociate(AccountModel $mAccount, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): AccountModel {

		$isAgriculturalPlan = ($eFinancialYear->notEmpty() and $eFinancialYear->isAgriculturalPlan());

		return $mAccount->or(
			fn() => $this->whereClass('LIKE', AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS.'_%'),
			fn() => $this
				->whereClass('LIKE', AccountSetting::ASSOCIATE_ACCOUNT_CLASS.'_%')
				// Le 455 écrit sur 8 chiffres reste le compte collectif
				->where(new \Sql('TRIM(TRAILING "0" FROM class)'), '!=', AccountSetting::ASSOCIATE_ACCOUNT_CLASS)
				->whereClass('NOT LIKE', AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS.'%')
				->whereClass('NOT LIKE', AccountSetting::ASSOCIATE_ACCOUNT_INTEREST_CLASS.'%')
				->whereClass('NOT LIKE', AccountSetting::ASSOCIATE_ACCOUNT_OPPOSITE_CLASS.'%')
				->whereClass('NOT LIKE', AccountSetting::ASSOCIATE_ACCOUNT_BLOCKED_CLASS.'%', if: $isAgriculturalPlan)
				->or(
					fn() => $this->whereClass('NOT LIKE', AccountSetting::ASSOCIATE_ACCOUNT_BLOCKED_CLASS.'%'),
					fn() => $this->whereFinancialYear('IN', new \financialYear\FinancialYearModel()
						->select('id')
						->wherePlan('!=', \financialYear\FinancialYear::AGRICULTURAL)
						->getSql()),
					if: $eFinancialYear->empty()
				)
		);

	}

	/**
	 * Le nombre de comptes courants d'associé ouverts à ce tiers, tous exercices confondus (`applyAssociate()`).
	 * Un compte vit par exercice (`UNIQUE financialYear, class`) : la même classe sur deux exercices est un
	 * seul compte.
	 */
	public static function countAssociateClasses(\thirdParty\ThirdParty $eThirdParty): int {

		$mAccount = Account::model()
			->select(['classes' => new \Sql('COUNT(DISTINCT class)', 'int')])
			->whereThirdParty($eThirdParty)
			->whereStatus(Account::ACTIVE);

		return self::applyAssociate($mAccount)->get()['classes'];

	}

	/**
	 * Les tiers à qui un compte courant d'associé est ouvert (`applyAssociate()`), tous exercices et tous
	 * statuts confondus : un associé dont le compte est désactivé peut encore figurer sur une pièce.
	 */
	public static function getAssociateThirdParties(): \Collection {

		$mAccount = self::applyAssociate(new AccountModel()
			->select('thirdParty')
			->whereThirdParty('!=', NULL));

		return \thirdParty\ThirdParty::model()
			->select(['id', 'name'])
			->whereId('IN', $mAccount->getSql())
			->getCollection(index: 'id');

	}

	/**
	 * Les sous-comptes de cotisations sociales personnelles ouverts à quelqu'un (`account.thirdParty`), par
	 * tiers, tous exercices confondus : une classe vit par exercice (`UNIQUE financialYear, class`), donc la
	 * même classe sur deux exercices est un seul compte. Le 646 seul est le compte collectif. Seuls les tiers
	 * de `$thirdParties` se lisent, tous si la liste est `NULL`.
	 *
	 * @return array<int, string[]> les classes distinctes, par id de tiers
	 */
	public static function getSocialChargeClassesByThirdParty(?array $thirdParties = NULL): array {

		$cAccount = Account::model()
			->select(['class', 'thirdParty'])
			->whereThirdParty('!=', NULL)
			->whereThirdParty('IN', $thirdParties, if: $thirdParties !== NULL)
			->whereClass('LIKE', AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS.'_%')
			->whereStatus(Account::ACTIVE)
			->getCollection();

		$classes = [];

		foreach($cAccount as $eAccount) {
			$classes[$eAccount['thirdParty']['id']][$eAccount['class']] = $eAccount['class'];
		}

		return array_map(array_values(...), $classes);

	}

	/**
	 * Les associés, parmi `$thirdParties` : les tiers à qui un compte courant d'associé est ouvert, tous
	 * exercices confondus (`applyAssociate()`).
	 *
	 * @return int[]
	 */
	public static function filterAssociateThirdParties(array $thirdParties): array {

		if($thirdParties === []) {
			return [];
		}

		$mAccount = Account::model()
			->select(['thirdParty'])
			->whereThirdParty('IN', $thirdParties)
			->whereStatus(Account::ACTIVE);

		$cAccount = self::applyAssociate($mAccount)->getCollection();

		$associates = [];

		foreach($cAccount as $eAccount) {
			$associates[$eAccount['thirdParty']['id']] = $eAccount['thirdParty']['id'];
		}

		return array_values($associates);

	}

	public static function getOrCreateAssociate(\thirdParty\ThirdParty $eThirdParty, \financialYear\FinancialYear $eFinancialYear): Account {

		$eAccount = self::getAssociate($eThirdParty, $eFinancialYear);

		if($eAccount->notEmpty()) {
			return $eAccount;
		}

		$eAccount = new Account();

		$fw = new \FailWatch();

		$eAccount->build(['financialYear', 'class', 'thirdParty', 'description'], [
			'financialYear' => $eFinancialYear['id'],
			'class' => self::getNextAssociateClass(),
			'thirdParty' => $eThirdParty['id'],
			'description' => new AccountUi()->getAssociateDescription($eThirdParty),
		]);

		$fw->validate();

		self::create($eAccount);

		return $eAccount;

	}

	/**
	 * La démonstration publique ne garde pas le libellé d'un compte que la structure a nommé : un compte
	 * personnalisé, ou un compte courant d'associé (`applyAssociate()`), qui porte souvent le nom de l'associé
	 * même quand le plan l'a fourni. Écriture de masse en tableau : chaque libellé se réécrit d'après son
	 * identifiant.
	 */
	public static function anonymizeDemo(): void {

		$values = ['description' => new \Sql('CONCAT("Compte personnalisé ", id)')];

		new AccountModel()
			->whereCustom(TRUE)
			->update($values);

		self::applyAssociate(new AccountModel())->update($values);

	}

	/**
	 * Le numéro que `getOrCreateAssociate()` donne au compte courant d'un associé qui n'en a pas encore.
	 */
	public static function getNextAssociateClass(): string {

		$accountLabels = array_map(
			fn(string $class) => AccountLabelLib::pad($class),
			Account::model()
				->select('class')
				->whereClass('LIKE', AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS.'%')
				->getColumn('class')
		);

		for($number = 1; ; $number++) {

			$class = AccountSetting::ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS.$number;

			if(
				in_array(AccountLabelLib::pad($class), $accountLabels, TRUE) === FALSE and
				\thirdParty\ThirdPartyLib::isAccountNumberTaken($class) === FALSE
			) {
				return $class;
			}

		}

	}

	private static function applySearch(\Search $search, string $query = ''): AccountModel {

		if($search->has('financialYear') === FALSE or $search->get('financialYear')->empty()) {
			$search->set('financialYear', \financialYear\FinancialYearLib::getLastOpen());
		}

		// `strictOrPrefix` retrouve un compte par son numéro entier hors de sa classe : la bascule porte
		// donc sur la nature de la saisie, une recherche par libellé n'ayant pas de numéro à élargir. Au
		// livre des recettes, le numéro se cherche aussi par préfixe : le bloc suivant borne la liste aux
		// comptes du livre, un numéro entier n'y fait pas entrer un compte qu'il refuse.
		$isNumeric = ($query !== '' and $query === (string)(int)($query));
		$forReceiptAccounting = ($search->has('forReceiptAccounting') and $search->get('forReceiptAccounting') === TRUE);

		$searchLabel = ($isNumeric === FALSE or $forReceiptAccounting);

		// Les comptes qu'une catégorie d'achat trouve par le mot cherché, en plus de ceux qu'il trouve par leur nom
		$natureAccounts = $search->get('natureAccounts') ?: [];

		if(($search->get('strictOrPrefix') === FALSE or $searchLabel) and $query !== '') {

			$query = first(explode(' ', $query));

			// Recherche par numéro de compte
			if($query === (string)(int)($query)) {

				Account::model()->whereClass('LIKE', $query.'%');

			// Recherche textuelle
			} else {

				$keywords = [];

				$words = array_filter(preg_split('/\s+/', trim(preg_replace('/[+\-><\(\)~*\"@%]+/', ' ', $query))));

				foreach($words as $word) {
					$keywords[] = '*'.$word.'*';
				}

				$match = ($keywords === []) ? NULL : 'MATCH(description) AGAINST ('.Account::model()->format(implode(' ', $keywords)).' IN BOOLEAN MODE) > 0';

				$byName = fn() => $this
					->or(
						fn() => $this->whereClass('LIKE', '%'.$query.'%'),
						fn() => $this->whereDescription('LIKE', '%'.$query.'%')
					)
					->where($match, if: $match !== NULL);

				if($natureAccounts === []) {
					Account::model()->or($byName);
				} else {
					Account::model()->or(
						$byName,
						fn() => $this->whereClass('IN', $natureAccounts)
					);
				}

			}
		}

		if($forReceiptAccounting) {
			if($search->has('classPrefixes') and $search->get('classPrefixes')) {
				Account::model()->or(...array_map(
					fn(string $classPrefix) => fn() => $this->whereClass('LIKE', $classPrefix.'%'),
					array_values($search->get('classPrefixes'))
				));
			}
			Account::model()->whereClass('LIKE', $search->get('classPrefix').'%', if: $search->get('classPrefix'));

			// Les comptes que le livre reçoit (`CashReceiptsBookLib::getClasses()`), lus hors de la closure, que
			// or() lie au model. Sans exercice ouvert, la forme n'est pas connue et la liste garde les comptes
			// de société.
			$eFinancialYearSearch = $search->get('financialYear');

			$classes = \journal\CashReceiptsBookLib::getClasses(
				$search->get('vatOnDebits') === TRUE,
				$search->get('fromBank') === TRUE,
				($eFinancialYearSearch->notEmpty() and $eFinancialYearSearch->isIndividual())
			);

			Account::model()->or(
				...array_map(fn(string $prefix) => fn() => $this->whereClass('LIKE', $prefix.'%'), $classes['prefixes']),
				...[fn() => $this->whereClass('IN', $classes['accounts'])]
			);

			foreach($classes['refused'] as $prefix) {
				Account::model()->whereClass('NOT LIKE', $prefix.'%');
			}

		} else if($search->get('strictOrPrefix') === FALSE or empty($query)) {

			Account::model()->whereClass('LIKE', $search->get('classPrefix').'%', if: $search->get('classPrefix'));

			if($search->has('classPrefixes') and $search->get('classPrefixes')) {
				Account::model()->or(...array_map(
					fn(string $classPrefix) => fn() => $this->whereClass('LIKE', $classPrefix.'%'),
					array_values($search->get('classPrefixes'))
				));
			}

		} else if($search->get('strictOrPrefix') === TRUE) {

			if($isNumeric === FALSE) {

				Account::model()->whereClass('LIKE', $search->get('classPrefix').'%', if: $search->get('classPrefix'));

			} else if(strlen($query) >= 3) {

				Account::model()
					->or(
						fn() => $this
							->whereClass('LIKE', $search->get('classPrefix').'%', if: $search->get('classPrefix'))
							->whereClass('LIKE', '%'.$query.'%'),
						fn() => $this->whereClass($query)
					)
				;

			} else {

				Account::model()
					->whereClass('LIKE', $search->get('classPrefix').'%', if: $search->get('classPrefix'))
					->whereClass('LIKE', '%'.$query.'%')
				;
			}

		}

		// Les comptes courants d'associé seuls, à la règle de `isAssociateClass()`, au plan de l'exercice cherché
		if($search->get('associate') === TRUE) {
			self::applyAssociate(Account::model(), $search->get('financialYear'));
		}

		if($search->get('breakdownSale') === TRUE) {
			Account::model()->or(
				fn() => $this->whereClass('NOT LIKE', AccountSetting::PRODUCT_FINISHED_ACCOUNT_CLASS.'%'),
				...array_map(
					fn(string $class) => fn() => $this->whereClass('LIKE', $class.'%'),
					AccountSetting::PRODUCT_FINISHED_BREAKDOWN_CLASSES
				)
			);
		}

		return Account::model()
			->whereClass('NOT LIKE', $search->get('classPrefixExclude').'%', if: $search->get('classPrefixExclude'))
			->whereClass('NOT IN', fn() => $search->get('classExclude'), if: $search->get('classExclude'))
			->whereClass('IN', fn() => $search->get('class'), if: $search->has('class') and is_array($search->get('class')))
			->whereStatus('=', $search->get('status'), if: $search->get('status'))
			->whereDescription('LIKE', '%'.$search->get('description').'%', if: $search->get('description'))
			->whereCustom(TRUE, if: $search->get('customFilter') === TRUE)
			->whereIncomeCategory('!=', NULL, if: $search->get('ancillaryFilter') === TRUE)
			->whereVisible(TRUE, if: $search->get('visible') === TRUE)
			->where('vatClass IS NOT NULL', if: $search->get('vatFilter') === TRUE)
			->whereFinancialYear('=', fn() => $search->get('financialYear')['id'], if: ($search->has('financialYear') and $search->get('financialYear')->notEmpty()))
		;

	}

	public static function getForList(?\Search $search = new \Search(), string $query = ''): \Collection {

		return self::applySearch($search, $query)
			->select(Account::getSelection() + [
				'nOperation' => \journal\Operation::model()
					->select('id')
					->delegateCollection('accountNumber', callback: fn(\Collection $cOperation) => $cOperation->count()),
				'journalCode' => fn($e) => \journal\JournalCodeLib::ask($e['journalCode'], \structure\Structure::getConnected()),
				'thirdParty' => ['id', 'name'],
				'vatAccount?' => fn($e) => Account::delegate($e, 'vatClass'),
			])
			->sort(['class' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Compte de TVA de chaque compte du plan qui en désigne un, pour résoudre une classe par
	 * getVatClassForClass() sans requête par compte.
	 *
	 * @return array<string, string> Classe du compte => classe du compte de TVA
	 */
	public static function getVatClasses(): array {

		$cAccount = Account::model()
			->select(['class', 'vatClass'])
			->whereVatClass('!=', NULL)
			->getCollection();

		$vatClasses = [];

		foreach($cAccount as $eAccount) {
			$vatClasses[$eAccount['class']] = $eAccount['vatClass'];
		}

		return $vatClasses;

	}

	/**
	 * Compte de TVA applicable à une classe, en remontant sa hiérarchie.
	 *
	 * Le plan comptable ne porte pas toujours le compte de TVA sur ses comptes les plus fins : un
	 * import FEC crée un 70111 sans rien, quand le 7011 dont il relève désigne bien le 44571. Sans
	 * cette remontée, une écriture imputée sur un compte feuille passe pour ne pas pouvoir porter de
	 * TVA — et sa ligne de TVA ne trouve alors aucune contrepartie à laquelle se rattacher, ce qui
	 * la fait disparaître de la déclaration (\vat\VatLib::getForCheck()).
	 *
	 * La remontée est sûre parce que la hiérarchie des classes est cohérente : tous les 70x sont des
	 * ventes, tous les 60x des achats. Le compte de TVA d'une classe vaut donc pour ses subdivisions.
	 *
	 * @param array<string, string> $vatClasses cf. getVatClasses()
	 */
	public static function getVatClassForClass(string $class, array $vatClasses): ?string {

		for($length = mb_strlen($class); $length > 0; $length--) {

			$vatClass = $vatClasses[mb_substr($class, 0, $length)] ?? NULL;

			if($vatClass !== NULL) {
				return $vatClass;
			}

		}

		return NULL;

	}

	public static function getAll(?\Search $search = new \Search(), string $query = ''): \Collection {

		return self::applySearch($search, $query)
			->select(
				Account::getSelection() +
				($search->get('withVat') ? [
					'vatAccount?' => fn($e) => Account::delegate($e, 'vatClass'),
					] : []) +
				($search->get('withJournal') ? ['journalCode' => fn($e) => \journal\JournalCodeLib::ask($e['journalCode'], \structure\Structure::getConnected())] : [])
			)
			->sort(['class' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');
	}

	/**
	 * Sépare de la liste les comptes que seule une catégorie d'achat a trouvés, ni leur numéro ni leur nom ne
	 * portant le mot cherché, et rend avec eux la catégorie de chacun. L'ordre de chaque liste est gardé.
	 *
	 * @param array<string, string> $natures par compte, sa nature (`NatureLib::getAccountsByWord()`)
	 * @return array{0: \Collection, 1: \Collection, 2: array<string, string>} les comptes trouvés par leur nom, ceux trouvés par une catégorie, et la catégorie de ceux-ci
	 */
	public static function extractByNature(\Collection $cAccount, string $query, array $natures): array {

		if($natures === []) {
			return [$cAccount, new \Collection(), []];
		}

		$word = toFqn($query, ' ');
		$isByNature = fn(Account $eAccount) => (
			array_key_exists($eAccount['class'], $natures) and
			str_contains(toFqn($eAccount['class'].' '.$eAccount['description'], ' '), $word) === FALSE
		);

		$cAccountNature = $cAccount->find($isByNature);
		$cAccountName = $cAccount->find(fn(Account $eAccount) => $isByNature($eAccount) === FALSE);

		$naturesKept = [];

		foreach($cAccountNature as $eAccount) {
			$naturesKept[$eAccount['class']] = $natures[$eAccount['class']];
		}

		return [$cAccountName, $cAccountNature, $naturesKept];

	}

	/**
	 * @param \Collection $cAccount Tous les comptes (potentiellement filtrés par la recherche)
	 * @param int|null $thirdParty Filtre par tiers
	 * @param array $accountsAlreadyUsed Accounts déjà utilisés dans le formulaire de création
	 * @return \Collection Tous les comptes retriés
	 */
	public static function orderAccounts(\Collection $cAccount, ?int $thirdParty, ?int $register, array $accountsAlreadyUsed): \Collection {

		$cOperationByUsage = \journal\OperationLib::getOrderedByUsage();

		$cAccountByThirdParty = new \Collection();
		$cAccountForRegister = new \Collection();
		$cAccountOthers = new \Collection();

		// Comptes liés au tiers en priorité :
		// - triés par nombre d'usages décroissants
		// - en mettant classes 4 (comptes de tiers : TVA) et classe 5 (comptes financiers) et classes déjà utilisées
		// Ensuite, comptes utilisés dans l'ordre décroissant d'usage (groupés par classe principale)
		$cAccountClassMatch = new \Collection();
		$cAccountClassThird = new \Collection();
		$cAccountClassUsed = new \Collection();
		$cAccountClassAfter = new \Collection();

		if($thirdParty !== NULL) {

			$eThirdParty = \thirdParty\ThirdPartyLib::getById($thirdParty);

			$cAccountWithThirdParty = Account::model()
				->select(Account::getSelection() + [
					'vatAccount?' => fn($e) => Account::delegate($e, 'vatClass'),
					])
				->whereThirdParty($eThirdParty)
				->getCollection(index: 'id');

			$cOperationThirdParty = \journal\OperationLib::getByThirdPartyAndOrderedByUsage($eThirdParty);

			foreach($cOperationThirdParty as $eOperation) {

				if($cAccount->find(fn($e) => $e['class'] === $eOperation['accountNumber'])->empty()) {
					continue;
				}

				$eAccount = $cAccount->find(fn($e) => $e['class'] === $eOperation['accountNumber'], limit: 1);
				$eAccount['isThirdParty'] = TRUE;
				$eAccount['used'] = FALSE;

				if(in_array($eAccount['class'], $accountsAlreadyUsed) === TRUE) {

					$cAccountClassAfter->append($eAccount);

				} else {

					switch((int)mb_substr($eAccount['class'], 0, 1)) {

						case AccountSetting::THIRD_PARTY_GENERAL_CLASS:
							$cAccountClassThird->append($eAccount);
							break;

						case AccountSetting::FINANCIAL_GENERAL_CLASS:
							$cAccountClassAfter->append($eAccount);
							break;

						default:
							$cAccountByThirdParty->append($eAccount);
					}

				}

			}

			foreach($cAccountWithThirdParty as $eAccount) {

				if(
					$cAccountByThirdParty->find(fn($e) => $e['class'] === $eAccount['class'])->count() > 0 or
					$cOperationThirdParty->offsetExists($eAccount['class']) // évite les doublons
				) {
					continue;
				}

				$eAccount['isThirdParty'] = TRUE;
				$eAccount['used'] = FALSE;
				$cAccountByThirdParty->append($eAccount);
			}
		}

		$cAccountByThirdParty->mergeCollection($cAccountClassThird);
		$cAccountByThirdParty->mergeCollection($cAccountClassAfter);

		if($register) {
			$cCash = \cash\Cash::model()
				->select(['accountNumber', 'count' => new \Sql('COUNT(*)', 'int')])
				->whereRegister($register)
				->whereAccountNumber('!=', NULL)
				->group('accountNumber')
				->sort(['count' => SORT_DESC])
				->getCollection(index: 'accountNumber');
			foreach($cCash as $eCash) {
				$eAccountCash = $cAccount->find(fn($e) => $e['class'] === $eCash['accountNumber'], limit: 1, default: new Account());
				if($eAccountCash->empty()) {
					continue;
				}
				$eAccountCash['isThirdParty'] = FALSE;
				$eAccountCash['used'] = FALSE;
				$eAccountCash['register'] = TRUE;
				$cAccountForRegister->append($eAccountCash);
			}
		}

		$cAccountClassUsedGrouped = [];

		foreach([AccountSetting::CAPITAL_GENERAL_CLASS, AccountSetting::ASSET_GENERAL_CLASS, AccountSetting::STOCK_GENERAL_CLASS, AccountSetting::THIRD_PARTY_GENERAL_CLASS, AccountSetting::FINANCIAL_GENERAL_CLASS, AccountSetting::CHARGE_ACCOUNT_CLASS, AccountSetting::PRODUCT_ACCOUNT_CLASS] as $class) {
			$cAccountClassUsedGrouped[$class] = new \Collection();
		}

		if($thirdParty !== NULL) {

			foreach($cOperationByUsage as $eOperation) {

				if(
					$cAccount->find(fn($e) => $e['class'] === $eOperation['accountNumber'])->empty() or
					$cAccountByThirdParty->find(fn($e) => $e['class'] === $eOperation['accountNumber'])->notEmpty()
				) {
					continue;
				}

				$eAccount = $cAccount->find(fn($e) => $e['class'] === $eOperation['accountNumber'], limit: 1, default: new Account());
				$eAccount['isThirdParty'] = FALSE;
				$eAccount['used'] = TRUE;
				$class = (int)mb_substr($eAccount['class'], 0, 1);
				$cAccountClassUsedGrouped[$class]->append($eAccount);

			}

		}

		foreach($cAccountClassUsedGrouped as $cAccountClassUsedUngrouped) {
			$cAccountClassUsed->mergeCollection($cAccountClassUsedUngrouped);
		}

		// On empile tous les autres comptes
		foreach($cAccount as $eAccount) {

			if(
				$cAccountByThirdParty->find(fn($e) => $e['class'] === $eAccount['class'], limit: 1, default: new Account())->notEmpty() or
				$cAccountClassUsed->find(fn($e) => $e['class'] === $eAccount['class'], limit: 1, default: new Account())->notEmpty()
			) {
				continue;
			}

			$eAccount['isThirdParty'] = FALSE;
			$eAccount['used'] = FALSE;

			if(POST('query') and \thirdParty\ThirdPartyLib::scoreNameMatch($eAccount['description'], POST('query')) > 100) {
				$cAccountClassMatch->append($eAccount);
			} else {
				$cAccountOthers->append($eAccount);
			}

		}

		return $cAccountByThirdParty->mergeCollection($cAccountForRegister)->mergeCollection($cAccountClassMatch)->mergeCollection($cAccountClassUsed)->mergeCollection($cAccountOthers);

	}

	public static function create(Account $e): void {

		$e['custom'] = TRUE;

		Account::model()->beginTransaction();

		parent::create($e);

		// Créer également ce compte dans les exercices ultérieurs, et dans les antérieurs encore ouverts :
		// leurs écritures peuvent encore le demander, à l'import d'une facture de leur période
		$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		$eFinancialYearForAccount = $cFinancialYear->find(fn($eFY) => $eFY->is($e['financialYear']), limit: 1);

		$financialYearIdsWithClass = Account::model()
			->whereClass($e['class'])
			->getColumn('financialYear')
			->getIds();

		foreach($cFinancialYear as $eFinancialYear) {

			if(in_array($eFinancialYear['id'], $financialYearIdsWithClass)) {
				continue;
			}

			$isFollowing = ($eFinancialYear['startDate'] > $eFinancialYearForAccount['endDate']);
			$isPreviousOpen = ($eFinancialYear['endDate'] < $eFinancialYearForAccount['startDate'] and $eFinancialYear->isClosed() === FALSE);

			if($isFollowing or $isPreviousOpen) {

				$eAccountCopy = clone($e);
				unset($eAccountCopy['id']);
				$eAccountCopy['financialYear'] = $eFinancialYear;
				parent::create($eAccountCopy);

				self::emptyCache(\structure\Structure::getConnected(), $eFinancialYear);

			}

		}

		Account::model()->commit();

		self::emptyCache(\structure\Structure::getConnected(), $e['financialYear']);

	}

	public static function delete(Account $e): void {

		$e->expects(['id']);

		Account::model()->delete($e);

		$eStructure = \structure\Structure::getConnected();
		self::emptyCache($eStructure, $e['financialYear']);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ACCOUNT_DELETE, $e);

	}

	public static function update(Account $e, array $properties): void {

		self::fillOperationClosed(new \Collection([$e]));

		$properties = self::getPropertiesUpdate()($e);

		$eStructure = \structure\Structure::getConnected();

		Account::model()->beginTransaction();

		$eAccountOld = Account::model()
			->select(['incomeCategory', 'sharedIncomeCategory', 'sharedPartPercent'])
			->whereId($e['id'])
			->get();

		$incomeCategoryChanged = (
			in_array('incomeCategory', $properties) and
			$eAccountOld['incomeCategory'] !== $e['incomeCategory']
		);

		$sharedChanged = (
			in_array('sharedIncomeCategory', $properties) and (
				$eAccountOld['sharedIncomeCategory'] !== $e['sharedIncomeCategory'] or
				$eAccountOld['sharedPartPercent'] !== $e['sharedPartPercent']
			)
		);

		parent::update($e, $properties);

		$cFinancialYearPropagated = $incomeCategoryChanged ? self::propagateIncomeCategory($e) : new \Collection();
		$cFinancialYearShared = $sharedChanged ? self::propagateShared($e) : new \Collection();

		Account::model()->commit();

		self::emptyCache($eStructure, $e['financialYear']);

		foreach([$cFinancialYearPropagated, $cFinancialYearShared] as $cFinancialYear) {
			foreach($cFinancialYear as $eFinancialYear) {
				self::emptyCache($eStructure, $eFinancialYear);
			}
		}

	}

	private static function propagateIncomeCategory(Account $e): \Collection {

		$cFinancialYearOpen = \financialYear\FinancialYearLib::getOpenFinancialYears()->find(fn($eFinancialYear) => $eFinancialYear->is($e['financialYear']) === FALSE);

		if($cFinancialYearOpen->empty()) {
			return $cFinancialYearOpen;
		}

		$values = ['incomeCategory' => $e['incomeCategory']];

		// Un compte rangé en entier ne garde pas de part, qui le compterait une seconde fois. Une catégorie
		// retirée ne rend pas la part qu'elle avait effacée, et laisse celle qu'un autre exercice porte
		if($e['incomeCategory'] !== NULL) {
			$values['sharedIncomeCategory'] = NULL;
			$values['sharedPartPercent'] = NULL;
		}

		// Écriture de masse en tableau : un élément passé à update() ajouterait AND id = <id>
		Account::model()
			->whereClass($e['class'])
			->whereFinancialYear('IN', $cFinancialYearOpen->getIds())
			->update($values);

		return $cFinancialYearOpen;

	}

	/**
	 * Une part posée sur un exercice gagne les exercices ouverts qui le suivent, que la recopie à l'ouverture
	 * n'atteint plus quand ils existent déjà (arbitrage du 28/10/2026) ; un exercice antérieur garde la sienne,
	 * l'usage d'un moyen changeant d'une année à l'autre. Un compte rangé en entier sur un de ces exercices
	 * n'en reçoit pas : il y compterait deux fois.
	 */
	private static function propagateShared(Account $e): \Collection {

		$cFinancialYearFollowing = \financialYear\FinancialYearLib::getOpenFinancialYears()->find(fn($eFinancialYear) => $eFinancialYear['startDate'] > $e['financialYear']['startDate']);

		if($cFinancialYearFollowing->empty()) {
			return $cFinancialYearFollowing;
		}

		// Écriture de masse en tableau : un élément passé à update() ajouterait AND id = <id>. Sans l'étape
		// declared, comme la catégorie que recopie propagateIncomeCategory() : le local ou le matériel de
		// l'exercice suivant porte les mêmes charges, même avant qu'un compte n'y soit rangé dans la catégorie
		Account::model()
			->whereClass($e['class'])
			->whereFinancialYear('IN', $cFinancialYearFollowing->getIds())
			->whereIncomeCategory(NULL)
			->update([
				'sharedIncomeCategory' => $e['sharedIncomeCategory'],
				'sharedPartPercent' => $e['sharedPartPercent'],
			]);

		return $cFinancialYearFollowing;

	}

	public static function duplicateForFinancialYear(\financialYear\FinancialYear $eFinancialYear): void {

		$eFinancialYearReference = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($eFinancialYearReference->empty()) {
			$cFinancialYear = \financialYear\FinancialYearLib::getAll()->find(fn($e) => $e->is($eFinancialYear) === FALSE);

			if($cFinancialYear->count() > 0) {
				$eFinancialYearReference = $cFinancialYear->first();
			}
		}

		// On repart du générique si on n'a jamais eu d'exercice avant ou si le précédent exercice a un plan différent de celui demandé
		if($eFinancialYearReference->empty() or $eFinancialYearReference['plan'] !== $eFinancialYear['plan']) {

			$cAccount = \company\GenericAccount::model()
				->select(\company\GenericAccount::getSelection())
				->wherePlan(\company\PlanLib::getLastByType($eFinancialYear['plan']))
				->sort(['class' => SORT_ASC, 'id' => SORT_ASC])
				->getCollection(index: 'class');

			// Les comptes que la structure a créés survivent au changement de plan, comme dans replacePlan() : une
			// fiche client, un produit ou un compte bancaire les citent par leur numéro, qui ne dépend pas du plan.
			// Un numéro que le générique porte aussi reste celui de la structure, avec son libellé
			if($eFinancialYearReference->notEmpty()) {

				$cAccountCustom = Account::model()
					->select(Account::getSelection())
					->whereFinancialYear($eFinancialYearReference)
					->whereCustom(TRUE)
					->getCollection();

				foreach($cAccountCustom as $eAccountCustom) {
					$cAccount[$eAccountCustom['class']] = $eAccountCustom;
				}

			}

			// Le générique ne porte pas les comptes des cahiers, que la structure a créés : sans eux, un cahier
			// gardé par la réinitialisation de la comptabilité ou un changement de plan citerait des numéros
			// absents du plan. Les clés d'un tableau PHP rendent un numéro en entier, d'où la conversion de la
			// classe enregistrée
			foreach(\cash\RegisterLib::getAccountsRecreated($cAccount) as $class => $description) {

				$cAccount[$class] = new Account([
					'class' => (string)$class,
					'description' => $description,
					'visible' => TRUE,
					'custom' => TRUE,
				]);

			}

			// Ni ceux des banques, qui citent elles aussi leur numéro : le 5121 du plan général manque à l'agricole
			foreach(\bank\BankAccountLib::getAccountsRecreated($cAccount) as $class => $description) {

				$cAccount[$class] = new Account([
					'class' => (string)$class,
					'description' => $description,
					'visible' => TRUE,
					'custom' => TRUE,
				]);

			}

		} else {

			// Sinon on repart des comptes du dernier exercice
			$cAccount = Account::model()
				->select(Account::getSelection())
				->whereFinancialYear($eFinancialYearReference)
				->getCollection();

		}

		foreach($cAccount as $eAccount) {
			self::copyToFinancialYear($eAccount, $eFinancialYear);
		}

	}

	private static function copyToFinancialYear(\Element $eAccount, \financialYear\FinancialYear $eFinancialYear): void {

		unset($eAccount['id']);
		$eAccount['financialYear'] = $eFinancialYear;

		self::prepareExceptionalClosed($eAccount, $eFinancialYear);

		Account::model()->insert($eAccount);

	}

	/**
	 * Les comptes que la structure a créés survivent au changement de plan : les tiers et les
	 * comptes bancaires les citent par leur numéro, qui ne dépend pas du plan.
	 */
	public static function replacePlan(\financialYear\FinancialYear $eFinancialYear): void {

		$eFinancialYear->expects(['plan']);

		Account::model()->beginTransaction();

			// Un par un, delete() journaliserait des centaines de suppressions que le journal porte
			// déjà en une ligne, celle du changement de plan de l'exercice
			Account::model()
				->whereFinancialYear($eFinancialYear)
				->whereCustom(FALSE)
				->delete();

			$cAccount = Account::model()
				->select(['class'])
				->whereFinancialYear($eFinancialYear)
				->getCollection(index: 'class');

			$cGenericAccount = \company\GenericAccount::model()
				->select(\company\GenericAccount::getSelection())
				->wherePlan(\company\PlanLib::getLastByType($eFinancialYear['plan']))
				->sort(['class' => SORT_ASC, 'id' => SORT_ASC])
				->getCollection();

			foreach($cGenericAccount as $eGenericAccount) {

				if($cAccount->offsetExists($eGenericAccount['class'])) {
					continue;
				}

				unset($eGenericAccount['id']);
				$eGenericAccount['financialYear'] = $eFinancialYear;

				self::prepareExceptionalClosed($eGenericAccount, $eFinancialYear);

				Account::model()->insert($eGenericAccount);

			}

			// Une banque peut citer un compte de l'ancien plan, effacé avec lui faute d'être un compte de la structure :
			// le 5121 du plan général manque à l'agricole
			$cAccount = Account::model()
				->select(['class', 'description'])
				->whereFinancialYear($eFinancialYear)
				->getCollection(index: 'class');

			foreach(\bank\BankAccountLib::getAccountsRecreated($cAccount) as $class => $description) {

				$eAccount = new Account([
					'class' => (string)$class,
					'description' => $description,
					'visible' => TRUE,
					'custom' => TRUE,
					'financialYear' => $eFinancialYear,
				]);

				self::prepareExceptionalClosed($eAccount, $eFinancialYear);

				Account::model()->insert($eAccount);

			}

		Account::model()->commit();

		self::emptyCache(\structure\Structure::getConnected(), $eFinancialYear);

	}

	/**
	 * Un compte du plan générique posé après coup dans le plan d'un exercice qui ne l'a pas : le plan
	 * d'une structure ne repart du générique qu'à son premier exercice, et ne suit pas ses ajouts.
	 */
	public static function createFromGeneric(\financialYear\FinancialYear $eFinancialYear, \company\GenericAccount $eGenericAccount, \user\User $eUser): void {

		$eAccount = new Account([
			'class' => $eGenericAccount['class'],
			'description' => $eGenericAccount['description'],
			'visible' => $eGenericAccount['visible'],
			'custom' => FALSE,
			'vatClass' => $eGenericAccount['vatClass'],
			'vatRate' => $eGenericAccount['vatRate'],
			'financialYear' => $eFinancialYear,
			'createdBy' => $eUser,
		]);

		self::prepareExceptionalClosed($eAccount, $eFinancialYear);

		Account::model()->insert($eAccount);

		self::emptyCache(\structure\Structure::getConnected(), $eFinancialYear);

	}

	/**
	 * Ce qui sépare un compte livré par le plan de sa ligne du plan générique, quand celle-ci a été
	 * corrigée : numéro, libellé et statut. Le numéro et le statut d'un compte employé ne bougent pas, une
	 * écriture désignant son compte par son numéro (journalOperation.accountNumber), et un numéro déjà au
	 * plan de l'exercice ne se reprend pas, le plan n'en portant qu'un par exercice (UNIQUE financialYear, class).
	 */
	public static function getPropertiesFromGeneric(Account $e, \company\GenericAccount $eGenericAccount): array {

		$e->expects(['financialYear', 'class', 'description', 'status']);

		$properties = [];

		if($e['description'] !== $eGenericAccount['description']) {
			$properties[] = 'description';
		}

		if(self::isUsed($e['class']) === FALSE) {

			if(
				$e['class'] !== $eGenericAccount['class'] and
				Account::model()
					->whereFinancialYear($e['financialYear'])
					->whereClass($eGenericAccount['class'])
					->exists() === FALSE
			) {
				$properties[] = 'class';
			}

			if($e['status'] !== $eGenericAccount['status']) {
				$properties[] = 'status';
			}

		}

		return $properties;

	}

	public static function synchronizeWithGeneric(Account $e, \company\GenericAccount $eGenericAccount): array {

		$properties = self::getPropertiesFromGeneric($e, $eGenericAccount);

		if($properties === []) {
			return $properties;
		}

		foreach($properties as $property) {
			$e[$property] = $eGenericAccount[$property];
		}

		Account::model()
			->select($properties)
			->update($e);

		self::emptyCache(\structure\Structure::getConnected(), $e['financialYear']);

		return $properties;

	}

	/**
	 * Un compte que le plan agricole porte encore mais que le règlement ANC 2022-06 retire, les
	 * exceptionnels 671 et 675 comme le 79 des transferts de charges, naît inactif dans un exercice
	 * ouvert depuis son entrée en vigueur, d'où qu'il vienne : plan générique, exercice précédent ou
	 * ajout après coup. Le plan générique les garde actifs, il sert aussi aux premiers exercices
	 * d'avant 2025, que le règlement laisse libres.
	 */
	public static function prepareExceptionalClosed(\Element $eAccount, \financialYear\FinancialYear $eFinancialYear): void {

		$eFinancialYear->expects(['plan', 'startDate']);

		if(
			$eFinancialYear->isAgriculturalPlan() and
			$eFinancialYear->hasExceptionalClassesClosed() and
			in_array($eAccount['class'], [...AccountSetting::EXCEPTIONAL_CLASSES_CLOSED, ...AccountSetting::CHARGE_TRANSFER_CLASSES_CLOSED], TRUE)
		) {
			$eAccount['status'] = Account::INACTIVE;
		}

	}

	public static function countProducts(string $type): \Collection {

		$eStructure = \structure\Structure::getConnected();

		return \product\Product::model()
			->select([$type.'AccountNumber', 'count' => new \Sql('COUNT(*)', 'int')])
			->whereStructure($eStructure)
			->whereStatus('!=', \product\Product::INACTIVE)
			->where(new \Sql($type.'AccountNumber IS NOT NULL'))
			->group([$type.'AccountNumber'])
			->getCollection(index: $type.'AccountNumber');

	}

	public static function getByThirdParty(\thirdParty\ThirdParty $eThirdParty): \Collection {

		return Account::model()
			->select(Account::getSelection())
			->whereThirdParty($eThirdParty)
			->getCollection();

	}

	/**
	 * Règle de TVA d'une écriture, déduite de son compte.
	 *
	 * Sans `vatRule`, une écriture n'existe pas pour la déclaration : \vat\VatLib::getTurnoverOperations()
	 * et getForCheck() filtrent tous deux sur cette colonne. Un chemin d'écriture qui ne la pose pas
	 * fait donc disparaître de la CA3 / CA12 le chiffre d'affaires qu'il vient d'enregistrer.
	 *
	 * Partagée par les trois portes d'entrée d'une écriture — import FEC de cabinet, import du module
	 * de vente et saisie manuelle : la règle doit être la même quel que soit le chemin emprunté.
	 */
	public static function getVatRule(\structure\Structure $eStructure, Account|\company\GenericAccount $eAccount, \financialYear\FinancialYear $eFinancialYear, string $date): ?string {

		if(\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $date) === FALSE) {
			return \journal\Operation::VAT_0;
		}

		return self::getVatRuleByClass($eAccount, $eFinancialYear);

	}

	/**
	 * La règle de getVatRule() pour toute une liste de comptes : l'assujettissement relit l'historique de
	 * configuration à chaque appel, et se lit donc une fois pour la liste plutôt qu'une fois par compte.
	 */
	public static function applyVatRule(\structure\Structure $eStructure, \Collection $cAccount, \financialYear\FinancialYear $eFinancialYear, string $date): void {

		$hasVat = \structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $date);

		foreach($cAccount as $eAccount) {
			$eAccount['vatRule'] = ($hasVat === FALSE) ? \journal\Operation::VAT_0 : self::getVatRuleByClass($eAccount, $eFinancialYear);
		}

	}

	public static function getVatRuleByClass(Account|\company\GenericAccount $eAccount, \financialYear\FinancialYear $eFinancialYear): ?string {

		if($eAccount->empty()) {
			return NULL;
		}

		if(AccountLabelLib::isFromClass($eAccount['class'], AccountSetting::VAT_SELL_CLASS_ACCOUNT)) {
			return \journal\Operation::VAT_STD_COLLECTED;
		}

		if(
			AccountLabelLib::isFromClass($eAccount['class'], AccountSetting::CAPITAL_GENERAL_CLASS) or
			AccountLabelLib::isFromClass($eAccount['class'], AccountSetting::FINANCIAL_GENERAL_CLASS) or
			AccountLabelLib::isFromClass($eAccount['class'], AccountSetting::STOCK_GENERAL_CLASS)
		) {
			return NULL;
		}

		return \account\AccountUi::getVatRuleByAccount($eAccount, $eFinancialYear);

	}

}
?>
