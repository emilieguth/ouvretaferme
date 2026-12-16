<?php
namespace payment;

class PaymentTransactionUi {

	public function __construct() {

		\Asset::css('payment', 'payment.css');
		\Asset::js('payment', 'payment.js');

	}

	public static function getPaymentMethodName(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, bool $withRefund = FALSE, bool $linkCashflow = FALSE, bool $isGrouped = FALSE): ?string {

		$e->expects(['cPayment']);

		$cPayment = $e['cPayment'];

		$paymentList = [];

		// La pièce ne compte ici que par ce qu'elle dit de ses règlements : un marché, et un acompte qui ne se lit que sur une vente
		$isSale = ($e instanceof \selling\Sale);
		$isMarket = ($isSale and $e->isMarket());

		$folds = Payment::getFolds($cPayment, $isSale, $isMarket, $withRefund);

		foreach($cPayment as $ePayment) {

			$key = $ePayment->getFoldKey($isSale, $isMarket, $withRefund);

			if($key !== NULL and array_key_exists($key, $folds)) {

				// Le pli se pose à la place du premier de ses règlements, et les autres n'ont plus de ligne à eux
				if($folds[$key]['first'] === $ePayment['id']) {
					$paymentList[] = self::getFoldedPayments($ePayment, $folds[$key], $linkCashflow);
				}

				continue;

			}

			$payment = self::getSinglePaymentMethodName($ePayment, $e['cPayment'], $e, $withRefund, $linkCashflow, $isGrouped);

			$paymentList[] = $payment;
		}

		return implode('<br />', $paymentList);

	}

	/**
	 * Le pli ne s'ouvre que là où un lien est permis ($linkCashflow) : dans la case de règlement qui mène au formulaire
	 * des règlements, un lien ne s'imbriquant pas dans un autre, la ligne reste repliée et le formulaire montre le détail.
	 */
	private static function getFoldedPayments(Payment $ePaymentFirst, array $fold, bool $linkCashflow): string {

		$summary = s("{method} · {payments} {amount}", [
			'method' => \payment\MethodUi::getName($ePaymentFirst['method']),
			'payments' => '<span class="util-unit">'.p("{value} paiement", "{value} paiements", $fold['number']).'</span>',
			'amount' => '<span class="util-annotation">'.\util\TextUi::money($fold['total']).'</span>',
		]);

		if($linkCashflow === FALSE) {
			return $summary;
		}

		$h = '<span class="util-fold">';

			$h .= \main\DesignUi::getFoldHead('<span>'.$summary.'</span>', class: 'mb-0');

			// La tête dit déjà le moyen, commun à tous les règlements du pli : chaque ligne n'a plus que son montant
			$h .= '<span class="util-fold-content">';

				foreach($fold['cPayment'] as $ePayment) {
					$h .= '<span class="payment-fold-line util-annotation">'.\util\TextUi::money($ePayment['amountIncludingVat']).'</span>';
				}

			$h .= '</span>';

		$h .= '</span>';

		return $h;

	}

	/**
	 * La case de règlement dit qu'un paiement a été rendu, par Stripe comme par SumUp, même quand rien ne reste à faire :
	 * sinon deux paiements dont l'un est remboursé s'affichent tous deux payés (recette du lot G de stripe, 05/10/2026).
	 */
	private static function getRefunded(Payment $ePayment, bool $isGrouped): string {

		$refunds = [];

		$onlineRefunded = $ePayment->getOnlineRefunded();

		if($onlineRefunded !== NULL) {
			$refunds[] = $onlineRefunded;
		}

		$terminalRefunded = $ePayment->getTerminalRefunded();

		if($terminalRefunded !== NULL) {
			$refunds[] = $terminalRefunded;
		}

		$h = '';

		foreach($refunds as ['refunded' => $refunded, 'refundedAt' => $refundedAt, 'fully' => $fully]) {

			$date = \util\DateUi::numeric($refundedAt, \util\DateUi::DATE);

			if(
				$isGrouped and
				$fully
			) {
				$text = s("remboursé le {date}", ['date' => $date]);
			} else {
				$text = s("{amount} le {date}", ['amount' => \util\TextUi::money(-1 * $refunded), 'date' => $date]);
			}

			$h .= '<br />'.\payment\MethodUi::getName($ePayment['method']).' <span class="util-annotation">'.$text.'</span>';

		}

		return $h;

	}

	/**
	 * $linkCashflow mène de la mention « Acompte facturé » à sa facture :
	 * l'appelant le refuse quand le règlement est déjà dans un lien, un lien ne s'imbriquant pas dans un autre. $isGrouped est la ligne d'une vente qui montre
	 * le règlement de sa facture groupée : un remboursement n'y ajoute pas le montant payé, qui couvre d'autres ventes.
	 */
	public static function getSinglePaymentMethodName(Payment $ePayment, \Collection $cPayment, \selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, bool $withRefund = FALSE, bool $linkCashflow = FALSE, bool $isGrouped = FALSE): string {

		$isMarket = ($e instanceof \selling\Sale and $e->isMarket());
		$isHandledByMarketSales = $ePayment->isHandledByMarketSales($isMarket);
		$isRefundShown = ($withRefund and $ePayment->isRefundedByPartner());

		// Un règlement sans moyen n'en nomme aucun, et la ligne garde son montant
		$payment = \payment\MethodUi::getName($ePayment['method']) ?? '';

		$withAmount = (
			$ePayment['amountIncludingVat'] !== NULL and
			($cPayment->count() > 1 or
				$ePayment['amountIncludingVat'] !== $e['priceIncludingVat'] or
				($isRefundShown and $isGrouped === FALSE)
			)
		);

		if($withAmount) {
			$payment .= ' <span class="util-annotation">'.\util\TextUi::money($ePayment['amountIncludingVat']).'</span>';
		}

		if($isHandledByMarketSales and $ePayment['marketSalesLeft'] !== NULL) {
			$payment .= '<div class="color-todo font-sm">'.s("{value} à rapprocher", \util\TextUi::money($ePayment['marketSalesLeft'])).'</div>';
		}

		// L'acompte reste une pièce émise une fois la facture finale faite, mais la facture d'acompte ne renvoie pas à elle-même
		if(
			$ePayment['invoiceProfile'] === Payment::DEPOSIT and
			($e instanceof \selling\Invoice and $ePayment['invoice']->is($e)) === FALSE
		) {

			// Un règlement négatif est noté sur l'avoir qui annule la facture d'acompte, à la résiliation (`\pass\PassLib::cancel()`),
			// où son mode dit le remboursement, comme sur un règlement annulé (`\pass\PassLib::cancelPayment()`)
			$deposit = ($ePayment['amountIncludingVat'] < 0.0) ? s("Acompte annulé") : s("Acompte facturé");

			if($linkCashflow) {
				$payment .= ' <a href="'.\selling\InvoiceUi::url($ePayment['invoice']).'" class="badge badge-primary">'.$deposit.'</a>';
			} else {
				$payment .= ' <span class="badge badge-primary">'.$deposit.'</span>';
			}

		}

		if($isRefundShown) {
			$payment .= self::getRefunded($ePayment, $isGrouped);
		}

		return $payment;
	}

