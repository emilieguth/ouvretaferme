<?php
namespace preaccounting;

/**
 * Un avoir se voit suggérer le mouvement qui le rembourse, c'est à dire celui du sens opposé à celui
 * de son document : un avoir d'achat appelle un crédit, un avoir de vente un débit.
 *
 * `calculateForCashflow()` cherchait les factures électroniques par le rôle commercial seul
 * (`applyDirection(DEBIT ? IN : OUT)`), et `weightCashflow()` redonnait un signe au reste à payer par
 * `isBuyer()`. Les deux disent qui vend et qui achète, pas dans quel sens l'argent va : un avoir
 * était donc cherché en face du mouvement opposé au sien, donc nulle part. Le sens vient désormais de
 * `Invoicing::isIncomingFlow()` et de sa forme SQL `InvoicingLib::getFlowCondition()`.
 *
 * Deux avoirs coexistent en base et sont éprouvés tous les deux : celui que la norme prévoit, typé
 * 381 et stocké en positif, et celui qu'un émetteur envoie typé 380 avec des totaux négatifs
 * (SGT26027100013796, reçue le 15/09/2026).
 *
 * Chaque cas se joue aussi sur une facture ordinaire, qui marchait déjà : le témoin prouve que le
 * test sait produire une suggestion, et qu'il ne la doit pas au hasard du décor.
 *
 * Lancement : dev/test package=preaccounting file=SuggestionCreditNote
 */
class SuggestionCreditNoteTest extends \bank\BankFixtureTest {

	const AMOUNT = 20.44;

	/** Le type que la norme réserve à l'avoir, et celui de la facture ordinaire. */
	const CREDIT_NOTE = 381;
	const ORDINARY = 380;

