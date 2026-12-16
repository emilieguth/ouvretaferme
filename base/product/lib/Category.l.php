<?php
namespace product;

class CategoryLib extends CategoryCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'icon'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name', 'icon'];
	}

	public static function getByStructure(\structure\Structure $eStructure, mixed $id = NULL, ?string $index = NULL): \Collection|Category {

		$expects = 'collection';

		if($id !== NULL) {
			$expects = 'element';
			Category::model()->whereId($id);
		}

		Category::model()
			->select(Category::getSelection())
			->whereStructure($eStructure)
			->sort([
				'position' => SORT_ASC,
				'id' => SORT_ASC
			]);

		if($expects === 'element') {
			return Category::model()->get();
		} else {
			return Category::model()->getCollection(NULL, NULL, $index);
		}

	}

	public static function getByStructures(\Collection $cStructure): \Collection {

		return Category::model()
			->select(Category::getSelection())
			->whereStructure('IN', $cStructure)
			->sort([
				'position' => SORT_ASC,
				'id' => SORT_ASC
			])
			->getCollection();

	}

	public static function create(Category $e): void {

		Category::model()->beginTransaction();

		$e['position'] = Category::model()
			->whereStructure($e['structure'])
			->count() + 1;

		parent::create($e);

		Category::model()->commit();

	}

	/**
	 * Échange la catégorie avec l'élément voisin du dessus (`-1`) ou du dessous (`1`), le plus proche dans ce sens :
	 * une position laissée vide par une suppression ne l'arrête pas. Sans voisin, la catégorie est déjà en tête
	 * ou en dernier, et rien ne bouge. La page se recharge après chaque clic, et un clic répété sur une flèche
	 * arrive quand le bord est déjà atteint.
	 */
	public static function incrementPosition(Category $e, int $increment): void {

		$e->expects(['structure']);

		if($increment !== -1 and $increment !== 1) {
			return;
		}

		$eStructure = $e['structure'];

		Category::model()->beginTransaction();

		$position = Category::model()
			->whereId($e)
			->getValue('position');

		$eCategoryNeighbour = Category::model()
			->select(['id', 'position'])
			->whereStructure($eStructure)
			->wherePosition(($increment === -1) ? '<' : '>', $position)
			->sort(['position' => ($increment === -1) ? SORT_DESC : SORT_ASC])
			->get();

		if($eCategoryNeighbour->notEmpty()) {

			Category::model()->update($eCategoryNeighbour, [
				'position' => $position
			]);

			Category::model()->update($e, [
				'position' => $eCategoryNeighbour['position']
			]);

		}

		Category::model()->commit();

	}

	public static function delete(Category $e): void {

		$e->expects(['id', 'structure']);

		Category::model()->beginTransaction();

		Product::model()
			->whereCategory($e)
			->update([
				'category' => new Category()
			]);

		parent::delete($e);

		self::reorder($e['structure']);

		Category::model()->commit();

	}

	public static function reorder(\structure\Structure $eStructure): void {

		$cCategory = self::getByStructure($eStructure);

		$position = 1;

		foreach($cCategory as $eCategory) {

			Category::model()->update($eCategory, [
				'position' => $position++
			]);

		}

	}

}
?>
