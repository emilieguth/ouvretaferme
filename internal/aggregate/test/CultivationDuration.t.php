<?php
namespace aggregate;

/**
 * Les durées estimées d'une culture : pépinière, croissance jusqu'à la première récolte, récolte,
 * semaine d'implantation par semaine d'implantation, dans le lieu demandé.
 *
 * Trois contrats. Une durée ne se donne jamais sous SLOT_STRUCTURES_MIN structures qui portent
 * l'étape dans le mois : en deçà, l'échantillon perd son palier d'altitude, puis son climat, puis la
 * durée reste vide, sans rien inventer. La récolte vient du réalisé dès que assez de structures l'ont
 * saisi, et le délai jusqu'à la première récolte de la même source. Le mois voisin pèse par ses
 * cultures, et la semaine suit d'un mois à l'autre sans traverser un changement d'échantillon ni de
 * source.
 *
 * Aucune base, sauf pour testTimingsInPlace() et testSeedlingFilter() : les cultures sont posées à la main sous la
 * forme que rend getTimings(), annotées comme CultivationCropPlanLib::getTimingsInPlace() le fait. Ces deux-là lisent
 * les laitues de l'agrégat, que la projection de nuit remplit et que la copie publique reçoit vide : elles s'y
 * sèment dans la transaction (`seedLettuces()`).
 *
 * Lancement : dev/test package=aggregate file=CultivationDuration
 */
class CultivationDurationTest extends \dev\TransactionTest {

	const PLACE_ALL = ['climate' => NULL, 'altitude' => NULL, 'mode' => NULL];

	private int $seriesCultivationId = 0;

	protected function getTransactionModel(): \ModuleModel {
		return Cultivation::model();
	}

	/**
	 * Quatre laitues plantées sur des structures du décor, une par mode et par origine du plant, que les deux tests de
	 * lecture en base distinguent. Le décor écrit la table directement : une ligne de l'agrégat n'a pas de chemin
	 * d'écriture du produit hors de la projection, donc pas de build() qui l'aurait vérifiée.
	 */
	private function seedLettuces(\reference\Plant $ePlant): void {

		$lettuces = [
			[\structure\FixtureLib::F1, \series\Series::OPEN_FIELD, \series\Cultivation::YOUNG_PLANT],
			[\structure\FixtureLib::F6, \series\Series::GREENHOUSE, \series\Cultivation::YOUNG_PLANT],
			[\structure\FixtureLib::F7, \series\Series::OPEN_FIELD, \series\Cultivation::YOUNG_PLANT_BOUGHT],
			[\structure\FixtureLib::F8, \series\Series::MIX, \series\Cultivation::YOUNG_PLANT_BOUGHT],
		];

		foreach($lettuces as [$structureId, $mode, $seedling]) {

			$eCultivation = new Cultivation([
				'plant' => $ePlant,
				'seriesCultivation' => 1,
				'structure' => new \structure\Structure(['id' => $structureId]),
				'season' => 2026,
				'startAction' => \series\Cultivation::PLANTING,
				'seedling' => $seedling,
				'mode' => $mode,
				'use' => \series\Series::BED,
				'startWeek' => 15,
				'month' => 4,
				'seedlingIndex' => 10,
				'harvestPeriod' => \series\Cultivation::WEEK,
				'harvestWeeks' => [22, 23],
				'structureSeries' => CultivationSetting::STRUCTURE_SERIES_MIN + 1,
				'online' => TRUE,
			]);

			Cultivation::model()->insert($eCultivation);

		}

	}

	private function invoke(string $method, mixed ...$arguments): mixed {
		return new \ReflectionMethod(CultivationDurationLib::class, $method)->invoke(NULL, ...$arguments);
	}

	/**
	 * Une culture par structure, de `$firstStructureId` à `$firstStructureId + $number - 1`.
	 */
	private function getTimings(int $number, int $month, array $values, int $firstStructureId = 1): array {

		$timings = [];

		for($structureId = $firstStructureId; $structureId < $firstStructureId + $number; $structureId++) {

			$timings[] = $values + [
				'structureId' => $structureId,
				'seriesCultivationId' => ++$this->seriesCultivationId,
				'month' => $month,
				'seedlingGap' => NULL,
				'delay' => NULL,
				'duration' => NULL,
				'delayDone' => NULL,
				'durationDone' => NULL,
				'climate' => Calendar::OCEANIC,
				'altitudeStep' => '0-400',
			];

		}

		return $timings;

	}

