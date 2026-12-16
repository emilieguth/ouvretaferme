<?php
namespace quotation;

/**
 * Les prix figés d'une collecte terminée.
 *
 * Une ligne d'arrêté (`Reference`) ne porte aucune liste de contributeurs, et le détail qui la
 * porte (`ReferenceDaily`) est purgé au bout de `ReferenceLib::DAILY_RETENTION` jours : sans ce
 * gel, le périmètre d'une collecte close ne serait plus applicable à ses prix, et la page en
 * afficherait d'autres sans que rien ne le signale.
 */
class CollectPriceLib extends CollectPriceCrud {

	/**
	 * `collect` vient de la collecte qu'on gèle, jamais de l'entrée. Il n'y a pas de mise à jour :
	 * un prix gelé est écrit une fois, dès que l'arrêté de la fin de sa collecte existe.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['outside', 'quotation', 'type', 'area', 'organic', 'productPrice', 'productMedian', 'productStructures', 'productLow', 'productHigh', 'productLowest', 'productHighest'];
	}

	/**
	 * Les deux circuits sont écrits, et pas seulement celui que la page montre : le relevé en PDF
	 * et les Régions lisent l'un et l'autre ici, sans recalculer.
	 *
	 * ⚠️ Cette écriture passe **avant** celle des compteurs dans `CollectLib::freezeCollect()`.
	 * La garde du gel est `answered === NULL` et `freeze()` avale son exception dans un
	 * `trigger_error` : des prix écrits en second et qui échouent sortiraient la collecte de la
	 * sélection pour toujours, sans autre trace qu'une ligne de log.
	 *
	 * Le gel et la reconstruction l'appellent deux fois, une par variante : sans et avec les fermes
	 * hors réseau. Le choix posé sur la collecte dit celle qui se lit (`getByCollect()`).
	 */
	public static function freezeCollect(Collect $eCollect, array $grid, bool $outside): void {

		$fw = new \FailWatch();

		$cCollectPrice = new \Collection();

		// Une clé de tableau numérique devient un entier : le réseau `'6325'` revient en `6325`, d'où
		// le `(string)` sur la zone écrite.
		foreach($grid as $area => $cQuotationByOrganic) {

			foreach($cQuotationByOrganic as $organic => $cQuotation) {

				foreach($cQuotation as $eQuotation) {

					foreach([CollectPrice::PRIVATE => 'resultPrivate', CollectPrice::PRO => 'resultPro'] as $type => $property) {

						$result = $eQuotation[$property];

						if($result === NULL) {
							continue;
						}

						// Le calcul rend la médiane d'une série paire sans l'arrondir, l'arrondi appartenant à
						// l'écriture (`ReferenceLib::percentile()`), et `build()` refuse plus de deux décimales.
						$eCollectPrice = new CollectPrice(['collect' => $eCollect]);

						$eCollectPrice->build(self::getPropertiesCreate(), [
							'outside' => $outside,
							'quotation' => $eQuotation['id'],
							'type' => $type,
							'area' => (string)$area,
							'organic' => $organic,
							'productPrice' => $result['price'],
							'productMedian' => round($result['median'], 2),
							'productStructures' => $result['n'],
							'productLow' => $result['min'],
							'productHigh' => $result['max'],
							'productLowest' => $result['lowest'],
							'productHighest' => $result['highest'],
						]);

						$cCollectPrice[] = $eCollectPrice;

					}

				}

			}

		}

		$fw->validate();

		foreach($cCollectPrice as $eCollectPrice) {
			self::create($eCollectPrice);
		}

	}

	/**
	 * Les prix gelés d'une collecte pour son réseau, tous modes confondus, dans la forme que rend
	 * le calcul (`ReferenceLib::getGridByCollect()`) : une cotation par ligne, portant
	 * `resultPrivate` et `resultPro`.
	 *
	 * C'est la variante que le réseau publie qui est lue : avec ou sans les fermes hors réseau.
	 *
	 * Les extrêmes sans écrêtage ne se chargent que sur demande, pour l'administrateur du réseau :
	 * chacun est le prix d'une seule ferme, et ce que la page ne reçoit pas, aucune vue ne peut le
	 * laisser passer.
	 */
	public static function getByCollect(Collect $eCollect, bool $extremes = FALSE): \Collection {

		$cCollectPrice = CollectPrice::model()
			->select(self::getCollectSelection($extremes))
			->whereCollect($eCollect)
			->whereOutside($eCollect->isOutside())
			->whereArea((string)$eCollect['community']['id'])
			->whereOrganic(CollectPrice::ALL)
			->getCollection();

		return self::group($cCollectPrice, $extremes);

	}

