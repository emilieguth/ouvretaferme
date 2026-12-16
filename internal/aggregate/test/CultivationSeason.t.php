<?php
namespace aggregate;
/**
 * La saison de chaque mois d'implantation que la frise du formulaire de série dessine au-dessus du rail
 * (CultivationCropPlanLib::getSeasons()), lue par getDurationsAndSeasonsByPlaces() comme le formulaire la lit.
 *
 * Trois contrats. Un mois sous SLOT_STRUCTURES_MIN fermes ne dit rien de lui, ni sa part ni son nombre : il est hors
 * saison. Au-dessus, il est sous abri quand au moins SEASON_GREENHOUSE_SHARE_MIN % de ses cultures le sont, le mixte
 * pour moitié, et la part se compte en cultures, quel que soit le mode de la série. Un lieu strict ne lit que son
 * échantillon, le lieu de la structure se replie mois par mois comme ses durées.
 *
 * Le décor écrit la table agrégée dans la transaction de chaque méthode, sur une espèce et des structures hors du
 * référentiel, comme CultivationMonth.t.php : une ligne de l'agrégat n'a pas d'autre chemin d'écriture que la
 * projection, qui ne pose pas ces valeurs ensemble.
 *
 * Lancement : dev/test package=aggregate file=CultivationSeason
 */
class CultivationSeasonTest extends \dev\TransactionTest {

	// Hors du référentiel, pour ne se mêler à aucune ligne de la copie de production.
	private const PLANT = 90000011;
	private const STRUCTURE_FIRST = 90000000;

	private int $seriesCultivation = 90000000;

	protected function getTransactionModel(): \ModuleModel {
		return Cultivation::model();
	}

	/**
	 * `$cultivations` cultures par structure, de `$structureFirst` à `$structureFirst + $structures - 1`, plantées
	 * en plant autoproduit le mois `$month`, récoltées `$delay` semaines après la plantation.
	 */
	private function seed(int $month, int $structures, string $mode, int $structureFirst = self::STRUCTURE_FIRST, int $cultivations = 1, ?int $altitude = 200, int $delay = 8): void {

		$startWeek = ($month - 1) * 4 + 2;

		for($index = 0; $index < $structures; $index++) {

			for($cultivation = 0; $cultivation < $cultivations; $cultivation++) {

				$eCultivation = new Cultivation([
					'plant' => new \reference\Plant(['id' => self::PLANT]),
					'seriesCultivation' => ++$this->seriesCultivation,
					'structure' => new \structure\Structure(['id' => $structureFirst + $index]),
					'season' => 2026,
					'startAction' => \series\Cultivation::PLANTING,
					'seedling' => \series\Cultivation::YOUNG_PLANT,
					'mode' => $mode,
					'altitude' => $altitude,
					'use' => \series\Series::BED,
					'startWeek' => $startWeek,
					'month' => $month,
					'harvestPeriod' => \series\Cultivation::WEEK,
					'harvestWeeks' => [$startWeek + $delay],
					'harvestFrom' => $startWeek + $delay,
					'harvestTo' => $startWeek + $delay,
					'harvestCount' => 1,
					'structureSeries' => 11,
					'online' => TRUE,
				]);

				// Sans build() : la projection seule écrit l'agrégat, et le décor veut des valeurs qu'elle ne pose pas ensemble
				Cultivation::model()->insert($eCultivation);

			}

		}

	}

	/**
	 * Les saisons de chaque lieu, la série dans le mode `$mode`.
	 *
	 * @param array<string, array{climate: ?string, altitude: ?string, strict: bool}> $places
	 */
	private function getSeasons(array $places, ?string $mode = NULL): array {

		return CultivationCropPlanLib::getDurationsAndSeasonsByPlaces(new \reference\Plant(['id' => self::PLANT]), \series\Cultivation::PLANTING, $mode, \series\Cultivation::YOUNG_PLANT, $places)['seasons'];

	}

	private function getAll(?string $mode = NULL): array {
		return $this->getSeasons(['all' => ['climate' => NULL, 'altitude' => NULL, 'strict' => TRUE]], $mode)['all'];
	}

