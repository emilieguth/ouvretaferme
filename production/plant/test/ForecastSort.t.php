<?php
namespace plant;

/**
 * Le tri du tableau du prévisionnel financier (`ForecastLib::sortPlants()`), demandé par l'adresse
 * (`ForecastLib::getSearch()`) : l'ordre des espèces dans chaque colonne et dans les deux sens, les espèces sans valeur
 * gardées en bas, les prix et les volumes groupés par unité, les ventes et la surface additionnées entre les unités
 * d'une espèce.
 *
 * Rien n'est lu ni écrit en base : les prévisions sont construites à la main, avec ce que `fillCultivations()` pose.
 *
 * Lancement : dev/test package=plant file=ForecastSort
 */
class ForecastSortTest extends \Test {

	/**
	 * Le tableau de cinq espèces, dans l'ordre alphabétique où `fillCultivations()` le rend :
	 * - Ail, en kg, tout renseigné ;
	 * - Basilic, en bottes seulement ;
	 * - Carotte, en kg et en bottes ;
	 * - Fenouil, en kg, sans objectif ni prix, au plan de culture seul ;
	 * - Navet, en kg, où rien n'est saisi ni cultivé.
	 */
	private function getForecasts(): \Collection {

		$rows = [
			[1, 'Ail', Forecast::KG, ['privatePrice' => 11.0, 'proPrice' => 9.0, 'quantity' => 50, 'salesForecast' => 531.0, 'area' => 225.0, 'harvestKept' => 225.0, 'salesSeries' => 2390.0]],
			[2, 'Basilic', Forecast::BUNCH, ['privatePrice' => 1.5, 'proPrice' => NULL, 'quantity' => 400, 'salesForecast' => 600.0, 'area' => 30.0, 'harvestKept' => 500.0, 'salesSeries' => 750.0]],
			[3, 'Carotte', Forecast::KG, ['privatePrice' => 3.0, 'proPrice' => 2.0, 'quantity' => 1000, 'salesForecast' => 2800.0, 'area' => 400.0, 'harvestKept' => 900.0, 'salesSeries' => 2520.0]],
			[3, 'Carotte', Forecast::BUNCH, ['privatePrice' => 2.5, 'proPrice' => NULL, 'quantity' => 200, 'salesForecast' => 500.0, 'area' => 100.0, 'harvestKept' => 0.0, 'salesSeries' => 0.0]],
			[4, 'Fenouil', Forecast::KG, ['privatePrice' => NULL, 'proPrice' => NULL, 'quantity' => NULL, 'salesForecast' => 0.0, 'area' => 120.0, 'harvestKept' => 300.0, 'salesSeries' => 0.0]],
			[5, 'Navet', Forecast::KG, ['privatePrice' => NULL, 'proPrice' => NULL, 'quantity' => NULL, 'salesForecast' => 0.0, 'area' => 0.0, 'harvestKept' => 0.0, 'salesSeries' => 0.0]],
		];

		$ccForecast = new \Collection();

		foreach($rows as [$plantId, $name, $unit, $values]) {

			$ccForecast[$plantId] ??= new \Collection();
			$ccForecast[$plantId][$unit] = new Forecast([
				'plant' => new Plant(['id' => $plantId, 'name' => $name]),
				'unit' => $unit,
			] + $values);

		}

		return $ccForecast;

	}

	/**
	 * Les noms des espèces dans l'ordre du tableau trié par ce que porte l'adresse.
	 */
	private function getOrder(?string $sort, ?\Collection $ccForecast = NULL): array {

		$ccForecast ??= $this->getForecasts();

		ForecastLib::sortPlants($ccForecast, ForecastLib::getSearch($sort));

		$names = [];
		foreach($ccForecast as $cForecast) {
			$names[] = $cForecast->first()['plant']['name'];
		}

		return $names;

	}

	public function testDefault(): void {

		$alphabetical = ['Ail', 'Basilic', 'Carotte', 'Fenouil', 'Navet'];

		$this->assertEquals($alphabetical, $this->getOrder(NULL), 'sans tri, l\'ordre des espèces');
		$this->assertEquals($alphabetical, $this->getOrder(''), 'un tri vide est l\'ordre par défaut');
		$this->assertEquals($alphabetical, $this->getOrder('plant'), 'le tri par espèce est l\'ordre par défaut');
		$this->assertEquals($alphabetical, $this->getOrder('id-'), 'une colonne inconnue rend l\'ordre par défaut');
		$this->assertEquals(array_reverse($alphabetical), $this->getOrder('plant-'), 'le second clic sur Espèce inverse l\'ordre');
		$this->assertEquals('plant', ForecastLib::getSearch('id-')->getSort(), 'et l\'en-tête ne marque pas la colonne inconnue');

	}

