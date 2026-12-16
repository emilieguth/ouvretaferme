<?php
namespace series;

/**
 * La pépinière d'une année civile, semaine par semaine : tout ce qu'elle porte de janvier à décembre, quelle que soit
 * la saison de sa série. Les séries de la saison suivante semées à l'automne y entrent, celles de la saison semées
 * l'année d'avant et sorties avant janvier n'y sont pas.
 *
 * Une culture élevée en plants entre en pépinière la semaine de son premier semis en pépinière, le fait primant sur le
 * prévu, et en sort la semaine de sa plantation, qui n'est plus comptée. Sans plantation après le semis, elle y reste
 * la durée médiane que les cultures de la même espèce y ont passée sur les saisons précédentes, ou DEFAULT_WEEKS
 * semaines sans cet historique.
 *
 * Ses plateaux sont ceux du premier outil plateau de ce semis, dans l'ordre où l'intervention porte ses outils : les
 * suivants sont des plateaux possibles, pas des plateaux de plus. Leur nombre est celui du planning de la semaine
 * (\planning\TaskWeekLib::fillSeedling()), arrondi au plateau entier une fois par culture. Une culture sans outil
 * plateau, ou dont aucune tranche ne connaît son nombre de plants, est comptée sans plateau.
 */
class NurseryLib {

	const DEFAULT_WEEKS = 4;

	// Les saisons précédentes lues pour la durée médiane d'une espèce
	const HISTORY_SEASONS = 2;

