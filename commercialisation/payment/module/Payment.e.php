<?php
namespace payment;

class Payment extends PaymentElement {

	// Le début de `onlineCheckoutId` d'un règlement d'avoir qui porte une demande de remboursement par carte, suivi de
	// l'id de la vente et d'un jeton. Les remboursements le posent, la vente et la caisse le relisent pour ne pas
	// compter deux fois ce remboursement. Les lignes en base portent cette valeur, elle ne change pas.
	const REFUND_KEY_PREFIX = 'otf-credit-note-';

	private bool $virtual = FALSE;

	public static function getSelection(): array {

		return Payment::model()->getProperties() + [
			'method' => fn(Payment $e) => $e->notEmpty() ? \payment\MethodLib::ask($e['method'], $e['structure']) : new \payment\Method()
		];

	}


	/**
	 * Une vente saisie en une fois que le cahier SumUp a découpée en un règlement par transaction en porte jusqu'à
	 * plusieurs dizaines d'un même moyen : la case de règlement les replie en une ligne, qui en dit le nombre et le
	 * total. Seuls les règlements que le prestataire identifie se replient, chacun étant une transaction de son
	 * terminal : deux règlements saisis à la main restent deux lignes.
	 *
	 * @return array<string, array{first: int, number: int, total: float, cPayment: \Collection}> les plis, par moyen,
	 * de deux règlements au moins
	 */
	public static function getFolds(\Collection $cPayment, bool $isSale, bool $isMarket, bool $withRefund): array {

		$payments = [];

		foreach($cPayment as $ePayment) {

			$key = $ePayment->getFoldKey($isSale, $isMarket, $withRefund);

			if($key !== NULL) {
				$payments[$key][] = $ePayment['id'];
			}

		}

		$folds = [];

		foreach($payments as $key => $ids) {

			if(count($ids) < 2) {
				continue;
			}

			$cPaymentFolded = $cPayment->find(fn($ePayment) => in_array($ePayment['id'], $ids, TRUE));

			$folds[$key] = [
				'first' => $ids[0],
				'number' => count($ids),
				'total' => round($cPaymentFolded->sum('amountIncludingVat'), 2),
				'cPayment' => $cPaymentFolded,
			];

		}

		return $folds;

	}

	/**
	 * Le pli ne dit que le moyen, le nombre et le total : ne se replient ensemble que des règlements qui ne diffèrent
	 * que par leur montant. Un paiement rendu, un acompte facturé ou le groupé d'un
	 * marché disent quelque chose qui leur est propre, et gardent leur ligne.
	 */
	public function getFoldKey(bool $isSale, bool $isMarket, bool $withRefund): ?string {

		if(
			$this->isExternallyLinked() === FALSE or
			$this->isHandledByMarketSales($isMarket) or
			($isSale and $this['invoiceProfile'] === Payment::DEPOSIT) or
			($withRefund and $this->isRefundedByPartner())
		) {
			return NULL;
		}

		return (string)$this['method']['id'];

	}

	// Un marché éclaté se rapproche par ses ventes de caisse : son groupé ne porte alors rien
	public function isHandledByMarketSales(bool $isMarket): bool {

		return (
			$isMarket and
			$this['accountingHash'] === NULL and
			$this['cashflow']->empty() and
			$this['cash']->empty() and
			$this['marketSalesHandled'] !== NULL
		);

	}

	public function isDisputeLost(): bool {
		return OnlineRefundLib::isDisputeLost($this);
	}

	// Avec un prestataire, ces trois lectures supposent le règlement lu par `OnlineRefundLib::selectCharge()`
	public function hasOnlineCharge(): bool {
		return OnlineRefundLib::hasCharge($this);
	}

	public function getOnlineRefunded(): ?array {
		return OnlineRefundLib::getRefunded($this);
	}

	public function getOnlineCreditNoteDate(): ?string {
		return OnlineRefundLib::getCreditNoteDate($this);
	}

	// Avec un prestataire de TPE, ces deux lectures supposent le règlement lu par `TerminalLib::selectCheckout()`
	public function hasTerminalCheckout(): bool {
		return TerminalLib::hasCheckout($this);
	}

