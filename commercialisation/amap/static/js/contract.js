class AmapContract {

	/**
	 * Un rang de la marche des produits du tunnel ne part que coché : le formulaire poste la liste
	 * entière et `ContractProductLib::synchronize()` aligne la table dessus, donc un rang décoché est
	 * une ligne retirée, et un produit coché une ligne écrite, à « Continuer ». Les champs d'un rang
	 * décoché sont désactivés, et le navigateur ne juge pas un champ désactivé : une quantité refusée
	 * sur un rang qu'on décoche ne bloque pas l'envoi. « Continuer » ne se montre qu'avec un rang
	 * coché : sans aucun, il n'y aurait rien à enregistrer.
	 */
	static checkLine(input) {

		const line = input.firstParent('.amap-contract-line');

		line.qsa('input:not([type="checkbox"]), select', field => field.disabled = (input.checked === false));

		const checked = (input.firstParent('form').qs('.amap-contract-line > .util-checkbox input:checked') !== null);
		qs('#amap-contract-tunnel-footer').classList.toggle('hide', checked === false);

		if(input.checked) {
			line.qs('.amap-contract-line-quantity input', field => field.focus());
		}

	}

	/**
	 * La ligne de saisie d'un produit neuf s'ouvre à la place du geste qui la précède, le lien
	 * « Créer un produit » ou la recherche, et prend le nom que la recherche passe.
	 */
	static openEntry(name) {

		const entry = qs('#amap-contract-lines-form .amap-contract-tunnel-entry');

		entry.previousElementSibling.classList.add('hide');
		entry.classList.remove('hide');

		const field = entry.qs('[name="name"]');

		// `.value` et jamais le balisage : c'est ce que la personne a tapé.
		if(name !== null) {
			field.value = name;
		}

		field.focus();

	}

	static closeEntry(entry) {

		qs('#amap-contract-tunnel-new').reset();

		entry.classList.add('hide');
		entry.previousElementSibling.classList.remove('hide');

	}

	/**
	 * La ligne de saisie poste son propre formulaire, celui que ses champs nomment, et c'est elle le
	 * contexte de la requête : un refus se pose sous son champ, et le verrou d'`Ajax.Query` ne prend
	 * que son bouton, jamais « Continuer ».
	 */
	static createLine(button) {

		new Ajax.Query(button.firstParent('.amap-contract-tunnel-entry'))
			.url('/amap/contract:doCreateNewProduct')
			.body(new FormData(qs('#amap-contract-tunnel-new')))
			.fetch();

	}

	/**
	 * « Plus de champs » ouvre le panneau de création sur ce que la ligne de saisie porte déjà : le
	 * serveur ne voit pas la saisie, l'adresse se complète donc ici, et le panneau relit chaque valeur
	 * par sa propriété.
	 */
	static openMore(link) {

		const data = new FormData(qs('#amap-contract-tunnel-new'));
		const query = new URLSearchParams();

		['name', 'profile', 'privatePrice', 'number', 'orderMin', 'orderMax'].forEach(name => {

			const value = data.get(name);

			if(value !== null && value !== '') {
				query.append(name, value);
			}

		});

		const search = query.toString();

		new Ajax.Navigation(link)
			.url(link.dataset.amapContractTunnelMore + (search === '' ? '' : '&'+ search))
			.method('get')
			.fetch();

	}

	/**
	 * La ligne que le serveur vient de poser parmi les rangs de la marche (`doCreateProduct`,
	 * `doCreateNewProduct`) : la recherche se vide, comme après un choix (`addLine()`), et la ligne de
	 * saisie aussi. Elle se referme quand un geste la rouvre, et reste ouverte sur la marche qui
	 * n'avait aucun produit, prête pour le suivant.
	 */
	static addedLine(form) {

		if(form === null) {
			return;
		}

		form.qs('#amap-contract-tunnel-product', input => input.value = '');

		const entry = form.qs('.amap-contract-tunnel-entry');

		if(entry === null) {
			return;
		}

		if(entry.qs('[data-amap-contract-tunnel-cancel]') === null) {
			qs('#amap-contract-tunnel-new').reset();
		} else {
			AmapContract.closeEntry(entry);
		}

	}

	/**
	 * Le champ du prix se rejoue quand le produit change : les offres proposées sont celles qui
	 * portent ce produit, et le serveur seul les connaît.
	 */
	static refreshPrice(input, product) {

		const url = input.dataset.catalogsUrl;

		if(url === undefined) {
			return;
		}

		// Le formulaire en contexte, et c'est lui qui efface le refus posé sur le champ Produit : `Ajax`
		// n'appelle `Lime.Alert.hideErrors()` que s'il en a un, donc sans contexte le champ restait rouge
		// après qu'on en avait choisi un autre. Il apporte aussi le verrou anti-double-envoi.
		// Une requête GET par `Ajax.Query` ne porte pas de corps : le produit passe par l'adresse.
		new Ajax.Query(input.firstParent('form'))
			.url(url +'&product='+ encodeURIComponent(product))
			.method('get')
			.fetch();

	}

	/**
	 * Les deux bornes du panneau d'ajout portent l'unité du produit choisi ou créé, et rien sans
	 * unité. Le serveur pose leur groupe dans tous les cas (`ContractProductUi::getBoundsUnit()`),
	 * et l'unité s'y écrit en texte : celle d'une structure est saisie par ses membres.
	 *
	 * L'addon se crée et se retire, au lieu d'avoir son texte réécrit comme sur les autres écrans : un addon
	 * caché resterait le dernier enfant du groupe, et le champ sans unité garderait les coins carrés
	 * d'un champ suivi (`div.input-group > *:last-child`, form.css).
	 */
	static refreshBoundsUnit(form, unit) {

		form.qsa('[data-wrapper="orderMin"] .input-group, [data-wrapper="orderMax"] .input-group', group => {

			group.qs('.input-group-addon', addon => addon.remove());

			if(unit !== '') {
				const addon = document.createElement('span');
				addon.className = 'input-group-addon';
				addon.textContent = unit;
				group.append(addon);
			}

		});

	}

	/**
	 * Le produit choisi sur la marche des produits devient une ligne au prix de base, sans grille, que
	 * le serveur pose parmi les rangs avec sa quantité à régler (`addedLine()`). Un produit qu'une
	 * grille propose ouvre le panneau d'ajout sur lui, où le prix se choisit.
	 *
	 * Le champ en contexte et non le formulaire de la marche : le verrou d'`Ajax.Query` désactiverait
	 * « Continuer » le temps de la requête.
	 */
	static addLine(input, product, offered) {

		input.value = '';

		if(offered) {

			new Ajax.Navigation(input)
				.url(input.dataset.createUrl +'&product='+ encodeURIComponent(product))
				.method('get')
				.fetch();

			return;

		}

		new Ajax.Query(input)
			.url('/amap/contract:doCreateProduct')
			.body({
				id: input.firstParent('form').qs('[name="id"]').value,
				product: product,
				catalog: '',
				origin: 'tunnel'
			})
			.fetch();

	}

	/**
	 * Le produit choisi dans l'exemple de panier devient une ligne, que le serveur rend avec l'unité du
	 * produit. Un produit déjà dans l'exemple n'en reçoit pas une seconde : c'est sa quantité qui
	 * reprend la main.
	 */
	static addIngredient(input, product) {

		const line = qs('#amap-contract-composition [data-product="'+ product +'"]');

		input.value = '';

		if(line !== null) {
			line.qs('input').focus();
			return;
		}

		// La quantité est ce qui se saisit ensuite : la ligne neuve prend le curseur dès qu'elle est posée.
		new Ajax.Query(input.firstParent('form'))
			.url(input.dataset.ingredientUrl +'&product='+ encodeURIComponent(product))
			.method('get')
			.fetch()
			.then(() => qs('#amap-contract-composition [data-product="'+ product +'"]').qs('input').focus());

	}

	// Même calcul que \shop\DateLib::getWeekdayBefore() : le jour de la semaine qui tombe N jours avant le jour de distribution.
	static getWeekdayBefore(input, daysBefore) {

		const weekdays = JSON.parse(input.dataset.weekdays);
		const weekday = parseInt(input.dataset.weekday);

		return weekdays[((weekday - daysBefore - 1) % 7 + 7) % 7 + 1];

	}

	// Même calcul que Contract::getOrderDaysBefore() : un champ vide prend le délai de l'AMAP, montré en filigrane.
	static refreshOrderDelay(input) {

		const addon = input.firstParent('.input-group').qs('.input-group-addon');
		const daysBefore = parseInt(input.value === '' ? input.placeholder : input.value);

		if(daysBefore === 0) {
			addon.innerHTML = input.dataset.labelSameDay;
		} else if(input.dataset.weekday === '' || isNaN(daysBefore) || daysBefore < 0) {
			addon.innerHTML = input.dataset.labelEmpty;
		} else {
			addon.innerHTML = input.dataset.labelWeekday.replace('{day}', this.getWeekdayBefore(input, daysBefore));
		}

	}

	// Même calcul que Contract::getSaleDaysBefore() : le plus proche de la distribution, de R8 et du lendemain du dernier jour d'absence.
	static refreshSaleDays(form) {

		const input = form.qs('[name="saleDelay"]');
		const info = form.qs('#amap-contract-sale-days');

		// Le panneau des absences de la dernière marche porte le délai d'absence sans les paniers à préparer.
		if(input === null || info === null) {
			return;
		}

		const saleDelay = parseInt(input.value);
		const absenceDelay = parseInt(form.qs('[name="absenceDelay"]')?.value ?? '0');
		const days = [];

		if(isNaN(saleDelay) === false) {
			days.push(saleDelay);
		}

		if(absenceDelay > 0) {
			days.push(absenceDelay - 1);
		}

		if(days.length === 0) {
			info.innerHTML = '';
			return;
		}

		const daysBefore = Math.min(...days);
		const label = (absenceDelay > 0 && daysBefore === absenceDelay - 1) ? input.dataset.labelAbsences : input.dataset.labelDelay;

		info.innerHTML = label.replace('{day}', this.getWeekdayBefore(input, daysBefore));

	}

	/**
	 * Le calendrier de la seconde marche suit les bornes de la période et le rythme sans que rien ne
	 * soit posté : seul le serveur connaît les distributions tenues, et il ne renvoie que le calendrier.
	 * Comme dans « Choisir les dates » (`AmapDistribution.refreshHolderCalendar()`), une borne changée
	 * garde les dates du rythme décochées à la main et celles cochées en plus (`keepChecks`) qui restent
	 * dans la période, et un rythme changé recoche tout selon sa règle.
	 */
	static refreshCalendar(form, keepChecks) {

		const calendar = form.qs('#amap-contract-held-calendar');

		if(calendar === null) {
			return;
		}

		// Une requête GET par `Ajax.Query` ne porte pas de corps : tout passe par l'adresse.
		const query = new URLSearchParams();

		query.append('startAt', form.qs('[name="startAt"]').value);
		query.append('endAt', form.qs('[name="endAt"]').value);
		query.append('datesFrequency', form.qs('[name="datesFrequency"]').value);

		if(keepChecks) {

			form.qsa('[name="distributions[]"]', field => {

				if(field.dataset.rhythm === '1' && field.checked === false) {
					query.append('distributionsUnchecked[]', field.value);
				} else if(field.dataset.rhythm !== '1' && field.checked) {
					query.append('distributionsExtra[]', field.value);
				}

			});

		}

		new Ajax.Query(calendar)
			.url(form.dataset.calendarUrl +'?'+ query.toString())
			.method('get')
			.fetch()
			.then(() => this.updateCalendarCount(form));

	}

	/**
	 * Le titre du calendrier compte les dates cochées (`AmapDistribution.updateHolderCount()`), et le
	 * bouton se grise quand des dates sont montrées et qu'aucune n'est cochée, comme « Créer les
	 * distributions » (`DistributionUi::getCollectionSubmit()`). Une période sans date tenue reste
	 * envoyable : le schéma l'admet (`Contract::properties()`, `startAt`).
	 */
	static updateCalendarCount(form) {

		if(form.qs('#amap-producer-holder-count') !== null) {
			AmapDistribution.updateHolderCount(form);
		}

		const shown = form.qsa('[name="distributions[]"]').length;
		const count = form.qsa('[name="distributions[]"]:checked').length;

		form.qsa('[type="submit"]', button => button.disabled = (shown > 0 && count === 0));

	}

	/**
	 * La phrase sous la période saisie redit ce que la copie tiendra : seul le serveur sait quelles
	 * distributions le producteur livre entre ces deux dates.
	 */
	static refreshDuplicateTerms(form) {

		const query = new URLSearchParams();

		query.append('id', form.qs('[name="id"]').value);
		query.append('startAt', form.qs('[name="startAt"]').value);
		query.append('endAt', form.qs('[name="endAt"]').value);

		// La réponse la plus ancienne peut arriver la dernière
		const sequence = (form.duplicateTermsSequence = (form.duplicateTermsSequence ?? 0) + 1);

		new Ajax.Query()
			.url('/amap/contract:getDuplicateTerms?'+ query.toString())
			.method('get')
			.fetch()
			.then((json) => {

				if(sequence !== form.duplicateTermsSequence) {
					return;
				}

				form.qs('#amap-contract-duplicate-terms').renderInner(json.terms);

			});

	}

	/**
	 * Mêmes bornes que SubscriptionLib::getDistributionsKeptMin() et getDistributionsKeptMax(), côté
	 * contrat, et mêmes phrases que ContractUi::getAbsencesInfo(), qui fait le premier rendu.
	 *
	 * Le régime d'absence et l'entrée en cours de contrat se lisent sur le formulaire quand il les porte,
	 * cochés ou figés en champ caché, et sinon sur le champ du maximum, qui garde leur valeur enregistrée :
	 * le panneau de l'engagement n'a que le minimum et le maximum.
	 *
	 * Le report n'a pas de minimum (`Contract::absencesMin.postponed`) : son champ se cache, ne compte
	 * pas, et la phrase dit le maximum.
	 */
	static refreshAbsences(form) {

		const input = form.qs('[name="absencesMax"]');
		const info = form.qs('#amap-contract-absences');

		// Un contrat sans période n'a pas d'aide calculée.
		if(input === null || info === null || input.dataset.distributions === undefined) {
			return;
		}

		const label = (name) => input.getAttribute('data-label-'+ name);

		// Un nombre que l'enregistrement refuse (écrit autrement qu'en chiffres, ou sous 1 pour le
		// minimum) ne compte rien : le champ se lit comme vide, comme dans refreshOrderDelay(), et le
		// refus vient à l'enregistrement.
		const count = (value, floor) => (/^\d+$/.test(value) && parseInt(value) >= floor) ? parseInt(value) : null;

		const total = parseInt(input.dataset.distributions);
		const absence = (form.qs('[name="absence"]:checked') ?? form.qs('input[type="hidden"][name="absence"]'))?.value ?? input.dataset.absence;
		const postponed = (absence === input.dataset.postpone);

		form.qs('[data-wrapper="absencesMin"]')?.classList.toggle('hide', postponed);

		const minimum = postponed ? null : count(form.qs('[name="absencesMin"]')?.value ?? '', 1);
		const maximum = count(input.value, 0);
		const late = (form.qs('[name="subscriptionLate"]:checked') ?? form.qs('input[type="hidden"][name="subscriptionLate"]'))?.value ?? input.dataset.subscriptionLate;

		if(minimum === null && maximum === null) {
			info.innerHTML = label('empty');
			return;
		}

		if((minimum !== null && minimum >= total) || (maximum !== null && maximum >= total)) {
			info.innerHTML = label('too-high');
			return;
		}

		if(minimum !== null && maximum !== null && minimum > maximum) {
			info.innerHTML = label('above-maximum');
			return;
		}

		let text;

		if(maximum === 0) {
			text = label('none');
		} else {

			const keptMin = (maximum === null) ? null : total - maximum;
			const keptMax = (minimum === null) ? null : total - minimum;

			let kept;

			if(keptMax === null) {
				kept = label('kept-at-least').replace('{value}', keptMin);
			} else if(keptMin === null) {
				kept = label('kept-at-most').replace('{value}', keptMax);
			} else if(keptMin === keptMax) {
				kept = label('kept-exactly').replace('{value}', keptMin);
			} else {
				kept = label('kept-between').replace('{minimum}', keptMin).replace('{maximum}', keptMax);
			}

			text = label(absence).replace('{kept}', kept).replace('{maximum}', maximum);

		}

		const lateLabel = label('late-'+ late);

		if(lateLabel !== null && minimum !== null) {
			text += ' '+ lateLabel;
		}

		info.innerHTML = text;

	}

}

