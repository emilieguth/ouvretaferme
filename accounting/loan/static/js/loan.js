class LoanForm {

	/**
	 * L'échéance du contrat, ce qui reste dû au solde ou la proposition du recalage, recalculés à chaque saisie
	 * sans rien écrire. Une date tapée au clavier envoie un calcul à chaque date valide qu'elle traverse, et les
	 * réponses n'arrivent pas forcément dans l'ordre : seule celle de la dernière demande s'applique
	 * (`LoanForm.Calculate`). Tant qu'une date attend sa proposition, chaque calcul la redemande, sans quoi une
	 * saisie plus récente l'écarterait, mais pas pour un taux ou des échéances modifiés depuis la date (`keep`).
	 */
	static calculate(form) {

		const body = new FormData(form);

		const proposing = (form.dataset.proposing !== undefined);

		if(proposing) {

			body.append('propose', 1);

			const valuesBeforeDate = {rate: form.dataset.proposeRate, dues: form.dataset.proposeDues};

			Object.entries(valuesBeforeDate).forEach(([name, value]) => {
				if(form.qs('[name="'+ name +'"]').value !== value) {
					body.append('keep[]', name);
				}
			});

		}

		// Le refus d'une date se dit sous elle, dans son conteneur, qui n'a pas de bouton d'envoi : « Recaler » reste actif
		new LoanForm.Calculate(form, proposing ? form.qs('#loan-realignment-date') : null, proposing)
			.url(form.dataset.calculate)
			.body(body)
			.fetch();

	}

	/** Une autre date du recalage repropose le taux et les échéances qui courent ce jour-là, que l'utilisateur n'a pas changés depuis. */
	static propose(form) {

		form.dataset.proposing = '';
		form.dataset.proposeRate = form.qs('[name="rate"]').value;
		form.dataset.proposeDues = form.qs('[name="dues"]').value;

		this.calculate(form);

	}

	/** Le refus d'une date lue, que le panneau porte dès son ouverture (`RealignmentUi::getForm()`), au même endroit que celui du calcul. */
	static showErrors(node) {

		Lime.Alert.showErrors(node.closest('form').qs('#loan-realignment-date'), JSON.parse(node.dataset.errors));

	}

	/** Replié, l'emprunt n'a pas encore commencé : les deux champs se vident, sinon ils partiraient quand même. */
	static toggleKnown(link) {

		const fold = link.closest('.util-fold');

		if(fold.classList.toggle('util-fold-open') === false) {
			fold.qsa('input', input => input.value = '');
		}

	}

	/** Un envisagé n'a pas encore de prélèvements : son compte se cache, et l'enregistrement l'efface (`Loan::properties()`). */
	static changeStatus(group) {

		const form = group.firstParent('form');
		const isPlanned = (form.qs('[data-field="status"] input:checked').value === 'planned');

		// Sans comptabilité, ou au livre des recettes, le formulaire n'a pas de compte des prélèvements
		form.qs('[data-wrapper="bankAccount"]')?.classList.toggle('hide', isPlanned);

	}

	/** Sans différé, le type n'a pas de sens : il se cache, et l'enregistrement l'efface (`Loan::properties()`). */
	static toggleDeferral(input) {

		input.closest('.loan-deferral').qs('[data-loan-deferral-type]').classList.toggle('hide', (parseInt(input.value) || 0) === 0);

	}

}

/**
 * Un calcul numéroté sur son formulaire. Une réponse arrivée après une demande plus récente ne fait rien : ni ses
 * instructions, ni l'effacement des refus de son contexte, que `ok()` fait avant elles et qui ôterait celui de la
 * bonne réponse. Chaque calcul a son verrou, sinon le suivant serait refusé (`LOCK_FAILED`).
 */
LoanForm.Calculate = class extends Ajax.Query {

	constructor(form, context, proposing) {

		super(context);

		this.form = form;
		this.proposing = proposing;
		this.sequence = String(Number(form.dataset.sequence ?? 0) + 1);

		form.dataset.sequence = this.sequence;

		if(context !== null) {
			this.lockAs('calculate-'+ this.sequence);
		}

	}

	ok(text, resolve, reject) {

		if(this.form.dataset.sequence !== this.sequence) {
			return;
		}

		if(this.proposing) {
			delete this.form.dataset.proposing;
		}

		super.ok(text, resolve, reject);

	}

};

/**
 * Le document de la banque déposé à la saisie ou au recalage (`ReadingUi::getDeposit()`) : il part dès qu'il est choisi ou
 * glissé, et le panneau repart sur sa lecture. Un seul document à la fois, le premier des fichiers glissés.
 */
class LoanReading {

	static choose(input) {

		const file = input.files[0];

		// Vidé, le champ accepte de nouveau le même fichier, et ne part pas avec le formulaire de l'emprunt
		input.value = '';

		if(file !== undefined) {
			this.send(input.closest('#loan-reading'), file);
		}

	}

	static drop(event, zone) {

		event.preventDefault();

		MainDrop.leave(zone);

		const file = event.dataTransfer.files[0];

		if(file !== undefined) {
			this.send(zone.closest('#loan-reading'), file);
		}

	}

	/** L'explication d'un document illisible suit la zone sans y entrer (`ReadingUi::getDeposit()`). */
	static another() {
		qs('#loan-reading input[type="file"]').click();
	}

	/** Au-delà de la limite de nginx, la requête s'arrête avant PHP et revient sans message : le poids se juge donc ici. */
	static send(container, file) {

		if(file.size > parseInt(container.dataset.sizeMax)) {

			// Au dixième supérieur : arrondi au plus proche, un document à peine trop lourd se dirait du poids de la limite
			const size = visibleThousands((Math.ceil(file.size / 1024 / 1024 * 10) / 10).toLocaleString('fr-FR', {maximumFractionDigits: 1}));

			Lime.Alert.showErrors(container, [['Reading::documentSize', container.dataset.tooBig.replace('{size}', size), 'document']]);
			return;

		}

		const body = new FormData();
		body.append('document', file, file.name);

		if(container.dataset.replace !== undefined) {
			body.append('replace', container.dataset.replace);
		}

		// Le nouveau tableau d'un emprunt à recaler
		if(container.dataset.loan !== undefined) {
			body.append('loan', container.dataset.loan);
		}

		new Ajax.Query(container)
			.url(container.dataset.deposit)
			.body(body)
			.fetch();

	}

	/**
	 * Un clic dans le bloc ne peut qu'annuler la lecture : la relecture s'arrête avec lui, sinon elle partirait
	 * pendant l'annulation sur une lecture déjà supprimée.
	 */
	static watch(node, url) {

		const intervalId = setInterval(() => {

			if(document.body.contains(node) === false) {
				clearInterval(intervalId);
				return;
			}

			new Ajax.Query()
				.method('get')
				.url(url)
				.fetch();

		}, 5000);

		node.addEventListener('click', () => clearInterval(intervalId));

	}

}
