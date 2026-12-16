<?php
namespace preaccounting;

/**
 * Une facture électronique réglée dans un cahier de caisse.
 *
 * Le règlement d'une facture électronique mis au cahier pose une ligne de source `Cash::INVOICING`, une
 * par taux, sans compte : le compte est celui des lignes de la facture. `FecCashLib` ne connaissait pas
 * cette source, la ligne n'écrivait rien, et l'import la rangeait parmi les lignes sans écriture, en
 * trésorerie comme à l'engagement. Trois lignes dans le parc au 02/10/2026, toutes des ventes.
 *
 * Les deux règles sont celles d'une facture de vente réglée au cahier (`Cash::SELL_INVOICE`) :
 * - le document n'est pas entré à l'engagement : la ligne de caisse porte le produit ou la charge avec
 *   sa TVA, contre le cahier (D7), et le document ne recevra plus de pièce de tiers ;
 * - le document est entré à l'engagement : la ligne solde le tiers que sa pièce porte au journal, 411,
 *   401 ou 404, et la TVA en attente rejoint son compte pour la part réglée (D2, D15).
 *
 * Une facture d'acompte et la finale qui la reprend s'écrivent au cahier comme en banque : l'acompte
 * porte l'avance au 4191 ou au 409 et sa TVA à régulariser au 44587, la finale reprend ses acomptes,
 * par quelque chemin qu'ils aient été réglés. Aucune dans le parc au 05/10/2026.
 *
 * Lancement : dev/test package=preaccounting file=CashInvoicing
 */
class CashInvoicingTest extends FecFixtureTest {

	private const ACCOUNT_ASSET = '2154';
	private const ACCOUNT_ASSET_VAT = '44562';
	private const ACCOUNT_DISCOUNT = '6097';

	private const CUSTOMER = \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS;
	private const SUPPLIER = \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS;
	private const ASSET_SUPPLIER = \account\AccountSetting::THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS;

	/** L'assujettissement et l'exigibilité de la structure avant le cas, que la transaction ne rend pas à sa mémoire. */
	private array $configuration = [];

	public function setUp(): void {

		parent::setUp();

		$eConfiguration = \structure\Structure::getConnected()->conf();

		$this->configuration = [
			'hasVat' => $eConfiguration['hasVat'],
			'vatChargeability' => $eConfiguration['vatChargeability'],
		];

	}

	/**
	 * `Structure::conf()` mémoïse la configuration par structure, hors de la transaction : sans cette
	 * remise, l'exigibilité posée par un cas suit les classes de tests lancées après celle-ci.
	 */
	public function tearDown(): void {

		parent::tearDown();

		foreach($this->configuration as $property => $value) {
			\structure\Structure::getConnected()->conf()[$property] = $value;
		}

	}