	/**
	 * Neuf fermes ne disent rien de leur mois, dix le disent. Les douze mois sont toujours là, de janvier à
	 * décembre, et un mois vide est hors saison comme un mois sous le seuil.
	 */
	public function testThreshold(): void {

		$this->seed(3, CultivationSetting::SLOT_STRUCTURES_MIN - 1, \series\Series::GREENHOUSE);
		$this->seed(4, CultivationSetting::SLOT_STRUCTURES_MIN, \series\Series::GREENHOUSE);

		$seasons = $this->getAll();

		$this->assertEquals(12, count($seasons));
		$this->assertEquals(range(0, 11), array_keys($seasons), 'janvier à décembre, indexés de 0 à 11 pour le JSON de la frise');
		$this->assertEquals(NULL, $seasons[2], 'mars, neuf fermes : hors saison, sans part');
		$this->assertEquals(\series\Series::GREENHOUSE, $seasons[3], 'avril, dix fermes sous abri');
		$this->assertEquals([NULL], array_values(array_unique(array_merge(array_slice($seasons, 0, 3), array_slice($seasons, 4)))), 'les autres mois sont hors saison');

	}

	/**
	 * Dix fermes, cinq sous abri : la moitié des cultures suffit. Quatre sous abri, une mixte et cinq en plein champ
	 * font 45 % : plein champ. Le mixte compte pour moitié, comme les créneaux de la bibliothèque.
	 */
	public function testShare(): void {

		$this->seed(5, 5, \series\Series::GREENHOUSE);
		$this->seed(5, 5, \series\Series::OPEN_FIELD, self::STRUCTURE_FIRST + 5);

		$this->seed(6, 4, \series\Series::GREENHOUSE);
		$this->seed(6, 1, \series\Series::MIX, self::STRUCTURE_FIRST + 4);
		$this->seed(6, 5, \series\Series::OPEN_FIELD, self::STRUCTURE_FIRST + 5);

		$this->seed(7, 4, \series\Series::GREENHOUSE);
		$this->seed(7, 2, \series\Series::MIX, self::STRUCTURE_FIRST + 4);
		$this->seed(7, 4, \series\Series::OPEN_FIELD, self::STRUCTURE_FIRST + 6);

		$seasons = $this->getAll();

		$this->assertEquals(\series\Series::GREENHOUSE, $seasons[4], '50 % sous abri');
		$this->assertEquals(\series\Series::OPEN_FIELD, $seasons[5], '45 % sous abri, la ferme mixte pour moitié');
		$this->assertEquals(\series\Series::GREENHOUSE, $seasons[6], '50 % sous abri, deux fermes mixtes pour une');

	}

	/**
	 * La part se compte en cultures, le seuil en fermes : neuf fermes de plein champ et une de cent cultures sous abri
	 * font un mois sous abri, et une ferme sous abri parmi dix d'une culture chacune, un mois de plein champ. Ni l'un
	 * ni l'autre ne dit plus que ce seul état.
	 */
	public function testShareCountsCultivations(): void {

		$this->seed(8, 9, \series\Series::OPEN_FIELD);
		$this->seed(8, 1, \series\Series::GREENHOUSE, self::STRUCTURE_FIRST + 9, cultivations: 100);

		$this->seed(9, 9, \series\Series::OPEN_FIELD);
		$this->seed(9, 1, \series\Series::GREENHOUSE, self::STRUCTURE_FIRST + 9);

		$seasons = $this->getAll();

		$this->assertEquals(\series\Series::GREENHOUSE, $seasons[7]);
		$this->assertEquals(\series\Series::OPEN_FIELD, $seasons[8]);

	}

