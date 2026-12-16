<?php
namespace aggregate;

/**
 * Ce que l'accueil de la bibliothèque compte, espèce par espèce et mois par mois, en implantation et en récolte.
 *
 * Les fermes d'une ligne de l'année sont celles de la page d'espèce qu'elle ouvre, et un mois suit les seuils de l'accueil, plus bas que ceux d'un créneau de la page (`CultivationCropPlanLib::getViews()`). Les
 * pages se parcourent toutes : ce tableau ne dépend pas de la structure qui le lit. Il y en a un par jeu de filtres
 * du bandeau (`CultivationCropPlanLib::getViewFilters()`), climat, palier d'altitude et mode, un nombre de fermes
 * distinctes ne s'additionnant pas d'un tableau à l'autre. Seule la ligne de commande le calcule, par le cron de la nuit (`plant/cron/community`) ou par `aggregate/configure/cultivationMonth` :
 * le calcul parcourt toutes les espèces, 210 requêtes et 4 s en dev, que chaque lecteur referait tant que la clé manque. Une requête web lit donc le cache ou rien.
 */
class CultivationMonthLib {

	// Le suffixe change avec la forme du tableau : une valeur écrite par le code d'avant ne se lit pas avec celui d'après.
	public const CACHE_KEY = 'aggregate-cultivation-month-view-4';

	// Une semaine : une projection manquée laisse le décompte de la veille à l'écran, un nombre d'hier vaut mieux que pas de carte.
	private const CACHE_TIMEOUT = 604800;

	public static function get(?string $climate = NULL, ?string $altitude = NULL, ?string $mode = NULL): array {

		$table = \Cache::redis()->get(self::CACHE_KEY.self::getKey($climate, $altitude, $mode));

		if($table !== FALSE) {
			return $table;
		}

		return self::getEmpty();

	}

	/**
	 * Écrase sans effacer : pendant le calcul, un lecteur continue de lire la valeur précédente.
	 */
	public static function refresh(): void {

		foreach(self::compute() as $key => $table) {
			\Cache::redis()->set(self::CACHE_KEY.$key, $table, self::CACHE_TIMEOUT);
		}

	}

	/**
	 * Sans altitude ni mode, la clé est le seul climat, celle que lit le panneau « Ajouter une série ».
	 */
	public static function getKey(?string $climate, ?string $altitude, ?string $mode): string {

		if($altitude === NULL and $mode === NULL) {
			return $climate ?? '';
		}

		return ($climate ?? '').'.'.($altitude ?? '').'.'.($mode ?? '');

	}

	private static function getEmpty(): array {

		return [
			'total' => array_fill(1, 12, 0),
			'structures' => 0,
			'plants' => [],
			'plantsHome' => [],
			'conductsHome' => [],
			'harvests' => [],
			'harvestConducts' => [],
			'dominants' => [],
			'summaries' => [],
			'views' => [],
		];

	}

	/**
	 * @return array<string, array{total: array<int, int>, structures: int, plants: array<int, array<int, int>>, plantsHome: array<int, array<int, int>>, conductsHome: array<int, array<int, array{action: string}>>, harvests: array<int, array<int, int>>, harvestConducts: array<int, array<int, array{action: string}>>, dominants: array<int, array{action: string}>, summaries: array<int, array<string, array{structures: int, slots: array<int, int>, harvests: array<int, int>, modes: array<string, int>, slotModes: array<int, array<string, int>>, harvestModes: array<int, array<string, int>>}>>, views: array<int, list<array{action: string}>>}> Un tableau par jeu de filtres, sous getKey(), `views` donnant les conduites dont la page reste sur ce climat, `summaries` les fermes et la part sous abri de chacune de ces pages, `structures` toutes les fermes de la bibliothèque, le même nombre sous chaque jeu de filtres.
	 */
	public static function compute(): array {

		$cCultivationPlant = self::getModel()
			->select(['plant'])
			->group('plant')
			->getCollection();

		$climates = self::getClimates();

		// Les espèces dont la page lit ensemble plantation et semis direct, que la projection ne connaît que par leur identifiant.
		$plantsMerged = \reference\Plant::model()
			->whereFqn('IN', \plant\PlantSetting::COMMUNITY_MERGED_PLANTS)
			->getColumn('id');

		$tables = [];

		foreach(CultivationCropPlanLib::getViewFilters() as [$climate, $altitude, $mode]) {

			// Seul le panneau « Ajouter une série » lit le total, et il ne filtre que par climat.
			$total = ($altitude === NULL and $mode === NULL) ? self::getTotal(($climate === NULL) ? NULL : array_keys($climates, $climate, TRUE)) : array_fill(1, 12, 0);

			$tables[self::getKey($climate, $altitude, $mode)] = ['total' => $total, 'structures' => count($climates)] + self::getEmpty();

		}

		foreach($cCultivationPlant as $eCultivation) {

			$ePlant = $eCultivation['plant'];

			foreach(CultivationCropPlanLib::getViews($ePlant, $climates, in_array($ePlant['id'], $plantsMerged, TRUE)) as $key => $views) {
				$tables[$key] = self::addPlant($tables[$key], $ePlant['id'], $views);
				$tables[$key] = self::addSummaries($tables[$key], $ePlant['id'], $views);
			}

		}

		return $tables;

	}