	public function getTerminalRefunded(): ?array {
		return TerminalLib::getRefunded($this);
	}

	public function isRefundedByPartner(): bool {

		return (
			$this->getOnlineRefunded() !== NULL or
			$this->getTerminalRefunded() !== NULL
		);

	}

	public function setVirtual(bool $virtual): self {
		$this->virtual = $virtual;
		return $this;
	}

	public function canRead(): bool {
		$this->expects(['structure']);
		return $this['structure']->canSelling();
	}

	public function canWrite(): bool {
		$this->expects(['structure']);
		return $this['structure']->canManage();
	}

	public function isVirtual(): bool {
		return $this->virtual;
	}

	/**
	 * Un règlement dont la page de paiement Stripe a pu être payée sans que l'avis soit arrivé. Un règlement en échec
	 * en fait partie : l'avis d'un refus de carte n'empêche pas le client de payer sur la même page avec une autre
	 * carte, et l'avis du paiement le règle encore (`PaymentOnlineLib::payByPaymentIntentId()`). Tout autre moyen que
	 * `sumup-card` a été ouvert chez Stripe (`PaymentOnlineLib::closeCheckout()`).
	 */
	public function isStripeCheckoutWaiting(): bool {

		$this->expects(['status', 'onlineCheckoutId', 'method']);

		return (
			in_array($this['status'], [Payment::NOT_PAID, Payment::FAILED], TRUE) and
			$this['onlineCheckoutId'] !== NULL and
			$this['method']['fqn'] !== MethodLib::SUMUP_CARD
		);

	}

	/**
	 * Une carte en ligne que le client a payée sur sa page Stripe : elle ne change plus de mode, de montant ni de date, ne
	 * se supprime plus, et se rend par le remboursement (décidé le 2026-12-02). Le paiement Stripe la marque d'ordinaire
	 * (`isExternallyLinked()`), mais un cahier de caisse Stripe la règle sans lui (`\cash\TransactionLib::reconciliate()`).
	 * Une demande de remboursement porte aussi une page (`REFUND_KEY_PREFIX`), que son échec doit pouvoir retirer.
	 */
	public function isStripeCollected(): bool {

		// Un règlement que le panneau ou la caisse prépare n'existe pas encore : rien ne l'a payé chez Stripe
		if($this->exists() === FALSE) {
			return FALSE;
		}

		$this->expects(['status', 'onlineCheckoutId', 'method']);

		return (
			$this['status'] === Payment::PAID and
			$this['onlineCheckoutId'] !== NULL and
			str_starts_with($this['onlineCheckoutId'], self::REFUND_KEY_PREFIX) === FALSE and
			$this['method']['fqn'] === MethodLib::ONLINE_CARD
		);

	}

	public function acceptDelete(): bool {

		$this->expects(['locked', 'closed', 'onlineRefunded']);

		return (
			$this['onlineRefunded'] === FALSE and
			$this['locked'] === FALSE and
			$this['closed'] === FALSE and
			$this->isExternallyLinked() === FALSE and
			$this->isStripeCollected() === FALSE
		);

	}

	public function acceptUpdate(): bool {
		return (
			$this['updatable'] and
			$this['locked'] === FALSE and
			$this['closed'] === FALSE and
			$this->isExternallyLinked() === FALSE and
			$this->isStripeCollected() === FALSE
		);
	}

	/**
	 * La date du règlement de l'argent reçu ou rendu par la cagnotte se corrige (`PaymentLib::updatePaidAt()`) tant que
	 * rien ne l'a reprise hors de la cagnotte : la banque qui le rapproche, la comptabilité qui l'importe, un cahier de
	 * caisse, la facture électronique qui le transmet, le TPE ou le paiement en ligne qui l'atteste.
	 */
	public function acceptUpdatePaidAt(): bool {

		$this->expects(['source', 'status', 'externalId', 'cashflow', 'accountingHash', 'cash', 'partnerId', 'onlineCheckoutId']);

		// La clôture n'entre pas ici : elle dit que la ligne de cagnotte est écrite, et non qu'un tiers tient la date
		return (
			$this['source'] === Payment::WALLET and
			$this['status'] === Payment::PAID and
			$this->isExternallyLinked() === FALSE and
			$this['cashflow']->empty() and
			$this['accountingHash'] === NULL and
			$this['cash']->empty() and
			$this['partnerId'] === NULL and
			$this['onlineCheckoutId'] === NULL
		);

	}

