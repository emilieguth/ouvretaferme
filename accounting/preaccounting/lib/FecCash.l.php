<?php
namespace preaccounting;

class FecCashLib extends FecLib {

	// Ventes filles des marchés du mois, indexées par marché : chargées une fois, pas à chaque opération
	private ?array $salesByMarket = NULL;

	private array $missingByCash = [];

	public function __construct(
		protected \Collection $cAccount,
		protected \structure\Structure $eStructure = new \structure\Structure(),
		protected \Search $search = new \Search(),
		private \Collection $cCash = new \Collection(),
		protected bool $forImport = FALSE,
		protected bool $withWaitingAccount = FALSE,
		protected int &$nextNumber = 1,
	) {
	}

	public function generate(): array {

		$cRegister = $this->search->get('cRegister');
		$cMethod = $this->search->get('cMethod');

		$fecData = [];
		$nCash = 0;

		$cSale = new \Collection();
		$cInvoicing = new \Collection();

		foreach($this->cCash as $eCash) {
			if($eCash['source'] === \cash\Cash::SELL_SALE and $eCash['sale']->notEmpty()) {
				$cSale[] = $eCash['sale'];
			} else if($eCash['source'] === \cash\Cash::INVOICING and $eCash['invoicing']->notEmpty()) {
				$cInvoicing[] = $eCash['invoicing'];
			}
		}

		\financialYear\ClosingSelfConsumptionLib::fillDeclared($cSale, $this->getFinancialYears());
		$this->prepareVatDeducted($cInvoicing);

		$methodsByPayment = $this->getMethodsByPayment();

		foreach($this->cCash as $eCash) {

			$items = [];
			$eRegister = $eCash['register']->notEmpty() ? $cRegister->offsetGet($eCash['register']['id']) : new \cash\Register();
			$eRegister['paymentMethod'] = $cMethod->offsetGet($eRegister['paymentMethod']['id']);

			// Une ligne d'un mode que le cahier reçoit (`\cash\RegisterMethodLib`) se ventile et s'écrit sous le mode de
			// son règlement : ses ventes ne sont pas réglées par le mode du cahier. Sur une copie, le cahier étant partagé
			// par toutes ses lignes
			$method = $eCash['payment']->empty() ? NULL : ($methodsByPayment[$eCash['payment']['id']] ?? NULL);

			if(
				$method !== NULL and
				$method !== $eRegister['paymentMethod']['id'] and
				$cMethod->offsetExists($method)
			) {
				$eRegister = clone $eRegister;
				$eRegister['paymentMethod'] = $cMethod->offsetGet($method);
			}
			$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($eCash['date'], $this->getFinancialYears());

			// Au livre des recettes, un cahier sans compte écrit sa caisse sur celui du plan. Sur une copie : le
			// cahier est partagé par toutes ses lignes, et une ligne d'un exercice au réel n'a pas ce repli
			if($eFinancialYear->isCashReceipts() and $eRegister['accountNumber'] === NULL) {
				$eRegister = clone $eRegister;
				$eRegister['accountNumber'] = \account\AccountSetting::CASH_SUB_ACCOUNT_CLASS;
			}

			$fecLines = [];

			// La vente d'un client déclaré en autoconsommation : ses articles ne disent rien de l'écriture
			$isSelfConsumption = (
				$eCash['source'] === \cash\Cash::SELL_SALE and
				$eCash['sale']->notEmpty() and
				\financialYear\ClosingSelfConsumptionLib::isDeclared($eCash['sale'])
			);

			switch($eCash['source']) {

				case \cash\Cash::BANK_CASHFLOW:
				case \cash\Cash::BANK_MANUAL:
					$fecLines = $this->generateBankLines($eCash, $eRegister);
					break;

				case \cash\Cash::PRIVATE:
					$fecLines = $this->generatePrivateLines($eCash, $eRegister);
					break;

				case \cash\Cash::BALANCE:
					$eAccount = $this->cAccount[$eCash->getBalanceAccount()] ?? new \account\Account();
					$fecLines = $this->generateLines($eCash, $eRegister, $eAccount);
					break;

				case \cash\Cash::BUY_MANUAL:
				case \cash\Cash::SELL_MANUAL:
				case \cash\Cash::OTHER:
					$accountNumber = $eCash->getAccountingImportAccount($eFinancialYear);
					if($accountNumber === NULL) {
						$this->addMissing($eCash, FecLib::MISSING_CASH_ACCOUNT);
						break;
					}
					$eAccount = $this->cAccount[$accountNumber] ?? new \account\Account();
					$fecLines = $this->generateLines($eCash, $eRegister, $eAccount);

					break;

				case \cash\Cash::SELL_INVOICE:
					// Cas d'un trop-perçu rattaché à la facture mais traité comme une saisie manuelle
					if($eCash['accountNumber'] !== NULL) {

						$eAccount = $this->cAccount[$eCash['accountNumber']] ?? new \account\Account();
						$fecLines = $this->generateLines($eCash, $eRegister, $eAccount);

					} else {

						$fecLines = $this->generateSellingLines($eCash, $eRegister);

					}

					// À l'engagement la reprise d'acompte appartient à la pièce de la finale (FecInvoiceLib)
					if(
						empty($eCash['invoice']['deposits']) === FALSE and
						$this->isAccrualSettlement($eCash, $eCash['invoice']) === FALSE and
						$this->isDepositTakeoverCash($eCash, $eCash['invoice'])
					) {

						$cInvoiceDeposit = InvoiceLib::getDepositsByIds($eCash['invoice']['deposits']);

						$depositItems = [];
						foreach($cInvoiceDeposit as $eInvoiceDeposit) {

							foreach($eInvoiceDeposit['cPayment'] as $ePayment) {

								if($ePayment['cash']->notEmpty()) {

									$eCashDeposit = \cash\CashLib::getById($ePayment['cash']);
									$depositItemPayment = self::generateSellingLines($eCashDeposit, $eRegister);

								} else {

									[$depositItemPayment, ] = new FecInvoiceLib($this->cAccount, forImport: $this->forImport, eInvoice: $eInvoiceDeposit)->generate();

								}

								$depositItems = array_merge($depositItems, $depositItemPayment);

							}

						}

						foreach($depositItems as $depositItem) {

							$itemTakeover = self::reverseDepositItem($depositItem, $eCash['date'], $eCash['register']['id'].'-'.$eCash['position'], $eCash['id']);

							if(empty($itemTakeover) === FALSE) {

								$itemTakeover[FecLib::FEC_COLUMN_DOCUMENT] = \cash\CashUi::getName($eCash);
								$fecLines[] = $itemTakeover;

							}
						}

					}
					break;

				case \cash\Cash::SELL_SALE:
					// Cas d'un trop-perçu rattaché à la vente, de marché ou non, mais traité comme une saisie manuelle
					if($eCash['accountNumber'] !== NULL) {

						$eAccount = $this->cAccount[$eCash['accountNumber']] ?? new \account\Account();
						$fecLines = $this->generateLines($eCash, $eRegister, $eAccount);

					} else if($isSelfConsumption) {

						$fecLines = $this->generateSelfConsumptionLines($eCash, $eRegister, $eFinancialYear);

					} else if($eCash['sale']['profile'] === \selling\Sale::MARKET) {

						$fecLines = $this->generateMarketLines($eCash, $eRegister);

					} else {

						$fecLines = $this->generateSellingLines($eCash, $eRegister);

					}
					break;

				case \cash\Cash::INVOICING:
					// Le trop-perçu a sa propre ligne, qui porte son compte (cash\SuggestionLib::importCreateFromRatios())
					if($eCash['accountNumber'] !== NULL) {

						$eAccount = $this->cAccount[$eCash['accountNumber']] ?? new \account\Account();
						$fecLines = $this->generateLines($eCash, $eRegister, $eAccount);

					} else {

						$fecLines = $this->generateInvoicingLines($eCash, $eRegister);

					}
					break;

				case \cash\Cash::WALLET:
					// L'écart entre la transaction et le crédit de la cagnotte a sa propre ligne, qui porte son compte
					// (cash\SuggestionLib::importCreateGap())
					if($eCash['accountNumber'] !== NULL) {

						$eAccount = $this->cAccount[$eCash['accountNumber']] ?? new \account\Account();
						$fecLines = $this->generateLines($eCash, $eRegister, $eAccount);

					} else {

						$accountNumber = match($eCash['wallet']['source']) {
							\payment\Wallet::IN_PAYMENT => $this->eStructure->conf(\selling\Configuration::class)['walletCustomerAccountNumber'],
							\payment\Wallet::OUT_PAYMENT => $this->eStructure->conf(\selling\Configuration::class)['walletCustomerAccountNumber'],
							\payment\Wallet::IN_GIFT_VOUCHER => $this->eStructure->conf(\selling\Configuration::class)['walletGiftVoucherAccountNumber'],
							default => throw new \IntegrityException('Wallet not in-payment, out-payment, in-gift-voucher attached to cash'),
						};
						// Le réglage est facultatif : sans lui, la ligne attend que la structure le renseigne
						$eAccount = $this->cAccount[$accountNumber ?? ''] ?? new \account\Account();

						if($eAccount->empty()) {
							$this->addMissing($eCash, FecLib::MISSING_WALLET_CONF);
						}

						$fecLines = $this->generateLines($eCash, $eRegister, $eAccount);

					}
					break;
			}

			// ⚠️ Le refus a DEUX critères indépendants et le diagnostic doit suivre les deux.
			// Les lignes générées en portent un (libellé de compte vide) ; `Cash::acceptAccountingImport()`
			// porte l'autre, en interrogeant `hasAllAccounts()` sur la vente ou la facture rattachée.
			// Sur un marché ce sont deux populations disjointes : le FEC se calcule sur les ventes
			// filles, le refus se prononce sur les articles du parent. N'en nommer qu'une laisse
			// l'opération refusée sans rien à corriger à l'écran.
			if($eCash['source'] === \cash\Cash::SELL_SALE and $eCash['sale']->notEmpty() and $isSelfConsumption === FALSE) {
				$this->addMissingItems($eCash, new \Collection([$eCash['sale']]));
			} else if($eCash['source'] === \cash\Cash::SELL_INVOICE and $eCash['invoice']->notEmpty()) {
				$this->addMissingItems($eCash, $eCash['invoice']['cSale']);
			}

			if(count($fecLines) > 0) {

				foreach($fecLines as $fecLine) {

					if(
						empty($this->search->get('accountNumber')) or
						\account\AccountLabelLib::isFromClass($fecLine[FecLib::FEC_COLUMN_ACCOUNT_LABEL], $this->search->get('accountNumber'))
					) {
						self::mergeFecLineIntoItemData($items, $fecLine);
					}

				}

			}

			if(count($items) > 0) {
				$nCash++;
			}
			$fecData = array_merge($fecData, $items);
			$this->nextNumber++;

		}

		return [$fecData, $nCash];

	}

