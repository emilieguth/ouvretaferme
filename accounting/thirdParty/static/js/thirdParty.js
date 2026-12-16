document.addEventListener('autocompleteBeforeQuery', function(e) {

	if(e.detail.input.matches('[data-autocomplete-url*="/thirdParty/:query"]')) {
		ThirdParty.input = e.detail.input;
	}

}, {capture: true});

document.delegateEventListener('autocompleteSelect', '[write-third-party] [data-autocomplete-field="customer"]', function(e) {
	ThirdParty.updateInfo(e.detail);
});

class ThirdParty {

	static input = null;

	static focusInput() {
		qs('#journal-thirdParty-create input[name="name"]').focus();
	}

	static setNewThirdParty(id, name) {

		if(this.input === null || this.input.isConnected === false) {
			return;
		}

		AutocompleteField.apply(this.input, {value: id, itemText: name, itemHtml: name.encode()});

	}

	static updateInfo(details) {

		qs('[write-third-party] [name="vatNumber"]').value = details.vatNumber || '';
		qs('[write-third-party] [name="siret"]').value = details.siret || '';

	}

}
