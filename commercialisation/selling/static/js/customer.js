// Le champ dont la liste propose « Ajouter un nouveau client » pour lui (`origin=field`), retenu quand la liste arrive : le clic sur
// le rang n'atteint pas le document dans la caisse, qui arrête tout lien pour le charger elle-même, et la liste qui nomme le champ
// est retirée avant la réponse de `customer:doCreate`. Une seule liste est ouverte à la fois, celle dont le rang est choisi. Le
// champ d'un formulaire qui relaie ses événements (`autocompleteDispatch`, la vente d'un panier) les envoie à ce formulaire : le
// champ se lit dans l'événement, pas dans sa cible (retour du 2026-12-06).
document.addEventListener('autocompleteSource', function(e) {

	if(e.detail.results.some(result => result.type === 'link' && result.link.includes('origin=field'))) {
		Customer.field = e.detail.input.id;
	}

}, {capture: true});

class Customer {

	static field = null;

	/**
	 * Le client que le panneau vient de créer, posé dans le champ qui l'a ouvert comme un choix de la recherche, ou
	 * ajouté à sa liste pour un champ multiple. Le formulaire du champ a pu se fermer entre-temps, et le client créé
	 * attend alors la prochaine recherche.
	 */
	static applyToField(value) {

		const input = (this.field === null) ? null : document.getElementById(this.field);

		if(input === null) {
			return;
		}

		AutocompleteField.apply(input, value);

	}

	static changeAddress(target) {

		target.firstParent('.customer-form-address').qsa('.form-control-address input', (node) => node.value = '');

	}

	static changeDeliveryCountry(target) {

		const form = target.firstParent('form');

		const deliveryCountry = form.qs('[name="deliveryCountry"]').value;

		const hasInvoiceAddress = (form.qs('[name="invoiceCity').value !== '');

		if(hasInvoiceAddress === false) {
			// Le select de la carte Facturation, qu'un invoiceCountry caché réservé au particulier précède à la création
			form.qs('select[name="invoiceCountry"]').value = deliveryCountry;
		}

		form.qsa('[data-delivery-country]', field => field.value = deliveryCountry);

	}

	static changeCategory(target) {

		const form = target.firstParent('form');

		// Avant la requête du groupe : la bascule n'attend pas sa réponse
		this.applyCategory(form, target.value);

		// Un point de vente n'a pas de groupe : son champ reste caché, tel quel
		if(
			form.qs('#customer-group-field') !== null &&
			target.value !== 'collective'
		) {

			const idField = form.qs('[name="id"]');

			if(idField !== null) {
				new Customer.GroupField(target, form)
					.body({
						id: idField.value,
						type: target.value
					})
					.url('/selling/customer:getGroupField')
					.fetch();
			} else {
				new Customer.GroupField(target, form)
					.body({
						structure: form.qs('[name="structure"]').value,
						type: target.value
					})
					.url('/selling/customer:getGroupFieldCreate')
					.fetch();
			}

		}

	}

	/**
	 * La catégorie enregistrée, appliquée à l'ouverture du formulaire : sans elle, les champs des autres catégories,
	 * cachés, seraient postés avec ceux du client.
	 */
	static renderCategory(form) {

		// Un formulaire sans choix de catégorie (`origin=field`) porte la sienne dans sa classe
		const field = form.qs('[name="category"]:checked');
		const category = (field !== null) ?
			field.value :
			['private', 'pro', 'collective'].find(value => form.classList.contains('customer-form-'+ value));

		if(category !== undefined) {
			this.applyCategory(form, category);
		}

	}

	/**
	 * Un champ qu'une carte, une rangée ou un groupe réserve à une autre catégorie que celle choisie n'est pas posté.
	 * Seul un champ ou un fieldset se désactive, jamais la `div` qui le porte : chaque champ se désactive donc lui-même,
	 * et `data-category-disabled` retient ceux que la catégorie a désactivés, pour ne rendre la main qu'à eux.
	 */
	static applyCategory(form, category) {

		['private', 'pro', 'collective'].forEach(value => form.classList.toggle('customer-form-'+ value, value === category));
		form.classList.remove('customer-form-unknown');

		form.qsa('input, select, textarea', field => {

			if(field.firstParent('.customer-form-category:not(.customer-form-'+ category +')') !== null) {
				field.disabled = true;
				field.dataset.categoryDisabled = '';
			} else if(field.dataset.categoryDisabled !== undefined) {
				field.disabled = false;
				delete field.dataset.categoryDisabled;
			}

		});

	}

