<?php
namespace aggregate;

/**
 * Reconstruit les tables de la bibliothèque de cultures depuis les tables vives.
 *
 * La page agrégeait jusqu'ici les cultures de toutes les structures à chaque
 * affichage : 11 requêtes, 1 086 ms de SQL et 1 120 981 lignes lues, dont un
 * parcours complet de `seriesTask`. Rien dans ce calcul ne dépendait de l'instant,
 * il est donc fait une fois par nuit.
 *
 * Le partage des rôles avec CultivationCropPlanLib est strict, et c'est lui qui protège de
 * la dérive : aucune règle n'est écrite des deux côtés. Ici les règles qui ne sont
 * pas des boutons — semaines aberrantes, séries pérennes, fermes fermées, saisons à
 * venir, rattachement variétal. Là-bas tout ce qui se règle — paliers d'altitude,
 * seuil de séries, bornes d'écart de pépinière, seuils d'affichage — appliqué aux
 * colonnes brutes que cette classe dépose.
 */
class CultivationProjectionLib {

	// Table semaine → mois, calculée une fois. Elle ne dépend que du calendrier.
	private static ?array $monthByWeek = NULL;

	/**
	 * Reconstruit la projection sans jamais interrompre la page.
	 *
	 * La nouvelle version s'écrit à côté de l'ancienne, en `online = FALSE`, et ne
	 * prend sa place qu'une fois complète. Tant qu'elle se construit — trente-cinq
	 * secondes, mais rien ne garantit que ça ne s'allongera pas — la page continue de
	 * servir la précédente, entière et cohérente. C'est ce qui permet d'écrire espèce
	 * par espèce sans que personne ne voie jamais une table à moitié refaite.
	 *
	 * Un passage interrompu ne laisse donc aucune trace visible : la version en ligne
	 * n'a pas bougé, et la préparation inachevée est jetée au début du passage suivant.
	 */
	public static function project(): array {

		$cPlantReference = self::getPlantReference();

		if($cPlantReference->empty()) {
			return ['plants' => 0, 'cultivations' => 0, 'varieties' => 0];
		}

		// Reliquat d'un passage interrompu : une version que personne n'a jamais servie
		// et qui ne décrit plus l'état des tables vives.
		CultivationVarietyLib::deleteOffline();
		CultivationLib::deleteOffline();

		$sourcesByFqn = self::getSources(\structure\StructureLib::getConsenting());

		$totals = ['plants' => 0, 'cultivations' => 0, 'varieties' => 0];

		foreach($cPlantReference as $ePlantReference) {

			$counts = self::projectPlant($ePlantReference, $sourcesByFqn[$ePlantReference['fqn']] ?? []);

			$totals['plants']++;
			$totals['cultivations'] += $counts['cultivations'];
			$totals['varieties'] += $counts['varieties'];

		}

		self::publish();

		return $totals;

	}

	/**
	 * Met la version préparée en ligne à la place de la précédente.
	 *
	 * Sous transaction, parce que les deux mouvements sont indissociables : entre la
	 * suppression de l'ancienne et la promotion de la nouvelle, la page n'aurait rien
	 * à afficher. Une transaction unique fait passer les lecteurs d'une version
	 * complète à l'autre sans intervalle.
	 *
	 * Les deux tables vivent sur le même serveur, une seule transaction les couvre.
	 */
	protected static function publish(): void {

		Cultivation::model()->beginTransaction();

			CultivationVarietyLib::deleteOnline();
			CultivationLib::deleteOnline();

			CultivationLib::publish();
			CultivationVarietyLib::publish();

		Cultivation::model()->commit();

	}

	/**
	 * Les espèces de référence servies par la bibliothèque.
	 *
	 * Le référentiel mêle légumes, fruits, fleurs et grandes cultures ; les créneaux
	 * et la pépinière ne décrivent que la conduite maraîchère. Une espèce pérenne
	 * s'implante une fois pour plusieurs années et n'a pas de créneau d'implantation
	 * dans la saison.
	 */
	protected static function getPlantReference(): \Collection {

		return \reference\Plant::model()
			->select(['id', 'fqn'])
			->whereUsageVegetable(TRUE)
			->whereCycle(\reference\Plant::ANNUAL)
			->whereStatus(\reference\Plant::ACTIVE)
			->getCollection();

	}

