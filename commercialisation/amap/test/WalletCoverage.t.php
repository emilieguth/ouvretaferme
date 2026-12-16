<?php
namespace amap;

/**
 * Ce que couvre la cagnotte de l'adhérent chez le producteur (CAG-01, architecture 2.5) : le solde,
 * moins les ventes livrées impayées, parcourt les distributions à venir dans l'ordre des dates, et
 * `WalletLib::fillCoverage()` pose sur la fiche jusqu'où il va.
 *
 * Ce qui s'y prouve :
 * 1. un panier de saison se couvre date par date, de la cagnotte vide à la saison entière et à ce qui
 *    la dépasse ;
 * 2. une commande par date compte ses cases, et une date sans commande ne se couvre pas et n'arrête
 *    pas le parcours ;
 * 3. le minimum d'absences d'un contrat borne ce qui reste à couvrir, sans traitement à part ;
 * 4. deux contrats chez le même producteur partagent la cagnotte et s'additionnent date par date, un
 *    contrat réglé autrement n'y entre pas ;
 * 5. une vente livrée impayée passe avant les dates à venir, et le crédit qui la rattrape la règle ;
 * 6. une absence ne coûte rien à sa date ;
 * 7. un panier reporté se doit sur la date qui l'accueille ;
 * 8. une cagnotte qui règle tout compte les contrats qu'elle règle encore, chacun une fois, et dit la
 *    fin « du contrat » pour un seul, « des contrats » pour deux.
 *
 * Décor : `SubscriptionFixtureTest`, l'horloge posée au 01/06/2026 pour une saison de six jeudis à
 * 10 € le panier, réglée par la cagnotte.
 *
 * Lancement : dev/test package=amap file=WalletCoverage
 */
class WalletCoverageTest extends SubscriptionFixtureTest {

	private const PRICE = 10.0;

	public function testTheSeasonIsCoveredDateByDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->walletScene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eCustomer = $this->coverage($eSubscription);

		$this->assertEquals(0.0, $eCustomer['wallet'], 'la cagnotte n\'est pas ouverte à zéro par la signature');
		$this->assertEquals(0, $eCustomer['coveredCount'], 'une cagnotte vide couvre une distribution');
		$this->assertEquals($this->date($cDistribution, 0), $eCustomer['uncoveredAt'], 'une cagnotte vide ne bute pas sur la première date');
		$this->assertEquals(self::PRICE, $eCustomer['missing'], 'il ne manque pas le premier panier à une cagnotte vide');
		$this->assertEquals(6 * self::PRICE, $eCustomer['upcomingAmount'], 'les six paniers de la saison ne sont pas à venir');
		$this->assertFalse($eCustomer['coversSeason'], 'une cagnotte vide couvre la saison');
		$this->assertEquals(6 * self::PRICE, $eCustomer['missingSeason'], 'il ne manque pas toute la saison à une cagnotte vide');

		$this->credit($eSubscription, 35.0);

		$eCustomer = $this->coverage($eSubscription);

		$this->assertEquals(3, $eCustomer['coveredCount'], '35 € ne couvrent pas trois paniers de 10 €');
		$this->assertEquals($this->date($cDistribution, 2), $eCustomer['coveredUntil'], 'la couverture ne s\'arrête pas à la troisième date');
		$this->assertEquals($this->date($cDistribution, 3), $eCustomer['uncoveredAt'], 'la quatrième date n\'est pas la première découverte');
		$this->assertEquals(5.0, $eCustomer['missing'], 'il ne manque pas 5 € pour la quatrième date');
		$this->assertEquals(0.0, $eCustomer['beyondSeason'], 'une cagnotte qui ne couvre pas la saison la dépasse');
		$this->assertEquals(25.0, $eCustomer['missingSeason'], 'il ne manque pas 25 € pour la saison');

		$this->credit($eSubscription, 65.0);

		$eCustomer = $this->coverage($eSubscription);

