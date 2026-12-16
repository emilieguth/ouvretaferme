<?php
namespace amap;

/**
 * La mise en route du producteur dans une AMAP (décidé le 2026-11-20) : ses dates puis son contrat,
 * jusqu'à la première souscription signée, lus par `StartLib::fillByProducers()` sur la liste de ses
 * AMAP, dont chaque carte dit la première étape qui reste à faire.
 *
 * Ce qui s'y prouve :
 * 1. chaque étape suit la donnée, des dates que le bureau n'a pas posées au contrat publié, et un
 *    contrat publié reste fait quand les dates partent ensuite, l'étape des dates se rouvrant ;
 * 2. la première souscription signée la clôt, et une souscription annulée ensuite ne la rouvre pas ;
 * 3. un rattachement retiré n'a pas de mise en route ;
 * 4. la liste lit chaque AMAP pour elle-même dans une seule lecture, et compte les dates à choisir
 *    comme l'écran de l'AMAP, y compris quand toutes ses distributions sont annulées.
 *
 * Aucune assertion sur un libellé : les états se lisent sur ce que la page prépare.
 *
 * Décor : `SubscriptionFixtureTest`, plus l'AMAP sans adhérent (`seedAmapBlank()`), que la structure
 * qui livre rejoint pour que la liste de ses AMAP ne mène pas droit à la seule qu'elle livre.
 *
 * Lancement : dev/test package=amap file=ProducerStart
 */
class ProducerStartTest extends SubscriptionFixtureTest {

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function testStepsFollowTheData(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);
		$this->writeCharter($eStructureAmap);
		$this->shop($eStructureAmap);
		$this->point($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);
		$this->linkBlank($this->structureFirst);

		$this->connect($this->userProducer);

		$data = $this->producerScreen($eProducer);
		$start = $this->start($eProducer);

		$this->assertEquals(
			[$this->done(FALSE, FALSE), 0],
			[$start['done'], $data->eProducer['distributionsDesignable']],
			'sans date posée, les dates ne restent pas à faire, ou des dates à choisir sont comptées'
		);

		$this->connect(self::USER);

		$cDistribution = $this->season($eStructureAmap);

		$this->connect($this->userProducer);

		$data = $this->producerScreen($eProducer);
		$start = $this->start($eProducer);

		$this->assertEquals(
			[$this->done(FALSE, FALSE), $cDistribution->count()],
			[$start['done'], $data->eProducer['distributionsDesignable']],
			'les dates posées, les choisir ne reste pas à faire'
		);

		$this->hold($eProducer, $cDistribution, ...array_values(iterator_to_array($cDistribution)));

		$start = $this->start($eProducer);

		$this->assertEquals(
			[$this->done(TRUE, FALSE), TRUE],
			[$start['done'], $start['eContract']->empty()],
			'ses dates tenues, elles ne comptent pas faites, ou un contrat est lu'
		);

		$this->connect(self::USER);

		$eContract = $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

		$this->connect($this->userProducer);

		$start = $this->start($eProducer);

		$this->assertEquals(
			[$this->done(TRUE, FALSE), $eContract['id'], Contract::DRAFT],
			[$start['done'], $start['eContract']['id'], $start['eContract']['status']],
			'son brouillon, la mise en route compte le contrat fait, ou montre un autre contrat'
		);

		$this->open($eContract);

		$start = $this->start($eProducer);

		$this->assertEquals(
			$this->done(TRUE, TRUE),
			$start['done'],
			'son contrat publié, la mise en route ne le compte pas fait'
		);

		$this->hold($eProducer, $cDistribution);

		$data = $this->producerScreen($eProducer);
		$start = $this->start($eProducer);

