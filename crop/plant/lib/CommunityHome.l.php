<?php
namespace plant;

/**
 * L'arrivée sur la bibliothèque sans espèce choisie : une ligne par espèce, sur l'année ou sur un mois.
 */
class CommunityHomeLib {

	// Par ordre alphabétique (décidé le 2026-12-16) : on y cherche une espèce par son nom, le nombre de fermes reste un tri au choix.
	private const SORT_DEFAULT = 'name';

	/**
	 * Tout ce que montre l'arrivée, sans rien écrire : le verbe que l'adresse choisit se retient pour le membre dans la
	 * page de www (`MemberLib::setView()`), avant cet appel. Une adresse qui le tait (retour d'une espèce, lien du menu
	 * principal) rouvre sur le dernier retenu, sauf pendant la création d'une série (`seasonCreate`), qui cherche ce
	 * qu'on implante. Le droit sur la structure reste à la charge de l'appelant.
	 */
	public static function getHomePage(\structure\Structure $eStructure, array $input): array {

		$cPlant = CommunityLib::getPlantReference();

		$filters = self::getFiltersHome($eStructure, $input);
		$search = self::getSearch($filters['sortHome']);

		if(
			$filters['harvest'] === NULL and
			$filters['seasonCreate'] === NULL
		) {
			$filters['harvest'] = ($eStructure->getView('viewCommunityHome') === \structure\Member::HARVESTING) ? 1 : NULL;
		}

		return [
			'plants' => $cPlant->count(),
			'structures' => \aggregate\CultivationMonthLib::get()['structures'],
			'filters' => $filters,
			'search' => $search,
			'home' => self::getHome($cPlant, $filters, $search)
		];

	}

	/**
	 * Ce que l'arrivée lit dans l'adresse, et que la page d'une espèce garde pour y revenir.
	 */
	public static function getFilters(array $input, \map\Configuration $eConfiguration): array {

		$month = var_filter($input['month'] ?? NULL, '?int');
		$harvest = var_filter($input['harvest'] ?? NULL, '?int');
		$seasonCreate = var_filter($input['seasonCreate'] ?? NULL, '?int');

		// `harvest=0`, « implantent » choisi dans le menu, se garde comme 0 pour que chaque lien de la page le réécrive :
		// une adresse qui le tait rouvre sur le verbe retenu pour le membre, que la communauté ne retient pas et
		// qu'un autre onglet a pu changer depuis.
		return [
			'month' => ($month !== NULL and $month >= 1 and $month <= 12) ? $month : NULL,
			'harvest' => in_array($harvest, [0, 1], TRUE) ? $harvest : NULL,
			'seasonCreate' => $eConfiguration->checkSeason($seasonCreate) ? $seasonCreate : NULL,
		];

	}

	/**
	 * Tout ce que lit l'arrivée, avec l'échantillon que lit aussi la page d'une espèce. L'implantation et le tri de
	 * l'arrivée y prennent le nom qu'ils portent sur une espèce, `actionHome` et `sortHome`, où `action` est sa
	 * conduite et `sort` le tri de ses variétés.
	 */
	public static function getFiltersHome(\structure\Structure $eStructure, array $input): array {

		return self::getFilters($input, $eStructure->conf(\map\Configuration::class)) + CommunityLib::getHomeFilters($eStructure, [
			'actionHome' => $input['action'] ?? NULL,
			'sortHome' => $input['sort'] ?? NULL,
		] + $input);

	}

	/**
	 * Le seul endroit où se lisent les tris de l'arrivée, sous `sort` chez elle et `sortHome` sur une espèce.
	 */
	public static function getSearch(?string $sort): \Search {

		return new \Search(sort: $sort)->validateSort(['structures', 'name'], self::SORT_DEFAULT);

	}

	/**
	 * Le tri par défaut ne s'écrit pas dans l'adresse.
	 */
	public static function getSortHome(\Search $search): ?string {

		return ($search->getSort() === self::SORT_DEFAULT) ? NULL : $search->getSort();

	}

