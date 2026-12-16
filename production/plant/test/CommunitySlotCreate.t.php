<?php
namespace plant;

/**
 * Créer une série depuis un créneau de la bibliothèque : la saison choisie seule, les verrous du menu,
 * et ce que l'adresse ne peut pas imposer au formulaire.
 *
 * Lancement : dev/test package=plant file=CommunitySlotCreate
 */
class CommunitySlotCreateTest extends \series\SeriesFixtureTest {

	private function getStructureSeasons(int $first, int $last): \structure\Structure {

		$eStructure = clone $this->eStructure;
		$eStructure->conf(\map\Configuration::class)['seasonFirst'] = $first;
		$eStructure->conf(\map\Configuration::class)['seasonLast'] = $last;

		return $eStructure;

	}

	private function getCropPlan(array $varieties = []): array {

		return [
			'action' => \series\Cultivation::SOWING,
			'slots' => [
				[
					'month' => 3,
					'structures' => 167,
					'modes' => [\series\Series::OPEN_FIELD => 8],
					'startWeek' => ['median' => 12],
					'seedlingWeek' => ['median' => 8],
					'harvestFrom' => ['median' => 24],
					'harvestTo' => ['median' => 26],
					'varieties' => $varieties,
				],
			],
			'conducts' => [
				'bedWidth' => 75,
				'modes' => [
					\series\Series::OPEN_FIELD => [
						'top' => [['rows' => 3, 'plantSpacing' => 30.0, 'structures' => 26]],
					],
				],
			],
		];

	}

	private function prepare(array $cropPlan, array $series = [], \reference\PlantVariety $ePlantVariety = new \reference\PlantVariety(), int $month = 3, array $filters = ['view' => PlantSetting::COMMUNITY_VIEW_EXPERT, 'action' => \series\Cultivation::SOWING, 'seedlingCreate' => NULL], array $sheet = ['shown' => FALSE], ?int $week = NULL): array {

		$eSeries = new \series\Series($series + [
			'structure' => $this->eStructure,
			'season' => $this->getSeason(),
			'use' => \series\Series::BED,
			'bedWidth' => 80,
			'alleyWidth' => 40,
		]);

		$eCultivation = new \series\Cultivation(['season' => $this->getSeason(), 'cSlice' => new \Collection()]);

		$ePlant = $this->createPlant();

		$slot = CommunityLib::prepareCreateFromCropPlan($this->eStructure, $ePlant, $eSeries, $eCultivation, $cropPlan, $filters, $month, $ePlantVariety, $sheet, $week);

		return [$slot, $eSeries, $eCultivation];

	}

	public function testSeasonOfTheSlot(): void {

		$this->setClock('2027-06-15 10:00:00');

		$eStructure = $this->getStructureSeasons(2020, 2028);

		$this->assertEquals(2027, CommunityLib::getSeasonByWeek($eStructure, 40), 'la semaine à venir reste sur la saison en cours');
		$this->assertEquals(2028, CommunityLib::getSeasonByWeek($eStructure, 12), 'la semaine passée va sur la suivante');

		$eStructure = $this->getStructureSeasons(2020, 2027);

		$this->assertEquals(2027, CommunityLib::getSeasonByWeek($eStructure, 12), 'sans saison suivante, reste sur la saison en cours');

	}

	/**
	 * Le créneau de l'espèce pose ses propres semaines sur la saison qu'on lui donne, même passées : la
	 * semaine en cours ouvre la saison en cours, et une implantation deux semaines plus tôt le même mois
	 * s'y préremplit deux semaines dans le passé.
	 */
	public function testSeasonOfTheVarietyWithWeeksOfThePlant(): void {

		$this->setClock('2027-06-16 10:00:00');

		$eStructure = $this->getStructureSeasons(2020, 2028);

		// Le 16 juin 2027 tombe en semaine 24.
		$week = 24;

		$this->assertEquals(2027, CommunityLib::getSeasonByWeek($eStructure, $week));

		$cropPlan = $this->getCropPlan();
		$cropPlan['slots'][0]['startWeek']['median'] = $week - 2;

		[, , $eCultivation] = $this->prepare($cropPlan, ['season' => 2027]);

		$this->assertEquals([ACTION_SEMIS_DIRECT => '2027-W'.sprintf('%02d', $week - 2)], $eCultivation['actions']);

	}

