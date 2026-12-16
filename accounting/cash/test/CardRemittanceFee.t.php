<?php
namespace cash;

/**
 * La commission d'une remise carte, créée à l'entrée de la remise dans un cahier carte tenu à la main.
 *
 * La banque crédite la remise nette de sa commission, et certaines en donnent le détail dans le libellé,
 * « Remise cb <contrat> Brut 73,20e - com 0,28e - nb… ». Quand le brut moins la commission tombe au
 * centime sur le crédit, l'entrée de la remise au cahier y ajoute une ligne de frais de la commission.
 * Partout ailleurs, rien de plus qu'avant.
 *
 * Les libellés du décor reprennent la forme relevée en dev le 01/11 sur trois structures,
 * sans aucun de leurs contrats ni de leurs noms. Tout se monte dans la transaction de la méthode.
 *
 * Lancement : dev/test package=cash file=CardRemittanceFee
 */
class CardRemittanceFeeTest extends RegisterFixtureTest {

	/**
	 * Le mode « Carte bancaire » de la structure, activé dans la transaction s'il ne l'est pas. Aucun mode
	 * semé ne peut le remplacer : `UNIQUE [structure, fqn]` l'interdit, et c'est son `fqn` que lit
	 * `Register::acceptCardFee()`.
	 */
	protected function getMethod(): \payment\Method {

		return $this->once('methodCard', function() {

			$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CARD);

			$this->assertTrue($eMethod->notEmpty(), 'la structure '.static::STRUCTURE.' porte un mode « Carte bancaire », que le décor lit sans le créer');

			if($eMethod['status'] !== \payment\Method::ACTIVE) {
				$eMethod['status'] = \payment\Method::ACTIVE;
				// Sans build() : le mode existe déjà, seul son statut change, et le décor veut ce mode-là, pas un autre
				\payment\MethodLib::update($eMethod, ['status']);
			}

			return $eMethod;

		});

	}

	/** Les lignes vivantes du cahier, hors solde initial, par source. */
	private function getCashes(Register $eRegister): \Collection {

		return Cash::model()
			->select(Cash::getSelection())
			->whereRegister($eRegister)
			->whereSource('!=', Cash::INITIAL)
			->whereStatus('!=', Cash::DELETED)
			->getCollection(index: 'source');

	}

	private function getFee(Register $eRegister): Cash {

		return $this->getCashes($eRegister)[Cash::BUY_MANUAL] ?? new Cash();

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		// Sans build() : le test éprouve les quatre régimes sur le même exercice, dont l'écran refuserait
		// de changer la tenue dès qu'il porte des écritures
		\financialYear\FinancialYear::model()
			->where('startDate', '<=', \Clock::date())
			->where('endDate', '>=', \Clock::date())
			->update([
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

	public function testFeeOnExactRemittance(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime($accountingMode, $hasVat);

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$eRegister = $this->createRegisterOpen(hasAccounts: TRUE);
			$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 72.92, 'Remise cb 0000000 Brut 73,20e - com 0,28e - nb 1 facturette');

			$eCash = SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id']);

			$this->assertTrue($eCash->notEmpty(), $label.'la remise entre au cahier');

			$cCash = $this->getCashes($eRegister);

			$this->assertEquals(2, $cCash->count(), $label.'la remise et sa commission');
			$this->assertEquals(72.92, $cCash[Cash::BANK_CASHFLOW]['amountIncludingVat'], $label.'la remise à son montant crédité');

			$eCashFee = $cCash[Cash::BUY_MANUAL] ?? new Cash();

			if($this->assertDecorPresent($eCashFee->notEmpty(), $label.'une ligne de frais') === FALSE) {
				return;
			}

			$this->assertEquals(0.28, $eCashFee['amountIncludingVat'], $label.'de la commission du libellé');
			$this->assertEquals(Cash::DEBIT, $eCashFee['type'], $label.'en sortie');
			$this->assertEquals(0.0, $eCashFee['vat'], $label.'sans TVA');
			$this->assertEquals(0.28, $eCashFee['amountExcludingVat'], $label.'HT égal au TTC');
			$this->assertEquals($cCash[Cash::BANK_CASHFLOW]['date'], $eCashFee['date'], $label.'à la date de la remise');
			$this->assertTrue($eCashFee['cashflow']->empty(), $label.'sans opération bancaire, que seule la remise porte');
			$this->assertTrue($eCashFee['transaction']->empty(), $label.'sans transaction de partenaire');
			$this->assertTrue($eCashFee['thirdParty']->empty(), $label.'sans tiers');
			$this->assertEquals('Commission de la remise carte du '.\util\DateUi::numeric($eCashFee['date']), $eCashFee['description'], $label.'au libellé de la remise');

			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);
			$this->assertEquals((string)CashSetting::getFeeAccountClass($isCashReceipts), $eCashFee['accountNumber'], $label.'sur le compte de frais de la tenue');

		});

	}

	/**
	 * Le compte choisi sur le cahier prime sur celui de la tenue. `build()` aurait vérifié que le compte est de la
	 * classe des frais : le décor pose directement un compte de cette classe, ce qui est ici le cas éprouvé.
	 */
	public function testFeeOnRegisterAccount(): void {

		$eRegister = $this->createRegisterOpen(hasAccounts: TRUE);

		$eRegister['feeAccountNumber'] = CashSetting::getFeeAccountClass(FALSE).'80000';
		RegisterLib::update($eRegister, ['feeAccountNumber']);

		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 123.33, 'Remise cb 0000000 Brut 123,80e - com 0,47e - nb 2');

		SuggestionLib::import(RegisterLib::getById($eRegister['id']), Cash::BANK_CASHFLOW, $eCashflow['id']);

		$this->assertEquals($eRegister['feeAccountNumber'], $this->getFee($eRegister)['accountNumber'] ?? NULL, 'la commission sur le compte de frais du cahier');

	}

	public function testThousandsSeparator(): void {

		foreach([' ', "\u{00A0}", "\u{202F}"] as $separator) {

			$eRegister = $this->createRegisterOpen();
			$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 1022.62, 'Remise cb 0000000 Brut 1'.$separator.'026,52e - com 3,90e - nb 12');

			SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id']);

			$this->assertEquals(3.90, $this->getFee($eRegister)['amountIncludingVat'] ?? NULL, 'le brut au millier séparé par '.bin2hex($separator).' est lu');

		}

	}

	public function testReading(): void {

		$this->assertEquals(0.28, SuggestionLib::getCardFee('Remise cb 0000000 Brut 73,20e - com 0,28e - nb 1', 72.92), 'la forme relevée');
		$this->assertEquals(1.11, SuggestionLib::getCardFee('REMISE CB 0000000 BRUT 293e - COM 1,11e', 291.89), 'sans décimales au brut, en capitales');
		$this->assertEquals(NULL, SuggestionLib::getCardFee('Remise cb 0000000 Brut 73,20e - com 0,28e', 72.93), 'un centime d\'écart');
		$this->assertEquals(NULL, SuggestionLib::getCardFee('Remise cb 0000000 Brut 73,20e - com 0,00e', 73.20), 'une commission nulle');
		$this->assertEquals(NULL, SuggestionLib::getCardFee('Remise cb 0000000 72,92e', 72.92), 'sans le détail');
		$this->assertEquals(NULL, SuggestionLib::getCardFee(NULL, 72.92), 'sans libellé');

	}

	public function testNoFeeWhenCentOff(): void {

		$eRegister = $this->createRegisterOpen();
		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 72.93, 'Remise cb 0000000 Brut 73,20e - com 0,28e - nb 1');

		$eCash = SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id']);

		$this->assertTrue($eCash->notEmpty(), 'la remise entre au cahier');
		$this->assertEquals([Cash::BANK_CASHFLOW], array_keys($this->getCashes($eRegister)->getArrayCopy()), 'sans commission quand le compte ne tombe pas au centime');

	}

	public function testNoFeeOnPartialImport(): void {

		$eRegister = $this->createRegisterOpen();
		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 72.92, 'Remise cb 0000000 Brut 73,20e - com 0,28e - nb 1');

		SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id'], 50.00);
		SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id']);

		$cCash = Cash::model()
			->select(['source'])
			->whereRegister($eRegister)
			->whereStatus('!=', Cash::DELETED)
			->whereSource(Cash::BUY_MANUAL)
			->getCollection();

		$this->assertEquals(0, $cCash->count(), 'une remise entrée en deux fois ne reçoit aucune commission');

	}

	public function testNoFeeOnOtherRegister(): void {

		$eRegister = $this->createRegisterOpen(eMethod: $this->createMethod());
		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 72.92, 'Remise cb 0000000 Brut 73,20e - com 0,28e - nb 1');

		SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id']);

		$this->assertTrue($this->getFee($eRegister)->empty(), 'un cahier qui n\'est pas sur la carte bancaire ne reçoit pas de commission');

	}

	/**
	 * Supprimer la ligne de la remise remet l'opération en attente, et la ligne de frais reste au cahier, rien ne
	 * la reliant à la remise. La seconde entrée de la même opération n'en crée pas une autre.
	 */
	public function testSecondEntryCreatesNoFee(): void {

		$eRegister = $this->createRegisterOpen();
		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 72.92, 'Remise cb 0000000 Brut 73,20e - com 0,28e - nb 1');

		$eCash = SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id']);

		$this->assertTrue(SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id'])->empty(), 'une remise au cahier ne s\'y déverse pas une seconde fois');

		CashLib::delete(CashLib::getById($eCash['id']));

		$this->assertTrue(SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id'])->notEmpty(), 'la remise supprimée entre de nouveau');

		$cCashFee = Cash::model()
			->select(['id'])
			->whereRegister($eRegister)
			->whereSource(Cash::BUY_MANUAL)
			->whereStatus('!=', Cash::DELETED)
			->getCollection();

		$this->assertEquals(1, $cCashFee->count(), 'une seule commission pour deux entrées de la même remise');

	}

	/**
	 * Une remise déjà portée par une ligne de caisse avant que la commission ne soit créée d'office, ici une ligne
	 * supprimée posée sans le Lib, puisque le Lib d'aujourd'hui créerait la commission : `create()` aurait vérifié
	 * la ligne, et c'est précisément l'état d'avant le lot que le cas éprouve.
	 */
	public function testEntryBeforeDeliveryCreatesNoFee(): void {

		$eRegister = $this->createRegisterOpen();
		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, 72.92, 'Remise cb 0000000 Brut 73,20e - com 0,28e - nb 1');

		$eCashBefore = new Cash([
			'register' => $eRegister,
			'date' => \Clock::date(),
			'amountIncludingVat' => 72.92,
			'type' => Cash::DEBIT,
			'source' => Cash::BANK_CASHFLOW,
			'cashflow' => $eCashflow,
			'status' => Cash::DELETED,
		]);

		Cash::model()->insert($eCashBefore);

		$this->assertTrue(SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id'])->notEmpty(), 'la remise entre au cahier');
		$this->assertTrue($this->getFee($eRegister)->empty(), 'sans commission pour une remise déjà entrée une fois');

	}

	/**
	 * Un cahier relié tient ses frais de son partenaire : il ne reçoit jamais celle d'une remise, et le compte de frais
	 * ne lui est proposé que s'il est relié à Stripe par la connexion de la structure, comme avant le lot.
	 */
	public function testLinkedRegisters(): void {

		$eMethodCard = new \payment\Method(['fqn' => \payment\MethodLib::CARD]);
		$eMethodSumup = new \payment\Method(['fqn' => \payment\MethodLib::SUMUP_CARD]);
		$eMethodStripe = new \payment\Method(['fqn' => \payment\MethodLib::ONLINE_CARD]);

		$build = fn(\payment\Method $eMethod, array $partner = []) => new Register($partner + [
			'paymentMethod' => $eMethod,
			'stripe' => NULL,
			'sumup' => NULL,
			'hasAccounts' => TRUE,
		]);

		$registers = [
			'carte' => [$build($eMethodCard), TRUE],
			'carte reliée à SumUp' => [$build($eMethodCard, ['sumup' => 1]), FALSE],
			'SumUp' => [$build($eMethodSumup, ['sumup' => 1]), FALSE],
			'Stripe' => [$build($eMethodStripe, ['stripe' => 1]), FALSE],
		];

		foreach($registers as $name => [$eRegister, $accepted]) {
			$this->assertEquals($accepted, $eRegister->acceptCardFee(), 'commission de remise sur le cahier '.$name);
		}

		$isCashReceipts = \financialYear\FinancialYearLib::getFinancialYearForDate(\Clock::date(), new \Collection())->isCashReceipts();

		if($this->assertDecorPresent($isCashReceipts === FALSE, 'un exercice du jour en comptabilité d\'engagement, où le cahier demande ses comptes') === FALSE) {
			return;
		}

		$hasFeeAccount = fn(Register $eRegister) => in_array('feeAccountNumber', RegisterLib::getPropertiesUpdate('preaccounting')($eRegister), TRUE);

		$this->assertTrue($hasFeeAccount($registers['carte'][0]), 'le compte de frais proposé au cahier carte');
		$this->assertTrue($hasFeeAccount($registers['Stripe'][0]), 'le compte de frais toujours proposé au cahier Stripe');
		$this->assertFalse($hasFeeAccount($registers['SumUp'][0]), 'pas au cahier SumUp');
		$this->assertFalse($hasFeeAccount($build(new \payment\Method(['fqn' => NULL]))), 'pas à un cahier d\'un autre mode');

	}

}
?>
