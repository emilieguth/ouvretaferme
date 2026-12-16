// Écouteurs natifs et non delegateEventListener dans tout ce fichier : il est évalué avant lime.js sur l'écran de
// clôture, et l'appel du helper y lève « document.delegateEventListener is not a function ». L'exception avortait
// tout le fichier, classe FinancialYear comprise.

/**
 * Les étapes de la frise de clôture sont des onglets : chacune montre son panneau et cache les
 * autres. C'est ce qui ramène l'écran d'un listing de trois hauteurs de fenêtre à une seule.
 *
 * La bascule est côté client, sans rechargement : tous les points sont de toute façon calculés
 * pour remplir les barres de progression de la frise, un aller-retour serveur par onglet
 * n'économiserait aucune requête.
 *
 * `is-active` marque l'étape qu'on regarde et non une position dans le calendrier. Les autres
 * reprennent l'état que le serveur leur a donné, gardé dans data-state : sans lui, une étape
 * déjà traitée reviendrait « à venir » après un aller-retour entre onglets.
 */
document.addEventListener('click', function(e) {

	const step = e.target.closest('.financial-year-campaign a.util-campaign-step[data-tab]');

	if(step === null) {
		return;
	}

	e.preventDefault();

	const campaign = step.closest('.financial-year-campaign');
	const tab = step.dataset.tab;

	campaign.querySelectorAll('a.util-campaign-step[data-tab]').forEach(function(other) {
		other.className = 'util-campaign-step is-' + (other === step ? 'active' : other.dataset.state);
	});

	document.querySelectorAll('.financial-year-tab').forEach(function(node) {
		node.classList.toggle('hide', node.dataset.tab !== tab);
	});

	// L'onglet choisi s'inscrit dans l'URL : c'est lui que le serveur relira après un rechargement
	// ou une action qui rend la main ici. replaceState et non pushState, la bascule d'onglet n'étant
	// pas une navigation dont on veut pouvoir revenir.
	const url = new URL(window.location.href);
	url.searchParams.set('tab', tab);
	window.history.replaceState(window.history.state, '', url);

	// Et dans data-context, que l'URL ne suffit pas à tenir à jour : c'est lui, et non location.href,
	// que `ajaxReload` recharge quand une action rend la main depuis un panneau (ajax.js). Sans ça,
	// enregistrer une affectation ouverte depuis les écritures d'inventaire ramenait sur le premier
	// onglet, l'URL disant « inventory » et le rechargement partant de l'adresse du chargement.
	if(document.body.dataset.context) {
		const context = new URL(document.body.dataset.context, window.location.origin);
		context.searchParams.set('tab', tab);
		document.body.dataset.context = context.pathname + context.search;
	}

	// La frise reste en tête de l'écran : sans ça, un onglet choisi après avoir déroulé la page
	// afficherait son panneau hors de la vue.
	campaign.scrollIntoView({block: 'start'});

});

