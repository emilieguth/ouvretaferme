<?php
namespace financialYear;

/**
 * Le registre des contrôles de clôture : ClosingLib::getChecks(), getRecloseChecks() et
 * summarizeChecks().
 *
 * Ces trois fonctions décident de ce qui bloque une clôture, opération définitive. Elles ne font
 * aucune requête : tout leur arrive par un tableau préparé par la page. Le test les prend donc
 * telles quelles, en mémoire, sans base ni structure réelle. C'est ce qui permet de décrire des
 * situations qu'aucune ferme de dev ne présente forcément, et de fixer les cas de bord plutôt que
 * de constater ce que rend la donnée du jour.
 *
 * Lancement : dev/test package=financialYear file=ClosingChecks
 */
class ClosingChecksTest extends \Test {

	private \structure\Structure $eStructure;

	public function init() {

		$this->eStructure = new \structure\Structure([
			'id' => 1,
			'type' => \structure\Structure::PRODUCER,
			// Le point des taux de TVA lit la grille de la zone, que le code postal distingue en France
			'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
			'legalPostcode' => NULL,
		]);

		// getChecks() fabrique des URL, dont certaines retombent sur la structure connectée
		\structure\Structure::setConnected($this->eStructure);

	}

	private function financialYear(string $accountingType = FinancialYear::ACCRUAL, bool $isIndividual = TRUE, string $accountingMode = FinancialYear::ACCOUNTING, bool $hasOpeningBalance = FALSE): FinancialYear {

		return new FinancialYear([
			'id' => 1,
			'startDate' => '2025-01-01',
			'endDate' => '2025-12-31',
			'accountingType' => $accountingType,
			'accountingMode' => $accountingMode,
			'legalCategory' => $isIndividual ? \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL : 6598,
			// Le nombre d'avis MSA attendus est lu sur l'exercice : sans lui, chaque assertion laissait
			// un avertissement PHP, et un exercice réel le porte toujours.
			'associates' => 1,
			'hasOpeningBalance' => $hasOpeningBalance,
		]);

	}

	/**
	 * Les libellés ne sont plus portés par le point : ClosingLib rend des états, FinancialYearUi en
	 * tire les phrases. Les tests qui vérifient ce qui est écrit passent donc par le résolveur.
	 */
	private function title(array $check, string $accountingType = FinancialYear::ACCRUAL, bool $isIndividual = TRUE): string {

		return FinancialYearUi::getCheckTitle($check, $this->financialYear($accountingType, $isIndividual));

	}

	private function detail(array $check): ?string {

		return FinancialYearUi::getCheckDetail($check, $this->financialYear());

	}

	private function getChecks(array $data, string $accountingType = FinancialYear::ACCRUAL, bool $isIndividual = TRUE, string $accountingMode = FinancialYear::ACCOUNTING): array {

		return ClosingLib::getChecks($this->eStructure, $this->financialYear($accountingType, $isIndividual, $accountingMode), $data);

	}

	/** Un exercice qu'on peut clôturer sans rien faire. */
	/** Le rapprochement des cessions, dans l'état qu'on lui demande. */
	private static function reconciliation(int $complete = 0, \Collection $orphanOperations = new \Collection(), \Collection $orphanAssets = new \Collection(), \Collection $pendingAssets = new \Collection(), array $matches = []): array {

		return [
			'complete' => $complete,
			// Le décompte que l'écran affiche : une paire appariée est une seule vente à compléter.
			'toComplete' => $orphanOperations->count() + ($orphanAssets->count() - count($matches)) + $pendingAssets->count(),
			'orphanOperations' => $orphanOperations,
			'orphanAssets' => $orphanAssets,
			'pendingAssets' => $pendingAssets,
			'eFinancialYearDisposal' => new \financialYear\FinancialYear(),
			'matches' => $matches,
		];

	}