		$this->assertTrue($eCustomer['coversSeason'], '100 € ne couvrent pas une saison de 60 €');
		$this->assertEquals(6, $eCustomer['coveredCount'], 'la saison couverte ne compte pas ses six paniers');
		$this->assertEquals($this->date($cDistribution, 5), $eCustomer['coveredUntil'], 'la saison couverte ne va pas jusqu\'à sa dernière date');
		$this->assertEquals(NULL, $eCustomer['uncoveredAt'], 'une saison couverte garde une date découverte');
		$this->assertEquals(0.0, $eCustomer['missing'], 'il manque quelque chose à une saison couverte');
		$this->assertEquals(40.0, $eCustomer['beyondSeason'], 'ce qui dépasse la saison n\'est pas dit');
		$this->assertEquals(0.0, $eCustomer['missingSeason'], 'il manque quelque chose à une saison couverte');

	}

	public function testAnOrderByDateCountsItsBoxes(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->walletScene();
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		// La première date à deux paniers, la troisième à un panier et une seconde formule à 5 € ; la
		// deuxième et les suivantes sans commande.
		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$this->nth($cDistribution, 0)['id'].'_'.$eProduct['id'] => '2',
			$this->nth($cDistribution, 2)['id'].'_'.$eProduct['id'] => '1',
			$this->nth($cDistribution, 2)['id'].'_'.$eProductSecond['id'] => '1'
		]);

		$this->credit($eSubscription, 21.0);

		$eCustomerProducer = $this->coverage($eSubscription);

		$this->assertEquals(35.0, $eCustomerProducer['upcomingAmount'], 'les cases commandées ne font pas 35 €');
		$this->assertEquals(1, $eCustomerProducer['coveredCount'], 'une date sans commande compte comme couverte');
		$this->assertEquals($this->date($cDistribution, 0), $eCustomerProducer['coveredUntil'], 'la première date commandée n\'est pas couverte');
		$this->assertEquals($this->date($cDistribution, 2), $eCustomerProducer['uncoveredAt'], 'la date sans commande arrête le parcours, ou la troisième date passe');
		$this->assertEquals(14.0, $eCustomerProducer['missing'], 'il ne manque pas 14 € pour la troisième date');

	}

	public function testTheMaximumBoundsTheCoverage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->walletScene();

		$this->tune($eContract, [
			// Trois absences exactement sur six distributions : l'adhérent en retient trois.
			'absencesMin' => 3,
			'absencesMax' => 3,
			'absence' => Contract::DEDUCT
		]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution, array_slice($cDistribution->getIds(), 0, 3));

		$this->credit($eSubscription, 30.0);

		$eCustomer = $this->coverage($eSubscription);

		$this->assertEquals(30.0, $eCustomer['upcomingAmount'], 'les dates que le minimum d\'absences laisse hors de la souscription restent dues');
		$this->assertTrue($eCustomer['coversSeason'], 'trois paniers payés ne couvrent pas un contrat de trois distributions');
		$this->assertEquals(3, $eCustomer['coveredCount'], 'la couverture ne compte pas les trois dates engagées');
		$this->assertEquals($this->date($cDistribution, 2), $eCustomer['coveredUntil'], 'la couverture ne s\'arrête pas à la dernière date engagée');
		$this->assertEquals(0.0, $eCustomer['beyondSeason'], 'le solde dépasse un contrat qu\'il couvre exactement');

	}

	public function testTwoContractsShareOneWallet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->walletScene();

		$eContractSecond = $this->contract($this->producer($eContract), $this->date($cDistribution, 0), $this->date($cDistribution, 5));

		$eCatalog = $this->ownCatalog($this->shop($eStructureAmap));
		$this->offer($eCatalog, $eProduct);
		$this->line($eContractSecond, $eProduct, $eCatalog);
		$this->open($eContractSecond);

		$this->contractMode($eContractSecond, Contract::SALE);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionSecond = $this->engage($eStructureAmap, $eContractSecond, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->assertEquals($this->customerProducer($eSubscription)['id'], $this->customerProducer($eSubscriptionSecond)['id'], 'le décor ne range pas les deux contrats sur la même fiche chez le producteur');

		$this->credit($eSubscription, 50.0);

		$this->assertEquals(60.0, $this->coverage($eSubscription)['upcomingAmount'], 'un contrat réglé à la distribution entre dans la cagnotte');

		$this->contractMode($eContractSecond, Contract::WALLET);

		$eCustomerProducer = $this->coverage($eSubscriptionSecond);

		$this->assertEquals(120.0, $eCustomerProducer['upcomingAmount'], 'les deux contrats ne s\'additionnent pas');
		$this->assertEquals(2, $eCustomerProducer['coveredCount'], '50 € ne couvrent pas deux dates de deux paniers');
		$this->assertEquals($this->date($cDistribution, 2), $eCustomerProducer['uncoveredAt'], 'la troisième date n\'est pas la première découverte');
		$this->assertEquals(10.0, $eCustomerProducer['missing'], 'il ne manque pas 10 € pour la troisième date des deux contrats');

	}

	public function testTheEndOfOneContractOrOfSeveral(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->walletScene();

		$eContractSecond = $this->contract($this->producer($eContract), $this->date($cDistribution, 0), $this->date($cDistribution, 5));

		$eCatalog = $this->ownCatalog($this->shop($eStructureAmap));
		$this->offer($eCatalog, $eProduct);
		$this->line($eContractSecond, $eProduct, $eCatalog);
		$this->open($eContractSecond);

		$this->contractMode($eContractSecond, Contract::SALE);

		$eCustomer = $this->customer($eStructureAmap, 'Agathe');

		$eSubscription = $this->engage($eStructureAmap, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContractSecond, $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->credit($eSubscription, 200.0);

		$eCustomerProducer = $this->coverage($eSubscription);

		$this->assertTrue($eCustomerProducer['coversSeason'], 'témoin : 200 € ne règlent pas les six paniers du seul contrat en cagnotte');
		$this->assertEquals(1, $this->contractsUpcoming($eCustomerProducer), 'un contrat réglé à la distribution compte parmi ceux de la cagnotte');
		$this->assertEquals("Réglé jusqu'à la fin du contrat", $this->coveredSentence($eCustomerProducer), 'une cagnotte qui règle un seul contrat parle de la fin des contrats');

		$this->contractMode($eContractSecond, Contract::WALLET);

		$eCustomerProducer = $this->coverage($eSubscription);

		$this->assertTrue($eCustomerProducer['coversSeason'], 'témoin : 200 € ne règlent pas les douze paniers des deux contrats');
		$this->assertEquals(2, $this->contractsUpcoming($eCustomerProducer), 'les deux contrats de la cagnotte ne comptent pas chacun une fois, six dates communes comprises');
		$this->assertEquals("Réglé jusqu'à la fin des contrats", $this->coveredSentence($eCustomerProducer), 'une cagnotte qui règle deux contrats parle de la fin du contrat');

	}

	public function testADeliveredUnpaidSaleComesFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->walletScene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eDistribution = $this->nth($cDistribution, 0);

		SaleLib::createByDistribution($this->producer($eContract), DistributionLib::getById($eDistribution['id']));

		$eSale = \selling\Sale::model()
			->select(['id'])
			->whereShopDate($eDistribution['shopDate'])
			->whereCustomer($this->customerProducer($eSubscription))
			->get();

		$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);

		$eCustomer = $this->coverage($eSubscription);

		$this->assertEquals(self::PRICE, $eCustomer['unpaid'], 'la vente livrée sur une cagnotte vide n\'est pas impayée');
		$this->assertEquals(50.0, $eCustomer['upcomingAmount'], 'la date livrée reste à venir');
		$this->assertEquals($this->date($cDistribution, 1), $eCustomer['uncoveredAt'], 'la deuxième date n\'est pas la première découverte');
		$this->assertEquals(20.0, $eCustomer['missing'], 'la vente impayée ne s\'ajoute pas à ce qui manque pour la deuxième date');

		$this->credit($eSubscription, 15.0);

		$this->assertEquals(\selling\Sale::PAID, \selling\Sale::model()->select('paymentStatus')->whereId($eSale)->get()['paymentStatus'], 'le crédit ne rattrape pas la vente livrée');

		$eCustomer = $this->coverage($eSubscription);

		$this->assertEquals(5.0, $eCustomer['wallet'], 'le rattrapage ne débite pas la vente du solde');
		$this->assertEquals(0.0, $eCustomer['unpaid'], 'la vente rattrapée reste impayée');
		$this->assertEquals(5.0, $eCustomer['missing'], 'il ne manque pas 5 € pour la deuxième date');

	}

	public function testAnAbsenceIsNotDue(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->walletScene();

		$this->tune($eContract, ['absence' => Contract::DEDUCT]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->absent($eSubscription, $this->nth($cDistribution, 1), new Distribution());

		$this->credit($eSubscription, 20.0);

		$eCustomer = $this->coverage($eSubscription);

		$this->assertEquals(50.0, $eCustomer['upcomingAmount'], 'la date d\'absence reste due');
		$this->assertEquals(2, $eCustomer['coveredCount'], 'la date d\'absence compte comme couverte');
		$this->assertEquals($this->date($cDistribution, 2), $eCustomer['coveredUntil'], 'la date d\'absence arrête le parcours');
		$this->assertEquals($this->date($cDistribution, 3), $eCustomer['uncoveredAt'], 'la quatrième date n\'est pas la première découverte');

	}

	public function testAPostponedBasketIsDueOnItsHost(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->walletScene();

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$this->absent($eSubscription, $this->nth($cDistribution, 1), $this->nth($cDistribution, 2));

		$this->credit($eSubscription, 20.0);

		$eCustomer = $this->coverage($eSubscription);

		$this->assertEquals(60.0, $eCustomer['upcomingAmount'], 'le panier reporté n\'est plus dû');
		$this->assertEquals(1, $eCustomer['coveredCount'], 'la date quittée compte comme couverte');
		$this->assertEquals($this->date($cDistribution, 0), $eCustomer['coveredUntil'], 'la couverture va au-delà de la première date');
		$this->assertEquals($this->date($cDistribution, 2), $eCustomer['uncoveredAt'], 'la date d\'accueil ne porte pas ses deux paniers');
		$this->assertEquals(10.0, $eCustomer['missing'], 'il ne manque pas 10 € pour les deux paniers de la date d\'accueil');

	}

	/**
	 * La scène des sept cas : six jeudis à 10 € le panier, réglés par la cagnotte. Le prix de la
	 * souscription se vérifie avant tout montant, les attentes étant écrites en nombres du décor.
	 */
	private function walletScene(): array {

		$this->setClock('2026-06-01 10:00:00');

		// Le décor se monte au nom du propriétaire de l'AMAP, comme celui de `SaleWalletDebitTest`.
		$this->connect(self::USER);

		$scene = $this->scene(weeks: 6, privatePrice: self::PRICE);

		$this->contractMode($scene[1], Contract::WALLET);

		return $scene;

	}

	/** Le mode posé sur le contrat par le Lib, le rythme de facture laissé à sa valeur de formulaire. */
	private function contractMode(Contract $eContract, string $paymentMode): void {

		$eContract['paymentMode'] = $paymentMode;
		$eContract['invoicing'] = Contract::MONTHLY;

		// Sans `build()`, qui ne vérifierait ici que l'appartenance des deux valeurs à leur enum : le
		// décor veut un état du contrat, pas le formulaire, que `PaymentModeTest` éprouve par sa route.
		ContractLib::update($eContract, ['paymentMode', 'invoicing']);

	}

	/** La fiche de l'adhérent chez le producteur, relue, avec ce que sa cagnotte couvre. */
	private function coverage(Subscription $eSubscription): \selling\Customer {

		// La fiche est une ligne du producteur, qui la lit
		$eCustomer = $this->inStructure($this->structureProducerOf($eSubscription), fn() => \selling\Customer::model()
			->select(['id', 'wallet'])
			->whereId($this->customerProducer($eSubscription))
			->get());

		WalletLib::fillCoverage($eCustomer);

		return $eCustomer;

	}

	/** Le compte des contrats que l'interface tire de la couverture, pour choisir le singulier ou le pluriel. */
	private function contractsUpcoming(\selling\Customer $eCustomer): int {
		return new \ReflectionMethod(WalletUi::class, 'countContractsUpcoming')->invoke(NULL, $eCustomer);
	}

	/** La phrase de couverture, texte seul : elle est le contrat que le choix du nombre doit tenir. */
	private function coveredSentence(\selling\Customer $eCustomer): string {
		return strip_tags(new \ReflectionMethod(WalletUi::class, 'getCoveredSentence')->invoke(NULL, $eCustomer));
	}

	private function customerProducer(Subscription $eSubscription): \selling\Customer {

		return Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer'];

	}

	/** Un crédit de la cagnotte de l'adhérent chez le producteur, par le Lib du crédit. */
	private function credit(Subscription $eSubscription, float $amount): void {

		$customer = $this->customerProducer($eSubscription)['id'];

		// La fiche et sa cagnotte sont des lignes du producteur, qui les lit et les écrit
		$this->inStructure($this->structureProducerOf($eSubscription), function() use($customer, $amount) {

			$eCustomer = \selling\CustomerLib::getById($customer);

			// Sans `build()`, qui vérifierait le montant positif et le libellé du formulaire de crédit : le
			// décor veut un solde exact, et le crédit n'est pas ce que ce test éprouve.
			\payment\WalletLib::create(new \payment\Wallet([
				'customer' => $eCustomer,
				'structure' => $eCustomer['structure'],
				'source' => \payment\Wallet::IN_MANUAL,
				'amount' => $amount,
				'description' => 'zzTest CAG-01',
				'createdAt' => \Clock::datetime()
			]));

		});

	}

	/**
	 * L'absence écrite sur la seule ligne d'engagement, reportée sur `$eDistributionHost` ou sans
	 * report. Sans le geste (`SubscriptionDistributionLib::absent()`), qui jugerait aussi le délai de
	 * prévenance et les ventes : la couverture ne lit que la ligne, et c'est l'état de la ligne que
	 * le décor pose.
	 */
	private function absent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(['id'])
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;

		SubscriptionDistribution::model()->select(['status', 'postponedTo'])->update($eSubscriptionDistribution);

	}

	private function date(\Collection $cDistribution, int $position): string {
		return $this->getDeliveryDate($this->nth($cDistribution, $position));
	}

}
?>