	/**
	 * Les cultures retenues des structures, rangées par fqn d'espèce, `[fqn => [source, …]]`.
	 *
	 * Une culture, sa série, ses interventions, son espèce et ses variétés vivent dans la base de
	 * sa structure, où leur id n'est unique que borné par elle : chaque structure se lit dans sa
	 * base, une fois pour toutes les espèces, et seul le fqn de l'espèce, commun à toutes les
	 * structures, réunit leurs cultures.
	 */
	protected static function getSources(\Collection $cStructure): array {

		if($cStructure->empty()) {
			return [];
		}

		$altitudes = self::getAltitudes($cStructure);

		// Une base qui ne se lit pas, en retard sur une migration, n'arrête pas les autres : ses cultures manquent à la
		// bibliothèque jusqu'à la nuit suivante.
		$sourcesByStructure = \structure\StructureLib::runByStructures($cStructure, function(\structure\Structure $eStructure) use($altitudes) {

			try {
				return self::getSourcesByStructure($eStructure, $altitudes[$eStructure['id']] ?? NULL);
			} catch(\Throwable $e) {

				trigger_error('Cultures non lues pour la structure #'.$eStructure['id'].' : '.$e->getMessage(), E_USER_WARNING);

				return [];

			}

		});

		$sourcesByFqn = [];

		foreach($sourcesByStructure as $sources) {
			foreach($sources as $fqn => $sourcesForFqn) {
				foreach($sourcesForFqn as $source) {
					$sourcesByFqn[$fqn][] = $source;
				}
			}
		}

		return $sourcesByFqn;

	}

	/**
	 * L'altitude brute de chaque structure, qui voyage jusqu'à la table de faits et se filtre à la
	 * lecture.
	 */
	protected static function getAltitudes(\Collection $cStructure): array {

		$cSystem = \structure\System::model()
			->select(['structure', 'altitude'])
			->whereStructure('IN', $cStructure)
			->whereAltitude('!=', NULL)
			->getCollection();

		$altitudes = [];

		foreach($cSystem as $eSystem) {
			$altitudes[$eSystem['structure']['id']] = $eSystem['altitude'];
		}

		return $altitudes;

	}

	/**
	 * Les cultures retenues d'une structure, lues dans sa base et rangées par fqn d'espèce.
	 *
	 * Chaque source porte tout ce que projectPlant() recopie : la culture, sa série, la semaine de
	 * sa pépinière, ses variétés de référence, et deux réglages de la structure qu'on ne cuit pas,
	 * l'altitude et le nombre de séries.
	 */
	protected static function getSourcesByStructure(\structure\Structure $eStructure, ?int $altitude): array {

		$cCultivationSource = self::whereCultivationSource()
			->select(self::getSelectionSource())
			->whereStructure($eStructure)
			->getCollection(index: 'id');

		if($cCultivationSource->empty()) {
			return [];
		}

		$cPlant = \plant\Plant::model()
			->select(['id', 'fqn'])
			->whereStructure($eStructure)
			->whereId('IN', $cCultivationSource->getColumnCollection('plant')->getIds())
			->whereFqn('!=', NULL)
			->getCollection(index: 'id');

		$sources = [];

		foreach(self::getSourcesByCultivation($eStructure, $cCultivationSource, $altitude) as $source) {

			$plantId = $source['cultivation']['plant']['id'];

			if($cPlant->offsetExists($plantId)) {
				$sources[$cPlant[$plantId]['fqn']][] = $source;
			}

		}

		return $sources;

	}

