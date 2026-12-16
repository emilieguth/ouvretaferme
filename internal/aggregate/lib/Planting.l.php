<?php
namespace aggregate;

/**
 * La carte des plantations de la communauté, et la règle de publication qu'elle partage avec celle des récoltes.
 *
 * La table porte une ligne par ferme, espèce et jour : chaque compte se fait donc en fermes distinctes, jamais en
 * lignes, sans quoi une ferme qui plante trois jours compterait trois fois et le jour suivant dirait combien de jours
 * elle a planté. Une ferme vit dans un seul département, si bien que les fermes de plusieurs départements
 * s'additionnent sans double compte.
 */
class PlantingLib extends PlantingCrud {

	// La préparation s'écrit par paquets, comme CultivationLib, pour ne pas bâtir une requête démesurée.
	private const CHUNK = 2000;

	/**
	 * La semaine que montre la carte : celle de la veille, dernier jour que la projection de la nuit a pu lire. Un
	 * lundi montre donc la semaine écoulée entière, plutôt qu'une semaine encore vide.
	 */
	public static function getWeek(): string {

		return toWeek(\Clock::shift('-1 day'));

	}

	/**
	 * Le premier jour de la semaine où chaque ferme a planté, ou récolté, chaque espèce, rangé par département :
	 * `[département => [espèce => [ferme => date]]]`. Les départements hors des régions ouvertes n'en sortent pas.
	 *
	 * Lecture commune aux deux tables, qui ont les mêmes colonnes : `$mPlanting` est `Planting::model()` ou
	 * `Harvesting::model()`.
	 */
	public static function getFarms(\ModuleModel $mPlanting, string $week): array {

		$departments = array_merge(...array_values(PlantingSetting::getDepartmentsByRegion()));

		// La table ne porte que la semaine en cours et la précédente, refaites chaque nuit : quand la semaine lue en est
		// presque toute la table, MySQL la balaie plutôt que de passer par [online, week, department], qu'il prend dès
		// que la semaine est sélective.
		$rows = $mPlanting
			->select([
				'department', 'structure', 'plant',
				'first' => new \Sql('MIN(date)', 'string')
			])
			->whereOnline(TRUE)
			->whereWeek($week)
			->whereDepartment('IN', $departments)
			->group(['department', 'structure', 'plant'])
			->getCollection();

		$farms = [];

		foreach($rows as $row) {
			$farms[$row['department']][$row['plant']['id']][$row['structure']['id']] = $row['first'];
		}

		return $farms;

	}

	/**
	 * Ce que la carte publie d'une semaine, à partir de `getFarms()` :
	 * - `regions` : chaque région publiée, ses disques (`getDiscs()`) et leur total ; une région absente reste grise ;
	 *   chaque disque porte l'espèce de tête quand sa vue publie ce même disque (`getHead()`), et `new` s'il n'était pas
	 *   publié avant le dernier jour de la semaine lu, le jour où il pousse ;
	 * - `farms` : la somme des disques de la France, ou de la région choisie ;
	 * - `plants` : `[espèce => fermes]`, la somme des disques que rend `getDiscs()` sur les seules fermes de chaque
	 *   espèce, dans la France ou la région choisie, du plus grand au plus petit ; une espèce dont aucun disque ne
	 *   passe le seuil n'y est pas ;
	 * - `species` : `[région => [['plant', 'farms', 'new'], ...]]`, chaque espèce dont `getDiscs()` publie la région sur
	 *   ses seules fermes, avec ce total, que `plants` rend aussi sous cette région, rangée par fermes décroissantes ;
	 *   `new` quand la région n'était pas publiée pour l'espèce avant le dernier jour lu.
	 *
	 * Sous une espèce choisie, seules ses fermes comptent, pour les disques comme pour leur couleur.
	 */
	public static function getMap(array $farms, ?string $region = NULL, \reference\Plant $ePlant = new \reference\Plant()): array {

		if($ePlant->notEmpty()) {
			$farms = self::filterPlant($farms, $ePlant['id']);
		}

		$lastDay = self::getLastDay($farms);

		$regions = self::getDiscs(self::countFarms($farms));
		$regionsBefore = self::getDiscs(self::countFarms($farms, $lastDay));

		$plants = [];
		$discsByPlant = [];
		$species = [];

		foreach(self::getPlants($farms) as $plant) {

			$farmsPlant = self::filterPlant($farms, $plant);

			$discsByPlant[$plant] = self::getDiscs(self::countFarms($farmsPlant));
			$total = self::sumDiscs($discsByPlant[$plant], $region);

			if($total > 0) {
				$plants[$plant] = $total;
			}

			$regionsBeforePlant = self::getDiscs(self::countFarms($farmsPlant, $lastDay));

			foreach($discsByPlant[$plant] as $code => $regionDiscs) {
				$species[$code][] = [
					'plant' => new \reference\Plant(['id' => $plant]),
					'farms' => $regionDiscs['farms'],
					'new' => (array_key_exists($code, $regionsBeforePlant) === FALSE)
				];
			}

		}

		// Par fermes décroissantes, puis par identifiant, pour qu'une même semaine pose toujours les mêmes pastilles.
		foreach($species as $code => $list) {
			usort($list, fn(array $item1, array $item2) => ($item2['farms'] <=> $item1['farms']) ?: ($item1['plant']['id'] <=> $item2['plant']['id']));
			$species[$code] = $list;
		}

		foreach($regions as $code => $regionDiscs) {

			$before = array_map(fn(array $disc) => $disc['departments'], $regionsBefore[$code]['discs'] ?? []);

			foreach($regionDiscs['discs'] as $position => $disc) {
				$regions[$code]['discs'][$position]['plant'] = self::getHead($discsByPlant, $code, $disc['departments']);
				$regions[$code]['discs'][$position]['new'] = (in_array($disc['departments'], $before, TRUE) === FALSE);
			}

		}

		arsort($plants);

		return [
			'regions' => $regions,
			'farms' => self::sumDiscs($regions, $region),
			'plants' => $plants,
			'species' => $species
		];

	}

