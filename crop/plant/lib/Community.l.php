<?php
namespace plant;

/**
 * Ce que la bibliothèque de cultures sert autour du plan agrégé : l'espèce ouverte
 * et le référentiel du sélecteur.
 *
 * Le plan de culture agrégé lui-même, sa projection nocturne et ses réglages vivent
 * dans le package `aggregate` (CultivationCropPlanLib, CultivationProjectionLib,
 * CultivationSetting) : ce sont des données agrégées entre structures, que d'autres
 * lecteurs que cette page ont vocation à lire.
 */
class CommunityLib {

	private static array $placeByStructure = [];

	/**
	 * L'espèce de référence, celle qui n'appartient à aucune structure.
	 *
	 * Chaque structure possède sa propre ligne espèce et toutes celles qui partagent
	 * un fqn décrivent la même plante ; c'est le fqn qui sert de pivot pour agréger.
	 */
	public static function getPlantByFqn(string $fqn): \reference\Plant {

		return \reference\Plant::model()
			->select(\reference\Plant::getSelection())
			->where('fqn', $fqn)
			->get();

	}

	/**
	 * L'espèce que nomme l'adresse, si la bibliothèque la sert (`getPlantReference()`), vide sinon : le nom vient de
	 * l'URL et sert de pivot à toutes les requêtes de la page. La page de www et celle de la communauté redirigent sur
	 * le vide.
	 */
	public static function getPlantServed(?string $fqn): \reference\Plant {

		if(in_array($fqn, self::getPlantReference()->getColumn('fqn'), TRUE) === FALSE) {
			return new \reference\Plant();
		}

		return self::getPlantByFqn($fqn);

	}

	/**
	 * La variété que nomme l'adresse, vide si elle n'existe pas ou si son espèce n'est pas servie.
	 */
	public static function getVarietyReference(int $reference): \reference\PlantVariety {

		$ePlantVariety = \reference\PlantVarietyLib::getById($reference, ['id', 'name', 'plant' => ['fqn']]);

		if(
			$ePlantVariety->empty() or
			in_array($ePlantVariety['plant']['fqn'], self::getPlantReference()->getColumn('fqn'), TRUE) === FALSE
		) {
			return new \reference\PlantVariety();
		}

		return $ePlantVariety;

	}

	/**
	 * Les filtres de la page d'une espèce, avec ceux de l'arrivée, qu'elle garde pour y revenir. Le mois et la bascule
	 * n'entrent pas dans `getFilters()`, que la création depuis un créneau appelle avec son propre `month`.
	 */
	public static function getCropPlanFilters(\structure\Structure $eStructure, \reference\Plant $ePlant, array $input): array {

		return self::getFilters($eStructure, $ePlant, $input) + CommunityHomeLib::getFilters($input, $eStructure->conf(\map\Configuration::class));

	}

	/**
	 * Le tri des variétés de la page d'une espèce, comme `CommunityHomeLib::getSearch()` pour l'arrivée : sans lui,
	 * `CultivationCropPlanLib::sortVarietyList()` ne sait pas ranger.
	 */
	public static function getVarietySearch(?string $sort): \Search {

		return new \Search(sort: $sort)->validateSort(['structures', 'name'], 'structures-');

	}

	/**
	 * Ce que montre la page d'une espèce à une structure qui consent, sans « Créer une série » : la page de www l'ajoute
	 * par `prepareSlotsCreate()`, la communauté n'écrit pas de série. Le droit sur la structure et son consentement
	 * restent à la charge de l'appelant. Rend les filtres complétés de la largeur et du repli du climat.
	 */
	public static function getCropPlanPage(\reference\Plant $ePlant, array $filters, \Search $varietySearch): array {

		$cropPlan = \aggregate\CultivationCropPlanLib::getCropPlan($ePlant, $filters, $filters['bedWidth']);

		// La largeur voyage avec les filtres pour la même raison que la vue : changer de
		// mode ou d'espèce ne doit pas refermer le groupe de conduites ouvert. Elle ne
		// filtre rien. Les liens portent la largeur résolue, pas celle demandée : sans
		// elle, une structure sans réglage verrait la plus pratiquée recalculée sur un
		// autre échantillon à chaque changement de mode, et changerait de largeur.
		$filters['bedWidth'] = $cropPlan['conducts']['bedWidth'];
		$filters['climateFallback'] = $cropPlan['climateFallback'];

		$cropPlan['ePlantCreate'] = new Plant();

		$cropPlan['seedlingShown'] = \user\ConnectionLib::getOnline()['viewCommunitySeedling'];

		$cropPlan['hasCurves'] = ($cropPlan['series']['implantation']['total'] > 0 or $cropPlan['series']['harvest']['total'] > 0);

		$cropPlan['tabDefault'] = self::getTabDefault($cropPlan, $filters['view']);

		$cropPlan['arrival'] = self::getArrival($cropPlan, $filters);

		$cropPlan['varietyRatings'] = PlantSetting::COMMUNITY_RATINGS_SHOWN ?
			VarietyLib::getRatingByReferences(array_column($cropPlan['varietyList']['rows'], 'id')) :
			[];

		$cropPlan['varietySearch'] = $varietySearch;
		$cropPlan['varietyList']['rows'] = \aggregate\CultivationCropPlanLib::sortVarietyList($cropPlan['varietyList']['rows'], $varietySearch);

		return [
			'filters' => $filters,
			'cropPlan' => $cropPlan
		];

	}

