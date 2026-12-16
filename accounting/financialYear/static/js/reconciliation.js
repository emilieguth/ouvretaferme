// L'écran de clôture est lui-même un formulaire, celui qui poste la clôture. Un formulaire imbriqué
// est supprimé par le parseur HTML sans le moindre signal, et ses champs se rattachent alors au
// formulaire extérieur : le montant d'un rapprochement partait dans la requête de clôture. Les deux
// envois ci-dessous ramassent donc leurs valeurs à la main et passent par Ajax.Query.
class FinancialYearReconciliation {

	// Les cases qui font la sélection d'un point : une pièce proposée, ou une ligne saisie à la main.
	// Une pièce sans numéro de compte ne se coche pas, et les cases de tête ne l'attendent pas pour
	// se dire cochées.
	static SELECTION_INPUTS = 'input[name="candidate[]"]:not(:disabled), input[name^="manual["]';

	static save(button) {

		FinancialYearReconciliation.remember(button);

		const block = button.closest('.financial-year-reconciliation-form');

		const body = new FormData();

		body.append('id', block.dataset.financialYear);
		body.append('checkKey', block.dataset.checkKey);

		// Les champs vides partent quand même : c'est ainsi qu'un rapprochement se retire, et les
		// omettre laisserait en base une valeur que l'utilisateur vient d'effacer.
		block.qsa('input[name^="amount["]').forEach(input => body.append(input.name, input.value));

		new Ajax.Query(block)
			.url(block.dataset.url)
			.body(body)
			.fetch();

	}

	// Ce qui n'était pas du capital dans une échéance se partage entre intérêts et assurance. Les deux
	// montants se recalculent à la saisie : l'utilisateur relit l'écriture avant de la passer, et une
	// table qui ne bougerait pas lui montrerait autre chose que ce qui va s'écrire.
	static split(input) {

		const block = input.closest('.financial-year-reconciliation-entry');
		const total = parseFloat(block.dataset.amount);
		const insurance = Math.min(Math.max(parseFloat(input.value) || 0, 0), total);

		FinancialYearReconciliation.setLine(block, 'insurance', insurance);
		FinancialYearReconciliation.setLine(block, 'interests', Math.round((total - insurance) * 100) / 100);

		// Le bouton poste ses attributs post-* : la ventilation s'y recopie tout de suite, et non au
		// clic, où elle dépendrait de l'ordre entre cet écouteur et celui du framework.
		block.qsa('[post-insurance]').forEach(button => button.setAttribute('post-insurance', insurance));

	}

	static setLine(block, role, amount) {

		const line = block.qs('[data-line="' + role + '"]');

		if(line === null) {
			return;
		}

		// Une ligne à zéro ne s'écrira pas : la masquer évite d'annoncer une écriture à trois lignes
		// dont l'une sera absente du journal.
		line.classList.toggle('hide', amount === 0);
		line.qs('.financial-year-reconciliation-debit').innerHTML = amount.toFixed(2).replace('.', ',') + '\u00a0€';

	}

	static choose(id) {

		qs('#' + id + '-input').click();

	}

	// Chacun de ces gestes répond par un rechargement de l'écran, où la pile des points à confronter
	// repart repliée : elle l'est par défaut, et c'est voulu. Mais se faire refermer la boîte sous les
	// yeux juste après y avoir saisi quelque chose oblige à la rouvrir à chaque enregistrement, et
	// fait douter que la saisie ait été prise.
	static remember(node) {

		const key = node.closest('.util-card')?.qs('[data-check-key]')?.dataset.checkKey;

		if(key) {
			sessionStorage.setItem(FinancialYearReconciliation.REOPEN, key);
		}

	}

	static reopen(block) {

		const key = sessionStorage.getItem(FinancialYearReconciliation.REOPEN);

		if(key === null || block.dataset.checkKey !== key) {
			return;
		}

		// Retirée tout de suite : la pile ne doit se rouvrir qu'au retour du geste, pas à chaque
		// passage sur l'écran pour le reste de la session.
		sessionStorage.removeItem(FinancialYearReconciliation.REOPEN);

		block.closest('.util-deck')?.classList.add('util-deck-open');

	}

