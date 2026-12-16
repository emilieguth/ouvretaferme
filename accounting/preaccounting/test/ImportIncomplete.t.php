<?php
namespace preaccounting;

/**
 * Ce que la synthèse d'import compte « à compléter » et ce que l'écran d'un mois dit à la place de ses
 * listes.
 *
 * La synthèse ne relit pas les écritures que l'écran calcule : elle compte les articles et les lignes
 * sans compte. Son oracle est donc l'écran lui-même, dont les opérations arrêtées par un compte
 * manquant, ou par un document arrêté plus haut, sont exactement celles qu'elle doit compter.
 *
 * Lancement : dev/test package=preaccounting file=ImportIncomplete
 */
class ImportIncompleteTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];

	/** Une facture dont un article perd son compte compte à compléter, autant que l'écran en arrête. */
	public function testCountMatchesScreen(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		foreach([\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH_RECEIPTS] as $accountingMode) {

			$this->setRegime($accountingMode);

			[$eInvoice] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);

			$before = $this->getIncomplete($this->getMonthDocument());

			$cItem = \selling\Item::model()
				->select(\selling\Item::getSelection())
				->whereSale('IN', \selling\Sale::model()->select('id')->whereInvoice($eInvoice)->getCollection())
				->getCollection();

			foreach($cItem as $eItem) {
				$eItem['accountNumber'] = NULL;
				\selling\ItemLib::update($eItem, ['accountNumber']);
			}

			foreach([$this->getMonthDocument(), $this->getMonthPayment()] as $from) {
				$this->assertEquals($this->getBlockedOnScreen($from), $this->getIncomplete($from), $accountingMode.' / '.$from.' : la synthèse compte ce que l\'écran arrête');
			}

			$after = $this->getIncomplete($this->getMonthDocument());

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {
				$this->assertEquals(1, $after - $before, $accountingMode.' : la facture compte au mois de sa date');
			}

		}

	}

	/** Toutes les factures arrêtées par leurs comptes : une phrase, et les règlements qui les attendent se taisent. */
	public function testSectionsDocumentsBlocked(): void {

		$cDocument = new \Collection([
			$this->getInvoice(ImportLib::IGNORED_MISSING_ACCOUNT),
			$this->getInvoice(ImportLib::IGNORED_MISSING_ACCOUNT),
		]);

		$sections = ImportLib::getSectionsBlocked($cDocument, new \Collection([$this->getPaymentInvoice('2026-08-12', ImportLib::IGNORED_DOCUMENT_BLOCKED)]));
		$this->assertEquals(['documents' => TRUE, 'operations' => TRUE, 'waiting' => NULL, 'sentence' => TRUE, 'nFixable' => 3, 'nAwaiting' => 0], $sections, 'les règlements arrêtés par leur facture n\'ont rien à dire de plus');

		$sections = ImportLib::getSectionsBlocked($cDocument, new \Collection());
		$this->assertTrue($sections['operations'], 'sans règlement, la section des règlements tombe aussi');

		$sections = ImportLib::getSectionsBlocked($cDocument, new \Collection([$this->getPaymentInvoice('2026-08-12', NULL)]));
		$this->assertFalse($sections['operations'], 'un règlement prêt garde sa liste');

		$cDocument->append($this->getInvoice(NULL));
		$this->assertEquals(['documents' => FALSE, 'operations' => FALSE, 'waiting' => NULL, 'sentence' => FALSE, 'nFixable' => 2, 'nAwaiting' => 0], ImportLib::getSectionsBlocked($cDocument, new \Collection()), 'une facture prête garde la liste, les deux autres restent à corriger');

	}

	/** Tous les règlements attendent les documents d'un même mois : une phrase qui mène à ce mois. */
	public function testSectionsWaiting(): void {

		$sections = ImportLib::getSectionsBlocked(new \Collection(), new \Collection([
			$this->getPaymentInvoice('2026-08-03', ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED),
			$this->getPaymentInvoice('2026-08-28', ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED),
		]));

		$this->assertEquals(['invoice', '2026-08-28'], [$sections['waiting']['type'], $sections['waiting']['date']], 'un seul mois, une phrase');
		$this->assertTrue($sections['sentence'], 'le pied n\'a plus à dire pourquoi rien n\'entre');

		$sections = ImportLib::getSectionsBlocked(new \Collection(), new \Collection([
			$this->getPaymentInvoice('2026-07-30', ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED),
			$this->getPaymentInvoice('2026-08-03', ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED),
		]));

		$this->assertEquals(NULL, $sections['waiting'], 'deux mois, la liste reste');
		$this->assertFalse($sections['sentence'], 'et le pied dit pourquoi');

		$sections = ImportLib::getSectionsBlocked(new \Collection(), new \Collection([
			$this->getPaymentInvoice('2026-08-03', ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED),
			$this->getPaymentInvoice('2026-08-04', ImportLib::IGNORED_DEAD_INVOICING),
		]));

		$this->assertEquals(NULL, $sections['waiting'], 'des raisons mêlées, la liste reste');

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => new \invoicing\Invoicing(['direction' => \invoicing\Invoicing::IN, 'type' => 380, 'date' => '2026-10-05']),
			'ignoredReason' => ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED,
			'eFinancialYearDocument' => new \financialYear\FinancialYear(),
		]);

		$sections = ImportLib::getSectionsBlocked(new \Collection(), new \Collection([$ePayment]));
		$this->assertEquals('invoicing', $sections['waiting']['type'], 'une facture reçue mène aux achats');

	}

	/** Une opération qui attend une étape, la clôture d'un exercice ou l'import d'un mois, n'a rien à corriger : le pied ne la compte pas. */
	public function testSectionsFixable(): void {

		$sections = ImportLib::getSectionsBlocked(new \Collection(), new \Collection([
			$this->getPaymentInvoice('2026-07-30', ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED),
			$this->getPaymentInvoice('2026-08-03', ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED),
			$this->getPaymentInvoice('2025-12-15', ImportLib::IGNORED_FINANCIAL_YEAR_OPEN),
		]));

		$this->assertFalse($sections['sentence'], 'deux mois et une clôture attendus, aucune section ne porte de phrase');
		$this->assertEquals(0, $sections['nFixable'], 'toutes attendent une étape, rien à corriger');
		$this->assertEquals(3, $sections['nAwaiting'], 'les trois attendent une étape');

		$sections = ImportLib::getSectionsBlocked(new \Collection([$this->getInvoice(NULL)]), new \Collection([
			$this->getPaymentInvoice('2025-12-15', ImportLib::IGNORED_FINANCIAL_YEAR_OPEN),
		]));

		$this->assertEquals(0, $sections['nFixable'], 'une clôture attendue à côté d\'une facture prête, rien à corriger');

		$sections = ImportLib::getSectionsBlocked(new \Collection(), new \Collection([
			$this->getPaymentInvoice('2025-12-15', ImportLib::IGNORED_FINANCIAL_YEAR_OPEN),
			$this->getPaymentInvoice('2026-08-04', ImportLib::IGNORED_DEAD_INVOICING),
		]));

		$this->assertEquals(1, $sections['nFixable'], 'une facture rejetée à côté d\'une clôture attendue, seule la facture rejetée est à corriger');
		$this->assertEquals(1, $sections['nAwaiting'], 'et le pied sait qu\'une autre attend la clôture');

		$sections = ImportLib::getSectionsBlocked(new \Collection([$this->getInvoice(ImportLib::IGNORED_MISSING_ACCOUNT), $this->getInvoice(NULL)]), new \Collection([
			$this->getPaymentInvoice('2025-12-15', ImportLib::IGNORED_FINANCIAL_YEAR_OPEN),
		]));

		$this->assertEquals(1, $sections['nFixable'], 'une facture sans compte reste à corriger, le règlement qui attend la clôture ne compte pas');

		$sections = ImportLib::getSectionsBlocked(new \Collection([$this->getInvoice(ImportLib::IGNORED_MISSING_ACCOUNT), $this->getInvoice(NULL)]), new \Collection([
			$this->getPaymentInvoice('2026-08-12', ImportLib::IGNORED_DOCUMENT_BLOCKED),
		]));

		$this->assertEquals(2, $sections['nFixable'], 'un règlement arrêté par sa facture sur le même écran attend une correction, pas une étape');
		$this->assertEquals(0, $sections['nAwaiting'], 'aucune n\'attend d\'étape');

		$this->assertEquals(0, ImportLib::getSectionsBlocked(new \Collection([$this->getInvoice(NULL)]), new \Collection([$this->getPaymentInvoice('2026-08-12', NULL)]))['nFixable'], 'rien d\'écarté, rien à corriger');

	}

	/** Rien à importer et tous les règlements attendent la clôture d'un même exercice : une phrase, qui nomme cet exercice. */
	public function testSectionsWaitingClosing(): void {

		$eFinancialYear2025 = new \financialYear\FinancialYear(['id' => 101]);
		$eFinancialYear2024 = new \financialYear\FinancialYear(['id' => 100]);

		$sections = ImportLib::getSectionsBlocked(new \Collection(), new \Collection([
			$this->getPaymentInvoice('2025-12-15', ImportLib::IGNORED_FINANCIAL_YEAR_OPEN, $eFinancialYear2025),
			$this->getPaymentInvoice('2025-11-03', ImportLib::IGNORED_FINANCIAL_YEAR_OPEN, $eFinancialYear2025),
		]));

		$this->assertEquals('closing', $sections['waiting']['type'], 'un seul exercice attendu, une phrase');
		$this->assertTrue($sections['waiting']['eFinancialYear']->is($eFinancialYear2025), 'la phrase nomme l\'exercice à clôturer');
		$this->assertTrue($sections['sentence'], 'le pied n\'a plus à dire pourquoi rien n\'entre');

		$sections = ImportLib::getSectionsBlocked(new \Collection(), new \Collection([
			$this->getPaymentInvoice('2025-12-15', ImportLib::IGNORED_FINANCIAL_YEAR_OPEN, $eFinancialYear2025),
			$this->getPaymentInvoice('2024-12-20', ImportLib::IGNORED_FINANCIAL_YEAR_OPEN, $eFinancialYear2024),
		]));

		$this->assertEquals(NULL, $sections['waiting'], 'deux exercices attendus, la liste reste');
		$this->assertFalse($sections['sentence'], 'deux exercices attendus, aucune phrase');

		$sections = ImportLib::getSectionsBlocked(new \Collection(), new \Collection([
			$this->getPaymentInvoice('2025-12-15', ImportLib::IGNORED_FINANCIAL_YEAR_OPEN, $eFinancialYear2025),
			$this->getPaymentInvoice('2026-01-12', NULL),
		]));

		$this->assertEquals(NULL, $sections['waiting'], 'un règlement s\'importe, la liste reste');

		$sections = ImportLib::getSectionsBlocked(new \Collection(), new \Collection([
			$this->getPaymentInvoice('2025-12-15', ImportLib::IGNORED_FINANCIAL_YEAR_OPEN, $eFinancialYear2025),
			$this->getPaymentInvoice('2026-01-04', ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED),
		]));

		$this->assertEquals(NULL, $sections['waiting'], 'une clôture et un mois attendus, la liste reste');

		foreach([NULL, ImportLib::IGNORED_MISSING_ACCOUNT] as $reason) {

			$sections = ImportLib::getSectionsBlocked(new \Collection([$this->getInvoice($reason), $this->getInvoice(NULL)]), new \Collection([
				$this->getPaymentInvoice('2025-12-15', ImportLib::IGNORED_FINANCIAL_YEAR_OPEN, $eFinancialYear2025),
			]));

			$this->assertEquals(NULL, $sections['waiting'], 'une facture à l\'écran ('.($reason ?? 'prête').'), la liste des règlements reste à côté');

		}

	}

	/** Un geste ne repeint que la section qu'il fait changer d'état. */
	public function testSectionsChanged(): void {

		$blocked = ['documents' => TRUE, 'operations' => TRUE, 'waiting' => NULL, 'sentence' => TRUE];
		$ready = ['documents' => FALSE, 'operations' => FALSE, 'waiting' => NULL, 'sentence' => FALSE];

		$this->assertEquals(['documents' => FALSE, 'operations' => FALSE], ImportLib::getSectionsChanged($ready, $ready), 'rien ne change, rien ne se repeint');
		$this->assertEquals(['documents' => TRUE, 'operations' => TRUE], ImportLib::getSectionsChanged($blocked, $ready), 'une facture prête rend leur liste aux factures, et les règlements reviennent');
		$this->assertEquals(['documents' => TRUE, 'operations' => TRUE], ImportLib::getSectionsChanged(['operations' => FALSE] + $blocked, $ready), 'les règlements restés affichés suivent les factures, dont ils nomment l\'étape');

		$waiting = ['waiting' => ['type' => 'invoicing', 'date' => '2026-07-30']] + $ready;
		$this->assertEquals(['documents' => FALSE, 'operations' => TRUE], ImportLib::getSectionsChanged($ready, $waiting), 'la phrase des règlements remplace leur liste');

	}

	private function getInvoice(?string $reason): \selling\Invoice {

		return new \selling\Invoice(['ignoredReason' => $reason]);

	}

	private function getPaymentInvoice(string $date, ?string $reason, \financialYear\FinancialYear $eFinancialYearAwaited = new \financialYear\FinancialYear()): \payment\Payment {

		return new \payment\Payment([
			'source' => \payment\Payment::INVOICE,
			'invoice' => new \selling\Invoice(['date' => $date]),
			'ignoredReason' => $reason,
			'eFinancialYearAwaited' => $eFinancialYearAwaited,
			'eFinancialYearDocument' => new \financialYear\FinancialYear(),
		]);

	}

	/** Les opérations à compléter de la source des factures d'un mois, selon la synthèse. */
	private function getIncomplete(string $from): int {

		$summary = ResumeLib::getImportSummary($this->getStructureAccounting(), $this->getFinancialYear());
		$source = array_find($summary['months'][substr($from, 0, 7)]['sources'], fn($source) => $source['type'] === 'invoice');

		return $source['incomplete']['operations'];

	}

	/** Les opérations que l'écran des factures d'un mois arrête sur un compte manquant, ou derrière un document arrêté. */
	private function getBlockedOnScreen(string $from): int {

		$eStructure = $this->getStructureAccounting();
		$to = date('Y-m-t', strtotime($from));

		$cDocument = ResumeLib::getMonthDocuments($eStructure, 'invoice', $from, $to, \invoicing\Invoicing::OUT);
		$cOperation = ResumeLib::getMonthPayments($eStructure, 'invoice', $cDocument, $from, $to, \invoicing\Invoicing::OUT);

		ImportLib::applyIgnoredReasons($cDocument);
		ImportLib::applyIgnoredReasons($cOperation, $cDocument);

		$isBlocked = fn($eElement) => in_array($eElement['ignoredReason'], [ImportLib::IGNORED_MISSING_ACCOUNT, ImportLib::IGNORED_DOCUMENT_BLOCKED], TRUE);

		return $cDocument->find($isBlocked)->count() + $cOperation->find($isBlocked)->count();

	}

	/** Le mois du document : le premier de l'exercice, échu par construction. */
	private function getMonthDocument(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du mouvement bancaire : celui du jour. */
	private function getMonthPayment(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

}
?>
