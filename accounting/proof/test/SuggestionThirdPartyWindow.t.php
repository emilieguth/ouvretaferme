<?php
namespace proof;

/**
 * La fenêtre du tiers (`SuggestionLib::DAYS_THIRD_PARTY`) : une opération bancaire au montant exact du
 * justificatif et à son tiers se propose de trente jours avant sa date à trente jours après. Le tiers est son
 * tiers suggéré, ou le nom lu sur le justificatif écrit dans son libellé. Sans le tiers,
 * sans le montant exact, à un centime, au-delà de trente jours ou pour un ticket, la fenêtre ordinaire reste seule. La ligne
 * proposée reste dans la liste à la main, et la reprise ne la compte pas hors fenêtre. Dans cette fenêtre, la date
 * compte comme concordante : montant, tiers et date font 3, le seuil de la liste à la main, et la proposition porte la
 * même note.
 *
 * Les montants sont tirés au hasard parmi ceux qu'aucune ligne de la structure du décor ne porte, à deux
 * centimes près : aucune de ses vraies opérations ne se propose à la place de celles du test. Tout vit dans
 * la transaction du test.
 *
 * Lancement : dev/test package=proof file=SuggestionThirdPartyWindow
 */
class SuggestionThirdPartyWindowTest extends ProofFixtureTest {