	/**
	 * Les ventes et la surface s'additionnent entre les unités : Carotte compte pour ses kilos et ses bottes.
	 */
	public function testSummed(): void {

		$this->assertEquals(['Carotte', 'Basilic', 'Ail', 'Fenouil', 'Navet'], $this->getOrder('salesForecast-'), 'ventes de l\'objectif, des plus fortes aux plus faibles : 3 300 €, 600 €, 531 €');
		$this->assertEquals(['Ail', 'Basilic', 'Carotte', 'Fenouil', 'Navet'], $this->getOrder('salesForecast'), 'dans l\'autre sens, les espèces sans ventes restent en bas');

		$this->assertEquals(['Carotte', 'Ail', 'Basilic', 'Fenouil', 'Navet'], $this->getOrder('salesSeries-'), 'ventes du plan de culture : 2 520 €, 2 390 €, 750 €');
		$this->assertEquals(['Basilic', 'Ail', 'Carotte', 'Fenouil', 'Navet'], $this->getOrder('salesSeries'), 'et croissantes, Fenouil et Navet toujours en bas, dans l\'ordre des espèces');

		$this->assertEquals(['Carotte', 'Ail', 'Fenouil', 'Basilic', 'Navet'], $this->getOrder('area-'), 'surface : 500, 225, 120 et 30 m², Navet sans série en bas');
		$this->assertEquals(['Basilic', 'Fenouil', 'Ail', 'Carotte', 'Navet'], $this->getOrder('area'), 'surface croissante, Navet en bas');

	}

	/**
	 * Un volume et un prix ne se comparent que dans une unité : les kilos d'abord, puis les bottes, dans les deux sens.
	 * Carotte, qui a les deux, est rangée par ses kilos.
	 */
	public function testByUnit(): void {

		$this->assertEquals(['Carotte', 'Ail', 'Basilic', 'Fenouil', 'Navet'], $this->getOrder('quantity-'), 'volume de l\'objectif : 1 000 kg, 50 kg, puis 400 bottes');
		$this->assertEquals(['Ail', 'Carotte', 'Basilic', 'Fenouil', 'Navet'], $this->getOrder('quantity'), 'croissant : les kilos restent avant les bottes');

		$this->assertEquals(['Carotte', 'Fenouil', 'Ail', 'Basilic', 'Navet'], $this->getOrder('harvestKept-'), 'volume du plan de culture : 900, 300 et 225 kg, puis 500 bottes');
		$this->assertEquals(['Ail', 'Fenouil', 'Carotte', 'Basilic', 'Navet'], $this->getOrder('harvestKept'), 'croissant');

		$this->assertEquals(['Ail', 'Carotte', 'Basilic', 'Fenouil', 'Navet'], $this->getOrder('privatePrice-'), 'prix aux particuliers : 11 et 3 € le kilo, puis 1,50 € la botte');
		$this->assertEquals(['Carotte', 'Ail', 'Basilic', 'Fenouil', 'Navet'], $this->getOrder('privatePrice'), 'croissant');

		$this->assertEquals(['Ail', 'Carotte', 'Basilic', 'Fenouil', 'Navet'], $this->getOrder('proPrice-'), 'prix aux professionnels : Basilic, sans prix, rejoint le bas');
		$this->assertEquals(['Carotte', 'Ail', 'Basilic', 'Fenouil', 'Navet'], $this->getOrder('proPrice'), 'croissant, les trois espèces sans prix dans l\'ordre des espèces');

	}

	/**
	 * Une espèce dont la première unité n'a pas de valeur est rangée par la suivante, et un objectif saisi à zéro, que
	 * l'écran affiche, n'est pas une ligne sans valeur.
	 */
	public function testUnitWithoutValue(): void {

		$ccForecast = $this->getForecasts();
		$ccForecast[3][Forecast::KG]['quantity'] = NULL;
		$ccForecast[1][Forecast::KG]['quantity'] = 0;

		$this->assertEquals(['Ail', 'Basilic', 'Carotte', 'Fenouil', 'Navet'], $this->getOrder('quantity-', $ccForecast), 'Ail à 0 kg reste au-dessus des bottes, Carotte est rangée par ses 200 bottes après les 400 de Basilic');

		$ccForecast = $this->getForecasts();
		$ccForecast[4][Forecast::KG]['proPrice'] = 0.0;

		$this->assertEquals(['Fenouil', 'Carotte', 'Ail', 'Basilic', 'Navet'], $this->getOrder('proPrice', $ccForecast), 'un prix saisi à 0 €, que l\'écran affiche, vient en tête du tri croissant');
		$this->assertEquals(['Ail', 'Carotte', 'Fenouil', 'Basilic', 'Navet'], $this->getOrder('proPrice-', $ccForecast), 'et reste au-dessus des espèces sans prix dans l\'autre sens');

	}

	/**
	 * Les lignes des unités d'une espèce restent ensemble, dans leur ordre.
	 */
	public function testUnitsKept(): void {

		$ccForecast = $this->getForecasts();

		ForecastLib::sortPlants($ccForecast, ForecastLib::getSearch('salesSeries'));

		$this->assertEquals([Forecast::KG, Forecast::BUNCH], array_keys($ccForecast[3]->getArrayCopy()), 'Carotte garde ses kilos puis ses bottes');
		$this->assertEquals([2, 1, 3, 4, 5], array_keys($ccForecast->getArrayCopy()), 'et le tableau reste rangé par espèce');

	}

}
?>
