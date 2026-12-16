<?php
namespace proof;

/**
 * Un montant tapé se lit comme le début d'un montant, dans les deux signes, et de la même façon dans les
 * cinq recherches qui le comprennent (`ProofLib::getAmountSearchSql()`) : les opérations bancaires, les
 * lignes de caisse et les écritures proposées à un justificatif, les justificatifs proposés à une ligne,
 * et les factures reçues de la vue « Achats ».
 *
 * Le montant du décor, 6 417,38, n'est porté par aucun libellé : seul le montant peut le trouver.
 *
 * Lancement : dev/test package=proof file=SearchAmount
 */
class SearchAmountTest extends ProofFixtureTest {

	const AMOUNT = 6417.38;
	const AMOUNT_OPPOSITE = -6417.12;
	const AMOUNT_NEIGHBOUR = 6418.0;

	/** Ce que chaque forme tapée doit trouver du montant du décor. */
	const FOUND = [
		'6417' => 'la partie entière',
		'6417,3' => 'une décimale après la virgule',
		'6417.3' => 'une décimale après le point',
		'6417,38' => 'le montant exact',
		'-6417' => 'la partie entière avec un signe',
	];

	public function testTheSearchReadsTheStartOfAnAmount(): void {

		$this->assertEquals([6417.0, 6417.99], $this->getBounds('6417'), 'la partie entière couvre ses cent centimes');
		$this->assertEquals([6417.3, 6417.39], $this->getBounds('6417,3'), 'une décimale couvre ses dix centimes');
		$this->assertEquals([6417.38, 6417.38], $this->getBounds('6417.38'), 'deux décimales désignent un montant');
		$this->assertEquals([6417.38, 6417.38], $this->getBounds('-6 417,38'), 'le signe et les espaces ne comptent pas');
		$this->assertEquals([NULL, NULL], $this->getBounds('6417,385'), 'trois décimales ne sont pas un montant');
		$this->assertEquals([NULL, NULL], $this->getBounds(str_repeat('9', 400)), 'un nombre qu\'aucun flottant ne tient n\'est pas un montant');

	}

	public function testABankOperationIsFound(): void {

		$eProof = $this->depositOk();
		$date = $this->getFinancialYear()['startDate'];

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -self::AMOUNT, 'Fourniture de semences', $date);
		$eCashflowOpposite = $this->createBankCashflow(\bank\Cashflow::CREDIT, -self::AMOUNT_OPPOSITE, 'Remboursement de semences', $date);
		$eCashflowNeighbour = $this->createBankCashflow(\bank\Cashflow::DEBIT, -self::AMOUNT_NEIGHBOUR, 'Fourniture de plants', $date);