	/** La semaine au centre d'un mois, où rien ne s'interpole. */
	private function getCenterWeek(int $month): int {

		$centers = $this->invoke('getMonthCenters');

		return (int)floor($centers[$month]);

	}

	private function getStep(array $timings, int $month, string $property): ?int {
		return $this->invoke('getStep', $timings, $month, $property);
	}

	/**
	 * Le mois voisin pèse par ses cultures, chacune au bord du noyau. Un voisin de 20 cultures pèse
	 * 15 contre 20 au mois central de 10 : le centre l'emporte. À 30 cultures, il pèse 22,5 et
	 * l'emporte. Sans noyau, les deux cas rendraient la valeur du voisin ; sans voisins, celle du centre.
	 */
	public function testNeighbourWeighsByItsCultivations(): void {

		$timings = [
			...$this->getTimings(10, 4, ['delay' => 6]),
			...$this->getTimings(20, 5, ['delay' => 10], 101),
		];

		$this->assertEquals(6, $this->getStep($timings, 4, 'delay'), 'le mois central de 10 cultures l\'emporte sur un voisin de 20');

		$timings = [
			...$this->getTimings(10, 4, ['delay' => 6]),
			...$this->getTimings(30, 5, ['delay' => 10], 101),
		];

		$this->assertEquals(10, $this->getStep($timings, 4, 'delay'), 'un voisin de 30 cultures l\'emporte sur un mois central de 10');

	}

	/**
	 * Un voisin vide ne pèse rien, et décembre et janvier sont voisins.
	 */
	public function testEmptyNeighbourAndYearWrap(): void {

		$timings = [
			...$this->getTimings(10, 12, ['delay' => 6]),
			...$this->getTimings(20, 1, ['delay' => 10], 101),
		];

		$this->assertEquals(6, $this->getStep($timings, 12, 'delay'), 'novembre vide ne pèse rien, janvier pèse 15 contre 20');
		$this->assertEquals(10, $this->getStep($timings, 1, 'delay'), 'janvier de 20 cultures l\'emporte sur décembre de 10');

		$timings = [
			...$this->getTimings(30, 12, ['delay' => 2]),
			...$this->getTimings(10, 1, ['delay' => 8], 101),
		];

		$this->assertEquals(2, $this->getStep($timings, 1, 'delay'), 'décembre de 30 cultures pèse sur janvier, par-dessus l\'année');

	}

	/**
	 * Dix structures, pas dix cultures : neuf structures dont l'une a deux cultures ne suffisent pas.
	 */
	public function testThresholdCountsStructures(): void {

		$timings = $this->getTimings(9, 4, ['delay' => 6]);

		$this->assertEquals(NULL, $this->getStep($timings, 4, 'delay'), 'neuf structures');

		$timings[] = ['seriesCultivationId' => ++$this->seriesCultivationId] + $timings[0];

		$this->assertEquals(NULL, $this->getStep($timings, 4, 'delay'), 'neuf structures, dix cultures');

		$timings = [...$timings, ...$this->getTimings(1, 4, ['delay' => 6], 50)];

		$this->assertEquals(6, $this->getStep($timings, 4, 'delay'), 'dix structures');

	}

	/**
	 * Le palier se relâche avant le climat, et un mois qui n'a assez de structures nulle part reste vide.
	 */
	public function testFallbackAltitudeThenClimate(): void {

		$place = ['climate' => Calendar::OCEANIC, 'altitude' => '0-400', 'mode' => NULL];

		$timings = [
			// Avril : 5 structures du lieu, 5 du même climat plus haut.
			...$this->getTimings(5, 4, ['delay' => 6, 'duration' => 3]),
			...$this->getTimings(5, 4, ['delay' => 6, 'duration' => 3, 'altitudeStep' => '700-1000'], 11),
			// Juillet : 5 structures du lieu, 5 d'un autre climat.
			...$this->getTimings(5, 7, ['delay' => 8, 'duration' => 4], 21),
			...$this->getTimings(5, 7, ['delay' => 8, 'duration' => 4, 'climate' => Calendar::CONTINENTAL], 31),
			// Octobre : 10 structures du lieu.
			...$this->getTimings(10, 10, ['delay' => 9, 'duration' => 5], 41),
			// Décembre : 9 structures en tout.
			...$this->getTimings(9, 12, ['delay' => 9, 'duration' => 5], 61),
		];

		$weeks = CultivationDurationLib::getWeeks($timings, $place);

		$april = $weeks[$this->getCenterWeek(4)];
		$this->assertEquals([6, 3, CultivationDurationLib::FALLBACK_ALTITUDE, 10], [$april['growth'], $april['harvest'], $april['fallback']['harvest'], $april['structures']['harvest']], 'avril perd son palier, et compte les 10 structures de l\'échantillon sans palier, pas les 5 du lieu');

		$july = $weeks[$this->getCenterWeek(7)];
		$this->assertEquals([8, 4, CultivationDurationLib::FALLBACK_CLIMATE, 10], [$july['growth'], $july['harvest'], $july['fallback']['harvest'], $july['structures']['harvest']], 'juillet perd palier et climat, et compte les 10 structures de tous les climats');

		$october = $weeks[$this->getCenterWeek(10)];
		$this->assertEquals([9, 5, NULL, CultivationDurationLib::HARVEST_EXPECTED], [$october['growth'], $october['harvest'], $october['fallback']['harvest'], $october['harvestSource']], 'octobre tient dans le lieu');

		$december = $weeks[$this->getCenterWeek(12)];
		$this->assertEquals([NULL, NULL, NULL, NULL, 0], [$december['growth'], $december['harvest'], $december['fallback']['harvest'], $december['harvestSource'], $december['structures']['harvest']], 'décembre n\'a que 9 structures, même sans palier ni climat : aucune durée, aucun effectif');

	}

