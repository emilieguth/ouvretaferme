<?php
namespace amap;

/**
 * Le panneau de l'historique des règlements d'un adhérent chez un producteur (`PaymentHistoryLib`), le
 * même pour le producteur et pour le bureau : ses chiffres, ce qui reste à venir par contrat, puis ses
 * lignes dans la table d'un historique de cagnotte (`payment\WalletUi::getHistoryTable()`), resserrée
 * pour ne pas défiler de côté au téléphone.
 */
class PaymentHistoryUi {

	/**
	 * L'adresse du panneau ; au bureau (`$forCollective`), elle porte son origine, qui réduit le panneau
	 * à la cagnotte même pour un membre du bureau qui est aussi dans l'équipe du producteur.
	 */
	public static function url(Producer $eProducer, \selling\Customer $eCustomer, bool $forCollective): string {
		return '/amap/subscriptionPayment:history?id='.$eProducer['id'].'&customer='.$eCustomer['id'].($forCollective ? '&origin=amap' : '');
	}

	public function getPanel(Producer $eProducer, \selling\Customer $eCustomer, array $history): \Panel {

		return new \Panel(
			id: 'panel-amap-payment-history',
			title: s("Historique des règlements {value}", \entry\IntentionUi::of(encode($eCustomer->getName()), lower: FALSE)),
			subTitle: encode($eProducer['producer']['name']),
			body: $this->getFigures($history).$this->getTable($history)
		);

	}

	/** Ce qui est à demander et le solde de la cagnotte, ceux de la ligne de l'adhérent dans le tableau. */
	protected function getFigures(array $history): string {

		$figures = [];

		if($history['ask'] > 0.0) {
			$figures[] = \main\DesignUi::getFigure(\util\TextUi::money($history['ask']), s("à demander"));
		}

		if($history['balance'] !== NULL) {
			$figures[] = \main\DesignUi::getFigure(\util\TextUi::money($history['balance']), s("dans la cagnotte"));
		}

		if($figures === []) {
			return '';
		}

		return \main\DesignUi::getFigures($figures, 'mb-2');

	}

	protected function getTable(array $history): string {

		if($history['upcoming'] === [] and $history['lines'] === []) {
			return '<div class="util-empty">'.s("Il n'y a encore aucun règlement à montrer pour cet adhérent.").'</div>';
		}

		$uiWallet = new \payment\WalletUi();

		$withBalance = $history['withBalance'];
		$withAuthor = $history['withAuthor'];
		$columns = 3 + (int)$withBalance + (int)$withAuthor;

		$rows = '';

		if($history['upcoming'] !== []) {

			$rows .= '<tr class="tr-title"><td colspan="'.$columns.'">'.s("À venir").'</td></tr>';

			foreach($history['upcoming'] as ['eSubscription' => $eSubscription, 'amount' => $amount]) {

				$rows .= $uiWallet->getHistoryRow(
					date: '',
					operation: encode($eSubscription['contract']['name']),
					details: [self::getDueModeLabel($eSubscription['dueMode'])],
					amount: -$amount,
					withBalance: $withBalance,
					balance: NULL,
					withAuthor: $withAuthor,
					eElementAuthor: new \user\User(),
					compact: TRUE,
					muted: TRUE
				);

			}

			if($history['lines'] !== []) {
				$rows .= '<tr class="tr-title"><td colspan="'.$columns.'">'.s("Jusqu'à aujourd'hui").'</td></tr>';
			}

		}

		foreach($history['lines'] as $line) {

			[$operation, $details] = $this->getOperation($line);

			$rows .= $uiWallet->getHistoryRow(
				date: \util\DateUi::smart($line['date'], strlen($line['date']) === 10 ? \util\DateUi::DATE : \util\DateUi::DATE_TIME),
				operation: $operation,
				details: $details,
				amount: $line['amount'],
				withBalance: $withBalance,
				balance: $line['balance'],
				withAuthor: $withAuthor,
				eElementAuthor: $line['eElementAuthor'],
				compact: TRUE,
				gear: ($line['kind'] === PaymentHistoryLib::SCHEDULED_PAID and $line['eSubscriptionPayment']->assertUnpay()) ? '<div>'.self::getUnpay($line['eSubscriptionPayment']).'</div>' : ''
			);

		}

		return $uiWallet->getHistoryTable($rows, $withBalance, $withAuthor, compact: TRUE);

	}

