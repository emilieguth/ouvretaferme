<?php
namespace cash;

/**
 * Un mouvement bancaire écarté des suggestions du cahier s'importe-t-il encore depuis la banque ?
 *
 * « Ignorer » depuis les suggestions pose `bank\Cashflow.cashStatus = IGNORED`. L'écran des opérations
 * bancaires ne montre pas cet état et continue d'offrir « Importer dans un cahier de caisse ». Le geste
 * passait par `SuggestionLib::import()`, dont la lecture écarte les mouvements ignorés : elle ne trouvait
 * rien, rendait une ligne vide, et la page concluait sur un succès sans avoir rien écrit (une structure,
 * mouvement 143 de 64 €, ignoré le 23/09/2026 puis importé deux fois en vain le 24/09).
 *
 * Lancement : dev/test package=cash file=BankCashflowIgnoredImport
 */
class BankCashflowIgnoredImportTest extends RegisterFixtureTest {

	const AMOUNT = 64.00;

	protected function getMethod(): \payment\Method {

		return $this->once('method', fn() => $this->createMethod());

	}

	private function getCashflowRead(int $cashflowId): \bank\Cashflow {

		return \bank\Cashflow::model()
			->select(['cashStatus', 'reconciliationStatus'])
			->whereId($cashflowId)
			->get();

	}

	public function testIgnoredCashflowImportsFromBank(): void {

		$this->setAdminOnline();

		$eRegister = $this->createRegisterOpen();

		$eCashflow = $this->createCashflow(\bank\Cashflow::CREDIT, self::AMOUNT, 'Rem chq du cas ignoré');

		SuggestionLib::ignore(Cash::BANK_CASHFLOW, $eCashflow['id']);

		$this->assertEquals(\bank\Cashflow::IGNORED, $this->getCashflowRead($eCashflow['id'])['cashStatus'], 'le mouvement est écarté des suggestions');

		$eCash = SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id'], self::AMOUNT);

		$this->assertTrue($eCash->notEmpty(), 'l\'import depuis la banque écrit une ligne de caisse');

		$eCashRead = Cash::model()
			->select(['register', 'source', 'type', 'amountIncludingVat'])
			->whereCashflow($eCashflow)
			->get();

		$this->assertEquals($eRegister['id'], $eCashRead['register']['id'], 'la ligne est dans le cahier choisi');
		$this->assertEquals(Cash::DEBIT, $eCashRead['type'], 'une remise en banque sort du cahier');
		$this->assertEquals(self::AMOUNT, $eCashRead['amountIncludingVat'], 'le montant saisi est repris');

		$eCashflowRead = $this->getCashflowRead($eCashflow['id']);

		$this->assertEquals(\bank\Cashflow::WAITING, $eCashflowRead['cashStatus'], 'l\'import lève l\'écart posé depuis les suggestions');
		$this->assertEquals(\bank\Cashflow::TOTAL, $eCashflowRead['reconciliationStatus'], 'le mouvement est rapproché de sa ligne de caisse');

	}

	/**
	 * Le contrôle reliait le cas du crédit et celui du débit par un `and` : un mouvement ne pouvant être
	 * les deux, aucun montant n'était jamais refusé. Un débit porte un montant négatif en base, d'où le
	 * second sens, qui se vérifie à part.
	 *
	 * @return array{0: bool, 1: Cash} le montant est-il refusé, et la ligne rendue
	 */
	private function importAmount(string $type, float $cashflowAmount, float $amount): array {

		$eRegister = $this->createRegisterOpen();

		$eCashflow = $this->createCashflow($type, $cashflowAmount, 'Mouvement du cas montant');

		$fw = new \FailWatch();

		$eCash = SuggestionLib::import($eRegister, Cash::BANK_CASHFLOW, $eCashflow['id'], $amount);

		return [$fw->has('Cash::amountTooMuch'), $eCash];

	}

	public function testAmountAboveCreditIsRefused(): void {

		$this->setAdminOnline();

		[$refused, $eCash] = $this->importAmount(\bank\Cashflow::CREDIT, self::AMOUNT, self::AMOUNT + 0.01);

		$this->assertTrue($refused, 'un montant au-delà du crédit à rapprocher est refusé');
		$this->assertTrue($eCash->empty(), 'rien n\'est écrit au cahier');

	}

	public function testAmountAboveDebitIsRefused(): void {

		$this->setAdminOnline();

		[$refused, $eCash] = $this->importAmount(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, self::AMOUNT + 0.01);

		$this->assertTrue($refused, 'un montant au-delà du débit à rapprocher est refusé');
		$this->assertTrue($eCash->empty(), 'rien n\'est écrit au cahier');

	}

	public function testAmountWithinIsAccepted(): void {

		$this->setAdminOnline();

		[$refused, $eCash] = $this->importAmount(\bank\Cashflow::CREDIT, self::AMOUNT, self::AMOUNT);

		$this->assertFalse($refused, 'le montant exact du crédit passe');
		$this->assertTrue($eCash->notEmpty(), 'la ligne de crédit est écrite');

		[$refused, $eCash] = $this->importAmount(\bank\Cashflow::DEBIT, -1 * self::AMOUNT, self::AMOUNT - 10);

		$this->assertFalse($refused, 'un montant partiel du débit passe');
		$this->assertTrue($eCash->notEmpty(), 'la ligne de débit est écrite');

	}

}
?>