	/**
	 * Le mode du règlement que porte chaque ligne, en une lecture : les règlements vivent dans la base commune.
	 *
	 * @return array<int, int>
	 */
	private function getMethodsByPayment(): array {

		$payments = [];

		foreach($this->cCash as $eCash) {
			if($eCash['payment']->notEmpty()) {
				$payments[] = $eCash['payment']['id'];
			}
		}

		if($payments === []) {
			return [];
		}

		$methods = [];

		foreach(\payment\Payment::model()
			->select(['id', 'method'])
			->whereStructure(\structure\Structure::getConnected())
			->whereId('IN', $payments)
			->getCollection() as $ePayment) {
			$methods[$ePayment['id']] = $ePayment['method']['id'];
		}

		return $methods;

	}

	public function getMissingByCash(): array {
		return $this->missingByCash;
	}

	/**
	 * Au réel, un cahier peut ne pas tenir de numéros de compte (`Register::hasAccounts`) : la
	 * précomptabilité bloque son import, mais ses lignes s'affichent et s'exportent sans compte.
	 */
	private function getRegisterAccount(\cash\Register $eRegister): \account\Account|\company\GenericAccount {

		if($eRegister['accountNumber'] === NULL) {
			return new \account\Account();
		}

		return $this->cAccount[$eRegister['accountNumber']] ?? new \account\Account();

	}

	private function addMissing(\cash\Cash $eCash, string $reason): void {

		$this->missingByCash[$eCash['id']] ??= ['reasons' => [], 'cItem' => new \Collection()];
		$this->missingByCash[$eCash['id']]['reasons'][$reason] = $reason;

	}

	private function addMissingItems(\cash\Cash $eCash, \Collection $cSale): void {

		$cItemMissing = new \Collection();

		foreach($cSale as $eSale) {

			foreach($eSale['cItem'] as $eItem) {

				if($eItem->hasAccountNumber() === FALSE) {
					$cItemMissing->offsetSet($eItem['id'], $eItem);
				}

			}

		}

		if($cItemMissing->empty()) {
			return;
		}

		$this->addMissing($eCash, FecLib::MISSING_ITEM);

		foreach($cItemMissing as $eItem) {
			$this->missingByCash[$eCash['id']]['cItem']->offsetSet($eItem['id'], $eItem);
		}

	}

	/**
	 * écritures en 108 ou 455 / Caisse
	 */
	private function generatePrivateLines(\cash\Cash $eCash, \cash\Register $eRegister): array {

		if($eCash['accountNumber'] !== NULL) {

			$eAccount = $this->cAccount[$eCash['accountNumber']] ?? new \account\Account();

		} else {

			$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($eCash['date'], $this->getFinancialYears());
			$accountNumber = $eCash->getPrivateAccount($eFinancialYear);

			// Hors de tout exercice, aucune forme juridique ne choisit entre l'exploitant et les associés. Au plan des
			// associations, et pour une forme qui n'est ni l'entreprise individuelle ni une société, c'est la structure qui
			// choisit (`Cash::getPrivateAccount()`)
			if($accountNumber === NULL) {
				$this->addMissing($eCash, FecLib::MISSING_CASH_ACCOUNT);
				return [];
			}

			$eAccount = $this->cAccount[$accountNumber] ?? new \account\Account();

		}

		return $this->generateLines($eCash, $eRegister, $eAccount);

	}

	/**
	 * écritures en 512 / Caisse
	 */
	private function generateBankLines(\cash\Cash $eCash, \cash\Register $eRegister): array {

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($eCash['date'], $this->getFinancialYears());

		if($eFinancialYear->isCashReceipts()) {

			$eAccount = $this->cAccount[\account\AccountSetting::BANK_ACCOUNT_CLASS];

		} else {

			// On cherche la contrepartie par ordre de priorité
			if($eCash['cashflow']->notEmpty()) {

				// Une banque peut rester sans numéro de compte tant qu'aucune écriture ne lui est rattachée, et ses
				// opérations se rapprochent quand même du cahier : la ligne n'a alors pas de contrepartie.
				if($eCash['cashflow']['account']['accountNumber'] === NULL) {
					$eAccount = new \account\Account();
					$this->addMissing($eCash, FecLib::MISSING_BANK_ACCOUNT);
				} else {
					$eAccount = $this->cAccount[$eCash['cashflow']['account']['accountNumber']] ?? new \account\Account();
				}

			} else if($eCash['accountNumber'] !== NULL) {

				$eAccount = $this->cAccount[$eCash['accountNumber']] ?? new \account\Account();

			} else {

				$eAccount = new \account\Account();
				$this->addMissing($eCash, FecLib::MISSING_CASH_ACCOUNT);

			}

		}

		return $this->generateLines($eCash, $eRegister, $eAccount);

	}

	/**
	 * L'encaissement d'une vente à un client déclaré en autoconsommation crédite sa contrepartie, comme son
	 * règlement en banque (FecLib::generateSelfConsumptionPaymentData()) : la valeur de la vente vient du relevé
	 * du point de clôture. La ligne n'a ni produit ni TVA, la copie les retire avant generateLines().
	 */
	private function generateSelfConsumptionLines(\cash\Cash $eCash, \cash\Register $eRegister, \financialYear\FinancialYear $eFinancialYear): array {

		$missing = \financialYear\SelfConsumptionLib::getCounterpartMissing($eFinancialYear, $eCash['sale']['customer'], $this->cAccount);

		if($missing !== NULL) {
			$this->addMissing($eCash, $missing);
			return [];
		}

		$eCashCounterpart = clone $eCash;
		$eCashCounterpart['amountExcludingVat'] = NULL;
		$eCashCounterpart['vat'] = NULL;
		$eCashCounterpart['vatRate'] = NULL;

		return $this->generateLines($eCashCounterpart, $eRegister, \financialYear\SelfConsumptionLib::getCounterpart($eFinancialYear, $eCash['sale']['customer'], $this->cAccount));

	}