document.delegateEventListener('change', 'form[data-calendar-url] [name="startAt"], form[data-calendar-url] [name="endAt"]', e => {

	AmapContract.refreshCalendar(e.delegateTarget.firstParent('form'), true);

});

document.delegateEventListener('change', 'form[data-calendar-url] [name="datesFrequency"]', e => {

	AmapContract.refreshCalendar(e.delegateTarget.firstParent('form'), false);

});

document.delegateEventListener('change', 'form[data-calendar-url] [name="distributions[]"]', e => {

	AmapContract.updateCalendarCount(e.delegateTarget.firstParent('form'));

});

// « Tout cocher / Tout décocher » (`shop\DateUi::getCalendarCheckAll()`) n'émet pas `change` : le compte se refait ici.
document.delegateEventListener('click', 'form[data-calendar-url] [data-check-all]', e => {

	const link = e.delegateTarget;

	CheckboxField.check(link, link.dataset.checkAll, (link.dataset.checked === '1'));

	AmapContract.updateCalendarCount(link.firstParent('form'));

});

document.delegateEventListener('input', 'input[name="orderDelay"][data-weekdays]', e => {

	AmapContract.refreshOrderDelay(e.delegateTarget);

});

document.delegateEventListener('input', 'input[name="saleDelay"], input[name="absenceDelay"]', e => {

	AmapContract.refreshSaleDays(e.delegateTarget.firstParent('form'));

});

