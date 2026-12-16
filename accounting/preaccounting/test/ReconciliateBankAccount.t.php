<?php
namespace preaccounting;

/**
 * La tuile « À rapprocher » de l'onglet d'un compte bancaire ne compte que les opérations de ce compte, et
 * la page des rapprochements qu'elle ouvre s'y borne. Avant, la tuile comptait les opérations de tous les
 * comptes sous chaque onglet, et la page les montrait toutes.
 *
 * Deux comptes neufs, une opération à rapprocher sur chacun, posée avec sa suggestion comme dans
 * `ReconciliateWaiting.t.php`. Tout vit dans la transaction du test, et les assertions ne lisent que les
 * comptes du décor : la structure de référence peut porter ses propres propositions.
 *
 * Lancement : dev/test package=preaccounting file=ReconciliateBankAccount
 */
class ReconciliateBankAccountTest extends \proof\ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);
		$this->connectAs(\structure\Role::FULL);

	}

	/** Chaque compte compte ses opérations, et la page bornée à un compte ne montre que les siennes. */
	public function testEachBankAccountCountsItsOperations(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		[$eBankAccountFirst, $eCashflowFirst, $eBankAccountSecond, $eCashflowSecond] = $this->createTwoAccounts();

		$waiting = ReconciliateLib::getWaitingIds($this->getStructureFull());

		$this->assertEquals(1, $waiting['bankAccount'][$eBankAccountFirst['id']] ?? NULL, 'le premier compte compte sa seule opération');
		$this->assertEquals(1, $waiting['bankAccount'][$eBankAccountSecond['id']] ?? NULL, 'le second aussi, et non celles des deux');

		$first = ReconciliateLib::getWaiting($this->getStructureFull(), 'all', $eBankAccountFirst);

		$this->assertEquals([$eCashflowFirst['id']], $first['cCashflow']->getIds(), 'bornée au premier compte, la page ne montre que son opération');
		$this->assertEquals(0, $first['cCash']->count(), 'aucune ligne de caisse sur une page bornée à un compte');
		$this->assertEquals(1, $first['counts']['all'], 'l\'onglet Tout compte la seule opération du compte');
		$this->assertEquals(1, $first['counts']['sale'] + $first['counts']['purchase'] + $first['counts']['proof'], 'les onglets se comptent sur le compte');

		$second = ReconciliateLib::getWaiting($this->getStructureFull(), 'all', $eBankAccountSecond);

		$this->assertEquals([$eCashflowSecond['id']], $second['cCashflow']->getIds(), 'bornée au second compte, la page ne montre que la sienne');

		$all = ReconciliateLib::getWaiting($this->getStructureFull());

		$this->assertTrue($all['cCashflow']->offsetExists($eCashflowFirst['id']) and $all['cCashflow']->offsetExists($eCashflowSecond['id']), 'sans compte, la page montre les opérations des deux comptes');

	}

	/** Un geste qui retire l'opération d'un compte ne redessine que la tuile de ce compte. */
	public function testAGestureRefreshesTheTileOfItsAccount(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		[$eBankAccountFirst, , $eBankAccountSecond, , $eSuggestionSecond] = $this->createTwoAccounts();

		$before = ReconciliateLib::getWaitingIds($this->getStructureFull());

		// Sans build() : le statut d'une suggestion n'a pas de formulaire, seul le geste d'ignorer l'écrit
		Suggestion::model()->update($eSuggestionSecond, ['status' => Suggestion::REJECTED]);

		$after = ReconciliateLib::getWaitingIds($this->getStructureFull());

		$selectors = array_column(ReconciliateUi::getRefresh($this->getStructureFull(), $before, $after), 1, 0);

		$selectorSecond = '#'.\bank\CashflowUi::getReconciliateTileId($eBankAccountSecond);

		$this->assertTrue(array_key_exists($selectorSecond, $selectors), 'la tuile du second compte se redessine');
		$this->assertTrue(array_key_exists($selectorSecond, $selectors) and $selectors[$selectorSecond] === NULL, 'et se masque, le compte n\'ayant plus rien à rapprocher');
		$this->assertFalse(array_key_exists('#'.\bank\CashflowUi::getReconciliateTileId($eBankAccountFirst), $selectors), 'celle du premier compte ne bouge pas');

	}

	/**
	 * @return array{0: \bank\BankAccount, 1: \bank\Cashflow, 2: \bank\BankAccount, 3: \bank\Cashflow, 4: Suggestion}
	 */
	private function createTwoAccounts(): array {

		$eBankAccountFirst = $this->getBankAccount();
		$eCashflowFirst = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Opération du premier compte', '2026-10-02');
		$this->createSuggestion($eCashflowFirst);

		$eBankAccountSecond = \bank\BankFixtureTest::createBankAccount();
		$eCashflowSecond = $this->createBankCashflow(\bank\Cashflow::DEBIT, -$this->getAmount(), 'Opération du second compte', '2026-10-03');

		// Le compte d'un mouvement vient de l'import, aucun geste du produit ne l'écrit (`createBankCashflow()`)
		$eCashflowSecond['account'] = $eBankAccountSecond;
		\bank\Cashflow::model()->select('account')->update($eCashflowSecond);

		$eSuggestionSecond = $this->createSuggestion($eCashflowSecond);

		return [$eBankAccountFirst, $eCashflowFirst, $eBankAccountSecond, $eCashflowSecond, $eSuggestionSecond];

	}

	private function createSuggestion(\bank\Cashflow $eCashflow): Suggestion {

		$eSuggestion = new Suggestion([
			'cashflow' => $eCashflow,
			'payment' => new \payment\Payment(),
			'invoice' => new \selling\Invoice(),
			'invoicing' => $this->createInvoicing(),
			'source' => Suggestion::INVOICING,
			'paymentMethod' => $this->getMethod(),
			'status' => Suggestion::WAITING,
			'reason' => new \Set([Suggestion::AMOUNT => TRUE]),
			'confidence' => 3,
			'weight' => 100,
			'createdAt' => \Clock::datetime(),
		]);

		// Sans build() : une suggestion n'a pas de formulaire, seul le calcul de la préaccounting l'écrit
		Suggestion::model()->insert($eSuggestion);

		return $eSuggestion;

	}

	private function createInvoicing(): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);
		$amount = $this->getAmount();

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::IN,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'COMPTE-'.$partnerId,
			'type' => 380,
			'date' => \Clock::date(),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => $amount,
			'priceIncludingVat' => $amount,
			'netPriceIncludingVat' => $amount,
			'paymentAmount' => NULL,
			'paymentStatus' => NULL,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_APPROVED,
			'createdAt' => \Clock::datetime(),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	private function getAmount(): float {

		do {
			$amount = random_int(100000, 999999) / 100;
		} while(
			\bank\Cashflow::model()->whereAmount('IN', [$amount, -$amount])->exists() or
			\cash\Cash::model()->whereAmountIncludingVat($amount)->exists() or
			\journal\Operation::model()->whereAmount($amount)->exists()
		);

		return $amount;

	}

}
