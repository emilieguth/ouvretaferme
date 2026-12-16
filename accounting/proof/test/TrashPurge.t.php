<?php
namespace proof;

/**
 * La suppression définitive d'un justificatif de la corbeille, à la demande (R-46) : le justificatif et
 * ses fichiers disparaissent comme au vidage des `ProofSetting::TRASH_DAYS` jours, par le même chemin.
 * Le journal est éprouvé par `SecuringLog`. Tout vit dans la transaction du test.
 *
 * Lancement : dev/test package=proof file=TrashPurge
 */
class TrashPurgeTest extends ProofFixtureTest {

	public function testAProofInTheTrashIsPurged(): void {

		$eProof = $this->depositOk();
		$cFile = FileLib::getByProof($eProof);

		ProofLib::delete($eProof);

		$eProofDeleted = $this->reload($eProof);

		$this->assertTrue($eProofDeleted->acceptPurge(), 'un justificatif de la corbeille se supprime définitivement');

		ProofLib::purge($eProofDeleted, \securing\LogSetting::EVENT_PROOF_DELETE);

		$this->assertTrue($this->reload($eProof)->empty(), 'le justificatif n\'existe plus');
		$this->assertEquals(0, File::model()->whereProof($eProof)->count(), 'ni ses fichiers');
		// Le disque ne se vide qu'à la validation de la transaction, que le test ne valide pas (`File`)
		$this->assertEquals([\media\Media::DELETED], $this->getMediaStatuses($cFile), 'et leur média part au vidage du disque');

	}

	/**
	 * La fiche de la page ne se redessine qu'au geste qui change l'un de ses faits (`ProofLib::hasRecordChanged()`) :
	 * « Télécharger une archive » suit les justificatifs hors de la corbeille, les onglets suivent tous les justificatifs.
	 */
	public function testTheRecordFollowsTheFirstAndTheLastProof(): void {

		Proof::model()
			->whereId('>', 0)
			->delete();

		$this->assertFalse(ProofLib::getRecord($this->getStructureFull(), FALSE)['hasProofs'], 'contrôle du décor : aucun justificatif');

		$eProofFirst = $this->depositOk();

		$this->assertTrue(ProofLib::hasRecordChanged('create'), 'le premier dépôt fait paraître « Télécharger une archive » et les onglets');
		$this->assertTrue(ProofLib::getRecord($this->getStructureFull(), FALSE)['hasProofs'], 'et la fiche le sait');

		$eProofSecond = $this->depositOk(self::getImage('png'), 'ticket.png');

		$this->assertFalse(ProofLib::hasRecordChanged('create'), 'le second ne change rien à la fiche');

		ProofLib::delete($eProofFirst);

		$this->assertFalse(ProofLib::hasRecordChanged('delete'), 'un justificatif reste hors de la corbeille');

		ProofLib::delete($eProofSecond);

		$this->assertTrue(ProofLib::hasRecordChanged('delete'), 'le dernier parti à la corbeille retire « Télécharger une archive »');
		$this->assertFalse(ProofLib::getRecord($this->getStructureFull(), FALSE)['hasProofs'], 'la corbeille ne compte pas');

		ProofLib::purge($this->reload($eProofFirst), \securing\LogSetting::EVENT_PROOF_DELETE);

		$this->assertFalse(ProofLib::hasRecordChanged('purge'), 'la corbeille garde un justificatif, et les onglets restent');

		ProofLib::purge($this->reload($eProofSecond), \securing\LogSetting::EVENT_PROOF_DELETE);

		$this->assertTrue(ProofLib::hasRecordChanged('purge'), 'la corbeille vidée du dernier retire les onglets');

	}

	public function testAnActiveProofIsNotPurged(): void {

		$eProof = $this->depositOk();

		$this->assertFalse($this->reload($eProof)->acceptPurge(), 'un justificatif à rattacher ne se supprime pas définitivement');

	}

	/**
	 * La page lit `acceptPurge()` avant la transaction : une restauration validée entre-temps ne s'y voit
	 * pas, et c'est la relecture sous verrou de `ProofLib::purge()` qui refuse.
	 */
	public function testAProofRestoredSinceTheCheckIsNotPurged(): void {

		$eProof = $this->depositOk();

		ProofLib::delete($eProof);

		$eProofDeleted = $this->reload($eProof);

		ProofLib::restore($this->reload($eProof));

		$fw = new \FailWatch();

		ProofLib::purge($eProofDeleted, \securing\LogSetting::EVENT_PROOF_DELETE);

		$this->assertTrue($fw->has('Proof::purge.status'), 'la suppression définitive est refusée : '.$fw);
		$this->assertEquals(Proof::ACTIVE, $this->reload($eProof)['status'], 'et le justificatif restauré reste à sa place');

	}

	/**
	 * Aucun doublon ne désigne un justificatif de la corbeille : il est libéré à la mise à la corbeille
	 * (`MatchLib::match()`, hors ACTIVE), donc la suppression définitive n'a plus rien à recalculer.
	 */
	public function testADuplicateIsReleasedWhenItsOriginalGoesToTheTrash(): void {

		$eThirdParty = $this->createThirdPartyByName('Quenouille Ardoisière');

		$eProofOriginal = $this->depositOk();
		$eProofDuplicate = $this->depositOk();

		foreach([$eProofOriginal, $eProofDuplicate] as $eProof) {

			// Posés sans `build()` : le test veut un tiers et un numéro que seule une lecture poserait
			$eProof['thirdParty'] = $eThirdParty;
			$eProof['number'] = 'F 2026-0042';

			ProofLib::update($eProof, ['thirdParty', 'number']);

		}

		$this->assertEquals($eProofOriginal['id'], $this->reload($eProofDuplicate)['duplicateOf']['id'], 'contrôle du décor : même tiers et même numéro, doublon du plus ancien');

		ProofLib::delete($eProofOriginal);

		$this->assertTrue($this->reload($eProofDuplicate)['duplicateOf']->empty(), 'à la corbeille, l\'original ne retient plus son doublon');

		ProofLib::purge($this->reload($eProofOriginal), \securing\LogSetting::EVENT_PROOF_DELETE);

		$this->assertTrue($this->reload($eProofOriginal)->empty(), 'contrôle du décor : l\'original est supprimé');
		$this->assertTrue($this->reload($eProofDuplicate)->notEmpty(), 'son ancien doublon reste');

	}

}
?>
