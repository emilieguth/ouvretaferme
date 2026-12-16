<?php
namespace series;
/**
 * La création d'une série depuis un itinéraire technique, sur les semaines de la frise : la frise s'ouvre sur
 * les semaines de l'itinéraire (`CultivationLib::prepareFromSequence()`), et ses interventions suivent
 * l'implantation choisie (`SeriesLib::prepareFlows()`), et la liste des sources de l'assistant nomme l'itinéraire
 * (`CultivationUi::getFriseSource()`). Aucun test ne touche la base.
 *
 * Lancement : dev/test package=series file=SeriesCreateFromSequence
 */
class SeriesCreateFromSequenceTest extends \Test {

	private const SEASON = 2026;

	private function getCrop(int $id): \sequence\Crop {
		return new \sequence\Crop(['id' => $id]);
	}

	private function getFlow(\sequence\Crop $eCrop, string $fqn, int $week, int $year = 0, ?int $weekStop = NULL): \sequence\Flow {

		$repeated = ($weekStop !== NULL);

		return new \sequence\Flow([
			'crop' => $eCrop,
			'plant' => new \plant\Plant(['id' => $eCrop->empty() ? 0 : $eCrop['id']]),
			'action' => new \work\Action(['fqn' => $fqn]),
			'tools' => [],
			'weekOnly' => $repeated ? NULL : $week,
			'yearOnly' => $repeated ? NULL : $year,
			'weekStart' => $repeated ? $week : NULL,
			'yearStart' => $repeated ? $year : NULL,
			'weekStop' => $weekStop,
			'yearStop' => $repeated ? $year : NULL,
		]);

	}

	private function getCultivation(\sequence\Crop $eCrop, string $seedling, array $actions): Cultivation {

		return new Cultivation([
			'crop' => $eCrop,
			'plant' => new \plant\Plant(['id' => $eCrop->empty() ? 99 : $eCrop['id']]),
			'seedling' => $seedling,
			'actions' => $actions,
		]);

	}

	private function getSeries(string $cycle = Series::ANNUAL): Series {
		return new Series(['cycle' => $cycle, 'season' => self::SEASON]);
	}

	// Un itinéraire de tomate : semis en pépinière en 10, plantation en 15, désherbage en 20, récolte de 25 à 30
	private function getTomato(\sequence\Crop $eCrop): \Collection {

		return new \Collection([
			$this->getFlow($eCrop, ACTION_SEMIS_PEPINIERE, 10),
			$this->getFlow($eCrop, ACTION_PLANTATION, 15),
			$this->getFlow($eCrop, 'desherbage', 20),
			$this->getFlow($eCrop, ACTION_RECOLTE, 25, weekStop: 30),
		]);

	}

	private function getWeeks(\Collection $cFlow): array {

		return array_values($cFlow->makeArray(fn(\sequence\Flow $eFlow) => $eFlow['action']['fqn'].' '.(
			($eFlow['weekOnly'] !== NULL) ?
				$eFlow['yearOnly'].'-W'.$eFlow['weekOnly'] :
				$eFlow['yearStart'].'-W'.$eFlow['weekStart'].' '.$eFlow['yearStop'].'-W'.$eFlow['weekStop']
		)));

	}

	public function testTheFriseOpensOnTheSequenceWeeks(): void {

		$eCrop = $this->getCrop(1);
		$cCultivation = new \Collection([$this->getCultivation($eCrop, Cultivation::YOUNG_PLANT, [])]);

		CultivationLib::prepareFromSequence($cCultivation, $this->getTomato($eCrop), self::SEASON);

		$eCultivation = $cCultivation->first();

		$this->assertEquals([ACTION_SEMIS_PEPINIERE => '2026-W10', ACTION_PLANTATION => '2026-W15'], $eCultivation['actions'], 'la pépinière et la plantation de l\'itinéraire');
		$this->assertEquals(['2026-W25', '2026-W26', '2026-W27', '2026-W28', '2026-W29', '2026-W30'], $eCultivation['harvestWeeksExpected'], 'la récolte de l\'itinéraire');

	}

