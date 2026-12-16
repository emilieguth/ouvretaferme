<?php
namespace bank;

/**
 * Une banque sans numéro choisi reçoit le sien, la subdivision de 5121 suivante (51211, 51212…), créée au
 * plan : chaque compte bancaire a son compte au grand livre (PCG, art. 1215-51), dans les trois couloirs
 * (manuel, OFX, Enable Banking). Une connexion attend que la banque nomme le compte. Au livre des
 * recettes aussi, où le numéro ne se demande pas : la structure qui passe en comptabilité trouve chaque banque
 * sur son compte.
 *
 * Lancement : dev/test package=bank file=BankAccountDefault
 */
class BankAccountDefaultTest extends \account\AccountingTest {

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// createdBy du compte créé au plan est un SPECIAL(user), lu sur l'utilisateur connecté
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	/**
	 * Une connexion ouvre sa banque sans nom : son compte se crée au passage à ACTIVE, nommé d'après elle.
	 */
	public function testConnectionGetsAccountWhenActive(): void {

		BankAccount::model()->whereId('!=', NULL)->delete();

		$eBankAccount = new BankAccount([
			'description' => '',
			'status' => BankAccount::INITIALIZING,
		]);

		BankAccountLib::create($eBankAccount);

		$this->assertEquals(NULL, $eBankAccount['accountNumber'] ?? NULL, 'une connexion en cours n\'a pas encore de compte');

		$eBankAccount['description'] = 'Compte connecté du test';
		$eBankAccount['status'] = BankAccount::ACTIVE;

		BankAccountLib::update($eBankAccount, ['description', 'status']);

		$expected = \account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL.'1';

		$this->assertEquals($expected, BankAccount::model()->whereId($eBankAccount['id'])->getValue('accountNumber'), 'la banque connectée reçoit 51211');
		$this->assertTrue(\account\AccountLib::askByClass($expected, \financialYear\FinancialYearLib::getLastOpen())->notEmpty(), 'le compte 51211 est au plan');

	}

	/**
	 * Une comptabilité reprise d'un cabinet ouvre l'exercice sur le compte que le cabinet tenait (51210000 pour une
	 * reprise ISTEA). La banque neuve le reprend quand il est le seul à-nouveau de banque sans banque, créé au plan
	 * s'il n'y est pas : son solde continue au grand livre. Deux candidats ne se départagent pas, le 512 lui-même et
	 * un à-nouveau nul n'en sont pas : la banque prend alors sa subdivision neuve.
	 */
	public function testOpeningAccountIsTaken(): void {

		BankAccount::model()->whereId('!=', NULL)->delete();

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		// Sans build() : le décor efface les à-nouveaux de banque de l'exercice pour ne compter que les siens
		\journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->whereAccountLabel('LIKE', \account\AccountSetting::BANK_ACCOUNT_CLASS.'%')
			->delete();

		$this->createOpening($eFinancialYear, '51200000', 500.00);
		$this->createOpening($eFinancialYear, '51230000', 0.00);

		$this->assertEquals([], BankAccountLib::getOpeningCandidates($eFinancialYear), 'ni le 512 ni un à-nouveau nul ne sont candidats');

		$this->createOpening($eFinancialYear, '51210000', 17248.45);

		$this->assertEquals(['5121' => 17248.45], BankAccountLib::getOpeningCandidates($eFinancialYear), '51210000 est le seul candidat');

		// Sans build() : seul compte ici le numéro que porte la banque, pas le compte du plan
		$eBankAccountSubdivision = new BankAccount(['description' => 'Banque du test en 51211', 'accountNumber' => \account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL.'1', 'status' => BankAccount::ACTIVE]);
		BankAccount::model()->insert($eBankAccountSubdivision);

		$this->assertEquals([], BankAccountLib::getOpeningCandidates($eFinancialYear), 'une banque en 51211 écarte 5121, comme pour un numéro saisi');

		BankAccount::model()->delete($eBankAccountSubdivision);

		$eBankAccount = new BankAccount(['description' => 'Banque reprise du test', 'status' => BankAccount::ACTIVE]);
		BankAccountLib::create($eBankAccount);

		$this->assertEquals('5121', $eBankAccount['accountNumber'], 'la banque reprend le compte de son à-nouveau');
		$this->assertTrue(\account\AccountLib::askByClass('5121', $eFinancialYear)->notEmpty(), 'le compte 5121 est au plan');
		$this->assertEquals([], BankAccountLib::getOpeningCandidates($eFinancialYear), 'le compte pris n\'est plus candidat');

		$eBankAccountNext = new BankAccount(['description' => 'Banque suivante du test', 'status' => BankAccount::ACTIVE]);
		BankAccountLib::create($eBankAccountNext);

		$this->assertEquals(\account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL.'1', $eBankAccountNext['accountNumber'], 'la banque suivante prend 51211');

		$this->createOpening($eFinancialYear, '51220000', 100.00);
		$this->createOpening($eFinancialYear, '51240000', 200.00);

		$eBankAccountAmbiguous = new BankAccount(['description' => 'Banque sans à-nouveau désigné', 'status' => BankAccount::ACTIVE]);
		BankAccountLib::create($eBankAccountAmbiguous);

		$this->assertEquals(\account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL.'2', $eBankAccountAmbiguous['accountNumber'], 'deux candidats : la banque prend sa subdivision neuve');

	}

