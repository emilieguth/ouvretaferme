/**
 * Le diagnostic de positionnement d'un réseau (`DiagnosticUi`) : les règles de ses deux questions à
 * choix multiples, que le serveur vérifie aussi, et « Retour », qui envoie l'étape sans la valider.
 */
class LearningDiagnostic {

	static back(button) {

		const form = button.closest('form');

		form.qs('[name="direction"]').value = 'back';
		form.noValidate = true;
		form.requestSubmit();

	}

	/**
	 * « Autre » montre son champ ; à Q4, « Je n'utilise pas d'outil particulier » exclut les autres
	 * outils, et à Q5 deux préoccupations au plus se cochent.
	 */
	static change(input) {

		const form = input.form;
		const step = input.name.startsWith('answers[Q4]') ? 'Q4' : 'Q5';
		const inputs = [...form.qsa('[name="answers['+ step +'][]"]')];
		const other = (step === 'Q4') ? '8' : '7';

		if(step === 'Q4' && input.checked) {
			inputs
				.filter(field => (input.value === '0') ? field !== input : field.value === '0')
				.forEach(field => field.checked = false);
		}

		// Les réponses déjà données arrivent cochées sans être passées par ici : la troisième se refuse
		// au moment où elle se coche, et pas seulement par les cases grisées.
		if(step === 'Q5') {

			if(input.checked && inputs.filter(field => field.checked).length > 2) {
				input.checked = false;
			}

			const checked = inputs.filter(field => field.checked).length;
			inputs.forEach(field => field.disabled = (field.checked === false && checked >= 2));

		}

		const text = form.qs('[data-diagnostic-other="'+ step +'"]');
		const withOther = inputs.some(field => field.value === other && field.checked);

		text.classList.toggle('hide', withOther === false);

	}

}

document.delegateEventListener('change', '#learning-diagnostic-form [name="answers[Q4][]"], #learning-diagnostic-form [name="answers[Q5][]"]', function() {
	LearningDiagnostic.change(this);
});
