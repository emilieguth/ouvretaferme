<?php
namespace preaccounting;

/**
 * La TVA déductible d'une facture électronique reçue à l'engagement (bout 29 de l'étude, lot 4, D15).
 *
 * Le droit à déduction naît quand la TVA devient exigible chez le fournisseur : c'est donc l'émetteur
 * de la facture qui décide, et non l'exigibilité que la structure a choisie pour ses propres ventes.
 * La facture le dit par son code d'exigibilité (BT-8), ou par une date d'exigibilité (BT-7) :
 * - 432 (UBL) ou 72 (CII), à l'encaissement : la TVA attend au 44589 et bascule au paiement ;
 * - 3, 5, 35 ou 29, d'après les débits : la TVA est déductible dès la facture ;
 * - une date d'exigibilité : déductible dès la facture, la date n'étant pas celle du paiement.
 * Sans mention, la nature du compte de chaque ligne décide : une prestation attend son paiement (la
 * règle de droit commun des services), un bien ou une immobilisation se déduit à la facture.
 *
 * La décision se prend compte par compte, et deux fois : dans la pièce du document, qui choisit le
 * compte de TVA, et dans celle du règlement, qui ne bascule que ce qui attendait. Les deux doivent
 * s'accorder, sinon un 44589 jamais alimenté serait soldé, ou l'inverse.
 *
 * Chaque cas choisit le compte qui dirait le contraire du code, pour prouver que le code prime.
 *
 * Lancement : dev/test package=preaccounting file=PurchaseVatDue
 */
class PurchaseVatDueTest extends FecFixtureTest {

	private const ACCOUNT_SERVICE = '615';
	private const ACCOUNT_FEE = '6226';
	private const ACCOUNT_ASSET = '2154';
	private const ACCOUNT_ASSET_VAT = '44562';
	private const ACCOUNT_ANIMALS = '604';
	private const ACCOUNT_AGRICULTURAL_WORK = '6051';

	private const PENDING = \account\AccountSetting::VAT_BUY_PENDING_CLASS;
	private const DEDUCTIBLE = \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT;

	/**
	 * Les codes du BT-8 écrits en clair, et non lus dans `PdpSetting` : une boucle sur la constante du
	 * produit raccourcirait avec elle, et un code oublié passerait inaperçu.
	 */
	private const CODES_PAYMENT = ['432', '72'];
	private const CODES_DEBIT = ['3', '5', '35', '29'];

	private const SILENT = ['pdpStatus' => \invoicing\InvoicingSetting::STATUS_SENT];

	/** Un code à l'encaissement fait attendre la TVA d'un bien, qui sans lui se déduirait à la facture. */
	public function testPaymentCodeMakesGoodsWait(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		foreach(self::CODES_PAYMENT as $code) {

			[$document, $payment] = $this->generatePieces([[self::ACCOUNT_PURCHASE, 120.00]], 120.00, ['vatDueDateCode' => $code]);

			$this->assertEquals([20.00, 0.0], [$this->sumFromClass($document, self::PENDING), $this->sumFromClass($document, self::DEDUCTIBLE)], 'code '.$code.' : la TVA du bien attend au 44589 dans la pièce de la facture');
			$this->assertEquals([-20.00, 20.00], [$this->sumFromClass($payment, self::PENDING), $this->sumFromClass($payment, self::DEDUCTIBLE)], 'code '.$code.' : et bascule au 44566 dans la pièce du règlement');

		}

	}

	/** Un code d'après les débits rend déductible à la facture la TVA d'une prestation, qui sans lui attendrait. */
	public function testDebitCodeMakesServicesDeductibleAtInvoice(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		foreach(self::CODES_DEBIT as $code) {

			[$document, $payment] = $this->generatePieces([[self::ACCOUNT_SERVICE, 120.00]], 120.00, ['vatDueDateCode' => $code]);

			$this->assertEquals([0.0, 20.00], [$this->sumFromClass($document, self::PENDING), $this->sumFromClass($document, self::DEDUCTIBLE)], 'code '.$code.' : la TVA de la prestation est déductible dès la facture');
			$this->assertEquals(0.0, $this->sumFromClass($payment, (string)\account\AccountSetting::VAT_CLASS), 'code '.$code.' : aucune ligne de TVA dans la pièce du règlement');

		}

	}