	/**
	 * `weeks` ne porte que les semaines occupées de l'année `$year`, dans l'ordre : par semaine, les plateaux par outil,
	 * le nombre de cultures présentes et celui des cultures sans plateau. `cCultivation` porte les cultures en
	 * pépinière au moins une semaine de l'année, chacune
	 * avec son entrée, sa sortie et ce qui la date, le semis lu (`eTaskSeedling`), son outil plateau, ses plateaux et sa
	 * prochaine intervention à faire en pépinière (`eTaskNext`), vide quand il n'y en a plus. `cTool` porte les plateaux
	 * de l'année, `cToolUnused` les autres plateaux actifs de la structure, et `cToolChoice` ceux qu'un semis en
	 * pépinière peut recevoir.
	 */
	public static function getWeeks(\structure\Structure $eStructure, int $year): array {

		$empty = [
			'weeks' => [],
			'cCultivation' => new \Collection(),
			'cTool' => new \Collection(),
			'cToolUnused' => new \Collection(),
			'cToolChoice' => new \Collection(),
			'busiest' => NULL
		];

		$eActionSeedling = \work\ActionLib::getByStructure($eStructure, fqn: ACTION_SEMIS_PEPINIERE);
		$eActionPlantation = \work\ActionLib::getByStructure($eStructure, fqn: ACTION_PLANTATION);

		if($eActionSeedling->empty()) {
			return $empty;
		}

		$medians = self::getMedians($eStructure, $year, $eActionSeedling, $eActionPlantation);

		$cTask = Task::model()
			->select([
				'id', 'structure', 'status', 'plannedWeek', 'doneWeek', 'tools',
				'action' => ['fqn', 'name'],
				'plant' => ['name', 'fqn', 'vignette', 'color', 'seedsSafetyMargin', 'plantsSafetyMargin'],
				'series' => ['name', 'structure', 'cycle', 'mode', 'season', 'status', 'area', 'areaTarget', 'length', 'lengthTarget', 'bedWidth', 'alleyWidth', 'use'],
				'cultivation' => [
					'cSlice' => SliceLib::delegateByCultivation(),
					'varietiesTool' => ['routineValue'],
					'startWeek', 'startAction', 'mainUnit', 'seedling', 'seedlingSeeds', 'distance', 'plantSpacing', 'rowSpacing', 'rows', 'density', 'varietiesUnit'
				],
				'cTool?' => fn($e) => fn() => \work\ToolLib::askCollection($e['tools'], $e['structure'])
			])
			->whereStructure($eStructure)
			->whereAction($eActionSeedling)
			// Une série de l'année d'avant peut rester en pépinière en janvier, une de l'année suivante y entrer à l'automne
			->whereSeason('IN', [$year - 1, $year, $year + 1])
			->whereCultivation('!=', NULL)
			->getCollection();

		$cTaskFirst = self::getFirstSeedlings($cTask->find(fn(Task $eTask) => $eTask['cultivation']['seedling'] === Cultivation::YOUNG_PLANT));

		if($cTaskFirst->empty()) {
			return $empty;
		}

		$plantations = self::getPlantations($eStructure, $eActionPlantation, $cTaskFirst->getKeys());
		$cTaskPlantationTodo = self::getPlantationsTodo($eStructure, $eActionPlantation, $cTaskFirst->getKeys());

		$cToolTray = \work\ToolLib::getTraysByStructure($eStructure);

		$cCultivation = new \Collection();
		$weeks = [];

		foreach($cTaskFirst as $cultivationId => $eTask) {

			\planning\TaskWeekLib::fillSeedling($eTask);

			$eCultivation = $eTask['cCultivation'][$cultivationId];

			$start = $eTask['doneWeek'] ?? $eTask['plannedWeek'];
			$plantation = $plantations[$cultivationId] ?? NULL;

			if($plantation !== NULL and strcmp($plantation, $start) > 0) {
				$end = $plantation;
				$endKind = 'plantation';
			} else if(isset($medians[$eTask['plant']['id']])) {
				$end = self::addWeeks($start, $medians[$eTask['plant']['id']]);
				$endKind = 'median';
			} else {
				$end = self::addWeeks($start, self::DEFAULT_WEEKS);
				$endKind = 'default';
			}

			// Hors de l'année : entrée après décembre, ou sortie (non comptée) au plus tard la première semaine de janvier
			if(week_year($start) > $year or strcmp($end, $year.'-W01') <= 0) {
				continue;
			}

			$cToolTrayTask = $eTask['cTool?']()->find(fn(\work\Tool $eTool) => $eTool['routineName'] === 'tray');
			$eToolTray = $cToolTrayTask->first() ?? new \work\Tool();

			$trays = NULL;
			$youngPlants = NULL;

			foreach($eCultivation['cSlice'] as $eSlice) {

				if($eSlice['youngPlants'] !== NULL) {
					$youngPlants = ($youngPlants ?? 0) + $eSlice['youngPlants'];
				}

				if($eToolTray->notEmpty() and $eSlice['trays'][$eToolTray['id']] !== NULL) {
					$trays = ($trays ?? 0) + $eSlice['trays'][$eToolTray['id']];
				}

			}

			// La somme de dixièmes de plateau n'est pas exacte en flottant : 2,1 + 0,9 rend 3,0000000000000004
			$trays = ($trays === NULL) ? NULL : (int)ceil(round($trays, 1));

			$eCultivation->merge([
				'nurseryStart' => $start,
				'nurseryEnd' => $end,
				'nurseryEndKind' => $endKind,
				'eTaskSeedling' => $eTask,
				'eToolTray' => $eToolTray,
				'cToolTrayOther' => $cToolTrayTask->find(fn(\work\Tool $eTool) => $eTool->is($eToolTray) === FALSE),
				'trays' => $trays,
				'youngPlants' => $youngPlants,
				// La prochaine intervention à faire de la culture en pépinière : son semis, puis sa plantation
				'eTaskNext' => $eTask->isTodo() ? $eTask : ($cTaskPlantationTodo[$cultivationId] ?? new Task())
			]);

			$cCultivation[$cultivationId] = $eCultivation;

			for($week = $start; strcmp($week, $end) < 0; $week = self::addWeeks($week, 1)) {

				if(week_year($week) !== $year) {
					continue;
				}

				$weeks[$week] ??= ['trays' => [], 'cultivations' => 0, 'without' => 0];
				$weeks[$week]['cultivations']++;

				if($trays === NULL) {
					$weeks[$week]['without']++;
				} else {
					$weeks[$week]['trays'][$eToolTray['id']] = ($weeks[$week]['trays'][$eToolTray['id']] ?? 0) + $trays;
				}

			}

		}

		ksort($weeks);

		$cTool = self::getToolsUsed($cToolTray, $weeks);

		return [
			'weeks' => $weeks,
			'cCultivation' => $cCultivation,
			'cTool' => $cTool,
			// Les plateaux de la structure qui ne comptent aucun plateau dans l'année (getToolsUsed()), dans l'ordre de leur nom
			'cToolUnused' => $cToolTray->find(fn(\work\Tool $eTool) => $cTool->offsetExists($eTool['id']) === FALSE)->setColumn('peak', 0),
			// Les plateaux qu'un semis en pépinière accepte, comme le formulaire de l'intervention (\work\ToolLib::filterForWork())
			'cToolChoice' => $cToolTray->find(fn(\work\Tool $eTool) => $eTool['action']->empty() or $eTool['action']->is($eActionSeedling)),
			'busiest' => self::getBusiest($weeks)
		];

	}

