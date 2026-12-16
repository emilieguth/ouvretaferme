<?php
namespace aggregate;

/**
 * Les durées d'une culture telles que les structures de OTF les pratiquent : combien de temps
 * en pépinière, de l'implantation à la première récolte, puis en récolte, selon la semaine
 * d'implantation et le lieu.
 *
 * Rien ici n'écrit ni ne requête. Tout se joue sur les cultures que
 * `CultivationCropPlanLib::getDurations()` a lues, réduites par `getTimings()` et annotées de
 * leur climat et de leur palier d'altitude : les seuils de `CultivationSetting` s'y appliquent
 * et se déplacent sans rien reconstruire.
 *
 * Une durée est la médiane des cultures du mois d'implantation et de ses deux voisins, chacune
 * pesée par `MONTH_SMOOTHING_KERNEL`, puis interpolée d'un mois à l'autre pour que la durée
 * suive la semaine. Elle ne se donne qu'à partir de `SLOT_STRUCTURES_MIN` structures dans le
 * mois, comptées sur celles qui portent l'étape : en deçà, l'échantillon perd d'abord son palier
 * d'altitude, puis son climat, puis la durée reste vide. Aucune durée n'est inventée.
 */
class CultivationDurationLib {

	/**
	 * Ce que l'échantillon a perdu pour réunir assez de structures : le palier d'altitude, puis le
	 * climat avec lui.
	 */
	const FALLBACK_ALTITUDE = 'altitude';
	const FALLBACK_CLIMATE = 'climate';

	/**
	 * D'où vient la récolte : du réalisé dès que assez de structures l'ont saisi, sinon du
	 * prévisionnel. Le délai jusqu'à la première récolte et sa durée viennent toujours de la même.
	 */
	const HARVEST_DONE = 'done';
	const HARVEST_EXPECTED = 'expected';

	/**
	 * Les durées de chaque semaine d'implantation, de 1 à 52.
	 *
	 * `fallback` dit, étape par étape, ce que l'échantillon a perdu, et `structures` combien de
	 * structures l'échantillon retenu réunit dans le mois de la semaine, 0 quand l'étape n'a pas de
	 * durée. La croissance et la récolte partagent les leurs, lues sur le même échantillon : une
	 * structure y compte si l'une de ses cultures garde le délai et la durée après leurs élagages
	 * (countStepOf()), et le seuil se juge sur ce même effectif.
	 *
	 * Plusieurs lieux sur les mêmes cultures partagent `$memo` : un échantillon commun à deux lieux, celui
	 * de toutes les fermes par exemple, ne se trie et ne se compte qu'une fois
	 * (CultivationCropPlanLib::getDurationsAndSeasonsByPlaces()). Il ne vaut que pour ces cultures.
	 *
	 * @param array{climate: ?string, altitude: ?string, mode: ?string} $place
	 * @return array<int, array{seedling: ?int, growth: ?int, harvest: ?int, structures: array{seedling: int, harvest: int}, fallback: array{seedling: ?string, harvest: ?string}, harvestSource: ?string}>
	 */
	public static function getWeeks(array $timings, array $place, array &$memo = []): array {

		$samples = self::getSamples($timings, $place, $memo);

		$months = [];

		for($month = 1; $month <= 12; $month++) {
			$months[$month] = self::getMonth($samples, $month, $memo);
		}

		$centers = self::getMonthCenters();

		$weeks = [];

		for($week = 1; $week <= 52; $week++) {
			$weeks[$week] = self::getWeek($months, $centers, $week);
		}

		return $weeks;

	}

