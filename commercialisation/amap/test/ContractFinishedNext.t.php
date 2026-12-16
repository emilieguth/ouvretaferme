<?php
namespace amap;

/**
 * La suite d'un terminé et le bilan d'un archivé, que le tableau des terminés lit sur ses rangs.
 *
 * Ce qui s'y prouve :
 * 1. sans copie, la suite d'un terminé est le contrat du même type qui commence le plus tôt après sa
 *    fin et porte un de ses produits, et le terminé qui en a une n'attend pas sa reconduction ;
 * 2. un contrat d'un autre type ne la prend pas, même plus proche ;
 * 3. sur la page du bureau, qui lit tous les producteurs ensemble, la suite se cherche chez le
 *    producteur du terminé, jamais chez un autre, même par un lien de copie ;
 * 4. chez un producteur d'œufs et de légumes, le contrat de légumes n'est pas la suite du contrat
 *    d'œufs, même plus proche ;
 * 5. la copie d'un terminé est sa suite, même quand ses produits ont changé et qu'un autre contrat
 *    plus proche porte les siens, sauf une copie sans période ;
 * 6. sans copie ni produit commun, le terminé n'a pas de suite et reste à reconduire ;
 * 7. les années d'une période tiennent en une année ou en deux ;
 * 8. un archivé a un bilan quand il livre une date, et lui seul : ni l'archivé sans date ni le
 *    terminé encore ouvert ; le rang mène à l'onglet Bilan du premier, des deux côtés.
 *
 * Décor : celui de `SubscriptionFixtureTest`, dont l'AMAP a pour propriétaire `USER`, qui fait le
 * bureau.
 *
 * Lancement : dev/test package=amap file=ContractFinishedNext
 */
class ContractFinishedNextTest extends SubscriptionFixtureTest {

	/**
	 * Un terminé, et deux contrats du même type après lui : le plus proche, terminé lui aussi, et celui
	 * de la scène, à venir. Le plus proche est sa suite, et celui de la scène la suite du plus proche.
	 */
	public function testTheSequelIsTheClosestOne(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, $eProduct] = $this->scene();

		$this->connect(self::USER);

		$eProducer = $eContract['producer'];

		$eContractFinished = $this->contract($eProducer, $this->day(-200), $this->day(-100));
		$this->addProduct($eContractFinished, $eProduct, $eContract);
		$this->open($eContractFinished);

		$eContractCloser = $this->contract($eProducer, $this->day(-50), $this->day(-10));
		$this->addProduct($eContractCloser, $eProduct, $eContract);
		$this->open($eContractCloser);

		$this->connect($this->userProducer);

		$data = $this->readList($eProducer, Contract::PRODUCER);

