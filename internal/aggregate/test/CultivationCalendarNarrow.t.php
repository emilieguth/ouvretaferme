<?php
namespace aggregate;

require_once __DIR__.'/ClimateStructuresFixture.php';

/**
 * Le calendrier de la bibliothèque sous un filtre ou un petit échantillon.
 *
 * Le contrat est une absence : une courbe redonne ses effectifs, donc celle d'une seule structure
 * est son calendrier, semaine par semaine. Ni le calendrier, ni ses effectifs, ni une cohorte au
 * survol ne doivent la porter. D'où les cas à un de part et d'autre de chaque seuil.
 *
 * Le décor vit sur une espèce qui n'existe pas, dans la transaction de la méthode.
 *
 * Lancement : dev/test package=aggregate file=CultivationCalendarNarrow
 */
class CultivationCalendarNarrowTest extends \dev\TransactionTest {

	use ClimateStructuresFixture;

	private const PLANT = 2147480000;
	private const FILTERS = ['altitude' => NULL, 'climate' => NULL, 'mode' => NULL, 'action' => Cultivation::SOWING];

	private int $seriesCultivation = 2147480000;

	protected function getTransactionModel(): \ModuleModel {
		return Cultivation::model();
	}

	private function addCultivation(int $structureId, int $month, int $startWeek, array $values = []): void {

		$this->seriesCultivation--;

		$harvestFrom = $values['harvestFrom'] ?? $startWeek + 10;

		$eCultivation = new Cultivation($values + [
			'plant' => new \reference\Plant(['id' => self::PLANT]),
			'seriesCultivation' => $this->seriesCultivation,
			'structure' => new \structure\Structure(['id' => $structureId]),
			'season' => 2025,
			'startAction' => Cultivation::SOWING,
			'seedling' => Cultivation::SOWING,
			'mode' => Cultivation::OPEN_FIELD,
			'use' => Cultivation::BED,
			'bedWidth' => 80,
			'alleyWidth' => 20,
			'rows' => 4,
			'plantSpacing' => 10.0,
			'density' => 40.0,
			'startWeek' => $startWeek,
			'month' => $month,
			'harvestPeriod' => Cultivation::WEEK,
			'harvestFrom' => $harvestFrom,
			'harvestTo' => $harvestFrom + 2,
			'harvestCount' => 3,
			'harvestWeeks' => [$harvestFrom, $harvestFrom + 1, $harvestFrom + 2],
			'mainUnit' => Cultivation::KG,
			'altitude' => 100,
			'structureSeries' => 50,
			'online' => TRUE,
			'createdAt' => '2026-01-01',
		]);

		// build() n'a rien à vérifier ici : ni $_POST ni formulaire, cette ligne est celle que pose le job de nuit, aux semaines que le test éprouve.
		Cultivation::model()->insert($eCultivation);

	}

	/**
	 * Des structures toutes différentes, le même mois et la même semaine.
	 */
	private function addStructures(int $number, int $firstStructureId, int $month, int $startWeek, array $values = []): void {

		for($structureId = $firstStructureId; $structureId < $firstStructureId + $number; $structureId++) {
			$this->addCultivation($structureId, $month, $startWeek, $values);
		}

	}

	private function getCropPlan(array $filters = []): array {

		$ePlant = new \reference\Plant(['id' => self::PLANT]);

		return CultivationCropPlanLib::getCropPlan($ePlant, $filters + self::FILTERS + ['dominant' => CultivationLib::getDominantByPlant($ePlant)], NULL);

	}

	/**
	 * Ni tracé ni effectif : l'absence se juge sur toutes les valeurs de la série, pas sur son total.
	 */
	private function assertSerieSilent(array $serie, string $message): void {

		$this->assertEquals(0, $serie['max'], $message.', hauteur');
		$this->assertEquals(0, array_sum($serie['curve']), $message.', tracé');
		$this->assertEquals(0, array_sum($serie['counts']), $message.', effectifs');

	}