	/**
	 * L'espèce du référentiel que la bibliothèque sert pour une espèce de la structure, vide quand la copie ne vient pas
	 * du référentiel ou que la bibliothèque n'en dit rien (une pérenne, une espèce qui n'est pas un légume). La copie se
	 * relie au référentiel par sa colonne `reference`, comme `getPlantReferenceOpened()`.
	 */
	public static function getPlantServedByStructure(Plant $ePlantStructure): \reference\Plant {

		if($ePlantStructure['reference']->empty()) {
			return new \reference\Plant();
		}

		$ePlantServed = self::getPlantReference()->find(fn(\reference\Plant $ePlant) => $ePlant->is($ePlantStructure['reference']))->first();

		// La liste des espèces servies ne porte que id, name et fqn : l'espèce se relit entière, comme la page la lit
		// par `getPlantServed()`, pour que le plan se calcule sur la même fiche
		return ($ePlantServed === NULL) ? new \reference\Plant() : self::getPlantByFqn($ePlantServed['fqn']);

	}

	/**
	 * Ce que la vue simplifiée de la page d'une espèce montre, pour la route de l'API `plant/{id}/community` que lit
	 * l'assistant IA : les créneaux du calendrier, les variétés de chaque créneau, les conduites et l'échantillon. Le
	 * calcul est celui de `getCropPlanPage()`, sous les mêmes seuils, sans ce que la page ajoute pour l'écran (création
	 * d'une série, avis, tri, semis caché du compte connecté). Le droit sur la structure et son consentement restent à
	 * la charge de l'appelant.
	 *
	 * Le résultat est une liste blanche : aucune courbe, aucun créneau par semaine, aucune liste des variétés de
	 * l'espèce, rien qui désigne une structure. Une semaine s'y écrit dans le calendrier (1 à 52) et se lit par rapport à
	 * l'implantation (startWeek) : un semis en pépinière plus tard dans l'année tombe l'année d'avant, une semaine de
	 * récolte plus tôt, l'année d'après.
	 *
	 * @param array{mode: ?string, climate: ?string, altitude: ?string, action: ?string, bedWidth: ?int} $input Les filtres de la page, déjà validés.
	 */
	public static function getCropPlanForApi(\structure\Structure $eStructure, \reference\Plant $ePlant, array $input): array {

		$filters = self::getCropPlanFilters($eStructure, $ePlant, $input);

		$cropPlan = \aggregate\CultivationCropPlanLib::getCropPlan($ePlant, $filters, $filters['bedWidth']);

		$week = fn(?int $index) => ($index === NULL) ? NULL : \aggregate\CultivationCropPlanLib::getCalendarWeek($index);

		$slots = [];

		foreach($cropPlan['calendar']['slots'] ?? [] as $slot) {

			$slots[] = [
				'month' => $slot['month'],
				'structures' => $slot['structures'],
				'greenhouse' => $slot['greenhouse'],
				'seedlingWeek' => $week($slot['medianSeedling']),
				'startWeek' => $slot['medianStart'],
				'harvestFromWeek' => $week($slot['medianHarvestFrom']),
				'harvestToWeek' => $week($slot['medianHarvestTo']),
				'delay' => $slot['delay'],
				'varieties' => array_map(fn(array $variety) => [
					'id' => $variety['id'],
					'name' => $variety['name'],
					'structures' => $variety['structures'],
				], $slot['varieties']),
			];

		}

		$modes = [];

		// Le résumé porte chaque mode qui a des conduites, y compris sous toutes les largeurs (BED_WIDTH_ALL), où
		// CultivationConductLib ne rend aucune conduite détaillée : ses moyennes sortent alors sans `top`.
		foreach($cropPlan['conducts']['summary'] as $mode => $summary) {

			$modes[$mode] = [
				'top' => array_map(fn(array $conduct) => [
					'bedWidth' => $conduct['bedWidth'],
					'rows' => $conduct['rows'],
					'plantSpacing' => $conduct['plantSpacing'],
					'structures' => $conduct['structures'],
					'density' => $conduct['density'],
					'yieldExpected' => $conduct['yieldExpected'],
				], $cropPlan['conducts']['modes'][$mode]['top'] ?? []),
				'density' => $summary['density'],
				'yieldExpected' => $summary['yieldExpected'],
			];

		}

		return [
			'filters' => [
				'action' => $cropPlan['action'],
				'mode' => $filters['mode'],
				'climate' => $cropPlan['climateFallback'] ? NULL : $filters['climate'],
				'climateFallback' => $cropPlan['climateFallback'],
				'altitude' => $filters['altitude'],
				'bedWidth' => $cropPlan['conducts']['bedWidth'],
			],
			'structures' => $cropPlan['structures'],
			'cultivations' => $cropPlan['cultivations'],
			'slots' => $slots,
			'conducts' => [
				'yieldUnit' => $cropPlan['conducts']['yieldUnit'],
				'modes' => $modes,
			],
		];

	}

	/**
	 * Le mois du calendrier que la page choisit en arrivant d'un mois de l'accueil, NULL pour laisser la page choisir le
	 * mois que suivent le plus de fermes. Un mois d'implantation se choisit lui-même s'il a son créneau. Un mois de récolte
	 * n'est pas celui d'un créneau : la page choisit le créneau dont les cultures récoltent le plus de fois dans ses
	 * semaines, sur les courbes de récolte que le plan porte déjà, et aucun quand aucun ne récolte ce mois-là.
	 */
	protected static function getArrival(array $cropPlan, array $filters): ?int {

		if($filters['month'] === NULL or $cropPlan['calendar'] === NULL) {
			return NULL;
		}

		$months = array_column($cropPlan['calendar']['slots'], 'month');

		if($filters['harvest'] !== 1) {
			return in_array($filters['month'], $months, TRUE) ? $filters['month'] : NULL;
		}

		$weeks = array_flip(\aggregate\CultivationProjectionLib::getWeeksByMonth()[$filters['month']]);

		$arrival = NULL;
		$harvestsPeak = 0;

		foreach($cropPlan['slots'] as $slot) {

			$harvests = array_sum(array_intersect_key($slot['curves']['harvest']['counts'], $weeks));

			// À égalité, le créneau le plus tôt dans l'année, comme l'ordre des créneaux
			if(in_array($slot['month'], $months, TRUE) and $harvests > $harvestsPeak) {
				$arrival = $slot['month'];
				$harvestsPeak = $harvests;
			}

		}

		return $arrival;

	}