	/**
	 * La teinte d'un état de règlement. Elle vit ici et non dans une feuille de package : la même
	 * marque sert la vente, la facture et la facture électronique, qui ne se connaissent pas. Un
	 * règlement commencé ne doit pas plus qu'un règlement attendu : il prend la teinte de « Non
	 * payé », et l'orange ne dit que ce qui est faux, un trop-perçu.
	 */
	public static function getPaymentStatusTint(string $paymentStatus): string {

		return match($paymentStatus) {
			\selling\Sale::PAID, \selling\Sale::DEDUCTED, \selling\Sale::SETTLED => 'badge-success',
			\selling\Sale::OVERPAID => 'badge-warning',
			\selling\Sale::NEVER_PAID => 'badge-primary',
			\selling\Sale::FAILED => 'badge-danger',
			\selling\Sale::NOT_PAID, \selling\Sale::PARTIAL_PAID => 'badge-neutral',
		};

	}

	/**
	 * Le trop-perçu ne se chiffre que pour la structure (`withOverpaid`) : la commande et l'espace de
	 * l'adhérent gardent la seule marque.
	 *
	 * @param ?string $paymentStatus L'état que l'appelant a décidé à la place de celui de la pièce, quand
	 * elle n'est qu'une part d'un ensemble dont il juge le règlement.
	 * @param bool $withDate La marque dit la date du dernier règlement, sauf là où la place manque.
	 */
	public static function getPaymentStatusBadge(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, bool $withOverpaid = FALSE, ?string $paymentStatus = NULL, bool $withDate = TRUE): string {

		$paymentStatus ??= $e['paymentStatus'];

		if($paymentStatus === NULL) {
			return '';
		}

		$isPurchase = ($e instanceof \invoicing\Invoicing and $e['direction'] === \invoicing\Invoicing::IN);
		// Le trop-perçu d'une vente annulée, que la page chiffre (`SaleLib::fillPaymentStatusShown()`), celui de la pièce sinon
		$overpaid = ($withOverpaid and $paymentStatus === \selling\Sale::OVERPAID) ? ($e['overpaidShown'] ?? $e->getOverpaid()) : NULL;
		// Ce qu'un avoir déduit d'un abonnement a déjà rendu au client, que la page chiffre (`SaleLib::fillPaymentStatusShown()`)
		$refunded = ($paymentStatus === \selling\Sale::PARTIAL_PAID) ? ($e['refundedShown'] ?? NULL) : NULL;

		// Une marque se pose aussi d'un état seul, sur une pièce construite sans montant (« Marquer payé » d'un menu)
		$isRefund = (
			$e instanceof \invoicing\Invoicing === FALSE and
			$e->offsetExists('priceIncludingVat') and
			$e['priceIncludingVat'] < 0.0
		);

		// Un avoir annulé ne rend plus rien au client : À rembourser ne le retient pas (`SaleLib::getByStructure()`), et sa
		// marque est celle d'une vente annulée qui n'est pas réglée
		if(
			$isRefund and
			$paymentStatus === \selling\Sale::NOT_PAID and
			$e instanceof \selling\Sale and
			$e['preparationStatus'] === \selling\Sale::CANCELED
		) {
			$isRefund = FALSE;
		}

		// L'avoir d'une facture d'acompte annule un règlement noté (`\pass\PassLib::cancelPayment()`) ou l'acompte d'un
		// abonnement résilié, remboursé ou non. Comme pour `priceIncludingVat`, une marque peut se poser sur une pièce
		// construite sans la colonne
		$isDepositCreditNote = (
			$isRefund and
			$e instanceof \selling\Invoice and
			$e->offsetExists('creditNoteOf') and
			$e['creditNoteOf']->notEmpty()
		);

		// Soldée se date du jour où la finale l'est devenue (`settledAt`, `\pass\PaymentLib::getFinalsSettled()`), que
		// l'avoir fixe autant que le dernier règlement. La facture électronique ne porte pas ce détail, et sa marque n'a
		// pas de date plutôt qu'une date fausse
		if($paymentStatus === \selling\Sale::SETTLED) {
			$paidAt = ($e instanceof \invoicing\Invoicing) ? NULL : $e['settledShown']['settledAt'];
		} else {
			$paidAt = $e['paidAt'];
		}

		return self::getPaymentStatusBadgeByStatus($paymentStatus, $withDate ? $paidAt : NULL, $isPurchase, $overpaid, $isRefund, $isDepositCreditNote, $refunded);

	}

	/**
	 * La marque d'un état de règlement, datée du dernier règlement. Sur un achat, c'est la structure qui
	 * a payé trop, pas elle qui a trop perçu. Un écart connu s'accole à la marque, qui reste celle des
	 * autres états. Une pièce négative, un avoir, est remboursée au client (`$isRefund`), sauf l'avoir d'une facture
	 * d'acompte (`$isDepositCreditNote`), réglé comme une échéance : le mot vaut pour une annulation, où rien n'est rendu,
	 * comme pour un remboursement. `$refunded` chiffre ce qu'un avoir remboursé en partie a rendu.
	 */
	public static function getPaymentStatusBadgeByStatus(string $status, ?string $paidAt, bool $isPurchase, ?float $overpaid, bool $isRefund = FALSE, bool $isDepositCreditNote = FALSE, ?float $refunded = NULL): string {

		\Asset::css('payment', 'payment.css');

		if($isPurchase and $status === \selling\Sale::OVERPAID) {
			$label = s("Trop payé");
		} else if($isDepositCreditNote and $status === \selling\Sale::PAID) {
			$label = s("Réglé");
		} else {
			$label = self::getPaymentStatusLabel($status, $isRefund);
		}

		if($paidAt !== NULL) {
			$label = s("{status} le {date}", ['status' => $label, 'date' => \util\DateUi::numeric($paidAt)]);
		}

		if($overpaid !== NULL) {
			return '<span class="payment-status">'.\main\DesignUi::getSplitBadge($label, \util\TextUi::money($overpaid), 'warning', 'payment-status').'</span>';
		}

		if($refunded !== NULL) {
			return '<span class="payment-status">'.\main\DesignUi::getSplitBadge($label, \util\TextUi::money($refunded), 'muted', 'payment-status').'</span>';
		}

		return self::getPaymentStatusBadgeLabel($status, $label);

	}

