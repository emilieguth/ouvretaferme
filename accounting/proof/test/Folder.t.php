<?php
namespace proof;

/**
 * Les dossiers libres (lot « Dossiers libres », planche validée le 2026-10-22) : un nom qui ne
 * revient pas (DL-1), un seul dossier par justificatif (DL-2), un dépôt lu (DL-3), un classement qui ne
 * change ni l'état de traitement (DL-4) ni l'effacement (DL-5), une suppression qui ne perd aucun
 * justificatif (DL-6) et un répertoire à son nom dans l'archive (DL-7).
 *
 * Lancement : dev/test package=proof file=Folder
 */
class FolderTest extends ProofFixtureTest {

	/** Un nom qu'aucun dossier de la dev ne porte, pour que le décor ne rencontre que lui-même. */
	const NAME = 'Vétérinaire Quenouillerie';

	public function testANameIsTakenOnce(): void {

		$eFolder = $this->createFolder(self::NAME);

		$this->assertTrue($this->buildName(new Folder(), self::NAME)->has('Folder::name.duplicate'), 'le même nom est refusé');
		$this->assertTrue($this->buildName(new Folder(), 'veterinaire quenouillerie')->has('Folder::name.duplicate'), 'sans tenir compte de la casse ni des accents');
		$this->assertTrue($this->buildName(new Folder(), ProofUi::getFolderNames()[Proof::INSURANCE])->has('Folder::name.duplicate'), 'le nom d\'un dossier fixe est refusé');
		$this->assertTrue($this->buildName(new Folder(), mb_strtoupper(ProofUi::getFolderNames()['assets']))->has('Folder::name.duplicate'), 'celui de la vue « Immobilisations » aussi, en capitales');

		$this->assertFalse($this->buildName(FolderLib::getById($eFolder['id']), self::NAME)->ko(), 'un dossier renommé sous son propre nom n\'entre pas en conflit avec lui-même');
		$this->assertFalse($this->buildName(new Folder(), self::NAME.' 2')->ko(), 'contrôle du contrôle : un autre nom passe');

	}

	public function testAProofIsInOneFolderOnly(): void {

		$eFolder = $this->createFolder(self::NAME);
		$eProof = $this->depositOk(name: 'dossier-libre.pdf');

		$this->assertFalse($this->file($eProof, $eFolder['id'])->ko(), 'l\'id d\'un dossier libre range le justificatif');
		$eProof = $this->reload($eProof);
		$this->assertEquals([NULL, $eFolder['id']], [$eProof['folder'], $eProof['customFolder']['id']], 'dans le dossier libre seul');

		$this->assertFalse($this->file($eProof, Proof::INSURANCE)->ko(), 'un dossier fixe le range ensuite');
		$eProof = $this->reload($eProof);
		$this->assertEquals([Proof::INSURANCE, TRUE], [$eProof['folder'], $eProof['customFolder']->empty()], 'et le sort du dossier libre (DL-2)');

		$this->assertFalse($this->file($eProof, $eFolder['id'])->ko(), 'puis l\'inverse');
		$eProof = $this->reload($eProof);
		$this->assertEquals([NULL, $eFolder['id']], [$eProof['folder'], $eProof['customFolder']['id']], 'le dossier libre le sort du dossier fixe');

		$this->assertFalse($this->file($eProof, NULL)->ko(), '« Aucun » le sort de tout dossier');
		$eProof = $this->reload($eProof);
		$this->assertEquals([NULL, TRUE], [$eProof['folder'], $eProof['customFolder']->empty()], 'hors de tout dossier');

		$this->assertTrue($this->file($eProof, '999999999')->has('Proof::folder.customFolderUnknown'), 'un id qu\'aucun dossier de la structure ne porte est refusé');

	}