	/**
	 * Le réalisé dès 10 structures qui l'ont saisi, sinon le prévisionnel, délai et durée de la même source.
	 */
	public function testHarvestSource(): void {

		$timings = [
			...$this->getTimings(9, 4, ['delay' => 6, 'duration' => 8, 'delayDone' => 7, 'durationDone' => 4]),
			...$this->getTimings(1, 4, ['delay' => 6, 'duration' => 8], 10),
		];

		$april = CultivationDurationLib::getWeeks($timings, self::PLACE_ALL)[$this->getCenterWeek(4)];
		$this->assertEquals([6, 8, CultivationDurationLib::HARVEST_EXPECTED], [$april['growth'], $april['harvest'], $april['harvestSource']], 'neuf structures au réalisé : prévisionnel');

		$timings = [...$timings, ...$this->getTimings(1, 4, ['delay' => 6, 'duration' => 8, 'delayDone' => 7, 'durationDone' => 4], 20)];

		$april = CultivationDurationLib::getWeeks($timings, self::PLACE_ALL)[$this->getCenterWeek(4)];
		$this->assertEquals([7, 4, CultivationDurationLib::HARVEST_DONE], [$april['growth'], $april['harvest'], $april['harvestSource']], 'dix structures au réalisé : réalisé, délai compris');

		// Le délai réalisé passe le seuil, sa récolte non : tout vient du prévisionnel.
		$timings[array_key_last($timings)]['durationDone'] = NULL;

		$april = CultivationDurationLib::getWeeks($timings, self::PLACE_ALL)[$this->getCenterWeek(4)];
		$this->assertEquals([6, 8, CultivationDurationLib::HARVEST_EXPECTED], [$april['growth'], $april['harvest'], $april['harvestSource']], 'récolte réalisée sous le seuil : délai et récolte du prévisionnel');

		// Le prévisionnel du lieu passe avant le réalisé d'un échantillon de repli : 10 structures du lieu au
		// prévisionnel seul, 10 plus haut qui ont saisi leur récolte.
		$timings = [
			...$this->getTimings(10, 4, ['delay' => 6, 'duration' => 8]),
			...$this->getTimings(10, 4, ['delay' => 6, 'duration' => 8, 'delayDone' => 7, 'durationDone' => 4, 'altitudeStep' => '700-1000'], 11),
		];

		$april = CultivationDurationLib::getWeeks($timings, ['climate' => Calendar::OCEANIC, 'altitude' => '0-400', 'mode' => NULL])[$this->getCenterWeek(4)];
		$this->assertEquals([6, 8, CultivationDurationLib::HARVEST_EXPECTED, NULL], [$april['growth'], $april['harvest'], $april['harvestSource'], $april['fallback']['harvest']], 'prévisionnel du lieu avant le réalisé sans palier');

	}

