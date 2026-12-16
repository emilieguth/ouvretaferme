<?php
namespace financialYear;

/**
 * Les points de registre du quatrième lot de la clôture : la réserve légale proposée à l'affectation
 * (article L232-10 du code de commerce), les capitaux propres comparés à la moitié du capital social
 * (articles L223-42 et L225-248 du code de commerce), et la part des autres produits qui porte une TVA.
 * Le décor F1 est une EARL dont l'exercice du jour ne porte aucune écriture : les écritures posées ici
 * sont les seules que les calculs voient, et la forme juridique se pose sur l'exercice quand le cas
 * demande une société commerciale.
 *
 * Les montants attendus sont calculés à la main depuis les articles, pas relus dans la sortie du code.
 *
 * Lancement : dev/test package=financialYear file=ClosingRegister4
 */
class ClosingRegister4Test extends \preaccounting\FecFixtureTest {

	/** L'assujettissement mémoïsé avant que setHasVat() le change, rendu en fin de cas. */
	private ?bool $hasVatSaved = NULL;

	public function tearDown(): void {

		if($this->hasVatSaved !== NULL) {
			\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVatSaved;
			$this->hasVatSaved = NULL;
		}

		parent::tearDown();

	}

	/**
	 * Un vingtième du bénéfice, diminué des pertes antérieures, tant que la réserve n'atteint pas le
	 * dixième du capital. Bénéfice de 10 000 € et capital de 50 000 €, dont le dixième fait 5 000 €.
	 */
	public function testLegalReserve(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = clone $this->getFinancialYear();
		$eFinancialYear['legalCategory'] = 5710;

		$legalReserveOf = fn(float $result) => ResultAllocationLib::getLegalReserve($eFinancialYear, $result);

		$this->assertEquals(['due' => 500.0, 'twentieth' => 500.0, 'capital' => 0.0, 'isFull' => FALSE], $legalReserveOf(10000.0), 'sans capital enregistré, 10 000 / 20 = 500 restent dus');

		$this->createOperations([
			['101', \journal\Operation::CREDIT, 50000.00, ['isOpening' => TRUE]],
		]);

		$this->assertEquals(['due' => 500.0, 'twentieth' => 500.0, 'capital' => 50000.0, 'isFull' => FALSE], $legalReserveOf(10000.0), '10 000 / 20 = 500, sous les 5 000 qui manquent');

		$this->createOperations([
			['109', \journal\Operation::DEBIT, 20000.00, ['isOpening' => TRUE]],
			['108', \journal\Operation::CREDIT, 3000.00, ['isOpening' => TRUE]],
		]);

		$this->assertEquals(50000.0, $legalReserveOf(10000.0)['capital'], 'le capital non appelé et le compte de l\'exploitant ne changent pas le capital');

		$this->createOperations([
			['119', \journal\Operation::DEBIT, 4000.00, ['isOpening' => TRUE]],
		]);

		$this->assertEquals(300.0, $legalReserveOf(10000.0)['due'], '(10 000 - 4 000) / 20 = 300');

		$this->createOperations([
			['1061', \journal\Operation::CREDIT, 4800.00, ['isOpening' => TRUE]],
		]);

		$this->assertEquals(200.0, $legalReserveOf(10000.0)['due'], 'il ne manque que 5 000 - 4 800 = 200 pour atteindre le dixième');

		$this->createOperations([
			['1061', \journal\Operation::CREDIT, 200.00, ['isOpening' => TRUE]],
		]);

		$this->assertEquals(['due' => 0.0, 'isFull' => TRUE], array_intersect_key($legalReserveOf(10000.0), ['due' => TRUE, 'isFull' => TRUE]), 'la réserve atteint 5 000, le dixième du capital');

		$this->assertEquals([], $legalReserveOf(0.0), 'résultat nul');
		$this->assertEquals([], $legalReserveOf(-1000.0), 'perte');

		$this->createOperations([
			['119', \journal\Operation::DEBIT, 8000.00, ['isOpening' => TRUE]],
		]);

		$this->assertEquals([], $legalReserveOf(10000.0), '12 000 de pertes antérieures absorbent le bénéfice de 10 000');

		foreach([5410, 5500, 5710] as $legalCategory) {
			$eFinancialYear['legalCategory'] = $legalCategory;
			$this->assertEquals(400.0, $legalReserveOf(20000.0)['twentieth'], $legalCategory.' est une société commerciale, (20 000 - 12 000) / 20 = 400');
		}

		foreach([6598, 6533, 6597, 1000] as $legalCategory) {
			$eFinancialYear['legalCategory'] = $legalCategory;
			$this->assertEquals([], $legalReserveOf(20000.0), $legalCategory.' n\'est pas une société commerciale');
		}

		$eFinancialYear['legalCategory'] = 5710;
		$eFinancialYear['accountingMode'] = FinancialYear::CASH_RECEIPTS;

		$this->assertEquals([], $legalReserveOf(20000.0), 'au livre des recettes, pas d\'affectation au bilan');

	}