	/**
	 * Les cultures passées d'une espèce dans une structure, pour un itinéraire et, en plantation, une
	 * origine du plant quand elle est demandée, construites comme projectPlant() les
	 * écrirait dans la table de faits, sans rien écrire. Chacune porte en `id` celui de sa culture
	 * dans la structure, que la table de faits ne garde pas, et l'espèce de référence de la copie,
	 * vide pour une espèce que la structure a créée.
	 *
	 * Ni l'espèce de référence ni le consentement ne bornent la lecture, à la différence de
	 * getSourcesByStructure() : c'est la structure qui relit sa propre pratique.
	 */
	public static function buildStructureCultivations(\structure\Structure $eStructure, \plant\Plant $ePlant, string $action, ?string $seedling, int $seasonBefore, \series\Series $eSeriesExcluded): \Collection {

		$ePlant->expects(['reference']);

		$cCultivationSource = self::whereCultivationSource()
			->select(self::getSelectionSource())
			->whereStructure($eStructure)
			->wherePlant($ePlant)
			->whereStartAction($action)
			->whereSeedling($seedling, if: ($action === \series\Cultivation::PLANTING and $seedling !== NULL))
			->whereSeason('<', $seasonBefore)
			->whereSeries('!=', $eSeriesExcluded, if: $eSeriesExcluded->notEmpty())
			->getCollection(index: 'id');

		$cCultivation = new \Collection();

		if($cCultivationSource->empty()) {
			return $cCultivation;
		}

		// L'altitude ne sert qu'aux filtres de lieu de la bibliothèque, que l'historique d'une structure n'applique pas.
		foreach(self::getSourcesByCultivation($eStructure, $cCultivationSource, NULL) as $source) {

			$eCultivation = self::buildCultivation($ePlant['reference'], $source);
			$eCultivation['id'] = $source['cultivation']['id'];

			$cCultivation[$eCultivation['id']] = $eCultivation;

		}

		return $cCultivation;

	}

	protected static function getSelectionSource(): array {

		return [
			'id', 'structure', 'plant', 'series', 'season',
			'startWeek', 'startAction', 'seedling',
			'harvestPeriodExpected', 'harvestWeeksExpected', 'harvestWeeks',
			'yieldExpected', 'mainUnit',
			'rows', 'rowSpacing', 'plantSpacing', 'density',
		];

	}

	/**
	 * Une source par culture retenue, avec sa série, la semaine de sa pépinière, ses variétés de
	 * référence, l'altitude et le nombre de séries de la structure.
	 */
	protected static function getSourcesByCultivation(\structure\Structure $eStructure, \Collection $cCultivationSource, ?int $altitude): array {

		$seriesByCultivation = self::getSeriesByCultivation($eStructure, $cCultivationSource);
		$seedlings = self::getSeedlingIndexByCultivation($eStructure, $cCultivationSource);
		$varieties = self::getVarietiesByCultivation($eStructure, $cCultivationSource);

		$structureSeries = \series\Series::model()
			->whereStructure($eStructure)
			->count();

		$sources = [];

		foreach($cCultivationSource as $eCultivationSource) {

			// La conduite est portée par la série : une culture dont la série n'a pas été retenue,
			// série pérenne, n'est pas projetée.
			if(isset($seriesByCultivation[$eCultivationSource['id']]) === FALSE) {
				continue;
			}

			$sources[] = [
				'cultivation' => $eCultivationSource,
				'series' => $seriesByCultivation[$eCultivationSource['id']],
				'seedlingIndex' => $seedlings[$eCultivationSource['id']] ?? NULL,
				'varieties' => $varieties[$eCultivationSource['id']] ?? [],
				'altitude' => $altitude,
				'structureSeries' => $structureSeries,
			];

		}

		return $sources;

	}

	/**
	 * Les conditions d'une culture retenue.
	 *
	 * Les semaines hors 1-53 sont des saisies aberrantes (on trouve des semaines
	 * négatives et des semaines au-delà de 100) : elles fausseraient toutes les
	 * médianes. Les saisons à venir sont écartées de la même façon, ce sont des plans
	 * en cours de rédaction et non des pratiques constatées. Une culture sans conduite
	 * déclarée ne se range dans aucun des deux itinéraires.
	 */
	protected static function whereCultivationSource(): \series\CultivationModel {

		return \series\Cultivation::model()
			->whereStartWeek('BETWEEN', new \Sql('1 AND 53'))
			->whereStartAction('!=', NULL)
			->whereSeason('<=', \Clock::year());

	}

