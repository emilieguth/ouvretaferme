<?php
namespace bank;

/**
 * Une vente au panier que son client peut encore payer en ligne ne se rapproche pas d'une opération bancaire.
 *
 * Relevé le 09/12/2026 par la passe sécurité du chantier abonnement : les listes du panneau ne proposent qu'une vente
 * confirmée, préparée ou livrée, mais l'enregistrement ne relisait que `Sale::acceptReconciliate()`, qui ne regardait
 * que les montants. Un POST forgé (`source=sale`, `sale=<id du panier>`) rapprochait donc le virement d'un panier en
 * cours, et le client pouvait encore le payer par carte : deux règlements pour une vente. La règle d'état vit
 * désormais sur la vente (`Sale::isBasketOpen()` lu par `acceptReconciliate()`), que lisent l'enregistrement
 * (`ReconciliationLib::create()`), les avoirs et documents cochés en plus (`creditNotes`, `others`) et le
 * rapprochement d'un virement d'abonnement de la 3994 (`\subscription\SubscriptionLib::reconciliate()`).
 *
 * Deux paniers ouverts, ceux que `isBasketOpen()` décrit : la souscription d'abonnement en boutique, sans date de
 * boutique (`\pass\PassLib::createBasket()`), et le panier d'une date qui prend encore des commandes. Témoins : une
 * vente livrée se rapproche, et le panier d'une date fermée, que son client ne paie plus, garde la règle des montants.
 *
 * Le refus tombe avant toute écriture, sans lire l'exercice : il ne dépend pas du régime, d'où un seul régime joué,
 * celui de F5 au jour du test.
 *
 * Lancement : dev/test package=bank file=ReconciliationBasket
 */