	// Les FNP et FAE, les CCA et PCA : ce qui part est la sélection, les cases cochées et les lignes
	// saisies cochées, jamais un montant de candidate, que le serveur relit dans la comptabilité.
	static saveSelection(button) {

		FinancialYearReconciliation.remember(button);

		const block = button.closest('.financial-year-reconciliation-form');

		const body = new FormData();

		body.append('id', block.dataset.financialYear);
		body.append('checkKey', block.dataset.checkKey);

		FinancialYearReconciliation.collectSelection(block, false).forEach(([name, value]) => body.append(name, value));

		new Ajax.Query(block)
			.url(block.dataset.url)
			.body(body)
			.fetch()
			.then(() => FinancialYearReconciliation.showError(block));

	}

	static showError(block) {

		const wrapper = block.qs('.form-error-wrapper');

		if(wrapper === null) {
			return;
		}

		const target = wrapper.closest('tbody.tbody-group-sub');

		if(target !== null) {
			target.previousElementSibling.classList.add('tbody-group-open');
		}

		wrapper.scrollIntoView({block: 'center', behavior: 'smooth'});

	}

	// Chaque case ou champ touché redemande l'écriture au serveur : le tableau des lignes proposées
	// doit être celui qui sera écrit, pas une somme faite ici. Une ligne saisie à moitié ne part en
	// aperçu que par ses montants, sous `partial[]`, pour compter au total sans rendre un refus à
	// chaque frappe ; elle part entière à l'enregistrement, où le refus s'accroche à son champ. La
	// sélection part dans le corps et non dans l'URL : la case d'un groupe en coche des centaines
	// d'un coup, 371 pièces chez une structure, et le serveur refuse alors l'URL (414).
	static previewSelection(node, extra = {}) {

		const block = node.closest('.financial-year-reconciliation-form');

		FinancialYearReconciliation.updateGroups(block);
		FinancialYearReconciliation.updateDeducted(block);

		const pending = FinancialYearReconciliation.previewsPending.get(block);

		if(pending !== undefined) {

			if(extra.add === undefined) {
				pending.requested = true;
				Object.assign(pending.extra, extra);
			} else {
				pending.adds.push(extra);
			}

			return;

		}

		FinancialYearReconciliation.previewsPending.set(block, {requested: false, extra: {}, adds: []});

		if(extra.add !== undefined) {
			extra = {...extra, index: Math.max(-1, ...Array.from(block.qsa('tr[data-manual]'), row => parseInt(row.dataset.manual))) + 1};
		}

		const body = new FormData();

		body.append('id', block.dataset.financialYear);

		FinancialYearReconciliation.collectSelection(block, true).forEach(([name, value]) => body.append(name, value));
		Object.entries(extra).forEach(([name, value]) => body.append(name, value));

		const done = () => {

			const {requested, extra: extraPending, adds} = FinancialYearReconciliation.previewsPending.get(block);

			FinancialYearReconciliation.previewsPending.delete(block);

			if(adds.length > 0) {
				FinancialYearReconciliation.previewSelection(block, {...extraPending, ...adds.shift()});
				FinancialYearReconciliation.previewsPending.get(block).adds.push(...adds);
			} else if(requested) {
				FinancialYearReconciliation.previewSelection(block, extraPending);
			}

		};

		new Ajax.Query(block)
			.lockAs('preview')
			.url(block.dataset.previewUrl)
			.body(body)
			.fetch()
			.then(done, done);

	}

	static previewsPending = new WeakMap();

	static collectSelection(block, completeOnly) {

		const values = [];

		block.qsa('input[name="candidate[]"]:checked:not(:disabled)').forEach(input => values.push([input.name, input.value]));
		block.qsa('input[data-sale-breakdown]').forEach(input => values.push([input.name, input.value]));
		block.qsa('input[data-private-share]').forEach(input => values.push([input.name, input.value]));
		block.qsa('input[data-self-consumption]:not([type="radio"]), input[data-self-consumption][type="radio"]:checked').forEach(input => values.push([input.name, input.value]));
		block.qsa('[data-self-consumption-account] input[name="account"]').forEach(input => values.push([input.name, input.value]));
		block.qsa('[data-proof-account] input[name^="accountNumber["]').forEach(input => values.push([input.name, input.value]));

		block.qsa('tr[data-manual]').forEach(row => {

			if(row.qs('input[name^="manual["]').checked === false) {
				return;
			}

			if(completeOnly && FinancialYearReconciliation.isManualComplete(block, row) === false) {
				FinancialYearReconciliation.collectPartial(row).forEach(value => values.push(value));
				return;
			}

			// Le champ de recherche d'un autocomplete porte le nom de son conteneur, pas celui de la
			// propriété : ce qui part est le champ caché qu'il a posé.
			row.qsa('input[name]:not([name^="autocomplete-"])').forEach(input => values.push([input.name, input.value]));

		});

		return values;

	}

