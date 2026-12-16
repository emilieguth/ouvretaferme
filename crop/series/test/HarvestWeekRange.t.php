<?php
namespace series;
/**
 * La récolte prévue que poste le formulaire d'une série, en liste de semaines (FormUi::weeks()) : elle garde ses
 * trous, ne touche pas une récolte que la frise montrait telle quelle, et ne couvre pas plus de deux ans
 * (SeriesLib::buildHarvestFromForm(), CultivationLib::acceptHarvestSpan()).
 *
 * Lancement : dev/test package=series file=HarvestWeekRange
 */
class HarvestWeekRangeTest extends SeriesFixtureTest {

	/** Une récolte par mois, d'avril à juin, dont la frise montre les semaines */
	private function createCultivationByMonth(): Cultivation {

		$eCultivation = $this->createCultivation();

		$months = [$this->getSeason().'-04', $this->getSeason().'-05', $this->getSeason().'-06'];

		Cultivation::model()->update($eCultivation, [
			'harvestPeriodExpected' => Cultivation::MONTH,
			'harvestMonthsExpected' => $months,
			'harvestWeeksExpected' => \util\DateLib::convertMonthsToWeeks($months),
		]);

		return $eCultivation;

	}

	// Ce que l'écran de modification poste de la production, avec la récolte donnée : rend la production préparée et le
	// FailWatch de la préparation
	private function prepareUpdate(Cultivation $eCultivation, array $weeks): array {

		$eSeries = SeriesLib::getById($eCultivation['series']['id']);
		$eSeries['structure'] = $this->eStructure;

		// Comme SeriesUpdateUnified::getInput()
		$input = [
			'name' => $eSeries['name'],
			'season' => (string)$eSeries['season'],
			'mode' => $eSeries['mode'],
			'use' => $eSeries['use'],
			'sequence' => '',
			'areaTarget' => (string)$eSeries['areaTarget'],
			'plant' => [(string)$eCultivation['plant']['id']],
			'cultivation' => [(string)$eCultivation['id']],
			'varietiesUnit' => [Cultivation::PERCENT],
			'varietiesTool' => [''],
			'varieties' => [['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']]],
			'distance' => [Cultivation::SPACING],
			'mainUnit' => [Cultivation::KG],
			'actions' => [[]],
		];

		if($weeks !== []) {
			$input['harvestWeeksExpected'] = [$weeks];
		}

		$fw = new \FailWatch();

		[, $cCultivationUpdate] = SeriesLib::prepareUpdate($eSeries, $input, harvestFromForm: TRUE);

