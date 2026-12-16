<?php
namespace pass;

/**
 * Chaque vente qu'un abonnement crée chez une structure non assujettie : la souscription, au panneau et au panier de la
 * boutique, la vente d'une livraison faite, créée d'avance ou débitée de la cagnotte, et l'avoir d'une livraison annulée
 * ou d'une résiliation. Chacune s'écrit sans TVA, ses articles au code d'exonération (`ItemLib::prepareCreate()`), qui
 * se lit sur l'application de la TVA de la vente. L'avoir prend le régime de la souscription qu'il corrige, type, taxes
 * et TVA, même quand le client ou la structure en ont changé depuis.
 *
 * L'avoir calcule ses articles avant de s'écrire (`\selling\SaleLib::acceptCreditNoteRemaining()`), quand les autres
 * ventes s'écrivent d'abord : c'est le chemin qui levait « Unhandled match case NULL ».
 *
 * Décor : la structure du décor rendue non assujettie dans la transaction de la méthode, sa configuration mémoïsée
 * remise en tearDown().
 *
 * Lancement : dev/test package=pass file=WithoutVat
 */
class WithoutVatTest extends WalletFixtureTest {

	private ?bool $hasVatInitial = NULL;

	public function setUp(): void {

		parent::setUp();

		$this->hasVatInitial = $this->eStructure->conf()['hasVat'];

		$this->setHasVat(FALSE);

	}

	public function tearDown(): void {

		$this->eStructure->conf()['hasVat'] = $this->hasVatInitial;

		parent::tearDown();

	}

	public function testSubscribe(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer());

