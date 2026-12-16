<?php
namespace plant;

/**
 * Le réalisé d'une saison du prévisionnel financier : ce que la structure a vendu de chaque espèce, en regard de ses
 * objectifs de vente et de son plan de culture, en euros hors taxes, sans conversion d'unités. Seul le prix moyen aux
 * particuliers d'une structure redevable de la TVA est toutes taxes comprises, comme le prix que la Saisie lui oppose.
 *
 * Le prévisionnel vit dans la base de la structure, les ventes dans la base commune : deux lectures, rapprochées par
 * l'espèce. Rien ne s'écrit, comme dans `ForecastMonthLib` : `ForecastLib::getByStructure()` sèmerait la saison.
 */
class ForecastSoldLib {

	const GOAL = 'goal';
	const WITHOUT = 'without';

	// Les colonnes du tableau par espèce qu'un intitulé trie ; « Cumul des ventes » est une courbe, et les prix moyens
	// des listes par unité
	const SORTS = ['plant', 'forecast', 'planned', 'sold'];

	/**
	 * Le réalisé de la saison, que `compute()` décrit, plus `cPlant`, les espèces de ses deux groupes.
	 *
	 * Les ventes se lisent sur les mois de l'axe de la Saisie (`ForecastMonthLib::getTotals()`), sur l'année de la
	 * saison quand cet axe est vide, et jusqu'au jour même : un mois à venir n'a pas encore de réalisé.
	 */
	public static function getBySeason(\structure\Structure $eStructure, int $season): array {

		$month = ForecastMonthLib::getBySeason($eStructure, $season, withNeighbours: TRUE);
		$months = ForecastMonthLib::getTotals($month)['months'];

		if($months === []) {
			$months = array_map(fn(int $position) => $season.'-'.sprintf('%02d', $position), range(1, 12));
		}

		$startDate = $months[0].'-01';
		$endDate = min(date('Y-m-t', strtotime(end($months).'-01')), \Clock::date());

		$sales = ($startDate <= $endDate) ?
			\selling\AnalyzeLib::getStructurePlantsByMonthBetween($eStructure, $startDate, $endDate) :
			[];

		$prices = [];

		foreach(ForecastLib::getReadOnlyByStructure($eStructure, $season) as $plantId => $cForecast) {

			foreach($cForecast as $unit => $eForecast) {

				$prices[$plantId][\product\UnitLib::getFqnByHarvestUnit($unit)] = [
					\selling\Sale::PRIVATE => $eForecast['privatePrice'],
					\selling\Sale::PRO => $eForecast['proPrice'],
				];

			}

		}

		$cPlant = $month['cPlant'];
		$plantsOutside = array_diff(array_unique(array_column($sales, 'plant')), $cPlant->getIds());

		if($plantsOutside !== []) {

			$cPlant->mergeCollection(
				Plant::model()
					->select(['id', 'fqn', 'name', 'vignette'])
					->whereStructure($eStructure)
					->whereId('IN', $plantsOutside)
					->getCollection(NULL, NULL, 'id'),
				reindex: FALSE
			);

		}

		$names = $cPlant->makeArray(function(Plant $ePlant, &$key) {
			$key = $ePlant['id'];
			return $ePlant['name'];
		});

		$sold = self::compute($months, \Clock::month(), $month['plants'], $prices, $sales, $names, privateIncludingVat: $eStructure->hasVat(), neighbours: $month['neighbours']);
		$sold['cPlant'] = $cPlant;

		return $sold;

	}

	/**
	 * Le tri du tableau, lu de l'adresse. Sans tri, ou sur une colonne inconnue, le tri reste vide : chaque groupe garde
	 * alors l'ordre de `compute()`, et aucun intitulé n'est marqué.
	 */
	public static function getSearch(?string $sort): \Search {

		$search = new \Search(sort: ($sort === '') ? NULL : $sort);

		if($search->getSort() !== NULL) {
			$search->validateSort(self::SORTS);
		}

		return $search;

	}

