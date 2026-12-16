class Reconciliate {

	static sheetRow = null;
	static cardsObserver = null;

	// Le rang dont la feuille a enregistré le mode de règlement, que le rechargement qui suit remplace (`followResponse()`)
	static sheetKeep = null;

	// La case d'un indice coche les rangs de son `tbody`, sous sa tête
	static toggleGroupSelection(target) {

		CheckboxField.all(target.firstParent('tbody'), target.checked, '[name^="batch[]"]');

		this.changeSelection(target);

	}

	static changeSelection(target) {

		return Batch.changeSelection('#batch-reconciliate', null, function(selection) {

			let amount = 0.0;

			selection.forEach(node => {
				amount += parseFloat(node.dataset.batchAmount);
			});

			qs(
				'.batch-item-number',
				node => {
					node.innerHTML = money(amount, 2);
				}
			);

			// Batch envoie chaque case sous ids[] : une case de justificatif part sous proofs[], son nom
			qsa('#batch-reconciliate [data-batch-contains~="post"], #batch-reconciliate [data-batch-contains~="get"]', node => {

				const values = [];

				selection.filter('[data-batch~="'+ node.dataset.batchTest +'"]').forEach(field => {
					values[values.length] = [field.dataset.batchName, field.value];
				});

				node.setAttribute(node.dataset.batchContains.includes('post') ? 'data-ajax-body' : 'data-ajax-query-string', JSON.stringify(values));

			});

		});

	}

	/**
	 * Le toucher d'une carte, que son lien couvre, ouvre la feuille du rang. Une case, un bouton et un lien de la
	 * table restent à leur geste.
	 */
	static touch(event) {

		const link = event.target.closest('a.util-link-cover');
		const row = event.target.closest('.reconciliate-list-table > tbody > tr');

		if(link === null || row === null || this.isCards(row) === false) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		this.openSheet(row);

	}

	/** La page n'a qu'une feuille, que remplit le `<template>` du rang touché. */
	static openSheet(row) {

		qs('#reconciliate-sheet', sheet => {

			this.sheetRow = row;

			// La liste quitte la carte sans que la page se recharge quand la fenêtre passe 768 px : une tablette tournée
			this.cardsObserver?.disconnect();
			this.cardsObserver = new ResizeObserver(() => this.followCards());
			this.cardsObserver.observe(row.parentElement);

			const panel = sheet.qs('.util-sheet-panel');

			panel.innerHTML = '';
			panel.appendChild(row.qs('template').content.cloneNode(true));

			sheet.hidden = false;
			document.body.classList.add('util-sheet-open');

			panel.onkeydown = event => {
				if(event.key === 'Escape') {
					this.closeSheet();
				}
			};
			panel.focus();

		});

	}

	static closeSheet() {

		qs('#reconciliate-sheet', sheet => {
			sheet.hidden = true;
			sheet.qs('.util-sheet-panel').innerHTML = '';
		});

		document.body.classList.remove('util-sheet-open');

		if(this.sheetRow?.isConnected) {
			this.sheetRow.qs('a.util-link-cover').focus();
		}

		this.sheetRow = null;

		this.cardsObserver?.disconnect();
		this.cardsObserver = null;

	}

	/** Un rang qu'une réponse a retiré de la page n'est plus une carte, et son `parentElement` peut valoir `null`. */
	static isCards(row) {
		return (row.isConnected && window.getComputedStyle(row.parentElement).getPropertyValue('--util-table-stack-cards').trim() === '1');
	}

	static followCards() {

		if(this.sheetRow !== null && this.isCards(this.sheetRow) === false) {
			this.closeSheet();
		}

	}

	/**
	 * Le mode de règlement enregistré depuis la feuille (le seul formulaire qu'elle porte) recharge la page, qui
	 * remplace le rang et la feuille, et peut rendre « Rapprocher » possible. La feuille se rouvre alors sur le rang
	 * qui porte la même ancre, tant qu'il est en carte. Le rang gardé reste dans la page jusqu'à la réponse du
	 * rechargement, qui arrive après celle du formulaire.
	 */
	static followResponse(event) {

		const trigger = event.detail.trigger;

		if(event.detail.failed) {
			this.sheetKeep = null;
			return;
		}

		if(trigger instanceof Element && trigger.closest('#reconciliate-sheet form') !== null) {
			this.sheetKeep = this.sheetRow;
			return;
		}

		if(this.sheetKeep === null || this.sheetKeep.isConnected) {
			return;
		}

		const row = qs('#'+ this.sheetKeep.id);

		this.sheetKeep = null;

		if(row !== null && this.isCards(row)) {
			this.openSheet(row);
		} else {
			this.closeSheet();
		}

	}

}

// Sur `window`, avant les liens que le cadriciel écoute en capture sur `document`, qui suivraient l'adresse du lien
window.addEventListener('click', event => Reconciliate.touch(event), true);

document.addEventListener('ajaxAfterFetch', event => Reconciliate.followResponse(event));

// Une navigation remplace la page sous la feuille : elle ne doit garder ni la feuille ni le défilement bloqué
document.addEventListener('navigation.wakeup', () => {
	Reconciliate.sheetRow = null;
	Reconciliate.sheetKeep = null;
	Reconciliate.cardsObserver?.disconnect();
	Reconciliate.cardsObserver = null;
	document.body.classList.remove('util-sheet-open');
});
