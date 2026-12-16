<?php
namespace proof;

/**
 * Planche 20, bout B : la carte et la vue « Immobilisations » lisent les justificatifs d'un bien par
 * les mêmes chemins que la recherche par nom de bien (`AssetLib::getPathModels()`), pour que l'écran
 * montre sous un bien ce que la recherche trouve par son nom.
 *
 * Chaque cas cherche un mot qu'aucune donnée de la dev ne porte, dans le nom des biens du décor : la
 * structure de test garde ses propres biens et justificatifs, que les comptes ne doivent pas voir.
 *
 * Lancement : dev/test package=proof file=ProofsByAsset
 */
class ProofsByAssetTest extends ProofFixtureTest {

	const WORD = 'Quenouillerie';

	/**
	 * Le décor de `SearchTest::testAnAssetNameFindsItsProofs()` : un justificatif par chemin, tous sur
	 * le même groupe d'écritures du bien, sauf le document, rattaché au bien lui-même.
	 */
	private function createPaths(\asset\Asset $eAsset): array {

		$eProofDocument = $this->depositOk(name: 'carte-grise.pdf');
		$this->attachAsset($eProofDocument, $eAsset);

		$hash = $this->createOperationGroup(12000.0, 'Achat véhicule');
		$eProofInvoice = $this->depositOk(name: 'facture-garage.pdf');
		$this->attachOperation($eProofInvoice, $hash)->validate();

		$cOperation = \journal\Operation::model()
			->select(['id'])
			->whereHash($hash)
			->getCollection();

		// Deux lignes du groupe sur le même bien : la paire ne doit sortir qu'une fois
		foreach($cOperation as $eOperation) {

			$eOperationAsset = new \journal\OperationAsset([
				'operation' => $eOperation,
				'asset' => $eAsset,
				'amount' => 6000.0,
				'mode' => \journal\OperationAsset::ADD,
			]);

			\journal\OperationAsset::model()->insert($eOperationAsset); // Sans OperationAssetLib : le lien augmente la valeur de la fiche, que ce cas n'éprouve pas ; seule compte l'écriture qu'il désigne.

		}

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -12000.0, 'Virement garage');
		$this->linkCashflow($eCashflow, $hash);
		$eProofTransfer = $this->depositOk(name: 'avis-virement.pdf');
		$this->attachCashflow($eProofTransfer, $eCashflow)->validate();

		$eCash = $this->createCashForProof($this->createRegisterOpen(1000.0), \cash\Cash::BUY_MANUAL, 12.0, 'Plaque garage');
		$this->linkCash($eCash, $hash);
		$eProofReceipt = $this->depositOk(name: 'ticket-plaque.pdf');
		$this->attachCash($eProofReceipt, $eCash)->validate();

		$eCashflowReconciled = $this->createBankCashflow(\bank\Cashflow::DEBIT, -12.0, 'Dépôt caisse garage');

		$eReconciliation = new \bank\Reconciliation([
			'cashflow' => $eCashflowReconciled,
			'source' => \bank\Reconciliation::CASH,
			'amount' => -12.0,
			'paidAt' => $eCashflowReconciled['date'],
			'accountingHash' => $hash,
		]);

		\bank\Reconciliation::model()->insert($eReconciliation); // Par le modèle : seul compte le lien du rapprochement vers le groupe, que pose le versement de la caisse en comptabilité, et non le parcours du rapprochement que build() contrôlerait.

		$eProofDeposit = $this->depositOk(name: 'bordereau-depot.pdf');
		$this->attachCashflow($eProofDeposit, $eCashflowReconciled)->validate();

