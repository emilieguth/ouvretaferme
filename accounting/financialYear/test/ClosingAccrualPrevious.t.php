<?php
namespace financialYear;

/**
 * La clôture en trésorerie propose aussi les pièces des exercices précédents encore dues au dernier jour
 * (ClosingAccrualLib::getCashYearsBefore(), applyPrevious()) : l'ouverture d'un exercice en trésorerie extourne la
 * constatation de la clôture précédente (`OpeningLib::isReversing()`), et sans une nouvelle constatation la charge ou
 * le produit sortirait de l'exercice.
 *
 * Le décor est l'exercice 2026 et l'exercice 2027 de la structure de référence, tenus en trésorerie, et les pièces que
 * chaque cas pose. Un cas qui suppose l'extourne joue l'ouverture de 2027 elle-même (`OpeningLib::open()`, par
 * closeAndOpen()) : une pièce constatée en 2026 n'est reprise que si 2027 porte l'extourne de son groupe. Les montants
 * attendus sont posés à la main depuis la règle : 100 € HT à 20 %, 20 € de taxe, 120 € TTC.
 *
 * Seules les pièces du cas se lisent, par leur source et leur identifiant : la structure de référence porte les siennes.
 *
 * Lancement : dev/test package=financialYear file=ClosingAccrualPrevious
 */
class ClosingAccrualPreviousTest extends \preaccounting\FecFixtureTest {

