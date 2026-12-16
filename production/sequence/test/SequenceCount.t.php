<?php
namespace sequence;

/**
 * Les compteurs des onglets d'itinéraires (`SequenceLib::countByStructure()`) : un entier par statut, 0 compris. Un
 * SUM() sur aucune ligne vaut NULL, que la garde `=== 0` de `SequenceUi::getTabs()` laisserait passer et que
 * `\main\DesignUi::getCounter()` refuse.
 *
 * Décor : les itinéraires de F1 retirés, puis un itinéraire actif et un archivé posés par `createSequence()`, dans la
 * transaction de la méthode, que le `tearDown()` rend.
 *
 * Lancement : dev/test package=sequence file=SequenceCount
 */
class SequenceCountTest extends \series\SeriesFixtureTest {

	private function deleteSequences(): void {

		Sequence::model()
			->whereStructure($this->eStructure)
			->delete();

	}

	public function testWithoutSequence(): void {

		$this->deleteSequences();

		$this->assertEquals([Sequence::ACTIVE => 0, Sequence::CLOSED => 0], SequenceLib::countByStructure($this->eStructure), 'une structure sans itinéraire compte 0 à chaque statut, en entier');

	}

	public function testWithSequences(): void {

		$this->deleteSequences();

		$this->createSequence(1, 'Itinéraire actif');
		$eSequenceClosed = $this->createSequence(1, 'Itinéraire archivé');

		Sequence::model()->update($eSequenceClosed, ['status' => Sequence::CLOSED]);

		$this->assertEquals([Sequence::ACTIVE => 1, Sequence::CLOSED => 1], SequenceLib::countByStructure($this->eStructure), 'un itinéraire actif et un archivé comptent 1 chacun, en entier');

	}

}
?>
