<?php
namespace quotation;

/**
 * Ce que la fiche d'une cotation sert : sa saison, sa dispersion, sa géographie.
 *
 * Tout part de `Reference`, qui porte un point par jour, par zone et par mode —
 * sauf la distribution, qui a besoin des déclarations une à une et ne vaut donc
 * que pour l'arrêté du jour.
 */
class ChartLib {

	/**
	 * Le nombre de semaines d'une année, sur l'axe des courbes.
	 *
	 * Cinquante-deux tranches de sept jours, pas des semaines ISO : l'axe superpose
	 * deux années, et deux calendriers ISO ne tombent pas sur les mêmes jours. Le
	 * quantième, lui, replace toujours la mi-juillet au même endroit.
	 *
	 * ⚠️ La dernière tranche absorbe 8 jours, 9 une année bissextile : 365 ne se
	 * divise pas par 7. Sans conséquence ici — chaque tranche porte le dernier
	 * arrêté, pas une moyenne — mais une moyenne par tranche y serait plus lissée.
	 */
	const WEEKS = 52;

	/**
	 * L'année en cours et la précédente, semaine par semaine.
	 *
	 * L'année en cours s'arrête à l'arrêté servi ; la précédente va jusqu'en
	 * décembre, et c'est voulu — elle dit ce qui attend la fin de saison.
	 */
	public static function getYears(Quotation $eQuotation, string $date, array $filters): array {

		$year = (int)mb_substr($date, 0, 4);

		return [
			'year' => $year,
			'current' => self::getWeeks($eQuotation, $year, $date, $filters, $date),
			'previous' => self::getWeeks($eQuotation, $year - 1, ($year - 1).'-12-31', $filters, $date),
		];

	}

	/**
	 * Une année en cinquante-deux points.
	 *
	 * La semaine est représentée par son **dernier arrêté**, jamais par une moyenne
	 * des arrêtés de la semaine : des relevés de prix se lisent à une date, et une moyenne
	 * de médianes n'est la médiane de rien.
	 */
	public static function getWeeks(Quotation $eQuotation, int $year, string $until, array $filters, string $date): array {

		$cReference = self::getReferences($eQuotation, $year, $until, $filters);

		$weeks = [];

		for($week = 0; $week < self::WEEKS; $week++) {

			$weeks[$week] = [
				'price' => NULL, 'low' => NULL, 'high' => NULL, 'n' => 0, 'date' => NULL,
				// Une semaine que l'arrêté n'a pas encore atteinte n'est pas hors saison :
				// sans cette distinction, une courbe qui s'arrête en août se lit comme une
				// fin de saison alors qu'on est en août.
				'ahead' => (self::getWeekDate($year, $week) > $date),
			];

		}

		// Le tri est croissant : le dernier arrêté d'une semaine écrase les précédents.
		foreach($cReference as $eReference) {

			$weeks[self::getWeek($eReference['date'])] = [
				'price' => (float)$eReference['price'],
				'low' => self::getRange($eReference, 'Low'),
				'high' => self::getRange($eReference, 'High'),
				'n' => $eReference['structures'],
				'date' => $eReference['date'],
				'ahead' => FALSE,
			];

		}

		return $weeks;

	}

