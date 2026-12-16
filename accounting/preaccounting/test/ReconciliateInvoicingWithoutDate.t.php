<?php
namespace preaccounting;

/**
 * Une facture électronique émise n'a de date qu'au retour de son fichier depuis la plateforme agréée
 * (`Invoicing.date` nullable, posée par `CiiRead`) : pendant ce délai, son règlement est déjà proposé
 * au rapprochement, et l'écran qui le montre s'affiche, la facture sans date.
 *
 * Le test passe par ce que prépare la page (`ReconciliateLib::getWaiting()`) puis rend la liste, du
 * bureau et du téléphone : c'est le rendu qui levait.
 *
 * Lancement : dev/test package=preaccounting file=ReconciliateInvoicingWithoutDate
 */
class ReconciliateInvoicingWithoutDateTest extends \bank\BankFixtureTest {

	const AMOUNT = 87.13;

	public function init(): void {

		parent::init();

		// L'écran lit la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	public function testInvoicingWithoutDateIsShown(): void {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		// Sans build() : une facture électronique s'écrit depuis la plateforme, jamais depuis un formulaire
		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::OUT,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => NULL,
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => $this->getThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => self::AMOUNT,
			'priceIncludingVat' => self::AMOUNT,
			'netPriceIncludingVat' => self::AMOUNT,
			'paymentAmount' => self::AMOUNT,
			'paymentStatus' => \invoicing\Invoicing::PAID,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_APPROVED,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		// Sans build() : le règlement d'une facture électronique s'écrit par sa synchronisation
		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'amountIncludingVat' => self::AMOUNT,
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => \Clock::date(),
		]);

		\payment\Payment::model()->insert($ePayment);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, self::AMOUNT, 'VIR '.$eInvoicing['number']);

		SuggestionLib::createSuggestion(new Suggestion([
			'cashflow' => $eCashflow,
			'invoicing' => $eInvoicing,
			'invoice' => new \selling\Invoice(),
			'payment' => $ePayment,
			'paymentMethod' => $this->getMethod(),
			'reason' => new \Set(Suggestion::REFERENCE | Suggestion::AMOUNT),
			'weight' => 200,
			'confidence' => 4,
			'source' => Suggestion::INVOICING,
			'status' => Suggestion::WAITING,
		]), TRUE);

		$waiting = ReconciliateLib::getWaiting($this->eStructure, 'all');

		$cCashflow = $waiting['cCashflow'];

		if($this->assertTrue($cCashflow->offsetExists($eCashflow['id']), 'le mouvement est proposé') === FALSE) {
			return;
		}

		$eSuggestionWaiting = $cCashflow[$eCashflow['id']]['cSuggestionPreaccounting']->first();
		$this->assertEquals(NULL, $eSuggestionWaiting['invoicing']['date'], 'la proposition porte la facture sans date');

		// Ce que la page pose avant de rendre (`page/reconciliate.p.php`)
		foreach($cCashflow as $eCashflowWaiting) {

			$eCashflowWaiting['reconciliateAmount'] = $eCashflowWaiting['amount'];

			foreach($eCashflowWaiting['cSuggestionPreaccounting'] as $eSuggestion) {
				$eSuggestion['reconciliateAmount'] = ReconciliateLib::getSuggestionAmount($eSuggestion);
				$eSuggestion['amountGap'] = ReconciliateLib::hasAmountGap($eSuggestion);
				$eSuggestion['cMethod'] = $eSuggestion->isPurchase() ? \payment\MethodLib::getForPurchase($this->eStructure) : \payment\MethodLib::getByStructure($this->eStructure, FALSE);
				\preaccounting\SuggestionLib::preparePaymentRecorded(new \Collection([$eSuggestion]));
			}

		}

		foreach($waiting['cCash'] as $eCash) {
			$eCash['reconciliateAmount'] = $eCash->getSignedAmountIncludingVat();
		}

		try {
			new ReconciliateUi()->list($this->eStructure, $cCashflow, $waiting['cCash'], 1);
			$error = NULL;
		} catch(\TypeError $e) {
			$error = $e->getMessage();
		}

		$this->assertEquals(NULL, $error, 'l\'écran s\'affiche avec une facture électronique sans date');

	}

}
