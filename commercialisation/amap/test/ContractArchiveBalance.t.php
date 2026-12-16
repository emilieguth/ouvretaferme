<?php
namespace amap;

/**
 * L'archivage solde un contrat, que plus aucune saison close ne solde (chantier sans saison, lot 3).
 *
 * Ce qui s'y prouve :
 * 1. le bureau archive un contrat une fois sa période écoulée, jamais avant, ni par le panneau ni
 *    par l'écriture ; le producteur archive le sien quand il veut ;
 * 2. l'archivage n'écrit qu'un contrat ouvert : un brouillon ou un contrat déjà archivé ne change
 *    pas, et rien ne part ;
 * 3. le panneau nomme ce qui reste ouvert sur le contrat, borné à lui : une cagnotte qui ne règle
 *    pas ses paniers livrés, une date proposée jamais acceptée, des échéances échues, un panier non
 *    retiré, une vente livrée non encaissée ; un autre contrat du même producteur n'y paraît pas ;
 * 4. une date passée qu'un contrat archivé livre ne s'annule ni ne se rétablit plus, une date à
 *    venir reste au bureau même quand le producteur a archivé le contrat en cours ;
 * 5. le tableau de bord rappelle au bureau les contrats finis, plus une fois archivés.
 *
 * Décor : `BalanceFixtureTest`, une saison de huit semaines à 12,50 €, réglée par la cagnotte.
 *
 * Lancement : dev/test package=amap file=ContractArchiveBalance
 */
class ContractArchiveBalanceTest extends BalanceFixtureTest {

