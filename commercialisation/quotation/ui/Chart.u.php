<?php
namespace quotation;

/**
 * Les graphiques de la fiche d'une cotation.
 *
 * Tout est en SVG posé dans la page, sans dépendance : une courbe de relevés de prix
 * tient dans une poignée de polylignes, et charger une bibliothèque de graphiques
 * pour ça coûterait plus cher que ça ne rapporte.
 *
 * Le cadre est fixe et le SVG s'étire à la largeur du bloc (`.quotation-chart svg`
 * est en `width: 100%`) : la page ne sait pas mesurer son conteneur au moment où
 * elle se construit, et un viewBox à proportions constantes rend le tracé sans le
 * déformer.
 */
class ChartUi {

	// Le viewBox n'est pas qu'un rapport d'aspect : c'est aussi l'échelle du dessin.
	// Le SVG s'étire à la largeur du bloc, donc plus le viewBox est étroit, plus
	// tout est agrandi — texte, traits, marges. À 760 de large dans une carte de
	// 1 400, tout était grossi de 84 %, et un axe en 11 unités s'affichait à 20 px.
	// À 1 000, le facteur tombe à 1,4 ; la hauteur suit le même chemin.
	const WIDTH = 1000;
	const HEIGHT = 240;

	// La dispersion vit dans une demi-largeur depuis qu'elle est posée à côté du bloc
	// bio : au même viewBox que la courbe, tout y était réduit d'un tiers — un axe en
	// 11 unités tombait à 7 px, illisible. Un cadre plus étroit et plus haut relève le
	// facteur d'échelle et donne au graphique la hauteur que la colonne permet.
	const DISTRIBUTION_WIDTH = 640;
	// 212 et non 260 : à ce cadre le facteur d'échelle vaut environ 1, donc une unité
	// vaut un pixel — les 48 retirés sont les 3rem de hauteur en trop une fois le
	// graphique posé à côté du bloc bio.
	const DISTRIBUTION_HEIGHT = 212;

	private int $width = self::WIDTH;
	private int $height = self::HEIGHT;

	const LEFT = 46;
	const RIGHT = 14;
	const TOP = 20;
	const BOTTOM = 28;

	public function __construct() {

		\Asset::css('quotation', 'quotation.css');
		\Asset::js('quotation', 'quotation.js');

	}

	private function getInnerWidth(): float {
		return $this->width - self::LEFT - self::RIGHT;
	}

	private function getInnerHeight(): float {
		return $this->height - self::TOP - self::BOTTOM;
	}

	/**
	 * La courbe de l'année, l'année précédente derrière, la fourchette en bande.
	 *
	 * L'axe va de janvier à décembre et ne glisse pas : c'est la saison qui commande
	 * un prix agricole, et un axe qui commencerait au mois courant obligerait à
	 * recaler mentalement chaque repère d'une visite à l'autre.
	 */
	public function getYears(array $years, array $scale, bool $previous): string {

		// Les bornes viennent de la page : décider qu'une série ne tiendra pas sur
		// l'axe est une décision sur les données, pas de la présentation.
		$low = $scale['low'];
		$high = $scale['high'];

		$x = fn(float $week) => self::LEFT + $week / (ChartLib::WEEKS - 1) * $this->getInnerWidth();
		$y = fn(float $value) => self::TOP + $this->getInnerHeight() - ($value - $low) / ($high - $low) * $this->getInnerHeight();

		$this->width = self::WIDTH;
		$this->height = self::HEIGHT;

		$h = '<svg viewBox="0 0 '.$this->width.' '.$this->height.'">';

			$h .= '<clipPath id="quotation-chart-frame"><rect x="'.self::LEFT.'" y="'.self::TOP.'" width="'.$this->getInnerWidth().'" height="'.$this->getInnerHeight().'"/></clipPath>';

			$h .= $this->getGrid($low, $high, $y);
			$h .= $this->getAhead($years['current'], $x);
			$h .= $this->getMonthAxis($x);

			$h .= '<g clip-path="url(#quotation-chart-frame)">';
				$h .= $this->getBand($years['current'], $x, $y);
				if($previous !== FALSE) {
					$h .= $this->getSerie($years['previous'], $x, $y, 'quotation-chart-line is-previous');
				}
				$h .= $this->getSerie($years['current'], $x, $y, 'quotation-chart-line');
				$h .= $this->getLastPoint($years['current'], $x, $y);
			$h .= '</g>';

		$h .= '</svg>';

		return $h;

	}

	/**
	 * La mention d'une série que l'échelle ne montre pas.
	 *
	 * Sans elle, une série entièrement hors cadre se lit comme absente, et le
	 * lecteur conclut qu'il n'y a pas de données — le message inverse.
	 */
	public function getClipped(?array $clipped, string $label): string {

		if($clipped === NULL) {
			return '';
		}

		return '<p class="color-muted">'.s("{label} sort entièrement de l'échelle et n'est pas tracée : ses {count} relevés vont de {min} à {max}, trop loin des prix de cette année pour tenir sur le même axe.", [
			'label' => encode($label),
			'count' => $clipped['count'],
			'min' => \util\TextUi::money($clipped['min'], precision: 2),
			'max' => \util\TextUi::money($clipped['max'], precision: 2),
		]).'</p>';

	}

