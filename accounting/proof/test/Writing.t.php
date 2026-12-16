<?php
namespace proof;

/**
 * Les écritures qu'un justificatif lu propose (lot 3 du chantier pieces-justificatives, L3-1 à L3-4,
 * planche 9 scènes d1 à d4) :
 * - le justificatif ne propose rien s'il n'est pas lu, sans TTC, en devise, ou d'un sens contraire à
 *   l'opération ;
 * - le TTC lu qui retombe sur l'opération donne une écriture par taux, montants lus compris ;
 * - un TTC différent, ou une TVA lue qui ne fait pas le TTC (CL-18), ne reprend aucun montant lu :
 *   une seule écriture au TTC de l'opération, avec le taux quand un seul a été lu, et sans compte ni
 *   taux quand plusieurs taux ont été lus pour un TTC différent ;
 * - le compte est celui que la banque propose pour le même tiers, sur la même règle.
 *
 * Lancement : dev/test package=proof file=Writing
 */
class WritingTest extends ProofFixtureTest {

	const ACCOUNT_CHARGE = '606';

	/** Un second compte de charge du plan agricole, pour un tiers dont l'historique n'est pas unanime. */
	const ACCOUNT_OTHER = '6226';

	public function testFillFollowsWhatWasRead(): void {

		$rates = [['rate' => 20, 'base' => 35.23, 'amount' => 7.05]];

		$this->assertEquals(NULL, WritingLib::getFill($this->getProof(42.28, $rates, reading: Proof::READING), 42.28, \journal\Operation::DEBIT), 'un justificatif en lecture ne propose rien');
		$this->assertEquals(NULL, WritingLib::getFill($this->getProof(42.28, $rates, reading: Proof::UNREADABLE), 42.28, \journal\Operation::DEBIT), 'un justificatif illisible ne propose rien');
		$this->assertEquals(NULL, WritingLib::getFill($this->getProof(NULL, $rates), 42.28, \journal\Operation::DEBIT), 'un justificatif sans TTC ne propose rien');
		$this->assertEquals(NULL, WritingLib::getFill($this->getProof(0.0, []), 42.28, \journal\Operation::DEBIT), 'un TTC nul ne propose rien');
		$this->assertEquals(NULL, WritingLib::getFill($this->getProof(42.28, $rates, currency: 'USD'), 42.28, \journal\Operation::DEBIT), 'un justificatif en devise ne propose rien');
		$this->assertEquals(NULL, WritingLib::getFill($this->getProof(42.28, $rates), 42.28, \journal\Operation::CREDIT), 'une facture ne remplit pas une recette');
		$this->assertEquals(NULL, WritingLib::getFill($this->getProof(-42.28, $this->negate($rates)), 42.28, \journal\Operation::DEBIT), 'un avoir ne remplit pas une dépense');

		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($this->getProof(42.28, $rates), 42.28, \journal\Operation::DEBIT), 'le TTC lu retombe');
		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($this->getProof(42.28, $rates, currency: 'EUR'), 42.28, \journal\Operation::DEBIT), 'en euros, le TTC lu retombe');
		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($this->getProof(-42.28, $this->negate($rates)), 42.28, \journal\Operation::CREDIT), 'un avoir remplit une recette du même montant');
		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($this->getProof(42.28, []), 42.28, \journal\Operation::DEBIT), 'un TTC lu sans ventilation de TVA retombe');

		$this->assertEquals(WritingLib::AMOUNT_MISMATCH, WritingLib::getFill($this->getProof(48.73, $rates), 42.28, \journal\Operation::DEBIT), 'le TTC lu ne vaut pas celui de l\'opération (d2)');
		$this->assertEquals(WritingLib::VAT_MISMATCH, WritingLib::getFill($this->getProof(42.28, [['rate' => 20, 'base' => 35.23, 'amount' => 8.12]]), 42.28, \journal\Operation::DEBIT), 'HT et TVA lus ne font pas le TTC (d4, CL-18)');

	}

	public function testFullGivesOneOperationByRate(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->getProof(81.01, [
			['rate' => 5.5, 'base' => 61.37, 'amount' => 3.38],
			['rate' => 20, 'base' => 13.55, 'amount' => 2.71],
		]);

		$cOperation = $this->getOperations($eProof, 81.01);

		$this->assertEquals(2, $cOperation->count(), 'une écriture par taux lu (bloc commun, deux taux)');

		[$eOperationReduced, $eOperationNormal] = array_values($cOperation->getArrayCopy());

		$this->assertEquals([61.37, 3.38, 5.5, 64.75], [$eOperationReduced['amount'], $eOperationReduced['vatAmount'], $eOperationReduced['vatRate'], $eOperationReduced['amountIncludingVAT']], 'le taux réduit garde ses montants lus');
		$this->assertEquals([13.55, 2.71, 20.0, 16.26], [$eOperationNormal['amount'], $eOperationNormal['vatAmount'], $eOperationNormal['vatRate'], $eOperationNormal['amountIncludingVAT']], 'le taux normal garde ses montants lus');

		foreach($cOperation as $eOperation) {
			$this->assertEquals(TRUE, $eOperation['fromPattern'], 'la grille reprend l\'écriture telle quelle');
			$this->assertEquals('F-2026-0412', $eOperation['document'], 'le numéro lu devient la pièce comptable');
			$this->assertEquals(\journal\Operation::DEBIT, $eOperation['type'], 'une facture est une charge au débit');
			$this->assertEquals(TRUE, $eOperation['account']->empty(), 'un tiers sans écriture ne propose pas de compte');
		}

	}

	public function testAmountMismatchKeepsTheSingleRateOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->getProof(48.73, [['rate' => 20, 'base' => 40.61, 'amount' => 8.12]]);

		$cOperation = $this->getOperations($eProof, 42.28);

		$this->assertEquals(1, $cOperation->count(), 'une seule écriture quand le TTC ne retombe pas (d2)');

		$eOperation = $cOperation->first();

		$this->assertEquals([35.23, 7.05, 20.0, 42.28], [$eOperation['amount'], $eOperation['vatAmount'], $eOperation['vatRate'], $eOperation['amountIncludingVAT']], 'le taux lu est repris, les montants viennent du TTC de l\'opération');

	}

	public function testVatMismatchKeepsTheSingleRateOnly(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->getProof(42.28, [['rate' => 20, 'base' => 35.23, 'amount' => 8.12]]);

		$this->assertEquals(WritingLib::VAT_MISMATCH, WritingLib::getFill($eProof, 42.28, \journal\Operation::DEBIT), 'CL-18');

		$eOperation = $this->getOperations($eProof, 42.28)->first();

		$this->assertEquals([35.23, 7.05, 20.0], [$eOperation['amount'], $eOperation['vatAmount'], $eOperation['vatRate']], 'la TVA lue n\'est pas reprise, le formulaire la recalcule (d4)');

	}

	public function testTicketRoundingGivesBalancedOperations(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$cOperation = $this->getOperations($this->getProof(82.07, [['rate' => 20, 'base' => 68.40, 'amount' => 13.68]]), 82.07);

		$this->assertEquals(1, $cOperation->count(), 'un ticket arrondi au centime garde son taux lu');

		$eOperation = $cOperation->first();

		$this->assertEquals([68.39, 13.68, 20.0, 82.07], [$eOperation['amount'], $eOperation['vatAmount'], $eOperation['vatRate'], $eOperation['amountIncludingVAT']], 'la TVA lue est reprise, le HT est le TTC moins la TVA');

		$cOperation = $this->getOperations($this->getProof(54.57, [
			['rate' => 5.5, 'base' => 30.0, 'amount' => 0.55],
			['rate' => 20, 'base' => 20.0, 'amount' => 4.0],
		]), 54.57);

		$this->assertEquals([30.0, 20.02], array_values($cOperation->getColumn('amount')), 'à deux taux, le HT du taux le plus fort prend l\'écart');
		$this->assertEquals(54.57, round(array_sum($cOperation->getColumn('amountIncludingVAT')), 2), 'les écritures font le TTC de l\'opération');

	}

	public function testSeveralRatesAndAmountMismatchStartFromScratch(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eThirdParty = $this->createThirdPartyWithCharges(array_fill(0, \bank\BankSetting::SUGGESTION_THIRD_PARTY_MIN, self::ACCOUNT_CHARGE));

		$eProof = $this->getProof(84.50, [
			['rate' => 5.5, 'base' => 64.10, 'amount' => 3.53],
			['rate' => 20, 'base' => 14.06, 'amount' => 2.81],
		], eThirdParty: $eThirdParty);

		$cOperation = $this->getOperations($eProof, 81.01);

		$this->assertEquals(1, $cOperation->count(), 'une seule écriture (d3)');

		$eOperation = $cOperation->first();

		$this->assertEquals([81.01, 0.0, 0.0, 81.01], [$eOperation['amount'], $eOperation['vatAmount'], $eOperation['vatRate'], $eOperation['amountIncludingVAT']], 'ni montant ni taux lus, le TTC de l\'opération');
		$this->assertEquals(TRUE, $eOperation['account']->empty(), 'pas de compte, même pour un tiers qui en a un habituel');
		$this->assertEquals($eThirdParty['id'], $eOperation['thirdParty']['id'], 'le tiers est repris');
		$this->assertEquals('F-2026-0412', $eOperation['document'], 'la pièce comptable est reprise');

	}

	public function testAccountFollowsTheThirdPartyRule(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$this->assertEquals(NULL, \bank\CashflowLib::suggestChargeAccountByThirdParty(new \thirdParty\ThirdParty()), 'sans tiers, pas de compte');

		$minimum = \bank\BankSetting::SUGGESTION_THIRD_PARTY_MIN;

		$eThirdPartyFew = $this->createThirdPartyWithCharges(array_fill(0, $minimum - 1, self::ACCOUNT_CHARGE));
		$this->assertEquals(NULL, \bank\CashflowLib::suggestChargeAccountByThirdParty($eThirdPartyFew), 'sous le nombre d\'écritures requis, pas de compte');

		$eThirdPartyFewMixed = $this->createThirdPartyWithCharges([...array_fill(0, $minimum - 1, self::ACCOUNT_CHARGE), self::ACCOUNT_OTHER]);
		$this->assertEquals(NULL, \bank\CashflowLib::suggestChargeAccountByThirdParty($eThirdPartyFewMixed), 'autant d\'écritures que le seuil, dont une sur un autre compte, pas de compte');

		$eThirdPartyMixed = $this->createThirdPartyWithCharges([...array_fill(0, $minimum, self::ACCOUNT_CHARGE), self::ACCOUNT_OTHER]);
		$this->assertEquals(NULL, \bank\CashflowLib::suggestChargeAccountByThirdParty($eThirdPartyMixed), 'une écriture sur un autre compte, pas de compte');

		$eThirdParty = $this->createThirdPartyWithCharges(array_fill(0, $minimum, self::ACCOUNT_CHARGE));
		$accountLabel = \account\AccountLabelLib::pad(self::ACCOUNT_CHARGE);
		$this->assertEquals($accountLabel, \bank\CashflowLib::suggestChargeAccountByThirdParty($eThirdParty), 'toutes les écritures du tiers au même compte');

		$eOperation = $this->getOperations($this->getProof(42.28, [['rate' => 20, 'base' => 35.23, 'amount' => 7.05]], eThirdParty: $eThirdParty), 42.28)->first();

		$this->assertEquals(self::ACCOUNT_CHARGE, $eOperation['account']['class'], 'le compte du plan qui porte le numéro proposé (d1)');
		$this->assertEquals($accountLabel, $eOperation['accountLabel'], 'le numéro proposé');
		$this->assertEquals(\journal\Operation::VAT_STD_DEDUCTIBLE, $eOperation['vatRule'], 'la règle de TVA du compte');

		$eOperationMismatch = $this->getOperations($this->getProof(48.73, [['rate' => 20, 'base' => 40.61, 'amount' => 8.12]], eThirdParty: $eThirdParty), 42.28)->first();

		$this->assertEquals($accountLabel, $eOperationMismatch['accountLabel'], 'un seul taux et un TTC différent gardent le compte (d2)');

	}

	public function testCreditNoteFillsWithPositiveAmounts(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eProof = $this->getProof(-16.26, [['rate' => 20, 'base' => -13.55, 'amount' => -2.71]]);

		$cOperation = $this->getOperations($eProof, 16.26, \journal\Operation::CREDIT);

		$this->assertEquals(1, $cOperation->count(), 'un avoir d\'un seul taux');

		$eOperation = $cOperation->first();

		$this->assertEquals([13.55, 2.71, \journal\Operation::CREDIT], [$eOperation['amount'], $eOperation['vatAmount'], $eOperation['type']], 'les montants de la grille sont positifs, le sens est celui de l\'avoir');

	}

	public function testWritingFieldSaysWhatIsTaken(): void {

		$eProof = $this->getProof(48.73, [['rate' => 20, 'base' => 40.61, 'amount' => 8.12]]);
		$eProof->merge(['id' => 1, 'name' => NULL, 'nature' => NULL, 'number' => NULL, 'fileName' => 'IMG_2203.jpg', 'type' => Proof::JPEG, 'files' => 1, 'date' => '2026-09-06', 'thirdPartyName' => 'Intermarché', 'thirdParty' => new \thirdParty\ThirdParty(['id' => 1, 'name' => 'Intermarché'])]);

		$writing = fn(string $fill, bool $used, ?float $rateKept, bool $hasAccount, int $rates = 1) => ['eProof' => $eProof, 'cProof' => new \Collection([$eProof]), 'fill' => $fill, 'used' => $used, 'rates' => $rates, 'rateKept' => $rateKept, 'hasAccount' => $hasAccount, 'readBase' => 35.23, 'readVat' => 8.12, 'vatOverAmount' => FALSE];

		$field = fn(array $proofWriting, string $for = 'bank') => new ProofUi()->getWritingField(new \util\FormUi(), $proofWriting, '/bank/cashflow:allocate?id=1', $for);

		$h = $field($writing(WritingLib::FULL, TRUE, NULL, TRUE));
		$this->assertTrue(str_contains($h, '&proof=none'), 'd1, « Ne pas utiliser »');

		$h = $field($writing(WritingLib::AMOUNT_MISMATCH, FALSE, 20.0, TRUE));
		$this->assertTrue(str_contains($h, 'href="/bank/cashflow:allocate?id=1"'), 'écarté, on peut y revenir');

		$h = $field($writing(WritingLib::FULL, TRUE, NULL, TRUE), 'journal');
		$this->assertFalse(str_contains($h, '&proof=none'), 'depuis le justificatif, pas de « Ne pas utiliser »');

		$taken = fn(array $proofWriting, string $for = 'bank') => new \ReflectionMethod(ProofUi::class, 'getWritingTaken')->invoke(new ProofUi(), $proofWriting, $for);

		$this->assertTrue($taken($writing(WritingLib::FULL, TRUE, NULL, TRUE)) !== $taken($writing(WritingLib::FULL, TRUE, NULL, FALSE)), 'sans compte habituel, le compte n\'est pas annoncé');
		$this->assertTrue($taken($writing(WritingLib::AMOUNT_MISMATCH, TRUE, 20.0, TRUE)) !== $taken($writing(WritingLib::AMOUNT_MISMATCH, TRUE, NULL, TRUE)), 'd2, le taux gardé est annoncé');

		$eProofWithout = clone $eProof;
		$eProofWithout->merge(['thirdParty' => new \thirdParty\ThirdParty(), 'number' => NULL]);

		$this->assertTrue($taken($writing(WritingLib::FULL, TRUE, NULL, TRUE)) !== $taken(['eProof' => $eProofWithout, 'cProof' => new \Collection([$eProofWithout])] + $writing(WritingLib::FULL, TRUE, NULL, TRUE)), 'ni tiers retenu ni numéro lu, ils ne sont pas annoncés repris');
		$this->assertEquals(NULL, $taken(['eProof' => $eProofWithout, 'cProof' => new \Collection([$eProofWithout])] + $writing(WritingLib::AMOUNT_MISMATCH, TRUE, NULL, FALSE, 2)), 'rien de repris, rien d\'annoncé');
		$this->assertEquals(NULL, $taken(['eProof' => $eProofWithout, 'cProof' => new \Collection([$eProofWithout])] + $writing(WritingLib::FULL, TRUE, NULL, FALSE, 0)), 'un TTC lu seul vaut celui de l\'opération, rien d\'annoncé');
		$this->assertTrue($taken(['eProof' => $eProofWithout, 'cProof' => new \Collection([$eProofWithout])] + $writing(WritingLib::FULL, TRUE, NULL, FALSE, 1)) !== NULL, 'une TVA lue, les montants sont annoncés repris');
		$this->assertTrue($taken(['eProof' => $eProofWithout, 'cProof' => new \Collection([$eProofWithout, clone $eProofWithout])] + $writing(WritingLib::FULL, TRUE, NULL, FALSE, 0)) !== NULL, 'plusieurs justificatifs se partagent l\'opération, leurs montants sont annoncés repris');
		$this->assertTrue($taken($writing(WritingLib::AMOUNT_MISMATCH, TRUE, 20.0, TRUE), 'cash') !== $taken($writing(WritingLib::AMOUNT_MISMATCH, TRUE, 20.0, TRUE)), 'd5, en caisse ni tiers ni pièce');
		$this->assertEquals(NULL, $taken($writing(WritingLib::AMOUNT_MISMATCH, TRUE, NULL, FALSE), 'cash'), 'en caisse, sans compte ni taux, rien d\'annoncé');

		$this->assertEquals('', new ProofUi()->getWritingWarning($writing(WritingLib::FULL, TRUE, NULL, TRUE)), 'd1, pas d\'avertissement');
		$this->assertEquals('', new ProofUi()->getWritingWarning($writing(WritingLib::AMOUNT_MISMATCH, FALSE, 20.0, TRUE)), 'écarté, pas d\'avertissement');
		$this->assertTrue(new ProofUi()->getWritingWarning($writing(WritingLib::AMOUNT_MISMATCH, TRUE, NULL, FALSE, 2)) !== '', 'd3, l\'avertissement');

	}

	private function requireDecor(): bool {

		return (
			$this->requireAccount(self::ACCOUNT_CHARGE) and
			$this->requireAccount(self::ACCOUNT_OTHER) and
			$this->assertTrue(\structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $this->getDate()), 'la structure '.static::STRUCTURE.' est assujettie à la TVA à la date du décor')
		);

	}

	private function getDate(): string {
		return $this->getFinancialYear()['startDate'];
	}

	private function getOperations(Proof $eProof, float $amount, string $type = \journal\Operation::DEBIT): \Collection {

		$fill = WritingLib::getFill($eProof, $amount, $type);

		if($fill === NULL) {
			throw new \Exception('le justificatif du décor ne propose rien');
		}

		return WritingLib::getOperations($eProof, $fill, $amount, $type, 'Carte du décor', $this->getDate(), $this->getFinancialYear());

	}

	/** Un justificatif tel que la lecture le laisse, sans écriture en base : la reprise ne lit que lui. */
	private function getProof(?float $amount, array $rates, string $reading = Proof::READ, ?string $currency = NULL, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty()): Proof {

		return new Proof([
			'reading' => $reading,
			'edited' => new \Set(),
			'nature' => Proof::INVOICE,
			'direction' => Proof::IN,
			'vatAutoLiquidation' => FALSE,
			'amount' => $amount,
			'vatByRate' => $rates,
			'currency' => $currency,
			'number' => 'F-2026-0412',
			'thirdParty' => $eThirdParty,
			// Le cours que `WritingLib::convert()` pose, vide pour un justificatif qui n'est pas converti
			'eExchangeRate' => new \company\ExchangeRate(),
		]);

	}

	private function negate(array $rates): array {
		return array_map(fn($rate) => ['rate' => $rate['rate'], 'base' => -$rate['base'], 'amount' => -$rate['amount']], $rates);
	}

	/** Un tiers neuf et une écriture de charge par compte donné, posées par le chemin du formulaire de saisie. */
	private function createThirdPartyWithCharges(array $accounts): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Tiers du décor '.uniqid()]);

		\thirdParty\ThirdPartyLib::create($eThirdParty); // Sans build() : il ne vérifierait que le nom, requis et unique, que uniqid() rend unique.

		$_POST['journalCode'] = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_BUY)['id'];

		foreach($accounts as $account) {

			$cOperation = \journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
				'financialYear' => $this->getFinancialYear()['id'],
				'date' => [0 => $this->getDate()],
				'accountNumber' => [0 => $account],
				'accountLabel' => [0 => \account\AccountLabelLib::pad($account)],
				'description' => [0 => 'Achat du décor'],
				'document' => [0 => ''],
				'thirdParty' => [0 => $eThirdParty['id']],
				'type' => [0 => \journal\Operation::DEBIT],
				'amount' => [0 => 10.0],
				'vatRate' => [0 => 0.0],
				'vatValue' => [0 => 0.0],
			]);

			if($cOperation->empty()) {
				throw new \Exception('la saisie du décor a échoué sur le compte '.$account);
			}

		}

		$_POST = [];

		return $eThirdParty;

	}

}
?>