class ReconciliationBasketTest extends ReconciliationFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const AMOUNT = 24.50;

	/** Une boutique privée de la structure du décor, sans `build()` qui jugerait le formulaire. */
	private function createShop(): \shop\Shop {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new \shop\Shop([
			'name' => 'Boutique du rapprochement '.uniqid(),
			'fqn' => 'test-reconciliation-basket-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => \shop\Shop::PRIVATE,
			'shared' => FALSE,
		]);

		\shop\ShopLib::create($eShop);

		return $eShop;

	}

	/**
	 * Une date de la boutique, ouverte aux commandes ou fermée depuis la veille. Sans `build()`, qui refuserait une
	 * fermeture passée.
	 */
	private function createDate(\shop\Shop $eShop, bool $open): \shop\Date {

		$eDate = new \shop\Date([
			'shop' => $eShop,
			'type' => \shop\Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => \shop\Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', \Clock::shift('-3 days')),
			'orderEndAt' => date('Y-m-d H:i:s', \Clock::shift($open ? '+1 day' : '-1 day')),
			'deliveryDate' => date('Y-m-d', \Clock::shift('+2 days')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog',
		]);

		\shop\DateLib::create($eDate);

		return $eDate;

	}

	/** Un panier sans règlement, de la boutique et de la date données. */
	private function createBasket(\shop\Shop $eShop, \shop\Date $eDate): \selling\Sale {

		return $this->createSale(self::AMOUNT, \Clock::date(), withPayment: FALSE, properties: [
			'preparationStatus' => \selling\Sale::BASKET,
			'shop' => $eShop,
			'shopDate' => $eDate,
		]);

	}

	/**
	 * Le rapprochement tel qu'un POST le forge : la vente désignée par son identifiant, sans règlement, pour son
	 * montant et par virement, construit par le `build()` de la page.
	 */
	private function buildForSale(\selling\Sale $eSale, Cashflow $eCashflow): Reconciliation {

		$eReconciliation = new Reconciliation([
			'source' => Reconciliation::SALE,
			'payment' => new \payment\Payment(),
		]);

		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'sale' => $eSale['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => self::AMOUNT,
		]);

		return $eReconciliation;

	}

	/**
	 * Le `build()` laisse passer le panier, que la page ne propose jamais : l'enregistrement le refuse par
	 * `acceptReconciliate()`, avant toute écriture.
	 */
	private function assertRefused(\selling\Sale $eSale, string $label): void {

		$eSale = ReconciliationLib::getSaleForStructure($eSale['id']);

		$this->assertTrue($eSale->isBasketOpen(), $label.' : le décor, un panier que son client peut encore payer');
		$this->assertFalse($eSale->acceptReconciliate(), $label.' : la vente refuse le rapprochement');

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement '.$label);

		$fw = new \FailWatch();
		$eReconciliation = $this->buildForSale($eSale, $eCashflow);

		// Un refus du build() pour une autre raison laisserait l'enregistrement sans épreuve
		if($this->assertTrue($fw->ok(), $label.' : le build() laisse passer le panier, que la page ne propose pas') === FALSE) {
			return;
		}

		$this->assertWriteRefused(fn() => ReconciliationLib::create($eReconciliation), $label.' : le POST forgé est refusé à l\'enregistrement');

		$this->assertEquals(NULL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], $label.' : l\'opération reste à rapprocher');
		$this->assertEquals(0, \payment\Payment::model()->whereSale($eSale)->count(), $label.' : aucun règlement n\'est posé sur le panier');

	}

	private function assertAccepted(\selling\Sale $eSale, string $label): void {

		$eSale = ReconciliationLib::getSaleForStructure($eSale['id']);

		$this->assertTrue($eSale->acceptReconciliate(), $label.' : la vente accepte le rapprochement');

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'Virement '.$label);

		$fw = new \FailWatch();
		$eReconciliation = $this->buildForSale($eSale, $eCashflow);

		$this->assertTrue($fw->ok(), $label.' : le rapprochement passe le build()');

		ReconciliationLib::create($eReconciliation);

		$this->assertEquals(Cashflow::TOTAL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], $label.' : l\'opération est soldée');
		$this->assertEquals(1, \payment\Payment::model()->whereSale($eSale)->whereCashflow($eCashflow)->count(), $label.' : le règlement rapproché est posé sur la vente');

	}

	/** La souscription d'un abonnement en boutique qui attend son paiement, sans date de boutique. */
	public function testBasketWithoutDateIsRefused(): void {

		$this->assertRefused($this->createBasket($this->createShop(), new \shop\Date()), 'souscription au panier');

	}

	public function testBasketOfAnOpenDateIsRefused(): void {

		$eShop = $this->createShop();

		$this->assertRefused($this->createBasket($eShop, $this->createDate($eShop, open: TRUE)), 'panier d\'une date ouverte');

	}

	/** Coché en plus d'un document, le panier est refusé par l'étape `others` du `build()`. */
	public function testBasketCheckedAsOtherIsRefused(): void {

		$eSaleBasket = $this->createBasket($this->createShop(), new \shop\Date());
		$eSale = $this->createSale(self::AMOUNT, \Clock::date(), withPayment: FALSE);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, 2 * self::AMOUNT, 'Virement de deux ventes');

		$fw = new \FailWatch();

		$eReconciliation = new Reconciliation([
			'source' => Reconciliation::SALE,
			'payment' => new \payment\Payment(),
		]);

		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'sale' => $eSale['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => self::AMOUNT,
			'others' => [Reconciliation::SALE.'-'.$eSaleBasket['id']],
		]);

		$this->assertTrue($fw->has('Reconciliation::others.check'), 'le panier coché en plus de la vente est refusé');

	}

	/** Témoin : une vente livrée sans règlement se rapproche. */
	public function testDeliveredSaleIsAccepted(): void {

		$this->assertAccepted($this->createSale(self::AMOUNT, \Clock::date(), withPayment: FALSE), 'vente livrée');

	}

	/** Témoin : le panier d'une date fermée, que son client ne paie plus en ligne, garde la règle des montants. */
	public function testBasketOfAClosedDateKeepsTheAmountRule(): void {

		$eShop = $this->createShop();
		$eSale = ReconciliationLib::getSaleForStructure($this->createBasket($eShop, $this->createDate($eShop, open: FALSE))['id']);

		$this->assertFalse($eSale->isBasketOpen(), 'le décor, un panier dont la date ne prend plus de commandes');
		$this->assertTrue($eSale->acceptReconciliate(), 'la vente garde la règle des montants');

	}

}
?>
