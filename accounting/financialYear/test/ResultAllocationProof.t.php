<?php
namespace financialYear;

/**
 * Le procès-verbal d'affectation chez une structure qui tient les justificatifs : il y entre, rattaché au
 * groupe d'écritures de l'affectation, au lieu de rester une pièce de l'exercice.
 *
 * Deux défauts sont surveillés ici, parce qu'ils ne se voient pas à l'écran. **Le rattachement suit
 * l'affectation corrigée** : réenregistrer recrée le groupe sous un autre hash, et sans le hash neuf
 * passé à `deleteResultAllocation()`, le procès-verbal se retrouverait détaché à chaque correction,
 * donc effaçable. **Rien ne s'écrit à moitié** : un fichier refusé au transfert refuse l'enregistrement
 * entier, avant que la transaction s'ouvre.
 *
 * Le dépôt passe par les deux méthodes que la page appelle, `prepareProofFile()` puis `storeProof()` :
 * `getUploaded()` exige un vrai envoi, que la ligne de commande ne fait pas.
 *
 * Lancement : dev/test package=financialYear file=ResultAllocationProof
 */
class ResultAllocationProofTest extends ResultAllocationProofFixtureTest {

	/**
	 * Déposé après l'enregistrement, le procès-verbal devient un justificatif rattaché au groupe de
	 * l'affectation, sans lecture : il n'a ni tiers, ni montant, ni TVA à en tirer.
	 */
	public function testDepositAfterRecordAttaches(): void {

		$hash = $this->record();
		$proofs = $this->countProofs();

		$fw = $this->depositAllocation(self::getPdf());

		$this->assertTrue($fw->ok(), 'le dépôt est accepté');
		$this->assertEquals($proofs + 1, $this->countProofs(), 'un justificatif de plus');
		$this->assertEquals(1, $this->countLinks($hash), 'rattaché au groupe de l\'affectation');
		$this->assertFalse($this->hasFile(), 'aucune pièce de l\'exercice');

		$eProof = ResultAllocationLib::getProofOperation($this->eFinancialYear())['proof'];

		$this->assertEquals(NULL, $eProof['reading'], 'le justificatif n\'est pas lu');
		$this->assertEquals('proces-verbal.pdf', $eProof['fileName'], 'il porte le nom du fichier');

	}

	/**
	 * Déposé avant, il attend dans les pièces de l'exercice, faute d'écriture à justifier ; l'enregistrement
	 * le transfère, octet pour octet.
	 */
	public function testDepositBeforeRecordIsTransferred(): void {

		$content = self::getPdf();
		$proofs = $this->countProofs();

		$this->assertTrue($this->depositAllocation($content)->ok(), 'le dépôt est accepté');
		$this->assertTrue($this->hasFile(), 'il attend dans les pièces de l\'exercice');
		$this->assertEquals($proofs, $this->countProofs(), 'sans justificatif encore');

		$hash = $this->record();

		$this->assertFalse($this->hasFile(), 'la pièce de l\'exercice a disparu');
		$this->assertEquals($proofs + 1, $this->countProofs(), 'un justificatif l\'a remplacée');
		$this->assertEquals(1, $this->countLinks($hash), 'rattaché au groupe de l\'affectation');

		$eProof = ResultAllocationLib::getProofOperation($this->eFinancialYear())['proof'];

		$this->assertEquals($content, $this->getContent($eProof), 'le contenu est celui déposé');

	}