	/**
	 * Reconstruit les lignes d'une espèce depuis ses sources, lues par getSources().
	 */
	protected static function projectPlant(\reference\Plant $ePlantReference, array $sources): array {

		if($sources === []) {
			return ['cultivations' => 0, 'varieties' => 0];
		}

		$cCultivation = new \Collection();

		foreach($sources as $source) {
			$cCultivation[] = self::buildCultivation($ePlantReference, $source);
		}

		// Les variétés pendent des lignes de faits par leur identifiant, qui n'est connu
		// qu'une fois la ligne écrite : les faits d'abord, les variétés ensuite.
		CultivationLib::createByPlant($cCultivation);

		$cCultivationVariety = self::getVariety($ePlantReference, $sources);

		CultivationVarietyLib::createByPlant($cCultivationVariety);

		return [
			'cultivations' => $cCultivation->count(),
			'varieties' => $cCultivationVariety->count(),
		];

	}

	/**
	 * Une ligne de la table de faits construite depuis sa source, sans rien écrire.
	 */
	protected static function buildCultivation(\reference\Plant $ePlantReference, array $source): Cultivation {

		$eCultivationSource = $source['cultivation'];
		$eSeries = $source['series'];

		// La semaine est ramenée dans l'année : une semaine 53, qui n'existe qu'une
		// année sur cinq ou six, est repliée sur la 52 et finit en décembre plutôt
		// que d'écarter la culture.
		$startWeek = min(52, $eCultivationSource['startWeek']);

		[$harvestWeeks, $indexes] = self::getHarvest($eCultivationSource);
		[$harvestDoneFrom, $harvestDoneCount] = self::getHarvestDone($eCultivationSource);

		return new Cultivation([
			'plant' => $ePlantReference,
			'seriesCultivation' => $eCultivationSource['id'],
			'structure' => $eCultivationSource['structure'],
			'season' => $eCultivationSource['season'],
			'startAction' => $eCultivationSource['startAction'],
			'seedling' => $eCultivationSource['seedling'],
			'mode' => $eSeries['mode'],
			// La conduite, recopiée telle quelle des deux côtés dont elle vient : la
			// planche et son passe-pied sont portés par la série, les rangs et leur
			// écartement par la culture. La lecture les regroupe et en tire ses
			// médianes ; aucun seuil n'est appliqué ici.
			'use' => $eSeries['use'],
			'bedWidth' => $eSeries['bedWidth'],
			'alleyWidth' => $eSeries['alleyWidth'],
			'rows' => $eCultivationSource['rows'],
			'rowSpacing' => $eCultivationSource['rowSpacing'],
			'plantSpacing' => $eCultivationSource['plantSpacing'],
			'density' => $eCultivationSource['density'],
			'startWeek' => $startWeek,
			'month' => self::getMonth($startWeek),
			'seedlingIndex' => $source['seedlingIndex'],
			'harvestPeriod' => $eCultivationSource['harvestPeriodExpected'],
			// Bornes brutes : c'est la lecture qui décide si une récolte déclarée au
			// mois a le droit de dater quoi que ce soit.
			'harvestFrom' => $indexes ? min($indexes) : NULL,
			'harvestTo' => $indexes ? max($indexes) : NULL,
			'harvestCount' => $indexes ? count($indexes) : NULL,
			'harvestWeeks' => $harvestWeeks,
			// Le réalisé, à côté du prévisionnel : c'est la lecture qui choisit l'un ou l'autre,
			// selon le nombre de structures qui ont saisi leurs récoltes.
			'harvestDoneFrom' => $harvestDoneFrom,
			'harvestDoneCount' => $harvestDoneCount,
			// Une densité, par unité de surface : c'est ce qui la rend comparable d'une
			// structure à l'autre, et ce qui interdit d'en lire une quantité sans la
			// surface de la série, qui reste dans la culture source.
			'yieldExpected' => $eCultivationSource['yieldExpected'],
			// L'unité qualifie le rendement : un objectif ne s'agrège qu'avec ceux
			// qui se comptent dans la même.
			'mainUnit' => $eCultivationSource['mainUnit'],
			'altitude' => $source['altitude'],
			'structureSeries' => $source['structureSeries'],
			// Hors ligne tant que la reconstruction n'est pas terminée.
			'online' => FALSE,
		]);

	}

