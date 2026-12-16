<?php
namespace amap;

/**
 * Le bilan d'un contrat archivé dit ce qu'une souscription réglée hors de la cagnotte doit encore au
 * producteur, comme son onglet Règlements le compte (`SaleLib::getOwedBySubscriptions()`).
 *
 * Ce qui s'y prouve :
 * 1. sur un contrat à la cagnotte, la souscription réglée à la distribution par dérogation dit ses
 *    ventes livrées non réglées, une vente réglée en partie pour ce qui en reste, et une vente réglée
 *    n'y compte pas ; le chiffre du haut et l'e-mail le disent « à régler hors des cagnottes » ;
 * 2. sur facture, la facture émise non réglée, puis réglée en partie, et le livré qu'aucune facture
 *    émise ne porte, « à facturer » ; le chiffre et l'e-mail disent « à régler », sans cagnotte, et
 *    ne comptent pas ce qui reste à facturer ;
 * 3. sous l'échéancier, les échéances arrivées que le producteur n'a pas notées réglées, au
 *    mot de l'onglet Règlements, puis une de moins une fois notée réglée ;
 * 4. le panneau d'archivage compte une vente réglée en partie pour ce qui en reste, comme le bilan ;
 * 5. sans les cagnottes, aucune somme due ne se lit, ni au bilan ni à l'écran du référent ;
 * 6. la vente livrée d'une distribution annulée ensuite n'est à régler ni au bilan, qui dit la date
 *    annulée et déduite, ni au panneau d'archivage, et l'onglet Règlements la lit encore.
 *
 * Décor : `BalanceFixtureTest`, la saison de huit semaines à 12,50 € le panier, le contrat passé au
 * mode que chaque cas éprouve.
 *
 * Lancement : dev/test package=amap file=BalanceOwed
 */
class BalanceOwedTest extends BalanceFixtureTest {

	/**
	 * Camille règle par la cagnotte sans l'avoir créditée, Malo règle à chaque distribution par
	 * dérogation. Trois dates livrées : la vente de la première reste à régler, celle de la deuxième
	 * est réglée, celle de la troisième réglée de 5,00 €.
	 */
	public function testADerogationToTheDistributionSaysItsUnpaidSales(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');

		$eSubscriptionMalo = $this->engageOther($eContract, $cDistribution, 'Malo');

		// Sans `build()`, qui ne vérifierait que l'appartenance de la valeur à son enum : le décor veut
		// la dérogation posée, que `PaymentModeTest` éprouve par son panneau.
		$eSubscriptionMalo['paymentMode'] = Contract::SALE;
		Subscription::model()->select(['paymentMode'])->update($eSubscriptionMalo);

		foreach([0, 1, 2] as $position) {
			$this->deliver($eContract, $this->nth($cDistribution, $position));
		}

		$this->pay($this->saleOf($eSubscriptionMalo, $this->nth($cDistribution, 1)));
		$this->payPartly($this->saleOf($eSubscriptionMalo, $this->nth($cDistribution, 2)), 5.0);

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->archiveWith($eContract);

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$balance = BalanceLib::getByContract($eContractRead, wallets: TRUE);

		$eSubscriptionMaloBalance = $balance['cSubscription'][$eSubscriptionMalo['id']];

		$this->assertTrue($eSubscriptionMaloBalance['eCustomerWallet']->empty(), 'témoin : la cagnotte règle la souscription de Malo');
		$this->assertEquals(20.0, $eSubscriptionMaloBalance['owed']['sale'], 'la ligne de Malo ne doit pas la première vente et le reste de la troisième');
		$this->assertEquals(2, $eSubscriptionMaloBalance['owed']['sales'], 'la ligne de Malo ne compte pas deux ventes à régler');

		$this->assertEquals(NULL, $balance['cSubscription'][$eSubscriptionCamille['id']]['owed'], 'la ligne de Camille, réglée par la cagnotte, doit quelque chose hors d\'elle');
		$this->assertEquals(37.5, $balance['figures']['unpaid'], 'témoin : la cagnotte de Camille ne laisse pas trois paniers à régler');
		$this->assertEquals(20.0, $balance['figures']['owed'], 'les chiffres ne disent pas ce qui reste à régler hors des cagnottes');

	}

	/**
	 * Sur facture, les deux premières ventes de Camille sur une facture émise, la troisième sur
	 * aucune : la facture reste à régler, la troisième est à facturer. Réglée de 10,00 €, la facture
	 * doit ce qui en reste.
	 */
	public function testOnInvoiceTheBalanceSaysTheInvoicesAndWhatIsLeftToInvoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');