document.addEventListener('change', function(e) {

	if(
		e.target.closest('[data-entry-balance-recount]') !== null &&
		/^(duration|amount|type|account)\[/.test(e.target.name)
	) {
		FinancialYear.countEntryBalance(e.target);
	}

});

// Le compte du stock ajouté se choisit dans l'autocomplétion, qui remplit son champ sans `change`. L'événement ne
// remonte pas : il s'écoute en capture.
document.addEventListener('autocompleteSelect', function(e) {

	if(e.target.closest('[data-entry-balance-recount] [data-autocomplete-field^="account["]') !== null) {
		FinancialYear.countEntryBalance(e.target);
	}

}, {capture: true});

class FinancialYear {

	/**
	 * Les valeurs du bilan d'entrée que l'écran porte déjà, champs vides exceptés : durées, montants, sens et compte
	 * du stock ajouté.
	 */
	static getEntryBalanceValues(form) {

		return Array.from(new FormData(form).entries())
			.filter(([name, value]) => /^(duration|amount|type|account)\[/.test(name) && value !== '');

	}

	/**
	 * Recompte l'écran quand une valeur du bilan d'entrée change : le serveur rend ce qui en dépend. Seule tombe
	 * l'erreur de la cellule modifiée, que la saisie corrige ; la requête ne prend pas le formulaire pour contexte,
	 * qui effacerait celles des autres champs, qu'elle ne juge pas.
	 */
	static countEntryBalance(target) {

		const form = target.closest('form');
		const body = new URLSearchParams(FinancialYear.getEntryBalanceValues(form));

		body.append('id', form.qs('input[name="id"]').value);

		Lime.Alert.hideErrors(target.closest('td'));

		FinancialYear.newRecount()
			.url(target.closest('[data-entry-balance-recount]').dataset.entryBalanceRecount)
			.body(body)
			.fetch();

	}

	static Recount = null;
	static recountLast = 0;

	/**
	 * Deux recomptes rapprochés, le sens coché puis le montant tapé aussitôt, peuvent recevoir leurs réponses dans le
	 * désordre : seule la réponse de la dernière demande s'affiche, sinon l'écran compterait des valeurs déjà
	 * remplacées. La classe se déclare au premier recompte et non au chargement : ce fichier est évalué avant ajax.js,
	 * et `extends Ajax.Query` y lèverait une exception qui avorterait tout le fichier.
	 */
	static newRecount() {

		FinancialYear.Recount ??= class extends Ajax.Query {

			constructor() {

				super();

				this.sequence = ++FinancialYear.recountLast;

			}

			renderOk(json) {

				if(this.sequence !== FinancialYear.recountLast) {
					return Promise.resolve([]);
				}

				return super.renderOk(json);

			}

		};

		return new FinancialYear.Recount();

	}

	/**
	 * Les refus d'une saisie jugée par le recompte, sous leur champ, à la place de ceux qu'affichait le formulaire.
	 */
	static showEntryBalanceErrors(errors) {

		const form = qs('#financial-year-open');

		// showErrors() ne retire pas la marque du formulaire, qui garde le bouton d'envoi en rouge : elle tombe ici,
		// et revient avec le premier refus.
		form.classList.remove('form-error');
		Lime.Alert.showErrors(form, errors);

	}

	/**
	 * Range une ligne dans la rubrique que le recompte lui donne, en dernier comme au rendu complet. Déplacer une
	 * ligne la retire du tableau, ce qui ôte le focus à son champ : il lui est rendu, et une ligne déjà à sa place
	 * ne bouge pas.
	 */
	static placeEntryBalanceRow(rowSelector, rowsSelector) {

		const row = qs(rowSelector);
		const rows = qs(rowsSelector);

		if(row.parentElement === rows) {
			return;
		}

		const focused = row.contains(document.activeElement) ? document.activeElement : null;

		rows.append(row);

		if(focused !== null) {
			focused.focus();
		}

	}

	/**
	 * Recopie dans le panneau de la durée restante d'un bien les valeurs déjà saisies sur l'écran d'ouverture, en
	 * champs cachés : la réponse du panneau recompte l'écran. La durée de ce bien reste celle du panneau.
	 */
	static copyEntryBalanceInputs(target, formId) {

		const form = document.getElementById(formId);

		if(form === null) {
			return;
		}

		const panelForm = target.closest('form');
		const names = new Set(Array.from(panelForm.elements).map(field => field.name));

		FinancialYear.getEntryBalanceValues(form).forEach(([name, value]) => {

			if(names.has(name)) {
				return;
			}

			const hidden = document.createElement('input');
			hidden.type = 'hidden';
			hidden.name = name;
			hidden.value = value;

			panelForm.appendChild(hidden);

		});

	}

	static checkLegalCategory(target, legalCategoryStructure) {

		if(parseInt(target.value) !==  parseInt(legalCategoryStructure)) {
			target.firstParent('.form-control-field').qs('.form-info ').removeHide();
		} else {
			target.firstParent('.form-control-field').qs('.form-info ').hide();
		}

	}

	static changeLegalCategory(target) {

		const category = parseInt(target.value);

		const form = target.firstParent('form');

		form.qsa('[data-wrapper="gaecFormat"]', wrapper => (category === 6533) ? // Pour les GAEC uniquement
			wrapper.removeHide() :
			wrapper.hide());

		// Le GAEC et l'EARL, dont les associés exploitants multiplient le plafond de la DEP, chacun avec son aide
		form.qsa('[data-wrapper="associates"]', wrapper => [6533, 6598].includes(category) ?
			wrapper.removeHide() :
			wrapper.hide());

		form.qsa('[data-wrapper="associates"] [data-legal-category]', node => (parseInt(node.dataset.legalCategory) === category) ?
			node.removeHide() :
			node.hide());

		FinancialYear.proposeIncomeTax(form, false);

	}

	static proposeIncomeTax(form, onlyIfEmpty) {

		const wrapper = form.qs('[data-wrapper="incomeTax"]');

		if(wrapper === null || wrapper.dataset.chosen === '1') {
			return;
		}

		const inputs = wrapper.qsa('[name="incomeTax"]');

		if(onlyIfEmpty && Array.from(inputs).some(input => input.checked)) {
			return;
		}

		const category = form.qs('[name="legalCategory"]').value;
		const proposed = JSON.parse(wrapper.dataset.proposed)[category] ?? null;

		inputs.forEach(input => input.checked = (input.value === proposed));

	}

	static changeIncomeTax(target) {
		target.firstParent('[data-wrapper="incomeTax"]').dataset.chosen = '1';
	}

	static changeTaxSystem(target) {

		const taxSystem = qs('[name="taxSystem"]:checked').value;

		const form = target.firstParent('form');

		form.qsa('[data-wrapper="accountingMode"]', wrapper => (taxSystem === 'micro-ba' || taxSystem === 'micro-entreprise') ?
			wrapper.removeHide() :
			wrapper.hide()
		);

		const isMicro = (taxSystem === 'micro-ba' || taxSystem === 'micro-entreprise');
		const isCashReceipts = (qs('[name="accountingMode"]:checked')?.value === 'cash-receipts');

		form.qsa('[data-wrapper="accountingType"]', wrapper => (['ba-reel-normal', 'reel-normal-general'].includes(taxSystem) === false && (isMicro === false || isCashReceipts === false)) ?
			wrapper.removeHide() :
			wrapper.hide()
		);

		form.qsa('[data-wrapper="plan"]', wrapper => (taxSystem === 'micro-ba' || taxSystem === 'micro-entreprise') ?
			wrapper.hide() :
			wrapper.removeHide()
		);

		// Désactivé au micro, et non seulement masqué : un champ désactivé n'est pas posté
		form.qsa('[data-wrapper="incomeTax"]', wrapper => {

			if(isMicro) {
				wrapper.hide();
			} else {
				wrapper.removeHide();
			}

			wrapper.qsa('[name="incomeTax"]', input => input.disabled = isMicro);

		});

		if(isMicro === false) {
			FinancialYear.proposeIncomeTax(form, true);
		}

	}

	// Les deux options du simplifié agricole ne valent qu'avec leur fréquence : la date pour le mensuel,
	// la période de l'annuelle sur un exercice qui ne tient pas dans une année civile. Masquées ailleurs,
	// et jamais désactivées : un champ désactivé n'est pas posté, et le serveur effacerait la valeur.
	static changeVatOptions(form) {

		const vatSystem = form.qs('[name="vatSystem"]:checked');
		const vatFrequency = form.qs('[name="vatFrequency"]:checked');

		const isAgricultural = (vatSystem !== null && vatSystem.value === 'simplifie-agricole');
		const frequency = (vatFrequency === null) ? null : vatFrequency.value;

		form.qsa('[data-wrapper="vatOptionDate"]', element => (isAgricultural && frequency === 'monthly') ?
			element.removeHide() :
			element.hide()
		);

		form.qsa('[data-wrapper="vatOptionFinancialYear"]', element => (isAgricultural && frequency === 'annually' && form.dataset.vatOptionFinancialYear === '1') ?
			element.removeHide() :
			element.hide()
		);

	}

	/**
	 * Les fréquences que le régime de TVA coché n'admet pas sortent de la liste.
	 *
	 * La matrice n'est pas réécrite ici : chaque fréquence porte dans data-vat-systems les régimes
	 * qui l'admettent, posés par le describer depuis FinancialYear::getVatFrequencies().
	 */
	static changeVatSystem(target) {

		// Appelée au rendu avec le formulaire lui-même, et au changement avec le bouton coché :
		// firstParent() part du parent, il ne rendrait rien dans le premier cas.
		const form = target.matches('form') ? target : target.firstParent('form');
		const vatSystem = form.qs('[name="vatSystem"]:checked');

		if(vatSystem === null) {
			FinancialYear.changeVatOptions(form);
			return;
		}

		let visible = 0;

		form.qsa('[name="vatFrequency"]', input => {

			const item = input.firstParent('.field-radio-group-item');

			if(input.getAttribute('data-vat-systems').split(' ').includes(vatSystem.value)) {
				item.removeHide();
				visible++;
				return;
			}

			input.checked = false;
			item.hide();

		});

		// La grille des fréquences compte autant de colonnes que d'options visibles : sans cela, une
		// option masquée laisse sa colonne vide au milieu de la ligne.
		form.qsa('[data-field="vatFrequency"]', group => {
			group.classList.remove('field-radio-group-1', 'field-radio-group-2', 'field-radio-group-3');
			group.classList.add('field-radio-group-' + Math.max(visible, 1));
		});

		// Après le tri des fréquences : une fréquence masquée vient d'être décochée
		FinancialYear.changeVatOptions(form);

	}

	static changeAccountingMode(target) {

		const accountingMode = qs('[name="accountingMode"]:checked').value;

		const form = target.firstParent('form');

		form.qsa('[data-wrapper="accountingType"]', wrapper => (accountingMode === 'cash-receipts') ?
			wrapper.hide() :
			wrapper.removeHide()
		);

	}


}

/**
 * Le comptage de caisse du point de clôture : la somme des billets et des pièces, comparée au compte
 * n°53 et à chaque cahier d'espèces. Le calcul se fait en centimes, pour qu'un total juste ne laisse
 * pas d'écart d'arrondi. Rien n'est enregistré.
 */
class FinancialYearCashCount {

	static update(node) {

		let cents = 0;
		let typed = false;

		node.qsa('input[data-face]', input => {

			const number = Math.max(0, parseInt(input.value, 10) || 0);
			const amount = Math.round(parseFloat(input.dataset.face) * 100) * number;

			// Un zéro tapé est un comptage : une caisse vide est justement ce que le point cherche.
			typed = typed || (input.value !== '');
			cents += amount;

			input.closest('.util-row').qs('[data-amount]').innerHTML = (number > 0) ? money(amount / 100) : '';

		});

		node.qs('[data-counted]').innerHTML = money(cents / 100);
		node.qs('[data-counted-row]').classList.toggle('hide', typed === false);

		const result = node.qs('[data-result]');
		const gap = cents - Math.round(parseFloat(node.dataset.book) * 100);

		result.className = (gap === 0 ? 'util-block-success' : 'util-block-warning') +' mt-1'+ (typed ? '' : ' hide');
		result.innerHTML = FinancialYearCashCount.format(gap === 0 ? result.dataset.equal : (gap < 0 ? result.dataset.less : result.dataset.more), gap);

		node.qsa('[data-register-result]', register => {

			const registerGap = cents - Math.round(parseFloat(register.dataset.registerResult) * 100);

			register.className = (registerGap === 0 ? 'util-block-success' : 'util-block-warning') +' mt-1'+ (typed ? '' : ' hide');
			register.qs('[data-text]').innerHTML = FinancialYearCashCount.format(registerGap === 0 ? register.dataset.equal : register.dataset.gap, registerGap);
			register.qs('[data-register-button]').classList.toggle('hide', registerGap === 0);

		});

	}

	static format(text, gap) {
		return text.replace('{value}', '<b>'+ money(Math.abs(gap) / 100) +'</b>');
	}

	// Les champs vivent dans le formulaire de clôture : Entrée l'enverrait.
	static keydown(event) {

		if(event.key === 'Enter') {
			event.preventDefault();
		}

	}

}
