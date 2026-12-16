<?php
namespace payment;

class PaymentUi {

	public static function getList(\Collection $cPayment): array {

		$payments = [];

		foreach($cPayment as $ePayment) {

			if($ePayment['method']->empty()) {
				continue;
			}

			$payments[] = encode($ePayment['method']['name']);

		}

		return $payments;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Payment::model()->describer($property, [
			'method' => s("Mode de règlement"),
			'status' => s("État du paiement"),
			'paidAt' => s("Date de paiement"),
			'amountIncludingVat' => s("Montant réglé"),
		]);

		switch($property) {

			case 'paidAt' :
				$d->field = function(\util\FormUi $form, Payment $e, string $property, \PropertyDescriber $d) {

					$referenceDate = $e->getElement()->getReferenceDate();

					if(
						($e['status'] === Payment::NOT_PAID or $e->exists() === FALSE) and
						($referenceDate === NULL or $referenceDate < \Clock::date())
					) {
						$default = NULL;
					} else {
						$default = $e['paidAt'];
					}

					$h = '<div class="payment-field-paid-at">';

						$h .= '<div class="payment-field-paid-at-input">';
							$h .= $form->date($d->name, $default);
						$h .= '</div>';

						if($default === NULL) {

							$buttons = $form->button(s("Aujourd'hui").' '.\util\DateUi::numeric(\Clock::date()), ['class' => 'btn btn-outline-primary', 'onclick' => 'Payment.setPaidAt(this, "'.\Clock::date().'")']);

							if($referenceDate !== NULL) {
								$buttons .= $form->button(s("Le jour de la vente").' '.\util\DateUi::numeric($referenceDate), ['class' => 'btn btn-outline-primary', 'onclick' => 'Payment.setPaidAt(this, "'.$referenceDate.'")']);
							}

							$buttons .= $form->button(s("Un autre jour"), ['class' => 'btn btn-outline-primary', 'onclick' => 'Payment.setPaidAt(this, "")']);

							$h .= '<div class="payment-field-paid-at-selector flex-buttons">'.$buttons.'</div>';

						}

					$h .= '</div>';

					return $h;


				};
				break;

			case 'method' :
				$d->values = fn(Payment $e) => \payment\MethodUi::getValuesByCustomer($e['cMethod'] ?? $e->expects(['cMethod']), $e['customer']);
				break;

			case 'status' :
				$d->values = [
					\selling\Sale::PAID => s("Payé"),
					\selling\Sale::NOT_PAID => s("Non payé"),
					\selling\Sale::PARTIAL_PAID => s("Payé partiellement"),
					\selling\Sale::OVERPAID => s("Trop-perçu"),
					\selling\Sale::FAILED => s("Paiement en échec"),
					\selling\Sale::NEVER_PAID => s("Ne sera pas payé"),
				];
				$d->field = 'switch';
				$d->attributes = [
					'labelOn' => $d->values[\selling\Sale::PAID],
					'labelOff' => $d->values[\selling\Sale::NOT_PAID],
					'valueOn' => \selling\Sale::PAID,
					'valueOff' => \selling\Sale::NOT_PAID,
				];
				break;

			case 'amountIncludingVat' :
				$d->type = 'float';
				$d->unit = fn(\util\FormUi $form, $e) => $e['structure']->conf()['hasVat'] ? s("€ TTC") : s("€");
				// Le champ montre le montant en centimes, comme le titre et le total du panneau : 17.6 s'y lirait « 17,6 »
				$d->default = fn(Payment $e) => ($e['amountIncludingVat'] === NULL) ? NULL : number_format($e['amountIncludingVat'], 2, '.', '');
				$d->attributes = [
					'onfocus' => 'this.select()',
				];
				// Une vente se règle en plusieurs moyens de paiement : la feuille dit lequel on modifie
				$d->quickTitle = fn(Payment $e) => $e['method']->empty() ? NULL : $e['method']['name'];
				break;

			case 'accountingDifference' :
				$d->values = [
					Payment::AUTOMATIC => s("Écriture de régularisation créée automatiquement"),
					Payment::NOTHING => s("Ne créer aucune écriture"),
				];
				$d->required = TRUE;
				break;
		}

		return $d;
	}
}