	/**
	 * La série de chaque culture, indexée par identifiant de culture.
	 *
	 * La conduite — le mode, la planche, le passe-pied — est portée par la série et
	 * non par la culture. Les séries pérennes sont écartées ici : une série pérenne —
	 * asperge, rhubarbe — s'implante une fois et produit pendant des années, sa
	 * semaine de départ ne désigne pas un créneau de la saison en cours. Une culture
	 * dont la série manque à l'appel n'est donc pas projetée, et c'est cette absence
	 * que lit getSourcesByStructure().
	 */
	protected static function getSeriesByCultivation(\structure\Structure $eStructure, \Collection $cCultivationSource): array {

		$cSeries = \series\Series::model()
			->select(['id', 'mode', 'use', 'bedWidth', 'alleyWidth'])
			->whereStructure($eStructure)
			->whereId('IN', $cCultivationSource->getColumnCollection('series')->getIds())
			->whereCycle(\series\Series::ANNUAL)
			->getCollection(index: 'id');

		$seriesByCultivation = [];

		foreach($cCultivationSource as $eCultivationSource) {

			if($cSeries->offsetExists($eCultivationSource['series']['id'])) {
				$seriesByCultivation[$eCultivationSource['id']] = $cSeries[$eCultivationSource['series']['id']];
			}

		}

		return $seriesByCultivation;

	}

	/**
	 * La semaine de semis en pépinière de chaque culture, en index continu.
	 *
	 * Elle ne se lit nulle part sur la culture : elle est portée par l'intervention de
	 * semis en pépinière qui lui est rattachée.
	 *
	 * ⚠ L'action ne se filtre pas en SQL. Les identifiants de l'intervention de
	 * référence se comptent par milliers — une copie par structure — et un
	 * `action IN (…)` posé en second membre de l'index `(cultivation, action)` fait
	 * renoncer MySQL à l'accès par intervalle : mesuré, `EXPLAIN` passe de
	 * `type: range` sur 8 700 lignes à `type: index` sur 505 236, soit la table
	 * entière, 614 ms au lieu de 7. Les tâches se lisent donc sur la seule culture et
	 * se trient ici.
	 */
	protected static function getSeedlingIndexByCultivation(\structure\Structure $eStructure, \Collection $cCultivationSource): array {

		// Un plant acheté n'a pas de pépinière : c'est ce qui distingue les deux
		// itinéraires. Une culture déclarée en plant acheté qui porte quand même une
		// intervention de semis est une saisie contradictoire — une sur cent, mesuré.
		$cCultivationSourceSeedling = $cCultivationSource->find(fn($eCultivationSource) => $eCultivationSource['seedling'] === \series\Cultivation::YOUNG_PLANT);

		if($cCultivationSourceSeedling->empty()) {
			return [];
		}

		$cAction = \work\Action::model()
			->select(['id'])
			->whereStructure($eStructure)
			->whereFqn(\ACTION_SEMIS_PEPINIERE)
			->getCollection(index: 'id');

		if($cAction->empty()) {
			return [];
		}

		$cTask = \series\Task::model()
			->select(['id', 'cultivation', 'action', 'plannedWeek', 'doneWeek'])
			->whereStructure($eStructure)
			->whereCultivation('IN', $cCultivationSourceSeedling->getIds())
			->getCollection();

		$indexes = [];

		foreach($cTask as $eTask) {

			$cultivationId = $eTask['cultivation']['id'];

			if($cAction->offsetExists($eTask['action']['id']) === FALSE) {
				continue;
			}

			// Le fait prime sur le prévu ; et quand une culture porte plusieurs semis
			// échelonnés, c'est le premier qui date la pépinière.
			$week = $eTask['doneWeek'] ?? $eTask['plannedWeek'];

			if($week === NULL) {
				continue;
			}

			$season = $cCultivationSourceSeedling[$cultivationId]['season'];

			// Index continu relatif à la saison, négatif quand la pépinière a eu lieu
			// l'année civile précédente — le cas de tout ce qui se plante en hiver. Un
			// numéro de semaine nu rendait la semaine 45 « postérieure » à une plantation
			// en semaine 6, et la culture était purement et simplement écartée du calcul.
			$index = min(52, week_number($week)) + 52 * (week_year($week) - $season);

			$indexes[$cultivationId] = min($indexes[$cultivationId] ?? $index, $index);

		}

		return $indexes;

	}

