<?php
namespace series;

class SeriesLib extends SeriesCrud {

	use \Notifiable;

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['sequence', 'name', 'cycle', 'use', 'mode', 'season', 'lengthTarget', 'areaTarget', 'bedWidth', 'alleyWidth'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return function(Series $e) use($origin) {

			$e->expects(['cycle', 'perennialStatus']);
			$properties = ['name', 'use', 'mode', 'lengthTarget', 'areaTarget', 'bedWidth', 'alleyWidth'];

			// L'écran qui modifie la série ne porte plus l'itinéraire technique (décidé le 2026-12-05) : seule l'API le change encore
			if($origin === 'api') {
				$properties[] = 'sequence';
			}

			if($e->acceptSeason()) {
				$properties[] = 'season';
			}

			if($e['cycle'] === Series::PERENNIAL and $e['perennialStatus'] !== Series::CONTINUED) {
				$properties[] = 'perennialLifetime';
			}

			return $properties;

		};

	}

	public static function getByStructure(\structure\Structure $eStructure, ?int $season = NULL, bool $selectCultivation = FALSE, bool $selectPlaces = FALSE, \Search $search = new \Search()): \Collection {

		if($season !== NULL) {
			Series::model()->whereSeason($season);
		}

		$selection = Series::getSelection();

		if($selectCultivation) {
			$selection['cCultivation'] = CultivationLib::delegateBySeries(Cultivation::getSelection() + [
				'firstTaskWeek' => CultivationLib::delegateFirstTaskWeek($eStructure)
			]);
		}

		if($selectPlaces) {
			$selection['cccPlace'] = PlaceLib::delegateBySeries();
		}

		if($search->get('plant')) {

			if($season !== NULL) {
				Cultivation::model()->whereSeason($season);
			}

			$cSeriesFilter = Cultivation::model()
				->select('series')
				->whereStructure($eStructure)
				->wherePlant($search->get('plant'))
				->getColumn('series');

			Series::model()->whereId('IN', $cSeriesFilter);

		}

		if($search->get('status')) {
			Series::model()->whereStatus($search->get('status'));
		}

		return Series::model()
			->select($selection)
			->whereStructure($eStructure)
			->sort([
				'name' => SORT_ASC
			])
			->getCollection();

	}

	public static function countByStructure(\structure\Structure $eStructure, ?int $season = NULL): int {

		return Series::model()
			->whereStructure($eStructure)
			->whereSeason($season, if: $season !== NULL)
			->count();

	}

	/**
	 * Les séries qui portent une culture de l'une de ces espèces.
	 */
	public static function applyByPlant(SeriesModel $mSeries, \structure\Structure $eStructure, \Collection $cPlant): SeriesModel {

		$mCultivation = new CultivationModel()
			->select('series')
			->whereStructure($eStructure)
			->wherePlant('IN', $cPlant);

		return $mSeries
			->whereStructure($eStructure)
			->whereId('IN', $mCultivation->getSql());

	}

	public static function fillTimeline(Series $e): void {

		$e->expects(['structure']);

		$cAction = \work\ActionLib::getByStructure($e['structure'], fqn: [ACTION_SEMIS_DIRECT, ACTION_PLANTATION]);

		\series\Series::model()
			->select([
				'cCultivation' => \series\Cultivation::model()
					->select([
						'id',
						'season',
						'harvested',
						'plant' => ['family' => ['color'], 'fqn', 'vignette', 'name', 'color'],
						'harvestMonths', 'harvestMonthsExpected',
						'harvestWeeks', 'harvestWeeksExpected',
						'startWeek', 'startAction',
						'firstTaskWeek' => \series\CultivationLib::delegateFirstTaskWeek($e['structure']),
						'cTask' => \series\Task::model()
							->select([
								'cultivation',
								'action',
								'plannedWeek', 'doneWeek',
								'status'
							])
							->whereAction('IN', $cAction)
							->whereSeries($e)
							->delegateCollection('cultivation')
					])
					->sort(['startWeek' => SORT_ASC])
					->delegateCollection('series')
			])
			->get($e);

	}

	/**
	 * Ce que la page d'une série lit de ses interventions, de ses cultures et de ses notes, et que relit la réponse
	 * d'un geste fait sur cette page (`/series/task`), qui redessine les blocs qui en dépendent.
	 */
	public static function fillSheet(Series $e, \structure\Structure $eStructure): void {

		$e['cSeriesPerennial'] = self::getByPerennialFirst($e['perennialFirst']);

		$e['cCultivation'] = CultivationLib::getBySeries($e);
		$e['cTask'] = TaskLib::getBySeries($e);
		$e['cPlace'] = PlaceLib::getByElement($e);

		$formats = PlaceLib::getBedFormats($e, $e['cPlace']);

		foreach($e['cCultivation'] as $eCultivation) {

			$eCultivation['densityPlans'] = CultivationLib::getDensityPlans($e, $eCultivation, $formats);

			// La frise de chaque culture est celle du plan de culture (`CultivationLib::selectForArea()`) : ses semis et sa
			// plantation, et ceux de la série entière, la récolte venant de la culture
			$eCultivation['cTaskFrise'] = $e['cTask']->find(fn($eTask) => (
				($eTask['cultivation']->empty() or $eTask['cultivation']->is($eCultivation)) and
				in_array($eTask['action']['fqn'], [ACTION_SEMIS_DIRECT, ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION])
			));

			// Les mêmes interventions disent si une pérenne au-delà de sa première année a été replantée (Cultivation::isInstalled())
			$eCultivation['implanted'] = $eCultivation['cTaskFrise']->notEmpty();

		}

		$e['ccTask'] = TaskLib::getWorkingTimeBySeries($e);
		$e['ccTaskHarvested'] = TaskLib::getHarvestedBySeries($e);

		$e['cActionMain'] = \work\ActionLib::getMainByStructure($eStructure);

		// Une note arrive sur la série par son espèce, par l'action d'une de ses interventions ou par une
		// de ses planches.
		$e['cNoteLinked'] = \note\NoteLib::getByTargets($eStructure, [
			\plant\NoteTargetLib::getType() => array_values(array_unique($e['cCultivation']->getColumnCollection('plant')->getIds())),
			\work\NoteTargetLib::getType() => array_values(array_unique($e['cTask']->getColumnCollection('action')->getIds())),
			\map\NoteTargetLib::getType() => array_values(array_unique($e['cPlace']->getColumnCollection('bed')->getIds()))
		]);

		// Les variétés d'une culture mènent à leur fiche dans la bibliothèque, qui s'ouvre à qui gère une structure de
		// légumes et ne décrit que les espèces de `\plant\CommunityLib::getPlantReference()`.
		$cPlantLibrary = $eStructure->assertIntelligenceVegetable() ? \plant\CommunityLib::getPlantReference() : new \Collection();

		foreach($e['cCultivation'] as $eCultivation) {
			$eCultivation['libraryOpened'] = (
				$eCultivation['plant']['reference']->notEmpty() and
				$cPlantLibrary->find(fn(\reference\Plant $ePlant) => $ePlant->is($eCultivation['plant']['reference']))->notEmpty()
			);
		}

	}

	public static function getBySequence(\sequence\Sequence $eSequence): \Collection {

		return Series::model()
			->select(Series::getSelection())
			->select([
				'ccCultivation' => Cultivation::model()
					->select(Cultivation::getSelection())
					->whereCrop('!=', NULL)
					->sort(['crop' => SORT_ASC])
					->delegateCollection('series', index: ['plant', NULL]),
			])
			->whereStructure($eSequence['structure']) // Pour l'index
			->whereSequence($eSequence)
			->sort([
				'season' => SORT_DESC,
				'name' => SORT_ASC
			])
			->getCollection(NULL, NULL, ['season', NULL]);

	}

	public static function getByPerennialFirst(Series $eSeries): \Collection {

		if($eSeries->empty()) {
			return new \Collection();
		}

		return Series::model()
			->select([
				'id', 'structure',
				'perennialSeason', 'perennialStatus'
			])
			->wherePerennialFirst($eSeries)
			->sort([
				'perennialSeason' => SORT_ASC
			])
			->getCollection(NULL, NULL, 'perennialSeason');

	}

	/**
	 * Les pérennes de la saison précédente encore en culture, que la saison peut continuer ou arrêter : le plan en compte
	 * le nombre, la fenêtre de la reprise les montre sur leurs lignes du plan de culture (`fillImportPerennialCopy()`).
	 */
	public static function getImportPerennial(\structure\Structure $eStructure, int $season): \Collection {

		return Series::model()
			->select('id')
			->whereStructure($eStructure)
			->whereSeason($season - 1)
			->whereCycle(Series::PERENNIAL)
			->wherePerennialStatus(Series::GROWING)
			->getCollection();

	}

	/**
	 * Les séries annuelles de la saison précédente qu'une saison peut reprendre : toutes, quelles que soient leurs
	 * interventions (décidé le 2026-12-12), sauf celles qu'une série de la saison cite déjà en `duplicateOf`. Une série
	 * déplacée a quitté la saison précédente. La période où le plan les propose est celle de
	 * `\map\Configuration::acceptImportAnnual()`.
	 */
	public static function getImportAnnualIds(\structure\Structure $eStructure, int $season): array {

		$cSeries = Series::model()
			->select('id')
			->whereStructure($eStructure)
			->whereSeason($season - 1)
			->whereCycle(Series::ANNUAL)
			->getCollection();

		if($cSeries->empty()) {
			return [];
		}

		$duplicated = Series::model()
			->select('duplicateOf')
			->whereStructure($eStructure)
			->whereSeason($season)
			->whereDuplicateOf('IN', $cSeries)
			->getCollection()
			->getColumnCollection('duplicateOf')
			->getIds();

		return array_values(array_diff($cSeries->getIds(), $duplicated));

	}

