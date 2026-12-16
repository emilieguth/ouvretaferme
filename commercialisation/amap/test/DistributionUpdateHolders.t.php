<?php
namespace amap;

/**
 * « Choisir des producteurs » d'une date que personne ne livre, depuis sa fiche dans les onglets ou
 * depuis sa ligne dans la liste : le panneau des dates de chaque producteur, pris par la date
 * (`DistributionHolderLib::synchronizeByDistribution()`).
 *
 * Ce qui s'y prouve :
 * 1. le panneau liste les producteurs actifs de l'AMAP, et pas un producteur retiré ;
 * 2. l'enregistrement pose la date chez les producteurs cochés et chez eux seuls, et la date sous la
 *    fiche les porte ; une date au-delà des onglets offre le geste par sa ligne et par son jour du
 *    calendrier, et mène de nouveau à sa feuille une fois tenue, comme une date annulée ;
 * 3. un producteur décoché qui tenait la date la perd, comme dans le panneau de sa fiche ;
 * 4. un identifiant qui n'est pas celui d'un producteur proposé se refuse, sans rien écrire, et un
 *    producteur qui a annulé sa livraison est grisé et le reste quand on décoche tout ;
 * 5. qui gère une structure productrice de l'AMAP, sans en tenir le bureau, n'ouvre ni n'enregistre
 *    le panneau d'une date, et une date annulée ne l'ouvre plus.
 *
 * Décor : `DistributionFixtureTest`, l'AMAP semée avec une saison posée dans la transaction de la
 * méthode, et ses trois structures productrices rattachées.
 *
 * Lancement : dev/test package=amap file=DistributionUpdateHolders
 */
class DistributionUpdateHoldersTest extends DistributionFixtureTest {

	public function testPanelListsActiveProducers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();
		[$eProducerFirst, $eProducerSecond, $eProducerThird] = $this->links();

		ProducerLib::archive($eProducerThird);

		$eDistribution = $cDistribution->first();

		$action = $this->executePageAction('amap/distribution:updateHolders', ['id' => $eDistribution['id']], 'GET');

		if($this->assertDecorPresent($action instanceof \ViewAction, 'le panneau ouvert par le bureau') === FALSE) {
			return;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$listed = $data->cProducer->getIds();
		sort($listed);

		$this->assertEquals($this->activeIds(), $listed, 'le panneau ne liste pas les producteurs actifs de l\'AMAP');
		$this->assertTrue(in_array($eProducerFirst['id'], $listed, TRUE) and in_array($eProducerSecond['id'], $listed, TRUE), 'un producteur rattaché manque au panneau');
		$this->assertFalse(in_array($eProducerThird['id'], $listed, TRUE), 'le producteur retiré est proposé');

		$this->assertEquals(
			[FALSE, FALSE],
			[$data->cProducer[$eProducerFirst['id']]['isHeld'], $data->cProducer[$eProducerFirst['id']]['isLocked']],
			'un producteur qui ne tient pas la date est coché ou figé'
		);

	}

	public function testSaveSetsCheckedProducersOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();

		if($this->assertDecorPresent($cDistribution->count() > 2, 'trois dates désignables') === FALSE) {
			return;
		}

		[$eProducerFirst, $eProducerSecond, $eProducerThird] = $this->links();

		// La deuxième date : la première est la date dépliée, la deuxième la suit.
		$eDistribution = $cDistribution->slice(1, 1)->first();

