document.delegateEventListener('autocompleteSelect', '#product-create, #product-update', function(e) {

	const fieldName = this.qs('[name="name"]');

	if(fieldName.value === '') {
		fieldName.value = e.detail.itemText;
	}

});

class Product {

	/**
	 * L'unité choisie dans le formulaire du produit, par la règle de `ProductUi::getUnit()` : rien sans unité, sinon son
	 * nom, après la barre d'un prix (`data-unit-before`). Une quantité sans unité n'a pas de cadre d'unité
	 * (`ProductUi::getUnitGroup()`) : il sort de son groupe, et y revient avec l'unité.
	 */
	static changeUnit(target, change) {

		const unit = (target.value === '') ? '' : target.qs('option[value="'+ target.value +'"]').innerHTML;
		const form = target.firstParent('form');

		form.ref(change +'-group', group => {

			group.productUnitFrame ??= group.qs(':scope > .input-group-unit') ?? Product.createUnitFrame(change);

			if(unit === '') {
				group.productUnitFrame.remove();
			} else if(group.productUnitFrame.parentElement !== group) {
				group.append(group.productUnitFrame);
			}

		});

		form.ref(change, node => node.innerHTML = (unit === '') ? '' : (node.dataset.unitBefore ?? '') + unit);

	}

	// Le cadre que `FormUi::unit()` rend autour de l'unité, pour une quantité que le serveur a rendue sans unité
	static createUnitFrame(change) {

		const frame = document.createElement('span');
		frame.classList.add('input-group-unit');
		frame.innerHTML = '<span data-ref="'+ change +'"></span>';

		return frame;

	}

	static changePreparationDays(target) {

		const hour = target.parentElement.qs('[name="preparationTime"]');

		if(target.value === '') {
			hour.hide();
		} else {
			hour.removeHide();
		}

	}

	static accountDissociation() {

		if(qs('[data-field="proAccountNumber"]').classList.contains('hide')) {

			qs('[data-field="proAccountNumber"]').removeHide();
			qs('[data-field-label="privateAccountNumber"]').innerHTML = qs('[data-field-account-specific-label]').getAttribute('data-field-account-specific-label');


		} else {

			qs('[data-field="proAccountNumber"]').hide();
			qs('[data-field-label="privateAccountNumber"]').innerHTML = qs('[data-field-account-generic-label]').getAttribute('data-field-account-generic-label');

			const element = qs('[data-field="proAccountNumber"] a[class="autocomplete-empty"]');
			AutocompleteField.empty(element);


		}

	}

	static changeProfile(target) {

		const profile = target.dataset.profile;

		const wrapper = qs('.product-write [data-wrapper="profile"]');

		wrapper.qs('[data-dropdown] .product-profile-icon').outerHTML = target.qs('.product-profile-icon').outerHTML;
		wrapper.qs('[data-dropdown] .product-profile-name').innerHTML = target.qs('.product-profile-name').innerHTML;
		wrapper.qs('input').value = profile;

		// Le compte par défaut annoncé dans un champ de compte vide est celui du type choisi
		qsa('.product-write [data-placeholders]', node => {
			node.setAttribute('placeholder', JSON.parse(node.dataset.placeholders)[profile] ?? node.dataset.placeholderDefault);
		});

		Lime.Dropdown.purge();

	}

	static changeType(target, type) {

		const wrapper = target.firstParent('[data-wrapper="'+ type +'-block"]');

		// Un canal éteint ne se règle pas : ses champs se cachent plutôt que de rester grisés, où ils
		// donnaient à lire un formulaire dont rien ne servait.
		wrapper.classList.toggle('product-write-off', target.value === '');

		// Les valeurs restent dans les champs : un champ désactivé ne part pas avec le formulaire, et
		// le prix tapé se retrouve quand le canal se rallume.
		wrapper.qsa('[name^="'+ type +'Price"], [name^="'+ type +'Packaging"], [name^="'+ type +'Step"]', (node) => {

			if(target.value === '') {
				node.setAttribute('disabled', 'disabled');
			} else {
				node.removeAttribute('disabled');
			}

		});

	}

	static toggleSelection(target) {

		CheckboxField.all(target.firstParent('table'), target.checked, '[name^="batch[]"]');

		this.changeSelection(target);

	}

	static changeSelection() {

		return Batch.changeSelection('#batch-product', null);

	}

}