	/**
	 * Range les espèces de chaque groupe d'après la colonne triée ; l'ordre des groupes ne change pas. Un montant que
	 * l'écran ne montre pas (un prévu absent, un réalisé sans vente) reste en bas dans les deux sens. À valeur égale,
	 * et pour la colonne des espèces, l'ordre des noms.
	 */
	public static function sortGroups(array $groups, \Search $search, \Collection $cPlant): array {

		$sort = $search->buildSort();

		if($sort === NULL) {
			return $groups;
		}

		$property = array_key_first($sort);
		$sign = (first($sort) === SORT_DESC) ? -1 : 1;
		$collator = \L::getCollator();

		$value = fn(array $row): ?float => $row[$property];

		foreach($groups as $group => ['plants' => $plants]) {

			uksort($plants, function(int $first, int $second) use($plants, $property, $sign, $collator, $value, $cPlant) {

				$names = $collator->compare($cPlant[$first]['name'], $cPlant[$second]['name']);

				if($property === 'plant') {
					return $sign * $names;
				}

				$valueFirst = $value($plants[$first]);
				$valueSecond = $value($plants[$second]);

				return (($valueFirst === NULL) <=> ($valueSecond === NULL))
					?: ($sign * ($valueFirst <=> $valueSecond))
					?: $names;

			});

			$groups[$group]['plants'] = $plants;

		}

		return $groups;

	}

	/**
	 * Le calcul, sans base : `ForecastSold.t.php` l'éprouve sur des tableaux écrits à la main.
	 *
	 * - `$months` : les mois de la saison, `AAAA-MM`, sans trou ; `$currentMonth` le mois en cours, au-delà duquel un
	 *   mois n'a pas de réalisé ;
	 * - `$plants` : le prévisionnel par espèce et par unité, déjà hors taxes (`ForecastMonthLib::getBySeason()`) ;
	 * - `$prices` : `[id d'espèce => [fqn de product\Unit => [Sale::PRIVATE => ?float, Sale::PRO => ?float]]]`, les prix
	 *   prévus tels que la Saisie les porte, dans l'unité de vente qui correspond à celle du prévisionnel ;
	 * - `$sales` : les ventes (`selling\AnalyzeLib::getStructurePlantsByMonthBetween()`) ;
	 * - `$names` : `[id d'espèce => nom]`, pour ranger les espèces comme la Saisie ;
	 * - `$privateIncludingVat` : le prix moyen constaté aux particuliers est rendu toutes taxes comprises, sur le montant
	 *   TTC des ventes, pour se comparer au prix aux particuliers de la Saisie d'une structure redevable de la TVA. Les
	 *   montants, eux, restent hors taxes ;
	 * - `$neighbours` : le prévisionnel par espèce des saisons voisines (`ForecastMonthLib::spreadNeighbours()`).
	 *
	 * Rend `['months' => [mois, …], 'groups' => [groupe => ['sold' => float, 'plants' => [id d'espèce => …]]],
	 * 'season' => […], 'totals' => […]]`.
	 *
	 * Une espèce entre dans un seul groupe : `GOAL` si elle a un objectif de vente ou un plan de culture, `WITHOUT` si
	 * elle n'a que des ventes : une espèce absente de la Saisie, masquée, ou qui n'y porte qu'un prix. Une espèce dont
	 * les avoirs effacent les ventes y reste, avec son réalisé nul ou négatif, pour que les groupes fassent le total.
	 * `GOAL` est rangé par nom, comme la Saisie, `WITHOUT` par réalisé décroissant. Chaque espèce porte :
	 * - `forecast` et `planned`, NULL quand ils valent zéro ; `sold`, le réalisé de la saison, NULL sans aucune vente ;
	 * - `plannedToDate` : le plan de culture des mois jusqu'au mois en cours, celui auquel les ventes se comparent,
	 *   NULL quand il vaut zéro : une espèce dont tout le plan est à venir, ou sans mois ;
	 * - `soldCumulated` : le réalisé cumulé mois après mois, NULL après le mois en cours ;
	 * - `prices` : `[Sale::PRIVATE|Sale::PRO => [['unit' => product\Unit, 'price' => float, 'forecast' => ?float], …]]`,
	 *   le prix moyen constaté de chaque unité vendue, celle qui rapporte le plus d'abord, et le prix prévu quand l'unité
	 *   est celle du prévisionnel.
	 *
	 * `season` porte les deux séries du graphique de la saison, mois par mois (`monthly`) et cumulées (`cumulated`),
	 * sur les seules espèces du groupe `GOAL` : `sold` et `planned`, `[mois => ?float]`. L'objectif de vente n'y
	 * entre pas : saisi pour la saison entière, il n'aurait de mois que par une répartition supposée, que le graphique
	 * donnerait à lire comme une donnée. Les tuiles et les lignes le gardent.
	 * Sur chaque mois de l'axe, `planned` ajoute à la saison ce que ces mêmes espèces portent dans les saisons voisines
	 * et qui tombe dans ce mois : la queue de la saison précédente, la tête de la suivante. Les lignes et les tuiles
	 * restent sur la saison.
	 *
	 * `totals` porte les montants des trois tuiles : `forecast`, les objectifs de vente de la saison, `plannedToDate`,
	 * la somme des plans de culture à date des espèces, et `sold`, le réalisé des deux groupes, NULL quand la saison n'a aucune vente.
	 */
	public static function compute(array $months, string $currentMonth, array $plants, array $prices, array $sales, array $names, bool $privateIncludingVat = FALSE, array $neighbours = []): array {

		$monthsEmpty = array_fill_keys($months, 0.0);

		$rows = [];

		foreach($plants as $plantId => $byUnit) {

			$rows[$plantId] = self::getEmpty($monthsEmpty);

			foreach($byUnit as $values) {
				$rows[$plantId]['forecast'] += $values['forecast'];
				$rows[$plantId]['planned'] += array_sum($values['planned']) + $values['plannedUndated'];

				foreach($values['planned'] as $month => $value) {
					if($month <= $currentMonth) {
						$rows[$plantId]['plannedToDate'] += $value;
					}
				}

			}

		}

		foreach($sales as $sale) {

			$plantId = $sale['plant'];

			$rows[$plantId] ??= self::getEmpty($monthsEmpty);
			$rows[$plantId]['sold'] += $sale['amount'];
			$rows[$plantId]['sales'] = TRUE;

			if(array_key_exists($sale['month'], $monthsEmpty)) {
				$rows[$plantId]['soldByMonth'][$sale['month']] += $sale['amount'];
			}

		}

		$amounts = self::getAmounts($sales, $privateIncludingVat);

		$groups = [
			self::GOAL => ['sold' => 0.0, 'plants' => []],
			self::WITHOUT => ['sold' => 0.0, 'plants' => []],
		];

		foreach($rows as $plantId => $row) {

			if($row['forecast'] > 0 or $row['planned'] > 0) {
				$group = self::GOAL;
			} else if($row['sales']) {
				$group = self::WITHOUT;
			} else {
				continue;
			}

			$groups[$group]['sold'] += $row['sold'];
			$groups[$group]['plants'][$plantId] = [
				'forecast' => ($row['forecast'] > 0) ? $row['forecast'] : NULL,
				'planned' => ($row['planned'] > 0) ? $row['planned'] : NULL,
				'plannedToDate' => ($row['plannedToDate'] > 0) ? $row['plannedToDate'] : NULL,
				'sold' => $row['sales'] ? $row['sold'] : NULL,
				'soldCumulated' => self::cumulate($row['soldByMonth'], $currentMonth),
				'prices' => self::getPrices($amounts[$plantId] ?? [], $prices[$plantId] ?? []),
			];

		}

		$collator = \L::getCollator();

		uksort($groups[self::GOAL]['plants'], fn(int $a, int $b) => $collator->compare($names[$a], $names[$b]));

		uasort($groups[self::WITHOUT]['plants'], fn(array $a, array $b) => $b['sold'] <=> $a['sold']);

		$monthly = self::getSeason($monthsEmpty, $currentMonth, $plants, $rows, array_keys($groups[self::GOAL]['plants']), $neighbours);

		return [
			'months' => $months,
			'groups' => $groups,
			'season' => [
				'monthly' => $monthly,
				'cumulated' => [
					'sold' => self::cumulate($monthly['sold'], $currentMonth),
					'planned' => self::cumulate($monthly['planned'], NULL),
				],
			],
			'totals' => self::getTotals($groups),
		];

	}

