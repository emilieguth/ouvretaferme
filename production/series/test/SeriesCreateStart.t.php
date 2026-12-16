<?php
namespace series;
/**
 * Le formulaire de création calcule la saison de la série depuis la récolte, à défaut depuis l'implantation de chaque
 * production (SeriesWrite.updateSeason()) : series:doCreate exige donc la semaine de semis direct ou de plantation de
 * chacune (`SeriesLib::prepareCreate()`, `$startRequired`). L'API, l'import et le bac à sable, qui n'ont pas de frise,
 * l'acceptent encore sans. Une production neuve arrive sans mode d'implantation et cache tout ce qui en dépend : le
 * refus d'une production sans mode se pose sous le mode, à la création comme à la modification de la série
 * (`SeriesLib::checkStart()`).
 *
 * Lancement : dev/test package=series file=SeriesCreateStart
 */
class SeriesCreateStartTest extends SeriesFixtureTest {

	/** La saisie d'une production comme la frise la poste, plantée en semaine 15 sauf ce que `$fields` remplace. */
	private function getProduction(\plant\Plant $ePlant, array $fields = []): array {

		return $fields + [
			'plant' => (string)$ePlant['id'],
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => '',
			'varieties' => ['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']],
			'distance' => Cultivation::SPACING,
			'density' => '',
			'rows' => '',
			'plantSpacing' => '',
			'rowSpacing' => '',
			'seedling' => Cultivation::YOUNG_PLANT_BOUGHT,
			'seedlingSeeds' => '',
			'yieldExpected' => '',
			'mainUnit' => Cultivation::KG,
			'actions' => [ACTION_PLANTATION => $this->getSeason().'-W15'],
			'actionsTools' => [],
			'harvestWeeksExpected' => [],
		];

	}

	private function getCreateInput(array $productions): array {

		$input = [
			'structure' => (string)$this->eStructure['id'],
			'season' => (string)$this->getSeason(),
			'name' => 'Série sans implantation',
			'cycle' => Series::ANNUAL,
			'mode' => Series::OPEN_FIELD,
			'use' => Series::BLOCK,
			'sequence' => '',
			'areaTarget' => '100',
			'lengthTarget' => '',
			'bedWidth' => '',
			'alleyWidth' => '',
		];

		foreach($productions as $index => $production) {
			foreach($production as $property => $value) {
				$input[$property][$index] = $value;
			}
		}

		return $input;

	}

	/** Les refus de l'implantation, par leur wrapper, comme series:doCreate les rend (`$startRequired`) ou comme l'API. */
	private function prepare(array $productions, bool $startRequired = TRUE): array {

		$fw = new \FailWatch();

		SeriesLib::prepareCreate($this->getCreateInput($productions), $this->eStructure, harvestFromInput: TRUE, harvestFromForm: TRUE, startRequired: $startRequired);

		$wrappers = array_column(array_filter($fw->get(), fn(array $fail) => $fail[1] === 'Cultivation::actions.start'), 3);

		return [$wrappers, array_column($fw->get(), 1)];

	}

	public function testCompleteProductionsPass(): void {

		[$wrappers, $fails] = $this->prepare([
			$this->getProduction($this->getPlant()),
			$this->getProduction($this->createPlant(), ['seedling' => Cultivation::SOWING, 'seedlingSeeds' => '1', 'actions' => [ACTION_SEMIS_DIRECT => $this->getSeason().'-W12']]),
			$this->getProduction($this->createPlant(), ['seedling' => Cultivation::YOUNG_PLANT, 'seedlingSeeds' => '1', 'actions' => [ACTION_SEMIS_PEPINIERE => $this->getSeason().'-W08', ACTION_PLANTATION => $this->getSeason().'-W14']]),
		]);

		$this->assertEquals([], $wrappers, 'semis direct, plant acheté et plant autoproduit ont leur implantation');
		$this->assertEquals([], $fails, 'rien d\'autre n\'est refusé');

	}

	public function testMissingStartIsRefusedByProductionIndex(): void {

		[$wrappers] = $this->prepare([
			$this->getProduction($this->getPlant()),
			$this->getProduction($this->createPlant(), ['seedling' => '', 'actions' => []]),
			// La semaine de plantation ne vaut pas pour un semis direct : actions ne garde que celle du mode choisi
			$this->getProduction($this->createPlant(), ['seedling' => Cultivation::SOWING, 'seedlingSeeds' => '1']),
			// Le semis en pépinière ne remplace pas la plantation
			$this->getProduction($this->createPlant(), ['seedling' => Cultivation::YOUNG_PLANT, 'seedlingSeeds' => '1', 'actions' => [ACTION_SEMIS_PEPINIERE => $this->getSeason().'-W08']]),
			$this->getProduction($this->createPlant(), ['actions' => [ACTION_PLANTATION => '']]),
		]);

		$this->assertEquals(['actions[2]['.ACTION_SEMIS_DIRECT.']', 'actions[3]['.ACTION_PLANTATION.']', 'actions[4]['.ACTION_PLANTATION.']'], $wrappers, 'chaque production sans sa semaine est refusée, au nom de sa tuile d\'implantation, et la première passe');

	}

	public function testMissingSeedlingIsRefusedUnderSeedling(): void {

		$fw = new \FailWatch();

		SeriesLib::prepareCreate($this->getCreateInput([
			$this->getProduction($this->getPlant()),
			$this->getProduction($this->createPlant(), ['seedling' => '', 'seedlingSeeds' => '', 'actions' => [ACTION_PLANTATION => $this->getSeason().'-W15']]),
		]), $this->eStructure, harvestFromInput: TRUE, harvestFromForm: TRUE, startRequired: TRUE);

		$this->assertEquals([['Cultivation::seedling.check', 'seedling[1]']], $this->getFails($fw), 'la production sans mode est refusée sous son mode, même avec une semaine de plantation postée');

	}

	/** Une série du décor et sa production enregistrée sans mode, comme une culture pérenne après sa première saison. */
	private function getUpdateInput(Cultivation $eCultivation, array $productions): array {

		$input = $this->getCreateInput([
			$this->getProduction($eCultivation['plant'], ['seedling' => '', 'seedlingSeeds' => '', 'actions' => []]),
			...$productions,
		]);

		$input['cultivation'] = [(string)$eCultivation['id']];

		return $input;

	}

	private function prepareUpdate(array $input): \FailWatch {

		$fw = new \FailWatch();

		$eSeries = SeriesLib::getById($this->getSeries()['id']);
		$eSeries['structure'] = $this->eStructure;

		SeriesLib::prepareUpdate($eSeries, $input, harvestFromForm: TRUE);

		return $fw;

	}

	private function getFails(\FailWatch $fw): array {
		return array_map(fn(array $fail) => [$fail[1], $fail[3]], $fw->get());
	}

	public function testUpdateRefusesAddedProductionWithoutSeedling(): void {

		$eCultivation = $this->createCultivation();

		$fw = $this->prepareUpdate($this->getUpdateInput($eCultivation, [
			$this->getProduction($this->createPlant(), ['seedling' => '', 'seedlingSeeds' => '', 'actions' => []]),
		]));

		$this->assertEquals([['Cultivation::seedling.check', 'seedling[1]']], $this->getFails($fw), 'la production ajoutée sans mode est refusée sous son mode, la production enregistrée sans mode passe');

	}

	public function testUpdateRefusesAddedProductionWithoutStart(): void {

		$eCultivation = $this->createCultivation();

		$fw = $this->prepareUpdate($this->getUpdateInput($eCultivation, [
			$this->getProduction($this->createPlant(), ['seedling' => Cultivation::SOWING, 'seedlingSeeds' => '1', 'actions' => []]),
		]));

		$this->assertEquals([['Cultivation::actions.start', 'actions[1]['.ACTION_SEMIS_DIRECT.']']], $this->getFails($fw), 'la production ajoutée sans sa semaine de semis direct est refusée sous sa tuile');

	}

	public function testUpdateAcceptsCompleteAddedProduction(): void {

		$eCultivation = $this->createCultivation();

		$fw = $this->prepareUpdate($this->getUpdateInput($eCultivation, [
			$this->getProduction($this->createPlant()),
		]));

		$this->assertEquals([], $this->getFails($fw), 'la production ajoutée avec son mode et sa semaine passe, la production enregistrée sans mode aussi');

	}

	public function testWithoutFormStartStaysOptional(): void {

		[$wrappers, $fails] = $this->prepare([
			$this->getProduction($this->getPlant(), ['seedling' => '', 'actions' => []]),
		], startRequired: FALSE);

		$this->assertEquals([], $wrappers, 'l\'API et l\'import créent encore une production sans implantation');
		$this->assertEquals([], $fails, 'rien d\'autre n\'est refusé');

	}

}
?>