	/**
	 * Les durées d'une semaine sans ce que le repli a pris ailleurs que dans le lieu demandé : une
	 * étape repliée devient vide et ne compte plus de structures.
	 */
	public static function withoutFallback(array $week): array {

		if($week['fallback']['seedling'] !== NULL) {
			$week['seedling'] = NULL;
			$week['structures']['seedling'] = 0;
			$week['fallback']['seedling'] = NULL;
		}

		if($week['fallback']['harvest'] !== NULL) {
			$week['growth'] = NULL;
			$week['harvest'] = NULL;
			$week['structures']['harvest'] = 0;
			$week['fallback']['harvest'] = NULL;
			$week['harvestSource'] = NULL;
		}

		return $week;

	}

	/**
	 * Les échantillons de getSampleFilters(), dans son ordre.
	 *
	 * Un échantillon se désigne par son climat et son palier, et ses cultures se rangent une fois par mois
	 * dans `$memo`, sous cette clé.
	 *
	 * @return list<array{fallback: ?string, key: string}>
	 */
	protected static function getSamples(array $timings, array $place, array &$memo): array {

		$samples = [];

		foreach(self::getSampleFilters($place) as [$fallback, $climate, $altitude]) {

			$key = $climate.'|'.$altitude;

			if(isset($memo[$key]) === FALSE) {

				$months = array_fill(1, 12, []);

				foreach($timings as $timing) {

					if(self::isInPlace($timing, $climate, $altitude)) {
						$months[$timing['month']][] = $timing;
					}

				}

				$memo[$key] = ['months' => $months, 'ceilings' => [], 'counts' => [], 'steps' => []];

			}

			$samples[] = ['fallback' => $fallback, 'key' => $key];

		}

		return $samples;

	}

	/**
	 * Le climat et le palier de chaque échantillon, dans l'ordre où on les essaie, avec ce que chacun a perdu :
	 * le lieu demandé, puis sans palier, puis sans climat. Un critère que le lieu ne pose pas n'a rien à
	 * relâcher, son repli n'est pas proposé. Les saisons de la frise (CultivationCropPlanLib::getSeasons())
	 * se replient dans le même ordre que les durées.
	 *
	 * @return list<array{0: ?string, 1: ?string, 2: ?string}> Le repli, le climat et le palier.
	 */
	public static function getSampleFilters(array $place): array {

		$filters = [
			[NULL, $place['climate'], $place['altitude']],
		];

		if($place['altitude'] !== NULL) {
			$filters[] = [self::FALLBACK_ALTITUDE, $place['climate'], NULL];
		}

		if($place['climate'] !== NULL) {
			$filters[] = [self::FALLBACK_CLIMATE, NULL, NULL];
		}

		return $filters;

	}

	/**
	 * Une culture est dans le lieu quand elle en porte le climat et le palier, un critère NULL n'en posant aucun.
	 */
	public static function isInPlace(array $timing, ?string $climate, ?string $altitude): bool {

		return (
			($climate === NULL or $timing['climate'] === $climate) and
			($altitude === NULL or $timing['altitudeStep'] === $altitude)
		);

	}

	/**
	 * Les durées d'un mois d'implantation, chaque étape prise dans le premier échantillon qui
	 * réunit assez de structures pour elle.
	 */
	protected static function getMonth(array $samples, int $month, array &$memo): array {

		$duration = [
			'seedling' => NULL,
			'growth' => NULL,
			'harvest' => NULL,
			'structures' => ['seedling' => 0, 'harvest' => 0],
			'fallback' => ['seedling' => NULL, 'harvest' => NULL],
			'harvestSource' => NULL,
		];

		foreach($samples as ['fallback' => $fallback, 'key' => $key]) {

			$seedling = self::getStepOf($memo[$key], $month, 'seedlingGap');

			if($seedling !== NULL) {
				$duration['seedling'] = $seedling;
				$duration['structures']['seedling'] = self::countStepOf($memo[$key], $month, 'seedlingGap');
				$duration['fallback']['seedling'] = $fallback;
				break;
			}

		}

		foreach($samples as ['fallback' => $fallback, 'key' => $key]) {

			foreach([self::HARVEST_DONE => ['delayDone', 'durationDone'], self::HARVEST_EXPECTED => ['delay', 'duration']] as $source => [$delay, $count]) {

				// Une source ne se retient que si elle donne le délai et la récolte, pour que les deux
				// viennent toujours d'elle, et que si les structures qui gardent l'un et l'autre après
				// leurs élagages atteignent encore le seuil : chacun seul peut l'atteindre sans elles.
				$growth = self::getStepOf($memo[$key], $month, $delay);
				$harvest = self::getStepOf($memo[$key], $month, $count);

				if($growth === NULL or $harvest === NULL) {
					continue;
				}

				$structures = self::countStepOf($memo[$key], $month, $delay, $count);

				if($structures < CultivationSetting::SLOT_STRUCTURES_MIN) {
					continue;
				}

				$duration['growth'] = $growth;
				$duration['harvest'] = $harvest;
				$duration['structures']['harvest'] = $structures;
				$duration['fallback']['harvest'] = $fallback;
				$duration['harvestSource'] = $source;

				break 2;

			}

		}

		return $duration;

	}