	private function cleanData(): array {

		return [
			'nOperationWithoutDocument' => 0,
			'cOperationWithoutDocument' => new \Collection(),
			'nOperationUnbalanced' => 0,
			'nOperationUnbalancedFecImport' => 0,
			'nOperationVatRate' => 0,
			'fuelFullyDeducted' => [],
			'proofMissingCumul' => 0.0,
			'proofMissingThreshold' => 2000,
			'membersAccount' => 0.0,
			'waitingAccounts' => [],
			'otherThirdPartyAccounts' => [],
			'internalAccount' => [],
			'hasCashRegister' => TRUE,
			'nAccrualDocumentToImport' => 0,
			'nPassWalletDebitToImport' => 0,
			// Un exercice qui porte des écritures : c'est ce qui distingue un oubli de saisie d'un
			// exercice qu'on vient d'ouvrir, et le point des cotisations s'appuie dessus.
			'nOperation' => 120,
			'cFinancialYearPreviousOpen' => new \Collection(),
			'cRegisterToClose' => new \Collection(),
			'cCashToImport' => new \Collection(),
			'cCashInactive' => new \Collection(),
			'cRegister' => new \Collection(),
			'cashClosingBalances' => [],
			'isBalanced' => TRUE,
			'debtTerm' => NULL,
			'trialBalanceBank' => [],
			'trialBalanceBankTotal' => 0.0,
			'trialBalanceLoan' => [],
			'trialBalanceLoanTotal' => 0.0,
			'loanSchedule' => [],
			'trialBalanceVat' => [],
			'trialBalanceSocial' => [],
			'trialBalanceEmployeeSocial' => [],
			'trialBalanceSaleBreakdown' => NULL,
			// Assujettie et déclarant au trimestre : la CA3, dont les numéros de ligne guident la saisie.
			'hasVat' => TRUE,
			'vatCerfa' => \vat\Declaration::CA3,
			// Aucune déclaration menée à son terme : le sort du crédit reste à dire, et l'écran demande
			// plutôt que de supposer.
			'eVatDeclaration' => new \vat\Declaration(),
			'cReconciliationVat' => new \Collection(),
			'cFileVat' => new \Collection(),
			'cReconciliationAccrual' => new \Collection(),
			'cOperationAccrual' => new \Collection(),
			'eJournalCodeAccrual' => new \journal\JournalCode(),
			'cReconciliationDeferral' => new \Collection(),
			'cOperationDeferral' => new \Collection(),
			'cDeferralWritten' => new \Collection(),
			'cReconciliationSocial' => new \Collection(),
			'cReconciliationLoan' => new \Collection(),
			'cFileSocial' => new \Collection(),
			'cFileLoan' => new \Collection(),
			'cCashflowBank' => new \Collection(),
			'cReconciliationBank' => new \Collection(),
			'cFileBank' => new \Collection(),
			'cBankAccount' => new \Collection(),
			'cAccountPlan' => new \Collection(),
			'socialDebtAccount' => [],
			'loanInterestsAccount' => [],
			'loanInsuranceAccount' => [],
			'associateAccounts' => new \Collection(),
			'overdueThirdParties' => [],
			'accrualCandidates' => [],
			'accrualExcluded' => [],
			'deferralCandidates' => [],
			'deferralExcluded' => [],
			'cOperationMissingAsset' => new \Collection(),
			'cOperationPotentialAsset' => new \Collection(),
			'cOperationManualAmortization' => new \Collection(),
			'cOperationManualDepreciation' => new \Collection(),
			'cAssetResumed' => new \Collection(),
			'cAssetStarted' => new \Collection(),
			'hasAmortizationToWrite' => TRUE,
			'hasDepreciationToWrite' => TRUE,
			'brutDiscrepancies' => [],
			'cAssetGrant' => new \Collection(),
			'grantDiscrepancies' => [],
			'amortizationDiscrepancies' => [],
			'disposalReconciliation' => self::reconciliation(),
			'orphanExcessBalance' => 0.0,
			'cAssetExcessMissing' => new \Collection(),
			'stockAccounts' => [],
			'unallocatedResult' => [],
			'allocationDeadline' => '2026-07-01',
			'allocationResult' => 0.0,
			'allocationCanRecord' => TRUE,
			'eFinancialYearPreviousForAllocation' => new FinancialYear(['startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'status' => FinancialYear::CLOSE, 'closeDate' => '2026-03-31', 'accountingMode' => FinancialYear::ACCOUNTING]),
			'cJournalCodeBilan' => new \Collection(),
			'cashBalance' => 0.0,
			'cashSales' => 0.0,
			'cashCountBalances' => [],
			'cashCreditAccounts' => [],
			'cashLedgerAccounts' => [],
			'isCashLedgerOpeningFromClosing' => FALSE,
			'abnormalBalances' => [],
			'abnormalFrozen' => ['suppliers' => 0, 'customers' => 0],
			'capitalUncalled' => [],
			'equityHalfCapital' => NULL,
			'cAssetInProgress' => new \Collection(),
			'cOperationDeposit' => new \Collection(),
			'payroll' => NULL,
			'trialBalanceAssociateAccount' => [],
			'trialBalanceDeposit' => [],
			'trialBalancePayroll' => [],
			'trialBalancePlacement' => [],
			'trialBalanceLoanInterest' => [],
			'loanInterestTotal' => 0.0,
			'cReconciliationLoanInterest' => new \Collection(),
			'cReconciliationAssociateAccount' => new \Collection(),
			'cFileAssociateAccount' => new \Collection(),
			'cReconciliationDeposit' => new \Collection(),
			'cFileDeposit' => new \Collection(),
			'cReconciliationPayroll' => new \Collection(),
			'cFilePayroll' => new \Collection(),
			'cReconciliationPlacement' => new \Collection(),
			'cFilePlacement' => new \Collection(),
			'cOperationOtherResult' => new \Collection(),
			'cOperationExceptionalClosed' => new \Collection(),
			'fees' => [],
			'provisionRisks' => [],
			'provisionRegulated' => [],
			'cAssetOnRegister' => new \Collection(),
			'periodicCharges' => ['months' => [], 'accounts' => [], 'charts' => [], 'isComputed' => FALSE],
			'privateShare' => NULL,
			'selfConsumption' => NULL,
			'previousVariations' => NULL,
			'cOperationAssetSupplier' => new \Collection(),
			'ownerMovements' => [],
			'otherSocialAccounts' => [],
		];

	}

	/** Un solde tel que le rend TrialBalanceLib::extractByAccounts(). */
	private function accountBalance(string $accountLabel, string $description, float $debit = 0.0, float $credit = 0.0): array {

		return [$accountLabel => [
			'account' => mb_substr($accountLabel, 0, 3),
			'accountDetail' => $accountLabel,
			'debit' => $debit,
			'credit' => $credit,
			'accountLabel' => $description,
		]];

	}

	/** Un compte d'emprunt, avec son à-nouveau tel que le pose TrialBalanceLib::fillOpening(). */
	private function loanBalance(string $accountLabel, float $credit, float $debit = 0.0, float $opening = 0.0): array {

		$balance = $this->accountBalance($accountLabel, 'Emprunts auprès des établissements de crédit', debit: $debit, credit: $credit);
		$balance[$accountLabel] += ['opening' => $opening, 'openingDebit' => max(0.0, -$opening)];

		return $balance;

	}

	/**
	 * Un compte de stock tel que le rend OperationLib::getStockAccounts().
	 *
	 * Le total suit la convention du fichier voisin : négatif pour un solde débiteur, ce qu'est un
	 * stock à l'actif.
	 */
	private function stockAccount(string $accountLabel, float $opening, int $movements = 0): array {

		return [$accountLabel => new \AnonymousElement([
			'accountLabel' => $accountLabel,
			'total' => $opening,
			'movements' => $movements,
		])];

	}

	/** Un exercice où chaque contrôle a de la matière, avec des poids volontairement distincts. */
	/**
	 * L'exercice se clôture après ceux qui le précèdent, sans quoi son bilan d'ouverture repose
	 * sur un bilan de clôture qui peut encore bouger. Un exercice antérieur vide, tel qu'en laisse
	 * l'import d'une comptabilité, bloque autant qu'un exercice plein.
	 */
	public function testPreviousFinancialYearMustBeClosed(): void {

		$check = $this->getCheck($this->getChecks($this->cleanData()), 'previousFinancialYear');
		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'], 'conforme sans exercice antérieur ouvert');
		$this->assertEquals(NULL, $check['url'], 'et sans bouton');

		$eFinancialYear2023 = new FinancialYear(['id' => 8, 'startDate' => '2023-01-01', 'endDate' => '2023-12-31', 'status' => FinancialYear::OPEN]);
		$eFinancialYear2024 = new FinancialYear(['id' => 9, 'startDate' => '2024-01-01', 'endDate' => '2024-12-31', 'status' => FinancialYear::OPEN]);

		$data = $this->cleanData();
		$data['cFinancialYearPreviousOpen'] = new \Collection([9 => $eFinancialYear2024, 8 => $eFinancialYear2023]);

		$checks = $this->getChecks($data);
		$check = $this->getCheck($checks, 'previousFinancialYear');

		$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'], 'bloquant avec des exercices antérieurs ouverts');
		$this->assertEquals(2, $check['weight'], 'un poids par exercice');
		$this->assertEquals(\structure\StructureUi::urlFinancialYear($eFinancialYear2023, $this->eStructure).'/etats-financiers/', $check['url'], 'mène à la synthèse du plus ancien, qui se clôture en premier, même lu du plus récent au plus ancien');
		$this->assertTrue(str_contains($this->title($check), 'antérieurs'), 'le libellé parle des exercices au pluriel');

		$data['cFinancialYearPreviousOpen'] = new \Collection([9 => $eFinancialYear2024]);
		$check = $this->getCheck($this->getChecks($data), 'previousFinancialYear');
		$this->assertTrue(str_contains($this->title($check), '2024'), 'un seul exercice : le libellé le nomme');

	}

	private function dirtyData(): array {

		return [
			'nOperationWithoutDocument' => 12,
			'cOperationWithoutDocument' => new \Collection(),
			'nOperationUnbalanced' => 3,
			'nOperationUnbalancedFecImport' => 0,
			'nOperationVatRate' => 0,
			'fuelFullyDeducted' => [],
			'proofMissingCumul' => 2450.0,
			'proofMissingThreshold' => 2000,
			'membersAccount' => 0.0,
			'waitingAccounts' => [
				'47100000' => new \AnonymousElement(['accountLabel' => '47100000', 'total' => -250.0]),
				'47200000' => new \AnonymousElement(['accountLabel' => '47200000', 'total' => 250.0]),
			],
			// Un 46 qui n'a rien reçu depuis l'ouverture, comme celui que la mesure a trouvé sur une structure
			'otherThirdPartyAccounts' => [
				'46000100' => new \AnonymousElement(['accountLabel' => '46000100', 'description' => "Débiteurs divers et créditeurs divers", 'total' => 625.79, 'operations' => 0]),
			],
			'internalAccount' => [
				'58000000' => new \AnonymousElement(['accountLabel' => '58000000', 'total' => 40.0]),
			],
			'hasCashRegister' => TRUE,
			'nAccrualDocumentToImport' => 0,
			'nPassWalletDebitToImport' => 0,
			// Un exercice qui porte des écritures : c'est ce qui distingue un oubli de saisie d'un
			// exercice qu'on vient d'ouvrir, et le point des cotisations s'appuie dessus.
			'nOperation' => 120,
			'cFinancialYearPreviousOpen' => new \Collection([9 => new FinancialYear(['id' => 9, 'startDate' => '2024-01-01', 'endDate' => '2024-12-31', 'status' => FinancialYear::OPEN])]),
			'cRegisterToClose' => new \Collection([1 => new \AnonymousElement(['id' => 1, 'closedAt' => NULL])]),
			'cCashToImport' => new \Collection([new \AnonymousElement(['register' => new \AnonymousElement(['id' => 1]), 'operations' => 7])]),
			'cCashInactive' => new \Collection(),
			// Un vrai Register, et non un Element : withCashState() appelle acceptUpdateBalance(),
			// qui n'existe que sur le module et qui lit le moyen de paiement.
			'cRegister' => new \Collection([1 => new \cash\Register([
				'id' => 1,
				'closedAt' => NULL,
				'balance' => 120.50,
				'status' => \cash\Register::ACTIVE,
				'paymentMethod' => new \AnonymousElement(['fqn' => \payment\MethodLib::CASH]),
			])]),
			// Le solde à la fin de l'exercice, volontairement différent du solde courant ci-dessus :
			// c'est lui que l'écran doit annoncer, et une fixture égale ne le prouverait pas.
			'cashClosingBalances' => [1 => 95.00],
			'isBalanced' => FALSE,
			// Une part à plus d'un an que des écritures passées après la saisie ont mise au-dessus de son plafond
			'debtTerm' => ['beyond' => 12000.0, 'limit' => 10000.0, 'isOver' => TRUE],
			'trialBalanceBank' => [],
			'trialBalanceBankTotal' => 1234.56,
			'trialBalanceLoan' => $this->loanBalance('16410000', 74470.74),
			'trialBalanceLoanTotal' => -74470.74,
			'loanSchedule' => [],
			'trialBalanceVat' => $this->accountBalance('44571000', 'TVA collectée', credit: 1820.50),
			'trialBalanceSocial' => $this->accountBalance('64600000', 'Cotisations sociales personnelles de l\'exploitant', debit: 8926.00),
			'trialBalanceEmployeeSocial' => [],
			'trialBalanceSaleBreakdown' => NULL,
			// Assujettie et déclarant au trimestre : la CA3, dont les numéros de ligne guident la saisie.
			'hasVat' => TRUE,
			'vatCerfa' => \vat\Declaration::CA3,
			// Aucune déclaration menée à son terme : le sort du crédit reste à dire, et l'écran demande
			// plutôt que de supposer.
			'eVatDeclaration' => new \vat\Declaration(),
			'cReconciliationVat' => new \Collection(),
			'cFileVat' => new \Collection(),
			'cReconciliationAccrual' => new \Collection(),
			'cOperationAccrual' => new \Collection(),
			'eJournalCodeAccrual' => new \journal\JournalCode(),
			'cReconciliationDeferral' => new \Collection(),
			'cOperationDeferral' => new \Collection(),
			'cDeferralWritten' => new \Collection(),
			'cReconciliationSocial' => new \Collection(),
			'cReconciliationLoan' => new \Collection(),
			'cFileSocial' => new \Collection(),
			'cFileLoan' => new \Collection(),
			'cCashflowBank' => new \Collection(),
			'cReconciliationBank' => new \Collection(),
			'cFileBank' => new \Collection(),
			'cBankAccount' => new \Collection(),
			'cAccountPlan' => new \Collection(),
			'socialDebtAccount' => [],
			'loanInterestsAccount' => [],
			'loanInsuranceAccount' => [],
			'associateAccounts' => new \Collection([new \AnonymousElement(['amount' => 500.0, 'debitMax' => 500.0, 'debitMaxDate' => '2025-12-31'])]),
			'overdueThirdParties' => $this->overdueThirdParties(),
			'accrualCandidates' => [$this->accrualCandidate()],
			'accrualExcluded' => [],
			'deferralCandidates' => [$this->deferralCandidate()],
			'deferralExcluded' => [],
			'cOperationMissingAsset' => new \Collection([new \AnonymousElement(['id' => 1]), new \AnonymousElement(['id' => 2])]),
			'cOperationPotentialAsset' => new \Collection([new \AnonymousElement(['id' => 3, 'amount' => 3425.0])]),
			'cOperationManualAmortization' => new \Collection([new \AnonymousElement(['id' => 4])]),
			'cOperationManualDepreciation' => new \Collection([new \AnonymousElement(['id' => 5])]),
			'cAssetResumed' => new \Collection([new \AnonymousElement(['id' => 6])]),
			'cAssetStarted' => new \Collection([new \AnonymousElement(['id' => 7, 'isGrant' => FALSE])]),
			'hasAmortizationToWrite' => TRUE,
			'hasDepreciationToWrite' => TRUE,
			'brutDiscrepancies' => [
				'215' => ['register' => 12000.0, 'journal' => 10000.0, 'gap' => 2000.0],
			],
			'cAssetGrant' => new \Collection(),
			'grantDiscrepancies' => [
				'131' => ['register' => 0.0, 'journal' => 12076.13, 'gap' => -12076.13],
			],
			'amortizationDiscrepancies' => [
				'215' => ['register' => 34673.23, 'journal' => 45264.40, 'gap' => -10591.17],
			],
			'orphanExcessBalance' => 1048.28,
			// 12 000 €, résiduelle 3 000 €, linéaire sur cinq ans : 2 400 € fiscaux contre 1 800 € comptables.
			'cAssetExcessMissing' => new \Collection([8 => new \asset\Asset(['id' => 8, 'description' => 'Pulvérisateur', 'excessMissing' => 600.0, 'isUpdatable' => TRUE])]),
			'stockAccounts' => $this->stockAccount('31100000', -2736.37),
			'unallocatedResult' => [],
			'allocationDeadline' => '2026-07-01',
			'allocationResult' => 0.0,
			'allocationCanRecord' => TRUE,
			'eFinancialYearPreviousForAllocation' => new FinancialYear(['startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'status' => FinancialYear::CLOSE, 'closeDate' => '2026-03-31', 'accountingMode' => FinancialYear::ACCOUNTING]),
			'cJournalCodeBilan' => new \Collection(),
			// 26 442,46 € en caisse pour 97 000 € de ventes : au-dessus des deux seuils à la fois.
			'cashBalance' => 26442.46,
			'cashSales' => 97000.0,
			'cashCountBalances' => [1 => 728.78],
			// Une seconde caisse créditrice, à côté de la première très remplie.
			'cashCreditAccounts' => [['accountLabel' => '53010000', 'total' => 35.00]],
			// Le cahier à 95 € au dernier jour, sans son solde initial de 60 € au grand livre
			'cashLedgerAccounts' => [['accountLabel' => '53100000', 'cRegister' => new \Collection([1 => new \cash\Register(['id' => 1])]), 'isShared' => FALSE, 'date' => '2026-12-31', 'registers' => [1 => 95.00], 'register' => 95.00, 'journal' => 35.00, 'pending' => 0.0, 'gap' => 60.00]],
			'isCashLedgerOpeningFromClosing' => FALSE,
			'abnormalBalances' => [
				['side' => \journal\ThirdPartyBalanceLib::SUPPLIER, 'accountLabel' => '40100000', 'eThirdParty' => new \thirdParty\ThirdParty(), 'thirdPartyKey' => '40100000', 'description' => 'Fournisseurs', 'total' => 20.10, 'hasEditable' => TRUE],
				['side' => \journal\ThirdPartyBalanceLib::CUSTOMER, 'accountLabel' => '41100000', 'eThirdParty' => new \thirdParty\ThirdParty(), 'thirdPartyKey' => '41100000', 'description' => 'Clients', 'total' => -24.00, 'hasEditable' => TRUE],
			],
			'abnormalFrozen' => ['suppliers' => 0, 'customers' => 0],
			// Le capital non appelé au crédit du 1011, sans rien au 109 en face.
			'capitalUncalled' => [['accountLabel' => '10110000', 'total' => 41368.37]],
			'equityHalfCapital' => NULL,
			'cAssetInProgress' => new \Collection([new \AnonymousElement(['id' => 8])]),
			'trialBalanceAssociateAccount' => [],
			'trialBalanceDeposit' => [],
			'trialBalancePayroll' => [],
			'trialBalancePlacement' => [],
			'trialBalanceLoanInterest' => [],
			'loanInterestTotal' => 0.0,
			'cReconciliationLoanInterest' => new \Collection(),
			'cReconciliationAssociateAccount' => new \Collection(),
			'cFileAssociateAccount' => new \Collection(),
			'cReconciliationDeposit' => new \Collection(),
			'cFileDeposit' => new \Collection(),
			'cReconciliationPayroll' => new \Collection(),
			'cFilePayroll' => new \Collection(),
			'cReconciliationPlacement' => new \Collection(),
			'cFilePlacement' => new \Collection(),
			'cOperationDeposit' => new \Collection([new \AnonymousElement(['id' => 9])]),
			'payroll' => [
				'current' => ['salary' => 50746.79, 'social' => 6243.96, 'rate' => 12.0],
				'previous' => NULL,
				'eFinancialYearPrevious' => new FinancialYear(),
				'due' => [],
				'advance' => [],
			],
			'cOperationOtherResult' => new \Collection([new \AnonymousElement(['accountLabel' => '65800000', 'operations' => 3, 'total' => 558.59])]),
			'cOperationExceptionalClosed' => new \Collection(),
			'fees' => [],
			'provisionRisks' => [],
			'provisionRegulated' => [],
			'cAssetOnRegister' => new \Collection(),
			// Une prime d'assurance sans écriture en novembre
			'periodicCharges' => [
				'months' => ['2025-01', '2025-02', '2025-03', '2025-04', '2025-05', '2025-06', '2025-07', '2025-08', '2025-09', '2025-10', '2025-11', '2025-12'],
				'accounts' => [[
					'accountLabel' => '61600000',
					'description' => 'Primes d\'assurance',
					'months' => ['2025-01' => 75.59, '2025-02' => 75.59, '2025-03' => 75.59, '2025-04' => 75.59, '2025-05' => 75.59, '2025-06' => 75.59, '2025-07' => 75.59, '2025-08' => 75.59, '2025-09' => 75.59, '2025-10' => 75.59, '2025-11' => 0.0, '2025-12' => 75.59],
					'max' => 75.59,
					'bars' => ['2025-01' => 1.0, '2025-02' => 1.0, '2025-03' => 1.0, '2025-04' => 1.0, '2025-05' => 1.0, '2025-06' => 1.0, '2025-07' => 1.0, '2025-08' => 1.0, '2025-09' => 1.0, '2025-10' => 1.0, '2025-11' => 0, '2025-12' => 1.0],
					'missing' => ['2025-11'],
					'total' => 831.49,
				]],
				'charts' => [
					'61600000' => [
						'months' => ['2025-01' => 75.59, '2025-02' => 75.59, '2025-03' => 75.59, '2025-04' => 75.59, '2025-05' => 75.59, '2025-06' => 75.59, '2025-07' => 75.59, '2025-08' => 75.59, '2025-09' => 75.59, '2025-10' => 75.59, '2025-11' => 0.0, '2025-12' => 75.59],
						'max' => 75.59,
						'bars' => ['2025-01' => 1.0, '2025-02' => 1.0, '2025-03' => 1.0, '2025-04' => 1.0, '2025-05' => 1.0, '2025-06' => 1.0, '2025-07' => 1.0, '2025-08' => 1.0, '2025-09' => 1.0, '2025-10' => 1.0, '2025-11' => 0, '2025-12' => 1.0],
						'missing' => ['2025-11'],
					],
				],
				'isComputed' => TRUE,
			],
			'privateShare' => NULL,
			'selfConsumption' => NULL,
			'previousVariations' => [
				'accounts' => [['accountLabel' => '61550000', 'description' => 'Entretien et réparations', 'total' => 4200.0, 'previous' => 1300.0, 'gap' => 2900.0]],
				'months' => 12,
				'isProrated' => FALSE,
				'eFinancialYearPrevious' => new FinancialYear(['startDate' => '2024-01-01', 'endDate' => '2024-12-31']),
			],
			'cOperationAssetSupplier' => new \Collection([new \journal\Operation(['id' => 10, 'type' => \journal\Operation::CREDIT, 'amount' => 12400.0, 'due' => 12400.0, 'hash' => 'ABCDEFGH', 'number' => NULL, 'vatDeclaration' => new \vat\Declaration(), 'financialYear' => new FinancialYear(['status' => FinancialYear::OPEN]), 'cOperationHash' => new \Collection()])]),
			'ownerMovements' => [
				'in' => ['operations' => 2, 'total' => 340.0, 'lines' => [['accountLabel' => '60', 'description' => 'Achats', 'operations' => 2, 'total' => 340.0]]],
			],
			'otherSocialAccounts' => [['accountLabel' => '43700000', 'total' => 527.78]],
		];

	}

	private function getCheck(array $checks, string $key): ?array {

		foreach($checks as $check) {
			if($check['key'] === $key) {
				return $check;
			}
		}

		return NULL;

	}

	/** Un exercice sans rien à traiter ne produit aucun point bloquant ni à vérifier. */
	public function testCleanFinancialYear(): void {

		$checks = $this->getChecks($this->cleanData());
		$summary = ClosingLib::summarizeChecks($checks);

		foreach($checks as $check) {
			$this->assertTrue(
				in_array($check['status'], [ClosingLib::STATUS_OK, ClosingLib::STATUS_INFO]),
				'point "'.$check['key'].'" conforme ou informatif'
			);
		}

		$this->assertEquals(0, $summary['blocking'], 'aucun point bloquant');
		$this->assertEquals([], $summary['watch'], 'aucun point à vérifier');
		$this->assertEquals(NULL, $summary['heaviest'], 'aucun point le plus lourd');

		// Le compte courant d'associé n'existe pas quand il n'y a pas d'associé
		$this->assertEquals(NULL, $this->getCheck($checks, 'associateAccount'), 'pas de compte courant d\'associé');

		// Les dotations saisies à la main ne produisent pas de point conforme : ne rien avoir saisi
		// est le cas normal, il n'y a rien à annoncer.
		$this->assertEquals(NULL, $this->getCheck($checks, 'manualAmortization'), 'pas de point sur les dotations manuelles');
		$this->assertEquals(NULL, $this->getCheck($checks, 'manualDepreciation'), 'ni sur les dépréciations manuelles');
		$this->assertEquals(NULL, $this->getCheck($checks, 'assetResumed'), 'ni sur les reprises incomplètes');
		$this->assertEquals(NULL, $this->getCheck($checks, 'assetStarted'), 'ni sur les fiches entrées sans historique');
		$this->assertEquals(NULL, $this->getCheck($checks, 'excessMissing'), 'ni sur le dérogatoire manquant');

	}

	/** Chaque situation à traiter produit bien son point, et rien ne se perd en route. */
	public function testDirtyFinancialYear(): void {

		$checks = $this->getChecks($this->dirtyData());
		$summary = ClosingLib::summarizeChecks($checks);

		$blocking = ['previousFinancialYear', 'unbalancedOperations', 'waitingAccount', 'cash', 'balance', 'debtBeyondOneYear', 'internalAccount'];

		foreach($blocking as $key) {
			$check = $this->getCheck($checks, $key);
			$this->assertDiffer(NULL, $check, 'point "'.$key.'" présent');
			$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'] ?? NULL, 'point "'.$key.'" bloquant');
		}

		$this->assertEquals(count($blocking), $summary['blocking'], 'décompte des points bloquants');

		$watch = ['document', 'associateAccount', 'missingAsset', 'assetBrut', 'assetAmortization', 'grantBrut', 'excessOrphan', 'excessMissing', 'hiddenAsset', 'proofMissing', 'manualAmortization', 'manualDepreciation', 'assetResumed', 'assetStarted', 'stock', 'cashHigh', 'abnormalBalance', 'capitalUncalled', 'assetInProgress', 'periodicCharge', 'previousVariation', 'assetSupplier', 'thirdPartyOther', 'cashCredit', 'cashLedger'];

		foreach($watch as $key) {
			$check = $this->getCheck($checks, $key);
			$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'] ?? NULL, 'point "'.$key.'" à vérifier');
		}

		$this->assertEquals(count($watch), count($summary['watch']), 'décompte des points à vérifier');

	}

	/**
	 * Le point du dérogatoire manquant porte la somme des fiches, et la coche « j'ai vérifié » est signée sur elle :
	 * une fiche de plus la fait tomber. 600 € par fiche : 12 000 € sur cinq ans au prix de revient fiscal, 9 000 €
	 * sur cinq ans en comptabilité (BOI-BIC-AMT-10-30-20 § 20).
	 */
	public function testExcessMissingSignedOnAmount(): void {

		$data = $this->dirtyData();

		$check = $this->getCheck($this->getChecks($data), 'excessMissing');

		$this->assertEquals(600.0, $check['amount'], 'le montant d\'une fiche');
		$this->assertEquals(ClosingLib::PHASE_INVENTORY, $check['phase'], 'à l\'inventaire');

		$signature = ClosingLib::getCheckSignature($check);

		$data['cAssetExcessMissing'][9] = new \asset\Asset(['id' => 9, 'description' => 'Herse', 'excessMissing' => 600.0, 'isUpdatable' => TRUE]);

		$check = $this->getCheck($this->getChecks($data), 'excessMissing');

		$this->assertEquals(1200.0, $check['amount'], 'la somme des deux fiches');
		$this->assertDiffer($signature, ClosingLib::getCheckSignature($check), 'une fiche de plus fait tomber la coche');

	}

	/**
	 * À l'engagement, une facture ou une vente laissée hors de l'exercice clos n'y entre plus : l'écran
	 * l'annonce sans bloquer, une facture saisie à la main ne devant pas être importée. En trésorerie, le
	 * règlement porte le produit, et le point n'existe pas.
	 */
	public function testAccrualImportWarnsOnlyAtAccrual(): void {

		$data = ['nAccrualDocumentToImport' => 3] + $this->cleanData();

		$check = $this->getCheck($this->getChecks($data), 'accrualImport');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'] ?? NULL, 'trois documents à importer avertissent sans bloquer');
		$this->assertEquals(3, $check['weight'] ?? NULL, 'le poids est le nombre de documents');
		$this->assertEquals("Importer 3 factures ou ventes en comptabilité", $this->title($check), 'le titre dit le geste');

		$check = $this->getCheck($this->getChecks($this->cleanData()), 'accrualImport');
		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'] ?? NULL, 'rien à importer, le point est conforme');

		$this->assertEquals(NULL, $this->getCheck($this->getChecks($data, FinancialYear::CASH), 'accrualImport'), 'en trésorerie, pas de point');

	}

	/**
	 * Le débit de cagnotte qui porte la part d'un abonnement et que l'import n'a pas écrit compte comme un document : la
	 * part livrée qu'aucun débit importé ne porte se constate au 4181, que l'ouverture suivante extourne, et le débit
	 * laissé hors de l'exercice clos n'y entre plus (`ResumeLib::countPassWalletDebitsToImport()`). En trésorerie, le
	 * 4181 se constate aussi, et le point ne naît que de ces débits.
	 */
	public function testAccrualImportCountsPassWalletDebits(): void {

		$data = ['nAccrualDocumentToImport' => 3, 'nPassWalletDebitToImport' => 2] + $this->cleanData();

		$check = $this->getCheck($this->getChecks($data), 'accrualImport');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'] ?? NULL, 'engagement : avertit sans bloquer, comme un document');
		$this->assertEquals(5, $check['count'] ?? NULL, 'engagement : les débits s\'ajoutent aux documents');
		$this->assertEquals("Importer 3 factures ou ventes et 2 règlements par la cagnotte en comptabilité", $this->title($check), 'engagement : le titre nomme les deux natures');

		$data = ['nPassWalletDebitToImport' => 2] + $this->cleanData();

		$check = $this->getCheck($this->getChecks($data), 'accrualImport');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'] ?? NULL, 'engagement : deux débits seuls avertissent');
		$this->assertEquals(2, $check['weight'] ?? NULL, 'engagement : le poids compte les débits');
		$this->assertEquals("Importer 2 règlements par la cagnotte en comptabilité", $this->title($check), 'engagement : le titre ne nomme que les règlements');
		$this->assertEquals("Importer 1 règlement par la cagnotte en comptabilité", $this->title($this->getCheck($this->getChecks(['nPassWalletDebitToImport' => 1] + $this->cleanData()), 'accrualImport')), 'engagement : au singulier pour un seul');
		$this->assertEquals("Après la clôture, vous ne pourrez plus importer les règlements par la cagnotte de cet exercice.", $this->detail($check), 'engagement : le détail ne parle que des règlements');

		$check = $this->getCheck($this->getChecks($data, FinancialYear::CASH), 'accrualImport');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'] ?? NULL, 'trésorerie : deux débits font naître le point');
		$this->assertEquals(2, $check['count'] ?? NULL, 'trésorerie : le point compte les débits');

		$this->assertEquals(NULL, $this->getCheck($this->getChecks($this->cleanData(), FinancialYear::CASH), 'accrualImport'), 'trésorerie : sans débit, pas de point');

	}

	/**
	 * Des écritures sans pièce avertissent, en trésorerie comme à l'engagement : la liste et le bouton
	 * restent, la clôture ne s'en trouve plus refusée.
	 */
	public function testDocumentWarnsInCashAndAccrual(): void {

		$this->assertFalse(in_array('notClosedDocument', ClosingLib::CLOSE_REFUSALS), 'plus une cause de refus de la clôture');

		foreach([FinancialYear::CASH, FinancialYear::ACCRUAL] as $accountingType) {

			$checks = $this->getChecks(['nOperationWithoutDocument' => 12] + $this->cleanData(), $accountingType);
			$check = $this->getCheck($checks, 'document');

			$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'] ?? NULL, $accountingType.' : douze écritures sans pièce avertissent');
			$this->assertEquals(12, $check['count'] ?? NULL, $accountingType.' : le décompte reste');
			$this->assertDiffer(NULL, $check['url'] ?? NULL, $accountingType.' : le bouton « Voir ces écritures » reste');
			$this->assertEquals(0, ClosingLib::summarizeChecks($checks)['blocking'], $accountingType.' : rien ne bloque');

			$check = $this->getCheck($this->getChecks($this->cleanData(), $accountingType), 'document');
			$this->assertEquals(ClosingLib::STATUS_OK, $check['status'] ?? NULL, $accountingType.' : sans écriture sans pièce, le point est conforme');

		}

	}

	/**
	 * Quand la clôture n'écrit aucune dotation, les écritures saisies à la main ne doublonnent avec
	 * rien : elles sont au contraire la seule comptabilisation de l'amortissement, et en demander la
	 * suppression la ferait disparaître. Le point doit donc se taire — que ce soit faute de fiche ou
	 * parce que le plan de chaque fiche ne commence qu'après cet exercice.
	 */
	public function testManualAmortizationIsSilentWhenClosingWritesNothing(): void {

		$data = $this->dirtyData();

		$this->assertDiffer(NULL, $this->getCheck($this->getChecks($data), 'manualAmortization'), 'quand la clôture dote, le point est levé');

		$data['hasAmortizationToWrite'] = FALSE;

		$this->assertEquals(NULL, $this->getCheck($this->getChecks($data), 'manualAmortization'), 'quand la clôture n\'écrit rien, le point se tait');

	}

	/**
	 * Même règle pour les dépréciations : un 29x saisi à la main ne fait doublon que si la clôture
	 * s'apprête à en écrire un. Sans mouvement de dépréciation sur l'exercice, il est la seule
	 * comptabilisation de la perte de valeur, et en demander la suppression l'effacerait.
	 */
	public function testManualDepreciationIsSilentWhenClosingWritesNothing(): void {

		$data = $this->dirtyData();

		$this->assertDiffer(NULL, $this->getCheck($this->getChecks($data), 'manualDepreciation'), 'quand la clôture déprécie, le point est levé');

		$data['hasDepreciationToWrite'] = FALSE;

		$this->assertEquals(NULL, $this->getCheck($this->getChecks($data), 'manualDepreciation'), 'quand la clôture n\'écrit rien, le point se tait');

	}

	/**
	 * Les deux points sont indépendants : une écriture d'amortissement manuelle ne doit pas lever le
	 * point des dépréciations, ni l'inverse. Ils portent sur des comptes différents, 28x et 29x.
	 */
	public function testManualAmortizationAndDepreciationAreIndependent(): void {

		$data = $this->dirtyData();
		$data['cOperationManualDepreciation'] = new \Collection();

		$this->assertDiffer(NULL, $this->getCheck($this->getChecks($data), 'manualAmortization'), 'l\'amortissement reste signalé');
		$this->assertEquals(NULL, $this->getCheck($this->getChecks($data), 'manualDepreciation'), 'la dépréciation ne l\'est pas');

		$data = $this->dirtyData();
		$data['cOperationManualAmortization'] = new \Collection();

		$this->assertEquals(NULL, $this->getCheck($this->getChecks($data), 'manualAmortization'), 'et réciproquement');
		$this->assertDiffer(NULL, $this->getCheck($this->getChecks($data), 'manualDepreciation'), '');

	}

	/**
	 * Le solde bancaire, le capital restant dû, les comptes de TVA, les cotisations sociales et les
	 * FNP/FAE sont informatifs : ils s'affichent, mais ne se comptent ni comme conformes ni comme non
	 * conformes. Les quatre premiers se confrontent à une pièce que le logiciel n'a pas — relevé de
	 * banque, tableau d'amortissement, déclaration déposée, avis MSA — et les annoncer conformes
	 * ferait croire à une vérification qui n'a pas eu lieu.
	 */
	public function testInfoIsOutOfCount(): void {

		$data = $this->cleanData();
		$data['trialBalanceLoan'] = $this->loanBalance('16410000', 12500.0);
		$data['trialBalanceVat'] = $this->accountBalance('44571000', 'TVA collectée', credit: 1820.50);
		$data['trialBalanceSocial'] = $this->accountBalance('64600000', 'Cotisations sociales', debit: 8926.00);
		$data['overdueThirdParties'] = $this->overdueThirdParties();

		$checks = $this->getChecks($data);
		$summary = ClosingLib::summarizeChecks($checks);

		$info = ['bank', 'loan', 'vat', 'social', 'accrual', 'deferral', 'stock', 'overdueThirdParty'];

		foreach($info as $key) {
			$check = $this->getCheck($checks, $key);
			$this->assertDiffer(NULL, $check, 'point "'.$key.'" présent');
			$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'] ?? NULL, 'point "'.$key.'" informatif');
		}

		$counted = 0;
		foreach($summary['phases'] as $phase) {
			$counted += $phase['total'];
		}

		$this->assertEquals(count($checks) - count($info), $counted, 'les 8 points informatifs sortent du décompte');

	}

	/**
	 * Le registre des immobilisations et la comptabilité peuvent diverger sans que rien ne le
	 * signale : une fiche saisie sans écriture n'apparaît nulle part au bilan, qui est calculé sur
	 * les écritures. Le point remonte l'écart sans bloquer la clôture, parce qu'un écart peut être
	 * légitime : une cession de l'exercice en creuse un jusqu'à l'export des dotations.
	 */
	public function testAssetBrutWatchesWithoutBlocking(): void {

		// Registre concordant : point conforme, et rien où aller
		$checks = $this->getChecks($this->cleanData());
		$check = $this->getCheck($checks, 'assetBrut');

		$this->assertDiffer(NULL, $check, 'point présent');
		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'], 'conforme quand registre et comptabilité concordent');
		$this->assertEquals(NULL, $check['url'], 'pas de lien quand il n\'y a rien à traiter');

		// Deux comptes en écart : un point à vérifier, mais la clôture reste possible
		$data = $this->cleanData();
		$data['brutDiscrepancies'] = [
			'215' => ['register' => 12000.0, 'journal' => 10000.0, 'gap' => 2000.0],
			'218' => ['register' => 0.0, 'journal' => 3500.0, 'gap' => -3500.0],
		];

		$checks = $this->getChecks($data);
		$check = $this->getCheck($checks, 'assetBrut');
		$summary = ClosingLib::summarizeChecks($checks);

		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'à vérifier dès qu\'un compte diverge');
		$this->assertEquals(0, $summary['blocking'], 'la clôture reste possible');
		$this->assertDiffer(NULL, $check['url'], 'le point mène aux immobilisations');
		$this->assertEquals(2, count($check['brutDiscrepancies']), 'les deux comptes remontent à l\'affichage');
		$this->assertTrue(str_contains($this->title($check), '2'), 'le libellé porte le nombre de comptes');

		// Sans la mise en garde, un écart légitime laissé par une cession passerait pour une erreur
		$this->assertDiffer(NULL, $this->detail($check), 'l\'écart est présenté comme pas forcément fautif');

	}

	/**
	 * Le rapprochement des subventions d'investissement suit assetBrut, à une différence près : il
	 * n'existe pas sans matière. La plupart des structures n'ont jamais touché de subvention, et
	 * leur annoncer que le registre concorde ajouterait un point à lire pour rien — c'est le
	 * travers mesuré sur l'écran avant le repli des points informatifs.
	 *
	 * Le cas qui justifie le point à lui seul : un 13x non nul sans aucune fiche. La subvention
	 * reste alors au passif indéfiniment, la quote-part annuelle étant produite depuis la fiche.
	 * getGrantBrutDiscrepancies() rend un tableau vide aussi bien sans matière que quand tout
	 * concorde : c'est le registre qui départage, et un 13x sans fiche produit un écart, donc il
	 * ne peut pas passer pour « sans matière ».
	 */
	/**
	 * Le rapprochement des cessions : muet sans vente, conforme quand elles se rejoignent, à vérifier
	 * dès qu'une moitié manque.
	 *
	 * Le point conforme est ici délibéré, contrairement à grantBrut : une vente d'immobilisation est
	 * assez rare et assez lourde de conséquences pour qu'on veuille lire que le contrôle a tourné. Mais
	 * pas de point sans matière, sinon la grande majorité des structures lirait qu'aucune de leurs
	 * cessions n'a de problème alors qu'elles n'en ont jamais fait.
	 */
	public function testDisposalProductOnlyWithMatter(): void {

		// Aucune vente sur l'exercice : le point ne paraît pas
		$checks = $this->getChecks($this->cleanData());
		$this->assertEquals(NULL, $this->getCheck($checks, 'disposalProduct'), 'aucun point sans cession');

		// Deux ventes complètes : le point le dit
		$data = $this->cleanData();
		$data['disposalReconciliation'] = self::reconciliation(complete: 2);

		$check = $this->getCheck($this->getChecks($data), 'disposalProduct');
		$this->assertDiffer(NULL, $check, 'le point paraît dès qu\'une cession existe');
		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'], 'conforme quand les deux moitiés se rejoignent');
		$this->assertEquals(TRUE, str_contains($this->title($check), 'Toutes les cessions'), 'et il annonce sa conformité');

		// Un produit au journal que personne ne porte : à vérifier
		$data = $this->cleanData();
		$data['disposalReconciliation'] = self::reconciliation(
			complete: 1,
			orphanOperations: new \Collection([new \AnonymousElement(['id' => 7, 'amount' => 451.36])])
		);

		$check = $this->getCheck($this->getChecks($data), 'disposalProduct');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'à vérifier, jamais bloquant');
		$this->assertEquals(TRUE, str_contains($this->title($check), '1 vente'), 'une seule vente à compléter');

		// Une fiche sortie sans produit : à vérifier aussi
		$data = $this->cleanData();
		$data['disposalReconciliation'] = self::reconciliation(
			orphanAssets: new \Collection([new \AnonymousElement(['id' => 3, 'amountSold' => 512.00])])
		);

		$check = $this->getCheck($this->getChecks($data), 'disposalProduct');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'le sens inverse compte autant');

		// Les deux sens à la fois : le titre les additionne
		$data = $this->cleanData();
		$data['disposalReconciliation'] = self::reconciliation(
			orphanOperations: new \Collection([new \AnonymousElement(['id' => 7, 'amount' => 451.36])]),
			orphanAssets: new \Collection([new \AnonymousElement(['id' => 3, 'amountSold' => 512.00])])
		);

		$check = $this->getCheck($this->getChecks($data), 'disposalProduct');
		$this->assertEquals(TRUE, str_contains($this->title($check), '2 ventes'), 'les deux sens s\'additionnent');

		// Une paire appariée est une seule vente à compléter, pas deux : le titre annonçait plus de
		// lignes que l'écran n'en montrait.
		$data = $this->cleanData();
		$data['disposalReconciliation'] = self::reconciliation(
			orphanOperations: new \Collection([new \AnonymousElement(['id' => 7, 'amount' => 512.00])]),
			orphanAssets: new \Collection([new \AnonymousElement(['id' => 3, 'amountSold' => 512.00])]),
			matches: [7 => 3]
		);

		$check = $this->getCheck($this->getChecks($data), 'disposalProduct');
		$this->assertEquals(TRUE, str_contains($this->title($check), '1 vente'), 'une paire appariée ne compte qu\'une fois');

		// Le produit est au journal et rattaché, mais le bien est resté au bilan : la vente est à
		// moitié faite et rien ne la signalait, l'écriture n'étant plus orpheline et la fiche n'étant
		// pas sortie.
		$data = $this->cleanData();
		$data['disposalReconciliation'] = self::reconciliation(
			pendingAssets: new \Collection([new \AnonymousElement(['id' => 43, 'description' => 'Tracteur', 'value' => 6000.00])])
		);

		$check = $this->getCheck($this->getChecks($data), 'disposalProduct');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'un bien vendu mais toujours au bilan est signalé');
		$this->assertEquals(TRUE, str_contains($this->title($check), '1 vente'), 'et compte pour une vente à compléter');

	}