	/**
	 * Sans mois, l'année. Le droit sur la structure, son adhésion et son consentement restent à la charge de l'appelant, avant toute lecture de l'agrégat.
	 *
	 * Le tableau lu est celui des filtres de l'échantillon, et le repli d'un climat celui de tous les climats sous la même altitude et le même mode, comme sur la page d'une espèce.
	 */
	public static function getHome(\Collection $cPlant, array $filters, \Search $search): array {

		$month = $filters['month'];
		$isHarvest = ($filters['harvest'] === 1);
		$action = $filters['actionHome'];
		$climate = $filters['climate'];

		$table = \aggregate\CultivationMonthLib::get(NULL, $filters['altitude'], $filters['mode']);

		if($climate === NULL) {
			return self::buildHome($cPlant, $table, $month, $isHarvest, $action, $search);
		}

		$propertyConducts = $isHarvest ? 'harvestConducts' : 'conductsHome';

		$tableClimate = \aggregate\CultivationMonthLib::get($climate, $filters['altitude'], $filters['mode']);
		$plantsClimate = self::getPlants($tableClimate, $isHarvest, $action);
		$plantsFallback = [];

		foreach(self::getPlants($table, $isHarvest, $action) as $plantId => $months) {

			$hasRowClimate = (array_key_exists($plantId, $plantsClimate) and self::hasRow($plantsClimate[$plantId], $month));

			if($hasRowClimate or self::hasRow($months, $month) === FALSE) {
				continue;
			}

			// La ligne de tous les climats ouvre sa conduite sous ce climat : elle ne vient au repli que si
			// cette page montre elle aussi tous les climats, sans quoi elle donnerait un nombre que la page n'a pas.
			$conduct = self::getConduct($table, $propertyConducts, $plantId, $month, $action);
			$isPageFallback = (
				array_key_exists($plantId, $tableClimate['views']) === FALSE or
				in_array($conduct, $tableClimate['views'][$plantId], TRUE) === FALSE
			);

			if($isPageFallback) {

				$plantsFallback[$plantId] = TRUE;

				foreach([$isHarvest ? 'harvests' : 'plantsHome', $propertyConducts, 'dominants', 'summaries'] as $property) {
					$tableClimate[$property][$plantId] = $table[$property][$plantId];
				}

			}

		}

		// Un climat sans aucune ligne n'est pas un tableau manquant.
		return ['isAvailable' => self::isAvailable($table)] + self::buildHome($cPlant, $tableClimate, $month, $isHarvest, $action, $search, $plantsFallback, $climate);

	}

	/**
	 * Une espèce hors de $cPlant n'a pas de ligne : la bibliothèque ouvrirait une autre espèce à sa place.
	 */
	public static function buildHome(\Collection $cPlant, array $table, ?int $month, bool $isHarvest, ?string $action, \Search $search, array $plantsFallback = [], ?string $climate = NULL): array {

		$cPlantRow = self::getRows($cPlant, $table, $month, $isHarvest, $action, $search, $plantsFallback);

		return [
			'month' => $month,
			'climate' => $climate,
			'isAvailable' => self::isAvailable($table),
			'cPlant' => $cPlantRow,
			// Dès qu'une espèce affiche sa part sous abri, l'accueil réserve sa colonne, à ses deux tables sous un climat, qui se lisent alors alignées.
			'hasGreenhouse' => $cPlantRow->find(fn($ePlant) => $ePlant['greenhouse'] !== NULL)->notEmpty(),
			// La jauge des fermes se rapporte à l'espèce la plus suivie de la page : les deux tables d'un climat se comparent l'une à l'autre.
			'structuresPeak' => $cPlantRow->empty() ? 0 : max($cPlantRow->getColumn('structures')),
		];

	}

	/**
	 * Un tableau vide sous un filtre est un échantillon vide, pas un tableau manquant : seul celui de l'agrégat entier dit si la nuit l'a écrit.
	 */
	private static function isAvailable(array $table): bool {

		return ($table['summaries'] !== [] or \aggregate\CultivationMonthLib::get()['summaries'] !== []);

	}

