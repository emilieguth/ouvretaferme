<?php
namespace proof;

/**
 * La vente que la lecture reconnaît sur un justificatif, à créer dans l'import de ventes depuis ses fichiers
 * (`Proof::acceptCreateSale()`, `ProofLib::fillSales()`), et la ligne « Vente créée » de son historique
 * (`HistoryLib::getByProof()`). Décidé le 2026-12-04 : l'alerte de la fiche part dès qu'un document de l'import
 * nomme le justificatif, et revient quand ce document est abandonné.
 *
 * Le décor vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=SaleFromProof
 */
class SaleFromProofTest extends ProofFixtureTest {

	public function testAReadSaleIsProposed(): void {

		$this->connectAuthor();

		$eProof = $this->reload($this->depositSale());

		$this->assertTrue($eProof->acceptCreateSale(), 'une facture vendue, en PDF, lue');

		$cases = [
			'un achat' => ['direction' => Proof::IN],
			'un avis de versement' => ['nature' => Proof::PAYMENT_NOTICE],
			'un avoir' => ['nature' => Proof::CREDIT_NOTE],
			'une facture en photos, que l\'import refuse' => ['type' => Proof::JPEG],
			'un justificatif en lecture' => ['reading' => Proof::READING],
			'un justificatif sans lecture' => ['reading' => NULL],
			'un fichier effacé' => ['erasedAt' => '2026-01-01 00:00:00'],
			'un justificatif à la corbeille' => ['status' => Proof::DELETED],
			'plus de fichiers que l\'import n\'en prend' => ['nature' => Proof::RECEIPT, 'type' => Proof::JPEG, 'files' => \external\ExternalSetting::FILES_MAX + 1],
		];

		foreach($cases as $case => $values) {

			$eProofCase = clone $eProof;

			foreach($values as $property => $value) {
				$eProofCase[$property] = $value;
			}

			$this->assertFalse($eProofCase->acceptCreateSale(), $case);

		}

		$eProofReceipt = clone $eProof;
		$eProofReceipt['nature'] = Proof::RECEIPT;
		$eProofReceipt['type'] = Proof::JPEG;
		$eProofReceipt['files'] = \external\ExternalSetting::FILES_MAX;

		$this->assertTrue($eProofReceipt->acceptCreateSale(), 'un ticket en autant de photos que l\'import en prend');

		$eProofOther = clone $eProof;
		$eProofOther['nature'] = Proof::OTHER;

		$this->assertTrue($eProofOther->acceptCreateSale(), 'un autre document');

	}

	public function testTheDocumentClosesTheProposal(): void {

		$this->connectAuthor();

		$eProof = $this->depositSale();

		$eProofFilled = $this->fill($eProof);

		if($this->assertDecorPresent($eProofFilled['saleCreate'], 'l\'auteur du décor importe ses ventes, dans une offre qui ouvre l\'import') === FALSE) {
			return;
		}

		$this->assertTrue($eProofFilled['eSaleDocument']->empty(), 'aucun document avant la création');

		$eDocument = $this->createDocument($eProof);

		$eProofFilled = $this->fill($eProof);

		$this->assertFalse($eProofFilled['saleCreate'], 'la vente créée ne se propose plus');
		$this->assertTrue($eProofFilled['eSaleDocument']->is($eDocument), 'la fiche nomme le document de l\'import');

		// Sans `DocumentLib::abandon()`, qui retire aussi les lignes lues : seul le statut compte ici
		\external\Document::model()->update($eDocument, ['status' => \external\Document::ABANDONED]);

		$eProofFilled = $this->fill($eProof);

		$this->assertTrue($eProofFilled['eSaleDocument']->empty(), 'un document abandonné ne compte pas');
		$this->assertTrue($eProofFilled['saleCreate'], 'et la vente se propose de nouveau');

	}

	public function testAMemberWhoDoesNotSellSeesNoSale(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->depositSale();
		$this->createDocument($eProof);

		$eProofFilled = $this->fill($eProof);

		// Le rôle ne lit pas les ventes (`canSelling()`) : ni le document de l'import, ni le geste
		$this->assertTrue($eProofFilled['eSaleDocument']->empty(), 'le document de l\'import reste caché à un membre qui ne lit pas les ventes');
		$this->assertFalse($eProofFilled['saleCreate'], 'pas de vente à créer pour un membre qui ne lit pas les ventes');

	}

	public function testTheHistorySaysTheSale(): void {

		$this->connectAuthor();

		$eProof = $this->depositSale();
		$this->createDocument($eProof);

		$eProofFilled = $this->fill($eProof);

		if($this->assertDecorPresent($eProofFilled['eSaleDocument']->notEmpty(), 'l\'auteur du décor lit les ventes') === FALSE) {
			return;
		}

		ProofLib::fillOperationGroups($eProofFilled);

		$rows = array_values(array_filter(HistoryLib::getByProof($eProofFilled, TRUE), fn(array $row) => $row['type'] === 'sale'));

		$this->assertEquals(1, count($rows), 'une ligne « Vente créée »');
		$this->assertTrue($rows[0]['user']->notEmpty(), 'avec son auteur, pour qui gère la comptabilité');

		$rows = array_values(array_filter(HistoryLib::getByProof($eProofFilled, FALSE), fn(array $row) => $row['type'] === 'sale'));

		$this->assertTrue($rows[0]['user']->empty(), 'sans auteur pour un accès restreint');

	}

	/** Un justificatif déposé, puis lu comme une facture que la structure a émise. */
	private function depositSale(): Proof {

		$eProof = $this->depositOk();

		// Sans `build()` : la lecture pose ces valeurs elle-même, sans formulaire, et le test ne lance pas de lecture
		Proof::model()->update($eProof, [
			'reading' => Proof::READ,
			'readAt' => \Clock::datetime(),
			'direction' => Proof::OUT,
			'nature' => Proof::INVOICE,
		]);

		return $eProof;

	}

	private function fill(Proof $eProof): Proof {

		// La page connecte la structure entière (`StructureLib::load()`), dont `Sale::acceptCreate()` lit le statut
		// légal ; `AccountingTest` la connecte sans lui
		\structure\Structure::getConnected()['isLegal'] = $this->getStructureFull()['isLegal'];

		$eProof = $this->reload($eProof);
		ProofLib::fillSales(new \Collection([$eProof]));

		return $eProof;

	}

	/**
	 * Le document que crée « Créer la vente », sans ses fichiers ni sa lecture, que ce test ne lit pas. Sans
	 * `build()` : la colonne `proof` est posée par la route, jamais par un formulaire.
	 */
	private function createDocument(Proof $eProof): \external\Document {

		$eDocument = new \external\Document([
			'type' => \external\Document::INVOICE,
			'status' => \external\Document::READING,
			'proof' => $eProof,
			'createdBy' => \user\ConnectionLib::getOnline(),
		]);

		\external\Document::model()->insert($eDocument);

		return $eDocument;

	}

}
?>
