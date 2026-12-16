<?php
namespace toolbox;

/**
 * Les structures de départ des tests des paniers de l'année.
 *
 * Les plans de paniers et les cultures se lisent dans la base de chaque structure, ses membres et
 * ses productions dans la base commune, et une requête ne joint jamais les deux. Un test qui demande
 * une structure sans plan prend F1, une ferme du décor, qu'un test ne modifie pas pour de bon : il
 * la vérifie dans sa base et dit l'écart plutôt que de chercher ailleurs. Un test qui demande une
 * production déclarée ou des cultures lit au plus `CANDIDATES` structures dans la base commune, puis
 * les éprouve une à une dans leur base.
 */
abstract class CompositionFixtureTest extends \Test {

	const CANDIDATES = 200;

	/**
	 * Les espèces proposables de F1 que `getStructureCultivated()` ne cultive pas, et que le départ décoche.
	 */
	const UNCULTIVATED = 3;

	/**
	 * La source de la communauté du décor, par espèce du référentiel partagé :
	 * `fqn => [unité, quantité, minimum, semaines récoltées, prix médian, part des paniers]`.
	 *
	 * L'unité est un `fqn` d'unité du référentiel, NULL pour une espèce sans unité au panier ; les
	 * semaines sont des plages `[première, dernière]`, vides pour une espèce qu'aucune semaine ne
	 * dit disponible ; le prix vaut dans l'unité, NULL sans prix ; la part est celle d'un panier sur
	 * l'année. Unité, quantité, minimum, semaines et prix sont ceux d'une saison de maraichage
	 * ordinaire, posés à la main pour le décor. La part ne s'invente pas : c'est la part des paniers
	 * de la communauté arrondie au multiple de 0.06 le plus proche, 0.02 sous 0.06 et 0 pour une
	 * espèce absente des paniers, un ordre de grandeur qui ne dit rien d'aucune structure.
	 */
	const SOURCE = [
		'ail' => ['kg', 0.1, 0.05, [[7, 38]], 14.0, 0.12],
		'aubergine' => ['kg', 0.5, 0.3, [[20, 49]], 4.5, 0.24],
		'basilic' => ['bunch', 1.0, 1.0, [], 1.5, 0.06],
		'betterave' => ['kg', 0.5, 0.3, [[1, 52]], 3.0, 0.18],
		'blette' => ['kg', 0.5, 0.3, [[1, 52]], 3.5, 0.12],
		'carotte' => ['kg', 0.75, 0.5, [[1, 52]], 2.8, 0.3],
		'celeri-branche' => [NULL, NULL, NULL, [[1, 52]], NULL, 0.02],
		'celeri-rave' => ['kg', 0.5, 0.4, [[1, 20], [40, 52]], 3.0, 0.02],
		'chicoree-scarole' => [NULL, NULL, NULL, [[1, 13], [36, 52]], NULL, 0.02],
		'chou-blanc' => ['kg', 0.85, 0.5, [[1, 52]], 2.5, 0.02],
		'chou-brocoli' => ['kg', 0.5, 0.35, [[1, 52]], 5.0, 0.02],
		'chou-de-bruxelles' => [NULL, NULL, NULL, [[1, 10], [40, 52]], NULL, 0.02],
		'chou-de-milan' => ['kg', 1.0, 0.5, [[1, 14], [36, 52]], 3.0, 0.02],
		'chou-fleur' => ['kg', 0.8, 0.5, [[1, 52]], 4.0, 0.02],
		'chou-kale' => [NULL, NULL, NULL, [[1, 52]], NULL, 0.02],
		'chou-pak-choi' => ['kg', 0.6, 0.4, [[1, 22], [36, 52]], 4.5, 0.02],
		'chou-pe-tsai' => ['kg', 0.7, 0.5, [[1, 10], [38, 52]], 3.5, 0.02],
		'chou-rave' => ['kg', 0.5, 0.3, [[1, 52]], 3.0, 0.06],
		'chou-rouge' => ['kg', 0.7, 0.45, [[1, 16], [34, 52]], 3.0, 0.02],
		'ciboulette' => ['bunch', 1.0, 1.0, [], 1.5, 0.02],
		'concombre' => ['one', 1.0, 1.0, [[18, 48]], 1.2, 0.24],
		'coriandre' => ['bunch', 1.0, 1.0, [], 1.5, 0.02],
		'courge' => ['kg', 1.0, 0.65, [[1, 12], [36, 52]], 2.8, 0.24],
		'courgette' => ['kg', 1.0, 0.5, [[14, 52]], 2.8, 0.36],
		'echalote' => ['kg', 0.2, 0.1, [[22, 39]], 7.0, 0.06],
		'epinard' => ['kg', 0.5, 0.3, [[1, 52]], 6.0, 0.12],
		'feve' => ['kg', 0.5, 0.4, [[16, 30]], 5.0, 0.02],
		'fenouil' => ['kg', 0.5, 0.25, [[1, 52]], 4.0, 0.12],
		'haricot' => ['kg', 0.5, 0.3, [[17, 49]], 7.0, 0.12],
		'laitue' => ['one', 1.0, 1.0, [[1, 52]], 1.2, 0.36],
		'mache' => ['kg', 0.2, 0.12, [[1, 16], [40, 52]], 16.0, 0.12],
		'mais' => [NULL, NULL, NULL, [[27, 44]], NULL, 0.0],
		'melon' => ['kg', 1.0, 0.7, [[23, 44]], 4.0, 0.02],
		'navet' => ['kg', 0.5, 0.3, [[1, 52]], 3.0, 0.12],
		'oignon' => ['kg', 0.5, 0.2, [[1, 52]], 3.0, 0.24],
		'panais' => [NULL, NULL, NULL, [[1, 16], [36, 52]], NULL, 0.02],
		'pasteque' => ['kg', 1.0, 1.0, [[27, 40]], 2.5, 0.02],
		'patate-douce' => ['kg', 0.8, 0.5, [[36, 52]], 5.0, 0.12],
		'persil' => ['bunch', 1.0, 1.0, [], 1.5, 0.12],
		'poireau' => ['kg', 0.8, 0.5, [[1, 52]], 3.5, 0.18],
		'pois' => ['kg', 0.4, 0.25, [[9, 40]], 8.0, 0.02],
		'poivron' => ['kg', 0.4, 0.2, [[23, 52]], 6.0, 0.18],
		'pomme-de-terre' => ['kg', 1.0, 0.5, [[10, 49]], 2.2, 0.36],
		'radis-botte' => ['bunch', 1.0, 1.0, [[1, 52]], 1.5, 0.12],
		'radis-rave' => ['kg', 0.5, 0.2, [[1, 52]], 3.5, 0.12],
		'rutabaga' => [NULL, NULL, NULL, [[1, 12], [40, 52]], NULL, 0.0],
		'tomate' => ['kg', 0.8, 0.3, [[18, 52]], 4.5, 0.3],
	];

