<?php
namespace proof;

/**
 * « Mes justificatifs » (DM-1 à DM-10, DR-1 à DR-4) : un membre de l'équipe dépose si son rôle le
 * permet, jamais le rôle fantôme, ne lit que ses propres dépôts, et retire ou complète un dépôt tant que
 * la comptabilité ne l'a ni rapproché ni rangé.
 *
 * Lancement : dev/test package=proof file=DepositMine
 */
class DepositMineTest extends ProofFixtureTest {

	public function testDeniedDepositsAndReadsHisOwn(): void {

		$this->connectAs(\structure\Role::DENIED);

		$this->assertTrue(\structure\Structure::getConnected()->canDepositProof(), 'un membre sans accès à la comptabilité dépose');
		$this->assertFalse(\structure\Structure::getConnected()->canProof(), 'contrôle du décor : il ne voit pas la comptabilité');

		$eProof = $this->depositOk();

		$cProof = DepositLib::getByDepositor(\user\ConnectionLib::getOnline());

		$this->assertTrue($cProof->offsetExists($eProof['id']), 'son dépôt est dans sa liste');

		$eProofMine = $cProof[$eProof['id']];

		$this->assertTrue($eProofMine->canReadDeposit(), 'il lit son dépôt');
		$this->assertFalse($eProofMine->canRead(), 'par « Mes justificatifs » seulement, pas par la page de la comptabilité');
		$this->assertTrue($eProofMine->assertDeleteDeposit(), 'il retire un dépôt dont la comptabilité n\'a rien fait');

		$this->assertEquals(1, DepositLib::countByDepositor(\user\ConnectionLib::getOnline(), $eProofMine->getDepositMonth()), 'son mois compte son dépôt');
		$this->assertEquals(0, DepositLib::countByDepositor(\user\ConnectionLib::getOnline(), '2000-01'), 'un autre mois n\'en compte aucun');

	}

	public function testPilotageEntryWithoutConnectedStructure(): void {

		$this->connectAs(\structure\Role::DENIED);

		$eStructure = \structure\Structure::getConnected();

		// L'accueil de la structure (/ferme/<id>/accueil) monte le menu du pilotage sans connecter la structure
		\structure\Structure::resetConnected();

		$entry = ProofUi::getPilotageEntry($eStructure, NULL);

		\structure\Structure::setConnected($eStructure);

		$this->assertTrue(str_contains($entry, 'href="/'.$eStructure['id'].'/mes-justificatifs"'), 'l\'entrée « Mes justificatifs » mène à la structure du menu');

	}

	/** Qui voit la comptabilité dépose depuis la page des justificatifs : Bureau ne lui propose pas « Mes justificatifs ». */
	public function testPilotageEntryLeftToWhoSeesTheAccounting(): void {

		$this->connectAs(\structure\Role::FULL);

		$eStructure = \structure\Structure::getConnected();

		$this->assertTrue($eStructure->canProof(), 'contrôle du décor : il voit la comptabilité');
		$this->assertTrue($eStructure->canDepositProof(), 'contrôle du décor : il dépose');
		$this->assertEquals('', ProofUi::getPilotageEntry($eStructure, NULL), 'pas d\'entrée « Mes justificatifs » sous Bureau');

	}

	public function testDepositorAsksForTheReading(): void {

		$this->connectAs(\structure\Role::DENIED);

		$eProof = $this->depositOk();

		// Le justificatif tel que la route `doRead` de « Mes justificatifs » le charge.
		$eProof = ProofLib::getById($eProof['id'], Proof::getDepositSelection());

		$this->assertTrue($eProof->acceptReading(), 'contrôle du décor : son dépôt se fait lire');

		ReadLib::request($eProof);

		$this->assertEquals(Proof::READING, ProofLib::getById($eProof['id'], ['reading'])['reading'], 'sa demande met le dépôt en lecture');

	}

