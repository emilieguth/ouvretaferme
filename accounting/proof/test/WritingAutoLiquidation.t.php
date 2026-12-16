<?php
namespace proof;

/**
 * La pièce autoliquidée (chantier pieces-justificatives, lot autoliquidation) : la facture d'un
 * fournisseur qui ne facture pas la TVA, que la structure doit à sa place.
 * - assujettie, la saisie propose une ligne en `VAT_AUTO_LIQUIDATION` au montant payé, qui tire à
 *   l'enregistrement la TVA déductible (445662) et la TVA due (4452) ;
 * - en franchise, la TVA s'ajoute à la charge et une ligne de 4452 de sens contraire la porte ;
 * - dans les deux cas, achat ou avoir, la contrepartie et le montant du groupe valent le montant payé ;
 * - l'écriture d'une structure en franchise se réenregistre telle quelle.
 *
 * Le montant payé est 180 €, la TVA due 36 € au taux normal : le tiers est neuf, aucun compte ne se
 * propose, et le taux est celui de la zone de la structure.
 *
 * Lancement : dev/test package=proof file=WritingAutoLiquidation
 */
class WritingAutoLiquidationTest extends ProofFixtureTest {

	const ACCOUNT_CHARGE = '606';
	const AMOUNT = 180.0;
	const VAT = 36.0;

	// Un tiers par pièce : deux du même nom sont refusés
	private int $proofs = 0;

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testTheFourCasesAreProposed(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach([TRUE, FALSE] as $hasVat) {

			$this->setStructureHasVat($hasVat);

			foreach([self::AMOUNT, -self::AMOUNT] as $amount) {

				$case = ($hasVat ? 'assujettie' : 'franchise').', '.(($amount > 0) ? 'achat' : 'avoir');
				[$type, $typeOpposite] = ($amount > 0) ? [\journal\Operation::DEBIT, \journal\Operation::CREDIT] : [\journal\Operation::CREDIT, \journal\Operation::DEBIT];

				$proofWriting = $this->prepareJournal($this->createAutoLiquidatedProof($amount));
				$cOperationCharge = $proofWriting['cOperationCharge'];

				$this->assertEquals(WritingLib::FULL, $proofWriting['fill'], $case.', la pièce se reprend en entier');

				if($hasVat) {

					$this->assertEquals(1, $cOperationCharge->count(), $case.', une seule ligne');

					$eOperation = $cOperationCharge->first();

					$this->assertEquals(\journal\Operation::VAT_AUTO_LIQUIDATION, $eOperation['vatRule'], $case.', en TVA autoliquidée');
					$this->assertEquals($type, $eOperation['type'], $case.', dans le sens de la pièce');
					$this->assertEquals(self::AMOUNT, $eOperation['amount'], $case.', au montant payé');
					$this->assertEquals(self::AMOUNT, $eOperation['amountIncludingVAT'], $case.', que la TVA due ne grossit pas');
					$this->assertEquals(20.0, (float)$eOperation['vatRate'], $case.', au taux normal');
					$this->assertEquals(self::VAT, $eOperation['vatAmount'], $case.', pour la TVA due');

				} else {

					$this->assertEquals(2, $cOperationCharge->count(), $case.', la charge et la TVA due');

					[$eOperationCharge, $eOperationVat] = array_values($cOperationCharge->getArrayCopy());

					$this->assertEquals($type, $eOperationCharge['type'], $case.', la charge dans le sens de la pièce');
					$this->assertEquals(self::AMOUNT + self::VAT, $eOperationCharge['amount'], $case.', la charge porte la TVA, qui ne se déduit pas');
					$this->assertEquals(self::AMOUNT + self::VAT, $eOperationCharge['amountIncludingVAT'], $case.', sans TVA à part');
					$this->assertEquals(0.0, (float)$eOperationCharge['vatAmount'], $case.', aucune TVA sur la charge');

					$this->assertEquals(\account\AccountLabelLib::pad(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS), $eOperationVat['accountLabel'], $case.', la TVA due au 4452');
					$this->assertEquals($typeOpposite, $eOperationVat['type'], $case.', en sens contraire');
					$this->assertEquals(self::VAT, $eOperationVat['amount'], $case.', pour la TVA due');
					$this->assertEquals(\journal\Operation::VAT_0, $eOperationVat['vatRule'], $case.', sans TVA');

				}

				$eOperationPayer = $proofWriting['cOperation']->first();

				$this->assertEquals($typeOpposite, $eOperationPayer['type'], $case.', la contrepartie en sens inverse');
				$this->assertEquals(self::AMOUNT, $eOperationPayer['amount'], $case.', pour le montant payé');

			}

		}

	}