	/**
	 * Le libellé de la ligne et son annotation : les contrats qu'elle touche, puis le moyen du règlement
	 * ou ce que la ligne a de particulier. La description d'une ligne de cagnotte, que le producteur
	 * écrit, ne parait que de son côté (`PaymentHistoryLib::getWalletLines()` ne la garde pas au bureau).
	 *
	 * @return array{0: string, 1: string[]}
	 */
	protected function getOperation(array $line): array {

		$details = array_map(encode(...), $line['contracts']);

		switch($line['kind']) {

			case PaymentHistoryLib::WALLET :

				$eWallet = $line['eWallet'];

				$operation = match($eWallet['source']) {
					\payment\Wallet::INITIAL => s("Solde initial"),
					\payment\Wallet::IN_PAYMENT, \payment\Wallet::IN_GIFT_VOUCHER, \payment\Wallet::IN_MANUAL, \payment\Wallet::IN_OVERPAID => s("Cagnotte créditée"),
					\payment\Wallet::OUT_MANUAL, \payment\Wallet::OUT_PAYMENT, \payment\Wallet::OUT_OVERPAID => s("Cagnotte débitée"),
					\payment\Wallet::OUT_SALE => s("Distribution du {value}", DistributionUi::getDayInSentence($eWallet['sale']['deliveredAt'])),
					\payment\Wallet::OUT_INVOICE => s("Facture {value}", \selling\InvoiceUi::getNumber($eWallet['invoice']))
				};

				if(in_array($eWallet['source'], [\payment\Wallet::OUT_SALE, \payment\Wallet::OUT_INVOICE], TRUE)) {
					$details[] = s("Cagnotte");
				}

				if($eWallet['payment']->notEmpty()) {
					$details[] = encode($eWallet['payment']['methodName']);
				}

				if($eWallet['description'] !== NULL and $line['withDescription']) {
					$details[] = encode($eWallet['description']);
				}

				return [$operation, $details];

			case PaymentHistoryLib::WALLET_UNPAID :
				$details[] = s("à régler par la cagnotte");
				return [s("Distribution du {value}", DistributionUi::getDayInSentence($line['eSale']['deliveredAt'])), $details];

			case PaymentHistoryLib::SALE :
				if($line['total'] !== NULL) {
					$details[] = s("part d'une vente de {value}", \util\TextUi::money($line['total']));
				}
				return [s("Distribution du {value}", DistributionUi::getDayInSentence($line['date'])), $details];

			case PaymentHistoryLib::SALE_PAID :
				$details[] = encode($line['ePayment']['methodName']);
				if($line['total'] !== NULL) {
					$details[] = s("part d'un règlement de {value}", \util\TextUi::money($line['total']));
				}
				return [s("Payé à la distribution"), $details];

			case PaymentHistoryLib::INVOICE :

				$eInvoice = $line['eInvoice'];

				$operation = s("Facture {value}", '<a href="'.\selling\InvoiceUi::url($eInvoice).'">'.\selling\InvoiceUi::getNumber($eInvoice).'</a>');
				$operation .= ' '.\payment\PaymentTransactionUi::getPaymentStatusBadge($eInvoice, withOverpaid: TRUE);

				if($eInvoice['dueDate'] !== NULL) {
					$operation .= s(", échéance du {value}", DistributionUi::getDayInSentence($eInvoice['dueDate']));
				}

				if($line['total'] !== NULL) {
					$details[] = s("part d'une facture de {value}", \util\TextUi::money($line['total']));
				}

				return [$operation, $details];

			case PaymentHistoryLib::INVOICE_PAID :
				$details[] = encode($line['ePayment']['methodName']);
				if($line['total'] !== NULL) {
					$details[] = s("part d'un règlement de {value}", \util\TextUi::money($line['total']));
				}
				return [s("Facture {value} payée", \selling\InvoiceUi::getNumber($line['eInvoice'])), $details];

			case PaymentHistoryLib::SCHEDULED :
				return [s("Échéance du {value}", DistributionUi::getDayInSentence($line['eSubscriptionPayment']['dueAt'])), $details];

			case PaymentHistoryLib::SCHEDULED_PAID :
				return [s("Échéance du {value} réglée", DistributionUi::getDayInSentence($line['eSubscriptionPayment']['dueAt'])), $details];

		}

		throw new \UnsupportedException();

	}

	/** Le mode de règlement d'une souscription (`dueMode` de `SubscriptionPaymentLib`), dans l'annotation d'un rang « À venir ». */
	public static function getDueModeLabel(string $dueMode): string {

		return match($dueMode) {
			'sale' => s("À la distribution"),
			'invoice' => s("Sur facture"),
			'scheduled' => s("En échéances"),
			'wallet' => s("Cagnotte")
		};

	}

	/**
	 * La roue d'une échéance notée réglée, au bout de sa ligne : le producteur qui
	 * l'a notée par erreur l'annule (`page/subscriptionPayment.p.php`, `doUnpay`).
	 */
	protected static function getUnpay(SubscriptionPayment $eSubscriptionPayment): string {

		$items = '<a data-ajax="/amap/subscriptionPayment:doUnpay" post-id="'.$eSubscriptionPayment['id'].'" data-confirm="'.s("Annuler le règlement de cette échéance ? Elle sera de nouveau à demander.").'" class="dropdown-item">'.s("Annuler le règlement").'</a>';

		return \main\DesignUi::getGear($items, s("Échéance du {value}", DistributionUi::getDayInSentence($eSubscriptionPayment['dueAt'])), 'btn-sm');

	}

}
?>