		$this->assertEquals(
			[$this->done(FALSE, TRUE), $cDistribution->count()],
			[$start['done'], $data->eProducer['distributionsDesignable']],
			'ses dates rendues après la publication, le contrat ne reste pas fait, ou les dates ne se rouvrent pas'
		);

	}

	public function testSignatureEndsTheStart(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$this->linkBlank($eProducer['producer']['id']);

		$this->assertEquals(
			$this->done(TRUE, TRUE),
			$this->start($eProducer)['done'] ?? NULL,
			'témoin : son contrat publié sans adhérent, la mise en route est déjà finie'
		);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Camille'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(NULL, $this->start($eProducer), 'une souscription signée laisse la mise en route');

		// Le geste d'annulation n'est pas ce qui se juge : seul compte qu'une souscription annulée garde
		// sa signature, que la mise en route lit.
		$eSubscription['status'] = Subscription::CANCELED;
		Subscription::model()->select(['status'])->update($eSubscription);

		$this->assertEquals(NULL, $this->start($eProducer), 'la souscription annulée rouvre la mise en route');

	}

	public function testArchivedProducerHasNoStart(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);

		$this->assertTrue($this->started($eProducer) !== NULL, 'témoin : un rattachement actif n\'a pas de mise en route');

		ProducerLib::archive($eProducer);

		$this->assertEquals(NULL, $this->started($eProducer), 'un rattachement retiré a une mise en route');

	}

	public function testListReadsEachAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$this->configure($eStructureAmap);
		$cDistribution = $this->season($eStructureAmap);

		$eProducer = $this->link($this->structureFirst);
		$eProducerBlank = $this->linkBlank($this->structureFirst);

		$this->connect($this->userProducer);

		$cProducer = $this->producerList();

		$this->assertEquals(
			[
				[$cDistribution->count(), FALSE],
				[0, FALSE],
			],
			[
				[$cProducer[$eProducer['id']]['distributionsDesignable'], $cProducer[$eProducer['id']]['start']['done']['held']],
				[$cProducer[$eProducerBlank['id']]['distributionsDesignable'], $cProducer[$eProducerBlank['id']]['start']['done']['held']],
			],
			'la liste ne lit pas chaque AMAP pour elle-même'
		);

		$this->assertEquals(
			[$cProducer[$eProducer['id']]['distributionsDesignable'], $cProducer[$eProducerBlank['id']]['distributionsDesignable']],
			[$this->producerScreen($eProducer)->eProducer['distributionsDesignable'], $this->producerScreen($eProducerBlank)->eProducer['distributionsDesignable']],
			'la liste et l\'écran de l\'AMAP ne comptent pas les mêmes dates à choisir'
		);

		// Toutes les dates annulées : aucune ne se choisit plus, et la carte n'en compte plus que l'écran
		// de l'AMAP ne propose pas.
		$this->connect(self::USER);

		$this->cancelAll($cDistribution);

		$this->connect($this->userProducer);

		$this->assertEquals(
			[0, 0],
			[$this->producerList()[$eProducer['id']]['distributionsDesignable'], $this->producerScreen($eProducer)->eProducer['distributionsDesignable']],
			'ses distributions annulées, la liste ou l\'écran de l\'AMAP compte encore des dates à choisir'
		);

	}

	/** L'état des deux étapes, dans leur ordre. */
	private function done(bool $held, bool $contract): array {
		return ['held' => $held, 'contract' => $contract];
	}

	/**
	 * Ce que l'écran de l'AMAP côté producteur prépare, sans la vue. La liste des AMAP de la structure
	 * est mémoïsée par processus (`ProducerLib::getMemorizedByProducer()`) : sans l'oublier, l'écran
	 * relirait le rattachement d'avant.
	 */
	private function producerScreen(Producer $eProducer): \stdClass {

		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'], [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Les cartes de la liste des AMAP d'une structure qui livre, `structureFirst` par défaut, comme la page les prépare. */
	private function producerList(?int $structure = NULL): \Collection {

		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.($structure ?? $this->structureFirst).'/amap', [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cProducer;

	}

	/**
	 * La mise en route que la carte de ce rattachement dit, sur la liste des AMAP de sa structure. La
	 * liste mène droit à une AMAP seule : la structure doit en livrer une seconde (`linkBlank()`).
	 */
	private function start(Producer $eProducer): ?array {
		return $this->producerList($eProducer['producer']['id'])[$eProducer['id']]['start'];
	}

	/** La mise en route d'un rattachement relu, sans date tenue. */
	private function started(Producer $eProducer): ?array {

		$eProducer = Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

		$eProducer['eDistributionNext'] = new Distribution();

		StartLib::fillByProducers(new \Collection([$eProducer['id'] => $eProducer]));

		return $eProducer['start'];

	}

	/** Un rattachement actif de `$structure` à l'AMAP sans adhérent, relu avec sa sélection. */
	private function linkBlank(int $structure): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($this->amapBlank),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		ProducerLib::create($eProducer);

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

}
?>
