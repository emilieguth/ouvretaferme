<?php
namespace plant;

/**
 * Le prévisionnel financier mois par mois, sur une saison : ce que ses séries mettent en culture, étalé sur les mois
 * où la récolte se vend, et ses objectifs de vente. Une saison déborde sur l'année suivante (un poireau d'hiver, une
 * courge conservée) : ses mois sont ceux de ses ventes, pas ceux d'une année civile.
 *
 * La saison précédente et la suivante se lisent avec elle, pour se dessiner en regard à leurs dates. Tout se lit sans
 * rien écrire : `ForecastLib::getByStructure()` sème le prévisionnel d'une saison vide, et une saison voisine lue
 * par la tête ne doit pas en recevoir.
 */
class ForecastMonthLib {

	/**
	 * `['season' => int, 'plants' => [id d'espèce => [unité => ['planned' => [mois => float], 'plannedUndated' => float,
	 * 'forecast' => float]]], 'previous' => [mois => float], 'next' => [mois => float], 'previousForecast' =>
	 * bool, 'withoutYield' => int, 'mostlyUncultivated' => bool, 'cPlant' => Collection]`, un mois s'écrivant `AAAA-MM`.
	 *
	 * - `planned` : le plan de culture de la saison, mois par mois ;
	 * - `plannedUndated` : le plan de culture des récoltes sans semaine de récolte prévue, qu'aucun mois ne porte ;
	 * - `forecast` : l'objectif de vente de la saison ;
	 * - `previous` et `next` : le plan de culture des saisons voisines, toutes espèces, à leurs dates ;
	 * - `previousForecast` : la saison précédente a au moins un objectif de vente ;
	 * - `withoutYield` : les cultures de la saison sans récolte prévue, faute de rendement ou de surface, hors séries
	 *   clôturées ;
	 * - `mostlyUncultivated` : moins de la moitié des espèces qui ont un objectif de vente sont mises en culture par des
	 *   séries de la saison, et le plan de culture ne dit presque rien de la saison (décidé le 2026-11-30) ;
	 * - `cPlant` : les espèces nommées dans `plants`.
	 *
	 * `$cccCultivation` reprend les cultures de `$season` qu'une page a déjà lues par `CultivationLib::getForForecast()`,
	 * pour ne pas les relire. Les ventes sont hors taxes chez une structure redevable de la TVA : le prix aux particuliers,
	 * saisi TVA comprise, y est ramené par `ForecastLib::getPrivateVatRate()`, que `$privateVatRate` remplace pour qui l'a
	 * déjà lu.
	 *
	 * `$withNeighbours` ajoute `neighbours`, le prévisionnel par espèce des deux saisons voisines
	 * (`spreadNeighbours()`), tiré des lectures déjà faites.
	 */
	public static function getBySeason(\structure\Structure $eStructure, int $season, ?\Collection $cccCultivation = NULL, ?float $privateVatRate = NULL, bool $withNeighbours = FALSE): array {

		$privateVatRate ??= ForecastLib::getPrivateVatRate($eStructure, $eStructure->hasVat());

		$cultivations = [];
		$forecasts = [];
		$cPlant = new \Collection();
		$cPlantCultivated = new \Collection();
		$hidden = [];

		// Une ligne retirée (`hidden`) ne l'est que dans sa saison : les voisines gardent leur plan de culture entier
		foreach([$season - 1, $season, $season + 1] as $seasonRead) {

			$ccForecast = ForecastLib::getReadOnlyByStructure($eStructure, $seasonRead, withHidden: TRUE);

			foreach($ccForecast as $plantId => $cForecast) {

				foreach($cForecast as $unit => $eForecast) {

					if($seasonRead === $season and $eForecast['hidden']) {
						$hidden[$plantId][$unit] = TRUE;
						continue;
					}

					$forecasts[$seasonRead][$plantId][$unit] = $eForecast;

					if($seasonRead === $season) {
						$cPlant[$plantId] = $eForecast['plant'];
					}

				}

			}

			$cccCultivationRead = ($seasonRead === $season and $cccCultivation !== NULL) ?
				$cccCultivation :
				\series\CultivationLib::getForForecast($eStructure, $seasonRead);

			foreach($cccCultivationRead as $ccCultivation) {

				foreach($ccCultivation as $unit => $cCultivation) {

					foreach($cCultivation as $eCultivation) {

						$harvestKept = $eCultivation->getHarvestKept();

						if($harvestKept === NULL) {
							continue;
						}

						$cultivations[] = [
							'season' => $seasonRead,
							'plant' => $eCultivation['plant']['id'],
							'unit' => $unit,
							'harvest' => $harvestKept['harvest'],
							'weeks' => $harvestKept['weeks'],
							'withoutYield' => self::isWithoutYield($eCultivation, $harvestKept['harvest']),
						];

						if($seasonRead === $season and isset($hidden[$eCultivation['plant']['id']][$unit]) === FALSE) {
							$cPlant[$eCultivation['plant']['id']] = $eCultivation['plant'];
						}

						$cPlantCultivated[$eCultivation['plant']['id']] = $eCultivation['plant'];

					}

				}

			}

		}

		$storage = self::getStorage($eStructure, $cPlantCultivated);

		$month = self::spread($season, $cultivations, $forecasts, $storage, $hidden, $privateVatRate);
		$month['cPlant'] = $cPlant->find(fn($ePlant) => array_key_exists($ePlant['id'], $month['plants']));

		if($withNeighbours) {
			$month['neighbours'] = self::spreadNeighbours($season, $cultivations, $forecasts, $storage, $privateVatRate);
		}

		return $month;

	}

