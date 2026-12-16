<?php
namespace work;

class CategoryLib extends CategoryCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name'];
	}

	public static function duplicateForStructure(\structure\Structure $eStructure): \Collection {

		$cCategory = new \Collection();

		foreach(\reference\WorkCategoryLib::getAll() as $eWorkCategory) {

			$eCategory = new Category($eWorkCategory->extracts(['name', 'fqn', 'position']));
			$eCategory['structure'] = $eStructure;

			Category::model()->insert($eCategory);

			$cCategory[$eWorkCategory['id']] = $eCategory;

		}

		return $cCategory;

	}

	public static function getByStructure(\structure\Structure $eStructure, mixed $id = NULL, array|string|null $fqn = NULL, ?string $index = NULL): \Collection|Category {

		$expects = 'collection';

		if($id !== NULL) {
			$expects = 'element';
			Category::model()->whereId($id);
		}

		if($fqn !== NULL) {
			if(is_string($fqn)) {
				$expects = 'element';
				Category::model()->whereFqn($fqn);
			} else {
				Category::model()->where('fqn', 'IN', $fqn);
			}
		}

		Category::model()
			->select(Category::getSelection())
			->whereStructure($eStructure)
			->sort(['position' => SORT_ASC]);

		if($expects === 'element') {
			return Category::model()->get();
		} else {
			return Category::model()->getCollection(NULL, NULL, $index);
		}

	}

	/**
	 * Les catégories demandées, `[id de structure => Collection de catégories indexée par id et
	 * rangée par position]`, `$categoryIdsByStructure` donnant `[id de structure => [id de
	 * catégorie, …]]`, chaque catégorie portant `$properties`. Même forme que
	 * `\plant\PlantLib::getByStructures()`, et pour la même raison : un id de catégorie n'est unique
	 * que borné par sa structure.
	 */
	public static function getByStructures(array $categoryIdsByStructure, array $properties): array {

		$cStructure = new \Collection();

		foreach(array_keys($categoryIdsByStructure) as $structureId) {
			$cStructure[$structureId] = new \structure\Structure(['id' => $structureId]);
		}

		return \structure\StructureLib::runByStructures($cStructure, function(\structure\Structure $eStructure) use($categoryIdsByStructure, $properties) {

			if($categoryIdsByStructure[$eStructure['id']] === []) {
				return new \Collection();
			}

			return Category::model()
				->select(['id', 'structure', ...$properties])
				->whereStructure($eStructure)
				->whereId('IN', $categoryIdsByStructure[$eStructure['id']])
				->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
				->getCollection(index: 'id');

		});

	}

	public static function create(Category $e): void {

		Category::model()->beginTransaction();

		$categories = Category::model()
			->whereStructure($e['structure'])
			->count();

		if($categories === WorkSetting::CATEGORIES_LIMIT) {

			Category::fail('limitReached');

			Category::model()->rollBack();

			return;

		}

		$e['position'] = $categories + 1;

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

		$e->expects(['id', 'structure', 'fqn']);

		if(in_array($e['fqn'], WorkSetting::CATEGORIES_STRUCTURELLES, TRUE)) {
			Category::fail('deleteMandatory');
			return;
		}

		if(
			Action::model()
				->whereStructure($e['structure'])
				->where('JSON_CONTAINS(categories, \''.$e['id'].'\')')
				->exists() or
			\series\Task::model()
				->whereStructure($e['structure'])
				->whereCategory($e)
				->exists()
		) {
			Category::fail('deleteUsed');
			return;
		}

		Category::model()->beginTransaction();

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
