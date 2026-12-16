<?php
namespace aggregate;

/**
 * Reconstruit les tables du tableau de bord maraîchage d'un groupe depuis les tables vives.
 *
 * Demandé le 19/09/2026 (« travailler les performances avec une fonctionnalité
 * d'agrégation pour les données qui sont affichées là »). L'écran lisait à chaque affichage les
 * séries, les cultures, les emplacements et les feuilles de temps de toutes les fermes du groupe :
 * 1,3 à 2,2 s mesurées sur 6388 et 6375.
 *
 * Deux passages, demandés le même jour (« Modifier le cron pour qu'il ne recalcule
 * que l'année en cours », « années suivantes jamais calculées ») :
 * - projectNight(), la nuit, ne refait que la saison et l'année civile en cours, et le 1er janvier
 *   aussi l'année écoulée (« Le 1er janvier refait l'année écoulée », 19/09/2026) : le
 *   calcul du 31/12 passe à 4 h, et ce qui est saisi plus tard ce jour-là manquerait à l'année
 *   close. Passé cette nuit, le cron ne touche plus une année close ;
 * - projectAll(), par la reprise `aggregate/configure/vegetable`, refait tout jusqu'à l'année en
 *   cours, pour peupler les tables ou les rebâtir quand leur format change.
 * Aucune saison à venir n'est jamais écrite.
 *
 * Le partage des rôles est celui de CultivationProjectionLib : ici, ce qui ne dépend que d'une
 * ferme et d'une saison ; dans `series\VegetableDashboardLib`, tout ce qui dépend du groupe
 * (population, seuil de séries, plancher). C'est pourquoi aucune ferme n'est écartée ici, ni par
 * son statut, ni par son consentement : l'écran n'en écarte aucune.
 */
class VegetableProjectionLib {

	// Fermes lues par passage. Une ferme porte jusqu'à quelques milliers de cultures, et les espèces
	// se regroupent en PHP : un paquet borne la mémoire du passage, pas sa durée.
	private const STRUCTURES = 500;

	/** Le passage de la nuit : chacune des années de getYearsForNight(), l'année écoulée d'abord. */
	public static function projectNight(): array {

		$counts = [];

		foreach(self::getYearsForNight(\Clock::date()) as $year) {
			$counts[$year] = self::project($year);
		}

		return $counts;

	}

	/** L'année de `$date`, précédée de l'année écoulée quand `$date` est un 1er janvier. */
	public static function getYearsForNight(string $date): array {

		$year = (int)substr($date, 0, 4);

		if(substr($date, 5) === '01-01') {
			return [$year - 1, $year];
		}

		return [$year];

	}

	/**
	 * Refait la saison et l'année civile `$year` sans jamais interrompre l'écran.
	 *
	 * Même mécanique que CultivationProjectionLib::project() : la version neuve s'écrit hors
	 * ligne, à côté de celle que l'écran sert, et prend sa place d'un coup sous une transaction.
	 * Seules les lignes de `$year` sont remplacées.
	 */
	public static function project(int $year): array {
		return self::rebuild($year);
	}

	/** Refait tout, de la première saison à l'année en cours, sans jamais interrompre l'écran. */
	public static function projectAll(): array {
		return self::rebuild(NULL);
	}

	/**
	 * Refait tout de suite, et en ligne, les lignes de quelques fermes jusqu'à l'année en cours.
	 *
	 * Pour ce qui ne peut pas attendre la nuit : les tests qui lisent l'écran d'un groupe. Les
	 * lignes des autres fermes ne bougent pas.
	 */
	public static function projectStructures(\Collection $cStructure): array {

		if($cStructure->empty()) {
			return ['plan' => 0, 'species' => 0, 'hours' => 0];
		}

		VegetablePlan::model()->beginTransaction();

			VegetablePlanLib::deleteByStructures($cStructure);
			VegetableSpeciesLib::deleteByStructures($cStructure);
			VegetableHoursLib::deleteByStructures($cStructure);

			$counts = self::write($cStructure, TRUE, NULL);

		VegetablePlan::model()->commit();

		return $counts;

	}

	/** La saison et l'année civile `$year`, ou toutes jusqu'à l'année en cours si `$year` est `NULL`. */
	private static function rebuild(?int $year): array {

		// Reliquat d'un passage interrompu, de n'importe quelle saison : une version que personne
		// n'a jamais servie, et qu'un passage borné à une autre saison ne publierait jamais.
		VegetablePlanLib::deleteOffline();
		VegetableSpeciesLib::deleteOffline();
		VegetableHoursLib::deleteOffline();

		$structures = \structure\Structure::model()
			->select('id')
			->getColumn('id');

		$totals = ['plan' => 0, 'species' => 0, 'hours' => 0];

		foreach(array_chunk($structures, self::STRUCTURES) as $chunk) {

			$counts = self::write(new \Collection(array_map(fn(int $id) => new \structure\Structure(['id' => $id]), $chunk)), FALSE, $year);

			$totals['plan'] += $counts['plan'];
			$totals['species'] += $counts['species'];
			$totals['hours'] += $counts['hours'];

		}

		self::publish($year);

		return $totals;

	}

