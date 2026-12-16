<?php
namespace amap;

/**
 * Le calendrier des distributions dit où se tient une date quand ce n'est pas le point de retrait par
 * défaut : la page pose le point sur la date (`ePointElsewhere`), que le calendrier marque et que la
 * ligne nomme, et la légende compte les dates de chaque point. Une AMAP à un seul point ne marque rien.
 *
 * Chaque cas monte une AMAP dont le point par défaut est la salle du décor (`point()`), créée la
 * première, et une halle créée ensuite. La forme de la marque, de la légende et du badge se juge dans
 * Chrome, pas ici.
 */
class DistributionPointElsewhereTest extends DistributionFixtureTest {

	/** Le cas qui rougit si la page ne marque plus les dates tenues à un autre point que celui par défaut. */
	public function testTheDatesHeldElsewhereCarryTheirPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $ePoint, $ePointHall, $cDistribution] = $this->scene(4);

		$cDistributionHall = new \Collection([$cDistribution->first(), $cDistribution->last()]);
		$this->carry($cDistributionHall, $ePointHall);

		$data = $this->pageData($eStructure);
		$hall = $cDistributionHall->getIds();

		foreach($data->cDistributionShown as $eDistribution) {

			if(in_array($eDistribution['id'], $hall, TRUE)) {
				$this->assertTrue($eDistribution['ePointElsewhere']->is($ePointHall), 'la date du '.$eDistribution['shopDate']['deliveryDate'].', tenue à la halle, ne la porte pas');
			} else {
				$this->assertTrue($eDistribution['ePointElsewhere']->empty(), 'la date du '.$eDistribution['shopDate']['deliveryDate'].', tenue au point par défaut, est marquée');
			}

		}

		$this->assertEquals([
			[$ePoint['id'], $data->cDistributionShown->count() - 2, FALSE],
			[$ePointHall['id'], 2, TRUE]
		], $this->legend($data->pointLegend), 'la légende ne compte pas les dates de chaque point, le point par défaut en tête');

	}

	/** Une date qui porte encore le point par défaut parmi d'autres, état d'avant le 2026-11-21, s'y tient. */
	public function testADateCarryingTheDefaultPointAmongOthersIsNotElsewhere(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $ePoint, $ePointHall, $cDistribution] = $this->scene(3);

		$this->carry($cDistribution, $ePointHall, $ePoint);

		$data = $this->pageData($eStructure);

		foreach($data->cDistributionShown as $eDistribution) {
			$this->assertTrue($eDistribution['ePointElsewhere']->empty(), 'la date du '.$eDistribution['shopDate']['deliveryDate'].', qui porte le point par défaut, est marquée');
		}

		$this->assertEquals([], $data->pointLegend, 'une légende paraît sans aucune date marquée');

	}

	/** Le point par défaut changé, ce sont les dates restées à l'ancien qui se marquent. */
	public function testTheMarkFollowsTheChosenDefaultPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $ePoint, $ePointHall, $cDistribution] = $this->scene(3);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/configuration:doUpdatePointDefault', ['amap' => $eStructure['id'], 'pointDefault' => $ePointHall['id']]), 'le choix de la halle comme point par défaut est refusé');

		$data = $this->pageData($eStructure);

		foreach($data->cDistributionShown as $eDistribution) {
			$this->assertTrue($eDistribution['ePointElsewhere']->is($ePoint), 'la date du '.$eDistribution['shopDate']['deliveryDate'].', restée à la salle, ne la porte pas');
		}

		$this->assertEquals([[$ePoint['id'], $data->cDistributionShown->count(), TRUE]], $this->legend($data->pointLegend), 'la légende nomme un point sans date, ou ne compte pas les dates de la salle');

	}

	/** Une AMAP à un seul point ne marque aucune date et n'a pas de légende. */
	public function testAnAmapWithOnePointMarksNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);
		$this->shop($eStructure);
		$this->solePoint($eStructure);

		$cDistribution = $this->season($eStructure, 3);

		if($this->assertDecorPresent($cDistribution->notEmpty(), 'une saison posée sur l\'AMAP du décor') === FALSE) {
			return;
		}

		$data = $this->pageData($eStructure);

		foreach($data->cDistributionShown as $eDistribution) {
			$this->assertTrue($eDistribution['ePointElsewhere']->empty(), 'la date du '.$eDistribution['shopDate']['deliveryDate'].' est marquée sur une AMAP à un point');
		}

		$this->assertEquals([], $data->pointLegend, 'une AMAP à un point a une légende');

	}

	/**
	 * L'AMAP du décor à deux points, la salle par défaut, et une saison qui ne porte que la salle.
	 *
	 * @return array{0: \structure\Structure, 1: \shop\Point, 2: \shop\Point, 3: \Collection}
	 */
	private function scene(int $weeks): array {

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);
		$this->shop($eStructure);

		$ePoint = $this->solePoint($eStructure);
		$ePointHall = $this->place($eStructure, 'zzTest Halle '.uniqid());

		$cDistribution = $this->season($eStructure, $weeks);

		$this->assertEquals($weeks, $cDistribution->count(), 'la saison ne pose pas ses dates');

		return [$eStructure, $ePoint, $ePointHall, $cDistribution];

	}

	/** Un point de retrait de plus, nommé à part à chaque lancement : la transaction défait la ligne, pas l'unique sur le nom. */
	private function place(\structure\Structure $eStructure, string $name): \shop\Point {

		$ePoint = new \shop\Point([
			'structure' => $eStructure,
			'type' => \shop\Point::PLACE,
			'mode' => NULL,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

		$fw = new \FailWatch();

		$ePoint->build(\shop\PointLib::getPropertiesCreate()($ePoint), [
			'name' => $name,
			'address' => 'Place du Marché',
			'place' => '69670 Vaugneray'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('point refusé : '.json_encode($fw->get())));

		\shop\PointLib::create($ePoint);

		return $ePoint;

	}

	/** Ce que la page des distributions prépare pour l'écran. */
	private function pageData(\structure\Structure $eStructure): \stdClass {

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/distributions', [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** La légende réduite à ce qu'elle dit : le point, son nombre de dates, et s'il est ailleurs. */
	private function legend(array $pointLegend): array {
		return array_map(fn(array $entry) => [$entry['point']['id'], $entry['dates'], $entry['elsewhere']], $pointLegend);
	}

}
?>