	/**
	 * Les bornes de l'échelle, et ce qu'elles laissent dehors.
	 *
	 * L'échelle s'ancre sur l'année en cours, qui est le sujet — l'année précédente
	 * n'est qu'un repère. Sans cet ancrage, un trimestre ancien à faible effectif
	 * suffit à porter le haut de l'échelle à dix fois le prix courant et à aplatir
	 * toute la courbe au ras du bas.
	 *
	 * L'élargir aux deux années ne marche pas, et pas par mauvais réglage : mesuré
	 * sur ARA en bio professionnel, 2025 tient un trimestre entier au-dessus de
	 * 100 € pour une cotation à 10 €. Ce bloc a exactement la même signature qu'une
	 * saison précédente légitimement trois fois plus basse — un paquet contigu de
	 * points massé à un autre niveau. Aucun seuil ne les sépare, la différence n'est
	 * pas dans la distribution mais dans le sens. Ce qui sort du cadre est donc
	 * **nommé** plutôt que cadré.
	 *
	 * Rend NULL quand il n'y a pas de quoi tracer.
	 */
	public static function getScale(array $years, bool $previous): ?array {

		$bounds = [];
		$medians = [];

		foreach($years['current'] as $week) {

			if($week['price'] !== NULL) {
				$medians[] = $week['price'];
				$bounds[] = $week['low'] ?? $week['price'];
				$bounds[] = $week['high'] ?? $week['price'];
			}

		}

		$series = [];

		if($previous !== FALSE) {
			$series['previous'] = $years['previous'];
		}

		foreach($series as $serie) {

			foreach($serie as $week) {
				if($week['price'] !== NULL) {
					$bounds[] = $week['price'];
				}
			}

		}

		if(count($bounds) < 2 or $medians === []) {
			return NULL;
		}

		[$low, $high] = self::getBounds($bounds, $medians);

		$clipped = [];

		foreach($series as $key => $serie) {
			$clipped[$key] = self::getClipped($serie, $low, $high);
		}

		// Seconde passe : une série écartée ne doit plus peser sur l'échelle. Sans
		// elle, comparer une cotation à 14 € à une cotation à 3 € descendait le bas de
		// l'axe pour une courbe qui, au bout du compte, n'est pas tracée.
		if(array_filter($clipped) !== []) {

			$bounds = [];

			foreach($years['current'] as $week) {

				if($week['price'] !== NULL) {
					$bounds[] = $week['low'] ?? $week['price'];
					$bounds[] = $week['high'] ?? $week['price'];
				}

			}

			foreach($series as $key => $serie) {

				if($clipped[$key] !== NULL) {
					continue;
				}

				foreach($serie as $week) {
					if($week['price'] !== NULL) {
						$bounds[] = $week['price'];
					}
				}

			}

			[$low, $high] = self::getBounds($bounds, $medians);

		}

		return ['low' => $low, 'high' => $high, 'clipped' => $clipped];

	}

	/**
	 * ⚠️ Le rembourrage — `0,92` en bas, `1,06` en haut — n'est pas cosmétique : c'est
	 * lui qui garantit que deux passes suffisent. Une série conservée verse ses
	 * propres prix dans `$bounds`, et la borne retombe donc toujours en deçà de la
	 * valeur qui l'a produite : elle garde au moins un point dans le cadre, et le
	 * resserrement de la seconde passe ne peut pas l'écarter à son tour. Un facteur
	 * ≥ 1 en bas ferait tomber cette garantie et rouvrirait le besoin d'itérer.
	 */
	private static function getBounds(array $bounds, array $medians): array {

		$low = max(min($bounds), min($medians) * 0.5) * 0.92;
		$high = min(max($bounds), max($medians) * 2) * 1.06;

		return [$low, ($high > $low) ? $high : $low + 1];

	}

	/**
	 * Ce qu'une série perd hors du cadre, ou NULL si elle y reste en partie.
	 *
	 * Un tracé qui sort par endroits se lit comme hors échelle. Une série qui en
	 * sort **entièrement** se lit comme absente, et le lecteur conclut qu'il n'y a
	 * pas de données : c'est le message inverse, et c'est le seul cas à signaler.
	 */
	private static function getClipped(array $weeks, float $low, float $high): ?array {

		$prices = [];
		$inside = 0;

		foreach($weeks as $week) {

			if($week['price'] === NULL) {
				continue;
			}

			$prices[] = $week['price'];

			if(!($week['price'] < $low or $week['price'] > $high)) {
				$inside++;
			}

		}

		if($prices === [] or $inside > 0) {
			return NULL;
		}

		return ['count' => count($prices), 'min' => min($prices), 'max' => max($prices)];

	}

	public static function getMonths(Quotation $eQuotation, int $year, string $until, array $filters, string $date): array {

		$cReference = self::getReferences($eQuotation, $year, $until, $filters);

		$months = [];

		for($month = 1; $month <= 12; $month++) {

			$months[$month] = [
				'price' => NULL, 'low' => NULL, 'high' => NULL, 'n' => 0, 'date' => NULL,
				'ahead' => ($year.'-'.sprintf('%02d', $month).'-01' > $date),
			];

		}

		foreach($cReference as $eReference) {

			$months[(int)mb_substr($eReference['date'], 5, 2)] = [
				'price' => (float)$eReference['price'],
				'low' => self::getRange($eReference, 'Low'),
				'high' => self::getRange($eReference, 'High'),
				'n' => $eReference['structures'],
				'date' => $eReference['date'],
				'ahead' => FALSE,
			];

		}

		return $months;

	}

