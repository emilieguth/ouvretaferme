<?php
namespace preaccounting;

/**
 * L'import d'une ligne du cahier ou d'une cagnotte dit intégrés à l'historique de leur facture des règlements
 * auxquels il ne pose pas l'empreinte (`PaymentAccountingLib::setImportedByExternal()`, `setImportedByWallet()`).
 * Quand les écritures de la ligne ou de la cagnotte sont retirées, la facture reçoit la même ligne de retrait
 * qu'un règlement qui porte l'empreinte : `invoice-payment-unaccounted`, signée du règlement de la pose, sans
 * effacer la ligne d'entrée (`InvoiceHistoryTest::testEachRegimeTheBankAndTheAccountingWriteTheirLines()`). Les
 * règlements se retrouvent par l'empreinte de la ligne ou de la cagnotte (`ImportLib::getPaymentsByExternal()`),
 * sous les trois retraits : la suppression des écritures (`journal\OperationLib::deleteByHash()`, qui passe par
 * `replaceAccountingHash()`), la remise à zéro de la comptabilité (`company\ResetLib::reset()`) et le détachement
 * d'une opération bancaire, joué par les appels que `journal\OperationLib::unlinkCashflow()` enchaîne :
 * `PaymentAccountingLib::cancelAccounting()` puis, pour une suppression, `deleteByHash()` (une seule ligne de
 * retrait), pour une dissociation, `replaceHash()`, qui garde les écritures en comptabilité sous une empreinte
 * neuve, la ligne de retrait ne venant qu'à leur suppression.
 *
 * - caisse : une vente de 60,00 € dont un acompte de 20,00 € par virement porte sa facture d'acompte, le reste
 *   encaissé au cahier sur la vente ; l'import de la ligne dit l'acompte intégré sur sa facture ;
 * - cagnotte : une facture réglée par chèque, et un crédit de cagnotte rattaché à cette facture. Mesuré en dev le
 *   05/12/2026, aucune cagnotte que lit l'import des cagnottes ne porte de facture ni de vente, et les règlements
 *   par cagnotte ne désignent que des sorties qu'il ne prend pas : le décor pose le rattachement par une
 *   écriture directe pour éprouver la branche.
 *
 * - pièce propre : le cas de la caisse dont l'acompte est déjà entré en comptabilité par sa pièce. Le retrait de la
 *   ligne ne dit pas sorti un règlement que sa pièce garde.
 *
 * Lancement : dev/test package=preaccounting file=InvoiceHistoryExternal
 */
