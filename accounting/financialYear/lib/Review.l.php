<?php
namespace financialYear;

/**
 * La revue manuelle d'un exercice : les questions du guide de révision, chacune tranchée par les
 * points de l'écran de clôture qu'elle lit, ou par celui qui la vérifie à la main.
 *
 * Les clés sont celles du guide de révision du chantier cloture-gdr, telles quelles, pour que la
 * question se retrouve dans le guide sans table de correspondance.
 */
class ReviewLib extends ReviewCrud {

	const CYCLE_FORMAL = 'formal';
	const CYCLE_TREASURY = 'treasury';
	const CYCLE_PURCHASE = 'purchase';
	const CYCLE_EXTERNAL = 'external';
	const CYCLE_SALE = 'sale';
	const CYCLE_STOCK = 'stock';
	const CYCLE_ASSET = 'asset';
	const CYCLE_STAFF = 'staff';
	const CYCLE_TAX = 'tax';
	const CYCLE_CAPITAL = 'capital';
	const CYCLE_OTHER = 'other';

	// Ce qui tranche la question : les points de clôture, le logiciel par construction, ou personne
	// d'autre que celui qui la vérifie, dans le logiciel ou hors de lui.
	const SCOPE_CLOSING = 'closing';
	const SCOPE_SOFTWARE = 'software';
	const SCOPE_MANUAL = 'manual';
	const SCOPE_OUTSIDE = 'outside';
	// Les justificatifs, quand la structure les tient (`Structure::acceptProof()`) : une question
	// hors du logiciel y trouve ce qu'elle demande de constater.
	const SCOPE_PROOF = 'proof';

	// Le côté du point que la question lit, quand le point en couvre deux.
	const SIDE_SUPPLIER = 'supplier';
	const SIDE_CUSTOMER = 'customer';
	const SIDE_CHARGE = 'charge';
	const SIDE_PRODUCT = 'product';

	const STATE_BLOCKING = 'blocking';
	const STATE_WATCH = 'watch';
	const STATE_TODO = 'todo';
	const STATE_SOFTWARE = 'software';
	const STATE_MANUAL = 'manual';
	// Un exercice clos ne se recalcule pas : ce qui n'a pas été vérifié à la main n'a pas été revu.
	const STATE_UNREVIEWED = 'unreviewed';

	/**
	 * Du plus grave au moins grave : une question qui lit plusieurs points prend l'état du pire.
	 */
	const STATES_SEVERITY = [self::STATE_BLOCKING, self::STATE_WATCH, self::STATE_TODO, self::STATE_SOFTWARE];

	/**
	 * Les clés facultatives du référentiel, posées sur chaque question par getQuestions().
	 */
	const QUESTION_DEFAULTS = [
		'accountsExcluded' => [],
		'isAbsenceClear' => FALSE,
		'isCheckByAccounts' => FALSE,
		'side' => NULL,
		'company' => FALSE,
		'individual' => FALSE,
		'commercial' => FALSE,
		'vat' => FALSE,
		'mainland' => FALSE,
		'employer' => FALSE,
		'real' => FALSE,
		'accrualEnabled' => FALSE,
		'accrualAccounting' => FALSE,
		'exceptionalClosed' => FALSE,
		'isExceptionalClosedExcluded' => FALSE,
		'corporateTax' => FALSE,
		'intracom' => FALSE,
		'debtor' => FALSE,
		'transport' => FALSE,
		'insurance' => FALSE,
		'coverage' => FALSE,
		'complement' => NULL,
		'reading' => NULL,
	];

