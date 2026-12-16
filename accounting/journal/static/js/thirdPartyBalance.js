/**
 * Le lettrage manuel de la vue d'un tiers (bout 22 de l'étude de l'engagement) : l'écart des écritures
 * cochées, le geste allumé dès deux écritures, et les cases de l'autre compte grisées dès la première
 * case cochée, un lettrage ne réunissant qu'un compte. Le serveur refuse les mêmes cas
 * (`LetteringLib::letter()`) : ici, on évite seulement le geste inutile.
 *
 * Le lettrage partiel (arbitré le 04/10/2026) : une case d'un groupe partiel coche ou décoche tout son
 * groupe, le geste se lit « Lettrer partiellement » tant qu'il reste à régler, et reste éteint sur une
 * sélection qui est déjà exactement un groupe partiel. Un trop-perçu se lettre en entier : le serveur
 * coupe le dernier règlement.
 */
class JournalThirdPartyLettering {

	static changeAccount(target) {

		qsa('#journal-third-party-lettering [name="batch[]"]', field => {
			if(field.dataset.account === target.dataset.account) {
				field.checked = target.checked;
			}
		});

		this.update();

	}

	static changeLine(target) {

		if(target.dataset.lettering !== '') {
			qsa('#journal-third-party-lettering [name="batch[]"]', field => {
				if(field.dataset.lettering === target.dataset.lettering) {
					field.checked = target.checked;
				}
			});
		}

		this.update();

	}

	static hide() {

		Batch.hideSelection('#batch-lettering');

		this.update();

	}

	static update() {

		const table = qs('#journal-third-party-lettering');

		if(table === null || qs('#batch-lettering') === null) {
			return;
		}

		// Lire d'abord, écrire ensuite : le compte de la sélection décide de l'état de toutes les cases.
		const fields = Array.from(table.querySelectorAll('[name="batch[]"]'));
		const fieldsAll = Array.from(table.querySelectorAll('.batch-all'));

		const fieldFirst = fields.find(field => field.checked);
		const account = (fieldFirst === undefined) ? null : fieldFirst.dataset.account;

		fields.forEach(field => {
			field.disabled = (account !== null && field.dataset.account !== account);
			field.closest('tr').classList.toggle('util-tr-group-selected', field.checked);
		});

		fieldsAll.forEach(fieldAll => {
			fieldAll.disabled = (account !== null && fieldAll.dataset.account !== account);
			fieldAll.checked = fields
				.filter(field => field.dataset.account === fieldAll.dataset.account)
				.every(field => field.checked);
		});

		Batch.changeSelection('#batch-lettering', null, function(selection) {

			let gap = 0;
			selection.forEach(field => gap += parseFloat(field.dataset.batchAmount));
			gap = Math.round(gap * 100) / 100;

			const letterings = new Set(Array.from(selection).map(field => field.dataset.lettering));
			const lettering = (letterings.size === 1) ? selection[0].dataset.lettering : '';
			const isUnchanged = (
				lettering !== '' &&
				selection.length === fields.filter(field => field.dataset.lettering === lettering).length
			);

			const action = qs('#batch-lettering-letter');

			qs('#batch-lettering .batch-item-number').innerHTML = money(Math.abs(gap), 2);
			action.querySelector('span').innerHTML = (gap > 0) ? action.dataset.labelPartial : action.dataset.labelSettled;
			action.classList.toggle('disabled', selection.length < 2 || isUnchanged);

		});

	}

}