	/** Une date d'exigibilité (BT-7) exclut le code : la TVA n'est pas suspendue au paiement. */
	public function testVatPointDateIsNotThePayment(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$document, $payment] = $this->generatePieces([[self::ACCOUNT_SERVICE, 120.00]], 120.00, ['vatDueDate' => $this->getFinancialYear()['startDate']]);

		$this->assertEquals([0.0, 20.00], [$this->sumFromClass($document, self::PENDING), $this->sumFromClass($document, self::DEDUCTIBLE)], 'date d\'exigibilité : la TVA de la prestation est déductible dès la facture');
		$this->assertEquals(0.0, $this->sumFromClass($payment, (string)\account\AccountSetting::VAT_CLASS), 'date d\'exigibilité : aucune bascule au règlement');

		$eInvoicing = new \invoicing\Invoicing(['vatDueDateCode' => '999', 'vatDueDate' => NULL]);
		$this->assertEquals(NULL, $eInvoicing->isVatDueOnPayment(), 'un code inconnu ne dit rien : la nature du compte décidera');

		$eInvoicing = new \invoicing\Invoicing(['vatDueDateCode' => NULL, 'vatDueDate' => NULL]);
		$this->assertEquals(NULL, $eInvoicing->isVatDueOnPayment(), 'ni code ni date : la facture ne dit rien');

