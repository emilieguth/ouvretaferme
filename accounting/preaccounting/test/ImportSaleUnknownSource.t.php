<?php
namespace preaccounting;

/**
 * L'écran d'import d'une source de ventes reçoit une adresse sans source, ou d'une source qu'il ne connaît
 * pas (`?month=` en est une, constatée en production le 07/12) : il renvoie à la synthèse, qui liste les
 * sources du mois, au lieu de lever. Une source connue s'affiche toujours.
 *
 * Lancement : dev/test package=preaccounting file=ImportSaleUnknownSource
 */
class ImportSaleUnknownSourceTest extends FecFixtureTest {

	public function testUnknownSourceGoesToSummary(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$month = \Clock::month();

		foreach([
			'sans source' => ['month' => $month],
			'd\'une source inconnue' => ['type' => 'bank', 'from' => $month.'-01'],
		] as $case => $input) {

			$data = new \stdClass();

			$this->assertEquals(\RedirectAction::class, $this->executePageAction('@/import/ventes', $input, 'GET', $data), 'une adresse '.$case.' renvoie à la synthèse');

		}

		$this->assertEquals(\ViewAction::class, $this->executePageAction('@/import/ventes', ['type' => 'sale', 'from' => $month.'-01'], 'GET'), 'une source connue s\'affiche');

	}

}
?>
