/**
 * Le parcours d'import des FEC (`ImportUi::getTunnel()`) : le composant d'accueil
 * (`main/onboarding.js`) porte les étapes, ce fichier ce qui est propre à l'import.
 *
 * Un seul formulaire porte toutes les étapes, et deux boutons l'envoient à deux routes : « Lire les
 * fichiers » au dépôt, le bouton de la dernière étape au lancement. Chacun déclare sa route dans
 * `data-fec-import-action`, recopiée dans `data-ajax-form` au clic, avant que le navigateur ne lève
 * `submit` : `form.js` lit la route à ce moment-là, et garde le bouton comme `submitter`, donc son
 * `data-waiter`. `data-ajax-submit` du cadriciel ferait le même aiguillage, mais lève un `submit`
 * sans `submitter`, et la lecture des fichiers, qui prend deux secondes sur un gros FEC, n'aurait plus
 * de message d'attente.
 *
 * Le bloc du haut est rendu par le serveur : chaque réponse modifiée lui envoie le formulaire, sans
 * les fichiers choisis, qui partiraient sinon à chaque changement.
 */
class FinancialYearImportTunnel extends MainOnboarding {

	/**
	 * « Continuer » (et Entrée) fait vérifier l'étape par le serveur, qui répond par advance() : une
	 * liste laissée vide se signale sur son champ, dans l'étape, au lieu de n'apparaître qu'au retour
	 * depuis « Importer ».
	 */
	static next() {

		const check = this.root.qs('.onboarding-step.is-current [data-fec-import-check]');

		if(check === null) {
			this.advance();
			return;
		}

		const body = this.form.form();
		body.delete('fec[]');
		body.set('step', check.dataset.fecImportCheck);

		new Ajax.Query(this.form)
			.method('post')
			.url(this.form.dataset.check)
			.body(body)
			.fetch();

	}

	static advance() {
		super.next();
	}

	/**
	 * Un envoi refusé marque le formulaire lui-même (`form-error`), et tous ses boutons d'envoi en
	 * prennent un halo rouge, ceux des autres étapes compris. `Lime.Alert.hideErrors()` ne retire la
	 * marque que des descendants du formulaire : le halo appartient au bouton refusé, il s'efface
	 * donc au changement d'étape, quel qu'en soit le chemin (Continuer, Retour, nom d'étape). Même
	 * geste que `BlockEditor.query()` (`block.js`).
	 *
	 * La première arrivée à l'étape Banque, caisse fait peser de nouveau le lot : le rapprochement,
	 * répondu « oui » d'avance, n'entre dans la pesée qu'une fois la question vue.
	 */
	static onStep(step) {

		this.form.classList.remove('form-error');

		const reached = this.root.qs('.onboarding-step.is-current [name="rapprochementAtteint"]');

		if(reached !== null && reached.value === '') {
			reached.value = '1';
			this.weigh();
		}

	}

	/**
	 * Un refus à l'étape Tiers peut tomber sur un groupe replié ou loin de la vue : le premier groupe
	 * refusé s'affiche, la page y est ramenée et il s'éclaire. L'observateur du parcours, posé avant,
	 * a déjà rendu l'étape courante.
	 */
	static watchErrors() {

		super.watchErrors();

		new MutationObserver(mutations => {

			// Seul l'ajout de la marque compte : l'éclairage change aussi la classe du groupe, et le
			// prendre pour un refus rallumerait l'éclairage à chaque fin.
			const group = mutations
				.filter(mutation => (mutation.oldValue ?? '').split(' ').includes('form-error-wrapper') === false)
				.map(mutation => mutation.target)
				.find(node => node.classList.contains('form-error-wrapper') && node.closest('.financial-year-import-third-party') !== null)
				?.closest('.financial-year-import-third-party');

			if(group === undefined) {
				return;
			}

			this.showThirdParties();

			group.scrollIntoView({block: 'center'});
			MainJuiciness.flash(group);

		}).observe(this.form, {attributes: true, attributeFilter: ['class'], attributeOldValue: true, subtree: true});

	}

	static showThirdParties() {

		this.form.qs('[data-fec-import-third-party-more]', node => node.classList.remove('hide'));
		this.form.qs('[data-fec-import-third-party-show]', node => node.remove());

	}

	static weigh() {

		const body = this.form.form();
		body.delete('fec[]');

		new FinancialYearImportTunnel.Weigh()
			.method('post')
			.url(this.form.dataset.weigh)
			.body(body)
			.fetch();

	}

	/**
	 * Un journal que l'on crée depuis une liste devient un choix des autres listes, et en sort quand
	 * on y renonce : une liste qui le portait encore revient alors à « Choisir ».
	 */
	static updateJournals(select) {

		const key = select.dataset.journal;
		const value = 'create:'+ key;

		this.form.qsa('select[data-journal]', other => {

			if(other === select) {
				return;
			}

			const option = other.qs('option[value="'+ value +'"]');

			if(select.value === 'create' && option === null) {
				other.qs('option[value="create"]').insertAdjacentHTML('beforebegin', '<option '+ 'value'.attr(value) +'>'+ select.dataset.journalCreated.encode() +'</option>');
			} else if(select.value !== 'create' && option !== null) {

				if(other.value === value) {
					other.value = '';
				}

				option.remove();

			}

		});

	}

}

/**
 * Chaque choix renvoie la pesée, et deux choix rapprochés peuvent recevoir leurs réponses dans le
 * désordre : seule la réponse de la dernière demande s'affiche, sinon le bloc du haut décrirait un
 * choix déjà remplacé.
 */
FinancialYearImportTunnel.Weigh = class extends Ajax.Query {

	static last = 0;

	constructor(context) {

		super(context);

		this.sequence = ++FinancialYearImportTunnel.Weigh.last;

	}

	renderOk(json) {

		if(this.sequence !== FinancialYearImportTunnel.Weigh.last) {
			return Promise.resolve([]);
		}

		return super.renderOk(json);

	}

};

document.delegateEventListener('click', '#fec-import [data-fec-import-action]', function(e) {
	this.form.setAttribute('data-ajax-form', this.dataset.fecImportAction);
});

document.delegateEventListener('change', '#fec-import select', function(e) {

	const tunnel = MainOnboarding.of(this);

	if(tunnel === null) {
		return;
	}

	if(this.dataset.journal !== undefined) {
		tunnel.updateJournals(this);
	}

	tunnel.weigh();

});

document.delegateEventListener('click', '#fec-import [data-fec-import-third-party-show]', function(e) {
	MainOnboarding.of(this)?.showThirdParties();
});

document.delegateEventListener('change', '#fec-import input[type="radio"]', function(e) {
	MainOnboarding.of(this)?.weigh();
});

/**
 * Le « non » à une question du dépôt retire le fichier du lot, sans attendre le bouton de l'étape :
 * les autres fichiers poursuivent seuls. Le « non » laissé sans confirmation se décoche, et la
 * question reste posée.
 */
document.delegateEventListener('change', '#fec-import [data-fec-import-cancel] input[type="radio"]', function(e) {

	if(this.value !== '0') {
		return;
	}

	const group = this.closest('[data-fec-import-cancel]');

	if(confirm(group.dataset.fecImportConfirm) === false) {
		this.checked = false;
		return;
	}

	new Ajax.Query(group)
		.method('post')
		.url(group.dataset.fecImportCancel)
		.body({
			id: group.dataset.import,
			status: group.dataset.status
		})
		.fetch();

});

document.delegateEventListener('autocompleteSelect', '#fec-import [data-autocomplete-field]', function(e) {
	MainOnboarding.of(this)?.weigh();
});