	const DATE = '2026-10-15 10:00:00';
	const DATE_PROOF = '2026-09-01';
	const DATE_BEFORE = '2026-08-07';
	const DATE_BEFORE_OUT = '2026-07-31';
	/** Huit jours avant la facture, et l'achat la veille : la fenêtre ordinaire commence sept jours avant. */
	const DATE_CARD = '2026-08-24';
	const DATE_PURCHASE = '2026-08-23';
	const MEMO_DAY = '23/08';
	const MEMO_CARD = 'Paiement par carte x0000 '.self::MEMO_DAY;

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE);

	}

	public function testExactAmountAndThirdPartyIsProposed(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflow = $this->createCashflowOf(-$amount, self::DATE_BEFORE, $eThirdParty);

		$outOfWindow = SuggestionLib::countProposedOutOfWindow();

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof), 'vingt-cinq jours avant la facture, l\'opération à son montant exact et à son tiers est proposée');
		$this->assertEquals($outOfWindow, SuggestionLib::countProposedOutOfWindow(), 'la reprise ne la compte pas hors fenêtre');

	}

	public function testExactAmountAndThirdPartyIsListed(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflow = $this->createCashflowOf(-$amount, self::DATE_BEFORE, $eThirdParty);

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof), 'contrôle du décor : l\'opération est proposée');
		$this->assertTrue($this->getListed($eProof)->offsetExists($eCashflow['id']), 'elle est dans la liste à la main, sans recherche ni numéro dans le libellé');

		$eCashflowOut = $this->createCashflowOf(-$amount, self::DATE_BEFORE_OUT, $eThirdParty);

		$this->assertFalse($this->getListed($eProof)->offsetExists($eCashflowOut['id']), 'la même, trente et un jours avant, n\'y est pas');

	}

	/**
	 * Le cas de la facture Prosem de la 7 : un paiement par carte débité huit jours avant la facture, dont le
	 * libellé date l'achat de la veille. Montant et tiers ne faisaient que 2.
	 */
	public function testCardPaidBeforeTheInvoiceReachesTheThreshold(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflow = $this->createCashflowOf(-$amount, self::DATE_CARD, $eThirdParty, self::MEMO_CARD);

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof), 'contrôle du décor : l\'opération est proposée');

		$eSuggestion = $this->getSuggestion($eProof, $eCashflow);

		$this->assertEquals(self::DATE_PURCHASE, $eSuggestion['datePurchase'], 'contrôle du décor : la date d\'achat du libellé, neuf jours avant la facture, remplace celle de l\'opération');
		$this->assertTrue($eSuggestion['reason']->value(\preaccounting\Suggestion::DATE), 'la date compte, dans la fenêtre du tiers');
		$this->assertFalse($eSuggestion['dateClose'], 'sans le point de date proche');
		$this->assertEquals(CandidateLib::CONFIDENCE_MIN, $eSuggestion['confidence'], 'la proposition atteint le seuil, montant, tiers et date');
		$cCashflowListed = $this->getListed($eProof);

		$this->assertTrue($cCashflowListed->offsetExists($eCashflow['id']), 'elle est dans la liste à la main');
		$this->assertEquals(CandidateLib::CONFIDENCE_MIN, $cCashflowListed[$eCashflow['id']]['eSuggestion']['confidence'], 'avec la même note');

	}

	/**
	 * Le témoin : à un centime, la date reste hors critère et la ligne sous le seuil.
	 */
	public function testWithoutExactAmountTheDateDoesNotCount(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflow = $this->createCashflowOf(-$amount + 0.01, self::DATE_CARD, $eThirdParty, self::MEMO_CARD);

		$eProof = $this->readProof($amount, $eThirdParty);

		$eCashflowSearched = $this->getSearched($eProof, $eCashflow);

		$this->assertFalse($eCashflowSearched['eSuggestion']['reason']->value(\preaccounting\Suggestion::DATE), 'à un centime, la date ne compte pas');
		$this->assertTrue($eCashflowSearched['eSuggestion']['confidence'] < CandidateLib::CONFIDENCE_MIN, 'et la ligne reste sous le seuil');

	}

	/**
	 * Le cas de la facture Prosem de la 7 telle que la dev la porte : l'opération a un autre tiers suggéré
	 * (Voltz, par le mot « colmar » appris sur ses libellés), mais son libellé écrit le nom lu sur la facture.
	 * La fenêtre du tiers s'ouvre par ce nom : la ligne est proposée, montant, tiers et date font 3, et la
	 * liste à la main la garde avec la même note.
	 */
	public function testThirdPartyNamedInTheLabelOpensTheWindow(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflow = $this->createCashflowOf(-$amount, self::DATE_CARD, $this->createThirdParty(), 'Paiement par carte x0000 '.$eThirdParty['name'].' '.self::MEMO_DAY);

		$outOfWindow = SuggestionLib::countProposedOutOfWindow();

		$eProof = $this->readProof($amount, $eThirdParty, thirdPartyName: $eThirdParty['name']);

		$this->assertEquals([$eCashflow['id']], $this->getProposed($eProof), 'au tiers suggéré d\'un autre, l\'opération qui nomme le tiers dans son libellé est proposée, huit jours avant la facture');
		$this->assertEquals($outOfWindow, SuggestionLib::countProposedOutOfWindow(), 'la reprise ne la compte pas hors fenêtre');

		$eSuggestion = $this->getSuggestion($eProof, $eCashflow);

		$this->assertTrue($eSuggestion['reason']->value(\preaccounting\Suggestion::THIRD_PARTY), 'le tiers compte par son nom dans le libellé');
		$this->assertTrue($eSuggestion['reason']->value(\preaccounting\Suggestion::DATE), 'la date compte, dans la fenêtre du tiers');
		$this->assertEquals(CandidateLib::CONFIDENCE_MIN, $eSuggestion['confidence'], 'montant, tiers et date');

		$cCashflowListed = $this->getListed($eProof);

		$this->assertTrue($cCashflowListed->offsetExists($eCashflow['id']), 'elle est dans la liste à la main, sans recherche');
		$this->assertEquals(CandidateLib::CONFIDENCE_MIN, $cCashflowListed[$eCashflow['id']]['eSuggestion']['confidence'], 'avec la même note');

	}

	/**
	 * Les témoins du nom : un libellé qui ne nomme pas le tiers lu, au tiers suggéré d'un autre, n'ouvre rien ;
	 * le nom écrit dans le libellé n'ouvre rien non plus au-delà de trente jours, ni pour un ticket.
	 */
	public function testWithoutTheNameInTheLabelTheWindowStaysClosed(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$eCashflow = $this->createCashflowOf(-$amount, self::DATE_CARD, $this->createThirdParty(), self::MEMO_CARD);

		$eProof = $this->readProof($amount, $eThirdParty, thirdPartyName: $eThirdParty['name']);

		$this->assertEquals([], $this->getProposed($eProof), 'sans le nom dans le libellé, l\'opération d\'un autre tiers n\'est pas proposée huit jours avant');

		$eCashflowSearched = $this->getSearched($eProof, $eCashflow);

		$this->assertFalse($eCashflowSearched['eSuggestion']['reason']->value(\preaccounting\Suggestion::DATE), 'la date ne compte pas');
		$this->assertEquals(1, $eCashflowSearched['eSuggestion']['confidence'], 'le montant seul');

		$amount = $this->getAmount();

		$this->createCashflowOf(-$amount, self::DATE_BEFORE_OUT, $this->createThirdParty(), 'Paiement par carte x0000 '.$eThirdParty['name']);

		$eProof = $this->readProof($amount, $eThirdParty, thirdPartyName: $eThirdParty['name']);

		$this->assertEquals([], $this->getProposed($eProof), 'le nom dans le libellé n\'ouvre rien trente et un jours avant');

		$amount = $this->getAmount();

		$this->createCashflowOf(-$amount, self::DATE_BEFORE, $this->createThirdParty(), 'Paiement par carte x0000 '.$eThirdParty['name']);

		$eProof = $this->readProof($amount, $eThirdParty, nature: Proof::RECEIPT, thirdPartyName: $eThirdParty['name']);

		$this->assertEquals([], $this->getProposed($eProof), 'ni pour un ticket');

	}

	public function testWithoutTheThirdPartyNothingIsProposed(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$this->createCashflowOf(-$amount, self::DATE_BEFORE, $this->createThirdParty());

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([], $this->getProposed($eProof), 'l\'opération d\'un autre tiers n\'est pas proposée vingt-cinq jours avant');

		$amount = $this->getAmount();

		$this->createCashflowOf(-$amount, self::DATE_BEFORE, new \thirdParty\ThirdParty());

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([], $this->getProposed($eProof), 'ni celle qui n\'a pas de tiers suggéré');

		$amount = $this->getAmount();

		$this->createCashflowOf(-$amount, self::DATE_BEFORE, new \thirdParty\ThirdParty());

		$eProof = $this->readProof($amount, new \thirdParty\ThirdParty());

		$this->assertEquals([], $this->getProposed($eProof), 'deux tiers absents ne concordent pas');

	}

	public function testWrongAmountIsNotProposed(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$this->createCashflowOf(-$amount - 5, self::DATE_BEFORE, $eThirdParty);

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([], $this->getProposed($eProof), 'au tiers du justificatif mais à un autre montant, l\'opération n\'est pas proposée');

		$amount = $this->getAmount();

		$this->createCashflowOf(-$amount + 0.01, self::DATE_BEFORE, $eThirdParty);

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([], $this->getProposed($eProof), 'à un centime, la fenêtre du tiers ne s\'ouvre pas');

	}

	public function testAReceiptKeepsItsWindow(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$this->createCashflowOf(-$amount, self::DATE_BEFORE, $eThirdParty);

		$eProof = $this->readProof($amount, $eThirdParty, nature: Proof::RECEIPT);

		$this->assertEquals([], $this->getProposed($eProof), 'un ticket garde sa fenêtre, même au montant exact et au tiers');

	}

	public function testBeyondThirtyDaysIsNotProposed(): void {

		$amount = $this->getAmount();
		$eThirdParty = $this->createThirdParty();

		$this->createCashflowOf(-$amount, self::DATE_BEFORE_OUT, $eThirdParty);

		$eProof = $this->readProof($amount, $eThirdParty);

		$this->assertEquals([], $this->getProposed($eProof), 'trente et un jours avant la facture, l\'opération n\'est pas proposée');

	}

	private function createCashflowOf(float $amount, string $date, \thirdParty\ThirdParty $eThirdParty, string $memo = 'VIREMENT EMIS'): \bank\Cashflow {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, $amount, $memo, $date);

		if($eThirdParty->notEmpty()) {
			$eCashflow['suggestedThirdParty'] = $eThirdParty;
			\bank\CashflowLib::update($eCashflow, ['suggestedThirdParty']);
		}

		return $eCashflow;

	}

	private function readProof(float $amount, \thirdParty\ThirdParty $eThirdParty, ?string $number = NULL, string $nature = Proof::INVOICE, ?string $thirdPartyName = NULL): Proof {

		$eProof = $this->depositOk();

		$eProof['reading'] = Proof::READ;
		$eProof['nature'] = $nature;
		$eProof['amount'] = $amount;
		$eProof['date'] = self::DATE_PROOF;
		$eProof['currency'] = 'EUR';
		$eProof['thirdParty'] = $eThirdParty;
		$eProof['number'] = $number;
		$eProof['thirdPartyName'] = $thirdPartyName;

		// Sans build() : il vérifierait chaque valeur comme « Compléter » la saisit, dont l'accord du signe du montant avec la nature, ce que `Complete.t.php` éprouve ; le cas veut une lecture faite, avec sa nature et son tiers.
		ProofLib::update($eProof, ['reading', 'nature', 'amount', 'date', 'currency', 'thirdParty', 'number', 'thirdPartyName']);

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

	/** La liste à la main des opérations bancaires, sans recherche. */
	private function getListed(Proof $eProof): \Collection {

		return CashflowLib::getCandidates($eProof, ProofLib::getSearch(''));

	}

	private function getSuggestion(Proof $eProof, \bank\Cashflow $eCashflow): Suggestion {

		// La note d'une proposition se pose à la lecture, comme sur la fiche
		SuggestionLib::fillProofs(new \Collection([$eProof['id'] => $eProof]));

		$cSuggestion = $eProof['cSuggestion']->find(fn(Suggestion $eSuggestion) => (
			$eSuggestion['source'] === Suggestion::CASHFLOW and
			$eSuggestion['cashflow']->is($eCashflow)
		));

		$this->assertEquals(1, $cSuggestion->count(), 'contrôle du décor : une proposition pour l\'opération');

		return $cSuggestion->first();

	}

	/** L'opération telle que la liste à la main la note quand on la cherche par son montant. */
	private function getSearched(Proof $eProof, \bank\Cashflow $eCashflow): \bank\Cashflow {

		$cCashflow = CashflowLib::getCandidates($eProof, ProofLib::getSearch(number_format(abs($eCashflow['amount']), 2, ',', '')));

		$this->assertTrue($cCashflow->offsetExists($eCashflow['id']), 'contrôle du décor : la recherche par montant trouve l\'opération');

		return $cCashflow[$eCashflow['id']];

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

		$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => 'Quenouille Fenêtre '.random_int(100000, 999999)]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

}
?>
