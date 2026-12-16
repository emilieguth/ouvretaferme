<?php
namespace planning;

/**
 * L'écran Récoltes saisi par espèce (`viewPlanningHarvestEntry`) : une ligne par espèce et par unité de la semaine, dont
 * la saisie du jour se répartit entre les séries qui reçoivent. Il lit la liste de l'écran par série
 * (`HarvestWeekLib::get()`, `getOutside()`) et la regroupe, sans autre lecture des récoltes.
 *
 * Une série reçoit quand elle est ouverte et attendue la semaine d'avant, la semaine même ou la suivante, ou qu'elle a
 * été récoltée cette semaine ou la précédente (décidé le 2026-11-30, « ± 1 semaine »). La part de chacune suit sa
 * récolte prévue (`getWeights()`).
 *
 * Un jour se dit réglé à la main quand une de ses parts s'écarte de la répartition automatique (`getSharesSet()`) :
 * aucune colonne ne le garde, les récoltes du jour le disent, et le cadenas de chaque série du détail le montre.
 */
class HarvestPlantLib {

	/**
	 * Les semaines de part et d'autre de la semaine affichée où une culture se propose à « Associer ».
	 */
	const ASSOCIATE_WEEKS = 9;

	/**
	 * Le pas d'arrondi d'une part : le dixième de kilo, la botte ou la pièce.
	 */
	public static function getStep(string $unit): float {

		return match($unit) {
			\series\Task::KG => 0.1,
			\series\Task::UNIT, \series\Task::BUNCH => 1.0,
		};

	}

	/**
	 * Les lignes de la semaine, `[<espèce>-<unité> => ligne]`, dans l'ordre de la liste par série, chaque ligne portant :
	 * - `ePlant` et `unit` ;
	 * - `cCultivation`, les cultures de l'espèce récoltées dans l'unité ou qui y saisissent, et `receiving`, le poids de
	 *   chaque culture qui reçoit (`[culture => poids]`) ;
	 * - `days` et `week`, les quantités de toutes les cultures et du hors série, `weekPrevious`, celles de la semaine
	 *   précédente, et `outside`, celles du hors série ;
	 * - `date`, le jour ouvert, `shares`, la part de chaque culture qui reçoit ce jour-là, `total` leur somme, `auto`,
	 *   la répartition automatique de ce total, et `set`, si le jour est réglé à la main ;
	 * - `sales`, les ventes à venir et le stock de l'espèce, que `prepareSales()` range par ligne ;
	 * - `outsideTime`, `[date]`, le temps du hors série de l'espèce, et `time`, le temps de l'espèce le jour ouvert
	 *   (`getTime()`), les mêmes sur chacune de ses lignes.
	 *
	 * `$cCultivationNext` sont les cultures attendues la semaine suivante que la liste ne lit pas (`getNext()`).
	 * `$unitsAsked`, `[espèce => unité]`, ajoute la ligne d'une unité que l'espèce n'a pas encore cette semaine, celle
	 * d'une saisie du pavé (`prepareOtherUnits()`).
	 */
	public static function get(\structure\Structure $eStructure, string $week, array $days, \Collection $cCultivation, \Collection $cCultivationNext, \Collection $cPlantOutside, array $unitsAsked = []): array {

		$date = array_find_key($days, fn($day) => $day['open']);
		$weeksNear = [toWeek(week_date_starts($week).' - 7 days'), $week, toWeek(week_date_starts($week).' + 7 days')];

		$rows = [];

		foreach([$cCultivation, $cCultivationNext] as $cCultivationListed) {

			foreach($cCultivationListed as $eCultivation) {

				$units = array_unique([
					$eCultivation['harvestUnitWeek'],
					...array_keys($eCultivation['harvestedWeek'])
				]);

				foreach($units as $unit) {

					$row = &self::getRow($rows, $eCultivation['plant'], $unit);

					$row['cCultivation'][$eCultivation['id']] = $eCultivation;

					foreach($eCultivation['harvestedDays'] as $dateHarvested => $quantities) {
						$row['days'][$dateHarvested] = ($row['days'][$dateHarvested] ?? 0.0) + ($quantities[$unit] ?? 0.0);
					}

					$row['weekPrevious'] += $eCultivation['harvestedWeekPrevious'][$unit] ?? 0.0;

					if(
						$unit === $eCultivation['harvestUnitWeek'] and
						self::isReceiving($eCultivation, $weeksNear)
					) {
						$row['receiving'][$eCultivation['id']] = NULL;
					}

					unset($row);

				}

			}

		}

		foreach($cPlantOutside as $ePlant) {

			foreach(array_keys($ePlant['outsideWeek']) as $unit) {

				$row = &self::getRow($rows, $ePlant, $unit);
				// Chaque récolte hors série du jour et son intervention, que la feuille du jour reprend une à une
				$row['outsideEntries'] = $ePlant['outsideEntries'];
				$row['outsideTime'] = $ePlant['outsideTimeDays'];

				foreach($ePlant['outsideDays'] as $dateHarvested => $quantities) {
					$quantity = $quantities[$unit] ?? 0.0;
					$row['outside'][$dateHarvested] = $quantity;
					$row['days'][$dateHarvested] = ($row['days'][$dateHarvested] ?? 0.0) + $quantity;
				}

				$row['weekPrevious'] += $ePlant['outsideWeekPrevious'][$unit] ?? 0.0;

				unset($row);

			}

		}

		self::prepareOtherUnits($rows, $unitsAsked);
		self::prepareWeights($eStructure, $week, $rows);

		foreach($rows as $key => $row) {

			$step = self::getStep($row['unit']);

			$rows[$key]['days'] = array_map(fn($quantity) => round($quantity, 2), array_filter($row['days'], fn($quantity) => round($quantity, 2) !== 0.0));
			ksort($rows[$key]['days']);

			$rows[$key]['week'] = round(array_sum($rows[$key]['days']), 2);
			$rows[$key]['weekPrevious'] = round($row['weekPrevious'], 2);
			$rows[$key]['date'] = $date;

			$shares = [];

			foreach(array_keys($row['receiving']) as $cultivation) {
				$shares[$cultivation] = ($date === NULL) ? 0.0 : round($row['cCultivation'][$cultivation]['harvestedDays'][$date][$row['unit']] ?? 0.0, 2);
			}

			$total = round(array_sum($shares), 2);

			$rows[$key]['shares'] = $shares;
			$rows[$key]['total'] = $total;
			$rows[$key]['auto'] = self::split($total, $row['receiving'], $step);
			$rows[$key]['sharesSet'] = self::getSharesSet($shares, $rows[$key]['auto'], $step);
			$rows[$key]['set'] = in_array(TRUE, $rows[$key]['sharesSet'], TRUE);

		}

		$rowsByPlant = [];

		foreach($rows as $key => $row) {
			$rowsByPlant[$row['ePlant']['id']][$key] = $row;
		}

		foreach($rowsByPlant as $rowsPlant) {

			$time = ($date === NULL) ? 0.0 : self::getTime($rowsPlant, $date);

			foreach(array_keys($rowsPlant) as $key) {
				$rows[$key]['time'] = $time;
			}

		}

		return $rows;

	}