	/**
	 * Corriger l'affectation recrée le groupe sous un autre hash : le rattachement le suit, sans être
	 * défait, et le procès-verbal reste gardé par l'affectation (R-27d), que `applyStored()` lit par la
	 * jointure du rattachement sur `ResultAllocation.hash`.
	 */
	public function testCorrectionKeepsTheAttachment(): void {

		$hash = $this->record();

		$this->assertTrue($this->depositAllocation(self::getPdf())->ok(), 'le dépôt est accepté');

		$detach = $this->countDetach();

		$hashNew = $this->record(split: TRUE);

		$this->assertTrue($hashNew !== $hash, 'la correction recrée le groupe');
		$this->assertEquals(0, $this->countLinks($hash), 'l\'ancien groupe ne porte plus rien');
		$this->assertEquals(1, $this->countLinks($hashNew), 'le nouveau porte le procès-verbal');
		$this->assertEquals($detach, $this->countDetach(), 'aucun détachement journalisé');

		$eFinancialYear = $this->eFinancialYear();
		$eProof = ResultAllocationLib::getProofOperation($eFinancialYear)['proof'];

		$this->setClockAfterExpiry($eProof);

		$isErasable = fn(?string $hashDetached) => \proof\ProofLib::applyStored(new \proof\ProofModel()->whereId($eProof), $hashDetached)->exists();

		$this->assertTrue($isErasable($hashNew), 'détaché du nouveau groupe, il deviendrait effaçable');
		$this->assertFalse($isErasable(NULL), 'rattaché, il reste gardé par l\'affectation');

	}

	/**
	 * Un autre document déposé sur le procès-verbal le remplace : le nouveau est rattaché, l'ancien supprimé.
	 * Le même document redéposé ne remplace rien.
	 */
	public function testReplaceProof(): void {

		// Remplacer supprime l'ancien justificatif, ce que seul qui tient les comptes, ou son auteur, peut faire.
		$this->connectAs(\structure\Role::FULL);

		$hash = $this->record();

		$this->assertTrue($this->depositAllocation(self::getPdf(), 'premier.pdf')->ok(), 'le premier dépôt est accepté');

		$eProofFirst = ResultAllocationLib::getProofOperation($this->eFinancialYear())['proof'];

		$content = self::getPdf();

		$this->assertTrue($this->depositAllocation($content, 'second.pdf')->ok(), 'le remplacement est accepté');
		$this->assertEquals(1, $this->countLinks($hash), 'un seul procès-verbal rattaché');

		$eProofSecond = ResultAllocationLib::getProofOperation($this->eFinancialYear())['proof'];

		$this->assertEquals('second.pdf', $eProofSecond['fileName'], 'c\'est le nouveau');

		$eProofFirst = \proof\Proof::model()
			->select(['status'])
			->whereId($eProofFirst)
			->get();

		$this->assertTrue($eProofFirst->empty() or $eProofFirst['status'] === \proof\Proof::DELETED, 'l\'ancien est supprimé');

		$this->assertTrue($this->depositAllocation($content, 'second.pdf')->ok(), 'le même document redéposé est accepté');
		$this->assertEquals(1, $this->countLinks($hash), 'toujours un seul rattachement');
		$this->assertEquals(\proof\Proof::ACTIVE, \proof\Proof::model()->select(['status'])->whereId($eProofSecond)->get()['status'], 'et il n\'est pas supprimé');

	}

	/**
	 * Remplacer change la pièce de l'affectation sans demander la disparition du document (arbitrage du
	 * 18/10/2026) : un procès-verbal rattaché aussi à un autre groupe est détaché de
	 * l'affectation, y reste rattaché et n'est pas mis à la corbeille, et le remplacement n'échoue pas.
	 */
	public function testReplaceProofAttachedElsewhere(): void {

		$this->connectAs(\structure\Role::FULL);

		$hash = $this->record();

		$this->assertTrue($this->depositAllocation(self::getPdf(), 'premier.pdf')->ok(), 'le premier dépôt est accepté');

		$eProofFirst = ResultAllocationLib::getProofOperation($this->eFinancialYear())['proof'];

		$hashElsewhere = $this->createOperationGroup(25.0, 'Autre pièce du décor');

		$this->assertTrue($this->attachOperation($eProofFirst, $hashElsewhere)->ok(), 'rattaché aussi à un autre groupe');
		$this->assertEquals(1, $this->countLinks($hash), 'avant, rattaché à l\'affectation');
		$this->assertEquals(1, $this->countLinks($hashElsewhere), 'et à l\'autre groupe');

		$this->assertTrue($this->depositAllocation(self::getPdf(), 'second.pdf')->ok(), 'le remplacement est accepté, sans refus');

		$eProofOperation = ResultAllocationLib::getProofOperation($this->eFinancialYear());

		$this->assertEquals(1, $this->countLinks($hash), 'après, un seul procès-verbal rattaché à l\'affectation');
		$this->assertEquals('second.pdf', $eProofOperation['proof']['fileName'], 'c\'est le nouveau');
		$this->assertEquals(1, $this->countLinks($hashElsewhere), 'l\'ancien reste rattaché à l\'autre groupe');
		$this->assertEquals(\proof\Proof::ACTIVE, \proof\Proof::model()->select(['status'])->whereId($eProofFirst)->get()['status'], 'et il n\'est pas mis à la corbeille');

	}

