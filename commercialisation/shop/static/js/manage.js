class ShopManage {

	static changeFqnAuto(fieldAuto) {

		const fieldFqn = fieldAuto.firstParent('.shop-write-fqn').qs('[name="fqn"]');

		if (fieldAuto.checked) {

			fieldFqn.classList.add('disabled');

			// Une boutique qui existe a déjà son adresse, que son nom ne recalcule pas : la reprendre
			// en automatique, c'est revenir à celle qui est enregistrée
			if (fieldFqn.firstParent('#shop-start-form') === null) {
				fieldFqn.value = fieldFqn.defaultValue;
				this.changeFqn(fieldFqn);
			} else {
				this.updateFqnAuto();
			}

		} else {
			fieldFqn.classList.remove('disabled');
		}

	}

	static changeFqn(fieldFqn) {

		const warning = fieldFqn.firstParent('[data-wrapper="fqn"]').qs('.shop-write-fqn-warning');

		(fieldFqn.value !== fieldFqn.defaultValue) ?
			warning.classList.remove('hide') :
			warning.classList.add('hide');

	}

	static updateFqnAuto(value) {

		const fieldStructure = qs('#shop-start-form [name="structure"]');
		const fieldName = qs('#shop-start-form [name="name"]');
		const fieldFqn = qs('#shop-start-form [name="fqn"]');

		if (fieldFqn.classList.contains('disabled') === false) {
			return;
		}

		fieldFqn.value = fieldStructure.value +'-'+ fieldName.value.toFqn();

	}

	static changeComment(target) {

		const hasComment = !!parseInt(target.value);

		const form = target.firstParent('form');

		form.qsa('[data-wrapper="commentCaption"]', wrapper => hasComment ?
			wrapper.classList.remove('hide') :
			wrapper.classList.add('hide'));

	}

	static changeEmailOpen(target) {

		const hasEmailOpen = !!parseInt(target.value);

		const form = target.firstParent('form');

		form.qsa('[data-wrapper~="emailOpenWeekday"]', wrapper => hasEmailOpen ?
			wrapper.classList.remove('hide') :
			wrapper.classList.add('hide'));

	}

	static updatePayment(target) {

		const form = target.firstParent('form');

		form.qs('[name="paymentOffline"]:checked', field => (field.value === '1') ? qs('[data-wrapper="paymentOfflineHow"]').classList.remove('hide') : qs('[data-wrapper="paymentOfflineHow"]').classList.add('hide'));
		form.qs('[name="paymentTransfer"]:checked', field => (field.value === '1') ? qs('[data-wrapper="paymentTransferHow"]').classList.remove('hide') : qs('[data-wrapper="paymentTransferHow"]').classList.add('hide'));
		let hasCard = (form.qs('[name="paymentCard"]:checked')?.value === '1');

		// Personne n'encaisse par choix de la structure : la carte ne s'allume pas, le message dit où choisir
		const cardPartnerNone = form.qs('#shop-card-partner-none');

		if(cardPartnerNone !== null && hasCard) {
			cardPartnerNone.classList.remove('hide');
			form.qs('[name="paymentCard"][value="0"]').checked = true;
			hasCard = false;
		}

		// Le formulaire ne porte que le rappel du prestataire qui encaisse (ShopUi::getPaymentCardWarning())
		form.qsa('[data-card-partner]', wrapper => wrapper.classList.toggle('hide', hasCard === false));

	}

}

document.delegateEventListener('input', '#shop-start-form [name="name"]', () => {

	ShopManage.updateFqnAuto();

});

class DateManage {

	static checkAvailableFocusIn(input) {

		if(input.value === '') {
			input.removeAttribute('placeholder');
		}

		input.select();

	}

	static checkAvailableFocusOut(input) {

		if(input.value === '') {
			input.setAttribute('placeholder', input.dataset.placeholder);
		}

	}

