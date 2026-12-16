<?php
namespace bank;

/**
 * Une facture reçue dont une déclaration déposée a déjà déduit la taxe avant son règlement (`vat\DeclarationPurchase`),
 * rapprochée d'une opération bancaire saisie à la main (`ReconciliationLib::createForAccounted()`).
 *
 * Le dépôt a constaté la taxe au 44566 contre le 44585. La saisie à la main débite de nouveau le 44566 au règlement. Le
 * rapprochement n'écrit rien : la déclaration de la période du règlement, encore en brouillon, retire la part déduite
 * de ses cases, et c'est son dépôt qui écrit, à la date du règlement, D 44585 / C 44566 et rattache à elle les deux
 * pièces, qui se figent ensemble (`vat\DeclarationPurchaseLib::writeEntry()`). La saisie elle-même ne change pas.
 *
 * Lancement : dev/test package=bank file=ReconciliationDeclarationPurchase
 */
class ReconciliationDeclarationPurchaseTest extends ReconciliationFixtureTest {

	const AMOUNT_EXCLUDING_VAT = 100.00;
	const AMOUNT_VAT = 20.00;

	public function setUp(): void {

		parent::setUp();

		\structure\FeatureLib::updateFeature($this->eStructure, 'hasPdp', TRUE);
		\structure\FeatureLib::forgetAll();

		// Le geste ne s'ouvre qu'en trésorerie : l'engagement écrit la facture par ses propres écritures
		$this->requalifyAsCash();

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\FeatureLib::forgetAll();

	}

	private function requireDecor(): bool {

		return (
			$this->requireAllocationDecor(-1 * (self::AMOUNT_EXCLUDING_VAT + self::AMOUNT_VAT), self::ACCOUNT_PURCHASE) and
			$this->requireAccount(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT) and
			$this->requireAccount(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) and
			$this->requirePartner() and
			$this->assertDecorPresent($this->getFinancialYear()->isCashReceipts() === FALSE, 'l\'exercice du décor est tenu en comptabilité complète')
		);

	}

	/**
	 * La facture de 100 HT et 20 de TVA, prise par la CA3 du mois précédent, déposée : sa trace porte la taxe, au 44566
	 * sous `vat` ou au 44562 sous `vatAsset`, négative pour un avoir (`$sign`), et le hash
	 * de sa constatation. La déclaration et la trace sont posées sans build() ni dépôt, ce cas ne regarde que ce qui suit
	 * le rapprochement et le choix des factures est éprouvé par `vat/DeclarationPurchase` ; la constatation est la vraie.
	 */
	private function createTracedInvoicing(float $vat = self::AMOUNT_VAT, float $vatAsset = 0.0, int $sign = 1): \invoicing\Invoicing {

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, $sign * (self::AMOUNT_EXCLUDING_VAT + self::AMOUNT_VAT));

		\invoicing\Invoicing::model()->update($eInvoicing, [
			'priceExcludingVat' => $sign * self::AMOUNT_EXCLUDING_VAT,
			'hasVat' => TRUE,
			'vat' => $sign * self::AMOUNT_VAT,
		]);

		$this->setAdminOnline();

		$from = date('Y-m-01', strtotime(date('Y-m-01', strtotime(\Clock::date())).' - 1 MONTH'));
		$to = date('Y-m-t', strtotime($from));

		$eDeclaration = new \vat\Declaration([
			'from' => $from,
			'to' => $to,
			'limit' => date('Y-m-19', strtotime($to.' + 1 DAY')),
			'status' => \vat\Declaration::DECLARED,
			'declaredAt' => \Clock::date().' 10:00:00',
			'cerfa' => \vat\Declaration::CA3,
			'cerfaYear' => (int)substr($from, 0, 4),
			'financialYear' => $this->getFinancialYear(),
			'data' => [],
		]);

		\vat\Declaration::model()->insert($eDeclaration);

		$eDeclarationPurchase = new \vat\DeclarationPurchase([
			'declaration' => $eDeclaration,
			'invoicing' => $eInvoicing,
			'rightOrigin' => \vat\DeclarationPurchase::BUSINESS_PROCESS,
			'rightDate' => $from,
			'caughtUp' => FALSE,
			'amountExcludingVat' => $sign * self::AMOUNT_EXCLUDING_VAT,
			'vat' => $sign * $vat,
			'vatAsset' => $sign * $vatAsset,
		]);

		\vat\DeclarationPurchase::model()->insert($eDeclarationPurchase);

