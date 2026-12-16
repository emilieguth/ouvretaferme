<?php
namespace financialYear;

/**
 * `DocumentLib::deleteByType()` supprime le document enregistré d'un type : sa ligne `Pdf`, sa ligne `Document`,
 * leur contenu commun, la ligne média et le fichier. Les documents des autres types restent entiers.
 *
 * Lancement : dev/test package=financialYear file=DocumentDeleteByType
 */
class DocumentDeleteByTypeTest extends \preaccounting\FecFixtureTest {

	/** Les fichiers déposés sur le disque échappent à la transaction que le cas annule. */
	private array $hashesStored = [];

	public function tearDown(): void {

		foreach($this->hashesStored as $hash) {
			\media\MediaSetting::$mediaDriver->delete($this->getPath($hash));
		}

		$this->hashesStored = [];

		parent::tearDown();

	}

	public function testDeletesTheTypeOnly(): void {

		$eFinancialYear = $this->getFinancialYear();

		$ePdfContentSig = $this->createStored($eFinancialYear, DocumentLib::SIG, withMedia: TRUE);
		$ePdfContentBalance = $this->createStored($eFinancialYear, DocumentLib::BALANCE, withMedia: TRUE);

		DocumentLib::deleteByType($eFinancialYear, DocumentLib::SIG);

		// La transaction du test garde deleteFiles() en attente : ce que le COMMIT déclencherait se joue ici
		\media\MediaLib::deleteFilesPending();

		$this->assertEquals(0, Pdf::model()->whereFinancialYear($eFinancialYear)->whereType(DocumentLib::SIG)->count(), 'la ligne Pdf des SIG est supprimée');
		$this->assertEquals(0, Document::model()->whereFinancialYear($eFinancialYear)->whereType(DocumentLib::SIG)->count(), 'la ligne Document des SIG est supprimée');
		$this->assertEquals(0, PdfContent::model()->whereId($ePdfContentSig['id'])->count(), 'le contenu des SIG est supprimé');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($ePdfContentSig['hash']), 'la ligne média des SIG passe en DELETED');
		$this->assertFalse(is_file(\storage\DriverLib::getFileName($this->getPath($ePdfContentSig['hash']))), 'le fichier des SIG quitte le disque');

		$this->assertEquals(1, Pdf::model()->whereFinancialYear($eFinancialYear)->whereType(DocumentLib::BALANCE)->count(), 'la ligne Pdf de la balance reste');
		$this->assertEquals(1, Document::model()->whereFinancialYear($eFinancialYear)->whereType(DocumentLib::BALANCE)->count(), 'la ligne Document de la balance reste');
		$this->assertEquals(1, PdfContent::model()->whereId($ePdfContentBalance['id'])->count(), 'le contenu de la balance reste');
		$this->assertEquals(\media\Media::ACTIVE, $this->getMediaStatus($ePdfContentBalance['hash']), 'la ligne média de la balance reste ACTIVE');
		$this->assertTrue(is_file(\storage\DriverLib::getFileName($this->getPath($ePdfContentBalance['hash']))), 'le fichier de la balance reste');

	}

	/**
	 * Un contenu enregistré avant que son type de média existe n'a pas de ligne média : son fichier part quand même.
	 */
	public function testDeletesTheFileWithoutMedia(): void {

		$eFinancialYear = $this->getFinancialYear();

		$ePdfContent = $this->createStored($eFinancialYear, DocumentLib::SIG, withMedia: FALSE);

		$this->assertTrue(is_file(\storage\DriverLib::getFileName($this->getPath($ePdfContent['hash']))), 'le décor pose le fichier');

		DocumentLib::deleteByType($eFinancialYear, DocumentLib::SIG);

		$this->assertEquals(0, PdfContent::model()->whereId($ePdfContent['id'])->count(), 'le contenu est supprimé');
		$this->assertFalse(is_file(\storage\DriverLib::getFileName($this->getPath($ePdfContent['hash']))), 'le fichier quitte le disque');

	}

	/**
	 * Un Pdf et un Document qui désignent le même contenu, comme `PdfLib::generate()` puis `updateDocument()`
	 * les laissent. Sans `build()` : ni `PdfLib` ni `DocumentLib` ne déclarent de propriétés de création, et le
	 * décor veut un document déjà généré.
	 */
	private function createStored(FinancialYear $eFinancialYear, string $type, bool $withMedia): PdfContent {

		$ePdfContent = new PdfContent();
		PdfContent::model()->insert($ePdfContent);

		if($withMedia) {
			$hash = NULL;
			new \media\FinancialYearPdfLib()->send($ePdfContent, $hash, '%PDF-1.4', 'pdf');
		} else {
			// La vingtième lettre dit l'extension du fichier (MediaSetting::IMAGES_EXTENSIONS), 'f' pour un PDF
			$ePdfContent['hash'] = \media\UtilLib::generateHash().'f';
			PdfContent::model()->update($ePdfContent, $ePdfContent->extracts(['hash']));
			\media\MediaSetting::$mediaDriver->sendBinary('%PDF-1.4', $this->getPath($ePdfContent['hash']));
		}

		$this->hashesStored[] = $ePdfContent['hash'];

		$ePdf = new Pdf([
			'name' => $type,
			'type' => $type,
			'financialYear' => $eFinancialYear,
			'content' => $ePdfContent,
		]);

		Pdf::model()->insert($ePdf);

		$eDocument = new Document([
			'financialYear' => $eFinancialYear,
			'type' => $type,
			'generation' => Document::SUCCESS,
			'generationAt' => \Clock::datetime(),
			'content' => $ePdfContent,
		]);

		Document::model()->insert($eDocument);

		return $ePdfContent;

	}

	private function getPath(string $hash): string {

		return new \media\FinancialYearPdfUi()->getBasenameByHash($hash);

	}

	private function getMediaStatus(string $hash): string {

		return \media\Media::model()
			->select('status')
			->whereHash($hash)
			->whereType('financial-year-pdf')
			->get()['status'];

	}

}
?>
