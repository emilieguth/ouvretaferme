<?php
namespace invoicing;

/**
 * Lecture du XML attaché à un Factur-X (FacturxLib::read()).
 *
 * L'envoi à la plateforme agréée relit le CII du Factur-X émis, et l'UBL qui part à sa place en reprend
 * les textes tels qu'ils sont écrits (selling\InvoicingLib::getIssued()). Une lecture qui perdrait un
 * blanc ou un caractère accentué ferait partir un nom ou une adresse que la facture émise ne porte pas,
 * sans rien signaler : c'est ce que le premier cas protège.
 *
 * Le PDF de départ est écrit à la main, sans base ni Chrome : les deux scripts node ne demandent
 * qu'un PDF que pdf-lib sait ouvrir.
 *
 * Lancement : dev/test package=invoicing file=FacturxRead
 */
class FacturxReadTest extends \Test {

	private const XML = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<rsm:CrossIndustryInvoice>\n\t<ram:Name>Épicerie   de l'Allier</ram:Name>  \n</rsm:CrossIndustryInvoice>\n";

	// Publique : InvoiceSend y embarque le CII d'une facture, sans Chrome
	public static function getPdf(): string {

		$objects = [
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>',
		];

		$pdf = "%PDF-1.7\n";
		$offsets = [];

		foreach($objects as $index => $object) {
			$offsets[] = strlen($pdf);
			$pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
		}

		$xref = strlen($pdf);

		$pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

		foreach($offsets as $offset) {
			$pdf .= sprintf('%010d', $offset)." 00000 n \n";
		}

		$pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";

		return $pdf;

	}

	public function testTheAttachedXmlIsReadBackUnchanged(): void {

		$facturx = FacturxLib::embed(self::getPdf(), self::XML, 'FA1', 'Structure de test');

		$this->assertEquals(self::XML, FacturxLib::read($facturx), 'le XML relu est celui qui a été attaché, blancs et accents compris');

	}

	// Les métadonnées XMP portent le nom du vendeur : écrites hors UTF-8, un accent rendait le Factur-X
	// illisible à la plateforme agréée (selling\Invoice #39318, le 30/10/2026)
	public function testTheMetadataIsWrittenInUtf8(): void {

		$facturx = FacturxLib::embed(self::getPdf(), self::XML, 'FA1', 'Épicerie de Noël');

		preg_match('/<\?xpacket begin=.*?<\?xpacket end="w"\?>/s', $facturx, $matches);

		$this->assertTrue(mb_check_encoding($matches[0], 'UTF-8'), 'le XMP est en UTF-8');
		$this->assertTrue(str_contains($matches[0], 'Épicerie de Noël'), 'le nom du vendeur garde ses accents');

	}

	public function testAPlainPdfHasNoXml(): void {

		$this->assertEquals(NULL, FacturxLib::read(self::getPdf()), 'un PDF simple ne porte pas de factur-x.xml');

	}

	public function testAnUnreadableFileRaisesAnError(): void {

		try {
			FacturxLib::read('pas un PDF');
			$this->assertTrue(FALSE, 'un fichier illisible doit lever une exception, pas passer pour un PDF simple');
		} catch(\Exception $e) {
			$this->assertTrue(str_contains($e->getMessage(), 'Factur-X not read'), 'le message nomme la lecture du Factur-X');
		}

	}

	/**
	 * Un plafond de mémoire que node ne tient pas rend l'exception d'un PDF illisible, sur un Factur-X que le plafond
	 * ordinaire laisse lire : un plafond absent de la commande laisserait passer la lecture.
	 */
	public function testAMemoryBoundTooLowFailsLikeAnUnreadableFile(): void {

		$facturx = FacturxLib::embed(self::getPdf(), self::XML, 'FA1', 'Structure de test');

		$this->assertEquals(self::XML, FacturxLib::read($facturx), 'précondition : le Factur-X se lit sous le plafond ordinaire');

		try {
			FacturxLib::read($facturx, memory: 1024);
			$this->assertTrue(FALSE, 'une lecture sous 1 Mio d\'adressage doit échouer, le plafond n\'est pas posé sur node');
		} catch(\Exception $e) {
			$this->assertTrue(str_contains($e->getMessage(), 'Factur-X not read'), 'l\'échec est celui d\'un PDF illisible');
		}

	}

	/**
	 * Le plafond laisse le double de ce qu'il faut pour lire le cas le plus lourd : un Factur-X de la taille d'un
	 * dépôt, dont le XML de 20 Mo, attaché en FlateDecode, se décode en mémoire, environ 840 Mo, se lit encore
	 * sous la moitié de `FacturxLib::MEMORY`. Le cas d'un vrai formulaire est dans FacturxCerfa.
	 */
	public function testMemoryLeavesMargin(): void {

		// Des octets aléatoires, que la compression ne réduit pas : le PDF garde la taille d'un dépôt
		$xml = base64_encode(random_bytes(15 * 1024 * 1024));
		$facturx = FacturxLib::embed(self::getPdf(), $xml, 'FA1', 'Structure de test');

		$this->assertTrue(FacturxLib::read($facturx, memory: intdiv(FacturxLib::MEMORY, 2)) === $xml, 'le Factur-X au XML de 20 Mo se lit sous la moitié du plafond');

	}

}
?>