	private function createOpening(\financialYear\FinancialYear $eFinancialYear, string $accountLabel, float $amount): void {

		$eOperation = new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
			'accountLabel' => $accountLabel,
			'journalCode' => \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'À-nouveau du test',
			'type' => \journal\Operation::DEBIT,
			'amount' => $amount,
			'isOpening' => TRUE,
		]);

		// Sans build() : un à-nouveau ne se saisit pas, l'ouverture de l'exercice ou la reprise d'un FEC l'écrit
		$eOperation['occurredAt'] = $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

	}

	/**
	 * Au livre des recettes aussi, la banque d'une connexion reçoit son compte en aboutissant.
	 */
	public function testConnectionGetsAccountInCashReceipts(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, FALSE);

		BankAccount::model()->whereId('!=', NULL)->delete();

		$eBankAccount = new BankAccount([
			'description' => '',
			'status' => BankAccount::INITIALIZING,
		]);

		BankAccountLib::create($eBankAccount);

		$this->assertEquals(NULL, $eBankAccount['accountNumber'] ?? NULL, 'une connexion en cours n\'a pas encore de compte');

		$expected = BankAccountLib::getNextAccountClass();

		$eBankAccount['description'] = 'Compte connecté au livre';
		$eBankAccount['status'] = BankAccount::ACTIVE;

		BankAccountLib::update($eBankAccount, ['description', 'status']);

		$this->assertEquals($expected, BankAccount::model()->whereId($eBankAccount['id'])->getValue('accountNumber'), 'la banque connectée au livre reçoit sa subdivision');

	}

	/**
	 * Au livre des recettes sans exercice ouvert, où aucune subdivision ne se crée, la banque prend le 512 du plan,
	 * qu'elle soit créée à la main ou par une connexion qui aboutit.
	 */
	public function testCashReceiptsWithoutOpenYearKeeps512(): void {

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS, FALSE);

		// Sans build() : la clôture d'un exercice passe par ses contrôles, que ce cas n'a pas à rejouer
		\financialYear\FinancialYear::model()
			->whereId('!=', NULL)
			->update(['status' => \financialYear\FinancialYear::CLOSE, 'closeDate' => '2027-12-31', 'accountingMode' => \financialYear\FinancialYear::CASH_RECEIPTS]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		BankAccount::model()->whereId('!=', NULL)->delete();

		$eBankAccountManual = new BankAccount([
			'description' => 'Banque sans exercice ouvert',
			'status' => BankAccount::ACTIVE,
		]);

		BankAccountLib::create($eBankAccountManual);

		$this->assertEquals(\account\AccountSetting::BANK_ACCOUNT_CLASS, $eBankAccountManual['accountNumber'], 'créée à la main, la banque prend le 512 du plan');

		$eBankAccountConnected = new BankAccount([
			'description' => '',
			'status' => BankAccount::INITIALIZING,
		]);

		BankAccountLib::create($eBankAccountConnected);

		$eBankAccountConnected['description'] = 'Connexion sans exercice ouvert';
		$eBankAccountConnected['status'] = BankAccount::ACTIVE;

		BankAccountLib::update($eBankAccountConnected, ['description', 'status']);

		$this->assertEquals(\account\AccountSetting::BANK_ACCOUNT_CLASS, BankAccount::model()->whereId($eBankAccountConnected['id'])->getValue('accountNumber'), 'connectée, elle prend aussi le 512 du plan');

	}

	public function testAccountNumberFollowsRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			BankAccount::model()->whereId('!=', NULL)->delete();

			$this->assertEquals($isCashReceipts === FALSE, BankAccountLib::acceptAccountNumber(), $label.', la banque demande son numéro hors du livre seulement');

			$properties = BankAccountLib::getPropertiesCreate()(new BankAccount());
			$this->assertEquals($isCashReceipts === FALSE, in_array('accountNumber', $properties), $label.', accountNumber construit à la création');

			$properties = BankAccountLib::getPropertiesUpdate()(new BankAccount());
			$this->assertEquals($isCashReceipts === FALSE, in_array('accountNumber', $properties), $label.', accountNumber construit à la modification');

			foreach(['Première banque', 'Seconde banque'] as $description) {

				$eBankAccount = new BankAccount([
					'description' => $description,
					'status' => BankAccount::ACTIVE,
				]);

				// Chaque banque sans numéro choisi reçoit la subdivision de 5121 suivante, créée au plan, au livre comme
				// en comptabilité : les comptes créés par les tenues précédentes de la boucle y restent, la suite les saute
				$expected = BankAccountLib::getNextAccountClass();

				BankAccountLib::create($eBankAccount);

				$this->assertEquals($expected, $eBankAccount['accountNumber'] ?? NULL, $label.', '.$description);
				$this->assertTrue(\account\AccountLib::askByClass($expected, \financialYear\FinancialYearLib::getLastOpen())->notEmpty(), $label.', '.$description.', le compte '.$expected.' est au plan');

			}

		});

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	public function testFirstAccountKeepsExplicitNumber(): void {

		BankAccount::model()->whereId('!=', NULL)->delete();

		$eBankAccount = new BankAccount([
			'description' => 'Compte de test R9 explicite',
			'accountNumber' => '51200042',
			'status' => BankAccount::ACTIVE,
		]);

		BankAccountLib::create($eBankAccount);

		$this->assertEquals('51200042', $eBankAccount['accountNumber'], 'un numéro saisi ne se fait jamais écraser par le défaut');

	}

	/**
	 * Neuf banques de suite : la suite saute les numéros qui finissent par 9 ou par 0, et la neuvième ne
	 * prend pas 512111, subdivision de 51211 (PCG, art. 1131-1), mais 512101. Aucun numéro n'est le début
	 * d'un autre, et une banque d'avant la numérotation sur 5121 n'en écarte aucun.
	 */
	public function testNextAccountClassSkipsTaken(): void {

		BankAccount::model()->whereId('!=', NULL)->delete();

		$prefix = \account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL;

		// Sans build() : seul compte ici le numéro que porte une banque, pas le compte du plan
		$eBankAccountLegacy = new BankAccount(['description' => 'Banque du test sur 5121', 'accountNumber' => $prefix, 'status' => BankAccount::ACTIVE]);
		BankAccount::model()->insert($eBankAccountLegacy);

		$classes = [];

		foreach(range(1, 9) as $position) {

			$class = BankAccountLib::getNextAccountClass();
			$classes[] = $class;

			$eBankAccount = new BankAccount(['description' => 'Banque du test '.$position, 'accountNumber' => $class, 'status' => BankAccount::ACTIVE]);
			BankAccount::model()->insert($eBankAccount);

		}

		$this->assertEquals(
			[$prefix.'1', $prefix.'2', $prefix.'3', $prefix.'4', $prefix.'5', $prefix.'6', $prefix.'7', $prefix.'8', $prefix.'01'],
			$classes,
			'51211 à 51218, puis 512101'
		);

		foreach($classes as $class) {
			foreach($classes as $classOther) {
				if($class !== $classOther) {
					$this->assertFalse(str_starts_with($classOther, $class), $class.' n\'est pas le début de '.$classOther);
				}
			}
		}

	}

}
?>
