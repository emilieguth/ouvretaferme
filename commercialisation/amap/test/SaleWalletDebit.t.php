<?php
namespace amap;

/**
 * Débiter la cagnotte : la vente d'une distribution, pour une souscription réglée par la cagnotte, se
 * règle à la livraison sur la cagnotte que l'adhérent a chez le producteur, si le solde la couvre.
 *
 * Ce qui s'y prouve, la livraison passant par `SaleLib::updatePreparationStatus()` comme le geste du
 * produit :
 * 1. un solde suffisant règle la vente par la cagnotte, et la cagnotte perd le montant de la vente ;
 * 2. un solde insuffisant laisse la vente à régler, sans débit partiel ni solde négatif ;
 * 3. un solde exact règle la vente et laisse la cagnotte à zéro ;
 * 4. de deux ventes, la seconde qui dépasse ce qui reste n'est pas réglée ;
 * 5. une souscription en dérogation « à la distribution » ou « par facture » n'est jamais débitée,
 *    une dérogation « échéancier » ne l'est pas sur le solde libre, et une dérogation « cagnotte »
 *    dans un contrat réglé à la distribution l'est ;
 * 6. une vente déjà réglée, ou déjà facturée, n'est pas touchée ;
 * 7. une vente modulée avant la livraison est débitée de son montant final ;
 * 8. la fiche de l'adhérent au collectif, et sa cagnotte s'il en a une, ne sont pas touchées : seule
 *    compte la fiche que l'adhérent a chez le producteur ;
 * 9. une vente défaite puis relivrée est débitée de nouveau une fois, et une seule ;
 * 10. un changement de mode après le débit laisse la vente réglée et la cagnotte telle quelle ;
 * 11. une vente débitée qui repasse confirmée, ou qui est annulée, rend son débit à la cagnotte par
 *     un règlement inverse, sans rien supprimer, et repasse non réglée (arbitré le 04/10) ;
 * 12. le remboursement suit le débit porté par la vente, pas le mode : il part même si le mode a
 *     changé entre-temps, et une vente facturée, jamais débitée, n'a rien à rembourser.
 * 13. un crédit de la cagnotte rattrape les ventes livrées restées impayées, de la plus ancienne à
 *     la plus récente, chacune seulement si le solde la couvre entière (CAG-01) ;
 * 14. le rattrapage s'arrête à la première vente que le solde ne couvre pas, sans régler une vente
 *     plus récente à sa place ;
 * 15. la livraison suit la même règle : une vente livrée sur un solde qui la couvre reste à régler
 *     tant qu'une vente plus ancienne, que le solde ne couvre pas, attend (arbitré).
 *
 * Décor : `SubscriptionFixtureTest`, un contrat réglé par la cagnotte.
 *
 * Lancement : dev/test package=amap file=SaleWalletDebit
 */
class SaleWalletDebitTest extends SubscriptionFixtureTest {

	public function testSufficientBalancePaysTheSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eSale = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);

		$this->credit($eSubscription, $eSale['priceIncludingVat'] + 10.0);

		$this->deliver($eSale);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSale), 'la vente couverte par la cagnotte n\'est pas réglée');
		$this->assertEquals(10.0, $this->balance($eSubscription), 'la cagnotte n\'a pas perdu le montant de la vente');
		$this->assertEquals(1, $this->countDebits($eSubscription), 'la cagnotte ne porte pas une ligne de débit de vente');
		$this->assertEquals([\payment\MethodLib::WALLET], $this->paidMethods($eSale), 'la vente n\'est pas réglée par la cagnotte seule');

	}

	public function testInsufficientBalanceLeavesTheSaleToPay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eSale = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);

		$this->credit($eSubscription, $eSale['priceIncludingVat'] - 0.01);

		$this->deliver($eSale);

		$this->assertFalse($this->paymentStatus($eSale) === \selling\Sale::PAID, 'une vente que la cagnotte ne couvre pas est réglée');
		$this->assertEquals(round($eSale['priceIncludingVat'] - 0.01, 2), $this->balance($eSubscription), 'la cagnotte est débitée d\'une partie de la vente');
		$this->assertEquals(0, $this->countDebits($eSubscription), 'une ligne de débit est écrite pour une vente non couverte');

	}

	public function testExactBalancePaysTheSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eSale = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);

		$this->credit($eSubscription, $eSale['priceIncludingVat']);

		$this->deliver($eSale);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSale), 'un solde égal au montant de la vente ne la règle pas');
		$this->assertEquals(0.0, $this->balance($eSubscription), 'la cagnotte ne revient pas à zéro');

	}

	public function testSecondSaleBeyondTheBalanceIsNotPaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eSaleFirst = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);
		$eSaleSecond = $this->saleOf($this->nth($this->cDistribution, 1), $eSubscription);

		$this->credit($eSubscription, $eSaleFirst['priceIncludingVat'] + $eSaleSecond['priceIncludingVat'] / 2);

		$this->deliver($eSaleFirst);
		$this->deliver($eSaleSecond);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSaleFirst), 'la première vente, couverte, n\'est pas réglée');
		$this->assertFalse($this->paymentStatus($eSaleSecond) === \selling\Sale::PAID, 'la seconde vente, au-delà du solde, est réglée');
		$this->assertEquals(round($eSaleSecond['priceIncludingVat'] / 2, 2), $this->balance($eSubscription), 'le reste de la cagnotte n\'est pas celui que laisse la première vente');
		$this->assertEquals(1, $this->countDebits($eSubscription), 'la cagnotte porte plus d\'un débit');

	}

	public function testACreditCatchesUpTheUnpaidSales(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eSaleFirst = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);
		$eSaleSecond = $this->saleOf($this->nth($this->cDistribution, 1), $eSubscription);

		$this->deliver($eSaleFirst);
		$this->deliver($eSaleSecond);

		$this->assertEquals(0, $this->countDebits($eSubscription), 'une vente livrée sur une cagnotte vide est débitée');

		$this->credit($eSubscription, $eSaleFirst['priceIncludingVat'] + $eSaleSecond['priceIncludingVat'] / 2);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSaleFirst), 'le crédit ne rattrape pas la vente livrée la plus ancienne');
		$this->assertFalse($this->paymentStatus($eSaleSecond) === \selling\Sale::PAID, 'le crédit règle une vente que le reste du solde ne couvre pas');
		$this->assertEquals(round($eSaleSecond['priceIncludingVat'] / 2, 2), $this->balance($eSubscription), 'le rattrapage ne débite pas la cagnotte du montant de la première vente');
		$this->assertEquals([\payment\MethodLib::WALLET], $this->paidMethods($eSaleFirst), 'la vente rattrapée n\'est pas réglée par la cagnotte seule');

		$this->credit($eSubscription, $eSaleSecond['priceIncludingVat'] / 2);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSaleSecond), 'le second crédit ne rattrape pas la vente restée impayée');
		$this->assertEquals(0.0, $this->balance($eSubscription), 'la cagnotte ne revient pas à zéro une fois les deux ventes rattrapées');
		$this->assertEquals(2, $this->countDebits($eSubscription), 'les deux ventes ne portent pas chacune un débit, et un seul');

	}

	public function testTheCatchUpStopsAtTheFirstUncoveredSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eSaleFirst = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);
		$eSaleSecond = $this->saleOf($this->nth($this->cDistribution, 1), $eSubscription);

		$eItem = \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSale($eSaleFirst)
			->get();

		// La première vente modulée au double, comme `testModulatedSaleIsDebitedAtItsFinalAmount()` le
		// fait : elle coûte alors plus que la seconde.
		$this->connect($this->userProducer);

		$result = $this->executePage('@module/selling/Item/doQuick', ['id' => $eItem['id'], 'property' => 'number', 'number' => $eItem['number'] * 2]);

		$this->assertTrue($result[0] !== \FailAction::class, 'la modulation de la ligne est refusée : '.($result[1] ?? ''));

		$this->deliver($eSaleFirst);
		$this->deliver($eSaleSecond);

		$priceSecond = $this->readSale($eSaleSecond)['priceIncludingVat'];

		$this->assertTrue($this->readSale($eSaleFirst)['priceIncludingVat'] > $priceSecond, 'la modulation ne rend pas la première vente plus chère que la seconde');

		$this->credit($eSubscription, $priceSecond);

		$this->assertFalse($this->paymentStatus($eSaleFirst) === \selling\Sale::PAID, 'la première vente est réglée par un crédit qui ne la couvre pas');
		$this->assertFalse($this->paymentStatus($eSaleSecond) === \selling\Sale::PAID, 'le rattrapage passe la plus ancienne vente pour régler la suivante');
		$this->assertEquals(round($priceSecond, 2), $this->balance($eSubscription), 'le crédit est débité alors qu\'il ne couvre pas la plus ancienne vente');

	}

	public function testADeliveryDoesNotPassAnOlderUnpaidSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eSaleFirst = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);
		$eSaleSecond = $this->saleOf($this->nth($this->cDistribution, 1), $eSubscription);

		$eItem = \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSale($eSaleFirst)
			->get();

		// La première vente modulée au double, comme `testModulatedSaleIsDebitedAtItsFinalAmount()` le
		// fait : le solde couvre alors la seconde et pas la première.
		$this->connect($this->userProducer);

		$result = $this->executePage('@module/selling/Item/doQuick', ['id' => $eItem['id'], 'property' => 'number', 'number' => $eItem['number'] * 2]);

		$this->assertTrue($result[0] !== \FailAction::class, 'la modulation de la ligne est refusée : '.($result[1] ?? ''));

		$priceFirst = $this->readSale($eSaleFirst)['priceIncludingVat'];
		$priceSecond = $this->readSale($eSaleSecond)['priceIncludingVat'];
		$balance = round(($priceFirst + $priceSecond) / 2, 2);

		$this->assertTrue($priceSecond <= $balance and $balance < $priceFirst, 'témoin : le solde ne couvre pas la seconde vente seule');

		$this->credit($eSubscription, $balance);

		$this->deliver($eSaleFirst);

		$this->assertFalse($this->paymentStatus($eSaleFirst) === \selling\Sale::PAID, 'témoin : la première vente est réglée par un solde qui ne la couvre pas');

		$this->deliver($eSaleSecond);

		$this->assertFalse($this->paymentStatus($eSaleSecond) === \selling\Sale::PAID, 'la livraison règle une vente récente devant une plus ancienne restée impayée');
		$this->assertEquals($balance, $this->balance($eSubscription), 'la livraison débite la cagnotte alors qu\'une plus ancienne vente attend');
		$this->assertEquals(0, $this->countDebits($eSubscription), 'une ligne de débit est écrite pour la vente récente');

	}

	public function testDerogationsDecideWhoIsDebited(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionSale, $eSubscriptionInvoice, $eSubscriptionWallet] = $this->walletScene(['Agathe', 'Bruno', 'Chloé']);

		$this->derogate($eSubscriptionSale, Subscription::SALE, '');
		$this->derogate($eSubscriptionInvoice, Subscription::INVOICE, Contract::MONTHLY);

		$eDistribution = $this->nth($this->cDistribution, 0);

		foreach([$eSubscriptionSale, $eSubscriptionInvoice, $eSubscriptionWallet] as $eSubscription) {
			$this->credit($eSubscription, 100.0);
			$this->deliver($this->saleOf($eDistribution, $eSubscription));
		}

		$this->assertEquals(100.0, $this->balance($eSubscriptionSale), 'une dérogation « à la distribution » est débitée');
		$this->assertEquals(100.0, $this->balance($eSubscriptionInvoice), 'une dérogation « par facture » est débitée');
		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($this->saleOf($eDistribution, $eSubscriptionWallet)), 'la souscription comme le contrat n\'est pas débitée à côté des dérogations');

		// L'inverse : un contrat réglé à la distribution, et un adhérent en dérogation « cagnotte ».
		$this->contractMode($eContract, Contract::SALE);
		$this->derogate($eSubscriptionSale, Subscription::WALLET, '');

		$eDistributionNext = $this->nth($this->cDistribution, 1);

		$this->deliver($this->saleOf($eDistributionNext, $eSubscriptionSale));
		$this->deliver($this->saleOf($eDistributionNext, $eSubscriptionWallet));

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($this->saleOf($eDistributionNext, $eSubscriptionSale)), 'une dérogation « cagnotte » dans un contrat réglé à la distribution n\'est pas débitée');
		$this->assertFalse($this->paymentStatus($this->saleOf($eDistributionNext, $eSubscriptionWallet)) === \selling\Sale::PAID, 'un adhérent comme le contrat, passé à la distribution, est encore débité');

	}

	/**
	 * Sous l'échéancier, l'adhérent d'un contrat en cagnotte n'est débité que de ce que ses échéances
	 * notées ont versé (`WalletLib::getEnvelopesByCustomers()`) : sans échéance notée, sa vente reste
	 * sans règlement, et le solde libre qu'il porte reste aux ventes de la cagnotte.
	 */
	public function testScheduleDerogationIsNotDebitedOnTheFreeBalance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscriptionSchedule, $eSubscriptionWallet] = $this->walletScene(['Agathe', 'Bruno']);

		$this->derogate($eSubscriptionSchedule, Subscription::SCHEDULE, '');

		$eDistribution = $this->nth($this->cDistribution, 0);

		foreach([$eSubscriptionSchedule, $eSubscriptionWallet] as $eSubscription) {
			$this->credit($eSubscription, 100.0);
			$this->deliver($this->saleOf($eDistribution, $eSubscription));
		}

		$this->assertEquals(NULL, $this->paymentStatus($this->saleOf($eDistribution, $eSubscriptionSchedule)), 'la vente de l\'échéancier, sans échéance notée, porte un statut de règlement');
		$this->assertEquals([], $this->paidMethods($this->saleOf($eDistribution, $eSubscriptionSchedule)), 'la vente de l\'échéancier, sans échéance notée, porte un règlement');
		$this->assertEquals(100.0, $this->balance($eSubscriptionSchedule), 'l\'échéancier est débité sur le solde libre');
		$this->assertEquals(0, $this->countDebits($eSubscriptionSchedule), 'la cagnotte de l\'échéancier porte un débit sans échéance notée');
		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($this->saleOf($eDistribution, $eSubscriptionWallet)), 'témoin : l\'adhérent comme le contrat n\'est pas débité');

	}

	public function testPaidSaleIsLeftAlone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eSale = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);

		$this->credit($eSubscription, 100.0);

		// Réglée en espèces avant la livraison, par le Lib qu'emprunte le panneau du règlement d'une vente.
		\payment\PaymentTransactionLib::addCollection($eSale, new \Collection([
			new \payment\Payment([
				'method' => \payment\MethodLib::getByFqn($this->getStructure($this->structureFirst), \payment\MethodLib::CASH),
				'amountIncludingVat' => $eSale['priceIncludingVat'],
				'status' => \payment\Payment::PAID,
				'paidAt' => \Clock::date()
			])
		]));

		$this->deliver($eSale);

		$this->assertEquals(100.0, $this->balance($eSubscription), 'une vente déjà réglée en espèces est débitée de la cagnotte');
		$this->assertEquals([\payment\MethodLib::CASH], $this->paidMethods($eSale), 'le règlement en espèces n\'est plus le seul de la vente');

	}

	public function testInvoicedSaleIsLeftAlone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->walletScene(['Agathe']);

		$this->contractMode($eContract, Contract::INVOICE, Contract::MONTHLY);

		$eDistribution = $this->nth($this->cDistribution, 0);
		$eSale = $this->saleOf($eDistribution, $eSubscription);

		$this->deliver($eSale);
		$this->invoice($eDistribution, $eSale);

		$this->assertTrue($this->readSale($eSale)['invoice']->notEmpty(), 'le décor n\'a pas facturé la vente');

		// Le mode passe à la cagnotte une fois la vente facturée, et la cagnotte la couvre. La livraison
		// est déjà passée : c'est le débit lui-même qui est appelé, comme une relivraison l'appellerait.
		$this->contractMode($eContract, Contract::WALLET);
		$this->credit($eSubscription, 100.0);

		SaleLib::debitWallet($this->readSale($eSale));

		$this->assertEquals(100.0, $this->balance($eSubscription), 'une vente facturée est débitée de la cagnotte');
		$this->assertFalse($this->paymentStatus($eSale) === \selling\Sale::PAID, 'une vente facturée est réglée par la cagnotte');

		// Jamais débitée, elle n'a rien à rembourser : le remboursement est appelé comme une sortie de
		// l'état livré l'appellerait.
		SaleLib::refundWallet($this->readSale($eSale));

		$this->assertEquals(100.0, $this->balance($eSubscription), 'une vente facturée, jamais débitée, crédite la cagnotte');
		$this->assertEquals(0, $this->countRefunds($eSubscription), 'une vente facturée, jamais débitée, est remboursée');

	}

	public function testModulatedSaleIsDebitedAtItsFinalAmount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eSale = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);
		$priceBefore = $eSale['priceIncludingVat'];

		$eItem = \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSale($eSale)
			->get();

		// L'édition rapide de la quantité sur la ligne de la vente, le geste du producteur qui ajuste un
		// panier avant la distribution.
		$this->connect($this->userProducer);

		$result = $this->executePage('@module/selling/Item/doQuick', ['id' => $eItem['id'], 'property' => 'number', 'number' => $eItem['number'] * 2]);

		$this->assertTrue($result[0] !== \FailAction::class, 'la modulation de la ligne est refusée : '.($result[1] ?? ''));

		$priceAfter = $this->readSale($eSale)['priceIncludingVat'];

		$this->assertTrue($priceAfter > $priceBefore, 'la modulation n\'a pas changé le montant de la vente');

		// Le solde couvre le montant d'avant et pas celui d'après : un débit lu sur le montant de la
		// naissance de la vente réglerait la vente.
		$this->credit($eSubscription, $priceBefore);

		$this->deliver($eSale);

		$this->assertFalse($this->paymentStatus($eSale) === \selling\Sale::PAID, 'la vente est débitée du montant d\'avant la modulation');
		$this->assertEquals(round($priceBefore, 2), $this->balance($eSubscription), 'la cagnotte est débitée alors qu\'elle ne couvre pas le montant modulé');

		$this->credit($eSubscription, $priceAfter - $priceBefore);
		$this->updatePreparationStatus($eSale, \selling\Sale::CONFIRMED);
		$this->deliver($eSale);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSale), 'la vente modulée n\'est pas réglée une fois le solde suffisant');
		$this->assertEquals(0.0, $this->balance($eSubscription), 'la cagnotte n\'est pas débitée du montant modulé');

	}

	public function testCollectiveCustomerIsNotDebited(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eCustomerCollective = Subscription::model()
			->select(['customer'])
			->whereId($eSubscription)
			->get()['customer'];

		// La fiche du collectif reçoit une cagnotte, que le débit ne doit pas voir.
		$this->creditCustomer($eCustomerCollective, 100.0);

		$eSale = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);

		$this->deliver($eSale);

		$this->assertFalse($this->paymentStatus($eSale) === \selling\Sale::PAID, 'la vente est réglée sur la cagnotte de l\'adhérent au collectif');
		$this->assertEquals(100.0, $this->walletOf($eCustomerCollective), 'la cagnotte de l\'adhérent au collectif est débitée');

	}

	public function testRedeliveryAfterUndoDebitsOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eSale = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);

		$this->credit($eSubscription, $eSale['priceIncludingVat'] * 3);

		$this->deliver($eSale);
		$this->updatePreparationStatus($eSale, \selling\Sale::CONFIRMED);
		$this->deliver($eSale);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSale), 'la vente défaite puis relivrée n\'est pas réglée de nouveau');
		$this->assertEquals(2, $this->countDebits($eSubscription), 'la vente défaite puis relivrée n\'est pas débitée une seconde fois, et une seule');
		$this->assertEquals(1, $this->countRefunds($eSubscription), 'le retour en préparation ne rembourse pas une fois, et une seule');
		$this->assertEquals(round($eSale['priceIncludingVat'] * 2, 2), $this->balance($eSubscription), 'la cagnotte ne garde pas une seule vente de débit net');

	}

	public function testModeChangeAfterTheDebitMovesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->walletScene(['Agathe']);

		$eSale = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);

		$this->credit($eSubscription, 100.0);
		$this->deliver($eSale);

		$balance = $this->balance($eSubscription);

		$this->contractMode($eContract, Contract::SALE);
		$this->derogate($eSubscription, Subscription::INVOICE, Contract::MONTHLY);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSale), 'un changement de mode défait le règlement par la cagnotte');
		$this->assertEquals($balance, $this->balance($eSubscription), 'un changement de mode rembourse la cagnotte');

	}

	public function testBackToConfirmedRefunds(): void {

		$this->assertUndoRefunds(\selling\Sale::CONFIRMED);

	}

	public function testCancelRefunds(): void {

		$this->assertUndoRefunds(\selling\Sale::CANCELED);

	}

	public function testModeChangeBeforeTheUndoStillRefunds(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription] = $this->walletScene(['Agathe']);

		$eSale = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);

		$this->credit($eSubscription, 100.0);
		$this->deliver($eSale);

		// Le contrat quitte la cagnotte entre le débit et le retour en préparation : c'est le débit
		// porté par la vente qui se rembourse, pas le mode.
		$this->contractMode($eContract, Contract::SALE);

		$this->updatePreparationStatus($eSale, \selling\Sale::CONFIRMED);

		$this->assertEquals(100.0, $this->balance($eSubscription), 'un débit fait avant un changement de mode n\'est pas remboursé');
		$this->assertEquals(1, $this->countRefunds($eSubscription), 'le débit est remboursé plus d\'une fois');

	}

	/** Une vente débitée qui quitte l'état livré vers `$preparationStatus` : la cagnotte retrouve son solde, et rien n'est supprimé. */
	private function assertUndoRefunds(string $preparationStatus): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, $eSubscription] = $this->walletScene(['Agathe']);

		$eSale = $this->saleOf($this->nth($this->cDistribution, 0), $eSubscription);

		$this->credit($eSubscription, 100.0);
		$this->deliver($eSale);

		$this->assertEquals(\selling\Sale::PAID, $this->paymentStatus($eSale), 'le décor ne débite pas la vente');

		// L'élément passé à `SaleLib::updatePreparationStatus()` est gardé : `refundWallet()` y reporte le
		// règlement recalculé, et c'est lui que `SaleLib::update()` relit ensuite.
		$eSaleUndone = $this->readSale($eSale);

		\selling\SaleLib::updatePreparationStatus($eSaleUndone, $preparationStatus);

		$eSaleRead = $this->readSale($eSale);

		$this->assertEquals(100.0, $this->balance($eSubscription), 'la vente défaite vers '.$preparationStatus.' ne rend pas son débit à la cagnotte');
		$this->assertEquals(\selling\Sale::NOT_PAID, $eSaleRead['paymentStatus'], 'la vente défaite vers '.$preparationStatus.' reste réglée');
		$this->assertEquals(NULL, $eSaleRead['paidAt'], 'la vente défaite vers '.$preparationStatus.' garde une date de règlement : l\'écran affiche « Non payé le … »');
		$this->assertEquals(NULL, $eSaleRead['paymentAmount'], 'la vente défaite vers '.$preparationStatus.' garde un montant réglé, là où une vente sans règlement n\'en porte pas');
		$this->assertEquals(NULL, $eSaleUndone['paidAt'], 'le remboursement ne reporte pas la date de règlement effacée sur l\'élément de l\'appelant');
		$this->assertEquals(NULL, $eSaleUndone['paymentAmount'], 'le remboursement ne reporte pas le montant réglé effacé sur l\'élément de l\'appelant');
		$this->assertEquals(['wallet', 'wallet'], $this->paidMethods($eSale), 'le débit et son remboursement ne restent pas tous deux sur la vente');
		$this->assertEquals(1, $this->countDebits($eSubscription), 'une ligne de débit de la cagnotte a disparu');
		$this->assertEquals(1, $this->countRefunds($eSubscription), 'la vente défaite vers '.$preparationStatus.' n\'écrit pas une ligne de remboursement, et une seule');

	}

	/** Ce que `scene()` rend, gardé pour les ventes et les dérogations. */
	private \structure\Structure $eStructureAmap;
	private \Collection $cDistribution;

	/**
	 * Un contrat réglé par la cagnotte, une souscription signée par prénom passé, et les ventes des
	 * deux premières distributions créées. Rend le contrat, puis les souscriptions dans l'ordre.
	 */
	private function walletScene(array $firstNames): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		[$this->eStructureAmap, $this->cDistribution] = [$eStructureAmap, $cDistribution];

		$this->contractMode($eContract, Contract::WALLET);

		$subscriptions = [];

		foreach($firstNames as $firstName) {
			$subscriptions[] = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, $firstName), $eProduct, $ePoint, $cDistribution);
		}

		$eProducer = $this->producer($eContract);

		foreach([$this->nth($cDistribution, 0), $this->nth($cDistribution, 1)] as $eDistribution) {
			SaleLib::createByDistribution($eProducer, DistributionLib::getById($eDistribution['id']));
		}

		return [ContractLib::getById($eContract['id'], Contract::getSelection()), ...$subscriptions];

	}

	/** Le mode et le rythme posés sur le contrat par le Lib. Le rythme ne se lit qu'en mode facture, et garde le défaut du schéma ailleurs. */
	private function contractMode(Contract $eContract, string $paymentMode, string $invoicing = Contract::MONTHLY): void {

		$eContract['paymentMode'] = $paymentMode;
		$eContract['invoicing'] = $invoicing;

		// Sans `build()`, qui ne vérifierait ici que l'appartenance des deux valeurs à leur enum : les
		// constantes y sont, et le décor veut un état du contrat, pas le formulaire, que
		// `PaymentModeTest::testTheSettingsWriteTheMode()` éprouve par sa route.
		ContractLib::update($eContract, ['paymentMode', 'invoicing']);

	}

	/** Une dérogation posée par la route du panneau, au nom du producteur. */
	private function derogate(Subscription $eSubscription, string $paymentMode, string $invoicing): void {

		$this->connect($this->userProducer);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->executePage('amap/subscription:doUpdatePayment', ['id' => $eSubscription['id'], 'paymentMode' => $paymentMode, 'invoicing' => $invoicing]),
			'la dérogation est refusée'
		);

	}

	/**
	 * La vente d'une souscription à cette date, par la fiche que l'adhérent a chez le producteur,
	 * `customerProducer`, qui est le client de la vente.
	 */
	private function saleOf(Distribution $eDistribution, Subscription $eSubscription): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereShopDate($eDistribution['shopDate'])
			->whereCustomer($this->customerProducer($eSubscription))
			->get();

	}

	private function readSale(\selling\Sale $eSale): \selling\Sale {

		return \selling\Sale::model()
			->select(\selling\Sale::getSelection())
			->whereId($eSale)
			->get();

	}

	private function deliver(\selling\Sale $eSale): void {
		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
	}

	private function paymentStatus(\selling\Sale $eSale): ?string {
		return $this->readSale($eSale)['paymentStatus'];
	}

	/** Les moyens des règlements payés de la vente. */
	private function paidMethods(\selling\Sale $eSale): array {

		$cPayment = \payment\Payment::model()
			->select(['method' => ['fqn']])
			->whereSale($eSale)
			->whereStatus(\payment\Payment::PAID)
			->getCollection();

		$methods = [];

		foreach($cPayment as $ePayment) {
			$methods[] = $ePayment['method']['fqn'];
		}

		return $methods;

	}

	private function customerProducer(Subscription $eSubscription): \selling\Customer {

		return Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer'];

	}

	/** Un crédit de la cagnotte de l'adhérent chez le producteur. */
	private function credit(Subscription $eSubscription, float $amount): void {
		$this->creditCustomer(\selling\CustomerLib::getById($this->customerProducer($eSubscription)['id']), $amount);
	}

	private function creditCustomer(\selling\Customer $eCustomer, float $amount): void {

		$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

		// Sans `build()`, qui vérifierait le montant positif et le libellé du formulaire de crédit : le
		// décor veut un solde exact, y compris au centime sous le prix d'une vente, et le crédit n'est
		// pas ce que ce test éprouve. `create()` ouvre la cagnotte à sa première ligne.
		\payment\WalletLib::create(new \payment\Wallet([
			'customer' => $eCustomer,
			'structure' => $eCustomer['structure'],
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => round($amount, 2),
			'description' => 'zzTest D2',
			'createdAt' => \Clock::datetime()
		]));

	}

	/** Le solde de la cagnotte de l'adhérent chez le producteur, zéro tant qu'elle n'est pas ouverte. */
	private function balance(Subscription $eSubscription): float {
		return $this->walletOf($this->customerProducer($eSubscription));
	}

	private function walletOf(\selling\Customer $eCustomer): float {

		$wallet = \selling\Customer::model()
			->select('wallet')
			->whereId($eCustomer)
			->get()['wallet'];

		return round($wallet ?? 0.0, 2);

	}

	/** Les débits d'une vente sur la cagnotte de l'adhérent : les lignes `out-sale` négatives. */
	private function countDebits(Subscription $eSubscription): int {

		return \payment\Wallet::model()
			->whereCustomer($this->customerProducer($eSubscription))
			->whereSource(\payment\Wallet::OUT_SALE)
			->whereAmount('<', 0)
			->count();

	}

	/** Les remboursements : `WalletLib::createFromPayment()` écrit le règlement inverse en ligne `out-sale` positive. */
	private function countRefunds(Subscription $eSubscription): int {

		return \payment\Wallet::model()
			->whereCustomer($this->customerProducer($eSubscription))
			->whereSource(\payment\Wallet::OUT_SALE)
			->whereAmount('>', 0)
			->count();

	}

	/**
	 * La vente facturée par la route que l'écran de facturation poste, l'horloge posée au lendemain de
	 * la livraison, sur une structure productrice qui a l'identité légale qu'une facture exige.
	 */
	private function invoice(Distribution $eDistribution, \selling\Sale $eSale): void {

		$eStructureProducer = $this->getStructure($this->structureFirst);

		// Écrite en direct et non par `build()` : la fiche légale n'est pas ce que ce test éprouve, et
		// le décor veut seulement les trois colonnes que lit `isLegalInfo()`, que la transaction de la
		// méthode défait.
		\structure\Structure::model()->update($eStructureProducer, [
			'legalName' => 'zzTest Fournil du Chemin creux',
			'legalCity' => 'Auch',
			'siret' => '00000000000000'
		]);

		$this->setClock(new \DateTimeImmutable($this->getDeliveryDate($eDistribution))->modify('+1 day')->format('Y-m-d').' 10:00:00');

		$this->connect($this->userProducer);

		$this->executePage('selling/invoice:doCreateMonthly', [
			'structure' => $eStructureProducer['id'],
			'sales' => [(string)$eSale['id']],
			'date' => \Clock::date(),
			'dueDate' => '',
			'paymentCondition' => '',
			'header' => '',
			'footer' => '',
			'status' => \selling\Invoice::DRAFT
		]);

	}

}
?>
