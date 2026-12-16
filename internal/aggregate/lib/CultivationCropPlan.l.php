<?php
namespace aggregate;

/**
 * Agrégation des cultures d'une espèce sur l'ensemble des structures.
 *
 * La question à laquelle cette classe répond est celle que se pose quelqu'un
 * devant son plan de culture : « à quelle période les autres implantent-ils cette
 * espèce, et qu'est-ce que ça leur donne à la récolte ? ». Les réponses sont
 * regroupées en créneaux — un créneau est un mois d'implantation — parce que c'est
 * l'unité dans laquelle un plan de culture se raisonne.
 *
 * Elle ne lit pas les tables vives : CultivationProjectionLib y dépose chaque nuit
 * une ligne par culture, et tout ce qui suit part de là. La frontière entre les deux
 * n'est pas « nettoyage » contre « affichage », c'est qu'une colonne de la
 * projection ne dépend jamais d'un réglage ni de l'échantillon. Tous les seuils de
 * CultivationSetting s'appliquent donc ici, sur des valeurs brutes, et se déplacent
 * sans reconstruire quoi que ce soit.
 */
class CultivationCropPlanLib {

	/**
	 * Le statut d'une semaine d'implantation au survol : sa cohorte est montrée, trop
	 * peu de structures y récoltent pour qu'on en dise quoi que ce soit, ou personne n'y
	 * a rien implanté.
	 */
	const COHORT_SHOWN = 'shown';
	const COHORT_FEW = 'few';
	const COHORT_EMPTY = 'empty';

	/**
	 * Le plan de culture agrégé de l'espèce, sous la forme attendue par l'interface.
	 *
	 * $filters porte le mode de culture (abri / plein champ) et la conduite retenue, et sous
	 * `dominant` la conduite par défaut de l'espèce (CommunityLib::getFilters()) : la page
	 * en a besoin avant ce plan pour résoudre ses défauts, le plan la reçoit donc sans la relire.
	 *
	 * $bedWidth est la largeur de planche du groupe à ouvrir. Les conduites se prennent
	 * sur la collection **déjà filtrée**, pour que le bandeau de filtres agisse sur
	 * elles comme sur le calendrier : un écran qui montrerait les conduites de toute
	 * l'espèce sous un calendrier de plein champ ferait mentir les deux.
	 */
	public static function getCropPlan(\reference\Plant $ePlant, array $filters, ?int $bedWidth): array {

		// Les deux seuls filtres qui portent sur une colonne indexée partent en SQL, le
		// reste se joue sur les lignes rendues : ce sont des réglages, et les appliquer
		// ici plutôt que dans la projection permet de les bouger sans reconstruire. Le
		// repli de climat repart donc des mêmes lignes, sans les relire.
		$cCultivation = CultivationLib::getByPlant($ePlant, $filters['action']);

		// Les variétés de l'espèce entière, toujours : elles servent à la fois à la liste des
		// variétés et au classement par créneau, et l'espèce tient en quelques milliers de lignes.
		$cCultivationVariety = CultivationVarietyLib::getByPlant($ePlant);

		$cropPlan = self::getCropPlanOn($cCultivation, $cCultivationVariety, $filters, $bedWidth);

		$isFallback = (
			$filters['climate'] !== NULL and
			self::isClimateFallback($cropPlan['structures'], $cropPlan['slots'] !== [])
		);

		if($isFallback) {
			$cropPlan = self::getCropPlanOn($cCultivation, $cCultivationVariety, ['climate' => NULL] + $filters, $bedWidth);
		}

		$cropPlan['climateFallback'] = $isFallback;

		return $cropPlan;

	}

	/**
	 * Un climat trop peu représenté ne vide pas la page : elle montre tous les climats, et le dit.
	 */
	private static function isClimateFallback(int $structures, bool $hasSlots): bool {

		return ($structures < CultivationSetting::VARIETY_STRUCTURES_MIN or $hasSlots === FALSE);

	}

	/**
	 * Ce que chaque page d'une espèce montre par mois, conduite par conduite et jeu de filtres par jeu de filtres, sans
	 * les vues qu'un climat laisse retomber sur tous les climats : une carte de l'accueil ne se compte que là.
	 *
	 * Mêmes lignes et même chaîne que getCropPlanOn() : une ligne de l'année compte les fermes de la vue qu'elle ouvre.
	 * Un mois de l'accueil se montre dès 5 fermes, la page n'en montre le créneau qu'à ses propres seuils : sous un
	 * mois, la ligne peut ouvrir une page qui n'a pas ce créneau (règle 10 / 5, décidée le 2026-11-05).
	 * `slots` garde les seuils d'un créneau de la page, que lit le panneau « Ajouter une série » ; `slotsHome` et
	 * `harvests` ceux de l'accueil (isHomeMonthShown()).
	 *
	 * Une espèce dont la page lit ensemble plantation et semis direct (`$isMerged`, PlantSetting::COMMUNITY_MERGED_PLANTS)
	 * n'a qu'une vue, qui compte les deux saisies sous le nom de plantation, celui de sa page.
	 *
	 * @param array<int, ?string> $climates Le climat de chaque structure.
	 * @return array<string, list<array{action: string, structures: int, slots: array<int, int>, slotsHome: array<int, int>, harvests: array<int, int>, modes: array<string, int>, slotModes: array<int, array<string, int>>, harvestModes: array<int, array<string, int>>}>> Une clé par jeu de filtres de getViewFilters(), sous CultivationMonthLib::getKey().
	 */
	public static function getViews(\reference\Plant $ePlant, array $climates, bool $isMerged): array {

		$views = [];

		foreach($isMerged ? [NULL] : [\series\Cultivation::PLANTING, \series\Cultivation::SOWING] as $action) {

			$cCultivation = self::findByStructureSeries(CultivationLib::getByPlant($ePlant, $action));

			$timings = self::getTimings($cCultivation, $action);

			// Dans l'ordre de findByFilters() : climat, altitude, puis mode. Chaque filtre se juge culture
			// par culture, seul findByGapFloor() regarde l'ensemble, et il se rejoue sur chaque combinaison.
			foreach(self::getViewFilters() as [$climate, $altitude, $mode]) {

				$timingsClimate = array_values(array_filter($timings, fn(array $timing) => (
					($climate === NULL or ($climates[$timing['structureId']] ?? NULL) === $climate) and
					($altitude === NULL or self::isAltitudeIn($timing['altitude'], $altitude)) and
					($mode === NULL or self::isModeIn($timing['mode'], $mode))
				)));

				if($timingsClimate === []) {
					continue;
				}

				$timingsClimate = self::findByGapFloor($timingsClimate);

				$structures = self::countStructures($timingsClimate);
				$structuresByMonth = [];

				foreach($timingsClimate as $timing) {
					$structuresByMonth[$timing['month']][$timing['structureId']] = TRUE;
				}

				$slots = [];
				$slotsHome = [];

				foreach($structuresByMonth as $month => $structuresMonth) {

					if(self::isSlotShown(count($structuresMonth), $structures)) {
						$slots[$month] = count($structuresMonth);
					}

					if(self::isHomeMonthShown(count($structuresMonth), $structures)) {
						$slotsHome[$month] = count($structuresMonth);
					}

				}

				$harvests = [];

				foreach(self::getStructuresByHarvestMonth($timingsClimate) as $month => $structuresMonth) {

					if(self::isHomeMonthShown(count($structuresMonth), $structures)) {
						$harvests[$month] = count($structuresMonth);
					}

				}

				if($climate !== NULL and self::isClimateFallback($structures, $slots !== [])) {
					continue;
				}

				$views[CultivationMonthLib::getKey($climate, $altitude, $mode)][] = [
					'action' => $action ?? \series\Cultivation::PLANTING,
					'structures' => $structures,
					'slots' => $slots,
					'slotsHome' => $slotsHome,
					'harvests' => $harvests,
					'modes' => self::getModeShares(self::countModes($timingsClimate)),
					'slotModes' => self::getMonthModes($timingsClimate),
					'harvestModes' => self::getHarvestModes($timingsClimate),
				];

			}

		}

		return $views;

	}

	/**
	 * Chaque jeu de filtres que le bandeau de l'accueil peut poser : climat, palier d'altitude et mode, chacun à NULL pour tous.
	 *
	 * @return list<array{?string, ?string, ?string}>
	 */
	public static function getViewFilters(): array {

		$filters = [];

		foreach([NULL, ...CultivationSetting::CLIMATES] as $climate) {
			foreach([NULL, ...array_keys(CultivationSetting::ALTITUDES)] as $altitude) {
				foreach([NULL, \series\Series::GREENHOUSE, \series\Series::OPEN_FIELD] as $mode) {
					$filters[] = [$climate, $altitude, $mode];
				}
			}
		}

		return $filters;

	}

	/**
	 * Les cultures de chaque mode, comme les compte un créneau de la page.
	 *
	 * @return array<string, int>
	 */
	private static function countModes(array $timings): array {

		$modes = [];

		foreach($timings as $timing) {
			$modes[$timing['mode']] = ($modes[$timing['mode']] ?? 0) + 1;
		}

		return $modes;

	}

	/**
	 * La part sous abri de chaque mois d'implantation, ce que la page montre sur le créneau de ce mois.
	 *
	 * @return array<int, array<string, int>>
	 */
	private static function getMonthModes(array $timings): array {

		$timingsByMonth = [];

		foreach($timings as $timing) {
			$timingsByMonth[$timing['month']][] = $timing;
		}

		return array_map(fn(array $timingsMonth) => self::getModeShares(self::countModes($timingsMonth)), $timingsByMonth);

	}

	/**
	 * La part sous abri des cultures qui récoltent chaque mois, rattachées à leurs mois comme dans getHarvests().
	 *
	 * @return array<int, array<string, int>>
	 */
	private static function getHarvestModes(array $timings): array {

		$timingsByMonth = [];

		foreach($timings as $timing) {

			$months = array_unique(array_map(CultivationProjectionLib::getMonth(...), $timing['harvestWeeks']));

			foreach($months as $month) {
				$timingsByMonth[$month][] = $timing;
			}

		}

		return array_map(fn(array $timingsMonth) => self::getModeShares(self::countModes($timingsMonth)), $timingsByMonth);

	}

	/**
	 * Les fermes de l'échantillon qui récoltent chaque mois, aux seuils d'un créneau, rapportées à celles qui récoltent.
	 *
	 * @return array<int, int>
	 */
	private static function getHarvests(array $timings): array {

		$structuresByMonth = self::getStructuresByHarvestMonth($timings);
		$structures = count(array_replace([], ...array_values($structuresByMonth)));

		$harvests = [];

		foreach($structuresByMonth as $month => $structuresMonth) {

			if(self::isSlotShown(count($structuresMonth), $structures)) {
				$harvests[$month] = count($structuresMonth);
			}

		}

		return $harvests;

	}

