/*
 * La liste des désaccords des réponses, sur la veille des natures. Une case prend son état au clic, sans
 * attendre la réponse, qui repeint la ligne ; si la réponse échoue, la ligne revient telle qu'elle était.
 */
class CompanyNatureAdmin {

	// La ligne telle qu'elle était avant le clic, rendue si la réponse échoue
	static previous = new WeakMap();

	// Échap ferme la recherche à l'enfoncement, et le panneau qui la porte au relâchement
	// (`Lime.Panel.closeEscape()`) : le relâchement qui suit est retenu ici, le champ n'existant plus alors
	static escaping = false;

	static pick(button) {

		const row = button.closest('.util-table-row');

		this.previous.set(button, row.cloneNode(true));

		const chosen = button.classList.contains('btn-chosen');

		row.qsa('.company-nature-pick', node => node.classList.remove('btn-chosen'));

		if(chosen === false) {
			button.classList.add('btn-chosen');
		}

	}

	static release(button, failed) {

		if(this.previous.has(button) === false) {
			return;
		}

		if(failed && button.isConnected) {
			button.closest('.util-table-row').replaceWith(this.previous.get(button));
		}

		this.previous.delete(button);

	}

	// Le formulaire passe avant son champ : le curseur posé ici ouvre la liste dès que l'autocomplétion démarre
	static focusSearch(form) {
		form.qs('input[data-autocomplete-field]').focus();
	}

	// Sans choix, la recherche rend la place à « Autre nature… », que la ligne garde caché pendant qu'elle est ouverte
	static closeSearch(form) {

		const row = form.closest('.util-table-row');

		row.classList.remove('company-nature-searching');
		row.qs('.company-nature-other > a[hidden]', link => link.removeAttribute('hidden'));

		form.remove();

	}

}

document.addEventListener('ajaxBeforeFetch', e => {

	const trigger = e.detail.trigger;

	if(trigger instanceof Element && trigger.matches('.company-nature-pick')) {
		CompanyNatureAdmin.pick(trigger);
	}

});

document.addEventListener('ajaxAfterFetch', e => {

	const trigger = e.detail.trigger;

	if(trigger instanceof Element) {
		CompanyNatureAdmin.release(trigger, e.detail.failed);
	}

});

// Choisir une nature tranche aussitôt. La croix du champ, qui choisit une valeur vide, ne tranche rien.
document.delegateEventListener('autocompleteSelect', '.company-nature-search input', function(e) {

	if(e.detail.value === '') {
		return;
	}

	this.dispatchEvent(new CustomEvent('submit'));

});

// Échap referme la recherche, et non le panneau qui la porte (`Lime.Panel.closeEscape()`)
document.addEventListener('keydown', e => {

	if(e.key !== 'Escape' || e.target.matches('.company-nature-search input') === false) {
		return;
	}

	e.preventDefault();
	e.stopPropagation();

	CompanyNatureAdmin.escaping = true;
	CompanyNatureAdmin.closeSearch(e.target.closest('.company-nature-search'));

}, true);

document.addEventListener('keyup', e => {

	if(e.key !== 'Escape' || CompanyNatureAdmin.escaping === false) {
		return;
	}

	e.stopPropagation();

	CompanyNatureAdmin.escaping = false;

}, true);

// Un clic hors de la recherche la referme. La liste en plein écran, au doigt, est posée hors de la ligne.
document.addEventListener('click', e => {

	qsa('.company-nature-searching .company-nature-search', form => {

		if(form.contains(e.target) === false && e.target.closest('.autocomplete-wrapper') === null) {
			CompanyNatureAdmin.closeSearch(form);
		}

	});

});
