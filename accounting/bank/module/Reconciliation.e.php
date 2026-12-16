<?php
namespace bank;

class Reconciliation extends ReconciliationElement {

	public static function getSelection(): array {
		return parent::getSelection() +
			[
				'payment' => \payment\PaymentElement::getSelection(),
				'cash' => \cash\CashElement::getSelection() + ['register' => \cash\RegisterElement::getSelection() + ['paymentMethod' => ['id', 'name']]],
				'wallet' => \payment\WalletElement::getSelection() + ['customer' => \selling\CustomerElement::getSelection()],
				'invoice' => \selling\InvoiceElement::getSelection() + [
					'customer' => \selling\CustomerElement::getSelection(),
					'invoicing' => \invoicing\InvoicingElement::getSelection()
				],
				'sale' => \selling\SaleElement::getSelection() + ['customer' => \selling\CustomerElement::getSelection()],
				'cashflow' => CashflowElement::getSelection() + ['account' => ['id', 'accountNumber']],
				'invoicing' => \invoicing\InvoicingElement::getSelection(),
			];
	}

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public function acceptDelete(): bool {

		return match($this['source']) {
			Reconciliation::SALE, Reconciliation::INVOICE, Reconciliation::INVOICING => ($this['accountingHash'] === NULL and $this->acceptUndo()),
			Reconciliation::WALLET => FALSE,
			Reconciliation::CASH => $this['cash']->acceptDelete(),
		};

	}

	public function acceptDeleteOperations(): bool {

		return match($this['source']) {
			Reconciliation::SALE, Reconciliation::INVOICE, Reconciliation::INVOICING => ($this['accountingHash'] !== NULL and $this->acceptUndo()),
			Reconciliation::WALLET, Reconciliation::CASH => FALSE,
		};

	}

	/**
	 * Un règlement clos ne se supprime pas (`PaymentLib::deleteInternal()`) : l'annulation le garde et le
	 * détache seulement du mouvement (`ReconciliationLib::releasePayment()`). C'est ce qui laisse défaire le
	 * rapprochement d'une facture que la plateforme a constatée encaissée, et qui le reste.
	 */
	private function acceptUndo(): bool {

		$isPaymentClosed = ($this['payment']->notEmpty() and $this['payment']['closed']);

		return match($this['source']) {
			Reconciliation::SALE => TRUE,
			Reconciliation::INVOICE => (
				$isPaymentClosed or
				$this['invoice']['invoicing']->empty() or
				$this['invoice']['invoicing']->isDead() or
				in_array($this['invoice']['invoicing']['pdpStatus'], \invoicing\InvoicingSetting::CLOSED_STATUSES) === FALSE
			),
			// Seul le règlement d'une facture électronique morte se détache, `ReconciliationLib::delete()` laissant les autres en place
			Reconciliation::INVOICING => $this['invoicing']->isDead(),
		};

	}

	public function needsCustomer(): bool {

		$this->expects(['source']);

		return in_array($this['source'], [Reconciliation::SALE, Reconciliation::INVOICE]);

	}


	public function needsThirdParty(): bool {

		$this->expects(['source']);

		return in_array($this['source'], [Reconciliation::INVOICING]);

	}

	/**
	 * Un rapprochement règle un achat quand il porte une facture électronique dont la structure est
	 * l'acheteur : une auto-facture reçue la fait vendeur (`\invoicing\Invoicing::isBuyer()`), et reste une
	 * vente.
	 */
	public function isPurchase(): bool {

		$this->expects(['source']);

		return (
			$this['source'] === Reconciliation::INVOICING and
			$this['invoicing']->notEmpty() and
			$this['invoicing']->isBuyer()
		);

	}

	public function isSameDirection(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $eElement): bool {

		$this->expects(['cashflow' => ['type']]);

		$isIncoming = ($eElement instanceof \invoicing\Invoicing) ? $eElement->isIncomingFlow() : ((float)$eElement['priceIncludingVat'] >= 0);

		return $isIncoming === ($this['cashflow']['type'] === Cashflow::CREDIT);

	}

	public function isCompensation(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $eElement): bool {

		$isCreditNote = ((float)$eElement['priceIncludingVat'] < 0 or ($eElement instanceof \invoicing\Invoicing and $eElement->isCreditNote()));

		return ($isCreditNote and $this->isSameDirection($eElement) === FALSE);

	}

	/** Le document que le rapprochement règle, qu'il passe par un règlement déjà saisi ou non. */
	public function getDocumentKey(): string {

		$this->expects(['source']);

		return $this['source'].'-'.$this[$this['source']]['id'];

	}