	/**
	 * Le référentiel, dans l'ordre du guide à l'intérieur de chaque cycle.
	 *
	 * - checks : les points de clôture que la question lit ;
	 * - accounts : les racines de comptes que le panneau montre ;
	 * - accountsExcluded : les racines écartées de celles-ci ;
	 * - isAbsenceClear : le point ne s'affiche que s'il relève quelque chose, donc son absence dit que
	 *   rien n'a été relevé, là où l'écran de clôture le calcule (getChecksComputed()) ;
	 * - isCheckByAccounts : la question ne lit du point que les lignes de ses comptes, un point que
	 *   d'autres questions lisent pour les leurs ;
	 * - side : le seul côté du point que la question lit ;
	 * - company : la question ne se pose qu'à une société, qui seule a des associés, leurs comptes courants
	 *   et leur capital ;
	 * - individual : la question ne se pose qu'à une entreprise individuelle, qui seule tient un compte
	 *   de l'exploitant ;
	 * - commercial : la question ne se pose qu'à une SARL, une SA ou une SAS, que le code de commerce
	 *   tient à la réserve légale, au seuil de la moitié du capital et aux déclarations de dividendes ;
	 * - vat : la question ne se pose qu'à une structure redevable de la TVA sur l'exercice ;
	 * - employer : la question ne se pose qu'à une structure qui emploie (isEmployer()) ;
	 * - real : la question ne se pose qu'au régime réel, la liasse du micro-BA ne portant ni les
	 *   indemnités journalières ni les cotisations facultatives ;
	 * - accrualEnabled : la question ne se pose qu'à un exercice tenu à l'engagement, le seul où une
	 *   charge à payer, comme les congés payés acquis, s'enregistre ;
	 * - accrualAccounting : la question ne se pose qu'à un exercice qui n'est pas tenu en trésorerie,
	 *   comme le point des charges et produits constatés d'avance, porte de l'engagement ouverte ou non ;
	 * - exceptionalClosed : la question ne se pose qu'à un exercice ouvert depuis que le règlement ANC
	 *   2022-06 a supprimé les comptes exceptionnels 671, 675, 771, 775 et 777 ;
	 * - isExceptionalClosedExcluded : sur un tel exercice, la question écarte de son panneau ces comptes
	 *   supprimés, qu'une autre question relit ;
	 * - corporateTax : la question ne se pose qu'à une société au réel dont l'impôt n'est pas l'impôt
	 *   sur le revenu, à défaut de choix celui que propose sa catégorie juridique ; une catégorie qui
	 *   n'en propose aucun, la SARL comprise, voit la question, rien ne disant qu'elle n'est pas à l'IS ;
	 * - intracom : la question ne se pose qu'à un exercice qui porte une opération
	 *   intracommunautaire ou autoliquidée (OperationLib::hasIntracom()) ;
	 * - debtor : la question ne lit du point des comptes courants que le passage débiteur en cours
	 *   d'exercice, pas le solde reconnu par l'associé, que tranche B-CCA-1 ;
	 * - complement : ce que la question demande de constater en plus de ses points : la feuille de
	 *   comptage jointe à l'inventaire pour F-STOCK-1, que le logiciel voit, la TVA des cessions pour
	 *   G-CES-1, qu'il ne voit pas et qui reste à vérifier ;
	 * - transport : la question ne se pose qu'à un exercice dont un véhicule de transport est à l'actif
	 *   à la clôture, quand la structure tient ses justificatifs ;
	 * - insurance : la question ne se pose qu'à un exercice dont le compte d'assurances est mouvementé,
	 *   quand la structure tient ses justificatifs ;
	 * - coverage : le panneau montre, sur chaque compte, ce que ses justificatifs couvrent, comme la
	 *   balance, quand la structure les tient et que l'exercice est ouvert ;
	 * - reading : ce que les justificatifs constatent à la place de celui qui vérifie, quand la
	 *   structure les tient : la question passe alors en SCOPE_PROOF.
	 */
	const QUESTIONS = [
		'A-ANALYSE-1' => ['cycle' => self::CYCLE_FORMAL, 'scope' => self::SCOPE_SOFTWARE, 'checks' => [], 'accounts' => []],
		'A-ATTENTE-1' => ['cycle' => self::CYCLE_FORMAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['waitingAccount'], 'accounts' => ['470', '471', '472', '473']],
		'A-ATTENTE-2' => ['cycle' => self::CYCLE_FORMAL, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => []],
		'B-CAISSE-2' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => ['cash'], 'accounts' => ['53']],
		'B-CAISSE-1' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => ['cash'], 'accounts' => ['53']],
		'B-CCA-1' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_ASSOCIATE_ACCOUNT], 'accounts' => ['455'], 'company' => TRUE],
		'B-CCA-2' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_ASSOCIATE_ACCOUNT], 'accounts' => ['455'], 'company' => TRUE, 'debtor' => TRUE],
		'B-EMPRUNTS-1' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_LOAN], 'accounts' => ['16']],
		'B-EMPRUNTS-2' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_LOAN_INTEREST], 'accounts' => ['6611']],
		'B-EMPRUNTS-3' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['1688']],
		'B-BANQUES-1' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_BANK], 'accounts' => ['512']],
		'B-BANQUES-2' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => ['internalAccount'], 'accounts' => ['58']],
		'B-BANQUES-4' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => ['bankCashflow'], 'accounts' => ['512']],
		'B-VMP-1' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => ['placement'], 'accounts' => [\account\AccountSetting::PLACEMENT_CLASS], 'accountsExcluded' => \account\AccountSetting::PLACEMENT_EXCLUDED_CLASSES, 'isAbsenceClear' => TRUE],
		'B-BANQUES-3' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => []],
		'B-CAISSE-3' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => ['cashHigh', 'cashCredit'], 'accounts' => ['53']],
		'B-CAISSE-4' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_CLOSING, 'checks' => ['internalAccount'], 'accounts' => ['58']],
		'B-CAISSE-5' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => []],
		'B-CCA-3' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => [], 'company' => TRUE],
		'B-VMP-2' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['50', '59']],
		'B-EMPRUNTS-4' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => []],
		'B-EMPRUNTS-5' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => []],
		'B-BANQUES-5' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => []],
		'B-CCA-4' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => [], 'company' => TRUE],
		'B-CCA-5' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => [], 'company' => TRUE],
		'B-VMP-5' => ['cycle' => self::CYCLE_TREASURY, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => []],
		'C-SOLDE-1' => ['cycle' => self::CYCLE_PURCHASE, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['401', '404']],
		'C-SOLDE-2' => ['cycle' => self::CYCLE_PURCHASE, 'scope' => self::SCOPE_CLOSING, 'checks' => ['overdueThirdParty'], 'accounts' => ['401', '404'], 'isAbsenceClear' => TRUE, 'side' => self::SIDE_SUPPLIER],
		'C-SOLDE-3' => ['cycle' => self::CYCLE_PURCHASE, 'scope' => self::SCOPE_CLOSING, 'checks' => ['abnormalBalance'], 'accounts' => ['401', '404', '409'], 'side' => self::SIDE_SUPPLIER],
		'C-SOLDE-4' => ['cycle' => self::CYCLE_PURCHASE, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['401', '404']],
		'C-SOLDE-5' => ['cycle' => self::CYCLE_PURCHASE, 'scope' => self::SCOPE_CLOSING, 'checks' => ['assetSupplier'], 'accounts' => ['401', '404'], 'isAbsenceClear' => TRUE],
		'C-FNP-1' => ['cycle' => self::CYCLE_PURCHASE, 'scope' => self::SCOPE_CLOSING, 'checks' => ['accrual'], 'accounts' => ['408'], 'side' => self::SIDE_CHARGE],
		'C-CHARGES-1' => ['cycle' => self::CYCLE_PURCHASE, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['60']],
		'C-CHARGES-2' => ['cycle' => self::CYCLE_PURCHASE, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['60']],
		'C-CHARGES-3' => ['cycle' => self::CYCLE_PURCHASE, 'scope' => self::SCOPE_CLOSING, 'checks' => ['hiddenAsset'], 'accounts' => ['6063', '6064', '615']],
		'C-CHARGES-5' => ['cycle' => self::CYCLE_PURCHASE, 'scope' => self::SCOPE_CLOSING, 'checks' => ['accrual', 'deferral'], 'accounts' => ['408', '486'], 'side' => self::SIDE_CHARGE],
		'C-CHARGES-4' => ['cycle' => self::CYCLE_PURCHASE, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => [], 'company' => TRUE],
		'D-606-1' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['periodicCharge'], 'accounts' => ['6061', '6156', '626'], 'isAbsenceClear' => TRUE, 'isCheckByAccounts' => TRUE],
		'D-LOC-1' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['612', '613']],
		'D-LOC-2' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['612']],
		'D-LOC-3' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['periodicCharge'], 'accounts' => ['612', '613', '614'], 'isAbsenceClear' => TRUE, 'isCheckByAccounts' => TRUE],
		'D-VEH-1' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['60614', '61552', '6162', '61225', '61352']],
		'D-TVAVEH-1' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['vatFuel'], 'accounts' => ['60614'], 'isAbsenceClear' => TRUE, 'vat' => TRUE, 'mainland' => TRUE],
		'D-ISVEH-1' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['61225', '61352']],
		'D-ASS-1' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['616'], 'coverage' => TRUE],
		'D-ASS-2' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['616', '646']],
		'D-CAD-1' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['6234', '6256', '6257'], 'vat' => TRUE],
		'D-2067-1' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['6234', '6257']],
		'D-HON-3' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['fees'], 'accounts' => [], 'isAbsenceClear' => TRUE],
		'D-FORM-1' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['6185']],
		'D-REVUE-1' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['previousVariation'], 'accounts' => ['61', '62'], 'isAbsenceClear' => TRUE, 'isCheckByAccounts' => TRUE],
		'D-LOC-4' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => []],
		'D-VEH-2' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => []],
		'D-VEH-3' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => [], 'transport' => TRUE, 'reading' => 'transportProof'],
		'D-ASS-4' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => [], 'insurance' => TRUE, 'reading' => 'insuranceProof'],
		'D-CAD-2' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => []],
		'D-HON-1' => ['cycle' => self::CYCLE_EXTERNAL, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => []],
		'E-SOLDE-1' => ['cycle' => self::CYCLE_SALE, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['411', '416']],
		'E-SOLDE-2' => ['cycle' => self::CYCLE_SALE, 'scope' => self::SCOPE_CLOSING, 'checks' => ['overdueThirdParty'], 'accounts' => ['411'], 'isAbsenceClear' => TRUE, 'side' => self::SIDE_CUSTOMER],
		'E-SOLDE-3' => ['cycle' => self::CYCLE_SALE, 'scope' => self::SCOPE_CLOSING, 'checks' => ['abnormalBalance'], 'accounts' => ['411', '416', '419'], 'side' => self::SIDE_CUSTOMER],
		'E-SOLDE-4' => ['cycle' => self::CYCLE_SALE, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['411', '416']],
		'E-FAE-1' => ['cycle' => self::CYCLE_SALE, 'scope' => self::SCOPE_CLOSING, 'checks' => ['accrual'], 'accounts' => ['418'], 'side' => self::SIDE_PRODUCT],
		'E-DOUTEUX-1' => ['cycle' => self::CYCLE_SALE, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['416', '491']],
		'E-CA-1' => ['cycle' => self::CYCLE_SALE, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['70']],
		'E-CA-2' => ['cycle' => self::CYCLE_SALE, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => []],
		'E-CA-3' => ['cycle' => self::CYCLE_SALE, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['70']],
		'E-CA-4' => ['cycle' => self::CYCLE_SALE, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['70']],
		'E-CA-5' => ['cycle' => self::CYCLE_SALE, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => []],
		'F-STOCK-1' => ['cycle' => self::CYCLE_STOCK, 'scope' => self::SCOPE_CLOSING, 'checks' => ['stock'], 'accounts' => ['3'], 'accountsExcluded' => ['39'], 'complement' => 'inventoryFile'],
		'F-STOCK-3' => ['cycle' => self::CYCLE_STOCK, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['3'], 'accountsExcluded' => ['39']],
		'F-STOCK-4' => ['cycle' => self::CYCLE_STOCK, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['39']],
		'F-STOCK-2' => ['cycle' => self::CYCLE_STOCK, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => []],
		'G-ACQ-1' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_CLOSING, 'checks' => ['missingAsset'], 'accounts' => ['20', '21', '22', '23', '24']],
		'G-PROD-1' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['72', '23']],
		'G-PROD-2' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_CLOSING, 'checks' => ['assetInProgress'], 'accounts' => ['23']],
		'G-INV-2' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_CLOSING, 'checks' => ['assetOnRegister'], 'accounts' => ['21', '22', '24']],
		'G-CES-1' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_CLOSING, 'checks' => ['disposalProduct'], 'accounts' => [\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, \account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS, \account\AccountSetting::PRODUCT_FINANCIAL_ASSET_VALUE_CLASS, \account\AccountSetting::CHARGE_FINANCIAL_ASSET_NET_VALUE_CLASS, \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS], 'isAbsenceClear' => TRUE, 'complement' => 'disposalVat'],
		'G-CES-2' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => [\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, \account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS, \account\AccountSetting::PRODUCT_FINANCIAL_ASSET_VALUE_CLASS, \account\AccountSetting::CHARGE_FINANCIAL_ASSET_NET_VALUE_CLASS]],
		'G-ORI-1' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_CLOSING, 'checks' => ['assetBrut', 'assetAmortization', 'grantBrut', 'assetStarted', 'assetResumed', 'manualAmortization', 'manualDepreciation', 'excessOrphan', 'excessMissing'], 'accounts' => ['20', '21', '22', '23', '24', '26', '27', '28', '29', '13', '145']],
		'G-ORI-2' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['28']],
		'G-ORI-3' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['2182']],
		'G-FIL-1' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['26', '27'], 'accountsExcluded' => ['275']],
		'G-DG-1' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_CLOSING, 'checks' => ['deposit'], 'accounts' => ['275'], 'isAbsenceClear' => TRUE],
		'G-DG-2' => ['cycle' => self::CYCLE_ASSET, 'scope' => self::SCOPE_CLOSING, 'checks' => ['deposit'], 'accounts' => ['275'], 'isAbsenceClear' => TRUE],
		'H-TNS-1' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => \account\AccountSetting::EMPLOYEE_SALARY_EXCLUDED_CLASSES, 'company' => TRUE],
		'H-TNS-3' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => [], 'real' => TRUE],
		'H-SOC-1' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_SOCIAL], 'accounts' => [\account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS]],
		'H-SOC-2' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_SOCIAL], 'accounts' => [\account\AccountSetting::PERSONAL_SOCIAL_CHARGE_CLASS, \account\AccountSetting::MSA_CLASS]],
		'H-MAD-1' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => [], 'real' => TRUE],
		'H-MAD-3' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => [], 'real' => TRUE],
		'H-SAL-3' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_PAYROLL], 'accounts' => [\account\AccountSetting::EMPLOYEE_SALARY_CLASS, \account\AccountSetting::EMPLOYEE_SOCIAL_CHARGE_CLASS], 'accountsExcluded' => \account\AccountSetting::EMPLOYEE_SALARY_EXCLUDED_CLASSES, 'employer' => TRUE],
		'H-SAL-4' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_PAYROLL], 'accounts' => [\account\AccountSetting::EMPLOYEE_DUE_CLASS, \account\AccountSetting::EMPLOYEE_ADVANCE_CLASS], 'employer' => TRUE],
		'H-SAL-5' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['4282', '4382'], 'employer' => TRUE, 'accrualEnabled' => TRUE],
		'H-SAL-8' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_PAYROLL], 'accounts' => [\account\AccountSetting::EMPLOYEE_SALARY_CLASS, \account\AccountSetting::EMPLOYEE_SOCIAL_CHARGE_CLASS], 'accountsExcluded' => \account\AccountSetting::EMPLOYEE_SALARY_EXCLUDED_CLASSES, 'employer' => TRUE],
		'H-SAL-9' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_SOCIAL], 'accounts' => [\account\AccountSetting::MSA_CLASS, \account\AccountSetting::EMPLOYEE_OTHER_SOCIAL_CLASS]],
		'H-SAL-12' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['748'], 'employer' => TRUE],
		'H-SAL-10' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => [], 'employer' => TRUE],
		'H-SAL-11' => ['cycle' => self::CYCLE_STAFF, 'scope' => self::SCOPE_OUTSIDE, 'checks' => [], 'accounts' => [], 'employer' => TRUE],
		// En clair : 4455, 634, 635, 637 et 638, qui n'ont pas de constante au plan ; le 636 n'existe dans aucun plan, le 634 qu'au plan agricole
		'I-TVA-REG-1' => ['cycle' => self::CYCLE_TAX, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => []],
		'I-TVA-COL-1' => ['cycle' => self::CYCLE_TAX, 'scope' => self::SCOPE_CLOSING, 'checks' => ['vatRate'], 'accounts' => [], 'vat' => TRUE],
		'I-TVA-COL-2' => ['cycle' => self::CYCLE_TAX, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_VAT], 'accounts' => ['4455', \account\AccountSetting::VAT_BUY_CLASS_PREFIX, \account\AccountSetting::VAT_SELL_CLASS_PREFIX], 'isCheckByAccounts' => TRUE, 'vat' => TRUE],
		'I-TVA-DED-1' => ['cycle' => self::CYCLE_TAX, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_VAT], 'accounts' => [\account\AccountSetting::VAT_ASSET_CLASS, \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT], 'isCheckByAccounts' => TRUE, 'vat' => TRUE],
		'I-TVA-SOLDE-1' => ['cycle' => self::CYCLE_TAX, 'scope' => self::SCOPE_CLOSING, 'checks' => [ReconciliationLib::CHECK_VAT], 'accounts' => [\account\AccountSetting::VAT_CLASS], 'vat' => TRUE],
		'I-TAX-1' => ['cycle' => self::CYCLE_TAX, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['634', '635', '637', '638'], 'coverage' => TRUE],
		'I-TAX-2' => ['cycle' => self::CYCLE_TAX, 'scope' => self::SCOPE_CLOSING, 'checks' => ['previousVariation'], 'accounts' => [\account\AccountSetting::CHARGE_TAX_ACCOUNT_CLASS], 'isAbsenceClear' => TRUE, 'isCheckByAccounts' => TRUE],
		'I-RI-1' => ['cycle' => self::CYCLE_TAX, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => []],
		'I-RES-2' => ['cycle' => self::CYCLE_TAX, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => [], 'real' => TRUE],
		'I-IS-1' => ['cycle' => self::CYCLE_TAX, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => [], 'corporateTax' => TRUE],
		'I-TVA-COL-3' => ['cycle' => self::CYCLE_TAX, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => [\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS, \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS], 'intracom' => TRUE],
		// En clair : 106 et 457, qui n'ont pas de constante au plan
		'J-EI-1' => ['cycle' => self::CYCLE_CAPITAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['ownerAccount'], 'accounts' => [\account\AccountSetting::CAPITAL_CLASS, \account\AccountSetting::OWNER_S_ACCOUNT_CLASS], 'individual' => TRUE],
		'J-EI-2' => ['cycle' => self::CYCLE_CAPITAL, 'scope' => self::SCOPE_SOFTWARE, 'checks' => [], 'accounts' => [], 'individual' => TRUE],
		'J-EI-3' => ['cycle' => self::CYCLE_CAPITAL, 'scope' => self::SCOPE_SOFTWARE, 'checks' => [], 'accounts' => [], 'individual' => TRUE, 'real' => TRUE],
		'J-SOC-1' => ['cycle' => self::CYCLE_CAPITAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['capitalUncalled'], 'accounts' => [\account\AccountSetting::CAPITAL_CLASS, \account\AccountSetting::SHAREHOLDERS_UNCALLED_CAPITAL_CLASS], 'company' => TRUE],
		'J-SOC-2' => ['cycle' => self::CYCLE_CAPITAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['resultAllocation'], 'accounts' => ['106', \account\AccountSetting::RETAINED_EARNINGS_CLASS, \account\AccountSetting::RESULT_CLASS], 'company' => TRUE],
		'J-SOC-3' => ['cycle' => self::CYCLE_CAPITAL, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => [\account\AccountSetting::LEGAL_RESERVE_CLASS], 'commercial' => TRUE],
		'J-KP-1' => ['cycle' => self::CYCLE_CAPITAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['equityHalfCapital'], 'accounts' => [\account\AccountSetting::CAPITAL_AND_RESERVES_CLASS, \account\AccountSetting::RETAINED_EARNINGS_CLASS, \account\AccountSetting::RESULT_CLASS, \account\AccountSetting::GRANT_ASSET_CLASS, \account\AccountSetting::REGULATED_PROVISIONS_CLASS], 'commercial' => TRUE],
		'J-DIV-1' => ['cycle' => self::CYCLE_CAPITAL, 'scope' => self::SCOPE_MANUAL, 'checks' => [], 'accounts' => ['457'], 'commercial' => TRUE],
		'J-SUB-1' => ['cycle' => self::CYCLE_CAPITAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['grantBrut'], 'accounts' => [\account\AccountSetting::GRANT_ASSET_CLASS, \account\AccountSetting::INVESTMENT_GRANT_TO_RESULT_CLASS], 'isAbsenceClear' => TRUE],
		'J-PR-1' => ['cycle' => self::CYCLE_CAPITAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['provisionRegulated'], 'accounts' => [\account\AccountSetting::REGULATED_PROVISIONS_CLASS], 'real' => TRUE],
		'J-PRC-1' => ['cycle' => self::CYCLE_CAPITAL, 'scope' => self::SCOPE_CLOSING, 'checks' => ['provisionRisks'], 'accounts' => [\account\AccountSetting::PROVISION_CLASS]],
		'K-46-1' => ['cycle' => self::CYCLE_OTHER, 'scope' => self::SCOPE_CLOSING, 'checks' => ['thirdPartyOther'], 'accounts' => [\account\AccountSetting::OTHER_THIRD_PARTY_CLASS]],
		'K-CCA-1' => ['cycle' => self::CYCLE_OTHER, 'scope' => self::SCOPE_CLOSING, 'checks' => ['deferral'], 'accounts' => [\account\AccountSetting::PREPAID_EXPENSE_CLASS, \account\AccountSetting::ACCRUED_EXPENSE_CLASS], 'accrualAccounting' => TRUE],
		'K-RES-1' => ['cycle' => self::CYCLE_OTHER, 'scope' => self::SCOPE_CLOSING, 'checks' => ['otherResult'], 'accounts' => [\account\AccountSetting::CHARGE_OTHER_ACCOUNT_CLASS, \account\AccountSetting::CHARGE_EXCEPTIONAL_ACCOUNT_CLASS, \account\AccountSetting::PRODUCT_OTHER_ACCOUNT_CLASS, \account\AccountSetting::PRODUCT_EXCEPTIONAL_ACCOUNT_CLASS], 'isAbsenceClear' => TRUE, 'isExceptionalClosedExcluded' => TRUE],
		'K-RES-2' => ['cycle' => self::CYCLE_OTHER, 'scope' => self::SCOPE_CLOSING, 'checks' => ['otherResult'], 'accounts' => [\account\AccountSetting::CHARGE_OTHER_ACCOUNT_CLASS, \account\AccountSetting::CHARGE_EXCEPTIONAL_ACCOUNT_CLASS, \account\AccountSetting::PRODUCT_OTHER_ACCOUNT_CLASS, \account\AccountSetting::PRODUCT_EXCEPTIONAL_ACCOUNT_CLASS], 'accountsExcluded' => [\account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS, \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS], 'vat' => TRUE, 'isAbsenceClear' => TRUE, 'isExceptionalClosedExcluded' => TRUE],
		'K-RES-3' => ['cycle' => self::CYCLE_OTHER, 'scope' => self::SCOPE_CLOSING, 'checks' => ['exceptionalResult'], 'accounts' => [...\account\AccountSetting::EXCEPTIONAL_CLASSES_CLOSED, ...\account\AccountSetting::EXCEPTIONAL_PRODUCT_CLASSES_CLOSED], 'isAbsenceClear' => TRUE, 'exceptionalClosed' => TRUE],
	];

	/**
	 * Les questions qui se posent à l'exercice : celles d'une société ne se posent pas à une
	 * entreprise individuelle, qui n'a pas d'associé, ni celles de la TVA à qui n'en est pas redevable,
	 * ni celles des salariés à qui n'emploie personne, ni celles d'un régime à l'exercice d'un autre,
	 * ni celles de l'impôt sur les sociétés à qui a choisi l'impôt sur le revenu, ni celles des
	 * opérations intracommunautaires à l'exercice qui n'en porte aucune. Celles de l'exploitant ne se
	 * posent qu'à une entreprise individuelle, et celles du code de commerce qu'à une société commerciale.
	 * La déduction de la TVA du carburant ne se demande qu'en métropole, comme son point de clôture se
	 * calcule (`OperationLib::getFuelFullyDeducted()`).
	 * Les charges et produits constatés d'avance ne se demandent pas à un exercice tenu en trésorerie, ni
	 * les comptes exceptionnels supprimés à un exercice ouvert avant leur suppression.
	 *
	 * Quand la structure tient ses justificatifs, la carte grise ne se demande qu'à l'exercice qui a un
	 * véhicule de transport à l'actif, dont la collection reste sur la question pour que son état ne la
	 * relise pas, et le contrat d'assurance qu'à celui qui a payé une prime. Sans eux, les deux restent
	 * hors du logiciel et se posent toujours.
	 */
	public static function getQuestions(\structure\Structure $eStructure, FinancialYear $eFinancialYear): array {

		$isCompany = $eFinancialYear->isCompany();
		$isIndividual = $eFinancialYear->isIndividual();
		$isCommercial = $eFinancialYear->isCommercialCompany();
		$hasVat = FinancialYearLib::getHasVatByFinancialYear($eStructure, $eFinancialYear);
		$isMainland = ($eStructure->getVatZone() === \product\ProductSetting::VAT_ZONE_FR);
		$isEmployer = self::isEmployer($eFinancialYear);
		$isReal = ($eFinancialYear->isMicro() === FALSE);
		$isAccrualEnabled = $eFinancialYear->isAccrualEnabled();
		$isCorporateTax = ($isCompany and $isReal and ($eFinancialYear['incomeTax'] ?? $eFinancialYear->getIncomeTaxProposed()) !== FinancialYear::IR);
		$hasIntracom = \journal\OperationLib::hasIntracom($eFinancialYear);
		$isAccrualAccounting = ($eFinancialYear->isCashAccounting() === FALSE);
		$hasExceptionalClosed = $eFinancialYear->hasExceptionalClassesClosed();
		$exceptionalClosedClasses = [...\account\AccountSetting::EXCEPTIONAL_CLASSES_CLOSED, ...\account\AccountSetting::EXCEPTIONAL_PRODUCT_CLASSES_CLOSED];

		$hasProof = $eStructure->acceptProof();

		if($hasProof) {

			// Un véhicule est à l'actif à la clôture quand le registre de l'exercice qui suit le reprend,
			// comme à la simulation des amortissements : un bien cédé dans l'exercice n'y est plus, un
			// bien amorti y reste.
			$eFinancialYearNext = \asset\AmortizationLib::getNextFinancialYearForPlan($eFinancialYear, FinancialYearLib::getAll());
			$cAssetTransport = \asset\AssetLib::getInPlace($eFinancialYearNext, $eFinancialYear['endDate'], \account\AccountSetting::TRANSPORT_ASSETS_CLASS);

			// Une prime extournée laisse un solde nul et deux écritures : le contrat a existé.
			$hasInsurance = \journal\OperationLib::getTotalsByAccount($eFinancialYear, [\account\AccountSetting::CHARGE_INSURANCE_ACCOUNT_CLASS])->notEmpty();

		} else {
			$cAssetTransport = new \Collection();
			$hasInsurance = FALSE;
		}

		$questions = array_map(function(array $question) use($eFinancialYear, $hasExceptionalClosed, $exceptionalClosedClasses, $hasProof, $cAssetTransport) {

			$question += self::QUESTION_DEFAULTS;

			if($question['isExceptionalClosedExcluded'] and $hasExceptionalClosed) {
				$question['accountsExcluded'] = array_merge($question['accountsExcluded'], $exceptionalClosedClasses);
			}

			// Les comptes des honoraires dépendent du plan de l'exercice, le 6225 n'y étant un honoraire qu'au plan agricole :
			// le référentiel ne peut pas les porter, et la question lit ceux du point de clôture, frais d'actes compris
			if(in_array('fees', $question['checks'], TRUE)) {
				$question['accounts'] = \fees\FeesSetting::getPrefixesWithDeeds($eFinancialYear);
			}

			if($hasProof and $question['reading'] !== NULL) {
				$question['scope'] = self::SCOPE_PROOF;
			}

			if($hasProof and $question['transport']) {
				$question['cAsset'] = $cAssetTransport;
			}

			// Un exercice clos ne lit pas ses justificatifs, comme ses questions (getStates()).
			$question['coverage'] = ($question['coverage'] and $hasProof and $eFinancialYear->isClosed() === FALSE);

			return $question;

		}, self::QUESTIONS);

		return array_filter($questions, fn(array $question) => (
			($question['company'] === FALSE or $isCompany) and
			($question['individual'] === FALSE or $isIndividual) and
			($question['commercial'] === FALSE or $isCommercial) and
			($question['vat'] === FALSE or $hasVat) and
			($question['mainland'] === FALSE or $isMainland) and
			($question['employer'] === FALSE or $isEmployer) and
			($question['real'] === FALSE or $isReal) and
			($question['accrualEnabled'] === FALSE or $isAccrualEnabled) and
			($question['corporateTax'] === FALSE or $isCorporateTax) and
			($question['intracom'] === FALSE or $hasIntracom) and
			($question['accrualAccounting'] === FALSE or $isAccrualAccounting) and
			($question['exceptionalClosed'] === FALSE or $hasExceptionalClosed) and
			($question['transport'] === FALSE or $hasProof === FALSE or $cAssetTransport->notEmpty()) and
			($question['insurance'] === FALSE or $hasProof === FALSE or $hasInsurance)
		));

	}

	/**
	 * Une structure emploie quand elle a versé un salaire sur l'exercice ou sur le précédent, hors la
	 * rémunération des associés, ou qu'elle doit encore quelque chose à ses salariés, ou leur a avancé
	 * quelque chose : un solde au 421, 425 ou 428, à-nouveaux compris, suffit à un exercice qui ne
	 * porte encore que ceux-ci.
	 */
	private static function isEmployer(FinancialYear $eFinancialYear): bool {

		$hasSalary = fn(\Collection $cOperation) => $cOperation->find(fn($eOperation) => (
			\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], [\account\AccountSetting::EMPLOYEE_SALARY_CLASS]) and
			\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], \account\AccountSetting::EMPLOYEE_SALARY_EXCLUDED_CLASSES) === FALSE and
			round($eOperation['total'], 2) !== 0.0
		))->notEmpty();

		$cOperation = \journal\OperationLib::getTotalsByAccount($eFinancialYear, [
			\account\AccountSetting::EMPLOYEE_SALARY_CLASS,
			\account\AccountSetting::EMPLOYEE_DUE_CLASS,
			\account\AccountSetting::EMPLOYEE_ADVANCE_CLASS,
			\account\AccountSetting::EMPLOYEE_TO_PAY_CLASS,
		]);

		$hasDebt = $cOperation->find(fn($eOperation) => (
			\account\AccountLabelLib::isFromClasses($eOperation['accountLabel'], [\account\AccountSetting::EMPLOYEE_DUE_CLASS, \account\AccountSetting::EMPLOYEE_ADVANCE_CLASS, \account\AccountSetting::EMPLOYEE_TO_PAY_CLASS]) and
			round($eOperation['total'], 2) !== 0.0
		))->notEmpty();

		if($hasDebt or $hasSalary($cOperation)) {
			return TRUE;
		}

		$eFinancialYearPrevious = FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		// Un premier exercice n'a pas de précédent, et getTotalsByAccount() lirait alors les écritures sans exercice.
		if($eFinancialYearPrevious->empty()) {
			return FALSE;
		}

		return $hasSalary(\journal\OperationLib::getTotalsByAccount($eFinancialYearPrevious, [\account\AccountSetting::EMPLOYEE_SALARY_CLASS]));

	}

	public static function getByFinancialYear(FinancialYear $eFinancialYear): \Collection {

		return Review::model()
			->select(Review::getSelection() + [
				'updatedBy' => ['firstName', 'lastName'],
			])
			->whereFinancialYear($eFinancialYear)
			->getCollection(index: 'questionKey');

	}

	/**
	 * L'état des questions de l'exercice, tel que la page et l'enregistrement d'une vérification le
	 * montrent. Un exercice clos ne montre que ses vérifications manuelles, sans état calculé
	 * (arbitrage sur le plan du lot revue-expert, 14/10/2026) : ses points de clôture ne
	 * sont donc pas lus, ni ses justificatifs.
	 *
	 * $questions vient de getQuestions(), que l'appelant a déjà lu pour l'exercice.
	 */
	public static function getStates(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $questions): array {

		$cReview = self::getByFinancialYear($eFinancialYear);

		if($eFinancialYear->isClosed()) {
			return self::computeStates($questions, [], $cReview, TRUE, [], new FinancialYear(), [], [], []);
		}

		$data = ClosingLib::getChecksData($eStructure, $eFinancialYear);
		$checks = ClosingLib::getScreenChecks($eStructure, $eFinancialYear, $data);

		$eFinancialYearPrevious = ($data['previousVariations'] === NULL) ? new FinancialYear() : $data['previousVariations']['eFinancialYearPrevious'];

		$complements = [
			'inventoryFile' => InventoryLib::getFile($eFinancialYear)->notEmpty(),
			'disposalVat' => $data['hasVat'] ? FALSE : NULL,
		];

		return self::computeStates($questions, $checks, $cReview, FALSE, self::getChecksComputed($eFinancialYear, $data), $eFinancialYearPrevious, $complements, $data['periodicCharges']['charts'], self::getReadings($questions));

	}

	/**
	 * Ce que les justificatifs constatent pour les questions en SCOPE_PROOF, par question. La carte
	 * grise est là quand chaque véhicule de transport à l'actif a un justificatif, et le reading garde
	 * ceux qui n'en ont pas. Le contrat d'assurance est là quand le dossier Assurance porte un
	 * justificatif, quelle que soit sa date : un contrat signé avant l'exercice le couvre encore
	 * (D-ASS-4, le 2026-10-17).
	 */
	private static function getReadings(array $questions): array {

		$readings = [];

		foreach($questions as $questionKey => $question) {

			if($question['scope'] !== self::SCOPE_PROOF) {
				continue;
			}

			$readings[$questionKey] = match($question['reading']) {
				'transportProof' => self::getTransportReading($question['cAsset']),
				'insuranceProof' => self::getInsuranceReading(),
			};

		}

		return $readings;

	}

	/**
	 * Chaque véhicule en place, avec le nombre de ses documents et de ceux dont le fichier n'est pas
	 * conservé, et combien n'en ont aucun qu'on puisse ouvrir : la question est faite quand chacun en a
	 * au moins un.
	 */
	private static function getTransportReading(\Collection $cAsset): array {

		$counts = \proof\AssetLib::countByAssets($cAsset);

		foreach($cAsset as $eAsset) {
			$eAsset['proofs'] = $counts[$eAsset['id']]['proofs'];
			$eAsset['proofsErased'] = $counts[$eAsset['id']]['erased'];
		}

		$missing = count(array_filter($counts, fn(array $count) => $count['proofs'] === 0));

		return [
			'isDone' => ($missing === 0),
			'missing' => $missing,
			'cAsset' => $cAsset,
		];

	}

	private static function getInsuranceReading(): array {

		$counts = \proof\ProofLib::countInFolder(\proof\Proof::INSURANCE);

		return [
			'isDone' => ($counts['proofs'] > 0),
			'proofs' => $counts['proofs'],
			'proofsErased' => $counts['erased'],
		];

	}

	/**
	 * Les points que l'écran de clôture calcule sur l'exercice, qu'il les présente ou non : ceux qui
	 * ne s'affichent que s'ils relèvent quelque chose disent, absents, que rien n'a été relevé. La
	 * condition se lit dans ce que ClosingLib::getChecksData() a calculé, pour rester écrite une fois.
	 * La revue ne s'ouvre pas au livre des recettes : les points de l'engagement y sont toujours calculés.
	 */
	private static function getChecksComputed(FinancialYear $eFinancialYear, array $data): array {

		$checksComputed = ['assetSupplier', 'placement', 'fees', 'disposalProduct', 'grantBrut', 'otherResult'];

		if($eFinancialYear->hasExceptionalClassesClosed()) {
			$checksComputed[] = 'exceptionalResult';
		}

		if($eFinancialYear->isAccrualEnabled()) {
			$checksComputed[] = 'overdueThirdParty';
		}

		if($data['periodicCharges']['isComputed']) {
			$checksComputed[] = 'periodicCharge';
		}

		if($data['previousVariations'] !== NULL) {
			$checksComputed[] = 'previousVariation';
		}

		if($data['fuelFullyDeducted'] !== NULL) {
			$checksComputed[] = 'vatFuel';
		}

		// Sans ses à-nouveaux, l'exercice ne porte pas encore les dépôts versés avant lui : un compte 275
		// vide n'y dit pas qu'il n'y en a aucun. La revue n'ouvre qu'un exercice qui a fait son ouverture
		// ou n'a pas de précédent (acceptCloseView()) ; reste le précédent encore ouvert, dont la clôture
		// peut changer ce que l'exercice a repris.
		$eFinancialYearPrevious = $data['eFinancialYearPreviousForAllocation'];

		if($eFinancialYearPrevious->empty() or $eFinancialYearPrevious->isClosed()) {
			$checksComputed[] = 'deposit';
		}

		return $checksComputed;

	}

	/**
	 * L'état de chaque question, sans requête : les points viennent de ClosingLib::getScreenChecks(),
	 * les vérifications manuelles de getByFinancialYear().
	 *
	 * Rend, pour chaque question et dans l'ordre du référentiel, son état, sa vérification manuelle,
	 * les points qu'elle lit et celui qui lui donne son état, NULL quand aucun ne le fait, si
	 * l'absence de son point dit que rien n'a été relevé, l'exercice auquel l'écran de clôture
	 * compare celui-ci, vide quand il ne compare pas, son complément, NULL quand elle n'en a pas, et
	 * le dessin mensuel de ses comptes de charges régulières, par compte, vide hors de ce point.
	 *
	 * $complements porte, par clé de complément, s'il est fait, ou NULL quand l'exercice ne le demande pas.
	 * $periodicCharts porte le dessin mensuel de chaque charge régulière lue (`charts` de
	 * ClosingLib::getPeriodicCharges()), que l'état d'une question qui lit ce point reprend pour ses
	 * seuls comptes.
	 * $readings porte, par question en SCOPE_PROOF, ce que les justificatifs constatent (getReadings()).
	 */
	public static function computeStates(array $questions, array $checks, \Collection $cReview, bool $isClosed, array $checksComputed, FinancialYear $eFinancialYearPrevious, array $complements, array $periodicCharts, array $readings): array {

		$checksByKey = array_column($checks, NULL, 'key');

		$states = [];

		foreach($questions as $questionKey => $question) {

			$eReview = $cReview->offsetExists($questionKey) ? $cReview[$questionKey] : new Review();

			// Un point absent de l'écran de clôture ne compte pas : il n'affirme rien, sauf quand la
			// question déclare que son absence vaut « rien relevé ». Un point dont la question ne lit
			// que ses comptes, sans ligne à elle, compte comme absent.
			$checksRead = [];

			foreach($question['checks'] as $checkKey) {

				if(array_key_exists($checkKey, $checksByKey)) {

					$checkRead = $checksByKey[$checkKey];

					if($question['isCheckByAccounts']) {

						$checkRead['accounts'] = array_values(array_filter($checkRead['accounts'], fn(array $account) => array_any($question['accounts'], fn(string $accountPrefix) => str_starts_with($account['accountLabel'], $accountPrefix))));

						if($checkRead['accounts'] === []) {
							continue;
						}

					}

					$sideStatus = self::getSideStatus($question, $checkRead);

					$checksRead[] = $checkRead + [
						'reviewState' => self::getCheckState($question, $sideStatus, $checkRead),
						// Le point relève quelque chose, mais seulement de l'autre côté : la ligne dit alors
						// ce qui a été cherché du côté de la question.
						'isSideClear' => ($checkRead['status'] !== ClosingLib::STATUS_OK and $sideStatus === ClosingLib::STATUS_OK),
					];

				}

			}

			$isNothingFound = (
				$isClosed === FALSE and
				$checksRead === [] and
				$question['isAbsenceClear'] and
				array_diff($question['checks'], $checksComputed) === []
			);

			// Le complément accompagne les points : sans point lu, il n'y a rien à compléter.
			$complement = ($question['complement'] !== NULL and $checksRead !== [] and $complements[$question['complement']] !== NULL)
				? ['key' => $question['complement'], 'isDone' => $complements[$question['complement']]]
				: NULL;

			$reading = $readings[$questionKey] ?? NULL;

			if($isClosed) {
				$state = self::getClosedState($eReview);
				$check = NULL;
			} else {
				[$state, $check] = self::getState($question, $checksRead, $isNothingFound, $complement, $reading, $eReview);
			}

			$states[$questionKey] = [
				'state' => $state,
				'eReview' => $eReview,
				'checks' => $checksRead,
				'check' => $check,
				'isNothingFound' => $isNothingFound,
				'eFinancialYearPrevious' => $eFinancialYearPrevious,
				'complement' => $complement,
				'reading' => $reading,
				'charts' => in_array('periodicCharge', $question['checks'])
					? array_filter($periodicCharts, fn(string $accountLabel) => array_any($question['accounts'], fn(string $accountPrefix) => str_starts_with($accountLabel, $accountPrefix)), ARRAY_FILTER_USE_KEY)
					: [],
			];

		}

		return $states;

	}

	private static function getClosedState(Review $eReview): string {

		return ($eReview->notEmpty() and $eReview['verified'])
			? self::STATE_MANUAL
			: self::STATE_UNREVIEWED;

	}

	private static function getState(array $question, array $checksRead, bool $isNothingFound, ?array $complement, ?array $reading, Review $eReview): array {

		[$state, $check] = match($question['scope']) {
			self::SCOPE_SOFTWARE => [self::STATE_SOFTWARE, NULL],
			self::SCOPE_CLOSING => $isNothingFound ? [self::STATE_SOFTWARE, NULL] : self::getWorstCheck($checksRead),
			self::SCOPE_PROOF => [$reading['isDone'] ? self::STATE_SOFTWARE : self::STATE_WATCH, NULL],
			self::SCOPE_MANUAL, self::SCOPE_OUTSIDE => [self::STATE_TODO, NULL],
		};

		// Des points conformes ne suffisent pas quand le complément manque : le logiciel n'a pas tout
		// constaté, la question reste à vérifier.
		if($state === self::STATE_SOFTWARE and $complement !== NULL and $complement['isDone'] === FALSE) {
			$state = self::STATE_TODO;
			$check = NULL;
		}

		if($eReview->empty() or $state === self::STATE_BLOCKING) {
			return [$state, $check];
		}

		if($eReview['verified']) {
			return [self::STATE_MANUAL, NULL];
		}

		// « Je n'ai pas vérifié » ne retire que ce que le calcul affirmait : un point à regarder le
		// reste, puisque c'est plus grave que de ne pas l'avoir vérifié.
		return ($state === self::STATE_SOFTWARE) ? [self::STATE_TODO, NULL] : [$state, $check];

	}

	/**
	 * Le pire des points que la question lit. Sans point à l'écran, rien n'est affirmé et la question
	 * reste à vérifier.
	 */
	private static function getWorstCheck(array $checksRead): array {

		foreach(self::STATES_SEVERITY as $state) {
			foreach($checksRead as $check) {
				if($check['reviewState'] === $state) {
					return [$state, $check];
				}
			}
		}

		return [self::STATE_TODO, NULL];

	}

	private static function getCheckState(array $question, string $sideStatus, array $check): string {

		if($question['debtor']) {
			return $check['hasDebtor'] ? self::STATE_WATCH : self::STATE_SOFTWARE;
		}

		// La coche « J'ai vérifié » de l'écran de clôture vaut conforme tant que ses chiffres n'ont
		// pas bougé : c'est la même vérification, posée sur le point.
		$isChecked = ($check['checked'] !== NULL and $check['checkedChanged'] === FALSE);

		return match($sideStatus) {
			ClosingLib::STATUS_BLOCKING => self::STATE_BLOCKING,
			ClosingLib::STATUS_WATCH => $isChecked ? self::STATE_SOFTWARE : self::STATE_WATCH,
			ClosingLib::STATUS_INFO => $isChecked ? self::STATE_SOFTWARE : self::STATE_TODO,
			ClosingLib::STATUS_OK => self::STATE_SOFTWARE,
		};

	}

	/**
	 * Le statut du point borné au côté que la question lit : ce que le point relève de l'autre côté
	 * ne la concerne pas. Le point des reports n'a pas de branche : il couvre charges et produits
	 * sans jamais rien signaler, l'utilisateur seul sachant ce qui est payé ou encaissé d'avance.
	 */
	private static function getSideStatus(array $question, array $check): string {

		$side = $question['side'];

		if(in_array($side, [self::SIDE_SUPPLIER, self::SIDE_CUSTOMER], TRUE)) {

			[$abnormal, $frozen, $overdue] = match($side) {
				self::SIDE_SUPPLIER => ['suppliers', 'frozenSuppliers', 'hasOverdueSupplier'],
				self::SIDE_CUSTOMER => ['customers', 'frozenCustomers', 'hasOverdueCustomer'],
			};

			// Le point de clôture écarte les soldes figés, la revue ne les tient pas pour justifiés (décidé le 2026-11-11)
			if($check['key'] === 'abnormalBalance' and $check[$abnormal] === 0) {
				return ($check[$frozen] === 0) ? ClosingLib::STATUS_OK : ClosingLib::STATUS_WATCH;
			}

			if($check['key'] === 'overdueThirdParty' and $check[$overdue] === FALSE) {
				return ClosingLib::STATUS_OK;
			}

		}

		// Une facture de l'autre côté met le point en défaut, pas la question : avant le groupe, elle
		// reste à vérifier comme le point qui ne relève rien ; après, le groupe écrit couvre son côté,
		// et seule une facture de ce côté arrivée depuis le remet en cause. Un groupe qui ne donne plus
		// ses lignes garde le statut du point, quel que soit le côté qui a bougé.
		if(in_array($side, [self::SIDE_CHARGE, self::SIDE_PRODUCT], TRUE) and $check['key'] === 'accrual' and $check['status'] === ClosingLib::STATUS_WATCH and $check['isDiverging'] === FALSE) {

			$family = match($side) {
				self::SIDE_CHARGE => ClosingAccrualLib::FAMILY_SUPPLIER,
				self::SIDE_PRODUCT => ClosingAccrualLib::FAMILY_CUSTOMER,
			};

			if($check['isWritten']) {
				return array_any($check['candidates'], fn(array $candidate) => $candidate['isNew'] and $candidate['family'] === $family) ? ClosingLib::STATUS_WATCH : ClosingLib::STATUS_OK;
			}

			$candidates = array_merge($check['candidates'], $check['manualCandidates']);

			return array_any($candidates, fn(array $candidate) => $candidate['family'] === $family) ? ClosingLib::STATUS_WATCH : ClosingLib::STATUS_INFO;

		}

		return $check['status'];

	}

	/**
	 * Les questions rangées par cycle, pour la page : dans un cycle, ce qui bloque d'abord, puis ce
	 * qui est à regarder, à vérifier, et enfin ce qui est vérifié ; les questions hors du logiciel à
	 * part. Un cycle qui a encore une question à traiter dans le logiciel s'ouvre et passe devant.
	 * Les questions hors du logiciel restent repliées, sauf celle que l'utilisateur vient de traiter :
	 * la ligne qu'il a changée doit rester sous ses yeux.
	 */
	public static function groupByCycle(array $questions, array $states, ?string $questionCurrent = NULL): array {

		$rank = [
			self::STATE_BLOCKING => 0,
			self::STATE_WATCH => 1,
			self::STATE_TODO => 2,
			self::STATE_UNREVIEWED => 2,
			self::STATE_SOFTWARE => 3,
			self::STATE_MANUAL => 3,
		];

		$cycles = [];

		foreach($questions as $questionKey => $question) {

			$cycles[$question['cycle']] ??= ['cycle' => $question['cycle'], 'inside' => [], 'outside' => []];
			$cycles[$question['cycle']][$question['scope'] === self::SCOPE_OUTSIDE ? 'outside' : 'inside'][] = $questionKey;

		}

		foreach($cycles as &$cycle) {

			// usort n'est stable que depuis PHP 8 : l'ordre du référentiel tient dans un même rang.
			usort($cycle['inside'], fn(string $first, string $second) => $rank[$states[$first]['state']] <=> $rank[$states[$second]['state']]);

			$questionStates = array_map(fn(string $questionKey) => $states[$questionKey]['state'], array_merge($cycle['inside'], $cycle['outside']));
			$insideStates = array_map(fn(string $questionKey) => $states[$questionKey]['state'], $cycle['inside']);

			$cycle['total'] = count($questionStates);
			$cycle['verified'] = count(array_filter($questionStates, fn(string $state) => in_array($state, [self::STATE_SOFTWARE, self::STATE_MANUAL], TRUE)));
			$cycle['blocking'] = count(array_keys($insideStates, self::STATE_BLOCKING, TRUE));
			$cycle['watch'] = count(array_keys($insideStates, self::STATE_WATCH, TRUE));
			$cycle['isOpen'] = (array_diff($insideStates, [self::STATE_SOFTWARE, self::STATE_MANUAL]) !== []);
			$cycle['isOutsideOpen'] = in_array($questionCurrent, $cycle['outside'], TRUE);

		}
		unset($cycle);

		// Les cycles ouverts devant, dans l'ordre du référentiel de part et d'autre
		usort($cycles, fn(array $first, array $second) => (int)$second['isOpen'] <=> (int)$first['isOpen']);

		return $cycles;

	}

	/**
	 * Les racines de la question que le plan de l'exercice connaît : le 634 n'est qu'au plan agricole,
	 * et un panneau vide ne nomme pas un compte que la structure ne peut pas avoir.
	 */
	public static function getAccountsInPlan(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $accountPrefixes): array {

		$classes = \account\AccountLib::deferred($eStructure, $eFinancialYear)->getColumn('class');

		return array_values(array_filter($accountPrefixes, fn(string $accountPrefix) => array_any($classes, fn(string $class) => str_starts_with($class, $accountPrefix))));

	}

	/**
	 * Les comptes que le panneau d'une question montre, avec leur nombre d'écritures et leur solde
	 * sur l'exercice, à-nouveaux compris, comme au grand livre. Une question qui lit la couverture
	 * y ajoute le non justifié de chaque compte, tel que la balance le montre.
	 */
	public static function getAccounts(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $question): array {

		$eConfiguration = $question['coverage'] ? $eStructure->conf(\account\Configuration::class) : new \account\Configuration();

		$accounts = [];

		foreach($question['accounts'] as $accountPrefix) {

			$search = new \Search(['accountLabel' => $accountPrefix, 'precision' => \journal\TrialBalanceLib::getPrecisionDetailed()]);
			$accountsPrefix = \journal\TrialBalanceLib::extractByAccounts($search, $eFinancialYear);

			if($question['coverage']) {
				$accountsPrefix = \journal\TrialBalanceLib::fillWithoutProof($accountsPrefix, $search, $eFinancialYear, $eConfiguration);
			}

			$accounts += $accountsPrefix;

		}

		// La balance ne filtre que par racine : les racines exclues s'écartent ensuite. Un numéro de
		// compte tout en chiffres est devenu une clé entière.
		$accounts = array_filter($accounts, fn(int|string $account) => array_any($question['accountsExcluded'], fn(string $accountExcluded) => str_starts_with((string)$account, $accountExcluded)) === FALSE, ARRAY_FILTER_USE_KEY);

		ksort($accounts, SORT_STRING);

		return $accounts;

	}

	/**
	 * Le grand livre du compte, quand la question n'en lit qu'un : au-delà, le panneau ne montre que
	 * le tableau des comptes, et chacun mène à son grand livre.
	 */
	public static function getBook(FinancialYear $eFinancialYear, array $accounts): array {

		if(count($accounts) !== 1) {
			return [];
		}

		// Un numéro de compte tout en chiffres devient une clé entière dans un tableau PHP.
		$cOperation = \journal\OperationLib::getAllForBook(new \Search([
			'accountLabel' => (string)array_key_first($accounts),
			'financialYear' => $eFinancialYear,
		]));

		// Le compte vient de la balance, qui ne garde que les comptes mouvementés : il a des écritures.
		return \journal\OperationLib::groupForBook($cOperation)['accounts'][0];

	}

	/**
	 * Le décompte de l'avancement : les questions vérifiées, par le logiciel ou à la main, et ce qui
	 * reste bloquant ou à regarder.
	 */
	public static function summarizeStates(array $states): array {

		$count = fn(string $state) => count(array_filter($states, fn(array $question) => $question['state'] === $state));

		return [
			'total' => count($states),
			'software' => $count(self::STATE_SOFTWARE),
			'manual' => $count(self::STATE_MANUAL),
			'blocking' => $count(self::STATE_BLOCKING),
			'watch' => $count(self::STATE_WATCH),
		];

	}

	/**
	 * Une prise de position par question et par exercice : la nouvelle remplace la précédente, en
	 * gardant la date de la première.
	 */
	public static function save(Review $eReview): void {

		$eReview->expects(['financialYear', 'questionKey', 'verified', 'comment']);

		$eReviewExisting = Review::model()
			->select('id')
			->whereFinancialYear($eReview['financialYear'])
			->whereQuestionKey($eReview['questionKey'])
			->get();

		if($eReviewExisting->empty()) {
			self::create($eReview);
			return;
		}

		$eReview['id'] = $eReviewExisting['id'];
		$eReview['updatedAt'] = new \Sql('NOW()');
		$eReview['updatedBy'] = \user\ConnectionLib::getOnline();

		self::update($eReview, ['verified', 'comment', 'updatedAt', 'updatedBy']);

	}

}
?>