	/**
	 * Stripe ou SumUp a encaissé ce règlement et l'identifie : il ne se modifie ni ne se supprime plus ici, et se
	 * rembourse chez le prestataire. Un identifiant posé sur un paiement en échec ne prouve aucun encaissement.
	 */
	public function isExternallyLinked(): bool {

		$this->expects(['externalId', 'status']);

		return (
			$this['externalId'] !== NULL and
			$this['status'] === Payment::PAID
		);

	}

	/**
	 * Le prestataire atteste lui-même l'encaissement : envoi au TPE réussi, qui fige le règlement, session de
	 * paiement en ligne, lien ou boutique, ou carte en ligne. Un pointage du cahier SumUp n'est qu'un appariement,
	 * que la réouverture de la vente corrige (décidé le 21/09/2026, `\cash\TransactionLib::getPaymentMemorized()`).
	 * `\selling\SaleLib::applyHasPaymentCollected()` en porte la forme SQL.
	 */
	public function isAttested(): bool {

		$this->expects(['updatable', 'onlineCheckoutId', 'method' => ['fqn']]);

		return (
			$this->isExternallyLinked() and (
				$this['updatable'] === FALSE or
				$this['onlineCheckoutId'] !== NULL or
				$this['method']['fqn'] === MethodLib::ONLINE_CARD
			)
		);

	}

	/**
	 * Un règlement de caisse parti au TPE ne change plus : pendant l'attente, la carte paierait un autre montant que
	 * celui de la vente, et après, il a été encaissé tel quel (`updatable` passe à FALSE).
	 */
	public function acceptMarketUpdate(): bool {

		return (
			$this->acceptUpdate() and
			TerminalLib::isSentByPayment($this) === FALSE
		);

	}

	/**
	 * Le mode et le montant d'un règlement de caisse se réécrivent à la main, sauf le recrédit de la cagnotte
	 * (`isWalletCredit()`) : il se retire, et la part se règle autrement.
	 */
	public function acceptMarketRewrite(): bool {

		return (
			$this->acceptUpdate() and
			$this->isWalletCredit() === FALSE
		);

	}

	/**
	 * Un règlement en cagnotte négatif recrédite la cagnotte. L'avoir d'une vente en cagnotte le porte, borné à ce que
	 * l'origine a débité (`PaymentMarketLib::creditWallet()`), et « Vente payée » rejuge cette borne
	 * (`\selling\MarketLib::doPaidMarketSale()`).
	 */
	public function isWalletCredit(): bool {

		$this->expects(['method' => ['fqn'], 'amountIncludingVat']);

		return (
			$this['method']['fqn'] === MethodLib::WALLET and
			$this['amountIncludingVat'] < 0.0
		);

	}

	/**
	 * Le mode d'un règlement de caisse se remplace après l'encaissement, sauf une carte payée en ligne ou passée par un
	 * TPE : l'argent a été pris par ce moyen, le prestataire en garde la trace. Une carte par SumUp se remplace
	 * seulement quand aucun TPE de la structure ne la tient (`$methodReplaceable`, lu par
	 * `TerminalLib::isMethodReplaceable()`) : elle a alors été déclarée payée comme un autre moyen. Avec un TPE,
	 * elle passe par le TPE (lot R19, arbitrage Z). Une carte par SumUp que le pointage a identifiée ne se remplace
	 * pas non plus, une vraie transaction SumUp étant en face : `acceptUpdate()` la refuse (`isExternallyLinked()`).
	 *
	 * `$methodReplaceable` arrive de l'appelant parce qu'il tient aux TPE de la structure et non au règlement : l'écran
	 * le lit une fois pour tous les règlements de la vente, et le serveur une fois par remplacement.
	 */
	public function acceptMarketReplaceMethod(bool $methodReplaceable): bool {

		$this->expects(['method' => ['fqn']]);

		return (
			$this->acceptMarketUpdate() and
			match($this['method']['fqn']) {
				MethodLib::ONLINE_CARD => FALSE,
				MethodLib::SUMUP_CARD => $methodReplaceable,
				default => TRUE
			}
		);

	}

