<?php
namespace pass;

/**
 * Ce que pass ajoute au PDF des factures d'une souscription (`\selling\PdfUi`) :
 * - sur la facture d'acompte, son avoir et la facture finale, les produits de l'abonnement
 *   (`PassLib::getInvoiceContent()`), que `\selling\SaleLib::fillForInvoice()` pose en `passContent`, et le hors
 *   taxes de chaque taux ;
 * - sur l'avoir de livraisons annulées, les produits et les livraisons qu'il retire (`PassLib::getCreditNoteContent()`),
 *   posés de même, et le hors taxes de chaque taux ;
 * - sur la finale seule, les règlements qu'elle constate (`getPaymentsReceived()`).
 * Une facture hors abonnement ne porte rien de pass.
 */
class InvoiceUi {

	/**
	 * Les colonnes du tableau des produits, en hors taxes quel que soit l'affichage de la vente : le prix unitaire
	 * que la facture doit porter est hors taxes (CGI, annexe II, art. 242 nonies A, I, 8°).
	 */
	public static function getContentHeader(bool $hasVat): string {

		$h = '<thead>';
			$h .= '<tr>';
				$h .= '<td class="pdf-document-item-header">'.s("Désignation").'</td>';
				$h .= '<td class="pdf-document-item-header"></td>';
				$h .= '<td class="pdf-document-item-header pdf-document-number">'.s("Quantité").'</td>';
				$h .= '<td class="pdf-document-item-header pdf-document-unit-price">'.s("Prix unitaire").'<br/>('.s("HT").')</td>';
				$h .= '<td class="pdf-document-item-header pdf-document-price">'.s("Montant").'<br/>('.s("HT").')</td>';
				if($hasVat) {
					$h .= '<td class="pdf-document-item-header pdf-document-vat">'.s("TVA").'</td>';
				}
			$h .= '</tr>';
		$h .= '</thead>';

		return $h;

	}

