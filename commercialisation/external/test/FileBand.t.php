<?php
namespace external;

/**
 * Une photo qui déclare son orientation se lit redressée (`FileLib::getOriented()`) : aucune lecture
 * d'image ne tient compte de cette orientation. Une photo droite part telle quelle, sans être réencodée.
 *
 * Lancement : dev/test package=external file=FileBand
 */
class FileBandTest extends ImportFixtureTest {

	/**
	 * Une photo de `$width` sur `$height`, blanche, ou noire quand `$black`, rayée de bandes de l'autre
	 * couleur sur chaque intervalle `[début, fin[` de `$stripes`.
	 */
	private function getPhoto(int $width, int $height, array $stripes = [], string $format = 'jpeg', bool $black = FALSE): string {

		$image = new \Imagick();
		$image->newImage($width, $height, new \ImagickPixel($black ? 'black' : 'white'));

		foreach($stripes as [$start, $end]) {
			$draw = new \ImagickDraw();
			$draw->setFillColor(new \ImagickPixel($black ? 'white' : 'black'));
			$draw->rectangle(0, $start, $width - 1, $end - 1);
			$image->drawImage($draw);
		}

		$image->setImageFormat($format);

		return $image->getImageBlob();

	}

	/**
	 * Un JPEG qui déclare, comme un téléphone tenu couché, qu'il s'affiche tourné d'un quart de tour
	 * (orientation EXIF 6). ImageMagick n'écrit pas cette balise sans profil EXIF : le segment se pose
	 * à la main, juste après le marqueur de début d'image.
	 */
	private function getPhotoRotated(int $width, int $height): string {

		$tiff = 'MM'.pack('nN', 42, 8).pack('n', 1).pack('nnNnn', 0x0112, 3, 1, 6, 0).pack('N', 0);
		$exif = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\0\0".$tiff;

		$content = $this->getPhoto($width, $height);

		return substr($content, 0, 2).$exif.substr($content, 2);

	}

	private function getSize(string $content): array {
		return array_slice(getimagesizefromstring($content), 0, 2);
	}

	public function testOrientedPhoto(): void {

		$content = $this->getPhoto(1875, 2500);

		$this->assertEquals(['content' => $content, 'mime' => 'image/jpeg'], FileLib::getOriented(FileLib::build($content, 0)), 'une photo droite');
		$this->assertEquals([1000, 3000], $this->getSize(FileLib::getOriented(FileLib::build($this->getPhotoRotated(3000, 1000), 0))['content']), 'une photo couchée qui déclare l\'orientation 6');

	}

}
?>