	public function testOtherDepositStaysOutOfReach(): void {

		$this->connectAs(\structure\Role::DENIED);

		$eProofMine = $this->depositOk();
		$eProofOther = $this->depositOk();

		// Sans build() : l'auteur d'un dépôt n'est pas une saisie, le cadriciel le pose à la création.
		Proof::model()->update($eProofOther, ['createdBy' => new \user\User(['id' => self::USER + 1])]);

		$eUser = \user\ConnectionLib::getOnline();

		$this->assertFalse(DepositLib::getByDepositor($eUser)->offsetExists($eProofOther['id']), 'le dépôt d\'un autre n\'est pas dans sa liste');
		$this->assertEquals([$eProofMine['id']], DepositLib::getByDepositor($eUser, ids: [$eProofMine['id'], $eProofOther['id']])->getIds(), 'ni dans la relecture des lectures en cours, dont il choisit les identifiants');

		$eProofOther = ProofLib::getById($eProofOther['id'], Proof::getDepositSelection());

		$this->assertFalse($eProofOther->canReadDeposit(), 'il ne le lit pas');
		$this->assertFalse($eProofOther->canDelete(), 'il ne le retire pas');

		// Qui voit la comptabilité ajoute une page depuis la page des justificatifs, jamais par celle-ci.
		$this->connectAs(\structure\Role::LIMITED);

		$eFileOther = new File(['proof' => $eProofOther]);

		$this->assertTrue($eFileOther->canCreate(), 'contrôle du décor : la comptabilité ajoute une page');
		$this->assertFalse($eFileOther->canReadDeposit(), 'ni le membre qui la voit ni un autre n\'ajoutent ou ne retirent une page du dépôt d\'un autre par « Mes justificatifs »');
		$this->assertFalse($eProofOther->assertDeleteDeposit(), 'ni n\'y retirent le dépôt');

	}

	public function testErasedCopyIsNotGivenBackToTheDepositor(): void {

		$content = self::getPdf();

		$eProof = $this->depositOk($content);

		// Sans build() ni eraseExpired() : seul compte ici un fichier dont la copie est effacée, ce que
		// dit un `hash` vide, sans la clôture d'exercice et l'expiration qui y mènent.
		File::model()->whereProof($eProof)->update(['hash' => NULL]);

		$this->connectAs(\structure\Role::DENIED);

		$fw = new \FailWatch();

		try {
			ProofLib::createDeposit(new Proof(['eStructure' => $this->eStructure]), $content, ['fileName' => 'scan.pdf'], origin: 'deposit');
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('File::content.duplicate'), 'le fichier effacé n\'est pas rendu au déposant, qui le verrait avec sa ligne');

	}

	/**
	 * Un rôle qui perd le dépôt (DR-4) garde la page et ce qu'il a déposé, mais n'y dépose plus, ne
	 * complète plus un dépôt et n'en relance plus la lecture : les routes `create`, `doCreate`,
	 * `doCreateFile`, `doDeleteFile` et `doRead` de `mine.p.php` se gardent par ces droits. Retirer ce que
	 * la comptabilité n'a pas traité reste ouvert (DM-4).
	 */
	public function testUncheckedRoleKeepsItsDepositsButNoLongerWrites(): void {

		$this->connectAs(\structure\Role::DENIED);

		$eProof = $this->depositOk(self::getImage('jpeg'), 'ticket.jpg');

		$this->connectAs(\structure\Role::DENIED, accountingProof: FALSE);

		$eStructure = \structure\Structure::getConnected();

		$this->assertFalse($eStructure->canDepositProof(), 'case décochée, il ne dépose plus');
		$this->assertTrue($eStructure->canReadDepositProof(), 'mais garde la page « Mes justificatifs »');
		$this->assertFalse(new Proof(['eStructure' => $this->eStructure])->canCreate(), 'le dépôt est refusé (create, doCreate)');

		$eProofMine = DepositLib::getByDepositor(\user\ConnectionLib::getOnline())[$eProof['id']];

		$this->assertTrue($eProofMine->canReadDeposit(), 'il lit son dépôt passé, dans sa liste comme sur sa fiche');
		$this->assertFalse($eProofMine->canWriteDeposit(), 'il n\'en relance plus la lecture (doRead)');
		$this->assertTrue($eProofMine->assertDeleteDeposit(), 'il retire encore un dépôt que la comptabilité n\'a pas traité (doDelete)');
		$this->assertTrue($eProofMine->canDelete(), 'et la suppression le laisse faire');

		$eFile = $this->getPage($eProof);

		$this->assertTrue($eFile->acceptDeposit(), 'contrôle du décor : le dépôt prend encore une page');
		$this->assertFalse($eFile->canWriteDeposit(), 'il n\'ajoute ni ne retire de page (doCreateFile, doDeleteFile)');

		$this->connectAs(\structure\Role::DENIED);

		$this->assertTrue($this->getPage($eProof)->canWriteDeposit(), 'contrôle du contrôle : case cochée, il ajoute une page');

	}

