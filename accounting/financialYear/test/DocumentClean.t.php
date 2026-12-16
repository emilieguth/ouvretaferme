<?php
namespace financialYear;

/**
 * Un rendu qui échoue ne laisse pas de contenu PDF sans fichier, et `DocumentLib::clean()` sait en supprimer un.
 *
 * `overview\PdfLib::generate()` créait le contenu avant le rendu : un rendu qui levait le laissait en base sans
 * hash, et le cron `financialYear/cron/pdf:clean` levait dessus à `getBasenameByHash(NULL)`, ce qui arrêtait le
 * nettoyage de toutes les structures suivantes (contenu 5 d'une structure, le 2026-10-27 en dev, relevé en production
 * le 2026-10-28).
 *
 * Lancement : dev/test package=financialYear file=DocumentClean
 */
class DocumentCleanTest extends \preaccounting\FecFixtureTest {

	/**
	 * L'attestation de FEC a un nom de PDF mais aucun rendu dans `generateDocument()`, qui lève sur elle : c'est
	 * l'échec d'un rendu, sans lancer Chromium.
	 */
	public function testFailedRenderingLeavesNoContent(): void {

		$eFinancialYear = $this->getFinancialYear();
		$nPdfContent = PdfContent::model()->count();

		try {
			\overview\PdfLib::generate($this->eStructure, $eFinancialYear, 'fec-attestation');
			$this->assertFail('le rendu d\'un type sans page a rendu un document au lieu de lever');
		} catch(\Exception $e) {
			$this->assertEquals('Unknown document type', $e->getMessage(), 'le rendu lève');
		}

		$this->assertEquals($nPdfContent, PdfContent::model()->count(), 'aucun contenu ne reste après un rendu qui lève');

	}

	public function testCleanDeletesContentWithoutFile(): void {

		// Sans build() : PdfContentLib ne déclare aucune propriété de création, et le décor reproduit l'état qu'un envoi interrompu laisse
		$ePdfContent = new PdfContent();
		PdfContentLib::create($ePdfContent);

		DocumentLib::clean([$ePdfContent['id']]);

		$this->assertEquals(0, PdfContent::model()->whereId($ePdfContent['id'])->count(), 'le contenu sans fichier est supprimé');

	}

}
?>
