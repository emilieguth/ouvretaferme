<?php
namespace bank;

class BankAccountLib extends BankAccountCrud {

	public static function getPropertiesCreate(?string $origin = NULL): \Closure {
		return fn(BankAccount $e) => BankAccountLib::acceptAccountNumber() ? ['description', 'accountNumber'] : ['description'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {
		return function(BankAccount $e) use($origin): array {

			$properties = (BankAccountLib::acceptAccountNumber() and $e->acceptUpdateAccountNumber()) ? ['description', 'accountNumber'] : ['description'];

			// L'API ne l'expose pas : une propriété de cette liste y devient obligatoire pour chaque client
			if($origin !== 'api' and $e->acceptUpdateIban()) {
				$properties[] = 'iban';
			}

			return $properties;

		};
	}

	/**
	 * La banque demande-t-elle son numéro de compte ? Pas au livre des recettes, qui écrit toute
	 * banque sur le compte du plan.
	 */
	public static function acceptAccountNumber(): bool {
		return \financialYear\FinancialYearLib::getFinancialYearForDateOrLast(\Clock::date())->isCashReceipts() === FALSE;
	}

	/**
	 * Une banque à qui la structure n'a pas choisi de numéro reçoit le sien : sa subdivision de 5121 « Comptes en
	 * euros » (PCG, art. 1215-51 et 1121-1), créée au plan s'il ne l'a pas. Au livre des recettes aussi, où le numéro
	 * ne s'affiche ni ne se choisit : le jour où la structure passe en comptabilité, chaque banque a déjà le sien, et
	 * aucune ne partage le 512 d'une autre.
	 * Une connexion bancaire ouvre sa banque avant que la banque ne la nomme : son compte attend son nom, au
	 * passage à ACTIVE (`update()`), et une connexion abandonnée n'en laisse aucun au plan.
	 */
	public static function create(BankAccount $e): void {

		// Le formulaire ne construit pas l'état : une banque créée à la main est active, comme le défaut du schéma
		$e['status'] ??= BankAccount::ACTIVE;

		if(($e['accountNumber'] ?? NULL) === NULL and $e['status'] !== BankAccount::INITIALIZING) {
			$e['accountNumber'] = self::createNumber($e);
		}

		parent::create($e);

	}

	/**
	 * La subdivision de la banque, ou sans exercice ouvert où la créer, au livre des recettes, le 512 du plan : le
	 * numéro ne s'y choisit pas, et une banque sans numéro n'y recevrait aucune écriture.
	 */
	private static function createNumber(BankAccount $e): ?string {

		$accountNumber = self::createAccount($e);

		if($accountNumber !== NULL or BankAccountLib::acceptAccountNumber()) {
			return $accountNumber;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getLastFinancialYear();

		if($eFinancialYear->empty()) {
			return NULL;
		}

		$eAccount = \account\AccountLib::askByClass(\account\AccountSetting::BANK_ACCOUNT_CLASS, $eFinancialYear);

		return $eAccount->empty() ? NULL : $eAccount['class'];

	}

	/**
	 * Le compte de la banque : celui que les à-nouveaux portent sans banque quand il est seul (`getOpeningClass()`),
	 * sinon la prochaine subdivision libre de 5121. Un compte déjà au plan du dernier exercice ouvert se reprend tel
	 * quel, y compris une subdivision laissée par une banque supprimée, que personne ne porte plus ; sinon il est créé
	 * et nommé d'après la banque. NULL sans exercice ouvert : la banque reste alors sans numéro, ce que la précomptabilité
	 * signale.
	 */
	private static function createAccount(BankAccount $e): ?string {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		if($eFinancialYear->empty()) {
			return NULL;
		}

		$class = self::getOpeningClass($eFinancialYear) ?? self::getNextAccountClass();

		self::createAccountClass($e, $class, $eFinancialYear);

		return $class;

	}

	/**
	 * Le compte `$class` au plan de l'exercice, créé et nommé d'après la banque s'il n'y est pas : AccountLib::create()
	 * le pose aussi dans les exercices ouverts qui précèdent et dans ceux qui suivent.
	 */
	public static function createAccountClass(BankAccount $e, string $class, \financialYear\FinancialYear $eFinancialYear): void {

		if(\account\AccountLib::askByClass($class, $eFinancialYear)->notEmpty()) {
			return;
		}

		$eAccountParent = \account\AccountLib::askByClass(\account\AccountSetting::BANK_ACCOUNT_CLASS, $eFinancialYear);

		$eAccount = new \account\Account();

		$fw = new \FailWatch();

		$eAccount->build(['financialYear', 'class', 'description'], [
			'financialYear' => $eFinancialYear['id'],
			'class' => $class,
			'description' => BankAccountUi::getAccountDescription($e, $eAccountParent->empty() ? NULL : $eAccountParent['description']),
		]);

		$fw->validate();

		\account\AccountLib::create($eAccount);

	}

	/**
	 * Le numéro `$accountNumber` est-il celui d'une autre banque, ou le début du sien, ou l'inverse ? Deux banques
	 * sur le même numéro, ou l'une sur une subdivision de l'autre (PCG, art. 1131-1), se compensent dans le même
	 * compte du grand livre (art. 1215-51). 512 et 5121, que portent des banques d'avant la numérotation, n'écartent
	 * que le même numéro, jamais leurs subdivisions : une structure doit pouvoir sortir une banque du 512 partagé.
	 */
	public static function isAccountNumberTaken(string $accountNumber, BankAccount $eBankAccountExcept = new BankAccount()): bool {

		$normalize = fn(string $class) => rtrim(\account\AccountLabelLib::pad($class), '0');

		$accountNumber = $normalize($accountNumber);

		$bankAccountNumbers = BankAccount::model()
			->select('accountNumber')
			->whereAccountNumber('!=', NULL)
			->whereId('!=', fn() => $eBankAccountExcept['id'], if: $eBankAccountExcept->notEmpty())
			->getColumn('accountNumber');

		foreach($bankAccountNumbers as $bankAccountNumber) {

			$bankAccountNumber = $normalize($bankAccountNumber);

			if($bankAccountNumber === $accountNumber) {
				return TRUE;
			}

			if(in_array($bankAccountNumber, [\account\AccountSetting::BANK_ACCOUNT_CLASS, \account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL], TRUE)) {
				continue;
			}

			if(str_starts_with($accountNumber, $bankAccountNumber) or str_starts_with($bankAccountNumber, $accountNumber)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Les comptes de banque que les à-nouveaux de l'exercice portent et qu'aucune banque ne prend, avec leur à-nouveau.
	 * Une comptabilité reprise d'un cabinet ouvre l'exercice sur le compte que le cabinet tenait (51210000 pour une
	 * reprise ISTEA) : la banque qui le reprend garde la continuité de son solde au grand livre.
	 * Le 512 lui-même n'en est pas un : il regroupe les banques, et ses à-nouveaux sont aussi ceux des écritures
	 * qu'une structure y a laissées en donnant leur subdivision à ses banques. Un à-nouveau nul ne désigne rien.
	 *
	 * @return array<string, float> l'à-nouveau de chaque compte, indexé par sa classe (5121 pour 51210000)
	 */
	public static function getOpeningCandidates(\financialYear\FinancialYear $eFinancialYear): array {

		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel',
				'balance' => new \Sql('SUM(IF(type = "debit", amount, -amount))', 'float'),
			])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->whereAccountLabel('LIKE', \account\AccountSetting::BANK_ACCOUNT_CLASS.'%')
			->group('accountLabel')
			->getCollection();

		$candidates = [];

		foreach($cOperation as $eOperation) {

			$class = self::getClass($eOperation['accountLabel']);

			// La règle d'un numéro saisi (isAccountNumberTaken()) : 5121 ne se reprend pas quand une banque est en 51211
			if(
				$class !== \account\AccountSetting::BANK_ACCOUNT_CLASS and
				self::isAccountNumberTaken($class) === FALSE
			) {
				$candidates[$class] = round(($candidates[$class] ?? 0.0) + $eOperation['balance'], 2);
			}

		}

		return array_filter($candidates, fn(float $balance) => abs($balance) >= 0.005);

	}

	/**
	 * Le compte des à-nouveaux qui reprend une banque neuve, quand il est le seul à n'avoir aucune banque. Plusieurs
	 * candidats ne se départagent pas à la création : une connexion n'a encore ni solde ni opération à comparer à
	 * leurs à-nouveaux. La banque prend alors une subdivision neuve, et la reprise signale l'à-nouveau resté sans
	 * banque (`RepriseLib::getBankIncoherences()`).
	 */
	public static function getOpeningClass(\financialYear\FinancialYear $eFinancialYear): ?string {

		$candidates = self::getOpeningCandidates($eFinancialYear);

		return (count($candidates) === 1) ? (string)array_key_first($candidates) : NULL;

	}

	/**
	 * L'à-nouveau que la banque reprend sur son compte dans le dernier exercice ouvert, NULL s'il n'y en a pas : sur
	 * le 512 qui regroupe les banques, aucun à-nouveau n'est le sien.
	 */
	public static function getOpeningBalance(BankAccount $e): ?float {

		$e->expects(['accountNumber']);

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		if(
			$eFinancialYear->empty() or
			$e['accountNumber'] === NULL or
			self::getClass($e['accountNumber']) === \account\AccountSetting::BANK_ACCOUNT_CLASS
		) {
			return NULL;
		}

		$balance = round((float)\journal\Operation::model()
			->select(['balance' => new \Sql('SUM(IF(type = "debit", amount, -amount))', 'float')])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->whereAccountLabel(\account\AccountLabelLib::pad($e['accountNumber']))
			->get()['balance'], 2);

		return (abs($balance) >= 0.005) ? $balance : NULL;

	}

	/** La classe d'un compte de banque, quelle que soit son écriture : 5121 pour 51210000 ou 5121, 512 pour 51200000. */
	public static function getClass(string $accountNumber): string {
		return str_pad(rtrim($accountNumber, '0'), mb_strlen(\account\AccountSetting::BANK_ACCOUNT_CLASS), '0');
	}

	/**
	 * La première subdivision libre de 5121 : 51211 à 51218, puis 512101 à 512108, 512111 et la suite sur un
	 * chiffre de plus. Un numéro qui finit par 9 désigne les opérations de sens contraire à son compte (PCG,
	 * art. 1131-4), un numéro qui finit par 0 se confond avec un compte de regroupement : la suite saute les
	 * deux. Elle saute aussi un numéro qu'un compte d'un exercice porte déjà, et un numéro dont celui d'une
	 * autre banque est le début, ou l'inverse : 512111 serait une subdivision de 51211 (art. 1131-1), et une
	 * lecture au niveau de 51211 compenserait les deux banques (art. 1215-51). 512 et 5121, que portent des
	 * banques d'avant la numérotation, n'écartent rien.
	 */
	public static function getNextAccountClass(): string {

		$prefix = \account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL;

		$accountLabels = array_map(
			fn(string $class) => \account\AccountLabelLib::pad($class),
			\account\Account::model()
				->select('class')
				->whereClass('LIKE', $prefix.'%')
				->getColumn('class')
		);

		$maxDigits = \account\AccountLabelLib::ACCOUNT_LABEL_SIZE - mb_strlen($prefix);

		for($digits = 1; $digits <= $maxDigits; $digits++) {

			for($number = 1; $number < 10 ** $digits; $number++) {

				if(in_array($number % 10, [0, 9], TRUE)) {
					continue;
				}

				$class = $prefix.str_pad((string)$number, $digits, '0', STR_PAD_LEFT);

				if(in_array(\account\AccountLabelLib::pad($class), $accountLabels, TRUE)) {
					continue;
				}

				if(self::isAccountNumberTaken($class)) {
					continue;
				}

				return $class;

			}

		}

		throw new \NotExpectedAction('No free subdivision of '.$prefix);

	}

	/**
	 * Les numéros des banques que le plan `$cAccount` ne porte pas, par numéro, avec le libellé à leur donner.
	 *
	 * Un plan qui repart du générique, au premier exercice ou à un changement de plan, ne garde que les comptes
	 * créés par la structure : le 5121 du plan général, cité par une banque, manque au plan agricole, et chaque
	 * opération de cette banque cherche alors un compte absent (`OperationLib::createBankOperationFromCashflow()`).
	 * Le libellé est celui du parent de trois chiffres au plus dans `$cAccount`, suivi du nom de la banque. Un
	 * numéro que plusieurs banques portent prend le nom de la plus ancienne, pour que le résultat ne dépende pas
	 * de l'ordre de lecture.
	 */
	public static function getAccountsRecreated(\Collection $cAccount): array {

		$cBankAccount = BankAccount::model()
			->select(['description', 'accountNumber'])
			->whereAccountNumber('!=', NULL)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$accounts = [];

		foreach($cBankAccount as $eBankAccount) {

			$class = $eBankAccount['accountNumber'];

			if($cAccount->offsetExists($class) or array_key_exists($class, $accounts)) {
				continue;
			}

			$accounts[$class] = BankAccountUi::getAccountDescription($eBankAccount, self::getParentDescription($cAccount, $class));

		}

		return $accounts;

	}

	private static function getParentDescription(\Collection $cAccount, string $class): ?string {

		for($length = min(3, mb_strlen($class) - 1); $length > 0; $length--) {

			$prefix = mb_substr($class, 0, $length);

			if($cAccount->offsetExists($prefix)) {
				return $cAccount[$prefix]['description'];
			}

		}

		return NULL;

	}

	/**
	 * Le début du plus ancien exercice ouvert, où le formulaire de connexion fait partir l'import par
	 * défaut, ou NULL sans exercice ouvert.
	 */
	public static function getFirstOpenDate(): ?string {

		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();

		if($cFinancialYear->empty()) {
			return NULL;
		}

		return min($cFinancialYear->getColumn('startDate'));

	}

	public static function getAll(?string $index = NULL): \Collection {

		return BankAccount::model()
			->select(
				BankAccount::getSelection() + [
				'nCashflow' => Cashflow::model()
					->select('id')
					->delegateCollection('account', callback: fn(\Collection $cCashflow) => $cCashflow->count()),
			])
			->whereStatus(BankAccount::ACTIVE)
			->sort(['accountNumber' => SORT_ASC])
			->getCollection(NULL, NULL,  $index);
	}

	/**
	 * Les comptes du menu : les désactivés suivent les actifs, leurs opérations restant à travailler
	 * (R-42). Un compte INITIALIZING n'est qu'une connexion en cours, il n'a rien à montrer.
	 */
	public static function getList(): \Collection {

		return BankAccount::model()
			->select(BankAccount::getSelection())
			->whereStatus('IN', [BankAccount::ACTIVE, BankAccount::INACTIVE])
			->sort([
				new \Sql('FIELD(status, "'.BankAccount::ACTIVE.'", "'.BankAccount::INACTIVE.'") ASC'),
				'accountNumber' => SORT_ASC,
			])
			->getCollection(index: 'id');

	}

	public static function getWithoutAccountNumber(): \Collection {

		return BankAccount::model()
			->select(BankAccount::getSelection())
			->whereStatus(BankAccount::ACTIVE)
			->whereAccountNumber(NULL)
			->sort(['description' => SORT_ASC])
			->getCollection();

	}

	/**
	 * L'erreur que porte l'URL quand le relevé joint à la création d'un compte est refusé. L'URL ne porte
	 * que le nom d'une erreur, jamais ses arguments, et ne doit pas porter le nom d'un fichier : un refus
	 * dont le message nomme le fichier se dit donc par un message qui n'en a pas besoin.
	 */
	public static function getImportError(\FailWatch $fw): string {

		[$package, $failName, $arguments] = last($fw->get());

		return ($arguments === []) ? $package.'\\'.$failName : 'bank\\BankAccount::importRejected';

	}

	/**
	 * Les écritures que le numéro `$accountNumber` de la banque emporte quand il change : dans les exercices ouverts,
	 * celles qui portent ce numéro. Une banque seule sur son numéro emporte tout le compte, son à-nouveau et les
	 * saisies à la main comprises ; une banque qui le partage avec une autre, comme le 512 d'avant la numérotation,
	 * n'emporte que les lignes de banque nées de ses opérations. Un exercice clos garde l'ancien numéro.
	 */
	public static function getOperationsMoved(BankAccount $eBankAccount, string $accountNumber): \Collection {

		$cFinancialYear = \financialYear\FinancialYear::model()
			->select('id')
			->whereStatus(\financialYear\FinancialYear::OPEN)
			->getCollection();

		if($cFinancialYear->empty()) {
			return new \Collection();
		}

		$isShared = BankAccount::model()
			->whereAccountNumber($accountNumber)
			->whereId('!=', $eBankAccount['id'])
			->exists();

		return \journal\Operation::model()
			->select(['id', 'validatedAt', 'type', 'amount', 'financialYear' => \financialYear\FinancialYear::getSelection(), 'isOpening'])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereAccountNumber($accountNumber)
			->where(fn() => \journal\OperationCashflow::model()
				->whereOperation(new \Sql('m1.id'))
				->whereCashflow('IN', new CashflowModel()->select('id')->whereAccount($eBankAccount)->getSql('t'))
				->existsSql(), if: $isShared)
			->getCollection();

	}

	public static function hasCashflowLinked(BankAccount $eBankAccount): bool {

		return (
			CashflowLib::whereLinked(Cashflow::model())
				->whereAccount($eBankAccount)
				->exists() or
			Cashflow::model()
				->whereAccount($eBankAccount)
				->where(\proof\Cashflow::model()->whereCashflow(new \Sql('m1.id'))->existsSql())
				->exists()
		);

	}

	public static function getByQuery(string $query): \Collection {

		return BankAccount::model()
			->select(BankAccount::getSelection())
			->whereStatus(BankAccount::ACTIVE)
			->whereDescription('LIKE', '%'.$query.'%', if: $query !== '')
			->sort(['description' => SORT_ASC])
			->getCollection();

	}

	public static function getDefaultAccount(): BankAccount {

		$eBankAccount = new BankAccount();

		// Get default account
		BankAccount::model()
			->select(BankAccount::getSelection())
			->whereIsDefault(TRUE)
			->whereStatus(BankAccount::ACTIVE)
			->get($eBankAccount);

		if($eBankAccount->notEmpty()) {
			return $eBankAccount;
		}

		// Get the first found account if no default account found
		BankAccount::model()
			->select(BankAccount::getSelection())
			->whereStatus(BankAccount::ACTIVE)
			->get($eBankAccount);

		return $eBankAccount;

	}

	/**
	 * Le menu le lit sur chaque écran de gestion : la feature écarte d'abord les structures qui
	 * n'ont rien de connecté, sans requête. Sans service bancaire, un accès échu n'a aucun geste
	 * pour être renouvelé, donc rien n'est à signaler.
	 */
	public static function hasEnableBankingAccessToRenew(\structure\Structure $eStructure): bool {

		if(AggregatorLib::exists() === FALSE) {
			return FALSE;
		}

		if($eStructure->conf(\structure\Feature::class)['hasEnableBanking'] === FALSE) {
			return FALSE;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		return BankAccount::model()
			->whereStatus(BankAccount::ACTIVE)
			->whereEnableBankingAccountId('!=', NULL)
			->where('enableBankingAccessValidUntil IS NULL OR enableBankingAccessValidUntil < NOW()')
			->exists();

	}

	/**
	 * Offre gestion : max 2 connexions bancaires
	 */
	public static function acceptConnection(): bool {

		if(AggregatorLib::exists() === FALSE) {
			return FALSE;
		}

		return (BankAccount::model()
			->where(new \Sql('enableBankingAccessValidUntil > NOW()'))
			->whereStatus(BankAccount::ACTIVE)
			->count() < BankSetting::MAX_ENABLE_BANKING_ACCOUNTS);

	}

	public static function getConnectedAt(BankAccount $eBankAccount): ?string {
		return $eBankAccount['enableBankingConnectedAt'];
	}

	public static function isAccessValid(BankAccount $eBankAccount): bool {

		if($eBankAccount->empty() or $eBankAccount['enableBankingAccessValidUntil'] === NULL) {
			return FALSE;
		}

		return strtotime($eBankAccount['enableBankingAccessValidUntil']) > \Clock::timestamp();

	}

	/**
	 * Une banque qui coupe le consentement répond « Error interacting with ASPSP », qu'on ne
	 * journalise pas, et Enable Banking continue d'annoncer la session AUTHORIZED : ni l'erreur ni
	 * le statut ne sont exploitables, seul le silence l'est.
	 */
	public static function isConnectionMute(BankAccount $eBankAccount, Import $eImportLast, int $days = BankSetting::CONNECTION_MUTE_DAYS): bool {

		if($eBankAccount->empty() or $eBankAccount['enableBankingAccountId'] === NULL) {
			return FALSE;
		}

		// Trois choses prouvent qu'une connexion vit : un solde réécrit, un import abouti, la
		// connexion elle-même. C'est la plus récente qui compte, pas la première renseignée —
		// prendre le solde d'abord faisait passer une reconnexion du jour derrière un import
		// vieux d'un mois, et le compte était déclaré perdu au lendemain de sa remise en route.
		$dates = array_filter([
			$eBankAccount['enableBankingBalanceLastUpdate'],
			$eImportLast->empty() ? NULL : $eImportLast['processedAt'],
			self::getConnectedAt($eBankAccount),
		]);

		if($dates === []) {
			return FALSE;
		}

		$lastSeen = max($dates);

		return (strtotime($lastSeen) < \Clock::shift('- '.$days.' day'));

	}

	public static function revokeEnableBanking(BankAccount $eBankAccount, bool $keepBank = FALSE): void {

		$values = [
			'enableBankingSessionId' => NULL,
			'enableBankingAccountId' => NULL,
			'enableBankingIban' => NULL,
			'enableBankingAccessValidUntil' => NULL,
			'enableBankingConnectedAt' => NULL,
			'enableBankingBalance' => NULL,
			'enableBankingBalanceType' => NULL,
			'enableBankingBalanceLastUpdate' => NULL,
		];

		// Sur une reconnexion la banque est déjà connue : l'effacer obligerait à la resaisir, alors
		// que tout l'intérêt est de n'avoir qu'un geste à faire.
		if($keepBank === FALSE) {
			$values['aspspName'] = NULL;
			$values['aspspCountry'] = new \user\Country();
		}

		BankAccount::model()->beginTransaction();

			BankAccount::model()->update($eBankAccount, $values);

			if(
				BankAccount::model()
					->whereEnableBankingAccountId('!=', NULL)
					->whereStatus(BankAccount::ACTIVE)
					->exists() === FALSE
			) {
				\structure\FeatureLib::updateFeature(\structure\Structure::getConnected(), 'hasEnableBanking', FALSE);
			}

		BankAccount::model()->commit();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_ENABLE_BANKING_REVOKED, $eBankAccount);

	}

	public static function update(BankAccount $e, array $properties): void {

		// La connexion bancaire passe aussi par ici, de INITIALIZING à ACTIVE : seule la valeur
		// INACTIVE désactive (R-42, R-44)
		$deactivated = (in_array('status', $properties) and $e['status'] === BankAccount::INACTIVE);

		if($deactivated) {
			$e['isDefault'] = FALSE;
			$properties[] = 'isDefault';
		}

		BankAccount::model()->beginTransaction();

			// La case de R-21 atteste ce compte-là auprès des impôts et de la banque : un autre IBAN la
			// décoche, sauf quand le même geste la coche pour lui, le même IBAN réécrit par une reconnexion la
			// laisse cochée, et le BIC n'y entre pas (CL-57)
			if(
				in_array('iban', $properties) and
				in_array('paymentConfirmedAt', $properties) === FALSE
			) {

				$ibanBefore = BankAccount::model()
					->whereId($e['id'])
					->option('for-update')
					->getValue('iban');

				if($ibanBefore !== $e['iban']) {
					$e['paymentConfirmedAt'] = NULL;
					$e['paymentConfirmedBy'] = new \user\User();
					$properties[] = 'paymentConfirmedAt';
					$properties[] = 'paymentConfirmedBy';
				}

			}

			// La banque d'une connexion reçoit son compte quand la banque l'a nommée (create()), au livre des recettes aussi
			if(
				in_array('status', $properties) and
				$e['status'] === BankAccount::ACTIVE
			) {

				$eBankAccountBefore = BankAccount::model()
					->select(['status', 'accountNumber'])
					->whereId($e['id'])
					->option('for-update')
					->get();

				if(
					$eBankAccountBefore['status'] === BankAccount::INITIALIZING and
					$eBankAccountBefore['accountNumber'] === NULL
				) {

					$e['accountNumber'] = self::createNumber($e);

					if($e['accountNumber'] !== NULL) {
						$properties[] = 'accountNumber';
					}

				}

			}

			// Les écritures du numéro le suivent, sous le verrou de la banque : le contrôle de build() les a lues
			// avant la transaction (étape `linked`), et elles se relisent ici avec leur validation
			if(in_array('accountNumber', $properties) and $e['accountNumber'] !== NULL) {

				$accountNumberBefore = BankAccount::model()
					->whereId($e['id'])
					->option('for-update')
					->getValue('accountNumber');

				if($accountNumberBefore !== NULL and $accountNumberBefore !== $e['accountNumber']) {
					$moved = self::moveOperations($e, $accountNumberBefore);
					self::moveRegisters($e, $accountNumberBefore);

					\securing\LogLib::createByValues(\securing\LogSetting::EVENT_BANK_ACCOUNT_NUMBER, ['bankAccount' => $e, 'before' => $accountNumberBefore, 'after' => $e['accountNumber'], 'moved' => $moved]);
				}

			}

			parent::update($e, $properties);

			if($deactivated and $e['enableBankingAccountId'] !== NULL) {
				self::revokeEnableBanking($e);
			}

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_BANK_ACCOUNT_UPDATE, ['bankAccount' => $e, 'properties' => $properties]);

		BankAccount::model()->commit();

	}

	/**
	 * Les cahiers de caisse qui remettent leurs espèces sur le numéro de la banque le suivent, sans quoi la remise
	 * suivante écrirait sur un compte qu'aucune banque ne porte plus. Partagé avec une autre banque, il reste à elle.
	 */
	private static function moveRegisters(BankAccount $e, string $accountNumberBefore): void {

		$isShared = BankAccount::model()
			->whereAccountNumber($accountNumberBefore)
			->whereId('!=', $e['id'])
			->exists();

		if($isShared) {
			return;
		}

		$cRegister = \cash\Register::model()
			->select(\cash\Register::getSelection())
			->whereBankAccountNumber($accountNumberBefore)
			->getCollection();

		foreach($cRegister as $eRegister) {
			$eRegister['bankAccountNumber'] = $e['accountNumber'];
			\cash\RegisterLib::update($eRegister, ['bankAccountNumber']);
		}

	}

	/**
	 * Les écritures que l'ancien numéro emporte passent sur le nouveau, montant, sens et pièce inchangés. Une
	 * écriture validée ne se modifie plus : son exercice garderait sinon un compte que sa validation a figé.
	 */
	private static function moveOperations(BankAccount $e, string $accountNumberBefore): int {

		$cOperation = self::getOperationsMoved($e, $accountNumberBefore);

		if($cOperation->empty()) {
			return 0;
		}

		if($cOperation->find(fn(\journal\Operation $eOperation) => $eOperation['validatedAt'] !== NULL)->notEmpty()) {
			throw new \Exception('Bank account #'.$e['id'].' cannot move validated operations');
		}

		\journal\OperationLib::updateAccountNumber($cOperation, $e['accountNumber']);

		// Le bilan d'ouverture détaillé nomme le compte de chaque à-nouveau : déjà généré, il garderait l'ancien
		$cFinancialYear = $cOperation
			->find(fn(\journal\Operation $eOperation) => $eOperation['isOpening'])
			->getColumnCollection('financialYear');

		foreach($cFinancialYear as $eFinancialYear) {
			\financialYear\DocumentLib::regenerateAll(\structure\Structure::getConnected(), $eFinancialYear, [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED]);
		}

		return $cOperation->count();

	}

	/**
	 * Un prélèvement de TVA rejeté pour une raison de compte ou de mandat décoche la case de R-21, qui se redemande. Le
	 * rejet vise l'IBAN parti avec l'envoi : un compte qui en a changé depuis a déjà été décoché par le changement, et sa
	 * case cochée de nouveau atteste l'IBAN d'aujourd'hui, que le rejet ne vise pas.
	 */
	public static function unconfirmPayment(BankAccount $e, string $ibanSent): void {

		BankAccount::model()->beginTransaction();

			$eBankAccount = BankAccount::model()
				->select(['id', 'iban', 'paymentConfirmedAt'])
				->whereId($e['id'])
				->option('for-update')
				->get();

			if(
				$eBankAccount->notEmpty() and
				$eBankAccount['iban'] === $ibanSent and
				$eBankAccount['paymentConfirmedAt'] !== NULL
			) {

				$eBankAccount['paymentConfirmedAt'] = NULL;
				$eBankAccount['paymentConfirmedBy'] = new \user\User();

				self::update($eBankAccount, ['paymentConfirmedAt', 'paymentConfirmedBy']);

			}

		BankAccount::model()->commit();

	}

	/**
	 * L'IBAN qu'un import vient de lire, celui d'un relevé PDF ou d'un fichier OFX, va au compte qui n'en a pas : les
	 * relevés reçus par e-mail se reconnaissent à lui (`\proof\BankStatementLib::getBankAccount()`). Un IBAN déjà posé ne
	 * se remplace pas, saisi à la main ou repris d'un autre import : un import ne corrige pas ce que la structure a
	 * écrit. Le compte prend celui du premier fichier qu'on lui donne, même celui d'un autre compte de la banque ;
	 * les relevés PDF suivants se comparent alors à lui (R-14), et la fiche du compte le corrige. Relu sous verrou :
	 * deux imports du même compte peuvent conclure ensemble.
	 */
	public static function updateIbanRead(BankAccount $e, ?string $iban): void {

		$iban = ($iban === NULL) ? NULL : mb_strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $iban));

		if($iban === NULL or self::isIban($iban) === FALSE) {
			return;
		}

		BankAccount::model()->beginTransaction();

			$eBankAccount = BankAccount::model()
				->select(['id', 'iban'])
				->whereId($e['id'])
				->getForUpdate();

			// Un IBAN qu'un autre compte actif porte déjà ne dirait plus à quel compte va un relevé reçu par e-mail. Celui de
			// la connexion s'écrit tel que la banque le rend, espaces compris
			$cBankAccountOther = BankAccount::model()
				->select(['iban', 'enableBankingIban'])
				->whereId('!=', $e['id'])
				->whereStatus(BankAccount::ACTIVE)
				->getCollection();

			$isTaken = $cBankAccountOther->find(fn(BankAccount $eBankAccountOther) => in_array($iban, [
				$eBankAccountOther['iban'],
				($eBankAccountOther['enableBankingIban'] === NULL) ? NULL : mb_strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $eBankAccountOther['enableBankingIban'])),
			], TRUE))->notEmpty();

