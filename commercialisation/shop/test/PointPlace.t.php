<?php
namespace shop;

/**
 * La ville d'un point de retrait déjà écrite dans son adresse libre (`Point::hasPlaceInAddress()`),
 * que la ligne d'adresse de l'AMAP n'écrit alors qu'une fois (`amap\DistributionUi::getPointAddress()`).
 *
 * Aucune écriture : les points sont posés en mémoire.
 *
 * Lancement : dev/test package=shop file=PointPlace
 */
class PointPlaceTest extends \Test {

	private function point(?string $address, ?string $place): Point {
		return new Point(['name' => 'Salle de quartier des Pentes', 'address' => $address, 'place' => $place]);
	}

	public function testPlaceWrittenInTheAddress(): void {

		$this->assertTrue($this->point('12 rue des Tables Claudiennes, 69001 Lyon', 'Lyon')->hasPlaceInAddress(), 'la ville écrite après le code postal n\'est pas reconnue');
		$this->assertTrue($this->point("12 rue des Tables Claudiennes\n69001 LYON", 'Lyon')->hasPlaceInAddress(), 'la ville en capitales, sur sa propre ligne, n\'est pas reconnue');
		$this->assertTrue($this->point('3 place de la Mairie, 42100 Saint-Étienne', 'Saint-Étienne')->hasPlaceInAddress(), 'une ville composée et accentuée n\'est pas reconnue');

	}

	public function testPlaceMissingFromTheAddress(): void {

		$this->assertFalse($this->point('12 rue des Tables Claudiennes', 'Lyon')->hasPlaceInAddress(), 'une adresse sans ville perd la ville');
		$this->assertFalse($this->point('Chemin du Lyonnais', 'Lyon')->hasPlaceInAddress(), 'un mot qui commence par la ville la fait taire');
		$this->assertFalse($this->point(NULL, 'Lyon')->hasPlaceInAddress(), 'un point sans adresse perd sa ville');
		$this->assertFalse($this->point('12 rue des Tables Claudiennes', NULL)->hasPlaceInAddress(), 'un point sans ville passe pour en avoir une');

	}

	public function testAddressLine(): void {

		$this->assertEquals('12 rue des Tables Claudiennes, 69001 Lyon', \amap\DistributionUi::getPointAddress($this->point('12 rue des Tables Claudiennes, 69001 Lyon', 'Lyon')), 'la ville s\'écrit deux fois');
		$this->assertEquals('12 rue des Tables Claudiennes, Lyon', \amap\DistributionUi::getPointAddress($this->point('12 rue des Tables Claudiennes', 'Lyon')), 'la ville manque à une adresse qui ne la porte pas');

	}

}
?>