	/**
	 * Les zones que porte le gel de la variante publiée, dans l'ordre du panneau : le réseau, ses
	 * régions, ses départements. C'est la variante posée sur la collecte, jamais celle d'une requête.
	 */
	public static function getAreasByCollect(Collect $eCollect): array {

		$areas = CollectPrice::model()
			->select('area')
			->whereCollect($eCollect)
			->whereOutside($eCollect->isOutside())
			->whereOrganic(CollectPrice::ALL)
			->group('area')
			->getColumn('area');

		$network = (string)$eCollect['community']['id'];

		$regions = array_values(array_filter($areas, fn(string $area) => QuotationSetting::splitCommunityRegionArea($area) !== NULL));
		$departments = array_values(array_diff($areas, $regions, [$network]));

		sort($regions, SORT_NATURAL);
		sort($departments, SORT_NATURAL);

		return array_merge(array_values(array_intersect([$network], $areas)), $regions, $departments);

	}

	/**
	 * Les prix gelés de plusieurs zones d'une collecte, tous modes confondus, par zone. Une zone qui
	 * ne publie aucun prix n'a pas d'entrée.
	 */
	public static function getByCollectAreas(Collect $eCollect, array $areas): array {

		$cCollectPrice = CollectPrice::model()
			->select(self::getCollectSelection())
			->whereCollect($eCollect)
			->whereOutside($eCollect->isOutside())
			->whereArea('IN', $areas)
			->whereOrganic(CollectPrice::ALL)
			->getCollection();

		$cCollectPriceByArea = [];

		foreach($cCollectPrice as $eCollectPrice) {
			$cCollectPriceByArea[$eCollectPrice['area']] ??= new \Collection();
			$cCollectPriceByArea[$eCollectPrice['area']][] = $eCollectPrice;
		}

		return array_map(self::group(...), $cCollectPriceByArea);

	}

	/**
	 * Fige les zones de région qu'une collecte gelée avant elles ne porte pas, sans réécrire aucun
	 * prix existant. Rend le nombre de zones écrites.
	 */
	public static function freezeMissingRegions(Collect $eCollect, array $grid, bool $outside): int {

		$areasWritten = CollectPrice::model()
			->select('area')
			->whereCollect($eCollect)
			->whereOutside($outside)
			->group('area')
			->getColumn('area');

		$gridMissing = array_filter(
			$grid,
			fn($area) => (QuotationSetting::splitCommunityRegionArea((string)$area) !== NULL and in_array((string)$area, $areasWritten, TRUE) === FALSE),
			ARRAY_FILTER_USE_KEY
		);

		self::freezeCollect($eCollect, $gridMissing, $outside);

		return count($gridMissing);

	}

	public static function getGridByCollect(Collect $eCollect): array {

		$cCollectPrice = CollectPrice::model()
			->select(self::getCollectSelection())
			->whereCollect($eCollect)
			->whereOutside($eCollect->isOutside())
			->getCollection();

		$grid = [];

		foreach($cCollectPrice as $eCollectPrice) {
			$grid[$eCollectPrice['area']][$eCollectPrice['organic']] ??= new \Collection();
			$grid[$eCollectPrice['area']][$eCollectPrice['organic']][] = $eCollectPrice;
		}

		return array_map(fn(array $cCollectPriceByOrganic) => array_map(self::group(...), $cCollectPriceByOrganic), $grid);

	}

