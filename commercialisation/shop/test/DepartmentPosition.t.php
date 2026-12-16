<?php
namespace shop;

/**
 * Monter le premier rayon d'une boutique ou descendre le dernier ne fait rien
 * (`DepartmentLib::incrementPosition()`). La page se recharge après chaque clic : un clic répété sur la
 * flèche d'un rayon arrivé en tête pendant ce temps le portait à 0, puis à -1, que la colonne `position`
 * refuse.
 *
 * Tout se pose dans la transaction, sur une boutique neuve de la F2.
 *
 * Lancement : dev/test package=shop file=DepartmentPosition
 */
class DepartmentPositionTest extends \catalog\CatalogFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	const VAT = 'FR_VAT_NORMAL';

	protected function getTransactionModel(): \ModuleModel {
		return new ShopModel();
	}

	public function testRepeatedClicksStayInRange(): void {

		$eShop = $this->createShop('Boutique des rayons');

		$this->createDepartment($eShop);
		$this->createDepartment($eShop);
		$eDepartmentLast = $this->createDepartment($eShop);

		DepartmentLib::incrementPosition($eDepartmentLast, 1);

		$this->assertEquals(3, $this->getPosition($eDepartmentLast), 'le dernier rayon descend encore');

		for($click = 0; $click < 5; $click++) {
			DepartmentLib::incrementPosition($eDepartmentLast, -1);
		}

		$this->assertEquals(1, $this->getPosition($eDepartmentLast), 'le rayon monté en tête sort de la plage des positions');

		$positions = Department::model()
			->whereShop($eShop)
			->sort(['position' => SORT_ASC])
			->getColumn('position');

		$this->assertEquals([1, 2, 3], $positions, 'les positions de la boutique ne vont plus de 1 au nombre de rayons');

	}

	private function getPosition(Department $eDepartment): int {

		return Department::model()
			->whereId($eDepartment)
			->getValue('position');

	}

	private function createDepartment(Shop $eShop): Department {

		$eDepartment = new Department([
			'shop' => $eShop,
			'name' => 'Rayon du décor '.uniqid(),
			'icon' => NULL
		]);

		DepartmentLib::create($eDepartment);

		return $eDepartment;

	}

}
?>
