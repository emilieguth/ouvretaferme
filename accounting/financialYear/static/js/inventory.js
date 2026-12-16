document.delegateEventListener('autocompleteSelect', '#account-inventory [data-autocomplete-field="accountLabel"]', function(e) {
	FinancialYearInventory.selectAccount(e.detail.value);
});

// Un compte déjà à l'écran ne doit plus être proposé : le sélectionner une seconde fois montrerait
// le même compte sur deux lignes, l'une avec son solde et l'autre à zéro. getAddableAccounts() les
// écarte côté page, mais la recherche de comptes ne connaît pas le tableau : on le lui dit.
document.delegateEventListener('autocompleteBeforeQuery', '#account-inventory [data-autocomplete-field="accountLabel"]', function(e) {
	qsa('#account-inventory [data-inventory-class]', node => e.detail.body.append('classExclude[]', node.dataset.inventoryClass));
});

class FinancialYearInventory {

	/**
	 * Ce que la ligne d'ajout peut dire dès qu'un compte de stock est choisi : son solde, qui est
	 * nécessairement nul puisque le compte n'a rien porté, et la famille de contrepartie que
	 * l'écriture utilisera.
	 *
	 * Le champ de contrepartie n'est pas rempli mais **filtré** : c'est la racine 603 ou 713 qui
	 * s'appliquera si l'utilisateur n'y touche pas, et le placeholder le dit. Poser une valeur
	 * reviendrait à fabriquer à la main l'état interne de l'autocomplétion.
	 *
	 * Les classes concernées et les deux comptes de variation sont lus sur la cellule, et le montant
	 * nul sur la sienne : les recopier ici les ferait diverger de InventoryLib et du formatage
	 * monétaire du produit.
	 */
	static selectAccount(accountClass) {

		const cell = qs('#account-inventory [data-inventory-variation]');
		const balance = qs('#account-inventory [data-inventory-balance]');

		if(cell === null || balance === null) {
			return;
		}

		const field = cell.qs('[data-autocomplete-field]');

		const wrapper = cell.qs('.financial-year-inventory-variation');
		const add = qs('#account-inventory [data-inventory-add]');

		if(!accountClass) {

			balance.innerText = '';
			wrapper.hide();
			add.hide();
			FinancialYearInventory.setVariationFilter(field, null, field.dataset.inventoryPlaceholder);

			return;

		}

		wrapper.removeHide();
		add.removeHide();

		balance.innerText = balance.dataset.balance;

		const isPurchased = (
			cell.dataset.purchasedClasses.split(',').includes(accountClass.substring(0, 2)) &&
			cell.dataset.producedClasses.split(',').includes(accountClass.substring(0, 4)) === false
		);

		FinancialYearInventory.setVariationFilter(
			field,
			isPurchased ? cell.dataset.variationSupplies : cell.dataset.variationProducts,
			isPurchased ? field.dataset.inventoryPlaceholderSupplies : field.dataset.inventoryPlaceholderProducts
		);

	}

	static setVariationFilter(field, variationClass, placeholder) {

		if(field === null) {
			return;
		}

		// FormUi sérialise un body vide en tableau JSON, pas en objet : lui ajouter une propriété
		// ne survivrait pas au stringify, et le filtre serait silencieusement perdu.
		const parsed = JSON.parse(field.dataset.autocompleteBody || '{}');
		const body = Array.isArray(parsed) ? {} : parsed;

		if(variationClass === null) {
			delete body.classPrefix;
		} else {
			body.classPrefix = variationClass;
		}

		field.dataset.autocompleteBody = JSON.stringify(body);
		field.placeholder = placeholder;

	}