	/**
	 * La fiche d'une variété à une structure qui consent, sans « Créer une série », comme la page de l'espèce. Les avis
	 * ne dépendent d'aucun filtre et portent leur propre seuil : ils restent sous celui de la fiche.
	 */
	public static function getVarietySheet(\structure\Structure $eStructure, \reference\Plant $ePlant, \reference\PlantVariety $ePlantVariety, array $filters): array {

		$bedWidthStructure = $eStructure->conf(\map\Configuration::class)['defaultBedWidth'];

		$sheet = \aggregate\CultivationCropPlanLib::getVarietySheet($ePlant, $ePlantVariety, $filters, $bedWidthStructure);

		if($sheet['shown']) {
			$sheet['ePlantCreate'] = new Plant();
		}

		return [
			'sheet' => $sheet,
			'rating' => PlantSetting::COMMUNITY_RATINGS_SHOWN ?
				VarietyRatingLib::getCommunityByReference($ePlantVariety) :
				['overall' => NULL, 'criteria' => []]
		];

	}

	/**
	 * Ce que l'accueil et la page d'une espèce lisent pareil : l'échantillon (altitude, climat, mode), et
	 * l'implantation et le tri de l'accueil, que la page d'une espèce garde sans les lire pour y revenir.
	 */
	public static function getHomeFilters(\structure\Structure $eStructure, array $input): array {

		$mode = var_filter($input['mode'] ?? NULL, 'string', NULL);
		$climate = var_filter($input['climate'] ?? NULL, 'string', '');
		$altitude = var_filter($input['altitude'] ?? NULL, 'string', '');
		$actionHome = var_filter($input['actionHome'] ?? NULL, 'string', NULL);

		return [
			// Le palier d'altitude restreint l'échantillon aux structures qui cultivent
			// à la même hauteur : c'est un filtre sur la ferme, pas sur la culture.
			'altitude' => array_key_exists($altitude, \aggregate\CultivationSetting::ALTITUDES) ? $altitude : NULL,
			// `climate` est celui qu'on regarde, NULL pour tous, et `climateRequested` ce que l'adresse demande.
			// Le climat que la personne a retenu ouvre la page, et un autre choix au filtre ne vaut que pour l'adresse.
			'climate' => in_array($climate, \aggregate\CultivationSetting::CLIMATES, TRUE) ?
				$climate :
				($climate === PlantSetting::COMMUNITY_CLIMATE_ALL ? NULL : $eStructure->getView('viewCommunityClimate')),
			'climateRequested' => in_array($climate, [PlantSetting::COMMUNITY_CLIMATE_ALL, ...\aggregate\CultivationSetting::CLIMATES], TRUE) ? $climate : NULL,
			'mode' => in_array($mode, [\series\Series::GREENHOUSE, \series\Series::OPEN_FIELD]) ? $mode : NULL,
			'actionHome' => in_array($actionHome, [\series\Cultivation::PLANTING, \series\Cultivation::SOWING], TRUE) ? $actionHome : NULL,
			'sortHome' => CommunityHomeLib::getSortHome(CommunityHomeLib::getSearch(var_filter($input['sortHome'] ?? NULL, '?string'))),
		];

	}

	/**
	 * Les durées estimées d'une espèce de la structure dans son lieu
	 * (\aggregate\CultivationCropPlanLib::getDurations()), vides quand la bibliothèque lui est fermée.
	 * Le mode de culture est celui de la série qu'on prépare, NULL pour les deux, et l'origine du plant
	 * celle de sa culture plantée.
	 */
	public static function getDurations(\structure\Structure $eStructure, Plant $ePlantStructure, string $action, ?string $mode, ?string $seedling = NULL): array {

		$ePlantReference = self::getPlantReferenceOpened($eStructure, $ePlantStructure);

		if($ePlantReference->empty()) {
			return [];
		}

		return \aggregate\CultivationCropPlanLib::getDurations($ePlantReference, $action, self::getPlace($eStructure, $mode), $seedling);

	}

