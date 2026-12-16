<?php
namespace structure;

/**
 * Le décor pose le référentiel de la formation sur une base qui n'en a aucun, celle d'une installation tirée de la
 * copie publique, et ne touche jamais à celui d'une base qui en a un, que l'administration règle. Le cas vide ses
 * tables dans sa transaction : `apply()` entier ne s'y joue pas, la création d'une base de structure validant la
 * transaction d'elle-même.
 *
 * Lancement : dev/test package=structure file=FixtureCatalog
 */
class FixtureCatalogTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new \learning\ThemeModel();
	}

	public function testEnsureOnEmptyBase(): void {

		// Écritures directes : aucun geste du produit ne vide le référentiel
		\learning\Subtheme::model()->all()->delete();
		\learning\Theme::model()->all()->delete();
		\learning\Level::model()->all()->delete();

		$this->assertEquals(['le référentiel de la formation est vide (learning\\ThemeLib::CATALOG, learning\\LevelLib::CATALOG)'], FixtureLib::checkCatalog());

		$this->assertTrue(FixtureLib::ensureCatalog() > 0, 'le référentiel est posé');
		$this->assertEquals(count(\learning\ThemeLib::CATALOG), \learning\Theme::model()->count(), 'chaque thématique du référentiel');
		$this->assertEquals(count(\learning\LevelLib::CATALOG), \learning\Level::model()->count(), 'chaque niveau du référentiel');

		$this->assertEquals([], FixtureLib::checkCatalog(), 'plus rien ne manque');
		$this->assertEquals(0, FixtureLib::ensureCatalog(), 'le second passage n\'écrit rien');

	}

	public function testKeepsAdministeredCatalog(): void {

		$eLevel = \learning\Level::model()
			->select(\learning\Level::getSelection())
			->sort(['position' => SORT_DESC])
			->get();

		// Un niveau retiré par l'administration : le décor ne le rend pas
		\learning\Level::model()->delete($eLevel);

		$count = \learning\Level::model()->count();

		$this->assertEquals([], FixtureLib::checkCatalog());
		$this->assertEquals(0, FixtureLib::ensureCatalog(), 'une base qui a un référentiel le garde');
		$this->assertEquals($count, \learning\Level::model()->count());

	}

}
?>