	/**
	 * Une espèce qui lit ensemble ses deux saisies (`action` à NULL) crée sa série en plantation, du plant le plus pratiqué.
	 */
	public function testMergedPlantCreatesAPlantedSeries(): void {

		[, , $eCultivation] = $this->prepare(['action' => \series\Cultivation::PLANTING] + $this->getCropPlan(), filters: ['view' => PlantSetting::COMMUNITY_VIEW_EXPERT, 'action' => NULL, 'seedlingCreate' => \series\Cultivation::YOUNG_PLANT_BOUGHT]);

		$this->assertEquals(\series\Cultivation::YOUNG_PLANT_BOUGHT, $eCultivation['seedling']);
		$this->assertEquals([ACTION_PLANTATION], array_keys($eCultivation['actions']), 'ni semis direct ni semis en pépinière');

	}

	/**
	 * Depuis une espèce, la série reprend aussi le semis et la récolte que la page montre, comme depuis la fiche d'une
	 * variété (décidé le 2026-12-06) : en vue experte, ceux du créneau des courbes ; en vue simplifiée, ceux du créneau
	 * de son calendrier, à ses propres semaines, son mode et son nombre de fermes.
	 */
	public function testPlantSlotGivesItsWeeks(): void {

		[$slot, , $eCultivation] = $this->prepare($this->getCropPlan(), ['season' => 2027]);

		$this->assertEquals(167, $slot['structures'], 'vue experte : le créneau des courbes');
		$this->assertEquals([ACTION_SEMIS_DIRECT => '2027-W12'], $eCultivation['actions']);
		$this->assertEquals(['2027-W24', '2027-W25', '2027-W26'], $eCultivation['harvestWeeksExpected'], 'la récolte du créneau');

		$cropPlan = $this->getCropPlan() + [
			'calendar' => ['slots' => [[
				'month' => 3,
				'structures' => 150,
				'modes' => [\series\Series::GREENHOUSE => 60, \series\Series::OPEN_FIELD => 40],
				'medianSeedling' => NULL,
				'medianStart' => 13,
				'medianHarvestFrom' => 25,
				'medianHarvestTo' => 27,
				'delay' => 12,
			]], 'weeks' => []],
		];

		[$slot, $eSeries, $eCultivation] = $this->prepare($cropPlan, ['season' => 2027], filters: ['view' => PlantSetting::COMMUNITY_VIEW_SIMPLE, 'action' => \series\Cultivation::SOWING, 'seedlingCreate' => NULL]);

		$this->assertEquals(150, $slot['structures'], 'vue simplifiée : le créneau du calendrier');
		$this->assertEquals(\series\Series::GREENHOUSE, $eSeries['mode']);
		$this->assertEquals([ACTION_SEMIS_DIRECT => '2027-W13'], $eCultivation['actions']);
		$this->assertEquals(['2027-W25', '2027-W26', '2027-W27'], $eCultivation['harvestWeeksExpected']);
		$this->assertFalse($eCultivation->offsetExists('durations'), 'le formulaire relit ses durées lui-même');

	}

	/**
	 * Ouverte depuis la fiche d'une variété, la série reprend les semaines que la fiche montre (décidé le
	 * 2026-11-06) ; sous le seuil de la variété, celles du créneau de l'espèce.
	 */
	public function testVarietySheetWeeksWinOverThePlant(): void {

		$ePlantVariety = new \reference\PlantVariety(['id' => 11, 'name' => 'Flavine F1']);

		[, , $eCultivation] = $this->prepare($this->getCropPlan(), ['season' => 2027], $ePlantVariety, sheet: $this->getVarietySheetShown());

		$this->assertEquals([ACTION_SEMIS_DIRECT => '2027-W13'], $eCultivation['actions']);
		$this->assertEquals(['2027-W27', '2027-W28'], $eCultivation['harvestWeeksExpected'], 'les semaines de la fiche');

		[, , $eCultivation] = $this->prepare($this->getCropPlan(), ['season' => 2027], $ePlantVariety);

		$this->assertEquals(['2027-W24', '2027-W25', '2027-W26'], $eCultivation['harvestWeeksExpected'], 'sous le seuil de la variété, celles de l\'espèce');

	}

