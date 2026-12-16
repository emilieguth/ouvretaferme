<?php
namespace proof;

/**
 * Ce que répond la fiche d'un justificatif en lecture à la question qu'elle pose toutes les 5 secondes
 * (demande du 2026-10-15) : rien tant que la lecture dure, et le rechargement dès qu'elle est
 * finie (FL-1, FL-2), qu'elle ait lu le justificatif ou non (FL-4).
 *
 * Lancement : dev/test package=proof file=ReadWatch
 */
class ReadWatchTest extends ProofFixtureTest {

	public function testTheSheetReloadsOnceTheReadingIsOver(): void {

		$eProof = $this->depositOk(name: 'fl-guet.pdf');

		$this->connectAuthor();

		$this->setReading($eProof, Proof::READING);
		$this->assertTrue($this->check($eProof) instanceof \VoidAction, 'en lecture, la fiche attend sans rien recevoir');

		$this->setReading($eProof, Proof::READ);
		$this->assertTrue($this->check($eProof) instanceof \ViewAction, 'lu, la fiche se recharge (FL-2)');

		$this->setReading($eProof, Proof::UNREADABLE);
		$this->assertTrue($this->check($eProof) instanceof \ViewAction, 'illisible, la fiche se recharge pareil (FL-4)');

	}

	private function setReading(Proof $eProof, string $reading): void {

		$eProof['reading'] = $reading;

		ProofLib::update($eProof, ['reading']); // Sans build() : l'état de lecture, que seule la lecture écrit et qu'aucun formulaire ne poste.

	}

	private function check(Proof $eProof): \Action {

		return $this->runPage('checkReading', 'GET', ['id' => (string)$eProof['id']], 'proof/proof');

	}

}
?>
