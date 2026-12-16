<?php
namespace preaccounting;

/**
 * Une facture électronique sans contrepartie connue se pèse sans avertissement.
 *
 * `invoicing\Invoicing.seller` et `.buyer` sont nullables : `SuperpdpBuilderLib::findThirdParty()`
 * rend un tiers vide quand la plateforme n'envoie pas la partie, ce que fait le squelette d'une
 * facture pas encore complète. Sans tiers ni facture de vente, `weightCashflow()` ne posait jamais
 * `$weight`, et la suite de la pesée levait « Undefined variable $weight » trois fois par mouvement
 * (vu le 24/09/2026 en lançant `pdp/InvoicingNotify`). Le poids valait NULL au lieu de zéro, sans
 * écrire de suggestion fausse : il n'y a aucune donnée à reprendre.
 *
 * Le cas convertit tout avertissement en exception pendant le calcul, faute de quoi le lanceur de
 * tests l'afficherait sans compter d'échec.
 *
 * Lancement : dev/test package=preaccounting file=SuggestionWithoutCounterpart
 */
class SuggestionWithoutCounterpartTest extends \bank\BankFixtureTest {

	const AMOUNT = 42.17;

	public function init(): void {

		parent::init();

		// Les suggestions lisent la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	public function testAnInvoicingWithoutCounterpartIsWeighedWithoutWarning(): void {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::OUT,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => date('Y-m-d'),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => self::AMOUNT,
			'priceIncludingVat' => self::AMOUNT,
			'netPriceIncludingVat' => self::AMOUNT,
			'paymentAmount' => NULL,
			'paymentStatus' => NULL,
			'hasVat' => FALSE,
			'vat' => 0.0,
			// Hors des statuts de acceptPaymentSent(), comme dans SuggestionUndatedInvoicing
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_SENT,
			'visible' => TRUE,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, self::AMOUNT, 'VIR '.$eInvoicing['number']);

		set_error_handler(fn(int $level, string $message, string $file, int $line) => throw new \ErrorException($message, 0, $level, $file, $line));

		try {
			SuggestionLib::calculateForElement($this->eStructure, \invoicing\InvoicingLib::getById($eInvoicing['id']));
			$warning = NULL;
		} catch(\ErrorException $e) {
			$warning = $e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')';
		} finally {
			restore_error_handler();
		}

		$this->assertEquals(NULL, $warning, 'la pesée d\'une facture sans contrepartie ne lève aucun avertissement');

		$eSuggestion = Suggestion::model()
			->select(['reason', 'weight'])
			->whereCashflow($eCashflow)
			->whereInvoicing($eInvoicing)
			->get();

		$this->assertTrue($eSuggestion->notEmpty(), 'le mouvement qui porte le numéro de la facture reste suggéré');

		if($eSuggestion->notEmpty()) {
			$this->assertEquals(0, $eSuggestion['reason']->get() & Suggestion::THIRD_PARTY, 'sans contrepartie, aucun nom n\'est reconnu dans le libellé');
		}

	}

	/**
	 * Une facture de vente envoyée à la plateforme : `SuperpdpBuilderLib::buildInvoiceSkeleton()` crée la
	 * facture électronique sans contrepartie, et sa création recalcule les suggestions des mouvements qui
	 * pointaient la facture de vente. La pesée prend alors le nom du client de la facture de vente, que
	 * les sélections de `calculateForCashflow()` ne chargeaient pas : `scoreNameMatch()` recevait NULL
	 * et l'envoi levait (vu en prod le 08/10/2026 sur `selling/invoice:doSendInvoicing`).
	 */
	public function testAnInvoicingWithoutCounterpartIsWeighedOnItsInvoiceCustomer(): void {

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => \invoicing\Invoicing::OUT,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => $eInvoice['number'],
			'type' => 380,
			'date' => date('Y-m-d'),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => $eInvoice,
			'priceExcludingVat' => self::AMOUNT,
			'priceIncludingVat' => self::AMOUNT,
			'netPriceIncludingVat' => self::AMOUNT,
			'paymentAmount' => NULL,
			'paymentStatus' => NULL,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_SENT,
			'visible' => TRUE,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::CREDIT, self::AMOUNT, 'VIR '.$eInvoice['customer']->getLegalName());

		try {
			SuggestionLib::calculateForCashflow($this->eStructure, \bank\CashflowLib::getById($eCashflow['id']), force: TRUE);
			$error = NULL;
		} catch(\TypeError $e) {
			$error = $e->getMessage();
		}

		$this->assertEquals(NULL, $error, 'la pesée lit le nom du client de la facture de vente');

		$eSuggestion = Suggestion::model()
			->select(['reason'])
			->whereCashflow($eCashflow)
			->whereInvoicing($eInvoicing)
			->get();

		if($this->assertTrue($eSuggestion->notEmpty(), 'le mouvement est suggéré pour la facture électronique')) {
			$this->assertEquals(Suggestion::THIRD_PARTY, $eSuggestion['reason']->get() & Suggestion::THIRD_PARTY, 'le nom du client est reconnu dans le libellé');
		}

	}

}
?>
