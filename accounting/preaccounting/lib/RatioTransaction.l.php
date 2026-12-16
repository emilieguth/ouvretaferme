<?php
namespace preaccounting;

class RatioTransactionLib extends RatioLib {

	private \Collection $cPayment;
	private string $taxes;
	/**
	 * Item peut être une collection d'Items (origine : Sale / Invoice)
	 * ou une collection de Lines (origine : Invoicing)
	 */
	private \Collection $cItem;
	private bool $isVatIncludedInCharge = FALSE;
	/** @var array<int, float> la part de chaque remboursement qui rend la somme choisie (`\payment\OverpaidLib::getRefundedByPayment()`) */
	private array $refundedByPayment = [];
	private float $refundedPaid = 0.0;

	public function __construct(
		private \selling\Sale|\selling\Invoice|\invoicing\Invoicing $e,
		private \Collection $cAccount = new \Collection(),
		private bool $isCashReceipt = FALSE,
		?\Collection $cPayment = NULL,
		private array $itemsDeposit = [], // Les écritures des factures d'acomptes liées à l'élément courant
		private float $vatDeposit = 0.0, // La TVA que ses acomptes ont écrite sans avance, à leur règlement (FecLib::getInvoicingDepositVat())
		private bool $settleRemainder = FALSE, // Le reliquat impayé est soldé en écart : le dernier règlement porte tout le vendu
		private bool $isAccrual = FALSE, // Engagement : sans aucun règlement, tout le dû est ventilé comme reliquat, il est porté par le tiers
		private bool $isDepositIncluded = FALSE, // Engagement : le dû d'une facture compte ses acomptes, dont les règlements sont lus avec les siens
		private bool $splitAssets = FALSE, // Achat : chaque bien a sa propre écriture, au lieu d'une par compte (getAssets())
		private bool $splitPeriods = FALSE, // Achat : chaque compte porte aussi sa part de chaque période de ligne (getPeriod())
		private bool $isAdvance = FALSE, // Le règlement d'un document daté après son exercice : il s'écrit comme une facture d'acompte (FecPaymentLib::isAdvancePayment())
	) {

		// Les deux découpages se posent sur la même entrée de compte, et aucun appelant ne les demande ensemble
		if($splitAssets and $splitPeriods) {
			throw new \InvalidArgumentException('splitAssets and splitPeriods cannot be combined');
		}

		$e->expects(['vatByRate', 'priceIncludingVat', 'priceExcludingVat', 'paymentAmount']);

		if($e instanceof \selling\Invoice) {

			$e->expects(['cItem', 'cSale']);
			$this->taxes = $e['taxes'];
			$this->cItem = $e['cItem'];

		} else if($e instanceof \selling\Sale) {

			$e->expects(['cItem']);
			$this->taxes = $e['taxes'];
			$this->cItem = $e['cItem'];

		} else if($e instanceof \invoicing\Invoicing) {

			$e->expects(['cLine', 'date']);
			$this->taxes = \selling\Sale::EXCLUDING;
			$this->cItem = $e['cLine']->find(fn(\invoicing\Line $eLine) => $eLine->isAccountable());

		}

		if($cPayment === NULL) {

			$this->cPayment = \payment\PaymentTransactionLib::getAll($e, selection: \payment\Payment::getSelection() + [
				'cashflow' => ['id', 'date', 'amount', 'account' => ['accountNumber']],
				'methodWallet' => ['amount', 'source'],
				], index: 'id');

		} else {

			$this->cPayment = $cPayment;

		}

		$this->cPayment->sort([
			'id' => SORT_ASC
		]);

		// Ce que les règlements négatifs rendent de la somme choisie (`\payment\OverpaidLib`), un pourboire, une somme
		// versée en cagnotte ou « à rendre », ne retire rien à la vente : leur part du trop-perçu, négative, reprend ce
		// que le choix a crédité. Seul ce qu'un remboursement rend au-delà revient sur la vente. Une pièce que le choix
		// ne concerne pas, une facture électronique ou un achat, n'en a aucun, ni une pièce lue sans ses règlements
		// (les créances de la clôture)
		if(
			($e instanceof \selling\Sale or $e instanceof \selling\Invoice) and
			$this->cPayment->notEmpty()
		) {

			// La part d'un remboursement dépend de ceux d'avant, et le montant payé du document de tous : un appelant qui
			// ne passe que le règlement qu'il écrit (`FecCashLib::generateSellingLines()`) ne suffit pas à les dire
			$cPaymentAll = ($cPayment === NULL or $e['overpaidAllocation'] === NULL or $e['overpaidAllocation'] === \selling\Sale::GAP) ?
				$this->cPayment :
				\payment\PaymentTransactionLib::getAll($e, ['id', 'status', 'amountIncludingVat'], index: 'id');

			$this->refundedByPayment = \payment\OverpaidLib::getRefundedByPayment($e, $cPaymentAll);

			foreach(array_keys($this->refundedByPayment) as $paymentId) {
				$this->refundedPaid -= $cPaymentAll[$paymentId]['amountIncludingVat'];
			}

			$this->refundedPaid = round($this->refundedPaid, 2);

		}

		$this->splitByVat();
		$this->splitByPayments();
		$this->splitByAccounts();

	}