	static selectProduct(target) {

		const parent = target.firstParent('.date-products');

		if(target.checked === false) {
			parent.classList.remove('selected');
		} else {
			parent.classList.add('selected');
		}


		qs('#item-create-tabs', tabs => {

			const panel = target.firstParent('.tab-panel');
			const products = panel.qsa('[name^="products["]:checked').length;

			tabs.qs('[data-tab="'+ panel.dataset.tab +'"] .util-counter').innerHTML = (products > 0) ? products : '';

		});

	}

	// Le mois se déplie par une réponse sur son seul bloc : le socle pose resetScroll sur toute navigation qui n'est pas un retour d'historique, et une navigation vers le même écran ramènerait donc la page en haut
	static openMonth(head, structure, shop, month) {

		new Ajax.Query(head)
			.url('/shop/date:getMonth?structure='+ structure +'&shop='+ shop +'&month='+ month)
			.method('get')
			.fetch()
			.then(() => history.updateArgument('month', month, 'replace'));

	}

	// Le pli choisi s'affiche sous la barre : ce qui est au-dessus ne bouge pas. L'adresse le garde, et DateManage.Open le rend au serveur quand un tri ou une page redessine la même livraison
	static selectPanel(tab) {

		MainDeckTabs.select(tab);

		history.updateArgument('panel', tab.dataset.panel, 'replace');

	}

	static refreshCollectionCalendar(form) {

		const query = new URLSearchParams();

		query.append('shop', form.qs('[name="shop"]').value);
		query.append('periodStart', form.qs('[name="periodStart"]').value);
		query.append('periodEnd', form.qs('[name="periodEnd"]').value);
		query.append('frequency', form.qs('[name="frequency"]').value);

		form.qsa('[name="days[]"]:checked', field => {

			query.append('days[]', field.value);
			query.append('orderEndDays['+ field.value +']', form.qs('[name="orderEndDays['+ field.value +']"]').value);
			query.append('orderEndHour['+ field.value +']', form.qs('[name="orderEndHour['+ field.value +']"]').value);

		});

		this.getCollectionUnchecked(form).forEach((isUnchecked, date) => {

			if(isUnchecked) {
				query.append('datesUnchecked[]', date);
			}

		});

		// Deux changements rapprochés lancent deux requêtes, et la plus ancienne peut répondre la dernière
		const sequence = (form.collectionCalendarSequence = (form.collectionCalendarSequence ?? 0) + 1);

		new Ajax.Query()
			.url('/shop/date:getCollectionCalendar?'+ query.toString())
			.method('get')
			.fetch()
			.then((json) => {

				if(sequence !== form.collectionCalendarSequence) {
					return;
				}

				// Une case changée pendant que la requête était en vol n'y figurait pas : l'état du formulaire l'emporte
				const dates = this.getCollectionUnchecked(form);
				const calendar = form.qs('#shop-date-collection-calendar');

				calendar.renderInner(json.calendar);

				form.qs('#shop-date-collection-rest').classList.toggle('hide', json.count === 0);

				calendar.qsa('[name="dates[]"]', field => {

					if(dates.has(field.value) === false || (field.disabled && field.checked)) {
						return;
					}

					if(field.disabled === false) {
						field.checked = (dates.get(field.value) === false);
					} else if(dates.get(field.value)) {
						field.dataset.unchecked = '1';
					} else {
						delete field.dataset.unchecked;
					}

				});

				this.updateCollectionCount(form);

			});

	}

	// Une date verrouillée parce que ses commandes sont fermées garde dans data-unchecked la trace d'un décochage antérieur
	static getCollectionUnchecked(form) {

		const dates = new Map();

		form.qsa('[name="dates[]"]', field => {

			if(field.disabled && field.checked) {
				return;
			}

			dates.set(field.value, field.disabled ? field.dataset.unchecked === '1' : field.checked === false);

		});

		return dates;

	}