	/** Une pièce qui ne dit pas l'autoliquidation garde sa reprise : la TVA lue à 0 % reste à 0 %. */
	public function testAProofWithoutTheMentionIsUnchanged(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setStructureHasVat(TRUE);

		$eProof = $this->createAutoLiquidatedProof(self::AMOUNT);
		ProofLib::update(new Proof(['id' => $eProof['id'], 'vatAutoLiquidation' => FALSE]), ['vatAutoLiquidation']);

		$cOperationCharge = $this->prepareJournal($eProof)['cOperationCharge'];

		$this->assertEquals(1, $cOperationCharge->count(), 'une ligne par taux lu');
		// Sans compte proposé, la ligne ne porte aucune règle de TVA
		$this->assertTrue(($cOperationCharge->first()['vatRule'] ?? NULL) !== \journal\Operation::VAT_AUTO_LIQUIDATION, 'sans autoliquidation');
		$this->assertEquals(0.0, (float)$cOperationCharge->first()['vatAmount'], 'et sans TVA');

	}

	/** Une pièce qui facture une TVA garde la reprise de sa TVA lue, même avec la mention. */
	public function testAProofWithAVatBilledIsNotAutoLiquidated(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setStructureHasVat(TRUE);

		$eProof = $this->createAutoLiquidatedProof(self::AMOUNT + self::VAT);
		ProofLib::update(new Proof(['id' => $eProof['id'], 'vatByRate' => [['rate' => 20, 'base' => self::AMOUNT, 'amount' => self::VAT]]]), ['vatByRate']);

		$cOperationCharge = $this->prepareJournal($eProof)['cOperationCharge'];

		$this->assertEquals(1, $cOperationCharge->count(), 'une ligne par taux lu');
		$this->assertTrue(($cOperationCharge->first()['vatRule'] ?? NULL) !== \journal\Operation::VAT_AUTO_LIQUIDATION, 'sans autoliquidation');
		$this->assertEquals(self::VAT, $cOperationCharge->first()['vatAmount'], 'avec la TVA lue');

	}

	/** Une vente qui porte la mention, la facture que la structure émet en K ou en AE, n'est pas autoliquidée. */
	public function testASaleIsNotAutoLiquidated(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach([TRUE, FALSE] as $hasVat) {

			$this->setStructureHasVat($hasVat);

			$case = $hasVat ? 'assujettie' : 'franchise';

			$eProof = $this->createAutoLiquidatedProof(self::AMOUNT);
			ProofLib::update(new Proof(['id' => $eProof['id'], 'direction' => Proof::OUT]), ['direction']);

			$cOperationCharge = $this->prepareJournal($eProof)['cOperationCharge'];

			$this->assertEquals(1, $cOperationCharge->count(), $case.' : une ligne par taux lu, sans ligne de TVA due');
			// Sans compte proposé, la ligne ne porte aucune règle de TVA
			$this->assertTrue(($cOperationCharge->first()['vatRule'] ?? NULL) !== \journal\Operation::VAT_AUTO_LIQUIDATION, $case.' : sans autoliquidation');

		}

	}

	/** La fiche annonce la TVA due au taux normal, au signe de la pièce, et rien pour une pièce qui n'est pas autoliquidée. */
	public function testTheDueVatIsAnnounced(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		foreach([[self::AMOUNT, self::VAT], [-self::AMOUNT, -self::VAT]] as [$amount, $vat]) {

			$eProof = WritingLib::getProof($this->createAutoLiquidatedProof($amount)['id']);

			$this->assertEquals(['rate' => 20.0, 'amount' => $vat], WritingLib::getAutoLiquidationDue($eProof), 'la TVA due de '.$amount.' €');

			$eProofWithoutAmount = clone $eProof;
			$eProofWithoutAmount['amount'] = NULL;

			$this->assertEquals(NULL, WritingLib::getAutoLiquidationDue($eProofWithoutAmount), 'rien pour une pièce sans montant');

			$eProof['direction'] = Proof::OUT;

			$this->assertEquals(NULL, WritingLib::getAutoLiquidationDue($eProof), 'rien pour une vente');

		}

	}