	/**
	 * La grille : quatre paliers, pas plus — elle repère, elle ne quadrille pas.
	 */
	private function getGrid(float $low, float $high, \Closure $y): string {

		$h = '';

		foreach($this->getTicks($low, $high, 4) as $value) {

			$line = round($y($value), 1);

			$h .= '<line class="quotation-chart-grid" x1="'.self::LEFT.'" x2="'.($this->width - self::RIGHT).'" y1="'.$line.'" y2="'.$line.'"/>';
			$h .= '<text class="quotation-chart-axis" x="'.(self::LEFT - 6).'" y="'.round($line + 4, 1).'" text-anchor="end">'.$this->getAmount($value).'</text>';

		}

		return $h;

	}

	/**
	 * Le fond grisé des semaines pas encore arrêtées.
	 *
	 * Sans cette marque, une courbe qui s'arrête en août se lit comme une fin de
	 * saison alors qu'on est en août.
	 */
	private function getAhead(array $weeks, \Closure $x): string {

		foreach($weeks as $week => $values) {

			if($values['ahead']) {
				return ($week === 0) ? '' : '<rect class="quotation-chart-ahead" x="'.round($x($week - 0.5), 1).'" y="'.self::TOP.'" width="'.round($this->width - self::RIGHT - $x($week - 0.5), 1).'" height="'.$this->getInnerHeight().'"/>';
			}

		}

		return '';

	}

	/**
	 * L'axe reste gradué en mois : c'est le repère de lecture d'une saison, la
	 * semaine n'étant que la finesse du tracé.
	 */
	private function getMonthAxis(\Closure $x): string {

		$h = '';

		for($month = 1; $month <= 12; $month++) {

			$middle = ($month - 0.5) / 12 * ChartLib::WEEKS - 0.5;

			$h .= '<text class="quotation-chart-axis" x="'.round($x($middle), 1).'" y="'.($this->height - 9).'" text-anchor="middle">'.\util\DateUi::getMonthName($month, type: 'short').'</text>';

		}

		return $h;

	}

	/**
	 * La bande des déciles, sous les courbes : c'est un fond, pas une série.
	 */
	private function getBand(array $weeks, \Closure $x, \Closure $y): string {

		$h = '';

		foreach($this->getSegments($weeks) as $segment) {

			$top = [];
			$bottom = [];

			foreach($segment as $week => $values) {

				$top[] = round($x($week), 1).','.round($y($values['high'] ?? $values['price']), 1);
				array_unshift($bottom, round($x($week), 1).','.round($y($values['low'] ?? $values['price']), 1));

			}

			$h .= '<path class="quotation-chart-band" d="M'.implode(' L', $top).' L'.implode(' L', $bottom).' Z"/>';

		}

		return $h;

	}

	private function getSerie(array $weeks, \Closure $x, \Closure $y, string $class): string {

		$h = '';

		foreach($this->getSegments($weeks) as $segment) {

			$points = [];

			foreach($segment as $week => $values) {
				$points[] = round($x($week), 1).','.round($y($values['price']), 1);
			}

			$h .= '<path class="'.$class.'" d="M'.implode(' L', $points).'"/>';

		}

		return $h;

	}

	/**
	 * Le dernier arrêté, marqué d'un point : c'est le prix que la fiche annonce en
	 * tête, et il doit se retrouver sur la courbe.
	 */
	private function getLastPoint(array $weeks, \Closure $x, \Closure $y): string {

		$last = NULL;

		foreach($weeks as $week => $values) {
			if($values['price'] !== NULL) {
				$last = $week;
			}
		}

		if($last === NULL) {
			return '';
		}

		return '<circle class="quotation-chart-point" cx="'.round($x($last), 1).'" cy="'.round($y($weeks[$last]['price']), 1).'" r="4"/>';

	}

	/**
	 * Les tronçons continus d'une série.
	 *
	 * Une cotation hors saison n'a pas de prix : relier janvier à septembre en ligne
	 * droite tracerait une évolution qui n'a jamais eu lieu. Un tronçon d'une seule
	 * semaine est écarté — il n'y a pas de segment à tracer.
	 */
	private function getSegments(array $weeks): array {

		$segments = [];
		$segment = [];

		foreach($weeks as $week => $values) {

			if($values['price'] === NULL) {

				if(count($segment) > 1) {
					$segments[] = $segment;
				}
				$segment = [];

				continue;

			}

			$segment[$week] = $values;

		}

		if(count($segment) > 1) {
			$segments[] = $segment;
		}

		return $segments;

	}

