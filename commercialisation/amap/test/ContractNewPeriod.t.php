<?php
namespace amap;

/**
 * La période qu'un contrat neuf propose va de la première à la dernière date que le producteur tient,
 * sans s'arrêter à une saison de l'AMAP.
 *
 * Ce qui s'y prouve :
 * 1. `ContractLib::getNew()` va de la première date tenue à la dernière de toutes, même quand elles
 *    passent d'une saison de l'AMAP à la suivante ;
 * 2. la marche 2 du tunnel et la marche « La période » d'un brouillon sans période proposent la même
 *    fin ;
 * 3. une clôture des souscriptions plus d'un an avant le début se refuse, une clôture déjà passée
 *    reste permise.
 *
 * Décor : celui de `DistributionFixtureTest`. L'heure est figée au 1er septembre 2026 : la saison en
 * cours part le jeudi 1er octobre 2026 et compte 26 jeudis jusqu'au 25 mars 2027, la suivante va du
 * 30 septembre 2027 au 23 mars 2028. Le producteur tient tous les jeudis des deux.
 *
 * Lancement : dev/test package=amap file=ContractNewPeriod
 */
class ContractNewPeriodTest extends DistributionFixtureTest {

	const CLOCK = '2026-09-01 10:00:00';

	const NEXT_START = '2027-09-30';
	const NEXT_END = '2028-03-23';

	public function testTheProposedPeriodGoesToTheLastHeldDate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect($this->userProducer);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistribution = $this->season($eStructure, 26);

		$eShop = $this->shop($eStructure);
		$calendar = DistributionLib::getCollectionCalendar(ConfigurationLib::readByStructure($eStructure), $eShop, DistributionLib::getCollectionPoints($eStructure), self::NEXT_START, self::NEXT_END, Producer::W1, NULL);

		DistributionLib::createCollection($eStructure, $this->prepare($eStructure, $eShop, self::NEXT_START, self::NEXT_END, $calendar['datesChecked']));

		$cDistributionNext = DistributionLib::getByPeriod($eStructure, self::NEXT_START, self::NEXT_END);

		$eProducer = $this->link($this->structureFirst);

