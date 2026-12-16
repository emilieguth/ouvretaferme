<?php
namespace map;

/**
 * Le délai de rotation d'une planche (`ZoneLib::test()`) est le nombre de saisons depuis le dernier passage de la
 * famille de la série sur cette planche : quand la famille y est passée plusieurs fois, c'est le passage le plus
 * récent qui compte, quel que soit l'ordre dans lequel la base rend les emplacements. La saison écrite après le bouton
 * « + Ajouter » (`ZoneLib::getFamilyLast()`) est la dernière des saisons du suivi des rotations où une famille de la
 * série est passée sur la planche, de sa pose à sa dernière saison pour une pérenne restée en place.
 *
 * Le décor est celui de `series\SeriesFixtureTest`, monté par les Lib dans la transaction de la méthode sur la
 * structure `FixtureLib::F1`. Les espèces sont des copies de la structure, faites sur les modèles du référentiel,
 * tomate et aubergine, de la même famille. La série éprouvée reste en mémoire : `test()` la compare aux séries
 * enregistrées sans jamais l'écrire.
 *
 * Lancement : dev/test package=map file=ZoneRotation
 */
class ZoneRotationTest extends \series\SeriesFixtureTest {

	/** Une culture ne cite que la copie d'une espèce, et le délai se compare par la famille que la copie tient de son modèle. */
	private function getPlantCopy(string $fqn): \plant\Plant {

		return $this->once('plantCopy-'.$fqn, function() use ($fqn) {

			$ePlantReference = $this->getPlantShared($fqn);

			$ePlant = new \plant\Plant([
				'name' => $ePlantReference['name'].' du décor '.uniqid(),
				'structure' => $this->eStructure,
				'reference' => $ePlantReference,
				'family' => $ePlantReference['family'],
				'cycle' => \plant\Plant::ANNUAL,
			]);

			\plant\PlantLib::create($ePlant);

			return $ePlant;

		});

	}

	/** Une culture de la série éprouvée, de la saison du décor, sans implantation : elle compte à sa saison. */
	private function getCultivationTested(\plant\Plant $ePlant, ?int $startWeek = NULL): \series\Cultivation {

		return new \series\Cultivation([
			'season' => $this->getSeason(),
			'startWeek' => $startWeek,
			'plant' => $ePlant,
		]);

	}

	/** La série en planches éprouvée, de la saison du décor, sur une culture d'aubergine. */
	private function getSeriesTested(): \series\Series {

		return new \series\Series([
			'id' => 0,
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'use' => \series\Series::BED,
			'cycle' => \series\Series::ANNUAL,
			'perennialFirst' => new \series\Series(),
			'bedWidth' => NULL,
			'bedStartCalculated' => NULL,
			'bedStopCalculated' => NULL,
			'cCultivation' => new \Collection([
				$this->getCultivationTested($this->getPlantCopy('aubergine'))
			])
		]);

	}

	/** Le délai que `test()` pose sur la planche, lue seule dans un jardin en plein champ. */
	private function getRotation(Bed $eBed): ?int {

		$this->testBed($eBed, $this->getSeriesTested());

		return $eBed['test']['rotation'];

	}

	/**
	 * La première et la dernière saison que `test()` pose sur la planche, NULL quand la famille n'y est pas passée.
	 * Le délai et la première saison de la structure se règlent dans le mémo de `conf()` le temps de la lecture :
	 * `test()` ne lit que lui, et la valeur d'avant y est remise même si la lecture lève.
	 *
	 * @return ?array{0: int, 1: int}
	 */
	private function getLast(Bed $eBed, int $years = 3, int $seasonFirst = 2000, \series\Series $eSeries = new \series\Series()): ?array {

		$eConfiguration = $this->eStructure->conf(Configuration::class);
		$saved = [$eConfiguration['rotationYears'], $eConfiguration['seasonFirst']];

		$eConfiguration['rotationYears'] = $years;
		$eConfiguration['seasonFirst'] = $seasonFirst;

		try {
			$this->testBed($eBed, $eSeries->empty() ? $this->getSeriesTested() : $eSeries);
		} finally {
			[$eConfiguration['rotationYears'], $eConfiguration['seasonFirst']] = $saved;
		}

		return $eBed['test']['rotationLast'];

	}