		$this->assertEquals(TRUE, $this->comingUnheld($eDistribution), 'témoin : la date ne suit pas la fiche, sans producteur');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->save($eDistribution, [$eProducerFirst, $eProducerSecond]),
			'le bureau n\'enregistre pas les producteurs de la date'
		);

		$this->assertEquals(
			[[$eDistribution['id']], [$eDistribution['id']], []],
			[$this->held($eProducerFirst), $this->held($eProducerSecond), $this->held($eProducerThird)],
			'la date n\'est pas tenue par les seuls producteurs cochés'
		);

		$this->assertEquals(FALSE, $this->comingUnheld($eDistribution), 'la date tenue reste sans producteur sous la fiche');

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->save($eDistribution, [$eProducerSecond]),
			'le bureau n\'enregistre pas un producteur décoché'
		);

		$this->assertEquals(
			[[], [$eDistribution['id']]],
			[$this->held($eProducerFirst), $this->held($eProducerSecond)],
			'le producteur décoché tient encore la date, ou le producteur resté coché l\'a perdue'
		);

	}

	public function testADateBeyondTheTabsOffersItsProducersOnItsLineAndItsDay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();

		if($this->assertDecorPresent($cDistribution->count() > DistributionLib::COMING + 2, 'deux dates au-delà des onglets') === FALSE) {
			return;
		}

		[$eProducerFirst] = $this->links();

		// Les deux premières dates qui suivent les onglets : la fiche dépliée, puis les `COMING` suivantes.
		$eDistribution = $cDistribution->slice(DistributionLib::COMING + 1, 1)->first();
		$eDistributionCanceled = $cDistribution->slice(DistributionLib::COMING + 2, 1)->first();

		$this->assertEquals(
			['line' => TRUE, 'day' => TRUE],
			$this->toChoose($eDistribution),
			'la date au-delà des onglets, sans producteur, ne mène pas à « Choisir des producteurs » par sa ligne et par son jour'
		);

		$this->assertEquals(
			[\ReloadAction::class, NULL],
			$this->save($eDistribution, [$eProducerFirst]),
			'le bureau n\'enregistre pas les producteurs de la date'
		);

		$this->assertEquals(
			['line' => FALSE, 'day' => FALSE],
			$this->toChoose($eDistribution),
			'la date tenue mène encore à « Choisir des producteurs » par sa ligne ou par son jour'
		);

		DistributionLib::updateStatusCollection(new \Collection([$eDistributionCanceled]), Distribution::CANCELED);

		$this->assertEquals(
			['line' => FALSE, 'day' => FALSE],
			$this->toChoose($eDistributionCanceled),
			'la date annulée sans producteur mène à « Choisir des producteurs » par sa ligne ou par son jour'
		);

	}

	public function testForeignProducerIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();
		[$eProducerFirst, , $eProducerThird] = $this->links();

		ProducerLib::archive($eProducerThird);

		$this->assertEquals(
			[\FailAction::class, 'DistributionHolder::producer.designable'],
			$this->save($cDistribution->first(), [$eProducerFirst, $eProducerThird]),
			'un producteur retiré se coche'
		);

		$this->assertEquals([[], []], [$this->held($eProducerFirst), $this->held($eProducerThird)], 'un refus a écrit');

	}

	public function testLockedProducerIsUntouched(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();
		[$eProducerFirst, $eProducerSecond] = $this->links();

		$eDistribution = $cDistribution->first();

		$this->save($eDistribution, [$eProducerFirst, $eProducerSecond]);

		// Écrite sans `cancelDelivery()`, comme dans `ProducerChoosesDatesTest` : seul l'état compte ici.
		$eDistributionHolder = DistributionHolder::model()
			->select('id')
			->whereProducer($eProducerFirst)
			->whereDistribution($eDistribution)
			->get();
		$eDistributionHolder['status'] = DistributionHolder::CANCELED;
		DistributionHolderLib::update($eDistributionHolder, ['status']);

		$action = $this->executePageAction('amap/distribution:updateHolders', ['id' => $eDistribution['id']], 'GET');
		$cProducer = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cProducer;

		$this->assertEquals(
			// Toujours désigné (`DistributionHolder::getStatusesDesignated()`), donc coché, mais figé.
			[[TRUE, TRUE], [TRUE, FALSE]],
			[
				[$cProducer[$eProducerFirst['id']]['isHeld'], $cProducer[$eProducerFirst['id']]['isLocked']],
				[$cProducer[$eProducerSecond['id']]['isHeld'], $cProducer[$eProducerSecond['id']]['isLocked']]
			],
			'le producteur qui a annulé n\'est pas grisé, ou celui qui livre l\'est'
		);

		// La désignation descend avec la case : la ligne grisée en tire sa raison.
		$this->assertEquals(
			[DistributionHolder::CANCELED, [DistributionHolder::ACTIVE, FALSE, FALSE]],
			[
				$cProducer[$eProducerFirst['id']]['eDistributionHolder']['status'],
				[
					$cProducer[$eProducerSecond['id']]['eDistributionHolder']['status'],
					$cProducer[$eProducerSecond['id']]['eDistributionHolder']['served'],
					$cProducer[$eProducerSecond['id']]['eDistributionHolder']['hosting']
				]
			],
			'la case ne porte pas la désignation qui la retient, ou une date sans panier se lit servie'
		);

		// Tout décoché par un POST forgé, la case grisée comprise : son annulation reste.
		$this->assertEquals([\ReloadAction::class, NULL], $this->save($eDistribution, []), 'le bureau n\'enregistre pas');

		$this->assertEquals(
			[DistributionHolder::CANCELED, []],
			[
				DistributionHolder::model()->select('status')->whereId($eDistributionHolder['id'])->get()['status'],
				$this->held($eProducerSecond)
			],
			'l\'annulation du producteur grisé a changé, ou le producteur décoché tient encore la date'
		);

	}

	public function testWithoutBureauIsRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$cDistribution = $this->scene();
		[$eProducerFirst] = $this->links();

		$eDistribution = $cDistribution->first();

		// Il gère la structure qui livre, la porte producteur de `Producer::canUpdateDates()` : la date,
		// elle, est au bureau.
		$this->connect($this->userProducer);

		$this->assertEquals(
			[\NotExistsAction::class, \NotExistsAction::class],
			[
				$this->executePage('amap/distribution:updateHolders', ['id' => $eDistribution['id']], 'GET')[0],
				$this->save($eDistribution, [$eProducerFirst])[0]
			],
			'le producteur ouvre ou enregistre le panneau d\'une date'
		);

		$this->assertEquals([], $this->held($eProducerFirst), 'un refus a écrit');

		$this->connect(self::USER);

		$this->cancelAll(new \Collection([$eDistribution['id'] => $eDistribution]));

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptUpdateHolder'],
			$this->executePage('amap/distribution:updateHolders', ['id' => $eDistribution['id']], 'GET'),
			'une date annulée ouvre le panneau'
		);

	}

	/** L'AMAP du décor, son calendrier réglé et une saison rendue désignable. */
	private function scene(): \Collection {

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);
		$this->season($eStructure);

		return DistributionLib::getUpcomingByAmap($eStructure);

	}

	/**
	 * Les trois structures productrices du décor rattachées à l'AMAP, relues avec leur sélection.
	 *
	 * @return Producer[]
	 */
	private function links(): array {

		$producers = [];

		foreach([[$this->structureFirst, $this->userProducer], [$this->structureSecond, $this->userProducer], [$this->producer, self::USER]] as [$structure, $user]) {

			$eProducer = new Producer([
				'amap' => $this->getStructure($this->amap),
				'producer' => $this->getStructure($structure),
				'user' => $this->getUser($user)
			]);

			ProducerLib::create($eProducer);

			$producers[] = Producer::model()
				->select(Producer::getSelection())
				->whereId($eProducer['id'])
				->get();

		}

		return $producers;

	}

	/** Le geste du panneau par l'adresse du produit, sous la forme que postent ses cases. */
	private function save(Distribution $eDistribution, array $producers): array {

		$posted = [];

		foreach($producers as $eProducer) {
			$posted[$eProducer['id']] = $eProducer['id'];
		}

		return $this->executePage('amap/distribution:doUpdateHolders', [
			'id' => $eDistribution['id'],
			'producers' => $posted
		]);

	}

	private function activeIds(): array {

		$ids = Producer::model()
			->select('id')
			->whereAmap($this->amap)
			->whereStatus(Producer::ACTIVE)
			->getCollection()
			->getIds();

		sort($ids);

		return $ids;

	}

	/**
	 * Si personne ne tient la date parmi celles qui suivent la fiche, telles que la page les prépare, ou
	 * NULL quand elle n'en est pas.
	 */
	private function comingUnheld(Distribution $eDistribution): ?bool {

		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$this->amap.'/distributions', [], 'GET');
		$cDistributionComing = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->cDistributionComing;

		if($cDistributionComing->offsetExists($eDistribution['id']) === FALSE) {
			return NULL;
		}

		return $cDistributionComing[$eDistribution['id']]['cDistributionHolder']->empty();

	}

	/**
	 * Si la ligne de la date dans la liste de la saison et son jour du calendrier, tels que la page les
	 * prépare, mènent à « Choisir des producteurs » (`DistributionUi::isHolderToChoose()`), ou NULL pour
	 * une voie où la date n'est pas.
	 */
	private function toChoose(Distribution $eDistribution): array {

		$this->forgetSeed();

		$action = $this->executePageAction('ferme/'.$this->amap.'/distributions', [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
		$guard = new \ReflectionMethod(DistributionUi::class, 'isHolderToChoose');

		$eDistributionDay = new Distribution();

		foreach($data->calendar as $sheet) {
			foreach($sheet['days'] as $day => $eDistributionCalendar) {
				if($sheet['month'].'-'.sprintf('%02d', $day) === $eDistribution['shopDate']['deliveryDate']) {
					$eDistributionDay = $eDistributionCalendar;
				}
			}
		}

		return [
			'line' => $data->cDistributionShown->offsetExists($eDistribution['id']) ? $guard->invoke(NULL, $data->cDistributionShown[$eDistribution['id']]) : NULL,
			'day' => $eDistributionDay->is($eDistribution) ? $guard->invoke(NULL, $eDistributionDay) : NULL
		];

	}

	private function held(Producer $eProducer): array {

		$held = DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated());
		sort($held);

		return $held;

	}

}
?>