	public function filterByPayment(\payment\Payment $ePayment): array {

		$ePayment->expects(['id']);

		$ratiosByVat = [];

		foreach($this->byVat as $rate => $byVat) {

			$splitByPaymentFiltered = array_filter($byVat['splitByPayments'], fn($key) => $key === $ePayment['id'], ARRAY_FILTER_USE_KEY);

			$byVat['splitByPayments'] = $splitByPaymentFiltered;

			$ratiosByVat[$rate] = $byVat;

		}

		return $ratiosByVat;

	}

	public function getOverpayment(): array {

		return $this->overpayment;

	}

	public function filter(\payment\Payment $ePaymentFilter, \payment\Method $eMethodFilter): RatioLib {

		if($ePaymentFilter->empty() and $eMethodFilter->empty()) {
			return $this;
		}

		foreach($this->byVat as &$ratios) {
			foreach($ratios['splitByPayments'] as $keyPayment => &$payment) {

				// Le reliquat impayé d'une vente partiellement réglée est porté par un règlement
				// vide (cf. getPayments()) : il ne correspond à aucun filtre
				if($payment['payment']->empty()) {
					unset($ratios['splitByPayments'][$keyPayment]);
				} else if($ePaymentFilter->notEmpty() and $payment['payment']->is($ePaymentFilter) === FALSE) {
					unset($ratios['splitByPayments'][$keyPayment]);
				} else if($eMethodFilter->notEmpty() and $payment['payment']['method']->notEmpty() and $payment['payment']['method']->is($eMethodFilter) === FALSE) {
					unset($ratios['splitByPayments'][$keyPayment]);
				}

			}
		}

		return $this;

	}

	protected function splitByVat(): void {

		// Calcul du montant déjà comptabilisé au titre des acomptes (à déduire de la comptabilisation de la facture finale) :
		// la TVA à régulariser que la reprise solde, ou celle qu'un acompte sans avance a écrite à son règlement
		$sumVatDeposit = -$this->vatDeposit;

		foreach($this->itemsDeposit as $itemDeposit) {
			if(str_starts_with($itemDeposit[FecLib::FEC_COLUMN_ACCOUNT_LABEL], \account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS)) {
				$sumVatDeposit += $itemDeposit[FecLib::FEC_COLUMN_DEVISE_AMOUNT];
			}
		}

		$base = $this->isOverpaid() ? $this->getPaymentAmount() : $this->e['priceIncludingVat'];

		foreach($this->e['vatByRate'] as ['vatRate' => $vatRate, 'amount' => $amount, 'vat' => $vat]) {

			$amountIncludingVat = match($this->taxes) {
				\selling\Sale::EXCLUDING => round($amount + $vat, 2),
				\selling\Sale::INCLUDING => $amount
			};

			$amountExcludingVat = match($this->taxes) {
				\selling\Sale::EXCLUDING => $amount,
				\selling\Sale::INCLUDING => round($amount - $vat, 2)
			};

			if((float)$amountExcludingVat === 0.0) {
				continue;
			}

			$this->byVat[(string)$vatRate] = [
				'vatRate' => (float)$vatRate,
				'amountIncludingVat' => $amountIncludingVat,
				'amountExcludingVat' => $amountExcludingVat,
				'part' => $amountIncludingVat / $base,
				'vat' => $vat + $sumVatDeposit * $amountIncludingVat / $base,
				'splitByPayments' => []
			];
		}

		if($this->isOverpaid()) {

			$amount = round($this->getPaymentAmount() - $this->e['priceIncludingVat'], 2);

			$this->overpayment = [
				'amount' => $amount,
				'splitByPayments' => []
			];

		}

		if(
			$this->isPurchase() and
			\structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $this->e['date']) === FALSE
		) {
			$this->includeVatInCharge();
		}