	/**
	 * Un règlement se corrige par son opposé tant que rien ne le tient hors de la vente : le prestataire d'une carte, un
	 * cahier de caisse, la banque, la comptabilité ou la plateforme. Un règlement en cagnotte payé est clos et porte sa
	 * ligne de cagnotte (`PaymentLib::writeWallet()`) : c'est la cagnotte que son opposé recrédite, et il se corrige
	 * à ces seules conditions.
	 */
	public function acceptMarketCorrect(): bool {

		$this->expects([
			'status', 'updatable', 'closed', 'locked', 'externalId', 'onlineCheckoutId', 'cash', 'cashflow', 'register', 'cashStatus',
			'accountingHash', 'accountingIgnoredAt', 'partnerId', 'methodWallet', 'method' => ['fqn'],
		]);

		$wallet = ($this['method']['fqn'] === MethodLib::WALLET);

		return (
			$this['status'] === Payment::PAID and
			in_array($this['method']['fqn'], MethodLib::CARDS, TRUE) === FALSE and
			$this['methodWallet']->notEmpty() === $wallet and
			$this['updatable'] and
			$this['closed'] === $wallet and
			$this['locked'] === FALSE and
			$this['externalId'] === NULL and
			$this['onlineCheckoutId'] === NULL and
			$this['cash']->empty() and
			$this['cashflow']->empty() and
			$this['register']->empty() and
			$this['cashStatus'] === Payment::WAITING and
			$this['accountingHash'] === NULL and
			$this['accountingIgnoredAt'] === NULL and
			$this['partnerId'] === NULL
		);

	}

	public function acceptReplace(): bool {
		return $this->acceptUpdate();
	}

	public function acceptDeposit(): bool {
		return (
			$this['amountIncludingVat'] > 0.0 and
			$this['source'] === Payment::SALE and
			$this['status'] === Payment::PAID
		);
	}

	public function acceptReconciliate(): bool {

		return (
			$this['cashflow']->empty() and
			$this['cash']->empty() and
			$this['wallet']->empty()
		);

	}

	/**
	 * SumUp et Stripe versent leurs encaissements en banque regroupés et nets de frais : aucun mouvement bancaire ne
	 * correspond à un seul d'entre eux. Un règlement par la cagnotte ne passe pas par la banque : l'argent y est entré
	 * au crédit de la cagnotte, qui se rapproche seul (`\bank\ReconciliationLib::createForWallet()`).
	 */
	public function acceptReconciliateCashflow(): bool {

		$this->expects([
			'method' => ['fqn'],
		]);

		return (
			($this->acceptReconciliate() or $this->acceptReconciliateWallet()) and
			in_array($this['method']['fqn'], [MethodLib::SUMUP_CARD, MethodLib::ONLINE_CARD, MethodLib::WALLET], TRUE) === FALSE
		);

	}

	/**
	 * Un crédit ou un débit de cagnotte saisi depuis la fiche du client porte le règlement de l'argent reçu ou rendu
	 * (`WalletLib::create()`), que l'opération bancaire rattache ensuite comme celui d'une vente. Celui qui naît d'une
	 * opération bancaire la porte déjà, celui qu'un cahier de caisse a pris porte sa ligne.
	 */
	public function acceptReconciliateWallet(): bool {

		$this->expects(['source', 'wallet', 'cashflow', 'cash']);

		return (
			$this['source'] === Payment::WALLET and
			$this['wallet']->notEmpty() and
			$this['cashflow']->empty() and
			$this['cash']->empty()
		);

	}

	/**
	 * Un règlement de vente encaissé et sans trace se rapproche de plusieurs opérations bancaires, qui le
	 * découpent (`\bank\ReconciliationLib::createForPayment()`) ; les autres se rapprochent un par un,
	 * depuis la liste des opérations.
	 */
	public function acceptReconciliateSplit(): bool {

		$this->expects(['source', 'status', 'amountIncludingVat']);

		return (
			$this->acceptReconciliateCashflow() and
			$this['source'] === Payment::SALE and
			$this['status'] === Payment::PAID and
			$this['amountIncludingVat'] > 0.0
		);

	}

