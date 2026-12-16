<?php
namespace proof;

/**
 * R-04d : un PDF déposé est compressé par Ghostscript quand il y gagne, et rendu tel quel sinon. Les
 * PDF du test portent une image lourde, sans réduction : le cas d'un scan.
 */
class CompressPdfTest extends ProofFixtureTest {

	public function testCompressed(): void {

		$this->assertTrue(shell_exec('command -v gs') !== NULL, 'Ghostscript est installé, sans lui aucun PDF n\'est compressé');

		$content = self::getScan(1200, 1700, 300);
		$compressed = FileLib::compressPdf($content);

		$this->assertTrue(strlen($compressed) < strlen($content), 'un scan à 300 dpi rétrécit : '.strlen($content).' → '.strlen($compressed).' octets');
		$this->assertTrue(str_starts_with($compressed, '%PDF-'), 'la sortie est un PDF, sans message de Ghostscript devant');
		$this->assertFalse(FileLib::isTruncated($compressed), 'la sortie est entière');

		$this->assertEquals($compressed, FileLib::compressPdf($content), 'le même fichier donne les mêmes octets, pour que le doublon se voie');
		$this->assertEquals($compressed, FileLib::compressPdf($compressed), 'un PDF déjà compressé ressort tel quel, pour qu\'un justificatif retéléchargé reste un doublon');

	}

	public function testKept(): void {

		$content = self::getScan(1200, 1700, 300);

		$cas = [
			[\invoicing\FacturxLib::embed($content, '<?xml version="1.0"?><rsm:CrossIndustryInvoice xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"/>', 'Facture', 'Test'), 'un Factur-X, dont le XML joint se perdrait'],
			[self::insert($content, '/ByteRange [0 0 0 0]'), 'un PDF signé, dont la signature ne tiendrait plus'],
			[self::insert($content, '/Encrypt'), 'un PDF chiffré, que `isLocked()` doit encore juger'],
			[substr($content, 0, (int)(strlen($content) / 2)), 'un PDF coupé, que Ghostscript réparerait'],
			[self::getPdf(), 'un PDF que Ghostscript ne sait pas lire, dont il tirerait un PDF vide'],
			['%PDF-1.4'."\n".str_repeat('x', 200000)."\n".'%%EOF', 'un PDF illisible plus gros que le PDF vide que Ghostscript en tirerait'],
		];

		foreach($cas as [$pdf, $what]) {
			$this->assertEquals($pdf, FileLib::compressPdf($pdf), $what.' ressort tel quel');
		}

		$this->assertTrue(str_contains($cas[0][0], '/EmbeddedFile'), 'le Factur-X porte son fichier joint en clair');

		$small = self::getScan(40, 40, 72);
		$this->assertEquals($small, FileLib::compressPdf($small), 'un PDF qui ne gagne rien ressort tel quel');

	}

	/** Le refus à 5 Mo porte sur le fichier compressé, et l'empreinte est celle du fichier stocké. */
	public function testDeposit(): void {

		$content = self::getScan(2200, 3100, 300);
		$this->assertTrue(strlen($content) > ProofSetting::MAX_SIZE and strlen($content) < ProofSetting::UPLOAD_SIZE, 'le scan du cas dépasse la borne avant compression, sous le plafond d\'envoi : '.strlen($content).' octets');

		$eProof = $this->depositOk($content, 'scan.pdf');
		$stored = $this->getContent($eProof);

		$this->assertTrue(strlen($stored) <= ProofSetting::MAX_SIZE, 'il est stocké compressé, sous la borne : '.strlen($stored).' octets');
		$this->assertEquals(strlen($stored), $eProof['size'], 'la taille est celle du fichier stocké');
		$this->assertEquals(hash('sha256', $stored), $this->getFile($eProof)['sha256'], 'l\'empreinte est celle du fichier stocké');

		[, $fw] = $this->deposit($content, 'scan bis.pdf');
		$this->assertTrue($fw->has('File::content.duplicate'), 'le même scan redéposé est vu en doublon : '.json_encode($fw->get()));

		[, $fw] = $this->deposit($stored, 'scan téléchargé.pdf');
		$this->assertTrue($fw->has('File::content.duplicate'), 'le fichier retéléchargé puis redéposé est vu en doublon : '.json_encode($fw->get()));

	}