	/**
	 * Le nombre de structures qui récoltent chaque espèce disponible, et de contributeurs de chaque
	 * quantité et de chaque prix : au-dessus de `aggregate\CultivationSetting::SLOT_STRUCTURES_MIN`.
	 */
	const SOURCE_CONTRIBUTORS = 20;

	/**
	 * Les espèces dont le prix va du simple au quadruple d'un relevé à l'autre, au-delà de
	 * `CompositionLib::DISPERSION_MAX` : la règle ne reprend pas leur médiane, le cas que
	 * `CompositionPriceTest::testLineReferenceNearest()` doit rencontrer.
	 */
	const SOURCE_DISPERSED = ['echalote'];

	private static ?array $sourceDecor = NULL;

	private static ?\Collection $cStructureCultivating = NULL;

	/**
	 * Sert la source de la communauté du décor à `CompositionLib::getSource()`, à appeler en tête de
	 * `setUp()`. La source se lit dans les tables de l'agrégé de la base commune, que les projections de
	 * la nuit publient sur tout le parc : vides sur une base installée, elles ne disent aucune espèce
	 * disponible, et la règle ne compose rien. Une source lue sur la dev change à chaque rechargement, et
	 * la monter par les Lib demanderait dix structures cultivées par espèce et les projections de la
	 * nuit. Elle se pose donc dans la mémoire de `getSource()`, dans la forme que `readSource()` rend,
	 * depuis `SOURCE` : les espèces et les unités du référentiel partagé, lues par leur `fqn`.
	 */
	public static function useSource(array $quantitiesOther = []): void {

		$source = self::getSourceDecor();

		// Une seconde unité que la communauté compte pour une espèce, `fqn => [unité, quantité, minimum]` : le
		// cas d'une médiane relevée dans une autre unité que celle du panier, que `SOURCE` ne pose pas.
		if($quantitiesOther !== []) {

			$cPlant = \reference\Plant::model()
				->select(['id', 'fqn'])
				->whereFqn('IN', array_keys($quantitiesOther))
				->getCollection(index: 'fqn');

			$units = array_column($source['offered'], 'unit', 'fqn');

			foreach($quantitiesOther as $fqn => [$unitFqn, $quantity, $minimum]) {
				$source['quantities'][$cPlant[$fqn]['id']][$units[$unitFqn]] = ['quantity' => $quantity, 'minimum' => $minimum, 'contributors' => self::SOURCE_CONTRIBUTORS];
			}

		}

		new \ReflectionProperty(CompositionLib::class, 'source')->setValue(NULL, $source);

	}

