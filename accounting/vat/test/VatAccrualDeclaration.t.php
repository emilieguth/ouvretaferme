<?php
namespace vat;

/**
 * La déclaration de TVA d'une comptabilité d'engagement exigible sur les encaissements (bout 28 de
 * l'étude, lot 4, décision D14).
 *
 * À l'engagement, la facture entre à sa date et sa TVA attend au 44588 ou au 44589 ; le règlement la
 * bascule au 44571 ou au 44566, dans une pièce qui ne porte ni le produit ni la charge. La déclaration
 * doit dire la même chose que la même activité tenue en trésorerie : rien à la date de la facture,
 * la base et la taxe à la date du règlement. Elle lit donc la bascule (`VatLib::getPendingFlipOperations()`),
 * reconnue à la ligne de compte d'attente de la même pièce, écarte du chiffre d'affaires le produit
 * dont la TVA attend (`VatLib::getTurnoverOperations()`), et reconstitue la base des ventes en divisant
 * la taxe basculée par son taux (D14, option A).
 *
 * La structure de référence porte ses propres écritures dans les mois lus : tout se mesure en écart,
 * avant et après le scénario, sur le contrôle de la période, la CA3 et la CA12.
 *
 * Le décor est celui de la précomptabilité : les pièces naissent par l'import, comme en production,
 * et non par des écritures posées à la main. Celles-ci ne servent qu'aux cas que l'import ne produit
 * pas : la ligne de TVA saisie seule, la bascule saisie sans taux, la cession dont la TVA attend.
 *
 * Lancement : dev/test package=vat file=VatAccrualDeclaration
 */
class VatAccrualDeclarationTest extends \preaccounting\FecFixtureTest {

	private const ITEMS_VAT = [[120.00, 20.0]];
	private const ITEMS_TWO_RATES = [[105.50, 5.5], [120.00, 20.0]];

	/** La même facture, tenue en trésorerie puis à l'engagement : les deux déclarations sont identiques, case par case. */
	public function testSameDeclarationInBothTenues(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$cases = [
			'un taux, réglée' => [self::ITEMS_VAT, 120.00, TRUE, ['sales.20.amount' => 100.00, 'sales.20.tax' => 20.00, 'taxes.44571.20' => 20.00]],
			// La trésorerie écrit la facture entière au premier règlement, l'engagement bascule la
			// part réglée : les deux tenues ne se comparent pas sur un règlement partiel
			'un taux, réglée à moitié' => [self::ITEMS_VAT, 60.00, FALSE, ['sales.20.amount' => 50.00, 'sales.20.tax' => 10.00, 'taxes.44571.20' => 10.00]],
			'deux taux, réglée' => [self::ITEMS_TWO_RATES, 225.50, TRUE, [
				'sales.5.5.amount' => 100.00, 'sales.5.5.tax' => 5.50, 'taxes.44571.5.5' => 5.50,
				'sales.20.amount' => 100.00, 'sales.20.tax' => 20.00, 'taxes.44571.20' => 20.00,
			]],
		];

		foreach($cases as $label => [$items, $paid, $isSameInBothTenues, $expected]) {

			$deltas = [];

			foreach([\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL] as $accountingType) {

				$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
				$this->setAccountingType($accountingType);

				$this->flushImports();
		$before = $this->measureBothMonths();

				$this->createInvoiceReconciled($items, $paid);
				$this->import('invoice', $this->getDocumentMonth());
				$this->import('invoice', $this->getPaymentMonth());

				$deltas[$accountingType] = $this->deltaBothMonths($before, $this->measureBothMonths());

			}

			$accrual = $deltas[\financialYear\FinancialYear::ACCRUAL];

			$this->assertEquals([], $accrual['document']['check'], $label.' : rien à déclarer à la date de la facture');
			$this->assertEquals($this->sorted($expected), $accrual['payment']['check'], $label.' : la base et la taxe à la date du règlement');

			if($isSameInBothTenues) {
				$this->assertEquals($deltas[\financialYear\FinancialYear::CASH], $accrual, $label.' : contrôle, CA3 et CA12 identiques dans les deux tenues, sur les deux mois');
			}

			$this->assertDiffer([], $accrual['payment']['ca3'], $label.' : la CA3 du mois du règlement bouge');
			$this->assertDiffer([], $accrual['payment']['ca12'], $label.' : la CA12 aussi');

		}

	}

