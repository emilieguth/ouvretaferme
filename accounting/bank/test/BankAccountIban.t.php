<?php
namespace bank;

/**
 * L'IBAN d'un compte saisi sur sa fiche (`/bank/account:doUpdate`, chantier pieces-justificatives, lot iban-compte) :
 * les relevés reçus par e-mail rejoignent le compte dont l'IBAN s'imprime sur eux (`\proof\BankStatementLib::getBankAccount()`),
 * et une structure sans connexion bancaire n'avait aucun écran pour le saisir.
 *
 * La route s'exécute pour de vrai (\Page::execute) : un test du Lib ne voit ni la liste que la page construit, ni la
 * `PropertyList` qu'elle passe à `build()`, dont dépend le refus d'un IBAN effacé.
 *
 * Lancement : dev/test package=bank file=BankAccountIban
 */
class BankAccountIbanTest extends \account\AccountingTest {

	const IBAN = 'FR7630004000031234567890143';
	const IBAN_OTHER = 'FR7610107001011234567890129';
	const BIC = 'BNPAFRPPXXX';

	public function testIbanIsSaved(): void {

		$eBankAccount = $this->createBankAccount(NULL, FALSE);

		$action = $this->executeUpdate($eBankAccount, 'fr76 3000 4000 0312 3456 7890 143');

		$this->assertEquals(\ReloadAction::class, $action, 'la fiche enregistre l\'IBAN');
		$this->assertEquals(self::IBAN, $this->read($eBankAccount)['iban'], 'l\'IBAN se range en majuscules sans espace');
		$this->assertTrue(\securing\LogLib::getByBankAccountNumber($eBankAccount, BankSetting::ACCOUNT_NUMBER_CHANGE_DAYS)->empty(), 'le numéro reposté tel quel ne se journalise pas comme un changement');

	}

	/**
	 * Le livre des recettes ne construit pas le numéro de compte comptable (`BankAccountLib::acceptAccountNumber()`) :
	 * la fiche y enregistre l'IBAN sans lui, comme en comptabilité avec lui.
	 */
	public function testIbanIsSavedInEachRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($accountingMode, $hasVat);

			$eBankAccount = $this->createBankAccount(NULL, FALSE, 'Compte de test IBAN '.$label);

			$input = [
				'id' => $eBankAccount['id'],
				'description' => $eBankAccount['description'],
				'iban' => self::IBAN,
			];

			if(BankAccountLib::acceptAccountNumber()) {
				$input['accountNumber'] = $eBankAccount['accountNumber'];
			}