	/**
	 * Sème le calendrier type depuis le fichier figé quand la table n'en sert aucune ligne, à appeler
	 * dans la transaction du cas, qui l'efface. C'est le geste de `aggregate/configure/calendarSeed`,
	 * le seul qui écrive le calendrier hors de la machine qui l'a calculé : une base installée ne l'a
	 * pas joué, et la dev, qui l'a joué, n'est pas touchée.
	 */
	public static function useCalendar(): void {

		if(\aggregate\CalendarLib::getPlantIds() !== []) {
			return;
		}

		$counts = \aggregate\CalendarLib::seed(\aggregate\CalendarLib::getFrozen());

		if($counts['missing'] !== []) {
			throw new \Exception('calendrier figé non semé, espèces absentes du référentiel partagé : '.implode(', ', $counts['missing']));
		}

	}

	/**
	 * Un panier partagé par chacun des `SLOT_STRUCTURES_MIN` contributeurs, de 12 € à 30 €, avec une
	 * ligne de carotte au kilo, écrits dans les tables de l'agrégé : ce que lit un cas qui passe par
	 * l'agrégé lui-même et non par `useSource()`, le prix médian d'un panier
	 * (`aggregate\CompositionSourceLib::getBasketPriceMedian()`) ou la source relue sans sa mémoire.
	 * À appeler dans la transaction du cas, qui les efface. Les contributeurs sont des numéros que
	 * l'agrégé anonyme ne relie à aucune structure. Sans `build()` : l'agrégé ne s'écrit que par ses
	 * projections, qui ne construisent rien, et ces lignes sont celles qu'une projection écrirait.
	 */
	public static function seedBaskets(): void {

		$ePlant = \reference\Plant::model()
			->select(['id'])
			->whereFqn('carotte')
			->get();

		$eUnit = \product\Unit::model()
			->select(['id'])
			->whereStructure(NULL)
			->whereFqn('kg')
			->get();

		for($contributor = 1; $contributor <= \aggregate\CultivationSetting::SLOT_STRUCTURES_MIN; $contributor++) {

			$eComposition = new \aggregate\Composition([
				'contributor' => $contributor,
				'composedProduct' => $contributor,
				'year' => 2026,
				'week' => 20,
				'altitude' => NULL,
				'value' => (float)(10 + 2 * $contributor),
				'lines' => 1,
				'online' => TRUE,
			]);

			\aggregate\CompositionLib::create($eComposition);

			\aggregate\CompositionItemLib::create(new \aggregate\CompositionItem([
				'composition' => $eComposition,
				'plant' => $ePlant,
				'quantity' => 1.0,
				'unit' => $eUnit,
				'online' => TRUE,
			]));

		}

	}