	public function testTheFlowsFollowTheMovedImplantation(): void {

		$eCrop = $this->getCrop(1);
		$cFlow = $this->getTomato($eCrop);
		$cCultivation = new \Collection([$this->getCultivation($eCrop, Cultivation::YOUNG_PLANT, [ACTION_SEMIS_PEPINIERE => '2026-W12', ACTION_PLANTATION => '2026-W18'])]);

		$fw = new \FailWatch();
		SeriesLib::prepareFlows($this->getSeries(), $cCultivation, $cFlow);

		$this->assertTrue($fw->ok(), 'aucun refus : '.$fw);
		$this->assertEquals([
			ACTION_SEMIS_PEPINIERE.' 2026-W12',
			ACTION_PLANTATION.' 2026-W18',
			'desherbage 2026-W23',
			ACTION_RECOLTE.' 2026-W28 2026-W33',
		], $this->getWeeks($cFlow), 'les implantations sur leur tuile, le reste trois semaines plus tard');
		$this->assertEquals([], $cCultivation->first()['actions'], 'la culture ne recrée pas les implantations de l\'itinéraire');

	}

	public function testAChangedSeedlingDropsTheImplantationsItDoesNotHave(): void {

		$eCrop = $this->getCrop(1);
		$cFlow = $this->getTomato($eCrop);
		$cCultivation = new \Collection([$this->getCultivation($eCrop, Cultivation::SOWING, [ACTION_SEMIS_DIRECT => '2026-W16'])]);

		SeriesLib::prepareFlows($this->getSeries(), $cCultivation, $cFlow);

		$this->assertEquals([
			'desherbage 2026-W21',
			ACTION_RECOLTE.' 2026-W26 2026-W31',
		], $this->getWeeks($cFlow), 'le semis direct remplace la plantation de l\'itinéraire, à une semaine d\'écart');
		$this->assertEquals([ACTION_SEMIS_DIRECT => '2026-W16'], $cCultivation->first()['actions'], 'le semis direct se crée depuis la tuile');

	}

	public function testAnEmptyTileKeepsItsImplantationAtTheProductionShift(): void {

		$eCrop = $this->getCrop(1);
		$cFlow = $this->getTomato($eCrop);
		$cCultivation = new \Collection([$this->getCultivation($eCrop, Cultivation::YOUNG_PLANT, [ACTION_PLANTATION => '2026-W17'])]);

		SeriesLib::prepareFlows($this->getSeries(), $cCultivation, $cFlow);

		$this->assertEquals([
			ACTION_SEMIS_PEPINIERE.' 2026-W12',
			ACTION_PLANTATION.' 2026-W17',
			'desherbage 2026-W22',
			ACTION_RECOLTE.' 2026-W27 2026-W32',
		], $this->getWeeks($cFlow), 'la pépinière sans tuile suit la plantation, deux semaines plus tard');

	}

	public function testNoSeedlingKeepsTheSequenceImplantation(): void {

		$eCrop = $this->getCrop(1);
		$cFlow = $this->getTomato($eCrop);
		$eCultivation = $this->getCultivation($eCrop, Cultivation::YOUNG_PLANT, []);
		$eCultivation['seedling'] = NULL;

		SeriesLib::prepareFlows($this->getSeries(), new \Collection([$eCultivation]), $cFlow);

		$this->assertEquals([
			ACTION_SEMIS_PEPINIERE.' 2026-W10',
			ACTION_PLANTATION.' 2026-W15',
			'desherbage 2026-W20',
			ACTION_RECOLTE.' 2026-W25 2026-W30',
		], $this->getWeeks($cFlow), 'sans implantation choisie, l\'itinéraire part tel quel');

	}

	public function testASecondSowingFollowsTheFirstSowing(): void {

		$eCrop = $this->getCrop(1);
		$cFlow = new \Collection([
			$this->getFlow($eCrop, ACTION_SEMIS_PEPINIERE, 7),
			$this->getFlow($eCrop, ACTION_SEMIS_PEPINIERE, 9),
			$this->getFlow($eCrop, ACTION_PLANTATION, 18),
		]);
		$cCultivation = new \Collection([$this->getCultivation($eCrop, Cultivation::YOUNG_PLANT, [ACTION_SEMIS_PEPINIERE => '2026-W12', ACTION_PLANTATION => '2026-W20'])]);

		SeriesLib::prepareFlows($this->getSeries(), $cCultivation, $cFlow);

		$this->assertEquals([
			ACTION_SEMIS_PEPINIERE.' 2026-W12',
			ACTION_SEMIS_PEPINIERE.' 2026-W14',
			ACTION_PLANTATION.' 2026-W20',
		], $this->getWeeks($cFlow), 'le second semis garde son écart au premier, pas à la plantation');

	}

