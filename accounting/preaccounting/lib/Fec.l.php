<?php
namespace preaccounting;

Class FecLib {

	/** Les transports sur achats, dans le plan général comme dans le plan agricole. */
	const PURCHASE_TRANSPORT_CLASS = '6241';

	const FEC_COLUMN_JOURNAL_CODE = 0;
	const FEC_COLUMN_JOURNAL_TEXT = 1;
	const FEC_COLUMN_NUMBER = 2;
	const FEC_COLUMN_DATE = 3;
	const FEC_COLUMN_ACCOUNT_LABEL = 4;
	const FEC_COLUMN_ACCOUNT_DESCRIPTION = 5;
	const FEC_COLUMN_DOCUMENT = 8;
	const FEC_COLUMN_DOCUMENT_DATE = 9;
	const FEC_COLUMN_DESCRIPTION = 10;
	const FEC_COLUMN_DEBIT = 11;
	const FEC_COLUMN_CREDIT = 12;
	const FEC_COLUMN_DEVISE_AMOUNT = 16;
	const FEC_COLUMN_PAYMENT_DATE = 18;
	const FEC_COLUMN_PAYMENT_METHOD = 19;
	const FEC_COLUMN_OPERATION_NATURE = 20;
	const EXTRA_FEC_COLUMN_IS_SUMMED = 21; /* Colonne pour savoir si on compte la valeur dans le total (affiché en précompta) */
	const EXTRA_FEC_COLUMN_ORIGIN = 22; /* Colonne pour savoir d'où vient l'écriture */
	const EXTRA_FEC_COLUMN_SORT_DATE = 23; /* Colonne pour trier les écritures */
	const EXTRA_FEC_COLUMN_ELEMENT_ID = 24; /* Colonne pour connaître l'id de l'objet de référence (payment, wallet, cashflow) */
	const EXTRA_FEC_COLUMN_VAT_RATE = 25; /* Colonne pour connaître le taux de TVA */

	const MISSING_ITEM = 'item';
	const MISSING_CASH_ACCOUNT = 'cash-account';
	const MISSING_BANK_ACCOUNT = 'bank-account';
	const MISSING_WALLET_CONF = 'wallet-conf';
	const MISSING_ZERO_DOCUMENT = 'zero-document';

	/**
	 * Les traces des ventes, mémorisées par structure : chaque facture de l'exercice qui suit une clôture
	 * en trésorerie les demande, à son import, à son export et à chacun de ses règlements. Une trace ne
	 * naît jamais après la facture de sa vente, la clôture ne constatant que des ventes que rien ne
	 * facture (ClosingAccrualLib::getUnsettledSales()), et seule une facture fait lire ses ventes ici.
	 */
	private static array $ccAccrualBySaleByStructure = [];

	/**
	 * Par structure puis par empreinte, si la pièce d'un règlement est celle d'un acompte (getAdvanceHashes()). Une
	 * pièce ne change pas de comptes sous la même empreinte : un import défait puis refait en pose une neuve.
	 */
	private static array $advanceByStructure = [];

	protected bool $forImport = FALSE;
	protected bool $withWaitingAccount = FALSE;
	// Règlements écrits ailleurs que par leur document : groupé d'un marché éclaté, ou autre mode d'une
	// vente de caisse déjà portée par le groupé de son marché (`PaymentMarketLib::getSplit()`)
	protected array $paymentsExcluded = [];
	// Un règlement passé au cahier s'écrit par FecCashLib, sauf quand on régénère l'acompte qu'une finale
	// reprend : la reprise inverse ce que l'acompte a écrit, par quelque chemin qu'il ait été réglé
	protected bool $withCashPayments = FALSE;
	protected \Collection $cAccount;
	protected \structure\Structure $eStructure;
	protected \Search $search;
	private ?array $customerAccountLabels = NULL;
	private ?array $thirdPartyNames = NULL;
	private ?\Collection $cConfigurationHistoryVatChargeability = NULL;
	private ?\Collection $cFinancialYear = NULL;
	private ?bool $hasDeclarationPurchase = NULL;
	// Par facture, le temps d'un export (getVatAccruedLines(), loadVatDeducted())
	private array $vatAccruedClosing = [];
	private array $deductedByInvoicing = [];
	private array $accruedByInvoicing = [];
	private array $vatDeductedPrepared = [];

	/**
	 * La date AAAAMMJJ d'une ligne de FEC, en AAAA-MM-JJ, pour le code qui lit un FEC hors de l'affichage :
	 * `PreaccountingUi::toDate()` est la même conversion pour l'écran de la précomptabilité, qu'un Lib n'appelle
	 * pas, son constructeur posant la feuille de script de la précomptabilité dans la page de l'appelant.
	 */
	public static function toDate(string $fecDate): string {

		if(mb_strlen($fecDate) !== 8) {
			throw new \Exception('Unknown date format.');
		}

		return mb_substr($fecDate, 0, 4).'-'.mb_substr($fecDate, 4, 2).'-'.mb_substr($fecDate, 6, 2);

	}

	protected function generateFecData(
		RatioLib $ratios,
		string $date,
		\journal\JournalCode $eJournalCode,
		string $document,
		string $documentDate,
		string $compAuxLib,
		?string $counterpart,
		string $description,
		?string $vatAccount,
		string $origin,
		?string $counterpartNumber = NULL,
		?int $elementId = NULL, // paymentId, walletId, cashId...
		bool $isCashReceipts = FALSE,
		bool $isDeposit = FALSE,
		bool $isPurchase = FALSE, // Direction IN (achat) : inverse le sens des écritures (charge/TVA au débit, contrepartie au crédit)
		bool $isReversed = FALSE, // Avoir : charge et produit changent de côté, sans changer ni de journal ni de compte
		?int $nextNumber = NULL,
		?string $paymentDate = NULL, // DateRglt : force la date de règlement pour tout l'appel (sinon calculée par paiement, cf $linePaymentDate)
		bool $isAccrual = FALSE, // Engagement : la pièce du document, sans ses règlements, le tiers porte tout le dû
		?string $vatPendingAccount = NULL, // Engagement : le compte où la TVA attend son règlement
		?string $vatPendingServicePlan = NULL, // Seules les prestations de ce plan comptable attendent (getPurchaseVatPending())
		?string $counterpartAsset = NULL, // Engagement : le compte de tiers de ce que les lignes d'immobilisation d'un achat portent (D12)
		?string $counterpartAccountLabel = NULL, // Engagement : le compte propre du tiers (ThirdParty::supplierAccountNumber, customerAccountNumber), qui remplace le collectif
		array $vatDeducted = [], // Trésorerie : la taxe qu'une déclaration a déduite avant le règlement, par règlement (\vat\DeclarationPurchaseLib::getDeducted())
		bool $isVatDeferred = FALSE, // Acompte d'un achat : la ligne porte le TTC, et la taxe attend la facture (FecPaymentLib::isAdvancePayment())
	) : array {

		$isPurchaseDirection = ($isPurchase !== $isReversed);

		$compAuxNum = '';
		$number = 0;
		$items = [];

		$vatDeductedLines = $this->getVatDeductedLines($ratios, $vatDeducted, $vatAccount, $vatPendingAccount, $vatPendingServicePlan);
		$vatAccruedLeft = self::getVatAccruedLeft($vatDeductedLines, $vatDeducted);

		foreach($ratios->getByVat() as $vatRate => $ratio) {

			foreach($ratio['splitByPayments'] as $ratioByPayment) {

				$ePayment = $ratioByPayment['payment'];

				// À l'import par règlement, ce qui n'a pas de règlement en face n'entre pas ; la pièce d'un
				// document à l'engagement n'a rien en face par construction, le tiers porte tout
				if(
					($ePayment->notEmpty() and $this->isCarriedElsewhere($ePayment)) or
					($this->forImport === TRUE and $isAccrual === FALSE and $ePayment->empty() and $ratioByPayment['wallet']->empty())
				) {
					continue;
				}

				// DateRglt : par défaut la date du cashflow rapproché, sinon paidAt (payé mais pas encore rapproché, ex Stripe), sinon vide (engagement).
				$linePaymentDate = $paymentDate ?? self::resolvePaymentDate($ePayment);
				$paymentName = self::getPaymentName($ePayment, $ratioByPayment['wallet']);

				foreach($ratioByPayment['splitByAccounts'] as $splitByAccount) {

					if($splitByAccount['amountExcludingVat'] === 0.0) {
						continue;
					}

					$account = (string)$splitByAccount['account'];
					$eAccount = $this->cAccount[$account] ?? new \account\Account();

					if($isDeposit) {
						$amount = $splitByAccount['amountExcludingVat'] + $splitByAccount['vat'];
					} else {
						$amount = $splitByAccount['amountExcludingVat'];
					}

					$fecDataItem = self::getFecLine(
						eAccount    : $eAccount,
						date        : $date,
						eCode       : $eJournalCode,
						ecritureLib : $splitByAccount['description'] ?? $description,
						document    : $document,
						documentDate: $documentDate,
						paymentDate: $linePaymentDate,
						amount      : $amount,
						type        : ($amount > 0) !== $isPurchaseDirection ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
						payment     : $paymentName,
						compAuxNum  : $compAuxNum,
						compAuxLib  : $compAuxLib,
						number      : ($this->forImport ? ++$number : $nextNumber),
						origin      : $origin,
						sortDate    : $date,
						elementId   : $elementId,
						vatRate     : $vatRate,
					);

					$lastNumber = self::mergeFecLineIntoItemData($items, $fecDataItem);

					if(empty($vatRate) === FALSE and $isVatDeferred === FALSE) {

						$eAccountVat = $this->getVatAccount($account, $eAccount, $vatAccount, $vatPendingAccount, $vatPendingServicePlan);

						// La part que la déclaration a déjà déduite solde le 44585, ou le 44586 que la constatation a crédité, et
						// non le compte de taxe : toute la ligne quand elle la couvre, sinon des lignes à part, sans lien, que la
						// déclaration du règlement ne lit pas
						$vatDeductedShare = $this->takeVatDeductedShare($vatDeductedLines, $ePayment, $eAccountVat, $splitByAccount['vat']);
						$vatDeductedParts = $this->getVatDeductedParts($vatDeductedShare, self::takeVatAccruedShare($vatAccruedLeft, $ePayment, $vatDeductedShare));
						$vatAmount = $splitByAccount['vat'];

						if($vatDeductedShare !== 0.0) {

							if($vatDeductedShare === round($vatAmount, 2)) {
								[$eAccountVat, $vatAmount] = array_shift($vatDeductedParts);
							} else {
								$vatAmount = round($vatAmount - $vatDeductedShare, 2);
							}

						}

						$fecDataItemVat = self::getFecLine(
							eAccount    : $eAccountVat,
							date        : $date,
							eCode       : $eJournalCode,
							ecritureLib : $description,
							document    : $document,
							documentDate: $documentDate,
							paymentDate: $linePaymentDate,
							amount      : $vatAmount,
							type        : ($splitByAccount['vat'] > 0) !== $isPurchaseDirection ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
							payment     : $paymentName,
							compAuxNum  : $compAuxNum,
							compAuxLib  : $compAuxLib,
							number      : $this->forImport ? ++$number : $nextNumber,
							origin      : $origin,
							sortDate    : $date,
							elementId   : $elementId,
							vatRate     : $vatRate,
						);

						if($this->forImport) {

							$fecDataItemVat[self::FEC_COLUMN_NUMBER] .= '-'.$lastNumber;
							$fecDataItemVat[self::FEC_COLUMN_OPERATION_NATURE] .= $lastNumber;

						}

						self::mergeFecLineIntoItemData($items, $fecDataItemVat);

						foreach($vatDeductedShare === 0.0 ? [] : $vatDeductedParts as [$eAccountDeducted, $amountDeducted]) {

							self::mergeFecLineIntoItemData($items, self::getFecLine(
								eAccount    : $eAccountDeducted,
								date        : $date,
								eCode       : $eJournalCode,
								ecritureLib : $description,
								document    : $document,
								documentDate: $documentDate,
								paymentDate: $linePaymentDate,
								amount      : $amountDeducted,
								type        : ($splitByAccount['vat'] > 0) !== $isPurchaseDirection ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
								payment     : $paymentName,
								compAuxNum  : $compAuxNum,
								compAuxLib  : $compAuxLib,
								number      : $this->forImport ? ++$number : $nextNumber,
								origin      : $origin,
								sortDate    : $date,
								elementId   : $elementId,
								vatRate     : $vatRate,
							));

						}

						// Acompte : on saisit une TVA à régulariser
						// isPurchase : IN = 44566 / OUT = 44571 pour un TVA d'acompte à 44587. Le sens est utilisé pour les e-factures d'achat
						if($isDeposit) {

							$eAccountVatRegulate = $this->cAccount[\account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS];

							$fecDataItemVatRegulate = self::getFecLine(
								eAccount    : $eAccountVatRegulate,
								date        : $date,
								eCode       : $eJournalCode,
								ecritureLib : $description,
								document    : $document,
								documentDate: $documentDate,
								paymentDate: $linePaymentDate,
								amount      : $splitByAccount['vat'],
								type        : ($splitByAccount['vat'] < 0) !== $isPurchaseDirection ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
								payment     : $paymentName,
								compAuxNum  : $compAuxNum,
								compAuxLib  : $compAuxLib,
								number      : $this->forImport ? ++$number : $nextNumber,
								origin      : $origin,
								sortDate    : $date,
								elementId   : $elementId,
								vatRate     : $vatRate,
							);

							self::mergeFecLineIntoItemData($items, $fecDataItemVatRegulate);

						}

					}

				}

			}
		}

		// Sommer par mode de règlement
		if($isCashReceipts === FALSE) {

			foreach($this->getCounterparts($ratios, $counterpart, $counterpartNumber, $isAccrual, $counterpartAsset, $counterpartAccountLabel) as $counterpartEntry) {

				$amount = $counterpartEntry['amount'];

				// DateRglt : par défaut la date du cashflow rapproché si elle existe, sinon vide (engagement).
				$linePaymentDate = $paymentDate ?? self::resolvePaymentDate($counterpartEntry['payment']);

				$fecDataItem = self::getFecLine(
					eAccount    : $counterpartEntry['eAccount'],
					date        : $date,
					eCode       : $eJournalCode,
					ecritureLib : $counterpartEntry['description'] ?? $description,
					document    : $document,
					documentDate: $documentDate,
					paymentDate : $linePaymentDate,
					amount      : $amount,
					type        : ($amount > 0) !== $isPurchaseDirection ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
					payment     : self::getPaymentName($counterpartEntry['payment'], $counterpartEntry['wallet']),
					compAuxNum  : $compAuxNum,
					compAuxLib  : $compAuxLib,
					number      : $this->forImport ? ++$number : $nextNumber,
					isSummed    : FALSE,
					origin      : $origin,
					sortDate    : $date,
					elementId   : $elementId,
					vatRate     : 0,
				);

				self::mergeFecLineIntoItemData($items, $fecDataItem);

			}

		}

		return $items;
	}

	/**
	 * Le règlement d'une vente à un client déclaré en autoconsommation
	 * (`financialYear\ClosingSelfConsumptionLib::isDeclared()`) : la valeur de la vente entre au relevé du
	 * point de clôture, qui débite la contrepartie et crédite le 73. L'argent versé crédite donc la même
	 * contrepartie, le 108 ou le compte courant de l'associé, et aucun produit ni aucune TVA : la vente n'est
	 * pas un chiffre d'affaires. Sans contrepartie, aucune ligne, et la cause rendue dit ce qui manque.
	 *
	 * @return array Les lignes, puis la cause de `financialYear\SelfConsumptionLib::getCounterpartMissing()` ou NULL
	 */
	protected function generateSelfConsumptionPaymentData(
		\payment\Payment $ePayment,
		\selling\Sale $eSale,
		string $date,
		\journal\JournalCode $eJournalCode,
		string $document,
		string $description,
		?string $counterpart,
		string $origin,
		int $elementId,
		?int $nextNumber = NULL,
	): array {

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($date, $this->getFinancialYears());
		$missing = \financialYear\SelfConsumptionLib::getCounterpartMissing($eFinancialYear, $eSale['customer'], $this->cAccount);

		if($missing !== NULL) {
			return [[], $missing];
		}

		$amount = $ePayment['amountIncludingVat'];
		$paymentDate = self::resolvePaymentDate($ePayment);
		$compAuxLib = $eSale['customer']['name'] ?? '';
		$number = 0;
		$items = [];

		self::mergeFecLineIntoItemData($items, self::getFecLine(
			eAccount    : \financialYear\SelfConsumptionLib::getCounterpart($eFinancialYear, $eSale['customer'], $this->cAccount),
			date        : $date,
			eCode       : $eJournalCode,
			ecritureLib : $description,
			document    : $document,
			documentDate: $date,
			paymentDate : $paymentDate,
			amount      : $amount,
			type        : ($amount > 0) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
			payment     : $ePayment['methodName'],
			compAuxNum  : '',
			compAuxLib  : $compAuxLib,
			number      : $this->forImport ? ++$number : $nextNumber,
			origin      : $origin,
			sortDate    : $date,
			elementId   : $elementId,
			vatRate     : 0,
		));

		// La trésorerie suit la règle de generateFecData() : au livre des recettes, le mouvement rapproché tient lieu de ligne
		if($eFinancialYear->isCashReceipts() === FALSE) {

			$counterpartEntry = $this->getPaymentCounterpart($ePayment, $this->getThirdAccount($counterpart ?? (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS, NULL));

			self::mergeFecLineIntoItemData($items, self::getFecLine(
				eAccount    : $counterpartEntry['eAccount'],
				date        : $date,
				eCode       : $eJournalCode,
				ecritureLib : $counterpartEntry['description'] ?? $description,
				document    : $document,
				documentDate: $date,
				paymentDate : $paymentDate,
				amount      : $amount,
				type        : ($amount > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
				payment     : $ePayment['methodName'],
				compAuxNum  : '',
				compAuxLib  : $compAuxLib,
				number      : $this->forImport ? ++$number : $nextNumber,
				isSummed    : FALSE,
				origin      : $origin,
				sortDate    : $date,
				elementId   : $elementId,
				vatRate     : 0,
			));

		}

		return [$items, NULL];

	}

	private function isAfterPeriod(\payment\Payment $ePayment): bool {

		if($this->search->get('to') === NULL) {
			return FALSE;
		}

		return ($ePayment['paidAt'] === NULL or $ePayment['paidAt'] > $this->search->get('to'));

	}

	protected function isCarriedElsewhere(\payment\Payment $ePayment): bool {

		return (
			($ePayment['cash']->notEmpty() and $this->withCashPayments === FALSE) or
			in_array($ePayment['id'], $this->paymentsExcluded, TRUE)
		);

	}

	private function getCounterparts(RatioLib $ratios, ?string $counterpart, ?string $counterpartNumber, bool $isAccrual = FALSE, ?string $counterpartAsset = NULL, ?string $counterpartAccountLabel = NULL): array {

		$eAccountWaiting = $this->getThirdAccount($counterpart ?? (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS, $counterpartAccountLabel);
		$eAccountAsset = ($counterpartAsset !== NULL) ? clone $this->cAccount->offsetGet($counterpartAsset) : new \account\Account();

		if($counterpartAccountLabel === NULL and $this->forImport === FALSE) {
			$eAccountWaiting['class'] = \account\AccountLabelLib::pad($eAccountWaiting['class'].$counterpartNumber);
		}

		if($this->forImport === FALSE and $eAccountAsset->notEmpty()) {
			$eAccountAsset['class'] = \account\AccountLabelLib::pad($eAccountAsset['class'].$counterpartNumber);
		}

		$counterparts = [];

		foreach($ratios->getByVat() as $ratio) {

			foreach($ratio['splitByPayments'] as $ratioByPayment) {

				$ePayment = $ratioByPayment['payment'];
				$eWallet = $ratioByPayment['wallet'];
				$amount = $ratioByPayment['amountIncludingVat'];

				if($ePayment->notEmpty() and $this->isCarriedElsewhere($ePayment)) {
					continue;
				}

				if($ePayment->notEmpty() and $ePayment['status'] === \payment\Payment::PAID) {

					$counterparts[$ePayment['id']] ??= $this->getPaymentCounterpart($ePayment, $eAccountWaiting);

				} else if($eWallet->notEmpty()) {

					$accountNumber = match($eWallet['source']) {
						\payment\Wallet::IN_GIFT_VOUCHER => \structure\Structure::getConnected()->conf(\selling\Configuration::class)['walletGiftVoucherAccountNumber'],
						\payment\Wallet::IN_MANUAL, \payment\Wallet::OUT_MANUAL => $eWallet['accountNumber'],
						\payment\Wallet::IN_PAYMENT, \payment\Wallet::OUT_PAYMENT => $eWallet['cashflow']['account']['accountNumber'] ?? '',
						default => throw new \UnsupportedException(),
					};

					$counterparts['wallet'] ??= self::makeCounterpart($this->cAccount[$accountNumber ?? ''] ?? new \account\Account(), $ePayment, $eWallet);
					$counterparts['wallet']['amount'] += $amount;

				} else if($amount !== 0.0 and ($this->forImport === FALSE or $isAccrual or $ePayment->notEmpty())) { // Compta d'engagement, pas de contrepartie payée

					$key = $ePayment->empty() ? 'unpaid' : 'unpaid-'.$ePayment['id'];

					$amountAsset = $eAccountAsset->notEmpty() ? self::getAssetAmount($ratioByPayment) : 0.0;
					$amountWaiting = round($amount - $amountAsset, 2);

					if($amountAsset !== 0.0) {
						$counterparts[$key.'-asset'] ??= self::makeCounterpart($eAccountAsset, $ePayment, $eWallet);
						$counterparts[$key.'-asset']['amount'] += $amountAsset;
					}

					if($amountWaiting !== 0.0) {
						$counterparts[$key] ??= self::makeCounterpart($eAccountWaiting, $ePayment, $eWallet);
						$counterparts[$key]['amount'] += $amountWaiting;
					}

				}

			}
		}

		return $counterparts;

	}

	/**
	 * L'engagement s'écrit derrière FinancialYear::isAccrualEnabled(), seul point de branchement (bout 9
	 * de l'étude) : la pièce du document à sa date, portée par le tiers, et la pièce de règlement à la
	 * date du mouvement bancaire, qui solde le tiers et fait passer la TVA de l'attente au collecté.
	 */
	protected static function isAccrual(\financialYear\FinancialYear $eFinancialYear): bool {

		return ($eFinancialYear->notEmpty() and $eFinancialYear->isAccrualEnabled());

	}

	/**
	 * Un marché est une vente au comptant, groupé comme vente de caisse : il ne passe jamais par un compte
	 * de tiers, quelle que soit la tenue. Son produit entre avec son encaissement, par la banque, le
	 * cahier ou la cagnotte, et rien ne le constate en créance à la clôture.
	 */
	public static function isSpotSale(\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument): bool {

		return ($eDocument instanceof \selling\Sale and ($eDocument->isMarket() or $eDocument->isMarketSale()));

	}

	/**
	 * Un acompte s'écrit en avance, au 4191 reçu ou au 409 versé, avec sa TVA à régulariser au 44587, et sa finale
	 * solde les deux (generateInvoicingDepositTakeover()). Au livre des recettes, OTF écrit tout achat sur le compte
	 * d'achats à son paiement (getAccountFromItem() de RatioTransactionLib), et l'acompte d'un achat en est un
	 * (décidé le 2026-12-07) : il prend alors la ventilation d'un achat ordinaire, et sa finale n'a rien à reprendre.
	 */
	public static function isDepositAdvance(string $profile, bool $isPurchase, bool $isCashReceipts): bool {

		if($profile !== \selling\Invoice::DEPOSIT) {
			return FALSE;
		}

		return ($isCashReceipts and $isPurchase) === FALSE;

	}

	/**
	 * Un document déjà importé à l'engagement porte son empreinte : ses règlements entrent en pièces de
	 * tiers. Sans empreinte, il reste sur le circuit d'aujourd'hui dès qu'un de ses règlements est passé
	 * en comptabilité sans lui (son produit y est entré avec le règlement, une pièce de tiers le
	 * doublerait) ou dès que le cahier de caisse l'a touché (D7 : la journée de caisse porte son produit
	 * contre la caisse, sans tiers). Le générateur et les sélections de l'import à l'engagement
	 * appliquent la même règle, l'un en PHP, les autres en SQL.
	 */
	public static function acceptAccrualDocument(\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument): bool {

		if(self::isSpotSale($eDocument)) {
			return FALSE;
		}

		$eDocument->expects(['accountingHash', 'cPayment']);

		if($eDocument['accountingHash'] !== NULL) {
			return TRUE;
		}

		if($eDocument instanceof \selling\Invoice and self::isAccruedInvoice($eDocument)) {
			return FALSE;
		}

		$cPaymentCarried = $eDocument['cPayment']->find(fn($ePayment) => $ePayment['accountingHash'] !== NULL or $ePayment['cash']->notEmpty());

		// Un acompte n'a porté ni produit ni charge : le document entre, et sa pièce le reprend (generateAdvanceTakeover())
		$advanceHashes = self::isDepositDocument($eDocument) ? [] : self::getAdvanceHashes(array_values(array_filter($cPaymentCarried->getColumn('accountingHash'))));

		return $cPaymentCarried
			->find(fn($ePayment) => in_array($ePayment['accountingHash'], $advanceHashes, TRUE) === FALSE)
			->empty();

	}

	/** Une facture d'acompte, de vente ou électronique : sa pièce porte déjà le 4191 ou le 409 (isDepositAdvance()). */
	public static function isDepositDocument(\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument): bool {

		return match($eDocument::class) {
			\selling\Invoice::class => ($eDocument['profile'] === \selling\Invoice::DEPOSIT),
			\invoicing\Invoicing::class => ($eDocument['profile'] === \invoicing\Invoicing::DEPOSIT),
			\selling\Sale::class => FALSE,
		};

	}

	/**
	 * Les numéros des documents dont la pièce au journal reprend un acompte écrit sous l'une des empreintes
	 * (generateAdvanceTakeover()) : la pièce d'acompte ne se défait pas avant la leur. Les règlements, les ventes et les
	 * factures vivent dans la base commune, la facture électronique dans celle de la structure : une requête par base.
	 *
	 * @param $lock Relu dans la transaction qui défait la pièce d'acompte : un import du document validé depuis la
	 * première lecture y écrit sa reprise, et le verrou fait attendre l'un ou l'autre
	 * @return list<string>
	 */
	public static function getAdvanceTakeoverDocuments(array $hashes, bool $lock = FALSE): array {

		$hashesAdvance = self::getAdvanceHashes(array_values(array_filter($hashes)));

		if($hashesAdvance === []) {
			return [];
		}

		$cPayment = \payment\Payment::model()
			->select(['source', 'invoice', 'sale', 'invoicing'])
			->whereStructure(\structure\Structure::getConnected())
			// Seul le règlement d'une vente, d'une facture ou d'une facture électronique se reprend par son document
			->whereSource('IN', [\payment\Payment::SALE, \payment\Payment::INVOICE, \payment\Payment::INVOICING])
			->whereAccountingHash('IN', $hashesAdvance)
			->getCollection();

		$ids = [
			\payment\Payment::SALE => [],
			\payment\Payment::INVOICE => [],
			\payment\Payment::INVOICING => [],
		];

		foreach($cPayment as $ePayment) {
			$ids[$ePayment['source']][] = $ePayment->getElement()['id'];
		}

		$documents = [];

		foreach($ids as $source => $documentIds) {

			if($documentIds === []) {
				continue;
			}

			[$mDocument, $property] = match($source) {
				\payment\Payment::SALE => [\selling\Sale::model(), 'document'],
				\payment\Payment::INVOICE => [\selling\Invoice::model(), 'number'],
				\payment\Payment::INVOICING => [\invoicing\Invoicing::model(), 'number'],
			};

			$mDocument
				->select([$property])
				->whereId('IN', $documentIds)
				->whereAccountingHash('!=', NULL);

			if($lock) {
				$mDocument->option('for-update');
			}

			foreach($mDocument->getColumn($property) as $number) {
				$documents[] = (string)$number;
			}

		}

		return array_values(array_unique($documents));

	}

	/**
	 * Parmi des empreintes de règlements, celles d'une pièce d'acompte (FecPaymentLib::isAdvancePayment()) : le 4191
	 * au crédit pour une vente, le 409 au débit pour un achat, dans un exercice à l'engagement. La reprise d'une finale
	 * porte les mêmes comptes dans l'autre sens, et un exercice en trésorerie écrit ainsi le règlement d'une facture
	 * d'acompte, que l'appelant écarte par son document (isDepositDocument()). Lues une fois par empreinte et par
	 * structure.
	 *
	 * @return list<string>
	 */
	public static function getAdvanceHashes(array $hashes): array {

		if($hashes === []) {
			return [];
		}

		$structure = \structure\Structure::getConnected()['id'];

		self::$advanceByStructure[$structure] ??= [];

		$hashesMissing = array_values(array_diff(array_unique($hashes), array_keys(self::$advanceByStructure[$structure])));

		if($hashesMissing !== []) {

			$financialYears = \financialYear\FinancialYearLib::getAll()
				->find(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear->isAccrualEnabled())
				->getIds();

			$hashesAdvance = ($financialYears === []) ? [] : \journal\Operation::model()
				->select(['hash'])
				->whereHash('IN', $hashesMissing)
				->whereFinancialYear('IN', $financialYears)
				->or(
					fn() => $this
						->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS.'%')
						->whereType(\journal\Operation::CREDIT),
					fn() => $this
						->whereAccountLabel('LIKE', \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS.'%')
						->whereType(\journal\Operation::DEBIT),
				)
				->getColumn('hash');

			foreach($hashesMissing as $hash) {
				self::$advanceByStructure[$structure][$hash] = in_array($hash, $hashesAdvance, TRUE);
			}

		}

		return array_values(array_filter(array_unique($hashes), fn(string $hash) => self::$advanceByStructure[$structure][$hash]));

	}

	/**
	 * Le document est entré à l'engagement par sa propre pièce de tiers : daté d'un exercice à
	 * l'engagement, avec une empreinte qui n'est celle d'aucun de ses règlements. Une empreinte que
	 * porte aussi l'un de ses règlements n'est pas celle d'une pièce de tiers du document, et rien ne
	 * solde un tiers que le document n'a pas débité. Les sélections de l'import (InvoiceLib::filterForAccrualImport()) écrivent la
	 * même règle en SQL. Les règlements ne sont demandés qu'à un document d'un exercice à l'engagement :
	 * hors de l'engagement, les sélections ne les portent pas.
	 */
	public static function isAccrualImported(\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument, \Collection $cFinancialYear = new \Collection()): bool {

		if(self::isSpotSale($eDocument)) {
			return FALSE;
		}

		$eDocument->expects(['accountingHash']);

		if(
			$eDocument['accountingHash'] === NULL
			or self::isAccrual(\financialYear\FinancialYearLib::getFinancialYearForDate(self::getDocumentDate($eDocument), $cFinancialYear)) === FALSE
		) {
			return FALSE;
		}

		$eDocument->expects(['cPayment']);

		return $eDocument['cPayment']
			->find(fn($ePayment) => $ePayment['accountingHash'] === $eDocument['accountingHash'])
			->empty();

	}

	/**
	 * Le document peut encore entrer à l'engagement : sans empreinte, daté d'un exercice à l'engagement
	 * qui accepte encore des écritures, et sans règlement passé sans lui (acceptAccrualDocument()).
	 * Ses règlements l'attendent (ImportLib::IGNORED_DOCUMENT_NOT_IMPORTED). Antérieur à tout exercice,
	 * ou daté d'un exercice clos ou tenu en trésorerie, il n'aura jamais de pièce de tiers : ses
	 * règlements entrent par la pièce de trésorerie, qui porte le produit avec eux (D18).
	 */
	public static function acceptAccrualImport(\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument, \Collection $cFinancialYear = new \Collection()): bool {

		$eDocument->expects(['accountingHash']);

		if($eDocument['accountingHash'] !== NULL) {
			return FALSE;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate(self::getDocumentDate($eDocument), $cFinancialYear);

		return (
			self::isAccrual($eFinancialYear)
			and $eFinancialYear->acceptAdd()
			and self::acceptAccrualDocument($eDocument)
		);

	}

	/**
	 * Le document a une créance ou une dette constatée à la clôture de son exercice (D19), et c'est elle
	 * que ses règlements soldent. Un exercice à l'engagement clos a constaté tout ce qu'il ne recevra
	 * plus. Un exercice tenu en trésorerie ne constate que les pièces que sa clôture a retenues, et elle
	 * en garde la trace (financialYear\Accrual) : une pièce décochée, ou datée d'un exercice clos avant
	 * que la trésorerie constate quoi que ce soit, n'a rien à solder, et son règlement porte le produit
	 * ou la charge comme en trésorerie.
	 */
	public static function isAccruedAtClosing(\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument, \Collection $cFinancialYear = new \Collection()): bool {

		if(self::isSpotSale($eDocument)) {
			return FALSE;
		}

		// Le rejet ou le refus annule la créance : il ne reste aucune constatation à solder, et le produit
		// entre avec le règlement qu'un rapprochement donne à la facture.
		if($eDocument instanceof \invoicing\Invoicing and $eDocument->isDead()) {
			return FALSE;
		}

		// Facturée après la clôture en trésorerie qui a constaté ses ventes, dans un exercice à
		// l'engagement, la facture n'a pas de pièce à elle : ses règlements soldent la constatation
		if($eDocument instanceof \selling\Invoice and self::isAccruedInvoice($eDocument, $cFinancialYear)) {
			return TRUE;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate(self::getDocumentDate($eDocument), $cFinancialYear);

		if($eFinancialYear->empty()) {
			return FALSE;
		}

		if(self::isAccrual($eFinancialYear)) {
			return ($eFinancialYear->acceptAdd() === FALSE);
		}

		return self::hasAccrualTrace($eDocument);

	}

	/**
	 * La TVA d'une pièce constatée à la clôture d'un exercice en trésorerie attend son règlement là où
	 * cette clôture l'a posée : en attente (44588, 44589) quand elle n'est exigible qu'au règlement, au
	 * compte à payer ou à établir (44586, 44587) quand elle l'était dès la facture
	 * (`ClosingAccrualLib::getVatLabels()`). Rend ce second compte pour une telle pièce, NULL sinon :
	 * entrée à l'engagement par sa pièce de tiers, ou constatée par un exercice à l'engagement, sa TVA
	 * due à la facture est déjà au collecté ou au déductible.
	 */
	public static function getVatAccruedAccount(\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument, bool $isPurchase, \Collection $cFinancialYear = new \Collection()): ?string {

		if(self::isAccrualImported($eDocument, $cFinancialYear)) {
			return NULL;
		}

		if($eDocument instanceof \selling\Invoice and self::isAccruedInvoice($eDocument, $cFinancialYear)) {
			return \account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate(self::getDocumentDate($eDocument), $cFinancialYear);

		if(
			$eFinancialYear->empty()
			or self::isAccrual($eFinancialYear)
			or self::isAccruedAtClosing($eDocument, $cFinancialYear) === FALSE
		) {
			return NULL;
		}

		return $isPurchase ? \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS : \account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS;

	}

	/**
	 * La TVA qu'un règlement à l'engagement d'une facture reçue bascule depuis son compte d'attente, quand l'écriture de
	 * clôture d'un exercice en trésorerie a constaté la facture (getVatAccruedAccount()), ligne de taxe par ligne de
	 * taxe, et la part de cette bascule qui solde le 44585 d'une déclaration au lieu d'aller au 44566 ou au 44562. Une
	 * déclaration déduit la taxe d'un bien avant le règlement (CGI, art. 271, I, 2 et 3 ; CGI, art. 269, 2, a), et la
	 * taxe ne se déduit qu'une fois :
	 *  - ce que la clôture a soldé au 44585 pour la facture n'est pas en attente et ne bascule pas ;
	 *  - ce qu'elle a laissé au 44586 ou au 44589 bascule ;
	 *  - quand la clôture n'a rien soldé au 44585, la déclaration ayant été déposée après elle, la part de la trace que
	 *    ce règlement solde (`\vat\DeclarationPurchaseLib::getDeducted()`) bascule vers le 44585 et non vers le 44566 :
	 *    le règlement solde le 44586 de la clôture contre le 44585 de la constatation, quel que soit l'ordre entre le
	 *    dépôt, l'ouverture et l'extourne ;
	 *  - la part de ce règlement que la constatation a créditée au 44586 (`\vat\DeclarationPurchaseLib::getAccrued()`)
	 *    ne bascule pas : la constatation a déjà soldé le 44586 de la clôture contre le 44566 ou le 44562.
	 * La part soldée à la clôture se prend sur le règlement dans la proportion où elle couvre la TVA constatée de la
	 * facture, d'abord sur les lignes dont la taxe était déductible dès la facture, puis sur celles en attente du
	 * règlement, dans l'ordre de la clôture (`financialYear\ClosingAccrualLib::getVatDeducted()`). Une facture jamais
	 * tracée bascule tout, comme avant.
	 *
	 * Les montants sont rendus positifs, la ligne garde le signe de sa taxe : un avoir, qu'il porte des montants
	 * négatifs ou positifs, se lit dans le sens de sa pièce comme sa trace.
	 *
	 * Un règlement déjà au journal dont la pièce ne porte pas le 44585 a basculé avant le dépôt : la constatation n'a pas
	 * repris sa part (`\vat\DeclarationPurchaseLib::writeFinding()`), et l'export rend la pièce que le journal porte.
	 *
	 * La clôture et les parts se lisent une fois par facture : un export en règle plusieurs à la fois.
	 *
	 * @param ?string $accountingHash L'empreinte de la pièce du règlement au journal, NULL avant son import
	 * @param array<string|int, array{vat: float, waiting: string}> $lines La taxe de chaque ligne et son compte d'attente
	 * @return array<string|int, array{waiting: float, deducted: float}> Ce qui bascule depuis l'attente, et la part qui en va au 44585
	 */
	protected function getVatAccruedLines(\invoicing\Invoicing $eInvoicing, \payment\Payment $ePayment, ?string $accountingHash, bool $isPurchase, ?string $vatAccruedAccount, array $lines): array {

		$result = array_map(fn(array $line) => ['waiting' => abs($line['vat']), 'deducted' => 0.0], $lines);

		if(
			$isPurchase === FALSE or
			$vatAccruedAccount === NULL or
			$eInvoicing->empty()
		) {
			return $result;
		}

		$closing = $this->vatAccruedClosing[$eInvoicing['id']] ??= \financialYear\AccrualLib::getVatClosing($eInvoicing);

		// Les lignes déductibles dès la facture d'abord, celles en attente du règlement ensuite
		$keys = array_keys($lines);
		usort($keys, fn(string|int $a, string|int $b) => ($lines[$a]['waiting'] !== $vatAccruedAccount) <=> ($lines[$b]['waiting'] !== $vatAccruedAccount));

		if($closing['deducted'] > 0.0) {

			$total = array_sum(array_column($result, 'waiting'));
			$covered = ($closing['vat'] > 0.0) ? round(min(1.0, $closing['deducted'] / $closing['vat']) * $total, 2) : 0.0;

			foreach($keys as $key) {

				$part = round(min($result[$key]['waiting'], $covered), 2);

				$result[$key]['waiting'] = round($result[$key]['waiting'] - $part, 2);
				$covered = round($covered - $part, 2);

			}

		}

		$share = $this->getVatAccruedShare($eInvoicing, $ePayment);
		$accrued = $share['accrued'] ?? 0.0;

		// La part que la constatation a créditée au 44586 ne quitte pas l'attente : elle est déjà au compte déductible
		foreach($keys as $key) {

			$part = round(min($result[$key]['waiting'], $accrued), 2);

			$result[$key]['waiting'] = round($result[$key]['waiting'] - $part, 2);
			$accrued = round($accrued - $part, 2);

		}

		if($closing['deducted'] > 0.0) {
			return $result;
		}

		if(
			$share === NULL or
			($accountingHash !== NULL and \vat\DeclarationPurchaseLib::isRerouted($accountingHash) === FALSE and $share['accrued'] === 0.0)
		) {
			return $result;
		}

		$deducted = round($share['vat'] + $share['vatAsset'] - $share['accrued'], 2);

		foreach($keys as $key) {

			$part = round(max(0.0, min($result[$key]['waiting'], $deducted)), 2);

			$result[$key]['deducted'] = $part;
			$deducted = round($deducted - $part, 2);

		}

		return $result;

	}

	/**
	 * La part déduite que le règlement solde (`\vat\DeclarationPurchaseLib::getDeducted()`), et sous `accrued` celle
	 * qu'il en débite au 44586 (`\vat\DeclarationPurchaseLib::getAccrued()`). NULL pour un règlement sans part.
	 *
	 * @return array{vat: float, vatAsset: float, accrued: float}|null
	 */
	private function getVatAccruedShare(\invoicing\Invoicing $eInvoicing, \payment\Payment $ePayment): ?array {

		if($ePayment->empty()) {
			return NULL;
		}

		$this->hasDeclarationPurchase ??= \vat\DeclarationPurchase::model()->exists();

		if($this->hasDeclarationPurchase === FALSE) {
			return NULL;
		}

		$this->loadVatDeducted($eInvoicing);

		$share = $this->deductedByInvoicing[$eInvoicing['id']][$ePayment['id']] ?? NULL;

		if($share === NULL) {
			return NULL;
		}

		return $share + ['accrued' => $this->accruedByInvoicing[$eInvoicing['id']][$ePayment['id']] ?? 0.0];

	}

	private static function hasAccrualTrace(\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument): bool {

		$cAccrual = match($eDocument::class) {
			\invoicing\Invoicing::class => \financialYear\AccrualLib::getByInvoicing([$eDocument['id']]),
			\selling\Invoice::class => \financialYear\AccrualLib::getByInvoice([$eDocument['id']]),
			\selling\Sale::class => \financialYear\AccrualLib::getBySale([$eDocument['id']]),
		};

		return $cAccrual->notEmpty();

	}

	/**
	 * Les traces des ventes d'une facture dont la constatation à la clôture d'un exercice en trésorerie
	 * court encore, indexées par vente puis par trace : livrées avant cette clôture, facturées après dans
	 * un exercice à l'engagement. Leur produit est entré avec la constatation, que le compte du client
	 * porte encore en à-nouveau, l'ouverture n'extournant de la trésorerie vers l'engagement que les
	 * saisies à la main (OpeningLib::isReversing()). Vers la trésorerie, l'ouverture l'a extournée et la
	 * facture vit comme les autres (getAccruedFinancialYear()).
	 */
	public static function getAccruedSales(\selling\Invoice $eInvoice, \Collection $cFinancialYear = new \Collection()): \Collection {

		$eInvoice->expects(['date', 'sales']);

		$eFinancialYearAccrued = self::getAccruedFinancialYear($eInvoice['date'], $cFinancialYear);

		if($eFinancialYearAccrued->empty()) {
			return new \Collection();
		}

		$ccAccrual = new \Collection();

		foreach(self::getAccrualBySale($eInvoice['sales']) as $sale => $cAccrual) {

			$cAccrualYear = $cAccrual->find(fn(\financialYear\Accrual $eAccrual) => $eAccrual['financialYear']->is($eFinancialYearAccrued));

			if($cAccrualYear->notEmpty()) {
				$ccAccrual[$sale] = $cAccrualYear;
			}

		}

		return $ccAccrual;

	}

	/**
	 * L'exercice en trésorerie dont la clôture a constaté ce que le compte d'un client porte encore à
	 * cette date : le dernier avant elle, quand tous ceux qui le suivent jusqu'à elle sont à
	 * l'engagement. Vide sinon.
	 */
	private static function getAccruedFinancialYear(string $date, \Collection $cFinancialYear): \financialYear\FinancialYear {

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($date, $cFinancialYear);

		if(self::isAccrual($eFinancialYear) === FALSE) {
			return new \financialYear\FinancialYear();
		}

		do {
			$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate(date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day')), $cFinancialYear);
		} while(self::isAccrual($eFinancialYear));

		if($eFinancialYear->empty() or $eFinancialYear->isCashAccounting() === FALSE) {
			return new \financialYear\FinancialYear();
		}

		return $eFinancialYear;

	}

	/**
	 * Lit en une requête les traces des ventes de ces factures, que getAccruedSales() trouvera ensuite
	 * sans requête : seules celles d'une date que suit une constatation (getAccruedFinancialYear()).
	 */
	public static function loadAccruedSales(\Collection $cInvoice, \Collection $cFinancialYear = new \Collection()): void {

		$sales = [];

		foreach($cInvoice as $eInvoice) {

			if(self::getAccruedFinancialYear($eInvoice['date'], $cFinancialYear)->notEmpty()) {
				$sales = array_merge($sales, $eInvoice['sales']);
			}

		}

		self::getAccrualBySale($sales);

	}

	private static function getAccrualBySale(array $sales): \Collection {

		$structure = \structure\Structure::getConnected()['id'];

		self::$ccAccrualBySaleByStructure[$structure] ??= [];

		$salesMissing = array_values(array_diff($sales, array_keys(self::$ccAccrualBySaleByStructure[$structure])));

		if($salesMissing !== []) {

			$ccAccrualMissing = \financialYear\AccrualLib::getBySale($salesMissing);

			foreach($salesMissing as $sale) {
				self::$ccAccrualBySaleByStructure[$structure][$sale] = $ccAccrualMissing->offsetExists($sale) ? $ccAccrualMissing[$sale] : new \Collection();
			}

		}

		$ccAccrual = new \Collection();

		foreach($sales as $sale) {
			$ccAccrual[$sale] = self::$ccAccrualBySaleByStructure[$structure][$sale];
		}

		return $ccAccrual;

	}

	/**
	 * Toutes les ventes de la facture qui portent un montant sont constatées (getAccruedSales()). La
	 * clôture ne constate jamais une vente à zéro, qui ne doit donc pas faire passer la facture pour
	 * mixte.
	 */
	protected static function isFullyAccrued(\selling\Invoice $eInvoice, \Collection $ccAccrual): bool {

		if($ccAccrual->empty()) {
			return FALSE;
		}

		$salesRemaining = array_values(array_diff($eInvoice['sales'], $ccAccrual->getKeys()));

		if($salesRemaining === []) {
			return TRUE;
		}

		return \selling\Sale::model()
			->whereId('IN', $salesRemaining)
			->wherePriceExcludingVat('!=', 0.0)
			->count() === 0;

	}

	/**
	 * Toutes les ventes de la facture ont été constatées (isFullyAccrued()), et sa pièce n'aurait rien à
	 * porter : ni produit, déjà entré avec la constatation, ni TVA à faire passer au collecté, qui attend
	 * le règlement (44588) quand elle n'est exigible qu'à lui. Elle n'entre pas à l'engagement, et ses
	 * règlements soldent la constatation comme ceux d'une facture constatée. Exigible aux débits, sa TVA
	 * attend au compte à établir (44587) : la facture entre, sa pièce la fait passer au collecté
	 * (FecInvoiceLib::generateAccruedVatLines()).
	 */
	public static function isAccruedInvoice(\selling\Invoice $eInvoice, \Collection $cFinancialYear = new \Collection()): bool {

		$ccAccrual = self::getAccruedSales($eInvoice, $cFinancialYear);

		if(self::isFullyAccrued($eInvoice, $ccAccrual) === FALSE) {
			return FALSE;
		}

		return (
			self::getSaleVatPendingAccount($eInvoice) !== NULL
			or self::getAccruedVat($ccAccrual) === 0.0
		);

	}

	/** La TVA que la clôture a constatée pour ces ventes, signée comme leurs pièces. */
	protected static function getAccruedVat(\Collection $ccAccrual): float {

		$vat = 0.0;

		foreach($ccAccrual as $cAccrual) {
			$vat += $cAccrual->sum('vat');
		}

		return round($vat, 2);

	}

	/**
	 * Le compte où attend, au règlement, la TVA d'un compte de la pièce : l'attente du règlement quand
	 * elle s'applique à ce compte (isVatPendingOnAccount()), sinon celui de la constatation à la clôture
	 * d'un exercice en trésorerie (getVatAccruedAccount()), NULL quand rien n'attend.
	 */
	public static function getVatWaitingAccount(?string $vatPendingAccount, ?string $vatPendingServicePlan, ?string $vatAccruedAccount, string $account): ?string {

		if(self::isVatPendingOnAccount($vatPendingAccount, $vatPendingServicePlan, $account)) {
			return $vatPendingAccount;
		}

		return $vatAccruedAccount;

	}

	/**
	 * Un règlement daté dans un exercice donné solde une pièce de tiers, et s'écrit caisse ou banque
	 * contre tiers plutôt que contre le produit : le document est entré à l'engagement, quelle que soit
	 * la tenue de l'exercice où l'argent arrive (D19) ; ou l'exercice est à l'engagement et le document
	 * a été constaté à la clôture du sien (isAccruedAtClosing()). Un document antérieur à tout exercice
	 * n'a pas de pièce à solder (D18) : son règlement porte le produit avec lui.
	 */
	public static function acceptSettlement(\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument, \financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYear = new \Collection()): bool {

		if(self::isAccrualImported($eDocument, $cFinancialYear)) {
			return TRUE;
		}

		return (self::isAccrual($eFinancialYear) and self::isAccruedAtClosing($eDocument, $cFinancialYear));

	}

	/**
	 * La date avant laquelle plus aucun document ne peut entrer à l'engagement : le premier jour du plus
	 * ancien exercice à l'engagement qui accepte encore des écritures, NULL s'il n'y en a pas. C'est
	 * acceptAccrualImport() pour une sélection SQL, qui ne connaît que la date du document.
	 */
	public static function getAccrualImportStart(\Collection $cFinancialYear): ?string {

		$start = NULL;

		foreach($cFinancialYear as $eFinancialYear) {

			if(
				self::isAccrual($eFinancialYear)
				and $eFinancialYear->acceptAdd()
				and ($start === NULL or $eFinancialYear['startDate'] < $start)
			) {
				$start = $eFinancialYear['startDate'];
			}

		}

		return $start;

	}

	/** Les exercices de la structure, lus une fois par générateur : chaque ligne y cherche celui de sa date. */
	protected function getFinancialYears(): \Collection {

		return $this->cFinancialYear ??= \financialYear\FinancialYearLib::getAll();

	}

	/** L'historique de l'exigibilité de la TVA, lu une fois par générateur : chaque pièce de vente le consulte. */
	protected function getVatChargeabilityHistory(): \Collection {

		return $this->cConfigurationHistoryVatChargeability ??= \structure\ConfigurationHistoryLib::getByField(\structure\Structure::getConnected(), 'vatChargeability');

	}

	public static function getDocumentDate(\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument): string {

		return ($eDocument instanceof \selling\Sale) ? $eDocument['deliveredAt'] : $eDocument['date'];

	}

	/**
	 * Le compte propre que la fiche du tiers donne à une facture électronique, à la place du 401 ou du
	 * 411 collectif. La pièce de la facture le lit ; celle de son règlement regarde d'abord le journal
	 * (getImportedAccountLabel()) : le lettrage regroupe par compte, il ne rapprocherait pas un 401
	 * d'un 401OVHCL.
	 */
	public static function getThirdPartyAccountLabel(\invoicing\Invoicing $eInvoicing): ?string {

		$eThirdParty = \invoicing\InvoicingUi::getThirdPartyCounterpart($eInvoicing);

		if($eThirdParty->empty()) {
			return NULL;
		}

		return $eInvoicing->isBuyer() ? $eThirdParty['supplierAccountNumber'] : $eThirdParty['customerAccountNumber'];

	}

	/**
	 * Le compte propre que la fiche du tiers donne à un client, à la place du 411 collectif d'une vente
	 * ou d'une facture à l'engagement. La pièce du document le lit ; celles de ses règlements regardent
	 * d'abord le journal (getImportedAccountLabel()).
	 */
	protected function getCustomerAccountLabel(\selling\Customer $eCustomer): ?string {

		if($eCustomer->empty()) {
			return NULL;
		}

		$this->customerAccountLabels ??= self::getCustomerAccountLabels();

		return $this->customerAccountLabels[$eCustomer['id']] ?? NULL;

	}

	/**
	 * Le compte d'une ligne de tiers : le collectif, ou le compte propre du tiers quand il en a un, qui
	 * prend alors le nom du tiers en libellé, comme au FEC de la comptabilité
	 * (financialYear\FecLib::getThirdPartyAccountNames()). Un numéro qu'aucune fiche ne porte garde le
	 * libellé de son collectif.
	 */
	protected function getThirdAccount(string $class, ?string $accountLabel): \account\Account|\company\GenericAccount {

		$eAccount = clone $this->cAccount->offsetGet($class);

		if($accountLabel !== NULL) {

			$this->thirdPartyNames ??= \thirdParty\ThirdPartyLib::getNamesByAccountNumber();

			$eAccount['class'] = $accountLabel;
			$eAccount['description'] = $this->thirdPartyNames[$accountLabel] ?? $eAccount['description'];

		}

		return $eAccount;

	}

	/**
	 * Le compte de tiers que la pièce d'un document porte au journal, que son règlement solde à
	 * l'import avant de regarder la fiche du tiers : elle a pu changer depuis, et le lettrage rapproche
	 * par compte. NULL sans pièce au journal (document constaté à la clôture de son exercice), et à
	 * l'export, qui récrit la pièce du document avec celles de ses règlements : la fiche du tiers y
	 * donne le compte des deux.
	 */
	protected function getImportedAccountLabel(?string $documentHash, string $class): ?string {

		if($this->forImport === FALSE or $documentHash === NULL) {
			return NULL;
		}

		return \journal\Operation::model()
			->whereHash($documentHash)
			->whereAccountLabel('LIKE', $class.'%')
			->getValue('accountLabel');

	}

	/**
	 * Le client vit dans la base commune et son tiers dans celle de la structure : deux requêtes, lues
	 * depuis les tiers qui portent un compte, moins nombreux que les clients.
	 */
	public static function getCustomerAccountLabels(): array {

		$cThirdParty = \thirdParty\ThirdParty::model()
			->select(['id', 'customerAccountNumber'])
			->whereCustomerAccountNumber('!=', NULL)
			->getCollection(index: 'id');

		if($cThirdParty->empty()) {
			return [];
		}

		$cCustomer = \selling\Customer::model()
			->select(['id', 'thirdParty'])
			->whereStructure(\structure\Structure::getConnected())
			->whereThirdParty('IN', $cThirdParty)
			->getCollection();

		$accountLabels = [];

		foreach($cCustomer as $eCustomer) {
			$accountLabels[$eCustomer['id']] = $cThirdParty[$eCustomer['thirdParty']['id']]['customerAccountNumber'];
		}

		return $accountLabels;

	}

	/**
	 * Le compte de TVA d'une vente à l'engagement : en attente si la TVA est exigible à l'encaissement
	 * (D2 : une seule exigibilité pour toute la structure), sinon NULL et la TVA est due dès la facture.
	 * Un achat ne suit pas l'exigibilité de la structure mais celle de son émetteur (getPurchaseVatPending()).
	 *
	 * L'exigibilité se lit à la date du document de vente, y compris pour la pièce d'un règlement, qui
	 * passe le document qu'elle règle : elle solde le compte que la pièce du document a crédité, et
	 * lue à sa propre date, un changement d'exigibilité entre les deux lui ferait solder un compte que
	 * rien n'a crédité. La pièce et ses règlements lisent ainsi la même date par construction.
	 */
	public static function getSaleVatPendingAccount(\selling\Invoice|\invoicing\Invoicing|\selling\Sale $eDocument, ?\Collection $cConfigurationHistory = NULL): ?string {

		$vatChargeability = \structure\ConfigurationLib::getVatChargeabilityByDate(\structure\Structure::getConnected(), self::getDocumentDate($eDocument), $cConfigurationHistory);

		if($vatChargeability !== \structure\Configuration::CASH) {
			return NULL;
		}

		return \account\AccountSetting::VAT_SELL_PENDING_CLASS;

	}

	/**
	 * La TVA déductible d'une facture électronique reçue à l'engagement (D15) suit l'exigibilité de son
	 * émetteur, et non celle de la structure : elle attend son paiement quand la facture le dit (BT-8),
	 * est déductible dès la facture quand elle dit l'inverse, et sans mention suit la nature du compte,
	 * une prestation attendant son paiement quand un bien ou une immobilisation se déduit à la facture.
	 *
	 * Rend le compte d'attente, ou NULL si rien n'attend, puis le plan comptable qui désigne les
	 * prestations quand elles seules attendent. La pièce du document et celle du règlement le lisent
	 * toutes les deux, avec l'exercice de la facture, pour décider de la même façon.
	 *
	 * La TVA d'une facture d'acompte attend son paiement, quels que soient la nature annoncée et le code : pour un bien,
	 * la taxe d'un acompte est exigible à son encaissement, à concurrence du montant encaissé (CGI, art. 269, 2, a), et
	 * pour une prestation aussi, sauf option du fournisseur pour les débits (CGI, art. 269, 2, c). Le droit à déduction
	 * naît à cette exigibilité (CGI, art. 271, I, 2). Sous l'option pour les débits, la taxe d'un acompte de prestation
	 * est exigible dès le débit : OTF attend tout de même son paiement, ce qui retarde la déduction sans jamais l'avancer.
	 * Chaque règlement de l'acompte en bascule sa part au 44566. Ce qui attend encore quand la finale arrive suit la
	 * nature de la finale (getPurchaseDepositVatLeft()) : une prestation attend le règlement de la finale, un bien passe
	 * au 44566 à la date de la finale.
	 *
	 * Point qu'aucun texte ne tranche, par ses deux bouts. Pour un bien, la taxe restée en attente est exigible chez
	 * le fournisseur à la livraison (CGI, art. 269, 2, a), qu'OTF ne connaît pas : la finale, qui doit suivre la
	 * livraison (CGI, art. 289, I, 3), en tient lieu, et le reliquat passe au 44566 à sa date. Une commande de biens
	 * livrée sans finale garde donc sa taxe au 44589, alors qu'elle est exigible depuis la livraison, jusqu'à la date
	 * de la finale.
	 */
	public static function getPurchaseVatPending(\invoicing\Invoicing $eInvoicing, \financialYear\FinancialYear $eFinancialYear): array {

		$eInvoicing->expects(['profile']);

		if($eInvoicing['profile'] === \invoicing\Invoicing::DEPOSIT) {
			return [\account\AccountSetting::VAT_BUY_PENDING_CLASS, NULL];
		}

		return match($eInvoicing->isVatDueOnPayment()) {
			TRUE => [\account\AccountSetting::VAT_BUY_PENDING_CLASS, NULL],
			FALSE => [NULL, NULL],
			NULL => [\account\AccountSetting::VAT_BUY_PENDING_CLASS, \vat\VatLib::getAccountingPlan($eFinancialYear)],
		};

	}

	/**
	 * Ce que les lignes d'immobilisation portent dans une part de la ventilation, TVA comprise : c'est
	 * ce que la facture doit au 404 des fournisseurs d'immobilisations et non au 401 (D12). Une facture
	 * qui mêle des immobilisations et des charges crédite donc les deux comptes, chacun pour sa part.
	 */
	protected static function getAssetAmount(array $ratioByPayment): float {

		$amount = 0.0;

		foreach($ratioByPayment['splitByAccounts'] as $splitByAccount) {

			if(\account\AccountLabelLib::isFromClass((string)$splitByAccount['account'], (string)\account\AccountSetting::ASSET_GENERAL_CLASS)) {
				$amount += $splitByAccount['amountExcludingVat'] + $splitByAccount['vat'];
			}

		}

		return round($amount, 2);

	}

	/**
	 * Ce qu'un règlement solde au 404 : la part de ses lignes d'immobilisation. La ventilation arrondit
	 * règlement par règlement, et la somme des parts peut s'écarter d'un centime de ce que la pièce de
	 * la facture a porté au 404. Le dernier règlement d'une facture couverte reçoit donc ce que cette
	 * pièce a porté, moins ce que les autres ont soldé : les deux comptes se lettrent au centime.
	 */
	private function getAssetSettled(\invoicing\Invoicing $eInvoicing, array $itemsDeposit, float $vatDeposit, RatioLib $ratios, \payment\Payment $ePayment): float {

		$assetSettled = 0.0;
		$assetSettledElsewhere = 0.0;
		$paid = 0.0;
		$paymentIdLast = NULL;

		foreach($ratios->getByVat() as $ratio) {

			foreach($ratio['splitByPayments'] as $paymentId => $ratioByPayment) {

				if($paymentId === $ePayment['id']) {
					$assetSettled += self::getAssetAmount($ratioByPayment);
				} else {
					$assetSettledElsewhere += self::getAssetAmount($ratioByPayment);
				}

				$paid += $ratioByPayment['amountIncludingVat'];
				$paymentIdLast = $paymentId;

			}

		}

		$assetSettled = round($assetSettled, 2);

		if($paymentIdLast !== $ePayment['id']) {
			return $assetSettled;
		}

		$ratiosDocument = new RatioTransactionLib(
			$eInvoicing,
			$this->cAccount,
			FALSE,
			cPayment: new \Collection(),
			itemsDeposit: $itemsDeposit,
			vatDeposit: $vatDeposit,
			isAccrual: TRUE,
		);

		$due = 0.0;
		$dueAsset = 0.0;

		foreach($ratiosDocument->getByVat() as $ratio) {

			foreach($ratio['splitByPayments'] as $ratioByPayment) {

				$due += $ratioByPayment['amountIncludingVat'];
				$dueAsset += self::getAssetAmount($ratioByPayment);

			}

		}

		if(round($paid, 2) !== round($due, 2)) {
			return $assetSettled;
		}

		return round($dueAsset - $assetSettledElsewhere, 2);

	}

	public static function isVatPendingOnAccount(?string $vatPendingAccount, ?string $vatPendingServicePlan, string $account): bool {

		if($vatPendingAccount === NULL) {
			return FALSE;
		}

		if($vatPendingServicePlan === NULL) {
			return TRUE;
		}

		return \account\AccountLabelLib::isService($account, $vatPendingServicePlan);

	}

	/**
	 * Les pièces de règlement d'un document à l'engagement, une par règlement rapproché (D8 : un
	 * règlement n'entre que rapproché, à la date du mouvement). Ce que le cahier de caisse porte n'a pas
	 * de pièce ici, et le filtre par mode s'applique comme sur les règlements des autres régimes. Chaque
	 * règlement reçoit son document : Payment::getAccountingGap() le lit pour juger l'écart (D9).
	 * Comme à l'import (ResumeLib::getMonthPayments()), un règlement sort le mois de sa date, ou avec
	 * son document s'il le précède : ceux d'après la période cherchée attendent la leur
	 * (generatePaymentsOfEarlierDocuments()). Avec un mode choisi, la pièce du document sort de
	 * l'export : ce sont alors les règlements qui portent le montant de l'écran.
	 */
	protected function generateAccrualPaymentsData(
		\selling\Sale|\selling\Invoice|\invoicing\Invoicing $eDocument,
		\Collection $cPayment,
		array $itemsDeposit,
		\payment\Method $eMethod,
		\journal\JournalCode $eJournalCode,
		string $document,
		string $documentDate,
		string $compAuxLib,
		string $counterpart,
		string $description,
		string $vatAccount,
		?string $vatPendingAccount,
		string $origin,
		?string $counterpartNumber,
		bool $isPurchase,
		bool $isReversed,
		int &$nextNumber,
		?string $vatPendingServicePlan = NULL,
		?string $counterpartAsset = NULL,
		?string $counterpartAccountLabel = NULL,
		float $vatDeposit = 0.0, // La TVA que les acomptes ont écrite sans avance (getInvoicingDepositVat()), qui accompagne $itemsDeposit
	): array {

		$items = [];

		// Un acompte au journal a sa pièce, que celle du document reprend (generateAdvanceTakeover())
		$advanceHashes = self::isDepositDocument($eDocument) ? [] : self::getAdvanceHashes(array_values(array_filter($cPayment->getColumn('accountingHash'))));

		// RatioTransactionLib trie la collection qu'il reçoit, et un tri pendant le parcours d'un
		// ArrayIterator l'interrompt sans erreur : la boucle parcourt une copie
		foreach(iterator_to_array($cPayment) as $ePayment) {

			if(
				in_array($ePayment['accountingHash'], $advanceHashes, TRUE) or
				$ePayment['status'] !== \payment\Payment::PAID or
				$ePayment['cashflow']->empty() or
				$ePayment['cash']->notEmpty() or
				in_array($ePayment['id'], $this->paymentsExcluded, TRUE) or
				($eMethod->notEmpty() and $ePayment['method']->notEmpty() and $ePayment['method']->is($eMethod) === FALSE) or
				$this->isAfterPeriod($ePayment)
			) {
				continue;
			}

			$ePayment->setElement($eDocument);

			$itemsPayment = $this->generateAccrualPaymentData(
				eDocument        : $eDocument,
				cPayment         : $cPayment,
				itemsDeposit     : $itemsDeposit,
				ePayment         : $ePayment,
				eJournalCode     : $eJournalCode,
				document         : $document,
				documentDate     : $documentDate,
				compAuxLib       : $compAuxLib,
				counterpart      : $counterpart,
				description      : $description,
				vatAccount       : $vatAccount,
				vatPendingAccount: $vatPendingAccount,
				origin           : $origin,
				counterpartNumber: $counterpartNumber,
				isPurchase       : $isPurchase,
				isReversed       : $isReversed,
				nextNumber       : $nextNumber,
				vatPendingServicePlan: $vatPendingServicePlan,
				counterpartAsset : $counterpartAsset,
				counterpartAccountLabel: $counterpartAccountLabel,
				isSummed         : $eMethod->notEmpty(),
				vatDeposit       : $vatDeposit,
			);

			if($itemsPayment !== []) {

				$this->appendCommissionLines(
					items       : $itemsPayment,
					ePayment    : $ePayment,
					isCashReceipts: FALSE,
					date        : self::resolvePaymentDate($ePayment),
					eJournalCode: \journal\JournalCodeLib::getBank(),
					description : $description,
					document    : $document,
					documentDate: $documentDate,
					paymentDate : self::resolvePaymentDate($ePayment),
					paymentName : self::getPaymentName($ePayment, new \payment\Wallet()),
					compAuxLib  : $compAuxLib,
					origin      : $origin,
				);

			}

			$items = array_merge($items, $itemsPayment);

			$nextNumber++;

		}

		return $items;

	}

	/**
	 * La pièce d'un règlement à l'engagement : la banque contre le tiers pour ce que le règlement solde,
	 * et pour chaque compte la TVA qui quitte l'attente pour son compte collecté ou déductible, ou, pour
	 * une pièce constatée à la clôture d'un exercice en trésorerie, le compte où cette clôture l'a posée
	 * (getVatWaitingAccount()). Un achat inverse chaque côté, un avoir aussi.
	 *
	 * Le tiers est crédité de ce que le règlement lui paie. Quand l'écart avec le dû est soldé en charge
	 * ou en produit (D9, Payment::getAccountingGap() : un règlement seul, sous le seuil de la structure),
	 * le tiers est crédité du dû entier et la pièce loge l'écart. Au-delà du seuil rien n'est soldé : le
	 * tiers porte la différence et reste ouvert, le lettrage attend. L'export et l'import passent ici
	 * tous les deux, pour écrire la même pièce.
	 *
	 * Un règlement rapproché entre au journal de banque, qui restitue les contreparties du 512 : les
	 * journaux de vente et d'achat ne portent que les factures. Le journal reçu ne sert qu'au règlement
	 * sans mouvement bancaire.
	 */
	protected function generateAccrualPaymentData(
		\selling\Sale|\selling\Invoice|\invoicing\Invoicing $eDocument,
		\Collection $cPayment,
		array $itemsDeposit,
		\payment\Payment $ePayment,
		\journal\JournalCode $eJournalCode,
		string $document,
		string $documentDate,
		string $compAuxLib,
		string $counterpart,
		string $description,
		string $vatAccount,
		?string $vatPendingAccount,
		string $origin,
		?string $counterpartNumber = NULL,
		bool $isPurchase = FALSE,
		bool $isReversed = FALSE,
		?int $nextNumber = NULL,
		?string $vatPendingServicePlan = NULL,
		?string $counterpartAsset = NULL,
		?string $counterpartAccountLabel = NULL,
		bool $isSummed = FALSE,
		?string $vatAccruedAccount = NULL,
		float $vatDeposit = 0.0, // La TVA que les acomptes ont écrite sans avance (getInvoicingDepositVat()), qui accompagne $itemsDeposit
	): array {

		$isPurchaseDirection = ($isPurchase !== $isReversed);
		$date = self::resolvePaymentDate($ePayment);
		$paymentName = self::getPaymentName($ePayment, new \payment\Wallet());
		$number = 0;
		$items = [];

		$gap = $ePayment->getAccountingGap();
		$gapOnCashflow = $ePayment->isAccountingGapOnCashflow();
		$isGapSettled = ($gap !== 0.0 and $gapOnCashflow === FALSE);

		$ratios = new RatioTransactionLib(
			$eDocument,
			$this->cAccount,
			FALSE,
			cPayment: $cPayment,
			itemsDeposit: $itemsDeposit,
			vatDeposit: $vatDeposit,
			settleRemainder: $isGapSettled,
		);

		$assetSettled = ($counterpartAsset !== NULL) ? $this->getAssetSettled($eDocument, $itemsDeposit, $vatDeposit, $ratios, $ePayment) : 0.0;

		$ratios->filter($ePayment, new \payment\Method());

		$splitByPayment = [];

		foreach($ratios->getByVat() as $vatRate => $ratio) {
			if(array_key_exists($ePayment['id'], $ratio['splitByPayments'])) {
				$splitByPayment[$vatRate] = $ratio['splitByPayments'][$ePayment['id']];
			}
		}

		$bank = $this->getPaymentCounterpart($ePayment, new \account\Account());

		if($ePayment['cashflow']->notEmpty()) {
			$eJournalCode = \journal\JournalCodeLib::getBank();
		}

		if($isGapSettled) {
			$third = round(array_sum(array_column($splitByPayment, 'amountIncludingVat')), 2);
		} else {
			$third = abs($bank['amount']);
		}

		if($third === 0.0) {
			return [];
		}

		$eAccountThird = $this->getThirdAccount($counterpart, $counterpartAccountLabel);

		if($counterpartAccountLabel === NULL and $this->forImport === FALSE) {
			$eAccountThird['class'] = \account\AccountLabelLib::pad($eAccountThird['class'].$counterpartNumber);
		}

		$typeBank = ($bank['amount'] > 0) !== $isPurchaseDirection ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;
		$typeThird = ($typeBank === \journal\Operation::DEBIT) ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;

		$lines = [
			[$bank['eAccount'], $bank['amount'], $typeBank, $bank['description'] ?? $description, FALSE],
		];

		// Le règlement solde au 404 la part de ses lignes d'immobilisation et au 401 le reste, ce qu'il
		// paie au-delà du dû compris. Une facture sans part au 401 garde tout au 404, l'excédent aussi.
		// Un avoir porte des montants négatifs : les parts se comparent dans le sens du règlement
		$direction = ($bank['amount'] < 0) ? -1 : 1;
		$sign = ($third < 0) ? -1 : 1;

		$sold = round($direction * array_sum(array_column($splitByPayment, 'amountIncludingVat')), 2);
		$thirdAsset = round($direction * $assetSettled, 2);

		if($thirdAsset !== 0.0 and $thirdAsset === $sold) {
			$thirdAsset = abs($third);
		}

		$thirdSupplier = round(abs($third) - $thirdAsset, 2);

		if($thirdSupplier !== 0.0) {
			$lines[] = [$eAccountThird, $sign * $thirdSupplier, ($thirdSupplier > 0) ? $typeThird : $typeBank, $description, $isSummed];
		}

		if($thirdAsset !== 0.0) {

			$eAccountThirdAsset = clone $this->cAccount->offsetGet($counterpartAsset);

			if($this->forImport === FALSE) {
				$eAccountThirdAsset['class'] = \account\AccountLabelLib::pad($eAccountThirdAsset['class'].$counterpartNumber);
			}

			$lines[] = [$eAccountThirdAsset, $sign * $thirdAsset, ($thirdAsset > 0) ? $typeThird : $typeBank, $description, $isSummed];

		}

		foreach($lines as [$eAccountLine, $amount, $type, $ecritureLib, $isSummedLine]) {

			self::mergeFecLineIntoItemData($items, self::getFecLine(
				eAccount    : $eAccountLine,
				date        : $date,
				eCode       : $eJournalCode,
				ecritureLib : $ecritureLib,
				document    : $document,
				documentDate: $documentDate,
				paymentDate : $date,
				amount      : $amount,
				type        : $type,
				payment     : $paymentName,
				compAuxNum  : '',
				compAuxLib  : $compAuxLib,
				number      : $this->forImport ? ++$number : $nextNumber,
				isSummed    : $isSummedLine,
				origin      : $origin,
				sortDate    : $date,
				elementId   : $ePayment['id'],
				vatRate     : 0,
			));

		}

		if($gap !== 0.0) {

			$gapLines = $this->generateGapLines(
				ePayment     : $ePayment,
				gap          : $gap,
				gapOnCashflow: $gapOnCashflow,
				date         : $date,
				eJournalCode : $eJournalCode,
				description  : $description,
				document     : $document,
				documentDate : $documentDate,
				paymentDate  : $date,
				paymentName  : $paymentName,
				compAuxLib   : $compAuxLib,
				origin       : $origin,
			);

			foreach($gapLines as $gapLine) {
				$gapLine[self::FEC_COLUMN_NUMBER] = $this->forImport ? ++$number : $nextNumber;
				self::mergeFecLineIntoItemData($items, $gapLine);
			}

		}

		if($isPurchase and $eDocument instanceof \invoicing\Invoicing) {

			[$depositShares, $isDepositOverridden] = $this->getPurchaseDepositVatOfPayment($eDocument, $ePayment);

			foreach($this->generatePurchaseDepositVatLines(
				shares      : $depositShares,
				date        : $date,
				eJournalCode: $eJournalCode,
				document    : $document,
				documentDate: $documentDate,
				paymentDate : $date,
				paymentName : $paymentName,
				compAuxLib  : $compAuxLib,
				origin      : $origin,
				elementId   : $ePayment['id'],
				number      : $number,
				nextNumber  : $nextNumber,
			) as $depositLine) {
				self::mergeFecLineIntoItemData($items, $depositLine);
			}

			if($isDepositOverridden) {
				return $items;
			}

		}

		if($vatPendingAccount === NULL and $vatAccruedAccount === NULL) {
			return $items;
		}

		$waitingLines = [];

		foreach($splitByPayment as $vatRate => $ratioByPayment) {

			if(empty($vatRate)) {
				continue;
			}

			foreach($ratioByPayment['splitByAccounts'] as $index => $splitByAccount) {

				$vatWaitingAccount = self::getVatWaitingAccount($vatPendingAccount, $vatPendingServicePlan, $vatAccruedAccount, (string)$splitByAccount['account']);

				if($splitByAccount['vat'] !== 0.0 and $vatWaitingAccount !== NULL) {
					$waitingLines[$vatRate.'-'.$index] = ['vat' => $splitByAccount['vat'], 'waiting' => $vatWaitingAccount];
				}

			}

		}

		$vatAccruedLines = $this->getVatAccruedLines(($eDocument instanceof \invoicing\Invoicing) ? $eDocument : new \invoicing\Invoicing(), $ePayment, $ePayment['accountingHash'], $isPurchase, $vatAccruedAccount, $waitingLines);

		foreach($splitByPayment as $vatRate => $ratioByPayment) {

			if(empty($vatRate)) {
				continue;
			}

			foreach($ratioByPayment['splitByAccounts'] as $index => $splitByAccount) {

				$account = (string)$splitByAccount['account'];

				if(isset($waitingLines[$vatRate.'-'.$index]) === FALSE) {
					continue;
				}

				$vatWaitingAccount = $waitingLines[$vatRate.'-'.$index]['waiting'];
				['waiting' => $amountWaiting, 'deducted' => $amountDeducted] = $vatAccruedLines[$vatRate.'-'.$index];

				$eAccount = $this->cAccount[$account] ?? new \account\Account();

				if($eAccount->notEmpty() and $eAccount['vatClass'] !== NULL) {
					$eAccountVat = $this->cAccount[$eAccount['vatClass']] ?? new \account\Account();
				} else {
					$eAccountVat = $this->cAccount[$vatAccount];
				}

				$typeVat = ($splitByAccount['vat'] > 0) !== $isPurchaseDirection ? \journal\Operation::CREDIT : \journal\Operation::DEBIT;
				$typePending = ($typeVat === \journal\Operation::CREDIT) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;

				foreach([
					[$this->cAccount[$vatWaitingAccount], $typePending, $amountWaiting],
					[$eAccountVat, $typeVat, round($amountWaiting - $amountDeducted, 2)],
					[$this->cAccount[\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS] ?? new \account\Account(), $typeVat, $amountDeducted],
				] as [$eAccountLine, $type, $amount]) {

					if($amount === 0.0) {
						continue;
					}

					self::mergeFecLineIntoItemData($items, self::getFecLine(
						eAccount    : $eAccountLine,
						date        : $date,
						eCode       : $eJournalCode,
						ecritureLib : $description,
						document    : $document,
						documentDate: $documentDate,
						paymentDate : $date,
						amount      : ($splitByAccount['vat'] < 0) ? -$amount : $amount,
						type        : $type,
						payment     : $paymentName,
						compAuxNum  : '',
						compAuxLib  : $compAuxLib,
						number      : $this->forImport ? ++$number : $nextNumber,
						isSummed    : FALSE,
						origin      : $origin,
						sortDate    : $date,
						elementId   : $ePayment['id'],
						vatRate     : $vatRate,
					));

				}

			}

		}

		return $items;

	}

	/**
	 * Les lignes d'un écart de règlement soldé : le compte d'écart selon son ampleur et l'exercice de
	 * la ligne (AccountLib::getGapAccountNumber()), et quand l'écart est entre le règlement et le mouvement
	 * bancaire, la banque redressée d'autant, sa ligne ayant été écrite au montant du règlement.
	 * Les lignes sortent sans numéro, l'appelant numérote comme les siennes.
	 */
	protected function generateGapLines(
		\payment\Payment $ePayment,
		float $gap,
		bool $gapOnCashflow,
		string $date,
		\journal\JournalCode $eJournalCode,
		string $description,
		string $document,
		string $documentDate,
		string $paymentDate,
		string $paymentName,
		string $compAuxLib,
		string $origin,
	): array {

		$type = ($gap > 0) ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;
		$eAccountGap = $this->cAccount[\account\AccountLib::getGapAccountNumber(abs($gap), $type, \financialYear\FinancialYearLib::getFinancialYearForDate($date, $this->getFinancialYears()))] ?? new \account\Account();

		$lines = [self::getFecLine(
			eAccount    : $eAccountGap,
			date        : $date,
			eCode       : $eJournalCode,
			ecritureLib : $description,
			document    : $document,
			documentDate: $documentDate,
			paymentDate : $paymentDate,
			amount      : abs($gap),
			type        : $type,
			payment     : $paymentName,
			compAuxNum  : '',
			compAuxLib  : $compAuxLib,
			origin      : $origin,
			elementId   : $ePayment['id'],
			vatRate     : 0,
		)];

		$eAccountBank = $this->cAccount[$ePayment['cashflow']['account']['accountNumber']] ?? new \account\Account();

		if($gapOnCashflow and $eAccountBank->notEmpty()) {

			$lines[] = self::getFecLine(
				eAccount    : $eAccountBank,
				date        : $date,
				eCode       : $eJournalCode,
				ecritureLib : $ePayment['cashflow']['memo'] ?? $document,
				document    : $document,
				documentDate: $documentDate,
				paymentDate : $paymentDate,
				amount      : abs($gap),
				type        : match($type) {
					\journal\Operation::DEBIT => \journal\Operation::CREDIT,
					\journal\Operation::CREDIT => \journal\Operation::DEBIT,
				},
				payment     : $paymentName,
				compAuxNum  : '',
				compAuxLib  : $compAuxLib,
				isSummed    : FALSE,
				origin      : $origin,
				elementId   : $ePayment['id'],
				vatRate     : 0,
			);

		}

		return $lines;

	}

	/**
	 * La commission de chaque règlement rapproché, que lisent son écart (`Payment::getAccountingGap()`)
	 * et ses lignes (`appendCommissionLines()`).
	 */
	protected static function fillCommission(\Collection $cPayment): void {

		$cCashflow = new \Collection();

		foreach($cPayment as $ePayment) {

			if($ePayment['cashflow']->notEmpty()) {
				$cCashflow[] = $ePayment['cashflow'];
			}

		}

		\proof\CashflowLib::fillCommission($cCashflow);

	}

	/**
	 * Ajoute à la pièce d'un règlement la commission que le partenaire a retenue sur le virement : la
	 * banque créditée de la commission, sa ligne ayant été écrite au montant du règlement, et la charge
	 * avec sa TVA déductible, lue sur le justificatif d'achat. La charge va au compte des commissions,
	 * et au compte d'achats au livre des recettes, comme la commission d'un cahier de caisse
	 * (`CashSetting::getCommissionAccountClass()`). Le livre des recettes n'a pas de compte de banque :
	 * la ligne de banque n'y est pas écrite. Sans TVA à déduire, la charge porte le TTC.
	 */
	protected function appendCommissionLines(
		array &$items,
		\payment\Payment $ePayment,
		bool $isCashReceipts,
		string $date,
		\journal\JournalCode $eJournalCode,
		string $description,
		string $document,
		string $documentDate,
		string $paymentDate,
		string $paymentName,
		string $compAuxLib,
		string $origin,
	): void {

		if($ePayment['cashflow']->empty() or $ePayment['cashflow']->getCommission() === 0.0) {
			return;
		}

		$eProof = $ePayment['cashflow']['eProofCommission'];

		$numbers = array_map(fn(array $item) => (int)$item[self::FEC_COLUMN_NUMBER], $items);
		$number = max([0, ...$numbers]);
		$pieceNumber = ($items === []) ? NULL : $items[array_key_first($items)][self::FEC_COLUMN_NUMBER];

		$getLine = fn(\account\Account|\company\GenericAccount $eAccount, float $amount, string $type, string $ecritureLib, float $vatRate) => self::getFecLine(
			eAccount    : $eAccount,
			date        : $date,
			eCode       : $eJournalCode,
			ecritureLib : $ecritureLib,
			document    : $document,
			documentDate: $documentDate,
			paymentDate : $paymentDate,
			amount      : $amount,
			type        : $type,
			payment     : $paymentName,
			compAuxNum  : '',
			compAuxLib  : $compAuxLib,
			number      : $this->forImport ? ++$number : $pieceNumber,
			isSummed    : FALSE,
			origin      : $origin,
			sortDate    : $date,
			elementId   : $ePayment['id'],
			vatRate     : $vatRate,
		);

		if($isCashReceipts === FALSE) {

			$eAccountBank = $this->cAccount[$ePayment['cashflow']['account']['accountNumber']] ?? new \account\Account();

			self::mergeFecLineIntoItemData($items, $getLine($eAccountBank, $eProof['amount'], \journal\Operation::CREDIT, $ePayment['cashflow']['memo'] ?? $document, 0.0));

		}

		$eAccountCharge = \account\AccountLib::findByAccountNumber($this->cAccount, (string)\cash\CashSetting::getCommissionAccountClass($isCashReceipts));
		$eAccountVat = $this->cAccount[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT] ?? new \account\Account();

		// Une structure assujettie déduit la TVA de la commission au livre des recettes comme en comptabilité,
		// avec la charge au HT ; une non assujettie garde la TVA dans la charge
		$rates = (
			\structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $date) and
			$eProof->isAutoLiquidated() === FALSE
		) ? array_filter(\proof\WritingLib::getRates($eProof), fn(array $rate) => $rate['amount'] !== 0.0) : [];

		$left = $eProof['amount'];

		foreach($rates as $rate) {

			$base = round($rate['base'], 2);
			$vat = round($rate['amount'], 2);

			$chargeNumber = self::mergeFecLineIntoItemData($items, $getLine($eAccountCharge, $base, \journal\Operation::DEBIT, $description, $rate['rate']));

			$lineVat = $getLine($eAccountVat, $vat, \journal\Operation::DEBIT, $description, $rate['rate']);

			if($this->forImport) {
				$lineVat[self::FEC_COLUMN_NUMBER] .= '-'.$chargeNumber;
				$lineVat[self::FEC_COLUMN_OPERATION_NATURE] .= $chargeNumber;
			}

			self::mergeFecLineIntoItemData($items, $lineVat);

			$left = round($left - $base - $vat, 2);

		}

		if($left !== 0.0) {
			self::mergeFecLineIntoItemData($items, $getLine($eAccountCharge, $left, \journal\Operation::DEBIT, $description, 0.0));
		}

	}

	/**
	 * En trésorerie, ce qu'un règlement paie au-delà du dû ne vient d'aucun produit : sans ces lignes la
	 * pièce est déséquilibrée de ce trop-perçu. Elles portent la part des règlements que la pièce écrit
	 * (les mêmes que generateFecData(), le cahier de caisse ayant les siens). Ce que la structure a choisi pour
	 * le trop-perçu de la pièce (`\payment\OverpaidLib`) en prend sa part, le reste va sur le compte que le
	 * trop-perçu du document entier appelle : c'est lui que le seuil juge et que l'écran annonce.
	 */
	protected function mergeOverpaymentLines(
		array &$items,
		RatioLib $ratios,
		\selling\Sale|\selling\Invoice|\invoicing\Invoicing $eElement,
		bool $isPurchaseDirection,
		string $date,
		\journal\JournalCode $eJournalCode,
		string $description,
		string $document,
		string $documentDate,
		?string $paymentDate,
		string $compAuxLib,
		string $origin,
		?int $elementId,
	): void {

		$overpayment = $ratios->getOverpayment();

		if($overpayment === []) {
			return;
		}

		$paymentNames = [];

		foreach($ratios->getByVat() as $ratio) {

			foreach($ratio['splitByPayments'] as $ratioByPayment) {

				$ePayment = $ratioByPayment['payment'];

				if(
					$ePayment->empty() or
					$ePayment['cash']->notEmpty() or
					in_array($ePayment['id'], $this->paymentsExcluded, TRUE)
				) {
					continue;
				}

				$paymentNames[$ePayment['id']] = self::getPaymentName($ePayment, $ratioByPayment['wallet']);

			}

		}

		$shares = array_intersect_key($overpayment['splitByPayments'], $paymentNames);
		$amount = round(array_sum($shares), 2);

		if($amount === 0.0) {
			return;
		}

		$line = fn(\account\Account|\company\GenericAccount $eAccount, float $lineAmount, string $type, string $payment, float $vatRate) => self::getFecLine(
			eAccount    : $eAccount,
			date        : $date,
			eCode       : $eJournalCode,
			ecritureLib : $description,
			document    : $document,
			documentDate: $documentDate,
			paymentDate : $paymentDate,
			amount      : $lineAmount,
			// Une part négative, celle d'un règlement qui rend une somme « à rendre », s'écrit de l'autre côté
			type        : ($lineAmount < 0.0) ? self::getOppositeType($type) : $type,
			payment     : $payment,
			compAuxNum  : '',
			compAuxLib  : $compAuxLib,
			origin      : $origin,
			sortDate    : $date,
			elementId   : $elementId,
			vatRate     : $vatRate,
		);

		$type = $isPurchaseDirection ? \journal\Operation::DEBIT : \journal\Operation::CREDIT;

		if(
			$isPurchaseDirection === FALSE and
			$eElement instanceof \invoicing\Invoicing === FALSE and
			$eElement['overpaidAllocation'] !== NULL and
			$eElement['overpaidAllocation'] !== \selling\Sale::GAP
		) {

			// Chaque règlement prend du choix ce que l'ordre des règlements lui laisse, et un remboursement ce qu'il en rend,
			// déjà borné par le choix (`\payment\OverpaidLib::getRefundedByPayment()`) : répartir de nouveau sur le
			// trop-perçu du moment ferait déborder le choix sur un règlement venu après, ou laisserait en écart ce qu'un
			// remboursement rend
			$allocatedByPayment = \payment\OverpaidLib::getAllocatedByPayment($eElement, \payment\PaymentTransactionLib::getAll($eElement, ['id', 'status', 'amountIncludingVat']));

			foreach($shares as $paymentId => $share) {

				$allocated = ($share < 0.0) ? round($share, 2) : round(min($share, $allocatedByPayment[$paymentId] ?? 0.0), 2);

				if($allocated === 0.0) {
					continue;
				}

				$amount = round($amount - $allocated, 2);

				switch($eElement['overpaidAllocation']) {

					case \selling\Sale::TIP :
						$this->mergeTipLines($items, $ratios, $eElement, $paymentId, $allocated, $type, $paymentNames[$paymentId], $line);
						break;

					case \selling\Sale::WALLET :
						$accountNumber = $eElement['structure']->conf(\selling\Configuration::class)['walletCustomerAccountNumber'];
						self::mergeFecLineIntoItemData($items, $line($this->cAccount[$accountNumber ?? ''] ?? new \account\Account(), $allocated, $type, $paymentNames[$paymentId], 0.0));
						break;

					case \selling\Sale::REFUND :
						self::mergeFecLineIntoItemData($items, $line($this->cAccount[\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEPOSIT_CLASS] ?? new \account\Account(), $allocated, $type, $paymentNames[$paymentId], 0.0));
						break;

				}

			}

			if($amount === 0.0) {
				return;
			}

		}

		$eAccount = $this->cAccount[\account\AccountLib::getGapAccountNumber(abs($overpayment['amount']), $type, \financialYear\FinancialYearLib::getFinancialYearForDate($date, $this->getFinancialYears()))] ?? new \account\Account();

		self::mergeFecLineIntoItemData($items, $line($eAccount, $amount, $type, (count($paymentNames) === 1) ? first($paymentNames) : '', 0.0));

	}

	/**
	 * Le pourboire d'un règlement, réparti entre les taux de la pièce au prorata de leurs montants hors taxes
	 * (`\payment\OverpaidLib::getTipByVat()`) : chaque taux sur son compte de produit (`RatioLib::getTipAccount()`),
	 * et sa TVA sur le compte de taxe de ce produit, rattachée à lui pour la déclaration. Sans TVA, aucune
	 * ligne de taxe.
	 */
	private function mergeTipLines(array &$items, RatioLib $ratios, \selling\Sale|\selling\Invoice $eElement, int $paymentId, float $tip, string $type, string $payment, \Closure $line): void {

		foreach(\payment\OverpaidLib::getTipByVat($eElement, abs($tip)) as ['vatRate' => $vatRate, 'amountExcludingVat' => $amountExcludingVat, 'vat' => $vat]) {

			$sign = ($tip < 0.0) ? -1 : 1;
			$account = $ratios->getTipAccount($vatRate, $paymentId);

			$eAccount = $this->cAccount[$account] ?? new \account\Account();

			$lastNumber = self::mergeFecLineIntoItemData($items, $line($eAccount, $sign * $amountExcludingVat, $type, $payment, $vatRate));

			if(
				$eElement['hasVat'] === FALSE or
				$vat === 0.0
			) {
				continue;
			}

			$lineVat = $line($this->getVatAccount($account, $eAccount, \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, NULL, NULL), $sign * $vat, $type, $payment, $vatRate);

			if($this->forImport) {
				$lineVat[self::FEC_COLUMN_NUMBER] .= '-'.$lastNumber;
				$lineVat[self::FEC_COLUMN_OPERATION_NATURE] .= $lastNumber;
			}

			self::mergeFecLineIntoItemData($items, $lineVat);

		}

	}

	/**
	 * À l'engagement, le règlement solde le compte du client, et ce qu'il paie en trop y reste au crédit : c'est la
	 * dette envers le client qu'un choix « à rendre » garde, que le remboursement solde. Un pourboire ou un versement
	 * en cagnotte la reprennent dans la pièce du règlement qui fait passer le payé au-delà du dû, au débit du compte
	 * du client.
	 */
	protected function mergeAccrualOverpaidLines(
		array &$items,
		\selling\Sale|\selling\Invoice $eElement,
		\payment\Payment $ePayment,
		\Collection $cPayment,
		?string $thirdAccountLabel,
		\journal\JournalCode $eJournalCode,
		string $description,
		string $document,
		string $documentDate,
		string $compAuxLib,
		string $origin,
	): void {

		if(in_array($eElement['overpaidAllocation'], [\selling\Sale::TIP, \selling\Sale::WALLET], TRUE) === FALSE) {
			return;
		}

		$due = round(($eElement instanceof \selling\Sale) ? $eElement['priceIncludingVat'] : $eElement['netPriceIncludingVat'], 2);
		$remaining = (float)$eElement['overpaidAllocationAmount'];
		$remainingRefund = (float)$eElement['overpaidAllocationAmount'];
		$paid = 0.0;
		$allocated = 0.0;
		$refunded = 0.0;

		foreach($cPayment->find(fn(\payment\Payment $ePaymentPaid) => $ePaymentPaid['status'] === \payment\Payment::PAID) as $ePaymentPaid) {

			$before = $paid;
			$paid = round($paid + $ePaymentPaid['amountIncludingVat'], 2);

			$share = min(max(round($paid - max($before, $due), 2), 0.0), $remaining);
			$remaining = round($remaining - $share, 2);

			// Le remboursement emporte la part versée en cagnotte, jusqu'au montant choisi (`\payment\OverpaidLib::getRefundedFromAllocation()`)
			$shareRefund = ($eElement['overpaidAllocation'] === \selling\Sale::WALLET and $ePaymentPaid['amountIncludingVat'] < 0.0) ?
				min(-$ePaymentPaid['amountIncludingVat'], $remainingRefund) :
				0.0;
			$remainingRefund = round($remainingRefund - $shareRefund, 2);

			if($ePaymentPaid->is($ePayment)) {
				$allocated = $share;
				$refunded = round($shareRefund, 2);
			}

		}

		if($allocated === 0.0 and $refunded === 0.0) {
			return;
		}

		$date = self::resolvePaymentDate($ePayment);
		$paymentName = self::getPaymentName($ePayment, new \payment\Wallet());

		$line = fn(\account\Account|\company\GenericAccount $eAccount, float $lineAmount, string $type, string $payment, float $vatRate) => self::getFecLine(
			eAccount    : $eAccount,
			date        : $date,
			eCode       : $eJournalCode,
			ecritureLib : $description,
			document    : $document,
			documentDate: $documentDate,
			paymentDate : $date,
			amount      : $lineAmount,
			type        : $type,
			payment     : $payment,
			compAuxNum  : '',
			compAuxLib  : $compAuxLib,
			origin      : $origin,
			sortDate    : $date,
			elementId   : $ePayment['id'],
			vatRate     : $vatRate,
		);

		// Le remboursement débite la cagnotte au lieu du client, que le règlement négatif débite
		if($refunded !== 0.0) {
			$accountNumber = $eElement['structure']->conf(\selling\Configuration::class)['walletCustomerAccountNumber'];
			self::mergeFecLineIntoItemData($items, $line($this->getThirdAccount((string)\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, $thirdAccountLabel), $refunded, \journal\Operation::CREDIT, $paymentName, 0.0));
			self::mergeFecLineIntoItemData($items, $line($this->cAccount[$accountNumber ?? ''] ?? new \account\Account(), $refunded, \journal\Operation::DEBIT, $paymentName, 0.0));
			return;
		}

		self::mergeFecLineIntoItemData($items, $line($this->getThirdAccount((string)\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, $thirdAccountLabel), $allocated, \journal\Operation::DEBIT, $paymentName, 0.0));

		if($eElement['overpaidAllocation'] === \selling\Sale::TIP) {
			$ratios = new RatioTransactionLib($eElement, $this->cAccount, cPayment: $cPayment);
			$this->mergeTipLines($items, $ratios, $eElement, $ePayment['id'], $allocated, \journal\Operation::CREDIT, $paymentName, $line);
		} else {
			$accountNumber = $eElement['structure']->conf(\selling\Configuration::class)['walletCustomerAccountNumber'];
			self::mergeFecLineIntoItemData($items, $line($this->cAccount[$accountNumber ?? ''] ?? new \account\Account(), $allocated, \journal\Operation::CREDIT, $paymentName, 0.0));
		}

	}

	private static function getOppositeType(string $type): string {

		return match($type) {
			\journal\Operation::DEBIT => \journal\Operation::CREDIT,
			\journal\Operation::CREDIT => \journal\Operation::DEBIT,
		};

	}

	private function getPaymentCounterpart(\payment\Payment $ePayment, \account\Account|\company\GenericAccount $eAccountWaiting): array {

		if($ePayment['cashflow']->notEmpty()) {

			$accountNumber = $ePayment['cashflow']['account']['accountNumber'];

			if($accountNumber === NULL) {
				return self::makeCounterpart(new \account\Account(), $ePayment, new \payment\Wallet(), $ePayment['amountIncludingVat']);
			}

			return self::makeCounterpart($this->cAccount[$accountNumber] ?? new \account\Account(), $ePayment, new \payment\Wallet(), $ePayment['amountIncludingVat'], $ePayment['cashflow']['memo'] ?? NULL);

		}

		if($ePayment['method']->notEmpty() and $ePayment['method']['fqn'] === \payment\MethodLib::WALLET) {
			// Le mode et non le mouvement de cagnotte : le règlement agrégé d'un marché n'en porte aucun, c'est la vente du client qui débite sa cagnotte
			$accountNumber = $ePayment['structure']->conf(\selling\Configuration::class)['walletCustomerAccountNumber'];
		} else {
			$accountNumber = NULL;
		}

		if($accountNumber !== NULL and $this->cAccount->offsetExists($accountNumber)) {
			$eAccount = $this->cAccount->offsetGet($accountNumber);
		} else if($this->forImport) {
			$eAccount = new \account\Account();
		} else {
			$eAccount = $eAccountWaiting;
		}

		return self::makeCounterpart($eAccount, $ePayment, new \payment\Wallet(), $ePayment['amountIncludingVat']);

	}

	private static function makeCounterpart(\account\Account|\company\GenericAccount $eAccount, \payment\Payment $ePayment, \payment\Wallet $eWallet, float $amount = 0.0, ?string $description = NULL): array {

		return [
			'eAccount' => $eAccount,
			'amount' => $amount,
			'payment' => $ePayment,
			'wallet' => $eWallet,
			'description' => $description,
		];

	}

	private static function getPaymentName(\payment\Payment $ePayment, \payment\Wallet $eWallet): string {

		if($ePayment->notEmpty()) {
			return $ePayment['methodName'];
		}

		if($eWallet->notEmpty()) {
			return $eWallet['method']->notEmpty() ? $eWallet['method']['name'] : \payment\WalletUi::getWalletTranslation(); // Déduit du memo, Cagnotte par défaut
		}

		return '';

	}

	// Les cahiers de caisse que la recherche retient, une fois croisés le cahier et le mode de
	// règlement choisis : un cahier ne concerne un règlement que s'il porte ce mode de règlement,
	// comme le sien ou comme un mode qu'il reçoit (`\cash\RegisterMethodLib`). Le filtre porte sur le
	// cahier, pas sur ses lignes : « Carte bancaire par Square » montre tout le cahier qui le reçoit.
	private static function getRegisterFilter(\Collection $cRegister, \payment\Method $eMethod, \cash\Register $eRegister): \Collection {

		if($eRegister->empty()) {
			return $eMethod->empty() ? $cRegister : $cRegister->find(fn($e) => self::isRegisterMethod($e, $eMethod));
		}

		if($eMethod->empty() or self::isRegisterMethod($eRegister, $eMethod)) {
			return new \Collection([$eRegister]);
		}

		return new \Collection();

	}

	// Quelles sources d'écritures la recherche retient.
	public static function getSources(\Search $search, \payment\Method $eMethod, \cash\Register $eRegister, ?bool $hasInvoice): array {

		$isFiltered = in_array($search->get('filter'), ['noInvoice', 'hasInvoice']);

		return [
			'cash' => ($isFiltered === FALSE and ($eMethod->empty() or ($eRegister->notEmpty() and self::isRegisterMethod($eRegister, $eMethod)))),
			'sale' => ($search->get('filter') === NULL or $hasInvoice === FALSE),
			'invoice' => (($search->get('filter') === NULL or $hasInvoice === TRUE) and self::isMarket($eMethod) === FALSE),
			'invoicing' => (($search->get('filter') === NULL or $hasInvoice === TRUE) and self::isMarket($eMethod) === FALSE),
			'wallet' => ($isFiltered === FALSE and $eMethod->empty()),
		];

	}

	private static function isRegisterMethod(\cash\Register $eRegister, \payment\Method $eMethod): bool {
		return in_array($eMethod['id'], \cash\RegisterLib::getPaymentMethodIds($eRegister), TRUE);
	}

	private static function isMarket(\payment\Method $eMethod): bool {
		return ($eMethod->notEmpty() and $eMethod['id'] === SaleLib::MARKET_PAYMENT_METHOD_FAKE_ID);
	}

	// Produit les écritures de l'export à partir des filtres de l'écran.
	//
	// Cette méthode est le point de passage unique des deux chemins qui produisent le FEC : la page
	// d'export et le téléchargement du fichier. Ils recevaient les mêmes filtres et les appliquaient
	// chacun de leur côté, si bien que trois évolutions n'ont été portées que sur la page — la
	// contrepartie des factures, le filtre par numéro de compte, l'exclusion de la caisse par mode de
	// règlement — et que le fichier livré ne correspondait plus à l'aperçu. Rien de ce qui décide du
	// contenu ne doit donc redescendre chez les appelants.
	public static function getExport(\structure\Structure $eStructure, \Search $search, ?int $methodId, int $registerId): array {

		$search->set('hasCounterpartChoice', PreaccountingLib::hasCounterpartChoice($eStructure['eFinancialYear']));

		if($search->get('hasCounterpartChoice') === FALSE) {
			$search->set('counterpart', (string)\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);
		} else if($search->get('counterpart') !== \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS) {
			$search->set('counterpart', (string)\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS);
		}

		// Y compris les moyens de règlement désactivés : un cahier peut encore en porter un,
		// et l'écran doit pouvoir filtrer sur ce qui a réellement servi sur l'exercice
		$cMethod = \payment\MethodLib::getByStructure($eStructure, NULL, FALSE);
		$cMethod->offsetSet(SaleLib::MARKET_PAYMENT_METHOD_FAKE_ID, new \payment\Method(['id' => SaleLib::MARKET_PAYMENT_METHOD_FAKE_ID]));

		$eMethod = ($methodId !== NULL and $cMethod->offsetExists($methodId)) ? $cMethod->offsetGet($methodId) : new \payment\Method();

		$cRegister = \cash\RegisterLib::getAll();
		$eRegister = $cRegister->offsetExists($registerId) ? $cRegister->offsetGet($registerId) : new \cash\Register();

		$search->set('cMethod', $cMethod);
		$search->set('method', $eMethod);
		$search->set('cRegister', $cRegister);
		$search->set('register', $eRegister);
		$search->set('cRegisterFilter', self::getRegisterFilter($cRegister, $eMethod, $eRegister));

		$hasInvoice = match($search->get('filter')) {
			'hasInvoice' => TRUE,
			'noInvoice' => FALSE,
			default => NULL,
		};

		$cAccount = \account\AccountLib::askAll($eStructure, $eStructure['eFinancialYear']);

		return self::generateAll($eStructure, $cAccount, $search, self::getSources($search, $eMethod, $eRegister, $hasInvoice));

	}

	// Le découpage mensuel n'est pas cosmétique : un exercice entier chargé d'un bloc dépasse la
	// mémoire du serveur sur les grosses structures, ce sont les articles des ventes qui pèsent.
	// Seules les lignes produites survivent à un mois.
	private static function generateAll(\structure\Structure $eStructure, \Collection $cAccount, \Search $search, array $sources): array {

		$number = 1;
		$operations = [];
		$documents = [];
		$counts = ['cash' => 0, 'sale' => 0, 'invoice' => 0, 'invoicing' => 0, 'wallet' => 0];
		$cWallet = new \Collection();
		$cCashMissingAccount = new \Collection();

		$counterpart = $search->get('counterpart');
		$eMethod = self::isMarket($search->get('method')) ? new \payment\Method() : $search->get('method');

		foreach(PreaccountingLib::splitMonths($search->get('from'), $search->get('to')) as [$monthFrom, $monthTo]) {

			$searchMonth = clone $search;
			$searchMonth->set('from', $monthFrom);
			$searchMonth->set('to', $monthTo);

			// Ventes des cahiers de caisse
			if($sources['cash']) {

				$cCashMonth = CashLib::getForAccountingCheck($eStructure, $searchMonth, FALSE);
				$fecCashLib = new FecCashLib($cAccount, eStructure: $eStructure, search: $searchMonth, cCash: $cCashMonth, withWaitingAccount: TRUE, nextNumber: $number);
				[$fecCash, $n] = $fecCashLib->generate();

				$operations = array_merge($operations, $fecCash);
				$counts['cash'] += $n;

				// Une ligne sans compte ne sort pas du fichier : l'écran le dit, comme l'onglet d'import
				// (`ImportLib::IGNORED_MISSING_CASH_ACCOUNT`)
				foreach($fecCashLib->getMissingByCash() as $id => $missing) {
					if(in_array(self::MISSING_CASH_ACCOUNT, $missing['reasons'], TRUE)) {
						$cCashMissingAccount[$id] = $cCashMonth[$id];
					}
				}

			}

			// Ventes non facturées
			if($sources['sale']) {

				[$fecSale, $n] = new FecSaleLib($cAccount, eStructure: $eStructure, search: $searchMonth, nextNumber: $number)->generate($counterpart, $eMethod, settleOverpayment: TRUE);

				$operations = array_merge($operations, $fecSale);
				$counts['sale'] += $n;

			}

			// Ventes facturées
			if($sources['invoice']) {

				[$fecInvoice, $n] = new FecInvoiceLib($cAccount, eStructure: $eStructure, search: $searchMonth, nextNumber: $number)->generate($counterpart, $eMethod, settleOverpayment: TRUE);

				$operations = array_merge($operations, $fecInvoice);
				$counts['invoice'] += $n;
				$documents = array_merge($documents, array_column($fecInvoice, self::FEC_COLUMN_DOCUMENT));

			}

			// Factures électroniques
			if($sources['invoicing']) {

				[$fecInvoicing, $n] = new FecInvoicingLib($cAccount, search: $searchMonth, nextNumber: $number)->generate($counterpart, $eMethod, settleOverpayment: TRUE);

				$operations = array_merge($operations, $fecInvoicing);
				$counts['invoicing'] += $n;

			}

			// Les règlements du mois dont le document est daté d'une période antérieure
			foreach(self::generatePaymentsOfEarlierDocuments($eStructure, $cAccount, $searchMonth, $sources, $eMethod, $number) as $source => [$fecPayment, $n]) {

				$operations = array_merge($operations, $fecPayment);
				$counts[$source] += $n;

			}

			// Cagnottes
			if($sources['wallet']) {

				$cWalletMonth = WalletLib::getForAccounting($eStructure, $searchMonth, FALSE);
				[$fecWallet, $n] = new FecWalletLib($eStructure, $cAccount, FALSE, $cWalletMonth, nextNumber: $number)->generate();

				$operations = array_merge($operations, $fecWallet);
				$counts['wallet'] += $n;
				$cWallet->mergeCollection($cWalletMonth);

			}

		}

		$operations = self::sortOperations($operations);

		if($search->get('accountNumber')) {
			$operations = array_filter($operations, fn($operation) => \account\AccountLabelLib::isFromClass($operation[self::FEC_COLUMN_ACCOUNT_LABEL], $search->get('accountNumber')));
		}

		return [
			'operations' => $operations,
			'counts' => $counts,
			'cWallet' => $cWallet,
			'cCashMissingAccount' => $cCashMissingAccount,
			'documents' => array_unique($documents),
		];

	}

	/**
	 * À l'engagement, l'export écrit un règlement à sa date, comme l'import, et non avec son document :
	 * le règlement d'octobre d'une facture de septembre sort en octobre, celui d'une facture de
	 * l'exercice précédent sort dans celui-ci. Seules les pièces de règlement sortent ici, la pièce du
	 * document appartenant à la période de sa date. Un document postérieur à la période emporte ses
	 * règlements avec lui, comme à l'import.
	 */
	private static function generatePaymentsOfEarlierDocuments(\structure\Structure $eStructure, \Collection $cAccount, \Search $search, array $sources, \payment\Method $eMethod, int &$number): array {

		$from = $search->get('from');
		$to = $search->get('to');

		$ids = PaymentLib::getDocumentIdsPaidBetween($eStructure, $from, $to);

		$searchDocument = clone $search;
		$searchDocument->set('from', NULL);
		$searchDocument->set('to', NULL);

		$generated = [];

		if($sources['sale'] and $ids[\payment\Payment::SALE] !== []) {

			$searchDocument->set('ids', $ids[\payment\Payment::SALE]);
			$cSale = SaleLib::getForAccounting($eStructure, $searchDocument)->find(fn($eSale) => $eSale['deliveredAt'] < $from);

			if($cSale->notEmpty()) {
				$generated['sale'] = new FecSaleLib($cAccount, eStructure: $eStructure, search: $search, nextNumber: $number, cSale: $cSale)->generate(eMethod: $eMethod, paymentsOnly: TRUE);
			}

		}

		if($sources['invoice'] and $ids[\payment\Payment::INVOICE] !== []) {

			$searchDocument->set('ids', $ids[\payment\Payment::INVOICE]);
			$cInvoice = InvoiceLib::getForExport($eStructure, $searchDocument)->find(fn($eInvoice) => $eInvoice['date'] < $from);

			if($cInvoice->notEmpty()) {
				$generated['invoice'] = new FecInvoiceLib($cAccount, eStructure: $eStructure, search: $search, nextNumber: $number, cInvoice: $cInvoice)->generate(eMethod: $eMethod, paymentsOnly: TRUE);
			}

		}

		if($sources['invoicing'] and $ids[\payment\Payment::INVOICING] !== []) {

			$searchDocument->set('ids', $ids[\payment\Payment::INVOICING]);
			$cInvoicing = InvoicingLib::getForExport($searchDocument)->find(fn($eInvoicing) => $eInvoicing['date'] < $from);

			if($cInvoicing->notEmpty()) {
				$generated['invoicing'] = new FecInvoicingLib($cAccount, search: $search, cInvoicing: $cInvoicing, nextNumber: $number)->generate(eMethod: $eMethod, paymentsOnly: TRUE);
			}

		}

		return $generated;

	}

	public static function sortOperations(array $operations): array {

		usort($operations, function($entry1, $entry2) {
			if($entry1[\preaccounting\FecLib::EXTRA_FEC_COLUMN_SORT_DATE] === $entry2[\preaccounting\FecLib::EXTRA_FEC_COLUMN_SORT_DATE]) {
				if($entry1[\preaccounting\FecLib::FEC_COLUMN_DOCUMENT] === $entry2[\preaccounting\FecLib::FEC_COLUMN_DOCUMENT]) {
					return 0;
				}
				return strcmp($entry1[\preaccounting\FecLib::FEC_COLUMN_DOCUMENT], $entry2[\preaccounting\FecLib::FEC_COLUMN_DOCUMENT]);
			}
			if($entry1[\preaccounting\FecLib::EXTRA_FEC_COLUMN_SORT_DATE] < $entry2[\preaccounting\FecLib::EXTRA_FEC_COLUMN_SORT_DATE]) {
				return -1;
			}
			return 1;
    });

		return $operations;

	}

	public static function unsetExtraColumns(array &$fecLine): array {

		unset($fecLine[self::EXTRA_FEC_COLUMN_ORIGIN]);
		unset($fecLine[self::EXTRA_FEC_COLUMN_IS_SUMMED]);
		unset($fecLine[self::EXTRA_FEC_COLUMN_SORT_DATE]);
		unset($fecLine[self::EXTRA_FEC_COLUMN_ELEMENT_ID]);
		unset($fecLine[self::EXTRA_FEC_COLUMN_VAT_RATE]);

		return $fecLine;

	}

	/**
	 * DateRglt par défaut pour un paiement donné : le cashflow rapproché s'il existe, sinon la
	 * date de paiement (paidAt — payé mais pas encore rapproché bancairement, ex Stripe), sinon vide.
	 */
	private static function resolvePaymentDate(\payment\Payment $ePayment): ?string {

		if($ePayment->empty()) {
			return NULL;
		}

		if($ePayment['cashflow']->notEmpty()) {
			return $ePayment['cashflow']['date'];
		}

		return $ePayment['paidAt'] ?? NULL;

	}

	/**
	 * La taxe qu'une déclaration a déduite avant le règlement d'une facture reçue, que ses règlements soldent au 44585 en
	 * comptabilité complète tenue en trésorerie, et sous `accrued` la part qu'ils soldent au 44586 que la constatation a
	 * crédité (`\vat\DeclarationPurchaseLib::getAccrued()`). Le livre des recettes n'a pas de 44585 : la déclaration qui prend le
	 * règlement écarte la part déduite (`\vat\DeclarationPurchaseLib::getContext()`).
	 */
	protected function getVatDeducted(\invoicing\Invoicing $eInvoicing, bool $isPurchase, bool $isCashReceipts, bool $isAccrual): array {

		if($isPurchase === FALSE or $isCashReceipts or $isAccrual) {
			return [];
		}

		$this->hasDeclarationPurchase ??= \vat\DeclarationPurchase::model()->exists();

		if($this->hasDeclarationPurchase === FALSE) {
			return [];
		}

		$this->loadVatDeducted($eInvoicing);

		$deducted = $this->deductedByInvoicing[$eInvoicing['id']];

		foreach($this->accruedByInvoicing[$eInvoicing['id']] as $paymentId => $accrued) {
			$deducted[$paymentId]['accrued'] = $accrued;
		}

		return $deducted;

	}

	/**
	 * Les factures reçues que le générateur écrit, sans requête : la première dont une ligne lit la taxe déduite
	 * (getVatDeducted(), getVatAccruedShare()) emporte la lecture de toutes (loadVatDeducted()), et un générateur dont
	 * aucune ligne ne la lit ne demande rien à la base.
	 */
	protected function prepareVatDeducted(\Collection $cInvoicing): void {

		foreach($cInvoicing as $eInvoicing) {
			if($eInvoicing->notEmpty() and $eInvoicing->isBuyer()) {
				$this->vatDeductedPrepared[$eInvoicing['id']] = $eInvoicing['id'];
			}
		}

	}

	/**
	 * La part déduite de chaque règlement de la facture et sa part au 44586, lues avec celles des factures que le
	 * générateur a préparées (prepareVatDeducted()) et qui ne le sont pas encore : une seule lecture par générateur.
	 */
	private function loadVatDeducted(\invoicing\Invoicing $eInvoicing): void {

		if(array_key_exists($eInvoicing['id'], $this->deductedByInvoicing)) {
			return;
		}

		$invoicingIds = [$eInvoicing['id'] => $eInvoicing['id']];

		foreach($this->vatDeductedPrepared as $invoicingId) {
			if(array_key_exists($invoicingId, $this->deductedByInvoicing) === FALSE) {
				$invoicingIds[$invoicingId] = $invoicingId;
			}
		}

		$this->vatDeductedPrepared = [];

		$eStructure = \structure\Structure::getConnected();

		$deducted = \vat\DeclarationPurchaseLib::getDeductedByInvoicing($eStructure, array_values($invoicingIds));
		$accrued = \vat\DeclarationPurchaseLib::getAccruedByInvoicing($eStructure, $deducted);

		foreach($invoicingIds as $invoicingId) {
			$this->deductedByInvoicing[$invoicingId] = $deducted[$invoicingId] ?? [];
			$this->accruedByInvoicing[$invoicingId] = $accrued[$invoicingId] ?? [];
		}

	}

	/**
	 * Le compte de taxe d'une ligne : la TVA en attente n'est pas encore celle d'un compte, elle ne rejoint le compte de
	 * TVA propre au compte de produit qu'à l'encaissement (generateAccrualPaymentData()).
	 */
	private function getVatAccount(string $account, \account\Account|\company\GenericAccount $eAccount, ?string $vatAccount, ?string $vatPendingAccount, ?string $vatPendingServicePlan): \account\Account|\company\GenericAccount {

		if(self::isVatPendingOnAccount($vatPendingAccount, $vatPendingServicePlan, $account)) {
			return $this->cAccount[$vatPendingAccount];
		} else if($eAccount->notEmpty() and $eAccount['vatClass'] !== NULL) {
			return $this->cAccount[$eAccount['vatClass']] ?? new \account\Account();
		} else {
			return $this->cAccount[$vatAccount];
		}

	}

	/** La propriété de la taxe déduite que solde un compte de taxe d'achat (`\vat\DeclarationPurchaseLib::getDeducted()`), NULL pour un autre compte. */
	protected static function getVatDeductedProperty(\account\Account|\company\GenericAccount $eAccountVat): ?string {

		if($eAccountVat->empty()) {
			return NULL;
		}

		if(\account\AccountLabelLib::isFromClass($eAccountVat['class'], \account\AccountSetting::VAT_ASSET_CLASS)) {
			return 'vatAsset';
		}

		if(\account\AccountLabelLib::isFromClass($eAccountVat['class'], \account\AccountSetting::VAT_BUY_CLASS_PREFIX)) {
			return 'vat';
		}

		return NULL;

	}

	/**
	 * La taxe déduite de chaque règlement, à répartir sur ses lignes de taxe du même compte : ce qui reste à répartir,
	 * la taxe des lignes et leur nombre, la dernière prenant le reste au centime. Ce que les lignes d'un compte ne portent
	 * pas passe sur celles de l'autre (balanceVatDeducted()).
	 */
	private function getVatDeductedLines(RatioLib $ratios, array $vatDeducted, ?string $vatAccount, ?string $vatPendingAccount, ?string $vatPendingServicePlan): array {

		if($vatDeducted === [] or $this->cAccount->offsetExists(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) === FALSE) {
			return [];
		}

		$lines = [];

		foreach($ratios->getByVat() as $vatRate => $ratio) {

			if(empty($vatRate)) {
				continue;
			}

			foreach($ratio['splitByPayments'] as $ratioByPayment) {

				$ePayment = $ratioByPayment['payment'];

				if($ePayment->empty() or isset($vatDeducted[$ePayment['id']]) === FALSE) {
					continue;
				}

				foreach($ratioByPayment['splitByAccounts'] as $splitByAccount) {

					if($splitByAccount['amountExcludingVat'] === 0.0) {
						continue;
					}

					$account = (string)$splitByAccount['account'];
					$eAccount = $this->cAccount[$account] ?? new \account\Account();
					$property = self::getVatDeductedProperty($this->getVatAccount($account, $eAccount, $vatAccount, $vatPendingAccount, $vatPendingServicePlan));

					if($property === NULL) {
						continue;
					}

					$lines[$ePayment['id']][$property] ??= ['left' => (float)$vatDeducted[$ePayment['id']][$property], 'vat' => 0.0, 'count' => 0];
					$lines[$ePayment['id']][$property]['vat'] += $splitByAccount['vat'];
					$lines[$ePayment['id']][$property]['count']++;

				}

			}

		}

		foreach($lines as $paymentId => $linesPayment) {

			// Le sens de la pièce, qui oriente chaque ligne comme la part déduite (takeVatDeductedShare())
			$sign = (array_sum(array_column($linesPayment, 'vat')) < 0.0) ? -1 : 1;

			$balanced = self::balanceVatDeducted(array_map(fn(array $line) => $line['left'], $linesPayment), array_map(fn(array $line) => $sign * $line['vat'], $linesPayment));

			foreach($balanced as $property => $left) {
				$lines[$paymentId][$property]['left'] = $left;
				$lines[$paymentId][$property]['sign'] = $sign;
			}

		}

		return $lines;

	}

	/**
	 * La part déduite de chaque compte de taxe d'un règlement, ramenée à ce que le règlement porte sur ce compte : ce qu'un
	 * compte ne peut pas porter passe sur l'autre compte du même règlement, dans la limite de ce que celui-ci porte. La
	 * trace coupe la taxe de la pièce entre les deux comptes au centime (\vat\DeclarationPurchaseLib::getTaken()), le
	 * règlement la coupe compte par compte : un centime peut changer de compte, la somme déduite reste celle de la trace,
	 * comme pour une saisie à la main (\vat\DeclarationPurchaseLib::getCounted()).
	 *
	 * @param array{vat?: float, vatAsset?: float} $deducted La part déduite de chaque compte, dans le sens de la pièce
	 * @param array{vat?: float, vatAsset?: float} $carried La taxe que le règlement porte sur chaque compte, dans le sens de la pièce
	 * @return array{vat?: float, vatAsset?: float}
	 */
	protected static function balanceVatDeducted(array $deducted, array $carried): array {

		foreach([['vat', 'vatAsset'], ['vatAsset', 'vat']] as [$property, $other]) {

			$excess = round(($deducted[$property] ?? 0.0) - ($carried[$property] ?? 0.0), 2);
			$room = round(($carried[$other] ?? 0.0) - ($deducted[$other] ?? 0.0), 2);

			if($excess > 0.0 and $room > 0.0) {

				$moved = min($excess, $room);

				$deducted[$property] = round($deducted[$property] - $moved, 2);
				$deducted[$other] = round(($deducted[$other] ?? 0.0) + $moved, 2);

			}

		}

		return $deducted;

	}

	/**
	 * La part déduite que prend une ligne de taxe, signée comme elle, au plus sa taxe. Ce que le règlement porte sur le
	 * compte est la somme signée de ses lignes, lue dans le sens de la pièce : une ligne de signe contraire, un taux dont
	 * la taxe nette des acomptes est négative, prend une part de son signe, et les parts font ensemble la part déduite.
	 */
	private function takeVatDeductedShare(array &$lines, \payment\Payment $ePayment, \account\Account|\company\GenericAccount $eAccountVat, float $vat): float {

		$property = self::getVatDeductedProperty($eAccountVat);

		if($ePayment->empty() or $property === NULL or isset($lines[$ePayment['id']][$property]) === FALSE) {
			return 0.0;
		}

		$line = &$lines[$ePayment['id']][$property];
		$line['count']--;

		$oriented = $line['sign'] * $vat;
		$total = round($line['sign'] * $line['vat'], 2);

		if($line['count'] === 0 or $total === 0.0) {
			$share = $line['left'];
		} else {
			$share = round($line['left'] * $oriented / $total, 2);
		}

		// Une part au prorata ne dépasse ce qui reste que si une ligne de signe contraire vient après elle, qui le rendra
		$share = ($oriented < 0.0) ?
			round(min(max($share, $oriented), 0.0), 2) :
			round(min(max($share, 0.0), $oriented), 2);

		$line['left'] = round($line['left'] - $share, 2);
		$line['vat'] -= $vat;

		return round($line['sign'] * $share, 2);

	}

	/**
	 * Ce qui reste à répartir, par règlement, de sa part au 44586 sur ses lignes de taxe : la part, ce que ses lignes
	 * prennent de la part déduite (getVatDeductedLines()), et le sens de la pièce.
	 *
	 * @return array<int, array{accrued: float, deducted: float, sign: int}>
	 */
	protected static function getVatAccruedLeft(array $vatDeductedLines, array $vatDeducted): array {

		$left = [];

		foreach($vatDeductedLines as $paymentId => $linesPayment) {

			$accrued = (float)($vatDeducted[$paymentId]['accrued'] ?? 0.0);

			if($accrued === 0.0) {
				continue;
			}

			$left[$paymentId] = [
				'accrued' => $accrued,
				'deducted' => round(array_sum(array_column($linesPayment, 'left')), 2),
				'sign' => array_first($linesPayment)['sign'],
			];

		}

		return $left;

	}

	/**
	 * La part au 44586 que prend une part déduite, signée comme elle : au prorata de ce qui reste de la part au 44586 sur
	 * ce qui reste de la part déduite, la dernière prenant le reste. Une part de signe contraire au règlement n'en prend
	 * rien.
	 */
	protected static function takeVatAccruedShare(array &$left, \payment\Payment $ePayment, float $share): float {

		if($share === 0.0 or $ePayment->empty() or isset($left[$ePayment['id']]) === FALSE) {
			return 0.0;
		}

		$line = &$left[$ePayment['id']];

		$oriented = round($line['sign'] * $share, 2);

		if($oriented <= 0.0 or $line['deducted'] <= 0.0) {
			$part = 0.0;
		} else if($oriented >= $line['deducted']) {
			$part = $line['accrued'];
		} else {
			$part = round($line['accrued'] * $oriented / $line['deducted'], 2);
		}

		$part = round(min(max($part, 0.0), $oriented, $line['accrued']), 2);

		$line['accrued'] = round($line['accrued'] - $part, 2);
		$line['deducted'] = round($line['deducted'] - $oriented, 2);

		return round($line['sign'] * $part, 2);

	}

	/**
	 * Les comptes que solde une part déduite, avec leur montant signé comme elle : le 44586 pour la part que la
	 * constatation y a créditée, le 44585 pour le reste, sans montant nul.
	 *
	 * @return list<array{0: \account\Account|\company\GenericAccount, 1: float}>
	 */
	protected function getVatDeductedParts(float $share, float $accrued): array {

		$parts = [];

		if($accrued !== 0.0) {
			$parts[] = [$this->cAccount[\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS], $accrued];
		}

		$rest = round($share - $accrued, 2);

		if($rest !== 0.0) {
			$parts[] = [$this->cAccount[\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS], $rest];
		}

		return $parts;

	}

	/**
	 * isSummed : champ utilisé à l'affichage de précompta pour connaître le total par le filtre utilisé.
	 * Doit sommer les montants du point de vue de l'exploitation, donc la somme sera credit - debit
	 * - si on est sur la caisse enregistreuse = toutes les contreparties à la caisse
	 * - si on est sur des ventes = toutes les contreparties de la banque (permet de sommer même si on n'a pas de contrepartie en banque)
	 */
	protected static function getFecLine(
		\account\Account|\company\GenericAccount $eAccount, string $date, \journal\JournalCode $eCode, string $ecritureLib,
		string $document, string $documentDate, ?string $paymentDate, float $amount, string $type, string $payment, string $compAuxNum, string $compAuxLib,
		?int $number = NULL, ?string $for = NULL, bool $isSummed = TRUE, string $origin = '', string $sortDate = '', ?int $elementId = NULL,
		?float $vatRate = NULL,
	): array {

		// Une classe du plan a 8 caractères au plus (Account::class.size), et la contrepartie suivie du
		// numéro de client est déjà ramenée à 8 là où elle se forme : seul le numéro propre d'un tiers
		// arrive plus long, et il sort entier.
		if($eAccount->empty()) {
			$accountLabel = '';
		} else if(mb_strlen($eAccount['class']) > \account\AccountLabelLib::ACCOUNT_LABEL_SIZE) {
			$accountLabel = $eAccount['class'];
		} else {
			$accountLabel = \account\AccountLabelLib::pad($eAccount['class']);
		}

		return [
			$eCode['code'] ?? '',
			$eCode['name'] ?? '',
			$number, // Utilisé pour l'import (pour rattacher la TVA à son écriture d'origine)
			date('Ymd', strtotime($date)),
			$accountLabel,
			$eAccount->empty() ? '' : $eAccount['description'],
			'', //$compAuxNum, // Pour le moment compAuxNum et compAuxLib sont vides => compta d'engagement
			'', //$compAuxLib,
			$document,
			date('Ymd', strtotime($documentDate)),
			$ecritureLib,
			$type === \journal\Operation::DEBIT ? abs($amount) : 0.0,
			$type === \journal\Operation::CREDIT ? abs($amount) : 0.0,
			'', // EcritureLet
			'', // DateLet
			// ValidDate reprend la date d'écriture : OTF ne tient pas ces écritures, il les propose au logiciel de l'expert-comptable,
			// qui les valide à l'import. Le format suit l'article A47 A-1 du LPF, dont l'information 16 n'est pas de celles qui
			// restent « à blanc si non utilisé »
			date('Ymd', strtotime($date)),
			$amount,
			'EUR',
			$paymentDate !== NULL ? date('Ymd', strtotime($paymentDate)) : NULL, // DateRglt
			$payment,
			$for,
			(int)$isSummed,
			$origin,
			$sortDate,
			$elementId,
			$vatRate,
		];
	}

	/**
	 * Fond la ligne dans une ligne de la pièce de même compte, ou l'y ajoute, et rend le numéro de la
	 * ligne qui la porte. Une ligne de TVA vise ce numéro, jamais celui d'une ligne fondue, qui n'est plus
	 * dans la pièce. Elle ne se fond elle-même que dans une ligne de TVA qui vise la même ligne : c'est la
	 * TVA de deux parts d'un même bien.
	 */
	protected static function mergeFecLineIntoItemData(array &$items, array $fecLine): int|string|null {

		if(empty($fecLine)) {
			return NULL;
		}

		// Une immobilisation est un bien, qui aura sa propre fiche : deux lignes de classe 2 ne se fondent que si elles portent le même bien, c'est-à-dire le même libellé (RatioTransactionLib::getAssets())
		$isAsset = \asset\AssetLib::isAsset($fecLine[self::FEC_COLUMN_ACCOUNT_LABEL]);

		foreach($items as &$item) {
			if(
				$fecLine[self::FEC_COLUMN_ACCOUNT_LABEL] !== '' and // On ne regroupe pas si on n'a pas le numéro de compte
				$item[self::FEC_COLUMN_ACCOUNT_LABEL] === $fecLine[self::FEC_COLUMN_ACCOUNT_LABEL] and
				$item[self::FEC_COLUMN_PAYMENT_METHOD] === $fecLine[self::FEC_COLUMN_PAYMENT_METHOD] and
				$item[self::FEC_COLUMN_OPERATION_NATURE] === $fecLine[self::FEC_COLUMN_OPERATION_NATURE] and
				$item[self::EXTRA_FEC_COLUMN_VAT_RATE] === $fecLine[self::EXTRA_FEC_COLUMN_VAT_RATE] and
				($isAsset === FALSE or $item[self::FEC_COLUMN_DESCRIPTION] === $fecLine[self::FEC_COLUMN_DESCRIPTION])
			) {
				$item[self::FEC_COLUMN_DEBIT] = round($item[self::FEC_COLUMN_DEBIT] + $fecLine[self::FEC_COLUMN_DEBIT], 2);
				$item[self::FEC_COLUMN_CREDIT] = round($item[self::FEC_COLUMN_CREDIT] + $fecLine[self::FEC_COLUMN_CREDIT], 2);
				$item[self::FEC_COLUMN_DEVISE_AMOUNT] = round($item[self::FEC_COLUMN_DEVISE_AMOUNT] + $fecLine[self::FEC_COLUMN_DEVISE_AMOUNT], 2);

				if($item[self::FEC_COLUMN_DEBIT] > 0 and $item[self::FEC_COLUMN_CREDIT] > 0) {

					if($item[self::FEC_COLUMN_DEBIT] > $item[self::FEC_COLUMN_CREDIT]) {

						$item[self::FEC_COLUMN_DEBIT] -= $item[self::FEC_COLUMN_CREDIT];
						$item[self::FEC_COLUMN_CREDIT] = 0.0;
						$item[self::FEC_COLUMN_DEBIT] = round($item[self::FEC_COLUMN_DEBIT], 2);

					} else {

						$item[self::FEC_COLUMN_CREDIT] -= $item[self::FEC_COLUMN_DEBIT];
						$item[self::FEC_COLUMN_DEBIT] = 0.0;
						$item[self::FEC_COLUMN_CREDIT] = round($item[self::FEC_COLUMN_CREDIT], 2);

					}

					$item[self::FEC_COLUMN_DEVISE_AMOUNT] = (($item[self::FEC_COLUMN_DEVISE_AMOUNT] < 0) ? -1 : 1) * max($item[self::FEC_COLUMN_DEBIT], $item[self::FEC_COLUMN_CREDIT]);

				}

				return $item[self::FEC_COLUMN_NUMBER];

			}
		}

		$items[] = $fecLine;

		return $fecLine[self::FEC_COLUMN_NUMBER];

	}

	/** Une ligne de l'avance d'un acompte, que sa finale reprend : le 4191 reçu, le 409 versé, et leur TVA à régulariser au 44587. */
	private static function isDepositAdvanceLine(array $depositItem): bool {

		return (
			\account\AccountLabelLib::isFromClass($depositItem[self::FEC_COLUMN_ACCOUNT_LABEL], \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS) or
			\account\AccountLabelLib::isFromClass($depositItem[self::FEC_COLUMN_ACCOUNT_LABEL], \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS) or
			\account\AccountLabelLib::isFromClass($depositItem[self::FEC_COLUMN_ACCOUNT_LABEL], \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS)
		);

	}

	/**
	 * Inverse les écritures d'acompte pour la reprise
	 */
	protected static function reverseDepositItem(array $depositItem, string $date, string $document, int $elementId): array {


		if(self::isDepositAdvanceLine($depositItem)) {

			$itemTakeover = $depositItem;

			$itemTakeover[self::FEC_COLUMN_DEBIT] = $depositItem[self::FEC_COLUMN_CREDIT];
			$itemTakeover[self::FEC_COLUMN_CREDIT] = $depositItem[self::FEC_COLUMN_DEBIT];
			$itemTakeover[self::FEC_COLUMN_DEVISE_AMOUNT] = -$depositItem[self::FEC_COLUMN_DEVISE_AMOUNT];
			$itemTakeover[self::FEC_COLUMN_DATE] = date('Ymd', strtotime($date));
			$itemTakeover[self::FEC_COLUMN_DOCUMENT] = $document;
			$itemTakeover[self::FEC_COLUMN_DOCUMENT_DATE] = date('Ymd', strtotime($date));
			$itemTakeover[self::FEC_COLUMN_PAYMENT_DATE] = date('Ymd', strtotime($date));
			$itemTakeover[self::EXTRA_FEC_COLUMN_SORT_DATE] = $date;
			$itemTakeover[self::EXTRA_FEC_COLUMN_ELEMENT_ID] = $elementId;

			return $itemTakeover;

		}

		return [];

	}

	/**
	 * La reprise des acomptes d'une finale s'écrit une fois, quel que soit le nombre de ses règlements, et
	 * avec l'un d'eux : celui que l'import a déjà comptabilisé, à défaut le premier rapproché ou mis au
	 * cahier, à défaut le premier réglé. Le choix ne bouge plus dès qu'un règlement est importé, et un
	 * règlement que rien ne rapproche ne la retient pas.
	 *
	 * @param \Collection $cPayment Les règlements de la finale
	 */
	protected static function isDepositTakeoverPayment(\payment\Payment $ePayment, \Collection $cPayment): bool {

		$ePaymentCarrier = new \payment\Payment();
		$keyCarrier = [];

		foreach($cPayment as $ePaymentFinal) {

			if($ePaymentFinal['status'] !== \payment\Payment::PAID) {
				continue;
			}

			$key = [
				($ePaymentFinal['accountingHash'] === NULL),
				($ePaymentFinal['cashflow']->empty() and $ePaymentFinal['cashStatus'] !== \payment\Payment::VALID),
				$ePaymentFinal['paidAt'],
				$ePaymentFinal['id'],
			];

			if($ePaymentCarrier->empty() or ($key <=> $keyCarrier) < 0) {
				$ePaymentCarrier = $ePaymentFinal;
				$keyCarrier = $key;
			}

		}

		return ($ePaymentCarrier->empty() or $ePaymentCarrier->is($ePayment));

	}

	/**
	 * La reprise, par la pièce du document, des acomptes que ses règlements ont écrits dans un exercice antérieur
	 * (FecPaymentLib::isAdvancePayment()), lue au journal : le 4191 reçu ou le 409 versé solde le tiers du document,
	 * et la TVA que la vente a collectée à l'acompte (CGI, art. 269, 2, a) quitte le 44587 contre celle que la facture
	 * collecte, au 44571 ou en attente au 44588, pour ne compter qu'une fois. Un achat n'a déduit aucune taxe sans
	 * facture : la part que l'acompte a payée passe de l'attente au 44566 avec la facture, puisque son règlement est
	 * déjà fait.
	 *
	 * Limite : un second règlement du document passé au cahier de caisse en écarte la pièce à l'engagement
	 * (acceptAccrualDocument()), et la reprise ne s'écrit pas. Le produit et la TVA restent justes, mais le 4191 et le
	 * 411 du client restent ouverts du même montant, qu'une écriture de lettrage solde.
	 */
	protected function generateAdvanceTakeover(
		\Collection $cPayment,
		array $items,
		string $date,
		\journal\JournalCode $eJournalCode,
		string $document,
		string $compAuxLib,
		string $origin,
		\selling\Sale|\selling\Invoice|\invoicing\Invoicing $eDocument,
		bool $isPurchase,
		string $thirdAccount,
		?string $counterpartAccountLabel,
		?string $vatPendingAccount,
		int $nextNumber,
	): array {

		$advanceHashes = self::isDepositDocument($eDocument) ? [] : self::getAdvanceHashes(array_values(array_filter($cPayment->getColumn('accountingHash'))));

		if($advanceHashes === []) {
			return [];
		}

		$depositClass = $isPurchase ? \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS : \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS;

		$cOperation = \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount'])
			->whereHash('IN', $advanceHashes)
			->or(
				fn() => $this->whereAccountLabel('LIKE', $depositClass.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS.'%'),
			)
			->getCollection();

		$deposit = 0.0;
		$vat = 0.0;

		foreach($cOperation as $eOperation) {

			$amount = ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], $depositClass)) {
				$deposit = round($deposit + $amount, 2);
			} else {
				$vat = round($vat + $amount, 2);
			}

		}

		// Un achat porte l'acompte au débit du 409, une vente au crédit du 4191 et sa TVA au débit du 44587
		$deposit = $isPurchase ? $deposit : -$deposit;

		$lines = [];

		if($deposit !== 0.0) {

			$lines[] = [$this->cAccount[$depositClass], $deposit, $isPurchase ? \journal\Operation::CREDIT : \journal\Operation::DEBIT];
			$lines[] = [$this->getThirdAccount($thirdAccount, $counterpartAccountLabel), $deposit, $isPurchase ? \journal\Operation::DEBIT : \journal\Operation::CREDIT];

		}

		if($isPurchase === FALSE and $vat !== 0.0) {

			$lines[] = [$this->cAccount[\account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS], $vat, \journal\Operation::CREDIT];
			$lines[] = [$this->cAccount[$vatPendingAccount ?? \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT], $vat, \journal\Operation::DEBIT];

		}

		if($isPurchase and $vatPendingAccount !== NULL and $deposit !== 0.0 and (float)$eDocument['priceIncludingVat'] !== 0.0) {

			// La taxe que la pièce de la facture met en attente de son règlement, un bien la déduisant dès la facture
			$vatPending = 0.0;

			foreach($items as $item) {
				if(\account\AccountLabelLib::isFromClass($item[self::FEC_COLUMN_ACCOUNT_LABEL], $vatPendingAccount)) {
					$vatPending += $item[self::FEC_COLUMN_DEBIT] - $item[self::FEC_COLUMN_CREDIT];
				}
			}

			$vatPaid = round($vatPending * min(1.0, $deposit / $eDocument['priceIncludingVat']), 2);

			if($vatPaid !== 0.0) {
				$lines[] = [$this->cAccount[$vatPendingAccount], $vatPaid, \journal\Operation::CREDIT];
				$lines[] = [$this->cAccount[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT], $vatPaid, \journal\Operation::DEBIT];
			}

		}

		$number = max([0, ...array_map(fn(array $item) => (int)$item[self::FEC_COLUMN_NUMBER], $items)]);
		$itemsTakeover = [];

		foreach($lines as [$eAccount, $amount, $type]) {

			$itemsTakeover[] = self::getFecLine(
				eAccount    : $eAccount,
				date        : $date,
				eCode       : $eJournalCode,
				ecritureLib : $document,
				document    : $document,
				documentDate: $date,
				paymentDate : NULL,
				amount      : $amount,
				type        : $type,
				payment     : '',
				compAuxNum  : '',
				compAuxLib  : $compAuxLib,
				number      : $this->forImport ? ++$number : $nextNumber,
				isSummed    : FALSE,
				origin      : $origin,
				sortDate    : $date,
				elementId   : $eDocument['id'],
				vatRate     : 0,
			);

		}

		return $itemsTakeover;

	}

	/**
	 * Génère les écritures de reprise des factures d'acompte liées à une facture finale :
	 * inverse l'avance (4191) et sa TVA (44587), et reconnaît le produit (701) de la part acompte
	 * (ventilé sur les comptes des items de la vente sous-jacente). Partagé FecInvoiceLib / FecPaymentLib.
	 */
	protected function generateDepositTakeover(\Collection $cInvoiceDeposit, string $date, string $document, \payment\Payment|\selling\Invoice $eElement, bool $isCashReceipts = FALSE): array {

		$itemsTakeover = [];
		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL);

		foreach($cInvoiceDeposit as $eInvoiceDeposit) {

			[$depositItems, ] = new FecInvoiceLib($this->cAccount, forImport: $this->forImport, eInvoice: $eInvoiceDeposit)->generate();

			// 1. Reprise de l'avance : inverse 4191 / 44587
			foreach($depositItems as $depositItem) {

				$itemTakeover = self::reverseDepositItem($depositItem, $date, $document, $eElement['id']);
				self::mergeFecLineIntoItemData($itemsTakeover, $itemTakeover);

			}

			// 2. Reconnaissance du produit (701) : on ratiote la VENTE sous-jacente (l'acompte n'a pas d'items,
			// son sales pointe vers la même vente que la finale), filtrée par le paiement d'acompte.
			$eDepositPayment = $eInvoiceDeposit['cPayment']->first();

			if($eDepositPayment->empty()) {
				continue;
			}

			$eSale = \selling\Sale::model()
				->select(\selling\SaleElement::getSelection() + [
					'cItem' => \preaccounting\ResumeLib::selectSaleItems(),
					'cPayment' => \payment\PaymentTransactionLib::delegateBySale(),
				])
				->whereId($eDepositPayment['sale'])
				->get();

			if($eSale->empty()) {
				continue;
			}

			$byVat = new RatioTransactionLib($eSale, $this->cAccount, $isCashReceipts, cPayment: $eSale['cPayment'])->filterByPayment($eDepositPayment);

			foreach($byVat as $vatRate => $ratio) {
				foreach($ratio['splitByPayments'] as $ratioByPayment) {
					foreach($ratioByPayment['splitByAccounts'] as $splitByAccount) {

						if($splitByAccount['amountExcludingVat'] === 0.0) {
							continue;
						}

						$eAccount = $this->cAccount[(string)$splitByAccount['account']] ?? new \account\Account();

						$fecDataRevenue = self::getFecLine(
							eAccount    : $eAccount,
							date        : $date,
							eCode       : $eJournalCode,
							ecritureLib : $document,
							document    : $document,
							documentDate: $date,
							paymentDate: $date,
							amount      : $splitByAccount['amountExcludingVat'],
							type        : \journal\Operation::CREDIT,
							payment     : $eDepositPayment['methodName'] ?? '',
							compAuxNum  : '',
							compAuxLib  : '',
							origin      : 'invoice',
							sortDate    : $date,
							elementId   : $eElement['id'],
							vatRate     : $vatRate,
						);

						self::mergeFecLineIntoItemData($itemsTakeover, $fecDataRevenue);

					}
				}
			}

		}

		return $itemsTakeover;
	}

	/**
	 * La TVA que les acomptes d'une finale ont écrite à leur règlement sans passer par une avance (isDepositAdvance()),
	 * lue sur l'écriture que chacun produit, comme la reprise la lit. La finale la retire de la sienne
	 * (RatioTransactionLib::splitByVat()), comme le 44587 qu'elle reprend d'un acompte écrit en avance : sans quoi un
	 * règlement de la finale déduirait de nouveau la TVA de l'acompte, et sa charge en serait diminuée d'autant.
	 */
	protected function getInvoicingDepositVat(\Collection $cInvoicingDeposit): float {

		$vat = 0.0;

		foreach($cInvoicingDeposit as $eInvoicingDeposit) {

			[$depositItems, ] = new FecInvoicingLib($this->cAccount, cInvoicing: new \Collection([$eInvoicingDeposit]), forImport: $this->forImport, withCashPayments: TRUE)->generate();

			if(array_filter($depositItems, fn($depositItem) => self::isDepositAdvanceLine($depositItem)) !== []) {
				continue;
			}

			foreach($depositItems as $depositItem) {

				if(\account\AccountLabelLib::isFromClass($depositItem[self::FEC_COLUMN_ACCOUNT_LABEL], (string)\account\AccountSetting::VAT_CLASS)) {
					$vat += $depositItem[self::FEC_COLUMN_DEVISE_AMOUNT];
				}

			}

		}

		return round($vat, 2);

	}

	/**
	 * La TVA des acomptes d'achat d'une finale à l'engagement qui attend encore au 44589 quand la finale arrive, et ce qui
	 * l'en fait sortir (getPurchaseVatPending()). Chaque règlement d'un acompte daté au plus tard de la finale en a
	 * basculé sa part au 44566 ; le reste se ventile sur les comptes de la finale, au prorata de leur hors taxe par
	 * taux, comme la charge que la reprise reconnaît, et suit leur nature :
	 * - `final` : la part d'un bien, ou de toute la finale quand son émetteur dit sa TVA exigible d'après les débits,
	 *   passe au 44566 à la date de la finale ; un transport sur achats suit les biens de la même finale ;
	 * - `payments` : la part d'une prestation, ou de toute la finale quand son émetteur dit sa TVA exigible à
	 *   l'encaissement, passe avec les règlements qui suivent la finale, dans l'ordre de leur date. Un règlement de la
	 *   finale en bascule la part de ce qu'il paie sur son net, un règlement de l'acompte la part qu'il en aurait
	 *   basculée seul ;
	 * - `override` : les règlements des acomptes datés après la finale, dont la pièce ne bascule que ce que `payments`
	 *   leur donne, rien pour un bien ;
	 * - `cap` : à l'import, ce qui reste à basculer une fois lu ce que les pièces de la chaîne déjà au journal ont
	 *   basculé (getPurchaseDepositVatWritten()), NULL à l'export, qui écrit toute la chaîne d'un coup. L'import
	 *   écrit chaque pièce une fois, dans l'ordre où arrivent les règlements et la finale, et non dans celui de leurs
	 *   dates : sans ce plafond, une finale importée avant un règlement d'acompte qui la précède ferait basculer la
	 *   même TVA deux fois. Ce qui passe au 44566 pour les acomptes ne dépasse ainsi jamais leur TVA ;
	 * - `depositByPayment` : ce que chaque règlement d'acompte basculerait seul, par taux.
	 *
	 * @return array{final: list<array{vatRate: string, account: string, vat: float}>, payments: array<int, list<array{vatRate: string, account: string, vat: float}>>, override: list<int>, cap: ?float, depositByPayment: array<int, array<string, float>>}
	 */
	protected function getPurchaseDepositVatLeft(\invoicing\Invoicing $eInvoicingFinal, \Collection $cInvoicingDeposit): array {

		$schedule = ['final' => [], 'payments' => [], 'override' => [], 'cap' => NULL, 'depositByPayment' => []];

		$eFinancialYearFinal = \financialYear\FinancialYearLib::getFinancialYearForDate($eInvoicingFinal['date'], $this->getFinancialYears());

		if(
			$eInvoicingFinal->isBuyer() === FALSE or
			$eInvoicingFinal['profile'] !== \invoicing\Invoicing::FINAL or
			self::isAccrual($eFinancialYearFinal) === FALSE
		) {
			return $schedule;
		}

		$finalDate = $eInvoicingFinal['date'];
		$getDate = fn(\payment\Payment $ePayment) => self::resolvePaymentDate($ePayment) ?? $finalDate;
		$isSettled = fn(\payment\Payment $ePayment) => ($ePayment['status'] === \payment\Payment::PAID and ($ePayment['cashflow']->notEmpty() or $ePayment['cash']->notEmpty()));

		// Ce qui attend encore à la date de la finale, par taux, et ce que chaque règlement d'acompte postérieur basculerait seul
		$leftByRate = [];
		$events = [];
		$vatDeposits = 0.0;

		foreach($cInvoicingDeposit as $eInvoicingDeposit) {

			$eFinancialYearDeposit = \financialYear\FinancialYearLib::getFinancialYearForDate($eInvoicingDeposit['date'], $this->getFinancialYears());

			if(
				$eInvoicingDeposit['profile'] !== \invoicing\Invoicing::DEPOSIT or
				self::isAccrual($eFinancialYearDeposit) === FALSE or
				self::acceptAccrualDocument($eInvoicingDeposit) === FALSE
			) {
				continue;
			}

			$ratiosDocument = new RatioTransactionLib($eInvoicingDeposit, $this->cAccount, FALSE, cPayment: new \Collection(), isAccrual: TRUE);

			foreach($ratiosDocument->getByVat() as $vatRate => $ratio) {
				if(empty($vatRate) === FALSE) {
					$leftByRate[$vatRate] = round(($leftByRate[$vatRate] ?? 0.0) + $ratio['vat'], 2);
					$vatDeposits = round($vatDeposits + $ratio['vat'], 2);
				}
			}

			$cPaymentDeposit = $eInvoicingDeposit['cPayment']->find($isSettled);

			if($cPaymentDeposit->empty()) {
				continue;
			}

			$ratiosPayment = new RatioTransactionLib($eInvoicingDeposit, $this->cAccount, FALSE, cPayment: $cPaymentDeposit);

			foreach($ratiosPayment->getByVat() as $vatRate => $ratio) {

				if(empty($vatRate)) {
					continue;
				}

				foreach($ratio['splitByPayments'] as $splitByPayment) {

					$ePayment = $splitByPayment['payment'];

					if($ePayment->empty()) {
						continue;
					}

					$vat = round(array_sum(array_column($splitByPayment['splitByAccounts'], 'vat')), 2);
					$date = $getDate($ePayment);

					$schedule['depositByPayment'][$ePayment['id']][$vatRate] = $vat;

					if($date <= $finalDate) {
						$leftByRate[$vatRate] = round(($leftByRate[$vatRate] ?? 0.0) - $vat, 2);
					} else {
						$events[$ePayment['id']] ??= ['date' => $date, 'id' => $ePayment['id'], 'deposit' => []];
						$events[$ePayment['id']]['deposit'][$vatRate] = $vat;
						$schedule['override'][] = $ePayment['id'];
					}

				}

			}

		}

		$schedule['override'] = array_values(array_unique($schedule['override']));

		if($this->forImport) {
			$schedule['cap'] = max(0.0, round($vatDeposits - $this->getPurchaseDepositVatWritten($eInvoicingFinal, $cInvoicingDeposit, $eFinancialYearFinal), 2));
		}

		$leftByRate = array_filter($leftByRate, fn($vat) => $vat > 0.0);

		if($leftByRate === []) {
			return $schedule;
		}

		// La nature se lit sur la finale, l'acompte ne portant qu'une avance au 409
		[$vatPendingAccount, $vatPendingServicePlan] = self::getPurchaseVatPending($eInvoicingFinal, $eFinancialYearFinal);

		$accountsByRate = [];

		foreach($eInvoicingFinal['cLine'] as $eLine) {

			if($eLine->isAccountable() === FALSE or (float)$eLine['netPriceExcludingVat'] === 0.0) {
				continue;
			}

			$vatRate = (string)(float)$eLine['vatRate'];
			$account = (string)$eLine->getAccountNumber();

			$accountsByRate[$vatRate][$account] = round(($accountsByRate[$vatRate][$account] ?? 0.0) + $eLine['netPriceExcludingVat'], 2);

		}

		$hasGoods = FALSE;

		if($vatPendingServicePlan !== NULL) {
			foreach($accountsByRate as $accounts) {
				foreach(array_keys($accounts) as $account) {
					if(\account\AccountLabelLib::isService((string)$account, $vatPendingServicePlan) === FALSE) {
						$hasGoods = TRUE;
					}
				}
			}
		}

		$isAtPayment = function(string $account) use ($vatPendingAccount, $vatPendingServicePlan, $hasGoods): bool {

			if($vatPendingAccount === NULL) {
				return FALSE;
			}

			if($vatPendingServicePlan === NULL) {
				return TRUE;
			}

			// Le transport sur achats (6241) est l'accessoire des biens livrés et suit leur exigibilité ; les autres
			// transports du 624, du personnel ou entre établissements, restent des prestations
			if($hasGoods and \account\AccountLabelLib::isFromClass($account, self::PURCHASE_TRANSPORT_CLASS)) {
				return FALSE;
			}

			return \account\AccountLabelLib::isService($account, $vatPendingServicePlan);

		};

		// Le reliquat de chaque taux ventilé sur les comptes de la finale, le dernier prenant l'arrondi
		$shares = [];

		foreach($leftByRate as $vatRate => $left) {

			$accounts = $accountsByRate[(string)(float)$vatRate] ?? ['' => $left];
			$total = array_sum($accounts);
			$lastAccount = array_key_last($accounts);
			$distributed = 0.0;

			foreach($accounts as $account => $amount) {

				$vat = ($account === $lastAccount or $total <= 0.0) ? round($left - $distributed, 2) : round($left * $amount / $total, 2);
				$distributed = round($distributed + $vat, 2);

				if($vat === 0.0) {
					continue;
				}

				$shares[] = ['vatRate' => (string)$vatRate, 'account' => (string)$account, 'vat' => $vat, 'left' => $left, 'isAtPayment' => $isAtPayment((string)$account)];

			}

		}

		foreach($shares as $share) {
			if($share['isAtPayment'] === FALSE) {
				$schedule['final'][] = ['vatRate' => $share['vatRate'], 'account' => $share['account'], 'vat' => $share['vat']];
			}
		}

		$schedule['final'] = self::capPurchaseDepositVat($schedule['final'], $schedule['cap']);

		// Les règlements de la finale, chacun pour la part de son net qu'il paie. Une finale que ses acomptes soldent
		// entièrement a un net nul : un règlement qui lui arriverait tout de même vaut alors pour toute la facture
		$amountFinal = (float)$eInvoicingFinal['netPriceIncludingVat'];

		if($amountFinal <= 0.0) {
			$amountFinal = (float)$eInvoicingFinal['priceIncludingVat'];
		}

		foreach($eInvoicingFinal['cPayment']->find($isSettled) as $ePayment) {
			$events[$ePayment['id']] ??= ['date' => $getDate($ePayment), 'id' => $ePayment['id'], 'deposit' => []];
			$events[$ePayment['id']]['final'] = ($amountFinal > 0.0) ? (float)$ePayment['amountIncludingVat'] / $amountFinal : 1.0;
		}

		usort($events, fn(array $a, array $b) => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);

		foreach($shares as $share) {

			if($share['isAtPayment'] === FALSE) {
				continue;
			}

			$moved = 0.0;
			$movedByFinal = 0.0;
			$paidFinal = 0.0;

			foreach($events as $event) {

				$vat = 0.0;

				if(isset($event['deposit'][$share['vatRate']])) {
					$vat += round($event['deposit'][$share['vatRate']] * $share['vat'] / $share['left'], 2);
				}

				if(isset($event['final'])) {

					$paidFinal += $event['final'];
					$target = round($share['vat'] * min(1.0, $paidFinal), 2);

					$vat += max(0.0, round($target - $movedByFinal, 2));
					$movedByFinal = $target;

				}

				$vat = min($vat, round($share['vat'] - $moved, 2));

				if($vat <= 0.0) {
					continue;
				}

				$moved = round($moved + $vat, 2);
				$schedule['payments'][$event['id']][] = ['vatRate' => $share['vatRate'], 'account' => $share['account'], 'vat' => $vat];

			}

		}

		return $schedule;

	}

	/** Les parts d'une pièce, limitées à ce qui reste à basculer pour la chaîne, dans leur ordre. */
	private static function capPurchaseDepositVat(array $shares, ?float $cap): array {

		if($cap === NULL) {
			return $shares;
		}

		$capped = [];

		foreach($shares as $share) {

			$vat = min($share['vat'], $cap);
			$cap = round($cap - $vat, 2);

			if($vat > 0.0) {
				$capped[] = ['vat' => $vat] + $share;
			}

		}

		return $capped;

	}

	/**
	 * Ce que les pièces de la chaîne d'une finale et de ses acomptes déjà au journal ont fait passer du 44589 au 44566
	 * pour les acomptes, lu par leurs empreintes : les règlements des acomptes, la pièce de la finale, et les règlements
	 * de la finale, qui basculent aussi la TVA de la finale elle-même, retirée ici par la ventilation de leur pièce.
	 */
	private function getPurchaseDepositVatWritten(\invoicing\Invoicing $eInvoicingFinal, \Collection $cInvoicingDeposit, \financialYear\FinancialYear $eFinancialYearFinal): float {

		// Un règlement entre au journal par sa pièce de banque, sous son empreinte, ou par la pièce de chaque ligne du
		// cahier de caisse qui le porte, sous l'empreinte de la ligne (FecCashLib::generateAccrualSettlementLines())
		$paymentIdsDeposit = [];

		foreach($cInvoicingDeposit as $eInvoicingDeposit) {
			$paymentIdsDeposit = array_merge($paymentIdsDeposit, $eInvoicingDeposit['cPayment']->getIds());
		}

		$paymentIdsFinal = $eInvoicingFinal['cPayment']->getIds();
		$hashesByPayment = $this->getPaymentHashes(array_merge($paymentIdsDeposit, $paymentIdsFinal), [$eInvoicingFinal['cPayment'], ...$cInvoicingDeposit->getColumn('cPayment')]);

		$paymentIdsFinalWritten = array_values(array_filter($paymentIdsFinal, fn(int $paymentId) => ($hashesByPayment[$paymentId] ?? []) !== []));

		$hashes = ($eInvoicingFinal['accountingHash'] === NULL) ? [] : [$eInvoicingFinal['accountingHash']];

		foreach($hashesByPayment as $hashesPayment) {
			$hashes = array_merge($hashes, $hashesPayment);
		}

		if($hashes === []) {
			return 0.0;
		}

		$creditByHash = [];

		foreach(\journal\Operation::model()
			->select(['hash', 'amount'])
			->whereHash('IN', $hashes)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_PENDING_CLASS.'%')
			->whereType(\journal\Operation::CREDIT)
			->getCollection() as $eOperation) {
			$creditByHash[$eOperation['hash']] = round(($creditByHash[$eOperation['hash']] ?? 0.0) + $eOperation['amount'], 2);
		}

		$written = round(array_sum($creditByHash), 2);

		if($paymentIdsFinalWritten === []) {
			return $written;
		}

		// La TVA de la finale que ses règlements ont basculée, comme leur pièce la ventile (generateAccrualPaymentData())
		[$vatPendingAccount, $vatPendingServicePlan] = self::getPurchaseVatPending($eInvoicingFinal, $eFinancialYearFinal);

		$ratios = new RatioTransactionLib(
			$eInvoicingFinal,
			$this->cAccount,
			FALSE,
			cPayment: $eInvoicingFinal['cPayment'],
			itemsDeposit: $this->generateInvoicingDepositTakeover($cInvoicingDeposit, $eInvoicingFinal['date'], (string)$eInvoicingFinal['number'], $eInvoicingFinal, (int)$eInvoicingFinal['id'], isPurchase: TRUE),
			vatDeposit: $this->getInvoicingDepositVat($cInvoicingDeposit),
		);

		foreach($ratios->getByVat() as $vatRate => $ratio) {

			if(empty($vatRate)) {
				continue;
			}

			foreach($ratio['splitByPayments'] as $paymentId => $splitByPayment) {

				if(in_array((int)$paymentId, $paymentIdsFinalWritten, TRUE) === FALSE) {
					continue;
				}

				foreach($splitByPayment['splitByAccounts'] as $splitByAccount) {
					if(self::isVatPendingOnAccount($vatPendingAccount, $vatPendingServicePlan, (string)$splitByAccount['account'])) {
						$written = round($written - $splitByAccount['vat'], 2);
					}
				}

			}

		}

		return max(0.0, $written);

	}

	/**
	 * Les empreintes des pièces qui portent chaque règlement au journal : la sienne, et celles des lignes du cahier de
	 * caisse qui le règlent. L'import d'une ligne pose son empreinte sur la ligne et sur le règlement, qui ne garde
	 * que celle de la dernière : un règlement que le cahier écrit en une ligne par taux n'est vu en entier que par ses
	 * lignes.
	 *
	 * @param \Collection[] $cPaymentList
	 * @return array<int, list<string>>
	 */
	private function getPaymentHashes(array $paymentIds, array $cPaymentList): array {

		$hashesByPayment = [];

		foreach($cPaymentList as $cPayment) {
			foreach($cPayment as $ePayment) {
				$hashesByPayment[$ePayment['id']] ??= [];
				if($ePayment['accountingHash'] !== NULL) {
					$hashesByPayment[$ePayment['id']][] = $ePayment['accountingHash'];
				}
			}
		}

		if($paymentIds === []) {
			return $hashesByPayment;
		}

		$cCash = \cash\Cash::model()
			->select(['payment', 'accountingHash'])
			->wherePayment('IN', $paymentIds)
			->whereAccountingHash('!=', NULL)
			->getCollection();

		foreach($cCash as $eCash) {
			$hashesByPayment[$eCash['payment']['id']][] = $eCash['accountingHash'];
		}

		return $hashesByPayment;

	}

	/**
	 * La finale d'un acompte, par la liste d'acomptes de la finale, que sa reprise lit aussi. La liste est un tableau
	 * JSON que rien ne type : un identifiant peut y être écrit en nombre ou en chaîne, et la recherche prend les deux.
	 */
	protected static function getInvoicingFinalByDeposit(\invoicing\Invoicing $eInvoicingDeposit): \invoicing\Invoicing {

		$id = (int)$eInvoicingDeposit['id'];

		$eInvoicingFinal = \invoicing\Invoicing::model()
			->select(InvoicingLib::getExportSelection())
			->whereProfile(\invoicing\Invoicing::FINAL)
			->where('(JSON_CONTAINS(deposits, \''.$id.'\') OR JSON_CONTAINS(deposits, \'"'.$id.'"\'))')
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->get();

		if($eInvoicingFinal->notEmpty()) {
			InvoicingLib::attachItemsToLines(new \Collection([$eInvoicingFinal]));
		}

		return $eInvoicingFinal;

	}

	/**
	 * Ce que la pièce d'un règlement d'achat fait passer au 44566 de la TVA d'acompte restée au 44589
	 * (getPurchaseDepositVatLeft()), et si elle remplace la bascule que ce règlement ferait seul : le cas d'un
	 * règlement d'acompte daté après sa finale.
	 *
	 * @return array{0: list<array{vatRate: string, account: string, vat: float}>, 1: bool}
	 */
	protected function getPurchaseDepositVatOfPayment(\invoicing\Invoicing $eInvoicing, \payment\Payment $ePayment): array {

		if($eInvoicing['profile'] === \invoicing\Invoicing::FINAL and $eInvoicing['deposits'] !== []) {

			// Relue avec tous ses règlements et les comptes de ses lignes : la pièce d'un règlement peut venir de la banque comme du cahier de caisse
			$cInvoicingFinal = InvoicingLib::getByIds([$eInvoicing['id']]);
			InvoicingLib::attachItemsToLines($cInvoicingFinal);

			$schedule = $this->getPurchaseDepositVatLeft($cInvoicingFinal->first(), InvoicingLib::getByIds($eInvoicing['deposits']));

			return [self::capPurchaseDepositVat($schedule['payments'][$ePayment['id']] ?? [], $schedule['cap']), FALSE];

		}

		if($eInvoicing['profile'] === \invoicing\Invoicing::DEPOSIT) {

			$eInvoicingFinal = self::getInvoicingFinalByDeposit($eInvoicing);

			if($eInvoicingFinal->empty()) {
				return [[], FALSE];
			}

			$schedule = $this->getPurchaseDepositVatLeft($eInvoicingFinal, InvoicingLib::getByIds($eInvoicingFinal['deposits']));

			if(in_array($ePayment['id'], $schedule['override'], TRUE)) {
				return [self::capPurchaseDepositVat($schedule['payments'][$ePayment['id']] ?? [], $schedule['cap']), TRUE];
			}

			// À l'import, un règlement que la date range avant la finale ne bascule pas plus que ce que la chaîne n'a pas
			// encore basculé : la pièce de la finale a pu entrer au journal avant lui
			$vatByRate = $schedule['depositByPayment'][$ePayment['id']] ?? [];

			if($schedule['cap'] !== NULL and round(array_sum($vatByRate), 2) > $schedule['cap']) {

				$shares = [];

				foreach($vatByRate as $vatRate => $vat) {
					$shares[] = ['vatRate' => (string)$vatRate, 'account' => '', 'vat' => $vat];
				}

				return [self::capPurchaseDepositVat($shares, $schedule['cap']), TRUE];

			}

			return [[], FALSE];

		}

		return [[], FALSE];

	}

	/**
	 * Les lignes qui font passer du 44589 au compte de taxe de chaque compte de la finale ce que
	 * getPurchaseDepositVatLeft() en fait sortir, dans la pièce qui les porte.
	 */
	protected function generatePurchaseDepositVatLines(array $shares, string $date, \journal\JournalCode $eJournalCode, string $document, string $documentDate, ?string $paymentDate, string $paymentName, string $compAuxLib, string $origin, int $elementId, ?int &$number = NULL, ?int $nextNumber = NULL): array {

		$items = [];

		foreach($shares as ['vatRate' => $vatRate, 'account' => $account, 'vat' => $vat]) {

			$eAccount = $this->cAccount[$account] ?? new \account\Account();

			if($eAccount->notEmpty() and $eAccount['vatClass'] !== NULL) {
				$eAccountVat = $this->cAccount[$eAccount['vatClass']] ?? new \account\Account();
			} else {
				$eAccountVat = $this->cAccount[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT];
			}

			foreach([
				[$this->cAccount[\account\AccountSetting::VAT_BUY_PENDING_CLASS], \journal\Operation::CREDIT],
				[$eAccountVat, \journal\Operation::DEBIT],
			] as [$eAccountLine, $type]) {

				self::mergeFecLineIntoItemData($items, self::getFecLine(
					eAccount    : $eAccountLine,
					date        : $date,
					eCode       : $eJournalCode,
					ecritureLib : $document,
					document    : $document,
					documentDate: $documentDate,
					paymentDate : $paymentDate,
					amount      : $vat,
					type        : $type,
					payment     : $paymentName,
					compAuxNum  : '',
					compAuxLib  : $compAuxLib,
					number      : ($number !== NULL and $this->forImport) ? ++$number : $nextNumber,
					isSummed    : FALSE,
					origin      : $origin,
					sortDate    : $date,
					elementId   : $elementId,
					vatRate     : (float)$vatRate,
				));

			}

		}

		return $items;

	}

	/**
	 * Reprise des factures électroniques d'acompte liées à une finale (invoicing) :
	 * inverse l'avance (4191) et sa TVA à régulariser (44587), et reconnaît le produit (701) de la
	 * part acompte, ventilé sur les comptes produits de la FINALE (les lignes d'acompte n'ont qu'un
	 * libellé « Acompte » sans compte produit). La finale étant transcrite au montant PLEIN (norme B4),
	 * la finale ne book que le net (le "manque" est ignoré par RatioTransactionLib) et la reprise
	 * complète le produit. $elementId = id du payment (import) ou de l'invoicing (document).
	 */
	protected function generateInvoicingDepositTakeover(\Collection $cInvoicingDeposit, string $date, string $document, \invoicing\Invoicing $eInvoicingFinal, int $elementId, bool $isPurchase = FALSE, bool $isCashReceipts = FALSE): array {

		$itemsTakeover = [];
		$eJournalCode = \journal\JournalCodeLib::askByCode($isPurchase ? \journal\JournalSetting::JOURNAL_CODE_BUY : \journal\JournalSetting::JOURNAL_CODE_SELL);

		// Comptes produits de la finale groupés par taux de TVA (pour ventiler le produit repris), avec les règles
		// de RatioTransactionLib : un achat sans TVA récupérable porte sa TVA en charge, sous le seul taux 0, et
		// le livre des recettes ne connaît que le compte d'achats et le compte de ventes
		$isVatIncludedInCharge = (
			$isPurchase and
			\structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $eInvoicingFinal['date']) === FALSE
		);

		$finalAccountsByRate = [];
		foreach($eInvoicingFinal['cLine'] as $eLine) {
			if($eLine->isAccountable() === FALSE or (float)$eLine['netPriceExcludingVat'] === 0.0) {
				continue;
			}
			if($isVatIncludedInCharge) {
				$rate = '0';
				$amount = $eLine['netPriceExcludingVat'] * (1 + $eLine['vatRate'] / 100);
			} else {
				$rate = (string)(float)$eLine['vatRate'];
				$amount = $eLine['netPriceExcludingVat'];
			}
			if($isCashReceipts) {
				$shares = [[$isPurchase ? \account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS : \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS, $amount]];
			} else {
				$shares = $eLine->getAccountShares($amount);
			}
			foreach($shares as [$account, $amountShare]) {
				$account = (string)$account;
				$finalAccountsByRate[$rate][$account] = round(($finalAccountsByRate[$rate][$account] ?? 0.0) + $amountShare, 2);
			}
		}

		foreach($cInvoicingDeposit as $eDeposit) {

			// 1. Régénère le FEC de l'acompte (via FecInvoicingLib => RatioTransactionLib, LA référence de calcul)
			// et inverse 4191 / 44587. Le HT à reprendre par taux = débit(4191) - crédit(44587) des lignes reversées.
			[$depositItems, ] = new FecInvoicingLib($this->cAccount, cInvoicing: new \Collection([$eDeposit]), forImport: $this->forImport, withCashPayments: TRUE)->generate();

			$repriseHtByRate = [];
			$paymentMethod = '';

			foreach($depositItems as $depositItem) {
				$itemTakeover = self::reverseDepositItem($depositItem, $date, $document, $elementId);
				if($itemTakeover === []) {
					continue;
				}
				$paymentMethod = $itemTakeover[self::FEC_COLUMN_PAYMENT_METHOD];
				self::mergeFecLineIntoItemData($itemsTakeover, $itemTakeover);

				$rate = (string)(float)$itemTakeover[self::EXTRA_FEC_COLUMN_VAT_RATE];
				$repriseHtByRate[$rate] = round(($repriseHtByRate[$rate] ?? 0.0) + $itemTakeover[self::FEC_COLUMN_DEBIT] - $itemTakeover[self::FEC_COLUMN_CREDIT], 2);
			}

			// 2. Reconnaissance du produit : HT repris (par taux) ventilé sur les comptes produits de la finale du même taux
			foreach($repriseHtByRate as $rate => $ht) {

				if($ht === 0.0) {
					continue;
				}

				// débit(tiers) - crédit(44587) des lignes reversées = +HT (OUT) / -HT (IN) ; le sens vient de $isPurchase
				$ht = abs($ht);

				$accounts = $finalAccountsByRate[$rate] ?? [];
				$totalHt = array_sum($accounts);

				if($totalHt <= 0.0) { // Aucun compte produit au taux => tout sur un compte vide (compte manquant)
					$accounts = ['' => $ht];
					$totalHt = $ht;
				}

				$distributed = 0.0;
				$lastAccount = array_key_last($accounts);

				foreach($accounts as $account => $accountHt) {

					if($account !== $lastAccount) {
						$amount = round($ht * $accountHt / $totalHt, 2);
						$distributed = round($distributed + $amount, 2);
					} else {
						$amount = round($ht - $distributed, 2);
					}

					if($amount === 0.0) {
						continue;
					}

					$eAccount = $this->cAccount[$account] ?? new \account\Account();

					$fecDataRevenue = self::getFecLine(
						eAccount    : $eAccount,
						date        : $date,
						eCode       : $eJournalCode,
						ecritureLib : $document,
						document    : $document,
						documentDate: $date,
						paymentDate: $date,
						amount      : $amount,
						type        : $isPurchase ? \journal\Operation::DEBIT : \journal\Operation::CREDIT, // reprise de produit ou de charge
						payment     : $paymentMethod,
						compAuxNum  : '',
						compAuxLib  : '',
						origin      : 'invoicing',
						sortDate    : $date,
						elementId   : $elementId,
						vatRate     : (float)$rate,
					);

					self::mergeFecLineIntoItemData($itemsTakeover, $fecDataRevenue);

				}

			}

		}

		return $itemsTakeover;
	}

}

?>