	/**
	 * La pépinière se juge sur les structures qui la portent, pas sur celles du mois.
	 */
	public function testSeedlingThresholdIsItsOwn(): void {

		$timings = [
			...$this->getTimings(9, 4, ['seedlingGap' => 5, 'delay' => 6, 'duration' => 3]),
			...$this->getTimings(21, 4, ['delay' => 6, 'duration' => 3], 10),
		];

		$april = CultivationDurationLib::getWeeks($timings, self::PLACE_ALL)[$this->getCenterWeek(4)];

		// 29 et non 30 : l'élagage haut écarte une culture sur 30, et l'effectif compte celles que le seuil compte.
		$this->assertEquals([NULL, 6, 0, 29], [$april['seedling'], $april['growth'], $april['structures']['seedling'], $april['structures']['harvest']], '9 structures en pépinière sur 30');

		$timings = [...$timings, ...$this->getTimings(1, 4, ['seedlingGap' => 5, 'delay' => 6, 'duration' => 3], 50)];

		$april = CultivationDurationLib::getWeeks($timings, self::PLACE_ALL)[$this->getCenterWeek(4)];
		$this->assertEquals([5, 10], [$april['seedling'], $april['structures']['seedling']], '10 structures en pépinière : sa durée et son effectif');

	}

	/**
	 * L'effectif de la récolte compte les structures que ni l'élagage du délai ni celui de la durée n'ont
	 * écartées. Sur 20 cultures, chaque élagage en écarte une, et pas la même.
	 */
	public function testHarvestStructuresAfterBothCeilings(): void {

		$timings = [
			...$this->getTimings(18, 4, ['delay' => 6, 'duration' => 3]),
			...$this->getTimings(1, 4, ['delay' => 20, 'duration' => 3], 31),
			...$this->getTimings(1, 4, ['delay' => 6, 'duration' => 20], 32),
		];

		$april = CultivationDurationLib::getWeeks($timings, self::PLACE_ALL)[$this->getCenterWeek(4)];
		$this->assertEquals([6, 3, 18], [$april['growth'], $april['harvest'], $april['structures']['harvest']], '18 structures portent le délai et la durée gardés, et non 19');

	}

	/**
	 * Le seuil de la récolte se juge sur son effectif commun. Dans le lieu, 10 structures de deux
	 * cultures : la structure 1 voit l'une écartée par l'élagage du délai, l'autre par celui de la
	 * durée. Chaque propriété seule réunit 10 structures, les deux ensemble 9 : la récolte passe au
	 * repli, ou reste vide quand il n'y en a pas.
	 */
	public function testHarvestThresholdOnCommonStructures(): void {

		$place = ['climate' => Calendar::OCEANIC, 'altitude' => NULL, 'mode' => NULL];

		$timings = [
			...$this->getTimings(1, 4, ['delay' => 20, 'duration' => 3]),
			...$this->getTimings(1, 4, ['delay' => 6, 'duration' => 20]),
			...$this->getTimings(9, 4, ['delay' => 6, 'duration' => 3], 2),
			...$this->getTimings(9, 4, ['delay' => 6, 'duration' => 3], 2),
		];

		$april = CultivationDurationLib::getWeeks($timings, $place)[$this->getCenterWeek(4)];
		$this->assertEquals([NULL, NULL, 0], [$april['growth'], $april['harvest'], $april['structures']['harvest']], '9 structures gardent le délai et la durée : aucune récolte, même si chacun seul en réunit 10');

		$timings = [...$timings, ...$this->getTimings(10, 4, ['delay' => 6, 'duration' => 3, 'climate' => Calendar::CONTINENTAL], 11)];

		$april = CultivationDurationLib::getWeeks($timings, $place)[$this->getCenterWeek(4)];
		$this->assertEquals([6, 3, CultivationDurationLib::FALLBACK_CLIMATE, 19], [$april['growth'], $april['harvest'], $april['fallback']['harvest'], $april['structures']['harvest']], 'la récolte passe au repli du climat, qui réunit 19 structures');

		// Le même partage sur le réalisé, avec un prévisionnel entier : la source suivante passe avant le repli.
		$timings = [
			...$this->getTimings(1, 4, ['delayDone' => 20, 'durationDone' => 3, 'delay' => 6, 'duration' => 3]),
			...$this->getTimings(1, 4, ['delayDone' => 6, 'durationDone' => 20, 'delay' => 6, 'duration' => 3]),
			...$this->getTimings(9, 4, ['delayDone' => 6, 'durationDone' => 3, 'delay' => 6, 'duration' => 3], 2),
			...$this->getTimings(9, 4, ['delayDone' => 6, 'durationDone' => 3, 'delay' => 6, 'duration' => 3], 2),
			...$this->getTimings(10, 4, ['delayDone' => 6, 'durationDone' => 3, 'delay' => 6, 'duration' => 3, 'climate' => Calendar::CONTINENTAL], 11),
		];

		$april = CultivationDurationLib::getWeeks($timings, $place)[$this->getCenterWeek(4)];
		$this->assertEquals([CultivationDurationLib::HARVEST_EXPECTED, NULL, 10], [$april['harvestSource'], $april['fallback']['harvest'], $april['structures']['harvest']], '9 structures au réalisé commun : le prévisionnel du lieu, avant le réalisé du repli');

	}