	/**
	 * Fige la ligne en cours de saisie et rouvre une ligne vierge.
	 *
	 * Sans cela, chaque compte demandait son propre enregistrement, donc son propre lot d'écritures.
	 * Or les comptes de stock ne bougent qu'à l'inventaire : une structure qui n'en a jamais fait
	 * arrive sur un tableau vide et doit tous les ajouter, deux à six en pratique.
	 *
	 * Le montant déjà tapé suit la ligne : l'ordre naturel est de saisir puis d'ajouter, et le
	 * perdre au passage serait la faute la plus visible de cet écran.
	 */
	static addRow() {

		const table = qs('#account-inventory');
		const addLine = table.qs('[data-inventory-variation]').closest('tr');

		const accountField = addLine.qs('[data-autocomplete-field="accountLabel"]');
		const accountClass = FinancialYearInventory.getSelectedValue(accountField);

		if(!accountClass) {
			return;
		}

		const accountLabel = FinancialYearInventory.pad(
			accountClass,
			parseInt(addLine.qs('[data-inventory-variation]').dataset.accountLabelSize)
		);

		// Garde de dernier recours : le sélecteur écarte déjà les comptes présents à l'écran, mais
		// deux lignes pour le même compte posteraient deux valeurs sous une seule clé, dont une seule
		// survivrait — silencieusement.
		const already = table.qs('[name="value[' + accountLabel + ']"]');

		if(already !== null) {
			FinancialYearInventory.resetAddLine(addLine);
			already.focus();
			return;
		}

		const template = qs('#account-inventory-template');

		addLine.insertAdjacentHTML('beforebegin', template.innerHTML
			.replaceAll('__account__', accountLabel)
			.replaceAll('__class__', accountClass));

		const row = table.qs('[data-inventory-row="' + accountLabel + '"]');
		const value = row.qs('[name="value[' + accountLabel + ']"]');

		row.qs('[data-inventory-description]').textContent = FinancialYearInventory.getLabel(accountField, accountClass);

		const variationField = addLine.qs('[data-inventory-variation] [data-autocomplete-field]');
		const variationClass = FinancialYearInventory.getSelectedValue(variationField);

		// Rien de choisi : c'est la racine que le serveur appliquera, et le placeholder l'annonce
		// déjà dans les mêmes termes. La ligne affiche donc ce même texte plutôt qu'une case vide.
		row.qs('[data-inventory-variation-label]').textContent = variationClass ? variationField.value : variationField.placeholder;
		row.qs('input[type="hidden"]').value = variationClass;

		value.value = addLine.qs('[name="newValue"]').value;

		FinancialYearInventory.resetAddLine(addLine);

		value.focus();

	}

	static removeRow(node) {

		node.closest('tr').remove();

	}

	static resetAddLine(addLine) {

		// Le bouton d'effacement de l'autocomplétion plutôt qu'une remise à zéro à la main : il
		// repasse par apply(), qui vide aussi la valeur cachée et rejoue selectAccount().
		addLine.qsa('.autocomplete-empty', node => AutocompleteField.empty(node));

		addLine.qs('[name="newValue"]').value = '';

	}

	/**
	 * La valeur réellement postée par une autocomplétion, et non le texte affiché.
	 *
	 * Le dernier des champs cachés : apply() les ajoute sans retirer le précédent, et seule une
	 * nouvelle recherche vide le conteneur. C'est le dernier que PHP retient, c'est donc lui qui fait
	 * foi ici aussi.
	 */
	static getSelectedValue(field) {

		const items = qs('#' + field.dataset.autocompleteItems);

		if(items === null) {
			return '';
		}

		const values = items.qsa('input[type="hidden"]');

		return values.length === 0 ? '' : values[values.length - 1].value;

	}

	/**
	 * Le libellé seul : l'autocomplétion affiche « 37 Stocks de marchandises », la ligne montre le
	 * numéro dans sa propre colonne.
	 */
	static getLabel(field, accountClass) {

		const text = field.value;

		return text.startsWith(accountClass) ? text.substring(accountClass.length).trim() : text;

	}

	static pad(accountClass, size) {

		return accountClass.substring(0, size).padEnd(size, '0');

	}

	/**
	 * Le champ de fichier est masqué, un bouton l'ouvre : l'input natif ne se met pas au style du
	 * produit et son libellé n'est pas traduisible.
	 */
	static chooseFile() {

		qs('#account-inventory-file [name="inventoryFile"]').click();

	}

	/**
	 * Envoi dès le choix du fichier, comme l'import OFX : submit() et non requestSubmit(), le
	 * formulaire n'étant pas ajax — c'est un POST classique qui recharge la page.
	 */
	static uploadFile(input) {

		if(input.files.length === 0) {
			return;
		}

		startWaiter(qs('#label-inventory-file'));

		input.firstParent('form').submit();

	}

}