	static changeCollectionDays(form) {

		form.qsa('[data-window]', block => {

			if(form.qs('[name="days[]"][value="'+ block.dataset.window +'"]').checked) {
				block.classList.remove('hide');
			} else {
				block.classList.add('hide');
			}

		});

		form.qs('.date-points-days', grid => {

			const days = form.qsa('[name="days[]"]:checked').length;

			form.qsa('[name="days[]"]', field => {

				grid.qsa('[data-points-day="'+ field.value +'"]', cell => {

					cell.classList.toggle('hide', field.checked === false);
					cell.qsa('[name^="points["]', point => point.disabled = (field.checked === false));

				});

			});

			grid.style.setProperty('--date-points-days', Math.max(days, 1));
			grid.classList.toggle('date-points-days-single', days === 1);
			grid.classList.toggle('hide', days === 0);

			this.updateCollectionPoints(grid);

		});

		this.refreshCollectionCalendar(form);

	}

	static updateCollectionPoints(grid) {

		grid.qsa('.util-table-head [data-points-day] input', field => {
			this.updateCollectionPointsAll(field, grid.qsa('[name="points['+ field.firstParent('[data-points-day]').dataset.pointsDay +'][]"]:not(:disabled)'));
		});

		grid.qsa('.date-points-days-row input', field => {
			this.updateCollectionPointsAll(field, field.firstParent('.util-table-row').qsa('[name^="points["]:not(:disabled)'));
		});

	}

	// indeterminate n'existe qu'en propriété : aucun attribut HTML ne le pose
	static updateCollectionPointsAll(field, points) {

		const checked = Array.from(points).filter(point => point.checked).length;

		field.checked = (points.length > 0 && checked === points.length);
		field.indeterminate = (checked > 0 && checked < points.length);

	}

	static updateCollectionWeekday(field) {

		const weekdays = JSON.parse(field.firstParent('form').dataset.weekdays);
		const weekday = parseInt(field.firstParent('[data-window]').dataset.window);
		const daysBefore = parseInt(field.value);
		const label = field.nextElementSibling.qs('[data-weekday]');

		if(isNaN(daysBefore) || daysBefore < 0) {
			label.innerHTML = '';
		} else {
			label.innerHTML = weekdays[((weekday - daysBefore - 1) % 7 + 7) % 7 + 1];
		}

	}

	// Le titre du calendrier compte les mêmes dates que le bouton (`DateUi::getCollectionCalendar()`). Sans date
	// cochée, ou au-delà de ce qu'un envoi crée, le bouton se grise, et le plafond dit combien en décocher.
	static updateCollectionCount(form) {

		const count = form.qsa('[name="dates[]"]:checked:not(:disabled)').length;
		const max = form.qs('#shop-date-calendar-max');
		const excess = (max === null) ? 0 : count - parseInt(max.dataset.max);

		[form.qs('[type="submit"]'), form.qs('#shop-date-calendar-count')].forEach(node => {

			if(node === null) {
				return;
			}

			if(node.matches('[type="submit"]')) {
				node.disabled = (count === 0 || excess > 0);
			}

			if(count === 0) {
				node.innerHTML = node.dataset.labelNone;
			} else {
				node.innerHTML = ((count > 1) ? node.dataset.labelPlural : node.dataset.labelSingular).replace('{value}', count);
			}

		});

		if(max !== null) {
			max.classList.toggle('hide', excess <= 0);
			max.innerHTML = (excess > 0) ? max.dataset.label.replace('{value}', excess) : '';
		}

	}

	static toggleGroupSelection(target) {

		CheckboxField.all(target.firstParent('.util-deck').qs('.util-deck-fold'), target.checked, '[name="batch[]"]');

		this.changeSelection();

	}

	static changeSelection() {

		qsa('#shop-dates-decks .util-deck-aside [name="batch[]"]', field => field.firstParent('.util-deck').classList.toggle('util-deck-selected', field.checked));

		qsa('#shop-dates-decks .batch-all-group', field => {
			this.updateCollectionPointsAll(field, field.firstParent('.util-deck').qsa('.util-deck-fold [name="batch[]"]'));
		});

		return Batch.changeSelection('#batch-date');

	}