	/**
	 * Chaque structure du paquet se lit dans sa base, les séries étant un package de structure, et
	 * les lignes du paquet s'écrivent ensemble.
	 */
	private static function write(\Collection $cStructure, bool $online, ?int $year): array {

		$cVegetablePlan = new \Collection();
		$cVegetableSpecies = new \Collection();
		$cVegetableHours = new \Collection();

		// Une base qui ne se lit pas, en retard sur une migration, n'arrête pas les autres : ses lignes manquent au
		// tableau jusqu'au passage suivant.
		$read = \structure\StructureLib::runByStructures($cStructure, function(\structure\Structure $eStructure) use($online, $year) {

			try {

				// Une transaction pour que les lectures d'une structure voient le même instantané : une
				// série créée entre la lecture des séries et celle des cultures laisserait une culture
				// sans sa ligne de plan.
				\series\Series::model()->beginTransaction();

				try {

					return [
						self::getPlan($eStructure, $online, $year),
						self::getSpecies($eStructure, $online, $year),
						self::getHours($eStructure, $online, $year)
					];

				} finally {
					// Des lectures seules : `rollBack()` défairait aussi la transaction de `projectStructures()`.
					\series\Series::model()->commit();
				}

			} catch(\Throwable $e) {

				trigger_error('Tableau maraîchage non lu pour la structure #'.$eStructure['id'].' : '.$e->getMessage(), E_USER_WARNING);

				return NULL;

			}

		});

		foreach(array_filter($read, fn(?array $readings) => $readings !== NULL) as [$cVegetablePlanStructure, $cVegetableSpeciesStructure, $cVegetableHoursStructure]) {
			$cVegetablePlan->mergeCollection($cVegetablePlanStructure);
			$cVegetableSpecies->mergeCollection($cVegetableSpeciesStructure);
			$cVegetableHours->mergeCollection($cVegetableHoursStructure);
		}

		VegetablePlanLib::createCollection($cVegetablePlan);
		VegetableSpeciesLib::createCollection($cVegetableSpecies);
		VegetableHoursLib::createCollection($cVegetableHours);

		return [
			'plan' => $cVegetablePlan->count(),
			'species' => $cVegetableSpecies->count(),
			'hours' => $cVegetableHours->count()
		];

	}

	/** L'égalité à `$year`, ou toutes les saisons jusqu'à l'année en cours : jamais une saison à venir. */
	private static function getSeasonCondition(?int $year): array {

		if($year === NULL) {
			return ['<=', \Clock::year()];
		}

		return ['=', $year];

	}

	/**
	 * Les jours de l'année civile `$year`, ou tous jusqu'à la fin de l'année en cours.
	 *
	 * ⚠️ Une borne sur la date et non `YEAR(date)` : l'index `[structure, date]` des feuilles de
	 * temps ne sert pas une fonction appliquée à sa colonne.
	 */
	private static function getDateCondition(?int $year): array {

		if($year === NULL) {
			return ['<=', \Clock::year().'-12-31'];
		}

		$model = \series\Timesheet::model();

		return ['BETWEEN', new \Sql($model->format($year.'-01-01').' AND '.$model->format($year.'-12-31'))];

	}

	/**
	 * Met la version préparée en ligne à la place de la précédente, pour `$year` ou pour tout.
	 *
	 * Sous une seule transaction : entre la suppression de l'ancienne et la promotion de la
	 * nouvelle, l'écran n'aurait rien à lire, et les trois tables doivent changer ensemble pour
	 * que ses cartes décrivent la même nuit.
	 */
	protected static function publish(?int $year): void {

		VegetablePlan::model()->beginTransaction();

			VegetablePlanLib::deleteOnline($year);
			VegetableSpeciesLib::deleteOnline($year);
			VegetableHoursLib::deleteOnline($year);

			VegetablePlanLib::publish($year);
			VegetableSpeciesLib::publish($year);
			VegetableHoursLib::publish($year);

		VegetablePlan::model()->commit();

	}