	/**
	 * Une facture reçue, une facture de vente, une vente et un justificatif de 2026, rien de réglé : la clôture de 2027
	 * les propose en tête, de la plus ancienne à la plus récente, avant la facture de 2027, décochés puisque 2026 ne les
	 * a pas constatés. Réglée en 2027, la facture reçue n'est plus proposée.
	 */
	public function testPreviousYearReproposed(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => '2026-11-10'], withPayment: FALSE);
		$eInvoice = $this->createInvoice($this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => '2026-11-05'], withPayment: FALSE));

		// Sans `build()` : une facture se date au jour de sa création, et le décor la veut en 2026
		\selling\Invoice::model()->update($eInvoice, ['date' => '2026-11-12']);

		$eInvoicing = $this->createPurchase('2026-11-15');
		$eProof = $this->createProof('2026-11-20');

		$this->setClock('2027-11-16 10:00:00');
		$eInvoicingNext = $this->createPurchase('2027-11-15');

		$this->setClock('2027-12-20 10:00:00');

		$candidates = $this->getCase([
			[ClosingAccrualLib::SOURCE_SALE, $eSale['id']],
			[ClosingAccrualLib::SOURCE_INVOICE, $eInvoice['id']],
			[ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']],
			[ClosingAccrualLib::SOURCE_PROOF, $eProof['id']],
			[ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingNext['id']],
		]);

		$this->assertEquals([
			ClosingAccrualLib::SOURCE_SALE.' 2026-11-10 previous unchecked',
			ClosingAccrualLib::SOURCE_INVOICE.' 2026-11-12 previous unchecked',
			ClosingAccrualLib::SOURCE_INVOICING.' 2026-11-15 previous unchecked',
			ClosingAccrualLib::SOURCE_PROOF.' 2026-11-20 previous unchecked',
			ClosingAccrualLib::SOURCE_INVOICING.' 2027-11-15 current unchecked',
		], array_map(fn(array $candidate) => $candidate['source'].' '.$candidate['documentDate'].' '.($candidate['isPrevious'] ? 'previous' : 'current').' '.($candidate['isChecked'] ? 'checked' : 'unchecked'), $candidates), 'les pièces de 2026 en tête, de la plus ancienne à la plus récente, décochées');

		$this->assertEquals([['2026-12-31', FALSE]], array_values(array_unique(array_map(fn(array $candidate) => [$candidate['previousClosingDate'], $candidate['isPreviousAccrued']], array_slice($candidates, 0, 4)), SORT_REGULAR)), 'aucune n\'a été constatée à la clôture du 31/12/2026');

		$this->pay($eInvoicing, 120.00, '2027-06-15');

		$this->assertEquals(NULL, $this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']), 'réglée en 2027, la facture de 2026 n\'est plus proposée');

	}

	/**
	 * La clôture de 2026 constate la facture reçue et le justificatif, que l'ouverture de 2027 extourne : la clôture de
	 * 2027 les propose cochés. Le justificatif, rattaché au groupe de 2026, reste proposé, et se rattache au groupe de
	 * 2027 quand celui-ci s'écrit.
	 */
	public function testPreviousYearAccruedArrivesChecked(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');
		$eProof = $this->createProof('2026-11-20');

		$candidates = $this->getCase([
			[ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']],
			[ClosingAccrualLib::SOURCE_PROOF, $eProof['id']],
		]);

		$candidates = ClosingAccrualLib::applyProofAccounts($this->getFinancialYear(), $candidates, $this->getAccounts(), ['accountNumber' => [$candidates[1]['key'] => self::ACCOUNT_PURCHASE]]);

		$this->writeClosing($this->checkAll($candidates));

		$hashClosing = $this->getClosingHash();

		$this->assertEquals(TRUE, \proof\Operation::model()->whereProof($eProof)->whereHash($hashClosing)->exists(), 'le justificatif est rattaché au groupe de 2026');

		$this->closeAndOpen();

		$this->assertEquals(TRUE, $this->getReversalHash() !== NULL, 'l\'ouverture de 2027, journal des extournes coché, écrit l\'extourne du groupe de 2026');

		$this->setClock('2027-12-20 10:00:00');

		$candidates = $this->getCase([
			[ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']],
			[ClosingAccrualLib::SOURCE_PROOF, $eProof['id']],
		]);

		$this->assertEquals([[TRUE, TRUE, TRUE], [TRUE, TRUE, TRUE]], array_map(fn(array $candidate) => [$candidate['isPrevious'], $candidate['isPreviousAccrued'], $candidate['isChecked']], $candidates), 'la facture et le justificatif constatés en 2026 arrivent cochés');
		$this->assertEquals([FALSE, self::ACCOUNT_PURCHASE], [$candidates[1]['isAccountMissing'], $candidates[1]['eAccount']['class'] ?? NULL], 'le justificatif reprend le compte que le groupe de 2026 lui a donné');

		$this->writeClosing($candidates);

		$this->assertEquals(TRUE, \proof\Operation::model()->whereProof($eProof)->whereHash($this->getClosingHash())->exists(), 'le justificatif se rattache au groupe de 2027');

	}

	/**
	 * La même clôture de 2026, mais l'ouverture de 2027 laisse le journal des extournes décoché : aucune extourne, la
	 * dette et la taxe constatées restent au 401, au 408 et au 44586 par les à-nouveaux. La clôture de 2027 ne propose ni la
	 * facture ni le justificatif, qui les y écriraient une seconde fois. Une facture de 2026 que la clôture n'a pas
	 * constatée reste proposée.
	 */
	public function testPreviousYearNotReversedLeftOut(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');
		$eInvoicingNeverConstated = $this->createPurchase('2026-11-16');
		$eProof = $this->createProof('2026-11-20');

		$candidates = $this->getCase([
			[ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']],
			[ClosingAccrualLib::SOURCE_PROOF, $eProof['id']],
		]);

		$candidates = ClosingAccrualLib::applyProofAccounts($this->getFinancialYear(), $candidates, $this->getAccounts(), ['accountNumber' => [$candidates[1]['key'] => self::ACCOUNT_PURCHASE]]);

		$this->writeClosing($this->checkAll($candidates));

		$this->closeAndOpen(FALSE);

		$this->assertEquals(NULL, $this->getReversalHash(), 'journal des extournes décoché, l\'ouverture de 2027 n\'extourne pas le groupe de 2026');

		$this->assertEquals($this->byAccount([
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 40.00,
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS => -120.00,
		]), $this->only($this->aggregateYear('2027-01-01'), [\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS]), 'les à-nouveaux de 2027 portent la dette de la facture au 401, celle du justificatif au 408, et la taxe des deux');

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals([NULL, NULL], [
			$this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']),
			$this->findCandidate(ClosingAccrualLib::SOURCE_PROOF, $eProof['id']),
		], 'la clôture de 2027 ne propose ni la facture ni le justificatif constatés et restés au bilan');

		$this->assertEquals([TRUE, FALSE, FALSE], [
			$this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingNeverConstated['id'])['isPrevious'] ?? NULL,
			$this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingNeverConstated['id'])['isPreviousAccrued'] ?? NULL,
			$this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingNeverConstated['id'])['isChecked'] ?? NULL,
		], 'la facture de 2026 jamais constatée reste proposée, décochée');

		$excluded = $this->getExcluded();

		$this->assertEquals([2, 240.00, $this->getYear('2026-12-31')['id']], [$excluded['notReversed']['count'], $excluded['notReversed']['amountIncludingVat'], $excluded['eFinancialYearPrevious']['id'] ?? NULL], 'l\'écran reçoit le nombre et le TTC de la facture et du justificatif restés au bilan, et l\'exercice précédent');

		$groups = $this->getScreenData($this->getCandidates())['groups'];

		$this->assertEquals([0, 1], [$groups[ClosingAccrualLib::GROUP_PREVIOUS]['accrued'], $groups[ClosingAccrualLib::GROUP_PREVIOUS]['notAccrued']], 'le groupe des pièces anciennes compte une pièce jamais constatée');

	}

	/**
	 * Un exercice clos sans trace de constatation, comme ceux clos avant que la clôture en trésorerie ne constate : les
	 * à-nouveaux de 2027 ne portent rien de la facture de 2026 encore due, ni au 401 ni au 44586. La clôture de 2027 la
	 * propose décochée, comme jamais constatée ; la cocher l'écrit au bilan pour la première fois.
	 */
	public function testPreviousYearWithoutTraceProposed(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');

		$this->closeAndOpen();

		$this->assertEquals([0, 0], [
			Accrual::model()->whereInvoicing($eInvoicing)->count(),
			\journal\Operation::model()->whereFinancialYear($this->getYear('2027-12-31'))->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS.'%')->count(),
		], 'décor : aucune trace, aucun à-nouveau au 401');

		$this->setClock('2027-12-20 10:00:00');

		$candidate = $this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

		$this->assertEquals([TRUE, FALSE, FALSE], [$candidate['isPrevious'] ?? NULL, $candidate['isPreviousAccrued'] ?? NULL, $candidate['isChecked'] ?? NULL], 'la facture de 2026 est proposée décochée');

	}

	/**
	 * 2026 repris du FEC d'un cabinet, qui a constaté la dette lui-même (écritures `HASH_LETTER_FEC_IMPORT`, sans trace ni
	 * groupe de OTF) : les à-nouveaux de 2027 portent la dette au 401 et la taxe au 44586, sans que rien relie l'écriture
	 * du cabinet à la pièce. La suite de 2027 s'arrête donc à 2026 (`ImportLib::hasImportedOperations()`) : la facture de
	 * 2026 n'est pas proposée, l'écran en reçoit le nombre et le TTC, et la saisie à la main reste ouverte, sous le numéro
	 * de la facture que la liste ne propose pas.
	 */
	public function testChainStopsAtReprise(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');

		$this->setAdminOnline();

		$this->assertEquals(FALSE, ImportLib::hasImportedOperations($this->getYear('2026-12-31')), 'décor : 2026, tenu dans OTF, ne porte aucune écriture reprise');

		$this->createCabinetGroup('2026-12-31', [
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, 100.00],
			[\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \journal\Operation::DEBIT, 20.00],
			[\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \journal\Operation::CREDIT, 120.00],
		]);

		$this->closeAndOpen();

		$this->assertEquals(FALSE, ImportLib::hasImportedOperations($this->getYear('2027-12-31')), 'l\'ouverture de 2027 par OTF n\'écrit aucune écriture reprise');

		$this->assertEquals($this->byAccount([
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 20.00,
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
		]), $this->only($this->aggregateYear('2027-01-01', isOpeningOnly: TRUE), [\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS]), 'les à-nouveaux de 2027 portent la dette et la taxe que le cabinet a constatées');

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals([], ClosingAccrualLib::getCashYearsBefore($this->getYear('2027-12-31'))->getIds(), 'la suite de 2027 s\'arrête à 2026, repris d\'un fichier FEC');
		$this->assertEquals(NULL, $this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']), 'la facture de 2026 n\'est pas proposée');

		$excluded = $this->getExcluded();

		$this->assertEquals(
			[$this->getYear('2026-12-31')['id'], [ClosingAccrualLib::FAMILY_SUPPLIER], 1, 120.00],
			[$excluded['eFinancialYearReprise']['id'] ?? NULL, $excluded['repriseFamilies'], $excluded['repriseCount'], $excluded['repriseAmountIncludingVat']],
			'l\'écran reçoit l\'exercice repris, et la facture de 2026 dans le nombre et le TTC des pièces non proposées'
		);

		$eFinancialYear = $this->getFinancialYear();

		$fw = new \FailWatch();

		$manualCandidates = ClosingAccrualLib::getManualCandidates($eFinancialYear, $this->getAccounts(), TRUE, $this->getCandidates(), [
			'manual' => [0 => '1'],
			'family' => [0 => ClosingAccrualLib::FAMILY_SUPPLIER],
			'thirdParty' => [0 => $this->getThirdParty()['id']],
			'document' => [0 => $eInvoicing['number']],
			'accountNumber' => [0 => self::ACCOUNT_PURCHASE],
			'amount' => [0 => '100'],
			'vat' => [0 => '20'],
		]);

		$this->assertEquals([TRUE, 1, 120.00], [$fw->ok(), count($manualCandidates), $manualCandidates[0]['amountIncludingVat'] ?? NULL], '« Ajouter une dette » accepte la facture de 2026 sous son numéro');

	}

	/**
	 * 2025 repris d'un fichier FEC, 2026 et 2027 tenus dans OTF : la suite de 2027 s'arrête à 2026. La facture de 2026
	 * est proposée, celle de 2025 ne l'est pas et entre dans le nombre que l'écran reçoit. Une écriture reprise que le
	 * fichier date de l'ouverture (`isOpening`) ne coupe pas la suite : elle dit ce que l'exercice d'avant a laissé.
	 */
	public function testChainStopsAtOlderReprise(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$this->setYear('2025-06-01', FinancialYear::CASH);

		if($this->assertDecorPresent($this->getYear('2025-12-31')['endDate'] === '2025-12-31', 'un exercice 2025 de la structure de référence, contigu à 2026') === FALSE) {
			return;
		}

		$eInvoicingReprise = $this->createPurchase('2025-11-15');
		$eInvoicing = $this->createPurchase('2026-11-15');

		$this->setAdminOnline();

		$this->createCabinetGroup('2026-01-01', [
			[\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \journal\Operation::CREDIT, 120.00],
			[\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \journal\Operation::DEBIT, 120.00],
		], isOpening: TRUE);

		$this->assertEquals(FALSE, ImportLib::hasImportedOperations($this->getYear('2026-12-31')), 'des à-nouveaux repris seuls ne font pas de 2026 un exercice repris');

		$this->createCabinetGroup('2025-12-31', [
			[self::ACCOUNT_PURCHASE, \journal\Operation::DEBIT, 100.00],
			[\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS, \journal\Operation::CREDIT, 100.00],
		]);

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals(['2026-01-01'], ClosingAccrualLib::getCashYearsBefore($this->getYear('2027-12-31'))->getColumn('startDate'), 'la suite de 2027 s\'arrête à 2026, 2025 étant repris');
		$this->assertEquals([TRUE, NULL], [
			$this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id'])['isPrevious'] ?? NULL,
			$this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingReprise['id']),
		], 'la facture de 2026 est proposée, celle de 2025 non');

		$excluded = $this->getExcluded();

		$this->assertEquals([$this->getYear('2025-12-31')['id'], 1], [$excluded['eFinancialYearReprise']['id'] ?? NULL, $excluded['repriseCount']], 'l\'écran compte la facture de 2025, sous l\'exercice repris');

	}

	/**
	 * L'écran refuse de rouvrir 2026 dès que 2027 est ouvert (`FinancialYear::getReOpenLock()`) : un groupe de 2026 ne
	 * s'écrit pas après l'ouverture qui l'aurait extourné. Si l'état arrive tout de même, par un script qui retire
	 * l'ouverture, la facture constatée après coup n'est pas proposée en 2027 : aucune extourne ne la porte.
	 */
	public function testReopenedPreviousYearLeftOut(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');

		$this->closeAndOpen();

		$eFinancialYearPrevious = $this->getYear('2026-12-31');

		$this->assertEquals([FALSE, FinancialYear::REOPEN_LOCK_NEXT_OPENED], [$eFinancialYearPrevious->acceptReOpen(), $eFinancialYearPrevious->getReOpenLock()], '2027 ouvert, l\'écran refuse de rouvrir 2026');

		// Sans l'écran, qui le refuse : le cas éprouve l'état qu'un script de reprise laisserait
		FinancialYear::model()->whereId($eFinancialYearPrevious['id'])->update(['status' => FinancialYear::OPEN]);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setClock('2026-12-20 10:00:00');

		$this->writeClosing($this->checkAll([$this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id'])]));

		FinancialYear::model()->whereId($eFinancialYearPrevious['id'])->update(['status' => FinancialYear::CLOSE]);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals([NULL, NULL], [$this->getReversalHash(), $this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id'])], 'le groupe écrit après l\'ouverture n\'a pas d\'extourne, la facture n\'est pas proposée en 2027');

	}

	/**
	 * Mesure un défaut antérieur au lot, sans le trancher, la règle du lot n'y changeant rien : la clôture de 2026 constate une facture reçue et une vente, l'ouverture de 2027 laisse le
	 * journal des extournes décoché, et les deux sont réglées en 2027 par un virement rapproché puis importé. 2027 est en
	 * trésorerie, donc le règlement ne solde pas le tiers (`preaccounting\FecLib::acceptSettlement()`, qui ne le fait que
	 * pour un document entré à l'engagement, ou dans un exercice à l'engagement) : il porte de nouveau la charge et le
	 * produit, et la dette au 401, la créance au 411 et les taxes constatées restent dans les à-nouveaux de 2027.
	 */
	public function testNotReversedSettlementMeasured(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');
		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => '2026-11-10'], withPayment: FALSE);

		$this->writeClosing($this->checkAll($this->getCase([
			[ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']],
			[ClosingAccrualLib::SOURCE_SALE, $eSale['id']],
		])));

		$this->closeAndOpen(FALSE);

		$this->assertEquals(NULL, $this->getReversalHash(), 'décor : l\'ouverture de 2027 n\'extourne pas le groupe de 2026');

		$hashInvoicing = $this->payAndImport($eInvoicing, 120.00, '2027-03-10');

		$this->setClock('2027-03-12 18:00:00');

		$this->createPayment(\selling\SaleLib::getById($eSale['id']), 120.00, $this->getMethodTransfer());

		$ePayment = \payment\PaymentTransactionLib::getAll($eSale, \payment\Payment::getSelection() + ['sale' => \selling\Sale::getSelection()])->first();

		\bank\ReconciliationLib::create(new \bank\Reconciliation([
			'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 120.00, 'Virement client du décor', '2027-03-12'),
			'source' => \bank\Reconciliation::SALE,
			'payment' => $ePayment,
			'sale' => $eSale,
			'amount' => 120.00,
		]));

		$this->setAdminOnline();
		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'sale', '2027-03-01', $this->getRegister(), \invoicing\Invoicing::OUT);

		$hashSale = \payment\Payment::model()->select('accountingHash')->whereId($ePayment['id'])->get()['accountingHash'] ?? NULL;

		if($this->assertDecorPresent($hashInvoicing !== NULL and $hashSale !== NULL, 'les deux règlements de 2027 entrent au journal') === FALSE) {
			return;
		}

		$this->assertEquals(['lines' => 3, 'balances' => $this->byAccount([
			\account\AccountSetting::BANK_ACCOUNT_CLASS => -120.00,
			\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT => 20.00,
			self::ACCOUNT_PURCHASE => 100.00,
		])], $this->aggregateGroup($hashInvoicing), 'le règlement de la facture reçue porte la charge et la taxe déductible contre la banque, et ne touche pas le 401');

		$this->assertEquals(['lines' => 3, 'balances' => $this->byAccount([
			\account\AccountSetting::BANK_ACCOUNT_CLASS => 120.00,
			\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT => -20.00,
			self::ACCOUNT_SALE => -100.00,
		])], $this->aggregateGroup($hashSale), 'le règlement de la vente porte le produit et la taxe collectée contre la banque, et ne touche pas le 411');

		$this->assertEquals($this->byAccount([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
			\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS => 120.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 20.00,
			\account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS => -20.00,
			self::ACCOUNT_PURCHASE => 100.00,
			self::ACCOUNT_SALE => -100.00,
		]), $this->only($this->aggregateYear('2027-12-31'), [
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS,
			\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS,
			\account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS,
			self::ACCOUNT_PURCHASE,
			self::ACCOUNT_SALE,
		]), 'fin 2027 : la dette, la créance et les taxes de 2026 restent par les à-nouveaux, et la charge et le produit déjà constatés en 2026 entrent une seconde fois dans 2027');

	}

	/**
	 * Un groupe de 2026 à plusieurs pièces, deux factures reçues, une vente et un justificatif : l'ouverture réelle de
	 * 2027 en contre-passe chaque ligne, compte par compte, et le groupe et son extourne se soldent à zéro sur chaque
	 * compte. La clôture de 2027 reprend les quatre pièces, cochées.
	 */
	public function testPreviousGroupOfSeveralReversed(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$pieces = [
			[ClosingAccrualLib::SOURCE_INVOICING, $this->createPurchase('2026-11-15')['id']],
			[ClosingAccrualLib::SOURCE_INVOICING, $this->createPurchase('2026-11-17', amountExcludingVat: 150.00)['id']],
			[ClosingAccrualLib::SOURCE_SALE, $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => '2026-11-10'], withPayment: FALSE)['id']],
			[ClosingAccrualLib::SOURCE_PROOF, $this->createProof('2026-11-20')['id']],
		];

		$candidates = $this->getCase($pieces);

		$this->assertEquals(4, count($candidates), 'décor : les quatre pièces de 2026 sont proposées à sa clôture');

		$keyProof = array_values(array_filter($candidates, fn(array $candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_PROOF))[0]['key'];
		$candidates = ClosingAccrualLib::applyProofAccounts($this->getFinancialYear(), $candidates, $this->getAccounts(), ['accountNumber' => [$keyProof => self::ACCOUNT_PURCHASE]]);

		$this->writeClosing($this->checkAll($candidates));

		$hashClosing = $this->getClosingHash();

		$this->closeAndOpen();

		$hashReversal = $this->getReversalHash();

		if($this->assertDecorPresent($hashClosing !== NULL and $hashReversal !== NULL, 'le groupe de 2026 et son extourne dans 2027') === FALSE) {
			return;
		}

		$closing = $this->aggregateGroup($hashClosing);
		$reversal = $this->aggregateGroup($hashReversal);

		$this->assertEquals($this->byAccount([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -300.00,
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS => -120.00,
			\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS => 120.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 70.00,
			\account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS => -20.00,
			self::ACCOUNT_PURCHASE => 350.00,
			self::ACCOUNT_SALE => -100.00,
		]), $closing['balances'], 'décor : le groupe de 2026 porte la dette des deux factures au 401 et du justificatif au 408, la créance de la vente, les taxes, la charge et le produit');
		$this->assertEquals($closing['lines'], $reversal['lines'], 'l\'extourne a autant de lignes que le groupe de 2026');
		$this->assertEquals(array_map(fn(float $amount) => -$amount, $closing['balances']), $reversal['balances'], 'l\'extourne contre-passe chaque compte du groupe de 2026 pour son montant');
		$this->assertEquals(array_fill_keys(array_keys($closing['balances']), 0.0), $this->sum([$closing['balances'], $reversal['balances']]), 'le groupe et son extourne se soldent à zéro sur chaque compte');

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals(
			array_fill(0, 4, [TRUE, TRUE, TRUE]),
			array_map(fn(array $candidate) => [$candidate['isPrevious'], $candidate['isPreviousAccrued'], $candidate['isChecked']], $this->getCase($pieces)),
			'la clôture de 2027 reprend les quatre pièces, cochées'
		);

	}

	/**
	 * Le même groupe à plusieurs pièces, écrit dans 2026 rouvert après l'ouverture de 2027 : l'ouverture ne l'a pas vu,
	 * donc 2027 ne porte aucune extourne, et la clôture de 2027 ne reprend aucune des pièces, ni la facture, ni la vente,
	 * ni le justificatif rattaché au groupe.
	 */
	public function testReopenedGroupOfSeveralLeftOut(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$pieces = [
			[ClosingAccrualLib::SOURCE_INVOICING, $this->createPurchase('2026-11-15')['id']],
			[ClosingAccrualLib::SOURCE_SALE, $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => '2026-11-10'], withPayment: FALSE)['id']],
			[ClosingAccrualLib::SOURCE_PROOF, $this->createProof('2026-11-20')['id']],
		];

		$this->closeAndOpen();

		$this->assertEquals(NULL, $this->getReversalHash(), 'décor : 2026 n\'avait pas de groupe à l\'ouverture de 2027, rien n\'est extourné');

		$eFinancialYearPrevious = $this->getYear('2026-12-31');

		// Sans l'écran, qui refuse de rouvrir 2026 dès que 2027 est ouvert (`FinancialYear::getReOpenLock()`) : le cas
		// éprouve l'état qu'un script de reprise laisserait
		FinancialYear::model()->whereId($eFinancialYearPrevious['id'])->update(['status' => FinancialYear::OPEN]);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setClock('2026-12-20 10:00:00');

		$candidates = $this->getCase($pieces);

		$this->assertEquals(3, count($candidates), 'décor : les trois pièces de 2026 sont proposées à sa clôture rouverte');

		$keyProof = array_values(array_filter($candidates, fn(array $candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_PROOF))[0]['key'];
		$candidates = ClosingAccrualLib::applyProofAccounts($this->getFinancialYear(), $candidates, $this->getAccounts(), ['accountNumber' => [$keyProof => self::ACCOUNT_PURCHASE]]);

		$this->writeClosing($this->checkAll($candidates));

		$this->assertEquals(TRUE, $this->getClosingHash() !== NULL, 'le groupe de 2026 est écrit après l\'ouverture de 2027');

		FinancialYear::model()->whereId($eFinancialYearPrevious['id'])->update(['status' => FinancialYear::CLOSE]);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals(NULL, $this->getReversalHash(), '2027 ne porte toujours aucune extourne');
		$this->assertEquals([], $this->getCase($pieces), 'la clôture de 2027 ne reprend aucune des trois pièces du groupe écrit après l\'ouverture');

	}

	/**
	 * Constatée en 2026, extournée par l'ouverture réelle de 2027, reconstatée à la clôture de 2027. Les mouvements de
	 * 2027 sur la charge et sur la taxe en attente, l'extourne et la reconstatation, valent zéro : le résultat de 2027 ne
	 * porte rien de la facture. Les soldes de la fin de 2027, à-nouveaux compris, gardent la dette au 401 pour le TTC et
	 * la taxe au 44586, comme à la fin de 2026.
	 */
	public function testPreviousYearNeutral(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');

		$this->writeClosing($this->checkAll([$this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id'])]));
		$hashClosing = $this->getClosingHash();

		$this->assertEquals($this->byAccount([
			self::ACCOUNT_PURCHASE => 100.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 20.00,
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
		]), $this->sortByAccount($this->aggregateOperations($hashClosing)), 'la clôture de 2026 constate la charge, la taxe et la dette');

		$this->closeAndOpen();

		$this->setClock('2027-12-20 10:00:00');

		$this->writeClosing([$this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id'])]);
		$hashClosingNext = $this->getClosingHash();

		$this->assertEquals($this->byAccount([
			self::ACCOUNT_PURCHASE => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		]), $this->only($this->sum([$this->aggregateOperations($this->getReversalHash()), $this->aggregateOperations($hashClosingNext)]), [self::ACCOUNT_PURCHASE, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS]), 'les mouvements de 2027, extourne et reconstatation, valent zéro sur la charge et sur la taxe en attente');

		$this->assertEquals($this->byAccount([
			self::ACCOUNT_PURCHASE => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 20.00,
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -120.00,
		]), $this->only($this->aggregateYear('2027-12-31'), [self::ACCOUNT_PURCHASE, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS]), 'à la fin de 2027, à-nouveaux compris, la dette au 401 pour le TTC, la taxe au 44586, rien en charge');

	}

	/**
	 * Constatée en 2026 pour 120, réglée de 60 en 2027 avant la fin de l'exercice : la clôture de 2027 ne reconstate que
	 * le reste (50 HT, 10 de taxe), et la charge de 2027 vaut l'extourne, le règlement et la reconstatation, zéro.
	 */
	public function testPreviousYearPartlyPaid(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');

		$this->writeClosing($this->checkAll([$this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id'])]));
		$hashClosing = $this->getClosingHash();

		$this->closeAndOpen();

		$payment = $this->payAndImport($eInvoicing, 60.00, '2027-03-10');

		if($payment === NULL) {
			return;
		}

		$this->setClock('2027-12-20 10:00:00');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

		$this->assertEquals([50.00, 10.00, 60.00, TRUE], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat'], $candidate['isChecked']], 'le reste dû à la fin de 2027, cochée');

		$this->writeClosing([$candidate]);

		$hashClosingNext = $this->getClosingHash();

		$this->assertEquals($this->byAccount([
			self::ACCOUNT_PURCHASE => 0.00,
		]), $this->only($this->sum([$this->aggregateOperations($this->getReversalHash()), $this->aggregateOperations($payment), $this->aggregateOperations($hashClosingNext)]), [self::ACCOUNT_PURCHASE]), 'en 2027, la charge à zéro');

		$this->assertEquals($this->byAccount([
			\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS => -60.00,
		]), $this->only($this->sum([$this->aggregateOperations($hashClosing), $this->aggregateOperations($this->getReversalHash()), $this->aggregateOperations($payment), $this->aggregateOperations($hashClosingNext)]), [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS]), 'à la fin de 2027, le reste dû au 401');

	}

	/** Un avoir reçu de 2026, jamais remboursé : proposé en 2027 en négatif, comme la clôture de 2026 l'aurait lu. */
	public function testPreviousYearCreditNote(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15', ['type' => 381], 50.00);

		$this->setClock('2027-12-20 10:00:00');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

		$this->assertEquals([-50.00, -10.00, -60.00, TRUE], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat'], $candidate['isPrevious']], 'l\'avoir de 2026 en négatif');

	}

	/**
	 * Une facture de 2026 que la clôture de 2026 n'a pas constatée, son groupe écrit sans elle : la clôture de 2027 la
	 * propose décochée, avec la date de la clôture qui ne l'a pas constatée, que l'écran affiche (le texte se juge dans
	 * Chrome). Cochée, sa charge entre en 2027.
	 */
	public function testPreviousYearNeverConstated(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');
		$eInvoicingOther = $this->createPurchase('2026-11-16');

		$this->writeClosing($this->checkAll([$this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingOther['id'])]));

		$this->closeAndOpen();

		$this->setClock('2027-12-20 10:00:00');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

		$this->assertEquals([TRUE, FALSE, FALSE], [$candidate['isPrevious'], $candidate['isPreviousAccrued'], $candidate['isChecked']], 'jamais constatée, elle arrive décochée');

		$this->assertEquals(['2026-12-31', TRUE, TRUE], [$candidate['previousClosingDate'], $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingOther['id'])['isPreviousAccrued'], $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingOther['id'])['isChecked']], 'la clôture précédente nommée, l\'autre facture, constatée, arrive cochée');

		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 120',
			$this->label(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' D 20',
			$this->label(self::ACCOUNT_PURCHASE).' D 100',
		], $this->getLines([['isChecked' => TRUE] + $candidate]), 'cochée, sa charge entre en 2027');

	}

	/**
	 * 2025 en trésorerie, 2026 à l'engagement, 2027 en trésorerie : la suite de 2027 s'arrête à 2026, et la facture de
	 * 2025 n'est pas proposée. Elle n'a pas à l'être : l'ouverture de 2026 n'extourne pas la clôture de 2025
	 * (`OpeningLib::isReversing()`), sa dette passe au 401 en à-nouveau, et l'ouverture de 2027 n'extourne que les
	 * régularisations de 2026.
	 */
	public function testChainStopsAtAccrual(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$this->setYear('2025-06-01', FinancialYear::CASH);
		$this->setYear('2026-06-01', FinancialYear::ACCRUAL);

		$eInvoicing = $this->createPurchase('2025-11-15');

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals([], ClosingAccrualLib::getCashYearsBefore($this->getYear('2027-12-31'))->getIds(), 'la suite de 2027 s\'arrête à 2026, à l\'engagement');
		$this->assertEquals(NULL, $this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']), 'la facture de 2025 n\'est pas proposée');
		if($this->assertDecorPresent($this->getYear('2026-12-31')->isAccrualEnabled(), 'la porte de l\'engagement ouverte pour la structure de référence') === FALSE) {
			return;
		}

		$this->assertEquals(FALSE, OpeningLib::isReversing($this->getYear('2025-12-31'), $this->getYear('2026-12-31')), 'l\'ouverture de 2026 à l\'engagement n\'extourne pas la clôture de 2025');

	}

	/**
	 * 2025 en trésorerie, 2026 au livre des recettes, 2027 en trésorerie : la suite de 2027 s'arrête à 2026, ni la
	 * facture de 2025 ni celle de 2026 ne sont proposées (décision 6). La facture de 2026 est au bilan d'entrée de 2027,
	 * qui lit les pièces dues de la suite de livres (`EntryBalanceLib`, `getUnsettled()` depuis le 01/01/2026). Celle de
	 * 2025 n'y est pas : l'écart est mesuré ici.
	 */
	public function testChainStopsAtCashReceipts(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$this->setYear('2025-06-01', FinancialYear::CASH);
		$this->setYear('2026-06-01', FinancialYear::CASH, FinancialYear::CASH_RECEIPTS);

		$eInvoicingBefore = $this->createPurchase('2025-11-15');
		$eInvoicing = $this->createPurchase('2026-11-15');

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals([], ClosingAccrualLib::getCashYearsBefore($this->getYear('2027-12-31'))->getIds(), 'la suite de 2027 s\'arrête au livre des recettes');
		$this->assertEquals([NULL, NULL], [
			$this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingBefore['id']),
			$this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']),
		], 'ni la facture de 2025 ni celle de 2026 ne sont proposées');

		$eStructure = $this->getStructureAccounting();
		$eFinancialYearBook = $this->getYear('2026-12-31');

		$ids = array_column(array_filter(ClosingAccrualLib::getUnsettled($eStructure, $eFinancialYearBook, \account\AccountLib::deferred($eStructure, $eFinancialYearBook), '2026-01-01'), fn(array $candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_INVOICING), 'id');

		$this->assertEquals([TRUE, FALSE], [in_array($eInvoicing['id'], $ids, TRUE), in_array($eInvoicingBefore['id'], $ids, TRUE)], 'le bilan d\'entrée de 2027 reprend la facture de 2026, pas celle de 2025');

	}

	/**
	 * Les quatre exercices de la structure de référence en trésorerie : la suite de 2027 remonte jusqu'à 2024, le premier
	 * exercice connu. Une facture de 2024 est proposée, une facture datée d'avant 2024 ne l'est pas : aucun exercice ne la
	 * porte.
	 */
	public function testChainStopsAtFirstYear(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$this->setYear('2024-06-01', FinancialYear::CASH);
		$this->setYear('2025-06-01', FinancialYear::CASH);

		if($this->assertDecorPresent($this->getYear('2023-12-31')->empty(), 'aucun exercice avant 2024') === FALSE) {
			return;
		}

		$eInvoicingFirst = $this->createPurchase('2024-11-15');
		$eInvoicingBefore = $this->createPurchase('2023-11-15');

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals(['2026-01-01', '2025-01-01', '2024-01-01'], ClosingAccrualLib::getCashYearsBefore($this->getYear('2027-12-31'))->getColumn('startDate'), 'la suite remonte au premier exercice');
		$this->assertEquals([TRUE, NULL], [
			$this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingFirst['id'])['isPrevious'] ?? NULL,
			$this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingBefore['id']),
		], 'la facture de 2024 est proposée, celle de 2023 non');

		// La liste des exercices est partagée par le processus, et l'écran de clôture la trie avant de lire la suite
		// (`asset\AssetLib::getStartedBeforeFirstFinancialYear()`, `Collection::sort()` triant sur place)
		FinancialYearLib::getAll()->sort(['startDate' => SORT_ASC]);

		$this->assertEquals(['2026-01-01', '2025-01-01', '2024-01-01'], ClosingAccrualLib::getCashYearsBefore($this->getYear('2027-12-31'))->getColumn('startDate'), 'la suite ne dépend pas de l\'ordre de la liste des exercices');

	}

	/**
	 * Un jour sans exercice entre 2026 et 2027 : aucune ouverture n'a extourné la clôture de 2026 dans 2027, la suite de
	 * 2027 est vide et la facture de 2026 n'est pas proposée.
	 */
	public function testChainStopsAtGap(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');

		// Sans `build()` : le formulaire refuse un trou entre deux exercices, que le cas veut éprouver
		FinancialYear::model()->whereStartDate('2027-01-01')->update(['startDate' => '2027-01-02']);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals([], ClosingAccrualLib::getCashYearsBefore($this->getYear('2027-12-31'))->getIds(), 'la suite s\'arrête au trou');
		$this->assertEquals(NULL, $this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']), 'la facture de 2026 n\'est pas proposée');

	}

	/** Un exercice clos garde la liste que sa clôture a eue : la facture de 2026 n'y entre pas ; rouvert, il la propose. */
	public function testClosedYearUnchanged(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');
		$this->setClock('2027-03-16 10:00:00');
		$eInvoicingCurrent = $this->createPurchase('2027-03-15');

		$this->setClock('2027-12-20 10:00:00');

		$listOpen = $this->getKeys(array_filter($this->getCandidates(), fn(array $candidate) => $candidate['isPrevious'] === FALSE));

		$this->assertEquals(TRUE, in_array(ClosingAccrualLib::SOURCE_INVOICING.' '.$eInvoicingCurrent['id'], $listOpen, TRUE), 'décor : ouvert, 2027 propose sa propre facture');

		// Sans `build()` ni la clôture : le cas ne regarde que la liste d'un exercice clos
		FinancialYear::model()->whereStartDate('2027-01-01')->update(['status' => FinancialYear::CLOSE, 'closeDate' => '2028-02-01']);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->assertEquals($listOpen, $this->getKeys($this->getCandidates()), 'clos, 2027 propose exactement ses propres pièces, celles qu\'il proposait ouvert sans les pièces de 2026');

		FinancialYear::model()->whereStartDate('2027-01-01')->update(['status' => FinancialYear::OPEN, 'closeDate' => NULL]);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->assertEquals(TRUE, $this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id'])['isPrevious'] ?? NULL, 'ouvert, il la propose');

	}

	/**
	 * Les quatre régimes de 2027, 2026 en trésorerie : seule la comptabilité complète en trésorerie propose la facture de
	 * 2026, avec ou sans TVA. Le livre des recettes n'a pas le point, l'engagement ne lit pas les pièces dues.
	 */
	public function testPreviousYearAcrossRegimes(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$this->setClock('2026-11-16 10:00:00');
		$eInvoicing = $this->createPurchase('2026-11-15');

		$this->setClock('2027-12-20 10:00:00');

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eInvoicing) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals(NULL, $this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']), $label.' : le livre des recettes n\'a pas le point');
				return;
			}

			$this->assertEquals(NULL, $this->findCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']), $label.' : à l\'engagement, la facture de 2026 n\'est pas proposée');

			$this->setAccountingType(FinancialYear::CASH);

			$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);
			$vat = $hasVat ? 20.00 : 0.0;

			$this->assertEquals([TRUE, 120.00 - $vat, $vat], [$candidate['isPrevious'], $candidate['amountExcludingVat'], $candidate['vat']], $label.' : en trésorerie, la facture de 2026 est proposée, le HT pour qui déduit la TVA, le TTC sinon');

		});

	}

	/**
	 * La CA3 de novembre 2026, déposée le 10/12/2026, déduit la taxe ; la clôture de 2026 solde le 44585 (D 44585 20),
	 * l'ouverture de 2027 l'extourne (C 44585 20). Encore due à la fin de 2027, la facture se reconstate au 44585 : la
	 * trace de 2026 compte pour la clôture de 2027 (`vat\DeclarationPurchaseLib::getDeductedDueAt()`).
	 */
	public function testDeductedInPreviousYearCounts(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

		$this->assertEquals([$this->label(self::ACCOUNT_PURCHASE) => 20.00], $candidate['vatDeducted'], 'en 2026, la taxe déduite se solde au 44585');

		$this->writeClosing([$candidate]);

		$this->closeAndOpen();

		$this->setClock('2027-12-20 10:00:00');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

		$this->assertEquals([$this->label(self::ACCOUNT_PURCHASE) => 20.00], $candidate['vatDeducted'], 'en 2027, la trace de 2026 compte encore');
		$this->assertEquals([
			$this->label(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 120',
			$this->label(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS).' D 20',
			$this->label(self::ACCOUNT_PURCHASE).' D 100',
		], $this->getLines([$candidate]), 'la reconstatation débite le compte que la trace a crédité, le 44585');

	}

	/**
	 * La facture déduite en 2026 et jamais constatée : la clôture de 2026 l'a laissée de côté, la constatation de la CA3
	 * est au 44585 (`vatAccrued` à zéro). Cochée en 2027, elle débite le 44585 et non le 44586 : à la fin de 2027, le 44585
	 * et le 44586 de la facture sont soldés.
	 */
	public function testDeductedNeverConstated(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$finding = $this->aggregateFinding($this->getTrace($eInvoicing)['hash'], $eInvoicing);

		$this->setClock('2027-12-20 10:00:00');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

		$this->assertEquals([FALSE, [$this->label(self::ACCOUNT_PURCHASE) => 20.00]], [$candidate['isChecked'], $candidate['vatDeducted']], 'décochée, la taxe déduite en 2026 au 44585');

		$this->writeClosing([['isChecked' => TRUE] + $candidate]);

		$this->assertEquals($this->byAccount([
			\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS => 0.00,
			\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS => 0.00,
		]), $this->only($this->sum([$finding, $this->aggregateOperations($this->getClosingHash())]), [\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS, \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS]), 'à la fin de 2027, le 44585 et le 44586 soldés');

	}

	/**
	 * Réglée en partie en 2027 avant la fin, la facture déduite en 2026 ne garde au 44585 que la part que le règlement n'a
	 * pas soldée : la moitié.
	 */
	public function testDeductedInPreviousYearPartlyPaid(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');
		$this->depositNovember();

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->writeClosing([$this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id'])]);

		$this->closeAndOpen();

		if($this->payAndImport($eInvoicing, 60.00, '2027-03-10') === NULL) {
			return;
		}

		$this->setClock('2027-12-20 10:00:00');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

		$this->assertEquals([$this->label(self::ACCOUNT_PURCHASE) => 10.00], $candidate['vatDeducted'], 'le règlement de 2027 a soldé la moitié du 44585');

	}

	/**
	 * La clôture de 2026 passe avant le dépôt : elle débite le 44586. La CA3 de novembre, déposée en 2027 après la clôture
	 * de 2026, constate au 44585. La clôture de 2027 reconstate la facture au 44585. Ce que les clôtures ont constaté pour
	 * la facture est celui de la dernière, 2027 : 20 de taxe, 20 soldés au 44585, et non la somme des deux clôtures, que
	 * le règlement lirait à moitié (`preaccounting\FecLib::getVatAccruedLines()`).
	 */
	public function testVatClosingKeepsTheLatest(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eInvoicing = $this->createPurchase('2026-11-15');

		$this->writeClosing($this->checkAll([$this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id'])]));

		$this->closeAndOpen();

		$this->depositNovember('2027-01-22 10:00:00', '2027-01-25 10:00:00');

		if($this->requireTrace($eInvoicing) === FALSE) {
			return;
		}

		$this->setClock('2027-12-20 10:00:00');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

		$this->assertEquals([$this->label(self::ACCOUNT_PURCHASE) => 20.00], $candidate['vatDeducted'], 'la reconstatation solde le 44585');

		$this->writeClosing([$candidate]);

		$this->assertEquals(['vat' => 20.00, 'deducted' => 20.00], AccrualLib::getVatClosing(\invoicing\InvoicingLib::getByIds([$eInvoicing['id']])->first()), 'la dernière clôture seule');

	}

	/**
	 * La reconstatation ne crée aucune taxe déductible ni collectée : le contrôle, la CA3 et la CA12 de décembre 2027 sont
	 * les mêmes avec et sans l'écriture de clôture de 2027, pour une facture reçue et une vente de biens de 2026,
	 * exigibles aux débits, dont la taxe a été déclarée en 2026. Aucune case non plus des douze CA3 de 2027 ni de la CA12
	 * de l'année entière, que la mesure du seul mois de l'écriture ne couvre pas.
	 */
	public function testReconstatedVatUnchanged(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => '2026-11-10'], withPayment: FALSE);
		$eInvoicing = $this->createPurchase('2026-11-15');

		$this->writeClosing($this->checkAll($this->getCase([
			[ClosingAccrualLib::SOURCE_SALE, $eSale['id']],
			[ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']],
		])));

		$this->closeAndOpen();

		$this->setClock('2027-12-20 10:00:00');

		$candidates = $this->getCase([
			[ClosingAccrualLib::SOURCE_SALE, $eSale['id']],
			[ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']],
		]);

		$this->assertEquals([
			\account\AccountLabelLib::pad(self::ACCOUNT_SALE) => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS),
		], $candidates[0]['vatLabels'], 'la taxe de la vente revient au compte à établir, pas en attente du règlement');

		$before = $this->measureVat();
		$beforeYear = $this->measureVatYear();

		$this->writeClosing($candidates);

		$this->assertEquals($before, $this->measureVat(), 'contrôle, CA3 et CA12 de décembre 2027 identiques avec et sans reconstatation');
		$this->assertEquals($beforeYear, $this->measureVatYear(), 'chaque case des douze CA3 de 2027 et de la CA12 de 2027 identique avec et sans reconstatation');

	}

	/**
	 * Les pièces de 2026 forment le premier groupe de l'écran de 2027, hors des achats de l'année, et ce groupe s'ouvre de
	 * lui-même sous le seuil des piles du résumé du cahier : ouvert à quatre pièces, replié à cinq. Son titre compte les
	 * deux que la clôture de 2026 a constatées, qui arrivent cochées.
	 */
	public function testPreviousGroupOpensUnderLimit(): void {

		if($this->requireCash() === FALSE) {
			return;
		}

		$pieces = [];

		foreach(['2026-11-10', '2026-11-11', '2026-11-12', '2026-11-13', '2026-11-14'] as $date) {
			$pieces[] = [ClosingAccrualLib::SOURCE_INVOICING, $this->createPurchase($date)['id']];
		}

		$this->writeClosing($this->checkAll(array_slice($this->getCase($pieces), 0, 2)));

		$this->closeAndOpen();

		$this->setClock('2027-11-16 10:00:00');
		$eInvoicingNext = $this->createPurchase('2027-11-15');

		$this->setClock('2027-12-20 10:00:00');

		$this->assertEquals(5, \cash\CashSetting::SUMMARY_OPEN_LIMIT, 'le seuil que le cas encadre');

		$candidatesUnder = $this->getCase(array_merge(array_slice($pieces, 0, 4), [[ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingNext['id']]]));
		$groupsUnder = $this->getScreenData($candidatesUnder)['groups'];

		$this->assertEquals(ClosingAccrualLib::GROUP_PREVIOUS, array_key_first($groupsUnder), 'le groupe des pièces anciennes vient en tête de l\'écran');
		$this->assertEquals(
			[4, TRUE, 2],
			[$groupsUnder[ClosingAccrualLib::GROUP_PREVIOUS]['count'], $groupsUnder[ClosingAccrualLib::GROUP_PREVIOUS]['isOpen'], $groupsUnder[ClosingAccrualLib::GROUP_PREVIOUS]['accrued']],
			'quatre pièces de 2026, sous le seuil : le groupe s\'ouvre, deux constatées en 2026'
		);
		$this->assertEquals([$eInvoicingNext['id']], array_column($groupsUnder[ClosingAccrualLib::GROUP_SUPPLIER]['candidates'], 'id'), 'les achats non réglés ne gardent que la facture de 2027');

		$candidatesAt = $this->getCase(array_merge($pieces, [[ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingNext['id']]]));
		$groupAt = $this->getScreenData($candidatesAt)['groups'][ClosingAccrualLib::GROUP_PREVIOUS];

		$this->assertEquals([5, FALSE, 2], [$groupAt['count'], $groupAt['isOpen'], $groupAt['accrued']], 'cinq pièces de 2026, au seuil : le groupe se replie');
		$this->assertEquals(
			[TRUE, TRUE, FALSE, FALSE, FALSE],
			array_column($groupAt['candidates'], 'isChecked'),
			'replié, il garde cochées les deux pièces constatées en 2026, de la plus ancienne à la plus récente'
		);

	}

	private function requireCash(): bool {

		$this->setClock('2026-11-16 10:00:00');

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		if(
			$this->assertDecorPresent($this->getFinancialYear()['endDate'] === '2026-12-31', 'un exercice 2026 de la structure de référence, clos au 31/12') === FALSE or
			$this->assertDecorPresent($this->getYear('2027-12-31')['startDate'] === '2027-01-01', 'un exercice 2027 de la structure de référence, contigu') === FALSE
		) {
			return FALSE;
		}

		$this->setYear('2026-06-01', FinancialYear::CASH);
		$this->setYear('2027-06-01', FinancialYear::CASH);
		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		return TRUE;

	}

	/**
	 * La tenue et le mode de l'exercice qui porte le jour, écrits en base pour la transaction comme `setAccountingType()`
	 * le fait de l'exercice du jour.
	 */
	private function setYear(string $date, string $accountingType, string $accountingMode = FinancialYear::ACCOUNTING): void {

		FinancialYear::model()
			->whereStartDate('<=', $date)
			->whereEndDate('>=', $date)
			->update(['accountingType' => $accountingType, 'accountingMode' => $accountingMode]);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	private function getYear(string $date): FinancialYear {
		return FinancialYearLib::getFinancialYearForDate($date, FinancialYearLib::getAll());
	}

	/** L'assujettissement de la structure à toute date, comme ClosingAccrualDeclaredTest : la déclaration le lit dans l'historique. */
	private function setHasVat(bool $hasVat): void {

		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->whereField('hasVat')->delete();

		// Écrite sans ConfigurationHistoryLib : le décor ne pose que la réponse à une date
		$eConfigurationHistory = new \structure\ConfigurationHistory([
			'structure' => $this->eStructure,
			'field' => 'hasVat',
			'value' => ['hasVat' => $hasVat],
			'effectiveAt' => '2000-01-01',
		]);

		\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

		// Sans `build()` : le décor bascule l'assujettissement sans la date d'effet que le formulaire exigerait
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

	/** Un bien reçu, livré et facturé le jour dit, sa taxe exigible à la livraison, rien de réglé. */
	private function createPurchase(string $date, array $properties = [], float $amountExcludingVat = 100.00): \invoicing\Invoicing {

		$vat = round($amountExcludingVat * 0.2, 2);

		$eInvoicing = $this->createInvoicingIn(round($amountExcludingVat + $vat, 2), 20.0, $properties + [
			'date' => $date,
			'vatDueDate' => $date,
			'paymentAmount' => 0.0,
		]);

		return \invoicing\InvoicingLib::getByIds([$eInvoicing['id']])->first();

	}

	/** Un justificatif d'achat lu, 120 € TTC à 20 %, comme ClosingAccrualDeclaredTest le pose. */
	private function createProof(string $date): \proof\Proof {

		$eProof = new \proof\Proof([
			'fileName' => 'facture-decor-'.uniqid().'.pdf',
			'type' => \proof\Proof::PDF,
			'size' => 1000,
			'files' => 1,
			'status' => \proof\Proof::ACTIVE,
			'retentionDate' => \Clock::date(),
			'expiresAt' => \proof\ProofLib::getExpiresAt(\structure\Structure::getConnected(), \Clock::date()),
			'reading' => \proof\Proof::READ,
			'readAt' => \Clock::datetime(),
			'direction' => \proof\Proof::IN,
			'thirdPartyName' => NULL,
			'number' => NULL,
			'date' => $date,
			'amount' => 120.00,
			'vatByRate' => [['rate' => 20, 'base' => 100.00, 'amount' => 20.00]],
			'currency' => 'EUR',
			'thirdParty' => new \thirdParty\ThirdParty(),
			'invoicing' => new \invoicing\Invoicing(),
			'createdAt' => \Clock::datetime(),
		]);

		// Sans `ProofLib::create()` ni `build()` : le dépôt exige ses fichiers et pousse la lecture dans la file, le cas veut
		// un justificatif déjà lu
		\proof\Proof::model()->insert($eProof);

		return $eProof;

	}

	/** Le règlement rapproché d'un virement du jour dit. */
	private function pay(\invoicing\Invoicing $eInvoicing, float $amount, string $date): void {

		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, $amount, 'Virement fournisseur du décor', $date);

		$this->createPaymentOnInvoicing($eInvoicing, $amount, $eCashflow, ['paidAt' => $date]);

	}

	/** Un règlement par virement du jour dit, importé au journal avec les règlements du mois : l'empreinte de sa pièce, NULL si l'import ne l'a pas pris. */
	private function payAndImport(\invoicing\Invoicing $eInvoicing, float $amount, string $date): ?string {

		$this->setClock($date.' 18:00:00');

		$this->pay($eInvoicing, $amount, $date);

		$this->setAdminOnline();
		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoicing', substr($date, 0, 7).'-01', $this->getRegister(), \invoicing\Invoicing::IN);

		$hash = \payment\Payment::model()->select('accountingHash')->whereInvoicing($eInvoicing)->sort(['id' => SORT_DESC])->get()['accountingHash'] ?? NULL;

		return $this->assertDecorPresent($hash !== NULL, 'le règlement du '.$date.' entre') ? $hash : NULL;

	}

	/**
	 * La CA3 de novembre 2026, déposée le jour dit, comme ClosingAccrualDeclaredTest la dépose : les déclarations de la
	 * période posées par la structure de référence partent d'abord.
	 */
	private function depositNovember(string $declaredAt = '2026-12-10 10:00:00', string $after = '2026-12-20 10:00:00'): void {

		$this->setClock($declaredAt);
		$this->setAdminOnline();

		foreach(\vat\Declaration::model()->select('id')->whereFrom('2026-11-01')->whereTo('2026-11-30')->getCollection() as $eDeclarationExisting) {
			\vat\DeclarationLib::delete($eDeclarationExisting);
		}

		$eFinancialYear = $this->getYear('2026-11-30');

		// Posée sans build(), comme ClosingAccrualDeclaredTest : ce cas ne regarde que la trace que le dépôt écrit
		$eDeclaration = new \vat\Declaration([
			'from' => '2026-11-01',
			'to' => '2026-11-30',
			'limit' => '2026-12-19',
			'status' => \vat\Declaration::DRAFT,
			'cerfa' => \vat\Declaration::CA3,
			'cerfaYear' => 2026,
			'financialYear' => $eFinancialYear,
			'data' => [],
			'collectedData' => \vat\DeclarationPurchaseLib::getCollectedTaken($this->eStructure, $eFinancialYear, \vat\VatLib::getSearchForPeriod('2026-11-01', '2026-11-30')),
		]);

		\vat\DeclarationLib::create($eDeclaration);
		\vat\DeclarationLib::declare($eDeclaration);

		$this->setClock($after);

	}

	private function getTrace(\invoicing\Invoicing $eInvoicing): \vat\DeclarationPurchase {

		return \vat\DeclarationPurchase::model()
			->select(\vat\DeclarationPurchase::getSelection())
			->whereInvoicing($eInvoicing)
			->get();

	}

	private function requireTrace(\invoicing\Invoicing $eInvoicing): bool {
		return $this->assertDecorPresent(($this->getTrace($eInvoicing)['hash'] ?? NULL) !== NULL, 'la CA3 de novembre trace la facture et écrit sa constatation');
	}

	/** Les lignes de la constatation qui nomment la facture, soldées par libellé de compte, débit positif. */
	private function aggregateFinding(string $hash, \invoicing\Invoicing $eInvoicing): array {

		$aggregate = [];

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'amount', 'type'])
			->whereHash($hash)
			->whereDescription('LIKE', '%'.$eInvoicing['number'].'%')
			->getCollection();

		foreach($cOperation as $eOperation) {
			$aggregate[$eOperation['accountLabel']] = round(($aggregate[$eOperation['accountLabel']] ?? 0.0) + match($eOperation['type']) {
				\journal\Operation::DEBIT => (float)$eOperation['amount'],
				\journal\Operation::CREDIT => -(float)$eOperation['amount'],
			}, 2);
		}

		return $aggregate;

	}

	/** Ce que la déclaration lit de décembre 2027 : le contrôle de la période, la CA3 et la CA12. */
	private function measureVat(): array {

		$eFinancialYear = $this->getFinancialYear();
		$search = \vat\VatLib::getSearchForPeriod('2027-12-01', '2027-12-31');
		$context = \vat\VatLib::getContext($this->getStructureAccounting(), $eFinancialYear, $search, 2);

		return [
			'sales' => $context['sales'],
			'taxes' => $context['taxes'],
			'ca3' => \vat\Ca3_2027Lib::getCollected($context, 2),
			'ca12' => \vat\Ca12_2025Lib::getCollected($context, 2),
		];

	}

	/** Les cases que la comptabilité donne à chaque CA3 mensuelle de 2027 et à la CA12 de l'année 2027. */
	private function measureVatYear(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$measures = [];

		for($month = 1; $month <= 12; $month++) {

			$from = sprintf('2027-%02d-01', $month);
			$search = \vat\VatLib::getSearchForPeriod($from, date('Y-m-t', strtotime($from)));

			$measures['ca3 '.$from] = \vat\Ca3_2027Lib::getCollected(\vat\VatLib::getContext($eStructure, $eFinancialYear, $search, 2), 2);

		}

		$search = \vat\VatLib::getSearchForPeriod('2027-01-01', '2027-12-31');

		$measures['ca12 2027'] = \vat\Ca12_2025Lib::getCollected(\vat\VatLib::getContext($eStructure, $eFinancialYear, $search, 2), 2);

		return $measures;

	}

	/**
	 * La clôture de 2026 puis l'ouverture de 2027 telles que l'écran les passe : la clôture numérote les écritures de
	 * 2026, l'ouverture (`FinancialYearLib::openFinancialYear()`, puis `OpeningLib::open()`) reporte les soldes, extourne
	 * les journaux cochés et date l'ouverture. Le journal des extournes est coché d'office à l'écran ; décoché, la
	 * constatation de 2026 reste au 401 par les à-nouveaux.
	 */
	private function closeAndOpen(bool $isReversableChecked = TRUE): void {

		$eFinancialYearPrevious = $this->getYear('2026-12-31');

		\journal\OperationLib::setNumbers($eFinancialYearPrevious);

		// Sans `build()` ni la clôture entière : le cas ne regarde que l'ouverture qui suit un exercice clos
		FinancialYear::model()->whereId($eFinancialYearPrevious['id'])->update(['status' => FinancialYear::CLOSE, 'closeDate' => '2027-01-05']);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->setAdminOnline();

		$journalCodes = $isReversableChecked ? [(string)\journal\JournalCodeLib::askReversable()['id']] : [];

		FinancialYearLib::openFinancialYear($this->getYear('2027-12-31'), $journalCodes);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Le groupe que l'ouverture de 2027 a écrit pour extourner la constatation de 2026, NULL si elle ne l'a pas écrit. */
	private function getReversalHash(): ?string {

		$hashes = \journal\Operation::model()
			->select('hash')
			->whereFinancialYear($this->getYear('2027-12-31'))
			->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL.\journal\JournalSetting::HASH_LETTER_RETAINED)
			->group('hash')
			->getColumn('hash');

		return $hashes[0] ?? NULL;

	}

	/**
	 * Les lignes d'un groupe d'écritures, comptées, et soldées par libellé de compte, débit positif.
	 *
	 * @return array{lines: int, balances: array<string, float>}
	 */
	private function aggregateGroup(string $hash): array {

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'amount', 'type'])
			->whereHash($hash)
			->getCollection();

		$balances = [];

		foreach($cOperation as $eOperation) {
			$balances[$eOperation['accountLabel']] = round(($balances[$eOperation['accountLabel']] ?? 0.0) + match($eOperation['type']) {
				\journal\Operation::DEBIT => (float)$eOperation['amount'],
				\journal\Operation::CREDIT => -(float)$eOperation['amount'],
			}, 2);
		}

		return ['lines' => $cOperation->count(), 'balances' => $this->sortByAccount($balances)];

	}

	/** Les écritures de l'exercice qui porte le jour, à-nouveaux compris, ou ses à-nouveaux seuls, soldées par libellé de compte, débit positif. */
	private function aggregateYear(string $date, bool $isOpeningOnly = FALSE): array {

		$aggregate = [];

		foreach(\journal\Operation::model()
			->select(['accountLabel', 'amount', 'type'])
			->whereFinancialYear($this->getYear($date))
			->whereIsOpening(TRUE, if: $isOpeningOnly)
			->getCollection() as $eOperation) {
			$aggregate[$eOperation['accountLabel']] = round(($aggregate[$eOperation['accountLabel']] ?? 0.0) + match($eOperation['type']) {
				\journal\Operation::DEBIT => (float)$eOperation['amount'],
				\journal\Operation::CREDIT => -(float)$eOperation['amount'],
			}, 2);
		}

		return $this->sortByAccount($aggregate);

	}

	/** @param list<array<string, float>> $aggregates */
	private function sum(array $aggregates): array {

		$sum = [];

		foreach($aggregates as $aggregate) {
			foreach($aggregate as $label => $amount) {
				$sum[$label] = round(($sum[$label] ?? 0.0) + $amount, 2);
			}
		}

		return $this->sortByAccount($sum);

	}

	/** Les soldes par classe donnée, zéro si aucun compte ne la porte, triés par compte. */
	private function only(array $aggregate, array $classes): array {

		$balances = [];

		foreach($classes as $class) {

			$balances[$this->label($class)] = 0.0;

			foreach($aggregate as $label => $amount) {
				if(str_starts_with((string)$label, $class)) {
					$balances[$this->label($class)] = round($balances[$this->label($class)] + $amount, 2);
				}
			}

		}

		return $this->sortByAccount($balances);

	}

	/** @param array<string, float> $byClass */
	private function byAccount(array $byClass): array {

		$byAccount = [];

		foreach($byClass as $class => $amount) {
			$byAccount[$this->label((string)$class)] = $amount;
		}

		return $this->sortByAccount($byAccount);

	}

	private function sortByAccount(array $byAccount): array {

		ksort($byAccount, SORT_STRING);

		return $byAccount;

	}

	/** @param list<array> $candidates */
	private function checkAll(array $candidates): array {
		return array_map(fn(array $candidate) => ['isChecked' => TRUE] + $candidate, $candidates);
	}

	private function getCandidates(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		return ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear));

	}

	/** Ce que l'écran de l'exercice du jour reçoit des pièces anciennes qu'il ne propose pas. */
	private function getExcluded(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		return ClosingAccrualLib::getCandidatesWithExcluded($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear))['excluded'];

	}

	/**
	 * Un groupe tel que l'import d'un FEC le pose, sans le fichier : le cas ne regarde que ce que la clôture d'un exercice
	 * suivant en lit. Il s'écrit comme `ImportLib::treatImport()` l'écrit, par `OperationLib::createCollection()` sans
	 * build(), qui refuserait l'exercice 2025 clos du décor et ne construit pas `isOpening` : l'import pose les deux.
	 *
	 * @param list<array{0: string, 1: string, 2: float}> $lines Classe, sens, montant
	 */
	private function createCabinetGroup(string $date, array $lines, bool $isOpening = FALSE): void {

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		$cOperation = new \Collection();

		foreach($lines as [$class, $type, $amount]) {
			$cOperation->append(new \journal\Operation([
				'hash' => $hash,
				'financialYear' => $this->getYear($date),
				'journalCode' => $eJournalCode,
				'accountNumber' => $class,
				'accountLabel' => $this->label($class),
				'date' => $date,
				'description' => 'Écriture du cabinet',
				'type' => $type,
				'amount' => $amount,
				'isOpening' => $isOpening,
			]));
		}

		\journal\OperationLib::createCollection($cOperation);

	}

	private function findCandidate(string $source, int $id): ?array {

		foreach($this->getCandidates() as $candidate) {

			if($candidate['source'] === $source and $candidate['id'] === $id) {
				return $candidate;
			}

		}

		return NULL;

	}

	/** La candidate de la pièce, que le cas exige proposée. */
	private function getCandidate(string $source, int $id): array {

		$candidate = $this->findCandidate($source, $id);

		$this->assertDecorPresent($candidate !== NULL, 'la pièce '.$source.' '.$id.' est proposée');

		return $candidate ?? [];

	}

	/**
	 * Les candidates des pièces données, dans l'ordre de la liste.
	 *
	 * @param list<array{0: string, 1: int}> $pieces
	 */
	private function getCase(array $pieces): array {

		$keys = array_map(fn(array $piece) => $piece[0].' '.$piece[1], $pieces);

		return array_values(array_filter($this->getCandidates(), fn(array $candidate) => in_array($candidate['source'].' '.$candidate['id'], $keys, TRUE)));

	}

	/**
	 * La liste réduite à ce qui nomme chaque pièce, dans son ordre.
	 *
	 * @return list<string>
	 */
	private function getKeys(array $candidates): array {
		return array_values(array_map(fn(array $candidate) => $candidate['source'].' '.$candidate['id'], $candidates));
	}

	/** Les groupes de l'écran, tels que la page les prépare pour les seules candidates données. */
	private function getScreenData(array $candidates): array {

		$eFinancialYear = $this->getFinancialYear();
		$cAccount = \account\AccountLib::deferred($this->getStructureAccounting(), $eFinancialYear);

		$check = [
			'candidates' => $candidates,
			'manualCandidates' => [],
			'cOperationWritten' => new \Collection(),
		] + ClosingAccrualLib::getEntryData($candidates, [], new \Collection(), $cAccount, $eFinancialYear);

		return ClosingAccrualLib::getScreenData($eFinancialYear, $check);

	}

	/** Les lignes d'écriture lues compte, sens et montant, triées par compte. */
	private function getLines(array $candidates): array {

		$lines = ClosingAccrualLib::getEntryLines($candidates, $this->getAccounts(), $this->getFinancialYear());

		$summary = array_map(fn(array $line) => $line['accountLabel'].' '.match($line['type']) {
			\journal\Operation::DEBIT => 'D',
			\journal\Operation::CREDIT => 'C',
		}.' '.(float)$line['amount'], $lines);

		sort($summary);

		return $summary;

	}

	/** Le geste de la page : le groupe des seules candidates données, écrit par writeEntry(). */
	private function writeClosing(array $candidates): void {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		$entry = ClosingAccrualLib::getEntryData($candidates, [], new \Collection(), $cAccount, $eFinancialYear)['entry'];

		ClosingAccrualLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL),
			$candidates,
			$entry,
			'Constatation du décor'
		);

	}

	private function getClosingHash(): ?string {
		return ReconciliationLib::getEntryHash(ReconciliationLib::getByCheck($this->getFinancialYear(), ReconciliationLib::CHECK_ACCRUAL));
	}

	private function label(string $class): string {
		return \account\AccountLabelLib::pad($class);
	}

}
?>