	/**
	 * Un règlement par carte ou en espèces encaissé sur une vente livrée et ouverte passe en mode SumUp depuis le
	 * panneau de clôture, si rien ne l'a encore emporté (`acceptMethodSwitch()`). Les espèces depuis la planche
	 * cartes-sans-vente (13/12/2026) : une carte passée au TPE et saisie en espèces.
	 */
	public function acceptSumupMethod(): bool {

		$this->expects([
			'method' => ['fqn'],
			'sale' => ['preparationStatus', 'closed'],
		]);

		return (
			in_array($this['method']['fqn'], [MethodLib::CARD, MethodLib::CASH], TRUE) and
			$this->acceptMethodSwitch() and
			$this['sale']['preparationStatus'] === \selling\Sale::DELIVERED and
			$this['sale']['closed'] === FALSE
		);

	}

	/**
	 * Un règlement encaissé devient une carte par SumUp tant que rien ne l'a emporté : ni un cahier de caisse, qui le
	 * compterait sous son ancien mode en plus du pointage SumUp, ni la banque, ni la comptabilité, ni un identifiant
	 * externe. La bascule du panneau de clôture et le remplacement d'un mode à la caisse posent la même question.
	 */
	public function acceptMethodSwitch(): bool {

		$this->expects([
			'status', 'updatable', 'locked', 'closed',
			'cash', 'cashStatus', 'cashflow', 'accountingHash', 'externalId',
		]);

		return (
			$this['status'] === Payment::PAID and
			$this->acceptUpdate() and
			$this['cash']->empty() and
			$this['cashStatus'] === Payment::WAITING and
			$this['cashflow']->empty() and
			$this['accountingHash'] === NULL and
			$this['externalId'] === NULL
		);

	}

	public function acceptUncashInvoicing(): bool {
		return $this['invoicing']->notEmpty() and $this['status'] === Payment::PAID and $this['partnerId'] !== NULL;
	}

	// Un paiement encaissé dont rien ne portera l'écriture : ni banque, ni caisse, ni cagnotte
	public function acceptAccountingIgnore(): bool {
		return (
			$this['status'] === Payment::PAID and
			$this['cashflow']->empty() and
			$this['cash']->empty() and
			$this['methodWallet']->empty() and
			$this['accountingHash'] === NULL and
			$this['accountingIgnoredAt'] === NULL
		);
	}

	public function acceptAccountingImport(): bool {

		$this->expects(['amountIncludingVat', 'status', 'cash', 'invoice', 'sale', 'accountingHash', 'accountingDifference', 'cashflow', 'methodWallet']);

		if($this['reconciliation']->empty() and $this['methodWallet']->empty() and $this['cash']->empty()) {
			return FALSE;
		}

		if($this['reconciliation']->notEmpty()) {
			$this['reconciliation']->expects(['amount']);
		}

		if($this['source'] === self::INVOICE) {
			$hasAccount = $this['invoice']->hasAllAccounts();
		} else if($this['source'] === self::SALE) {
			$hasAccount = $this['sale']->hasAllAccounts();
		} else {
			$hasAccount = TRUE;
		}

		if($this['methodWallet']->notEmpty()) {
			if($this['methodWallet']['source'] === Wallet::IN_GIFT_VOUCHER) {
				$hasExternalAccount = $this['structure']->conf(\selling\Configuration::class)['walletGiftVoucherAccountNumber'] !== NULL;
			} else {
				$hasExternalAccount = $this['structure']->conf(\selling\Configuration::class)['walletCustomerAccountNumber'] !== NULL;
			}
		} else {
			$hasExternalAccount = TRUE;
		}

		return (
			$this['accountingHash'] === NULL and
			($this['reconciliation']->empty() or ($this['reconciliation']['amount'] === $this['amountIncludingVat']) or $this['accountingDifference'] !== NULL) and
			$hasAccount and $hasExternalAccount
		);
	}