	/**
	 * Le nom de l'offre, sous lequel les dates de livraison déterminées à l'émission (CGI, annexe II,
	 * art. 242 nonies A, I, 10°) : toutes celles d'une offre à dates, une livraison annulée marquée comme telle
	 * (décidé le 2026-12-10), et celles des livraisons faites d'un carnet. La facture d'acompte désigne la commande,
	 * par sa première et sa dernière date.
	 *
	 * L'avoir d'acompte désigne la commande sans ses dates : il retire l'acompte entier, pas une livraison, et la
	 * facture d'acompte qu'il cite porte la période. Des dates relues au jour de l'avoir, une livraison décalée depuis,
	 * lui feraient dire autre chose que la pièce qu'il corrige (décidé le 2026-12-10).
	 */
	public static function getContentOffer(array $content, string $profile, int $columns, bool $isCreditNote = FALSE): string {

		$deliveries = $content['deliveries'];

		if($isCreditNote) {

			$details = p("Commande de {value} livraison", "Commande de {value} livraisons", $deliveries);

		} else if($content['eOffer']['type'] === Offer::DATES and $content['dates'] !== []) {

			$dates = array_map(fn(string $date) => \util\DateUi::numeric($date), $content['dates']);

			$details = match($profile) {
				\selling\Invoice::DEPOSIT => p("Commande de {value} livraison le {first}", "Commande de {value} livraisons du {first} au {last}", $deliveries, ['first' => $dates[0], 'last' => end($dates)]),
				\selling\Invoice::FINAL => p("{value} livraison, le {dates}", "{value} livraisons, les {dates}", count($dates), ['dates' => self::getList(array_map(
					fn(string $date) => in_array($date, $content['datesCanceled'], TRUE) ? s("{date} annulée", ['date' => \util\DateUi::numeric($date)]) : \util\DateUi::numeric($date),
					$content['dates']
				))]),
			};

		} else if($profile === \selling\Invoice::FINAL and $content['datesDone'] !== []) {

			$dates = array_map(fn(string $date) => \util\DateUi::numeric($date), $content['datesDone']);

			$details = p("{value} livraison", "{value} livraisons", $deliveries).', '.p("dont {value} faite le {dates}", "dont {value} faites les {dates}", count($dates), ['dates' => self::getList($dates)]);

		} else {

			$details = match($profile) {
				\selling\Invoice::DEPOSIT => p("Commande de {value} livraison à dater", "Commande de {value} livraisons à dater", $deliveries),
				\selling\Invoice::FINAL => p("{value} livraison à dater", "{value} livraisons à dater", $deliveries),
			};

		}

		$h = '<tr class="pdf-document-item pdf-document-item-main">';
			$h .= '<td colspan="'.$columns.'">';
				$h .= '<div class="pdf-document-product-header">';
					$h .= '<b>'.encode($content['eOffer']['name']).'</b>';
					$h .= '<div class="pdf-document-product-details">'.$details.'</div>';
				$h .= '</div>';
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Le nom de l'offre, sous lequel les livraisons que l'avoir retire, par la date qui était prévue : l'avoir se réfère à
	 * la facture de façon spécifique et non équivoque (CGI, art. 289, I, 5). Une livraison déplacée, avancée ou reculée,
	 * porte aussi sa date d'origine, la facture ayant pu s'imprimer avec l'une ou l'autre. Les dates disent ici ce que la
	 * pièce retire, et gardent la taille et la couleur des produits (décidé le 2026-12-10).
	 */
	public static function getContentCanceled(array $content, int $columns): string {

		$dates = [];

		foreach($content['cDeliveryCanceled'] as $eDelivery) {

			// Un carnet ne date une livraison que quand elle est faite
			if($eDelivery['date'] === NULL) {
				continue;
			}

			$date = self::getCanceledDate($eDelivery);

			$dates[] = ($eDelivery['date'] === $eDelivery['dateInitial']) ?
				$date :
				'<span style="white-space: nowrap">'.$date.'</span>';

		}

		$deliveries = $content['cDeliveryCanceled']->count();

		$h = '<tr class="pdf-document-item pdf-document-item-main">';
			$h .= '<td colspan="'.$columns.'">';
				$h .= '<div class="pdf-document-product-header">';
					$h .= '<b>'.encode($content['eOffer']['name']).'</b>';
					$h .= '<div>';
						if($dates === []) {
							$h .= p("{value} livraison annulée, sans date prévue", "{value} livraisons annulées, sans date prévue", $deliveries);
						} else {
							$h .= p("{value} livraison annulée, prévue le {dates}", "{value} livraisons annulées, prévues les {dates}", $deliveries, ['dates' => self::getList($dates)]);
						}
					$h .= '</div>';
				$h .= '</div>';
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * La note d'une ligne du XML de l'avoir (BT-127, `PassLib::getCreditNoteLines()`), qui désigne la livraison qu'elle
	 * retire par la date prévue, comme le PDF (`getContentCanceled()`) : l'avoir ne porte pas de date de livraison.
	 */
	public static function getDeliveryCanceledNote(Delivery $eDelivery): string {

		$eDelivery->expects(['date', 'dateInitial']);

		// Un carnet ne date une livraison que quand elle est faite
		if($eDelivery['date'] === NULL) {
			return s("Livraison annulée, sans date prévue");
		}

		return s("Livraison annulée, prévue le {date}", ['date' => self::getCanceledDate($eDelivery)]);

	}

	// La date prévue d'une livraison annulée, et celle d'origine quand elle a été déplacée
	private static function getCanceledDate(Delivery $eDelivery): string {

		$date = \util\DateUi::numeric($eDelivery['date']);

		if($eDelivery['date'] === $eDelivery['dateInitial']) {
			return $date;
		}

		return s("{date} (initialement le {dateInitial})", ['date' => $date, 'dateInitial' => \util\DateUi::numeric($eDelivery['dateInitial'])]);

	}

	/**
	 * Une ligne par produit. Sur la facture d'acompte et son avoir, les produits prennent le gris des lignes de détail,
	 * en positif : ils désignent la commande, et seul l'acompte est facturé, puis retiré.
	 */
	public static function getContentProducts(array $content, bool $detail, bool $hasVat): string {

		$h = '';
		$last = count($content['lines']) - 1;

		foreach($content['lines'] as $position => $line) {

			if($detail) {
				$h .= '<tr class="pdf-document-item pdf-document-item-detail">';
					$h .= '<td>'.\Asset::icon('chevron-right').' '.encode($line['name']).'</td>';
					$h .= '<td class="td-min-content"></td>';
			} else {
				$h .= '<tr class="pdf-document-item'.($position === $last ? ' pdf-document-item-last' : '').'">';
					$h .= '<td class="pdf-document-product">'.encode($line['name']).'</td>';
					$h .= '<td></td>';
			}

				$h .= '<td class="pdf-document-number">'.\product\UnitUi::getValue($line['quantity'], $line['unit'], TRUE).'</td>';
				$h .= '<td class="pdf-document-unit-price">'.\util\TextUi::money($line['unitPrice']).\product\UnitUi::getBy($line['unit'], short: TRUE).'</td>';
				$h .= '<td class="pdf-document-price">'.\util\TextUi::money($line['amount']).'</td>';
				if($hasVat) {
					$h .= '<td class="pdf-document-vat">'.\util\TextUi::pc($line['vatRate'], 2).'</td>';
				}
			$h .= '</tr>';

		}

		return $h;

	}

	/**
	 * Sous la commande, ce que la facture d'acompte facture : l'acompte reçu, en hors taxes, une ligne par taux. Ses
	 * montants sont ceux du total de la pièce, la commande n'en étant que la désignation (CGI, annexe II,
	 * art. 242 nonies A, I, 11°).
	 *
	 * Son avoir désigne ce qu'il retire, l'acompte de la facture qu'il cite, par la date et le moyen de son règlement
	 * (8°), en négatif. Pas par le règlement négatif de l'avoir, qui ne dit pas si de l'argent a été rendu : un chèque
	 * revenu impayé ou une saisie fausse n'ont rien rendu (`PassLib::cancelPayment()`). « Reçu » reprend ce que la
	 * facture d'acompte a affirmé.
	 */
	public static function getContentDeposit(\selling\Invoice $eInvoice, array $content): string {

		$eInvoice->expects(['cPayment', 'vatByRate', 'hasVat', 'creditNoteOf']);

		$h = '<tr class="pdf-document-item pdf-document-item-subtotal">';
			$h .= '<td class="pdf-document-product" colspan="4">'.s("Total HT de la commande").'</td>';
			$h .= '<td class="pdf-document-price">'.\util\TextUi::money($content['amount']).'</td>';
			if($eInvoice['hasVat']) {
				$h .= '<td></td>';
			}
		$h .= '</tr>';

		$received = [];

		if($eInvoice['creditNoteOf']->notEmpty()) {

			$ePaymentDeposit = $eInvoice['creditNoteOf']['depositPayment'];

			$received[] = s("Acompte annulé, reçu le {date} ({method})", ['date' => \util\DateUi::numeric($ePaymentDeposit['paidAt']), 'method' => encode($ePaymentDeposit['methodName'])]);

		} else {

			foreach($eInvoice['cPayment'] as $ePayment) {
				$received[] = s("Reçu {method} de {amount} le {date}", ['method' => encode($ePayment['methodName']), 'amount' => \util\TextUi::money($ePayment['amountIncludingVat']), 'date' => \util\DateUi::numeric($ePayment['paidAt'])]);
			}

		}

		$last = count($eInvoice['vatByRate']) - 1;

		// À plusieurs taux, le règlement ne s'imprime qu'une fois, et chaque taux détaille dessous sa part hors taxes :
		// répété sur chaque ligne de taux, il se lirait comme autant de règlements (décidé le 2026-12-10)
		if($last > 0) {
			$h .= '<tr class="pdf-document-item">';
				$h .= '<td class="pdf-document-product" colspan="'.($eInvoice['hasVat'] ? 6 : 5).'">'.implode(' / ', $received).'</td>';
			$h .= '</tr>';
		}

		foreach($eInvoice['vatByRate'] as $position => $vatByRate) {

			$h .= '<tr class="pdf-document-item'.($position === $last ? ' pdf-document-item-last' : '').'">';
				if($last > 0) {
					$h .= '<td class="pdf-document-product" colspan="4">'.s("Hors taxes à {rate}", ['rate' => \util\TextUi::pc($vatByRate['vatRate'], 2)]).'</td>';
				} else {
					$h .= '<td class="pdf-document-product" colspan="4">'.implode(' / ', $received).'</td>';
				}
				$h .= '<td class="pdf-document-price">'.\util\TextUi::money($vatByRate['amountExcludingVat']).'</td>';
				if($eInvoice['hasVat']) {
					$h .= '<td class="pdf-document-vat">'.\util\TextUi::pc($vatByRate['vatRate'], 2).'</td>';
				}
			$h .= '</tr>';

		}

		return $h;

	}

	/**
	 * Le hors taxes et la TVA de chaque taux (CGI, annexe II, art. 242 nonies A, I, 11°) : ceux de l'acompte sur la
	 * facture d'acompte, ceux de la commande sur la finale, qui la facture entière, ceux de l'avoir sur l'avoir.
	 */
	public static function getVatDistribution(\selling\Invoice $eInvoice): string {

		$eInvoice->expects(['hasVat', 'profile', 'vatByRate', 'passContent']);

		if($eInvoice['hasVat'] === FALSE) {
			return '';
		}

		$vatByRate = match($eInvoice['profile']) {
			\selling\Invoice::DEPOSIT => $eInvoice['vatByRate'],
			\selling\Invoice::FINAL => $eInvoice['passContent']['vatByRate'],
		};

		if($vatByRate === []) {
			return '';
		}

		$h = '<div class="pdf-document-vat-rates">';
			$h .= '<div>'.s("Taux TVA").'</div>';
			$h .= '<div>'.s("Total HT").'</div>';
			$h .= '<div>'.s("TVA").'</div>';
			foreach($vatByRate as ['vatRate' => $vatRate, 'amountExcludingVat' => $amountExcludingVat, 'vat' => $vat]) {
				$h .= '<div>'.\util\TextUi::pc($vatRate, 2).'</div>';
				$h .= '<div>'.\util\TextUi::money($amountExcludingVat).'</div>';
				$h .= '<div>'.\util\TextUi::money($vat).'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	private static function getList(array $values): string {

		$last = array_pop($values);

		return ($values === []) ? $last : s("{list} et {last}", ['list' => implode(', ', $values), 'last' => $last]);

	}

	/**
	 * Chaque règlement que la finale constate elle-même, un par ligne, quand il n'est pas du jour de la facture : la
	 * date de l'encaissement est alors une mention de la facture (CGI, annexe II, art. 242 nonies A). Un règlement
	 * d'acompte n'en est pas, il porte sa facture d'acompte, que la finale cite sous « Acomptes versés » ; un
	 * remboursement non plus.
	 */
	public static function getPaymentsReceived(\selling\Invoice $eInvoice): string {

		$eInvoice->expects(['cPayment', 'date']);

		if($eInvoice->isPassFinal() === FALSE) {
			return '';
		}

		$cPayment = $eInvoice['cPayment']->find(fn(\payment\Payment $ePayment) => (
			$ePayment['status'] === \payment\Payment::PAID and
			$ePayment['amountIncludingVat'] > 0.0 and
			$ePayment['paidAt'] !== $eInvoice['date']
		));

		if($cPayment->empty()) {
			return '';
		}

		$h = '<div class="pdf-document-deposits">';

			foreach($cPayment as $ePayment) {
				$h .= '<div class="pdf-document-deposit">';
					$h .= s("Reçu {method} de {amount} le {date}", ['method' => encode($ePayment['methodName']), 'amount' => \util\TextUi::money($ePayment['amountIncludingVat']), 'date' => \util\DateUi::numeric($ePayment['paidAt'])]);
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

}
?>
