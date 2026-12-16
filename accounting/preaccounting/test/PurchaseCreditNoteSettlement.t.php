<?php
namespace preaccounting;

/**
 * Le scénario de recette demandé le 17/09 (bout 18 de l'étude de l'engagement) : une facture
 * reçue F1 de 20, réglée seule, un avoir A de 10 sur elle, une facture F2 de 30, puis un seul virement
 * de 20 qui règle F2 moins A.
 *
 * Le virement porte deux règlements, un par document, chacun au signe du sien (`Payment` suit son
 * document depuis le 17/09). Ils naissent du geste de rapprochement lui-même (bout 20) : l'avoir
 * d'abord, de sens contraire au virement, qui porte ce qu'il reste à rapprocher de 20 à 30, puis F2
 * pour ces 30. Avant le bout 20 le décor posait les deux règlements à la main, le rapprochement
 * refusant un avoir d'achat sur un débit : `testCompensatedReconciliation()` éprouve ce geste.
 *
 * À l'engagement, chaque document entre à sa date contre le 401 et chaque règlement solde le sien :
 * une ligne de 401 par document, un groupe lettré par document (décision D4 de l'étude, jamais de
 * règlement en bloc), et la TVA déductible passe de l'attente au 44566 pour le net. En trésorerie, rien
 * n'entre avant l'argent, et les deux règlements écrivent la charge nette et la banque nette du virement.
 *
 * Le livre des recettes, troisième cas, reste en trésorerie et n'écrit ni tiers ni lettre.
 *
 * L'avoir se joue dans ses deux écritures : type 381 aux totaux positifs (la norme), type 380 aux
 * totaux négatifs.
 *
 * Lancement : dev/test package=preaccounting file=PurchaseCreditNoteSettlement
 */
class PurchaseCreditNoteSettlementTest extends FecFixtureTest {

	private const CREDIT_NOTE = 381;

	/** Le sens d'un avoir selon son écriture : 381 positif, 380 négatif. Le règlement suit le signe du document. */
	private const CREDIT_NOTE_WRITINGS = [
		'avoir 381 positif' => [10.00, ['type' => self::CREDIT_NOTE]],
		'avoir 380 négatif' => [-10.00, []],
	];

	/**
	 * Hors des statuts de `Invoicing::acceptPaymentSent()` : rapprocher une facture reçue émet un
	 * événement de règlement vers la plateforme, que la structure de test ne peut pas joindre.
	 */
	private const SILENT = ['pdpStatus' => \invoicing\InvoicingSetting::STATUS_SENT];