document.delegateEventListener('change', '#amap-contract-lines-form .amap-contract-line > .util-checkbox input', e => {

	AmapContract.checkLine(e.delegateTarget);

});

document.delegateEventListener('click', '#amap-contract-lines-form [data-amap-contract-tunnel-open]', () => {

	AmapContract.openEntry(null);

});

document.delegateEventListener('click', '#amap-contract-lines-form [data-amap-contract-tunnel-cancel]', e => {

	AmapContract.closeEntry(e.delegateTarget.firstParent('.amap-contract-tunnel-entry'));

});

document.delegateEventListener('click', '#amap-contract-lines-form [data-amap-contract-tunnel-create]', e => {

	AmapContract.createLine(e.delegateTarget);

});

document.delegateEventListener('click', '#amap-contract-lines-form [data-amap-contract-tunnel-more]', e => {

	AmapContract.openMore(e.delegateTarget);

});

// Entrée dans un champ de la ligne de saisie ajoute le produit, comme le bouton : sans bouton d'envoi,
// le formulaire que nomment ses champs ne s'envoie pas tout seul.
document.delegateEventListener('keydown', '#amap-contract-lines-form .amap-contract-tunnel-entry input', e => {

	if(e.key !== 'Enter') {
		return;
	}

	e.preventDefault();

	AmapContract.createLine(e.delegateTarget);

});