	/**
	 * La règle de publication des deux cartes, seule écrite : elle reçoit les fermes distinctes de chaque département
	 * et rend les disques publiés de chaque région, `[région => ['farms' => total, 'discs' => [['departments' => [...],
	 * 'farms' => n], ...]]]`.
	 *
	 * Une région ne paraît qu'à `MAP_REGION_FARMS` fermes. Un département y a son disque à `MAP_DEPARTMENT_FARMS`
	 * fermes, à condition que le reste de la région, ses fermes hors de ces disques, soit nul ou atteigne le même
	 * seuil, et prenne alors son propre disque ; sinon la région n'a qu'un disque. Aucun disque ne porte donc moins
	 * de dix fermes, et aucune différence entre un total publié et ses disques ne tombe sous ce seuil. Le total d'une
	 * région est la somme de ses disques. Les départements hors des régions ouvertes n'entrent nulle part.
	 */
	public static function getDiscs(array $farmsByDepartment): array {

		$regions = [];

		foreach(PlantingSetting::getDepartmentsByRegion() as $region => $departments) {

			$counts = array_filter(
				array_intersect_key($farmsByDepartment, array_flip($departments)),
				fn(int $farms) => $farms > 0
			);

			$total = array_sum($counts);

			if($total < PlantingSetting::MAP_REGION_FARMS) {
				continue;
			}

			// Ordre stable par code de département, pour qu'une même semaine rende les mêmes disques.
			ksort($counts, SORT_STRING);

			$discs = [];
			$rest = [];

			foreach($counts as $department => $farms) {

				if($farms >= PlantingSetting::MAP_DEPARTMENT_FARMS) {
					$discs[] = ['departments' => [(string)$department], 'farms' => $farms];
				} else {
					$rest[(string)$department] = $farms;
				}

			}

			$restFarms = array_sum($rest);

			if($restFarms > 0 and $restFarms < PlantingSetting::MAP_DEPARTMENT_FARMS) {
				$discs = [['departments' => array_map(strval(...), array_keys($counts)), 'farms' => $total]];
			} else if($restFarms > 0) {
				$discs[] = ['departments' => array_map(strval(...), array_keys($rest)), 'farms' => $restFarms];
			}

			$regions[$region] = [
				'farms' => array_sum(array_column($discs, 'farms')),
				'discs' => $discs
			];

		}

		return $regions;

	}