	private static function getEmpty(array $monthsEmpty): array {

		return [
			'forecast' => 0.0,
			'planned' => 0.0,
			'plannedToDate' => 0.0,
			'sold' => 0.0,
			'sales' => FALSE,
			'soldByMonth' => $monthsEmpty,
		];

	}

	/**
	 * Le cumul mois après mois. Un réalisé s'arrête au mois en cours, et un mois au-delà de `$currentMonth` reste NULL ;
	 * le prévu passe `NULL` et va au bout de la saison.
	 */
	private static function cumulate(array $values, ?string $currentMonth): array {

		$cumulated = [];
		$total = 0.0;

		foreach($values as $month => $value) {

			if($value === NULL or ($currentMonth !== NULL and $month > $currentMonth)) {
				$cumulated[$month] = NULL;
				continue;
			}

			$total += $value;
			$cumulated[$month] = $total;

		}

		return $cumulated;

	}

	/**
	 * Le prix moyen vendu de chaque espèce dans chaque unité de vente, par canal, que la Saisie propose de reprendre
	 * (`ForecastPriceLib`) : `[id d'espèce => [fqn de product\Unit => [Sale::PRIVATE|Sale::PRO => float]]]`. C'est le prix
	 * moyen constaté de l'onglet Réalisé, sur les mêmes ventes et dans la même base ; un canal sans volume vendu n'y
	 * est pas, ni une vente sans unité ou dans une unité propre à la structure.
	 */
	public static function getAveragePrices(array $sales, bool $privateIncludingVat): array {

		$average = [];

		foreach(self::getAmounts($sales, $privateIncludingVat) as $plantId => $amountsByType) {

			foreach(self::getPrices($amountsByType, []) as $type => $prices) {

				foreach($prices as ['unit' => $eUnit, 'price' => $price]) {

					// Une unité propre à la structure n'a pas de fqn : aucune unité du prévisionnel ne lui correspond
					if($eUnit->notEmpty() and $eUnit['fqn'] !== NULL) {
						$average[$plantId][$eUnit['fqn']][$type] = $price;
					}

				}

			}

		}

		return $average;

	}