	private function testBed(Bed $eBed, \series\Series $eSeries): void {

		$cZone = new \Collection([
			new Zone([
				'cPlot' => new \Collection([
					new Plot([
						'mode' => Plot::OPEN_FIELD,
						'cBed' => new \Collection([$eBed])
					])
				])
			])
		]);

		ZoneLib::test($cZone, new \Search(), $eSeries);

	}

	/** Une série de la saison donnée, avec une culture de tomate, posée sur la planche. */
	private function createSeriesTomato(Bed $eBed, int $season): void {

		$this->createSeriesWith($eBed, $season, $this->getPlantCopy('tomate'));

	}

	/** Une série de la saison donnée, avec une culture de chacune des espèces, posée sur la planche. */
	private function createSeriesWith(Bed $eBed, int $season, \plant\Plant ...$plants): void {

		$eSeries = $this->createSeries('Série de '.$season, $season);

		foreach($plants as $ePlant) {
			$this->createCultivation($eSeries, $ePlant);
		}

		$this->createPlace($eSeries, $eBed, 10);

	}

	/** Une série de tomate de la saison donnée, implantée à `$startWeek` (`SeriesLib` : semaine + (année - saison) * 100), posée sur la planche. */
	private function createSeriesTomatoStarting(Bed $eBed, int $season, int $startWeek): void {

		$eSeries = $this->createSeries('Série de '.$season, $season);
		$this->createCultivation($eSeries, $this->getPlantCopy('tomate'));

		// La culture du décor ne porte pas de dates : son implantation se pose dans la transaction du cas
		\series\Cultivation::model()
			->whereSeries($eSeries)
			->update(['season' => $season, 'startWeek' => $startWeek]);

		$this->createPlace($eSeries, $eBed, 10);

	}

	/** La carotte partagée, d'une autre famille que la tomate : l'autre famille des cas de la dernière saison. */
	private function requireOtherFamily(): bool {

		return (
			$this->requirePlantShared('carotte') and
			$this->assertDecorPresent(
				$this->getPlantShared('carotte')['family']->notEmpty() and
				$this->getPlantShared('carotte')['family']['id'] !== $this->getPlantShared('tomate')['family']['id'],
				'la carotte partagée a une famille, autre que celle de la tomate'
			)
		);

	}

	private function requirePlants(): bool {

		return (
			$this->requirePlantShared('tomate') and
			$this->requirePlantShared('aubergine') and
			$this->assertDecorPresent(
				$this->getPlantShared('tomate')['family']->notEmpty() and
				$this->getPlantShared('tomate')['family']['id'] === $this->getPlantShared('aubergine')['family']['id'],
				'la tomate et l\'aubergine partagées sont de la même famille'
			)
		);

	}

	public function testMostRecentPassageCounts(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		// La base ne rend pas les emplacements dans un ordre garanti : les deux ordres de création se posent, chacun
		// sur sa planche, et l'un des deux donnerait le passage le plus ancien à qui retiendrait le dernier lu
		$eBedRecentFirst = $this->createBed();
		$this->createSeriesTomato($eBedRecentFirst, $this->getSeason() - 1);
		$this->createSeriesTomato($eBedRecentFirst, $this->getSeason() - 3);

		$eBedOldFirst = $this->createBed();
		$this->createSeriesTomato($eBedOldFirst, $this->getSeason() - 3);
		$this->createSeriesTomato($eBedOldFirst, $this->getSeason() - 1);

		$this->assertEquals(1, $this->getRotation($eBedRecentFirst), 'le délai est celui du passage le plus récent, créé en premier');
		$this->assertEquals(1, $this->getRotation($eBedOldFirst), 'le délai est celui du passage le plus récent, créé en dernier');

	}

	public function testSameSeason(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$eBed = $this->createBed();

		$this->createSeriesTomato($eBed, $this->getSeason());

		$this->assertEquals(0, $this->getRotation($eBed), 'la famille passée cette saison donne un délai nul');

	}

