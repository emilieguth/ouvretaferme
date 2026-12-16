<?php
namespace financialYear;

/**
 * Le calcul de l'ouverture : OpeningLib::summarizeOpening().
 *
 * Ce que le test protège tient en une phrase : le report des soldes et le résultat ne s'équilibrent
 * qu'**ensemble**. Pris seul, le report présente un débit et un crédit qui diffèrent exactement du
 * résultat de l'exercice. C'est normal, et c'est pour ça que l'écran affichait un déséquilibre sans
 * jamais l'expliquer. Un contrôle qui vérifierait l'équilibre du seul report serait donc faux, et
 * refuserait toutes les ouvertures d'exercice bénéficiaire ou déficitaire.
 *
 * Fonction pure, aucune requête : le test tourne entièrement en mémoire.
 *
 * Lancement : dev/test package=financialYear file=OpeningSummary
 */
class OpeningSummaryTest extends \Test {

	/** Une ligne comme getForOpening() la rend : le compte y est, le résumé compte les comptes distincts. */
	private function operation(string $type, float $amount, string $accountNumber, string $accountLabel): \journal\Operation {

		return new \journal\Operation([
			'type' => $type,
			'amount' => $amount,
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
		]);

	}

	/**
	 * Le report des soldes de bilan. La différence entre débit et crédit vaut le résultat de
	 * l'exercice, puisque les comptes de charges et de produits ne sont pas repris.
	 */
	private function retained(float $debit, float $credit): \Collection {

		return new \Collection([
			$this->operation(\journal\Operation::DEBIT, $debit, '41100000', 'Clients'),
			$this->operation(\journal\Operation::CREDIT, $credit, '10100000', 'Capital'),
		]);

	}

	/**
	 * Les trois écritures du résultat, dans la forme que produit getResultOperation() : le résultat
	 * lui-même, puis son affectation en deux lignes.
	 */
	private function result(float $result): \Collection {

		if($result === 0.0) {
			return new \Collection();
		}

		// Bénéfice : le résultat est au crédit. Perte : au débit.
		$type = $result > 0 ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;
		$opposite = $result > 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;
		$amount = abs($result);

		return new \Collection([
			$this->operation($type, $amount, '12000000', 'Résultat de l\'exercice'),
			$this->operation($opposite, $amount, '12000000', 'Résultat de l\'exercice'),
			$this->operation($type, $amount, '11000000', 'Report à nouveau'),
		]);

	}

	/** Le cas réel relevé sur la structure 7 : une perte de 18 113,11 €. */
	public function testRealCase(): void {

		$summary = OpeningLib::summarizeOpening(
			$this->retained(273960.98, 292074.09),
			$this->result(-18113.11)
		);

		$this->assertEquals(273960.98, $summary['retained']['debit'], 'débit du report');
		$this->assertEquals(292074.09, $summary['retained']['credit'], 'crédit du report');
		$this->assertEquals(2, $summary['retained']['accounts'], 'deux comptes reportés');
		$this->assertEquals(2, $summary['result']['accounts'], 'le résultat et son affectation, sur deux comptes');

		$this->assertEquals(310187.20, $summary['debit'], 'débit total');
		$this->assertEquals(310187.20, $summary['credit'], 'crédit total');
		$this->assertEquals(0.0, $summary['gap'], 'aucun écart');
		$this->assertTrue($summary['isBalanced'], 'le bilan d\'ouverture s\'équilibre');

	}

	/**
	 * Le cœur du sujet : le report seul est déséquilibré, de la valeur exacte du résultat, et
	 * l'ensemble s'équilibre. Vérifié sur un bénéfice comme sur une perte.
	 */
	public function testBalancesTogetherNotSeparately(): void {

		foreach([18113.11, -18113.11, 1.0, -1.0, 250000.0] as $result) {

			// Un report dont l'écart vaut le résultat : crédit excédentaire si perte
			$cRetained = $this->retained(100000.0, 100000.0 + $result * -1);

			$summary = OpeningLib::summarizeOpening($cRetained, $this->result($result));

			$ecartReport = round($summary['retained']['debit'] - $summary['retained']['credit'], 2);

			$this->assertEquals($result, $ecartReport, 'résultat '.$result.' : le report seul est déséquilibré du résultat');
			$this->assertTrue($summary['isBalanced'], 'résultat '.$result.' : l\'ensemble s\'équilibre');
			$this->assertEquals(0.0, $summary['gap'], 'résultat '.$result.' : écart nul');

		}

	}

	/** Un résultat nul ne produit aucune écriture, et le report s'équilibre alors tout seul. */
	public function testZeroResult(): void {

		$summary = OpeningLib::summarizeOpening($this->retained(50000.0, 50000.0), $this->result(0.0));

		$this->assertEquals(0, $summary['result']['count'], 'aucune écriture de résultat');
		$this->assertTrue($summary['isBalanced'], 'le report s\'équilibre seul');

	}