	/**
	 * Une semaine prend le créneau de cette semaine que la page montre, et à défaut celui de son mois : sous son seuil,
	 * hors du mois demandé, et en vue experte, qui n'a pas de semaine. Rien n'est calculé sur la semaine demandée.
	 */
	public function testWeekTakesItsSlotOrFallsBackToTheMonth(): void {

		$month = [
			'month' => 3,
			'structures' => 150,
			'modes' => [\series\Series::GREENHOUSE => 60, \series\Series::OPEN_FIELD => 40],
			'medianSeedling' => NULL,
			'medianStart' => 13,
			'medianHarvestFrom' => 25,
			'medianHarvestTo' => 27,
			'delay' => 12,
		];

		$week = ['week' => 11, 'structures' => 40, 'medianStart' => 11, 'medianHarvestFrom' => 22, 'medianHarvestTo' => 24, 'delay' => 11] + $month;

		$cropPlan = $this->getCropPlan() + ['calendar' => ['slots' => [$month], 'weeks' => [$week]]];
		$simple = ['view' => PlantSetting::COMMUNITY_VIEW_SIMPLE, 'action' => \series\Cultivation::SOWING, 'seedlingCreate' => NULL];

		[$slot, , $eCultivation] = $this->prepare($cropPlan, ['season' => 2027], filters: $simple, week: 11);

		$this->assertEquals(40, $slot['structures'], 'le créneau de la semaine');
		$this->assertEquals([ACTION_SEMIS_DIRECT => '2027-W11'], $eCultivation['actions']);
		$this->assertEquals(['2027-W22', '2027-W23', '2027-W24'], $eCultivation['harvestWeeksExpected']);

		[$slot] = $this->prepare($cropPlan, ['season' => 2027], filters: $simple, week: 12);
		$this->assertEquals(150, $slot['structures'], 'une semaine sans créneau se rabat sur son mois');

		[$slot] = $this->prepare($cropPlan, ['season' => 2027], filters: $simple, month: 3, week: 40);
		$this->assertEquals(150, $slot['structures'], 'une semaine hors du mois demandé ne désigne rien');

		$cropPlanApril = $cropPlan;
		$cropPlanApril['calendar']['weeks'][0]['month'] = 4;
		[$slot] = $this->prepare($cropPlanApril, ['season' => 2027], filters: $simple, week: 11);
		$this->assertEquals(150, $slot['structures'], 'une semaine d\'un autre mois ne se prend pas dans la colonne de mars');

		[$slot] = $this->prepare($cropPlan, ['season' => 2027], week: 11);
		$this->assertEquals(167, $slot['structures'], 'la vue experte n\'a pas de semaine');

		$ePlantVariety = new \reference\PlantVariety(['id' => 11, 'name' => 'Flavine F1']);
		$sheet = $this->getVarietySheetShown();
		$sheet['weeks'] = [['week' => 12, 'structures' => 6, 'medianSeedling' => NULL, 'medianStart' => 12, 'medianHarvestFrom' => 26, 'medianHarvestTo' => 27, 'delay' => 14] + $sheet['slots'][0]];

		[$slot, , $eCultivation] = $this->prepare($cropPlan, ['season' => 2027], $ePlantVariety, filters: $simple, sheet: $sheet, week: 12);
		$this->assertEquals(6, $slot['structures'], 'la semaine de la fiche passe avant celle de l\'espèce');
		$this->assertEquals([ACTION_SEMIS_DIRECT => '2027-W12'], $eCultivation['actions']);

		[$slot] = $this->prepare($cropPlan, ['season' => 2027], $ePlantVariety, filters: $simple, sheet: $sheet, week: 11);
		$this->assertEquals(31, $slot['structures'], 'une semaine que la fiche n\'a pas prend le mois de la fiche, qui se montre avant l\'espèce');

	}

	/**
	 * Un mois que la variété a et que le plan de l'espèce n'a pas : le formulaire s'ouvre sans dates,
	 * avec la variété.
	 */
	public function testUnknownMonthPreparesTheVarietyOnly(): void {

		[$slot, , $eCultivation] = $this->prepare($this->getCropPlan(), ePlantVariety: new \reference\PlantVariety(['id' => 11, 'name' => 'Flavine F1']), month: 4);

		$this->assertEquals([], $slot);
		$this->assertFalse($eCultivation->offsetExists('actions'));
		$this->assertEquals('Flavine F1', $eCultivation['cSlice']->first()['variety']['name']);

	}

	/**
	 * La fiche d'une variété qui tient son seuil, avec un créneau en mars de 31 fermes, sous abri, plus tard
	 * que l'espèce, et une conduite de 4 rangs à 29,67 plants/m².
	 */
	private function getVarietySheetShown(): array {

		return [
			'shown' => TRUE,
			'slots' => [
				[
					'month' => 3,
					'structures' => 31,
					'modes' => [\series\Series::GREENHOUSE => 70, \series\Series::OPEN_FIELD => 30],
					'medianSeedling' => 9,
					'medianStart' => 13,
					'medianHarvestFrom' => 27,
					'medianHarvestTo' => 28,
					'delay' => 14,
				],
			],
			'weeks' => [],
			'conduct' => ['rows' => 4, 'density' => 29.67],
		];

	}

