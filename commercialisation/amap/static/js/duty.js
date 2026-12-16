class AmapDuty {

	/**
	 * Ajoute une ligne vide au groupe du bouton, clonée du gabarit que le panneau porte. Une AMAP de
	 * plusieurs points a un groupe par point, et la ligne prend le point du sien (`data-point`).
	 *
	 * L'index ne se déduit pas du nombre de lignes : une ligne retirée au milieu laisserait deux fois
	 * le même index, et `buildIndex()` n'en verrait plus qu'une. Il ne fait donc que croître, et la
	 * liste le porte, pour que les boutons de tous les groupes puisent dans le même compteur.
	 */
	static addLine(button) {

		const list = qs('#amap-duty-lines');
		const template = qs('#amap-duty-template');

		if(list === null || template === null) {
			return;
		}

		const lines = button.firstParent('.amap-duty-group').qs('.amap-duty-group-lines');
		const index = parseInt(list.dataset.index);

		lines.insertAdjacentHTML('beforeend', template.innerHTML
			.replaceAll('{index}', index)
			.replaceAll('{point}', button.dataset.point));

		list.dataset.index = index + 1;

		this.refresh();

		lines.lastElementChild.qs('input[type="text"]').focus();

	}

	static removeLine(button) {

		button.firstParent('.amap-duty-line').remove();

		this.refresh();

	}

	/** Le plafond est celui du serveur (`Duty::LIMIT`), qui refuse de toute façon ce qui le dépasse. */
	static refresh() {

		const list = qs('#amap-duty-lines');

		if(list === null) {
			return;
		}

		const full = (list.qsa('.amap-duty-line').length >= parseInt(list.dataset.limit));

		list.qsa('.amap-duty-add', button => button.classList.toggle('hide', full));

	}

}

document.delegateEventListener('click', '.amap-duty-add', e => {

	AmapDuty.addLine(e.delegateTarget);

});

document.delegateEventListener('click', '.amap-duty-remove', e => {

	AmapDuty.removeLine(e.delegateTarget);

});