	private static function getReferences(Quotation $eQuotation, int $year, string $until, array $filters): \Collection {

		return Reference::model()
			->select(['date', 'price', 'structures', 'productLow', 'productHigh', 'itemLow', 'itemHigh'])
			->whereQuotation($eQuotation)
			->whereArea($filters['area'])
			->whereLevel(QuotationSetting::getLevel($filters['area']))
			->whereType($filters['type'])
			->whereOrganic($filters['organic'])
			->whereDate('>=', $year.'-01-01')
			->whereDate('<=', $until)
			->sort(['date' => SORT_ASC])
			->getCollection();

	}

	private static function getWeek(string $date): int {
		return min(self::WEEKS - 1, intdiv((int)date('z', strtotime($date)), 7));
	}

	private static function getWeekDate(int $year, int $week): string {
		return date('Y-m-d', strtotime($year.'-01-01 +'.($week * 7).' day'));
	}

	private static function getRange(Reference $eReference, string $suffix): ?float {

		$value = $eReference['product'.$suffix] ?? $eReference['item'.$suffix];

		return ($value === NULL) ? NULL : (float)$value;

	}

	/**
	 * La distribution des déclarations, mise en classes.
	 *
	 * Écrêtée aux déciles — les bornes de la fourchette publiée, ce qui rend les deux
	 * lisibles ensemble. Les queues sont l'endroit où se logent les erreurs de
	 * saisie, et les tracer étire l'échelle sur des valeurs qu'on sait douteuses.
	 *
	 * Rend NULL sous dix déclarations : à ce nombre-là, la forme ne dit que le hasard.
	 *
	 * L'histogramme des prix déclarés, en classes lisibles.
	 *
	 * Huit classes au plus, et non vingt : à vingt, chaque barre porte quelques
	 * déclarations et la silhouette se hérisse de creux qui ne disent rien du marché.
	 *
	 * Les bornes ne sont pas celles du calcul mais celles qu'on sait lire : une classe
	 * va de x,x5 à x,x4 et couvre au moins dix centimes. « 1,15 € – 1,24 € » se
	 * comprend d'un coup d'œil, « 1,1523 € – 1,2416 € » demande un effort pour rien —
	 * et deux fiches voisines montrent alors des classes comparables au lieu de
	 * découpages chacun à sa mesure.
	 *
	 * Conséquence assumée : il peut y avoir **moins de huit barres**. Les classes ne
	 * débordent jamais du 1ᵉʳ ni du 9ᵉ décile — c'est l'intervalle que la fiche
	 * annonce, l'élargir pour faire un compte rond montrerait des prix qu'on a
	 * justement écartés.
	 */
	public static function getBins(array $prices, int $shareLow, int $shareHigh, int $bins = 8): ?array {

		$total = count($prices);

		if($total < 10) {
			return NULL;
		}

		// Les deux parts viennent de l'appelant et ne sont plus 10 % figés de chaque côté :
		// un groupe règle les siennes, et l'axe qui les ignorerait s'étendrait au-delà de
		// la fourchette que la fiche annonce juste au-dessus.
		//
		// ⚠️ En division entière, jamais par une fraction. Ces deux index venaient du même
		// `floor($total * 0.1)` : les recalculer chacun de son côté sur un pourcentage
		// converti en flottant fait diverger le haut du bas dès que la taille est un
		// multiple de dix, `1 - 0.90` ne valant pas `0.10`. Mesuré : 169 axes déplacés sur
		// 5 017 séries, à réglage inchangé.
		$low = $prices[intdiv($total * $shareLow, 100)];
		$high = $prices[$total - 1 - intdiv($total * $shareHigh, 100)];

		if($high <= $low) {
			return NULL;
		}

		// Le pas : un multiple de dix centimes, jamais moins, choisi pour que huit
		// classes couvrent l'intervalle.
		$width = max(0.10, ceil(($high - $low) / $bins / 0.10) * 0.10);

		// La première borne : le premier x,x5 **au-dessus** du premier décile. Prendre
		// celui du dessous ferait commencer l'axe sous un prix qu'on a écarté.
		$low = ceil(($low - 0.05) / 0.10) * 0.10 + 0.05;

		// Autant de classes entières que le neuvième décile en contient, huit au plus.
		$bins = max(1, min($bins, (int)floor(($high - $low) / $width + 1e-9)));

		if($bins < 1 or $low >= $high) {
			return NULL;
		}

		$high = $low + $bins * $width;

		$counts = array_fill(0, $bins, 0);
		$inside = 0;
		$sum = 0.0;
		$squares = 0.0;

		foreach($prices as $price) {

			if($price < $low or $price > $high) {
				continue;
			}

			$counts[max(0, min($bins - 1, (int)floor(($price - $low) / $width)))]++;

			$inside++;
			$sum += $price;
			$squares += $price * $price;

		}

		if($inside === 0) {
			return NULL;
		}

		$deviation = sqrt(max(0, $squares / $inside - ($sum / $inside) ** 2));

		return [
			'low' => $low,
			'high' => $high,
			'width' => $width,
			'counts' => $counts,
			'peak' => max($counts),
			'total' => $total,
			// L'écart-type sert à poser la cloche théorique derrière les barres ; à
			// zéro — tout le monde au même prix — elle dégénérerait en division par
			// zéro, et un plancher vaut mieux qu'un cas particulier dans le tracé.
			'deviation' => max($deviation, $width),
		];

	}