	public function init(): void {

		parent::init();

		// Les suggestions lisent la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	/**
	 * Le tiers des factures posées, monté par le test et chargé en entier : les suggestions pèsent son
	 * nom contre le libellé du mouvement, quand le décor partagé ne charge du premier tiers de la
	 * structure que son identifiant.
	 */
	protected function getThirdParty(): \thirdParty\ThirdParty {

		return $this->once('thirdPartySuggestionCreditNote', function() {

			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Tiers des avoirs '.uniqid(),
			]);

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

		});

	}

	private function createInvoicing(string $direction, int $type, float $price, array $values = []): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing($values + [
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => $direction,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => $type,
			'date' => date('Y-m-d'),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => match($direction) {
				\invoicing\Invoicing::IN => $this->getThirdParty(),
				\invoicing\Invoicing::OUT => new \thirdParty\ThirdParty(),
			},
			'buyer' => match($direction) {
				\invoicing\Invoicing::IN => new \thirdParty\ThirdParty(),
				\invoicing\Invoicing::OUT => $this->getThirdParty(),
			},
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'netPriceIncludingVat' => $price,
			'paymentAmount' => NULL,
			'paymentStatus' => NULL,
			'hasVat' => FALSE,
			'vat' => 0.0,
			// Hors des statuts de acceptPaymentSent() : rapprocher une facture approuvée émet un fr:211
			// vers la PA, que la structure de test ne peut pas joindre, et aucun cas d'ici n'en dit rien
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_SENT,
			'visible' => TRUE,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	/** Le mouvement dont le libellé porte le numéro de la facture, seul lien entre les deux. */
	private function isSuggested(\invoicing\Invoicing $eInvoicing, string $cashflowType): bool {

		$amount = ($cashflowType === \bank\Cashflow::DEBIT) ? -1 * self::AMOUNT : self::AMOUNT;

		$eCashflow = $this->createBankCashflow($cashflowType, $amount, 'VIR '.$eInvoicing['number']);

		SuggestionLib::calculateForCashflow($this->eStructure, $eCashflow, TRUE);

		return Suggestion::model()
			->whereCashflow($eCashflow)
			->whereInvoicing($eInvoicing)
			->exists();

	}

	public function testACreditNoteIsSuggestedOnTheMovementThatRefundsIt(): void {

		$eInvoicingPurchaseCreditNote = $this->createInvoicing(\invoicing\Invoicing::IN, self::CREDIT_NOTE, self::AMOUNT);
		$this->assertTrue($this->isSuggested($eInvoicingPurchaseCreditNote, \bank\Cashflow::CREDIT), 'un crédit se voit suggérer l\'avoir d\'achat qu\'il rembourse');

		$eInvoicingSaleCreditNote = $this->createInvoicing(\invoicing\Invoicing::OUT, self::CREDIT_NOTE, self::AMOUNT);
		$this->assertTrue($this->isSuggested($eInvoicingSaleCreditNote, \bank\Cashflow::DEBIT), 'un débit se voit suggérer l\'avoir de vente qu\'il rembourse');

		$eInvoicingPurchase = $this->createInvoicing(\invoicing\Invoicing::IN, self::ORDINARY, self::AMOUNT);
		$this->assertTrue($this->isSuggested($eInvoicingPurchase, \bank\Cashflow::DEBIT), 'un débit se voit toujours suggérer la facture reçue qu\'il règle');

		$eInvoicingSale = $this->createInvoicing(\invoicing\Invoicing::OUT, self::ORDINARY, self::AMOUNT);
		$this->assertTrue($this->isSuggested($eInvoicingSale, \bank\Cashflow::CREDIT), 'un crédit se voit toujours suggérer la facture émise qu\'il encaisse');

	}

	/** Le pendant du cas précédent : ce qui est proposé d'un côté ne l'est pas de l'autre. */
	public function testACreditNoteIsNotSuggestedOnTheSideOfItsDocument(): void {

		$eInvoicingPurchaseCreditNote = $this->createInvoicing(\invoicing\Invoicing::IN, self::CREDIT_NOTE, self::AMOUNT);
		$this->assertFalse($this->isSuggested($eInvoicingPurchaseCreditNote, \bank\Cashflow::DEBIT), 'un débit ne se voit pas suggérer un avoir d\'achat, qui rembourse au lieu de réclamer');

		$eInvoicingSaleCreditNote = $this->createInvoicing(\invoicing\Invoicing::OUT, self::CREDIT_NOTE, self::AMOUNT);
		$this->assertFalse($this->isSuggested($eInvoicingSaleCreditNote, \bank\Cashflow::CREDIT), 'un crédit ne se voit pas suggérer un avoir de vente');

		$eInvoicingPurchase = $this->createInvoicing(\invoicing\Invoicing::IN, self::ORDINARY, self::AMOUNT);
		$this->assertFalse($this->isSuggested($eInvoicingPurchase, \bank\Cashflow::CREDIT), 'un crédit ne se voit pas suggérer une facture reçue');

	}

	/**
	 * L'avoir que la norme ne décrit pas : typé comme une facture ordinaire, mais à totaux négatifs.
	 * Son sens ne se lit que sur le signe, le type ne disant rien.
	 */
	public function testACreditNoteStoredNegativeIsSuggestedLikeTheOthers(): void {

		$eInvoicingNegative = $this->createInvoicing(\invoicing\Invoicing::IN, self::ORDINARY, -1 * self::AMOUNT);

		$this->assertEquals(-1 * self::AMOUNT, $eInvoicingNegative['netPriceIncludingVat'], 'le décor porte bien des totaux négatifs, sans quoi le cas n\'éprouverait rien');
		$this->assertTrue($this->isSuggested($eInvoicingNegative, \bank\Cashflow::CREDIT), 'un crédit se voit suggérer l\'avoir envoyé en négatif sous un type de facture');

	}

	/**
	 * Le reste doit aller dans le sens du document : une facture réglée au delà reste écartée, et un
	 * avoir remboursé au delà aussi. C'est ce que le signe du montant recherché faisait avant que la
	 * comparaison ne passe en valeur absolue pour trouver les achats.
	 */
	public function testADocumentSettledBeyondItsAmountStaysOutOfTheSuggestions(): void {

		$eInvoicingOverRefunded = $this->createInvoicing(\invoicing\Invoicing::IN, self::CREDIT_NOTE, self::AMOUNT, [
			'paymentAmount' => 2 * self::AMOUNT,
			'paymentStatus' => \invoicing\Invoicing::OVERPAID,
		]);

		$this->assertFalse($this->isSuggested($eInvoicingOverRefunded, \bank\Cashflow::CREDIT), 'un avoir déjà remboursé au delà de son montant ne se voit rien suggérer');

		$eInvoicingCreditNote = $this->createInvoicing(\invoicing\Invoicing::IN, self::CREDIT_NOTE, self::AMOUNT);
		$this->assertTrue($this->isSuggested($eInvoicingCreditNote, \bank\Cashflow::CREDIT), 'le même avoir non remboursé se voit bien suggérer le crédit : c\'est le règlement qui l\'écartait, pas le décor');

	}

	/**
	 * Valider la suggestion d'un avoir écrit un rapprochement, et son règlement porte le signe du
	 * document : `PaymentTransactionLib::recalculate()` somme les règlements pour les comparer à
	 * `Invoicing::getRequiredAmount()`, du signe du net, les deux signes doivent donc concorder.
	 */
	public function testValidatingTheSuggestionOfACreditNoteWritesItsReconciliation(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eInvoicingCreditNote = $this->createInvoicing(\invoicing\Invoicing::IN, self::CREDIT_NOTE, self::AMOUNT);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, self::AMOUNT, 'VIR '.$eInvoicingCreditNote['number']);

		SuggestionLib::calculateForCashflow($this->eStructure, $eCashflow, TRUE);

		$eSuggestion = Suggestion::model()
			->select(Suggestion::getSelection())
			->whereCashflow($eCashflow)
			->whereInvoicing($eInvoicingCreditNote)
			->get();

		if($this->assertTrue($eSuggestion->notEmpty(), 'la suggestion de l\'avoir existe avant d\'être validée') === FALSE) {
			return;
		}

		$eReconciliation = \bank\ReconciliationLib::createForSuggestion($eSuggestion);

		$this->assertTrue($eReconciliation->notEmpty(), 'valider la suggestion écrit le rapprochement');
		$this->assertEquals(self::AMOUNT, $eReconciliation['amount'], 'le rapprochement porte le montant du crédit');

		$ePayment = \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereInvoicing($eInvoicingCreditNote)
			->whereCashflow($eCashflow)
			->get();

		$this->assertTrue($ePayment->notEmpty(), 'le rapprochement a créé le règlement de l\'avoir');
		$this->assertEquals(self::AMOUNT, $ePayment['amountIncludingVat'], 'le règlement porte le signe de son document, positif comme l\'avoir stocké');

	}

}
?>
