<?php
namespace series;

/**
 * Un nom qui ne fait que répéter l'espèce de la production, numéro mis à part (`Series::isNamedAfter()`) : sur le plan de
 * culture, une production sans variété y écrit « Variété non renseignée » à la place du nom caché, quand un nom choisi par
 * l'utilisateur ou celui d'une série à plusieurs productions garde sa place (`CultivationUi::getVarietyMissing()`).
 *
 * Lancement : dev/test package=series file=SeriesNamedAfter
 */
class SeriesNamedAfterTest extends \Test {

	public function testOnlyTheSpeciesNameRepeatsTheSpecies(): void {

		$ePlant = new \plant\Plant(['name' => 'Ail']);

		$this->assertTrue($this->series('Ail')->isNamedAfter($ePlant), 'le nom donné à la création');
		$this->assertTrue($this->series('Ail 2')->isNamedAfter($ePlant), 'le numéro de « Numéroter » ne change pas le nom');
		$this->assertTrue($this->series('Ail #3')->isNamedAfter($ePlant));

		$this->assertFalse($this->series('Ail rose')->isNamedAfter($ePlant), 'un nom choisi par l\'utilisateur');
		$this->assertFalse($this->series('Ail + Oignon')->isNamedAfter($ePlant), 'le nom d\'une série à plusieurs productions');
		$this->assertFalse($this->series('Oignon')->isNamedAfter($ePlant), 'le nom d\'une autre espèce');

	}

	private function series(string $name): Series {
		return new Series(['name' => $name]);
	}

}
