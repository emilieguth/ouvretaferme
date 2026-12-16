document.delegateEventListener('autocompleteSelect', '#panel-wallet-enable', function(e) {

	if(e.detail.value === '') {
		return;
	}

	Wallet.refreshCustomerCreate(e.detail.value);

});

class Wallet {

	static refreshCustomerCreate(customer) {

		let request = document.location.href;
		request = request.setArgument('customer', customer);

		new Ajax.Query()
			.url(request)
			.method('get')
			.fetch();

	}

}