	/**
	 * Un PDF qui reste au-delà de la borne une fois compressé est refusé, et le message dit que la taille
	 * donnée est celle du fichier compressé, la seule que la borne juge (R-04b, R-04d). Le bruit à 200 dpi n'est pas
	 * réduit, seulement réencodé.
	 */
	public function testTooBigAfterCompression(): void {

		$content = self::getScan(2800, 3900, 200);
		$compressed = FileLib::compressPdf($content);

		$this->assertTrue(strlen($content) < ProofSetting::UPLOAD_SIZE and strlen($compressed) < strlen($content) and strlen($compressed) > ProofSetting::MAX_SIZE, 'le cas passe l\'envoi, rétrécit et reste au-delà de la borne : '.strlen($content).' → '.strlen($compressed).' octets');

		[, $fw] = $this->deposit($content, 'scan.pdf');

		$failed = array_values(array_filter($fw->get(), fn($fail) => $fail[1] === 'File::content.compress'));

		$this->assertEquals(1, count($failed), 'il est refusé : '.json_encode($fw->get()));
		$this->assertFalse($fw->has('File::content.tooBig'), 'par son seul refus, sans celui d\'un fichier non compressé');

		$message = AlertUi::getError('File::content.compress')(...$failed[0][2]);

		$this->assertEquals('Ce PDF pèse encore '.ProofUi::getSize(strlen($compressed)).' une fois compressé, au-delà de '.ProofUi::getSize(ProofSetting::MAX_SIZE).'.', $message, 'le message dit que la taille est celle du fichier compressé');
		$this->assertTrue(ProofUi::getSize(strlen($content)) !== ProofUi::getSize(strlen($compressed)), 'les deux tailles se lisent différemment, sans quoi le cas ne prouverait rien : '.ProofUi::getSize(strlen($content)).' / '.ProofUi::getSize(strlen($compressed)));

		[, $fw] = $this->deposit('%PDF-1.4'."\n".str_repeat('x', ProofSetting::MAX_SIZE)."\n".'%%EOF', 'illisible.pdf');
		$this->assertTrue($fw->has('File::content.tooBig') and $fw->has('File::content.compress') === FALSE, 'un PDF que rien n\'a compressé garde le refus qui donne sa taille d\'origine : '.json_encode($fw->get()));

	}

	/** Un PDF déposé comme page photo n'est pas compressé : l'étape `page` le refuse de toute façon. */
	public function testPageNotCompressed(): void {

		$content = self::getScan(1200, 1700, 300);

		$fw = new \FailWatch();

		new File()->build(['content'], ['content' => $content], new \PropertyList('create', 'page'));

		$failed = array_values(array_filter($fw->get(), fn($fail) => $fail[1] === 'File::content.page'));

		$this->assertEquals(1, count($failed), 'le PDF déposé comme page est refusé : '.json_encode($fw->get()));
		$this->assertTrue($failed[0][2][1] === $content, 'le refus porte le PDF tel qu\'il a été reçu, que rien n\'a compressé');

	}

	/**
	 * Une page de bruit coloré en JPEG de qualité 95, posée dans une page A4 à la résolution demandée :
	 * ce que produit un scanner, et que la réduction à 200 dpi allège. Le PDF s'écrit à la main, la
	 * politique d'ImageMagick du conteneur refusant d'en écrire. Le bruit garde chaque fichier distinct
	 * d'un lancement à l'autre, et le JPEG lourd.
	 */
	private static function getScan(int $width, int $height, int $resolution): string {

		$image = new \Imagick();
		$image->newPseudoImage($width, $height, 'plasma:fractal');
		$image->addNoiseImage(\Imagick::NOISE_GAUSSIAN);
		$image->setImageFormat('jpeg');
		$image->setImageCompressionQuality(95);

		$jpeg = $image->getImageBlob();
		$image->clear();

		$pageWidth = round($width * 72 / $resolution, 2);
		$pageHeight = round($height * 72 / $resolution, 2);
		$draw = 'q '.$pageWidth.' 0 0 '.$pageHeight.' 0 0 cm /Im0 Do Q';

		$objects = [
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.$pageWidth.' '.$pageHeight.'] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>',
			'<< /Type /XObject /Subtype /Image /Width '.$width.' /Height '.$height.' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($jpeg).' >>'."\n".'stream'."\n".$jpeg."\n".'endstream',
			'<< /Length '.strlen($draw).' >>'."\n".'stream'."\n".$draw."\n".'endstream',
		];

		$pdf = '%PDF-1.4'."\n";
		$offsets = [];

		foreach($objects as $index => $object) {
			$offsets[] = strlen($pdf);
			$pdf .= ($index + 1).' 0 obj'."\n".$object."\n".'endobj'."\n";
		}

		$xref = strlen($pdf);
		$pdf .= 'xref'."\n".'0 '.(count($objects) + 1)."\n".'0000000000 65535 f '."\n";

		foreach($offsets as $offset) {
			$pdf .= sprintf('%010d 00000 n ', $offset)."\n";
		}

		$pdf .= 'trailer'."\n".'<< /Size '.(count($objects) + 1).' /Root 1 0 R >>'."\n".'startxref'."\n".$xref."\n".'%%EOF'."\n";

		return $pdf;

	}

	/** Un marqueur glissé en commentaire avant la fin du PDF, là où la garde le cherche. */
	private static function insert(string $pdf, string $marker): string {

		$position = strrpos($pdf, '%%EOF');

		return substr($pdf, 0, $position).'% '.$marker."\n".substr($pdf, $position);

	}

}
?>