	/**
	 * La semaine suit d'un mois à l'autre, sauf quand l'un des deux est vide ou que la source change.
	 */
	public function testInterpolation(): void {

		// La dernière semaine d'avril, après son centre.
		$week = max(array_filter(range(1, 52), fn(int $week) => CultivationProjectionLib::getMonth($week) === 4));

		$timings = [
			...$this->getTimings(10, 4, ['delay' => 4, 'duration' => 3]),
			...$this->getTimings(10, 5, ['delay' => 12, 'duration' => 3], 11),
		];

		$growth = CultivationDurationLib::getWeeks($timings, self::PLACE_ALL)[$week]['growth'];
		$this->assertTrue($growth > CultivationDurationLib::getWeeks($timings, self::PLACE_ALL)[$this->getCenterWeek(4)]['growth'] and $growth < 12, 'entre le centre d\'avril et celui de mai, la croissance est entre les deux');

		$timings = [
			...$this->getTimings(10, 4, ['delay' => 4, 'duration' => 3]),
			...$this->getTimings(10, 5, ['delay' => 12, 'duration' => 3, 'delayDone' => 12, 'durationDone' => 3], 11),
		];

		$weeks = CultivationDurationLib::getWeeks($timings, self::PLACE_ALL);
		$this->assertEquals([CultivationDurationLib::HARVEST_EXPECTED, CultivationDurationLib::HARVEST_DONE], [$weeks[$week]['harvestSource'], $weeks[$this->getCenterWeek(5)]['harvestSource']], 'avril au prévisionnel, mai au réalisé');
		$this->assertEquals($weeks[$this->getCenterWeek(4)]['growth'], $weeks[$week]['growth'], 'la semaine garde la valeur d\'avril quand la source change');

		$timings = $this->getTimings(10, 4, ['delay' => 4, 'duration' => 3]);

		$weeks = CultivationDurationLib::getWeeks($timings, self::PLACE_ALL);
		$this->assertEquals(4, $weeks[$week]['growth'], 'mai vide : la semaine garde la valeur d\'avril');

	}

	/**
	 * Rien à lire, rien d'inventé.
	 */
	public function testNothingInvented(): void {

		$weeks = CultivationDurationLib::getWeeks([], ['climate' => Calendar::OCEANIC, 'altitude' => '0-400', 'mode' => NULL]);

		$this->assertEquals(52, count($weeks));

		foreach($weeks as $week => $duration) {

			if($duration !== ['seedling' => NULL, 'growth' => NULL, 'harvest' => NULL, 'structures' => ['seedling' => 0, 'harvest' => 0], 'fallback' => ['seedling' => NULL, 'harvest' => NULL], 'harvestSource' => NULL]) {
				$this->assertTrue(FALSE, 'la semaine '.$week.' porte une durée sans aucune culture');
				return;
			}

		}

		$this->assertPass();

	}

	/**
	 * Ce que getTimings() tire du réalisé : écarté avant l'implantation, jamais de pépinière en semis direct.
	 */
	public function testTimingsDone(): void {

		$getCultivation = fn(array $values) => new Cultivation($values + [
			'id' => 1,
			'seriesCultivation' => 1,
			'structure' => new \structure\Structure(['id' => 1]),
			'month' => 4,
			'startWeek' => 15,
			'startAction' => \series\Cultivation::PLANTING,
			'mode' => \series\Series::OPEN_FIELD,
			'altitude' => NULL,
			'seedlingIndex' => 10,
			'harvestPeriod' => \series\Cultivation::WEEK,
			'harvestWeeks' => [22],
			'harvestFrom' => 22,
			'harvestTo' => 24,
			'harvestCount' => 3,
			'harvestDoneFrom' => 23,
			'harvestDoneCount' => 2,
		]);

		$getTimings = fn(Cultivation $eCultivation, string $action) => new \ReflectionMethod(CultivationCropPlanLib::class, 'getTimings')->invoke(NULL, new \Collection([$eCultivation]), $action)[0];

		$timing = $getTimings($getCultivation([]), \series\Cultivation::PLANTING);
		$this->assertEquals([5, 7, 3, 8, 2], [$timing['seedlingGap'], $timing['delay'], $timing['duration'], $timing['delayDone'], $timing['durationDone']], 'plantation : pépinière, prévisionnel et réalisé');

		$timing = $getTimings($getCultivation(['harvestDoneFrom' => 14]), \series\Cultivation::PLANTING);
		$this->assertEquals([NULL, NULL, 7], [$timing['delayDone'], $timing['durationDone'], $timing['delay']], 'un réalisé avant l\'implantation est écarté, le prévisionnel reste');

		$timing = $getTimings($getCultivation(['startAction' => \series\Cultivation::SOWING]), \series\Cultivation::SOWING);
		$this->assertEquals(NULL, $timing['seedlingGap'], 'un semis direct n\'a pas de pépinière');

	}