	/** La pastille d'un état de règlement sous un libellé que l'appelant choisit (« Rien à régler » d'une facture à 0 €). */
	public static function getPaymentStatusBadgeLabel(string $status, string $label): string {

		\Asset::css('payment', 'payment.css');

		return '<span class="badge '.self::getPaymentStatusTint($status).' badge-dot payment-status">'.$label.'</span>';

	}

	/**
	 * Le libellé d'un état de règlement. Sur une pièce négative, ce qui est réglé est remboursé au client, et ce qui
	 * ne l'est pas reste à lui rembourser : le libellé le dit, sans changer l'état en base. Les filtres, la recherche
	 * et les exports, qui n'ont pas de pièce, gardent celui du describer.
	 */
	public static function getPaymentStatusLabel(string $status, bool $isRefund): string {

		// Un avoir d'abonnement déduit n'est ni réglé ni rendu (`\selling\Sale::DEDUCTED`) : la recherche des factures le
		// retient sous ce mot (`\selling\SaleLib::SEARCH_DEDUCTED`)
		if($status === \selling\Sale::DEDUCTED) {
			return s("Déduit");
		}

		// La finale d'un abonnement que ses avoirs soldent (`\selling\Sale::SETTLED`), au féminin de la facture
		if($status === \selling\Sale::SETTLED) {
			return s("Soldée");
		}

		if($isRefund === FALSE) {
			return \selling\SaleUi::p('paymentStatus')->values[$status];
		}

		return match($status) {
			\selling\Sale::PAID => s("Remboursé"),
			\selling\Sale::PARTIAL_PAID => s("Remboursé en partie"),
			\selling\Sale::NOT_PAID => s("À rembourser"),
			default => \selling\SaleUi::p('paymentStatus')->values[$status],
		};

	}

	/**
	 * La zone de règlement d'une vente, d'une facture ou d'une facture électronique.
	 *
	 * @param bool $primary Sans règlement, le bouton qui le choisit est plein et dit « Choisir le mode de
	 * règlement », sur la fiche d'une facture où il est le geste qui reste à faire.
	 * @param bool $stateOnlyCard Posée dans une util-table-stack, la carte du téléphone ne montre que l'état du règlement,
	 * sans le moyen, le cadre du bouton ni la date, et l'état ouvre le règlement comme le bouton. Sans état, la zone reste
	 * entière.
	 * @param ?string $paymentStatus L'état décidé par l'appelant quand la pièce n'est qu'une part de ce qu'il règle,
	 * celui de la pièce sinon.
	 * @param bool $withOverpaid Le trop-perçu se marque avec son montant, sauf quand l'appelant le chiffre ailleurs : la
	 * pièce n'en dit alors rien.
	 * @param bool $manual FALSE quand la pièce ne reçoit aucun règlement noté à la main, comme la souscription d'un
	 * abonnement réglé par la cagnotte (`\selling\Sale::acceptManualPayment()`) : la zone dit l'état sans ouvrir le
	 * panneau de règlement.
	 * @param Method $methodAwaited Le moyen qu'une pièce sans règlement attend sans en recevoir à la main
	 * (`\selling\SaleLib::fillPaymentMethodAwaited()`) : la zone le nomme, non payé, comme un règlement noté qui ne l'est pas encore.
	 *
	 * Une finale d'abonnement soldée par ses avoirs (`\selling\Sale::SETTLED`) n'attend plus de règlement : la zone dit
	 * son état sans ouvrir le panneau.
	 */
	public static function getPaymentBox(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, bool $optimize = FALSE, string $afterStatus = '', string $buttons = '', bool $withNotPaid = TRUE, bool $isGrouped = FALSE, bool $primary = FALSE, bool $stateOnlyCard = FALSE, ?string $paymentStatus = NULL, bool $withOverpaid = TRUE, bool $manual = TRUE, Method $methodAwaited = new Method()): string {

		$e->expects([
			'paymentStatus',
			'cPayment'
		]);

		\Asset::css('payment', 'payment.css');

		$status = $paymentStatus ?? $e['paymentStatus'];

		$h = '';

		$updatable = (
			$manual and
			$status !== \selling\Sale::SETTLED and
			$e->canUpdatePayment() and
			$e->acceptUpdatePayment()
		);

		$url = self::getPrefix($e).':updatePayment?id='.$e['id'];

		if($status === \selling\Sale::NEVER_PAID) {

			$h .= PaymentTransactionUi::getPaymentStatusBadge($e, paymentStatus: $status);

		} else if($e['cPayment']->empty()) {

			if($updatable) {

				$choose = $primary ?
					'<a href="'.$url.'" class="btn btn-sm btn-primary">'.s("Choisir le mode de règlement").'</a>' :
					'<a href="'.$url.'" class="btn btn-sm btn-outline-primary">'.s("Choisir").'</a>';

				$h .= ($buttons === '') ? $choose : '<div class="flex-buttons">'.$choose.$buttons.'</div>';
				$h .= $afterStatus;

			} else if($methodAwaited->notEmpty()) {

				$statusBadge = PaymentTransactionUi::getPaymentStatusBadge($e, paymentStatus: $status ?? \selling\Sale::NOT_PAID).$afterStatus;

				$h .= '<div>';
					$h .= MethodUi::getName($methodAwaited);
					$h .= $optimize ? '  '.$statusBadge : '<div class="btn-lines-state">'.$statusBadge.'</div>';
				$h .= '</div>';

			}

		} else {

			if($updatable) {
				$h .= '<a href="'.$url.'" class="btn btn-sm btn-outline-primary btn-lines">';
			} else {
				$h .= '<div>';
			}

				$withRefund = ($e instanceof \invoicing\Invoicing) === FALSE;

				$h .= PaymentTransactionUi::getPaymentMethodName($e, withRefund: $withRefund, linkCashflow: $updatable === FALSE, isGrouped: $isGrouped);

				if(
					$e instanceof \selling\Sale and
					$e->isOnlineRefundPending()
				) {
					$statusBadge = '<span class="badge badge-neutral payment-status">'.s("Remboursement en cours").'</span>';
					$cardBadge = $statusBadge;
				} else if(
					($withNotPaid === FALSE and $status === \selling\Sale::NOT_PAID) or
					($withOverpaid === FALSE and $status === \selling\Sale::OVERPAID)
				) {
					$statusBadge = '';
					$cardBadge = '';
				} else {
					$statusBadge = PaymentTransactionUi::getPaymentStatusBadge($e, withOverpaid: $withOverpaid, paymentStatus: $status);
					$cardBadge = $stateOnlyCard ? PaymentTransactionUi::getPaymentStatusBadge($e, withOverpaid: $withOverpaid, paymentStatus: $status, withDate: FALSE) : '';
				}

				$statusBadge .= $afterStatus;

				if($statusBadge) {

					if(
						$optimize and
						$e['cPayment']->count() === 1 and
						($withRefund and $e['cPayment']->first()->isDisputeLost()) === FALSE and
						($withRefund and $e['cPayment']->first()->isRefundedByPartner()) === FALSE and
						$status !== \selling\Sale::PARTIAL_PAID and
						$status !== \selling\Sale::OVERPAID
					) {
						$h .= '  '.$statusBadge;
					} else {
						$h .= '<div class="btn-lines-state">'.$statusBadge.'</div>';
					}

				}

			if($updatable) {
				$h .= '</a>';
			} else {
				$h .= '</div>';
			}

			// Deux rendus que le socle choisit au palier de la liste : dans la zone entière, l'état ne se sépare pas du moyen.
			if($stateOnlyCard and $statusBadge !== '') {
				$cardBadge .= $afterStatus;
				$h = '<div class="util-table-stack-table-only">'.$h.'</div>';
				$h .= $updatable ?
					'<a href="'.$url.'" class="util-table-stack-card-only">'.$cardBadge.'</a>' :
					'<div class="util-table-stack-card-only">'.$cardBadge.'</div>';
			}

		}

		return $h;

	}

