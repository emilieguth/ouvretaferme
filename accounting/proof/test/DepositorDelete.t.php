<?php
namespace proof;

/**
 * G1-5 (glaçon 1) : déposer est ouvert à l'accès restreint (R-31), et qui a déposé un justificatif
 * peut aussi le supprimer, tant qu'il n'est rattaché à rien. Supprimer un justificatif d'un autre
 * reste à qui tient les comptes, comme l'écarter. La fiche et la roue du rang de la liste le disent pareil.
 *
 * Lancement : dev/test package=proof file=DepositorDelete
 */
class DepositorDeleteTest extends ProofFixtureTest {

	public function testDepositorDeletesHisOwnProof(): void {

		$this->connectAs(\structure\Role::LIMITED);

		$eProof = $this->reload($this->depositOk());

		$this->assertFalse($eProof->canWrite(), 'contrôle du décor : l\'accès restreint ne tient pas les comptes');
		$this->assertTrue($eProof->assertDelete(), 'qui a déposé le justificatif peut le supprimer');

		// « Créer les écritures comptables », que la page de la fiche décide, reste hors du cas
		$eProof['eOperationDocumented'] = new \journal\Operation();
		$eProof['isWritable'] = FALSE;

		$gestures = new ProofUi()->getGestures($eProof, TRUE, 'proof');

		$this->assertTrue(isset($gestures['delete']) and $gestures['delete']['disabled'] === FALSE, 'la fiche en accès restreint porte « Mettre à la corbeille » sur son dépôt');

		$this->assertEquals(['delete'], array_keys($this->getRowGestures($eProof)), 'la roue de son rang ne porte que la suppression');

	}

	public function testOtherProofStaysOutOfReach(): void {

		$eProof = $this->depositOk();

		// Sans build() : l'auteur d'un dépôt n'est pas une saisie, le cadriciel le pose à la création.
		Proof::model()->update($eProof, ['createdBy' => new \user\User(['id' => self::USER + 1])]);

		$this->connectAs(\structure\Role::LIMITED);

		$eProof = $this->reload($eProof);
		ProofLib::fillLoans(new \Collection([$eProof]));

		$this->assertFalse($eProof->assertDelete(), 'le justificatif d\'un autre ne se supprime pas en accès restreint');
		$eProof['eOperationDocumented'] = new \journal\Operation();
		$eProof['isWritable'] = FALSE;

		$gestures = new ProofUi()->getGestures($eProof, TRUE, 'proof');

		$this->assertTrue(isset($gestures['delete']) === FALSE or $gestures['delete']['disabled'], 'et sa fiche ne le propose pas');

		$rowGestures = $this->getRowGestures($eProof);
		$this->assertTrue(isset($rowGestures['delete']) === FALSE, 'ni la roue de son rang');

		$this->connectAs(\structure\Role::FULL);

		$this->assertTrue($this->reload($eProof)->assertDelete(), 'qui tient les comptes supprime tout justificatif libre');

	}

	public function testAttachedProofIsNotDeleted(): void {

		$this->connectAs(\structure\Role::LIMITED);

		$eProof = $this->depositOk();
		$hash = $this->createOperationGroup(12.0, 'Achat de graines');

		// Par le Lib, sans la page : l'accès restreint ne rattache pas, seul compte ici un justificatif rattaché.
		OperationLib::create(new Operation(['proof' => $eProof, 'hash' => $hash]));

		$this->assertFalse($this->reload($eProof)->assertDelete(), 'un justificatif rattaché ne se supprime pas, même par qui l\'a déposé');

	}

	/** Les gestes de la roue du rang, sur le justificatif tel que la liste le lit (`ProofLib::fillList()`). */
	private function getRowGestures(Proof $eProof): array {

		$eProof = $this->reload($eProof);

		ProofLib::fillList(new \Collection([$eProof]), ProofLib::getSearch(''), FolderLib::getAll(), []);

		return new ProofUi()->getRowGestures($eProof, $eProof->canWrite());

	}

}
?>