	private function generateLines(\cash\Cash $eCash, \cash\Register $eRegister, \account\Account|\company\GenericAccount $eAccount): array {

		$lines = [];
		$number = 0;

		$eJournalCode = match($eCash['source']) {
			\cash\Cash::SELL_SALE => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL),
			\cash\Cash::SELL_INVOICE => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL),
			\cash\Cash::SELL_MANUAL => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL),
			\cash\Cash::BUY_MANUAL => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_BUY),
			\cash\Cash::WALLET => match($eCash['wallet']['source']) {
				\payment\Wallet::IN_PAYMENT => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
				\payment\Wallet::OUT_PAYMENT => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
				\payment\Wallet::IN_MANUAL => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
				\payment\Wallet::OUT_MANUAL => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
				\payment\Wallet::OUT_SALE => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL),
				\payment\Wallet::OUT_INVOICE => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL),
				\payment\Wallet::IN_GIFT_VOUCHER => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
			},
			default => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_CASH)
		};

		if($eCash['type'] === \cash\Cash::DEBIT) { // L'argent sort de la caisse

			$counterpartType = \journal\Operation::DEBIT;
			$cashType = \journal\Operation::CREDIT;

		} else {

			$counterpartType = \journal\Operation::CREDIT;
			$cashType = \journal\Operation::DEBIT;

		}

		$document = \cash\CashUi::getName($eCash);
		$compAuxNum = '';
		if($eCash['wallet']->notEmpty()) {
			$compAuxLib = $eCash['wallet']['customer']->getName();
		} else {
			$compAuxLib = '';
		}

		if($eCash['description'] !== NULL) {
			$description = $eCash['description'];
		} else {
			$description = \cash\CashUi::getText($eCash['source'], $eCash['type'], \financialYear\FinancialYearLib::getFinancialYearForDate($eCash['date'], $this->getFinancialYears())->isCashReceipts(), $eCash['date']);
		}

		if($eCash['source'] === \cash\Cash::WALLET) {
			$description .= ' - '.$eCash['wallet']['customer']->getName();
		}

		$lines[] = self::getFecLine(
			eAccount    : $eAccount,
			date        : $eCash['date'],
			eCode       : $eJournalCode,
			ecritureLib : $description,
			document    : $document,
			documentDate: $eCash['date'],
			paymentDate: $eCash['date'],
			amount      : $eCash['amountExcludingVat'] ?? $eCash['amountIncludingVat'], // Cas d'une écriture avec ou sans TVA
			type        : $counterpartType,
			payment     : $eRegister['paymentMethod']['name'],
			compAuxNum  : $compAuxNum,
			compAuxLib  : $compAuxLib,
			number      : ($this->forImport ? ++$number : $this->nextNumber),
			isSummed    : TRUE,
			origin      : 'register',
			sortDate    : $eCash['date'],
			elementId   : $eCash['id'],
			vatRate     : $eCash['vatRate'],
		);

		$lastNumber = $number;

		if(round($eCash['vat'] ?? 0, 2) !== 0.0) {

			// Autoliquidée, la TVA est due (4452) et déduite (445662) du même montant, comme l'écrit une opération
			// bancaire autoliquidée (BankLib::getEntries()) : les deux lignes se compensent, et la caisse ne paie que le HT
			if($eCash['vatAutoLiquidation']) {
				$vatEntries = [
					[$this->cAccount[\account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS] ?? new \account\Account(), $counterpartType],
					[$this->cAccount[\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS] ?? new \account\Account(), $cashType],
				];
			} else if($eAccount->notEmpty() and $eAccount['vatClass'] !== NULL and $this->cAccount->offsetExists($eAccount['vatClass'])) {
				$vatEntries = [[$this->cAccount[$eAccount['vatClass']], $counterpartType]];
			} else if($eCash['type'] === \cash\Cash::CREDIT) {
				$vatEntries = [[$this->cAccount[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT], $counterpartType]];
			} else {
				$vatEntries = [[$this->cAccount[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT], $counterpartType]];
			}

			foreach($vatEntries as [$eAccountVat, $vatType]) {

				$fecDataItem = self::getFecLine(
					eAccount    : $eAccountVat,
					date        : $eCash['date'],
					eCode       : $eJournalCode,
					ecritureLib : $description,
					document    : $document,
					documentDate: $eCash['date'],
					paymentDate: $eCash['date'],
					amount      : $eCash['vat'],
					type        : $vatType,
					payment     : $eRegister['paymentMethod']['name'],
					compAuxNum  : $compAuxNum,
					compAuxLib  : $compAuxLib,
					number      : $this->forImport ? ++$number : $this->nextNumber,
					isSummed    : TRUE,
					origin      : 'register',
					sortDate    : $eCash['date'],
					elementId   : $eCash['id'],
					vatRate     : $eCash['vatRate'],
				);

				if($this->forImport) {

					$fecDataItem[self::FEC_COLUMN_NUMBER] .= '-'.$lastNumber;
					$fecDataItem[self::FEC_COLUMN_OPERATION_NATURE] .= $lastNumber;

				}

				$lines[] = $fecDataItem;

			}

		}

		if($eCash['description'] !== NULL) {
			$description = $eCash['description'];
		} else {
			$description = \cash\CashUi::getName($eCash);
		}
		if($eCash['source'] === \cash\Cash::WALLET) {
			$description .= ' - '.$eCash['wallet']['customer']->getName();
		}
		$eRegisterAccount = $this->getRegisterAccount($eRegister);

		$lines[] = self::getFecLine(
			eAccount    : $eRegisterAccount,
			date        : $eCash['date'],
			eCode       : $eJournalCode,
			ecritureLib : $description,
			document    : $document,
			documentDate: $eCash['date'],
			paymentDate: $eCash['date'],
			amount      : $eCash['amountIncludingVat'],
			type        : $cashType,
			payment     : $eRegister['paymentMethod']['name'],
			compAuxNum  : $compAuxNum,
			compAuxLib  : $compAuxLib,
			number      : $this->forImport ? ++$number : $this->nextNumber,
			isSummed    : FALSE,
			origin      : 'register',
			sortDate    : $eCash['date'],
			elementId   : $eCash['id'],
			vatRate     : $eCash['vatRate'],
		);

		return $lines;

	}

	/**
	 * Ramène une ventilation par compte aux montants de l'opération de caisse, en conservant le
	 * poids relatif de chaque compte. Le HT et la TVA sont recalés séparément pour que les lignes
	 * de produit et la ligne de TVA reprennent exactement les montants saisis en caisse, et le
	 * dernier compte absorbe le reliquat d'arrondi de chacun des deux.
	 */
	private static function adjustToCashAmount(array $byAccounts, float $amountExcludingVat, float $vat): array {

		$totalExcludingVat = 0.0;
		$totalVat = 0.0;

		foreach($byAccounts as $byAccount) {
			$totalExcludingVat = round($totalExcludingVat + $byAccount['amountExcludingVat'], 2);
			$totalVat = round($totalVat + $byAccount['vat'], 2);
		}

		if(
			$byAccounts === [] or
			$totalExcludingVat === 0.0 or
			(
				round($totalExcludingVat - $amountExcludingVat, 2) === 0.0 and
				round($totalVat - $vat, 2) === 0.0
			)
		) {
			return $byAccounts;
		}

		$ratioExcludingVat = $amountExcludingVat / $totalExcludingVat;
		$ratioVat = ($totalVat !== 0.0) ? $vat / $totalVat : 0.0;

		$lastAccount = array_key_last($byAccounts);
		$adjustedExcludingVat = 0.0;
		$adjustedVat = 0.0;

		foreach($byAccounts as $account => $byAccount) {

			if($account === $lastAccount) {

				$byAccounts[$account]['amountExcludingVat'] = round($amountExcludingVat - $adjustedExcludingVat, 2);
				$byAccounts[$account]['vat'] = round($vat - $adjustedVat, 2);

			} else {

				$byAccounts[$account]['amountExcludingVat'] = round($byAccount['amountExcludingVat'] * $ratioExcludingVat, 2);
				$byAccounts[$account]['vat'] = round($byAccount['vat'] * $ratioVat, 2);

				$adjustedExcludingVat = round($adjustedExcludingVat + $byAccounts[$account]['amountExcludingVat'], 2);
				$adjustedVat = round($adjustedVat + $byAccounts[$account]['vat'], 2);

			}

		}

		return $byAccounts;

	}

	private function getMarketSales(\selling\Sale $eMarket): \Collection {

		if($this->salesByMarket === NULL) {

			$this->salesByMarket = [];

			$cMarket = $this->cCash
				->find(fn($eCash) => $eCash['source'] === \cash\Cash::SELL_SALE and $eCash['sale']->notEmpty() and $eCash['sale']['profile'] === \selling\Sale::MARKET)
				->getColumnCollection('sale');

			if($cMarket->notEmpty()) {

				$cSale = \selling\Sale::model()
					->select(\selling\Sale::getSelection() + [
						'cPayment' => \payment\PaymentTransactionLib::delegateBySale(),
						'cItem' => \selling\Item::model()
							->select(['id', 'name', 'structure', 'price', 'netPriceExcludingVat', 'vatRate', 'accountNumber', 'type', 'deliveredAt', 'product' => ['id', 'status', 'proAccountNumber', 'privateAccountNumber', 'profile', 'structure', 'variantOf' => ['status', 'proAccountNumber', 'privateAccountNumber']]])
							->whereIngredientOf(NULL)
							->delegateCollection('sale'),
					])
					->whereStructure($cMarket->first()['structure'])
					->whereMarketParent('IN', $cMarket)
					->wherePreparationStatus(\selling\Sale::DELIVERED)
					->getCollection();

				foreach($cSale as $eSale) {
					$this->salesByMarket[$eSale['marketParent']['id']] ??= new \Collection();
					$this->salesByMarket[$eSale['marketParent']['id']][] = $eSale;
				}

			}

		}

		return $this->salesByMarket[$eMarket['id']] ?? new \Collection();

	}

	private function generateMarketLines(\cash\Cash $eCash, \cash\Register $eRegister): array {

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($eCash['date'], $this->getFinancialYears());

		$cSale = $this->getMarketSales($eCash['sale'])
			->find(fn($eSale) => in_array($eRegister['paymentMethod']['id'], $eSale['cPayment']->getColumnCollection('method')->getIds()));

		$byAccountsConcatenated = [];
		$overpayment = 0.0;

		foreach($cSale as $eSale) {

			$ratios = new RatioTransactionLib(
				$eSale,
				$this->cAccount,
				($eFinancialYear->notEmpty() and $eFinancialYear->isCashReceipts()),
				cPayment: $eSale['cPayment'],
			)->filter(new \payment\Payment(), $eRegister['paymentMethod']);

			$ratiosByVat = $ratios->getByVat();

			// $ratiosByVat[vatRate] n'est pas setté si certaines ventes de marché n'incluent pas certains taux de TVA
			if(
				isset($ratiosByVat[(string)$eCash['vatRate']]) === FALSE and
				$eCash['source'] === \cash\Cash::SELL_SALE and
				$eCash['sale']['profile'] === \selling\Sale::MARKET
			) {
				$byVat = ['splitByPayments' => []];
			} else {
				$byVat = $ratiosByVat[(string)$eCash['vatRate']];
			}

			foreach($byVat['splitByPayments'] as $paymentId => $splitByPayment) {

				$byAccounts = $splitByPayment['splitByAccounts'];

				foreach($byAccounts as $idAccount => $data) {

					if(isset($byAccountsConcatenated[$idAccount]) === FALSE) {
						$byAccountsConcatenated[$idAccount] = ['amountExcludingVat' => 0, 'vat' => 0];
					}

					$byAccountsConcatenated[$idAccount]['amountExcludingVat'] += $data['amountExcludingVat'];
					$byAccountsConcatenated[$idAccount]['vat'] += $data['vat'];
				}

				// Part du trop-perçu de cette vente fille imputable au taux du cash : le split est
				// par règlement, tous taux confondus, d'où la pondération par le poids du taux
				// dans la vente. (`$byVat['part']` ne convient pas : son dénominateur inclut le
				// trop-perçu, ce qui minorerait le montant reporté.)
				$overpayment += ($ratios->getOverpayment()['splitByPayments'][$paymentId] ?? 0.0)
					* ($eSale['priceIncludingVat'] > 0 ? $byVat['amountIncludingVat'] / $eSale['priceIncludingVat'] : 0.0);

			}
		}

		// Vente de marché surpayée : même règle que pour une vente simple, le surplus encaissé est
		// isolé au lieu d'être noyé dans les produits. Il est retiré du montant sur lequel la
		// ventilation est recalée, puis porté par sa propre ligne (plus bas).
		// Rien à faire si le règlement a déjà été scindé à l'import en caisse : le trop-perçu vit
		// alors dans une opération dédiée, qui porte un accountNumber et passe par generateLines().
		$overpayment = round($overpayment, 2);

		if($overpayment !== 0.0 and $this->hasSplitOverpaymentCash($eCash)) {
			$overpayment = 0.0;
		}

		// L'opération de caisse fait foi. L'agrégation ci-dessus suit les ventes filles réglées
		// par ce mode, ce qui donne un autre total : la part d'un taux de TVA ne se répartit pas
		// entre les modes de règlement dans les mêmes proportions que le chiffre d'affaires.
		// Sans cette normalisation, les lignes de produit et la ligne de trésorerie viennent de
		// deux calculs différents et l'écriture ne peut pas s'équilibrer.
		$byAccountsConcatenated = self::adjustToCashAmount(
			$byAccountsConcatenated,
			round(($eCash['amountExcludingVat'] ?? $eCash['amountIncludingVat']) - $overpayment, 2),
			$eCash['vat'] ?? 0
		);

		$number = 0;
		$lines = [];

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL);
		$description = \selling\SaleUi::getName($eCash['sale']);
		$document = \cash\CashUi::getName($eCash);

		if($eCash['type'] === \cash\Cash::DEBIT) { // L'argent sort de la caisse

			$counterpartType = \journal\Operation::DEBIT;
			$cashType = \journal\Operation::CREDIT;

		} else {

			$counterpartType = \journal\Operation::CREDIT;
			$cashType = \journal\Operation::DEBIT;

		}

		foreach($byAccountsConcatenated as $account => $byAccount) {

			if($this->cAccount->offsetExists($account)) {

				$eAccount = $this->cAccount->offsetGet($account);

			} else if($this->withWaitingAccount) {

				$eAccount = $this->cAccount->offsetGet(\account\AccountSetting::WAITING_ACCOUNT_SUBCLASS);

			} else {

				$eAccount = new \account\Account();
				$this->addMissingItems($eCash, $cSale);

			}

			$amount = $byAccount['amountExcludingVat'];

			$lines[] = self::getFecLine(
				eAccount    : $eAccount,
				date        : $eCash['date'],
				eCode       : $eJournalCode,
				ecritureLib : $description,
				document    : $document,
				documentDate: $eCash['date'],
				paymentDate: $eCash['date'],
				amount      : $amount,
				type        : $counterpartType,
				payment     : $eRegister['paymentMethod']['name'],
				compAuxNum  : '',
				compAuxLib  : '',
				number      : ($this->forImport ? ++$number : $this->nextNumber),
				isSummed    : TRUE,
				origin      : 'register',
				sortDate    : $eCash['date'],
				elementId   : $eCash['id'],
				vatRate     : $eCash['vatRate'],
			);

			$lastNumber = $number;

			if(round($byAccount['vat'], 2) !== 0.0) {

				if($eAccount->notEmpty() and $eAccount['vatClass'] !== NULL and $this->cAccount->offsetExists($eAccount['vatClass'])) {
					$eAccountVat = $this->cAccount[$eAccount['vatClass']] ;
				} else {
					if($eCash['type'] === \cash\Cash::CREDIT) {
						$eAccountVat = $this->cAccount[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT];
					} else if($eCash['type'] === \cash\Cash::DEBIT) {
						$eAccountVat = $this->cAccount[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT];
					}
				}

				$fecDataItem = self::getFecLine(
					eAccount    : $eAccountVat,
					date        : $eCash['date'],
					eCode       : $eJournalCode,
					ecritureLib : $description,
					document    : $document,
					documentDate: $eCash['date'],
					paymentDate: $eCash['date'],
					amount      : $byAccount['vat'],
					type        : $counterpartType,
					payment     : $eRegister['paymentMethod']['name'],
					compAuxNum  : '',
					compAuxLib  : '',
					number      : $this->forImport ? ++$number : $this->nextNumber,
					isSummed    : TRUE,
					origin      : 'register',
					sortDate    : $eCash['date'],
					elementId   : $eCash['id'],
					vatRate     : $eCash['vatRate'],
				);

				if($this->forImport) {

					$fecDataItem[self::FEC_COLUMN_NUMBER] .= '-'.$lastNumber;
					$fecDataItem[self::FEC_COLUMN_OPERATION_NATURE] .= $lastNumber;

				}

				$lines[] = $fecDataItem;

			}
		}

		if($overpayment !== 0.0 and $eFinancialYear->isCashReceipts() === FALSE) {

			$gapType = ($overpayment > 0) ? $counterpartType : $cashType;
			$eAccountGap = $this->cAccount[\account\AccountLib::getGapAccountNumber(abs($overpayment), $gapType, $eFinancialYear)] ?? new \account\Account();

			$lines[] = self::getFecLine(
				eAccount    : $eAccountGap,
				date        : $eCash['date'],
				eCode       : $eJournalCode,
				ecritureLib : $description,
				document    : $document,
				documentDate: $eCash['date'],
				paymentDate : $eCash['date'],
				amount      : abs($overpayment),
				type        : $gapType,
				payment     : $eRegister['paymentMethod']['name'],
				compAuxNum  : '',
				compAuxLib  : '',
				number      : $this->forImport ? ++$number : $this->nextNumber,
				isSummed    : TRUE,
				origin      : 'register',
				sortDate    : $eCash['date'],
				elementId   : $eCash['id'],
				vatRate     : 0,
			);

		}

		if($eFinancialYear->isCashReceipts() === FALSE) {

			$eRegisterAccount = $this->getRegisterAccount($eRegister);

			$lines[] = self::getFecLine(
				eAccount    : $eRegisterAccount,
				date        : $eCash['date'],
				eCode       : $eJournalCode,
				ecritureLib : $description,
				document    : $document,
				documentDate: $eCash['date'],
				paymentDate : $eCash['date'],
				amount      : $eCash['amountIncludingVat'],
				type        : $cashType,
				payment     : $eRegister['paymentMethod']['name'],
				compAuxNum  : '',
				compAuxLib  : '',
				number      : $this->forImport ? ++$number : $this->nextNumber,
				isSummed    : FALSE,
				origin      : 'register',
				sortDate    : $eCash['date'],
				elementId   : $eCash['id'],
				vatRate     : $eCash['vatRate'],
			);

		}

		return $lines;

	}

	/**
	 * La ligne de caisse qui écrit la reprise des acomptes de sa finale : la première de son règlement,
	 * quand ce règlement est celui qui la porte (FecLib::isDepositTakeoverPayment()). Un règlement mis au
	 * cahier pose une ligne par taux, et la reprise vaut pour la finale entière, pas pour un taux.
	 */
	private function isDepositTakeoverCash(\cash\Cash $eCash, \selling\Invoice|\invoicing\Invoicing $eDocument): bool {

		// Le règlement est facultatif sur une ligne de caisse : sans lui, la ligne solde seule sa finale
		if($eCash['payment']->empty()) {
			return TRUE;
		}

		[$source, $cInvoice, $cInvoicing] = ($eDocument instanceof \invoicing\Invoicing) ?
			[\payment\Payment::INVOICING, new \Collection(), new \Collection([$eDocument])] :
			[\payment\Payment::INVOICE, new \Collection([$eDocument]), new \Collection()];

		$cPayment = \payment\PaymentTransactionLib::getAllByElements($cInvoice, new \Collection(), $cInvoicing)[$source][$eDocument['id']];

		if(self::isDepositTakeoverPayment($eCash['payment'], $cPayment) === FALSE) {
			return FALSE;
		}

		$cashIdFirst = new \cash\CashModel()
			->wherePayment($eCash['payment'])
			->whereAccountNumber(NULL)
			->whereStatus('!=', \cash\Cash::DELETED)
			->sort(['id' => SORT_ASC])
			->getValue('id');

		return ($cashIdFirst === $eCash['id']);

	}

	/**
	 * Le règlement a-t-il déjà été scindé à l'import en caisse, avec une opération dédiée au
	 * trop-perçu ? Celle-ci porte un accountNumber (cf. cash\SuggestionLib::importCreateFromRatios()),
	 * là où les opérations de vente n'en ont pas.
	 */
	private function hasSplitOverpaymentCash(\cash\Cash $eCash): bool {

		if($eCash['payment']->empty()) {
			return FALSE;
		}

		return new \cash\CashModel()
			->wherePayment($eCash['payment'])
			->whereAccountNumber('!=', NULL)
			->whereStatus(\cash\Cash::VALID)
			->exists();

	}

	private function generateSellingLines(\cash\Cash $eCash, \cash\Register $eRegister): array {

		$field = match($eCash['source']) {
			\cash\Cash::SELL_SALE => 'sale',
			\cash\Cash::SELL_INVOICE => 'invoice',
			default => throw new \UnsupportedException('Unsupported cash source to generate Sale lines : '.$eCash['source']),
		};

		$number = 0;
		$lines = [];

		if($field === 'sale') {

			$element = $eCash['sale'];

			$isDeposit = FALSE;

		} else if($field === 'invoice') {

			$cItem = new \Collection();
			foreach($eCash['invoice']['cSale'] as $eSale) {
				$cItem->mergeCollection($eSale['cItem']);
			}
			$eCash['invoice']['cItem'] = $cItem;
			$element = $eCash['invoice'];

			$isDeposit = ($eCash['invoice']['profile'] === \selling\Invoice::DEPOSIT);

		}

		$cPayment = new \Collection([$eCash['payment']]);

		if(RatioTransactionLib::isZeroDocumentPaid($element, $cPayment)) {
			$this->addMissing($eCash, FecLib::MISSING_ZERO_DOCUMENT);
			return [];
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($eCash['date'], $this->getFinancialYears());
		$ratios = new RatioTransactionLib(
			$element,
			$this->cAccount,
			($eFinancialYear->notEmpty() and $eFinancialYear->isCashReceipts()),
			cPayment: $cPayment,
		);
		$ratiosByVat = $ratios->getByVat();

		$byVat = $ratiosByVat[(string)$eCash['vatRate']];
		$byPayment = $byVat['splitByPayments'][$eCash['payment']['id']];
		$byAccounts = $byPayment['splitByAccounts'];

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL);

		if($eCash['description'] !== NULL) {
			$description = $eCash['description'];
		} else {
			$description = \selling\InvoiceUi::getName($eCash['invoice']);
		}

		$document = \cash\CashUi::getName($eCash);

		if($eCash['type'] === \cash\Cash::DEBIT) { // L'argent sort de la caisse

			$counterpartType = \journal\Operation::DEBIT;
			$cashType = \journal\Operation::CREDIT;

		} else {

			$counterpartType = \journal\Operation::CREDIT;
			$cashType = \journal\Operation::DEBIT;

		}

		if($this->isAccrualSettlement($eCash, $element)) {

			$customerAccountLabel = $this->getImportedAccountLabel($element['accountingHash'], \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS)
				?? $this->getCustomerAccountLabel($element['customer']);

			return $this->generateAccrualSettlementLines(
				$eCash,
				$eRegister,
				thirds               : [[$this->getThirdAccount(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS, $customerAccountLabel), $eCash['amountIncludingVat']]],
				byAccounts           : self::orientToCash($byPayment),
				vatPendingAccount    : self::getSaleVatPendingAccount($element, $this->getVatChargeabilityHistory()),
				vatPendingServicePlan: NULL,
				vatAccruedAccount    : self::getVatAccruedAccount($element, FALSE, $this->getFinancialYears()),
				vatAccount           : \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
				description          : $description,
				document             : $document,
				counterpartType      : $counterpartType,
				cashType             : $cashType,
			);
		}

		// Écritures par compte
		foreach($byAccounts as $account => $byAccount) {

			if($this->cAccount->offsetExists($account)) {
				$eAccount = $this->cAccount->offsetGet($account);
			} else {
				$eAccount = new \account\Account();
				$this->addMissingItems($eCash, new \Collection([$element]));
			}

			if($isDeposit) {
				$amount = $byAccount['amountExcludingVat'] + $byAccount['vat'];
			} else {
				$amount = $byAccount['amountExcludingVat'];
			}

			$lines[] = self::getFecLine(
				eAccount    : $eAccount,
				date        : $eCash['date'],
				eCode       : $eJournalCode,
				ecritureLib : $description,
				document    : $document,
				documentDate: $eCash['date'],
				paymentDate: $eCash['date'],
				amount      : $amount,
				type        : $counterpartType,
				payment     : $eRegister['paymentMethod']['name'],
				compAuxNum  : '',
				compAuxLib  : '',
				number      : ($this->forImport ? ++$number : $this->nextNumber),
				isSummed    : TRUE,
				origin      : 'register',
				sortDate    : $eCash['date'],
				elementId   : $eCash['id'],
				vatRate     : $eCash['vatRate'],
			);

			$lastNumber = $number;

			if(round($byAccount['vat'], 2) !== 0.0) {

				$eAccountVat = $this->cAccount[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT];
				if($eAccount->notEmpty()) {
					if($eAccount['vatClass'] !== NULL and $this->cAccount->offsetExists($eAccount['vatClass'])) {
						$eAccountVat = $this->cAccount[$eAccount['vatClass']] ;
					} else {
						if(\account\AccountLabelLib::isFromClass($eAccount['class'], \account\AccountSetting::PRODUCT_ACCOUNT_CLASS)) {
							$eAccountVat = $this->cAccount[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT];
						} else if(\account\AccountLabelLib::isFromClass($eAccount['class'], \account\AccountSetting::CHARGE_ACCOUNT_CLASS)) {
							$eAccountVat = $this->cAccount[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT];
						}
					}
				}

				$fecDataItem = self::getFecLine(
					eAccount    : $eAccountVat,
					date        : $eCash['date'],
					eCode       : $eJournalCode,
					ecritureLib : $description,
					document    : $document,
					documentDate: $eCash['date'],
					paymentDate: $eCash['date'],
					amount      : $byAccount['vat'],
					type        : $counterpartType,
					payment     : $eRegister['paymentMethod']['name'],
					compAuxNum  : '',
					compAuxLib  : '',
					number      : $this->forImport ? ++$number : $this->nextNumber,
					isSummed    : TRUE,
					origin      : 'register',
					sortDate    : $eCash['date'],
					elementId   : $eCash['id'],
					vatRate     : $eCash['vatRate'],
				);

				if($this->forImport) {

					$fecDataItem[self::FEC_COLUMN_NUMBER] .= '-'.$lastNumber;
					$fecDataItem[self::FEC_COLUMN_OPERATION_NATURE] .= $lastNumber;

				}

				$lines[] = $fecDataItem;

				if($isDeposit) {

					$fecDataItem = self::getFecLine(
						eAccount    : $this->cAccount[\account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS],
						date        : $eCash['date'],
						eCode       : $eJournalCode,
						ecritureLib : $description,
						document    : $document,
						documentDate: $eCash['date'],
						paymentDate: $eCash['date'],
						amount      : $eCash['vat'],
						type        : $counterpartType === \journal\Operation::DEBIT ? \journal\Operation::CREDIT : \journal\Operation::DEBIT,
						payment     : $eRegister['paymentMethod']['name'],
						compAuxNum  : '',
						compAuxLib  : '',
						number      : $this->forImport ? ++$number : $this->nextNumber,
						isSummed    : TRUE,
						origin      : 'register',
						sortDate    : $eCash['date'],
						elementId   : $eCash['id'],
						vatRate     : $eCash['vatRate'],
					);

					$lines[] = $fecDataItem;
				}
			}
		}

		// Gestion des trop-payés. Cas extrêmement rare mais déjà rencontré.
		// Le cas nominal est traité en amont : cash\SuggestionLib::importCreateFromRatios() scinde le
		// règlement en deux opérations de caisse, la vente et le trop-perçu à 0 % de TVA. Ce qui reste
		// à loger ici est donc ce que ce cash porte ENCORE de trop-perçu, et non celui du règlement
		// (`getOverpayment()['splitByPayments']`), qui serait compté une seconde fois après scission.
		// En pratique, seuls les surpaiements survenus APRÈS l'import en caisse passent par ici.
		if(empty($ratios->getOverpayment()) === FALSE and $eFinancialYear->isCashReceipts() === FALSE) {

			$overpayment = array_reduce(
				$lines,
				fn(float $sold, array $line) => $sold + $line[self::FEC_COLUMN_CREDIT] - $line[self::FEC_COLUMN_DEBIT],
				0.0
			);
			$overpayment = round(($cashType === \journal\Operation::DEBIT ? 1 : -1) * $eCash['amountIncludingVat'] - $overpayment, 2);

		} else {

			$overpayment = 0.0;

		}

		if($overpayment !== 0.0) {

			$gapType = ($overpayment > 0) ? $counterpartType : $cashType;
			$eAccountGap = $this->cAccount[\account\AccountLib::getGapAccountNumber(abs($overpayment), $gapType, $eFinancialYear)] ?? new \account\Account();

			$lines[] = self::getFecLine(
				eAccount    : $eAccountGap,
				date        : $eCash['date'],
				eCode       : $eJournalCode,
				ecritureLib : $description,
				document    : $document,
				documentDate: $eCash['date'],
				paymentDate: $eCash['date'],
				amount      : abs($overpayment),
				type        : $gapType,
				payment     : $eRegister['paymentMethod']['name'],
				compAuxNum  : '',
				compAuxLib  : '',
				number      : ($this->forImport ? ++$number : $this->nextNumber),
				isSummed    : TRUE,
				origin      : 'register',
				sortDate    : $eCash['date'],
				elementId   : $eCash['id'],
				vatRate     : 0,
			);

		}

		if($eFinancialYear->isCashReceipts() === FALSE) {

			$eRegisterAccount = $this->getRegisterAccount($eRegister);

			$lines[] = self::getFecLine(
				eAccount    : $eRegisterAccount,
				date        : $eCash['date'],
				eCode       : $eJournalCode,
				ecritureLib : $description,
				document    : $document,
				documentDate: $eCash['date'],
				paymentDate: $eCash['date'],
				amount      : $eCash['amountIncludingVat'],
				type        : $cashType,
				payment     : $eRegister['paymentMethod']['name'],
				compAuxNum  : '',
				compAuxLib  : '',
				number      : $this->forImport ? ++$number : $this->nextNumber,
				isSummed    : FALSE,
				origin      : 'register',
				sortDate    : $eCash['date'],
				elementId   : $eCash['id'],
				vatRate     : $eCash['vatRate'],
			);

		}

		return $lines;

	}

	/**
	 * Le règlement d'une facture électronique au cahier, vente ou achat, sous les deux règles d'une
	 * facture de vente (generateSellingLines()) : le produit ou la charge et sa TVA contre le cahier tant
	 * que le document n'a pas de pièce de tiers (D7), le tiers contre le cahier dès qu'il en a une. Le
	 * sens vient de la ligne de caisse, qui dit si l'argent entre ou sort, et la ventilation est ramenée
	 * à ses montants, signe compris : validée, elle ne bouge plus quand la facture reçoit d'autres règlements.
	 *
	 * Hors règlement d'un tiers, un acompte et sa finale suivent le chemin bancaire (FecLib::generateFecData()) :
	 * l'acompte porte l'avance (4191 ou 409) et sa TVA à régulariser (44587), la finale reprend ses acomptes
	 * (FecLib::generateInvoicingDepositTakeover()). Au livre des recettes, l'acompte d'un achat s'écrit comme un
	 * achat (FecLib::isDepositAdvance()). Réglant un tiers, la reprise appartient à la pièce de la finale.
	 */
	private function generateInvoicingLines(\cash\Cash $eCash, \cash\Register $eRegister): array {

		$eInvoicing = $eCash['invoicing'];

		InvoicingLib::attachItemsToLines(new \Collection([$eInvoicing]));

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($eCash['date'], $this->getFinancialYears());
		$isCashReceipts = ($eFinancialYear->notEmpty() and $eFinancialYear->isCashReceipts());
		$isDeposit = self::isDepositAdvance($eInvoicing['profile'], $eInvoicing->isBuyer(), $isCashReceipts);

		$ratios = new RatioTransactionLib(
			$eInvoicing,
			$this->cAccount,
			$isCashReceipts,
			cPayment: new \Collection([$eCash['payment']]),
		);

		$byPayment = $ratios->getByVat()[(string)$eCash['vatRate']]['splitByPayments'][$eCash['payment']['id']];
		$byAccounts = self::adjustToCashAmount($byPayment['splitByAccounts'], $eCash['amountExcludingVat'], $eCash['vat']);

		$isPurchase = $eInvoicing->isBuyer();
		$vatAccount = $isPurchase ? \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT : \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT;

		if($eCash['description'] !== NULL) {
			$description = $eCash['description'];
		} else {
			$description = \invoicing\InvoicingUi::getName($eInvoicing);
		}

		$document = \cash\CashUi::getName($eCash);

		if($eCash['type'] === \cash\Cash::DEBIT) {

			$counterpartType = \journal\Operation::DEBIT;
			$cashType = \journal\Operation::CREDIT;

		} else {

			$counterpartType = \journal\Operation::CREDIT;
			$cashType = \journal\Operation::DEBIT;

		}

		if($this->isAccrualSettlement($eCash, $eInvoicing)) {

			$thirdClass = $isPurchase ? \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS : \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS;
			$thirdAccountLabel = $this->getImportedAccountLabel($eInvoicing['accountingHash'], $thirdClass) ?? self::getThirdPartyAccountLabel($eInvoicing);

			if($isPurchase) {
				[$vatPendingAccount, $vatPendingServicePlan] = self::getPurchaseVatPending($eInvoicing, \financialYear\FinancialYearLib::getFinancialYearForDate($eInvoicing['date'], $this->getFinancialYears()));
				$amountAsset = self::getAssetAmount(['splitByAccounts' => $byAccounts]);
			} else {
				[$vatPendingAccount, $vatPendingServicePlan] = [self::getSaleVatPendingAccount($eInvoicing, $this->getVatChargeabilityHistory()), NULL];
				$amountAsset = 0.0;
			}

			$amountThird = round($eCash['amountIncludingVat'] - $amountAsset, 2);
			$thirds = [];

			if($amountThird !== 0.0) {
				$thirds[] = [$this->getThirdAccount($thirdClass, $thirdAccountLabel), $amountThird];
			}

			if($amountAsset !== 0.0) {
				$thirds[] = [$this->getThirdAccount(\account\AccountSetting::THIRD_ACCOUNT_ASSET_SUPPLIER_DEBT_CLASS, NULL), $amountAsset];
			}

			return $this->generateAccrualSettlementLines(
				$eCash,
				$eRegister,
				thirds               : $thirds,
				byAccounts           : $byAccounts,
				vatPendingAccount    : $vatPendingAccount,
				vatPendingServicePlan: $vatPendingServicePlan,
				vatAccruedAccount    : self::getVatAccruedAccount($eInvoicing, $isPurchase, $this->getFinancialYears()),
				vatAccount           : $vatAccount,
				eInvoicing           : $eInvoicing,
				isPurchase           : $isPurchase,
				description          : $description,
				document             : $document,
				counterpartType      : $counterpartType,
				cashType             : $cashType,
			);

		}

		$eJournalCode = \journal\JournalCodeLib::askByCode($isPurchase ? \journal\JournalSetting::JOURNAL_CODE_BUY : \journal\JournalSetting::JOURNAL_CODE_SELL);

		$number = 0;

		$getLine = fn(\account\Account|\company\GenericAccount $eAccount, float $amount, string $type, ?int $number, bool $isSummed) => self::getFecLine(
			eAccount    : $eAccount,
			date        : $eCash['date'],
			eCode       : $eJournalCode,
			ecritureLib : $description,
			document    : $document,
			documentDate: $eCash['date'],
			paymentDate : $eCash['date'],
			amount      : $amount,
			type        : $type,
			payment     : $eRegister['paymentMethod']['name'],
			compAuxNum  : '',
			compAuxLib  : '',
			number      : $number,
			isSummed    : $isSummed,
			origin      : 'register',
			sortDate    : $eCash['date'],
			elementId   : $eCash['id'],
			vatRate     : $eCash['vatRate'],
		);

		$lines = [];

		$getAccountVat = function(\account\Account|\company\GenericAccount $eAccount) use($vatAccount): \account\Account|\company\GenericAccount {

			if($eAccount->notEmpty() and $eAccount['vatClass'] !== NULL and $this->cAccount->offsetExists($eAccount['vatClass'])) {
				return $this->cAccount[$eAccount['vatClass']];
			} else {
				return $this->cAccount[$vatAccount];
			}

		};

		[$vatDeductedLines, $vatAccruedLines] = $this->getCashVatDeductedLines($eCash, $eInvoicing, $ratios, $byAccounts, $isPurchase, $isCashReceipts, $getAccountVat);

		foreach($byAccounts as $account => $byAccount) {

			$eAccount = $this->cAccount[$account] ?? new \account\Account();

			if($isDeposit) {
				$amount = round($byAccount['amountExcludingVat'] + $byAccount['vat'], 2);
			} else {
				$amount = $byAccount['amountExcludingVat'];
			}

			$lines[] = $getLine(
				$eAccount,
				$amount,
				($amount < 0) ? $cashType : $counterpartType,
				$this->forImport ? ++$number : $this->nextNumber,
				TRUE,
			);

			$lastNumber = $number;

			if(round($byAccount['vat'], 2) === 0.0) {
				continue;
			}

			$eAccountVat = $getAccountVat($eAccount);

			// La part que la déclaration a déjà déduite solde le 44585, ou le 44586 que la constatation a crédité, comme au
			// règlement par la banque (FecLib::generateFecData())
			$vatDeductedShare = $vatDeductedLines[$account] ?? 0.0;
			$vatDeductedParts = $this->getVatDeductedParts($vatDeductedShare, $vatAccruedLines[$account] ?? 0.0);
			$vatAmount = $byAccount['vat'];

			if($vatDeductedShare === round($vatAmount, 2)) {
				[$eAccountVat, $vatAmount] = array_shift($vatDeductedParts);
			} else if($vatDeductedShare !== 0.0) {
				$vatAmount = round($vatAmount - $vatDeductedShare, 2);
			}

			$lineVat = $getLine(
				$eAccountVat,
				$vatAmount,
				($byAccount['vat'] < 0) ? $cashType : $counterpartType,
				$this->forImport ? ++$number : $this->nextNumber,
				TRUE,
			);

			if($this->forImport) {

				$lineVat[self::FEC_COLUMN_NUMBER] .= '-'.$lastNumber;
				$lineVat[self::FEC_COLUMN_OPERATION_NATURE] .= $lastNumber;

			}

			$lines[] = $lineVat;

			foreach($vatDeductedShare === 0.0 ? [] : $vatDeductedParts as [$eAccountDeducted, $amountDeducted]) {

				$lines[] = $getLine(
					$eAccountDeducted,
					$amountDeducted,
					($byAccount['vat'] < 0) ? $cashType : $counterpartType,
					$this->forImport ? ++$number : $this->nextNumber,
					TRUE,
				);

			}

			if($isDeposit) {

				$lines[] = $getLine(
					$this->cAccount[\account\AccountSetting::VAT_TO_REGULATE_DEPOSIT_CLASS],
					$byAccount['vat'],
					($byAccount['vat'] < 0) ? $counterpartType : $cashType,
					$this->forImport ? ++$number : $this->nextNumber,
					TRUE,
				);

			}

		}

		if($eInvoicing['deposits'] !== [] and $this->isDepositTakeoverCash($eCash, $eInvoicing)) {

			$cInvoicingDeposit = InvoicingLib::getByIds($eInvoicing['deposits']);

			foreach($this->generateInvoicingDepositTakeover($cInvoicingDeposit, $eCash['date'], $document, $eInvoicing, $eCash['id'], isPurchase: $isPurchase, isCashReceipts: $isCashReceipts) as $lineTakeover) {
				$lines[] = $lineTakeover;
			}

		}

		if($isCashReceipts === FALSE) {

			$lines[] = $getLine(
				$this->getRegisterAccount($eRegister),
				$eCash['amountIncludingVat'],
				$cashType,
				$this->forImport ? ++$number : $this->nextNumber,
				FALSE,
			);

		}

		return $lines;

	}

	/**
	 * La part de la taxe déduite avant règlement (`\vat\DeclarationPurchaseLib::getDeducted()`) que prend chaque ligne de
	 * taxe d'une ligne de caisse, par compte, signée comme elle. Le règlement se répartit sur ses lignes de caisse, une par
	 * taux, au prorata de leur taxe : chaque ligne se calcule seule, et les mêmes partages refaits à chaque ligne donnent au
	 * dernier taux et au dernier compte le reste au centime. Ce que le règlement porte sur un compte de taxe est la somme
	 * signée de ses taux, lue dans le sens de la pièce : un taux dont la taxe nette des acomptes est négative prend une part
	 * de son signe. Ce que le règlement ne porte pas sur un compte de taxe passe sur l'autre (balanceVatDeducted()).
	 *
	 * La part au 44586 du règlement (`\vat\DeclarationPurchaseLib::getAccrued()`) se prend sur chaque part au prorata de
	 * la part déduite du règlement, sans le reste au centime : chaque ligne de caisse se calcule seule.
	 *
	 * @return array{0: array<string, float>, 1: array<string, float>} La part déduite de chaque compte, et sa part au 44586
	 */
	private function getCashVatDeductedLines(\cash\Cash $eCash, \invoicing\Invoicing $eInvoicing, RatioTransactionLib $ratios, array $byAccounts, bool $isPurchase, bool $isCashReceipts, \Closure $getAccountVat): array {

		if($eCash['payment']->empty() or $this->cAccount->offsetExists(\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS) === FALSE) {
			return [[], []];
		}

		$deducted = $this->getVatDeducted($eInvoicing, $isPurchase, $isCashReceipts, isAccrual: FALSE)[$eCash['payment']['id']] ?? NULL;

		if($deducted === NULL) {
			return [[], []];
		}

		$accrued = (float)($deducted['accrued'] ?? 0.0);
		$deducted = ['vat' => $deducted['vat'], 'vatAsset' => $deducted['vatAsset']];
		$ratioAccrued = (round($deducted['vat'] + $deducted['vatAsset'], 2) > 0.0) ? min(1.0, $accrued / round($deducted['vat'] + $deducted['vatAsset'], 2)) : 0.0;

		// La taxe du règlement par taux et par compte de taxe
		$byRate = [];

		foreach($ratios->getByVat() as $vatRate => $ratio) {

			foreach(($ratio['splitByPayments'][$eCash['payment']['id']]['splitByAccounts'] ?? []) as $splitByAccount) {

				$property = self::getVatDeductedProperty($getAccountVat($this->cAccount[(string)$splitByAccount['account']] ?? new \account\Account()));

				if($property !== NULL) {
					$byRate[(string)$vatRate][$property] = ($byRate[(string)$vatRate][$property] ?? 0.0) + $splitByAccount['vat'];
				}

			}

		}

		// Chaque taux pèse la taxe de sa ligne de caisse, nette des acomptes que reprend la finale (adjustToCashAmount())
		$vatByRate = [];

		foreach(\cash\Cash::model()
			->select('vatRate', 'vat')
			->whereRegister($eCash['register'])
			->wherePayment($eCash['payment'])
			->getCollection() as $eCashPayment) {
			$vatByRate[(string)$eCashPayment['vatRate']] = (float)$eCashPayment['vat'];
		}

		foreach($byRate as $vatRate => $byProperty) {

			$vatRatio = round(array_sum($byProperty), 2);

			if(isset($vatByRate[$vatRate]) and $vatRatio !== 0.0 and round($vatByRate[$vatRate] - $vatRatio, 2) !== 0.0) {
				foreach($byProperty as $property => $vat) {
					$byRate[$vatRate][$property] = round($vat * $vatByRate[$vatRate] / $vatRatio, 2);
				}
			}

		}

		$carried = [];

		foreach($byRate as $byProperty) {
			foreach($byProperty as $property => $vat) {
				$carried[$property] = ($carried[$property] ?? 0.0) + $vat;
			}
		}

		// Le sens de la pièce, qui oriente chaque taux et chaque compte comme la part déduite
		$sign = (array_sum($carried) < 0.0) ? -1 : 1;

		foreach($byRate as $vatRate => $byProperty) {
			foreach($byProperty as $property => $vat) {
				$byRate[$vatRate][$property] = $sign * $vat;
			}
		}

		$deducted = self::balanceVatDeducted($deducted, array_map(fn(float $vat) => $sign * $vat, $carried));

		$shareOfRate = self::shareOut($deducted, $byRate)[(string)$eCash['vatRate']] ?? [];

		$byAccount = [];

		foreach($byAccounts as $account => $values) {

			$property = self::getVatDeductedProperty($getAccountVat($this->cAccount[$account] ?? new \account\Account()));

			if($property !== NULL and round($values['vat'], 2) !== 0.0) {
				$byAccount[$account][$property] = $sign * $values['vat'];
			}

		}

		$shares = [];
		$sharesAccrued = [];

		foreach(self::shareOut($shareOfRate, $byAccount) as $account => $share) {

			$oriented = round(array_sum($share), 2);

			$shares[$account] = round($sign * $oriented, 2);
			$sharesAccrued[$account] = ($oriented > 0.0) ? round($sign * (($ratioAccrued === 1.0) ? $oriented : round($oriented * $ratioAccrued, 2)), 2) : 0.0;

		}

		return [$shares, $sharesAccrued];

	}

	/**
	 * Répartit chaque montant de `$amounts` sur les parts qui portent la même clé, au prorata, la dernière prenant le reste,
	 * sans qu'aucune part dépasse son poids. Une part de poids négatif est négative, au plus son poids.
	 */
	private static function shareOut(array $amounts, array $weights): array {

		$shares = [];

		foreach($amounts as $property => $amount) {

			$left = (float)$amount;
			$total = round(array_sum(array_column($weights, $property)), 2);
			$keys = array_keys(array_filter($weights, fn(array $weight) => isset($weight[$property])));
			$lastKey = ($keys === []) ? NULL : $keys[array_key_last($keys)];

			foreach($keys as $key) {

				$weight = $weights[$key][$property];
				$share = ($key === $lastKey or $total === 0.0) ? $left : round($amount * $weight / $total, 2);
				// Une part au prorata ne dépasse ce qui reste que si une part de poids négatif vient après elle, qui le rendra
				$share = ($weight < 0.0) ? round(min(max($share, $weight), 0.0), 2) : round(min($share, $weight), 2);

				$left = round($left - $share, 2);
				$shares[$key][$property] = $share;

			}

		}

		return $shares;

	}

	/**
	 * La ventilation par compte d'une part de règlement, dans le sens de la ligne de caisse : la part
	 * d'un avoir est négative quand sa ligne de caisse ne porte que des montants positifs. Ce qui reste
	 * négatif ensuite est une ligne du document de signe contraire à son total.
	 */
	private static function orientToCash(array $byPayment): array {

		$sign = ($byPayment['amountIncludingVat'] < 0) ? -1 : 1;
		$byAccounts = [];

		foreach($byPayment['splitByAccounts'] as $account => $byAccount) {

			$byAccounts[$account] = [
				'amountExcludingVat' => $sign * $byAccount['amountExcludingVat'],
				'vat' => $sign * $byAccount['vat'],
			] + $byAccount;

		}

		return $byAccounts;

	}

	/**
	 * La ligne solde une pièce de tiers (FecLib::acceptSettlement()) : elle entre en pièce de règlement,
	 * caisse contre tiers, et non en produit contre caisse. Un document qui peut encore entrer à
	 * l'engagement reste sur le circuit d'aujourd'hui (D7 : la journée de caisse porte son produit), et
	 * les sélections de l'import l'écartent dès qu'un de ses règlements est en caisse
	 * (FecLib::acceptAccrualDocument()).
	 */
	private function isAccrualSettlement(\cash\Cash $eCash, \selling\Sale|\selling\Invoice|\invoicing\Invoicing $eDocument): bool {

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($eCash['date'], $this->getFinancialYears());

		return self::acceptSettlement($eDocument, $eFinancialYear, $this->getFinancialYears());

	}

	/**
	 * Caisse contre tiers pour le TTC de la ligne, et la TVA de l'attente vers son compte, collecté ou
	 * déductible, pour la part réglée (D2, D15), ou de la constatation à la clôture d'un exercice en
	 * trésorerie (FecLib::getVatWaitingAccount()) : la pièce d'un règlement bancaire
	 * (FecLib::generateAccrualPaymentData()) avec la caisse à la place de la banque, et le journal de
	 * caisse à la place du journal de banque : les journaux de vente et d'achat ne portent que la
	 * facture. La ligne porte un seul taux, le montant est le sien.
	 *
	 * Les tiers et la ventilation arrivent dans le sens de la ligne de caisse : un montant négatif
	 * passe de l'autre côté.
	 */
	private function generateAccrualSettlementLines(
		\cash\Cash $eCash,
		\cash\Register $eRegister,
		array $thirds,
		array $byAccounts,
		?string $vatPendingAccount,
		?string $vatPendingServicePlan,
		?string $vatAccruedAccount,
		string $vatAccount,
		string $description,
		string $document,
		string $counterpartType,
		string $cashType,
		\invoicing\Invoicing $eInvoicing = new \invoicing\Invoicing(),
		bool $isPurchase = FALSE,
	): array {

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_CASH);

		$entries = [
			[$this->getRegisterAccount($eRegister), $eCash['amountIncludingVat'], $cashType, FALSE, 0],
		];

		foreach($thirds as [$eAccountThird, $amount]) {
			$entries[] = [$eAccountThird, $amount, $counterpartType, TRUE, 0];
		}

		// Le reliquat de TVA des acomptes d'achat restée en attente passe avec le règlement qui le fait sortir, comme à la banque
		// (FecLib::getPurchaseDepositVatOfPayment()) : il n'y en a que si la pièce a un compte d'attente, celui de l'acompte ou d'une
		// finale dont la TVA attend son paiement
		[$depositShares, $isDepositOverridden] = ($isPurchase and $eInvoicing->notEmpty()) ? $this->getPurchaseDepositVatOfPayment($eInvoicing, $eCash['payment']) : [[], FALSE];

		foreach($depositShares as ['vatRate' => $vatRate, 'account' => $account, 'vat' => $vat]) {

			$eAccount = $this->cAccount[$account] ?? new \account\Account();

			if($eAccount->notEmpty() and $eAccount['vatClass'] !== NULL and $this->cAccount->offsetExists($eAccount['vatClass'])) {
				$eAccountVat = $this->cAccount[$eAccount['vatClass']];
			} else {
				$eAccountVat = $this->cAccount[$vatAccount];
			}

			$entries[] = [$this->cAccount[$vatPendingAccount], $vat, $cashType, TRUE, (float)$vatRate];
			$entries[] = [$eAccountVat, $vat, $counterpartType, TRUE, (float)$vatRate];

		}

		if($isDepositOverridden) {
			$byAccounts = [];
		}

		$waitingLines = [];

		foreach($byAccounts as $account => $byAccount) {

			$vatWaitingAccount = self::getVatWaitingAccount($vatPendingAccount, $vatPendingServicePlan, $vatAccruedAccount, (string)$account);

			if(round($byAccount['vat'], 2) !== 0.0 and $vatWaitingAccount !== NULL) {
				$waitingLines[(string)$account] = ['vat' => $byAccount['vat'], 'waiting' => $vatWaitingAccount];
			}

		}

		// La caisse règle comme la banque : ce que la clôture a soldé au 44585 ne bascule pas (FecLib::getVatAccruedLines())
		$vatAccruedLines = $this->getVatAccruedLines($eInvoicing, $eCash['payment'], $eCash['accountingHash'], $isPurchase, $vatAccruedAccount, $waitingLines);

		foreach($byAccounts as $account => $byAccount) {

			if(isset($waitingLines[(string)$account]) === FALSE) {
				continue;
			}

			$vatWaitingAccount = $waitingLines[(string)$account]['waiting'];
			$sign = ($byAccount['vat'] < 0) ? -1 : 1;
			['waiting' => $amountWaiting, 'deducted' => $amountDeducted] = $vatAccruedLines[(string)$account];

			$eAccount = $this->cAccount[$account] ?? new \account\Account();

			if($eAccount->notEmpty() and $eAccount['vatClass'] !== NULL and $this->cAccount->offsetExists($eAccount['vatClass'])) {
				$eAccountVat = $this->cAccount[$eAccount['vatClass']];
			} else {
				$eAccountVat = $this->cAccount[$vatAccount];
			}

			foreach([
				[$this->cAccount[$vatWaitingAccount] ?? new \account\Account(), $amountWaiting, $cashType],
				[$eAccountVat, round($amountWaiting - $amountDeducted, 2), $counterpartType],
				[$this->cAccount[\account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS] ?? new \account\Account(), $amountDeducted, $counterpartType],
			] as [$eAccountLine, $amount, $type]) {

				if($amount !== 0.0) {
					$entries[] = [$eAccountLine, $sign * $amount, $type, TRUE, $eCash['vatRate']];
				}

			}

		}

		$number = 0;
		$lines = [];

		foreach($entries as [$eAccount, $amount, $type, $isSummed, $vatRate]) {

			if($amount < 0) {
				$type = match($type) {
					\journal\Operation::DEBIT => \journal\Operation::CREDIT,
					\journal\Operation::CREDIT => \journal\Operation::DEBIT,
				};
			}

			$lines[] = self::getFecLine(
				eAccount    : $eAccount,
				date        : $eCash['date'],
				eCode       : $eJournalCode,
				ecritureLib : $description,
				document    : $document,
				documentDate: $eCash['date'],
				paymentDate : $eCash['date'],
				amount      : $amount,
				type        : $type,
				payment     : $eRegister['paymentMethod']['name'],
				compAuxNum  : '',
				compAuxLib  : '',
				number      : $this->forImport ? ++$number : $this->nextNumber,
				isSummed    : $isSummed,
				origin      : 'register',
				sortDate    : $eCash['date'],
				elementId   : $eCash['id'],
				vatRate     : $vatRate,
			);

		}

		return $lines;

	}

}