	static changeAccountingNature(target) {

		const form = target.firstParent('form');

		const nature = form.qs('[name="accountingNature"]:checked').value;

		form.qsa('[data-wrapper="accountingAccountNumber"]', wrapper => (nature === '') ?
			wrapper.hide() :
			wrapper.removeHide()
		);

	}

	static toggleSelection(target) {

		CheckboxField.all(target.firstParent('table'), target.checked, '[name^="batch[]"]');

		this.changeSelection(target);

	}

	static changeSelection()	 {

		return Batch.changeSelection('#batch-customer', null, function(selection) {

			let idsCollection = '';
			let lastId = '';

			selection.forEach(node => {

				idsCollection += '&customers[]='+ node.value;
				lastId = node.value;

			});

			qs(
				'.batch-sale',
				selection.filter('[data-batch~="not-active"]').length > 0 ?
					node => node.hide() :
					node => {

						node.removeHide();

						if(selection.length === 1) {
							node.setAttribute('href', node.dataset.url + lastId);
						} else {
							node.setAttribute('href', node.dataset.urlCollection + idsCollection);
						}

					}
			);

			if(selection.filter('[data-batch~="not-private"]').length > 0) {
				qsa('.batch-private', node => node.hide());
				qsa('.batch-pro', node => node.removeHide());
			}

			if(selection.filter('[data-batch~="not-pro"]').length > 0) {
				qsa('.batch-private', node => node.removeHide());
				qsa('.batch-pro', node => node.hide());
			}

			qs(
				'.batch-group',
				(
					selection.filter('[data-batch~="not-group"]').length > 0 ||
					(selection.filter('[data-batch~="not-private"]').length > 0 && selection.filter('[data-batch~="not-pro"]').length > 0) ||
					qsa('.batch-type:not(.hide)').length === 0
				) ?
					node => node.hide() :
					node => node.removeHide()
			);

			// Activer demande au moins un client désactivé dans la sélection, Désactiver au moins un client actif.
			const inactive = selection.filter('[data-batch~="not-active"]').length;

			qs('#batch-customer [post-status="active"]', inactive > 0 ? node => node.removeHide() : node => node.hide());
			qs('#batch-customer [post-status="inactive"]', inactive < selection.length ? node => node.removeHide() : node => node.hide());

		});

	}

}
/**
 * Le champ de groupe d'une catégorie, numéroté sur son formulaire. Deux changements de catégorie rapprochés lancent
 * deux requêtes, et la plus ancienne peut répondre la dernière : elle poserait sous la catégorie choisie le champ d'une
 * autre, sans groupe coché, et l'enregistrement viderait les groupes du client. Une réponse arrivée après une demande
 * plus récente ne fait donc rien, ni celle d'un formulaire fermé : le champ se cherche dans toute la page, et serait
 * posé dans la fiche ouverte depuis, qui a son propre numéro. Chaque demande a son verrou, sinon revenir sur une
 * catégorie dont la requête n'a pas répondu serait refusé (`LOCK_FAILED`) et laisserait le champ de la précédente.
 */
Customer.GroupField = class extends Ajax.Query {

	constructor(target, form) {

		super(target);

		this.form = form;
		this.sequence = (form.groupFieldSequence ?? 0) + 1;

		form.groupFieldSequence = this.sequence;

		// Le message déjà sur le champ quand la demande part tombe avec lui, comme avant tout rechargement : un refus
		// reçu pendant le vol pose un message neuf (`Lime.Alert.showErrors()` efface puis recrée), qui seul sera reporté
		this.errorBefore = form.qs('#customer-group-field .form-error-message');

		this.lockAs('group-'+ this.sequence);

	}

	ok(text, resolve, reject) {

		if(
			this.form.groupFieldSequence !== this.sequence ||
			this.form.isConnected === false
		) {
			return;
		}

		super.ok(text, resolve, reject);

	}

	/**
	 * Un enregistrement refusé parce que ce champ se rechargeait (`Customer::groups.rendered`) peut répondre avant lui :
	 * son message, posé sur l'ancien champ pendant que la demande était en vol, partirait avec lui. Il passe sur le
	 * champ qui le remplace.
	 */
	renderOk(json) {

		const message = this.form.qs('#customer-group-field .form-error-message');

		return super.renderOk(json).then(errors => {

			if(
				message !== null &&
				message !== this.errorBefore
			) {
				this.form.qs('#customer-group-field', node => {
					node.classList.add('form-error-wrapper');
					node.qs('.form-control-label:first-child', label => label.insertAdjacentElement('beforeend', message), () => node.insertAdjacentElement('beforeend', message));
				});
			}

			return errors;

		});

	}

};