	/** La case ne retire rien à qui voit la comptabilité : il dépose quelle qu'elle soit (DR-2). */
	public function testUncheckedRoleThatSeesAccountingStillDeposits(): void {

		foreach([\structure\Role::LIMITED, \structure\Role::FULL] as $accounting) {

			$this->connectAs($accounting, accountingProof: FALSE);

			$this->assertTrue(\structure\Structure::getConnected()->canDepositProof(), 'accès '.$accounting.', case décochée, il dépose');

		}

	}

	public function testGhostDoesNotDeposit(): void {

		$this->connectAs(\structure\Role::DENIED, 'ghost');

		$this->assertFalse(\structure\Structure::getConnected()->canDepositProof(), 'le rôle fantôme n\'est pas une personne de l\'équipe');
		$this->assertFalse(\structure\Structure::getConnected()->canReadDepositProof(), 'il n\'ouvre pas « Mes justificatifs »');
		$this->assertFalse(new Proof(['eStructure' => $this->eStructure])->canCreate(), 'il ne dépose pas');

	}

	public function testFiledDepositIsNotDeleted(): void {

		$this->connectAs(\structure\Role::DENIED);

		$eProof = $this->depositOk();

		// Sans build() : ranger est un geste de la comptabilité, que le déposant n'a pas.
		Proof::model()->update($eProof, ['folder' => Proof::INSURANCE]);

		$eProof = DepositLib::getByDepositor(\user\ConnectionLib::getOnline())[$eProof['id']];

		$this->assertFalse($eProof->assertDeleteDeposit(), 'un dépôt rangé ne se retire plus');
		$this->assertFalse($eProof->acceptDeposit(), 'ni ne se renvoie à la lecture');

		$fw = new \FailWatch();

		ProofLib::delete($eProof, deposit: TRUE);

		$this->assertTrue($fw->has('Proof::delete.folder'), 'la suppression le refuse aussi, relu sous verrou');
		$this->assertEquals(Proof::ACTIVE, ProofLib::getById($eProof['id'], ['status'])['status'], 'et le dépôt reste en place');

	}

	public function testFiledDepositTakesNoPage(): void {

		$this->connectAs(\structure\Role::DENIED);

		$eProof = $this->depositOk();

		$eFile = new File(['proof' => ProofLib::getById($eProof['id'], ['status', 'folder', 'customFolder', 'isAttached' => ProofLib::getAttachedOrAssetSql()])]);

		$this->assertTrue($eFile->acceptDeposit(), 'contrôle du décor : un dépôt libre prend une page');

		// Sans build() : ranger est un geste de la comptabilité, que le déposant n'a pas.
		Proof::model()->update($eProof, ['folder' => Proof::INSURANCE]);

		$eFile = new File(['proof' => ProofLib::getById($eProof['id'], ['status', 'folder', 'customFolder', 'isAttached' => ProofLib::getAttachedOrAssetSql()])]);

		$this->assertFalse($eFile->acceptDeposit(), 'un dépôt rangé n\'en prend plus');

	}

	public function testPageAddedToAFiledDepositIsRefusedUnderLock(): void {

		$this->connectAs(\structure\Role::DENIED);

		$eProof = $this->depositOk(self::getImage('jpeg'), 'ticket.jpg');

		// Lue avant le rangement, comme la route la lit avant la transaction.
		$eFile = $this->getPage($eProof);

		$this->assertTrue($eFile->acceptDeposit(), 'contrôle du décor : lu avant le rangement, l\'ajout passe la route');

		// Sans build() : ranger est un geste de la comptabilité, que le déposant n'a pas.
		Proof::model()->update($eProof, ['folder' => Proof::INSURANCE]);

		$this->buildPage($eFile);

		$this->assertRefusedUnderLock(fn() => FileLib::create($eFile, deposit: TRUE), 'l\'ajout d\'une page est refusé, relu sous verrou');

	}

