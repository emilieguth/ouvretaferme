/**
 * Le panneau de personnalisation d'un e-mail : l'aperçu, que le serveur rend sur le titre et le contenu en
 * cours de saisie sans rien enregistrer, et les variables, qu'un clic pose au curseur du dernier champ touché.
 */
class MailCustomize {

	static delay = 1000;

	static init(form) {

		form.previewTimer = null;
		form.variableField = form.qs('[name="template"]');

		form.addEventListener('input', () => MailCustomize.schedule(form));

		form.addEventListener('focusin', e => {
			if(e.target.matches('[name="subject"], [name="template"]')) {
				form.variableField = e.target;
			}
		});

		form.addEventListener('click', e => {

			const button = e.target.closest('[data-variable]');

			if(button !== null) {
				MailCustomize.insert(form, button.dataset.variable);
			}

		});

	}

	/**
	 * Un champ quitté garde sa sélection : le clic sur le bouton, qui prend le focus, ne perd donc pas le curseur.
	 * setRangeText() ne déclenche pas d'événement input, d'où l'aperçu relancé à la main.
	 */
	static insert(form, variable) {

		const field = form.variableField;

		field.setRangeText(variable, field.selectionStart, field.selectionEnd, 'end');
		field.focus();

		MailCustomize.schedule(form);

	}

	static schedule(form) {

		clearTimeout(form.previewTimer);
		form.previewTimer = setTimeout(() => MailCustomize.refresh(form), MailCustomize.delay);

	}

	/**
	 * Le corps du panneau sert de contexte : `showErrors()` ne rattache un refus qu'aux champs du contexte,
	 * donc il doit contenir le modèle, et avec lui « Enregistrer », que le verrou grise le temps de la
	 * requête. Le verrou est distinct de celui du formulaire, un aperçu ne bloque donc pas un envoi déjà
	 * parti. Un aperçu encore en cours tient ce verrou : la frappe suivante repart après le délai, pour
	 * que la dernière version soit toujours rendue.
	 */
	static refresh(form) {

		try {

			new Ajax.Query(form.closest('.panel-body'))
				.method('post')
				.url(form.dataset.preview)
				.body(new FormData(form))
				.fetch()
				.catch(() => {});

		} catch(e) {
			MailCustomize.schedule(form);
		}

	}

}