	public function testAccrual(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach(self::CREDIT_NOTE_WRITINGS as $label => [$creditNoteAmount, $creditNoteProperties]) {

			$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

			$scenario = $this->playScenario($creditNoteAmount, $creditNoteProperties);

			// Après le mois des documents : les trois pièces à leur date, F1 soldée, l'avoir en attente

			$this->import($this->getDocumentMonth());

			$hashes = $this->getHashes($scenario);

			foreach(['F1', 'A', 'F2', 'règlement de F1'] as $name) {
				$this->assertDiffer(NULL, $hashes[$name], $label.' : '.$name.' entre avec le mois des documents');
			}

			$this->assertEquals(NULL, $hashes['règlement de F2'], $label.' : le virement net attend son mois');
			$this->assertEquals(NULL, $hashes['règlement de A'], $label.' : sa part sur l\'avoir aussi');

			foreach(['F1' => 0, 'A' => 2, 'F2' => 3] as $name => $day) {
				$this->assertEquals([$this->getDocumentDate($day)], $this->getDates($hashes[$name]), $label.' : '.$name.' à sa date');
			}

			$this->assertEquals([$this->getDocumentDate(1)], $this->getDates($hashes['règlement de F1']), $label.' : le règlement de F1 à la date de son mouvement');

			$this->assertEquals(-20.00, $this->sumSupplier([$hashes['F1']]), $label.' : F1 au crédit du fournisseur');
			$this->assertEquals(10.00, $this->sumSupplier([$hashes['A']]), $label.' : A au débit du fournisseur');
			$this->assertEquals(-30.00, $this->sumSupplier([$hashes['F2']]), $label.' : F2 au crédit du fournisseur');

			$document = $this->aggregateOperations($hashes['A']);
			$this->assertEquals(-8.33, $this->sumFromClass($document, self::ACCOUNT_PURCHASE), $label.' : A réduit la charge du HT');
			$this->assertEquals(-1.67, $this->sumFromClass($document, \account\AccountSetting::VAT_BUY_PENDING_CLASS), $label.' : A réduit la TVA en attente');

			$this->assertEquals(10.00, $this->sumSupplier([$hashes['F1'], $hashes['règlement de F1'], $hashes['A']]), $label.' : une créance de 10 sur le fournisseur entre l\'avoir et le règlement');
			$this->assertEquals([], $this->getLetters([$hashes['A'], $hashes['F2']]), $label.' : ni A ni F2 ne sont lettrés avant le virement');

			// Après le mois du virement : une ligne de 401 par document, deux groupes lettrés, la TVA nette

			$this->import($this->getPaymentMonth());

			$hashes = $this->getHashes($scenario);

			$this->assertDiffer(NULL, $hashes['règlement de F2'], $label.' : la part du virement sur F2 est importée');
			$this->assertDiffer(NULL, $hashes['règlement de A'], $label.' : sa part sur A aussi');

			$settlement = [$hashes['règlement de F2'], $hashes['règlement de A']];

			$this->assertEquals(
				[[\journal\Operation::CREDIT, 10.00], [\journal\Operation::DEBIT, 30.00]],
				$this->getSupplierLines($settlement),
				$label.' : une ligne de 401 par document, 30 et 10 en sens inverse'
			);

			$this->assertEquals(-20.00, $this->sumClass($settlement, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : la banque au crédit du virement, 20');
			$this->assertEquals(-3.33, $this->sumClass($settlement, \account\AccountSetting::VAT_BUY_PENDING_CLASS), $label.' : l\'attente soldée pour la TVA nette');
			$this->assertEquals(3.33, $this->sumClass($settlement, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), $label.' : la TVA nette de 20 TTC devient déductible');
			$this->assertEquals(0.0, $this->sumClass($settlement, self::ACCOUNT_PURCHASE), $label.' : aucune charge au règlement');

			$everything = array_values($hashes);
			$this->assertEquals(0.0, $this->sumSupplier($everything), $label.' : le fournisseur est soldé');
			$this->assertEquals(0.0, $this->sumClass($everything, \account\AccountSetting::VAT_BUY_PENDING_CLASS), $label.' : plus de TVA en attente');
			$this->assertEquals(41.67 - 8.33, $this->sumClass($everything, self::ACCOUNT_PURCHASE), $label.' : la charge de F1 et F2 moins A');

			$letterF1 = $this->getLetters([$hashes['F1'], $hashes['règlement de F1']]);
			$letterA = $this->getLetters([$hashes['A'], $hashes['règlement de A']]);
			$letterF2 = $this->getLetters([$hashes['F2'], $hashes['règlement de F2']]);

			foreach(['F1' => $letterF1, 'A' => $letterA, 'F2' => $letterF2] as $name => $letters) {
				$this->assertEquals(2, count($letters), $label.' : '.$name.' et son règlement sont lettrés, 2 lignes');
				$this->assertEquals(1, count(array_unique($letters)), $label.' : '.$name.' et son règlement partagent une lettre : '.implode(', ', $letters));
			}

			$this->assertEquals([$this->getDocumentDate(1)], $this->getLetterDates([$hashes['F1']]), $label.' : F1 lettrée au jour du mouvement qui la solde');
			$this->assertEquals([\Clock::date()], $this->getLetterDates([$hashes['A'], $hashes['F2']]), $label.' : A et F2 lettrés au jour du virement net');

			$this->assertEquals(3, count(array_unique(array_merge($letterF1, $letterA, $letterF2))), $label.' : un groupe lettré par document, le virement en solde deux');

		}

	}

	public function testCash(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach(self::CREDIT_NOTE_WRITINGS as $label => [$creditNoteAmount, $creditNoteProperties]) {

			$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);

			$scenario = $this->playScenario($creditNoteAmount, $creditNoteProperties);

			$this->import($this->getDocumentMonth());

			$hashes = $this->getHashes($scenario);

			foreach(['F1', 'A', 'F2'] as $name) {
				$this->assertEquals(NULL, $hashes[$name], $label.' : en trésorerie '.$name.' n\'a pas de pièce, rien à l\'avoir');
			}

			$this->assertDiffer(NULL, $hashes['règlement de F1'], $label.' : le règlement de F1 porte sa charge');

			$this->import($this->getPaymentMonth());

			$hashes = $this->getHashes($scenario);

			$settlement = [$hashes['règlement de F2'], $hashes['règlement de A']];

			$this->assertDiffer(NULL, $hashes['règlement de F2'], $label.' : la part du virement sur F2 est importée');
			$this->assertDiffer(NULL, $hashes['règlement de A'], $label.' : sa part sur A aussi');

			$this->assertEquals(25.00, $this->sumClass([$hashes['règlement de F2']], self::ACCOUNT_PURCHASE), $label.' : la charge de F2 au débit, 30 TTC');
			$this->assertEquals(-8.33, $this->sumClass([$hashes['règlement de A']], self::ACCOUNT_PURCHASE), $label.' : celle de A au crédit, 10 TTC');
			$this->assertEquals(-20.00, $this->sumClass($settlement, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : la banque au crédit du virement, 20');
			$this->assertEquals(3.33, $this->sumClass($settlement, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), $label.' : la TVA déductible nette');
			$this->assertEquals(0.0, $this->sumSupplier($settlement), $label.' : aucun compte de tiers');
			$this->assertEquals(0.0, $this->sumClass($settlement, \account\AccountSetting::VAT_BUY_PENDING_CLASS), $label.' : aucune TVA en attente');
			$this->assertEquals([], $this->getLetters($settlement), $label.' : rien à lettrer');

		}

	}

	/**
	 * Le livre des recettes se tient avec un registre des achats, c'est une obligation : une facture reçue
	 * y entre avec son règlement, au débit du compte unique des achats et de la TVA déductible, sans
	 * ligne de banque. Elle s'écrivait au débit du compte unique des produits avec de la TVA collectée,
	 * `RatioTransactionLib::getAccountFromItem()` ne lisant pas le sens du document (corrigé le 19/09).
	 */
	public function testCashReceipts(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach(self::CREDIT_NOTE_WRITINGS as $label => [$creditNoteAmount, $creditNoteProperties]) {

			$label = 'livre des recettes, '.$label;

			$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

			$scenario = $this->playScenario($creditNoteAmount, $creditNoteProperties);

			$this->import($this->getDocumentMonth());
			$this->import($this->getPaymentMonth());

			$hashes = $this->getHashes($scenario);

			foreach(['F1', 'A', 'F2'] as $name) {
				$this->assertEquals(NULL, $hashes[$name], $label.' : '.$name.' n\'a pas de pièce');
			}

			$settlement = [$hashes['règlement de F1'], $hashes['règlement de F2'], $hashes['règlement de A']];

			foreach($settlement as $hash) {
				$this->assertDiffer(NULL, $hash, $label.' : chaque règlement est importé');
			}

			$net = [$hashes['règlement de F2'], $hashes['règlement de A']];

			$this->assertEquals(25.00 - 8.33, $this->sumClass($net, (string)\account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS), $label.' : le registre des achats porte F2 moins A, hors taxe');
			$this->assertEquals(3.33, $this->sumClass($net, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT), $label.' : la TVA déductible nette');
			$this->assertEquals(0.0, $this->sumClass($settlement, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS), $label.' : aucun compte de produits pour un achat');
			$this->assertEquals(0.0, $this->sumClass($settlement, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), $label.' : aucune TVA collectée pour un achat');
			$this->assertEquals(0.0, $this->sumClass($settlement, \account\AccountSetting::BANK_ACCOUNT_CLASS), $label.' : aucune ligne de banque au livre des recettes');

			$this->assertEquals(0.0, $this->sumSupplier($settlement), $label.' : aucun compte de tiers');
			$this->assertEquals(0.0, $this->sumClass($settlement, \account\AccountSetting::VAT_BUY_PENDING_CLASS), $label.' : aucune TVA en attente');
			$this->assertEquals([], $this->getLetters($settlement), $label.' : rien à lettrer');

		}

	}

	/**
	 * Le rapprochement compensé, geste par geste, dans les quatre régimes : il ne dépend ni de la tenue
	 * ni de la TVA, et c'est ce que le parcours vérifie. Un virement de 20 ne peut pas recevoir une
	 * facture de 30 ; l'avoir de 10, de sens contraire, porte le reste à rapprocher à 30 ; la facture
	 * y entre alors, et le virement est rapproché en entier.
	 */
	public function testCompensatedReconciliation(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			foreach(self::CREDIT_NOTE_WRITINGS as $writing => [$creditNoteAmount, $creditNoteProperties]) {

				$label = $accountingMode.', '.($hasVat ? 'avec TVA' : 'sans TVA').', '.$writing;

				$this->setRegime($accountingMode);

				// L'assujettissement est porté par les documents : une structure non assujettie reçoit
				// des factures dont la TVA n'est pas la sienne, et les traite TTC, sans taux.
				$vatRate = $hasVat ? 20.0 : 0.0;
				$properties = self::SILENT + ['hasVat' => $hasVat];

				$eInvoicingA = $this->createInvoicingIn($creditNoteAmount, $vatRate, $creditNoteProperties + $properties + ['date' => $this->getDocumentDate(2)]);
				$eInvoicingF2 = $this->createInvoicingIn(30.00, $vatRate, $properties + ['date' => $this->getDocumentDate(3)]);
				$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, -20.00, 'Virement compensé du décor');

				$this->assertEquals(-20.00, $this->getMissing($eCashflow), $label.' : le virement sort 20');

				$fw = $this->reconcile($eInvoicingF2, $eCashflow, 30.00);

				$this->assertTrue($fw->has('Reconciliation::amount.tooHigh'), $label.' : 30 ne tiennent pas dans un virement de 20');
				$this->assertEquals(-20.00, $this->getMissing($eCashflow), $label.' : et rien n\'est rapproché');

				$fw = $this->reconcile($eInvoicingA, $eCashflow, 15.00);

				$this->assertTrue($fw->has('Reconciliation::amount.tooHigh'), $label.' : un avoir de 10 ne compense pas 15');

				$fw = $this->reconcile($eInvoicingA, $eCashflow, 10.00);

				$this->assertTrue($fw->ok(), $label.' : l\'avoir d\'achat est accepté sur le virement qui le déduit');
				$this->assertEquals(-30.00, $this->getMissing($eCashflow), $label.' : il porte le reste à rapprocher à 30');
				$this->assertEquals(\bank\Cashflow::PARTIAL, \bank\CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], $label.' : le virement est rapproché en partie');
				$this->assertEquals($creditNoteAmount, $this->getPaymentOnCashflow($eInvoicingA, $eCashflow)['amountIncludingVat'], $label.' : le règlement de l\'avoir suit le signe de son document');

				$fw = $this->reconcile($eInvoicingF2, $eCashflow, 30.00);

				$this->assertTrue($fw->ok(), $label.' : la facture de 30 entre alors');
				$this->assertEquals(0.0, $this->getMissing($eCashflow), $label.' : il ne reste rien à rapprocher');
				$this->assertEquals(\bank\Cashflow::TOTAL, \bank\CashflowLib::getById($eCashflow['id'])['reconciliationStatus'], $label.' : le virement est rapproché en entier');
				$this->assertEquals(30.00, $this->getPaymentOnCashflow($eInvoicingF2, $eCashflow)['amountIncludingVat'], $label.' : le règlement de la facture vaut 30');

				$amounts = \bank\Reconciliation::model()
					->select(['id', 'amount'])
					->whereCashflow($eCashflow)
					->sort(['id' => SORT_ASC])
					->getCollection()
					->getColumn('amount');

				$this->assertEquals([10.00, -30.00], $amounts, $label.' : deux rapprochements, au sens de l\'argent de chacun : '.implode(', ', $amounts));

				// Un avoir plus grand que le virement : ce que le virement sort ne borne pas ce qui le
				// compense, seul ce que l'avoir vaut le borne.
				$eInvoicingSmall = $this->createInvoicingIn(15.00, $vatRate, $properties + ['date' => $this->getDocumentDate(3)]);
				$eInvoicingLarge = $this->createInvoicingIn($creditNoteAmount, $vatRate, $creditNoteProperties + $properties + ['date' => $this->getDocumentDate(2)]);
				$eCashflowSmall = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, -5.00, 'Petit virement compensé du décor');

				$this->assertTrue($this->reconcile($eInvoicingLarge, $eCashflowSmall, 10.00)->ok(), $label.' : un avoir de 10 compense un virement de 5');
				$this->assertTrue($this->reconcile($eInvoicingSmall, $eCashflowSmall, 15.00)->ok(), $label.' : dont la facture de 15 fait le reste');
				$this->assertEquals(0.0, $this->getMissing($eCashflowSmall), $label.' : 15 moins 10, le virement de 5 est rapproché en entier');

			}

		});

	}

	private function getMissing(\bank\Cashflow $eCashflow): float {

		return \bank\CashflowLib::getById($eCashflow['id'])->getReconciliationMissing();

	}

	/**
	 * F1 au premier jour de l'exercice, réglée le lendemain, A le surlendemain, F2 le jour d'après, et le
	 * virement net du jour. Deux mois, deux imports.
	 *
	 * @return array{invoicings: array<string, \invoicing\Invoicing>, payments: array<string, \payment\Payment>}
	 */
	private function playScenario(float $creditNoteAmount, array $creditNoteProperties): array {

		$eInvoicingF1 = $this->createInvoicingIn(20.00, 20.0, self::VAT_DUE_ON_PAYMENT + ['date' => $this->getDocumentDate(0)]);
		$eInvoicingA = $this->createInvoicingIn($creditNoteAmount, 20.0, $creditNoteProperties + self::SILENT + self::VAT_DUE_ON_PAYMENT + ['date' => $this->getDocumentDate(2)]);
		$eInvoicingF2 = $this->createInvoicingIn(30.00, 20.0, self::SILENT + self::VAT_DUE_ON_PAYMENT + ['date' => $this->getDocumentDate(3)]);

		$eCashflowF1 = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, -20.00, 'Virement de F1 du décor', $this->getDocumentDate(1));
		$eCashflowNet = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, -20.00, 'Virement de F2 moins A du décor');

		$ePaymentF1 = $this->createPaymentOnInvoicing($eInvoicingF1, 20.00, $eCashflowF1, ['paidAt' => $this->getDocumentDate(1)]);

		// L'avoir avant la facture : c'est lui qui fait la place des 30 de F2 sur un virement de 20
		$this->reconcile($eInvoicingA, $eCashflowNet, 10.00);
		$this->reconcile($eInvoicingF2, $eCashflowNet, 30.00);

		return [
			'invoicings' => ['F1' => $eInvoicingF1, 'A' => $eInvoicingA, 'F2' => $eInvoicingF2],
			'payments' => [
				'règlement de F1' => $ePaymentF1,
				'règlement de F2' => $this->getPaymentOnCashflow($eInvoicingF2, $eCashflowNet),
				'règlement de A' => $this->getPaymentOnCashflow($eInvoicingA, $eCashflowNet),
			],
			'cashflow' => $eCashflowNet,
		];

	}

	/**
	 * Le geste de l'écran : le formulaire poste un montant positif, `build()` lui rend son sens, et
	 * `ReconciliationLib::create()` fait naître le règlement. Le refus est rendu, pas levé : le cas le lit.
	 */
	private function reconcile(\invoicing\Invoicing $eInvoicing, \bank\Cashflow $eCashflow, float $amount): \FailWatch {

		$this->setAdminOnline();

		\structure\Structure::setConnected($this->getStructureFull());

		$fw = new \FailWatch();

		$eReconciliation = new \bank\Reconciliation(['source' => \bank\Reconciliation::INVOICING]);

		$eReconciliation->build(\bank\ReconciliationLib::getPropertiesCreate(), [
			'source' => \bank\Reconciliation::INVOICING,
			'cashflow' => $eCashflow['id'],
			'invoicing' => $eInvoicing['id'],
			'paymentMethod' => $this->getMethodTransfer()['id'],
			'amount' => $amount,
		]);

		if($fw->ok()) {
			\bank\ReconciliationLib::create($eReconciliation);
		}

		return $fw;

	}

	private function getPaymentOnCashflow(\invoicing\Invoicing $eInvoicing, \bank\Cashflow $eCashflow): \payment\Payment {

		return \payment\PaymentTransactionLib::getAll(\invoicing\InvoicingLib::getById($eInvoicing['id']))
			->find(fn(\payment\Payment $ePayment) => $ePayment['cashflow']->notEmpty() and $ePayment['cashflow']->is($eCashflow), limit: 1, default: new \payment\Payment());

	}

	/** Les empreintes du scénario, relues en base : NULL tant que la pièce n'est pas importée. */
	private function getHashes(array $scenario): array {

		$hashes = [];

		foreach($scenario['invoicings'] as $name => $eInvoicing) {
			$hashes[$name] = \invoicing\InvoicingLib::getById($eInvoicing['id'])['accountingHash'];
		}

		foreach($scenario['payments'] as $name => $ePayment) {
			$hashes[$name] = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];
		}

		return $hashes;

	}

	private function getDocumentDate(int $day): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['startDate'].' + '.$day.' day'));

	}

	/** Le mois des documents : le premier de l'exercice, échu par construction. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du virement net : celui du jour. */
	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	private function import(string $from): void {

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'invoicing', $from, $this->getRegister(), \invoicing\Invoicing::IN);

	}

	/** Le solde signé d'une classe sur plusieurs pièces. */
	private function sumClass(array $hashes, string $class): float {

		$sum = 0.0;

		foreach($hashes as $hash) {
			$sum += $this->sumFromClass($this->aggregateOperations($hash), $class);
		}

		return round($sum, 2);

	}

	private function sumSupplier(array $hashes): float {

		return $this->sumClass($hashes, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS);

	}

	/** Les lignes de 401 de ces pièces, sens et montant, triées pour ne pas dépendre de l'ordre d'import. */
	private function getSupplierLines(array $hashes): array {

		$cOperation = \journal\Operation::model()
			->select(['id', 'accountLabel', 'type', 'amount'])
			->whereHash('IN', $hashes)
			->getCollection();

		$lines = [];

		foreach($cOperation as $eOperation) {
			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS)) {
				$lines[] = [$eOperation['type'], (float)$eOperation['amount']];
			}
		}

		sort($lines);

		return $lines;

	}

	/** Les dates distinctes des écritures d'une pièce. */
	private function getDates(string $hash): array {

		return array_values(array_unique(\journal\Operation::model()
			->select(['id', 'date'])
			->whereHash($hash)
			->getCollection()
			->getColumn('date')));

	}

	/** Les dates de lettrage distinctes des lignes de tiers de ces pièces. */
	private function getLetterDates(array $hashes): array {

		return array_values(array_unique(\journal\Operation::model()
			->select(['id', 'letteredAt'])
			->whereHash('IN', $hashes)
			->whereLettering('!=', NULL)
			->getCollection()
			->getColumn('letteredAt')));

	}

	/** Les lettres des lignes de tiers de ces pièces. */
	private function getLetters(array $hashes): array {

		return \journal\Operation::model()
			->select(['id', 'lettering'])
			->whereHash('IN', $hashes)
			->whereLettering('!=', NULL)
			->getCollection()
			->getColumn('lettering');

	}

}
?>