	/**
	 * Ouvert depuis une variété qui tient son seuil, le formulaire reprend la fiche et non l'espèce : ses
	 * fermes, ses semaines et son mode (décidé le 2026-11-06). La densité de sa conduite ne se pose pas : elle
	 * ne correspond pas à la planche de la série, que le menu des densités prend.
	 */
	public function testVarietySheetGivesItsSlotAndConduct(): void {

		$ePlantVariety = new \reference\PlantVariety(['id' => 11, 'name' => 'Flavine F1']);

		[$slot, $eSeries, $eCultivation] = $this->prepare($this->getCropPlan(), ['season' => 2027], ePlantVariety: $ePlantVariety, sheet: $this->getVarietySheetShown());

		$this->assertEquals(31, $slot['structures'], 'les fermes de la variété, pas les 167 de l\'espèce');
		$this->assertEquals(11, $slot['ePlantVariety']['id']);
		$this->assertEquals([ACTION_SEMIS_DIRECT => '2027-W13'], $eCultivation['actions'], 'la semaine de la variété');
		$this->assertEquals(['2027-W27', '2027-W28'], $eCultivation['harvestWeeksExpected']);
		$this->assertEquals(\series\Series::GREENHOUSE, $eSeries['mode']);
		$this->assertFalse($eCultivation->offsetExists('distance'));
		$this->assertFalse($eCultivation->offsetExists('density'));
		$this->assertEquals('Flavine F1', $eCultivation['cSlice']->first()['variety']['name']);

	}

	/**
	 * En plant autoproduit, le semis en pépinière est celui de la variété, une semaine plus tard que l'espèce.
	 */
	public function testVarietySheetGivesItsNurserySowing(): void {

		[, , $eCultivation] = $this->prepare(['action' => \series\Cultivation::PLANTING] + $this->getCropPlan(), ['season' => 2027], new \reference\PlantVariety(['id' => 11, 'name' => 'Flavine F1']), filters: ['view' => PlantSetting::COMMUNITY_VIEW_EXPERT, 'action' => \series\Cultivation::PLANTING, 'seedlingCreate' => \series\Cultivation::YOUNG_PLANT], sheet: $this->getVarietySheetShown());

		$this->assertEquals([ACTION_SEMIS_PEPINIERE => '2027-W09', ACTION_PLANTATION => '2027-W13'], $eCultivation['actions']);

	}

	/**
	 * Sous le seuil de la variété, ou sans créneau de la variété ce mois-là, le formulaire revient à l'espèce.
	 */
	public function testVarietyUnderItsThresholdFallsBackToThePlant(): void {

		$ePlantVariety = new \reference\PlantVariety(['id' => 11, 'name' => 'Flavine F1']);

		$sheetOtherMonth = $this->getVarietySheetShown();
		$sheetOtherMonth['slots'][0]['month'] = 4;

		foreach(['sous le seuil' => ['shown' => FALSE], 'un autre mois' => $sheetOtherMonth] as $case => $sheet) {

			[$slot, $eSeries, $eCultivation] = $this->prepare($this->getCropPlan(), ePlantVariety: $ePlantVariety, sheet: $sheet);

			$this->assertEquals(167, $slot['structures'], $case);
			$this->assertTrue($slot['ePlantVariety']->empty(), $case);
			$this->assertEquals([ACTION_SEMIS_DIRECT => $this->getSeason().'-W12'], $eCultivation['actions'], $case);
			$this->assertEquals(\series\Series::OPEN_FIELD, $eSeries['mode'], $case);
			$this->assertFalse($eCultivation->offsetExists('density'), $case);
			$this->assertEquals('Flavine F1', $eCultivation['cSlice']->first()['variety']['name'], $case);

		}

	}

	public function testUnknownMonthWithoutVarietyPreparesNothing(): void {

		[$slot, , $eCultivation] = $this->prepare($this->getCropPlan(), month: 4);

		$this->assertEquals([], $slot);
		$this->assertFalse($eCultivation->offsetExists('actions'));
		$this->assertEquals(0, $eCultivation['cSlice']->count());

	}

	/**
	 * Une espèce que la structure a créée elle-même ne vient pas du référentiel : rien à reprendre.
	 */
	public function testPlantWithoutReferencePreparesNothing(): void {

		$eCultivation = new \series\Cultivation();
		$eSeries = new \series\Series(['bedWidth' => 80]);

		$eStructure = clone $this->eStructure;
		$eStructure['consentData'] = TRUE;

		$this->assertEquals([], CommunityLib::prepareCreateFromSlot($eStructure, $this->createPlant(), $eSeries, $eCultivation, ['month' => '3']));
		$this->assertFalse($eCultivation->offsetExists('actions'));

	}