		return [
			'document' => $eProofDocument,
			'operation' => $eProofInvoice,
			'cashflow' => $eProofTransfer,
			'cash' => $eProofReceipt,
			'reconciliation' => $eProofDeposit,
		];

	}

	public function testEachPathGivesAProofToItsAsset(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset('Clio '.self::WORD);
		$proofs = $this->createPaths($eAsset);

		$proofsByAsset = AssetLib::getProofsByAsset(ProofLib::getSearch(self::WORD));

		$this->assertEquals([$eAsset['id']], array_keys($proofsByAsset), 'seul le bien cherché a des justificatifs');

		foreach($proofs as $path => $eProof) {
			$this->assertTrue(isset($proofsByAsset[$eAsset['id']][$eProof['id']]), 'le chemin '.$path.' mène au bien');
		}

		$this->assertEquals(count($proofs), AssetLib::countLinks($proofsByAsset), 'une paire par justificatif, même quand deux lignes du groupe portent le bien');

	}

	/**
	 * Une seule définition : ce que la recherche trouve par le nom du bien est exactement ce que la vue
	 * montre sous lui.
	 */
	public function testTheSearchFindsWhatTheAssetShows(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset('Clio '.self::WORD);
		$this->createPaths($eAsset);

		$search = ProofLib::getSearch(self::WORD);

		$found = ProofLib::getByTab('attached', 0, $search)->getIds();
		sort($found);

		$shown = array_keys(AssetLib::getProofsByAsset($search)[$eAsset['id']]);
		sort($shown);

		$this->assertEquals($found, $shown, 'la recherche par nom et la vue du bien rendent les mêmes justificatifs');

	}

	public function testATrashedProofLeavesItsAsset(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eAsset = $this->createAsset('Clio '.self::WORD);
		$proofs = $this->createPaths($eAsset);

		ProofLib::delete($proofs['document']);

		$proofsByAsset = AssetLib::getProofsByAsset(ProofLib::getSearch(self::WORD));

		$this->assertFalse(isset($proofsByAsset[$eAsset['id']][$proofs['document']['id']]), 'un justificatif à la corbeille ne paraît plus sous son bien');
		$this->assertEquals(count($proofs) - 1, AssetLib::countProofs($proofsByAsset));

	}

	/**
	 * Un justificatif de deux biens paraît sous chacun, mais la carte ne le compte qu'une fois
	 * (décision du 2026-10-16).
	 */
	public function testAProofOfTwoAssetsCountsOnce(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eAssetCar = $this->createAsset('Clio '.self::WORD);
		$eAssetTrailer = $this->createAsset('Remorque '.self::WORD);

		$eProof = $this->depositOk(name: 'facture-attelage.pdf');
		$this->attachAsset($eProof, $eAssetCar);
		$this->attachAsset($eProof, $eAssetTrailer);

		$eProofTrailer = $this->depositOk(name: 'carte-grise-remorque.pdf');
		$this->attachAsset($eProofTrailer, $eAssetTrailer);

		$proofsByAsset = AssetLib::getProofsByAsset(ProofLib::getSearch(self::WORD));

		$this->assertEquals([$eAssetCar['id'], $eAssetTrailer['id']], array_keys($proofsByAsset), 'les biens dans l\'ordre de leur numéro');
		$this->assertEquals(3, AssetLib::countLinks($proofsByAsset), 'le justificatif commun paraît sous les deux biens');
		$this->assertEquals(2, AssetLib::countProofs($proofsByAsset), 'mais ne compte qu\'une fois');

		$cAsset = AssetLib::getByPage($proofsByAsset, 0, ProofLib::getSearch(self::WORD), FolderLib::getAll(), []);

		$this->assertEquals([$eAssetCar['id'], $eAssetTrailer['id']], $cAsset->getIds(), 'la vue groupe par bien');
		$this->assertEquals([$eProofTrailer['id'], $eProof['id']], $cAsset[$eAssetTrailer['id']]['cProof']->getIds(), 'sous un bien, du dernier déposé au premier');

		$cAsset = AssetLib::getPreview($proofsByAsset);

		$this->assertEquals(2, $cAsset[$eAssetTrailer['id']]['proofs'], 'la carte donne le nombre de justificatifs de chaque bien');

	}

	/**
	 * Une subvention n'est pas un bien : la carte et la vue l'ignorent, comme le nombre de biens, mais la
	 * recherche par son nom trouve toujours ses justificatifs (décision du 2026-10-16).
	 */
	public function testAGrantIsNotAnAsset(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eAssetGrant = $this->createAsset('Subvention '.self::WORD, isGrant: TRUE);

		$eProof = $this->depositOk(name: 'arrete-subvention.pdf');
		$this->attachAsset($eProof, $eAssetGrant);

		$search = ProofLib::getSearch(self::WORD);

		$this->assertEquals([], AssetLib::getProofsByAsset($search), 'la subvention ne paraît pas parmi les biens');
		$this->assertEquals([$eProof['id']], ProofLib::getByTab('attached', 0, $search)->getIds(), 'la recherche par son nom trouve son justificatif');

	}

	public function testAssetsIsAViewOfTheFolders(): void {

		$this->assertTrue(in_array('assets', ProofLib::VIEWS, TRUE), 'la vue a son adresse');
		$this->assertFalse(in_array('assets', ProofLib::TABS, TRUE), 'mais ne se compte pas en onglet');
		$this->assertEquals('folders', ProofLib::getTabShown('assets'), 'elle reste sous « Dossiers »');

	}

}
?>