	/**
	 * Les structures du mois qui portent chacune des propriétés, après l'élagage haut de chacune :
	 * pour une seule, celles que le seuil compte. Les élagages de deux propriétés peuvent écarter
	 * des cultures différentes, une culture n'est donc comptée que si aucun ne l'a écartée.
	 */
	protected static function countStepOf(array &$sample, int $month, string ...$properties): int {

		$key = $month.'|'.implode('|', $properties);

		if(isset($sample['counts'][$key]) === FALSE) {

			$kept = NULL;

			foreach($properties as $property) {

				$ids = array_fill_keys(array_column(self::getCeiling($sample, $month, $property), 'seriesCultivationId'), TRUE);
				$kept = ($kept === NULL) ? $ids : array_intersect_key($kept, $ids);

			}

			$sample['counts'][$key] = self::countStructures(array_filter($sample['months'][$month], fn(array $timing) => isset($kept[$timing['seriesCultivationId']])));

		}

		return $sample['counts'][$key];

	}

	/**
	 * La médiane pondérée d'une étape sur le mois et ses deux voisins, NULL quand le mois réunit
	 * moins de SLOT_STRUCTURES_MIN structures qui la portent.
	 *
	 * Chaque culture pèse le poids de son mois dans le noyau : un mois voisin de trois cultures
	 * pèse trois fois le bord, pas autant que le mois central. Un voisin vide ne pèse rien.
	 * L'élagage haut se fait mois par mois, comme dans les créneaux de la bibliothèque.
	 */
	protected static function getStep(array $timings, int $month, string $property): ?int {

		// Sur des cultures nues, sans échantillon : c'est la forme qu'éprouve CultivationDuration.t.php

		$sample = ['months' => self::getByMonth($timings), 'ceilings' => [], 'counts' => [], 'steps' => []];

		return self::getStepOf($sample, $month, $property);

	}

	protected static function getStepOf(array &$sample, int $month, string $property): ?int {

		$key = $month.'|'.$property;

		// Une étape sans médiane vaut NULL, que isset() ne distingue pas d'une étape pas encore calculée
		if(array_key_exists($key, $sample['steps'])) {
			return $sample['steps'][$key];
		}

		if(self::countStepOf($sample, $month, $property) < CultivationSetting::SLOT_STRUCTURES_MIN) {
			return $sample['steps'][$key] = NULL;
		}

		$kernel = CultivationSetting::MONTH_SMOOTHING_KERNEL;

		$weighted = [];

		foreach([-1 => $kernel[0], 0 => $kernel[1], 1 => $kernel[2]] as $shift => $weight) {

			foreach(self::getCeiling($sample, ($month + $shift + 11) % 12 + 1, $property) as $timing) {
				$weighted[] = [$timing[$property], $timing['seriesCultivationId'], $weight];
			}

		}

		return $sample['steps'][$key] = self::getWeightedMedian($weighted);

	}