	public function testADepositToACustomFolderIsRead(): void {

		$eFolder = $this->createFolder(self::NAME);

		$this->assertFalse($this->isRead($this->depositTo('dossier-fixe.pdf', Proof::INSURANCE)), 'contrôle du décor : déposé dans un dossier fixe, il n\'est pas lu (DO-5)');
		$this->assertTrue($this->isRead($this->depositTo('dossier-libre.pdf', (string)$eFolder['id'])), 'déposé dans un dossier libre, il est lu (DL-3)');

	}

	public function testACustomFolderKeepsTheTreatmentState(): void {

		$eFolder = $this->createFolder(self::NAME);
		$eProof = $this->depositOk(name: 'dossier-libre.pdf');

		$incomplete = \financialYear\ClosingAccrualLib::countProofsIncomplete($this->getFinancialYear());

		$this->file($eProof, $eFolder['id']);

		$this->assertTrue($this->isInTab($eProof, 'todo'), 'rangé dans un dossier libre, il reste dans « Nouveaux » (DL-4)');
		$this->assertTrue($this->isInTab($eProof, 'customFolder', $eFolder), 'et se lit dans son dossier');
		$this->assertEquals($incomplete, \financialYear\ClosingAccrualLib::countProofsIncomplete($this->getFinancialYear()), 'il compte encore au point de clôture');

		$this->file($eProof, Proof::INSURANCE);

		$this->assertFalse($this->isInTab($eProof, 'todo'), 'contrôle du contrôle : un dossier fixe le sort de « Nouveaux » (DO-3)');
		$this->assertEquals($incomplete - 1, \financialYear\ClosingAccrualLib::countProofsIncomplete($this->getFinancialYear()), 'et du point de clôture');

	}

	public function testACustomFolderDoesNotKeepTheFile(): void {

		$eFolder = $this->createFolder(self::NAME);

		$eProof = $this->depositOk(name: 'dossier-libre.pdf');
		$this->file($eProof, $eFolder['id']);

		$this->setClockAfterExpiry($eProof);

		$this->assertTrue(ProofLib::applyStored(new ProofModel()->whereId($eProof))->exists(), 'rangé dans un dossier libre, il suit la règle d\'effacement de tous (DL-5)');

		$this->file($eProof, Proof::INSURANCE);

		$this->assertFalse(ProofLib::applyStored(new ProofModel()->whereId($eProof))->exists(), 'contrôle du contrôle : un dossier fixe le garde (DO-8)');

	}

	public function testADeletedFolderLeavesItsProofs(): void {

		$eFolder = $this->createFolder(self::NAME);

		$eProofActive = $this->depositOk(name: 'dossier-libre.pdf');
		$this->file($eProofActive, $eFolder['id']);

		$eProofDeleted = $this->depositOk(name: 'dossier-libre-corbeille.pdf');
		$this->file($eProofDeleted, $eFolder['id']);
		$eProofDeleted['status'] = Proof::DELETED;
		ProofLib::update($eProofDeleted, ['status']); // Sans build() : la mise à la corbeille, dont ce cas n'éprouve que l'état.

		$this->assertEquals([$eFolder['id'] => 1], ProofLib::countByFolder(new \Collection([$eFolder['id'] => $eFolder]), ProofLib::getSearch('')), 'contrôle du décor : le dossier compte son justificatif actif, pas celui de la corbeille');

		FolderLib::delete($eFolder);

		$this->assertTrue(FolderLib::getById($eFolder['id'])->empty(), 'le dossier est supprimé');

		foreach([$eProofActive, $eProofDeleted] as $eProof) {

			$eProof = $this->reload($eProof);

			$this->assertTrue($eProof->notEmpty(), 'aucun justificatif n\'est supprimé (DL-6)');
			$this->assertTrue($eProof['customFolder']->empty(), 'ils reviennent hors de tout dossier, corbeille comprise');

		}

	}

