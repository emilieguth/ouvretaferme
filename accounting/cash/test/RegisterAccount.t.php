<?php
namespace cash;

/**
 * Le compte d'un cahier de caisse lui appartient : il le reçoit libre à sa création, aucun autre cahier
 * actif ne le partage, et une écriture saisie à la main n'y entre pas (chantier cahier-compte, bout 1,
 * règles R1 à R23 au réel).
 *
 * Deux cahiers sur un même compte confondent leurs soldes, et une écriture saisie au journal sur le compte
 * d'un cahier y fait un solde que le cahier ne connaît pas. Les refus sont posés par `build()`
 * (`Register::properties()`, `Operation::properties()`), que le web et l'API empruntent l'un comme l'autre.
 *
 * Les cahiers et les écritures sont ceux de la méthode, dans sa transaction. Les numéros attendus se
 * calculent depuis la base plutôt que de s'écrire en dur : la structure du décor peut déjà tenir des
 * cahiers sur `531`.
 *
 * Lancement : dev/test package=cash file=RegisterAccount
 */
class RegisterAccountTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function setUp(): void {

		parent::setUp();

		// Le compte d'un cahier se crée au plan au nom de qui crée le cahier
		$this->setAdminOnline();

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

	}

	/**
	 * Le régime de l'exercice en cours, posé sans `build()` : le formulaire de l'exercice refuse de changer
	 * le régime d'un exercice qui porte des écritures, et c'est pourtant l'état que le cas éprouve.
	 */
	private function setRegime(string $accountingMode): void {

		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2026'), ['accountingMode' => $accountingMode]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Un cahier actif sur ce compte, créé par le Lib sans `build()` : c'est l'état que le produit refuse
	 * désormais de fabriquer, et celui que portent les cahiers créés avant la règle.
	 */
	private function createRegisterOn(string $accountNumber): Register {

		$eRegister = new Register([
			'paymentMethod' => $this->getMethod(),
			'hasAccounts' => TRUE,
			'accountNumber' => $accountNumber,
			'bankAccountNumber' => self::ACCOUNT_REGISTER_BANK,
		]);

		RegisterLib::create($eRegister);

		return RegisterLib::getById($eRegister['id']);

	}

	private function setStatus(Register $eRegister, string $status): Register {

		$eRegister['status'] = $status;

		RegisterLib::update($eRegister, ['status']);

		return RegisterLib::getById($eRegister['id']);

	}

	/**
	 * Le hash d'un groupe saisi, sous la lettre que le cahier et la saisie posent (`JournalSetting::HASH_LETTER_WRITE`).
	 * Un uniqid() finit par un chiffre hexadécimal, et une fois sur seize par `d`, la lettre des charges et produits constatés
	 * d'avance de la clôture : le groupe passe alors pour écrit par la clôture et refuse d'être réécrit.
	 */
	private function newHash(): string {
		return \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
	}

	/** Une écriture saisie sans cahier sur ce compte, dans l'exercice en cours. */
	private function createOperationOn(string $accountNumber, string $hash = ''): \journal\Operation {

		$eFinancialYear = $this->financialYearByYear('2026');

		$eOperation = new \journal\Operation([
			'accountNumber' => \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS,
			'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'Décor du compte de cahier',
			'document' => NULL,
			'documentDate' => NULL,
			'amount' => 10.0,
			'type' => \journal\Operation::DEBIT,
			'financialYear' => $eFinancialYear,
			'hash' => $hash !== '' ? $hash : $this->newHash(),
		]);

		// Sans build() : une saisie se construit en pièce entière (`OperationLib::prepareOperations()`), et le
		// décor pose aussi des écritures sur le compte d'un cahier, celles que le cahier écrit lui-même
		\journal\OperationLib::create($eOperation);

		return $eOperation;

	}

	/** Les propriétés de la création, comme le formulaire les poste. */
	private function buildCreate(string $accountNumber): array {

		$eRegister = new Register();

		$fw = new \FailWatch();

		$eRegister->build(['paymentMethod', 'hasAccounts', 'accountNumber'], [
			'paymentMethod' => $this->getMethod()['id'],
			'hasAccounts' => TRUE,
			'accountNumber' => $accountNumber,
		], new \PropertyList('create'));

		return [$eRegister, $fw];

	}

	private function buildStatus(Register $eRegister, string $status): \FailWatch {

		$fw = new \FailWatch();

		$eRegister->build(['status'], ['status' => $status], new \PropertyList('update'));

		return $fw;

	}

	private function buildEntry(string $accountLabel, string $hash, ?string $origin = 'entry'): \FailWatch {

		$eOperation = new \journal\Operation([
			'financialYear' => \financialYear\FinancialYearLib::getById($this->financialYearByYear('2026')['id']),
			'hash' => $hash,
		]);

		$fw = new \FailWatch();

		$eOperation->build(['accountLabel'], ['accountLabel' => $accountLabel], new \PropertyList(origin: $origin));

		return $fw;

	}

	public function testTheClassFollowsThePaymentMethod(): void {

		foreach([
			\payment\MethodLib::CASH => \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS,
			\payment\MethodLib::CHECK => \account\AccountSetting::CHECK_TO_COLLECT_CLASS,
			\payment\MethodLib::CARD => \account\AccountSetting::CARD_TO_COLLECT_CLASS,
			\payment\MethodLib::SUMUP_CARD => \account\AccountSetting::CARD_TO_COLLECT_CLASS,
			\payment\MethodLib::ONLINE_CARD => \account\AccountSetting::PAYMENT_INSTITUTION_ACCOUNT_CLASS,
		] as $fqn => $class) {
			$this->assertEquals($class, RegisterLib::getAccountClass(new \payment\Method(['fqn' => $fqn])), $fqn);
		}

		$this->assertEquals(\account\AccountSetting::CASH_SUB_ACCOUNT_CLASS, RegisterLib::getAccountClass($this->getMethod()), 'un mode créé par la structure prend la caisse');

	}

	public function testTheFreeAccountSkipsHeldAndUsedAccounts(): void {

		$accountNumberFirst = RegisterLib::getAccountNumberFree('531', new Register());

		$this->assertEquals(\account\AccountLabelLib::ACCOUNT_LABEL_SIZE, mb_strlen($accountNumberFirst), 'sur huit chiffres');
		$this->assertTrue(str_starts_with($accountNumberFirst, '531') and $accountNumberFirst !== '53100000', 'un sous-compte, jamais le compte de la classe');

		$this->createRegisterOn($accountNumberFirst);

		$accountNumberSecond = RegisterLib::getAccountNumberFree('531', new Register());
		$this->assertTrue($accountNumberSecond !== $accountNumberFirst, 'le compte d\'un cahier actif n\'est plus proposé');

		$this->createOperationOn($accountNumberSecond);

		$accountNumberThird = RegisterLib::getAccountNumberFree('531', new Register());
		$this->assertTrue(in_array($accountNumberThird, [$accountNumberFirst, $accountNumberSecond], TRUE) === FALSE, 'ni un compte qui porte des écritures');

	}

	public function testTheRegisterAccountIsCreatedInThePlan(): void {

		$accountNumber = RegisterLib::getAccountNumberFree('531', new Register());

		$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();
		$this->assertTrue(\account\AccountLib::askByClass($accountNumber, $cFinancialYear->last())->empty(), 'le compte n\'est pas encore au plan');

		$this->createRegisterOn($accountNumber);

		\account\AccountLib::emptyCache($this->eStructure, $cFinancialYear->last());
		$this->assertTrue(\account\AccountLib::askByClass($accountNumber, $cFinancialYear->last())->notEmpty(), 'le cahier l\'a créé au plan');

	}

	public function testTheFormProposesTheAccountOfTheMethodItShows(): void {

		$cPaymentMethod = RegisterLib::getPaymentMethods($this->eStructure);

		$eRegister = new Register([
			'cPaymentMethod' => $cPaymentMethod,
			'paymentMethod' => new \payment\Method(),
		]);

		RegisterLib::proposeAccounts($eRegister);

		$eMethodFirst = $cPaymentMethod->first();

		$this->assertEquals($eMethodFirst['id'], $eRegister['paymentMethod']['id'], 'le cahier prend le mode que la liste montre d\'entrée');
		$this->assertEquals($eRegister['accountsProposed'][$eMethodFirst['id']]['class'], $eRegister['eAccountProposed']['class'], 'et le compte proposé est celui de ce mode');

	}

	public function testAnAccountHeldByAnActiveRegisterIsRefused(): void {

		$accountNumber = RegisterLib::getAccountNumberFree('531', new Register());
		$eRegisterHolder = $this->createRegisterOn($accountNumber);

		// Le compte de l'autre cahier porte aussi une écriture : le refus du partage passe d'abord
		$this->createOperationOn($accountNumber);

		[$eRegister, $fw] = $this->buildCreate($accountNumber);

		$this->assertTrue($fw->has('Register::accountNumber.held'), 'un compte d\'un cahier actif est refusé');
		$this->assertFalse($fw->has('Register::accountNumber.used'), 'et ce refus passe avant celui du compte employé');
		$this->assertTrue($eRegister['eRegisterHolder']->is($eRegisterHolder), 'le refus nomme le cahier qui tient le compte');
		$this->assertTrue($eRegister['eAccountProposed']->notEmpty() and $eRegister['eAccountProposed']['class'] !== $accountNumber, 'et propose un autre compte');

	}

	public function testAnAccountWithEntriesIsRefused(): void {

		$accountNumber = RegisterLib::getAccountNumberFree('531', new Register());
		$this->createOperationOn($accountNumber);

		[$eRegister, $fw] = $this->buildCreate($accountNumber);

		$this->assertTrue($fw->has('Register::accountNumber.used'), 'un compte qui porte des écritures est refusé');
		$this->assertTrue($eRegister['eAccountProposed']->notEmpty() and $eRegister['eAccountProposed']['class'] !== $accountNumber, 'et un autre compte est proposé');
		$this->assertEquals($this->financialYearByYear('2026')['id'], $eRegister['eFinancialYearUsed']['id'], 'le grand livre s\'ouvre sur l\'exercice qui porte les écritures');

		[, $fw] = $this->buildCreate(RegisterLib::getAccountNumberFree('531', new Register()));
		$this->assertTrue($fw->ok(), 'le compte proposé passe');

	}

	public function testANumberWithoutAccountsIsNotKept(): void {

		$accountNumber = RegisterLib::getAccountNumberFree('531', new Register());

		$eRegister = new Register();

		$fw = new \FailWatch();

		$eRegister->build(['paymentMethod', 'hasAccounts', 'accountNumber'], [
			'paymentMethod' => $this->getMethod()['id'],
			'hasAccounts' => FALSE,
			'accountNumber' => $accountNumber,
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok());
		$this->assertTrue($eRegister['accountNumber'] === NULL, 'sans comptabilité, le numéro prérempli n\'est pas gardé');

		RegisterLib::create($eRegister);

		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears()->last();
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);
		$this->assertTrue(\account\AccountLib::askByClass($accountNumber, $eFinancialYear)->empty(), 'et rien ne se crée au plan');

	}

	public function testResumingAccountsChecksTheAccount(): void {

		$accountNumber = RegisterLib::getAccountNumberFree('531', new Register());
		$this->createRegisterOn($accountNumber);

		$eRegister = new Register([
			'paymentMethod' => $this->getMethod(),
			'hasAccounts' => FALSE,
			'accountNumber' => $accountNumber,
			'bankAccountNumber' => self::ACCOUNT_REGISTER_BANK,
		]);

		// Sans build() : un cahier sans comptabilité qui garde un numéro, l'état que le produit ne fabrique
		// plus et que portent les cahiers enregistrés avant la règle
		RegisterLib::create($eRegister);

		$eRegister = RegisterLib::getById($eRegister['id']);

		$fw = new \FailWatch();

		$eRegister->build(['hasAccounts', 'accountNumber'], [
			'hasAccounts' => TRUE,
			'accountNumber' => $accountNumber,
		], new \PropertyList('update'));

		$this->assertTrue($fw->has('Register::accountNumber.held'), 'le cahier qui reprend ses numéros prend son compte, qu\'un autre cahier tient');

	}

	public function testTheAccountIsCheckedOnlyWhenItChanges(): void {

		$accountNumber = RegisterLib::getAccountNumberFree('531', new Register());
		$eRegister = $this->createRegisterOn($accountNumber);

		// Le cahier écrit sur son compte : ses écritures ne lui interdisent pas de le garder
		$this->createOperationOn($accountNumber);

		$fw = new \FailWatch();
		$eRegister->build(['hasAccounts', 'accountNumber'], ['hasAccounts' => TRUE, 'accountNumber' => $accountNumber], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), 'un compte inchangé ne se contrôle pas');

		$accountNumberUsed = RegisterLib::getAccountNumberFree('531', new Register());
		$this->createOperationOn($accountNumberUsed);

		$eRegister = RegisterLib::getById($eRegister['id']);

		$fw = new \FailWatch();
		$eRegister->build(['hasAccounts', 'accountNumber'], ['hasAccounts' => TRUE, 'accountNumber' => $accountNumberUsed], new \PropertyList('update'));
		$this->assertTrue($fw->has('Register::accountNumber.used'), 'un changement de compte se contrôle');

	}

	public function testAReactivatedRegisterChecksItsAccount(): void {

		$accountNumber = RegisterLib::getAccountNumberFree('531', new Register());

		$eRegisterOld = $this->setStatus($this->createRegisterOn($accountNumber), Register::INACTIVE);
		$eRegisterNew = $this->createRegisterOn($accountNumber);

		$fw = $this->buildStatus(RegisterLib::getById($eRegisterOld['id']), Register::ACTIVE);
		$this->assertTrue($fw->has('Register::status.accountHeld'), 'un cahier ne se réactive pas sur le compte d\'un cahier actif');

		$this->setStatus($eRegisterNew, Register::INACTIVE);

		$fw = $this->buildStatus(RegisterLib::getById($eRegisterOld['id']), Register::ACTIVE);
		$this->assertTrue($fw->ok(), 'seul sur son compte, il se réactive');

		$this->createOperationOn($accountNumber);

		$fw = $this->buildStatus(RegisterLib::getById($eRegisterOld['id']), Register::ACTIVE);
		$this->assertTrue($fw->has('Register::status.accountUsed'), 'ni sur un compte qu\'une écriture d\'ailleurs emploie');

	}

	public function testAManualEntryIsRefusedOnARegisterAccount(): void {

		$accountNumber = RegisterLib::getAccountNumberFree('531', new Register());
		$eRegister = $this->createRegisterOn($accountNumber);

		$fw = $this->buildEntry($accountNumber, $this->newHash());
		$this->assertTrue($fw->has('Operation::accountLabel.register'), 'une saisie sur le compte d\'un cahier actif est refusée');

		$fw = $this->buildEntry($accountNumber, $this->newHash(), origin: NULL);
		$this->assertTrue($fw->ok(), 'seule la saisie à la main est refusée');

		// Une écriture que le cahier a écrite garde son compte quand on la corrige
		$eCash = new Cash([
			'register' => $eRegister,
			'date' => CashUi::getFirstDate(),
			'type' => Cash::CREDIT,
			'source' => Cash::INITIAL,
			'amountIncludingVat' => 0.0,
		]);
		CashLib::create($eCash);

		$hash = $this->newHash();
		$eCash['accountingHash'] = $hash;
		CashLib::update($eCash, ['accountingHash']);

		$fw = $this->buildEntry($accountNumber, $hash);
		$this->assertTrue($fw->ok(), 'une écriture du cahier se corrige sur son compte');

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$fw = $this->buildEntry($accountNumber, $this->newHash());
		$this->assertTrue($fw->has('Operation::accountLabel.register'), 'au livre des recettes aussi, une saisie sur le compte d\'un cahier actif est refusée');

		$this->setStatus($eRegister, Register::INACTIVE);
		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$fw = $this->buildEntry($accountNumber, $this->newHash());
		$this->assertFalse($fw->has('Operation::accountLabel.register'), 'un cahier désactivé rend son compte');

	}


	/**
	 * Le formulaire du journal recrée le groupe sous un nouveau hash quand il ne peut pas le réécrire en
	 * place, ici faute d'identifiants postés (`OperationLib::acceptUpdateInPlace()`). L'écriture du cahier
	 * garde son compte : le cahier suit le groupe sur son nouveau hash avant que les lignes se construisent.
	 */
	public function testARecreatedRegisterEntryKeepsItsAccount(): void {

		$accountNumber = RegisterLib::getAccountNumberFree('531', new Register());
		$eRegister = $this->createRegisterOn($accountNumber);

		$hash = $this->newHash();
		$eOperation = $this->createOperationOn($accountNumber, $hash);

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => CashUi::getFirstDate(),
			'type' => Cash::CREDIT,
			'source' => Cash::INITIAL,
			'amountIncludingVat' => 0.0,
		]);
		CashLib::create($eCash);

		$eCash['accountingHash'] = $hash;
		CashLib::update($eCash, ['accountingHash']);

		$_POST['journalCode'] = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'];

		$cOperation = \journal\OperationLib::prepareOperations($this->eStructure, [
			'hash' => $hash,
			'financialYear' => $eOperation['financialYear']['id'],
			'date' => [0 => $eOperation['date']],
			'accountNumber' => [0 => $eOperation['accountNumber']],
			'accountLabel' => [0 => $eOperation['accountLabel']],
			'description' => [0 => 'Décor du compte de cahier corrigé'],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => $eOperation['type']],
			'amount' => [0 => 10.0],
			'vatRate' => [0 => 0.0],
			'vatValue' => [0 => 0.0],
		], 'update');

		$this->assertEquals(1, $cOperation->count(), 'le groupe est recréé sur le compte du cahier');

		$hashNew = $cOperation->first()['hash'];
		$this->assertTrue($hashNew !== $hash, 'sous un nouveau hash');
		$this->assertEquals($hashNew, Cash::model()->select('accountingHash')->whereId($eCash['id'])->getValue('accountingHash'), 'que le cahier suit');

	}


	/** Les sous-comptes de chaque classe se créent au plan, sous leur classe, comme celui de la caisse. */
	public function testEachClassGetsItsSubAccountInThePlan(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears()->last();

		foreach([
			\account\AccountSetting::CHECK_TO_COLLECT_CLASS,
			\account\AccountSetting::CARD_TO_COLLECT_CLASS,
			\account\AccountSetting::PAYMENT_INSTITUTION_ACCOUNT_CLASS,
		] as $class) {

			$accountNumber = RegisterLib::getAccountNumberFree($class, new Register());
			$this->assertTrue(str_starts_with($accountNumber, $class) and $accountNumber !== \account\AccountLabelLib::pad($class), $class.' : un sous-compte de la classe');

			$this->createRegisterOn($accountNumber);

			\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);
			$this->assertTrue(\account\AccountLib::askByClass($accountNumber, $eFinancialYear)->notEmpty(), $class.' : le cahier l\'a créé au plan');

		}

	}

	/**
	 * Au livre des recettes, le compte d'un cahier n'est proposé ni par le champ de compte du journal, ni au
	 * rattachement bancaire, quelle que soit sa classe : seul l'import l'emploie.
	 */
	public function testTheCashReceiptsPlanHidesRegisterAccounts(): void {

		// Celui dont le rattachement bancaire lit le plan (`AccountLib::askByClasses()`)
		$eFinancialYear = \financialYear\FinancialYearLib::getLastFinancialYear();

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		foreach([
			\account\AccountSetting::CASH_SUB_ACCOUNT_CLASS,
			\account\AccountSetting::CHECK_TO_COLLECT_CLASS,
			\account\AccountSetting::CARD_TO_COLLECT_CLASS,
			\account\AccountSetting::PAYMENT_INSTITUTION_ACCOUNT_CLASS,
		] as $class) {

			$accountNumber = RegisterLib::getAccountNumberFree($class, new Register());
			$this->createRegisterOn($accountNumber);

			\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

			$this->assertFalse(\journal\CashReceiptsBookLib::acceptAccount($accountNumber, FALSE, FALSE, FALSE), $class.' : la saisie au livre le refuse');

			$search = new \Search([
				'forReceiptAccounting' => TRUE,
				'vatOnDebits' => FALSE,
				'financialYear' => $eFinancialYear,
				'visible' => TRUE,
				'status' => \account\Account::ACTIVE,
			]);

			$this->assertTrue(\account\AccountLib::getAll($search, '')->find(fn($eAccount) => $eAccount['class'] === $accountNumber)->empty(), $class.' : le champ de compte ne le propose pas');

		}

	}

	/**
	 * Au livre des recettes, le formulaire ne montre aucun numéro de compte : le cahier reçoit le premier
	 * compte libre de son mode, créé au plan pour que l'import y écrive.
	 */
	public function testAtCashReceiptsTheRegisterReceivesItsAccount(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$eRegister = new Register();

		$this->assertFalse(RegisterLib::acceptAccounts($eRegister), 'le formulaire ne montre aucun numéro');
		$this->assertEquals(['paymentMethod', 'color'], RegisterLib::getPropertiesCreate()($eRegister), 'ni ne les poste');

		$accountNumber = RegisterLib::getAccountNumberFree(\account\AccountSetting::CASH_SUB_ACCOUNT_CLASS, new Register());

		$fw = new \FailWatch();
		$eRegister->build(['paymentMethod'], ['paymentMethod' => $this->getMethod()['id']], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), 'la création passe sans compte posté');

		RegisterLib::create($eRegister);
		$eRegister = RegisterLib::getById($eRegister['id']);

		$this->assertTrue($eRegister['hasAccounts'], 'le cahier tient son compte');
		$this->assertEquals($accountNumber, $eRegister['accountNumber'], 'le premier compte libre de la caisse');

		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears()->last();
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);
		$this->assertTrue(\account\AccountLib::askByClass($accountNumber, $eFinancialYear)->notEmpty(), 'créé au plan');

	}

	/**
	 * Au livre des recettes, un cahier réactivé dont le compte a été pris par un autre cahier actif ne se
	 * refuse pas, puisqu'il ne montre pas son compte : il en reçoit un libre.
	 */
	public function testAtCashReceiptsAReactivatedRegisterGetsAFreeAccount(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$accountNumber = RegisterLib::getAccountNumberFree(\account\AccountSetting::CASH_SUB_ACCOUNT_CLASS, new Register());

		$eRegisterOld = $this->setStatus($this->createRegisterOn($accountNumber), Register::INACTIVE);
		$this->createRegisterOn($accountNumber);

		$fw = $this->buildStatus(RegisterLib::getById($eRegisterOld['id']), Register::ACTIVE);
		$this->assertTrue($fw->ok(), 'la réactivation ne se refuse pas');

		$eRegisterOld = $this->setStatus(RegisterLib::getById($eRegisterOld['id']), Register::ACTIVE);

		$this->assertTrue($eRegisterOld['accountNumber'] !== $accountNumber, 'le cahier quitte le compte pris');
		$this->assertTrue(str_starts_with($eRegisterOld['accountNumber'], \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS), 'pour un compte libre de sa classe');

		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears()->last();
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);
		$this->assertTrue(\account\AccountLib::askByClass($eRegisterOld['accountNumber'], $eFinancialYear)->notEmpty(), 'créé au plan');

	}

	/**
	 * Le compte choisi couvre ses sous-comptes : un cahier en 53 écrirait sur 53000000, mais son solde au
	 * grand livre mêlerait les écritures de 53100000. Le numéro sert tel quel, sans ses zéros complétés.
	 */
	public function testAShortAccountCoversItsSubAccounts(): void {

		$this->assertFalse(
			\journal\Operation::model()->whereAccountLabel(\account\AccountLabelLib::pad('53'))->exists(),
			'aucune écriture sur 53000000, que la comparaison complétée verrait seule'
		);

		$accountNumber = RegisterLib::getAccountNumberFree('531', new Register());
		$this->createOperationOn($accountNumber);

		[$eRegister, $fw] = $this->buildCreate('53');
		$this->assertTrue($fw->has('Register::accountNumber.used'), '53 couvre '.$accountNumber);
		$this->assertEquals('53', $eRegister['accountLabelUsed'], 'et son grand livre montre ses sous-comptes');

		[, $fw] = $this->buildCreate('531');
		$this->assertTrue($fw->has('Register::accountNumber.used'), '531 aussi');

		[, $fw] = $this->buildCreate(RegisterLib::getAccountNumberFree('531', new Register()));
		$this->assertTrue($fw->ok(), 'un sous-compte voisin ne couvre que lui-même');

		[, $fw] = $this->buildCreate('53%');
		$this->assertTrue($fw->has('Register::accountNumber.accounts'), 'un numéro qui n\'est pas fait de chiffres est refusé');

	}


	/** Un numéro est refusé s'il couvre le compte d'un autre cahier actif, pas s'il en est seulement couvert. */
	public function testAnAccountCoveringAnActiveRegisterIsRefused(): void {

		$accountNumber = RegisterLib::getAccountNumberFree('531', new Register());
		$eRegister = $this->createRegisterOn($accountNumber);

		[, $fw] = $this->buildCreate('53');
		$this->assertTrue($fw->has('Register::accountNumber.held'), '53 couvre le '.$accountNumber.' d\'un cahier actif');

		$this->setStatus($eRegister, Register::INACTIVE);

		$this->createRegisterOn('53');

		[, $fw] = $this->buildCreate($accountNumber);
		$this->assertFalse($fw->has('Register::accountNumber.held'), $accountNumber.' ne couvre pas le 53000000 d\'un cahier en 53');

		$fw = $this->buildEntry(\account\AccountLabelLib::pad('53'), $this->newHash());
		$this->assertTrue($fw->has('Operation::accountLabel.register'), 'la saisie sur 53000000 reste refusée');

		$fw = $this->buildEntry($accountNumber, $this->newHash());
		$this->assertFalse($fw->has('Operation::accountLabel.register'), 'la saisie au journal se compare au numéro exact');

	}

}
?>
