class User {

	static changeCustomerType(target) {

		const form = target.firstParent('form');
		const invite = form.qs('[name="invite"]');
		const origin = form.qs('[name="origin"]');

		new Ajax.Query()
			.url('/user/signUp:getCustomerFields?type='+ encodeURIComponent(target.value) + (invite ? '&invite='+ encodeURIComponent(invite.value) : '') + (origin ? '&origin='+ encodeURIComponent(origin.value) : ''))
			.method('get')
			.fetch();

	}

	static changeDeliveryCountry(target) {

		const form = target.firstParent('form');

		const deliveryCountry = form.qs('[name="deliveryCountry"]').value;

		const hasInvoiceAddress = (form.qs('[name="invoiceCity"]').value !== '');

		if(hasInvoiceAddress === false) {
			form.qs('[name="invoiceCountry"]').value = deliveryCountry;
		}

	}

	static changeAddress(target) {

		target.firstParent('.user-form-address').qsa('.form-control-address input', (node) => node.value = '');

	}
	
}