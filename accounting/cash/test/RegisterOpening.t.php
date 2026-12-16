<?php
namespace cash;

/**
 * Le cahier n'écrit jamais son solde initial en comptabilité : il l'attend dans les à-nouveaux de son compte
 * (`RegisterLib::getInitialKept()`). La saisie au livre journal, refusée sur le compte d'un cahier actif
 * (`Operation::accountLabel.register`), y laisse donc passer le report à nouveau, et lui seul : daté du premier jour
 * de son exercice, dans un journal de bilan (`Operation::isOpeningEntry()`), quand ses à-nouveaux ne reprennent pas la
 * clôture d'un exercice tenu dans OTF (`RegisterLib::isOpeningFromClosing()`), et ne sort plus ensuite de ce journal
 * par la modification en masse. La page du cahier dit l'écart entre le cahier et son compte au grand livre
 * (`RegisterLib::getCashAccountGap()`), et mène à cette écriture quand c'est le solde initial qui manque.
 *
 * Les cahiers, les opérations et les écritures sont ceux de la méthode, dans sa transaction, chacun sur un compte
 * qu'aucun autre cahier actif ne tient. Le décor tient 2025 clos et 2026 ouvert : 2026 reprend la clôture de 2025, sauf
 * quand le cas lui retire son précédent (`setWithoutPrevious()`), et 2026 s'ouvre alors comme un premier exercice, ou
 * rouvre 2025 (`setPreviousOpen()`).
 *
 * Lancement : dev/test package=cash file=RegisterOpening
 */
class RegisterOpeningTest extends RegisterFixtureTest {

	const INITIAL = 632.68;

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function setUp(): void {

		parent::setUp();

		// Le compte d'un cahier se crée au plan au nom de qui crée le cahier
		$this->setAdminOnline();

	}

	/** Le régime de l'exercice, posé sans `build()` : le formulaire refuse de le changer sur un exercice qui porte des écritures. */
	private function setRegime(string $accountingMode): void {

		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2026'), ['accountingMode' => $accountingMode]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * 2026 sans précédent, comme le premier exercice d'une structure : 2025 finit la veille de son dernier jour, et
	 * `FinancialYearLib::getPreviousFinancialYear()` ne trouve plus d'exercice fini la veille du 1er janvier. Posé
	 * sans `build()`, le formulaire de l'exercice refusant de modifier un exercice clos ; le cas ne veut que l'absence
	 * de précédent, aucune écriture ne tombant le 31 décembre 2025.
	 */
	private function setWithoutPrevious(): void {

		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2025'), ['endDate' => '2025-12-30']);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * 2025 encore ouvert, sa clôture à venir : posé sans `build()`, aucun formulaire ne rouvrant un exercice clos. Le cas
	 * ne veut que l'état du précédent, aucune écriture de 2025 n'étant lue.
	 */
	private function setPreviousOpen(): void {

		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2025'), ['status' => \financialYear\FinancialYear::OPEN, 'closeDate' => NULL]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function getFinancialYear(): \financialYear\FinancialYear {
		return \financialYear\FinancialYearLib::getById($this->financialYearByYear('2026')['id']);
	}

	private function getJournalCodeBilan(): \journal\JournalCode {

		$cJournalCode = \journal\JournalCodeLib::getForBilan();

		return $cJournalCode->empty() ? new \journal\JournalCode() : $cJournalCode->first();

	}

	private function getJournalCodeOther(): \journal\JournalCode {
		return \journal\JournalCodeLib::deferred()->find(fn($e) => $e['isBilan'] === FALSE, limit: 1, default: new \journal\JournalCode());
	}

	/**
	 * Un cahier actif sur un compte de caisse libre, avec son solde initial au premier jour de 2026 ou à `$date`, créé par le
	 * Lib sans `build()` : le cas veut ce compte et cette date, que le formulaire de création choisit lui-même.
	 */
	private function createRegisterWithInitial(\payment\Method $eMethod = new \payment\Method(), ?string $date = NULL): Register {

		$eRegister = new Register([
			'paymentMethod' => $eMethod->notEmpty() ? $eMethod : $this->getMethod(),
			'hasAccounts' => TRUE,
			'accountNumber' => RegisterLib::getAccountNumberFree('531', new Register()),
			'bankAccountNumber' => self::ACCOUNT_REGISTER_BANK,
		]);

		RegisterLib::create($eRegister);

		CashLib::create(new Cash([
			'register' => $eRegister,
			'date' => $date ?? $this->getFinancialYear()['startDate'],
			'type' => Cash::CREDIT,
			'source' => Cash::INITIAL,
			'amountIncludingVat' => self::INITIAL,
		]));

		return RegisterLib::getById($eRegister['id']);

	}

	/**
	 * Une écriture sur le compte du cahier, sans `build()` : le cas pose l'écriture que la saisie a acceptée, ou celle
	 * que l'import du cahier écrit, sans rejouer la pièce entière (`OperationLib::prepareOperations()`).
	 */
	private function createOperation(Register $eRegister, string $date, float $amount, \journal\JournalCode $eJournalCode, string $hash, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): void {

		\journal\OperationLib::create(new \journal\Operation([
			'accountNumber' => \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS,
			'accountLabel' => \account\AccountLabelLib::pad($eRegister['accountNumber']),
			'date' => $date,
			'paymentDate' => NULL,
			'description' => 'Décor du compte de cahier',
			'document' => NULL,
			'documentDate' => NULL,
			'amount' => $amount,
			'type' => \journal\Operation::DEBIT,
			'journalCode' => $eJournalCode,
			'financialYear' => $eFinancialYear->empty() ? $this->getFinancialYear() : $eFinancialYear,
			'hash' => $hash,
		]));

	}

	/**
	 * Une opération validée et importée, insérée sans le Lib : `CashLib::create()` refuse une ligne datée avant la
	 * dernière validée et ne pose pas `accountingHash`, que seul l'import écrit. Le cas ne veut que ce que l'import laisse.
	 */
	private function createCashImported(Register $eRegister, string $date, float $amount, string $hash): void {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => Cash::CREDIT,
			'source' => Cash::OTHER,
			'amountIncludingVat' => $amount,
			'status' => Cash::VALID,
			'accountingHash' => $hash,
		]);

		Cash::model()->insert($eCash);

	}

