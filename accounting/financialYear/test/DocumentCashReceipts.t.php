<?php
namespace financialYear;

/**
 * Au livre des recettes, les états de la partie double (balance, grand livre, SIG, compte de résultat,
 * bilans d'ouverture et de clôture) ne se proposent pas : `DocumentLib::acceptType()` les refuse, et la
 * page de téléchargement, la route de l'API et la liste de ses adresses s'en tiennent toutes trois à
 * lui. `regenerateAll()` ne génère plus ce qui ne serait jamais servi. Les fiches d'immobilisation et
 * le document des tiers restent.
 *
 * Les exercices sont posés en 1902 et 1903, loin de ceux de la structure de référence, et la transaction
 * du harnais les annule.
 *
 * Lancement : dev/test package=financialYear file=DocumentCashReceipts
 */
class DocumentCashReceiptsTest extends \dev\ApiTest {

	const STRUCTURE = \structure\FixtureLib::F7;

	const DOUBLE_ENTRY_TYPES = [
		DocumentLib::BALANCE, DocumentLib::BALANCE_DETAILED, DocumentLib::BOOK,
		DocumentLib::SIG, DocumentLib::INCOME_STATEMENT, DocumentLib::INCOME_STATEMENT_DETAILED,
		DocumentLib::OPENING, DocumentLib::OPENING_DETAILED, DocumentLib::OPENING_PROVISIONAL,
		DocumentLib::CLOSING, DocumentLib::CLOSING_DETAILED, DocumentLib::CLOSING_PROVISIONAL,
	];

	const KEPT_TYPES = [
		DocumentLib::ASSET_AMORTIZATION, DocumentLib::ASSET_ACQUISITION, DocumentLib::THIRD_PARTY,
	];

	protected function getTransactionModel(): \ModuleModel {
		return new FinancialYearModel();
	}

	/** Les fichiers déposés sur le disque échappent à la transaction que le cas annule. */
	private array $hashesStored = [];

	public function tearDown(): void {

		foreach($this->hashesStored as $hash) {
			\media\MediaSetting::$mediaDriver->delete(new \media\FinancialYearPdfUi()->getBasenameByHash($hash));
		}

		$this->hashesStored = [];

		parent::tearDown();

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Sans build() : le cas veut un exercice déjà clos, dont build() ne construit pas le statut, et la
	 * structure de référence n'en tient aucun au livre des recettes.
	 */
	private function createFinancialYear(string $year, string $accountingMode, string $status): FinancialYear {

		$eFinancialYear = new FinancialYear([
			'startDate' => $year.'-01-01',
			'endDate' => $year.'-12-31',
			'taxSystem' => $accountingMode === FinancialYear::CASH_RECEIPTS ? FinancialYear::MICRO_BA : FinancialYear::BA_REEL_SIMPLIFIE,
			'accountingMode' => $accountingMode,
			'accountingType' => FinancialYear::CASH,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'status' => $status,
			'closeDate' => $status === FinancialYear::CLOSE ? \Clock::date() : NULL,
		]);

		FinancialYear::model()->insert($eFinancialYear);

		return FinancialYearLib::getById($eFinancialYear['id']);

	}

	/** Sans build() : ni PdfContentLib ni DocumentLib ne déclarent de propriétés de création. */
	private function createGenerated(FinancialYear $eFinancialYear, string $type): void {

		// La vingtième lettre dit l'extension du fichier (MediaSetting::IMAGES_EXTENSIONS), 'f' pour un PDF.
		$ePdfContent = new PdfContent(['hash' => \media\UtilLib::generateHash().'f']);
		PdfContentLib::create($ePdfContent);

		DocumentLib::create(new Document([
			'financialYear' => $eFinancialYear,
			'type' => $type,
			'generation' => Document::SUCCESS,
			'generationAt' => \Clock::datetime(),
			'content' => $ePdfContent,
		]));

		\media\MediaSetting::$mediaDriver->sendBinary('%PDF-1.4', new \media\FinancialYearPdfUi()->getBasenameByHash($ePdfContent['hash']));
		$this->hashesStored[] = $ePdfContent['hash'];

	}

	public function testAcceptType(): void {

		$eFinancialYearBook = $this->createFinancialYear('1902', FinancialYear::CASH_RECEIPTS, FinancialYear::OPEN);
		$eFinancialYearDouble = $this->createFinancialYear('1903', FinancialYear::ACCOUNTING, FinancialYear::OPEN);

		foreach(self::DOUBLE_ENTRY_TYPES as $type) {
			$this->assertFalse(DocumentLib::acceptType($eFinancialYearBook, $type), 'au livre, '.$type.' ne se propose pas');
			$this->assertTrue(DocumentLib::acceptType($eFinancialYearDouble, $type), 'en comptabilité, '.$type.' se propose');
		}

		foreach(self::KEPT_TYPES as $type) {
			$this->assertTrue(DocumentLib::acceptType($eFinancialYearBook, $type), 'au livre, '.$type.' reste');
		}

	}

	public function testApiListsAndServesOnlyKeptTypes(): void {

		$eFinancialYear = $this->createFinancialYear('1902', FinancialYear::CASH_RECEIPTS, FinancialYear::CLOSE);

		$this->createGenerated($eFinancialYear, DocumentLib::BALANCE);
		$this->createGenerated($eFinancialYear, DocumentLib::ASSET_ACQUISITION);

		$response = $this->callApi('GET', 'financialYear/{id}', get: ['id' => $eFinancialYear['id']]);

		$this->assertEquals(200, $response['status']);
		$this->assertEquals([DocumentLib::ASSET_ACQUISITION], array_keys($response['body']['documents']), 'la liste garde la fiche d\'immobilisation et écarte la balance déjà générée');

		$download = $this->callApi('GET', 'financialYear/{id}/document', get: ['id' => $eFinancialYear['id'], 'type' => DocumentLib::BALANCE]);

		$this->assertEquals(412, $download['status'], 'la balance déjà générée d\'une année au livre ne se télécharge pas');
		$this->assertEquals('no_document', $download['body'][0]['code'] ?? NULL);

	}

	/**
	 * Les types demandés sont tous refusés au livre : rien n'est mis à générer, donc rien n'est poussé
	 * dans la file, qui vit hors de la transaction.
	 */
	public function testRegenerateAllSkipsRefusedTypes(): void {

		$eFinancialYear = $this->createFinancialYear('1902', FinancialYear::CASH_RECEIPTS, FinancialYear::CLOSE);

		DocumentLib::regenerateAll($this->eStructure, $eFinancialYear, self::DOUBLE_ENTRY_TYPES);

		$this->assertEquals(0, Document::model()->whereFinancialYear($eFinancialYear)->count(), 'aucun état de la partie double n\'est mis à générer');

	}

}
?>
