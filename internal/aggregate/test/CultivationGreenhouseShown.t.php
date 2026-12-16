<?php
namespace aggregate;

/**
 * La part sous abri que la bibliothèque de cultures écrit, et celle qu'elle tait : jusqu'à
 * `CultivationSetting::GREENHOUSE_SHOWN_MAX`, sur un créneau de l'espèce, un créneau de la fiche
 * d'une variété et une ligne de la liste des variétés. Un écran qui n'a aucune part à écrire
 * le sait par `hasGreenhouse`, qui lui fait retirer sa colonne.
 *
 * Aucune base : les cultures sont construites à la main et aucune n'est écrite.
 *
 * Lancement : dev/test package=aggregate file=CultivationGreenhouseShown
 */
class CultivationGreenhouseShownTest extends \Test {

	private int $id = 0;

	private const FILTERS = ['altitude' => NULL, 'climate' => NULL, 'mode' => NULL, 'action' => \series\Cultivation::SOWING];

	private function invoke(string $method, mixed ...$arguments): mixed {
		return new \ReflectionMethod(CultivationCropPlanLib::class, $method)->invoke(NULL, ...$arguments);
	}

	private function getCultivation(int $structureId, string $mode): Cultivation {

		$this->id++;

		return new Cultivation([
			'id' => $this->id,
			'seriesCultivation' => $this->id,
			'structure' => new \structure\Structure(['id' => $structureId]),
			'startAction' => \series\Cultivation::SOWING,
			'mode' => $mode,
			'startWeek' => 14,
			'month' => 4,
			'use' => \series\Series::BED,
			'bedWidth' => 80,
			'alleyWidth' => 20,
			'rows' => 4,
			'plantSpacing' => 10.0,
			'density' => 40.0,
			'seedlingIndex' => NULL,
			'harvestPeriod' => \series\Cultivation::WEEK,
			'harvestFrom' => 24,
			'harvestTo' => 26,
			'harvestCount' => 3,
			'harvestWeeks' => [24, 25, 26],
			'yieldExpected' => NULL,
			'mainUnit' => Cultivation::KG,
			'altitude' => 100,
			'structureSeries' => 50,
			'season' => 2025,
		]);

	}

	/**
	 * Vingt cultures de vingt structures, le même mois, dont `$greenhouse` sous abri : chacune pèse 5 %.
	 */
	private function getCollection(int $greenhouse): \Collection {

		$cCultivation = new \Collection();

		for($structureId = 1; $structureId <= 20; $structureId++) {
			$eCultivation = $this->getCultivation($structureId, ($structureId <= $greenhouse) ? \series\Series::GREENHOUSE : \series\Series::OPEN_FIELD);
			$cCultivation[$eCultivation['id']] = $eCultivation;
		}

		return $cCultivation;

	}

	private function getVarieties(\Collection $cCultivation): \Collection {

		$cCultivationVariety = new \Collection();

		foreach($cCultivation as $eCultivation) {
			$cCultivationVariety[] = new CultivationVariety([
				'cultivation' => new Cultivation(['id' => $eCultivation['id']]),
				'structure' => $eCultivation['structure'],
				'variety' => new \reference\PlantVariety(['id' => 1]),
				'name' => 'Napoli',
			]);
		}

		return $cCultivationVariety;

	}

	public function testShareIsSilentUpToTheFloor(): void {

		$getShare = fn(int $greenhouse) => CultivationCropPlanLib::getGreenhouseShown([\series\Series::OPEN_FIELD => 100 - $greenhouse, \series\Series::GREENHOUSE => $greenhouse]);

		$this->assertEquals(NULL, $getShare(0));
		$this->assertEquals(NULL, $getShare(CultivationSetting::GREENHOUSE_SHOWN_MAX), 'la borne se tait');
		$this->assertEquals(CultivationSetting::GREENHOUSE_SHOWN_MAX + 1, $getShare(CultivationSetting::GREENHOUSE_SHOWN_MAX + 1));
		$this->assertEquals(100, $getShare(100));
		$this->assertEquals(NULL, CultivationCropPlanLib::getGreenhouseShown([]), 'sans culture, aucune part');

	}

	public function testSlotOfTheSpeciesWritesItsShareOverTheFloor(): void {

		$getCropPlan = function(int $greenhouse) {
			$cCultivation = $this->getCollection($greenhouse);
			return $this->invoke('getCropPlanOn', $cCultivation, $this->getVarieties($cCultivation), self::FILTERS + ['dominant' => ['action' => \series\Cultivation::SOWING]], 80);
		};

		// 4 sur 20 : 20 %.
		$cropPlan = $getCropPlan(4);

		if($this->assertDecorPresent($cropPlan['slots'] !== [], 'un créneau d\'avril de vingt structures') === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $cropPlan['slots'][0]['greenhouse']);
		$this->assertFalse($cropPlan['hasGreenhouse'], 'aucun créneau n\'écrit sa part');
		$this->assertEquals(NULL, $cropPlan['varietyList']['rows'][0]['greenhouse'], 'la variété se tait aussi');
		$this->assertFalse($cropPlan['varietyList']['hasGreenhouse']);

		// 5 sur 20 : 25 %.
		$cropPlan = $getCropPlan(5);

		$this->assertEquals(25, $cropPlan['slots'][0]['greenhouse']);
		$this->assertTrue($cropPlan['hasGreenhouse']);
		$this->assertEquals(25, $cropPlan['varietyList']['rows'][0]['greenhouse']);
		$this->assertTrue($cropPlan['varietyList']['hasGreenhouse']);

	}

	public function testSlotOfTheVarietyWritesItsShareOverTheFloor(): void {

		$getSheet = fn(int $greenhouse) => $this->invoke('getVarietySheetOn', $this->getCollection($greenhouse), ['bedWidth' => 80] + self::FILTERS, 80);

		$sheet = $getSheet(4);

		if($this->assertDecorPresent($sheet['shown'] and $sheet['slots'] !== [], 'une fiche de vingt structures en avril') === FALSE) {
			return;
		}

		$this->assertEquals(NULL, $sheet['slots'][0]['greenhouse']);

		$sheet = $getSheet(5);

		$this->assertEquals(25, $sheet['slots'][0]['greenhouse']);

	}

}
?>
