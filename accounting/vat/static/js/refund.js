/**
 * Le panneau de la demande de remboursement de crédit de TVA.
 *
 * Aucune règle ici : un champ quitté est renvoyé au serveur, qui construit la demande et répond par les refus
 * du framework. Seuls les champs déjà quittés sont contrôlés, pour qu'un refus n'apparaisse jamais sur un
 * champ qu'on n'a pas encore rempli, ni pendant la frappe.
 */
class VatRefund {

	static delay = 300;

	/**
	 * Le montant de la case part avec l'ouverture : le formulaire ne l'a peut-être pas encore sauvegardé.
	 */
	static open(link) {

		const field = qs('.vat-cerfa-form [name="'+ link.dataset.field +'"]');
		const amount = (field === null) ? '' : '&amount='+ Math.round(parseFloat(field.value || 0));

		new Ajax.Query()
			.method('get')
			.url(link.dataset.url + amount)
			.fetch();

	}

	static init(form) {

		form.touched = new Set();
		form.timer = null;

		form.addEventListener('focusout', e => VatRefund.touch(form, e.target));
		form.addEventListener('input', () => VatRefund.schedule(form));
		form.addEventListener('change', e => VatRefund.change(form, e.target));

		// Les événements de la liste à suggestions ne remontent pas (framework/util/static/js/form.js) : écoutés en capture
		form.addEventListener('autocompleteSelect', e => VatRefund.selectBankAccount(form, e.detail), true);
		form.addEventListener('autocompleteUpdate', () => VatRefund.selectBankAccount(form, null), true);

		// Tous les champs visibles sont quittés au moment d'enregistrer : la réponse du serveur porte alors
		// tous les refus, et les contrôles suivants doivent les garder. Sur le clic et non sur submit, que
		// form.js arrête au document ; le navigateur clique aussi le bouton quand Entrée soumet le formulaire.
		form.addEventListener('click', e => {

			if(e.target.closest('[type="submit"]') === null) {
				return;
			}

			form.qsa('[data-wrapper]', node => {
				if(node.closest('.hide') === null) {
					VatRefund.getNames(node).forEach(name => form.touched.add(name));
				}
			});

		});

	}

	static getNames(node) {
		return node.dataset.wrapper.split(' ').filter(name => name !== '');
	}

	static getName(field) {
		return field.dataset.autocompleteField || field.name;
	}

	static touch(form, field) {

		const name = VatRefund.getName(field);

		// Choisir une situation fait apparaître sa date : son refus attend qu'on ait quitté la date
		if(!name || name === 'refundEvent') {
			return;
		}

		form.touched.add(name);
		VatRefund.schedule(form);

	}

	static change(form, field) {

		const bank = form.qs('[name="refundMethod"]:checked')?.value === 'bank';
		const event = form.qs('[name="refundEvent"]').value !== '';

		form.qs('[data-refund="bank"]').classList.toggle('hide', bank === false);
		form.qs('[name="refundEventDate"]').classList.toggle('hide', event === false);

		if(field.name === 'refundEvent' || field.name === 'refundMethod') {
			VatRefund.schedule(form);
		}

	}

	static selectBankAccount(form, detail) {

		const known = form.qs('#vat-refund-iban-known');
		const iban = (detail === null) ? null : (detail.iban ?? null);

		known.innerHTML = (iban === null) ? '' : 'IBAN '+ iban;
		known.classList.toggle('hide', iban === null);

		form.qs('[data-refund="iban"]').classList.toggle('hide', detail === null || iban !== null);

	}

	static schedule(form) {

		if(form.touched.size === 0) {
			return;
		}

		clearTimeout(form.timer);
		form.timer = setTimeout(() => VatRefund.check(form), VatRefund.delay);

	}

	/**
	 * Le corps du panneau sert de contexte, et non le formulaire : le contexte pose un verrou, et celui du
	 * formulaire ferait échouer « Enregistrer la demande » cliqué pendant un contrôle.
	 */
	static check(form) {

		const body = new FormData(form);
		form.touched.forEach(name => body.append('touched[]', name));

		try {

			new Ajax.Query(form.qs('.panel-body'))
				.method('post')
				.url(form.dataset.checkUrl)
				.body(body)
				.fetch()
				.catch(() => {});

		} catch(e) {
			// Un contrôle encore en cours tient le verrou : le suivant partira au prochain champ quitté
		}

	}

	/**
	 * Le montant vient d'être recopié dans la case : le formulaire se recalcule comme après une saisie.
	 */
	static saved() {

		qs('.vat-cerfa-form', form => {
			VatCerfa.markOverrides(form);
			VatCerfa.schedule(form);
		});

	}

}
