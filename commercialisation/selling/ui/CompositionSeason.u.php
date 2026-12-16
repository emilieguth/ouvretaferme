<?php
namespace selling;

/**
 * L'onglet Paniers de l'analyse des ventes (chantier panier, lot B2, déplacé le 2026-12-05) : l'année
 * d'un panier en chiffres, en graphiques et en grille de produits, ou celle de tous les paniers réunis.
 * Les données arrivent préparées par `CompositionSeasonLib`.
 *
 * Maquette validée « panier-navigable » (écran paniers-synthese).
 */
class CompositionSeasonUi {

	// Les espèces que l'histogramme de la valeur nomme avant de réunir les suivantes (retour du 2026-12-05)
	const PLANTS_NAMED = 12;

	// Les caractères du complément d'un panier dans la légende du graphique de tous les paniers (retour du 2026-12-06)
	const LEGEND_ADDITIONAL = 24;

	public function __construct() {

		\Asset::css('selling', 'composition.css');

	}

	public function getSummary(\product\Product $eProduct, int $year, array $summary): string {

		// Le seul message de la synthèse, quand il n'y a rien à montrer (retour du 2026-12-05)
		if($summary['deliveries'] === 0) {
			return \main\DesignUi::getBlockEmpty(s("Vous n'avez ni livré ni composé {product} en {year}.", ['product' => encode($eProduct['name']), 'year' => $year]));
		}

		$h = $this->getFigures($summary);

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');
		\Asset::js('main', 'chart.js');
		\Asset::css('main', 'chart.css');

		// Une valeur par semaine, de janvier à décembre, pour que les semaines sans livraison se voient
		$months = array_fill(1, 52, '');

		foreach($summary['months'] as $month => $week) {
			$months[$week] = \util\DateUi::getMonthName($month, type: 'short');
		}

		$titles = [];
		$numbers = [];
		$extras = [];
		$weights = [];
		$estimated = [];

		foreach($summary['weeks'] as $week => $values) {

			$titles[] = ($values === NULL) ? '' : implode(', ', array_map(fn($date) => \util\DateUi::textual($date, \util\DateUi::DAY_MONTH), $values['dates']));
			$numbers[] = ($values === NULL) ? NULL : round($values['number'], 2);
			$extras[] = ($values === NULL) ? NULL : $values['extraCumulative'];
			$weights[] = ($values === NULL or $values['kilos'] === NULL) ? NULL : round($values['kilos'], 2);
			$estimated[] = ($values !== NULL and $values['estimated']);

		}

		$months = array_values($months);

		// Sans vente livrée, ce que les compositions portent se lit seul : les paniers et la valeur donnée en plus disparaissent, sans message à leur place (retour du 2026-12-05)
		if($summary['delivered']) {
			$h .= '<h3 class="mt-2">'.s("Paniers vendus par livraison").'</h3>';
			$h .= '<div class="analyze-bar">';
				$h .= '<canvas '.attr('onrender', 'UtilChart.createWeeks(this, '.json_encode($numbers).', '.json_encode($months).', '.json_encode($titles).', "", {integer: true})').'></canvas>';
			$h .= '</div>';
		}

		if(count(array_filter($extras, fn($value) => $value !== NULL)) > 1) {

			$h .= '<h3 class="mt-2">'.s("Valeur donnée en plus sur l'année, par panier").'</h3>';
			$h .= '<div class="analyze-bar">';
				$h .= '<canvas '.attr('onrender', 'UtilChart.createWeeks(this, '.json_encode($extras).', '.json_encode($months).', '.json_encode($titles).', "€", {line: true})').'></canvas>';
			$h .= '</div>';

		}

		$h .= $this->getPlants($summary['plants']);
		$h .= $this->getGrid($year, $summary['grid']);

		// Le poids du panier ferme la synthèse, sous la grille des produits (retour du 2026-12-05)
		if(array_filter($weights, fn($value) => $value !== NULL) !== []) {

			$legends = [s("Chaque produit pesé"), s("Au moins un produit au poids estimé ou inconnu")];

			$h .= '<h3 class="mt-2">'.s("Poids du panier").'</h3>';
			$h .= '<div class="analyze-bar">';
				$h .= '<canvas '.attr('onrender', 'UtilChart.createWeeks(this, '.json_encode($weights).', '.json_encode($months).', '.json_encode($titles).', '.json_encode(s("kg")).', {pale: '.json_encode($estimated).', legends: '.json_encode($legends).'})').'></canvas>';
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La valeur de l'année espèce par espèce, en colonnes de la plus forte à la plus faible, chacune à
	 * la couleur de son espèce et son montant au-dessus (retours du 2026-12-05). Le graphique nomme
	 * douze espèces ; les suivantes, quand il en reste plus d'une, sortent de l'échelle, qu'elles
	 * écraseraient, et leur total s'écrit sous le graphique. Il ne rend rien quand les compositions
	 * livrées valent 0 €. À droite, sur un écran large seulement, l'anneau du socle (`ChartUi::buildPie()`)
	 * donne la part de chaque espèce aux couleurs de leurs colonnes ; au-delà de sept, les six premières,
	 * les suivantes réunies dans « Autres » (retour du 2026-12-06).
	 */
	protected function getPlants(array $plants): string {

		if(array_sum(array_column($plants, 'value')) <= 0) {
			return '';
		}

		$others = (count($plants) > self::PLANTS_NAMED + 1) ? array_slice($plants, self::PLANTS_NAMED) : [];
		$named = ($others === []) ? $plants : array_slice($plants, 0, self::PLANTS_NAMED);

		$values = array_map(fn(array $plant) => $plant['value'], $named);
		$labels = array_map(fn(array $plant) => $plant['plant']->empty() ? s("Sans espèce") : $plant['plant']['name'], $named);
		// Un produit sans espèce prend le gris des textes atténués, que `createComparison()` lit dans la feuille
		$colors = array_map(fn(array $plant) => $plant['plant']->empty() ? '--muted' : $plant['plant']['color'], $named);

		$h = '<h3 class="mt-2">'.s("En € par espèce sur l'année").'</h3>';
		$h .= '<div class="composition-season-plants">';

			$h .= '<div>';
				$h .= '<div class="analyze-bar">';
					$h .= '<canvas '.attr('onrender', 'UtilChart.createComparison(this, '.json_encode($values).', '.json_encode($labels).', "€", {colors: '.json_encode($colors).', written: true})').'></canvas>';
				$h .= '</div>';

				if($others !== []) {
					$h .= '<p class="util-annotation">'.p("Une autre espèce pour {value}", "{count} autres espèces pour {value}", count($others), ['count' => count($others), 'value' => \util\TextUi::money(array_sum(array_column($others, 'value')), precision: 0)]).'</p>';
				}
			$h .= '</div>';

			// L'anneau lit les jetons de la feuille sous leur forme var(), là où `createComparison()` prend leur nom
			$cPlant = new \Collection(array_map(fn(array $plant) => new \AnonymousElement($plant), $plants));

			$h .= '<div class="hide-lg-down">';
				$h .= new \main\ChartUi()->buildPie(
					NULL,
					$cPlant,
					'value',
					fn($ePlant) => $ePlant['plant']->empty() ? s("Sans espèce") : $ePlant['plant']['name'],
					fn($ePlant) => $ePlant['plant']->empty() ? 'var(--muted)' : $ePlant['plant']['color']
				);
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les chiffres de l'année en rangée, le chiffre d'affaires en tête (décidé le 2026-12-05). Une rangée
	 * plutôt que des tuiles : sous les tuiles de choix du panier, des tuiles de plus noyaient la page
	 * dans la même teinte (retour du 2026-12-06). Le chiffre d'affaires et les paniers vendus ne portent que
	 * leur libellé (retour du 2026-12-06).
	 */
	protected function getFigures(array $summary): string {

		$items = [];

		// La valeur moyenne d'une composition face au prix moyen d'un panier vendu, deux moyennes brutes des mêmes livraisons ;
		// la valeur donnée en plus compte pour zéro une livraison vendue plus cher que sa composition, et le dit (retour du 2026-12-06)
		$value = '';

		if($summary['compositionAverage'] !== NULL) {

			// Le montant porte les taxes du prix du panier, et rien ne le commente plus (retour du 2026-12-06)
			$taxes = ($summary['taxes'] === NULL) ? '' : ' '.SaleUi::getTaxes($summary['taxes']);

			$value = \main\DesignUi::getFiguresLineItem(
				\util\TextUi::money($summary['compositionAverage'], precision: 2).$taxes,
				s("valeur moyenne"),
				more: ($summary['basketPriceAverage'] === NULL) ? '' : self::getAnnotation(s("pour un panier vendu {value}", \util\TextUi::money($summary['basketPriceAverage'], precision: 2).$taxes))
			);

		}

		// Sans vente livrée, les compositions de l'année tiennent lieu de livraisons (retour du 2026-12-05)
		if($summary['delivered'] === FALSE) {

			$items[] = \main\DesignUi::getFiguresLineItem((string)$summary['deliveries'], p("composition", "compositions", $summary['deliveries']));
			$items[] = $value;

		} else {

			$items[] = \main\DesignUi::getFiguresLineItem(
				\util\TextUi::money($summary['turnover'], precision: 0),
				s("chiffre d'affaires")
			);

			$items[] = $value;

			if($summary['extraAverage'] !== NULL) {

				// Ce qu'un panier a donné en plus, en moyenne des livraisons (`CompositionSeasonLib`), et le cumul de l'année
				// en teinte de succès ; un cumul nul ne dit rien de plus que la moyenne (retour du 2026-12-06)
				$lines = [s("par panier, en moyenne des livraisons")];

				if($summary['extraTotal'] > 0) {
					$lines[] = '<span class="util-figure-variation-up">'.s("{value} sur l'année", self::getSigned($summary['extraTotal'])).'</span>';
				}

				// Une livraison vendue plus cher que sa composition compte pour zéro, et le chiffre le dit (glaçon du 2026-12-06)
				if($summary['extraNone'] > 0) {
					$lines[] = p("{value} livraison n'a rien donné en plus", "{value} livraisons n'ont rien donné en plus", $summary['extraNone']);
				}

				$items[] = \main\DesignUi::getFiguresLineItem(
					self::getSigned($summary['extraAverage']),
					s("valeur donnée en plus"),
					more: self::getAnnotation(...$lines)
				);

			}

			$items[] = \main\DesignUi::getFiguresLineItem(
				\util\TextUi::number(round($summary['baskets'], 2), NULL),
				p("panier vendu", "paniers vendus", round($summary['baskets'], 2))
			);

			$items[] = \main\DesignUi::getFiguresLineItem((string)$summary['deliveries'], p("livraison", "livraisons", $summary['deliveries']));

		}

		if($summary['kilos'] !== NULL) {
			$items[] = \main\DesignUi::getFiguresLineItem(self::getKilos($summary), s("poids moyen"));
		}

		$items[] = \main\DesignUi::getFiguresLineItem((string)$summary['products'], p("produit différent", "produits différents", $summary['products']));

		return \main\DesignUi::getFiguresLine($items, 'mb-2');

	}

	/**
	 * Les lignes d'util-figure-variation sous un chiffre, une par argument, déjà encodées.
	 */
	protected static function getAnnotation(string ...$lines): string {

		return '<div class="util-figure-variation"><span>'.implode('</span><span>', $lines).'</span></div>';

	}

	/**
	 * La synthèse de tous les paniers de la structure (retour du 2026-12-05) : les tuiles de l'année, un tableau
	 * qui compare les paniers, leurs paniers vendus mois par mois et la valeur de leurs espèces réunies. Le
	 * poids, la valeur donnée en plus et la grille des produits restent à la synthèse de chaque panier : réunis,
	 * ils mêleraient des paniers de tailles différentes.
	 *
	 * Maquette validée « panier-synthese-tous »
	 */
	public function getSummaryByBaskets(\structure\Structure $eStructure, \Collection $cProduct, int $year, array $summary): string {

		if($summary['deliveries'] === 0) {
			return \main\DesignUi::getBlockEmpty(s("Vous n'avez ni livré ni composé de panier en {value}.", $year));
		}

		$h = $this->getFiguresByBaskets($summary);

		$h .= '<h3 class="mt-2">'.s("Par panier").'</h3>';
		$h .= $summary['delivered'] ? $this->getBasketsDelivered($eStructure, $cProduct, $year, $summary) : $this->getBasketsComposed($eStructure, $cProduct, $year);

		\Asset::lib('main', 'chart-4.5.1.umd.min.js');
		\Asset::js('main', 'chart.js');
		\Asset::css('main', 'chart.css');

		if($summary['delivered']) {

			$labels = [];

			for($month = 1; $month <= 12; $month++) {
				$labels[] = \util\DateUi::getMonthName($month, type: 'short');
			}

			$values = [];
			$legends = [];

			foreach($cProduct as $eProduct) {
				// Un mois sans panier vendu compte zéro, pour que les aires empilées restent continues
				$values[] = array_values(array_map(fn(float $number) => round($number, 2), $summary['months'][$eProduct['id']]));
				$legends[] = self::getLegend($eProduct);
			}

			$h .= '<h3 class="mt-2">'.s("Paniers vendus par mois").'</h3>';
			$h .= '<div class="analyze-bar">';
				$h .= '<canvas '.attr('onrender', 'UtilChart.createMonthly(this, '.json_encode($values).', '.json_encode($labels).', '.json_encode($legends).', UtilChart.getTimeLineColors().concat(UtilChart.getDefaultColors()), "")').'></canvas>';
			$h .= '</div>';

		}

		$h .= $this->getPlants($summary['plants']);

		return $h;

	}

	/**
	 * Le nom d'un panier dans la légende du graphique, suivi de son complément sur la même ligne comme
	 * `SaleIntentionLib` l'y colle entre homonymes, mais toujours, même sans homonyme (retour du 2026-12-06).
	 * Le complément se coupe à `LEGEND_ADDITIONAL` caractères : une légende plus longue que sa ligne
	 * repousse le graphique.
	 */
	protected static function getLegend(\product\Product $eProduct): string {

		if(BasketUi::hasAdditional($eProduct) === FALSE) {
			return $eProduct['name'];
		}

		$additional = $eProduct['additional'];

		if(mb_strlen($additional) > self::LEGEND_ADDITIONAL) {
			$additional = rtrim(mb_substr($additional, 0, self::LEGEND_ADDITIONAL)).'…';
		}

		return $eProduct['name'].' '.$additional;

	}

	/**
	 * Les chiffres de l'année de tous les paniers, en rangée comme pour un panier seul.
	 */
	protected function getFiguresByBaskets(array $summary): string {

		$items = [];

		if($summary['delivered'] === FALSE) {

			$items[] = \main\DesignUi::getFiguresLineItem((string)$summary['deliveries'], p("composition", "compositions", $summary['deliveries']));

		} else {

			$items[] = \main\DesignUi::getFiguresLineItem(
				\util\TextUi::money($summary['turnover'], precision: 0),
				s("chiffre d'affaires")
			);

			$items[] = \main\DesignUi::getFiguresLineItem(
				\util\TextUi::number(round($summary['baskets'], 2), NULL),
				p("panier vendu", "paniers vendus", round($summary['baskets'], 2))
			);

			$items[] = \main\DesignUi::getFiguresLineItem((string)$summary['deliveries'], p("livraison", "livraisons", $summary['deliveries']));
			$items[] = \main\DesignUi::getFiguresLineItem((string)$summary['customers'], p("client", "clients", $summary['customers']));

		}

		$items[] = \main\DesignUi::getFiguresLineItem((string)$summary['products'], p("produit différent", "produits différents", $summary['products']));

		return \main\DesignUi::getFiguresLine($items, 'mb-2');

	}

	/**
	 * Les paniers d'une année de ventes livrées, chacun avec sa part du chiffre d'affaires. Le téléphone garde le
	 * chiffre d'affaires et les paniers vendus.
	 */
	protected function getBasketsDelivered(\structure\Structure $eStructure, \Collection $cProduct, int $year, array $summary): string {

		$h = '<table class="util-table-stack util-list-cards util-table-stack-equal">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Panier").'</th>';
					$h .= '<th class="text-end">'.s("Chiffre d'affaires").'</th>';
					$h .= '<th class="text-end">'.s("Paniers vendus").'</th>';
					$h .= '<th class="text-end hide-sm-down">'.s("Livraisons").'</th>';
					$h .= '<th class="text-end hide-sm-down">'.s("Donné en plus").'</th>';
					$h .= '<th class="text-end hide-sm-down">'.s("Poids moyen").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cProduct as $eProduct) {

					// Un panier seulement composé cette année-là n'a rien vendu
					$basket = $eProduct['summary']['delivered'] ? $eProduct['summary'] : NULL;

					$h .= '<tr>';
						$h .= '<td><a href="'.BasketUi::urlAnalyze($eStructure, $eProduct, $year).'" class="util-list-subject">'.encode($eProduct['name']).'</a>'.BasketUi::getAdditional($eProduct).'</td>';
						$h .= '<td class="text-end util-table-stack-action">';
							$h .= '<b>'.\util\TextUi::money($basket['turnover'] ?? 0.0, precision: 0).'</b>';
							if($summary['turnover'] > 0) {
								$h .= '<div class="util-annotation">'.\util\TextUi::pc(($basket['turnover'] ?? 0.0) / $summary['turnover'] * 100, 0).'</div>';
							}
						$h .= '</td>';
						$h .= '<td class="text-end" data-label="'.s("Paniers vendus").'">'.\util\TextUi::number(round($basket['baskets'] ?? 0.0, 2), NULL).'</td>';
						$h .= '<td class="text-end hide-sm-down" data-label="'.s("Livraisons").'">'.($basket['deliveries'] ?? 0).'</td>';
						$h .= '<td class="text-end hide-sm-down" data-label="'.s("Donné en plus").'">'.(($basket['extraAverage'] ?? NULL) === NULL ? \util\TextUi::none() : self::getSigned($basket['extraAverage'])).'</td>';
						$h .= '<td class="text-end hide-sm-down" data-label="'.s("Poids moyen").'">'.self::getKilos($basket).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les paniers d'une année sans vente livrée, chacun avec ses compositions et ce qu'elles valent en moyenne.
	 */
	protected function getBasketsComposed(\structure\Structure $eStructure, \Collection $cProduct, int $year): string {

		$h = '<table class="util-table-stack util-list-cards util-table-stack-equal">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Panier").'</th>';
					$h .= '<th class="text-end">'.s("Compositions").'</th>';
					$h .= '<th class="text-end">'.s("Valeur moyenne").'</th>';
					$h .= '<th class="text-end hide-sm-down">'.s("Poids moyen").'</th>';
					$h .= '<th class="text-end">'.s("Produits différents").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cProduct as $eProduct) {

					$basket = $eProduct['summary'];

					$h .= '<tr>';
						$h .= '<td><a href="'.BasketUi::urlAnalyze($eStructure, $eProduct, $year).'" class="util-list-subject">'.encode($eProduct['name']).'</a>'.BasketUi::getAdditional($eProduct).'</td>';
						$h .= '<td class="text-end util-table-stack-action"><b>'.$basket['deliveries'].'<span class="hide-md-up"> '.p("composition", "compositions", $basket['deliveries']).'</span></b></td>'; // La cellule du geste d'une carte n'a pas de libellé : au téléphone, le nombre dit lui-même ce qu'il compte, que le bureau lit dans l'en-tête
						// Chaque panier dans les taxes de son prix, comme sa synthèse (retour du 2026-12-06)
						$h .= '<td class="text-end" data-label="'.s("Valeur moyenne").'">'.($basket['compositionAverage'] === NULL ? \util\TextUi::none() : \util\TextUi::money($basket['compositionAverage'], precision: 2).($basket['taxes'] === NULL ? '' : ' '.SaleUi::getTaxes($basket['taxes']))).'</td>';
						$h .= '<td class="text-end hide-sm-down" data-label="'.s("Poids moyen").'">'.self::getKilos($basket).'</td>';
						$h .= '<td class="text-end" data-label="'.s("Produits différents").'">'.$basket['products'].'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le poids moyen d'un panier, approché quand un produit n'est qu'estimé, un tiret sans poids connu.
	 */
	protected static function getKilos(?array $basket): string {

		if(($basket['kilos'] ?? NULL) === NULL) {
			return \util\TextUi::none();
		}

		$kilos = \util\TextUi::number(round($basket['kilos'], 1), 1);

		return $basket['kilosEstimated'] ? s("≈ {value} kg", $kilos) : s("{value} kg", $kilos);

	}

	protected static function getSigned(float $value): string {

		return ($value > 0 ? '+' : '').\util\TextUi::money(round($value, 2));

	}

	/**
	 * La grille des produits sur l'année, par espèce puis par produit : une case pleine pour chaque
	 * semaine où le produit était dans le panier, et le nombre de ces semaines. Au téléphone, la même
	 * grille passe aux mois. Une espèce à un seul produit tient sur un seul rang.
	 */
	protected function getGrid(int $year, array $grid): string {

		if($grid['products'] === []) {
			return '';
		}

		$h = '<h3 class="mt-2">'.s("Produits du panier sur l'année").'</h3>';
		$h .= '<div class="hide-sm-down util-overflow">'.$this->getGridTable($grid, 'weeks').'</div>';
		$h .= '<div class="hide-md-up">'.$this->getGridTable($grid, 'months').'</div>'; // Douze mois au téléphone contre 52 semaines au bureau : deux grilles sans les mêmes colonnes, que le CSS ne passe pas de l'une à l'autre

		return $h;

	}

	protected function getGridTable(array $grid, string $period): string {

		// La jauge d'un rang se mesure au rang le plus présent de la grille, qui la remplit (retour du 2026-12-05)
		$weeks = max(array_merge(array_column($grid['products'], 'total'), array_column($grid['plants'], 'total')));

		$h = '<table class="table-unstyled util-heat-table composition-season-grid composition-season-grid-'.$period.'">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="composition-season-grid-name"></th>';

					if($period === 'weeks') {

						foreach($grid['monthWeeks'] as $month => $first) {
							$last = ($month === 12) ? 52 : $grid['monthWeeks'][$month + 1] - 1;
							$h .= '<th class="composition-season-grid-month" colspan="'.($last - $first + 1).'">'.\util\DateUi::getMonthName($month, type: 'short').'</th>';
						}

					} else {
						for($month = 1; $month <= 12; $month++) {
							$h .= '<th class="text-center">'.mb_strtoupper(mb_substr(\util\DateUi::getMonthName($month), 0, 1)).'</th>';
						}
					}

					$h .= '<th class="composition-season-grid-sum text-end">'.s("Semaines").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				// Le groupe d'espèce en cours, l'id d'une espèce à plusieurs produits, ou NULL hors groupe
				$current = NULL;
				// Les produits du groupe en cours qui restent à rendre sous son trait
				$remaining = 0;

				foreach($grid['products'] as $product) {

					$eProduct = $product['product'];
					$ePlant = $eProduct['plant'];

					// L'unité suit le nom, atténuée comme dans la composition : deux produits du même nom se distinguent (retour du 2026-12-05)
					$unit = $eProduct['unit']->empty() ? '' : '<span class="util-annotation composition-season-grid-unit">'.\product\UnitUi::getSingular($eProduct['unit'], short: TRUE).'</span>';

					// Le nom d'un produit mène à sa fiche, dans la couleur du texte (retour du 2026-12-06)
					$link = '<a href="'.\product\ProductUi::url($eProduct).'" class="color-text">';

					$group = ($ePlant->notEmpty() and $grid['plants'][$ePlant['id']]['products'] > 1) ? $ePlant['id'] : NULL;

					// Un groupe d'espèce se détache de ce qui le précède et de ce qui le suit (retours du 2026-12-06)
					$apart = ($group !== $current);
					$current = $group;

					if($apart and $group !== NULL) {
						$h .= $this->getGridRow($grid, $period, \plant\PlantUi::getVignette($ePlant, '1.25rem'), '<b>'.encode($ePlant['name']).'</b>', $grid['plants'][$ePlant['id']][$period], $grid['plants'][$ePlant['id']]['total'], $weeks, neutral: TRUE, apart: TRUE);
						$apart = FALSE;
						$remaining = $grid['plants'][$ePlant['id']]['products'];
					}

					if($ePlant->empty()) {
						// Rangé à son nom parmi les espèces, un produit sans espèce le dit : « Carotte » se lirait sinon comme
						// un groupe d'espèce à part (retour du 2026-12-06)
						$h .= $this->getGridRow($grid, $period, '', $link.encode($eProduct['name']).'</a>', $product[$period], $product['total'], $weeks, $unit.'<span class="util-annotation util-text-ellipsis">·&nbsp;'.s("sans espèce").'</span>', apart: $apart);
					} else if($group === NULL) {
						// Seul produit de son espèce, il se dit par elle et son unité, sans répéter son nom (retour du 2026-12-06)
						$h .= $this->getGridRow($grid, $period, \plant\PlantUi::getVignette($ePlant, '1.25rem'), $link.encode($ePlant['name']).'</a>', $product[$period], $product['total'], $weeks, $unit, apart: $apart);
					} else {
						// Un trait relie l'espèce à ses produits et s'arrête au dernier (retour du 2026-12-06)
						$remaining--;
						$h .= $this->getGridRow($grid, $period, '', $link.encode($eProduct['name']).'</a>', $product[$period], $product['total'], $weeks, $unit, branch: ($remaining === 0 ? 'last' : 'through'));
					}

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Un rang de la grille, marqué comme la grille de l'outil Composition de la production (retour du
	 * 2026-12-05) : une période livrée a sa case grise, avec le rond de `util-heat-table` quand le
	 * produit y était, neutre sur le rang d'une espèce (`$neutral`). Une période sans livraison n'a
	 * pas de case, sa colonne reste au fond du tableau, de la même largeur. Le nombre de semaines
	 * porte sa jauge, rapportée au rang le plus présent (`$weeks`), de la teinte du rond. `$icon`, la
	 * vignette de l'espèce, ou rien pour un produit sous son espèce ou sans espèce. `$apart` détache le rang
	 * de celui d'au-dessus, à l'entrée et à la sortie d'un groupe d'espèce. `$branch` pend le produit d'un
	 * groupe au trait de son espèce : `through` le trait continue dessous, `last` il s'arrête à ce rang.
	 * `$name` tient sur une ligne et se coupe quand il dépasse la colonne, `$tail` (l'unité, « sans
	 * espèce ») reste entier à sa suite (retour du 2026-12-06).
	 */
	protected function getGridRow(array $grid, string $period, string $icon, string $name, array $served, int $total, int $weeks, string $tail = '', bool $neutral = FALSE, bool $apart = FALSE, ?string $branch = NULL): string {

		$classes = [];

		if($apart) {
			$classes[] = 'composition-season-grid-apart';
		}

		if($branch !== NULL) {
			$classes[] = 'composition-season-grid-branch';
		}

		if($branch === 'last') {
			$classes[] = 'composition-season-grid-branch-last';
		}

		$h = '<tr'.($classes === [] ? '' : ' class="'.implode(' ', $classes).'"').'>';
			// Tous les noms partent de la même verticale, après la place de la vignette, vide sans espèce (retour du 2026-12-05)
			$h .= '<td class="composition-season-grid-name">';
				$h .= '<div class="composition-season-grid-label">';
					$h .= '<span class="composition-season-grid-icon">'.$icon.'</span>';
					$h .= '<span class="composition-season-grid-text"><span class="util-text-ellipsis">'.$name.'</span>'.$tail.'</span>';
				$h .= '</div>';
			$h .= '</td>';

			foreach($grid[$period] as $key => $delivered) {

				if($delivered === FALSE) {
					$h .= '<td class="composition-season-grid-off"></td>';
				} else if($served[$key]) {
					$h .= '<td class="composition-season-grid-cell" data-served="'.($neutral ? 'neutral' : '').'"></td>';
				} else {
					$h .= '<td class="composition-season-grid-cell"></td>';
				}

			}

			$h .= '<td class="composition-season-grid-sum">';
				$h .= '<div class="composition-season-grid-gauge">';
					$h .= '<b class="composition-season-grid-count">'.$total.'</b>';
					$h .= '<div class="composition-season-grid-bar">'.\main\DesignUi::getProgress([[$total, $neutral ? 'muted' : 'commercialisation']], max(1, $weeks)).'</div>';
				$h .= '</div>';
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

}
?>
