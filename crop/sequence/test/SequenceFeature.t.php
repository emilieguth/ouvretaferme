<?php
namespace sequence;

/**
 * `Feature::hasSequences` s'allume au premier itinéraire, créé ou dupliqué : le panneau de création d'une série
 * ne propose de partir d'un itinéraire qu'avec lui.
 *
 * Le drapeau est éteint au début de chaque cas, dans la transaction de la méthode : la structure du décor peut
 * déjà l'avoir.
 *
 * Lancement : dev/test package=sequence file=SequenceFeature
 */
class SequenceFeatureTest extends \series\SeriesFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SequenceModel();
	}

	public function setUp(): void {

		parent::setUp();

		\structure\FeatureLib::updateFeature($this->eStructure, 'hasSequences', FALSE);

	}

	private function hasSequences(): bool {

		\structure\FeatureLib::forget($this->eStructure);

		return $this->eStructure->conf(\structure\Feature::class)['hasSequences'];

	}

	public function testCreate(): void {

		$this->assertFalse($this->hasSequences());

		$this->createSequence();

		$this->assertTrue($this->hasSequences());

	}

	public function testDuplicate(): void {

		$eSequence = Sequence::model()
			->select(Sequence::getSelection())
			->whereId($this->createSequence()['id'])
			->get();

		\structure\FeatureLib::updateFeature($this->eStructure, 'hasSequences', FALSE);

		SequenceLib::duplicate($eSequence, [], ['name' => ['Copie du décor'], 'shift' => [0]]);

		$this->assertTrue($this->hasSequences());

	}

}
?>