		$this->assertTrue($eContract['startAt'] > $eContractCloser['endAt'], 'témoin : le contrat de la scène ne commence pas après le plus proche');
		$this->assertTrue($data->cContractFinished[$eContractFinished['id']]['eContractNext']->is($eContractCloser), 'la suite du terminé n\'est pas le contrat qui commence le plus tôt après sa fin');
		$this->assertTrue($data->cContractFinished[$eContractCloser['id']]['eContractNext']->is($eContract), 'la suite du plus proche n\'est pas le contrat de la scène');
		$this->assertFalse($data->cContractFinished[$eContractFinished['id']]['renewable'], 'le terminé qui a sa suite attend sa reconduction');
		$this->assertEquals(Contract::FINISHED_ARCHIVE, $data->cContractFinished[$eContractFinished['id']]['finishedAs'], 'le terminé qui a sa suite n\'est pas à archiver');
		$this->assertTrue($data->cContract[$eContract['id']]['eContractNext']->empty(), 'un contrat à venir porte une suite');

	}

	/**
	 * Une commande par date terminée, une saison qui commence juste après elle, et une commande par
	 * date plus loin : la suite est la commande par date.
	 */
	public function testAnotherProfileIsNotTheSequel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, $eProduct] = $this->scene();

		$this->connect(self::USER);

		$eProducer = $eContract['producer'];

		// Écritures directes : aucun formulaire ne change le type d'un contrat publié, et le décor veut
		// des types différents sur des périodes passées.
		$eContractOrder = $this->contract($eProducer, $this->day(-500), $this->day(-450));
		$this->addProduct($eContractOrder, $eProduct, $eContract);
		$this->open($eContractOrder);
		$this->tune($eContractOrder, ['profile' => Contract::ORDER_BY_DATE]);

		$eContractSeason = $this->contract($eProducer, $this->day(-440), $this->day(-430));
		$this->addProduct($eContractSeason, $eProduct, $eContract);
		$this->open($eContractSeason);

		$eContractOrderNext = $this->contract($eProducer, $this->day(-400), $this->day(-300));
		$this->addProduct($eContractOrderNext, $eProduct, $eContract);
		$this->open($eContractOrderNext);
		$this->tune($eContractOrderNext, ['profile' => Contract::ORDER_BY_DATE]);

		$this->connect($this->userProducer);

		$data = $this->readList($eProducer, Contract::PRODUCER);

		$this->assertTrue($data->cContractFinished[$eContractOrder['id']]['eContractNext']->is($eContractOrderNext), 'la suite de la commande par date n\'est pas la commande par date qui la suit');
		$this->assertTrue($data->cContractFinished[$eContractSeason['id']]['eContractNext']->is($eContract), 'la suite de la saison n\'est pas la saison de la scène');

	}

	/**
	 * Le terminé du second producteur, et le contrat du premier qui commence après lui, du même type et
	 * avec le même produit : sur la page du bureau, il n'est pas la suite du terminé. Le terminé du
	 * premier producteur, lu sur la même page, trouve la sienne. Un troisième terminé, du second
	 * producteur, que désigne le lien de copie d'un contrat du premier, n'a pas de suite non plus.
	 */
	public function testTheSequelIsSoughtAtTheSameProducerOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, $eProduct] = $this->scene();

		$this->connect(self::USER);

		$eContractFirst = $this->contract($eContract['producer'], $this->day(-200), $this->day(-100));
		$this->addProduct($eContractFirst, $eProduct, $eContract);
		$this->open($eContractFirst);

		// Le produit du premier producteur sur un contrat du second, et le lien de copie d'un contrat du
		// premier vers un terminé du second : deux états qu'aucun geste n'écrit, posés en direct pour
		// que seule la garde du producteur sépare les deux.
		$eProducerSecond = $this->link($this->structureSecond);
		$eContractSecond = $this->contract($eProducerSecond, $this->day(-200), $this->day(-100));
		$this->addProduct($eContractSecond, $eProduct, $eContract);
		$this->open($eContractSecond);

		$eContractSecondCopied = $this->contract($eProducerSecond, $this->day(-300), $this->day(-250));
		$this->open($eContractSecondCopied);

		$eContractForged = $this->contract($eContract['producer'], $this->day(-240), $this->day(-210));
		$this->open($eContractForged);
		$this->tune($eContractForged, ['duplicatedFrom' => $eContractSecondCopied]);

		$data = $this->readAmap();

		$this->assertTrue($eContract['startAt'] > $eContractSecond['endAt'] and $eContract['profile'] === $eContractSecond['profile'], 'témoin : le contrat du premier producteur ne commence pas après le terminé du second, ou n\'est pas du même type');
		$this->assertTrue($data->cContractFinished[$eContractFirst['id']]['eContractNext']->is($eContract), 'le terminé du premier producteur ne trouve pas sa suite sur la page du bureau');
		$this->assertTrue($data->cContractFinished[$eContractSecond['id']]['eContractNext']->empty(), 'le terminé du second producteur prend pour suite le contrat d\'un autre producteur');
		$this->assertTrue($data->cContractFinished[$eContractSecondCopied['id']]['eContractNext']->empty(), 'le terminé du second producteur prend pour suite la copie qu\'en dit un contrat d\'un autre producteur');

	}

	/**
	 * Un producteur d'œufs et de légumes : son contrat d'œufs terminé, puis un contrat de légumes qui
	 * commence juste après, puis un contrat d'œufs plus loin. La suite des œufs est le contrat d'œufs.
	 */
	public function testEggsAndVegetablesAtTheSameProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene();

		$this->connect(self::USER);

		$eProducer = $eContract['producer'];

		$eProductEggs = $this->product();
		$eProductVegetables = $this->product();

		$eContractEggs = $this->contract($eProducer, $this->day(-300), $this->day(-200));
		$this->addProduct($eContractEggs, $eProductEggs, $eContract);
		$this->open($eContractEggs);

		$eContractVegetables = $this->contract($eProducer, $this->day(-190), $this->day(-150));
		$this->addProduct($eContractVegetables, $eProductVegetables, $eContract);
		$this->open($eContractVegetables);

		$eContractEggsNext = $this->contract($eProducer, $this->day(-100), $this->day(-50));
		$this->addProduct($eContractEggsNext, $eProductEggs, $eContract);
		$this->open($eContractEggsNext);

		$this->connect($this->userProducer);

		$data = $this->readList($eProducer, Contract::PRODUCER);

		$this->assertTrue($data->cContractFinished[$eContractEggs['id']]['eContractNext']->is($eContractEggsNext), 'la suite du contrat d\'œufs n\'est pas le contrat d\'œufs qui le suit');

	}

	/**
	 * Un terminé, un contrat plus proche qui porte son produit, et sa copie plus loin, dont le produit a
	 * changé : la suite est la copie. Une copie sans période n'est la suite de personne.
	 */
	public function testTheCopyIsTheSequelEvenWithOtherProducts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, $eProduct] = $this->scene();

		$this->connect(self::USER);

		$eProducer = $eContract['producer'];

		$eContractFinished = $this->contract($eProducer, $this->day(-300), $this->day(-200));
		$this->addProduct($eContractFinished, $eProduct, $eContract);
		$this->open($eContractFinished);

		$eContractCloser = $this->contract($eProducer, $this->day(-190), $this->day(-150));
		$this->addProduct($eContractCloser, $eProduct, $eContract);
		$this->open($eContractCloser);

		// Le lien en direct : la copie par sa page demanderait une période où le producteur tient des
		// dates à venir, et le décor veut une copie passée, dont le produit a changé.
		$eContractCopy = $this->contract($eProducer, $this->day(-100), $this->day(-50));
		$this->addProduct($eContractCopy, $this->product(), $eContract);
		$this->open($eContractCopy);
		$this->tune($eContractCopy, ['duplicatedFrom' => $eContractFinished]);

		// Une copie sans période, comme le produit en écrivait avant le 2026-11-20 (`draftWithoutPeriod()`),
		// d'un terminé qui n'a pas d'autre suite.
		$eContractAlone = $this->contract($eProducer, $this->day(-600), $this->day(-500));
		$this->open($eContractAlone);

		$eContractCopyWithoutPeriod = $this->contract($eProducer, $this->day(-100), $this->day(-50));
		$this->tune($eContractCopyWithoutPeriod, ['duplicatedFrom' => $eContractAlone, 'startAt' => NULL, 'endAt' => NULL, 'subscriptionEndAt' => NULL]);

		$this->connect($this->userProducer);

		$data = $this->readList($eProducer, Contract::PRODUCER);

		$this->assertTrue($eContractCloser['startAt'] < $eContractCopy['startAt'], 'témoin : le contrat qui porte le produit ne commence pas avant la copie');
		$this->assertTrue($data->cContractFinished[$eContractFinished['id']]['eContractNext']->is($eContractCopy), 'la suite du terminé n\'est pas sa copie');
		$this->assertTrue($data->cContractFinished[$eContractAlone['id']]['eContractNext']->empty(), 'une copie sans période est la suite du terminé');

	}

	/**
	 * Un terminé, et après lui un contrat du même type qui ne porte aucun de ses produits et n'en est
	 * pas la copie : le terminé n'a pas de suite, et reste à reconduire.
	 */
	public function testNoCopyAndNoCommonProductIsNoSequel(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, $eProduct] = $this->scene();

		$this->connect(self::USER);

		$eProducer = $eContract['producer'];

		$eContractFinished = $this->contract($eProducer, $this->day(-300), $this->day(-200));
		$this->addProduct($eContractFinished, $this->product(), $eContract);
		$this->open($eContractFinished);

		$this->connect($this->userProducer);

		$data = $this->readList($eProducer, Contract::PRODUCER);

		$this->assertTrue($eContract['startAt'] > $eContractFinished['endAt'] and $eContract['profile'] === $eContractFinished['profile'], 'témoin : le contrat de la scène ne commence pas après le terminé, ou n\'est pas du même type');
		$this->assertTrue($data->cContractFinished[$eContractFinished['id']]['eContractNext']->empty(), 'le terminé prend pour suite un contrat sans produit commun ni lien de copie');
		$this->assertEquals(Contract::FINISHED_RENEW, $data->cContractFinished[$eContractFinished['id']]['finishedAs'], 'le terminé sans suite n\'est pas à reconduire');

	}

	public function testTheYearsOfAPeriod(): void {

		$this->assertEquals('2026', Contract::getYears('2026-03-01', '2026-11-30'), 'une période dans une année ne dit pas son année');
		$this->assertEquals('2025-2026', Contract::getYears('2025-09-01', '2026-08-31'), 'une période sur deux années ne dit pas les deux');

	}

	/**
	 * Le contrat de la scène, archivé, livre ses dates ; un archivé sur une période où le producteur ne
	 * tient rien n'en livre aucune ; un terminé encore ouvert, qui pose le tableau en tête, livre la
	 * première date de la scène, reculée dans sa période, mais n'a pas de bilan.
	 */
	public function testOnlyAnArchivedContractThatDeliveredHasABalance(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$eProducer = $eContract['producer'];

		$this->backdate($this->nth($cDistribution, 0), 150);

		// Écritures directes : l'archivage par sa page relèverait ce qui reste ouvert, et le décor ne veut
		// que l'état de chaque contrat.
		$this->tune($eContract, ['status' => Contract::ARCHIVED]);

		$eContractEmpty = $this->contract($eProducer, $this->day(-300), $this->day(-250));
		$this->tune($eContractEmpty, ['status' => Contract::ARCHIVED]);

		$eContractFinished = $this->contract($eProducer, $this->day(-200), $this->day(-100));
		$this->open($eContractFinished);

		$this->assertTrue(BalanceLib::hasDates($eContractFinished), 'témoin : le terminé ouvert ne livre pas la date reculée');

		$dataAmap = $this->readAmap();

		$this->connect($this->userProducer);

		$data = $this->readList($eProducer, Contract::PRODUCER);

		foreach(['producteur' => $data->cContractFinished, 'bureau' => $dataAmap->cContractFinished] as $side => $cContractFinished) {

			$this->assertEquals(
				[TRUE, FALSE, FALSE],
				[$cContractFinished[$eContract['id']]['hasBalance'], $cContractFinished[$eContractEmpty['id']]['hasBalance'], $cContractFinished[$eContractFinished['id']]['hasBalance']],
				'côté '.$side.', le bilan n\'est pas celui du seul archivé qui a livré'
			);

		}

		$html = $this->renderList($data);

		$this->assertTrue(str_contains($html, ContractUi::urlContract($data->eStructure, $eContract, 'bilan')), 'le rang de l\'archivé qui a livré ne mène pas à son bilan');
		$this->assertFalse(str_contains($html, ContractUi::urlContract($data->eStructure, $eContractEmpty, 'bilan')), 'le rang de l\'archivé sans date mène à un bilan qu\'il n\'a pas');

		$htmlAmap = new ContractUi()->getAmapList($dataAmap->eStructure, $dataAmap->cProducer, $dataAmap->cContractFinished, $dataAmap->finishedOlder, $dataAmap->finishedAll, $dataAmap->finishedPlaces);

		$this->assertTrue(str_contains($htmlAmap, ContractUi::urlContract($eStructureAmap, $eContract, 'bilan')), 'au bureau, le rang de l\'archivé qui a livré ne mène pas à son bilan');

	}

	/** Une ligne de `$eProduct` sur le contrat, au catalogue de la ligne du contrat de la scène. */
	private function addProduct(Contract $eContract, \product\Product $eProduct, Contract $eContractScene): void {
		$this->line($eContract, $eProduct, ContractProductLib::getByContract($eContractScene)->first()['catalog']);
	}

	/**
	 * La page Contrats d'un producteur telle que la route la prépare. Les rattachements sont mémoïsés
	 * par processus (`ProducerLib::getMemorizedByProducer()`) : la remise à zéro fait relire au
	 * rattachement ce que le décor vient d'écrire.
	 */
	private function readList(Producer $eProducer, string $side): \stdClass {

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$url = match($side) {
			Contract::PRODUCER => 'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats',
			Contract::AMAP => 'ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats'
		};

		$action = $this->executePageAction($url, [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la page Contrats ne s\'ouvre pas sur '.$url);

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** La page Contrats du bureau, sous le compte connecté. */
	private function readAmap(): \stdClass {

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$action = $this->executePageAction('ferme/'.$this->amap.'/producteurs/contrats', [], 'GET');

		$this->assertTrue($action instanceof \AmapAction, 'la page Contrats du bureau ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function renderList(\stdClass $data): string {
		return new ContractUi()->getList($data->eStructure, $data->eProducer, $data->cContract, $data->cContractFinished, $data->finishedOlder, $data->finishedAll, $data->finishedPlaces, $data->cDistributionHeld, $data->side, $data->create);
	}

}
?>