	public function testTheFourCasesAreWritten(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eThirdPartyEmployee = $this->createThirdPartyByName('Salarié du décor autoliquidé');

		foreach([TRUE, FALSE] as $hasVat) {

			$this->setStructureHasVat($hasVat);

			foreach([self::AMOUNT, -self::AMOUNT] as $amount) {

				$case = ($hasVat ? 'assujettie' : 'franchise').', '.(($amount > 0) ? 'achat' : 'avoir');

				$eProof = $this->createAutoLiquidatedProof($amount);
				$action = $this->runPage('doCreate', 'POST', $this->getCreateInput($eProof, $hasVat, $eThirdPartyEmployee));

				$this->assertTrue($action instanceof \RedirectAction, $case.', l\'écriture s\'enregistre');

				$hash = Operation::model()
					->select(['hash'])
					->whereProof($eProof)
					->get()['hash'];

				$lines = $this->getLines($hash);

				[$charge, $payer] = ($amount > 0) ? ['D', 'C'] : ['C', 'D'];

				$expected = $hasVat
					? [
						['606', $charge, self::AMOUNT],
						['445662', $charge, self::VAT],
						['4452', $payer, self::VAT],
						['421', $payer, self::AMOUNT],
					]
					: [
						['606', $charge, self::AMOUNT + self::VAT],
						['4452', $payer, self::VAT],
						['421', $payer, self::AMOUNT],
					];

				$this->assertEquals($this->sortLines($expected), $this->sortLines($lines), $case.', les lignes écrites');
				$this->assertEquals(self::AMOUNT, $this->getGroupAmount($hash), $case.', le groupe vaut le montant payé');
				$this->assertEquals([], CoverageLib::getPartialByHashes([$hash]), $case.', que la pièce couvre en entier');

				$eOperationBearer = $this->getBearer($hash);

				$this->assertTrue($eOperationBearer['isBearer'], $case.', contrôle : la charge porte le groupe');
				$this->assertEquals(NULL, $eOperationBearer['coverage'], $case.', et le livre journal la dit couverte en entier');

			}

		}

	}

	/**
	 * Le taux proposé n'est qu'une proposition : une graine achetée à l'étranger peut relever d'un taux
	 * réduit, et la grille l'écrit à 5,5 % dans les deux régimes.
	 */
	public function testTheProposedRateIsCorrected(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eThirdPartyEmployee = $this->createThirdPartyByName('Salarié du décor au taux réduit');
		$vat = round(self::AMOUNT * 5.5 / 100, 2);

		foreach([TRUE, FALSE] as $hasVat) {

			$case = $hasVat ? 'assujettie' : 'franchise';

			$this->setStructureHasVat($hasVat);

			$eProof = $this->createAutoLiquidatedProof(self::AMOUNT);
			$action = $this->runPage('doCreate', 'POST', $this->getCreateInput($eProof, $hasVat, $eThirdPartyEmployee, '5.5', $vat));

			$this->assertTrue($action instanceof \RedirectAction, $case.', l\'écriture au taux réduit s\'enregistre');

			$hash = Operation::model()
				->select(['hash'])
				->whereProof($eProof)
				->get()['hash'];

			$expected = $hasVat
				? [
					['606', 'D', self::AMOUNT],
					['445662', 'D', $vat],
					['4452', 'C', $vat],
					['421', 'C', self::AMOUNT],
				]
				: [
					['606', 'D', self::AMOUNT + $vat],
					['4452', 'C', $vat],
					['421', 'C', self::AMOUNT],
				];

			$this->assertEquals($this->sortLines($expected), $this->sortLines($this->getLines($hash)), $case.', les lignes écrites au taux corrigé');

		}

	}

	/** Le groupe d'une pièce autoliquidée se propose à une pièce du montant payé. */
	public function testTheGroupIsACandidateForTheAmountPaid(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eThirdPartyEmployee = $this->createThirdPartyByName('Salarié du décor candidat');

		foreach([TRUE, FALSE] as $hasVat) {

			$this->setStructureHasVat($hasVat);

			$eProof = $this->createAutoLiquidatedProof(self::AMOUNT);
			$input = $this->getCreateInput($eProof, $hasVat, $eThirdPartyEmployee);
			unset($input['proof'], $input['paidBy']);

			$_POST = $input;
			$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), $input);
			$_POST = [];