	public function testVarietyOutOfTheSlotIsPosed(): void {

		[, , $eCultivation] = $this->prepare($this->getCropPlan([['id' => 10, 'name' => 'Nantaise', 'structures' => 3]]), ePlantVariety: new \reference\PlantVariety(['id' => 11, 'name' => 'Flavine F1']));

		$this->assertEquals('Flavine F1', $eCultivation['cSlice']->first()['variety']['name']);

	}

	/**
	 * L'adresse se forge : la variété n'est lue que parmi celles de l'espèce de référence.
	 */
	public function testVarietyOfAnotherPlantIsRefused(): void {

		$cPlantReference = CommunityLib::getPlantReference();

		if($this->assertDecorPresent($cPlantReference->count() >= 2, 'deux espèces du référentiel') === FALSE) {
			return;
		}

		$ePlantReference = $cPlantReference->first();
		$ePlantOther = $cPlantReference->find(fn($ePlant) => $ePlant->is($ePlantReference) === FALSE)->first();

		$name = 'Variété du décor '.uniqid();

		// Hors de build() : une variété de référence ne se saisit dans aucun formulaire, le décor veut ces valeurs exactement.
		$ePlantVariety = new \reference\PlantVariety(['name' => $name, 'fqn' => toFqn($name), 'plant' => $ePlantReference, 'tags' => []]);
		\reference\PlantVarietyLib::create($ePlantVariety);

		$this->assertEquals($name, \reference\PlantVarietyLib::getByIdAndPlant($ePlantVariety['id'], $ePlantReference)['name']);
		$this->assertTrue(\reference\PlantVarietyLib::getByIdAndPlant($ePlantVariety['id'], $ePlantOther)->empty(), 'une variété d\'une autre espèce');
		$this->assertTrue(\reference\PlantVarietyLib::getByIdAndPlant($ePlantVariety['id'] + 1000000, $ePlantReference)->empty(), 'une variété inconnue');
		$this->assertTrue(\reference\PlantVarietyLib::getByIdAndPlant(NULL, $ePlantReference)->empty());

	}

	public function testVarietyUnknownToTheStructureIsToCreate(): void {

		[, , $eCultivation] = $this->prepare($this->getCropPlan([['id' => 10, 'name' => 'Nantaise', 'structures' => 3]]), ePlantVariety: new \reference\PlantVariety(['id' => 10, 'name' => 'Nantaise']));

		$eVariety = $eCultivation['cSlice']->first()['variety'];

		$this->assertFalse($eVariety->exists());
		$this->assertEquals('Nantaise', $eVariety['name']);

	}

	public function testWidthOfTheStructureIsKept(): void {

		[, $eSeries, $eCultivation] = $this->prepare($this->getCropPlan());

		$this->assertEquals(80, $eSeries['bedWidth']);
		$this->assertEquals([3], array_column($eCultivation['densities']['community'], 'rows'));

	}

	public function testWidthMissingTakesTheOneOfThePlan(): void {

		[, $eSeries, $eCultivation] = $this->prepare($this->getCropPlan(), ['bedWidth' => NULL]);

		$this->assertEquals(75, $eSeries['bedWidth']);
		$this->assertEquals(75, $eCultivation['densities']['bedWidth']);

	}

	public function testWidthStillMissingDrawsNoMenu(): void {

		$cropPlan = $this->getCropPlan();
		$cropPlan['conducts']['bedWidth'] = NULL;

		[$slot, $eSeries, $eCultivation] = $this->prepare($cropPlan, ['bedWidth' => NULL]);

		$this->assertEquals(3, $slot['month']);
		$this->assertEquals(NULL, $eSeries['bedWidth']);
		$this->assertEquals([], $eCultivation['densities']['series']);
		$this->assertEquals([], $eCultivation['densities']['community']);

	}

	public function testDensityFollowsTheWidth(): void {

		[, , $eCultivation] = $this->prepare($this->getCropPlan());
		[, , $eCultivationWide] = $this->prepare($this->getCropPlan(), ['bedWidth' => 120]);

		$this->assertEquals(120, $eCultivationWide['densities']['bedWidth']);
		$this->assertTrue($eCultivationWide['densities']['community'][0]['density'] < $eCultivation['densities']['community'][0]['density']);

	}