	public function getElement(): \selling\Sale|\selling\Invoice|\payment\Wallet|\invoicing\Invoicing {

		$this->expects(['source']);

		return match($this['source']) {
			Payment::SALE => $this['sale'],
			Payment::INVOICE => $this['invoice'],
			Payment::WALLET => $this['wallet'],
			Payment::INVOICING => $this['invoicing'],
		};

	}

	public function setElement(\selling\Sale|\selling\Invoice|\payment\Wallet|\invoicing\Invoicing $e): void  {

		switch(get_class($e)) {
			case 'selling\Sale' :
				$this['source'] = Payment::SALE;
				$this['sale'] = $e;
				break;
			case 'selling\Invoice' :
				$this['source'] = Payment::INVOICE;
				$this['invoice'] = $e;
				break;
			case 'payment\Wallet' :
				$this['source'] = Payment::WALLET;
				$this['wallet'] = $e;
				break;
			case 'invoicing\Invoicing' :
				$this['source'] = Payment::INVOICING;
				$this['invoicing'] = $e;
				break;
			// Une classe ajoutée à l'union sans son `case` ressortirait d'ici sans `source` ni référence,
			// en silence ; le `match` de `getElement()` lève de lui-même dans le cas symétrique.
			default :
				throw new \UnsupportedException();
		};

	}

	/**
	 * Écart que l'export solde automatiquement : positif en charge, négatif en produit.
	 *
	 * Les montants se comparent en valeur absolue et le sens vient du mouvement bancaire : le règlement
	 * d'une facture électronique est positif même face à un débit, quand le règlement d'une facture de
	 * vente est signé comme le mouvement. Moins d'argent que dû est une charge sur un encaissement et
	 * un produit sur un décaissement.
	 *
	 * Au-delà du seuil de la structure, un règlement inférieur au dû est un règlement partiel et n'a pas
	 * d'écart : il écrit sa part, et le règlement suivant écrira la sienne. Solder le reste en compte
	 * d'attente ferait porter le document entier au premier règlement, puis compter la part du second
	 * une deuxième fois. À l'engagement le tiers porte le reste et reste ouvert (D9). Un trop-perçu
	 * n'est pas soldé non plus à l'engagement ; en trésorerie il va en compte d'attente, comme l'écart
	 * entre le règlement et son mouvement bancaire (AccountLib::getGapAccountNumber()). Cet écart vaut
	 * dans les deux sens : un mouvement plus petit que le règlement se rapproche jusqu'au seuil de la
	 * structure (`Cashflow::getReconciliationPaymentMax()`).
	 */
	public function getAccountingGap(): float {

		$this->expects(['source', 'amountIncludingVat', 'cashflow']);

		if($this['cashflow']->empty()) {
			return 0.0;
		}

		$eElement = $this->getAccountingElement();

		$sign = ($this['cashflow']['type'] === \bank\Cashflow::CREDIT) ? 1 : -1;

		// Un acompte vaut ce qu'il reçoit : ce qui sépare son montant de celui du document, livré plus tard, n'est pas un
		// écart, et seul celui de son mouvement bancaire reste (\preaccounting\FecPaymentLib::isAdvancePayment())
		$elementGap = \preaccounting\FecPaymentLib::isAdvancePayment($this) ? 0.0 : $this->getAccountingElementGap();

		// Un trop-perçu dont la structure a choisi l'issue (`OverpaidLib`) n'est pas un écart : la pièce du règlement
		// l'écrit avec ses produits (`\preaccounting\FecLib::mergeOverpaymentLines()`). Une facture électronique n'a pas
		// ce choix
		if(
			$elementGap < 0.0 and
			$eElement instanceof \invoicing\Invoicing === FALSE and
			$eElement['overpaidAllocation'] !== NULL and
			$eElement['overpaidAllocation'] !== \selling\Sale::GAP and
			$this->isAccountingGapOnCashflow() === FALSE
		) {
			return 0.0;
		}

		// Un règlement plus gros que son mouvement solde le mouvement : plus rien n'y reste à rapprocher,
		// et c'est pourtant sa ligne bancaire, écrite au montant du règlement, qui doit être redressée
		$isOverCashflow = (round($this->getCashflowAmountExpected() - abs($this['cashflow']['amount']), 2) > 0.0);

		if(
			(
				$sign * $this['cashflow']->getReconciliationMissing() <= 0 and
				$elementGap === 0.0 and
				$isOverCashflow === FALSE
			) or
			$eElement->acceptManageAccountingGapAutomatically() === FALSE or
			$this['cashflow']->acceptManageAccountingGapAutomatically() === FALSE
		) {
			return 0.0;
		}

		if($this->isAccountingGapOnCashflow()) {
			$gap = round($sign * ($this->getCashflowAmountExpected() - abs($this['cashflow']['amount'])), 2);
		} else {
			$gap = round($sign * $elementGap, 2);
		}

		$isPartialPayment = ($this->isAccountingGapOnCashflow() === FALSE and $elementGap > 0.0);

		if(
			abs($gap) > \structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'] and
			($isPartialPayment or \preaccounting\FecPaymentLib::isAccrualPayment($this))
		) {
			return 0.0;
		}

		return $gap;

	}