			$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'bank/account:doUpdate', $input), $label.', la fiche enregistre l\'IBAN');
			$this->assertEquals(self::IBAN, $this->read($eBankAccount)['iban'], $label.', l\'IBAN est écrit');

			// Le compte se retire pour que le suivant puisse recevoir le même IBAN
			BankAccountLib::delete($eBankAccount);

		});

	}

	/**
	 * La fiche s'ouvre à qui gère la comptabilité (`canManageAccounting`) : un membre qui ne la gère pas, et un compte
	 * qui n'est pas membre, ne changent pas l'IBAN ; le comptable de la structure le change.
	 */
	public function testIbanNeedsAccountingManagement(): void {

		$eBankAccount = $this->createBankAccount(NULL, FALSE);

		foreach(['decor.f1.observateur@example.org', 'decor.sans.structure@example.org'] as $email) {

			$action = $this->executePage('POST', 'bank/account:doUpdate', [
				'id' => $eBankAccount['id'],
				'description' => $eBankAccount['description'],
				'accountNumber' => $eBankAccount['accountNumber'],
				'iban' => self::IBAN,
			], $email);

			$this->assertFalse($action === \ReloadAction::class, $email.' n\'enregistre pas, rendu : '.$action);
			$this->assertEquals(NULL, $this->read($eBankAccount)['iban'], $email.' ne change pas l\'IBAN');

		}

		$this->assertEquals(\ReloadAction::class, $this->executePage('POST', 'bank/account:doUpdate', [
			'id' => $eBankAccount['id'],
			'description' => $eBankAccount['description'],
			'accountNumber' => $eBankAccount['accountNumber'],
			'iban' => self::IBAN,
		], 'decor.f1.comptable@example.org'), 'le comptable de la structure enregistre');
		$this->assertEquals(self::IBAN, $this->read($eBankAccount)['iban'], 'et l\'IBAN est écrit');

	}

	/**
	 * Le panneau enregistré avec le même numéro comptable n'est pas un changement de numéro : aucune écriture ne se
	 * déplace, et le journal de sécurité reçoit la seule modification du compte (`bank-account-update`), sans
	 * `bank-account-number`. L'étape `exists` de `accountNumber` changeait le numéro en entier, et la comparaison
	 * stricte de `BankAccountLib::update()` voyait un autre numéro à chaque enregistrement.
	 */
	public function testSameNumberIsNotAChange(): void {

		$eBankAccount = $this->createBankAccount(NULL, FALSE);

		$since = \Clock::datetime();
		$numberBefore = \securing\LogLib::countByEvent(\securing\LogSetting::EVENT_BANK_ACCOUNT_NUMBER, $since);
		$updateBefore = \securing\LogLib::countByEvent(\securing\LogSetting::EVENT_BANK_ACCOUNT_UPDATE, $since);

		$this->assertEquals(\ReloadAction::class, $this->executeUpdate($eBankAccount, ''), 'le panneau s\'enregistre avec le même numéro');

		$this->assertEquals($numberBefore, \securing\LogLib::countByEvent(\securing\LogSetting::EVENT_BANK_ACCOUNT_NUMBER, $since), 'aucun changement de numéro au journal');
		$this->assertEquals($updateBefore + 1, \securing\LogLib::countByEvent(\securing\LogSetting::EVENT_BANK_ACCOUNT_UPDATE, $since), 'une seule modification du compte au journal');
		$this->assertEquals($eBankAccount['accountNumber'], BankAccount::model()->whereId($eBankAccount['id'])->getValue('accountNumber'), 'le numéro reste le même');

	}

	public function testEmptyIbanIsAcceptedWhenNoneWasEntered(): void {

		$eBankAccount = $this->createBankAccount(NULL, FALSE);

		$this->assertEquals(\ReloadAction::class, $this->executeUpdate($eBankAccount, ''), 'un compte sans IBAN s\'enregistre sans en recevoir');
		$this->assertEquals(NULL, $this->read($eBankAccount)['iban'], 'et reste sans IBAN');

	}

	public function testWrongChecksumIsRefused(): void {

		$eBankAccount = $this->createBankAccount(self::IBAN, FALSE);

		// Le dernier chiffre change : la clé ne vaut plus 1 modulo 97
		$action = $this->executeUpdate($eBankAccount, 'FR7630004000031234567890144');

		$this->assertEquals(\FailAction::class.' bank\\BankAccount::iban.checksum', $action, 'un IBAN dont la clé est fausse est refusé');
		$this->assertEquals(self::IBAN, $this->read($eBankAccount)['iban'], 'l\'IBAN en base ne change pas');

	}

	public function testIbanOfAnotherAccountIsRefused(): void {

		$this->createBankAccount(self::IBAN, FALSE, 'Compte de test IBAN déjà porté');
		$eBankAccountConnected = $this->createBankAccount(NULL, FALSE, 'Compte de test IBAN connecté');

		// Sans `build()` : seule la connexion bancaire écrit cet IBAN, que build() ne construit jamais
		$eBankAccountConnected['enableBankingIban'] = 'FR76 1010 7001 0112 3456 7890 129';
		BankAccount::model()->select(['enableBankingIban'])->update($eBankAccountConnected);

		$eBankAccount = $this->createBankAccount(NULL, FALSE);

		$this->assertEquals(\FailAction::class.' bank\\BankAccount::iban.duplicate', $this->executeUpdate($eBankAccount, self::IBAN), 'l\'IBAN saisi sur un autre compte est refusé');
		$this->assertEquals(\FailAction::class.' bank\\BankAccount::iban.duplicate', $this->executeUpdate($eBankAccount, self::IBAN_OTHER), 'celui de la connexion d\'un autre compte aussi');
		$this->assertEquals(NULL, $this->read($eBankAccount)['iban'], 'le compte reste sans IBAN');

		$eBankAccountOwn = $this->createBankAccount(self::IBAN_OTHER, FALSE, 'Compte de test IBAN propre');

		BankAccount::model()->select(['enableBankingIban'])->update(new BankAccount(['id' => $eBankAccountConnected['id'], 'enableBankingIban' => NULL]));

		$this->assertEquals(\ReloadAction::class, $this->executeUpdate($eBankAccountOwn, self::IBAN_OTHER), 'le compte garde son propre IBAN');

	}

	public function testEnteredIbanIsNotErased(): void {

		$eBankAccount = $this->createBankAccount(self::IBAN, FALSE);

		$this->assertEquals(\FailAction::class.' bank\\BankAccount::iban.empty', $this->executeUpdate($eBankAccount, ''), 'un IBAN saisi ne s\'efface pas');
		$this->assertEquals(self::IBAN, $this->read($eBankAccount)['iban'], 'l\'IBAN en base ne change pas');

	}

	public function testOtherIbanUnchecksR21(): void {

		$eBankAccount = $this->createBankAccount(self::IBAN, TRUE);

		$this->assertEquals(\ReloadAction::class, $this->executeUpdate($eBankAccount, self::IBAN_OTHER), 'la fiche enregistre un autre IBAN');

		$eBankAccountRead = $this->read($eBankAccount);

		$this->assertEquals([self::IBAN_OTHER, NULL], [$eBankAccountRead['iban'], $eBankAccountRead['paymentConfirmedAt']], 'un autre IBAN décoche la case de R-21');

	}

	public function testSameIbanKeepsR21(): void {

		$eBankAccount = $this->createBankAccount(self::IBAN, TRUE);

		$this->assertEquals(\ReloadAction::class, $this->executeUpdate($eBankAccount, 'FR76 3000 4000 0312 3456 7890 143'), 'la fiche enregistre le même IBAN écrit par groupes');
		$this->assertDiffer(NULL, $this->read($eBankAccount)['paymentConfirmedAt'], 'le même IBAN laisse la case de R-21 cochée');

	}

	public function testConnectionIbanIsNotEntered(): void {

		$eBankAccount = $this->createBankAccount(NULL, FALSE);
		$eBankAccount['enableBankingIban'] = self::IBAN;

		$this->assertFalse($eBankAccount->acceptUpdateIban(), 'l\'IBAN d\'un compte connecté vient de sa banque');
		$this->assertFalse(in_array('iban', BankAccountLib::getPropertiesUpdate()($eBankAccount), TRUE), 'la fiche ne le construit pas');

		$eBankAccount['iban'] = self::IBAN_OTHER;

		$this->assertFalse($eBankAccount->acceptUpdateIban(), 'ni quand le compte connecté porte aussi un IBAN saisi');

	}

	public function testForgedIbanOnAConnectedAccountIsIgnored(): void {

		$eBankAccount = $this->createBankAccount(self::IBAN_OTHER, FALSE);

		// Sans `build()` : seule la connexion bancaire écrit cet IBAN, que build() ne construit jamais
		$eBankAccount['enableBankingIban'] = self::IBAN_OTHER;
		BankAccount::model()->select(['enableBankingIban'])->update($eBankAccount);

		$this->assertEquals(\ReloadAction::class, $this->executeUpdate($eBankAccount, self::IBAN), 'le panneau s\'enregistre sans construire l\'IBAN');
		$this->assertEquals(self::IBAN_OTHER, $this->read($eBankAccount)['iban'], 'l\'IBAN posté sur un compte connecté ne s\'écrit pas');

	}

	public function testApiDoesNotBuildIban(): void {

		$eBankAccount = $this->createBankAccount(NULL, FALSE);

		$this->assertTrue(in_array('iban', BankAccountLib::getPropertiesUpdate()($eBankAccount), TRUE), 'la fiche construit l\'IBAN');
		$this->assertFalse(in_array('iban', BankAccountLib::getPropertiesUpdate('api')($eBankAccount), TRUE), 'l\'API ne le construit pas');

	}

	/**
	 * Sans `build()` : la case de R-21 ne se coche que par la configuration du paiement de la TVA, hors du sujet du
	 * test. `build()` aurait vérifié l'IBAN et le BIC, qui sont valides ici.
	 */
	private function createBankAccount(?string $iban, bool $confirmed, string $description = 'Compte de test IBAN'): BankAccount {

		$eUser = \user\User::model()
			->select('id')
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get();

		$eBankAccount = new BankAccount([
			'description' => $description,
			// Un numéro posé : sans lui, la banque recevrait sa subdivision de 5121, créée au plan, hors du sujet du test
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
			'iban' => $iban,
			'bic' => self::BIC,
			'paymentConfirmedAt' => $confirmed ? \Clock::datetime() : NULL,
			'paymentConfirmedBy' => $confirmed ? $eUser : new \user\User(),
			'status' => BankAccount::ACTIVE,
		]);

		BankAccountLib::create($eBankAccount);

		return BankAccountLib::getById($eBankAccount['id']);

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

	private function read(BankAccount $eBankAccount): BankAccount {

		return BankAccount::model()
			->select(['iban', 'paymentConfirmedAt'])
			->whereId($eBankAccount['id'])
			->get();

	}

	private function executeUpdate(BankAccount $eBankAccount, string $iban): string {

		return $this->executePage('POST', 'bank/account:doUpdate', [
			'id' => $eBankAccount['id'],
			'description' => $eBankAccount['description'],
			'accountNumber' => $eBankAccount['accountNumber'],
			'iban' => $iban,
		]);

	}

	private function executePage(string $method, string $path, array $input, string $email = \structure\FixtureLib::AUTHOR): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail($email)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		// StructureLib::load() lit REQUEST('structure'), et la route lit POST('id')
		$input = array_map(fn($value) => (string)$value, $input);
		$request = $input + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		if($method === 'GET') {
			[$_GET, $_POST] = [$request, []];
		} else {
			[$_GET, $_POST] = [[], $input];
		}
		$_REQUEST = $request;

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return \FailAction::class.' '.(is_string($fail) ? $fail : $fail->getLast());
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}
?>
