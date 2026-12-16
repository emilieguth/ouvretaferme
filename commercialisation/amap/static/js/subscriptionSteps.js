/**
 * Un formulaire de souscription par marches : la dernière relit ce que les précédentes ont rempli,
 * et le serveur la refait chaque fois qu'on y arrive (`AmapSubscription.refreshPlanned()`), le nom
 * de l'adhérent choisi compris.
 */
class AmapSubscriptionSteps extends MainOnboarding {

	static init() {

		// Le navigateur refuse l'envoi d'un champ invalide sans rien montrer quand sa marche est fermée,
		// faute de pouvoir le désigner : le bouton paraissait sans effet. La marche du premier champ
		// rejeté, celui que le navigateur désigne, s'ouvre avant qu'il le cherche. L'événement ne bulle pas.
		this.form.addEventListener('invalid', e => {

			const section = e.target.closest('.onboarding-step');

			if(
				section !== null &&
				section.classList.contains('is-current') === false &&
				e.target === this.form.qs(':is(input, select, textarea):invalid')
			) {
				this.goTo(parseInt(section.dataset.step));
			}

		}, true);

	}

	// La marche qui s'ouvre remonte en vue par `MainOnboarding.goTo()`.
	static onStep(step) {

		if(step === this.lastStep) {
			AmapSubscription.refreshPlanned();
		}

	}

	// « Continuer » s'arrête sur un champ invalide de la marche, qui dit ce qui ne va pas.
	static next() {

		const field = this.root.qs('.onboarding-step.is-current :is(input, select, textarea):invalid');

		if(field) {
			field.reportValidity();
			return;
		}

		// Une absence sans accueil se refuse comme l'envoi la refuserait, sous sa ligne : son `select`
		// n'est pas `required`, qui le priverait de « < Choisir > » (`SubscriptionUi::getDatesHosts()`).
		const errors = [];

		this.root.qsa('.onboarding-step.is-current #subscription-hosts select[data-missing]', select => {
			if(select.value === '') {
				errors.push(['Subscription::postponedTo.missing', select.dataset.missing, select.name]);
			}
		});

		if(errors.length > 0) {
			Lime.Alert.showErrors(this.form, errors);
		} else {
			super.next();
		}

	}

}

/**
 * L'inscription d'un adhérent par celui qui inscrit (`SubscriptionUi::getEnrollForm()`). La tuile
 * cochée de « Qui signe ? » choisit l'envoi : le formulaire part vers l'adresse du bouton qui lui
 * répond, seul montré, que le serveur a écrite. Entrée envoie donc aussi vers elle.
 */
class AmapSubscriptionEnroll extends AmapSubscriptionSteps {

	static init() {
		super.init();
		this.chooseSigner();
	}

	static chooseSigner() {

		const form = this.form;
		const sign = form.qs('input[name="sign"]:checked').value;

		form.qsa('[data-subscription-sign]', button => {

			const chosen = (button.dataset.subscriptionSign === sign);

			button.classList.toggle('hide', chosen === false);

			if(chosen) {
				form.setAttribute('data-ajax-form', button.dataset.subscriptionUrl);
			}

		});

	}

}

document.delegateEventListener('change', '#subscription-form input[name="sign"]', function() {

	MainOnboarding.of(this)?.chooseSigner();

});

// « Changer » et « Compléter » de la relecture ramènent à la marche de la réponse.
document.delegateEventListener('click', '#subscription-form [data-subscription-step]', function() {

	MainOnboarding.of(this)?.goTo(parseInt(this.dataset.subscriptionStep));

});