		$this->assertAmountSearch(
			fn(string $query) => CashflowLib::getCandidates($eProof, ProofLib::getSearch($query))->getIds(),
			$eCashflow['id'], $eCashflowOpposite['id'], $eCashflowNeighbour['id'],
			'l\'opération bancaire'
		);

	}

	public function testACashLineIsFound(): void {

		$eProof = $this->depositOk();
		$eRegister = $this->createRegisterOpen(10000.0);

		$eCash = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, self::AMOUNT, 'Fourniture de semences');
		$eCashNeighbour = $this->createCashForProof($eRegister, \cash\Cash::BUY_MANUAL, self::AMOUNT_NEIGHBOUR, 'Fourniture de plants');

		// Une ligne de caisse est toujours positive : le signe opposé ne se cherche que tapé
		$this->assertAmountSearch(
			fn(string $query) => CashLib::getCandidates($eProof, ProofLib::getSearch($query))->getIds(),
			$eCash['id'], NULL, $eCashNeighbour['id'],
			'la ligne de caisse'
		);

	}

	public function testAnOperationGroupIsFound(): void {

		$eProof = $this->depositOk();
		$date = $this->getFinancialYear()['startDate'];

		$hash = $this->createOperationGroup(self::AMOUNT, 'Fourniture de semences', $date);
		$hashNeighbour = $this->createOperationGroup(self::AMOUNT_NEIGHBOUR, 'Fourniture de plants', $date);

		// Le montant d'un groupe est la somme de ses débits, toujours positive
		$this->assertAmountSearch(
			fn(string $query) => OperationLib::getCandidates($eProof, ProofLib::getSearch($query))->getKeys(),
			$hash, NULL, $hashNeighbour,
			'le groupe d\'écritures'
		);

	}

	public function testAProofIsFound(): void {

		$eProof = $this->depositWithAmount(self::AMOUNT);
		$eProofOpposite = $this->depositWithAmount(self::AMOUNT_OPPOSITE);
		$eProofNeighbour = $this->depositWithAmount(self::AMOUNT_NEIGHBOUR);

		$this->assertAmountSearch(
			fn(string $query) => ProofLib::getAttachable(new \Sql('FALSE', 'bool'), ProofLib::getSearch($query))->getIds(),
			$eProof['id'], $eProofOpposite['id'], $eProofNeighbour['id'],
			'le justificatif'
		);

	}

	public function testAReceivedInvoicingIsFound(): void {

		$eInvoicing = $this->createInvoicingWithAmount(self::AMOUNT, 'zqsearchamount000001');
		$eInvoicingOpposite = $this->createInvoicingWithAmount(self::AMOUNT_OPPOSITE, 'zqsearchamount000002');
		$eInvoicingNeighbour = $this->createInvoicingWithAmount(self::AMOUNT_NEIGHBOUR, 'zqsearchamount000003');

		$this->assertAmountSearch(
			fn(string $query) => array_map(
				fn(\invoicing\Invoicing $e) => $e['id'],
				array_filter(ProofLib::getPurchases(ProofLib::getSearch($query), 0, 100), fn($e) => $e instanceof \invoicing\Invoicing)
			),
			$eInvoicing['id'], $eInvoicingOpposite['id'], $eInvoicingNeighbour['id'],
			'la facture reçue'
		);

	}

	/**
	 * `$find` rend les clés trouvées pour une recherche. `$opposite` porte le signe contraire du montant
	 * cherché, NULL là où la cible n'a qu'un signe.
	 */
	private function assertAmountSearch(\Closure $find, int|string $found, int|string|null $opposite, int|string $neighbour, string $what): void {

		foreach(self::FOUND as $query => $label) {
			$this->assertTrue(in_array($found, $find($query), TRUE), $what.' trouvée par '.$label.' (« '.$query.' »)');
		}

		$keys = $find('6417');

		if($opposite !== NULL) {
			$this->assertTrue(in_array($opposite, $keys, TRUE), $what.' de l\'autre signe trouvée par la partie entière');
		}

		$this->assertFalse(in_array($neighbour, $keys, TRUE), $what.' de l\'euro suivant n\'est pas trouvée par la partie entière');
		$this->assertFalse(in_array($found, $find('6417,4'), TRUE), $what.' n\'est pas trouvée par une autre dizaine de centimes');
		$this->assertFalse(in_array($found, $find('6417,37'), TRUE), $what.' n\'est pas trouvée par le centime d\'à côté');

	}

	private function getBounds(string $query): array {

		$search = ProofLib::getSearch($query);

		return [$search->get('amountMin'), $search->get('amountMax')];

	}

	private function depositWithAmount(float $amount): Proof {

		$eProof = $this->depositOk(name: 'semences.pdf');
		$eProof['amount'] = $amount;

		ProofLib::update($eProof, ['amount']); // Sans build() : la lecture écrit ainsi le montant relevé (ReadLib::write()), seul compte ici le montant posé.

		return $eProof;

	}

	/**
	 * `$hash` est unique par facture, sans désigner aucun groupe d'écritures. Le numéro tiré au hasard par
	 * le décor pourrait contenir le montant cherché : il passe en lettres.
	 */
	private function createInvoicingWithAmount(float $amount, string $hash): \invoicing\Invoicing {

		$eInvoicing = $this->createInvoicingReceived($hash, $amount);
		$eInvoicing['number'] = 'AI-'.strtr((string)$eInvoicing['partnerId'], '0123456789', 'ABCDEFGHIJ');

		\invoicing\InvoicingLib::update($eInvoicing, ['number']); // Sans build() : le numéro d'une facture reçue vient de la plateforme agréée, aucun formulaire ne le saisit ; seul compte ici qu'il ne contienne pas le montant cherché.

		return $eInvoicing;

	}

}
?>