	/**
	 * L'entrée lue en base : le mode filtre les cultures, le climat et le palier sont ceux de chaque
	 * structure. Sur la laitue en plantation, cultivée sous abri et en plein champ.
	 */
	public function testTimingsInPlace(): void {

		$ePlant = \plant\CommunityLib::getPlantByFqn('laitue');

		if($this->assertDecorPresent($ePlant->notEmpty(), 'la laitue au référentiel') === FALSE) {
			return;
		}

		$this->seedLettuces($ePlant);

		$getTimingsInPlace = fn(?string $mode) => new \ReflectionMethod(CultivationCropPlanLib::class, 'getTimingsInPlace')->invoke(NULL, $ePlant, \series\Cultivation::PLANTING, $mode);

		$timingsAll = $getTimingsInPlace(NULL);

		if($this->assertDecorPresent(in_array(\series\Series::OPEN_FIELD, array_column($timingsAll, 'mode'), TRUE), 'une laitue plantée en plein champ') === FALSE) {
			return;
		}

		$timingsGreenhouse = $getTimingsInPlace(\series\Series::GREENHOUSE);

		$this->assertEquals(
			[],
			array_values(array_diff(array_column($timingsGreenhouse, 'mode'), [\series\Series::GREENHOUSE, \series\Series::MIX])),
			'sous abri, seules les cultures sous abri ou mixtes restent'
		);
		$this->assertTrue(count($timingsGreenhouse) < count($timingsAll), 'le plein champ est écarté');

		$climates = CalendarLib::getClimateByStructures(array_values(array_unique(array_column($timingsAll, 'structureId'))));

		foreach($timingsAll as $timing) {

			if(
				$timing['climate'] !== ($climates[$timing['structureId']] ?? NULL) or
				$timing['altitudeStep'] !== CultivationCropPlanLib::getAltitude($timing['altitude'])
			) {
				$this->assertFail('la culture '.$timing['seriesCultivationId'].' ne porte pas le climat ou le palier de sa structure');
				return;
			}

		}

		$this->assertPass();

	}

	public function testAltitudeStep(): void {

		$this->assertEquals(
			[NULL, '0-400', '400-700', '400-700', '1000-plus'],
			array_map(CultivationCropPlanLib::getAltitude(...), [NULL, 0, 400, 699, 1200])
		);

	}

	/**
	 * Une origine du plant demandée ne lit que les plantations de cette origine, et les deux réunies
	 * redonnent la plantation sans filtre. Sur la laitue, plantée en plant autoproduit et en plant acheté.
	 */
	public function testSeedlingFilter(): void {

		$ePlant = \plant\CommunityLib::getPlantByFqn('laitue');

		if($this->assertDecorPresent($ePlant->notEmpty(), 'la laitue au référentiel') === FALSE) {
			return;
		}

		$this->seedLettuces($ePlant);

		$all = CultivationLib::getByPlant($ePlant, \series\Cultivation::PLANTING)->getIds();
		$young = CultivationLib::getByPlant($ePlant, \series\Cultivation::PLANTING, \series\Cultivation::YOUNG_PLANT)->getIds();
		$bought = CultivationLib::getByPlant($ePlant, \series\Cultivation::PLANTING, \series\Cultivation::YOUNG_PLANT_BOUGHT)->getIds();

		if($this->assertDecorPresent($young !== [] and $bought !== [], 'une laitue plantée de chaque origine') === FALSE) {
			return;
		}

		sort($all);
		$union = [...$young, ...$bought];
		sort($union);

		$this->assertEquals($all, $union);
		$this->assertEquals([], array_values(array_intersect($young, $bought)));

	}

}
?>