	/**
	 * Le menu « Reprendre une densité » et la carte d'une conduite sortent du même calcul : sur la
	 * planche la plus pratiquée de la conduite, une série reçoit la densité que la carte annonce. Les conduites viennent
	 * de CultivationConductLib::getConducts(), sur des cultures de planches différentes dont la
	 * médiane des densités saisies (6,06) n'est celle d'aucune planche du groupe.
	 */
	public function testMenuGivesTheDensityOfTheCard(): void {

		$cCultivation = new \Collection();

		foreach([[75, 35, 6.06], [80, 30, 6.06], [80, NULL, 8.33], [80, NULL, 8.33], [80, 40, 5.56], [80, 40, 5.56], [80, 40, 5.56]] as $structureId => [$bedWidth, $alleyWidth, $density]) {
			$cCultivation[] = new \aggregate\Cultivation([
				'structure' => new \structure\Structure(['id' => $structureId + 1]),
				'use' => \aggregate\Cultivation::BED,
				'mode' => \aggregate\Cultivation::OPEN_FIELD,
				'bedWidth' => $bedWidth,
				'alleyWidth' => $alleyWidth,
				'rows' => 2,
				'plantSpacing' => 30.0,
				'density' => $density,
				'yieldExpected' => NULL,
				'mainUnit' => \aggregate\Cultivation::KG,
			]);
		}

		$cropPlan = $this->getCropPlan();
		$cropPlan['conducts'] = \aggregate\CultivationConductLib::getConducts($cCultivation, 80);

		$card = $cropPlan['conducts']['modes'][\series\Series::OPEN_FIELD]['top'][0];

		[, , $eCultivation] = $this->prepare($cropPlan, ['bedWidth' => 80, 'alleyWidth' => 40]);

		$menu = $eCultivation['densities']['community'][0];

		$this->assertEquals([2, 30.0], [$menu['rows'], $menu['plantSpacing']]);
		$this->assertEquals($card['density'], $menu['density'], 'la carte et le menu disent la même densité sur la même planche');
		$this->assertEquals(5.56, round($menu['density'], 2), 'celle qu\'une série de 80 cm à 40 cm de passe-pied reçoit');

	}

	public function testOtherModeReadsItsOwnConducts(): void {

		$cropPlan = $this->getCropPlan();
		$cropPlan['slots'][0]['modes'] = [\series\Series::GREENHOUSE => 8];

		[, $eSeries, $eCultivation] = $this->prepare($cropPlan);

		$this->assertEquals(\series\Series::GREENHOUSE, $eSeries['mode']);
		$this->assertEquals(\series\Series::GREENHOUSE, $eCultivation['densities']['mode']);
		$this->assertEquals([], $eCultivation['densities']['community']);

	}

	/**
	 * Ce que la bibliothèque prête au formulaire d'une série ne demande ni l'offre ni le consentement
	 * (décidé le 2026-11-28) : une structure maraîchère sans l'un ni l'autre reçoit le menu des densités
	 * d'une espèce du référentiel, que la bibliothèque elle-même lui ferme.
	 */
	public function testNeitherOfferNorConsentIsAsked(): void {

		$ePlantReference = CommunityLib::getPlantReference()->first();

		if($this->assertDecorPresent($ePlantReference !== NULL, 'une espèce annuelle du référentiel') === FALSE) {
			return;
		}

		$ePlant = $this->createPlant();
		$ePlant['reference'] = $ePlantReference;

		$eStructure = clone $this->eStructure;
		$eStructure['consentData'] = FALSE;
		$eStructure['cProduction'] = new \Collection([new \structure\Production(['fqn' => 'maraichage'])]);

		$this->assertFalse($eStructure->acceptIntelligenceCropPlan(), 'la bibliothèque reste fermée');

		$eSeries = new \series\Series(['structure' => $eStructure, 'season' => $this->getSeason(), 'use' => \series\Series::BED, 'mode' => \series\Series::OPEN_FIELD, 'bedWidth' => 80, 'alleyWidth' => 40]);

		$this->assertDiffer([], CommunityLib::getDensitiesBySeries($eStructure, $ePlant, $eSeries, []));

	}

	public function testPlantWithoutReferenceGivesNoDensity(): void {

		$eStructure = clone $this->eStructure;
		$eStructure['consentData'] = TRUE;

		$eSeries = new \series\Series(['structure' => $eStructure, 'use' => \series\Series::BED, 'mode' => \series\Series::OPEN_FIELD, 'bedWidth' => 80, 'alleyWidth' => 40]);

		$this->assertEquals([], CommunityLib::getDensitiesBySeries($eStructure, $this->createPlant(), $eSeries, []));
		$this->assertEquals([], CommunityLib::getDensitiesBySeries($eStructure, new \plant\Plant(['reference' => new \plant\Plant()]), $eSeries, []));

	}

