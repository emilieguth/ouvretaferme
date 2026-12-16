<?php
namespace proof;

/**
 * E-3 : une photo reçue par e-mail est réduite sur le serveur comme le navigateur la réduit au dépôt
 * (`MainDrop.reduce()`, R-04b), et une photo qui n'a rien à gagner ressort octet pour octet.
 *
 * Les images sont tirées par Imagick dans le test : aucune base n'est lue.
 *
 * Lancement : dev/test package=proof file=ReducePhoto
 */
class ReducePhotoTest extends \Test {

	public function testALargePhotoIsReducedInItsType(): void {

		$jpeg = self::getImage(3000, 2000, 'jpeg');
		$reduced = FileLib::reducePhoto($jpeg);

		$this->assertEquals(Proof::JPEG, FileLib::detectType($reduced), 'un JPEG reste un JPEG');
		$this->assertEquals([ProofSetting::PHOTO_SIZE, 1667], self::getSize($reduced), 'le grand côté passe à la taille de lecture, les proportions gardées');
		$this->assertEquals($reduced, FileLib::reducePhoto($reduced), 'une photo déjà réduite ressort telle quelle, pour qu\'un doublon reste un doublon');

		$png = self::getImage(2000, 3000, 'png');
		$reduced = FileLib::reducePhoto($png);

		$this->assertEquals(Proof::PNG, FileLib::detectType($reduced), 'un PNG léger reste un PNG');
		$this->assertEquals([1667, ProofSetting::PHOTO_SIZE], self::getSize($reduced), 'le grand côté d\'un PNG en hauteur passe à la taille de lecture');

	}

	public function testASmallPhotoIsKept(): void {

		foreach(['jpeg', 'png'] as $format) {
			$content = self::getImage(1200, 800, $format);
			$this->assertEquals($content, FileLib::reducePhoto($content), 'un '.$format.' sous la taille de lecture ressort octet pour octet');
		}

		$content = self::getImage(ProofSetting::PHOTO_SIZE, 1000, 'jpeg');
		$this->assertEquals($content, FileLib::reducePhoto($content), 'un grand côté égal à la taille de lecture n\'est pas réduit');

	}

	public function testAHeavyPngBecomesAJpegOnWhite(): void {

		$png = self::getNoise(1800, 1200);
		$this->assertTrue(strlen($png) > ProofSetting::MAX_SIZE, 'le PNG du cas dépasse la borne : '.strlen($png).' octets');

		$reduced = FileLib::reducePhoto($png);

		$this->assertEquals(Proof::JPEG, FileLib::detectType($reduced), 'un PNG plus lourd que la borne passe en JPEG');
		$this->assertTrue(strlen($reduced) <= ProofSetting::MAX_SIZE, 'et tient sous la borne : '.strlen($reduced).' octets');
		$this->assertEquals([1800, 1200], self::getSize($reduced), 'sans être réduit, ses dimensions étant déjà sous la taille de lecture');

		$image = new \Imagick();
		$image->readImageBlob($reduced);
		$pixel = $image->getImagePixelColor(0, 0)->getColor();

		$this->assertTrue(min($pixel['r'], $pixel['g'], $pixel['b']) > 240, 'la transparence passe en blanc, pas en noir : '.json_encode($pixel));

	}

	public function testTheOrientationIsAppliedToThePixels(): void {

		// Imagick n'écrit pas l'orientation d'une image sans profil EXIF : le segment est posé à la main,
		// tel qu'un téléphone l'écrit, avec la seule balise Orientation à 6 (tourné d'un quart à droite)
		$exif = "Exif\0\0"."MM\0*\0\0\0\x08"."\0\x01"."\x01\x12\0\x03\0\0\0\x01\0\x06\0\0"."\0\0\0\0";

		$jpeg = self::getImage(3000, 2000, 'jpeg');
		$jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

		$reduced = FileLib::reducePhoto($jpeg);

		$this->assertEquals([1667, ProofSetting::PHOTO_SIZE], self::getSize($reduced), 'une photo prise téléphone tourné se lit droite, comme le navigateur la dessine');

	}

	public function testOtherFilesAreKept(): void {

		$png = self::getImage(3000, 2000, 'png');

		$cas = [
			[substr($png, 0, (int)(strlen($png) / 2)), 'un PNG coupé, qu\'Imagick réécrirait entier'],
			['%PDF-1.4'."\n".'%%EOF', 'un PDF'],
			["\xFF\xD8\xFF".str_repeat('x', 100), 'un JPEG illisible'],
			['texte', 'un fichier d\'un autre type'],
		];

		foreach($cas as [$content, $what]) {
			$this->assertEquals($content, FileLib::reducePhoto($content), $what.' ressort tel quel');
		}

	}

	private static function getImage(int $width, int $height, string $format): string {

		$image = new \Imagick();
		$image->newPseudoImage($width, $height, 'gradient:white-navy');
		$image->setImageFormat($format);

		return $image->getImageBlob();

	}

	/** Un bruit ne se compresse pas : le PNG pèse ses pixels. Sa marge, en haut et à gauche, est transparente. */
	private static function getNoise(int $width, int $height): string {

		$noise = new \Imagick();
		$noise->newImage($width - 100, $height - 100, 'rgb(120, 60, 200)');
		$noise->addNoiseImage(\Imagick::NOISE_RANDOM);

		$image = new \Imagick();
		$image->newImage($width, $height, 'transparent');
		$image->compositeImage($noise, \Imagick::COMPOSITE_OVER, 100, 100);
		$image->setImageFormat('png');

		return $image->getImageBlob();

	}

	private static function getSize(string $content): array {

		$image = new \Imagick();
		$image->readImageBlob($content);

		return [$image->getImageWidth(), $image->getImageHeight()];

	}

}
?>
