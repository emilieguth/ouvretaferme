<?php
namespace amap;

/**
 * Le bilan d'un contrat archivé (G9-29 T3, planche glacon-9 thème 6, cadre « Le bilan de saison du
 * producteur », sans la saison depuis le chantier sans saison, lot 3).
 *
 * Ce qui s'y prouve :
 * 1. « Ce qui reste » dans ses deux états : ce qui manque à la cagnotte, soldé ;
 * 2. les chiffres : paniers livrés, livré sur signé, ce qui reste à régler sur les cagnottes ;
 * 3. ce qui reste à régler se borne aux lignes du contrat : un adhérent qui signe deux contrats du
 *    même producteur n'a qu'une cagnotte, et chaque contrat ne dit que ce que ses ventes laissent à
 *    régler, et une vente qui réunit les deux contrats se
 *    partage entre eux ligne par ligne. Un contrat soldé ou hors cagnotte n'en dit rien ;
 * 4. le référent reçoit le bilan sans les cagnottes ni « Ce qui reste », que le bureau et le
 *    producteur reçoivent ;
 * 5. l'onglet Bilan ne paraît qu'une fois le contrat archivé, des deux côtés, et son adresse ne
 *    s'ouvre pas avant ; un contrat qui ne livre aucune date n'en a pas ;
 * 6. le bureau qui archive envoie le bilan une fois, case cochée : ni la case décochée, ni le
 *    producteur qui archive le sien, ni un second archivage n'en envoient un ;
 * 7. le panneau du collectif offre la case, celui du producteur non ;
 * 8. l'e-mail nomme le contrat, mène à son bilan et reçoit ce qui reste à régler sur les cagnottes.
 *
 * Décor : `BalanceFixtureTest`, quatre adhérents sur la saison de huit semaines à 12,50 €, réglée par
 * la cagnotte, avec un régime d'absence en déduction, la première date livrée et la troisième
 * annulée.
 *
 * Lancement : dev/test package=amap file=BalanceProducer
 */
class BalanceProducerTest extends BalanceFixtureTest {

	public function testRemainingInItsTwoForms(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $subscriptions, $cDistribution] = $this->balanceScene();

		$this->assertEquals('Contract::archived', $this->archiveWith($eContract), 'l\'archivage ne passe pas');

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$balance = BalanceLib::getByContract($eContractRead, wallets: TRUE);
		$cSubscriptionBalance = $balance['cSubscription'];

		$eSubscriptionCamille = $cSubscriptionBalance[$subscriptions['Camille']['id']];
		$eSubscriptionLea = $cSubscriptionBalance[$subscriptions['Lea']['id']];
		$eSubscriptionAnatole = $cSubscriptionBalance[$subscriptions['Anatole']['id']];
		$eSubscriptionZoe = $cSubscriptionBalance[$subscriptions['Zoe']['id']];

		$this->assertEquals(12.5, $eSubscriptionCamille['unpaid'], 'la ligne de Camille ne dit pas ce qui manque à sa cagnotte');
		$this->assertEquals(12.5, $eSubscriptionLea['unpaid'], 'la ligne de Lea est soldée sur un panier livré que sa cagnotte ne règle pas');
		$this->assertEquals(0.0, $eSubscriptionAnatole['unpaid'], 'la ligne de Anatole, tout encaissé, n\'est pas soldée');
		$this->assertEquals(0.0, $eSubscriptionZoe['unpaid'], 'la ligne de Zoé, sans la date annulée et tout encaissé, n\'est pas soldée');

