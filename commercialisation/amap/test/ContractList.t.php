<?php
namespace amap;

/**
 * La page Contrats d'une AMAP (R2) : une fiche par contrat du moment, ce que chacun attend du
 * producteur dans ses rangées, et les terminés, chacun dans son groupe.
 *
 * 1. la page met en fiche les brouillons et les contrats en cours ou à venir, et range chaque
 *    terminé, de la fin la plus récente à la plus ancienne, dans son groupe : à reconduire quand il
 *    attend sa reconduction, à archiver quand il est encore ouvert, archivé sinon ;
 * 2. chaque attente se lit sur le contrat qu'elle concerne et sur lui seul : les cagnottes à recharger
 *    d'un contrat en cagnotte, avec la première distribution qu'elles ne règlent pas ; les souscriptions en brouillon d'un contrat publié ;
 *    les produits d'un brouillon qui n'en a aucun ; la reconduction d'un contrat terminé, refusée
 *    dès qu'il a une suite (`ContractLib::fillRenewable()`) ou que son type ne se crée plus, avec ses adhérents
 *    à réinscrire, signés ou arrivés au terme ;
 * 3. les contrats qui attendent quelque chose passent en tête ;
 * 4. l'écran ne propose la reconduction qu'au contrat terminé qui l'attend, et l'archivage qu'au
 *    terminé encore ouvert ;
 * 5. un terminé encore ouvert n'est jamais tu ; seuls les archivés se bornent aux douze derniers mois,
 *    et un lien mène aux plus anciens, que `?all=1` rend tous ;
 * 6. sans contrat du moment, la page rend encore les archivés ;
 * 7. côté collectif, les attentes ne sont pas lues, ni leurs gestes rendus : elles sont au producteur,
 *    sauf la reconduction et l'archivage d'un terminé, dont le bureau a le geste ;
 * 8. le nombre des contrats en cours ou à venir est préparé pour l'onglet Contrats, le même sur les
 *    trois écrans qui rendent la barre ;
 * 9. un contrat publié dont la clôture des souscriptions est passée se montre clos.
 */
class ContractListTest extends SubscriptionFixtureTest {

	public function testCurrentContractsAndWhatEachAwaits(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractDraft, $eContractOrder, $eContractFinished, $eContractArchived, $cDistribution] = $this->listScene();

		$data = $this->readList($eContract['producer'], []);

		$this->assertEquals(5, $data->contracts, 'la page ne compte pas tous les contrats du rattachement');
		$this->assertEquals([$eContractDraft['id'], $eContract['id']], array_keys($data->cContract->getArrayCopy()), 'les fiches ne sont pas le brouillon et le contrat en cours, du plus récent au plus ancien');
		$this->assertEquals([$eContractFinished['id'], $eContractArchived['id'], $eContractOrder['id']], array_keys($data->cContractFinished->getArrayCopy()), 'les terminés ne sont pas le terminé qui a sa suite, l\'archivé et le terminé à reconduire, de la fin la plus récente à la plus ancienne');
		$this->assertEquals(
			[Contract::FINISHED_ARCHIVE, Contract::FINISHED_ARCHIVED, Contract::FINISHED_RENEW],
			[$data->cContractFinished[$eContractFinished['id']]['finishedAs'], $data->cContractFinished[$eContractArchived['id']]['finishedAs'], $data->cContractFinished[$eContractOrder['id']]['finishedAs']],
			'les terminés ne sont pas à archiver, archivé et à reconduire'
		);
		$this->assertEquals(0, $data->finishedOlder, 'la liste tait un contrat de l\'année');

		$eContractRead = $data->cContract[$eContract['id']];

		$dueAt = $this->getDeliveryDate($this->nth($cDistribution, 0));

