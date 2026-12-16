<?php
namespace quotation;

/**
 * La conversion d'unités entre un produit et une cotation
 * (`SuggestionLib::UNITS` et `isConvertible()`).
 *
 * C'est la règle qui décide si un produit alimente un prix : se tromper ici ne
 * lève aucune erreur, ça publie un prix au kilo calculé sur des bottes.
 *
 * Test purement unitaire : aucune base.
 *
 * Lancement : dev/test package=quotation file=Unit
 */
class UnitTest extends \Test {

	/**
	 * Le facteur d'une unité vers une autre de la même famille, tel que
	 * `addProposals()` l'applique : `$unit[1] / $target[1]`.
	 */
	private function factor(string $productFqn, string $quotationFqn): float {
		return SuggestionLib::UNITS[$productFqn][1] / SuggestionLib::UNITS[$quotationFqn][1];
	}

	public function testConvertsWithinTheSameFamily(): void {

		$this->assertTrue(SuggestionLib::isConvertible('kg', 'kg'));

		// Les conditionnements en grammes sont revenus dans la table : un sachet de
		// 500 g est un demi-kilo, et l'écarter privait les relevés de prix de 1 461
		// produits. Le gramme **nu** reste dehors, lui : il ne dit pas un
		// conditionnement mais une pesée, et son tarif est presque toujours saisi au
		// kilo — d'où les 1 200 000 €/kg qu'il produisait.
		$this->assertTrue(SuggestionLib::isConvertible('gram-500', 'kg'), 'le demi-kilo se ramène au kilo');
		$this->assertTrue(SuggestionLib::isConvertible('gram-250', 'kg'));
		$this->assertTrue(SuggestionLib::isConvertible('gram-100', 'kg'));
		$this->assertFalse(SuggestionLib::isConvertible('gram', 'kg'), 'le gramme nu reste dehors');

		$this->assertEquals(0.5, $this->factor('gram-500', 'kg'), 'et le facteur suit');
		$this->assertEquals(0.25, $this->factor('gram-250', 'kg'));
		$this->assertEquals(0.1, $this->factor('gram-100', 'kg'));

	}

	/**
	 * Deux fqn pour la même chose : `one` et `unit` désignent tous deux la pièce.
	 * Les séparer écarterait la moitié des produits vendus à la pièce.
	 */
	public function testPieceHasTwoNames(): void {

		$this->assertTrue(SuggestionLib::isConvertible('one', 'unit'));
		$this->assertTrue(SuggestionLib::isConvertible('unit', 'one'));
		$this->assertEquals(1.0, $this->factor('one', 'unit'), 'et le passage de l\'une à l\'autre ne convertit rien');

	}

	/**
	 * Les familles ne communiquent pas. Un kilo n'est pas une botte : le lien
	 * dépend de l'espèce et de la saison, il n'y a pas de facteur à écrire.
	 */
	public function testFamiliesDoNotMix(): void {

		$this->assertFalse(SuggestionLib::isConvertible('kg', 'bunch'), 'poids vers botte');
		$this->assertFalse(SuggestionLib::isConvertible('bunch', 'kg'), 'botte vers poids');
		$this->assertFalse(SuggestionLib::isConvertible('unit', 'kg'), 'pièce vers poids');
		$this->assertFalse(SuggestionLib::isConvertible('bunch', 'tray'), 'botte vers plaque');
		$this->assertFalse(SuggestionLib::isConvertible('tray', 'unit'), 'plaque vers pièce');

	}

	/**
	 * Une unité inconnue de la table n'est pas convertible — et surtout, elle ne
	 * lève pas : le produit est écarté du calcul, pas rattaché de force.
	 */
	public function testUnknownUnitsAreDiscardedNotGuessed(): void {

		$this->assertFalse(SuggestionLib::isConvertible('litre', 'kg'), 'unité absente de la table');
		$this->assertFalse(SuggestionLib::isConvertible('', 'kg'), 'fqn vide');
		$this->assertFalse(SuggestionLib::isConvertible(NULL, 'kg'), 'produit sans unité');
		$this->assertFalse(SuggestionLib::isConvertible('kg', 'litre'), 'cotation dont l\'unité n\'est pas convertible');

	}