	/**
	 * Pose les extrêmes sans écrêtage sur les prix d'une variante gelés avant qu'ils ne s'écrivent,
	 * d'après la grille que le calcul rend sur les mêmes réponses et les mêmes réglages. Seules les
	 * lignes existantes et encore sans extrêmes s'écrivent : la reprise ne crée ni ne réécrit aucun
	 * prix. Rend le nombre de lignes écrites.
	 */
	public static function updateExtremes(Collect $eCollect, array $grid, bool $outside): int {

		$cCollectPrice = CollectPrice::model()
			->select(['id', 'quotation', 'type', 'area', 'organic'])
			->whereCollect($eCollect)
			->whereOutside($outside)
			->whereProductHighest(NULL)
			->getCollection();

		$updated = 0;

		foreach($cCollectPrice as $eCollectPrice) {

			// Une cotation exclue par le réseau depuis le gel sort de la grille recalculée, et sa ligne
			// gelée garde alors son tiret.
			$cQuotation = $grid[$eCollectPrice['area']][$eCollectPrice['organic']] ?? new \Collection();

			if($cQuotation->offsetExists($eCollectPrice['quotation']['id']) === FALSE) {
				continue;
			}

			$result = $cQuotation[$eCollectPrice['quotation']['id']][match($eCollectPrice['type']) {
				CollectPrice::PRIVATE => 'resultPrivate',
				CollectPrice::PRO => 'resultPro',
			}];

			if($result === NULL) {
				continue;
			}

			$eCollectPrice['productLowest'] = $result['lowest'];
			$eCollectPrice['productHighest'] = $result['highest'];

			self::update($eCollectPrice, ['productLowest', 'productHighest']);

			$updated++;

		}

		return $updated;

	}

	private static function getCollectSelection(bool $extremes = FALSE): array {

		$select = CollectPrice::getSelection();

		if($extremes === FALSE) {
			$select = array_values(array_diff($select, ['productLowest', 'productHighest']));
		}

		$select['quotation'] = ReferenceLib::getQuotationSelection();

		return $select;

	}

	private static function group(\Collection $cCollectPrice, bool $extremes = FALSE): \Collection {

		$cQuotation = new \Collection();

		foreach($cCollectPrice as $eCollectPrice) {

			$quotationId = $eCollectPrice['quotation']['id'];

			if($cQuotation->offsetExists($quotationId)) {
				$eQuotation = $cQuotation[$quotationId];
			} else {
				$eQuotation = $eCollectPrice['quotation'];
				$eQuotation['resultPrivate'] = NULL;
				$eQuotation['resultPro'] = NULL;
			}

			$property = ($eCollectPrice['type'] === CollectPrice::PRIVATE) ? 'resultPrivate' : 'resultPro';

			$eQuotation[$property] = [
				'n' => $eCollectPrice['productStructures'],
				'price' => (float)$eCollectPrice['productPrice'],
				'median' => ($eCollectPrice['productMedian'] === NULL) ? NULL : (float)$eCollectPrice['productMedian'],
				'min' => ($eCollectPrice['productLow'] === NULL) ? NULL : (float)$eCollectPrice['productLow'],
				'max' => ($eCollectPrice['productHigh'] === NULL) ? NULL : (float)$eCollectPrice['productHigh'],
			];

			if($extremes) {
				$eQuotation[$property]['lowest'] = ($eCollectPrice['productLowest'] === NULL) ? NULL : (float)$eCollectPrice['productLowest'];
				$eQuotation[$property]['highest'] = ($eCollectPrice['productHighest'] === NULL) ? NULL : (float)$eCollectPrice['productHighest'];
			}

			$cQuotation[$quotationId] = $eQuotation;

		}

		return SuggestionLib::sortByPlant($cQuotation);

	}

	/**
	 * Retire la fourchette des prix d'une collecte, pour un lecteur qui n'y a pas droit.
	 *
	 * Les bornes partent de la donnée et non du seul rendu : ce que la page ne reçoit pas,
	 * aucune vue ne peut le laisser passer.
	 */
	public static function removeRanges(\Collection $cQuotation): void {

		foreach($cQuotation as $eQuotation) {

			foreach(['resultPrivate', 'resultPro'] as $property) {

				if($eQuotation[$property] !== NULL) {
					$eQuotation[$property]['min'] = NULL;
					$eQuotation[$property]['max'] = NULL;
				}

			}

		}

	}

}
?>
