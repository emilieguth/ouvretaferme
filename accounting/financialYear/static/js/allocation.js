/**
 * L'écran d'affectation du résultat : le compteur vivant et le dépôt du procès-verbal.
 *
 * Classe préfixée par le package, comme toutes les classes JS de premier niveau : elles partagent
 * un seul scope global, et deux packages qui déclarent la même `class X` font tomber le second
 * fichier en entier, silencieusement, dès qu'on navigue de l'un à l'autre en ajax.
 */
class FinancialYearAllocation {

	/**
	 * Recalcule le reste à affecter à chaque frappe.
	 *
	 * Sans ça, le compteur n'a aucun intérêt : il est rendu depuis les lignes enregistrées, et
	 * l'enregistrement n'accepte qu'une répartition complète — il ne pourrait donc afficher que
	 * 0 % ou 100 %, jamais l'état dans lequel on est en train de saisir.
	 */
	static refresh() {

		const counter = qs('#account-allocation-counter');

		if(counter === null) {
			return;
		}

		const total = parseFloat(counter.dataset.total);
		const allocated = FinancialYearAllocation.sum();
		const remaining = Math.round((total - allocated) * 100) / 100;

		const bar = qs('[data-allocation-bar]');

		if(bar !== null) {
			bar.style.width = Math.max(0, Math.min(100, total > 0 ? allocated / total * 100 : 0)) + '%';
		}

		const remainingNode = qs('[data-allocation-remaining]');

		if(remainingNode !== null) {
			remainingNode.innerHTML = FinancialYearAllocation.money(remaining);
			// Mêmes teintes qu'au rendu (`ResultAllocationUi::getCounter()`) : vert quand le compte
			// tombe juste, seul état qui permet d'enregistrer, rouge quand la saisie dépasse le
			// résultat, sans teinte tant qu'il reste à répartir.
			remainingNode.classList.toggle('color-success', remaining === 0);
			remainingNode.classList.toggle('color-danger', remaining < 0);
		}

		const allocatedNode = qs('[data-allocation-allocated]');

		if(allocatedNode !== null) {
			allocatedNode.innerHTML = FinancialYearAllocation.money(allocated);
		}

	}

	/**
	 * Ce qui est réparti. `except` écarte un champ du total — la ligne d'ajout quand on cherche ce
	 * qui reste à lui proposer, sans quoi elle se compterait elle-même et proposerait toujours zéro.
	 */
	static sum(except) {

		let allocated = 0;
		const withoutAccount = (FinancialYearAllocation.hasPendingAccount() === false);

		qsa('#account-allocation input[type="number"]', input => {

			if(input === except) {
				return;
			}

			// La part proposée sur la ligne d'ajout ne compte que si une destination y est choisie.
			// Elle est pré-remplie du reste : la compter d'office afficherait un compteur à zéro et
			// vert sur un écran où rien n'a encore été décidé.
			if(withoutAccount && input.name === 'newAmount') {
				return;
			}

			const value = parseFloat(input.value);

			if(isNaN(value) === false) {
				allocated += value;
			}

		});

		return Math.round(allocated * 100) / 100;

	}

	/** Une destination est-elle choisie sur la ligne d'ajout ? */
	static hasPendingAccount() {

		const field = qs('#account-allocation [data-autocomplete-field="accountLabel"]');

		return field !== null && FinancialYearAllocation.getSelectedValue(field) !== '';

	}

	/** Le format d'affichage du produit : espace insécable comme séparateur, virgule décimale. */
	static money(value) {

		return visibleThousands(value.toLocaleString('fr-FR', {minimumFractionDigits: 2, maximumFractionDigits: 2})) + ' €';

	}


	/**
	 * Fige la ligne en cours de saisie et rouvre une ligne vierge.
	 *
	 * Le montant part avec elle : c'est ce que l'utilisateur venait de taper, et le lui faire
	 * ressaisir serait le punir d'avoir voulu une seconde destination.
	 */
	static addRow() {

		const table = qs('#account-allocation');
		const addLine = table.qs('[data-allocation-addline]');

		// Repliée : le bouton l'ouvre, et s'arrête là. C'est son premier rôle une fois l'affectation
		// enregistrée, où le tableau ne porte plus de ligne vierge.
		if(addLine.classList.contains('hide')) {

			addLine.classList.remove('hide');
			addLine.qs('[data-autocomplete-field="accountLabel"]').focus();

			qsa('[data-allocation-add]', node => node.classList.add('hide'));

			return;

		}

		const accountField = addLine.qs('[data-autocomplete-field="accountLabel"]');
		const accountClass = FinancialYearAllocation.getSelectedValue(accountField);

		if(!accountClass) {
			return;
		}

		const accountLabel = FinancialYearAllocation.pad(
			accountClass,
			parseInt(addLine.qs('[data-allocation-new]').dataset.accountLabelSize)
		);

		// Garde de dernier recours : deux lignes pour le même compte posteraient deux valeurs sous
		// une seule clé, dont une seule survivrait — silencieusement.
		const already = table.qs('[name="amount[' + accountLabel + ']"]');

		if(already !== null) {
			already.focus();
			FinancialYearAllocation.resetAddLine(addLine);
			return;
		}

		const template = qs('#account-allocation-template');

		addLine.insertAdjacentHTML('beforebegin', template.innerHTML.replaceAll('__account__', accountLabel));

		const row = table.qs('[data-allocation-row="' + accountLabel + '"]');

		row.qs('[data-allocation-description]').textContent = FinancialYearAllocation.getLabel(accountField, accountClass);
		row.qs('[name="amount[' + accountLabel + ']"]').value = addLine.qs('[name="newAmount"]').value;

		FinancialYearAllocation.resetAddLine(addLine);
		FinancialYearAllocation.refresh();

	}

