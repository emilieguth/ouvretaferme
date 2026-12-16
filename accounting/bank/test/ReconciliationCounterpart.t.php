<?php
namespace bank;

/**
 * Les contreparties d'un rapprochement bancaire quand la facture électronique et le règlement ne
 * vivent pas dans la même base.
 *
 * `ReconciliationLib::getCollectionForReconciliation()` proposait les factures électroniques d'un
 * client par jointure entre `invoicing` (base de la structure) et `sellingInvoice` (base commune),
 * et `getPaymentCollectionForReconciliation()` les règlements d'un tiers par la jointure inverse.
 * Une jointure entre les deux bases est interdite (.claude/rules/code.md, Sécurité multi-tenant) : chaque
 * liste lit désormais d'abord un côté, borné, et pose le résultat en liste d'identifiants.
 *
 * Le test pose une facture électronique et ce qui la relie à sa contrepartie, puis vérifie que la
 * liste la propose encore, et ne propose pas sa voisine.
 *
 * Lancement : dev/test package=bank file=ReconciliationCounterpart
 */
class ReconciliationCounterpartTest extends BankFixtureTest {

	private function createInvoicing(string $direction, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty(), bool $visible = TRUE): \invoicing\Invoicing {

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
			'buyer' => ($direction === \invoicing\Invoicing::OUT) ? $eThirdParty : new \thirdParty\ThirdParty(),
			'seller' => ($direction === \invoicing\Invoicing::IN) ? $eThirdParty : new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => 100.0,
			'priceIncludingVat' => 120.0,
			'netPriceIncludingVat' => 120.0,
			'hasVat' => TRUE,
			'vat' => 20.0,
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_SENT,
			'visible' => $visible,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		\invoicing\InvoicingLib::create($eInvoicing);

		return $eInvoicing;

	}

	private function createPayment(\invoicing\Invoicing $eInvoicing): \payment\Payment {

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'amountIncludingVat' => 120.0,
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => date('Y-m-d'),
		]);

		// Hors build() : le règlement d'une facture électronique naît de la synchronisation de la plateforme, qu'aucun geste du produit ne rejoue ici.
		\payment\Payment::model()->insert($ePayment);

		return $ePayment;

	}

	/**
	 * Un mouvement bancaire non persisté suffit à interroger les listes (`buildCashflow()`), du
	 * montant qui reste à rapprocher.
	 */
	private function buildReconciliation(string $type = Cashflow::CREDIT): Reconciliation {

		return new Reconciliation([
			'cashflow' => $this->buildCashflow($type, 120.0),
			'amount' => 120.0,
		]);

	}

	private function containsInvoicing(\Collection $cElement, \invoicing\Invoicing $eInvoicing): bool {

		return $cElement
			->find(fn($e) => $e instanceof \invoicing\Invoicing and $e->is($eInvoicing))
			->notEmpty();

	}

	private function containsPayment(\Collection $cPayment, \payment\Payment $ePayment): bool {

		return $cPayment->find(fn($e) => $e->is($ePayment))->notEmpty();

	}

	/**
	 * La facture électronique d'une facture de vente est proposée au client de cette facture, et
	 * seulement à lui : la liste se construit depuis la base commune, bornée par la structure.
	 */
	public function testCustomerInvoicingIsProposed(): void {

		// `getCustomer()` crée son client sans tiers : seule sa facture de vente le relie à une facture électronique
		$eInvoice = $this->createSellingInvoice(120.0);
		$eCustomer = \selling\CustomerLib::getById($eInvoice['customer']['id']);

		$eInvoicingOfCustomer = $this->createInvoicing(\invoicing\Invoicing::OUT);
		$eInvoicingOfNobody = $this->createInvoicing(\invoicing\Invoicing::OUT);

		// Hors build() : le lien vers la facture électronique vient de la synchronisation de la plateforme, aucun geste du produit ne l'écrit.
		\selling\Invoice::model()->update($eInvoice, ['invoicing' => $eInvoicingOfCustomer]);

		$cElement = ReconciliationLib::getCollectionForReconciliation($eCustomer, new \thirdParty\ThirdParty(), $this->buildReconciliation());

		$this->assertTrue($this->containsInvoicing($cElement, $eInvoicingOfCustomer), 'la facture électronique de la facture du client est proposée');
		$this->assertFalse($this->containsInvoicing($cElement, $eInvoicingOfNobody), 'une facture électronique sans facture de vente ne l\'est pas');

	}

	/** Un client sans tiers ni facture électronique n'a aucune contrepartie : la liste reste vide, sans requête inutile. */
	public function testCustomerWithoutCounterpartProposesNoInvoicing(): void {

		$eInvoice = $this->createSellingInvoice(120.0);
		$eCustomer = \selling\CustomerLib::getById($eInvoice['customer']['id']);

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::OUT);

		$cElement = ReconciliationLib::getCollectionForReconciliation($eCustomer, new \thirdParty\ThirdParty(), $this->buildReconciliation());

		$this->assertFalse($this->containsInvoicing($cElement, $eInvoicing), 'aucune facture électronique n\'est proposée à un client sans lien');

	}

	/**
	 * Le règlement d'une facture électronique d'un tiers est proposé pour ce tiers : la liste des
	 * factures se lit dans la base de la structure, le règlement se borne ensuite à cette liste.
	 * Une facture reçue se règle par un débit : c'est sur un débit qu'elle est proposée.
	 */
	public function testThirdPartyPaymentIsProposed(): void {

		$eThirdParty = \journal\HistoryFixtureTest::thirdParty('Tiers du décor '.uniqid());
		$eThirdPartyOther = \journal\HistoryFixtureTest::thirdParty('Autre tiers du décor '.uniqid());

		$ePayment = $this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN, $eThirdParty));
		$ePaymentHidden = $this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN, $eThirdParty, visible: FALSE));
		$ePaymentOther = $this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN, $eThirdPartyOther));

		$cPayment = ReconciliationLib::getPaymentCollectionForReconciliation(new \selling\Customer(), $eThirdParty, $this->buildReconciliation(Cashflow::DEBIT));

		$this->assertTrue($this->containsPayment($cPayment, $ePayment), 'le règlement de la facture reçue du tiers est proposé');
		$this->assertFalse($this->containsPayment($cPayment, $ePaymentHidden), 'celui d\'une facture non visible ne l\'est pas');
		$this->assertFalse($this->containsPayment($cPayment, $ePaymentOther), 'celui d\'un autre tiers non plus');

	}

	/**
	 * Le tiers acheteur d'une facture émise : un crédit lit cette colonne, un débit celle du vendeur,
	 * puisque nous ne sommes jamais nous-mêmes un tiers.
	 */
	public function testThirdPartyAsBuyerIsProposed(): void {

		$eThirdParty = \journal\HistoryFixtureTest::thirdParty('Tiers du décor '.uniqid());

		$ePayment = $this->createPayment($this->createInvoicing(\invoicing\Invoicing::OUT, $eThirdParty));

		$cPayment = ReconciliationLib::getPaymentCollectionForReconciliation(new \selling\Customer(), $eThirdParty, $this->buildReconciliation());

		$this->assertTrue($this->containsPayment($cPayment, $ePayment), 'le règlement de la facture émise au tiers est proposé');

	}

}
?>