	/**
	 * Les cultures du mois qui portent la propriété, après son élagage haut, triées une fois par échantillon.
	 */
	protected static function getCeiling(array &$sample, int $month, string $property): array {

		return $sample['ceilings'][$month.'|'.$property] ??= CultivationCropPlanLib::findByCeiling($sample['months'][$month], $property);

	}

	/**
	 * La première valeur dont le poids cumulé dépasse la moitié du total, comme getPercentile()
	 * le fait à poids égaux. Les égalités se départagent sur la culture d'origine, pour que le
	 * résultat ne dépende pas de l'ordre des lignes.
	 *
	 * @param list<array{0: int, 1: int, 2: float}> $weighted Valeur, culture d'origine, poids.
	 */
	protected static function getWeightedMedian(array $weighted): int {

		usort($weighted, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

		$half = array_sum(array_column($weighted, 2)) / 2;
		$cumulated = 0.0;

		foreach($weighted as [$value, , $weight]) {

			$cumulated += $weight;

			if($cumulated > $half) {
				return $value;
			}

		}

		return $weighted[array_key_last($weighted)][0];

	}

	/**
	 * Les durées d'une semaine : interpolées entre son mois et le voisin le plus proche de son
	 * centre, sauf quand l'un des deux n'a pas de valeur ou qu'elle ne vient pas du même
	 * échantillon ou de la même source. La semaine garde alors celle de son mois.
	 */
	protected static function getWeek(array $months, array $centers, int $week): array {

		$month = CultivationProjectionLib::getMonth($week);
		$duration = $months[$month];

		if($week >= $centers[$month]) {
			$other = $month % 12 + 1;
			$from = $centers[$month];
			$to = $centers[$other] + ($other === 1 ? 52 : 0);
		} else {
			$other = ($month + 10) % 12 + 1;
			$from = $centers[$other] - ($other === 12 ? 52 : 0);
			$to = $centers[$month];
		}

		$neighbour = $months[$other];
		$share = ($to > $from) ? ($week - $from) / ($to - $from) : 0.0;

		// La part se compte toujours depuis le mois le plus tôt des deux.
		[$first, $second] = ($week >= $centers[$month]) ? [$duration, $neighbour] : [$neighbour, $duration];

		if($first['fallback']['seedling'] === $second['fallback']['seedling']) {
			$duration['seedling'] = self::interpolate($first['seedling'], $second['seedling'], $share) ?? $duration['seedling'];
		}

		if(
			$first['fallback']['harvest'] === $second['fallback']['harvest'] and
			$first['harvestSource'] === $second['harvestSource']
		) {
			$duration['growth'] = self::interpolate($first['growth'], $second['growth'], $share) ?? $duration['growth'];
			$duration['harvest'] = self::interpolate($first['harvest'], $second['harvest'], $share) ?? $duration['harvest'];
		}

		return $duration;

	}

	protected static function interpolate(?int $from, ?int $to, float $share): ?int {

		if($from === NULL or $to === NULL) {
			return NULL;
		}

		return (int)round($from + ($to - $from) * $share);

	}

	/**
	 * La semaine au centre de chaque mois, sur l'année en cours comme
	 * CultivationProjectionLib::getMonth() : un mois de cinq semaines a son centre sur la
	 * troisième, un mois de quatre entre la deuxième et la troisième.
	 *
	 * @return array<int, float>
	 */
	protected static function getMonthCenters(): array {

		return array_map(fn(array $list) => (min($list) + max($list)) / 2, CultivationProjectionLib::getWeeksByMonth());

	}

	protected static function getByMonth(array $timings): array {

		$months = array_fill(1, 12, []);

		foreach($timings as $timing) {
			$months[$timing['month']][] = $timing;
		}

		return $months;

	}

	protected static function countStructures(array $timings): int {

		return count(array_unique(array_column($timings, 'structureId')));

	}

}
?>