	/**
	 * Les saisons lisent tous les modes, quel que soit celui de la série, quand les durées n'en lisent qu'un : en avril,
	 * dix fermes sous abri récoltent au bout de six semaines et dix fermes de plein champ au bout de dix. Une série de
	 * plein champ voit un mois sous abri, et ses durées restent celles du plein champ, comme getDurations() les filtre.
	 */
	public function testModeOfTheSeries(): void {

		$this->seed(4, 10, \series\Series::GREENHOUSE, delay: 6);
		$this->seed(4, 10, \series\Series::OPEN_FIELD, self::STRUCTURE_FIRST + 10, delay: 10);

		$this->assertEquals($this->getAll(), $this->getAll(\series\Series::OPEN_FIELD), 'le mode de la série ne change pas les saisons');
		$this->assertEquals(\series\Series::GREENHOUSE, $this->getAll(\series\Series::OPEN_FIELD)[3], 'avril, la moitié des cultures sous abri');

		$ePlant = new \reference\Plant(['id' => self::PLANT]);
		$place = ['climate' => NULL, 'altitude' => NULL, 'strict' => TRUE];

		$durations = [];

		foreach([\series\Series::OPEN_FIELD, \series\Series::GREENHOUSE] as $mode) {

			$durations[$mode] = CultivationCropPlanLib::getDurationsAndSeasonsByPlaces($ePlant, \series\Cultivation::PLANTING, $mode, \series\Cultivation::YOUNG_PLANT, ['all' => $place])['durations']['all'];

			$this->assertEquals(
				array_map(CultivationDurationLib::withoutFallback(...), CultivationCropPlanLib::getDurations($ePlant, \series\Cultivation::PLANTING, ['climate' => NULL, 'altitude' => NULL, 'mode' => $mode], \series\Cultivation::YOUNG_PLANT)),
				$durations[$mode],
				'les durées en '.$mode.' filtrées après la lecture, comme getDurations() les filtre avant'
			);

		}

		$this->assertEquals(10, $durations[\series\Series::OPEN_FIELD][14]['growth'], 'plein champ, plantée en semaine 14 : dix semaines avant la récolte');
		$this->assertEquals(6, $durations[\series\Series::GREENHOUSE][14]['growth'], 'sous abri : six semaines');

	}

	/**
	 * Un mois hors saison n'a jamais de durée : le seuil des saisons est celui des durées. Neuf fermes en mars ne
	 * donnent ni l'un ni l'autre, dix en avril donnent les deux.
	 */
	public function testOffSeasonHasNoDuration(): void {

		$this->seed(3, CultivationSetting::SLOT_STRUCTURES_MIN - 1, \series\Series::OPEN_FIELD);
		$this->seed(4, CultivationSetting::SLOT_STRUCTURES_MIN, \series\Series::OPEN_FIELD);

		$byPlaces = CultivationCropPlanLib::getDurationsAndSeasonsByPlaces(new \reference\Plant(['id' => self::PLANT]), \series\Cultivation::PLANTING, NULL, \series\Cultivation::YOUNG_PLANT, ['all' => ['climate' => NULL, 'altitude' => NULL, 'strict' => TRUE]]);

		$this->assertEquals(NULL, $byPlaces['seasons']['all'][2], 'mars hors saison');
		$this->assertEquals(NULL, $byPlaces['durations']['all'][10]['growth'], 'mars, semaine 10 : pas de durée');
		$this->assertEquals(\series\Series::OPEN_FIELD, $byPlaces['seasons']['all'][3], 'avril en plein champ');
		$this->assertEquals(8, $byPlaces['durations']['all'][14]['growth'], 'avril, semaine 14 : huit semaines');

	}

	/**
	 * Un palier strict ne lit que ses fermes. Le lieu de la structure se replie mois par mois, dans l'ordre de ses
	 * durées : en avril son palier n'a que cinq fermes et la saison vient de toutes, en mai son palier en a dix.
	 */
	public function testPlace(): void {

		$this->seed(4, 5, \series\Series::GREENHOUSE, altitude: 200);
		$this->seed(4, 5, \series\Series::GREENHOUSE, self::STRUCTURE_FIRST + 5, altitude: 800);

		$this->seed(5, 10, \series\Series::OPEN_FIELD, altitude: 200);
		$this->seed(5, 10, \series\Series::GREENHOUSE, self::STRUCTURE_FIRST + 10, cultivations: 3, altitude: 800);

		$seasons = $this->getSeasons([
			'place' => ['climate' => NULL, 'altitude' => '0-400', 'strict' => FALSE],
			'altitude:0-400' => ['climate' => NULL, 'altitude' => '0-400', 'strict' => TRUE],
			'all' => ['climate' => NULL, 'altitude' => NULL, 'strict' => TRUE],
		]);

		$this->assertEquals(NULL, $seasons['altitude:0-400'][3], 'avril, cinq fermes au palier : hors saison sans repli');
		$this->assertEquals(\series\Series::GREENHOUSE, $seasons['place'][3], 'avril, le lieu se replie sur toutes les fermes');
		$this->assertEquals(\series\Series::OPEN_FIELD, $seasons['altitude:0-400'][4], 'mai, le palier seul');
		$this->assertEquals(\series\Series::OPEN_FIELD, $seasons['place'][4], 'mai, le lieu garde son palier qui passe le seuil');
		$this->assertEquals(\series\Series::GREENHOUSE, $seasons['all'][4], 'mai, toutes les fermes : 30 cultures sous abri contre 10');

	}

}
?>