	/**
	 * Une unité où aucune série de l'espèce ne reçoit, celle d'une récolte déjà faite ou celle que le pavé demande
	 * (`$unitsAsked`), se répartit entre les séries qui reçoivent dans une autre unité : la récolte s'ajoute à chacune
	 * dans cette unité, à côté de ses récoltes dans la sienne, qui ne change pas (décidé le 2026-12-08). Une espèce sans
	 * série qui reçoit garde ses lignes telles quelles, et sa saisie part hors série.
	 */
	private static function prepareOtherUnits(array &$rows, array $unitsAsked): void {

		$receiving = [];

		foreach($rows as $row) {
			foreach(array_keys($row['receiving']) as $cultivation) {
				$receiving[$row['ePlant']['id']][$cultivation] = $row['cCultivation'][$cultivation];
			}
		}

		foreach($unitsAsked as $plant => $unit) {

			$ePlant = array_find($rows, fn($row) => $row['ePlant']['id'] === $plant)['ePlant'] ?? NULL;

			if($ePlant !== NULL and isset($receiving[$plant])) {
				self::getRow($rows, $ePlant, $unit);
			}

		}

		foreach($rows as $key => $row) {

			if($row['receiving'] !== [] or isset($receiving[$row['ePlant']['id']]) === FALSE) {
				continue;
			}

			foreach($receiving[$row['ePlant']['id']] as $cultivation => $eCultivation) {
				$rows[$key]['cCultivation'][$cultivation] = $eCultivation;
				$rows[$key]['receiving'][$cultivation] = NULL;
			}

		}

	}

	/**
	 * La ligne d'une espèce et d'une unité, créée à la première culture ou au premier hors série qui la demande.
	 */
	private static function &getRow(array &$rows, \plant\Plant $ePlant, string $unit): array {

		$key = $ePlant['id'].'-'.$unit;

		$rows[$key] ??= [
			'key' => $key,
			'ePlant' => $ePlant,
			'unit' => $unit,
			'step' => self::getStep($unit),
			'cCultivation' => new \Collection(),
			'receiving' => [],
			'days' => [],
			'weekPrevious' => 0.0,
			'outside' => [],
			'outsideEntries' => [],
			'outsideTime' => [],
			'sales' => ['sold' => [], 'stock' => []],
		];

		return $rows[$key];

	}

	/**
	 * Le temps de travail d'une espèce le jour `$date`, en heures, de toutes les personnes : celui de ses cultures, compté
	 * une fois quand une culture récolte dans plusieurs unités, puis celui de son hors série. C'est la colonne Temps.
	 */
	protected static function getTime(array $rowsPlant, string $date): float {

		$time = 0.0;
		$counted = [];

		foreach($rowsPlant as $row) {

			foreach($row['cCultivation'] as $cultivation => $eCultivation) {

				if(isset($counted[$cultivation])) {
					continue;
				}

				$counted[$cultivation] = TRUE;
				$time += $eCultivation['harvestTimeDays'][$date] ?? 0.0;

			}

		}

		$rowFirst = $rowsPlant[array_key_first($rowsPlant)];

		return round($time + ($rowFirst['outsideTime'][$date] ?? 0.0), 6);

	}

	/**
	 * Le temps du pavé, une `Timesheet` par personne, au jour `$date`. La case Temps (`time`) poste les minutes de la
	 * personne connectée, que `HarvestWeekLib::getKeypadInput()` convertit comme sur l'écran par série ; la saisie
	 * détaillée poste celui de chaque personne en heures (`time[<user>]`). Les deux passent par
	 * `HarvestWeekLib::buildTime()` et `checkTimeDay()`, comme une case de l'écran par série, et se refusent avant
	 * toute écriture.
	 */
	public static function buildTime(\structure\Structure $eStructure, string $date, mixed $time): \Collection {

		$time = HarvestWeekLib::getKeypadInput(['time' => $time])['time'] ?? NULL;

		if($time === NULL or $time === []) {
			return new \Collection();
		}

		if($eStructure->hasTime() === FALSE) {
			\series\Timesheet::fail('time.untracked');
			return new \Collection();
		}

		$cTimesheet = HarvestWeekLib::buildTime($eStructure, new \series\Task(), $date, 'add', $time);
		HarvestWeekLib::checkTimeDay($eStructure, new \series\Task(), $cTimesheet, 'add');

		return $cTimesheet;

	}

