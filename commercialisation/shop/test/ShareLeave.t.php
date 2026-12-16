<?php
namespace shop;

/**
 * Le retrait d'un producteur d'une boutique collective, par `ShopLib::leaveShared()`.
 *
 * Ce qui s'y prouve :
 * 1. la participation disparaît et les survivantes se renumérotent sans trou, **même quand la
 *    collection de la boutique a déjà été lue dans la même requête**. C'est le cas courant et non
 *    un cas tordu : l'écran qui propose le retrait lit les participations pour les afficher.
 *    `ShareLib::getByShop()` mémoïse sa collection le temps de la requête et `ShareLib::delete()`
 *    la relit pour renuméroter, donc un cache tiède fait compter une participation qui n'existe
 *    plus et décale toutes celles qui restent ;
 * 2. retirer une structure qui ne participe pas ne touche à rien et ne lève pas.
 *
 * Décor : `ShopSharedFixtureTest`, deux structures productrices semées dans `init()`.
 *
 * Lancement : dev/test package=shop file=ShareLeave
 */
class ShareLeaveTest extends ShopSharedFixtureTest {

	public function testLeaveRenumbersWithWarmCache(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eShop = $this->createSharedShop();

		$positions = $this->readPositions($eShop);

		if(count($positions) < 2) {
			$this->assertFail('la boutique ne porte pas deux participations : un retrait ne pourrait décaler personne');
			return;
		}

		$this->assertEquals(range(1, count($positions)), array_values($positions), 'les participations ne partent pas numérotées de 1 : le trou cherché ensuite ne prouverait rien');

		$structureA = $this->eStructureA['id'];

		$this->assertTrue(array_key_exists($structureA, $positions), 'la structure retirée ne participe pas : le cas ne prouve rien');

		// La lecture qui tiédit le cache, exactement comme l'écran qui montre les participations avant
		// de proposer le retrait.
		ShareLib::getByShop($eShop);

		ShopLib::leaveShared($eShop, $this->eStructureA);

		$positionsAfter = $this->readPositions($eShop);

		$this->assertFalse(array_key_exists($structureA, $positionsAfter), 'la participation retirée est encore là');
		$this->assertEquals(count($positions) - 1, count($positionsAfter), 'le retrait emporte plus d\'une participation');
		$this->assertEquals(range(1, count($positionsAfter)), array_values($positionsAfter), 'les participations qui restent gardent un trou dans leurs positions');

	}

	public function testLeaveWithoutShareWritesNothing(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eShop = $this->createSharedShop();

		ShopLib::leaveShared($eShop, $this->eStructureA);

		$positions = $this->readPositions($eShop);

		ShopLib::leaveShared($eShop, $this->eStructureA);

		$this->assertEquals($positions, $this->readPositions($eShop), 'retirer une structure qui ne participe pas change les participations');

	}

	/** Les positions de la boutique, relues en base, indexées par structure et triées par position. */
	private function readPositions(Shop $eShop): array {

		$positions = [];

		$cShare = Share::model()
			->select(['id', 'structure', 'position'])
			->whereShop($eShop)
			->sort(['position' => SORT_ASC])
			->getCollection();

		foreach($cShare as $eShare) {
			$positions[$eShare['structure']['id']] = $eShare['position'];
		}

		return $positions;

	}

}
?>
