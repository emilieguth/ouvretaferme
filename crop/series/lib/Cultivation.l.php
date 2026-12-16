<?php
namespace series;

class CultivationLib extends CultivationCrud {

	use \Notifiable;

	public static function getPropertiesCreate(?string $origin = NULL): array {

		$properties = [];

		if($origin === 'api') {
			$properties[] = 'series';
		}

		$properties = array_merge($properties, ['plant', 'distance', 'density', 'rows', 'plantSpacing', 'rowSpacing', 'seedling', 'seedlingSeeds', 'yieldExpected', 'mainUnit', 'harvestPeriodExpected', 'harvestMonthsExpected', 'harvestWeeksExpected', 'varietiesUnit', 'varietiesTool', 'varieties']);

		if($origin !== 'api') {
			$properties[] = 'stagger';
			$properties[] = 'actions';
		}

		return $properties;
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {

		$properties = ['yieldExpected', 'mainUnit', 'unitWeight', 'bunchWeight', 'harvestPeriodExpected', 'harvestMonthsExpected', 'harvestWeeksExpected', 'plant', 'distance', 'density', 'rows', 'plantSpacing', 'rowSpacing', 'seedling', 'seedlingSeeds', 'varietiesUnit', 'varietiesTool', 'varieties'];

		if($origin !== 'api') {
			$properties[] = 'stagger';
			$properties[] = 'actions';
		}

		return $properties;

	}

	// Une production neuve n'a pas de mode d'implantation (décidé le 2026-12-05) : sa frise, son implantation, sa récolte
	// et ses prix de vente attendent le premier choix (SeriesUi::addFromPlant()), qui pose aussi ses graines
	// (Cultivation.changeSeedling())
	public static function getNew(Series $eSeries, \plant\Plant $ePlant): Cultivation {

		$eSeries->expects(['structure', 'season', 'area', 'length']);
		
		return new Cultivation([
			'structure' => $eSeries['structure'],
			'plant' => $ePlant,
			'cTray' => \work\ToolLib::getTraysByStructure($eSeries['structure']),
			'cSlice' => new \Collection(),
			'series' => $eSeries,
			'season' => $eSeries['season'],
			'sequence' => new \sequence\Sequence(),
			'varietiesUnit' => Cultivation::PERCENT,
			'varietiesTool' => new \work\Tool(),
			'seedling' => NULL,
			'seedlingSeeds' => NULL,
			'distance' => Cultivation::SPACING,
			'density' => NULL,
			'rows' => NULL,
			'rowSpacing' => NULL,
			'plantSpacing' => NULL,
			'stagger' => FALSE,
			'area' => $eSeries['area'],
			'length' => $eSeries['length'],
			'harvestPeriodExpected' => Cultivation::MONTH,
			'harvestedByUnit' => [],
			'mainUnit' => Cultivation::model()->getDefaultValue('mainUnit')
		]);

	}

	/**
	 * Remplit une série et sa culture neuves d'après un créneau de la bibliothèque, sans rien écrire :
	 * la structure relit, corrige et poste, `build()` valide.
	 *
	 * Du créneau ne se gardent ici que le mode (getModeOfSlot()), l'origine du plant et la semaine
	 * d'implantation ; la pépinière et la récolte se posent ensuite, reprises du même créneau par
	 * prepareFromSheetWeeks(). La saison est celle que l'appelant a posée sur la série : la semaine du
	 * créneau est un index sur cette année. $action et $seedling sont ceux des filtres de la page qui a
	 * servi le créneau. La longueur et l'emplacement ne se posent pas ici, ils restent à la
	 * structure, et la densité se choisit dans le formulaire parmi celles de
	 * \plant\CommunityLib::getDensitiesBySeries().
	 */
	public static function prepareFromSlot(Series $eSeries, Cultivation $eCultivation, array $slot, string $action, ?string $seedling, \plant\Variety $eVariety): void {

		$eSeries->expects(['season']);

		$eSeries['mode'] = self::getModeOfSlot($slot['modes']);

		$eCultivation['seedling'] = match($action) {
			Cultivation::SOWING => Cultivation::SOWING,
			Cultivation::PLANTING => $seedling,
		};

		$week = self::getWeekOfSeason($eSeries['season'], $slot['startWeek']['median']);

		$eCultivation['actions'] = match($action) {
			Cultivation::SOWING => [ACTION_SEMIS_DIRECT => $week],
			Cultivation::PLANTING => [ACTION_PLANTATION => $week],
		};

		self::prepareVariety($eCultivation, $eVariety);

	}

	/**
	 * Le mode d'une série créée sur un créneau de la bibliothèque : le plus pratiqué du créneau, plein champ
	 * à égalité, et jamais le mixte dont un créneau ne dit rien. Les créneaux de la frise qui ouvrent une
	 * création le portent aussi (\plant\CommunityLib::prepareSheetSlotsCreate()), pour dire avant le clic ce que
	 * le formulaire recevra.
	 */
	public static function getModeOfSlot(array $modes): string {

		return (($modes[Series::GREENHOUSE] ?? 0) > ($modes[Series::OPEN_FIELD] ?? 0)) ?
			Series::GREENHOUSE :
			Series::OPEN_FIELD;

	}

	/**
	 * La pépinière et la récolte d'un créneau, posées telles que la page les montre, en semaines médianes de
	 * la saison de la série : la série reprend ce que la page affiche, depuis la fiche d'une variété (décidé
	 * le 2026-11-06) comme depuis une espèce (décidé le 2026-12-06), sans les recompter en durées. Une étape
	 * dont le créneau n'a pas de médiane reste à choisir.
	 */
	public static function prepareFromSheetWeeks(Series $eSeries, Cultivation $eCultivation, array $slot): void {

		$season = $eSeries['season'];

		if($eCultivation['seedling'] === Cultivation::YOUNG_PLANT and $slot['seedlingWeek'] !== NULL) {
			$eCultivation['actions'] = [ACTION_SEMIS_PEPINIERE => self::getWeekOfSeason($season, $slot['seedlingWeek']['median'])] + $eCultivation['actions'];
		}

		if($slot['harvestFrom'] !== NULL and $slot['harvestTo'] !== NULL) {

			$weeks = array_map(
				fn($index) => self::getWeekOfSeason($season, $index),
				range($slot['harvestFrom']['median'], max($slot['harvestFrom']['median'], $slot['harvestTo']['median']))
			);

			$eCultivation['harvestPeriodExpected'] = Cultivation::WEEK;
			$eCultivation['harvestWeeksExpected'] = $weeks;
			$eCultivation['harvestMonthsExpected'] = \util\DateLib::convertWeeksToMonths($weeks);

		}

	}

	/**
	 * Pose une variété seule sur la culture d'un formulaire de création. Une variété sans id est une
	 * variété que la structure n'a pas : le formulaire la crée par son nom (`variety = new`,
	 * `varietyCreate`, SliceLib::prepare()). Une variété sans nom ne pose rien.
	 */
	public static function prepareVariety(Cultivation $eCultivation, \plant\Variety $eVariety): void {

		if($eVariety->offsetExists('name')) {

			$eCultivation['cSlice'] = new \Collection([
				new \sequence\Slice([
					'variety' => $eVariety,
					'partPercent' => 100,
				])
			]);

		}

	}

	/**
	 * Un index de semaine compté sur la saison, au format des champs de semaine. L'axe a 52 semaines,
	 * comme celui du créneau d'où vient l'index : la 53e d'une année qui en a une n'en sort jamais.
	 */
	public static function getWeekOfSeason(int $season, int $index): string {

		$position = (($index - 1) % 52 + 52) % 52;
		$year = $season + intdiv($index - 1 - $position, 52);

		return $year.'-W'.sprintf('%02d', $position + 1);

	}

	/**
	 * Les densités que la structure a déjà pratiquées sur cette espèce, à la largeur de planche et au
	 * mode de la série posée, les plus employées d'abord puis les plus récentes.
	 */
	public static function getDensitiesByPlant(Series $eSeries, \plant\Plant $ePlant): array {

		$eSeries->expects(['structure', 'bedWidth', 'mode']);

		$cCultivation = Cultivation::model()
			->join(Series::model(), 'm1.series = m2.id')
			->select([
				'rows' => new \Sql('m1.rows', 'int'),
				'plantSpacing' => new \Sql('m1.plantSpacing', 'float'),
				'seriesCount' => new \Sql('COUNT(DISTINCT m1.series)', 'int'),
			])
			->where('m1.structure', $eSeries['structure'])
			->where('m1.plant', $ePlant)
			->where('m1.distance', Cultivation::SPACING)
			->where('m1.rows IS NOT NULL')
			->where('m1.plantSpacing IS NOT NULL')
			->where('m2.use', Series::BED)
			->where('m2.bedWidth', $eSeries['bedWidth'])
			->where('m2.mode', $eSeries['mode'])
			->group(new \Sql('m1.rows, m1.plantSpacing'))
			->sort(new \Sql('COUNT(DISTINCT m1.series) DESC, MAX(m2.season) DESC, m1.rows DESC, m1.plantSpacing DESC'))
			->getCollection(0, SeriesSetting::DENSITIES_TOP);

		$densities = [];

		foreach($cCultivation as $eCultivation) {

			$densities[] = [
				'rows' => $eCultivation['rows'],
				'plantSpacing' => $eCultivation['plantSpacing'],
				'series' => $eCultivation['seriesCount'],
			];

		}

		return $densities;

	}

	public static function getBySeries(Series|\Collection $eSeries): \Collection {

		return Cultivation::model()
			->select(Cultivation::getSelection())
			->whereSeries('IN', $eSeries, if: $eSeries instanceof \Collection)
			->whereSeries($eSeries, if: $eSeries instanceof Series)
			->getCollection(NULL, NULL, 'id')
			->sort(function(Cultivation $e1, Cultivation $e2) {
				return \L::getCollator()->compare($e1['plant']['name'], $e2['plant']['name']);
			});

	}

	public static function getDensityPlans(Series $eSeries, Cultivation $eCultivation, array $formats): array {

		$eSeries->expects(['use', 'area', 'areaTarget']);

		if($eCultivation['distance'] !== Cultivation::SPACING) {
			return [];
		}

		$build = fn(?int $bedWidth, ?int $alleyWidth) => \sequence\DensityPlanLib::get($eSeries['use'], $bedWidth, $alleyWidth, $eCultivation['rows'], $eCultivation['plantSpacing'], $eCultivation['rowSpacing'], $eCultivation['stagger']);

		if($eSeries['use'] === Series::BLOCK) {

			$plan = $build(NULL, NULL);

			if($plan === []) {
				return [];
			}

			return [$plan + ['area' => $eSeries['area'] ?? $eSeries['areaTarget']]];

		}

		$plans = [];

		foreach($formats as $format) {

			$plan = $build($format['bedWidth'], $format['alleyWidth']);

			if($plan !== []) {
				$plans[] = $plan + ['beds' => $format['beds'], 'length' => $format['length']];
			}

		}

		return $plans;

	}

	public static function getBySamePlants(\structure\Structure $eStructure, int $season, \plant\Plant $ePlant): \Collection {

		if($ePlant->empty()) {
			return new \Collection();
		}
		
		$cCultivation = Cultivation::model()
			->select([
				'id',
				'mainUnit', 'density',
				'startWeek', 'startAction',
				'cSlice' => SliceLib::delegateByCultivation(),
				'series' => [
					'name', 'area', 'use', 'mode', 'status',
					'cccPlace' => PlaceLib::delegateBySeries()
				],
				'harvestWeeks', 'harvestWeeksExpected',
				'firstTaskWeek' => self::delegateFirstTaskWeek($eStructure),
			])
			->whereStructure($eStructure)
			->whereSeason($season)
			->wherePlant($ePlant)
			->sort(['startWeek' => SORT_ASC])
			->getCollection()
			->filter(fn($eCultivation) => $eCultivation['series']['status'] === Series::OPEN);

		return $cCultivation;

	}

	public static function getForReport(\structure\Structure $eStructure, int $season, \plant\Plant $ePlant): \Collection {

		if($ePlant->empty()) {
			return new \Collection();
		}

		return Cultivation::model()
			->select([
				'id',
				'series' => ['name', 'structure', 'mode', 'area'],
				'workingTimePlant' => Task::model()
					->group('cultivation')
					->delegateProperty('cultivation', new \Sql('SUM(time)', 'float')),
				'workingTimeShared' => new TimesheetModel()
					->select([
						'propertySource' => new \Sql('m3.id')
					])
					->join(Task::model(), 'm2.id = m1.task')
					->join(Series::model(), 'm3.id = m2.series')
					->where('m2.cultivation', NULL)
					->group(new \Sql('m3.id'))
					->delegateProperty('propertySource', new \Sql('SUM(m1.time / m3.plants)', 'float'), fn($value) => $value ?? 0, 'series'),
				'workingTime' => fn($e) => $e['workingTimePlant'] + $e['workingTimeShared'],
				'firstTaskWeek' => CultivationLib::delegateFirstTaskWeek($eStructure),
				'harvestedByUnit', 'harvestWeeks', 'harvestWeeksExpected'
			])
			->whereStructure($eStructure)
			->whereSeason($season)
			->wherePlant($ePlant)
			->sort(['startWeek' => SORT_ASC])
			->getCollection();

	}

	public static function getPlantsBySeason(\structure\Structure $eStructure, int $season): \Collection {

		return Cultivation::model()
			->select([
				'plant' => ['name']
			])
			->whereStructure($eStructure)
			->whereSeason($season)
			->group('plant')
			->getColumn('plant');

	}

	/**
	 * La semaine de début de récolte d'une culture : la première semaine récoltée, sinon la première
	 * semaine de récolte prévue, sinon rien. Les listes s'écrivent dans l'ordre des semaines, et une
	 * semaine ISO porte son année : elle se trie en texte.
	 *
	 * `$."0"` passe avant `$[0]` parce qu'une liste PHP dont les clés ne se suivent plus s'encode en objet
	 * JSON (`{"0": "2026-W21", …}`), et que MySQL rend l'objet entier pour `$[0]` sur ce qui n'est pas un tableau.
	 */
	protected static function getHarvestStartWeekSql(): string {

		$first = fn(string $property) => 'JSON_UNQUOTE(COALESCE(JSON_EXTRACT('.$property.', \'$."0"\'), JSON_EXTRACT('.$property.', \'$[0]\')))';

		return 'COALESCE('.$first('harvestWeeks').', '.$first('harvestWeeksExpected').')';

	}

	/**
	 * Les cultures du plan d'une saison, dans l'ordre choisi par le lecteur.
	 *
	 * Le résultat a toujours deux niveaux : par espèce, un groupe par espèce ; par date, un groupe par
	 * semaine d'implantation ou de début de récolte, dans l'ordre des semaines, et un dernier groupe pour
	 * les cultures qui n'en ont pas. Ce qui dit à un appelant ce qu'est un groupe est `$sort`.
	 *
	 * `$series`, rempli, borne le plan à ces séries : celles que la saison suivante peut reprendre
	 * (`SeriesLib::getImportAnnualIds()`).
	 */
	public static function getForArea(\structure\Structure $eStructure, int $season, string $sort = \structure\Member::PLANT, array $series = []): \Collection {

		$harvestStartWeek = self::getHarvestStartWeekSql();

		$ccCultivation = self::selectForArea($eStructure)
			->whereStructure($eStructure)
			->whereSeason($season)
			->whereSeries('IN', $series, if: $series !== [])
			->sort(match($sort) {
				\structure\Member::PLANT => ['startWeek' => SORT_ASC, 'mainUnit' => SORT_ASC, 'id' => SORT_ASC],
				// Une culture sans semaine d'implantation ferme la liste, quand un tri croissant la mettrait en tête.
				\structure\Member::START => new \Sql('startWeek IS NULL, startWeek, mainUnit, id'),
				\structure\Member::HARVEST => new \Sql($harvestStartWeek.' IS NULL, '.$harvestStartWeek.', mainUnit, id')
			})
			->getCollection(NULL, NULL, match($sort) {
				\structure\Member::PLANT => ['plant', NULL],
				\structure\Member::START => ['startWeek', NULL],
				\structure\Member::HARVEST => ['harvestStartWeek', NULL]
			});

		if($sort === \structure\Member::PLANT) {
			self::orderByPlant($ccCultivation);
		}

		self::addSearchTools($eStructure, self::getTasksForSearch($eStructure, $ccCultivation), $ccCultivation);
		self::addSearchIdle($eStructure, $ccCultivation);

		// Le temps de travail et le chiffre d'affaires prévisionnel, que la console d'affichage montre sans recharger l'écran
		self::fillWorkingTime($eStructure, $ccCultivation);
		self::fillSales($eStructure, $ccCultivation);

		return $ccCultivation;

	}

	/**
	 * Les cultures des espèces `$plants` dans la saison d'avant et celle d'après, par espèce puis par saison, que Séries
	 * range au-dessus et au-dessous des séries de chaque espèce dans la saison affichée : la frise de trente-six mois ne
	 * peut montrer que ces deux saisons à côté d'elle. Une seule lecture pour toutes les espèces de la page, qui les rend
	 * avec elle (décidé le 2026-12-05). Rien de ce que le filtre de la page cherche, qui ne porte que sur la saison
	 * affichée.
	 */
	public static function getForAreaOthers(\structure\Structure $eStructure, int $season, array $plants): \Collection {

		if($plants === []) {
			return new \Collection()->setDepth(3);
		}

		$cCultivation = self::selectForArea($eStructure)
			->whereStructure($eStructure)
			->wherePlant('IN', $plants)
			->whereSeason('IN', [$season - 1, $season + 1])
			->sort(['startWeek' => SORT_ASC, 'mainUnit' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		// Le temps de travail et le chiffre d'affaires lisent une liste de listes de cultures
		$ccCultivation = new \Collection([$cCultivation])->setDepth(2);

		self::fillWorkingTime($eStructure, $ccCultivation);
		self::fillSales($eStructure, $ccCultivation);

		$cccCultivation = new \Collection();

		foreach($plants as $plant) {
			$cccCultivation[$plant] = new \Collection([
				$season - 1 => new \Collection(),
				$season + 1 => new \Collection()
			])->setDepth(2);
		}

		foreach($cCultivation as $eCultivation) {
			$cccCultivation[$eCultivation['plant']['id']][$eCultivation['season']][$eCultivation['id']] = $eCultivation;
		}

		return $cccCultivation->setDepth(3);

	}

	/**
	 * Les actions que Séries peut montrer sur la frise de chaque série : celles de la catégorie des cultures, la seule
	 * que porte une intervention de série, hors semis, plantation et récolte, que la frise porte déjà.
	 */
	public static function getOtherActions(\structure\Structure $eStructure): \Collection {

		return \work\ActionLib::getByStructure($eStructure, category: CATEGORIE_CULTURE, index: 'id')
			->find(fn($eAction) => in_array($eAction['fqn'], [ACTION_SEMIS_DIRECT, ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION, ACTION_RECOLTE], TRUE) === FALSE)
			->sort('name');

	}

	/**
	 * Les autres interventions de chaque culture (`cTaskOther`), que Séries pose en petits points sur la frise quand
	 * l'Affichage les allume (`Member::OTHER_TASKS`), rangées comme `cTask`, une intervention sans culture allant sur
	 * chacune : celles des actions `$actions` gardées par le membre (`viewSeriesActions`), prises dans `$cActionOther`
	 * (`getOtherActions()`). La liste part vide (NULL), et seules ses `Member::SERIES_ACTIONS_MAX` premières actions
	 * comptent, une liste plus longue enregistrée avant la limite se lisant sans reprise (décidé le 2026-12-05).
	 *
	 * Rend les actions que la frise montre, dans l'ordre de leur nom.
	 */
	public static function fillOtherTasks(\Collection $cCultivation, \Collection $cActionOther, ?array $actions): \Collection {

		$actions = array_slice($actions ?? [], 0, \structure\Member::SERIES_ACTIONS_MAX);

		$cAction = $cActionOther->find(fn($eAction) => in_array($eAction['id'], $actions, TRUE));

		if($cAction->empty()) {
			$ccTask = new \Collection();
		} else {

			$ccTask = Task::model()
				->select([
					'id',
					'series', 'cultivation',
					'action' => ['name', 'color'],
					'plannedWeek', 'doneWeek',
					'status'
				])
				->whereSeries('IN', $cCultivation->getColumnCollection('series', 'id'))
				->whereAction('IN', $cAction)
				->where(new \Sql('COALESCE(doneWeek, plannedWeek) IS NOT NULL'))
				->sort(new \Sql('COALESCE(doneWeek, plannedWeek), id'))
				->getCollection(index: ['series', NULL]);

		}

		foreach($cCultivation as $eCultivation) {

			$cTask = $ccTask[$eCultivation['series']['id']] ?? new \Collection();

			$eCultivation['cTaskOther'] = $cTask->find(fn($eTask) => $eTask['cultivation']->empty() or $eTask['cultivation']->is($eCultivation));
			$eCultivation['otherTasks'] = self::getOtherTasksWeeks($eCultivation['cTaskOther']);

		}

		return $cAction;

	}

	/**
	 * Les semaines où la frise d'une culture porte un point d'une autre intervention (`CultivationUi::getPlanTasks()`),
	 * à partir de ses interventions `$cTask` : pour chaque semaine, ses interventions dans l'ordre de leur nom. Une
	 * intervention est une action à un état, donc deux tailles à faire la même semaine n'en font qu'une. Les semaines sont
	 * les lundis, en timestamp, dans l'ordre.
	 *
	 * @return array<int, list<array{action: \work\Action, status: string}>>
	 */
	public static function getOtherTasksWeeks(\Collection $cTask): array {

		$weeks = [];

		foreach($cTask as $eTask) {
			$weeks[strtotime($eTask['doneWeek'] ?? $eTask['plannedWeek'])][$eTask['action']['id'].'-'.$eTask['status']] = ['action' => $eTask['action'], 'status' => $eTask['status']];
		}

		ksort($weeks);

		foreach($weeks as $ts => $items) {
			usort($items, fn($a, $b) => [$a['action']['name'], $a['status']] <=> [$b['action']['name'], $b['status']]);
			$weeks[$ts] = $items;
		}

		return $weeks;

	}

	/**
	 * Les lignes d'une série dans Séries, lues comme à l'ouverture de l'écran, avec leur récolte par semaine : ce que le
	 * mode « Modifier » redessine après la saisie d'un objectif (index.v.php, planQuick).
	 */
	public static function getForAreaRows(\structure\Structure $eStructure, Series $eSeries): \Collection {

		$cCultivation = self::selectForArea($eStructure)
			->whereStructure($eStructure)
			->whereSeries($eSeries)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$ccCultivation = new \Collection([$cCultivation])->setDepth(2);

		self::fillHarvestedByWeek($eStructure, $eSeries['season'], $ccCultivation);
		self::fillWorkingTime($eStructure, $ccCultivation);
		self::fillSales($eStructure, $ccCultivation);

		return $cCultivation;

	}

	/**
	 * Les cultures des séries qu'on duplique, par série, lues comme une ligne de Séries pour en reprendre la frise, avec
	 * les autres interventions de chaque culture (`cTaskDuplicate`), hors implantation et récolte : celles que le formulaire
	 * propose de copier, rangées comme `cTask`, une intervention sans culture allant sur chacune.
	 *
	 * L'aperçu place chaque intervention à sa semaine : un semis ou une plantation « Non planifié » n'y a pas de place et
	 * reste hors de `cTask`, comme hors de `cTaskDuplicate`. La copie le reprend sans semaine (SeriesLib::duplicateTasks()).
	 */
	public static function getForDuplicate(\structure\Structure $eStructure, \Collection $cSeries): \Collection {

		$cActionFrise = \work\ActionLib::getByStructure($eStructure, fqn: [ACTION_SEMIS_DIRECT, ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION, ACTION_RECOLTE]);

		return self::selectForArea($eStructure, scheduled: TRUE)
			->select([
				'cTaskDuplicate' => Task::model()
					->select([
						'cultivation',
						'action' => \work\Action::getSelection(),
						'plannedWeek', 'doneWeek',
						'status'
					])
					->whereAction('NOT IN', $cActionFrise)
					->where('plannedWeek IS NOT NULL OR doneWeek IS NOT NULL')
					->delegateCollection('series', callback: fn(\Collection $cTask, Cultivation $eCultivation) => $cTask->find(fn($eTask) => $eTask['cultivation']->empty() or $eTask['cultivation']->is($eCultivation)), propertyParent: 'series')
			])
			->whereStructure($eStructure)
			->whereSeries('IN', $cSeries)
			->sort(['id' => SORT_ASC])
			->getCollection(NULL, NULL, ['series', 'id']);

	}

	// Ce que lit une ligne de Séries, de la saison affichée comme des voisines ; `$scheduled` n'y garde que les semis et
	// plantations qui ont une semaine
	protected static function selectForArea(\structure\Structure $eStructure, bool $scheduled = FALSE): CultivationModel {

		return Cultivation::model()
			->select(Cultivation::getSelection())
			->select([
				'series' => [
					'cccPlace' => PlaceLib::delegateBySeries(),
					// Déplacer une série entière n'a de sens que si rien n'est encore
					// fait : une intervention faite ne bouge pas, le geste étirerait
					// la série au lieu de la déplacer.
					'tasksDone' => new TaskModel()
						->whereStatus(Task::DONE)
						->group('series')
						->delegateProperty('series', new \Sql('COUNT(*)', 'int'), fn($value) => $value ?? 0)
				],
				'cTask' => Task::model()
					->select([
						'id',
						'cultivation', 'tools',
						'action' => \work\Action::getSelection(),
						'plannedWeek', 'doneWeek',
						'status'
					])
					->whereAction('IN', \work\ActionLib::getByStructure($eStructure, fqn: [ACTION_SEMIS_DIRECT, ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION]))
					->where('plannedWeek IS NOT NULL OR doneWeek IS NOT NULL', if: $scheduled)
					->sort(new \Sql('IF(status="'.\series\Task::TODO.'", plannedWeek, doneWeek), id'))
					->delegateCollection('series', callback: fn(\Collection $cTask, Cultivation $eCultivation) => $cTask->find(fn($eTask) => $eTask['cultivation']->empty() or $eTask['cultivation']->is($eCultivation)), propertyParent: 'series'),
				'harvestStartWeek' => new \Sql(self::getHarvestStartWeekSql(), 'string'),
				'firstTaskWeek' => function($e) {

					if($e['cTask']->empty()) {
						return NULL;
					} else {
						$eTask = $e['cTask']->first();
						if($eTask['status'] === Task::TODO) {
							return $eTask['plannedWeek'];
						} else {
							return $eTask['doneWeek'];
						}
					}

				}
			]);

	}

	// Le filtre de la page cherche aussi dans le matériel, qui ne s'affiche nulle
	// part sur la ligne : les outils de toutes les interventions de la série sont
	// rapportés sur ses cultures.
	protected static function getTasksForSearch(\structure\Structure $eStructure, \Collection $ccCultivation): \Collection {

		return Task::model()
			->select(['cultivation', 'series', 'tools', 'products'])
			->whereStructure($eStructure)
			->whereCultivation('IN', $ccCultivation)
			->getCollection();

	}

	protected static function addSearchTools(\structure\Structure $eStructure, \Collection $cTask, \Collection $ccCultivation): void {

		$cTool = \work\ToolLib::getByStructure($eStructure);

		foreach(\work\RoutineLib::getProducts() as $routineName) {
			$cTool->mergeCollection(\work\ToolLib::getByStructure($eStructure, routineName: $routineName), reindex: FALSE);
		}

		$toolsByCultivation = [];
		$toolsBySeries = [];

		foreach($cTask as $eTask) {

			foreach(array_merge($eTask['products'], $eTask['tools']) as $toolId) {

				if($cTool->offsetExists($toolId) === FALSE) {
					continue;
				}

				$name = $cTool[$toolId]['name'];

				if($eTask['cultivation']->notEmpty()) {
					$toolsByCultivation[$eTask['cultivation']['id']][$name] = TRUE;
				} else if($eTask['series']->notEmpty()) {
					$toolsBySeries[$eTask['series']['id']][$name] = TRUE;
				}

			}

		}

		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivation) {
				$eCultivation['toolNames'] = array_keys(
					($toolsByCultivation[$eCultivation['id']] ?? []) +
					($toolsBySeries[$eCultivation['series']['id']] ?? [])
				);
			}
		}

	}

	protected static function addSearchIdle(\structure\Structure $eStructure, \Collection $ccCultivation): void {

		$seriesIds = [];

		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivation) {
				$seriesIds[] = $eCultivation['series']['id'];
			}
		}