	/**
	 * @return array<int, array<int, true>> Les structures qui récoltent chaque mois.
	 */
	private static function getStructuresByHarvestMonth(array $timings): array {

		$structuresByMonth = [];

		foreach($timings as $timing) {

			foreach($timing['harvestWeeks'] as $week) {
				$structuresByMonth[CultivationProjectionLib::getMonth($week)][$timing['structureId']] = TRUE;
			}

		}

		return $structuresByMonth;

	}

	/**
	 * Une ligne de l'accueil compte un échantillon de VARIETY_STRUCTURES_MIN fermes et ne montre un mois qu'à
	 * VARIETY_MONTH_STRUCTURES_MIN, les seuils d'une variété (décidé le 2026-11-05) : sans la part minimale d'un
	 * créneau, que l'accueil ne dessine pas, une espèce de quelques dizaines de fermes garde ses mois sous un filtre.
	 *
	 * Deux tableaux de l'accueil se soustraient : un mois montré sous tous les paliers et sous un seul donne par
	 * différence un nombre de fermes sous le seuil (accepté le 2026-11-05). L'acceptation tient tant que les filtres
	 * restent larges, climat, palier d'altitude et mode : une différence ne rend alors qu'un nombre de fermes sur un
	 * ensemble national, sans nom, date, lieu ni variété. Un filtre plus fin, département ou commune, rouvre la question.
	 */
	private static function isHomeMonthShown(int $structures, int $structuresTotal): bool {

		return (
			$structuresTotal >= CultivationSetting::VARIETY_STRUCTURES_MIN and
			$structures >= CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN
		);

	}

	private static function isSlotShown(int $structures, int $structuresTotal): bool {

		return (
			$structures >= CultivationSetting::SLOT_STRUCTURES_MIN and
			$structures / $structuresTotal * 100 >= CultivationSetting::SLOT_STRUCTURES_SHARE_MIN
		);

	}

	protected static function getCropPlanOn(\Collection $cCultivation, \Collection $cCultivationVariety, array $filters, ?int $bedWidth): array {

		$cCultivation = self::findByFilters($cCultivation, $filters);

		// La tête de la page compte ce que l'onglet Variétés populaires liste (`varieties`), au même
		// seuil et sur les mêmes filtres.
		$varietyList = self::getVarietyList($cCultivation, $cCultivationVariety);

		$conducts = CultivationConductLib::getConducts($cCultivation, $bedWidth);

		// Les saisies réunies (`action` à NULL, CommunityLib::getFilters()) se dessinent en plantation.
		$action = $filters['action'] ?? \series\Cultivation::PLANTING;

		if($cCultivation->empty()) {
			return [
				'action' => $action,
				'structures' => 0,
				'cultivations' => 0,
				'months' => self::getMonthAxis(),
				'series' => [
					'implantation' => self::getEmptySerie(),
					'seedling' => self::getEmptySerie(),
					'harvest' => self::getEmptySerie(),
				],
				'slots' => [],
				'structuresPeak' => 0,
				'hasSeedling' => FALSE,
				'hasGreenhouse' => FALSE,
				'harvests' => [],
				'cohorts' => [],
				'aside' => 0,
				'varieties' => count($varietyList['rows']),
				'conducts' => $conducts,
				'varietyList' => $varietyList,
				'calendar' => NULL,
			];
		}

		// Chaque culture est réduite à ce qui la situe dans l'année : sa semaine
		// d'implantation, son mois, l'intervalle de semaines qu'elle récolte, le mode
		// de conduite de sa série et — si elle est plantée — son semis en pépinière.
		$cultivations = self::getTimings($cCultivation, $filters['action']);

		// Les délais invraisemblables sont neutralisés avant tout comptage, pour que le
		// calendrier, les créneaux et les médianes reposent tous sur le même jeu.
		$cultivations = self::findByGapFloor($cultivations);

		// Les créneaux portent tout le traitement — plancher d'espèce, plafond par
		// créneau, redistribution des récoltes déclarées au mois — et les courbes
		// d'espèce en sont la somme. Le calendrier et les créneaux reposent ainsi sur
		// exactement le même jeu, ce qui n'était pas le cas quand le calendrier
		// comptait de son côté.
		$structures = [];

		foreach($cultivations as $timing) {
			$structures[$timing['structureId']] = TRUE;
		}

		$slots = self::getSlots($cultivations, $cCultivationVariety, count($structures));

		// Une courbe redonne les effectifs de son échantillon. Un filtre, l'itinéraire le moins
		// pratiqué, ou une espèce peu cultivée peuvent le réduire à une seule structure.
		$isNarrow = (
			count($structures) < CultivationSetting::VARIETY_STRUCTURES_MIN or
			$filters['altitude'] !== NULL or
			$filters['climate'] !== NULL or
			$filters['mode'] !== NULL or
			$filters['action'] !== $filters['dominant']['action']
		);

		if($isNarrow) {

			$series = self::getSeriesNarrow($cultivations, $slots['totals']['seedling']);
			$cohorts = self::getCohortsNarrow($slots['cohortsMasked'], $series['implantation']['counts']);

		} else {

			$series = [];

			foreach($slots['counts'] as $type => $weeks) {
				$series[$type] = self::getSerie($weeks, $slots['totals'][$type]);
			}

			// La pépinière n'est que celle des fermes en plant autoproduit, qui peuvent n'être qu'une
			// poignée parmi celles qui achètent leur plant : sous le seuil de l'espèce, elle se tait.
			if($slots['structuresSeedling'] < CultivationSetting::VARIETY_STRUCTURES_MIN) {
				$series['seedling'] = ['total' => $slots['totals']['seedling']] + self::getEmptySerie();
			}

			$cohorts = $slots['cohorts'];

		}

		return [
			'action' => $action,
			'structures' => count($structures),
			'cultivations' => count($cultivations),
			'months' => self::getMonthAxis(),
			'series' => $series,
			'slots' => $slots['kept'],
			// La jauge du nombre de fermes d'un créneau se rapporte au plus suivi, comme sur la fiche d'une variété.
			'structuresPeak' => ($slots['kept'] === []) ? 0 : max(array_column($slots['kept'], 'structures')),
			// La légende du semis le cache d'un clic : elle n'a de sens que si un créneau le trace.
			'hasSeedling' => array_filter($slots['kept'], fn(array $slot) => $slot['seedlingWeek'] !== NULL) !== [],
			// Dès qu'un créneau affiche sa part sous abri, toutes les lignes lui réservent une rangée, pour garder la même hauteur.
			'hasGreenhouse' => self::hasGreenhouse($slots['kept']),
			'harvests' => self::getHarvests($cultivations),
			'cohorts' => $cohorts,
			'aside' => $slots['aside'],
			'varieties' => count($varietyList['rows']),
			'conducts' => $conducts,
			'varietyList' => $varietyList,
			// Le calendrier de la vue simple, en forme de fiche d'une variété, sur le même jeu que les créneaux.
			'calendar' => self::getSheetCalendar($cultivations, $slots['kept']),
		];

	}

	/**
	 * Une courbe lissée, prête à être tracée.
	 *
	 * Les effectifs bruts sautent d'une semaine à l'autre — 327 en S20, 128 en S22 —
	 * parce que les structures calent leurs interventions sur des semaines rondes et
	 * sur la météo, pas parce que la pratique change. Ces à-coups masquent la seule
	 * chose qu'on cherche ici, la forme de la saison ; un lissage sur cinq semaines
	 * les efface sans déplacer les pics.
	 */
	protected static function getSerie(array $counts, int $total, bool $smooth = TRUE): array {

		if($smooth === FALSE) {
			return [
				'total' => $total,
				'max' => $counts ? max($counts) : 0,
				'curve' => $counts,
				'counts' => $counts,
			];
		}

		// Le lissage est borné aux semaines réellement occupées : il adoucit l'intérieur
		// de la série sans jamais déborder de son support. Sans cette borne, le noyau
		// étalait l'implantation d'un créneau deux semaines de part et d'autre et la
		// faisait mordre sur les mois voisins, alors qu'elle n'appartient qu'au sien.
		$occupied = array_keys(array_filter($counts, fn($count) => $count > 0));

		if($occupied === []) {
			return self::getEmptySerie();
		}

		$first = min($occupied);
		$last = max($occupied);

		$kernel = CultivationSetting::SMOOTHING_KERNEL;
		$centre = (int)floor(count($kernel) / 2);
		$curve = [];

		for($week = 1; $week <= 52; $week++) {

			if($week < $first or $week > $last) {
				$curve[$week] = 0;
				continue;
			}

			$sum = 0;
			$weight = 0;

			foreach($kernel as $position => $factor) {

				$neighbour = $week + $position - $centre;

				// Les voisines hors support ne comptent pas comme des zéros : elles ne
				// comptent pas du tout, et le poids est renormalisé. Sinon les deux
				// semaines de bord seraient artificiellement écrasées.
				if($neighbour >= $first and $neighbour <= $last) {
					$sum += $counts[$neighbour] * $factor;
					$weight += $factor;
				}

			}

			$curve[$week] = ($weight > 0) ? $sum / $weight : 0;

		}

		return [
			'total' => $total,
			'max' => $curve ? max($curve) : 0,
			'curve' => $curve,
			'counts' => $counts,
		];

	}

	protected static function getEmptySerie(): array {

		return [
			'total' => 0,
			'max' => 0,
			'curve' => array_fill(1, 52, 0),
			'counts' => array_fill(1, 52, 0),
		];

	}

	/**
	 * La liste des variétés dans l'ordre demandé, sur le nom ou le nombre de fermes, que `$search`
	 * a déjà borné à ces deux colonnes. Le nom départage deux variétés du même nombre de fermes.
	 */
	public static function sortVarietyList(array $rows, \Search $search): array {

		$sort = $search->buildSort();
		$sign = (first($sort) === SORT_DESC) ? -1 : 1;
		$collator = \L::getCollator();

		usort($rows, fn(array $first, array $second) => match(array_key_first($sort)) {
			'name' => $sign * $collator->compare($first['name'], $second['name']),
			'structures' => ($sign * ($first['structures'] <=> $second['structures'])) ?: $collator->compare($first['name'], $second['name']),
		});

		return $rows;

	}

