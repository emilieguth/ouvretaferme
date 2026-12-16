<?php
namespace bank;

/**
 * Chaque opération que la fiche d'une facture électronique propose porte l'indice et les critères que la
 * notation des propositions de la précomptabilité lui donne (`\preaccounting\SuggestionLib::weightCashflow()`) :
 * sans proposition en base, ce que `calculateForElement()` écrirait pour la même paire, et avec une proposition en
 * attente, ce qu'elle a enregistré. La plus sûre passe en tête. Sans recherche, une opération sans proposition se
 * liste à partir de l'indice de la fiche d'un justificatif, une proposition en attente quel que soit le sien.
 *
 * Lancement : dev/test package=bank file=ReconciliationInvoicingRating
 */
class ReconciliationInvoicingRatingTest extends ReconciliationFixtureTest {

	public function testRatingAsSuggestion(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);

		$eCashflowNamed = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'Prélèvement '.$this->getThirdParty()['name'].' '.$eInvoicing['number']);
		$eCashflowAnonymous = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'Prélèvement sans nom');
		$eCashflowThree = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'Prélèvement '.$eInvoicing['number']);

		$eInvoicingPending = ReconciliationLib::getPendingInvoicing($eInvoicing['id']);

		// Sans recherche, seule une opération notée au moins comme sur la fiche d'un justificatif se propose (`\proof\CandidateLib::CONFIDENCE_MIN`)
		$listed = ReconciliationLib::getCashflowsForInvoicing($eInvoicingPending, \proof\ProofLib::getSearch(''), 0.0)->getIds();

		$this->assertTrue(in_array($eCashflowNamed['id'], $listed), 'l\'opération qui nomme le vendeur et la facture ne se propose pas sans recherche');
		$this->assertFalse(in_array($eCashflowAnonymous['id'], $listed), 'l\'opération notée 2 se propose sans recherche');
		$this->assertTrue(in_array($eCashflowThree['id'], $listed), 'l\'opération notée 3 ne se propose pas sans recherche');

		// La recherche rend les trois, notées
		$cCashflow = ReconciliationLib::getCashflowsForInvoicing($eInvoicingPending, \proof\ProofLib::getSearch('Prélèvement'), 0.0);

		$rated = $cCashflow->makeArray(fn(Cashflow $eCashflow, &$key) => [$key = $eCashflow['id'], $eCashflow['eSuggestionRated']][1]);

		if($this->assertTrue(isset($rated[$eCashflowNamed['id']], $rated[$eCashflowAnonymous['id']]), 'la recherche ne rend pas les deux opérations au montant de la facture') === FALSE) {
			return;
		}

		$this->assertEquals(2, $rated[$eCashflowAnonymous['id']]['confidence'], 'contrôle du décor : l\'opération sans nom est notée 2');
		if($this->assertTrue(isset($rated[$eCashflowThree['id']]), 'la recherche ne rend pas l\'opération qui ne cite que la facture')) {
			$this->assertEquals(3, $rated[$eCashflowThree['id']]['confidence'], 'contrôle du décor : l\'opération qui ne cite que la facture est notée 3');
		}

		$this->assertTrue($rated[$eCashflowNamed['id']]['confidence'] > $rated[$eCashflowAnonymous['id']]['confidence'], 'l\'opération qui nomme le vendeur et la facture n\'a pas un indice plus haut');
		$this->assertEquals([$eCashflowNamed['id'], $eCashflowAnonymous['id']], array_values(array_intersect($cCashflow->getIds(), [$eCashflowNamed['id'], $eCashflowAnonymous['id']])), 'la plus sûre ne passe pas en tête');

		foreach([\preaccounting\Suggestion::THIRD_PARTY, \preaccounting\Suggestion::REFERENCE, \preaccounting\Suggestion::AMOUNT] as $reason) {
			$this->assertTrue(($rated[$eCashflowNamed['id']]['reason']->get() & $reason) > 0, 'un critère manque à l\'opération qui nomme le vendeur et la facture ('.$reason.')');
		}

		$this->assertFalse($rated[$eCashflowNamed['id']]['amountGap'], 'un montant exact se dit à l\'écart');

		// La même paire, notée par le calcul des propositions, qui l'écrit
		\preaccounting\SuggestionLib::calculateForElement($this->eStructure, \invoicing\InvoicingLib::getById($eInvoicing['id']));

		$eSuggestion = \preaccounting\Suggestion::model()
			->select(['reason', 'confidence'])
			->whereInvoicing($eInvoicing)
			->whereCashflow($eCashflowNamed)
			->get();

		if($this->assertTrue($eSuggestion->notEmpty(), 'le calcul des propositions ne retient pas la paire') === FALSE) {
			return;
		}

		$this->assertEquals($eSuggestion['confidence'], $rated[$eCashflowNamed['id']]['confidence'], 'la fiche ne note pas comme le calcul des propositions');
		$this->assertEquals($eSuggestion['reason']->get(), $rated[$eCashflowNamed['id']]['reason']->get(), 'la fiche ne retient pas les critères du calcul des propositions');

	}

	/**
	 * Une proposition de la précomptabilité en attente se liste sans recherche quel que soit son indice, comme la page
	 * des rapprochements la propose : le seuil n'écarte que les opérations sans proposition.
	 */
	public function testSuggestionUnderThreshold(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'Prélèvement sans nom');

		$getListed = fn(string $search) => ReconciliationLib::getCashflowsForInvoicing(ReconciliationLib::getPendingInvoicing($eInvoicing['id']), \proof\ProofLib::getSearch($search), 0.0)
			->makeArray(fn(Cashflow $eCashflowListed, &$key) => [$key = $eCashflowListed['id'], $eCashflowListed][1]);

		// Contre-épreuve : sans proposition, l'opération notée 2, que la recherche rend avec sa note, ne se liste pas sans recherche
		$searched = $getListed('sans nom');

		if($this->assertTrue(isset($searched[$eCashflow['id']]), 'la recherche ne rend pas l\'opération sans proposition')) {
			$this->assertEquals(2, $searched[$eCashflow['id']]['eSuggestionRated']['confidence'], 'contrôle du décor : l\'opération sans proposition est notée 2');
		}

		$this->assertFalse(isset($getListed('')[$eCashflow['id']]), 'l\'opération notée 2 se propose sans recherche, sans proposition');

		// La proposition telle que le calcul l'écrit (`SuggestionLib::createSuggestion()`), au montant exact et à la date
		$eSuggestion = new \preaccounting\Suggestion([
			'cashflow' => $eCashflow,
			'invoicing' => $eInvoicing,
			'source' => \preaccounting\Suggestion::INVOICING,
			'paymentMethod' => $this->getMethod(),
			'reason' => new \Set(\preaccounting\Suggestion::AMOUNT | \preaccounting\Suggestion::DATE),
			'weight' => 60,
			'confidence' => 2,
		]);
		\preaccounting\SuggestionLib::createSuggestion($eSuggestion, TRUE);

		$listed = $getListed('');

		if($this->assertTrue(isset($listed[$eCashflow['id']]), 'la proposition d\'indice 2 ne se liste pas sans recherche')) {
			$this->assertEquals('suggestion', $listed[$eCashflow['id']]['reconciliationGesture'], 'l\'opération ne se propose pas par sa proposition');
			$this->assertEquals(2, $listed[$eCashflow['id']]['eSuggestionRated']['confidence'], 'la proposition ne garde pas son indice');
		}

	}

	/**
	 * Un règlement annoncé par virement n'a rien encaissé : le calcul des propositions ne lui lit pas de moyen, et la fiche
	 * ne compte pas le critère du moyen de paiement à une opération dont le libellé dit « Virement ».
	 */
	public function testRatingWithAnnouncedPayment(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::TRANSFER);

		// Le règlement que la plateforme annonce, sans montant ni encaissement, posé tel quel : aucun formulaire ne l'écrit
		$ePaymentAnnounced = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'amountIncludingVat' => NULL,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => \payment\Payment::NOT_PAID,
		]);

		\payment\Payment::model()->insert($ePaymentAnnounced);

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'Virement '.$this->getThirdParty()['name'].' '.$eInvoicing['number']);

		$cCashflow = ReconciliationLib::getCashflowsForInvoicing(ReconciliationLib::getPendingInvoicing($eInvoicing['id']), \proof\ProofLib::getSearch(''), 0.0);
		$rated = $cCashflow->makeArray(fn(Cashflow $eCashflowRated, &$key) => [$key = $eCashflowRated['id'], $eCashflowRated['eSuggestionRated']][1]);

		if($this->assertTrue(isset($rated[$eCashflow['id']]), 'le virement au montant de la facture ne se propose pas') === FALSE) {
			return;
		}

		\preaccounting\SuggestionLib::calculateForElement($this->eStructure, \invoicing\InvoicingLib::getById($eInvoicing['id']));

		$eSuggestion = \preaccounting\Suggestion::model()
			->select(['reason', 'confidence'])
			->whereInvoicing($eInvoicing)
			->whereCashflow($eCashflow)
			->get();

		if($this->assertTrue($eSuggestion->notEmpty(), 'le calcul des propositions ne retient pas la paire') === FALSE) {
			return;
		}

		$this->assertEquals(0, $rated[$eCashflow['id']]['reason']->get() & \preaccounting\Suggestion::PAYMENT_METHOD, 'la fiche compte le moyen d\'un règlement annoncé');
		$this->assertEquals($eSuggestion['confidence'], $rated[$eCashflow['id']]['confidence'], 'la fiche ne note pas comme le calcul des propositions');
		$this->assertEquals($eSuggestion['reason']->get(), $rated[$eCashflow['id']]['reason']->get(), 'la fiche ne retient pas les critères du calcul des propositions');

	}

}
?>