	/**
	 * Ce que la frise du formulaire de série lit pour compter ses dates : l'historique de la structure,
	 * puis les durées de chaque lieu que le menu Source propose, le lieu de la structure, chaque palier
	 * d'altitude, chaque climat et toutes les fermes. Le lieu de la structure se replie comme à la
	 * création (getDurations()), les autres non : une option choisie dit d'où viennent les durées. Chaque
	 * lieu porte aussi la saison de ses mois d'implantation, que la frise dessine au-dessus du rail
	 * (CultivationCropPlanLib::getSeasons()) : rien sous SLOT_STRUCTURES_MIN fermes, un seul état au-dessus.
	 *
	 * L'historique est celui de la structure et se lit même quand la bibliothèque lui est fermée ; les
	 * lieux et leurs saisons ne se lisent que sur l'espèce de référence que la porte ouvre, jamais sur une entrée.
	 *
	 * @return array{history: list<array>, places: array<string, array<int, array{0: ?int, 1: ?int, 2: ?int, 3: int, 4: int}>>, seasons: array<string, list<?string>>, place: array{climate?: ?string, altitude?: ?string}}
	 */
	public static function getDurationsBySources(\structure\Structure $eStructure, Plant $ePlantStructure, \series\Series $eSeries, string $seedling): array {

		$eSeries->expects(['mode']);

		$ePlantReference = self::getPlantReferenceOpened($eStructure, $ePlantStructure);

		[$action, $seedlingPlanted] = match($seedling) {
			\series\Cultivation::SOWING => [\series\Cultivation::SOWING, NULL],
			\series\Cultivation::YOUNG_PLANT, \series\Cultivation::YOUNG_PLANT_BOUGHT => [\series\Cultivation::PLANTING, $seedling],
		};

		$history = \aggregate\CultivationCropPlanLib::getStructureHistory($eStructure, $ePlantStructure, $action, $seedlingPlanted, $eSeries);

		if($ePlantReference->empty()) {
			return ['history' => $history, 'places' => [], 'seasons' => [], 'place' => []];
		}

		// Une série mixte lit les cultures des deux modes
		$mode = ($eSeries['mode'] === \series\Series::MIX) ? NULL : $eSeries['mode'];

		$place = self::getPlace($eStructure, $mode);

		$places = [
			'place' => ['climate' => $place['climate'], 'altitude' => $place['altitude'], 'strict' => FALSE],
		];

		foreach(array_keys(\aggregate\CultivationSetting::ALTITUDES) as $altitude) {
			$places['altitude:'.$altitude] = ['climate' => NULL, 'altitude' => $altitude, 'strict' => TRUE];
		}

		foreach(\aggregate\CultivationSetting::CLIMATES as $climate) {
			$places['climate:'.$climate] = ['climate' => $climate, 'altitude' => NULL, 'strict' => TRUE];
		}

		$places['all'] = ['climate' => NULL, 'altitude' => NULL, 'strict' => TRUE];

		$byPlaces = \aggregate\CultivationCropPlanLib::getDurationsAndSeasonsByPlaces($ePlantReference, $action, $mode, $seedlingPlanted, $places);

		// Une semaine tient en cinq nombres : la page en porte 52 par lieu.
		$compact = fn(array $week) => [$week['seedling'], $week['growth'], $week['harvest'], $week['structures']['seedling'], $week['structures']['harvest']];

		return [
			'history' => $history,
			'places' => array_map(fn(array $weeks) => array_map($compact, $weeks), $byPlaces['durations']),
			// La saison de chaque mois de janvier à décembre, au-dessus du rail : tous modes réunis, quel que soit celui de la série
			'seasons' => $byPlaces['seasons'],
			'place' => ['climate' => $place['climate'], 'altitude' => $place['altitude']],
		];

	}

	/**
	 * Le lieu d'une structure tel que la bibliothèque le filtre : son climat, déclaré ou déduit de sa
	 * position, et le palier de l'altitude de son système de production, NULL quand elle ne l'a pas
	 * renseignée.
	 *
	 * Le lieu se lit une fois par structure : le formulaire d'une série le demande pour chacune de ses
	 * productions.
	 *
	 * @return array{climate: ?string, altitude: ?string, mode: ?string}
	 */
	public static function getPlace(\structure\Structure $eStructure, ?string $mode): array {

		$place = self::$placeByStructure[$eStructure['id']] ??= self::readPlace($eStructure);

		return $place + ['mode' => $mode];

	}

	protected static function readPlace(\structure\Structure $eStructure): array {

		$eSystem = \structure\SystemLib::getByStructure($eStructure);

		return [
			'climate' => \aggregate\CalendarLib::getClimate($eStructure),
			'altitude' => \aggregate\CultivationCropPlanLib::getAltitude($eSystem->empty() ? NULL : $eSystem['altitude']),
		];

	}

	/**
	 * La copie d'une espèce du référentiel chez une structure, vide quand elle ne l'a pas.
	 */
	public static function getPlantByStructure(\structure\Structure $eStructure, \reference\Plant $ePlantReference): Plant {

		return Plant::model()
			->select(Plant::getSelection())
			->whereStructure($eStructure)
			->whereReference($ePlantReference)
			->get();

	}

