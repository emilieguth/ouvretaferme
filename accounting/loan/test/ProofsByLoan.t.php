<?php
namespace loan;

/**
 * Le document de la banque passé aux justificatifs (`ReadingLib::storeProof()`) : rattaché à l'emprunt ou au
 * recalage, il devient un justificatif du dossier « Emprunts », que rien ne lit, et quitte le stockage des
 * médias. Une lecture qu'aucun emprunt ne garde n'y passe jamais, et sans comptabilité rien ne s'y écrit.
 */
class ProofsByLoanTest extends ReadingFixtureTest {

	public function testTheLoanFilesItsDocument(): void {

		$proofs = $this->countProofs();

		$eReading = $this->read($this->getValues());

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id']])), 'l\'emprunt se crée depuis la lecture');

		$eReadingStored = ReadingLib::getById($eReading['id']);

		$this->assertEquals($proofs + 1, $this->countProofs(), 'un justificatif est créé');
		$this->assertTrue($eReadingStored['proof']->notEmpty(), 'la lecture le désigne');
		$this->assertEquals(NULL, $eReadingStored['hash'], 'et ne garde plus de fichier à elle');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($eReading['hash']), 'qui quitte le stockage des médias');

		$eProof = $this->getProof($eReadingStored);

		$this->assertEquals(\proof\Proof::LOAN, $eProof['folder'], 'le justificatif est rangé dans le dossier des emprunts');
		$this->assertTrue($eProof['customFolder']->empty(), 'et dans aucun dossier libre');
		$this->assertEquals(NULL, $eProof['reading'], 'un contrat ne se lit pas');
		$this->assertEquals('tableau.pdf', $eProof['fileName'], 'il garde le nom du fichier déposé');
		$this->assertEquals(\proof\Proof::ACTIVE, $eProof['status'], 'actif');
		$this->assertTrue($this->hasFile($eProof), 'avec son fichier');

	}

	public function testTheRealignmentFilesItsDocument(): void {

		$eLoan = $this->createLoan(['accountLabel' => '']);

		$proofs = $this->countProofs();

		$eReading = $this->read($this->getRealignValues(), Reading::REALIGN);

		$eRealignment = $this->realignFromReading($eLoan, $eReading);

		$eReadingStored = ReadingLib::getById($eReading['id']);

		$this->assertEquals($eReading['id'], $eRealignment['reading']['id'], 'le recalage garde sa lecture');
		$this->assertEquals($proofs + 1, $this->countProofs(), 'un justificatif est créé');
		$this->assertTrue($eReadingStored['proof']->notEmpty(), 'que la lecture désigne');
		$this->assertEquals(NULL, $eReadingStored['hash'], 'sans fichier à elle');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($eReading['hash']), 'le document quitte le stockage des médias');
		$this->assertEquals(\proof\Proof::LOAN, $this->getProof($eReadingStored)['folder'], 'pour le dossier des emprunts');

	}

	public function testAReadingKeptByNoLoanFilesNothing(): void {

		$proofs = $this->countProofs();

		$eReadingCancelled = $this->read($this->getValues());
		ReadingLib::cancel($eReadingCancelled);

		$eReadingReplaced = $this->read(NULL);
		$this->setFile($this->getPdfOnce());
		$this->depositFile($eReadingReplaced);

		$eReadingAbandoned = $this->read($this->getValues());

		// Le dépôt d'après passe le délai au-delà duquel une lecture qu'aucun emprunt ne garde part
		$this->setClock('2026-10-24 12:00:00');
		$this->deposit();

		$this->assertTrue(ReadingLib::getById($eReadingCancelled['id'])->empty(), 'la lecture annulée est partie');
		$this->assertTrue(ReadingLib::getById($eReadingReplaced['id'])->empty(), 'la remplacée aussi');
		$this->assertTrue(ReadingLib::getById($eReadingAbandoned['id'])->empty(), 'et l\'abandonnée');
		$this->assertEquals($proofs, $this->countProofs(), 'aucune n\'a laissé de justificatif');

		$this->createLoan();

		$this->assertEquals($proofs, $this->countProofs(), 'ni un emprunt saisi à la main');

	}

	public function testAnExistingProofIsNotDuplicated(): void {

		$eProofExisting = $this->createProof('contrat.pdf');

		$proofs = $this->countProofs();

		$eReading = $this->read($this->getValues());

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id']])), 'l\'emprunt se crée depuis la lecture');

		$eReadingStored = ReadingLib::getById($eReading['id']);

		$this->assertEquals($proofs, $this->countProofs(), 'le même document déjà parmi les justificatifs n\'est pas créé une seconde fois');
		$this->assertEquals($eProofExisting['id'], $eReadingStored['proof']['id'], 'la lecture désigne le justificatif déjà là');
		$this->assertEquals(NULL, $this->getProof($eReadingStored)['folder'], 'qui reste hors dossier');
		$this->assertEquals('contrat.pdf', $this->getProof($eReadingStored)['fileName'], 'sous son nom');
		$this->assertEquals('contrat.pdf', \loan\ReadingUi::getDocumentName($this->getFicheReading($eReadingStored)), 'que la fiche cite à la place de celui du document déposé');
		$this->assertEquals(\media\Media::DELETED, $this->getMediaStatus($eReading['hash']), 'et le document quitte le stockage des médias');

	}

	public function testAnExistingProofKeepsItsFreeFolder(): void {

		$eFolder = new \proof\Folder();

		$fw = new \FailWatch();

		$eFolder->build(\proof\FolderLib::getPropertiesCreate(), ['name' => 'Banque']);

		$fw->validate();

		\proof\FolderLib::create($eFolder);

		$eProofExisting = $this->createProof('contrat.pdf', (string)$eFolder['id']);

		$eLoan = $this->createLoan(['accountLabel' => '']);

		$eReading = $this->read($this->getRealignValues(), Reading::REALIGN);

		$this->realignFromReading($eLoan, $eReading);

		$eProof = $this->getProof(ReadingLib::getById($eReading['id']));

		$this->assertEquals($eProofExisting['id'], $eProof['id'], 'le recalage désigne le justificatif déjà là');
		$this->assertEquals($eFolder['id'], $eProof['customFolder']['id'], 'qui reste dans son dossier libre');
		$this->assertEquals(NULL, $eProof['folder'], 'sans passer dans celui des emprunts');

	}

	public function testAnErasedProofIsGivenBack(): void {

		$eProofExisting = $this->createProof('contrat.pdf');

		\proof\ProofLib::erase($eProofExisting);

		$this->assertFalse($this->hasFile($this->getProofById($eProofExisting['id'])), 'le fichier du justificatif est effacé');

		$proofs = $this->countProofs();

		$eReading = $this->read($this->getValues());

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id']])), 'l\'emprunt se crée depuis la lecture');

		$eReadingStored = ReadingLib::getById($eReading['id']);
		$eProof = $this->getProof($eReadingStored);

		$this->assertEquals($proofs, $this->countProofs(), 'aucun justificatif n\'est créé');
		$this->assertEquals($eProofExisting['id'], $eProof['id'], 'la lecture désigne le justificatif effacé');
		$this->assertEquals(NULL, $eProof['erasedAt'], 'qui retrouve son fichier');
		$this->assertTrue($this->hasFile($eProof), 'sur le disque');

	}

	public function testDeletingKeepsTheProof(): void {

		$eReading = $this->read($this->getValues());

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id'], 'accountLabel' => ''])), 'l\'emprunt se crée depuis la lecture');

		$eReading = ReadingLib::getById($eReading['id']);
		$eLoan = LoanLib::getById($eReading['loan']['id']);

		// Un autre fichier que le contrat, sinon le recalage désignerait le même justificatif
		$this->setFile(self::getPdf(3), 'nouveau-tableau.pdf');
		$eReadingRealign = $this->depositFile(purpose: Reading::REALIGN);
		$this->treat($eReadingRealign, fn() => $this->getRealignValues());

		$eRealignment = $this->realignFromReading($eLoan, ReadingLib::getById($eReadingRealign['id']));
		$eReadingRealign = ReadingLib::getById($eReadingRealign['id']);

		$this->assertTrue($eReadingRealign['proof']->notEmpty(), 'le recalage a son justificatif');
		$this->assertTrue($eReadingRealign['proof']->is($eReading['proof']) === FALSE, 'distinct de celui du contrat');

		$eRealignment = RealignmentLib::getById($eRealignment['id']);
		$eRealignment['loan'] = $eLoan;

		RealignmentLib::delete($eRealignment);

		$this->assertTrue(ReadingLib::getById($eReadingRealign['id'])->empty(), 'le recalage supprimé emporte sa lecture');
		$this->assertEquals(\proof\Proof::ACTIVE, $this->getProof($eReadingRealign)['status'], 'mais pas son justificatif');
		$this->assertTrue($this->hasFile($this->getProof($eReadingRealign)), 'ni le fichier de celui-ci');

		LoanLib::delete(LoanLib::getById($eLoan['id']));

		$this->assertTrue(ReadingLib::getById($eReading['id'])->empty(), 'l\'emprunt supprimé emporte sa lecture');
		$this->assertEquals(\proof\Proof::ACTIVE, $this->getProof($eReading)['status'], 'mais pas son justificatif');
		$this->assertTrue($this->hasFile($this->getProof($eReading)), 'ni le fichier de celui-ci');

	}

	public function testWithoutAccountingNothingIsFiled(): void {

		$proofs = $this->countProofs();

		$this->withoutAccounting(function() {

			$eReading = $this->read($this->getValues());

			$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id'], 'accountLabel' => ''])), 'l\'emprunt se crée depuis la lecture');

			$eReadingStored = ReadingLib::getById($eReading['id']);

			$this->assertTrue($eReadingStored['proof']->empty(), 'la lecture ne désigne aucun justificatif');
			$this->assertEquals($eReading['hash'], $eReadingStored['hash'], 'elle garde son fichier');
			$this->assertEquals(\media\Media::ACTIVE, $this->getMediaStatus($eReading['hash']), 'dans le stockage des médias');

		});

		$this->assertEquals($proofs, $this->countProofs(), 'rien ne s\'écrit dans les justificatifs');

	}

	public function testTheFicheHidesAProofThatIsGone(): void {

		$eReading = $this->read($this->getValues());

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id'], 'accountLabel' => ''])), 'l\'emprunt se crée depuis la lecture');

		$eReading = ReadingLib::getById($eReading['id']);

		$this->assertEquals($eReading['id'], $this->getFicheReading($eReading)['id'], 'la fiche propose le justificatif');

		$eProof = $this->getProof($eReading);

		$fw = new \FailWatch();

		\proof\ProofLib::delete($eProof);

		$fw->validate();

		$this->assertEquals(\proof\Proof::DELETED, $this->getProof($eReading)['status'], 'le justificatif passe à la corbeille');
		$this->assertTrue($this->getFicheReading($eReading)->empty(), 'et la fiche ne le propose plus');

		\proof\ProofLib::restore($this->getProof($eReading));

		$this->assertEquals($eReading['id'], $this->getFicheReading($eReading)['id'], 'sorti de la corbeille, la fiche le propose de nouveau');

		\proof\ProofLib::erase($eProof);

		$this->assertTrue($this->getFicheReading($eReading)->empty(), 'effacé, plus du tout');

	}

	public function testAFullAccountantFilesTheDocument(): void {

		$eReading = $this->read($this->getValues());

		$this->connectAs(\structure\Role::FULL);

		$this->assertEquals(\RedirectAction::class, $this->executePage('POST', 'loan/index:doCreate', $this->input(['reading' => $eReading['id']])), 'un comptable crée l\'emprunt depuis la lecture');

		$eReadingStored = ReadingLib::getById($eReading['id']);

		$this->assertTrue($eReadingStored['loan']->notEmpty(), 'la lecture est rattachée');
		$this->assertTrue($eReadingStored['proof']->notEmpty(), 'et passe aux justificatifs');

	}

	private function countProofs(): int {
		return \proof\Proof::model()->count();
	}

	private function getProof(Reading $eReading): \proof\Proof {
		return $this->getProofById($eReading['proof']['id']);
	}

	private function getProofById(int $id): \proof\Proof {
		return \proof\ProofLib::getById($id, ['id', 'fileName', 'folder', 'customFolder', 'reading', 'status', 'erasedAt']);
	}

	private function hasFile(\proof\Proof $eProof): bool {

		$cFile = \proof\FileLib::getByProof($eProof);

		return (
			$cFile->notEmpty() and
			$cFile->find(fn(\proof\File $eFile) => $eFile['hash'] === NULL)->empty()
		);

	}

	/** Le document que la fiche de l'emprunt propose, contrat de la lecture `$eReading`. */
	private function getFicheReading(Reading $eReading): Reading {

		$eLoan = LoanLib::getById($eReading['loan']['id']);

		LoanLib::prepareRead($eLoan, LoanLib::getFinancialYear(\structure\Structure::getConnected()));

		return $eLoan['eReading'];

	}

}
?>