	/**
	 * La liste des variétés de l'échantillon, sans rien lire en base : les rangées à
	 * VARIETY_STRUCTURES_MIN structures, les plus répandues d'abord, plus le nombre de variétés
	 * sous ce seuil (`under`).
	 *
	 * Une culture compte pour chacune de ses variétés et une fois seulement pour chacune : le
	 * compte se tient par identifiant, une part en double n'y pèse pas.
	 *
	 * Les avis n'y sont pas : ils ne se lisent pas sur l'agrégé, la page les pose à côté.
	 */
	protected static function getVarietyList(\Collection $cCultivation, \Collection $cCultivationVariety): array {

		$cultivations = [];

		foreach($cCultivation as $eCultivation) {
			$cultivations[$eCultivation['id']] = [
				'structure' => $eCultivation['structure']['id'],
				'month' => $eCultivation['month'],
				'mode' => $eCultivation['mode'],
			];
		}

		$varieties = [];

		foreach($cCultivationVariety as $eCultivationVariety) {

			$cultivationId = $eCultivationVariety['cultivation']['id'];

			if(isset($cultivations[$cultivationId]) === FALSE) {
				continue;
			}

			$varietyId = $eCultivationVariety['variety']['id'];

			$varieties[$varietyId] ??= ['name' => $eCultivationVariety['name'], 'cultivations' => []];
			$varieties[$varietyId]['cultivations'][$cultivationId] = $cultivations[$cultivationId];

		}

		$rows = [];
		$under = 0;

		foreach($varieties as $varietyId => $variety) {

			$structures = [];
			$structuresByMonth = [];
			$modes = [];

			foreach($variety['cultivations'] as $cultivation) {

				$structures[$cultivation['structure']] = TRUE;
				$structuresByMonth[$cultivation['month']][$cultivation['structure']] = TRUE;

				$modes[$cultivation['mode']] = ($modes[$cultivation['mode']] ?? 0) + 1;

			}

			if(count($structures) < CultivationSetting::VARIETY_STRUCTURES_MIN) {
				$under++;
				continue;
			}

			$months = array_fill(1, 12, 0);

			foreach($structuresByMonth as $month => $structuresMonth) {

				if(count($structuresMonth) >= CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN) {
					$months[$month] = count($structuresMonth);
				}

			}

			$modeShares = self::getModeShares($modes);

			$rows[] = [
				'id' => $varietyId,
				'name' => $variety['name'],
				'structures' => count($structures),
				'months' => $months,
				'modes' => $modeShares,
				'greenhouse' => self::getGreenhouseShown($modeShares),
			];

		}

		usort($rows, fn($first, $second) => [$second['structures'], $first['name']] <=> [$first['structures'], $second['name']]);

		return [
			'rows' => $rows,
			'under' => $under,
			'structuresPeak' => ($rows === []) ? 0 : max(array_column($rows, 'structures')),
			// Dès qu'une variété affiche sa part sous abri, la liste lui réserve sa colonne.
			'hasGreenhouse' => self::hasGreenhouse($rows),
		];

	}

	/**
	 * Les cultures rangées par mois d'implantation, de janvier à décembre : l'unité d'un créneau,
	 * sur laquelle se comptent ses seuils.
	 */
	protected static function getTimingsByMonth(array $timings): array {

		$grouped = [];

		foreach($timings as $timing) {
			$grouped[$timing['month']][] = $timing;
		}

		ksort($grouped);

		return $grouped;

	}

	/**
	 * La fiche d'une variété dans l'échantillon que les filtres de la page laissent.
	 */
	public static function getVarietySheet(\reference\Plant $ePlant, \reference\PlantVariety $ePlantVariety, array $filters, ?int $bedWidthStructure): array {

		$cCultivation = CultivationLib::getByVariety($ePlant, $ePlantVariety, $filters['action']);

		return self::getVarietySheetOn($cCultivation, $filters, $bedWidthStructure);

	}

	/**
	 * Le calcul de la fiche sur les cultures d'une variété, sans rien lire en base.
	 *
	 * Sous VARIETY_STRUCTURES_MIN structures, rien que `shown` à FAUX. Le plancher de délai se
	 * calcule ici sur la variété et non sur l'espèce : mesuré le 2026-11-05 sur les 1 764 mois
	 * du parc, le délai change sur 25, dont 19 d'une semaine.
	 *
	 * Un créneau porte les médianes de son implantation, de sa pépinière quand elle en a une, de sa
	 * première et de sa dernière récolte, que la fiche dessine en escalier, sans courbe, et sous
	 * tout filtre de la page : ce qu'on déduirait en soustrayant deux vues filtrées est un risque
	 * écarté le 2026-11-05. Le délai est l'écart de ces médianes, celui que la frise dessine,
	 * et non la médiane des écarts. La récolte ne se date qu'à VARIETY_MONTH_STRUCTURES_MIN
	 * structures qui la déclarent à la semaine.
	 */
	protected static function getVarietySheetOn(\Collection $cCultivation, array $filters, ?int $bedWidthStructure): array {

		// « Toutes les largeurs » ne désigne aucune planche : la fiche, qui en montre une, revient à celle de la structure.
		$bedWidth = ($filters['bedWidth'] === CultivationSetting::BED_WIDTH_ALL) ? $bedWidthStructure : $filters['bedWidth'];

		$cCultivation = self::findByFilters($cCultivation, $filters);

		$timings = self::findByGapFloor(self::getTimings($cCultivation, $filters['action']));

		if(self::countStructures($timings) < CultivationSetting::VARIETY_STRUCTURES_MIN) {
			return ['shown' => FALSE];
		}

		$structures = self::countStructures($timings);

		return [
			'shown' => TRUE,
			'structures' => $structures,
			'cultivations' => count($timings),
		] + self::getSheetCalendar($timings, NULL) + [
			'conduct' => CultivationConductLib::getVarietyConduct($cCultivation, $bedWidth, $bedWidthStructure),
			'bedWidths' => CultivationConductLib::getBedWidthGroup($bedWidth),
		];

	}

	/**
	 * Le calendrier d'une fiche : ses créneaux par mois, puis par semaine d'implantation, et la part de chaque mode.
	 *
	 * Avec `$kept`, les créneaux que l'espèce garde (`getSlots()`), c'est le calendrier de l'espèce en forme de fiche : un
	 * mois n'y a de créneau que si l'espèce en garde un à son seuil, plus haut que celui d'une variété, et chaque créneau
	 * reprend les variétés que l'espèce y compte. Un mois gardé par l'espèce réunit au moins SLOT_STRUCTURES_MIN fermes,
	 * donc il passe toujours le seuil du mois d'une fiche.
	 */
	protected static function getSheetCalendar(array $timings, ?array $kept): array {

		$keptByMonth = ($kept === NULL) ? NULL : array_column($kept, NULL, 'month');

		$slots = [];

		foreach(self::getTimingsByMonth($timings) as $month => $cTiming) {

			if(self::countStructures($cTiming) < CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN) {
				continue;
			}

			if($keptByMonth !== NULL and array_key_exists($month, $keptByMonth) === FALSE) {
				continue;
			}

			$slot = ['month' => $month] + self::getSheetSlot($cTiming);

			if($keptByMonth !== NULL) {
				$slot['varieties'] = $keptByMonth[$month]['varieties'];
			}

			$slots[] = $slot;

		}

		$hasSeedling = (array_filter($slots, fn(array $slot) => $slot['medianSeedling'] !== NULL) !== []);

		return [
			// Des parts de cultures et non de fermes : une ferme cultive souvent la variété des deux façons, et des parts de fermes ne feraient pas cent.
			'modes' => self::getModeShares(self::countModes($timings)),
			'slots' => $slots,
			'weeks' => self::getSheetWeeks($timings, $keptByMonth),
			// Les semaines de chaque colonne de la frise, celles dont les cultures portent ce mois.
			'weeksByMonth' => CultivationProjectionLib::getWeeksByMonth(),
			'structuresPeak' => ($slots === []) ? 0 : max(array_column($slots, 'structures')),
			// La phrase des semaines ne dit le semis non daté que si un autre créneau le date.
			'hasSeedling' => $hasSeedling,
		];

	}

	/**
	 * Les créneaux d'une fiche par semaine d'implantation, que la frise montre sous le pointeur, aux seuils du mois :
	 * VARIETY_MONTH_STRUCTURES_MIN, et sur l'espèce la part de isSlotShown() sur tout l'échantillon, dans un mois que
	 * l'espèce garde. Une semaine sous ces seuils n'a pas de créneau, et la frise montre celui de son mois.
	 *
	 * Une semaine ne porte ni variétés, ni nombre de cultures, ni part sous abri : une culture n'a qu'une semaine, et le
	 * mois moins ses semaines montrées rendrait le compte, puis le mode, des cultures d'une semaine tue. Ses parts de
	 * mode ne servent qu'au mode de la série que le Lib choisit pour elle.
	 */
	protected static function getSheetWeeks(array $timings, ?array $keptByMonth): array {

		$structuresTotal = self::countStructures($timings);

		$grouped = [];

		foreach($timings as $timing) {
			$grouped[$timing['startWeek']][] = $timing;
		}

		ksort($grouped);

		$weeks = [];

		foreach($grouped as $week => $cTiming) {

			$structures = self::countStructures($cTiming);
			$month = CultivationProjectionLib::getMonth($week);

			if($structures < CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN) {
				continue;
			}

			if(
				$keptByMonth !== NULL and (
					self::isSlotShown($structures, $structuresTotal) === FALSE or
					array_key_exists($month, $keptByMonth) === FALSE
				)
			) {
				continue;
			}

			$slot = self::getSheetSlot($cTiming);
			unset($slot['greenhouse']);

			$weeks[] = ['week' => $week, 'month' => $month] + $slot;

		}

		return $weeks;

	}

	/**
	 * Un créneau de fiche sur ses cultures : ses fermes, la part de chaque mode et les médianes de ses étapes. La
	 * récolte et le semis en pépinière ne se datent qu'à VARIETY_MONTH_STRUCTURES_MIN fermes qui les déclarent.
	 */
	protected static function getSheetSlot(array $cTiming): array {

		$cTimingHarvest = self::findByCeiling($cTiming, 'delay');

		$isDated = (self::countStructures($cTimingHarvest) >= CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN);

		$modes = [];

		foreach($cTiming as $timing) {
			$modes[$timing['mode']] = ($modes[$timing['mode']] ?? 0) + 1;
		}

		$cTimingSeedling = self::findByCeiling($cTiming, 'seedlingGap');

		$isSeedling = (self::countStructures($cTimingSeedling) >= CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN);

		$medianStart = self::getPercentile(array_column($cTiming, 'startWeek'), 0.5);
		$medianHarvestFrom = $isDated ? self::getPercentile(array_column($cTimingHarvest, 'harvestFrom'), 0.5) : NULL;

		$modeShares = self::getModeShares($modes);

		return [
			'structures' => self::countStructures($cTiming),
			'modes' => $modeShares,
			'greenhouse' => self::getGreenhouseShown($modeShares),
			'medianSeedling' => $isSeedling ? self::getPercentile(array_column($cTimingSeedling, 'seedlingIndex'), 0.5) : NULL,
			'medianStart' => $medianStart,
			'medianHarvestFrom' => $medianHarvestFrom,
			'medianHarvestTo' => $isDated ? self::getPercentile(array_column($cTimingHarvest, 'harvestTo'), 0.5) : NULL,
			'delay' => $isDated ? $medianHarvestFrom - $medianStart : NULL,
		];

	}

	protected static function countStructures(array $timings): int {

		return count(array_unique(array_column($timings, 'structureId')));

	}