	public static function getSourceDecor(): array {

		if(self::$sourceDecor !== NULL) {
			return self::$sourceDecor;
		}

		$cPlant = \reference\Plant::model()
			->select(['id', 'name', 'organ', 'fqn'])
			->whereFqn('IN', array_keys(self::SOURCE))
			->getCollection(index: 'fqn');

		$cUnit = \product\Unit::model()
			->select(['id', 'fqn', 'type'])
			->whereStructure(NULL)
			->whereFqn('IN', array_merge(['kg'], array_keys(CompositionLib::WEIGHED)))
			->getCollection(index: 'fqn');

		$availability = [];
		$units = [];
		$quantities = [];
		$prices = [];
		$frequency = ['byWeek' => [], 'byYear' => []];
		$seasons = [];
		$organs = [];
		$cabbages = [];
		$weights = [];

		foreach(self::SOURCE as $fqn => [$unitFqn, $quantity, $minimum, $ranges, $price, $share]) {

			if($cPlant->offsetExists($fqn) === FALSE) {
				continue;
			}

			$ePlant = $cPlant[$fqn];
			$plantId = $ePlant['id'];

			$organs[$plantId] = $ePlant['organ'];

			if(mb_stripos($ePlant['name'], CompositionLib::CABBAGE) !== FALSE) {
				$cabbages[$plantId] = TRUE;
			}

			$weeks = [];

			foreach($ranges as [$from, $to]) {
				$weeks = array_merge($weeks, range($from, $to));
			}

			// La part d'une semaine monte vers le milieu de chaque plage récoltée, de la moitié à une fois et
			// demie la part de l'année, comme une pleine saison, et s'écarte d'une semaine à l'autre d'au plus
			// 60 %, d'un écart que l'espèce et la semaine fixent : des parts lisses feraient revenir chaque
			// espèce à intervalle régulier, une période qu'un relevé réel ne porte pas
			// (`CompositionRuleTest::testNoPeriod()`).
			foreach($ranges as [$from, $to]) {

				foreach(range($from, $to) as $week) {

					$season = 0.5 + sin(M_PI * ($week - $from + 0.5) / ($to - $from + 1));
					$noise = 0.4 + 1.2 * (crc32($fqn.'-'.$week) % 1000) / 1000;

					$availability[$week][$plantId] = self::SOURCE_CONTRIBUTORS;
					$frequency['byWeek'][$week][$plantId] = round($share * $season * $noise, 4);

				}

			}

			$frequency['byYear'][$plantId] = $share;

			if($weeks !== []) {
				$seasons[$plantId] = array_values(array_unique(array_map(fn(int $week) => CompositionLib::getMonth(2026, $week), $weeks)));
			}

			if($unitFqn === NULL) {
				continue;
			}

			$eUnit = $cUnit[$unitFqn];

			$quantities[$plantId][$eUnit['id']] = ['quantity' => $quantity, 'minimum' => $minimum, 'contributors' => self::SOURCE_CONTRIBUTORS];

			$units[$plantId] = [
				'unit' => $eUnit['id'],
				'quantity' => $quantity,
				'minimum' => $minimum,
				'community' => NULL,
				'fqn' => $unitFqn,
				'step' => CompositionLib::getUnitStep($eUnit['type']),
			];

			if(isset(ToolboxSetting::COMPOSITION_WEIGHTS[$fqn])) {
				$weights[$plantId] = ToolboxSetting::COMPOSITION_WEIGHTS[$fqn];
			}

			if($price !== NULL) {

				[$low, $high] = in_array($fqn, self::SOURCE_DISPERSED, TRUE) ? [0.5, 2.0] : [0.8, 1.25];

				// Une espèce sans semaine récoltée, une herbe en botte, a son prix toute l'année.
				foreach(($weeks === []) ? range(1, 52) : $weeks as $week) {
					$prices[$week][$plantId][$eUnit['id']] = ['contributors' => self::SOURCE_CONTRIBUTORS, 'median' => $price, 'low' => round($price * $low, 2), 'high' => round($price * $high, 2)];
				}

			}

		}

		ksort($availability);
		ksort($prices);

		$offered = [];

		foreach($cUnit as $eUnit) {
			$offered[$eUnit['id']] = ['unit' => $eUnit['id'], 'fqn' => $eUnit['fqn'], 'step' => CompositionLib::getUnitStep($eUnit['type'])];
		}

		uasort($offered, fn(array $offered1, array $offered2) => strcmp($offered1['fqn'], $offered2['fqn']));

		return self::$sourceDecor = [
			'availability' => $availability,
			'seasons' => $seasons,
			'units' => $units,
			'quantities' => $quantities,
			'offered' => $offered,
			'prices' => $prices,
			'frequency' => $frequency,
			'organs' => $organs,
			'cabbages' => $cabbages,
			'weights' => $weights,
			'priced' => [],
			'plants' => [],
			'speciesBare' => [],
		];

	}

	/**
	 * Ouvre la base de F1, à appeler en tête de `setUp()`. La boite à outils vit dans la base d'une
	 * structure : la transaction d'un cas ne se pose qu'une fois une base ouverte, et le cas ouvre
	 * ensuite celle de la structure qu'il lit, sur le même serveur. La migration de la dev l'a déjà
	 * mise à jour, et une migration ne jouerait pas dans la transaction du cas.
	 */
	public static function open(): void {
		\structure\StructureLib::connectDatabase(\structure\StructureLib::getById(\structure\FixtureLib::F1), migrate: FALSE);
	}