class InvoiceHistoryExternalTest extends FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const RETRAITS = ['unlinkCashflow-delete', 'unlinkCashflow-dissociate', 'deleteByHash', 'reset'];

	public function testEachRegimeTheCashLineRetraitWritesItsLine(): void {

		$this->eachRetrait(fn(bool $hasVat) => $this->createCashCase($hasVat), 'caisse');

	}

	public function testEachRegimeTheWalletRetraitWritesItsLine(): void {

		$this->eachRetrait(fn(bool $hasVat) => $this->createWalletCase($hasVat), 'cagnotte');

	}

	/**
	 * L'acompte déjà entré en comptabilité par sa propre pièce y reste quand les écritures de la ligne du cahier
	 * partent : sa facture ne reçoit pas de ligne de retrait, sauf à la remise à zéro, qui retire aussi sa pièce.
	 * L'import de la ligne a écrit une seconde ligne d'entrée (`createHistory()` n'écarte que l'empreinte de la ligne).
	 */
	public function testEachRegimeAPaymentInItsOwnPieceKeepsItsLine(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			foreach(self::RETRAITS as $retrait) {

				$label = 'pièce propre, '.$retrait.', '.$accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				if($this->requireFinancialYear() === FALSE) {
					return;
				}

				$this->setRegime($accountingMode);
				$this->setHasVat($hasVat);

				[$eInvoice, $ePayment, $hash] = $this->createCashCase($hasVat, withOwnPiece: TRUE);

				if($this->assertDecorPresent($hash !== NULL, $label.' : la ligne importée') === FALSE) {
					$this->restart();
					continue;
				}

				$this->assertEquals(['invoice-payment-accounted' => 2], $this->getEvents($eInvoice), $label.' : sa pièce, puis la ligne du cahier');

				$this->retire($retrait, $hash, $eInvoice, $label);

				$expected = ($retrait === 'reset') ?
					['invoice-payment-accounted' => 2, 'invoice-payment-unaccounted' => 1] :
					['invoice-payment-accounted' => 2];

				$this->assertEquals($expected, $this->getEvents($eInvoice), $label.' : le retrait de la ligne ne dit pas sorti un règlement que sa pièce garde');
				$this->assertEquals($retrait !== 'reset', \payment\PaymentLib::getById($ePayment['id'])['accountingHash'] !== NULL, $label.' : le règlement garde sa pièce, sauf à la remise à zéro');

				$this->restart();

			}

		});

	}

	/**
	 * La ligne du cahier qui encaisse le règlement d'une facture lui pose l'empreinte (`setImported()`) : la ligne
	 * de retrait vient de ce règlement, une seule fois, y compris quand `cancelAccounting()` lui a retiré
	 * l'empreinte avant la suppression des écritures.
	 */
	public function testEachRegimeTheCashLineOwnPaymentWritesOneLine(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			foreach(self::RETRAITS as $retrait) {

				$label = 'règlement propre, '.$retrait.', '.$accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				if($this->requireFinancialYear() === FALSE) {
					return;
				}

				$this->setRegime($accountingMode);
				$this->setHasVat($hasVat);

				$vatRate = $hasVat ? 5.5 : 0.0;

				$eSale = $this->createSaleWithItems([[30.00, $vatRate]], withPayment: FALSE);
				$eInvoice = $this->createInvoice($eSale);
				$ePayment = $this->createPayment($eInvoice, 30.00, $this->getMethod());
				$eCash = $this->createCashSelling(\selling\InvoiceLib::getById($eInvoice['id']), $ePayment, 30.00, $vatRate);

				$this->importCash();

				$hash = $this->getCashForFec($eCash['id'])['accountingHash'];

				if($this->assertDecorPresent($hash !== NULL, $label.' : la ligne importée') === FALSE) {
					$this->restart();
					continue;
				}

				$this->assertEquals(['invoice-payment-accounted' => 1], $this->getEvents($eInvoice), $label.' : l\'import passe le règlement de la ligne');

				$this->retire($retrait, $hash, $eInvoice, $label);

				$this->assertEquals(['invoice-payment-accounted' => 1, 'invoice-payment-unaccounted' => 1], $this->getEvents($eInvoice), $label.' : une seule ligne de retrait');
				$this->assertEquals([$ePayment['id']], $this->getPayments($eInvoice, 'invoice-payment-unaccounted'), $label.' : signée du règlement de la ligne');

				$this->restart();

			}

		});

	}

	/**
	 * Une cagnotte de sortie reçoit l'empreinte du règlement qu'elle paie (`ImportLib::importPayment()`,
	 * `WalletLib::setImported()`) sans que rien soit écrit par sa vente : elle ne désigne pas les règlements de la
	 * vente au retrait. Le témoin, la même cagnotte en crédit manuel, que `importWallet()` importe, les désigne.
	 */
	public function testTheWalletOfAPaymentDoesNotDesignateItsSale(): void {

		$eSale = $this->createSaleWithItems([[30.00, 0.0]], withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);
		$ePayment = $this->createPayment($eInvoice, 30.00, $this->getMethodCheck());

		$eWallet = new \payment\Wallet([
			'customer' => \selling\CustomerLib::getById($eSale['customer']['id']),
			'structure' => $this->getStructureFull(),
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => 30.00,
		]);

		\payment\WalletLib::create($eWallet);

		$hash = \journal\OperationLib::generateHash();

		foreach([\payment\Wallet::IN_MANUAL => [$ePayment['id']], \payment\Wallet::OUT_SALE => []] as $source => $expected) {

			// Sans build() : l'état qu'un import laisse sur la cagnotte, posé sans ses écritures, que la recherche
			// ne lit pas
			\payment\Wallet::model()->update($eWallet, ['source' => $source, 'sale' => $eSale, 'accountingHash' => $hash]);

			$this->assertEquals($expected, ImportLib::getPaymentsByExternal($this->eStructure, $hash)->getIds(), $source);

		}

	}

	/**
	 * Chaque retrait dans chaque régime, une transaction par cas : la remise à zéro efface l'exercice que le cas
	 * suivant doit trouver. `$createCase` rend la facture, le règlement que l'import dit intégré et l'empreinte.
	 */
	private function eachRetrait(\Closure $createCase, string $case): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($createCase, $case): void {

			foreach(self::RETRAITS as $retrait) {

				$label = $case.', '.$retrait.', '.$accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				if($this->requireFinancialYear() === FALSE) {
					return;
				}

				$this->setRegime($accountingMode);
				$this->setHasVat($hasVat);

				[$eInvoice, $ePayment, $hash] = $createCase($hasVat);

				if($this->assertDecorPresent($hash !== NULL, $label.' : la ligne ou la cagnotte importée') === FALSE) {
					$this->restart();
					continue;
				}

				$this->assertEquals(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], $label.' : le règlement ne porte pas l\'empreinte de l\'import');
				$this->assertEquals(['invoice-payment-accounted' => 1], $this->getEvents($eInvoice), $label.' : l\'import dit le règlement intégré');
				$this->assertEquals([$ePayment['id']], $this->getPayments($eInvoice, 'invoice-payment-accounted'), $label.' : sous ce règlement');

				$this->retire($retrait, $hash, $eInvoice, $label);

				$this->assertEquals(['invoice-payment-accounted' => 1, 'invoice-payment-unaccounted' => 1], $this->getEvents($eInvoice), $label.' : le retrait ajoute sa ligne, sans effacer la précédente');
				$this->assertEquals([$ePayment['id']], $this->getPayments($eInvoice, 'invoice-payment-unaccounted'), $label.' : signée du règlement de la pose');

				$this->restart();

			}

		});

	}

	/**
	 * Le retrait `$retrait` des écritures sous `$hash`. La dissociation garde les écritures en comptabilité : la
	 * facture n'y change pas, ce que le cas vérifie avant de supprimer le groupe renommé.
	 */
	private function retire(string $retrait, string $hash, \selling\Invoice $eInvoice, string $label): void {

		$this->setAdminOnline();

		if(str_starts_with($retrait, 'unlinkCashflow')) {
			\payment\PaymentAccountingLib::cancelAccounting($this->eStructure, $hash);
		}

		if($retrait === 'unlinkCashflow-dissociate') {

			$events = $this->getEvents($eInvoice);

			$hashNew = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
			\journal\OperationLib::replaceHash($hash, $hashNew);

			$this->assertEquals($events, $this->getEvents($eInvoice), $label.' : la dissociation garde les écritures en comptabilité');

			$hash = $hashNew;

		}

		match($retrait) {
			'unlinkCashflow-delete', 'unlinkCashflow-dissociate', 'deleteByHash' => \journal\OperationLib::deleteByHash($hash),
			'reset' => $this->reset(),
		};

	}

	/**
	 * La remise à zéro se refuse sur l'exercice clos du décor et ses écritures validées (`ResetLib::getRefusals()`),
	 * qui ne sont pas ce que le cas éprouve.
	 */
	private function reset(): void {

		// Sans build() : l'exercice rouvert et les écritures dénumérotées dans la transaction du cas, un état que le
		// produit refuse de fabriquer et que seul le refus de la remise à zéro lit
		\financialYear\FinancialYear::model()->whereCloseDate('!=', NULL)->update(['closeDate' => NULL]);
		\journal\Operation::model()->whereNumber('!=', NULL)->update(['number' => NULL]);

		\company\ResetLib::reset($this->getStructureAccounting(), [\account\Configuration::class]);


	}

	/**
	 * La vente, son acompte par virement sur sa facture d'acompte, le reste encaissé au cahier sur la vente et importé.
	 * `setImported()` passe le règlement de la ligne, `setImportedByExternal()` la vente : son acompte, sur une facture
	 * dont aucun règlement ne porte l'empreinte, y est dit intégré.
	 *
	 * @return array{0: \selling\Invoice, 1: \payment\Payment, 2: ?string}
	 */
	private function createCashCase(bool $hasVat, bool $withOwnPiece = FALSE): array {

		$vatRate = $hasVat ? 5.5 : 0.0;

		$eSale = $this->createSaleWithItems([[60.00, $vatRate]], withPayment: FALSE);

		$eDeposit = $this->createPayment($eSale, 20.00, $this->getMethodTransfer());
		$eInvoice = $this->createInvoiceDeposit($eSale, $eDeposit);

		if($withOwnPiece) {
			// L'acompte entré par sa propre pièce, comme `ImportLib` le fait de chaque règlement qu'il importe
			\payment\PaymentAccountingLib::setImported(\payment\PaymentLib::getById($eDeposit['id']), \journal\OperationLib::generateHash());
		}

		$ePaymentCash = $this->createPayment(\selling\SaleLib::getById($eSale['id']), 40.00, $this->getMethod());
		$eCash = $this->createCashSelling(\selling\SaleLib::getById($eSale['id']), $ePaymentCash, 40.00, $vatRate);

		$this->importCash();

		return [$eInvoice, $eDeposit, $this->getCashForFec($eCash['id'])['accountingHash']];

	}

	/**
	 * La facture réglée par chèque, et un crédit de cagnotte du client rattaché à la facture, importé :
	 * `importWallet()` passe la facture par `setImportedByExternal()`, et son règlement y est dit intégré.
	 *
	 * @return array{0: \selling\Invoice, 1: \payment\Payment, 2: ?string}
	 */
	private function createWalletCase(bool $hasVat): array {

		$eSale = $this->createSaleWithItems([[30.00, $hasVat ? 20.0 : 0.0]], withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);
		$ePayment = $this->createPayment($eInvoice, 30.00, $this->getMethodCheck());

		$eWallet = new \payment\Wallet([
			'customer' => \selling\CustomerLib::getById($eSale['customer']['id']),
			'structure' => $this->getStructureFull(),
			'source' => \payment\Wallet::IN_MANUAL,
			'amount' => 30.00,
			'accountNumber' => '758',
		]);

		$this->setWalletCustomerAccountNumber(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);

		\payment\WalletLib::create($eWallet);

		// Sans build() : le produit ne rattache aucune cagnotte importée à une facture (docblock de la classe), le
		// décor pose le seul état que `importWallet()` lit pour passer la facture
		\payment\Wallet::model()->update($eWallet, ['invoice' => $eInvoice]);

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'wallet', substr(\Clock::date(), 0, 7).'-01', $this->getRegister());

		return [$eInvoice, $ePayment, \payment\Wallet::model()->select(['accountingHash'])->whereId($eWallet['id'])->get()['accountingHash']];

	}

	/** Les lignes de passage en comptabilité d'un règlement à l'historique de la facture, comptées par événement. */
	private function getEvents(\selling\Invoice $eInvoice): array {

		$cHistory = \selling\History::model()
			->select(['event' => ['fqn']])
			->whereStructure($this->eStructure)
			->whereInvoice($eInvoice)
			->getCollection();

		$events = [];

		foreach($cHistory as $eHistory) {
			if(in_array($eHistory['event']['fqn'], ['invoice-payment-accounted', 'invoice-payment-unaccounted'], TRUE)) {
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

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans build() : le décor pose un booléen déjà typé, il n'y a ni saisie ni borne à valider
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/**
	 * Un cas par transaction : la remise à zéro efface l'exercice que le cas suivant doit trouver. Le démontage remet
	 * aussi à zéro les mémoïsations que l'annulation ne défait pas.
	 */
	private function restart(): void {

		$this->tearDown();
		$this->setUp();

	}

}
?>
