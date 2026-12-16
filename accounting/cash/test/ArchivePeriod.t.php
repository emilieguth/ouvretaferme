<?php
namespace cash;

/**
 * Une archive ne se produit que sur une période finie : produite avant sa fin, elle laisse hors de toute archive ce qui
 * s'enregistre ensuite sur la période (BOI-TVA-DECLA-30-10-30, § 220). Mesuré en dev le 15/10/2026, 3 archives de
 * caisse sur 12 avaient été produites avant la fin de leur période.
 *
 * Elle ne porte que les lignes validées (`CsvLib::getExport()`) : une période qui garde une ligne en brouillon se
 * refuse, sinon la ligne validée plus tard n'entrerait dans aucune archive.
 *
 * Lancement : dev/test package=cash file=ArchivePeriod
 */
class ArchivePeriodTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testPeriodNotOverIsRefused(): void {

		$this->setClock('2026-10-15 10:00:00');

		$this->assertEquals(TRUE, $this->build('2026-10-01', '2026-10-15')->has('Archive::to.notOver'), 'une période qui finit aujourd\'hui est refusée');
		$this->assertEquals(TRUE, $this->build('2026-01-01', '2026-12-31')->has('Archive::to.notOver'), 'une période qui finit après aujourd\'hui est refusée');

	}

	public function testPeriodOverIsAccepted(): void {

		$this->setClock('2026-10-15 10:00:00');

		$fw = $this->build('2026-09-01', '2026-10-14');

		$this->assertEquals(FALSE, $fw->has('Archive::to.notOver'), 'une période finie hier est acceptée');
		$this->assertEquals(FALSE, $fw->ko(), 'une période finie hier ne lève aucun refus');

	}

	public function testPeriodWithDraftIsRefused(): void {

		$date = CashUi::getFirstDate();
		$eRegister = $this->createRegisterOpen(100.0);

		$this->createCash($eRegister, $date, 50.0);

		$to = date('Y-m-d', strtotime($date.' + 10 days'));

		$this->assertEquals(TRUE, $this->build($date, $to)->has('Archive::to.draft'), 'une période qui garde une ligne en brouillon est refusée');

		CashLib::validateUntilDate($eRegister, $date);

		$this->assertEquals(FALSE, $this->build($date, $to)->has('Archive::to.draft'), 'la même période, la ligne validée, est acceptée');

	}

	private function createCash(Register $eRegister, string $date, float $amount): Cash {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => Cash::CREDIT,
			'source' => Cash::SELL_MANUAL,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]);

		CashLib::create($eCash); // Sans build() : il vérifierait le type selon la source et les montants, ici cohérents, et le test ne veut qu'une ligne en brouillon datée dans la période.

		return $eCash;

	}

	private function build(string $from, string $to): \FailWatch {

		$fw = new \FailWatch();

		new Archive()->build(ArchiveLib::getPropertiesCreate(), [
			'from' => $from,
			'to' => $to,
		]);

		return $fw;

	}

}
?>