	/**
	 * F1, vide quand elle a un plan de paniers, pour `$season` ou pour toute saison quand il vaut NULL.
	 */
	public static function getStructureWithoutPlan(?int $season = NULL): \structure\Structure {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if(self::hasPlan($eStructure, $season)) {
			return new \structure\Structure();
		}

		return $eStructure;

	}

	/**
	 * Un administrateur en activité de F1, avec `user` et `structure`, vide quand F1 a un plan de
	 * paniers, pour `$season` ou pour toute saison quand il vaut NULL.
	 */
	public static function getManagerWithoutPlan(?int $season = NULL): \structure\Member {

		if(self::hasPlan(\structure\StructureLib::getById(\structure\FixtureLib::F1), $season)) {
			return new \structure\Member();
		}

		return \structure\Member::model()
			->select(['user' => new \Sql('m1.user', 'element'), 'structure' => new \Sql('m1.structure', 'element')])
			->join(\structure\Role::model(), 'm1.role = m2.id')
			->where('m1.structure', \structure\FixtureLib::F1)
			->where('m2.admin', TRUE)
			->where('m1.status', \structure\Member::IN)
			->where('m1.structureStatus', \structure\Member::ACTIVE)
			->sort(['m1.user' => SORT_ASC])
			->get();

	}

	/**
	 * La première structure de `$structureIds`, dans leur ordre, qui n'a aucun plan de paniers, vide
	 * quand toutes en ont un. Les candidates viennent classées de la base commune, et chacune s'éprouve
	 * dans sa base.
	 *
	 * @param int[] $structureIds
	 */
	public static function getFirstWithoutPlan(array $structureIds): \structure\Structure {

		foreach($structureIds as $structureId) {

			$eStructure = \structure\StructureLib::getById($structureId);

			if(self::hasPlan($eStructure) === FALSE) {
				return $eStructure;
			}

		}

		return new \structure\Structure();

	}

	/**
	 * La structure a-t-elle un plan de paniers, pour `$season` ou pour toute saison quand il vaut NULL.
	 */
	public static function hasPlan(\structure\Structure $eStructure, ?int $season = NULL): bool {

		return \structure\StructureLib::runByStructures(new \Collection([$eStructure]), fn() => CompositionPlan::model()
			->whereStructure($eStructure)
			->whereSeason($season, if: $season !== NULL)
			->exists())[$eStructure['id']];

	}

	/**
	 * La structure a-t-elle une culture, pour `$season` ou pour toute saison quand il vaut NULL.
	 */
	public static function hasCultivation(\structure\Structure $eStructure, ?int $season = NULL): bool {

		return \structure\StructureLib::runByStructures(new \Collection([$eStructure]), fn() => \series\Cultivation::model()
			->whereStructure($eStructure)
			->whereSeason($season, if: $season !== NULL)
			->exists())[$eStructure['id']];

	}

	/**
	 * F1 cultivée, dans la transaction du cas : en 2026, ses espèces qui renvoient à celles que le départ
	 * propose, sauf les `UNCULTIVATED` dernières, que le départ décoche donc ; en 2025, la moitié d'entre elles, pour
	 * que le menu du départ porte une autre saison. La ferme du décor n'a aucune culture, et une culture
	 * empruntée à une autre structure de la dev disparaît avec elle. Ne sème rien quand F1 cultive déjà, ce
	 * qu'un cas qui la demande deux fois retrouve. Rend F1, sa base connectée, vide quand elle a un plan de
	 * paniers ou ne porte pas assez d'espèces proposables pour en décocher.
	 */
	public static function getStructureCultivated(): \structure\Structure {

		$eStructure = self::getStructureWithoutPlan();

		if($eStructure->empty()) {
			return $eStructure;
		}

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		if(self::hasCultivation($eStructure)) {
			return $eStructure;
		}

		// Les espèces du départ sont celles du référentiel : F1 cultive ses propres espèces qui y renvoient,
		// hors des `UNCULTIVATED` dernières.
		$proposable = CompositionPlanLib::getForStart($eStructure, 2026)['cCompositionSpecies']->getKeys();

		if(count($proposable) <= self::UNCULTIVATED * 2) {
			return new \structure\Structure();
		}

		$cPlant = \plant\Plant::model()
			->select(['id', 'name'])
			->whereStructure($eStructure)
			->whereReference('IN', array_slice($proposable, 0, count($proposable) - self::UNCULTIVATED))
			->sort(['id' => SORT_ASC])
			->getCollection();

		if($cPlant->count() <= self::UNCULTIVATED) {
			return new \structure\Structure();
		}

		self::createSeries($eStructure, 2026, $cPlant);
		self::createSeries($eStructure, 2025, $cPlant->slice(0, intdiv($cPlant->count(), 2)));

		return $eStructure;

	}