	/**
	 * Les filtres de la bibliothèque, lus dans l'adresse. La page et la fiche d'une variété lisent les mêmes.
	 *
	 * `bedWidth` est la largeur demandée, à défaut celle que la structure a réglée pour ses séries : la
	 * question « comment les autres montent cette espèce » n'a d'intérêt que sur la planche qu'on monte
	 * soi-même. `getCropPlan()` la ramène à la largeur gérée la plus proche, et choisit la plus pratiquée
	 * quand il n'y en a aucune.
	 */
	public static function getFilters(\structure\Structure $eStructure, \reference\Plant $ePlant, array $input): array {

		$action = var_filter($input['action'] ?? NULL, 'string', NULL);
		$seasonCreate = var_filter($input['seasonCreate'] ?? NULL, '?int');

		$filtersHome = self::getHomeFilters($eStructure, $input);
		$climateViewed = $filtersHome['climate'];

		$dominantPlant = \aggregate\CultivationLib::getDominantByPlant($ePlant);

		// L'adresse nue ouvre la conduite que l'accueil donne à l'espèce sous le même échantillon, celle qui a le
		// plus de fermes, pour que la ligne de l'accueil et la page annoncent les mêmes chiffres. Une espèce que
		// le tableau du climat ne porte pas est en repli sur tous les climats, sous la même altitude et le même
		// mode (CommunityHomeLib::getHome()), et celle que l'accueil ne montre pas du tout prend l'itinéraire qui
		// a le plus de cultures.
		$dominant = \aggregate\CultivationMonthLib::get($climateViewed, $filtersHome['altitude'], $filtersHome['mode'])['dominants'][$ePlant['id']] ??
			\aggregate\CultivationMonthLib::get(NULL, $filtersHome['altitude'], $filtersHome['mode'])['dominants'][$ePlant['id']] ??
			$dominantPlant;

		// Plantation et semis direct ne se regardent jamais ensemble : ce sont deux
		// itinéraires, avec leurs créneaux et leurs variétés. La page en montre donc
		// toujours un seul, celui demandé ou à défaut celui que l'espèce pratique
		// majoritairement, une valeur en dur ouvrant la carotte sur ses 68 cultures
		// plantées plutôt que sur ses 4 943 semées.
		//
		// Sauf pour les espèces que les fermes mettent en terre sous l'une ou l'autre saisie
		// (PlantSetting::COMMUNITY_MERGED_PLANTS) : leur page lit les deux ensemble quoi que dise
		// l'adresse, `action` à NULL ne filtrant aucune saisie, et une série créée depuis l'un de
		// leurs créneaux se plante.
		$isMerged = in_array($ePlant['fqn'], PlantSetting::COMMUNITY_MERGED_PLANTS, TRUE);

		$actions = [\series\Cultivation::PLANTING, \series\Cultivation::SOWING];
		$actionRequested = ($isMerged === FALSE and in_array($action, $actions, TRUE)) ? $action : NULL;

		// Une ligne d'un mois de l'arrivée et la fiche d'une variété ouvrent une implantation que la personne n'a pas
		// choisie : elle voyage sous `actionShown`, et le jeton Implantation reste au repos.
		$actionShown = ($isMerged === FALSE and $actionRequested === NULL and in_array($input['actionShown'] ?? NULL, $actions, TRUE)) ? $input['actionShown'] : NULL;

		if($isMerged) {
			$action = \series\Cultivation::PLANTING;
		} else {
			$action = $actionRequested ?? $actionShown ?? $dominant['action'];
		}

		return $filtersHome + [
			'action' => $isMerged ? NULL : $action,
			// `action` est l'itinéraire qu'on regarde, `actionRequested` celui que l'adresse demande. Seul le second
			// voyage dans les liens de la page (`CommunityUi::urlCropPlan()`) : sans choix de la personne, l'itinéraire
			// ouvert suit l'échantillon quand un autre filtre change, et le jeton Implantation reste au repos.
			'actionRequested' => $actionRequested,
			// Celui qu'un lien a fait ouvrir sans que la personne le choisisse. Il voyage tant que l'échantillon ne change
			// pas, la fiche d'une variété et son retour compris (`CommunityUi::urlCropPlan()`).
			'actionShown' => $actionShown,
			// La plantation réunit plant autoproduit et plant acheté : le plant d'une série à créer est
			// le plus pratiqué de l'espèce, tous climats, la conduite d'un climat ne disant que son
			// itinéraire. Un semis direct n'a pas de plant.
			'seedlingCreate' => match($action) {
				\series\Cultivation::PLANTING => $dominantPlant['seedling'],
				\series\Cultivation::SOWING => NULL,
			},
			// Lire toutes les saisies n'écarte aucune culture : la page n'est pas réduite à l'itinéraire le moins pratiqué (`isNarrow`).
			'dominant' => $isMerged ? ['action' => NULL] + $dominant : $dominant,
			// Une vue ne change pas l'échantillon, seulement ce qu'on en montre : c'est un réglage de la personne.
			'view' => $eStructure->getView('viewCommunity'),
			// L'espèce voyage avec les filtres pour que cliquer sur un rayon ou un mode
			// ne renvoie pas à l'espèce par défaut.
			'plant' => $ePlant['fqn'],
			// La saison choisie sur « Ajouter une série » va jusqu'à la création. Une saison que la
			// structure n'a pas ouverte retombe sur celle que chaque créneau calcule.
			'seasonCreate' => $eStructure->conf(\map\Configuration::class)->checkSeason($seasonCreate) ? $seasonCreate : NULL,
			'tab' => in_array($input['tab'] ?? NULL, PlantSetting::COMMUNITY_TABS, TRUE) ? $input['tab'] : NULL,
			'bedWidth' => var_filter($input['bedWidth'] ?? NULL, '?int') ?? $eStructure->conf(\map\Configuration::class)['defaultBedWidth'],
		];

	}

	/**
	 * L'onglet qui a du contenu s'ouvre en premier (2026-09-21), les conduites quand le Calendrier est vide. La vue
	 * experte montre ses courbes sans créneau (décidé le 2026-11-06) ; la vue simplifiée n'a plus de courbes, et son
	 * calendrier un mois par créneau de l'espèce : sans créneau, il ne dit rien.
	 */
	public static function getTabDefault(array $cropPlan, string $view): string {

		$hasCalendar = match($view) {
			PlantSetting::COMMUNITY_VIEW_SIMPLE => ($cropPlan['calendar'] !== NULL and $cropPlan['calendar']['slots'] !== []),
			PlantSetting::COMMUNITY_VIEW_EXPERT => ($cropPlan['slots'] !== [] or $cropPlan['hasCurves']),
		};

		return $hasCalendar ? 'slots' : 'conducts';

	}

	/**
	 * Ouvre « Créer une série » sur les créneaux : la copie de l'espèce chez la structure, vide si
	 * la structure ne cultive pas ou que la copie manque ou est désactivée (CL-15), et la saison de chacun.
	 * Le calendrier de la vue simplifiée porte aussi le mode de chaque créneau (prepareSheetSlotsCreate()).
	 */
	public static function prepareSlotsCreate(\structure\Structure $eStructure, \reference\Plant $ePlantReference, array $cropPlan, ?int $seasonCreate): array {

		$cropPlan['ePlantCreate'] = self::getPlantCreate($eStructure, $ePlantReference);

		if($cropPlan['ePlantCreate']->notEmpty()) {

			foreach($cropPlan['slots'] as $key => $slot) {
				$cropPlan['slots'][$key]['season'] = $seasonCreate ?? self::getSeasonByWeek($eStructure, $slot['startWeek']['median']);
			}

			if($cropPlan['calendar'] !== NULL) {
				$cropPlan['calendar']['slots'] = self::prepareSheetSlotsCreate($eStructure, $cropPlan['calendar']['slots'], $seasonCreate);
				$cropPlan['calendar']['weeks'] = self::prepareSheetSlotsCreate($eStructure, $cropPlan['calendar']['weeks'], $seasonCreate);
			}

		}

		return $cropPlan;

	}

