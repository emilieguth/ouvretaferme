document.delegateEventListener('autocompleteSelect', '#customer-merge-search', function(e) {

	if(e.detail.value === '') {
		return;
	}

	new Ajax.Query()
		.url(this.dataset.url + '&kept=' + e.detail.value)
		.method('get')
		.fetch();

});
