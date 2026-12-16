<?php
namespace cash;

/**
 *
 * BANK_MANUAL
 * > account (si accountingMode = ACCOUNTING)
 *
 * BANK_CASHFLOW
 * > cashflow
 *
 * PRIVATE
 * > account (si accountingMode = ACCOUNTING)
 *
 * OTHER
 * > account (si accountingMode = ACCOUNTING)
 *
 * BALANCE
 * > account (si accountingMode = ACCOUNTING)
 *
 * BUY_MANUAL
 * > account (si accountingMode = ACCOUNTING)
 *
 * SELL_MANUAL
 * > account (si accountingMode = ACCOUNTING)
 *
 * SELL_INVOICE
 * > payment
 * > invoice
 * > customer
 *
 * SELL_SALE
 * > payment
 * > sale
 * > customer
 *
 */
class Cash extends CashElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'),
			'register' => RegisterElement::getSelection(),
			'customer' => \selling\CustomerElement::getSelection(),
			'thirdParty' => \thirdParty\ThirdPartyElement::getSelection(),
			'sale' => \selling\SaleElement::getSelection(),
			'invoice' => \selling\InvoiceElement::getSelection(),
			'invoicing' => \invoicing\InvoicingElement::getSelection(),
		];

	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function getSignedAmountIncludingVat(): float {
		return ($this['type'] === \cash\Cash::DEBIT ? -1 : 1) * $this['amountIncludingVat'];
	}

	public function acceptCreate(): bool {

		if($this['register']['status'] !== Register::ACTIVE) {
			return FALSE;
		}

		// Une écriture qui solde une transaction n'est pas une saisie libre mais la contrepartie
		// obligatoire d'un mouvement déjà survenu sur le compte. Ni le blocage des cahiers Stripe
		// ni le plafond du brouillard n'ont à l'empêcher : l'import automatique n'y est pas soumis
		// non plus, et la refuser empêcherait de résorber le brouillard au lieu de le contenir.
		if(($this['transaction'] ?? new Transaction())->notEmpty()) {
			return TRUE;
		}

		// La régularisation d'un écart que plus rien n'explique passe elle aussi : le plafond du
		// brouillard n'a pas à la retenir, un cahier plein étant justement un cahier qui ne peut plus
		// ni régulariser ni clôturer. La propriété vient de `RegisterLib::getRegularization()`, posée
		// par la page ; absente, elle vaut refus.
		if(($this['register']['stripeRegularization'] ?? NULL) !== NULL) {
			return TRUE;
		}

		// Un cahier Stripe ou SumUp relié n'est alimenté que par son compte : ni saisie libre, ni
		// import de suggestion, et un cahier Stripe non relié est suspendu
		return (
			$this['register']->isFedByPartner() === FALSE and
			$this['register']['pending?']('draft') < CashSetting::DRAFT_LIMIT
		);

	}

	/**
	 * Une ligne validée est intangible (CGI, art. 286, I, 3° bis ; BOI-TVA-DECLA-30-10-30, § 90). Deux gestes y
	 * restent ouverts : renseigner le compte ou l'associé qui lui manque, qui n'entrent pas dans sa signature, et la
	 * rapprocher d'une opération bancaire, un changement journalisé avec sa valeur d'avant (§ 100).
	 *
	 * Une ligne datée dans un exercice clos ne change plus, brouillon compris : son solde est repris à l'ouverture
	 * de l'exercice suivant, et ses justificatifs sont déjà figés (`acceptProofStatus()`).
	 */
	public function acceptUpdate(): bool {
		return (
			$this->isOnClosedFinancialYear() === FALSE and
			// Pas les opérations importées
			in_array($this['source'], [Cash::BANK_CASHFLOW, Cash::SELL_SALE, Cash::SELL_INVOICE]) === FALSE and (

				($this['status'] === Cash::DRAFT) or

				($this['status'] === Cash::VALID and ($this->acceptAccountCompletion() or $this->acceptReconcile()))
			)
		);
	}

	/**
	 * Une ligne validée sans numéro reçoit le sien, que la saisie l'ait exigé ou non : sans exercice, sur un cahier
	 * qui ne tient pas ses numéros ou au livre des recettes, la saisie laisse passer une ligne que l'export écarte
	 * ensuite faute de compte (`FecCashLib::generate()`), et qui n'avait plus aucun moyen d'en recevoir un. Seules
	 * les sources dont la saisie propose un compte ou un associé le reçoivent. Une ligne importée garde ses
	 * écritures telles qu'écrites.
	 *
	 * L'associé n'est pas une colonne : il se choisit pour donner son compte à la ligne (`CashLib::create()`,
	 * `CashLib::update()`), donc il manque quand le compte manque.
	 */
	public function acceptAccountCompletion(): bool {

		// La saisie d'une ligne neuve passe par les mêmes contrôles du numéro (`accountNumber.empty`)
		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['status', 'source', 'accountNumber', 'accountingHash']);

		return (
			$this['status'] === Cash::VALID and
			$this['accountNumber'] === NULL and
			$this['accountingHash'] === NULL and
			in_array($this['source'], array_merge(CashSetting::SOURCE_ACCOUNTS, CashSetting::SOURCE_PRIVATE_ACCOUNTS), TRUE)
		);

	}

	public function isOnClosedFinancialYear(): bool {

		$this->expects(['date']);

		return \proof\ProofLib::isClosedDate($this['date']);

	}

	public function acceptDelete(): bool {

		$this->expects([
			'register' => ['stripe', 'sumup'],
		]);

		if($this->isOnClosedFinancialYear()) {
			return FALSE;
		}

		// Une opération d'un cahier relié reproduit un mouvement déjà survenu sur le compte.
		// La supprimer creuserait un écart de solde que rien ne viendrait combler : l'import ne
		// réimporte pas une transaction déjà vue.
		if($this['register']->isLinked()) {
			return FALSE;
		}

		return $this->acceptValidate();

	}

	public function acceptReconcile(): bool {

		$this->expects(['source', 'status']);

		return ($this['source'] === Cash::BANK_MANUAL and $this['status'] !== Cash::DELETED);

	}

	public function acceptValidate(): bool {
		return ($this['status'] === Cash::DRAFT);
	}

	public function acceptProof(): bool {

		return (
			$this['status'] !== Cash::DELETED and
			$this['source'] !== Cash::BANK_CASHFLOW and
			in_array($this['source'], CashSetting::SOURCES_OUTSIDE_ACCOUNTING) === FALSE
		);

	}

	public function isCashflowMirror(): bool {

		return (
			$this['source'] === Cash::BANK_CASHFLOW and
			$this['cashflow']->notEmpty()
		);

	}

	public function canProofStatus(): bool {
		return ($this->canWrite() and \structure\Structure::getConnected()->canProof());
	}

	public function acceptProofStatus(): bool {

		$this->expects(['type', 'date']);

		return (
			$this->acceptProof() and
			$this['type'] === Cash::DEBIT and
			$this->isOnClosedFinancialYear() === FALSE
		);

	}

	public function assertProofStatus(): bool {
		return ($this->canProofStatus() and $this->acceptProofStatus());
	}

	public function acceptWithoutProof(): bool {

		// La marque « justificatif manquant » se pose sur une ligne enregistrée : à sa création, aucun traitement n'est à choisir
		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['status', 'type', 'proofStatus', 'accountingHash', 'source', 'date']);

		return (
			$this['status'] === Cash::DRAFT and
			$this['type'] === Cash::DEBIT and
			$this['proofStatus'] === Cash::MISSING and
			$this['accountingHash'] === NULL and
			$this->acceptAccount()
		);

	}

	private function checkMissingProof(string $property, mixed $value, \PropertyList $l): bool {

		if(
			$l->hasProperty('isWithoutProof') or
			$this->acceptWithoutProof() === FALSE
		) {
			return TRUE;
		}

		$this->expects([$property]);

		return ($value === $this[$property]);

	}

	/**
	 * L'état passe avant le droit : une ligne qui n'est pas encore enregistrée se refuse sans lire la structure
	 * connectée, et la documentation de l'API déroule getPropertiesUpdate() sur une sonde qui n'en a pas.
	 */
	public function assertWithoutProof(): bool {
		return ($this->acceptWithoutProof() and $this->canProofStatus());
	}

	/**
	 * Le traitement ne s'offre qu'à une dépense dont le compte le reçoit (R-100b). Le compte lu est
	 * celui que porte l'élément : construit depuis le formulaire, c'est le compte posté, et c'est sur
	 * lui que le choix se décide.
	 */
	public function acceptWithoutProofTreatment(): bool {

		$this->expects(['accountNumber']);

		return (
			$this->acceptWithoutProof() and
			(
				$this['accountNumber'] === NULL or
				\proof\WithoutProofLib::isTreatableAccount($this['accountNumber'])
			)
		);

	}

	public function assertWithoutProofTreatment(): bool {
		return ($this->canProofStatus() and $this->acceptWithoutProofTreatment());
	}

	public function acceptAccountingImport(): bool {

		$this->expects([
			'source', 'date',
			'register' => 'accountNumber',
		]);

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDateOrLast($this['date']);

		if($this['source'] === Cash::SELL_INVOICE) {

			$hasAccount = $this['invoice']->hasAllAccounts();

		} else if($this['source'] === Cash::SELL_SALE) {

			$hasAccount = $this['sale']->hasAllAccounts();

		} else if($this['source'] === Cash::INVOICING) {

			// Le compte manquant d'une facture électronique se juge sur ses écritures générées (ImportLib::getIgnoredReason())
			$hasAccount = TRUE;

		} else if($this['source'] === Cash::BANK_MANUAL) {

			// Même priorité de contrepartie que FecCashLib::generateBankLines() : exiger accountNumber
			// dans tous les cas faisait sauter des opérations dont l'écriture était pourtant complète.
			if($eFinancialYear->isCashReceipts()) {
				$hasAccount = TRUE;
			} else if($this['cashflow']->notEmpty()) {
				$hasAccount = ($this['cashflow']['account']['accountNumber'] ?? NULL) !== NULL;
			} else {
				$hasAccount = $this['accountNumber'] !== NULL;
			}

		} else if($this['source'] === Cash::BANK_CASHFLOW) {

			if($this['cashflow']->empty()) {
				$hasAccount = TRUE;
			} else {
				$hasAccount = ($this['cashflow']['account']['accountNumber'] ?? NULL) !== NULL;
			}

		} else if($this['source'] === Cash::WALLET) {

			$walletAccountField = match($this['wallet']['source']) {
				\payment\Wallet::IN_GIFT_VOUCHER => 'walletGiftVoucherAccountNumber',
				default => 'walletCustomerAccountNumber',
			};

			$hasAccount = \structure\Structure::getConnected()->conf(\selling\Configuration::class)[$walletAccountField] !== NULL;

		} else {

			$hasAccount = $this->getAccountingImportAccount($eFinancialYear) !== NULL;

		}

		// Au livre des recettes, un cahier sans compte écrit sa caisse sur celui du plan (FecCashLib)
		$hasRegisterAccount = ($this['register']['accountNumber'] !== NULL or $eFinancialYear->isCashReceipts());

		return ($hasRegisterAccount and $hasAccount and $this['accountingHash'] === NULL);

	}

	public function requireAssociateAccount(): bool {

		$this->expects([
			'register' => ['hasAccounts']
		]);

		if($this['register']['hasAccounts'] === FALSE) {
			return FALSE;
		}

		return $this->acceptAssociateAccount();

	}

	public function acceptAssociateAccount(): bool {

		$this->expects([
			'source', 'date'
		]);

		if(
			$this['register']['hasAccounts'] === FALSE or
			in_array($this['source'], CashSetting::SOURCE_PRIVATE_ACCOUNTS) === FALSE or
			$this['date'] === NULL
		) {
			return FALSE;
		}

		return ($this->getPrivateAccountByDate() === \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS);

	}

	/**
	 * Le tiers d'une saisie à la main, que l'import pose sur les écritures. Une ligne adossée à une transaction
	 * tient le sien du partenaire (`TransactionLib`), et une vente ou une facture du client.
	 */
	public function acceptThirdParty(): bool {

		$this->expects(['source']);

		return (
			in_array($this['source'], CashSetting::SOURCE_THIRD_PARTY) and
			($this['transaction'] ?? new Transaction())->empty()
		);

	}

	public function requireAccount(): bool {

		$this->expects([
			'register' => ['hasAccounts']
		]);

		if($this->acceptCashReceiptsNature()) {
			return TRUE;
		}

		if($this['register']['hasAccounts'] === FALSE) {
			return FALSE;
		}

		// hasAccounts vaut TRUE par défaut sur tout cahier (cash.yml) : sans exercice comptable,
		// exiger le compte refuserait la saisie d'une structure qui n'a pas de plan comptable. Le
		// champ lui reste proposé, sur les comptes génériques du plan par défaut.
		if(\structure\Structure::getConnected()->usesAccounting() === FALSE) {
			return FALSE;
		}

		if($this->acceptAccount() === FALSE) {
			return FALSE;
		}

		// Au livre des recettes, l'import prend le compte du plan (getAccountingImportAccount()), sauf
		// pour une recette « Autre », que rien ne range d'office entre une vente et une cession
		return (
			$this['register']->usesAccounts($this['date']) or
			$this->isOtherCredit()
		);

	}

	public function isOtherCredit(): bool {

		$this->expects(['source', 'type']);

		return ($this['source'] === Cash::OTHER and $this['type'] === Cash::CREDIT);

	}

	/**
	 * Au livre des recettes, une opération « Autre » demande sa nature, que rien ne déduit d'office, sur tout
	 * cahier, qu'il tienne ses numéros ou non : une recette de l'activité ou la vente d'une immobilisation
	 * (`CASH_RECEIPTS_OTHER_CREDIT_CLASSES`) à l'entrée, une dépense de l'activité ou l'achat d'une
	 * immobilisation (`CASH_RECEIPTS_EXPENSE_CLASS`, `ASSET_PURCHASE_CLASSES`) à la sortie. Une ligne qui porte
	 * déjà un autre numéro le garde : c'est un choix de l'utilisateur, un retrait déposé en caisse sur le 512
	 * par exemple.
	 *
	 * Le numéro lu est celui de la ligne en base, pas celui posté : le contrôle de `build()` passe avant
	 * qu'il soit posé, et un numéro posté ne peut donc pas lever la question. Une ligne neuve n'a pas
	 * encore de numéro.
	 */
	public function acceptCashReceiptsNature(): bool {

		$this->expects(['source', 'date']);

		if(
			$this['source'] !== Cash::OTHER or
			$this['date'] === NULL or
			\financialYear\FinancialYearLib::getFinancialYearForDateOrLast($this['date'])->isCashReceipts() === FALSE
		) {
			return FALSE;
		}

		if($this->exists() === FALSE) {
			return TRUE;
		}

		$this->expects(['accountNumber']);

		return (
			$this['accountNumber'] === NULL or
			$this->isCashReceiptsNature($this['accountNumber'])
		);

	}

	/**
	 * Le numéro que la nature d'une opération « Autre » range au livre des recettes, selon son sens.
	 */
	public function isCashReceiptsNature(?string $accountNumber): bool {

		$this->expects(['type']);

		if($accountNumber === NULL) {
			return FALSE;
		}

		return match($this['type']) {
			Cash::CREDIT => in_array($accountNumber, CashSetting::CASH_RECEIPTS_OTHER_CREDIT_CLASSES, TRUE),
			Cash::DEBIT => (
				$accountNumber === CashSetting::CASH_RECEIPTS_EXPENSE_CLASS or
				\account\AccountLabelLib::isFromClasses($accountNumber, \account\AccountSetting::ASSET_PURCHASE_CLASSES)
			),
		};

	}

	/**
	 * La nature cochée d'une sortie « Autre » au livre des recettes, lue sur son numéro, ou NULL tant qu'il
	 * n'y en a pas.
	 */
	public function getCashReceiptsExpenseNature(): ?string {

		$this->expects(['accountNumber']);

		if($this['accountNumber'] === NULL) {
			return NULL;
		}

		return ($this['accountNumber'] === CashSetting::CASH_RECEIPTS_EXPENSE_CLASS) ?
			CashSetting::CASH_RECEIPTS_NATURE_EXPENSE :
			CashSetting::CASH_RECEIPTS_NATURE_ASSET;

	}

	/**
	 * Le compte qu'écrira l'import : celui de la ligne, sinon au livre des recettes celui que le plan
	 * donne à sa nature. Il ne s'écrit pas sur la ligne, dont le numéro deviendrait faux au passage
	 * au réel.
	 */
	public function getAccountingImportAccount(\financialYear\FinancialYear $eFinancialYear): ?string {

		$this->expects(['source', 'type', 'accountNumber']);

		if($this['accountNumber'] !== NULL or $eFinancialYear->isCashReceipts() === FALSE) {
			return $this['accountNumber'];
		}

		return match($this['source']) {
			Cash::SELL_MANUAL => (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS,
			Cash::BUY_MANUAL => (string)\account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS,
			Cash::OTHER => $this->isOtherCredit() ? NULL : CashSetting::CASH_RECEIPTS_EXPENSE_CLASS,
			Cash::PRIVATE => $this->getPrivateAccount($eFinancialYear),
			Cash::BALANCE => $this->getBalanceAccount(),
			default => NULL,
		};

	}

	/**
	 * Le compte d'un apport ou d'un retrait qui n'en porte pas, selon la forme de l'exercice
	 * (`getPrivateAccountByLegalCategory()`). Aucun au plan des associations, où l'apport se range parmi deux comptes
	 * de fonds propres (`CashSetting::ASSOCIATION_PRIVATE_CLASSES`) et où une sortie vers un membre n'a pas de compte
	 * que le texte donne : l'export rend alors la ligne sans compte.
	 */
	public function getPrivateAccount(\financialYear\FinancialYear $eFinancialYear): ?string {

		if($eFinancialYear->empty()) {
			return NULL;
		}

		$eFinancialYear->expects(['plan', 'legalCategory']);

		if($eFinancialYear['plan'] === \financialYear\FinancialYear::ASSOCIATION) {
			return NULL;
		}

		return self::getPrivateAccountByLegalCategory($eFinancialYear['legalCategory']);

	}

	/**
	 * Le compte d'un apport ou d'un retrait selon la forme juridique du jour de l'opération : l'apport de l'exploitant
	 * individuel va au 108 (PCG, art. 1211-10), les fonds d'un associé au 455 (PCG, art. 1214-45). Après un changement
	 * de forme, une opération d'un exercice ancien garde la forme de cet exercice, celle que l'export lui lit
	 * (`\preaccounting\FecCashLib::generatePrivateLines()`). Hors de tout exercice, la structure dit sa forme
	 * (`getPrivateAccountByLegalCategory()`), sauf au plan des associations, que l'exercice le plus proche dit
	 * (`getFinancialYearForPlan()`).
	 * NULL quand aucun compte ne se déduit (`getPrivateAccount()`).
	 */
	public function getPrivateAccountByDate(): ?string {

		$eFinancialYear = $this->getFinancialYearForPlan();

		if($eFinancialYear->notEmpty()) {

			if(\financialYear\FinancialYearLib::isDateInFinancialYear($this['date'], $eFinancialYear)) {
				return $this->getPrivateAccount($eFinancialYear);
			}

			if($eFinancialYear['plan'] === \financialYear\FinancialYear::ASSOCIATION) {
				return NULL;
			}

		}

		$eStructure = \structure\Structure::getConnected();
		$eStructure->expects(['legalCategory']);

		return self::getPrivateAccountByLegalCategory($eStructure['legalCategory']);

	}

	/**
	 * Le compte que la forme juridique donne, celle de l'exercice ou, sans exercice pour la dire, celle de la
	 * structure : le 108 de l'exploitant individuel (PCG, art. 1211-10), le 455 d'une société
	 * (`CashSetting::SOCIETY_LEGAL_CATEGORIES`, PCG, art. 1214-45). Une autre forme, ou une forme non renseignée, peut
	 * être une association, dont le 455 reçoit les fonds des partenaires et non ceux des membres (ANC 2018-06,
	 * art. 333-2) : aucun compte ne se déduit, et la structure le choisit une fois la ligne validée.
	 */
	private static function getPrivateAccountByLegalCategory(?int $legalCategory): ?string {

		if($legalCategory === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL) {
			return (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS;
		}

		if(in_array($legalCategory, CashSetting::SOCIETY_LEGAL_CATEGORIES, TRUE)) {
			return \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS;
		}

		return NULL;

	}

	/**
	 * L'exercice dont l'opération suit le plan : celui de sa date, sinon le plus proche, le dernier qui commence avant
	 * elle, ou le premier quand elle les précède tous. La structure ne connaît pas le plan, et une association qui
	 * saisit avant de créer l'exercice de la date recevrait le 455, que la ligne garderait ensuite, alors que ce compte
	 * reçoit les fonds de ses partenaires (ANC 2018-06, art. 333-2). Vide quand la structure n'a aucun exercice.
	 */
	private function getFinancialYearForPlan(): \financialYear\FinancialYear {

		$this->expects(['date']);

		if($this['date'] === NULL) {
			return new \financialYear\FinancialYear();
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getByDate($this['date']);

		if($eFinancialYear->notEmpty()) {
			return $eFinancialYear;
		}

		// `getAll()` range les exercices du plus récent au plus ancien
		$eFinancialYearBefore = \financialYear\FinancialYearLib::getAll()->find(fn($e) => $e['startDate'] <= $this['date'], limit: 1, default: new \financialYear\FinancialYear());

		return $eFinancialYearBefore->notEmpty() ? $eFinancialYearBefore : \financialYear\FinancialYearLib::getFirstFinancialYear();

	}

	/** Une opération au plan des associations, celui de l'exercice de sa date ou, sans lui, du plus proche (`getFinancialYearForPlan()`). */
	public function isOnAssociationPlan(): bool {

		$eFinancialYear = $this->getFinancialYearForPlan();

		return (
			$eFinancialYear->notEmpty() and
			$eFinancialYear['plan'] === \financialYear\FinancialYear::ASSOCIATION
		);

	}

	/**
	 * Un apport daté dans un exercice au plan des associations : son compte se choisit parmi les fonds propres
	 * (`CashSetting::ASSOCIATION_PRIVATE_CLASSES`), sur tout cahier, puisque aucun ne se déduit. Une sortie vers un
	 * membre, que seule une ligne d'avant ce choix porte, n'a pas de liste : la structure choisit son compte une fois
	 * la ligne validée.
	 */
	public function acceptAssociationFunds(): bool {

		$this->expects(['source', 'type', 'date']);

		return (
			in_array($this['source'], CashSetting::SOURCE_PRIVATE_ACCOUNTS, TRUE) and
			$this['type'] === Cash::CREDIT and
			$this->isOnAssociationPlan()
		);

	}

	public function isAssociationFundsClass(?string $accountNumber): bool {

		return (
			$accountNumber !== NULL and
			in_array(rtrim($accountNumber, '0'), CashSetting::ASSOCIATION_PRIVATE_CLASSES, TRUE)
		);

	}

	public function getBalanceAccount(): string {

		$this->expects(['type']);

		return match($this['type']) {
			Cash::DEBIT => \account\AccountSetting::CHARGES_OTHER_CLASS,
			Cash::CREDIT => \account\AccountSetting::PRODUCT_OTHER_CLASS,
		};

	}

	public function acceptAccount(): bool {

		$this->expects([
			'source', 'date',
		]);

		if(
			in_array($this['source'], CashSetting::SOURCE_ACCOUNTS) === FALSE or
			$this['date'] === NULL
		) {
			return FALSE;
		}

		return $this['register']['hasAccounts'];

	}

	public function isVatSource(): bool {

		return (
			in_array($this['source'], [Cash::BUY_MANUAL, Cash::SELL_MANUAL, Cash::OTHER]) or
			($this['source'] === Cash::INVOICING and $this['invoicing']->isBuyer())
		);

	}

	public function requireVat(): bool {

		if($this['source'] === Cash::INVOICING and $this['invoicing']->isSeller()) {
			return $this['invoicing']['hasVat'];
		}

		if(
			$this->acceptWithoutProof() and
			$this['accountNumber'] !== NULL and
			\proof\WithoutProofLib::isNotChargeAccount($this['accountNumber'])
		) {
			return FALSE;
		}

		if(
			$this->isVatSource() === FALSE or
			$this['date'] === NULL
		) {
			return FALSE;
		}

		return \structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $this['date']);

	}

	/**
	 * Un bien acheté dans un autre pays de l'Union et ramené en France est une acquisition intracommunautaire, dont
	 * l'acheteur doit la TVA (article 256 bis du CGI, I, 3°, et article 283 du CGI, 2 bis). La structure redevable la
	 * déclare et la déduit du même montant. Une structure en franchise ne la déduit pas (article 293 E du CGI, I) :
	 * l'écriture qui la déduit ne lui vaut pas, et la case ne lui est pas offerte. Seul un achat saisi à la main la
	 * porte, les autres lignes tenant leur TVA d'un document.
	 */
	public function acceptVatAutoLiquidation(): bool {

		return (
			$this['source'] === Cash::BUY_MANUAL and
			$this['type'] === Cash::DEBIT and
			$this->requireVat()
		);

	}

	/**
	 * La case que le build juge : postée, sa valeur, et sinon celle de la ligne enregistrée, car la modifier par une
	 * autre propriété ne la décoche pas. Une ligne neuve qui ne la construit pas a la valeur par défaut de sa colonne.
	 */
	public function isVatAutoLiquidation(\PropertyList $l): bool {

		if($l->isBuilt('vatAutoLiquidation') or $this->exists()) {
			return $this['vatAutoLiquidation'];
		}

		return FALSE;

	}

	/**
	 * Une ligne enregistrée cochée, dont ce build ne poste pas la case. Quand la case est postée, son étape
	 * `vatAutoLiquidation.accept` la rejuge elle-même, après la date, le compte et le choix sans justificatif.
	 */
	private function isVatAutoLiquidationKept(\PropertyList $l): bool {

		return (
			$l->hasProperty('vatAutoLiquidation') === FALSE and
			$this->exists() and
			$this['vatAutoLiquidation']
		);

	}

	/** Une propriété qui change sur une ligne restée cochée rejuge la case avec sa nouvelle valeur. */
	private function acceptVatAutoLiquidationWith(string $property, mixed $value, \PropertyList $l): bool {

		if($this->isVatAutoLiquidationKept($l) === FALSE) {
			return TRUE;
		}

		$eCash = clone $this;
		$eCash[$property] = $value;

		return $eCash->acceptVatAutoLiquidation();

	}

	public function requireDescription(): bool {

		return (
			$this['source'] === Cash::OTHER and
			$this['date'] !== NULL
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('associate')
			->replaceCast(function(mixed &$value): bool {
				$value = \thirdParty\ThirdPartyLib::getById(var_filter($value, '?int'));
				return TRUE;
			})
			->replaceSet(function(\thirdParty\ThirdParty $eThirdParty): void {
				$this['associate'] = $eThirdParty;
			});

		// Un tiers d'une autre base de structure n'existe pas dans celle-ci
		$l->property('thirdParty')
			->addAfterCheck('unknown', function(?\thirdParty\ThirdParty &$eThirdParty): bool {

				if($eThirdParty->empty()) {
					return TRUE;
				}

				$eThirdParty = \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);
				return $eThirdParty->notEmpty();

			});

		$l->property('proofStatus')
			->addAfterCheck('justified', function(?string $proofStatus): bool {
				return ($proofStatus === NULL or \proof\CashLib::getByCash($this)->empty());
			});

		$l->property('proofReason')
			->addAfterCheck('required', function(?string $proofReason, \PropertyList $l): bool {

				if($l->isBuilt('proofStatus') === FALSE) {
					return TRUE;
				}

				return ($this['proofStatus'] !== Cash::MISSING or $proofReason !== NULL);

			});

		$l->property('proofReasonText')
			->addAfterCheck('required', function(?string $proofReasonText, \PropertyList $l): bool {

				if($l->isBuilt('proofReason') === FALSE) {
					return TRUE;
				}

				return ($this['proofReason'] !== Cash::OTHER or $proofReasonText !== NULL);

			});

		$l->property('type')
			->replaceCheck(function(string $type) {

				if($this['source'] === Cash::INITIAL) {
					return ($type === Cash::CREDIT);
				} else {
					return in_array($type, [Cash::DEBIT, Cash::CREDIT]);
				}

			});

		$l->property('date')
			->addAfterCheck('past', function(string $date) {

				return (
					$this['register']['closedAt'] === NULL or
					$this['register']->isClosedByDate($date) === FALSE
				);

			})
			->addAfterCheck('future', function(string $date) {

				return ($date <= \Clock::date());

			})
			->addAfterCheck('year', function(string $date) {

				return ($date >= CashUi::getFirstDate());

			})
			->addAfterCheck('autoLiquidation', fn(string $date, \PropertyList $l): bool => $this->acceptVatAutoLiquidationWith('date', $date, $l))
			// Un apport déplacé dans un exercice en société passe sur le compte courant d'un associé : une modification qui
			// ne construit pas le compte (`CashLib::getPropertiesUpdate()`, par l'API) ne peut pas le choisir. Une saisie
			// construit la date avant le reste (`cash.p.php`), et choisit son compte ensuite
			->addAfterCheck('privateAccount', function(string $date, \PropertyList $l): bool {

				if(
					$this->exists() === FALSE or
					$l->hasProperty('accountNumber')
				) {
					return TRUE;
				}

				$eCash = clone $this;
				$eCash['date'] = $date;

				return (
					$eCash->requireAssociateAccount() === FALSE or
					str_starts_with((string)$this['accountNumber'], \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS)
				);

			})
			// De même vers un exercice au plan des associations, où le compte se choisit parmi les fonds propres
			->addAfterCheck('associationAccount', function(string $date, \PropertyList $l): bool {

				if(
					$this->exists() === FALSE or
					$l->hasProperty('accountNumber')
				) {
					return TRUE;
				}

				$eCash = clone $this;
				$eCash['date'] = $date;

				return (
					$eCash->acceptAssociationFunds() === FALSE or
					$eCash->isAssociationFundsClass($this['accountNumber'])
				);

			})
			// Au plan des associations, le patrimoine n'appartient pas aux membres (ANC 2018-06, art. 131-2) : aucun
			// prélèvement ne se saisit, ni ne s'y déplace depuis un autre exercice. Une ligne que sa date enregistrée place
			// déjà à ce plan vient d'avant la règle : elle reste modifiable, et son compte se choisit à la complétion
			->addAfterCheck('associationDebit', function(string $date): bool {

				if(
					$this['source'] !== Cash::PRIVATE or
					$this['type'] !== Cash::DEBIT or
					($this->exists() and $this->isOnAssociationPlan())
				) {
					return TRUE;
				}

				$eCash = clone $this;
				$eCash['date'] = $date;

				return ($eCash->isOnAssociationPlan() === FALSE);

			})
			->addAfterCheck('hasVatMissing', function(string $date) {

				if($this->isVatSource() === FALSE) {
					return TRUE;
				}

				return (\financialYear\FinancialYearLib::isHasVatMissing(\structure\Structure::getConnected(), \financialYear\FinancialYearLib::getByDate($date)) === FALSE);

			})
			// Les bornes de la correction du solde initial, que la page pose sur le cahier (`RegisterLib::getInitialCorrectionDates()`)
			->addAfterCheck('correctionBefore', function(string $date): bool {

				if($this['source'] !== Cash::INITIAL_CORRECTION) {
					return TRUE;
				}

				return ($date >= $this['register']['initialCorrectionDates']['min']);

			})
			->addAfterCheck('correctionDraft', function(string $date): bool {

				if($this['source'] !== Cash::INITIAL_CORRECTION) {
					return TRUE;
				}

				$max = $this['register']['initialCorrectionDates']['max'];

				return ($max === NULL or $date <= $max);

			});

		$l->property('description')
			->addAfterCheck('empty', function(?string $description = NULL) {

				if($this->requireDescription()) {
					return ($description !== NULL);
				} else {
					return TRUE;
				}

			})
			->addAfterCheck('reason', function(?string $description = NULL): bool {
				return ($this['source'] !== Cash::INITIAL_CORRECTION or $description !== NULL);
			});

		$l->property('amountIncludingVat')
			->addAfterCheck('missingProof', fn(?float $amount, \PropertyList $l): bool => $this->checkMissingProof('amountIncludingVat', $amount, $l));

		$l->property('amountExcludingVat')
			->addAfterCheck('empty', function(?float &$amount) {

				if($this->requireVat() === FALSE) {
					$amount = NULL;
					return TRUE;
				}

				return ($amount !== NULL);

			})
			->addAfterCheck('missingProof', fn(?float $amount, \PropertyList $l): bool => $this->checkMissingProof('amountExcludingVat', $amount, $l));

		$l->property('vatAutoLiquidation')
			->addAfterCheck('accept', fn(bool $vatAutoLiquidation): bool => ($vatAutoLiquidation === FALSE or $this->acceptVatAutoLiquidation()));

		$l->property('vatRate')
			->addAfterCheck('empty', function(?float &$vatRate) {

				if($this->requireVat() === FALSE) {
					$vatRate = NULL;
					return TRUE;
				}

				return ($vatRate !== NULL);

			})
			// La TVA autoliquidée se calcule au taux français du bien : sans taux, il n'y a rien à déclarer
			->addAfterCheck('autoLiquidation', function(?float $vatRate, \PropertyList $l): bool {

				if($this->isVatAutoLiquidation($l) === FALSE) {
					return TRUE;
				}

				return ($vatRate !== NULL and $vatRate > 0.0);

			})
			->addAfterCheck('missingProof', fn(?float $vatRate, \PropertyList $l): bool => $this->checkMissingProof('vatRate', $vatRate, $l))
			->addAfterCheck('withoutProof', function(?float $vatRate): bool {

				if(
					$vatRate === NULL or
					$vatRate === 0.0 or
					$this->acceptWithoutProof() === FALSE
				) {
					return TRUE;
				}

				$this->expects(['isWithoutProof']);

				return ($this['isWithoutProof'] === FALSE);

			});

		$l->property('vat')
			->addAfterCheck('empty', function(?float &$amount) {

				if($this->requireVat() === FALSE) {
					$amount = NULL;
					return TRUE;
				}

				return ($amount !== NULL and $amount >= 0.0);

			})
			->addAfterCheck('missingProof', fn(?float $vat, \PropertyList $l): bool => $this->checkMissingProof('vat', $vat, $l))
			->addAfterCheck('withoutProof', function(?float $vat): bool {

				if(
					$vat === NULL or
					$vat === 0.0 or
					$this->acceptWithoutProof() === FALSE
				) {
					return TRUE;
				}

				$this->expects(['isWithoutProof']);

				return ($this['isWithoutProof'] === FALSE);

			})
			->addAfterCheck('consistency', function(?float $vat, \PropertyList $l) {

				if(
					$this->requireVat() === FALSE or
					$l->isInvalid('amountIncludingVat') or
					$l->isInvalid('amountExcludingVat') or
					$l->isInvalid('vat')
				) {
					return TRUE;
				}

				// Autoliquidée, la TVA n'est pas payée au vendeur : le montant payé est le hors taxes, et la TVA due se calcule
				// sur lui au taux du bien. Le centime d'écart admis est celui de l'arrondi du panneau (Cash.recalculateAmount())
				if($this->isVatAutoLiquidation($l)) {

					if(round($this['amountExcludingVat'], 2) !== round($this['amountIncludingVat'], 2)) {
						throw new \FailException('cash\Cash::amountConsistencyAutoLiquidation');
					}

					if(
						$vat <= 0.0 or
						round(abs($vat - round($this['amountExcludingVat'] * $this['vatRate'] / 100, 2)), 2) > 0.01
					) {
						throw new \FailException('cash\Cash::vatConsistencyAutoLiquidation');
					}

				} else if(round($vat + $this['amountExcludingVat'], 2) !== round($this['amountIncludingVat'], 2)) {
					throw new \FailException('cash\Cash::amountConsistency');
				}

			});

		// Construit après le compte (CashLib::getPropertiesUpdate()) : le choix se décide sur le compte posté
		$l->property('isWithoutProof')
			->replaceCast(function(mixed &$value, \PropertyList $l): bool {

				$l->skipIfNotBuilt('accountNumber');

				// Hors des comptes qui reçoivent un traitement, la ligne se modifie sans le choix et garde sa marque
				if($this->acceptWithoutProofTreatment() === FALSE) {
					$value = FALSE;
					return TRUE;
				}

				$value = match($value) {
					\proof\WithoutProofLib::CHARGE => TRUE,
					\proof\WithoutProofLib::NOT_CHARGE => FALSE,
					default => NULL,
				};

				return ($value !== NULL);

			})
			->addAfterCheck('account', function(bool $isWithoutProof): bool {

				if(
					$this['accountNumber'] === NULL or
					$this->acceptWithoutProofTreatment() === FALSE
				) {
					return TRUE;
				}

				return $isWithoutProof
					? \account\AccountLabelLib::isChargeClass($this['accountNumber'])
					: \proof\WithoutProofLib::isNotChargeAccount($this['accountNumber']);

			})
			// Une dépense sans justificatif ne déduit aucune TVA (`vatRate.withoutProof`), celle d'une acquisition non plus
			->addAfterCheck('autoLiquidation', function(bool $isWithoutProof, \PropertyList $l): bool {
				return ($isWithoutProof === FALSE or $this->isVatAutoLiquidationKept($l) === FALSE);
			});

		$l->property('accountNumber')
			// La sortie « Autre » au livre se choisit par sa nature : une dépense de l'activité n'a pas de compte
			// à choisir, l'achat d'une immobilisation garde celui de la liste. Un cast, pour que le numéro posé
			// passe ensuite par tous les contrôles du numéro
			->addAfterCast('nature', function(?string &$accountNumber, \PropertyList $l): bool {

				if(
					$this['type'] !== Cash::DEBIT or
					$this->acceptCashReceiptsNature() === FALSE
				) {
					return TRUE;
				}

				if(($l->input['cashReceiptsNature'] ?? NULL) === CashSetting::CASH_RECEIPTS_NATURE_EXPENSE) {
					$accountNumber = CashSetting::CASH_RECEIPTS_EXPENSE_CLASS;
				}

				return TRUE;

			})
			->addAfterCheck('autoLiquidation', fn(?string $accountNumber, \PropertyList $l): bool => $this->acceptVatAutoLiquidationWith('accountNumber', $accountNumber, $l))
			->addAfterCheck('account', function(?string &$accountNumber) {

				if($accountNumber === NULL) {
					return TRUE;
				}

				if($this->acceptAssociationFunds()) {

					return $this->isAssociationFundsClass($accountNumber);

				} else if($this->requireAssociateAccount()) {

					// Un compte de la classe 455 sous le 455 : la ligne reçoit aussi le compte courant qu'une structure
					// a ouvert à l'associé hors du 4551. Le choix parmi les comptes du plan reste celui de la structure
					return (
						str_starts_with($accountNumber, \account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS) and
						mb_strlen(rtrim($accountNumber, '0')) > mb_strlen(\account\AccountSetting::ASSOCIATE_ACCOUNT_CLASS)
					);

				} else if($this->requireAccount()) {

					return $accountNumber !== NULL;

				} else if(
					in_array($this['source'], CashSetting::SOURCE_PRIVATE_ACCOUNTS, TRUE) and
					$this->acceptAccountCompletion()
				) {

					// Sur un cahier sans numéros, l'apport ou le prélèvement complété reste sur le compte que l'export lui donne :
					// celui de l'exploitant, ou un compte d'associé. Au plan des associations, une sortie vers un membre n'en a
					// aucun, et la structure le choisit
					$privateAccount = $this->getPrivateAccountByDate();

					return ($privateAccount === NULL or str_starts_with($accountNumber, $privateAccount));

				} else {

					return TRUE;

				}

			})
			// L'achat d'une immobilisation coché sans son compte, ou sur le 60 d'une dépense qu'il remplace, le dit
			// plutôt que de redemander la nature ou de garder la dépense
			->addAfterCheck('asset', function(?string $accountNumber, \PropertyList $l): bool {

				if(
					$this['type'] !== Cash::DEBIT or
					($l->input['cashReceiptsNature'] ?? NULL) !== CashSetting::CASH_RECEIPTS_NATURE_ASSET or
					$this->acceptCashReceiptsNature() === FALSE
				) {
					return TRUE;
				}

				return (
					$accountNumber !== NULL and
					\account\AccountLabelLib::isFromClasses($accountNumber, \account\AccountSetting::ASSET_PURCHASE_CLASSES)
				);

			})
			// Avant `empty`, pour qu'une nature non choisie le dise, et non qu'un numéro manque. Le refus porte
			// sur le numéro, posté ou non : l'API le construit sans la nature du formulaire
			->addAfterCheck('cashReceiptsNature', function(?string $accountNumber): bool {

				if($this->acceptCashReceiptsNature() === FALSE) {
					return TRUE;
				}

				return $this->isCashReceiptsNature($accountNumber);

			})
			->addAfterCheck('empty', function(?string &$accountNumber, \PropertyList $l) {

				if($this->acceptAssociationFunds()) {
					return $accountNumber !== NULL;
				}

				if($this->requireAssociateAccount()) {
					return ($accountNumber !== NULL or ($l->isBuilt('associate') and $this['associate']->notEmpty()));
				}

				// La ligne validée ne rouvre que son numéro : l'enregistrer vide ne ferait rien
				if(
					$this->requireAccount() or
					$this->acceptAccountCompletion()
				) {
					return $accountNumber !== NULL;
				}

				if(
					$this->acceptAssociateAccount() === FALSE and
					$this->acceptAccount() === FALSE
				) {
					$accountNumber = NULL;
				}

			})
			->addAfterCheck('register', function(?string $accountNumber): bool {

				$this->expects([
					'register' => ['accountNumber']
				]);

				if($accountNumber === NULL or $this['register']['accountNumber'] === NULL) {
					return TRUE;
				}

				return \account\AccountLabelLib::pad($accountNumber) !== \account\AccountLabelLib::pad($this['register']['accountNumber']);

			})
			->addAfterCheck('bank', function(?string $accountNumber): bool {

				$this->expects(['source']);

				if($accountNumber === NULL or $this['source'] !== Cash::BANK_MANUAL) {
					return TRUE;
				}

				return \account\AccountLabelLib::isFromClasses($accountNumber, CashSetting::BANK_CLASSES);

			})
			->addAfterCheck('notExists', function(?string $accountNumber): bool {

				if($accountNumber === NULL or $this['date'] === NULL) {
					return TRUE;
				}

				// Le plan comptable dépend de l'exercice, donc de la date de l'opération ; sans exercice
				// (structure sans comptabilité) askByClass() interroge le plan générique de la structure
				$eFinancialYear = \financialYear\FinancialYearLib::getByDate($this['date']);

				return \account\AccountLib::askByClass($accountNumber, eFinancialYear: $eFinancialYear)->notEmpty();

			})
			->addAfterCheck('missingProof', fn(?string $accountNumber, \PropertyList $l): bool => $this->checkMissingProof('accountNumber', $accountNumber, $l));

	}

}
?>