	/**
	 * La place que les plateaux de `getWeeks()` prennent dans la pépinière en m², sans relire les séries : chaque
	 * plateau a sa taille (`Tool::getTrayArea()`). La semaine la plus chargée (`busiest`) est celle qui prend le plus
	 * de place, la plus tôt à égalité, et `short` porte les semaines où la place dépasse la surface de la pépinière.
	 * Chaque culture reçoit la place de ses plateaux (`area`, NULL sans plateau compté).
	 */
	public static function getPlace(array $nursery, ?int $area): array {

		foreach($nursery['cCultivation'] as $eCultivation) {

			$eTool = $eCultivation['eToolTray'];

			$eCultivation['area'] = ($eCultivation['trays'] !== NULL and $nursery['cTool']->offsetExists($eTool['id'])) ?
				round($eCultivation['trays'] * $nursery['cTool'][$eTool['id']]->getTrayArea(), 2) :
				NULL;

		}

		$areas = [];

		foreach($nursery['cTool'] as $eTool) {
			$areas[$eTool['id']] = $eTool->getTrayArea();
		}

		$values = [];

		foreach($nursery['weeks'] as $week => $weekValues) {

			$values[$week] = 0.0;

			// Un plateau que `cTool` ne montre pas ne prend aucune place comptée
			foreach($weekValues['trays'] as $toolId => $trays) {
				$values[$week] += $trays * ($areas[$toolId] ?? 0.0);
			}

			$values[$week] = round($values[$week], 2);

		}

		$busiest = NULL;

		foreach($values as $week => $value) {
			if($busiest === NULL or $value > $values[$busiest]) {
				$busiest = $week;
			}
		}

		$short = ($area === NULL) ? [] : array_keys(array_filter($values, fn(float $value) => $value > $area));

		return [
			'values' => $values,
			'busiest' => $busiest,
			'area' => $area,
			'short' => $short,
			'runs' => self::getRuns($short)
		];

	}

	/**
	 * Des semaines rangées, regroupées en suites de semaines consécutives : `[[première, dernière], ...]`.
	 */
	public static function getRuns(array $weeks): array {

		$runs = [];
		$first = NULL;
		$last = NULL;

		foreach($weeks as $week) {

			if($last !== NULL and self::addWeeks($last, 1) === $week) {
				$last = $week;
				continue;
			}

			if($first !== NULL) {
				$runs[] = [$first, $last];
			}

			$first = $week;
			$last = $week;

		}

		if($first !== NULL) {
			$runs[] = [$first, $last];
		}

		return $runs;

	}

	/**
	 * Les semaines de l'année civile de la saison, la 53e comprise quand l'année en compte une.
	 */
	public static function getYear(int $season): array {

		$year = [];

		for($number = 1; $number <= getWeeksInYear($season); $number++) {
			$year[] = $season.'-W'.sprintf('%02d', $number);
		}

		return $year;

	}

	/**
	 * Le mois de chaque semaine de l'axe, celui de la plupart de ses jours, pour l'en-tête du plan de culture
	 * (`CultivationUi::getListSeason()`, `$weekMonths`).
	 */
	public static function getWeekMonths(array $axis): array {

		$weekMonths = [];

		foreach($axis as $week) {
			$weekMonths[$week] = \util\DateLib::convertWeeksToMonths([$week])[0];
		}

		return $weekMonths;

	}