	static collectPartial(row) {

		const amount = row.qs('input[name^="amount["]');

		if(amount === null || amount.value === '') {
			return [];
		}

		return [['partial[]', amount.name.slice('amount['.length, -1)]].concat(
			Array.from(row.qsa('input[name^="family["], input[name^="amount["], input[name^="vat["]')).map(input => [input.name, input.value])
		);

	}

	// Les champs sans lesquels une ligne saisie n'a rien à montrer en aperçu : chaque point nomme
	// les siens sur son bloc, le tiers, le libellé, le compte et le HT d'une FNP, la seule écriture
	// d'une CCA, dont le serveur déduit le reste.
	static isManualComplete(block, row) {

		// Un champ d'autocomplétion empile un hidden à chaque choix, la croix comprise, et le serveur
		// lit le dernier posté : c'est donc le dernier qui dit si le champ est rempli.
		return block.dataset.manualComplete.split(' ').every(property => {
			const inputs = row.qsa('input[name^="' + property + '["]');
			return inputs.length > 0 && inputs[inputs.length - 1].value !== '';
		});

	}

	static addManual(button) {

		const extra = {add: 1};

		// Sous un autre nom que les champs family[index] des lignes déjà saisies : les deux dans la même
		// requête, le dernier lu écraserait l'autre.
		if(button.dataset.family !== undefined) {
			extra.addFamily = button.dataset.family;
		}

		FinancialYearReconciliation.previewSelection(button, extra);

	}

	// La ligne rendue par le serveur entre dans le tableau devant le bouton d'ajout, ou au bout de
	// son groupe quand les lignes sont groupées, puis ses champs s'amorcent comme au chargement de la
	// page, l'autocomplétion du tiers et du compte en dépendant. Le groupe des saisies à la main est
	// posé masqué tant qu'il est vide : il apparaît, ouvert, avec sa première ligne.
	static insertManual(targetId, html) {

		const target = qs('#' + targetId);

		let row;

		if(target.tagName === 'TBODY') {

			target.insertAdjacentHTML('beforeend', html);
			row = target.lastElementChild;

			const head = target.previousElementSibling;

			target.classList.remove('hide');
			head.classList.remove('hide');
			head.classList.add('tbody-group-open');

		} else {

			target.insertAdjacentHTML('beforebegin', html);
			row = target.previousElementSibling;

		}

		row.parseScripts();
		row.parseRender();

		FinancialYearReconciliation.updateGroups(row.closest('.financial-year-reconciliation-form'));

		row.qs('input[type="text"]').focus();

	}

	// La ligne que le serveur a complétée, une écriture choisie qui pose sa période et sa part,
	// remplace celle que l'utilisateur remplissait, et la main passe au premier champ resté vide.
	static fillManual(blockId, index, html) {

		const row = qs('#' + blockId + ' tr[data-manual="' + index + '"]');

		row.insertAdjacentHTML('afterend', html);

		const filled = row.nextElementSibling;

		row.remove();

		filled.parseScripts();
		filled.parseRender();

		Array.from(filled.qsa('input[type="date"], input[type="number"]')).find(input => input.value === '')?.focus();

	}

	static toggleSelection(master) {

		const block = master.closest('.financial-year-reconciliation-form');

		CheckboxField.all(block, master.checked, FinancialYearReconciliation.SELECTION_INPUTS);

		FinancialYearReconciliation.previewSelection(master);

	}

	// La case d'un groupe coche ou décoche toutes les lignes du corps qui le suit.
	static toggleGroup(box) {

		CheckboxField.all(box.closest('tbody').nextElementSibling, box.checked, FinancialYearReconciliation.SELECTION_INPUTS);

		FinancialYearReconciliation.previewSelection(box);

	}