	/**
	 * Ouvre « Créer une série » sur les créneaux de la fiche d'une variété, comme sur ceux de l'espèce.
	 * La saison se calcule sur la semaine de la variété : c'est la date que la fiche montre.
	 */
	public static function prepareVarietySlotsCreate(\structure\Structure $eStructure, \reference\Plant $ePlantReference, array $sheet, ?int $seasonCreate): array {

		if($sheet['shown'] === FALSE) {
			return $sheet;
		}

		$sheet['ePlantCreate'] = self::getPlantCreate($eStructure, $ePlantReference);

		if($sheet['ePlantCreate']->notEmpty()) {
			$sheet['slots'] = self::prepareSheetSlotsCreate($eStructure, $sheet['slots'], $seasonCreate);
			$sheet['weeks'] = self::prepareSheetSlotsCreate($eStructure, $sheet['weeks'], $seasonCreate);
		}

		return $sheet;

	}

	/**
	 * Les créneaux d'une fiche, celle d'une variété ou le calendrier d'une espèce, par mois ou par semaine, prêts pour
	 * « Créer une série » : la saison se calcule sur la semaine du créneau, la date que la fiche montre, et le mode est celui que la série
	 * recevra (`\series\CultivationLib::getModeOfSlot()`), que le bloc de création dit avant le clic.
	 */
	protected static function prepareSheetSlotsCreate(\structure\Structure $eStructure, array $slots, ?int $seasonCreate): array {

		foreach($slots as $key => $slot) {
			$slots[$key]['season'] = $seasonCreate ?? self::getSeasonByWeek($eStructure, $slot['medianStart']);
			$slots[$key]['mode'] = \series\CultivationLib::getModeOfSlot($slot['modes']);
		}

		return $slots;

	}

	/**
	 * La copie de l'espèce où créer une série, vide si la structure ne cultive pas ou que la copie
	 * manque ou est désactivée (CL-15).
	 */
	protected static function getPlantCreate(\structure\Structure $eStructure, \reference\Plant $ePlantReference): Plant {

		// Les liens « Créer une série » de la bibliothèque n'existent que sur cette espèce, au droit de leur route
		if(
			$eStructure->acceptCultivation() === FALSE or
			new \series\Series(['structure' => $eStructure])->canCreate() === FALSE
		) {
			return new Plant();
		}

		$ePlantStructure = self::getPlantByStructure($eStructure, $ePlantReference);

		if($ePlantStructure->empty() or $ePlantStructure['status'] !== Plant::ACTIVE) {
			return new Plant();
		}

		return $ePlantStructure;

	}

	/**
	 * La saison où une semaine d'implantation tombe encore (CL-14) : celle en cours si la semaine
	 * n'est pas passée, sinon la suivante, sinon la plus proche que la structure a ouverte.
	 */
	public static function getSeasonByWeek(\structure\Structure $eStructure, int $index): int {

		$eConfiguration = $eStructure->conf(\map\Configuration::class);

		$year = \Clock::year();
		$week = \series\CultivationLib::getWeekOfSeason($year, $index);

		if($week < \Clock::week() and $eConfiguration->checkSeason($year + 1)) {
			return $year + 1;
		}

		return $eConfiguration->checkSeason($year) ? $year : $eConfiguration['seasonLast'];

	}

	/**
	 * Prépare le formulaire de création d'une série depuis un créneau de la bibliothèque, et rend ce
	 * créneau. Rien n'est cru de l'adresse, le créneau se relit sous les verrous de la page, et un
	 * verrou fermé laisse le formulaire tel qu'il est hors de la bibliothèque. La variété demandée
	 * n'est retenue que si elle est une variété de référence de l'espèce. Ouvert depuis sa fiche
	 * (`varietySheet`), la fiche se relit sous les mêmes filtres que la page qui l'a montrée. La semaine
	 * (`week`) ne fait que choisir parmi les créneaux de semaine que la page montre, jamais n'en calcule un.
	 *
	 * La densité reste vide : elle se reprend d'un geste (`densities`). Une structure sans largeur de
	 * planche reçoit celle que le plan a retenue (CL-18), sans quoi ce geste ne donnerait aucune densité.
	 */
	public static function prepareCreateFromSlot(\structure\Structure $eStructure, Plant $ePlantStructure, \series\Series $eSeries, \series\Cultivation $eCultivation, array $input): array {

		$month = var_filter($input['month'] ?? NULL, '?int');
		$week = var_filter($input['week'] ?? NULL, '?int');
		$ePlantReference = self::getPlantReferenceOpened($eStructure, $ePlantStructure);

		if($month === NULL or $ePlantReference->empty()) {
			return [];
		}

		$filters = self::getFilters($eStructure, $ePlantReference, $input);

		$cropPlan = \aggregate\CultivationCropPlanLib::getCropPlan($ePlantReference, $filters, $eSeries['bedWidth']);

		$ePlantVariety = \reference\PlantVarietyLib::getByIdAndPlant(var_filter($input['varietyReference'] ?? NULL, '?int'), $ePlantReference);

		$sheet = ($ePlantVariety->empty() or var_filter($input['varietySheet'] ?? NULL, 'bool') === FALSE) ?
			['shown' => FALSE] :
			\aggregate\CultivationCropPlanLib::getVarietySheet($ePlantReference, $ePlantVariety, $filters, $eStructure->conf(\map\Configuration::class)['defaultBedWidth']);

		return self::prepareCreateFromCropPlan($eStructure, $ePlantStructure, $eSeries, $eCultivation, $cropPlan, $filters, $month, $ePlantVariety, $sheet, $week);

	}

