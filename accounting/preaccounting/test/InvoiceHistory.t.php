<?php
namespace preaccounting;

/**
 * L'historique d'une facture de vente dit sa vie comptable : son rapprochement en banque ou dans un cahier de
 * caisse, le passage en comptabilité de la facture et de ses règlements, et chacun de ces gestes défait. La
 * ligne s'écrit au geste (`selling\HistoryLib::createByPayments()`), et un geste défait en ajoute une sans
 * rien effacer (décidé le 2026-11-28).
 *
 * À l'engagement, la facture et son règlement sont deux pièces, donc deux lignes ; au livre des recettes, le
 * règlement porte tout et la facture n'en a qu'une (`preaccounting\InvoiceLib`, la facture n'y a pas
 * d'empreinte). La reprise (`InvoiceHistoryLib`) écrit pour l'existant les lignes qu'un geste aurait écrites,
 * une seule fois.
 *
 * Lancement : dev/test package=preaccounting file=InvoiceHistory
 */
class InvoiceHistoryTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	public function testEachRegimeTheBankAndTheAccountingWriteTheirLines(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$isAccrual = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$this->setRegime($accountingMode);

			[$eInvoice, $ePayment] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 120.00);

			$this->assertEquals(['invoice-bank-reconciled' => 1], $this->getEvents($eInvoice), $label.' : le rapprochement écrit sa ligne');
			$this->assertEquals([$ePayment['id']], $this->getPayments($eInvoice, 'invoice-bank-reconciled'), $label.' : sous le règlement rapproché');

			$this->import($this->getDocumentMonth());
			$this->import($this->getPaymentMonth());

			$expected = ['invoice-bank-reconciled' => 1, 'invoice-payment-accounted' => 1];

			if($isAccrual) {
				$expected['invoice-accounted'] = 1;
			}

			ksort($expected);

			$this->assertEquals($expected, $this->getEvents($eInvoice), $label.' : '.($isAccrual ? 'la facture et son règlement, deux lignes' : 'le règlement seul, une ligne'));

			$this->import($this->getPaymentMonth());

			$this->assertEquals($expected, $this->getEvents($eInvoice), $label.' : un import rejoué n\'écrit rien');

			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			\journal\OperationLib::deleteByHash($paymentHash);

			$expected['invoice-payment-unaccounted'] = 1;
			ksort($expected);
			$this->assertEquals($expected, $this->getEvents($eInvoice), $label.' : le règlement retiré de la comptabilité ajoute sa ligne, sans effacer la précédente');

			$this->unreconcile($ePayment);

			$expected['invoice-bank-unreconciled'] = 1;
			ksort($expected);
			$this->assertEquals($expected, $this->getEvents($eInvoice), $label.' : le rapprochement défait ajoute sa ligne');

		});

	}

	public function testEachRegimeTheCashRegisterWritesItsLines(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			$eSale = $this->createSaleWithItems($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, withPayment: FALSE);
			$eInvoice = $this->createInvoice($eSale);
			$ePayment = $this->createPayment($eInvoice, 120.00, $this->getMethod());

			$eCash = $this->createCashDraft(\selling\InvoiceLib::getById($eInvoice['id']), $ePayment, $hasVat ? 20.0 : 0.0);

			$this->assertEquals(['invoice-cash-reconciled' => 1], $this->getEvents($eInvoice), $label.' : le rattachement au cahier écrit sa ligne');
			$this->assertEquals([$ePayment['id']], $this->getPayments($eInvoice, 'invoice-cash-reconciled'), $label.' : sous le règlement rattaché');

			\cash\CashLib::delete(\cash\CashLib::getById($eCash['id']));

			$this->assertEquals(['invoice-cash-reconciled' => 1, 'invoice-cash-unreconciled' => 1], $this->getEvents($eInvoice), $label.' : la ligne de caisse retirée ajoute sa ligne');

		});

	}

	/**
	 * La ligne de caisse importée passe son règlement sous son empreinte (`ImportLib`, `setImported()`), et
	 * `setImportedByExternal()` n'écrit pas de seconde ligne pour l'autre règlement de la facture : un seul geste, une
	 * seule ligne, même pour une facture réglée en deux fois.
	 */
	public function testEachRegimeTheCashImportWritesOneLine(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			$eSale = $this->createSaleWithItems($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, withPayment: FALSE);
			$eInvoice = $this->createInvoice($eSale);
			$ePayment = $this->createPayment($eInvoice, 60.00, $this->getMethod());
			$this->createPayment($eInvoice, 60.00, $this->getMethod());

			$this->createCashSelling(\selling\InvoiceLib::getById($eInvoice['id']), $ePayment, 60.00, $hasVat ? 20.0 : 0.0);

			$this->importCash();

			$this->assertDiffer(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], $label.' : le règlement est passé avec la ligne de caisse');
			$this->assertEquals(['invoice-cash-reconciled' => 1, 'invoice-payment-accounted' => 1], $this->getEvents($eInvoice), $label.' : une ligne pour le passage en comptabilité');

		});

	}

	/**
	 * Une vente réglée, rapprochée dans le cahier de caisse, en banque ou intégrée en comptabilité, puis facturée : la
	 * facture reprend le règlement de la vente (`PaymentTransactionLib::associateFinalInvoice()`), mais le geste a été
	 * fait sur la vente, et l'historique de la facture n'en dit rien, ni à la facturation ni par la reprise (décidé le
	 * 2026-11-28). Le retrait de ce geste, fait sur la facture, ne s'y écrit pas non plus. Un geste fait sur la facture
	 * après sa création écrit sa ligne.
	 */
	public function testEachRegimeASaleGestureStaysOffItsInvoice(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$items = $hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT;
			$vatRate = $hasVat ? 20.0 : 0.0;

			$this->setRegime($accountingMode);

			$eSaleAccounted = $this->createSaleWithItems($items);
			$ePaymentAccounted = \payment\PaymentTransactionLib::getAll($eSaleAccounted)->first();
			$this->createCashSelling($eSaleAccounted, $ePaymentAccounted, 120.00, $vatRate);

			$this->importCash();

			if($this->assertDecorPresent(\payment\PaymentLib::getById($ePaymentAccounted['id'])['accountingHash'] !== NULL, 'un règlement de vente passé en comptabilité avec sa ligne de caisse') === FALSE) {
				return;
			}

			// Rapprochée après l'import : sa ligne de caisse reste hors de la comptabilité
			$eSaleCash = $this->createSaleWithItems($items);
			$ePaymentCash = \payment\PaymentTransactionLib::getAll($eSaleCash)->first();
			$this->createCashSelling($eSaleCash, $ePaymentCash, 120.00, $vatRate);

			$eSaleBank = $this->createSaleWithItems($items, withPayment: FALSE);
			$ePaymentBank = $this->reconcileSalePayment($eSaleBank, 120.00);

			$this->ageSaleGestures([$eSaleAccounted, $eSaleCash, $eSaleBank]);

			$eInvoiceAccounted = $this->createInvoice($eSaleAccounted);
			$eInvoiceCash = $this->createInvoice($eSaleCash);
			$eInvoiceBank = $this->createInvoice($eSaleBank);

			$this->assertEquals($eInvoiceCash['id'], \payment\PaymentLib::getById($ePaymentCash['id'])['invoice']['id'], $label.' : la facture reprend le règlement de la vente rapprochée en caisse');
			$this->assertEquals($eInvoiceBank['id'], \bank\Reconciliation::model()->select(['invoice'])->wherePayment($ePaymentBank)->get()['invoice']['id'], $label.' : et le rapprochement bancaire de la vente');

			$this->assertEquals([], $this->getEvents($eInvoiceAccounted), $label.' : la facture d\'une vente intégrée ne dit ni son rapprochement ni son passage en comptabilité');
			$this->assertEquals([], $this->getEvents($eInvoiceCash), $label.' : la facture d\'une vente rapprochée en caisse ne dit pas ce rapprochement');
			$this->assertEquals([], $this->getEvents($eInvoiceBank), $label.' : la facture d\'une vente rapprochée en banque ne dit pas ce rapprochement');

			$this->assertEquals([], $this->getMissing($eInvoiceAccounted), $label.' : la reprise n\'attend rien sur la vente intégrée');
			$this->assertEquals([], $this->getMissing($eInvoiceCash), $label.' : ni sur la vente rapprochée en caisse');
			$this->assertEquals([], $this->getMissing($eInvoiceBank), $label.' : ni sur la vente rapprochée en banque');

			$this->unreconcile($ePaymentBank);
			\payment\PaymentAccountingLib::cancelAccounting($this->eStructure, \payment\PaymentLib::getById($ePaymentAccounted['id'])['accountingHash']);

			$this->assertEquals([], $this->getEvents($eInvoiceBank), $label.' : le rapprochement de la vente défait sur la facture ne s\'y écrit pas');
			$this->assertEquals([], $this->getEvents($eInvoiceAccounted), $label.' : ni son passage en comptabilité retiré');

			// Fait sur la facture après sa création, le passage en comptabilité de la ligne de caisse écrit sa ligne
			$this->importCash();

			$this->assertEquals(['invoice-payment-accounted' => 1], $this->getEvents($eInvoiceCash), $label.' : un geste fait sur la facture écrit sa ligne');
			$this->assertEquals([], $this->getMissing($eInvoiceCash), $label.' : que la reprise n\'attend plus');

		});

	}

	/**
	 * Une facture générée de nouveau après son rapprochement : `selling\InvoiceLib::generate()` avance son `createdAt`,
	 * mais sa création reste celle de sa ligne `invoice-created`. Le rapprochement fait sur elle garde sa ligne, la
	 * reprise ne l'attend pas une seconde fois, la réparation ne la retire pas.
	 */
	public function testEachRegimeARegeneratedInvoiceKeepsItsLines(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			[$eInvoice] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 120.00);

			// La date que chaque génération pose, deux jours après le rapprochement. En direct : la génération
			// produit aussi le document, dont le test n'a pas besoin
			\selling\Invoice::model()->update($eInvoice, ['createdAt' => new \Sql('NOW() + INTERVAL 2 DAY')]);

			if($this->assertDecorPresent($this->getEvents($eInvoice) === [InvoiceHistoryLib::BANK => 1], 'une facture rapprochée après sa création, générée de nouveau') === FALSE) {
				return;
			}

			$this->assertEquals([], $this->getMissing($eInvoice), $label.' : la reprise n\'attend rien de plus');
			$this->assertEquals([], $this->getRetained($eInvoice), $label.' : la réparation ne retire pas la ligne du rapprochement');

		});

	}

	/**
	 * Une vente rapprochée en banque par un règlement que le rapprochement a créé, facturée, puis le rapprochement
	 * défait : le règlement est supprimé avec lui, et son retrait ne s'écrit pas sur la facture, qui n'en porte pas la
	 * pose.
	 */
	public function testEachRegimeAnUndoneSaleReconciliationStaysOffItsInvoice(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			$eSale = $this->createSaleWithItems($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, withPayment: FALSE);
			$ePayment = $this->reconcileSalePayment($eSale, 120.00);

			// Comme un rapprochement fait depuis l'écran des opérations, qui crée le règlement de la vente
			// (`ReconciliationLib::create()`) : aucun build() ne porte cette marque
			\bank\Reconciliation::model()->wherePayment($ePayment)->update(['isPaymentCreated' => TRUE]);

			$this->ageSaleGestures([$eSale]);

			$eInvoice = $this->createInvoice($eSale);

			$this->unreconcile($ePayment);

			if($this->assertDecorPresent(\payment\Payment::model()->whereId($ePayment['id'])->exists() === FALSE, 'le règlement créé par le rapprochement, supprimé avec lui') === FALSE) {
				return;
			}

			$this->assertEquals([], $this->getEvents($eInvoice), $label.' : ni pose ni retrait sur la facture');

		});

	}

	/**
	 * Une facture qui garde le règlement de sa vente, rapproché en caisse avant elle, et en reçoit un second,
	 * rapproché après sa création. Un retrait de masse qui les défait tous deux (remise à zéro, cahier supprimé)
	 * s'écrit, signé du second, qui porte la pose ; et la réparation ne retient pas le retrait que le lot du
	 * 2026-11-28 signait du premier.
	 */
	public function testEachRegimeAMassUndoIsSignedByThePosedPayment(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$items = $hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT;
			$vatRate = $hasVat ? 20.0 : 0.0;

			$this->setRegime($accountingMode);

			$eSale = $this->createSaleWithItems($items, withPayment: FALSE);
			$ePaymentSale = $this->createPayment($eSale, 70.00);
			$this->createCashSelling($eSale, $ePaymentSale, 70.00, $vatRate);

			$this->ageSaleGestures([$eSale]);

			$eInvoice = $this->createInvoice($eSale);
			$ePaymentInvoice = $this->createPayment($eInvoice, 50.00);
			$this->createCashSelling($eInvoice, $ePaymentInvoice, 50.00, $vatRate);

			if($this->assertDecorPresent(
				$ePaymentSale['id'] < $ePaymentInvoice['id'] and
				$this->getPayments($eInvoice, InvoiceHistoryLib::CASH) === [$ePaymentInvoice['id']],
				'le règlement de la vente, plus ancien et sans pose, et celui de la facture, posé'
			) === FALSE) {
				return;
			}

			// Le règlement de la vente défait seul : la pose que la facture porte pour l'autre règlement ne le justifie pas
			\selling\HistoryLib::createByElement(new \selling\Invoice(['id' => $eInvoice['id'], 'structure' => $this->eStructure]), 'invoice-cash-unreconciled', ePayment: $ePaymentSale);

			$this->assertEquals([], $this->getPayments($eInvoice, 'invoice-cash-unreconciled'), $label.' : le retrait du seul règlement de la vente ne s\'écrit pas');

			\selling\HistoryLib::createByPayments(
				\selling\HistoryLib::getPaymentsWithInvoice(\payment\Payment::model()->whereId('IN', [$ePaymentSale['id'], $ePaymentInvoice['id']])),
				'invoice-cash-unreconciled'
			);

			$this->assertEquals([$ePaymentInvoice['id']], $this->getPayments($eInvoice, 'invoice-cash-unreconciled'), $label.' : le retrait s\'écrit, signé du règlement de la pose');

			// Le retrait tel que le lot du 2026-11-28 l'écrivait, signé du plus petit règlement de la facture. En direct :
			// createByElement() ne l'écrit plus, c'est l'état laissé avant lui que la réparation doit lire
			$eHistoryOld = new \selling\History([
				'structure' => $this->eStructure,
				'event' => \selling\Event::model()->select(['id'])->whereFqn('invoice-cash-unreconciled')->get(),
				'invoice' => $eInvoice,
				'source' => \selling\History::INVOICE,
				'payment' => $ePaymentSale,
			]);
			\selling\History::model()->insert($eHistoryOld);

			$this->assertEquals([$ePaymentInvoice['id'], $ePaymentSale['id']], $this->getPayments($eInvoice, 'invoice-cash-unreconciled'), $label.' : décor, les deux retraits, dans l\'ordre de leur écriture');
			$this->assertEquals([], $this->getRetained($eInvoice), $label.' : la réparation ne retient aucun des deux retraits');

		});

	}

	/**
	 * Une vente réglée en deux fois, chaque règlement sur sa ligne de caisse et passé en comptabilité, puis facturée,
	 * et une facture d'acompte qui reprend un règlement déjà rapproché et intégré : rien ne s'écrit sur la facture,
	 * ni par le geste ni par la reprise.
	 */
	public function testEachRegimeAnInvoiceTakesNoLineForTheGesturesOfItsSale(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$items = $hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT;
			$vatRate = $hasVat ? 20.0 : 0.0;

			$this->setRegime($accountingMode);

			$eSale = $this->createSaleWithItems($items, withPayment: FALSE);
			$ePaymentFirst = $this->createPayment($eSale, 70.00);
			$ePaymentSecond = $this->createPayment($eSale, 50.00);
			$this->createCashSelling($eSale, $ePaymentFirst, 70.00, $vatRate);
			$this->createCashSelling($eSale, $ePaymentSecond, 50.00, $vatRate);

			$eSaleDeposit = $this->createSaleWithItems($items, withPayment: FALSE);
			$ePaymentDeposit = $this->createPayment($eSaleDeposit, 40.00);
			$this->createCashSelling($eSaleDeposit, $ePaymentDeposit, 40.00, $vatRate);

			$this->importCash();

			if($this->assertDecorPresent(
				\payment\PaymentLib::getById($ePaymentFirst['id'])['accountingHash'] !== NULL and
				\payment\PaymentLib::getById($ePaymentSecond['id'])['accountingHash'] !== NULL and
				\payment\PaymentLib::getById($ePaymentDeposit['id'])['accountingHash'] !== NULL,
				'trois règlements de vente passés en comptabilité avec leur ligne de caisse'
			) === FALSE) {
				return;
			}

			$this->ageSaleGestures([$eSale, $eSaleDeposit]);

			$eInvoice = $this->createInvoice($eSale);

			$this->assertEquals([], $this->getEvents($eInvoice), $label.' : aucune ligne pour les deux lignes de caisse et les deux jeux d\'écritures de la vente');
			$this->assertEquals([], $this->getMissing($eInvoice), $label.' : et la reprise n\'en attend aucune');

			$eInvoiceDeposit = $this->createInvoiceDeposit($eSaleDeposit, $ePaymentDeposit);

			$this->assertEquals($eInvoiceDeposit['id'], \payment\PaymentLib::getById($ePaymentDeposit['id'])['invoice']['id'], $label.' : la facture d\'acompte reprend le règlement');
			$this->assertEquals([], $this->getEvents($eInvoiceDeposit), $label.' : la facture d\'acompte ne dit ni le rapprochement ni le passage en comptabilité de la vente');
			$this->assertEquals([], $this->getMissing($eInvoiceDeposit), $label.' : et la reprise n\'en attend aucun');

		});

	}

	/**
	 * Deux règlements d'une facture rattachés à une même ligne de caisse après sa création : la reprise n'attend
	 * qu'une ligne pour eux deux, comme le rattachement n'en écrit qu'une (`selling\HistoryLib::createByPayments()`).
	 */
	public function testEachRegimeTheRepriseTakesOneLineForPaymentsSharingACash(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$items = $hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT;

			$this->setRegime($accountingMode);

			$eInvoice = $this->createInvoice($this->createSaleWithItems($items, withPayment: FALSE));
			$ePaymentFirst = $this->createPayment($eInvoice, 70.00);
			$ePaymentSecond = $this->createPayment($eInvoice, 50.00);
			$eCash = $this->createCashSelling($eInvoice, $ePaymentFirst, 120.00, $hasVat ? 20.0 : 0.0);

			// Le second règlement rejoint la ligne de caisse du premier comme `SuggestionLib::importCreate()` y pose
			// le sien : aucun build() ne porte ce lien, que seul le rattachement au cahier écrit
			\payment\Payment::model()->update($ePaymentSecond, [
				'cash' => $eCash,
				'cashStatus' => \payment\Payment::VALID
			]);

			// La facture telle qu'avant le déploiement du 2026-11-28 : sans la ligne que le rattachement vient d'écrire.
			// En direct, faute de Lib : aucun geste du produit ne retire une ligne de pose
			\selling\History::model()
				->whereStructure($this->eStructure)
				->whereInvoice($eInvoice)
				->whereEvent(\selling\Event::model()->select(['id'])->whereFqn(InvoiceHistoryLib::CASH)->get())
				->delete();

			if($this->assertDecorPresent(
				$this->getEvents($eInvoice) === [] and
				\payment\PaymentLib::getById($ePaymentSecond['id'])['cash']['id'] === $eCash['id'],
				'deux règlements de la facture sur une même ligne de caisse, sans ligne d\'historique'
			) === FALSE) {
				return;
			}

			$lines = $this->getMissing($eInvoice);

			$this->assertEquals([InvoiceHistoryLib::CASH => 1], $this->countByEvent($lines), $label.' : une seule ligne pour la ligne de caisse des deux règlements');
			$this->assertEquals([$ePaymentFirst['id'], $ePaymentSecond['id']], $lines[0]['payments'] ?? [], $label.' : qui nomme les deux règlements');

		});

	}

	/**
	 * Ce que le lot du 2026-11-28 a écrit pour un geste fait sur la vente avant sa facture se retire
	 * (`InvoiceHistoryLib::getAnterior()`) : la ligne de la reprise, datée du geste, et celle de la facturation, pour un
	 * geste en place ou défait depuis avec son retrait. Les lignes d'un geste fait sur une facture restent.
	 */
	public function testEachRegimeTheRepairRemovesTheLinesOfSaleGesturesOnly(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$items = $hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT;

			$this->setRegime($accountingMode);

			$eSaleCash = $this->createSaleWithItems($items);
			$ePaymentCash = \payment\PaymentTransactionLib::getAll($eSaleCash)->first();
			$eCash = $this->createCashSelling($eSaleCash, $ePaymentCash, 120.00, $hasVat ? 20.0 : 0.0);

			$eSaleBank = $this->createSaleWithItems($items, withPayment: FALSE);
			$ePaymentBank = $this->reconcileSalePayment($eSaleBank, 120.00);

			$this->ageSaleGestures([$eSaleCash, $eSaleBank]);

			$eInvoiceCash = $this->createInvoice($eSaleCash);
			$eInvoiceBank = $this->createInvoice($eSaleBank);

			[$eInvoiceKept, $ePaymentKept] = $this->createInvoiceReconciled($items, 120.00);

			if($this->assertDecorPresent(
				$this->getEvents($eInvoiceCash) === [] and
				$this->getEvents($eInvoiceBank) === [] and
				$this->getEvents($eInvoiceKept) === ['invoice-bank-reconciled' => 1],
				'deux factures de ventes rapprochées avant elles, sans ligne, et une facture rapprochée après sa création'
			) === FALSE) {
				return;
			}

			$eCash = \cash\Cash::model()->select(['createdAt'])->whereId($eCash['id'])->get();

			// Les lignes que le lot du 2026-11-28 écrivait : la reprise, datée du rattachement au cahier, et la création
			// de la facture, datée de son heure. Le geste n'en écrit plus aucune, d'où leur écriture ici
			$idsBefore = $this->writeLine($eInvoiceCash, InvoiceHistoryLib::CASH, $ePaymentCash, $eCash['createdAt']);
			$idsOrigin = $this->writeLine($eInvoiceBank, InvoiceHistoryLib::BANK, $ePaymentBank);

			// Le rapprochement de la vente défait sur la facture qui en porte la ligne : son retrait s'écrit, et la
			// ligne de la facturation ne désigne plus aucun geste en place
			$this->unreconcile($ePaymentBank);

			$idsUndo = $this->getHistoryIds($eInvoiceBank, 'invoice-bank-unreconciled');

			if($this->assertDecorPresent(count($idsUndo) === 1, 'le retrait du rapprochement écrit sous la facture qui en porte la ligne') === FALSE) {
				return;
			}

			// Un rapprochement de vente encore en place, et sa ligne écrite à la facturation
			$eSaleOrigin = $this->createSaleWithItems($items, withPayment: FALSE);
			$ePaymentOrigin = $this->reconcileSalePayment($eSaleOrigin, 120.00);
			$this->ageSaleGestures([$eSaleOrigin]);
			$eInvoiceOrigin = $this->createInvoice($eSaleOrigin);
			$idsInPlace = $this->writeLine($eInvoiceOrigin, InvoiceHistoryLib::BANK, $ePaymentOrigin);

			$expected = [
				$idsBefore[0] => 'before',
				$idsOrigin[0] => 'invoicing',
				$idsUndo[0] => 'undo',
				$idsInPlace[0] => 'origin',
			];
			ksort($expected);

			$invoiceIds = [$eInvoiceCash['id'], $eInvoiceBank['id'], $eInvoiceOrigin['id'], $eInvoiceKept['id']];

			$this->assertEquals($expected, $this->getAnterior($invoiceIds), $label.' : chaque ligne d\'un geste de la vente, et elles seules');

			InvoiceHistoryLib::delete($this->eStructure, array_keys($this->getAnterior($invoiceIds)));

			$this->assertEquals([], $this->getAnterior($invoiceIds), $label.' : rejouée, la réparation ne trouve plus rien');
			$this->assertEquals([], $this->getEvents($eInvoiceCash), $label.' : la ligne de la reprise est retirée');
			$this->assertEquals([], $this->getEvents($eInvoiceBank), $label.' : la ligne de la facturation et son retrait le sont aussi');
			$this->assertEquals([], $this->getEvents($eInvoiceOrigin), $label.' : comme celle d\'un geste de la vente encore en place');
			$this->assertEquals(['invoice-bank-reconciled' => 1], $this->getEvents($eInvoiceKept), $label.' : la ligne d\'un rapprochement de la facture reste');
			$this->assertEquals([$ePaymentKept['id']], $this->getPayments($eInvoiceKept, 'invoice-bank-reconciled'), $label.' : sous son règlement');

		});

	}

	/**
	 * La ligne d'un rapprochement bancaire mène à l'opération que son règlement porte, celle d'un rapprochement en caisse
	 * à sa ligne du cahier, celle d'un passage en comptabilité au jeu d'écritures du règlement ou de la facture
	 * (`HistoryUi::getEventUrl()`), tant qu'ils sont en place, et pour qui consulte la comptabilité de la structure. Une
	 * ligne dont le règlement n'est pas un règlement de la facture ne mène nulle part.
	 */
	public function testEachRegimeTheHistoryLinksToTheOperationAndTheEntries(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$isAccrual = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);
			$items = $hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT;

			$this->setRegime($accountingMode);

			[$eInvoice, $ePayment] = $this->createInvoiceReconciled($items, 120.00);

			$this->import($this->getDocumentMonth());
			$this->import($this->getPaymentMonth());

			[$eInvoiceOther, $ePaymentOther] = $this->createInvoiceReconciled($items, 120.00);

			$ePayment = \payment\PaymentLib::getById($ePayment['id']);
			$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);

			if($this->assertDecorPresent(
				$ePayment['cashflow']->notEmpty() and
				$ePayment['accountingHash'] !== NULL and
				($isAccrual === FALSE or $eInvoice['accountingHash'] !== NULL),
				'une facture rapprochée en banque, dont le règlement'.($isAccrual ? ' et la pièce sont passés' : ' est passé').' en comptabilité'
			) === FALSE) {
				return;
			}

			$this->setAdminOnline();

			$expected = [
				'invoice-bank-reconciled' => \structure\StructureUi::urlBankOperations($eInvoice['structure']).'?id='.$ePayment['cashflow']['id'],
				'invoice-payment-accounted' => \structure\StructureUi::urlConnected('/journal/livre-journal', $eInvoice['structure']).'&hash='.$ePayment['accountingHash'].'&financialYearReset',
			];

			if($isAccrual) {
				$expected['invoice-accounted'] = \structure\StructureUi::urlConnected('/journal/livre-journal', $eInvoice['structure']).'&hash='.$eInvoice['accountingHash'].'&financialYearReset';
			}

			ksort($expected);

			$this->assertEquals($expected, $this->getUrls($eInvoice), $label.' : chaque ligne mène à son opération ou à ses écritures');
			$this->assertTrue(str_contains($expected['invoice-bank-reconciled'], '/'.$eInvoice['structure']['id'].'/') or str_contains($expected['invoice-bank-reconciled'], 'structure='.$eInvoice['structure']['id']), $label.' : dans la structure de la facture');

			// Une ligne qui nommerait le règlement d'une autre pièce : la facture ne le porte pas, la ligne ne mène nulle part
			$eHistoryOther = new \selling\History([
				'event' => \selling\EventLib::ask(\selling\Event::model()->select(['id'])->whereFqn(InvoiceHistoryLib::BANK)->get()),
				'payment' => new \payment\Payment(['id' => $ePaymentOther['id']]),
			]);

			$this->assertEquals(NULL, new \selling\HistoryUi()->getEventUrl($eHistoryOther, $eInvoice), $label.' : le règlement d\'une autre facture ne mène nulle part');

			\user\ConnectionLib::setOnline(\user\UserLib::getByEmail('decor.sans.structure@example.org'));

			$this->assertEquals([], $this->getUrls($eInvoice), $label.' : sans droit sur la comptabilité, aucune ligne ne mène nulle part');

			$this->setAdminOnline();

			\journal\OperationLib::deleteByHash($ePayment['accountingHash']);
			$this->unreconcile($ePayment);

			$expectedGone = $isAccrual ? ['invoice-accounted' => $expected['invoice-accounted']] : [];

			$this->assertEquals($expectedGone, $this->getUrls(\selling\InvoiceLib::getById($eInvoice['id'])), $label.' : un rapprochement défait et des écritures retirées laissent leur libellé seul');

			$eInvoiceCash = $this->createInvoice($this->createSaleWithItems($items, withPayment: FALSE));
			$ePaymentCash = $this->createPayment($eInvoiceCash, 120.00, $this->getMethod());
			$eCash = $this->createCashDraft(\selling\InvoiceLib::getById($eInvoiceCash['id']), $ePaymentCash, $hasVat ? 20.0 : 0.0);

			$eInvoiceCash = \selling\InvoiceLib::getById($eInvoiceCash['id']);

			$this->assertEquals(
				['invoice-cash-reconciled' => \structure\StructureUi::urlCash($this->getRegister(), $eInvoiceCash['structure']).'&id='.$eCash['id'].'#cash-'.$eCash['id']],
				$this->getUrls($eInvoiceCash),
				$label.' : la ligne du rapprochement en caisse mène à sa ligne du cahier'
			);

			\user\ConnectionLib::setOnline(\user\UserLib::getByEmail('decor.sans.structure@example.org'));

			$this->assertEquals([], $this->getUrls($eInvoiceCash), $label.' : sans droit sur la comptabilité, la ligne de caisse ne mène nulle part');

			$this->setAdminOnline();

			\cash\CashLib::delete(\cash\CashLib::getById($eCash['id']));

			$this->assertEquals([], $this->getUrls(\selling\InvoiceLib::getById($eInvoiceCash['id'])), $label.' : la ligne de caisse retirée laisse son libellé seul');

		});

	}

	/**
	 * La ligne d'un rapprochement en caisse mène à sa ligne même quand le cahier s'ouvre sur un autre mois : la page
	 * choisit le mois de la ligne que l'adresse désigne par `id` (`CashLib::getMonthById()`). La ligne est posée
	 * deux mois plus tôt et validée, le cahier n'a plus de brouillon et s'ouvre donc sur le mois du jour.
	 */
	public function testEachRegimeTheCashLinkOpensTheMonthOfItsLine(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$datePast = date('Y-m-d', \Clock::shift('-2 months'));

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($datePast) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$items = $hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT;

			$this->setClock($datePast);
			$this->setRegime($accountingMode);

			$eInvoice = $this->createInvoice($this->createSaleWithItems($items, withPayment: FALSE));
			$ePayment = $this->createPayment($eInvoice, 120.00, $this->getMethod());
			$eCash = $this->createCashDraft(\selling\InvoiceLib::getById($eInvoice['id']), $ePayment, $hasVat ? 20.0 : 0.0);

			$eRegister = \cash\RegisterLib::getById($this->getRegister()['id']);

			\cash\CashLib::validateUntilDate($eRegister, $datePast);

			\Clock::reset();

			$eRegister = \cash\RegisterLib::getById($eRegister['id']);
			$monthLine = mb_substr($datePast, 0, 7);
			$monthEntry = \cash\CashLib::getEntryMonth($eRegister, \cash\CashLib::getMonthsByRegister($eRegister));

			if($this->assertDecorPresent($monthEntry !== $monthLine, $label.' : le cahier s\'ouvre sur un autre mois que celui de la ligne') === FALSE) {
				return;
			}

			$this->assertEquals(
				['invoice-cash-reconciled' => \structure\StructureUi::urlCash($eRegister, $eInvoice['structure']).'&id='.$eCash['id'].'#cash-'.$eCash['id']],
				$this->getUrls(\selling\InvoiceLib::getById($eInvoice['id'])),
				$label.' : la ligne validée d\'un mois passé mène à sa ligne du cahier'
			);

			$this->assertEquals($monthLine, \cash\CashLib::getMonthById($eRegister, $eCash['id']), $label.' : le cahier ouvert par ce lien affiche le mois de la ligne, pas son mois d\'entrée');

		});

	}

	/**
	 * La reprise écrit, sous la date du geste, ce que l'historique de la facture ne dit pas, et rien de ce qu'il
	 * dit déjà, quelle que soit la date de la ligne qui le dit. Rejouée, elle n'écrit rien.
	 */
	public function testEachRegimeTheRepairWritesOnce(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$isAccrual = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$this->setRegime($accountingMode);

			[$eInvoice, $ePayment] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 120.00);

			$this->import($this->getDocumentMonth());
			$this->import($this->getPaymentMonth());

			$this->assertEquals([], $this->getMissing($eInvoice), $label.' : une facture dont les gestes ont écrit leurs lignes n\'a rien à reprendre');

			$eventsGesture = $this->getEvents($eInvoice);

			// Le passé que la reprise répare : une facture rapprochée et intégrée avant que le geste écrive sa ligne.
			// En direct, faute de Lib : le produit n'efface jamais une ligne d'historique
			\selling\History::model()
				->whereStructure($this->eStructure)
				->whereInvoice($eInvoice)
				->delete();

			$lines = $this->getMissing($eInvoice);

			$expected = ['invoice-bank-reconciled' => 1, 'invoice-payment-accounted' => 1];

			if($isAccrual) {
				$expected['invoice-accounted'] = 1;
			}

			ksort($expected);

			$this->assertEquals($expected, $this->countByEvent($lines), $label.' : la reprise retrouve chaque geste');
			$this->assertEquals($eventsGesture, $expected, $label.' : et les mêmes que ceux que le geste écrit');

			$eReconciliation = \bank\Reconciliation::model()
				->select(['createdAt'])
				->wherePayment($ePayment)
				->get();

			$lineBank = array_values(array_filter($lines, fn(array $line) => $line['fqn'] === InvoiceHistoryLib::BANK))[0];

			$this->assertEquals($eReconciliation['createdAt'], $lineBank['date'], $label.' : la ligne du rapprochement porte sa date');
			$this->assertEquals([$ePayment['id']], $lineBank['payments'], $label.' : et son règlement');

			$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

			$eOperation = \journal\Operation::model()
				->select(['createdAt'])
				->whereHash($paymentHash)
				->sort(['id' => SORT_ASC])
				->get();

			$linePayment = array_values(array_filter($lines, fn(array $line) => $line['fqn'] === InvoiceHistoryLib::PAYMENT))[0];

			$this->assertEquals($eOperation['createdAt'], $linePayment['date'], $label.' : la ligne du règlement porte la date de sa première écriture');

			InvoiceHistoryLib::write($this->eStructure, $lines);

			$this->assertEquals($expected, $this->getEvents($eInvoice), $label.' : la reprise écrit une ligne par geste');
			$this->assertEquals([], $this->getMissing($eInvoice), $label.' : rejouée, elle n\'a plus rien à écrire');

		});

	}

	/** Une facture qui n'a été ni rapprochée ni intégrée n'a aucune ligne comptable, et la reprise n'en invente pas. */
	public function testAnInvoiceWithoutGestureHasNoLine(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$eInvoice = $this->createInvoice($this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE));
		$this->createPayment($eInvoice, 120.00, $this->getMethodTransfer());

		$this->assertEquals([], $this->getEvents($eInvoice), 'sans geste comptable, aucune ligne');
		$this->assertEquals([], $this->getMissing($eInvoice), 'et rien à reprendre');

	}

	/**
	 * La base de la structure ne nomme la facture d'un rapprochement que par son id, et la reprise écrit sa ligne
	 * sous la structure parcourue, que la fiche de la facture ne relit pas (`HistoryLib::getByInvoice()`) : un
	 * rapprochement qui désigne la facture d'une autre structure ne doit rien écrire, sinon la ligne s'afficherait
	 * chez elle. La borne ne dépend pas du régime, un seul suffit.
	 */
	public function testTheRepairWritesNothingForTheInvoiceOfAnotherStructure(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$otherStructureIds = array_values(array_diff(\structure\StructureSetting::FIXTURE_STRUCTURES, [$this->eStructure['id']]));
		$eStructureOther = ($otherStructureIds === []) ? new \structure\Structure() : \structure\StructureLib::getById($otherStructureIds[0]);

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'une autre structure du décor des tests') === FALSE) {
			return;
		}

		// La facture rapprochée passe à l'autre structure, son historique retiré : le rapprochement de la base de la
		// structure la désigne alors comme le ferait un id d'une autre structure. En direct, faute de Lib : le produit
		// ne change jamais la structure d'une facture et n'efface jamais une ligne d'historique
		\selling\History::model()
			->whereStructure($this->eStructure)
			->whereInvoice($eInvoice)
			->delete();

		\selling\Invoice::model()->update($eInvoice, ['structure' => $eStructureOther]);

		if($this->assertDecorPresent(
			\bank\Reconciliation::model()->whereInvoice($eInvoice)->exists() and
			\selling\Invoice::model()->whereId($eInvoice['id'])->whereStructure($eStructureOther)->exists(),
			'un rapprochement de la base de la structure qui désigne la facture d\'une autre structure'
		) === FALSE) {
			return;
		}

		$this->assertEquals([], $this->getMissing($eInvoice), 'la reprise n\'écrit rien pour la facture d\'une autre structure');

		// Le même rapprochement fait depuis la facture électronique de cette facture : il ne nomme plus la facture que
		// par `invoicing.invoice`. Hors build() et InvoicingLib::create() : la facture électronique naît de la
		// synchronisation de la plateforme, qu'aucun geste du produit ne rejoue ici, et le décor ne porte que les
		// colonnes que l'insertion exige et celles que la reprise lit
		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			'partner' => 1,
			'direction' => \invoicing\Invoicing::OUT,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'priceExcludingVat' => 100.0,
			'priceIncludingVat' => 120.0,
			'netPriceIncludingVat' => 120.0,
			'hasVat' => TRUE,
			'vat' => 20.0,
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'createdAt' => \Clock::datetime(),
			'invoice' => $eInvoice,
		]);

		\invoicing\Invoicing::model()->insert($eInvoicing);

		// Le rapprochement passe sur la facture électronique, sous la source que `ReconciliationLib` pose pour elle
		\bank\Reconciliation::model()
			->whereInvoice($eInvoice)
			->update(['invoice' => NULL, 'invoicing' => $eInvoicing, 'source' => \bank\Reconciliation::INVOICING]);

		if($this->assertDecorPresent(
			\bank\Reconciliation::model()->whereInvoicing($eInvoicing)->whereInvoice(NULL)->whereSource(\bank\Reconciliation::INVOICING)->exists(),
			'un rapprochement qui ne nomme la facture d\'une autre structure que par sa facture électronique'
		) === FALSE) {
			return;
		}

		$this->assertEquals([], $this->getMissing($eInvoice), 'la reprise n\'écrit rien pour la facture d\'une autre structure, nommée par sa facture électronique');

	}

	/**
	 * Le rapprochement qui a créé son règlement, défait depuis l'écran des opérations bancaires : la suppression du
	 * règlement retire déjà le rapprochement (`ReconciliationLib::deleteByPayment()`), puis `delete()` repasse sur une
	 * ligne qui n'existe plus. Le geste n'écrit qu'une ligne.
	 */
	public function testACancelledReconciliationWritesOneLine(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice, $ePayment] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		// Le décor joue le règlement que le rapprochement aurait créé lui-même, que le produit ne pose qu'à la
		// création depuis le mouvement : aucun build() ne s'applique à ce drapeau
		\bank\Reconciliation::model()
			->wherePayment($ePayment)
			->update(['isPaymentCreated' => TRUE]);

		$eReconciliation = \bank\Reconciliation::model()
			->select(\bank\Reconciliation::getSelection())
			->wherePayment($ePayment)
			->get();

		if($this->assertDecorPresent($eReconciliation->notEmpty() and $eReconciliation->acceptDelete(), 'un rapprochement de facture qui se défait') === FALSE) {
			return;
		}

		\bank\ReconciliationLib::delete($eReconciliation);

		$this->assertFalse(\payment\Payment::model()->whereId($ePayment['id'])->exists(), 'le règlement créé par le rapprochement a disparu');
		$this->assertEquals(['invoice-bank-reconciled' => 1, 'invoice-bank-unreconciled' => 1], $this->getEvents($eInvoice), 'le rapprochement défait écrit une seule ligne');

	}

	/**
	 * Le règlement d'une vente, par virement, rapproché d'un mouvement du jour depuis la vente, comme l'écran des
	 * opérations bancaires le fait d'une vente non facturée.
	 */
	private function reconcileSalePayment(\selling\Sale $eSale, float $amount): \payment\Payment {

		$this->createPayment($eSale, $amount, $this->getMethodTransfer());

		$ePayment = \payment\PaymentTransactionLib::getAll($eSale, \payment\Payment::getSelection() + ['sale' => \selling\Sale::getSelection()])->first();

		\bank\ReconciliationLib::create(new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, $amount, 'Virement du décor de l\'historique'),
			'source' => \bank\Reconciliation::SALE,
			'payment' => $ePayment,
			'sale' => \selling\SaleLib::getById($eSale['id']),
			'amount' => $amount,
		]));

		return \payment\PaymentLib::getById($ePayment['id']);

	}

	/**
	 * Recule d'un jour ce que les gestes de ces ventes ont daté : leurs règlements, leurs lignes de caisse, leurs
	 * rapprochements et les écritures de leurs règlements. Une base tient ses dates à la seconde, et un test fait la
	 * vente, son geste et sa facture dans la même : sans ce recul, rien ne dirait que le geste précède la facture.
	 * En direct, faute de Lib : aucun geste du produit ne date une ligne d'avant lui.
	 */
	private function ageSaleGestures(array $sales): void {

		$cPayment = \payment\Payment::model()
			->select(['id', 'cash', 'accountingHash'])
			->whereStructure($this->eStructure)
			->whereSale('IN', array_map(fn(\selling\Sale $eSale) => $eSale['id'], $sales))
			->getCollection();

		$aged = ['createdAt' => new \Sql('createdAt - INTERVAL 1 DAY')];

		\payment\Payment::model()->whereId('IN', $cPayment)->update($aged);

		$cashIds = $cPayment->find(fn(\payment\Payment $ePayment) => $ePayment['cash']->notEmpty())->getColumnCollection('cash')->getIds();
		if($cashIds !== []) {
			\cash\Cash::model()->whereId('IN', $cashIds)->update($aged);
		}

		\bank\Reconciliation::model()->wherePayment('IN', $cPayment)->update($aged);

		$hashes = array_values(array_filter(array_unique($cPayment->getColumn('accountingHash'))));

		if($hashes !== []) {
			\journal\Operation::model()->whereHash('IN', $hashes)->update($aged);
		}

	}

	/** Le rapprochement bancaire du règlement défait, comme l'écran des opérations bancaires le défait. */
	private function unreconcile(\payment\Payment $ePayment): void {

		$reconciliationId = \bank\Reconciliation::model()->select(['id'])->wherePayment($ePayment)->get()['id'];

		\bank\ReconciliationLib::delete(\bank\ReconciliationLib::getById($reconciliationId));

	}

	/** Les lignes de cette facture que la réparation retiendrait. */
	private function getRetained(\selling\Invoice $eInvoice): array {

		$historyIds = \selling\History::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->whereInvoice($eInvoice)
			->getColumn('id');

		return array_values(array_intersect(array_keys(InvoiceHistoryLib::getAnterior($this->eStructure)), $historyIds));

	}

	/** Une ligne de pose écrite sur la facture, et son id. */
	private function writeLine(\selling\Invoice $eInvoice, string $fqn, \payment\Payment $ePayment, ?string $date = NULL): array {

		\selling\HistoryLib::createByElement(new \selling\Invoice(['id' => $eInvoice['id'], 'structure' => $this->eStructure]), $fqn, ePayment: $ePayment, date: $date);

		return array_slice($this->getHistoryIds($eInvoice, $fqn), -1);

	}

	private function getHistoryIds(\selling\Invoice $eInvoice, string $fqn): array {

		return \selling\History::model()
			->select(['id'])
			->whereStructure($this->eStructure)
			->whereInvoice($eInvoice)
			->whereEvent(\selling\Event::model()->select(['id'])->whereFqn($fqn)->get())
			->sort(['id' => SORT_ASC])
			->getColumn('id');

	}

	/** Les lignes à retirer de ces factures, `id => raison`. */
	private function getAnterior(array $invoiceIds): array {

		$retained = InvoiceHistoryLib::getAnterior($this->eStructure);

		$ids = \selling\History::model()
			->whereId('IN', array_keys($retained) ?: [0])
			->whereInvoice('IN', $invoiceIds)
			->getColumn('id');

		return array_intersect_key($retained, array_flip($ids));

	}

	/** Les adresses où mènent les lignes de l'historique de la facture, par événement. */
	private function getUrls(\selling\Invoice $eInvoice): array {

		$urls = [];

		foreach(\selling\HistoryLib::getByInvoice($eInvoice) as $eHistory) {

			$url = new \selling\HistoryUi()->getEventUrl($eHistory, $eInvoice);

			if($url !== NULL) {
				$urls[$eHistory['event']['fqn']] = $url;
			}

		}

		ksort($urls);

		return $urls;

	}

	/**
	 * La ligne de caisse que l'écran des suggestions pose depuis un règlement, laissée en brouillon : seule une
	 * ligne en brouillon se retire (`CashLib::getImpactedCashes()`), quand `createCashSelling()` la valide.
	 */
	private function createCashDraft(\selling\Invoice $eInvoice, \payment\Payment $ePayment, float $vatRate): \cash\Cash {

		$eCash = new \cash\Cash($this->splitVat(120.00, $vatRate) + [
			'register' => \cash\RegisterLib::getById($this->getRegister()['id']),
			'date' => \Clock::date(),
			'source' => \cash\Cash::SELL_INVOICE,
			'type' => \cash\Cash::CREDIT,
			'amountIncludingVat' => 120.00,
			'description' => 'Ligne du décor de l\'historique',
			'invoice' => $eInvoice,
			'payment' => $ePayment,
			'customer' => $eInvoice['customer'],
		]);

		\cash\SuggestionLib::importCreate($eCash);

		return $eCash;

	}

	private function import(string $from): void {

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'invoice', $from, $this->getRegister(), \invoicing\Invoicing::OUT);

	}

	/** Les lignes comptables de l'historique de la facture, comptées par événement. */
	private function getEvents(\selling\Invoice $eInvoice): array {

		$cHistory = \selling\History::model()
			->select(['event' => ['fqn']])
			->whereStructure($this->eStructure)
			->whereInvoice($eInvoice)
			->getCollection();

		$events = [];

		foreach($cHistory as $eHistory) {
			if(str_starts_with($eHistory['event']['fqn'], 'invoice-') and in_array($eHistory['event']['fqn'], ['invoice-created', 'invoice-delivered', 'invoice-canceled']) === FALSE) {
				$events[$eHistory['event']['fqn']] = ($events[$eHistory['event']['fqn']] ?? 0) + 1;
			}
		}

		ksort($events);

		return $events;

	}

	private function getPayments(\selling\Invoice $eInvoice, string $fqn): array {

		return \selling\History::model()
			->select(['payment'])
			->whereStructure($this->eStructure)
			->whereInvoice($eInvoice)
			->whereEvent(\selling\Event::model()->select(['id'])->whereFqn($fqn)->get())
			->getColumn('payment')
			->getIds();

	}

	private function getMissing(\selling\Invoice $eInvoice): array {

		return array_values(array_filter(
			InvoiceHistoryLib::getMissing($this->eStructure),
			fn(array $line) => $line['invoice'] === $eInvoice['id']
		));

	}

	private function countByEvent(array $lines): array {

		$counts = array_count_values(array_column($lines, 'fqn'));
		ksort($counts);

		return $counts;

	}

	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

}
?>