	/**
	 * Les cultures en pépinière la semaine choisie, groupées selon le tri de la liste :
	 * - sans tri, par semaine de sortie, dans l'ordre où elles sortent ;
	 * - `tray`, par plateau, dans l'ordre des noms (`tray-` à rebours), les cultures sans plateau en dernier, sous la clé 0 ;
	 * - `area`, en un seul groupe, sous la clé 0, de la plus petite surface à la plus grande (`area-` à rebours), les
	 *   cultures sans surface en dernier.
	 * Dans un groupe, et à surface égale, l'ordre est celui des séries puis des espèces.
	 */
	public static function getGroups(\Collection $cCultivation, string $week, ?string $sort = NULL): array {

		$property = ($sort === NULL) ? NULL : rtrim($sort, '+-');
		$descending = ($sort !== NULL and str_ends_with($sort, '-'));

		$byName = fn(Cultivation $e1, Cultivation $e2): int => strcmp($e1['series']['name'], $e2['series']['name']) ?: strcmp($e1['plant']['name'], $e2['plant']['name']);

		$groups = [];
		$names = [];

		foreach($cCultivation as $eCultivation) {

			if(strcmp($eCultivation['nurseryStart'], $week) > 0 or strcmp($week, $eCultivation['nurseryEnd']) >= 0) {
				continue;
			}

			$key = match($property) {
				'tray' => $eCultivation['eToolTray']->empty() ? 0 : $eCultivation['eToolTray']['id'],
				'area' => 0,
				default => $eCultivation['nurseryEnd'],
			};

			if($property === 'tray' and $key !== 0) {
				$names[$key] = $eCultivation['eToolTray']['name'];
			}

			$groups[$key] ??= new \Collection();
			$groups[$key][$eCultivation['id']] = $eCultivation;

		}

		if($property === 'tray') {

			uksort($groups, function(int $key1, int $key2) use($names, $descending): int {

				if($key1 === 0 or $key2 === 0) {
					return ($key1 === 0) <=> ($key2 === 0);
				}

				$compare = strcasecmp($names[$key1], $names[$key2]);
				return $descending ? -$compare : $compare;

			});

		} else if($property === NULL) {
			ksort($groups);
		}

		foreach($groups as $cCultivationGroup) {

			if($property === 'area') {

				$cCultivationGroup->sort(function(Cultivation $e1, Cultivation $e2) use($byName, $descending): int {

					if($e1['area'] === NULL or $e2['area'] === NULL) {
						return (($e1['area'] === NULL) <=> ($e2['area'] === NULL)) ?: $byName($e1, $e2);
					}

					$compare = $e1['area'] <=> $e2['area'];
					return ($descending ? -$compare : $compare) ?: $byName($e1, $e2);

				});

			} else {
				$cCultivationGroup->sort($byName);
			}

		}

		return $groups;

	}

	// Le signe toujours écrit : strtotime() refuse « + -3 weeks », la pépinière se compte à rebours
	public static function addWeeks(string $week, int $weeks): string {
		return toWeek(week_date_starts($week).' '.sprintf('%+d', $weeks).' weeks');
	}

	public static function countWeeks(string $from, string $to): int {
		return (int)round((strtotime(week_date_starts($to)) - strtotime(week_date_starts($from))) / (7 * 86400));
	}

	/**
	 * Le premier semis de chaque culture, indexé par culture.
	 */
	private static function getFirstSeedlings(\Collection $cTask): \Collection {

		$cTaskFirst = new \Collection();

		foreach($cTask as $eTask) {

			$week = $eTask['doneWeek'] ?? $eTask['plannedWeek'];

			if($week === NULL) {
				continue;
			}

			$cultivationId = $eTask['cultivation']['id'];

			if(
				$cTaskFirst->offsetExists($cultivationId) === FALSE or
				strcmp($week, $cTaskFirst[$cultivationId]['doneWeek'] ?? $cTaskFirst[$cultivationId]['plannedWeek']) < 0
			) {
				$cTaskFirst[$cultivationId] = $eTask;
			}

		}

		return $cTaskFirst;

	}

	/**
	 * La première plantation de chaque culture, faite ou prévue.
	 *
	 * L'action se pose seule et non en `action IN (…)` : en second membre de l'index `(cultivation, action)`, une liste
	 * fait renoncer MySQL à l'accès par intervalle (\aggregate\CultivationProjectionLib::getSeedlingIndexByCultivation()).
	 */
	private static function getPlantations(\structure\Structure $eStructure, \work\Action $eActionPlantation, array $cultivations): array {

		if($eActionPlantation->empty() or $cultivations === []) {
			return [];
		}

		$cTask = Task::model()
			->select(['cultivation', 'plannedWeek', 'doneWeek'])
			->whereStructure($eStructure)
			->whereCultivation('IN', $cultivations)
			->whereAction($eActionPlantation)
			->getCollection();

		$plantations = [];

		foreach($cTask as $eTask) {

			$week = $eTask['doneWeek'] ?? $eTask['plannedWeek'];

			if($week === NULL) {
				continue;
			}

			$cultivationId = $eTask['cultivation']['id'];

			if(isset($plantations[$cultivationId]) === FALSE or strcmp($week, $plantations[$cultivationId]) < 0) {
				$plantations[$cultivationId] = $week;
			}

		}

		return $plantations;

	}