	/**
	 * Le créneau du mois demandé posé sur la série et sa culture, avec la variété de référence, qu'elle
	 * soit ou non parmi celles que le créneau montre : la fiche d'une variété mène à tous ses créneaux.
	 *
	 * La série reprend ce que la page qui l'ouvre affiche, son semis et sa récolte compris
	 * (`\series\CultivationLib::prepareFromSheetWeeks()`). Ouvert depuis la fiche de la variété, le créneau
	 * est celui que la fiche montre ce mois-là, et à défaut, sous le seuil de la variété, celui de l'espèce
	 * (décidé le 2026-11-06). Celui de l'espèce est celui de son calendrier en vue simplifiée, celui de ses
	 * courbes en vue experte (décidé le 2026-12-06). Quand le mois n'a de créneau ni dans l'une ni dans
	 * l'autre, seule la variété se pose, et le créneau rendu est vide.
	 *
	 * Une semaine demandée prend, dans la fiche puis dans le calendrier de l'espèce en vue simplifiée, le créneau de
	 * cette semaine, comme la frise sous le pointeur, et à défaut celui de son mois. Une semaine hors du mois demandé
	 * ne désigne rien : elle ne vaut que dans la colonne d'où vient le lien. La vue experte n'a pas de semaine.
	 *
	 * La densité de la fiche ne se pose pas : médiane des densités saisies sur des planches et des
	 * nombres de rangs différents, elle ne correspond pas à ses rangs, et le formulaire dirait deux
	 * densités pour une conduite, la sienne et celle du menu (`densities`), calculée sur la planche de la série.
	 */
	public static function prepareCreateFromCropPlan(\structure\Structure $eStructure, Plant $ePlantStructure, \series\Series $eSeries, \series\Cultivation $eCultivation, array $cropPlan, array $filters, int $month, \reference\PlantVariety $ePlantVariety, array $sheet, ?int $week = NULL): array {

		$eVariety = $ePlantVariety->empty() ?
			new Variety() :
			self::getSlotVarieties([['id' => $ePlantVariety['id'], 'name' => $ePlantVariety['name']]], VarietyLib::getByStructureAndPlant($eStructure, $ePlantStructure))[0];

		$slotsVariety = $sheet['shown'] ?
			self::getSheetSlotsByWeek($sheet, $month, $week) :
			[];

		if($slotsVariety !== []) {

			$slot = self::getSlotOfSheet($slotsVariety[0]);

		} else {

			$slots = match($filters['view']) {
				// Une espèce sans culture n'a pas de calendrier (`calendar` à NULL), ce que getTabDefault() lit aussi
				PlantSetting::COMMUNITY_VIEW_SIMPLE => ($cropPlan['calendar'] === NULL) ? [] : array_map(
					fn(array $slot) => self::getSlotOfSheet($slot),
					self::getSheetSlotsByWeek($cropPlan['calendar'], $month, $week)
				),
				PlantSetting::COMMUNITY_VIEW_EXPERT => array_values(array_filter($cropPlan['slots'], fn($slot) => $slot['month'] === $month)),
			};

			if($slots === []) {
				\series\CultivationLib::prepareVariety($eCultivation, $eVariety);
				return [];
			}

			$slot = $slots[0];

		}

		\series\CultivationLib::prepareFromSlot($eSeries, $eCultivation, $slot, $cropPlan['action'], $filters['seedlingCreate'], $eVariety);
		\series\CultivationLib::prepareFromSheetWeeks($eSeries, $eCultivation, $slot);

		// Le champ vide vaudrait zéro graine et un besoin en semences nul. Un plant acheté le ramène à NULL (`addAfterCast('seedling')`).
		$eCultivation['seedlingSeeds'] = 1;

		$eSeries['bedWidth'] ??= $cropPlan['conducts']['bedWidth'];

		$eCultivation['densities'] = self::getDensities($eSeries, $ePlantStructure, $cropPlan['conducts'], $filters);

		return [
			'month' => $slot['month'],
			'structures' => $slot['structures'],
			'filters' => $filters,
			'ePlantVariety' => ($slotsVariety !== []) ? $ePlantVariety : new \reference\PlantVariety(),
		];

	}

	/**
	 * Le créneau d'une fiche pour une semaine de ce mois, et à défaut celui du mois : la frise montre ainsi la semaine
	 * sous le pointeur.
	 */
	protected static function getSheetSlotsByWeek(array $sheet, int $month, ?int $week): array {

		$slots = array_values(array_filter($sheet['weeks'], fn($slot) => $slot['week'] === $week and $slot['month'] === $month));

		if($slots !== []) {
			return $slots;
		}

		return array_values(array_filter($sheet['slots'], fn($slot) => $slot['month'] === $month));

	}

	/**
	 * Un créneau de fiche, celle d'une variété ou le calendrier d'une espèce, dans la forme d'un créneau des
	 * courbes de l'espèce, celle que CultivationLib::prepareFromSlot() et prepareFromSheetWeeks() lisent : les
	 * deux portent la médiane de la même semaine.
	 */
	protected static function getSlotOfSheet(array $slot): array {

		return [
			'month' => $slot['month'],
			'structures' => $slot['structures'],
			'modes' => $slot['modes'],
			'startWeek' => ['median' => $slot['medianStart']],
			'seedlingWeek' => ($slot['medianSeedling'] === NULL) ? NULL : ['median' => $slot['medianSeedling']],
			'harvestFrom' => ($slot['medianHarvestFrom'] === NULL) ? NULL : ['median' => $slot['medianHarvestFrom']],
			'harvestTo' => ($slot['medianHarvestTo'] === NULL) ? NULL : ['median' => $slot['medianHarvestTo']],
		];

	}

