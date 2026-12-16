/**
 * Les lignes d'un formulaire qu'on ajoute, retire et range à la poignée (`\main\FormRowsUi`).
 * L'ordre part avec le formulaire : rien ne s'envoie au dépôt.
 *
 * Le bouton d'ajout, à côté de la table, porte le gabarit d'une ligne neuve (`data-form-template`),
 * le prochain rang libre (`data-index`), jamais réutilisé pour qu'une ligne retirée ne laisse pas
 * deux lignes au même nom, et le nombre de lignes permis (`data-max`), au-delà duquel il disparait,
 * le serveur gardant le dernier mot. `data-form-focus` nomme le champ de la ligne neuve qui reçoit le
 * focus, quand ce n'est pas son premier champ.
 */
class MainFormRows {

	static init(table) {
		MainSort.create(table, '[data-form-row]');
	}

	static add(button) {

		const table = button.parentElement.qs('[data-form-rows]');
		const index = parseInt(button.dataset.index);

		table.insertAdjacentHTML('beforeend', qs(button.dataset.formTemplate).innerHTML.replaceAll('{index}', index));

		button.dataset.index = index + 1;

		MainFormRows.refresh(table);

		table.lastElementChild.qs(button.dataset.formFocus ?? 'input:not([type="hidden"]), textarea').focus();

	}

	static remove(link) {

		const row = link.firstParent('[data-form-row]');
		const table = row.parentElement;

		row.remove();

		MainFormRows.refresh(table);

	}

	static refresh(table) {

		const button = table.parentElement.qs('[data-form-template]');

		button.classList.toggle('hide', table.qsa('[data-form-row]').length >= parseInt(button.dataset.max));

	}

}