	/**
	 * Le prix en bio et en conventionnel, côte à côte.
	 *
	 * Rend NULL pour un mode qui n'atteint pas le seuil : dire « pas assez de
	 * structures » vaut mieux que tracer une barre sur quatre déclarations.
	 */
	public static function getOrganic(Quotation $eQuotation, string $date, array $filters): array {

		$cReference = Reference::model()
			->select(['organic', 'price', 'structures', 'confidence', 'productLow', 'productHigh', 'itemLow', 'itemHigh'])
			->whereQuotation($eQuotation)
			->whereDate($date)
			->whereArea($filters['area'])
			->whereLevel(QuotationSetting::getLevel($filters['area']))
			->whereType($filters['type'])
			->whereOrganic('IN', [Reference::YES, Reference::NO])
			->getCollection();

		$modes = [Reference::YES => NULL, Reference::NO => NULL];

		foreach($cReference as $eReference) {

			$modes[$eReference['organic']] = [
				'price' => (float)$eReference['price'],
				'low' => self::getRange($eReference, 'Low'),
				'high' => self::getRange($eReference, 'High'),
				'n' => $eReference['structures'],
				'confidence' => $eReference['confidence'],
			];

		}

		return $modes;

	}

	/**
	 * Le prix de chaque région, pour la carte et le classement.
	 *
	 * Les régions fermées à la lecture sont écartées : elles alimentent l'historique
	 * mais n'ont pas à s'afficher.
	 */
	public static function getRegions(Quotation $eQuotation, string $date, array $filters): array {

		$cReference = Reference::model()
			->select(['area', 'price', 'structures', 'confidence'])
			->whereQuotation($eQuotation)
			->whereDate($date)
			->whereLevel(Reference::REGION)
			->whereType($filters['type'])
			->whereOrganic($filters['organic'])
			->getCollection();

		$regions = [];

		foreach(QuotationSetting::getRegions() as $code => $name) {
			$regions[$code] = ['code' => $code, 'name' => $name, 'price' => NULL, 'n' => 0, 'confidence' => NULL];
		}

		foreach($cReference as $eReference) {

			if(isset($regions[$eReference['area']]) === FALSE) {
				continue;
			}

			$regions[$eReference['area']] = [
				'code' => $eReference['area'],
				'name' => $regions[$eReference['area']]['name'],
				'price' => (float)$eReference['price'],
				'n' => $eReference['structures'],
				'confidence' => $eReference['confidence'],
			];

		}

		uasort($regions, function($a, $b) {

			if(($a['price'] === NULL) !== ($b['price'] === NULL)) {
				return ($a['price'] === NULL) ? 1 : -1;
			}

			return ($b['price'] ?? 0) <=> ($a['price'] ?? 0);

		});

		return $regions;

	}


	/**
	 * Le prix national du jour, référence à laquelle les régions se comparent.
	 *
	 * C'est bien le national et non la plus chère des régions : une région se lit
	 * au-dessus ou en dessous de la France, pas au-dessous de la Bretagne.
	 */
	public static function getCountry(Quotation $eQuotation, string $date, array $filters): ?array {

		$eReference = Reference::model()
			->select(['price', 'structures', 'confidence'])
			->whereQuotation($eQuotation)
			->whereDate($date)
			->whereArea(QuotationSetting::COUNTRY_SPLIT)
			->whereLevel(Reference::COUNTRY)
			->whereType($filters['type'])
			->whereOrganic($filters['organic'])
			->get();

		if($eReference->empty()) {
			return NULL;
		}

		return [
			'price' => (float)$eReference['price'],
			'n' => $eReference['structures'],
			'confidence' => $eReference['confidence'],
		];

	}

}
?>