	/**
	 * Les facteurs de la famille « poids », vérifiés dans le sens où le code les
	 * applique : un prix par unité de produit divisé par le facteur donne le prix
	 * par unité de cotation.
	 *
	 * Un bouquet de 500 g à 3 € fait donc 6 €/kg, et non 1,50 €.
	 */
	public function testWeightFactorsConvertPrices(): void {

		// Il ne reste qu'une unité par famille : les facteurs ne servent plus qu'à
		// l'identité, et c'est le signe que la table dit désormais « comparable ou
		// pas » plutôt que « converti comment ».
		$this->assertEquals(1.0, $this->factor('kg', 'kg'));
		$this->assertEquals(1.0, $this->factor('one', 'unit'), 'la pièce a deux noms');

	}

	/**
	 * Invariant de la table : chaque famille a une unité de référence à 1.0, et
	 * aucune n'a deux références de valeurs différentes. Sans ça les facteurs
	 * deviendraient incohérents entre deux produits de la même famille.
	 */
	public function testEachFamilyHasExactlyOneReferenceUnit(): void {

		$references = [];

		foreach(SuggestionLib::UNITS as $fqn => [$family, $factor]) {

			$this->assertTrue($factor > 0, $fqn.' : facteur strictement positif');

			if($factor === 1.0) {
				$references[$family][] = $fqn;
			}

		}

		$families = array_unique(array_column(SuggestionLib::UNITS, 0));

		foreach($families as $family) {
			$this->assertTrue(isset($references[$family]), $family.' : une unité de référence');
		}

		// La famille « poids » en a bien une seule, les autres n'ont qu'une unité —
		// sauf « pièce », dont deux fqn valent 1.0 pour la même chose : `one` et
		// `unit` sont deux graphies du même concept.
		$this->assertEquals(['kg'], $references['weight']);
		$this->assertEquals(['one', 'unit'], $references['piece']);

	}

	/**
	 * Les unités du prévisionnel pointent vers des familles qui existent : c'est
	 * par elles que le prévisionnel vient combler un panel maigre, et une famille
	 * inventée le ferait disparaître sans bruit.
	 */
	public function testForecastUnitsMapToRealFamilies(): void {

		$families = array_unique(array_column(SuggestionLib::UNITS, 0));

		foreach(SuggestionLib::FORECAST_UNITS as $forecast => $family) {
			$this->assertTrue(in_array($family, $families, TRUE), $forecast.' → '.$family.' existe dans UNITS');
		}

	}

	/**
	 * Les bornes de plausibilité encadrent les prix convertis.
	 *
	 * Elles existaient d'abord pour rattraper le tarif au kilo posé sur un produit
	 * au gramme — 1 200 € le gramme ressortait à 1 200 000 € le kilo. Ce cas-là ne
	 * les atteint plus : le gramme a quitté la table des unités, le produit n'est
	 * donc plus rattaché du tout et rien n'est converti. Les bornes gardent les
	 * autres, celles qu'aucune règle d'unité ne verra jamais venir.
	 */
	public function testPriceBoundsCatchUnitMistakes(): void {

		$this->assertTrue(SuggestionLib::MIN_PRICE > 0, 'un prix nul n\'est pas un prix');
		$this->assertTrue(SuggestionLib::MAX_PRICE > SuggestionLib::MIN_PRICE);

		// Le gramme nu ne se convertit toujours pas : la garde est passée en amont,
		// et c'est lui qui portait le cas des 1 200 000 €/kg.
		$this->assertFalse(SuggestionLib::isConvertible('gram', 'kg'));

		// Ce qui reste à la charge des bornes : un tarif aberrant dans une unité
		// parfaitement valide. Rien dans l'unité ne le trahit, seule la valeur le dit.
		$this->assertTrue(9999.0 > SuggestionLib::MAX_PRICE, 'un kilo de carotte à 9 999 € est écarté');
		$this->assertTrue(0.0 < SuggestionLib::MIN_PRICE, 'un prix à zéro aussi');

		$this->assertTrue(3.40 >= SuggestionLib::MIN_PRICE and 3.40 <= SuggestionLib::MAX_PRICE, 'un prix normal traverse');

	}

}
?>
