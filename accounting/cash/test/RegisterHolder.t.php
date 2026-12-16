<?php
namespace cash;

/**
 * Le compte d'un cahier actif ne reçoit pas de saisie à la main (`Operation::accountLabel.register`), et l'écriture
 * qu'un cahier y a écrite garde ce compte quand on la corrige (`RegisterLib::getHoldersForEntries()`). Plusieurs cahiers
 * actifs peuvent tenir le même compte, depuis avant la règle d'un compte par cahier.
 *
 * Défaut relevé le 2026-12-15 : seul le premier de ces cahiers était interrogé, et la correction d'une écriture importée
 * par un autre était refusée au nom du premier.
 *
 * Lancement : dev/test package=cash file=RegisterHolder
 */
class RegisterHolderTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function setUp(): void {

		parent::setUp();

		// Le compte d'un cahier se crée au plan au nom de qui crée le cahier
		$this->setAdminOnline();

	}

	/** Sans `build()`, qui refuserait un compte déjà tenu : c'est l'état que laissent les cahiers d'avant la règle. */
	private function createRegisterOn(string $accountNumber, string $status = Register::ACTIVE): Register {

		$eRegister = new Register([
			'paymentMethod' => $this->getMethod(),
			'hasAccounts' => TRUE,
			'accountNumber' => $accountNumber,
			'bankAccountNumber' => self::ACCOUNT_REGISTER_BANK,
			'status' => $status,
		]);

		RegisterLib::create($eRegister);

		return RegisterLib::getById($eRegister['id']);

	}

	/** Une opération importée, insérée sans le Lib : seul l'import pose `accountingHash`. */
	private function createWritten(Register $eRegister): string {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => '2026-03-02',
			'type' => Cash::CREDIT,
			'source' => Cash::OTHER,
			'amountIncludingVat' => 30.0,
			'status' => Cash::VALID,
			'accountingHash' => $hash,
		]);

		Cash::model()->insert($eCash);

		return $hash;

	}

	private function getAccountNumberFree(): string {
		return RegisterLib::getAccountNumberFree('531', new Register());
	}

	public function testEveryRegisterOfTheAccountKeepsItsEntries(): void {

		$accountNumber = $this->getAccountNumberFree();
		$accountLabel = \account\AccountLabelLib::pad($accountNumber);

		$eRegisterFirst = $this->createRegisterOn($accountNumber);
		$eRegisterSecond = $this->createRegisterOn($accountNumber);

		$this->assertTrue(RegisterLib::getHolderForEntry($accountLabel, $this->createWritten($eRegisterFirst))->empty(), 'l\'écriture du premier cahier garde son compte');
		$this->assertTrue(RegisterLib::getHolderForEntry($accountLabel, $this->createWritten($eRegisterSecond))->empty(), 'celle du second aussi');

		$this->assertTrue(RegisterLib::getHolderForEntry($accountLabel, NULL)->is($eRegisterFirst), 'une saisie sans hash est refusée au nom d\'un cahier actif du compte');
		$this->assertTrue(RegisterLib::getHolderForEntry($accountLabel, \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE))->is($eRegisterFirst), 'un hash qu\'aucun cahier n\'a écrit aussi');

	}

	public function testTheHashOfAnotherAccountIsForeign(): void {

		$eRegister = $this->createRegisterOn($this->getAccountNumberFree());
		$eRegisterOther = $this->createRegisterOn($this->getAccountNumberFree());

		$hash = $this->createWritten($eRegisterOther);

		$this->assertTrue(RegisterLib::getHolderForEntry(\account\AccountLabelLib::pad($eRegister['accountNumber']), $hash)->is($eRegister), 'le hash d\'un cahier d\'un autre compte n\'ouvre pas celui-ci');

		// Dans un même groupe, le compte que ce cahier tient vraiment ne donne pas son hash au voisin
		$holders = RegisterLib::getHoldersForEntries(new \Collection([
			new \journal\Operation(['accountLabel' => \account\AccountLabelLib::pad($eRegister['accountNumber']), 'hash' => $hash]),
			new \journal\Operation(['accountLabel' => \account\AccountLabelLib::pad($eRegisterOther['accountNumber']), 'hash' => $hash]),
		]));

		$this->assertEquals([0], array_keys($holders), 'chaque écriture est jugée sur les cahiers de son propre compte');

	}

	public function testAnInactiveRegisterOpensNothing(): void {

		$accountNumber = $this->getAccountNumberFree();
		$accountLabel = \account\AccountLabelLib::pad($accountNumber);

		$eRegisterInactive = $this->createRegisterOn($accountNumber, Register::INACTIVE);
		$hash = $this->createWritten($eRegisterInactive);

		$this->assertTrue(RegisterLib::getHolderForEntry($accountLabel, $hash)->empty(), 'un cahier désactivé ne tient plus son compte');

		$eRegister = $this->createRegisterOn($accountNumber);

		$this->assertTrue(RegisterLib::getHolderForEntry($accountLabel, $hash)->is($eRegister), 'son écriture est refusée sur le compte qu\'un cahier actif tient, et le refus nomme ce cahier');

	}

	/** 531 couvre le 53100001 d'un cahier, 53100001 ne couvre que lui-même. */
	public function testAPrefixCoversEveryRegisterUnderIt(): void {

		$eRegisterFirst = $this->createRegisterOn($this->getAccountNumberFree());
		$eRegisterSecond = $this->createRegisterOn($this->getAccountNumberFree());

		$hash = $this->createWritten($eRegisterSecond);

		foreach(['53', '531'] as $accountNumber) {
			$this->assertTrue(RegisterLib::getHolderForEntry($accountNumber, $hash)->empty(), $accountNumber.' : l\'écriture d\'un cahier que le numéro couvre garde son compte');
			$this->assertTrue(RegisterLib::getHolderForEntry($accountNumber, NULL)->notEmpty(), $accountNumber.' : une saisie reste refusée');
		}

		$this->assertTrue(RegisterLib::getHolderForEntry(\account\AccountLabelLib::pad($eRegisterFirst['accountNumber']), $hash)->is($eRegisterFirst), 'le compte entier ne couvre pas le cahier voisin');

	}

	public function testEntriesAreJudgedTogether(): void {

		$accountNumber = $this->getAccountNumberFree();
		$accountLabel = \account\AccountLabelLib::pad($accountNumber);

		$this->createRegisterOn($accountNumber);
		$eRegisterSecond = $this->createRegisterOn($accountNumber);

		$hash = $this->createWritten($eRegisterSecond);

		$cOperation = new \Collection([
			4 => new \journal\Operation(['accountLabel' => '70100000', 'hash' => NULL]),
			5 => new \journal\Operation(['accountLabel' => $accountLabel, 'hash' => $hash]),
			6 => new \journal\Operation(['accountLabel' => $accountLabel, 'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE)]),
			7 => new \journal\Operation(['accountLabel' => $accountLabel, 'hash' => NULL]),
		]);

		$this->assertEquals([6, 7], array_keys(RegisterLib::getHoldersForEntries($cOperation)), 'seules les saisies sur le compte du cahier ressortent');
		$this->assertEquals([], RegisterLib::getHoldersForEntries(new \Collection()), 'aucune écriture, aucun refus');

	}

}
?>