	/**
	 * Ce que le document doit encore une fois ses règlements comptés, ou 0 s'il est soldé ou trop perçu.
	 */
	public function getAccountingRemaining(): float {

		return max($this->getAccountingElementGap(), 0.0);

	}

	private function getAccountingElement(): \selling\Invoice|\invoicing\Invoicing|\selling\Sale {

		$this->expects(['source']);

		return match($this['source']) {
			Payment::INVOICE => $this['invoice'],
			Payment::INVOICING => $this['invoicing'],
			Payment::SALE => $this['sale'],
		};

	}

	/**
	 * Le montant attendu n'est pas toujours le TTC : `paymentAmount` ne compte que les règlements
	 * portés par l'élément lui-même, et celui d'un acompte est porté par la facture d'acompte, jamais
	 * par la finale qui la reprend. `netPriceIncludingVat` est ce solde, et vaut le TTC en l'absence
	 * d'acompte. Une vente porte au contraire les deux règlements, donc elle attend bien son TTC.
	 */
	private function getAccountingElementGap(): float {

		$eElement = $this->getAccountingElement();

		$dueProperty = match($this['source']) {
			Payment::INVOICE, Payment::INVOICING => 'netPriceIncludingVat',
			Payment::SALE => 'priceIncludingVat',
		};

		$eElement->expects([$dueProperty, 'paymentAmount']);

		// Rien de réglé s'écrit NULL, sans règlement payé comme quand les règlements payés se compensent à zéro
		// (`PaymentTransactionLib::recalculate()`), et se lit comme dans `PaymentTransactionLib::getOwedByElement()`
		return round(abs($eElement[$dueProperty]) - abs($eElement['paymentAmount'] ?? 0.0), 2);

	}

	public function isAccountingGapOnCashflow(): bool {

		$this->expects(['amountIncludingVat', 'cashflow']);

		return (
			$this['cashflow']->notEmpty() and
			round($this->getCashflowAmountExpected() - abs($this['cashflow']['amount']), 2) !== 0.0
		);

	}

	/**
	 * Ce que le mouvement bancaire devrait porter pour ce règlement : son montant, moins la commission
	 * que le partenaire a retenue sur le virement (`bank\Cashflow::getCommission()`), qui s'écrit à part
	 * (`preaccounting\FecLib::appendCommissionLines()`).
	 */
	private function getCashflowAmountExpected(): float {

		return round(abs($this['amountIncludingVat']) - $this['cashflow']->getCommission(), 2);

	}

	// On considère qu'un paiement par CB peut déterminer si payé ou non
	// Si le mode de paiement est un autre, on peut considérer que le paiement est OK
	public function isNotPaid(): bool {

		$this->expects(['status']);

		return ($this['status'] !== Payment::PAID);

	}

	public function isPaid(): bool {

		$this->expects(['status']);

		return ($this['status'] === Payment::PAID);

	}

	public function acceptSendToPartner(): bool {
		return $this['partnerId'] === NULL and $this['status'] === Payment::PAID;
	}