	/**
	 * Les variétés de référence citées par les tranches de chaque culture,
	 * `[id de culture => [variété de référence, …]]`.
	 *
	 * Chaque structure nomme ses variétés à sa façon : « Lingodor », « Lingodor F1 »
	 * et « lingodor » sont la même semence. Le regroupement les réunit sous leur
	 * variété de référence, et c'est son nom arbitré qui est déposé.
	 *
	 * Une variété sans référence est écartée : le référentiel a été arbitré à la main,
	 * et ce qu'il n'a pas retenu n'est pas une variété qui lui aurait échappé — ce sont
	 * des types (« hollandais »), des couleurs (« jaune »), des essais d'une saison.
	 */
	protected static function getVarietiesByCultivation(\structure\Structure $eStructure, \Collection $cCultivationSource): array {

		$cSlice = \series\Slice::model()
			->select(['cultivation', 'variety'])
			->whereStructure($eStructure)
			->whereCultivation('IN', $cCultivationSource->getIds())
			->whereVariety('NOT IN', [\plant\PlantSetting::VARIETY_UNKNOWN, \plant\PlantSetting::VARIETY_MIX])
			->getCollection();

		if($cSlice->empty()) {
			return [];
		}

		$cVariety = \plant\Variety::model()
			->select(['id', 'reference' => ['name']])
			->whereStructure($eStructure)
			->whereId('IN', $cSlice->getColumnCollection('variety')->getIds())
			->getCollection(index: 'id');

		$varieties = [];

		foreach($cSlice as $eSlice) {

			if(
				$cVariety->offsetExists($eSlice['variety']['id']) === FALSE or
				$cVariety[$eSlice['variety']['id']]['reference']->empty()
			) {
				continue;
			}

			$varieties[$eSlice['cultivation']['id']][] = $cVariety[$eSlice['variety']['id']]['reference'];

		}

		return $varieties;

	}

	/**
	 * Les semaines de récolte d'une culture, sur les deux axes dont on a besoin.
	 *
	 * Les semaines sont stockées en `YYYY-Www` et débordent sur l'année civile
	 * suivante pour une culture tardive. Pour mesurer une durée il faut donc les
	 * remettre à plat sur un axe continu, tandis que pour les placer sur un calendrier
	 * c'est bien le numéro de semaine qui compte.
	 *
	 * La récolte est lue sur `harvestWeeksExpected`, le prévisionnel, et jamais mêlée à
	 * `harvestWeeks`, le réalisé, que getHarvestDone() dépose dans ses propres colonnes.
	 * Le réalisé n'est rempli que par une ferme sur dix, et ces bornes servent au calendrier de
	 * toutes les cultures. Mesuré sur les cultures qui portent les deux, le prévisionnel situe le
	 * début de récolte sans biais (médiane 0 à 1 semaine d'écart) mais surestime la durée de 3 à
	 * 12 semaines selon l'espèce, et un mélange des deux sources mêlerait ces biais. Les durées
	 * estimées comparent le réalisé d'une ferme à l'autre dès que SLOT_STRUCTURES_MIN structures
	 * l'ont saisi, sinon le prévisionnel, jamais les deux à la fois (CultivationDurationLib).
	 */
	protected static function getHarvest(\series\Cultivation $eCultivationSource): array {

		$weeks = [];
		$indexes = [];

		foreach(($eCultivationSource['harvestWeeksExpected'] ?: []) as $week) {

			$number = week_number($week);
			$year = week_year($week);

			if($number === NULL or $year === NULL) {
				continue;
			}

			// Le calendrier n'a que 52 colonnes : une semaine 53 est repliée sur la
			// dernière.
			$weeks[min(52, $number)] = min(52, $number);
			$indexes[] = $number + 52 * ($year - $eCultivationSource['season']);

		}

		return [array_values($weeks), $indexes];

	}