	/**
	 * L'affectation du résultat passe ses écritures au premier jour avec un hash d'à-nouveau : la part
	 * qu'elle verse au 1061 ne compte pas dans la réserve déjà constituée, sinon enregistrer
	 * l'affectation ferait baisser ce qu'elle doit au moins y verser.
	 */
	public function testLegalReserveIgnoresTheAllocation(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = clone $this->getFinancialYear();
		$eFinancialYear['legalCategory'] = 5710;

		$this->createOperations([
			['101', \journal\Operation::CREDIT, 50000.00, ['isOpening' => TRUE]],
			['1061', \journal\Operation::CREDIT, 4800.00, ['hash' => \journal\JournalSetting::HASH_LETTER_ALLOCATION.\journal\JournalSetting::HASH_LETTER_RETAINED]],
		]);

		$this->assertEquals(500.0, ResultAllocationLib::getLegalReserve($eFinancialYear, 10000.0)['due'], 'l\'affectation au 1061 est ignorée, 10 000 / 20 = 500');

		// Contre-épreuve : la même somme posée par un à-nouveau est bien lue, ce qui prouve que seule
		// l'affectation est écartée.
		$this->createOperations([
			['1061', \journal\Operation::CREDIT, 4800.00, ['hash' => \journal\JournalSetting::HASH_LETTER_RETAINED]],
		]);

		$this->assertEquals(200.0, ResultAllocationLib::getLegalReserve($eFinancialYear, 10000.0)['due'], 'l\'à-nouveau au 1061 compte, 5 000 - 4 800 = 200');

	}

	/**
	 * Un premier exercice tenu dans le logiciel s'ouvre par un bilan d'ouverture saisi au journal de
	 * bilan, sans drapeau d'à-nouveau. Le résultat à affecter s'y lit au compte 12.
	 */
	public function testLegalReserveFirstFinancialYear(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eJournalCode = \journal\JournalCodeLib::getForBilan()->first();

		if($this->assertTrue($eJournalCode !== NULL, 'le décor porte un journal de bilan') === FALSE) {
			return;
		}

		$eFinancialYear = clone $this->getFinancialYear();
		$eFinancialYear['legalCategory'] = 5710;

		$this->createOperations([
			['101', \journal\Operation::CREDIT, 50000.00, ['journalCode' => $eJournalCode]],
			['1061', \journal\Operation::CREDIT, 4800.00, ['journalCode' => $eJournalCode]],
			['120', \journal\Operation::CREDIT, 10000.00, ['journalCode' => $eJournalCode]],
		]);

		$result = \journal\OperationLib::getOpeningResultValue($eFinancialYear);

		$this->assertEquals(10000.0, $result, 'le bénéfice de l\'exercice précédent, au 120');
		$this->assertEquals(['due' => 200.0, 'twentieth' => 500.0, 'capital' => 50000.0, 'isFull' => FALSE], ResultAllocationLib::getLegalReserve($eFinancialYear, $result), 'min(10 000 / 20, 5 000 - 4 800) = 200');

	}

	/**
	 * Les capitaux propres se comparent à la moitié du capital social, résultat de l'exercice compris,
	 * dans les seules sociétés commerciales tenues au bilan. Capital de 10 000 €, dont la moitié fait
	 * 5 000 €.
	 */
	public function testEquityHalfCapital(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setLegalCategory(5710);

		$this->assertEquityHalfCapital(NULL, 'aucun capital enregistré');

		$this->createOperations([
			['101', \journal\Operation::CREDIT, 10000.00, ['isOpening' => TRUE]],
			['119', \journal\Operation::DEBIT, 5000.00, ['isOpening' => TRUE]],
		]);

		$this->assertEquityHalfCapital(ClosingLib::STATUS_OK, '10 000 - 5 000 = 5 000, la moitié tout juste');

		$this->createOperations([
			['6061', \journal\Operation::DEBIT, 0.01],
		]);

		$this->assertEquityHalfCapital(ClosingLib::STATUS_WATCH, 'une perte de l\'exercice de 0,01 fait passer les capitaux propres à 4 999,99');

		$this->createOperations([
			['6061', \journal\Operation::DEBIT, 20000.00],
		]);

		$this->assertEquityHalfCapital(ClosingLib::STATUS_WATCH, 'capitaux propres négatifs');

		$this->setLegalCategory(6598);

		$this->assertEquityHalfCapital(NULL, 'une EARL n\'est pas concernée');

	}