	/**
	 * La zone de règlement d'une pièce dont la liste dit un autre état que le sien (`SaleLib::fillPaymentStatusShown()`,
	 * `InvoiceLib::fillPaymentStatusShown()`) : sans règlement, la zone n'a pas de marque, et l'état décidé s'y ajoute.
	 * À rembourser ne s'ajoute qu'à une zone vide, où le choix du règlement n'est pas déjà le geste qui reste à faire.
	 * Sous Soldée, la zone détaille ce qui est réglé et ce que les avoirs déduisent (`getSettledDetail()`).
	 */
	public static function getPaymentBoxShown(\selling\Sale|\selling\Invoice $e, ?string $paymentStatusShown, string $paymentBox): string {

		$detail = ($paymentStatusShown === \selling\Sale::SETTLED) ? '<div class="util-annotation">'.self::getSettledDetail($e['settledShown']).'</div>' : '';

		if(
			$paymentStatusShown === NULL or
			$e['cPayment']->notEmpty() or
			($paymentStatusShown === \selling\Sale::NOT_PAID and $paymentBox !== '')
		) {
			return $paymentBox.$detail;
		}

		// Sans règlement sur la pièce, seule la finale d'un abonnement que ses avoirs couvrent se dit à trop-perçu, chiffré
		// par la page (`overpaidShown`)
		return $paymentBox.'<div class="btn-lines-state">'.self::getPaymentStatusBadge($e, withOverpaid: TRUE, paymentStatus: $paymentStatusShown).'</div>'.$detail;

	}

	/**
	 * Ce qui solde la finale d'un abonnement (`\pass\PaymentLib::getFinalsSettled()`) : ce que le client a réglé, puis ce
	 * que les avoirs déduisent, nommés par leur numéro quand ils en ont tous un.
	 *
	 * @param array{paid: float, deducted: float, creditNotes: list<string>} $settled
	 */
	public static function getSettledDetail(array $settled): string {

		$values = [
			'paid' => \util\TextUi::money($settled['paid']),
			'deducted' => \util\TextUi::money($settled['deducted']),
			'creditNotes' => encode(implode(', ', $settled['creditNotes']))
		];

		$named = count($settled['creditNotes']);

		if($settled['paid'] > 0.0) {

			return match($named) {
				0 => s("{paid} réglés, {deducted} déduits par avoir", $values),
				1 => s("{paid} réglés, {deducted} déduits par l'avoir {creditNotes}", $values),
				default => s("{paid} réglés, {deducted} déduits par les avoirs {creditNotes}", $values),
			};

		}

		return match($named) {
			0 => s("{deducted} déduits par avoir", $values),
			1 => s("{deducted} déduits par l'avoir {creditNotes}", $values),
			default => s("{deducted} déduits par les avoirs {creditNotes}", $values),
		};

	}

