<?php
namespace proof;

/**
 * L'écart d'un centime (`SuggestionLib::CENTS_GAP`) : faute d'opération bancaire au montant exact, celle du
 * tiers du justificatif, dans sa fenêtre ordinaire, se propose à un centime près. Sans tiers concordant,
 * hors de la fenêtre ou à deux centimes, rien ne change, et une opération exacte l'emporte toujours. Une
 * proposition à un centime se rattache un par un, jamais par le geste groupé.
 *
 * Les montants sont tirés au hasard parmi ceux qu'aucune ligne de la structure du décor ne porte, à deux
 * centimes près : aucune de ses vraies opérations ne se propose à la place de celles du test. Tout vit dans
 * la transaction du test.
 *
 * Lancement : dev/test package=proof file=SuggestionCent
 */
class SuggestionCentTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';
	const DATE_PROOF = '2026-09-01';
	const DATE_PROOF_EARLIER = '2026-08-27';
	const DATE_IN = '2026-09-02';
	const DATE_LATER = '2026-09-20';
	const DATE_OUT = '2026-10-02';

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);

	}

	public function testOneCentApartIsProposed(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflow = $this->createCashflowOf(-$amount + 0.01, self::DATE_IN, $eThirdParty);

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof), 'à un centime, l\'opération du tiers du justificatif, le lendemain, est proposée');

		SuggestionLib::fillProofs(new \Collection([$eProof['id'] => $eProof]));
		$eSuggestion = $eProof['cSuggestion']->first();

		$this->assertFalse($eSuggestion['reason']->value(\preaccounting\Suggestion::AMOUNT), 'le point de montant ne se compte pas : l\'écran montre l\'écart');
		$this->assertEquals(3, $eSuggestion['confidence'], 'elle vaut 3 : date, date proche et tiers');

	}

	public function testOneCentAboveIsProposed(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflow = $this->createCashflowOf(-$amount - 0.01, self::DATE_IN, $eThirdParty);

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof), 'un centime au-dessus du justificatif se propose comme un centime en dessous');

	}

	public function testOneCentApartIsAttachedOneByOne(): void {

		$eThirdParty = $this->createThirdParty();

		$amountCent = $this->getAmount();
		$eCashflowCent = $this->createCashflowOf(-$amountCent + 0.01, self::DATE_IN, $eThirdParty);
		$eProofCent = $this->readProof($amountCent, $eThirdParty);

		$amountExact = $this->getAmount();
		$eCashflowExact = $this->createCashflowOf(-$amountExact, self::DATE_IN, $eThirdParty);
		$eProofExact = $this->readProof($amountExact, $eThirdParty);

		$this->assertEquals([$eCashflowCent['id']], $this->getProposed($eProofCent), 'contrôle du décor : l\'opération à un centime est proposée');
		$this->assertEquals([$eCashflowExact['id']], $this->getProposed($eProofExact), 'contrôle du décor : l\'opération exacte est proposée');

		$cProof = new \Collection([$eProofCent['id'] => $eProofCent, $eProofExact['id'] => $eProofExact]);
		SuggestionLib::fillProofs($cProof);
		SuggestionLib::fillAttachable($cProof);

		$this->assertFalse($eProofCent['attachable'], 'une proposition à un centime n\'entre pas dans « Rapprocher N justificatifs »');
		$this->assertTrue($eProofExact['attachable'], 'une proposition exacte y entre');

		$result = SuggestionLib::attachBatch([$eProofCent['id'], $eProofExact['id']]);

		$this->assertEquals([$eProofExact['id']], $result['attached'], 'le geste groupé ne rattache que la proposition exacte, même si le POST porte l\'autre');
		$this->assertFalse($this->reload($eProofCent)['attached'], 'le justificatif à un centime reste à rattacher un par un');

	}

	public function testAnInstallmentIsAttachedInBulk(): void {

		$first = $this->getAmount();
		$second = $this->getAmount();

		$eCashflow = $this->createCashflowOf(-$first, '2026-09-05', new \thirdParty\ThirdParty());

		$eProof = $this->depositOk();

		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = Proof::PAYMENT_SCHEDULE;
		$eProof['direction'] = Proof::IN;
		$eProof['amount'] = round($first + $second, 2);
		$eProof['date'] = self::DATE_PROOF;
		$eProof['currency'] = 'EUR';
		$eProof['installments'] = [['date' => '2026-09-05', 'amount' => $first], ['date' => '2026-10-05', 'amount' => $second]];

		// Sans build() : les échéances ne se saisissent pas, seule la lecture les écrit, et le cas pose exactement celles qu'il éprouve.
		ProofLib::update($eProof, ['reading', 'nature', 'direction', 'amount', 'date', 'currency', 'installments']);

		$eProof = $this->reload($eProof);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof), 'contrôle du décor : la première échéance est proposée');

		$cProof = new \Collection([$eProof['id'] => $eProof]);
		SuggestionLib::fillProofs($cProof);
		SuggestionLib::fillAttachable($cProof);

		$this->assertTrue($eProof['attachable'], 'une opération au montant exact d\'une échéance, loin du total, entre dans le geste groupé');

	}

	public function testTheExactAmountOfAnotherProofWins(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflow = $this->createCashflowOf(-$amount, self::DATE_IN, $eThirdParty);

		$eProofExact = $this->readProof($amount, $eThirdParty, self::DATE_PROOF_EARLIER);
		$eProofCent = $this->readProof($amount + 0.01, $eThirdParty);

		$this->assertTrue(SuggestionLib::matchStructure(SuggestionLib::getLastSuggestion()), 'contrôle du décor : la répartition tient');

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProofExact), 'l\'opération va au justificatif qu\'elle règle au centime');
		$this->assertEquals([], $this->getProposed($eProofCent), 'et jamais à celui qu\'elle approche d\'un centime, même plus proche en date et d\'indice égal');

	}

	public function testWithoutTheThirdPartyNothingIsProposed(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$this->createCashflowOf(-$amount + 0.01, self::DATE_IN, $eThirdParty);

		$eProof = $this->readProof($amount, new \thirdParty\ThirdParty());

		$this->assertEquals([], $this->getProposed($eProof), 'un justificatif sans tiers n\'admet aucun écart, même devant une opération qui en porte un');

		$amount = $this->getAmount();

		$this->createCashflowOf(-$amount + 0.01, self::DATE_IN, new \thirdParty\ThirdParty());

		$eProof = $this->readProof($amount, new \thirdParty\ThirdParty());

		$this->assertEquals([], $this->getProposed($eProof), 'deux tiers absents ne concordent pas');

		// La tâche lit les opérations de tous les justificatifs : un justificatif du même montant qui porte un
		// tiers fait lire l'opération à un centime, que le justificatif sans tiers voit alors aussi
		$eProofThirdParty = $this->readProof($amount, $eThirdParty);

		$this->assertTrue(SuggestionLib::matchStructure(SuggestionLib::getLastSuggestion()), 'contrôle du décor : la répartition tient');

		$this->assertEquals([], $this->getProposed($eProof), 'même lue par la tâche, l\'opération sans tiers ne se propose pas au justificatif sans tiers');
		$this->assertEquals([], $this->getProposed($eProofThirdParty), 'ni à celui d\'un tiers qu\'elle ne porte pas');

		$amount = $this->getAmount();

		$this->createCashflowOf(-$amount + 0.01, self::DATE_IN, new \thirdParty\ThirdParty());

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([], $this->getProposed($eProof), 'une opération sans tiers suggéré ne se propose pas à un centime d\'un justificatif qui en porte un');

		$amount = $this->getAmount();

		$this->createCashflowOf(-$amount + 0.01, self::DATE_IN, $this->createThirdParty());

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([], $this->getProposed($eProof), 'ni celle d\'un autre tiers');

	}

	public function testTwoCentsApartIsNotProposed(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$this->createCashflowOf(-$amount + 0.02, self::DATE_IN, $eThirdParty);
		$this->createCashflowOf(-$amount - 0.02, self::DATE_IN, $eThirdParty);

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([], $this->getProposed($eProof), 'à deux centimes, en dessous comme au-dessus, rien n\'est proposé');

	}

	public function testOutOfTheWindowIsNotProposed(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$this->createCashflowOf(-$amount - 0.01, self::DATE_OUT, $eThirdParty);

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([], $this->getProposed($eProof), 'trente et un jours après la facture, hors de sa fenêtre, l\'opération à un centime n\'est pas proposée');

	}

	public function testTheExactAmountWins(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflowExact = $this->createCashflowOf(-$amount, self::DATE_LATER, $eThirdParty);
		$this->createCashflowOf(-$amount + 0.01, self::DATE_IN, $eThirdParty);

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([$eCashflowExact['id']], $this->getProposed($eProof), 'l\'opération exacte l\'emporte sur celle à un centime, même plus proche en date');

	}

	private function createCashflowOf(float $amount, string $date, \thirdParty\ThirdParty $eThirdParty): \bank\Cashflow {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, $amount, 'PAIEMENT PAR CARTE', $date);

		if($eThirdParty->notEmpty()) {
			$eCashflow['suggestedThirdParty'] = $eThirdParty;
			\bank\CashflowLib::update($eCashflow, ['suggestedThirdParty']);
		}

		return $eCashflow;

	}

	private function readProof(float $amount, \thirdParty\ThirdParty $eThirdParty, string $date = self::DATE_PROOF): Proof {

		$eProof = $this->depositOk();

		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = Proof::INVOICE;
		$eProof['amount'] = $amount;
		$eProof['date'] = $date;
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = $eThirdParty;

		// Sans build() : il vérifierait chaque valeur comme « Compléter » la saisit, dont l'accord du signe du montant avec la nature, ce que `Complete.t.php` éprouve ; le cas veut une lecture faite, avec sa nature et son tiers.
		ProofLib::update($eProof, ['reading', 'nature', 'amount', 'date', 'currency', 'thirdParty']);

		return $this->reload($eProof);

	}

	/** Les opérations bancaires proposées au justificatif, triées. */
	private function getProposed(Proof $eProof): array {

		$ids = [];

		foreach(SuggestionLib::getByProof($eProof) as $eSuggestion) {

			if(
				$eSuggestion['status'] === Suggestion::PROPOSED and
				$eSuggestion['source'] === Suggestion::CASHFLOW
			) {
				$ids[] = $eSuggestion['cashflow']['id'];
			}

		}

		sort($ids);

		return $ids;

	}

	private function getAmount(): float {

		do {

			$amount = random_int(100000, 999999) / 100;

			$amounts = [];

			foreach([-3, -2, -1, 0, 1, 2, 3] as $gap) {
				$amounts[] = round($amount + $gap / 100, 2);
				$amounts[] = round(-$amount + $gap / 100, 2);
			}

		} while(
			\bank\Cashflow::model()->whereAmount('IN', $amounts)->exists() or
			\cash\Cash::model()->whereAmountIncludingVat($amount)->exists() or
			\journal\Operation::model()->whereAmount($amount)->exists()
		);

		return $amount;

	}

	private function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => 'Quenouille Centime '.random_int(100000, 999999)]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

}
?>
