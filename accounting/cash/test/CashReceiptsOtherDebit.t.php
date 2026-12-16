<?php
namespace cash;

/**
 * Au livre des recettes, une sortie « Autre » se range par sa nature (arbitrage du 2026-11-09) : une dépense de
 * l'activité s'importe en 60, l'achat d'une immobilisation sur le compte de classe 2 choisi, et rien d'autre n'est
 * accepté, que la nature soit postée par le formulaire ou non, comme par l'API. Une ligne ancienne sur un autre
 * compte garde son champ de compte.
 *
 * La validation d'un cahier n'importe pas : le cahier compte ce qui reste à importer au livre
 * (`RegisterLib::countToImport()`), et seulement aux dates d'un exercice ouvert tenu au livre.
 *
 * Sur F5, exercice 2026 passé au livre des recettes.
 *
 * Lancement : dev/test package=cash file=CashReceiptsOtherDebit
 */
class CashReceiptsOtherDebitTest extends RegisterFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	// Le décor tient l'exercice 2026 : la date du jour doit y tomber, quelle que soit l'année où le test tourne
	const NOW = '2026-11-10 10:00:00';

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testExpenseIsImportedOn60(): void {

		$this->setClock(self::NOW);
		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);

		[$eCash, $fw] = $this->buildOtherDebit(CashSetting::CASH_RECEIPTS_NATURE_EXPENSE, NULL);

		$this->assertTrue($fw->ok(), 'une dépense de l\'activité s\'enregistre sans compte choisi, lu : '.json_encode($fw->get()));
		$this->assertEquals(CashSetting::CASH_RECEIPTS_EXPENSE_CLASS, $eCash['accountNumber'], 'la dépense porte le compte 60');
		$this->assertEquals(CashSetting::CASH_RECEIPTS_EXPENSE_CLASS, $eCash->getAccountingImportAccount($this->financialYearByYear('2026')), 'et s\'importe en 60');

		$eCashWithout = $this->getOtherDebit(NULL);
		$this->assertEquals(CashSetting::CASH_RECEIPTS_EXPENSE_CLASS, $eCashWithout->getAccountingImportAccount($this->financialYearByYear('2026')), 'une sortie sans compte s\'importe aussi en 60, plus en 658');
		$this->assertFalse($eCashWithout->isAccountMissing(), 'et ne manque donc de rien, comme avant la nature');

	}

	public function testAssetIsImportedOnItsAccount(): void {

		$this->setClock(self::NOW);
		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);

		[$eCash, $fw] = $this->buildOtherDebit(CashSetting::CASH_RECEIPTS_NATURE_ASSET, '2154');

		$this->assertTrue($fw->ok(), 'l\'achat d\'un matériel s\'enregistre sur son compte, lu : '.json_encode($fw->get()));
		$this->assertEquals('2154', $eCash['accountNumber'], 'le compte choisi est gardé');
		$this->assertEquals('2154', $eCash->getAccountingImportAccount($this->financialYearByYear('2026')), 'et l\'import le prend tel quel');
		$this->assertEquals(CashSetting::CASH_RECEIPTS_NATURE_ASSET, $eCash->getCashReceiptsExpenseNature(), 'la nature se relit sur le compte');

		[, $fw] = $this->buildOtherDebit(CashSetting::CASH_RECEIPTS_NATURE_ASSET, NULL);
		$this->assertTrue($fw->has('Cash::accountNumber.asset'), 'un investissement sans compte le dit, lu : '.json_encode($fw->get()));

		[, $fw] = $this->buildOtherDebit(CashSetting::CASH_RECEIPTS_NATURE_ASSET, CashSetting::CASH_RECEIPTS_EXPENSE_CLASS);
		$this->assertTrue($fw->has('Cash::accountNumber.asset'), 'une dépense passée en investissement sur son 60 le dit aussi, lu : '.json_encode($fw->get()));

	}

	/**
	 * Le refus porte sur le numéro : une charge ou une immobilisation financière ne passe ni par le formulaire ni
	 * sans la nature, comme l'API la construit.
	 */
	public function testOtherAccountsAreRefused(): void {

		$this->setClock(self::NOW);
		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);

		foreach([
			[CashSetting::CASH_RECEIPTS_NATURE_ASSET, '606', FALSE],
			[NULL, '606', FALSE],
			[NULL, '2615', FALSE],
			[NULL, '275', FALSE],
			[NULL, '60', TRUE],
			[NULL, '2154', TRUE],
		] as [$nature, $accountNumber, $accepted]) {

			[, $fw] = $this->buildOtherDebit($nature, $accountNumber);

			$label = $accountNumber.' avec la nature '.($nature ?? 'non postée');

			$this->assertEquals($accepted, $fw->ok(), $label.', lu : '.json_encode($fw->get()));

			if($accepted === FALSE) {
				// Un investissement coché demande un compte d'investissement : le refus le dit sur le champ du compte
				$step = ($nature === CashSetting::CASH_RECEIPTS_NATURE_ASSET) ? 'asset' : 'cashReceiptsNature';

				$this->assertTrue($fw->has('Cash::accountNumber.'.$step), $label.' : le refus est celui de '.$step);
			}

		}

	}

	/**
	 * Une ligne enregistrée avant le livre sur un autre compte n'est pas rangée d'office : elle garde le champ de
	 * compte, que la nature remplacerait sans pouvoir le dire.
	 */
	public function testOldLineKeepsItsAccount(): void {

		$this->setClock(self::NOW);
		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);

		$eCash = $this->getOtherDebit('512');
		$eCash['id'] = 1;

		$this->assertFalse($eCash->acceptCashReceiptsNature(), 'une ligne sur le 512 ne se range pas par nature');

		$eCash['accountNumber'] = '60';
		$this->assertTrue($eCash->acceptCashReceiptsNature(), 'une ligne en 60 se range par nature');

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->assertFalse($eCash->acceptCashReceiptsNature(), 'en comptabilité complète, jamais');

	}

	public function testRegisterCountsWhatRemainsToImport(): void {

		$this->setClock(self::NOW);
		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);

		$eRegister = $this->createRegisterOpen(100.0);

		$this->assertEquals(0, RegisterLib::countToImport()[$eRegister['id']] ?? 0, 'le solde initial ne s\'importe jamais');

		$eCash = $this->getOtherDebit(CashSetting::CASH_RECEIPTS_EXPENSE_CLASS, $eRegister);
		$eCash['amountIncludingVat'] = 12.0;
		$eCash['description'] = 'Sortie à importer';
		$eCash['status'] = Cash::VALID;

		// Sans build() ni CashLib::create() : le cas pose une ligne validée, que seule la validation du cahier produit
		Cash::model()->insert($eCash);

		$this->assertEquals(1, RegisterLib::countToImport()[$eRegister['id']] ?? 0, 'la ligne validée reste à importer');
		$this->assertEquals(substr($eCash['date'], 0, 7), RegisterLib::getFirstMonthToImport($eRegister), 'l\'import s\'ouvre sur son mois');

		$eCashDraft = $this->getOtherDebit(CashSetting::CASH_RECEIPTS_EXPENSE_CLASS, $eRegister);
		$eCashDraft['amountIncludingVat'] = 5.0;
		$eCashDraft['description'] = 'Sortie à valider';
		$eCashDraft['status'] = Cash::DRAFT;

		// Sans build() ni CashLib::create() : le cas compare une ligne à valider à la ligne validée, le reste du décor n'y change rien
		Cash::model()->insert($eCashDraft);

		$this->assertEquals(1, RegisterLib::countToImport()[$eRegister['id']] ?? 0, 'la ligne à valider ne compte pas parmi celles à importer');

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->assertEquals(0, RegisterLib::countToImport()[$eRegister['id']] ?? 0, 'une année en comptabilité complète ne compte pas');

		$this->setAccountingMode(\financialYear\FinancialYear::CASH_RECEIPTS);

		$this->setStatus(\financialYear\FinancialYear::CLOSE);
		$this->assertEquals(0, RegisterLib::countToImport()[$eRegister['id']] ?? 0, 'un exercice clos ne compte pas, l\'import n\'y écrit pas');
		$this->setStatus(\financialYear\FinancialYear::OPEN);

		CashLib::setImported($eCash, str_repeat('a', 20));
		$this->assertEquals(0, RegisterLib::countToImport()[$eRegister['id']] ?? 0, 'importée, elle ne compte plus');
		$this->assertEquals(NULL, RegisterLib::getFirstMonthToImport($eRegister), 'plus rien à importer, plus de mois');

	}

	/**
	 * Rejoue le POST du panneau de création d'une sortie « Autre », date déjà choisie.
	 *
	 * @return array{Cash, \FailWatch}
	 */
	private function buildOtherDebit(?string $nature, ?string $accountNumber): array {

		$eCash = $this->getOtherDebit(NULL);

		CashLib::fill($eCash);

		$input = [
			'type' => Cash::DEBIT,
			'amountIncludingVat' => 12.34,
			'description' => 'Sortie Ai',
			'accountNumber' => $accountNumber,
			'cashReceiptsNature' => $nature,
		];

		$fw = new \FailWatch();

		$eCash->build(CashLib::getPropertiesCreate()($eCash), $input);

		return [$eCash, $fw];

	}

	private function getOtherDebit(?string $accountNumber, Register $eRegister = new Register()): Cash {

		return new Cash([
			'register' => $eRegister->notEmpty() ? $eRegister : $this->once('register', fn() => $this->createRegister()),
			'source' => Cash::OTHER,
			'type' => Cash::DEBIT,
			'date' => \Clock::date(),
			'accountNumber' => $accountNumber,
			'accountingHash' => NULL,
		]);

	}

	private function setStatus(string $status): void {

		// Sans build() : la clôture d'un exercice passe par ses contrôles, que le cas n'éprouve pas
		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2026'), [
			'status' => $status,
		]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function setAccountingMode(string $accountingMode): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($this->financialYearByYear('2026'), [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		// Au livre, un cahier neuf reçoit son compte au plan, créé au nom de qui crée le cahier
		$this->setAdminOnline();

	}

}
?>