	/**
	 * Le début et le nombre de semaines de la récolte réalisée, sur l'axe continu de getHarvest().
	 *
	 * Le réalisé est lu sur `harvestWeeks`, les semaines des récoltes saisies, toujours datées à la
	 * semaine. Une saison qui n'est pas close n'en dit rien : ses récoltes sont en cours, et leur
	 * nombre de semaines serait celui d'une récolte coupée. Elle est donc écartée ici, comme les
	 * saisons à venir le sont des sources (whereCultivationSource()).
	 *
	 * Le nombre de semaines compte les semaines saisies et non leurs index : une année de 53 semaines
	 * pose sa semaine 53 sur le même index que la semaine 1 de l'année suivante.
	 *
	 * @return array{0: ?int, 1: ?int}
	 */
	protected static function getHarvestDone(\series\Cultivation $eCultivationSource): array {

		if($eCultivationSource['season'] >= \Clock::year()) {
			return [NULL, NULL];
		}

		$indexes = [];

		foreach(array_unique($eCultivationSource['harvestWeeks'] ?: []) as $week) {

			$number = week_number($week);
			$year = week_year($week);

			if($number === NULL or $year === NULL) {
				continue;
			}

			$indexes[] = $number + 52 * ($year - $eCultivationSource['season']);

		}

		if($indexes === []) {
			return [NULL, NULL];
		}

		return [min($indexes), count($indexes)];

	}

	/**
	 * Les parts variétales des cultures d'une espèce, une par variété de référence citée.
	 */
	protected static function getVariety(\reference\Plant $ePlantReference, array $sources): \Collection {

		// Les lignes de faits viennent d'être écrites : leurs identifiants sont ce qui
		// relie une part variétale à sa culture. Hors ligne, donc — celles qui sont en
		// ligne appartiennent à la version que la page sert encore. Une culture source ne
		// se désigne qu'avec sa structure, son id n'étant unique que dans sa base.
		$cCultivation = CultivationLib::getOfflineByPlant($ePlantReference);

		$facts = [];

		foreach($cCultivation as $eCultivation) {
			$facts[$eCultivation['structure']['id']][$eCultivation['seriesCultivation']] = $eCultivation;
		}

		$cCultivationVariety = new \Collection();

		foreach($sources as $source) {

			$eCultivationSource = $source['cultivation'];
			$eCultivation = $facts[$eCultivationSource['structure']['id']][$eCultivationSource['id']] ?? new Cultivation();

			if($eCultivation->empty()) {
				continue;
			}

			foreach($source['varieties'] as $eVarietyReference) {

				$cCultivationVariety[] = new CultivationVariety([
					'cultivation' => $eCultivation,
					'plant' => $ePlantReference,
					'structure' => $eCultivationSource['structure'],
					'variety' => $eVarietyReference,
					'name' => $eVarietyReference['name'],
					'online' => FALSE,
				]);

			}

		}

		return $cCultivationVariety;

	}

	/**
	 * Le mois dans lequel tombe une semaine ISO, au sens ISO : celui de son jeudi.
	 *
	 * Publique parce que la page gradue son axe avec elle : les mois stockés dans la
	 * table de faits ont été calculés ici, l'axe qui les affiche doit venir de la même
	 * table, sans quoi une culture pourrait tomber dans une colonne voisine de la
	 * sienne.
	 */
	public static function getMonth(int $week): int {

		return self::getMonthByWeek()[$week];

	}

	/**
	 * Les semaines de chaque mois, dans l'ordre, sur la même table que getMonth().
	 *
	 * @return array<int, int[]>
	 */
	public static function getWeeksByMonth(): array {

		$weeks = array_fill(1, 12, []);

		foreach(self::getMonthByWeek() as $week => $month) {
			$weeks[$month][] = $week;
		}

		return $weeks;

	}

	/**
	 * Le mois de chacune des 52 semaines, la même table pour toutes les saisons.
	 *
	 * Le découpage ISO d'une année sur l'autre décale les frontières de quelques
	 * jours : la semaine 18 tombe en avril une année et en mai la suivante. Attribuer
	 * chaque culture d'après sa propre saison, mais graduer l'axe d'après l'année en
	 * cours, faisait déborder un créneau sur le mois voisin.
	 *
	 * La table ne dépend que du calendrier, jamais de la structure connectée : la
	 * mémoïser est sans risque.
	 */
	private static function getMonthByWeek(): array {

		if(self::$monthByWeek === NULL) {

			$year = \Clock::year();
			self::$monthByWeek = [];

			for($week = 1; $week <= 52; $week++) {
				$thursday = week_date_day($year.'-W'.str_pad((string)$week, 2, '0', STR_PAD_LEFT), 4);
				self::$monthByWeek[$week] = date_month($thursday);
			}

		}

		return self::$monthByWeek;

	}

}
?>