	/**
	 * Une ligne de l'accueil ouvre, sur un mois, la conduite qui y compte le plus de fermes, et sur l'année celle qui en a le plus.
	 * `plants` compte aux seuils d'un créneau, pour le panneau « Ajouter une série », `plantsHome` et `harvests` à ceux de l'accueil.
	 */
	private static function addPlant(array $table, int $plantId, array $views): array {

		$months = array_fill(1, 12, 0);

		$table['plants'][$plantId] = $months;
		$table['plantsHome'][$plantId] = $months;
		$table['harvests'][$plantId] = $months;

		$structuresDominant = 0;

		foreach($views as $view) {

			$conduct = ['action' => $view['action']];

			$table['views'][$plantId][] = $conduct;

			// Le panneau « Ajouter une série » ne compte que des fermes : seul l'accueil ouvre une conduite depuis un mois.
			foreach([['slots', 'plants', NULL], ['slotsHome', 'plantsHome', 'conductsHome'], ['harvests', 'harvests', 'harvestConducts']] as [$propertyView, $propertyPlants, $propertyConducts]) {

				foreach($view[$propertyView] as $month => $structures) {

					if($structures > $table[$propertyPlants][$plantId][$month]) {
						$table[$propertyPlants][$plantId][$month] = $structures;
						if($propertyConducts !== NULL) {
							$table[$propertyConducts][$plantId][$month] = $conduct;
						}
					}

				}

			}

			// À égalité de fermes, la première conduite reste, la plantation (getViews()), comme CultivationLib::getDominantByPlant() à égalité de cultures.
			if($view['structures'] > $structuresDominant) {
				$structuresDominant = $view['structures'];
				$table['dominants'][$plantId] = $conduct;
			}

		}

		return $table;

	}

	/**
	 * Pour la page de chaque conduite : ses fermes, celles de chaque mois d'implantation et de récolte, la part sous abri de ses cultures sur l'année, celle de chaque mois d'implantation, que montre son créneau, et celle de chaque mois de récolte.
	 */
	private static function addSummaries(array $table, int $plantId, array $views): array {

		foreach($views as $view) {

			$table['summaries'][$plantId][$view['action']] = [
				'structures' => $view['structures'],
				'slots' => $view['slotsHome'],
				'harvests' => $view['harvests'],
				'modes' => $view['modes'],
				'slotModes' => $view['slotModes'],
				'harvestModes' => $view['harvestModes'],
			];

		}

		return $table;

	}

	/**
	 * Le climat ne se lit pas sur la projection : il se calcule sur la structure.
	 *
	 * @return array<int, ?string>
	 */
	private static function getClimates(): array {

		$cCultivation = self::getModel()
			->select(['structure'])
			->group('structure')
			->getCollection();

		// Les tableaux se calculent par la projection de nuit ou par son script, sur les systèmes de toutes les fermes
		// qu'elle compte
		return CalendarLib::getClimateByStructures($cCultivation->getColumnCollection('structure')->getIds());

	}

	private static function getTotal(?array $structures): array {

		$total = array_fill(1, 12, 0);

		$cCultivation = self::getModel($structures)
			->select([
				'month',
				'structures' => new \Sql('COUNT(DISTINCT structure)', 'int'),
			])
			->group('month')
			->getCollection();

		foreach($cCultivation as $eCultivation) {

			if($eCultivation['structures'] >= CultivationSetting::SLOT_STRUCTURES_MIN) {
				$total[$eCultivation['month']] = $eCultivation['structures'];
			}

		}

		return $total;

	}

	private static function getModel(?array $structures = NULL): CultivationModel {

		return Cultivation::model()
			->whereStructure('IN', $structures, if: $structures !== NULL)
			->whereOnline(TRUE)
			->where('structureSeries', '>', CultivationSetting::STRUCTURE_SERIES_MIN);

	}

}
?>