	/**
	 * Le menu de densité recalculé quand le formulaire change de mode ou de largeur. Le mode de la page
	 * se retire des filtres : celui qui compte désormais est celui de la série, lu dans les conduites par mode.
	 */
	public static function getDensitiesBySeries(\structure\Structure $eStructure, Plant $ePlantStructure, \series\Series $eSeries, array $input): array {

		$ePlantReference = self::getPlantReferenceOpened($eStructure, $ePlantStructure);

		if($ePlantReference->empty()) {
			return [];
		}

		$filters = self::getFilters($eStructure, $ePlantReference, $input);
		$filters['mode'] = NULL;

		$cropPlan = \aggregate\CultivationCropPlanLib::getCropPlan($ePlantReference, $filters, $eSeries['bedWidth']);

		return self::getDensities($eSeries, $ePlantStructure, $cropPlan['conducts'], $filters);

	}

	/**
	 * L'espèce du référentiel d'une copie, vide si la bibliothèque est fermée à la structure ou que la
	 * copie ne vient pas du référentiel. Ce que la bibliothèque prête au formulaire d'une série ne
	 * demande ni l'offre ni le consentement (\structure\Structure::acceptIntelligenceCropData()).
	 */
	protected static function getPlantReferenceOpened(\structure\Structure $eStructure, Plant $ePlantStructure): \reference\Plant {

		if(
			$eStructure->acceptIntelligenceCropData() === FALSE or
			$ePlantStructure['reference']->empty()
		) {
			return new \reference\Plant();
		}

		return self::getPlantReference()->find(fn(\reference\Plant $ePlant) => $ePlant->is($ePlantStructure['reference']))->first() ?? new \reference\Plant();

	}

	/**
	 * Les densités à reprendre, celles de la structure puis celles de la bibliothèque, calculées à la
	 * largeur et au passe-pieds de la série : c'est ce que le champ affichera une fois choisie, alors
	 * que la colonne d'une ancienne série vaut sur sa planche. Le calcul est celui de la carte d'une
	 * conduite (CultivationConductLib::getDensityOn()), qui dit donc le même nombre sur la même planche.
	 * Sans aucune densité, le menu n'a pas d'entrée (CL-17), mais reste à sa place pour revenir au
	 * prochain changement de mode ou de largeur.
	 */
	protected static function getDensities(\series\Series $eSeries, Plant $ePlantStructure, array $conducts, array $filters): array {

		$densities = [
			'plant' => $ePlantStructure['id'],
			'filters' => $filters,
			'use' => $eSeries['use'],
			'mode' => $eSeries['mode'],
			'bedWidth' => $eSeries['bedWidth'],
			'series' => [],
			'community' => [],
		];

		if($eSeries['bedWidth'] === NULL) {
			return $densities;
		}

		$withDensity = fn(array $density): array => ['density' => \aggregate\CultivationConductLib::getDensityOn($density, $eSeries['bedWidth'], $eSeries['alleyWidth'])] + $density;

		// Une saisie que le plan d'une planche refuse (DensityPlanLib::get()) tient de la faute de frappe et ne se reprend pas.
		$isDrawn = fn(array $density): bool => \sequence\DensityPlanLib::get(\series\Series::BED, $eSeries['bedWidth'], $eSeries['alleyWidth'], $density['rows'], $density['plantSpacing'], NULL, FALSE) !== [];

		$densities['series'] = array_map($withDensity, array_filter(\series\CultivationLib::getDensitiesByPlant($eSeries, $ePlantStructure), $isDrawn));
		$densities['community'] = array_map($withDensity, array_filter($conducts['modes'][$eSeries['mode']]['top'] ?? [], $isDrawn));

		return $densities;

	}

	/**
	 * Les variétés d'un créneau telles que la structure les connaît : la sienne quand elle a la même
	 * référence ou le même nom, sinon une variété sans id, à créer si elle la retient.
	 */
	protected static function getSlotVarieties(array $slotVarieties, \Collection $cVariety): array {

		$varieties = [];

		foreach($slotVarieties as $slotVariety) {

			$eVarietyStructure = $cVariety->find(fn($eVariety) => (
				($eVariety['reference']->notEmpty() and $eVariety['reference']['id'] === $slotVariety['id']) or
				mb_strtolower($eVariety['name']) === mb_strtolower($slotVariety['name'])
			))->first();

			$varieties[] = ($eVarietyStructure !== NULL and $eVarietyStructure->notEmpty()) ?
				$eVarietyStructure :
				new Variety(['name' => $slotVariety['name']]);

		}

		return $varieties;

	}

	/**
	 * Les espèces du référentiel, celles qui n'appartiennent à aucune structure.
	 *
	 * Elles alimentent le sélecteur d'espèce. Aucun comptage n'y est joint : compter
	 * les cultures par espèce demande un regroupement sur toute la table des cultures
	 * (mesuré à près de quatre secondes), alors que la liste seule coûte trois
	 * millisecondes — et à une espèce près, toutes ont de la donnée. Une espèce vide
	 * tombe de toute façon sur l'état vide de la page, qui le dit.
	 */
	public static function getPlantReference(): \Collection {

		return \reference\Plant::model()
			->select(['id', 'name', 'fqn'])
			// Le référentiel mêle légumes, fruits, fleurs et grandes cultures. Les
			// créneaux et la pépinière ne décrivent que la conduite maraîchère : un
			// abricotier ou une avoine n'ont rien à faire dans cette liste.
			->whereUsageVegetable(TRUE)
			// Une espèce pérenne — asperge, rhubarbe, artichaut — s'implante une fois
			// pour plusieurs années : la page n'a rien à en dire, elle décrit des
			// créneaux d'implantation dans la saison. Le filtre sur les séries pérennes
			// écarte déjà 80 à 91 % de leurs cultures ; les servir quand même reviendrait
			// à tirer un plan de culture du résidu.
			->whereCycle(\reference\Plant::ANNUAL)
			->whereStatus(\reference\Plant::ACTIVE)
			->sort(['name' => SORT_ASC])
			->getCollection();

	}

}
?>
