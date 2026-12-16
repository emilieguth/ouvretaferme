<?php
namespace preaccounting;

/**
 * Le bouton d'un mois de la synthèse : ce qu'il annonce, ce qu'il importe, et les mois que sa réponse
 * repeint.
 *
 * Lancement : dev/test package=preaccounting file=ImportMonth
 */
class ImportMonthTest extends FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];

	/** Le mois importe ce que son bouton annonce, et ce qui est entré se lit sur l'exercice entier. */
	public function testImportsWhatIsReady(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);
			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->createInvoiceReconciled(self::ITEMS_VAT, 144.00);

			// À l'engagement la facture entre au mois de sa date, au livre des recettes son règlement au mois du jour
			$date = substr(match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => $this->getMonthDocument(),
				\financialYear\FinancialYear::CASH_RECEIPTS => $this->getMonthPayment(),
			}, 0, 7);

			$summaryBefore = $this->getSummary();
			$month = $summaryBefore['months'][$date];

			$this->assertTrue($month['ready'] > 0, $label.' : le mois a quelque chose à importer');

			ImportLib::doMonth($this->getStructureAccounting(), $month);

			$summaryAfter = $this->getSummary();

			$this->assertEquals($month['ready'], $summaryAfter['imported'] - $summaryBefore['imported'], $label.' : le compte rendu dit ce que le bouton annonçait');
			$this->assertEquals(0, $summaryAfter['months'][$date]['ready'], $label.' : le mois n\'a plus rien de prêt');

		});

	}

	/**
	 * La page d'un mois annonce ce que son bouton importe, source par source, et une facture dont un
	 * article n'a pas de compte n'y entre que là où l'import l'écrit.
	 */
	public function testMonthPageListsWhatTheButtonImports(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);
			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->createInvoiceReconciled(self::ITEMS_VAT, 144.00);
			[$eInvoiceIncomplete] = $this->createInvoiceReconciled(self::ITEMS_VAT, 144.00);

			$cItem = \selling\Item::model()
				->select(\selling\Item::getSelection())
				->whereSale('IN', \selling\Sale::model()->select('id')->whereInvoice($eInvoiceIncomplete)->getCollection())
				->getCollection();

			foreach($cItem as $eItem) {
				$eItem['accountNumber'] = NULL;
				\selling\ItemLib::update($eItem, ['accountNumber']);
			}

			$date = substr(match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => $this->getMonthDocument(),
				\financialYear\FinancialYear::CASH_RECEIPTS => $this->getMonthPayment(),
			}, 0, 7);

			$summaryBefore = $this->getSummary();
			$sources = ImportLib::getMonth($this->getStructureAccounting(), $summaryBefore['months'][$date]);
			$count = array_sum(array_column($sources, 'count'));

			$this->assertTrue($count > 0, $label.' : la page a quelque chose à annoncer');

			foreach($sources as $source) {
				$this->assertTrue($source['source']['ready'] > 0, $label.' : '.$source['source']['type'].' est une source que le bouton prend');
			}

			ImportLib::doMonth($this->getStructureAccounting(), $summaryBefore['months'][$date]);

			$summaryAfter = $this->getSummary();

			$this->assertEquals($count, $summaryAfter['imported'] - $summaryBefore['imported'], $label.' : le bouton importe ce que la page annonçait');
			$this->assertEquals([], ImportLib::getMonth($this->getStructureAccounting(), $summaryAfter['months'][$date]), $label.' : la page n\'a plus rien à annoncer');

		});

	}

	/** À l'engagement, importer la facture débloque son règlement dans le mois du jour, que la réponse repeint aussi. */
	public function testDocumentUnlocksPaymentMonth(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		if(substr($this->getMonthDocument(), 0, 7) === substr($this->getMonthPayment(), 0, 7)) {
			$this->assertTrue(TRUE, 'le premier mois de l\'exercice est celui du jour : rien à distinguer');
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->createInvoiceReconciled(self::ITEMS_VAT, 144.00);

		$summaryBefore = $this->getSummary();
		$datePayment = substr($this->getMonthPayment(), 0, 7);
		$readyPayment = $summaryBefore['months'][$datePayment]['ready'];

		ImportLib::doMonth($this->getStructureAccounting(), $summaryBefore['months'][substr($this->getMonthDocument(), 0, 7)]);

		$summaryAfter = $this->getSummary();

		$this->assertEquals($readyPayment + 1, $summaryAfter['months'][$datePayment]['ready'], 'le règlement n\'attend plus sa facture');

	}

	/** Ce qui manque au chargement sort de ce que le bouton annonce, et l'import du mois n'y touche pas. */
	public function testReadyLeavesIncompleteOut(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice] = $this->createInvoiceReconciled(self::ITEMS_VAT, 144.00);

		$cItem = \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereSale('IN', \selling\Sale::model()->select('id')->whereInvoice($eInvoice)->getCollection())
			->getCollection();

		foreach($cItem as $eItem) {
			$eItem['accountNumber'] = NULL;
			\selling\ItemLib::update($eItem, ['accountNumber']);
		}

		$date = substr($this->getMonthDocument(), 0, 7);
		$summaryBefore = $this->getSummary();

		foreach($summaryBefore['months'][$date]['sources'] as $source) {
			$this->assertTrue($source['incomplete']['operations'] <= $source['todo'], $source['type'].' : ce qui est à compléter est compris dans ce qui est à importer');
			$this->assertEquals(($source['blocked'] === NULL) ? $source['todo'] - $source['incomplete']['operations'] : 0, $source['ready'], $source['type'].' : le prêt est ce que rien n\'arrête');
		}

		ImportLib::doMonth($this->getStructureAccounting(), $summaryBefore['months'][$date]);

		$summaryAfter = $this->getSummary();
		$source = array_find($summaryAfter['months'][$date]['sources'], fn($source) => $source['type'] === 'invoice');

		$this->assertTrue($source['incomplete']['operations'] > 0, 'la facture sans compte attend toujours');

	}

	/**
	 * Une opération de caisse que la génération écarte faute de compte est à compléter, et le bouton ne
	 * l'annonce pas. Au livre des recettes, l'article prend le compte unique du livre : rien n'y manque.
	 */
	public function testCashWithoutAccountIsIncomplete(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$date = substr(\Clock::date(), 0, 7);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($date): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);
			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			// Une opération par régime, comptée contre ce qui manquait déjà : celle d'un régime précédent
			// reste à compléter tant que rien ne lui donne de compte
			$incompleteBefore = $this->getCashSource($date)['incomplete']['operations'] ?? 0;

			$eSale = $this->createSaleWithItems([[120.00, 20.0, $this->createProduct('Produit du décor sans compte', \product\Product::OTHER, withAccount: FALSE)]], withPayment: FALSE);
			$eCash = $this->createCashSelling($eSale, $this->createPayment($eSale, 120.00), 120.00, 20.0);

			// Une opération complète à côté, pour que le cahier entre dans la page du mois
			$eSaleReady = $this->createSaleWithItems([[60.00, 20.0]], withPayment: FALSE);
			$eCashReady = $this->createCashSelling($eSaleReady, $this->createPayment($eSaleReady, 60.00), 60.00, 20.0);

			$source = $this->getCashSource($date);

			$this->assertEquals(NULL, $source['blocked'], $label.' : le cahier du décor n\'est pas bloqué');
			$isMissing = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$this->assertEquals($incompleteBefore + ($isMissing ? 1 : 0), $source['incomplete']['operations'], $label.' : ce qui est à compléter');
			$this->assertEquals($source['todo'] - $source['incomplete']['operations'], $source['ready'], $label.' : ce que le bouton annonce');

			$sources = ImportLib::getMonth($this->getStructureAccounting(), $this->getSummary()['months'][$date]);
			$cCashPage = array_find($sources, fn($source) => $source['source']['type'] === 'cash' and $source['source']['eRegister']['id'] === $this->getRegister()['id'])['cOperation'];

			$this->assertTrue($cCashPage->offsetExists($eCashReady['id']), $label.' : la page du mois annonce l\'opération complète');
			$this->assertEquals($isMissing, $cCashPage->offsetExists($eCash['id']) === FALSE, $label.' : la page du mois annonce ce que le bouton importera');

			// La source est mixte : la page dit combien d'opérations restent, et l'écran du cahier les
			// compte comme elle (`sale.p.php`, même lecture et même décompte)
			$cCashScreen = ResumeLib::getCash($this->getStructureAccounting(), $this->getRegister(), $date.'-01', FALSE);
			ImportLib::applyIgnoredReasons($cCashScreen);

			$cashSource = array_find($sources, fn($source) => $source['source']['type'] === 'cash' and $source['source']['eRegister']['id'] === $this->getRegister()['id']);
			$ignored = $cashSource['ignored'];

			$this->assertEquals(ImportLib::countIgnored($cCashScreen), $ignored, $label.' : la page et l\'écran du cahier disent le même nombre');
			$this->assertEquals($isMissing, $ignored > 0, $label.' : la page dit qu\'une opération ne peut pas être importée');

			// L'avertissement renvoie à une ligne visible sous la liste, celle de l'opération et de son motif
			$this->assertEquals($ignored, $cashSource['cIgnored']->count(), $label.' : la page montre chaque opération qu\'elle laisse');
			$this->assertEquals($isMissing, $cashSource['cIgnored']->contains(fn($eElement) => $eElement->is($eCash)), $label.' : la page montre l\'opération incomplète');

			ImportLib::doMonth($this->getStructureAccounting(), $this->getSummary()['months'][$date]);

			$this->assertEquals($isMissing, \cash\CashLib::getById($eCash['id'])['accountingHash'] === NULL, $label.' : l\'import du mois fait ce que le bouton annonçait');

		});

	}

	/** Une opération de cagnotte sans compte dans les réglages est à compléter, à côté des règlements. */
	public function testWalletOperationWithoutAccountIsIncomplete(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$date = substr(\Clock::date(), 0, 7);

		// Décor : un réglage vidé, que le formulaire des cagnottes refuserait une fois une cagnotte ouverte
		\selling\Configuration::model()->whereStructure($this->eStructure)->update(['walletCustomerAccountNumber' => NULL]);
		$this->getStructureFull()->conf(\selling\Configuration::class)['walletCustomerAccountNumber'] = NULL;

		$incompleteBefore = $this->getSource($date, 'wallet')['incomplete'] ?? ['operations' => 0, 'payments' => 0];

		$eWallet = new \payment\Wallet([
			'customer' => $this->getCustomer(),
			'structure' => $this->getStructureFull(),
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => 30.0,
		]);

		\payment\WalletLib::create($eWallet);

		$source = $this->getSource($date, 'wallet');

		$this->assertEquals($incompleteBefore['operations'] + 1, $source['incomplete']['operations'], 'l\'opération est à compléter');
		$this->assertEquals($incompleteBefore['payments'], $source['incomplete']['payments'], 'ce n\'est pas un règlement');
		$this->assertEquals($source['todo'] - $source['incomplete']['operations'], $source['ready'], 'ce que le bouton annonce');

	}

	/** Un mois dont aucune source n'est prête ne journalise aucun import. */
	public function testNothingReadyWritesNoLog(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$month = $this->getSummary()['months'][substr($this->getMonthDocument(), 0, 7)];
		$month['sources'] = array_map(fn(array $source) => ['ready' => 0] + $source, $month['sources']);

		$countBefore = \securing\Log::model()->whereEvent(\securing\LogSetting::EVENT_PREACCOUNTING_IMPORT)->count();

		ImportLib::doMonth($this->getStructureAccounting(), $month);

		$this->assertEquals($countBefore, \securing\Log::model()->whereEvent(\securing\LogSetting::EVENT_PREACCOUNTING_IMPORT)->count(), 'rien d\'importé, rien de journalisé');

	}

	/**
	 * La page d'un mois sans rien à importer renvoie à sa carte ; avec quelque chose, elle se rend
	 * sur ce que le bouton importera, et le bouton renvoie à la carte avec son compte rendu.
	 */
	public function testMonthPageAndButton(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$month = \Clock::month();

		$this->assertEquals(\RedirectAction::class, $this->executePageAction('@/import/importer', ['from' => $month.'-01'], 'GET'), 'un mois sans rien à importer renvoie à sa carte');

		$this->createInvoiceReconciled(self::ITEMS_VAT, 144.00);

		$data = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePageAction('@/import/importer', ['from' => $month.'-01'], 'GET', $data), 'la page se rend');
		$this->assertEquals($this->getMonthIds(ImportLib::getMonth($this->getStructureAccounting(), $this->getSummary()['months'][$month])), $this->getMonthIds($data->sources), 'la page montre ce que le bouton importera');

		$count = $data->count;

		$summaryBefore = $this->getSummary();

		$this->assertEquals(\RedirectAction::class, $this->executePageAction('preaccounting/sale:doImportMonth', ['month' => $month]), 'le bouton renvoie à la carte');
		$this->assertEquals($count, $this->getSummary()['imported'] - $summaryBefore['imported'], 'le bouton importe ce que la page annonçait');

		$data = $this->getDataOnline();
		$this->executePageAction('@/import/ventes:synthese', ['imported' => $month, 'operations' => $count], 'GET', $data);

		$this->assertEquals([$month => $count], $data->imported, 'la carte du mois reçoit son compte rendu');

		$data = $this->getDataOnline();
		$this->executePageAction('@/import/ventes:synthese', ['imported' => '1999-01', 'operations' => 3], 'GET', $data);

		$this->assertEquals([], $data->imported, 'un mois hors de la synthèse ne reçoit rien');

	}

	/**
	 * Une source qui échoue après qu'une autre est entrée laisse la page en place, sur ce qui reste : la
	 * facture réglée le 1er entre, l'opération de caisse du 20 tombe après la fin de l'exercice.
	 */
	public function testMonthFailureKeepsWhatRemains(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

		$month = \Clock::month();
		$eFinancialYear = $this->getFinancialYear();

		$this->setClock($month.'-01 10:00:00');
		$this->createInvoiceReconciled(self::ITEMS_VAT, 144.00);

		$this->setClock($month.'-20 10:00:00');
		$eSale = $this->createSaleWithItems([[60.00, 20.0]], withPayment: FALSE);
		$this->createCashSelling($eSale, $this->createPayment($eSale, 60.00), 60.00, 20.0);

		$sources = ImportLib::getMonth($this->getStructureAccounting(), $this->getSummary()['months'][$month]);

		$this->assertEquals(['invoice', 'cash'], array_map(fn($source) => $source['source']['type'], $sources), 'la facture puis le cahier');

		// Sans build() : l'écran de l'exercice refuse de raccourcir un exercice qui porte des écritures,
		// et c'est cette fin au milieu du mois qui fait échouer la seconde source
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['endDate' => $month.'-10']);

		try {

			$summaryBefore = $this->getSummary();
			$data = new \stdClass();

			$this->assertEquals(\ViewAction::class, $this->executePageAction('preaccounting/sale:doImportMonth', ['month' => $month], 'POST', $data), 'la page reste en place');
			$this->assertTrue($this->getSummary()['imported'] > $summaryBefore['imported'], 'la facture est entrée');
			$this->assertEquals(['cash'], array_map(fn($source) => $source['source']['type'], $data->sources), 'la page ne montre que ce qui reste');
			$this->assertEquals($sources[1]['count'], $data->count, 'le bouton annonce ce qui reste');

			// La réponse repeint la liste par le même rendu que la page : des données égales à celles d'un
			// rechargement donnent le même écran
			$dataReloaded = $this->getDataOnline();

			$this->assertEquals(\ViewAction::class, $this->executePageAction('@/import/importer', ['from' => $month.'-01'], 'GET', $dataReloaded), 'la page se recharge');
			$this->assertEquals($this->getMonthIds($dataReloaded->sources), $this->getMonthIds($data->sources), 'la page repeinte vaut la page rechargée');
			$this->assertEquals($dataReloaded->count, $data->count, 'le bouton repeint vaut le bouton rechargé');

		} finally {
			\financialYear\FinancialYear::model()->update($eFinancialYear, ['endDate' => $eFinancialYear['endDate']]);
		}

	}

	/** Les opérations d'une page du mois, source par source, par leur classe et leur id. */
	private function getMonthIds(array $sources): array {

		return array_map(fn($source) => [
			$source['source']['type'],
			$source['count'],
			array_map(fn($eElement) => $eElement::class.' '.$eElement['id'], [...$source['cDocument'], ...$source['cOperation']]),
		], $sources);

	}

	/** L'utilisateur que l'application pose sur les données de toute page, et que la synthèse lit pour son astuce. */
	private function getDataOnline(): \stdClass {

		$data = new \stdClass();
		$data->eUserOnline = \user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get();

		return $data;

	}

	/** La source du cahier du décor dans le mois, NULL tant que le cahier n'a rien dans ce mois. */
	private function getCashSource(string $date): ?array {

		return array_find($this->getSummary()['months'][$date]['sources'], fn($source) => $source['type'] === 'cash' and $source['eRegister']['id'] === $this->getRegister()['id']);

	}

	/** Une source du mois, NULL tant qu'elle n'a rien sur l'exercice. */
	private function getSource(string $date, string $type): ?array {

		return array_find($this->getSummary()['months'][$date]['sources'], fn($source) => $source['type'] === $type);

	}

	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	private function getSummary(): array {

		return ResumeLib::getImportSummary($this->getStructureAccounting(), $this->getFinancialYear());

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