	/**
	 * Le calendrier d'un échantillon étroit, aux seuils d'une variété : rien sous
	 * VARIETY_STRUCTURES_MIN structures, ni les mois sous VARIETY_MONTH_STRUCTURES_MIN, ni les
	 * semaines sous VARIETY_WEEK_STRUCTURES_MIN.
	 *
	 * L'effectif de la bande d'implantation reste celui de la tête de page et non la somme des
	 * semaines tracées, dont l'écart dirait combien de cultures portent les semaines tues. La
	 * pépinière ne se trace jamais au calendrier : son total dit seulement que l'étape existe.
	 */
	protected static function getSeriesNarrow(array $cultivations, int $seedlingTotal): array {

		$series = [
			'implantation' => self::getEmptySerie(),
			'seedling' => ['total' => $seedlingTotal] + self::getEmptySerie(),
			'harvest' => self::getEmptySerie(),
		];

		if(self::countStructures($cultivations) < CultivationSetting::VARIETY_STRUCTURES_MIN) {
			return $series;
		}

		$grouped = self::getTimingsByMonth($cultivations);

		$counts = ['implantation' => array_fill(1, 52, 0), 'harvest' => array_fill(1, 52, 0)];
		$harvestTotal = 0;

		foreach($grouped as $cTiming) {

			if(self::countStructures($cTiming) < CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN) {
				continue;
			}

			$cTimingHarvest = self::findByCeiling($cTiming, 'delay');
			$cTimingMonth = self::findByMonthHarvest($cTiming);

			$curves = self::getCurvesMasked($cTiming, $cTimingHarvest, $cTimingMonth);

			foreach($curves['implantation'] as $week => $count) {
				$counts['implantation'][$week] += $count;
			}

			// La forme d'une récolte vient des seules cultures datées, celles déclarées au
			// mois s'y répartissent : c'est donc sur elles que le seuil se compte.
			if(
				self::countStructures($cTimingHarvest) >= CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN and
				array_sum($curves['harvest']) > 0
			) {

				foreach($curves['harvest'] as $week => $count) {
					$counts['harvest'][$week] += $count;
				}

				$harvestTotal += count($cTimingHarvest) + count($cTimingMonth);

			}

		}

		$series['implantation'] = self::getSerie($counts['implantation'], count($cultivations));
		$series['harvest'] = self::getSerie($counts['harvest'], $harvestTotal);

		return $series;

	}

	/**
	 * Les cohortes sous un calendrier étroit : une cohorte ne se montre que sur une semaine que le
	 * calendrier trace, et toute autre semaine dit la même phrase. Une semaine tue et une semaine
	 * vide qui parleraient différemment au survol redonneraient le relief que la courbe retire.
	 */
	protected static function getCohortsNarrow(array $cohorts, array $countsImplantation): array {

		foreach($cohorts as $week => $cohort) {

			if($cohort['status'] !== self::COHORT_SHOWN or $countsImplantation[$week] === 0) {
				$cohorts[$week] = ['status' => self::COHORT_FEW];
			}

		}

		return $cohorts;

	}

	/**
	 * Les effectifs par semaine d'un mois, masqués : le rognage et la redistribution des récoltes
	 * au mois restent ceux des créneaux de l'espèce, et le masque se pose sur leurs effectifs. À
	 * la récolte il ne compte que les structures datées, une culture déclarée au mois ne
	 * dessinant pas la forme.
	 */
	protected static function getCurvesMasked(array $cTiming, array $cTimingHarvest, array $cTimingMonth): array {

		$curves = self::getSlotCurves($cTiming, [], $cTimingHarvest, $cTimingMonth);

		$implantation = [];

		foreach($cTiming as $timing) {
			$implantation[$timing['startWeek']][$timing['structureId']] = TRUE;
		}

		$harvest = [];

		foreach($cTimingHarvest as $timing) {
			foreach($timing['harvestWeeks'] as $week) {
				$harvest[$week][$timing['structureId']] = TRUE;
			}
		}

		return [
			'implantation' => self::getCountsMasked($curves['implantation']['counts'], $implantation),
			'harvest' => self::getCountsMasked($curves['harvest']['counts'], $harvest),
		];

	}

	protected static function getCountsMasked(array $counts, array $structuresByWeek): array {

		foreach($counts as $week => $count) {

			if(count($structuresByWeek[$week] ?? []) < CultivationSetting::VARIETY_WEEK_STRUCTURES_MIN) {
				$counts[$week] = 0;
			}

		}

		return $counts;

	}

	/**
	 * Les cultures que les réglages laissent passer.
	 *
	 * Aucune requête ici : tout se joue sur des colonnes déposées par la projection.
	 * Ces filtres sont dans ce Lib et non dans le job de nuit parce qu'ils dépendent
	 * tous d'un seuil de CultivationSetting, et qu'un seuil se déplace sans reconstruction.
	 */
	protected static function findByFilters(\Collection $cCultivation, array $filters): \Collection {

		$cCultivation = self::findByStructureSeries($cCultivation);

		if($cCultivation->empty()) {
			return $cCultivation;
		}

		if($filters['climate'] !== NULL) {

			$cCultivation = self::findByClimate($cCultivation, $filters['climate']);

			if($cCultivation->empty()) {
				return $cCultivation;
			}

		}

		if($filters['altitude'] !== NULL) {

			$cCultivation = self::findByAltitude($cCultivation, $filters['altitude']);

			if($cCultivation->empty()) {
				return $cCultivation;
			}

		}

		if($filters['mode'] !== NULL) {
			$cCultivation = self::findByMode($cCultivation, $filters['mode']);
		}

		return $cCultivation;

	}

	/**
	 * Le climat des fermes qui portent ces cultures, lu sur leur système depuis la bibliothèque et les séries d'une
	 * autre ferme : la liste est celle des cultures de la projection, jamais une valeur de la requête, et seul le
	 * climat en sort, qui choisit les cultures comptées.
	 */
	private static function getClimates(\Collection $cCultivation): array {

		$structures = array_values(array_unique($cCultivation->getColumnCollection('structure')->getIds()));

		return CalendarLib::getClimateByStructures($structures);

	}

	/**
	 * Les cultures des structures de ce climat. La projection ne le porte pas : il se calcule sur la structure, et change sans qu'elle soit reconstruite.
	 */
	protected static function findByClimate(\Collection $cCultivation, string $climate): \Collection {

		$climates = self::getClimates($cCultivation);

		return $cCultivation->find(fn(Cultivation $eCultivation) => ($climates[$eCultivation['structure']['id']] ?? NULL) === $climate);

	}

	/**
	 * Les cultures des structures qui cultivent dans le palier d'altitude demandé.
	 *
	 * L'altitude est celle du système de production, saisie une fois pour la
	 * structure : une culture n'en porte pas. Celles qui ne l'ont pas renseignée
	 * sortent de l'échantillon — les placer d'office en plaine reviendrait à inventer
	 * une donnée sur laquelle la page fait ensuite des médianes.
	 */
	public static function findByAltitude(\Collection $cCultivation, string $altitude): \Collection {

		return $cCultivation->find(fn($eCultivation) => self::isAltitudeIn($eCultivation['altitude'], $altitude));

	}

	private static function isAltitudeIn(?int $value, string $altitude): bool {

		[$min, $max] = CultivationSetting::ALTITUDES[$altitude];

		if($value === NULL) {
			return FALSE;
		}

		return (
			$value >= $min and
			($max === NULL or $value < $max)
		);

	}

	/**
	 * Les cultures des fermes qui se servent vraiment de l'outil.
	 *
	 * Une ferme qui n'a monté qu'une poignée de séries est en train d'essayer le
	 * logiciel, pas de décrire sa saison : ses semaines sont des valeurs par défaut
	 * qu'elle n'a jamais reprises, et elles pèsent ici du même poids que celles d'une
	 * ferme qui planifie tout son maraîchage.
	 *
	 * Le tri se fait sur la ferme entière et non sur l'espèce regardée : c'est l'usage
	 * général de l'outil qui dit si la saisie est sérieuse, et une ferme installée n'a
	 * de toute façon qu'une ou deux séries d'aubergines.
	 */
	protected static function findByStructureSeries(\Collection $cCultivation): \Collection {

		return $cCultivation->find(fn($eCultivation) => $eCultivation['structureSeries'] > CultivationSetting::STRUCTURE_SERIES_MIN);

	}

	/**
	 * Les cultures dont la série est conduite dans le mode demandé.
	 *
	 * Une série `mix` est retenue dans les deux modes, elle mélange abri et plein
	 * champ.
	 */
	protected static function findByMode(\Collection $cCultivation, string $mode): \Collection {

		return $cCultivation->find(fn($eCultivation) => self::isModeIn($eCultivation['mode'], $mode));

	}

	private static function isModeIn(?string $value, string $mode): bool {

		return in_array($value, [$mode, \series\Series::MIX], TRUE);

	}

