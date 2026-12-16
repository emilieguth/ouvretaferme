<?php
namespace company;

/**
 * Ce que la DGFiP accepte dans une zone, quel que soit le canal du dépôt : la longueur mesurée en ISO 8859-15 après
 * translittération, le découpage d'un nom sur plusieurs composants, et la forme juridique par sa catégorie INSEE.
 *
 * Test purement unitaire : aucune connexion à la base n'est ouverte.
 *
 * Lancement : dev/test package=company file=Dgfip
 */
class DgfipTest extends \Test {

	public function testMeasuresAndSplitsInLatin9(): void {

		$this->assertTrue(DgfipLib::fits(str_repeat('é', 35), 35), 'un accent compte pour un caractère');
		$this->assertTrue(DgfipLib::fits(str_repeat('a', 32).'…', 35), 'points de suspension translittérés en trois caractères');
		$this->assertFalse(DgfipLib::fits(str_repeat('a', 33).'…', 35), 'au-delà après translittération');
		$this->assertFalse(DgfipLib::fits('Ferme 🌱', 35), 'hors du jeu');

		$this->assertEquals(['EARL DES JARDINS DE LA VALLEE DU', 'GRAND MORIN'], DgfipLib::split('EARL DES JARDINS DE LA VALLEE DU GRAND MORIN', 35), 'coupé entre deux mots');
		$this->assertEquals(['Société coopérative agricole des', 'prés'], DgfipLib::split('Société coopérative agricole des prés', 35), 'longueur comptée en ISO 8859-15, accents rendus en UTF-8');
		$this->assertEquals(['GAEC DU PRE'], DgfipLib::split('GAEC DU PRE', 35), 'tient en un morceau');
		$this->assertEquals([str_repeat('a', 35), 'aaaaa'], DgfipLib::split(str_repeat('a', 40), 35), 'un mot trop long se coupe');
		$this->assertEquals([], DgfipLib::split('Ferme 🌱', 35), 'hors du jeu');

	}

	public function testLegalForms(): void {

		// Table des formes juridiques et d'exploitation, EZ26V03C99.txt, l. 1241-1764
		$expected = [
			\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL => 'EI',
			\structure\StructureSetting::CATEGORIE_GAEC => 'GEC',
			5410 => 'SRL',
			5500 => 'SA',
			5710 => 'SAS',
			6317 => 'SCB',
			6597 => 'SEA',
			6598 => 'ARL',
			6599 => NULL,
		];

		foreach($expected as $category => $form) {
			$this->assertEquals($form, DgfipLib::getLegalForm($category), (string)$category);
		}

		$this->assertEquals(NULL, DgfipLib::getLegalForm(NULL), 'sans catégorie');

	}

}
?>