		$this->assertWithoutVat($ePass['sale'], 'la vente de la souscription');

	}

	public function testShopBasket(): void {

		$this->setClock(self::TODAY);

		// La fonctionnalité Abonnements et la boutique de l'offre écrites sans build(), comme dans ShopSubscribeTest :
		// l'interrupteur refuse une structure hors de `PassSetting::STRUCTURES`, et l'étape `owned` de `shops` demande une
		// carte reliée, deux refus qui ne sont pas le sujet
		$eFeature = \structure\FeatureLib::readByStructure($this->eStructure);
		$eFeature['hasContracts'] = TRUE;
		\structure\FeatureLib::update($eFeature, ['hasContracts']);

		$eShop = $this->getShop();
		$eOffer = $this->createOffer();
		$eOffer['shops'] = [$eShop['id']];
		OfferLib::update($eOffer, ['shops']);
		$eOffer = $this->loadOffer($eOffer);

		$ePass = new Pass([
			'structure' => $this->eStructure,
			'offer' => $eOffer,
			'customer' => $this->getCustomer(),
		]);

		$fw = new \FailWatch();

		$ePass->build(['startAt'], ['startAt' => OfferLib::getStarts($eOffer)[0]], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('Souscription refusée : '.json_encode($fw->get())));

		$eSale = PassLib::createBasket($ePass, $eShop, new \shop\Point(), $this->getUser());

		$this->assertWithoutVat($eSale, 'le panier de la boutique');

	}

	public function testDeliveryDone(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer());

		$this->assertTrue($this->done($ePass, 1), 'livrée');

		$this->assertWithoutVat($this->getPosition($ePass, 1)['sale'], 'la vente de la livraison faite');

	}

	public function testCreateSales(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer());
		$eDelivery = $this->getPosition($ePass, 1);

		$this->assertEquals(1, $this->runOpen(fn() => DeliveryLib::createSales($this->eStructure, $eDelivery['date'])), 'une vente créée');

		$this->assertWithoutVat($this->getPosition($ePass, 1)['sale'], 'la vente créée d\'avance');

	}

	public function testWalletDone(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribeWallet($this->createWalletOffer(['price' => 16.2]));
		$this->credit(9.6);

		$this->assertTrue($this->done($ePass, 1), 'livrée');

		$this->assertWithoutVat($this->getPosition($ePass, 1)['sale'], 'la vente débitée de la cagnotte');

	}

	public function testDeliveryCancel(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->assertTrue($this->runOpen(fn() => DeliveryLib::cancel($this->getPosition($ePass, 1))), 'annulée');

		$this->assertWithoutVat($this->getCreditNote($ePass), 'l\'avoir de la livraison annulée');

	}

	public function testPassCancel(): void {

		$this->setClock(self::TODAY);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->assertTrue($this->done($ePass, 1), 'livrée');
		$this->assertTrue($this->done($ePass, 2), 'livrée');

		$ePassCancel = new Pass(['id' => $ePass['id'], 'canceledReason' => 'Déménagement', 'cancelEnd' => $this->getPosition($ePass, 2)['id']]);

		$this->assertTrue($this->runOpen(fn() => PassLib::cancel($ePassCancel)), 'résilié');

		$this->assertWithoutVat($this->getCreditNote($ePass), 'l\'avoir de la résiliation');

	}

	// L'avoir corrige la souscription sous son régime : un client passé à l'autoliquidation intracommunautaire depuis
	// n'en ôte pas la TVA
	public function testCreditNoteKeepsTheCustomerRegime(): void {

		$this->setClock(self::TODAY);
		$this->setHasVat(TRUE);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		// Sans build() : il demanderait le numéro de TVA intracommunautaire du client, que ce test n'éprouve pas
		\selling\Customer::model()->update($ePass['customer'], ['vatApplication' => \selling\Customer::INTRACOM]);

		$this->assertTrue($this->runOpen(fn() => DeliveryLib::cancel($this->getPosition($ePass, 1))), 'annulée');

		$this->assertRegime($this->getCreditNote($ePass), 'l\'avoir d\'un client passé intracommunautaire', TRUE, \selling\Item::S);

	}

	// Une structure devenue non assujettie après la souscription corrige la souscription avec sa TVA
	public function testCreditNoteKeepsTheStructureRegime(): void {

		$this->setClock(self::TODAY);
		$this->setHasVat(TRUE);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		$this->setHasVat(FALSE);

		$this->assertTrue($this->runOpen(fn() => DeliveryLib::cancel($this->getPosition($ePass, 1))), 'annulée');

		$this->assertRegime($this->getCreditNote($ePass), 'l\'avoir d\'une structure devenue non assujettie', TRUE, \selling\Item::S);

	}

	// Un client particulier passé professionnel avant la garde du 2026-12-01 reçoit l'avoir du particulier qu'il était : sa part toutes taxes
	// comprises, 100 € sur six livraisons, 16,66 € la première
	public function testCreditNoteKeepsTheSubscriptionType(): void {

		$this->setClock(self::TODAY);
		$this->setHasVat(TRUE);

		$ePass = $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 6, 'price' => 100.0]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));

		// Sans build() : son étape `category.pass` refuse le passage à pro d'un client en cours d'abonnement depuis le
		// 2026-12-01 ; le cas éprouvé est la fiche passée pro avant cette garde, que l'annulation rencontre encore
		\selling\Customer::model()->update($ePass['customer'], ['type' => \selling\Customer::PRO]);

		$this->assertTrue($this->runOpen(fn() => DeliveryLib::cancel($this->getPosition($ePass, 1))), 'annulée');

		$eSaleCredit = $this->getCreditNote($ePass);

		if($this->assertDecorPresent($eSaleCredit->notEmpty(), 'l\'avoir de la livraison annulée existe') === FALSE) {
			return;
		}

		$eSale = \selling\Sale::model()
			->select(['type', 'taxes', 'priceIncludingVat'])
			->whereId($eSaleCredit)
			->get();

		$this->assertEquals([\selling\Sale::PRIVATE, \selling\Sale::INCLUDING, -16.66], [$eSale['type'], $eSale['taxes'], $eSale['priceIncludingVat']], 'l\'avoir du particulier passé professionnel');

	}

	private function setHasVat(bool $hasVat): void {

		// Sans build() : il demanderait la date d'effet et l'historique d'un changement d'assujettissement, que ce test
		// n'éprouve pas ; la transaction de la méthode défait l'écriture
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		$this->eStructure->conf()['hasVat'] = $hasVat;

	}

	private function getPosition(Pass $ePass, int $position): Delivery {
		return $this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === $position)->first();
	}

	private function getCreditNote(Pass $ePass): \selling\Sale {

		return \selling\Sale::model()
			->select('id')
			->whereDuplicateOf($ePass['sale'])
			->get();

	}

	private function assertWithoutVat(\selling\Sale $eSale, string $label): void {
		$this->assertRegime($eSale, $label, FALSE, \selling\Item::E);
	}

	private function assertRegime(\selling\Sale $eSale, string $label, bool $hasVat, string $code): void {

		if($this->assertDecorPresent($eSale->notEmpty(), $label.' existe') === FALSE) {
			return;
		}

		$eSale = \selling\Sale::model()
			->select(['id', 'hasVat', 'vatApplication', 'items'])
			->whereId($eSale)
			->get();

		$codes = \selling\Item::model()
			->select(['vatCode'])
			->whereSale($eSale)
			->getCollection()
			->getColumn('vatCode');

		$this->assertEquals([$hasVat, \selling\Sale::NORMAL], [$eSale['hasVat'], $eSale['vatApplication']], $label.' : régime de TVA');
		$this->assertTrue($eSale['items'] > 0, $label.' a des articles');
		$this->assertEquals([$code], array_values(array_unique($codes)), $label.' : code de TVA des articles');

	}

}
?>