		// Sans `build()`, pour la raison de `closeScene()` : le décor veut un état du contrat.
		$this->tune($eContract, ['paymentMode' => Contract::INVOICE]);

		foreach([0, 1, 2] as $position) {
			$this->deliver($eContract, $this->nth($cDistribution, $position));
		}

		$this->setClock($this->after($cDistribution));

		$eInvoice = $this->invoice(
			new \Collection(array_map(fn(int $position) => $this->saleOf($eSubscriptionCamille, $this->nth($cDistribution, $position)), [0, 1])),
			$this->customerProducerOf($eSubscriptionCamille)['id']
		);

		$this->assertEquals(25.0, $eInvoice['netPriceIncludingVat'], 'témoin : la facture ne porte pas les deux premiers paniers');

		$this->connect(self::USER);

		$this->archiveWith($eContract);

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$balance = BalanceLib::getByContract($eContractRead, wallets: TRUE);
		$eSubscriptionBalance = $balance['cSubscription'][$eSubscriptionCamille['id']];

		$this->assertEquals(
			[25.0, 1, 12.5],
			[$eSubscriptionBalance['owed']['invoice'], $eSubscriptionBalance['owed']['invoices'], $eSubscriptionBalance['owed']['uninvoiced']],
			'la ligne ne doit pas la facture à régler et le panier à facturer'
		);

		$this->assertEquals(NULL, $balance['figures']['unpaid'], 'témoin : un contrat sur facture a quelque chose à régler sur les cagnottes');
		$this->assertEquals(25.0, $balance['figures']['owed'], 'le chiffre compte ce qui reste à facturer, ou pas la facture');

		$this->payInvoicePartly($eInvoice, 10.0);

		$balance = BalanceLib::getByContract($eContractRead, wallets: TRUE);

		$owed = $balance['cSubscription'][$eSubscriptionCamille['id']]['owed'];

