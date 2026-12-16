<?php
namespace amap;

/**
 * Le règlement d'une commande par date (G10-03), par la cagnotte ou sur facture.
 *
 * Ce qui s'y prouve :
 * 1. une commande par date signée sur un contrat réglé par la cagnotte ne pose aucune échéance, et sa
 *    signature ouvre la cagnotte de l'adhérent chez le producteur à zéro ;
 * 2. sa cagnotte vide paraît dans « Cagnottes à recharger », sur l'onglet Règlements du producteur
 *    comme sur la page Règlements du bureau, avec son solde et ce qui manque pour la première date,
 *    et l'onglet la compte ; créditée de toute la saison, elle passe dans « Cagnottes » et dit
 *    qu'elle règle toute la saison (CAG-04) ;
 * 3. la même commande réglée sur facture se facture : la vente de la première date livrée, la fiche
 *    du contrat propose « Facturer » ;
 * 4. sur la feuille d'une date, la colonne « Cagnotte » dit ce qui manque au solde pour régler les
 *    commandes jusqu'à cette date comprise, à leurs quantités, et un crédit le fait baisser (CAG-05).
 *
 * Décor : `SubscriptionFixtureTest`, la saison de douze jeudis et son contrat passé en commande par
 * date, et un adhérent qui commande sur chaque date. C'est le décor de Julien sur le pain d'Hugo, au
 * glaçon 10. Le point 3 repose le même contrat sur facture, au mois.
 *
 * Lancement : dev/test package=amap file=SubscriptionPaymentOrder
 */
class SubscriptionPaymentOrderTest extends SubscriptionFixtureTest {

	/** Même raison que `SheetTest::tearDown()` : les moyens se mémoïsent par processus. */
	public function tearDown(): void {

		parent::tearDown();

		\payment\MethodLib::deleteCache(new \structure\Structure(['id' => $this->structureFirst]));

	}