	/**
	 * Les quatre régimes et les deux tenues, dans les deux sens, sur une facture de 120,00 que rien n'a
	 * fait entrer avant son règlement : la ligne de caisse écrit la pièce de trésorerie, et l'import écrit
	 * au journal ce que l'export annonce.
	 */
	public function testCashLineCarriesTheDocumentAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			foreach($this->getTenues($accountingMode) as $accountingType) {

				foreach([\invoicing\Invoicing::OUT, \invoicing\Invoicing::IN] as $direction) {

					$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA').' / '.$direction;

					$this->setAccountingMode($accountingMode);
					$this->setAccountingType($accountingType);
					$this->setHasVat($hasVat);

					$eInvoicing = match($direction) {
						\invoicing\Invoicing::OUT => $this->createInvoicingOut($hasVat ? 20.0 : 0.0),
						\invoicing\Invoicing::IN => $this->createInvoicingIn(120.00, 20.0),
					};

					$cCash = $this->settleInRegister($eInvoicing, 120.00);

					if($this->assertEquals(1, $cCash->count(), $label.' : une ligne de caisse, la facture n\'a qu\'un taux') === FALSE) {
						continue;
					}

					$eCash = $cCash->first();
					$fec = $this->generateCash($eCash);
					$all = $this->aggregateFec($fec);

					// Un achat reçu par une structure non assujettie se charge TTC, une vente n'a alors pas de TVA
					$vat = $hasVat ? 20.00 : 0.0;
					[$sign, $resultClass, $vatClass, $journalCode] = match($direction) {
						\invoicing\Invoicing::OUT => [-1, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, \journal\JournalSetting::JOURNAL_CODE_SELL],
						\invoicing\Invoicing::IN => [1, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, \journal\JournalSetting::JOURNAL_CODE_BUY],
					};
					$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

					$this->assertEquals(
						[
							$sign * (120.00 - $vat),
							$sign * $vat,
							$isCashReceipts ? 0.0 : -$sign * 120.00,
							0.0,
						],
						[
							$this->sumFromClass($all, $resultClass),
							$this->sumFromClass($all, $vatClass),
							$this->sumFromClass($all, self::ACCOUNT_REGISTER),
							$this->sumThirdParties($all),
						],
						$label.' : le produit ou la charge, sa TVA, le cahier hors livre des recettes, et aucun tiers'
					);

					$this->assertEquals(
						[$journalCode],
						array_values(array_unique(array_column($fec, FecLib::FEC_COLUMN_JOURNAL_CODE))),
						$label.' : au journal de vente ou d\'achat, la pièce porte le document'
					);

					$this->importCash();

					$eCashImported = $this->getCashForFec($eCash['id']);

					$this->assertMatchesJournal($eCashImported, $fec);
					$this->assertEquals(
						$eCashImported['accountingHash'],
						\payment\PaymentLib::getById($eCash['payment']['id'])['accountingHash'],
						$label.' : le règlement est marqué importé avec sa ligne de caisse'
					);

				}

			}

		});

	}

	/**
	 * Une facture entrée à l'engagement puis réglée au cahier : la ligne de caisse solde le tiers que la
	 * pièce de la facture porte au journal, au journal de caisse, et le lettrage rapproche les deux.
	 */
	public function testCashLineSettlesTheThirdPartyOfAnEnteredDocument(): void {

		if($this->requireEnteredDocument() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		foreach([
			\invoicing\Invoicing::OUT => [self::CUSTOMER, -1],
			\invoicing\Invoicing::IN => [self::SUPPLIER, 1],
		] as $direction => [$third, $sign]) {

			$eInvoicing = match($direction) {
				\invoicing\Invoicing::OUT => $this->createInvoicingOut(20.0, $this->getFinancialYear()['startDate']),
				\invoicing\Invoicing::IN => $this->createInvoicingIn(120.00, 20.0, ['date' => $this->getFinancialYear()['startDate']]),
			};

			$documentHash = $this->importDocument($eInvoicing, $direction);

			if($this->assertDiffer(NULL, $documentHash, $direction.' : la facture entre à l\'engagement avec son mois') === FALSE) {
				continue;
			}

			$eCash = $this->settleInRegister($eInvoicing, 120.00)->first();
			$fec = $this->generateCash($eCash);
			$all = $this->aggregateFec($fec);

			$this->assertEquals(
				[$sign * 120.00, -$sign * 120.00, 0.0, 0.0],
				[
					$this->sumFromClass($all, $third),
					$this->sumFromClass($all, self::ACCOUNT_REGISTER),
					round($this->sumFromClass($all, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS) + $this->sumFromClass($all, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS), 2),
					$this->sumFromClass($all, \account\AccountSetting::VAT_CLASS),
				],
				$direction.' : le cahier contre le tiers, sans produit, sans charge et sans TVA'
			);

			$this->assertEquals(
				[\journal\JournalSetting::JOURNAL_CODE_CASH],
				array_values(array_unique(array_column($fec, FecLib::FEC_COLUMN_JOURNAL_CODE))),
				$direction.' : au journal de caisse, les journaux de vente et d\'achat ne portent que la facture'
			);

			$this->importCash();

			$eCashImported = $this->getCashForFec($eCash['id']);

			$this->assertMatchesJournal($eCashImported, $fec);
			$this->assertLettered([$documentHash, $eCashImported['accountingHash']], $third, $direction);

		}

	}

	/**
	 * La TVA qui attendait le règlement rejoint son compte pour la part que la ligne de caisse règle :
	 * collectée quand la structure est à l'encaissement (D2), déductible quand la facture reçue le dit
	 * (D15), sur le compte de TVA de l'immobilisation pour sa part.
	 */
	public function testCashLineReleasesThePendingVat(): void {

		if($this->requireEnteredDocument() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::CASH);

		$eInvoicing = $this->createInvoicingOut(20.0, $this->getFinancialYear()['startDate']);

		if($this->assertDiffer(NULL, $this->importDocument($eInvoicing, \invoicing\Invoicing::OUT), 'vente : la facture entre à l\'engagement') === FALSE) {
			return;
		}

		$all = $this->aggregateFec($this->generateCash($this->settleInRegister($eInvoicing, 60.00)->first()));

		$this->assertEquals(
			[-60.00, 60.00, 10.00, -10.00],
			[
				$this->sumFromClass($all, self::CUSTOMER),
				$this->sumFromClass($all, self::ACCOUNT_REGISTER),
				$this->sumFromClass($all, \account\AccountSetting::VAT_SELL_PENDING_CLASS),
				$this->sumFromClass($all, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT),
			],
			'vente réglée pour moitié : la moitié de la TVA en attente passe en TVA collectée'
		);

		$this->setVatChargeability(\structure\Configuration::DEBIT);

		$eInvoicing = $this->createInvoicingInWithLines(
			[[self::ACCOUNT_ASSET, 600.00], [self::ACCOUNT_PURCHASE, 120.00]],
			['date' => $this->getFinancialYear()['startDate']] + self::VAT_DUE_ON_PAYMENT
		);

		$documentHash = $this->importDocument($eInvoicing, \invoicing\Invoicing::IN);

		if($this->assertDiffer(NULL, $documentHash, 'achat : la facture entre à l\'engagement') === FALSE) {
			return;
		}

		$eCash = $this->settleInRegister($eInvoicing, 720.00)->first();
		$fec = $this->generateCash($eCash);
		$all = $this->aggregateFec($fec);

		$this->assertEquals(
			[600.00, 120.00, -720.00, -120.00, 100.00, 20.00],
			[
				$this->sumFromClass($all, self::ASSET_SUPPLIER),
				$this->sumFromClass($all, self::SUPPLIER),
				$this->sumFromClass($all, self::ACCOUNT_REGISTER),
				$this->sumFromClass($all, \account\AccountSetting::VAT_BUY_PENDING_CLASS),
				$this->sumFromClass($all, self::ACCOUNT_ASSET_VAT),
				$this->sumFromClass($all, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT),
			],
			'achat mixte : le 404 pour l\'immobilisation, le 401 pour la charge, et la TVA en attente vers ses deux comptes'
		);

		$this->importCash();

		$eCashImported = $this->getCashForFec($eCash['id']);

		$this->assertMatchesJournal($eCashImported, $fec);
		$this->assertLettered([$documentHash, $eCashImported['accountingHash']], self::ASSET_SUPPLIER, 'achat mixte, 404');
		$this->assertLettered([$documentHash, $eCashImported['accountingHash']], self::SUPPLIER, 'achat mixte, 401');

	}

	/**
	 * Une ligne de signe contraire au total de sa facture, un rabais porté sur son propre compte : sa TVA
	 * fait le chemin inverse de celle des autres lignes, et l'attente est soldée pour le net.
	 */
	public function testLineAgainstTheTotalReleasesItsVatTheOtherWay(): void {

		if($this->requireEnteredDocument() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		$this->openAccount(self::ACCOUNT_DISCOUNT, 'Rabais obtenus du décor');

		$eInvoicing = $this->createInvoicingInWithLines(
			[[self::ACCOUNT_PURCHASE, 240.00], [self::ACCOUNT_DISCOUNT, -24.00]],
			['date' => $this->getFinancialYear()['startDate']] + self::VAT_DUE_ON_PAYMENT
		);

		$documentHash = $this->importDocument($eInvoicing, \invoicing\Invoicing::IN);

		if($this->assertDiffer(NULL, $documentHash, 'la facture entre à l\'engagement') === FALSE) {
			return;
		}

		$this->assertEquals(36.00, $this->sumFromClass($this->aggregateOperations($documentHash), \account\AccountSetting::VAT_BUY_PENDING_CLASS), 'la facture met en attente la TVA nette du rabais');

		$all = $this->aggregateFec($this->generateCash($this->settleInRegister($eInvoicing, 216.00)->first()));

		$this->assertEquals(
			[216.00, -216.00, -36.00, 36.00],
			[
				$this->sumFromClass($all, self::SUPPLIER),
				$this->sumFromClass($all, self::ACCOUNT_REGISTER),
				$this->sumFromClass($all, \account\AccountSetting::VAT_BUY_PENDING_CLASS),
				$this->sumFromClass($all, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT),
			],
			'le règlement solde l\'attente pour ce que la facture y a mis'
		);

	}

	/**
	 * La pièce de règlement est celle d'une facture de vente réglée au cahier, que ce lot a généralisée :
	 * un avoir de vente remboursé en espèces, à l'encaissement, rend toujours sa TVA collectée à l'attente.
	 */
	public function testSaleCreditNoteRefundStillReleasesItsPendingVat(): void {

		if($this->requireEnteredDocument() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::CASH);

		// Le cahier ne propose que le règlement d'une facture générée
		$eInvoice = $this->setInvoiceGenerated($this->createInvoice($this->createSaleWithItems([[-60.00, 20.0]], withPayment: FALSE)));

		// Sans build() : la date d'une facture est posée à sa génération, le décor la recule dans un mois échu
		$eInvoice['date'] = $this->getFinancialYear()['startDate'];
		\selling\Invoice::model()->select(['date'])->update($eInvoice);

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'invoice', substr($this->getFinancialYear()['startDate'], 0, 7).'-01', $this->getRegister());

		$documentHash = \selling\Invoice::model()
			->whereId($eInvoice['id'])
			->getValue('accountingHash');

		if($this->assertDiffer(NULL, $documentHash, 'l\'avoir de vente entre à l\'engagement') === FALSE) {
			return;
		}

		$this->assertEquals(10.00, $this->sumFromClass($this->aggregateOperations($documentHash), \account\AccountSetting::VAT_SELL_PENDING_CLASS), 'l\'avoir reprend 10,00 à l\'attente');

		$eRegister = \cash\RegisterLib::getById($this->getRegister()['id']);
		$ePayment = $this->createPayment(\selling\InvoiceLib::getById($eInvoice['id']), -60.00);

		\cash\SuggestionLib::import($eRegister, \cash\Cash::SELL_INVOICE, $ePayment['id']);
		\cash\CashLib::validateUntilDate($eRegister, \Clock::date());

		$eCash = $this->getCashForFec(\cash\Cash::model()->wherePayment($ePayment)->getValue('id'));

		$this->assertEquals(\cash\Cash::DEBIT, $eCash['type'], 'le remboursement sort du cahier');

		$all = $this->aggregateFec($this->generateCash($eCash));

		$this->assertEquals(
			[60.00, -60.00, -10.00, 10.00],
			[
				$this->sumFromClass($all, self::CUSTOMER),
				$this->sumFromClass($all, self::ACCOUNT_REGISTER),
				$this->sumFromClass($all, \account\AccountSetting::VAT_SELL_PENDING_CLASS),
				$this->sumFromClass($all, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT),
			],
			'le cahier contre le client, et la TVA de l\'avoir quitte l\'attente pour la collectée, au débit'
		);

	}

	/**
	 * D7 : à l'engagement, une facture que le cahier a réglée avant qu'elle entre garde la pièce de
	 * trésorerie de sa ligne de caisse, et l'import de son mois ne lui écrit plus de pièce de tiers.
	 */
	public function testDocumentSettledInCashNeverGetsItsThirdPartyPiece(): void {

		if($this->requireEnteredDocument() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		foreach([\invoicing\Invoicing::OUT, \invoicing\Invoicing::IN] as $direction) {

			$eInvoicing = match($direction) {
				\invoicing\Invoicing::OUT => $this->createInvoicingOut(20.0, $this->getFinancialYear()['startDate']),
				\invoicing\Invoicing::IN => $this->createInvoicingIn(120.00, 20.0, ['date' => $this->getFinancialYear()['startDate']]),
			};

			$eCash = $this->settleInRegister($eInvoicing, 120.00)->first();

			$this->importCash();

			$cashHash = $this->getCashForFec($eCash['id'])['accountingHash'];

			$this->assertDiffer(NULL, $cashHash, $direction.' : la ligne de caisse entre');
			$this->assertEquals(0.0, $this->sumThirdParties($this->aggregateOperations((string)$cashHash)), $direction.' : sa pièce ne porte aucun tiers');
			$this->assertEquals(NULL, $this->importDocument($eInvoicing, $direction), $direction.' : et la facture ne reçoit plus de pièce de tiers');

		}

	}

	/**
	 * Une ligne de facture sans compte : la ligne de caisse est écartée de l'import sous la raison du
	 * compte manquant, comme le règlement bancaire de la même facture.
	 */
	public function testLineWithoutAccountIsIgnoredForItsMissingAccount(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eInvoicing = $this->createInvoicingInWithLines([[NULL, 120.00]]);
		$eCash = $this->settleInRegister($eInvoicing, 120.00)->first();

		$this->assertEquals(ImportLib::IGNORED_MISSING_ACCOUNT, $this->getScreenIgnoredReason($eCash), 'l\'écran du mois nomme le compte manquant');

		$this->importCash();

		$this->assertEquals(NULL, $this->getCashForFec($eCash['id'])['accountingHash'], 'et l\'import laisse la ligne de côté');

	}

	/**
	 * Un règlement partiel porte sa part du document, et une facture à deux taux donne deux lignes de
	 * caisse qui écrivent chacune la leur.
	 */
	public function testCashLineCarriesItsShareOfTheDocument(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eCash = $this->settleInRegister($this->createInvoicingIn(120.00, 20.0), 60.00)->first();
		$fec = $this->generateCash($eCash);
		$all = $this->aggregateFec($fec);

		$this->assertEquals(
			[50.00, 10.00, -60.00],
			[
				$this->sumFromClass($all, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS),
				$this->sumFromClass($all, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT),
				$this->sumFromClass($all, self::ACCOUNT_REGISTER),
			],
			'règlement de la moitié : la moitié de la charge et de sa TVA'
		);

		$eInvoicing = $this->createInvoicingIn(225.50, 20.0, [
			'priceExcludingVat' => 200.00,
			'vat' => 25.50,
			'vatByRate' => [
				['vatRate' => 20.0, 'amount' => 100.00, 'vat' => 20.00],
				['vatRate' => 5.5, 'amount' => 100.00, 'vat' => 5.50],
			],
		]);

		$cCash = $this->settleInRegister($eInvoicing, 225.50);

		if($this->assertEquals(2, $cCash->count(), 'deux taux : deux lignes de caisse') === FALSE) {
			return;
		}

		$vat = [];

		foreach($cCash as $eCash) {

			$all = $this->aggregateFec($this->generateCash($eCash));

			$vat[] = $this->sumFromClass($all, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT);

			$this->assertEquals(0.0, round(array_sum($all), 2), 'deux taux : la pièce de la ligne à '.$eCash['vatRate'].' % est équilibrée');
			$this->assertEquals(100.00, $this->sumFromClass($all, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS), 'deux taux : la ligne à '.$eCash['vatRate'].' % porte sa charge');

		}

		sort($vat);

		$this->assertEquals([5.50, 20.00], $vat, 'deux taux : chaque ligne porte la TVA de son taux');

		$this->importCash();

		foreach($cCash as $eCash) {
			$this->assertMatchesJournal($this->getCashForFec($eCash['id']), $this->generateCash($eCash));
		}

	}

	/**
	 * Un avoir reçu, aux totaux positifs (type 381) : son remboursement entre dans le cahier, et la pièce
	 * rend la charge et sa TVA, ou solde le fournisseur que l'avoir a débité quand il est entré.
	 */
	public function testCreditNoteRefundRunsTheOtherWay(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		$eCash = $this->settleInRegister($this->createInvoicingIn(120.00, 20.0, ['type' => 381]), 120.00)->first();

		$this->assertEquals(\cash\Cash::CREDIT, $eCash['type'], 'avoir : le remboursement est une entrée du cahier');

		$fec = $this->generateCash($eCash);
		$all = $this->aggregateFec($fec);

		$this->assertEquals(
			[-100.00, -20.00, 120.00, 0.0],
			[
				$this->sumFromClass($all, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS),
				$this->sumFromClass($all, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT),
				$this->sumFromClass($all, self::ACCOUNT_REGISTER),
				$this->sumThirdParties($all),
			],
			'avoir pas entré : la charge et sa TVA sont rendues, contre le cahier'
		);

		$this->importCash();
		$this->assertMatchesJournal($this->getCashForFec($eCash['id']), $fec);

		// Le même avoir émis en montants négatifs contre la norme : son règlement est négatif lui aussi
		$eCashNegative = $this->settleInRegister($this->createInvoicingIn(-120.00, 20.0), -120.00)->first();

		$this->assertEquals(\cash\Cash::CREDIT, $eCashNegative['type'], 'avoir en montants négatifs : une entrée du cahier aussi');
		$this->assertEquals($all, $this->aggregateFec($this->generateCash($eCashNegative)), 'avoir en montants négatifs : la même pièce');

		if(substr($this->getFinancialYear()['startDate'], 0, 7) === substr(\Clock::date(), 0, 7)) {
			return;
		}

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, ['type' => 381, 'date' => $this->getFinancialYear()['startDate']]);
		$documentHash = $this->importDocument($eInvoicing, \invoicing\Invoicing::IN);

		if($this->assertDiffer(NULL, $documentHash, 'avoir : il entre à l\'engagement avec son mois') === FALSE) {
			return;
		}

		$eCash = $this->settleInRegister($eInvoicing, 120.00)->first();
		$fec = $this->generateCash($eCash);
		$all = $this->aggregateFec($fec);

		$this->assertEquals(
			[-120.00, 120.00, 0.0],
			[
				$this->sumFromClass($all, self::SUPPLIER),
				$this->sumFromClass($all, self::ACCOUNT_REGISTER),
				round($this->sumFromClass($all, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS) + $this->sumFromClass($all, \account\AccountSetting::VAT_CLASS), 2),
			],
			'avoir entré : le cahier contre le fournisseur que l\'avoir a débité'
		);

		$this->importCash();

		$eCashImported = $this->getCashForFec($eCash['id']);

		$this->assertMatchesJournal($eCashImported, $fec);
		$this->assertLettered([$documentHash, $eCashImported['accountingHash']], self::SUPPLIER, 'avoir entré');

	}

	/**
	 * Ce qui est réglé au-delà du document a sa propre ligne de caisse, qui porte son compte et va dans le
	 * sens du règlement : un produit quand un client paie trop, une charge quand on paie trop un fournisseur.
	 */
	public function testOverpaymentFollowsThePayment(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		foreach([
			\invoicing\Invoicing::OUT => [\cash\Cash::CREDIT, 1, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS],
			\invoicing\Invoicing::IN => [\cash\Cash::DEBIT, -1, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS],
		] as $direction => [$type, $sign, $class]) {

			$eInvoicing = match($direction) {
				\invoicing\Invoicing::OUT => $this->createInvoicingOut(20.0),
				\invoicing\Invoicing::IN => $this->createInvoicingIn(120.00, 20.0),
			};

			$cCash = $this->settleInRegister($eInvoicing, 120.50);

			$this->assertEquals([$type, $type], $cCash->getColumn('type'), $direction.' : deux lignes de caisse, dans le sens du règlement');
			$this->assertEquals(120.50, round(array_sum($cCash->getColumn('amountIncludingVat')), 2), $direction.' : qui portent ensemble ce qui a été réglé');

			$register = 0.0;
			$gap = 0.0;

			foreach($cCash as $eCash) {

				$all = $this->aggregateFec($this->generateCash($eCash));

				$this->assertEquals(0.0, round(array_sum($all), 2), $direction.' : la pièce de la ligne #'.$eCash['id'].' est équilibrée');

				$register += $this->sumFromClass($all, self::ACCOUNT_REGISTER);

				if($eCash['accountNumber'] !== NULL) {
					$gap += $this->sumFromClass($all, $class);
				}

			}

			$this->assertEquals([$sign * 120.50, -$sign * 0.50], [round($register, 2), round($gap, 2)], $direction.' : le cahier bouge de tout le règlement, et l\'écart va en '.$class);

		}

		// Chaque taux d'une facture répète le trop-perçu de son règlement : il ne s'écrit qu'une fois
		$eInvoicing = $this->createInvoicingIn(225.50, 20.0, [
			'priceExcludingVat' => 200.00,
			'vat' => 25.50,
			'vatByRate' => [
				['vatRate' => 20.0, 'amount' => 100.00, 'vat' => 20.00],
				['vatRate' => 5.5, 'amount' => 100.00, 'vat' => 5.50],
			],
		]);

		$cCash = $this->settleInRegister($eInvoicing, 226.00);

		$this->assertEquals(3, $cCash->count(), 'deux taux : une ligne par taux et une seule pour l\'écart');
		$this->assertEquals(226.00, round(array_sum($cCash->getColumn('amountIncludingVat')), 2), 'deux taux : les lignes portent ensemble ce qui a été réglé');

	}

	/**
	 * Une facture rejetée ou refusée n'entre pas en comptabilité tant que rien ne la règle, mais l'argent
	 * passé par le cahier y entre toujours (décision du 02/10/2026, qui revient sur le blocage du
	 * 11/09/2026) : sa ligne de caisse s'écrit comme celle de n'importe quelle facture, aux quatre régimes
	 * et aux deux tenues, l'écran la propose à l'import et le journal reçoit la pièce que l'export annonce.
	 */
	public function testRejectedDocumentIsWrittenLikeAnyOther(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			foreach($this->getTenues($accountingMode) as $accountingType) {

				foreach([\invoicing\Invoicing::OUT, \invoicing\Invoicing::IN] as $direction) {

					$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA').' / '.$direction;

					$this->setAccountingMode($accountingMode);
					$this->setAccountingType($accountingType);
					$this->setHasVat($hasVat);

					$eInvoicing = match($direction) {
						\invoicing\Invoicing::OUT => $this->createInvoicingOut($hasVat ? 20.0 : 0.0),
						\invoicing\Invoicing::IN => $this->createInvoicingIn(120.00, 20.0),
					};

					$cCash = $this->settleInRegister($eInvoicing, 120.00);

					if($this->assertEquals(1, $cCash->count(), $label.' : une ligne de caisse, la facture n\'a qu\'un taux') === FALSE) {
						continue;
					}

					$eCash = $cCash->first();
					$fecAlive = $this->generateCash($eCash);

					$this->assertTrue($fecAlive !== [], $label.' : contrôle du contrôle, la ligne s\'écrit tant que la facture vit');

					// Sans build() : le statut vient de la plateforme agréée, aucun formulaire ne le pose
					\invoicing\Invoicing::model()
						->whereId($eInvoicing['id'])
						->update(['pdpStatus' => \invoicing\InvoicingSetting::STATUS_REJECTED_BY_PLATFORM]);

					$eCashRejected = $this->getCashForFec($eCash['id']);

					$this->assertTrue($eCashRejected['invoicing']->isDead(), $label.' : contrôle du contrôle, la facture est rejetée');
					$this->assertEquals($fecAlive, $this->generateCash($eCashRejected), $label.' : la pièce de la ligne ne change pas quand la facture est rejetée');
					$this->assertEquals(NULL, $this->getScreenIgnoredReason($eCash), $label.' : l\'écran propose la ligne à l\'import');

					$this->importCash();

					$this->assertMatchesJournal($this->getCashForFec($eCash['id']), $fecAlive);

				}

			}

		});

	}

	/**
	 * La ligne de caisse validée fait foi : quand la ventilation du document ne retombe pas sur ses
	 * montants, la pièce porte ceux de la ligne et reste équilibrée.
	 */
	public function testPieceCarriesTheAmountsOfTheCashLine(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eCash = $this->settleInRegister($this->createInvoicingIn(120.00, 20.0), 60.00)->first();

		// Sans build() ni CashLib::update() : une ligne validée ne se modifie plus par le produit, le décor
		// fabrique l'écart d'un centime qu'un second règlement donne à la ventilation du premier
		\cash\Cash::model()
			->whereId($eCash['id'])
			->update(['amountExcludingVat' => 50.01, 'vat' => 9.99]);

		$all = $this->aggregateFec($this->generateCash($this->getCashForFec($eCash['id'])));

		$this->assertEquals(
			[50.01, 9.99, -60.00],
			[
				$this->sumFromClass($all, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS),
				$this->sumFromClass($all, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT),
				$this->sumFromClass($all, self::ACCOUNT_REGISTER),
			],
			'la pièce reprend le hors taxe et la TVA de la ligne de caisse'
		);

	}

	/**
	 * Les quatre régimes et les deux tenues, dans les deux sens : un acompte de 120,00 puis sa finale de
	 * 360,00, chacun réglé au cahier. L'acompte porte l'avance au 4191 ou au 409 et sa TVA à régulariser,
	 * la finale règle son net de 240,00 et reprend l'acompte : l'avance et le 44587 retombent à zéro, le
	 * produit ou la charge entière est reconnue une fois, et l'import écrit ce que l'export annonce.
	 */
	public function testDepositAndFinalSettledInCashUnwindTheAdvance(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			foreach($this->getTenues($accountingMode) as $accountingType) {

				foreach([\invoicing\Invoicing::OUT, \invoicing\Invoicing::IN] as $direction) {

					$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA').' / '.$direction;

					$this->setAccountingMode($accountingMode);
					$this->setAccountingType($accountingType);
					$this->setHasVat($hasVat);

					[$eInvoicingDeposit, $eInvoicingFinal] = $this->createDepositAndFinal($direction);

					$eCashDeposit = $this->settleInRegister($eInvoicingDeposit, 120.00)->first();
					$fecDeposit = $this->generateCash($eCashDeposit);
					$deposit = $this->aggregateFec($fecDeposit);

					$eCashFinal = $this->settleInRegister($eInvoicingFinal, 240.00)->first();
					$fecFinal = $this->generateCash($eCashFinal);
					$final = $this->aggregateFec($fecFinal);

					[$sign, $resultClass, $vatClass, $depositClass] = match($direction) {
						\invoicing\Invoicing::OUT => [-1, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS],
						\invoicing\Invoicing::IN => [1, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS],
					};

					// Un achat reçu par une structure non assujettie se charge TTC, sans TVA à régulariser
					$isVatInCharge = ($direction === \invoicing\Invoicing::IN and $hasVat === FALSE);
					$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

					// Au livre des recettes, l'acompte d'un achat est un achat : sa charge et sa TVA, sans avance (FecLib::isDepositAdvance())
					$isAdvance = ($isCashReceipts === FALSE or $direction === \invoicing\Invoicing::OUT);
					$chargeDeposit = $isVatInCharge ? 120.00 : 100.00;

					$this->assertEquals(
						[
							$isAdvance ? 0.0 : $sign * $chargeDeposit,
							$isAdvance ? $sign * 120.00 : 0.0,
							$isVatInCharge ? 0.0 : $sign * 20.00,
							($isVatInCharge or $isAdvance === FALSE) ? 0.0 : -$sign * 20.00,
							$isCashReceipts ? 0.0 : -$sign * 120.00,
						],
						[
							$this->sumFromClass($deposit, $resultClass),
							$this->sumFromClass($deposit, $depositClass),
							$this->sumFromClass($deposit, $vatClass),
							$this->sumFromClass($deposit, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS),
							$this->sumFromClass($deposit, self::ACCOUNT_REGISTER),
						],
						$label.' : l\'acompte porte l\'avance et sa TVA à régulariser, ou la charge d\'un achat au livre des recettes, contre le cahier hors livre des recettes'
					);

					$this->assertEquals(
						[
							$sign * ($isVatInCharge ? 360.00 : 300.00) - ($isAdvance ? 0.0 : $sign * $chargeDeposit),
							$isVatInCharge ? 0.0 : $sign * 40.00,
							($isVatInCharge or $isAdvance === FALSE) ? 0.0 : $sign * 20.00,
							$isAdvance ? -$sign * 120.00 : 0.0,
							$isCashReceipts ? 0.0 : -$sign * 240.00,
							0.0,
						],
						[
							$this->sumFromClass($final, $resultClass),
							$this->sumFromClass($final, $vatClass),
							$this->sumFromClass($final, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS),
							$this->sumFromClass($final, $depositClass),
							$this->sumFromClass($final, self::ACCOUNT_REGISTER),
							$final[''] ?? 0.0,
						],
						$label.' : la finale reconnaît le tout, ou son net quand l\'acompte a déjà écrit sa charge, la TVA du net, reprend l\'avance, et aucun compte ne manque'
					);

					if($isCashReceipts) {

						$classAccount = match($direction) {
							\invoicing\Invoicing::OUT => \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS,
							\invoicing\Invoicing::IN => \account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS,
						};

						$this->assertEquals(
							[\account\AccountLabelLib::pad((string)$classAccount)],
							array_values(array_filter(array_map(strval(...), array_keys($final)), fn($account) => \account\AccountLabelLib::isFromClass($account, $resultClass))),
							$label.' : au livre des recettes, la finale et la reprise de l\'acompte ne connaissent que le compte '.$classAccount
						);

					}

					if($isCashReceipts === FALSE) {
						$this->assertEquals($this->totals($fecDeposit)['debit'], $this->totals($fecDeposit)['credit'], $label.' : la pièce de l\'acompte est équilibrée');
						$this->assertEquals($this->totals($fecFinal)['debit'], $this->totals($fecFinal)['credit'], $label.' : la pièce de la finale est équilibrée');
					}

					$this->importCash();

					$this->assertMatchesJournal($this->getCashForFec($eCashDeposit['id']), $fecDeposit);
					$this->assertMatchesJournal($this->getCashForFec($eCashFinal['id']), $fecFinal);

				}

			}

		});

	}

	/**
	 * Un acompte et sa finale entrés à l'engagement, puis réglés au cahier : l'avance et sa reprise
	 * appartiennent aux pièces des factures, chaque ligne de caisse ne fait que solder le tiers de la
	 * sienne, et le lettrage rapproche chaque facture de son règlement.
	 */
	public function testDepositAndFinalEnteredThenSettledInCashSettleTheirThirdParty(): void {

		if($this->requireEnteredDocument() === FALSE) {
			return;
		}

		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::CASH);

		foreach([
			\invoicing\Invoicing::OUT => [self::CUSTOMER, -1],
			\invoicing\Invoicing::IN => [self::SUPPLIER, 1],
		] as $direction => [$third, $sign]) {

			[$eInvoicingDeposit, $eInvoicingFinal] = $this->createDepositAndFinal($direction, $this->getFinancialYear()['startDate']);

			$this->importDocument($eInvoicingDeposit, $direction);

			$hashes = [
				'acompte' => \invoicing\Invoicing::model()->whereId($eInvoicingDeposit['id'])->getValue('accountingHash'),
				'finale' => \invoicing\Invoicing::model()->whereId($eInvoicingFinal['id'])->getValue('accountingHash'),
			];

			if(
				$this->assertDiffer(NULL, $hashes['acompte'], $direction.' : l\'acompte entre à l\'engagement') === FALSE or
				$this->assertDiffer(NULL, $hashes['finale'], $direction.' : la finale entre à l\'engagement') === FALSE
			) {
				continue;
			}

			// À l'encaissement, une vente libère la TVA en attente de ce que règle la ligne : le net de la finale,
			// la TVA de l'acompte l'ayant déjà été à son règlement
			foreach([
				'acompte' => [$eInvoicingDeposit, 120.00, 20.00],
				'finale' => [$eInvoicingFinal, 240.00, 40.00],
			] as $name => [$eInvoicing, $amount, $vatReleased]) {

				$eCash = $this->settleInRegister($eInvoicing, $amount)->first();
				$fec = $this->generateCash($eCash);
				$all = $this->aggregateFec($fec);

				$this->assertEquals(
					[
						$sign * $amount,
						-$sign * $amount,
						0.0,
						0.0,
						($direction === \invoicing\Invoicing::OUT) ? $vatReleased : 0.0,
					],
					[
						$this->sumFromClass($all, $third),
						$this->sumFromClass($all, self::ACCOUNT_REGISTER),
						round($this->sumFromClass($all, (string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS) + $this->sumFromClass($all, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS), 2),
						round($this->sumFromClass($all, \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS) + $this->sumFromClass($all, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS), 2),
						$this->sumFromClass($all, \account\AccountSetting::VAT_SELL_PENDING_CLASS),
					],
					$direction.' / '.$name.' : le cahier contre le tiers, sans produit ni avance, et la TVA en attente de ce qu\'il règle'
				);

				$this->assertEquals(0.0, $this->sumFromClass($all, \account\AccountSetting::VAT_CLASS), $direction.' / '.$name.' : la TVA ne fait que passer de l\'attente à son compte');

				$this->importCash();

				$eCashImported = $this->getCashForFec($eCash['id']);

				$this->assertMatchesJournal($eCashImported, $fec);
				$this->assertLettered([$hashes[$name], $eCashImported['accountingHash']], $third, $direction.' / '.$name);

			}

		}

	}

	/**
	 * En trésorerie, l'acompte réglé au cahier et la finale rapprochée en banque : la reprise de la finale
	 * retrouve l'avance que la ligne de caisse a écrite, et non une avance vide.
	 */
	public function testDepositSettledInCashIsTakenOverByAFinalSettledInBank(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		[$eInvoicingDeposit, $eInvoicingFinal] = $this->createDepositAndFinal();

		$this->settleInRegister($eInvoicingDeposit, 120.00);

		$this->createPaymentOnInvoicing($eInvoicingFinal, 240.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 240.00, 'Règlement de la finale'));

		[$fec, ] = new FecInvoicingLib($this->getAccounts(), cInvoicing: InvoicingLib::getByIds([$eInvoicingFinal['id']]))->generate();
		$final = $this->aggregateFec($fec);

		$this->assertEquals(
			[300.00, -120.00, 20.00],
			[
				$this->sumFromClass($final, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS),
				$this->sumFromClass($final, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS),
				$this->sumFromClass($final, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS),
			],
			'la finale reprend l\'acompte passé au cahier : la charge entière, l\'avance et sa TVA à régulariser'
		);

		$this->assertEquals($this->totals($fec)['debit'], $this->totals($fec)['credit'], 'la pièce est équilibrée');

	}

	/**
	 * En trésorerie, une finale réglée en deux virements : chaque règlement écrit sa part de la charge,
	 * mais la reprise de l'acompte vaut pour la finale entière et ne s'écrit qu'avec le premier.
	 */
	public function testFinalSettledInTwoBankPaymentsTakesItsDepositOverOnce(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		[$eInvoicingDeposit, $eInvoicingFinal] = $this->createDepositAndFinal();

		$this->createPaymentOnInvoicing($eInvoicingDeposit, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Règlement de l\'acompte'));

		$ePaymentFirst = $this->createPaymentOnInvoicing($eInvoicingFinal, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Premier règlement de la finale'));
		$ePaymentSecond = $this->createPaymentOnInvoicing($eInvoicingFinal, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Second règlement de la finale'));

		$cPayment = ResumeLib::getPayments($this->getStructureAccounting(), 'invoicing', \Clock::date(), \Clock::date(), \invoicing\Invoicing::IN);

		$takeover = [];
		$fec = [];

		foreach([$ePaymentFirst, $ePaymentSecond] as $ePayment) {

			$operations = $cPayment->find(fn(\payment\Payment $e) => $e->is($ePayment))->first()['operations'];

			$takeover[] = $this->sumFromClass($this->aggregateFec($operations), \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS);
			$fec = array_merge($fec, $operations);

			$this->assertEquals($this->totals($operations)['debit'], $this->totals($operations)['credit'], 'la pièce du règlement #'.$ePayment['id'].' est équilibrée');

		}

		$this->assertEquals([-120.00, 0.0], $takeover, 'le premier règlement reprend l\'avance, le second non');

		$final = $this->aggregateFec($fec);

		$this->assertEquals(
			[300.00, 40.00, 20.00, -240.00],
			[
				$this->sumFromClass($final, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS),
				$this->sumFromClass($final, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT),
				$this->sumFromClass($final, \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS),
				$this->sumFromClass($final, \account\AccountSetting::BANK_ACCOUNT_CLASS),
			],
			'les deux règlements portent ensemble la charge entière, la TVA du net et une seule reprise de la TVA à régulariser'
		);

	}

	/**
	 * Une finale à deux taux réglée au cahier pose deux lignes de caisse, et la reprise de l'acompte ne
	 * s'écrit qu'avec la première.
	 */
	public function testFinalSettledInCashOnTwoRatesTakesItsDepositOverOnce(): void {

		if($this->requireFinancialYear() === FALSE or $this->requirePartner() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$eInvoicingDeposit = $this->createInvoicingIn(120.00, 20.0, ['profile' => \invoicing\Invoicing::DEPOSIT]);

		$this->settleInRegister($eInvoicingDeposit, 120.00);

		// 200,00 à 20 % et 100,00 à 5,5 %, soit 345,50, dont 120,00 déjà versés
		$eInvoicingFinal = $this->createInvoicingIn(345.50, 20.0, [
			'deposits' => [$eInvoicingDeposit['id']],
			'priceExcludingVat' => 300.00,
			'vat' => 45.50,
			'vatByRate' => [
				['vatRate' => 20.0, 'amount' => 200.00, 'vat' => 40.00],
				['vatRate' => 5.5, 'amount' => 100.00, 'vat' => 5.50],
			],
			'netPriceIncludingVat' => 225.50,
			'paymentAmount' => 225.50,
		]);

		$cCash = $this->settleInRegister($eInvoicingFinal, 225.50);

		if($this->assertEquals(2, $cCash->count(), 'deux taux : deux lignes de caisse') === FALSE) {
			return;
		}

		$takeover = [];

		foreach($cCash as $eCash) {

			$fecCash = $this->generateCash($eCash);

			$takeover[] = $this->sumFromClass($this->aggregateFec($fecCash), \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS);

			$this->assertEquals($this->totals($fecCash)['debit'], $this->totals($fecCash)['credit'], 'la pièce de la ligne à '.$eCash['vatRate'].' % est équilibrée');

		}

		$this->assertEquals([-120.00, 0.0], $takeover, 'la première ligne reprend l\'avance, la seconde non');

		$this->importCash();

		foreach($cCash as $eCash) {
			$this->assertMatchesJournal($this->getCashForFec($eCash['id']), $this->generateCash($eCash));
		}

	}

	/**
	 * Une facture d'acompte reçue de 120,00 (100,00 et 20,00 de TVA), et sa finale de 360,00 qui la reprend :
	 * la finale porte son montant plein, son net de 240,00 restant à régler. Datées du jour sauf mention.
	 */
	private function createDepositAndFinal(string $direction = \invoicing\Invoicing::IN, string $date = ''): array {

		$properties = ($date === '') ? [] : ['date' => $date];

		$eInvoicingDeposit = $this->createInvoicingDirected($direction, 120.00, $properties + ['profile' => \invoicing\Invoicing::DEPOSIT]);

		$eInvoicingFinal = $this->createInvoicingDirected($direction, 360.00, $properties + [
			'deposits' => [$eInvoicingDeposit['id']],
			'netPriceIncludingVat' => 240.00,
			'paymentAmount' => 240.00,
		]);

		return [$eInvoicingDeposit, $eInvoicingFinal];

	}

	/** Une facture électronique à 20 %, reçue, ou émise vers le tiers du décor avec ses lignes au compte de vente. */
	private function createInvoicingDirected(string $direction, float $amountIncludingVat, array $properties): \invoicing\Invoicing {

		if($direction === \invoicing\Invoicing::IN) {
			return $this->createInvoicingIn($amountIncludingVat, 20.0, $properties);
		}

		$eInvoicing = $this->createInvoicingIn($amountIncludingVat, 20.0, $properties + [
			'direction' => \invoicing\Invoicing::OUT,
			'seller' => new \thirdParty\ThirdParty(),
			'buyer' => $this->getThirdParty(),
		]);

		// Sans LineLib::update() : le décor partagé ne sait poser que le compte d'achat, et rien d'autre
		// que ce cas ne lit les lignes de cette facture
		\invoicing\Line::model()
			->whereInvoicing($eInvoicing)
			->update(['accountNumber' => self::ACCOUNT_SALE]);

		return $eInvoicing;

	}

	/** Le document daté d'un mois échu de l'exercice, à l'engagement, quand le règlement est du jour. */
	private function requireEnteredDocument(): bool {

		if(
			$this->requireFinancialYear() === FALSE
			or $this->requirePartner() === FALSE
			or substr($this->getFinancialYear()['startDate'], 0, 7) === substr(\Clock::date(), 0, 7)
		) {
			return FALSE;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::ACCRUAL);

		return TRUE;

	}

	/** L'import à l'engagement du premier mois de l'exercice, et l'empreinte qu'il laisse à la facture. */
	private function importDocument(\invoicing\Invoicing $eInvoicing, string $direction): ?string {

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'invoicing', substr($this->getFinancialYear()['startDate'], 0, 7).'-01', $this->getRegister(), $direction);

		return \invoicing\Invoicing::model()
			->whereId($eInvoicing['id'])
			->getValue('accountingHash');

	}

	/** Les lignes d'un compte de tiers dans ces groupes d'écritures portent toutes la même lettre. */
	private function assertLettered(array $hashes, string $class, string $label): void {

		$cOperation = \journal\Operation::model()
			->select(['id', 'lettering'])
			->whereHash('IN', $hashes)
			->whereAccountLabel('LIKE', $class.'%')
			->getCollection();

		$letterings = array_values(array_unique($cOperation->getColumn('lettering')));

		$this->assertEquals(2, $cOperation->count(), $label.' : deux lignes de tiers, celle de la facture et celle de la caisse');
		$this->assertTrue(count($letterings) === 1 and $letterings[0] !== NULL, $label.' : lettrées ensemble');

	}

	/** Pourquoi l'écran du mois écarte une ligne de caisse de l'import, ou NULL s'il la propose. */
	private function getScreenIgnoredReason(\cash\Cash $eCash): ?string {

		$cCash = ResumeLib::getCash($this->getStructureAccounting(), $this->getRegister(), substr($eCash['date'], 0, 7).'-01', TRUE);

		return ImportLib::getIgnoredReason($cCash[$eCash['id']]);

	}

	/**
	 * Une facture reçue à 20 % dont chaque ligne porte son compte et son TTC ; un compte NULL donne une
	 * ligne que rien ne permet de comptabiliser.
	 */
	private function createInvoicingInWithLines(array $lines, array $properties = []): \invoicing\Invoicing {

		$eInvoicing = $this->createInvoicingIn(round(array_sum(array_column($lines, 1)), 2), 20.0, $properties);

		// Sans LineLib::delete() : les lignes du décor partagé sont remplacées, rien d'autre n'en dépend
		\invoicing\Line::model()->whereInvoicing($eInvoicing)->delete();

		foreach($lines as $position => [$accountNumber, $lineIncludingVat]) {

			\invoicing\LineLib::createIgnore(new \invoicing\Line([
				'invoicing' => $eInvoicing,
				'identifier' => (string)($position + 1),
				'name' => 'Ligne du compte '.$accountNumber,
				'description' => '',
				'netPriceExcludingVat' => round($lineIncludingVat / 1.2, 2),
				'netPriceIncludingVat' => $lineIncludingVat,
				'vatRate' => 20.0,
				'accountNumber' => $accountNumber,
			]));

		}

		return $eInvoicing;

	}

	/**
	 * La ligne relue par l'export lui-même : le décor partagé recopie sa sélection d'avant ce lot, qui ne
	 * chargeait de la facture électronique que son identifiant.
	 */
	protected function getCashForFec(int $id): \cash\Cash {

		$date = \cash\Cash::model()
			->whereId($id)
			->getValue('date');

		return CashLib::getForAccountingCheck($this->eStructure, new \Search(['from' => $date, 'to' => $date]), FALSE)[$id];

	}

	private function getTenues(string $accountingMode): array {

		return match($accountingMode) {
			\financialYear\FinancialYear::ACCOUNTING => [\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL],
			\financialYear\FinancialYear::CASH_RECEIPTS => [\financialYear\FinancialYear::CASH],
		};

	}

	/** Une facture électronique émise depuis une facture de vente de 120,00 à un taux, datée du jour sauf mention. */
	private function createInvoicingOut(float $vatRate, ?string $date = NULL): \invoicing\Invoicing {

		$eInvoice = $this->createInvoice($this->createSaleWithItems([[120.00, $vatRate]], withPayment: FALSE));

		if($date !== NULL) {

			// Sans build() : la date d'une facture est posée à sa génération, le décor la recule dans un mois échu
			$eInvoice['date'] = $date;
			\selling\Invoice::model()->select(['date'])->update($eInvoice);

		}

		$eInvoicing = $this->createInvoicing($eInvoice);

		// Sans build() : l'acheteur est posé par la synchronisation, pas par un formulaire, et le décor
		// partagé n'en donne pas à une facture émise, alors que le cahier nomme sa ligne d'après lui
		$eInvoicing['buyer'] = $this->getThirdParty();
		\invoicing\Invoicing::model()->select(['buyer'])->update($eInvoicing);

		return $eInvoicing;

	}

	/** Ce que les comptes de tiers portent, clients, fournisseurs et fournisseurs d'immobilisations. */
	private function sumThirdParties(array $aggregated): float {

		return round(
			$this->sumFromClass($aggregated, \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS)
			+ $this->sumFromClass($aggregated, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS)
			+ $this->sumFromClass($aggregated, \account\AccountSetting::THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS),
			2
		);

	}

	/**
	 * Le règlement en espèces d'une facture électronique, mis au cahier par le geste du produit
	 * (`SuggestionLib::import()`), puis validé : les lignes de caisse du règlement, une par taux, telles
	 * que l'export les lit.
	 */
	private function settleInRegister(\invoicing\Invoicing $eInvoicing, float $amount): \Collection {

		$eRegister = \cash\RegisterLib::getById($this->getRegister()['id']);

		$ePayment = $this->createPaymentOnInvoicing($eInvoicing, $amount, new \bank\Cashflow(), [
			'method' => $this->getMethod(),
			'methodName' => $this->getMethod()['name'],
		]);

		$this->setAdminOnline();

		\cash\SuggestionLib::import($eRegister, \cash\Cash::INVOICING, $ePayment['id']);
		\cash\CashLib::validateUntilDate($eRegister, \Clock::date());

		$cCash = new \Collection();

		foreach(\cash\Cash::model()->wherePayment($ePayment)->getColumn('id') as $id) {
			$cCash[] = $this->getCashForFec($id);
		}

		return $cCash;

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans build() : le décor pose un booléen déjà typé, il n'y a ni saisie ni borne à valider
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