	public function testTheBureauArchivesOnlyAFinishedContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$eUserBureau = $this->bureau();

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 3)).' 10:00:00');
		$this->connect($eUserBureau['id']);

		$this->assertEquals([\NotAllowedAction::class, 'canArchive'], $this->executePage('amap/contract:archive', ['id' => $eContract['id'], 'origin' => 'amap'], 'GET'), 'le bureau ouvre l\'archivage d\'un contrat en cours');
		$this->assertEquals(\NotAllowedAction::class.' canArchive', $this->archiveWith($eContract), 'le bureau archive un contrat en cours');
		$this->assertEquals(Contract::OPEN, $this->status($eContract), 'le refus a archivé le contrat');

		$this->setClock($this->after($cDistribution));

		$this->assertEquals('Contract::archived', $this->archiveWith($eContract), 'le bureau n\'archive pas un contrat fini');
		$this->assertEquals(Contract::ARCHIVED, $this->status($eContract), 'l\'archivage par le bureau n\'est pas écrit');

	}

	public function testTheProducerArchivesHisRunningContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 3)).' 10:00:00');
		$this->connect($this->userProducer);

		$this->assertEquals('Contract::archived', $this->archiveWith($eContract), 'le producteur n\'archive pas son contrat en cours');

	}

	public function testOnlyAnOpenContractIsArchived(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$eContractDraft = $this->contract($this->producer($eContract), $eContract['startAt'], $eContract['endAt']);
		$eContractDraft = ContractLib::getById($eContractDraft['id'], Contract::getSelection());

		$this->assertFalse(ContractLib::archive($eContractDraft, TRUE), 'l\'archivage d\'un brouillon dit avoir envoyé un bilan');
		$this->assertEquals(Contract::DRAFT, $this->status($eContractDraft), 'un brouillon est archivé');

	}

	public function testThePanelSaysWhatIsStillOpenOnThisContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');
		$eSubscriptionLea = $this->engageOther($eContract, $cDistribution, 'Lea');

		// Un second contrat du producteur, que Zoé ne règle pas : il n'a rien à faire dans le panneau du
		// premier, même sur la même cagnotte.
		[$eContractEggs, $eProductEggs] = $this->secondContract($eContract);
		$this->engage($this->sceneAmap, $eContractEggs, $this->customer($this->sceneAmap, 'Zoe'), $eProductEggs, $this->scenePoint, $cDistribution, [$this->nth($cDistribution, 0)['id']]);

		// Camille a crédité de quoi régler son premier panier, Lea rien.
		$this->credit($eSubscriptionCamille, 12.5);
		$this->deliver($eContract, $this->nth($cDistribution, 0));
		$this->deliver($eContractEggs, $this->nth($cDistribution, 0));

		$eDistributionProposed = $this->nth($cDistribution, 4);
		$this->propose($eContract['producer'], $eDistributionProposed);

		// Une date proposée à un autre producteur de l'AMAP n'a rien à faire dans ce panneau.
		$eProducerOther = $this->link($this->structureSecond);
		$eDistributionOther = $this->nth($cDistribution, 5);
		$this->hold($eProducerOther, $cDistribution, $eDistributionOther);
		$this->propose($eProducerOther, $eDistributionOther);

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$panel = $this->archivePanel($eContract, 'amap');
		$open = $panel['open'];

		$this->assertEquals([$this->customerProducerOf($eSubscriptionLea)['id']], $open['cCustomerUnpaid']->getIds(), 'seule la cagnotte de Lea, qui ne règle pas son panier livré, n\'avertit pas');
		$this->assertEquals(12.5, $open['cCustomerUnpaid']->first()['unpaid'], 'il manque à la cagnotte de Lea autre chose que son panier livré de ce contrat');
		$this->assertEquals([$eDistributionProposed['id']], $open['cDistributionHolderProposed']->getColumnCollection('distribution')->getIds(), 'la date proposée jamais acceptée n\'avertit pas');
		$this->assertEquals([[], [], []], [$open['salesUnpaidByCustomer'], $open['scheduledUnpaidByProducer'], $open['notCollectedByProducer']], 'le panneau relève d\'autres points que la cagnotte de Lea et la date proposée');
		$this->assertTrue(str_contains($panel['body'], 'data-ajax-form="/amap/contract:doArchive"'), 'le panneau ne poste plus l\'archivage quand des points restent ouverts');
		$this->assertFalse(str_contains($panel['body'], 'Zoe'), 'le panneau du premier contrat nomme l\'adhérente du second');

		// Le crédit qui règle le panier de Lea ferme le point.
		$this->credit($eSubscriptionLea, 12.5);
		SaleLib::debitWalletByCustomer($this->customerProducerOf($eSubscriptionLea));

		$this->assertTrue(BalanceLib::getOpenByContract($eContract)['cCustomerUnpaid']->empty(), 'une cagnotte qui règle ses paniers livrés avertit encore');

	}

	public function testThePanelSaysWhatTheProducerStillWaitsFor(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');

		// Sans `build()`, pour la raison de `closeScene()` : le décor veut un état du contrat. Lea
		// souscrit après, ses échéances se posent donc sous l'échéancier, une au début du
		// contrat et une pendant.
		$this->tune($eContract, [
			'paymentMode' => Contract::SCHEDULE,
			'paymentDates' => [$this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 4))]
		]);

		$eSubscriptionLea = $this->engageOther($eContract, $cDistribution, 'Lea');

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$cSubscriptionDistributionFirst = SubscriptionDistribution::model()
			->select(['id', 'subscription'])
			->whereDistribution($this->nth($cDistribution, 0))
			->getCollection();

		foreach($cSubscriptionDistributionFirst as $eSubscriptionDistribution) {

			if($eSubscriptionDistribution['subscription']->is($eSubscriptionCamille)) {

				// Sans `SubscriptionDistributionLib::collect()` : l'émargement n'est pas ce que le cas
				// éprouve, seulement la feuille qu'il laisse, et `SheetTest` éprouve le geste.
				$eSubscriptionDistribution['collectedAt'] = \Clock::datetime();
				SubscriptionDistribution::model()->select(['collectedAt'])->update($eSubscriptionDistribution);

			}

		}

		// Par le panneau, qui rend aussi la rangée de chaque point.
		$open = $this->archivePanel($eContract, 'amap')['open'];

		$this->assertEquals(1, count($open['notCollectedByProducer']), 'le panier non retiré de Lea, sur la feuille que Camille a émargée, n\'avertit pas');
		$this->assertEquals(1, $open['notCollectedByProducer'][0]['baskets'], 'la rangée ne compte pas le panier non retiré');
		$this->assertEquals(1, count($open['scheduledUnpaidByProducer']), 'les échéances échues de Lea n\'avertissent pas');
		$this->assertEquals(2, $open['scheduledUnpaidByProducer'][0]['payments'], 'la rangée ne compte pas les deux échéances de Lea');
		$this->assertEquals([], $open['salesUnpaidByCustomer'], 'une vente non créée avertit');

		$this->connect($this->userProducer);

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select('id')
			->whereSubscription($eSubscriptionLea)
			->getCollection();

		foreach($cSubscriptionPayment as $eSubscriptionPayment) {
			SubscriptionPaymentLib::pay(SubscriptionPaymentLib::getForPay($eSubscriptionPayment['id']), $this->methodCash());
		}

		$this->connect(self::USER);

		$this->assertEquals([], BalanceLib::getOpenByContract($eContract)['scheduledUnpaidByProducer'], 'des échéances notées réglées avertissent encore');

	}

	public function testThePanelSaysTheDeliveredSalesLeftUnpaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		// Sans `build()`, pour la raison de `closeScene()` : le décor veut un état du contrat.
		$this->tune($eContract, ['paymentMode' => Contract::SALE]);

		$this->deliver($eContract, $this->nth($cDistribution, 0));
		$this->deliver($eContract, $this->nth($cDistribution, 1));

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		// Par le panneau, qui rend aussi la rangée de chaque point.
		$open = $this->archivePanel($eContract, 'amap')['open'];

		$this->assertEquals(1, count($open['salesUnpaidByCustomer']), 'les deux ventes livrées et non encaissées de Camille ne tiennent pas en une rangée');

		$group = $open['salesUnpaidByCustomer'][0];

		$this->assertEquals(
			[2, $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, 1))],
			[$group['sales'], $group['dateFirst'], $group['dateLast']],
			'la rangée ne compte pas les deux ventes de Camille, ou ne les date pas par leur livraison'
		);

	}

	/**
	 * Le contrat archivé arrête ses dates passées : le bureau ne les annule ni ne les rétablit plus. Une
	 * date à venir reste à lui, même quand le producteur a archivé son contrat en cours.
	 */
	public function testAnArchivedContractLocksItsPassedDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->cancel($this->only($this->nth($cDistribution, 2)));

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 5)).' 10:00:00');
		$this->connect($this->userProducer);

		$this->assertEquals('Contract::archived', $this->archiveWith($eContract), 'témoin : le producteur n\'archive pas son contrat en cours');

		$this->connect(self::USER);

		$ids = [$this->nth($cDistribution, 1)['id'], $this->nth($cDistribution, 2)['id'], $this->nth($cDistribution, 6)['id']];
		$cDistributionRead = DistributionLib::getByIds($ids, index: 'id');
		BalanceLib::fillArchivedByDistributions($cDistributionRead);

		$this->assertFalse($cDistributionRead[$this->nth($cDistribution, 1)['id']]->acceptContractsOpen(), 'une date passée d\'un contrat archivé s\'annule');
		$this->assertFalse($cDistributionRead[$this->nth($cDistribution, 2)['id']]->acceptContractsOpen(), 'une date annulée d\'un contrat archivé se rétablit');
		$this->assertTrue($cDistributionRead[$this->nth($cDistribution, 6)['id']]->acceptContractsOpen(), 'une date à venir d\'un contrat archivé en cours ne s\'annule plus');

		$this->assertEquals([\FailAction::class, 'amap\Distribution::contractArchived'], $this->executePage('amap/distribution:doRestoreCollection', ['ids' => [$this->nth($cDistribution, 2)['id']]]), 'la page rétablit une date d\'un contrat archivé');
		$this->assertEquals(\FailAction::class, $this->executePage('amap/distribution:doCancelCollection', ['ids' => [$this->nth($cDistribution, 1)['id']]])[0], 'la page annule une date passée d\'un contrat archivé');

	}

	public function testAFinishedContractIsRemindedUntilArchived(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->getDeliveryDate($this->nth($cDistribution, 7)).' 10:00:00');

		$this->assertEquals(NULL, DashboardLib::load('amap-archive', $this->sceneAmap), 'un contrat qui livre encore aujourd\'hui se rappelle');

		$this->setClock($this->after($cDistribution));

		$eContractRead = Contract::model()
			->select(['name', 'endAt', 'producer' => ['producer' => ['name']]])
			->whereId($eContract['id'])
			->get();

		// L'égalité tient aussi que le bloc ne rend que des valeurs simples : un objet n'y serait jamais égal.
		$this->assertEquals([[
			'id' => $eContract['id'],
			'name' => $eContractRead['name'],
			'producerName' => $eContractRead['producer']['producer']['name'],
			'endAt' => $eContractRead['endAt']
		]], DashboardLib::load('amap-archive', $this->sceneAmap), 'la carte du tableau de bord ne rappelle pas le contrat fini');

		$this->connect(self::USER);
		$this->assertEquals('Contract::archived', $this->archiveWith($eContract), 'témoin : le contrat ne s\'archive pas');

		$this->assertEquals(NULL, DashboardLib::load('amap-archive', $this->sceneAmap), 'la carte du tableau de bord rappelle le contrat archivé');

	}

	/** Un compte du bureau de l'AMAP qui ne tient pas la ferme du producteur. */
	private function bureau(): \user\User {

		$eUser = $this->createUser('zztest.lot3.bureau@example.org', 'Bureau');

		// Sans `build()`, qui ne vérifierait que l'appartenance du rôle à la structure, que
		// `RoleLib::getOne()` garantit : le décor veut un membre du bureau, pas l'invitation.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $this->sceneAmap,
			'role' => \structure\RoleLib::getOne($this->sceneAmap, 'admin'),
			'status' => \structure\Member::IN
		]));

		$this->forgetSeed();
		$this->connect($eUser['id']);

		$this->assertTrue(\structure\StructureLib::getById($this->sceneAmap['id'])->canManage(), 'témoin : le compte ne gère pas le bureau de l\'AMAP');

		return $eUser;

	}

	/** La date passe de « tenue » à « proposée au producteur », comme le bureau la lui propose. */
	private function propose(Producer $eProducer, Distribution $eDistribution): void {

		$eDistributionHolder = DistributionHolder::model()
			->select(DistributionHolder::getSelection())
			->whereDistribution($eDistribution)
			->whereProducer($eProducer)
			->get();

		$eDistributionHolder['status'] = DistributionHolder::PROPOSED;

		DistributionHolderLib::update($eDistributionHolder, ['status']);

	}

	private function status(Contract $eContract): string {
		return Contract::model()->whereId($eContract['id'])->getValue('status');
	}

}
?>