	/**
	 * Le module des justificatifs décide du format, chez une structure qui les tient (décidé le
	 * 17/10/2026) : un document de traitement de texte est refusé au dépôt, et rien ne s'écrit.
	 */
	public function testUnsupportedFormatIsRefused(): void {

		$docx = "PK\x03\x04".random_bytes(64);
		$proofs = $this->countProofs();

		$fw = $this->depositAllocation($docx, 'proces-verbal.docx');

		$this->assertTrue($fw->has('File::content.type'), 'refusé pour son format');
		$this->assertFalse($this->hasFile(), 'aucune pièce de l\'exercice');
		$this->assertEquals($proofs, $this->countProofs(), 'aucun justificatif');

		$hash = $this->record();

		$fw = $this->depositAllocation($docx, 'proces-verbal.docx');

		$this->assertTrue($fw->has('File::content.type'), 'refusé aussi après l\'enregistrement');
		$this->assertEquals(0, $this->countLinks($hash), 'rien n\'est rattaché');

	}

	/**
	 * Un procès-verbal déjà déposé dans les justificatifs se rattache, au lieu d'être refusé comme doublon,
	 * qu'il arrive avant l'enregistrement ou après. Redéposé, il ne se rattache pas deux fois.
	 */
	public function testDuplicateIsAttached(): void {

		$content = self::getPdf();
		$this->depositOk($content, 'pv-scanne.pdf');

		$proofs = $this->countProofs();

		$this->assertTrue($this->depositAllocation($content)->ok(), 'le doublon déposé avant l\'enregistrement est accepté');
		$this->assertTrue($this->hasFile(), 'il attend dans les pièces de l\'exercice');

		$hash = $this->record();

		$this->assertFalse($this->hasFile(), 'transféré à l\'enregistrement');
		$this->assertEquals($proofs, $this->countProofs(), 'sans second justificatif');
		$this->assertEquals(1, $this->countLinks($hash), 'le justificatif existant est rattaché');

		$this->assertTrue($this->depositAllocation($content)->ok(), 'redéposé après l\'enregistrement, il est accepté');
		$this->assertEquals($proofs, $this->countProofs(), 'toujours sans second justificatif');
		$this->assertEquals(1, $this->countLinks($hash), 'et rattaché une seule fois');

	}

	/**
	 * Un PNG enregistré sans compression est stocké recompressé, sous une autre empreinte que celle du
	 * fichier envoyé : c'est elle qui doit reconnaître le doublon, avant comme après l'enregistrement.
	 */
	public function testRecompressedDuplicateIsAttached(): void {

		$content = self::getImage('png', 0);
		$eProof = $this->depositOk($content, 'pv-photo.png');

		$this->assertTrue(hash('sha256', $content) !== $this->getFile($eProof)['sha256'], 'le PNG est stocké recompressé, sous une autre empreinte');

		$proofs = $this->countProofs();

		$this->assertTrue($this->depositAllocation($content, 'pv-photo.png')->ok(), 'le doublon déposé avant l\'enregistrement est accepté');

		$hash = $this->record();

		$this->assertFalse($this->hasFile(), 'transféré à l\'enregistrement');
		$this->assertEquals($proofs, $this->countProofs(), 'sans second justificatif');
		$this->assertEquals(1, $this->countLinks($hash), 'le justificatif existant est rattaché');

		$this->assertTrue($this->depositAllocation($content, 'pv-photo.png')->ok(), 'redéposé après l\'enregistrement, il est accepté');
		$this->assertEquals($proofs, $this->countProofs(), 'toujours sans second justificatif');
		$this->assertEquals(1, $this->countLinks($hash), 'et rattaché une seule fois');

	}