	public function testPageRemovedFromADepositJoinedToAnAssetIsRefusedUnderLock(): void {

		$this->connectAs(\structure\Role::DENIED);

		$eProof = $this->depositOk(self::getImage('jpeg'), 'ticket.jpg');

		$eFile = $this->getPage($eProof);
		$this->buildPage($eFile);
		FileLib::create($eFile, deposit: TRUE);

		// Relue avant que l'immobilisation la joigne, comme la route la lit avant la transaction.
		$eFile = $this->getPage($eProof, $eFile);

		$this->assertEquals(2, $eFile['position'], 'contrôle du décor : la page retirée n\'est pas la dernière du dépôt');
		$this->assertTrue($eFile->acceptDeposit(), 'contrôle du décor : lu avant l\'immobilisation, le retrait passe la route');

		$this->attachAsset($eProof, $this->createAsset());

		$this->assertRefusedUnderLock(fn() => FileLib::delete($eFile, cancel: TRUE, deposit: TRUE), 'le retrait d\'une page est refusé, relu sous verrou');

	}

	public function testRemovedFirstPageKeepsTheDepositName(): void {

		$this->connectAs(\structure\Role::DENIED);

		$eProof = $this->depositOk(self::getImage('jpeg'), 'ticket.jpg');

		$eFile = $this->getPage($eProof);
		$this->buildPage($eFile);
		FileLib::create($eFile, deposit: TRUE);

		$eFileFirst = $this->getPage($eProof, FileLib::getByProof($eProof)->first());

		$this->assertEquals(1, $eFileFirst['position'], 'contrôle du décor : la page retirée est la page 1');

		// Un nom posé sur l'élément, comme un fileName posté qu'un build() aurait repris.
		$eFileFirst['proof']['fileName'] = 'autre nom.png';

		FileLib::delete($eFileFirst, cancel: TRUE, deposit: TRUE);

		$this->assertEquals('ticket.png', ProofLib::getById($eProof['id'], ['fileName'])['fileName'], 'le nom reste, seule l\'extension suit la nouvelle page 1');

	}

	public function testDepositJoinedToAnAssetIsFrozen(): void {

		$this->connectAs(\structure\Role::DENIED);

		$eProof = $this->depositOk();

		$this->attachAsset($eProof, $this->createAsset());

		$eProof = DepositLib::getByDepositor(\user\ConnectionLib::getOnline())[$eProof['id']];

		$this->assertTrue($eProof['isAttached'], 'contrôle du décor : sa liste le montre rapproché');
		$this->assertFalse($eProof->assertDeleteDeposit(), 'un dépôt joint à une immobilisation ne se retire plus');

		$eFile = new File(['proof' => ProofLib::getById($eProof['id'], ['status', 'folder', 'customFolder', 'isAttached' => ProofLib::getAttachedOrAssetSql()])]);

		$this->assertFalse($eFile->acceptDeposit(), 'ni ne prend de page');

		$fw = new \FailWatch();

		ProofLib::delete($eProof, deposit: TRUE);

		$this->assertTrue($fw->has('Proof::delete.attached'), 'la suppression le refuse aussi, relu sous verrou');
		$this->assertEquals(Proof::ACTIVE, ProofLib::getById($eProof['id'], ['status'])['status'], 'et le dépôt reste en place');

	}

	/** Le contenu d'une page tel que la route `doCreateFile` le construit. */
	private function buildPage(File $eFile): void {

		$fw = new \FailWatch();

		$eFile->build(['content'], ['content' => self::getImage('png')], new \PropertyList('create', 'page'));

		$fw->validate();

	}

	/**
	 * Un refus levé sous le verrou annule la transaction entière, celle du test comprise (`rollBack()`,
	 * `framework/core/Module.php`) : rien ne se relit après lui, et la transaction se rouvre pour que
	 * `tearDown()` annule encore ce qui s'écrirait d'ici la fin de la méthode.
	 */
	private function assertRefusedUnderLock(\Closure $write, string $message): void {

		$refused = FALSE;

		try {
			$write();
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, $message);
		$this->assertFalse(File::model()->inTransaction(), 'le refus ne laisse pas de transaction ouverte');

		File::model()->beginTransaction();

	}

	/** Une page neuve, ou `$eFile` relue, avec le justificatif tel que la route le lit (`$getFileProof`). */
	private function getPage(Proof $eProof, File $eFile = new File()): File {

		if($eFile->notEmpty()) {
			$eFile = File::model()
				->select(File::getSelection())
				->whereId($eFile['id'])
				->get();
		}

		$eFile['proof'] = ProofLib::getById($eProof['id'], Proof::getSelection() + ['isAttached' => ProofLib::getAttachedOrAssetSql()]);

		return $eFile;

	}

}
?>