	/** Les quatre régimes : la TVA collectée se déclare au règlement partout où il y en a, et nulle part sinon. */
	public function testCollectedAtSettlementAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);

			$this->flushImports();
		$before = $this->measureBothMonths();

			$this->createInvoiceReconciled($hasVat ? self::ITEMS_VAT : [[120.00, 0.0]], 120.00);
			$this->import('invoice', $this->getDocumentMonth());
			$this->import('invoice', $this->getPaymentMonth());

			$delta = $this->deltaBothMonths($before, $this->measureBothMonths());

			$this->assertEquals([], $this->taxesOf($delta['document']['check']), $label.' : aucune taxe à la date de la facture');

			if($hasVat) {
				$this->assertEquals(['taxes.44571.20' => 20.00], $this->taxesOf($delta['payment']['check']), $label.' : la taxe à la date du règlement');
				$this->assertEquals(100.00, $delta['payment']['check']['sales.20.amount'] ?? NULL, $label.' : et sa base');
			} else {
				$this->assertEquals([], $this->taxesOf($delta['payment']['check']), $label.' : aucune taxe au règlement non plus');
			}

		});

	}

	/**
	 * D14, option A : la base vaut la taxe basculée divisée par le taux. Sur 1 200,00 € TTC à 5,5 %, la
	 * taxe est exacte à 62,56 et la base sort à 1 137,45 quand le hors taxe de la facture est 1 137,44 :
	 * un centime, sur une déclaration qui se dépose à l'euro.
	 */
	public function testBaseIsTheFlippedTaxDividedByItsRate(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->flushImports();
		$before = $this->measureBothMonths();

		$this->createInvoiceReconciled([[1200.00, 5.5]], 1200.00);
		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$delta = $this->deltaBothMonths($before, $this->measureBothMonths());

		$this->assertEquals(62.56, $delta['payment']['check']['taxes.44571.5.5'] ?? NULL, 'D14 : la taxe est celle de la bascule, au centime');

		// La division porte sur la taxe du mois entier à ce taux, écritures de la structure de
		// référence comprises : l'écart mesuré peut prendre le centime d'arrondi de l'agrégat
		$base = $delta['payment']['check']['sales.5.5.amount'] ?? 0.0;
		$this->assertEquals(TRUE, abs($base - 1137.45) < 0.015, 'D14 : la base est la taxe divisée par le taux, reçu '.$base);

	}

	/** Un avoir remboursé reprend la base et la taxe à la date du remboursement. */
	public function testRefundedCreditNoteTakesBack(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->flushImports();
		$before = $this->measureBothMonths();

		$eInvoice = $this->createInvoice($this->createSaleWithItems([[-120.00, 20.0]], withPayment: FALSE));
		// Hors build() : la date d'une facture ne se modifie plus après sa création, et `Invoice::date.past` refuse de la
		// placer avant la dernière facture de la structure ; le cas l'antidate pour séparer facture et règlement.
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		$this->createPayment($eInvoice, -120.00, $this->getMethodTransfer());

		$ePayment = \payment\PaymentTransactionLib::getAll($eInvoice, \payment\Payment::getSelection() + ['invoice' => \selling\Invoice::getSelection()])->first();

		\bank\ReconciliationLib::create(new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Remboursement du décor de TVA'),
			'source' => \bank\Reconciliation::INVOICE,
			'payment' => $ePayment,
			'invoice' => \selling\InvoiceLib::getById($eInvoice['id']),
			'amount' => -120.00,
		]));

		$this->import('invoice', $this->getDocumentMonth());
		$this->import('invoice', $this->getPaymentMonth());

		$delta = $this->deltaBothMonths($before, $this->measureBothMonths());

		$this->assertEquals([], $delta['document']['check'], 'avoir : rien à la date de l\'avoir');
		$this->assertEquals($this->sorted(['sales.20.amount' => -100.00, 'sales.20.tax' => -20.00, 'taxes.44571.20' => -20.00]), $delta['payment']['check'], 'avoir : la base et la taxe reprises au remboursement');

	}

	/** Une facture importée puis réglée en caisse : la bascule de la pièce de caisse se déclare de la même façon. */
	public function testCashSettlement(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->flushImports();
		$before = $this->measureBothMonths();

		$eInvoice = $this->createInvoice($this->createSaleWithItems(self::ITEMS_VAT, withPayment: FALSE));
		// Hors build() : la date d'une facture ne se modifie plus après sa création, et `Invoice::date.past` refuse de la
		// placer avant la dernière facture de la structure ; le cas l'antidate pour séparer facture et règlement.
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->getFinancialYear()['startDate']]);

		$this->import('invoice', $this->getDocumentMonth());

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);
		$this->createCashSelling($eInvoice, $this->createPayment($eInvoice, 120.00), 120.00, 20.0);
		$this->importCash();

		$delta = $this->deltaBothMonths($before, $this->measureBothMonths());

		$this->assertEquals([], $delta['document']['check'], 'caisse : rien à la date de la facture');
		$this->assertEquals($this->sorted(['sales.20.amount' => 100.00, 'sales.20.tax' => 20.00, 'taxes.44571.20' => 20.00]), $delta['payment']['check'], 'caisse : la base et la taxe à la date de l\'encaissement');

	}

	/**
	 * Côté achats, la TVA déductible se déclare quand la facture reçue la dit exigible (D15) : au paiement
	 * sous un code à l'encaissement, à la facture pour un bien sans mention. Aucune base à reconstituer.
	 */
	public function testPurchaseDeductedWhenTheInvoiceSaysSo(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->flushImports();

		foreach([
			'achat au code 432' => [self::VAT_DUE_ON_PAYMENT, 'payment', 'document'],
			'achat d\'un bien sans mention' => [[], 'document', 'payment'],
		] as $label => [$properties, $monthDeducted, $monthEmpty]) {

			$before = $this->measureBothMonths();

			$eInvoicing = $this->createInvoicingIn(120.00, 20.0, $properties + ['date' => $this->getFinancialYear()['startDate']]);
			$this->createPaymentOnInvoicing($eInvoicing, 120.00, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor de TVA'));

			$this->import('invoicing', $this->getDocumentMonth(), \invoicing\Invoicing::IN);
			$this->import('invoicing', $this->getPaymentMonth(), \invoicing\Invoicing::IN);

			$this->assertDiffer(NULL, \invoicing\InvoicingLib::getById($eInvoicing['id'])['accountingHash'], $label.' : la facture reçue est importée');

			$delta = $this->deltaBothMonths($before, $this->measureBothMonths());

			$this->assertEquals([], $delta[$monthEmpty]['check'], $label.' : rien au mois '.($monthEmpty === 'document' ? 'de la facture' : 'du paiement'));
			$this->assertEquals(['taxes.44566.20' => 20.00], $delta[$monthDeducted]['check'], $label.' : la TVA déductible au mois '.($monthDeducted === 'document' ? 'de la facture' : 'du paiement').', et aucune base de vente');

		}

	}

	/** Exigible sur les débits, rien n'attend : la base et la taxe se déclarent à la date de la facture, comme avant. */
	public function testVatOnDebitsDeclaredAtTheInvoice(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		try {

			$this->flushImports();
		$before = $this->measureBothMonths();

			$this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);
			$this->import('invoice', $this->getDocumentMonth());
			$this->import('invoice', $this->getPaymentMonth());

			$delta = $this->deltaBothMonths($before, $this->measureBothMonths());

			$this->assertEquals($this->sorted(['sales.20.amount' => 100.00, 'sales.20.tax' => 20.00, 'taxes.44571.20' => 20.00]), $delta['document']['check'], 'débits : tout à la date de la facture');
			$this->assertEquals([], $delta['payment']['check'], 'débits : rien au règlement');

		} finally {
			$this->setVatChargeability(\structure\Configuration::CASH);
		}

	}

	/**
	 * Le produit d'un document dont la TVA attend garde une règle de TVA taxée : sans elle il se lirait
	 * hors champ au journal, alors que sa TVA est seulement différée.
	 */
	public function testPendingProductKeepsATaxedRule(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoice] = $this->createInvoiceReconciled(self::ITEMS_VAT, 120.00);
		$this->import('invoice', $this->getDocumentMonth());

		$eOperationProduct = \journal\Operation::model()
			->select(['vatRule', 'vatRate', 'vatAccountNumber'])
			->whereHash(\selling\InvoiceLib::getById($eInvoice['id'])['accountingHash'])
			->whereAccountLabel('LIKE', self::ACCOUNT_SALE.'%')
			->get();

		$this->assertEquals(\journal\Operation::VAT_STD_COLLECTED, $eOperationProduct['vatRule'], 'produit en attente : règle de TVA collectée, pas hors champ');
		$this->assertEquals(\account\AccountSetting::VAT_SELL_PENDING_CLASS, $eOperationProduct['vatAccountNumber'], 'produit en attente : il nomme le compte d\'attente');

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, self::VAT_DUE_ON_PAYMENT + ['date' => $this->getFinancialYear()['startDate']]);
		$this->import('invoicing', $this->getDocumentMonth(), \invoicing\Invoicing::IN);

		$eOperationCharge = \journal\Operation::model()
			->select(['vatRule', 'vatAccountNumber'])
			->whereHash(\invoicing\InvoicingLib::getById($eInvoicing['id'])['accountingHash'])
			->whereAccountLabel('LIKE', self::ACCOUNT_PURCHASE.'%')
			->get();

		$this->assertEquals(\journal\Operation::VAT_STD_DEDUCTIBLE, $eOperationCharge['vatRule'], 'charge en attente : règle de TVA déductible, pas hors champ');
		$this->assertEquals(\account\AccountSetting::VAT_BUY_PENDING_CLASS, $eOperationCharge['vatAccountNumber'], 'charge en attente : elle nomme le compte d\'attente');

	}

	/**
	 * Une ligne de TVA déductible saisie seule, avec son taux et sans écriture liée, reste hors de la
	 * déclaration comme avant ce bout : six lignes du parc sont dans ce cas (trois
	 * structures), et la bascule ne se reconnaît pas à « sans lien avec un taux ». La même ligne devient une
	 * bascule dès que sa pièce porte le compte d'attente, ce qui prouve que le critère sait trouver.
	 */
	public function testLoneVatLineStaysOut(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$before = $this->measureBothMonths();

		$hash = $this->insertLines([
			[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, 81.26, \journal\Operation::DEBIT, \journal\Operation::VAT_STD_DEDUCTIBLE, 20.0, NULL],
			[\account\AccountSetting::BANK_ACCOUNT_CLASS, 81.26, \journal\Operation::CREDIT, NULL, 0.0, NULL],
		]);

		$delta = $this->deltaBothMonths($before, $this->measureBothMonths());

		$this->assertEquals([], $delta['payment']['check'], 'ligne seule : hors du contrôle');
		$this->assertEquals([], $delta['payment']['ca3'], 'ligne seule : hors de la CA3');
		$this->assertEquals([], $delta['payment']['ca12'], 'ligne seule : hors de la CA12');

		$this->insertLines([
			[\account\AccountSetting::VAT_BUY_PENDING_CLASS, 81.26, \journal\Operation::CREDIT, \journal\Operation::VAT_HC, 0.0, NULL],
		], $hash);

		$delta = $this->deltaBothMonths($before, $this->measureBothMonths());

		$this->assertEquals(['taxes.44566.20' => 81.26], $delta['payment']['check'], 'ligne seule : la même, avec le compte d\'attente dans sa pièce, est une bascule');

	}

	/** Une bascule saisie à la main sans son taux : la taxe compte, la base ne se calcule pas, et rien ne se divise par zéro. */
	public function testHandWrittenFlipWithoutRate(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$before = $this->measureBothMonths();

		$this->insertLines([
			[\account\AccountSetting::VAT_SELL_PENDING_CLASS, 20.00, \journal\Operation::DEBIT, \journal\Operation::VAT_HC, 0.0, NULL],
			[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, 20.00, \journal\Operation::CREDIT, \journal\Operation::VAT_STD_COLLECTED, 0.0, NULL],
		]);

		$delta = $this->deltaBothMonths($before, $this->measureBothMonths());

		$this->assertEquals(20.00, array_sum($this->taxesOf($delta['payment']['check'])), 'bascule sans taux : la taxe est déclarée');
		$this->assertEquals([], array_diff_key($delta['payment']['check'], $this->taxesOf($delta['payment']['check'])), 'bascule sans taux : aucune base');

	}

	/**
	 * Une cession dont la TVA attend sort du chiffre d'affaires et, du même geste, de la base des
	 * cessions que les formulaires en retranchent : sans cela la ligne du taux partirait en négatif.
	 */
	public function testPendingAssetDisposalLeavesBothReadings(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$search = $this->getPeriodSearch($this->getPaymentMonth());
		$eStructure = $this->getStructureAccounting();

		$disposalBefore = array_sum(RawLib::assetDisposal($search, $eStructure, 2));
		$before = $this->measureBothMonths();

		$this->insertLines([
			[\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, 1000.00, \journal\Operation::CREDIT, \journal\Operation::VAT_STD_COLLECTED, 20.0, \account\AccountSetting::VAT_SELL_PENDING_CLASS],
		]);

		$this->assertEquals($disposalBefore, array_sum(RawLib::assetDisposal($this->getPeriodSearch($this->getPaymentMonth()), $eStructure, 2)), 'cession en attente : hors de la base des cessions');
		$this->assertEquals([], $this->deltaBothMonths($before, $this->measureBothMonths())['payment']['check'], 'cession en attente : hors du chiffre d\'affaires');

		$this->insertLines([
			[\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, 1000.00, \journal\Operation::CREDIT, \journal\Operation::VAT_STD_COLLECTED, 20.0, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT],
		]);

		$this->assertEquals(round($disposalBefore + 1000.00, 2), round(array_sum(RawLib::assetDisposal($this->getPeriodSearch($this->getPaymentMonth()), $eStructure, 2)), 2), 'cession exigible : le contrôle sait trouver');

	}

	/** Des écritures du jour posées sous une même empreinte, que l'import ne sait pas produire : [compte, montant, sens, règle, taux, compte de TVA]. */
	private function insertLines(array $lines, ?string $hash = NULL): string {

		$hash ??= \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		$eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		foreach($lines as [$class, $amount, $type, $vatRule, $vatRate, $vatAccountNumber]) {

			$eOperation = new \journal\Operation([
				'financialYear' => $this->getFinancialYear(),
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'date' => \Clock::date(),
				'description' => 'Écriture du décor de TVA',
				'document' => 'DECOR-TVA',
				'documentDate' => \Clock::date(),
				'amount' => $amount,
				'type' => $type,
				'vatRate' => $vatRate,
				'vatRule' => $vatRule,
				'vatAccountNumber' => $vatAccountNumber,
				'operation' => new \journal\Operation(),
				'hash' => $hash,
				'createdBy' => $eUser,
			]);

			// Hors build() : seule la saisie (`OperationLib::prepareOperations()`, formulaire indexé et structure connectée) construit `vatRule`,
			// que `createFromValues()` ne construit pas, quand le cas pose la règle qu'il mesure. La transaction de la méthode emporte la ligne.
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		return $hash;

	}

	/**
	 * L'import d'un mois emporte tout ce que la structure de référence a d'importable ce mois-là, et
	 * ce qui est importable dépend du régime : chaque scénario importe donc les deux mois une première
	 * fois, son régime posé, avant sa mesure de départ. L'écart ne porte alors que le scénario.
	 */
	private function flushImports(): void {

		foreach([$this->getDocumentMonth(), $this->getPaymentMonth()] as $month) {
			$this->import('invoice', $month);
			$this->import('invoicing', $month, \invoicing\Invoicing::IN);
		}

		$this->importCash();

	}

	/** Le contrôle, la CA3 et la CA12 du mois du document et du mois du règlement. */
	private function measureBothMonths(): array {

		return [
			'document' => $this->measure($this->getDocumentMonth()),
			'payment' => $this->measure($this->getPaymentMonth()),
		];

	}

	private function measure(string $month): array {

		$eStructure = $this->getStructureAccounting();
		$context = VatLib::getContext($eStructure, $this->getFinancialYear(), $this->getPeriodSearch($month), 2);

		$check = [];

		foreach($context['sales'] as $key => $sale) {
			$check['sales.'.$key.'.amount'] = $sale['amount'];
			$check['sales.'.$key.'.tax'] = $sale['tax'];
		}

		foreach($context['taxes'] as $account => $byRate) {
			foreach($byRate as $key => $tax) {
				$check['taxes.'.$account.'.'.$key] = $tax['amount'];
			}
		}

		return [
			'check' => $check,
			'ca3' => Ca3_2026Lib::getCollected($context, 2),
			'ca12' => Ca12_2025Lib::getCollected($context, 2),
		];

	}

	private function getPeriodSearch(string $month): \Search {

		return VatLib::getSearchForPeriod($month, date('Y-m-t', strtotime($month)));

	}

	private function deltaBothMonths(array $before, array $after): array {

		$delta = [];

		foreach($after as $month => $readings) {
			foreach($readings as $reading => $values) {
				$delta[$month][$reading] = $this->delta($before[$month][$reading], $values);
			}
		}

		return $delta;

	}

	/** Ce qui a bougé entre deux lectures, au centime, trié par clé. */
	private function delta(array $before, array $after): array {

		$delta = [];

		foreach($after as $key => $value) {

			if(is_numeric($value) === FALSE) {
				continue;
			}

			$moved = round($value - ($before[$key] ?? 0), 2);

			if($moved !== 0.0) {
				$delta[$key] = $moved;
			}

		}

		return $this->sorted($delta);

	}

	private function sorted(array $values): array {

		ksort($values);

		return $values;

	}

	private function taxesOf(array $check): array {

		return array_filter($check, fn(string $key) => str_starts_with($key, 'taxes.'), ARRAY_FILTER_USE_KEY);

	}

	/** Le mois du document : le premier de l'exercice, échu par construction. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du mouvement bancaire : celui du jour. */
	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	private function import(string $type, string $from, string $direction = \invoicing\Invoicing::OUT): bool {

		$this->setAdminOnline();

		return \preaccounting\ImportLib::do($this->getStructureAccounting(), $type, $from, $this->getRegister(), $direction);

	}

}
