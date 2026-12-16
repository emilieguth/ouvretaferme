<?php
namespace structure;

/**
 * La case « J'accepte ces règles » d'un groupe se lit par le lecteur booléen du cadriciel : le cast
 * de PHP rendait vrai « false », « non » ou « 0.0 », et un POST forgé partageait une ferme sans
 * accepter les règles.
 *
 * Aucune écriture en base.
 *
 * Lancement : dev/test package=structure file=CheckCharter
 */
class CheckCharterTest extends \Test {

	public function testRefused(): void {

		foreach([[], ['charter' => ''], ['charter' => '0'], ['charter' => 'false'], ['charter' => 'non'], ['charter' => '0.0'], ['charter' => ['1']]] as $input) {
			$this->assertTrue($this->isRefused($input), 'la case est refusée pour '.json_encode($input));
		}

	}

	public function testAccepted(): void {

		$this->assertFalse($this->isRefused(['charter' => '1']), 'la case cochée est acceptée');

	}

	private function isRefused(array $input): bool {

		$fw = new \FailWatch();

		StructureLib::checkCharter($input);

		return $fw->has('Structure::charter.accepted');

	}

}
?>