		$this->assertEquals(
			[15.0, 1, 12.5],
			[$owed['invoice'], $owed['invoices'], $owed['uninvoiced']],
			'la facture réglée en partie ne doit pas ce qui en reste'
		);

	}

	/**
	 * Sous l'échéancier, Lea souscrit après le passage du contrat, ses deux échéances posées
	 * au début et pendant : toutes deux arrivées, puis une notée réglée.
	 */
	public function testUnderTheScheduleTheBalanceSaysThePaymentsDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		// Sans `build()`, pour la raison de `closeScene()` : le décor veut un état du contrat.
		$this->tune($eContract, [
			'paymentMode' => Contract::SCHEDULE,
			'paymentDates' => [$this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 4))]
		]);

		$eSubscriptionLea = $this->engageOther($eContract, $cDistribution, 'Lea');

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id', 'amount'])
			->whereSubscription($eSubscriptionLea)
			->sort(['dueAt' => SORT_ASC])
			->getCollection();

		$this->assertEquals(2, $cSubscriptionPayment->count(), 'témoin : Lea n\'a pas deux échéances');

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->archiveWith($eContract);

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$balance = BalanceLib::getByContract($eContractRead, wallets: TRUE);

		$amount = SubscriptionLib::getAmountSum(...array_values($cSubscriptionPayment->getColumn('amount')));

		$owed = $balance['cSubscription'][$eSubscriptionLea['id']]['owed'];

		$this->assertEquals([$amount, 2], [$owed['scheduled'], $owed['payments']], 'la ligne de Lea ne doit pas ses deux échéances arrivées');

		$this->connect($this->userProducer);
		SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($cSubscriptionPayment->first()['id']), $this->methodCash());
		$this->connect(self::USER);

		$balance = BalanceLib::getByContract($eContractRead, wallets: TRUE);

		$owed = $balance['cSubscription'][$eSubscriptionLea['id']]['owed'];

		$this->assertEquals([$cSubscriptionPayment->last()['amount'], 1], [$owed['scheduled'], $owed['payments']], 'l\'échéance notée réglée reste à régler');

	}

	/**
	 * La vente de 12,50 € de Camille, réglée de 5,00 € : le panneau d'archivage en dit 7,50 €, comme
	 * le bilan, et non plus rien.
	 */
	public function testThePanelCountsWhatRemainsOfAPartlyPaidSale(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');

		// Sans `build()`, pour la raison de `closeScene()` : le décor veut un état du contrat.
		$this->tune($eContract, ['paymentMode' => Contract::SALE]);

		$this->deliver($eContract, $this->nth($cDistribution, 0));
		$this->payPartly($this->saleOf($eSubscriptionCamille, $this->nth($cDistribution, 0)), 5.0);

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$open = BalanceLib::getOpenByContract($eContract);

		$this->assertEquals(1, count($open['salesUnpaidByCustomer']), 'la vente réglée en partie n\'avertit pas');
		$this->assertEquals(7.5, $open['salesUnpaidByCustomer'][0]['amount'], 'le panneau ne dit pas ce qui reste de la vente');

		$this->archiveWith($eContract);

		$balance = BalanceLib::getByContract(ContractLib::getById($eContract['id'], Contract::getSelection()), wallets: TRUE);

		$this->assertEquals(7.5, $balance['cSubscription'][$eSubscriptionCamille['id']]['owed']['sale'], 'le bilan et le panneau ne disent pas la même somme');

	}

	/**
	 * Deux ventes livrées de Camille, réglée à la distribution, et la date de la seconde annulée
	 * ensuite : le bilan la dit annulée et déduite, et ni lui ni le panneau d'archivage ne la disent à
	 * régler. L'onglet Règlements, lui, la compte encore, comme avant le bilan.
	 */
	public function testACanceledDistributionIsNotOwed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');

		// Sans `build()`, pour la raison de `closeScene()` : le décor veut un état du contrat.
		$this->tune($eContract, ['paymentMode' => Contract::SALE]);

		$this->deliver($eContract, $this->nth($cDistribution, 0));
		$this->deliver($eContract, $this->nth($cDistribution, 1));

		// Par `updateStatusCollection()` et non `cancelCollection()`, qui refuse une date dont une vente est
		// livrée (`SaleLib::getBlocking()`) : le décor pose l'état d'une donnée écrite avant ce refus, ou
		// hors de lui, que le bilan doit lire sans la compter.
		DistributionLib::updateStatusCollection(new \Collection([$this->nth($cDistribution, 1)]), Distribution::CANCELED);

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$open = BalanceLib::getOpenByContract($eContract);

		$this->assertEquals(1, count($open['salesUnpaidByCustomer']), 'le panneau ne compte pas la seule vente de la date tenue');
		$this->assertEquals(12.5, $open['salesUnpaidByCustomer'][0]['amount'], 'le panneau dit à régler la vente d\'une date annulée');

		$this->archiveWith($eContract);

		$balance = BalanceLib::getByContract(ContractLib::getById($eContract['id'], Contract::getSelection()), wallets: TRUE);

		$this->assertTrue(
			$balance['cDistributionHolderWithdrawn']->contains(fn(DistributionHolder $e) => $e['distribution']['id'] === $this->nth($cDistribution, 1)['id']),
			'témoin : le bilan ne dit pas la date annulée et déduite'
		);
		$this->assertEquals(12.5, $balance['cSubscription'][$eSubscriptionCamille['id']]['owed']['sale'], 'le bilan dit à régler la vente d\'une date annulée');
		$this->assertEquals(1, $balance['cSubscription'][$eSubscriptionCamille['id']]['owed']['sales'], 'le bilan compte la vente d\'une date annulée');
		$this->assertEquals(12.5, $balance['figures']['owed'], 'le chiffre du haut compte la vente d\'une date annulée');

		$this->assertEquals(
			2,
			SaleLib::getOwedBySubscriptions(new \Collection([$eSubscriptionCamille['id'] => Subscription::model()->select(['id', 'paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']])->whereId($eSubscriptionCamille['id'])->get()]))->count(),
			'la lecture de l\'onglet Règlements ne rend plus les deux lignes livrées'
		);

	}

	/**
	 * Le référent lit le bilan sans les cagnottes : ni ce que doit Malo, réglé à la distribution, ni
	 * le chiffre du haut, ni la colonne qui le dirait.
	 */
	public function testTheReferentReadsNoAmountDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		// Sans `build()`, pour la raison de `closeScene()` : le décor veut un état du contrat.
		$this->tune($eContract, ['paymentMode' => Contract::SALE]);

		$this->deliver($eContract, $this->nth($cDistribution, 0));

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->archiveWith($eContract);

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());

		$this->assertEquals(12.5, BalanceLib::getByContract($eContractRead, wallets: TRUE)['figures']['owed'], 'témoin : la vente livrée de Camille n\'est pas à régler');

		$balance = BalanceLib::getByContract($eContractRead, wallets: FALSE);

		$this->assertEquals(NULL, $balance['figures']['owed'], 'sans les cagnottes, le bilan dit ce qui reste à régler');
		$this->assertTrue($balance['cSubscription']->notEmpty(), 'témoin : le bilan n\'a aucune ligne');
		$this->assertTrue($balance['cSubscription']->find(fn(Subscription $eSubscription) => $eSubscription['owed'] !== NULL)->empty(), 'sans les cagnottes, une ligne dit ce qu\'elle doit');

		$eUserReferent = $this->createUser('zztest.bilan-hors-cagnotte.referent@example.org', 'Référent');
		$this->customer($this->sceneAmap, 'zzReferent', $eUserReferent);
		$this->designate(ProducerLib::getById($eContract['producer']['id']), $eUserReferent);

		$this->connect($eUserReferent['id']);

		$html = $this->renderAmapSide($eContract, $data);

		$this->assertTrue(isset($data->balance), 'témoin : le référent ne lit pas l\'onglet Bilan');
		$this->assertFalse(str_contains($html, \main\DesignUi::getFigure(\util\TextUi::money(12.5), s("à régler"))), 'le référent lit le chiffre de ce que Camille doit');
		$this->assertFalse(str_contains($html, encode($this->salesSaid(12.5, 1))), 'le référent lit la vente à régler de Camille');

	}

	/** La vente de cette distribution qui porte la ligne de la souscription. */
	private function saleOf(Subscription $eSubscription, Distribution $eDistribution): \selling\Sale {

		$eItem = \selling\Item::model()
			->select(['sale'])
			->whereSubscription($eSubscription)
			->whereShopDate(DistributionLib::getById($eDistribution['id'])['shopDate'])
			->get();

		return \selling\Sale::model()
			->select(['id', 'priceIncludingVat'])
			->whereId($eItem['sale'])
			->get();

	}

	/**
	 * Une vente réglée. Écrite en direct, comme `SubscriptionPaymentDueTest::pay()` : le règlement
	 * n'est pas ce que ce test éprouve, seulement l'état qu'il laisse.
	 */
	private function pay(\selling\Sale $eSale): void {
		\selling\Sale::model()->update($eSale, ['paymentStatus' => \selling\Sale::PAID]);
	}

	/** Une vente réglée en partie, pour la même raison : les deux colonnes qu'un règlement partiel laisse. */
	private function payPartly(\selling\Sale $eSale, float $amount): void {
		\selling\Sale::model()->update($eSale, ['paymentStatus' => \selling\Sale::PARTIAL_PAID, 'paymentAmount' => $amount]);
	}

	/** Une facture réglée en partie, pour la même raison. */
	private function payInvoicePartly(\selling\Invoice $eInvoice, float $amount): void {
		\selling\Invoice::model()->update($eInvoice, ['paymentStatus' => \selling\Invoice::PARTIAL_PAID, 'paymentAmount' => $amount]);
	}

	/**
	 * La facture émise de ces ventes, par la route que le bouton de l'écran de facturation poste, comme
	 * `SubscriptionPaymentDueTest::invoice()`. La fiche légale est écrite en direct : la facture ne
	 * veut que les trois colonnes que lit `isLegalInfo()`.
	 */
	private function invoice(\Collection $cSale, int $customer): \selling\Invoice {

		\structure\Structure::model()->update($this->getStructure($this->structureFirst), [
			'legalName' => 'zzTest Fournil du Chemin creux',
			'legalCity' => 'Auch',
			'siret' => '00000000000000'
		]);

		$this->connect($this->userProducer);

		$this->assertEquals(\RedirectAction::class, $this->executePage('selling/invoice:doCreateMonthly', [
			'structure' => $this->structureFirst,
			'sales' => [implode(',', $cSale->getIds())],
			'date' => \Clock::date(),
			'dueDate' => '',
			'paymentCondition' => '',
			'header' => '',
			'footer' => '',
			'status' => \selling\Invoice::CONFIRMED
		])[0], 'témoin : la facture des ventes est refusée');

		return \selling\Invoice::model()
			->select(['id', 'netPriceIncludingVat'])
			->whereCustomer($customer)
			->get();

	}

	private function salesSaid(float $amount, int $sales): string {
		return p("{value} à régler sur {sales} vente livrée", "{value} à régler sur {sales} ventes livrées", $sales, ['value' => \util\TextUi::money($amount), 'sales' => $sales]);
	}

	/** L'onglet Bilan du côté du collectif, la page entière, comme `BalanceProducerTest::renderAmapSide()`. */
	private function renderAmapSide(Contract $eContract, ?\stdClass &$data = NULL): string {
		return $this->renderRoute('ferme/'.$this->sceneAmap['id'].'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].'/bilan', $data);
	}

}
?>
