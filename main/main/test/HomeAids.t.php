<?php
namespace main;

/**
 * Le bloc des aides de l'accueil connecté : qui le voit. La population vaut pour une ferme seule :
 * l'AMAP ou le groupe d'un compte sans ferme ne l'ouvre pas. Où mène son bouton s'éprouve dans aid,
 * qui le rend (`production/aid/test/HomeAids.t.php`).
 *
 * Aucun cas ne touche la base : les structures se construisent ici, comme les range `ccStructureUser`.
 *
 * Lancement : dev/test package=main file=HomeAids
 */
class HomeAidsTest extends \Test {

	public function testAccountWithoutStructureGetsNoStructure(): void {

		$this->assertTrue(PageLib::getProducerStructure($this->getStructures([]))->empty());

	}

	public function testAmapOrCommunityAloneGetsNoStructure(): void {

		$ccStructure = $this->getStructures([
			\structure\Structure::AMAP => [21],
			\structure\Structure::COMMUNITY => [22],
		]);

		$this->assertTrue(PageLib::getProducerStructure($ccStructure)->empty());

	}

	public function testProducerGetsItsFirstFarm(): void {

		$ccStructure = $this->getStructures([
			\structure\Structure::AMAP => [21],
			\structure\Structure::PRODUCER => [12, 13],
		]);

		$this->assertEquals(12, PageLib::getProducerStructure($ccStructure)['id']);

	}

	private function getStructures(array $idsByType): \Collection {

		$ccStructure = new \Collection();
		$ccStructure->setDepth(2);

		foreach($idsByType as $type => $ids) {

			$cStructure = new \Collection();

			foreach($ids as $id) {
				$cStructure[$id] = new \structure\Structure(['id' => $id, 'type' => $type]);
			}

			$ccStructure[$type] = $cStructure;

		}

		return $ccStructure;

	}

}
?>