	// Chaque case de tête, celle d'un groupe comme celle du tableau, dit si tout ce qu'elle couvre est
	// coché, et passe à l'état intermédiaire quand une partie seulement l'est. Le compteur d'un groupe
	// dit ses lignes, une saisie encore incomplète comprise, que l'aperçu ne voit pas. Un tableau sans
	// groupe n'a que la case du tableau, posée deux fois : dans sa tête, et dans la rangée qui la
	// remplace quand les lignes se lisent en cartes.
	static updateGroups(block) {

		const inputs = Array.from(block.qsa(FinancialYearReconciliation.SELECTION_INPUTS));

		block.qsa('input[data-selection-all]').forEach(box => FinancialYearReconciliation.updateBox(box, inputs));

		block.qsa('tbody.tbody-group-fold').forEach(head => {
			FinancialYearReconciliation.updateBox(head.qs('input[type="checkbox"]'), FinancialYearReconciliation.getGroupInputs(head));
			head.qs('.util-counter').innerHTML = head.nextElementSibling.qsa('tr:not([data-deducted])').length;
		});

	}

	// La phrase sous une facture dont la TVA est déjà déduite suit sa case : l'aperçu ne rend que
	// l'écriture, pas le tableau, donc elle se cache ici dès que la facture est cochée.
	static updateDeducted(block) {

		block.qsa('tr[data-deducted]').forEach(row => {
			row.classList.toggle('hide', row.previousElementSibling.qs('input[name="candidate[]"]').checked);
		});

	}

	static getGroupInputs(head) {

		return Array.from(head.nextElementSibling.qsa(FinancialYearReconciliation.SELECTION_INPUTS));

	}

	static updateBox(box, inputs) {

		// En lecture, aucune case : l'exercice clos ne se sélectionne plus.
		if(box === null) {
			return;
		}

		const checked = inputs.filter(input => input.checked).length;

		// Sans case active à couvrir, celle de tête se grise comme les cases qu'elle couvre
		box.disabled = (inputs.length === 0);
		box.checked = (inputs.length > 0 && checked === inputs.length);
		box.indeterminate = (checked > 0 && checked < inputs.length);

	}

	// Le TTC d'une FNP saisie, le seul chiffre calculé ici : il ne va pas au journal, il fait lire
	// la ligne pendant qu'on la remplit.
	static sumManual(input) {

		const row = input.closest('tr[data-manual]');

		const amount = parseFloat(row.qs('input[name^="amount["]').value) || 0;
		const vat = parseFloat(row.qs('input[name^="vat["]').value) || 0;

		row.qs('[data-manual-total]').innerHTML = (Math.round((amount + vat) * 100) / 100).toFixed(2).replace('.', ',') + '\u00a0€';

	}

	// Le tiers, le compte ou l'écriture d'une ligne saisie se choisissent dans une autocomplétion,
	// qui n'émet pas de change : c'est son événement de sélection, envoyé au bloc, qui redemande
	// l'aperçu, et il part aussi quand la croix vide le champ.
	static watchSelection(block) {

		block.addEventListener('autocompleteSelect', event => {
			FinancialYearReconciliation.updateAccountBox(event.detail.input);
			FinancialYearReconciliation.previewSelection(event.detail.input);
		});

	}

	static updateAccountBox(input) {

		const cell = input.closest('[data-wrapper^="accountNumber["]');

		if(cell === null) {
			return;
		}

		// Le dernier hidden empilé est celui que le serveur lit (`isManualComplete()`), la croix comprise
		const inputs = cell.qsa('input[name^="accountNumber["]');
		const isEmpty = (inputs[inputs.length - 1].value === '');

		Lime.Alert.hideErrors(cell);
		cell.classList.remove('form-error-wrapper');

		cell.qs('[data-account-missing]').classList.toggle('hide', isEmpty === false);

		if(cell.matches('[data-proof-account]') === false) {
			return;
		}

		const box = cell.closest('tr').qs('input[name="candidate[]"]');

		box.disabled = isEmpty;

		if(isEmpty) {
			box.checked = false;
		}

	}

	static upload(input) {

		if(input.files.length === 0) {
			return;
		}

		FinancialYearReconciliation.remember(input);

		const body = new FormData();

		// Une action d'écriture lit son élément en POST : l'exercice, le point et le compte visés
		// voyagent donc dans le corps, jamais en paramètre d'URL.
		body.append('id', input.dataset.financialYear);
		body.append('checkKey', input.dataset.checkKey);
		body.append('reference', input.dataset.reference);
		body.append('reconciliationFile', input.files[0]);

		new Ajax.Query(input.closest('.util-card'))
			.url(input.dataset.url)
			.body(body)
			.fetch();

	}

}

FinancialYearReconciliation.REOPEN = 'financialYearReconciliationReopen';