	/**
	 * Une structure consentante qui ne cultive pas de légumes n'a pas la bibliothèque
	 * (acceptVegetable(), que acceptIntelligenceCropData() garde), donc ni le créneau ni « Reprendre une densité ». La copie d'espèce vient du
	 * référentiel : sans cela, le verrou ne serait pas ce qui ferme. Le même appel sous une structure
	 * maraîchère rend son menu, preuve que seule la production change entre les deux.
	 */
	public function testStructureWithoutVegetableGetsNeitherSlotNorDensity(): void {

		$ePlantReference = CommunityLib::getPlantReference()->first();

		if($this->assertDecorPresent($ePlantReference !== NULL, 'une espèce annuelle du référentiel') === FALSE) {
			return;
		}

		$ePlant = $this->createPlant();
		$ePlant['reference'] = $ePlantReference;

		$eStructure = clone $this->eStructure;
		$eStructure['consentData'] = TRUE;

		$eSeries = new \series\Series(['structure' => $eStructure, 'season' => $this->getSeason(), 'use' => \series\Series::BED, 'mode' => \series\Series::OPEN_FIELD, 'bedWidth' => 80, 'alleyWidth' => 40]);

		// Les productions se posent sur l'élément, que Structure::productions() lit avant sa mémoïsation par id.
		$eStructure['cProduction'] = new \Collection([new \structure\Production(['fqn' => 'maraichage'])]);

		$this->assertTrue($eStructure->acceptIntelligenceCropPlan());
		$this->assertDiffer([], CommunityLib::getDensitiesBySeries($eStructure, $ePlant, $eSeries, []), 'une structure maraîchère reçoit le menu');

		$eStructureOther = clone $eStructure;
		$eStructureOther['cProduction'] = new \Collection([new \structure\Production(['fqn' => 'arboriculture'])]);

		$this->assertFalse($eStructureOther->acceptIntelligenceCropData());
		$this->assertEquals([], CommunityLib::getDensitiesBySeries($eStructureOther, $ePlant, $eSeries, []), 'le menu se refuse sans rien demander au décor');

		// Le créneau de mars est celui que le cas sème : son absence laisserait le refus plus bas sans témoin, et dirait
		// que le créneau ne lit plus l'agrégat.
		$this->seedSlotMarch($ePlantReference);

		$slot = CommunityLib::prepareCreateFromSlot($eStructure, $ePlant, clone $eSeries, new \series\Cultivation(['season' => $this->getSeason(), 'cSlice' => new \Collection()]), ['month' => '3']);

		if($this->assertDiffer([], $slot, 'le créneau de mars semé pour '.$ePlantReference['fqn']) === FALSE) {
			return;
		}

		$eStructure = $eStructureOther;

		$eCultivation = new \series\Cultivation();

		$this->assertEquals([], CommunityLib::prepareCreateFromSlot($eStructure, $ePlant, $eSeries, $eCultivation, ['month' => '3']));
		$this->assertFalse($eCultivation->offsetExists('actions'));
		$this->assertFalse($eCultivation->offsetExists('densities'));

	}

	/**
	 * Un créneau de mars pour l'espèce du référentiel, dans l'agrégat de la bibliothèque : une plantation par ferme sur
	 * assez de fermes pour qu'il se montre (`CultivationSetting::SLOT_STRUCTURES_MIN`), que la transaction du cas
	 * emporte. Une installation neuve n'a pas d'agrégat, la base de dev le tient de la production.
	 *
	 * Par le modèle, sans `build()` : une ligne de l'agrégat n'a pas d'autre chemin d'écriture que la projection, que
	 * le cas ne joue pas. Les fermes sont des identifiants hors de toute base, comme dans
	 * `\aggregate\CultivationMonthTest` : l'agrégat ne lit pas la structure.
	 */
	private function seedSlotMarch(\reference\Plant $ePlantReference): void {

		for($index = 0; $index < \aggregate\CultivationSetting::SLOT_STRUCTURES_MIN; $index++) {

			$eCultivation = new \aggregate\Cultivation([
				'plant' => $ePlantReference,
				'seriesCultivation' => 1,
				'structure' => new \structure\Structure(['id' => 90000000 + $index]),
				'season' => $this->getSeason(),
				'startAction' => \series\Cultivation::PLANTING,
				'seedling' => \series\Cultivation::YOUNG_PLANT,
				'mode' => \series\Series::OPEN_FIELD,
				'use' => \series\Series::BED,
				'startWeek' => 10,
				'month' => 3,
				'harvestPeriod' => \series\Cultivation::WEEK,
				'harvestWeeks' => [24],
				'structureSeries' => \aggregate\CultivationSetting::STRUCTURE_SERIES_MIN + 1,
				'online' => TRUE,
			]);

			\aggregate\Cultivation::model()->insert($eCultivation);

		}

	}