	/**
	 * La coche « j'ai vérifié » doit tomber si une vente incomplète s'ajoute.
	 *
	 * La signature ne compte que des propriétés nommées : le rapprochement porte les siennes dans des
	 * collections imbriquées, qu'elle ignorerait sans un décompte explicite.
	 */
	public function testDisposalProductSignatureFollowsTheLines(): void {

		$data = $this->cleanData();
		$data['disposalReconciliation'] = self::reconciliation(
			orphanOperations: new \Collection([new \AnonymousElement(['id' => 7, 'amount' => 451.36])])
		);

		$before = ClosingLib::getCheckSignature($this->getCheck($this->getChecks($data), 'disposalProduct'));

		$data['disposalReconciliation'] = self::reconciliation(
			orphanOperations: new \Collection([
				new \AnonymousElement(['id' => 7, 'amount' => 451.36]),
				new \AnonymousElement(['id' => 8, 'amount' => 1900.00]),
			])
		);

		$after = ClosingLib::getCheckSignature($this->getCheck($this->getChecks($data), 'disposalProduct'));

		$this->assertEquals(1, $before['lines'], 'une ligne au départ');
		$this->assertEquals(2, $after['lines'], 'deux après');
		$this->assertDiffer($before['total'], $after['total'], 'et le total suit');

	}

	public function testGrantBrutOnlyWithMatter(): void {

		// Ni fiche ni solde : aucun point, pas même conforme
		$checks = $this->getChecks($this->cleanData());
		$this->assertEquals(NULL, $this->getCheck($checks, 'grantBrut'), 'aucun point sans subvention');

		// Une fiche qui concorde avec le journal : conforme, et rien où aller
		$data = $this->cleanData();
		$data['cAssetGrant'] = new \Collection([new \AnonymousElement(['id' => 1])]);

		$check = $this->getCheck($this->getChecks($data), 'grantBrut');
		$this->assertDiffer(NULL, $check, 'le point paraît dès qu\'une fiche existe');
		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'], 'conforme quand registre et comptabilité concordent');
		$this->assertEquals(NULL, $check['url'], 'pas de lien quand il n\'y a rien à traiter');
		$this->assertEquals(NULL, $this->detail($check), 'rien à expliquer sur un point conforme');

		// Une subvention encaissée sans fiche : à vérifier, sans bloquer la clôture
		$data = $this->cleanData();
		$data['grantDiscrepancies'] = [
			'131' => ['register' => 0.0, 'journal' => 12076.13, 'gap' => -12076.13],
		];

		$checks = $this->getChecks($data);
		$check = $this->getCheck($checks, 'grantBrut');
		$summary = ClosingLib::summarizeChecks($checks);

		$this->assertDiffer(NULL, $check, 'un 13x sans fiche fait paraître le point même sans registre');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'à vérifier dès qu\'un compte diverge');
		$this->assertEquals(0, $summary['blocking'], 'la clôture reste possible');
		$this->assertDiffer(NULL, $check['url'], 'le point mène aux immobilisations');
		$this->assertEquals(1, count($check['brutDiscrepancies']), 'l\'écart remonte à l\'affichage sous la clé que lit la signature');
		$this->assertTrue(str_contains($this->title($check), '1'), 'le libellé porte le nombre de comptes');
		$this->assertTrue(str_contains((string)$this->detail($check), \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS), 'le détail nomme le compte de produit qui ne sera jamais servi');

		// Fiche sans écriture : l'autre sens, même traitement
		$data = $this->cleanData();
		$data['cAssetGrant'] = new \Collection([new \AnonymousElement(['id' => 1])]);
		$data['grantDiscrepancies'] = [
			'131' => ['register' => 7198.0, 'journal' => 0.0, 'gap' => 7198.0],
		];