document.delegateEventListener('autocompleteSelect', '#amap-contract-product-create [data-autocomplete-field="product"]', e => {

	AmapContract.refreshPrice(e.detail.input, e.detail.value);

	// Un produit vidé n'a pas d'unité.
	AmapContract.refreshBoundsUnit(e.detail.input.firstParent('form'), e.detail.unit ?? '');

});

// L'option porte déjà l'unité en toutes lettres, la forme des bornes du panneau, comme
// `Product.changeUnit()` la lit sur l'écran du produit.
document.delegateEventListener('change', '#panel-contract-product-create [name="unit"]', e => {

	const select = e.delegateTarget;

	AmapContract.refreshBoundsUnit(select.firstParent('form'), (select.value === '') ? '' : select.selectedOptions[0].textContent);

});

document.delegateEventListener('autocompleteSelect', '#amap-contract-tunnel-product', e => {

	// Le dernier rang ne choisit aucun produit : il ouvre la saisie au nom tapé (`getAutocompleteCreate()`).
	if(e.detail.value === 'new') {
		e.detail.input.value = '';
		AmapContract.openEntry(e.detail.itemText);
		return;
	}

	if(e.detail.value === '') {
		return;
	}

	AmapContract.addLine(e.detail.input, e.detail.value, e.detail.offered);

});

document.delegateEventListener('autocompleteSelect', '#amap-contract-ingredient-search', e => {

	if(e.detail.value === '') {
		return;
	}

	AmapContract.addIngredient(e.detail.input, e.detail.value);

});

document.delegateEventListener('click', '.amap-contract-ingredient-remove', e => {

	e.delegateTarget.firstParent('.amap-contract-ingredient').remove();

});

document.delegateEventListener('change', '#amap-contract-duplicate [name="startAt"], #amap-contract-duplicate [name="endAt"]', e => {

	AmapContract.refreshDuplicateTerms(e.delegateTarget.firstParent('form'));

});

document.delegateEventListener('input', 'input[name="absencesMin"], input[name="absencesMax"]', e => {

	AmapContract.refreshAbsences(e.delegateTarget.firstParent('form'));

});

document.delegateEventListener('change', 'input[name="absence"], input[name="subscriptionLate"]', e => {

	AmapContract.refreshAbsences(e.delegateTarget.firstParent('form'));

});
