class AmapReferent {

	/**
	 * Le panneau qui désigne une personne chez plusieurs producteurs (`ReferentUi::createCollection()`), relu à
	 * chaque choix d'adhérent et à chaque case. La personne choisie, chaque producteur qu'elle suit déjà porte son
	 * badge et ne compte pas, et elle sort de la liste des autres référents. Le bouton compte les producteurs
	 * cochés qu'elle ne suit pas, et la phrase sous les cases nomme ceux d'entre eux qui laissent leurs référents
	 * modifier les produits des contrats.
	 *
	 * Le serveur refait le même tri (`ReferentLib::prepareCreateCollection()`) : ce qui est montré ici ne décide
	 * de rien.
	 */
	static refresh(form, user) {

		const composed = [];
		let count = 0;

		form.qsa('input[name="producers[]"]', input => {

			const referents = (input.dataset.referents === '') ? [] : input.dataset.referents.split(' ');
			const followed = (user !== '' && referents.includes(user));

			const item = input.firstParent('.field-radio-group-item');

			item.qs('.badge').classList.toggle('hide', followed === false);
			item.qsa('[data-user]', node => node.classList.toggle('hide', node.dataset.user === user));

			if(input.checked && followed === false) {

				count++;

				if(input.dataset.compose !== undefined) {
					composed.push(input.dataset.compose);
				}

			}

		});

		const compose = form.qs('#amap-referent-compose');

		compose.classList.toggle('hide', composed.length === 0);

		if(composed.length > 0) {
			compose.qs('span').textContent = (composed.length === 1)
				? composed[0]
				: compose.dataset.and.replace('{list}', composed.slice(0, -1).join(', ')).replace('{last}', composed[composed.length - 1]);
		}

		const submit = form.qs('[type="submit"]');

		// Personne à désigner, ou rien à lui ajouter : le serveur refuserait l'envoi.
		submit.disabled = (user === '' || count === 0);
		submit.textContent = ((count > 1) ? submit.dataset.labelPlural : submit.dataset.labelSingular).replace('{value}', count);

	}

	static getUser(form) {
		return form.qs('input[type="hidden"][name="user"]')?.value ?? '';
	}

}

document.delegateEventListener('autocompleteSelect', '#amap-referent-collection [data-autocomplete-field="user"]', e => {
	AmapReferent.refresh(e.target.form, String(e.detail.value ?? ''));
});

// Une recherche repartie retire le champ caché : plus personne n'est choisi.
document.delegateEventListener('autocompleteSource', '#amap-referent-collection [data-autocomplete-field="user"]', e => {
	AmapReferent.refresh(e.target.form, '');
});

document.delegateEventListener('change', '#amap-referent-collection [name="producers[]"]', e => {
	AmapReferent.refresh(e.target.form, AmapReferent.getUser(e.target.form));
});
