document.delegateEventListener('input', '#payment-update-list input[name^="amount"]', function(e) {

	Payment.recalculate();

});

document.delegateEventListener('change', '#payment-update-list select[name^="method"]', function(e) {

	Payment.recalculate();

});

class Payment {

	static setPaidAt(target, date) {

		const context = target.firstParent('.payment-field-paid-at');
		const input = context.qs('.payment-field-paid-at-input input');

		input.value = date;
		context.qs('.payment-field-paid-at-selector').remove();

		if(date === '') {
			input.focus();
		}

	}

	static add() {


		const position = parseInt(qs('#payment-update-new').dataset.position);
		qs('#payment-update-new').dataset.position = position + 1;

		let h = qs('#payment-update-new').innerHTML;
		h = h.replaceAll('[]', '['+ position +']')

		// Le modèle garde ses identifiants : sans suffixe, chaque libellé de la ligne ajoutée viserait son champ dans le modèle
		h = h.replace(/(id|for)="(field-[^"]+)"/g, '$1="$2-'+ position +'"');

		qs('#payment-update-list').insertAdjacentHTML('beforeend', h);

		// On ajoute le montant manquant par défaut, borné à ce qui couvre l'échéance suivante d'un abonnement réglé en
		// plusieurs fois : la première que les règlements payés ne couvrent pas encore, une ligne laissée « Non payé »
		// ne réglant aucune échéance
		const unbalanced = this.getUnbalanced();
		const steps = qs('#payment-update-total').dataset.steps;
		const paid = this.getPaid();
		const step = (steps === undefined) ? undefined : JSON.parse(steps).find(value => value > paid);
		const amount = (step === undefined) ? unbalanced : Math.min(Math.round((step - paid) * 100) / 100, unbalanced);

		if(unbalanced !== 0.0) {
			qs('input[name="amountIncludingVat['+ position +']"]').value = amount;
			this.recalculate();
		}

	}

	static magic(target) {

		const unbalanced = this.getUnbalanced();

		if(unbalanced !== 0.0) {

			const input = target
				.firstParent('.payment-update-amount')
				.qs('input[name^="amountIncludingVat"]');

			const value = (input.value === '') ? 0 : Number(input.value);

			if(isNaN(value) === false) {
				input.value = (value + unbalanced).toFixed(2);
			}

			this.recalculate();

		}

	}

	// Une ligne figée n'a pas d'interrupteur : elle est réglée
	static getPaid() {

		let total = 0.0;

		qsa('#payment-update-list .payment-update', (payment) => {

			const status = payment.qs('input[name^="status"]');
			const amount = payment.qs('input[name^="amountIncludingVat"]');

			if(
				amount !== null &&
				amount.value !== '' &&
				(status === null || status.value !== 'not-paid')
			) {
				total += parseFloat(amount.value);
			}

		});

		return Math.round(total * 100) / 100;

	}

	static getUnbalanced() {

		const wrapper = qs('#payment-update-total');
		const balance = Number(wrapper.dataset.target) - Number(wrapper.dataset.value);

		if(isNaN(balance)) {
			return 0.0;
		} else {
			return Math.round(balance * 100) / 100;
		}

	}

	static recalculate() {

		const wrapperTotal = qs('#payment-update-total');
		const wrapperList= qs('#payment-update-list');

		let total = 0.0;

		// Une carte par Stripe que le client n'a pas payée ne compte pas tant qu'elle garde ce mode : l'enregistrement
		// efface son montant. Elle se reconnaît règlement par règlement, sans :has(), que Firefox 115 ESR refuse
		qsa('#payment-update-list .payment-update', (payment) => {

			if(
				payment.classList.contains('payment-update-online-waiting') &&
				payment.qs('option[data-fqn="online-card"]:checked') !== null
			) {
				return;
			}

			payment.qsa('input[name^="amount"]', (input) => {

				if(input.value !== '') {

					let value = input.value;
					total += parseFloat(value);
				}

			});

		});

		wrapperTotal.dataset.value = total;
		qs('#payment-update-amount').innerHTML = formatNumber(total);

		if(wrapperTotal.dataset.target != wrapperTotal.dataset.value) {
			wrapperTotal.classList.add('payment-update-total-error');
			wrapperList.dataset.balanced = '0';
		} else {
			wrapperTotal.classList.remove('payment-update-total-error');
			wrapperList.dataset.balanced = '1';
		}

	}

	static delete(target) {

		target.firstParent('.payment-update').remove();

		this.recalculate();

	}

}

/**
 * Le panneau qui crédite une cagnotte envoie le montant au TPE quand le moyen choisi y part : la date du paiement et
 * l'enregistrement (`payment-wallet-manual`) laissent la place au choix du TPE et à l'envoi (`payment-wallet-reader`),
 * et le formulaire part à l'adresse de l'envoi, gardée par le bouton (`data-url`). Tout autre moyen rend au formulaire
 * l'adresse qu'il portait à son rendu.
 */
class PaymentWalletReader {

	static refresh(node) {

		const form = node.closest('form');
		const send = form.qs('.payment-wallet-reader[data-method]');

		if(form.dataset.paymentWalletUrl === undefined) {
			form.dataset.paymentWalletUrl = form.getAttribute('data-ajax-form');
		}

		const isReader = (new FormData(form).get('method') === send.dataset.method);

		form.qsa('.payment-wallet-manual', group => group.classList.toggle('hide', isReader));
		form.qsa('.payment-wallet-reader', group => group.classList.toggle('hide', isReader === false));

		form.setAttribute('data-ajax-form', isReader ? send.dataset.url : form.dataset.paymentWalletUrl);

	}

}

document.delegateEventListener('change', '#wallet-create-body [name="method"]', function() {

	// Sans TPE connecté, le panneau ne propose pas l'envoi
	this.closest('form').qs('.payment-wallet-reader[data-method]', send => PaymentWalletReader.refresh(send));

});

document.addEventListener('navigation.wakeup', () => qs('#wallet-create-body .payment-wallet-reader[data-method]', send => PaymentWalletReader.refresh(send)));