	public static function properties(\PropertyList $l): void {

		$l->property('method')
			->addAfterCast('empty', function(\payment\Method $eMethod): bool {
				return $eMethod->notEmpty();
			})
			->addAfterCheck('allowed', function(\payment\Method &$eMethod): bool {

				$this->expects(['structure', 'source', 'customer']);

				if($this['source'] === Payment::WALLET) {
					$cMethod = \payment\MethodLib::getForWallet($this['structure']);
				} else {
					$cMethod = \payment\MethodLib::getForPayment($this['structure'], $this['customer'], onlyActive: FALSE);
				}

				if($cMethod->offsetExists($eMethod['id'])) {
					$eMethod = $cMethod[$eMethod['id']];
					return TRUE;
				} else {
					return FALSE;
				}

			})
			// Seulement quand le mode change : des règlements par effet de commerce ont été enregistrés pour des
			// particuliers avant que le mode leur soit fermé, et ils doivent rester modifiables.
			// Le type se relit en base : c'est la fiche du client au moment du règlement qui décide.
			->addAfterCheck('customerType', function(\payment\Method $eMethod): bool {

				if(
					in_array($this['source'], [Payment::SALE, Payment::INVOICE], TRUE) === FALSE or
					$eMethod['customerType'] === Method::ALL or
					($this->exists() and $this['method']->is($eMethod))
				) {
					return TRUE;
				}

				$eCustomer = $this['customer']->empty() ?
					new \selling\Customer() :
					\selling\Customer::model()
						->select('type')
						->whereId($this['customer'])
						->get();

				return $eMethod->acceptCustomerType($eCustomer);

			})
			// Seul l'encaissement Stripe pose un mode en ligne, sans passer par ici (`\stripe\RefundLib`, `\payment\LinkLib`) :
			// un règlement saisi dirait payé chez Stripe ce que Stripe n'a jamais encaissé ni rendu. Un règlement qui le porte
			// déjà le garde, pour se renvoyer tel quel
			->addAfterCheck('online', function(\payment\Method $eMethod): bool {

				return (
					$eMethod->isOnline() === FALSE or
					($this->exists() and $this['method']->is($eMethod))
				);

			})
			// Une souscription réglée par la cagnotte ne reçoit que les débits de ses livraisons (`\selling\Sale::acceptManualPayment()`).
			// Un règlement déjà enregistré qui garde son moyen se renvoie tel quel, comme le formulaire repasse tous ceux de la vente.
			// Sans vente, le règlement n'est que le modèle d'un moyen, jugé avant d'être posé sur une vente (feuille de l'AMAP, TPE)
			// La vente arrive avec le mode de règlement de son offre (`PaymentTransactionLib::prepare()`), lu une fois pour toutes les lignes
			->addAfterCheck('passWallet', function(\payment\Method $eMethod): bool {

				$this->expects(['source']);

				if($this['source'] !== Payment::SALE) {
					return TRUE;
				}

				$this->expects(['sale']);

				if(
					$this['sale']->empty() or
					($this->exists() and $this['method']->is($eMethod))
				) {
					return TRUE;
				}

				return $this['sale']->acceptManualPayment();

			});

		$l->property('amountIncludingVat')
			->addAfterCheck('empty', function(?float $amountIncludingVat, \PropertyList $l): bool {

				if(
					$l->isInvalid('status') or
					$this['status'] === Payment::NOT_PAID
				) {
					return TRUE;
				}

				return ($amountIncludingVat !== NULL);

			});

		$l->property('paidAt')
			->addAfterCheck('empty', function(?string $paidAt, \PropertyList $l): bool {

				if(
					$l->isInvalid('status') or
					$this['status'] === Payment::NOT_PAID
				) {
					return TRUE;
				}

				return ($paidAt !== NULL);

			})
			->addAfterCheck('pastWallet', function(?string &$paidAt, \PropertyList $l): bool {

				if($l->isInvalid('method')) {
					return TRUE;
				}

				return (
					$this['method']->empty() or
					$this['method']['fqn'] !== MethodLib::WALLET or
					$paidAt === \Clock::date()
				);

			})
			->addAfterCheck('future', function(?string &$paidAt): bool {

				return (
					$paidAt === NULL or
					$paidAt <= \Clock::date()
				);

			});

	}

}
?>
