<?php
namespace product;

/**
 * Monter la première catégorie ou descendre la dernière ne fait rien (`CategoryLib::incrementPosition()`).
 * La page se recharge après chaque clic : un clic répété sur la flèche d'une catégorie arrivée en tête
 * pendant ce temps la portait à 0, puis à -1, que la colonne `position` refuse.
 *
 * Tout se pose dans la transaction, sur la F2.
 *
 * Lancement : dev/test package=product file=CategoryPosition
 */
class CategoryPositionTest extends \catalog\CatalogFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	const VAT = 'FR_VAT_NORMAL';

	protected function getTransactionModel(): \ModuleModel {
		return new ProductModel();
	}

	public function testRepeatedClicksStayInRange(): void {

		CategoryLib::reorder($this->eStructure);

		$this->createCategory();
		$this->createCategory();

		$count = Category::model()
			->whereStructure($this->eStructure)
			->count();

		$eCategoryLast = $this->createCategory();

		$this->assertEquals($count + 1, $this->getPosition($eCategoryLast), 'la catégorie créée n\'est pas en dernière position');

		CategoryLib::incrementPosition($eCategoryLast, 1);

		$this->assertEquals($count + 1, $this->getPosition($eCategoryLast), 'la dernière catégorie descend encore');

		for($click = 0; $click < $count + 2; $click++) {
			CategoryLib::incrementPosition($eCategoryLast, -1);
		}

		$this->assertEquals(1, $this->getPosition($eCategoryLast), 'la catégorie montée en tête sort de la plage des positions');

		$positions = Category::model()
			->whereStructure($this->eStructure)
			->sort(['position' => SORT_ASC])
			->getColumn('position');

		$this->assertEquals(range(1, $count + 1), $positions, 'les positions de la structure ne vont plus de 1 au nombre de catégories');

	}

	private function getPosition(Category $eCategory): int {

		return Category::model()
			->whereId($eCategory)
			->getValue('position');

	}

	private function createCategory(): Category {

		$eCategory = new Category([
			'structure' => $this->eStructure,
			'name' => 'Catégorie du décor '.uniqid(),
			'icon' => NULL
		]);

		CategoryLib::create($eCategory);

		return $eCategory;

	}

}
?>
