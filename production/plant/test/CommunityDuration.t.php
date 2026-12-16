<?php
namespace plant;

/**
 * Les durées estimées d'une espèce dans le lieu d'une structure : son climat et le palier de son
 * altitude, lus sur son système de production.
 *
 * Le système de la structure du décor est réécrit dans la transaction de la méthode, que le
 * `tearDown()` emporte : ce que le test éprouve est la lecture du lieu, pas le lieu du décor.
 *
 * Lancement : dev/test package=plant file=CommunityDuration
 */
class CommunityDurationTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return \structure\System::model();
	}

	public function setUp(): void {

		parent::setUp();

		// L'espèce de la structure se lit dans la base de celle-ci
		\structure\StructureLib::connectDatabase($this->getStructure(), migrate: FALSE);

		// La bibliothèque ne s'ouvre qu'en maraîchage, que F1 ne déclare pas en dev
		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, [\structure\FixtureLib::F1 => new \Collection([new \structure\Production(['fqn' => 'maraichage'])])]);

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\SystemLib::deleteCache($this->getStructure());

		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, []);

		self::forgetPlace();

	}

	private static function forgetPlace(): void {
		new \ReflectionProperty(CommunityLib::class, 'placeByStructure')->setValue(NULL, []);
	}

	private function getStructure(): \structure\Structure {
		return \structure\StructureLib::getById(\structure\FixtureLib::F1);
	}

	/**
	 * Le système de la structure, réécrit par le Lib comme le formulaire de la structure le fait.
	 */
	private function setSystem(?int $altitude, ?string $climate): bool {

		$eSystem = \structure\SystemLib::getByStructure($this->getStructure());

		if($eSystem->empty()) {
			return FALSE;
		}

		$eSystem['altitude'] = $altitude;
		$eSystem['climate'] = $climate;

		// Sans build(), qui vérifierait la borne basse de l'altitude et l'énumération du climat : les valeurs
		// posées y sont, et c'est leur lecture que le test juge, pas leur saisie.
		\structure\SystemLib::update($eSystem, ['altitude', 'climate']);

		// Le lieu est mis en mémoire par structure pour la requête, où le système ne change pas
		self::forgetPlace();

		return TRUE;

	}

	public function testPlaceFromSystem(): void {

		if($this->assertDecorPresent($this->setSystem(650, \structure\System::MOUNTAIN), 'un système de production pour la structure F1') === FALSE) {
			return;
		}

		$this->assertEquals(
			['climate' => \aggregate\Calendar::MOUNTAIN, 'altitude' => '400-700', 'mode' => \series\Series::GREENHOUSE],
			CommunityLib::getPlace($this->getStructure(), \series\Series::GREENHOUSE),
			'climat déclaré, palier de 650 m, mode de la série'
		);

		$this->setSystem(NULL, \structure\System::OCEANIC);

		$this->assertEquals(
			['climate' => \aggregate\Calendar::OCEANIC, 'altitude' => NULL, 'mode' => NULL],
			CommunityLib::getPlace($this->getStructure(), NULL),
			'sans altitude, aucun palier'
		);

	}

	/**
	 * Les durées de la structure sont celles de la bibliothèque dans son lieu.
	 */
	public function testDurationsInPlace(): void {

		if($this->assertDecorPresent($this->setSystem(650, \structure\System::MOUNTAIN), 'un système de production pour la structure F1') === FALSE) {
			return;
		}

		$ePlant = CommunityLib::getPlantByFqn('laitue');

		if($this->assertDecorPresent($ePlant->notEmpty(), 'la laitue au référentiel') === FALSE) {
			return;
		}

		$this->assertEquals(
			\aggregate\CultivationCropPlanLib::getDurations($ePlant, \series\Cultivation::PLANTING, ['climate' => \aggregate\Calendar::MOUNTAIN, 'altitude' => '400-700', 'mode' => NULL]),
			CommunityLib::getDurations($this->getStructure(), CommunityLib::getPlantByStructure($this->getStructure(), $ePlant), \series\Cultivation::PLANTING, NULL)
		);

	}

	/**
	 * Le menu Source de la frise : le lieu de la structure se replie comme à la création, chaque autre lieu
	 * ne garde que ce que son échantillon réunit seul.
	 */
	public function testDurationsBySources(): void {

		if($this->assertDecorPresent($this->setSystem(650, \structure\System::MOUNTAIN), 'un système de production pour la structure F1') === FALSE) {
			return;
		}

		$ePlantReference = CommunityLib::getPlantByFqn('laitue');

		if($this->assertDecorPresent($ePlantReference->notEmpty(), 'la laitue au référentiel') === FALSE) {
			return;
		}

		$ePlant = CommunityLib::getPlantByStructure($this->getStructure(), $ePlantReference);

		if($this->assertDecorPresent($ePlant->notEmpty(), 'la laitue de la structure F1') === FALSE) {
			return;
		}

		$durations = CommunityLib::getDurationsBySources($this->getStructure(), $ePlant, new \series\Series(['mode' => \series\Series::MIX]), \series\Cultivation::YOUNG_PLANT);

		$compact = fn(array $weeks) => array_map(fn(array $week) => [$week['seedling'], $week['growth'], $week['harvest'], $week['structures']['seedling'], $week['structures']['harvest']], $weeks);
		$expected = fn(?string $climate, ?string $altitude, bool $strict) => $compact(array_map(
			fn(array $week) => $strict ? \aggregate\CultivationDurationLib::withoutFallback($week) : $week,
			\aggregate\CultivationCropPlanLib::getDurations($ePlantReference, \series\Cultivation::PLANTING, ['climate' => $climate, 'altitude' => $altitude, 'mode' => NULL], \series\Cultivation::YOUNG_PLANT)
		));

		$this->assertEquals(['climate' => \aggregate\Calendar::MOUNTAIN, 'altitude' => '400-700'], $durations['place']);
		$this->assertEquals($expected(\aggregate\Calendar::MOUNTAIN, '400-700', FALSE), $durations['places']['place'], 'le lieu de la structure, replis compris, une série mixte lisant les deux modes');
		$this->assertEquals($expected(NULL, '700-1000', TRUE), $durations['places']['altitude:700-1000'], 'un palier sans repli');
		$this->assertEquals($expected(\aggregate\Calendar::OCEANIC, NULL, TRUE), $durations['places']['climate:'.\aggregate\Calendar::OCEANIC], 'un climat sans repli');
		$this->assertEquals($expected(NULL, NULL, TRUE), $durations['places']['all'], 'toutes les fermes');
		$this->assertEquals(array_keys($durations['places']), array_keys($durations['seasons']), 'une bande de saisons par lieu du menu');
		$this->assertEquals([12], array_values(array_unique(array_map(count(...), $durations['seasons']))), 'douze mois par lieu');

	}

	/**
	 * Hors maraîchage, la bibliothèque reste fermée : le menu ne garde que les séries de la structure.
	 */
	public function testDurationsBySourcesClosed(): void {

		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, [\structure\FixtureLib::F1 => new \Collection([new \structure\Production(['fqn' => 'elevage'])])]);

		$ePlantReference = CommunityLib::getPlantByFqn('laitue');
		$ePlant = $ePlantReference->empty() ? new Plant() : CommunityLib::getPlantByStructure($this->getStructure(), $ePlantReference);

		if($this->assertDecorPresent($ePlant->notEmpty(), 'la laitue de la structure F1') === FALSE) {
			return;
		}

		$durations = CommunityLib::getDurationsBySources($this->getStructure(), $ePlant, new \series\Series(['mode' => \series\Series::OPEN_FIELD]), \series\Cultivation::YOUNG_PLANT);

		$this->assertEquals([], $durations['places']);
		$this->assertEquals([], $durations['seasons'], 'ni saisons');
		$this->assertEquals([], $durations['place']);
		$this->assertTrue(is_array($durations['history']));

	}

	/**
	 * Une semaine repliée perd ses durées et ses fermes, étape par étape.
	 */
	public function testWithoutFallback(): void {

		$week = [
			'seedling' => 4, 'growth' => 8, 'harvest' => 3,
			'structures' => ['seedling' => 12, 'harvest' => 15],
			'fallback' => ['seedling' => NULL, 'harvest' => \aggregate\CultivationDurationLib::FALLBACK_CLIMATE],
			'harvestSource' => \aggregate\CultivationDurationLib::HARVEST_DONE,
		];

		$this->assertEquals([
			'seedling' => 4, 'growth' => NULL, 'harvest' => NULL,
			'structures' => ['seedling' => 12, 'harvest' => 0],
			'fallback' => ['seedling' => NULL, 'harvest' => NULL],
			'harvestSource' => NULL,
		], \aggregate\CultivationDurationLib::withoutFallback($week));

	}

}
?>