		$this->assertEquals(1, $eContractRead['walletsDue'], 'le contrat en cagnotte ne compte pas la cagnotte vide de son adhérent signé');
		$this->assertEquals($dueAt, $eContractRead['walletsDueAt'], 'le contrat en cagnotte ne donne pas la première distribution que la cagnotte ne règle pas');
		$this->assertEquals(1, $eContractRead['subscriptionsToSign'], 'le contrat publié ne compte pas sa souscription en brouillon');
		$this->assertEquals(1, $eContractRead['placesTaken'], 'le contrat publié ne compte pas son adhérent signé');
		$this->assertTrue($eContractRead['nextDistribution']->notEmpty(), 'le contrat publié n\'a pas de prochaine distribution');
		$this->assertFalse($eContractRead['productsMissing'] or $eContractRead['renewable'], 'le contrat publié attend des produits ou une reconduction');

		$this->assertTrue($data->cContract[$eContractDraft['id']]['productsMissing'], 'le brouillon sans produit n\'attend pas ses produits');
		$this->assertEquals(0, $data->cContract[$eContractDraft['id']]['walletsDue'], 'le brouillon compte des cagnottes à recharger');
		$this->assertEquals(NULL, $data->cContract[$eContractDraft['id']]['placesTaken'], 'le brouillon compte des adhérents');

		$this->assertTrue($data->cContractFinished[$eContractOrder['id']]['renewable'], 'le contrat « commande par date » terminé n\'attend pas sa reconduction');
		$this->assertEquals(1, $data->cContractFinished[$eContractOrder['id']]['subscriptionsRenewable'], 'le contrat « commande par date » terminé ne compte pas son adhérent signé à réinscrire');
		$this->assertEquals(0, $data->cContractFinished[$eContractFinished['id']]['subscriptionsRenewable'], 'le contrat qui a sa suite compte des adhérents à réinscrire');
		$this->assertFalse($data->cContractFinished[$eContractFinished['id']]['renewable'], 'le contrat terminé dont un contrat du même type prend la suite attend encore sa reconduction');

		$html = $this->renderList($data);

		$this->assertTrue(str_contains($html, ContractUi::urlDuplicate($eContractOrder, Contract::PRODUCER)), 'le contrat « commande par date » terminé ne propose pas sa reconduction');
		$this->assertFalse(str_contains($html, ContractUi::urlDuplicate($eContractFinished, Contract::PRODUCER)), 'le contrat terminé qui a sa suite propose sa reconduction');

		$this->assertTrue(str_contains($html, ContractUi::urlArchive($eContractFinished, Contract::PRODUCER)), 'le terminé encore ouvert ne propose pas son archivage au producteur');
		$this->assertFalse(str_contains($html, ContractUi::urlArchive($eContractOrder, Contract::PRODUCER)), 'le terminé à reconduire propose son archivage depuis la liste');
		$this->assertFalse(str_contains($html, ContractUi::urlArchive($eContract, Contract::PRODUCER)), 'le contrat en cours propose son archivage depuis la liste');