	/**
	 * Une ligne par ferme et par saison où elle a au moins une série.
	 *
	 * ⚠️ `series IS NOT NULL` écarte les emplacements d'une intervention seule : ils portent la
	 * même surface que la série qui les a produits, et les compter la doublerait.
	 */
	protected static function getPlan(\structure\Structure $eStructure, bool $online, ?int $year): \Collection {

		$cSeries = \series\Series::model()
			->select([
				'structure' => new \Sql('m1.structure', 'int'),
				'season' => new \Sql('m1.season', 'int'),
				'series' => new \Sql('COUNT(*)', 'int')
			])
			->where('m1.structure', $eStructure)
			->where('m1.season', ...self::getSeasonCondition($year))
			->group([new \Sql('m1.structure'), new \Sql('m1.season')])
			->getCollection();

		// Groupées aussi par espèce : les espèces de référence distinctes se comptent ensuite en PHP,
		// sur la lecture de `plant`.
		$cCultivation = \series\Cultivation::model()
			->select([
				'structure' => new \Sql('m1.structure', 'int'),
				'season' => new \Sql('m1.season', 'int'),
				'plant' => new \Sql('m1.plant', 'int'),
				'cultivations' => new \Sql('COUNT(*)', 'int'),
				'harvested' => new \Sql('COALESCE(SUM(m1.harvested > 0), 0)', 'int')
			])
			->where('m1.structure', $eStructure)
			->where('m1.season', ...self::getSeasonCondition($year))
			->group([new \Sql('m1.structure'), new \Sql('m1.season'), new \Sql('m1.plant')])
			->getCollection();

		$cPlantByStructure = \plant\PlantLib::getByStructures(self::getIdsByStructure($cCultivation, 'plant'), ['reference']);

		// Groupés aussi par jardin : la surface sous abri se somme ensuite en PHP, sur la lecture de
		// `mode`, une jointure ne traversant pas la base commune et la base d'une structure.
		$cPlace = \series\Place::model()
			->select([
				'structure' => new \Sql('m1.structure', 'int'),
				'season' => new \Sql('m1.season', 'int'),
				'plot' => new \Sql('m1.plot', 'int'),
				'area' => new \Sql('SUM(m1.area)', 'float')
			])
			->where('m1.structure', $eStructure)
			->where('m1.season', ...self::getSeasonCondition($year))
			->where('m1.series IS NOT NULL')
			->where('m1.area > 0')
			->group([new \Sql('m1.structure'), new \Sql('m1.season'), new \Sql('m1.plot')])
			->getCollection();

		$cPlotByStructure = \map\PlotLib::getByStructures(self::getIdsByStructure($cPlace, 'plot'), ['mode']);

		$plan = [];

		foreach($cSeries as $eSeries) {

			$plan[$eSeries['structure'].'-'.$eSeries['season']] = new VegetablePlan([
				'structure' => new \structure\Structure(['id' => $eSeries['structure']]),
				'season' => $eSeries['season'],
				'series' => $eSeries['series'],
				'cultivations' => 0,
				'harvested' => 0,
				'species' => 0,
				'area' => 0.0,
				'greenhouse' => 0.0,
				'online' => $online
			]);

		}

		$species = [];

		// Une culture et un emplacement portent toujours la saison de leur série (0 écart mesuré par
		// l'architecte le 19/09/2026) : leur ligne existe donc déjà.
		foreach($cCultivation as $eCultivation) {

			$key = $eCultivation['structure'].'-'.$eCultivation['season'];
			$ePlantReference = $cPlantByStructure[$eCultivation['structure']][$eCultivation['plant']]['reference'];

			$eVegetablePlan = $plan[$key];
			$eVegetablePlan['cultivations'] += $eCultivation['cultivations'];
			$eVegetablePlan['harvested'] += $eCultivation['harvested'];

			if($ePlantReference->notEmpty()) {
				$species[$key][$ePlantReference['id']] = TRUE;
			}

		}

		foreach($species as $key => $referenceIds) {
			$plan[$key]['species'] = count($referenceIds);
		}

		foreach($cPlace as $ePlace) {

			$eVegetablePlan = $plan[$ePlace['structure'].'-'.$ePlace['season']];
			$eVegetablePlan['area'] += $ePlace['area'];

			if($cPlotByStructure[$ePlace['structure']][$ePlace['plot']]['mode'] === \map\Plot::GREENHOUSE) {
				$eVegetablePlan['greenhouse'] += $ePlace['area'];
			}

		}

		return new \Collection(array_values($plan));

	}

