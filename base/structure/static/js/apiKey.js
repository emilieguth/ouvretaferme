document.delegateEventListener('click', '[data-action="apiKey-log-expand"]', function(e) {

	const response = qs('#apiKey-log-response-' + this.dataset.log);

	// La réponse n'est demandée qu'à la première ouverture, les replis suivants basculent le contenu déjà chargé
	if(response.innerHTML === '') {

		new Ajax.Query(this)
			.url(this.dataset.url)
			.method('get')
			.fetch();

		return;

	}

	response.classList.toggle('hide');
	this.classList.toggle('apiKey-log-expanded');

});

// Un usage ne descend pas sous l'accès que lui donne son domaine (ApiKeyUi::getScopeRadios()).
// Le plancher relâché, la ligne revient au choix qu'on y avait fait : le niveau imposé n'a été choisi par personne
document.delegateEventListener('change', '.apiKey-domain-list input[type="radio"]', function() {

	const list = this.closest('.apiKey-domain-list');
	const selected = Array.from(list.qsa('input[type="radio"]:checked')).map(input => input.value);

	list.qsa('[data-api-key-floors]').forEach(group => {

		if(group.contains(this)) {
			group.dataset.apiKeyChoice = this.value;
		}

		const floors = JSON.parse(group.dataset.apiKeyFloors);
		const inputs = Array.from(group.qsa('input[type="radio"]'));

		let floor = 0;

		Object.entries(floors).forEach(([scopeEnclosing, scopeFloor]) => {
			if(selected.includes(scopeEnclosing)) {
				floor = Math.max(floor, inputs.findIndex(input => input.value === scopeFloor));
			}
		});

		const choice = Math.max(0, inputs.findIndex(input => input.value === group.dataset.apiKeyChoice));

		inputs.forEach((input, level) => input.disabled = (level < floor));
		inputs[Math.max(floor, choice)].checked = true;

	});

});

// La phrase des CGU suit l'accès aux justificatifs en écriture, que l'accès à toute la comptabilité impose aussi
// par son plancher, appliqué juste au-dessus (ApiKeyUi::create())
document.delegateEventListener('change', '.apiKey-domain-list input[type="radio"]', function() {

	const tos = this.closest('form').qs('[data-api-key-tos]');

	if(tos === null) {
		return;
	}

	const proof = this.closest('form').qs('input[name="scopes[accounting.proof]"]:checked');

	tos.classList.toggle('hide', proof === null || proof.value !== 'accounting.proof:write');

});

// Les événements proposés à un abonnement suivent sa clé : ceux qu'elle ne lit pas sont fermés par le serveur,
// qui reçoit les cases cochées pour garder celles qui restent ouvertes (WebhookUi::getTypesGroup())
document.delegateEventListener('change', '#panel-webhook-create select[name="token"]', function() {

	const form = this.firstParent('form');

	const parameters = new URLSearchParams({
		structure: form.qs('[name="structure"]').value,
		token: this.value
	});

	form.qsa('[name="types[]"]:checked', field => parameters.append('types[]', field.value));

	new Ajax.Query(this)
		.url('/structure/apiKey:webhookTypes?'+ parameters.toString())
		.method('get')
		.fetch();

});