	/**
	 * La première plantation à faire de chaque culture, indexée par culture, la plus tôt prévue d'abord.
	 */
	private static function getPlantationsTodo(\structure\Structure $eStructure, \work\Action $eActionPlantation, array $cultivations): \Collection {

		if($eActionPlantation->empty() or $cultivations === []) {
			return new \Collection();
		}

		$cTask = Task::model()
			->select([
				'id', 'structure', 'status', 'cultivation', 'plannedWeek',
				'action' => ['fqn', 'name']
			])
			->whereStructure($eStructure)
			->whereCultivation('IN', $cultivations)
			->whereAction($eActionPlantation)
			->whereStatus(Task::TODO)
			->sort(['plannedWeek' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$cTaskTodo = new \Collection();

		foreach($cTask as $eTask) {
			if($cTaskTodo->offsetExists($eTask['cultivation']['id']) === FALSE) {
				$cTaskTodo[$eTask['cultivation']['id']] = $eTask;
			}
		}

		return $cTaskTodo;

	}

	/**
	 * La durée médiane en pépinière par espèce, en semaines entières, sur la saison et les HISTORY_SEASONS précédentes.
	 * Elle vaut pour toute l'année lue, séries de la saison suivante comprises : une culture sans plantation datée peut
	 * donc sortir à une autre semaine sur la Pépinière de l'année suivante, dont les saisons lues sont décalées d'un an.
	 * Un écart hors des bornes de \aggregate\CultivationSetting est une saisie contradictoire et n'entre pas dans la
	 * médiane, comme dans les agrégats inter-fermes.
	 */
	private static function getMedians(\structure\Structure $eStructure, int $season, \work\Action $eActionSeedling, \work\Action $eActionPlantation): array {

		$cTask = Task::model()
			->select(['cultivation', 'plant', 'plannedWeek', 'doneWeek'])
			->whereStructure($eStructure)
			->whereAction($eActionSeedling)
			->whereSeason('IN', range($season - self::HISTORY_SEASONS, $season))
			->whereCultivation('!=', NULL)
			->getCollection();

		$cTaskFirst = self::getFirstSeedlings($cTask);
		$plantations = self::getPlantations($eStructure, $eActionPlantation, $cTaskFirst->getKeys());

		$gaps = [];

		foreach($cTaskFirst as $cultivationId => $eTask) {

			if(isset($plantations[$cultivationId]) === FALSE) {
				continue;
			}

			$gap = self::countWeeks($eTask['doneWeek'] ?? $eTask['plannedWeek'], $plantations[$cultivationId]);

			if($gap >= \aggregate\CultivationSetting::SEEDLING_GAP_MIN and $gap <= \aggregate\CultivationSetting::SEEDLING_GAP_MAX) {
				$gaps[$eTask['plant']['id']][] = $gap;
			}

		}

		$medians = [];

		foreach($gaps as $plantId => $values) {

			sort($values);
			$middle = intdiv(count($values), 2);

			$medians[$plantId] = (count($values) % 2 === 1) ?
				$values[$middle] :
				intdiv($values[$middle - 1] + $values[$middle], 2);

		}

		return $medians;

	}

	/**
	 * Les outils plateaux posés sur au moins une semaine, chacun avec son plus fort nombre de plateaux (`peak`), du plus
	 * employé au moins employé.
	 */
	private static function getToolsUsed(\Collection $cToolTray, array $weeks): \Collection {

		$peaks = [];

		foreach($weeks as $week) {
			foreach($week['trays'] as $toolId => $trays) {
				$peaks[$toolId] = max($peaks[$toolId] ?? 0, $trays);
			}
		}

		arsort($peaks);

		$cTool = new \Collection();

		foreach($peaks as $toolId => $peak) {
			if($cToolTray->offsetExists($toolId)) {
				$cTool[$toolId] = $cToolTray[$toolId]->merge(['peak' => $peak]);
			}
		}

		return $cTool;

	}

	/**
	 * La semaine qui porte le plus de plateaux, la plus tôt à égalité. Sans aucun plateau, la première semaine occupée.
	 */
	private static function getBusiest(array $weeks): ?string {

		$busiest = NULL;
		$most = -1;

		foreach($weeks as $week => $values) {

			$trays = array_sum($values['trays']);

			if($trays > $most) {
				$busiest = $week;
				$most = $trays;
			}

		}

		return $busiest;

	}

}
?>
