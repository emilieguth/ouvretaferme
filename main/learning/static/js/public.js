/**
 * La page publique des formations d'un réseau, et le code que le réseau colle sur son site.
 *
 * Intégrée (`learning-embed`), la page dit sa hauteur à la page hôte, dont le script
 * (`/reseau/embed-learning.js`) règle celle de l'iframe. Un `ResizeObserver` plutôt qu'une mesure à
 * chaque navigation : la fiche d'une date déplie des textes d'éditeur et des images après le rendu,
 * et une erreur de formulaire allonge la page sans navigation.
 */
class LearningPublic {

	static observer = null;

	static embed() {

		if(document.body.matches('[data-template~="learning-embed"]') === false || window.parent === window) {
			return;
		}

		// Réarmé à chaque navigation : l'observateur ne suit que le nœud qu'on lui a donné.
		if(LearningPublic.observer !== null) {
			LearningPublic.observer.disconnect();
		}

		// La hauteur de `main` et non celle du document : le document mesure au moins la fenêtre,
		// donc l'iframe, et ne rendrait jamais une hauteur plus petite que celle déjà posée.
		const main = qs('body > main');

		LearningPublic.observer = new ResizeObserver(() => {
			window.parent.postMessage({learningHeight: Math.ceil(main.getBoundingClientRect().bottom + window.scrollY)}, '*');
		});

		LearningPublic.observer.observe(main);

	}

	/**
	 * L'envoi du questionnaire demande confirmation tant qu'une question facultative reste sans
	 * réponse, et part directement quand tout est rempli : `lime.js` lit `data-confirm` au clic, et la
	 * touche Entrée dans un champ clique le bouton d'envoi, donc les deux gestes passent par la même
	 * confirmation.
	 * Une réponse envoyée ne se modifie plus. Une question obligatoire vide (`data-survey-required`)
	 * n'en pose pas : le serveur refuse l'envoi et dit ce qui manque, la confirmation promettrait un
	 * envoi qui n'a pas lieu (décidé le 2026-12-04).
	 */
	static watchSurvey(form) {

		const submit = form.qs('[type="submit"]');

		if(submit === null) {
			return;
		}

		const update = () => {

			const answered = new Map();
			const required = new Set();

			form.qsa('[name^="survey["]', field => {

				const question = field.name.match(/^survey\[(\d+)\]/)[1];
				const filled = (field.type === 'radio' || field.type === 'checkbox') ? field.checked : (field.value.trim() !== '');

				answered.set(question, (answered.get(question) ?? false) || filled);

				if(field.closest('[data-survey-required]') !== null) {
					required.add(question);
				}

			});

			const empty = [...answered.keys()].filter(question => answered.get(question) === false);

			if(empty.length > 0 && empty.some(question => required.has(question)) === false) {
				submit.setAttribute('data-confirm', submit.dataset.confirmUnanswered);
			} else {
				submit.removeAttribute('data-confirm');
			}

		};

		form.addEventListener('input', update);
		form.addEventListener('change', update);

		update();

	}

}

document.addEventListener('navigation.wakeup', () => LearningPublic.embed());