	/**
	 * Une culture sans récolte prévue (`$expected`, un rendement ou une récolte) compte parmi les cultures sans rendement
	 * tant que sa série n'est pas clôturée : une série clôturée n'attend plus de saisie. La tuile de la tête, la phrase du
	 * bloc de saison et le badge de chaque espèce (`ForecastLib`) comptent ainsi les mêmes cultures.
	 */
	public static function isWithoutYield(\series\Cultivation $eCultivation, ?float $expected): bool {
		return ($expected === NULL and $eCultivation['series']->isClosed() === FALSE);
	}

	/**
	 * La durée de conservation de chaque espèce, en semaines, `[id d'espèce => int]`, telle que l'outil de paniers la
	 * lit (`toolbox\CompositionLib::getStorage()`), qui la connaît par l'espèce du référentiel que la structure recopie.
	 */
	public static function getStorage(\structure\Structure $eStructure, \Collection $cPlant): array {

		$plantsPlan = [];

		foreach($cPlant as $ePlant) {
			$plantsPlan[$ePlant['id']] = \toolbox\CompositionLib::getPlantPlan($ePlant);
		}

		$storagePlan = \toolbox\CompositionLib::getStorage($eStructure, array_values(array_unique($plantsPlan)));

		$storage = [];

		foreach($plantsPlan as $plantId => $plantPlan) {
			$storage[$plantId] = $storagePlan[$plantPlan]['weeks'] ?? 0;
		}

		return $storage;

	}