		// La constatation, écrite comme au dépôt : D 44566 / C 44585 à la fin de la période, et le hash sur la trace
		\vat\DeclarationPurchaseLib::writeEntry($eDeclaration);

		return \invoicing\InvoicingLib::getById($eInvoicing['id']);

	}

	/**
	 * Une saisie à la main du règlement, au 601 ou au compte donné (le 2154 porte sa taxe au 44562), avec ou sans sa taxe,
	 * au taux de 20 % ou à celui donné ; le remboursement d'un avoir quand `$sign` vaut -1.
	 */
	private function createManualCashflow(bool $withVat, float $vatRate = 20.0, string $account = self::ACCOUNT_PURCHASE, int $sign = 1): Cashflow {

		$total = self::AMOUNT_EXCLUDING_VAT + self::AMOUNT_VAT;
		$eCashflow = ($sign === 1)
			? $this->createBankCashflow(Cashflow::DEBIT, -1 * $total, 'Virement du décor bancaire')
			: $this->createBankCashflow(Cashflow::CREDIT, $total, 'Remboursement du décor bancaire');
		$eMethod = $this->getMethod();

		$_POST = [
			'journalCode' => $this->getJournalCode(-1 * $sign * $total)['id'],
			'paymentMethod' => $eMethod['id'],
		];

		\journal\OperationLib::prepareOperations(\structure\Structure::getConnected(), [
			'financialYear' => $this->getFinancialYear()['id'],
			'cashflow' => $eCashflow['id'],
			'paymentMethod' => $eMethod['id'],
			'paymentDate' => $eCashflow['date'],
			'date' => [0 => $eCashflow['date']],
			'accountNumber' => [0 => $account],
			'accountLabel' => [0 => \account\AccountLabelLib::pad($account)],
			'description' => [0 => 'Achat du décor bancaire'],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => ($sign === 1) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT],
			'amount' => [0 => $withVat ? round($total / (1 + $vatRate / 100), 2) : $total],
			'vatRate' => [0 => $withVat ? (string)$vatRate : '0'],
			'vatValue' => [0 => $withVat ? (string)round($total - round($total / (1 + $vatRate / 100), 2), 2) : '0'],
		], 'create', $eCashflow);

		$_POST = [];

		return CashflowLib::getById($eCashflow['id']);

	}

	/** Les lignes écrites pour la facture hors de la saisie et de la constatation, sommées par compte, au débit en positif. */
	private function getReclass(\invoicing\Invoicing $eInvoicing, string $hashManual): array {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount', 'date'])
			->whereHash('NOT IN', [$hashManual, $this->getFindingHash($eInvoicing)])
			->whereDescription('LIKE', '%'.$eInvoicing['number'].'%')
			->getCollection();

		$sums = [];

		foreach($cOperation as $eOperation) {
			$class = substr($eOperation['accountLabel'], 0, 5);
			$sums[$class] = round(($sums[$class] ?? 0.0) + ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * (float)$eOperation['amount'], 2);
		}

		ksort($sums);

		return $sums;

	}

	private function getManualSums(string $hash): array {

		$sums = [];

		foreach(\journal\Operation::model()->select(['accountLabel', 'type', 'amount'])->whereHash($hash)->getCollection() as $eOperation) {
			$class = substr($eOperation['accountLabel'], 0, 5);
			$sums[$class] = round(($sums[$class] ?? 0.0) + ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * (float)$eOperation['amount'], 2);
		}

		return $sums;

	}

	/** La CA3 du mois du règlement, déposée : celle qui prend la saisie. */
	private function depositPaymentPeriod(): \vat\Declaration {

		$from = date('Y-m-01', strtotime(\Clock::date()));
		$to = date('Y-m-t', strtotime($from));

		foreach(\vat\Declaration::model()->select('id')->whereFrom($from)->whereTo($to)->getCollection() as $eDeclarationExisting) {
			\vat\DeclarationLib::delete($eDeclarationExisting);
		}

		// Posée sans build(), comme le décor : le cas regarde les écritures du dépôt, pas le formulaire. La photo ne porte
		// que la liste des factures comptées, que le dépôt trace, prise comme l'enregistrement la prend
		$eDeclaration = new \vat\Declaration([
			'from' => $from,
			'to' => $to,
			'limit' => date('Y-m-19', strtotime($to.' + 1 DAY')),
			'status' => \vat\Declaration::DRAFT,
			'cerfa' => \vat\Declaration::CA3,
			'cerfaYear' => (int)substr($from, 0, 4),
			'financialYear' => $this->getFinancialYear(),
			'data' => [],
			'collectedData' => \vat\DeclarationPurchaseLib::getCollectedTaken($this->eStructure, $this->getFinancialYear(), \vat\VatLib::getSearchForPeriod($from, $to)),
		]);

		\vat\DeclarationLib::create($eDeclaration);
		\vat\DeclarationLib::declare($eDeclaration);

		return $eDeclaration;

	}

	/** La case 0702 de la période du règlement, telle que la déclaration en brouillon la calcule. */
	private function readDeductible(): float {
		return $this->readCases()['0702'];
	}

	/**
	 * Les cases 0702 et 0703 de la période du règlement, telles que la déclaration les calcule, en brouillon comme déposée,
	 * et l'équilibre de sa liquidation sur la CA3.
	 *
	 * @return array{0702: float, 0703: float, balance: float}
	 */
	private function readCases(): array {

		$from = date('Y-m-01', strtotime(\Clock::date()));
		$to = date('Y-m-t', strtotime($from));
		$search = \vat\VatLib::getSearchForPeriod($from, $to);

		$collected = \vat\Ca3_2026Lib::getCollected(\vat\VatLib::getContext($this->eStructure, $this->getFinancialYear(), $search, 2), 2);

		// Le régime de la CA3, posé sur une copie de l'exercice, comme vat/LiquidationBalanceTest : le décor n'en porte pas
		$eFinancialYear = clone $this->getFinancialYear();
		$eFinancialYear['vatSystem'] = \financialYear\FinancialYear::REEL_NORMAL;
		$eFinancialYear['vatFrequency'] = \financialYear\FinancialYear::MONTHLY;

		$eStructure = clone $this->eStructure;
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$eDeclaration = new \vat\Declaration([
			'from' => $from,
			'to' => $to,
			'cerfa' => \vat\Declaration::CA3,
			'refundEvent' => NULL,
			'cerfaYear' => (int)substr($from, 0, 4),
			'data' => [],
			'financialYear' => $eFinancialYear,
		]);

		$eDeclaration['data'] = \vat\VatLib::getVatDataDeclaration($eStructure, $eFinancialYear, $search, precision: 2, eDeclaration: $eDeclaration);

		return [
			'0702' => round((float)($collected['0702'] ?? 0.0), 2),
			'0703' => round((float)($collected['0703'] ?? 0.0), 2),
			'balance' => \vat\VatLib::getOperationsBalance(\vat\VatLib::generateOperationsFromDeclaration($eStructure, $eDeclaration)['cOperation']),
		];

	}

	/**
	 * Le scénario des comptes croisés : la saisie débite `$account` de la taxe, la trace la porte sous `$vat` et `$vatAsset`.
	 * Les cases de la période ne bougent pas, en brouillon comme déposée, la liquidation reste équilibrée, le reclassement
	 * crédite le compte que la saisie a débité, et le 44585 se solde.
	 *
	 * @param array<string, float> $reclass Le reclassement attendu, par classe de compte
	 */
	private function checkCrossed(string $case, float $vat, float $vatAsset, string $account, array $reclass): void {

		if($this->requireDecor() === FALSE or $this->requireAccount($account) === FALSE or $this->requireAccount(\account\AccountSetting::VAT_ASSET_CLASS) === FALSE) {
			return;
		}

		$eInvoicing = $this->createTracedInvoicing($vat, $vatAsset);
		$this->createPayment($eInvoicing);

		$before = $this->readCases();

		$eCashflow = $this->createManualCashflow(TRUE, 20.0, $account);
		$hash = $this->getAllocationHash($eCashflow);

		$this->reconcile($eInvoicing, $eCashflow);

		$this->assertEquals(['0702' => $before['0702'], '0703' => $before['0703'], 'balance' => 0.0], $this->readCases(), $case.' : rapprochée, les cases ne bougent pas et la liquidation est équilibrée');

		$this->depositPaymentPeriod();

		$this->assertEquals($reclass, $this->getReclass($eInvoicing, $hash), $case.' : déposée, le reclassement crédite le compte de la saisie');
		$this->assertEquals(0.0, $this->getUnpaidDeducted($eInvoicing), $case.' : déposée, le 44585 est soldé');
		$this->assertEquals(['0702' => $before['0702'], '0703' => $before['0703']], array_intersect_key($this->readCases(), ['0702' => 0, '0703' => 0]), $case.' : déposée, les cases ne bougent pas');

	}

	/** La saisie passe le règlement en immobilisation (44562), la trace porte la part hors immobilisation (`vat`). */
	public function testManualEntryAssetAgainstTraceVat(): void {

		$this->checkCrossed('saisie au 44562, trace en vat', self::AMOUNT_VAT, 0.0, '2154', [
			\account\AccountSetting::VAT_ASSET_CLASS => -1 * self::AMOUNT_VAT,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => self::AMOUNT_VAT,
		]);

	}

	/** L'autre sens : la saisie au 44566, la trace en immobilisation (`vatAsset`). */
	public function testManualEntryVatAgainstTraceAsset(): void {

		$this->checkCrossed('saisie au 44566, trace en vatAsset', 0.0, self::AMOUNT_VAT, self::ACCOUNT_PURCHASE, [
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => -1 * self::AMOUNT_VAT,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => self::AMOUNT_VAT,
		]);

	}

	/** Une facture mixte, 12 en `vat` et 8 en `vatAsset`, réglée par une saisie tout au 44566. */
	public function testManualEntryVatAgainstMixedTrace(): void {

		$this->checkCrossed('saisie au 44566, trace mixte', 12.0, 8.0, self::ACCOUNT_PURCHASE, [
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => -1 * self::AMOUNT_VAT,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => self::AMOUNT_VAT,
		]);

	}

	/**
	 * Un avoir tracé (article 271 du CGI, II, 3) remboursé, saisi à la main : la taxe se retire et se reclasse dans le sens
	 * de l'avoir, D 44566 / C 44585. Égale à la part, le 44585 se solde ; à 10 %, la saisie porte 10,91 et le 44585 garde
	 * les 9,09 qu'aucune ligne ne porte.
	 */
	public function testManualEntryCreditNote(): void {
		$this->checkCreditNote(20.0, 0.0);
	}

	public function testManualEntryCreditNoteLowerVat(): void {
		$this->checkCreditNote(10.0, 9.09);
	}

	private function checkCreditNote(float $vatRate, float $left): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createTracedInvoicing(self::AMOUNT_VAT, 0.0, -1);
		$this->createPayment($eInvoicing);

		$eCashflow = $this->createManualCashflow(TRUE, $vatRate, self::ACCOUNT_PURCHASE, -1);
		$hash = $this->getAllocationHash($eCashflow);
		$vatEntry = -1 * ($this->getManualSums($hash)[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT] ?? 0.0);

		if($this->assertEquals(round(20.0 - $left, 2), $vatEntry, 'contrôle du décor : la saisie à '.$vatRate.' % crédite le 44566') === FALSE) {
			return;
		}

		$before = $this->readCases();

		$this->reconcile($eInvoicing, $eCashflow);

		$this->assertEquals(round($before['0702'] + $vatEntry, 2), $this->readCases()['0702'], $vatRate.' % : rapprochée, la période rend la ligne de la saisie');

		$this->depositPaymentPeriod();

		$this->assertEquals([
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => $vatEntry,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => -1 * $vatEntry,
		], $this->getReclass($eInvoicing, $hash), $vatRate.' % : déposée, D 44566 / C 44585 de la ligne');

		$this->assertEquals($left, $this->getUnpaidDeducted($eInvoicing), $vatRate.' % : le 44585 garde ce qu\'aucune ligne ne porte');

	}

	private function getFindingHash(\invoicing\Invoicing $eInvoicing): string {
		return \vat\DeclarationPurchase::model()->select('hash')->whereInvoicing($eInvoicing)->getValue('hash');
	}

	/** Le solde du 44585 de la facture, constatation comprise, au débit en positif. */
	private function getUnpaidDeducted(\invoicing\Invoicing $eInvoicing): float {

		$amount = 0.0;

		foreach(\journal\Operation::model()->select(['type', 'amount'])->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS.'%')->whereDescription('LIKE', '%'.$eInvoicing['number'].'%')->getCollection() as $eOperation) {
			$amount += ($eOperation['type'] === \journal\Operation::DEBIT ? 1 : -1) * (float)$eOperation['amount'];
		}

		return round($amount, 2);

	}

	private function reconcile(\invoicing\Invoicing $eInvoicing, Cashflow $eCashflow): void {

		ReconciliationLib::createForAccounted(new Reconciliation([
			'cashflow' => $eCashflow,
			'invoicing' => $eInvoicing,
			'paymentMethod' => $this->getMethod(),
		]));

	}

	/** Les lignes du lot pour la facture, hors constatation et hors saisie. */
	private function getLotEntries(\invoicing\Invoicing $eInvoicing, string $hashManual): array {

		return \journal\Operation::model()
			->select('id')
			->whereHash('NOT IN', [$hashManual, $this->getFindingHash($eInvoicing)])
			->whereDescription('LIKE', '%'.$eInvoicing['number'].'%')
			->getColumn('id');

	}

	/**
	 * Rapprochée puis déposée : le dépôt de la période du règlement écrit D 44585 / C 44566 à la date du règlement, que
	 * son libellé dit, le 44585 de la facture se solde, et la saisie, rattachée à la déclaration, est figée.
	 */
	public function testManualEntryWithVatIsReclassedAtDeposit(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createTracedInvoicing();
		$this->createPayment($eInvoicing);
		$eCashflow = $this->createManualCashflow(TRUE);
		$hash = $this->getAllocationHash($eCashflow);

		$this->assertEquals(self::AMOUNT_VAT, $this->getManualSums($hash)[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT] ?? 0.0, 'contrôle du décor : la saisie débite le 44566 de 20');
		$this->assertEquals(-1 * self::AMOUNT_VAT, $this->getUnpaidDeducted($eInvoicing), 'contrôle du décor : la constatation crédite le 44585 de 20');

		$before = $this->readDeductible();

		$this->reconcile($eInvoicing, $eCashflow);

		$this->assertEquals([], $this->getLotEntries($eInvoicing, $hash), 'rapprochée, rien n\'est écrit avant le dépôt');
		$this->assertEquals(round($before - self::AMOUNT_VAT, 2), $this->readDeductible(), 'rapprochée, la période du règlement retire la part déduite');

		$eDeclaration = $this->depositPaymentPeriod();

		$this->assertEquals([
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => -1 * self::AMOUNT_VAT,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => self::AMOUNT_VAT,
		], $this->getReclass($eInvoicing, $hash), 'déposée : la constatation et le reclassement, D 44585 20 / C 44566 20');

		$this->assertEquals(0.0, $this->getUnpaidDeducted($eInvoicing), 'déposée : le 44585 de la facture est soldé');

		$dates = \journal\Operation::model()
			->whereHash('NOT IN', [$hash, $this->getFindingHash($eInvoicing)])
			->whereDescription('LIKE', '%'.$eInvoicing['number'].'%')
			->getColumn('date');

		$this->assertEquals([$eCashflow['date']], array_values(array_unique($dates)), 'à la date du règlement');

		$descriptions = \journal\Operation::model()
			->whereHash('NOT IN', [$hash, $this->getFindingHash($eInvoicing)])
			->whereDescription('LIKE', '%'.$eInvoicing['number'].'%')
			->getColumn('description');

		$to = \vat\DeclarationPurchase::model()->select(['declaration' => ['to']])->whereInvoicing($eInvoicing)->get()['declaration']['to'];

		$this->assertEquals([\vat\DeclarationPurchaseLib::getEntryDescription($eInvoicing['number'], $to, $eCashflow['date'])], array_values(array_unique($descriptions)), 'le libellé du reclassement dit la date du règlement, comme celui d\'un règlement importé');

		$this->assertEquals(self::AMOUNT_VAT, $this->getManualSums($hash)[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT] ?? 0.0, 'la saisie reste telle quelle');

		foreach(\journal\Operation::model()->select(\journal\Operation::getSelection())->whereHash($hash)->getCollection() as $eOperation) {
			$this->assertTrue($eOperation['vatDeclaration']->is($eDeclaration), 'la saisie est rattachée à la déclaration');
			$this->assertFalse($eOperation->acceptWrite(), 'la saisie est figée');
		}

	}

	/**
	 * Rapprochée puis supprimée avant tout dépôt : rien du lot ne reste, et la période du règlement retrouve sa case 0702.
	 * Le rapprochement, lui, reste sans écriture et refuse d'être supprimé (`OperationLib::delete()` sur une saisie
	 * rapprochée), comme avant le lot : la nouvelle saisie ne peut plus être rattachée à la facture.
	 */
	public function testManualEntryDeletedBeforeDeposit(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createTracedInvoicing();
		$this->createPayment($eInvoicing);
		$eCashflow = $this->createManualCashflow(TRUE);
		$hash = $this->getAllocationHash($eCashflow);

		$before = $this->readDeductible();

		$this->reconcile($eInvoicing, $eCashflow);

		\journal\OperationLib::delete(\journal\Operation::model()->select('id', 'hash')->whereHash($hash)->get());

		$this->assertEquals(0, \journal\Operation::model()->whereHash($hash)->count(), 'la saisie est supprimée');
		$this->assertEquals([], $this->getLotEntries($eInvoicing, $hash), 'rien du lot ne reste');
		$this->assertEquals(-1 * self::AMOUNT_VAT, $this->getUnpaidDeducted($eInvoicing), 'le 44585 garde la seule constatation');
		$this->assertEquals(round($before - self::AMOUNT_VAT, 2), $this->readDeductible(), 'la saisie partie, la période du règlement n\'en compte ni la taxe ni le retrait');

		$eCashflowNew = $this->createManualCashflow(TRUE);
		$hashNew = $this->getAllocationHash($eCashflowNew);

		$this->reconcile($eInvoicing, $eCashflowNew);

		$this->assertEquals(NULL, \payment\Payment::model()->select('accountingHash')->whereInvoicing($eInvoicing)->whereAccountingHash($hashNew)->getValue('accountingHash'), 'avant le lot déjà, le rapprochement resté sans écriture refuse la nouvelle saisie');

	}

	/**
	 * La saisie se passe de la trace : sa taxe, saisie à 10 %, vaut 10,91 et non les 20 que février a déduits. Le retrait et
	 * le reclassement ne prennent que ce que sa ligne porte, la case 0702 ne sort pas sous ce qu'elle comptait sans la
	 * saisie, et le 44585 garde les 9,09 qu'aucune ligne ne porte : la contrepartie attend une décision, comme sans ligne.
	 */
	public function testManualEntryWithLowerVatCountsItsLine(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createTracedInvoicing();
		$this->createPayment($eInvoicing);
		$eCashflow = $this->createManualCashflow(TRUE, 10.0);
		$hash = $this->getAllocationHash($eCashflow);

		if($this->assertEquals(10.91, $this->getManualSums($hash)[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT] ?? 0.0, 'contrôle du décor : la saisie débite le 44566 de 10,91') === FALSE) {
			return;
		}

		$before = $this->readDeductible();

		$this->reconcile($eInvoicing, $eCashflow);

		$this->assertEquals(round($before - 10.91, 2), $this->readDeductible(), 'rapprochée, la période retire la seule ligne de la saisie');

		$this->depositPaymentPeriod();

		$this->assertEquals([
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => -10.91,
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 10.91,
		], $this->getReclass($eInvoicing, $hash), 'déposée : le reclassement de la ligne, D 44585 10,91 / C 44566 10,91');

		$this->assertEquals(-9.09, $this->getUnpaidDeducted($eInvoicing), 'le 44585 garde ce qu\'aucune ligne ne porte');

	}

	/**
	 * La saisie sans ligne de taxe porte les 120 en charge. Rien n'est écrit, ni au rapprochement ni au dépôt : créditer
	 * le 44566, qu'elle n'a pas débité, le rendrait créditeur. Le 44585 reste créditeur de la taxe, la case 0702 ne
	 * bouge pas : la contrepartie de la taxe déduite attend une décision.
	 */
	public function testManualEntryWithoutVatWritesNothing(): void {

		if($this->requireDecor() === FALSE) {
			return;
		}

		$eInvoicing = $this->createTracedInvoicing();
		$this->createPayment($eInvoicing);
		$eCashflow = $this->createManualCashflow(FALSE);
		$hash = $this->getAllocationHash($eCashflow);

		$this->assertEquals(0.0, $this->getManualSums($hash)[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT] ?? 0.0, 'contrôle du décor : la saisie ne porte pas de taxe');

		$before = $this->readDeductible();

		$this->reconcile($eInvoicing, $eCashflow);

		$this->assertEquals($before, $this->readDeductible(), 'rapprochée, la case 0702 ne bouge pas');

		$this->depositPaymentPeriod();

		$this->assertEquals([], $this->getLotEntries($eInvoicing, $hash), 'déposée, aucune écriture');
		$this->assertEquals(-1 * self::AMOUNT_VAT, $this->getUnpaidDeducted($eInvoicing), 'le 44585 reste créditeur de la taxe');

	}

}
?>