	/**
	 * Un temps s'écrit sur une récolte : le jour qu'une saisie laisse sans quantité (`$dayAfter`) refuse le sien.
	 */
	public static function checkTime(\Collection $cTimesheet, float $dayAfter): void {

		if($cTimesheet->notEmpty() and round($dayAfter, 2) <= 0.0) {
			\series\Timesheet::fail('time.harvestless');
		}

	}

	/**
	 * Les méthodes de travail de la saisie détaillée (`methods`), celles de la structure pour l'action Récolte, que
	 * `writeMethods()` ajoute aux récoltes qui reçoivent une part.
	 */
	public static function buildMethods(\structure\Structure $eStructure, mixed $methods): array {

		if($methods === NULL or $methods === [] or $methods === '') {
			return [];
		}

		$eTask = new \series\Task([
			'structure' => $eStructure,
			'action' => \work\ActionLib::getByStructure($eStructure, fqn: ACTION_RECOLTE),
		]);

		$eTask->build(['methods'], ['methods' => $methods]);

		return $eTask['methods'] ?? [];

	}

	/**
	 * Les interventions de récolte du jour de l'espèce dans l'unité, qui portent une quantité : celles des cultures
	 * `$cultivations`, ou celles du hors série avec `NULL`.
	 */
	protected static function getTasksHarvested(\structure\Structure $eStructure, \plant\Plant $ePlant, string $unit, string $date, ?array $cultivations): \Collection {

		\series\Harvest::model()
			->whereStructure($eStructure)
			->whereDate($date)
			->whereUnit($unit)
			->whereQuantity('!=', 0.0);

		if($cultivations === NULL) {
			\series\Harvest::model()->whereCultivation(NULL);
		} else {
			\series\Harvest::model()->whereCultivation('IN', $cultivations);
		}

		$cTaskHarvested = \series\Harvest::model()
			->group('task')
			->getColumn('task');

		return \series\Task::model()
			->select([
				'id', 'structure', 'cultivation', 'plant', 'variety', 'methods',
				// Ce que lit le partage d'un temps (`TaskLib::fillDistribution()`)
				'series' => ['area', 'bedWidth']
			])
			->whereId('IN', $cTaskHarvested)
			->whereStructure($eStructure)
			->wherePlant($ePlant)
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * Le temps du pavé, après les quantités, ajouté aux récoltes du jour de l'espèce dans l'unité (`getTasksHarvested()`).
	 * Celui de chaque personne se partage selon la quantité de chacune ce jour-là, comme le temps du panneau Récolter sur
	 * plusieurs séries (`TimesheetLib::writeByTasks()`, clé `harvest`).
	 */
	public static function writeTime(\structure\Structure $eStructure, \plant\Plant $ePlant, string $unit, string $date, ?array $cultivations, \Collection $cTimesheet): void {

		if($cTimesheet->empty()) {
			return;
		}

		$cTask = self::getTasksHarvested($eStructure, $ePlant, $unit, $date, $cultivations);

		if($cTask->empty()) {
			\series\Timesheet::fail('time.harvestless');
			return;
		}

		foreach($cTimesheet as $eTimesheet) {
			\series\TimesheetLib::writeByTasks($cTask, $eTimesheet, $eTimesheet['time'], 'harvest');
		}

	}

	/**
	 * Les méthodes de la saisie détaillée ajoutées aux méthodes de chaque récolte du jour qui reçoit une part
	 * (`getTasksHarvested()`), celles qu'elle porte déjà restant (hypothèse du 2026-12-08, à faire trancher).
	 */
	public static function writeMethods(\structure\Structure $eStructure, \plant\Plant $ePlant, string $unit, string $date, ?array $cultivations, array $methods): void {

		if($methods === []) {
			return;
		}

		foreach(self::getTasksHarvested($eStructure, $ePlant, $unit, $date, $cultivations) as $eTask) {

			$methodsTask = array_values(array_unique(array_merge(array_map(intval(...), $eTask['methods']), $methods)));

			if(count($methodsTask) === count($eTask['methods'])) {
				continue;
			}

			$eTask['methods'] = $methodsTask;

			\series\TaskLib::update($eTask, ['methods']);

		}

	}

	/**
	 * Ce que désigne une saisie du pavé d'une espèce : l'espèce, de la structure, l'unité au schéma, et le jour, de la
	 * semaine `$week` d'une saison de la structure, passé et ouvert (`HarvestWeekLib::getWeekDays()` ouvre le jour
	 * posté). Toutes les routes qui écrivent une espèce répartie passent par là, celles des Récoltes sur la semaine de
	 * l'écran, celles de « + Récolté » sur la semaine choisie dans le pavé, que le constructeur de leur page ne borne pas.
	 *
	 * @return array [l'espèce, l'unité, le jour, les jours de la semaine]
	 */
	public static function getInput(\structure\Structure $eStructure, string $week, array $input): array {

		if(HarvestWeekLib::canHarvest($eStructure) === FALSE) {
			throw new \NotAllowedAction();
		}

		$ePlant = \plant\PlantLib::getById(var_filter($input['plant'] ?? NULL, 'int'))
			->validate('canRead')
			->validateProperty('structure', $eStructure);

		$unit = \series\Task::filter($input['harvestUnit'] ?? NULL, 'harvestUnit', fn() => throw new \NotExpectedAction('Invalid unit'));

		$date = var_filter($input['date'] ?? NULL, '?string');

		if($date === NULL or \Filter::check('date', $date) === FALSE) {
			throw new \NotExpectedAction('Invalid date');
		}

		$days = HarvestWeekLib::getWeekDays($eStructure, $week, $date);

		if(
			isset($days[$date]) === FALSE or
			$days[$date]['open'] === FALSE or
			$days[$date]['future']
		) {
			throw new \NotExpectedAction('Invalid date');
		}

		return [$ePlant, $unit, $date, $days];

	}

	/**
	 * Les lignes de l'écran par espèce pour les espèces `$cPlant` (`get()`), lues comme l'écran les lit, sans les ventes.
	 */
	public static function getRows(\structure\Structure $eStructure, string $week, array $days, \Collection $cPlant, array $unitsAsked = []): array {

		$cCultivation = HarvestWeekLib::get($eStructure, $week, previous: TRUE, cPlant: $cPlant);
		$cPlantOutside = HarvestWeekLib::getOutside($eStructure, $week, cPlant: $cPlant);
		$cCultivationNext = self::getNext($eStructure, $week, $cCultivation, $cPlantOutside);

		return self::get($eStructure, $week, $days, $cCultivation, $cCultivationNext, $cPlantOutside, $unitsAsked);

	}

	/**
	 * Ce que la saisie détaillée du pavé d'une espèce propose dans l'unité `$unit` : ses clés de « Répartition », aucune
	 * quand une seule clé vaut, comme dans « Récolter » (`TaskBatchUi::getHarvestDistribution()`), et les séries qui
	 * reçoivent, entre lesquelles la saisie se réduit (retour 87). Ni l'un ni l'autre quand une seule série reçoit.
	 *
	 * @return array ['distributions' => string[], 'cCultivation' => \Collection]
	 */
	public static function getSpeciesOffered(\structure\Structure $eStructure, string $week, array $days, \plant\Plant $ePlant, string $unit): array {

		$row = self::getRows($eStructure, $week, $days, new \Collection([$ePlant['id'] => $ePlant]), [$ePlant['id'] => $unit])[$ePlant['id'].'-'.$unit] ?? NULL;

		if($row === NULL or count($row['receiving']) < 2) {
			return ['distributions' => [], 'cCultivation' => new \Collection()];
		}

		$cCultivation = new \Collection();

		foreach(array_keys($row['receiving']) as $cultivation) {
			$cCultivation[$cultivation] = $row['cCultivation'][$cultivation];
		}

		return [
			'distributions' => (count($row['distributions']) < 2) ? [] : array_keys($row['distributions']),
			'cCultivation' => $cCultivation,
		];

	}

	/**
	 * Les séries qui reçoivent que la saisie détaillée a gardées cochées (`cultivations`, retour 87), toutes quand rien
	 * n'est posté. Une série qui ne reçoit pas n'est pas un choix du pavé.
	 */
	public static function getReceivingKept(array $row, array $input): array {

		$receiving = array_keys($row['receiving']);
		$kept = $input['cultivations'] ?? [];

		if(is_array($kept) === FALSE) {
			throw new \NotExpectedAction('Invalid cultivations');
		}

		if($kept === []) {
			return $receiving;
		}

		$kept = array_map(fn($cultivation) => (is_string($cultivation) and ctype_digit($cultivation)) ? (int)$cultivation : throw new \NotExpectedAction('Invalid cultivation'), array_values($kept));

		if(array_diff($kept, $receiving) !== []) {
			throw new \NotExpectedAction('Cultivation not receiving');
		}

		return array_values(array_intersect($receiving, $kept));

	}

	/**
	 * La clé de « Répartition » postée par les trois points du pavé d'une espèce, l'une de celles de la ligne
	 * (`getDistributionWeights()`), lue comme celle de « Récolter » (`TaskBatchLib::getHarvestDistribution()`) : une
	 * clé seule ne se choisit pas, et une autre clé n'est pas un choix du pavé. `NULL` sans clé postée, la répartition
	 * suivant alors la récolte prévue.
	 */
	public static function getDistribution(array $row, array $input): ?string {

		$distributions = array_keys($row['distributions']);
		$distribution = $input['distribution'] ?? NULL;

		if($distribution === NULL or count($distributions) < 2) {
			return NULL;
		}

		if(in_array($distribution, $distributions, TRUE) === FALSE) {
			throw new \NotExpectedAction('Invalid distribution');
		}

		return $distribution;

	}

	/**
	 * Ce que le pavé d'une espèce poste en plus de la quantité : les caisses et leur poids, que la saisie convertit en
	 * kilos avant de partager (retour 23), et le stock de la saisie détaillée (retour 27), chaque champ seulement s'il est
	 * posté, `HarvestStockLib::build()` lisant l'absence du stock comme « le stock mémorisé ».
	 *
	 * @return array [l'espèce au poids d'une caisse posté, vide hors caisses ; la quantité en kilos ; les champs postés]
	 */
	public static function buildMore(\plant\Plant $ePlant, string $unit, float $more, array $input): array {

		$ePlantCrate = ($unit === \series\Task::KG) ?
			HarvestWeekLib::buildCrate($ePlant, $input) :
			new \plant\Plant();

		$inputMore = array_intersect_key($input, array_flip(['crate', 'crateWeight', 'stock', 'stockRemember']));

		if($ePlantCrate->empty()) {
			unset($inputMore['crate'], $inputMore['crateWeight']);
		}

		return [$ePlantCrate, HarvestWeekLib::getCrateQuantity($ePlantCrate, $more), $inputMore];

	}

	/**
	 * La saisie du pavé d'une espèce, en ajout, dans la semaine `$week` (`getInput()`) : elle se répartit entre les
	 * séries qui reçoivent (`getSharesAfterMore()`), dans l'unité du pavé quelle que soit la leur, ou part hors série
	 * quand l'espèce n'en a pas. Les caisses se convertissent en kilos avant le partage (retour 23), et le stock de la
	 * saisie détaillée (retour 27) reçoit la quantité. Le temps de la case Mon temps de travail, ou celui de chaque
	 * personne, s'écrit ensuite sur les récoltes du jour qu'elle laisse (`writeTime()`), et ses méthodes s'y ajoutent
	 * (`writeMethods()`).
	 *
	 * Les Récoltes (`harvestWeek:doHarvestSpecies`) et « + Récolté » (`doHarvestCreate` de la Semaine, du Jour et de
	 * l'Année) écrivent par là.
	 *
	 * @return array [l'espèce, l'unité, le jour, les jours de la semaine, les lignes de l'espèce avant l'écriture, les
	 * cultures qui ont reçu, `NULL` hors série]
	 */
	public static function writeSpecies(\structure\Structure $eStructure, string $week, array $input): array {

		[$ePlant, $unit, $date, $days] = self::getInput($eStructure, $week, $input);

		$fw = new \FailWatch();

		$cTimesheet = self::buildTime($eStructure, $date, $input['time'] ?? NULL);
		$methods = self::buildMethods($eStructure, $input['methods'] ?? NULL);

		// Un temps seul laisse la quantité vide, qui se lit 0 : le jour reste tel qu'il est
		$eTask = new \series\Task();
		$eTask->build(['harvestMore'], $input, new \PropertyList('week'));

		$fw->validate();

		[$ePlantCrate, $more, $inputMore] = self::buildMore($ePlant, $unit, $eTask['harvestMore'], $input);

		$fw->validate();

		// Une unité que l'espèce n'a pas encore se répartit entre ses séries qui reçoivent (`prepareOtherUnits()`)
		$rowsBefore = self::getRows($eStructure, $week, $days, new \Collection([$ePlant['id'] => $ePlant]), [$ePlant['id'] => $unit]);

		$row = $rowsBefore[$ePlant['id'].'-'.$unit] ?? NULL;

		if($row === NULL or $row['receiving'] === []) {

			self::checkTime($cTimesheet, ($row['outside'][$date] ?? 0.0) + $more);

			$fw->validate();

			// Les caisses partent telles quelles : `writeOutside()` les convertit lui-même
			if($more !== 0.0 or $cTimesheet->empty()) {

				HarvestWeekLib::writeOutside($eStructure, $ePlant, $days, [
					'date' => $date,
					'harvestMore' => $input['harvestMore'] ?? NULL,
					'harvestUnit' => $unit,
				] + $inputMore);

			}

			$cultivations = NULL;

		} else {

			$cultivations = self::getReceivingKept($row, $input);

			$shares = self::getSharesAfterMore($row, $more, self::getDistribution($row, $input), $cultivations);

			if($shares === NULL) {
				\series\Task::fail('harvestMore.day');
				$fw->validate();
			}

			self::checkTime($cTimesheet, $row['total'] + $more);

			$fw->validate();

			HarvestWeekLib::writeEntries($eStructure, $ePlant, $unit, $days, $date, $row['cCultivation'], $shares, $row['total'], $inputMore, $ePlantCrate, $more);

			$fw->validate();

		}

		self::writeTime($eStructure, $ePlant, $unit, $date, $cultivations, $cTimesheet);
		self::writeMethods($eStructure, $ePlant, $unit, $date, $cultivations, $methods);

		$fw->validate();

		return [$ePlant, $unit, $date, $days, $rowsBefore, $cultivations];

	}

	/**
	 * Les interventions qu'une saisie du pavé d'une espèce vient d'écrire (`writeSpecies()`), avec ce que lisent les
	 * réponses des écrans des interventions : les récoltes du jour des cultures qui ont reçu, ou celles du hors série
	 * avec `NULL`.
	 */
	public static function getTasksWritten(\structure\Structure $eStructure, \plant\Plant $ePlant, string $unit, string $date, ?array $cultivations): \Collection {

		return \series\TaskLib::getByIds(self::getTasksHarvested($eStructure, $ePlant, $unit, $date, $cultivations)->getIds(), properties: \series\Task::getSelection());

	}

	/**
	 * Une culture reçoit quand sa série est ouverte, et qu'elle est attendue en w-1, w ou w+1 (`$weeksNear`), ou
	 * récoltée cette semaine ou la précédente.
	 */
	public static function isReceiving(\series\Cultivation $eCultivation, array $weeksNear): bool {

		if($eCultivation['series']['status'] !== \series\Series::OPEN) {
			return FALSE;
		}

		return (
			array_intersect($eCultivation['harvestWeeksExpected'] ?? [], $weeksNear) !== [] or
			$eCultivation['harvestedDays'] !== [] or
			$eCultivation['harvestedWeekPrevious'] !== []
		);

	}

	/**
	 * Les cultures attendues la semaine suivante dont l'espèce est déjà dans la liste, que la liste ne lit pas : elles
	 * reçoivent sans avoir de ligne dans l'écran par série. Elles n'ont rien récolté cette semaine, et saisissent dans
	 * leur unité principale (`HarvestWeekLib::getEntryUnit()`, sans intervention de la semaine).
	 */
	public static function getNext(\structure\Structure $eStructure, string $week, \Collection $cCultivation, \Collection $cPlantOutside): \Collection {

		$cPlant = new \Collection();

		foreach($cCultivation as $eCultivation) {
			$cPlant[$eCultivation['plant']['id']] = $eCultivation['plant'];
		}

		foreach($cPlantOutside as $ePlant) {
			$cPlant[$ePlant['id']] = $ePlant;
		}

		if($cPlant->empty()) {
			return new \Collection();
		}

		$cCultivationNext = \series\CultivationLib::applyExpectedInWeek(\series\Cultivation::model(), $eStructure, toWeek(week_date_starts($week).' + 7 days'), $cPlant)
			->select(\series\CultivationLib::getHarvestWeekSelection())
			->whereId('NOT IN', $cCultivation->getIds(), if: $cCultivation->notEmpty())
			->getCollection(index: 'id')
			->find(fn($eCultivation) => $eCultivation['series']['status'] === \series\Series::OPEN);

		foreach($cCultivationNext as $eCultivation) {
			$eCultivation['harvestedDays'] = [];
			// Lu par la feuille du jour (`HarvestPlantUi::getDaySheet()`) comme celui d'une culture de la semaine
			$eCultivation['harvestedParts'] = [];
			$eCultivation['harvestedWeek'] = [];
			$eCultivation['harvestedWeekPrevious'] = [];
			$eCultivation['harvestUnitWeek'] = $eCultivation['mainUnit'];
		}

		HarvestWeekLib::prepareNames($cCultivationNext, $week);

		return $cCultivationNext;

	}

	/**
	 * Le poids de chaque culture qui reçoit : sa récolte prévue (`Cultivation::getHarvestExpectedOrTarget()`). Sans
	 * rendement attendu, la moyenne de ceux des cultures de la ligne qui en ont, sinon celle de la saison pour l'espèce
	 * et l'unité principale (le rendement s'exprime dans celle-ci), lue en une requête et seulement si une ligne en a
	 * besoin. Sans aucun rendement, la surface seule ; sans surface sur l'une, le même poids pour toutes.
	 */
	private static function prepareWeights(\structure\Structure $eStructure, string $week, array &$rows): void {

		$missing = [];

		foreach($rows as $row) {
			foreach(array_keys($row['receiving']) as $cultivation) {
				$eCultivation = $row['cCultivation'][$cultivation];
				if($eCultivation['yieldExpected'] === NULL) {
					$missing[$eCultivation['plant']['id']] = $eCultivation['plant'];
				}
			}
		}

		$season = ($missing === []) ? [] : self::getSeasonYields($eStructure, week_year($week), new \Collection($missing));

		foreach($rows as $key => $row) {

			$cultivations = array_keys($row['receiving']);

			$yields = [];

			foreach($cultivations as $cultivation) {
				$eCultivation = $row['cCultivation'][$cultivation];
				if($eCultivation['yieldExpected'] !== NULL) {
					$yields[$eCultivation['mainUnit']][] = $eCultivation['yieldExpected'];
				}
			}

			$weights = [];
			$withArea = TRUE;
			$withYield = TRUE;
			$withDensity = TRUE;

			foreach($cultivations as $cultivation) {

				$eCultivation = $row['cCultivation'][$cultivation];
				$mainUnit = $eCultivation['mainUnit'];

				$area = $eCultivation['series']['area'] ?? $eCultivation['series']['areaTarget'];

				$yield = $eCultivation['yieldExpected'] ??
					(isset($yields[$mainUnit]) ? array_sum($yields[$mainUnit]) / count($yields[$mainUnit]) : NULL) ??
					($season[$eCultivation['plant']['id']][$mainUnit] ?? NULL);

				if($area === NULL) {
					$withArea = FALSE;
				}

				if($yield === NULL) {
					$withYield = FALSE;
				}

				if($eCultivation['density'] === NULL) {
					$withDensity = FALSE;
				}

				$weights[$cultivation] = [$area, $yield];

			}

			$rows[$key]['distributions'] = self::getDistributionWeights($row['cCultivation'], $cultivations, $withArea, $withArea and $withDensity);

			foreach($weights as $cultivation => [$area, $yield]) {

				if($withArea === FALSE) {
					$weights[$cultivation] = 1.0;
				} else if($withYield === FALSE) {
					$weights[$cultivation] = (float)$area;
				} else {
					$weights[$cultivation] = (float)($area * $yield);
				}

			}

			$rows[$key]['receiving'] = $weights;

		}

	}

	/**
	 * Les clés de « Répartition » que le pavé d'une espèce propose dans sa saisie détaillée (`[clé => [culture => poids]]`),
	 * sur les règles de « Récolter » (`TaskBatchLib::getDistributionsByBase()`) : la surface, quand chaque série a la
	 * sienne, le nombre de plants, quand chaque culture a aussi sa densité, et les parts égales, toujours. Une série
	 * sans surface réelle y prend sa surface visée (`areaTarget`, plan §4.4), que « Récolter » ne lit pas
	 * (`TaskLib::fillDistribution()`) : le pavé peut donc offrir la surface là où « Récolter » ne l'offre pas.
	 *
	 * Deux calculs voisins mesurent ainsi la même clé. `TaskBatchLib::fillBases()` mesure une intervention, bornée à sa
	 * variété (la surface et les plants de sa tranche) ; ici se mesure la culture entière, puisque le pavé d'une espèce
	 * ne choisit ni variété ni calibre. Les deux donnent la même surface sur une culture dont toutes les variétés
	 * reçoivent, et seule une intervention bornée à une variété en a une plus petite chez `fillBases()`. Le pavé
	 * n'écrit jamais sur une telle intervention par la répartition (il écrit sur la récolte de la culture sans couple,
	 * `HarvestWeekLib::writeEntries()`), donc l'écart ne touche aucune de ses écritures. Passer par `fillBases()`
	 * demanderait de lire les interventions de chaque culture qui reçoit, pour un résultat que la culture porte déjà.
	 */
	private static function getDistributionWeights(\Collection $cCultivation, array $cultivations, bool $withArea, bool $withPlant): array {

		$distributions = [];

		foreach($cultivations as $cultivation) {

			$eCultivation = $cCultivation[$cultivation];
			$area = $eCultivation['series']['area'] ?? $eCultivation['series']['areaTarget'];

			if($withArea) {
				$distributions['area'][$cultivation] = (float)$area;
			}

			if($withPlant) {
				$distributions['plant'][$cultivation] = (float)($area * $eCultivation['density']);
			}

			$distributions['fair'][$cultivation] = 1.0;

		}

		return $distributions;

	}

	/**
	 * La moyenne des rendements attendus de la saison, `[espèce => [unité principale => rendement]]`.
	 */
	private static function getSeasonYields(\structure\Structure $eStructure, int $season, \Collection $cPlant): array {

		$cCultivation = \series\Cultivation::model()
			->select([
				'plant', 'mainUnit',
				'average' => new \Sql('AVG(yieldExpected)', 'float')
			])
			->whereStructure($eStructure)
			->whereSeason($season)
			->wherePlant('IN', $cPlant)
			->where('yieldExpected IS NOT NULL')
			->group(['plant', 'mainUnit'])
			->getCollection();

		$yields = [];

		foreach($cCultivation as $eCultivation) {
			$yields[$eCultivation['plant']['id']][$eCultivation['mainUnit']] = $eCultivation['average'];
		}

		return $yields;

	}

	/**
	 * Un total partagé selon des poids, `[culture => poids]`, au pas de la ligne et au plus fort reste : chaque part
	 * reçoit les pas entiers de sa proportion, puis les pas restants vont un à un aux plus forts restes, à poids égal
	 * dans l'ordre des cultures. Aucune part n'est négative et les parts font le total. Un total hors pas (une saisie
	 * en bottes de 2,5) laisse un reliquat de moins d'un pas, posé sur la plus grosse part. Des poids tous nuls
	 * valent des poids égaux.
	 */
	public static function split(float $total, array $weights, float $step): array {

		if($weights === []) {
			return [];
		}

		$sum = array_sum($weights);

		if($sum <= 0.0) {
			$weights = array_map(fn() => 1.0, $weights);
			$sum = (float)count($weights);
		}

		$units = (int)floor($total / $step + 0.000001);

		$counts = [];
		$remainders = [];

		foreach($weights as $cultivation => $weight) {
			$quota = $units * $weight / $sum;
			$counts[$cultivation] = (int)floor($quota + 0.000001);
			$remainders[$cultivation] = $quota - $counts[$cultivation];
		}

		$order = array_keys($weights);
		$position = array_flip($order);

		usort($order, fn($a, $b) => [$remainders[$b], $weights[$b], $position[$a]] <=> [$remainders[$a], $weights[$a], $position[$b]]);

		$left = $units - array_sum($counts);

		foreach(array_slice($order, 0, max(0, $left)) as $cultivation) {
			$counts[$cultivation]++;
		}

		$shares = array_map(fn($count) => round($count * $step, 2), $counts);

		$gap = round($total - array_sum($shares), 2);

		if($gap !== 0.0) {
			$largest = array_search(max($shares), $shares, TRUE);
			$shares[$largest] = round($shares[$largest] + $gap, 2);
		}

		return $shares;

	}

	/**
	 * Les parts qui s'écartent de la répartition automatique d'un demi-pas ou plus. Le partage au plus fort reste rend
	 * toujours les mêmes parts pour un même total, donc tout écart vient d'un réglage. L'écriture la lit pour répartir
	 * une saisie de plus, l'écran pour ouvrir les cadenas d'un jour réglé à la main.
	 */
	public static function getSharesSet(array $shares, array $auto, float $step): array {

		$set = [];

		foreach($shares as $cultivation => $share) {
			$set[$cultivation] = (abs($share - $auto[$cultivation]) >= $step / 2 - 0.000001);
		}

		return $set;

	}

	/**
	 * Les parts d'un jour après une saisie de plus (`$more`, négative pour un retrait) : un jour automatique se répartit
	 * de nouveau selon les poids, ceux de la clé choisie aux trois points du pavé (`$distribution`, `getDistribution()`)
	 * ou la récolte prévue sans clé, un jour réglé à la main garde ses proportions (décidé le 2026-11-30). Rend `NULL`
	 * quand le jour passerait sous zéro.
	 *
	 * La clé ne change pas la répartition automatique à laquelle se juge un cadenas (`auto`, `getSharesSet()`), qui
	 * reste celle de la récolte prévue : elle ne choisit que le partage de l'ajout, et un jour réglé à la main
	 * l'ignore, ses parts restant celles que l'utilisateur a fixées.
	 *
	 * Réduite à certaines séries (`$kept`, `getReceivingKept()`, retour 87), la saisie ne touche que leurs parts, qui se
	 * répartissent de nouveau entre elles ; celles des autres ne bougent pas, comme après le « + » d'une série du détail
	 * (`getSharesAfterSeries()`).
	 */
	public static function getSharesAfterMore(array $row, float $more, ?string $distribution = NULL, ?array $kept = NULL): ?array {

		$step = self::getStep($row['unit']);

		$reduced = ($kept !== NULL and count($kept) < count($row['receiving']));
		$shares = $reduced ? array_intersect_key($row['shares'], array_flip($kept)) : $row['shares'];

		$before = round(array_sum($shares), 2);
		$total = round($before + $more, 2);

		if($total < 0.0) {
			return NULL;
		}

		if($row['set'] and $before > 0.0) {
			$weights = $shares;
		} else if($distribution === NULL) {
			$weights = $row['receiving'];
		} else {
			$weights = $row['distributions'][$distribution];
		}

		if($reduced) {
			return array_replace($row['shares'], self::split($total, array_intersect_key($weights, $shares), $step));
		} else {
			return self::split($total, $weights, $step);
		}

	}

	/**
	 * Les parts d'un jour après une saisie sur une seule série du détail (`$more`, négative pour un retrait) : la sienne
	 * prend l'ajout, les autres ne bougent pas. Rend `NULL` quand sa part passerait sous zéro.
	 */
	public static function getSharesAfterSeries(array $row, int $cultivation, float $more): ?array {

		$shares = $row['shares'];
		$shares[$cultivation] = round($shares[$cultivation] + $more, 2);

		if($shares[$cultivation] < 0.0) {
			return NULL;
		}

		return $shares;

	}

	/**
	 * Les ventes à venir et le stock de chaque ligne. Une quantité vendue dans une unité qui se convertit dans celle de la
	 * ligne y entre convertie (`converted`), avec l'unité d'origine dessous ; les autres restent sur la première ligne de
	 * l'espèce, telles quelles.
	 */
	public static function prepareSales(array &$rows, array $sales): void {

		$first = [];

		foreach($rows as $key => $row) {

			$plant = $row['ePlant']['id'];
			$first[$plant] ??= $key;

			$eUnitRow = new \product\Unit(['fqn' => \product\UnitLib::getFqnByHarvestUnit($row['unit'])]);

			foreach(['sold', 'stock'] as $type) {

				foreach($sales[$plant][$type] ?? [] as $unit => $entry) {

					$conversion = $entry['unit']->empty() ? NULL : \product\UnitLib::getConversion($entry['unit'], $eUnitRow);

					if($conversion === NULL) {
						continue;
					}

					if($entry['unit']['fqn'] === $eUnitRow['fqn']) {
						$rows[$key]['sales'][$type][$unit] = $entry;
						continue;
					}

					$rows[$key]['sales'][$type][$unit] = $entry + [
						'converted' => round($entry['value'] * $conversion, 1),
						'unitRow' => $row['unit'],
					];

				}

			}

		}

		foreach($sales as $plant => $byType) {

			if(isset($first[$plant]) === FALSE) {
				continue;
			}

			foreach($byType as $type => $entries) {
				foreach($entries as $unit => $entry) {

					$placed = array_any($rows, fn($row) => $row['ePlant']['id'] === $plant and isset($row['sales'][$type][$unit]));

					if($placed === FALSE) {
						$rows[$first[$plant]]['sales'][$type][$unit] = $entry;
					}

				}
			}

		}

	}

	/**
	 * Les cultures qu'« Associer » propose pour des espèces, `[espèce => cultures]` : ouvertes, et attendues à
	 * `ASSOCIATE_WEEKS` semaines au plus de la semaine affichée, ou sans période prévue. Une seule requête pour
	 * toutes les espèces.
	 */
	public static function getAssociate(\structure\Structure $eStructure, string $week, \Collection $cPlant): array {

		if($cPlant->empty()) {
			return [];
		}

		$first = toWeek(week_date_starts($week).' - '.self::ASSOCIATE_WEEKS.' weeks');
		$last = toWeek(week_date_starts($week).' + '.self::ASSOCIATE_WEEKS.' weeks');
		$year = week_year($week);

		$cCultivation = \series\Cultivation::model()
			->select(\series\CultivationLib::getHarvestWeekSelection())
			->whereStructure($eStructure)
			->wherePlant('IN', $cPlant)
			->whereSeason('IN', [$year - 1, $year, $year + 1])
			->getCollection(index: 'id')
			->find(fn($eCultivation) => (
				$eCultivation['series']['status'] === \series\Series::OPEN and
				self::isNearWeek($eCultivation['harvestWeeksExpected'] ?? [], $first, $last)
			));

		HarvestWeekLib::prepareNames($cCultivation, $week);

		$associate = [];

		foreach($cCultivation as $eCultivation) {
			$associate[$eCultivation['plant']['id']] ??= new \Collection();
			$associate[$eCultivation['plant']['id']][$eCultivation['id']] = $eCultivation;
		}

		return $associate;

	}

	// Les semaines `YYYY-Www` se comparent comme du texte.
	private static function isNearWeek(array $weeks, string $first, string $last): bool {

		if($weeks === []) {
			return TRUE;
		}

		return array_any($weeks, fn($week) => $week >= $first and $week <= $last);

	}

}
?>