	/**
	 * L'étalement, sans base, pour qu'il se teste à la main.
	 *
	 * - `$cultivations` : `[['season' => int, 'plant' => id, 'unit' => string, 'harvest' => ?float, 'weeks' =>
	 *   [semaine ISO, …], 'withoutYield' => bool], …]`, la récolte gardée au plan
	 *   (`series\Cultivation::getHarvestKept()`), de la saison et de ses voisines, et si elle compte parmi les cultures
	 *   sans rendement (`isWithoutYield()`) ;
	 * - `$forecasts` : `[saison => [id d'espèce => [unité => Forecast]]]` ;
	 * - `$storage` : `[id d'espèce => semaines de conservation]` ;
	 * - `$hidden` : `[id d'espèce => [unité => TRUE]]`, les lignes retirées de `$season`, dont les cultures de la saison
	 *   restent comptées sans rendement, puisque la tuile mène aux séries où elles restent, mais sortent du plan de
	 *   culture ;
	 * - `$privateVatRate` : le taux qui ramène hors taxes les prix aux particuliers, zéro pour les garder tels que
	 *   saisis.
	 *
	 * Le plan de culture d'une culture vaut `Forecast::getSales()` sur sa récolte, arrondie comme celle du tableau
	 * (`ForecastLib::calculateHarvestKept()`), et zéro quand sa saison n'a pas de prévisionnel pour
	 * l'espèce, comme une ligne sans prix. Il est réparti à parts égales sur les semaines que la récolte ouvre :
	 * chaque semaine de récolte et les semaines de conservation qui la suivent, comme les fenêtres des paniers
	 * (`toolbox\CompositionLib::getReferenceWindows()`). Une semaine compte dans le mois de son jeudi.
	 */
	public static function spread(int $season, array $cultivations, array $forecasts, array $storage, array $hidden = [], float $privateVatRate = 0.0): array {

		$plants = [];
		$neighbours = [($season - 1) => [], ($season + 1) => []];
		$withoutYield = 0;
		$cultivated = [];

		foreach($cultivations as $cultivation) {

			['season' => $seasonCultivation, 'plant' => $plantId, 'unit' => $unit, 'harvest' => $harvest, 'weeks' => $weeks] = $cultivation;

			$isHidden = ($seasonCultivation === $season and isset($hidden[$plantId][$unit]));

			if($seasonCultivation === $season and $isHidden === FALSE) {
				$cultivated[$plantId] = TRUE;
			}

			if($harvest === NULL) {

				if($seasonCultivation === $season and $cultivation['withoutYield']) {
					$withoutYield++;
				}

				continue;

			}

			if($isHidden) {
				continue;
			}

			$eForecast = $forecasts[$seasonCultivation][$plantId][$unit] ?? new Forecast();

			if($eForecast->empty()) {
				continue;
			}

			$sales = $eForecast->getSales(round($harvest), $privateVatRate);

			// Une récolte sans semaine prévue n'a pas de mois : elle compte dans le total de sa saison, hors des barres,
			// comme la ligne de son espèce la compte (signalé le 2026-12-01)
			if($weeks === []) {

				if($seasonCultivation === $season) {
					$plants[$plantId][$unit] ??= self::getEmpty();
					$plants[$plantId][$unit]['plannedUndated'] += $sales;
				}

				continue;

			}

			$days = self::getOpenDays($weeks, $storage[$plantId] ?? 0);

			foreach($days as $day) {

				$key = substr($day, 0, 7);
				$value = $sales / count($days);

				if($seasonCultivation === $season) {
					$plants[$plantId][$unit] ??= self::getEmpty();
					$plants[$plantId][$unit]['planned'][$key] ??= 0.0;
					$plants[$plantId][$unit]['planned'][$key] += $value;
				} else {
					$neighbours[$seasonCultivation][$key] ??= 0.0;
					$neighbours[$seasonCultivation][$key] += $value;
				}

			}

		}

		$previousForecast = FALSE;

		foreach($forecasts[$season - 1] ?? [] as $forecastsByUnit) {

			foreach($forecastsByUnit as $eForecast) {
				$previousForecast = ($previousForecast or $eForecast['quantity'] !== NULL);
			}

		}

		// Les espèces qui ont un objectif, et parmi elles celles que des séries mettent en culture
		$objectives = [];

		foreach($forecasts[$season] ?? [] as $plantId => $forecastsByUnit) {

			foreach($forecastsByUnit as $unit => $eForecast) {

				if($eForecast['quantity'] === NULL) {
					continue;
				}

				$objectives[$plantId] = isset($cultivated[$plantId]);

				$forecast = $eForecast->getSales($eForecast['quantity'], $privateVatRate);

				if($forecast === 0.0) {
					continue;
				}

				$plants[$plantId][$unit] ??= self::getEmpty();
				$plants[$plantId][$unit]['forecast'] += $forecast;

			}

		}

		foreach($neighbours as $key => $values) {
			ksort($neighbours[$key]);
		}

		return [
			'season' => $season,
			'plants' => $plants,
			'previous' => $neighbours[$season - 1],
			'next' => $neighbours[$season + 1],
			'previousForecast' => $previousForecast,
			'withoutYield' => $withoutYield,
			'mostlyUncultivated' => (count(array_filter($objectives)) * 2 < count($objectives)),
		];

	}

	/**
	 * Le prévisionnel par espèce de la saison précédente et de la suivante, `[saison => [id d'espèce => [unité => …]]]`,
	 * chacune étalée comme `spread()` étale `plants`, sur ses propres cultures et ses propres objectifs, à ses dates.
	 * Le Réalisé y lit ce que les espèces de la saison affichée portent chez ses voisines ; `previous` et `next` de
	 * `spread()` en sont le total, toutes espèces confondues. `getBySeason()` ne retire une ligne que dans sa saison : une
	 * ligne retirée dans une saison voisine y garde son plan de culture, comme dans `previous` et `next`, et son objectif.
	 */
	public static function spreadNeighbours(int $season, array $cultivations, array $forecasts, array $storage, float $privateVatRate = 0.0): array {

		$neighbours = [];

		foreach([$season - 1, $season + 1] as $seasonNeighbour) {

			$neighbours[$seasonNeighbour] = self::spread(
				$seasonNeighbour,
				array_filter($cultivations, fn(array $cultivation) => $cultivation['season'] === $seasonNeighbour),
				$forecasts,
				$storage,
				privateVatRate: $privateVatRate
			)['plants'];

		}

		return $neighbours;

	}