	/**
	 * Le montant et le volume vendus de chaque espèce, par canal et par unité vendue, tous mois confondus. Le montant
	 * des particuliers est toutes taxes comprises pour `$privateIncludingVat`.
	 */
	private static function getAmounts(array $sales, bool $privateIncludingVat): array {

		$amounts = [];

		foreach($sales as $sale) {

			$unitKey = $sale['unit']->empty() ? 0 : $sale['unit']['id'];

			$amounts[$sale['plant']][$sale['type']][$unitKey] ??= ['unit' => $sale['unit'], 'amount' => 0.0, 'volume' => 0.0];
			$amounts[$sale['plant']][$sale['type']][$unitKey]['amount'] += ($privateIncludingVat and $sale['type'] === \selling\Sale::PRIVATE) ? $sale['amountIncludingVat'] : $sale['amount'];
			$amounts[$sale['plant']][$sale['type']][$unitKey]['volume'] += $sale['volume'];

		}

		return $amounts;

	}

	private static function getPrices(array $amountsByType, array $pricesForecast): array {

		$prices = [
			\selling\Sale::PRIVATE => [],
			\selling\Sale::PRO => [],
		];

		foreach($amountsByType as $type => $amountsByUnit) {

			uasort($amountsByUnit, fn(array $a, array $b) => $b['amount'] <=> $a['amount']);

			foreach($amountsByUnit as ['unit' => $eUnit, 'amount' => $amount, 'volume' => $volume]) {

				if($volume <= 0) {
					continue;
				}

				$fqn = $eUnit->empty() ? NULL : $eUnit['fqn'];

				$prices[$type][] = [
					'unit' => $eUnit,
					'price' => $amount / $volume,
					'forecast' => ($fqn === NULL) ? NULL : ($pricesForecast[$fqn][$type] ?? NULL),
				];

			}

		}

		return $prices;

	}

	/**
	 * Les deux séries de la saison, mois par mois, sur les espèces qui ont un objectif ou un plan de culture. Le plan de
	 * culture des saisons voisines s'ajoute sur les mois de l'axe, pour ces seules espèces.
	 */
	private static function getSeason(array $monthsEmpty, string $currentMonth, array $plants, array $rows, array $plantsGoal, array $neighbours): array {

		$sold = $monthsEmpty;
		$planned = $monthsEmpty;

		foreach($plantsGoal as $plantId) {

			foreach($rows[$plantId]['soldByMonth'] as $month => $value) {
				$sold[$month] += $value;
			}

			foreach($plants[$plantId] as $values) {

				foreach(array_intersect_key($values['planned'], $monthsEmpty) as $month => $value) {
					$planned[$month] += $value;
				}

			}

		}

		foreach($neighbours as $plantsNeighbour) {

			foreach(array_intersect_key($plantsNeighbour, array_flip($plantsGoal)) as $byUnit) {

				foreach($byUnit as $values) {

					foreach(array_intersect_key($values['planned'], $monthsEmpty) as $month => $value) {
						$planned[$month] += $value;
					}

				}

			}

		}

		foreach($sold as $month => $value) {

			if($month > $currentMonth) {
				$sold[$month] = NULL;
			}

		}

		return [
			'sold' => $sold,
			'planned' => $planned,
		];

	}

	private static function getTotals(array $groups): array {

		$forecast = 0.0;
		$plannedToDate = 0.0;
		$sales = FALSE;

		foreach($groups as $group) {

			foreach($group['plants'] as $row) {
				$forecast += $row['forecast'] ?? 0.0;
				$plannedToDate += $row['plannedToDate'] ?? 0.0;
				$sales = ($sales or $row['sold'] !== NULL);
			}

		}

		return [
			'forecast' => $forecast,
			'plannedToDate' => $plannedToDate,
			'sold' => $sales ? $groups[self::GOAL]['sold'] + $groups[self::WITHOUT]['sold'] : NULL,
		];

	}

}
?>
