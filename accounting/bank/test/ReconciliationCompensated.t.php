<?php
namespace bank;

/**
 * La facture et ses avoirs rapprochés en un geste, dans le panneau « Rapprocher une opération bancaire ».
 *
 * Un client doit une facture de 3, détient un avoir de 1 et vire 2. Jusqu'ici le rapprochement se
 * faisait en deux gestes, l'avoir d'abord : il creusait le manquant du virement de 2 à 3, et la
 * facture entrait ensuite (`ReconciliationCreditNote`, `testACustomerDeductsACreditNoteFromItsTransfer`).
 * L'ordre était à connaître, et l'état intermédiaire ne se défaisait pas toujours : le rapprochement
 * d'une facture électronique ne se supprime que sur une facture morte.
 *
 * Le panneau poste désormais les avoirs cochés dans « Avoirs à déduire » avec la facture choisie dans
 * « Rapprocher avec ... ». Le montant saisi reste ce qui est pris sur l'opération bancaire : 2. Le
 * build y ajoute les avoirs, la facture est rapprochée pour 3, et chaque avoir pour son reste entier.
 * Tout s'écrit dans une transaction, les avoirs en premier, ou rien ne s'écrit.
 *
 * Chaque cas se joue sur les trois sources de document et les deux sens : une vente, une facture de
 * commercialisation, une facture électronique émise, et côté achats une facture électronique reçue.
 * L'avoir électronique y a ses deux écritures, typé 381 et signé 380.
 *
 * Le rapprochement ne lit ni la tenue ni le régime de TVA : le geste vaut pour toutes les tenues.
 *
 * Lancement : dev/test package=bank file=ReconciliationCompensated
 */
class ReconciliationCompensatedTest extends ReconciliationFixtureTest {

	/**
	 * Les décors : la source, le sens de l'opération bancaire, la facture de 3 et l'avoir de 1.
	 * Des closures, pour que chaque cas fabrique des documents neufs.
	 */
	private function getDecors(): array {

		return [
			'vente et vente négative' => fn() => [
				Reconciliation::SALE,
				Cashflow::CREDIT,
				$this->createSaleForExport(round(3 * self::AMOUNT, 2), \Clock::date(), withPayment: FALSE),
				$this->createSaleForExport(-1 * self::AMOUNT, \Clock::date(), withPayment: FALSE),
			],
			'facture et avoir de commercialisation' => fn() => [
				Reconciliation::INVOICE,
				Cashflow::CREDIT,
				$this->createSellingInvoice(round(3 * self::AMOUNT, 2)),
				$this->createSellingInvoice(-1 * self::AMOUNT),
			],
			'facture électronique émise et avoir typé 381' => fn() => [
				Reconciliation::INVOICING,
				Cashflow::CREDIT,
				$this->createInvoicing(\invoicing\Invoicing::OUT, 380, round(3 * self::AMOUNT, 2)),
				$this->createInvoicing(\invoicing\Invoicing::OUT, 381, self::AMOUNT),
			],
			'facture électronique émise et avoir signé 380' => fn() => [
				Reconciliation::INVOICING,
				Cashflow::CREDIT,
				$this->createInvoicing(\invoicing\Invoicing::OUT, 380, round(3 * self::AMOUNT, 2)),
				$this->createInvoicing(\invoicing\Invoicing::OUT, 380, -1 * self::AMOUNT),
			],
			'facture électronique reçue et avoir typé 381' => fn() => [
				Reconciliation::INVOICING,
				Cashflow::DEBIT,
				$this->createInvoicing(\invoicing\Invoicing::IN, 380, round(3 * self::AMOUNT, 2)),
				$this->createInvoicing(\invoicing\Invoicing::IN, 381, self::AMOUNT),
			],
			'facture électronique reçue et avoir signé 380' => fn() => [
				Reconciliation::INVOICING,
				Cashflow::DEBIT,
				$this->createInvoicing(\invoicing\Invoicing::IN, 380, round(3 * self::AMOUNT, 2)),
				$this->createInvoicing(\invoicing\Invoicing::IN, 380, -1 * self::AMOUNT),
			],
		];

	}

