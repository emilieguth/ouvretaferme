<?php
namespace bank;

/**
 * Le rapprochement bancaire d'un avoir, qu'aucun mouvement ne pouvait atteindre.
 *
 * Le sens de l'argent se déduisait du rôle commercial seul : un crédit ne cherchait que des factures
 * de vente, un débit que des factures d'achat. Un avoir inverse le flux de son document, il était donc
 * cherché en face du mouvement opposé au sien, c'est à dire de rien. Cas vu sur une structure : un
 * avoir d'achat de 20,44 € et le crédit de 20,44 € qui le rembourse, impossibles à rapprocher.
 *
 * Trois choses en sortaient faussées, et chaque cas ci-dessous en éprouve une :
 * - la liste des factures proposées et celle des règlements, bornées par le rôle ;
 * - `Invoicing::acceptReconciliate()`, qui comparait un document négatif à zéro ;
 * - le signe du règlement créé, pris sur le mouvement alors que `recalculate()` le compare au document.
 *
 * Chaque cas se joue sur les deux écritures d'un avoir : celle que la norme prévoit (type 381, totaux
 * positifs) et celle qu'un émetteur envoie quand il l'ignore (type 380, totaux négatifs, la seule que
 * le parc porte au 17/09/2026). Une facture ordinaire les accompagne, dont le comportement ne bouge pas.
 *
 * Lancement : dev/test package=bank file=ReconciliationCreditNote
 */
class ReconciliationCreditNoteTest extends ReconciliationFixtureTest {

	private function isProposed(\invoicing\Invoicing $eInvoicing, string $type): bool {

		return ReconciliationLib::getCollectionForReconciliation(new \selling\Customer(), $this->getThirdParty(), $this->buildReconciliation($type))
			->find(fn($e) => $e instanceof \invoicing\Invoicing and $e->is($eInvoicing))
			->notEmpty();

	}

	private function isPaymentProposed(\payment\Payment $ePayment, string $type): bool {

		return ReconciliationLib::getPaymentCollectionForReconciliation(new \selling\Customer(), $this->getThirdParty(), $this->buildReconciliation($type))
			->find(fn($e) => $e->is($ePayment))
			->notEmpty();

	}

	/**
	 * La facture cochée dans le panneau, telle que le formulaire la poste : le montant y est toujours
	 * présenté en positif, et `Reconciliation::amount.tooHigh` lui rend le signe du mouvement.
	 */
	private function buildWithInvoicing(\invoicing\Invoicing $eInvoicing, Cashflow $eCashflow, float $amount = self::AMOUNT): \FailWatch {

		$fw = new \FailWatch();

		new Reconciliation(['source' => Reconciliation::INVOICING])->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::INVOICING,
			'cashflow' => $eCashflow['id'],
			'invoicing' => $eInvoicing['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => $amount,
		]);