	static hideSelection() {

		Batch.hideSelection('#batch-date');

		this.changeSelection();

	}

}

// La livraison qui se replie peut se trouver au-dessus de celle qu'on ouvre et raccourcir la page au-dessus d'elle : le défilement se corrige de ce que sa date a glissé, la date étant ce que l'œil suit. date=0 replie sans rien ouvrir, et c'est alors la livraison repliée que l'œil suit
DateManage.Open = class extends Ajax.Query {

	static filters = ['page', 'sort', 'structure', 'sales', 'panel'];

	url(url) {

		const target = new URL(url, location.href).searchParams;
		const unfolded = qs('#shop-dates-decks [data-unfolded]');
		const folded = unfolded ? unfolded.dataset.unfolded : '';

		this.date = target.get('date') ?? folded;
		this.anchor = (this.date === '0') ? folded : this.date;
		this.top = this.getDateTop();
		this.values = {};

		const current = new URLSearchParams(location.search);

		let query = location.search.setArgument('date', this.date);

		DateManage.Open.filters.forEach(name => {

			if(name === 'panel' && this.date === folded) {
				this.values[name] = target.get(name) ?? current.get(name) ?? '';
			} else {
				this.values[name] = target.get(name) ?? '';
			}

			if(this.values[name] === '') {
				query = query.removeArgument(name);
			} else {
				query = query.setArgument(name, this.values[name]);
			}

		});

		return super.url(location.pathname + query.setArgument('folded', folded));

	}

	done() {

		window.scrollBy(0, this.getDateTop() - this.top);

		history.updateArgument('date', this.date, 'replace');

		DateManage.Open.filters.forEach(name => {

			if(this.values[name] === '') {
				history.removeArgument(name);
			} else {
				history.updateArgument(name, this.values[name], 'replace');
			}

		});

	}

	getDateTop() {

		const slot = qs('#date-row-'+ this.anchor) ?? qs('#date-'+ this.anchor);

		return slot.qs('.util-deck-row-name, .util-deck-title').getBoundingClientRect().top;

	}

};

document.delegateEventListener('change', '#shop-date-create-collection [name="periodStart"], #shop-date-create-collection [name="periodEnd"], #shop-date-create-collection [name="frequency"], #shop-date-create-collection [name^="orderEndDays["], #shop-date-create-collection [name^="orderEndHour["]', e => {

	DateManage.refreshCollectionCalendar(e.delegateTarget.firstParent('form'));

});

document.delegateEventListener('change', '#shop-date-create-collection [name="days[]"]', e => {

	DateManage.changeCollectionDays(e.delegateTarget.firstParent('form'));

});

document.delegateEventListener('input', '#shop-date-create-collection [data-window] [type="number"], #shop-date-update-order-collection [data-window] [type="number"]', e => {

	DateManage.updateCollectionWeekday(e.delegateTarget);

});

// CheckboxField.all() coche sans émettre change : seule la case de tête cliquée émet le sien
document.delegateEventListener('change', '#shop-date-create-collection .date-points-days input', e => {

	DateManage.updateCollectionPoints(e.delegateTarget.firstParent('.date-points-days'));

});

document.delegateEventListener('change', '#shop-date-create-collection [name="dates[]"]', e => {

	DateManage.updateCollectionCount(e.delegateTarget.firstParent('form'));

});

// Toute la tête d'une livraison dépliée la replie. Le délégué ne peut pas être posé sur le chevron,
// qui porte déjà le sien : il relaie le clic vers lui, et laisse passer les gestes de la tête, dont
// le menu déroulant qui a des zones sans lien
document.delegateEventListener('click', '.date-fold-head', e => {

	if(e.target.closest('a, button, label, .dropdown-list') !== null) {
		return;
	}

	e.delegateTarget.qs('.util-deck-chevron').click();

});