		ksort($this->byVat);

	}

	private function includeVatInCharge(): void {

		$this->isVatIncludedInCharge = TRUE;

		if($this->byVat === []) {
			return;
		}

		$amountIncludingVat = round(array_sum(array_column($this->byVat, 'amountIncludingVat')), 2);

		$this->byVat = [
			'0' => [
				'vatRate' => 0.0,
				'amountIncludingVat' => $amountIncludingVat,
				'amountExcludingVat' => $amountIncludingVat,
				'part' => array_sum(array_column($this->byVat, 'part')),
				'vat' => 0.0,
				'splitByPayments' => []
			]
		];

	}

	protected function splitByPayments(): void {

		$payments = $this->getPayments();

		$calculatedVat = [];

		foreach($payments as $paymentId => $payment) {

			$lastVatRate = array_key_last($this->byVat);

			$calculatedAmountIncludingVat = 0.0;

			foreach($this->byVat as $vatRate => $vatValues) {

				$calculatedVat[$vatRate] ??= 0.0;

				if($vatRate !== $lastVatRate) {

					$amountIncludingVat = round($payment['part'] * $vatValues['amountIncludingVat'], 2);
					$calculatedAmountIncludingVat += $amountIncludingVat;

				} else {

					// Le montant vendu avec ce mode de règlement moins ce qui a déjà été calculé, au centime comme les autres taux
					$amountIncludingVat = round($payment['amountSold'] - $calculatedAmountIncludingVat, 2);

				}

				if($payment['vatRemainder']) {

					// La TVA restant à affecter
					$vat = round($vatValues['vat'] - $calculatedVat[$vatRate], 2);

				} else {

					$vat = round($payment['part'] * $vatValues['vat'], 2);
					$calculatedVat[$vatRate] += $vat;

				}

				$this->byVat[$vatRate]['splitByPayments'][$paymentId] = [
					'payment' => $payment['payment'] ?? new \payment\Payment(),
					'wallet' => $payment['wallet'] ?? new \payment\Wallet(),
					'amountIncludingVat' => $amountIncludingVat,
					'amountExcludingVat' => round($amountIncludingVat - $vat, 2),
					'vat' => $vat,
				];

				if($this->overpayment) {
					$this->overpayment['splitByPayments'][$paymentId] = round($payment['amount'] - $payment['amountSold'], 2);
				}

			}

		}

	}

	protected function splitByAccounts(): void {

		if($this->cAccount->empty()) {
			return;
		}

		$accounts = $this->getAccounts($this->byVat);

		foreach($this->byVat as $vatRate => $vatValues) {

			$vatAccounts = $accounts[$vatRate] ?? [];

			if(empty($vatAccounts)) {
				throw new \IntegrityException('Vat rate '.$vatRate.' carried by vatByRate has no line to split on');
			}

			$lastKey = array_key_last($vatAccounts);

			foreach($vatValues['splitByPayments'] as $paymentId => $payment) {

				$calculatedAmountExcludingVat = 0.0;

				foreach($vatAccounts as $key => $entry) {

					$accountAmount = round($entry['amount'], 2);

					$ratio = $accountAmount / $vatValues['amountExcludingVat'];

					if($key !== $lastKey) {

						$amountExcludingVat = round($payment['amountExcludingVat'] * $ratio, 2);
						$calculatedAmountExcludingVat += $amountExcludingVat;

					} else {

						// Le HT restant à affecter sur ce paiement
						$amountExcludingVat = round($payment['amountExcludingVat'] - $calculatedAmountExcludingVat, 2);

					}

					$this->byVat[$vatRate]['splitByPayments'][$paymentId]['splitByAccounts'] ??= [];
					$this->byVat[$vatRate]['splitByPayments'][$paymentId]['splitByAccounts'][$key] = [
						'account' => $entry['account'],
						'description' => NULL,
						'amountExcludingVat' => $amountExcludingVat
					];

				}

			}

			// Calcul de la TVA
			foreach($this->byVat[$vatRate]['splitByPayments'] as $paymentId => $payment) {

				$lastKey = array_key_last($payment['splitByAccounts']);
				$calculatedVat = 0.0;

				foreach($payment['splitByAccounts'] as $key => $account) {

					if($key !== $lastKey) {

						$vat = \util\AmountUi::vatFromExcluding($account['amountExcludingVat'], $vatValues['vatRate']);
						$calculatedVat += $vat;

					} else {

						// La TVA restant à affecter
						$vat = round($payment['vat'] - $calculatedVat, 2);

					}

					$this->byVat[$vatRate]['splitByPayments'][$paymentId]['splitByAccounts'][$key]['vat'] = $vat;

				}

			}

			// Les biens d'un compte se partagent ce qu'il a reçu, une fois ses montants arrondis : un arrondi
			// par bien changerait le total du compte, que les ventilations sans `splitAssets` (règlement,
			// cahier de caisse, clôtures) lisent pour solder le 404 de la pièce
			foreach($this->byVat[$vatRate]['splitByPayments'] as $paymentId => $payment) {

				$splitByAccounts = [];

				foreach($payment['splitByAccounts'] as $key => $entry) {

					if($this->splitPeriods) {
						$entry['periods'] = self::splitByPeriods($entry, $vatAccounts[$key]['periods']);
					}

					if($vatAccounts[$key]['assets'] === []) {
						$splitByAccounts[$key] = $entry;
					} else {
						$splitByAccounts += self::splitByAssets($entry, $vatAccounts[$key]['assets']);
					}

				}

				$this->byVat[$vatRate]['splitByPayments'][$paymentId]['splitByAccounts'] = $splitByAccounts;

			}

		}

	}

	/**
	 * Le HT et la TVA d'un compte répartis entre ses biens au prorata de leurs lignes, le dernier bien
	 * prenant le reste : la somme des parts est celle du compte, au centime.
	 *
	 * @param array<string, array{description: string, amount: float}> $assets par clé de bien
	 * @return array<string, array{account: string, description: string, amountExcludingVat: float, vat: float}>
	 */
	private static function splitByAssets(array $entry, array $assets): array {

		// Arrondi : des montants qui s'annulent laissent une somme flottante de l'ordre de 1e-14, qui
		// échapperait à la comparaison à zéro et ferait un prorata de 1e15
		$total = round(array_sum(array_column($assets, 'amount')), 4);
		$lastKey = array_key_last($assets);

		$split = [];
		$distributedExcludingVat = 0.0;
		$distributedVat = 0.0;

		foreach($assets as $key => $asset) {

			if($key === $lastKey) {
				$amountExcludingVat = round($entry['amountExcludingVat'] - $distributedExcludingVat, 2);
				$vat = round($entry['vat'] - $distributedVat, 2);
			} else {

				// Des lignes qui s'annulent dans un même compte ne donnent aucun prorata : le dernier bien porte tout
				$ratio = ($total === 0.0) ? 0.0 : $asset['amount'] / $total;

				$amountExcludingVat = round($entry['amountExcludingVat'] * $ratio, 2);
				$vat = round($entry['vat'] * $ratio, 2);

				$distributedExcludingVat = round($distributedExcludingVat + $amountExcludingVat, 2);
				$distributedVat = round($distributedVat + $vat, 2);

			}

			$split[$key] = [
				'account' => $entry['account'],
				'description' => $asset['description'],
				'amountExcludingVat' => $amountExcludingVat,
				'vat' => $vat,
			];

		}

		return $split;

	}

	/**
	 * Le HT d'un compte réparti entre les périodes de ses lignes au prorata de leurs montants, le dernier prenant le
	 * reste, comme `splitByAssets()` : la somme des parts est celle du compte, au centime, et le découpage ne change
	 * rien à ce que reçoit le compte. Une part sans période garde des bornes nulles.
	 *
	 * @param array<string, array{startDate: ?string, endDate: ?string, amount: float}> $periods par clé de période
	 * @return array<string, array{startDate: ?string, endDate: ?string, amountExcludingVat: float}>
	 */
	private static function splitByPeriods(array $entry, array $periods): array {

		// Le reste de l'arrondi va à la dernière période dans l'ordre des dates, quel que soit l'ordre des lignes : la clé
		// `début|fin` se trie comme ses dates, et la part sans période (clé vide) passe en tête
		ksort($periods, SORT_STRING);

		// Arrondi : des montants qui s'annulent laissent une somme flottante de l'ordre de 1e-14 (splitByAssets())
		$total = round(array_sum(array_column($periods, 'amount')), 4);
		$lastKey = array_key_last($periods);

		$split = [];
		$distributed = 0.0;

		foreach($periods as $key => $period) {

			if($key === $lastKey) {
				$amountExcludingVat = round($entry['amountExcludingVat'] - $distributed, 2);
			} else {

				// Des lignes qui s'annulent dans un même compte ne donnent aucun prorata : la dernière période porte tout
				$ratio = ($total === 0.0) ? 0.0 : $period['amount'] / $total;

				$amountExcludingVat = round($entry['amountExcludingVat'] * $ratio, 2);
				$distributed = round($distributed + $amountExcludingVat, 2);

			}

			$split[$key] = [
				'startDate' => $period['startDate'],
				'endDate' => $period['endDate'],
				'amountExcludingVat' => $amountExcludingVat,
			];

		}

		return $split;

	}

	/**
	 * La période que paie une ligne d'une facture reçue : la sienne (BG-26), sinon celle de la facture (BG-14), sinon
	 * aucune. Une ligne qui porte sa période décrit sa prestation plus exactement que la facture entière
	 * (`financialYear\ClosingDeferralLib::getSupplierInvoices()` dit le fondement). Une vente n'en a pas.
	 *
	 * @return ?array{0: string, 1: string}
	 */
	private function getPeriod(\selling\Item|\invoicing\Line $e): ?array {

		// La réception pose les deux bornes ensemble ou aucune (`pdp\SuperpdpBuilderLib::getLinePeriod()`)
		if($e instanceof \invoicing\Line and $e['periodStartDate'] !== NULL) {
			return [$e['periodStartDate'], $e['periodEndDate']];
		}

		return $this->getHeaderPeriod();

	}

	/** La période de la facture reçue (BG-14), quand elle porte ses deux bornes. */
	private function getHeaderPeriod(): ?array {

		if($this->e instanceof \invoicing\Invoicing and $this->e['periodStartDate'] !== NULL and $this->e['periodEndDate'] !== NULL) {
			return [$this->e['periodStartDate'], $this->e['periodEndDate']];
		}

		return NULL;

	}

	/** Ajoute un montant au poids d'une période dans l'entrée d'un compte, en poids brut à quatre décimales comme le compte. */
	private static function addPeriod(array &$account, ?array $period, float $amount): void {

		[$startDate, $endDate] = $period ?? [NULL, NULL];
		$key = ($period === NULL) ? '' : $startDate.'|'.$endDate;

		$account['periods'][$key] ??= ['startDate' => $startDate, 'endDate' => $endDate, 'amount' => 0.0];
		$account['periods'][$key]['amount'] = round($account['periods'][$key]['amount'] + $amount, 4);

	}

	private function isPurchase(): bool {
		return $this->e instanceof \invoicing\Invoicing and $this->e->isBuyer();
	}

	/**
	 * Les montants à ventiler, par taux puis par numéro de compte. Quand `splitAssets` est posé, un compte
	 * d'immobilisation porte aussi ses biens (getAssets()), avec le montant de leurs lignes, qui ne sert
	 * qu'à répartir entre eux ce que le compte reçoit (splitByAssets()).
	 *
	 * @return array<string, array<int|string, array{account: string, amount: float, assets: array<string, array{description: string, amount: float}>}>>
	 */
	protected function getAccounts(array $byVatReference): array {

		$accounts = [];

		// Une facture d'acompte écrite en avance, ou un acompte sans facture ; l'acompte d'un achat au livre des recettes suit
		// la branche d'un achat
		if($this->isAdvance or FecLib::isDepositAdvance($this->e['profile'], $this->isPurchase(), $this->isCashReceipt)) {

			// Avance reçue (client, OUT / 4191) ou versée (fournisseur, IN / 409)
			$depositAccount = $this->isPurchase()
				? \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS
				: \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS;

			foreach($byVatReference as $vatRate => $byVat) {

				$accounts[$vatRate] ??= [];
				$accounts[$vatRate][$depositAccount] ??= ['account' => $depositAccount, 'amount' => 0.0, 'assets' => [], 'periods' => []];
				$accounts[$vatRate][$depositAccount]['amount'] = round($accounts[$vatRate][$depositAccount]['amount'] + $byVat['amountExcludingVat'], 4);

				if($this->splitPeriods) {
					self::addPeriod($accounts[$vatRate][$depositAccount], $this->getHeaderPeriod(), $byVat['amountExcludingVat']);
				}

			}

		} else {

			$assets = $this->splitAssets ? $this->getAssets() : [];

			foreach($this->cItem as $e) {

				if($e['netPriceExcludingVat'] === 0.0) {
					continue;
				}

				$vatRate = $this->isVatIncludedInCharge ? '0' : (string)$e['vatRate'];

				// La ventilation de TVA fait foi sur les montants, les lignes seulement sur leur
				// répartition : un taux qu'elle ne porte pas n'a rien à ventiler. Une facture finale
				// intégralement couverte par ses acomptes est dans ce cas, ses lignes décrivant une
				// marchandise que ses totaux ramènent à zéro.
				if(isset($byVatReference[$vatRate]) === FALSE) {
					continue;
				}

				$accounts[$vatRate] ??= [];

				$amount = $this->isVatIncludedInCharge ? $e['netPriceExcludingVat'] * (1 + $e['vatRate'] / 100) : $e['netPriceExcludingVat'];

				foreach($this->getShares($e, $amount) as [$eItemAccount, $account, $amountShare]) {

					$accounts[$vatRate][$account] ??= ['account' => $account, 'amount' => 0.0, 'assets' => [], 'periods' => []];
					$accounts[$vatRate][$account]['amount'] = round($accounts[$vatRate][$account]['amount'] + $amountShare, 4);

					// Une part de frais va au compte du bien, mais elle paie la prestation de sa ligne : elle en garde la période
					if($this->splitPeriods) {
						self::addPeriod($accounts[$vatRate][$account], $this->getPeriod($e), $amountShare);
					}

					if($this->splitAssets and array_key_exists($eItemAccount['id'], $assets)) {

						[$key, $description] = $assets[$eItemAccount['id']];

						$accounts[$vatRate][$account]['assets'][$key] ??= ['description' => $description, 'amount' => 0.0];
						$accounts[$vatRate][$account]['assets'][$key]['amount'] = round($accounts[$vatRate][$account]['assets'][$key]['amount'] + $amountShare, 4);

					}

				}

			}

		}


		// Redressement des montants HT des comptes par rapport au montant réel de TVA attendu
		foreach($accounts as $vatRate => $accountByVat) {

			$vatReference = $byVatReference[$vatRate]['amountExcludingVat'];
			$vatCalculated = array_sum(array_column($accountByVat, 'amount'));

			$ratio = $vatReference / $vatCalculated;

			$distribute = $vatReference;

			$lastKey = array_key_last($accountByVat);

			foreach($accountByVat as $key => $entry) {

				if($key !== $lastKey) {

					$amount = round($entry['amount'] * $ratio, 2);
					$accounts[$vatRate][$key]['amount'] = $amount;

					$distribute = round($distribute - $amount, 2);

				} else {
					$accounts[$vatRate][$key]['amount'] = $distribute;
				}

			}

		}

		return $accounts;

	}

	/**
	 * Le montant d'une ligne découpé selon les parts qu'elle donne aux biens de sa facture (I4d) : chaque
	 * part va à la ligne de son bien, dont elle prend le compte, et la clé d'écriture sous `splitAssets`,
	 * le reste à la ligne elle-même. Un reste nul n'ouvre pas d'entrée : ajoutée après les parts, elle
	 * serait la dernière clé du taux, qui prend le solde des arrondis au redressement comme dans
	 * `splitByAccounts()`, et une livraison entièrement répartie écrirait des centimes dans son compte dès
	 * que trois comptes arrondissent. Hors `splitAssets` (clôtures, cahier), la part prend quand même le compte du bien : c'est un
	 * choix de l'utilisateur au même titre que le compte de la ligne, et une charge à payer écrirait sinon
	 * en charge ce que l'import écrit en immobilisation.
	 *
	 * Les parts sont des poids bruts, comme les lignes, à quatre décimales : le redressement au taux, puis
	 * `splitByAccounts()` et `splitByAssets()`, arrondissent et soldent comme pour toute ligne. Le reste se
	 * calcule au centime sur le HT, et non par soustraction des parts pondérées, qui laisserait un résidu
	 * de 0,0001 dans le compte de la ligne.
	 *
	 * Chaque part se répartit ensuite entre les comptes de son élément (`getElementShares()`).
	 *
	 * @return list<array{0: \selling\Item|\invoicing\Line, 1: string, 2: float}>
	 */
	private function getShares(\selling\Item|\invoicing\Line $e, float $amount): array {

		if($e instanceof \selling\Item or $e['cLineShare']->empty()) {
			return $this->getElementShares($e, $amount);
		}

		$shares = [];
		$rest = (float)$e['netPriceExcludingVat'];

		foreach($e['cLineShare'] as $eLineShare) {

			array_push($shares, ...$this->getElementShares($this->cItem[$eLineShare['lineAsset']['id']], round($amount * $eLineShare['amount'] / $e['netPriceExcludingVat'], 4)));
			$rest = round($rest - $eLineShare['amount'], 2);

		}

		if($rest !== 0.0) {
			array_push($shares, ...$this->getElementShares($e, round($amount * $rest / $e['netPriceExcludingVat'], 4)));
		}

		return $shares;

	}

	/**
	 * Le montant d'un élément sous chacun de ses comptes (`getAccountShares()` de l'élément), en triplets élément, compte
	 * et montant, l'élément gardé pour les biens d'une facture reçue (`getAssets()`). Le livre des recettes écrit tout au
	 * même compte (`getAccountFromItem()`) : l'élément ne s'y répartit pas.
	 *
	 * @return list<array{0: \selling\Item|\invoicing\Line, 1: string, 2: float}>
	 */
	private function getElementShares(\selling\Item|\invoicing\Line $e, float $amount): array {

		if($this->isCashReceipt) {
			return [[$e, $this->getAccountFromItem($e), $amount]];
		}

		return array_map(fn(array $share) => [$e, (string)$share[0], $share[1]], $e->getAccountShares($amount));

	}

	/**
	 * La clé et le libellé de l'écriture de chaque bien d'une facture reçue, par id de ligne (I1) : une
	 * ligne en classe 2 hors 28 est un bien, qui ne se fond dans aucune autre ligne de son compte. Les
	 * lignes qu'un groupe « un seul équipement » réunit (`\company\NatureLib::isOneAsset()`) sont un seul
	 * bien, et partagent la clé et le libellé de la première d'entre elles. Une ligne absente de la liste
	 * n'est pas un bien, et reste dans l'écriture de son compte.
	 *
	 * Rien ne stocke le groupe, qui se reconnaît donc ici sur ce que l'étape des comptes laisse sur les
	 * lignes : une même nature d'immobilisation et un même compte. Deux lignes posées à la main dans ce
	 * compte, sous le seuil chacune et au-delà ensemble, s'y reconnaissent aussi : ce que la tête du groupe
	 * écrit, la ligne réglée seule l'écrit à l'identique (`PurchaseLib::chooseAccount()`).
	 *
	 * La clé d'un bien se calcule depuis ses seules lignes, celle de la première : c'est elle qu'une part
	 * de frais rejoindra.
	 *
	 * @return array<int, array{0: string, 1: string}> par id de ligne, la clé et le libellé
	 */
	private function getAssets(): array {

		$linesBySet = [];
		$assets = [];

		foreach($this->cItem as $eLine) {

			if($eLine->isZero()) {
				continue;
			}

			$account = $this->getAccountFromItem($eLine);

			if(\asset\AssetLib::isAsset($account) === FALSE) {
				continue;
			}

			if(
				$eLine['dictionaryNature'] !== NULL and
				array_key_exists($eLine['dictionaryNature'], \company\NatureLib::ASSET_ACCOUNTS)
			) {
				$linesBySet[$account.'|'.$eLine['dictionaryNature']][] = $eLine;
			} else {
				$linesBySet[$account.'|'.$eLine['id']] = [$eLine];
			}

		}

		foreach($linesBySet as $lines) {

			$linesAsset = \company\NatureLib::isOneAsset($lines) ? [$lines] : array_map(fn(\invoicing\Line $eLine) => [$eLine], $lines);

			foreach($linesAsset as $linesOfAsset) {

				$eLineFirst = $linesOfAsset[0];

				foreach($linesOfAsset as $eLine) {
					$assets[$eLine['id']] = ['asset-'.$eLineFirst['id'], $this->getAssetDescription($eLineFirst)];
				}

			}

		}

		return $assets;

	}

	/**
	 * Le libellé de la ligne puis le numéro de la facture, coupé à la borne du libellé d'une écriture que
	 * `build()` vérifie à l'import (`ImportLib::createOperations()`) : c'est le libellé de la ligne qui
	 * cède, pour que le numéro reste lisible. Le nom est écrit par le fournisseur : une barre ou une
	 * tabulation, qui séparent les colonnes du FEC, et un saut de ligne, qui en sépare les lignes,
	 * décaleraient l'écriture exportée, et deviennent une espace.
	 */
	private function getAssetDescription(\invoicing\Line $eLine): string {

		[, $max] = \journal\Operation::model()->getPropertyRange('description');

		$suffix = ($this->e['number'] === NULL) ? '' : ' · '.$this->e['number'];
		$name = preg_replace('/[|\t\r\n]+/', ' ', $eLine['name']);
		$name = mb_substr($name, 0, max(0, $max - mb_strlen($suffix)));

		return mb_substr($name.$suffix, 0, $max);

	}

	protected function getPayments(): array {

		if($this->cPayment->empty()) {

			if($this->isAccrual === FALSE) {
				return [];
			}

			// Une facture n'attend que son net, l'acompte ayant été porté par sa propre facture
			// (cf. Payment::getAccountingGap()), sauf si ses acomptes sont comptés avec elle ;
			// une vente attend son TTC
			$dueProperty = ($this->e instanceof \selling\Sale or $this->isDepositIncluded) ? 'priceIncludingVat' : 'netPriceIncludingVat';
			$this->e->expects([$dueProperty]);

			$amount = round($this->e[$dueProperty], 2);

			if($amount === 0.0) {
				return [];
			}

			return [
				'' => [
					'part' => $amount / $this->e['priceIncludingVat'],
					'amount' => $amount,
					'amountSold' => $amount,
					'vatRemainder' => TRUE,
				],
			];

		}

		// Un document à 0 € réglé de 0 € n'a rien à répartir, et sa part se calcule sur son total : une vente de caisse
		// offerte porte pourtant un règlement de 0 €. Un règlement non nul sur un document à 0 € a fait circuler de
		// l'argent : l'appelant l'écarte avant (`isZeroDocumentPaid()`), et il lève ici plutôt que de disparaître sans
		// rien dire
		if(
			round((float)$this->e['priceIncludingVat'], 2) === 0.0 and
			self::isZeroDocumentPaid($this->e, $this->cPayment) === FALSE
		) {
			return [];
		}

		$payments = [];

		$totalPaid = 0.0;
		$totalSold = 0.0;

		$ratioSold = $this->getSoldRatio();

		// Le reliquat, du montant vendu comme de la TVA, n'est affecté au dernier paiement que si
		// les règlements ventilés, reliquat impayé compris, portent tout le document. Appelée avec le seul paiement à comptabiliser
		// (cf. FecCashLib::generateSellingLines()), ce paiement serait sinon considéré comme le
		// dernier et récupérerait à lui seul tout le montant vendu ou toute la TVA, quelle que
		// soit sa part réelle.
		$isPaymentComplete = (round(array_sum($this->cPayment->getColumn('amountIncludingVat')), 2) === round((float)($this->e['paymentAmount'] ?? 0), 2));

		// Le reste du vendu revient au dernier règlement qui vend, jamais à celui qui rend, sauf quand l'appelant ne passe
		// qu'un remboursement
		$cPaymentSelling = $this->cPayment->find(fn(\payment\Payment $ePayment) => $this->isRefundOfOverpaid($ePayment) === FALSE);
		$ePaymentLast = $cPaymentSelling->notEmpty() ? $cPaymentSelling->last() : $this->cPayment->last();

		foreach($this->cPayment as $ePayment) {

			if($this->isRefundOfOverpaid($ePayment)) {
				// Ce que le remboursement rend au-delà de la somme choisie revient sur la vente
				$amountSold = round($ePayment['amountIncludingVat'] + $this->refundedByPayment[$ePayment['id']], 2);
			} else if($this->isOverpaid() === FALSE) {
				$amountSold = $ePayment['amountIncludingVat'] * $ratioSold;
			} else {

				if($isPaymentComplete and $ePayment->is($ePaymentLast)) {

					$amountSold = round($this->e['priceIncludingVat'] - $totalSold, 2);

				} else {

					$amountSold = round($ePayment['amountIncludingVat'] * $ratioSold, 2);
					$totalSold += $amountSold;

				}

			}

			$payments[$ePayment['id']] = [
				'payment' => $ePayment,
				'part' => $amountSold / $this->e['priceIncludingVat'],
				'amount' => $ePayment['amountIncludingVat'],
				'amountSold' => $amountSold,
				'vatRemainder' => FALSE,
			];

			$totalPaid += $ePayment['amountIncludingVat'];

		}

		$totalPaid = round($totalPaid, 2);

		$isRemainderAdded = FALSE;

		if(
			$totalPaid * $this->getSign() < $this->e['priceIncludingVat'] * $this->getSign() and // PARTIAL_PAID
			// Cas d'une vente avec acompte => on l'ignore
			(($this->e instanceof \selling\Invoice or $this->e instanceof \invoicing\Invoicing) and
			$this->e->exists() and // Cas de la création d'un acompte
			count($this->e['deposits']) > 0) === FALSE // seulement si pas d'acompte (car le "manque" a été payé dans l'acompte)
		) {

			$amount = round($this->e['priceIncludingVat'] - $totalPaid, 2);
			$isRemainderAdded = TRUE;

			if($this->settleRemainder) {

				$paymentLastId = $ePaymentLast['id'];

				$payments[$paymentLastId]['amountSold'] = round($payments[$paymentLastId]['amountSold'] + $amount, 2);
				$payments[$paymentLastId]['part'] = $payments[$paymentLastId]['amountSold'] / $this->e['priceIncludingVat'];

			} else {

				$payments[''] = [
					'part' => $amount / $this->e['priceIncludingVat'],
					'amount' => $amount,
					'amountSold' => $amount,
					'vatRemainder' => FALSE,
				];

			}

		}

		if($isPaymentComplete or $isRemainderAdded) {
			$payments[array_key_last($payments)]['vatRemainder'] = TRUE;
		}

		return $payments;

	}

	private function getSoldRatio(): float {

		if($this->isOverpaid() === FALSE) {
			return 1;
		} else {
			return ($this->e['priceIncludingVat'] / $this->getPaymentAmount());
		}

	}

	/**
	 * Un document à 0 € qui porte un règlement non nul : ce règlement n'a aucun total sur lequel se répartir. Une vente
	 * vidée de ses articles après avoir été réglée en arrive là, et son règlement attend qu'elle soit corrigée.
	 */
	public static function isZeroDocumentPaid(\Element $e, \Collection $cPayment): bool {

		return (
			round((float)$e['priceIncludingVat'], 2) === 0.0 and
			$cPayment->find(fn($ePayment) => round((float)$ePayment['amountIncludingVat'], 2) !== 0.0)->notEmpty()
		);

	}

	/**
	 * Un avoir se compte en négatif, ses règlements aussi : réglé au-delà de son montant, il a reçu un remboursement
	 * plus grand que lui en valeur absolue. Les comparaisons se font dans le sens du document, et un document positif
	 * ou nul garde exactement celles d'avant (`getSign()` vaut 1).
	 */
	private function isOverpaid(): bool {
		return ($this->getPaymentAmount() * $this->getSign() > $this->e['priceIncludingVat'] * $this->getSign());
	}

	/** Ce que les règlements ont payé, sans les remboursements qui rendent la somme choisie (`$refundedByPayment`). */
	private function getPaymentAmount(): float {
		return round((float)$this->e['paymentAmount'] + $this->refundedPaid, 2);
	}

	/** Un règlement qui rend la somme choisie : il ne vend que ce qu'il rend au-delà. */
	private function isRefundOfOverpaid(\payment\Payment $ePayment): bool {
		return array_key_exists($ePayment['id'], $this->refundedByPayment);
	}

	private function getSign(): int {
		return ($this->e['priceIncludingVat'] < 0.0) ? -1 : 1;
	}

	/**
	 * Déduit le compte de l'item qui provient d'une sale / invoice (Item)
	 * ou d'une facture électronique (Line)
	 */
	private function getAccountFromItem(\selling\Item|\invoicing\Line $e): string {

		if($this->isCashReceipt) {

			if($this->e instanceof \invoicing\Invoicing and $this->e->isBuyer()) {
				return (string)\account\AccountSetting::CHARGE_BUY_ACCOUNT_CLASS;
			}

			return (string)\account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS;

		}

		return (string)$e->getAccountNumber();

	}

	public function dump(): void {

		echo '<h4>'.s("Résultats").'</h4>';

		echo '<dl class="util-presentation util-presentation-1">';

			foreach($this->byVat as $vatRate => $vatValues) {

				echo '<dt>';
					echo (float)$vatRate.' %';
				echo '</dt>';
				echo '<dd>';

					echo \util\TextUi::money($vatValues['amountIncludingVat']).' TTC ';
					echo '<small class="color-muted">('.\util\TextUi::money($vatValues['amountExcludingVat']).' HT + '.\util\TextUi::money($vatValues['vat']).' TVA)</small>';

					echo '<table style="padding: 0rem; font-weight: normal">';

						foreach($vatValues['splitByPayments'] as $paymentId => $paymentValues) {

							echo '<tr>';

								echo '<td class="td-vertical-align-top">';
									if($paymentId) {
										echo $this->cPayment[$paymentId]['methodName'];
									} else {
										echo 'Manque';
									}
								echo '</td>';

								echo '<td>';
									echo \util\TextUi::money($paymentValues['amountIncludingVat']).' TTC ';
									echo '<small class="color-muted">('.\util\TextUi::money($paymentValues['amountExcludingVat']).' HT + '.\util\TextUi::money($paymentValues['vat']).' TVA)</small>';

									if(
										$this->cAccount->notEmpty() and
										$paymentValues['splitByAccounts']
									) {

										echo '<ul style="font-size: 0.9rem; margin-top: 0.25rem; color: var(--secondary); margin-bottom: 0">';

											foreach($paymentValues['splitByAccounts'] as $amount) {

												echo '<li>'.($amount['account'] ? $this->cAccount[$amount['account']]['class'] : '?').' → '.\util\TextUi::money($amount['amountExcludingVat']).' HT + '.\util\TextUi::money($amount['vat']).' TVA</li>';
											}

											echo '<li class="color-muted">';
												echo 'Total calculé des comptes → ';
												echo \util\TextUi::money(round(array_sum(array_column($paymentValues['splitByAccounts'], 'amountExcludingVat')), 2)).' HT + '.\util\TextUi::money(round(array_sum(array_column($paymentValues['splitByAccounts'], 'vat')), 2)).' TVA';
											echo '</li>';


										echo '</ul>';

									}

								echo '</td>';

							echo '</tr>';

						}

						echo '<tr style="font-style: italic">';

							echo '<td>';
								echo 'Total calculé des paiements';
							echo '</td>';

							echo '<td>';
								echo \util\TextUi::money(round(array_sum(array_column($vatValues['splitByPayments'], 'amountIncludingVat')), 2)).' TTC ';
								echo '<small class="color-muted">('.\util\TextUi::money(round(array_sum(array_column($vatValues['splitByPayments'], 'amountExcludingVat')), 2)).' HT + '.\util\TextUi::money(round(array_sum(array_column($vatValues['splitByPayments'], 'vat')), 2)).' TVA)</small>';
							echo '</td>';

						echo '</tr>';

					echo '</table>';

				echo '</dd>';

			}

			if($this->overpayment) {

				echo '<dt>';
					echo 'Trop payé';
				echo '</dt>';
				echo '<dd>';

					echo \util\TextUi::money($this->overpayment['amount']);

					echo '<table style="padding: 0rem; font-weight: normal">';

						foreach($this->overpayment['splitByPayments'] as $paymentId => $paymentAmount) {

							echo '<tr>';

								echo '<td>';
									if($paymentId) {
										echo $this->cPayment[$paymentId]['methodName'];
									} else {
										echo 'Trop-perçu';
									}
								echo '</td>';

								echo '<td>';
									echo \util\TextUi::money($paymentAmount);
								echo '</td>';

							echo '</tr>';

						}

					echo '</table>';

				echo '</dd>';

			}

		echo '</dl>';

		exit;

	}


}

?>
