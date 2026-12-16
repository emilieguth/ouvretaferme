<?php
namespace amap;

/**
 * Le point de retrait par défaut d'une AMAP (décidé le 2026-11-20) : une date neuve le reçoit, seul,
 * le bureau le choisit parmi les points de l'AMAP, le premier créé en tient lieu tant qu'aucun n'est
 * choisi ou quand le choisi est supprimé, et le panneau d'une date lui donne un seul point.
 *
 * Chaque cas monte une AMAP à deux points : la cour du décor (`point()`), créée la première, et une
 * halle créée ensuite.
 */
class DistributionPointDefaultTest extends DistributionFixtureTest {

	/** Le cas qui rougit si une date neuve reçoit encore tous les points actifs de l'AMAP. */
	public function testANewSeasonReceivesTheDefaultPointAlone(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $ePoint] = $this->scene();

		$cDistribution = $this->season($eStructure, 3);

		$this->assertEquals(3, $cDistribution->count(), 'la saison ne pose pas ses trois dates');

		foreach($cDistribution as $eDistribution) {
			$this->assertEquals([$ePoint['id']], $eDistribution['shopDate']['points'], 'la date du '.$eDistribution['shopDate']['deliveryDate'].' ne porte pas le seul point par défaut');
		}

	}

	/** Le point choisi par le bureau est écrit, et c'est lui que reçoivent les dates posées ensuite. */
	public function testTheChosenDefaultPointGoesToTheNewDates(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, , $ePointHall] = $this->scene();

		$this->assertEquals([\ReloadAction::class, NULL], $this->choose($eStructure, $ePointHall), 'le choix du point par défaut est refusé');
		$this->assertTrue(ConfigurationLib::readByStructure($eStructure)['pointDefault']->is($ePointHall), 'le point choisi n\'est pas écrit');

		foreach($this->season($eStructure, 2) as $eDistribution) {
			$this->assertEquals([$ePointHall['id']], $eDistribution['shopDate']['points'], 'la date du '.$eDistribution['shopDate']['deliveryDate'].' ne reçoit pas le point choisi');
		}

	}

	/** Sans choix, ou quand le point choisi est supprimé, le premier point créé tient lieu de point par défaut. */
	public function testTheFirstCreatedPointStandsInWithoutChoice(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $ePoint, $ePointHall] = $this->scene();

		$this->assertTrue($this->getPointDefault($eStructure)->is($ePoint), 'sans choix, le point par défaut n\'est pas le premier créé');

		$this->choose($eStructure, $ePointHall);

		$this->assertTrue($this->getPointDefault($eStructure)->is($ePointHall), 'le point choisi n\'est pas le point par défaut');

		\shop\PointLib::delete($ePointHall);

		$this->assertTrue($this->getPointDefault($eStructure)->is($ePoint), 'le point choisi supprimé, le premier créé ne reprend pas sa place');

	}

	/** Un point d'une autre structure, ou une valeur vide, ne devient pas le point par défaut. */
	public function testOnlyAPointOfTheAmapIsChosen(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $ePoint] = $this->scene();

		$ePointOther = $this->place($this->getStructure($this->structureFirst), 'zzTest Marché '.uniqid());

		$this->assertEquals([\FailAction::class, 'Configuration::pointDefault.owned'], $this->choose($eStructure, $ePointOther), 'le point d\'une autre structure passe');
		$this->assertEquals([\FailAction::class, 'Configuration::pointDefault.owned'], $this->executePage('amap/configuration:doUpdatePointDefault', ['amap' => $eStructure['id'], 'pointDefault' => '']), 'une valeur vide passe');

		$this->assertTrue(ConfigurationLib::readByStructure($eStructure)['pointDefault']->empty(), 'un choix refusé s\'écrit quand même');
		$this->assertTrue($this->getPointDefault($eStructure)->is($ePoint), 'un choix refusé change le point par défaut');

	}

	/** Le panneau d'une date lui donne un seul point, celui de l'AMAP qu'il choisit, et rien d'autre. */
	public function testThePanelGivesTheDateOnePoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, , $ePointHall] = $this->scene();

		$eDistribution = $this->season($eStructure, 2)->first();

		$input = [
			'id' => $eDistribution['id'],
			'slotStart' => '',
			'slotEnd' => '',
			'deliveryDate' => $eDistribution['shopDate']['deliveryDate']
		];

		$ePointOther = $this->place($this->getStructure($this->structureFirst), 'zzTest Marché '.uniqid());

		$this->assertEquals([\FailAction::class, 'Distribution::point.check'], $this->executePage('amap/distribution:doUpdate', $input + ['point' => $ePointOther['id']]), 'le point d\'une autre structure passe');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/distribution:doUpdate', $input + ['point' => $ePointHall['id']]), 'le point choisi est refusé');

		$eDate = \shop\Date::model()
			->select(['points'])
			->whereId($eDistribution['shopDate'])
			->get();

		$this->assertEquals([$ePointHall['id']], $eDate['points'], 'la date ne porte pas le seul point choisi');

	}

	/** La page des points marque le point par défaut, et nomme celui qui le remplacerait s'il était supprimé. */
	public function testThePointsPageMarksTheDefaultPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $ePoint, $ePointHall] = $this->scene();

		$cPoint = $this->pointsPage($eStructure);

		$this->assertTrue($cPoint[$ePoint['id']]['isDefault'], 'la cour, créée la première, n\'est pas marquée par défaut');
		$this->assertFalse($cPoint[$ePointHall['id']]['isDefault'], 'la halle est marquée par défaut');
		$this->assertTrue($cPoint[$ePoint['id']]['ePointDefaultNext']->is($ePointHall), 'la suppression de la cour ne nomme pas la halle');

		$this->choose($eStructure, $ePointHall);

		$cPoint = $this->pointsPage($eStructure);

		$this->assertTrue($cPoint[$ePointHall['id']]['isDefault'], 'la halle choisie n\'est pas marquée par défaut');
		$this->assertFalse($cPoint[$ePoint['id']]['isDefault'], 'la cour reste marquée par défaut');

	}

	/** @return array{0: \structure\Structure, 1: \shop\Point, 2: \shop\Point} */
	private function scene(): array {

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);
		$this->shop($eStructure);

		$ePoint = $this->solePoint($eStructure);
		$ePointHall = $this->place($eStructure, 'zzTest Halle '.uniqid());

		return [$eStructure, $ePoint, $ePointHall];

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

		$this->inStructure($eStructure, fn() => \shop\PointLib::create($ePoint));

		return $ePoint;

	}

	private function choose(\structure\Structure $eStructure, \shop\Point $ePoint): array {
		return $this->executePage('amap/configuration:doUpdatePointDefault', ['amap' => $eStructure['id'], 'pointDefault' => $ePoint['id']]);
	}

	private function getPointDefault(\structure\Structure $eStructure): \shop\Point {
		return ConfigurationLib::getPointDefault(ConfigurationLib::readByStructure($eStructure), DistributionLib::getCollectionPoints($eStructure));
	}

	/** Les points de retrait que la page prépare, indexés par identifiant. */
	private function pointsPage(\structure\Structure $eStructure): \Collection {

		$action = $this->executePageAction('shop/point:manage', ['structure' => $eStructure['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$cPoint = new \Collection();

		foreach($data->ccPoint[\shop\Point::PLACE] as $ePoint) {
			$cPoint[$ePoint['id']] = $ePoint;
		}

		return $cPoint;

	}

}
?>
