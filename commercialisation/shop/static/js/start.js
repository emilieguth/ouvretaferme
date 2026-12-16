/**
 * La mise en route d'une boutique (`shop\StartUi`) : le composant d'accueil (`main/onboarding.js`)
 * porte les étapes, ce fichier la barre et les deux sorties propres à la boutique.
 *
 * La barre est en mode « ce qui est fait » : ses segments ne portent pas `data-step`, le composant n'y
 * touche donc pas, et c'est `next()` qui remplit celui de l'étape qu'on quitte. Revenir par les noms
 * ne le vide pas : l'étape a été répondue, et sa réponse est toujours dans le formulaire.
 */
class ShopStart extends MainOnboarding {

	static creation = undefined;

	// Une navigation ajax rouvre le parcours sans recharger la classe : une branche restée d'une visite
	// précédente désignerait des nœuds qui ne sont plus dans le document.
	static init() {
		this.creation = undefined;
	}

	static onStep(step) {

		this.root.qsa('.onboarding-progress-names [data-onboarding-name]', node => {
			node.innerHTML = (parseInt(node.dataset.onboardingName) === step) ? '<b>'+ node.dataset.name +'</b>' : node.dataset.name;
		});

	}

	// Entrée avance aussi par `next()` (`onboarding.js`) : la sortie et la barre se posent donc ici, et
	// non sur le seul bouton Continuer.
	static next() {

		this.resetSkip();

		// Les tuiles collective et « rejoindre » ne sont pas des valeurs : elles quittent le parcours, pour
		// le démarrage d'un groupement ou pour la saisie d'un code d'invitation.
		const leave = this.root.qs('.onboarding-step.is-current [data-href]:checked');

		if(leave) {
			window.location.href = leave.dataset.href;
			return;
		}

		// La tuile « Rejoindre » fait valider son code avant d'avancer, et la réponse pose la suite
		// (`branch()`). Elle passe avant le contrôle d'étape, que le sélecteur borne aux boutons : une
		// tuile non cochée porte aussi `data-check`.
		const join = this.root.qs('.onboarding-step.is-current input[data-check]:checked');

		if(join) {
			this.check(join.dataset.check);
			return;
		}

		// Le serveur valide l'étape et répond par `advance()` : un refus reste dans l'étape, sur son champ.
		const check = this.root.qs('.onboarding-step.is-current [data-check]:not(input)');

		if(check) {
			this.check(check.dataset.check);
			return;
		}

		this.advance();

	}

	static check(url) {

		new Ajax.Query(this.form)
			.url(url)
			.body(new FormData(this.form))
			.fetch();

	}

	// La confirmation d'une invitation remplace la suite de la création, qui est gardée hors du
	// document plutôt que masquée : ses champs ne partent pas avec l'acceptation, et `lastStep` ne
	// compte que les étapes présentes. Un second code validé remplace seulement la confirmation.
	static branch(progress, step) {

		if(this.creation === undefined) {
			this.creation = {
				progress: this.root.qs('.onboarding-progress'),
				steps: Array.from(this.root.qsa('.onboarding-step:not([data-step="1"])')),
				target: this.form.getAttribute('data-ajax-form')
			};
			this.creation.progress.insertAdjacentHTML('beforebegin', progress);
			this.creation.progress.remove();
			this.creation.steps.forEach(node => node.remove());
		} else {
			this.root.qs('.onboarding-step[data-step="2"]').remove();
		}

		this.root.qs('.onboarding-step[data-step="1"]').insertAdjacentHTML('afterend', step);

		this.advance();

	}

	// Retour à la création, quand l'étape 1 change de tuile après une confirmation : `data-ajax-submit`
	// a réécrit la cible du formulaire, qui partirait sinon vers l'acceptation de l'invitation.
	static unbranch() {

		if(this.creation === undefined) {
			return;
		}

		const progress = this.root.qs('.onboarding-progress');
		progress.insertAdjacentElement('beforebegin', this.creation.progress);
		progress.remove();

		this.root.qs('.onboarding-step[data-step="2"]').remove();

		let previous = this.root.qs('.onboarding-step[data-step="1"]');

		this.creation.steps.forEach(node => {
			previous.insertAdjacentElement('afterend', node);
			previous = node;
		});

		this.form.setAttribute('data-ajax-form', this.creation.target);

		this.creation = undefined;

		this.goTo(this.step);

	}

	static advance() {

		// `Lime.Alert.hideErrors()` ne nettoie que les descendants du formulaire, qui garde la classe posée
		// au premier refus : le bouton de chaque étape suivante resterait cerclé de rouge (`form.css`).
		this.form.classList.remove('form-error');

		this.root.qs('.onboarding-stepper [data-onboarding-name="'+ this.step +'"]', node => node.classList.add('is-done'));

		super.next();

	}

	// Passer l'étape des livraisons n'en garde aucun choix : une date ne se passe pas de mode, donc la
	// boutique s'ouvre sans date, et sans le mode qu'une tuile cochée aurait créé.
	static skip() {

		const step = this.root.qs('.onboarding-step.is-current');
		const later = step.qs('input[data-skip]');

		step.qsa('input[type="checkbox"]:checked', node => node.checked = false);

		if(later) {
			later.disabled = false;
		}

		this.form.qs('[name="date"]').value = '0';
		this.form.requestSubmit();

	}

	// Un envoi par « Passer cette étape » refusé laisse le parcours là où il était : avancer ou ouvrir la
	// boutique ensuite ne doit pas emporter le saut avec lui.
	static resetSkip() {

		this.form.qs('[name="date"]').value = '1';
		this.root.qsa('input[data-skip]', node => node.disabled = true);

	}

