<?php
namespace cash;

class RegisterLib extends RegisterCrud {

	// Les deux listes s'appellent rattachées à la page ou à l'API, où self ne désigne plus ce Lib
	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		// Le mode de règlement d'abord : le refus d'un compte propose celui que le mode lui donne
		return fn(Register $e) => RegisterLib::acceptAccounts($e, $origin) ?
			['paymentMethod', 'color', 'hasAccounts', 'accountNumber', 'bankAccountNumber'] :
			['paymentMethod', 'color'];

	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return function(Register $e) use($origin) {

			$properties = ['color'];

			if(RegisterLib::acceptAccounts($e, $origin) === FALSE) {
				return $properties;
			}

			// Au livre des recettes, le cahier ne montre ses numéros que pour quitter le 53 vers une classe que
			// `stripeCash` accepte : renoncer à tenir des comptes l'en ferait sortir aussi, et la commission garde
			// son compte, que son contrôle refuserait au régime du jour
			if(RegisterLib::isCashReceipts() === FALSE) {
				$properties[] = 'hasAccounts';
			}

			$properties[] = 'accountNumber';

			// La case affirme ce que sont les fonds, ce que seul l'écran fait lire : l'API ne l'a pas (décision du 24/11)
			if($origin !== 'api' and $e->isStripeOnCashAccount()) {
				$properties[] = 'transferInitial';
			}

			$properties[] = 'bankAccountNumber';

			if(RegisterLib::isCashReceipts()) {
				return $properties;
			}

			// Un cahier carte tenu à la main paie la commission de ses remises
			if($e->isStripeLinked() or $e->acceptCardFee()) {
				$properties[] = 'feeAccountNumber';
			}

			return $properties;

		};

	}

	/**
	 * Le cahier demande-t-il ses numéros de compte ? Pas au livre des recettes, où l'utilisateur ne voit
	 * aucun numéro : le cahier y reçoit d'office le sien (`create()`), sauf un cahier Stripe sur un 53 tant
	 * qu'un exercice ouvert est en comptabilité complète, qui doit pouvoir le quitter
	 * (`Register::isCashAccountToChange()`). Pas à une structure qui ne tient pas de comptabilité, faute
	 * d'exercice, sauf sur un cahier qui en porte déjà : ses numéros doivent rester modifiables, et le choix
	 * de ne plus en tenir aussi. Ni quand la précomptabilité les réclame pour importer les opérations du
	 * cahier, dont le lien mène ici. Une structure qui ouvre sa comptabilité les choisit avant sa première
	 * écriture.
	 */
	public static function acceptAccounts(Register $e, ?string $origin = NULL): bool {

		// Sauf pour quitter un compte de caisse qu'un exercice ouvert refuse encore
		if(self::isCashReceipts() and $e->isCashAccountToChange() === FALSE) {
			return FALSE;
		}

		return (
			$origin === 'preaccounting' or
			($e->exists() and $e['hasAccounts']) or
			\structure\Structure::getConnected()->conf(\structure\Feature::class)['hasFinancialYears']
		);

	}

	/**
	 * Les propriétés que l'historique ne relève pas : le mois consulté est un état d'écran, et la
	 * connexion à un partenaire porte son propre événement, plus explicite qu'une modification.
	 */
	const PROPERTIES_NOT_LOGGED = ['selectedMonth', 'stripe', 'sumup', 'sumupFromDate'];

	public static function create(Register $e): void {

		// Le défaut du schéma : un cahier qui ne tient pas ses numéros n'en reçoit aucun
		$e->add(['accountNumber' => NULL]);

		// Au livre des recettes, l'import écrit la caisse sur le compte du cahier, que personne ne choisit
		if($e['accountNumber'] === NULL and self::isCashReceipts()) {
			$e['hasAccounts'] = TRUE;
			$e['accountNumber'] = self::getAccountNumberFree(self::getAccountClass($e['paymentMethod']), $e);
		}

		$eAccount = self::buildAccount($e);

		Register::model()->beginTransaction();

			// Relu sous verrou : un cahier « Carte bancaire » a pu cocher ce mode depuis l'affichage, et les deux cahiers
			// prendraient alors les mêmes règlements
			if(RegisterMethodLib::isReceivedElsewhere($e['paymentMethod'], new Register())) {
				Register::model()->commit();
				\Fail::log('cash\Register::paymentMethod.check');
				return;
			}

			parent::create($e);

			if($eAccount->notEmpty()) {
				\account\AccountLib::create($eAccount);
			}

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_REGISTER_CREATE, $e);

		Register::model()->commit();

	}

	public static function getList(): \Collection {

		return Register::model()
			->select(Register::getSelection() + [
				'operationsDraft' => Cash::model()
					->whereStatus(Cash::DRAFT)
					->group('register')
					->delegateProperty('register', new \Sql('COUNT(*)', 'int'), fn($value) => $value ?? 0)
			])
			->sort([
				'status' => SORT_ASC,
				'id' => SORT_ASC
			])
			->getCollection(index: ['status', 'id']);

	}

	/**
	 * Par cahier, les opérations validées qu'aucun import n'a encore écrites dans le livre des recettes : la
	 * validation n'importe pas, l'import reste un geste à part (décidé le 2026-11-09). Seules comptent les
	 * dates d'un exercice ouvert tenu au livre : l'import n'écrit pas dans un exercice clos.
	 *
	 * `CashLib::countWaitingAccountingImport()` compte la même chose entre deux dates, pour la clôture d'un
	 * exercice : la liste des cahiers les demande pour tous les exercices à la fois, d'où une seule requête
	 * bornée par les exercices eux-mêmes.
	 *
	 * @return array<int, int> nombre d'opérations, par identifiant de cahier
	 */
	public static function countToImport(): array {

		return self::whereToImport(Cash::model())
			->select([
				'register',
				'count' => new \Sql('COUNT(*)', 'int')
			])
			->group('register')
			->getCollection(index: 'register')
			->makeArray(fn($eCash) => $eCash['count'], TRUE);

	}

	/**
	 * Le plus ancien mois d'un cahier qui garde une opération à importer, au format AAAA-MM : la synthèse
	 * de l'import s'y ouvre, sur le premier mois que l'utilisateur doit traiter.
	 */
	public static function getFirstMonthToImport(Register $eRegister): ?string {

		$date = self::whereToImport(Cash::model())
			->whereRegister($eRegister)
			->getValue(new \Sql('MIN(m1.date)'));

		return ($date === NULL) ? NULL : substr($date, 0, 7);

	}

	private static function whereToImport(CashModel $mCash): CashModel {

		$mFinancialYear = new \financialYear\FinancialYearModel()
			->whereAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS)
			->whereStatus(\financialYear\FinancialYear::OPEN)
			->where('m1.date BETWEEN s1.startDate AND s1.endDate');

		return CashLib::whereForAccounting($mCash)
			->whereStatus(Cash::VALID)
			->whereSource('NOT IN', CashSetting::SOURCES_OUTSIDE_ACCOUNTING)
			->whereAccountingHash(NULL)
			->where($mFinancialYear->existsSql());

	}

	/**
	 * Les comptes des cahiers que le plan générique `$cGenericAccount` ne porte pas, par numéro, avec le
	 * libellé à leur donner : un plan qui repart du générique les recrée (`AccountLib::duplicateForFinancialYear()`),
	 * sans quoi un cahier gardé par la réinitialisation de la comptabilité perdrait ses comptes.
	 *
	 * Le parent de la banque et des frais est la plus longue classe du générique, de trois chiffres au plus,
	 * par laquelle le numéro commence : le libellé dit la nature du compte, pas sa subdivision. Un numéro
	 * que plusieurs cahiers portent prend le libellé du plus ancien, pour que le résultat ne dépende pas de
	 * l'ordre de lecture.
	 */
	public static function getAccountsRecreated(\Collection $cGenericAccount): array {

		$cRegister = Register::model()
			->select(['accountNumber', 'bankAccountNumber', 'feeAccountNumber', 'paymentMethod' => ['name']])
			->sort(['id' => SORT_ASC])
			->getCollection();

		$accounts = [];

		foreach($cRegister as $eRegister) {

			foreach(['accountNumber', 'bankAccountNumber', 'feeAccountNumber'] as $property) {

				$class = $eRegister[$property];

				if(
					$class === NULL or
					$cGenericAccount->offsetExists($class) or
					array_key_exists($class, $accounts)
				) {
					continue;
				}

				$accounts[$class] = RegisterUi::getAccountDescription($eRegister, $property, self::getGenericAccountParent($cGenericAccount, $class));

			}

		}

		return $accounts;

	}

	private static function getGenericAccountParent(\Collection $cGenericAccount, string $class): \company\GenericAccount {

		for($length = min(3, mb_strlen($class)); $length > 0; $length--) {

			$prefix = mb_substr($class, 0, $length);

			if($cGenericAccount->offsetExists($prefix)) {
				return $cGenericAccount[$prefix];
			}

		}

		return new \company\GenericAccount();

	}

	public static function getAll(?string $closedBefore = NULL, bool $onlyActive = FALSE): \Collection {

		return Register::model()
			->select(Register::getSelection())
			->whereClosedAt('<', $closedBefore, if: $closedBefore !== NULL)
			->whereStatus(Register::ACTIVE, if: $onlyActive)
			->sort([
				new \Sql('FIELD(status, "'.Register::ACTIVE.'", "'.Register::INACTIVE.'") ASC'),
				'id' => SORT_ASC
			])
			->getCollection(index: 'id');

	}

	/**
	 * Les cahiers dans lesquels un mouvement bancaire peut être écrit à la main.
	 *
	 * Un cahier alimenté par Stripe n'accepte aucune saisie libre : tout ce qui y entre vient de
	 * l'import, et une écriture venue de la banque ferait double emploi. Son seul mouvement bancaire
	 * est celui que `CashLib::create()` laisse déjà passer sans transaction : le versement de son
	 * compte que la synchronisation n'a pas rapporté. `SuggestionLib::acceptCashflow()` le reconnaît,
	 * et c'est elle qui tranche pour ces cahiers-là, `Register::acceptOperation()` ne connaissant que
	 * les transactions. Sans lui, un versement posé sur le relevé ne pourrait entrer que depuis le
	 * cahier, et l'écran des opérations bancaires annoncerait qu'aucun cahier ne le prend.
	 *
	 * Un cahier sans solde initial est exclu : il n'a pas encore de point de départ, et le premier
	 * écran du cahier réclame justement ce solde avant toute autre écriture.
	 */
	public static function getForCashflow(\bank\Cashflow $eCashflow): \Collection {

		$type = \cash\SuggestionLib::getCashType($eCashflow);

		return self::getAll(NULL, onlyActive: TRUE)
			->find(fn($eRegister) =>
				$eRegister->isInitialized() and
				(
					$eRegister->isFedByPartner() ?
						\cash\SuggestionLib::acceptCashflow($eRegister, $eCashflow) :
						$eRegister->acceptOperation(Cash::BANK_CASHFLOW, $type)
				)
			);

	}

	/**
	 * Les cahiers dont la clôture ne couvre pas encore $date.
	 *
	 * Tant qu'un cahier n'est pas clôturé, ce qu'il contient reste en brouillard : jamais validé,
	 * donc jamais importé en comptabilité (cf. `ResumeLib::filterCash()`, qui ne retient que les
	 * opérations validées).
	 *
	 * Un cahier jamais initialisé n'a rien à clôturer, et un cahier désactivé ne le peut plus
	 * (`Register::acceptClose()`) : l'exiger de lui interdirait la clôture de l'exercice sans recours.
	 */
	public static function getNotClosedUntil(string $date): \Collection {

		return Register::model()
			->select(Register::getSelection())
			->whereStatus(Register::ACTIVE)
			->whereOperations('>', 0)
			->where('closedAt IS NULL OR closedAt < '.Register::model()->format($date))
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function getActive(): \Collection {

		return Register::model()
			->select(Register::getSelection())
			->whereStatus(Register::ACTIVE)
			->sort([
				'id' => SORT_ASC
			])
			->getCollection(index: 'id');

	}

	public static function countPending(Register $e): Cash {

		static $cCashByStructureAndRegister = [];

		$key = \structure\Structure::getConnected()['id'].'-'.$e['id'];

		if(array_key_exists($key, $cCashByStructureAndRegister) === FALSE) {

			$eCash = Cash::model()
				->select([
					'draft' => new \Sql('SUM(status = "'.Cash::DRAFT.'")', 'int'),
					'balance' => new \Sql('SUM(source = "'.Cash::BALANCE.'")', 'int'),
					'firstDraft' => new \Sql('MIN(date)', 'string'),
					'lastDraft' => new \Sql('MAX(date)', 'string'),
				])
				->whereRegister($e)
				->whereStatus(Cash::DRAFT)
				->get();

			$eCash['draft'] ??= 0;
			$eCash['balance'] ??= 0;
			$eCash['firstDraft'] ??= NULL;
			$eCash['lastDraft'] ??= NULL;

			$cCashByStructureAndRegister[$key] = $eCash;

		}

		return $cCashByStructureAndRegister[$key];

	}

	public static function getByPaymentMethod(\payment\Method $eMethod): Register {

		return Register::model()
			->select(Register::getSelection())
			->wherePaymentMethod($eMethod)
			->whereStatus(Register::ACTIVE)
			->sort(new \Sql('(stripe IS NULL AND sumup IS NULL), id'))
			->get();

	}

	public static function getPaymentMethods(\structure\Structure $eStructure): \Collection {

		$cMethod = \payment\MethodLib::getForCash($eStructure);
		$eMethodStripe = $cMethod->find(fn($eMethod) => $eMethod['fqn'] === \payment\MethodLib::ONLINE_CARD, limit: 1, default: new \payment\Method());

		// Un cahier désactivé ne réserve plus rien : son compte Stripe lui a été retiré au moment de
		// sa désactivation, et un nouveau cahier peut reprendre la suite. Un cahier ne porte que le compte de
		// sa structure (`stripe\CashPartnerLib::checkLinked()`) : tout cahier actif relié tient donc celui-là
		$acceptStripe = (
			Register::model()->wherePaymentMethod($eMethodStripe)->whereStatus(Register::ACTIVE)->exists() === FALSE and
			Register::model()->whereStripe('!=', NULL)->whereStatus(Register::ACTIVE)->exists() === FALSE
		);

		// Seul un cahier relié réserve le mode SumUp : tenu à la main, il le laisse à d'autres cahiers
		$acceptSumup = (Register::model()->whereSumup('!=', NULL)->whereStatus(Register::ACTIVE)->exists() === FALSE);

		// Un mode reçu par un cahier « Carte bancaire » n'a pas de second cahier : les deux prendraient ses règlements
		$methodsReceived = RegisterMethodLib::getAll();

		return $cMethod->find(fn($eMethod) => (
			($acceptStripe or $eMethod['fqn'] !== \payment\MethodLib::ONLINE_CARD) and
			($acceptSumup or $eMethod['fqn'] !== \payment\MethodLib::SUMUP_CARD) and
			in_array($eMethod['id'], $methodsReceived, TRUE) === FALSE
		));

	}

	/**
	 * Le mode du cahier, puis ceux qu'il reçoit (`RegisterMethodLib`) : les suggestions lisent les règlements de tous.
	 *
	 * @return list<int>
	 */
	public static function getPaymentMethodIds(Register $e): array {

		return [$e['paymentMethod']['id'], ...RegisterMethodLib::getByRegister($e)];

	}

	/**
	 * La propriété des modes reçus, que seul le panneau du cahier montre : l'API ne l'a pas (décidé le 2026-12-08). Elle
	 * vaut aussi pour un cahier sans comptes et au livre des recettes, d'où sa place hors de `getPropertiesUpdate()`, qui
	 * s'arrête à la couleur pour eux.
	 */
	public static function getPropertiesReceived(Register $e): array {

		return (
			$e->acceptPaymentMethodsReceived() and
			self::getPaymentMethodsReceivable($e)->notEmpty()
		) ? ['paymentMethodsReceived'] : [];

	}

	/**
	 * Les modes que le cahier « Carte bancaire » peut recevoir : les cartes que la structure a créées avec leur prestataire
	 * (`payment\Method::cardProvider`), sauf le mode d'un cahier actif et un mode qu'un autre cahier reçoit (décidé le
	 * 2026-12-08). Une carte le reste, seul son prestataire change : un mode reçu ne sort pas de la liste. Un cahier désactivé libère ses modes, comme un
	 * nouveau cahier peut reprendre son mode (`getPaymentMethods()`), et il rend à sa désactivation ceux qu'il recevait
	 * (`update()`) : seul un cahier actif reçoit un mode. Les modes que le cahier reçoit déjà en sont, quel que soit leur
	 * état : un mode désactivé depuis resterait sinon décoché sans qu'on le décoche, et l'enregistrement suivant le
	 * détacherait.
	 */
	public static function getPaymentMethodsReceivable(Register $e): \Collection {

		$eStructure = \structure\Structure::getConnected();

		$methodsHeld = Register::model()
			->select(['paymentMethod'])
			->whereStatus(Register::ACTIVE)
			->getCollection()
			->getColumnCollection('paymentMethod')
			->getIds();

		$methodsReceivedElsewhere = array_merge(...array_values(array_diff_key(RegisterMethodLib::getByStructure(), [$e['id'] => TRUE])));

		$cMethod = \payment\MethodLib::getForCash($eStructure)->find(fn(\payment\Method $eMethod) => (
			$eMethod['fqn'] === NULL and
			$eMethod['cardProvider'] !== NULL and
			in_array($eMethod['id'], $methodsHeld, TRUE) === FALSE and
			in_array($eMethod['id'], $methodsReceivedElsewhere, TRUE) === FALSE
		));

		$cMethod->appendCollection(RegisterMethodLib::getMethodsByRegister($e));

		return $cMethod->sort(['name' => SORT_ASC]);

	}

	/**
	 * Parmi `$methods`, ceux dont un règlement est porté par une ligne du brouillard du cahier. Les lignes vivent dans
	 * la base de la structure et les règlements dans la base commune, d'où deux requêtes.
	 *
	 * @param list<int> $methods
	 * @return list<int>
	 */
	public static function getPaymentMethodsInDraft(Register $e, array $methods, bool $lock = FALSE): array {

		if($methods === []) {
			return [];
		}

		$mCash = Cash::model()
			->whereRegister($e)
			->whereStatus(Cash::DRAFT);

		if($lock) {
			$mCash->option('for-update');
		}

		$cashIds = $mCash->getColumn('id');

		if($cashIds === []) {
			return [];
		}

		return array_values(array_unique(\payment\Payment::model()
			->select(['method'])
			->whereStructure(\structure\Structure::getConnected())
			->whereCash('IN', $cashIds)
			->whereMethod('IN', $methods)
			->getCollection()
			->getColumnCollection('method')
			->getIds()));

	}

	/**
	 * La classe du compte qu'un cahier reçoit d'office, d'après son mode de règlement. Un mode créé par la
	 * structure n'a pas de compte d'encaissement à lui dans le plan : il prend la caisse.
	 */
	public static function getAccountClass(\payment\Method $eMethod): string {

		$eMethod->expects(['fqn']);

		return match($eMethod['fqn']) {
			\payment\MethodLib::CASH, NULL => \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS,
			\payment\MethodLib::CHECK => \account\AccountSetting::CHECK_TO_COLLECT_CLASS,
			\payment\MethodLib::CARD, \payment\MethodLib::SUMUP_CARD => \account\AccountSetting::CARD_TO_COLLECT_CLASS,
			\payment\MethodLib::ONLINE_CARD => \account\AccountSetting::PAYMENT_INSTITUTION_ACCOUNT_CLASS,
		};

	}

	/**
	 * Le partenaire qui versera ce que le cahier encaisse, d'après son mode de règlement. Ses versements
	 * se rapprochent des opérations bancaires importées (`TransactionLib::reconciliatePayoutByCashflow()`).
	 */
	public static function getPartnerByMethod(\payment\Method $eMethod): ?string {

		$eMethod->expects(['fqn']);

		return match($eMethod['fqn']) {
			\payment\MethodLib::ONLINE_CARD => Transaction::STRIPE,
			\payment\MethodLib::SUMUP_CARD => Transaction::SUMUP,
			default => NULL
		};

	}

	/**
	 * Un cahier Stripe ou SumUp ne s'ouvre qu'une fois des opérations bancaires importées, sur n'importe
	 * quel compte et n'importe quel exercice : sans elles, aucun versement ne trouverait où se rapprocher.
	 */
	public static function hasBankOperations(): bool {

		return \bank\Cashflow::model()
			->whereStatus('!=', \bank\Cashflow::DELETED)
			->exists();

	}

	/**
	 * Les modes que le formulaire de création remplace par l'appel à importer la banque, indexés par leur
	 * id puisque l'appel suit le mode choisi, et les comptes bancaires vers lesquels il mène.
	 */
	public static function proposeBank(Register $e): void {

		$e->expects(['cPaymentMethod', 'paymentMethod']);

		self::chooseMethodShown($e);

		$partners = [];

		if(self::hasBankOperations() === FALSE) {

			foreach($e['cPaymentMethod'] as $eMethod) {

				$partner = self::getPartnerByMethod($eMethod);

				if($partner !== NULL) {
					$partners[$eMethod['id']] = $partner;
				}

			}

		}

		$e['partnersWithoutBank'] = $partners;
		$e['partnerWithoutBank'] = ($partners === [] or $e['paymentMethod']->empty()) ? NULL : self::getPartnerByMethod($e['paymentMethod']);
		$e['cBankAccount'] = ($partners === []) ? new \Collection() : \bank\BankAccountLib::getAll();

	}

	/**
	 * Les cahiers actifs qui tiennent déjà un mode proposé à la création, indexés par l'id du mode : un cahier
	 * continue d'un mois et d'une année sur l'autre, et le formulaire avertit avant d'en ouvrir un second sur
	 * le même mode, sans l'empêcher.
	 */
	public static function proposeExisting(Register $e): void {

		$e->expects(['cPaymentMethod']);

		$ccRegister = new \Collection();

		foreach(self::getActive() as $eRegister) {

			$method = $eRegister['paymentMethod']['id'];

			if($e['cPaymentMethod']->offsetExists($method) === FALSE) {
				continue;
			}

			if($ccRegister->offsetExists($method) === FALSE) {
				$ccRegister[$method] = new \Collection();
			}

			$ccRegister[$method][$eRegister['id']] = $eRegister;

		}

		$e['ccRegisterExisting'] = $ccRegister;

	}

	/**
	 * Les modes proposés à la création qui font un cahier Stripe, dont le solde peut passer sous zéro : l'aide du
	 * numéro de compte leur recommande un compte hors du 53.
	 *
	 * @return list<int>
	 */
	public static function getStripeMethodIds(Register $e): array {

		$e->expects(['cPaymentMethod']);

		return array_values($e['cPaymentMethod']
			->find(fn(\payment\Method $eMethod) => self::getPartnerByMethod($eMethod) === Transaction::STRIPE)
			->getIds());

	}

	/**
	 * Un mode requis se choisit dans une liste sans option vide (`FormUi::select()`) : l'écran montre
	 * d'entrée le premier mode, le cahier le prend donc pour sien, avec ce qui en dépend.
	 */
	private static function chooseMethodShown(Register $e): void {

		if($e['paymentMethod']->empty() and $e['cPaymentMethod']->notEmpty()) {
			$e['paymentMethod'] = $e['cPaymentMethod']->first();
		}

	}

	/**
	 * Le premier sous-compte de la classe, sur huit chiffres, qu'aucun autre cahier actif ne tient et
	 * qu'aucune écriture n'emploie : 531 rend 53100001, puis 53100002. Le compte de la classe elle-même
	 * (53100000) n'est pas proposé, parce qu'il reçoit aussi ce que la structure saisit sans cahier.
	 */
	public static function getAccountNumberFree(string $class, Register $e): string {

		$accountLabelsHeld = self::getActive()
			->find(fn(Register $eRegister) => $eRegister->is($e) === FALSE and $eRegister['hasAccounts'] and $eRegister['accountNumber'] !== NULL)
			->makeArray(fn(Register $eRegister) => \account\AccountLabelLib::pad($eRegister['accountNumber']));

		$size = \account\AccountLabelLib::ACCOUNT_LABEL_SIZE - mb_strlen($class);

		for($number = 1; ; $number++) {

			$accountNumber = $class.str_pad((string)$number, $size, '0', STR_PAD_LEFT);

			if(
				in_array($accountNumber, $accountLabelsHeld, TRUE) === FALSE and
				self::isAccountNumberUsed($accountNumber, $e) === FALSE
			) {
				return $accountNumber;
			}

		}

	}

	/**
	 * Le compte proposé à un cahier, avec ce que le formulaire en dit : un compte que le plan ne porte pas
	 * encore se crée à l'enregistrement du cahier (`buildAccount()`).
	 */
	public static function getAccountProposed(Register $e, \payment\Method $eMethod): \account\Account {

		$accountNumber = self::getAccountNumberFree(self::getAccountClass($eMethod), $e);

		$eAccount = \account\AccountLib::askByClass($accountNumber, \financialYear\FinancialYearLib::getByDate(\Clock::date()));

		// Sans exercice, askByClass() lit le plan générique, qui n'est pas celui de la structure
		if($eAccount instanceof \account\Account and $eAccount->notEmpty()) {
			return $eAccount;
		}

		return new \account\Account([
			'class' => $accountNumber,
			'description' => RegisterUi::getAccountDescription(new Register(['paymentMethod' => $eMethod]), 'accountNumber', new \company\GenericAccount())
		]);

	}

	/**
	 * Les comptes que propose le formulaire de création : un par mode de règlement, indexé par l'id du
	 * mode, puisque le champ suit le mode choisi, et celui du mode déjà choisi. Deux modes de la même
	 * classe reçoivent le même compte.
	 */
	public static function proposeAccounts(Register $e): void {

		$e->expects(['cPaymentMethod', 'paymentMethod']);

		$accounts = [];
		$accountsByClass = [];

		foreach($e['cPaymentMethod'] as $eMethod) {

			$class = self::getAccountClass($eMethod);

			$accountsByClass[$class] ??= self::getAccountProposed($e, $eMethod);
			$accounts[$eMethod['id']] = $accountsByClass[$class];

		}

		self::chooseMethodShown($e);

		$e['accountsProposed'] = $accounts;
		$e['eAccountProposed'] = $e['paymentMethod']->empty() ? new \account\Account() : $accounts[$e['paymentMethod']['id']];

	}

	/**
	 * L'autre cahier actif dont ce numéro couvre le compte. Le compte d'un cahier est celui que portent ses
	 * écritures, complété à huit chiffres, et le numéro le couvre s'il en est le début : 53 et 531 couvrent le
	 * 53100000 d'un cahier en 531, quand 53100001 ne couvre pas le 53000000 d'un cahier en 53. Un numéro de huit
	 * chiffres, comme le compte d'une écriture, ne couvre que lui-même.
	 */
	public static function getActiveByAccountNumber(string $accountNumber, Register $eRegisterExcept): Register {
		return self::findByAccountNumber(self::getActive(), $accountNumber, $eRegisterExcept);
	}

	/**
	 * Le cahier qui tient ce compte parmi des cahiers actifs déjà lus, pour qui en interroge beaucoup d'un coup.
	 */
	public static function findByAccountNumber(\Collection $cRegisterActive, string $accountNumber, Register $eRegisterExcept): Register {

		return $cRegisterActive->find(fn(Register $eRegister) => (
			$eRegister->is($eRegisterExcept) === FALSE and
			$eRegister['hasAccounts'] and
			$eRegister['accountNumber'] !== NULL and
			str_starts_with(\account\AccountLabelLib::pad($eRegister['accountNumber']), $accountNumber)
		), limit: 1, default: new Register());

	}

	/**
	 * Une écriture emploie-t-elle déjà ce compte ou l'un de ses sous-comptes, sur n'importe quel exercice ?
	 * Celles que le cahier a écrites lui-même ne comptent pas : à sa réactivation, il retrouve son compte avec
	 * ses propres écritures dessus.
	 */
	public static function isAccountNumberUsed(string $accountNumber, Register $e): bool {

		$financialYearIds = \financialYear\FinancialYearLib::getAll()->getIds();

		if($financialYearIds === []) {
			return FALSE;
		}

		return self::getUsedModel($accountNumber, $e, $financialYearIds)->exists();

	}

	/**
	 * Le dernier exercice qui porte des écritures sur ce compte, celui dont le grand livre en montre le solde
	 * à reprendre.
	 */
	public static function getFinancialYearUsed(string $accountNumber, Register $e): \financialYear\FinancialYear {

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();

		if($cFinancialYear->empty()) {
			return new \financialYear\FinancialYear();
		}

		$financialYearIds = self::getUsedModel($accountNumber, $e, $cFinancialYear->getIds())
			->select('financialYear')
			->group('financialYear')
			->getColumn('financialYear')
			->getIds();

		// getAll() trie les exercices du plus récent au plus ancien
		return $cFinancialYear->find(fn(\financialYear\FinancialYear $eFinancialYear) => in_array($eFinancialYear['id'], $financialYearIds), limit: 1, default: new \financialYear\FinancialYear());

	}

	private static function getUsedModel(string $accountNumber, Register $e, array $financialYearIds): \journal\OperationModel {

		// Le compte couvre ses sous-comptes : 53 emploie déjà 53100000. Le numéro sert tel quel, sans ses zéros
		// complétés, sans quoi 53 ne verrait que 53000000. L'exercice en tête de l'index (financialYear, accountLabel)
		$mOperation = \journal\Operation::model()
			->whereFinancialYear('IN', $financialYearIds)
			->whereAccountLabel('LIKE', $accountNumber.'%');

		if($e->exists()) {
			$mOperation->where('NOT '.Cash::model()->whereRegister($e)->whereAccountingHash(new \Sql('m1.hash'))->existsSql());
		}

		return $mOperation;

	}

	/**
	 * Le cahier actif dont une écriture saisie à la main prendrait le compte. Une écriture que ce cahier a
	 * écrite lui-même garde le sien : seule la saisie lui est refusée, pas la correction d'une de ses lignes.
	 */
	public static function getHolderForEntry(string $accountLabel, ?string $hash): Register {

		$eRegister = self::getActiveByAccountNumber($accountLabel, new Register());

		if(
			$eRegister->notEmpty() and
			$hash !== NULL and
			Cash::model()->whereRegister($eRegister)->whereAccountingHash($hash)->exists()
		) {
			return new Register();
		}

		return $eRegister;

	}

	/**
	 * Le compte d'un cahier, créé au plan s'il n'y est pas encore, sur le plus ancien exercice ouvert :
	 * `AccountLib::create()` le reporte sur les suivants.
	 *
	 * Le compte se construit avant la transaction du cahier : un refus lève une `FailAction`, qu'aucun
	 * retour arrière n'attrape, et laisserait la transaction ouverte chez l'appelant.
	 */
	private static function buildAccount(Register $e): \account\Account {

		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();

		if($e['accountNumber'] === NULL or $cFinancialYear->empty()) {
			return new \account\Account();
		}

		// La liste va du plus récent au plus ancien
		$eFinancialYear = $cFinancialYear->last();

		if(\account\AccountLib::askByClass($e['accountNumber'], $eFinancialYear)->notEmpty()) {
			return new \account\Account();
		}

		$eAccount = new \account\Account([
			'createdBy' => \user\ConnectionLib::getOnline()
		]);

		$fw = new \FailWatch();

		$eAccount->build(['financialYear', 'class', 'description'], [
			'financialYear' => $eFinancialYear['id'],
			'class' => $e['accountNumber'],
			'description' => RegisterUi::getAccountDescription($e, 'accountNumber', new \company\GenericAccount()),
		]);

		$fw->validate();

		return $eAccount;

	}

	/**
	 * $trace accompagne au journal la désactivation ou la réactivation que décide un script de reprise : la demande,
	 * la décision et les identifiants détachés. Aucune page ne la poste.
	 */
	public static function update(Register $e, array $properties, array $trace = []): void {

		// Sans colonne : ni l'écriture du cahier ni son historique ne la connaissent
		$isInitialAsked = (in_array('transferInitial', $properties) and $e['transferInitial']);
		$methodsReceived = in_array('paymentMethodsReceived', $properties) ? $e['paymentMethodsReceived'] : NULL;
		$properties = array_values(array_diff($properties, ['transferInitial', 'paymentMethodsReceived']));

		// Ce qui est écrit, et non ce qui est coché : le message suit (`Register::getUpdatedKey()`). NULL quand rien n'est demandé
		$e['isInitialTransferred'] = NULL;

		if(self::isAccountReplaced($e, $properties)) {
			$e['accountNumber'] = self::getAccountNumberFree(self::getAccountClass($e['paymentMethod']), $e);
			$properties[] = 'accountNumber';
		}

		$eAccount = in_array('accountNumber', $properties) ? self::buildAccount($e) : new \account\Account();

		Register::model()->beginTransaction();

			// Une exception levée après l'écriture du cahier et de son compte, refus de l'OD que `createFromValues()` valide
			// lui-même ou attente du verrou dépassée, laisserait sans le rollBack() une transaction jamais close
			try {

				// Relu sous verrou avant toute écriture : l'import de caisse prend le même verrou (`lock()`), et lit donc
				// l'ancien compte avant l'OD ou le nouveau après elle, jamais l'ancien après elle
				$eRegisterBefore = (in_array('accountNumber', $properties) or in_array('status', $properties) or $methodsReceived !== NULL) ? self::lock($e) : new Register();

				$isStatusChanged = (in_array('status', $properties) and $eRegisterBefore['status'] !== $e['status']);

				// Relu sous verrou : un règlement pris entre l'affichage du menu et le geste ferait entrer l'encaissement deux fois.
				// Rien n'est encore écrit, la transaction se ferme sans rollBack(), qui défairait aussi celle d'un appelant
				if(
					$isStatusChanged and
					$e['status'] === Register::ACTIVE and
					self::countPaymentsTaken($e) > 0
				) {
					Register::model()->commit();
					\Fail::log('cash\Register::status.paymentTaken', [$e]);
					return;
				}

				// Relu sans le cache, pour la même raison : un autre cahier a pu cocher le mode depuis l'affichage
				if(
					$isStatusChanged and
					$e['status'] === Register::ACTIVE and
					RegisterMethodLib::isReceivedElsewhere($e['paymentMethod'], new Register())
				) {
					Register::model()->commit();
					$e['eRegisterReceiver'] = RegisterMethodLib::getReceiver($e['paymentMethod']);
					\Fail::log('cash\Register::status.methodReceived', [$e]);
					return;
				}

				if($methodsReceived !== NULL) {

					$failReceived = self::checkPaymentMethodsReceived($e, $eRegisterBefore, $methodsReceived);

					if($failReceived !== NULL) {
						Register::model()->commit();
						\Fail::log('cash\Register::paymentMethodsReceived.'.$failReceived, [$e]);
						return;
					}

				}

				$accountNumberLeft = (in_array('accountNumber', $properties) and $eRegisterBefore->isCashAccountLeft($e['accountNumber'])) ? $eRegisterBefore['accountNumber'] : NULL;

				$cashAccountTransfers = [];

				if($accountNumberLeft !== NULL) {

					// Les exercices sont mémoïsés dès la validation du formulaire, avant l'attente du verrou : un exercice clos entre-temps recevrait sinon l'OD
					\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

					// Sur le cahier d'avant, dont le calcul lit l'ancien compte
					$cashAccountTransfers = self::getCashAccountTransfers($eRegisterBefore, lock: TRUE);

				}

				// Les modes reçus seuls n'ont aucune colonne du cahier à écrire
				if($properties !== []) {
					parent::update($e, $properties);
				}

				if($eAccount->notEmpty()) {
					\account\AccountLib::create($eAccount);
				}

				$transfers = ($accountNumberLeft === NULL) ? [] : self::transferCashAccount($e, $accountNumberLeft, $cashAccountTransfers, $isInitialAsked);

				if($isInitialAsked and $accountNumberLeft !== NULL) {
					$e['isInitialTransferred'] = in_array(TRUE, array_column($transfers, 'isInitial'), TRUE);
				}

				$methodsChanged = ($methodsReceived === NULL) ? NULL : RegisterMethodLib::synchronize($e, $methodsReceived);

				// Les brouillons d'abord : leur suppression rend leurs règlements, mode reçu compris (`CashLib::restoreLinked()`).
				// Réactivé, le cahier ne reprend aucun mode : un autre cahier a pu les recevoir entre-temps
				$methodsDetached = [];

				if(
					in_array('status', $properties) and
					$e['status'] === Register::INACTIVE
				) {
					CashLib::deleteWaiting($e);
					RepriseLib::releaseTransactions($e);
					$methodsDetached = RegisterMethodLib::deleteByRegisters([$e['id']]);
				}

				// La désactivation sort de la comptabilité les opérations validées qui n'y sont pas encore (`CashLib::whereForAccounting()`),
				// la réactivation les y rend : leur nombre et leur montant sont tracés avec le geste, au journal légal
				if($isStatusChanged) {

					\securing\LogLib::createByValues(
						match($e['status']) {
						Register::INACTIVE => \securing\LogSetting::EVENT_CASH_REGISTER_DEACTIVATE,
						Register::ACTIVE => \securing\LogSetting::EVENT_CASH_REGISTER_REACTIVATE,
					},
						['register' => $e, 'trace' => $trace, 'paymentMethodsDetached' => $methodsDetached] + CashLib::getNotImportedTotals($e)
					);

				}

				$propertiesLogged = array_diff($properties, self::PROPERTIES_NOT_LOGGED, $isStatusChanged ? ['status'] : []);

				// La propriété n'a pas de colonne : seuls les modes ajoutés ou retirés se tracent
				$values = [];

				if($methodsChanged !== NULL and ($methodsChanged['added'] !== [] or $methodsChanged['removed'] !== [])) {
					$propertiesLogged[] = 'paymentMethodsReceived';
					$values['paymentMethodsReceived'] = $methodsChanged;
				}

				if($propertiesLogged !== []) {
					\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_REGISTER_UPDATE, ['register' => $e, 'properties' => array_values($propertiesLogged), 'transfers' => $transfers] + $values);
				}

			} catch(\Throwable $exception) {
				Register::model()->rollBack();
				throw $exception;
			}

		Register::model()->commit();

	}

	/**
	 * Les gardes des modes reçus relues sous le verrou du cahier, que `update()` vient de prendre : un mode coché ne doit
	 * être ni le mode d'un cahier actif ni reçu ailleurs, un mode décoché ne doit plus être porté par le brouillard. Rend la
	 * clé du refus, NULL quand tout passe. L'état se juge sur le cahier relu sous le verrou : une désactivation
	 * validée pendant l'attente lui a déjà rendu ses modes, et ne doit pas les voir revenir.
	 *
	 * @param list<int> $methods
	 */
	private static function checkPaymentMethodsReceived(Register $e, Register $eRegisterLocked, array $methods): ?string {

		if($eRegisterLocked->acceptPaymentMethodsReceived() === FALSE) {
			return 'check';
		}

		$before = RegisterMethod::model()
			->select(['paymentMethod'])
			->whereRegister($e)
			->option('for-update')
			->getCollection()
			->getColumnCollection('paymentMethod')
			->getIds();

		foreach(array_diff($methods, $before) as $method) {

			$eMethod = new \payment\Method(['id' => $method]);

			if(
				Register::model()->wherePaymentMethod($eMethod)->whereStatus(Register::ACTIVE)->option('for-update')->exists() or
				RegisterMethodLib::isReceivedElsewhere($eMethod, $e)
			) {
				return 'check';
			}

		}

		$removed = array_values(array_diff($before, $methods));

		$methodsInDraft = self::getPaymentMethodsInDraft($e, $removed, lock: TRUE);

		if($methodsInDraft !== []) {
			$e['cMethodDraft'] = \payment\MethodLib::askCollection($methodsInDraft, \structure\Structure::getConnected());
			return 'draft';
		}

		return NULL;

	}

	/**
	 * Le moment de la dernière désactivation du cahier, lu à son journal. NULL pour un cahier désactivé avant que
	 * le geste y soit tracé (`LogSetting::EVENT_CASH_REGISTER_DEACTIVATE`).
	 */
	public static function getDeactivatedAt(Register $e): ?string {

		$eLog = \securing\Log::model()
			->select(['doneAt'])
			->whereEvent(\securing\LogSetting::EVENT_CASH_REGISTER_DEACTIVATE)
			->where('JSON_EXTRACT(data, "$.register.id") = '.(int)$e['id'])
			->sort(['doneAt' => SORT_DESC, 'id' => SORT_DESC])
			->get();

		return $eLog->empty() ? NULL : $eLog['doneAt'];

	}

	/**
	 * Les règlements que porte une opération validée du cahier hors de la comptabilité, et qu'un autre cahier ou un
	 * rapprochement a pris depuis : un règlement détaché de sa ligne, ou attaché à un autre cahier, et pour une ligne
	 * de marché le règlement d'une de ses ventes qu'une ligne de caisse porte déjà. Réactiver le cahier rendrait ces
	 * opérations à la comptabilité, et l'encaissement y entrerait deux fois.
	 *
	 * Le cahier est comparé, pas la ligne : un règlement peut être porté par deux lignes du même cahier, dont
	 * une seule figure dans `payment.cash`. Les règlements vivent dans la base commune, d'où deux requêtes.
	 * Le verrou de `update()` tient la ligne du cahier, pas les règlements : un import d'un autre cahier qui prend un
	 * règlement entre cette lecture et la fin de la transaction n'est pas vu.
	 */
	public static function countPaymentsTaken(Register $e): int {

		$mCash = fn() => new CashModel()
			->whereRegister($e)
			->whereStatus(Cash::VALID)
			->whereSource('!=', Cash::INITIAL)
			->whereAccountingHash(NULL);

		$paymentIds = $mCash()
			->wherePayment('!=', NULL)
			->getColumn('payment')
			->getIds();

		$saleIds = $mCash()
			->whereSale('!=', NULL)
			->getColumn('sale')
			->getIds();

		$eStructure = \structure\Structure::getConnected();

		$taken = ($paymentIds === []) ? 0 : \payment\Payment::model()
			->whereStructure($eStructure)
			->whereId('IN', $paymentIds)
			->where('(m1.register IS NULL OR m1.register != '.(int)$e['id'].' OR m1.cash IS NULL)')
			->count();

		$marketIds = ($saleIds === []) ? [] : \selling\Sale::model()
			->whereStructure($eStructure)
			->whereId('IN', $saleIds)
			->whereProfile(\selling\Sale::MARKET)
			->getColumn('id');

		if($marketIds !== []) {

			// Seul un règlement de même moyen que le total du marché fait doublon : le total d'un marché en espèces ne
			// reprend pas les ventes réglées par carte que porte un cahier SumUp. Le moyen se lit sur le total que porte
			// la ligne et non sur le cahier, qui a pu recevoir ou rendre un mode depuis (`RegisterMethodLib`)
			$methodsByMarket = [];

			foreach(\payment\Payment::model()
				->select(['sale', 'method'])
				->whereStructure($eStructure)
				->whereId('IN', $paymentIds)
				->whereSale('IN', $marketIds)
				->getCollection() as $ePayment) {
				$methodsByMarket[$ePayment['method']['id']][] = $ePayment['sale']['id'];
			}

			// Une ligne de marché qui ne porte pas son total garde la lecture d'avant : le mode du cahier
			$marketsWithout = array_values(array_diff($marketIds, array_merge(...array_values($methodsByMarket))));

			if($marketsWithout !== []) {
				$methodsByMarket[$e['paymentMethod']['id']] = array_merge($methodsByMarket[$e['paymentMethod']['id']] ?? [], $marketsWithout);
			}

			foreach($methodsByMarket as $method => $markets) {

				$mSaleChild = new \selling\SaleModel()
					->whereStructure($eStructure)
					->whereMarketParent('IN', $markets);

				$taken += \payment\Payment::model()
					->whereStructure($eStructure)
					->whereSale('IN', $mSaleChild->select('id')->getSql())
					->whereMethod($method)
					->where('m1.cash IS NOT NULL')
					->where('m1.register IS NOT NULL AND m1.register != '.(int)$e['id'])
					->count();

			}

		}

		return $taken;

	}

	/**
	 * Le cahier relu sous verrou, dans la transaction de l'appelant : son changement de compte (`update()`),
	 * l'import de ses opérations (`preaccounting\ImportLib::do()`) et « Importer et valider » (`importAndClose()`)
	 * le prennent avant d'écrire.
	 */
	public static function lock(Register $e): Register {

		return Register::model()
			->select(Register::getSelection())
			->whereId($e['id'])
			->option('for-update')
			->get();

	}

	/** Les exercices où le compte d'un cahier porte un solde de bilan : les exercices ouverts en comptabilité complète. */
	public static function getCashAccountFinancialYears(): \Collection {

		return \financialYear\FinancialYearLib::getOpenFinancialYears()->find(fn($eFinancialYear) => $eFinancialYear->isCashReceipts() === FALSE);

	}

	/**
	 * Ce que le changement de compte d'un cahier Stripe tenu sur un compte de caisse reporte sur le nouveau, par
	 * exercice ouvert en comptabilité complète : `update()` en écrit les OD (`transferCashAccount()`) et la page
	 * l'annonce avant. Un tableau vide pour un cahier qui n'est pas dans ce cas.
	 *
	 * La part du cahier est faite de ses opérations écrites en comptabilité, reconnues au hash que l'import pose sur
	 * chacune (`Cash.accountingHash`). Le solde initial, qui n'est jamais importé, une reprise de FEC et les écritures
	 * saisies à la main n'en sont pas. Chaque exercice est calculé d'après celui qui le précède, clos compris
	 * (`getCashAccountState()`). Un exercice au livre des recettes n'a pas de bilan et arrête la chaîne.
	 *
	 * $lock lit les écritures en `for-update`, pour l'OD, écrite sous le verrou du cahier que l'import prend aussi.
	 *
	 * @return array<int, array{financialYear: \financialYear\FinancialYear, amount: float, credited: float, rests: list<array>, provisional: bool, opening: ?float, initial: float}>
	 * Par id d'exercice, les plus anciens d'abord. `amount` est le montant de l'OD, `credited` celui que les OD des
	 * exercices précédents rendent créditeur sur le compte, `rests` ce qui n'est pas reporté, `initial` le solde initial
	 * que l'écran propose de reporter aussi. `provisional` et `opening` sont ceux de `getCashAccountState()`
	 */
	public static function getCashAccountTransfers(Register $e, bool $lock = FALSE): array {

		if($e->isStripeOnCashAccount() === FALSE) {
			return [];
		}

		$accountLabel = \account\AccountLabelLib::pad($e['accountNumber']);
		$cFinancialYear = \financialYear\FinancialYearLib::getAll()->find(fn($eFinancialYear) => $eFinancialYear->isCashReceipts() === FALSE)->reverse();

		$mCash = Cash::model()
			->select(['accountingHash'])
			->whereRegister($e)
			->where('accountingHash IS NOT NULL');

		$parts = self::getCashAccountBalances(\journal\Operation::model()->whereHash('IN', $mCash->getSql()), $cFinancialYear, $accountLabel, $lock);
		$balances = self::getCashAccountBalances(\journal\Operation::model(), $cFinancialYear, $accountLabel, $lock);

		$states = [];
		$transfers = [];

		foreach($cFinancialYear as $eFinancialYear) {

			$state = self::getCashAccountState(
				$eFinancialYear,
				$states[date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day'))] ?? NULL,
				$accountLabel,
				$parts[$eFinancialYear['id']] ?? 0.0,
				$balances[$eFinancialYear['id']] ?? 0.0,
				$lock
			);

			$states[$eFinancialYear['endDate']] = $state;

			if($eFinancialYear->isClosed() === FALSE) {
				$transfers[$eFinancialYear['id']] = array_intersect_key($state, array_flip(['financialYear', 'amount', 'credited', 'rests', 'provisional', 'opening']));
			}

		}

		$initials = self::getInitialAmounts($e, $states, $accountLabel, $lock);

		foreach(array_keys($transfers) as $financialYear) {
			$transfers[$financialYear]['initial'] = $initials[$financialYear] ?? 0.0;
		}

		return $transfers;

	}

	/**
	 * Le solde initial que l'écran propose de reporter aussi, dans les exercices où une OD l'écrirait. Il n'est jamais
	 * importé, et rien ne le distingue, sur le 53, des écritures saisies à la main : il n'est proposé que si le compte en
	 * garde exactement le montant, dans chaque exercice ouvert qui en garde un, une fois la part du cahier reportée, et
	 * qu'aucun autre cahier n'a utilisé ce compte (décision du 24/11). Un exercice qui garde autre chose ferme tout.
	 *
	 * Un exercice à l'ouverture provisoire reçoit du précédent ce que celui-ci garde : l'OD du précédent suffit. Écrite
	 * ailleurs, l'OD ne rend jamais le 53 créditeur, `retained` étant son plafond (`getCashAccountState()`).
	 *
	 * Des à-nouveaux acquis restent sur le 53 quand l'OD du précédent a mis le solde initial au 517 : la clôture de l'un
	 * et l'ouverture de l'autre diffèrent entre ces deux comptes jusqu'à l'OD de l'exercice. Que l'article 112-2 du PCG
	 * demande l'égalité compte par compte n'est tranché par aucun texte lu.
	 *
	 * Le solde initial, corrections comprises, est lu sans verrou : il est enregistré validé, sans modification ni
	 * suppression possible.
	 *
	 * @return array<int, float> Par id d'exercice
	 */
	private static function getInitialAmounts(Register $e, array $states, string $accountLabel, bool $lock): array {

		$e->expects(['status']);

		// Le compte que prend un cahier désactivé n'est pas contrôlé (`Register::isAccountNumberTaken()`) : il peut être celui d'un autre
		if($e['status'] !== Register::ACTIVE) {
			return [];
		}

		$eCash = CashLib::getInitialByRegister($e);
		$initial = $eCash->empty() ? 0.0 : CashLib::getInitialAmount($e);

		if($initial <= 0.0) {
			return [];
		}

		$amounts = [];
		$keptPrevious = 0.0;

		foreach($states as $state) {

			$eFinancialYear = $state['financialYear'];

			if($eFinancialYear->isClosed()) {
				continue;
			}

			$kept = round($state['recalculated'] - $state['amount'], 2);

			if($kept !== 0.0 and $kept !== $initial) {
				return [];
			}

			if($state['provisional'] and $keptPrevious === $initial) {

				if($kept !== $initial) {
					return [];
				}

			} else if($kept === $initial) {

				if(
					$eCash['date'] > $eFinancialYear['endDate'] or
					round($state['retained'] - $state['amount'], 2) !== $initial
				) {
					return [];
				}

				$amounts[$eFinancialYear['id']] = $initial;

			}

			$keptPrevious = $kept;

		}

		if($amounts === [] or self::isCashAccountShared($e, $accountLabel, $lock)) {
			return [];
		}

		return $amounts;

	}

	/**
	 * Ce que le panneau de la correction du solde initial montre, et ce que son envoi contrôle, pour le solde initial réel
	 * `$expected` : le solde initial du cahier corrections comprises, la correction et le solde qui en résulte, les
	 * corrections déjà faites, les autres opérations validées, les dates permises et, avec `$withKept`, ce que la
	 * comptabilité garde déjà (`getInitialKept()`), qui ne sert qu'à l'écran.
	 */
	public static function fillInitialCorrection(Register $e, ?float $expected, bool $withKept = TRUE): void {

		$e->expects(['balance', 'operations']);

		$e['eCashInitial'] = CashLib::getInitialByRegister($e);
		$e['initialAmount'] = CashLib::getInitialAmount($e);
		$e['initialExpected'] = $expected;
		$e['initialCorrection'] = ($expected === NULL) ? 0.0 : round($expected - $e['initialAmount'], 2);
		$e['initialBalanceAfter'] = round($e['balance'] + $e['initialCorrection'], 2);
		$e['initialCorrections'] = CashLib::countInitialCorrections($e);
		// Les opérations validées autres que le solde initial et ses corrections, que `operations` compte aussi
		$e['initialOthers'] = $e['operations'] - 1 - $e['initialCorrections'];
		$e['initialCorrectionDates'] = self::getInitialCorrectionDates($e);
		$e['initialKept'] = $withKept ? self::getInitialKept($e) : [];

	}

	/**
	 * Les dates entre lesquelles la correction du solde initial se range : à partir de la dernière date validée du cahier, et
	 * après la fin de la dernière archive de caisse et celle du dernier exercice clos, qu'une ligne née validée ne doit pas
	 * rouvrir, et au plus tard le jour de la première opération du brouillard, pour que le cahier reste dans l'ordre de
	 * ses dates. Ni l'archive ni la clôture d'un exercice ne prennent le verrou du cahier : celle qui passe entre la
	 * relecture et l'écriture n'est pas vue.
	 *
	 * @return array{min: string, max: ?string}
	 */
	public static function getInitialCorrectionDates(Register $e, bool $lock = FALSE): array {

		$e->expects(['closedAt']);

		$archived = Archive::model()->getValue(new \Sql('MAX(`to`)'));

		$closed = \financialYear\FinancialYear::model()
			->whereStatus(\financialYear\FinancialYear::CLOSE)
			->getValue(new \Sql('MAX(endDate)'));

		$last = max(array_filter([$e['closedAt'], $archived, $closed], fn($date) => $date !== NULL));

		$mCash = Cash::model()
			->whereRegister($e)
			->whereStatus(Cash::DRAFT);

		if($lock) {
			$mCash->option('for-update');
		}

		return [
			'min' => date('Y-m-d', strtotime($last.' + 1 DAY')),
			'max' => $mCash->getValue(new \Sql('MIN(date)')),
		];

	}

	/**
	 * Ce que la comptabilité garde déjà du solde initial sur le compte de caisse du cahier, que la correction ne change
	 * pas : les à-nouveaux de l'exercice ouvert le plus récent (`opening`), ou sinon le dernier exercice clos (`closed`),
	 * quand le compte y porte exactement ce solde initial, une fois la part du cahier écrite en comptabilité retirée. La
	 * structure corrige alors elle-même son écriture. Vide quand rien ne le montre : au livre des recettes, sans compte
	 * de caisse, sur un compte partagé avec un autre cahier, ou quand le compte porte autre chose. Une coïncidence entre
	 * des écritures saisies à la main et le solde initial n'est pas distinguée, comme dans `getInitialAmounts()`.
	 *
	 * @return array{type: string, accountLabel: string, amount: float, eFinancialYear: \financialYear\FinancialYear, eJournalCode: \journal\JournalCode}|array{}
	 * `eFinancialYear` est l'exercice qui garde le montant, `eJournalCode` le journal de bilan où se saisit la correction
	 * de ses à-nouveaux : vide pour `closed`, quand la structure n'en a pas, quand les à-nouveaux viennent de l'exercice
	 * précédent (`isOpeningFromClosing()`), et quand le solde initial est daté après le premier jour de l'exercice, ce qui
	 * entre dans la caisse en cours d'exercice n'étant pas un à-nouveau
	 */
	public static function getInitialKept(Register $e): array {

		$e->expects(['accountNumber']);

		if(Register::isCashAccountNumber($e['accountNumber']) === FALSE) {
			return [];
		}

		$eCash = CashLib::getInitialByRegister($e);

		if($eCash->empty()) {
			return [];
		}

		// Un exercice fini avant le solde initial ne le porte pas
		$cFinancialYear = \financialYear\FinancialYearLib::getAll()
			->find(fn($eFinancialYear) => $eFinancialYear->isCashReceipts() === FALSE and $eFinancialYear['endDate'] >= $eCash['date'])
			->reverse();

		if(
			$cFinancialYear->empty() or
			self::isCashReceipts()
		) {
			return [];
		}

		$initial = CashLib::getInitialAmount($e);
		$accountLabel = \account\AccountLabelLib::pad($e['accountNumber']);

		if(
			$initial <= 0.0 or
			self::isCashAccountShared($e, $accountLabel, FALSE)
		) {
			return [];
		}

		$mCash = Cash::model()
			->select(['accountingHash'])
			->whereRegister($e)
			->where('accountingHash IS NOT NULL');

		$parts = self::getCashAccountBalances(\journal\Operation::model()->whereHash('IN', $mCash->getSql()), $cFinancialYear, $accountLabel, FALSE);
		$balances = self::getCashAccountBalances(\journal\Operation::model(), $cFinancialYear, $accountLabel, FALSE);

		$cFinancialYearOpen = $cFinancialYear->find(fn($eFinancialYear) => $eFinancialYear->isClosed() === FALSE);
		$cFinancialYearClosed = $cFinancialYear->find(fn($eFinancialYear) => $eFinancialYear->isClosed());

		$eFinancialYearOpen = $cFinancialYearOpen->empty() ? new \financialYear\FinancialYear() : $cFinancialYearOpen->last();
		$eFinancialYearClosed = $cFinancialYearClosed->empty() ? new \financialYear\FinancialYear() : $cFinancialYearClosed->last();

		// La part que le cahier a écrite dans les exercices qui finissent au plus tard à $date
		$getParts = function(string $date) use ($cFinancialYear, $parts): float {
			return array_sum(array_map(
				fn($eFinancialYear) => $parts[$eFinancialYear['id']] ?? 0.0,
				$cFinancialYear->find(fn($eFinancialYear) => $eFinancialYear['endDate'] <= $date)->getArrayCopy()
			));
		};

		$kept = [
			'accountLabel' => $accountLabel,
			'amount' => $initial,
		];

		if(
			$eFinancialYearOpen->notEmpty() and
			$eFinancialYearOpen->hasOpeningBalance()
		) {

			$opening = self::getCashAccountOpening($eFinancialYearOpen, $accountLabel, FALSE) - $getParts($eFinancialYearOpen['startDate']);

			if(round($opening, 2) === $initial) {

				// La correction se saisit en report à nouveau, seule écriture que le compte d'un cahier reçoive de la
				// saisie (`Operation::accountLabel.register`)
				$cJournalCodeBilan = \journal\JournalCodeLib::getForBilan();

				return $kept + [
					'type' => 'opening',
					'eFinancialYear' => $eFinancialYearOpen,
					'eJournalCode' => (
						$cJournalCodeBilan->empty() or
						$eCash['date'] > $eFinancialYearOpen['startDate'] or
						self::isOpeningFromClosing($eFinancialYearOpen)
					) ? new \journal\JournalCode() : $cJournalCodeBilan->first(),
				];

			}

		}

		if($eFinancialYearClosed->notEmpty()) {

			$closing = ($balances[$eFinancialYearClosed['id']] ?? 0.0) - $getParts($eFinancialYearClosed['endDate']);

			if(round($closing, 2) === $initial) {
				return $kept + ['type' => 'closed', 'eFinancialYear' => $eFinancialYearClosed, 'eJournalCode' => new \journal\JournalCode()];
			}

		}

		return [];

	}

	/**
	 * Les à-nouveaux de l'exercice reprennent-ils la clôture d'un exercice tenu dans OTF ? Oui dès que le précédent y est
	 * tenu en comptabilité complète, clos ou encore ouvert, ou que le report y a déjà écrit les siens. Le bilan d'ouverture
	 * est alors le bilan de clôture du précédent (PCG art. 112-2, C. com. art. L123-19 al. 3), qu'il soit déjà reporté ou
	 * qu'il le soit à la clôture : un report saisi avant elle poserait les à-nouveaux de l'exercice et lui fermerait le
	 * sien. Un solde initial de cahier que ce bilan ne porte pas est une erreur qui se corrige dans l'exercice en cours
	 * (PCG art. 122-6), et non dans ses à-nouveaux. Le compte d'un cahier ne reçoit donc de report à nouveau saisi que
	 * lorsque ce n'est pas le cas.
	 * Limite : un précédent tenu sous un autre SIREN compte comme un précédent de la même personne.
	 */
	public static function isOpeningFromClosing(\financialYear\FinancialYear $eFinancialYear): bool {

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		return (
			(
				$eFinancialYearPrevious->notEmpty() and
				$eFinancialYearPrevious->isCashReceipts() === FALSE
			) or
			\journal\OperationLib::countOpeningCalculated($eFinancialYear) > 0
		);

	}

	/**
	 * L'écart entre le cahier et son compte au grand livre, à la dernière date que la comptabilité connaît du cahier : celle
	 * de sa dernière opération validée et importée, ou de son solde initial quand aucune ne l'est. Le cahier y compte son
	 * solde initial, corrections comprises, et ses opérations validées et importées ; le grand livre, le solde du compte à
	 * la même date, à-nouveaux compris, ou à leur place ce que laisse l'exercice précédent quand ils sont provisoires
	 * (`getCashAccountState()`). Le solde initial n'est jamais importé : la comptabilité l'attend dans les à-nouveaux.
	 *
	 * Vide sans écart, et quand le compte ne parle pas du cahier seul : hors d'un compte de caisse, comme
	 * `getInitialKept()`, pour un cahier désactivé, dont le compte peut être celui d'un autre, sur un compte qu'un autre
	 * cahier tient ou a tenu (`isCashAccountShared()`), pour un cahier Stripe tenu sur un compte de caisse, dont le compte
	 * garde ce que l'OD de son changement de compte n'a pas reporté (`transferCashAccount()`), et quand la date tombe hors
	 * d'un exercice ouvert en comptabilité complète.
	 *
	 * @return array{date: string, register: float, ledger: float, amount: float, initial: float, accountLabel: string, eFinancialYear: \financialYear\FinancialYear, eJournalCode: \journal\JournalCode}|array{}
	 * `amount` est le solde du cahier moins celui du compte. `eJournalCode` est le journal de bilan où saisir le solde
	 * initial dans les à-nouveaux, quand l'écart est ce solde, daté du premier jour de l'exercice, et que le compte n'a
	 * aucun à-nouveau : vide sinon, comme quand l'exercice reçoit ses à-nouveaux d'un exercice ouvert, où ce solde manque déjà, ou de la clôture d'un exercice
	 * tenu dans OTF (`isOpeningFromClosing()`).
	 */
	public static function getCashAccountGap(Register $e, Cash $eCashInitial): array {

		$e->expects(['status', 'accountNumber', 'paymentMethod' => ['fqn']]);

		if(
			$e['status'] !== Register::ACTIVE or
			Register::isCashAccountNumber($e['accountNumber']) === FALSE or
			$e->isStripeOnCashAccount()
		) {
			return [];
		}

		if($eCashInitial->empty()) {
			return [];
		}

		$accountLabel = \account\AccountLabelLib::pad($e['accountNumber']);

		$mCashImported = fn() => Cash::model()
			->whereRegister($e)
			->whereStatus(Cash::VALID)
			->where('accountingHash IS NOT NULL');

		$dateImported = $mCashImported()->getValue(new \Sql('MAX(date)'));
		$date = max($eCashInitial['date'], $dateImported ?? $eCashInitial['date']);

		// Du plus ancien au plus récent, jusqu'à celui de la date
		$cFinancialYear = \financialYear\FinancialYearLib::getAll()
			->find(fn($eFinancialYear) => $eFinancialYear->isCashReceipts() === FALSE and $eFinancialYear['startDate'] <= $date)
			->reverse();

		$eFinancialYear = $cFinancialYear->empty() ? new \financialYear\FinancialYear() : $cFinancialYear->last();

		if(
			$eFinancialYear->empty() or
			$eFinancialYear['endDate'] < $date or
			$eFinancialYear->isClosed() or
			self::isCashAccountShared($e, $accountLabel, FALSE)
		) {
			return [];
		}

		$initial = CashLib::getInitialAmount($e);
		$register = round($initial + $mCashImported()->getValue(new \Sql('COALESCE(SUM(IF(type = '.Cash::model()->format(Cash::CREDIT).', amountIncludingVat, -amountIncludingVat)), 0)', 'float')), 2);

		$balances = self::getCashAccountBalances(\journal\Operation::model()->whereDate('<=', $date), $cFinancialYear, $accountLabel, FALSE);

		$state = NULL;

		foreach($cFinancialYear as $eFinancialYearChain) {
			$state = self::getCashAccountState($eFinancialYearChain, $state, $accountLabel, 0.0, $balances[$eFinancialYearChain['id']] ?? 0.0, FALSE);
		}

		$ledger = $state['left'];
		$amount = round($register - $ledger, 2);

		if($amount === 0.0) {
			return [];
		}

		$eJournalCode = new \journal\JournalCode();

		if(
			$amount === $initial and
			$initial > 0.0 and
			// Ce qui entre dans la caisse en cours d'exercice n'est pas un à-nouveau
			$eCashInitial['date'] === $eFinancialYear['startDate'] and
			$state['provisional'] === FALSE and
			self::isOpeningFromClosing($eFinancialYear) === FALSE and
			\journal\OperationLib::applyOpening(\journal\Operation::model()->whereFinancialYear($eFinancialYear), $eFinancialYear)
				->whereAccountLabel($accountLabel)
				->exists() === FALSE
		) {

			$cJournalCodeBilan = \journal\JournalCodeLib::getForBilan();

			if($cJournalCodeBilan->notEmpty()) {
				$eJournalCode = $cJournalCodeBilan->first();
			}

		}

		return [
			'date' => $date,
			'register' => $register,
			'ledger' => $ledger,
			'amount' => $amount,
			'initial' => $initial,
			'accountLabel' => $accountLabel,
			'eFinancialYear' => $eFinancialYear,
			'eJournalCode' => $eJournalCode,
		];

	}

	/**
	 * Un autre cahier, actif ou non, utilise-t-il ce compte exact, ou y a-t-il importé une opération, dans quelque
	 * exercice que ce soit ? Un cahier qui n'y aurait laissé que son solde initial avant d'en changer ne se voit pas.
	 *
	 * `getCashAccountParts()` juge la même règle sur ses lectures groupées : une règle changée ici se change là-bas aussi.
	 *
	 * Les cahiers sont lus sans verrou : `accountNumber` n'a pas d'index, et le verrou les prendrait tous, dont celui
	 * qu'un import tient en attendant ces mêmes écritures.
	 */
	private static function isCashAccountShared(Register $e, string $accountLabel, bool $lock): bool {

		$isHeld = Register::model()
			->select(['id', 'accountNumber'])
			->whereId('!=', $e['id'])
			->whereAccountNumber('!=', NULL)
			->getCollection()
			->contains(fn(Register $eRegister) => \account\AccountLabelLib::pad($eRegister['accountNumber']) === $accountLabel);

		if($isHeld) {
			return TRUE;
		}

		$mCash = Cash::model()
			->whereRegister('!=', $e)
			->whereAccountingHash(new \Sql('m1.hash'));

		$mOperation = \journal\Operation::model()
			->whereFinancialYear('IN', \financialYear\FinancialYearLib::getAll()->getIds())
			->whereAccountLabel($accountLabel)
			->where($mCash->existsSql());

		if($lock) {
			$mOperation->option('for-update');
		}

		return $mOperation->exists();

	}

	/**
	 * L'état du compte de caisse quitté dans un exercice, `$part` étant la part du cahier écrite dans cet exercice et
	 * `$balance` le solde du compte à son grand livre (décisions du 23/11).
	 *
	 * L'ouverture d'un exercice est provisoire quand le précédent est ouvert et que ses à-nouveaux n'existent pas ou
	 * peuvent encore être remplacés (`OperationLib::isOpeningKept()`) : ce que le précédent laisse prend leur place.
	 * Elle est passée quand il a ses à-nouveaux et que le précédent est clos, ou que le recalcul est fermé : l'OD
	 * reporte alors aussi ce que les précédents lèguent, si ces à-nouveaux sont ceux qu'ils laissent. Sans cette
	 * égalité, la somme est déjà ailleurs que sur le compte, et elle entre dans les restes.
	 *
	 * Le solde laissé (`left`) est celui d'avant les OD, que les à-nouveaux d'un exercice suivant doivent porter. Le
	 * solde recalculé (`recalculated`) est celui que le compte aura une fois les OD des exercices précédents passées et
	 * tous les à-nouveaux calculés d'après elles. Le solde retenu (`retained`), plafond de l'OD, part du solde retenu du
	 * précédent, et n'est jamais plus grand que celui du grand livre quand l'exercice a ses à-nouveaux : le solde du 53
	 * est débiteur ou nul (PCG art. 1215-53), avant comme après ce calcul. Une part négative n'est pas plafonnée, elle
	 * remonte le solde. L'OD d'un exercice n'est pas réduite de ce qu'un suivant a déjà sorti du compte : le montant
	 * qu'elle y rend créditeur est dit par la page (`credited`), rien ne le solde (décision du 24/11).
	 *
	 * Des à-nouveaux acquis restent sur le 53 quand l'OD du précédent a mis la somme au 517 : la clôture de l'un et
	 * l'ouverture de l'autre diffèrent entre ces deux comptes, jusqu'à l'OD de l'exercice. Débiteurs, ils sont au même
	 * poste du bilan que OTF produit, ce qui est lu dans le code (`\overview\BalanceSheetLib`) et non dans un article.
	 *
	 * `provisional` dit l'ouverture provisoire, et `opening` le montant, sur le compte, des à-nouveaux que le report
	 * remplacera, NULL quand il n'y en a pas ou qu'ils sont acquis.
	 */
	private static function getCashAccountState(\financialYear\FinancialYear $eFinancialYear, ?array $previous, string $accountLabel, float $part, float $balance, bool $lock): array {

		$hasOpening = $eFinancialYear->hasOpeningBalance();

		$left = $balance;
		$retained = $balance;
		$recalculated = $balance;
		// Ce que lèguent les exercices précédents, à reporter dans un suivant, et ce que leurs OD retirent du compte
		$bequeathed = 0.0;
		$removed = 0.0;
		$rests = [];
		$openingReplaced = NULL;

		$provisional = (
			$previous !== NULL and
			$previous['financialYear']->isClosed() === FALSE and
			($hasOpening === FALSE or \journal\OperationLib::isOpeningKept($eFinancialYear, $lock) === FALSE)
		);

		if($provisional) {

			$opening = $hasOpening ? self::getCashAccountOpening($eFinancialYear, $accountLabel, $lock) : 0.0;

			$left = $balance - $opening + $previous['left'];
			$recalculated = $balance - $opening + $previous['recalculated'] - $previous['amount'];
			$retained = $balance - $opening + $previous['retained'] - $previous['amount'];

			if($hasOpening) {
				$retained = min($balance, $retained);
				$openingReplaced = round($opening, 2);
			}

			$bequeathed = $previous['bequeathed'];
			$removed = $previous['amount'] + $previous['removed'];

		} else if($previous !== NULL and $hasOpening) {

			if($previous['financialYear']->isClosed()) {
				$rests = $previous['rests'];
			}

			if($previous['bequeathed'] !== 0.0) {

				$opening = round(self::getCashAccountOpening($eFinancialYear, $accountLabel, $lock), 2);

				if($opening === $previous['left']) {
					$part += $previous['bequeathed'];
				} else {

					$rests[] = [
						'amount' => $previous['bequeathed'],
						'cause' => 'opening',
						'financialYear' => $eFinancialYear,
						'financialYearPrevious' => $previous['financialYear'],
						'opening' => $opening,
						'balance' => $previous['left'],
					];

				}

			}

		}

		$part = round($part, 2);
		$retained = round($retained, 2);
		$amount = min($part, max(0.0, $retained));

		if($amount < $part) {

			$rests[] = [
				'amount' => round($part - $amount, 2),
				'cause' => 'balance',
				'financialYear' => $eFinancialYear,
			];

		}

		$short = max(0.0, $amount - $recalculated);

		return [
			'financialYear' => $eFinancialYear,
			'amount' => $amount,
			'credited' => round(min($short, max(0.0, $removed + min(0.0, $amount))), 2),
			'rests' => $rests,
			'left' => round($left, 2),
			'recalculated' => $recalculated,
			'retained' => $retained,
			'bequeathed' => round($amount + $bequeathed, 2),
			'removed' => $removed,
			'provisional' => $provisional,
			'opening' => $openingReplaced,
		];

	}

	/**
	 * Les à-nouveaux d'un exercice sur un compte exact : ceux que l'ouverture a calculés s'il y en a, sans les lignes
	 * de bilan saisies au premier jour ni les extournes de la clôture, qui portent la même lettre de hash, et tous
	 * ceux d'`applyOpening()` sinon, reprise de FEC ou saisie.
	 */
	private static function getCashAccountOpening(\financialYear\FinancialYear $eFinancialYear, string $accountLabel, bool $lock): float {

		$getModel = function(bool $isCalculated) use ($eFinancialYear, $lock): \journal\OperationModel {

			$mOperation = \journal\Operation::model()->whereFinancialYear($eFinancialYear);

			if($isCalculated) {
				$mOperation
					->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_RETAINED)
					->whereIsOpening(TRUE);
			} else {
				\journal\OperationLib::applyOpening($mOperation, $eFinancialYear);
			}

			if($lock) {
				$mOperation->option('for-update');
			}

			return $mOperation;

		};

		$isCalculated = $getModel(TRUE)->exists();

		return $getModel($isCalculated)
			->whereAccountLabel($accountLabel)
			->getValue(new \Sql('COALESCE(SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount)), 0)', 'float'));

	}

	/**
	 * Les soldes d'un compte exact dans des exercices, un préfixe lirait le compte d'un autre cahier qui le prolonge.
	 *
	 * @return array<int, float> Par id d'exercice, sans ceux qui n'ont pas d'écriture
	 */
	private static function getCashAccountBalances(\journal\OperationModel $mOperation, \Collection $cFinancialYear, string $accountLabel, bool $lock): array {

		$mOperation
			->select([
				'financialYear',
				'balance' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float'),
			])
			->whereFinancialYear('IN', $cFinancialYear->getIds())
			->whereAccountLabel($accountLabel)
			->group('financialYear');

		if($lock) {
			$mOperation->option('for-update');
		}

		$balances = [];

		foreach($mOperation->getCollection() as $eOperation) {
			$balances[$eOperation['financialYear']['id']] = $eOperation['balance'];
		}

		return $balances;

	}

	/**
	 * Le compte de caisse de chaque cahier que la clôture de `$eFinancialYear` compare au grand livre
	 * (`\financialYear\ClosingLib::getCashLedgerAccounts()`), par id de cahier. `$cRegister` est la liste de tous les
	 * cahiers, désactivés compris (`getAll()`). Un cahier hors d'un compte de caisse n'y est pas, ni un cahier dont le
	 * solde initial est daté après la fin de l'exercice, qui n'existait pas encore.
	 *
	 * `register` est le solde du cahier au dernier jour de l'exercice tel que la comptabilité peut le connaître : son solde
	 * initial, corrections comprises, et ses opérations validées et importées jusqu'à ce jour. Une opération validée qui
	 * attend son import n'y est pas : le point cash de la clôture la réclame déjà, et bloque (décidé le 2026-12-15).
	 *
	 * `part` est NULL quand le cahier est seul à tenir son compte : le solde du compte est alors le sien. Sur un compte
	 * partagé (`isCashAccountShared()`), le solde du compte additionne plusieurs cahiers, et `part` est ce qui revient à
	 * celui-ci au grand livre à la fin de l'exercice : son solde initial, corrections comprises, et ses opérations écrites
	 * en comptabilité dans cet exercice et les précédents, reconnues au hash que l'import pose sur chacune
	 * (`Cash.accountingHash`). Les exercices au livre des recettes en sont : l'import y écrit aussi la caisse sur le compte
	 * du cahier, et leur solde passe au bilan d'ouverture qui suit, comme celui d'un exercice clos passe aux à-nouveaux.
	 * Le solde initial n'est jamais importé : il est compté tel que le cahier le tient, faute de pouvoir distinguer sa part
	 * dans les à-nouveaux d'un compte partagé.
	 *
	 * Tout se lit en une requête par nature, quel que soit le nombre de cahiers. Le partage d'un compte se juge donc ici
	 * sur ces lectures, par la règle d'`isCashAccountShared()` : un autre cahier le tient, ou y a importé une opération
	 * dans quelque exercice que ce soit.
	 *
	 * Une pièce commune à deux cahiers, que seule une reprise de cabinet jouée sur les deux peut faire
	 * (`FecReplayLib::replay()`), revient au cahier du plus petit id : l'autre ne la compte pas dans sa part, et le premier
	 * peut paraître seul sur son compte.
	 *
	 * @return array<int, array{accountLabel: string, register: float, part: ?float}>
	 */
	public static function getCashAccountParts(\Collection $cRegister, \financialYear\FinancialYear $eFinancialYear): array {

		$endDate = $eFinancialYear['endDate'];

		$cRegisterCash = $cRegister->find(fn(Register $eRegister) => Register::isCashAccountNumber($eRegister['accountNumber']));

		if($cRegisterCash->empty()) {
			return [];
		}

		$initials = CashLib::getInitialAmountByRegisters($cRegisterCash, $endDate);

		if($initials === []) {
			return [];
		}

		$cCashImported = Cash::model()
			->select([
				'register',
				'amount' => CashLib::getSignedSum(),
			])
			->whereRegister('IN', array_keys($initials))
			->whereStatus(Cash::VALID)
			->whereDate('<=', $endDate)
			->where('accountingHash IS NOT NULL')
			->group('register')
			->getCollection();

		$imported = [];

		foreach($cCashImported as $eCash) {
			$imported[$eCash['register']['id']] = $eCash['amount'];
		}

		// Les cahiers par compte, désactivés compris
		$registersByAccount = [];

		foreach($cRegisterCash as $eRegister) {
			$registersByAccount[\account\AccountLabelLib::pad($eRegister['accountNumber'])][] = $eRegister['id'];
		}

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		$balances = self::getCashAccountBalancesByRegister($cFinancialYear, array_map(strval(...), array_keys($registersByAccount)));
		$financialYears = $cFinancialYear->find(fn($eFinancialYearChain) => $eFinancialYearChain['endDate'] <= $endDate)->getIds();

		$parts = [];

		foreach($registersByAccount as $accountLabel => $registers) {

			$accountBalances = $balances[$accountLabel] ?? [];

			foreach($registers as $register) {

				if(isset($initials[$register]) === FALSE) {
					continue;
				}

				$isShared = (count($registers) > 1 or array_diff(array_keys($accountBalances), [$register]) !== []);

				// Un cahier sans opération importée n'a de ligne dans aucune des deux sommes groupées
				$parts[$register] = [
					'accountLabel' => (string)$accountLabel,
					'register' => round($initials[$register] + ($imported[$register] ?? 0.0), 2),
					'part' => $isShared ?
						round($initials[$register] + array_sum(array_intersect_key($accountBalances[$register] ?? [], array_flip($financialYears))), 2) :
						NULL,
				];

			}

		}

		return $parts;

	}

	/**
	 * Ce que chaque cahier a laissé sur des comptes exacts par ses opérations importées, dans des exercices. Le cahier
	 * d'une écriture se lit au hash que l'import a posé sur l'opération, par une sous-requête et non une jointure : une
	 * pièce reprise d'un cabinet peut servir à plusieurs opérations (`FecReplayLib::replay()`), et compterait autant de fois.
	 *
	 * @return array<string, array<int, array<int, float>>> Par compte, par id de cahier, par id d'exercice
	 */
	private static function getCashAccountBalancesByRegister(\Collection $cFinancialYear, array $accountLabels): array {

		$registerSql = new CashModel()
			->select(['register' => new \Sql('MIN(register)', 'int')])
			->whereAccountingHash(new \Sql('m1.hash'))
			->getSql();

		// L'index (financialYear, accountLabel) sert cette lecture, mais elle prend tous les exercices : quand la caisse fait
		// une grande part des écritures, l'optimiseur lui préfère la table entière
		$cOperation = \journal\Operation::model()
			->select([
				'accountLabel', 'financialYear',
				'registerId' => new \Sql((string)$registerSql, 'int'),
				'balance' => new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float'),
			])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereAccountLabel('IN', $accountLabels)
			->group(['accountLabel', 'financialYear', 'registerId'])
			->having('registerId IS NOT NULL')
			->getCollection();

		$balances = [];

		foreach($cOperation as $eOperation) {
			$balances[$eOperation['accountLabel']][$eOperation['registerId']][$eOperation['financialYear']['id']] = $eOperation['balance'];
		}

		return $balances;

	}

	/**
	 * Reporte sur le nouveau compte du cahier sa part sur le compte de caisse qu'il quitte (`getCashAccountTransfers()`),
	 * par une OD dans chaque exercice ouvert en comptabilité complète où le montant à reporter n'est pas nul (décision
	 * du 23/11). Le 53 garde le reste, solde initial et écritures saisies à la main compris, et reste à l'autre cahier
	 * qui le tient. $isInitialAsked reporte aussi le solde initial (`getInitialAmounts()`), par une OD à part, dont le
	 * retrait laisse celle de la part (décision du 24/11). Un exercice clos n'est jamais écrit : sa part est comptée
	 * dans l'exercice ouvert dont les à-nouveaux la portent.
	 *
	 * L'OD n'est jamais datée du premier jour d'un exercice : `FinancialYearLib::setHasOpeningBalanceFromOperation()`
	 * y prendrait une écriture d'un journal de bilan pour le bilan d'ouverture, et `acceptOpen()` refuserait ensuite
	 * les vrais à-nouveaux.
	 *
	 * @return list<array{financialYear: int, from: string, to: string, amount: float, hash: ?string, isInitial: bool}> Pour
	 * le journal de sécurité, un exercice dont la part est nulle compris
	 */
	private static function transferCashAccount(Register $e, string $accountNumberLeft, array $cashAccountTransfers, bool $isInitialAsked): array {

		$transfers = [];

		foreach(self::getCashAccountFinancialYears() as $eFinancialYear) {

			['amount' => $amount, 'initial' => $initial] = $cashAccountTransfers[$eFinancialYear['id']];

			$transfers[] = self::createCashAccountTransfer($e, $accountNumberLeft, $eFinancialYear, $amount, isInitial: FALSE);

			if($isInitialAsked and $initial !== 0.0) {
				$transfers[] = self::createCashAccountTransfer($e, $accountNumberLeft, $eFinancialYear, $initial, isInitial: TRUE);
			}

		}

		return $transfers;

	}

	/** @return array{financialYear: int, from: string, to: string, amount: float, hash: ?string, isInitial: bool} */
	private static function createCashAccountTransfer(Register $e, string $accountNumberLeft, \financialYear\FinancialYear $eFinancialYear, float $amount, bool $isInitial): array {

		$accountLabelLeft = \account\AccountLabelLib::pad($accountNumberLeft);
		$accountLabelNew = \account\AccountLabelLib::pad($e['accountNumber']);

		$hash = ($amount === 0.0) ? NULL : \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		if($hash !== NULL) {

			$eJournalCode = \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

			$description = $isInitial ?
				RegisterUi::getInitialTransferDescription($e, $accountLabelLeft, $accountLabelNew) :
				RegisterUi::getCashAccountTransferDescription($e, $accountLabelLeft, $accountLabelNew);

			$date = max(
				min(\Clock::date(), $eFinancialYear['endDate']),
				date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 1 DAY'))
			);

			// Le montant quitte l'ancien compte pour le nouveau
			$lines = [
				[$accountNumberLeft, $accountLabelLeft, -$amount],
				[$e['accountNumber'], $accountLabelNew, $amount],
			];

			foreach($lines as [$accountNumber, $accountLabel, $signed]) {

				\journal\OperationLib::createFromValues([
					'financialYear' => $eFinancialYear['id'],
					'date' => $date,
					'paymentDate' => NULL,
					'accountNumber' => $accountNumber,
					'accountLabel' => $accountLabel,
					'journalCode' => $eJournalCode->empty() ? NULL : $eJournalCode['id'],
					'hash' => $hash,
					'description' => $description,
					'type' => ($signed > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
					'amount' => abs($signed),
				]);

			}

		}

		return [
			'financialYear' => $eFinancialYear['id'],
			'from' => $accountLabelLeft,
			'to' => $accountLabelNew,
			'amount' => $amount,
			'hash' => $hash,
			'isInitial' => $isInitial,
		];

	}

	/** Un exercice ouvert de la structure est-il en comptabilité complète, au réel ou en trésorerie ? */
	public static function hasOpenFullAccounting(): bool {

		return \financialYear\FinancialYearLib::getOpenFinancialYears()->contains(fn($eFinancialYear) => $eFinancialYear->isCashReceipts() === FALSE);

	}

	public static function isCashReceipts(): bool {

		return \financialYear\FinancialYearLib::getFinancialYearForDateOrLast(\Clock::date())->isCashReceipts();

	}

	/**
	 * Le régime de l'année où s'écrira ce qui entre au cahier à la date `$date` : celle de sa date d'import, comme
	 * `SuggestionLib::import()`, puisqu'une date déjà validée entre au cahier à la première date ouverte. Une
	 * opération déjà au cahier lit sa propre date (`isCashReceiptsByCash()`).
	 */
	public static function isCashReceiptsByDate(Register $eRegister, string $date): bool {

		return \financialYear\FinancialYearLib::getFinancialYearForDateOrLast($eRegister->getImportDate($date))->isCashReceipts();

	}

	/**
	 * Le régime de l'année d'une opération déjà au cahier : celle de sa propre date, où elle est écrite, même quand le
	 * cahier est validé au-delà (`Cash::acceptCashReceiptsNature()` la lit de même).
	 */
	public static function isCashReceiptsByCash(Cash $eCash): bool {

		return \financialYear\FinancialYearLib::getFinancialYearForDateOrLast($eCash['date'])->isCashReceipts();

	}

	/**
	 * Au livre des recettes, le cahier réactivé ne peut pas choisir un autre compte, puisqu'il ne montre pas le
	 * sien (`Register::isReactivated()`) : celui qu'un autre cahier actif tient ou qu'une écriture emploie se
	 * remplace d'office, deux cahiers actifs ne partageant jamais un compte.
	 */
	private static function isAccountReplaced(Register $e, array $properties): bool {

		if(
			in_array('status', $properties) === FALSE or
			$e['status'] !== Register::ACTIVE or
			self::isCashReceipts() === FALSE
		) {
			return FALSE;
		}

		$e->expects(['hasAccounts', 'accountNumber']);

		return (
			$e['hasAccounts'] and
			$e['accountNumber'] !== NULL and
			(
				self::getActiveByAccountNumber($e['accountNumber'], $e)->notEmpty() or
				self::isAccountNumberUsed($e['accountNumber'], $e)
			)
		);

	}

	/**
	 * Le solde initial ne compte pas : il ouvre le cahier sans en être une opération, comme dans `operations` et dans
	 * le cahier vidable de la remise à zéro (`ResetLib::getRegisters()`).
	 * $lock pour la garde relue dans la transaction qui supprime : sous REPEATABLE READ, une lecture simple rend
	 * l'instantané, alors qu'une validation a pu s'écrire depuis.
	 */
	public static function hasValidated(Register $e, bool $lock = FALSE): bool {

		$mCash = Cash::model()
			->whereRegister($e)
			->whereStatus(Cash::VALID)
			->whereSource('!=', Cash::INITIAL);

		if($lock) {
			$mCash->option('for-update');
		}

		return $mCash->exists();

	}

	/**
	 * Un cahier relié à Stripe tenu sur un compte de caisse peut-il passer en 517 ? Ses opérations déjà
	 * écrites en comptabilité ne l'empêchent pas : le changement reporte leur part sur le nouveau compte
	 * (`transferCashAccount()`), et l'import suivant écrit le compte du cahier.
	 */
	public static function acceptCashAccountChange(Register $e): bool {

		return (
			$e->isStripeLinked() and
			$e->isCashAccountToChange() and
			self::acceptAccounts($e)
		);

	}

	public static function delete(Register $e): void {

		Register::model()->beginTransaction();

			// Register::acceptDelete() a lu le cahier hors de cette transaction. Rien n'est encore écrit : un rollBack()
			// annulerait aussi la transaction de l'appelant
			if(self::hasValidated($e, lock: TRUE)) {
				Register::model()->commit();
				throw new \Exception('Register #'.$e['id'].' holds validated operations and cannot be deleted');
			}

			// Compté avant la suppression, qui emporte les opérations du cahier
			$nCash = Cash::model()->whereRegister($e)->count();

			parent::delete($e);

			CashLib::deleteByRegister($e);

			RegisterMethodLib::deleteByRegisters([$e['id']]);

			$cTransaction = Transaction::model()
				->select(['id'])
				->whereRegister($e)
				->getCollection();

			foreach($cTransaction as $eTransaction) {
				TransactionLib::delete($eTransaction);
			}

			$cImport = Import::model()
				->select(['id'])
				->whereRegister($e)
				->getCollection();

			foreach($cImport as $eImport) {
				ImportLib::delete($eImport);
			}

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_REGISTER_DELETE, ['register' => $e, 'nCash' => $nCash]);

		Register::model()->commit();

	}

	public static function getImportMinimumDate(Register $e): string {

		$e->expects(['createdAt']);

		$eCashInitial = CashLib::getInitialByRegister($e);

		// Un cahier jamais initialisé n'a aucun historique à protéger : la reprise peut remonter
		// aussi loin que la saisie manuelle d'un solde initial l'aurait permis. Le borner à sa date
		// de création lui ferait perdre tout ce qui la précède, sans raison.
		$dates = [$eCashInitial->notEmpty() ? $eCashInitial['date'] : CashUi::getFirstDate()];

		if($e['closedAt'] !== NULL) {
			$dates[] = date('Y-m-d', strtotime($e['closedAt'].' + 1 day'));
		}

		return max($dates);

	}

	/**
	 * Une liaison reprend après la dernière opération validée, et non après la clôture : ce jour-là a pu
	 * être saisi à la main, et ce qu'il porte ne peut plus recevoir de transaction sans être compté deux fois.
	 * Les imports suivants restent bornés par `getImportMinimumDate()` : une transaction arrivée après la
	 * validation de sa journée doit encore y entrer.
	 *
	 * @return array{date: string, dateLastValid: ?string} `dateLastValid` seulement quand elle déplace la borne
	 */
	public static function getLinkMinimumDate(Register $e): array {

		$dateMinimum = self::getImportMinimumDate($e);
		$dateLastValid = CashLib::getLastValidDate($e);

		if($dateLastValid === NULL or $dateLastValid < $dateMinimum) {
			return ['date' => $dateMinimum, 'dateLastValid' => NULL];
		}

		return [
			'date' => date('Y-m-d', strtotime($dateLastValid.' + 1 day')),
			'dateLastValid' => $dateLastValid,
		];

	}

	public static function isLinkable(array $bound): bool {

		return ($bound['date'] <= \Clock::date());

	}

	public static function acceptLinkDate(Register $e, string $fromDate): bool {

		return (
			$fromDate >= self::getLinkMinimumDate($e)['date'] and
			$fromDate <= \Clock::date()
		);

	}

	/**
	 * La reprise d'un cahier sur le compte de son partenaire : un cahier jamais ouvert part par défaut de son premier
	 * paiement, où le solde à recevoir est nul, ou de sa première vente à rapprocher si elle est plus récente, un
	 * cahier ouvert de sa date d'ouverture.
	 *
	 * Le solde est celui du partenaire à la date choisie, plus les opérations du cahier depuis. NULL si le compte ne
	 * répond pas, ou s'il n'est déclaré par aucun package.
	 *
	 * @param $fromDate La date choisie par l'utilisateur, NULL pour obtenir celle à proposer
	 * @return array{date: string, dateMinimum: string, dateLastValid: ?string, dateFirst: ?string, isOpen: bool, balance: ?float, isReliable: bool, isLinkable: bool}
	 */
	public static function getPartnerReprise(Register $e, string $partner, ?string $fromDate): array {

		$bound = self::getLinkMinimumDate($e);
		['date' => $dateMinimum, 'dateLastValid' => $dateLastValid] = $bound;
		$isOpen = CashLib::getInitialByRegister($e)->notEmpty();

		if(self::isLinkable($bound) === FALSE) {
			return self::getRepriseNotLinkable($bound, $isOpen);
		}

		try {
			$dateFirst = PartnerLib::getFirstDate($e, $dateMinimum, $partner);
		} catch(PartnerException) {
			$dateFirst = NULL;
		}

		if(
			$fromDate !== NULL and
			$fromDate >= $dateMinimum and
			$fromDate <= \Clock::date()
		) {
			$date = $fromDate;
		} else if($isOpen) {
			$date = $dateMinimum;
		} else {
			$date = PartnerLib::proposeDate($e, $dateMinimum, $dateFirst, $partner);
		}

		try {
			['balance' => $balance, 'isReliable' => $isReliable] = PartnerLib::getBalanceAt($e, $date, $partner);
			$balance = round($balance + self::getBalanceFrom($e, $date), 2);
		} catch(PartnerException) {
			$balance = NULL;
			$isReliable = TRUE;
		}

		return [
			'date' => $date,
			'dateMinimum' => $dateMinimum,
			'dateLastValid' => $dateLastValid,
			'dateFirst' => $dateFirst,
			'isOpen' => $isOpen,
			'balance' => $balance,
			'isReliable' => $isReliable,
			'isLinkable' => TRUE,
		];

	}

	/**
	 * La date proposée à un cahier jamais ouvert : pas avant la première vente qu'il pourrait rapprocher
	 * (décidé le 21/09). Une transaction antérieure resterait en attente sans candidate et bloquerait la
	 * clôture de son mois ; sans aucune vente, le cahier part du jour. C'est la règle de SumUp
	 * (`\sumup\CashPartnerLib::proposeDate()`) et celle d'une installation sans prestataire déclaré.
	 */
	public static function getPartnerProposedDate(Register $e, string $partner, string $dateMinimum, ?string $dateFirst): string {

		$datePayment = TransactionLib::getFirstReconciliableDate($e['paymentMethod'], $partner, $dateMinimum);

		if($datePayment === NULL) {
			return \Clock::date();
		}

		return max($datePayment, $dateFirst ?? $datePayment);

	}

	private static function getRepriseNotLinkable(array $bound, bool $isOpen): array {

		return [
			'date' => $bound['date'],
			'dateMinimum' => $bound['date'],
			'dateLastValid' => $bound['dateLastValid'],
			'dateFirst' => NULL,
			'isOpen' => $isOpen,
			'balance' => NULL,
			'isReliable' => TRUE,
			'isLinkable' => FALSE,
		];

	}

	/**
	 * Le cahier peut-il être relié tel quel ?
	 *
	 * Un cahier déjà ouvert doit présenter le solde de son compte à la date de reprise : sinon les
	 * deux resteraient décalés pour toujours, l'import n'apportant que les mouvements postérieurs.
	 * Le bon geste est alors de repartir d'un cahier neuf, qui s'ouvrira sur le solde du compte.
	 *
	 * Un cahier jamais utilisé n'a rien à comparer, il s'ouvre sur ce solde.
	 * Un compte injoignable non plus : mieux vaut laisser la liaison se faire que la refuser sur une
	 * panne réseau, l'écart se verrait de toute façon au premier import.
	 */
	public static function acceptLinkBalance(array $reprise, float $balanceRegister): bool {

		return (
			self::hasLinkBalanceGap($reprise, $balanceRegister) === FALSE or
			$reprise['isReliable'] === FALSE
		);

	}

	public static function getLinkInitialAmount(array $reprise): ?float {

		if(
			$reprise['isOpen'] === FALSE and
			$reprise['balance'] !== NULL and
			$reprise['isReliable']
		) {
			return max(0.0, $reprise['balance']);
		} else {
			return NULL;
		}

	}

	public static function hasLinkBalanceGap(array $reprise, float $balanceRegister): bool {

		return (
			$reprise['isOpen'] and
			$reprise['balance'] !== NULL and
			abs($reprise['balance'] - $balanceRegister) >= 0.01
		);

	}

	public static function getBalanceFrom(Register $e, string $fromDate): float {

		return (float)Cash::model()
			->whereRegister($e)
			->whereStatus(Cash::VALID)
			->whereDate('>=', $fromDate)
			->getValue(new \Sql('IFNULL(SUM(IF(type = "'.Cash::DEBIT.'", -1, 1) * amountIncludingVat), 0)', 'float'));

	}

	/**
	 * Ce que le cahier doit au compte du partenaire (Stripe ou SumUp) et ne rend pas, NULL tant
	 * qu'aucun solde n'a été relevé.
	 *
	 * Le cahier, brouillard compris, vaut le solde du compte à la fin de la dernière fenêtre
	 * importée — c'est le même argent, constaté des deux côtés. Deux termes s'y ajoutent avant de
	 * conclure à un écart : les transactions encore en attente, qui ont bougé le compte sans avoir
	 * pu entrer au cahier, et leurs frais, qui ne sont écrits qu'au moment du rapprochement (chez
	 * SumUp, la retenue est portée par le versement, et sort avec lui). Ce qui
	 * reste après ces deux-là n'est signalé par rien d'autre : un versement que l'import n'a jamais
	 * vu, une charge qu'il n'a pas su écrire.
	 *
	 * @return array{balance: float, journal: float, waiting: float, gap: float, isGap: bool}
	 */
	public static function getPartnerGap(Register $e, Import $eImport): ?array {

		$balance = $eImport['result']['balance'] ?? NULL;

		if($balance === NULL) {
			return NULL;
		}

		$journal = (float)Cash::model()
			->whereRegister($e)
			->whereStatus('!=', Cash::DELETED)
			->getValue(new \Sql('IFNULL(SUM(IF(type = "'.Cash::DEBIT.'", -1, 1) * amountIncludingVat), 0)', 'float'));

		$waiting = (float)Transaction::model()
			->whereRegister($e)
			->whereStatus(Transaction::WAITING)
			->getValue(new \Sql('IFNULL(SUM(IF(type = "'.Transaction::DEBIT.'", -1, 1) * amount - IFNULL(fee, 0)), 0)', 'float'));

		$gap = round($balance - $journal - $waiting, 2);

		// En deçà de `CashSetting::STRIPE_GAP_TOLERANCE`, le cahier est conforme au compte : la clôture, la tuile et la
		// rangée de la synchronisation en jugent par `isGap`
		return [
			'balance' => (float)$balance,
			'journal' => $journal,
			'waiting' => $waiting,
			'gap' => $gap,
			'isGap' => (abs($gap) >= CashSetting::STRIPE_GAP_TOLERANCE),
		];

	}

	/**
	 * Le cahier présente-t-il un écart avec son compte Stripe ?
	 *
	 * La clôture s'y refuse : elle fige un solde dont on sait déjà qu'il est faux, et une période
	 * close n'accepte plus l'écriture qui le comblerait — le mouvement manquant n'aurait donc jamais
	 * sa place. L'écran le dit avant, cette méthode le redit au moment du geste : le POST est
	 * contournable, et l'écart peut aussi être apparu entre l'affichage et le clic.
	 *
	 * Le dernier import est relu ici plutôt que reçu : la page de clôture ne le charge pas, et lui
	 * demander de le faire pour un contrôle imposerait ce chargement à tous ses appelants.
	 *
	 * Sans solde relevé — compte injoignable, synchronisation échouée — il n'y a rien à comparer, et
	 * l'écart ne retient pas la clôture : l'inverse enfermerait le cahier sur une panne qui ne lui doit
	 * rien. Elle reste bornée au dernier import réussi (`isImportBehind()`) : une journée que l'import
	 * n'a pas lue serait perdue, aucun import ne repartant avant la clôture.
	 *
	 * Un cahier délié est dans le même cas, et il faut y regarder de plus près parce que le chemin est
	 * banal : déconnecter son compte Stripe délie le cahier sans le désactiver
	 * (`StripeLib::delete()`), qui reste donc clôturable. Son dernier solde relevé date
	 * d'avant la déconnexion et rien ne le rafraîchira ; le retenir dessus l'enfermerait pour de bon,
	 * la régularisation lui étant fermée pour la même raison (`Register::acceptRegularize()`).
	 * L'écran ne voyait de toute façon pas ce blocage, la page ne posant `stripeGap` que sur un
	 * cahier relié : le bouton restait actif et l'échec tombait au clic.
	 */
	public static function hasStripeGap(Register $e): bool {

		if($e->requireStripe() === FALSE or $e->isStripeUnlinked()) {
			return FALSE;
		}

		$gap = self::getPartnerGap($e, ImportLib::getLastAttempt($e, Import::STRIPE));

		return ($gap !== NULL and $gap['isGap']);

	}

	/**
	 * Une clôture au-delà du dernier import réussi enfermerait les transactions de l'intervalle :
	 * l'import suivant repart au lendemain de la clôture (`getImportMinimumDate()`), et pendant une
	 * révocation rien n'arrive qui retiendrait la clôture. Une journée close avant que l'import du
	 * lendemain ne l'ait lue perd ainsi ses derniers paiements.
	 */
	public static function isImportBehind(Register $e, string $date): bool {

		$partner = $e->getPartner();

		if($partner === NULL) {
			return FALSE;
		}

		$eImportLast = ImportLib::getLastImport($e, $partner);

		return ($eImportLast->empty() or $date >= substr($eImportLast['endDate'], 0, 10));

	}

	/**
	 * L'écart qu'il ne reste plus qu'à régulariser à la main, NULL quand ce n'est pas le cas.
	 *
	 * Le blocage de la clôture doit avoir une issue, sans quoi un cahier Stripe en écart serait
	 * enfermé pour toujours : il n'accepte aucune saisie libre, et « Constater un écart de caisse »
	 * ne lui est pas offert. La régularisation est cette issue, et c'est la dernière : elle ne
	 * s'ouvre qu'une fois épuisé tout ce qui pouvait faire retomber le cahier sur le bon solde,
	 * autrement l'utilisateur écrirait une opération là où un geste juste existait.
	 *
	 * Ce qui la retient, et ce qui ne la retient pas :
	 * - un versement bancaire non rattaché la retient. L'intégrer écrit un débit au cahier et
	 *   résorbe l'écart pour de bon, c'est le motif le plus fréquent ;
	 * - une synchronisation en échec la retient. L'écart n'est alors que la conséquence de la panne,
	 *   et le solde relevé date d'avant elle ;
	 * - une transaction en attente ne la retient pas. Son rapprochement écrit la vente au brut puis
	 *   ses frais en débit (`TransactionLib::createFee()`), soit exactement le net que `waiting`
	 *   comptait déjà : l'écart ne bouge pas d'un centime. Une transaction en attente n'a donc
	 *   jamais été la cause d'un écart, et la faire attendre ici n'ouvrirait jamais l'issue.
	 *
	 * Le sens vient de l'écart, jamais d'un choix : `gap` vaut `balance - journal - waiting`, donc un
	 * gap négatif dit que le cahier porte plus que le compte, et c'est un débit qui l'en soulage.
	 *
	 * @return array{amount: float, type: string, balance: float, journal: float}
	 */
	public static function getRegularization(Register $e, ?array $gap, Import $eImportLast, int $cashflows): ?array {

		// L'écart se lit sur le dernier import : un cahier jamais importé n'a ni écart ni statut d'import à lire
		if(
			$e->acceptRegularize() === FALSE or
			$gap === NULL or
			$cashflows > 0 or
			$eImportLast['status'] === Import::ERROR or
			abs($gap['gap']) < CashSetting::STRIPE_GAP_TOLERANCE
		) {
			return NULL;
		}

		return [
			'amount' => abs($gap['gap']),
			'type' => ($gap['gap'] < 0) ? Cash::DEBIT : Cash::CREDIT,
			'balance' => $gap['balance'],
			'journal' => round($gap['journal'] + $gap['waiting'], 2),
		];

	}

	/**
	 * La même question, pour un appelant qui n'a rien préparé.
	 *
	 * L'écran du cahier tient déjà les trois termes et passe par `getRegularization()` ; le panneau
	 * et l'action qui écrit, eux, n'ont que le cahier, et doivent de toute façon reposer la question
	 * sur l'état du moment plutôt que sur ce qu'affichait la page.
	 */
	public static function loadRegularization(Register $e): ?array {

		if($e->acceptRegularize() === FALSE) {
			return NULL;
		}

		$eImportLast = ImportLib::getLastAttempt($e, Import::STRIPE);

		$cashflows = SuggestionLib::getForCashflowWithoutCash($e, CashLib::getInitialByRegister($e)['date'])->count();

		return self::getRegularization($e, self::getPartnerGap($e, $eImportLast), $eImportLast, $cashflows);

	}

	/**
	 * La règle commune aux piles du résumé : une liste courte se déplie sans attendre un clic.
	 *
	 * Replier quelques lignes fait payer un aller-retour pour découvrir un travail d'une minute,
	 * et ne rend la place de personne. Les piles qui ont en plus une raison d'ouvrir plus longue
	 * (un total qui comble l'écart annoncé) la posent par-dessus.
	 */
	public static function isSummaryStackOpen(int $count): bool {

		return ($count > 0 and $count < CashSetting::SUMMARY_OPEN_LIMIT);

	}

	/**
	 * Relie le cahier au compte de la structure chez le partenaire, qui borne ce que le cahier reçoit à `$fromDate`,
	 * puis importe aussitôt. Le partenaire est celui du mode du cahier (`Register::acceptLinkPartner()`), jamais celui
	 * d'une entrée.
	 *
	 * Seul SumUp garde la date de reprise sur le cahier : ses versements sont lus bien avant elle, et elle seule dit
	 * lesquels entrent au cahier (`\sumup\CashPartnerLib::importMovements()`). `unlink()` l'efface avec le compte.
	 */
	public static function link(Register $e, string $partner, string $fromDate, Cash $eCashInitial = new Cash()): Import {

		$e[self::getLinkProperty($partner)] = PartnerLib::getAccountId(\structure\Structure::getConnected(), $partner) ?? throw new \NotExpectedAction('No '.$partner.' account to link');

		$properties = [self::getLinkProperty($partner)];

		if($partner === Import::SUMUP) {
			$e['sumupFromDate'] = $fromDate;
			$properties[] = 'sumupFromDate';
		}

		self::update($e, $properties);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_REGISTER_LINK, ['register' => $e, 'partner' => $partner]);

		if($eCashInitial->notEmpty()) {
			CashLib::create($eCashInitial);
		}

		return TransactionLib::importFrom($e, $partner, fromDate: $fromDate.' 00:00:00');

	}

	public static function unlink(Register $e, string $partner): void {

		$e[self::getLinkProperty($partner)] = NULL;

		$properties = [self::getLinkProperty($partner)];

		if($partner === Import::SUMUP) {
			$e['sumupFromDate'] = NULL;
			$properties[] = 'sumupFromDate';
		}

		self::update($e, $properties);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_REGISTER_UNLINK, ['register' => $e, 'partner' => $partner]);

	}

	// La colonne du cahier qui porte l'identifiant du compte du partenaire
	private static function getLinkProperty(string $partner): string {

		return match($partner) {
			Import::STRIPE => 'stripe',
			Import::SUMUP => 'sumup',
		};

	}

	/**
	 * Refuse une validation au $date que l'écran ne propose pas : il ne propose que la date de validation d'un mois
	 * (`CashLib::acceptCloseDate()`), et une autre vient d'un envoi forgé. Une date que la validation couvre déjà
	 * passe : c'est le second de deux envois concurrents, que `close()` ne journalise pas.
	 */
	public static function checkCloseDate(Register $e, string $date): void {

		if(
			$e->isClosedByDate($date) === FALSE and
			CashLib::acceptCloseDate($e, $date) === FALSE
		) {
			throw new \NotExpectedAction('Register #'.$e['id'].' does not close on '.$date);
		}

	}

	/**
	 * Les refus d'une validation au $date, que `register:doClose` et `importAndClose()` posent de la même façon : des
	 * transactions encore en attente, un solde qui passe sous zéro, un import du partenaire en retard, un écart avec
	 * le compte Stripe.
	 */
	public static function checkClose(Register $e, string $date): void {

		if(TransactionLib::countWaitingUntil($e, $date) > 0) {
			throw new \FailAction('cash\Register::closeTransactionWaiting', [$e]);
		}

		if(
			$e->isBalanceNegativeBlocking($date) and
			CashLib::isBalanceNegativeUntil($e, $date)
		) {
			$e['accountChangeable'] = self::acceptCashAccountChange($e);
			$e['hasOpenFullAccounting'] = self::hasOpenFullAccounting();
			throw new \FailAction('cash\Register::closeBalanceNegative', [$e]);
		}

		if(self::isImportBehind($e, $date)) {
			throw new \FailAction('cash\Register::closeImportBehind', [$e]);
		}

		if(self::hasStripeGap($e)) {
			throw new \FailAction('cash\Register::closeStripeGap', [$e]);
		}

	}

	/**
	 * Importe ce que la validation au $date laisserait derrière elle (`SuggestionLib::getUntilClose()`), puis valide.
	 *
	 * Les deux gestes passent dans une seule transaction : les refus de la validation se lisent après l'import,
	 * qui peut faire passer la caisse sous zéro, et un refus défait l'import. Une facture électronique ne s'importe
	 * pas ici, son import pouvant demander la TVA de l'exercice : « Tout importer dans le cahier » la laisse aussi.
	 */
	public static function importAndClose(Register $e, string $date): int {

		Cash::model()->beginTransaction();

		try {

			// Deux gestes qui se chevauchent (double clic, deux onglets, deux comptables) liraient les mêmes suggestions et
			// écriraient deux lignes pour un même règlement. Le cahier se relit donc en for-update : les gestes s'y
			// sérialisent, et le second ne trouve plus rien à importer. L'état qui garde le geste, lu par la page hors de
			// cette transaction, se relit avec lui (cas-vus, « Une garde d'état se relit sous verrou dans la transaction »)
			$e = self::lock($e);

			if(
				$e->acceptImport() === FALSE or
				$e->acceptClose() === FALSE or
				$e->isLinked()
			) {
				throw new \NotExpectedAction('Register #'.$e['id'].' does not accept import and close');
			}

			// Le geste qui attendait le verrou trouve la période validée par celui qui le tenait : il n'a plus rien à
			// faire, et ne journalise pas une validation qui n'a pas eu lieu
			if($e->isClosedByDate($date)) {
				Cash::model()->commit();
				return 0;
			}

			// Avant l'import : une date refusée n'importe rien
			self::checkCloseDate($e, $date);

			$startDate = CashLib::getInitialByRegister($e)['date'];

			$cSuggestion = SuggestionLib::getUntilClose(SuggestionLib::getAllForRegister($e, $startDate), $date);

			if($cSuggestion->contains(fn($eSuggestion) => $eSuggestion['source'] === Cash::INVOICING)) {
				throw new \NotExpectedAction('Register #'.$e['id'].' has electronic invoices to import before '.$date);
			}

			$fw = new \FailWatch();

			SuggestionLib::importCollection($e, $cSuggestion);

			$fw->validate();

			self::checkClose($e, $date);

			$validated = self::close($e, $date);

			Cash::model()->commit();

		} catch(\Throwable $exception) {

			Cash::model()->rollBack();

			throw $exception;

		}

		return $validated;

	}

	/**
	 * Rend le nombre d'opérations du brouillard que la clôture a validées.
	 *
	 * Le journal de sécurité ne dit une validation que si elle a avancé `closedAt` : une date que la clôture couvre
	 * déjà (un envoi forgé, l'écran n'en propose jamais) ou le second de deux envois concurrents ne journalise rien.
	 */
	public static function close(Register $e, string $date): int {

		$nCash = CashLib::validateUntilDate($e, $date);

		$affected = Register::model()
			->where('closedAt', '<', $date)
			->update($e, [
				'closedAt' => $date
			]);

		if($affected > 0) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_REGISTER_CLOSE, ['register' => $e, 'to' => $date]);
		}

		return $nCash;

	}

	public static function computeBalanceForDate(Register $eRegister, string $date): void {

		if(empty($date)) {
			return;
		}

		$cCashWaiting = \cash\CashLib::getByRegister($eRegister)[\cash\Cash::DRAFT] ?? new \Collection();

		$cCashWaiting->sort('date');

		$balance = $eRegister['balance'];

		foreach($cCashWaiting as $eCashWaiting) {
			if($eCashWaiting['date'] <= $date) {
				$balance += $eCashWaiting['amountIncludingVat'] * ($eCashWaiting['type'] === Cash::DEBIT ? -1 : 1);
			}
		}

		$eRegister['balance'] = $balance;

	}

}
?>