	/**
	 * Le geste groupé « Payé » des ventes et des factures : une seule date de paiement pour des pièces d'un même mois
	 * (`PaymentPageLib::getPaymentStatusCollection()`).
	 */
	public static function updatePaymentStatusCollection(\Collection $c): \Panel {

		\Asset::css('payment', 'payment.css');
		\Asset::js('payment', 'payment.js');

		$form = new \util\FormUi();

		$isInvoice = ($c->first() instanceof \selling\Invoice);

		$amount = 0.0;
		$referenceDates = [];

		foreach($c as $e) {
			$amount += $e['priceIncludingVat'] ?? 0.0;
			$referenceDates[$e->getReferenceDate()] = TRUE;
		}

		$h = $form->openAjax($isInvoice ? '/selling/invoice:doUpdatePaymentStatusCollection' : '/selling/sale:doUpdatePaymentStatusCollection', ['id' => 'payment-pay-collection']);

			foreach($c as $e) {
				$h .= $form->hidden('ids[]', $e);
			}

			$title = $isInvoice ?
				p("{value} facture de {amount}", "{value} factures de {amount}", $c->count(), ['amount' => \util\TextUi::money($amount)]) :
				p("{value} vente de {amount}", "{value} ventes de {amount}", $c->count(), ['amount' => \util\TextUi::money($amount)]);

			// Le mode de chaque pièce se lit avant l'envoi : une carte bancaire avec Stripe ne passe pas payée ici, et son
			// refus nomme la pièce. Le titre et la table sortent de la colonne des champs, qui laisserait une bande vide sous
			// les libellés, et le refus de la sélection (`ids`) s'écrit sous la table, à côté des pièces qu'il nomme
			$h .= '<h4>'.$title.'</h4>';
			$h .= '<table class="tr-even td-vertical-align-middle">';
				$h .= '<tbody>';
					foreach($c as $e) {
						$method = self::getPaymentMethodName($e);
						$h .= '<tr>';
							$h .= '<td>'.($isInvoice ? \selling\InvoiceUi::getName($e) : \selling\SaleUi::getName($e)).'</td>';
							$h .= '<td>'.(($method === NULL or $method === '') ? \util\TextUi::none() : $method.' '.self::getPaymentStatusBadge($e)).'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($e['priceIncludingVat'] ?? 0.0).'</td>';
						$h .= '</tr>';
					}
				$h .= '</tbody>';
			$h .= '</table>';
			$h .= '<div data-wrapper="ids"></div>';

			$buttons = $form->button(s("Aujourd'hui").' '.\util\DateUi::numeric(\Clock::date()), ['class' => 'btn btn-outline-primary', 'onclick' => 'Payment.setPaidAt(this, "'.\Clock::date().'")']);

			// Le jour de la pièce n'est proposé que s'il est le même pour toutes et déjà passé
			$referenceDate = array_key_first($referenceDates);

			if(
				count($referenceDates) === 1 and
				$referenceDate < \Clock::date()
			) {
				$label = $isInvoice ? s("Le jour de la facture") : s("Le jour de la vente");
				$buttons .= $form->button($label.' '.\util\DateUi::numeric($referenceDate), ['class' => 'btn btn-outline-primary', 'onclick' => 'Payment.setPaidAt(this, "'.$referenceDate.'")']);
			}

			$buttons .= $form->button(s("Un autre jour"), ['class' => 'btn btn-outline-primary', 'onclick' => 'Payment.setPaidAt(this, "")']);

			// Le champ se range dans un bloc, comme chaque règlement du panneau voisin (`update()`)
			$h .= '<div class="util-block">';
				$h .= $form->group(
					PaymentUi::p('paidAt')->label,
					'<div class="payment-field-paid-at">'.
						'<div class="payment-field-paid-at-input">'.$form->date('paidAt').'</div>'.
						'<div class="payment-field-paid-at-selector flex-buttons">'.$buttons.'</div>'.
					'</div>'
				);
			$h .= '</div>';

			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-payment-pay-collection',
			title: s("Changer le règlement"),
			body: $h
		);

	}

	public function getOnlinePayment(\selling\Sale|\selling\Invoice $e): string {

		if($e instanceof \selling\Sale) {
			$confirm = $e['isAmapMembership'] ?
				s("Voulez-vous vraiment supprimer ce paiement pour la cotisation ?") :
				s("Voulez-vous vraiment supprimer ce paiement pour la vente ?");
		} else if($e instanceof \selling\Invoice) {
			$confirm = s("Voulez-vous vraiment supprimer ce paiement pour la facture ?");
		}

		$content = \main\DesignUi::getActionBar(
			'<div>'.self::getPaymentMethodName($e).' '.self::getPaymentStatusBadge($e, withOverpaid: TRUE).'</div>',
			'<a data-ajax="'.self::getPrefix($e).':doDeletePaymentCollection" post-id="'.$e['id'].'" class="btn btn-xs btn-outline-primary" data-confirm="'.$confirm.'">'.s("Supprimer").'</a>'
		);

		$h = '<div class="util-block">';
			$h .= $content;
		$h .= '</div>';

		return $h;

	}

	/**
	 * @param ?float $paymentNext Le montant de la prochaine échéance d'une souscription en plusieurs fois, proposé à la
	 * place du reste à régler (`\pass\PaymentLib::getNext()`).
	 * @param array $paymentSteps Le réglé qui couvre chacune de ses échéances, dans l'ordre (`\pass\PaymentLib::getSteps()`),
	 * d'où le navigateur tire le montant d'un règlement ajouté.
	 * @param bool $new Le panneau s'ouvre sur une ligne neuve à Payé, après les règlements notés (« Noter le règlement »
	 * de la fiche d'un abonnement, `\pass\PassUi::getPayments()`).
	 * @param \pass\Payment $ePassPayment L'échéance que ce geste note (`\pass\PaymentLib::getNextPayment()`) : le panneau
	 * porte sa date et son montant, à la place du montant de la vente ou de la facture, qui est celui de tout
	 * l'abonnement. « Ne sera pas payée », qui marque la pièce entière, n'y est pas proposé.
	 */
	public function getPaymentForm(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, \Collection $cInvoiceDeposit, ?float $paymentNext = NULL, array $paymentSteps = [], bool $new = FALSE, \pass\Payment $ePassPayment = new \pass\Payment()): string {

		$form = new \util\FormUi();

		if($e instanceof \selling\Sale and $e['isAmapMembership']) {
			$neverPaid = s("Cette cotisation est actuellement enregistrée comme une cotisation qui ne sera pas payée, mais vous pouvez revenir sur votre choix.");
			$neverPaidConfirm = s("Vous allez indiquer que cette cotisation ne sera jamais payée. Voulez-vous continuer ?");
		} else if($e instanceof \selling\Sale) {
			$neverPaid = s("Cette vente est actuellement enregistrée comme une vente qui ne sera pas payée, mais vous pouvez revenir sur votre choix.");
			$neverPaidConfirm = s("Vous allez indiquer que cette vente ne sera jamais payée. Voulez-vous continuer ?");
		} else if($e instanceof \selling\Invoice) {
			$neverPaid = s("Cette facture est actuellement enregistrée comme une facture qui ne sera pas payée, mais vous pouvez revenir sur votre choix.");
			$neverPaidConfirm = s("Vous allez indiquer que cette facture ne sera jamais payée. Voulez-vous continuer ?");
		} else if($e instanceof \invoicing\Invoicing) {
			$neverPaid = s("Cette facture est actuellement enregistrée comme une facture qui ne sera pas payée, mais vous pouvez revenir sur votre choix.");
			$neverPaidConfirm = s("Vous allez indiquer que cette facture ne sera jamais payée. Voulez-vous continuer ?");
		}

		$h = $form->openAjax(self::getPrefix($e).':doUpdatePaymentCollection');

			$h .= $form->hidden('id', $e['id']);
			// Le panneau ouvert depuis la fiche d'un abonnement y rend la main (`PaymentPageLib::doUpdatePaymentCollection()`)
			$h .= $form->hidden('origin', GET('origin'));

			if($e['paymentStatus'] === \selling\Sale::NEVER_PAID) {
				$h .= $form->group(
					content: '<div class="util-block-info">'.$neverPaid.'</div>'
				);
			}

			// Le panneau d'une échéance ne propose pas ce geste, qui marque la pièce entière et laisse l'échéancier dû
			// (décidé le 2026-12-09) : il reste sur le panneau de la vente ou de la facture
			$never = ($ePassPayment->empty() and $e->acceptNeverPaid()) ? '<a data-ajax="'.self::getPrefix($e).':doUpdateNeverPaid" post-id="'.$e['id'].'" class="btn btn-outline-primary" data-confirm="'.$neverPaidConfirm.'">'.s("Ne sera pas payée").'</a>' : '';

			if($ePassPayment->notEmpty()) {

				$title = s("Échéance du {date}, {amount}", ['date' => \util\DateUi::numeric($ePassPayment['dueAt'], \util\DateUi::DATE), 'amount' => \util\TextUi::money($ePassPayment['amount'])]);

			} else if($e instanceof \selling\Sale) {

				if($e['priceIncludingVat'] !== NULL) {
					$title = $e['isAmapMembership'] ?
						s("Cotisation de {value}", \util\TextUi::money($e['priceIncludingVat'])) :
						s("Vente de {value}", \util\TextUi::money($e['priceIncludingVat']));
				} else {
					$title = $e['isAmapMembership'] ? s("Cotisation") : s("Vente");
				}

			} else if(
				$e instanceof \invoicing\Invoicing or
				$e instanceof \selling\Invoice
			) {
				$title = s("Facture de {value}", \util\TextUi::money($e['priceIncludingVat']));
			}

			$h .= $form->group(content: \main\DesignUi::getTitle('h4', $title, $never));

			if($cInvoiceDeposit->notEmpty()) {

				$h .= $form->group(
					s("Acomptes"),
					new \selling\InvoiceUi()->getDepositsBlock($cInvoiceDeposit)
				);

				$h .= $form->group(content: \main\DesignUi::getTitle('h4', s("Net à payer de {value}", \util\TextUi::money($e['netPriceIncludingVat']))));

			}

			$h .= $this->update($e, $e['cPayment'], $e['cPaymentMethod'], $paymentNext, $paymentSteps, $new);

		$h .= $form->close();

		return $h;

	}

	public function update(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, \Collection $cPayment, \Collection $cMethod, ?float $paymentNext = NULL, array $paymentSteps = [], bool $new = FALSE): string {

		if($e instanceof \invoicing\Invoicing) {
			if($e['invoice']->empty()) {
				$eStructure = \structure\Structure::getConnected();
				$eCustomer = new \selling\Customer();
			} else {
				$eStructure = $e['invoice']['structure'];
				$eCustomer = $e['invoice']['customer'];
			}
		} else {
			$eStructure = $e['structure'];
			$eCustomer = $e['customer'];
		}

		$netAmount = self::getNetAmount($e);

		$form = new \util\FormUi();
		$position = 0;

		// Une carte bancaire par Stripe que le client n'a pas payée ne compte pas dans le total (`Payment.recalculate()`)
		if($cPayment->notEmpty() and self::isOnlineWaiting($cPayment->first())) {
			$paymentAmount = 0.0;
		} else if(
			$cPayment->empty() or
			$cPayment->first()['status'] === Payment::NOT_PAID
		) {
			$paymentAmount = $netAmount;
		} else {
			$paymentAmount = $e['paymentAmount'];
		}

		if($cPayment->empty() and $paymentNext !== NULL) {
			$paymentAmount = $paymentNext;
		}

		// Un règlement choisi sans être réglé (« Choisir », Non payé), encore modifiable, est celui qu'on note : une ligne neuve après lui ferait
		// deux lignes, que l'enregistrement passe toutes deux à Payé (`PaymentTransactionLib::prepare()`). Seul Stripe dit
		// payée une carte en ligne : elle garde son état, et le règlement se note sur une ligne neuve
		$notePending = (
			$new and
			$cPayment->count() === 1 and
			$cPayment->first()['status'] === Payment::NOT_PAID and
			$cPayment->first()->acceptUpdate() and
			self::isOnlineWaiting($cPayment->first()) === FALSE
		);

		if($notePending) {
			$paymentAmount = $paymentNext ?? $netAmount;
		}

		// La ligne neuve qui suit les règlements notés porte le montant de l'échéance suivante, ou le reste à régler,
		// comme celle qu'ajoute « Ajouter un autre paiement » (`Payment.add()`)
		$amountNew = NULL;

		if($new and $cPayment->notEmpty() and $notePending === FALSE) {

			$amountNew = $paymentNext ?? (($netAmount !== NULL and $netAmount > $paymentAmount) ? round($netAmount - $paymentAmount, 2) : NULL);

			if($amountNew !== NULL) {
				$paymentAmount = round($paymentAmount + $amountNew, 2);
			}

		}

		$isBalanced = ($netAmount === $paymentAmount);

		$h = '<div id="payment-update-wrapper">';

			$h .= '<div id="payment-update-list" data-balanced="'.($isBalanced ? '1' : '0').'">';

				foreach($cPayment as $ePayment) {

					if($notePending) {
						$ePayment = clone $ePayment;
						$ePayment['status'] = Payment::PAID;
						$ePayment['amountIncludingVat'] = $paymentAmount;
						$ePayment['paidAt'] = \Clock::date();
					}

					$h .= $this->getUpdateListPayment($form, $e, $ePayment, $position++, $cMethod, $netAmount);

				}

				if($new and $cPayment->notEmpty() and $notePending === FALSE) {

					$h .= $this->getUpdatePayment($form, $e, new Payment([
						'status' => Payment::PAID,
						'amountIncludingVat' => $amountNew,
						'structure' => $eStructure,
						'customer' => $eCustomer,
						'method' => new Method(),
						'paidAt' => \Clock::date(),
						'externalId' => NULL,
						'updatable' => TRUE,
						'locked' => FALSE,
						'closed' => FALSE
					]), $position++, $cMethod);

				}

				if($cPayment->empty()) {

					$h .= $this->getUpdatePayment($form, $e, new Payment([
						'status' => $new ? Payment::PAID : Payment::NOT_PAID,
						'amountIncludingVat' => $paymentNext ?? $netAmount,
						'structure' => $eStructure,
						'customer' => $eCustomer,
						'method' => new Method(),
						'paidAt' => \Clock::date(),
						'externalId' => NULL,
						'updatable' => TRUE,
						'locked' => FALSE,
						'closed' => FALSE
					]), $position++, $cMethod);

				}

			$h .= '</div>';

			$h .= '<div id="payment-update-total" class="util-block '.($isBalanced ? '' : 'payment-update-total-error').'" data-position="'.$position.'" data-value="'.$paymentAmount.'" data-target="'.$netAmount.'"'.(($paymentSteps === []) ? '' : ' data-steps="'.encode(json_encode($paymentSteps)).'"').'>';
				$h .= $form->group(
					s("Montant total renseigné"),
					'<b class="font-xl">'.\Asset::icon('exclamation-circle').'<span id="payment-update-amount">'.\util\TextUi::number($paymentAmount).'</span><span id="payment-update-target"> / '.\util\TextUi::number($netAmount).'</span> €</b>'
				);
			$h .= '</div>';

			$h .= '<div id="payment-update-new" data-position="'.$position.'">';
				$h .= $this->getUpdatePayment($form, $e, new Payment([
					'structure' => $eStructure,
					'customer' => $eCustomer,
					'method' => new Method(),
					'amountIncludingVat' => NULL,
					'status' => Payment::PAID,
					'paidAt' => \Clock::date(),
					'externalId' => NULL,
					'updatable' => TRUE,
					'locked' => FALSE,
					'closed' => FALSE
				]), '', $cMethod);
			$h .= '</div>';

			// Les boutons vivent dans la zone, que l'envoi au TPE remplace par les règlements envoyés, sans eux
			$h .= $form->group(
				content: \main\DesignUi::getActionBar(
					$form->submit(s("Enregistrer")),
					'<a class="btn btn-outline-primary" onclick="Payment.add()">'.\Asset::icon('plus-circle').' '.s("Ajouter un autre paiement").'</a>'
				)
			);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le choix entre les transactions SumUp libres du montant et du jour d'une carte SumUp déclarée payée
	 * (`PaymentTransactionLib::prepare()`), rendu sur sa ligne.
	 */
	public function getTransactions(Payment $ePayment): string {

		$form = new \util\FormUi();

		$transactions = [];

		foreach($ePayment['transactions'] as $transaction) {
			$transactions[$transaction['paymentExternalId']] = s("{amount} à {time}", [
				'amount' => \util\TextUi::money($transaction['amount']),
				'time' => \util\DateUi::numeric($transaction['date'], \util\DateUi::TIME_HOUR_MINUTE),
			]);
		}

		return $form->group(
			s("Transaction SumUp"),
			$form->radios('transaction['.$ePayment['position'].']', $transactions, attributes: ['required' => TRUE])
		);

	}

	protected function getUpdateListPayment(\util\FormUi $form, \selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, Payment $ePayment, int $position, \Collection $cMethod, ?float $netAmount): string {

		if(
			$ePayment['status'] === Payment::NOT_PAID and
			$ePayment['amountIncludingVat'] === NULL
		) {
			$ePayment['amountIncludingVat'] = $netAmount;
			$ePayment['paidAt'] = $e['paidAtDefault'];
		}

		// Pour récupérer les champs
		if($e instanceof \invoicing\Invoicing) {
			if($e['invoice']->notEmpty()) {
				$ePayment['customer'] = $e['invoice']['customer'];
			} else {
				$ePayment['customer'] = new \selling\Customer();
			}
		} else {
			$ePayment['customer'] = $e['customer'];
		}

		return $this->getUpdatePayment($form, $e, $ePayment, $position, $cMethod);

	}

	// Une carte bancaire par Stripe que le client n'a pas encore payée : seul Stripe la dit payée
	private static function isOnlineWaiting(Payment $ePayment): bool {

		return (
			$ePayment->exists() and
			$ePayment['method']->notEmpty() and
			$ePayment['method']['fqn'] === MethodLib::ONLINE_CARD and
			$ePayment['status'] !== Payment::PAID
		);

	}

	private static function getNetAmount(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e): ?float {

		// Ce que les règlements doivent atteindre, contre quoi `PaymentTransactionLib::recalculate()` les juge : le total d'un
		// avoir émis est positif, comme la plateforme le rend, et ses règlements négatifs, comme son net
		if($e instanceof \invoicing\Invoicing) {
			return $e->getRequiredAmount();
		} else if($e instanceof \selling\Invoice) {
			return $e['netPriceIncludingVat'];
		} else {
			return $e['priceIncludingVat'];
		}

	}

	protected function getUpdatePayment(\util\FormUi $form, \selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, Payment $ePayment, int|string $position, \Collection $cMethod): string {

		$ePayment->expects([
			'structure', 'customer',
			'updatable', 'locked', 'closed'
		]);

		// Le `clone` d'une `Collection` garde le même contenu : le mode propre à ce règlement, ajouté ci-dessous, entrerait
		// aussi dans la liste des lignes suivantes et de la ligne ajoutée, qui proposeraient alors la carte en ligne
		$ePayment['cMethod'] = $cMethod->find();
		$ePayment->setElement($e);

		// Le moyen de paiement a été désactivé
		if(
			$ePayment['method']->notEmpty() and
			$ePayment['cMethod']->offsetExists($ePayment['method']['id']) === FALSE
		) {
			$ePayment['cMethod'][$ePayment['method']['id']] = $ePayment['method'];
			$ePayment['cMethod']->sort('name');
		}

		if($ePayment->acceptUpdate() === FALSE) {
			return $this->getNotUpdatablePayment($form, $e, $ePayment, $position);
		}

		// Une carte bancaire par Stripe que le client n'a pas payée n'a ni montant ni date tant qu'elle garde ce mode :
		// `prepare()` les efface (payment.css)
		$h = '<div class="payment-update util-block'.(self::isOnlineWaiting($ePayment) ? ' payment-update-online-waiting' : '').'">';
			$h .= $form->group(
				content: \main\DesignUi::getActionBar(
					'<h5>'.s("Paiement n°{value}", '<span class="payment-update-counter"></span>').'</h5>',
					'<a onclick="Payment.delete(this)" class="btn btn-only-icon btn-outline-primary btn-sm payment-update-action">'.\Asset::icon('x-lg').'</a>'
				),
				attributes: ['class' => 'payment-update-title']
			);
			$h .= $form->hidden('payment['.$position.']', $ePayment->exists() ? $ePayment['id'] : '');

			$h .= $form->dynamicGroup($ePayment, 'method['.$position.']');
			// Seul Stripe dit payée une carte en ligne (décidé le 2026-12-02), et `prepare()` refuse tout changement de son
			// état : tant que la ligne garde ce mode, il se lit sur chaque ligne, même à plusieurs règlements, à la place
			// de l'interrupteur, qui revient avec un autre mode (payment.css)
			if(
				$ePayment->exists() and
				$ePayment['method']->notEmpty() and
				$ePayment['method']['fqn'] === MethodLib::ONLINE_CARD
			) {

				$status = self::getPaymentStatusBadgeByStatus($ePayment['status'], NULL, FALSE, NULL);

				if($ePayment['status'] !== Payment::PAID) {
					$status .= '<div class="util-annotation">'.s("Le client n'a pas encore payé en ligne.").'</div>';
				}

				$h .= '<div class="payment-update-online-status">';
					$h .= $form->group(PaymentUi::p('status')->label, $status);
				$h .= '</div>';

			}
			$h .= '<div class="payment-update-status">';
				$h .= $form->dynamicGroup($ePayment, 'status['.$position.']');
			$h .= '</div>';
			$h .= $form->group(
				PaymentUi::p('amountIncludingVat')->label,
				'<div class="payment-update-amount">'.
					$form->dynamicField($ePayment, 'amountIncludingVat['.$position.']').
					'<a onclick="Payment.magic(this)" class="btn btn-only-icon btn-outline-primary payment-update-magic">'.\Asset::icon('magic').'</a>'.
				'</div>'
			);
			$h .= $form->dynamicGroup($ePayment, 'paidAt['.$position.']');

			// Un refus du règlement entier (`payment[<position>]`) ne désigne aucun de ses champs. Posé sur le bloc, le
			// wrapper ferait mettre par `Lime.Alert.showErrors()` tous les champs en erreur et le message dans la colonne
			// des libellés. Il s'écrit ici, sur toute la largeur du bloc.
			$h .= '<div data-wrapper="payment['.$position.']"></div>';

			// Le choix d'une transaction SumUp, quand plusieurs conviennent, se rend ici (`PaymentPageLib::respondTransactions()`)
			$h .= '<div data-transaction="transaction['.$position.']"></div>';

			$wallet = '<div class="payment-update-wallet util-block-info">';
				$wallet .= '<h3>'.s("Le montant de ce règlement sera imputé à la cagnotte du client").'</h3>';
				$wallet .= '<p>'.s("Assurez-vous que votre saisie soit correcte, car elle ne sera pas annulable après enregistrement.").'</p>';
			$wallet .= '</div>';

			$h .= $form->group(content: $wallet);

		$h .= '</div>';

		return $h;

	}

	protected function getNotUpdatablePayment(\util\FormUi $form, \selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, Payment $ePayment, int|string $position): string {

		$isDeletable = $ePayment->acceptDelete();

		$h = '<div class="payment-update util-block">';

			$name = '<h5>';
				$name .= s("Paiement n°{value}", '<span class="payment-update-counter"></span>');
				if($isDeletable === FALSE) {
					$name .= '  '.\Asset::icon('lock-fill');
				}
			$name .= '</h5>';

			$title = \main\DesignUi::getActionBar(
				$name,
				$isDeletable ? '<a data-ajax="/payment/payment:doDelete" post-id="'.$ePayment['id'].'" class="payment-update-delete btn btn-outline-danger" data-confirm="'.s("Voulez-vous vraiment supprimer ce paiement ?").'">'.s("Supprimer").'</a>' : ''
			);

			$h .= $form->group(
				content: $title,
				attributes: ['class' => 'payment-update-title']
			);

			// Pour les calculs JS
			$h .= $form->hidden('amountIncludingVat['.$position.']', $ePayment['amountIncludingVat']);

			$h .= $form->group(
				PaymentUi::p('method')->label,
				encode($ePayment['method']['name']).
				$this->getExternallyLinked($e, $ePayment)
			);

			$h .= $form->group(
				PaymentUi::p('amountIncludingVat')->label,
				\util\TextUi::money($ePayment['amountIncludingVat'])
			);

			if($ePayment['paidAt'] !== NULL) { // Bug historique de paiements sans date de paiement.

				$h .= $form->group(
					PaymentUi::p('paidAt')->label,
					\util\DateUi::numeric($ePayment['paidAt'])
				);

			}

			if(
				$ePayment['source'] === Payment::INVOICE and
				$ePayment['invoiceProfile'] === Payment::DEPOSIT
			) {

				$eInvoice = $ePayment['invoice'];

				$h .= $form->group(
					s("Facture d'acompte"),
					s("{value} du {date}", ['value' =>  '<a href="'.\selling\InvoiceUi::url($eInvoice).'" class="btn btn-sm btn-outline-primary">'.encode(\selling\InvoiceUi::getNumber($eInvoice)).'</a>', 'date' => \util\DateUi::numeric($eInvoice['date'])])
				);

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'encaissement chez le prestataire qui fige le règlement (`Payment::isExternallyLinked()`), nommé d'après ce que
	 * chaque origine écrit toujours : l'envoi réussi pour le TPE, la session de paiement (`onlineCheckoutId`) pour un
	 * paiement en ligne, lien ou boutique, que le pointage du cahier SumUp ne pose jamais. Un lien Stripe et la
	 * boutique ne se distinguent pas, Stripe ne rendant pour les deux qu'une session. Une facture reçue ne passe
	 * pas au TPE.
	 */
	protected function getExternallyLinked(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e, Payment $ePayment): string {

		if($ePayment->isExternallyLinked() === FALSE) {
			return '';
		}

		$fqn = $ePayment['method']['fqn'];

		if(
			$e instanceof \invoicing\Invoicing === FALSE and
			$ePayment->hasTerminalCheckout()
		) {
			$label = TerminalUi::getPaid($ePayment);
		} else if($fqn === MethodLib::SUMUP_CARD and $ePayment['onlineCheckoutId'] !== NULL) {
			$label = s("Payé en ligne avec SumUp");
		} else if(in_array($fqn, [MethodLib::SUMUP_CARD, MethodLib::CARD], TRUE)) {
			$label = s("Rapproché d'une transaction SumUp");
		} else if($fqn === MethodLib::ONLINE_CARD and $ePayment['amountIncludingVat'] < 0.0) {
			$label = s("Remboursé avec Stripe");
		} else if($fqn === MethodLib::ONLINE_CARD) {
			$label = s("Payé en ligne avec Stripe");
		} else {
			return '';
		}

		return '<div class="util-annotation">'.$label.'</div>';

	}

	private static function getPrefix(\selling\Sale|\selling\Invoice|\invoicing\Invoicing $e): string {

		if($e instanceof \selling\Sale) {
			return '/selling/sale';
		} else if($e instanceof \selling\Invoice) {
			return '/selling/invoice';
		} else if($e instanceof \invoicing\Invoicing) {
			$eStructure = \structure\Structure::getConnected();
			return '/'.$eStructure['id'].'/invoicing/invoicing';
		}

	}

}
