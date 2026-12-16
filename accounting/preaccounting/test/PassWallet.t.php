<?php
namespace preaccounting;

/**
 * La souscription d'un abonnement réglé par la cagnotte du client (offre `WALLET`), dans les quatre régimes.
 *
 * La vente de la souscription naît livrée, sans facture ni règlement (`\pass\PassLib::buildPayment()`), et chaque
 * livraison faite débite sa part de la cagnotte (`\pass\PassLib::debitWallet()`). La part est le prix d'une livraison
 * faite et non un acompte, versé avant l'opération (CGI, art. 269, 2, a ; CGI, art. 289, I, 1, c) : aucune facture
 * d'acompte ne naît, et la part entre en comptabilité par l'import du règlement de la cagnotte, seul (avis du
 * 05/12/2026). La vente elle-même n'entre ni dans l'export des ventes sans facture, ni dans les
 * ventes livrées sans règlement : elle y serait comptée une seconde fois.
 *
 * Lancement : dev/test package=preaccounting file=PassWallet
 */
class PassWalletTest extends FecFixtureTest {

	/** L'assujettissement de la structure avant le cas, que la transaction ne rend pas à sa mémoire. */
	private bool $hasVat;

	public function setUp(): void {

		parent::setUp();

		$this->hasVat = \structure\Structure::getConnected()->conf()['hasVat'];

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVat;

	}

	/**
	 * Souscrite, la vente est livrée sans facture ni règlement : ni l'export des ventes sans facture ni les ventes livrées
	 * sans règlement ne la lisent. Une livraison faite débite 5,00 € de la cagnotte, par un seul règlement, sans facture
	 * d'acompte, et la vente reste hors des deux.
	 */
	public function testSubscriptionOutOfSaleExportsEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			// L'offre et l'abonnement portent `createdBy`
			$this->setAdminOnline();

			$ePass = $this->subscribe($this->createOffer());
			$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

			$this->assertEquals(\selling\Sale::DELIVERED, $eSale['preparationStatus'], $label.' : la souscription naît livrée');
			$this->assertTrue($eSale['invoice']->empty(), $label.' : sans facture');
			$this->assertEquals(0.0, $this->getPaid($eSale), $label.' : sans règlement');

			$this->assertOutOfSaleExports($eSale, $label.', souscrite');

			$this->creditWallet($eSale['customer'], 10.0);

			$this->assertTrue($this->deliver($ePass, 1), $label.' : la 1re livraison faite');

			$this->assertEquals(5.0, $this->getPaid($eSale), $label.' : la part de la livraison débitée');
			$this->assertEquals(1, \payment\Payment::model()->whereSale($eSale)->whereStatus(\payment\Payment::PAID)->whereMethodWallet('!=', NULL)->count(), $label.' : un seul règlement, par la cagnotte');
			$this->assertEquals(0, \selling\Invoice::model()->whereDepositSale($eSale)->count(), $label.' : aucune facture d\'acompte');
			$this->assertTrue(\selling\SaleLib::getById($eSale['id'])['invoice']->empty(), $label.' : toujours sans facture');

