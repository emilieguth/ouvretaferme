<?php
namespace preaccounting;

/**
 * L'écran d'import à l'engagement (bout 15 de l'étude), derrière la porte `FinancialYear::isAccrualEnabled()`.
 *
 * La synthèse compte, par mois et par source, les documents et les règlements : une facture compte au
 * mois de sa date, son règlement au mois du mouvement, et un règlement dont la pièce de tiers n'est pas
 * écrite ni dans le lot de son mois attend sans compter à importer. Une vente sans facture du mois en
 * cours attend le mois suivant (D6). Sur l'écran d'un mois, un règlement dont le document est dans le
 * lot s'importe dans la foulée, et un règlement partiel sans écart à écrire dit ce qui reste dû (D9).
 * En trésorerie, rien ne change : seuls les règlements comptent.
 *
 * Le document est daté du premier jour de l'exercice et le mouvement du jour : deux mois, comme dans
 * ImportAccrual.
 *
 * Lancement : dev/test package=preaccounting file=ImportScreenAccrual
 */
class ImportScreenAccrualTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_NO_VAT = [[120.00, 0.0]];

	/** Les quatre régimes : documents et règlements prêts à l'engagement, règlements seuls en trésorerie. */
	public function testSummaryAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			$before = $this->getInvoiceSources();

			[$eInvoice, $ePayment] = $this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : self::ITEMS_NO_VAT, 120.00);

			$after = $this->getInvoiceSources();

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertTrue($after['accrual'], $label.' : la synthèse se sait à l\'engagement');

				$this->assertEquals(1, $after['document']['documents']['todo'] - $before['document']['documents']['todo'], $label.' : la facture compte au mois de sa date');
				$this->assertEquals(1, $after['document']['todo'] - $before['document']['todo'], $label.' : le mois du document a une opération de plus à importer');

				$this->assertEquals(1, $after['payment']['payments']['waiting'] - $before['payment']['payments']['waiting'], $label.' : le règlement attend sa facture');
				$this->assertEquals(0, $after['payment']['payments']['todo'] - $before['payment']['payments']['todo'], $label.' : un règlement qui attend ne compte pas à importer');
				$this->assertEquals(0, $after['payment']['todo'] - $before['payment']['todo'], $label.' : le mois du règlement n\'a rien de plus à importer');

				$this->import('invoice', $this->getDocumentMonth());

				$imported = $this->getInvoiceSources();

				$this->assertEquals(0, $imported['document']['documents']['todo'] - $before['document']['documents']['todo'], $label.' : la facture ne compte plus à importer');
				$this->assertEquals(1, $imported['document']['documents']['imported'] - $before['document']['documents']['imported'], $label.' : la facture compte importée');
				$this->assertEquals(1, $imported['payment']['payments']['todo'] - $before['payment']['payments']['todo'], $label.' : le règlement est prêt une fois sa facture écrite');
				$this->assertEquals(0, $imported['payment']['payments']['waiting'] - $before['payment']['payments']['waiting'], $label.' : il n\'attend plus');

				$this->import('invoice', $this->getPaymentMonth());

				$settled = $this->getInvoiceSources();

				// L'import du mois écrit tout ce qui y était prêt sur la structure hôte, pas seulement ce
				// règlement : le compteur importé ne se lit pas en delta, l'état du règlement si.
				$this->assertTrue(\payment\PaymentLib::getById($ePayment['id'])['accountingHash'] !== NULL, $label.' : le règlement est importé');
				$this->assertEquals(0, $settled['payment']['payments']['todo'], $label.' : plus rien de prêt au mois du règlement');
				$this->assertEquals(1, $settled['document']['documents']['imported'] - $before['document']['documents']['imported'], $label.' : la facture reste comptée importée, son empreinte n\'est pas celle du règlement');

			} else {

				$this->assertFalse($after['accrual'], $label.' : la synthèse se sait en trésorerie');
				$this->assertEquals(NULL, $after['document']['documents'], $label.' : pas de documents en trésorerie');
				$this->assertEquals(NULL, $after['payment']['payments'], $label.' : pas de détail des règlements en trésorerie');
				$this->assertEquals(0, $after['document']['todo'] - $before['document']['todo'], $label.' : la facture ne compte pas à son mois');
				$this->assertEquals(1, $after['payment']['todo'] - $before['payment']['todo'], $label.' : seul le règlement compte, au mois du mouvement');

			}

		});

	}

	/**
	 * Des règlements du même mois qui attendent des factures de deux mois différents : la synthèse
	 * nomme les deux mois, dans l'ordre, pour la phrase de la carte (E6).
	 */
	public function testWaitingPaymentsNameTheirDocumentMonths(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$first = $this->getDocumentMonth();
		$second = date('Y-m-d', strtotime($first.' + 1 MONTH'));

		$this->assertTrue($second < $this->getPaymentMonth(), 'le décor demande deux mois de factures avant celui des règlements');

		$before = $this->getInvoiceSources();

		// Créées dans le désordre, pour que l'ordre rendu soit celui des mois et non celui de la lecture
		[$eInvoiceSecond] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);
		\selling\Invoice::model()->update($eInvoiceSecond, ['date' => $second]);

		$this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$after = $this->getInvoiceSources();

		$this->assertEquals(2, $after['payment']['payments']['waiting'] - $before['payment']['payments']['waiting'], 'les deux règlements attendent leur facture');

		$months = $after['payment']['payments']['waitingMonths'];

		$sorted = array_values(array_unique($months));
		sort($sorted);

		$this->assertEquals($sorted, $months, 'chaque mois est nommé une fois, dans l\'ordre');
		$this->assertTrue(in_array(substr($first, 0, 7), $months), 'le premier mois est nommé');
		$this->assertTrue(in_array(substr($second, 0, 7), $months), 'le second aussi');

	}

	/** Une vente sans facture du mois en cours attend le mois suivant, sans compter à importer (D6). */
	public function testSaleWaitsForMonthEnd(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$before = $this->getSaleSources();

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE);

		$current = $this->getSaleSources();

		$this->assertEquals(1, $current['payment']['later'] - $before['payment']['later'], 'la vente du jour attend le mois suivant');
		$this->assertEquals(0, $current['payment']['documents']['todo'] - $before['payment']['documents']['todo'], 'elle ne compte pas à importer');
		$this->assertEquals(0, $current['payment']['todo'] - $before['payment']['todo'], 'le mois en cours n\'a rien de plus à importer');
		$this->assertEquals(1, $current['later'] - $before['later'], 'le mois porte ce qui attend');

		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->getFinancialYear()['startDate']]);

		$past = $this->getSaleSources();

		$this->assertEquals(1, $past['document']['documents']['todo'] - $before['document']['documents']['todo'], 'livrée un mois échu, la vente compte à importer');
		$this->assertEquals(0, $past['document']['later'] - $before['document']['later'], 'elle n\'attend plus');
		$this->assertEquals(0, $past['payment']['later'] - $before['payment']['later'], 'le mois en cours ne la porte plus');

		// Même lecture que pour les factures : la sélection référente d'une vente ne porte pas sa date de livraison
		$ids = $this->stripItemsAccount($eSale);
		$from = $this->getDocumentMonth();
		$cItemMissing = ResumeLib::getMissingAccounts($this->getStructureAccounting(), 'sale', $from, date('Y-m-t', strtotime($from)), \invoicing\Invoicing::OUT);
		$this->assertTrue($cItemMissing->find(fn($eItem) => in_array($eItem['id'], $ids), limit: 1)->notEmpty(), 'un article de la vente sans compte a son rang parmi les comptes à poser');

	}

	/**
	 * Sur l'écran d'un mois, un règlement dont la facture est dans le lot s'importe dans la foulée : le
	 * lot écrit les documents avant les règlements. Sans lot, il attend, et la raison mène au mois de
	 * la facture.
	 */
	public function testPaymentReadyWithDocumentInBatch(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$before = $this->getInvoiceSources();

		$eSale = $this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);
		$ePayment = $this->addPaymentReconciled($eInvoice, 120.00);

		$after = $this->getInvoiceSources();

		$this->assertEquals(1, $after['payment']['documents']['todo'] - $before['payment']['documents']['todo'], 'la facture du jour compte au mois en cours');
		$this->assertEquals(1, $after['payment']['payments']['todo'] - $before['payment']['payments']['todo'], 'son règlement du même mois est prêt');
		$this->assertEquals(0, $after['payment']['payments']['waiting'] - $before['payment']['payments']['waiting'], 'il n\'attend pas');

		$eStructure = $this->getStructureAccounting();
		$from = $this->getPaymentMonth();
		$to = date('Y-m-t', strtotime($from));

		$cDocument = ResumeLib::getDocuments($eStructure, 'invoice', max($from, $eStructure['eFinancialYear']['startDate']), min($to, $eStructure['eFinancialYear']['endDate']), \invoicing\Invoicing::OUT);
		$cOperation = ResumeLib::getPayments($eStructure, 'invoice', $from, $to, \invoicing\Invoicing::OUT);

		$eInvoiceScreen = $cDocument->find(fn($e) => $e instanceof \selling\Invoice and $e->is($eInvoice), limit: 1, clone: FALSE, default: new \selling\Invoice());
		$ePaymentScreen = $cOperation->find(fn($e) => $e->is($ePayment), limit: 1, clone: FALSE, default: new \payment\Payment());

		$this->assertTrue($eInvoiceScreen->notEmpty(), 'la facture est dans le lot du mois');
		$this->assertTrue($ePaymentScreen->notEmpty(), 'le règlement est dans les règlements du mois');

		ImportLib::applyIgnoredReasons($cOperation);
		$this->assertEquals(ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED, $ePaymentScreen['ignoredReason'], 'sans lot, le règlement attend sa facture');

		$text = new SaleUi()->getIgnoredReasonText(ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED, $ePaymentScreen, $eStructure);
		$this->assertTrue(str_contains($text, '/import/ventes?type=invoice&from='.$from.'"'), 'la raison mène au mois de la facture : '.$text);

		ImportLib::applyIgnoredReasons($cDocument);
		$this->assertEquals(NULL, $eInvoiceScreen['ignoredReason'], 'la facture passe');

		ImportLib::applyIgnoredReasons($cOperation, $cDocument);
		$this->assertEquals(NULL, $ePaymentScreen['ignoredReason'], 'avec sa facture dans le lot, le règlement est prêt');

		// Bloquée dans le lot, la facture se corrige sur le même écran : le règlement l'y attend
		$eInvoiceScreen['ignoredReason'] = ImportLib::IGNORED_MISSING_ACCOUNT;
		ImportLib::applyIgnoredReasons($cOperation, $cDocument);
		$this->assertEquals(ImportLib::IGNORED_DOCUMENT_BLOCKED, $ePaymentScreen['ignoredReason'], 'avec sa facture bloquée dans le lot, le règlement attend qu\'elle soit corrigée');
		$eInvoiceScreen['ignoredReason'] = NULL;

		$this->assertTrue(ImportLib::hasEmptyAccount($cDocument) === FALSE, 'les articles du décor ont leur compte');

		// Les rangs des comptes manquants lisent la facture avec la sélection référente en tête de
		// requête, qui ne porte pas sa date : le tri ne doit pas en dépendre
		$ids = $this->stripItemsAccount($eSale);
		$cItemMissing = ResumeLib::getMissingAccounts($eStructure, 'invoice', $from, $to, \invoicing\Invoicing::OUT);
		$this->assertTrue($cItemMissing->find(fn($eItem) => in_array($eItem['id'], $ids), limit: 1)->notEmpty(), 'un article de la facture sans compte a son rang parmi les comptes à poser');

	}

	/** Les articles d'une vente rendus sans compte, comme une vente saisie sans produit ; leurs identifiants. */
	private function stripItemsAccount(\selling\Sale $eSale): array {

		$cItem = \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSale($eSale)
			->getCollection();

		foreach($cItem as $eItem) {
			$eItem['accountNumber'] = NULL;
			\selling\ItemLib::update($eItem, ['accountNumber']);
		}

		return $cItem->getIds();

	}

	/** Un règlement partiel sans écart à écrire dit ce que le document doit encore ; soldé, rien (D9). */
	public function testRemainingDue(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[, $ePaymentPartial] = $this->createInvoiceReconciled([[1200.00, 20.0]], 700.00);
		[, $ePaymentSettled] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

		$ePaymentPartialScreen = $this->getPaymentOnScreen($ePaymentPartial);
		$ePaymentSettledScreen = $this->getPaymentOnScreen($ePaymentSettled);

		$this->assertEquals(0.0, $ePaymentPartialScreen['accountingGap'], 'engagement : au-delà du seuil, aucun écart à écrire');
		$this->assertEquals(500.00, $ePaymentPartialScreen['remaining'], 'engagement : 700 reçus sur 1 200, 500 restent dus');
		$this->assertEquals(0.0, $ePaymentSettledScreen['remaining'], 'engagement : soldé, rien ne reste dû');

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$this->assertEquals(0.0, $this->getPaymentOnScreen($ePaymentPartial)['remaining'], 'trésorerie : rien à dire, l\'écart suit son circuit');

	}

	/**
	 * « Partiel » dit que le document attend encore, tous ses règlements comptés, et non que le règlement
	 * n'en porte qu'une part : une vente de 197,99 € payée 164,30 € en espèces et 33,69 € par carte
	 * s'affichait partielle sur la ligne de la carte (une structure, vente n°887, relevé le
	 * 2026-10-02). Le badge suit le document dans les deux régimes.
	 */
	public function testPartialFollowsTheDocument(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach([\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH_RECEIPTS] as $accountingMode) {

			$this->setRegime($accountingMode);

			[$eInvoice, $ePaymentFirst] = $this->createInvoiceReconciled([[1200.00, 20.0]], 700.00);
			[, $ePaymentSettled] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

			$this->assertTrue($this->getPaymentOnScreen($ePaymentFirst)['partial'], $accountingMode.' : 700 reçus sur 1 200, partiel');
			$this->assertFalse($this->getPaymentOnScreen($ePaymentSettled)['partial'], $accountingMode.' : soldé d\'un règlement, pas partiel');

			$ePaymentSecond = $this->addPaymentReconciled($eInvoice, 500.00);

			$this->assertFalse($this->getPaymentOnScreen($ePaymentFirst)['partial'], $accountingMode.' : soldée par un second règlement, la part du premier n\'est plus partielle');
			$this->assertFalse($this->getPaymentOnScreen($ePaymentSecond)['partial'], $accountingMode.' : ni celle du second');

		}

	}

	/** Les factures reçues sur le même modèle : la facture compte à sa date, son règlement du même mois est prêt. */
	public function testPurchaseSummary(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$month = substr(\Clock::date(), 0, 7);
		$before = $this->getPurchaseSource($month);
		$todoSaleBefore = ResumeLib::getImportSummary($this->getStructureAccounting())['todoSale'];

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0);

		$received = $this->getPurchaseSource($month);
		$this->assertTrue($received['documents'] !== NULL, 'la source des factures reçues compte ses documents à l\'engagement');
		$this->assertEquals(1, $received['todo'] - $before['todo'], 'la facture reçue compte à sa date, sans règlement');
		$this->assertEquals($todoSaleBefore, ResumeLib::getImportSummary($this->getStructureAccounting())['todoSale'], 'les ventes à importer ne la comptent pas');

		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor'));

		$paid = $this->getPurchaseSource($month);
		$this->assertEquals(2, $paid['todo'] - $before['todo'], 'son règlement du même mois est prêt');

		$eStructure = $this->getStructureAccounting();
		$from = $this->getPaymentMonth();
		$to = date('Y-m-t', strtotime($from));

		$cDocument = ResumeLib::getDocuments($eStructure, 'invoicing', max($from, $eStructure['eFinancialYear']['startDate']), min($to, $eStructure['eFinancialYear']['endDate']), \invoicing\Invoicing::IN);
		$cOperation = ResumeLib::getPayments($eStructure, 'invoicing', $from, $to, \invoicing\Invoicing::IN);

		ImportLib::applyIgnoredReasons($cDocument);
		ImportLib::applyIgnoredReasons($cOperation, $cDocument);

		$ePaymentScreen = $cOperation->find(fn($e) => $e->is($ePayment), limit: 1, clone: FALSE, default: new \payment\Payment());
		$this->assertTrue($ePaymentScreen->notEmpty(), 'le règlement est sur l\'écran des achats du mois');
		$this->assertEquals(NULL, $ePaymentScreen['ignoredReason'], 'avec sa facture dans le lot, il est prêt');

		// Les rangs des comptes manquants lisent la facture reçue avec la sélection référente en tête de requête
		$cItemMissing = ResumeLib::getMissingAccounts($eStructure, 'invoicing', $from, $to, \invoicing\Invoicing::IN, withSettled: TRUE);
		$this->assertTrue($cItemMissing->find(fn($eItem) => $eItem['invoicing']->is($eInvoicing), limit: 1)->notEmpty(), 'la facture reçue du lot a son rang parmi les comptes à poser');

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$cash = $this->getPurchaseSource($month);
		$this->assertEquals(NULL, $cash['documents'], 'trésorerie : la source ne compte pas de documents');
		$this->assertEquals(1, $cash['todo'] - $before['todo'], 'trésorerie : seul le règlement compte');

	}

	/** La source des factures reçues d'un mois de la synthèse, que les sources de vente n'affectent pas. */
	private function getPurchaseSource(string $month): array {

		$summary = ResumeLib::getImportSummary($this->getStructureAccounting());

		return array_find($summary['months'][$month]['sources'], fn($source) => $source['type'] === ResumeLib::SOURCE_PURCHASE);

	}

	/** La source des factures au mois du document et au mois du règlement, et ce que la synthèse sait d'elle-même. */
	private function getInvoiceSources(): array {

		return $this->getSources('invoice');

	}

	private function getSaleSources(): array {

		return $this->getSources('sale');

	}

	private function getSources(string $type): array {

		$summary = ResumeLib::getImportSummary($this->getStructureAccounting(), $this->getFinancialYear());

		$documentMonth = $summary['months'][substr($this->getDocumentMonth(), 0, 7)];
		$paymentMonth = $summary['months'][substr($this->getPaymentMonth(), 0, 7)];

		return [
			'accrual' => $summary['accrual'],
			'later' => $paymentMonth['later'],
			'document' => array_find($documentMonth['sources'], fn($source) => $source['type'] === $type),
			'payment' => array_find($paymentMonth['sources'], fn($source) => $source['type'] === $type),
		];

	}

	/** Le règlement tel que l'écran du mois le lit, avec son écart et son reste dû. */
	private function getPaymentOnScreen(\payment\Payment $ePayment): \payment\Payment {

		$from = $this->getPaymentMonth();

		return ResumeLib::getPayments($this->getStructureAccounting(), 'invoice', $from, date('Y-m-t', strtotime($from)), \invoicing\Invoicing::OUT)
			->find(fn($e) => $e->is($ePayment), limit: 1, clone: FALSE, default: new \payment\Payment());

	}

	/** Le mois du document : le premier de l'exercice, échu par construction. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du mouvement bancaire : celui du jour. */
	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	private function import(string $type, string $from): bool {

		$this->setAdminOnline();

		return ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister(), \invoicing\Invoicing::OUT);

	}

}
?>
