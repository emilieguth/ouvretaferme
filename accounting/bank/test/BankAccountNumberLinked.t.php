<?php
namespace bank;

/**
 * Une banque dont des opérations sont rattachées ne se vide pas de son numéro : modifier une écriture
 * rattachée recrée sa ligne de banque sur ce numéro (`OperationLib::createBankOperationFromCashflow()`),
 * qui levait sur une banque vidée de son numéro. Elle en change tant que les écritures qu'il emporte ne
 * sont pas validées, et elles le suivent. Une banque sans opération rattachée peut rester sans numéro,
 * comme la seconde banque d'une structure à sa création.
 *
 * Lancement : dev/test package=bank file=BankAccountNumberLinked
 */
class BankAccountNumberLinkedTest extends BankFixtureTest {

	public function testAccountNumberEmptiedOnBankWithoutLink(): void {

		$eBankAccount = $this->getBankAccount();
		$this->createBankCashflow(Cashflow::CREDIT, 12.0, 'VIR SANS RATTACHEMENT');

		$fw = new \FailWatch();

		$eBankAccount->build(['accountNumber'], ['accountNumber' => '']);

		$this->assertTrue($fw->ok(), 'une banque sans opération rattachée peut rester sans numéro, lu : '.json_encode($fw->get()));
		$this->assertEquals(NULL, $eBankAccount['accountNumber'], 'le numéro est vidé');

	}

	public function testAccountNumberKeptOnBankWithLink(): void {

		$eBankAccount = $this->getBankAccount();
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 12.0, 'VIR RATTACHE');

		// Sans passer par une allocation : seul compte ici que l'opération soit rattachée (CashflowLib::whereLinked())
		Cashflow::model()->update($eCashflow, ['status' => Cashflow::ALLOCATED]);

		$fw = new \FailWatch();

		$eBankAccount->build(['accountNumber'], ['accountNumber' => '']);

		$this->assertTrue($fw->has('BankAccount::accountNumber.linked'), 'le numéro d\'une banque rattachée ne se vide pas, lu : '.json_encode($fw->get()));

		$fw = new \FailWatch();

		$eBankAccount->build(['accountNumber'], ['accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS]);

		$this->assertTrue($fw->ok(), 'le même numéro reste accepté, lu : '.json_encode($fw->get()));

	}

	/**
	 * Un autre numéro de banque que celui du décor, présent au plan de son exercice : sans lui, l'étape
	 * `exists` refuserait le numéro avant que `linked` ne le juge.
	 */
	private function getOtherBankClass(): string {

		$this->requireFinancialYear();

		// Un compte du plan porte son auteur
		$this->setAdminOnline();

		$class = \account\AccountSetting::DEFAULT_BANK_ACCOUNT_LABEL.'0001';

		if(\account\AccountLib::askByClass($class, $this->getFinancialYear())->empty()) {

			$fw = new \FailWatch();

			$eAccount = new \account\Account();
			$eAccount->build(['financialYear', 'class', 'description'], [
				'financialYear' => $this->getFinancialYear()['id'],
				'class' => $class,
				'description' => 'Seconde banque du décor',
			]);

			$this->assertTrue($fw->ok(), 'le sous-compte de banque doit se créer, lu : '.json_encode($fw->get()));

			\account\AccountLib::create($eAccount);

		}

		return $class;

	}

	/**
	 * Un rapprochement sans écriture ne fige rien : aucune ligne ne porte le numéro de la banque.
	 */
	public function testAccountNumberChangeAcceptedOnBankLinkedWithoutOperation(): void {

		$eBankAccount = $this->getBankAccount();
		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 12.0, 'VIR RATTACHE');

		// Sans passer par une allocation : seul compte ici que l'opération soit rattachée (CashflowLib::whereLinked())
		Cashflow::model()->update($eCashflow, ['status' => Cashflow::ALLOCATED]);

		$this->assertTrue($eBankAccount->acceptUpdateAccountNumber(), 'une banque rattachée sans écriture validée peut changer de numéro');

		$fw = new \FailWatch();

		$eBankAccount->build(['accountNumber'], ['accountNumber' => $this->getOtherBankClass()]);

		$this->assertFalse($fw->has('BankAccount::accountNumber.linked'), 'un autre numéro ne doit pas être refusé, lu : '.json_encode($fw->get()));

	}

