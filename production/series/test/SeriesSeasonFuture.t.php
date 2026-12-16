<?php
namespace series;

/**
 * Le formulaire de création suit la frise jusqu'à une saison que la structure n'a pas encore, et l'enregistrement de la
 * série l'ouvre, avec celles d'entre les deux (`Series::properties()`, `SeriesLib::createWithCultivations()`). Seul ce
 * formulaire le peut (origine `page`), pour qui peut créer la série, jusqu'à dix ans après l'année en cours. L'API,
 * l'import et le bac à sable restent aux saisons créées.
 *
 * Lancement : dev/test package=series file=SeriesSeasonFuture
 */
class SeriesSeasonFutureTest extends SeriesFixtureTest {

	/** Le rollback du cas ne défait pas la mémoïsation de `conf()` : les cas suivants liraient la saison ouverte. */
	public function tearDown(): void {

		parent::tearDown();

		\map\ConfigurationLib::forget($this->eStructure);

	}

	/** La dernière saison de la structure, posée dans la transaction du cas : chaque cas compte son écart depuis elle. */
	private function setSeasonLast(int $season): \map\Configuration {

		// Sans build() : le cas ne veut que la borne, que le menu des saisons déplace d'une saison par geste
		\map\ConfigurationLib::updateProperties($this->eStructure, ['seasonLast' => $season]);

		return $this->eStructure->conf(\map\Configuration::class);

	}

	private function getSeasonLast(): int {

		\map\ConfigurationLib::forget($this->eStructure);

		return $this->eStructure->conf(\map\Configuration::class)['seasonLast'];

	}

	/** Une série d'une production, plantée en semaine 46 de l'année d'avant sa saison, comme la frise la poste. */
	private function getInput(int $season): array {

		$ePlant = $this->getPlant();

		return [
			'structure' => (string)$this->eStructure['id'],
			'season' => (string)$season,
			'name' => 'Série d\'une saison future',
			'cycle' => Series::ANNUAL,
			'mode' => Series::OPEN_FIELD,
			'use' => Series::BLOCK,
			'sequence' => '',
			'areaTarget' => '100',
			'lengthTarget' => '',
			'bedWidth' => '',
			'alleyWidth' => '',
			'plant' => [(string)$ePlant['id']],
			'varietiesUnit' => [Cultivation::PERCENT],
			'varietiesTool' => [''],
			'varieties' => [['variety' => [''], 'varietyCreate' => [''], 'varietyPartPercent' => ['100']]],
			'distance' => [Cultivation::SPACING],
			'density' => [''],
			'rows' => [''],
			'plantSpacing' => [''],
			'rowSpacing' => [''],
			'seedling' => [Cultivation::YOUNG_PLANT_BOUGHT],
			'seedlingSeeds' => [''],
			'yieldExpected' => [''],
			'mainUnit' => [Cultivation::KG],
			'actions' => [[ACTION_PLANTATION => ($season - 1).'-W46']],
			'actionsTools' => [[]],
			'harvestWeeksExpected' => [[]],
		];

	}

	/** La série préparée comme series:doCreate (`origin: 'page'`) ou comme l'API (sans origine), et ses refus. */
	private function prepare(int $season, ?string $origin = 'page'): array {

		$fw = new \FailWatch();

		$prepare = SeriesLib::prepareCreate($this->getInput($season), $this->eStructure, harvestFromInput: TRUE, harvestFromForm: TRUE, startRequired: TRUE, origin: $origin);

		return [$prepare, array_column($fw->get(), 1)];

	}

	private function create(int $season): array {

		[$prepare, $fails] = $this->prepare($season);

		if($fails === []) {
			SeriesLib::createWithCultivations($prepare[0], $prepare[1], new \Collection(), 0, harvestsFromFlows: FALSE);
		}

		return [$prepare[0] ?? new Series(), $fails];

	}

	public function testOneSeasonAhead(): void {

		$this->setClock('2026-12-06 10:00:00');
		$this->setSeasonLast(2027);

		[$eSeries, $fails] = $this->create(2028);

		$this->assertEquals([], $fails, 'une saison après la dernière, la série passe');
		$this->assertTrue($eSeries->exists(), 'la série est créée');
		$this->assertEquals(2028, $this->getSeasonLast(), 'la saison 2028 s\'ouvre avec la série');

	}

	public function testTwoSeasonsAheadOpenTheOneBetween(): void {

		$this->setClock('2026-12-06 10:00:00');
		$this->setSeasonLast(2027);

		[$eSeries, $fails] = $this->create(2029);

		$this->assertEquals([], $fails, 'deux saisons après la dernière, la série passe');
		$this->assertEquals(2029, $this->getSeasonLast(), 'les saisons 2028 et 2029 s\'ouvrent : les saisons se suivent sans trou');
		$this->assertEquals([2029, 2028, 2027], array_slice($this->eStructure->conf(\map\Configuration::class)->getSeasons(), 0, 3), 'le sélecteur les propose ensuite');

	}