		$this->assertTrue(str_contains($html, ContractUi::urlContract($data->eStructure, $eContractArchived)), 'la liste ne mène pas à la fiche de l\'archivé');
		$this->assertFalse(str_contains($html, ContractUi::url($data->eStructure, $data->eProducer).'?all=1'), 'la liste offre des contrats plus anciens qu\'elle n\'a pas');

	}

	public function testAFinishedSeasonWithoutSuccessorAwaitsItsRenewal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		// Écritures directes : aucun formulaire ne recule la période d'un contrat publié, et le décor pose
		// le temps qui a passé sur une saison qu'Agathe a signée.
		$this->tune($eContract, ['startAt' => $this->day(-500), 'endAt' => $this->day(-450)]);

		// Plus récent, donc devant dans l'ordre de lecture, et d'un autre type : il ne prend pas la suite
		// de la saison, et n'attend rien. Seul le tri des attentes fait passer la saison devant lui.
		$eContractOrder = $this->contract($eContract['producer'], $this->day(-10), $this->day(100));
		$this->open($eContractOrder);
		$this->tune($eContractOrder, ['profile' => Contract::ORDER_BY_DATE]);

		$this->connect($this->userProducer);

		$data = $this->readList($eContract['producer'], []);

		$this->assertEquals(Contract::FINISHED_RENEW, $data->cContractFinished[$eContract['id']]['finishedAs'], 'la saison terminée sans suite n\'est pas à reconduire');
		$this->assertEquals(1, $data->cContractFinished[$eContract['id']]['subscriptionsRenewable'], 'la saison à reconduire ne compte pas son adhérente signée');
		$this->assertFalse($data->cContract[$eContractOrder['id']]['renewable'], 'le contrat en cours attend une reconduction');
		$this->assertEquals([$eContractOrder['id']], array_keys($data->cContract->getArrayCopy()), 'la saison à reconduire est encore parmi les fiches');

		$html = $this->renderList($data);

		$this->assertTrue(str_contains($html, ContractUi::urlDuplicate($eContract, Contract::PRODUCER)), 'la saison terminée sans suite ne propose pas sa reconduction');

	}

	public function testTheContractsTabCarriesTheCount(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract] = $this->listScene();

		$eProducer = $eContract['producer'];
		$data = $this->readList($eProducer, []);

		$this->assertEquals(2, $data->eProducer['contractsCurrent'], 'l\'onglet ne compte pas le contrat en cours et le brouillon, et eux seuls');
		$this->assertTrue(HeaderUi::getAmapTabs($data->eStructure, $data->eProducer, 'contract') !== '', 'la barre des onglets se rend');

		// Les deux autres écrans de la barre posent le même nombre. Les rattachements sont mémoïsés
		// par processus (`ProducerLib::getMemorizedByProducer()`) : sans remise à zéro, chaque écran lirait le
		// rattachement que l'écran précédent a déjà compté, et le contrôle ne verrait rien.
		foreach(['', '/reglements'] as $suffix) {

			new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

			$action = $this->executePageAction('ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].$suffix, [], 'GET');

			$this->assertTrue($action instanceof \ViewAction, 'l\'écran '.($suffix ?: 'Distributions').' ne s\'ouvre pas');
			$this->assertEquals(2, new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eProducer['contractsCurrent'], 'l\'écran '.($suffix ?: 'Distributions').' ne compte pas les contrats du moment pour l\'onglet');

		}

	}

	/**
	 * L'archivé a fini il y a treize mois, et le terminé qui a sa suite, encore ouvert, il y a
	 * quatorze : la liste tait l'archivé et le compte pour le lien des plus anciens, mais garde le
	 * terminé ouvert, qui attend son archivage. `?all=1` rend l'archivé à sa place, devant lui.
	 */
	public function testOnlyArchivedContractsKeepTwelveMonths(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $eContractOrder, $eContractFinished, $eContractArchived] = $this->listScene();

		$this->tune($eContractFinished, ['startAt' => $this->day(-450), 'endAt' => $this->day(-426)]);
		$this->tune($eContractArchived, ['startAt' => $this->day(-420), 'endAt' => $this->day(-396)]);

		$data = $this->readList($eContract['producer'], []);

		$this->assertEquals([$eContractFinished['id'], $eContractOrder['id']], array_keys($data->cContractFinished->getArrayCopy()), 'la liste tait un terminé encore ouvert, ou garde un archivé fini il y a plus de douze mois');
		$this->assertEquals(1, $data->finishedOlder, 'la liste ne compte pas l\'archivé qu\'elle tait');

		$html = $this->renderList($data);

		$this->assertTrue(str_contains($html, ContractUi::url($data->eStructure, $data->eProducer).'?all=1'), 'la liste ne mène pas aux contrats plus anciens');
		$this->assertTrue(str_contains($html, ContractUi::urlArchive($eContractFinished, Contract::PRODUCER)), 'le terminé ouvert de plus de douze mois ne propose pas son archivage');
		$this->assertFalse($data->finishedAll, 'la pile s\'ouvre sans qu\'on ait demandé toute la pile');

		$dataAll = $this->readList($eContract['producer'], ['all' => 1]);

		$this->assertEquals([$eContractArchived['id'], $eContractFinished['id'], $eContractOrder['id']], array_keys($dataAll->cContractFinished->getArrayCopy()), '?all=1 ne rend pas tous les terminés, de la fin la plus récente à la plus ancienne');
		$this->assertEquals(0, $dataAll->finishedOlder, '?all=1 tait encore un contrat');
		$this->assertTrue($dataAll->finishedAll, '?all=1 ne rend pas la pile ouverte, sur ce qu\'on vient de demander');
		$this->assertFalse(str_contains($this->renderList($dataAll), ContractUi::url($dataAll->eStructure, $dataAll->eProducer).'?all=1'), '?all=1 offre encore des contrats plus anciens');

	}

	/**
	 * Un archivé fini il y a dix mois, que la liste montre, et l'archivé de la scène, fini il y a
	 * treize mois, qu'elle tait : le compteur des archivés dit les deux, avec ou sans `?all=1`, et ne
	 * change pas selon la vue.
	 */
	public function testTheArchivedCounterSaysTheTotal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , , , $eContractArchived] = $this->listScene();

		$this->connect(self::USER);

		$this->tune($eContractArchived, ['startAt' => $this->day(-420), 'endAt' => $this->day(-396)]);

		$eContractRecent = $this->contract($eContract['producer'], $this->day(-330), $this->day(-300));
		$this->tune($eContractRecent, ['status' => Contract::ARCHIVED]);

		$this->connect($this->userProducer);

		$data = $this->readList($eContract['producer'], []);

		$this->assertEquals(1, $data->finishedOlder, 'la liste ne tait pas l\'archivé fini il y a treize mois');
		$this->assertEquals(2, $this->getArchivedTotal($data), 'le compteur des archivés ne compte que les rangs montrés');

		$dataAll = $this->readList($eContract['producer'], ['all' => 1]);

		$this->assertEquals(2, $this->getArchivedTotal($dataAll), '?all=1 change le compteur des archivés');

	}

	/**
	 * Sans terminé qui attende un geste, les archivés passent dans la pile repliée : la page prépare
	 * l'archivé qu'elle montre et compte celui, fini il y a treize mois, qu'elle tait ; et quand elle
	 * ne montre plus aucun contrat, elle compte encore les deux.
	 */
	public function testTheArchivedStackSaysTheTotal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene();

		$this->tune($eContract, ['status' => Contract::ARCHIVED]);

		$eContractOlder = $this->contract($eContract['producer'], $this->day(-420), $this->day(-396));
		$this->tune($eContractOlder, ['status' => Contract::ARCHIVED]);

		$data = $this->readList($eContract['producer'], []);

		$this->assertEquals([1, 1], [$data->cContractFinished->count(), $data->finishedOlder], 'la pile ne montre pas un archivé et n\'en tait pas un');

		$this->tune($eContract, ['startAt' => $this->day(-450), 'endAt' => $this->day(-430)]);

		$dataOlder = $this->readList($eContract['producer'], []);

		$this->assertEquals([0, 2], [$dataOlder->cContractFinished->count(), $dataOlder->finishedOlder], 'la pile montre encore un archivé fini il y a plus de douze mois');

	}

	public function testOnlyArchivedContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene();

		$this->tune($eContract, ['status' => Contract::ARCHIVED]);

		$data = $this->readList($eContract['producer'], []);

		$this->assertTrue($data->cContract->empty(), 'un contrat archivé est parmi les contrats du moment');
		$this->assertEquals([$eContract['id']], array_keys($data->cContractFinished->getArrayCopy()), 'sans contrat du moment, l\'archivé n\'est pas parmi les terminés');
		$this->assertEquals(Contract::FINISHED_ARCHIVED, $data->cContractFinished[$eContract['id']]['finishedAs'], 'l\'archivé n\'est pas dans son groupe');

		$html = $this->renderList($data);

		$this->assertTrue(str_contains($html, ContractUi::urlContract($data->eStructure, $eContract)), 'sans contrat du moment, la page ne rend pas l\'archivé');
		$this->assertFalse(str_contains($html, ContractUi::urlArchive($eContract, Contract::PRODUCER)), 'un archivé propose encore son archivage');

	}

	public function testCollectiveSideReadsTheHeadsOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, , $eContractOrder, $eContractFinished] = $this->listScene();

		$this->connect(self::USER);

		$data = $this->readList($eContract['producer'], [], Contract::AMAP);
		$html = $this->renderList($data);

		$this->assertFalse(str_contains($html, SubscriptionPaymentUi::url($data->eStructure, $eContract['producer'])), 'le collectif a le lien des cagnottes du producteur');
		$this->assertFalse($data->cContract[$eContract['id']]->offsetExists('walletsDue'), 'les attentes du producteur sont lues côté collectif');

		$this->assertEquals(Contract::FINISHED_RENEW, $data->cContractFinished[$eContractOrder['id']]['finishedAs'], 'côté collectif, le terminé à reconduire n\'est pas dans son groupe');
		$this->assertTrue(str_contains($html, ContractUi::urlDuplicate($eContractOrder, Contract::AMAP)), 'le bureau n\'a pas la reconduction du terminé qui l\'attend');
		$this->assertEquals(Contract::FINISHED_ARCHIVE, $data->cContractFinished[$eContractFinished['id']]['finishedAs'], 'côté collectif, le terminé qui a sa suite n\'est pas à archiver');
		$this->assertTrue(str_contains($html, ContractUi::urlArchive($eContractFinished, Contract::AMAP)), 'le bureau n\'a pas l\'archivage du terminé ouvert');
		$this->assertFalse($data->cContractFinished[$eContractFinished['id']]->offsetExists('walletsDue'), 'les attentes du producteur sont lues côté collectif sur un terminé');

	}

	/**
	 * Un contrat publié dont la clôture des souscriptions est passée se montre clos, et non ouvert à
	 * côté de la date passée.
	 */
	public function testAPastSubscriptionEndReadsClosed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene();

		$read = function(string $subscriptionEndAt) use($eContract): string {

			$this->tune($eContract, ['subscriptionEndAt' => $subscriptionEndAt]);

			$data = $this->readList($eContract['producer'], []);

			return $data->cContract[$eContract['id']]->getStageShown();

		};

		$this->assertEquals(Contract::STAGE_CLOSED, $read(date('Y-m-d', strtotime(\Clock::date().' - 1 day'))), 'un contrat dont la clôture est passée se montre ouvert');
		$this->assertEquals(Contract::STAGE_OPEN, $read(date('Y-m-d', strtotime(\Clock::date().' + 1 day'))), 'témoin : un contrat dont la clôture est à venir ne se montre pas ouvert');

	}

	/**
	 * Cinq contrats du même producteur sur l'AMAP :
	 * - le contrat de la scène, publié, en cagnotte, une souscription signée et une en brouillon ;
	 *   la cagnotte de la signée, vide, est à recharger avant la première distribution ;
	 * - un brouillon sans produit ;
	 * - un contrat « commande par date » terminé, que rien ne suit, et que la reconduction refuse ;
	 * - un contrat de saison terminé, que celui de la scène suit ;
	 * - un contrat archivé.
	 */
	private function listScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContract['paymentMode'] = Contract::WALLET;

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : la
		// constante y est, et le décor veut un état du contrat, pas le formulaire des réglages.
		ContractLib::update($eContract, ['paymentMode']);

		$eSubscriptionAgathe = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);
		$this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Bruno'), $eProduct, $ePoint, $cDistribution->getIds()));

		$eProducer = $eContract['producer'];

		$eContractDraft = $this->contract($eProducer, $this->day(200), $this->day(300));

		// Un type que la création refuse désormais : terminé et sans suite, il n'attend pourtant pas sa
		// reconduction, qui serait une duplication refusée.
		$eContractOrder = $this->contract($eProducer, $this->day(-500), $this->day(-450));
		$this->open($eContractOrder);

		// Les écritures du décor sont directes : aucun formulaire ne change le type d'un contrat publié,
		// ni ne recule sa période, et le décor pose ici le temps qui a passé, pas un geste du produit.
		$this->tune($eContractOrder, ['profile' => Contract::ORDER_BY_DATE]);

		// Sa saison passée, une souscription par état : la signée se réinscrirait si le contrat se
		// reconduisait, et aucune ne doit être comptée. Insérées sans `build()` ni `SubscriptionLib::create()`, qui
		// refuseraient un contrat dont les souscriptions sont closes et poseraient dates et échéances :
		// le décor ne veut que l'état de chaque ligne, copiée de celle d'Agathe.
		foreach([Subscription::SIGNED, Subscription::CANCELED, Subscription::DRAFT] as $status) {

			$eSubscriptionPast = new Subscription($eSubscriptionAgathe->extracts(['customer', 'customerProducer', 'product', 'unitPrice', 'number', 'shopPoint']));
			$eSubscriptionPast['contract'] = $eContractOrder;
			$eSubscriptionPast['startAt'] = $eContractOrder['startAt'];
			$eSubscriptionPast['endAt'] = $eContractOrder['endAt'];
			$eSubscriptionPast['status'] = $status;

			Subscription::model()->insert($eSubscriptionPast);

		}

		// La formule du contrat de la scène, qui prend ainsi sa suite (`ContractLib::fillRenewable()`).
		$eContractFinished = $this->contract($eProducer, $this->day(-200), $this->day(-100));
		$this->line($eContractFinished, $eProduct, ContractProductLib::getByContract($eContract)->first()['catalog']);
		$this->open($eContractFinished);

		$eContractArchived = $this->contract($eProducer, $this->day(-400), $this->day(-300));
		$this->tune($eContractArchived, ['status' => Contract::ARCHIVED]);

		$this->connect($this->userProducer);

		return [$eContract, $eContractDraft, $eContractOrder, $eContractFinished, $eContractArchived, $cDistribution];

	}

	/**
	 * La page telle que la route la prépare. Les rattachements sont mémoïsés par processus
	 * (`ProducerLib::getMemorizedByProducer()`) : la remise à zéro fait relire au rattachement ce que le décor
	 * vient d'écrire.
	 */
	private function readList(Producer $eProducer, array $input, string $side = Contract::PRODUCER): \stdClass {

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$url = match($side) {
			Contract::PRODUCER => 'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats',
			Contract::AMAP => 'ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats'
		};

		$action = $this->executePageAction($url, $input, 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la page Contrats ne s\'ouvre pas sur '.$url);

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/**
	 * Le nombre que porte le groupe des archivés : ceux que la page montre et les plus anciens qu'elle
	 * tait (`finishedOlder`).
	 */
	private function getArchivedTotal(\stdClass $data): int {
		return $data->cContractFinished->find(fn(Contract $eContract) => $eContract['finishedAs'] === Contract::FINISHED_ARCHIVED)->count() + $data->finishedOlder;
	}

	private function renderList(\stdClass $data): string {
		return new ContractUi()->getList($data->eStructure, $data->eProducer, $data->cContract, $data->cContractFinished, $data->finishedOlder, $data->finishedAll, $data->finishedPlaces, $data->cDistributionHeld, $data->side, $data->create);
	}

}
?>