	static removeRow(node) {

		node.closest('tr').remove();

		// Plus aucune destination : on revient à l'écran de la première fois, ligne vierge ouverte et
		// proposant la totalité à répartir. Le repli est décidé au rendu, d'après ce qui est
		// enregistré ; sans ça, vider le tableau laisserait une grille vide surmontée d'un bouton, et
		// le geste suivant serait un clic pour rien.
		if(FinancialYearAllocation.countRows() === 0) {

			const addLine = qs('[data-allocation-addline]');

			addLine.classList.remove('hide');

			// resetAddLine fait le reste : il vide le compte choisi, masque le bouton d'ajout et
			// pré-remplit la part du reste à répartir — ici la totalité, puisqu'il ne reste rien.
			FinancialYearAllocation.resetAddLine(addLine);

		}

		FinancialYearAllocation.refresh();

	}

	/** Les destinations figées, la ligne de saisie exclue. */
	static countRows() {

		return qsa('#account-allocation tbody tr:not([data-allocation-addline])').length;

	}

	static resetAddLine(addLine) {

		// Le bouton d'effacement de l'autocomplétion plutôt qu'une remise à zéro à la main : il
		// repasse par apply(), qui vide aussi la valeur cachée.
		addLine.qsa('.autocomplete-empty', node => AutocompleteField.empty(node));

		// Le reste plutôt que le vide : dans le cas courant, la destination suivante prend tout ce
		// qui n'a pas encore été réparti, et le faire calculer à l'utilisateur n'apporte rien.
		const newAmount = addLine.qs('[name="newAmount"]');
		const counter = qs('#account-allocation-counter');

		if(counter !== null) {

			const remaining = Math.round((parseFloat(counter.dataset.total) - FinancialYearAllocation.sum(newAmount)) * 100) / 100;

			newAmount.value = remaining > 0 ? remaining.toFixed(2) : '';

		} else {
			newAmount.value = '';
		}

		qsa('[data-allocation-add]', node => node.classList.add('hide'));

	}

	/**
	 * La valeur réellement postée par une autocomplétion, et non le texte affiché.
	 *
	 * Le dernier des champs cachés : apply() les ajoute sans retirer le précédent, et seule une
	 * nouvelle recherche vide le conteneur. C'est le dernier que PHP retient.
	 */
	static getSelectedValue(field) {

		const items = qs('#' + field.dataset.autocompleteItems);

		if(items === null) {
			return '';
		}

		const values = items.qsa('input[type="hidden"]');

		return values.length === 0 ? '' : values[values.length - 1].value;

	}

	static getLabel(field, accountClass) {

		const text = field.value;

		return text.startsWith(accountClass) ? text.substring(accountClass.length).trim() : text;

	}

	static pad(accountClass, size) {

		return accountClass.substring(0, size).padEnd(size, '0');

	}

	static chooseFile() {

		qs('#account-allocation-file-input').click();

	}

	/**
	 * Envoi dès le choix du fichier. Par submitAjaxForm() et non requestSubmit(), qui n'accepte pour
	 * déclencheur qu'un bouton du formulaire : le libellé l'est ici, et c'est lui qui doit porter
	 * l'attente puis la rendre si le dépôt est refusé.
	 */
	static uploadFile(input) {

		if(input.files.length === 0) {
			return;
		}

		// Le champ vit hors de son formulaire et le désigne par l'attribut form : c'est ce
		// formulaire-là qu'il faut soumettre, pas le parent DOM, qui est celui de l'affectation.
		submitAjaxForm(qs('#' + input.getAttribute('form')), qs('#label-allocation-file'));

		// Le corps est déjà lu : vidé, le champ redéclenche change si l'on reprend le même fichier
		// après un refus
		input.value = '';

	}

}

// Écoute déléguée sur le document : elle survit aux lignes ajoutées après coup, qui n'existaient
// pas au moment où l'écran s'est affiché.
document.delegateEventListener('input', '#account-allocation input[type="number"]', () => FinancialYearAllocation.refresh());

// Choisir un compte change deux choses. Le bouton d'ajout devient utile — avant, il n'y a rien à
// ajouter. Et la part de la ligne entre dans le calcul : elle ne comptait pas tant qu'aucune
// destination n'était désignée, et rien d'autre ne déclenche le recalcul à ce moment-là,
// l'autocomplétion ne touchant pas au champ de montant.
//
// Le même événement sert dans les deux sens : vider le champ passe par apply(), donc par onSelect(),
// avec une valeur vide.
document.delegateEventListener('autocompleteSelect', '#account-allocation [data-autocomplete-field="accountLabel"]', function() {

	const chosen = FinancialYearAllocation.hasPendingAccount();

	qsa('[data-allocation-add]', node => node.classList.toggle('hide', chosen === false));

	FinancialYearAllocation.refresh();

});