		$this->assertEquals(25.0, $balance['figures']['unpaid'], 'les chiffres ne disent pas ce qui reste à régler sur les cagnottes de Camille et de Lea');

	}

	public function testFigures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $subscriptions, $cDistribution] = $this->balanceScene();

		$this->archiveWith($eContract);

		$balance = BalanceLib::getByContract(ContractLib::getById($eContract['id'], Contract::getSelection()), wallets: TRUE);
		$figures = $balance['figures'];

		// Sept paniers livrés pour chacun des quatre : Zoé n'a pas souscrit la date annulée, que les trois
		// autres ont perdue.
		$this->assertEquals(28, $figures['delivered'], 'le bilan ne compte pas sept paniers pour quatre adhérents');
		$this->assertEquals(350.0, $figures['deliveredAmount'], 'le livré ne vaut pas 28 paniers à 12,50 €');
		$this->assertEquals(350.0, $figures['signed'], 'le signé ne compte pas sept paniers pour quatre adhérents');
		$this->assertEquals(1, count($figures['formulas']), 'le décor n\'a qu\'une formule');

		$eSubscriptionCamille = $balance['cSubscription'][$subscriptions['Camille']['id']];

		$this->assertEquals(87.5, $eSubscriptionCamille['signed'], 'la déduction de Camille ne sort pas du signé');
		$this->assertEquals(87.5, $eSubscriptionCamille['deliveredAmount'], 'Camille n\'a pas reçu sept paniers');

		// Le premier panier livré, que ni Camille ni Lea n'ont crédité.
		$this->assertEquals(25.0, $figures['unpaid'], 'il ne reste pas à régler le premier panier de Camille et de Lea');
		$this->assertEquals(12.5, $eSubscriptionCamille['unpaid'], 'la ligne de Camille ne porte pas ce qui manque à sa cagnotte');
		$this->assertEquals(10.0, $balance['cSubscription'][$subscriptions['Anatole']['id']]['eCustomerWallet']['balance'], 'la ligne de Anatole ne porte pas le solde de sa cagnotte');
		// Une souscription signée garde sa cagnotte au bilan, même vide (`WalletLib::getByContracts()`).
		$this->assertEquals([0.0, 0.0], array_values($balance['cSubscription'][$subscriptions['Zoe']['id']]['eCustomerWallet']->extracts(['balance', 'unpaid'])), 'la cagnotte de Zoé n\'est pas à zéro, sans rien à régler');

		$this->assertEquals(1, $balance['cDistributionHolderWithdrawn']->count(), 'la date annulée ne se dit pas sous le tableau');
		$this->assertEquals($this->nth($cDistribution, 2)['id'], $balance['cDistributionHolderWithdrawn']->first()['distribution']['id'], 'la date dite annulée n\'est pas la troisième');

	}

	/**
	 * Une souscription résiliée qui ne garde aucune date reste au bilan du producteur, sur une ligne
	 * sans panier : c'est chez lui que reste la cagnotte que l'adhérent a créditée (arbitrage T3,
	 * remarque 2).
	 */
	public function testACanceledSubscriptionWithoutDatesKeepsItsLine(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');
		$eSubscriptionHugo = $this->engage($this->sceneAmap, $eContract, $this->customer($this->sceneAmap, 'Hugo'), $this->sceneProduct, $this->scenePoint, $cDistribution, array_values(array_diff($cDistribution->getIds(), [$this->nth($cDistribution, 0)['id']])));

		$this->credit($eSubscriptionHugo, 20.0);

		$eSubscriptionHugo = SubscriptionLib::getById($eSubscriptionHugo['id'], Subscription::getSelection());

		SubscriptionLib::cancel($eSubscriptionHugo, [
			'endAt' => $eSubscriptionHugo['startAt'],
			'canceledReason' => 'zzTest bilan'
		]);

		$this->assertEquals(0, SubscriptionDistribution::model()->whereSubscription($eSubscriptionHugo)->count(), 'la résiliation de Hugo garde une date, le test ne prouve rien');

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->archiveWith($eContract);

		$balance = BalanceLib::getByContract(ContractLib::getById($eContract['id'], Contract::getSelection()), wallets: TRUE);

		$this->assertTrue($balance['cSubscription']->offsetExists($eSubscriptionHugo['id']), 'la souscription résiliée sans date sort du bilan du producteur');

		$eSubscriptionHugoBalance = $balance['cSubscription'][$eSubscriptionHugo['id']];

		$this->assertEquals(0, $eSubscriptionHugoBalance['delivered'], 'la souscription résiliée avant sa première date a livré des paniers');
		$this->assertEquals(20.0, $eSubscriptionHugoBalance['eCustomerWallet']['balance'], 'la cagnotte créditée de Hugo n\'est pas sur sa ligne');

	}

	/**
	 * Un contrat qui ne se règle pas par la cagnotte n'a rien à régler sur elle : sa ligne dit
	 * l'échéance de Camille que le producteur n'a pas notée réglée (`BalanceOwedTest`).
	 */
	public function testAContractOutsideTheWalletHasNoWalletFigures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscription, $cDistribution] = $this->closeScene('Camille');

		// Sans `build()`, qui ne vérifierait que l'appartenance de la valeur à son enum : le décor veut
		// un contrat réglé hors de la cagnotte.
		$eContract['paymentMode'] = Contract::SCHEDULE;
		ContractLib::update($eContract, ['paymentMode']);

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->archiveWith($eContract);

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$balance = BalanceLib::getByContract($eContractRead, wallets: TRUE);

		$this->assertEquals(NULL, $balance['figures']['unpaid'], 'un contrat hors cagnotte a quelque chose à régler sur elle');
		$this->assertEquals(NULL, $balance['cSubscription'][$eSubscription['id']]['unpaid'], 'une souscription hors cagnotte a quelque chose à régler sur elle');
		$this->assertTrue($balance['cSubscription'][$eSubscription['id']]['eCustomerWallet']->empty(), 'un contrat hors cagnotte lit la cagnotte de l\'adhérent');
		$this->assertEquals(
			[100.0, 1],
			[$balance['cSubscription'][$eSubscription['id']]['owed']['scheduled'], $balance['cSubscription'][$eSubscription['id']]['owed']['payments']],
			'la ligne d\'un contrat hors cagnotte ne dit pas l\'échéance arrivée de Camille'
		);

	}

	/**
	 * Lea signe deux contrats du même producteur, et n'a qu'une cagnotte chez lui : les légumes sur
	 * toutes les dates sauf la première, les œufs sur la première seule. Son crédit règle les œufs à
	 * la première livraison, puis les deux paniers de légumes suivants restent à régler. Le bilan des
	 * légumes dit 25,00 €, celui des œufs, soldé, n'en dit rien.
	 */
	public function testEachContractSaysWhatItLeavesUnpaid(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');
		[$eContractEggs, $eProductEggs] = $this->secondContract($eContract);

		$eDistributionFirst = $this->nth($cDistribution, 0);

		$eCustomerLea = $this->customer($this->sceneAmap, 'Lea');
		$eSubscriptionLea = $this->engage($this->sceneAmap, $eContract, $eCustomerLea, $this->sceneProduct, $this->scenePoint, $cDistribution, array_values(array_diff($cDistribution->getIds(), [$eDistributionFirst['id']])));
		$eSubscriptionLeaEggs = $this->engage($this->sceneAmap, $eContractEggs, $eCustomerLea, $eProductEggs, $this->scenePoint, $cDistribution, [$eDistributionFirst['id']]);

		$this->assertEquals($this->customerProducerOf($eSubscriptionLea)['id'], $this->customerProducerOf($eSubscriptionLeaEggs)['id'], 'témoin : les deux contrats de Lea ne se règlent pas sur la même cagnotte');

		$this->credit($eSubscriptionCamille, 37.5);
		$this->credit($eSubscriptionLea, 12.5);

		foreach([0, 1, 2] as $position) {
			$this->deliver($eContract, $this->nth($cDistribution, $position));
		}

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->archiveWith($eContract);
		$this->archiveWith($eContractEggs);

		$eContractRead = ContractLib::getById($eContract['id'], Contract::getSelection());
		$eContractEggsRead = ContractLib::getById($eContractEggs['id'], Contract::getSelection());

		$balance = BalanceLib::getByContract($eContractRead, wallets: TRUE);
		$balanceEggs = BalanceLib::getByContract($eContractEggsRead, wallets: TRUE);

		$this->assertEquals(25.0, $balance['figures']['unpaid'], 'les légumes ne disent pas les deux paniers de Lea à régler');
		$this->assertEquals(25.0, $balance['cSubscription'][$eSubscriptionLea['id']]['unpaid'], 'la ligne de légumes de Lea ne dit pas ses deux paniers à régler');
		$this->assertEquals(0.0, $balance['cSubscription'][$eSubscriptionCamille['id']]['unpaid'], 'la ligne de Camille, qui a tout crédité, a quelque chose à régler');
		$this->assertEquals(0.0, $balanceEggs['figures']['unpaid'], 'les œufs, réglés à leur livraison, disent ce que les légumes laissent à régler');
		$this->assertEquals(0.0, $balanceEggs['cSubscription'][$eSubscriptionLeaEggs['id']]['unpaid'], 'la ligne d\'œufs de Lea n\'est pas soldée');

	}

	/**
	 * Lea prend des légumes et des œufs à la première date, sans rien créditer : la vente de ce jour
	 * réunit les deux contrats, et chacun ne compte que sa ligne, et non le prix de la vente.
	 */
	public function testASaleSharedByTwoContractsCountsEachLineOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');
		[$eContractEggs, $eProductEggs] = $this->secondContract($eContract);

		$eDistributionFirst = $this->nth($cDistribution, 0);

		$eCustomerLea = $this->customer($this->sceneAmap, 'Lea');
		$eSubscriptionLea = $this->engage($this->sceneAmap, $eContract, $eCustomerLea, $this->sceneProduct, $this->scenePoint, $cDistribution, [$eDistributionFirst['id']]);
		$eSubscriptionLeaEggs = $this->engage($this->sceneAmap, $eContractEggs, $eCustomerLea, $eProductEggs, $this->scenePoint, $cDistribution, [$eDistributionFirst['id']]);

		$this->deliver($eContract, $eDistributionFirst);

		$cSale = SaleLib::getWalletUnpaidByCustomers(new \Collection([$this->customerProducerOf($eSubscriptionLea)]));

		$this->assertEquals(1, $cSale->count(), 'témoin : les deux paniers de Lea ne sont pas dans une même vente à régler');

		$unpaid = SaleLib::getWalletUnpaidBySubscriptions(new \Collection([
			$eSubscriptionLea['id'] => $eSubscriptionLea,
			$eSubscriptionLeaEggs['id'] => $eSubscriptionLeaEggs
		]));

		$this->assertEquals([$eSubscriptionLea['id'] => 12.5, $eSubscriptionLeaEggs['id'] => 12.5], $unpaid, 'la vente commune compte autre chose que sa ligne sous chaque contrat');

	}

	/**
	 * Le solde d'une cagnotte est celui de la fiche de l'adhérent chez le producteur, que sa boutique
	 * et les autres AMAP partagent : le référent lit le bilan du contrat sans lui, le bureau avec.
	 */
	public function testTheReferentReadsTheBalanceWithoutTheWallets(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->balanceScene();

		$this->archiveWith($eContract);

		$balance = $this->viewData($this->pathAmapSide($eContract, 'bilan'))->balance;

		$this->assertTrue($balance['wallets'], 'le bureau ne lit pas les cagnottes');
		$this->assertEquals(25.0, $balance['figures']['unpaid'], 'le bureau ne lit pas ce qui manque aux cagnottes');

		$eUserReferent = $this->createUser('zztest.cag06.referent@example.org', 'Référent');
		$this->customer($this->sceneAmap, 'zzReferent', $eUserReferent);
		$this->designate(ProducerLib::getById($eContract['producer']['id']), $eUserReferent);

		$this->connect($eUserReferent['id']);

		$balance = $this->viewData($this->pathAmapSide($eContract, 'bilan'))->balance;

		$this->assertFalse($balance['wallets'], 'le référent lit les cagnottes');
		$this->assertEquals(NULL, $balance['figures']['unpaid'], 'le référent lit ce qui reste à régler sur les cagnottes');
		$this->assertEquals([], array_values(array_filter($balance['cSubscription']->getColumn('unpaid'), fn(?float $unpaid) => $unpaid !== NULL)), 'le référent lit ce qui manque à une cagnotte');
		$this->assertTrue($balance['cSubscription']->find(fn(Subscription $eSubscription) => $eSubscription['eCustomerWallet']->notEmpty())->empty(), 'le référent lit le solde d\'une cagnotte');

	}

	/**
	 * Être membre de l'AMAP ne suffit pas : un membre qui n'en gère pas le bureau, et qui n'est pas
	 * référent, lit l'AMAP (`canRead()`) sans lire les cagnottes.
	 */
	public function testAMemberWithoutTheBureauReadsNoWallet(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->balanceScene();

		$eUserMember = $this->createUser('zztest.cag06.member@example.org', 'Membre');

		// Sans `build()`, qui ne vérifierait que l'appartenance du rôle à la structure, que
		// `RoleLib::getOne()` garantit : le décor veut un membre au rôle sans gestion, pas l'invitation.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUserMember,
			'structure' => $this->sceneAmap,
			'role' => \structure\RoleLib::getOne($this->sceneAmap, 'producer'),
			'status' => \structure\Member::IN
		]));

		$this->forgetSeed();
		$this->connect($eUserMember['id']);

		$eStructureAmap = \structure\StructureLib::getById($this->sceneAmap['id']);

		$this->assertTrue($eStructureAmap->canRead(), 'témoin : le membre ne lit pas l\'AMAP');
		$this->assertFalse($eStructureAmap->canManage(), 'témoin : le membre gère le bureau de l\'AMAP');
		$this->assertFalse(ContractLib::getById($eContract['id'], Contract::getSelection())->canReadWallets(), 'un membre de l\'AMAP sans le bureau lit les cagnottes');

		$this->forgetSeed();
		$this->connect(self::USER);

		$this->assertTrue(ContractLib::getById($eContract['id'], Contract::getSelection())->canReadWallets(), 'le bureau ne lit plus les cagnottes');

	}

	public function testTheTabWaitsForTheArchive(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->assertFalse(BalanceLib::hasByContract($this->reread($eContract)), 'un contrat ouvert a un bilan');
		$this->assertFalse(str_contains($this->renderAmapSide($eContract, ''), '/bilan"'), 'l\'onglet Bilan paraît avant l\'archivage');
		$this->assertEquals(\NotExistsAction::class, $this->executePage($this->pathAmapSide($eContract, 'bilan'), [], 'GET')[0], 'l\'adresse du bilan s\'ouvre avant l\'archivage');

		$this->archiveWith($eContract);

		$this->assertTrue(BalanceLib::hasByContract($this->reread($eContract)), 'le contrat archivé n\'a pas de bilan');
		$this->assertTrue(str_contains($this->renderAmapSide($eContract, ''), '/bilan"'), 'l\'onglet Bilan ne paraît pas côté collectif');

	}

	/** Un contrat archivé qui ne livre aucune date n'a rien à dire : ni onglet, ni case pour l'envoyer. */
	public function testAContractWithoutDatesHasNoBalance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		// Une période où le producteur ne tient aucune date : le contrat n'en livre aucune.
		$eContractEmpty = $this->contract($this->producer($eContract), $this->day(-30), $this->day(-20));
		$this->open($eContractEmpty);

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$eContractEmpty = $this->reread($eContractEmpty);

		$this->assertFalse(BalanceLib::hasDates($eContractEmpty), 'témoin : le contrat livre une date hors de celles du producteur');
		$panel = $this->archivePanel($eContractEmpty, 'amap');

		$this->assertFalse($panel['hasDates'], 'le panneau garde le bilan d\'un contrat qui ne livre rien');
		$this->assertFalse($panel['notify'], 'le panneau offre d\'envoyer le bilan d\'un contrat qui ne livre rien');
		$this->assertEquals('Contract::archived', $this->archiveWith($eContractEmpty, TRUE), 'le bilan d\'un contrat qui ne livre rien part');
		$this->assertFalse(BalanceLib::hasByContract($this->reread($eContractEmpty)), 'un contrat archivé qui ne livre rien a un bilan');

	}

	public function testTheBureauEmailsTheBalanceOnce(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$panel = $this->archivePanel($eContract, 'amap');

		$this->assertEquals([Contract::AMAP, TRUE], [$panel['side'], $panel['hasDates']], 'le panneau du collectif ne se sait pas au bureau, sur un contrat qui a livré');
		$this->assertTrue($panel['notify'], 'le panneau du collectif ne prévoit pas de prévenir le producteur');
		$this->assertTrue(str_contains($panel['body'], 'name="notify"'), 'le panneau du collectif n\'offre pas la case de l\'envoi');

		$panel = $this->archivePanel($eContract, 'producer');

		$this->assertFalse($panel['notify'], 'le panneau du producteur prévoit de l\'écrire à lui-même');
		$this->assertFalse(str_contains($panel['body'], 'name="notify"'), 'le panneau du producteur offre la case de l\'envoi');

		// Un élément lu avant l'archivage, comme deux onglets qui postent ensemble : le second n'écrit
		// rien et n'envoie rien.
		$eContractStale = $this->reread($eContract);

		$this->assertEquals('Contract::archivedNotified', $this->archiveWith($eContract, TRUE), 'l\'archivage par le bureau n\'a pas prévenu le producteur');
		$this->assertFalse(ContractLib::archive($eContractStale, TRUE), 'un second archivage envoie de nouveau le bilan');
		// Archivé, le contrat n'est plus fini : le droit du bureau tombe avant l'état.
		$this->assertEquals(\NotAllowedAction::class.' canArchive', $this->archiveWith($eContract, TRUE), 'un contrat archivé s\'archive de nouveau');

	}

	/** La case décochée n'envoie rien, et le message ne laisse pas croire qu'un envoi suivra. */
	public function testUncheckedSendsNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->assertEquals('Contract::archived', $this->archiveWith($eContract, FALSE), 'la case décochée envoie le bilan');

	}

	/**
	 * Prévenir le producteur au nom de l'AMAP reste au bureau : le producteur qui archive le sien et
	 * poste la case à la main n'envoie rien.
	 */
	public function testTheProducerSendsNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		$this->setClock($this->after($cDistribution));
		$this->connect($this->userProducer);

		$this->assertFalse(\structure\StructureLib::getById($this->sceneAmap['id'])->canManage(), 'témoin : le producteur gère le bureau de l\'AMAP');

		// L'adresse du bureau, forgée par le producteur, rend son propre panneau : ni le lien des
		// cagnottes du bureau, ni la question de l'envoi.
		$panel = $this->archivePanel($eContract, 'amap');

		$this->assertEquals(Contract::PRODUCER, $panel['side'], 'l\'origine du bureau, forgée par le producteur, lui ouvre le panneau du bureau');
		$this->assertFalse($panel['notify'], 'l\'origine du bureau, forgée par le producteur, lui offre d\'envoyer le bilan');

		$this->assertEquals('Contract::archived', $this->archiveWith($eContract, TRUE), 'le producteur envoie le bilan au nom de l\'AMAP');

	}

	public function testTheMailNamesTheContractAndLinksTheBalance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $cDistribution] = $this->closeScene('Camille');

		// Le premier panier livré, que Camille n'a pas crédité.
		$this->deliver($eContract, $this->nth($cDistribution, 0));

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		$this->archiveWith($eContract);

		$eContractRead = $this->reread($eContract);
		$figures = BalanceLib::getByContract($eContractRead, wallets: TRUE)['figures'];

		[$subject, $text, $html] = MailUi::getContractBalanceMail($eContractRead, $figures);

		$this->assertTrue(str_contains($subject, $eContractRead['name']), 'le sujet ne nomme pas le contrat');
		$this->assertTrue(str_contains($text, ContractUi::urlContract($eContractRead['producer']['producer'], $eContractRead, 'bilan')), 'l\'e-mail ne mène pas au bilan du producteur');
		$this->assertTrue(str_contains($text, \util\TextUi::money($figures['signed'])), 'l\'e-mail ne dit pas ce qui a été signé');
		$this->assertEquals(12.5, $figures['unpaid'], 'l\'e-mail ne dit pas ce qui reste à régler sur les cagnottes');
		$this->assertTrue(str_contains($html, encode($eContractRead['name'])), 'l\'e-mail HTML ne nomme pas le contrat');

	}

	/**
	 * Quatre adhérents sur le contrat de la saison, la première date livrée, la troisième annulée et
	 * déduite, puis le lendemain de la dernière date, le bureau connecté :
	 * - Camille n'a rien crédité ;
	 * - Lea n'a rien crédité ;
	 * - Anatole a crédité de quoi régler son panier et 10,00 € de plus ;
	 * - Zoé n'a pas souscrit la date annulée, et a crédité juste de quoi régler son panier.
	 *
	 * Rend le contrat, les souscriptions indexées par prénom et les distributions de la saison.
	 */
	private function balanceScene(): array {

		[$eContract, $eSubscriptionCamille, $cDistribution] = $this->closeScene('Camille');

		$eDistributionCanceled = $this->nth($cDistribution, 2);

		$subscriptions = [
			'Camille' => $eSubscriptionCamille,
			'Lea' => $this->engageOther($eContract, $cDistribution, 'Lea'),
			'Anatole' => $this->engageOther($eContract, $cDistribution, 'Anatole'),
			'Zoe' => $this->engage($this->sceneAmap, $eContract, $this->customer($this->sceneAmap, 'Zoe'), $this->sceneProduct, $this->scenePoint, $cDistribution, array_values(array_diff($cDistribution->getIds(), [$eDistributionCanceled['id']])))
		];

		$this->credit($subscriptions['Anatole'], 22.5);
		$this->credit($subscriptions['Zoe'], 12.5);

		$this->deliver($eContract, $this->nth($cDistribution, 0));

		$this->cancel($this->only($eDistributionCanceled));

		$this->setClock($this->after($cDistribution));
		$this->connect(self::USER);

		return [$eContract, $subscriptions, $cDistribution];

	}

	/** Le contrat relu : l'archivage change son statut en base, pas sur l'élément du test. */
	private function reread(Contract $eContract): Contract {
		return ContractLib::getById($eContract['id'], Contract::getSelection());
	}

	private function pathAmapSide(Contract $eContract, string $tab): string {
		return 'ferme/'.$this->sceneAmap['id'].'/producteurs/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'].($tab === '' ? '' : '/'.$tab);
	}

	/**
	 * La page entière et non la vue seule : côté collectif, les onglets du contrat sont dans la bande du
	 * gabarit (`mainTabs`), que `renderView()` ne rend pas.
	 */
	private function renderAmapSide(Contract $eContract, string $tab): string {
		return $this->renderRoute($this->pathAmapSide($eContract, $tab));
	}

}
?>