	/**
	 * La légende des courbes.
	 *
	 * Une série que l'échelle écarte n'y figure pas : une pastille sans trait est
	 * une promesse que le graphique ne tient pas, et c'est la mention d'écrêtage qui
	 * dit alors ce qu'il en est.
	 */
	public function getLegend(int $year, array $scale, bool $previous): string {

		$clipped = $scale['clipped'] ?? [];

		$items = [
			['var(--quotation-current)', '', $year],
			['var(--quotation-current)', ' is-area', s("fourchette des prix déclarés")],
		];

		if($previous and ($clipped['previous'] ?? NULL) === NULL) {
			$items[] = ['var(--quotation-previous)', ' is-dashed', $year - 1];
		}

		$h = '<div class="quotation-legend">';

			foreach($items as [$color, $modifier, $label]) {

				$h .= '<span class="quotation-legend-item">';
					$h .= '<span class="quotation-legend-mark'.$modifier.'" style="--mark: '.$color.'"></span>';
					$h .= $label;
				$h .= '</span>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'histogramme des déclarations du jour.
	 *
	 * Il ne vaut que pour l'arrêté courant : les déclarations une à une ne sont
	 * gardées que quelques jours, et sur une semaine passée il ne reste que
	 * l'agrégat. La fiche le dit plutôt que de servir une dispersion reconstituée.
	 */
	public function getDistribution(?array $bins, array $result, ?float $own): string {

		if($bins === NULL) {
			return '<div class="util-empty">'.s("Trop peu de déclarations sur cette zone pour montrer une dispersion : à ce nombre-là, la forme de la courbe ne dirait que le hasard.").'</div>';
		}

		// ⚠️ Le cadre se pose avant tout calcul : $floor et la largeur des barres se
		// lisent immédiatement, et posés après ils gardaient les dimensions du
		// graphique précédent — des barres calculées pour 1000 unités dans un cadre de
		// 640, donc un histogramme qui débordait sur le bloc voisin.
		$this->width = self::DISTRIBUTION_WIDTH;
		$this->height = self::DISTRIBUTION_HEIGHT;

		$count = count($bins['counts']);

		$x = fn(float $value) => self::LEFT + ($value - $bins['low']) / ($bins['high'] - $bins['low']) * $this->getInnerWidth();
		$y = fn(float $total) => self::TOP + $this->getInnerHeight() - $total / $bins['peak'] * $this->getInnerHeight();

		$floor = self::TOP + $this->getInnerHeight();
		$width = $this->getInnerWidth() / $count;

		$h = '<svg viewBox="0 0 '.$this->width.' '.$this->height.'">';

			$h .= '<line class="quotation-chart-grid" x1="'.self::LEFT.'" x2="'.($this->width - self::RIGHT).'" y1="'.$floor.'" y2="'.$floor.'"/>';

			foreach($bins['counts'] as $index => $total) {

				if($total === 0) {
					continue;
				}

				$top = $y($total);
				$from = $bins['low'] + $index * $bins['width'];

				// La classe porte ce que l'infobulle affichera : le JS ne recalcule rien et
				// ne connaît ni les bornes ni l'effectif, il place et il rend.
				//
				// La borne haute est le centime avant la classe suivante — « 1,15 € – 1,24 € »
				// et non « 1,15 € – 1,25 € » : deux classes voisines ne peuvent pas annoncer
				// le même prix, l'une des deux mentirait sur ce qu'elle contient.
				$h .= '<rect class="quotation-chart-bar"'.
					' data-range="'.encode(\util\TextUi::money($from, precision: 2).' – '.\util\TextUi::money($from + $bins['width'] - 0.01, precision: 2)).'"'.
					' data-count="'.encode(p("{value} déclaration", "{value} déclarations", $total)).'"'.
					// Une valeur nue et non TextUi::pc(), qui rend un <span> : un attribut
					// data-* porte du texte, pas du markup.
					' data-share="'.encode(s("{value} % des déclarations", round($total / $bins['total'] * 100))).'"'.
					' x="'.round(self::LEFT + $index * $width + 1, 1).'" y="'.round($top, 1).'" width="'.round(max(1, $width - 2), 1).'" height="'.round($floor - $top, 1).'" rx="3"/>';

			}

			$h .= $this->getBell($bins, $result['median'], $x, $floor);
			$h .= $this->getMarker($result['median'], s("médiane"), 'is-median', $bins, $x, $floor);
			if($own !== NULL) {
				$h .= $this->getMarker($own, s("votre prix"), 'is-own', $bins, $x, $floor);
			}

			// Les graduations sont les bornes des classes, pas un découpage indépendant :
			// depuis que les classes tombent sur des x,x5, un axe calculé à part
			// afficherait 2,89 € au milieu d'une barre qui va de 2,85 € à 3,04 €. Une
			// borne sur deux au-delà de cinq classes, sinon les libellés se chevauchent.
			$every = (count($bins['counts']) > 5) ? 2 : 1;

			for($index = 0; $index <= count($bins['counts']); $index += $every) {

				$value = $bins['low'] + $index * $bins['width'];

				$h .= '<text class="quotation-chart-axis" x="'.round($x($value), 1).'" y="'.($this->height - 9).'" text-anchor="middle">'.$this->getAmount($value).'</text>';

			}

			$h .= '<text class="quotation-chart-axis" x="'.(self::LEFT - 6).'" y="'.(self::TOP + 10).'" text-anchor="end">'.$bins['peak'].'</text>';
			$h .= '<text class="quotation-chart-axis" x="'.(self::LEFT - 6).'" y="'.$floor.'" text-anchor="end">0</text>';

		$h .= '</svg>';

		$h .= '<div class="quotation-tooltip"></div>';

		return $h;

	}

	/**
	 * La cloche théorique, échantillonnée finement pour rester lisse.
	 */
	private function getBell(array $bins, float $median, \Closure $x, float $floor): string {

		$points = [];

		for($step = 0; $step <= 120; $step++) {

			$value = $bins['low'] + ($bins['high'] - $bins['low']) * $step / 120;
			$density = exp(-(($value - $median) ** 2) / (2 * $bins['deviation'] ** 2));

			$points[] = round($x($value), 1).','.round($floor - $density * $this->getInnerHeight() * 0.94, 1);

		}

		return '<path class="quotation-chart-curve" d="M'.implode(' L', $points).'"/>';

	}

	/**
	 * Un repère vertical et son étiquette.
	 *
	 * Une valeur hors du cadre n'est pas ramenée au bord : elle passerait pour le
	 * prix le plus extrême de la distribution alors qu'elle est au-delà.
	 */
	private function getMarker(float $value, string $label, string $type, array $bins, \Closure $x, float $floor): string {

		if($value < $bins['low'] or $value > $bins['high']) {
			return '';
		}

		$position = $x($value);

		if($position > $this->width - self::RIGHT - 44) {
			$anchor = 'end';
		} else if($position < self::LEFT + 44) {
			$anchor = 'start';
		} else {
			$anchor = 'middle';
		}

		$h = '<line class="quotation-chart-marker '.$type.'" x1="'.round($position, 1).'" x2="'.round($position, 1).'" y1="'.self::TOP.'" y2="'.$floor.'"/>';
		$h .= '<text class="quotation-chart-marker-label '.$type.'" x="'.round($position, 1).'" y="'.(($type === 'is-own') ? self::TOP + 12 : self::TOP - 6).'" text-anchor="'.$anchor.'">'.$label.'</text>';

		return $h;

	}

	/**
	 * Bio et conventionnel, sur une échelle commune.
	 */
	public function getOrganic(array $modes): string {

		$rows = [
			[Reference::YES, s("Bio"), 'var(--quotation-organic)'],
			[Reference::NO, s("Conventionnel"), 'var(--quotation-conventional)'],
		];

		$bounds = [];

		foreach($modes as $mode) {

			if($mode !== NULL) {
				$bounds[] = $mode['low'] ?? $mode['price'];
				$bounds[] = $mode['high'] ?? $mode['price'];
			}

		}

		if($bounds === []) {
			return '<div class="util-empty">'.s("Aucun des deux modes de production n'atteint le seuil de publication sur cette zone.").'</div>';
		}

		$low = min($bounds) * 0.96;
		$high = max($bounds) * 1.04;

		$place = fn(float $value) => ($high > $low) ? ($value - $low) / ($high - $low) * 100 : 50;

		$h = '<div class="quotation-split">';

			foreach($rows as [$mode, $label, $color]) {

				$values = $modes[$mode] ?? NULL;

				$h .= '<div class="quotation-split-row" style="--mark: '.$color.'">';

					$h .= '<div class="quotation-split-label">';
						$h .= '<span class="quotation-split-name">'.$label.'</span>';
						if($values !== NULL) {
							$h .= '<span class="quotation-split-info">'.p("{value} producteur", "{value} producteurs", $values['n']).'</span>';
						}
					$h .= '</div>';

					if($values === NULL) {

						$h .= '<div class="quotation-split-empty">'.s("Pas assez de producteurs pour publier un prix").'</div>';

					} else {

						$median = round($place($values['price']), 1);

						$h .= '<div class="quotation-split-track">';

							if($values['low'] !== NULL and $values['high'] !== NULL) {
								$h .= '<div class="quotation-split-range" style="left: '.round($place($values['low']), 1).'%; width: '.round($place($values['high']) - $place($values['low']), 1).'%"></div>';
							}

							$h .= '<div class="quotation-split-median" style="left: '.$median.'%"></div>';
							$h .= '<div class="quotation-split-value" style="left: '.$median.'%">'.\util\TextUi::money($values['price'], precision: 2).'</div>';

						$h .= '</div>';

					}

				$h .= '</div>';

			}

			$h .= '<div class="quotation-split-row">';
				$h .= '<div></div>';
				$h .= '<div class="quotation-split-scale"><span>'.\util\TextUi::money($low, precision: 2).'</span><span>'.\util\TextUi::money($high, precision: 2).'</span></div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La carte des régions, sur le tracé réel.
	 *
	 * Le même fond que les statistiques de l'administration, et le même objet :
	 * `\main\FranceUi` porte le tracé IGN et le centre de chaque département.
	 * Deux écrans qui dessinent la France n'ont pas à en garder deux copies.
	 *
	 * Chaque département prend la teinte de sa région et les frontières internes
	 * s'effacent : la donnée est régionale, un découpage départemental que la
	 * couleur ne suit pas ferait lire un détail qui n'existe pas.
	 */
	public function getMap(array $regions, ?float $national, string $area): string {

		if($national === NULL or $national <= 0) {
			return '';
		}

		$areaFills = self::getAreaFills(array_map(fn(array $region) => $region['price'], $regions), $national);

		$selected = QuotationSetting::getRegionByDepartment($area) ?? $area;
		$centres = \main\FranceUi::getRegionCentres(QuotationSetting::REGIONS);

		$fills = [];
		$labels = [];

		foreach($regions as $code => $region) {

			$departments = QuotationSetting::REGIONS[$code] ?? [];

			// L'outre-mer n'est pas sur le tracé : sa ligne reste dans le classement, à
			// côté, qui lui n'a pas de géographie à respecter.
			if($departments === []) {
				continue;
			}

			foreach($departments as $department) {
				$fills[$department] = $areaFills[$code];
			}

			if(array_key_exists($code, $centres) === FALSE) {
				continue;
			}

			$label = [
				'x' => $centres[$code][0],
				'y' => $centres[$code][1],
				'name' => $region['name'],
				'class' => ($code === $selected) ? 'is-selected' : '',
			];

			if($region['price'] !== NULL) {
				$label['value'] = $region['label'] ?? $this->getAmount($region['price']);
			}

			if(array_key_exists('url', $region)) {
				$label['url'] = $region['url'];
			}

			$labels[] = $label;

		}

		$legend = '<div class="util-map-legend quotation-map-legend">';
			$legend .= '<span>'.s("Sous la référence").'</span>';
			$legend .= '<span class="util-map-scale quotation-map-scale"></span>';
			$legend .= '<span>'.s("Au-dessus").'</span>';
		$legend .= '</div>';

		return \main\FranceUi::getMap($fills, $labels, $legend, ['region' => TRUE, 'class' => 'quotation-map']) ?? '';

	}

	/**
	 * ⚠️ La division n'est pas neutre : un écart reconstitué d'un prix peut retomber de
	 * l'autre côté du neutre que son étiquette affiche, au demi-point exactement.
	 */
	private static function getAreaFills(array $areas, float $reference): array {

		$gaps = [];

		foreach($areas as $code => $price) {
			$gaps[$code] = ($price === NULL) ? NULL : ($price - $reference) / $reference;
		}

		return self::getGapFills($gaps);

	}

	/**
	 * ⚠️ Le plus grand écart se calcule sur les zones reçues, si bien qu'en retirer une
	 * repeint les autres.
	 */
	private static function getGapFills(array $gaps): array {

		$widest = 0.02;

		foreach($gaps as $gap) {

			if($gap !== NULL) {
				$widest = max($widest, abs($gap));
			}

		}

		$fills = [];

		foreach($gaps as $code => $gap) {

			if($gap === NULL) {
				$fills[$code] = 'var(--background-light)';
				continue;
			}

			if(self::isFlatGap($gap)) {
				$fills[$code] = 'white';
				continue;
			}

			$color = ($gap >= 0) ? 'var(--quotation-above)' : 'var(--quotation-below)';

			$fills[$code] = 'color-mix(in srgb, '.$color.' '.round(min(1, abs($gap) / $widest) * 75).'%, white)';

		}

		return $fills;

	}

	/**
	 * Le classement des régions, chacune sur son écart au national.
	 */
	public function getRegions(array $regions, ?array $country, string $area): string {

		$selected = QuotationSetting::getRegionByDepartment($area) ?? $area;
		$table = new TableUi();
		$national = ($country === NULL) ? NULL : $country['price'];

		$h = '<div class="quotation-regions">';

			// L'en-tête appartient au composant depuis le 29/08 : les deux écrans qui le
			// rendent — « Les prix du moment » et la comparaison entre régions — nomment
			// désormais leurs colonnes au même endroit.
			$h .= '<div class="quotation-region quotation-regions-head">';
				$h .= '<div class="quotation-region-name">'.s("Région").'</div>';
				$h .= '<div class="quotation-region-price">'.s("Prix").'</div>';
				$h .= '<div class="quotation-region-gap">'.s("Écart").'</div>';
				$h .= '<div class="quotation-region-structures">'.s("Producteurs").'</div>';
			$h .= '</div>';

			foreach($regions as $code => $region) {

				if(
					$country !== NULL and
					($region['price'] === NULL or $region['price'] < $national)
				) {
					$h .= $this->getCountryRegion($country);
					$country = NULL;
				}

				$h .= '<div class="quotation-region'.(($code === $selected) ? ' is-selected' : '').(($region['price'] === NULL) ? ' is-empty' : '').'">';

					$h .= '<div class="quotation-region-name">'.encode($region['name']).'</div>';

					if($region['price'] === NULL) {

						// ⚠️ Un tiret et non « 0 producteur » : le compte d'une zone non publiée
						// n'est pas nul, il est **inconnu**. Reference ne garde que les paniers
						// publiés, et rien n'y enregistre combien de fermes ont déclaré sous le
						// seuil. Afficher zéro dirait « personne ne produit ici », ce qui est faux
						// — et le contraire de ce que la ligne veut dire.
						$h .= '<div class="quotation-region-price">'.\util\TextUi::none().'</div>';
						$h .= '<div class="quotation-region-gap"></div>';
						$h .= '<div class="quotation-region-structures">'.\util\TextUi::none().'</div>';

					} else {

						$gap = ($national === NULL or $national <= 0) ? 0.0 : ($region['price'] - $national) / $national;

						$h .= '<div class="quotation-region-price">'.\util\TextUi::money($region['price'], precision: 2);

							// Sur chaque ligne, y compris quand toutes les régions portent le même
							// niveau. Ne la montrer que là où elle détonne obligeait à savoir qu'un
							// prix sans marque est un prix « comme les autres » — une convention que
							// rien n'apprend, et qui se lisait plutôt comme une donnée manquante.
							$h .= $table->getConfidenceMark(QuotationSetting::getConfidenceLevel($region['confidence']));

						$h .= '</div>';

						$h .= '<div class="quotation-region-gap">'.(($national === NULL) ? '' : self::getGapChip($gap)).'</div>';
						// Le nombre seul : le mot est dans l'en-tête, et les deux libellés qui
						// alternaient selon la largeur n'ont plus lieu d'être.
						$h .= '<div class="quotation-region-structures">'.$region['n'].'</div>';

					}

				$h .= '</div>';

			}

			if($country !== NULL) {
				$h .= $this->getCountryRegion($country);
			}

		$h .= '</div>';

		return $h;

	}

	private function getCountryRegion(array $country): string {

		$h = '<div class="quotation-region is-reference">';
			$h .= '<div class="quotation-region-name">'.s("France").'</div>';
			$h .= '<div class="quotation-region-price">'.\util\TextUi::money($country['price'], precision: 2).new TableUi()->getConfidenceMark(QuotationSetting::getConfidenceLevel($country['confidence'])).'</div>';
			$h .= '<div class="quotation-region-gap">'.self::getGapChip(0.0, s("référence")).'</div>';
			$h .= '<div class="quotation-region-structures">'.$country['n'].'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le détail mois par mois, sur deux années.
	 *
	 * Un tableau et non une courbe : à ce grain, ce qu'on cherche est une valeur
	 * précise et son nombre de producteurs, pas une forme. La barre en regard replace
	 * chaque mois dans l'amplitude des deux années, ce que la seule lecture des
	 * chiffres ne donne pas.
	 */
	public function getMonths(array $current, array $previous, int $year): string {

		// La comparaison à l'année précédente demande douze mois d'arrêtés derrière
		// soi : avant FEATURE_QUOTATION_PREVIOUS, la colonne ne contiendrait que des
		// tirets, et une colonne vide se lit comme une donnée manquante plutôt que
		// comme une donnée qui n'existe pas encore.
		$gap = (\Clock::date() >= FEATURE_QUOTATION_PREVIOUS);

		$bounds = [];

		foreach(array_merge($current, $previous) as $month) {

			if($month['price'] !== NULL) {
				$bounds[] = $month['low'] ?? $month['price'];
				$bounds[] = $month['high'] ?? $month['price'];
			}

		}

		if($bounds === []) {
			return '<div class="util-empty">'.s("Cette cotation n'a été arrêtée aucun mois sur cette zone.").'</div>';
		}

		$low = min($bounds);
		$high = max($bounds);

		$place = fn(float $value) => ($high > $low) ? ($value - $low) / ($high - $low) * 100 : 50;

		// ⚠️ `util-table` et non `table` : c'est le châssis des quatre autres tableaux de
		// prix de la mercuriale, celui des « Prix du moment ». Un `table.tr-even` nu ici
		// faisait un cinquième rendu pour la même chose.
		$h = '<div class="quotation-table-wrapper">';
		$h .= '<div class="util-table util-table-even util-table-hover quotation-months'.($gap ? ' is-previous' : '').'">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Mois").'</div>';
				$h .= '<div class="text-end">'.s("Publié").'</div>';

				if($gap) {
					$h .= '<div class="text-end">'.s("Écart n-1").'</div>';
				}

				$h .= '<div class="quotation-months-range">'.s("Du 1ᵉʳ au 9ᵉ décile").' <small>'.\util\TextUi::money($low, precision: 2).' – '.\util\TextUi::money($high, precision: 2).'</small></div>';
				$h .= '<div class="text-end hide-xs-down">'.s("Producteurs").'</div>';
			$h .= '</div>';

				foreach([[$year, $current, $previous], [$year - 1, $previous, NULL]] as [$label, $months, $before]) {

					// Une année sans un seul mois arrêté ne s'affiche pas. Les relevés de prix
					// démarrent en 2026 : douze lignes « hors saison » sous un titre 2025
					// racontaient une année où la cotation aurait été suivie sans jamais
					// atteindre le seuil, alors qu'elle n'était pas calculée du tout.
					if(array_filter($months, fn(array $values) => $values['price'] !== NULL) === []) {
						continue;
					}

					$h .= '<div class="util-table-title quotation-table-year">'.$label.'</div>';

					foreach(array_reverse($months, TRUE) as $month => $values) {
						$h .= $this->getMonth($month, $values, ($before === NULL) ? NULL : $before[$month]['price'], $place, $gap);
					}

				}

		$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une ligne de mois : le prix, son écart à l'an dernier, sa fourchette.
	 *
	 * Deux états avant le prix, et ils ne disent pas la même chose : un mois « pas
	 * encore arrêté » viendra, un mois « hors saison » ne viendra pas.
	 */
	private function getMonth(int $month, array $values, ?float $before, \Closure $place, bool $gap): string {

		$h = '<div class="util-table-row">';

			$h .= '<div>'.mb_ucfirst(\util\DateUi::getMonthName($month)).'</div>';

			if($values['ahead']) {

				$h .= '<div class="quotation-table-state">'.s("pas encore arrêté").'</div>';

			} else if($values['price'] === NULL) {

				$h .= '<div class="quotation-table-state">'.s("prix hors saison").'</div>';

			} else {

				$h .= '<div class="text-end"><b>'.\util\TextUi::money($values['price'], precision: 2).'</b></div>';

				if($gap) {
					// Sans prix l'an dernier, l'écart n'existe pas : rien ne manque, la case reste vide plutôt que de porter le tiret de none()
					$h .= '<div class="text-end">'.(($before === NULL or $before <= 0) ? '' : self::getGapChip(($values['price'] - $before) / $before)).'</div>';
				}

				$h .= '<div class="quotation-months-range">';

					// Les bornes écrites de part et d'autre de la barre, et non dans un
					// `title` : une valeur qui ne se lit qu'au survol n'existe ni à
					// l'impression, ni au doigt, ni pour qui parcourt la colonne du regard —
					// c'est-à-dire dans les trois cas où on lit ce tableau.
					$h .= '<div class="quotation-months-scale">';

						$h .= '<span class="quotation-months-bound">'.\util\TextUi::money($values['low'] ?? $values['price'], precision: 2).'</span>';

						$h .= '<div class="quotation-months-track">';

							if($values['low'] !== NULL and $values['high'] !== NULL) {
								$h .= '<div class="quotation-months-bar" style="left: '.round($place($values['low']), 1).'%; width: '.round($place($values['high']) - $place($values['low']), 1).'%"></div>';
							}

							$h .= '<div class="quotation-months-median" style="left: '.round($place($values['price']), 1).'%"></div>';

						$h .= '</div>';

						$h .= '<span class="quotation-months-bound">'.\util\TextUi::money($values['high'] ?? $values['price'], precision: 2).'</span>';

					$h .= '</div>';

				$h .= '</div>';

				$h .= '<div class="text-end hide-xs-down">'.$values['n'].'</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'écart en pastille, la forme du produit.
	 *
	 * ⚠️ À côté de `getGap()` et non dans `TableUi` : celle-là rend « ▲ 5 % », une
	 * variation d'un mois à l'autre ; ici on dit un écart à une référence, « +5 % ». La
	 * pastille est la même, celle de `\main\DesignUi::getVariation()`, seul le libellé diffère.
	 *
	 * L'écart nul prend le châssis nu, sans ton : c'est ce que fait `TableUi::getChip()`
	 * pour son propre état stable. `$label` remplace le texte de l'écart, « référence »
	 * pour la référence elle-même, ou un écart qui se dit en euros et non en part : la
	 * teinte suit alors le signe de `$gap`, nu quand `isFlatGap()` le tient pour nul. Pour un écart en euros, ce
	 * seuil d'un demi-centime est celui de l'affichage, au centime.
	 */
	public static function getGapChip(float $gap, ?string $label = NULL): string {

		$tone = self::isFlatGap($gap) ? '' : (($gap > 0) ? 'above' : 'below');

		// Le signe et le chiffre dans un seul élément : la pastille est en flex, et un signe en texte nu serait séparé du span de pc() par son gap
		return \main\DesignUi::getVariation($label ?? '<span>'.self::getGap($gap).'</span>', $tone);

	}

	public static function getGap(float $gap): string {

		if(self::isFlatGap($gap)) {
			return '=';
		}

		$percent = round($gap * 100);

		return (($percent > 0) ? '+' : '-').\util\TextUi::pc(abs($percent));

	}

	/**
	 * Le neutre du barème, écrit une fois pour le texte et pour le fond : un écart que
	 * `getGap()` arrondit à « = » ne se teinte pas, sur la carte comme dans la pastille.
	 */
	public static function isFlatGap(float $gap): bool {
		return (abs(round($gap * 100)) < 1);
	}

	/**
	 * Un montant court pour un axe : des centimes à zéro n'apportent rien et
	 * doublent la largeur de l'étiquette.
	 */
	private function getAmount(float $value): string {
		return number_format($value, (fmod($value, 1) === 0.0) ? 0 : 2, ',', ' ').' €';
	}

	private function getTicks(float $low, float $high, int $count): array {

		$ticks = [];

		for($step = 0; $step <= $count; $step++) {
			$ticks[] = $low + ($high - $low) * $step / $count;
		}

		return $ticks;

	}


	/**
	 * Les cartes de France du design system, dessinées avec les régions et les écarts des relevés de
	 * prix. Les valeurs sont inventées.
	 */
	public static function getDesignMaps(): string {

		\Asset::css('quotation', 'quotation.css');

		$h = '<p class="util-annotation">'.s("Deux pôles autour d'une référence, pour un écart. La teinte dit le signe, le blanc dit l'égalité. Valeurs inventées.").'</p>';

		$regions = QuotationSetting::REGIONS;
		$centres = \main\FranceUi::getRegionCentres($regions);

		$gaps = ['NAQ' => 0.12, 'OCC' => -0.08, 'PDL' => 0.03, 'BRE' => -0.15, 'RHA' => 0.21, 'NOR' => -0.02, 'GES' => 0.0];
		$fills = [];
		$labels = [];

		foreach($gaps as $code => $gap) {

			$color = ($gap >= 0) ? 'var(--quotation-above)' : 'var(--quotation-below)';
			$fill = 'color-mix(in srgb, '.$color.' '.round(min(1, abs($gap) / 0.21) * 75).'%, white)';

			foreach($regions[$code] ?? [] as $department) {
				$fills[$department] = $fill;
			}

			if(array_key_exists($code, $centres)) {
				$labels[] = [
					'x' => $centres[$code][0],
					'y' => $centres[$code][1],
					'name' => QuotationSetting::getRegions()[$code] ?? $code,
					'value' => \util\TextUi::money(2.40 * (1 + $gap), precision: 2),
					'class' => ($code === 'BRE') ? 'is-selected' : '',
				];
			}

		}

		$legend = '<div class="util-map-legend">';
			$legend .= '<span>'.s("Sous la référence").'</span>';
			$legend .= '<span class="util-map-scale quotation-map-scale"></span>';
			$legend .= '<span>'.s("Au-dessus").'</span>';
		$legend .= '</div>';

		$divergentMap = \main\FranceUi::getMap($fills, $labels, $legend, ['region' => TRUE, 'class' => 'quotation-map']);

		$h .= '<div class="design-pair design-pair-lg">';
			$h .= '<div><span class="util-label">'.s("Deux pôles, un écart à une référence").'</span>'.($divergentMap ?? s("Tracé introuvable")).'</div>';
		$h .= '</div>';

		$h .= '<h4 class="mt-2">'.s("Une carte recadrée sur quelques départements").'</h4>';
		$h .= '<p class="util-annotation">'.s("util-map-cropped borne le tracé à son cadre, pour une carte recadrée sur quelques départements par les options viewBox et labelScale de getMap(). Sans lui, le reste du pays est peint autour du cadre. Ici la maille est le département : ses frontières restent tracées.").'</p>';

		$gaps = ['01' => 0.04, '38' => -0.03, '69' => 0.01, '73' => NULL, '74' => 0.06];
		$names = \main\FranceUi::getDepartmentNames();
		$centres = \main\FranceUi::getCentres();
		$fills = [];
		$labels = [];

		foreach($gaps as $code => $gap) {

			$code = (string)$code;

			$fills[$code] = ($gap === NULL) ?
				'var(--background-light)' :
				'color-mix(in srgb, '.(($gap >= 0) ? 'var(--quotation-above)' : 'var(--quotation-below)').' '.round(min(1, abs($gap) / 0.06) * 75).'%, white)';

			$label = ['x' => $centres[$code][0], 'y' => $centres[$code][1], 'name' => $names[$code]];

			if($gap !== NULL) {
				$label['value'] = strip_tags(self::getGap($gap));
			}

			$labels[] = $label;

		}

		$viewBox = \main\FranceUi::getViewBox(array_keys($gaps), 0.05);

		$croppedMap = \main\FranceUi::getMap($fills, $labels, '', [
			'class' => 'quotation-map util-map-cropped',
			'viewBox' => $viewBox,
			'labelScale' => round(max($viewBox[2], $viewBox[3]) / 1000, 3),
		]);

		$h .= '<div class="design-pair design-pair-lg">';
			$h .= '<div><span class="util-label">'.s("Recadrée sur cinq départements").'</span>'.($croppedMap ?? s("Tracé introuvable")).'</div>';
		$h .= '</div>';

		return $h;

	}

}
?>
