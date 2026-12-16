// Le nom saisi n'appartient qu'à un autre prestataire : le serveur le vide pour tout autre choix
document.delegateEventListener('change', '#panel-method-create-provider select[name="cardProvider"], #panel-method-update select[name="cardProvider"]', e => {

	const wrapper = e.delegateTarget.firstParent('form').qs('[data-wrapper="cardProviderOther"]');

	if(wrapper === null) {
		return;
	}

	wrapper.classList.toggle('hide', e.delegateTarget.value !== 'other');

});