	/**
	 * Le formulaire tel que le panneau le poste : la facture choisie, le montant pris sur l'opération
	 * bancaire, et les avoirs cochés sous la forme `source-id`. Rien n'est créé si `build()` refuse.
	 *
	 * Un règlement déjà saisi se coche à la place de la facture : comme la page, il est posé sur
	 * l'élément avant `build()`, qui le relit ensuite du POST.
	 */
	private function compensate(string $source, \selling\Sale|\selling\Invoice|\invoicing\Invoicing $eElement, mixed $creditNotes, Cashflow $eCashflow, float $amount, \payment\Payment $ePayment = new \payment\Payment()): \FailWatch {

		$fw = new \FailWatch();

		$eReconciliation = new Reconciliation(['source' => $source]);

		$input = [
			'source' => $source,
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'creditNotes' => $creditNotes,
			'amount' => $amount,
		];

		if($ePayment->notEmpty()) {
			$eReconciliation['payment'] = \payment\PaymentLib::getById($ePayment['id']);
			$input['payment'] = $ePayment['id'];
		} else {
			$input[$source] = $eElement['id'];
		}

		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), $input);

		if($fw->ok()) {
			ReconciliationLib::create($eReconciliation);
		}

		return $fw;

	}

	private function getLeft(string $source, \selling\Sale|\selling\Invoice|\invoicing\Invoicing $eElement): float {

		return abs(Reconciliation::getAmountLeft(match($source) {
			Reconciliation::SALE => \selling\SaleLib::getById($eElement['id']),
			Reconciliation::INVOICE => \selling\InvoiceLib::getById($eElement['id']),
			Reconciliation::INVOICING => \invoicing\InvoicingLib::getById($eElement['id']),
		}));

	}

	/** Le signe de l'opération bancaire et de ce qui la rapproche : une entrée d'argent est positive, une sortie négative. */
	private function getDirection(string $type): int {

		return match($type) {
			Cashflow::CREDIT => 1,
			Cashflow::DEBIT => -1,
		};

	}

	/** Facture de 3, avoir de 1, virement de 2 : tout est soldé d'un geste. */
	public function testAnInvoiceAndItsCreditNoteAreSettledInOneGesture(): void {

		if($this->requirePartner() === FALSE or $this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach($this->getDecors() as $label => $decor) {

			[$source, $type, $eElement, $eElementCreditNote] = $decor();

			$direction = $this->getDirection($type);

			$eCashflow = $this->createBankCashflow($type, round(2 * $direction * self::AMOUNT, 2), 'VIREMENT NET DE L AVOIR');

			$fw = $this->compensate($source, $eElement, [$source.'-'.$eElementCreditNote['id']], $eCashflow, round(2 * self::AMOUNT, 2));

			$this->assertTrue($fw->ok(), $label.' : le geste est accepté');

			$this->assertEquals(
				[round(-1 * $direction * self::AMOUNT, 2), round(3 * $direction * self::AMOUNT, 2)],
				$this->getReconciliationAmounts($eCashflow),
				$label.' : deux rapprochements, l\'avoir écrit en premier et à contresens, la facture pour 3 et non pour 2'
			);

			$this->assertEquals(0.0, $this->getMissing($eCashflow), $label.' : 3 moins 1, l\'opération de 2 ne manque plus de rien');
			$this->assertEquals(Cashflow::TOTAL, CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], $label.' : l\'opération est rapprochée en entier');

			$this->assertEquals(
				[$this->getSign($eElementCreditNote) * self::AMOUNT, round(3 * self::AMOUNT, 2)],
				$this->getPaymentAmounts($eCashflow),
				$label.' : chaque règlement porte le signe de son document'
			);

			$this->assertEquals(0.0, $this->getLeft($source, $eElementCreditNote), $label.' : l\'avoir est soldé');
			$this->assertEquals(0.0, $this->getLeft($source, $eElement), $label.' : la facture est soldée');

		}

	}

	/** Facture de 3, avoir de 1, virement de 1 : la facture est rapprochée pour 2, il lui reste 1. */
	public function testAPartialTransferLeavesTheInvoiceOpen(): void {

		if($this->requirePartner() === FALSE or $this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach($this->getDecors() as $label => $decor) {

			[$source, $type, $eElement, $eElementCreditNote] = $decor();

			$direction = $this->getDirection($type);

			$eCashflow = $this->createBankCashflow($type, $direction * self::AMOUNT, 'ACOMPTE NET DE L AVOIR');

			$fw = $this->compensate($source, $eElement, [$source.'-'.$eElementCreditNote['id']], $eCashflow, self::AMOUNT);

			$this->assertTrue($fw->ok(), $label.' : le geste est accepté');

			$this->assertEquals(
				[round(-1 * $direction * self::AMOUNT, 2), round(2 * $direction * self::AMOUNT, 2)],
				$this->getReconciliationAmounts($eCashflow),
				$label.' : la facture est rapprochée pour 1 de virement et 1 d\'avoir'
			);

			$this->assertEquals(0.0, $this->getMissing($eCashflow), $label.' : l\'opération de 1 ne manque plus de rien');
			$this->assertEquals(0.0, $this->getLeft($source, $eElementCreditNote), $label.' : l\'avoir est soldé en entier');
			$this->assertEquals(self::AMOUNT, $this->getLeft($source, $eElement), $label.' : il reste 1 à rapprocher sur la facture');

		}

	}

	/** Deux avoirs de 1 sur une facture de 3 : le virement de 1 la solde. Un avoir coché deux fois ne compte qu'une fois. */
	public function testSeveralCreditNotesAreDeductedTogether(): void {

		if($this->requirePartner() === FALSE or $this->requireFinancialYear() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, round(3 * self::AMOUNT, 2));
		$eInvoicingCreditNote = $this->createInvoicing(\invoicing\Invoicing::OUT, 381, self::AMOUNT);
		$eSaleCreditNote = $this->createSaleForExport(-1 * self::AMOUNT, \Clock::date(), withPayment: FALSE);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'VIREMENT NET DE DEUX AVOIRS');

		$fw = $this->compensate(Reconciliation::INVOICING, $eInvoicing, [
			Reconciliation::INVOICING.'-'.$eInvoicingCreditNote['id'],
			Reconciliation::SALE.'-'.$eSaleCreditNote['id'],
			Reconciliation::INVOICING.'-'.$eInvoicingCreditNote['id'],
		], $eCashflow, self::AMOUNT);

		$this->assertTrue($fw->ok(), 'deux avoirs de sources différentes se déduisent de la même facture');

		$this->assertEquals(
			[-1 * self::AMOUNT, -1 * self::AMOUNT, round(3 * self::AMOUNT, 2)],
			$this->getReconciliationAmounts($eCashflow),
			'trois rapprochements et non quatre : l\'avoir posté deux fois n\'est déduit qu\'une fois'
		);

		$this->assertEquals(0.0, $this->getMissing($eCashflow), 'l\'opération de 1 ne manque plus de rien');
		$this->assertEquals(0.0, $this->getLeft(Reconciliation::INVOICING, $eInvoicing), 'la facture de 3 est soldée par 1 de virement et 2 d\'avoirs');

	}

	/** Le panneau sans avoir coché se comporte comme avant : `creditNotes` absent ou vide ne change rien. */
	public function testNoCreditNoteChangesNothing(): void {

		if($this->requirePartner() === FALSE or $this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach(['liste vide' => [], 'champ absent' => NULL] as $label => $creditNotes) {

			$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::AMOUNT);
			$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'VIREMENT ORDINAIRE');

			$this->assertTrue($this->compensate(Reconciliation::INVOICING, $eInvoicing, $creditNotes, $eCashflow, round(2 * self::AMOUNT, 2))->has('Reconciliation::amount.tooHigh'), $label.' : 2 ne tient toujours pas dans un virement de 1');
			$this->assertTrue($this->compensate(Reconciliation::INVOICING, $eInvoicing, $creditNotes, $eCashflow, self::AMOUNT)->ok(), $label.' : la facture de 1 est rapprochée');
			$this->assertEquals([self::AMOUNT], $this->getReconciliationAmounts($eCashflow), $label.' : un seul rapprochement');

		}

	}

	/**
	 * Ce que le geste refuse, et il refuse en entier : après chaque refus, l'opération bancaire ne porte
	 * aucun rapprochement et l'avoir n'a rien perdu de son reste.
	 */
	public function testARefusedGestureWritesNothing(): void {

		if($this->requirePartner() === FALSE or $this->requireFinancialYear() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, round(3 * self::AMOUNT, 2));
		$eInvoicingSmall = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::AMOUNT);
		$eInvoicingCreditNote = $this->createInvoicing(\invoicing\Invoicing::OUT, 381, self::AMOUNT);
		$eInvoicingCreditNoteSecond = $this->createInvoicing(\invoicing\Invoicing::OUT, 381, self::AMOUNT);
		$eInvoicingPurchaseCreditNote = $this->createInvoicing(\invoicing\Invoicing::IN, 381, self::AMOUNT);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, round(2 * self::AMOUNT, 2), 'VIREMENT NET DE L AVOIR');

		$creditNote = Reconciliation::INVOICING.'-'.$eInvoicingCreditNote['id'];

		$eInvoicingPaid = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, round(2 * self::AMOUNT, 2));
		$ePayment = $this->createPayment($eInvoicingPaid);

		$cases = [
			'un avoir égal à la facture ne laisse rien à prendre sur l\'opération' => [
				'Reconciliation::amount.tooHigh',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicingSmall, [$creditNote], $eCashflow, self::AMOUNT),
			],
			'un montant nul avec un avoir coché' => [
				'Reconciliation::amount.positive',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicing, [$creditNote], $eCashflow, 0.0),
			],
			'le montant pris sur l\'opération dépasse ce qui lui manque' => [
				'Reconciliation::amount.tooHigh',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicing, [$creditNote], $eCashflow, round(2.5 * self::AMOUNT, 2)),
			],
			'le virement et l\'avoir dépassent ensemble le reste de la facture' => [
				'Reconciliation::amount.tooHigh',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicing, [$creditNote, Reconciliation::INVOICING.'-'.$eInvoicingCreditNoteSecond['id']], $eCashflow, round(2 * self::AMOUNT, 2)),
			],
			'un avoir coché avec un règlement déjà saisi' => [
				'Reconciliation::creditNotes.document',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicingPaid, [$creditNote], $eCashflow, self::AMOUNT, $ePayment),
			],
			'un avoir déduit d\'un autre avoir' => [
				'Reconciliation::creditNotes.document',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicingCreditNoteSecond, [$creditNote], $eCashflow, self::AMOUNT),
			],
			'une facture ordinaire postée parmi les avoirs' => [
				'Reconciliation::creditNotes.check',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicing, [Reconciliation::INVOICING.'-'.$eInvoicingSmall['id']], $eCashflow, round(2 * self::AMOUNT, 2)),
			],
			'un avoir d\'achat, qui va dans le sens d\'une entrée d\'argent et ne la compense pas' => [
				'Reconciliation::creditNotes.check',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicing, [Reconciliation::INVOICING.'-'.$eInvoicingPurchaseCreditNote['id']], $eCashflow, round(2 * self::AMOUNT, 2)),
			],
			'un identifiant inconnu' => [
				'Reconciliation::creditNotes.check',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicing, [Reconciliation::INVOICING.'-999999999'], $eCashflow, round(2 * self::AMOUNT, 2)),
			],
			'une source inconnue' => [
				'Reconciliation::creditNotes.check',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicing, ['wallet-'.$eInvoicingCreditNote['id']], $eCashflow, round(2 * self::AMOUNT, 2)),
			],
			'une valeur sans identifiant' => [
				'Reconciliation::creditNotes.check',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicing, ['invoicing'], $eCashflow, round(2 * self::AMOUNT, 2)),
			],
			'un bon avoir à côté d\'un mauvais' => [
				'Reconciliation::creditNotes.check',
				fn() => $this->compensate(Reconciliation::INVOICING, $eInvoicing, [$creditNote, Reconciliation::INVOICING.'-999999999'], $eCashflow, round(2 * self::AMOUNT, 2)),
			],
		];

		foreach($cases as $label => [$fail, $gesture]) {

			$this->assertTrue($gesture()->has($fail), $label.' : refusé par '.$fail);
			$this->assertEquals([], $this->getReconciliationAmounts($eCashflow), $label.' : aucun rapprochement n\'est écrit');
			$this->assertEquals(self::AMOUNT, $this->getLeft(Reconciliation::INVOICING, $eInvoicingCreditNote), $label.' : l\'avoir garde son reste entier');

		}

		$this->assertTrue($this->compensate(Reconciliation::INVOICING, $eInvoicing, [$creditNote], $eCashflow, round(2 * self::AMOUNT, 2))->ok(), 'le témoin : le même décor passe quand rien ne cloche');

		$eCashflowSecond = $this->createBankCashflow(Cashflow::CREDIT, self::AMOUNT, 'SECOND VIREMENT');
		$eInvoicingSecond = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, round(3 * self::AMOUNT, 2));

		$this->assertTrue(
			$this->compensate(Reconciliation::INVOICING, $eInvoicingSecond, [$creditNote], $eCashflowSecond, self::AMOUNT)->has('Reconciliation::creditNotes.check'),
			'un avoir déjà soldé ne se déduit pas une seconde fois'
		);
		$this->assertEquals([], $this->getReconciliationAmounts($eCashflowSecond), 'et le second virement ne porte aucun rapprochement');

	}

	/**
	 * Un avoir de commercialisation porté par une facture électronique se rapproche par elle, et
	 * `acceptReconciliate()` le dit alors qu'il lui reste tout à rembourser. Coché quand même, il est
	 * refusé au build : `create()` le refuserait aussi, mais par une exception levée dans la transaction
	 * de la facture.
	 */
	public function testACreditNoteCarriedByAnElectronicInvoiceIsRefused(): void {

		if($this->requirePartner() === FALSE or $this->requireFinancialYear() === FALSE) {
			return;
		}

		$eInvoice = $this->createSellingInvoice(round(3 * self::AMOUNT, 2));
		$eInvoiceCreditNote = $this->createSellingInvoice(-1 * self::AMOUNT);

		$eInvoiceCreditNote['invoicing'] = $this->createInvoicing(\invoicing\Invoicing::OUT, 381, self::AMOUNT);
		\selling\Invoice::model()->select('invoicing')->update($eInvoiceCreditNote);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, round(2 * self::AMOUNT, 2), 'VIREMENT NET DE L AVOIR');

		$fw = $this->compensate(Reconciliation::INVOICE, $eInvoice, [Reconciliation::INVOICE.'-'.$eInvoiceCreditNote['id']], $eCashflow, round(2 * self::AMOUNT, 2));

		$this->assertTrue($fw->has('Reconciliation::creditNotes.check'), 'l\'avoir porté par une facture électronique est refusé au build');
		$this->assertEquals([], $this->getReconciliationAmounts($eCashflow), 'aucun rapprochement n\'est écrit');
		$this->assertEquals(self::AMOUNT, $this->getLeft(Reconciliation::INVOICE, $eInvoiceCreditNote), 'l\'avoir garde son reste entier');

	}

	/**
	 * Les deux listes du panneau se partagent les documents sans jamais en montrer un deux fois :
	 * « Rapprocher avec ... » porte ce qui va dans le sens de l'opération, « Avoirs à déduire » ce qui
	 * la compense.
	 */
	public function testTheTwoListsShareTheDocuments(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$documents = [
			'une facture émise' => [$this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::AMOUNT), Cashflow::CREDIT, NULL],
			'un avoir émis typé 381' => [$this->createInvoicing(\invoicing\Invoicing::OUT, 381, self::AMOUNT), Cashflow::DEBIT, Cashflow::CREDIT],
			'un avoir émis signé 380' => [$this->createInvoicing(\invoicing\Invoicing::OUT, 380, -1 * self::AMOUNT), Cashflow::DEBIT, Cashflow::CREDIT],
			'une facture reçue' => [$this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT), Cashflow::DEBIT, NULL],
			'un avoir reçu typé 381' => [$this->createInvoicing(\invoicing\Invoicing::IN, 381, self::AMOUNT), Cashflow::CREDIT, Cashflow::DEBIT],
			'un avoir reçu signé 380' => [$this->createInvoicing(\invoicing\Invoicing::IN, 380, -1 * self::AMOUNT), Cashflow::CREDIT, Cashflow::DEBIT],
		];

		foreach($documents as $label => [$eInvoicing, $typeListed, $typeDeducted]) {

			foreach([Cashflow::CREDIT, Cashflow::DEBIT] as $type) {

				$eReconciliation = $this->buildReconciliation($type);

				$isListed = ReconciliationLib::getCollectionForReconciliation(new \selling\Customer(), $this->getThirdParty(), $eReconciliation)
					->find(fn($e) => $e instanceof \invoicing\Invoicing and $e->is($eInvoicing))
					->notEmpty();

				$isDeducted = ReconciliationLib::getCreditNoteCollectionForReconciliation(new \selling\Customer(), $this->getThirdParty(), $eReconciliation)
					->find(fn($e) => $e instanceof \invoicing\Invoicing and $e->is($eInvoicing))
					->notEmpty();

				$this->assertEquals($type === $typeListed, $isListed, $label.' sur '.$type.' dans « Rapprocher avec ... »');
				$this->assertEquals($type === $typeDeducted, $isDeducted, $label.' sur '.$type.' dans « Avoirs à déduire »');
				$this->assertEquals($isDeducted, $eReconciliation->isCompensation($eInvoicing), $label.' sur '.$type.' : la liste des avoirs et `isCompensation()` disent la même chose');

			}

		}

	}

	/**
	 * Le panneau : le groupe « Avoirs à déduire » n'existe que si le tiers a un avoir ouvert, ses cases
	 * postent `creditNotes[]` sous la forme `source-id`, et son pied porte le total.
	 */
	public function testThePanelShowsTheCreditNoteGroupOnlyWhenNeeded(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, round(3 * self::AMOUNT, 2));
		$eInvoicingCreditNote = $this->createInvoicing(\invoicing\Invoicing::OUT, 381, self::AMOUNT);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, round(2 * self::AMOUNT, 2), 'VIREMENT NET DE L AVOIR');

		$eCashflow = CashflowLib::getById($eCashflow['id']);

		// Comme la page, qui lit la commission retenue sur le virement avant ses listes et son rendu
		\proof\CashflowLib::fillCommission(new \Collection([$eCashflow]));

		$eReconciliation = new Reconciliation([
			'source' => NULL,
			'cashflow' => $eCashflow,
			'paymentMethod' => $this->getMethod(),
			'amount' => round(2 * self::AMOUNT, 2),
		]);

		$cElement = ReconciliationLib::getCollectionForReconciliation(new \selling\Customer(), $this->getThirdParty(), $eReconciliation);
		$cElementCreditNote = ReconciliationLib::getCreditNoteCollectionForReconciliation(new \selling\Customer(), $this->getThirdParty(), $eReconciliation);
		$cPaymentMethod = \payment\MethodLib::getByStructure($this->eStructure, NULL);

		// Comme la page, qui dit sur chaque ligne ce que le rapprochement en fera au-delà de son reste, et sur
		// l'opération où s'écrira son écart automatique
		ReconciliationLib::fillOverpaid($cElement, $eCashflow);
		$eCashflow['gapAccounts'] = ReconciliationLib::getGapAccounts($eCashflow['type'], $eCashflow['date'], 0.0);

		// Le panneau nomme le tiers, que le décor ne charge que par son identifiant
		$eThirdParty = \thirdParty\ThirdPartyLib::getById($this->getThirdParty()['id']);

		$render = fn(\Collection $cElementCreditNote) => new ReconciliationUi()->reconciliate(
			$this->eStructure, $eReconciliation,
			new \selling\Customer(), $eThirdParty,
			$cElement, $cElementCreditNote,
			FALSE, FALSE,
			$cPaymentMethod,
			FALSE, round(2 * self::AMOUNT, 2), 0.0, round(2 * self::AMOUNT, 2),
			[], new \payment\Method(), new \payment\Payment(), FALSE,
		);

		$panel = $render($cElementCreditNote);
		$html = $panel->body;

		$this->assertTrue(str_contains($html, 'data-wrapper="creditNotes"'), 'le groupe des avoirs est rendu, et ses refus s\'y rattachent');
		$this->assertTrue(str_contains($html, 'name="creditNotes[]"'), 'les avoirs se cochent');
		$this->assertTrue(str_contains($html, 'value="'.Reconciliation::INVOICING.'-'.$eInvoicingCreditNote['id'].'"'), 'la case poste la source et l\'identifiant de l\'avoir');
		$this->assertEquals(0, preg_match('/name="creditNotes\\[\\]"[^>]*value="'.Reconciliation::INVOICING.'-'.$eInvoicing['id'].'"/', $html), 'la facture ne se coche pas parmi les avoirs');
		$this->assertEquals(1, preg_match('/name="documents\\[\\]"[^>]*value="'.Reconciliation::INVOICING.'-'.$eInvoicing['id'].'"/', $html), 'la facture se coche parmi les documents à rapprocher');
		$this->assertTrue(str_contains($html, 'reconciliation-documents-total'), 'le pied du groupe porte le total à déduire');
		$this->assertTrue(str_contains($panel->footer, 'reconciliation-breakdown'), 'le décompte loge dans le pied, à côté du bouton');

		$html = $render(new \Collection())->body;

		$this->assertFalse(str_contains($html, 'data-wrapper="creditNotes"'), 'sans avoir ouvert, le groupe n\'existe pas');
		$this->assertFalse(str_contains($html, 'name="creditNotes[]"'), 'et aucune case n\'est rendue');

	}

}
?>
