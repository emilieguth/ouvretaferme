<?php
namespace proof;

/**
 * Le renommage (lot renommer) : « Renommer » de la fiche ouvre le panneau du nom, qui poste
 * `doUpdateName`, gardé par `acceptRename()`. Un champ vidé rend le nom de lecture ou celui du fichier
 * (RN-2). La liste ne porte plus de saisie rapide du nom depuis le 2026-11-30.
 *
 * Lancement : dev/test package=proof file=Rename
 */
class RenameTest extends ProofFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testRename(): void {

		$eProof = $this->depositOk(NULL, 'scan-renommer.pdf');

		$action = $this->rename($eProof, 'Facture du semencier');

		$this->assertTrue($action instanceof \ReloadAction, 'le nom donné recharge la fiche');
		$this->assertEquals(['Facture du semencier', 'scan-renommer.pdf'], [$this->reload($eProof)['name'], $this->reload($eProof)['fileName']], 'le nom donné est écrit, le nom du fichier reste');

		$action = $this->rename($eProof, '');

		$this->assertTrue($action instanceof \ReloadAction, 'un champ vidé passe');
		$this->assertEquals(NULL, $this->reload($eProof)['name'], 'un champ vidé remet le nom donné à NULL');
		$this->assertEquals('scan-renommer.pdf', ProofUi::getName($this->reload($eProof)), 'sans valeur lue, le nom affiché retombe sur celui du fichier');

	}

	public function testRenameRefusedInTrash(): void {

		$eProof = $this->depositOk(NULL, 'scan-corbeille.pdf');

		$eProof['status'] = Proof::DELETED;
		ProofLib::update($eProof, ['status']); // Sans build() : la mise à la corbeille, dont ce cas n'éprouve que l'état.

		$action = $this->rename($eProof, 'Nom refusé');

		$this->assertFalse($action instanceof \ReloadAction, 'à la corbeille, le renommage est refusé');
		$this->assertEquals(NULL, $this->reload($eProof)['name'], 'le refus n\'écrit rien');

	}

	/**
	 * Le déposant se pose en mémoire (`connectAs()`), que la page exécutée ne sait pas charger : la
	 * route garde le nom par `canWrite` et `acceptRename`, éprouvés ici sur l'élément.
	 */
	public function testRenameRefusedToDepositor(): void {

		$eProof = $this->depositOk(NULL, 'scan-deposant.pdf');

		$this->connectAs(\structure\Role::LIMITED);

		$eProofDeposited = $this->reload($eProof);

		$this->assertTrue($eProofDeposited->acceptRename(), 'l\'état du justificatif accepte le renommage');
		$this->assertFalse($eProofDeposited->canWrite(), 'mais qui ne fait que déposer n\'écrit pas, ce que la route du nom refuse');
		$this->assertFalse($eProofDeposited->assertRename(), 'pas de « Renommer » pour le déposant');

	}

	private function rename(Proof $eProof, string $name): \Action {

		return $this->runPage('doUpdateName', 'POST', [
			'id' => (string)$eProof['id'],
			'name' => $name,
		], 'proof/proof');

	}

}
?>