		return [$cCultivationUpdate->first(), $fw];

	}

	// Ce que l'écran de création poste d'une production, avec la récolte donnée : rend la production préparée, vide si la
	// création est refusée, et le FailWatch de la préparation
	private function prepareCreate(array $weeks): array {

		$input = [
			'structure' => (string)$this->eStructure['id'],
			'season' => (string)$this->getSeason(),
			'name' => 'Récolte en semaines',
			'cycle' => Series::ANNUAL,
			'mode' => Series::OPEN_FIELD,
			'use' => Series::BLOCK,
			'areaTarget' => '30',
			'plant' => [(string)$this->getPlant()['id']],
			'varietiesUnit' => [Cultivation::PERCENT],
			'varietiesTool' => [''],
			'varieties' => [['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']]],
			'distance' => [Cultivation::SPACING],
			'mainUnit' => [Cultivation::KG],
			'actions' => [[]],
		];

		if($weeks !== []) {
			$input['harvestWeeksExpected'] = [$weeks];
		}

		$fw = new \FailWatch();

		$prepare = SeriesLib::prepareCreate($input, $this->eStructure, harvestFromInput: TRUE, harvestFromForm: TRUE);

		return [($prepare === []) ? new Cultivation() : $prepare[1]->first(), $fw];

	}

	private function getWeeks(string ...$weeks): array {
		return array_map(fn(string $week) => $this->getSeason().'-W'.$week, $weeks);
	}

	public function testUnchangedMonthHarvestIsKept(): void {

		$eCultivation = $this->createCultivationByMonth();
		$eCultivationRead = Cultivation::model()->select(['harvestWeeksExpected', 'harvestMonthsExpected'])->whereId($eCultivation['id'])->get();

		[$eCultivationUpdate, $fw] = $this->prepareUpdate($eCultivation, array_reverse($eCultivationRead->getHarvestWeeksShown()));

		$this->assertTrue($fw->ok(), (string)$fw->getLast());
		$this->assertTrue(array_intersect(['harvestPeriodExpected', 'harvestWeeksExpected', 'harvestMonthsExpected'], $eCultivationUpdate['propertiesUpdate']) === [], 'la récolte montrée telle quelle est réécrite');

	}

	public function testHarvestWithGapsSwitchesToWeeks(): void {

		$eCultivation = $this->createCultivationByMonth();
		$weeks = $this->getWeeks('21', '20', '27', '28');

		[$eCultivationUpdate, $fw] = $this->prepareUpdate($eCultivation, $weeks);

		$this->assertTrue($fw->ok(), (string)$fw->getLast());
		$this->assertEquals(Cultivation::WEEK, $eCultivationUpdate['harvestPeriodExpected']);
		$this->assertEquals($this->getWeeks('20', '21', '27', '28'), $eCultivationUpdate['harvestWeeksExpected'], 'les trous de la récolte ne sont pas gardés');
		$this->assertTrue(in_array('harvestWeeksExpected', $eCultivationUpdate['propertiesUpdate']));

	}

	public function testEmptiedHarvestIsCleared(): void {

		$eCultivation = $this->createCultivationByMonth();

		[$eCultivationUpdate, $fw] = $this->prepareUpdate($eCultivation, []);

		$this->assertTrue($fw->ok(), (string)$fw->getLast());
		$this->assertEquals(NULL, $eCultivationUpdate['harvestWeeksExpected']);
		$this->assertTrue(in_array('harvestWeeksExpected', $eCultivationUpdate['propertiesUpdate']));

	}

	public function testHarvestOverTwoYearsIsRefused(): void {

		$eCultivation = $this->createCultivationByMonth();

		[, $fw] = $this->prepareUpdate($eCultivation, [$this->getSeason().'-W20', ($this->getSeason() + 2).'-W30']);

		$this->assertTrue($fw->has('Cultivation::harvestWeeksExpected.span'), 'une récolte sur plus de deux ans passe');

	}

	public function testUnchangedWeekHarvestWithGapsIsKept(): void {

		$eCultivation = $this->createCultivationByMonth();
		$weeks = $this->getWeeks('20', '21', '27', '28');

		Cultivation::model()->update($eCultivation, [
			'harvestPeriodExpected' => Cultivation::WEEK,
			'harvestMonthsExpected' => NULL,
			'harvestWeeksExpected' => $weeks,
		]);

		[$eCultivationUpdate, $fw] = $this->prepareUpdate($eCultivation, array_reverse($weeks));

		$this->assertTrue($fw->ok(), (string)$fw->getLast());
		$this->assertTrue(array_intersect(['harvestPeriodExpected', 'harvestWeeksExpected', 'harvestMonthsExpected'], $eCultivationUpdate['propertiesUpdate']) === [], 'une récolte à trous postée telle quelle est réécrite');

	}

	public function testHarvestAcrossYearsIsKept(): void {

		$eCultivation = $this->createCultivationByMonth();
		$next = $this->getSeason() + 1;
		$weeks = [$next.'-W02', $this->getSeason().'-W45', $next.'-W01', $this->getSeason().'-W46'];

		[$eCultivationUpdate, $fw] = $this->prepareUpdate($eCultivation, $weeks);

		$this->assertTrue($fw->ok(), (string)$fw->getLast());
		$this->assertEquals(Cultivation::WEEK, $eCultivationUpdate['harvestPeriodExpected']);
		$this->assertEquals([$this->getSeason().'-W45', $this->getSeason().'-W46', $next.'-W01', $next.'-W02'], $eCultivationUpdate['harvestWeeksExpected'], 'les semaines de l\'année suivante ne suivent pas celles de la saison');

	}

	public function testCreateKeepsGaps(): void {

		[$eCultivation, $fw] = $this->prepareCreate($this->getWeeks('28', '27', '20'));

		$this->assertTrue($fw->ok(), (string)$fw->getLast());
		$this->assertEquals(Cultivation::WEEK, $eCultivation['harvestPeriodExpected']);
		$this->assertEquals($this->getWeeks('20', '27', '28'), $eCultivation['harvestWeeksExpected']);

	}

	public function testCreateWithoutHarvest(): void {

		[$eCultivation, $fw] = $this->prepareCreate([]);

		$this->assertTrue($fw->ok(), (string)$fw->getLast());
		$this->assertEquals(NULL, $eCultivation['harvestWeeksExpected']);

	}

	public function testCreateOverTwoYearsIsRefused(): void {

		[, $fw] = $this->prepareCreate([$this->getSeason().'-W20', ($this->getSeason() + 2).'-W30']);

		$this->assertTrue($fw->has('Cultivation::harvestWeeksExpected.span'), 'une récolte sur plus de deux ans passe à la création');

	}

	public function testSpan(): void {

		// 2027 et 2028 comptent 52 semaines ISO chacune : de 2027-W10 à 2029-W10, il y en a 104
		$this->assertTrue(CultivationLib::acceptHarvestSpan('2027-W10', '2029-W10'), 'deux ans pile');
		$this->assertFalse(CultivationLib::acceptHarvestSpan('2027-W10', '2029-W11'), 'deux ans et une semaine');
		$this->assertFalse(CultivationLib::acceptHarvestSpan('2026-W11', '2026-W10'), 'à l\'envers');

	}

}
