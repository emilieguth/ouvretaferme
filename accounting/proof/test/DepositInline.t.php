<?php
namespace proof;

/**
 * Planche 13 et glaçon 1 : « Nouveaux » vide porte le dépôt dans la page, sans le disque « Déposer
 * des justificatifs » de la fiche (RE-2, RE-6, déplacé de l'en-tête le 2026-12-11). La phrase de
 * lecture n'y est que pour une structure qui fait lire ses justificatifs. La suppression depuis la liste passe par la corbeille quand l'offre la tient
 * (G1-12, G3-8), et se confirme dans les deux cas.
 *
 * Lancement : dev/test package=proof file=DepositInline
 */
class DepositInlineTest extends ProofFixtureTest {

	/**
	 * La page décide du dépôt de la fiche (`SearchEmptyTest::testRecordDepositFollowsTheScreen()`), la fiche le rend
	 * seule : la tête ne dépose plus.
	 */
	public function testDepositIsInTheRecordOnly(): void {

		// La page de la comptabilité, lue par qui la voit : le déposant seul dépose par « Mes justificatifs ».
		$this->connectAs(\structure\Role::LIMITED);

		$this->assertTrue(str_contains(new ProofUi()->getRecord(new \company\ProofAddress(), TRUE, FALSE, TRUE, TRUE), 'proof:create'), 'la fiche porte le dépôt que la page lui donne');
		$this->assertFalse(str_contains(new ProofUi()->getRecord(new \company\ProofAddress(), TRUE, FALSE, TRUE, FALSE), 'proof:create'), 'et rien quand la page le lui retire');
		$this->assertFalse(str_contains(new ProofUi()->getHeader(''), 'proof:create'), 'la tête ne dépose plus');

	}

	public function testListRendersDeposit(): void {

		$h = new ProofUi()->getList(new \Collection(), 'todo', 'todo', [], 0, 0.0, ProofLib::getSearch(''), TRUE, FALSE, new \Collection());

		$this->assertEquals(1, substr_count($h, 'id="proof-deposit"'), 'la page porte le dépôt');
		$this->assertTrue(str_contains($h, 'href="'.\structure\StructureUi::urlProofs().'"'), '« Terminé » ramène à la page');
		$this->assertFalse(str_contains($h, 'Lime.Panel.closeLast()'), 'sans fermer de panneau');

	}

	/**
	 * La lecture ne se promet qu'à une structure qui fait lire ses justificatifs.
	 */
	public function testStartTellsReading(): void {

		$this->assertTrue(new ProofUi()->getStart(TRUE) !== new ProofUi()->getStart(FALSE), 'une structure de formation ne fait rien lire : pas de promesse de lecture');

	}

	public function testListWithoutDepositKeepsEmptyBlock(): void {

		$h = new ProofUi()->getList(new \Collection(), 'todo', 'todo', [], 0, 0.0, ProofLib::getSearch(''), FALSE, FALSE, new \Collection());

		$this->assertFalse(str_contains($h, 'id="proof-deposit"'), 'sans dépôt possible, le bloc vide reste');

	}

	public function testTrashIsConfirmed(): void {

		$this->connectAs(\structure\Role::FULL);

		$eProof = $this->reload($this->depositOk());

		// Le rang lu comme la liste le lit, roue comprise
		$cProof = new \Collection([$eProof['id'] => $eProof]);
		ProofLib::fillList($cProof, ProofLib::getSearch(''), FolderLib::getAll(), []);

		// « Créer les écritures comptables », que la page de la fiche décide, reste hors du cas
		$eProof['eOperationDocumented'] = new \journal\Operation();
		$eProof['isWritable'] = FALSE;

		$this->assertTrue(isset(new ProofUi()->getGestures($eProof, TRUE, 'proof')['delete']['attributes']['data-confirm']), 'la mise à la corbeille se confirme');
		$this->assertTrue(str_contains(new ProofUi()->getList($cProof, 'attached', 'attached', [], 0, 1.0, ProofLib::getSearch('a"b', Proof::CREDIT_NOTE), FALSE, FALSE, FolderLib::getAll()), 'id="proof-list" data-tab="attached" data-page="0" data-search="a&quot;b" data-nature="credit-note"'), 'la liste porte son onglet, sa page et sa recherche, nature comprise');
		$this->assertTrue(isset(new ProofUi()->getGestures($eProof, FALSE, 'proof')['delete']['attributes']['data-confirm']), 'sans corbeille, la suppression se confirme aussi');

		ProofLib::delete($eProof);

		$this->assertEquals(Proof::DELETED, $this->reload($eProof)['status'], 'supprimé de la liste par son auteur juste après le dépôt, il va à la corbeille : seul le panneau de dépôt annule un dépôt');

	}

}
?>