			$this->assertOutOfSaleExports($eSale, $label.', une part débitée');

		});

	}

	/** Témoin : une souscription réglée à la souscription, sans règlement noté, reste dans les ventes livrées sans règlement. */
	public function testSubscriptionPaidAtSubscribeStillUnpaid(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAdminOnline();

		$ePass = $this->subscribe($this->createOffer(\pass\Offer::SUBSCRIPTION));
		$eSale = \selling\SaleLib::getById($ePass['sale']['id']);

		$this->assertTrue($this->isUnpaid($eSale), 'la souscription réglée à la souscription, sans règlement, est une vente livrée sans règlement');
		$this->assertEquals(1, SaleLib::filterForAccountingCheck($this->getStructureAccounting(), new \Search(['ids' => [$eSale['id']]]))->select(['id'])->getCollection()->count(), 'et entre dans l\'export des ventes sans facture');

	}

	private function assertOutOfSaleExports(\selling\Sale $eSale, string $label): void {

		$this->assertEquals(0, SaleLib::filterForAccountingCheck($this->getStructureAccounting(), new \Search(['ids' => [$eSale['id']]]))->select(['id'])->getCollection()->count(), $label.' : hors de l\'export des ventes sans facture');
		$this->assertFalse($this->isUnpaid($eSale), $label.' : hors des ventes livrées sans règlement');

	}

	private function isUnpaid(\selling\Sale $eSale): bool {

		return ResumeLib::getUnpaidSales($this->getStructureAccounting(), \Clock::date(), \Clock::date())
			->find(fn(\selling\Sale $eSaleUnpaid) => $eSaleUnpaid->is($eSale))
			->notEmpty();

	}

	private function getPaid(\selling\Sale $eSale): float {

		return round(\payment\Payment::model()
			->select(['amountIncludingVat'])
			->whereSale($eSale)
			->whereStatus(\payment\Payment::PAID)
			->getCollection()
			->sum('amountIncludingVat'), 2);

	}

	private function creditWallet(\selling\Customer $eCustomer, float $amount): void {

		\payment\WalletLib::create(new \payment\Wallet([
			'customer' => $eCustomer,
			'structure' => $this->getStructureFull(),
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => $amount,
		]));

	}

	// « Marquer livrée » sur la livraison de rang `$position`, comme la page la joue
	private function deliver(\pass\Pass $ePass, int $position): bool {

		$eDelivery = \pass\Delivery::model()
			->select(\pass\Delivery::getSelection() + ['pass' => \pass\Pass::getSelection()])
			->wherePass($ePass)
			->wherePosition($position)
			->get();

		return \pass\DeliveryLib::done($eDelivery);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans build() : il vérifierait que l'assujettissement est posé et, pour un changement daté, la confirmation de
		// l'historique remplacé ; le décor l'écrit d'emblée, sans date d'effet ni historique à remplacer
		\structure\Configuration::model()
			->whereStructure($this->getStructureFull())
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Une offre de 30,00 € en 6 livraisons hebdomadaires, sur deux produits de taux différents. */
	private function createOffer(string $paymentMode = \pass\Offer::WALLET): \pass\Offer {

		$eStructure = $this->getStructureFull();

		$eProductReduced = $this->createProduct('Courgette du décor');
		$eProductNormal = $this->createProduct('Fleurs du décor');

		// Sans build() : le décor veut un second taux, que le formulaire du produit poserait par la même colonne
		\product\Product::model()->update($eProductNormal, ['vat' => array_search(20.0, \product\ProductSetting::getVatRates($eStructure), TRUE)]);

		$numbers = [
			$eProductReduced['id'] => 2,
			$eProductNormal['id'] => 1,
		];

		$eOffer = new \pass\Offer([
			'structure' => $eStructure,
		]);

		$fw = new \FailWatch();

		$eOffer->build(\pass\OfferLib::getPropertiesCreate(), [
			'name' => 'Panier du décor cagnotte',
			'type' => \pass\Offer::DATES,
			'deliveries' => 6,
			'frequency' => \pass\Offer::W1,
			'weekday' => 2,
			'dates' => NULL,
			'price' => 30.0,
			'paymentMode' => $paymentMode,
		], new \PropertyList('create'));

		$eOffer['cOfferProduct'] = \pass\OfferLib::buildProducts($eOffer, array_keys($numbers), $numbers);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Offre refusée : '.json_encode($fw->get())));

		\pass\OfferLib::create($eOffer);

		$eOffer = \pass\OfferLib::getById($eOffer['id']);
		$eOffer['cOfferProduct'] = \pass\OfferProduct::model()
			->select(\pass\OfferProduct::getSelection())
			->whereOffer($eOffer)
			->getCollection(index: 'id');

		return $eOffer;

	}

	// Sans mode ni date de règlement : l'abonnement réglé par la cagnotte n'en prend pas, l'autre reste à régler
	private function subscribe(\pass\Offer $eOffer): \pass\Pass {

		$ePass = new \pass\Pass([
			'structure' => $this->getStructureFull(),
			'offer' => $eOffer,
		]);

		$fw = new \FailWatch();

		$ePass->build(\pass\PassLib::getPropertiesCreate(), [
			'customer' => $this->createCustomerWithThirdParty()['id'],
			'startAt' => \pass\OfferLib::getStarts($eOffer)[0],
			'price' => $eOffer['price'],
		], new \PropertyList('create'));

		\pass\PassLib::buildPayment($ePass, ['payments' => 1]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Souscription refusée : '.json_encode($fw->get())));

		\pass\PassFixtureTest::runDepositsWithoutPdf($this->getStructureFull(), fn() => \pass\PassLib::subscribe($ePass));

		return \pass\PassLib::getById($ePass['id']);

	}

}
?>