		$seriesTodo = Task::model()
			->select('series')
			->whereStructure($eStructure)
			->whereSeries('IN', array_unique($seriesIds))
			->whereStatus(Task::TODO)
			->group('series')
			->getColumn('series')
			->getIds();

		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivation) {
				$eCultivation['idle'] = (
					$eCultivation['series']->acceptClose() and
					in_array($eCultivation['series']['id'], $seriesTodo) === FALSE
				);
			}
		}

	}

	/**
	 * Les espèces des séries posées sur le plan, par nom, que la recherche du bas de l'assolement montre avec leur
	 * vignette (`HeaderUi::getSoilFilter()`). Elles portent déjà ce que la vignette lit (`PlotLib::putFromZoneWithSeries()`).
	 */
	public static function getSearchPlants(\Collection $cZone): \Collection {

		$cPlant = new \Collection();

		foreach($cZone as $eZone) {
			foreach($eZone['cPlot'] as $ePlot) {
				foreach($ePlot['cBed'] as $eBed) {
					foreach($eBed['cPlace'] as $ePlace) {

						if($ePlace['series']->empty()) {
							continue;
						}

						foreach(($ePlace['series']['cCultivation'] ?? new \Collection()) as $eCultivation) {
							if($eCultivation['plant']->notEmpty()) {
								$cPlant[$eCultivation['plant']['name']] = $eCultivation['plant'];
							}
						}

					}
				}
			}
		}

		return $cPlant;

	}

	public static function putSearchVocabulary(\structure\Structure $eStructure, \Collection $cZone): void {

		$cCultivation = new \Collection();
		$cTask = new \Collection();
		$seriesSeen = new \Collection();

		foreach($cZone as $eZone) {
			foreach($eZone['cPlot'] as $ePlot) {
				foreach($ePlot['cBed'] as $eBed) {
					foreach($eBed['cPlace'] as $ePlace) {

						if($ePlace['series']->empty()) {
							continue;
						}

						foreach(($ePlace['series']['cCultivation'] ?? new \Collection()) as $eCultivation) {
							$cCultivation[$eCultivation['id']] = $eCultivation;
						}

						if($seriesSeen->offsetExists($ePlace['series']['id']) === FALSE) {
							$seriesSeen[$ePlace['series']['id']] = $ePlace['series'];
							$cTask->mergeCollection($ePlace['series']['cTask'] ?? new \Collection());
						}

					}
				}
			}
		}

		if($cCultivation->empty()) {
			return;
		}

		$cSlice = Slice::model()
			->select(['cultivation', 'variety' => ['name']])
			->whereCultivation('IN', $cCultivation)
			->getCollection();

		$varieties = [];

		foreach($cSlice as $eSlice) {

			if($eSlice['variety']->empty()) {
				continue;
			}

			$varieties[$eSlice['cultivation']['id']][$eSlice['variety']['name']] = TRUE;

		}

		foreach($cCultivation as $eCultivation) {
			$eCultivation['varietyNames'] = array_keys($varieties[$eCultivation['id']] ?? []);
		}

		self::addSearchTools($eStructure, $cTask, new \Collection([$cCultivation])->setDepth(2));

	}

	/**
	 * `$series` borne le bac à une série, qu'il montre même clôturée, ou aux séries d'un geste sur une planche, dont une
	 * clôturée n'a pas de carte. Une collection vide ne rend rien.
	 */
	public static function getForSelector(\structure\Structure $eStructure, int $season, Series|\Collection $series = new Series()): \Collection {

		if($series instanceof \Collection and $series->empty()) {
			return new \Collection();
		}

		$eSeries = ($series instanceof Series) ? $series : new Series();
		$cSeries = ($series instanceof \Collection) ? $series : new \Collection();

		$select = Cultivation::getSelection();
		$select['plant'] = \plant\Plant::getSelection();
		$select['plant']['family'] = ['name', 'fqn', 'color'];

		// Une série clôturée n'a plus rien à faire dans le bac : on ne l'assole plus,
		// et l'y laisser proposait un geste que les routes refusent. Le filtre est
		// dans la requête et non après : le regroupement par espèce attache à la
		// collection ce qu'un tri ultérieur relit, et la reconstruire le perdait.
		$closed = Series::model()
			->select('id')
			->whereStructure($eStructure)
			->whereSeason($season)
			->whereStatus(Series::CLOSED)
			->whereId('!=', $eSeries, if: $eSeries->notEmpty())
			->getCollection()
			->getIds();

		$ccCultivation = Cultivation::model()
			->select($select)
			->whereStructure($eStructure)
			->whereSeason($season)
			->whereSeries('NOT IN', $closed, if: $closed !== [])
			->whereSeries($eSeries, if: $eSeries->notEmpty())
			->whereSeries('IN', $cSeries, if: $cSeries->notEmpty())
			->sort(['startWeek' => SORT_ASC, 'mainUnit' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, ['plant', NULL]);

		self::orderByPlant($ccCultivation);

		self::putStartColor($eStructure, $ccCultivation);

		return $ccCultivation;

	}

	/**
	 * Les cultures des séries qu'un écran montre, pour les repeindre à un changement de couleur, rangées comme le bac
	 * (getForSelector()) dont le dégradé d'une carte suit l'ordre. Une série d'une autre structure ne rend rien.
	 */
	public static function getForSoilColor(\structure\Structure $eStructure, array $series): \Collection {

		if($series === []) {
			return new \Collection();
		}

		$ccCultivation = Cultivation::model()
			->select([
				'id', 'series', 'startWeek',
				'plant' => [
					'name', 'vignette', 'fqn', 'color',
					'family' => ['fqn', 'name', 'color']
				]
			])
			->whereStructure($eStructure)
			->whereSeries('IN', $series)
			->sort(['startWeek' => SORT_ASC, 'mainUnit' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, ['plant', NULL]);

		self::orderByPlant($ccCultivation);

		return $ccCultivation;

	}

	protected static function putStartColor(\structure\Structure $eStructure, \Collection $ccCultivation): void {

		// Les actions principales plutôt que ces deux-là seules : elles portent les mêmes
		// couleurs, et l'appel garnit `WorkSetting::getMainActions()`, dont le bac lit la pastille
		// de semaine comme le reste du produit.
		$cAction = \work\ActionLib::getMainByStructure($eStructure);

		foreach($ccCultivation as $cCultivation) {

			foreach($cCultivation as $eCultivation) {

				$fqn = match($eCultivation['startAction']) {
					Cultivation::SOWING => ACTION_SEMIS_DIRECT,
					Cultivation::PLANTING => ACTION_PLANTATION,
					default => NULL,
				};

				$eCultivation['startColor'] = ($fqn === NULL) ? NULL : ($cAction[$fqn]['color'] ?? NULL);

			}

		}

	}

	public static function getForForecast(\structure\Structure $eStructure, int $season): \Collection {

		$cccCultivation = Cultivation::model()
			->select(Cultivation::getSelection())
			->whereStructure($eStructure)
			->whereSeason($season)
			->sort(['startWeek' => SORT_ASC, 'mainUnit' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, ['plant', 'mainUnit', NULL]);

		self::orderByPlant($cccCultivation);

		return $cccCultivation;

	}

	// La semaine qui date un besoin de semences ou de plants est celle de la
	// première intervention d'implantation, pas celle de la mise en terre : un
	// plant autoproduit se sème en pépinière plusieurs semaines avant d'être
	// planté, et c'est à cette date que la semence doit être là.
	// « Semences à acheter » ne nomme pas un mode d'implantation mais un besoin : un
	// plant qu'on produit soi-même se sème en pépinière, et cette semence s'achète
	// comme celle d'un semis direct.
	protected static function getSeedlingTypes(\Search $search): array {

		return match($search->get('seedling')) {
			Cultivation::SOWING => [Cultivation::SOWING, Cultivation::YOUNG_PLANT],
			default => [$search->get('seedling')]
		};

	}

	// Le filtre choisit les sections autant que les cultures, et les mêmes qu'à
	// l'écran, où le CSS masque déjà les colonnes qu'il exclut.
	protected static function getSeedlingSections(\Search $search): array {

		return match($search->get('seedling')) {
			Cultivation::SOWING => ['seeds'],
			Cultivation::YOUNG_PLANT => ['seeds', 'youngPlantsProduced'],
			Cultivation::YOUNG_PLANT_BOUGHT => ['youngPlantsBought'],
			default => ['seeds', 'youngPlantsProduced', 'youngPlantsBought']
		};

	}

	public static function getSeedlingWeek(): ?string {

		$week = GET('week');

		return \Filter::check('week', $week) ? $week : NULL;

	}

	/**
	 * Le regroupement de l'écran : par espèce sans argument, `week` ou `supplier`. Un lien d'avant porte encore
	 * `groupWeek=1`, que la page lit comme `week`.
	 */
	public static function getSeedlingGroup(): ?string {

		$group = GET('group', ['week', 'supplier']);

		if($group === NULL and GET('groupWeek', 'bool')) {
			return 'week';
		}

		return $group;

	}

	/**
	 * « Sans fournisseur » dans la recherche : `supplier=-1`, comme « Sans mode de règlement » des ventes.
	 */
	public static function isSeedlingWithoutSupplier(): bool {

		return (GET('supplier', '?int') === -1);

	}

	/**
	 * Le texte d'un critère de la recherche, `NULL` quand rien n'est tapé.
	 */
	public static function getSeedlingText(string $name): ?string {

		$text = GET($name, '?string');

		return ($text === '') ? NULL : $text;

	}

	/**
	 * Les cultures de l'Approvisionnement : celles de la saison, des types que la recherche retient, d'une espèce quand
	 * `$ePlant` la nomme, et de la semaine de la recherche, que la première intervention d'implantation date.
	 * `$undated` ne garde que les cultures que nulle intervention ne date.
	 */
	protected static function getSeedlingCultivations(\structure\Structure $eStructure, int $season, \Search $search, \plant\Plant $ePlant = new \plant\Plant(), bool $undated = FALSE): \Collection {

		$select = Cultivation::getSelection();
		$select['firstTaskWeek'] = self::delegateFirstTaskWeek($eStructure);

		$cCultivation = Cultivation::model()
			->select($select)
			->whereSeedling('IN', self::getSeedlingTypes($search), if: $search->get('seedling'))
			->whereStructure($eStructure)
			->whereSeason($season)
			->wherePlant($ePlant, if: $ePlant->notEmpty())
			->getCollection();

		$weekSearch = $search->get('week');

		return $cCultivation->find(fn(Cultivation $eCultivation) => (
			($weekSearch === NULL or $eCultivation['firstTaskWeek'] === $weekSearch) and
			($undated === FALSE or $eCultivation['firstTaskWeek'] === NULL)
		));

	}

	/**
	 * Les semaines que la famille Semaine de la recherche propose : celles où commence au moins une culture de la
	 * saison, sous le filtre des semences et plants mais sans celui de la semaine, des plus proches aux plus anciennes.
	 */
	public static function getSeedlingWeeks(\structure\Structure $eStructure, int $season, \Search $search): array {

		$cCultivation = Cultivation::model()
			->select([
				'id',
				'firstTaskWeek' => self::delegateFirstTaskWeek($eStructure)
			])
			->whereSeedling('IN', self::getSeedlingTypes($search), if: $search->get('seedling'))
			->whereStructure($eStructure)
			->whereSeason($season)
			->getCollection();

		$weeks = array_values(array_unique(array_filter($cCultivation->getColumn('firstTaskWeek'))));
		rsort($weeks);

		return $weeks;

	}

	public static function getForSeedlingByWeek(\structure\Structure $eStructure, int $season, \Search $search): array {

		$cccCultivation = [];

		foreach(self::getSeedlingCultivations($eStructure, $season, $search) as $eCultivation) {

			// PHP range la clé NULL sous la chaîne vide, où les cultures que
			// nulle intervention ne date se retrouvent donc groupées.
			$week = (string)$eCultivation['firstTaskWeek'];

			$cccCultivation[$week] ??= new \Collection()->setDepth(2);
			$cccCultivation[$week]->push([$eCultivation['plant']['id'], NULL], $eCultivation);

		}

		// Les semaines sont des chaînes ISO, dont l'ordre alphabétique est
		// l'ordre chronologique ; la chaîne vide des cultures non datées passe
		// donc en tête, là où elles se voient.
		ksort($cccCultivation);

		$values = [];

		foreach($cccCultivation as $week => $ccCultivation) {
			$value = self::formatSeedling($ccCultivation, $search);
			if($value) {
				$values[$week] = $value;
			}
		}

		return $search->get('noSupplier') ? self::filterSeedlingWithoutSupplier($values, TRUE) : $values;

	}

	public static function getForSeedling(\structure\Structure $eStructure, int $season, \Search $search): array {

		// Le regroupement se fait après le filtre plutôt que dans la requête : une
		// espèce dont il ne reste aucune culture ne doit pas laisser de groupe vide,
		// orderByPlant lisant l'espèce sur les cultures du groupe.
		$ccCultivation = new \Collection()->setDepth(2);

		foreach(self::getSeedlingCultivations($eStructure, $season, $search) as $eCultivation) {
			$ccCultivation->push([$eCultivation['plant']['id'], NULL], $eCultivation);
		}

		$values = self::formatSeedling($ccCultivation, $search);

		return $search->get('noSupplier') ? self::filterSeedlingWithoutSupplier($values, FALSE) : $values;

	}

	/**
	 * La ligne d'une variété de l'Approvisionnement, pour le panneau de ses séries : les cultures de l'espèce dans la
	 * saison, sous les filtres de la page (type, semaine, fournisseur), calculées comme la liste (`formatSeedling()`).
	 * `$undated` borne aux cultures que nulle intervention ne date, le groupe « Semaine non renseignée ». Une variété
	 * vide désigne la ligne « Variété non renseignée ». Rend `NULL` quand la variété n'a pas de ligne.
	 */
	public static function getSeedlingSeriesByVariety(\structure\Structure $eStructure, int $season, \Search $search, \plant\Plant $ePlant, \plant\Variety $eVariety, bool $undated = FALSE): ?array {

		$ccCultivation = new \Collection()->setDepth(2);

		foreach(self::getSeedlingCultivations($eStructure, $season, $search, $ePlant, $undated) as $eCultivation) {
			$ccCultivation->push([$eCultivation['plant']['id'], NULL], $eCultivation);
		}

		$key = $eVariety->empty() ? '' : $eVariety['id'];

		foreach(self::formatSeedling($ccCultivation, $search) as ['seeds' => $seeds]) {
			if(array_key_exists($key, $seeds)) {
				return $seeds[$key];
			}
		}

		return NULL;

	}

	protected static function formatSeedling(\Collection $ccCultivation, \Search $search): array {

		self::orderByPlant($ccCultivation);

		$eSupplier = $search->get('supplier');

		$values = [];

		foreach($ccCultivation as $cCultivation) {

			$seedsVariety = [];

			// On vérifie si c'est la saison du semis pour la culture
			$cCultivation->filter(function($eCultivation) {

				$eSeries = $eCultivation['series'];

					return (
						$eSeries['cycle'] === Series::ANNUAL or
						$eSeries['perennialSeason'] === 1
					);

			});

			if($cCultivation->empty()) {
				continue;
			}

			foreach($cCultivation as $eCultivation) {

				if($eCultivation['cSlice']->empty()) {

					if($eSupplier->empty()) {

						$eSlice = new Slice([
							'variety' => new \plant\Variety(),
							'partPercent' => 100,
							'partArea' => $eCultivation['series']['area'],
							'partLength' => $eCultivation['series']['length']
						]);

						self::calculateSeeds($eCultivation, $eSlice, $seedsVariety, FALSE);

					}

				} else {

					foreach($eCultivation['cSlice'] as $eSlice) {

						if(
							$eSupplier->empty() or
							(
								in_array($eCultivation['seedling'], [Cultivation::SOWING, Cultivation::YOUNG_PLANT]) and
								$eSlice['variety']['supplierSeed']->notEmpty() and $eSupplier->is($eSlice['variety']['supplierSeed'])
							) or
							(
								$eCultivation['seedling'] === Cultivation::YOUNG_PLANT_BOUGHT and
								$eSlice['variety']['supplierPlant']->notEmpty() and $eSupplier->is($eSlice['variety']['supplierPlant'])
							)
						) {
							self::calculateSeeds($eCultivation, $eSlice, $seedsVariety, $eSupplier->notEmpty());
						}

					}

				}

			}

			$seedsVariety = self::filterSeedling($eCultivation['plant'], $seedsVariety, $search);

			if($seedsVariety) {

				$values[] = [
					'plant' => $eCultivation['plant'],
					'seeds' => $seedsVariety
				];

			}

		}

		return $values;

	}

	/**
	 * Les critères de la recherche qui se lisent sur une ligne calculée, et non sur la culture : le nom de l'espèce
	 * (`plant`) et celui de la variété (`variety`), tapés dans la recherche. `noSupplier` se lit sur la variété entière,
	 * toutes semaines réunies (`filterSeedlingWithoutSupplier()`).
	 */
	protected static function filterSeedling(\plant\Plant $ePlant, array $seedsVariety, \Search $search): array {

		$plant = $search->get('plant');

		if($plant !== NULL and mb_stripos($ePlant['name'], $plant) === FALSE) {
			return [];
		}

		$variety = $search->get('variety');

		if($variety !== NULL) {
			$seedsVariety = array_filter($seedsVariety, fn(array $line) => (
				$line['variety']->notEmpty() and
				mb_stripos($line['variety']['name'], $variety) !== FALSE
			));
		}

		// Les achats de chaque ligne, que l'écran montre tels quels
		foreach($seedsVariety as $key => $line) {
			$seedsVariety[$key]['purchases'] = self::getSeedlingPurchases($line);
		}

		return $seedsVariety;

	}

	/**
	 * Ce qu'une variété fait acheter, une ou deux commandes : les semences, besoin moins stock, chez son fournisseur de
	 * semences, et les plants achetés chez son fournisseur de plants. `kind` vaut `seed` ou `plant`.
	 */
	public static function getSeedlingPurchases(array $line): array {

		$eVariety = $line['variety'];
		$stock = $eVariety->empty() ? NULL : $eVariety['stock'];

		$purchases = [];

		$seeds = max($line['seeds'] - (int)$stock, 0);

		if($seeds > 0) {
			$purchases[] = [
				'kind' => 'seed',
				'quantity' => $seeds,
				'supplier' => $eVariety->empty() ? new \work\Supplier() : $eVariety['supplierSeed'],
			];
		}

		if($line['youngPlantsBought'] > 0) {
			$purchases[] = [
				'kind' => 'plant',
				'quantity' => $line['youngPlantsBought'],
				'supplier' => $eVariety->empty() ? new \work\Supplier() : $eVariety['supplierPlant'],
			];
		}

		return $purchases;

	}

	protected static function countSeedlingMissing(array $line): int {

		return count(array_filter($line['purchases'], fn(array $purchase) => $purchase['supplier']->empty()));

	}

	/**
	 * Les variétés qui attendent encore un fournisseur, la règle de « Sans fournisseur » dans la recherche
	 * (`filterSeedlingWithoutSupplier()`). Elle se lit
	 * sur le besoin net de la variété, toutes semaines réunies, moins son stock une seule fois : par semaine, chaque
	 * ligne retranche le stock entier, et une variété à qui son stock ne suffit pas sur la saison paraîtrait couverte.
	 * Une variété manque de fournisseur pour ses semences, pour ses plants ou pour les deux, et la réponse reste la même
	 * d'un regroupement à l'autre. Une ligne sans variété vaut pour son espèce. `$items` est groupé par espèce, ou par
	 * semaine puis par espèce quand `$byWeek` le dit. Rend les clés de `getSeedlingKey()`.
	 */
	protected static function getSeedlingWithoutSupplier(array $items, bool $byWeek): array {

		$varieties = [];

		foreach($byWeek ? $items : [$items] as $itemsWeek) {
			foreach($itemsWeek as ['plant' => $ePlant, 'seeds' => $seeds]) {
				foreach($seeds as $line) {

					$key = self::getSeedlingKey($ePlant, $line);

					$varieties[$key] ??= ['variety' => $line['variety'], 'seeds' => 0, 'youngPlantsBought' => 0];
					$varieties[$key]['seeds'] += $line['seeds'];
					$varieties[$key]['youngPlantsBought'] += $line['youngPlantsBought'];

				}
			}
		}

		$keys = [];

		foreach($varieties as $key => $variety) {

			$variety['purchases'] = self::getSeedlingPurchases($variety);

			if(self::countSeedlingMissing($variety) > 0) {
				$keys[] = $key;
			}

		}

		return $keys;

	}

	protected static function getSeedlingKey(\plant\Plant $ePlant, array $line): string {
		return $ePlant['id'].'-'.($line['variety']->empty() ? '' : $line['variety']['id']);
	}

	/**
	 * Le filtre `noSupplier` : les lignes des variétés que `getSeedlingWithoutSupplier()` retient, et rien d'autre.
	 * Une espèce ou une semaine qui n'en garde aucune sort.
	 */
	public static function filterSeedlingWithoutSupplier(array $items, bool $byWeek): array {

		$keys = array_flip(self::getSeedlingWithoutSupplier($items, $byWeek));

		$filter = function(array $itemsWeek) use($keys): array {

			$values = [];

			foreach($itemsWeek as $item) {

				$item['seeds'] = array_filter($item['seeds'], fn(array $line) => isset($keys[self::getSeedlingKey($item['plant'], $line)]));

				if($item['seeds']) {
					$values[] = $item;
				}

			}

			return $values;

		};

		if($byWeek === FALSE) {
			return $filter($items);
		}

		return array_filter(array_map($filter, $items));

	}

	/**
	 * Les lignes de l'écran regroupées comme on passe commande : d'abord ce qui attend un fournisseur (`missing`), puis
	 * un groupe par fournisseur dans l'ordre de leur nom, comme le bon de commande (`getForSeedlingBySupplier()`), et
	 * enfin ce qui n'a rien à acheter (`nothing`), dont le stock couvre le besoin ou qui ne se produit qu'en plants. Une
	 * variété dont les semences et les plants viennent de deux fournisseurs paraît dans les deux groupes, une fois par
	 * commande.
	 */
	public static function groupSeedlingBySupplier(array $items): array {

		$missing = [];
		$suppliers = [];
		$nothing = [];

		foreach($items as ['plant' => $ePlant, 'seeds' => $seeds]) {

			foreach($seeds as $line) {

				$purchases = $line['purchases'];

				if($purchases === []) {
					$nothing[] = ['plant' => $ePlant, 'line' => $line, 'purchase' => NULL];
					continue;
				}

				foreach($purchases as $purchase) {

					$entry = ['plant' => $ePlant, 'line' => $line, 'purchase' => $purchase];
					$eSupplier = $purchase['supplier'];

					if($eSupplier->empty()) {
						$missing[] = $entry;
					} else {
						$suppliers[$eSupplier['id']] ??= ['supplier' => $eSupplier, 'entries' => []];
						$suppliers[$eSupplier['id']]['entries'][] = $entry;
					}

				}

			}

		}

		uasort($suppliers, fn(array $groupA, array $groupB) => strcasecmp($groupA['supplier']['name'], $groupB['supplier']['name']));

		return [
			'missing' => $missing,
			'suppliers' => $suppliers,
			'nothing' => $nothing,
		];

	}

	// Le bon de commande se lit fournisseur par fournisseur, quand l'écran se lit
	// espèce par espèce : les lignes sont reventilées, et celles qui n'ont rien à
	// commander sortent du document. Le regroupement par semaine demandé à l'écran
	// s'impose au document, où il remplace celui par fournisseur.
	public static function getForSeedlingBySupplier(\structure\Structure $eStructure, int $season, \Search $search): array {

		// L'ordre est celui du filtre « Affichage » et des colonnes de l'écran, pour
		// qu'une même nomenclature se lise partout dans le même sens.
		$sections = [
			'seeds' => [],
			'youngPlantsProduced' => [],
			'youngPlantsBought' => []
		];

		if($search->get('group') === 'week') {

			foreach(self::getForSeedlingByWeek($eStructure, $season, $search) as $week => $items) {
				self::fillSeedlingSections($sections, $items, $week === '' ? NULL : $week);
			}

		} else {

			self::fillSeedlingSections($sections, self::getForSeedling($eStructure, $season, $search), NULL);

			foreach($sections as &$groups) {

				// Le fournisseur non renseigné ferme la liste : c'est ce qui reste à
				// attribuer, pas une commande à passer.
				uasort($groups, function(array $groupA, array $groupB) {

					if($groupA['supplier']->empty() or $groupB['supplier']->empty()) {
						return ($groupA['supplier']->empty() <=> $groupB['supplier']->empty());
					}

					return strcasecmp($groupA['supplier']['name'], $groupB['supplier']['name']);

				});

			}

			unset($groups);

		}

		foreach(array_diff(array_keys($sections), self::getSeedlingSections($search)) as $section) {
			$sections[$section] = [];
		}

		return $sections;

	}

	protected static function fillSeedlingSections(array &$sections, array $items, ?string $week): void {

		foreach($items as ['plant' => $ePlant, 'seeds' => $seeds]) {

			foreach($seeds as $seedsVariety) {

				$eVariety = $seedsVariety['variety'];

				$eSupplierSeed = $eVariety->empty() ? new \work\Supplier() : $eVariety['supplierSeed'];
				$eSupplierPlant = $eVariety->empty() ? new \work\Supplier() : $eVariety['supplierPlant'];
				$stock = $eVariety->empty() ? NULL : $eVariety['stock'];

				self::pushSeedlingLine($sections['seeds'], $ePlant, $seedsVariety, $eSupplierSeed, $week, [
					'needed' => $seedsVariety['seeds'],
					'stock' => $stock,
					'quantity' => max($seedsVariety['seeds'] - (int)$stock, 0)
				]);

				self::pushSeedlingLine($sections['youngPlantsBought'], $ePlant, $seedsVariety, $eSupplierPlant, $week, [
					'quantity' => $seedsVariety['youngPlantsBought']
				]);

				// Un plant autoproduit ne s'achète pas : la feuille le range à part, sans
				// fournisseur, et les semences qu'il consomme figurent dans la section
				// précédente.
				self::pushSeedlingLine($sections['youngPlantsProduced'], $ePlant, $seedsVariety, new \work\Supplier(), $week, [
					'quantity' => $seedsVariety['youngPlantsProduced']
				]);

			}

		}

	}

	// $values porte les colonnes chiffrées de la section : une seule pour les plants,
	// trois pour les semences, dont la dernière est toujours ce qu'il reste à commander.
	protected static function pushSeedlingLine(array &$groups, \plant\Plant $ePlant, array $seedsVariety, \work\Supplier $eSupplier, ?string $week, array $values): void {

		// C'est la première colonne qui dit si la ligne a lieu d'être, pas la dernière :
		// un besoin de semences justifie la variété même quand le stock le couvre en
		// entier, et il ne reste alors rien à acheter.
		if(reset($values) === 0) {
			return;
		}

		// Regroupé par semaine, un même fournisseur se retrouve dans plusieurs groupes :
		// c'est alors la ligne qui le porte, et non plus l'en-tête.
		$key = $week ?? ($eSupplier->empty() ? 0 : $eSupplier['id']);

		$groups[$key] ??= ['supplier' => $eSupplier, 'week' => $week, 'lines' => []];
		$groups[$key]['lines'][] = [
			'plant' => $ePlant,
			'variety' => $seedsVariety['variety'],
			'supplier' => $eSupplier,
			'targeted' => $seedsVariety['targeted']
		] + $values;

	}

	protected static function calculateSeeds(Cultivation $eCultivation, Slice $eSlice, array &$seedsVariety, bool $removeIfEmpty) {

		$eCultivation->expects([
			'plant' => ['plantsSafetyMargin', 'seedsSafetyMargin']
		]);

		$eVariety = $eSlice['variety'];
		$varietyId = $eVariety->empty() ? '' : $eVariety['id'];

		$seeds = NULL;
		$youngPlantsProduced = NULL;
		$youngPlantsBought = NULL;
		$targeted = NULL;
		$error = NULL;

		switch($eCultivation['seedling']) {

			case Cultivation::SOWING :
				$seeds = $eCultivation->getSeeds($eSlice, $targeted, $eCultivation['plant']['seedsSafetyMargin'], error: $error);
				break;

			case Cultivation::YOUNG_PLANT :

				$seeds = $eCultivation->getSeeds($eSlice, $targeted, $eCultivation['plant']['plantsSafetyMargin']);
				$youngPlantsProduced = $eCultivation->getYoungPlants($eSlice, $targeted, $eCultivation['plant']['plantsSafetyMargin'], error: $error);
				break;

			case Cultivation::YOUNG_PLANT_BOUGHT :
				$youngPlantsBought = $eCultivation->getYoungPlants($eSlice, $targeted, error: $error);
				break;

			default :
				$error = 'seedling';

		}

		if($removeIfEmpty) {

			switch($eCultivation['seedling']) {

				case Cultivation::SOWING :
				case Cultivation::YOUNG_PLANT :
					if($seeds === 0) {
						return;
					}
					break;

				case Cultivation::YOUNG_PLANT_BOUGHT :
					if($youngPlantsBought === 0) {
						return;
					}
					break;

			}

		}

		if(empty($seedsVariety[$varietyId])) {

			$seedsVariety[$varietyId] = [
				'variety' => $eVariety,
				'error' => FALSE,
				'targeted' => FALSE,
				'seeds' => 0,
				'youngPlantsProduced' => 0,
				'youngPlantsBought' => 0,
				'cultivations' => []
			];

		}

		if($error) {
			$seedsVariety[$varietyId]['error'] = TRUE;
		}

		$seedsVariety[$varietyId]['cultivations'][] = [
			'series' => $eCultivation['series'],
			'cultivation' => $eCultivation,
			'slice' => $eSlice,
			'seeds' => $seeds,
			'error' => $error,
			'targeted' => $targeted,
			'youngPlantsProduced' => $youngPlantsProduced,
			'youngPlantsBought' => $youngPlantsBought
		];

		$seedsVariety[$varietyId]['seeds'] += $seeds;
		$seedsVariety[$varietyId]['youngPlantsProduced'] += $youngPlantsProduced;
		$seedsVariety[$varietyId]['youngPlantsBought'] += $youngPlantsBought;
		$seedsVariety[$varietyId]['targeted'] = ($targeted or $seedsVariety[$varietyId]['targeted']);

	}

	public static function fillSliceStats(Cultivation $eCultivation): void {

		if($eCultivation->empty()) {
			return;
		}

		$eCultivation->expects([
			'series',
			'cSlice',
			'plant' => ['seedsSafetyMargin', 'plantsSafetyMargin']
		]);

		if($eCultivation['cSlice']->empty()) {

			$eCultivation['cSlice']->append(new Slice([
				'variety' => new \plant\Variety(),
				'partPercent' => 100,
				'partArea' => $eCultivation['series']['area'],
				'partLength' => $eCultivation['series']['length']
			]));

		}

		$error = NULL;

		foreach($eCultivation['cSlice'] as $eSlice) {

			$eSlice['targeted'] = $eCultivation['series']->isTargeted();

			$eSlice['youngPlants'] = $eCultivation->getYoungPlants($eSlice, safetyMargin: match($eCultivation['seedling']) {
				Cultivation::YOUNG_PLANT => $eCultivation['plant']['plantsSafetyMargin'],
				default => NULL
			}, error: $error);

			$eSlice['seeds'] = $eCultivation->getSeeds($eSlice, safetyMargin: match($eCultivation['seedling']) {
				Cultivation::SOWING => $eCultivation['plant']['seedsSafetyMargin'],
				Cultivation::YOUNG_PLANT => $eCultivation['plant']['plantsSafetyMargin'],
				default => NULL
			});

			$eSlice['area'] = self::getArea($eCultivation['series'], $eCultivation, $eSlice);

		}

		$eCultivation['sliceError'] = $error;

	}

	public static function getArea(Series $eSeries, Cultivation $eCultivation, Slice $eSlice): ?float {

		$area = $eSeries['area'] ?? $eSeries['areaTarget'];

		if($area === NULL) {
			return NULL;
		}

		switch($eCultivation['varietiesUnit']) {

			case Cultivation::PLANT :
				if($eCultivation['density'] === NULL or $eCultivation['density'] === 0.0) {
					return NULL;
				} else {
					return round($eSlice['partPlant'] / $eCultivation['density'], 1);
				}

			case Cultivation::TRAY :
				if($eCultivation['density'] === NULL or $eCultivation['density'] === 0.0) {
					return NULL;
				} else {
					return round($eSlice['partTray'] * $eCultivation['varietiesTool']['routineValue']['value'] / $eCultivation['density'], 1);
				}

		}

		return match($eCultivation['varietiesUnit']) {
			Cultivation::PERCENT => round($eSlice['partPercent'] / 100 * $area, 1),
			Cultivation::LENGTH => ($eSeries['use'] === Series::BED) ? round($eSlice['partLength'] / ($eSeries['length'] ?? $eSeries['lengthTarget']) * $area, 1) : NULL,
			Cultivation::AREA => ($eSeries['use'] === Series::BLOCK) ? round($eSlice['partArea'], 1) : NULL,
		};

	}

	public static function getForHarvesting(\structure\Structure $eStructure, int $season): \Collection {

		$eAction = \work\ActionLib::getByStructure($eStructure, fqn: ACTION_RECOLTE);

		$ccCultivation = Cultivation::model()
			->select(Cultivation::getSelection())
			->select([
				'series' => [
					'cccPlace' => PlaceLib::delegateBySeries()
				],
				'cTask' => Task::model()
					->select([
						'action' => ['fqn'],
						'minDoneWeek' => new \Sql('MIN(doneWeek)'),
						'maxDoneWeek' => new \Sql('MAX(doneWeek)'),
						'count' => new \Sql('COUNT(*)', 'int')
					])
					->whereAction($eAction)
					->whereStatus(Task::DONE)
					->group(['cultivation', 'action'])
					->delegateCollection('cultivation'),
				'firstTaskWeek' => self::delegateFirstTaskWeek($eStructure),
			])
			->whereStructure($eStructure)
			->whereSeason($season)
			->sort(['startWeek' => SORT_ASC, 'mainUnit' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, ['plant', NULL]);

		self::orderByPlant($ccCultivation);

		// La recherche de l'écran cherche aussi dans le matériel : sans cet appel, la
		// famille existerait dans le champ et ne proposerait rien.
		self::addSearchTools($eStructure, self::getTasksForSearch($eStructure, $ccCultivation), $ccCultivation);
		self::addSearchIdle($eStructure, $ccCultivation);

		foreach($ccCultivation as $cCultivation) {

			foreach($cCultivation as $eCultivation) {

				$harvesting = [
					'nHarvest' => 0,
					'firstHarvest' => NULL,
					'lastHarvest' => NULL
				];

				foreach($eCultivation['cTask'] as $eTask) {

					$harvesting['nHarvest'] = round((strtotime($eTask['maxDoneWeek']) - strtotime($eTask['minDoneWeek'])) / 86400 / 7) + 1;
					$harvesting['firstHarvest'] = strtotime($eTask['minDoneWeek']);
					$harvesting['lastHarvest'] = strtotime($eTask['maxDoneWeek']);

				}

				$eCultivation['harvesting'] = $harvesting;

			}

		}

		self::fillHarvestedByWeek($eStructure, $season, $ccCultivation);

		return $ccCultivation;

	}

	/** Pose sur chaque culture son récolté semaine par semaine (`getHarvestedByWeek()`), pour Récoltes et Séries. */
	public static function fillHarvestedByWeek(\structure\Structure $eStructure, int $season, \Collection $ccCultivation): void {

		$harvested = self::getHarvestedByWeek($eStructure, $season, $ccCultivation);

		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivation) {
				$eCultivation['harvestedByWeek'] = $harvested[$eCultivation['id']] ?? [];
			}
		}

	}

	/**
	 * Le récolté de chaque culture semaine par semaine, par culture, puis par unité, puis par semaine, pour les barres
	 * et le cumul de Récoltes, et la récolte par semaine des espèces de Séries. Une seule lecture, bornée à l'axe de la
	 * saison, hors duquel rien ne se dessine : la semaine d'une récolte peut s'écarter de plus d'un an de celle de son
	 * intervention (`harvestWeeks`).
	 */
	public static function getHarvestedByWeek(\structure\Structure $eStructure, int $season, \Collection $ccCultivation): array {

		$ids = [];

		foreach($ccCultivation as $cCultivation) {
			$ids = array_merge($ids, $cCultivation->getIds());
		}

		if($ids === []) {
			return [];
		}

		// Les trois années de l'axe de Séries et Récoltes (`PlaceUi::getCalendarContinuous()`), dont la barre des années
		// peut ouvrir sa fenêtre au-delà de décembre quand les récoltes s'y prolongent
		$first = toWeek(($season - 1).'-01-01');
		$last = toWeek(($season + 1).'-12-31');

		$cHarvest = Harvest::model()
			->select([
				'cultivation',
				'unit',
				'week',
				'quantity' => new \Sql('SUM(quantity)', 'float')
			])
			->whereStructure($eStructure)
			->whereWeek('BETWEEN', new \Sql(Harvest::model()->format($first).' AND '.Harvest::model()->format($last)))
			->whereCultivation('IN', $ids)
			->group(['cultivation', 'unit', 'week'])
			// Dans une base de structure, `structure` est la même sur toutes les lignes : laissé à lui-même, MySQL parcourt
			// l'index (structure, date) en entier au lieu de la plage de semaines
			->option('index-force', ['structure', 'week'])
			->getCollection();

		$harvested = [];

		foreach($cHarvest as $eHarvest) {
			$harvested[$eHarvest['cultivation']['id']][$eHarvest['unit']][$eHarvest['week']] = $eHarvest['quantity'];
		}

		return $harvested;

	}

	/**
	 * Une sélection par requête : un délégué est un modèle, que la requête qui le lit consomme.
	 *
	 * `structure`, `density`, `bunchWeight` et `unitWeight` servent « Récolter » sur les séries cochées, qui crée
	 * l'intervention d'une série depuis sa culture (`\planning\HarvestWeekLib::getTasksForBatch()`) : le droit
	 * d'écrire se juge sur la structure, le partage au nombre de plants lit la densité, et la quantité en bottes
	 * ou en pièces se convertit par les poids de la culture, comme sur l'intervention (`Task::getSelection()`).
	 */
	public static function getHarvestWeekSelection(): array {

		return [
			'id', 'structure', 'season', 'startWeek', 'startAction', 'harvestWeeksExpected', 'mainUnit', 'yieldExpected', 'density', 'bunchWeight', 'unitWeight',
			'series' => [
				'name', 'structure', 'season', 'status', 'use', 'cycle', 'perennialSeason', 'area', 'areaTarget',
				'cccPlace' => PlaceLib::delegateBySeries()
			],
			'plant' => ['name', 'fqn', 'vignette', 'crateWeight'],
			'cSlice' => SliceLib::delegateByCultivation()
		];

	}

	/**
	 * Les cultures de l'écran des récoltes de la semaine. `$cPlant` borne la liste aux cultures de ces espèces,
	 * vide pour toutes : la saisie d'une récolte ne relit que les espèces qu'elle peut changer
	 * (`\planning\HarvestWeekLib::getPlantsAround()`), selon la même règle d'entrée que l'écran entier.
	 * `$properties` remplace la sélection de l'écran quand l'appelant ne lit que le rang des lignes ; sans
	 * délégué, elle sert aux deux requêtes, quand celle de l'écran se reconstruit pour chacune
	 * (`getHarvestWeekSelection()`).
	 *
	 * Les parts posées ici sont les candidates de l'écran : les couples variété · calibre qui portent dans la
	 * semaine une quantité, ou du temps sur une intervention de récolte de la culture (`getHarvestTimed()`).
	 * Le temps qui compte est celui que l'écran somme, connu après lui : c'est
	 * `\planning\HarvestWeekLib::keepParts()` qui garde celles qui ont une ligne.
	 *
	 * `$previous` lit aussi le récolté de la semaine d'avant, que seule la vue Semaine montre : la culture le
	 * porte en `harvestedWeekPrevious`, chaque part en `weekPrevious`, et une part récoltée la semaine d'avant
	 * est candidate, pour que ce récolté garde une ligne où se lire (décision du 21/10).
	 *
	 * `$cultivationsCard` ajoute à la liste les cultures de la structure qu'une carte de la Semaine désigne, hors de la
	 * règle et quelle que soit l'ouverture de leur série : une récolte en retard s'y saisit aussi (`harvestWeek:open`).
	 */
	public static function getForHarvestWeek(\structure\Structure $eStructure, string $week, \Collection $cPlant = new \Collection(), ?array $properties = NULL, bool $previous = FALSE, array $cultivationsCard = []): \Collection {

		[$harvested, $parts] = self::getHarvestedByCultivation(self::applyHarvestedInWeek(Harvest::model(), $eStructure, $week, $cPlant)->getCollection());

		$cCultivation = self::applyExpectedInWeek(Cultivation::model(), $eStructure, $week, $cPlant)
			->select($properties ?? self::getHarvestWeekSelection())
			->getCollection(index: 'id');

		$cultivationsOther = array_diff(
			array_unique([
				...array_keys($harvested),
				...self::getStartedOrJustEnded($eStructure, $week, $cPlant),
				...self::applyHarvestedInWeekPrevious(Harvest::model(), $eStructure, $week, $cPlant)->getColumn('cultivation')->getIds(),
				...$cultivationsCard
			]),
			$cCultivation->getIds()
		);

		if($cultivationsOther !== []) {

			$cCultivationOther = self::applyByIds(Cultivation::model(), $eStructure, $cultivationsOther)
				->select($properties ?? self::getHarvestWeekSelection())
				->getCollection(index: 'id');

			$cCultivation->mergeCollection($cCultivationOther, reindex: FALSE);

		}

		$timed = self::getHarvestTimed($eStructure, $week, $cCultivation->getIds());

		[$harvestedPrevious, $partsPrevious] = $previous ?
			HarvestLib::getTotalInWeek($eStructure, $cCultivation, toWeek(week_date_starts($week).' - 7 days')) :
			[[], []];

		foreach($cCultivation as $eCultivation) {

			$eCultivation['harvestedDays'] = $harvested[$eCultivation['id']] ?? [];
			$eCultivation['harvestedWeekPrevious'] = $harvestedPrevious[$eCultivation['id']] ?? [];

			$cultivationParts = [];

			foreach(($timed[$eCultivation['id']] ?? []) + ($partsPrevious[$eCultivation['id']] ?? []) as $key => $part) {
				$parts[$eCultivation['id']][$key] ??= [
					'key' => $key,
					'eVariety' => $part['eVariety'],
					'eSize' => $part['eSize'],
					'days' => []
				];
			}

			foreach($parts[$eCultivation['id']] ?? [] as $key => $part) {

				$part['days'] = self::filterHarvestedDays($part['days']);
				$part['weekPrevious'] = $partsPrevious[$eCultivation['id']][$key]['quantities'] ?? [];

				if($part['days'] !== [] or $part['weekPrevious'] !== [] or array_key_exists($key, $timed[$eCultivation['id']] ?? [])) {
					$cultivationParts[$key] = $part;
				}

			}

			$eCultivation['harvestedParts'] = self::filterVentilated($cultivationParts);

		}

		return $cCultivation->find(fn($eCultivation) => ($eCultivation['series']['status'] === Series::OPEN or $eCultivation['harvestedDays'] !== [] or in_array($eCultivation['id'], $cultivationsCard, TRUE)));

	}

	// Les semaines `YYYY-Www` se comparent comme du texte.
	private static function getStartedOrJustEnded(\structure\Structure $eStructure, string $week, \Collection $cPlant): array {

		$weekPrevious = toWeek(week_date_starts($week).' - 7 days');

		$cCultivation = self::applyHarvestWindow(Cultivation::model(), $eStructure, $week, $cPlant)
			->select(['id', 'harvestWeeks', 'harvestWeeksExpected'])
			->getCollection();

		$cultivations = [];

		foreach($cCultivation as $eCultivation) {

			$expectedLast = max($eCultivation['harvestWeeksExpected']);
			$started = array_any($eCultivation['harvestWeeks'] ?? [], fn($harvestWeek) => $harvestWeek < $week);

			if(($started and $week <= $expectedLast) or $expectedLast === $weekPrevious) {
				$cultivations[] = $eCultivation['id'];
			}

		}

		return $cultivations;

	}

	public static function applyHarvestWindow(CultivationModel $mCultivation, \structure\Structure $eStructure, string $week, \Collection $cPlant = new \Collection()): CultivationModel {

		$season = week_year($week);

		$mSeriesOpen = new SeriesModel();
		$mSeriesOpen
			->select('id')
			->whereStructure($eStructure)
			->whereSeason('IN', [$season - 1, $season, $season + 1])
			->whereStatus(Series::OPEN);

		return $mCultivation
			->whereStructure($eStructure)
			->whereSeason('IN', [$season - 1, $season, $season + 1])
			->whereSeries('IN', $mSeriesOpen->getSql())
			->wherePlant('IN', $cPlant, if: $cPlant->notEmpty())
			->where('JSON_LENGTH('.$mCultivation->field('harvestWeeksExpected').') > 0');

	}

	// Une série close en sort par le filtre final de `getForHarvestWeek()`, sauf récolte dans la semaine.
	public static function applyHarvestedInWeekPrevious(HarvestModel $mHarvest, \structure\Structure $eStructure, string $week, \Collection $cPlant = new \Collection()): HarvestModel {

		return self::applyHarvestPlants($mHarvest, $eStructure, $cPlant)
			->select(['cultivation'])
			->whereStructure($eStructure)
			->whereWeek(toWeek(week_date_starts($week).' - 7 days'))
			->whereCultivation('!=', NULL)
			->group('cultivation');

	}

	/**
	 * Le récolté des cultures des espèces `$cPlant`, toutes quand la liste est vide. La récolte ne porte pas
	 * l'espèce : elle se lit par la culture, dans la même base.
	 */
	public static function applyHarvestPlants(HarvestModel $mHarvest, \structure\Structure $eStructure, \Collection $cPlant): HarvestModel {

		if($cPlant->empty()) {
			return $mHarvest;
		}

		$mCultivation = new CultivationModel()
			->select('id')
			->whereStructure($eStructure)
			->wherePlant('IN', $cPlant);

		// Colonne qualifiée : `applyHarvestedInWeek()` joint `Task`, qui porte aussi `cultivation`.
		return $mHarvest->where('m1.cultivation', 'IN', $mCultivation->getSql());

	}

	private static function getHarvestedByCultivation(\Collection $cHarvest): array {

		$harvested = [];
		$parts = [];

		foreach($cHarvest as $eHarvest) {

			$cultivation = $eHarvest['cultivation']['id'];
			$date = $eHarvest['date'];
			$unit = $eHarvest['unit'];

			$harvested[$cultivation][$date][$unit] = ($harvested[$cultivation][$date][$unit] ?? 0.0) + $eHarvest['total'];

			$key = self::getHarvestPartKey($eHarvest['variety'], $eHarvest['harvestSize']);

			$parts[$cultivation][$key] ??= [
				'key' => $key,
				'eVariety' => $eHarvest['variety'],
				'eSize' => $eHarvest['harvestSize'],
				'days' => []
			];

			$parts[$cultivation][$key]['days'][$date][$unit] = $eHarvest['total'];

		}

		$harvested = array_map(self::filterHarvestedDays(...), $harvested);
		$harvested = array_filter($harvested, fn($days) => $days !== []);

		return [$harvested, $parts];

	}

	/**
	 * Les cultures que « Nouvelle intervention » et « Nouvelle récolte » peuvent proposer, sans la sélection
	 * des Récoltes : ce qui sert à les ranger et à les retenir (`HarvestWeekLib::rank()`). Une saison donnée
	 * remplace les trois saisons autour de la semaine, et un nom vide n'écarte rien. Les cultures écartées le sont
	 * avant que l'appelant ne coupe la liste, qui garde ainsi sa pleine mesure.
	 */
	public static function getForTaskQuery(\structure\Structure $eStructure, string $week, ?int $season, string $name, array $cultivationsExcluded = []): \Collection {

		return self::applyTaskQuery(Cultivation::model(), $eStructure, $week, $season, $name)
			->select([
				'id', 'season', 'harvestWeeks', 'harvestWeeksExpected',
				'series' => ['name'],
				'plant' => ['name']
			])
			->whereId('NOT IN', $cultivationsExcluded, if: $cultivationsExcluded !== [])
			->getCollection(index: 'id');

	}

	public static function applyTaskQuery(CultivationModel $mCultivation, \structure\Structure $eStructure, string $week, ?int $season, string $name): CultivationModel {

		$seasons = ($season === NULL) ? [week_year($week) - 1, week_year($week), week_year($week) + 1] : [$season];

		$mSeriesOpen = new SeriesModel();
		$mSeriesOpen
			->select('id')
			->whereStructure($eStructure)
			->whereSeason('IN', $seasons)
			->whereStatus(Series::OPEN);

		if($name !== '') {
			self::whereName($mCultivation, $eStructure, $name);
		}

		return $mCultivation
			->whereStructure($eStructure)
			->whereSeason('IN', $seasons)
			->whereSeries('IN', $mSeriesOpen->getSql());

	}

	public static function getForHarvestSuggestion(\structure\Structure $eStructure, string $week, array $cultivationsExcluded): \Collection {

		$season = week_year($week);

		$mSeriesOpen = new SeriesModel();
		$mSeriesOpen
			->select('id')
			->whereStructure($eStructure)
			->whereSeason('IN', [$season - 1, $season, $season + 1])
			->whereStatus(Series::OPEN);

		return Cultivation::model()
			->select([
				'id', 'season', 'harvestWeeksExpected',
				'series' => ['name'],
				'plant' => ['name']
			])
			->whereStructure($eStructure)
			->whereSeason('IN', [$season - 1, $season, $season + 1])
			->whereSeries('IN', $mSeriesOpen->getSql())
			->whereId('NOT IN', $cultivationsExcluded, if: $cultivationsExcluded !== [])
			->where('JSON_LENGTH('.Cultivation::model()->field('harvestWeeksExpected').') > 0')
			->getCollection(index: 'id');

	}

	/**
	 * Les cultures d'une série dans la sélection de l'écran des récoltes, rangées par espèce comme `getBySeries()`.
	 */
	public static function getBySeriesForHarvestWeek(\structure\Structure $eStructure, Series $eSeries): \Collection {

		return Cultivation::model()
			->select(self::getHarvestWeekSelection())
			->whereStructure($eStructure)
			->whereSeries($eSeries)
			->getCollection(index: 'id')
			->sort(function(Cultivation $e1, Cultivation $e2) {
				return \L::getCollator()->compare($e1['plant']['name'], $e2['plant']['name']);
			});

	}

	/**
	 * Les cultures d'une espèce que « Espèce ou série » peut proposer autour de la semaine (`applyTaskQuery()`), dans
	 * la sélection de l'écran des récoltes.
	 */
	public static function getByPlantForHarvestWeek(\structure\Structure $eStructure, string $week, \plant\Plant $ePlant): \Collection {

		return self::applyTaskQuery(Cultivation::model(), $eStructure, $week, NULL, '')
			->select(self::getHarvestWeekSelection())
			->wherePlant($ePlant)
			->getCollection(index: 'id');

	}

	public static function getByIdsForHarvestWeek(\structure\Structure $eStructure, array $cultivations): \Collection {

		if($cultivations === []) {
			return new \Collection();
		}

		return self::applyByIds(Cultivation::model(), $eStructure, $cultivations)
			->select(self::getHarvestWeekSelection())
			->getCollection(index: 'id');

	}

	public static function applyExpectedInWeek(CultivationModel $mCultivation, \structure\Structure $eStructure, string $week, \Collection $cPlant = new \Collection()): CultivationModel {

		$season = week_year($week);

		return $mCultivation
			->whereStructure($eStructure)
			->whereSeason('IN', [$season - 1, $season, $season + 1])
			->wherePlant('IN', $cPlant, if: $cPlant->notEmpty())
			->where('JSON_CONTAINS('.$mCultivation->field('harvestWeeksExpected').', JSON_QUOTE('.$mCultivation->format($week).'))');

	}

	public static function applyHarvestedInWeek(HarvestModel $mHarvest, \structure\Structure $eStructure, string $week, \Collection $cPlant = new \Collection()): HarvestModel {

		return self::applyHarvestPlants($mHarvest, $eStructure, $cPlant)
			->select([
				'cultivation', 'date', 'unit',
				'total' => new \Sql('ROUND(SUM(m1.quantity), 3)', 'float')
			])
			->join(Task::model()
				->select([
					'variety' => ['name'],
					'harvestSize' => ['name'],
				]), 'm2.id = m1.task')
			->where('m1.structure', $eStructure)
			->where('m1.week', $week)
			->where('m1.cultivation IS NOT NULL')
			->group([new \Sql('m1.cultivation'), new \Sql('m1.date'), new \Sql('m1.unit'), new \Sql('m2.variety'), new \Sql('m2.harvestSize')]);

	}

	/**
	 * Les parts d'une culture ventilée, aucune quand aucune ne nomme de variété ni de calibre : « Non spécifiée »
	 * seule est la culture entière.
	 */
	public static function filterVentilated(array $parts): array {

		$ventilated = array_filter($parts, fn($part) => $part['eVariety']->notEmpty() or $part['eSize']->notEmpty());

		return ($ventilated === []) ? [] : $parts;

	}

	/**
	 * Les couples variété · calibre qui portent du temps dans la semaine sur une intervention de récolte de ces
	 * cultures, d'une personne nommée. C'est plus large que ce que l'écran somme (`\planning\HarvestWeekLib::prepareTime()`),
	 * qui en décide ensuite. Une structure qui ne suit pas le temps n'en lit aucun.
	 */
	private static function getHarvestTimed(\structure\Structure $eStructure, string $week, array $cultivations): array {

		if($eStructure->hasTime() === FALSE or $cultivations === []) {
			return [];
		}

		$cTimesheet = self::applyHarvestTimedInWeek(Timesheet::model(), $eStructure, $week, $cultivations)->getCollection();

		$timed = [];

		foreach($cTimesheet as $eTimesheet) {

			$key = self::getHarvestPartKey($eTimesheet['variety'], $eTimesheet['harvestSize']);

			$timed[$eTimesheet['cultivation']['id']][$key] ??= [
				'eVariety' => $eTimesheet['variety'],
				'eSize' => $eTimesheet['harvestSize']
			];

		}

		return $timed;

	}

	/**
	 * La requête de `getHarvestTimed()`, une ligne par culture et par couple variété · calibre, posée sur le
	 * modèle reçu pour que `HarvestExplainTest` mesure celle du produit et non une copie.
	 */
	public static function applyHarvestTimedInWeek(TimesheetModel $mTimesheet, \structure\Structure $eStructure, string $week, array $cultivations): TimesheetModel {

		return $mTimesheet
			->select(['cultivation'])
			->join(Task::model()
				->select([
					'variety' => ['name'],
					'harvestSize' => ['name'],
				]), 'm2.id = m1.task')
			->where('m1.structure', $eStructure)
			->where('m1.date', '>=', week_date_starts($week))
			->where('m1.date', '<=', week_date_ends($week))
			->where('m1.cultivation', 'IN', $cultivations)
			->where('m1.user IS NOT NULL')
			->where('m1.time > 0')
			->where('m2.action', \work\ActionLib::getByStructure($eStructure, fqn: ACTION_RECOLTE))
			->group([new \Sql('m1.cultivation'), new \Sql('m2.variety'), new \Sql('m2.harvestSize')]);

	}

	public static function getHarvestPartKey(\plant\Variety $eVariety, \plant\Size $eSize): string {

		return ($eVariety->empty() ? '0' : $eVariety['id']).'-'.($eSize->empty() ? '0' : $eSize['id']);

	}

	public static function filterHarvestedDays(array $days): array {

		foreach($days as $date => $units) {

			$units = array_map(fn($quantity) => round($quantity, 3), $units);
			$units = array_filter($units, fn($quantity) => $quantity !== 0.0);

			if($units === []) {
				unset($days[$date]);
			} else {
				$days[$date] = $units;
			}

		}

		return $days;

	}

	public static function applyByIds(CultivationModel $mCultivation, \structure\Structure $eStructure, array $cultivations): CultivationModel {

		return $mCultivation
			->whereStructure($eStructure)
			->whereId('IN', $cultivations);

	}

	/**
	 * Les cultures des séries qui portent l'un de ces noms.
	 */
	public static function applyBySeriesName(CultivationModel $mCultivation, \structure\Structure $eStructure, array $names): CultivationModel {

		$mSeries = new SeriesModel()
			->select('id')
			->whereStructure($eStructure)
			->whereName('IN', $names);

		return $mCultivation
			->whereStructure($eStructure)
			->whereSeries('IN', $mSeries->getSql());

	}

	/**
	 * Par début de mot, sur le nom de la série ou celui de l'espèce.
	 */
	private static function whereName(CultivationModel $mCultivation, \structure\Structure $eStructure, string $query): void {

		$like = fn(\ModuleModel $m, string $property) => '('.$m->field($property).' LIKE '.$m->format($query.'%').' OR '.$m->field($property).' LIKE '.$m->format('% '.$query.'%').')';

		$mSeriesNamed = new SeriesModel();
		$mSeriesNamed
			->select('id')
			->whereStructure($eStructure)
			->where($like($mSeriesNamed, 'name'));

		$mPlant = new \plant\PlantModel();
		$plantIds = $mPlant
			->select('id')
			->whereStructure($eStructure)
			->where($like($mPlant, 'name'))
			->getColumn('id');

		$mCultivation->or(
			fn() => $this->whereSeries('IN', $mSeriesNamed->getSql()),
			fn() => $this->wherePlant('IN', $plantIds)
		);

	}

	public static function getPaceByStructure(\structure\Structure $eStructure, int $season, \Collection $cAction): \Collection {

		$ccCultivation = \series\CultivationLib::getWorkingTimeByStructure($eStructure, $season, new \Search([
			'cAction' => $cAction
		]));

		$cPlant = new \Collection();

		foreach($ccCultivation as $cCultivation) {

			$ePlant = $cCultivation->first()['plant'];

			$cTask = new \Collection();
			$cTaskHarvested = new \Collection();

			$area = 0;

			foreach($cCultivation as $eCultivation) {

				$eSeries = $eCultivation['series'];

				$area += $eSeries['area'];

				foreach($eCultivation['cTaskWorked'] as $eTask) {

					if($eTask['totalTime'] === NULL) {
						continue;
					}

					$eAction = $eTask['action'];

					if($cTask->offsetExists($eAction['id']) === FALSE) {
						$cTask[$eAction['id']] = $eTask;
						$cTask[$eAction['id']]['area'] = 0;
						$cTask[$eAction['id']]['plants'] = 0;
					} else {
						$cTask[$eAction['id']]['totalTime'] += $eTask['totalTime'];
					}

					$cTask[$eAction['id']]['area'] += $eSeries['area'];
					$cTask[$eAction['id']]['plants'] += $eCultivation['density'] * $eSeries['area'];

				}

				foreach($eCultivation['cTaskHarvested'] as $eTaskHarvested) {

					$unit = $eTaskHarvested['harvestUnit'];

					if($unit === NULL) {
						continue;
					}

					if($cTaskHarvested->offsetExists($unit) === FALSE) {
						$cTaskHarvested[$unit] = new Task([
							'harvestUnit' => $unit,
							'totalHarvested' => 0,
							'totalTime' => 0,
						]);
					}

					$cTaskHarvested[$unit]['totalHarvested'] += $eTaskHarvested['totalHarvested'];
					$cTaskHarvested[$unit]['totalTime'] += $eTaskHarvested['totalTime'];

				}

			}

			if($area === 0) {
				continue;
			}

			$ePlant['area'] = $area;
			$ePlant['cTask'] = $cTask;
			$ePlant['cTaskHarvested'] = $cTaskHarvested;

			$cPlant[$ePlant['id']] = $ePlant;

		}

		return $cPlant;

	}

	/**
	 * Le temps de travail de chaque culture, que lisent Temps de travail et Séries : le temps passé sur la culture, la
	 * part de celui passé sur le sol de sa série, et les deux par action, dans `cTaskWorked`, avec la récolte de chaque
	 * intervention de récolte pour en dire la cadence.
	 */
	public static function fillWorkingTime(\structure\Structure $eStructure, \Collection $ccCultivation, \Search $search = new \Search()): void {

		$cSeries = $ccCultivation->getColumnCollection('series');

		if($search->has('cAction')) {
			Task::model()->whereAction('IN', $search->get('cAction'));
		}

		$cccTask = Task::model()
			->select([
				'series',
				'cultivation',
				'action' => \work\Action::getSelection(),
				'totalTime' => new \Sql('SUM(time)', 'float'),
				'firstWeek' => new \Sql('MIN(COALESCE(doneWeek, plannedWeek))'),
				'lastWeek' => new \Sql('MAX(COALESCE(doneWeek, plannedWeek))')
			])
			->group(['series', 'cultivation', 'action'])
			->whereSeries('IN', $cSeries)
			->sort(new \Sql('totalTime DESC'))
			->getCollection(index: ['series', 'cultivation', NULL]);

		$cccTaskHarvested = TaskLib::getHarvestedBySeriesCollection($cSeries, $eStructure);

		foreach($ccCultivation as $cCultivation) {

			foreach($cCultivation as $eCultivation) {

				$eSeries = $eCultivation['series'];
				$ccTask = $cccTask[$eSeries['id']] ?? new \Collection();
				$cTaskHarvested = $cccTaskHarvested[$eSeries['id']][$eCultivation['id']] ?? new \Collection();

				$cTaskPlant = $ccTask[$eCultivation['id']] ?? new \Collection();
				$cTaskSoil = $ccTask[''] ?? new \Collection();

				$eCultivation['totalTimePlant'] = $cTaskPlant->sum('totalTime');
				$eCultivation['totalTimeSoil'] = round($cTaskSoil->sum('totalTime') / $eSeries['plants'], 2);

				$cTask = new \Collection();

				foreach($cTaskPlant as $eTask) {
					$cTask[] = new Task([
						'action' => $eTask['action'],
						'totalTime' => $eTask['totalTime'],
						'firstWeek' => $eTask['firstWeek'],
						'lastWeek' => $eTask['lastWeek']
					]);
				}

				foreach($cTaskSoil as $eTask) {
					$cTask[] = new Task([
						'action' => $eTask['action'],
						'totalTime' => round($eTask['totalTime'] / $eSeries['plants'], 2),
						'firstWeek' => $eTask['firstWeek'],
						'lastWeek' => $eTask['lastWeek']
					]);
				}

				$cTask->sort(['totalTime' => SORT_DESC]);

				$eCultivation['cTaskWorked'] = $cTask;
				$eCultivation['cTaskHarvested'] = $cTaskHarvested;

			}

		}

	}

	/**
	 * Le chiffre d'affaires prévisionnel de chaque culture, calculé comme la ligne de son espèce au prévisionnel financier
	 * (`\plant\ForecastLib::fillCultivations()`) : la récolte que la culture garde au plan, arrondie, aux prix et à la
	 * répartition de la prévision de sa saison dans son unité principale, hors taxes chez une structure redevable de la TVA.
	 * Une culture sans prévision, ou dont la prévision n'a aucun prix, n'en a pas (NULL). Rien ne se sème : une saison
	 * sans prévisionnel le reste.
	 */
	public static function fillSales(\structure\Structure $eStructure, \Collection $ccCultivation): void {

		$seasons = [];

		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivation) {
				$seasons[$eCultivation['season']] = TRUE;
			}
		}

		$ccForecastBySeason = [];

		foreach(array_keys($seasons) as $season) {
			$ccForecastBySeason[$season] = \plant\ForecastLib::getReadOnlyByStructure($eStructure, $season);
		}

		$privateVatRate = \plant\ForecastLib::getPrivateVatRate($eStructure, $eStructure->hasVat());

		foreach($ccCultivation as $cCultivation) {

			foreach($cCultivation as $eCultivation) {

				$eForecast = $ccForecastBySeason[$eCultivation['season']][$eCultivation['plant']['id']][$eCultivation['mainUnit']] ?? new \plant\Forecast();
				$eCultivation['eForecast'] = $eForecast;

				if($eForecast->empty() or ($eForecast['proPrice'] === NULL and $eForecast['privatePrice'] === NULL)) {
					$eCultivation['sales'] = NULL;
					continue;
				}

				$eCultivation['sales'] = $eForecast->getSales(round($eCultivation->getHarvestKept()['harvest'] ?? 0), $privateVatRate);

			}

		}

	}

	public static function getWorkingTimeByStructure(\structure\Structure $eStructure, int $season, \Search $search = new \Search()): \Collection {

		$ccCultivation = Cultivation::model()
			->select(Cultivation::getSelection())
			->select([
				'series' => [
					'cccPlace' => PlaceLib::delegateBySeries()
				],
				'firstTaskWeek' => self::delegateFirstTaskWeek($eStructure),
			])
			->whereStructure($eStructure)
			->whereSeason($season)
			->sort(['startWeek' => SORT_ASC, 'mainUnit' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(NULL, NULL, ['plant', NULL]);

		self::orderByPlant($ccCultivation);

		// Même raison que sur les récoltes : la famille Matériel doit avoir de quoi
		// proposer, sinon elle s'affiche vide.
		self::addSearchTools($eStructure, self::getTasksForSearch($eStructure, $ccCultivation), $ccCultivation);
		self::addSearchIdle($eStructure, $ccCultivation);

		self::fillWorkingTime($eStructure, $ccCultivation, $search);

		return $ccCultivation;

	}

	// Décaler une série, c'est décaler tout ce qu'elle prévoit : les interventions
	// à faire, et la campagne de récolte attendue, du même nombre de semaines.
	// Les cultures dont la campagne attendue commence à une semaine ou après :
	// c'est « ce qui suit » côté récolte, quand on décale une intervention.
	public static function getFollowingHarvest(\Collection $cSeries, string $fromWeek): \Collection {

		return self::getWithHarvestExpected($cSeries)->find(function($eCultivation) use($fromWeek) {
			$weeks = $eCultivation['harvestWeeksExpected'];
			sort($weeks);
			return $weeks[0] >= $fromWeek;
		});

	}

	protected static function getWithHarvestExpected(\Collection $cSeries): \Collection {

		// update() recalcule la série derrière : il lui faut structure et series.
		return Cultivation::model()
			->select(['id', 'structure', 'harvestWeeks', 'harvestWeeksExpected', 'series' => Series::getSelection(), 'plant' => ['name']])
			->whereSeries('IN', $cSeries)
			->whereHarvestWeeksExpected('!=', NULL)
			->getCollection()
			->find(fn($eCultivation) => $eCultivation['harvestWeeksExpected'] !== []);

	}

	public static function incrementHarvestPeriodExpectedBySeriesCollection(\Collection $cSeries, int $increment, ?string $fromWeek = NULL): void {

		// Même borne que les interventions (TaskLib::incrementPlannedCollection),
		// qui a déjà posé le refus : ici on s'abstient seulement.
		if($increment === 0 or abs($increment) > 26) {
			return;
		}

		$cCultivation = ($fromWeek === NULL) ? self::getWithHarvestExpected($cSeries) : self::getFollowingHarvest($cSeries, $fromWeek);

		foreach($cCultivation as $eCultivation) {

			$weeks = $eCultivation['harvestWeeksExpected'];

			sort($weeks);

			$firstTs = strtotime($increment.' week', strtotime(week_date_starts($weeks[0])));
			$lastTs = strtotime($increment.' week', strtotime(week_date_starts(end($weeks))));

			self::updateHarvestPeriodExpected($eCultivation, $firstTs, $lastTs);

		}

	}

	// Deux ans de campagne, c'est déjà une erreur de saisie : la base porte des périodes de 1 293 semaines qu'aucun
	// écran n'a jamais voulues. Bornes en semaines ISO, comme le formulaire les poste (SeriesLib::buildHarvestFromForm())
	public static function acceptHarvestSpan(string $first, string $last): bool {

		$firstTs = strtotime(week_date_starts($first));
		$lastTs = strtotime(week_date_starts($last));

		return (
			$firstTs >= strtotime('2000-01-01') and
			$lastTs >= $firstTs and
			$lastTs - $firstTs <= 104 * 7 * 86400 + 3600
		);

	}

	public static function updateHarvestPeriodExpected(Cultivation $e, int $firstTs, int $lastTs): void {

		if($lastTs < $firstTs) {
			[$firstTs, $lastTs] = [$lastTs, $firstTs];
		}

		if(
			$firstTs < strtotime('2000-01-01') or
			self::acceptHarvestSpan(date('o-\WW', $firstTs), date('o-\WW', $lastTs)) === FALSE
		) {
			\Fail::log('Cultivation::harvestPeriod.check');
			return;
		}

		// Les bornes arrivent en secondes et un décalage de N × 604 800 s traverse
		// les changements d'heure : fin octobre, un lundi minuit devient un dimanche
		// 23 h, qui appartient à la semaine d'avant. On recale chaque borne sur son
		// lundi et on avance de semaine en semaine par le calendrier, pas par les
		// secondes — sinon la campagne perd une semaine à chaque passage.
		$firstTs = strtotime('monday this week', $firstTs + 12 * 3600);
		$lastTs = strtotime('monday this week', $lastTs + 12 * 3600);

		$weeks = [];

		for($ts = $firstTs; $ts <= $lastTs; $ts = strtotime('+1 week', $ts)) {
			$weeks[] = date('o-\WW', $ts);
		}

		// Ces bornes ne tombent pas sur des mois entiers : rester en mois perdrait les semaines au prochain enregistrement du formulaire, qui les recalcule depuis les mois.
		$e['harvestPeriodExpected'] = Cultivation::WEEK;
		$e['harvestWeeksExpected'] = array_values(array_unique($weeks));
		$e['harvestMonthsExpected'] = \util\DateLib::convertWeeksToMonths($e['harvestWeeksExpected']);

		self::update($e, ['harvestPeriodExpected', 'harvestWeeksExpected', 'harvestMonthsExpected']);

	}

	/**
	 * « Associer » une espèce récoltée hors série à une culture, sur l'écran Récoltes saisi par espèce : la culture
	 * reçoit la semaine dans sa période de récolte prévue, étendue jusqu'à elle, ou réduite à elle quand la culture
	 * n'en avait pas. Le prévisionnel et les paniers lisent cette période, comme celle qu'un décalage déplace.
	 */
	public static function addHarvestWeekExpected(Cultivation $e, string $week): void {

		$e->expects(['harvestWeeksExpected']);

		$weeks = $e['harvestWeeksExpected'] ?? [];

		if(in_array($week, $weeks, TRUE)) {
			return;
		}

		$weeks[] = $week;
		sort($weeks);

		self::updateHarvestPeriodExpected($e, strtotime(week_date_starts($weeks[0])), strtotime(week_date_starts(end($weeks))));

	}

	public static function orderByPlant(\Collection $cxCultivationInput, \Collection $cPlantPriority = new \Collection()): void {

		$priorities = [];

		if($cPlantPriority->notEmpty()) {
			$position = 0;
			foreach($cPlantPriority as $ePlantPriority) {
				$priorities[$ePlantPriority['id']] = $position++;
			}
		}

		$cPlant = $cxCultivationInput->getColumn('plant', 'plant');

		$cxCultivationInput->uksort(function($a, $b) use($cPlant, $priorities) {

			if($priorities !== []) {

				$positionA = $priorities[$cPlant[$a]['id']] ?? NULL;
				$positionB = $priorities[$cPlant[$b]['id']] ?? NULL;

				if($positionA === NULL and $positionB === NULL) {

				} else if($positionA === NULL) {
					return 1;
				} else if($positionB === NULL) {
					return -1;
				} else {
					return ($positionA < $positionB) ? -1 : 1;
				}

			}

			return \L::getCollator()->compare($cPlant[$a]['name'], $cPlant[$b]['name']);

		});

	}

	public static function delegateFirstTaskWeek(\structure\Structure $eStructure): TaskModel {

		return Task::model()
			->whereAction('IN', \work\ActionLib::getByStructure($eStructure, fqn: [ACTION_SEMIS_DIRECT, ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION]))
			->group('cultivation')
			->delegateProperty('cultivation', new \Sql('MIN(IF(status="'.\series\Task::TODO.'", plannedWeek, doneWeek))'));

	}

	public static function delegateBySeries(?array $select = NULL): CultivationModel {

		return (clone Cultivation::model())
			->select($select ?? Cultivation::getSelection())
			->delegateCollection('series', 'id');

	}

	public static function canDelete(Cultivation $eCultivation): bool {

		$eCultivation->expects('series');

		return Cultivation::model()
			->whereSeries($eCultivation['series'])
			->count() > 1;

	}

	public static function create(Cultivation $e): void {

		$e->expects([
			'structure',
			'series' => ['season', 'area', 'length'],
			'cSlice'
		]);

		Cultivation::model()->beginTransaction();

		$e['season'] = $e['series']['season'];
		$e['area'] = $e['series']['area'];
		$e['length'] = $e['series']['length'];

		\sequence\SliceLib::createVariety($e['cSlice']);

		\sequence\CropLib::calculateDistance($e, $e['series']);

		try {

			parent::create($e);

			if($e->offsetExists('actions')) {
				self::createTasks($e);
			}

			$fw = new \FailWatch();

			// Ajout de la répartition des variétés
			SliceLib::createCollection($e['cSlice']);

			if($fw->ok()) {

				Series::model()->update($e['series'], [
					'plants' => new \Sql('plants + 1')
				]);

				SeriesLib::recalculate($e['structure'], $e['series']);

				Cultivation::model()->commit();

			} else {
				Cultivation::model()->rollBack();
			}

		} catch(\DuplicateException) {

			Cultivation::fail('plant.duplicate');

			Cultivation::model()->rollBack();

		}

	}

	/**
	 * Ce que la frise du formulaire lit d'une production en plus de ses semaines : le matériel de ses étapes
	 * (`actionsTools`), vide sur une production neuve, pour l'afficher.
	 */
	public static function fillFrise(Cultivation $e): void {

		$e['actionsTools'] ??= [];

		$tools = array_merge(...array_values($e['actionsTools']));

		$e['cToolFrise'] = \work\ToolLib::askCollection(array_values(array_unique($tools)), $e['structure']);

	}

	/**
	 * `$actions` à NULL crée une intervention par semaine d'implantation que la production porte, avec son matériel
	 * (`actionsTools`), que seul le formulaire poste : l'API l'écarte (Series_0_1betaApi::getCreateInput()).
	 */
	public static function createTasks(Cultivation $e, ?array $actions = NULL): void {

		$e->expects(['actions']);

		self::createToolsNew($e);

		$actions ??= $e['actions'];

		if($actions === []) {
			return;
		}

		$cAction = \work\ActionLib::getByStructure($e['structure'], fqn: array_keys($actions), index: 'fqn');
		$eCategory = \work\CategoryLib::getByStructure($e['structure'], fqn: CATEGORIE_CULTURE);

		foreach($actions as $action => $week) {

			$eAction = $cAction[$action];

			$tools = $e['actionsTools'][$action] ?? [];

			if(
				$action === ACTION_SEMIS_PEPINIERE and
				$e['varietiesTool']->notEmpty()
			) {
				$tools = array_values(array_unique([...$tools, $e['varietiesTool']['id']]));
			}

			$eTask = new \series\Task([
				'structure' => $e['structure'],
				'action' => $eAction,
				'category' => $eCategory,
				'series' => $e['series'],
				'cultivation' => $e,
				'plant' => $e['plant'],
				'plannedWeek' => $week,
				'status' => Task::TODO,
				'repeatMaster' => new Repeat(),
				'tools' => $tools
			]);

			TaskLib::create($eTask);

		}

	}

	/**
	 * En modification, une semaine d'implantation déplace l'intervention qui la porte : la recréer en poserait une
	 * deuxième. Le panneau n'ouvre la saisie que s'il n'y en a qu'une par action (TaskLib::acceptImplantationUpdate), le
	 * déplacement vise donc toujours la bonne. Le matériel s'écrit sur une intervention à faire seulement. Les autres
	 * interventions de la production n'ont pas de tuile : elles suivent l'implantation déplacée (shiftTasks()).
	 */
	public static function writeTasks(Cultivation $e): void {

		$e->expects(['actions', 'series', 'structure', 'isFirst']);

		self::createToolsNew($e);

		$actionsTools = $e['actionsTools'] ?? [];

		$create = [];
		$shift = NULL;

		// Une semaine vidée dans la frise (Cultivation.e.php, `actionsCleared`) se lit comme une semaine changée en aucune
		$actions = $e['actions'] + array_fill_keys($e['actionsCleared'], NULL);

		$actionsLeft = self::getImplantationActionsLeft($e);

		if($actions !== [] or $actionsLeft !== []) {

			$cAction = \work\ActionLib::getByStructure($e['structure'], fqn: [...array_keys($actions), ...$actionsLeft], index: 'fqn');

			// Une série à plusieurs productions porte les implantations de chacune : une production ne
			// déplace que les siennes et celles posées sur la série (SeriesLib::fillUpdate())
			$cTask = TaskLib::getImplantationBySeries($e['series'], $cAction)->find(fn($eTask) => $eTask['cultivation']->empty() or $eTask['cultivation']->is($e));

			$cTaskByAction = [];

			foreach($cTask as $eTask) {
				$cTaskByAction[$eTask['action']['fqn']] ??= $eTask;
			}

			foreach($actions as $action => $week) {

				// Le formulaire n'ouvre la saisie que sur une action sans ambiguïté ; un
				// POST forgé ne doit pas déplacer une intervention faite pour autant.
				if(TaskLib::acceptImplantationUpdate($cTask, $action) === FALSE) {
					continue;
				}

				$eTask = $cTaskByAction[$action] ?? NULL;

				// Une étape vidée sans intervention n'a rien à retirer. Celle qui en a une la garde, avec son matériel, sans
				// semaine : la tuile revient à « À choisir », et une semaine reposée la replanifie
				if($eTask === NULL) {
					if($week !== NULL) {
						$create[$action] = $week;
					}
					continue;
				}

				// Chaque production poste la semaine d'une implantation posée sur la série : seule la première la déplace et
				// en décale les interventions, sinon la suivante la remettrait à sa semaine chargée et décalerait les siennes
				// en sens inverse
				if($eTask['cultivation']->empty() and $e['isFirst'] === FALSE) {
					continue;
				}

				if($eTask['plannedWeek'] !== $week) {

					// Les autres interventions suivent l'implantation, pas la pépinière : elles se décalent après elle
					if(
						in_array($action, [ACTION_SEMIS_DIRECT, ACTION_PLANTATION], TRUE) and
						$eTask['plannedWeek'] !== NULL and
						$week !== NULL
					) {
						$shift = [$eTask['plannedWeek'], $week];
					}

					TaskLib::updatePlannedCollection(new \Collection([$eTask]), $week);

				}

				// Le build pose une entrée pour chaque étape de `actions`, vide quand rien n'est choisi : le matériel posté remplace celui de l'intervention.
				// Une étape vidée n'en a pas, son intervention garde le sien
				if($week !== NULL) {
					self::writeTaskTools($eTask, $actionsTools[$action]);
				}

			}

			// L'intervention d'une étape que le nouveau mode d'implantation n'a pas ne peut plus se montrer dans la frise
			// ni se déplacer : elle part, comme à la création depuis un itinéraire (SeriesLib::prepareFlows()). Une
			// intervention faite, commencée (temps ou récolte saisis) ou doublée garde ce que l'utilisateur y a mis, et
			// une intervention posée sur la série peut servir une autre production
			foreach($actionsLeft as $action) {

				if(TaskLib::acceptImplantationUpdate($cTask, $action) === FALSE) {
					continue;
				}

				$eTask = $cTaskByAction[$action] ?? NULL;

				if(
					$eTask === NULL or
					$eTask['cultivation']->empty() or
					$eTask->isStarted()
				) {
					continue;
				}

				// La récolte se recalcule sur l'unité que la production reçoit avec ce même enregistrement
				$eTask['cultivation'] = $e;

				TaskLib::delete($eTask);

			}

		}

		if($shift !== NULL) {
			self::shiftTasks($e, ...$shift);
		}

		self::createTasks($e, $create);

	}

	/**
	 * Les étapes d'implantation du mode que la production quitte et que le nouveau n'a pas. Le mode quitté se lit en
	 * base : update() n'écrit la production qu'après writeTasks().
	 */
	private static function getImplantationActionsLeft(Cultivation $e): array {

		$e->expects(['id', 'seedling']);

		$eCultivationSaved = Cultivation::model()
			->select('seedling')
			->whereId($e['id'])
			->get();

		return array_values(array_diff(
			Cultivation::getImplantationActions($eCultivationSaved['seedling']),
			Cultivation::getImplantationActions($e['seedling'])
		));

	}

	/**
	 * Les autres interventions de la production suivent son implantation déplacée du même nombre de semaines, comme
	 * celles d'un itinéraire (SeriesLib::prepareFlows()) : à faire, à une semaine, ni répétées, ni d'implantation ni de
	 * récolte, que la frise porte par ses tuiles et ses semaines. Une intervention posée sur la série sans production suit
	 * la première production du formulaire (`isFirst`, SeriesLib::prepareUpdate()). Ni la saison ni la récolte ne bornent le
	 * décalage, et une intervention faite ne bouge pas.
	 */
	private static function shiftTasks(Cultivation $e, string $from, string $to): void {

		$weeks = (int)round((strtotime($to) - strtotime($from)) / (7 * 86400));

		if($weeks === 0) {
			return;
		}

		$eSeries = $e['series'];

		// Déplacer une intervention recalcule la série (TaskLib::updatePlannedCollection()), qui lit son cycle et sa saison
		$eSeries->expects(['id', 'status', 'cycle', 'season']);

		$cTask = Task::model()
			->select([
				'id', 'structure', 'cultivation', 'plannedWeek',
				'series' => fn() => $eSeries,
				'action' => ['fqn', 'soil']
			])
			->whereSeries($eSeries)
			->whereStatus(Task::TODO)
			->whereRepeat(NULL)
			->wherePlannedWeek('!=', NULL)
			->getCollection()
			->find(fn(Task $eTask) => in_array($eTask['action']['fqn'], [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION, ACTION_RECOLTE], TRUE) === FALSE);

		$byWeek = [];

		foreach($cTask as $eTask) {

			if($eTask['cultivation']->empty() ? ($e['isFirst'] === FALSE) : ($eTask['cultivation']->is($e) === FALSE)) {
				continue;
			}

			$byWeek[toWeek(strtotime($eTask['plannedWeek'].' '.sprintf('%+d', $weeks).' WEEK'))][] = $eTask;

		}

		foreach($byWeek as $week => $tasks) {
			TaskLib::updatePlannedCollection(new \Collection($tasks), $week);
		}

	}

	/**
	 * Le matériel que les étapes de la frise demandent de créer (Cultivation::buildToolsNew()) s'enregistre juste avant
	 * leurs interventions, puis rejoint leur matériel. Une fois créé, il n'est plus à créer : writeTasks() appelle
	 * createTasks() sur la même production.
	 */
	private static function createToolsNew(Cultivation $e): void {

		$actionsTools = $e['actionsTools'] ?? [];

		foreach($e['actionsToolsNew'] ?? [] as $fqn => $cToolNew) {

			foreach($cToolNew as $eTool) {
				$actionsTools[$fqn][] = \work\ToolLib::createByName($eTool)['id'];
			}

			$actionsTools[$fqn] = array_values(array_unique($actionsTools[$fqn]));

		}

		$e['actionsTools'] = $actionsTools;
		$e['actionsToolsNew'] = [];

	}

	private static function writeTaskTools(Task $eTask, array $tools): void {

		$eTask->expects(['tools']);

		if($eTask['tools'] === $tools) {
			return;
		}

		$eTask['tools'] = $tools;

		TaskLib::update($eTask, ['tools']);

	}

	/**
	 * Les productions d'un itinéraire sous la forme d'une production de série, pour une frise ouverte sur les semaines
	 * de l'itinéraire à la saison `$season` : Ajouter une série depuis un itinéraire, et Modifier l'itinéraire
	 * (`$itinerary`), qui n'a pas d'assistant et ne dit, pour chaque étape, que si elle se déplace de la frise
	 * (\sequence\FlowLib::acceptFrise()). `$cFlow` porte les interventions de l'itinéraire. N'écrit rien.
	 */
	public static function getForSequenceForm(\sequence\Sequence $eSequence, \structure\Structure $eStructure, int $season, \Collection $cFlow, bool $itinerary = FALSE): \Collection {

		$cCultivation = self::buildFromSequence($eSequence, $eStructure, $season);
		self::prepareFromSequence($cCultivation, $cFlow, $season);

		$cToolTray = \work\ToolLib::getTraysByStructure($eStructure);
		$cCultivation->setColumn('cTray', $cToolTray);

		// La frise s'ouvre sur les semaines de l'itinéraire, qu'elle nomme pour source, et recompte sur les durées de
		// l'espèce quand on choisit une autre source : l'espèce entière, comme à la création depuis une espèce, pour
		// sa référence dans la bibliothèque
		foreach($cCultivation as $eCultivation) {

			$eCultivation['plant'] = \plant\PlantLib::getById($eCultivation['plant']);
			$eCultivation['fromSequence'] = TRUE;

			if($itinerary) {

				$eCultivation['durations'] = NULL;

				$cFlowCrop = $cFlow->find(fn(\sequence\Flow $eFlow) => $eFlow['crop']->is($eCultivation['crop']));

				$eCultivation['implantation'] = [];

				foreach([ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION, ACTION_RECOLTE] as $fqn) {
					$eCultivation['implantation'][$fqn] = [
						'writable' => \sequence\FlowLib::acceptFrise($cFlowCrop->find(fn(\sequence\Flow $eFlow) => $eFlow['action']['fqn'] === $fqn), harvest: ($fqn === ACTION_RECOLTE)),
						'done' => FALSE
					];
				}

			} else {
				$eCultivation['durations'] = ($eCultivation['seedling'] === NULL) ?
					NULL :
					\plant\CommunityLib::getDurationsBySources($eStructure, $eCultivation['plant'], $eCultivation['series'], $eCultivation['seedling']);
			}

			self::fillFrise($eCultivation);

		}

		return $cCultivation;

	}

	/**
	 * Changer d'espèce dans Modifier l'itinéraire, comme \sequence\CropUi le faisait sur une production : la production
	 * garde ce qui est saisi dans son bloc, l'implantation, la distance, l'unité et les semaines de sa frise, et ne perd
	 * que les variétés, qui ne valent que pour l'ancienne espèce. Les champs numériques reviennent par le navigateur
	 * (series.js). Une valeur qui n'en est pas une garde celle de l'itinéraire : rien ne s'écrit ici, et
	 * \sequence\SequenceLib::prepareUpdate() relit tout à l'enregistrement.
	 */
	public static function changeSequencePlant(Cultivation $eCultivation, \plant\Plant $ePlant, array $input, int $index): void {

		$eCultivation->expects(['crop' => ['plant', 'cSlice']]);

		$eCultivation['cSlice'] = $ePlant->is($eCultivation['crop']['plant']) ? $eCultivation['crop']['cSlice'] : new \Collection();
		$eCultivation['plant'] = $ePlant;

		$eCultivation['seedling'] = var_filter($input['seedling'][$index] ?? NULL, [Cultivation::SOWING, Cultivation::YOUNG_PLANT, Cultivation::YOUNG_PLANT_BOUGHT], $eCultivation['seedling']);
		$eCultivation['distance'] = var_filter($input['distance'][$index] ?? NULL, [Cultivation::SPACING, Cultivation::DENSITY], $eCultivation['distance']);
		$eCultivation['mainUnit'] = var_filter($input['mainUnit'][$index] ?? NULL, [Cultivation::KG, Cultivation::UNIT, Cultivation::BUNCH], $eCultivation['mainUnit']);

		$actions = var_filter($input['actions'][$index] ?? NULL, 'array', []);

		foreach([ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION] as $fqn) {

			$week = $actions[$fqn] ?? NULL;

			if($week === '') {
				unset($eCultivation['actions'][$fqn]);
			} else if(is_string($week) and \Filter::check('week', $week)) {
				$eCultivation['actions'][$fqn] = $week;
			}

		}

		$weeks = array_values(array_filter(
			var_filter($input['harvestWeeksExpected'][$index] ?? NULL, 'array', []),
			fn($week) => is_string($week) and \Filter::check('week', $week)
		));

		if($weeks !== []) {
			$eCultivation['harvestPeriodExpected'] = Cultivation::WEEK;
			$eCultivation['harvestMonthsExpected'] = \util\DateLib::convertWeeksToMonths($weeks);
			$eCultivation['harvestWeeksExpected'] = $weeks;
		} else {
			$eCultivation['harvestPeriodExpected'] = Cultivation::MONTH;
			$eCultivation['harvestMonthsExpected'] = NULL;
			$eCultivation['harvestWeeksExpected'] = NULL;
		}

		self::fillFrise($eCultivation);

	}

	public static function buildFromSequence(\sequence\Sequence $eSequence, \structure\Structure $eStructure, int $season): \Collection {

		$eSequence->expects([
			'id', 'cycle', 'cCrop'
		]);

		$eSeries = self::buildSeriesFromSequence($eSequence, $eStructure, $season);

		// Construction des cultivations
		$cCultivation = new \Collection();

		foreach($eSequence['cCrop'] as $eCrop) {

			$eCultivation = new Cultivation([
				'structure' => $eStructure,
				'sequence' => $eSequence,
				'series' => $eSeries,
				'season' => $season,
				'crop' => $eCrop,
				'plant' => $eCrop['plant'],
				'varietiesUnit' => Cultivation::PERCENT,
				'varietiesTool' => new \work\Tool(),
				'distance' => $eCrop['distance'],
				'density' => $eCrop['density'],
				'rows' => $eCrop['rows'],
				'rowSpacing' => $eCrop['rowSpacing'],
				'plantSpacing' => $eCrop['plantSpacing'],
				'stagger' => FALSE,
				'seedling' => $eCrop['seedling'],
				'seedlingSeeds' => $eCrop['seedlingSeeds'],
				'yieldExpected' => $eCrop['yieldExpected'],
				'mainUnit' => $eCrop['mainUnit'],
				'harvestedByUnit' => [],
				'cSlice' => $eCrop['cSlice']
			]);

			$cCultivation[$eCrop['id']] = $eCultivation;

		}

		return $cCultivation;

	}

	// La série minimale qui porte les productions virtuelles d'un itinéraire, sans surface
	private static function buildSeriesFromSequence(\sequence\Sequence $eSequence, \structure\Structure $eStructure, int $season): Series {

		return new Series([
			'structure' => $eStructure,
			'season' => $season,
			'cycle' => $eSequence['cycle'],
			'perennialLifetime' => $eSequence['perennialLifetime'],
			'mode' => $eSequence['mode'],
			'use' => $eSequence['use'],
			'length' => NULL,
			'lengthTarget' => NULL,
			'area' => NULL,
			'areaTarget' => NULL,
			'bedWidth' => $eSequence['bedWidth'] ?? $eStructure->conf(\map\Configuration::class)['defaultBedWidth'],
			'alleyWidth' => $eSequence['alleyWidth'] ?? $eStructure->conf(\map\Configuration::class)['defaultAlleyWidth'],
		]);

	}

	/**
	 * Une production ajoutée dans Modifier l'itinéraire : une production neuve de l'espèce (getNew()), sur la série
	 * virtuelle de l'itinéraire, dans l'utilisation du sol que le formulaire montre. Chaque étape de sa frise se
	 * déplace, et elle n'a pas encore de production d'itinéraire. N'écrit rien.
	 */
	public static function getNewForSequence(\sequence\Sequence $eSequence, \structure\Structure $eStructure, int $season, \plant\Plant $ePlant, string $use): Cultivation {

		$eSeries = self::buildSeriesFromSequence($eSequence, $eStructure, $season);
		$eSeries['use'] = $use;

		$eCultivation = self::getNew($eSeries, $ePlant);
		$eCultivation['crop'] = new \sequence\Crop();
		$eCultivation['durations'] = NULL;
		$eCultivation['implantation'] = array_fill_keys([ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION, ACTION_RECOLTE], ['writable' => TRUE, 'done' => FALSE]);

		self::fillFrise($eCultivation);

		return $eCultivation;

	}

	/**
	 * Les productions d'un itinéraire comme les cultures d'une série qu'on duplique (CultivationLib::getForDuplicate()),
	 * pour les frises de Dupliquer l'itinéraire à la saison `$season` : `cTask` porte les étapes d'implantation à une
	 * semaine, `cTaskDuplicate` les autres interventions de la production ou de l'itinéraire, hors récolte, une période
	 * à sa première semaine, toutes à faire. `$cFlow` porte les interventions de l'itinéraire. N'écrit rien.
	 */
	public static function getForSequenceDuplicate(\sequence\Sequence $eSequence, \structure\Structure $eStructure, int $season, \Collection $cFlow): \Collection {

		$cCultivation = self::buildFromSequence($eSequence, $eStructure, $season);
		self::buildHarvestsFromSequence($cCultivation, $cFlow, $season);

		// La frise d'une pérenne montre sa première saison, comme la fiche de l'itinéraire
		if($cCultivation->notEmpty()) {
			$cCultivation->first()['series']['perennialSeason'] = 1;
		}

		$implantation = [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION];

		$task = fn(\sequence\Flow $eFlow, int $week, ?int $year) => new Task([
			'action' => $eFlow['action'],
			'plannedWeek' => \sequence\Flow::toSeasonWeek($season, $week, $year),
			'doneWeek' => NULL,
			'status' => Task::TODO,
		]);

		foreach($cCultivation as $eCultivation) {

			$eCultivation['harvestWeeks'] = NULL;
			$eCultivation['cTask'] = new \Collection();
			$eCultivation['cTaskDuplicate'] = new \Collection();

			foreach(self::getImplantationFlows($cFlow, $eCultivation['crop']) as $eFlow) {
				$eCultivation['cTask'][] = $task($eFlow, $eFlow['weekOnly'], $eFlow['yearOnly']);
			}

			foreach($cFlow as $eFlow) {

				if(
					in_array($eFlow['action']['fqn'], [...$implantation, ACTION_RECOLTE], TRUE) or
					($eFlow['crop']->notEmpty() and $eFlow['crop']->is($eCultivation['crop']) === FALSE)
				) {
					continue;
				}

				if($eFlow['weekOnly'] !== NULL) {
					$eCultivation['cTaskDuplicate'][] = $task($eFlow, $eFlow['weekOnly'], $eFlow['yearOnly']);
				} else if($eFlow['weekStart'] !== NULL) {
					$eCultivation['cTaskDuplicate'][] = $task($eFlow, $eFlow['weekStart'], $eFlow['yearStart']);
				}

			}

		}

		return $cCultivation;

	}

	public static function buildHarvestsFromSequence(\Collection $cCultivation, \Collection $cFlow, int $referenceYear): \Collection {

		$harvests = \sequence\CropLib::getHarvestsFromFlow($cFlow, $referenceYear);

		foreach($cCultivation as $eCultivation) {

			$harvestWeeksExpected = $harvests[$eCultivation['plant']['id']] ?? [];

			if($harvestWeeksExpected) {
				$eCultivation['harvestPeriodExpected'] = Cultivation::WEEK;
				$eCultivation['harvestMonthsExpected'] = \util\DateLib::convertWeeksToMonths($harvestWeeksExpected);
				$eCultivation['harvestWeeksExpected'] = $harvestWeeksExpected;
			} else {
				$eCultivation['harvestPeriodExpected'] = Cultivation::MONTH;
				$eCultivation['harvestMonthsExpected'] = NULL;
				$eCultivation['harvestWeeksExpected'] = NULL;
			}

		}

		return $cCultivation;

	}

	/**
	 * Les semaines sur lesquelles s'ouvre la frise d'une production créée depuis un itinéraire : la pépinière et
	 * l'implantation de son itinéraire de culture, ses récoltes, à la saison de la série. N'écrit rien.
	 */
	public static function prepareFromSequence(\Collection $cCultivation, \Collection $cFlow, int $season): void {

		self::buildHarvestsFromSequence($cCultivation, $cFlow, $season);

		foreach($cCultivation as $eCultivation) {

			$actions = [];
			$actionsTools = [];

			// Les interventions sont triées par semaine : la première de chaque action est celle que la tuile montre, avec son
			// matériel, que SeriesLib::prepareFlows() remplace par celui que la tuile poste
			foreach(self::getImplantationFlows($cFlow, $eCultivation['crop']) as $eFlow) {
				$actions[$eFlow['action']['fqn']] ??= \sequence\Flow::toSeasonWeek($season, $eFlow['weekOnly'], $eFlow['yearOnly']);
				$actionsTools[$eFlow['action']['fqn']] ??= $eFlow['tools'];
			}

			$eCultivation['actions'] = $actions;
			$eCultivation['actionsTools'] = $actionsTools;

		}

	}

	/**
	 * Les interventions d'implantation d'un itinéraire de culture, à une semaine : celles qu'une tuile de la frise
	 * remplace. Une intervention répétée n'en est pas une.
	 */
	public static function getImplantationFlows(\Collection $cFlow, \sequence\Crop $eCrop): \Collection {

		return $cFlow->find(fn(\sequence\Flow $eFlow) => (
			$eFlow['crop']->notEmpty() and
			$eFlow['crop']->is($eCrop) and
			$eFlow['weekOnly'] !== NULL and
			in_array($eFlow['action']['fqn'], [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], TRUE)
		));

	}

	/**
	 * `$recalculate` à FALSE laisse le recalcul de la série à l'appelant qui écrit plusieurs de ses
	 * cultures d'un coup : il porte sur toute la série et n'a besoin de se faire qu'une fois.
	 */
	public static function update(Cultivation $e, array $properties, bool $recalculate = TRUE): void {

		Cultivation::model()->beginTransaction();

		$key = array_search('varieties', $properties);

		if($key !== FALSE) {

			\sequence\SliceLib::createVariety($e['cSlice']);

			SliceLib::deleteByCultivation($e);
			SliceLib::createCollection($e['cSlice']);

			unset($properties[$key]);

		}

		$harvestedNormalizedUpdate = array_intersect(['mainUnit', 'bunchWeight', 'unitWeight'], $properties);

		if($harvestedNormalizedUpdate) {
			$e->calculateHarvestedNormalized();
			$properties[] = 'harvestedNormalized';
		}

		$distanceUpdate = array_intersect(['distance', 'density', 'rows', 'rowSpacing', 'plantSpacing'], $properties);

		if(count($distanceUpdate) === 5) {
			\sequence\CropLib::calculateDistance($e, $e['series']);
		} else if(count($distanceUpdate) > 0) {
			throw new \Exception('Properties must be updated together');
		}

		// `actionsTools` n'est posté qu'avec `actions`, par la frise : writeTasks() le lit
		$writeTasks = array_delete($properties, 'actions');
		array_delete($properties, 'actionsTools');

		if($writeTasks) {
			self::writeTasks($e);
		}

		parent::update($e, $properties);

		if($recalculate and in_array('harvestWeeksExpected', $properties)) {
			SeriesLib::recalculate($e['structure'], $e['series']);
		}

		// Mise à jour de l'espèce -> mettre à jour également les tâches
		if(in_array('plant', $properties)) {

			Task::model()
				->whereCultivation($e)
				->update([
					'plant' => $e['plant'],
					'updatedAt' => new \Sql('NOW()')
				]);

			Timesheet::model()
				->whereSeries($e['series'])
				->whereCultivation($e)
				->update([
					'plant' => $e['plant']
				]);

		}

		Cultivation::model()->commit();

	}

	public static function updateDensityBySeries(Series $eSeries): void {

		$eSeries->expects(['bedWidth', 'alleyWidth']);

		Cultivation::model()
			->whereSeries($eSeries)
			->whereDistance(Cultivation::SPACING)
			->update([
				'density' => match($eSeries['use']) {
					Series::BLOCK => new \Sql('IF(rowSpacing IS NOT NULL AND plantSpacing IS NOT NULL, 100 / rowSpacing * 100 / plantSpacing, NULL)'),
					Series::BED => new \Sql('IF('.Cultivation::model()->field('rows').' IS NOT NULL AND plantSpacing IS NOT NULL, '.Cultivation::model()->field('rows').' / ('.($eSeries['bedWidth'] + ($eSeries['alleyWidth'] ?? 0)).' / 100) * 100 / plantSpacing, NULL)')
				}
			]);

	}

	public static function delete(Cultivation $e): void {

		$e->expects(['series']);

		Cultivation::model()->beginTransaction();

		if(self::canDelete($e) === FALSE) {
			Cultivation::fail('canNotDelete');
			return;
		}

		$cTask = Task::model()
			->select(Task::getSelection())
			->whereCultivation($e)
			->getCollection();

		TaskLib::deleteCollection($cTask);

		Slice::model()
			->whereCultivation($e)
			->delete();

		// Supprime les rapports, que tient le package analyze, retiré de l'export public
		if(\structure\StructureSetting::hasAnalyzePackage()) {
			self::notify('deleteCultivation', $e);
		}

		Cultivation::model()->delete($e);

		Series::model()->update($e['series'], [
			'plants' => new \Sql('plants - 1')
		]);

		// Mets à jour le compteur de productions
		$cCultivation = self::getBySeries($e['series']);

		$e['series']['plants'] = $cCultivation->count();

		Series::model()
			->select('plants')
			->update($e['series']);

		// on passe les actions générales sur la culture restante
		if($e['series']['plants'] === 1) {

			$eCultivationRemaining = $cCultivation->first();

			Task::model()
				->whereSeries($e['series'])
				->whereCultivation(NULL)
				->update([
					'cultivation' => $eCultivationRemaining,
					'plant' => $eCultivationRemaining['plant'],
					'updatedAt' => new \Sql('NOW()')
				]);

			Timesheet::model()
				->whereSeries($e['series'])
				->whereCultivation(NULL)
				->update([
					'cultivation' => $eCultivationRemaining,
					'plant' => $eCultivationRemaining['plant']
				]);

		}

		Cultivation::model()->commit();

	}

}
?>