	/**
	 * Les lignes du plan de culture des séries à reprendre (`CultivationLib::getForArea()`), changées en mémoire en ce
	 * que Dupliquer écrirait sur `$season` sans décalage (`duplicateOne()`, `duplicateTasks()`) : la fenêtre de la
	 * reprise montre la destination, pas l'origine (décidé le 2026-12-12). Les semis et la plantation avancent d'autant de
	 * saisons, à faire ; la récolte attendue avance par la même règle (`shiftHarvestExpected()`) ; la récolte faite ne
	 * se copie pas, ni la clôture. Rien ne s'écrit en base. Une intervention partagée par les cultures d'une série se copie une fois
	 * pour chacune, pour ne pas avancer deux fois.
	 */
	public static function fillImportAnnualCopy(\Collection $ccCultivation, int $season): void {

		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivation) {

				$seasonInterval = $season - $eCultivation['season'];

				$eCultivation['season'] = $season;
				// La copie est une série neuve, ouverte : elle ne garde ni la clôture ni l'issue de l'originale
				$eCultivation['series']['season'] = $season;
				$eCultivation['series']['status'] = Series::OPEN;
				$eCultivation['series']['outcome'] = NULL;
				$eCultivation['harvestWeeks'] = NULL;
				$eCultivation['harvestedByWeek'] = [];

				self::shiftHarvestExpected($eCultivation, $seasonInterval, 0);

				$cTask = new \Collection();

				foreach($eCultivation['cTask'] as $eTask) {

					$eTaskCopy = clone $eTask;
					$eTaskCopy['plannedWeek'] = ($eTask['plannedWeek'] === NULL) ? NULL : self::shiftWeeks([$eTask['plannedWeek']], $seasonInterval, 0)[0];
					$eTaskCopy['doneWeek'] = NULL;
					$eTaskCopy['status'] = Task::TODO;

					$cTask[] = $eTaskCopy;

				}

				$eCultivation['cTask'] = $cTask;

			}
		}

	}

	public static function getCreateElement(): Series {
		return new Series([
			'id' => NULL,
			'cycle' => Series::ANNUAL
		]);
	}

	/**
	 * Les noms des espèces, mis bout à bout dans l'ordre alphabétique. Au-delà de la longueur d'un nom de série, le nom
	 * garde les espèces entières qui y tiennent et finit par « + … », ou coupe la première espèce par « … » quand elle
	 * seule dépasse : une série créée sans nom, depuis l'écran ou par l'API, n'est jamais refusée pour lui.
	 */
	public static function buildDefaultName(\Collection $cCultivation): string {

		$names = array_values($cCultivation->getColumnCollection('plant')
			->sort('name')
			->getColumn('name'));

		$name = implode(' + ', $names);

		if(mb_strlen($name) <= \Filter::MAX_TEXT8_SIZE) {
			return $name;
		}

		$kept = [];

		foreach($names as $plant) {

			if(mb_strlen(implode(' + ', [...$kept, $plant, '…'])) > \Filter::MAX_TEXT8_SIZE) {
				break;
			}

			$kept[] = $plant;

		}

		return ($kept === []) ?
			mb_substr($names[0], 0, \Filter::MAX_TEXT8_SIZE - 1).'…' :
			implode(' + ', [...$kept, '…']);

	}

	/**
	 * L'entrée de `prepareCreate()` d'une série tirée de l'itinéraire `$input['sequence']`, comme l'écran la remplit
	 * (`CultivationLib::buildFromSequence()`) : une culture par espèce de l'itinéraire, avec sa conduite et ses variétés,
	 * le cycle et la durée de vie de l'itinéraire, que `build()` impose à la série (`Series::build()`, `cycle`), et,
	 * quand `$input` ne les donne pas, son nom, son utilisation du sol, son mode et ses largeurs. Sans saison en nombre
	 * ou sur un itinéraire que la structure n'a pas, rend `$input` tel quel, que `build()` refuse ; sur un itinéraire
	 * sans espèce, rend NULL.
	 */
	public static function getCreateInputFromSequence(array $input, \structure\Structure $eStructure): ?array {

		// Le corps admet aussi la saison et l'identifiant en chaîne de chiffres, que `build()` convertit
		[$season, $sequence] = array_map(
			fn($value) => (is_string($value) and ctype_digit($value)) ? (int)$value : $value,
			[$input['season'] ?? NULL, $input['sequence']]
		);

		if(is_int($season) === FALSE) {
			return $input;
		}

		$eSequence = is_int($sequence) ?
			\sequence\Sequence::model()
				->select(\sequence\Sequence::getSelection())
				->whereStructure($eStructure)
				->whereId($sequence)
				->get() :
			new \sequence\Sequence();

		if($eSequence->empty()) {
			return $input;
		}

		if($eSequence['cCrop']->empty()) {
			Series::fail('plantsCheck');
			return NULL;
		}

		$cCultivation = CultivationLib::buildFromSequence($eSequence, $eStructure, $season);
		$eSeries = $cCultivation->first()['series'];

		$input['name'] ??= $eSequence['name'];
		$input['cycle'] = $eSeries['cycle'];
		$input['perennialLifetime'] = $eSeries['perennialLifetime'];

		foreach(['use', 'mode', 'bedWidth', 'alleyWidth'] as $property) {
			$input[$property] ??= $eSeries[$property];
		}

		return self::getCreateInputFromCultivations($input, $cCultivation);

	}

	/**
	 * L'entrée de `prepareCreate()` d'une série des espèces `$plants`, identifiants d'espèces de la structure, une culture
	 * neuve par espèce comme l'écran la propose (`CultivationLib::getNew()`). Sans nom, la série prend celui de ses
	 * espèces ; en planches, les largeurs par défaut du plan de culture. Rend NULL sur une liste vide, qui n'est pas
	 * une liste d'entiers, qui répète une espèce ou qui en nomme une que la structure n'a pas.
	 */
	public static function getCreateInputFromPlants(array $input, mixed $plants, \structure\Structure $eStructure): ?array {

		if(
			is_array($plants) === FALSE or
			$plants === [] or
			array_is_list($plants) === FALSE or
			array_filter($plants, fn($plant) => is_int($plant) === FALSE) !== []
		) {
			Series::fail('plantsCheck');
			return NULL;
		}

		if(array_unique($plants) !== $plants) {
			Series::fail('plantsDuplicate');
			return NULL;
		}

		$cPlant = \plant\Plant::model()
			->select('id', 'name')
			->whereStructure($eStructure)
			->whereId('IN', $plants)
			->getCollection(NULL, NULL, 'id');

		if($cPlant->count() !== count($plants)) {
			Series::fail('plantsUnknown');
			return NULL;
		}

		$eSeries = new Series([
			'structure' => $eStructure,
			'season' => $input['season'] ?? NULL,
			'area' => NULL,
			'length' => NULL,
		]);

		$cCultivation = new \Collection();

		foreach($plants as $plant) {

			$eCultivation = CultivationLib::getNew($eSeries, $cPlant[$plant]);

			// Une culture neuve n'a encore ni rendement ni récolte attendus, que l'écran fait saisir après coup
			$eCultivation->merge([
				'crop' => new \sequence\Crop(),
				'yieldExpected' => NULL,
				'harvestMonthsExpected' => NULL,
				'harvestWeeksExpected' => NULL,
			]);

			$cCultivation[] = $eCultivation;

		}

		$input = self::completeCreateInputFromPlants($input, $cPlant, $eStructure);

		return self::getCreateInputFromCultivations($input, $cCultivation);

	}

	/**
	 * L'entrée de `prepareCreate()` d'une série posée culture par culture, sans itinéraire : sans nom, la série prend
	 * celui de ses espèces, et en planches, les largeurs par défaut du plan de culture, comme depuis une liste d'espèces.
	 * Seules les espèces de la structure se nomment : une autre valeur reste dans l'entrée, que `prepareCreate()` refuse
	 * par l'étape de l'espèce, sans dire si elle existe ailleurs.
	 */
	public static function completeCreateInput(array $input, \structure\Structure $eStructure): array {

		$plants = [];

		foreach(is_array($input['plant'] ?? NULL) ? $input['plant'] : [] as $plant) {

			if(is_int($plant) or (is_string($plant) and ctype_digit($plant))) {
				$plants[] = (int)$plant;
			}

		}

		$cPlant = ($plants === []) ?
			new \Collection() :
			\plant\Plant::model()
				->select('id', 'name')
				->whereStructure($eStructure)
				->whereId('IN', $plants)
				->getCollection(NULL, NULL, 'id');

		return self::completeCreateInputFromPlants($input, $cPlant, $eStructure);

	}

	/**
	 * Le nom des espèces `$cPlant` quand l'entrée n'en a pas, et en planches les largeurs par défaut du plan de culture
	 * quand elle n'en a pas.
	 */
	private static function completeCreateInputFromPlants(array $input, \Collection $cPlant, \structure\Structure $eStructure): array {

		if($cPlant->notEmpty()) {
			$input['name'] ??= self::buildDefaultName(new \Collection($cPlant->makeArray(fn(\plant\Plant $ePlant) => new Cultivation(['plant' => $ePlant]))));
		}

		if(($input['use'] ?? NULL) === Series::BED) {

			$eConfiguration = $eStructure->conf(\map\Configuration::class);

			$input['bedWidth'] ??= $eConfiguration['defaultBedWidth'];
			$input['alleyWidth'] ??= $eConfiguration['defaultAlleyWidth'];

		}

		return $input;

	}

	/**
	 * Les cultures `$cCultivation` dans les listes parallèles que lit `prepareCreate()`, une valeur par champ et par
	 * culture, rangée sous l'index de la culture (`plant[0]`, `distance[0]`...), comme le formulaire les poste.
	 */
	private static function getCreateInputFromCultivations(array $input, \Collection $cCultivation): array {

		$index = 0;

		foreach($cCultivation as $eCultivation) {

			$input['plant'][$index] = $eCultivation['plant']['id'];

			if($eCultivation['crop']->notEmpty()) {
				$input['crop'][$index] = $eCultivation['crop']['id'];
			}

			$input['varietiesUnit'][$index] = $eCultivation['varietiesUnit'];
			$input['varietiesTool'][$index] = $eCultivation['varietiesTool']->empty() ? NULL : $eCultivation['varietiesTool']['id'];
			$input['varieties'][$index] = \sequence\SliceLib::getInputFromList(
				$eCultivation['cSlice']->makeArray(fn(\sequence\Slice $eSlice) => [
					'variety' => $eSlice['variety']->empty() ? NULL : $eSlice['variety']['id'],
					'partPercent' => $eSlice['partPercent'],
				]),
				$eCultivation['varietiesUnit']
			);

			foreach(['distance', 'density', 'rows', 'plantSpacing', 'rowSpacing', 'seedling', 'seedlingSeeds', 'yieldExpected', 'mainUnit'] as $property) {
				$input[$property][$index] = $eCultivation[$property];
			}

			// Une série d'itinéraire tire sa récolte de l'itinéraire, et prepareCreate() ne lit pas ces trois champs
			if($eCultivation['crop']->empty()) {
				foreach(['harvestPeriodExpected', 'harvestMonthsExpected', 'harvestWeeksExpected'] as $property) {
					$input[$property][$index] = $eCultivation[$property];
				}
			}

			$index++;

		}

		return $input;

	}

	/**
	 * La structure se passe en argument quand l'appelant l'a déjà et l'a déjà cadrée : l'API n'a pas de
	 * membre connecté à qui demander canManage(), elle travaille sous un utilisateur technique membre
	 * d'aucune structure, et la validation refuserait toute création.
	 *
	 * `$harvestFromInput` lit la récolte postée même depuis un itinéraire : le formulaire du produit la porte sur la
	 * frise de chaque production, quand l'API et l'import la laissent aux récoltes de l'itinéraire.
	 * `$harvestFromForm` la lit comme le formulaire la poste, en liste de semaines (buildHarvestFromForm()) ; l'API,
	 * l'import et le bac à sable gardent la période, les mois et les semaines.
	 * `$startRequired` refuse une production sans sa semaine de semis direct ou de plantation : le formulaire en déduit
	 * la saison de la série. L'API, l'import et le bac à sable n'ont pas de frise, ils l'acceptent encore.
	 */
	public static function prepareCreate(array $input, \structure\Structure $eStructure = new \structure\Structure(), bool $harvestFromInput = FALSE, bool $harvestFromForm = FALSE, bool $startRequired = FALSE, ?string $origin = NULL): array {

		if($eStructure->empty()) {
			$eStructure = \structure\StructureLib::getById($input['structure'] ?? NULL)->validate('canManage');
		}

		$eSeries = SeriesLib::getNewElement(['id' => NULL]);
		$eSeries['structure'] = $eStructure;

		$fw = new \FailWatch();

		$eSeries->build(self::getPropertiesCreate($origin), $input, new \PropertyList('create', $origin));

		if($fw->ko()) {
			return [];
		}

		$cCultivation = new \Collection();

		$eCultivationReference = new Cultivation([
			'structure' => $eStructure,
			'series' => $eSeries,
			'season' => $eSeries['season'],
			'sequence' => $eSeries['sequence'],
			'distance' => Cultivation::SPACING,
			'seedling' => NULL,
			'harvestPeriodExpected' => Cultivation::MONTH
		]);

		$plants = array_map(intval(...), var_filter($input['plant'] ?? [], 'array'));
		$crops = var_filter($input['crop'] ?? [], 'array');

		if($plants === []) {
			Series::fail('plantsCheck');
			return [];
		}

		if(array_unique($plants) !== $plants) {
			Series::fail('plantsDuplicate');
			return [];
		}

		foreach($plants as $index => $plant) {

			$eCultivation = clone $eCultivationReference;
			$eCultivation['index'] = $index;

			if($eSeries['sequence']->notEmpty()) {

				$crop = $crops[$index] ?? '';

				// Chaque espèce d'une série tirée d'un itinéraire en suit une production, que prepareFlows() lit ; l'API la poste en entier
				if(is_scalar($crop) === FALSE or $crop === '') {
					Series::fail('cropsCheck');
					return [];
				}

				$cCultivation->offsetSet($crop, $eCultivation);

			} else {
				$cCultivation->append($eCultivation);
			}

		}

		// Construction de chaque culture
		foreach($cCultivation as $eCultivation) {

			$index = $eCultivation['index'];

			$fw = new \FailWatch();

			// Recherche du 'crop' attaché au 'cultivation'
			if($eSeries['sequence']->notEmpty()) {
				$eCultivation->buildIndex(['crop'], $input, $index);
			} else {
				$eCultivation['crop'] = new \sequence\Crop();
			}

			$eCultivation->buildIndex(['plant', 'varietiesUnit', 'varietiesTool', 'varieties'], $input, $index);

			$properties = ['distance', 'density', 'rows', 'plantSpacing', 'rowSpacing', 'stagger', 'seedling', 'seedlingSeeds', 'yieldExpected', 'mainUnit', 'actions', 'actionsTools'];

			$harvest = ($eSeries['sequence']->empty() or $harvestFromInput);

			if($harvest and $harvestFromForm === FALSE) {
				$properties = array_merge($properties, ['harvestPeriodExpected', 'harvestMonthsExpected', 'harvestWeeksExpected']);
			}

			$eCultivation->buildIndex($properties, $input, $index);

			if($harvest and $harvestFromForm) {
				self::buildHarvestFromForm($eCultivation, $input, $index);
			}

			if($startRequired and $fw->ok()) {
				self::checkStart($eCultivation, $index);
			}

		}

		$eSeries['plants'] = $cCultivation->count();

		// Le cycle est connu, on vérifie la durée de vie de la culture si c'est une pérenne
		$eSeries->build(['perennialLifetime'], $input);

		if($fw->ko()) {
			return [];
		}

		return [$eSeries, $cCultivation];

	}

	// `$harvestsFromFlows` à FALSE garde la récolte que chaque culture porte déjà (prepareCreate(), `$harvestFromInput`).
	// `$cForecast`, les prix de vente du formulaire, s'écrit avec la série : la page qui les construit a vérifié le droit
	// d'écrire le prévisionnel, que la série ne demande pas
	public static function createWithCultivations(Series $e, \Collection $cCultivation, \Collection $cFlow = new \Collection(), ?int $referenceYear = NULL, bool $harvestsFromFlows = TRUE, \Collection $cForecast = new \Collection()): void {

		$cCultivation->expects([
			'cSlice',
			'plant' => ['name']
		]);

		Series::model()->beginTransaction();

		// Créer une série
		$e->add([
			'name' => self::buildDefaultName($cCultivation),
			'cultivations' => $cCultivation->count()
		]);

		self::create($e);

		$fw = new \FailWatch();

		// La saison que la frise demande s'ouvre avec la série, et s'annule avec elle. Le droit se relit ici : seul le
		// formulaire de création laisse passer une telle saison au build (Series::properties()), un autre appelant non
		$eConfiguration = $e['structure']->conf(\map\Configuration::class);

		if(
			$e['season'] > $eConfiguration['seasonLast'] and
			$e->canAddSeason()
		) {
			\map\ConfigurationLib::updateSeasonLastTo($eConfiguration, $e['season']);
		}

		// Créer les nouvelles variétés
		foreach($cCultivation as $eCultivation) {

			\sequence\SliceLib::createVariety($eCultivation['cSlice']);

			$eCultivation['series'] = $e;

			\sequence\CropLib::calculateDistance($eCultivation, $e);

		}

		// Ajout des estimations de récolte
		if($cFlow->notEmpty() and $harvestsFromFlows) {
			CultivationLib::buildHarvestsFromSequence($cCultivation, $cFlow, $referenceYear);
		}

		// Ajout des cultures sans parent une par une pour récupérer les IDs
		self::createCultivations($cCultivation);

		// Create tasks and add into the database
		if($cFlow->notEmpty()) {

			[$cTask, $cRepeat] = \series\TaskLib::buildFromFlow($cFlow, $e, $cCultivation, $e['season'], $referenceYear);

			self::createTasks($cTask);
			self::createRepeats($cRepeat);

		}

		self::recalculate($e['structure'], $e);

		CultivationLib::updateDensityBySeries($e);

		foreach($cForecast as $eForecast) {
			\plant\ForecastLib::updateFromSeries($eForecast);
		}

		if($fw->ok()) {
			Series::model()->commit();
		} else {
			Series::model()->rollBack();
			// La saison ouverte plus haut est annulée : la configuration mémoïsée la porterait encore
			\map\ConfigurationLib::forget($e['structure']);
		}

	}

	private static function createTasks(\Collection $cTask): void {

		Task::model()->insert($cTask);

	}

	private static function createRepeats(\Collection $cRepeat): void {

		foreach($cRepeat as $eRepeat) {

			Repeat::model()->insert($eRepeat);

			RepeatLib::createForSeries($eRepeat);

		}

	}

	public static function createCultivations(\Collection $cCultivation): void {

		$cCultivation->expects(['cSlice', 'actions']);

		// Ajout des cultures sans parent une par une pour récupérer les IDs

		foreach($cCultivation as $eCultivation) {

			Cultivation::model()->insert($eCultivation); // Pour mettre l'ID

			CultivationLib::createTasks($eCultivation);

			$eCultivation['cSlice']->setColumn('id', NULL);
			$eCultivation['cSlice']->setColumn('cultivation', $eCultivation);
			$eCultivation['cSlice']->setColumn('series', $eCultivation['series']);

			// Ajout de la répartition des variétés
			SliceLib::createCollection($eCultivation['cSlice']);

		}

	}

	public static function create(Series $e): void {

		$e->expects([
			'structure',
			'name', 'cycle'
		]);

		if($e['cycle'] === Series::PERENNIAL) {

			$e->expects(['perennialLifetime']);

			$e['perennialSeason'] = 1;
			$e['perennialStatus'] = Series::GROWING;

		}

		if($e['use'] === Series::BED and $e['lengthTarget'] !== NULL) {
			$e['areaTarget'] = round($e['lengthTarget'] * ($e['bedWidth'] + $e['alleyWidth'] ?? 0) / 100);
		}

		parent::create($e);

		if($e['cycle'] === Series::PERENNIAL) {

			Series::model()->update($e, [
				'perennialFirst' => $e
			]);

		}

		if($e['structure']->conf(\structure\Feature::class)['hasCultivations'] === FALSE) {

			\structure\FeatureLib::updateFeature($e['structure'], 'hasCultivations', TRUE);

		}
	}

	/**
	 * Le nombre de copies qu'on peut demander pour chaque série : SeriesSetting::DUPLICATE_LIMIT pour une seule série, et
	 * pour plusieurs, SeriesSetting::DUPLICATE_MANY_COPIES dans la limite de SeriesSetting::DUPLICATE_MANY_TOTAL en tout,
	 * une copie de chacune restant toujours possible.
	 */
	public static function getDuplicateCopiesMax(int $series): int {

		if($series === 1) {
			return SeriesSetting::DUPLICATE_LIMIT;
		} else {
			return max(1, min(SeriesSetting::DUPLICATE_MANY_COPIES, intdiv(SeriesSetting::DUPLICATE_MANY_TOTAL, $series)));
		}

	}

	/**
	 * Les semaines de l'axe du formulaire de duplication (SeriesUi::duplicate()), chacune avec le mois de son jeudi.
	 * L'original reste à ses semaines et la copie se dessine dans la saison choisie, à son décalage : l'axe couvre donc
	 * toute copie possible, de la première saison de la ferme décalée de la borne basse (SeriesSetting::DUPLICATE_INTERVAL,
	 * ou DUPLICATE_MANY_INTERVAL pour plusieurs séries) à la dernière décalée de la borne haute. seriesDuplicate.js n'en
	 * montre que la fenêtre que les frises occupent (getDuplicateWindow()).
	 *
	 * @param \Collection $ccCultivation Les cultures de chaque série, par série (CultivationLib::getForDuplicate())
	 */
	public static function getDuplicateWeekMonths(\structure\Structure $eStructure, \Collection $cSeries, \Collection $ccCultivation): array {

		$season = $cSeries->first()['season'];
		$eConfiguration = $eStructure->conf(\map\Configuration::class);

		return self::getDuplicateWeekMonthsOn(
			$season,
			$ccCultivation,
			($cSeries->count() === 1) ? SeriesSetting::DUPLICATE_INTERVAL : SeriesSetting::DUPLICATE_MANY_INTERVAL,
			min(0, $eConfiguration['seasonFirst'] - $season),
			max(0, $eConfiguration['seasonLast'] - $season)
		);

	}

	/**
	 * L'axe d'une duplication sur la saison `$season`, qui couvre toute copie des cultures décalée de `$interval`
	 * semaines, de `$yearsBefore` à `$yearsAfter` années : une série sur les saisons de la ferme
	 * (getDuplicateWeekMonths()), un itinéraire sur sa seule saison de référence (sequence:duplicate).
	 */
	public static function getDuplicateWeekMonthsOn(int $season, \Collection $ccCultivation, array $interval, int $yearsBefore = 0, int $yearsAfter = 0): array {

		$bounds = self::getDuplicateBounds($ccCultivation);

		if($bounds === NULL) {
			return self::getWeekMonthsBetween($season.'-01', $season.'-12');
		}

		[$minWeek, $maxWeek] = $bounds;

		$moved = fn(string $week, int $years, int $weeks) => toWeek(strtotime($week.' '.($years < 0 ? '' : '+').$years.' YEAR '.($weeks < 0 ? '' : '+').$weeks.' WEEK'));

		[$monthFirst, $monthLast] = self::getDuplicateMonths($minWeek, $maxWeek);

		$monthFirst = min($monthFirst, self::getWeekMonth($moved($minWeek, $yearsBefore, $interval['min'])));
		$monthLast = max($monthLast, self::getWeekMonth($moved($maxWeek, $yearsAfter, $interval['max'])));

		return self::getWeekMonthsBetween($monthFirst, $monthLast);

	}

	/**
	 * La fenêtre de l'axe montrée à l'ouverture, en rangs de semaine de getDuplicateWeekMonths() : du mois avant la
	 * première intervention ou récolte des séries à six mois après le mois de la dernière. seriesDuplicate.js l'étend
	 * aux mois d'une copie qui en sort.
	 *
	 * @param \Collection $ccCultivation Les cultures de chaque série, par série (CultivationLib::getForDuplicate())
	 * @return array{from: int, to: int, first: ?int, last: ?int, months: array} first et last, les rangs de la première
	 *   et de la dernière semaine des séries, months le rang de la première semaine de chaque mois de l'axe
	 */
	public static function getDuplicateWindow(\Collection $ccCultivation, array $weekMonths): array {

		$weeks = array_keys($weekMonths);
		$bounds = self::getDuplicateBounds($ccCultivation);
		$months = array_flip(array_reverse(array_values($weekMonths), TRUE));
		ksort($months);

		if($bounds === NULL) {
			return ['from' => 0, 'to' => count($weeks) - 1, 'first' => NULL, 'last' => NULL, 'months' => $months];
		}

		[$minWeek, $maxWeek] = $bounds;
		[$monthFirst, $monthLast] = self::getDuplicateMonths($minWeek, $maxWeek);

		$inWindow = array_keys(array_filter($weekMonths, fn(string $month) => ($month >= $monthFirst and $month <= $monthLast)));
		$rank = array_flip($weeks);

		return [
			'from' => $rank[$inWindow[0]],
			'to' => $rank[end($inWindow)],
			'first' => $rank[$minWeek],
			'last' => $rank[$maxWeek],
			'months' => $months,
		];

	}

	/**
	 * La première et la dernière semaine d'intervention ou de récolte des séries, NULL si elles n'en ont aucune
	 */
	protected static function getDuplicateBounds(\Collection $ccCultivation): ?array {

		$minWeek = NULL;
		$maxWeek = NULL;

		foreach($ccCultivation as $cCultivation) {

			foreach($cCultivation as $eCultivation) {

				$weeks = [];

				foreach([$eCultivation['cTask'], $eCultivation['cTaskDuplicate']] as $cTask) {
					foreach($cTask as $eTask) {
						$weeks[] = $eTask['doneWeek'] ?? $eTask['plannedWeek'];
					}
				}

				$weeks = array_merge($weeks, array_filter($eCultivation->getHarvestBounds()));

				// Les semaines s'écrivent AAAA-Wnn : l'ordre des chaînes est celui du temps
				foreach(array_filter($weeks) as $week) {
					$minWeek = ($minWeek === NULL) ? $week : min($minWeek, $week);
					$maxWeek = ($maxWeek === NULL) ? $week : max($maxWeek, $week);
				}

			}

		}

		return ($minWeek === NULL) ? NULL : [$minWeek, $maxWeek];

	}

	// Les mois de la fenêtre d'ouverture : celui d'avant la première semaine, et six après celui de la dernière
	protected static function getDuplicateMonths(string $minWeek, string $maxWeek): array {

		$monthMin = self::getWeekMonth($minWeek);
		$monthMax = self::getWeekMonth($maxWeek);

		return [
			date('Y-m', strtotime($monthMin.'-01 - 1 MONTH')),
			date('Y-m', strtotime($monthMax.'-01 + '.SeriesSetting::DUPLICATE_MONTHS_AFTER.' MONTH')),
		];

	}

	// Le mois d'une semaine est celui de son jeudi (DateLib)
	protected static function getWeekMonth(string $week): string {
		return \util\DateLib::convertWeeksToMonths([$week])[0];
	}

	// Chaque semaine dont le jeudi tombe entre deux mois, bornes comprises, avec son mois
	protected static function getWeekMonthsBetween(string $monthFirst, string $monthLast): array {

		$weekMonths = [];

		for($week = toWeek($monthFirst.'-01 - 7 DAY'); $week <= toWeek($monthLast.'-28 + 7 DAY'); $week = toWeek(strtotime($week.' + 1 WEEK'))) {

			$month = self::getWeekMonth($week);

			if($month >= $monthFirst and $month <= $monthLast) {
				$weekMonths[$week] = $month;
			}

		}

		return $weekMonths;

	}

	/**
	 * Dupliquer plusieurs séries
	 *
	 * Une pérenne se copie avec le contenu de la série dupliquée, dans l'année de la culture choisie par
	 * `perennialSeason[<id>]`, celle de la série dupliquée par défaut. La copie commence une nouvelle
	 * culture et garde la durée de vie de la série dupliquée.
	 *
	 * Le temps de travail n'est jamais copié (décidé le 2026-12-01), ni les récoltes, et l'implantation l'est toujours
	 * (décidé le 2026-12-03, getDuplicateActions()).
	 *
	 * `$copyPlaces` pose l'assolement de chaque série sur ses copies, d'une série seule comme de plusieurs (décidé le
	 * 2026-12-16) : une série sans assolement n'en copie aucun.
	 */
	public static function duplicateCollection(\Collection $cSeries, int $season, \Collection $cAction, int $copies, array $input, bool $copyPlaces): \Collection {

		$cAction = self::getDuplicateActions($cSeries->first()['structure'], $cAction);

		$properties = ['name', 'structure', 'season', 'mode', 'use', 'plants', 'area', 'areaTarget', 'length', 'lengthTarget', 'bedWidth', 'alleyWidth', 'sequence', 'cycle'];

		$cSeriesNew = new \Collection();

		$fw = new \FailWatch();

		foreach($cSeries as $eSeries) {

			$eSeries->expects($properties);

			// L'année de la culture où la copie commence, construite une fois par série pour un seul message
			// quel que soit le nombre de copies ; un refus la laisse vide et $fw rend la duplication caduque.
			if($eSeries['cycle'] === Series::PERENNIAL) {

				$eSeries->expects(['perennialSeason', 'perennialLifetime']);

				$eSeriesPerennial = new Series([
					'perennialLifetime' => $eSeries['perennialLifetime'],
					'perennialSeason' => NULL,
				]);

				$eSeriesPerennial->build(['perennialSeason'], [
					'perennialSeason' => $input['perennialSeason'][$eSeries['id']] ?? $eSeries['perennialSeason'],
				], new \PropertyList()->setWrapper(fn(string $property) => 'perennialSeason['.$eSeries['id'].']'));

			}

			for($index = 0; $index < $copies; $index++) {

				// Créer une nouvelle série
				$eSeriesNew = new Series($eSeries->extracts($properties));
				$eSeriesNew['duplicateOf'] = $eSeries;
				$eSeriesNew['season'] = $season;
				$eSeriesNew['base'] = $eSeries;

				if($eSeries['cycle'] === Series::PERENNIAL) {
					$eSeriesNew['perennialSeason'] = $eSeriesPerennial['perennialSeason'];
					$eSeriesNew['perennialLifetime'] = $eSeries['perennialLifetime'];
					$eSeriesNew['perennialStatus'] = self::getPerennialStatus($eSeriesNew);
				}

				// Le nombre de copies est celui des décalages postés pour chaque série, numérotés sans trou (series:doDuplicate)
				$newValues = [
					'name' => $input['name'][$eSeries['id']][$index] ?? NULL,
					'taskInterval' => cast($input['taskInterval'][$eSeries['id']][$index], 'int'),
				];

				$eSeriesNew['duplicateMany'] = ($cSeries->count() > 1);

				$eSeriesNew->build(['name', 'taskInterval'], $newValues, new \PropertyList()->setWrapper(fn(string $property) => 'series-'.$eSeries['id'].'-'.$index.(($property === 'name') ? '-name' : '')));

				$cSeriesNew[] = $eSeriesNew;

			}

		};

		if($fw->ko()) {
			return new \Collection();
		}

		// Un refus sur une seule copie, un emplacement fermé pour la saison (`Series::duplicatePlaceConsistency`), annule
		// toute la duplication : l'écran le montre comme un échec, rien ne doit en rester
		Series::model()->beginTransaction();

		foreach($cSeriesNew as $eSeriesNew) {

			\series\SeriesLib::duplicateOne(
				$eSeriesNew['base'],
				$eSeriesNew,
				$cAction,
				$copyPlaces
			);

			$fw->validate(onKo: fn() => Series::model()->rollBack());

		}

		Series::model()->commit();

		return $cSeriesNew;

	}

	/**
	 * Les interventions qu'une duplication copie, quoi que poste le formulaire (décidé le 2026-12-03) : celles
	 * demandées, toujours les semis et la plantation, qui placent la copie sur sa frise, et jamais la récolte, dont
	 * les quantités appartiennent à la série dupliquée.
	 */
	private static function getDuplicateActions(\structure\Structure $eStructure, \Collection $cAction): \Collection {

		$cActionImplantation = \work\ActionLib::getByStructure($eStructure, fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], index: 'id');

		if($cAction->empty()) {
			return $cActionImplantation;
		}

		return \work\ActionLib::getByStructure($eStructure, id: $cAction->getIds(), index: 'id')
			->find(fn($eAction) => $eAction['fqn'] !== ACTION_RECOLTE)
			->appendCollection($cActionImplantation);

	}

	private static function shiftWeeks(array $weeks, int $seasonInterval, int $taskInterval): array {

		return array_map(
			fn(string $week) => toWeek(strtotime($week.' '.($seasonInterval < 0 ? '' : '+').$seasonInterval.' YEAR '.($taskInterval < 0 ? '' : '+').$taskInterval.' WEEK')),
			$weeks
		);

	}

	/**
	 * La récolte attendue d'une culture copiée `$seasonInterval` saisons et `$taskInterval` semaines plus loin, que
	 * Dupliquer écrit (`duplicateOne()`) et que la reprise des séries annuelles montre (`fillImportAnnualCopy()`).
	 */
	private static function shiftHarvestExpected(Cultivation $eCultivation, int $seasonInterval, int $taskInterval): void {

		switch($eCultivation['harvestPeriodExpected']) {

			case Cultivation::WEEK :

				if(
					($seasonInterval !== 0 or $taskInterval !== 0) and
					$eCultivation['harvestWeeksExpected']
				) {

					$eCultivation['harvestWeeksExpected'] = self::shiftWeeks($eCultivation['harvestWeeksExpected'], $seasonInterval, $taskInterval);
					$eCultivation['harvestMonthsExpected'] = \util\DateLib::convertWeeksToMonths($eCultivation['harvestWeeksExpected']);

				}

				break;

			case Cultivation::MONTH:

				if($eCultivation['harvestMonthsExpected']) {

					if($taskInterval !== 0) {

						// Un décalage en semaines ne tombe pas sur des mois entiers : la récolte attendue de la copie
						// se compte à la semaine, comme ses interventions, au lieu d'être arrondie au mois.
						$eCultivation['harvestPeriodExpected'] = Cultivation::WEEK;
						$eCultivation['harvestWeeksExpected'] = self::shiftWeeks(\util\DateLib::convertMonthsToWeeks($eCultivation['harvestMonthsExpected']), $seasonInterval, $taskInterval);
						$eCultivation['harvestMonthsExpected'] = \util\DateLib::convertWeeksToMonths($eCultivation['harvestWeeksExpected']);

					} else if($seasonInterval !== 0) {

						foreach($eCultivation['harvestMonthsExpected'] as $key => $value) {
							$eCultivation['harvestMonthsExpected'][$key] = date('Y-m', strtotime($value.'-15 '.($seasonInterval < 0 ? '' : '+').$seasonInterval.' YEAR'));
						}

						$eCultivation['harvestWeeksExpected'] = \util\DateLib::convertMonthsToWeeks($eCultivation['harvestMonthsExpected']);

					}

				}

				break;

		}

	}

	/**
	 * Dupliquer une série
	 */
	protected static function duplicateOne(Series $eSeriesBase, Series $eSeriesNew, \Collection $cAction, bool $copyPlaces): Series {

		$eSeriesNew->expects(['taskInterval']);

		Series::model()->beginTransaction();

		// Créer une nouvelle série
		Series::model()->insert($eSeriesNew);

		// Une pérenne dupliquée commence sa propre culture, comme une série créée (SeriesLib::create())
		if($eSeriesNew['cycle'] === Series::PERENNIAL) {

			Series::model()->update($eSeriesNew, [
				'perennialFirst' => $eSeriesNew
			]);

		}

		// Dupliquer les cultures et les variétés
		$cCultivation = self::getDuplicateCultivations($eSeriesBase);

		$taskInterval = $eSeriesNew['taskInterval'];
		$seasonInterval = ($eSeriesNew['season'] - $eSeriesBase['season']);

		foreach($cCultivation as $eCultivation) {

			// Mise à jour de la série
			$eCultivation['series'] = $eSeriesNew;
			$eCultivation['season'] = $eSeriesNew['season'];

			self::shiftHarvestExpected($eCultivation, $seasonInterval, $taskInterval);

		}

		self::createCultivations($cCultivation);

		// Dupliquer les tâches
		if($cAction->notEmpty()) {
			self::duplicateTasks($eSeriesBase, $eSeriesNew, $cCultivation, $cAction, $eSeriesNew['taskInterval']);
		}

		// Dupliquer les emplacements
		if($copyPlaces) {
			self::duplicatePlaces($eSeriesBase, $eSeriesNew);
		} else {

			$eSeriesNew['area'] = NULL;
			$eSeriesNew['areaPermanent'] = NULL;
			$eSeriesNew['length'] = NULL;
			$eSeriesNew['lengthPermanent'] = NULL;

			\series\PlaceLib::updateMetadata($eSeriesNew);

		}

		foreach($cCultivation as $eCultivation) {
			TaskLib::recalculateHarvest($eSeriesNew['structure'], $eCultivation, $eCultivation['plant']);
		}

		SeriesLib::recalculate($eSeriesNew['structure'], $eSeriesNew);

		Series::model()->commit();

		return $eSeriesNew;

	}

	private static function duplicatePerennialWithCultivations(Series $eSeries): Series {

		$eSeries->expects(['id']);

		[$eSeriesNew, $cCultivation, $cFlow] = self::buildPerennialContinued($eSeries);

		Series::model()->insert($eSeriesNew);

		self::createCultivations($cCultivation);

		// Après l'écriture des cultures : une intervention en reçoit une copie (`Collection::find()`), qui doit déjà porter
		// son identifiant
		[$cTask, $cRepeat] = \series\TaskLib::buildFromFlow($cFlow, $eSeriesNew, $cCultivation, $eSeriesNew['season']);

		self::createTasks($cTask);
		self::createRepeats($cRepeat);

		// Réaffecter les emplacements
		self::duplicatePlaces($eSeries, $eSeriesNew);

		SeriesLib::recalculate($eSeriesNew['structure'], $eSeriesNew);

		return $eSeriesNew;

	}

	/**
	 * Les lignes de la fenêtre de reprise des pérennes sur `$season` : les pérennes en culture de la saison précédente
	 * (`getImportPerennial()`) sur leurs lignes du plan de culture, dans son ordre, changées en leur suite
	 * (`fillImportPerennialCopy()`). La fenêtre les relit à l'ouverture et après chacun de ses gestes.
	 */
	public static function getImportPerennialCultivations(\structure\Structure $eStructure, int $season): \Collection {

		$series = self::getImportPerennial($eStructure, $season)->getIds();

		if($series === []) {
			return new \Collection()->setDepth(2);
		}

		$ccCultivation = CultivationLib::getForArea($eStructure, $season - 1, \structure\Member::PLANT, $series);

		self::fillImportPerennialCopy($eStructure, $ccCultivation);

		return $ccCultivation;

	}

	/**
	 * Les lignes du plan de culture des pérennes à continuer (`CultivationLib::getForArea()`), changées en mémoire en ce
	 * que « Continuer cette saison » écrirait (`buildPerennialContinued()`) : la fenêtre de la reprise montre la saison
	 * suivante, comme celle des annuelles (décidé le 2026-12-12). La récolte attendue et les interventions viennent de
	 * l'itinéraire de l'année qui vient, si bien qu'une pérenne sans itinéraire n'a sur sa frise que ce que ses cultures
	 * gardent. Les répétitions de l'itinéraire n'y figurent pas : elles ne deviennent des interventions qu'à l'écriture
	 * (`RepeatLib::createForSeries()`, décidé le 2026-12-12). Comme sur le plan, la ligne ne porte que les semis et la
	 * plantation (`CultivationLib::selectForArea()`). Rien ne s'écrit en base.
	 */
	private static function fillImportPerennialCopy(\structure\Structure $eStructure, \Collection $ccCultivation): void {

		// Une série à plusieurs cultures a une ligne par culture : sa suite se construit une fois, avant que la première
		// ligne ne change la série en sa suite
		$cSeries = new \Collection();

		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivation) {
				$cSeries[$eCultivation['series']['id']] = $eCultivation['series'];
			}
		}

		$eCategory = \work\CategoryLib::getByStructure($eStructure, fqn: CATEGORIE_CULTURE);

		$continued = [];

		foreach(self::buildPerennialContinuedBySeries($cSeries) as $series => [$eSeriesNew, $cCultivationNew, $cFlow]) {
			[$cTaskNew] = \series\TaskLib::buildFromFlow($cFlow, $eSeriesNew, $cCultivationNew, $eSeriesNew['season'], eCategory: $eCategory);
			$continued[$series] = [$eSeriesNew, $cCultivationNew, $cTaskNew];
		}

		foreach($ccCultivation as $cCultivation) {
			foreach($cCultivation as $eCultivation) {

				$eSeries = $eCultivation['series'];

				[$eSeriesNew, $cCultivationNew, $cTaskNew] = $continued[$eSeries['id']];

				$eSeries['season'] = $eSeriesNew['season'];
				$eSeries['perennialSeason'] = $eSeriesNew['perennialSeason'];
				$eSeries['perennialStatus'] = $eSeriesNew['perennialStatus'];
				$eSeries['status'] = Series::OPEN;
				$eSeries['outcome'] = NULL;

				$eCultivationNew = $cCultivationNew[$eCultivation['id']];

				$eCultivation['season'] = $eSeriesNew['season'];
				$eCultivation['harvestPeriodExpected'] = $eCultivationNew['harvestPeriodExpected'];
				$eCultivation['harvestMonthsExpected'] = $eCultivationNew['harvestMonthsExpected'];
				$eCultivation['harvestWeeksExpected'] = $eCultivationNew['harvestWeeksExpected'];
				$eCultivation['yieldExpected'] = $eCultivationNew['yieldExpected'];
				$eCultivation['harvestWeeks'] = NULL;
				$eCultivation['harvestedByWeek'] = [];

				// Les cultures neuves n'ont pas encore d'identifiant : une intervention se rattache à la sienne par l'espèce,
				// qu'une série ne cultive qu'une fois
				$eCultivation['cTask'] = $cTaskNew->find(fn(Task $eTask) => (
					in_array($eTask['action']['fqn'], [ACTION_SEMIS_DIRECT, ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION], TRUE) and
					($eTask['cultivation']->empty() or $eTask['cultivation']['plant']->is($eCultivationNew['plant']))
				));

				// L'implantation, que l'écriture recalcule ensuite sur ses interventions (`recalculate()`, puis
				// `\sequence\SequenceLib::doRecalculate()`) : la première plantation ou le premier semis direct, en semaine
				// de la saison, une semaine d'une autre année comptant cent de plus par année d'écart
				$eCultivation['startWeek'] = NULL;
				$eCultivation['startAction'] = NULL;

				foreach($eCultivation['cTask'] as $eTask) {

					$eTask['doneWeek'] = NULL;

					if(in_array($eTask['action']['fqn'], [ACTION_PLANTATION, ACTION_SEMIS_DIRECT])) {

						$week = (int)substr($eTask['plannedWeek'], 6, 2) + ((int)substr($eTask['plannedWeek'], 0, 4) - $eSeriesNew['season']) * 100;

						if($eCultivation['startWeek'] === NULL or $week < $eCultivation['startWeek']) {
							$eCultivation['startWeek'] = $week;
							$eCultivation['startAction'] = match($eTask['action']['fqn']) {
								ACTION_PLANTATION => Cultivation::PLANTING,
								ACTION_SEMIS_DIRECT => Cultivation::SOWING
							};
						}

					}

				}

			}
		}

	}

	/**
	 * La saison suivante d'une pérenne, sans rien écrire : la série, ses cultures et leur récolte attendue, et les
	 * interventions de l'itinéraire pour l'année qui vient, dont `TaskLib::buildFromFlow()` tire les interventions.
	 * `duplicatePerennialWithCultivations()` l'écrit, la reprise des pérennes la montre (`fillImportPerennialCopy()`). Les
	 * cultures gardent les clés de celles qu'elles copient.
	 */
	private static function buildPerennialContinued(Series $eSeries): array {

		return self::buildPerennialContinuedBySeries(new \Collection([$eSeries['id'] => $eSeries]))[$eSeries['id']];

	}

	/**
	 * `buildPerennialContinued()` pour plusieurs séries, indexé par série : une requête pour les cultures, et une par
	 * année de culture pour les itinéraires, qu'on filtre sur cette année. La reprise des pérennes lit ainsi toutes ses
	 * séries d'un coup, quel que soit leur nombre.
	 */
	private static function buildPerennialContinuedBySeries(\Collection $cSeries): array {

		$ccCultivation = self::getDuplicateCultivationsBySeries($cSeries);

		$continued = [];
		$cropsBySeason = [];

		foreach($cSeries as $eSeries) {

			$eSeriesNew = self::getDuplicatePerennialSeries($eSeries);
			$cCultivation = $ccCultivation[$eSeries['id']] ?? new \Collection();

			$cCrop = new \Collection();

			foreach($cCultivation as $eCultivation) {

				if($eCultivation['crop']->empty() === FALSE) {
					$cCrop[$eCultivation['crop']['id']] = $eCultivation['crop'];
					$cropsBySeason[$eSeriesNew['perennialSeason']][$eCultivation['crop']['id']] = $eCultivation['crop'];
				}

			}

			$continued[$eSeries['id']] = [$eSeriesNew, $cCultivation, $cCrop];

		}

		$cFlowBySeason = [];

		foreach($cropsBySeason as $season => $crops) {
			$cFlowBySeason[$season] = \sequence\FlowLib::getByCrops(new \Collection($crops), $season);
		}

		foreach($continued as $series => [$eSeriesNew, $cCultivation, $cCrop]) {

			// L'ordre de `getByCrops()` se garde : `find()` ne trie pas
			$cFlow = $cCrop->empty()
				? new \Collection()
				: $cFlowBySeason[$eSeriesNew['perennialSeason']]->find(fn(\sequence\Flow $eFlow) => $cCrop->offsetExists($eFlow['crop']['id']));

			self::buildDuplicateCultivations($eSeriesNew, $cCultivation, $cFlow);

			$continued[$series] = [$eSeriesNew, $cCultivation, $cFlow];

		}

		return $continued;

	}

	// Une pérenne arrive à son terme l'année où elle atteint sa durée de vie.
	private static function getPerennialStatus(Series $e): string {

		$e->expects(['perennialLifetime', 'perennialSeason']);

		if($e['perennialLifetime'] === NULL or $e['perennialLifetime'] > $e['perennialSeason']) {
			return Series::GROWING;
		} else {
			return Series::FINISHED;
		}

	}

	private static function getDuplicatePerennialSeries(Series $e): Series {

		$properties = ['name', 'structure', 'season', 'use', 'plants', 'area', 'length', 'bedWidth', 'alleyWidth', 'sequence', 'cycle', 'perennialLifetime', 'perennialFirst', 'perennialSeason'];

		$e->expects($properties);

		$eSeries = new Series($e->extracts($properties));
		$eSeries['season']++;
		$eSeries['perennialSeason']++;
		$eSeries['perennialStatus'] = ($eSeries['perennialSeason'] ===  $eSeries['perennialLifetime'] ? Series::FINISHED : Series::GROWING);

		return $eSeries;

	}

	private static function getDuplicateCultivations(Series $eSeries): \Collection {

		return self::getDuplicateCultivationsBySeries(new \Collection([$eSeries['id'] => $eSeries]))[$eSeries['id']] ?? new \Collection();

	}

	/**
	 * Les cultures à dupliquer de chaque série, par série, en une requête, sans identifiant ni actions : les mêmes que
	 * `getDuplicateCultivations()` pour une série, indexées dans leur série par l'identifiant de la culture copiée. Une
	 * série sans culture n'y a pas d'entrée.
	 */
	private static function getDuplicateCultivationsBySeries(\Collection $cSeries): \Collection {

		$ccCultivation = Cultivation::model()
			->select([
				'id',
				'structure', 'series', 'season', 'sequence',
				'crop' => ['yieldExpected'],
				'cSlice' => SliceLib::delegateByCultivation(),
				'plant',
				'startWeek', 'startAction',
				'distance', 'rows', 'rowSpacing', 'plantSpacing', 'stagger', 'density', 'varietiesUnit', 'varietiesTool',
				'area', 'areaPermanent', 'length', 'lengthPermanent', 'seedling', 'seedlingSeeds',
				'mainUnit', 'yieldExpected', 'unitWeight', 'bunchWeight',
				'harvestPeriodExpected', 'harvestMonthsExpected', 'harvestWeeksExpected'
			])
			->whereSeries('IN', $cSeries)
			->getCollection(NULL, NULL, ['series', 'id']);

		foreach($ccCultivation as $cCultivation) {
			$cCultivation->setColumn('id', NULL);
			$cCultivation->setColumn('actions', []);
		}

		return $ccCultivation;

	}

	private static function buildDuplicateCultivations(Series $eSeriesNew, \Collection $cCultivation, \Collection $cFlow) {

		$harvests = \sequence\CropLib::getHarvestsFromFlow($cFlow, $eSeriesNew['season']);

		foreach($cCultivation as $eCultivation) {

			$eCultivation['series'] = $eSeriesNew;
			$eCultivation['season'] = $eSeriesNew['season'];

			if($eCultivation['crop']->empty() === FALSE) {

				$harvestWeeksExpected = $harvests[$eCultivation['plant']['id']] ?? [];

				if($harvestWeeksExpected) {
					$eCultivation['yieldExpected'] = $eCultivation['crop']['yieldExpected'];
					$eCultivation['harvestPeriodExpected'] = Cultivation::WEEK;
					$eCultivation['harvestMonthsExpected'] = \util\DateLib::convertWeeksToMonths($harvestWeeksExpected);
					$eCultivation['harvestWeeksExpected'] = $harvestWeeksExpected;
				} else {
					$eCultivation['yieldExpected'] = NULL;
					$eCultivation['harvestPeriodExpected'] = Cultivation::MONTH;
					$eCultivation['harvestMonthsExpected'] = NULL;
					$eCultivation['harvestWeeksExpected'] = NULL;
				}

			}

		}

	}

	private static function duplicateTasks(Series $eSeries, Series $eSeriesNew, \Collection $cCultivation, \Collection $cAction, int $taskInterval): void {

		$cTask = Task::model()
			->select(Task::model()->getProperties())
			->whereSeries($eSeries)
			->whereAction('IN', $cAction)
			->getCollection(NULL, NULL, 'id');

		if($cTask->empty()) {
			return;
		}

		$seasonInterval = ($eSeriesNew['season'] - $eSeries['season']);

		// Une intervention qui change de semaine ne garde que les personnes dans l'équipe la semaine où elle arrive,
		// la règle de l'affectation (`\planning\TaskBatchLib::getUser()`) : une copie vers la saison suivante
		// reprendrait sinon les saisonniers partis depuis.
		$ccPresence = ($seasonInterval !== 0 or $taskInterval !== 0)
			? \hr\PresenceLib::getBetween($eSeriesNew['structure'], '1970-01-01', NULL)
			: new \Collection();

		// Copie des tâches
		foreach($cTask as $eTask) {

			$eTask['id'] = NULL;
			$eTask['series'] = $eSeriesNew;
			$eTask['season'] = $eSeriesNew['season'];

			if($eTask['cultivation']->notEmpty()) {
				$eTask['cultivation'] = $cCultivation[$eTask['cultivation']['id']];
			}

			$eTask['time'] = NULL;
			$eTask['timesheetStart'] = NULL;
			$eTask['timesheetStop'] = NULL;

			if(
				$seasonInterval !== 0 or
				$taskInterval !== 0
			) {

				if($eTask['plannedWeek'] !== NULL) {

					$week = toWeek(strtotime($eTask['plannedWeek'].' '.($seasonInterval < 0 ? '' : '+').$seasonInterval.' YEAR '.($taskInterval < 0 ? '' : '+').$taskInterval.' WEEK'));
					$eTask['plannedWeek'] = $week;

					$eTask['plannedUsers'] = array_values(array_filter(
						$eTask['plannedUsers'],
						fn(int $user) => ($ccPresence->offsetExists($user) and \hr\Presence::isWeekPresent($ccPresence[$user], $week)->notEmpty())
					));

				}

				if($eTask['plannedDate'] !== NULL) {

					$week = date('Y-m-d', strtotime($eTask['plannedDate'].' '.($seasonInterval < 0 ? '' : '+').$seasonInterval.' YEAR '.($taskInterval < 0 ? '' : '+').$taskInterval.' WEEK'));
					$eTask['plannedDate'] = $week;

				}

				$eTask['doneWeek'] = NULL;
				$eTask['doneDate'] = NULL;
				$eTask['status'] = Task::TODO;

			}

			// La copie garde la date de création de l'intervention source : sans date de modification, elle
			// échapperait à qui relit les interventions modifiées depuis (TaskLib::whereUpdatedFrom()).
			$eTask['updatedAt'] = new \Sql('NOW()');

			Task::model()->insert($eTask);

		}

	}

	private static function duplicatePlaces(Series $eSeries, Series $eSeriesNew): void {

		$cPlace =  Place::model()
			->select(['structure', 'season', 'zone', 'plot', 'bed', 'length', 'width', 'area'])
			->whereSeries($eSeries)
			->getCollection();

		if($cPlace->empty()) {
			return;
		}

		foreach($cPlace as $ePlace) {
			$ePlace['series'] = $eSeriesNew;
			$ePlace['season'] = $eSeriesNew['season'];
		}

		if(
			\map\Bed::model()
				->whereId('IN', $cPlace->getColumn('bed'))
				->where('seasonFirst > '.$eSeriesNew['season'].' OR seasonLast < '.$eSeriesNew['season'])
				->count() > 0 or
			\map\Plot::model()
				->whereId('IN', $cPlace->getColumn('plot'))
				->where('seasonFirst > '.$eSeriesNew['season'].' OR seasonLast < '.$eSeriesNew['season'])
				->count() > 0 or
			\map\Zone::model()
				->whereId('IN', $cPlace->getColumn('zone'))
				->where('seasonFirst > '.$eSeriesNew['season'].' OR seasonLast < '.$eSeriesNew['season'])
				->count() > 0
		) {
			Series::fail('duplicatePlaceConsistency');
			return;
		}

		Place::model()->insert($cPlace);

	}

	/**
	 * Rend la série de la saison suivante, ou une série vide quand rien n'a été créé : la saison n'était plus en
	 * culture, ou un emplacement ne tient pas l'année suivante (`Series::duplicatePlaceConsistency`). La mise à jour
	 * conditionnelle du statut est la garde : de deux demandes simultanées, la seconde attend la première sur la
	 * ligne et ne trouve plus la saison en culture, si bien qu'une saison n'a jamais deux suites.
	 */
	public static function updatePerennialContinued(Series $e): Series {

		Series::model()->beginTransaction();

		$e['perennialStatus'] = Series::CONTINUED;

		$affected = Series::model()
			->select('perennialStatus')
			->wherePerennialStatus(Series::GROWING)
			->update($e);

		$fw = new \FailWatch();

		$eSeriesNew = ($affected > 0) ? self::duplicatePerennialWithCultivations($e) : new Series();

		if($fw->ok()) {
			Series::model()->commit();
			return $eSeriesNew;
		} else {
			Series::model()->rollBack();
			return new Series();
		}

	}

	public static function updatePerennialGrowing(Series $e): void {

		$e['perennialStatus'] = Series::GROWING;

		Series::model()
			->select('perennialStatus')
			->wherePerennialStatus(Series::CONTINUED)
			->update($e);

	}

	/** Rend FALSE quand la saison n'était plus en culture, continuée ou arrêtée entre-temps : rien n'a changé. */
	public static function updatePerennialFinished(Series $e): bool {

		$e->expects(['perennialSeason']);

		$e['perennialStatus'] = Series::FINISHED;
		$e['perennialLifetime'] = $e['perennialSeason'];

		$affected = Series::model()
			->select('perennialStatus', 'perennialLifetime')
			->wherePerennialStatus(Series::GROWING)
			->update($e);

		return ($affected > 0);

	}

	public static function closeCollection(\Collection $cSeries): void {

		Series::model()->beginTransaction();

		foreach($cSeries as $eSeries) {
			self::update($eSeries, ['status', 'outcome', 'comment']);
		}

		Series::model()->commit();

	}

	public static function getNumbering(\Collection $cSeries): array {

		$cCultivation = CultivationLib::getBySeries($cSeries);

		$groups = [];

		foreach($cSeries as $eSeries) {

			$eSeries['eCultivationFirst'] = $cCultivation
				->find(fn($eCultivation) => $eCultivation['series']->is($eSeries) and $eCultivation['startWeek'] !== NULL)
				->sort(['startWeek' => SORT_ASC])
				->first() ?? new Cultivation();

			$eSeries['bareName'] = self::getBareName($eSeries['name']);

			$groups[$eSeries['bareName']] ??= new \Collection();
			$groups[$eSeries['bareName']][$eSeries['id']] = $eSeries;

		}

		uksort($groups, fn($name1, $name2) => \L::getCollator()->compare($name1, $name2));

		foreach($groups as $cSeriesGroup) {
			$cSeriesGroup->sort(fn(Series $e1, Series $e2) => self::getNumberingRank($e1) <=> self::getNumberingRank($e2));
		}

		return $groups;

	}

	private static function getNumberingRank(Series $eSeries): array {

		if($eSeries['eCultivationFirst']->empty()) {
			return [1, 0, $eSeries['id']];
		} else {
			return [0, $eSeries['eCultivationFirst']['startWeek'], $eSeries['id']];
		}

	}

	public static function getBareName(string $name): string {
		return preg_replace('/\s+(#|n°\s*)?\d+$/iu', '', $name);
	}

	public static function updateNameCollection(\Collection $cSeries): void {

		Series::model()->beginTransaction();

		foreach($cSeries as $eSeries) {
			self::update($eSeries, ['name']);
		}

		Series::model()->commit();

	}

	public static function update(Series $e, array $properties = []): void {

		Series::model()->beginTransaction();

		$updateCultivation = [];
		$updatePlace = [];
		$updateTask = [];

		if(in_array('perennialLifetime', $properties)) {

			$e->expects(['cycle', 'perennialSeason']);

			$properties[] = 'perennialStatus';

			$e['perennialStatus'] = self::getPerennialStatus($e);

		}

		$updateUse = FALSE;

		if(in_array('use', $properties)) {

			$e->expects(['use']);

			if($e['use'] !== $e['oldUse']) {

				$updateUse = TRUE;

				switch($e['use']) {

					case Series::BED :

						$e['areaTarget'] = NULL;
						$properties[] = 'areaTarget';

						$updateCultivation['rowSpacing'] = NULL;
						break;

					case Series::BLOCK :

						$e['lengthTarget'] = NULL;
						$properties[] = 'lengthTarget';

						$e['bedWidth'] = NULL;
						$properties[] = 'bedWidth';

						$e['alleyWidth'] = NULL;
						$properties[] = 'alleyWidth';

						$updateCultivation['rows'] = NULL;
						break;

				}

			}

		}

		if(
			$e['use'] === Series::BED and
			array_intersect(['lengthTarget', 'areaTarget', 'bedWidth'], $properties) !== []
		) {
			if($e['lengthTarget'] !== NULL) {
				$e['areaTarget'] = round($e['lengthTarget'] * ($e['bedWidth'] + $e['alleyWidth'] ?? 0) / 100);
			} else {
				$e['areaTarget'] = NULL;
			}
			$properties[] = 'areaTarget';
		}

		parent::update($e, $properties);

		if(
			in_array('season', $properties) and
			$e['oldSeason'] !== $e['season']
		) {

			$updateCultivation['season'] = $e['season'];
			$updateTask['season'] = $e['season'];
			$updatePlace['season'] = $e['season'];

			self::recalculate($e['structure'], $e);

		}

		if(
			in_array('sequence', $properties) and
			$e['oldSequence']->is($e['sequence']) === FALSE
		) {

			if($e['sequence']->notEmpty()) {

				$cCrop = \sequence\CropLib::getBySequence($e['sequence']);

				foreach($cCrop as $eCrop) {

					Cultivation::model()
						->whereSeries($e)
						->wherePlant($eCrop['plant'])
						->update([
							'crop' => $eCrop['id']
						]);

				}

			} else {
				$updateCultivation['crop'] = new \sequence\Crop();
			}

		}


		if($updateCultivation) {

			Cultivation::model()
				->whereSeries($e)
				->update($updateCultivation);

		}

		if($updateTask) {

			Task::model()
				->whereSeries($e)
				->update($updateTask);

		}

		if($updatePlace) {

			Place::model()
				->whereSeries($e)
				->update($updatePlace);

		}

		if(
			(array_intersect(['bedWidth', 'alleyWidth'], $properties) and $e['use'] === Series::BED) or
			$updateUse
		) {
			CultivationLib::updateDensityBySeries($e);
		}

		if($updateUse) {
			PlaceLib::deleteBySeries($e);
			PlaceLib::recalculateMetadata($e, new \Collection());
			PlaceLib::updateMetadata($e);
		} else {

			if(
				in_array('alleyWidth', $properties) and
				$e['use'] === Series::BED
			) {
				PlaceLib::recalculateAreaBySeries($e);
			}

		}

		Series::model()->commit();

	}

	public static function delete(Series $e): void {

		$e->expects(['id', 'cycle', 'perennialFirst', 'perennialSeason']);

		Series::model()->beginTransaction();

		// Supprime les cultures
		Cultivation::model()
			->whereSeries($e)
			->delete();

		Slice::model()
			->whereSeries($e)
			->delete();

		// Supprime les tâches
		$cTask = Task::model()
			->select('id', 'structure')
			->whereSeries($e)
			->getCollection();

		TaskLib::deleteCollection($cTask, recalculate: FALSE);

		// Une récolte n'existe que sur une intervention : sans intervention, aucune n'est supprimée.
		if($cTask->notEmpty()) {
			TaskLib::forgetHarvestBilan($cTask->first()['structure']);
		}

		// Supprime les emplacements
		Place::model()
			->whereSeries($e)
			->delete();

		// Supprime les rapports, que tient le package analyze, retiré de l'export public
		if(\structure\StructureSetting::hasAnalyzePackage()) {
			self::notify('deleteSeries', $e);
		}
		
		Timesheet::model()
			->whereSeries($e)
			->delete();

		Series::model()->delete($e);

		// La saison précédente d'une culture pérenne redevient à continuer ou à arrêter, sans quoi elle
		// resterait continuée vers une saison qui n'existe plus. Elle se désigne par sa place dans la
		// culture et non par son élément, d'où le tableau de valeurs.
		if($e['cycle'] === Series::PERENNIAL and $e['perennialSeason'] > 1) {

			Series::model()
				->wherePerennialFirst($e['perennialFirst'])
				->wherePerennialSeason($e['perennialSeason'] - 1)
				->wherePerennialStatus(Series::CONTINUED)
				->update([
					'perennialStatus' => Series::GROWING
				]);

		}

		Series::model()->commit();

	}

	public static function deleteCollection(\Collection $cSeries): void {

		foreach($cSeries as $eSeries) {
			self::delete($eSeries);
		}

	}

	public static function recalculate(\structure\Structure $eStructure, Series $e, \work\Action $eAction = new \work\Action()): void {

		if($e->empty()) {
			return;
		}

		$e->expects([
			'season'
		]);

		if($eAction->notEmpty()) {

			$eAction->expects(['fqn']);

			if(
				in_array($eAction['fqn'], [ACTION_SEMIS_DIRECT, ACTION_PLANTATION, ACTION_RECOLTE]) === FALSE and
				$eAction['soil'] === FALSE
			) {
				return;
			}

		}

		// On récupère les données de la série à jour
		Series::model()
			->select(['bedStartCalculated', 'bedStopCalculated'])
			->get($e);

		// Recalculer les données internes à chaque culture
		$min = new \Sql('MIN(IF(doneWeek IS NOT NULL, CAST(SUBSTRING(doneWeek, 7, 2) AS SIGNED) + (CAST(SUBSTRING(doneWeek, 1, 4) AS SIGNED) - '.$e['season'].') * 100, CAST(SUBSTRING(plannedWeek, 7, 2) AS SIGNED) + (CAST(SUBSTRING(plannedWeek, 1, 4) AS SIGNED) - '.$e['season'].') * 100))', 'int');
		$max = new \Sql('MAX(IF(doneWeek IS NOT NULL, CAST(SUBSTRING(doneWeek, 7, 2) AS SIGNED) + (CAST(SUBSTRING(doneWeek, 1, 4) AS SIGNED) - '.$e['season'].') * 100, CAST(SUBSTRING(plannedWeek, 7, 2) AS SIGNED) + (CAST(SUBSTRING(plannedWeek, 1, 4) AS SIGNED) - '.$e['season'].') * 100))', 'int');

		$cCrop = \sequence\SequenceLib::doRecalculate(
			Cultivation::model(),
			Task::model(),
			'series',
			'cultivation',
			$min,
			$max,
			$eStructure,
			$e,
			['id', 'plant', 'harvestWeeks', 'harvestWeeksExpected']
		);

		// On cherche les récoltes attendues
		$stopHarvest = NULL;

		foreach($cCrop as $eCrop) {

			[, $week] = $eCrop->getHarvestBounds();

			if($week === NULL) {
				continue;
			}

			$currentStopHarvest = week_number($week) + (week_year($week) - $e['season']) * 100;
			$stopHarvest = ($stopHarvest === NULL) ? $currentStopHarvest : max($stopHarvest, $currentStopHarvest);

		}

		if($e['bedStopCalculated'] === NULL or $e['bedStopCalculated'] < $stopHarvest) {
			$e['bedStopCalculated'] = $stopHarvest;
		}

		Series::model()
			->select(['bedStartCalculated', 'bedStopCalculated'])
			->update($e);

	}

	/**
	 * Les places des planches `$bedIds` et les séries qui les occupent pendant l'année de la saison, avec leurs cultures,
	 * à plat, telles que les lit une scène (`\map\SceneLib`, dont la règle de version vaut pour ce format) et la fiche
	 * d'une série (`getSheet()`). Les séries sont celles de la saison et celles des saisons voisines qui tiennent déjà ou
	 * encore leur planche cette année-là (`getSceneSeriesModel()`). La place d'une série sur sa planche est celle de
	 * `Series::getBedDates()`, sur sa propre saison.
	 */
	public static function getForScene(\structure\Structure $eStructure, int $season, array $bedIds): array {

		$cPlace = Place::model()
			->select(['id', 'bed', 'series', 'length', 'area'])
			->whereStructure($eStructure)
			->whereSeason('IN', [$season - 1, $season, $season + 1])
			->whereSeries('IN', self::getSceneSeriesModel($eStructure, $season)->getSql())
			->whereBed('IN', $bedIds)
			->getCollection();

		return [
			'places' => self::getPlacesForScene($cPlace),
			'series' => self::getSeriesForScene($eStructure, array_values(array_unique($cPlace->getColumnCollection('series')->getIds())))
		];

	}

	/**
	 * Les séries qu'une scène de la saison `$season` pose : celles de la saison, celles de la saison suivante qui prennent
	 * leur planche avant la fin de l'année, et celles de la saison précédente qui la rendent après son début. Une voisine
	 * n'y est qu'avec ses deux bouts, ceux sans lesquels `Series::getBedDates()` ne la date pas.
	 *
	 * La semaine calculée d'une série vaut « semaine ISO + (année ISO - saison) × 100 » (`Series::calculatedBed()`) : pour
	 * la saison suivante, l'année de la saison montrée s'écrit sous 1, et pour la précédente, à partir de 101. Une pérenne
	 * installée prend sa planche en semaine 1 de sa saison, une pérenne reconduite la rend en fin de la sienne, quelle que
	 * soit sa semaine calculée (`Series::getBedDates()`) : ni l'une ni l'autre ne déborde sur l'année voisine, la série qui
	 * la suit ou la précède dans la saison montrée y tient sa place.
	 *
	 * La requête est citée par celle des places, d'où l'alias `s1` des conditions écrites à la main.
	 */
	private static function getSceneSeriesModel(\structure\Structure $eStructure, int $season): SeriesModel {

		$perennial = Series::model()->format(Series::PERENNIAL);
		$installed = 's1.cycle = '.$perennial.' AND s1.perennialSeason > 1';
		$continued = 's1.cycle = '.$perennial.' AND (s1.perennialLifetime IS NULL OR s1.perennialSeason < s1.perennialLifetime)';

		return new SeriesModel()
			->select('id')
			->whereStructure($eStructure)
			->whereSeason('IN', [$season - 1, $season, $season + 1])
			->where(
				's1.season = '.$season.' OR '.
				'(s1.season = '.($season + 1).' AND s1.bedStartCalculated <= 0 AND NOT ('.$installed.') AND (s1.bedStopCalculated IS NOT NULL OR ('.$continued.'))) OR '.
				'(s1.season = '.($season - 1).' AND s1.bedStopCalculated >= 101 AND NOT ('.$continued.') AND (s1.bedStartCalculated IS NOT NULL OR ('.$installed.')))'
			);

	}

	/**
	 * Les places `$cPlace`, chargées avec `id`, `bed`, `series`, `length` et `area`, au format de `getForScene()`. La surface, en m²,
	 * est ce qu'un jardin sans planche dessinée donne à la place dans la scène : elle se pose aussi sans longueur.
	 */
	private static function getPlacesForScene(\Collection $cPlace): array {

		return $cPlace->makeArray(fn(Place $ePlace) => [
			'id' => $ePlace['id'],
			'bed' => $ePlace['bed']['id'],
			'series' => $ePlace['series']['id'],
			'length' => $ePlace['length'],
			'area' => $ePlace['area'],
		]);

	}

	/**
	 * Les séries `$seriesIds` avec leurs cultures, au format de `getForScene()`. `weights` porte, par unité, le poids en kg
	 * d'une botte ou d'une pièce d'une culture vendue au kg : c'est la conversion de `yieldByUnit` (`Cultivation.e.php`),
	 * que le script applique aux récoltes du jour montré sans en reprendre la règle.
	 */
	private static function getSeriesForScene(\structure\Structure $eStructure, array $seriesIds): array {

		$cSeries = Series::model()
			->select(['id', 'name', 'season', 'area', 'cycle', 'status', 'bedStartCalculated', 'bedStopCalculated', 'perennialSeason', 'perennialLifetime'])
			->whereStructure($eStructure)
			->whereId('IN', $seriesIds)
			->getCollection();

		$cCultivation = Cultivation::model()
			->select([
				'id', 'series', 'startWeek', 'startAction', 'harvested', 'mainUnit', 'bunchWeight', 'unitWeight',
				'harvestWeeks', 'harvestWeeksExpected',
				'plant' => ['name', 'fqn', 'color']
			])
			->whereStructure($eStructure)
			->whereSeries('IN', $seriesIds)
			->sort(['startWeek' => SORT_ASC])
			->getCollection();

		$cSlice = Slice::model()
			->select([
				'cultivation',
				'variety' => ['name']
			])
			->whereStructure($eStructure)
			->whereSeries('IN', $seriesIds)
			->getCollection();

		$varieties = [];

		foreach($cSlice as $eSlice) {
			$varieties[$eSlice['cultivation']['id']][$eSlice['variety']['name']] = $eSlice['variety']['name'];
		}

		$cultivations = [];

		foreach($cCultivation as $eCultivation) {

			$weights = [];

			if($eCultivation['mainUnit'] === Cultivation::KG) {

				if($eCultivation['bunchWeight']) {
					$weights[Cultivation::BUNCH] = $eCultivation['bunchWeight'];
				}

				if($eCultivation['unitWeight']) {
					$weights[Cultivation::UNIT] = $eCultivation['unitWeight'];
				}

			}

			$cultivations[$eCultivation['series']['id']][] = [
				'id' => $eCultivation['id'],
				'fqn' => $eCultivation['plant']['fqn'],
				'plant' => $eCultivation['plant']['name'],
				'color' => $eCultivation['plant']['color'],
				'varieties' => array_values($varieties[$eCultivation['id']] ?? []),
				'startAction' => $eCultivation['startAction'],
				'harvested' => $eCultivation['harvested'],
				'unit' => $eCultivation['mainUnit'],
				'weights' => $weights,
				'harvestWeeks' => $eCultivation['harvestWeeks'] ?? $eCultivation['harvestWeeksExpected'],
				'harvestWeeksExpected' => $eCultivation['harvestWeeksExpected'],
				'harvestDone' => ($eCultivation['harvestWeeks'] !== NULL),
			];

		}

		$series = [];

		foreach($cSeries as $eSeries) {

			[$start, $stop] = $eSeries->getBedDates($eSeries['season']);

			$series[] = [
				'id' => $eSeries['id'],
				'name' => $eSeries['name'],
				'season' => $eSeries['season'],
				'area' => $eSeries['area'],
				'cycle' => $eSeries['cycle'],
				'status' => $eSeries['status'],
				'start' => $start,
				'stop' => $stop,
				'cultivations' => $cultivations[$eSeries['id']] ?? [],
			];

		}

		return $series;

	}

	/**
	 * La fiche d'une série au format d'une scène (`getForScene()`), bornée à elle : ses places sur la saison, ses
	 * planches avec leur jardin et leur parcelle, ses interventions et ses récoltes. La fiche du plan d'assolement
	 * la rend par le même script que celle du plan 3D (`series/static/js/seriesSheet.js`), qui ne lit que ces clés.
	 * Les planches sont celles que la scène pose : actives sur la saison.
	 */
	public static function getSheet(\structure\Structure $eStructure, Series $eSeries, int $season): array {

		$cPlace = Place::model()
			->select(['id', 'bed', 'series', 'length', 'area'])
			->whereStructure($eStructure)
			->whereSeason($season)
			->whereSeries($eSeries)
			->getCollection();

		$cBed = \map\SeasonLib::whereSeason(\map\Bed::model(), $season)
			->select(['id', 'name', 'plot' => ['name', 'zone' => ['name']]])
			->whereStructure($eStructure)
			->whereStatus(\map\Bed::ACTIVE)
			->whereId('IN', $cPlace->getColumnCollection('bed')->getIds())
			->getCollection(index: 'id');

		// Une place sur une planche que la scène ne pose pas, inactive ou hors saison, n'a rien à montrer
		$cPlace = $cPlace->find(fn(Place $ePlace) => $cBed->offsetExists($ePlace['bed']['id']));

		$tasks = TaskLib::getForScene($eStructure, [$eSeries['id']]);

		$beds = [];
		$plots = [];
		$zones = [];

		foreach($cBed as $eBed) {

			$ePlot = $eBed['plot'];

			$beds[] = ['id' => $eBed['id'], 'name' => $eBed['name'], 'plot' => $ePlot['id']];
			$plots[$ePlot['id']] = ['id' => $ePlot['id'], 'name' => $ePlot['name'], 'zone' => $ePlot['zone']['id']];
			$zones[$ePlot['zone']['id']] = ['id' => $ePlot['zone']['id'], 'name' => $ePlot['zone']['name']];

		}

		return [
			'season' => $season,
			'zones' => array_values($zones),
			'plots' => array_values($plots),
			'beds' => $beds,
			'places' => self::getPlacesForScene($cPlace),
			'series' => self::getSeriesForScene($eStructure, [$eSeries['id']]),
			'actions' => $tasks['actions'],
			'columns' => [
				'tasks' => TaskLib::COLUMNS_SCENE,
				'harvests' => HarvestLib::COLUMNS_SCENE,
			],
			'tasks' => $tasks['tasks'],
			'harvests' => HarvestLib::getForScene($eStructure, $season, [$eSeries['id']]),
		];

	}

	/**
	 * Ce que l'écran qui modifie la série (SeriesUi::update()) montre de chaque production : ses semaines
	 * d'implantation et celles qui se déplacent encore.
	 */
	public static function fillUpdate(Series $e): void {

		$e->expects(['structure', 'mode']);

		$e['cAction'] = \work\ActionLib::getByStructure($e['structure'], fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], index: 'fqn');
		$e['cCultivation'] = CultivationLib::getBySeries($e);
		$e['cPlace'] = PlaceLib::getByElement($e);

		$cTask = TaskLib::getImplantationBySeries($e, $e['cAction']);
		$cToolTray = \work\ToolLib::getTraysByStructure($e['structure']);

		foreach($e['cCultivation'] as $eCultivation) {

			self::fillCultivationUpdate($e, $eCultivation, $cTask, $cToolTray);
			CultivationLib::fillFrise($eCultivation);

		}

	}

	/**
	 * Une production dont on change l'espèce garde ce qui est saisi dessus dans le formulaire, enregistré ou
	 * non (`$input`, au rang `$index`) : implantation, semaines, densité et récolte. Seules ses variétés, qui
	 * ne valent que pour l'ancienne espèce, et les durées de sa frise repartent de zéro. Rien ne s'écrit.
	 */
	public static function fillChangePlant(Series $e, Cultivation $eCultivation, \plant\Plant $ePlant, array $input, int $index, bool $harvestFromForm = FALSE): void {

		$e->expects(['sequence']);

		$e['cAction'] = \work\ActionLib::getByStructure($e['structure'], fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], index: 'fqn');

		$eCultivation['series'] = $e;
		$eCultivation['plant'] = $ePlant;
		$eCultivation['cSlice'] = new \Collection();

		// Sans implantation, la frise n'a aucune semaine à poster : `actions` reste à NULL
		$eCultivation['actions'] = NULL;

		$cTask = TaskLib::getImplantationBySeries($e, $e['cAction']);
		$eCultivation['implanted'] = self::getTasksOfCultivation($eCultivation, $cTask)->notEmpty();

		$eCultivation->buildIndex(self::getPropertiesCultivation($e, $harvestFromForm, installed: $eCultivation->isInstalled()), $input, $index, new \PropertyList('update'));

		if($harvestFromForm) {
			self::buildHarvestFromForm($eCultivation, $input, $index);
		}

		$actions = $eCultivation['actions'];
		$actionsTools = $eCultivation['actionsTools'] ?? NULL;

		// fillCultivationUpdate() pose les semaines et le matériel des interventions en base, que la saisie remplace
		self::fillCultivationUpdate($e, $eCultivation, $cTask, \work\ToolLib::getTraysByStructure($e['structure']));

		if($actions !== NULL) {
			$eCultivation['actions'] = $actions;
			$eCultivation['actionsTools'] = $actionsTools ?? $eCultivation['actionsTools'];
		}

		CultivationLib::fillFrise($eCultivation);

	}

	// Une intervention d'implantation se pose sur la série ou sur l'une de ses cultures
	// (TaskLib::getImplantationBySeries()) : chaque production lit les siennes et celles de la série
	private static function getTasksOfCultivation(Cultivation $eCultivation, \Collection $cTask): \Collection {
		return $cTask->find(fn($eTask) => $eTask['cultivation']->empty() or $eTask['cultivation']->is($eCultivation));
	}

	private static function fillCultivationUpdate(Series $e, Cultivation $eCultivation, \Collection $cTask, \Collection $cToolTray): void {

		$cTaskCultivation = self::getTasksOfCultivation($eCultivation, $cTask);

		$actions = [];
		$actionsTools = [];
		$implantation = [];

		foreach($e['cAction'] as $fqn => $eAction) {

			$cTaskAction = $cTaskCultivation->find(fn($eTask) => $eTask['action']['fqn'] === $fqn);

			if($cTaskAction->notEmpty()) {
				$eTask = $cTaskAction->first();
				$actions[$fqn] = $eTask['doneWeek'] ?? $eTask['plannedWeek'];
				$actionsTools[$fqn] = $eTask['tools'];
			}

			$implantation[$fqn] = [
				'writable' => TaskLib::acceptImplantationUpdate($cTaskCultivation, $fqn),
				'done' => ($cTaskAction->notEmpty() and $cTaskAction->first()['status'] === Task::DONE),
			];

		}

		$eCultivation['series'] = $e;
		$eCultivation['cTray'] = $cToolTray;
		$eCultivation['actions'] = $actions;
		$eCultivation['actionsTools'] = $actionsTools;
		$eCultivation['implantation'] = $implantation;
		$eCultivation['implanted'] = $cTaskCultivation->notEmpty();
		// Les deux appelants passent une production enregistrée, qui n'a ni assistant ni saisons au-dessus de sa frise
		// (CultivationUi::getFrise()) : rien ne lit ses durées
		$eCultivation['durations'] = NULL;

	}

	/**
	 * L'écran qui modifie la série poste la série et toutes ses productions : une production qui porte
	 * `cultivation[n]` se modifie, une autre se crée, et une production de la série absente du formulaire
	 * se supprime. Rien ne s'écrit ici, updateWithCultivations() écrit le tout dans une transaction.
	 */
	public static function prepareUpdate(Series $e, array $input, bool $harvestFromForm = FALSE): array {

		$e->expects(['structure', 'cycle', 'perennialSeason', 'perennialStatus', 'season', 'use', 'sequence', 'area', 'length']);

		$properties = self::getPropertiesUpdate()($e);

		$e->build($properties, $input, new \PropertyList('update'));

		$plants = array_map(intval(...), var_filter($input['plant'] ?? [], 'array'));
		$cultivations = array_map(intval(...), var_filter($input['cultivation'] ?? [], 'array'));

		if($plants === []) {
			Series::fail('plantsCheck');
			return [];
		}

		if(array_unique($plants) !== $plants) {
			Series::fail('plantsDuplicate');
			return [];
		}

		$cCultivationCurrent = CultivationLib::getBySeries($e);

		// Une production d'une autre série, ou postée deux fois, ne se modifie pas d'ici
		foreach($cultivations as $cultivation) {

			if(
				$cCultivationCurrent->offsetExists($cultivation) === FALSE or
				count(array_keys($cultivations, $cultivation)) > 1
			) {
				Cultivation::fail('series.listed');
				return [];
			}

		}

		$propertiesCultivation = self::getPropertiesCultivation($e, $harvestFromForm);
		$harvest = $harvestFromForm;

		// Seule une pérenne au-delà de sa première année lit les interventions d'implantation (Cultivation::isInstalled())
		$cTaskImplantation = ($e['cycle'] === Series::PERENNIAL and $e['perennialSeason'] > 1) ?
			TaskLib::getImplantationBySeries($e, \work\ActionLib::getByStructure($e['structure'], fqn: [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION])) :
			new \Collection();

		$cCultivationUpdate = new \Collection();
		$cCultivationCreate = new \Collection();

		foreach($plants as $index => $plant) {

			$cultivation = $cultivations[$index] ?? NULL;

			if($cultivation !== NULL) {

				$eCultivation = $cCultivationCurrent[$cultivation];
				$eCultivation['series'] = $e;
				$eCultivation['implanted'] = self::getTasksOfCultivation($eCultivation, $cTaskImplantation)->notEmpty();

				// La première production du formulaire, rangée par espèce (CultivationLib::getBySeries()), porte l'implantation
				// posée sur la série : son rang se fixe sur l'ordre posté, avant qu'une espèce changée ou une production retirée
				// ne change celui de la base (CultivationLib::writeTasks())
				$eCultivation['isFirst'] = ($index === array_key_first($plants));

				// Le poids d'une botte ou d'une pièce ne se saisit que pour une unité déjà récoltée
				// (CultivationUi::getYieldExpectedField()) : un poids absent du formulaire reste tel quel
				$propertiesWeight = [];

				foreach([Cultivation::BUNCH => 'bunchWeight', Cultivation::UNIT => 'unitWeight'] as $unit => $property) {
					if($eCultivation['harvestedByUnit'] !== NULL and array_key_exists($unit, $eCultivation['harvestedByUnit'])) {
						$propertiesWeight[] = $property;
					}
				}

				$propertiesCultivationOne = $eCultivation->isInstalled() ? self::getPropertiesCultivation($e, $harvestFromForm, installed: TRUE) : $propertiesCultivation;

				$propertiesUpdate = array_merge(['plant', 'varietiesUnit', 'varietiesTool', 'varieties'], $propertiesCultivationOne, $propertiesWeight);

				$eCultivation->buildIndex(['plant', 'varietiesUnit', 'varietiesTool', 'varieties'], $input, $index, new \PropertyList('update'));
				$eCultivation->buildIndex([...$propertiesCultivationOne, ...$propertiesWeight], $input, $index, new \PropertyList('update'));

				if($harvest) {
					$propertiesUpdate = array_merge($propertiesUpdate, self::buildHarvestFromForm($eCultivation, $input, $index));
				}

				$eCultivation['propertiesUpdate'] = $propertiesUpdate;

				$cCultivationUpdate->append($eCultivation);

			} else {

				$eCultivation = new Cultivation([
					'structure' => $e['structure'],
					'series' => $e,
					'season' => $e['season'],
					'sequence' => $e['sequence'],
					'crop' => new \sequence\Crop(),
					'distance' => Cultivation::SPACING,
					'seedling' => NULL,
					'harvestPeriodExpected' => Cultivation::MONTH
				]);

				$fw = new \FailWatch();

				$eCultivation->buildIndex(['plant', 'varietiesUnit', 'varietiesTool', 'varieties'], $input, $index);
				$eCultivation->buildIndex($propertiesCultivation, $input, $index);

				if($harvest) {
					self::buildHarvestFromForm($eCultivation, $input, $index);
				}

				// Une production ajoutée depuis le formulaire demande son implantation, comme à la création de la série
				if($harvestFromForm and $fw->ok()) {
					self::checkStart($eCultivation, $index);
				}

				$cCultivationCreate->append($eCultivation);

			}

		}

		$cCultivationDelete = $cCultivationCurrent->find(fn($eCultivation) => in_array($eCultivation['id'], $cultivations, TRUE) === FALSE);

		return [$properties, $cCultivationUpdate, $cCultivationCreate, $cCultivationDelete];

	}

	/**
	 * Une production neuve du formulaire, à la création de la série comme à sa modification, a son mode d'implantation
	 * et la semaine de semis direct ou de plantation qui en part : le formulaire cache tout ce qui dépend du mode tant
	 * qu'il n'est pas choisi, et compte la saison de la série sur cette semaine. Chaque refus se pose sous le champ qui
	 * le lève. Une production enregistrée sans mode, comme une culture pérenne après sa première saison, ne passe pas ici.
	 */
	private static function checkStart(Cultivation $eCultivation, int $index): void {

		if($eCultivation['seedling'] === NULL) {
			Cultivation::fail('seedling.check', wrapper: 'seedling['.$index.']');
			return;
		}

		$start = match($eCultivation['seedling']) {
			Cultivation::SOWING => ACTION_SEMIS_DIRECT,
			Cultivation::YOUNG_PLANT, Cultivation::YOUNG_PLANT_BOUGHT => ACTION_PLANTATION,
		};

		if(isset($eCultivation['actions'][$start]) === FALSE) {
			Cultivation::fail('actions.start', wrapper: 'actions['.$index.']['.$start.']');
		}

	}

	// Ce que l'écran qui modifie la série écrit de chaque production, hors espèce, variétés et poids. La récolte postée
	// par le formulaire se lit à part (buildHarvestFromForm())
	private static function getPropertiesCultivation(Series $e, bool $harvestFromForm = FALSE, bool $installed = FALSE): array {

		$properties = ['distance', 'density', 'rows', 'plantSpacing', 'rowSpacing', 'stagger', 'seedling', 'seedlingSeeds', 'yieldExpected', 'mainUnit', 'actions', 'actionsTools'];

		// Une production installée (Cultivation::isInstalled()) a choisi son implantation et posé ses semaines une saison
		// précédente : le formulaire ne les montre plus, et rien de posté ne réécrit son mode ni ne crée, déplace ou
		// retire une intervention d'implantation
		if($installed) {
			$properties = array_values(array_diff($properties, ['seedling', 'seedlingSeeds', 'actions', 'actionsTools']));
		}

		// Hors du formulaire, une série tirée d'un itinéraire laisse sa récolte à celles de l'itinéraire. Le formulaire, comme
		// le plan de culture (series/cultivation:doUpdateHarvestPeriod), écrit celle de toute série
		if($e['sequence']->empty() and $harvestFromForm === FALSE) {
			$properties = array_merge($properties, ['harvestPeriodExpected', 'harvestMonthsExpected', 'harvestWeeksExpected']);
		}

		return $properties;

	}

	/**
	 * La récolte que le formulaire poste : la liste des semaines de FormUi::weeks() au rang `$index`
	 * (`harvestWeeksExpected[i][]`), trous compris, rien quand aucune semaine n'est retenue. Une production enregistrée
	 * dont la liste postée vaut ce que sa frise montrait (Cultivation::getHarvestWeeksShown()) garde sa récolte telle
	 * qu'en base, par mois comme par semaine : rien n'est construit ni écrit. Sinon la récolte passe à la semaine, ses
	 * mois dérivés des semaines (Cultivation.e.php), sur deux ans au plus, comme le plan de culture
	 * (CultivationLib::acceptHarvestSpan()). Rend les propriétés à écrire.
	 */
	private static function buildHarvestFromForm(Cultivation $eCultivation, array $input, int $index): array {

		// Une liste vide ne poste rien
		$weeks = $input['harvestWeeksExpected'][$index] ?? [];

		if(is_array($weeks) and array_filter($weeks, fn($week) => is_string($week) === FALSE) === []) {

			$weeks = array_values(array_unique($weeks));
			sort($weeks);

			if($eCultivation->exists() and $weeks === $eCultivation->getHarvestWeeksShown()) {
				return [];
			}

			$input['harvestWeeksExpected'][$index] = ($weeks === []) ? NULL : $weeks;

		}

		$input['harvestPeriodExpected'][$index] = Cultivation::WEEK;

		$eCultivation->buildIndex(['harvestPeriodExpected', 'harvestWeeksExpected'], $input, $index, new \PropertyList($eCultivation->exists() ? 'update' : 'create'));

		$built = $eCultivation['harvestWeeksExpected'] ?? NULL;

		if(
			is_array($built) and $built !== [] and
			CultivationLib::acceptHarvestSpan(min($built), max($built)) === FALSE
		) {
			Cultivation::fail('harvestWeeksExpected.span', wrapper: 'harvestWeeksExpected['.$index.']');
		}

		return ['harvestPeriodExpected', 'harvestWeeksExpected', 'harvestMonthsExpected'];

	}

	/**
	 * Les ajouts passent avant les retraits : une série dont on remplace la seule production ne reste
	 * jamais sans production, ce que CultivationLib::delete() refuserait. Les prix de vente du formulaire
	 * (`$cForecast`) s'écrivent dans la même transaction, comme à la création (createWithCultivations()).
	 */
	public static function updateWithCultivations(Series $e, array $properties, \Collection $cCultivationUpdate, \Collection $cCultivationCreate, \Collection $cCultivationDelete, \Collection $cForecast = new \Collection()): void {

		Series::model()->beginTransaction();

		$fw = new \FailWatch();

		self::update($e, $properties);

		$recalculate = FALSE;

		foreach($cCultivationUpdate as $eCultivation) {

			// update() vient de passer toutes les cultures de la série sur sa saison
			$eCultivation['season'] = $e['season'];

			CultivationLib::update($eCultivation, $eCultivation['propertiesUpdate'], recalculate: FALSE);

			$recalculate = ($recalculate or in_array('harvestWeeksExpected', $eCultivation['propertiesUpdate']));

		}

		// Le recalcul porte sur toute la série : une fois pour toutes ses productions modifiées
		if($recalculate) {
			self::recalculate($e['structure'], $e);
		}

		foreach($cCultivationCreate as $eCultivation) {
			CultivationLib::create($eCultivation);
		}

		foreach($cForecast as $eForecast) {
			\plant\ForecastLib::updateFromSeries($eForecast);
		}

		// Une production ne se retire qu'une fois tout le reste écrit, et rien ne s'écrit si une écriture a échoué
		$fw->validate(onKo: fn() => Series::model()->rollBack());

		foreach($cCultivationDelete as $eCultivation) {
			CultivationLib::delete($eCultivation);
		}

		$fw->validate(onKo: fn() => Series::model()->rollBack());

		Series::model()->commit();

	}

	/**
	 * Les interventions d'un itinéraire posées sur les semaines de la frise (SeriesUi::createFromSequence()). Chaque
	 * intervention suit l'implantation de sa production, à l'écart que l'itinéraire lui donne, et une intervention
	 * commune à toutes les productions suit la première, celles d'une production retirée de l'écran ne partent pas. Une implantation de l'itinéraire prend la semaine de sa tuile
	 * et garde ses outils, ses méthodes et sa description, la culture ne la crée donc pas une seconde fois ; celle que
	 * le plant choisi n'a pas ne se crée pas. Les années deviennent absolues : la référence que
	 * createWithCultivations() leur ajoute vaut alors 0. N'écrit rien.
	 */
	public static function prepareFlows(Series $e, \Collection $cCultivation, \Collection $cFlow): void {

		$e->expects(['cycle', 'season']);
		$cCultivation->expects(['crop', 'seedling', 'actions']);

		// Une semaine se compte en rang depuis l'an 0 : un écart d'une année à l'autre devient une soustraction. L'année
		// compte 52 semaines, comme dans FlowLib::moveWeek()
		$index = fn(int $year, int $week): int => $year * 52 + min($week, 52) - 1;
		$indexOf = fn(string $week): int => $index((int)substr($week, 0, 4), (int)substr($week, 6, 2));

		$shifts = [];

		foreach($cCultivation as $eCultivation) {

			$start = match($eCultivation['seedling']) {
				Cultivation::SOWING => ACTION_SEMIS_DIRECT,
				Cultivation::YOUNG_PLANT, Cultivation::YOUNG_PLANT_BOUGHT, NULL => ACTION_PLANTATION,
			};
			$week = $eCultivation['actions'][$start] ?? NULL;

			// Le semis direct ou la plantation de l'itinéraire, même quand le plant choisi n'est plus le sien
			$eFlowStart = CultivationLib::getImplantationFlows($cFlow, $eCultivation['crop'])->find(fn($eFlow) => $eFlow['action']['fqn'] !== ACTION_SEMIS_PEPINIERE, limit: 1, default: new \sequence\Flow());

			$shifts[$eCultivation['crop']['id']] = ($week === NULL or $eFlowStart->empty()) ? 0 : $indexOf($week) - $index($e['season'] + $eFlowStart['yearOnly'], $eFlowStart['weekOnly']);

		}

		$shiftCommon = ($shifts === []) ? 0 : first($shifts);

		$move = function(\sequence\Flow $eFlow, string $propertyWeek, string $propertyYear, int $shift) use($e, $index): void {
			$position = $index($e['season'] + $eFlow[$propertyYear], (int)round($eFlow[$propertyWeek])) + $shift;
			$eFlow[$propertyYear] = intdiv($position, 52);
			$eFlow[$propertyWeek] = $position % 52 + 1;
		};

		$flowsDropped = [];
		$shiftsAction = [];

		foreach($cFlow as $key => $eFlow) {

			if($eFlow['crop']->empty()) {
				$eCultivation = new Cultivation();
				$shift = $shiftCommon;
			} else {

				// La culture trouvée perd ici l'implantation que l'itinéraire porte déjà : elle n'est pas clonée
				$eCultivation = $cCultivation->find(fn($eCultivation) => $eCultivation['crop']->is($eFlow['crop']), limit: 1, clone: FALSE, default: new Cultivation());

				// Une production de l'itinéraire retirée de l'écran n'emporte pas ses interventions
				if($eCultivation->empty()) {
					$flowsDropped[] = $key;
					continue;
				}

				$shift = $shifts[$eFlow['crop']['id']];

			}

			$isImplantation = (
				$eCultivation->notEmpty() and
				$eFlow['weekOnly'] !== NULL and
				in_array($eFlow['action']['fqn'], [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION], TRUE)
			);

			$fqn = $eFlow['action']['fqn'];

			if($isImplantation) {

				$cropId = $eFlow['crop']['id'];

				// Une implantation que le plant choisi n'a pas ne part pas. Celle dont la tuile est vide part quand même,
				// à l'écart de sa production, comme sans implantation choisie
				$kept = match($eCultivation['seedling']) {
					Cultivation::SOWING => [ACTION_SEMIS_DIRECT],
					Cultivation::YOUNG_PLANT => [ACTION_SEMIS_PEPINIERE, ACTION_PLANTATION],
					Cultivation::YOUNG_PLANT_BOUGHT => [ACTION_PLANTATION],
					NULL => [ACTION_SEMIS_PEPINIERE, ACTION_SEMIS_DIRECT, ACTION_PLANTATION],
				};

				if(in_array($fqn, $kept, TRUE) === FALSE) {
					$flowsDropped[] = $key;
					continue;
				}

				// La tuile porte la première intervention de chaque action (CultivationLib::prepareFromSequence()) : elle
				// en prend la semaine, et la culture ne la crée pas une seconde fois. Une seconde intervention de la
				// même action suit la première, du même écart.
				if(array_key_exists($fqn, $eCultivation['actions'])) {

					$actions = $eCultivation['actions'];
					$shiftsAction[$cropId][$fqn] = $indexOf($actions[$fqn]) - $index($e['season'] + $eFlow['yearOnly'], $eFlow['weekOnly']);
					$eFlow['yearOnly'] = (int)substr($actions[$fqn], 0, 4);
					$eFlow['weekOnly'] = (int)substr($actions[$fqn], 6, 2);

					// La tuile montrait le matériel de l'intervention (CultivationLib::prepareFromSequence()) : celui qu'elle
					// poste le remplace, contrôlé par le build comme pour une tuile sans itinéraire
					if(array_key_exists($fqn, $eCultivation['actionsTools'] ?? [])) {
						$eFlow['tools'] = $eCultivation['actionsTools'][$fqn];
					}

					unset($actions[$fqn]);
					$eCultivation['actions'] = $actions;

				} else {
					$move($eFlow, 'weekOnly', 'yearOnly', $shiftsAction[$cropId][$fqn] ?? $shift);
				}

			} else if($eFlow['weekOnly'] !== NULL) {
				$move($eFlow, 'weekOnly', 'yearOnly', $shift);
			} else {
				$move($eFlow, 'weekStart', 'yearStart', $shift);
				$move($eFlow, 'weekStop', 'yearStop', $shift);
			}

		}

		foreach($flowsDropped as $key) {
			$cFlow->offsetUnset($key);
		}

		if($e['cycle'] === Series::ANNUAL) {

			foreach($cFlow as $eFlow) {

				[$year, $week] = ($eFlow['weekOnly'] !== NULL) ? [$eFlow['yearOnly'], $eFlow['weekOnly']] : [$eFlow['yearStart'], $eFlow['weekStart']];

				if($index($year, (int)round($week)) < $index($e['season'] - 1, \sequence\SequenceSetting::MIN_WEEK_MINUS_1)) {
					\sequence\Flow::fail('weekTooSoonAnnualNeutral', ['season' => $e['season']]);
					return;
				}

			}

		}

	}

}
?>
