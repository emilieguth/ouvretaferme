class QuotationCommunity {

	/* Ce que l'aperçu écoute : les quatre réglages du calcul et la case qui éteint la paire.
	   `quotationMinimum` en est absent — il change bien ce qui est publié, mais l'aperçu ne
	   modélise que les quatre autres, et le redemander à chaque frappe le ferait répondre
	   « aucun changement » à un réglage qui en produit. */
	static FIELDS = ['quotationTrimLow', 'quotationTrimHigh', 'quotationRatioHigh', 'quotationRatioLow', 'quotationRatio'];

	/**
	 * L'aperçu suit la saisie : chaque changement de réglage le redemande au serveur,
	 * qui décide seul de ce qui bouge. Le client n'envoie que les valeurs saisies.
	 *
	 * ⚠️ Chaque champ est gardé, et pas seulement par prudence : cette méthode est le
	 * `onrender` du formulaire, et une exception y avorte toute la boucle de
	 * `parseRender` — donc tous les `onrender` qui suivent sur la page, pas seulement l'aperçu.
	 */
	static watch(form) {

		// Les cinq champs et non le formulaire : « Nombre de fermes requis » et « Réserver le
		// détail » n'entrent pas dans l'aperçu, et un aperçu de soixante lignes pèse 50 Ko.
		for(const name of QuotationCommunity.FIELDS) {

			const field = form.qs('[name="' + name + '"]');

			if(field !== null) {
				field.addEventListener('change', () => QuotationCommunity.refresh(form));
			}

		}

		QuotationCommunity.paint(form);

	}

	static refresh(form) {

		const preview = qs('#quotation-preview');

		if(preview === null) {
			return;
		}

		// La case n'est pas envoyée : elle ne porte aucune colonne, et ce sont les deux champs
		// vidés qui disent au serveur que le filtre est éteint.
		const parameters = new URLSearchParams();

		for(const name of ['id', 'quotationTrimLow', 'quotationTrimHigh', 'quotationRatioHigh', 'quotationRatioLow']) {

			const field = form.qs('[name="' + name + '"]');

			if(field === null) {
				return;
			}

			parameters.set(name, field.value);

		}

		// Une requête GET ne porte pas de corps : les réglages passent par l'URL. Le
		// contexte est la carte d'aperçu, qui porte alors le verrou anti-double-envoi et
		// l'effacement des refus précédents.
		new Ajax.Query(preview)
			.method('GET')
			.url('/quotation/community:previewSettings?' + parameters.toString())
			.fetch();

	}

	/**
	 * La case gouverne les deux facteurs ensemble : décochée elle les retire de l'écran et
	 * les vide, pour qu'aucune valeur invisible ne parte au serveur ; recochée elle repose
	 * celles de la mercuriale générale, d'où part un groupe qui n'a rien réglé.
	 *
	 * Elle ne rafraîchit pas l'aperçu elle-même : le `change` de la case suit son `click` et
	 * déclenche l'écouteur que `watch()` lui a posé, qui s'en charge une seule fois.
	 */
	static toggleRatio(checkbox) {

		const form = checkbox.closest('form');
		const fields = form.qs('#quotation-ratio-fields');

		if(fields === null) {
			return;
		}

		// Les deux facteurs se lisent par leur valeur de départ et non par leur nom : le réseau et
		// une collecte ne nomment pas leurs colonnes de la même façon.
		fields.qsa('input[data-default]', field => {

			if(checkbox.checked === false) {
				field.value = '';
			} else if(field.value === '') {
				field.value = field.dataset.default;
			}

		});

		QuotationCommunity.paint(form);

	}

	static paint(form) {

		const fields = form.qs('#quotation-ratio-fields');
		const box = form.qs('[name="quotationRatio"]');

		if(fields === null || box === null) {
			return;
		}

		fields.classList.toggle('hide', box.checked === false);

	}

}

/**
 * Les fermes cochées de la section Fermes d'une collecte, à qui le réseau écrit depuis la barre
 * des éléments cochés.
 */
class QuotationRespondent {

	static GROUP = '#batch-quotation-respondent';

	static toggleSelection(target) {

		CheckboxField.all(target.firstParent('.util-table'), target.checked, '[name="batch[]"]');

		this.changeSelection();

	}

	static changeSelection() {
		return Batch.changeSelection(this.GROUP);
	}

	static hideSelection() {
		Batch.hideSelection(this.GROUP);
		this.changeSelection();
	}

	/**
	 * Un raccourci remplace la sélection au lieu de s'y ajouter : il coche les rangées de sa réponse
	 * et décoche les autres, sinon « Ayant répondu » après « Sans réponse » écrirait aux deux.
	 *
	 * La liste se cherche par la barre qu'elle alimente, pas depuis le raccourci : un menu ouvert est
	 * déplacé à la fin du document (`Lime.Dropdown.open()`), hors du tableau.
	 */
	static selectAnswer(answer) {

		const table = qs('[data-batch="'+ this.GROUP +'"]');

		table.qsa('[name="batch[]"]', field => field.checked = (field.dataset.answer === answer));
		table.qs('.batch-all').checked = false;

		this.changeSelection();

	}

}

/**
 * Les cotations cochées de l'onglet Cotations, dont la barre modifie la saison ou supprime celles du réseau.
 */
class QuotationCatalog {

	static GROUP = '#batch-quotation-community';

	static toggleSelection(target) {

		CheckboxField.all(target.firstParent('.util-table'), target.checked, '[name="batch[]"]');

		this.changeSelection();

	}

	static changeSelection() {
		return Batch.changeSelection(this.GROUP);
	}

	static hideSelection() {
		Batch.hideSelection(this.GROUP);
		this.changeSelection();
	}

}
