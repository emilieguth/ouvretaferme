<?php
namespace bank;

/**
 * Le rapprochement manuel d'un débit propose et accepte le règlement d'un achat saisi à la main.
 *
 * Un règlement de facture électronique est positif quel que soit le sens : 24 règlements d'achat en
 * dev le 11/09/2026, tous positifs, `PaymentTransactionLib::recalculate()` les additionnant pour les
 * comparer à `netPriceIncludingVat`. C'est le rôle de la structure qui dit si l'argent entre ou sort.
 * Deux endroits supposaient au contraire un règlement signé comme le mouvement :
 * - getPaymentCollectionForReconciliation() cherchait un règlement négatif face à un débit, et n'en
 *   proposait donc aucun ; face à un crédit, il proposait au contraire les règlements d'achat, le tiers
 *   y étant pris vendeur ou acheteur indifféremment ;
 * - le contrôle `payment.check` de Reconciliation::build() comparait 123,47 à un manquant de −123,47
 *   et refusait le règlement que l'utilisateur venait de choisir.
 *
 * Chaque cas d'achat se joue aussi sur une vente, qui marchait déjà.
 *
 * Lancement : dev/test package=bank file=ReconciliationPurchasePayment
 */
class ReconciliationPurchasePaymentTest extends BankFixtureTest {

	const AMOUNT = 123.47;

	public function init(): void {

		parent::init();

		// Le rapprochement lit la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	private function createInvoicing(string $direction): \invoicing\Invoicing {

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => $this->getPartner(),
			'direction' => $direction,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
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
			'priceExcludingVat' => self::AMOUNT,
			'priceIncludingVat' => self::AMOUNT,
			'netPriceIncludingVat' => self::AMOUNT,
			'hasVat' => FALSE,
			'vat' => 0.0,
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_APPROVED,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	/** Un règlement saisi à la main, en positif dans les deux sens comme en production. */
	private function createPayment(string $direction, float $amount = self::AMOUNT): \payment\Payment {

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $this->createInvoicing($direction),
			'structure' => $this->eStructure,
			'amountIncludingVat' => $amount,
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => date('Y-m-d'),
		]);

		\payment\Payment::model()->insert($ePayment);

		return $ePayment;

	}

	/** Un mouvement du relevé, sans compte : le rapprochement d'un règlement n'en lit aucun. */
	private function createInvoicingCashflow(string $type): Cashflow {

		$eCashflow = new Cashflow([
			'date' => date('Y-m-d'),
			'type' => $type,
			'amount' => match($type) {
				Cashflow::DEBIT => -1 * self::AMOUNT,
				Cashflow::CREDIT => self::AMOUNT,
			},
			'memo' => 'OPERATION DIVERSE',
			'import' => $this->getImport(),
			'status' => Cashflow::WAITING,
			'cashStatus' => Cashflow::WAITING,
			'isSuggestionCalculated' => TRUE,
			'isSuggestedMethodEdited' => FALSE,
			'createdAt' => date('Y-m-d H:i:s'),
			'updatedAt' => date('Y-m-d H:i:s'),
		]);

		Cashflow::model()->insert($eCashflow);

		return $eCashflow;

	}

	/** Le panneau de rapprochement ouvert sur le mouvement, pour le tiers de la facture. */
	private function isProposed(\payment\Payment $ePayment, Cashflow $eCashflow): bool {

		$eCashflow = CashflowLib::getById($eCashflow['id']);

		// Comme la page, qui lit la commission retenue sur le virement avant ses listes
		\proof\CashflowLib::fillCommission(new \Collection([$eCashflow]));

		$eReconciliation = new Reconciliation([
			'amount' => self::AMOUNT,
			'cashflow' => $eCashflow,
		]);

		return ReconciliationLib::getPaymentCollectionForReconciliation(new \selling\Customer(), $this->getThirdParty(), $eReconciliation)
			->find(fn($e) => $e instanceof \payment\Payment and $e->is($ePayment))
			->notEmpty();

	}

	/** Le règlement coché dans le panneau, tel que le formulaire le poste. */
	private function buildWithPayment(\payment\Payment $ePayment, Cashflow $eCashflow): \FailWatch {

		$fw = new \FailWatch();

		new Reconciliation(['source' => Reconciliation::INVOICING])->build(['cashflow', 'payment'], [
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
		]);

		return $fw;

	}

	public function testDebitProposesPurchasePayment(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$this->assertTrue($this->isProposed($this->createPayment(\invoicing\Invoicing::OUT), $this->createInvoicingCashflow(Cashflow::CREDIT)), 'un crédit se voit proposer le règlement d\'une vente');
		$this->assertTrue($this->isProposed($this->createPayment(\invoicing\Invoicing::IN), $this->createInvoicingCashflow(Cashflow::DEBIT)), 'un débit se voit proposer le règlement d\'un achat');

	}

	public function testCashflowProposesOnlyItsOwnDirection(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$this->assertFalse($this->isProposed($this->createPayment(\invoicing\Invoicing::OUT), $this->createInvoicingCashflow(Cashflow::DEBIT)), 'un débit ne se voit pas proposer le règlement d\'une vente');
		$this->assertFalse($this->isProposed($this->createPayment(\invoicing\Invoicing::IN), $this->createInvoicingCashflow(Cashflow::CREDIT)), 'un crédit ne se voit pas proposer le règlement d\'un achat');

	}

	public function testDebitAcceptsPurchasePayment(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$this->assertTrue($this->buildWithPayment($this->createPayment(\invoicing\Invoicing::OUT), $this->createInvoicingCashflow(Cashflow::CREDIT))->ok(), 'un crédit accepte le règlement d\'une vente');
		$this->assertTrue($this->buildWithPayment($this->createPayment(\invoicing\Invoicing::IN), $this->createInvoicingCashflow(Cashflow::DEBIT))->ok(), 'un débit accepte le règlement d\'un achat');

	}

	public function testDebitAcceptsWhatItCanCover(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$fw = $this->buildWithPayment($this->createPayment(\invoicing\Invoicing::IN, 100.0), $this->createInvoicingCashflow(Cashflow::DEBIT));
		$this->assertTrue($fw->ok(), 'un débit accepte le règlement d\'un achat plus petit que lui');

		$fw = $this->buildWithPayment($this->createPayment(\invoicing\Invoicing::IN, 150.0), $this->createInvoicingCashflow(Cashflow::DEBIT));
		$this->assertTrue($fw->has('Reconciliation::payment.reconcilable'), 'un débit refuse le règlement d\'un achat plus grand que lui');

		$fw = $this->buildWithPayment($this->createPayment(\invoicing\Invoicing::IN), $this->createInvoicingCashflow(Cashflow::CREDIT));
		$this->assertTrue($fw->has('Reconciliation::payment.reconcilable'), 'un crédit refuse le règlement d\'un achat');

	}

}
?>