	public function testDelayCountsYearsOfImplantation(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$season = $this->getSeason();

		// Une tomate de la saison plantée à l'automne d'avant passe l'an dernier
		$eBedBefore = $this->createBed();
		$this->createSeriesTomatoStarting($eBedBefore, $season, -60);

		$this->assertEquals(1, $this->getRotation($eBedBefore), 'une série de la saison implantée l\'an dernier donne un délai d\'un an');
		$this->assertEquals([$season - 1, $season - 1], $this->getLast($eBedBefore), 'et l\'an dernier comme dernière année');

		// Une tomate de la saison suivante plantée cette année passe cette année
		$eBedNext = $this->createBed();
		$this->createSeriesTomatoStarting($eBedNext, $season + 1, -60);

		$this->assertEquals(0, $this->getRotation($eBedNext), 'une série de la saison suivante implantée cette année donne un délai nul');

		// Une tomate de la saison suivante plantée l'an prochain n'est pas encore passée
		$eBedLater = $this->createBed();
		$this->createSeriesTomatoStarting($eBedLater, $season + 1, 12);

		$this->assertEquals(NULL, $this->getRotation($eBedLater), 'une série implantée après l\'année éprouvée ne compte pas');

		// La série éprouvée plantée l'automne d'avant se compare depuis l'an dernier
		$eBedTwoYears = $this->createBed();
		$this->createSeriesTomato($eBedTwoYears, $season - 2);

		$eSeries = $this->getSeriesTested();
		$eSeries['cCultivation'] = new \Collection([
			$this->getCultivationTested($this->getPlantCopy('aubergine'), -60)
		]);

		$this->testBed($eBedTwoYears, $eSeries);
		$this->assertEquals(1, $eBedTwoYears['test']['rotation'], 'une série éprouvée implantée l\'an dernier compte depuis l\'an dernier');

	}