		// Le brouillon sans période, comme le produit en écrivait avant les dates jusqu'au 2026-11-20.
		$eContract = $this->draft($eProducer);

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);
		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistributionNext, $cDistributionNext);

		$cDistributionHeld = DistributionHolderLib::getUpcomingByProducer($eProducer);

		$this->assertEquals(['2026-10-01', '2028-03-23'], [$cDistributionHeld->first()['shopDate']['deliveryDate'], $cDistributionHeld->last()['shopDate']['deliveryDate']], 'le producteur ne tient pas les deux saisons du décor');

		$eContractNew = ContractLib::getNew($eProducer, $cDistributionHeld);

		$this->assertEquals(['2026-10-01', '2028-03-23'], [$eContractNew['startAt'], $eContractNew['endAt']], 'la période proposée s\'arrête avant la dernière date tenue');

		$path = 'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'];

		$dataCreate = $this->data($this->executePageAction($path.'/contrats/creer', ['profile' => Contract::SEASON_BASKET], 'GET'));

		$this->assertEquals(['2026-10-01', '2028-03-23'], [$dataCreate->eContract['startAt'], $dataCreate->eContract['endAt']], 'la marche 2 ne propose pas toute la période tenue');

		$dataPeriod = $this->data($this->executePageAction($path.'/contrats/'.$eContract['id'].'/periode', [], 'GET'));

		$this->assertEquals(['2026-10-01', '2028-03-23'], [$dataPeriod->eContract['startAt'], $dataPeriod->eContract['endAt']], 'la marche « La période » ne propose pas toute la période tenue');

		$eContractEmpty = ContractLib::getNew($eProducer);

		$this->assertEquals([NULL, NULL], [$eContractEmpty['startAt'], $eContractEmpty['endAt']], 'sans date tenue, une période est proposée');

	}

	/**
	 * Une clôture des souscriptions plus d'un an avant le début est une date mal saisie, qui fermerait
	 * le contrat avant qu'il soit montré. Un mois avant, et une clôture déjà passée, restent permis.
	 */
	public function testASubscriptionEndMoreThanAYearBeforeTheStartIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->setClock(self::CLOCK);
		$this->connect($this->userProducer);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$cDistribution = $this->season($eStructure, 26);

		$eProducer = $this->link($this->structureFirst);

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);

		$build = function(string $subscriptionEndAt) use($eProducer): array {

			// Le compte que la page pose avant de construire (`Contract::startAt.heldDates`).
			$eProducer['holds'] = DistributionHolderLib::countUpcomingByProducer($eProducer);

			$eContract = ContractLib::getNew($eProducer, DistributionHolderLib::getUpcomingByProducer($eProducer));

			$fw = new \FailWatch();

			$eContract->build(ContractLib::getPropertiesCreate(), [
				'name' => 'zzTest F20 '.uniqid(),
				'profile' => Contract::SEASON_BASKET,
				'startAt' => '2026-10-01',
				'endAt' => '2027-03-25',
				'subscriptionEndAt' => $subscriptionEndAt,
				'places' => ''
			]);

			return array_column($fw->get(), 1);

		};

		$this->assertTrue(in_array('Contract::subscriptionEndAt.early', $build('2025-09-30'), TRUE), 'une clôture plus d\'un an avant le début passe');
		$this->assertFalse(in_array('Contract::subscriptionEndAt.early', $build('2025-10-01'), TRUE), 'une clôture un an avant le début, jour pour jour, est refusée');
		$this->assertEquals([], $build('2026-08-15'), 'une clôture déjà passée, un mois et demi avant le début, est refusée');

	}

	/** Ce qu'une page prépare pour sa vue. */
	private function data(?\Action $action): \stdClass {

		$this->assertTrue($action instanceof \ViewAction, 'la page ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Un rattachement actif de la structure passée, sur l'AMAP du décor. */
	private function link(int $structure): Producer {

		// Construit à la main comme dans `ContractTest::link()` : l'étape `joinable` de `build()` lit
		// la liste des structures que l'écran de rattachement propose, et ce décor n'éprouve pas le
		// rattachement, seulement ce qui se passe une fois qu'il existe.
		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducer, $this->getUser($this->userProducer));

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

	/**
	 * Un brouillon sans période, ouvert avant que le producteur tienne une date, comme le produit en
	 * écrivait jusqu'au 2026-11-20.
	 */
	private function draft(Producer $eProducer): Contract {

		// Le compte posé ne vient pas des dates : `heldDates` refuse tout contrat à qui n'en tient aucune,
		// et ce brouillon est justement celui que le produit écrivait avant cette règle.
		$eProducerBefore = clone $eProducer;
		$eProducerBefore['holds'] = 1;

		$eContract = ContractLib::getNew($eProducerBefore);

		$fw = new \FailWatch();

		$eContract->build(ContractLib::getPropertiesCreate(), [
			'name' => 'zzTest F7 '.uniqid(),
			'profile' => Contract::SEASON_BASKET,
			'startAt' => '2026-10-01',
			'endAt' => '2027-03-25',
			'subscriptionEndAt' => '',
			'places' => ''
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('brouillon refusé : '.json_encode($fw->get())));

		ContractLib::create($eContract);

		// Les bornes s'effacent sans `build()`, qui refuse une période vide à un contrat neuf
		// (`Contract::startAt.held`) : ce brouillon est celui que le produit n'écrit plus et sert encore.
		$eContract['startAt'] = NULL;
		$eContract['endAt'] = NULL;

		Contract::model()->select(['startAt', 'endAt'])->update($eContract);

		return ContractLib::getByProducerAndId($eProducer, $eContract['id']);

	}

}
?>