	private function newHash(string $hashLetter = \journal\JournalSetting::HASH_LETTER_WRITE): string {
		return \journal\OperationLib::generateHash($hashLetter);
	}

	private function getGap(Register $eRegister): array {
		return RegisterLib::getCashAccountGap($eRegister, CashLib::getInitialByRegister($eRegister));
	}

	/**
	 * La saisie sur le compte du cahier, comme la pièce la construit : la date avant le compte, le journal, le hash et
	 * l'origine posés par la pièce.
	 */
	private function buildEntry(Register $eRegister, string $date, \journal\JournalCode $eJournalCode, ?string $manualFrom = NULL, string $hashLetter = \journal\JournalSetting::HASH_LETTER_WRITE): \FailWatch {

		$eOperation = new \journal\Operation([
			'financialYear' => $this->getFinancialYear(),
			'journalCode' => $eJournalCode,
			'hash' => $this->newHash($hashLetter),
			'manualFrom' => $manualFrom,
		]);

		$fw = new \FailWatch();

		$eOperation->build(['date', 'accountLabel'], [
			'date' => $date,
			'accountLabel' => \account\AccountLabelLib::pad($eRegister['accountNumber']),
		], new \PropertyList(origin: 'entry'));

		return $fw;

	}

	public function testOnlyTheOpeningEntersARegisterAccount(): void {

		$eJournalCodeBilan = $this->getJournalCodeBilan();
		$eJournalCodeOther = $this->getJournalCodeOther();

		if($this->assertDecorPresent($eJournalCodeBilan->notEmpty() and $eJournalCodeOther->notEmpty(), 'un journal de bilan et un autre journal sur la structure') === FALSE) {
			return;
		}

		$this->setWithoutPrevious();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eJournalCodeBilan, $eJournalCodeOther) {

			$this->setRegime($accountingMode);

			$label = $accountingMode.($hasVat ? ' assujettie' : ' non assujettie').' : ';
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$eRegister = $this->createRegisterWithInitial();
			$startDate = $this->getFinancialYear()['startDate'];

			$fw = $this->buildEntry($eRegister, $startDate, $eJournalCodeBilan);
			$this->assertEquals($isCashReceipts, $fw->has('Operation::accountLabel.register'), $label.($isCashReceipts ? 'le livre des recettes n\'a pas d\'à-nouveaux, la saisie reste refusée' : 'le report à nouveau entre sur le compte du cahier'));

			$fw = $this->buildEntry($eRegister, date('Y-m-d', strtotime($startDate.' + 1 day')), $eJournalCodeBilan);
			$this->assertTrue($fw->has('Operation::accountLabel.register'), $label.'un autre jour que le premier, la saisie reste refusée');

			$fw = $this->buildEntry($eRegister, $startDate, $eJournalCodeOther);
			$this->assertTrue($fw->has('Operation::accountLabel.register'), $label.'hors d\'un journal de bilan, la saisie reste refusée');

			$fw = $this->buildEntry($eRegister, $startDate, new \journal\JournalCode());
			$this->assertTrue($fw->has('Operation::accountLabel.register'), $label.'sans journal, la saisie reste refusée');

			$fw = $this->buildEntry($eRegister, $startDate, $eJournalCodeBilan, \journal\CashReceiptsBookLib::FROM_BANK);
			$this->assertTrue($fw->has('Operation::accountLabel.register'), $label.'depuis une opération bancaire, la saisie reste refusée');

			$fw = $this->buildEntry($eRegister, $startDate, $eJournalCodeBilan, hashLetter: \journal\JournalSetting::HASH_LETTER_CASHFLOW);
			$this->assertTrue($fw->has('Operation::accountLabel.register'), $label.'dans le groupe d\'une opération bancaire, la saisie reste refusée');

		});

	}

	public function testTheGapComesFromTheOpening(): void {

		$eJournalCodeBilan = $this->getJournalCodeBilan();
		$eJournalCodeOther = $this->getJournalCodeOther();

		if($this->assertDecorPresent($eJournalCodeBilan->notEmpty() and $eJournalCodeOther->notEmpty(), 'un journal de bilan et un autre journal sur la structure') === FALSE) {
			return;
		}

		$this->setWithoutPrevious();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eJournalCodeBilan, $eJournalCodeOther) {

			$this->setRegime($accountingMode);

			$label = $accountingMode.($hasVat ? ' assujettie' : ' non assujettie').' : ';

			$eRegister = $this->createRegisterWithInitial();
			$eFinancialYear = $this->getFinancialYear();
			$startDate = $eFinancialYear['startDate'];

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $this->getGap($eRegister), $label.'le livre des recettes n\'a pas de compte de caisse à comparer');
				return;
			}

			$gap = $this->getGap($eRegister);

			$this->assertEquals(self::INITIAL, $gap['amount'] ?? NULL, $label.'sans à-nouveaux, l\'écart est le solde initial');
			$this->assertEquals(0.0, $gap['ledger'] ?? NULL, $label.'le compte est vide');
			$this->assertEquals($startDate, $gap['date'] ?? NULL, $label.'à la date du solde initial, sans opération importée');
			$this->assertTrue(($gap['eJournalCode'] ?? new \journal\JournalCode())->notEmpty(), $label.'l\'écriture d\'ouverture est proposée');

			$this->createOperation($eRegister, $startDate, self::INITIAL, $eJournalCodeBilan, $this->newHash());

			$this->assertEquals([], $this->getGap($eRegister), $label.'les à-nouveaux égalent le solde initial, aucun écart');

			// Une opération importée avec son écriture : les deux soldes avancent ensemble
			$hash = $this->newHash();
			$this->createCashImported($eRegister, '2026-03-02', 30.0, $hash);
			$this->createOperation($eRegister, '2026-03-02', 30.0, $eJournalCodeOther, $hash);

			$this->assertEquals([], $this->getGap($eRegister), $label.'une opération importée et son écriture n\'ouvrent pas d\'écart');

			// Une opération importée dont l'écriture manque au compte
			$this->createCashImported($eRegister, '2026-03-03', 12.5, $this->newHash());

			$gap = $this->getGap($eRegister);

			$this->assertEquals(12.5, $gap['amount'] ?? NULL, $label.'l\'écriture qui manque fait l\'écart');
			$this->assertEquals('2026-03-03', $gap['date'] ?? NULL, $label.'à la date de la dernière opération importée');
			$this->assertTrue(($gap['eJournalCode'] ?? NULL)?->empty(), $label.'un écart qui n\'est pas le solde initial ne propose pas d\'écriture d\'ouverture');

		});

	}

	/** 2026 reprend la clôture de 2025 tenue dans OTF : son bilan d'ouverture est celui-là, la saisie ne le change pas. */
	public function testAClosedPreviousKeepsTheOpening(): void {

		$eJournalCodeBilan = $this->getJournalCodeBilan();
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($this->getFinancialYear());

		if($this->assertDecorPresent($eJournalCodeBilan->notEmpty() and $eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious->isClosed(), 'un journal de bilan, et 2025 clos dans OTF') === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterWithInitial();

		$this->assertTrue(RegisterLib::isOpeningFromClosing($this->getFinancialYear()), '2026 reprend la clôture de 2025');

		$fw = $this->buildEntry($eRegister, $this->getFinancialYear()['startDate'], $eJournalCodeBilan);
		$this->assertTrue($fw->has('Operation::accountLabel.registerOpening'), 'le report à nouveau saisi est refusé sur le compte du cahier, par le refus qui renvoie au cahier');
		$this->assertFalse($fw->has('Operation::accountLabel.register'), 'et non par celui de toute autre saisie');

		$gap = $this->getGap($eRegister);

		$this->assertEquals(self::INITIAL, $gap['amount'] ?? NULL, 'l\'écart reste dit');
		$this->assertTrue(($gap['eJournalCode'] ?? NULL)?->empty(), 'sans proposer d\'écriture d\'ouverture');

	}

	/**
	 * 2025 encore ouvert : sa clôture écrira les à-nouveaux de 2026 (PCG art. 112-2), et un report saisi avant elle les
	 * poserait à sa place.
	 */
	public function testAnOpenPreviousKeepsTheOpening(): void {

		$eJournalCodeBilan = $this->getJournalCodeBilan();

		if($this->assertDecorPresent($eJournalCodeBilan->notEmpty(), 'un journal de bilan') === FALSE) {
			return;
		}

		$this->setPreviousOpen();

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($this->getFinancialYear());

		if($this->assertDecorPresent($eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious->isClosed() === FALSE, '2025 ouvert, précédent de 2026') === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterWithInitial();

		$this->assertTrue(RegisterLib::isOpeningFromClosing($this->getFinancialYear()), '2026 reprendra la clôture de 2025');

		$fw = $this->buildEntry($eRegister, $this->getFinancialYear()['startDate'], $eJournalCodeBilan);
		$this->assertTrue($fw->has('Operation::accountLabel.registerOpening'), 'le report à nouveau saisi est refusé sur le compte du cahier');

		$gap = $this->getGap($eRegister);

		$this->assertTrue(($gap['eJournalCode'] ?? new \journal\JournalCode())->empty(), 'aucune écriture d\'ouverture n\'est proposée');

	}

	/** Ce qui entre dans la caisse en cours d'exercice n'est pas un à-nouveau : l'écart se dit, l'écriture ne se propose pas. */
	public function testAnInitialDuringTheYearIsNotAnOpening(): void {

		if($this->assertDecorPresent($this->getJournalCodeBilan()->notEmpty(), 'un journal de bilan') === FALSE) {
			return;
		}

		$this->setWithoutPrevious();

		$gap = $this->getGap($this->createRegisterWithInitial());
		$this->assertTrue(($gap['eJournalCode'] ?? new \journal\JournalCode())->notEmpty(), 'au premier jour, l\'écriture d\'ouverture est proposée');

		$gap = $this->getGap($this->createRegisterWithInitial(date: '2026-05-01'));
		$this->assertEquals(self::INITIAL, $gap['amount'] ?? NULL, 'en cours d\'exercice, l\'écart reste dit');
		$this->assertTrue(($gap['eJournalCode'] ?? NULL)?->empty(), 'sans proposer d\'écriture d\'ouverture');

	}

	/** Le panneau de correction suit la même règle sur les à-nouveaux que la structure a saisis. */
	public function testTheCorrectionFollowsTheDateOfTheInitial(): void {

		$eJournalCodeBilan = $this->getJournalCodeBilan();

		if($this->assertDecorPresent($eJournalCodeBilan->notEmpty(), 'un journal de bilan') === FALSE) {
			return;
		}

		// 2027, l'exercice ouvert le plus récent, sans précédent et avec ses à-nouveaux. Sans `build()`, comme
		// setWithoutPrevious() : le cas ne lit que ces deux états
		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2026'), ['endDate' => '2026-12-30']);
		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2027'), ['hasOpeningBalance' => TRUE]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$eFinancialYear = \financialYear\FinancialYearLib::getById($this->financialYearByYear('2027')['id']);

		foreach(['2027-01-01' => TRUE, '2027-05-01' => FALSE] as $date => $isProposed) {

			$eRegister = $this->createRegisterWithInitial(date: $date);
			$this->createOperation($eRegister, $eFinancialYear['startDate'], self::INITIAL, $eJournalCodeBilan, $this->newHash(), $eFinancialYear);

			$kept = RegisterLib::getInitialKept($eRegister);

			$this->assertEquals('opening', $kept['type'] ?? NULL, $date.' : les à-nouveaux gardent le solde initial');
			$this->assertEquals($isProposed, ($kept['eJournalCode'] ?? NULL)?->notEmpty(), $date.($isProposed ? ' : leur correction est proposée' : ' : leur correction n\'est pas proposée'));

		}

	}

	/**
	 * La modification en masse du journal ne sort pas un report à nouveau du compte d'un cahier de son journal de bilan,
	 * et bascule un groupe de bilan qui ne touche aucun cahier.
	 */
	public function testTheBatchKeepsTheOpeningInBilan(): void {

		$eJournalCodeBilan = $this->getJournalCodeBilan();
		$eJournalCodeOther = $this->getJournalCodeOther();

		if($this->assertDecorPresent($eJournalCodeBilan->notEmpty() and $eJournalCodeOther->notEmpty(), 'un journal de bilan et un autre journal sur la structure') === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterWithInitial();
		$startDate = $this->getFinancialYear()['startDate'];

		$hash = $this->newHash();
		$this->createOperation($eRegister, $startDate, self::INITIAL, $eJournalCodeBilan, $hash);

		$refused = FALSE;

		try {
			\journal\OperationLib::updateByHash(\journal\OperationLib::getByHash($hash), ['journalCode'], ['journalCode' => $eJournalCodeOther['id']]);
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'le report à nouveau du compte d\'un cahier ne sort pas de son journal de bilan');

		foreach(\journal\OperationLib::getByHash($hash) as $eOperation) {
			$this->assertTrue($eOperation['journalCode']->is($eJournalCodeBilan), 'l\'écriture #'.$eOperation['id'].' garde son journal');
		}

		// Un groupe de bilan sans compte de cahier : le compte du cahier, désactivé, ne l'est plus
		$eRegister['status'] = Register::INACTIVE;
		RegisterLib::update($eRegister, ['status']);

		\journal\OperationLib::updateByHash(\journal\OperationLib::getByHash($hash), ['journalCode'], ['journalCode' => $eJournalCodeOther['id']]);

		foreach(\journal\OperationLib::getByHash($hash) as $eOperation) {
			$this->assertTrue($eOperation['journalCode']->is($eJournalCodeOther), 'l\'écriture #'.$eOperation['id'].' passe au journal choisi');
		}

	}

	public function testTheGapIsSilentOnASharedAccount(): void {

		$eRegister = $this->createRegisterWithInitial();

		$this->assertEquals(self::INITIAL, $this->getGap($eRegister)['amount'] ?? NULL, 'seul sur son compte, le cahier dit son écart');

		$eRegisterOther = new Register([
			'paymentMethod' => $this->getMethod(),
			'hasAccounts' => TRUE,
			'accountNumber' => $eRegister['accountNumber'],
			'bankAccountNumber' => self::ACCOUNT_REGISTER_BANK,
			'status' => Register::INACTIVE,
		]);

		// Sans `build()` : un cahier désactivé qui a tenu le compte, l'état que laissent les cahiers d'avant la règle
		RegisterLib::create($eRegisterOther);

		$this->assertEquals([], $this->getGap($eRegister), 'un compte qu\'un autre cahier a tenu ne parle pas du cahier seul');

	}

	public function testTheGapIsSilentForStripeOnACashAccount(): void {

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::ONLINE_CARD);

		if($this->assertDecorPresent($eMethod->notEmpty(), 'le mode carte en ligne sur la structure') === FALSE) {
			return;
		}

		$eRegister = $this->createRegisterWithInitial($eMethod);

		$this->assertTrue($eRegister->isStripeOnCashAccount(), 'le cahier Stripe tient un compte de caisse');
		$this->assertEquals([], $this->getGap($eRegister), 'son compte garde ce que l\'OD du changement de compte ne reporte pas');

	}

}
?>