	/**
	 * Réduit chaque ligne de la projection à sa place dans l'année.
	 *
	 * La projection dépose des valeurs brutes ; c'est ici que les réglages s'y
	 * appliquent. Deux d'entre eux décident si une étape a le droit d'exister :
	 * l'origine du plant pour la pépinière, la précision de la déclaration pour la
	 * récolte. Une culture écartée d'une étape reste comptée dans son créneau, elle
	 * cesse seulement d'alimenter cette étape.
	 */
	protected static function getTimings(\Collection $cCultivation, ?string $action): array {

		$timings = [];

		foreach($cCultivation as $eCultivation) {

			$startWeek = $eCultivation['startWeek'];

			// La question de la pépinière ne se pose qu'en plantation : un semis direct
			// n'en a pas. La colonne est remplie dès que la culture déclare un plant
			// produit sur place, c'est la vue qui décide de la lire.
			$seedlingIndex = ($action === \series\Cultivation::PLANTING) ? $eCultivation['seedlingIndex'] : NULL;

			// Un écart d'une semaine ou moins entre le semis et la mise en place ne
			// décrit aucun légume repiqué, et un écart de plus d'un semestre ne décrit
			// plus la même culture. Hors de ces bornes, l'écart est laissé vide plutôt
			// que de tirer les médianes.
			$seedlingGap = ($seedlingIndex !== NULL) ? $startWeek - $seedlingIndex : NULL;

			if(
				$seedlingGap !== NULL and (
					$seedlingGap < CultivationSetting::SEEDLING_GAP_MIN or
					$seedlingGap > CultivationSetting::SEEDLING_GAP_MAX
				)
			) {
				$seedlingGap = NULL;
			}

			// HARVEST_WEEKLY_ONLY à FALSE, une récolte déclarée au mois vaut pour les
			// intervalles comme une récolte à la semaine. Une récolte qui commence avant
			// l'implantation en sort quel que soit ce réglage.
			$isWeekly = (
				CultivationSetting::HARVEST_WEEKLY_ONLY === FALSE or
				$eCultivation['harvestPeriod'] === \series\Cultivation::WEEK
			);

			// Une récolte ne commence pas avant l'implantation : quand les dates le
			// disent, l'année de l'une d'elles est fausse, et rien ne dit laquelle
			// était voulue. Tout délai serait inventé, la culture sort donc des
			// délais et des bornes.
			$isBeforeStart = ($eCultivation['harvestFrom'] !== NULL and $eCultivation['harvestFrom'] < $startWeek);

			$hasHarvest = ($eCultivation['harvestFrom'] !== NULL and $isWeekly and $isBeforeStart === FALSE);

			// Le réalisé est toujours daté à la semaine, et la projection ne le dépose que sur une
			// saison close (CultivationProjectionLib::getHarvestDone()) : seule la récolte avant
			// l'implantation l'écarte, pour la même raison que le prévisionnel.
			$hasHarvestDone = ($eCultivation['harvestDoneFrom'] !== NULL and $eCultivation['harvestDoneFrom'] >= $startWeek);

			$timings[] = [
				'cultivationId' => $eCultivation['id'],
				// L'identifiant de la culture d'origine sert à départager les égalités.
				// Celui de la ligne de projection ne le pourrait pas : il est réattribué
				// à chaque reconstruction, et l'affichage changerait d'une nuit à l'autre
				// sans qu'aucune donnée ait bougé.
				'seriesCultivationId' => $eCultivation['seriesCultivation'],
				'structureId' => $eCultivation['structure']['id'],
				'month' => $eCultivation['month'],
				'startWeek' => $startWeek,
				'startAction' => $eCultivation['startAction'],
				'mode' => $eCultivation['mode'],
				'altitude' => $eCultivation['altitude'],
				// L'index sert aux médianes et aux écarts, la semaine calendaire au
				// relief : un semis de décembre doit se dessiner en décembre.
				'seedlingIndex' => ($seedlingGap !== NULL) ? $seedlingIndex : NULL,
				'seedlingWeek' => ($seedlingGap !== NULL) ? self::getCalendarWeek($seedlingIndex) : NULL,
				'seedlingGap' => $seedlingGap,
				// Une récolte déclarée au mois a des bornes calées sur des débuts et des
				// fins de mois : elles ne datent rien à la semaine près et fausseraient
				// les intervalles. Ces cultures ne servent donc qu'au comptage, où leur
				// volume compte, jamais aux médianes ni aux délais.
				// Une récolte avant l'implantation est traitée comme une déclaration au
				// mois : ses semaines calendaires restent justes quand son année ne l'est
				// pas. Elle compte donc au relief des récoltes comme elles, tant que
				// HARVEST_WEEKLY_ONLY les y redistribue, et jamais aux délais.
				'period' => $isBeforeStart ? \series\Cultivation::MONTH : $eCultivation['harvestPeriod'],
				'harvestWeeks' => $eCultivation['harvestWeeks'],
				'harvestFrom' => $hasHarvest ? $eCultivation['harvestFrom'] : NULL,
				'harvestTo' => $hasHarvest ? $eCultivation['harvestTo'] : NULL,
				'delay' => $hasHarvest ? $eCultivation['harvestFrom'] - $startWeek : NULL,
				'duration' => $hasHarvest ? $eCultivation['harvestCount'] : NULL,
				'delayDone' => $hasHarvestDone ? $eCultivation['harvestDoneFrom'] - $startWeek : NULL,
				'durationDone' => $hasHarvestDone ? $eCultivation['harvestDoneCount'] : NULL,
			];

		}

		return $timings;

	}
	/**
	 * Les durées estimées d'une espèce pour un itinéraire, semaine d'implantation par semaine
	 * d'implantation, dans le lieu demandé (CultivationDurationLib::getWeeks()).
	 *
	 * Aucune structure n'entre ici : `$place` porte le climat, le palier d'altitude et le mode de
	 * culture regardés, pour qu'une page lue sans compte appelle la même entrée qu'une structure.
	 * Seules les lignes de `$action` sont lues, y compris pour une espèce que la bibliothèque lit
	 * sur ses deux itinéraires (PlantSetting::COMMUNITY_MERGED_PLANTS) : la croissance d'un semis
	 * direct ne dit rien de celle d'une plantation. Le mode filtre toujours, le climat et le palier
	 * sont seulement annotés sur chaque culture, CultivationDurationLib les relâchant mois par mois.
	 * Chaque étape rend dans `structures` l'effectif de l'échantillon qu'elle a retenu dans le mois de
	 * la semaine, et non celui du lieu demandé : les structures dont une culture garde chaque durée de
	 * l'étape après les élagages hauts (CultivationDurationLib::countStepOf()). Le seuil se juge sur ce
	 * même effectif, qui n'est donc jamais sous SLOT_STRUCTURES_MIN à côté d'une durée : c'est le
	 * nombre qu'un écran peut afficher.
	 *
	 * En plantation, `$seedling` ne lit que les cultures de cette origine du plant, NULL réunissant
	 * les deux (CultivationLib::getByPlant()).
	 *
	 * @param array{climate: ?string, altitude: ?string, mode: ?string} $place
	 * @return array<int, array{seedling: ?int, growth: ?int, harvest: ?int, structures: array{seedling: int, harvest: int}, fallback: array{seedling: ?string, harvest: ?string}, harvestSource: ?string}>
	 */
	public static function getDurations(\reference\Plant $ePlant, string $action, array $place, ?string $seedling = NULL): array {

		return CultivationDurationLib::getWeeks(self::getTimingsInPlace($ePlant, $action, $place['mode'], $seedling), $place);

	}

	/**
	 * Les durées d'une espèce dans plusieurs lieux, et la saison de chaque mois d'implantation dans chacun, les
	 * cultures lues une seule fois, chaque échantillon trié et compté une fois : ce que la frise du formulaire de
	 * série reçoit, un lieu par option du menu Source. Un lieu marqué `strict` ne se replie pas : une étape que son
	 * échantillon ne réunit pas seul reste vide, pour que l'option choisie dise bien d'où viennent les durées.
	 *
	 * Les durées ne lisent que les cultures du mode de la série, le mixte des deux côtés (isModeIn()) ; les
	 * saisons les lisent toutes, leur part sous abri en dépend.
	 *
	 * @param array<string, array{climate: ?string, altitude: ?string, strict: bool}> $places
	 * @return array{durations: array<string, array>, seasons: array<string, list<?string>>} les semaines de
	 * CultivationDurationLib::getWeeks() et les mois de getSeasons(), par clé de lieu
	 */
	public static function getDurationsAndSeasonsByPlaces(\reference\Plant $ePlant, string $action, ?string $mode, ?string $seedling, array $places): array {

		$timingsAll = self::getTimingsInPlace($ePlant, $action, NULL, $seedling);

		$timings = ($mode === NULL) ?
			$timingsAll :
			array_values(array_filter($timingsAll, fn(array $timing) => self::isModeIn($timing['mode'], $mode)));

		$durations = [];
		$seasons = [];

		// Les lieux partagent leurs échantillons : toutes les fermes sont le repli de chacun
		$memo = [];

		foreach($places as $key => $place) {

			$weeks = CultivationDurationLib::getWeeks($timings, ['climate' => $place['climate'], 'altitude' => $place['altitude'], 'mode' => $mode], $memo);

			if($place['strict']) {
				$weeks = array_map(CultivationDurationLib::withoutFallback(...), $weeks);
			}

			$durations[$key] = $weeks;
			$seasons[$key] = self::getSeasons($timingsAll, $place);

		}

		return [
			'durations' => $durations,
			'seasons' => $seasons,
		];

	}

	/**
	 * La saison de chaque mois d'implantation dans un lieu, de janvier à décembre (index 0 à 11) : NULL, hors
	 * saison, quand aucun échantillon du lieu ne réunit SLOT_STRUCTURES_MIN fermes dans le mois, et rien d'autre ne
	 * se dit alors du mois ; sinon `Series::GREENHOUSE` quand au moins SEASON_GREENHOUSE_SHARE_MIN % de ses cultures
	 * sont sous abri, le mixte pour moitié (getModeShares()), et `Series::OPEN_FIELD` en deçà.
	 *
	 * Le mois prend le premier échantillon qui passe le seuil, dans l'ordre du repli des durées
	 * (CultivationDurationLib::getSampleFilters()), un lieu `strict` n'essayant que le sien : un mois hors saison
	 * n'a donc jamais de durée, ses durées comptant au plus les fermes de ses échantillons.
	 *
	 * @param array{climate: ?string, altitude: ?string, strict: bool} $place
	 * @return list<?string>
	 */
	protected static function getSeasons(array $timings, array $place): array {

		$filters = CultivationDurationLib::getSampleFilters(['climate' => $place['climate'], 'altitude' => $place['altitude']]);

		if($place['strict']) {
			$filters = array_slice($filters, 0, 1);
		}

		$seasons = array_fill(1, 12, NULL);

		foreach($filters as [, $climate, $altitude]) {

			$months = [];

			foreach($timings as $timing) {

				if($seasons[$timing['month']] === NULL and CultivationDurationLib::isInPlace($timing, $climate, $altitude)) {
					$months[$timing['month']][] = $timing;
				}

			}

			$months = array_filter($months, fn(array $timingsMonth) => self::countStructures($timingsMonth) >= CultivationSetting::SLOT_STRUCTURES_MIN);

			foreach(self::getMonthModes(array_merge(...array_values($months))) as $month => $shares) {
				$seasons[$month] = ($shares[\series\Series::GREENHOUSE] >= CultivationSetting::SEASON_GREENHOUSE_SHARE_MIN) ? \series\Series::GREENHOUSE : \series\Series::OPEN_FIELD;
			}

		}

		return array_values($seasons);

	}

	/**
	 * Les cultures passées d'une espèce dans une structure, pour un itinéraire et, en plantation, une
	 * origine du plant, réduites par getTimings() comme celles de la bibliothèque, chacune à sa semaine
	 * d'implantation et à ses durées. Elles se lisent dans les tables de la structure et non dans
	 * `aggregateCultivation` : une structure qui ne contribue pas à la bibliothèque garde son historique,
	 * et une espèce qu'elle a créée elle-même aussi.
	 *
	 * Seules les saisons closes comptent, la série en cours d'édition exclue : une saison en cours dit
	 * un plan, pas une pratique. Une durée se lit dans le réalisé avant le prévu, comme
	 * CultivationDurationLib::getWeeks() le fait.
	 *
	 * @return list<array{week: int, season: int, seedling: ?int, growth: ?int, harvest: ?int}>
	 */
	public static function getStructureHistory(\structure\Structure $eStructure, \plant\Plant $ePlant, string $action, ?string $seedling, \series\Series $eSeriesExcluded): array {

		$cCultivation = CultivationProjectionLib::buildStructureCultivations($eStructure, $ePlant, $action, $seedling, \Clock::year(), $eSeriesExcluded);

		$history = [];

		foreach(self::getTimings($cCultivation, $action) as $timing) {

			$history[] = [
				'week' => $timing['startWeek'],
				'season' => $cCultivation[$timing['cultivationId']]['season'],
				'seedling' => $timing['seedlingGap'],
				'growth' => $timing['delayDone'] ?? $timing['delay'],
				'harvest' => $timing['durationDone'] ?? $timing['duration'],
			];

		}

		return $history;

	}

