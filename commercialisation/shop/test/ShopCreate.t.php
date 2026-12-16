<?php
namespace shop;

use structure\Structure;

/**
 * Qui peut créer quelle boutique (lot B1 du chantier AMAP).
 *
 * Deux portes, qui lisent la même paire de règles, `Shop::acceptCreateShared()` et
 * `Shop::acceptCreateNotShared()` :
 *
 * 1. `acceptCreate()`, que `ModulePage` valide sur `/shop/:create` et `/shop/:doStart`. `shared` NULL
 *    laisse passer qui peut créer au moins une des deux : c'est la question que pose le bouton
 *    « Nouvelle boutique » de la liste.
 * 2. L'étape `shared.structure` de `build()`, qui juge la valeur réellement écrite. Sans elle, un POST
 *    sans `shared` passait la porte 1 par son bras NULL, puis `build()` castait NULL en
 *    FALSE sur une colonne `bool` non nullable (`Module.php:666-692`) : une boutique personnelle naissait
 *    sur un groupement, une AMAP ou une communauté.
 *
 * La règle ne lit que le type de la structure : des éléments neufs la prouvent, sans base ni semis.
 * Les quatre types de `structure.yml` sont croisés avec les trois valeurs de `shared` ; un type ajouté à
 * l'enum sans être déclaré ici fait échouer `testEveryStructureTypeIsDeclared()`.
 *
 * Lancement : dev/test package=shop file=ShopCreate
 */
class ShopCreateTest extends \Test {

	/**
	 * Verdict attendu par type de structure : boutique personnelle (`shared` FALSE), boutique partagée
	 * (`shared` TRUE).
	 * - producteur : personnelle seulement, la partagée naîtra de la bascule de P4 (lot 0.1, 4A) ;
	 * - groupement : partagée seulement, c'est sa raison d'être ;
	 * - AMAP : partagée seulement, c'est la boutique du collectif (B1) ; elle ne vend pas en son nom ;
	 * - communauté : aucune, elle ne vend pas.
	 */
	const EXPECTED = [
		Structure::PRODUCER => ['personal' => TRUE, 'shared' => FALSE],
		Structure::SHOP => ['personal' => FALSE, 'shared' => TRUE],
		Structure::AMAP => ['personal' => FALSE, 'shared' => TRUE],
		Structure::COMMUNITY => ['personal' => FALSE, 'shared' => FALSE],
	];

	public function testEveryStructureTypeIsDeclared(): void {

		$types = Structure::model()->getPropertyEnum('type');

		sort($types);
		$declared = array_keys(self::EXPECTED);
		sort($declared);

		$this->assertEquals($types, $declared, 'chaque type de structure doit dire quelle boutique il peut créer');

	}

	/** La porte 1 : NULL laisse passer qui peut créer au moins une des deux, FALSE et TRUE suivent la table. */
	public function testAcceptCreate(): void {

		foreach(self::EXPECTED as $type => $expected) {

			$this->assertEquals(($expected['personal'] or $expected['shared']), $this->getShop($type, NULL)->acceptCreate(), $type.', shared NULL : le bouton « Nouvelle boutique » s\'affiche');
			$this->assertEquals($expected['personal'], $this->getShop($type, FALSE)->acceptCreate(), $type.', shared FALSE');
			$this->assertEquals($expected['shared'], $this->getShop($type, TRUE)->acceptCreate(), $type.', shared TRUE');

			$this->assertEquals($expected['personal'], $this->getShop($type, NULL)->acceptCreateNotShared(), $type.', acceptCreateNotShared()');
			$this->assertEquals($expected['shared'], $this->getShop($type, NULL)->acceptCreateShared(), $type.', acceptCreateShared()');

		}

	}

	/**
	 * La porte 2, sur un élément dont `shared` vaut NULL, FALSE ou TRUE : ce que le POST y écrit est jugé
	 * par `build()`, quelle que soit la valeur que la page y a posée d'abord.
	 */
	public function testBuildShared(): void {

		foreach(self::EXPECTED as $type => $expected) {

			$this->assertBuild($type, ['shared' => '1'], $expected['shared'], TRUE, 'shared=1 posté');
			$this->assertBuild($type, ['shared' => '0'], $expected['personal'], FALSE, 'shared=0 posté');
			$this->assertBuild($type, [], $expected['personal'], FALSE, 'shared non posté, casté en FALSE');

		}

	}

	private function assertBuild(string $type, array $input, bool $accepted, bool $shared, string $case): void {

		$eShop = $this->getShop($type, isset($input['shared']) ? (bool)$input['shared'] : NULL);

		$fw = new \FailWatch();

		$eShop->build(['shared'], $input, new \PropertyList('create'));

		if($accepted) {
			$this->assertTrue($fw->ok(), $type.', '.$case.' : refusé à tort, '.json_encode($fw->get()));
			$this->assertEquals($shared, $eShop['shared'], $type.', '.$case.' : valeur écrite');
		} else {
			$this->assertTrue($fw->has('Shop::shared.structure'), $type.', '.$case.' : accepté à tort, '.json_encode($fw->get()));
		}

	}

	private function getShop(string $type, ?bool $shared): Shop {

		return new Shop([
			'structure' => new Structure(['type' => $type]),
			'shared' => $shared
		]);

	}

}
?>