	/** Deux collections vides ne cassent rien et s'équilibrent à zéro. */
	public function testEmpty(): void {

		$summary = OpeningLib::summarizeOpening(new \Collection(), new \Collection());

		$this->assertEquals(0.0, $summary['debit'], 'débit nul');
		$this->assertEquals(0.0, $summary['credit'], 'crédit nul');
		$this->assertEquals(0, $summary['retained']['count'], 'aucun report');
		$this->assertTrue($summary['isBalanced'], 'équilibré');

	}

	/**
	 * Un vrai déséquilibre doit être vu. Sans ça le contrôle ne contrôle rien : c'est le seul cas
	 * où l'écran doit refuser d'annoncer un total.
	 */
	public function testDetectsRealImbalance(): void {

		$summary = OpeningLib::summarizeOpening($this->retained(100000.0, 100042.00), $this->result(0.0));

		$this->assertFalse($summary['isBalanced'], 'déséquilibre détecté');
		$this->assertEquals(-42.0, $summary['gap'], 'écart de 42 €');

	}

	/**
	 * Les montants sont des flottants, et additionner des centimes laisse un résidu binaire.
	 *
	 * Attention à ce que ce test prouve exactement. L'équilibre, lui, ne peut pas se tromper : deux
	 * totaux arrondis au centime sont soit identiques au bit près, soit distants d'au moins un
	 * centime. Ce qui se dégrade sans arrondi, ce sont les montants **affichés** : un total de
	 * 0,30 € qui sort en 0,30000000000000004, et un écart de 0,20 € qui sort en 0,19999999999999998.
	 * C'est donc sur eux que porte la vérification.
	 */
	public function testFloatResidue(): void {

		$cRetained = new \Collection([
			$this->operation(\journal\Operation::DEBIT, 0.1, '41100000', 'Clients'),
			$this->operation(\journal\Operation::DEBIT, 0.1, '41100000', 'Clients'),
			$this->operation(\journal\Operation::DEBIT, 0.1, '41100000', 'Clients'),
			$this->operation(\journal\Operation::CREDIT, 0.1, '10100000', 'Capital'),
		]);

		$summary = OpeningLib::summarizeOpening($cRetained, new \Collection());

		$this->assertEquals(0.3, $summary['retained']['debit'], '0,10 x 3 fait exactement 0,30');
		$this->assertEquals(0.3, $summary['debit'], 'et le total aussi');
		$this->assertEquals(0.2, $summary['gap'], 'l\'écart affiché vaut exactement 0,20');

		// L'équilibre, lui, reste juste avec ou sans arrondi : c'est le montant affiché qui se dégrade
		$cBalanced = new \Collection([
			$this->operation(\journal\Operation::DEBIT, 0.1, '41100000', 'Clients'),
			$this->operation(\journal\Operation::DEBIT, 0.2, '41100000', 'Clients'),
			$this->operation(\journal\Operation::CREDIT, 0.3, '10100000', 'Capital'),
		]);

		$this->assertTrue(OpeningLib::summarizeOpening($cBalanced, new \Collection())['isBalanced'], '0,10 + 0,20 s\'équilibre avec 0,30');

	}

	/** Les décomptes servent l'épaisseur des piles et le libellé « N comptes de bilan ». */
	public function testCounts(): void {

		$summary = OpeningLib::summarizeOpening($this->retained(10.0, 10.0), $this->result(-5.0));

		$this->assertEquals(2, $summary['retained']['count'], 'deux écritures de report');
		$this->assertEquals(3, $summary['result']['count'], 'trois écritures de résultat');

	}

	/**
	 * Au livre des recettes, un achat ou une vente est admis sans contrepartie : le report ne
	 * s'équilibre donc pas, et n'a pas à le faire. Annoncer le déséquilibre enverrait l'utilisateur
	 * vérifier une balance qu'il ne peut pas corriger, l'écran de saisie ne permettant même pas
	 * d'ajouter la jambe manquante. Mesuré : 18 exercices sur 85 étaient concernés.
	 *
	 * summarizeOpening() reste inchangé — il calcule, il ne juge pas. C'est le verdict affiché qui
	 * change, et il doit suivre exactement le garde levé dans OpeningLib::open().
	 */
	public function testVerdictHidesGapInCashReceipts(): void {

		$eStructure = new \structure\Structure(['id' => 1, 'type' => \structure\Structure::PRODUCER]);
		\structure\Structure::setConnected($eStructure);

		$eFinancialYearPrevious = new FinancialYear([
			'id' => 1, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31',
			'accountingMode' => FinancialYear::CASH_RECEIPTS,
		]);

		// Un report volontairement déséquilibré de 918,09 €, comme celui d'une structure
		$summary = OpeningLib::summarizeOpening($this->retained(10000.0, 9081.91), new \Collection());
		$this->assertFalse($summary['isBalanced'], 'le calcul voit bien le déséquilibre');

		$verdict = fn(string $mode) => new FinancialYearUi()->openVerdict(
			new FinancialYear(['id' => 2, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'accountingMode' => $mode]),
			$eFinancialYearPrevious,
			$summary
		);

		// En comptabilité, le déséquilibre reste annoncé
		$this->assertDiffer($verdict(FinancialYear::ACCOUNTING), $verdict(FinancialYear::CASH_RECEIPTS), 'aucun verdict de déséquilibre au livre des recettes');

	}

}
?>