		return $fw;

	}

	/** Le cas vu : l'avoir d'achat rembourse, donc il se cherche en face d'un crédit. */
	public function testAPurchaseCreditNoteIsProposedOnACredit(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicingTyped = $this->createInvoicing(\invoicing\Invoicing::IN, 381, self::AMOUNT);
		$eInvoicingSigned = $this->createInvoicing(\invoicing\Invoicing::IN, 380, -1 * self::AMOUNT);

		$this->assertTrue($this->isProposed($eInvoicingTyped, Cashflow::CREDIT), 'un avoir d\'achat typé est proposé sur un crédit');
		$this->assertTrue($this->isProposed($eInvoicingSigned, Cashflow::CREDIT), 'un avoir d\'achat négatif aussi');

		$this->assertFalse($this->isProposed($eInvoicingTyped, Cashflow::DEBIT), 'et pas sur un débit');
		$this->assertFalse($this->isProposed($eInvoicingSigned, Cashflow::DEBIT), 'le négatif non plus');

	}

	/** Le symétrique : un avoir de vente rembourse le client, donc il sort de l'argent. */
	public function testASaleCreditNoteIsProposedOnADebit(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicingTyped = $this->createInvoicing(\invoicing\Invoicing::OUT, 381, self::AMOUNT);
		$eInvoicingSigned = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, -1 * self::AMOUNT);

		$this->assertTrue($this->isProposed($eInvoicingTyped, Cashflow::DEBIT), 'un avoir de vente typé est proposé sur un débit');
		$this->assertTrue($this->isProposed($eInvoicingSigned, Cashflow::DEBIT), 'un avoir de vente négatif aussi');

		$this->assertFalse($this->isProposed($eInvoicingTyped, Cashflow::CREDIT), 'et pas sur un crédit');
		$this->assertFalse($this->isProposed($eInvoicingSigned, Cashflow::CREDIT), 'le négatif non plus');

	}

	/** Ce que le lot ne devait pas changer : une facture ordinaire reste en face du même mouvement. */
	public function testAnOrdinaryInvoiceKeepsItsSide(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicingPurchase = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$eInvoicingSale = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::AMOUNT);

		$this->assertTrue($this->isProposed($eInvoicingPurchase, Cashflow::DEBIT), 'une facture d\'achat est proposée sur un débit');
		$this->assertFalse($this->isProposed($eInvoicingPurchase, Cashflow::CREDIT), 'et pas sur un crédit');

		$this->assertTrue($this->isProposed($eInvoicingSale, Cashflow::CREDIT), 'une facture de vente est proposée sur un crédit');
		$this->assertFalse($this->isProposed($eInvoicingSale, Cashflow::DEBIT), 'et pas sur un débit');

	}

	/**
	 * Le règlement d'un avoir suit la même règle, par l'autre chemin : la liste des factures du tiers
	 * se lit dans la base de la structure, le règlement se borne ensuite à cette liste.
	 */
	public function testACreditNotePaymentFollowsTheSameSide(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$ePaymentCreditNote = $this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN, 380, -1 * self::AMOUNT));
		$ePaymentInvoice = $this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT));

		$this->assertTrue($this->isPaymentProposed($ePaymentCreditNote, Cashflow::CREDIT), 'le règlement négatif d\'un avoir d\'achat est proposé sur un crédit');
		$this->assertFalse($this->isPaymentProposed($ePaymentCreditNote, Cashflow::DEBIT), 'et pas sur un débit');

		$this->assertTrue($this->isPaymentProposed($ePaymentInvoice, Cashflow::DEBIT), 'celui d\'une facture d\'achat reste sur un débit');
		$this->assertFalse($this->isPaymentProposed($ePaymentInvoice, Cashflow::CREDIT), 'et pas sur un crédit');

	}

	/**
	 * `acceptReconciliate()` comparait le document à ce qui avait déjà été réglé dessus sans valeur
	 * absolue : un avoir négatif était refusé avant même d'avoir été réglé.
	 */
	public function testACreditNoteAcceptsBeingReconciliated(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$this->assertTrue($this->createInvoicing(\invoicing\Invoicing::IN, 380, -1 * self::AMOUNT)->acceptReconciliate(), 'un avoir négatif accepte d\'être rapproché');
		$this->assertTrue($this->createInvoicing(\invoicing\Invoicing::IN, 381, self::AMOUNT)->acceptReconciliate(), 'un avoir typé aussi');

		$eInvoicingCreditNoteOverpaid = $this->createInvoicing(\invoicing\Invoicing::IN, 380, -1 * self::AMOUNT);
		$eInvoicingCreditNoteOverpaid['paymentAmount'] = -2 * self::AMOUNT;

		$this->assertFalse($eInvoicingCreditNoteOverpaid->acceptReconciliate(), 'un avoir déjà remboursé au delà de ce qu\'il vaut ne l\'accepte plus');

		$eInvoicingOverpaid = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
		$eInvoicingOverpaid['paymentAmount'] = 2 * self::AMOUNT;

		$this->assertFalse($eInvoicingOverpaid->acceptReconciliate(), 'et la valeur absolue n\'a rien changé au cas positif');

	}

	/**
	 * Proposer ne suffit pas : `Reconciliation::amount.tooHigh` comparait le montant rapproché à ce
	 * qu'il restait sur le document sans valeur absolue, et refusait donc l'avoir une fois coché.
	 */
	public function testACreditNoteIsAcceptedByTheForm(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$fw = $this->buildWithInvoicing(
			$this->createInvoicing(\invoicing\Invoicing::IN, 380, -1 * self::AMOUNT),
			$this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'AVOIR A VALIDER')
		);

		$this->assertTrue($fw->ok(), 'un crédit accepte l\'avoir d\'achat qu\'il rembourse');

		$fw = $this->buildWithInvoicing(
			$this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT),
			$this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'ACHAT A VALIDER')
		);

		$this->assertTrue($fw->ok(), 'et un débit la facture d\'achat qu\'il règle');

		$fw = $this->buildWithInvoicing(
			$this->createInvoicing(\invoicing\Invoicing::IN, 380, -1 * self::AMOUNT),
			$this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'AVOIR TROP RAPPROCHE'),
			amount: 2 * self::AMOUNT
		);

		$this->assertTrue($fw->has('Reconciliation::amount.tooHigh'), 'rapprocher plus que ce que l\'avoir vaut reste refusé');

	}

	/**
	 * L'avoir de la commercialisation, qui n'est pas une facture électronique mais une
	 * `selling\Invoice` à total négatif, et que le même `amount.tooHigh` garde.
	 *
	 * C'est le seul des contrôles repris ici qui vaut pour les trois sources : ses deux bornes sont
	 * passées en valeur absolue, et ce cas vérifie que la commercialisation n'y a rien perdu. Le parc
	 * de dev porte 189 factures d'avoir au 17/09/2026, dont deux rapprochées en banque (−2,00 € sur une
	 * structure, −120,00 € sur une autre).
	 */
	public function testASellingCreditNoteKeepsItsReconciliation(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eInvoice = $this->createSellingInvoice(-1 * self::AMOUNT);

		// Le décor doit vraiment porter un avoir : une facture positive ferait passer le cas sans rien
		// éprouver, les deux bornes étant alors du même signe avant comme après
		$this->assertEquals(-1 * self::AMOUNT, $eInvoice['priceIncludingVat'], 'la facture du décor est bien un avoir');

		$fw = $this->buildWithInvoice($eInvoice, $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'REMBOURSEMENT CLIENT'));
		$this->assertTrue($fw->ok(), 'un débit accepte l\'avoir de commercialisation qu\'il rembourse');

		$fw = $this->buildWithInvoice(
			$eInvoice,
			$this->createBankCashflow(Cashflow::DEBIT, -2 * self::AMOUNT, 'REMBOURSEMENT TROP GRAND'),
			amount: 2 * self::AMOUNT
		);

		$this->assertTrue($fw->has('Reconciliation::amount.tooHigh'), 'rembourser plus que ce que l\'avoir vaut reste refusé');

	}

	private function buildWithInvoice(\selling\Invoice $eInvoice, Cashflow $eCashflow, float $amount = self::AMOUNT): \FailWatch {

		$fw = new \FailWatch();

		new Reconciliation(['source' => Reconciliation::INVOICE])->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::INVOICE,
			'cashflow' => $eCashflow['id'],
			'invoice' => $eInvoice['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => $amount,
		]);

		return $fw;

	}

	/**
	 * Le rapprochement compensé (bout 20 de l'étude de l'engagement) par un règlement déjà saisi : le
	 * fournisseur a déduit son avoir du virement, le règlement de l'avoir va donc à contresens du
	 * mouvement. Il l'agrandit au lieu de le remplir, et ce que le mouvement sort ne le borne pas. Le
	 * geste complet, de l'avoir à l'import, est dans `preaccounting/PurchaseCreditNoteSettlement`.
	 */
	public function testACreditNotePaymentCompensatesADebit(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'VIREMENT NET');

		foreach(['avoir négatif' => [380, -2 * self::AMOUNT], 'avoir typé' => [381, 2 * self::AMOUNT]] as $label => [$type, $price]) {

			$ePayment = $this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN, $type, $price));

			$this->assertTrue($this->buildWithPayment($ePayment, $eCashflow, 2 * self::AMOUNT)->ok(), $label.' : son règlement compense un virement, même plus petit que lui');

		}

		$ePaymentPurchase = $this->createPayment($this->createInvoicing(\invoicing\Invoicing::IN, 380, 2 * self::AMOUNT));

		$this->assertTrue(
			$this->buildWithPayment($ePaymentPurchase, $eCashflow, 2 * self::AMOUNT)->has('Reconciliation::payment.reconcilable'),
			'le témoin : le règlement d\'une facture, dans le sens du virement, ne peut pas le dépasser'
		);

	}

	/** Comme la page : le règlement est posé sur l'élément avant `build()`, qui le relit ensuite du POST. */
	private function buildWithPayment(\payment\Payment $ePayment, Cashflow $eCashflow, float $amount): \FailWatch {

		$fw = new \FailWatch();

		new Reconciliation(['source' => Reconciliation::INVOICING, 'payment' => \payment\PaymentLib::getById($ePayment['id'])])->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::INVOICING,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => $amount,
		]);

		return $fw;

	}

	/**
	 * Le règlement créé par le rapprochement porte le signe de son document et non celui du mouvement :
	 * `PaymentTransactionLib::recalculate()` somme les règlements pour les comparer à
	 * `Invoicing::getRequiredAmount()`, le net qu'un avoir porte en négatif.
	 */
	public function testTheCreatedPaymentTakesTheSignOfItsDocument(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, -1 * self::AMOUNT);

		ReconciliationLib::create(new Reconciliation([
			'source' => Reconciliation::INVOICING,
			'cashflow' => $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'AVOIR DU DECOR'),
			'invoicing' => $eInvoicing,
			'paymentMethod' => $this->getMethod(),
			'amount' => self::AMOUNT,
		]));

		$ePayment = \payment\Payment::model()
			->select(['amountIncludingVat'])
			->whereInvoicing($eInvoicing)
			->get();

		$this->assertEquals(-1 * self::AMOUNT, $ePayment['amountIncludingVat'], 'le règlement d\'un avoir négatif est négatif');

		// Le témoin, la facture que l'avoir annule : réglée par un débit, son règlement reste positif
		$eInvoicingPurchase = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);

		ReconciliationLib::create(new Reconciliation([
			'source' => Reconciliation::INVOICING,
			'cashflow' => $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'ACHAT DU DECOR'),
			'invoicing' => $eInvoicingPurchase,
			'paymentMethod' => $this->getMethod(),
			'amount' => -1 * self::AMOUNT,
		]));

		$ePaymentPurchase = \payment\Payment::model()
			->select(['amountIncludingVat'])
			->whereInvoicing($eInvoicingPurchase)
			->get();

		$this->assertEquals(self::AMOUNT, $ePaymentPurchase['amountIncludingVat'], 'celui d\'une facture positive reste positif');

	}

	/**
	 * Le rapprochement compensé côté vente : le client a déduit un avoir de son virement. L'avoir va à
	 * contresens du crédit, il l'agrandit au lieu de le remplir, et laisse alors entrer la facture que
	 * le virement seul ne couvrait pas. Miroir de `preaccounting/PurchaseCreditNoteSettlement`, pour
	 * les trois documents que la vente connaît : la facture électronique émise, dans les deux
	 * écritures de son avoir, et la facture de commercialisation.
	 */
	public function testACustomerDeductsACreditNoteFromItsTransfer(): void {

		if($this->requirePartner() === FALSE or $this->requireFinancialYear() === FALSE) {
			return;
		}

		$cases = [
			'avoir électronique négatif' => fn() => [
				Reconciliation::INVOICING,
				$this->createInvoicing(\invoicing\Invoicing::OUT, 380, round(3 * self::AMOUNT, 2)),
				$this->createInvoicing(\invoicing\Invoicing::OUT, 380, -1 * self::AMOUNT),
			],
			'avoir électronique typé' => fn() => [
				Reconciliation::INVOICING,
				$this->createInvoicing(\invoicing\Invoicing::OUT, 380, round(3 * self::AMOUNT, 2)),
				$this->createInvoicing(\invoicing\Invoicing::OUT, 381, self::AMOUNT),
			],
			'avoir de commercialisation' => fn() => [
				Reconciliation::INVOICE,
				$this->createSellingInvoice(round(3 * self::AMOUNT, 2)),
				$this->createSellingInvoice(-1 * self::AMOUNT),
			],
			'vente négative' => fn() => [
				Reconciliation::SALE,
				$this->createSaleForExport(round(3 * self::AMOUNT, 2), \Clock::date(), withPayment: FALSE),
				$this->createSaleForExport(-1 * self::AMOUNT, \Clock::date(), withPayment: FALSE),
			],
		];

		foreach($cases as $label => $decor) {

			[$source, $eElement, $eElementCreditNote] = $decor();

			$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, round(2 * self::AMOUNT, 2), 'VIREMENT NET CLIENT');

			$this->assertTrue(
				$this->reconcile($source, $eElement, $eCashflow, round(3 * self::AMOUNT, 2))->has('Reconciliation::amount.tooHigh'),
				$label.' : la facture de 3 ne tient pas dans un virement de 2'
			);

			$this->assertTrue(
				$this->reconcile($source, $eElementCreditNote, $eCashflow, 1.5 * self::AMOUNT)->has('Reconciliation::amount.tooHigh'),
				$label.' : un avoir de 1 ne compense pas 1,5'
			);

			$this->assertTrue($this->reconcile($source, $eElementCreditNote, $eCashflow, self::AMOUNT)->ok(), $label.' : l\'avoir est accepté sur le crédit');
			$this->assertEquals(round(3 * self::AMOUNT, 2), $this->getMissing($eCashflow), $label.' : l\'avoir creuse le manquant du virement, de 2 à 3');
			$this->assertEquals(Cashflow::PARTIAL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], $label.' : le virement est rapproché en partie');

			$this->assertTrue($this->reconcile($source, $eElement, $eCashflow, round(3 * self::AMOUNT, 2))->ok(), $label.' : la facture de 3 entre ensuite');
			$this->assertEquals(0.0, $this->getMissing($eCashflow), $label.' : 3 moins 1, le virement de 2 est rapproché en entier');
			$this->assertEquals(Cashflow::TOTAL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], $label.' : le virement est rapproché en entier');

			$this->assertEquals(
				[round(-1 * self::AMOUNT, 2), round(3 * self::AMOUNT, 2)],
				$this->getReconciliationAmounts($eCashflow),
				$label.' : l\'avoir pèse en négatif sur le crédit, la facture en positif'
			);

			$this->assertEquals(
				[$this->getSign($eElementCreditNote) * self::AMOUNT, round(3 * self::AMOUNT, 2)],
				$this->getPaymentAmounts($eCashflow),
				$label.' : chaque règlement porte le signe de son document'
			);

		}

	}

	/**
	 * Le règlement déjà saisi d'un remboursement client, négatif comme sa vente : il se borne par sa
	 * hauteur. Comparé signe compris, un remboursement plus grand que le débit passait (-2 <= -1) et un
	 * remboursement plus petit était refusé (-0,5 > -1).
	 */
	public function testASaleRefundPaymentIsBoundedByItsHeight(): void {

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'REMBOURSEMENT CLIENT SAISI');

		$cases = [
			'un remboursement du montant du débit entre' => [-1 * self::AMOUNT, TRUE],
			'un remboursement plus petit que le débit entre' => [-0.5 * self::AMOUNT, TRUE],
			'un remboursement plus grand que le débit est refusé' => [-2 * self::AMOUNT, FALSE],
			'un encaissement ne se rapproche pas d\'un débit' => [self::AMOUNT, FALSE],
		];

		foreach($cases as $label => [$amount, $expected]) {

			$ePayment = $this->getPaymentForReconciliation($this->createSaleForExport($amount, \Clock::date()));

			$fw = new \FailWatch();

			new Reconciliation(['source' => Reconciliation::SALE, 'payment' => $ePayment])->build(ReconciliationLib::getPropertiesCreate(), [
				'source' => Reconciliation::SALE,
				'cashflow' => $eCashflow['id'],
				'payment' => $ePayment['id'],
				'paymentMethod' => $this->getMethod()['id'],
				'amount' => abs($amount),
			]);

			$this->assertEquals($expected, $fw->has('Reconciliation::payment.reconcilable') === FALSE, $label);

		}

	}

	/**
	 * Un règlement de cagnotte n'a ni vente ni facture dont relire le sens : posté comme celui d'une vente,
	 * il est refusé. Seul le crédit ou le débit d'une cagnotte, posté comme tel, se rattache
	 * (`ReconciliationWalletCreditTest`).
	 */
	public function testAWalletPaymentIsRefused(): void {

		$ePayment = $this->getPaymentForReconciliation($this->createSaleForExport(self::AMOUNT, \Clock::date()));

		\payment\Payment::model()->update($ePayment, ['source' => \payment\Payment::WALLET]);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'VIREMENT ET CAGNOTTE');

		$fw = new \FailWatch();

		new Reconciliation(['source' => Reconciliation::SALE, 'payment' => $ePayment])->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => self::AMOUNT,
		]);

		$this->assertTrue($fw->has('Reconciliation::payment.reconcilable'), 'un règlement de cagnotte ne se rapproche pas par ce formulaire');

	}

	/** Le témoin du côté vente : sans avoir, un document à contresens du mouvement reste refusé. */
	public function testAnOrdinarySaleInvoiceIsRefusedOnADebit(): void {

		if($this->requirePartner() === FALSE or $this->requireFinancialYear() === FALSE) {
			return;
		}

		$eCashflow = $this->createBankCashflow(Cashflow::DEBIT, -1 * self::AMOUNT, 'DEBIT SANS RAPPORT');

		$this->assertTrue(
			$this->reconcile(Reconciliation::INVOICING, $this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::AMOUNT), $eCashflow, self::AMOUNT)->has('Reconciliation::invoicing.direction'),
			'une facture électronique émise ne se rapproche pas d\'un débit'
		);

		$this->assertTrue(
			$this->reconcile(Reconciliation::INVOICE, $this->createSellingInvoice(self::AMOUNT), $eCashflow, self::AMOUNT)->has('Reconciliation::invoice.direction'),
			'une facture de commercialisation ne se rapproche pas d\'un débit'
		);

		$this->assertTrue(
			$this->reconcile(Reconciliation::SALE, $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE), $eCashflow, self::AMOUNT)->has('Reconciliation::sale.direction'),
			'une vente ne se rapproche pas d\'un débit'
		);

		$this->assertEquals([], $this->getReconciliationAmounts($eCashflow), 'rien n\'a été rapproché');

	}

	/** Le geste entier, du formulaire à la base : le rapprochement n'est créé que si `build()` l'accepte. */
	private function reconcile(string $source, \selling\Sale|\selling\Invoice|\invoicing\Invoicing $eElement, Cashflow $eCashflow, float $amount): \FailWatch {

		$fw = new \FailWatch();

		$eReconciliation = new Reconciliation(['source' => $source]);

		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => $source,
			'cashflow' => $eCashflow['id'],
			$source => $eElement['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => $amount,
		]);

		if($fw->ok()) {
			ReconciliationLib::create($eReconciliation);
		}

		return $fw;

	}


	/**
	 * Le panneau « Rapprocher une opération bancaire » ne propose que ce que le geste accepterait, et
	 * le range là où il se coche. Sur une sortie d'argent, une vente ou une facture de commercialisation
	 * ordinaire va à contresens, et l'étape `direction` la refuserait : seul un avoir y reste, c'est le
	 * remboursement du client. Sur une entrée, la facture se règle dans « Rapprocher avec ... » et
	 * l'avoir se déduit dans « Avoirs à déduire » : il n'est plus mêlé aux documents à régler.
	 */
	public function testTheListOnlyProposesWhatTheDirectionAccepts(): void {

		$eSale = $this->createSaleForExport(self::AMOUNT, \Clock::date(), withPayment: FALSE);
		$eSaleCreditNote = $this->createSaleForExport(-self::AMOUNT, \Clock::date(), withPayment: FALSE);

		$eInvoice = $this->createSellingInvoice(self::AMOUNT);
		$eInvoiceCreditNote = $this->createSellingInvoice(-self::AMOUNT);

		\selling\Invoice::model()
			->whereId('IN', [$eInvoice['id'], $eInvoiceCreditNote['id']])
			->update(['status' => \selling\Invoice::GENERATED]);

		foreach([
			'une vente' => [$eSale, TRUE, FALSE, FALSE],
			'une vente négative' => [$eSaleCreditNote, FALSE, TRUE, TRUE],
			'une facture de commercialisation' => [$eInvoice, TRUE, FALSE, FALSE],
			'un avoir de commercialisation' => [$eInvoiceCreditNote, FALSE, TRUE, TRUE],
		] as $label => [$eElement, $onCredit, $onDebit, $isDeductedOnCredit]) {

			$this->assertEquals($onCredit, $this->isElementProposed($eElement, Cashflow::CREDIT), $label.' sur une entrée d\'argent');
			$this->assertEquals($onDebit, $this->isElementProposed($eElement, Cashflow::DEBIT), $label.' sur une sortie d\'argent');

			$this->assertEquals($isDeductedOnCredit, $this->isElementProposed($eElement, Cashflow::CREDIT, isCompensation: TRUE), $label.' parmi les avoirs à déduire d\'une entrée d\'argent');
			$this->assertFalse($this->isElementProposed($eElement, Cashflow::DEBIT, isCompensation: TRUE), $label.' : une sortie d\'argent ne déduit aucun document de commercialisation');

			foreach([Cashflow::CREDIT => [$onCredit, $isDeductedOnCredit], Cashflow::DEBIT => [$onDebit, FALSE]] as $type => [$isListed, $isDeducted]) {

				$eReconciliation = new Reconciliation(['cashflow' => new Cashflow(['type' => $type])]);

				$this->assertEquals($isListed, ($eReconciliation->isSameDirection($eElement) and $eReconciliation->isCompensation($eElement) === FALSE), $label.' sur '.$type.' : « Rapprocher avec ... » et l\'étape `direction` disent la même chose');
				$this->assertEquals($isDeducted, $eReconciliation->isCompensation($eElement), $label.' sur '.$type.' : « Avoirs à déduire » et `isCompensation()` disent la même chose');

			}

		}

	}

	/**
	 * Un avoir remboursé en deux virements reste proposé après le premier : ce qu'il reste à
	 * rembourser se compare en hauteur, le document et son règlement étant négatifs tous les deux.
	 */
	public function testAHalfRefundedCreditNoteIsStillProposed(): void {

		$eInvoiceCreditNote = $this->createSellingInvoice(-self::AMOUNT);

		\selling\Invoice::model()->update($eInvoiceCreditNote, [
			'status' => \selling\Invoice::GENERATED,
			'paymentStatus' => \selling\Invoice::PARTIAL_PAID,
			'paymentAmount' => round(-self::AMOUNT / 2, 2),
		]);

		$this->assertTrue($this->isElementProposed($eInvoiceCreditNote, Cashflow::DEBIT), 'un avoir à moitié remboursé est encore proposé sur une sortie d\'argent');

		\selling\Invoice::model()->update($eInvoiceCreditNote, ['paymentAmount' => -self::AMOUNT]);

		$this->assertFalse($this->isElementProposed($eInvoiceCreditNote, Cashflow::DEBIT), 'il ne l\'est plus une fois remboursé en entier');

	}

	private function isElementProposed(\selling\Sale|\selling\Invoice $eElement, string $type, bool $isCompensation = FALSE): bool {

		$cElement = match($isCompensation) {
			FALSE => ReconciliationLib::getCollectionForReconciliation($this->getCustomer(), new \thirdParty\ThirdParty(), $this->buildReconciliation($type)),
			TRUE => ReconciliationLib::getCreditNoteCollectionForReconciliation($this->getCustomer(), new \thirdParty\ThirdParty(), $this->buildReconciliation($type)),
		};

		return $cElement
			->find(fn($e) => $e::class === $eElement::class and $e->is($eElement))
			->notEmpty();

	}

}
?>