	/**
	 * Les cultures d'une espèce pour un itinéraire, réduites par getTimings(), filtrées sur le mode
	 * et annotées de leur climat et de leur palier d'altitude.
	 */
	protected static function getTimingsInPlace(\reference\Plant $ePlant, string $action, ?string $mode, ?string $seedling = NULL): array {

		$cCultivation = self::findByStructureSeries(CultivationLib::getByPlant($ePlant, $action, $seedling));

		if($mode !== NULL) {
			$cCultivation = self::findByMode($cCultivation, $mode);
		}

		$climates = self::getClimates($cCultivation);

		$timings = [];

		foreach(self::getTimings($cCultivation, $action) as $timing) {

			$timing['climate'] = $climates[$timing['structureId']] ?? NULL;
			$timing['altitudeStep'] = self::getAltitude($timing['altitude']);

			$timings[] = $timing;

		}

		return $timings;

	}

	/**
	 * Le palier d'altitude (CultivationSetting::ALTITUDES) d'une altitude, NULL quand elle n'est pas
	 * renseignée.
	 */
	public static function getAltitude(?int $altitude): ?string {

		foreach(array_keys(CultivationSetting::ALTITUDES) as $step) {

			if(self::isAltitudeIn($altitude, $step)) {
				return $step;
			}

		}

		return NULL;

	}

	/**
	 * Ramène un index continu sur les 52 semaines d'une année civile.
	 *
	 * Un index négatif désigne l'année précédente — la pépinière d'un poireau planté
	 * en février —, un index au-delà de 52 l'année suivante.
	 */
	public static function getCalendarWeek(int $index): int {

		return ((($index - 1) % 52) + 52) % 52 + 1;

	}

	/**
	 * Les créneaux, un par mois d'implantation.
	 *
	 * Un créneau ne retient que des médianes et des quartiles : sur des pratiques
	 * aussi dispersées, une moyenne serait tirée par les quelques cultures très
	 * précoces ou très tardives et ne décrirait plus personne.
	 */
	protected static function getSlots(array $timings, \Collection $cCultivationVariety, int $structuresTotal): array {

		$grouped = self::getTimingsByMonth($timings);

		$varietiesByMonth = self::getVarietyByMonth($timings, $cCultivationVariety);

		$kept = [];
		$aside = 0;

		// Les courbes d'espèce sont la somme de celles des créneaux : plafond par
		// créneau et redistribution des récoltes au mois s'y appliquent donc aussi, et
		// le calendrier repose sur exactement le même jeu que les créneaux. Les
		// créneaux sous le seuil d'affichage y comptent quand même — le seuil décide de
		// ce qu'on montre, pas de ce que l'espèce est.
		$counts = [
			'implantation' => array_fill(1, 52, 0),
			'seedling' => array_fill(1, 52, 0),
			'harvest' => array_fill(1, 52, 0),
		];

		$totals = ['implantation' => 0, 'seedling' => 0, 'harvest' => 0];
		$structuresSeedling = [];

		$cohorts = [];

		foreach($grouped as $month => $cTiming) {

			// La pépinière et la récolte perdent leur queue haute, l'implantation non :
			// c'est elle qui définit le créneau, et ses semaines sont déjà celles du
			// mois. L'élagage porte sur l'**écart** à l'implantation et non sur la date
			// absolue : c'est cet écart que la frise affiche, ce sont donc ses valeurs
			// extrêmes qui faussent la lecture.
			$cTimingSeedling = self::findByCeiling($cTiming, 'seedlingGap');
			$cTimingHarvest = self::findByCeiling($cTiming, 'delay');

			// Plant acheté et plant autoproduit se comptent ensemble, et seules les cultures en plant
			// autoproduit portent un semis : le créneau le tait sous le seuil d'un mois de variété, sans
			// quoi le semis d'un créneau de trente fermes pourrait n'être que celui d'une ou deux d'entre
			// elles. La courbe de l'espèce le garde, sous sa propre garde (getCropPlanOn(), getSeriesNarrow()).
			$isSeedlingShown = (self::countStructures($cTimingSeedling) >= CultivationSetting::VARIETY_MONTH_STRUCTURES_MIN);

			$cTimingMonth = self::findByMonthHarvest($cTiming);

			$structures = [];
			$startWeeks = [];
			$harvestFroms = [];
			$harvestTos = [];
			$delays = [];
			$durations = [];
			$seedlingWeeks = [];
			$seedlingGaps = [];
			$modes = [];

			foreach($cTiming as $timing) {

				$structures[$timing['structureId']] = TRUE;
				$startWeeks[] = $timing['startWeek'];

				if($timing['mode'] !== NULL) {
					$modes[$timing['mode']] = ($modes[$timing['mode']] ?? 0) + 1;
				}

			}

			foreach($isSeedlingShown ? $cTimingSeedling : [] as $timing) {
				$seedlingWeeks[] = $timing['seedlingIndex'];
				$seedlingGaps[] = $timing['seedlingGap'];
			}

			foreach($cTimingHarvest as $timing) {
				$harvestFroms[] = $timing['harvestFrom'];
				$harvestTos[] = $timing['harvestTo'];
				$delays[] = $timing['delay'];
				$durations[] = $timing['duration'];
			}

			$curves = self::getSlotCurves($cTiming, $cTimingSeedling, $cTimingHarvest, $cTimingMonth);

			$cohorts = self::addCohorts($cohorts, $cTiming, $cTimingHarvest, $cTimingMonth);

			foreach($curves as $type => $serie) {
				foreach($serie['counts'] as $week => $count) {
					$counts[$type][$week] += $count;
				}
			}

			$totals['implantation'] += count($cTiming);
			$totals['seedling'] += count($cTimingSeedling);
			$totals['harvest'] += count($cTimingHarvest) + count($cTimingMonth);

			foreach($cTimingSeedling as $timing) {
				$structuresSeedling[$timing['structureId']] = TRUE;
			}

			// Sous l'un des deux seuils, le créneau n'est pas supprimé de l'échantillon,
			// il est seulement sorti de la liste : le compte total doit rester juste.
			if(self::isSlotShown(count($structures), $structuresTotal) === FALSE) {
				$aside += count($cTiming);
				continue;
			}

			$modeShares = self::getModeShares($modes);

			$kept[] = [
				'month' => $month,
				'structures' => count($structures),
				'cultivations' => count($cTiming),
				'modes' => $modeShares,
				'greenhouse' => self::getGreenhouseShown($modeShares),
				'curves' => $isSeedlingShown ? $curves : self::getSlotCurves($cTiming, [], $cTimingHarvest, $cTimingMonth),
				'startWeek' => self::getRange($startWeeks, CultivationSetting::RANGE_SHARE_IMPLANTATION),
				'seedlingWeek' => $seedlingWeeks ? self::getRange($seedlingWeeks, CultivationSetting::RANGE_SHARE_SEEDLING) : NULL,
				'seedlingGap' => $seedlingGaps ? self::getPercentile($seedlingGaps, 0.5) : NULL,
				'harvestFrom' => $harvestFroms ? self::getRange($harvestFroms, CultivationSetting::RANGE_SHARE_HARVEST) : NULL,
				'harvestTo' => $harvestTos ? self::getRange($harvestTos, CultivationSetting::RANGE_SHARE_HARVEST) : NULL,
				'delay' => $delays ? self::getPercentile($delays, 0.5) : NULL,
				'duration' => $durations ? self::getPercentile($durations, 0.5) : NULL,
				'varieties' => array_slice($varietiesByMonth[$month] ?? [], 0, CultivationSetting::SLOT_VARIETIES),
			];

		}

		return [
			'kept' => $kept,
			'cohorts' => self::getCohorts($cohorts),
			'cohortsMasked' => self::getCohorts($cohorts, TRUE),
			'aside' => $aside,
			'counts' => $counts,
			'totals' => $totals,
			'structuresSeedling' => count($structuresSeedling),
		];

	}

	/**
	 * Neutralise les délais que la distribution de l'espèce désigne comme
	 * invraisemblables.
	 *
	 * Deux semaines de pépinière pour un poireau, cinq semaines du semis à la récolte
	 * pour une carotte : ce sont des saisies fausses, mais aucune borne fixe ne les
	 * reconnaît, parce que le seuil dépend de l'espèce — et une borne par espèce
	 * demanderait deux cent treize valeurs à maintenir. La distribution les donne.
	 *
	 * Le seuil est calculé sur l'espèce entière et non par créneau : trente cultures
	 * ne suffisent pas à situer un centile, et c'est précisément sur les petits
	 * créneaux que les aberrations pèsent le plus. Un plancher seulement : le haut de
	 * la distribution est saisonnier et se traite dans le créneau, où janvier n'est
	 * comparé qu'à janvier.
	 *
	 * Neutraliser plutôt qu'écarter : la culture reste comptée dans son créneau et
	 * dans le nombre de fermes, elle cesse seulement d'alimenter l'étape en cause.
	 */
	protected static function findByGapFloor(array $cultivations): array {

		foreach(['seedlingGap', 'delay'] as $property) {

			$values = [];

			foreach($cultivations as $timing) {

				if($timing[$property] !== NULL) {
					$values[] = $timing[$property];
				}

			}

			if($values === []) {
				continue;
			}

			$floor = self::getPercentile($values, CultivationSetting::GAP_FLOOR_SHARE / 100);

			foreach($cultivations as $position => $timing) {

				if($timing[$property] === NULL or $timing[$property] >= $floor) {
					continue;
				}

				if($property === 'seedlingGap') {
					$cultivations[$position]['seedlingGap'] = NULL;
					$cultivations[$position]['seedlingIndex'] = NULL;
					$cultivations[$position]['seedlingWeek'] = NULL;
				} else {
					$cultivations[$position]['delay'] = NULL;
					$cultivations[$position]['duration'] = NULL;
					$cultivations[$position]['harvestFrom'] = NULL;
					$cultivations[$position]['harvestTo'] = NULL;
					$cultivations[$position]['harvestWeeks'] = [];
				}

			}

		}

		return $cultivations;

	}

