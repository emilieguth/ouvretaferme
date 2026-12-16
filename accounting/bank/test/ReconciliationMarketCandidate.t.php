<?php
namespace bank;

/**
 * Ce que le panneau de rapprochement propose quand le mouvement est le virement d'un client de marché.
 *
 * Une vente de caisse ne porte pas de client : c'est son marché qui porte le point de vente
 * (`selling\Sale::marketParent`). La liste des règlements candidats suivait la seule colonne
 * `payment.customer`, si bien que le chemin ouvert aux ventes de caisse le 19/08 ne trouvait rien :
 * 9 132 ventes de caisse sur 164 924 portent un client sur la copie de production, et aucune des 580
 * de la structure qui a remonté le cas.
 *
 * Le marché parent entre donc dans la lecture. Avec lui vient ce que le montant seul ne borne pas :
 * un marché porte des dizaines de règlements du même petit montant, la fenêtre de dates et le tri par
 * proximité sont ce qui rend la liste lisible.
 *
 * Lancement : dev/test package=bank file=ReconciliationMarketCandidate
 */
class ReconciliationMarketCandidateTest extends BankFixtureTest {

	const AMOUNT = 14.00;

	public function init(): void {

		parent::init();

		// Le rapprochement lit la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	/** La liste des candidats pour le client du marché, sur un crédit daté du jour. */
	private function listPayments(float $amount = self::AMOUNT, string $date = ''): \Collection {

		return ReconciliationLib::getPaymentCollectionForReconciliation(
			\selling\CustomerLib::getById($this->getCustomerCollective()['id']),
			new \thirdParty\ThirdParty(),
			new Reconciliation([
				'cashflow' => $this->buildCashflow(Cashflow::CREDIT, $amount, $date),
				'amount' => $amount,
				'source' => Reconciliation::SALE,
			]),
		);

	}

	private function contains(\Collection $cPayment, int $paymentId): bool {

		return in_array($paymentId, $cPayment->getIds(), TRUE);

	}

	/** Le cas qui manquait : le règlement d'une vente de caisse sans client est proposé. */
	public function testSaleMarketPaymentWithoutCustomerIsListed(): void {

		$eSaleMarket = $this->createMarket([self::AMOUNT], \Clock::date());

		$paymentId = $this->getMarketSalePayments($eSaleMarket)[0];

		$this->assertTrue(
			\payment\PaymentLib::getById($paymentId)['customer']->empty(),
			'la vente de caisse du décor ne porte pas de client, comme en production',
		);

		$this->assertTrue($this->contains($this->listPayments(), $paymentId), 'son règlement est proposé au rapprochement');

	}

	/**
	 * Contrôle du contrôle : le groupé du marché passait déjà par `payment.customer`, il doit
	 * continuer de passer. Sans lui, un test vert ne prouverait pas que la requête sait encore trouver.
	 * Le décor paie par chèque : le groupé d'un virement est éclaté d'office depuis le 23/09, et ne
	 * serait plus proposé pour une autre raison que celle-ci.
	 */
	public function testCheckGroupIsStillListed(): void {

		$eMethodCheck = self::createMethodByFqn($this->eStructure, \payment\MethodLib::CHECK, 'Chèque');

		$eSaleMarket = $this->createMarket([self::AMOUNT], \Clock::date(), $eMethodCheck);

		$groupId = \payment\Payment::model()
			->select('id')
			->whereSale($eSaleMarket)
			->whereMethod($eMethodCheck)
			->get()['id'];

		$this->assertTrue($this->contains($this->listPayments(), $groupId), 'le règlement groupé du marché par chèque reste proposé');

	}

	/**
	 * Le groupé proposé se nomme comme dans la liste des ventes, qui lit ce que ses ventes de caisse
	 * portent déjà : sans ces sommes, le panneau levait « Undefined array key marketSalesHandled »
	 * (une structure, 03/10/2026).
	 */
	public function testCheckGroupIsNamed(): void {

		$eMethodCheck = self::createMethodByFqn($this->eStructure, \payment\MethodLib::CHECK, 'Chèque');

		$eSaleMarket = $this->createMarket([self::AMOUNT], \Clock::date(), $eMethodCheck);

		$cPayment = $this->listPayments();

		$ePayment = $cPayment->find(fn($ePayment) => $ePayment['sale']->is($eSaleMarket))->first();

		$this->assertTrue($ePayment->notEmpty(), 'le groupé du marché est proposé');
		$this->assertTrue($ePayment->offsetExists('marketSalesHandled'), 'il porte ce que ses ventes de caisse ont déjà réglé');
		$this->assertDiffer('', \payment\PaymentTransactionUi::getSinglePaymentMethodName($ePayment, $cPayment, $ePayment['sale']), 'il se nomme');

	}

	/** Et le groupé d'un virement ne l'est plus, éclaté d'office : ses ventes de caisse le sont à sa place. */
	public function testBankGroupIsNotListed(): void {

		$eSaleMarket = $this->createMarket([self::AMOUNT], \Clock::date());

		$this->assertFalse(
			$this->contains($this->listPayments(), $this->getMarketPaymentGroup($eSaleMarket)['id']),
			'le règlement groupé du marché par virement n\'est pas proposé',
		);

		$this->assertTrue($this->contains($this->listPayments(), $this->getMarketSalePayments($eSaleMarket)[0]), 'sa vente de caisse l\'est');

	}

	/** Hors de la fenêtre, un règlement n'est plus proposé : c'est ce qui borne une liste qui grossit avec l'historique. */
	public function testPaymentOutsideTheWindowIsNotListed(): void {

		$date = date('Y-m-d', strtotime('-'.(\cash\CashSetting::PARTNER_DELAY_RECONCILIATION + 1).' month'));

		$eSaleMarket = $this->createMarket([self::AMOUNT], $date);

		$this->assertTrue(
			$this->contains($this->listPayments(), $this->getMarketSalePayments($eSaleMarket)[0]) === FALSE,
			'un règlement plus vieux que la fenêtre est écarté',
		);

	}

	/** Et dedans, il l'est : sans ce témoin, la fenêtre pourrait tout écarter sans qu'on le voie. */
	public function testPaymentInsideTheWindowIsListed(): void {

		$date = date('Y-m-d', strtotime('-'.(\cash\CashSetting::PARTNER_DELAY_RECONCILIATION - 1).' month'));

		$eSaleMarket = $this->createMarket([self::AMOUNT], $date);

		$this->assertTrue(
			$this->contains($this->listPayments(), $this->getMarketSalePayments($eSaleMarket)[0]),
			'un règlement dans la fenêtre est proposé',
		);

	}

	/** Un règlement qui dépasse le reste de plus que l'écart de la structure (3 €) reste écarté, vente de caisse comprise. */
	public function testPaymentOverTheCashflowAmountIsNotListed(): void {

		$eSaleMarket = $this->createMarket([self::AMOUNT], \Clock::date());

		$this->assertTrue(
			$this->contains($this->listPayments(self::AMOUNT - 3.01), $this->getMarketSalePayments($eSaleMarket)[0]) === FALSE,
			'le règlement dépassant le montant restant à rapprocher est écarté',
		);

	}

}
?>