	/** Supprimé depuis l'écran d'affectation, le procès-verbal est détaché, puis mis à la corbeille. */
	public function testDeleteProof(): void {

		$hash = $this->record();

		$this->assertTrue($this->depositAllocation(self::getPdf())->ok(), 'le dépôt est accepté');

		$eProofOperation = ResultAllocationLib::getProofOperation($this->eFinancialYear());

		$fw = new \FailWatch();

		ResultAllocationLib::deleteProof($eProofOperation);

		$this->assertTrue($fw->ok(), 'la suppression est acceptée');
		$this->assertEquals(0, $this->countLinks($hash), 'détaché');

		$eProof = \proof\Proof::model()
			->select(['status'])
			->whereId($eProofOperation['proof'])
			->get();

		$this->assertTrue($eProof->empty() or $eProof['status'] === \proof\Proof::DELETED, 'et supprimé');

	}

	/**
	 * Un justificatif rattaché aussi ailleurs ne se supprime pas, et son détachement ne doit pas rester :
	 * `deleteProof()` annule alors toute la transaction. Celle du test part avec elle
	 * (`rollBack()`, `framework/core/Module.php`), donc le décor disparaît entier, et c'est ce qui se
	 * mesure : sans l'annulation, le justificatif resterait, détaché de l'affectation.
	 */
	public function testDeleteProofAttachedElsewhereIsRolledBack(): void {

		$this->record();

		$this->assertTrue($this->depositAllocation(self::getPdf())->ok(), 'le dépôt est accepté');

		$eProofOperation = ResultAllocationLib::getProofOperation($this->eFinancialYear());
		$eProof = $eProofOperation['proof'];

		$this->assertTrue($this->attachOperation($eProof, $this->createOperationGroup(25.0, 'Autre pièce du décor'))->ok(), 'rattaché aussi à un autre groupe');

		$fw = new \FailWatch();

		ResultAllocationLib::deleteProof($eProofOperation);

		$this->assertTrue($fw->has('Proof::delete.attached'), 'refusé, le justificatif étant rattaché ailleurs');
		$this->assertTrue(\proof\Proof::model()->whereId($eProof)->get()->empty(), 'toute la transaction est annulée, le détachement avec elle');
		$this->assertFalse(\proof\Proof::model()->inTransaction(), 'sans transaction ouverte');

		\proof\Proof::model()->beginTransaction();

	}

	/**
	 * Un procès-verbal en attente que le module refuserait au transfert refuse l'enregistrement entier, et
	 * rien ne s'écrit : ni écriture, ni affectation, ni justificatif. Le cas figure un réglage des
	 * justificatifs changé entre le dépôt et l'enregistrement.
	 */
	public function testRefusedTransferRefusesTheRecord(): void {

		// Sans build() : proof\File::build() le refuserait par son étape `truncated`, faute de `%%EOF`, et
		// c'est précisément le contenu qu'un dépôt n'aurait pas laissé passer que le cas veut en attente.
		FileLib::save($this->eFinancialYear(), FileLib::TYPE_ALLOCATION, 'proces-verbal.pdf', '%PDF-1.4'."\n".'% tronqué '.bin2hex(random_bytes(8))."\n");

		$proofs = $this->countProofs();

		$refused = FALSE;

		try {
			$this->record();
		} catch(\FailAction) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'l\'enregistrement est refusé');
		$this->assertEquals(NULL, ResultAllocationLib::getHash($this->eFinancialYear()), 'aucune affectation écrite');
		$this->assertTrue($this->hasFile(), 'la pièce de l\'exercice reste');
		$this->assertEquals($proofs, $this->countProofs(), 'aucun justificatif');

	}

}
?>