	/**
	 * Rogne les semaines de début et de fin d'une étape où l'effectif est négligeable.
	 *
	 * Une récolte de créneau traîne souvent sur plusieurs semaines avec une ou deux
	 * fermes : dessinées comme le reste, ces semaines allongent la période bien au-delà
	 * de ce qu'elle est. On remonte donc depuis chaque extrémité tant que la semaine
	 * reste sous le seuil, et on s'arrête à la première qui compte.
	 *
	 * Les extrémités seulement : un creux au milieu de la période — une interruption
	 * entre deux vagues de récolte — est un fait qu'il faut montrer, pas une traîne.
	 *
	 * ⚠ Les extrémités ne sont pas les semaines 1 et 52. Une récolte de courgette
	 * implantée en août court de la semaine 44 à la semaine 6 de l'année suivante :
	 * partir de la semaine 1 attaquerait le milieu de la période. Le vrai début est
	 * donc cherché sur le cycle, après le plus long trou de semaines vides.
	 */
	protected static function findByTail(array $counts): array {

		$peak = $counts ? max($counts) : 0;

		if($peak <= 0) {
			return $counts;
		}

		// Deux exigences, le plus fort des deux seuils l'emportant : une part du pic,
		// qui suit l'ampleur du créneau, et un effectif plancher, qui l'empêche de
		// devenir dérisoire sur un petit créneau.
		$threshold = max(
			$peak * CultivationSetting::RELIEF_TAIL_MIN_SHARE / 100,
			CultivationSetting::RELIEF_TAIL_MIN_COUNT
		);

		$start = self::getCycleStart($counts, $threshold);

		if($start === NULL) {
			return $counts;
		}

		// Depuis le début de la période, en avançant sur le cycle.
		for($step = 0; $step < 52; $step++) {

			$week = ($start - 1 + $step) % 52 + 1;

			if($counts[$week] >= $threshold) {
				break;
			}

			$counts[$week] = 0;

		}

		// Puis depuis la fin, en reculant. La fin est la semaine qui précède le début.
		for($step = 1; $step <= 52; $step++) {

			$week = ($start - 1 - $step + 52 * 2) % 52 + 1;

			if($counts[$week] >= $threshold) {
				break;
			}

			$counts[$week] = 0;

		}

		return $counts;

	}

	/**
	 * La semaine où commence une période posée sur le cycle des 52 semaines.
	 *
	 * C'est celle qui suit le plus long creux, un creux étant une suite de semaines
	 * sous le seuil. Sur une période ordinaire ce creux est le reste de l'année et le
	 * début tombe naturellement ; sur une période à cheval sur le Nouvel An il se
	 * trouve au milieu de l'année et le début est retrouvé de la même façon.
	 *
	 * Le seuil plutôt que le vide : une courgette implantée en août compte quelques
	 * fermes en récolte sur les cinquante-deux semaines, si bien qu'aucune semaine
	 * n'est vide et qu'un creux défini par des zéros n'existerait pas. Le seuil, lui,
	 * retrouve le creux hivernal.
	 *
	 * Renvoie NULL quand aucune semaine ne passe sous le seuil : la période fait
	 * vraiment le tour de l'année, elle n'a ni début ni fin à rogner.
	 */
	protected static function getCycleStart(array $counts, float $threshold): ?int {

		$longest = 0;
		$after = NULL;
		$length = 0;

		// Deux tours, pour qu'un creux à cheval sur le Nouvel An soit vu d'un seul tenant.
		for($step = 0; $step < 104; $step++) {

			$week = $step % 52 + 1;

			if($counts[$week] >= $threshold) {
				$length = 0;
				continue;
			}

			$length++;

			if($length > $longest and $length < 52) {
				$longest = $length;
				$after = $week % 52 + 1;
			}

		}

		return $after;

	}

	/**
	 * Les cultures d'un créneau privées de leur queue haute sur une étape donnée.
	 *
	 * Sur cent fermes, les cinq qui attendent le plus longtemps sortent du calcul :
	 * une culture ratée et resemée, un plant qui patiente en godet, une saisie
	 * approximative. Elles étiraient le relief sur la moitié de l'année et faisaient
	 * croire à une pratique étalée là où elle est groupée. Les médianes n'en
	 * souffraient pas, les formes si.
	 *
	 * En haut seulement, et calculé dans le créneau : c'est là que le seuil doit se
	 * juger, une mâche de janvier passant légitimement plus de temps en pépinière
	 * qu'une mâche de juillet. Le bas est tenu par le plancher d'espèce, qui dispose
	 * du grand échantillon dont un créneau de trente cultures manque.
	 *
	 * Arrondi vers le bas : sous vingt cultures il ne retire rien, ce qui est la bonne
	 * réponse quand il n'y a de toute façon pas de queue à parler.
	 */
	public static function findByCeiling(array $cTiming, string $property): array {

		$cTimingSorted = array_values(array_filter($cTiming, fn($timing) => $timing[$property] !== NULL));

		// L'élagage coupe un nombre de cultures, pas une valeur : quand plusieurs
		// cultures portent le délai qui tombe sur la coupe, il faut bien en garder
		// certaines et en écarter d'autres. Les départager sur la culture d'origine rend
		// ce choix arbitraire au moins reproductible — sans quoi le simple ordre des
		// lignes rendues par la base déciderait, et changerait à chaque reconstruction.
		usort($cTimingSorted, fn($a, $b) => [$a[$property], $a['seriesCultivationId']] <=> [$b[$property], $b['seriesCultivationId']]);

		$ceiling = (int)floor(count($cTimingSorted) * CultivationSetting::CEILING_SHARE / 100);

		if($ceiling === 0) {
			return $cTimingSorted;
		}

		return array_slice($cTimingSorted, 0, count($cTimingSorted) - $ceiling);

	}

	/**
	 * Les récoltes déclarées au mois sont écartées des intervalles mais gardées pour le
	 * comptage : elles sont bien réelles, seule leur datation est floue. Une récolte qui
	 * commence avant l'implantation les rejoint, quelle que soit sa déclaration.
	 * HARVEST_WEEKLY_ONLY à FALSE, les récoltes au mois sont déjà dans les récoltes datées
	 * avec leurs bornes, donc rien à redistribuer, les compter ici les compterait deux fois.
	 * Une récolte avant l'implantation, qui n'a pas de bornes, ne compte alors nulle part.
	 */
	protected static function findByMonthHarvest(array $cTiming): array {

		if(CultivationSetting::HARVEST_WEEKLY_ONLY === FALSE) {
			return [];
		}

		return array_values(array_filter(
			$cTiming,
			fn($timing) => $timing['period'] === \series\Cultivation::MONTH and $timing['harvestWeeks'] !== []
		));

	}

	/**
	 * Le profil hebdomadaire d'un créneau : combien de fermes font quoi, semaine
	 * par semaine.
	 *
	 * L'intervalle interquartile décrivait bien le cœur d'un créneau, mais il le
	 * découpait au couteau : la plantation de mars s'arrêtait à la semaine 13 et
	 * celle d'avril reprenait à la 15, laissant un trou là où la pratique est
	 * continue. Un profil rend cette continuité — les créneaux voisins se recouvrent,
	 * parce que c'est ce que font les fermes.
	 *
	 * Le compte est en cultures, comme les courbes d'espèce en tête de page : une
	 * ferme qui échelonne six séries la même semaine pèse donc six fois. C'est un
	 * choix assumé — le relief décrit l'activité, pas le nombre de fermes, et
	 * l'effectif en fermes est donné à part dans l'en-tête du créneau.
	 */
	protected static function getSlotCurves(array $cTiming, array $cTimingSeedling, array $cTimingHarvest, array $cTimingMonth): array {

		$counts = [];

		foreach(['seedling', 'implantation', 'harvest'] as $type) {
			$counts[$type] = array_fill(1, 52, 0);
		}

		foreach($cTiming as $timing) {
			$counts['implantation'][$timing['startWeek']]++;
		}

		foreach($cTimingSeedling as $timing) {
			$counts['seedling'][$timing['seedlingWeek']]++;
		}

		$reference = self::countHarvestWeeks($cTimingHarvest);

		$counts['harvest'] = self::addMonthHarvests($reference, $cTimingMonth, $reference);

		// La pépinière et la récolte perdent leurs traînes : les semaines de début et de
		// fin où presque personne n'est encore, ou déjà, à l'œuvre. L'implantation n'y
		// est pas soumise, elle définit le créneau et tient dans les semaines de son
		// mois.
		foreach(['seedling', 'harvest'] as $type) {
			$counts[$type] = self::findByTail($counts[$type]);
		}

		$curves = [];

		// Lissé, mais borné au support : la courbe démarre et s'arrête sur les semaines
		// réellement occupées, et n'est adoucie qu'entre les deux. L'implantation d'un
		// créneau reste donc dans les semaines de son mois.
		foreach($counts as $type => $weeks) {
			$curves[$type] = self::getSerie($weeks, 0);
		}

		return $curves;

	}

	/**
	 * Les semaines de récolte des cultures datées à la semaine, une entrée par culture
	 * et par semaine.
	 *
	 * Les semaines de récolte sont déjà ramenées sur 1-52 : une récolte qui déborde
	 * sur l'année suivante repasse d'elle-même par janvier, sans avoir à découper quoi
	 * que ce soit.
	 */
	protected static function countHarvestWeeks(array $cTimingHarvest): array {

		$counts = array_fill(1, 52, 0);

		foreach($cTimingHarvest as $timing) {
			foreach($timing['harvestWeeks'] as $week) {
				$counts[$week]++;
			}
		}

		return $counts;

	}

	/**
	 * Ajoute à `$counts` les cultures déclarées au mois.
	 *
	 * Une culture déclarée au mois couvre ses mois d'un bloc, du premier au dernier
	 * jour : répartie telle quelle, elle dessinerait des marches et gonflerait les
	 * bords de mois. Son volume est donc redistribué sur les mêmes semaines, mais au
	 * prorata de `$reference`, le profil des cultures datées à la semaine de son
	 * créneau — le relief garde la forme des fermes précises et l'effectif de toutes.
	 *
	 * Le profil de référence est figé avant toute redistribution, et les apports
	 * s'accumulent à part : les lire dans le tableau qu'on est en train de remplir
	 * ferait répartir chaque culture sur un profil déjà gonflé par les précédentes, et
	 * l'effet se composerait de proche en proche.
	 */
	protected static function addMonthHarvests(array $counts, array $cTimingMonth, array $reference): array {

		$extra = array_fill(1, 52, 0);

		foreach($cTimingMonth as $timing) {

			$weeks = $timing['harvestWeeks'];
			$total = array_sum(array_map(fn($week) => $reference[$week], $weeks));

			foreach($weeks as $week) {

				// Sans profil de référence sur ces semaines — aucune ferme précise n'y
				// récolte — il n'y a rien à imiter : la répartition reste uniforme.
				$extra[$week] += ($total > 0)
					? count($weeks) * $reference[$week] / $total
					: 1;

			}

		}

		foreach($extra as $week => $value) {
			$counts[$week] += $value;
		}

		return $counts;

	}