	public function testCreatedSeasonLeavesTheLastAlone(): void {

		$this->setClock('2026-12-06 10:00:00');
		$this->setSeasonLast(2027);

		[, $fails] = $this->create(2026);

		$this->assertEquals([], $fails, 'une saison créée passe comme avant');
		$this->assertEquals(2027, $this->getSeasonLast(), 'la dernière saison ne descend pas');

	}

	public function testBeyondTheCapIsRefusedWithItsMessage(): void {

		$this->setClock('2026-12-06 10:00:00');
		$this->setSeasonLast(2027);

		[, $fails] = $this->prepare(2037);

		$this->assertEquals(['Series::season.future'], $fails, 'onze ans après l\'année en cours, la saison est refusée par son propre message');
		$this->assertEquals(2027, $this->getSeasonLast(), 'aucune saison ne s\'ouvre');

		[, $fails] = $this->prepare(2036);

		$this->assertEquals([], $fails, 'dix ans après l\'année en cours, la saison passe encore');

	}

	public function testWithoutOriginStaysOnCreatedSeasons(): void {

		$this->setClock('2026-12-06 10:00:00');
		$this->setSeasonLast(2027);

		[, $fails] = $this->prepare(2028, origin: NULL);

		$this->assertEquals(['Series::season.check'], $fails, 'l\'API, l\'import et le bac à sable n\'ouvrent pas de saison');

	}

	public function testWithoutRightStaysOnCreatedSeasons(): void {

		$this->setClock('2026-12-06 10:00:00');
		$eConfiguration = $this->setSeasonLast(2027);

		\user\ConnectionLib::setOnline(new \user\User());

		$this->assertFalse(new Series(['structure' => $this->eStructure])->canAddSeason(), 'sans être membre, on n\'ajoute pas de saison');

		$this->assertTrue($eConfiguration->checkSeasonAdd(2028), 'la saison 2028 reste ajoutable');
		$this->assertEquals(TRUE, $this->isNotExpected(fn() => $eConfiguration->validateSeasonOpen(2028, FALSE)), 'la saisie refuse une saison neuve à qui ne peut pas l\'ajouter');
		$this->assertEquals(FALSE, $this->isNotExpected(fn() => $eConfiguration->validateSeasonOpen(2028, TRUE)), 'et l\'accepte à qui le peut');
		$this->assertEquals(TRUE, $this->isNotExpected(fn() => $eConfiguration->validateSeasonOpen(2037, TRUE)), 'jamais au-delà du plafond');

	}

	/** Le droit tranché le 2026-12-06 : un membre au planning entier, sans gérer la structure, ouvre la saison. */
	public function testPlanningWithoutManagingOpensTheSeason(): void {

		$this->setClock('2026-12-06 10:00:00');
		$this->setSeasonLast(2027);

		$property = new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
		$cMemberOnlineInitial = $property->getValue();

		$eUser = new \user\User(['id' => 940900]);
		\user\ConnectionLib::setOnline($eUser);

		// Le membre injecté dans le cache de MemberLib, comme SeriesCreateRightTest : aucune ligne de membre n'est écrite
		$property->setValue(NULL, $cMemberOnlineInitial + [
			$eUser['id'] => new \Collection([$this->eStructure['id'] => new \structure\Member([
				'structure' => $this->eStructure['id'],
				'viewSellingSales' => \structure\Member::SALE,
				'viewToolboxFavorites' => NULL,
				'visitedAt' => \Clock::datetime(),
				'role' => new \structure\Role([
					'admin' => FALSE,
					'accounting' => \structure\Role::DENIED,
					'accountingAnalyze' => FALSE,
					'selling' => FALSE,
					'planning' => \structure\Role::FULL,
					'productionAnalyze' => FALSE,
					'productionObserve' => FALSE,
					'commercialisation' => FALSE,
					'commercialisationAnalyze' => FALSE,
				]),
			])]),
		]);

		try {

			$this->assertFalse($this->eStructure->canManage(), 'le membre ne gère pas la structure');

			[$eSeries, $fails] = $this->create(2028);

			$this->assertEquals([], $fails, 'le planning entier crée la série en 2028');
			$this->assertTrue($eSeries->exists(), 'la série est créée');
			$this->assertEquals(2028, $this->getSeasonLast(), 'et la saison 2028 s\'ouvre avec elle');

		} finally {
			$property->setValue(NULL, $cMemberOnlineInitial);
		}

	}

	private function isNotExpected(\Closure $call): bool {

		try {
			$call();
			return FALSE;
		} catch(\NotExpectedAction) {
			return TRUE;
		}

	}

}
?>