	private function assertCalendarSilent(array $cropPlan, string $message): void {

		$this->assertSerieSilent($cropPlan['series']['implantation'], $message.', implantation');
		$this->assertSerieSilent($cropPlan['series']['harvest'], $message.', récolte');
		$this->assertSerieSilent($cropPlan['series']['seedling'], $message.', pépinière');

		$this->assertEquals(0, $cropPlan['series']['implantation']['total'], $message.', effectif de la bande d\'implantation');
		$this->assertEquals(0, $cropPlan['series']['harvest']['total'], $message.', effectif de la bande de récolte');

		$this->assertEquals(
			[CultivationCropPlanLib::COHORT_FEW],
			array_values(array_unique(array_column($cropPlan['cohorts'], 'status'))),
			$message.', une semaine occupée et une semaine vide disent la même phrase'
		);

	}

	public function testFilterOfOneStructureIsSilent(): void {

		$this->addStructures(20, 1, 3, 10);
		$this->addCultivation(100, 4, 14, ['mode' => Cultivation::GREENHOUSE]);
		$this->addCultivation(100, 5, 19, ['mode' => Cultivation::GREENHOUSE]);

		$cropPlan = $this->getCropPlan(['mode' => Cultivation::GREENHOUSE]);

		$this->assertEquals(1, $cropPlan['structures'], 'le filtre trouve bien la structure');
		$this->assertCalendarSilent($cropPlan, 'un mode à une seule structure');

	}

	public function testFilterAtTheStructureThreshold(): void {

		$this->addStructures(20, 100, 3, 10);
		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN - 1, 1, 4, 14, ['mode' => Cultivation::GREENHOUSE]);

		$this->assertCalendarSilent($this->getCropPlan(['mode' => Cultivation::GREENHOUSE]), 'une structure sous le seuil');

		$this->addCultivation(50, 4, 14, ['mode' => Cultivation::GREENHOUSE]);

		$cropPlan = $this->getCropPlan(['mode' => Cultivation::GREENHOUSE]);