		// La colonne rend une chaîne quoi que la plateforme ait envoyé : un code reçu en entier se relit
		// reconnu, là où la lecture du JSON brut le laissait passer pour une absence de mention.
		[$eInvoicingStored] = $this->createPurchase([[self::ACCOUNT_PURCHASE, 120.00]], NULL, ['vatDueDateCode' => 432]);
		$eInvoicingRead = \invoicing\Invoicing::model()
			->select(['vatDueDateCode', 'vatDueDate'])
			->whereId($eInvoicingStored['id'])
			->get();
		$this->assertEquals('432', $eInvoicingRead['vatDueDateCode'], 'un code écrit en entier se relit en chaîne');
		$this->assertEquals(TRUE, $eInvoicingRead->isVatDueOnPayment(), 'et il est reconnu à l\'encaissement');

	}

	/** Sans mention sur la facture, la nature du compte décide, au plan agricole de la structure hôte. */
	public function testWithoutCodeTheAccountDecides(): void {

		if(
			$this->requireFinancialYear() === FALSE or
			$this->assertEquals(\financialYear\FinancialYear::AGRICULTURAL, $this->getFinancialYear()['plan'], 'l\'exercice du décor est au plan agricole') === FALSE
		) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		foreach([
			'prestation 615' => [self::ACCOUNT_SERVICE, TRUE],
			'honoraires 6226' => [self::ACCOUNT_FEE, TRUE],
			'travaux agricoles 6051' => [self::ACCOUNT_AGRICULTURAL_WORK, TRUE],
			'marchandises 607' => [self::ACCOUNT_PURCHASE, FALSE],
			'animaux 604' => [self::ACCOUNT_ANIMALS, FALSE],
		] as $label => [$account, $isPending]) {

			[$document, $payment] = $this->generatePieces([[$account, 120.00]], 120.00);

			if($isPending) {
				$this->assertEquals([20.00, 0.0, -20.00, 20.00], [$this->sumFromClass($document, self::PENDING), $this->sumFromClass($document, self::DEDUCTIBLE), $this->sumFromClass($payment, self::PENDING), $this->sumFromClass($payment, self::DEDUCTIBLE)], $label.' : la TVA attend le paiement, puis bascule');
			} else {
				$this->assertEquals([0.0, 20.00, 0.0], [$this->sumFromClass($document, self::PENDING), $this->sumFromClass($document, self::DEDUCTIBLE), $this->sumFromClass($payment, (string)\account\AccountSetting::VAT_CLASS)], $label.' : la TVA est déductible à la facture, sans bascule');
			}

		}

	}

	/** Une immobilisation se déduit à la facture sur son propre compte de TVA, et l'y rejoint au paiement quand la facture la fait attendre. */
	public function testAssetKeepsItsOwnVatAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$document, $payment] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00]], 1200.00);

		$this->assertEquals([200.00, 0.0], [$this->sumFromClass($document, self::ACCOUNT_ASSET_VAT), $this->sumFromClass($document, self::PENDING)], 'sans mention : la TVA de l\'immobilisation au 44562 dès la facture');
		$this->assertEquals(0.0, $this->sumFromClass($payment, (string)\account\AccountSetting::VAT_CLASS), 'sans mention : aucune bascule au règlement');

		[$document, $payment] = $this->generatePieces([[self::ACCOUNT_ASSET, 1200.00]], 1200.00, self::VAT_DUE_ON_PAYMENT);

		$this->assertEquals([0.0, 200.00], [$this->sumFromClass($document, self::ACCOUNT_ASSET_VAT), $this->sumFromClass($document, self::PENDING)], 'code 432 : la TVA de l\'immobilisation attend au 44589');
		$this->assertEquals([200.00, -200.00, 0.0], [$this->sumFromClass($payment, self::ACCOUNT_ASSET_VAT), $this->sumFromClass($payment, self::PENDING), $this->sumFromClass($payment, self::DEDUCTIBLE)], 'code 432 : et bascule au 44562, non au 44566');

	}

	/** Une facture qui mêle une prestation et un bien, sans mention : chaque compte suit sa nature, dans les deux pièces, à proportion du réglé. */
	public function testMixedInvoiceDecidesAccountByAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$lines = [[self::ACCOUNT_SERVICE, 120.00], [self::ACCOUNT_PURCHASE, 240.00]];

		[$document, $payment] = $this->generatePieces($lines, 360.00);

		$this->assertEquals([20.00, 40.00], [$this->sumFromClass($document, self::PENDING), $this->sumFromClass($document, self::DEDUCTIBLE)], 'facture mixte : 20,00 de la prestation en attente, 40,00 du bien déductibles');
		$this->assertEquals([-20.00, 20.00], [$this->sumFromClass($payment, self::PENDING), $this->sumFromClass($payment, self::DEDUCTIBLE)], 'facture mixte : seule la TVA de la prestation bascule au règlement');
		$this->assertEquals([0.0, 0.0], [round(array_sum($document), 2), round(array_sum($payment), 2)], 'facture mixte : chaque pièce est équilibrée');

		[$document, $payment] = $this->generatePieces($lines, 180.00);

		$this->assertEquals([-10.00, 10.00], [$this->sumFromClass($payment, self::PENDING), $this->sumFromClass($payment, self::DEDUCTIBLE)], 'facture mixte réglée de moitié : la moitié de la TVA de la prestation bascule, et rien du bien');
		$this->assertEquals(10.00, round($this->sumFromClass($document, self::PENDING) + $this->sumFromClass($payment, self::PENDING), 2), 'il reste 10,00 en attente');

		[$document, $payment] = $this->generatePieces($lines, 360.00, self::VAT_DUE_ON_PAYMENT);

		$this->assertEquals([60.00, 0.0, -60.00, 60.00], [$this->sumFromClass($document, self::PENDING), $this->sumFromClass($document, self::DEDUCTIBLE), $this->sumFromClass($payment, self::PENDING), $this->sumFromClass($payment, self::DEDUCTIBLE)], 'facture mixte au code 432 : toute la TVA attend, toute la TVA bascule');

	}

	/** L'exigibilité choisie par la structure régit ses ventes, pas la déduction de ses achats. */
	public function testStructureChargeabilityDoesNotDecide(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		try {

			foreach([\structure\Configuration::DEBIT, \structure\Configuration::CASH] as $vatChargeability) {

				$this->setVatChargeability($vatChargeability);

				[$document, ] = $this->generatePieces([[self::ACCOUNT_SERVICE, 120.00]], 120.00);
				$this->assertEquals(20.00, $this->sumFromClass($document, self::PENDING), 'structure en '.$vatChargeability.' : la TVA d\'une prestation sans mention attend');

				[$document, ] = $this->generatePieces([[self::ACCOUNT_PURCHASE, 120.00]], 120.00, self::VAT_DUE_ON_PAYMENT);
				$this->assertEquals(20.00, $this->sumFromClass($document, self::PENDING), 'structure en '.$vatChargeability.' : la TVA d\'un bien au code 432 attend');

				[$document, ] = $this->generatePieces([[self::ACCOUNT_PURCHASE, 120.00]], 120.00);
				$this->assertEquals([0.0, 20.00], [$this->sumFromClass($document, self::PENDING), $this->sumFromClass($document, self::DEDUCTIBLE)], 'structure en '.$vatChargeability.' : la TVA d\'un bien sans mention est déductible à la facture');

			}

		} finally {
			$this->setVatChargeability(\structure\Configuration::CASH);
		}

	}

	/** Le 604 est une prestation au plan général et un achat d'animaux au plan agricole : le plan de l'exercice de la facture décide. */
	public function testAccountingPlanNamesTheServices(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		foreach([
			\financialYear\FinancialYear::AGRICULTURAL => [0.0, 20.00],
			\financialYear\FinancialYear::GENERAL => [20.00, 0.0],
		] as $plan => $expected) {

			$this->setPlan($plan);

			[$document, ] = $this->generatePieces([[self::ACCOUNT_ANIMALS, 120.00]], 120.00);

			$this->assertEquals($expected, [$this->sumFromClass($document, self::PENDING), $this->sumFromClass($document, self::DEDUCTIBLE)], 'plan '.$plan.' : le 604 '.($expected[0] > 0 ? 'attend son paiement' : 'se déduit à la facture'));

		}

	}

	/** Les quatre régimes : le compte d'attente n'existe qu'à l'engagement assujetti. */
	public function testPendingOnlyForAccrualWithVat(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		try {

			$this->eachRegime(function(string $accountingMode, bool $hasVat) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setRegime($accountingMode);
				$this->setHasVat($hasVat);

				$eInvoicing = $this->createPurchase([[self::ACCOUNT_SERVICE, 120.00]], 120.00)[0];
				$fec = $this->generate($eInvoicing);
				$all = $this->aggregateFec($fec);

				// Facture soldée : le 44589 s'annule dans l'agrégat, il se cherche donc ligne à ligne
				$linesPending = array_filter($fec, fn($line) => \account\AccountLabelLib::isFromClass($line[FecLib::FEC_COLUMN_ACCOUNT_LABEL], self::PENDING));

				$isAccrualWithVat = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING and $hasVat);

				$this->assertEquals($isAccrualWithVat ? 2 : 0, count($linesPending), $label.' : le 44589 '.($isAccrualWithVat ? 'porte la TVA qui attend, puis la rend' : 'n\'apparaît pas'));
				$this->assertEquals($hasVat ? 20.00 : 0.0, $this->sumFromClass($all, (string)\account\AccountSetting::VAT_CLASS), $label.' : facture réglée, '.($hasVat ? 'les 20,00 de TVA sont déductibles' : 'aucune TVA'));
				$this->assertEquals($hasVat ? 100.00 : 120.00, $this->sumFromClass($all, (string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS), $label.' : la charge vaut '.($hasVat ? 'le HT' : 'le TTC'));

			});

		} finally {
			$this->setHasVat(TRUE);
		}

	}

	/** L'avoir d'une prestation reprend la TVA là où la facture l'avait posée : en attente, puis au 44566 à son règlement. */
	public function testCreditNoteFollowsTheSameRule(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		foreach([
			'avoir 381 positif' => [12.00, ['type' => 381]],
			'avoir 380 négatif' => [-12.00, []],
		] as $label => [$amount, $properties]) {

			[$document, ] = $this->generatePieces([[self::ACCOUNT_SERVICE, $amount]], NULL, $properties + self::SILENT);
			$this->assertEquals([-2.00, 0.0], [$this->sumFromClass($document, self::PENDING), $this->sumFromClass($document, self::DEDUCTIBLE)], $label.' sur une prestation : il réduit la TVA en attente');

			[$document, ] = $this->generatePieces([[self::ACCOUNT_PURCHASE, $amount]], NULL, $properties + self::SILENT);
			$this->assertEquals([0.0, -2.00], [$this->sumFromClass($document, self::PENDING), $this->sumFromClass($document, self::DEDUCTIBLE)], $label.' sur un bien : il réduit la TVA déductible dès sa date');

		}

	}

	/** L'import en deux temps, le document puis son règlement le mois venu, écrit les pièces de l'export en une fois. */
	public function testImportWritesThePiecesOfTheExport(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		[$eInvoicing, $ePayment] = $this->createPurchase([[self::ACCOUNT_SERVICE, 120.00], [self::ACCOUNT_PURCHASE, 240.00]], 360.00, self::SILENT);

		$fec = $this->generate($eInvoicing);

		$this->import($this->getDocumentMonth());

		$documentHash = \invoicing\Invoicing::model()->select(['accountingHash'])->whereId($eInvoicing['id'])->get()['accountingHash'];

		if($this->assertDiffer(NULL, $documentHash, 'la facture entre avec son mois') === FALSE) {
			return;
		}

		$this->assertEquals(NULL, \payment\PaymentLib::getById($ePayment['id'])['accountingHash'], 'son règlement attend le sien');
		$this->assertEquals($this->aggregateFec($this->linesOf($fec, $eInvoicing['id'])), $this->aggregateOperations($documentHash), 'la pièce importée de la facture est celle de l\'export');

		$this->import($this->getPaymentMonth());

		$paymentHash = \payment\PaymentLib::getById($ePayment['id'])['accountingHash'];

		if($this->assertDiffer(NULL, $paymentHash, 'le règlement entre avec son mois') === FALSE) {
			return;
		}

		$payment = $this->aggregateOperations($paymentHash);

		$this->assertEquals($this->aggregateFec($this->linesOf($fec, $ePayment['id'])), $payment, 'la pièce importée du règlement est celle de l\'export');
		$this->assertEquals([-20.00, 20.00], [$this->sumFromClass($payment, self::PENDING), $this->sumFromClass($payment, self::DEDUCTIBLE)], 'et ne bascule que la TVA de la prestation');

	}

	/**
	 * Une facture reçue datée du premier jour de l'exercice, une ligne à 20 % par compte et par montant
	 * TTC donnés, réglée par un virement du jour rapproché quand un montant est dit.
	 *
	 * @return array{0: \invoicing\Invoicing, 1: \payment\Payment}
	 */
	private function createPurchase(array $lines, ?float $paid, array $properties = []): array {

		$amountIncludingVat = round(array_sum(array_column($lines, 1)), 2);

		$eInvoicing = $this->createInvoicingIn($amountIncludingVat, 20.0, $properties + ['date' => $this->getFinancialYear()['startDate']]);

		\invoicing\Line::model()->whereInvoicing($eInvoicing)->delete();

		foreach($lines as $position => [$accountNumber, $lineIncludingVat]) {

			$eLine = new \invoicing\Line([
				'invoicing' => $eInvoicing,
				'identifier' => (string)($position + 1),
				'name' => 'Ligne du compte '.$accountNumber,
				'description' => '',
				'netPriceExcludingVat' => round($lineIncludingVat / 1.2, 2),
				'netPriceIncludingVat' => $lineIncludingVat,
				'vatRate' => 20.0,
				'accountNumber' => $accountNumber,
			]);

			\invoicing\LineLib::createIgnore($eLine);

		}

		$ePayment = new \payment\Payment();

		if($paid !== NULL) {
			$ePayment = $this->createPaymentOnInvoicing($eInvoicing, $paid, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, $paid, 'Virement fournisseur du décor'));
		}

		return [InvoicingLib::getByIds([$eInvoicing['id']])->first(), $ePayment];

	}

	/**
	 * Les deux pièces de l'export, agrégées par compte en solde signé : celle de la facture, et celle de
	 * son règlement, vide quand la facture n'est pas réglée.
	 */
	private function generatePieces(array $lines, ?float $paid, array $properties = []): array {

		[$eInvoicing, $ePayment] = $this->createPurchase($lines, $paid, $properties);

		$fec = $this->generate($eInvoicing);

		return [
			$this->aggregateFec($this->linesOf($fec, $eInvoicing['id'])),
			$ePayment->empty() ? [] : $this->aggregateFec($this->linesOf($fec, $ePayment['id'])),
		];

	}

	private function generate(\invoicing\Invoicing $eInvoicing): array {

		[$fec, ] = new FecInvoicingLib($this->getAccounts(), search: $this->getSearch(), cInvoicing: new \Collection([$eInvoicing]))->generate();

		return $fec;

	}

	private function linesOf(array $fec, int $elementId): array {

		return array_values(array_filter($fec, fn($line) => $line[FecLib::EXTRA_FEC_COLUMN_ELEMENT_ID] === $elementId));

	}

	/** Le plan comptable de l'exercice du jour, écrit en base comme `setAccountingType()`. */
	private function setPlan(string $plan): void {

		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['plan' => $plan]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Le mois du document : le premier de l'exercice, échu par construction. */
	private function getDocumentMonth(): string {

		return substr($this->getFinancialYear()['startDate'], 0, 7).'-01';

	}

	/** Le mois du mouvement bancaire : celui du jour. */
	private function getPaymentMonth(): string {

		return substr(\Clock::date(), 0, 7).'-01';

	}

	private function import(string $from): void {

		$this->setAdminOnline();

		ImportLib::do($this->getStructureAccounting(), 'invoicing', $from, $this->getRegister(), \invoicing\Invoicing::IN);

	}

}
?>