	public function testFamilyNeverSeen(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $this->getRotation($this->createBed()), 'une planche où la famille n\'est pas passée n\'a pas de délai');

	}

	public function testLastSameAndOtherFamily(): void {

		if($this->requirePlants() === FALSE or $this->requireOtherFamily() === FALSE) {
			return;
		}

		$season = $this->getSeason();

		$eBedSame = $this->createBed();
		$this->createSeriesTomato($eBedSame, $season - 1);

		$eBedOther = $this->createBed();
		$this->createSeriesWith($eBedOther, $season - 1, $this->getPlantCopy('carotte'));

		$this->assertEquals([$season - 1, $season - 1], $this->getLast($eBedSame), 'la même famille l\'an dernier donne l\'an dernier');
		$this->assertEquals(NULL, $this->getLast($eBedOther), 'une autre famille ne donne aucune saison');

	}

	public function testLastEmptySeason(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$season = $this->getSeason();

		$eBed = $this->createBed();
		$this->createSeriesTomato($eBed, $season - 2);
		$this->createSeriesTomato($eBed, $season);

		$this->assertEquals([$season, $season], $this->getLast($eBed), 'de deux passages, le plus récent compte, et la saison de la série en est un');
		$this->assertEquals(NULL, $this->getLast($this->createBed()), 'une planche jamais cultivée ne donne aucune saison');

	}

	public function testLastSeveralFamilies(): void {

		if($this->requirePlants() === FALSE or $this->requireOtherFamily() === FALSE) {
			return;
		}

		$season = $this->getSeason();

		// Deux familles la même saison, dans une seule série puis dans deux séries de la planche
		$eBedOneSeries = $this->createBed();
		$this->createSeriesWith($eBedOneSeries, $season - 1, $this->getPlantCopy('carotte'), $this->getPlantCopy('tomate'));

		$eBedTwoSeries = $this->createBed();
		$this->createSeriesWith($eBedTwoSeries, $season - 1, $this->getPlantCopy('carotte'));
		$this->createSeriesTomato($eBedTwoSeries, $season - 1);

		$this->assertEquals([$season - 1, $season - 1], $this->getLast($eBedOneSeries), 'la famille de la série parmi d\'autres, dans une même série, compte');
		$this->assertEquals([$season - 1, $season - 1], $this->getLast($eBedTwoSeries), 'la famille de la série parmi d\'autres, dans deux séries, compte');

		// Une série armée de deux familles : chacune compte
		$eSeriesTwoFamilies = $this->getSeriesTested();
		$eSeriesTwoFamilies['cCultivation'][] = $this->getCultivationTested($this->getPlantCopy('carotte'));

		$eBedCarrot = $this->createBed();
		$this->createSeriesWith($eBedCarrot, $season - 1, $this->getPlantCopy('carotte'));

		$this->assertEquals([$season - 1, $season - 1], $this->getLast($eBedCarrot, eSeries: $eSeriesTwoFamilies), 'une série de deux familles compte le passage de chacune');

	}

	public function testLastSeriesWithoutFamily(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$eBed = $this->createBed();
		$this->createSeriesTomato($eBed, $this->getSeason() - 1);

		$eSeries = $this->getSeriesTested();
		$eSeries['cCultivation'] = new \Collection([
			$this->getCultivationTested($this->createPlant())
		]);

		$this->assertEquals(NULL, $this->getLast($eBed, eSeries: $eSeries), 'une série sans famille ne donne aucune saison');

	}

	public function testLastDelay(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$season = $this->getSeason();

		$eBed = $this->createBed();
		$this->createSeriesTomato($eBed, $season - 1);
		$this->createSeriesTomato($eBed, $season - 4);

		$this->assertEquals([$season - 1, $season - 1], $this->getLast($eBed, years: 5), 'de deux passages dans le suivi, le plus récent compte');

		$eBedOld = $this->createBed();
		$this->createSeriesTomato($eBedOld, $season - 4);

		$this->assertEquals(NULL, $this->getLast($eBedOld, years: 2), 'un délai de deux ans, le plus court, ne voit pas le passage d\'il y a quatre ans');
		$this->assertEquals([$season - 4, $season - 4], $this->getLast($eBedOld, years: 5), 'un délai de cinq ans le voit');

	}

	/**
	 * Une saison d'une pérenne de tomate, posée sur la planche : la première saison de la culture quand `$eSeriesFirst` est
	 * vide, la suivante d'une culture existante sinon, comme `SeriesLib::updatePerennialContinued()` la crée.
	 */
	private function createPerennialTomato(\map\Bed $eBed, int $season, \series\Series $eSeriesFirst = new \series\Series()): \series\Series {

		$eSeries = $this->createSeries('Pérenne de '.$season, $season);

		// Le décor relie les saisons sans passer par la continuation, qui recopie interventions et emplacements :
		// le cas ne lit que le cycle et la première saison
		\series\Series::model()->update($eSeries, [
			'cycle' => \series\Series::PERENNIAL,
			'perennialFirst' => $eSeriesFirst->notEmpty() ? $eSeriesFirst : $eSeries,
		]);

		$this->createCultivation($eSeries, $this->getPlantCopy('tomate'));
		$this->createPlace($eSeries, $eBed, 10);

		return $eSeriesFirst->notEmpty() ? $eSeriesFirst : $eSeries;

	}

	/** La saison de la série éprouvée d'une pérenne de tomate, dont la première saison est donnée. */
	private function getSeriesPerennialTested(\series\Series $eSeriesFirst): \series\Series {

		$eSeries = $this->getSeriesTested();
		$eSeries['cycle'] = \series\Series::PERENNIAL;
		$eSeries['perennialFirst'] = $eSeriesFirst;
		$eSeries['cCultivation'] = new \Collection([
			$this->getCultivationTested($this->getPlantCopy('tomate'))
		]);

		return $eSeries;

	}

	public function testPerennialInPlace(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$season = $this->getSeason();

		$eBed = $this->createBed();
		$eSeriesFirst = $this->createPerennialTomato($eBed, $season - 2);
		$this->createPerennialTomato($eBed, $season - 1, $eSeriesFirst);

		$this->testBed($eBed, $this->getSeriesPerennialTested($eSeriesFirst));
		$this->assertEquals(NULL, $eBed['test']['rotation'], 'une pérenne restée en place depuis la saison précédente n\'a pas de délai contre elle-même');

		$eBedOlder = $this->createBed();
		$this->createSeriesTomato($eBedOlder, $season - 3);
		$this->createPerennialTomato($eBedOlder, $season - 1, $eSeriesFirst);

		$this->testBed($eBedOlder, $this->getSeriesPerennialTested($eSeriesFirst));
		$this->assertEquals(NULL, $eBedOlder['test']['rotation'], 'ni contre une autre série de sa famille passée avant elle, puisqu\'elle ne revient pas');

	}

	public function testPerennialBesideSameFamily(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$season = $this->getSeason();

		$eBedFirst = $this->createBed();
		$eSeriesFirst = $this->createPerennialTomato($eBedFirst, $season - 1);

		// La pérenne arrive sur une planche où une autre série de sa famille est passée
		$eBedOther = $this->createBed();
		$this->createSeriesTomato($eBedOther, $season - 2);

		$this->testBed($eBedOther, $this->getSeriesPerennialTested($eSeriesFirst));
		$this->assertEquals(2, $eBedOther['test']['rotation'], 'une pérenne qui arrive après une autre série de sa famille a son délai');

		// Restée en place, elle voit encore une autre série de sa famille posée la même saison
		$this->createSeriesTomato($eBedFirst, $season);

		$this->testBed($eBedFirst, $this->getSeriesPerennialTested($eSeriesFirst));
		$this->assertEquals(0, $eBedFirst['test']['rotation'], 'une autre série de la famille posée la même saison se signale à côté de la pérenne restée en place');

		// Une autre pérenne de la famille n'est pas la même culture
		$eBedAnother = $this->createBed();
		$this->createPerennialTomato($eBedAnother, $season - 1);

		$this->testBed($eBedAnother, $this->getSeriesPerennialTested($eSeriesFirst));
		$this->assertEquals(1, $eBedAnother['test']['rotation'], 'une autre pérenne de la famille l\'an dernier donne un délai d\'un an');

	}

	public function testLastPerennialInPlaceCountOnce(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$season = $this->getSeason();

		$eBed = $this->createBed();
		$eSeriesFirst = $this->createPerennialTomato($eBed, $season - 3);
		$this->createPerennialTomato($eBed, $season - 2, $eSeriesFirst);
		$this->createPerennialTomato($eBed, $season - 1, $eSeriesFirst);

		$this->assertEquals([$season - 3, $season - 1], $this->getLast($eBed, years: 4), 'une pérenne restée en place trois saisons va de sa pose à sa dernière saison');

		$this->createSeriesTomato($eBed, $season - 1);

		$this->assertEquals([$season - 3, $season - 1], $this->getLast($eBed, years: 4), 'une autre série de la famille arrivée à côté d\'elle la même saison ne coupe pas son intervalle');

	}

	public function testLastPerennialPlantedBeforeWindow(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$season = $this->getSeason();

		$eBed = $this->createBed();
		$eSeriesFirst = $this->createPerennialTomato($eBed, $season - 4);
		$this->createPerennialTomato($eBed, $season - 3, $eSeriesFirst);
		$this->createPerennialTomato($eBed, $season - 2, $eSeriesFirst);

		$this->assertEquals([$season - 4, $season - 2], $this->getLast($eBed, years: 4), 'une pérenne posée avant la plus ancienne saison du suivi dit sa vraie pose, lue hors de ces saisons');

		$eBedOnce = $this->createBed();
		$this->createPerennialTomato($eBedOnce, $season - 4);

		$this->assertEquals(NULL, $this->getLast($eBedOnce, years: 4), 'une pérenne arrachée avant la plus ancienne saison du suivi ne donne aucune saison');

		$eBedEdge = $this->createBed();
		$eSeriesEdge = $this->createPerennialTomato($eBedEdge, $season - 4);
		$this->createPerennialTomato($eBedEdge, $season - 3, $eSeriesEdge);

		$this->assertEquals([$season - 4, $season - 3], $this->getLast($eBedEdge, years: 4), 'une pérenne dont la dernière saison est la plus ancienne du suivi va encore de sa pose à cette saison');

	}

	public function testLastPerennialPlantedBeforeRead(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$season = $this->getSeason();

		$eBed = $this->createBed();
		$eSeriesFirst = $this->createPerennialTomato($eBed, $season - 7);

		for($i = 6; $i >= 1; $i--) {
			$this->createPerennialTomato($eBed, $season - $i, $eSeriesFirst);
		}

		$this->assertEquals([$season - 7, $season - 1], $this->getLast($eBed, years: 4), 'une pérenne posée avant les saisons lues pour la rotation dit sa vraie saison de pose');

	}

	public function testLastFirstSeason(): void {

		if($this->requirePlants() === FALSE) {
			return;
		}

		$season = $this->getSeason();

		$eBed = $this->createBed();
		$this->createSeriesTomato($eBed, $season - 1);

		$this->assertEquals(NULL, $this->getLast($eBed, years: 5, seasonFirst: $season), 'à la première saison de la structure, aucune saison avant elle ne compte');
		$this->assertEquals([$season - 1, $season - 1], $this->getLast($eBed, years: 5, seasonFirst: $season - 1), 'à la deuxième, la saison d\'avant compte, quel que soit le délai');

	}

}
?>
