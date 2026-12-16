class Address {

	static updateSelection(target) {

		const group = target.firstParent('div');

		const scheme = target.options[target.selectedIndex].getAttribute('data-scheme');
		const value = target.options[target.selectedIndex].getAttribute('data-value');

		if(target.qs('option[data-scheme="' + scheme + '"]') !== null) {

			const selectedIndex = target.qs('option[data-scheme="' + scheme + '"]').index;

			group.qs('[name^="scheme"]').selectedIndex = selectedIndex;
			group.qs('[name^="value"]').value = value;

			qs('[data-wrapper="default[structure]"]').removeHide();

		} else {

			qs('[name="default[structure]"]').checked = false;
			qs('[data-wrapper="default[structure]"]').hide();

		}

	}

}
