<?php
namespace cash;

/**
 * `CashLib::compareReverseOrder()` range en PHP les lignes que « Importer et valider » n'a pas encore écrites,
 * comme `CashLib::getReverseOrder()` range en base celles du brouillard : sans quoi le solde annoncé avant
 * l'import ne serait pas celui que le serveur relit après. Les mêmes brouillons, relus dans l'ordre de la
 * base, doivent sortir dans le même ordre une fois triés par la fonction PHP, sur un cahier groupé par
 * transaction (Stripe ou SumUp) comme sur un autre.
 *
 * F1 n'a aucun cahier : chaque test pose le sien dans la transaction de la méthode.
 *
 * Lancement : dev/test package=cash file=ReverseOrderMirror
 */
class ReverseOrderMirrorTest extends \account\AccountingTest {

	public function testGroupedOrderIsMirrored(): void {

		$eRegister = $this->createRegister();
		$eRegister['paymentMethod'] = \payment\MethodLib::getByFqn(\structure\Structure::getConnected(), \payment\MethodLib::ONLINE_CARD);

		$this->assertTrue(CashLib::groupByTransaction($eRegister), 'le décor : un cahier carte en ligne se range par transaction');

		$this->assertMirrored($eRegister, TRUE);

	}

	public function testUngroupedOrderIsMirrored(): void {

		$eRegister = $this->createRegister();

		$this->assertFalse(CashLib::groupByTransaction($eRegister), 'le décor : un cahier d\'espèces ne se range pas par transaction');

		$this->assertMirrored($eRegister, FALSE);

	}

	/**
	 * Des brouillons qui croisent tous les critères le même jour, écrits dans un ordre qui n'est pas le leur :
	 * avec et sans transaction, entrée et sortie, avec et sans mouvement bancaire. Une ligne la veille, écrite en
	 * dernier, vérifie que la date passe avant tout.
	 */
	private function assertMirrored(Register $eRegister, bool $grouped): void {

		$date = '2026-10-15';

		foreach([
			[$date, Cash::DEBIT, 5, TRUE],
			[$date, Cash::CREDIT, NULL, FALSE],
			[$date, Cash::DEBIT, 3, FALSE],
			[$date, Cash::DEBIT, NULL, TRUE],
			[$date, Cash::CREDIT, 5, TRUE],
			[$date, Cash::DEBIT, NULL, FALSE],
			[$date, Cash::CREDIT, 3, FALSE],
			[$date, Cash::DEBIT, 5, FALSE],
			[$date, Cash::CREDIT, NULL, TRUE],
			['2026-10-14', Cash::DEBIT, 5, TRUE],
		] as [$day, $type, $transaction, $cashflow]) {
			$this->createDraft($eRegister, $day, $type, $transaction, $cashflow);
		}

		$cCash = CashLib::getDraftByRegisterUntil($eRegister, $date);
		$this->assertEquals(10, $cCash->count(), 'le décor : les dix brouillons sont relus');

		// getDraftByRegisterUntil() rend l'ordre d'affichage, celui de getOrder()
		$expected = array_reverse($cCash->getIds());

		$lines = [];

		foreach($cCash as $eCash) {
			$lines[] = CashLib::getOrderLine($eCash);
		}

		usort($lines, fn($line1, $line2) => CashLib::compareReverseOrder($grouped, $line1, $line2));

		$this->assertEquals($expected, array_map(fn($line) => $line['rank'][1], $lines), 'le tri PHP suit celui de la base');

	}

	/** Le cahier de DraftUntil, sans `build()` : seuls l'ordre et les brouillons comptent ici. */
	private function createRegister(): Register {

		$eRegister = new Register([
			'paymentMethod' => \payment\MethodLib::getByFqn(\structure\Structure::getConnected(), \payment\MethodLib::CASH),
			'color' => '#2E7D32',
			'balance' => 200.0,
			'hasAccounts' => FALSE
		]);

		RegisterLib::create($eRegister);

		return $eRegister;

	}

	/**
	 * Une ligne posée directement, sans `CashLib::create()` : il demanderait un compte et refuserait une transaction
	 * d'un cahier non relié, alors que seul le rang est lu ici. La transaction et le mouvement bancaire ne sont que
	 * des identifiants, `getReverseOrder()` n'en lit rien d'autre.
	 */
	private function createDraft(Register $eRegister, string $date, string $type, ?int $transaction, bool $cashflow): void {

		$eCash = new Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => $type,
			'source' => Cash::OTHER,
			'amountIncludingVat' => 10.0,
			'description' => 'Opération Ai',
			'status' => Cash::DRAFT,
			'transaction' => $transaction === NULL ? new Transaction() : new Transaction(['id' => $transaction]),
			'cashflow' => $cashflow ? new \bank\Cashflow(['id' => 1]) : new \bank\Cashflow(),
		]);

		Cash::model()->insert($eCash);

	}

}
?>