	/** Une ligne par ferme, saison et espèce de référence cultivée. */
	protected static function getSpecies(\structure\Structure $eStructure, bool $online, ?int $year): \Collection {

		$cCultivation = \series\Cultivation::model()
			->select([
				'structure' => new \Sql('m1.structure', 'int'),
				'season' => new \Sql('m1.season', 'int'),
				'plant' => new \Sql('m1.plant', 'int'),
				'harvestMonthsExpected'
			])
			->where('m1.structure', $eStructure)
			->where('m1.season', ...self::getSeasonCondition($year))
			->getCollection();

		$cPlantByStructure = \plant\PlantLib::getByStructures(self::getIdsByStructure($cCultivation, 'plant'), ['reference']);

		$species = [];

		foreach($cCultivation as $eCultivation) {

			$ePlantReference = $cPlantByStructure[$eCultivation['structure']][$eCultivation['plant']]['reference'];

			if($ePlantReference->empty()) {
				continue;
			}

			$key = $eCultivation['structure'].'-'.$eCultivation['season'].'-'.$ePlantReference['id'];

			$species[$key] ??= [
				'structure' => $eCultivation['structure'],
				'season' => $eCultivation['season'],
				'plant' => $ePlantReference['id'],
				'cultivations' => 0,
				'months' => []
			];

			$species[$key]['cultivations']++;

			foreach(($eCultivation['harvestMonthsExpected'] ?? []) as $month) {

				// Les mois débordent sur l'année suivante : seuls ceux de la saison de la culture
				// vont sur sa ligne, les autres appartiennent au calendrier de la saison voisine.
				if(str_starts_with($month, $eCultivation['season'].'-')) {
					$species[$key]['months'][(int)substr($month, 5, 2)] = TRUE;
				}

			}

		}

		$cVegetableSpecies = new \Collection();

		foreach($species as $values) {

			$months = array_keys($values['months']);
			sort($months);

			$cVegetableSpecies[] = new VegetableSpecies([
				'structure' => new \structure\Structure(['id' => $values['structure']]),
				'season' => $values['season'],
				'plant' => new \reference\Plant(['id' => $values['plant']]),
				'cultivations' => $values['cultivations'],
				'months' => $months,
				'online' => $online
			]);

		}

		return $cVegetableSpecies;

	}

	/**
	 * Une ligne par ferme, année civile et `fqn` de catégorie.
	 *
	 * Le chiffre de tête se lit sur ces mêmes lignes : aucune heure n'en est écartée, sans quoi il
	 * ne serait plus le temps total de la ferme.
	 */
	protected static function getHours(\structure\Structure $eStructure, bool $online, ?int $year): \Collection {

		// Groupé par catégorie, puis par `fqn` en PHP : deux catégories d'une même structure peuvent
		// porter le même `fqn`, ou n'en porter aucun, et leur temps va alors sur la même ligne.
		$cTimesheet = \series\Timesheet::model()
			->join(\series\Task::model(), 'm1.task = m2.id')
			->select([
				'structure' => new \Sql('m1.structure', 'int'),
				'year' => new \Sql('YEAR(m1.date)', 'int'),
				'category' => new \Sql('m2.category', 'int'),
				'hours' => new \Sql('SUM(m1.time)', 'float')
			])
			->where('m1.structure', $eStructure)
			->where('m1.date', ...self::getDateCondition($year))
			->where('m1.time > 0')
			->group([new \Sql('m1.structure'), new \Sql('YEAR(m1.date)'), new \Sql('m2.category')])
			->getCollection();

		$cCategoryByStructure = \work\CategoryLib::getByStructures(self::getIdsByStructure($cTimesheet, 'category'), ['fqn']);

		$hours = [];

		foreach($cTimesheet as $eTimesheet) {

			$fqn = $cCategoryByStructure[$eTimesheet['structure']][$eTimesheet['category']]['fqn'];

			// json_encode() distingue un `fqn` absent d'un `fqn` vide.
			$key = $eTimesheet['structure'].'-'.$eTimesheet['year'].'-'.json_encode($fqn);

			$hours[$key] ??= [
				'structure' => $eTimesheet['structure'],
				'year' => $eTimesheet['year'],
				'fqn' => $fqn,
				'hours' => 0.0
			];

			$hours[$key]['hours'] += $eTimesheet['hours'];

		}

		$cVegetableHours = new \Collection();

		foreach($hours as $values) {

			$cVegetableHours[] = new VegetableHours([
				'structure' => new \structure\Structure(['id' => $values['structure']]),
				'year' => $values['year'],
				'fqn' => $values['fqn'],
				'hours' => $values['hours'],
				'online' => $online
			]);

		}

		return $cVegetableHours;

	}

	/** `[id de structure => [id, …]]` des valeurs de `$property`, sur des lignes qui portent `structure` en `int`. */
	private static function getIdsByStructure(\Collection $c, string $property): array {

		$ids = [];

		foreach($c as $e) {
			$ids[$e['structure']][$e[$property]] = $e[$property];
		}

		return array_map(array_values(...), $ids);

	}

}
?>
