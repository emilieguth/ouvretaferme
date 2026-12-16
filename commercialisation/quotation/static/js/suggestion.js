class QuotationSuggestion {

	static updateTracking(input, structure, quotation, confirm) {

		// À l'allumage, tant que la structure n'a pas coupé l'explication, c'est le
		// panneau qui active : l'interrupteur revient à sa place, et le formulaire
		// du panneau poste la même chose que lui.
		const field = input.firstParent('.field-switch');

		if(confirm && input.value === field.dataset.valueOn) {

			field.switchOff();
			input.value = field.dataset.valueOff;

			new Ajax.Query(input.firstParent('.quotation-entry-row'))
				.url('/quotation/suggestion:confirmTracking?id='+ structure +'&quotation='+ quotation)
				.method('get')
				.fetch();

			return;

		}

		const body = new URLSearchParams();

		// L'identifiant de structure va dans le corps et non dans l'URL :
		// ModulePage::write() le lit avec POST('id'), et dans la query il restait
		// invisible — la bascule échouait en silence sur « Data does not exist ».
		body.set('id', structure);
		body.set('quotation', quotation);
		body.set('tracked', input.value);

		new Ajax.Query(input.firstParent('.quotation-entry-row'))
			.url('/quotation/suggestion:doUpdateTracking')
			.method('post')
			.body(body)
			.fetch();

	}

	/**
	 * Répond à une suggestion de rattachement.
	 *
	 * Le contexte passé à Ajax.Query est la ligne : elle porte le verrou
	 * anti-double-envoi, et deux clics sur « Ajouter » créeraient sinon deux
	 * réponses concurrentes sur la même ligne.
	 */
	static answer(button, structure, quotation, product, status) {

		const body = new URLSearchParams();

		body.set('id', structure);
		body.set('quotation', quotation);
		body.set('product', product);
		body.set('status', status);

		// Le bouton lui-même en contexte, et non sa ligne : une fois ouvert, le
		// menu déroulant est déplacé sous <body> par le JS du framework, et
		// remonter aux parents n'y trouve plus la ligne.
		new Ajax.Query(button)
			.url('/quotation/suggestion:doAnswerSuggestion')
			.method('post')
			.body(body)
			.fetch();

	}

	static updatePause(button, structure, quotation, paused) {

		const body = new URLSearchParams();

		body.set('id', structure);
		body.set('quotation', quotation);
		body.set('paused', paused ? '1' : '0');

		if(new URLSearchParams(location.search).has('automatic')) {
			body.set('automatic', '1');
		}

		new Ajax.Query(button)
			.url('/quotation/suggestion:doUpdatePause')
			.method('post')
			.body(body)
			.fetch();

	}

	/**
	 * Bascule toutes les cotations éligibles en suivi automatique.
	 */
	static trackAll(button, structure) {

		const body = new URLSearchParams();

		body.set('id', structure);

		new Ajax.Query(button.firstParent('div'))
			.url('/quotation/suggestion:doTrackAll')
			.method('post')
			.body(body)
			.fetch();

	}

	static checkPrice(input) {

		const guard = input.firstParent('.quotation-price')?.qs('.quotation-guard');

		if(guard === null) {
			return;
		}

		const price = parseFloat(input.value);
		const min = parseFloat(input.dataset.guardMin);
		const max = parseFloat(input.dataset.guardMax);

		if(isNaN(price) || price <= 0 || (price >= min && price <= max)) {
			guard.textContent = '';
			return;
		}

		// textContent et non innerHTML : encode() protège l'attribut, dataset le rend
		// décodé, et innerHTML le relirait comme du HTML — l'aller-retour annule la
		// protection. Les messages sont fixes aujourd'hui, la porte reste fermée demain.
		guard.textContent = (price < min) ? guard.dataset.messageLow : guard.dataset.messageHigh;

	}

}