	/**
	 * Chaque ligne donne les nombres de la page d'espèce qu'elle ouvre : sur l'année, la conduite la plus
	 * pratiquée et toutes ses fermes ; sur un mois, la conduite de ce mois et les fermes du mois. La part sous
	 * abri est celle des cultures que la ligne compte : celles du créneau sur une implantation du mois, celles
	 * qui récoltent ce mois sur une récolte, toutes sur l'année. Une espèce de $plantsFallback se compte sur tous les climats : elle vient après celles du climat,
	 * sans se comparer à elles. Sous une implantation choisie, chaque ligne compte cette conduite, et l'espèce qui ne la pratique pas n'en a pas.
	 */
	public static function getRows(\Collection $cPlant, array $table, ?int $month, bool $isHarvest, ?string $action, \Search $search, array $plantsFallback = []): \Collection {

		$propertyConducts = $isHarvest ? 'harvestConducts' : 'conductsHome';

		$plants = self::getPlants($table, $isHarvest, $action);

		$cPlantRow = $cPlant->find(fn($ePlant) => (array_key_exists($ePlant['id'], $plants) and self::hasRow($plants[$ePlant['id']], $month)));

		foreach($cPlantRow as $ePlant) {

			$conduct = self::getConduct($table, $propertyConducts, $ePlant['id'], $month, $action);
			$summary = $table['summaries'][$ePlant['id']][$conduct['action']];

			$ePlant['structures'] = ($month === NULL) ? $summary['structures'] : $plants[$ePlant['id']][$month];
			$ePlant['conduct'] = $conduct;
			$ePlant['greenhouse'] = \aggregate\CultivationCropPlanLib::getGreenhouseShown(self::getModes($summary, $month, $isHarvest));
			$ePlant['isFallback'] = array_key_exists($ePlant['id'], $plantsFallback);
			// Sur l'année, sans implantation choisie, la ligne compte la conduite que la page de l'espèce ouvre d'elle-même
			// sous le même échantillon : son lien ne la nomme pas, et le jeton Implantation de la page reste au repos
			// (CommunityMonthUi::urlPlant()). Une espèce en repli compte celle de tous les climats, que la page n'ouvre
			// pas forcément sous le climat regardé : son lien la nomme.
			$ePlant['isConductDefault'] = ($month === NULL and $action === NULL and $ePlant['isFallback'] === FALSE);
			$ePlant['bars'] = CommunityMonthLib::getBars($plants[$ePlant['id']]);

		}

		$sort = $search->buildSort();
		$sign = (first($sort) === SORT_DESC) ? -1 : 1;
		$collator = \L::getCollator();

		$cPlantRow->sort(fn(\reference\Plant $first, \reference\Plant $second) => ($first['isFallback'] <=> $second['isFallback']) ?: match(array_key_first($sort)) {
			'name' => $sign * $collator->compare($first['name'], $second['name']),
			'structures' => ($sign * ($first['structures'] <=> $second['structures'])) ?: $collator->compare($first['name'], $second['name']),
		});

		return $cPlantRow;

	}

	/**
	 * Les fermes de chaque mois, espèce par espèce : sans implantation choisie, la conduite la plus pratiquée de chaque mois, sinon celle qui est choisie.
	 *
	 * @return array<int, array<int, int>>
	 */
	private static function getPlants(array $table, bool $isHarvest, ?string $action): array {

		if($action === NULL) {
			return $table[$isHarvest ? 'harvests' : 'plantsHome'];
		}

		$plants = [];

		foreach($table['summaries'] as $plantId => $summaries) {

			if(array_key_exists($action, $summaries)) {
				$plants[$plantId] = array_replace(array_fill(1, 12, 0), $summaries[$action][$isHarvest ? 'harvests' : 'slots']);
			}

		}

		return $plants;

	}

	private static function getModes(array $summary, ?int $month, bool $isHarvest): array {

		if($month === NULL) {
			return $summary['modes'];
		}

		return $isHarvest ? $summary['harvestModes'][$month] : $summary['slotModes'][$month];

	}

	private static function hasRow(array $months, ?int $month): bool {

		return ($month === NULL) ? (max($months) > 0) : ($months[$month] > 0);

	}

	private static function getConduct(array $table, string $propertyConducts, int $plantId, ?int $month, ?string $action): array {

		if($action !== NULL) {
			return ['action' => $action];
		}

		return ($month === NULL) ? $table['dominants'][$plantId] : $table[$propertyConducts][$plantId][$month];

	}

}
?>
