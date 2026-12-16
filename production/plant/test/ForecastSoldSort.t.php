<?php
namespace plant;

/**
 * Le tri du tableau par espèce du Réalisé (`ForecastSoldLib::sortGroups()`), demandé par l'adresse
 * (`ForecastSoldLib::getSearch()`) : dans chaque groupe, l'ordre des groupes gardé, les montants vides en bas.
 *
 * Lancement : dev/test package=plant file=ForecastSoldSort
 */
class ForecastSoldSortTest extends \Test {

	const TOMATO = 1;
	const CARROT = 2;
	const BASIL = 3;
	const LEEK = 4;
	const RADISH = 5;
	const BEAN = 6;

	private function getPlants(): \Collection {

		$cPlant = new \Collection();

		foreach([self::TOMATO => 'Tomate', self::CARROT => 'Carotte', self::BASIL => 'Basilic', self::LEEK => 'Poireau', self::RADISH => 'Radis', self::BEAN => 'Haricot'] as $id => $name) {
			$cPlant[$id] = new Plant(['id' => $id, 'name' => $name]);
		}

		return $cPlant;

	}

	private function getRow(?float $forecast, ?float $planned, ?float $sold): array {
		return ['forecast' => $forecast, 'planned' => $planned, 'plannedToDate' => NULL, 'sold' => $sold];
	}

	/** Les groupes tels que `compute()` les rend : le premier par nom, le second par réalisé décroissant. */
	private function getGroups(): array {

		return [
			ForecastSoldLib::GOAL => ['sold' => 0.0, 'plants' => [
				self::BASIL => $this->getRow(NULL, 50.0, NULL),
				self::CARROT => $this->getRow(200.0, NULL, 120.0),
				self::LEEK => $this->getRow(80.0, 300.0, -10.0),
				self::TOMATO => $this->getRow(200.0, 100.0, 400.0),
			]],
			ForecastSoldLib::WITHOUT => ['sold' => 0.0, 'plants' => [
				self::RADISH => $this->getRow(NULL, NULL, 90.0),
				self::BEAN => $this->getRow(NULL, NULL, 30.0),
			]],
		];

	}

	private function sort(?string $sort): array {

		$groups = ForecastSoldLib::sortGroups($this->getGroups(), ForecastSoldLib::getSearch($sort), $this->getPlants());

		return [
			array_keys($groups),
			array_keys($groups[ForecastSoldLib::GOAL]['plants']),
			array_keys($groups[ForecastSoldLib::WITHOUT]['plants']),
		];

	}

	/** Sans tri, chaque groupe garde l'ordre de `compute()`, et aucun intitulé n'est marqué. */
	public function testDefault(): void {

		foreach(['sans tri' => NULL, 'un tri vide' => '', 'une colonne inconnue' => 'prices', 'un sens seul' => '-'] as $who => $sort) {

			$this->assertEquals(NULL, ForecastSoldLib::getSearch($sort)->getSort(), $who.', le tri reste vide');
			$this->assertEquals([
				[ForecastSoldLib::GOAL, ForecastSoldLib::WITHOUT],
				[self::BASIL, self::CARROT, self::LEEK, self::TOMATO],
				[self::RADISH, self::BEAN],
			], $this->sort($sort), $who.', l\'ordre de compute()');

		}

	}

	/** Les espèces par nom, dans chaque groupe, puis à l'envers. */
	public function testPlant(): void {

		$this->assertEquals([self::BASIL, self::CARROT, self::LEEK, self::TOMATO], $this->sort('plant')[1]);
		$this->assertEquals([self::BEAN, self::RADISH], $this->sort('plant')[2], 'le second groupe aussi, par nom');
		$this->assertEquals([self::TOMATO, self::LEEK, self::CARROT, self::BASIL], $this->sort('plant-')[1]);
		$this->assertEquals([ForecastSoldLib::GOAL, ForecastSoldLib::WITHOUT], $this->sort('plant-')[0], 'l\'ordre des groupes ne s\'inverse pas');

	}

	/**
	 * Un montant vide reste en bas dans les deux sens, par nom ; à montant égal, l'ordre des noms, dans les deux sens.
	 */
	public function testAmounts(): void {

		$this->assertEquals([self::CARROT, self::TOMATO, self::LEEK, self::BASIL], $this->sort('forecast-')[1], 'carotte et tomate à égalité, par nom, puis le poireau, le basilic sans objectif en bas');
		$this->assertEquals([self::LEEK, self::CARROT, self::TOMATO, self::BASIL], $this->sort('forecast')[1], 'à l\'envers, le basilic toujours en bas');

		$this->assertEquals([self::LEEK, self::TOMATO, self::BASIL, self::CARROT], $this->sort('planned-')[1]);
		$this->assertEquals([self::BASIL, self::TOMATO, self::LEEK, self::CARROT], $this->sort('planned')[1], 'la carotte sans plan de culture reste en bas');

		// Un prévu sous 0,50 €, que l'écran montre à « 0 € », se range comme une valeur et non parmi les absents
		$groups = $this->getGroups();
		$groups[ForecastSoldLib::GOAL]['plants'][self::BASIL]['forecast'] = 0.3;

		$groups = ForecastSoldLib::sortGroups($groups, ForecastSoldLib::getSearch('forecast'), $this->getPlants());
		$this->assertEquals([self::BASIL, self::LEEK, self::CARROT, self::TOMATO], array_keys($groups[ForecastSoldLib::GOAL]['plants']), 'le basilic à 0,30 € en tête du sens croissant');

	}

	/**
	 * Une espèce sans vente n'a pas de réalisé, elle va en bas ; un réalisé négatif, que des avoirs donnent, ou sous
	 * l'euro est montré et se range comme une valeur. Le second groupe se trie aussi.
	 */
	public function testSold(): void {

		$this->assertEquals([self::TOMATO, self::CARROT, self::LEEK, self::BASIL], $this->sort('sold-')[1]);
		$this->assertEquals([self::LEEK, self::CARROT, self::TOMATO, self::BASIL], $this->sort('sold')[1]);
		$this->assertEquals([self::BEAN, self::RADISH], $this->sort('sold')[2], 'le second groupe, du plus bas au plus élevé');

		$groups = $this->getGroups();
		$groups[ForecastSoldLib::GOAL]['plants'][self::BASIL]['sold'] = 0.3;

		$groups = ForecastSoldLib::sortGroups($groups, ForecastSoldLib::getSearch('sold'), $this->getPlants());
		$this->assertEquals([self::LEEK, self::BASIL, self::CARROT, self::TOMATO], array_keys($groups[ForecastSoldLib::GOAL]['plants']), 'le basilic à 0,30 € entre le poireau négatif et la carotte');

	}

}
?>