		$check = $this->getCheck($this->getChecks($data), 'grantBrut');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'une fiche sans écriture diverge aussi');

	}

	/**
	 * Sans onglet dans l'adresse, le registre s'ouvre sur les immobilisations, ou sur les
	 * immobilisations en cours quand l'exercice n'a qu'elles : un point qui signale une subvention
	 * ou un bien en cours y menait sur un onglet où ne figure pas ce qu'il signale.
	 */
	public function testAssetChecksOpenTheirTab(): void {

		$tab = fn(array $data, string $key) => parse_url($this->getCheck($this->getChecks($data), $key)['url'], PHP_URL_QUERY);

		$data = $this->cleanData();
		$data['cAssetInProgress'] = new \Collection([new \AnonymousElement(['id' => 1])]);
		$this->assertEquals('tab=inProgress', $tab($data, 'assetInProgress'), 'les immobilisations en cours ouvrent leur onglet');

		$data = $this->cleanData();
		$data['grantDiscrepancies'] = ['131' => ['register' => 0.0, 'journal' => 12076.13, 'gap' => -12076.13]];
		$this->assertEquals('tab=grant', $tab($data, 'grantBrut'), 'l\'écart des subventions ouvre leur onglet');

		$data = $this->cleanData();
		$data['amortizationDiscrepancies'] = ['215' => ['register' => 1000.0, 'journal' => 800.0, 'gap' => 200.0]];
		$data['cAssetOnRegister'] = new \Collection([new \AnonymousElement(['id' => 1])]);
		$this->assertEquals('tab=asset', $tab($data, 'assetAmortization'), 'l\'écart des amortissements ouvre les immobilisations');
		$this->assertEquals('tab=asset', $tab($data, 'assetOnRegister'), 'les biens à confirmer ouvrent les immobilisations');

		// Le rapprochement du brut compte aussi les 23x : il ne mène aux immobilisations en cours que
		// lorsqu'elles seules divergent.
		$data = $this->cleanData();
		$data['brutDiscrepancies'] = ['231' => ['register' => 5000.0, 'journal' => 0.0, 'gap' => 5000.0]];
		$this->assertEquals('tab=inProgress', $tab($data, 'assetBrut'), 'un écart sur les seuls 23x ouvre les immobilisations en cours');

		$data['brutDiscrepancies']['215'] = ['register' => 12000.0, 'journal' => 10000.0, 'gap' => 2000.0];
		$this->assertEquals('tab=asset', $tab($data, 'assetBrut'), 'un écart qui touche un bien amortissable ouvre les immobilisations');

		// Les fiches entrées sans leur passé mêlent biens et subventions.
		$data = $this->cleanData();
		$data['cAssetStarted'] = new \Collection([new \AnonymousElement(['id' => 1, 'isGrant' => TRUE])]);
		$this->assertEquals('tab=grant', $tab($data, 'assetStarted'), 'des subventions seules ouvrent leur onglet');

		$data['cAssetStarted'][] = new \AnonymousElement(['id' => 2, 'isGrant' => FALSE]);
		$this->assertEquals('tab=asset', $tab($data, 'assetStarted'), 'un bien parmi elles ouvre les immobilisations');

	}

	/**
	 * Le livre des recettes ne tient pas de registre d'immobilisations : la page lui passe des
	 * listes vides, et annoncer « le registre concorde » ou « toutes les écritures ont leur fiche »
	 * lui ferait croire à une vérification qui n'a aucun objet. Même raison que pour la caisse d'une
	 * structure sans cahier de caisse. Les quatre points d'immobilisation partent ensemble.
	 */
	public function testAssetChecksOnlyOutOfCashReceipts(): void {

		$immo = ['missingAsset', 'assetBrut', 'grantBrut', 'hiddenAsset'];

		// missingAsset ne se montre que s'il a une action à proposer, grantBrut que s'il existe une
		// subvention : on leur donne de la matière
		$data = $this->cleanData();
		$data['cOperationMissingAsset'] = new \Collection([new \AnonymousElement(['id' => 1])]);
		$data['cAssetGrant'] = new \Collection([new \AnonymousElement(['id' => 1])]);

		$checks = $this->getChecks($data, accountingMode: FinancialYear::ACCOUNTING);

		foreach($immo as $key) {
			$this->assertDiffer(NULL, $this->getCheck($checks, $key), 'point "'.$key.'" présent en comptabilité');
		}

		$checks = $this->getChecks($data, accountingMode: FinancialYear::CASH_RECEIPTS);

		foreach($immo as $key) {
			$this->assertEquals(NULL, $this->getCheck($checks, $key), 'pas de point "'.$key.'" au livre des recettes');
		}

	}

	/**
	 * Le pendant de missingAsset, dans l'autre sens : une immobilisation passée en charge. Le
	 * logiciel ne peut pas trancher — une réparation qui remet en état est une charge, une
	 * amélioration qui prolonge la durée de vie s'immobilise, et seule la facture le dit. Le point
	 * montre donc la liste sans jamais bloquer.
	 */
	public function testHiddenAssetWatchesWithoutBlocking(): void {

		$checks = $this->getChecks($this->cleanData());
		$check = $this->getCheck($checks, 'hiddenAsset');

		$this->assertDiffer(NULL, $check, 'point présent');
		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'], 'conforme quand aucun achat ne ressemble à une immobilisation');
		$this->assertEquals(NULL, $this->detail($check), 'pas de rappel de la règle quand il n\'y a rien à juger');

		$data = $this->cleanData();
		$data['cOperationPotentialAsset'] = new \Collection([
			new \AnonymousElement(['id' => 1, 'amount' => 3425.0]),
			new \AnonymousElement(['id' => 2, 'amount' => 780.0]),
		]);

		$checks = $this->getChecks($data);
		$check = $this->getCheck($checks, 'hiddenAsset');
		$summary = ClosingLib::summarizeChecks($checks);

		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'à vérifier dès qu\'un achat dépasse le seuil');
		$this->assertEquals(0, $summary['blocking'], 'la clôture reste possible');
		$this->assertEquals(2, $check['cOperation']->count(), 'les deux écritures remontent à l\'affichage');
		$this->assertTrue(str_contains($this->title($check), '2'), 'le libellé porte le nombre d\'achats');

		// Le poids reste nul : le point ne se traite pas, il se juge. Il ne doit jamais devenir « le
		// plus lourd », qui désigne ce sur quoi l'utilisateur va passer du temps à corriger.
		$this->assertEquals(0, $check['weight'], 'un point de jugement ne pèse rien');

		// Sans le rappel de la règle, le point n'est qu'une liste d'achats et l'utilisateur n'a
		// aucun critère pour juger. C'est là tout ce qu'il apporte.
		$this->assertDiffer(NULL, $this->detail($check), 'la règle charge / immobilisation est rappelée');
		$this->assertTrue(str_contains($this->detail($check), '500'), 'le seuil figure dans le rappel');

		// Le point n'a pas de bouton : les lignes du journal mènent à l'écriture, mais l'écriture ne
		// propose rien tant que son compte est une charge. Le geste à faire vit donc dans le libellé.
		$this->assertTrue(str_contains($this->detail($check), 'passez-la sur un compte d\'immobilisation'), 'le geste à faire est écrit');

	}

	/**
	 * Au livre des recettes, un achat ou une vente est admis sans contrepartie : l'écran de saisie
	 * ne propose même pas de la renseigner. La balance de l'exercice ne s'équilibre donc pas, et les
	 * groupes d'écritures non plus — ce n'est pas une faute mais la forme du mode.
	 *
	 * Les deux contrôles d'équilibre disparaissent, et ils doivent disparaître **ensemble** avec la
	 * condition de refus de closeFinancialYear(), sinon l'écran autorise la clôture et le Lib la
	 * refuse en silence.
	 */
	public function testBalanceChecksOnlyOutOfCashReceipts(): void {

		$equilibre = ['unbalancedOperations', 'balance'];

		// Le pire cas : balance fausse et 3 groupes déséquilibrés
		$data = $this->dirtyData();

		$checks = $this->getChecks($data, accountingMode: FinancialYear::ACCOUNTING);

		foreach($equilibre as $key) {
			$check = $this->getCheck($checks, $key);
			$this->assertDiffer(NULL, $check, 'point "'.$key.'" présent en comptabilité');
			$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'], 'point "'.$key.'" bloquant en comptabilité');
		}

		$checks = $this->getChecks($data, accountingMode: FinancialYear::CASH_RECEIPTS);

		foreach($equilibre as $key) {
			$this->assertEquals(NULL, $this->getCheck($checks, $key), 'pas de point "'.$key.'" au livre des recettes');
		}

		// Et surtout : plus rien ne bloque de ce chef. Un exercice au livre des recettes dont la
		// seule faute est le déséquilibre doit pouvoir se clôturer.
		$data = $this->cleanData();
		$data['isBalanced'] = FALSE;
		$data['nOperationUnbalanced'] = 90;

		$summary = ClosingLib::summarizeChecks($this->getChecks($data, accountingMode: FinancialYear::CASH_RECEIPTS));
		$this->assertEquals(0, $summary['blocking'], 'le déséquilibre n\'empêche plus la clôture au livre des recettes');

		$summary = ClosingLib::summarizeChecks($this->getChecks($data, accountingMode: FinancialYear::ACCOUNTING));
		$this->assertEquals(2, $summary['blocking'], 'il l\'empêche toujours en comptabilité');

	}

	/**
	 * La refermeture suit la même règle que la clôture. checkReclose() déclare déjà la balance
	 * équilibrée au livre des recettes pour ne pas bloquer ; si le registre affichait quand même
	 * son point, l'écran annoncerait « la balance est équilibrée » sans avoir rien vérifié.
	 */
	public function testReclosebalanceOnlyOutOfCashReceipts(): void {

		$eFinancialYearAccounting = $this->financialYear(accountingMode: FinancialYear::ACCOUNTING);
		$eCashReceipts = $this->financialYear(accountingMode: FinancialYear::CASH_RECEIPTS);

		$checks = ClosingLib::getRecloseChecks($this->eStructure, $eFinancialYearAccounting, $this->recloseData(0.0, FALSE));
		$check = $this->getCheck($checks, 'balance');
		$this->assertDiffer(NULL, $check, 'point présent en comptabilité');
		$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'], 'bloquant en comptabilité');

		$checks = ClosingLib::getRecloseChecks($this->eStructure, $eCashReceipts, $this->recloseData(0.0, FALSE));
		$this->assertEquals(NULL, $this->getCheck($checks, 'balance'), 'pas de point au livre des recettes');

	}

	/**
	 * La TVA en attente de l'engagement sur les encaissements (44588 collectée, 44589 déductible) reste
	 * hors de la clôture : elle n'est pas exigible, donc ni dans le net, ni dans l'écriture de virement,
	 * et son solde se reporte tel quel à l'ouverture. L'écran la montre parmi les soldes sans l'accuser
	 * de rien : ce sont des feuilles du plan, et non des racines ni des comptes d'arrivée. Aux quatre
	 * régimes de la tenue et du type, une structure non assujettie n'ayant pas de point du tout.
	 */
	public function testVatPendingStaysOutOfTheClosing(): void {

		$pendingSell = \account\AccountLabelLib::pad(\account\AccountSetting::VAT_SELL_PENDING_CLASS);
		$pendingBuy = \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_PENDING_CLASS);

		foreach([FinancialYear::ACCOUNTING, FinancialYear::CASH_RECEIPTS] as $accountingMode) {

			foreach([FinancialYear::ACCRUAL, FinancialYear::CASH] as $accountingType) {

				$label = $accountingMode.' '.$accountingType;

				$data = $this->cleanData();
				$data['trialBalanceVat'] = $this->accountBalance('44571000', 'TVA collectée', credit: 1820.50)
					+ $this->accountBalance('44566000', 'TVA déductible', debit: 300.00)
					+ $this->accountBalance($pendingSell, 'TVA collectée en attente d\'encaissement', credit: 240.00)
					+ $this->accountBalance($pendingBuy, 'TVA déductible en attente de paiement', debit: 96.40);

				$check = $this->getCheck($this->getChecks($data, $accountingType, accountingMode: $accountingMode), 'vat');

				$this->assertDiffer(NULL, $check, $label.' : le point est là');
				$this->assertEquals(-1520.50, $check['net'], $label.' : 1 820,50 collectés moins 300 déductibles, la TVA en attente ne pèse rien');
				$this->assertEquals(['44571000', '44566000'], array_map(strval(...), array_keys($check['toClear'])), $label.' : seuls la collectée et la déductible se virent, dans l\'ordre de la balance');
				$this->assertEquals([], array_values(array_filter($check['entry'], fn($line) => in_array((string)$line['accountLabel'], [$pendingSell, $pendingBuy], TRUE))), $label.' : l\'écriture de virement ne touche pas les comptes d\'attente');

				$this->assertEquals(4, count($check['accounts']), $label.' : les quatre comptes mouvementés sont montrés');

				foreach([$pendingSell => -240.00, $pendingBuy => 96.40] as $accountLabel => $balance) {

					$account = $check['accounts'][$accountLabel];

					$this->assertEquals($balance, $account['before'], $label.' : le solde du '.$accountLabel.' est montré');
					$this->assertEquals($balance, $account['after'], $label.' : et il ne change pas après les écritures');
					$this->assertEquals(FALSE, $account['isRoot'], $label.' : le '.$accountLabel.' est une feuille du plan, pas un regroupement');
					$this->assertFalse(array_key_exists('wasAlreadyMoved', $account), $label.' : et pas un compte d\'arrivée déjà mouvementé, seuls le 44551 et le 44567 portent ce signal');

				}

				$data['hasVat'] = FALSE;
				$this->assertEquals(NULL, $this->getCheck($this->getChecks($data, $accountingType, accountingMode: $accountingMode), 'vat'), $label.' : pas de point pour une structure non assujettie');

			}

		}

		// Le contrôle sait trouver : la même somme au 44571 entre dans le net et dans le virement.
		$data = $this->cleanData();
		$data['trialBalanceVat'] = $this->accountBalance('44571000', 'TVA collectée', credit: 2060.50)
			+ $this->accountBalance('44566000', 'TVA déductible', debit: 300.00);

		$check = $this->getCheck($this->getChecks($data), 'vat');

		$this->assertEquals(-1760.50, $check['net'], 'une fois basculée au 44571, la TVA compte');

	}

	/**
	 * Une structure non assujettie ne mouvemente aucun compte 445 : le point disparaît de lui-même,
	 * sans qu'on ait à interroger la configuration de TVA.
	 *
	 * Le point n'a délibérément aucun verdict. Le logiciel sait tenir les déclarations, mais presque
	 * personne ne s'en sert : mesuré sur les données de dev, 11 déclarations enregistrées pour 263
	 * exercices assujettis, et 132 exercices sur 141 avec un compte 4456 non soldé. Réclamer les
	 * déclarations manquantes, ou exiger des comptes de TVA soldés, accuserait donc plus de neuf
	 * structures sur dix qui ont simplement déclaré sur impots.gouv.fr.
	 */
	public function testVatRequiresVatAccount(): void {

		$checks = $this->getChecks($this->cleanData());
		$this->assertEquals(NULL, $this->getCheck($checks, 'vat'), 'pas de point TVA sans compte 445 mouvementé');

		$data = $this->cleanData();
		$data['trialBalanceVat'] = $this->accountBalance('44571000', 'TVA collectée', credit: 1820.50);

		$check = $this->getCheck($this->getChecks($data), 'vat');

		$this->assertDiffer(NULL, $check, 'point présent dès qu\'un compte de TVA bouge');
		$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'], 'aucun verdict à donner');
		$this->assertEquals(1, count($check['accounts']), 'un solde par compte de TVA mouvementé');

		// Deux lignes de confrontation, et deux seulement : la déclaration ne détaille pas par compte
		// comptable, elle conclut dans l'une de ses deux cases, jamais dans les deux.
		$this->assertEquals(2, count($check['balances']), 'les deux comptes d\'arrivée, à décaisser et à reporter');
		$this->assertEquals(-1820.50, $check['net'], 'de la TVA collectée seule laisse une dette');
		$this->assertEquals(1820.50, $check['balances'][\account\AccountLabelLib::pad(\account\AccountSetting::VAT_DEBIT_CLASS)]['accounting'], 'portée sur la ligne à décaisser');
		$this->assertEquals(NULL, $check['balances'][\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CREDIT_CLASS)]['accounting'], 'et rien sur celle du crédit, qu\'un zéro ferait passer pour un solde constaté');

		// Le détail porte la règle de virement, qui est ce qui permet de lire les soldes
		$this->assertDiffer(NULL, $this->detail($check), 'la règle de virement est rappelée');
		$this->assertTrue(str_contains($this->detail($check), \account\AccountSetting::VAT_DEBIT_CLASS), 'le compte de TVA à décaisser est nommé');

		// Aucun montant global : additionner de la TVA déductible et de la TVA collectée donnerait un
		// chiffre qui ne correspond à aucune ligne de déclaration.
		$this->assertEquals(NULL, $check['amount'] ?? NULL, 'pas de total, qui ne voudrait rien dire');

	}

	/**
	 * Sans la moindre cotisation, le point paraît quand même : c'est là qu'il sert le plus.
	 *
	 * Un exploitant paie des cotisations tous les ans. Un exercice qui porte des écritures mais aucun
	 * compte 646 mouvementé est presque toujours une saisie oubliée, et l'ancien comportement — se
	 * taire faute de matière — revenait à valider l'oubli. Mesuré sur les bases de développement :
	 * un exercice clos sur dix ne porte aucune cotisation, et aucun écran ne le signalait.
	 *
	 * La nuance qui reste : un exercice vierge n'a rien à se reprocher, tout y est encore à saisir.
	 */
	public function testSocialShowsUpEvenWithNothingBooked(): void {

		$data = $this->cleanData();
		$data['trialBalanceSocial'] = [];
		$data['nOperation'] = 120;

		$checks = $this->getChecks($data);
		$check = $this->getCheck($checks, 'social');

		$this->assertDiffer(NULL, $check, 'le point paraît sans aucune cotisation enregistrée');
		$this->assertEquals(FALSE, $check['hasCharge'], 'et il sait qu\'il n\'a rien à confronter');
		$this->assertEquals([], $check['balances'], 'aucune ligne, donc aucune table');
		$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'], 'toujours aucun verdict : le logiciel ne sait pas si c\'est un oubli');
		$this->assertEquals(0, ClosingLib::summarizeChecks($checks)['blocking'], 'et il ne bloque pas la clôture');

		// Le libellé change, sinon il annoncerait une comparaison que rien ne permet de faire.
		$this->assertTrue(str_contains($this->title($check), 'Aucune cotisation'), 'le titre dit l\'absence, il ne promet pas un rapprochement');
		$this->assertEquals(NULL, $this->detail($check), 'et la règle du rapprochement se tait, la carte posant déjà la question');

		// Un exercice qu'on vient d'ouvrir : rien n'a été saisi, il n'y a donc rien à avoir oublié.
		$dataEmpty = $this->cleanData();
		$dataEmpty['trialBalanceSocial'] = [];
		$dataEmpty['nOperation'] = 0;

		$this->assertEquals(NULL, $this->getCheck($this->getChecks($dataEmpty), 'social'), 'un exercice vierge ne se voit rien reprocher');

		// Le contrôle sait trouver : avec des cotisations, c'est bien l'autre discours qui sort.
		$dataBooked = $this->cleanData();
		$dataBooked['trialBalanceSocial'] = $this->accountBalance('64600000', 'Cotisations sociales', debit: 8926.00);

		$checkBooked = $this->getCheck($this->getChecks($dataBooked), 'social');

		$this->assertEquals(TRUE, $checkBooked['hasCharge'], 'une cotisation enregistrée rend la matière du rapprochement');
		$this->assertTrue(str_contains($this->title($checkBooked), 'Comparer'), 'et le titre redevient celui d\'une comparaison');

	}

	/**
	 * Un utilisateur qui avait passé ses cotisations en 6451 ne comprenait pas que la clôture les lui
	 * réclame en 646 (signalé le 09/10/2026). Le 646 reçoit celles de l'exploitant, le 645 celles des
	 * salariés : la carte le dit quand le 646 est vide et que le 645 porte un solde, et seulement
	 * dans ce cas. Parcouru sur les quatre régimes, le point ne dépendant ni du mode ni de la TVA.
	 */
	public function testSocialEmptyPointsAtEmployeeAccount(): void {

		$render = new \ReflectionMethod(FinancialYearUi::class, 'closeCheckSocial');

		foreach([FinancialYear::ACCOUNTING, FinancialYear::CASH_RECEIPTS] as $accountingMode) {

			foreach([TRUE, FALSE] as $hasVat) {

				$regime = $accountingMode.($hasVat ? ' assujetti' : ' non assujetti');
				$eFinancialYear = $this->financialYear(accountingMode: $accountingMode);

				$data = $this->cleanData();
				$data['hasVat'] = $hasVat;
				$data['trialBalanceEmployeeSocial'] = $this->accountBalance('64510000', 'Cotisations URSSAF', debit: 3120.00);

				$check = $this->getCheck(ClosingLib::getChecks($this->eStructure, $eFinancialYear, $data), 'social');

				$this->assertTrue($check['hasEmployeeCharge'], $regime.' : un solde en 645 fait dire où vont les cotisations de l\'exploitant');

				$data['trialBalanceEmployeeSocial'] = [];

				$check = $this->getCheck(ClosingLib::getChecks($this->eStructure, $eFinancialYear, $data), 'social');
				$html = $render->invoke(new FinancialYearUi(), $this->eStructure, $eFinancialYear, $check);

				$this->assertTrue(str_contains($html, '/journal/operation:create'), $regime.' : sans 645, la carte paraît toujours');
				$this->assertFalse($check['hasEmployeeCharge'], $regime.' : et ne parle pas d\'un compte que l\'exercice ne mouvemente pas');

			}

		}

	}

	/**
	 * Le rapprochement des cotisations sociales se fait contre l'avis annuel de la MSA, que le
	 * logiciel n'a pas : il connaît la charge enregistrée, pas celle qui a été appelée. Le point est
	 * donc informatif, comme le relevé bancaire et le tableau d'amortissement.
	 *
	 * Il rassemble volontairement deux comptes de natures différentes — une charge {646} et une
	 * dette {431} — parce que c'est leur couple que l'avis permet de rapprocher, et que les traiter
	 * séparément obligerait l'utilisateur à faire la mise en regard lui-même.
	 */
	public function testSocialRequiresSocialAccount(): void {

		$data = $this->cleanData();
		$data['trialBalanceSocial'] = $this->accountBalance('64600000', 'Cotisations sociales', debit: 8926.00)
			+ $this->accountBalance('43100000', 'Mutualité Sociale Agricole', credit: 1086.27);

		$checks = $this->getChecks($data);
		$check = $this->getCheck($checks, 'social');

		$this->assertDiffer(NULL, $check, 'point présent dès qu\'un compte social bouge');
		$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'], 'aucun verdict à donner');
		$this->assertEquals(ClosingLib::PHASE_RECONCILIATION, $check['phase'], 'le point vit dans la confrontation : sa pièce est l\'avis de la caisse, qui arrive après la fin d\'exercice');
		$this->assertEquals(1, count($check['balances']), 'une ligne par compte de charge, un avis chacune');
		$this->assertEquals(1086.27, $check['debt'], 'et la dette envers la caisse à côté, qui ne se ventile pas');
		$this->assertEquals(0, ClosingLib::summarizeChecks($checks)['blocking'], 'la clôture reste possible');

		// Le détail nomme les deux comptes : sans eux, l'utilisateur ne sait pas où régulariser
		$this->assertTrue(str_contains($this->detail($check), \account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS), 'le compte de charge est nommé');
		$this->assertTrue(str_contains($this->detail($check), \account\AccountSetting::MSA_CLASS), 'le compte de dette est nommé');

		// Pas de montant global : additionner une charge et une dette ne donnerait aucun chiffre
		// à confronter à l'avis, qui ne porte que le total appelé.
		$this->assertEquals(NULL, $check['amount'] ?? NULL, 'pas de total, qui ne voudrait rien dire');

	}

	/**
	 * Chaque cause de refus de clôture a son message.
	 *
	 * C'est le piège que documente le CLAUDE.md : un fail sans entrée dans le match d'AlertUi
	 * remonte un message NULL et **ne s'affiche pas**. L'utilisateur verrait alors sa clôture
	 * échouer sans rien à l'écran — pire que le booléen opaque qu'on remplace.
	 *
	 * Le test parcourt la constante, qui est la liste que closeFinancialYear() emprunte : ajouter
	 * une cause sans son message fait échouer ici.
	 */
	public function testEveryCloseRefusalHasAMessage(): void {

		// Un contrôle qui parcourt une liste vide ne contrôle rien
		$this->assertTrue(count(ClosingLib::CLOSE_REFUSALS) > 0, 'la liste des causes n\'est pas vide');

		// Le livre des recettes refuse par sa propre liste, que closeFinancialYear() et reclose()
		// journalisent de la même façon
		// Le message suit la tenue de l'année que StructureLib::load() pose sur la structure connectée : les
		// deux tenues se contrôlent.
		$eStructure = \structure\Structure::getConnected();

		foreach([FinancialYear::ACCOUNTING, FinancialYear::CASH_RECEIPTS] as $accountingMode) {

			$eStructure['eFinancialYear'] = $this->financialYear(accountingMode: $accountingMode);

			foreach(array_merge(ClosingLib::CLOSE_REFUSALS, ClosingLib::CLOSE_REFUSALS_CASH_RECEIPTS) as $failName) {

				$message = AlertUi::getError('FinancialYear::'.$failName);

				$this->assertDiffer(NULL, $message, 'la cause "'.$failName.'" a un message ('.$accountingMode.')');
				$this->assertTrue(is_string($message) and $message !== '', 'le message de "'.$failName.'" n\'est pas vide ('.$accountingMode.')');

			}

		}

		// Et le filet générique, qui sert quand aucune cause n'a été journalisée
		$this->assertDiffer(NULL, AlertUi::getError('FinancialYear::notClosed'), 'le message générique subsiste');

		// Preuve que le contrôle sait trouver : un nom qui n'existe pas rend bien NULL
		$this->assertEquals(NULL, AlertUi::getError('FinancialYear::notClosedInvente'), 'un nom inconnu rend NULL');

		unset($eStructure['eFinancialYear']);

	}

	/**
	 * missingAsset n'a pas d'état conforme, et ne doit pas en avoir.
	 *
	 * getWithoutAsset() ne voit que les écritures encore rattachables à la main : il écarte les
	 * à-nouveaux, les imports FEC et tout ce qui est déjà numéroté. Il ne peut donc pas conclure
	 * qu'aucune écriture n'attend de fiche — il l'ignore pour tout ce qu'il ne regarde pas.
	 *
	 * Cas vu en vrai sur une structure : ses treize écritures 2xx sont toutes des à-nouveaux ou
	 * des imports FEC et son registre est vide. Le point annonçait « aucune écriture n'attend d'être
	 * rattachée » à côté d'assetBrut qui réclamait sept fiches. Les deux calculs disaient vrai, mais
	 * l'écran, lui, se contredisait — et aucune reformulation ne rattrapait ça.
	 *
	 * C'est assetBrut qui porte la question globale, sur une comparaison qui, elle, couvre tout.
	 */
	public function testMissingAssetHasNoConformingState(): void {

		$checks = $this->getChecks($this->cleanData());

		$this->assertEquals(NULL, $this->getCheck($checks, 'missingAsset'), 'aucun point quand rien n\'est rattachable');

		// Et le point global, lui, se prononce : c'est lui qui répond à « mon registre est-il bon »
		$this->assertEquals(ClosingLib::STATUS_OK, $this->getCheck($checks, 'assetBrut')['status'], 'assetBrut porte le verdict global');

		// Dès qu'une écriture est rattachable, le point réapparaît avec son action
		$data = $this->cleanData();
		$data['cOperationMissingAsset'] = new \Collection([new \AnonymousElement(['id' => 1]), new \AnonymousElement(['id' => 2])]);

		$check = $this->getCheck($this->getChecks($data), 'missingAsset');

		$this->assertDiffer(NULL, $check, 'point présent dès qu\'il y a quelque chose à rattacher');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'à vérifier, jamais conforme');
		$this->assertTrue(str_contains($this->title($check), '2'), 'le libellé porte le nombre trouvé');

	}

	/**
	 * Les comptes soldés sortent des listes de soldes.
	 *
	 * Un compte qui a bougé puis s'est soldé reste dans l'extrait de balance — il a bien eu des
	 * mouvements — mais une ligne à 0,00 € n'apprend rien à qui vient confronter des montants à un
	 * relevé, un tableau d'amortissement ou un avis. Vu en vrai : deux lignes Stripe et Local direct
	 * à 0,00 € dans le solde bancaire d'une structure, et un « MSA Salariés » à 0,00 € sur une autre.
	 */
	public function testNullBalancesAreRemoved(): void {

		$balances = $this->accountBalance('51200000', 'Banques', debit: 4121.05)
			+ $this->accountBalance('51210000', 'Paiements Stripe en attente', debit: 250.0, credit: 250.0)
			+ $this->accountBalance('51220000', 'Livret', credit: 10.08);

		$kept = ClosingLib::removeNullBalances($balances);

		$this->assertEquals(2, count($kept), 'le compte soldé est retiré');
		$this->assertTrue(array_key_exists('51200000', $kept), 'un solde débiteur reste');
		$this->assertTrue(array_key_exists('51220000', $kept), 'un solde créditeur reste');
		$this->assertFalse(array_key_exists('51210000', $kept), 'un compte qui a bougé puis s\'est soldé part');

		// L'arrondi précède la comparaison : sans lui, un résidu de flottants ferait survivre une
		// ligne dont le montant affiché dit pourtant 0,00 €.
		$residue = $this->accountBalance('51230000', 'Résidu', debit: 0.1 + 0.2, credit: 0.3);
		$this->assertEquals([], ClosingLib::removeNullBalances($residue), 'un résidu de centimes ne survit pas');

		// Tout retirer est un cas légitime, pas une erreur : le point garde son libellé
		$this->assertEquals([], ClosingLib::removeNullBalances(
			$this->accountBalance('51200000', 'Banques', debit: 100.0, credit: 100.0)
		), 'une liste peut se vider entièrement');

	}

	/**
	 * Le compte des salariés est écarté du rapprochement MSA.
	 *
	 * L'asymétrie du plan comptable est la raison d'être de cette fonction : côté charges il sépare
	 * l'exploitant (646) des salariés (645), mais côté tiers tout ce qui va à la caisse atterrit
	 * sous 431. Sans le retrait, la part salariale, vue en vrai sur une structure sous le
	 * libellé « ancien msa salarié pat salarial », se glisserait dans un rapprochement qui ne la
	 * concerne pas.
	 */
	public function testSocialExcludesEmployeeAccount(): void {

		$charges = $this->accountBalance('64600000', 'Cotisations sociales personnelles', debit: 4225.00);

		$msa = $this->accountBalance('43100000', 'Mutualité Sociale Agricole', credit: 532.05)
			+ $this->accountBalance('43110000', 'MSA Salariés', credit: 1800.00)
			+ $this->accountBalance('43120000', 'Ancien MSA salarié part salariale', credit: 90.00);

		$balances = ClosingLib::mergeSocialBalances($charges, $msa);

		$this->assertEquals(3, count($balances), 'le compte des salariés est le seul retiré');
		$this->assertTrue(array_key_exists('64600000', $balances), 'la charge de l\'exploitant reste');
		$this->assertTrue(array_key_exists('43100000', $balances), 'la dette envers la caisse reste');
		$this->assertFalse(array_key_exists('43110000', $balances), 'le 4311 est écarté');

		// Un 4312 n'est pas un 4311 : le retrait porte sur le compte, pas sur tout ce qui commence
		// par 431. Sans quoi le rapprochement se viderait de sa moitié.
		$this->assertTrue(array_key_exists('43120000', $balances), 'les autres sous-comptes 431 restent');

	}

	/**
	 * Une structure sans emprunt n'a pas ce point à passer : elle n'a aucun tableau d'amortissement
	 * bancaire à confronter. Le solde s'affiche tel quel, sans verdict, comme le solde bancaire.
	 */
	public function testLoanRequiresLoanAccount(): void {

		$checks = $this->getChecks($this->cleanData());
		$this->assertEquals(NULL, $this->getCheck($checks, 'loan'), 'pas de point emprunt sans compte d\'emprunt');

		$data = $this->cleanData();
		$data['trialBalanceLoan'] = $this->loanBalance('16410000', 12500.0);
		$data['trialBalanceLoanTotal'] = -12500.0;

		$check = $this->getCheck($this->getChecks($data), 'loan');

		$this->assertDiffer(NULL, $check, 'point présent dès qu\'un compte d\'emprunt bouge');
		$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'], 'aucun verdict à donner');
		$this->assertEquals(-12500.0, $check['amount'], 'le capital restant dû s\'affiche créditeur');
		$this->assertEquals(1, count($check['balances']), 'un solde par compte d\'emprunt');

	}

	/** Un exercice dont les comptes d'emprunt sont ceux qu'on lui donne, avec leur capital total. */
	private function loanData(array $trialBalanceLoan): array {

		$data = $this->cleanData();
		$data['trialBalanceLoan'] = $trialBalanceLoan;
		$data['trialBalanceLoanTotal'] = round(array_sum(array_map(fn($balance) => $balance['debit'] - $balance['credit'], $trialBalanceLoan)), 2);

		return $data;

	}

	/**
	 * Un emprunt débiteur bloque la clôture en comptabilité complète, quelle que soit la racine du
	 * compte dans la classe 16. Au livre des recettes, aucun bilan ne le présenterait : le point reste
	 * informatif (arbitrage du 10/10/2026, statut B de la planche du lot emprunt débiteur).
	 */
	public function testLoanDebitBlocksOutOfCashReceipts(): void {

		// Les racines 160 à 168 du plan agricole ; la 169 n'est pas un emprunt et getLoanBalances()
		// l'écarte en amont, ce qu'éprouve ClosingLoanDebit.
		foreach(['16000000', '16100000', '16300000', '16400000', '16500000', '16600000', '16700000', '16800000'] as $accountLabel) {

			$data = $this->loanData($this->loanBalance($accountLabel, 100.0, debit: 500.0));

			$check = $this->getCheck($this->getChecks($data), 'loan');
			$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'], $accountLabel.' débiteur bloque en comptabilité complète');
			$this->assertEquals(1, $check['weight'], $accountLabel.' : un compte à corriger');
			$this->assertTrue($check['hasDebit'], $accountLabel.' : le point le dit');

			$check = $this->getCheck($this->getChecks($data, accountingMode: FinancialYear::CASH_RECEIPTS), 'loan');
			$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'], $accountLabel.' débiteur reste informatif au livre des recettes');
			$this->assertEquals(0, $check['weight'], $accountLabel.' : rien ne pèse au livre des recettes');
			$this->assertFalse($check['hasDebit'], $accountLabel.' : rien à corriger au livre des recettes');

		}

	}

	/** Le poids compte les comptes débiteurs, pas les comptes d'emprunt. */
	public function testLoanDebitWeightCountsDebitAccounts(): void {

		$data = $this->loanData(
			$this->loanBalance('16400000', 100.0, debit: 500.0) +
			$this->loanBalance('16410000', 0.0, debit: 0.01) +
			$this->loanBalance('16420000', 12500.0, debit: 1000.0)
		);

		$check = $this->getCheck($this->getChecks($data), 'loan');
		$this->assertEquals(2, $check['weight'], 'deux comptes débiteurs sur trois, un centime suffit');

		// Un report créditeur que les remboursements de l'exercice entament sans le dépasser n'est pas
		// un emprunt débiteur
		$data = $this->loanData($this->loanBalance('16400000', 10000.0, debit: 3000.0, opening: 10000.0));

		$check = $this->getCheck($this->getChecks($data), 'loan');
		$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'], 'capital restant dû créditeur, rien à corriger');
		$this->assertFalse($check['hasDebit'], 'aucun compte débiteur');

	}

	/**
	 * Un emprunt débiteur n'a pas d'écriture d'intérêts, même avec un tableau saisi : l'écart vient
	 * d'un capital qui manque, et des intérêts ne le combleraient qu'en faussant le résultat. C'est ce
	 * qu'un POST forgé reçoit de getReconciliationEntry(), et doReconcileEntry refuse alors par
	 * noEntryToWrite, le rapprochement étant trouvé.
	 */
	public function testLoanDebitHasNoEntry(): void {

		$data = $this->loanData(
			$this->loanBalance('16400000', 100.0, debit: 500.0) +
			$this->loanBalance('16410000', 9000.0)
		);
		$data['cReconciliationLoan'] = new \Collection([
			'16400000' => new Reconciliation(['id' => 1, 'amount' => 1000.0]),
			'16410000' => new Reconciliation(['id' => 2, 'amount' => 10000.0]),
		]);
		// Les comptes de l'écriture sont connus du plan : sans eux, aucune écriture ne se proposerait,
		// débiteur ou non, et le test ne distinguerait rien.
		$data['cAccountPlan'] = new \Collection(['164' => new \account\Account(['id' => 12, 'class' => '164'])]);
		$data['loanInterestsAccount'] = ['eAccount' => new \account\Account(['id' => 30, 'class' => '66116000']), 'accountLabel' => '66116000'];
		$data['loanInsuranceAccount'] = ['eAccount' => new \account\Account(['id' => 31, 'class' => '61600000']), 'accountLabel' => '61600000'];

		$check = $this->getCheck($this->getChecks($data), 'loan');

		[$gap, $entry, $eReconciliation] = ClosingLib::getReconciliationEntry($check, '16400000');
		$this->assertEquals(-1400.0, $gap, 'l\'écart au tableau est calculé');
		$this->assertEquals([], $entry, 'aucune écriture proposée pour un emprunt débiteur');
		$this->assertTrue($eReconciliation->notEmpty(), 'le rapprochement est trouvé : le refus est noEntryToWrite, pas le compte inconnu');

		[$gap, $entry] = ClosingLib::getReconciliationEntry($check, '16410000');
		$this->assertEquals(-1000.0, $gap, 'il manque du capital à l\'emprunt créditeur');
		$this->assertDiffer([], $entry, 'l\'emprunt créditeur sous le tableau garde son écriture');

	}

	/**
	 * Le bloc d'un compte débiteur suit la cause que withLoanDebitCause() a lue, et ne propose une
	 * saisie que là où un capital manque.
	 */
	public function testLoanDebitBlockFollowsTheCause(): void {

		$method = new \ReflectionMethod(FinancialYearUi::class, 'getLoanDebit');

		$render = function(array $trialBalanceLoan, FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYear = new FinancialYear()) use ($method): array {

			if($eFinancialYear->empty()) {
				$eFinancialYear = $this->financialYear();
			}

			$data = $this->loanData($trialBalanceLoan);
			$data['eFinancialYearPreviousForAllocation'] = $eFinancialYearPrevious;
			$data['cJournalCodeBilan'] = new \Collection([new \journal\JournalCode(['id' => 5])]);
			$data['cAccountPlan'] = new \Collection(['164' => new \account\Account(['id' => 12, 'class' => '164'])]);

			$check = $this->getCheck($this->getChecks($data), 'loan');

			return [
				$method->invoke(new FinancialYearUi(), $this->eStructure, $eFinancialYear, $check, '16400000', $check['balances']['16400000']),
				$check['balances']['16400000'],
			];

		};

		$debit = $this->loanBalance('16400000', 0.0, debit: 806.52);
		$eFinancialYearClosed = $this->previousFinancialYear(FinancialYear::CLOSE);

		// Aucun exercice précédent dans Ouvretaferme ni aucun à-nouveau : c'est tout le bilan de départ qui manque
		[$h, $balance] = $render($debit, new FinancialYear());
		$this->assertEquals([ClosingLib::LOAN_DEBIT_NEVER_ENTERED, 806.52], [$balance['debitCause'], round($balance['debit'] - $balance['credit'], 2)], 'jamais saisi : l\'écart et sa cause');
		$this->assertTrue(str_contains($h, '&date=2025-01-01'), 'jamais saisi : la saisie est datée du premier jour');
		$this->assertTrue(str_contains($h, '&journalCode=5'), 'jamais saisi : journal de bilan prérempli');
		$this->assertFalse(str_contains($h, 'balanceType=opening'), 'jamais saisi : aucun bilan de départ à comparer');

		// D'autres à-nouveaux enregistrés, pas celui de l'emprunt : une autre somme de départ compense
		[$h, $balance] = $render($debit, new FinancialYear(), $this->financialYear(hasOpeningBalance: TRUE));
		$this->assertEquals(ClosingLib::LOAN_DEBIT_NEVER_ENTERED, $balance['debitCause'], 'à-nouveaux sans l\'emprunt : la cause');
		$this->assertTrue(str_contains($h, '/exercice/1/etats-financiers/bilan?balanceType=opening"'), 'à-nouveaux sans l\'emprunt : le bilan de départ se compare');
		$this->assertTrue(str_contains($h, '&date=2025-01-01'), 'à-nouveaux sans l\'emprunt : la saisie est datée du premier jour');

		// Un exercice précédent tenu au livre des recettes ne reportait pas d'emprunt
		[, $balance] = $render($debit, $this->previousFinancialYear(FinancialYear::CLOSE, FinancialYear::CASH_RECEIPTS));
		$this->assertEquals(ClosingLib::LOAN_DEBIT_NEVER_ENTERED, $balance['debitCause'], 'précédent au livre des recettes : saisie du bilan de départ');

		// Exercice précédent clos en comptabilité complète, sans report : le capital manque depuis son ouverture
		[$h, $balance] = $render($debit, $eFinancialYearClosed);
		$this->assertEquals(ClosingLib::LOAN_DEBIT_NOT_REPORTED, $balance['debitCause'], 'non reporté : la cause');
		$this->assertTrue(str_contains($h, '/exercice/2/etats-financiers/bilan?balanceType=opening"'), 'non reporté : le bilan de départ du précédent se compare');
		$this->assertFalse(str_contains($h, '&date='), 'non reporté : aucune date préremplie');

		// Exercice précédent pas encore clos : le report viendra de sa clôture, rien à saisir
		[$h, $balance] = $render($debit, $this->previousFinancialYear(FinancialYear::OPEN));
		$this->assertEquals(ClosingLib::LOAN_DEBIT_PREVIOUS_OPEN, $balance['debitCause'], 'précédent ouvert : la cause');
		$this->assertFalse(str_contains($h, 'operation:create'), 'précédent ouvert : aucune saisie');

		// Le capital reporté sur un compte voisin : en saisir un ici compterait l'emprunt deux fois
		[$h, $balance] = $render($debit + $this->loanBalance('16410000', 18317.69, opening: 18317.69), $eFinancialYearClosed);
		$this->assertEquals([ClosingLib::LOAN_DEBIT_SIBLING, ['16410000']], [$balance['debitCause'], $balance['debitSiblings']], 'voisin : les deux comptes sont nommés');
		$this->assertFalse(str_contains($h, 'operation:create'), 'voisin : aucune saisie');
		$this->assertTrue(str_contains($h, '/grand-livre?accountLabel=16400000'), 'voisin : les écritures du compte se consultent');

		// Plusieurs voisins : aucun solde ne se vire d'un coup, chaque remboursement retrouve son emprunt
		[, $balance] = $render($debit + $this->loanBalance('16410000', 18317.69, opening: 18317.69) + $this->loanBalance('16420000', 500.0, opening: 500.0), $eFinancialYearClosed);
		$this->assertEquals(['16410000', '16420000'], $balance['debitSiblings'], 'deux voisins');

		[, $balance] = $render($debit + $this->loanBalance('16410000', 18317.69, opening: 18317.69) + $this->loanBalance('16420000', 500.0, opening: 500.0) + $this->loanBalance('16430000', 300.0, opening: 300.0), $eFinancialYearClosed);
		$this->assertEquals(['16410000', '16420000', '16430000'], $balance['debitSiblings'], 'trois voisins');

		// Report débiteur : la correction se date dans l'exercice, pas au premier jour
		[$h, $balance] = $render($this->loanBalance('16400000', 0.0, debit: 1233.33, opening: -1233.33), $eFinancialYearClosed);
		$this->assertEquals(ClosingLib::LOAN_DEBIT_REPORTED_DEBIT, $balance['debitCause'], 'report débiteur : la cause');
		$this->assertTrue(str_contains($h, '/exercice/2/etats-financiers/bilan?balanceType=opening"'), 'report débiteur : le bilan de départ du précédent se compare');
		$this->assertFalse(str_contains($h, '&date='), 'report débiteur : aucune date préremplie');
		$this->assertTrue(str_contains($h, '/grand-livre?accountLabel=16400000'), 'report débiteur : les écritures du compte se consultent');

		// Report d'un exercice que la structure n'a pas tenu dans Ouvretaferme, une reprise de FEC :
		// la période se dit par ses dates, sans bilan de départ à ouvrir
		[$h, $balance] = $render($this->loanBalance('16400000', 0.0, debit: 1233.33, opening: -1233.33), new FinancialYear());
		$this->assertEquals(ClosingLib::LOAN_DEBIT_REPORTED_DEBIT, $balance['debitCause'], 'report sans exercice précédent : la cause');
		$this->assertFalse(str_contains($h, 'balanceType=opening'), 'report sans exercice précédent : aucun lien vers un bilan absent');

		// Report créditeur dépassé : les remboursements de l'exercice sont à vérifier, rien à saisir
		[$h, $balance] = $render($this->loanBalance('16400000', 1000.0, debit: 1500.0, opening: 1000.0), $eFinancialYearClosed);
		$this->assertEquals([ClosingLib::LOAN_DEBIT_EXCEEDED, 1000.0], [$balance['debitCause'], $balance['opening']], 'report créditeur : le report est dit');
		$this->assertFalse(str_contains($h, 'operation:create'), 'report créditeur : aucune saisie');

	}

	/**
	 * L'ordre des causes, quand plusieurs pourraient valoir : un report du compte lui-même prime, puis
	 * un exercice précédent pas encore clos, qui n'a reporté aucun compte, puis un report sur un
	 * compte voisin. Un compte créditeur n'a pas de cause.
	 */
	public function testLoanDebitCauseOrder(): void {

		$balances = fn(array $trialBalanceLoan) => array_map(fn(array $balance) => $balance + ['isDebit' => ($balance['credit'] < $balance['debit'])], $trialBalanceLoan);

		$debit = $this->loanBalance('16400000', 0.0, debit: 806.52);
		$sibling = $this->loanBalance('16410000', 18317.69, opening: 18317.69);

		$cause = fn(array $trialBalanceLoan, FinancialYear $eFinancialYearPrevious) => ClosingLib::withLoanDebitCause($balances($trialBalanceLoan), $eFinancialYearPrevious)['16400000']['debitCause'];

		$this->assertEquals(ClosingLib::LOAN_DEBIT_PREVIOUS_OPEN, $cause($debit + $sibling, $this->previousFinancialYear(FinancialYear::OPEN)), 'un précédent ouvert prime sur un voisin');
		$this->assertEquals(ClosingLib::LOAN_DEBIT_SIBLING, $cause($debit + $sibling, $this->previousFinancialYear(FinancialYear::CLOSE)), 'un voisin prime sur le capital non reporté');
		$this->assertEquals(ClosingLib::LOAN_DEBIT_SIBLING, $cause($debit + $sibling, new FinancialYear()), 'un voisin prime sur le capital jamais saisi');
		$this->assertEquals(ClosingLib::LOAN_DEBIT_REPORTED_DEBIT, $cause($this->loanBalance('16400000', 0.0, debit: 1233.33, opening: -1233.33) + $sibling, $this->previousFinancialYear(FinancialYear::OPEN)), 'le report du compte prime sur tout');

		$result = ClosingLib::withLoanDebitCause($balances($debit + $sibling), $this->previousFinancialYear(FinancialYear::CLOSE));
		$this->assertEquals(NULL, $result['16410000']['debitCause'], 'un compte créditeur n\'a pas de cause');
		$this->assertEquals(['16410000'], $result['16400000']['debitSiblings'], 'le voisin est nommé');

		// Un voisin est un emprunt de même nature (même racine à trois chiffres), et pas des intérêts
		// courus (quatrième chiffre 8), qui ne portent pas de capital
		$interests = $this->loanBalance('16480000', 120.0, opening: 120.0);
		$this->assertEquals(ClosingLib::LOAN_DEBIT_NOT_REPORTED, $cause($debit + $interests, $this->previousFinancialYear(FinancialYear::CLOSE)), 'des intérêts courus de la même racine ne font pas un voisin');

		$other = $this->loanBalance('16500000', 400.0, opening: 400.0) + $this->loanBalance('16870000', 300.0, opening: 300.0);
		$this->assertEquals(ClosingLib::LOAN_DEBIT_NOT_REPORTED, $cause($debit + $other, $this->previousFinancialYear(FinancialYear::CLOSE)), 'un dépôt ou une autre dette reportés ne font pas un voisin');

		$result = ClosingLib::withLoanDebitCause($balances($this->loanBalance('16870000', 0.0, debit: 50.0) + $this->loanBalance('16810000', 300.0, opening: 300.0) + $this->loanBalance('16880000', 80.0, opening: 80.0)), $this->previousFinancialYear(FinancialYear::CLOSE));
		$this->assertEquals(['16810000'], $result['16870000']['debitSiblings'], 'la racine se lit sur le compte débiteur, hors de 164 aussi');
		$this->assertEquals(['16410000'], ClosingLib::withLoanDebitCause($balances($debit + $sibling + $interests), $this->previousFinancialYear(FinancialYear::CLOSE))['16400000']['debitSiblings'], 'seul le compte de capital est nommé');

	}

	/** L'exercice qui précède celui de financialYear(), tel que la base le rend. */
	private function previousFinancialYear(string $status, string $accountingMode = FinancialYear::ACCOUNTING): FinancialYear {

		return new FinancialYear([
			'id' => 2,
			'startDate' => '2024-01-01',
			'endDate' => '2024-12-31',
			'status' => $status,
			'closeDate' => ($status === FinancialYear::CLOSE) ? '2025-03-31' : NULL,
			'accountingMode' => $accountingMode,
		]);

	}

	/**
	 * Au livre des recettes, le point reste informatif, et le bloc qui demande de corriger le compte
	 * n'y paraît pas : il suit le statut du point, pas le solde du compte.
	 */
	public function testLoanDebitBlockFollowsTheStatus(): void {

		$data = $this->loanData($this->loanBalance('16400000', 0.0, debit: 806.52));
		$method = new \ReflectionMethod(FinancialYearUi::class, 'closeCheckLoan');

		foreach([FinancialYear::ACCOUNTING => TRUE, FinancialYear::CASH_RECEIPTS => FALSE] as $accountingMode => $hasBlock) {

			$eFinancialYear = $this->financialYear(accountingMode: $accountingMode);
			$check = $this->getCheck(ClosingLib::getChecks($this->eStructure, $eFinancialYear, $data), 'loan');

			$h = $method->invoke(new FinancialYearUi(), $this->eStructure, $eFinancialYear, $check);
			$this->assertEquals($hasBlock, str_contains($h, '&accountLabel=16400000'), $accountingMode.' : le bloc suit le statut du point');

		}

	}

	/**
	 * Une coche ne lève pas un point bloquant : celle du point des emprunts a pu être posée quand il
	 * n'était qu'informatif, et le garder coché le sortirait de l'écran pendant que la clôture reste
	 * refusée.
	 */
	public function testLoanDebitIgnoresCheck(): void {

		$cCheck = new \Collection(['loan' => new Check(['key' => 'loan', 'signature' => []])]);

		$check = ClosingLib::withCheck($this->getCheck($this->getChecks($this->loanData($this->loanBalance('16400000', 100.0, debit: 500.0))), 'loan'), $cCheck);
		$this->assertEquals(NULL, $check['checked'], 'la coche d\'un point bloquant est ignorée');

		$summary = ClosingLib::summarizeChecks([$check]);
		$this->assertEquals(0, $summary['phases'][ClosingLib::PHASE_RECONCILIATION]['verified'], 'le point bloquant n\'est pas compté vérifié');
		$this->assertEquals(1, $summary['blocking'], 'il bloque');

		$check = ClosingLib::withCheck($this->getCheck($this->getChecks($this->loanData($this->loanBalance('16400000', 12500.0))), 'loan'), $cCheck);
		$this->assertDiffer(NULL, $check['checked'], 'la coche d\'un point informatif est gardée');

	}

	/** La refermeture refuse un emprunt débiteur comme la clôture, par la même liste. */
	public function testRecloseLoanDebit(): void {

		$loanDebit = ['16400000' => new \AnonymousElement(['accountLabel' => '16400000', 'total' => -806.52])];

		$check = $this->getCheck(ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(), $this->recloseData(0.0, TRUE, loanDebitAccounts: $loanDebit)), 'loanDebit');
		$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'], 'emprunt débiteur, bloquant');
		$this->assertEquals("Corriger 1 compte d'emprunt qui a plus de remboursements que de somme empruntée", $this->title($check), 'le titre compte les comptes');
		$this->assertDiffer(NULL, $this->detail($check), 'le point dit la cause probable');
		$this->assertEquals('Voir le grand livre', FinancialYearUi::getCheckUrlLabel($check, $this->financialYear()), 'le bouton mène au grand livre');
		$this->assertTrue(str_ends_with($check['url'], '/grand-livre?accountLabel=16'), 'grand livre des comptes 16');

		$check = $this->getCheck(ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(), $this->recloseData(0.0, TRUE)), 'loanDebit');
		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'], 'aucun emprunt débiteur, conforme');
		$this->assertEquals("Aucun compte d'emprunt n'a plus de remboursements que de somme empruntée", $this->title($check), 'le titre conforme');

		$checks = ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(accountingMode: FinancialYear::CASH_RECEIPTS), $this->recloseData(0.0, TRUE, loanDebitAccounts: $loanDebit));
		$this->assertEquals(NULL, $this->getCheck($checks, 'loanDebit'), 'pas de point au livre des recettes');

	}

	/**
	 * Le point paraît à tout le monde : c'est le seul chemin du produit vers l'écran d'inventaire, et
	 * le réserver à qui a déjà des écritures de classe 3 le rendait circulaire — ces écritures ne
	 * naissent que d'un inventaire. Le régime ne dit rien non plus : une structure au micro-BA sous
	 * DJA tient une comptabilité au plan comptable agricole, avec bilan.
	 *
	 * Sans matière, il reste informatif : annoncer un inventaire conforme à qui n'a aucun compte de
	 * classe 3 ferait croire à une vérification qui n'a rien eu à examiner.
	 */
	public function testStockAlwaysOffersTheWay(): void {

		$check = $this->getCheck($this->getChecks($this->cleanData()), 'stock');

		$this->assertDiffer(NULL, $check, 'point présent sans aucun compte de stock');
		$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'], 'et informatif, pas conforme');
		$this->assertDiffer(NULL, $check['url'], 'il mène à l\'écran d\'inventaire');
		$this->assertTrue(mb_strpos($this->detail($check), 'dernier jour de l\'exercice') === FALSE, 'sans renvoyer à plus tard un exercice déjà terminé');
		$this->assertDiffer(NULL, $this->title($check), 'et porte un libellé');

		$data = $this->cleanData();
		$data['stockAccounts'] = $this->stockAccount('31100000', -2736.37, movements: 4);

		$this->assertEquals(ClosingLib::STATUS_OK, $this->getCheck($this->getChecks($data), 'stock')['status'], 'conforme dès qu\'il y a eu de la matière à examiner');

	}

	/**
	 * Sur un exercice qui n'est pas terminé, un compte de stock figé est l'état **normal** :
	 * l'inventaire est intermittent, les comptes de classe 3 ne bougent qu'à la clôture. Le point ne
	 * reproche donc rien — mesuré, 5 des 8 exercices ouverts qui portent des comptes figés ne sont
	 * pas encore arrivés à leur terme, et le point y crierait au loup toute l'année.
	 *
	 * Il reste présent pour autant : c'est par lui qu'on atteint l'écran d'inventaire, et rien
	 * n'interdit de saisir son comptage avant le dernier jour.
	 */
	public function testStockDoesNotBlameOnASimulation(): void {

		$data = $this->cleanData();
		$data['stockAccounts'] = $this->stockAccount('31100000', -2736.37);

		$eFinancialYearOver = $this->financialYear();
		$this->assertFalse($eFinancialYearOver->isClosingSimulation(), 'l\'exercice de référence est terminé');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $this->getCheck(ClosingLib::getChecks($this->eStructure, $eFinancialYearOver, $data), 'stock')['status'], 'le compte figé se signale une fois l\'exercice terminé');

		$eFinancialYearRunning = $this->financialYear();
		$eFinancialYearRunning['endDate'] = date('Y-m-d', strtotime('+1 year'));

		$this->assertTrue($eFinancialYearRunning->isClosingSimulation(), 'et en simulation sur un exercice en cours');

		$check = $this->getCheck(ClosingLib::getChecks($this->eStructure, $eFinancialYearRunning, $data), 'stock');

		$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'], 'où il ne reproche plus rien');
		$this->assertEquals([], $check['accounts'], 'et ne nomme aucun compte');

		// L'écran d'inventaire refuse un exercice en cours : le bouton y mènerait à une page fermée.
		$this->assertEquals(NULL, $check['url'], 'et ne propose pas de saisir');
		$this->assertTrue(mb_strpos($this->detail($check), 'dernier jour de l\'exercice') !== FALSE, 'l\'explication dit quand la saisie s\'ouvrira : '.$this->detail($check));

	}

	/**
	 * Le cœur du contrôle : un compte repris à l'ouverture et jamais mouvementé est resté à la
	 * valeur de l'exercice précédent. Un compte qui a bougé, lui, a reçu son écriture d'inventaire.
	 */
	public function testStockWatchesFrozenAccountsOnly(): void {

		$data = $this->cleanData();
		$data['stockAccounts'] = $this->stockAccount('31100000', -2736.37, movements: 4);

		$check = $this->getCheck($this->getChecks($data), 'stock');

		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'], 'un compte mouvementé ne retient pas');
		$this->assertEquals(0, $check['weight'], 'rien à faire');
		$this->assertEquals([], $check['accounts'], 'aucun compte listé');

		$data['stockAccounts'] = $this->stockAccount('31100000', -2736.37) + $this->stockAccount('35500000', -1233.96, movements: 2);

		$check = $this->getCheck($this->getChecks($data), 'stock');

		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'un compte figé se signale');
		$this->assertEquals(1, $check['weight'], 'seul le compte figé compte');
		$this->assertEquals(1, count($check['accounts']), 'le compte mouvementé n\'est pas listé');
		$this->assertEquals('31100000', reset($check['accounts'])['accountLabel'], 'le compte figé est nommé');
		$this->assertDiffer(NULL, $check['url'], 'le point mène au grand livre');

	}

	/**
	 * Un compte soldé à l'ouverture n'a rien à reprendre : son immobilité est l'état normal d'un
	 * stock épuisé. Sans cette exception, toute structure ayant un jour tenu un stock verrait le
	 * point revenir chaque année, sur un compte à 0,00 €.
	 */
	public function testStockIgnoresSettledAccounts(): void {

		$data = $this->cleanData();
		$data['stockAccounts'] = $this->stockAccount('31100000', 0.0);

		$check = $this->getCheck($this->getChecks($data), 'stock');

		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'], 'un compte soldé ne retient pas');

	}

	/**
	 * Le libellé conforme dit ce qui a été vérifié — que les comptes ont bougé — et rien de plus :
	 * le contrôle ne sait pas si le montant enregistré est le bon.
	 */
	public function testStockTitleStaysWithinWhatIsChecked(): void {

		$data = $this->cleanData();
		$data['stockAccounts'] = $this->stockAccount('31100000', -2736.37, movements: 4);

		$title = $this->title($this->getCheck($this->getChecks($data), 'stock'));

		$this->assertTrue(mb_strpos($title, 'écriture') !== FALSE, 'le libellé conforme parle d\'écriture reçue : '.$title);
		$this->assertTrue(mb_strpos($title, 'jour') === FALSE, 'et jamais d\'un inventaire à jour : '.$title);

		$data['stockAccounts'] = $this->stockAccount('31100000', -2736.37);
		$check = $this->getCheck($this->getChecks($data), 'stock');

		$detail = $this->detail($check);

		$this->assertDiffer(NULL, $detail, 'le point à traiter explique le geste');
		$this->assertTrue(mb_strpos($detail, 'créditant') === FALSE, 'sans dicter les écritures, que l\'écran passe lui-même : '.$detail);

	}

	/**
	 * Une structure qui ne tient aucune caisse n'a pas ce contrôle à passer. Cas vu sur une
	 * structure à qui l'écran annonçait « Cahiers de caisse clôturés et importés » alors
	 * qu'elle n'a jamais eu de cahier.
	 */
	public function testCashCheckRequiresRegister(): void {

		$data = $this->cleanData();
		$data['hasCashRegister'] = FALSE;

		$checks = $this->getChecks($data);

		$this->assertEquals(NULL, $this->getCheck($checks, 'cash'), 'pas de point caisse sans cahier de caisse');

		$data['hasCashRegister'] = TRUE;
		$this->assertDiffer(NULL, $this->getCheck($this->getChecks($data), 'cash'), 'point caisse dès qu\'un cahier existe');

	}

	/**
	 * Deux causes, deux endroits : on importe les opérations validées depuis le menu d'import,
	 * mais on clôture un cahier depuis le cahier lui-même. Le point doit envoyer au bon endroit.
	 */
	public function testCashPointsToTheRightPlace(): void {

		$data = $this->cleanData();
		// Le cahier d'origine, que withCashState() lit pour reporter le décompte sur sa ligne.
		$data['cCashToImport'] = new \Collection([new \AnonymousElement(['register' => new \AnonymousElement(['id' => 1]), 'operations' => 7])]);

		$check = $this->getCheck($this->getChecks($data), 'cash');
		$this->assertTrue(str_contains($check['url'], 'import'), 'import des opérations quand il en reste à importer');
		$this->assertEquals(7, $check['weight'], 'poids = nombre d\'opérations à importer');

		$data = $this->cleanData();
		$data['cRegisterToClose'] = new \Collection([new \AnonymousElement(['id' => 1, 'closedAt' => NULL])]);

		$check = $this->getCheck($this->getChecks($data), 'cash');
		$this->assertTrue(str_contains($check['url'], 'cahier-de-caisse'), 'cahiers de caisse quand il en reste à clôturer');
		$this->assertEquals(1, $check['weight'], 'poids = nombre de cahiers à clôturer');

	}

	/**
	 * Un compte de caisse créditeur fait naître un point à vérifier, qui ne bloque pas et mène au grand
	 * livre de la caisse. Sans compte créditeur, pas de point : il n'a pas d'état conforme. Au livre des
	 * recettes, qui admet une recette sans contrepartie, il se tait.
	 */
	public function testCashCreditWatchesOutOfCashReceipts(): void {

		$this->assertEquals(NULL, $this->getCheck($this->getChecks($this->cleanData()), 'cashCredit'), 'aucune caisse créditrice, pas de point');

		$data = $this->cleanData();
		$data['cashCreditAccounts'] = [['accountLabel' => '53000000', 'total' => 110.00], ['accountLabel' => '53010000', 'total' => 0.01]];

		$check = $this->getCheck($this->getChecks($data), 'cashCredit');

		$this->assertEquals(
			[ClosingLib::STATUS_WATCH, ClosingLib::PHASE_ENTRY, 2, $data['cashCreditAccounts']],
			[$check['status'] ?? NULL, $check['phase'] ?? NULL, $check['weight'] ?? NULL, $check['accounts'] ?? NULL],
			'deux caisses créditrices : un point à vérifier, deux comptes'
		);
		$this->assertEquals(\structure\StructureUi::urlJournal($this->eStructure, $this->financialYear()).'/grand-livre?accountLabel='.\account\AccountSetting::CASH_ACCOUNT_CLASS, $check['url'], 'le bouton mène au grand livre des comptes de caisse');
		$this->assertDiffer(NULL, $this->detail($check), 'le point dit pourquoi une caisse créditrice est à corriger');
		$this->assertFalse(in_array('cashCredit', ClosingLib::CLOSE_REFUSALS, TRUE), 'pas une cause de refus de la clôture');

		$this->assertEquals(NULL, $this->getCheck($this->getChecks($data, FinancialYear::CASH, accountingMode: FinancialYear::CASH_RECEIPTS), 'cashCredit'), 'au livre des recettes, pas de point');

	}

	/**
	 * La règle du bilan, compte par compte : une caisse débitrice ne masque pas une caisse créditrice, un
	 * compte soldé au centime ne compte pas, et seule la classe 53 est lue.
	 */
	public function testGetCashCreditAccounts(): void {

		$trialBalance = $this->accountBalance('53000000', 'Caisse', debit: 900.00, credit: 100.00)
			+ $this->accountBalance('53010000', 'Caisse du marché', debit: 40.00, credit: 150.00)
			+ $this->accountBalance('53020000', 'Caisse soldée', debit: 12.345, credit: 12.345)
			+ $this->accountBalance('51200000', 'Banque', credit: 500.00);

		$this->assertEquals(
			[['accountLabel' => '53010000', 'total' => 110.00]],
			ClosingLib::getCashCreditAccounts($trialBalance),
			'la seule caisse créditrice, crédit moins débit, à côté d\'une caisse débitrice qui pèse plus lourd'
		);

		$this->assertEquals([], ClosingLib::getCashCreditAccounts($this->accountBalance('53000000', 'Caisse', debit: 900.00, credit: 100.00)), 'une caisse débitrice seule : rien');

	}

	/**
	 * Les tiers dont une somme reste due au-delà de la dernière tranche de l'ancienneté (bout 38) : un
	 * point d'information de l'inventaire, sans bouton, dont chaque ligne mène à l'onglet « Ancienneté »
	 * de son tiers, du côté où il se trouve et arrêté au dernier jour de l'exercice (retour du
	 * 21/09/2026 : un seul bouton n'ouvrait qu'un côté). Le point n'existe pas quand la liste est vide.
	 * Le seuil est celui de l'onglet, sa dernière tranche, pour que le point et l'écran disent la même chose.
	 */
	public function testOverdueThirdPartyInformsFromTheAgedView(): void {

		$data = $this->cleanData();
		$data['overdueThirdParties'] = $this->overdueThirdParties();

		$checks = $this->getChecks($data);
		$check = $this->getCheck($checks, 'overdueThirdParty');

		$this->assertDiffer(NULL, $check, 'le point est là');
		$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'], 'il informe');
		$this->assertEquals(ClosingLib::PHASE_INVENTORY, $check['phase'], 'à l\'inventaire');
		$this->assertEquals(2, $check['weight'], 'deux tiers à examiner');
		$this->assertFalse(array_key_exists('url', $check), 'pas de bouton sur le point, les tiers étant des deux côtés');
		$this->assertEquals(NULL, FinancialYearUi::getCheckUrlLabel($check, $this->financialYear()), 'donc pas de libellé');
		$this->assertEquals('Examiner 2 tiers dont une somme reste due depuis plus de 90 jours', $this->title($check), 'le titre compte les tiers et dit le seuil');
		$this->assertDiffer(NULL, $this->detail($check), 'et l\'explication dit d\'où part le retard');
		$this->assertEquals(0, ClosingLib::summarizeChecks($checks)['blocking'], 'rien ne bloque');

		// Chaque ligne du tableau mène à l'ancienneté de son tiers, de son côté, au dernier jour de l'exercice
		$table = new \journal\ThirdPartyBalanceUi()->listOverdueForClosing($this->eStructure, $this->financialYear(), $check);
		preg_match_all('/href="([^"]+)"/', $table, $links);

		$this->assertEquals(2, count($links[1]), 'un lien par tiers : '.$table);
		$this->assertTrue(str_contains($links[1][0], 'view=aged') and str_contains($links[1][0], 'thirdParty=thirdParty-17') and str_contains($links[1][0], 'date=2025-12-31') and str_contains($links[1][0], 'side=') === FALSE, 'le client, dans l\'onglet des clients : '.$links[1][0]);
		$this->assertTrue(str_contains($links[1][1], 'view=aged') and str_contains($links[1][1], 'thirdParty=account-40100000') and str_contains($links[1][1], 'side=supplier'), 'le fournisseur, dans l\'onglet des fournisseurs : '.$links[1][1]);

		// Un seul tiers : le titre passe au singulier
		$data['overdueThirdParties'] = array_values(array_filter($data['overdueThirdParties'], fn(array $row) => $row['side'] === \journal\ThirdPartyBalanceLib::SUPPLIER));
		$check = $this->getCheck($this->getChecks($data), 'overdueThirdParty');

		$this->assertEquals('Examiner un tiers dont une somme reste due depuis plus de 90 jours', $this->title($check), 'au singulier');

		$this->assertEquals(NULL, $this->getCheck($this->getChecks($this->cleanData()), 'overdueThirdParty'), 'sans tiers ancien, pas de point');

	}

	/** Deux tiers que l'ancienneté range dans sa dernière tranche, tels que ThirdPartyBalanceLib::getOverdue() les rend : un client, puis un compte fournisseur sans tiers. */
	private function overdueThirdParties(): array {

		return [
			['key' => 'thirdParty-17', 'side' => \journal\ThirdPartyBalanceLib::CUSTOMER, 'eThirdParty' => new \thirdParty\ThirdParty(['id' => 17, 'name' => 'Les Hauts Prés']), 'name' => 'Les Hauts Prés', 'accounts' => ['411HAUTE'], 'balance' => 720.00, 'overdue' => 720.00],
			['key' => 'account-40100000', 'side' => \journal\ThirdPartyBalanceLib::SUPPLIER, 'eThirdParty' => new \thirdParty\ThirdParty(), 'name' => 'Fournisseurs', 'accounts' => ['40100000'], 'balance' => 500.00, 'overdue' => 500.00],
		];

	}

	/** Une FNP entière, telle que ClosingAccrualLib::getCandidates() la rend : le point en tire aussi ses lignes d'écriture (bout 39c). */
	private function accrualCandidate(): array {

		return [
			'family' => ClosingAccrualLib::FAMILY_SUPPLIER,
			'source' => ClosingAccrualLib::SOURCE_INVOICING,
			'id' => 1,
			'key' => 'fnp-invoicing-1',
			'isChecked' => TRUE,
			'isNew' => FALSE,
			'eInvoicing' => new \invoicing\Invoicing(['seller' => new \thirdParty\ThirdParty()]),
			'eInvoice' => new \selling\Invoice(),
			'eSale' => new \selling\Sale(),
			'eCash' => new \cash\Cash(),
			'name' => 'Coopérative du décor',
			'document' => 'F-0001',
			'documentDate' => '2026-01-06',
			'deliveredAt' => NULL,
			'periodStartDate' => '2025-12-01',
			'periodEndDate' => '2025-12-31',
			'daysInYear' => 31,
			'daysTotal' => 31,
			'amountExcludingVat' => 100.00,
			'vat' => 20.00,
			'amountIncludingVat' => 120.00,
			'accounts' => ['60700000' => ['amountExcludingVat' => 100.00, 'vat' => 20.00]],
			'counterpartLabel' => '40800000',
			'vatLabels' => ['60700000' => '44586000'],
			'vatDeducted' => [],
			'vatDeductedPeriod' => NULL,
		];

	}

	/** Une charge constatée d'avance telle que ClosingDeferralLib::getCandidates() la rend : une facture reçue de 100 dont un quart couvre l'exercice suivant. */
	private function deferralCandidate(): array {

		return [
			'family' => ClosingDeferralLib::FAMILY_CHARGE,
			'source' => ClosingDeferralLib::SOURCE_INVOICING,
			'id' => 1,
			'key' => 'charge-invoicing-1',
			'isChecked' => TRUE,
			'isNew' => FALSE,
			'eInvoicing' => new \invoicing\Invoicing(['seller' => new \thirdParty\ThirdParty()]),
			'eSale' => new \selling\Sale(),
			'eDeferral' => new \journal\Deferral(),
			'eOperation' => new \journal\Operation(),
			'name' => 'Assureur du décor',
			'document' => 'F-0002',
			'documentDate' => '2026-10-01',
			'deliveredAt' => NULL,
			'periodStartDate' => '2026-10-01',
			'periodEndDate' => '2027-01-31',
			'daysDeferred' => 31,
			'daysTotal' => 123,
			'periods' => NULL,
			'amountTotal' => 100.00,
			'amountExcludingVat' => 25.00,
			'accounts' => ['61600000' => 25.00],
		];

	}

	/** Les CCA et PCA suivent les FNP et FAE : sans objet en trésorerie, et à l'engagement le point porte les candidates lues et les lignes qu'il en tire, 486 au débit contre la charge. */
	public function testDeferralOnlyOutOfCashAccounting(): void {

		$data = $this->cleanData();
		$data['deferralCandidates'] = [$this->deferralCandidate()];

		$check = $this->getCheck($this->getChecks($data, FinancialYear::ACCRUAL), 'deferral');
		$this->assertDiffer(NULL, $check, 'point CCA/PCA à l\'engagement');
		$this->assertEquals($data['deferralCandidates'], $check['candidates'], 'qui porte les candidates lues');
		$this->assertEquals([['48600000', \journal\Operation::DEBIT, 25.00], ['61600000', \journal\Operation::CREDIT, 25.00]], array_map(fn($line) => [$line['accountLabel'], $line['type'], $line['amount']], $check['entry']), 'et les lignes qu\'elles donnent');
		$this->assertEquals([FALSE, NULL], [$check['isWritten'], $check['writtenHash']], 'rien de passé');
		$this->assertEquals([[], 25.00, 25.00, 0.0, FALSE, 0], [$check['manualCandidates'], $check['amount'], $check['checkedTotal'], $check['writtenTotal'], $check['isDiverging'], $check['newCandidates']], 'aucune ligne saisie, le montant est ce qui est coché, rien ne diverge');

		$check = $this->getCheck($this->getChecks($this->cleanData(), FinancialYear::ACCRUAL), 'deferral');
		$this->assertEquals([[], NULL, 0.0], [$check['entry'], $check['amount'], $check['checkedTotal']], 'sans candidate ni groupe, le point ne porte pas de montant');

		$checks = $this->getChecks($this->cleanData(), FinancialYear::CASH);
		$this->assertEquals(NULL, $this->getCheck($checks, 'deferral'), 'pas de point CCA/PCA en trésorerie');

	}

	/**
	 * À l'engagement, le point porte ce que la lecture a trouvé, et les lignes qu'il en tire. En
	 * trésorerie, il porte les créances et dettes dues au dernier jour (lot créances et dettes), à
	 * surveiller quand il en trouve ; le livre des recettes, qui n'a pas de bilan, n'a pas le point.
	 */
	public function testAccrualPointByTenure(): void {

		$data = $this->cleanData();
		$data['accrualCandidates'] = [$this->accrualCandidate()];

		$check = $this->getCheck($this->getChecks($data, FinancialYear::ACCRUAL), 'accrual');
		$this->assertDiffer(NULL, $check, 'point FNP/FAE à l\'engagement');
		$this->assertEquals($data['accrualCandidates'], $check['candidates'], 'qui porte les candidates lues');
		$this->assertEquals([['60700000', 100.00], ['44586000', 20.00], ['40800000', 120.00]], array_map(fn($line) => [$line['accountLabel'], $line['amount']], $check['entry']), 'et les lignes qu\'elles donnent');
		$this->assertEquals([FALSE, NULL], [$check['isWritten'], $check['writtenHash']], 'rien de passé');
		$this->assertEquals([[], 120.00, 120.00, 0.0, FALSE, 0], [$check['manualCandidates'], $check['amount'], $check['checkedTotal'], $check['writtenTotal'], $check['isDiverging'], $check['newCandidates']], 'aucune ligne saisie, le montant est ce qui est coché, rien ne diverge');

		$check = $this->getCheck($this->getChecks($this->cleanData(), FinancialYear::ACCRUAL), 'accrual');
		$this->assertEquals([[], NULL, 0.0], [$check['entry'], $check['amount'], $check['checkedTotal']], 'sans candidate ni groupe, le point ne porte pas de montant');

		$check = $this->getCheck($this->getChecks($this->cleanData(), FinancialYear::CASH), 'accrual');
		$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'], 'en trésorerie, sans créance ni dette, le point n\'a rien à surveiller');

		$check = $this->getCheck($this->getChecks($data, FinancialYear::CASH), 'accrual');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'avec une dette due au dernier jour, il est à surveiller');

		$checks = $this->getChecks($this->cleanData(), FinancialYear::CASH, accountingMode: FinancialYear::CASH_RECEIPTS);
		$this->assertEquals(NULL, $this->getCheck($checks, 'accrual'), 'pas de point au livre des recettes');

	}

	/**
	 * Une facture de 100 € HT dont la déclaration de novembre a déduit les 20 € de TVA, décochée au point des dettes :
	 * rien ne solde le 44585 que la déclaration a crédité, le point est à vérifier, jamais bloquant, et compte la
	 * facture par sa trace. Cochée, l'écriture proposée le débite des 20 € et le compte est soldé. Les quatre régimes
	 * se parcourent comme `\account\AccountingTest::eachRegime()`, dont cette classe sans base n'hérite pas : seule la
	 * comptabilité complète assujettie a le point, le livre des recettes n'ayant pas de bilan et une structure non
	 * assujettie pas de déclaration. À l'engagement, la facture entre par son import et la trace ne laisse rien au 44585.
	 */
	public function testVatUnpaidDeductedByRegime(): void {

		foreach([FinancialYear::ACCOUNTING, FinancialYear::CASH_RECEIPTS] as $accountingMode) {

			foreach([TRUE, FALSE] as $hasVat) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$data = $this->deductedData(isChecked: FALSE);
				$data['hasVat'] = $hasVat;

				$check = $this->getCheck($this->getChecks($data, FinancialYear::CASH, accountingMode: $accountingMode), 'vatUnpaidDeducted');

				if($accountingMode === FinancialYear::ACCOUNTING and $hasVat) {
					$this->assertEquals([ClosingLib::STATUS_WATCH, ClosingLib::PHASE_ENTRY, ClosingLib::THEME_BALANCE, -20.00, 1, 1], [$check['status'], $check['phase'], $check['theme'], $check['amount'], $check['count'], $check['weight']], $label.' : à vérifier, au point des dettes, les 20 € créditeurs d\'une facture');
				} else {
					$this->assertEquals(NULL, $check, $label.' : pas de point');
				}

			}

		}

		$data = $this->deductedData(isChecked: FALSE);

		$this->assertEquals(NULL, $this->getCheck($this->getChecks($data, FinancialYear::ACCRUAL), 'vatUnpaidDeducted'), 'à l\'engagement, pas de point');

		$checks = $this->getChecks($data, FinancialYear::CASH);
		$this->assertEquals(0, ClosingLib::summarizeChecks($checks)['blocking'], 'le 44585 créditeur ne bloque pas la clôture');
		$this->assertTrue($this->title($this->getCheck($checks, 'vatUnpaidDeducted'), FinancialYear::CASH) !== '', 'le point a un libellé');

		$check = $this->getCheck($this->getChecks($this->deductedData(isChecked: TRUE), FinancialYear::CASH), 'vatUnpaidDeducted');
		$this->assertEquals([ClosingLib::STATUS_OK, NULL, 0, 0], [$check['status'], $check['amount'], $check['count'], $check['weight']], 'cochée, l\'écriture proposée solde le compte');

		// Le lien du point renvoie au groupe de l'écriture des dettes, seul moyen d'ouvrir la pile où ce point se range
		$data = $this->deductedData(isChecked: FALSE);
		$this->assertEquals(NULL, $this->getCheck($this->getChecks($data, FinancialYear::CASH), 'vatUnpaidDeducted')['accrualHash'], 'écriture des dettes non passée, pas de groupe');

		$data['cReconciliationAccrual'] = new \Collection([new \financialYear\Reconciliation(['hash' => '1b4cbis0000000000000'])]);
		$this->assertEquals('1b4cbis0000000000000', $this->getCheck($this->getChecks($data, FinancialYear::CASH), 'vatUnpaidDeducted')['accrualHash'], 'écriture des dettes passée, le groupe qu\'elle a écrit');

	}

	/**
	 * Le nombre de factures se lit dans les traces, le montant dans la balance. Deux factures tracées décochées, une
	 * tracée cochée et une sans trace, et 5 € crédités au 44585 par une autre écriture : 50 € de taxe restent sans
	 * dette sur les deux, le compte est créditeur de 55 €, et le point dit deux factures.
	 */
	public function testVatUnpaidDeductedCountsTraces(): void {

		$traced = fn(int $id, float $vat, bool $isChecked) => [
			'id' => $id,
			'key' => 'fnp-invoicing-'.$id,
			'isChecked' => $isChecked,
			'vatDeducted' => ['60700000' => $vat],
			'vatDeductedPeriod' => ['from' => '2025-11-01', 'to' => '2025-11-30'],
		] + $this->accrualCandidate();

		$candidates = [
			$traced(1, 20.00, FALSE),
			$traced(2, 30.00, FALSE),
			$traced(3, 10.00, TRUE),
			['id' => 4, 'key' => 'fnp-invoicing-4', 'isChecked' => FALSE] + $this->accrualCandidate(),
		];

		$balance = $this->accountBalance('44585000', 'TVA déduite', credit: 65.00);

		// L'écriture proposée débite les 10 € de la facture cochée
		$entry = [['accountLabel' => '44585000', 'type' => \journal\Operation::DEBIT, 'amount' => 10.00]];

		$this->assertEquals(['status' => ClosingLib::STATUS_WATCH, 'amount' => -55.00, 'count' => 2], ClosingAccrualLib::getDeductedCheck($candidates, $entry, FALSE, $balance), 'deux factures tracées décochées, 55 € créditeurs');
		$this->assertEquals(['status' => ClosingLib::STATUS_WATCH, 'amount' => -65.00, 'count' => 2], ClosingAccrualLib::getDeductedCheck($candidates, $entry, TRUE, $balance), 'une écriture passée est déjà dans la balance : la proposée ne compte plus');

		$this->assertEquals(['status' => ClosingLib::STATUS_WATCH, 'amount' => -5.00, 'count' => 0], ClosingAccrualLib::getDeductedCheck([], [], FALSE, $this->accountBalance('44585000', 'TVA déduite', credit: 5.00)), 'sans trace, le solde créditeur reste à vérifier');
		$this->assertEquals(NULL, ClosingAccrualLib::getDeductedCheck([], [], FALSE, []), 'sans trace ni solde, pas de point');
		$this->assertEquals(NULL, ClosingAccrualLib::getDeductedCheck($candidates, [], FALSE, $this->accountBalance('44585000', 'TVA déduite', debit: 15.00)), 'débiteur, pas de point');
		$this->assertEquals(['status' => ClosingLib::STATUS_OK, 'amount' => NULL, 'count' => 2], ClosingAccrualLib::getDeductedCheck($candidates, [], FALSE, $this->accountBalance('44585000', 'TVA déduite', debit: 65.00, credit: 65.00)), 'soldé, conforme');

		$check = $this->getCheck($this->getChecks(['accrualCandidates' => $candidates, 'trialBalanceVat' => $balance] + $this->cleanData(), FinancialYear::CASH), 'vatUnpaidDeducted');
		$this->assertTrue($this->detail($check) !== NULL, 'le point nomme le geste');

	}

	/**
	 * Le règlement d'une facture que la déclaration de novembre a déduite est rapproché mais pas importé : la facture,
	 * réglée, sort des dettes à constater, et les 20 € de la déclaration restent au crédit du 44585. Le point est à
	 * vérifier sans facture à cocher, et dit d'importer les règlements. Importé, le règlement débite le 44585 des 20 € :
	 * sans trace ni solde, le point disparaît, il ne passe pas à conforme. Mesuré en dev sur une structure de recette
	 * le 2026-11-26. Le lien passe par la clé du point des dettes, sans groupe à cette date.
	 */
	public function testVatUnpaidDeductedPaymentNotImported(): void {

		foreach([FinancialYear::ACCOUNTING, FinancialYear::CASH_RECEIPTS] as $accountingMode) {

			foreach([TRUE, FALSE] as $hasVat) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$data = $this->cleanData();
				$data['hasVat'] = $hasVat;
				$data['trialBalanceVat'] = $this->accountBalance('44585000', 'TVA déduite', credit: 20.00);

				$check = $this->getCheck($this->getChecks($data, FinancialYear::CASH, accountingMode: $accountingMode), 'vatUnpaidDeducted');

				if($accountingMode === FinancialYear::ACCOUNTING and $hasVat) {
					$this->assertEquals([ClosingLib::STATUS_WATCH, -20.00, 0, 0, NULL], [$check['status'], $check['amount'], $check['count'], $check['weight'], $check['accrualHash']], $label.' : à vérifier, les 20 € créditeurs sans facture à cocher ni écriture passée');
				} else {
					$this->assertEquals(NULL, $check, $label.' : pas de point');
				}

			}

		}

		$data = $this->cleanData();
		$data['trialBalanceVat'] = $this->accountBalance('44585000', 'TVA déduite', credit: 20.00);

		$check = $this->getCheck($this->getChecks($data, FinancialYear::CASH), 'vatUnpaidDeducted');
		$checkOne = $this->getCheck($this->getChecks($this->deductedData(isChecked: FALSE), FinancialYear::CASH), 'vatUnpaidDeducted');

		$this->assertTrue($this->detail($check) !== NULL, 'sans facture à cocher, le point nomme quand même le geste');
		$this->assertDiffer($this->detail($checkOne), $this->detail($check), 'et ce n\'est pas celui d\'une facture à cocher');
		$this->assertTrue(str_contains($this->detail($check), FinancialYearUi::urlCheckByKey($this->financialYear(), \financialYear\ReconciliationLib::CHECK_ACCRUAL)), 'le lien demande le point des dettes par sa clé');

		$data['trialBalanceVat'] = $this->accountBalance('44585000', 'TVA déduite', debit: 20.00, credit: 20.00);
		$this->assertEquals(NULL, $this->getCheck($this->getChecks($data, FinancialYear::CASH), 'vatUnpaidDeducted'), 'le règlement importé solde le compte, le point disparaît');

	}

	/**
	 * L'écriture des dettes est passée le 2026-01-10 sur une facture cochée, que la déclaration n'avait pas encore déduite :
	 * elle a écrit sa taxe au 44586. La déclaration déposée ensuite déduit les 20 € et crédite le 44585, que l'écriture
	 * passée ne débite pas. La facture, tracée et cochée, n'est plus à cocher : le point est à vérifier sans facture, et
	 * son lien passe par le groupe de l'écriture. Proposée de nouveau, l'écriture débiterait le 44585 : c'est ce qui
	 * sépare ce cas d'une écriture qui reste à passer. En dev, la reprise est refusée dès que la déclaration a numéroté
	 * l'écriture du dernier jour (`Reconciliation::entryValidated`, mesuré sur une structure de recette le 2026-11-26).
	 */
	public function testVatUnpaidDeductedDeclaredAfterEntry(): void {

		$candidate = [
			'isChecked' => FALSE,
			'isAccountMissing' => FALSE,
			'vatDeducted' => ['60700000' => 20.00],
			'vatDeductedPeriod' => ['from' => '2025-12-01', 'to' => '2025-12-31'],
		] + $this->accrualCandidate();

		$written = fn(string $accountLabel, string $type, float $amount) => new \journal\Operation(['document' => 'F-0001', 'createdAt' => '2026-01-10 10:00:00', 'accountLabel' => $accountLabel, 'type' => $type, 'amount' => $amount]);

		$cOperationAccrual = new \Collection([
			$written('60700000', \journal\Operation::DEBIT, 100.00),
			$written('44586000', \journal\Operation::DEBIT, 20.00),
			$written('40800000', \journal\Operation::CREDIT, 120.00),
		]);

		foreach([FinancialYear::ACCOUNTING, FinancialYear::CASH_RECEIPTS] as $accountingMode) {

			foreach([TRUE, FALSE] as $hasVat) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$data = $this->cleanData();
				$data['hasVat'] = $hasVat;
				$data['accrualCandidates'] = [$candidate];
				$data['cOperationAccrual'] = $cOperationAccrual;
				$data['cReconciliationAccrual'] = new \Collection([new \financialYear\Reconciliation(['hash' => '1b4cter0000000000000'])]);
				$data['trialBalanceVat'] = $this->accountBalance('44585000', 'TVA déduite', credit: 20.00);

				$check = $this->getCheck($this->getChecks($data, FinancialYear::CASH, accountingMode: $accountingMode), 'vatUnpaidDeducted');

				if($accountingMode === FinancialYear::ACCOUNTING and $hasVat) {
					$this->assertEquals([ClosingLib::STATUS_WATCH, -20.00, 0, '1b4cter0000000000000'], [$check['status'], $check['amount'], $check['count'], $check['accrualHash']], $label.' : la facture relue cochée, les 20 € restent créditeurs');
					$this->assertTrue(str_contains($this->detail($check), FinancialYearUi::urlCheckByHash($this->financialYear(), '1b4cter0000000000000')), $label.' : le lien passe par le groupe de l\'écriture');
				} else {
					$this->assertEquals(NULL, $check, $label.' : pas de point');
				}

			}

		}

		$data = $this->cleanData();
		$data['accrualCandidates'] = [['isChecked' => TRUE] + $candidate];
		$data['trialBalanceVat'] = $this->accountBalance('44585000', 'TVA déduite', credit: 20.00);

		$this->assertEquals(ClosingLib::STATUS_OK, $this->getCheck($this->getChecks($data, FinancialYear::CASH), 'vatUnpaidDeducted')['status'], 'la même facture cochée sans écriture passée : la proposée débite le 44585 et le solde');

	}

	/** Un point demandé par sa clé ouvre la pile où il est rangé, comme par le groupe de son écriture. */
	public function testCheckRequestedByKey(): void {

		$eFinancialYear = $this->financialYear();

		$this->assertTrue(str_ends_with(FinancialYearUi::urlCheckByKey($eFinancialYear, \financialYear\ReconciliationLib::CHECK_ACCRUAL), '&id='.$eFinancialYear['id'].'&check=accrual#'.FinancialYearUi::CHECK_REQUESTED_ANCHOR), 'la clé du point et l\'ancre de sa carte');

	}

	/**
	 * La phrase sous la facture ne paraît que sur une dette tracée : ni sur une créance, ni sans déclaration, ni sur un
	 * avoir dont la trace est négative, dont le reste serait au débit du 44585 et qu'aucun texte ne dit.
	 */
	public function testDeductedSignal(): void {

		$period = ['from' => '2025-11-01', 'to' => '2025-11-30'];
		$traced = ['vatDeducted' => ['60700000' => 12.50, '21540000' => 7.50], 'vatDeductedPeriod' => $period] + $this->accrualCandidate();

		$this->assertEquals($period + ['amount' => 20.00], ClosingAccrualLib::getDeductedSignal($traced), 'la période et le reste de la trace, tous comptes');
		$this->assertEquals(NULL, ClosingAccrualLib::getDeductedSignal($this->accrualCandidate()), 'sans trace, pas de phrase');
		$this->assertEquals(NULL, ClosingAccrualLib::getDeductedSignal(['family' => ClosingAccrualLib::FAMILY_CUSTOMER] + $traced), 'une créance, pas de phrase');
		$this->assertEquals(NULL, ClosingAccrualLib::getDeductedSignal(['vatDeducted' => ['60700000' => -20.00]] + $traced), 'un avoir, pas de phrase');
		$this->assertEquals(NULL, ClosingAccrualLib::getDeductedSignal(['vatDeducted' => ['60700000' => 0.0]] + $traced), 'une trace réglée en entier, pas de phrase');
		$this->assertEquals(NULL, ClosingAccrualLib::getDeductedSignal(['source' => ClosingAccrualLib::SOURCE_PROOF] + $traced), 'un justificatif, pas de phrase');

	}

	/** Une facture de 100 € HT tracée de ses 20 € de TVA, le 44585 crédité des 20 € par la déclaration. */
	private function deductedData(bool $isChecked): array {

		$data = $this->cleanData();
		$data['accrualCandidates'] = [[
			'isChecked' => $isChecked,
			'vatDeducted' => ['60700000' => 20.00],
			'vatDeductedPeriod' => ['from' => '2025-11-01', 'to' => '2025-11-30'],
		] + $this->accrualCandidate()];
		$data['trialBalanceVat'] = $this->accountBalance('44585000', 'TVA déduite', credit: 20.00);

		return $data;

	}

	/**
	 * Le verdict nomme le point le plus lourd. Le poids compte des choses à faire, pas des euros :
	 * c'est le temps que ça prendra qui intéresse l'utilisateur.
	 */
	public function testHeaviestIsTheHeaviest(): void {

		$summary = ClosingLib::summarizeChecks($this->getChecks($this->dirtyData()));

		$this->assertDiffer('document', $summary['heaviest']['key'] ?? NULL, 'les 12 pièces manquantes avertissent seulement, elles ne désignent pas le point le plus lourd');

		// Le point le plus lourd change quand la matière change de place
		$data = $this->dirtyData();
		$data['nOperationUnbalanced'] = 40;

		$summary = ClosingLib::summarizeChecks($this->getChecks($data));
		$this->assertEquals('unbalancedOperations', $summary['heaviest']['key'] ?? NULL, '40 groupes déséquilibrés passent devant');

		// Le plus lourd est toujours choisi parmi les bloquants, jamais parmi les points à vérifier
		$this->assertEquals(ClosingLib::STATUS_BLOCKING, $summary['heaviest']['status'], 'le plus lourd est un point bloquant');

	}

	/** Les points à vérifier remontent leur libellé, pour que le verdict puisse les nommer. */
	public function testWatchListsTitles(): void {

		$data = $this->cleanData();
		$data['cOperationMissingAsset'] = new \Collection([new \AnonymousElement(['id' => 1])]);

		$checks = $this->getChecks($data);
		$summary = ClosingLib::summarizeChecks($checks);

		$this->assertEquals(0, $summary['blocking'], 'une écriture sans fiche ne bloque pas la clôture');
		$this->assertEquals(1, count($summary['watch']), 'un seul point à vérifier');
		$this->assertEquals($this->getCheck($checks, 'missingAsset')['key'], $summary['watch'][0]['key'], 'le point retenu');

	}

	/**
	 * Le compte de l'exploitant ne se traite pas de la même façon selon la forme juridique. En
	 * entreprise individuelle la clôture vire elle-même le solde au capital : c'est une écriture
	 * qu'elle passe, elle s'annonce dans « ce que la clôture écrira ». En société elle n'écrit
	 * rien, et la répartition sur les comptes courants d'associés reste à faire : c'est un point
	 * de la liste. L'annoncer sous « ce que la clôture écrira » disait exactement le contraire de
	 * ce que faisait le code.
	 */
	public function testMembersAccountOnlyForCompanies(): void {

		$data = $this->cleanData();
		$data['membersAccount'] = -1010.98;

		// Entreprise individuelle : aucun point, la clôture s'en charge
		$checks = $this->getChecks($data, FinancialYear::ACCRUAL, isIndividual: TRUE);
		$this->assertEquals(NULL, $this->getCheck($checks, 'membersAccount'), 'la clôture solde elle-même le compte en entreprise individuelle');

		// Société : un point à vérifier, qui ne bloque pas la clôture
		$checks = $this->getChecks($data, FinancialYear::ACCRUAL, isIndividual: FALSE);
		$check = $this->getCheck($checks, 'membersAccount');

		$this->assertDiffer(NULL, $check, 'point présent en société');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'à vérifier, pas bloquant');
		$this->assertEquals(0, ClosingLib::summarizeChecks($checks)['blocking'], 'la clôture reste possible');

		// Un compte soldé ne produit rien, quelle que soit la forme juridique
		$data['membersAccount'] = 0.0;
		foreach([TRUE, FALSE] as $isIndividual) {
			$this->assertEquals(
				NULL,
				$this->getCheck($this->getChecks($data, FinancialYear::ACCRUAL, $isIndividual), 'membersAccount'),
				'pas de point quand le compte est soldé'
			);
		}

	}

	/**
	 * getMembersAccountValue() rend du crédit moins débit, alors que l'affichage du solde attend
	 * du débit moins crédit. Trois conventions de signe coexistent en comptabilité : celle-ci a
	 * déjà fait afficher « créditeur » sur un compte débiteur.
	 */
	public function testMembersAccountSign(): void {

		// Crédit moins débit négatif = compte débiteur
		$data = $this->cleanData();
		$data['membersAccount'] = -1010.98;

		$check = $this->getCheck($this->getChecks($data, FinancialYear::ACCRUAL, isIndividual: FALSE), 'membersAccount');
		$this->assertTrue($check['amount'] > 0, 'clôture : un solde débiteur s\'affiche débiteur');

		$data['membersAccount'] = 1010.98;
		$check = $this->getCheck($this->getChecks($data, FinancialYear::ACCRUAL, isIndividual: FALSE), 'membersAccount');
		$this->assertTrue($check['amount'] < 0, 'clôture : un solde créditeur s\'affiche créditeur');

		// Même convention à la refermeture, qui lit la même fonction
		$checks = ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(), $this->recloseData(-1010.98, TRUE));
		$this->assertTrue($this->getCheck($checks, 'membersAccount')['amount'] > 0, 'refermeture : un solde débiteur s\'affiche débiteur');

		$checks = ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(), $this->recloseData(1010.98, TRUE));
		$this->assertTrue($this->getCheck($checks, 'membersAccount')['amount'] < 0, 'refermeture : un solde créditeur s\'affiche créditeur');

	}

	/**
	 * La forme d'un contrôle, sur les deux registres. C'est ce qui permet à l'écran de compter,
	 * trier et replier sans rien savoir des contrôles eux-mêmes : les 18 contrôles AFOCG à venir
	 * s'ajouteront sans toucher à l'affichage, à condition de respecter cette forme.
	 */
	/**
	 * Les dépenses sans justificatif (R-96, R-114) : un avertissement quand le cumul de l'exercice
	 * atteint le seuil de la structure, jamais un blocage, et rien au livre des recettes.
	 */
	public function testProofMissing(): void {

		$data = $this->cleanData();

		$data['proofMissingCumul'] = 1999.99;
		$check = $this->getCheck($this->getChecks($data), 'proofMissing');
		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'], 'sous le seuil, le point est conforme');

		$data['proofMissingCumul'] = 2000.0;
		$check = $this->getCheck($this->getChecks($data), 'proofMissing');
		$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], 'le seuil atteint allume un avertissement, pas un blocage');
		$this->assertEquals(2000.0, $check['amount'], 'le point dit le cumul');
		$this->assertEquals("Dépenses sans justificatif au-delà du seuil", FinancialYearUi::getCheckTitle($check, $this->financialYear()), 'son libellé');

		$data = $this->cleanData();
		$data['proofMissingThreshold'] = 0;
		$this->assertEquals(ClosingLib::STATUS_OK, $this->getCheck($this->getChecks($data), 'proofMissing')['status'], 'un seuil nul ne s\'allume pas sans dépense');

		$data['proofMissingCumul'] = 10.0;
		$this->assertEquals(ClosingLib::STATUS_OK, $this->getCheck($this->getChecks($data), 'proofMissing')['status'], 'un seuil nul ne signale rien, même avec des dépenses');

		$this->assertFalse(in_array('proofMissing', array_column($this->getChecks($this->dirtyData(), accountingMode: FinancialYear::CASH_RECEIPTS), 'key'), TRUE), 'rien au livre des recettes');

	}

	public function testCheckShape(): void {

		$dataLocked = $this->dirtyData();
		$dataLocked['allocationResult'] = -18113.11;
		$dataLocked['unallocatedResult'] = $this->unallocatedResult('12900000', -18113.11);
		$dataLocked['allocationDeadline'] = date('Y-m-d', strtotime('-1 month'));
		$dataLocked['allocationCanRecord'] = FALSE;

		$dataLoanDebit = $this->dirtyData();
		$dataLoanDebit['trialBalanceLoan'] = $this->loanBalance('16400000', 100.0, debit: 500.0);

		$registries = [
			'clôture' => $this->getChecks($this->dirtyData()),
			// Un exercice où la saisie de l'affectation est fermée : c'est là que le point risquait
			// de bloquer sans URL, et la forme doit tenir aussi dans cet état.
			'clôture, saisie fermée' => $this->getChecks($dataLocked),
			'clôture, emprunt débiteur' => $this->getChecks($dataLoanDebit),
			'refermeture' => ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(), $this->recloseData(250.0, FALSE, debtTerm: ['beyond' => 12000.0, 'limit' => 10000.0, 'isOver' => TRUE])),
		];

		$statuses = [ClosingLib::STATUS_BLOCKING, ClosingLib::STATUS_WATCH, ClosingLib::STATUS_OK, ClosingLib::STATUS_INFO];
		$phases = ClosingLib::PHASES;
		$themes = [ClosingLib::THEME_BALANCE, ClosingLib::THEME_SETTLED, ClosingLib::THEME_COMPLETE];

		foreach($registries as $registry => $checks) {

			$keys = [];

			foreach($checks as $check) {

				// Plus de 'title' : le point ne porte que son état, le libellé se résout dans l'UI et se
				// vérifie juste en dessous.
				foreach(['key', 'theme', 'phase', 'status', 'weight'] as $property) {
					$this->assertTrue(array_key_exists($property, $check), $registry.' : "'.($check['key'] ?? '?').'" porte '.$property);
				}

				$this->assertTrue(in_array($check['status'], $statuses), $registry.' : "'.$check['key'].'" a un statut connu');
				$this->assertTrue(in_array($check['phase'], $phases), $registry.' : "'.$check['key'].'" a une phase connue');
				$this->assertTrue(in_array($check['theme'], $themes), $registry.' : "'.$check['key'].'" a un thème connu');
				$this->assertTrue($this->title($check) !== '', $registry.' : "'.$check['key'].'" a un libellé');

				// Un point bloquant sans endroit où le traiter est une impasse. Le point des emprunts se
				// traite dans son propre bloc, un par compte débiteur, qu'éprouve testLoanDebitBlockFollowsTheCause().
				if($check['status'] === ClosingLib::STATUS_BLOCKING and $check['key'] !== 'loan') {
					$this->assertDiffer(NULL, $check['url'] ?? NULL, $registry.' : "'.$check['key'].'" mène quelque part');
				}

				// Rien ne reliait l'URL portée par le point au libellé que l'UI lui donne : le point
				// assetStarted avait l'une sans l'autre, et affichait un bouton vide.
				if(($check['url'] ?? NULL) !== NULL) {
					$this->assertTrue((FinancialYearUi::getCheckUrlLabel($check, $this->financialYear()) ?? '') !== '', $registry.' : "'.$check['key'].'" a un libellé de bouton');
				}

				$this->assertFalse(in_array($check['key'], $keys), $registry.' : "'.$check['key'].'" n\'est pas en double');
				$keys[] = $check['key'];

			}

		}

	}

	/** Un solde de compte de résultat, tel que le rend OperationLib::getUnallocatedResultValues(). */
	private function unallocatedResult(string $accountLabel, float $total): array {

		return [$accountLabel => ['accountLabel' => $accountLabel, 'total' => $total]];

	}

	/**
	 * L'affectation du résultat ne paraît sur l'écran de clôture qu'une fois le délai dépassé.
	 *
	 * Trois états à tenir ensemble, et le milieu est celui qui compte : entre l'ouverture et
	 * l'assemblée, un résultat non affecté est l'état normal de toute société. Le faire paraître
	 * installerait un point permanent six mois par an sur un écran réservé à ce qui bloque — c'est
	 * la synthèse de l'exercice qui porte le rappel pendant ce temps-là.
	 */
	public function testResultAllocationOnlyShowsWhenLate(): void {

		// Rien au compte de résultat : rien à signaler, quelle que soit la date.
		// Rien à affecter du tout : pas de point, ni reproche ni conforme.
		$data = $this->cleanData();
		$data['allocationDeadline'] = date('Y-m-d', strtotime('-1 year'));

		$this->assertEquals(
			NULL,
			$this->getCheck($this->getChecks($data), 'resultAllocation'),
			'sans résultat à affecter, aucun point'
		);

		// Un résultat, et il est affecté : conforme, avec son URL pour revenir dessus.
		$data = $this->cleanData();
		$data['allocationResult'] = -18113.11;
		$data['allocationDeadline'] = date('Y-m-d', strtotime('-1 year'));

		$check = $this->getCheck($this->getChecks($data), 'resultAllocation');

		$this->assertTrue($check !== NULL, 'un résultat affecté produit un point conforme');
		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'], 'et il est conforme');
		$this->assertTrue(($check['url'] ?? NULL) !== NULL, 'qui garde son URL, sinon l\'écran devient inatteignable');

		// Le même, mais l'exercice n'accepte plus la saisie : pas d'URL vers une page fermée.
		$data['allocationCanRecord'] = FALSE;

		$this->assertEquals(
			NULL,
			$this->getCheck($this->getChecks($data), 'resultAllocation')['url'],
			'un exercice clôturé ne mène plus au formulaire'
		);

		// Un résultat en attente, mais l'assemblée peut encore se tenir dans les temps.
		$data = $this->cleanData();
		$data['allocationResult'] = -18113.11;
		$data['unallocatedResult'] = $this->unallocatedResult('12900000', -18113.11);
		$data['allocationDeadline'] = date('Y-m-d', strtotime('+1 month'));

		$this->assertEquals(
			NULL,
			$this->getCheck($this->getChecks($data), 'resultAllocation'),
			'avant l\'échéance, l\'écran de clôture se tait'
		);

		// Le délai est passé : le point paraît, et il bloque.
		$data = $this->cleanData();
		$data['allocationResult'] = -18113.11;
		$data['unallocatedResult'] = $this->unallocatedResult('12900000', -18113.11);
		$data['allocationDeadline'] = date('Y-m-d', strtotime('-1 month'));

		$check = $this->getCheck($this->getChecks($data), 'resultAllocation');

        $this->assertTrue($check !== NULL, 'passé l\'échéance, le point paraît');
		$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'], 'et il bloque la clôture');
		$this->assertEquals(1, $check['weight'], 'un compte en attente');

		// Un point bloquant sans endroit où le traiter est une impasse : la règle est verrouillée
		// par testCheckShape(), et on la redit ici parce que c'est le seul point de l'écran dont
		// l'URL mène à une page que rien d'autre n'atteint.
		$this->assertTrue(($check['url'] ?? NULL) !== NULL, 'et il mène à l\'écran d\'affectation');

		// La saisie n'est plus possible — exercice dont le bilan de clôture a été réalisé, déclôture
		// comprise : le point informe au lieu de bloquer. Bloquer sans URL est l'impasse que
		// testCheckShape() interdit, et la fixture ne la produisait jamais parce qu'elle pose
		// toujours canRecord à TRUE.
		$data['allocationCanRecord'] = FALSE;

		$check = $this->getCheck($this->getChecks($data), 'resultAllocation');

		$this->assertEquals(ClosingLib::STATUS_INFO, $check['status'], 'sans saisie possible, le point informe');
		$this->assertEquals(NULL, $check['url'], 'et ne mène nulle part');

	}

	private function recloseData(float $membersAccountValue, bool $isBalanced, array $waitingAccounts = [], array $internalAccount = [], ?array $debtTerm = NULL, array $loanDebitAccounts = [], bool $hasRegisterToClose = FALSE, bool $hasCashToImport = FALSE, bool $hasCashInactive = FALSE): array {

		return [
			'membersAccountValue' => $membersAccountValue,
			'waitingAccounts' => $waitingAccounts,
			'internalAccount' => $internalAccount,
			'isBalanced' => $isBalanced,
			'debtTerm' => $debtTerm,
			'loanDebitAccounts' => $loanDebitAccounts,
			'hasCashRegister' => TRUE,
			'nAccrualDocumentToImport' => 0,
			'nPassWalletDebitToImport' => 0,
			'cRegisterToClose' => $hasRegisterToClose ? new \Collection([1 => new \AnonymousElement(['id' => 1, 'closedAt' => NULL])]) : new \Collection(),
			'cCashToImport' => $hasCashToImport ? new \Collection([new \AnonymousElement(['register' => new \AnonymousElement(['id' => 1]), 'operations' => 7])]) : new \Collection(),
			'cCashInactive' => $hasCashInactive ? new \Collection([new \AnonymousElement(['register' => new \AnonymousElement(['id' => 2]), 'operations' => 5])]) : new \Collection(),
			// Un vrai Register, comme à la clôture : withCashState() appelle acceptUpdateBalance()
			'cRegister' => new \Collection([1 => new \cash\Register([
				'id' => 1,
				'closedAt' => NULL,
				'balance' => 120.50,
				'status' => \cash\Register::ACTIVE,
				'paymentMethod' => new \AnonymousElement(['fqn' => \payment\MethodLib::CASH]),
			])]),
			'cashClosingBalances' => [1 => 95.00],
		];

	}

	/**
	 * L'écran de refermeture ne s'affiche que lorsque checkReclose() rend autre chose que NULL. Il
	 * doit alors toujours avoir un point bloquant à montrer, sinon la page annonce que tout va
	 * bien tout en gardant son bouton désactivé.
	 */
	public function testRecloseAgreesWithCheckReclose(): void {

		$eFinancialYear = $this->financialYear();
		$waiting = ['47100000' => new \AnonymousElement(['accountLabel' => '47100000', 'total' => -250.0])];
		$internal = ['58000000' => new \AnonymousElement(['accountLabel' => '58000000', 'total' => 40.0])];
		$loanDebit = ['16400000' => new \AnonymousElement(['accountLabel' => '16400000', 'total' => -806.52])];

		// Case vide, part dans son plafond, part au-dessus
		$debtTerms = [
			NULL,
			['beyond' => 8000.0, 'limit' => 10000.0, 'isOver' => FALSE],
			['beyond' => 12000.0, 'limit' => 10000.0, 'isOver' => TRUE],
		];

		foreach([0.0, 250.0] as $membersAccountValue) {
			foreach([[], $waiting] as $waitingAccounts) {
				foreach([[], $internal] as $internalAccount) {
					foreach([TRUE, FALSE] as $isBalanced) {
						foreach($debtTerms as $debtTerm) {
							foreach([[], $loanDebit] as $loanDebitAccounts) {
								foreach([[FALSE, FALSE], [TRUE, FALSE], [FALSE, TRUE]] as [$hasRegisterToClose, $hasCashToImport]) {

									$data = $this->recloseData($membersAccountValue, $isBalanced, $waitingAccounts, $internalAccount, $debtTerm, $loanDebitAccounts, $hasRegisterToClose, $hasCashToImport);

									// La condition de checkReclose(), qui décide si la page s'affiche
									$isClean = ($membersAccountValue === 0.0 and $waitingAccounts === [] and $internalAccount === [] and $isBalanced === TRUE and \overview\BalanceSheetModelLib::isDebtTermOver($debtTerm) === FALSE and $loanDebitAccounts === [] and $hasRegisterToClose === FALSE and $hasCashToImport === FALSE);

									$summary = ClosingLib::summarizeChecks(ClosingLib::getRecloseChecks($this->eStructure, $eFinancialYear, $data));

									$this->assertEquals(
										$isClean,
										($summary['blocking'] === 0),
										'refermeture : '.json_encode(['exploitant' => $membersAccountValue, 'attente' => count($waitingAccounts), 'interne' => count($internalAccount), 'équilibrée' => $isBalanced, 'dettes' => $debtTerm, 'emprunt' => count($loanDebitAccounts), 'cahier' => $hasRegisterToClose, 'import' => $hasCashToImport])
									);

								}
							}
						}
					}
				}
			}
		}

	}

	/**
	 * La refermeture ne crée aucune écriture : elle ne peut donc pas solder le compte de
	 * l'exploitant comme le fait la clôture, et doit le dire.
	 */
	public function testRecloseWritesNothing(): void {

		$checks = ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(), $this->recloseData(250.0, TRUE));

		$check = $this->getCheck($checks, 'membersAccount');
		$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'], 'compte de l\'exploitant non soldé, bloquant');
		$this->assertEquals(-250.0, $check['amount'], 'le solde à traiter, en débit moins crédit');
		$this->assertDiffer(NULL, $this->detail($check), 'le point explique qu\'il faut le traiter à la main');

		// La refermeture ne réclame ni pièces comptables, ni immobilisations : ces contrôles ont
		// déjà été passés à la clôture, et l'exercice porte déjà ses écritures.
		foreach(['document', 'missingAsset', 'bank', 'accrual'] as $key) {
			$this->assertEquals(NULL, $this->getCheck($checks, $key), 'pas de point "'.$key.'" à la refermeture');
		}

	}

	/**
	 * La caisse, si : un cahier créé après la clôture peut porter des lignes datées dans l'exercice
	 * rouvert, et la refermeture produit les archives de l'exercice, qu'un brouillard ferait refuser.
	 */
	public function testRecloseChecksCash(): void {

		$check = $this->getCheck(ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(), $this->recloseData(0.0, TRUE)), 'cash');
		$this->assertEquals(ClosingLib::STATUS_OK, $check['status'], 'cahiers clôturés et importés, conforme');

		$check = $this->getCheck(ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(), $this->recloseData(0.0, TRUE, hasRegisterToClose: TRUE)), 'cash');
		$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'], 'un cahier à clôturer bloque');

		$check = $this->getCheck(ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(), $this->recloseData(0.0, TRUE, hasCashToImport: TRUE)), 'cash');
		$this->assertEquals(ClosingLib::STATUS_BLOCKING, $check['status'], 'des opérations à importer bloquent');

		// Comme à la clôture, les opérations validées d'un cahier désactivé se disent sans bloquer
		$this->assertEquals(NULL, $this->getCheck(ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(), $this->recloseData(0.0, TRUE)), 'cashInactive'), 'aucun cahier désactivé, pas de point');

		$checks = ClosingLib::getRecloseChecks($this->eStructure, $this->financialYear(), $this->recloseData(0.0, TRUE, hasCashInactive: TRUE));
		$check = $this->getCheck($checks, 'cashInactive');
		$this->assertEquals([ClosingLib::STATUS_INFO, 5], [$check['status'] ?? NULL, $check['count'] ?? NULL], 'un cahier désactivé à opérations non reprises, un point d\'information avec leur nombre');
		$this->assertEquals(ClosingLib::STATUS_OK, $this->getCheck($checks, 'cash')['status'], 'qui ne change pas le point de la caisse');

	}

	/** Un registre vide se résume sans rien casser. */
	public function testSummarizeEmptyRegistry(): void {

		$summary = ClosingLib::summarizeChecks([]);

		$this->assertEquals(0, $summary['blocking'], 'aucun point bloquant');
		$this->assertEquals([], $summary['watch'], 'aucun point à vérifier');
		$this->assertEquals(NULL, $summary['heaviest'], 'aucun point le plus lourd');

		foreach(ClosingLib::PHASES as $phase) {
			$this->assertEquals(0, $summary['phases'][$phase]['total'], 'phase "'.$phase.'" vide');
		}

	}

	/**
	 * Le point des taux de TVA se lit contre la grille du pays. Un pays dont la grille n'est pas connue
	 * n'oppose ni taux ni plafond : le point se tait plutôt que de se dire conforme sans avoir rien
	 * comparé, et son explication ne reçoit jamais de plafond vide.
	 */
	public function testVatRateNeedsCountryGrid(): void {

		$check = $this->getCheck($this->getChecks($this->cleanData()), 'vatRate');
		$this->assertEquals(20.0, $check['vatRateMax'], 'une structure française assujettie a le point, au plafond du taux normal');

		// La Suisse, hors de ProductSetting::getVatAllowed()
		$eStructureWithoutGrid = new \structure\Structure([
			'id' => 2,
			'type' => \structure\Structure::PRODUCER,
			'legalCountry' => new \user\Country(['id' => 43]),
			'legalPostcode' => NULL,
		]);

		if($this->assertDecorPresent(\product\ProductSetting::getVatRateMax($eStructureWithoutGrid) === NULL, 'un pays sans grille de TVA') === FALSE) {
			return;
		}

		$checks = ClosingLib::getChecks($eStructureWithoutGrid, $this->financialYear(), $this->cleanData());

		$this->assertEquals(NULL, $this->getCheck($checks, 'vatRate'), 'sans grille, aucun point des taux de TVA');

	}

}
?>