	public function testTheSignatureOfAnOrderByDateOpensTheWallet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 12);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : le décor
		// veut un état du contrat, pas le formulaire des réglages.
		$eContract['paymentMode'] = Contract::WALLET;
		ContractLib::update($eContract, ['paymentMode']);

		$number = [];

		foreach($cDistribution as $eDistribution) {
			$number[$eDistribution['id'].'_'.$eProduct['id']] = '1';
		}

		[$eSubscription, $fails] = $this->subscribeGrid($eStructureAmap, $eContract, $this->postGrid($eContract, $eCustomer, $ePoint, $number));

		if($fails !== []) {
			throw new \Exception('commande par date refusée : '.json_encode($fails));
		}

		SubscriptionLib::sign($eSubscription, $this->consent());

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id'], Subscription::getSelection());

		$this->assertEquals(Subscription::SIGNED, $eSubscriptionRead['status'], 'témoin : la commande par date n\'est pas signée');
		$this->assertTrue(SubscriptionPaymentLib::getBySubscription($eSubscriptionRead)->empty(), 'la signature d\'une commande par date en cagnotte pose des échéances');
		// La fiche est une ligne du producteur, qui la lit
		$eCustomerProducer = $this->inStructure($this->structureProducerOf($eSubscriptionRead), fn() => \selling\CustomerLib::getById($eSubscriptionRead['customerProducer']['id']));
		$this->assertEquals(0.0, $eCustomerProducer['wallet'], 'la signature n\'ouvre pas la cagnotte de l\'adhérent à zéro');

	}

	public function testTheOrderByDateIsDueOnBothPaymentPages(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 12);
		[, $eCustomerMember] = $this->orderByDate($eStructureAmap, $eContract);

		// Sans `build()`, pour la raison écrite sur `testTheSignatureOfAnOrderByDateOpensTheWallet()`.
		$eContract['paymentMode'] = Contract::WALLET;
		ContractLib::update($eContract, ['paymentMode']);

		$number = [];

		foreach($cDistribution as $eDistribution) {
			$number[$eDistribution['id'].'_'.$eProduct['id']] = '1';
		}

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomerMember, $ePoint, $number);

		$customer = Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer']['id'];

		$eProducer = $this->producer($eContract);

		// Le producteur, sur son onglet.
		$this->connect($this->userProducer);

		$data = $this->viewData('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/reglements');

		$toCredit = $this->walletRows($data->modes, 'toCredit');

		$this->assertTrue(array_key_exists($customer, $toCredit), 'la cagnotte vide de la commande par date n\'est pas à créditer sur l\'onglet du producteur');
		$this->assertEquals(1, count($toCredit), 'le rattachement ne compte pas la cagnotte à créditer');

		$eCustomer = $toCredit[$customer];

		$this->assertEquals(0.0, $eCustomer['balance'], 'la cagnotte d\'une signature est ouverte à un autre solde que zéro');
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 0)), $eCustomer['uncoveredAt'], 'la cagnotte vide ne manque pas pour la première date');
		$this->assertTrue($eCustomer['missing'] > 0.0, 'il ne manque rien à la cagnotte vide d\'une commande par date');

		$html = new SubscriptionPaymentUi()->getForProducer($data->eStructure, $data->eProducer, $data->modes, 'wallet');

		$this->assertTrue(str_contains($html, SubscriptionUi::url($data->eStructure, $eCustomer['cSubscription']->first())), 'le producteur ne va pas de la cagnotte à la souscription');
		$this->assertTrue(str_contains($html, WalletUi::urlCredit($data->eProducer, $eCustomer)), 'le producteur ne peut pas créditer la cagnotte');

		// Le bureau, sur sa page.
		$this->connect(self::USER);

		$data = $this->viewData('ferme/'.$eStructureAmap['id'].'/cagnottes-adherents');

		$this->assertTrue($data->cProducer->offsetExists($eProducer['id']), 'le producteur de la commande par date n\'est pas sur la page du bureau');
		$this->assertTrue(array_key_exists($customer, $this->walletRows($data->cProducer[$eProducer['id']]['modes'], 'toCredit')), 'la cagnotte vide de la commande par date n\'est pas à créditer sur la page du bureau');

		$html = new SubscriptionPaymentUi()->getForAmap($data->eStructure, $data->cProducer, $data->counts, $data->retired);

		$this->assertTrue(str_contains($html, CustomerUi::url($eCustomerMember)), 'le bureau ne va pas de la cagnotte à la fiche de l\'adhérent');
		$this->assertTrue(str_contains($html, WalletUi::urlCredit($eProducer, $eCustomer)), 'le bureau ne peut pas créditer la cagnotte');

		// Créditée de toute la saison, elle ne demande plus rien.
		$this->credit($eCustomer, $eCustomer['upcomingAmount']);

		$this->connect($this->userProducer);

		$data = $this->viewData('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/reglements');

		$this->assertEquals([], $this->walletRows($data->modes, 'toCredit'), 'une cagnotte qui règle la saison reste à créditer');
		$this->assertTrue(array_key_exists($customer, $this->walletRows($data->modes, 'nothing')), 'la cagnotte créditée sort de l\'onglet');
		$this->assertTrue($this->walletRows($data->modes, 'nothing')[$customer]['coversSeason'], 'la cagnotte créditée ne règle pas toute la saison');

	}

	/** Les cagnottes d'un groupe du tableau Cagnotte (`SubscriptionPaymentLib::getModesByProducer()`), par identifiant. */
	private function walletRows(array $modes, string $type): array {

		$rows = [];

		foreach($modes['wallet']['groups'] as $group) {
			if($group['type'] === $type) {
				foreach($group['rows'] as ['eCustomer' => $eCustomer]) {
					$rows[$eCustomer['id']] = $eCustomer;
				}
			}
		}

		return $rows;

	}

	public function testTheSheetSaysWhatTheWalletMissesForTheDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 12);
		[, $eCustomerMember] = $this->orderByDate($eStructureAmap, $eContract);

		// Sans `build()`, pour la raison écrite sur `testTheSignatureOfAnOrderByDateOpensTheWallet()`.
		$eContract['paymentMode'] = Contract::WALLET;
		ContractLib::update($eContract, ['paymentMode']);

		$eDistributionFirst = $this->nth($cDistribution, 0);
		$eDistributionSecond = $this->nth($cDistribution, 1);

		// Une case de la première date, trois de la deuxième, une des suivantes : le manque d'une date
		// compte les quantités commandées jusqu'à elle, et pas un montant moyen de la saison.
		$number = [];

		foreach($cDistribution as $eDistribution) {
			$number[$eDistribution['id'].'_'.$eProduct['id']] = ($eDistribution->is($eDistributionSecond)) ? '3' : '1';
		}

		$eSubscription = $this->engageGrid($eStructureAmap, $eContract, $eCustomerMember, $ePoint, $number);

		$eCustomer = Subscription::model()
			->select(['customerProducer'])
			->whereId($eSubscription)
			->get()['customerProducer'];

		// Le prix de la case est celui que `scene()` pose sur la formule.
		$price = 3.5;

		$this->setClock($this->getDeliveryDate($eDistributionFirst).' 18:00:00');

		$this->assertEquals($price, $this->missingAt($eCustomer, $eDistributionFirst), 'la feuille de la première date ne dit pas ce qui manque pour elle seule');
		$this->assertEquals(4 * $price, $this->missingAt($eCustomer, $eDistributionSecond), 'la feuille de la deuxième date ne compte pas les deux dates commandées');

		$this->credit($eCustomer, $price);

		$this->assertEquals(0.0, $this->missingAt($eCustomer, $eDistributionFirst), 'une cagnotte qui règle la première date y reste à recharger');
		$this->assertEquals(3 * $price, $this->missingAt($eCustomer, $eDistributionSecond), 'le crédit ne fait pas baisser le manque de la deuxième date');

	}

	public function testTheProducerInvoicesAnOrderByDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(weeks: 12);
		[, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eContract['paymentMode'] = Contract::INVOICE;
		$eContract['invoicing'] = Contract::MONTHLY;

		// Sans `build()`, qui ne vérifierait ici que l'appartenance des deux valeurs à leur enum : le
		// décor veut un état du contrat, comme `ContractInvoiceTest::contractMode()`.
		ContractLib::update($eContract, ['paymentMode', 'invoicing']);

		$number = [];

		foreach($cDistribution as $eDistribution) {
			$number[$eDistribution['id'].'_'.$eProduct['id']] = '1';
		}

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, $number);

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 0)).' 18:00:00');

		// « Facturer » ne propose qu'une période qui porte une vente livrée (`SaleLib::getInvoicePeriodsWithSales()`),
		// et une vente naît de la tâche `amap/cron/sale`, qu'un test ne joue pas : celle de la première date se crée
		// et se livre par le chemin du produit.
		$cSale = SaleLib::createByDistribution($this->producer($eContract), DistributionLib::getById($this->nth($cDistribution, 0)['id']));

		if($this->assertDecorPresent($cSale->notEmpty(), 'la vente de la première date') === FALSE) {
			return;
		}

		foreach($cSale as $eSale) {
			$this->updatePreparationStatus($eSale, \selling\Sale::DELIVERED);
		}

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());

		$this->assertTrue($eContractRead->acceptInvoice(), 'une commande par date réglée sur facture ne se facture pas');

		$this->connect($this->userProducer);

		$eProducer = $this->producer($eContract);

		$data = $this->viewData('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/contrats/'.$eContract['id']);

		$this->assertTrue($data->eContract['invoicePeriods'] !== [], 'la fiche du contrat ne propose pas « Facturer » sur une commande par date réglée sur facture');

	}

	/**
	 * Ce que la colonne « Cagnotte » du rang dit à recharger sur la feuille du producteur, lu comme la
	 * feuille le prépare (`SheetLib::fillWallets()`), zéro quand le solde couvre la date.
	 */
	private function missingAt(\selling\Customer $eCustomer, Distribution $eDistribution): float {

		return WalletLib::getByCustomersAt([$eCustomer['id']], $this->getDeliveryDate($eDistribution))[$eCustomer['id']]['missingAt'];

	}

	/**
	 * Un crédit de la cagnotte, par le Lib du crédit. Sans `build()`, qui vérifierait le montant
	 * positif et le libellé du formulaire : le décor veut un solde exact, et le crédit n'est pas ce que
	 * ce test éprouve (`WalletCreditTest`).
	 */
	private function credit(\selling\Customer $eCustomer, float $amount): void {

		// La fiche et sa cagnotte sont des lignes du producteur de la scène, qui les lit et les écrit
		$this->inStructure($this->getStructure($this->structureFirst), function() use($eCustomer, $amount) {

			$eCustomer = \selling\CustomerLib::getById($eCustomer['id']);

			\payment\WalletLib::create(new \payment\Wallet([
				'customer' => $eCustomer,
				'structure' => $eCustomer['structure'],
				'source' => \payment\Wallet::IN_MANUAL,
				'amount' => $amount,
				'description' => 'zzTest CAG-04',
				'createdAt' => \Clock::datetime()
			]));

		});

	}

}
?>