	/**
	 * Une série de la saison, une culture par espèce, dans la transaction du cas. Sans `build()` : l'écran
	 * ne crée une série qu'avec son itinéraire (`SeriesLib::prepareCreate()`), et les cas ne lisent que
	 * l'espèce, la saison, le rendement et les semaines de récolte prévus de chaque culture, et la
	 * surface prévue de la série. `Series.createdBy` est
	 * un `SPECIAL(user)` non nul : la série s'écrit sous le compte qui monte le décor.
	 */
	public static function createSeries(\structure\Structure $eStructure, int $season, \Collection $cPlant): \series\Series {

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR, \user\User::getSelection()));

		try {

			$eSeries = new \series\Series([
				'structure' => $eStructure,
				'sequence' => new \sequence\Sequence(),
				'name' => 'Série du décor '.$season,
				'cycle' => \series\Series::ANNUAL,
				'use' => \series\Series::BLOCK,
				'mode' => \series\Series::OPEN_FIELD,
				'season' => $season,
				'plants' => $cPlant->count(),
				'areaTarget' => 100,
				'perennialFirst' => new \series\Series(),
				'duplicateOf' => new \series\Series(),
			]);

			\series\SeriesLib::create($eSeries);

			$weeks = [$season.'-W27', $season.'-W28', $season.'-W29'];

			foreach($cPlant as $ePlant) {

				\series\CultivationLib::create(new \series\Cultivation([
					'structure' => $eStructure,
					'season' => $season,
					'series' => $eSeries,
					'sequence' => new \sequence\Sequence(),
					'crop' => new \sequence\Crop(),
					'plant' => $ePlant,
					'distance' => \series\Cultivation::SPACING,
					'rows' => NULL,
					'rowSpacing' => NULL,
					'plantSpacing' => NULL,
					'density' => NULL,
					'varietiesUnit' => \series\Cultivation::PERCENT,
					'varietiesTool' => new \work\Tool(),
					'mainUnit' => \series\Cultivation::KG,
					'harvestPeriodExpected' => \series\Cultivation::WEEK,
					'yieldExpected' => 2.0,
					'harvestWeeksExpected' => $weeks,
					'harvestMonthsExpected' => \util\DateLib::convertWeeksToMonths($weeks),
					'cSlice' => new \Collection(),
				]));

			}

		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

		return $eSeries;

	}

	/**
	 * Les structures qui cultivent et ont une base, dans l'ordre de leur id. Une culture se lit dans la base
	 * de sa structure, et la base commune dit seulement qui porte des cultures
	 * (`structureFeature.hasCultivations`). La dev n'a la base que d'une partie d'entre elles. La liste ne
	 * dépend d'aucune structure connectée et ne change pas pendant une passe : elle se lit une fois.
	 */
	public static function getStructuresCultivating(): \Collection {

		self::$cStructureCultivating ??= \structure\Feature::model()
			->select('structure')
			->whereHasCultivations(TRUE)
			->sort(['structure' => SORT_ASC])
			->getColumn('structure')
			->find(fn(\structure\Structure $eStructure) => \data\SchemaLib::hasDatabase(\structure\StructureSetting::getDatabaseName($eStructure)));

		return self::$cStructureCultivating;

	}

	/**
	 * Les identifiants des structures de `getStructuresCultivating()` pour lesquelles `$count`, appelé dans
	 * leur base, rend plus que zéro, de la plus grande valeur à la plus petite, dans l'ordre des id à égalité.
	 *
	 * @return int[]
	 */
	public static function rankStructures(\Closure $count): array {

		$counts = array_filter(\structure\StructureLib::runByStructures(self::getStructuresCultivating(), $count));

		$structureIds = array_keys($counts);

		usort($structureIds, fn(int $structureA, int $structureB) => [$counts[$structureB], $structureA] <=> [$counts[$structureA], $structureB]);

		return $structureIds;

	}

}
?>
