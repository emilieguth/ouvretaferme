/*
 * Le repli d'un groupe de rangs `util-table` : un clic sur `util-table-group-toggle` ouvre ou ferme le groupe dont
 * il est la tête (`util-table-group-fold`). Les rangs du groupe sont les frères `util-table-group-sub` qui suivent
 * la tête, jusqu'au premier rang qui n'en est pas : aucun sélecteur de voisin ne s'arrête à cette limite, d'où
 * l'état posé sur chaque rang. Une tête qui porte `data-group` désigne autrement les siens (`getRows()`). Replier
 * un groupe décoche ses rangs, et la case de tête de la liste s'il en décoche un (`uncheck()`).
 *
 * Le délégué est posé sur `document` : il vaut pour toute liste présente ou à venir, y compris après une
 * navigation ajax, et il n'y a rien à initialiser au réveil.
 */
class MainTableGroup {

	static toggle(toggle) {

		const group = toggle.closest('.util-table-group-fold');
		const open = group.classList.toggle('util-table-group-open');
		const rows = MainTableGroup.getRows(group);

		rows.forEach(row => row.classList.toggle('hide', open === false));

		if(open === false) {
			MainTableGroup.uncheck(group, rows);
		}

	}

	// Une action groupée porterait sinon sur des rangs qu'on ne voit plus. La case se décoche comme sous un clic,
	// par les événements qu'il émet, pour que l'écouteur de l'écran recompte sa sélection lui-même : ce script ne
	// connaît ni la barre ni le compteur. Ils remontent, comme ceux d'un clic, pour qu'un écouteur délégué les
	// reçoive aussi. Seules les cases de sélection (batch[]) sont touchées, un réglage posé dans un rang garde
	// sa valeur, et rien ne se recoche à la réouverture.
	static uncheck(group, rows) {

		const fields = rows.flatMap(row => Array.from(row.querySelectorAll('[name="batch[]"]:checked:not(:disabled)')));

		fields.forEach(field => {

			field.checked = false;
			field.dispatchEvent(new Event('input', {bubbles: true}));
			field.dispatchEvent(new Event('change', {bubbles: true}));

		});

		// La case de tête de la liste ne dirait plus vrai, et un premier clic ne ferait que la décocher. Elle se décoche
		// sans événement, comme sous Batch.hideSelection() : le sien la ferait tout décocher. Elle se cherche dans le
		// parent de la tête du groupe, la liste quand ses rangs suivent la tête ; une tête à data-group ne la trouve
		// que si la liste la pose dans ce même parent. La case qui coche un groupe (batch-all-group) dit l'état de ce
		// seul groupe, que le repli d'un autre ne change pas.
		if(fields.length > 0) {
			group.parentElement.querySelectorAll('.batch-all:not(.batch-all-group)').forEach(field => field.checked = false);
		}

	}

	// Une tête qui porte data-group range des rangs que l'ordre du balisage disperse (util-deck-by-group-sm-down) :
	// ce sont les rangs de son parent au même data-group.
	static getRows(group) {

		if(group.dataset.group !== undefined) {
			return Array.from(group.parentElement.querySelectorAll(':scope > .util-table-group-sub[data-group="'+ CSS.escape(group.dataset.group) +'"]'));
		}

		const rows = [];
		let row = group.nextElementSibling;

		while(row !== null && row.classList.contains('util-table-group-sub')) {
			rows.push(row);
			row = row.nextElementSibling;
		}

		return rows;

	}

}

document.delegateEventListener('click', '.util-table-group-fold .util-table-group-toggle', function(e) {

	e.preventDefault();

	MainTableGroup.toggle(this);

});
