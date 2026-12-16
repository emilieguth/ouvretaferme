<?php
namespace shop;

class DepartmentLib extends DepartmentCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'icon'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name', 'icon'];
	}

	public static function getByShop(\shop\Shop $eShop): \Collection {

		return Department::model()
			->select(Department::getSelection())
			->whereShop($eShop)
			->sort(['position' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * La boutique d'un rayon, que la page ouvre avant de le lire : un rayon ne porte pas de structure, et ne se borne
	 * que par sa boutique. NULL pour un rayon qui n'existe pas.
	 */
	public static function getShopId(?int $id): ?int {

		$eDepartment = Department::model()
			->select('shop')
			->whereId($id)
			->get();

		return $eDepartment->empty() ? NULL : $eDepartment['shop']['id'];

	}

	public static function create(Department $e): void {

		Department::model()->beginTransaction();

		$categories = Department::model()
			->whereShop($e['shop'])
			->count();

		$e['position'] = $categories + 1;

		parent::create($e);

		Department::model()->commit();

	}

	/**
	 * Échange le rayon avec l'élément voisin du dessus (`-1`) ou du dessous (`1`), le plus proche dans ce sens :
	 * une position laissée vide par une suppression ne l'arrête pas. Sans voisin, le rayon est déjà en tête
	 * ou en dernier, et rien ne bouge. La page se recharge après chaque clic, et un clic répété sur une flèche
	 * arrive quand le bord est déjà atteint.
	 */
	public static function incrementPosition(Department $e, int $increment): void {

		$e->expects(['shop']);

		if($increment !== -1 and $increment !== 1) {
			return;
		}

		$eShop = $e['shop'];

		Department::model()->beginTransaction();

		$position = Department::model()
			->whereId($e)
			->getValue('position');

		$eDepartmentNeighbour = Department::model()
			->select(['id', 'position'])
			->whereShop($eShop)
			->wherePosition(($increment === -1) ? '<' : '>', $position)
			->sort(['position' => ($increment === -1) ? SORT_DESC : SORT_ASC])
			->get();

		if($eDepartmentNeighbour->notEmpty()) {

			Department::model()->update($eDepartmentNeighbour, [
				'position' => $position
			]);

			Department::model()->update($e, [
				'position' => $eDepartmentNeighbour['position']
			]);

		}

		Department::model()->commit();

	}

	public static function delete(Department $e): void {

		$e->expects(['id', 'shop']);

		Department::model()->beginTransaction();

			Range::model()
				->whereShop($e['shop'])
				->whereDepartment($e)
				->update([
					'department' => NULL
				]);

			parent::delete($e);

			self::reorder($e['shop']);

		Department::model()->commit();

	}

	public static function reorder(\shop\Shop $eShop): void {

		$cDepartment = self::getByShop($eShop);

		$position = 1;

		foreach($cDepartment as $eDepartment) {

			Department::model()->update($eDepartment, [
				'position' => $position++
			]);

		}

	}

}
?>
