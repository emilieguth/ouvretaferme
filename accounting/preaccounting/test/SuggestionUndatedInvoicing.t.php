<?php
namespace preaccounting;

/**
 * Une facture électronique arrivée sans date se voit peser comme les autres, sans faire tomber le
 * calcul des suggestions.
 *
 * `invoicing\Invoicing.date` est nullable, au contraire de celle d'une facture de vente, et une
 * facture dont la synchronisation n'est pas allée à son terme arrive sans date — c'est l'un des deux
 * cas que `InvoicingLib::whereNotSynchronized()` redemande. `weightCashflow()` passait cette date à
 * `util\DateLib::interval()`, typée `string` : l'envoi d'une facture au PDP levait un `TypeError`
 * dans la foulée de la synchronisation, avant que la moindre suggestion ne soit écrite (remonté le
 * 19/09/2026 sur `selling/invoice:doSendInvoicing`, 3 factures sans date sur 325 en base de dev).
 *
 * Deux cas, et le second est le témoin du premier : sans date, la pesée aboutit toujours mais ne
 * porte plus la raison DATE, que la même facture datée du jour porte.
 *
 * Lancement : dev/test package=preaccounting file=SuggestionUndatedInvoicing
 */
class SuggestionUndatedInvoicingTest extends \bank\BankFixtureTest {

	const AMOUNT = 31.17;

	public function init(): void {

		parent::init();

		// Les suggestions lisent la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	private function createInvoicing(?string $date): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::OUT,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => $date,
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => $this->getThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => self::AMOUNT,
			'priceIncludingVat' => self::AMOUNT,
			'netPriceIncludingVat' => self::AMOUNT,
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
	private function getSuggestion(\invoicing\Invoicing $eInvoicing): Suggestion {

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, self::AMOUNT, 'VIR '.$eInvoicing['number']);

		SuggestionLib::calculateForElement($this->eStructure, \invoicing\InvoicingLib::getById($eInvoicing['id']));

		return Suggestion::model()
			->select(['reason', 'weight'])
			->whereCashflow($eCashflow)
			->whereInvoicing($eInvoicing)
			->get();

	}

	public function testAnUndatedInvoicingIsStillSuggested(): void {

		$eInvoicing = $this->createInvoicing(NULL);

		$this->assertEquals(NULL, \invoicing\InvoicingLib::getById($eInvoicing['id'])['date'], 'le décor porte bien une facture sans date, sans quoi le cas n\'éprouverait rien');
		$this->assertTrue($this->getSuggestion($eInvoicing)->notEmpty(), 'une facture sans date se voit suggérer le mouvement qui porte son numéro');

	}

	public function testAnUndatedInvoicingIsNotWeightedOnItsDate(): void {

		$eSuggestionUndated = $this->getSuggestion($this->createInvoicing(NULL));
		$eSuggestionDated = $this->getSuggestion($this->createInvoicing(date('Y-m-d')));

		$this->assertTrue($eSuggestionDated->notEmpty() and ($eSuggestionDated['reason']->get() & Suggestion::DATE) > 0, 'la même facture datée du jour est pesée sur sa date : le cas sait voir la différence');
		$this->assertEquals(0, $eSuggestionUndated['reason']->get() & Suggestion::DATE, 'la facture sans date n\'est pas pesée sur sa date');
		$this->assertTrue($eSuggestionDated['weight'] > $eSuggestionUndated['weight'], 'la date pèse, et son absence ne fait perdre que ce poids là');

	}

}
?>