	public function testASecondPlantationFollowsTheFirst(): void {

		$eCrop = $this->getCrop(1);
		$cFlow = new \Collection([
			$this->getFlow($eCrop, ACTION_PLANTATION, 15),
			$this->getFlow($eCrop, ACTION_PLANTATION, 17),
		]);
		$cCultivation = new \Collection([$this->getCultivation($eCrop, Cultivation::YOUNG_PLANT_BOUGHT, [ACTION_PLANTATION => '2026-W20'])]);

		SeriesLib::prepareFlows($this->getSeries(), $cCultivation, $cFlow);

		$this->assertEquals([ACTION_PLANTATION.' 2026-W20', ACTION_PLANTATION.' 2026-W22'], $this->getWeeks($cFlow), 'la seconde plantation garde son écart');

	}

	public function testCommonFlowsFollowTheFirstProductionAndRemovedProductionsLeave(): void {

		$eCropFirst = $this->getCrop(1);
		$eCropRemoved = $this->getCrop(2);

		$cFlow = new \Collection([
			$this->getFlow(new \sequence\Crop(), 'paillage', 14),
			$this->getFlow($eCropFirst, ACTION_PLANTATION, 15),
			$this->getFlow($eCropRemoved, ACTION_PLANTATION, 16),
			$this->getFlow($eCropRemoved, 'desherbage', 20),
		]);

		$cCultivation = new \Collection([
			$this->getCultivation($eCropFirst, Cultivation::YOUNG_PLANT_BOUGHT, [ACTION_PLANTATION => '2026-W13']),
		]);

		SeriesLib::prepareFlows($this->getSeries(), $cCultivation, $cFlow);

		$this->assertEquals(['paillage 2026-W12', ACTION_PLANTATION.' 2026-W13'], $this->getWeeks($cFlow), 'l\'intervention commune suit la première production, la production retirée ne laisse rien');

	}

	public function testTheFlowsCrossTheYear(): void {

		$eCrop = $this->getCrop(1);
		$cFlow = new \Collection([
			$this->getFlow($eCrop, ACTION_PLANTATION, 40),
			$this->getFlow($eCrop, ACTION_RECOLTE, 48, weekStop: 52),
		]);
		$cCultivation = new \Collection([$this->getCultivation($eCrop, Cultivation::YOUNG_PLANT_BOUGHT, [ACTION_PLANTATION => '2026-W45'])]);

		SeriesLib::prepareFlows($this->getSeries(), $cCultivation, $cFlow);

		$this->assertEquals([ACTION_PLANTATION.' 2026-W45', ACTION_RECOLTE.' 2027-W1 2027-W5'], $this->getWeeks($cFlow), 'la récolte passe sur l\'année suivante');

	}

	// La source choisie de l'assistant commande les durées que seriesWrite.js applique : c'est sa valeur qu'on lit, pas le libellé
	private function getSourceValues(bool $fromSequence): array {

		$durations = ['history' => [['week' => 15]], 'places' => [], 'place' => ['climate' => NULL, 'altitude' => NULL]];
		$html = new CultivationUi()->getFriseSource($durations, $fromSequence);

		$document = new \DOMDocument();
		$document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);
		$xpath = new \DOMXPath($document);

		$values = fn(string $query) => array_map(fn(\DOMElement $node) => $node->getAttribute('data-series-write-source-value'), iterator_to_array($xpath->query($query)));

		return [$values('//a[@data-series-write-source-value]'), $values('//a[@data-series-write-source-value][contains(concat(" ", @class, " "), " selected ")]')];

	}

	public function testTheSourceNamesTheSequenceItOpensOn(): void {

		[$values, $selected] = $this->getSourceValues(TRUE);

		$this->assertEquals('sequence', $values[0] ?? NULL, 'l\'itinéraire vient en tête des sources proposées : '.implode(', ', $values));
		$this->assertEquals(['sequence'], $selected, 'il est choisi à l\'ouverture');

	}

	public function testTheSourceHasNoSequenceElsewhere(): void {

		[$values, $selected] = $this->getSourceValues(FALSE);

		$this->assertFalse(in_array('sequence', $values, TRUE), 'hors d\'un itinéraire, l\'assistant ne le propose pas : '.implode(', ', $values));
		$this->assertEquals(['history'], $selected, 'la première source est choisie');

	}

	public function testTooSoonIsRefused(): void {

		$eCrop = $this->getCrop(1);
		$cFlow = $this->getTomato($eCrop);
		$cCultivation = new \Collection([$this->getCultivation($eCrop, Cultivation::YOUNG_PLANT, [ACTION_SEMIS_PEPINIERE => '2025-W20', ACTION_PLANTATION => '2025-W25'])]);

		$fw = new \FailWatch();
		SeriesLib::prepareFlows($this->getSeries(), $cCultivation, $cFlow);

		$this->assertTrue($fw->has('Flow::weekTooSoonAnnualNeutral'), 'avant la semaine 26 de l\'année précédente : '.$fw);

	}

}
?>