	/**
	 * Les totaux de la tête, sommés sans arrondi, que l'écran arrondit une fois : `['months' => [mois, …], 'planned'
	 * => [mois => float], 'previous' => [mois => float], 'next' => [mois => float], 'plannedTotal' => float,
	 * 'forecastTotal' => float, 'gap' => ?int, 'cPlant' => Collection]`.
	 *
	 * - `months` : l'axe des barres, sans trou. Il commence en janvier de l'année de la saison si la saison précédente
	 *   a un objectif de vente, sinon au premier mois qui porte des euros, et finit au dernier, l'année suivante
	 *   comprise ; un mois de récolte sans euros ne l'allonge pas (décidé le 2026-11-30) ;
	 * - `planned`, `previous` et `next` : la saison et ses voisines sur ces seuls mois, une voisine à ses dates ;
	 *   ce qui sort de l'axe ne se dessine pas ;
	 * - le total du plan de culture compte les récoltes sans semaine prévue, qu'aucun mois ne porte ;
	 * - le total des objectifs compte ceux qu'aucun mois ne porte ; `gap` est l'écart du plan de culture aux objectifs,
	 *   en pour cent arrondi, NULL quand l'objectif ou le plan de culture vaut zéro ;
	 *   `cPlant` porte le plan de culture de chaque espèce dans `planned`, de
	 *   la plus grosse à la plus petite, sans celles qui n'en ont pas.
	 */
	public static function getTotals(array $month): array {

		$plannedByMonth = [];
		$plannedUndated = 0.0;
		$forecastTotal = 0.0;

		$cPlant = $month['cPlant']->find();

		foreach($cPlant as $ePlant) {
			$ePlant['planned'] = 0.0;
		}

		foreach($month['plants'] as $plantId => $byUnit) {

			foreach($byUnit as $values) {

				foreach($values['planned'] as $key => $value) {
					$plannedByMonth[$key] ??= 0.0;
					$plannedByMonth[$key] += $value;
				}

				$cPlant[$plantId]['planned'] += array_sum($values['planned']) + $values['plannedUndated'];
				$plannedUndated += $values['plannedUndated'];
				$forecastTotal += $values['forecast'];

			}

		}

		$cPlant->sort(['planned' => SORT_DESC]);

		$plannedTotal = (float)array_sum($plannedByMonth) + $plannedUndated;

		$months = self::getAxis($month['season'], $plannedByMonth, $month['previousForecast']);

		$onAxis = fn(array $values) => array_map(fn(string $key) => $values[$key] ?? 0.0, array_combine($months, $months));

		return [
			'months' => $months,
			'planned' => $onAxis($plannedByMonth),
			'previous' => $onAxis($month['previous']),
			'next' => $onAxis($month['next']),
			'plannedTotal' => $plannedTotal,
			'forecastTotal' => $forecastTotal,
			'gap' => ($forecastTotal === 0.0 or $plannedTotal === 0.0) ? NULL : (int)round(($plannedTotal - $forecastTotal) / $forecastTotal * 100),
			'cPlant' => $cPlant->find(fn($ePlant) => $ePlant['planned'] > 0),
		];

	}

	/**
	 * Les mois de l'axe, `AAAA-MM`, du premier au dernier sans trou ; aucun quand rien ne porte un euro. Un mois
	 * porte des euros quand il en montre au moins un une fois arrondi, comme la barre qui le dessine.
	 */
	public static function getAxis(int $season, array $plannedByMonth, bool $previousForecast): array {

		$keys = array_keys(array_filter($plannedByMonth, fn(float $value) => round($value) > 0));

		if($keys === []) {
			return [];
		}

		sort($keys);

		$first = $keys[0];
		$last = $keys[count($keys) - 1];

		if($previousForecast) {
			$first = min($first, $season.'-01');
		}

		$months = [];

		for($day = $first.'-01'; substr($day, 0, 7) <= $last; $day = date('Y-m-d', strtotime($day.' + 1 MONTH'))) {
			$months[] = substr($day, 0, 7);
		}

		return $months;

	}

	protected static function getEmpty(): array {

		return [
			'planned' => [],
			'plannedUndated' => 0.0,
			'forecast' => 0.0,
		];

	}

	/**
	 * Le jeudi de chaque semaine que la récolte ouvre, sans doublon : une semaine de conservation qu'ouvrent deux
	 * semaines de récolte ne compte qu'une fois.
	 */
	protected static function getOpenDays(array $weeks, int $storage): array {

		$days = [];

		foreach($weeks as $week) {

			$thursday = week_date_day($week, 4);

			for($position = 0; $position <= $storage; $position++) {
				$day = date('Y-m-d', strtotime($thursday.' + '.$position.' WEEK'));
				$days[$day] = $day;
			}

		}

		return array_values($days);

	}

}
?>