	/**
	 * Une structure redevable à l'engagement voit à part ce qui porte une TVA dans ses autres produits.
	 * Le taux de l'écriture décide, pas sa règle de TVA.
	 */
	public function testOtherResultVatSplit(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createOperations([
			['758', \journal\Operation::CREDIT, 1000.00, ['vatRate' => 20.0]],
			['44571', \journal\Operation::CREDIT, 200.00],
			['7588', \journal\Operation::CREDIT, 300.00],
			['7588', \journal\Operation::CREDIT, 50.00, ['vatRule' => \journal\Operation::VAT_STD_COLLECTED]],
		]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[, $checks] = $this->getChecks();

			$isVatSplit = ($accountingMode === FinancialYear::ACCOUNTING and $hasVat);

			$accounts = [];

			foreach($checks['otherResult']['cOperationAccount'] as $eOperation) {
				$accounts[$eOperation['accountLabel']] = [$eOperation['operations'], $eOperation['operationsWithVat'], $eOperation['totalWithVat'], $eOperation['operationsWithoutVat'], $eOperation['totalWithoutVat']];
			}

			$this->assertEquals(
				[$isVatSplit, ['75800000' => [1, 1, -1000.0, 0, 0.0], '75880000' => [2, 0, 0.0, 2, -350.0]]],
				[$checks['otherResult']['isVatSplit'], $accounts],
				$label.' : le 758 taxé à 20 %, le 7588 sans taux, règle de TVA comprise'
			);

		});

	}

	/**
	 * Un taux posé sur une écriture sans changer son montant déplace la ligne d'une colonne à l'autre,
	 * et la coche tombe. Sans écriture taxée, la signature reste celle d'avant le lot.
	 */
	public function testOtherResultSignatureVat(): void {

		$checkOf = fn(float $totalWithVat) => [
			'key' => 'otherResult',
			'isVatSplit' => TRUE,
			'cOperationAccount' => new \Collection([
				new \journal\Operation(['total' => -1000.0, 'totalWithVat' => $totalWithVat]),
				new \journal\Operation(['total' => -300.0, 'totalWithVat' => 0.0]),
			]),
		];

		$this->assertEquals(['total' => -1300, 'lines' => 2], ClosingLib::getCheckSignature($checkOf(0.0)), 'sans écriture taxée, la signature n\'a pas de clé de TVA');
		$this->assertEquals(['total' => -1300, 'lines' => 2, 'vat' => -1000], ClosingLib::getCheckSignature($checkOf(-1000.0)), 'le 758 taxé');
		$this->assertTrue(ClosingLib::hasSignatureChanged(ClosingLib::getCheckSignature($checkOf(0.0)), ClosingLib::getCheckSignature($checkOf(-1000.0))), 'un taux posé au même montant rouvre le point');

	}

	/** Le point des capitaux propres dans les quatre régimes : calculé à l'engagement, absent au livre des recettes. */
	private function assertEquityHalfCapital(?string $status, string $message): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($status, $message) {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[, $checks] = $this->getChecks();

			$expected = ($accountingMode === FinancialYear::ACCOUNTING) ? $status : NULL;

			$this->assertEquals($expected, $checks['equityHalfCapital']['status'] ?? NULL, $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').' : '.$message);

		});

	}

	private function getChecks(): array {

		$eFinancialYear = $this->getFinancialYear();

		$eStructure = $this->getStructureAccounting();
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$data = ClosingLib::getChecksData($eStructure, $eFinancialYear);
		$checks = [];

		foreach(ClosingLib::getChecks($eStructure, $eFinancialYear, $data) as $check) {
			$checks[$check['key']] = $check;
		}

		return [$data, $checks];

	}

	/**
	 * Une écriture par ligne, au premier jour de l'exercice, sur un compte ouvert au besoin : une OD par
	 * défaut, ou au journal donné. Les options posent un à-nouveau, un hash d'une autre lettre, un taux
	 * ou une règle de TVA.
	 */
	private function createOperations(array $lines): void {

		$eFinancialYear = $this->getFinancialYear();

		foreach($lines as $line) {

			[$class, $type, $amount] = $line;
			$options = ($line[3] ?? []) + [
				'isOpening' => FALSE,
				'hash' => \journal\JournalSetting::HASH_LETTER_WRITE,
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
				'vatRate' => 0,
				'vatRule' => NULL,
			];

			$this->openAccount($class, 'Compte '.$class.' du décor');

			$eOperation = \journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => $options['journalCode']['id'],
				'hash' => \journal\OperationLib::generateHash($options['hash']),
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'thirdParty' => NULL,
				'date' => $eFinancialYear['startDate'],
				'paymentDate' => NULL,
				'description' => 'TEST '.$class,
				'document' => 'TEST-'.$class,
				'amount' => $amount,
				'type' => $type,
				'vatRate' => $options['vatRate'],
				'vatRule' => $options['vatRule'],
			]);

			// Écrit hors build() : un à-nouveau naît de l'ouverture de l'exercice, que le décor ne rejoue
			// pas. Seul le drapeau distingue l'ouverture du mouvement.
			if($options['isOpening']) {
				\journal\Operation::model()->update($eOperation, ['isOpening' => TRUE]);
			}

		}

	}

	/** La forme juridique de l'exercice du jour, écrite en base et relue par le cache des exercices. */
	private function setLegalCategory(int $legalCategory): void {

		// Écrit hors build() : la forme se recopie de la structure à l'ouverture de l'exercice, et le décor
		// parcourt plusieurs formes sur le même exercice.
		FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['legalCategory' => $legalCategory]);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Écrit hors build() : il n'y vérifierait que la présence de la valeur (Configuration::properties(),
		// étape `required`), que le test pose toujours.
		$this->hasVatSaved ??= \structure\Structure::getConnected()->conf()['hasVat'];

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
