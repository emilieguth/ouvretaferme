<?php
namespace preaccounting;

/**
 * Une suggestion recalculée prend l'indice de ses nouveaux critères et le règlement qu'elle rapproche,
 * et non seulement ses critères.
 *
 * Le cas d'origine, page « Rapprocher » le 17/11/2026 : une facture de vente de 144,00 € face à un
 * virement du même montant et du même jour, cochée sur la date, le tiers, le montant et le moyen de
 * paiement, affichait l'indice 3 au lieu de 4. Une suggestion est unique par mouvement et document :
 * le calcul suivant tombe sur la ligne existante, dont `SuggestionLib::createSuggestion()` réécrivait
 * les critères et le poids, sans l'indice ni le règlement. Calculée avant que la facture porte son
 * règlement, elle gardait l'indice d'un calcul sans moyen de paiement, et aucun règlement : la page
 * lit alors le montant de la ligne dans le reste à payer du document, que le règlement a soldé.
 *
 * Le témoin est le premier calcul, sans règlement : il n'a pas le moyen de paiement, et son indice
 * est plus bas. Sans lui, l'égalité finale ne prouverait pas que le second calcul a changé quelque chose.
 *
 * Le chemin éprouvé est `calculateForCashflow()`, deux fois, comme le fait un calcul relancé.
 *
 * Lancement : dev/test package=preaccounting file=SuggestionConfidenceRecalculated
 */
class SuggestionConfidenceRecalculatedTest extends \bank\BankFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const AMOUNT = 144.00;

	public function init(): void {

		parent::init();

		// Les suggestions lisent la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	private function getSuggestion(\selling\Invoice $eInvoice, \bank\Cashflow $eCashflow): Suggestion {

		return Suggestion::model()
			->select(Suggestion::getSelection())
			->whereCashflow($eCashflow)
			->whereInvoice($eInvoice)
			->get();

	}

	public function testConfidenceFollowsTheCriteriaOnRecalculation(): void {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		// Pas de build() : le statut GENERATED est posé par la génération du PDF, qu'un test ne lance pas,
		// et c'est le seul que le calcul retienne pour une facture sans règlement.
		\selling\Invoice::model()->update($eInvoice, ['status' => \selling\Invoice::GENERATED]);
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, self::AMOUNT, 'VIR '.$this->getCustomer()['name'], \Clock::date());

		SuggestionLib::calculateForCashflow($this->eStructure, $eCashflow, TRUE);

		$eSuggestionBefore = $this->getSuggestion($eInvoice, $eCashflow);

		if($this->assertTrue($eSuggestionBefore->notEmpty(), 'témoin : la facture sans règlement est suggérée face au virement') === FALSE) {
			return;
		}

		$this->assertFalse($eSuggestionBefore['reason']->value(Suggestion::PAYMENT_METHOD), 'témoin : sans règlement, le moyen de paiement ne concorde pas');

		// Le règlement est marqué payé par virement, sans passer par le mouvement : la facture en porte
		// désormais un moyen, que le libellé du virement confirme.
		\payment\PaymentTransactionLib::createForTransaction($eInvoice, new \payment\Payment([
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => self::AMOUNT,
			'paidAt' => \Clock::date(),
		]));

		SuggestionLib::calculateForCashflow($this->eStructure, \bank\CashflowLib::getById($eCashflow['id']), TRUE);

		$eSuggestionAfter = $this->getSuggestion($eInvoice, $eCashflow);

		if($this->assertTrue($eSuggestionAfter->notEmpty(), 'la facture réglée reste suggérée face au virement') === FALSE) {
			return;
		}

		$this->assertEquals($eSuggestionBefore['id'], $eSuggestionAfter['id'], 'le second calcul retombe sur la même suggestion, chemin du doublon');
		$this->assertTrue($eSuggestionAfter['reason']->value(Suggestion::PAYMENT_METHOD), 'le second calcul ajoute le moyen de paiement aux critères');
		$this->assertTrue($eSuggestionAfter['payment']->is($this->getPaymentForReconciliation($eInvoice)), 'le second calcul pose le règlement en attente sur la suggestion');
		$this->assertTrue($eSuggestionBefore['confidence'] < $eSuggestionAfter['confidence'], 'l\'indice monte avec le critère ajouté ('.$eSuggestionBefore['confidence'].' avant, '.$eSuggestionAfter['confidence'].' après)');
		$this->assertEquals(
			SuggestionLib::computeConfidence($eSuggestionAfter['reason'], self::AMOUNT, self::AMOUNT),
			$eSuggestionAfter['confidence'],
			'l\'indice enregistré est celui des critères enregistrés'
		);

	}

}
