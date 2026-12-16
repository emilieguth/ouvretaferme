<?php
namespace selling;

/**
 * Un prix laissé vide se refuse sans que le barème le lise.
 *
 * Erreur de production du 01/10/2026 sur la création d'un prix personnalisé,
 * « Undefined array key "price" » dans Grid::properties() : le champ prix posté vide est refusé
 * par le contrôle du schéma, donc jamais posé sur l'élément, et la comparaison du barème au prix
 * de base le lisait quand même. Le produit écartait déjà ce cas (`skipIfInvalid()`), la grille
 * et l'offre non.
 *
 * Aucune écriture en base : seule la construction est éprouvée.
 *
 * Lancement : dev/test package=selling file=GridEmptyPrice
 */
class GridEmptyPriceTest extends \Test {

	public function testGridRefusesEmptyPriceWithoutReadingIt(): void {

		$this->assertRefusedQuietly(new Grid(), ['price', 'priceDiscount', 'priceSteps'], ['price' => '', 'priceDiscount' => ''], 'Grid::price.check');

	}

	public function testOfferRefusesEmptyPriceWithoutReadingIt(): void {

		$this->assertRefusedQuietly(new \catalog\Offer(), ['price', 'priceSteps'], ['price' => ''], 'Offer::price.check');

	}

	private function assertRefusedQuietly(\Element $e, array $properties, array $input, string $fail): void {

		$warnings = [];

		set_error_handler(function(int $errno, string $message) use(&$warnings) {
			$warnings[] = $message;
			return TRUE;
		});

		$fw = new \FailWatch();

		try {
			$e->build($properties, $input);
		}
		finally {
			restore_error_handler();
		}

		$this->assertEquals([], $warnings, 'le barème lit un prix que le contrôle a refusé : '.implode(', ', $warnings));
		$this->assertTrue($fw->has($fail), 'le prix vide doit être refusé par '.$fail);

	}

}
?>