			$this->assertTrue($cOperation->notEmpty(), ($hasVat ? 'assujettie' : 'franchise').', l\'écriture sans justificatif s\'enregistre');

			$hash = $cOperation->first()['hash'];

			$cOperationCandidate = OperationLib::getSuggestionCandidates([self::AMOUNT], [$this->getFinancialYear()['id']]);

			$this->assertTrue($cOperationCandidate->offsetExists($hash), ($hasVat ? 'assujettie' : 'franchise').', le groupe se propose pour 180 €');
			$this->assertEquals(self::AMOUNT, $cOperationCandidate->offsetExists($hash) ? $cOperationCandidate[$hash]['amount'] : NULL, ($hasVat ? 'assujettie' : 'franchise').', à ce montant');

		}

	}

	/**
	 * L'écriture d'une structure en franchise rouverte et enregistrée sans changement garde ses trois
	 * lignes : la charge, la TVA due et la contrepartie, sans ligne de TVA tirée.
	 */
	public function testTheFranchiseEntryIsSavedAgain(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->setStructureHasVat(FALSE);

		$eProof = $this->createAutoLiquidatedProof(self::AMOUNT);
		$action = $this->runPage('doCreate', 'POST', $this->getCreateInput($eProof, FALSE, $this->createThirdPartyByName('Salarié du décor réenregistré')));

		$this->assertTrue($action instanceof \RedirectAction, 'l\'écriture s\'enregistre');

		$hash = Operation::model()
			->select(['hash'])
			->whereProof($eProof)
			->get()['hash'];

		$linesBefore = $this->getLines($hash);

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$input = [
			'hash' => $hash,
			'financialYear' => $this->getFinancialYear()['id'],
			'journalCode' => $cOperation->first()['journalCode']['id'],
		];

		$index = 0;

		foreach($cOperation as $eOperation) {

			$input['id'][$index] = $eOperation['id'];
			$input['date'][$index] = $eOperation['date'];
			$input['accountNumber'][$index] = $eOperation['accountNumber'] ?? rtrim($eOperation['accountLabel'], '0');
			$input['accountLabel'][$index] = $eOperation['accountLabel'];
			$input['description'][$index] = $eOperation['description'];
			$input['document'][$index] = $eOperation['document'] ?? '';
			$input['thirdParty'][$index] = $eOperation['thirdParty']->empty() ? '' : (string)$eOperation['thirdParty']['id'];
			$input['type'][$index] = $eOperation['type'];
			$input['amount'][$index] = (string)$eOperation['amount'];
			$input['vatRate'][$index] = '0';
			$input['vatValue'][$index] = '0';

			$index++;

		}

		$_POST = $input;
		$cOperationUpdated = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, 'update');
		$_POST = [];

		$this->assertTrue($cOperationUpdated->notEmpty(), 'l\'écriture se réenregistre');
		$this->assertEquals($linesBefore, $this->getLines($hash), 'avec les mêmes lignes');
		$this->assertEquals(self::AMOUNT, $this->getGroupAmount($hash), 'et le même montant de groupe');

	}

	private function requireDecor(): bool {

		$eStructure = \structure\Structure::getConnected();

		return (
			$this->requireAccount(self::ACCOUNT_CHARGE) and
			$this->requireAccount(WritingLib::EMPLOYEE_CLASS) and
			$this->requireAccount(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS) and
			$this->assertFalse($this->getFinancialYear()->isCashReceipts(), 'l\'exercice du décor n\'est pas au livre des recettes') and
			$this->assertEquals(20.0, (float)\product\ProductSetting::getVatRates($eStructure)[\product\ProductSetting::getStandardVat($eStructure)], 'la structure '.static::STRUCTURE.' a le taux normal de la métropole')
		);

	}

	/** L'assujettissement de la structure, sans historique, relu par la structure connectée. */
	private function prepareJournal(Proof $eProof): array {
		return WritingLib::prepareJournal($this->getStructureFull(), WritingLib::getProof($eProof['id']), $this->getFinancialYear());
	}

	/**
	 * Une facture autoliquidée de 180 €, achat ou avoir selon le signe, telle que la lecture la laisse :
	 * aucune TVA facturée, la mention posée, par `ProofLib::update()` comme `ReadLib::write()` l'écrit.
	 */
	private function createAutoLiquidatedProof(float $amount): Proof {

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['date'] = $this->getFinancialYear()['startDate'];
		$eProof['nature'] = ($amount < 0) ? Proof::CREDIT_NOTE : Proof::INVOICE;
		$eProof['amount'] = $amount;
		$eProof['vatByRate'] = [['rate' => 0, 'base' => $amount, 'amount' => 0]];
		$eProof['vatAutoLiquidation'] = TRUE;
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = $this->createThirdPartyByName('Fournisseur autoliquidé '.(++$this->proofs));

		ProofLib::update($eProof, ['reading', 'date', 'nature', 'amount', 'vatByRate', 'vatAutoLiquidation', 'currency', 'thirdParty']);

		return $this->reload($eProof);

	}

	/** La grille telle que la saisie la poste depuis la proposition, la contrepartie au 421. */
	private function getCreateInput(Proof $eProof, bool $hasVat, \thirdParty\ThirdParty $eThirdPartyEmployee, string $vatRate = '20', float $vat = self::VAT): array {

		$date = $this->getFinancialYear()['startDate'];
		[$type, $typeOpposite] = ($eProof['amount'] > 0) ? [\journal\Operation::DEBIT, \journal\Operation::CREDIT] : [\journal\Operation::CREDIT, \journal\Operation::DEBIT];

		$lines = $hasVat
			? [
				[self::ACCOUNT_CHARGE, $type, self::AMOUNT, $vatRate, (string)$vat, \journal\Operation::VAT_AUTO_LIQUIDATION],
				[WritingLib::EMPLOYEE_CLASS, $typeOpposite, self::AMOUNT, '0', '0', NULL],
			]
			: [
				[self::ACCOUNT_CHARGE, $type, self::AMOUNT + $vat, '0', '0', NULL],
				[\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS, $typeOpposite, $vat, '0', '0', NULL],
				[WritingLib::EMPLOYEE_CLASS, $typeOpposite, self::AMOUNT, '0', '0', NULL],
			];

		$input = [
			'proof' => (string)$eProof['id'],
			'paidBy' => WritingLib::EMPLOYEE_CLASS,
			'financialYear' => (string)$this->getFinancialYear()['id'],
			'journalCode' => (string)$this->getJournalCode(-self::AMOUNT)['id'],
		];

		foreach($lines as $index => [$class, $lineType, $amount, $vatRate, $vatValue, $vatRule]) {

			$input['date'][$index] = $date;
			$input['accountNumber'][$index] = $class;
			$input['accountLabel'][$index] = \account\AccountLabelLib::pad($class);
			$input['description'][$index] = 'Prestation autoliquidée du décor';
			$input['document'][$index] = '';
			$input['thirdParty'][$index] = ($class === WritingLib::EMPLOYEE_CLASS) ? (string)$eThirdPartyEmployee['id'] : '';
			$input['type'][$index] = $lineType;
			$input['amount'][$index] = (string)$amount;
			$input['vatRate'][$index] = $vatRate;
			$input['vatValue'][$index] = $vatValue;

			if($vatRule !== NULL) {
				$input['vatRule'][$index] = $vatRule;
			}

		}

		return $input;

	}

	/** @return array[] Chaque ligne du groupe : son compte sans les zéros de fin, son sens et son montant. */
	private function getLines(string $hash): array {

		return \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount'])
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection()
			->makeArray(fn(\journal\Operation $eOperation) => [
				rtrim($eOperation['accountLabel'], '0'),
				($eOperation['type'] === \journal\Operation::DEBIT) ? 'D' : 'C',
				(float)$eOperation['amount'],
			]);

	}

	private function sortLines(array $lines): array {

		usort($lines, fn(array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

		return $lines;

	}

	/** La ligne porteuse du groupe, telle que le livre journal la remplit (`OperationLib::fillOperations()`). */
	private function getBearer(string $hash): \journal\Operation {

		$cOperation = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection();

		OperationLib::fillOperations($cOperation);

		return $cOperation->first();

	}

	private function getGroupAmount(string $hash): float {

		return new \journal\OperationModel()
			->select(['amount' => new \Sql(OperationLib::getGroupAmountSql(), 'float')])
			->whereHash($hash)
			->get()['amount'];

	}

}
?>
