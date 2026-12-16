<?php
namespace proof;

/**
 * La pièce ajoutée depuis la saisie d'une écriture (lot justif-saisie du chantier pieces-justificatives) :
 * - le fichier se construit sous le champ `proofFile`, un doublon y est refusé sans rien écrire ;
 * - le justificatif créé est rattaché au groupe et jamais lu ;
 * - un groupe passé au cahier de caisse se refuse avant qu'aucun justificatif ne soit créé, un groupe
 *   déjà justifié n'en reçoit pas un second ;
 * - la pièce retirée part à la corbeille, sauf si elle tient ailleurs ;
 * - la saisie ne propose le retrait que d'une pièce dont rien d'autre ne dépend ;
 * - `journal/operation:doUpdate` refuse un retrait qui ne désigne pas la pièce du groupe, et tout geste
 *   sur la pièce d'un groupe qui ne se modifie plus ;
 * - un fichier dont la copie a été effacée est rendu à son justificatif (CL-25).
 *
 * `$_FILES` ne se simule pas (`is_uploaded_file()`) : les cas appellent les Lib avec le contenu, et la
 * page seulement sur ses refus, qui se jugent avant le fichier.
 *
 * Lancement : dev/test package=proof file=OperationUpload
 */
class OperationUploadTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';

	public function setUp(): void {
		parent::setUp();
		$this->setClock(self::DATE);
		$this->connectAs(\structure\Role::FULL);
	}

	public function testCreatedLinkedAndNeverRead(): void {

		$hash = $this->createOperationGroup(42.0, 'Achat de graines');

		[$eProof, $fw] = $this->upload(self::getPdf(), 'graines.pdf', $hash);

		$this->assertTrue($fw->ok(), 'le fichier est accepté : '.json_encode($fw->get()));

		$cProofOperation = OperationLib::getByHash($hash);

		$this->assertEquals(1, $cProofOperation->count(), 'le groupe porte un rattachement');
		$this->assertEquals($eProof['id'], $cProofOperation->first()['proof']['id'], 'celui du justificatif créé');

		$eProofCreated = $this->reload($eProof);

		$this->assertEquals(Proof::ACTIVE, $eProofCreated['status'], 'le justificatif est actif');
		$this->assertEquals('graines.pdf', $eProofCreated['fileName'], 'sous le nom du fichier envoyé');
		$this->assertEquals(NULL, $eProofCreated['reading'], 'et n\'est jamais lu');

	}

	public function testDuplicateIsRefusedUnderTheField(): void {

		$content = self::getPdf();

		$this->depositOk($content);

		$fw = new \FailWatch();

		ProofLib::buildDeposit(new Proof(), $content, ['fileName' => 'copie.pdf'], wrapper: fn() => 'proofFile');

		$this->assertTrue($fw->has('File::content.duplicate'), 'le même fichier est vu en doublon : '.json_encode($fw->get()));
		$this->assertEquals(['proofFile'], array_unique(array_column($fw->get(), 3)), 'son refus s\'affiche sous le champ de la saisie');

	}

	public function testCashRegisterGroupIsRefusedBeforeAnyProof(): void {

		$hash = $this->createOperationGroup(12.0, 'Achat en espèces');

		$eCash = $this->createCashForProof($this->createRegisterOpen(100.0, hasAccounts: TRUE), \cash\Cash::BUY_MANUAL, 12.0);
		$this->linkCash($eCash, $hash);

		$proofsBefore = Proof::model()->count();

		[, $fw] = $this->upload(self::getPdf(), 'caisse.pdf', $hash);

		$this->assertTrue($fw->has('Operation::hash.attachable'), 'le groupe passé au cahier de caisse se refuse : '.json_encode($fw->get()));
		$this->assertEquals($proofsBefore, Proof::model()->count(), 'aucun justificatif n\'est créé');
		$this->assertEquals(0, OperationLib::getByHash($hash)->count(), 'ni rattaché');

	}

	public function testJustifiedGroupDoesNotTakeASecondProof(): void {

		$hash = $this->createOperationGroup(30.0, 'Facture déjà justifiée');

		$this->attachOperation($this->depositOk(), $hash);

		$fw = new \FailWatch();

		$eProof = new Proof();
		$eFile = ProofLib::buildDeposit($eProof, self::getPdf(), ['fileName' => 'seconde.pdf'], wrapper: fn() => 'proofFile');

		$this->assertTrue($fw->ok(), 'le second fichier se construit');

		try {
			ProofLib::createByHash($eProof, $eFile, $hash);
			$this->fail('un groupe déjà justifié reçoit un second justificatif');
		} catch(\NotExpectedAction) {
		}

		$this->assertEquals(1, OperationLib::getByHash($hash)->count(), 'le groupe garde sa seule pièce');

	}

	public function testRemovedProofGoesToTheTrash(): void {

		$hash = $this->createOperationGroup(18.0, 'Pièce à retirer');

		[$eProof] = $this->upload(self::getPdf(), 'retirer.pdf', $hash);

		$eProofOperation = $this->getRemovable($hash);

		$this->assertTrue($eProofOperation->notEmpty(), 'la saisie propose le retrait de la seule pièce du groupe');

		$fw = new \FailWatch();

		ProofLib::deleteByOperation($eProofOperation);

		$this->assertTrue($fw->ok(), 'le retrait passe : '.json_encode($fw->get()));
		$this->assertEquals(0, OperationLib::getByHash($hash)->count(), 'le groupe n\'a plus de rattachement');
		$this->assertEquals(Proof::DELETED, $this->reload($eProof)['status'], 'et la pièce est à la corbeille');

	}

	public function testProofHeldElsewhereIsNotRemoved(): void {

		$hash = $this->createOperationGroup(25.0, 'Pièce partagée');
		$hashOther = $this->createOperationGroup(25.0, 'Autre groupe de la pièce');

		$eProof = $this->depositOk();

		$this->attachOperation($eProof, $hash);
		$this->attachOperation($eProof, $hashOther);

		$this->assertTrue($this->getRemovable($hash)->empty(), 'la saisie ne propose pas le retrait d\'une pièce rattachée ailleurs');

		$fw = new \FailWatch();

		ProofLib::deleteByOperation(OperationLib::getByHash($hash)->first());

		$this->assertTrue($fw->has('Proof::delete.attached'), 'le retrait forcé est refusé : '.json_encode($fw->get()));

	}

	public function testUpdateRefusesAForeignRemoval(): void {

		$hash = $this->createOperationGroup(15.0, 'Groupe de la saisie');
		$hashOther = $this->createOperationGroup(15.0, 'Groupe d\'une autre pièce');

		$this->attachOperation($this->depositOk(), $hash);

		$eProofOther = $this->depositOk();
		$this->attachOperation($eProofOther, $hashOther);

		$this->connectAuthor();

		$action = $this->runPage('doUpdate', 'POST', ['hash' => $hash, 'proofRemove' => (string)$eProofOther['id']]);

		$this->assertTrue($action instanceof \NotExpectedAction, 'un retrait qui ne désigne pas la pièce du groupe est refusé : '.get_class($action));
		$this->assertEquals(Proof::ACTIVE, $this->reload($eProofOther)['status'], 'la pièce désignée reste en place');
		$this->assertEquals(1, OperationLib::getByHash($hashOther)->count(), 'et rattachée');

	}

	public function testUpdateRefusesAFrozenGroup(): void {

		$hash = $this->createOperationGroup(15.0, 'Groupe numéroté');

		$eProof = $this->depositOk();
		$this->attachOperation($eProof, $hash);

		// Sans build() : le numéro est posé par la validation des écritures, seul compte ici qu'il fige le groupe
		\journal\Operation::model()->whereHash($hash)->update(['number' => 1]);

		$this->connectAuthor();

		$action = $this->runPage('doUpdate', 'POST', ['hash' => $hash, 'proofRemove' => (string)$eProof['id']]);

		$this->assertTrue($action instanceof \NotExpectedAction, 'la pièce d\'un groupe qui ne se modifie plus ne se retire pas : '.get_class($action));
		$this->assertEquals(Proof::ACTIVE, $this->reload($eProof)['status'], 'elle reste en place');

	}

	public function testErasedFileIsGivenBack(): void {

		$content = self::getPdf();

		$eProofErased = $this->depositOk($content);

		// Sans build() ni eraseExpired() : seul compte ici un fichier dont la copie est effacée, ce que
		// dit un `hash` vide, sans la clôture d'exercice et l'expiration qui y mènent.
		File::model()->whereProof($eProofErased)->update(['hash' => NULL]);

		$hash = $this->createOperationGroup(9.0, 'Fichier rendu');

		[$eProof, $fw] = $this->upload($content, 'rendu.pdf', $hash);

		$this->assertTrue($fw->ok(), 'le fichier effacé n\'est pas un doublon : '.json_encode($fw->get()));
		$this->assertEquals($eProofErased['id'], $eProof['id'], 'il est rendu à son justificatif');
		$this->assertEquals($eProofErased['id'], OperationLib::getByHash($hash)->first()['proof']['id'], 'qui est rattaché au groupe');

	}

	/** Le geste de `doCreate` et de `doUpdate`, avec le contenu que la page lit dans `$_FILES`. */
	private function upload(string $content, string $name, string $hash): array {

		$fw = new \FailWatch();

		$eProof = new Proof();
		$eFile = ProofLib::buildDeposit($eProof, $content, ['fileName' => $name], wrapper: fn() => 'proofFile');

		if($fw->ok()) {
			ProofLib::createByHash($eProof, $eFile, $hash);
		}

		return [$eProof, $fw];

	}

	/** Ce que l'écran de modification calcule pour le groupe (`journal/operation:update`). */
	private function getRemovable(string $hash): Operation {

		$cOperation = \journal\OperationLib::getByHash($hash);

		OperationLib::fillOperations($cOperation);

		$eOperationBearer = $cOperation->find(fn($eOperation) => $eOperation['isBearer'], limit: 1, default: new \journal\Operation());

		return OperationLib::getRemovable($eOperationBearer);

	}

}