	/**
	 * La commission que le rapprochement retiendrait (`amount`), si ce qu'il règle la porte, et ce qu'il
	 * en est du règlement : `isFitting` quand le règlement, trouvé ou à créer, fait le virement plus la
	 * commission au seuil près, `isEntered` quand le document porte un règlement que la structure a saisi
	 * et que rien n'a rapproché, et non celui qu'un rapprochement a créé. NULL quand aucune commission ne
	 * se lit.
	 */
	private function getCommissionDue(\Collection $cReconciliationOther, \PropertyList $l): ?array {

		if(
			$l->isBuilt(['amount', 'creditNotes']) === FALSE or
			$cReconciliationOther->notEmpty() or
			$this['cReconciliationCreditNote']->notEmpty() or
			in_array($this['source'], [Reconciliation::SALE, Reconciliation::INVOICE], TRUE) === FALSE or
			$this['cashflow']->getCommission() === 0.0
		) {
			return NULL;
		}

		$eDocument = $this->getDocumentForStructure();

		if($eDocument->empty() or $this->isCompensation($eDocument)) {
			return NULL;
		}

		$commission = $this['cashflow']->getCommission();

		$ePayment = $this['payment']->notEmpty() ?
			$this['payment'] :
			ReconciliationLib::getPaymentNotReconciliated($eDocument, round(abs($this['amount']) + $commission, 2));

		$due = $ePayment->notEmpty() ? abs($ePayment['amountIncludingVat']) : self::getDocumentAmountLeft($eDocument);

		return [
			'amount' => $commission,
			'isFitting' => (abs(round($due - abs($this['amount']) - $commission, 2)) <= \structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax']),
			'isEntered' => (
				$ePayment->notEmpty() or
				\payment\PaymentTransactionLib::getAll($eDocument)
					->find(fn(\payment\Payment $ePaymentDocument) => ($ePaymentDocument['status'] === \payment\Payment::PAID and $ePaymentDocument->acceptReconciliateCashflow()))
					->notEmpty()
			),
		];

	}

	/**
	 * Le document que le rapprochement règle, relu dans la structure. Vide pour une source qui n'en a pas
	 * (caisse, cagnotte) ou quand le document n'a pas été posé.
	 */
	private function getDocumentForStructure(): \selling\Sale|\selling\Invoice|\invoicing\Invoicing {

		$property = match($this['source'] ?? NULL) {
			Reconciliation::SALE => 'sale',
			Reconciliation::INVOICE => 'invoice',
			Reconciliation::INVOICING => 'invoicing',
			default => NULL
		};

		if($property === NULL or isset($this[$property]) === FALSE or $this[$property]->empty()) {
			return new \selling\Sale();
		}

		return match($property) {
			'sale' => ReconciliationLib::getSaleForStructure($this['sale']['id']),
			'invoice' => ReconciliationLib::getInvoiceForStructure($this['invoice']['id']),
			'invoicing' => \invoicing\InvoicingLib::getById($this['invoicing']['id'])
		};

	}

	/**
	 * Un règlement déjà enregistré se rapproche avec son propre mode, quel qu'il soit : rien ne se
	 * choisit à ce moment-là (décidé le 2026-11-24). Sinon le mode posté doit être de ceux avec
	 * lesquels on paie un fournisseur, sans repli quand il ne l'est pas, et sans mode posté, celui que
	 * l'opération bancaire a appris ne sert que s'il en est.
	 */
	private function acceptPurchaseMethod(\payment\Method &$eMethod): bool {

		if($this['payment']->notEmpty()) {
			$eMethod = $this['payment']['method'];
			return $eMethod->notEmpty();
		}

		if($eMethod->notEmpty()) {
			$eMethod = \payment\MethodLib::getForPurchase(\structure\Structure::getConnected())[$eMethod['id']] ?? new \payment\Method();
			return $eMethod->notEmpty();
		}

		$eMethod = $this['cashflow']['suggestedMethod'];

		return ($eMethod->notEmpty() and $eMethod->acceptPurchase());

	}

	public static function getAmountLeft(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $eElement): float {

		return round(($eElement['netPriceIncludingVat'] ?? $eElement['priceIncludingVat']) - $eElement['paymentAmount'], 2);

	}

	public static function getDocumentDate(\selling\Sale|\selling\Invoice|\invoicing\Invoicing|\payment\Payment $eElement): ?string {

		if($eElement instanceof \selling\Sale) {
			return $eElement['deliveredAt'];
		} else if($eElement instanceof \payment\Payment) {
			return $eElement['paidAt'];
		} else {
			return $eElement['date'];
		}

	}

	/**
	 * La valeur de la case `documents[]` d'une ligne du panneau, que l'enregistrement relit pour
	 * retrouver le règlement ou le document coché.
	 */
	public static function getCheckboxValue(\selling\Sale|\selling\Invoice|\invoicing\Invoicing|\payment\Payment $eElement): string {

		if($eElement instanceof \payment\Payment) {
			$kind = 'payment';
		} else if($eElement instanceof \selling\Sale) {
			$kind = Reconciliation::SALE;
		} else if($eElement instanceof \selling\Invoice) {
			$kind = Reconciliation::INVOICE;
		} else {
			$kind = Reconciliation::INVOICING;
		}

		return $kind.'-'.$eElement['id'];

	}

	public static function getDocumentAmountLeft(\selling\Sale|\selling\Invoice|\invoicing\Invoicing|\payment\Payment $eElement): float {

		if($eElement instanceof \payment\Payment) {
			return abs($eElement['amountIncludingVat']);
		} else if(self::isRefundDocument($eElement)) {
			return \payment\OverpaidLib::getRefundLeft($eElement);
		} else {
			return abs(self::getAmountLeft($eElement));
		}

	}

	/**
	 * Une pièce trop payée dont la structure a choisi de rendre le trop-perçu, et qui en a encore à rendre : ce qui lui
	 * reste à rapprocher est ce reste à rendre, d'un virement sortant (`ReconciliationLib::getRefundCollection()`).
	 */
	public static function isRefundDocument(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $eElement): bool {

		return (
			($eElement instanceof \selling\Sale or $eElement instanceof \selling\Invoice) and
			$eElement->acceptReconciliateRefund()
		);

	}

	/** Le virement sortant rend le trop-perçu d'une pièce dont la structure a choisi « Rembourser le client ». */
	public function isRefund(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $eElement): bool {

		$this->expects(['cashflow' => ['type']]);

		return (
			$this['cashflow']['type'] === Cashflow::DEBIT and
			self::isRefundDocument($eElement)
		);

	}

	public static function properties(\PropertyList $l): void {

		$l->property('payment')
			->addAfterCheck('reconcilable', function(\payment\Payment &$ePayment): bool {

				if($ePayment->empty()) {
					return TRUE;
				}

				$ePayment = ReconciliationLib::getPaymentForStructure($ePayment);

				if($ePayment->empty() or $ePayment->acceptReconciliateCashflow() === FALSE) {
					return FALSE;
				}

				// Check contraintes :
				// si sale => confirmed, prepare, delivered
				// si market => closed
				if($ePayment['source'] === \payment\Payment::SALE) {

					$eSale = \selling\SaleLib::getById($ePayment['sale']);

					if(ReconciliationLib::isSaleReconcilable($eSale, $ePayment['method']) === FALSE) {
						return FALSE;
					}

					$ePayment['sale'] = $eSale;

				} else if($ePayment['source'] === \payment\Payment::INVOICE) {

					$eInvoice = \selling\InvoiceLib::getById($ePayment['invoice']);

					$ePayment['invoice'] = $eInvoice;

				}

				$this[$ePayment['source']] = $ePayment[$ePayment['source']];

				if($ePayment['status'] !== \payment\Payment::PAID) {
					return FALSE;
				}

				// Un crédit de cagnotte, positif, se rapproche d'une entrée, et un débit, négatif, d'une sortie. Seul un crédit ou
				// un débit de la fiche du client, posté comme tel, se rattache ainsi
				if($ePayment['source'] === \payment\Payment::WALLET) {
					return (
						$this['source'] === Reconciliation::WALLET and
						$ePayment->acceptReconciliateWallet() and
						($ePayment['amountIncludingVat'] > 0.0) === ($this['cashflow']['type'] === Cashflow::CREDIT) and
						round(abs($ePayment['amountIncludingVat']), 2) <= $this['cashflow']->getReconciliationPaymentMax()
					);
				}

				// Le règlement porte le signe de son document, non celui du mouvement : le sens de
				// l'argent se relit sur le document pour être comparé au manquant.
				$eElement = match($ePayment['source']) {
					\payment\Payment::SALE => $ePayment['sale'],
					\payment\Payment::INVOICE => $ePayment['invoice'],
					\payment\Payment::INVOICING => \invoicing\InvoicingLib::getById($ePayment['invoicing']),
				};

				if($this->isCompensation($eElement)) {
					return TRUE;
				}

				return ($this->isSameDirection($eElement) and round(abs($ePayment['amountIncludingVat']), 2) <= $this['cashflow']->getReconciliationPaymentMax());

			});

		$l->property('cashflow')
			->addAfterCheck('exists', function(Cashflow &$eCashflow): bool {

				$eCashflow = CashflowLib::getById($eCashflow['id']);

				if($eCashflow->exists() === FALSE) {
					return FALSE;
				}

				\proof\CashflowLib::fillCommission(new \Collection([$eCashflow]));

				return TRUE;

			})
			// Seul le rapprochement d'une pièce se construit par cette liste, celui d'une caisse ou d'une cagnotte s'écrit
			// sans elle (`ReconciliationLib::createForCash()`, `createForWallet()`) : une ligne Stripe n'en reçoit aucun
			->addAfterCheck('stripe', fn(Cashflow $eCashflow): bool => \cash\SuggestionLib::isStripePayout($eCashflow) === FALSE);

		$l->property('paymentMethod')
			->addAfterCheck('known', function(\payment\Method &$eMethod, \PropertyList $l): bool {

				if(($this['source'] ?? NULL) === NULL or ($this['cashflow'] ?? new Cashflow())->empty()) {
					return TRUE;
				}

				$eStructure = \structure\Structure::getConnected();

				// Une facture refusée par son étape `source` n'est pas relue : le build échoue déjà sur elle
				if($l->isBuilt('invoicing') and $this->isPurchase()) {
					return $this->acceptPurchaseMethod($eMethod);
				}

				if($eMethod->notEmpty()) {

					$eMethod = \payment\MethodLib::getByStructure($eStructure, NULL)[$eMethod['id']] ?? new \payment\Method();

					// Un virement ne règle pas une pièce par la cagnotte, et un règlement qu'il crée prend un mode dont l'argent
					// arrive sur le relevé (`ReconciliationLib::getMethodsForSale()`). Un règlement déjà enregistré garde le sien.
					if($eMethod->notEmpty()) {

						if($eMethod['fqn'] === \payment\MethodLib::WALLET) {
							return FALSE;
						}

						// La carte en ligne est refusée par l'étape `online`, qui dit où la rapprocher
						return (
							($l->isBuilt('payment') and $this['payment']->exists()) or
							$eMethod->isOnline() or
							ReconciliationLib::acceptSaleMethod($eMethod)
						);

					}

				}

				$cMethod = \payment\MethodLib::deferred($eStructure);

				switch($this['source']) {

					case Reconciliation::SALE:
						$eMethod = $this['cashflow']['suggestedMethod'];
						break;

					case Reconciliation::INVOICE:
					case Reconciliation::INVOICING:
						// Cas où on vient d'une suggestion : la méthode a été parfois redéfinie par l'utilisateur
						if($l->isBuilt('payment') and $this['payment']->notEmpty() and $this['payment']['method']->notEmpty()) {
							$eMethod = $this['payment']['method'];
						} else {
							$eMethod = $this['cashflow']['suggestedMethod'];
						}
						break;
				}

				return $eMethod->notEmpty();

			})
			// Une ligne de banque Stripe est un versement, qui ne dit pas quelle pièce Stripe a payée : elle se rapproche par
			// le cahier de caisse Stripe, jamais en créant une carte en ligne (décidé le 2026-12-02, garde de `ReconciliationLib::create()`)
			->addAfterCheck('online', function(\payment\Method $eMethod): bool {

				if($eMethod->empty()) {
					return TRUE;
				}

				// `known` ne relit pas le mode posté quand le rapprochement n'a ni source ni opération : il se lit ici parmi ceux de la structure
				$cMethod = \payment\MethodLib::deferred(\structure\Structure::getConnected());

				return (
					$cMethod->offsetExists($eMethod['id']) === FALSE or
					$cMethod[$eMethod['id']]->isOnline() === FALSE
				);

			});

		$l->property('invoice')
			->addAfterCheck('source', function(\selling\Invoice &$eInvoice): bool {

				if($this['source'] !== self::INVOICE) {
					return TRUE;
				}

				if($eInvoice->notEmpty()) {
					$eInvoice = ReconciliationLib::getInvoiceForStructure($eInvoice['id']);
				}

				if($this['payment']->notEmpty()) {
					$eInvoice = ReconciliationLib::getInvoiceForStructure($this['payment']['invoice']);
				}

				return $eInvoice->exists();

			})
			->addAfterCheck('direction', function(\selling\Invoice $eInvoice): bool {

				if($this['source'] !== self::INVOICE) {
					return TRUE;
				}

				return ($this->isSameDirection($eInvoice) or $this->isCompensation($eInvoice) or $this->isRefund($eInvoice));

			});

		$l->property('invoicing')
			->addAfterCheck('source', function(\invoicing\Invoicing &$eInvoicing): bool {

				if($this['source'] !== self::INVOICING) {
					return TRUE;
				}

				if($eInvoicing->notEmpty()) {
					$eInvoicing = \invoicing\InvoicingLib::getById($eInvoicing['id']);
				}

				if($this['payment']->notEmpty()) {
					$eInvoicing = \invoicing\InvoicingLib::getById($this['payment']['invoicing']);
				}

				return $eInvoicing->exists();

			})
			->addAfterCheck('direction', function(\invoicing\Invoicing $eInvoicing): bool {

				if($this['source'] !== self::INVOICING) {
					return TRUE;
				}

				return ($this->isSameDirection($eInvoicing) or $this->isCompensation($eInvoicing));

			});

		$l->property('sale')
			->addAfterCheck('source', function(\selling\Sale &$eSale): bool {

				if($this['source'] !== self::SALE) {
					return TRUE;
				}

				if($eSale->notEmpty()) {
					$eSale = ReconciliationLib::getSaleForStructure($eSale['id']);
				}

				// Quand `reconcilable` a refusé, build() ne remplace pas `payment` : la vente est celle de
				// la page, réduite à son id, et `direction` lirait un montant qu'elle ne porte pas.
				if($this['payment']->notEmpty()) {
					$eSale = ReconciliationLib::getSaleForStructure($this['payment']['sale']);
				}

				return $eSale->exists();

			})
			->addAfterCheck('direction', function(\selling\Sale $eSale): bool {

				if($this['source'] !== self::SALE) {
					return TRUE;
				}

				return ($this->isSameDirection($eSale) or $this->isCompensation($eSale) or $this->isRefund($eSale));

			})
			// La souscription d'un abonnement réglé par la cagnotte ne reçoit que ses débits, comme au formulaire des
			// règlements (étape `passWallet` de `\payment\Payment`)
			->addAfterCheck('passWallet', function(\selling\Sale $eSale): bool {

				if($this['source'] !== self::SALE) {
					return TRUE;
				}

				\pass\PaymentLib::fillPaymentMode(new \Collection([$eSale]));

				return $eSale->acceptManualPayment();

			});

		$l->property('creditNotes')
			->replaceCheck(function(mixed &$creditNotes, \PropertyList $l): bool {

				$cReconciliationCreditNote = new \Collection();

				if($creditNotes === NULL or $creditNotes === []) {
					$creditNotes = $cReconciliationCreditNote;
					return TRUE;
				}

				$l->expectsBuilt('cashflow');

				foreach(array_unique((array)$creditNotes) as $creditNote) {

					[$source, $id] = explode('-', (string)$creditNote, 2) + [1 => ''];

					$eElement = match($source) {
						Reconciliation::SALE => ReconciliationLib::getSaleForStructure($id),
						Reconciliation::INVOICE => ReconciliationLib::getInvoiceForStructure($id),
						Reconciliation::INVOICING => \invoicing\InvoicingLib::getById($id),
						default => new \selling\Sale(),
					};

					if($eElement->empty() or $eElement->acceptReconciliate() === FALSE or $this->isCompensation($eElement) === FALSE) {
						return FALSE;
					}

					$eReconciliationCreditNote = new Reconciliation(['source' => $source]);

					$lCreditNote = new \PropertyList('create');
					$lCreditNote->setWrapper(fn() => 'creditNotes');

					$eReconciliationCreditNote->build(array_diff(ReconciliationLib::getPropertiesCreate(), ['creditNotes', 'others']), [
						'cashflow' => $this['cashflow']['id'],
						'paymentMethod' => $l->input['paymentMethod'] ?? NULL,
						'source' => $source,
						$source => $eElement['id'],
						'amount' => abs(self::getAmountLeft($eElement)),
					], $lCreditNote);

					if($lCreditNote->isBuilt(['cashflow', 'paymentMethod', 'source', $source, 'amount']) === FALSE) {
						return FALSE;
					}

					$cReconciliationCreditNote[] = $eReconciliationCreditNote;

				}

				$creditNotes = $cReconciliationCreditNote;

				return TRUE;

			})
			->addAfterCheck('document', function(\Collection $cReconciliationCreditNote): bool {

				if($cReconciliationCreditNote->empty()) {
					return TRUE;
				}

				if($this['payment']->notEmpty() or in_array($this['source'], [Reconciliation::SALE, Reconciliation::INVOICE, Reconciliation::INVOICING]) === FALSE) {
					return FALSE;
				}

				$eElement = $this[$this['source']];

				return ($eElement->empty() or $this->isCompensation($eElement) === FALSE);

			})
			->replaceSet(function(\Collection $cReconciliationCreditNote): void {
				$this['cReconciliationCreditNote'] = $cReconciliationCreditNote;
			});

		$l->property('others')
			->replaceCheck(function(mixed &$others, \PropertyList $l): bool {

				$cReconciliationOther = new \Collection();

				if($others === NULL or $others === []) {
					$others = $cReconciliationOther;
					return TRUE;
				}

				$l->expectsBuilt('cashflow');

				foreach(array_unique((array)$others) as $other) {

					[$kind, $id] = explode('-', (string)$other, 2) + [1 => ''];

					if($kind === 'payment') {

						$ePayment = ReconciliationLib::getPaymentForStructure($id);

						if($ePayment->empty() or $ePayment->acceptReconciliateCashflow() === FALSE) {
							return FALSE;
						}

						$source = $ePayment['source'];
						$eReconciliationOther = new Reconciliation(['source' => $source, 'payment' => $ePayment]);
						$input = [
							'payment' => $ePayment['id'],
							'paymentMethod' => $ePayment['method']['id'],
							'amount' => abs($ePayment['amountIncludingVat']),
						];

					} else {

						$eElement = match($kind) {
							Reconciliation::SALE => ReconciliationLib::getSaleForStructure($id),
							Reconciliation::INVOICE => ReconciliationLib::getInvoiceForStructure($id),
							Reconciliation::INVOICING => \invoicing\InvoicingLib::getById($id),
							default => new \selling\Sale(),
						};

						if($eElement->empty() or $eElement->acceptReconciliate() === FALSE) {
							return FALSE;
						}

						$source = $kind;
						$eReconciliationOther = new Reconciliation(['source' => $source]);
						$input = [
							$source => $eElement['id'],
							'paymentMethod' => $l->input['paymentMethod'] ?? NULL,
							'amount' => abs(self::getAmountLeft($eElement)),
						];

					}

					$lOther = new \PropertyList('create');
					$lOther->setWrapper(fn() => 'others');

					$eReconciliationOther->build(array_diff(ReconciliationLib::getPropertiesCreate(), ['creditNotes', 'others']), $input + [
						'cashflow' => $this['cashflow']['id'],
						'source' => $source,
					], $lOther);

					if($lOther->isBuilt(['cashflow', 'payment', 'paymentMethod', 'source', $source, 'amount']) === FALSE) {
						return FALSE;
					}

					$cReconciliationOther[] = $eReconciliationOther;

				}

				$others = $cReconciliationOther;

				return TRUE;

			})
			->addAfterCheck('creditNotes', function(\Collection $cReconciliationOther, \PropertyList $l): bool {

				return (
					$cReconciliationOther->empty() or
					$l->isBuilt('creditNotes') === FALSE or
					$this['cReconciliationCreditNote']->empty()
				);

			})
			->addAfterCheck('duplicate', function(\Collection $cReconciliationOther, \PropertyList $l): bool {

				if($cReconciliationOther->empty() or $l->isBuilt('source') === FALSE) {
					return TRUE;
				}

				$keys = [];
				$documentsSettled = [];
				$documentsByPayment = [];

				foreach([$this, ...$cReconciliationOther] as $eReconciliation) {

					if($eReconciliation['payment']->notEmpty()) {
						$keys[] = 'payment-'.$eReconciliation['payment']['id'];
						$documentsByPayment[] = $eReconciliation->getDocumentKey();
					} else {
						$keys[] = $eReconciliation->getDocumentKey();
						$documentsSettled[] = $eReconciliation->getDocumentKey();
					}

				}

				return (
					count($keys) === count(array_unique($keys)) and
					array_intersect($documentsSettled, $documentsByPayment) === []
				);

			})
			->addAfterCheck('compensation', function(\Collection $cReconciliationOther, \PropertyList $l): bool {

				if($cReconciliationOther->empty() or $l->isBuilt('source') === FALSE) {
					return TRUE;
				}

				foreach([$this, ...$cReconciliationOther] as $eReconciliation) {

					$eElement = $eReconciliation[$eReconciliation['source']];

					if($eElement->notEmpty() and $this->isCompensation($eElement)) {
						return FALSE;
					}

				}

				return TRUE;

			})
			// Le virement sortant qui rend un trop-perçu ne rend que lui : la pièce le reçoit seule
			->addAfterCheck('refund', function(\Collection $cReconciliationOther, \PropertyList $l): bool {

				if($cReconciliationOther->empty() or $l->isBuilt('source') === FALSE or in_array($this['source'], [Reconciliation::SALE, Reconciliation::INVOICE], TRUE) === FALSE) {
					return TRUE;
				}

				return ($this->isRefund($this[$this['source']]) === FALSE);

			})
			->addAfterCheck('whole', function(\Collection $cReconciliationOther, \PropertyList $l): bool {

				if($cReconciliationOther->empty() or $l->isBuilt('amount') === FALSE) {
					return TRUE;
				}

				$amountLeft = $this['payment']->notEmpty() ?
					abs($this['payment']['amountIncludingVat']) :
					self::getDocumentAmountLeft($this[$this['source']]);

				return (round(abs($this['amount']), 2) === round($amountLeft, 2));

			})
			->addAfterCheck('tooHigh', function(\Collection $cReconciliationOther, \PropertyList $l): bool {

				if($cReconciliationOther->empty() or $l->isBuilt('amount') === FALSE) {
					return TRUE;
				}

				$total = abs($this['amount']) + $cReconciliationOther->sum(fn(Reconciliation $eReconciliationOther) => abs($eReconciliationOther['amount']));

				return (round($total, 2) <= round(abs($this['cashflow']->getReconciliationMissing()), 2));

			})
			// La commission retenue par le partenaire (`Cashflow::getCommission()`) ne se lit que pour un
			// virement qui règle une vente ou une facture seule : le règlement prend alors tout le reste du
			// document, et l'écart qui reste avec le virement et la commission ne doit pas dépasser le seuil
			// de la structure. Contrôlée ici, `others` étant construite la dernière, et dans l'ordre des
			// causes : le tiers du justificatif, puis le règlement saisi, puis l'écart.
			->addAfterCheck('commissionThirdParty', function(\Collection $cReconciliationOther, \PropertyList $l): bool {

				$this['commissionDue'] = $this->getCommissionDue($cReconciliationOther, $l);

				if($this['commissionDue'] === NULL) {
					return TRUE;
				}

				$eThirdParty = \proof\CashflowLib::getCustomerThirdParty(\proof\CashflowLib::getAccountingCustomer($this[$this['source']]));

				return (
					$eThirdParty->empty() or
					$eThirdParty->is($this['cashflow']['eProofCommission']['thirdParty'])
				);

			})
			// Un règlement que la structure a saisi ne change jamais de montant. S'il ne compte pas la
			// commission, c'est lui qui la fait refuser, puisqu'elle ne se retient que sur un règlement que
			// le rapprochement crée.
			->addAfterCheck('commissionPaymentEntered', fn(): bool => (
				$this['commissionDue'] === NULL or
				$this['commissionDue']['isFitting'] or
				$this['commissionDue']['isEntered'] === FALSE
			))
			->addAfterCheck('commission', function(): bool {

				$this['commission'] = 0.0;

				if($this['commissionDue'] === NULL) {
					return TRUE;
				}

				if($this['commissionDue']['isFitting'] === FALSE) {
					return FALSE;
				}

				$this['commission'] = $this['commissionDue']['amount'];

				return TRUE;

			})
			->replaceSet(function(\Collection $cReconciliationOther): void {
				$this['cReconciliationOther'] = $cReconciliationOther;
			});

		// `positive` reste en afterCast, déclaré avant `tooHigh` : les afterCast tournent dans l'ordre de
		// déclaration (`Property::compile()`), et `tooHigh` rend un débit négatif avant tout afterCheck.
		$l->property('amount')
			->addAfterCast('positive', fn(?float $amount): bool => ($amount !== NULL and $amount > 0.0))
			// Un règlement plus gros que ce qui manque à l'opération ne se rapproche que pour la solder :
			// l'écart n'est géré qu'à cette condition (`Payment::getAccountingGap()`). Rapproché pour moins,
			// il laisserait à l'export la banque écrite au montant du règlement, avec un reste à rapprocher
			// en plus. Contrôlé avant `tooHigh`, qui ajoute les avoirs au montant présenté.
			->addAfterCast('settles', function(float $amount, \PropertyList $l): bool {

				if($l->isBuilt('payment') === FALSE or $this['payment']->empty()) {
					return TRUE;
				}

				$eDocument = $this->getDocumentForStructure();

				// Un document absent a déjà été refusé ailleurs, et une compensation par avoir n'est pas bornée
				// par le manquant (étape `reconcilable` du règlement)
				if($eDocument->empty() or $this->isCompensation($eDocument)) {
					return TRUE;
				}

				$missing = round(abs($this['cashflow']->getReconciliationMissing()), 2);

				return (
					round(abs($this['payment']['amountIncludingVat']), 2) <= $missing or
					round($amount, 2) === $missing
				);

			})
			// Le virement sortant ne rend pas plus que ce qui reste à rendre, relu sous verrou à l'écriture
			// (`ReconciliationLib::create()`), ni plus que ce qui manque à l'opération
			->addAfterCast('refund', function(float $amount): bool {

				$eDocument = $this->getDocumentForStructure();

				if($eDocument->empty() or $this->isRefund($eDocument) === FALSE) {
					return TRUE;
				}

				return (round($amount, 2) <= min(\payment\OverpaidLib::getRefundLeft($eDocument), round(abs($this['cashflow']->getReconciliationMissing()), 2)));

			})
			// Un virement plus gros que le reste règle la pièce en entier pour solder l'opération
			// (`ReconciliationLib::acceptOverpaid()`) : entre le reste et le virement, le montant ne solde ni l'un ni l'autre
			->addAfterCast('overpaid', function(float $amount, \PropertyList $l): bool {

				if(
					($l->isBuilt('creditNotes') and $this['cReconciliationCreditNote']->notEmpty()) or
					($l->isBuilt('payment') and $this['payment']->notEmpty())
				) {
					return TRUE;
				}

				$eDocument = $this->getDocumentForStructure();

				if(
					$eDocument->empty() or
					($eDocument instanceof \selling\Sale or $eDocument instanceof \selling\Invoice) === FALSE or
					round($amount, 2) <= round(self::getDocumentAmountLeft($eDocument), 2) or
					ReconciliationLib::acceptOverpaid($this['cashflow'], $eDocument) === FALSE
				) {
					return TRUE;
				}

				return (round($amount, 2) === round(abs($this['cashflow']->getReconciliationMissing()), 2));

			})
			->addAfterCast('tooHigh', function(float &$amount, \PropertyList $l): bool {

				if($l->isBuilt('invoice') === FALSE or $l->isBuilt('invoicing') === FALSE) {
					return TRUE;
				}

				// Ce contrôle ne vaut que pour les sources adossées à un élément vendu
				$e = $this->getDocumentForStructure();

				 // cas où le check a du échouer ailleurs
				if($e->empty()) {
					return TRUE;
				}

				$isCompensation = $this->isCompensation($e);

				$creditNoteAmount = $l->isBuilt('creditNotes') ? $this['cReconciliationCreditNote']->sum(fn(Reconciliation $eReconciliationCreditNote) => abs($eReconciliationCreditNote['amount'])) : 0.0;

				$amount += $creditNoteAmount;

				// Le montant a été présenté en positif.
				if(($this['cashflow']['type'] === Cashflow::DEBIT) !== $isCompensation) {
					$amount *= -1;
				}

				// Borné par l'étape `refund`
				if($this->isRefund($e)) {
					return TRUE;
				}

				// Un virement plus gros que le reste règle la pièce en entier pour solder l'opération, jamais pour moins
				// (`ReconciliationLib::acceptOverpaid()`), quand rien n'est déduit ni repris d'un règlement saisi
				if(
					round($creditNoteAmount, 2) === 0.0 and
					$this['payment']->empty() and
					($e instanceof \selling\Sale or $e instanceof \selling\Invoice) and
					round(abs($amount), 2) === round(abs($this['cashflow']->getReconciliationMissing()), 2) and
					ReconciliationLib::acceptOverpaid($this['cashflow'], $e)
				) {
					return TRUE;
				}

				$cPayment = $e['cPayment'];
				$cPaymentPaid = $cPayment->find(fn($ePayment) => ($ePayment['cashflow']->notEmpty() or $ePayment['cash']->notEmpty() or $ePayment['wallet']->notEmpty()));

				$missingAmount = round($e['priceIncludingVat'] - $cPaymentPaid->sum(fn($ePayment) => $ePayment['amountIncludingVat']), 2);

				// Les deux bornes en valeur absolue, le document comme le mouvement pouvant être
				// négatifs sur un avoir : le sens est déjà posé par la ligne qui précède, il ne reste à
				// comparer que des hauteurs.
				$maximum = round($isCompensation ? abs($missingAmount) : min(abs($missingAmount), abs($this['cashflow']->getReconciliationMissing()) + $creditNoteAmount), 2);

				return (round(abs($amount), 2) <= $maximum);

			});

	}

}
?>
