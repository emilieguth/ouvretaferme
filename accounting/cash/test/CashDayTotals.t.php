<?php
namespace cash;

/**
 * Les totaux du jour (`CashLib::getDayTotals()`), qui servent à faire le point avec le compte SumUp ou
 * Stripe : ils doivent donc compter toute la journée, jamais la seule part affichée.
 *
 * Le fil du cahier est paginé par 200 (`CashLib::getByRegister()`) : une journée peut tomber à cheval sur
 * deux pages. Le cas se reproduit sans poser 201 opérations, en ne passant qu'une ligne de la journée
 * comme page affichée.
 */
class CashDayTotalsTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testDayCutByPagination(): void {

		$date = CashUi::getFirstDate();
		$eRegister = $this->createRegisterOpen(100.0);

		$this->createCash($eRegister, $date, Cash::CREDIT, 50.0);
		$this->createCash($eRegister, $date, Cash::DEBIT, 20.0);
		$this->createCash($eRegister, $date, Cash::DEBIT, 0.01);

		$cCash = CashLib::getByRegister($eRegister)[Cash::DRAFT];

		$this->assertEquals(3, $cCash->count(), 'les trois opérations sont au brouillard, le même jour');

		$cCashDay = CashLib::getDayTotals($eRegister, $cCash->slice(0, 1), Cash::DRAFT);

		$this->assertEquals(50.0, $cCashDay[$date]['credit'], 'le crédit du jour compte les lignes hors de la page');
		$this->assertEquals(20.01, round($cCashDay[$date]['debit'], 2), 'le débit du jour compte les lignes hors de la page');
		$this->assertEquals(29.99, round($cCashDay[$date]['amount'], 2), 'le total signé du jour retranche le débit du crédit');

	}

	public function testDayWithoutDebit(): void {

		$date = CashUi::getFirstDate();
		$eRegister = $this->createRegisterOpen(100.0);

		$this->createCash($eRegister, $date, Cash::CREDIT, 12.5);

		$cCashDay = CashLib::getDayTotals($eRegister, CashLib::getByRegister($eRegister)[Cash::DRAFT], Cash::DRAFT);

		$this->assertEquals(0.0, $cCashDay[$date]['debit'], 'un jour sans débit rend 0 et non une clé absente');
		$this->assertEquals(12.5, $cCashDay[$date]['credit']);

	}

	/**
	 * Un jour à cheval sur la date validée s'affiche sous deux dates, une par état (`CashUi::getFlowList()`) : chacune
	 * porte le total de ses seules lignes, celles à valider sans les validées, et l'inverse. Les validées ont leur
	 * total depuis la refonte de la page (décidé le 2026-12-07).
	 */
	public function testEachStateHasItsOwnDayTotal(): void {

		$date = CashUi::getFirstDate();
		$eRegister = $this->createRegisterOpen(100.0);

		$this->createCash($eRegister, $date, Cash::DEBIT, 30.0);
		CashLib::validateUntilDate($eRegister, $date);

		$this->createCash($eRegister, $date, Cash::CREDIT, 7.0);

		$ccCash = CashLib::getByRegister($eRegister);

		$this->assertTrue($ccCash->offsetExists(Cash::VALID) and $ccCash->offsetExists(Cash::DRAFT), 'le même jour porte des opérations validées et une au brouillard');

		$cCashDay = CashLib::getDayTotals($eRegister, $ccCash[Cash::DRAFT], Cash::DRAFT);

		$this->assertEquals(0.0, $cCashDay[$date]['debit'], 'le débit validé du jour ne remonte pas au brouillard');
		$this->assertEquals(7.0, $cCashDay[$date]['credit'], 'ni le solde initial validé');

		$cCashDay = CashLib::getDayTotals($eRegister, $ccCash[Cash::VALID], Cash::VALID);

		$this->assertEquals(30.0, $cCashDay[$date]['debit'], 'le débit validé du jour a son total');
		$this->assertEquals(100.0, $cCashDay[$date]['credit'], 'le solde initial validé du jour, sans le crédit à valider');

	}

	private function createCash(Register $eRegister, string $date, string $type, float $amount): void {

		CashLib::create(new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => $type,
			'source' => match($type) {
				Cash::CREDIT => Cash::SELL_MANUAL,
				Cash::DEBIT => Cash::BUY_MANUAL,
			},
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]));

	}

}
