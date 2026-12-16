<?php
namespace work;

/**
 * Monter la première catégorie de travail ou descendre la dernière ne fait rien
 * (`CategoryLib::incrementPosition()`). La page se recharge après chaque clic : un clic répété sur la
 * flèche d'une catégorie arrivée en tête pendant ce temps la portait à 0, puis à -1, que la colonne
 * `position` refuse.
 *
 * Les catégories de la F1 servent telles quelles, et tout ce qui bouge est annulé en fin de test.
 *
 * Lancement : dev/test package=work file=CategoryPosition
 */
class CategoryPositionTest extends \dev\TransactionTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	private \structure\Structure $eStructure;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		if($this->eStructure->empty()) {
			throw new \Exception('Structure de référence #'.self::STRUCTURE.' introuvable : sème le décor par structure/configure/fixtureAi write=1, ou importe la copie de production pour une structure réelle');
		}

		// Les catégories vivent dans la base de la structure, qui se migre ici, hors de la transaction
		\structure\StructureLib::connectDatabase($this->eStructure, migrate: TRUE);

	}

	protected function getTransactionModel(): \ModuleModel {
		return new CategoryModel();
	}

	public function testRepeatedClicksStayInRange(): void {

		$cCategory = Category::model()
			->select(['id', 'structure', 'position'])
			->whereStructure($this->eStructure)
			->sort(['position' => SORT_ASC])
			->getCollection();

		if($this->assertDecorPresent($cCategory->count() >= 2, 'deux catégories de travail sur la structure de référence') === FALSE) {
			return;
		}

		$positions = $cCategory->getColumn('position');

		if($this->assertEquals(range(1, $cCategory->count()), $positions, 'le décor ne range pas ses catégories de 1 au nombre de catégories') === FALSE) {
			return;
		}

		$eCategoryLast = $cCategory->last();

		CategoryLib::incrementPosition($eCategoryLast, 1);

		$this->assertEquals($cCategory->count(), $this->getPosition($eCategoryLast), 'la dernière catégorie descend encore');

		for($click = 0; $click < $cCategory->count() + 2; $click++) {
			CategoryLib::incrementPosition($eCategoryLast, -1);
		}

		$this->assertEquals(1, $this->getPosition($eCategoryLast), 'la catégorie montée en tête sort de la plage des positions');

		$this->assertEquals($positions, Category::model()
			->whereStructure($this->eStructure)
			->sort(['position' => SORT_ASC])
			->getColumn('position'), 'les positions de la structure ne vont plus de 1 au nombre de catégories');

	}

	private function getPosition(Category $eCategory): int {

		return Category::model()
			->whereId($eCategory)
			->getValue('position');

	}

}
?>