	// « Sans choix du mode de livraison » exclut les autres choix de l'étape, et les autres l'excluent :
	// une boutique sans choix du mode n'en donne aucun à sa date.
	static choosePoint(input) {

		const step = input.closest('.onboarding-step');
		const isTile = (node) => node.name === 'pointCreate[]';

		let tileUnchecked = (isTile(input) && input.checked === false);

		if(input.checked) {
			step.qsa('input[type="checkbox"]:checked', node => {
				if(node !== input && (node.hasAttribute('data-exclusive') || input.hasAttribute('data-exclusive'))) {
					node.checked = false;
					tileUnchecked ||= isTile(node);
				}
			});
		}

		// Seule une tuile qui vient d'être décochée replie : des tuiles qu'on vient de déplier, encore vides,
		// restent ouvertes quand on coche un mode existant à côté.
		if(tileUnchecked) {
			this.hidePointCreate(step);
		}

	}

	// Une structure qui a déjà ses modes n'en crée qu'à la demande : le bouton déplie les tuiles, puis
	// s'efface.
	static showPointCreate(button) {

		button.closest('.onboarding-step').qs('[data-point-create]').classList.remove('hide');
		button.parentElement.classList.add('hide');

	}

	// La dernière tuile décochée, par l'utilisateur ou par l'exclusivité de « Sans choix du mode », replie
	// les trois et ramène le bouton (décidé le 27/09/2026). Une tuile repliée ne reste jamais cochée : ce
	// qu'on ne voit plus ne part pas avec l'envoi.
	static hidePointCreate(step) {

		const create = step.qs('[data-point-create]');

		if(create === null || create.qs('input[name="pointCreate[]"]:checked') !== null) {
			return;
		}

		create.classList.add('hide');
		step.qs('[data-action="shop-start-point-create"]').parentElement.classList.remove('hide');

	}

	// Le compteur ne revient jamais en arrière : un index retiré ne se réemploie pas, et un refus reste
	// sur la série qui l'a causé.
	static addPlace(button) {

		const add = button.parentElement;

		add.insertAdjacentHTML('beforebegin', qs('#shop-start-place-template').innerHTML.replaceAll('__i__', ++this.index));

		const row = add.previousElementSibling;

		this.renderPlaces(add.parentElement);

		row.qs('input[type="text"]').focus();

	}

	static removePlace(button) {

		const fields = button.closest('.onboarding-tile-fields');

		button.closest('.onboarding-tile-more').remove();

		this.renderPlaces(fields);

	}

	// La première série n'a pas de rang : elle est le point de retrait de la tuile, les suivantes
	// comptent à partir de 2.
	static renderPlaces(fields) {

		const rows = fields.qsa('.onboarding-tile-more');
		const button = fields.qs('[data-action="shop-start-place-add"]');

		rows.forEach((row, position) => row.qs('[data-rank]').innerHTML = position + 2);

		button.parentElement.classList.toggle('hide', rows.length + 1 >= parseInt(button.dataset.max));

	}

}

document.delegateEventListener('click', '#shop-start [data-action="shop-start-next"]', function() {
	ShopStart.next();
});

document.delegateEventListener('change', '#shop-start .onboarding-step input[type="radio"]', function() {

	if(this.closest('.onboarding-step').dataset.step === '1' && this.hasAttribute('data-check') === false) {
		ShopStart.unbranch();
	}

});

document.delegateEventListener('change', '#shop-start input[name="pointCreate[]"], #shop-start input[name="points[]"], #shop-start input[type="checkbox"][name="hasPoint"]', function() {
	ShopStart.choosePoint(this);
});

// Les deux gestes vivent dans l'étiquette de la tuile : sans `preventDefault()`, le clic la
// décocherait au passage.
document.delegateEventListener('click', '#shop-start [data-action="shop-start-place-add"]', function(e) {
	e.preventDefault();
	ShopStart.addPlace(this);
});

document.delegateEventListener('click', '#shop-start [data-action="shop-start-place-remove"]', function(e) {
	e.preventDefault();
	ShopStart.removePlace(this);
});

// Une livraison saisie propose sa période de commande, quatre jours avant à 8 h jusqu'à la veille au
// soir, sans écraser ce que l'utilisateur a déjà rempli. Le calcul se fait en UTC : un changement
// d'heure entre la livraison et l'ouverture décalerait sinon le jour.
document.delegateEventListener('change', '#shop-start input[name="deliveryDate"]', function() {

	if(this.value === '') {
		return;
	}

	const day = (offset) => {
		const date = new Date(this.value +'T00:00:00Z');
		date.setUTCDate(date.getUTCDate() + offset);
		return date.toISOString().slice(0, 10);
	};

	const fill = (name, value) => this.form.qs('input[name="'+ name +'"]', node => {
		if(node.value === '') {
			node.value = value;
		}
	});

	fill('orderStartAt', day(-4) +'T08:00');
	fill('orderEndAt', day(-1) +'T23:59');

});

document.delegateEventListener('click', '#shop-start button[type="submit"]', function() {
	ShopStart.resetSkip();
});

document.delegateEventListener('click', '#shop-start [data-action="shop-start-point-create"]', function() {
	ShopStart.showPointCreate(this);
});

document.delegateEventListener('click', '#shop-start [data-action="shop-start-skip"]', function() {
	ShopStart.skip();
});