	public function testTheFolderTabCountsTheCustomFolders(): void {

		$counts = ['todo' => 1, 'attached' => 0, Proof::INSURANCE => 2, Proof::PAYROLL => 0, Proof::LOAN => 0, Proof::LEASE => 0, 'trash' => 0];

		$this->assertEquals(['todo' => 1, 'folders' => 5], ProofLib::getTabsShown($counts, customFolders: 3), 'l\'onglet « Dossiers » compte les dossiers fixes et les libres, pour le renvoi d\'une recherche');
		$this->assertEquals('folders', ProofLib::getTabShown('customFolder'), 'un dossier libre ouvert reste sous « Dossiers »');

		$eFolder = $this->createFolder(self::NAME);
		$eFolderEmpty = $this->createFolder(self::NAME.' vide');

		$this->file($this->depositOk(name: 'dossier-libre.pdf'), $eFolder['id']);

		$cFolder = new \Collection([$eFolder['id'] => $eFolder, $eFolderEmpty['id'] => $eFolderEmpty]);

		$this->assertEquals([$eFolder['id'] => 1, $eFolderEmpty['id'] => 0], ProofLib::countByFolder($cFolder, ProofLib::getSearch('')), 'chaque dossier a son compte, vide compris');
		$this->assertEquals([], ProofLib::countByFolder(new \Collection(), ProofLib::getSearch('')), 'sans dossier libre, rien à compter');

	}

	public function testTheExportFilesACustomFolder(): void {

		$eFolder = $this->createFolder('Achats / divers');

		$eProof = $this->depositOk(name: 'dossier-libre.pdf');
		$this->file($eProof, $eFolder['id']);

		$cProof = ExportLib::getByFinancialYear($this->getFinancialYear(), ProofUi::p('folder')->values);

		$this->assertTrue($cProof->offsetExists($eProof['id']), 'un justificatif d\'un dossier libre part avec l\'exercice de sa date');
		$this->assertEquals('Achats - divers/'.\Clock::date().' dossier-libre.pdf', $cProof[$eProof['id']]['exportPath'], 'dans le répertoire au nom de son dossier, nettoyé comme un nom de fichier (DL-7)');

		$eFolderParent = $this->createFolder('..');

		$eProofParent = $this->depositOk(name: 'dossier-parent.pdf');
		$this->file($eProofParent, $eFolderParent['id']);

		$cProof = ExportLib::getByFinancialYear($this->getFinancialYear(), ProofUi::p('folder')->values);

		$this->assertEquals('-/'.\Clock::date().' dossier-parent.pdf', $cProof[$eProofParent['id']]['exportPath'], 'un dossier nommé « .. » ne fait pas sortir ses fichiers de l\'archive');

	}

	private function createFolder(string $name): Folder {

		$eFolder = new Folder();

		$fw = $this->buildName($eFolder, $name);
		$this->assertFalse($fw->ko(), 'contrôle du décor : le dossier '.$name.' se crée');

		FolderLib::create($eFolder);

		return $eFolder;

	}

	private function buildName(Folder $eFolder, string $name): \FailWatch {

		$fw = new \FailWatch();

		$eFolder->build(['name'], ['name' => $name]);

		return $fw;

	}

	/** Le rangement de la roue, par `build()` comme le callback `quick` de la page. */
	private function file(Proof $eProof, int|string|null $folder): \FailWatch {

		$fw = new \FailWatch();

		$eProof->build(['folder'], ['folder' => $folder]);

		if($fw->ok()) {
			ProofLib::update($eProof, ['folder', 'customFolder']);
		}

		return $fw;

	}

	private function depositTo(string $name, string $folder): Proof {

		$eFile = new File();
		$eFile->build(['content'], ['content' => self::getPdf()]);

		$eProof = new Proof();
		$eProof->build(['fileName', 'folder'], ['fileName' => $name, 'folder' => $folder]);

		ProofLib::create($eProof, $eFile);

		return $eProof;

	}

	private function isRead(Proof $eProof): bool {
		return \queue\Task::model()->whereReference($this->eStructure['id'])->whereAction('proof.read')->whereElement($eProof['id'])->exists();
	}

	private function isInTab(Proof $eProof, string $tab, Folder $eFolder = new Folder()): bool {
		return ProofLib::applyTab(new ProofModel()->whereId($eProof), $tab, $eFolder)->exists();
	}

}
?>