		$this->assertEquals(CultivationSetting::VARIETY_STRUCTURES_MIN, $cropPlan['series']['implantation']['counts'][14], 'au seuil, la semaine se trace');

	}

	/**
	 * Au milieu de la saison, là où le rognage des traînes ne retire rien : seul le masque peut
	 * la taire.
	 */
	public function testHarvestWeekOfOneStructureIsMasked(): void {

		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 1, 4, 14, ['harvestFrom' => 24, 'harvestWeeks' => [24, 25, 26]]);
		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 100, 4, 14, ['harvestFrom' => 30, 'harvestWeeks' => [30, 31, 32]]);
		$this->addStructures(1, 200, 4, 14, ['harvestFrom' => 28, 'harvestWeeks' => [28]]);

		$cropPlan = $this->getCropPlan(['mode' => Cultivation::OPEN_FIELD]);

		$this->assertEquals(0, $cropPlan['series']['harvest']['counts'][28], 'une semaine de récolte à une structure vaut zéro');
		$this->assertEquals(CultivationSetting::VARIETY_STRUCTURES_MIN, $cropPlan['series']['harvest']['counts'][25], 'ses voisines se tracent');

	}

	/**
	 * Une semaine de récolte à une structure, que le calendrier retire, ne revient pas par la
	 * cohorte de sa semaine d'implantation.
	 */
	public function testCohortCurveFollowsTheMask(): void {

		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 1, 4, 14, ['harvestFrom' => 24, 'harvestWeeks' => [24, 25, 26]]);
		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 100, 4, 14, ['harvestFrom' => 30, 'harvestWeeks' => [30, 31, 32]]);
		$this->addStructures(1, 200, 4, 14, ['harvestFrom' => 28, 'harvestWeeks' => [28]]);

		$cohort = $this->getCropPlan(['mode' => Cultivation::OPEN_FIELD])['cohorts'][14];

		$this->assertEquals(CultivationCropPlanLib::COHORT_SHOWN, $cohort['status'], 'la cohorte réunit assez de structures');
		$this->assertEquals(0.0, (float)$cohort['curve'][28], 'la semaine à une structure ne se trace pas');
		$this->assertTrue($cohort['curve'][25] > 0, 'ses voisines se tracent');

		$this->assertTrue($this->getCropPlan()['cohorts'][14]['curve'][28] > 0, 'sans filtre, la cohorte reste entière');

	}

	/**
	 * Cinq structures semées la même semaine, chacune seule sur ses semaines de récolte, avec assez
	 * de cultures pour passer le rognage : seul le masque tait la courbe, la cohorte réunit assez de
	 * structures et sa phrase garde son effectif.
	 */
	public function testCohortWithAllWeeksMaskedKeepsItsCount(): void {

		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 1, 4, 16, ['harvestFrom' => 40, 'harvestWeeks' => [40, 41, 42]]);

		for($position = 0; $position < CultivationSetting::COHORT_STRUCTURES_MIN; $position++) {

			$week = 24 + 2 * $position;

			for($culture = 0; $culture < CultivationSetting::RELIEF_TAIL_MIN_COUNT; $culture++) {
				$this->addCultivation(100 + $position, 4, 14, ['harvestFrom' => $week, 'harvestWeeks' => [$week]]);
			}

		}

		$cohort = $this->getCropPlan(['mode' => Cultivation::OPEN_FIELD])['cohorts'][14];

		$this->assertEquals(CultivationCropPlanLib::COHORT_SHOWN, $cohort['status'], 'la cohorte réunit assez de structures');
		$this->assertEquals(CultivationSetting::COHORT_STRUCTURES_MIN * CultivationSetting::RELIEF_TAIL_MIN_COUNT, $cohort['cultivations'], 'sa phrase dit ses cultures');
		$this->assertEquals(0.0, (float)array_sum($cohort['curve']), 'sa courbe ne trace aucune semaine');
		$this->assertEquals(NULL, $cohort['delay'], 'son délai viserait une semaine que la courbe tait');

	}

	/**
	 * Le délai médian d'une cohorte vise la semaine de sa première récolte. Une structure seule y
	 * porte assez de cultures pour passer le rognage : seul le masque la tait, et le délai avec elle,
	 * y compris au passage de l'année, alors qu'une voisine lissée laisse la courbe non nulle.
	 */
	public function testCohortDelayFollowsItsTargetWeek(): void {

		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 1, 4, 16, ['harvestFrom' => 40, 'harvestWeeks' => [40, 41, 42]]);

		foreach([14 => 4, 48 => 12] as $startWeek => $month) {

			$structureId = 100 + $startWeek * 10;
			$harvestFrom = $startWeek + 10;
			$harvestWeek = ($harvestFrom - 1) % 52 + 1;

			for($culture = 0; $culture < CultivationSetting::COHORT_STRUCTURES_MIN; $culture++) {
				$this->addCultivation($structureId, $month, $startWeek, ['harvestFrom' => $harvestFrom, 'harvestWeeks' => [$harvestWeek]]);
			}

			foreach([-1, 1] as $side) {

				for($position = 1; $position <= 3; $position++) {
					$this->addCultivation($structureId + $side * $position, $month, $startWeek, ['harvestFrom' => $harvestFrom + $side, 'harvestWeeks' => [$harvestWeek + $side]]);
				}

			}

		}

		foreach([18 => 5, 46 => 11] as $startWeek => $month) {

			$harvestFrom = $startWeek + 10;

			for($position = 0; $position < CultivationSetting::COHORT_STRUCTURES_MIN; $position++) {
				$this->addCultivation(100 + $startWeek * 10 + $position, $month, $startWeek, ['harvestFrom' => $harvestFrom, 'harvestWeeks' => [($harvestFrom - 1) % 52 + 1]]);
			}

		}

		// Deux structures seulement à la cible : le rognage la tait sans que le masque y soit pour rien.
		// harvestFrom pose le délai et harvestWeeks la courbe, disjoints ici pour le seul besoin du cas.
		for($position = 0; $position < CultivationSetting::COHORT_STRUCTURES_MIN; $position++) {
			$harvestWeeks = ($position < CultivationSetting::VARIETY_WEEK_STRUCTURES_MIN) ? [40, 46] : [46, 47];
			$this->addCultivation(400 + $position, 7, 30, ['harvestFrom' => 40, 'harvestWeeks' => $harvestWeeks]);
		}

		$cohorts = $this->getCropPlan(['mode' => Cultivation::OPEN_FIELD])['cohorts'];

		$this->assertTrue($cohorts[14]['curve'][24] > 0, 'une voisine porte la courbe lissée sur S24');
		$this->assertTrue(array_sum($cohorts[30]['curve']) > 0, 'la cohorte de S30 reste tracée');
		$this->assertEquals(NULL, $cohorts[30]['delay'], 'S40 rognée, son délai se tait');
		$this->assertEquals(NULL, $cohorts[14]['delay'], 'S24 tue, son délai aussi');
		$this->assertEquals(NULL, $cohorts[48]['delay'], 'S6 tue, au passage de l\'année');
		$this->assertEquals(10, $cohorts[18]['delay'], 'S28 réunit plusieurs structures, S29 vide n\'y change rien');
		$this->assertEquals(10, $cohorts[46]['delay'], 'S4 réunit plusieurs structures, au passage de l\'année');

		$cohorts = $this->getCropPlan()['cohorts'];

		$this->assertTrue($cohorts[14]['curve'][24] > 0, 'S24 passe le rognage');
		$this->assertEquals(10, $cohorts[14]['delay'], 'sans masque, le délai reste');
		$this->assertEquals(10, $cohorts[30]['delay'], 'sans masque, le délai d\'une semaine rognée reste');

	}

	public function testChosenClimateIsMasked(): void {

		$structures = $this->getStructuresOfClimate(Calendar::OCEANIC, 25);

		foreach(array_slice($structures, 0, 24) as $structureId) {
			$this->addCultivation($structureId, 4, 14);
		}

		$this->addCultivation($structures[24], 4, 16);

		$cropPlan = $this->getCropPlan(['climate' => Calendar::OCEANIC]);

		$this->assertFalse($cropPlan['climateFallback']);
		$this->assertEquals(0, $cropPlan['series']['implantation']['counts'][16], 'une semaine à une structure de ce climat');
		$this->assertEquals(1, $this->getCropPlan()['series']['implantation']['counts'][16], 'tous climats, le calendrier reste brut');

	}

	/**
	 * L'itinéraire qui n'est pas celui de l'espèce est un filtre comme un autre : à 10 structures,
	 * il se masque, alors que l'itinéraire majoritaire reste entier.
	 */
	public function testMinorActionIsMasked(): void {

		$this->addStructures(20, 1, 4, 14);
		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 100, 4, 14, ['startAction' => Cultivation::PLANTING, 'seedling' => Cultivation::YOUNG_PLANT]);
		$this->addStructures(1, 200, 4, 16, ['startAction' => Cultivation::PLANTING, 'seedling' => Cultivation::YOUNG_PLANT]);
		$this->addStructures(1, 300, 4, 16);

		$filters = ['action' => Cultivation::PLANTING];

		$this->assertEquals(0, $this->getCropPlan($filters)['series']['implantation']['counts'][16], 'une semaine à une structure de l\'itinéraire minoritaire vaut zéro');
		$this->assertEquals(1, $this->getCropPlan()['series']['implantation']['counts'][16], 'l\'itinéraire majoritaire sans filtre reste entier');

	}

	/**
	 * Les saisies réunies d'une espèce mise en terre (`action` à NULL, comme la conduite la plus pratiquée)
	 * comptent semis direct et plantation ensemble sans réduire le calendrier, se dessinent en plantation,
	 * et ne lisent aucun semis en pépinière.
	 */
	public function testMergedActionsAreCountedTogether(): void {

		$this->addStructures(20, 1, 4, 14);
		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 100, 4, 14, ['startAction' => Cultivation::PLANTING, 'seedling' => Cultivation::YOUNG_PLANT, 'seedlingIndex' => 8]);
		$this->addStructures(1, 200, 4, 16, ['startAction' => Cultivation::PLANTING, 'seedling' => Cultivation::YOUNG_PLANT_BOUGHT]);

		$cropPlan = $this->getCropPlan(['action' => NULL, 'dominant' => ['action' => NULL]]);

		$this->assertEquals(Cultivation::PLANTING, $cropPlan['action']);
		$this->assertEquals(21 + CultivationSetting::VARIETY_STRUCTURES_MIN, $cropPlan['structures'], 'les deux saisies');
		$this->assertEquals(1, $cropPlan['series']['implantation']['counts'][16], 'le calendrier réuni reste brut');
		$this->assertEquals(0, array_sum($cropPlan['series']['seedling']['counts']), 'aucun semis en pépinière');
		$this->assertFalse($cropPlan['hasSeedling']);

	}

	/**
	 * La plantation réunit plant autoproduit et plant acheté, et rien d'autre : une culture plantée
	 * déclarée en semis ne dit pas d'où vient son plant. Seul le plant autoproduit porte un semis.
	 */
	public function testPlantingJoinsBothSeedlings(): void {

		$planting = ['startAction' => Cultivation::PLANTING];

		// Dix-neuf : à vingt, l'élagage de la queue haute écarterait un semis.
		$this->addStructures(19, 300, 4, 14, $planting + ['seedling' => Cultivation::YOUNG_PLANT, 'seedlingIndex' => 8]);
		$this->addStructures(21, 400, 4, 14, $planting + ['seedling' => Cultivation::YOUNG_PLANT_BOUGHT]);
		$this->addStructures(5, 500, 4, 14, $planting + ['seedling' => Cultivation::SOWING]);

		$cropPlan = $this->getCropPlan(['action' => Cultivation::PLANTING]);

		$this->assertEquals(40, $cropPlan['structures'], 'les deux plants, sans la culture semée');
		$this->assertEquals(40, $cropPlan['slots'][0]['structures'], 'un seul créneau pour les deux plants');
		$this->assertEquals(40, $cropPlan['series']['implantation']['counts'][14]);
		$this->assertEquals(19, $cropPlan['series']['seedling']['total'], 'le semis des seules fermes en plant autoproduit');
		$this->assertEquals(19, $cropPlan['series']['seedling']['counts'][8]);
		$this->assertEquals(8, $cropPlan['slots'][0]['seedlingWeek']['median']);

	}

	/**
	 * Une poignée de fermes en plant autoproduit dans un créneau de plant acheté : leur semis se tait
	 * sous le seuil d'un mois de variété dans le créneau, sous celui de l'espèce dans ses courbes.
	 */
	public function testSeedlingOfFewStructuresIsMasked(): void {

		$planting = ['startAction' => Cultivation::PLANTING];

		$this->addStructures(30, 300, 4, 14, $planting + ['seedling' => Cultivation::YOUNG_PLANT_BOUGHT]);
		$this->addStructures(CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN - 1, 400, 4, 14, $planting + ['seedling' => Cultivation::YOUNG_PLANT, 'seedlingIndex' => 8]);

		$cropPlan = $this->getCropPlan(['action' => Cultivation::PLANTING]);

		$this->assertEquals(NULL, $cropPlan['slots'][0]['seedlingWeek'], 'sous le seuil du mois, le créneau n\'a pas de semis');
		$this->assertEquals(0, $cropPlan['slots'][0]['curves']['seedling']['max'], 'ni de relief de pépinière');
		$this->assertSerieSilent($cropPlan['series']['seedling'], 'ni l\'espèce de courbe de pépinière');
		$this->assertFalse($cropPlan['hasSeedling'], 'ni de légende à cliquer');

		$this->addStructures(1, 500, 4, 14, $planting + ['seedling' => Cultivation::YOUNG_PLANT, 'seedlingIndex' => 8]);

		$cropPlan = $this->getCropPlan(['action' => Cultivation::PLANTING]);

		$this->assertEquals(8, $cropPlan['slots'][0]['seedlingWeek']['median'], 'au seuil du mois, le créneau a son semis');
		$this->assertTrue($cropPlan['hasSeedling'], 'et la légende qui le cache');
		$this->assertSerieSilent($cropPlan['series']['seedling'], 'l\'espèce reste sous le sien');

		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN - CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN, 600, 4, 14, $planting + ['seedling' => Cultivation::YOUNG_PLANT, 'seedlingIndex' => 8]);

		$this->assertEquals(CultivationSetting::VARIETY_STRUCTURES_MIN, $this->getCropPlan(['action' => Cultivation::PLANTING])['series']['seedling']['counts'][8], 'au seuil de l\'espèce, sa courbe revient');

	}

	/**
	 * Au nombre de cultures et non de structures, parmi les seules cultures plantées et les deux
	 * origines qu'on peut choisir.
	 */
	public function testDominantTakesTheMostPractisedSeedling(): void {

		$ePlant = new \reference\Plant(['id' => self::PLANT]);
		$planting = ['startAction' => Cultivation::PLANTING];

		$this->assertEquals(['action' => Cultivation::PLANTING, 'seedling' => Cultivation::YOUNG_PLANT], CultivationLib::getDominantByPlant($ePlant), 'une espèce sans culture part sur la plantation en plant autoproduit');

		$this->addStructures(2, 1, 4, 14, $planting + ['seedling' => Cultivation::YOUNG_PLANT]);
		$this->addStructures(2, 10, 4, 14, $planting + ['seedling' => Cultivation::YOUNG_PLANT_BOUGHT]);

		$this->assertEquals(Cultivation::YOUNG_PLANT, CultivationLib::getDominantByPlant($ePlant)['seedling'], 'une égalité va au plant autoproduit');

		$this->addStructures(5, 20, 4, 14, ['startAction' => Cultivation::SOWING, 'seedling' => Cultivation::YOUNG_PLANT_BOUGHT]);
		$this->addStructures(5, 30, 4, 14, $planting + ['seedling' => Cultivation::SOWING]);
		$this->addStructures(5, 40, 4, 14, $planting + ['seedling' => NULL]);

		$this->assertEquals(Cultivation::YOUNG_PLANT, CultivationLib::getDominantByPlant($ePlant)['seedling'], 'une culture semée ou sans origine ne compte pas');

		$this->addStructures(5, 50, 4, 14, $planting + ['seedling' => Cultivation::YOUNG_PLANT_BOUGHT, 'online' => FALSE]);

		$this->assertEquals(Cultivation::YOUNG_PLANT, CultivationLib::getDominantByPlant($ePlant)['seedling'], 'une culture hors ligne ne compte pas');

		for($culture = 0; $culture < 2; $culture++) {
			$this->addCultivation(10, 4, 14, $planting + ['seedling' => Cultivation::YOUNG_PLANT_BOUGHT]);
		}

		$this->assertEquals(Cultivation::YOUNG_PLANT_BOUGHT, CultivationLib::getDominantByPlant($ePlant)['seedling'], 'plus de cultures achetées sur moins de structures');

	}

	public function testDominantTakesTheMostPractisedAction(): void {

		$ePlant = new \reference\Plant(['id' => self::PLANT]);

		$this->addStructures(2, 1, 4, 14);
		$this->addStructures(2, 10, 4, 14, ['startAction' => Cultivation::PLANTING, 'seedling' => Cultivation::YOUNG_PLANT]);

		$this->assertEquals(Cultivation::PLANTING, CultivationLib::getDominantByPlant($ePlant)['action'], 'une égalité va à la plantation');

		$this->addStructures(1, 20, 4, 14);

		$this->assertEquals(Cultivation::SOWING, CultivationLib::getDominantByPlant($ePlant)['action'], 'le semis direct majoritaire');

	}

	public function testMonthUnderTheThresholdWeighsNothing(): void {

		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 1, 4, 14);
		$this->addStructures(CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN - 1, 100, 6, 23);
		$this->addStructures(CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN, 200, 8, 32);

		$cropPlan = $this->getCropPlan(['mode' => Cultivation::OPEN_FIELD]);

		$this->assertEquals(0, $cropPlan['series']['implantation']['counts'][23], 'un mois sous le seuil se tait');
		$this->assertEquals(0.0, $cropPlan['series']['implantation']['curve'][23], 'et ne se trace pas');
		$this->assertEquals(0.0, $cropPlan['series']['harvest']['curve'][33], 'ni à la récolte');
		$this->assertEquals(CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN, $cropPlan['series']['implantation']['counts'][32], 'un mois au seuil se trace');

	}

	public function testWeekOfOneStructureIsMasked(): void {

		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 1, 4, 14);
		$this->addStructures(1, 100, 4, 16, ['harvestFrom' => 22, 'harvestWeeks' => [22, 23]]);
		$this->addStructures(CultivationSetting::VARIETY_WEEK_STRUCTURES_MIN, 200, 4, 17);

		$cropPlan = $this->getCropPlan(['altitude' => '0-400']);

		$this->assertEquals(0, $cropPlan['series']['implantation']['counts'][16], 'une semaine à une structure vaut zéro');
		$this->assertEquals(0, $cropPlan['series']['harvest']['counts'][22], 'sa récolte aussi, là où elle récolte seule');
		$this->assertEquals(CultivationSetting::VARIETY_WEEK_STRUCTURES_MIN, $cropPlan['series']['implantation']['counts'][17], 'une semaine au seuil se trace');

	}

	/**
	 * L'effectif de la bande est celui de la tête de page : sinon l'écart entre les deux dit combien
	 * de cultures portent les semaines tues.
	 */
	public function testImplantationTotalDoesNotTellWhatIsMasked(): void {

		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 1, 4, 14);
		$this->addStructures(1, 100, 4, 16);

		$cropPlan = $this->getCropPlan(['mode' => Cultivation::OPEN_FIELD]);

		$this->assertEquals($cropPlan['cultivations'], $cropPlan['series']['implantation']['total']);

	}

	public function testHarvestNeedsDatedStructures(): void {

		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 1, 4, 14, ['harvestPeriod' => Cultivation::MONTH]);
		$this->addStructures(CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN - 1, 100, 4, 14);

		$cropPlan = $this->getCropPlan(['mode' => Cultivation::OPEN_FIELD]);

		$this->assertSerieSilent($cropPlan['series']['harvest'], 'une récolte datée par trop peu de structures');
		$this->assertEquals(0, $cropPlan['series']['harvest']['total'], 'et sans effectif');

		$this->addStructures(1, 200, 4, 14);

		$cropPlan = $this->getCropPlan(['mode' => Cultivation::OPEN_FIELD]);

		$this->assertTrue($cropPlan['series']['harvest']['max'] > 0, 'au seuil, la récolte se trace');
		$this->assertEquals(CultivationSetting::VARIETY_STRUCTURES_MIN + CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN, $cropPlan['series']['harvest']['total'], 'les cultures déclarées au mois comptent dans l\'effectif');

	}

	public function testSlotsKeepTheirReliefUnderAFilter(): void {

		$this->addStructures(20, 1, 4, 14);

		foreach([['mode' => Cultivation::OPEN_FIELD], ['altitude' => '0-400']] as $filters) {

			$cropPlan = $this->getCropPlan($filters);

			$this->assertEquals(4, $cropPlan['slots'][0]['month'], 'le mois');
			$this->assertTrue($cropPlan['slots'][0]['curves']['implantation']['max'] > 0, 'le relief du créneau');

		}

	}

	/**
	 * Le créneau de l'espèce porte son nombre de cultures, que la vue experte écrit dans les courbes quand sa ligne
	 * désigne sa cohorte (`CommunityUi::getChartRow()`).
	 */
	public function testSlotCarriesItsCultivationCount(): void {

		$this->addStructures(20, 1, 4, 14);

		$cropPlan = $this->getCropPlan();

		if($this->assertDecorPresent(count($cropPlan['slots']) === 1, 'un créneau d\'avril') === FALSE) {
			return;
		}

		$this->assertEquals(20, $cropPlan['slots'][0]['cultivations'], 'une culture par structure');

	}

	/**
	 * Le calendrier de l'espèce a un créneau par semaine d'implantation aux seuils d'un mois de l'espèce, part de
	 * l'échantillon comprise, et ce créneau ne porte ni cultures, ni variétés, ni part sous abri : le mois moins ses
	 * semaines rendrait ceux d'une semaine tue.
	 */
	public function testWeekSlotFollowsTheSlotThresholds(): void {

		$this->addStructures(CultivationSetting::SLOT_STRUCTURES_MIN, 1, 4, 14);
		$this->addStructures(CultivationSetting::SLOT_STRUCTURES_MIN - 1, 100, 4, 15);
		$this->addStructures(CultivationSetting::SLOT_STRUCTURES_MIN, 200, 4, 16, ['mode' => Cultivation::GREENHOUSE]);

		$calendar = $this->getCropPlan()['calendar'];

		if($this->assertDecorPresent(CultivationProjectionLib::getMonth(14) === 4 and CultivationProjectionLib::getMonth(16) === 4, 'les semaines 14 à 16 en avril') === FALSE) {
			return;
		}

		$this->assertEquals([4], array_column($calendar['slots'], 'month'), 'le mois d\'avril');
		$this->assertEquals([14, 16], array_column($calendar['weeks'], 'week'), 'la semaine sous le seuil d\'un créneau n\'a pas le sien');
		$this->assertEquals([4, 4], array_column($calendar['weeks'], 'month'), 'chaque semaine dans la colonne de son mois');
		$this->assertEquals(CultivationSetting::SLOT_STRUCTURES_MIN, $calendar['weeks'][0]['structures']);

		foreach($calendar['weeks'] as $slot) {
			$this->assertEquals([], array_intersect(['cultivations', 'varieties', 'greenhouse'], array_keys($slot)), 's'.$slot['week'].' : ni cultures, ni variétés, ni part sous abri');
		}

		$this->assertTrue(in_array(15, $calendar['weeksByMonth'][4], TRUE), 'la semaine sans créneau reste dans sa colonne, pour s\'y rabattre sur son mois');

	}

	/**
	 * Une semaine à cheval sur deux mois peut réunir assez de structures pour sa cohorte alors que
	 * chacun de ses mois se tait : la cohorte montrerait ce que la courbe retire.
	 */
	public function testCohortFollowsTheCalendar(): void {

		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN, 1, 7, 28);
		$this->addStructures(3, 100, 3, 14);
		$this->addStructures(3, 200, 4, 14);

		$cohorts = $this->getCropPlan()['cohorts'];

		$this->assertEquals(CultivationCropPlanLib::COHORT_SHOWN, $cohorts[14]['status'], 'sans filtre, la cohorte réunit assez de structures');
		$this->assertEquals(CultivationCropPlanLib::COHORT_EMPTY, $cohorts[20]['status'], 'et une semaine vide le dit');

		$cohorts = $this->getCropPlan(['mode' => Cultivation::OPEN_FIELD])['cohorts'];

		$this->assertEquals(['status' => CultivationCropPlanLib::COHORT_FEW], $cohorts[14], 'sous un filtre, elle se tait avec ses mois');
		$this->assertEquals(CultivationCropPlanLib::COHORT_SHOWN, $cohorts[28]['status'], 'une semaine tracée garde sa cohorte');
		$this->assertEquals(['status' => CultivationCropPlanLib::COHORT_FEW], $cohorts[20], 'une semaine vide dit la même phrase qu\'une semaine tue');

	}

	/**
	 * Sans filtre : le plancher d'échantillon vaut aussi, une espèce peu cultivée ou une
	 * conduite peu pratiquée ne montrant sinon que quelques structures. Au-dessus du plancher, la
	 * courbe de l'espèce reste entière, semaine à une structure comprise.
	 */
	public function testSpeciesWithoutFilter(): void {

		$this->addCultivation(1, 4, 14);
		$this->addCultivation(1, 5, 19);

		$this->assertCalendarSilent($this->getCropPlan(), 'une espèce à une seule structure');

		$this->addStructures(CultivationSetting::VARIETY_STRUCTURES_MIN - 2, 2, 4, 14);

		$this->assertCalendarSilent($this->getCropPlan(), 'une espèce sous le plancher');

		$this->addStructures(1, 100, 4, 16);

		$cropPlan = $this->getCropPlan();

		$this->assertEquals(CultivationSetting::VARIETY_STRUCTURES_MIN, $cropPlan['structures'], 'au plancher');
		$this->assertEquals(1, $cropPlan['series']['implantation']['counts'][16], 'la courbe de l\'espèce garde ses semaines à une structure');
		$this->assertEquals(1, $cropPlan['series']['implantation']['counts'][19], 'et ses mois sous le seuil');

	}

	public function testSeedlingWithoutSlotHasNoLegend(): void {

		$this->addStructures(2, 1, 4, 14, ['startAction' => Cultivation::PLANTING, 'seedling' => Cultivation::YOUNG_PLANT, 'seedlingIndex' => 8]);

		$cropPlan = $this->getCropPlan(['action' => Cultivation::PLANTING]);

		$this->assertFalse($cropPlan['hasSeedling'], 'aucun créneau ne trace le semis, la légende ne cacherait rien');
		$this->assertSerieSilent($cropPlan['series']['seedling'], 'sans semaine');

	}

}