	/**
	 * Les écritures non validées suivent le numéro : la ligne de banque d'une allocation passe sur le nouveau
	 * compte, sa contrepartie reste où elle est. Le 512 du décor est partagé avec une seconde banque : seules
	 * les lignes nées des opérations de la banque le quittent.
	 */
	public function testAccountNumberChangeMovesOperations(): void {

		$eBankAccount = $this->getBankAccount();
		$this->assertTrue($this->requireAllocationDecor(25.0), 'le décor d\'allocation doit se poser');

		$eCashflow = $this->createAllocatedCashflow(25.0);
		$operationIds = $eCashflow['cOperationCashflow']->getColumnCollection('operation')->getIds();

		// Sans build() : seule compte ici une seconde banque sur le même numéro, pour que le 512 soit partagé
		$eBankAccountShared = new BankAccount(['description' => 'Banque partagée du décor '.uniqid(), 'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS, 'status' => BankAccount::ACTIVE]);
		BankAccount::model()->insert($eBankAccountShared);

		// Sans build() : une saisie à la main sur 512, qu'aucune opération de la banque ne porte
		$eOperationManual = new \journal\Operation([
			'financialYear' => $this->getFinancialYear(), 'date' => $this->getFinancialYear()['startDate'], 'occurredAt' => $this->getFinancialYear()['startDate'],
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS, 'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::BANK_ACCOUNT_CLASS),
			'journalCode' => $this->getJournalCode(25.0), 'description' => 'Saisie à la main du décor', 'type' => \journal\Operation::DEBIT, 'amount' => 3.0,
		]);
		\journal\Operation::model()->insert($eOperationManual);

		try {

			$this->assertTrue($eBankAccount->acceptUpdateAccountNumber(), 'des écritures non validées laissent le numéro changer');

			$class = $this->getOtherBankClass();

			$fw = new \FailWatch();
			$eBankAccount->build(['accountNumber'], ['accountNumber' => $class]);
			$this->assertTrue($fw->ok(), 'le nouveau numéro doit être accepté, lu : '.json_encode($fw->get()));

			BankAccountLib::update($eBankAccount, ['accountNumber']);

			$accountNumbers = \journal\Operation::model()
				->select(['id', 'accountNumber'])
				->whereId('IN', $operationIds)
				->getCollection()
				->getColumn('accountNumber');
			sort($accountNumbers, SORT_STRING);

			$this->assertEquals([$class, self::ACCOUNT_SALARY], $accountNumbers, 'la ligne de banque passe sur le nouveau compte, la contrepartie reste');
			$this->assertEquals(\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::model()->whereId($eOperationManual['id'])->getValue('accountNumber'), 'la saisie à la main reste sur le 512 partagé');

		} finally {

			// Sans build() : le décor reprend son numéro pour les tests suivants
			BankAccount::model()->update($eBankAccount, ['accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS]);
			\journal\Operation::model()->whereId('IN', $operationIds)->whereAccountNumber('!=', self::ACCOUNT_SALARY)->update(['accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS, 'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::BANK_ACCOUNT_CLASS)]);
			\journal\Operation::model()->delete($eOperationManual);
			BankAccount::model()->delete($eBankAccountShared);

		}

	}

	/**
	 * Un à-nouveau de la banque qui change de compte remet en file le bilan d'ouverture de son exercice : le
	 * détaillé nomme le compte de chaque ligne.
	 */
	public function testAccountNumberChangeRegeneratesOpening(): void {

		$eBankAccount = $this->getBankAccount();
		$eFinancialYear = $this->getFinancialYear();

		// Sans build() : un à-nouveau sur le numéro de la banque, comme une reprise l'écrit
		$eOperationOpening = new \journal\Operation([
			'financialYear' => $eFinancialYear, 'date' => $eFinancialYear['startDate'], 'occurredAt' => $eFinancialYear['startDate'],
			'accountNumber' => $eBankAccount['accountNumber'], 'accountLabel' => \account\AccountLabelLib::pad($eBankAccount['accountNumber']),
			'journalCode' => $this->getJournalCode(4.0), 'description' => 'À-nouveau du décor', 'type' => \journal\Operation::DEBIT, 'amount' => 4.0,
			'isOpening' => TRUE,
		]);
		\journal\Operation::model()->insert($eOperationOpening);

		// Sans build() : seul compte ici que le bilan d'ouverture soit généré, avant le changement
		\financialYear\Document::model()->whereFinancialYear($eFinancialYear)->whereType('IN', [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED])->delete();

		$class = $this->getOtherBankClass();

		try {

			$eBankAccount['accountNumber'] = $class;
			BankAccountLib::update($eBankAccount, ['accountNumber']);

			$this->assertEquals($class, \journal\Operation::model()->whereId($eOperationOpening['id'])->getValue('accountNumber'), 'l\'à-nouveau suit le numéro');

			$eLog = \securing\LogLib::getByBankAccountNumber($eBankAccount, \bank\BankSetting::ACCOUNT_NUMBER_CHANGE_DAYS)->first();
			$this->assertEquals(['before' => \account\AccountSetting::BANK_ACCOUNT_CLASS, 'after' => $class, 'moved' => 1], ['before' => $eLog['data']['before'], 'after' => $eLog['data']['after'], 'moved' => $eLog['data']['moved']], 'le journal garde l\'ancien numéro, le nouveau et l\'écriture déplacée');

			// Vieillie à la main, la trace sort de la fenêtre du panneau : aucun geste du produit ne date une trace
			\securing\Log::model()->update($eLog, ['doneAt' => new \Sql('NOW() - INTERVAL '.(\bank\BankSetting::ACCOUNT_NUMBER_CHANGE_DAYS + 1).' DAY')]);
			$this->assertTrue(\securing\LogLib::getByBankAccountNumber($eBankAccount, \bank\BankSetting::ACCOUNT_NUMBER_CHANGE_DAYS)->empty(), 'un changement plus ancien que la fenêtre ne se dit plus dans le panneau');

			$types = \financialYear\Document::model()
				->select('type')
				->whereFinancialYear($eFinancialYear)
				->whereGeneration(\financialYear\Document::WAITING)
				->getColumn('type');
			sort($types);

			$this->assertEquals([\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED], array_values(array_intersect($types, [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED])), 'le bilan d\'ouverture et son détail repartent en file');

		} finally {

			// Sans build() : le décor reprend son numéro pour les tests suivants
			BankAccount::model()->update($eBankAccount, ['accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS]);
			\journal\Operation::model()->delete($eOperationOpening);
			\financialYear\Document::model()->whereFinancialYear($eFinancialYear)->whereType('IN', [\financialYear\DocumentLib::OPENING, \financialYear\DocumentLib::OPENING_DETAILED])->delete();

		}

	}

	/**
	 * Un cahier de caisse qui remet ses espèces sur le numéro de la banque le suit quand la banque est seule
	 * dessus, et le garde quand une autre banque le partage.
	 */
	public function testAccountNumberChangeMovesRegisters(): void {

		$eBankAccount = $this->getBankAccount();
		$eRegister = $this->createRegister();

		// Sans build() : seule compte ici la remise du cahier sur le numéro de la banque
		\cash\Register::model()->update($eRegister, ['bankAccountNumber' => $eBankAccount['accountNumber']]);

		$class = $this->getOtherBankClass();

		$eBankAccountShared = new BankAccount(['description' => 'Banque partagée du décor '.uniqid(), 'accountNumber' => $eBankAccount['accountNumber'], 'status' => BankAccount::ACTIVE]);

		try {

			// Sans build() : une seconde banque sur le même numéro
			BankAccount::model()->insert($eBankAccountShared);

			$eBankAccount['accountNumber'] = $class;
			BankAccountLib::update($eBankAccount, ['accountNumber']);

			$this->assertEquals(\account\AccountSetting::BANK_ACCOUNT_CLASS, \cash\Register::model()->whereId($eRegister['id'])->getValue('bankAccountNumber'), 'partagé, le numéro du cahier reste à l\'autre banque');

			// Sans build() : la banque revient sur le 512, que la seconde quitte
			BankAccount::model()->update($eBankAccount, ['accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS]);
			BankAccount::model()->delete($eBankAccountShared);

			$eBankAccount['accountNumber'] = $class;
			BankAccountLib::update($eBankAccount, ['accountNumber']);

			$this->assertEquals($class, \cash\Register::model()->whereId($eRegister['id'])->getValue('bankAccountNumber'), 'seule sur le numéro, la banque emmène le cahier');

		} finally {

			// Sans build() : le décor reprend son numéro pour les tests suivants
			BankAccount::model()->update($eBankAccount, ['accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS]);
			BankAccount::model()->delete($eBankAccountShared);

		}

	}

	/**
	 * Une écriture validée ne se modifie plus : laissée sur l'ancien compte, elle couperait le solde de la
	 * banque en deux, donc le numéro reste.
	 */
	public function testAccountNumberChangeRefusedWithValidatedOperation(): void {

		$eBankAccount = $this->getBankAccount();
		$this->assertTrue($this->requireAllocationDecor(30.0), 'le décor d\'allocation doit se poser');

		$eCashflow = $this->createAllocatedCashflow(30.0);
		$operationIds = $eCashflow['cOperationCashflow']->getColumnCollection('operation')->getIds();

		// Sans build() : la validation passe par la clôture d'une période, seule compte ici la date posée
		\journal\Operation::model()->whereId('IN', $operationIds)->update(['validatedAt' => new \Sql('NOW()')]);

		try {

			$this->assertFalse($eBankAccount->acceptUpdateAccountNumber(), 'une écriture validée fige le numéro');
			$this->assertFalse(in_array('accountNumber', BankAccountLib::getPropertiesUpdate()($eBankAccount), TRUE), 'le formulaire ne doit plus construire le numéro');

			$fw = new \FailWatch();
			$eBankAccount->build(['accountNumber'], ['accountNumber' => $this->getOtherBankClass()]);
			$this->assertTrue($fw->has('BankAccount::accountNumber.linked'), 'un autre numéro doit être refusé, lu : '.json_encode($fw->get()));

		} finally {
			// Sans build() : les écritures du décor redeviennent modifiables pour les tests suivants
			\journal\Operation::model()->whereId('IN', $operationIds)->update(['validatedAt' => NULL]);
		}

	}

	public function testAccountNumberChangeAcceptedOnBankWithoutLink(): void {

		$eBankAccount = $this->getBankAccount();
		$this->createBankCashflow(Cashflow::CREDIT, 12.0, 'VIR SANS RATTACHEMENT');

		$this->assertTrue($eBankAccount->acceptUpdateAccountNumber(), 'une banque sans opération rattachée peut changer de numéro');

		$fw = new \FailWatch();

		$eBankAccount->build(['accountNumber'], ['accountNumber' => $this->getOtherBankClass()]);

		$this->assertFalse($fw->has('BankAccount::accountNumber.linked'), 'un autre numéro ne doit pas être refusé par linked sans rattachement, lu : '.json_encode($fw->get()));

	}

}
?>