	/**
	 * La moyenne du jour de la semaine (1 pour lundi, 7 pour dimanche) où les autres fermes ont planté chaque espèce,
	 * `[espèce => jour]`. Elle ne porte que sur les fermes des disques publiés de l'espèce, ceux de `getDiscs()` sur
	 * ses seules fermes, sans la ferme qui lit, et n'est servie qu'à partir de `MAP_SPECIES_FARMS` autres fermes :
	 * aucune présence ni absence de moyenne ne dit ce que la carte tait.
	 */
	public static function getAverageDays(array $farms, \structure\Structure $eStructure, array $plants): array {

		$days = [];

		foreach($plants as $plant) {

			$farmsPlant = self::filterPlant($farms, $plant);
			$published = [];

			foreach(self::getDiscs(self::countFarms($farmsPlant)) as $regionDiscs) {
				foreach($regionDiscs['discs'] as $disc) {
					$published = array_merge($published, $disc['departments']);
				}
			}

			$weekdays = [];

			foreach($published as $department) {
				foreach($farmsPlant[$department][$plant] ?? [] as $structure => $first) {

					if($structure !== $eStructure['id']) {
						$weekdays[] = (int)date('N', strtotime($first));
					}

				}
			}

			if(count($weekdays) >= PlantingSetting::MAP_SPECIES_FARMS) {
				$days[$plant] = (int)round(array_sum($weekdays) / count($weekdays));
			}

		}

		return $days;

	}

	/**
	 * Les fermes distinctes de chaque département, `[département => fermes]`, celles qui ont planté avant `$before`
	 * quand il est donné.
	 */
	protected static function countFarms(array $farms, ?string $before = NULL): array {

		$counts = [];

		foreach($farms as $department => $farmsByPlant) {

			$structures = [];

			foreach($farmsByPlant as $farmsByStructure) {
				foreach($farmsByStructure as $structure => $first) {

					if($before === NULL or $first < $before) {
						$structures[$structure] = TRUE;
					}

				}
			}

			$counts[$department] = count($structures);

		}

		return $counts;

	}

	/**
	 * L'espèce qui réunit le plus de fermes dans un disque, parmi celles dont `getDiscs()` publie ce même disque sur
	 * leurs seules fermes (`$discsByPlant`, `[espèce => disques]`) ; sinon aucune. Une espèce qui atteindrait le seuil
	 * dans le disque sans y avoir le sien publié colorerait des fermes que la vue de l'espèce tait. Elle ne donne que
	 * la couleur du disque, jamais un nombre.
	 */
	protected static function getHead(array $discsByPlant, string $region, array $departments): \reference\Plant {

		$counts = [];

		foreach($discsByPlant as $plant => $regions) {
			foreach($regions[$region]['discs'] ?? [] as $disc) {

				if($disc['departments'] === $departments) {
					$counts[$plant] = $disc['farms'];
				}

			}
		}

		if($counts === []) {
			return new \reference\Plant();
		}

		// À égalité, le plus petit identifiant, pour qu'une même semaine rende toujours la même couleur.
		ksort($counts);

		return new \reference\Plant(['id' => array_search(max($counts), $counts, TRUE)]);

	}

	protected static function filterPlant(array $farms, int $plant): array {

		$farmsPlant = [];

		foreach($farms as $department => $farmsByPlant) {

			if(isset($farmsByPlant[$plant])) {
				$farmsPlant[$department] = [$plant => $farmsByPlant[$plant]];
			}

		}

		return $farmsPlant;

	}

	protected static function getPlants(array $farms): array {

		$plants = [];

		foreach($farms as $farmsByPlant) {
			foreach(array_keys($farmsByPlant) as $plant) {
				$plants[$plant] = $plant;
			}
		}

		return array_values($plants);

	}

	protected static function getLastDay(array $farms): ?string {

		$lastDay = NULL;

		foreach($farms as $farmsByPlant) {
			foreach($farmsByPlant as $farmsByStructure) {
				foreach($farmsByStructure as $first) {
					$lastDay = max($lastDay ?? $first, $first);
				}
			}
		}

		return $lastDay;

	}

	protected static function sumDiscs(array $regions, ?string $region): int {

		if($region !== NULL) {
			return $regions[$region]['farms'] ?? 0;
		}

		return array_sum(array_column($regions, 'farms'));

	}

	public static function createOffline(\Collection $cPlanting): void {

		foreach(array_chunk($cPlanting->getArrayCopy(), self::CHUNK) as $chunk) {
			// Une ligne déposée par la projection n'a rien à valider : chaque colonne vient d'une base de ferme lue
			// telle quelle, et un insert par paquet évite des milliers de requêtes la nuit, comme CultivationLib.
			$cPlantingChunk = new \Collection($chunk);
			Planting::model()->insert($cPlantingChunk);
		}

	}

	public static function deleteOffline(): void {

		Planting::model()
			->whereOnline(FALSE)
			->delete();

	}

	public static function deleteOnline(): void {

		Planting::model()
			->whereOnline(TRUE)
			->delete();

	}

	public static function publish(): void {

		Planting::model()
			->whereOnline(FALSE)
			->update(['online' => TRUE]);

	}

}
?>