	public function testBothEmptyDrawNoMenu(): void {

		$cropPlan = $this->getCropPlan();
		$cropPlan['conducts']['modes'] = [];

		[, , $eCultivation] = $this->prepare($cropPlan);

		$this->assertEquals([], $eCultivation['densities']['series']);
		$this->assertEquals([], $eCultivation['densities']['community']);

	}


	/**
	 * La copie active d'une espèce du référentiel chez la structure du décor, posée si elle manque.
	 */
	private function getPlantCopy(\reference\Plant $ePlantReference): Plant {

		// Hors de build() : `reference` et `status` ne se saisissent dans aucun formulaire, et le décor veut une copie active de cette espèce exactement.
		$ePlant = CommunityLib::getPlantByStructure($this->eStructure, $ePlantReference);

		if($ePlant->empty()) {
			$ePlant = $this->createPlant();
			$ePlant['reference'] = $ePlantReference;
			\plant\PlantLib::update($ePlant, ['reference']);
		}

		$ePlant['status'] = Plant::ACTIVE;
		\plant\PlantLib::update($ePlant, ['status']);

		return $ePlant;

	}

	private function getVarietySheet(): array {

		return [
			'shown' => TRUE,
			'slots' => [
				['month' => 3, 'medianStart' => 12, 'modes' => [\series\Series::GREENHOUSE => 60, \series\Series::OPEN_FIELD => 40]],
				['month' => 10, 'medianStart' => 40, 'modes' => [\series\Series::GREENHOUSE => 50, \series\Series::OPEN_FIELD => 50]],
			],
			'weeks' => [
				['week' => 11, 'month' => 3, 'medianStart' => 11, 'modes' => [\series\Series::OPEN_FIELD => 100]],
			],
		];

	}

	public function testVarietySlotsTakeTheSeasonOfTheirWeek(): void {

		$this->setClock('2027-06-15 10:00:00');

		$ePlantReference = CommunityLib::getPlantReference()->first();

		if($this->assertDecorPresent($ePlantReference !== NULL, 'une espèce du référentiel') === FALSE) {
			return;
		}

		$ePlant = $this->getPlantCopy($ePlantReference);
		$eStructure = $this->getStructureSeasons(2020, 2028);

		$sheet = CommunityLib::prepareVarietySlotsCreate($eStructure, $ePlantReference, $this->getVarietySheet(), NULL);

		$this->assertEquals($ePlant['id'], $sheet['ePlantCreate']['id']);
		$this->assertEquals([2028, 2027], array_column($sheet['slots'], 'season'), 'mars est passé, octobre à venir');
		$this->assertEquals([\series\Series::GREENHOUSE, \series\Series::OPEN_FIELD], array_column($sheet['slots'], 'mode'), 'le mode que la série recevra, plein champ à égalité');
		$this->assertEquals([[2028, \series\Series::OPEN_FIELD]], array_map(fn(array $slot) => [$slot['season'], $slot['mode']], $sheet['weeks']), 'une semaine a sa saison et son mode, comme un mois');

		$sheet = CommunityLib::prepareVarietySlotsCreate($eStructure, $ePlantReference, $this->getVarietySheet(), 2026);

		$this->assertEquals([2026, 2026], array_column($sheet['slots'], 'season'), 'la saison choisie sur « Ajouter une série » prime');

		// Hors de build() : le statut se change par un geste et non par un formulaire, le cas éprouve la copie désactivée.
		$ePlant['status'] = Plant::INACTIVE;
		\plant\PlantLib::update($ePlant, ['status']);

		$sheet = CommunityLib::prepareVarietySlotsCreate($eStructure, $ePlantReference, $this->getVarietySheet(), NULL);

		$this->assertTrue($sheet['ePlantCreate']->empty(), 'une copie désactivée n\'ouvre pas la création');
		$this->assertEquals([], array_column($sheet['slots'], 'season'));

	}

	public function testVarietySheetUnderTheThresholdIsLeft(): void {

		$this->assertEquals(['shown' => FALSE], CommunityLib::prepareVarietySlotsCreate($this->eStructure, new \reference\Plant(), ['shown' => FALSE], NULL));

	}

	public function testVarietyUrlKeepsTheSeasonToCreate(): void {

		$url = CommunityUi::urlVariety($this->eStructure, 953, ['altitude' => NULL, 'mode' => NULL, 'action' => \series\Cultivation::PLANTING, 'bedWidth' => NULL, 'seasonCreate' => 2027]);

		parse_str(parse_url($url, PHP_URL_QUERY), $query);

		$this->assertEquals(['action' => \series\Cultivation::PLANTING, 'seasonCreate' => '2027'], $query);

	}

}
?>