	/**
	 * Ajoute aux cohortes les cultures d'un créneau qui comptent dans la courbe des
	 * récoltes, rangées par semaine d'implantation.
	 *
	 * Une cohorte, ce sont les cultures implantées la même semaine, et ce qu'on en
	 * montre, c'est quand elles récoltent. Elle est prise sur exactement le jeu de la
	 * courbe des récoltes de l'espèce (plafond de délai du créneau, récoltes au mois
	 * redistribuées sur le profil du créneau), pour que la cohorte survolée et la
	 * courbe qu'elle remplace le temps du survol ne disent pas deux choses. Une
	 * semaine d'implantation peut appartenir à deux créneaux, la S14 à mars et à
	 * avril : ses cultures s'additionnent d'un créneau à l'autre.
	 *
	 * Toute semaine qui porte une implantation a sa cohorte, même sans aucune récolte :
	 * l'écran distingue la semaine où personne n'a rien implanté de celle où trop peu
	 * de structures récoltent pour qu'on en montre quelque chose.
	 *
	 * Les délais jusqu'à la première récolte ne viennent que des récoltes datées à la
	 * semaine, comme ceux des créneaux : une récolte déclarée au mois commence le
	 * premier du mois, quel que soit le jour réel.
	 */
	protected static function addCohorts(array $cohorts, array $cTiming, array $cTimingHarvest, array $cTimingMonth): array {

		$reference = self::countHarvestWeeks($cTimingHarvest);

		$weeks = array_unique(array_column($cTiming, 'startWeek'));

		foreach($weeks as $week) {

			$harvestTimings = array_filter($cTimingHarvest, fn(array $timing) => $timing['startWeek'] === $week);
			$monthTimings = array_filter($cTimingMonth, fn(array $timing) => $timing['startWeek'] === $week);

			$counts = self::addMonthHarvests(self::countHarvestWeeks($harvestTimings), $monthTimings, $reference);

			if(array_key_exists($week, $cohorts) === FALSE) {
				$cohorts[$week] = [
					'counts' => array_fill(1, 52, 0),
					'cultivations' => 0,
					'delays' => [],
					'structureIds' => [],
					'structuresByWeek' => [],
				];
			}

			foreach($harvestTimings as $timing) {

				$cohorts[$week]['delays'][] = $timing['delay'];

				foreach($timing['harvestWeeks'] as $harvestWeek) {
					$cohorts[$week]['structuresByWeek'][$harvestWeek][$timing['structureId']] = TRUE;
				}

			}

			foreach($counts as $harvestWeek => $count) {
				$cohorts[$week]['counts'][$harvestWeek] += $count;
			}

			$cohorts[$week]['cultivations'] += count($harvestTimings) + count($monthTimings);

			foreach(array_merge($harvestTimings, $monthTimings) as $timing) {
				$cohorts[$week]['structureIds'][$timing['structureId']] = TRUE;
			}

		}

		return $cohorts;

	}

	/**
	 * Les cohortes à rendre à la page, une par semaine de l'année : l'effectif, la
	 * courbe, rognée de ses traînes et lissée comme celle de l'espèce, et le délai
	 * médian jusqu'à la première récolte, `NULL` sans récolte datée à la semaine.
	 *
	 * Une cohorte n'est montrée qu'à partir de COHORT_STRUCTURES_MIN structures qui
	 * récoltent : celle d'une seule structure serait son calendrier de récolte, semaine
	 * par semaine. En deçà, la semaine ne rend que son statut, sans aucun chiffre. Les
	 * identifiants ne servent qu'à ce compte et ne sortent pas.
	 *
	 * Masquée, une semaine de récolte de la cohorte se tait sous VARIETY_WEEK_STRUCTURES_MIN, seuil du
	 * calendrier d'un échantillon étroit : une cohorte montrée au survol redonnerait sinon ce qu'il
	 * retire. Son effectif reste celui de ses cultures même si toutes ses semaines se taisent, et son délai
	 * se tait avec la semaine qu'il vise : il redonnerait sinon la semaine que la courbe retire.
	 */
	protected static function getCohorts(array $cohorts, bool $isMasked = FALSE): array {

		$kept = array_fill(1, 52, ['status' => self::COHORT_EMPTY]);

		foreach($cohorts as $week => $cohort) {

			if(count($cohort['structureIds']) < CultivationSetting::COHORT_STRUCTURES_MIN) {
				$kept[$week] = ['status' => self::COHORT_FEW];
				continue;
			}

			$counts = self::findByTail($cohort['counts']);

			if($isMasked) {
				$counts = self::getCountsMasked($counts, $cohort['structuresByWeek']);
			}

			$serie = self::getSerie($counts, $cohort['cultivations']);

			$delay = ($cohort['delays'] === []) ? NULL : self::getPercentile($cohort['delays'], 0.5);

			if($isMasked and $delay !== NULL and $counts[($week + $delay - 1) % 52 + 1] === 0) {
				$delay = NULL;
			}

			$kept[$week] = [
				'status' => self::COHORT_SHOWN,
				'cultivations' => $cohort['cultivations'],
				'max' => $serie['max'],
				'curve' => $serie['curve'],
				'delay' => $delay,
			];

		}

		return $kept;

	}

	/**
	 * Les variétés employées dans chaque créneau, les plus répandues d'abord.
	 *
	 * Le classement se fait au nombre de fermes et non au nombre de cultures : une
	 * ferme qui échelonne dix séries sur la même variété ne doit pas peser dix fois
	 * dans un choix collectif.
	 */
	protected static function getVarietyByMonth(array $timings, \Collection $cCultivationVariety): array {

		$monthByCultivation = [];

		foreach($timings as $timing) {
			$monthByCultivation[$timing['cultivationId']] = $timing['month'];
		}

		// Le regroupement est déjà fait : la projection n'a déposé que des variétés de
		// référence, et deux saisies d'une même semence y portent le même identifiant.
		$structuresByVariety = [];
		$names = [];

		foreach($cCultivationVariety as $eCultivationVariety) {

			$month = $monthByCultivation[$eCultivationVariety['cultivation']['id']] ?? NULL;

			// Une part variétale dont la culture n'a pas survécu aux filtres n'est pas de
			// l'échantillon : c'est ce test, et lui seul, qui restreint les variétés à ce
			// que la page montre.
			if($month === NULL) {
				continue;
			}

			$varietyId = $eCultivationVariety['variety']['id'];

			$structuresByVariety[$month][$varietyId][$eCultivationVariety['structure']['id']] = TRUE;
			$names[$varietyId] = $eCultivationVariety['name'];

		}

		$cVarietyByMonth = [];

		foreach($structuresByVariety as $month => $references) {

			$totals = array_map(count(...), $references);

			// Le classement se coupe à un nombre de variétés : sur un créneau où dix
			// variétés sont employées par le même nombre de fermes, l'ordre décide seul
			// de celles qui s'affichent. Le nom départage, faute de quoi la liste
			// changerait d'une reconstruction à l'autre.
			uksort($totals, fn($a, $b) => [-$totals[$a], $names[$a]] <=> [-$totals[$b], $names[$b]]);

			$cVarietyByMonth[$month] = [];

			foreach($totals as $reference => $total) {

				if($total < CultivationSetting::SLOT_VARIETY_STRUCTURES_MIN) {
					break;
				}

				$cVarietyByMonth[$month][] = [
					// La variété de référence, pour retrouver celle que la structure a
					// déjà sous ce nom ou la lui faire créer.
					'id' => $reference,
					'name' => $names[$reference],
					'structures' => $total,
				];

			}

		}

		return $cVarietyByMonth;

	}

	/**
	 * La répartition d'un créneau entre plein champ et sous abri, en pourcents.
	 *
	 * C'est la question qui se pose avant toute autre sur un créneau précoce : une
	 * plantation de mars n'a pas le même sens dehors ou sous tunnel.
	 *
	 * Deux parts, et deux seulement, qui font exactement cent. La version précédente
	 * en comptait trois, écartait celles sous 5 % et arrondissait chacune dans son
	 * coin : il en sortait des « 52 % / 46 % » dont les six points manquants
	 * n'allaient nulle part.
	 *
	 * Une série « mixte » associe les deux conduites, elle compte donc pour moitié
	 * dans chacune — c'est déjà ainsi que le filtre par mode la traite, en la
	 * retenant des deux côtés. Le complément est calculé par soustraction plutôt
	 * qu'arrondi à son tour, seule façon de garantir la somme.
	 */
	protected static function getModeShares(array $modes): array {

		$total = array_sum($modes);

		if($total === 0) {
			return [];
		}

		$mixed = ($modes[\series\Series::MIX] ?? 0) / 2;
		$openField = (int)round((($modes[\series\Series::OPEN_FIELD] ?? 0) + $mixed) / $total * 100);

		return [
			\series\Series::OPEN_FIELD => $openField,
			\series\Series::GREENHOUSE => 100 - $openField,
		];

	}

	/**
	 * La part sous abri qu'un créneau, une variété ou une espèce écrit, NULL quand il la tait :
	 * jusqu'à `GREENHOUSE_SHOWN_MAX`, et sans culture pour la mesurer. La liste des espèces de
	 * l'accueil lit ses parts dans les résumés mis en cache, d'où une méthode publique.
	 */
	public static function getGreenhouseShown(array $modeShares): ?int {

		if($modeShares === [] or $modeShares[\series\Series::GREENHOUSE] <= CultivationSetting::GREENHOUSE_SHOWN_MAX) {
			return NULL;
		}

		return $modeShares[\series\Series::GREENHOUSE];

	}

	/**
	 * Une ligne au moins écrit sa part sous abri : la colonne ou la rangée qui la porte se garde.
	 */
	private static function hasGreenhouse(array $rows): bool {
		return array_filter($rows, fn(array $row) => $row['greenhouse'] !== NULL) !== [];
	}

	/**
	 * Le cœur d'une série de valeurs : sa médiane et l'intervalle qui l'entoure.
	 *
	 * L'intervalle contient la part de fermes demandée, prise à parts égales de chaque
	 * côté de la médiane — les fermes écartées sont donc les plus précoces et les plus
	 * tardives, en nombre égal. À 100 %, il court du minimum au maximum.
	 */
	protected static function getRange(array $values, int $share): array {

		$margin = (1 - $share / 100) / 2;

		return [
			'from' => self::getPercentile($values, $margin),
			'median' => self::getPercentile($values, 0.5),
			'to' => self::getPercentile($values, 1 - $margin),
		];

	}

	protected static function getPercentile(array $values, float $percentile): int {

		sort($values);

		$position = min(count($values) - 1, (int)floor(count($values) * $percentile));

		return (int)round($values[$position]);

	}

	/**
	 * Le découpage de l'axe des 52 semaines en mois, pour graduer les graphiques.
	 *
	 * Un mois ne compte pas un nombre entier de semaines ISO et la répartition varie
	 * d'une année sur l'autre ; elle est calculée sur l'année en cours, qui est celle
	 * que le lecteur a en tête.
	 */
	protected static function getMonthAxis(): array {

		$months = [];

		for($week = 1; $week <= 52; $week++) {

			$month = CultivationProjectionLib::getMonth($week);

			if(isset($months[$month])) {
				$months[$month]['span']++;
			} else {
				$months[$month] = ['from' => $week, 'span' => 1];
			}

		}

		ksort($months);

		return $months;

	}

}
?>