			if(
				$eBankAccount->notEmpty() and
				$eBankAccount['iban'] === NULL and
				$isTaken === FALSE
			) {

				$eBankAccount['iban'] = $iban;

				self::update($eBankAccount, ['iban']);

			}

		BankAccount::model()->commit();

	}

	/**
	 * Un IBAN dont la clé de contrôle (ISO 13616, modulo 97) tombe juste. Le calcul se fait chiffre à
	 * chiffre : le nombre formé dépasse de loin ce qu'un entier tient.
	 */
	public static function isIban(string $account): bool {

		if(preg_match('/^[A-Z]{2}[0-9]{2}[0-9A-Z]{10,30}$/', $account) !== 1) {
			return FALSE;
		}

		$remainder = 0;

		foreach(str_split(substr($account, 4).substr($account, 0, 4)) as $character) {

			$value = ctype_digit($character) ? $character : (string)(ord($character) - 55);

			foreach(str_split($value) as $digit) {
				$remainder = ($remainder * 10 + (int)$digit) % 97;
			}

		}

		return $remainder === 1;

	}

	public static function delete(BankAccount $e): void {

		BankAccount::model()->beginTransaction();

			parent::delete($e);

			$cCashflow = Cashflow::model()
				->select('id')
				->whereAccount($e)
				->getCollection();

			ReconciliationLib::deleteByCashflow($cCashflow);
			AnnotationLib::deleteByCashflow($cCashflow);
			EmptyPeriodLib::deleteByAccount($e);
			\preaccounting\SuggestionLib::deleteByCashflow($cCashflow);
			\proof\CashflowLib::deleteByCashflow($cCashflow);
			\loan\LoanLib::detachBankAccount($e);

			Cashflow::model()
				->whereAccount($e)
				->delete();

			$hashes = Import::model()
				->whereAccount($e)
				->whereHash('!=', NULL)
				->getColumn('hash');

			Import::model()
				->whereAccount($e)
				->delete();

			foreach($hashes as $hash) {
				new \media\BankStatementLib()->deleteByHash($hash);
			}

			\vat\DeclarationLib::dissociateBankAccount($e);
			\account\ConfigurationLib::dissociateBankAccount($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_BANK_ACCOUNT_DELETE, $e);

		BankAccount::model()->commit();

		\media\BankStatementLib::deleteFiles();

	}
}
?>
