/**
 * Form submission
 */
document.delegateEventListener('submit', 'form[data-ajax-form]', function(e) {

	e.preventDefault();

	// L'envoi remonte aux formulaires parents, dont celui de l'éditeur : un formulaire ou un bouton collé dans
	// l'éditeur ne l'envoie pas plus que le sien
	if(
		isUnderEditable(e.target) ||
		(e.submitter && isUnderEditable(e.submitter))
	) {
		return;
	}

	e.stopImmediatePropagation();

	submitAjaxForm(this, e.submitter);

});

function submitAjaxForm(form, submitter) {

	const method = (form.getAttribute('method') ?? 'POST').toUpperCase();

	const className = form.hasAttribute('data-ajax-class') ?
		evalClass(form.getAttribute('data-ajax-class')) :
		Ajax.Navigation;

	const body = form.form();
	let url = form.getAttribute('data-ajax-form');

	const enable = startWaiter(submitter);

	// Un recalcul posé sur le formulaire ne doit pas bloquer son envoi.
	const object = new className(form).lockAs('submit');

	if(submitter) {
		object.trigger(submitter);
	}

	if(form.dataset.ajaxDownload !== undefined) {
		object.download(form.dataset.ajaxDownload);
	}

	switch(method) {

		case 'GET' :

			url += url.includes('?') ? '&' : '?';
			url += new URLSearchParams(body).toString();

			object
				.method(method)
				.url(url)
				.fetch()
				.then(() => enable(), () => enable());

			break;

		case 'POST' :

			EditorField.holdDraft(form);

			object
				.method(method)
				.url(url)
				.skipHistory()
				.body(body)
				.fetch()
				.then(() => {
					// Uniquement sur succès : un POST refusé ou une coupure réseau
					// doivent laisser le brouillon en place
					EditorField.flushDraft(form);
					enable();
				}, () => {
					EditorField.releaseDraft(form);
					enable();
				});

			break;

		default :
			throw 'Method should be GET or POST';

	}

}

document.delegateEventListener('click', '[data-ajax-submit]', function(e) {

	e.preventDefault();

	if(isUnderEditable(this)) {
		return;
	}

	e.stopImmediatePropagation();

	const url = this.getAttribute('data-ajax-submit');
	const form = this.hasAttribute('data-ajax-target') ? qs(this.getAttribute('data-ajax-target')) : this.firstParent('form');

	if(form.dataset.ajaxSubmitMethod === undefined) {
		form.dataset.ajaxSubmitMethod = form.getAttribute('method');
	}

	if(form === null) {
		throw "No form found for data-ajax-submit";
	}

	form.qsa('[data-form-zombie]', node => node.remove());

	if(this.dataset.ajaxBody !== undefined) {

		JSON.parse(this.dataset.ajaxBody).forEach(([key, value]) => {
			form.insertAdjacentHTML('afterbegin', '<input type="hidden" '+ 'name'.attr(key) +' '+ 'value'.attr(value) +' data-form-zombie="1"/>');
		});

	} else {

		this.post().forEach((value, key) => {
			form.insertAdjacentHTML('afterbegin', '<input type="hidden" '+ 'name'.attr(key) +' '+ 'value'.attr(value) +' data-form-zombie="1"/>');
		});

	}

	if(this.hasAttribute('data-ajax-method')) {
		form.setAttribute('method', this.getAttribute('data-ajax-method'));
	} else if(form.dataset.ajaxSubmitMethod !== undefined) {
		form.setAttribute('method', form.dataset.ajaxSubmitMethod);
	}

	if(this.dataset.ajaxNavigation === 'never') {
		form.setAttribute('action', url);
		form.submit();
	} else {
		form.setAttribute('action', 'javascript:;');
		form.setAttribute('data-ajax-form', url);
		form.dispatchEvent(new CustomEvent("submit"));
	}


});

document.delegateEventListener('click', '[data-clear]', function(e) {

	const field = this.previousElementSibling;

	field.value = '';
	field.dispatchEvent(new Event('input', {bubbles: true}));
	field.dispatchEvent(new Event('change', {bubbles: true}));
	field.focus();

});

// L'unité se lit dans le cadre du champ : la toucher, c'est toucher le champ
// FormUi la pose juste après le champ, et la fiche fieldUnit le demande à un input-group composé à la main, d'où previousElementSibling
document.delegateEventListener('click', '.input-group-unit', function(e) {
	this.previousElementSibling.focus();
});

// Le navigateur fait tourner d'un pas la valeur d'un champ numérique qui a le focus quand la molette passe dessus,
// et un pas de 0,0001 sous un montant arrondi au centime ne se voit pas : la page défile pendant que 1 devient 0,9997.
// Quitter le champ rend la molette au défilement sans toucher à la valeur.
document.addEventListener('wheel', e => {

	if(
		e.target === document.activeElement &&
		e.target.matches('input[type="number"]')
	) {
		e.target.blur();
	}

}, {passive: true});

document.delegateEventListener('input', 'input[data-type="fqn"]', function(e) {

	if(this.value.match(/^[a-z0-9\-]*$/) === null) {
		this.parentNode.classList.add('form-error-field');
	} else {
		this.parentNode.classList.remove('form-error-field');
	}

});

document.delegateEventListener('input', 'div.form-range input[type="range"]', function(e) {

	RangeField.updateLabel(e.target);

});

document.delegateEventListener('dropdownAfterShow', '.form-range-label', function(e) {

	const range = e.target.previousSibling;
	const list = e.detail.list;

	list.qs('[type="number"]').select();
	list.qs('[type="number"]').value = range.value;

});

/**
 * Manipulates editor fields
 */
class EditorField {

	/**
	 * Le formulaire a été accepté : les brouillons de ses éditeurs n'ont plus lieu d'être.
	 * On ne touche à EditorDraft que s'il y a un éditeur, donc que si editor.js est chargé
	 */
	static flushDraft(form) {

		if(form.qsa('.editor[data-draft]').length > 0) {
			EditorDraft.flushForm(form);
		}

	}

	static holdDraft(form) {

		if(form.qsa('.editor[data-draft]').length > 0) {
			EditorDraft.holdForm(form);
		}

	}

	static releaseDraft(form) {

		if(form.qsa('.editor[data-draft]').length > 0) {
			EditorDraft.releaseForm(form);
		}

	}

}

/**
 * Manipulates ranges
 */
class RangeField {

	static setValue(target) {

		const newValue = target.firstParent('.form-range-label').qs('[type="number"]').value;

		// On va mettre à jour le range
		target.firstParent('.form-range').qs('[type="range"]', rangeField => {

			rangeField.dataset.internalInput = 'true';
			rangeField.value = newValue;
			rangeField.dispatchEvent(new Event("input"));

		});

	}

	static updateLabel(target) {

		if(target.dataset.internalInput === 'true') {
			target.dataset.internalInput = 'false';
			return;
		}
		const label = target.firstParent('div.form-range').qs('[type="number"]');
		label.value = target.value;

	}

}

/**
 * Manipulates switch
 */
class SwitchField {

	static change(target, onchange) {

		const active = target.classList.contains('field-switch-off');

		target.toggleSwitch();

		const input = target.qs('input');

		input.value = active ? target.dataset.valueOn : target.dataset.valueOff;

		if(onchange) {
			onchange(input);
		}

	}

	static updateLabel(target) {

		const label = target.firstParent('div.form-range').qs('[type="number"]');
		label.value = target.value;

	}

}

/**
 * Manipulates calculations
 */
document.delegateEventListener('input', '[data-calculation]', function(e) {
	CalculationField.calculateValue(this);
});

class CalculationField {

	/**
	 * Calculates the final value according to the input content
	 */
	static calculateValue(target) {
		const currentOperation = target.value.replace(/,/g, '.').replace(/=/g, '');
		const hiddenElement = target.firstParent('div').qs('input[type="hidden"]');
		const resultElement = target.firstParent('div').qs('[data-calculated]');

		// La saisie s'évalue : elle n'est qu'une opération de nombres
		if(/^[\d\s.+\-*\/()]*$/.test(currentOperation) === false) {
			hiddenElement.setAttribute('value', ''); // reset value
			resultElement.hide();
			return;
		}

		if(!currentOperation) {
			hiddenElement.setAttribute('value', ''); // reset value
			resultElement.hide();
		}

		try {
			const result = round(eval(currentOperation));

			if(isNaN(result) === false) {
				if(result.toString() === currentOperation.toString()) {
					resultElement.hide();
				} else {
					resultElement.removeHide();
				}
				resultElement.innerHTML = '= ' + result;
				hiddenElement.setAttribute('value', result);
			} else {
				hiddenElement.setAttribute('value', ''); // reset value
			}
		} catch(e) {
			hiddenElement.setAttribute('value', ''); // reset value
		}
	}

	/**
	 * Sets the field to the given value
	 */
	static setValue(hiddenTarget, value) {

		hiddenTarget.setAttribute('value', value);

		const resultElement = hiddenTarget.firstParent('div').qs('[data-calculated]');

		if(resultElement) {

			resultElement.hide(); // hides because values are the same (calculated + input)
			resultElement.innerHTML = '= ' + value;

			// Updates the input field
			const operationElement = resultElement.firstParent('div').qs('input[data-calculation="1"]');

			if(operationElement) {
				operationElement.value = value;
			}
		}

	}

	static getValue(hiddenTarget) {

		return parseFloat(hiddenTarget.getAttribute('value'));

	}
}

/**
 * Manipulates dates
 */

document.delegateEventListener('input', '[data-week-number]', function(e) {
	DateField.updateWeeks(this);
});

document.delegateEventListener('mouseover', '[data-touch="no"] a.field-week-selector-bubble[data-week]', function(e) {
	DateField.previewWeeks(this);
});

document.delegateEventListener('mouseleave', '[data-touch="no"] .field-week-selector', function(e) {
	DateField.leaveWeeks(this);
});

// La flèche d'année retient son sens : le calendrier qui la remplace lui rend le focus (DateField.paintWeeksCalendar()).
// Lu avant le clic, que le lien data-ajax arrête
document.delegateEventListener('pointerdown', '.field-weeks-wrapper a.field-week-selector-navigation, .field-weeks-list a.field-week-selector-navigation', function(e) {
	DateField.keepWeeksNavigation(this);
});

document.delegateEventListener('keydown', '.field-weeks-wrapper a.field-week-selector-navigation, .field-weeks-list a.field-week-selector-navigation', function(e) {

	if(e.key === 'Enter' || e.key === ' ') {
		DateField.keepWeeksNavigation(this);
	}

});

// Le premier clic d'une plage s'annule avant que la liste ne se ferme
Lime.Escape.closers.unshift(() => DateField.cancelWeeks());

// La ligne de valeur d'un champ semaine, ses semaines et ses flèches d'année sont des liens sans adresse : Entrée ne
// les suit pas
document.delegateEventListener('keydown', '.field-week-line, a.field-week-selector-bubble[tabindex], a.field-week-selector-navigation[tabindex]', function(e) {

	if(e.key === 'Enter' || e.key === ' ') {

		e.preventDefault();

		// Le calendrier est remplacé par celui de l'autre année : le focus revient à la flèche du même sens
		// (DateField.paintWeeks()), d'où un second Entrée change encore d'année au lieu de choisir une semaine
		if(this.matches('.field-week-selector-navigation')) {

			const wrapper = DateField.getWeekWrapper(this);

			if(wrapper !== null) {
				wrapper.dataset.focusNavigation = this.matches('.field-week-selector-navigation-before') ? 'before' : 'after';
			}

		}

		this.click();

	}

});

class DateField {

	static weeks = {};

	/* Le champ semaine de FormUi::week() */
	static changeFieldWeek(selector, target) {

		const wrapper = qs(selector);
		const week = target.dataset.week;

		wrapper.qs('[data-fallback="year"]').value = week.substring(0, 4);
		wrapper.qs('[data-fallback="weekNumber"]').value = parseInt(week.substring(6, 8));
		wrapper.qs('input.field-week-value').value = week;

		this.paintWeekField(wrapper);

	};

	static getWeekSelector(wrapper) {
		// Ouverte, la liste vit dans `body` (`Lime.Dropdown.open()`)
		return wrapper.qs('.field-week-selector') ?? qs('[data-dropdown-id="'+ wrapper.id +'-week-list"] .field-week-selector');
	};

	// Le champ d'un calendrier, qu'il soit posé à plat ou ouvert dans `body`, où sa liste porte l'identifiant du champ
	// (getWeekSelector()). Le calendrier de \util\FormUi::weekSelector() rendu hors d'un champ n'en a pas
	static getWeekWrapper(node) {

		const wrapper = node.firstParent('.field-week-wrapper');

		if(wrapper !== null) {
			return wrapper;
		}

		const list = node.firstParent('[data-dropdown-id^="field-week-wrapper-"][data-dropdown-id$="-week-list"]');

		return (list === null) ? null : qs('#'+ list.dataset.dropdownId.slice(0, -'-week-list'.length));

	};

	static getWeekValue(wrapper) {

		const week = wrapper.qs('input.field-week-value').value;

		return (week.length === 8) ? week : null;

	};

	// La ligne de valeur et la semaine choisie du calendrier, d'après les champs cachés
	static paintWeekField(wrapper) {

		const week = this.getWeekValue(wrapper);
		const line = wrapper.qs('.field-week-line');

		if(line !== null) {

			const label = (week === null) ? null : this.getWeekLabel(wrapper, week);

			line.classList.toggle('field-week-line-empty', week === null);
			line.qs('.field-week-line-title').textContent = (label === null) ? line.dataset.empty : label[0];
			line.qs('.field-week-line-dates').textContent = (label === null) ? '' : label[1];

		}

		const calendar = this.getWeekSelector(wrapper);

		if(calendar !== null) {
			this.paintWeeks('#'+ wrapper.id, calendar);
		}

	};

	// Rappelé à chaque rendu du calendrier, à l'ouverture comme à chaque changement d'année (`onrender`)
	static paintWeeks(selector, calendar = null) {

		const wrapper = qs(selector);

		if(wrapper === null) {
			return;
		}

		calendar ??= this.getWeekSelector(wrapper);

		const week = this.getWeekValue(wrapper);

		calendar.qsa('.field-week-selector-bubble[data-week]', node => node.classList.toggle('field-week-selector-bubble-chosen', node.dataset.week === week));

		// Un changement d'année remplace le calendrier, et le focus qui était dans l'ancien retombe sur `body`. Joué au
		// clavier, il revient sur la flèche du même sens, ou sur l'autre quand l'année atteint sa borne ; à la souris,
		// sur la semaine choisie quand la liste est ouverte (elle vit alors hors du champ)
		const navigation = wrapper.dataset.focusNavigation ?? null;

		delete wrapper.dataset.focusNavigation;

		if(document.activeElement === document.body) {

			if(navigation !== null) {
				(calendar.qs('a.field-week-selector-navigation-'+ navigation) ?? calendar.qs('a.field-week-selector-navigation'))?.focus({preventScroll: true});
			} else if(wrapper.contains(calendar) === false) {
				this.focusWeek(calendar);
			}

		}

	};

	static focusWeek(calendar) {
		(calendar.qs('.field-week-selector-bubble-chosen') ?? calendar.qs('.field-week-selector-bubble-current') ?? calendar.qs('a.field-week-selector-bubble'))?.focus({preventScroll: true});
	};

	static getWeekLabel(wrapper, week) {

		const labels = JSON.parse(wrapper.dataset.labels);
		const withYear = (wrapper.dataset.withYear === 'true');

		const year = parseInt(week.substring(0, 4));
		const number = parseInt(week.substring(6, 8));

		const from = this.getDateOfISOWeek(1, number, year);
		const to = this.getDateOfISOWeek(7, number, year);

		let fromText = String(from.getDate());

		if(from.getMonth() !== to.getMonth()) {
			fromText += ' '+ labels.months[from.getMonth()];
		}

		// La semaine 1 peut commencer en décembre de l'année précédente
		if(withYear && from.getFullYear() !== to.getFullYear()) {
			fromText += ' '+ from.getFullYear();
		}

		const toText = to.getDate() +' '+ labels.months[to.getMonth()] + (withYear ? ' '+ to.getFullYear() : '');

		return [
			labels.week.replace('{value}', number),
			labels.dates.replace('{from}', fromText).replace('{to}', toText)
		];

	};

	static openWeekSelector(target) {

		const wrapper = target.firstParent('.field-week-wrapper');

		// task.js rend le champ inactif en désactivant ses champs cachés
		if(wrapper.qs('input.field-week-value').disabled) {
			return;
		}

		const list = Lime.Dropdown.getListFromButton(target);
		const calendar = list.qs('.field-week-selector');

		// Le calendrier s'ouvre sur l'année du champ, qu'un script a pu changer depuis le rendu (seriesWrite.js)
		const year = parseInt(wrapper.qs('[data-fallback="year"]').value);

		if(
			isNaN(year) === false &&
			wrapper.dataset.withYear === 'true' &&
			parseInt(calendar.dataset.year) !== year
		) {

			const link = calendar.qs('a.field-week-selector-navigation');

			if(link !== null) {
				link.setAttribute('post-year', year);
				link.click();
			}

		}

		this.paintWeeks('#'+ wrapper.id, calendar);

		const color = getComputedStyle(wrapper).getPropertyValue('--field-week-color');

		if(color !== '') {
			list.style.setProperty('--field-week-color', color);
		}

		Lime.Dropdown.open(target, "center-center");

		// Le clavier entre dans le calendrier par la semaine choisie, la semaine en cours à défaut : la liste ouverte
		// vit à la fin de `body`, où Tab ne mène pas depuis la ligne. Le calendrier d'une autre année, demandé plus
		// haut, prend le focus à son rendu
		this.focusWeek(calendar);

	};

	/* Le champ de plusieurs semaines de FormUi::weeks(). Les semaines retenues sont les champs cachés postés, la semaine
	   du premier clic est gardée dans le champ, que le changement d'année ne remplace pas */
	static getWeekSet(wrapper) {

		const set = new UtilWeekSet(Array.from(wrapper.qsa(':scope > input[type="hidden"]'), node => node.value));
		set.pending = wrapper.dataset.pending ?? null;

		return set;

	};

	static saveWeeks(wrapper, set) {

		wrapper.qsa(':scope > input[type="hidden"]', node => node.remove());

		const template = wrapper.qs('template.field-weeks-input').content.firstElementChild;

		set.getValues().forEach(week => {

			const input = template.cloneNode();
			input.value = week;

			wrapper.append(input);

		});

		if(set.pending === null) {
			delete wrapper.dataset.pending;
		} else {
			wrapper.dataset.pending = set.pending;
		}

		this.paintWeeksField(wrapper);

	};

	// Le champ d'une semaine de son calendrier, posé à plat ou ouvert dans `body`
	static getWeeksWrapper(node) {

		const wrapper = node.firstParent('.field-weeks-wrapper');

		if(wrapper !== null) {
			return wrapper;
		}

		const list = node.firstParent('.field-weeks-list');

		return (list === null) ? null : qs('#'+ list.dataset.dropdownId.slice(0, -'-week-list'.length));

	};

	static changeFieldWeeks(selector, target) {

		const wrapper = qs(selector);
		const set = this.getWeekSet(wrapper);

		if(set.click(target.dataset.week) !== null) {
			this.saveWeeks(wrapper, set);
		}

	};

	// Les semaines d'un mois sont celles que le calendrier range sur sa ligne (\util\FormUi::weekSelector()), hors des
	// semaines qui sortent des bornes
	static getMonthWeeks(month) {
		return Array.from(month.nextElementSibling.qsa('a.field-week-selector-bubble[data-week]'), node => node.dataset.week);
	};

	static changeFieldWeeksMonth(selector, target) {

		const wrapper = qs(selector);
		const set = this.getWeekSet(wrapper);

		set.toggleMonth(this.getMonthWeeks(target));

		this.saveWeeks(wrapper, set);

	};

	// Échap annule le premier clic d'une plage et laisse le calendrier ouvert. Seulement quand on est dans ce calendrier :
	// sa liste ouverte, ou le focus dans le calendrier à plat. Une liste fermée par un clic dehors, ou un calendrier à
	// plat quitté, garde sa semaine en attente, et l'appui revient alors à ce qu'il doit fermer
	static cancelWeeks() {

		const wrappers = Array.from(qsa('.field-weeks-wrapper[data-pending]')).filter(wrapper => (
			wrapper.dataset.display === 'calendar' ?
				wrapper.contains(document.activeElement) :
				qs('[data-dropdown-id="'+ wrapper.id +'-week-list"].dropdown-list-open') !== null
		));

		wrappers.forEach(wrapper => {
			delete wrapper.dataset.pending;
			this.paintWeeksField(wrapper);
		});

		return (wrappers.length > 0);

	};

	// La surimpression montre ce que ferait le clic : avec une semaine en attente, la plage qu'il ajouterait jusqu'à la
	// semaine sous le pointeur ; sans attente, la plage de la semaine retenue sous le pointeur dans son année, qu'il
	// retirerait
	static previewWeeks(target) {

		const wrapper = this.getWeeksWrapper(target);

		if(wrapper === null) {
			return;
		}

		const set = this.getWeekSet(wrapper);
		const preview = new Set(set.getPreview(target.dataset.week));
		const removal = set.isRemoval(target.dataset.week);
		const calendar = this.getWeekSelector(wrapper);

		calendar.qsa('a.field-week-selector-bubble[data-week]', node => {
			node.classList.toggle('field-week-selector-bubble-preview', removal === false && preview.has(node.dataset.week));
			node.classList.toggle('field-week-selector-bubble-removal', removal && preview.has(node.dataset.week));
		});

	};

	static keepWeeksNavigation(target) {

		const wrapper = this.getWeeksWrapper(target);

		if(wrapper !== null) {
			wrapper.dataset.focusNavigation = target.matches('.field-week-selector-navigation-before') ? 'before' : 'after';
		}

	};

	// Le pointeur sorti du calendrier, la surimpression ne montre plus aucune plage
	static leaveWeeks(calendar) {
		calendar.qsa('.field-week-selector-bubble-preview, .field-week-selector-bubble-removal', node => node.classList.remove('field-week-selector-bubble-preview', 'field-week-selector-bubble-removal'));
	};

	// La croix du calendrier ouvert au-dessus de la page le ferme comme un clic dehors, sans rien annuler
	static closeWeekSelector(target) {

		const list = target.firstParent('.dropdown-list');

		Lime.Dropdown.close(qs('[data-dropdown-id="'+ list.dataset.dropdownId.slice(0, -'-list'.length) +'"]'));

	};

	static paintWeeksField(wrapper) {

		const set = this.getWeekSet(wrapper);
		const labels = JSON.parse(wrapper.dataset.labels);

		const weeks = set.getValues();
		const years = set.getYears();
		const withYear = (years.length > 1);

		const total = this.getWeeksTotal(labels, weeks, years);

		const line = wrapper.qs('.field-week-line');

		if(line !== null) {

			line.classList.toggle('field-week-line-empty', weeks.length === 0);
			line.qs('.field-week-line-title').textContent = (weeks.length === 0) ?
				total :
				set.getRuns().map(([from, to]) => this.getWeekRangeLabel(labels, from, to, withYear)).join(', ') +' · '+ total;

		}

		const calendar = this.getWeekSelector(wrapper);

		if(calendar !== null) {
			this.paintWeeksCalendar('#'+ wrapper.id, calendar);
		}

	};

	// Rappelé à chaque rendu du calendrier, à l'ouverture comme à chaque changement d'année (`onrender`)
	static paintWeeksCalendar(selector, calendar) {

		const wrapper = qs(selector);

		if(wrapper === null) {
			return;
		}

		const set = this.getWeekSet(wrapper);
		const states = {};

		set.getRuns().forEach(([from, to]) => {

			const span = UtilWeekSet.getSpan(from, to);

			span.forEach((week, position) => states[week] = (span.length === 1) ? 'chosen' : (position === 0) ? 'start' : (position === span.length - 1) ? 'end' : 'between');

		});

		calendar.qsa('a.field-week-selector-bubble[data-week]', node => {

			const week = node.dataset.week;

			node.classList.remove('field-week-selector-bubble-chosen', 'field-week-selector-bubble-start', 'field-week-selector-bubble-between', 'field-week-selector-bubble-end', 'field-week-selector-bubble-pending', 'field-week-selector-bubble-preview', 'field-week-selector-bubble-removal');

			if(week === set.pending) {
				node.classList.add('field-week-selector-bubble-pending');
			} else if(states[week] !== undefined) {
				node.classList.add('field-week-selector-bubble-'+ states[week]);
			}

		});

		calendar.qsa('a.field-week-selector-month', node => {

			node.classList.toggle('field-week-selector-month-chosen', set.isComplete(this.getMonthWeeks(node)));

		});

		// Un changement d'année remplace le calendrier, et le focus qui était dans l'ancien retombe sur `body` : il revient
		// sur la flèche du même sens, ou sur l'autre quand l'année atteint sa borne, pour qu'Échap annule encore une
		// semaine en attente ; à l'ouverture de la liste, qui vit hors du champ, sur une semaine
		const navigation = wrapper.dataset.focusNavigation ?? null;

		delete wrapper.dataset.focusNavigation;

		if(document.activeElement === document.body) {

			if(navigation !== null) {
				(calendar.qs('a.field-week-selector-navigation-'+ navigation) ?? calendar.qs('a.field-week-selector-navigation'))?.focus({preventScroll: true});
			} else if(wrapper.contains(calendar) === false) {
				this.focusWeek(calendar);
			}

		}

	};

	static getWeekRangeLabel(labels, from, to, withYear) {

		const label = week => parseInt(week.substring(6, 8)) + (withYear ? ' · '+ week.substring(0, 4) : '');

		if(from === to) {
			return label(from);
		}

		if(withYear && from.substring(0, 4) === to.substring(0, 4)) {
			return labels.span.replace('{from}', parseInt(from.substring(6, 8))).replace('{to}', parseInt(to.substring(6, 8))) +' · '+ from.substring(0, 4);
		}

		return labels.span.replace('{from}', label(from)).replace('{to}', label(to));

	};

	static getWeeksTotal(labels, weeks, years) {

		if(weeks.length === 0) {
			return labels.empty;
		}

		const count = (weeks.length > 1 ? labels.many : labels.one).replace('{value}', weeks.length);

		if(years.length === 1) {
			return labels.year.replace('{weeks}', count).replace('{year}', years[0]);
		} else {
			return labels.years.replace('{weeks}', count).replace('{from}', years[0]).replace('{to}', years[years.length - 1]);
		}

	};

	static openWeeksSelector(target) {

		const wrapper = target.firstParent('.field-weeks-wrapper');

		if(wrapper.qs('template.field-weeks-input').content.firstElementChild.disabled) {
			return;
		}

		// Une semaine restée en attente quand la liste s'est fermée ne survit pas à sa réouverture
		if(wrapper.dataset.pending !== undefined) {
			delete wrapper.dataset.pending;
			this.paintWeeksField(wrapper);
		}

		const list = Lime.Dropdown.getListFromButton(target);
		const color = getComputedStyle(wrapper).getPropertyValue('--field-week-color');

		if(color !== '') {
			list.style.setProperty('--field-week-color', color);
		}

		Lime.Dropdown.open(target, "center-center");

		this.focusWeek(list.qs('.field-week-selector'));

	};

	/* Handle fallback <input type="month"/> */
	static startFieldMonth(selector, display) {

		const wrapper = qs(selector);

		if(wrapper.length === 0) {
			return;
		}

		if(display === 'auto') {

			const test = document.createElement('input');
			test.type = 'month'; // Vérification de la disponibilité du type sur le navigateur du client

			display = (test.type === 'month') ? 'native' : 'fallback';

		}

		if(display === 'native') {
			wrapper.qs('div.field-month-native').classList.remove('hide');
		} else {
			wrapper.qs('div.field-month-fallback').classList.remove('hide');
		}

		wrapper.qsa('div.field-month-fallback input, select', node => {

			node.addEventListener('input', () => {

				let monthNumber = wrapper.querySelector('[data-fallback="monthNumber"]').value.padStart(2, '0');
				let year = wrapper.querySelector('[data-fallback="year"]').value;

				wrapper.querySelector('div.field-month-native input').value = year +'-'+ monthNumber;

			});

		});

	};

	static updateWeeks(selector) {

		// Un script qui pose la semaine d'un champ de FormUi::week() par ses champs cachés appelle aussi cette méthode
		const wrapper = selector.firstParent('.field-week-wrapper');

		if(wrapper !== null) {
			this.paintWeekField(wrapper);
			return;
		}

		const label = qs(selector.dataset.weekNumber);
		const weekNumber = parseInt(selector.value);

		if(weekNumber) {

			const year = new Date().getFullYear();

			const startDate = this.getDateOfISOWeek(1, weekNumber, year);
			const endDate = this.getDateOfISOWeek(7, weekNumber, year);

			label.innerHTML = this.formatDateElement(startDate.getDate()) +'/'+ this.formatDateElement(1 + startDate.getMonth()) +'&nbsp;'+ Lime.Asset.icon('arrow-right') +'&nbsp;'+ this.formatDateElement(endDate.getDate()) +'/'+ this.formatDateElement(1 + endDate.getMonth());

		} else {
			label.innerHTML = '';
		}

	};

	static formatDateElement(value) {
		return (value < 10 ? '0' : '') + value;
	}

	static getDateOfISOWeek(day, week, year) {
		const simple = new Date(year, 0, 1 + (week - 1) * 7);
		const dow = simple.getDay();
		if(dow <= 4) {
			simple.setDate(simple.getDate() - simple.getDay() + day);
		} else {
			simple.setDate(simple.getDate() + 7 + day - simple.getDay());
		}
		return simple;
	}

	static onclickWeek(url, target) {

		new Ajax.Navigation()
			.url(url.replace('__CURRENT__', target.dataset.week))
			.fetch();

	}

	static onclickMonth(url, target) {

		new Ajax.Navigation()
			.url(url.replace('__CURRENT__', target.dataset.month))
			.fetch();

	}

}

class CheckboxField {

	static all(target, checked, selector, callback = undefined) {

		target.qsa(selector, field => {

			if(field.disabled === true) {
				return;
			}

			field.checked = checked;

			if(typeof callback !== 'undefined') {
				callback(field);
			}

		});

	}

	static check(target, name, value) {

		const form = target.firstParent('form');
		form.qsa('[name^="'+ name +'"]', field => {

			if(field.disabled === true) {
				return;
			}

			field.checked = value;

		});

	}

}

class ColorField {

	static update(field) {

		const wrapper = field.firstParent('.field-color');

		wrapper.qs('input[type="checkbox"]', checkbox => checkbox.checked = false);

		const hiddenField = wrapper.qs('input[type="hidden"]');
		hiddenField.value = field.value;
		hiddenField.dispatchEvent(new CustomEvent("input"));

	}

	static setEmpty(field, emptyColor = '#000000') {

		const wrapper = field.firstParent('.field-color')

		const hiddenField = wrapper.qs('input[type="hidden"]');
		wrapper.qs('input[type="color"]').value = emptyColor;
		hiddenField.value = (field.checked ? '' : emptyColor);
		hiddenField.dispatchEvent(new CustomEvent("input"));

	}

}

class SelectDropdownField {

	static select(target) {

		const head = target.firstParent('.form-dropdown-list').previousSibling.qs('.form-dropdown-head');

		const selectedItem = target.firstParent('.dropdown-item');
		head.innerHTML = selectedItem.qs('.form-dropdown-content').innerHTML;

		const items = target.firstParent('.dropdown-list');
		items.qs('.dropdown-item.selected', item => item.classList.remove('selected'));
		selectedItem.classList.add('selected');

	}

}

/**
 * Manipulates field with a limit
 */
const selector = 'div.form-character-count-wrapper input[type=text], div.form-character-count-wrapper textarea';

document.delegateEventListener('focus', selector, function(e) {
	CounterField.refresh(this);
	CounterField.show(this);
});

document.delegateEventListener('blur', selector, function(e) {
	CounterField.hide(this);
});

document.delegateEventListener('input', selector, function(e) {
	CounterField.refresh(this);
});

class CounterField {

	static show(input, visible) {

		const counter = qs(".form-character-count[data-limit-for="+ input.id +"]");

		counter.style.display = 'flex';

		if(input.tagName == "TEXTAREA") {

			const originalHeight = input.offsetHeight;
			const newHeight = originalHeight - counter.offsetHeight;

			input.style.height = newHeight +'px';
			input.setAttribute('data-field-height', originalHeight);

		}
	};

	static hide(input, visible) {

		const counter = qs(".form-character-count[data-limit-for="+ input.id +"]");

		counter.style.display = '';

		if(input.tagName == "TEXTAREA") {

			const originalHeight = input.getAttribute('data-field-height');

			input.style.height = originalHeight +'px';
			input.removeAttribute('data-field-height');

		}
	};

	static refresh(input) {

		const counter = qs(".form-character-count[data-limit-for="+ input.id +"]");
		const wrapper = input.firstParent('.form-character-count-wrapper');

		const limit = parseInt(input.getAttribute("data-limit"));

		const count = input.value.length;
		const countLeft = limit - count;

		counter.classList.remove("error");
		counter.classList.add("focus");
		wrapper.classList.remove("form-error-field");

		if(countLeft < 0) {
			counter.classList.add("error");
			counter.classList.remove("focus");
			wrapper.classList.add("form-error-field");
		}

		if(input.tagName === 'TEXTAREA') {
			counter.innerHTML = count +'/'+ limit;
		} else {
			counter.innerHTML = countLeft;
		}
	}


};

/*
 * Le libellé d'un champ lui donne le curseur et lui renvoie son clic, une fois son propre clic propagé : la marque
 * posée ici en capture précède donc les deux, qui laissent la liste fermée. Le geste fini, la marque tombe.
 */
document.addEventListener('click', e => {

	const control = e.target.closest('label')?.control;

	if(control?.matches('[data-autocomplete-url]')) {
		AutocompleteField.labelClicked = control;
		setTimeout(() => AutocompleteField.labelClicked = null, 0);
	}

}, true);

/**
 *  Autocomplete features
 */
class AutocompleteField {

	static queryTimeout = null;
	static round = {};
	static sequence = 0;
	static opened = null;
	static chosen = {};
	static ignoreNextFocus = false;
	static focusQuiet = null;
	static labelClicked = null;
	static clickListener = {};

	static getDropdown(input) {

		const dropdownId = input.id +'-autocomplete';

		if(this.hasDropdown(input) === false) {

			const dropdown = document.createElement('div');
			dropdown.id = dropdownId;
			dropdown.classList.add('autocomplete-dropdown');

			if(input.dataset.autocompleteTextual) {
				dropdown.classList.add('autocomplete-dropdown-textual');
			}

			input.insertAdjacentElement('afterend', dropdown);
		}

		return qs('#'+ dropdownId);

	}

	static hasDropdown(input) {
		return (qs('#'+ input.id +'-autocomplete') !== null);
	}

	static start(input) {

		const focus = () => {

			if(AutocompleteField.ignoreNextFocus) {
				AutocompleteField.ignoreNextFocus = false;
				return;
			}

			if(input.id === null) {
				throw 'Missing ID for input';
			}

			this.init(input); // Init autocomplete field once

			if(this.focusQuiet !== input && this.labelClicked !== input) {
				this.query(input);
			}

			input.setSelectionRange(0, input.value.length);

			// Le libellé laisse la liste fermée : armée ici, l'écoute jetterait la recherche d'une mise au point suivante, et `move()` l'arme de toute façon quand la liste s'ouvre
			if(this.isFullscreen() === false && this.labelClicked !== input) {
				this.watchClick(input);
			}

		};

		input.addEventListener('focusin', focus);

		// Le `onrender` d'un parent passe avant celui du champ : un parcours qui y pose le curseur le fait avant l'écoute
		if(document.activeElement === input) {
			focus();
		}

	};

	/*
	 * Un clic hors du champ ferme la liste, un clic dans le champ la garde. L'écoute se pose au `focusin`, et aussi
	 * à l'ouverture de la liste, qui peut se passer de lui : la saisie dans le champ qui a gardé le curseur après un
	 * choix au clavier rouvre la liste, que le clic extérieur doit fermer comme les autres. Une seule écoute par
	 * champ, jusqu'à ce que `internalRemove()` la retire.
	 */
	static watchClick(input) {

		if(this.clickListener[input.id] !== undefined) {
			return;
		}

		this.clickListener[input.id] = (e) => {

			let target;
			for(target = e.target; target && target !== input; target = target.parentNode);

			if(target !== input) {
				this.internalRemove(input);
			} else {
				watch();
			}

		};

		const watch = () => setTimeout(() => document.addEventListener('click', this.clickListener[input.id], {once: true}), 0);

		watch();

	};

	/*
	 * Pose le curseur dans le champ sans ouvrir la liste, qui couvrirait les champs suivants.
	 */
	static focus(input) {

		this.focusQuiet = input;

		try {
			input.focus();
		} finally {
			this.focusQuiet = null;
		}

	}

	static init(input) {

		if(input.hasAttribute('data-autocomplete')) {
			return;
		}

		input.setAttribute('data-autocomplete', 'on');
		input.setAttribute('autocomplete', 'off');

		// Le champ est rendu avec le texte de la valeur qu'il porte, ou sans texte ni valeur : l'un accompagne l'autre
		// au même titre qu'un choix fait dans la liste
		this.chosen[input.id] = input.value;

		input.addEventListener('focusin', () => {
			input.setSelectionRange(0, input.value.length);
		});

		// Le champ qui a déjà le curseur ne reçoit pas le `focusin` qui ouvre la liste : un clic l'ouvre à sa place
		input.addEventListener('click', () => {

			if(document.activeElement === input && this.hasDropdown(input) === false && this.labelClicked !== input) {
				this.query(input);
			}

		});

		// Workaround pour téléphone qui lance deux events 'input' pour un seul changement dans le champ
		input.lastValue = null;

		input.addEventListener('input', () => {

			if(input.value !== input.lastValue) {
				input.lastValue = input.value;
				this.change(input);
			}

		});

		input.addEventListener('keydown', e => {

			switch(e.key) {

				case 'Enter' : // Enter

					e.preventDefault();

					if(this.hasDropdown(input)) {

						this.getDropdown(input).qs('li.selected', input => {
							input.dispatchEvent(new CustomEvent('autocompleteEnter'));
						});

					}

					break;

				case 'ArrowUp' :
					this.hover(input, 'up', e);
					break;

				case 'ArrowDown' :
					this.hover(input, 'down', e);
					break;
			}


		});

	};

	static change(input) {

		this.onUpdate(input);

		this.cancelQuery();

		this.queryTimeout = setTimeout(() => {
			this.queryTimeout = null;
			this.query(input);
		}, 200);

	};

	static query(input) {

		// Une recherche lancée rend caduque celle que la saisie avait programmée, qu'elle ait été tapée dans ce champ,
		// dont le texte part ici, ou dans un champ quitté depuis, dont la liste rouverte fermerait celle-ci
		this.cancelQuery();

		const url = input.dataset.autocompleteUrl;
		const body = new URLSearchParams();

		if(input.dataset.autocompleteBody) {
			Object.entries(JSON.parse(input.dataset.autocompleteBody)).forEach(([key, value]) => {
				if(value !== null && typeof value === 'object') {
					Object.entries(value).forEach(([subKey, subValue]) => {
						body.append(key +'['+ subKey +']', subValue);
					});
				} else {
					body.append(key, value);
				}
			});
		}

		if(input.dataset.autocompleteHead) {
			body.set(JSON.parse(input.dataset.autocompleteHead).name, input.dataset.autocompleteHeadSelected);
		}

		const items = input.dataset.autocompleteItems;

		const field = input.getAttribute('data-autocomplete-field');
		const multiple = (field.indexOf('[]') !== -1);

		// La valeur choisie ne s'efface qu'avec le texte qui l'accompagne : la liste rouverte sans le retoucher, par un clic,
		// la flèche ou le `focusin`, la garde, et Échap ou la sortie du champ retrouvent le choix tel qu'il était
		if(multiple === false && this.chosen[input.id] !== input.value) {
			qs('#'+ items).innerHTML = '';
			delete this.chosen[input.id];
		}

		const detail = {
			body: body,
			query: input.value
		};

		this.onBeforeQuery(input, detail);

		const value = detail.query;

		AutocompleteField.move(input);

		body.set('query', value);

		// Une recherche partie après celle-ci la rend caduque : sa réponse, si elle arrivait la dernière, rendrait la liste
		// d'un texte que le champ ne porte plus. Chaque recherche a son verrou, sinon celle de la frappe, partie avant la
		// réponse de celle du focus, serait refusée (`LOCK_FAILED`) et la liste resterait vide.
		const round = this.round[input.id] = {};

		new Ajax.Query(input)
			.lockAs('autocomplete-'+ (++this.sequence))
			.url(url)
			.body(body)
			.fetch()
			.then((json) => {

				if(this.round[input.id] !== round) {
					return;
				}

				// Le focus est perdu suite au déplacement précédent
				if(document.activeElement !== input) {

					// La marque ne vaut que pour le `focusin` de cet appel : un `focus()` qui n'en émet pas la laisserait
					// avaler le premier `focusin` du champ suivant
					AutocompleteField.ignoreNextFocus = true;

					try {
						input.focus();
					} finally {
						AutocompleteField.ignoreNextFocus = false;
					}

				}

				// Une valeur déjà choisie d'un champ multiple ne s'ajouterait pas une seconde fois (`apply()`) : la liste ne
				// la propose plus
				const results = multiple ?
					json.results.filter(result => result.value === undefined || qs('#'+ items +' > [data-value="'+ CSS.escape(String(result.value)) +'"]') === null) :
					json.results;

				AutocompleteField.source(input, results);

				this.onSource(input, {
					query: value,
					results: json.results
				});

			});

	};

	static onUpdate(input) {
		this.dispatch(input, 'autocompleteUpdate', {});
	};

	static onSource(input, detail) {
		this.dispatch(input, 'autocompleteSource', detail);
	};

	static onBeforeQuery(input, detail) {
		this.dispatch(input, 'autocompleteBeforeQuery', detail);
	};

	static onSelect(input, detail) {

		this.renew(input);
		this.chosen[input.id] = input.value;

		// Le choix ne déplace pas le curseur : au clavier, il reste dans le champ, d'où Tab mène au suivant, avec le texte
		// choisi sélectionné comme au `focusin` pour que la saisie suivante le remplace. Sur un écran tactile, le choix
		// rend le curseur pour replier le clavier virtuel, qui couvrirait le formulaire où le champ retourne.
		if(this.isFullscreen()) {
			document.activeElement.blur();
		} else if(document.activeElement === input) {
			input.setSelectionRange(0, input.value.length);
		}

		// En plein écran, le champ attend sous body que l'historique referme la liste : remis à sa place
		// tout de suite, il atteint son formulaire, et ses écouteurs y retrouvent leurs parents.
		this.restore(input);

		switch(input.dataset.autocompleteSelect) {

			case 'submit' :
				this.internalRemove(input);
				input.dispatchEvent(new CustomEvent("submit"));
				break;

			case 'event' :
				this.dispatch(input, 'autocompleteSelect', detail);
				break;

		}

	};

	/*
	 * Une réponse ne vaut que pour la liste qui l'a demandée. Un choix, ou la liste fermée, en ouvrent une autre : la
	 * réponse d'une recherche partie avant eux rouvrirait la liste par-dessus, et reprendrait le curseur au champ où
	 * il est allé, elle est donc ignorée. La recherche que la saisie avait programmée ferait de même, et ne part pas.
	 */
	static renew(input) {
		this.round[input.id] = {};
		this.cancelQuery();
	}

	static cancelQuery() {

		if(this.queryTimeout !== null) {
			clearTimeout(this.queryTimeout);
			this.queryTimeout = null;
		}

	}

	static dispatch(input, eventName, detail) {

		detail.input = input;

		const event = new CustomEvent(eventName, {detail: detail});

		if(input.dataset.autocompleteDispatch) {
			qs(input.dataset.autocompleteDispatch, node => node.dispatchEvent(event));
		} else {
			input.dispatchEvent(event);
		}

	}

	static move(input) {

		if(input.classList.contains('autocomplete-open')) {
			return;
		}

		// Une seule liste ouverte à la fois : celle qu'on quitte sans choix, par Tab ou un clic dans un autre champ,
		// se ferme quand la suivante s'ouvre
		if(this.opened !== null && this.opened !== input) {
			this.remove(this.opened);
		}

		this.opened = input;

		input.dataset.scroll = window.scrollY;
		input.classList.add('autocomplete-open');

		const dropdown = this.getDropdown(input);

		if(this.isFullscreen()) {

			input.insertAdjacentHTML('beforebegin', '<div id="'+ input.id +'-placeholder" class="autocomplete-placeholder"></div>');

			document.body.insertAdjacentHTML('beforeend', '<div id="'+ input.id +'-wrapper" class="autocomplete-wrapper" style="z-index: '+ Lime.getZIndex() +'"></div>');

			const wrapper = qs('#'+ input.id +'-wrapper');
			wrapper.insertAdjacentElement('beforeend', input);
			wrapper.insertAdjacentElement('beforeend', dropdown);

			// L'enveloppe couvre tout l'écran : la croix en sort sans passer par le retour du navigateur
			wrapper.insertAdjacentHTML('beforeend', '<a class="autocomplete-close util-sheet-close">'+ Lime.Asset.icon('x-lg') +'</a>');
			wrapper.qs('.autocomplete-close').addEventListener('click', () => this.remove(input));

			Lime.History.pushLayer(dropdown, () => this.internalRemove(input), document.location.href, null);

			document.body.classList.add('autocomplete-fullscreen-open');

		} else {
			input.style.zIndex = Lime.getZIndex();
			dropdown.style.zIndex = Lime.getZIndex();
			this.watchClick(input);
		}

	};

	static source(input, values) {

		const dropdown = this.getDropdown(input);

		let html = '<ul class="autocomplete-list">';

		// La réponse peut poser la rangée parmi ses résultats (`type: 'head'`), sous l'intitulé de la section qu'elle règle
		const headPlaced = values.some(value => value.type === 'head');

		if(input.dataset.autocompleteHead && headPlaced === false) {
			html += this.getHead(input, false);
		}

		if(values.length === 0) {

			if(input.value === '') {

				// Une liste qui porte une rangée de tête se refait avec la rangée seule, qui reste réglable
				if(input.dataset.autocompleteHead === undefined) {
					return '';
				}

			} else {

				// La saisie part encodée dans le HTML de la liste ; par une fonction, pour qu'un `$&` tapé ne soit pas lu comme un motif de remplacement
				const labelEmpty = input.dataset.autocompleteEmpty.replace('{value}', () => input.value.encode());

				if(input.dataset.autocompleteTextual) {
					html += '<li class="autocomplete-list-empty">';
						html += '<a>'+ labelEmpty + '</a>';
					html += '</li>';
				} else {
					html += '<li class="autocomplete-not-selectable autocomplete-list-empty">' + labelEmpty + '</li>';
				}

			}

		} else {

			values.forEach((value, key) => {

				const type = value.type || 'value';

				if(type === 'title') {
					html += '<li class="autocomplete-not-selectable">';
						html += value['itemHtml'];
					html += '</li>';
				} else if(type === 'disabled') {
					html += '<li class="autocomplete-not-selectable disabled">';
						html += value['itemHtml'];
					html += '</li>';
				} else if(type === 'head') {
					if(input.dataset.autocompleteHead) {
						html += this.getHead(input, true);
					}
				} else if(type === 'link') {
					html += '<li class="autocomplete-link">';
						html += '<a href="'+ value['link'] +'" '+ (value['target'] !== undefined ? 'target="'+ value['target'] +'"' : '') +'>'+ value['itemHtml'] +'</a>';
					html += '</li>';
				} else {
					html += '<li data-n="'+ key +'" data-dropdown-keep class="'+ (value['class'] ?? '') +'">';
						html += value['itemHtml'];
					html += '</li>';
				}

			});

		}

		html += '</ul>';

		dropdown.innerHTML = html;

		dropdown.qs('ul.autocomplete-list', list => {

			// Avec data-autocomplete-width="group", la liste prend la largeur de l'input-group et s'aligne sur son bord
			// gauche ; sans groupe autour, elle garde celle du champ
			const frame = (input.dataset.autocompleteWidth === 'group') ? (input.closest('.input-group') ?? input) : input;

			const listBounds = list.getBoundingClientRect();
			const inputBounds = input.getBoundingClientRect();
			const frameBounds = frame.getBoundingClientRect();

			list.scroll(0, 0);
			list.style.width = frameBounds.width +'px';

			// Hauteur lue après la largeur, qui peut replier une ligne
			const listHeight = list.getBoundingClientRect().height;

			// À la souris, une liste qui sortirait du bas de la fenêtre s'ouvre au-dessus du champ quand elle tient sous le
			// haut de ce qui se voit : au bas d'une feuille, qui ne défile pas, ses dernières lignes ne s'atteindraient pas.
			// Au doigt, la liste est en plein écran.
			const above = (
				this.isFullscreen() === false &&
				inputBounds.bottom + 1 + listHeight > window.innerHeight &&
				inputBounds.top - 1 - listHeight >= this.getVisibleTop(input, dropdown)
			);

			const translateX = frameBounds.left - listBounds.left;
			const translateY = above ?
				inputBounds.top - 1 - listHeight - listBounds.top :
				inputBounds.bottom + 1 - listBounds.top;

			list.style.transform = 'translate('+ translateX +'px, '+ translateY +'px)';

		});

		dropdown.qsa('li', node => node.addEventListener('click', e => AutocompleteField.onClick(node, input, values, node)));
		dropdown.qsa('li', node => node.addEventListener('autocompleteEnter', e => AutocompleteField.onClick(node, input, values, node)));

		if(input.dataset.autocompleteHead) {

			dropdown.qs('li.autocomplete-head', head => {

				// Le focus reste dans le champ : la saisie et Échap continuent de le viser
				head.addEventListener('mousedown', e => e.preventDefault());

				// Un clic dans la rangée n'atteint pas l'écouteur du document qui ferme la liste. Ce dernier ne peut pas en
				// juger : la réponse qu'un bouton relance peut avoir refait la liste et détaché la cible avant lui.
				head.addEventListener('click', e => e.stopPropagation());

				head.qsa('button', button => button.addEventListener('click', () => this.selectHead(input, parseInt(button.dataset.autocompleteHeadN))));

			});

		}

	};

	/*
	 * La rangée de tête est rendue depuis le champ, qui garde la valeur choisie d'une réponse à l'autre.
	 * Des boutons et non des liens : un lien d'une ligne de liste en prend toute la largeur (form.css).
	 */
	static getHead(input, placed) {

		const head = JSON.parse(input.dataset.autocompleteHead);

		let html = '<li class="autocomplete-not-selectable autocomplete-head'+ (placed ? ' autocomplete-head-placed' : '') +'">';
			html += '<span>'+ head.label +'</span>';
			head.values.forEach(([value, label], n) => {
				const selected = (String(value) === input.dataset.autocompleteHeadSelected);
				html += '<button type="button" class="autocomplete-head-chip'+ (selected ? ' is-selected' : '') +'" data-autocomplete-head-n="'+ n +'">'+ label +'</button>';
			});
		html += '</li>';

		return html;

	};

	static selectHead(input, n) {

		input.dataset.autocompleteHeadSelected = String(JSON.parse(input.dataset.autocompleteHead).values[n][0]);

		this.query(input);

	};

	static onClick(node, input, values, selected) {

		let value;

		if(
			input.dataset.autocompleteTextual &&
			node.classList.contains('autocomplete-list-empty')
		) {

			value = {
				value: input.value,
				itemText: input.value,
				itemHtml: input.value
			};

		} else {

			if(selected.dataset.n === undefined) {
				return;
			}

			const position = parseInt(selected.dataset.n);
			value = values[position];

		}

		// On applique et appelle les callbacks
		this.apply(input, value);

	};

	static empty(target) {

		// La liste ouverte s'intercale entre le champ et sa croix. En plein écran, le champ attend sous body avec sa liste
		// et ne laisse devant la croix que son emplacement : il n'y a rien à vider tant qu'elle est ouverte.
		let input = target.previousElementSibling;

		while(input !== null && input.hasAttribute('data-autocomplete-field') === false) {
			input = input.previousElementSibling;
		}

		if(input === null || input.value === '') {
			return;
		}

		// Un champ à plusieurs choix n'a que son texte à vider : `apply()` y ajouterait un choix vide
		if(input.getAttribute('data-autocomplete-field').includes('[]')) {

			input.value = '';
			this.remove(input);

		} else {

			this.apply(input, {
				value: '',
				itemText: ''
			});

		}

	};

	static apply(input, value) {

		if(input.dataset.autocompleteItems) {

				let itemSelector = '#'+ input.dataset.autocompleteItems;

				const field = input.getAttribute('data-autocomplete-field');
				const multiple = (field.indexOf('[]') !== -1);

				if(multiple === false) {

					if(input.dataset.autocompleteTextual) {

						input.value = value.itemText;

					} else {

						const newInput = document.createElement('input');
						newInput.setAttribute('type', 'hidden');
						newInput.setAttribute('name', field);
						newInput.setAttribute('value', value.value);

						// La valeur d'avant peut encore être là, la liste rouverte sans retoucher le texte la gardant
						qs(itemSelector, item => {
							item.innerHTML = '';
							item.appendChild(newInput);
						});

						input.value = value.itemText;

					}

					this.onSelect(input, value);

				} else {

					if(qsa(itemSelector +' > [data-value="'+ value.value +'"]').length === 0) {

						let item = '<div class="autocomplete-item" data-value="'+ value.value +'">';
							item += '<input type="hidden" name="'+ field +'" value="'+ value.value +'"/>';
							item += value.itemHtml;
							item += '<div class="autocomplete-item-actions">';
								item += '<a onclick="AutocompleteField.upItem(this)" class="btn btn-only-icon btn-sm btn-outline-primary autocomplete-reorder-up">'+ Lime.Asset.icon('arrow-up') +'</a>';
								item += '<a onclick="AutocompleteField.downItem(this)" class="btn btn-only-icon btn-sm btn-outline-primary autocomplete-reorder-down">'+ Lime.Asset.icon('arrow-down') +'</a>';
								item += '<a onclick="AutocompleteField.removeItem(this)" class="btn btn-only-icon btn-sm btn-outline-primary">'+ Lime.Asset.icon('trash-fill') +'</a>';
							item += '</div>';
						item += '</div>';

						qs(itemSelector).insertAdjacentHTML('beforeend', item);

					}

					// `data-autocomplete-keep-query` garde le texte tapé, pour revenir sur les autres résultats de la même recherche
					if(!input.dataset.autocompleteKeepQuery) {
						input.value = '';
					}

					this.onUpdate(input);

				}

		} else {

			input.value = value.value;
			this.onSelect(input, value);

		}

		// On remet l'élément à sa place
		this.remove(input);

		// Le texte gardé se sélectionne, pour que la saisie suivante le remplace. Un choix à la souris a pris le curseur
		// au champ, la ligne de la liste n'annulant pas `mousedown` : il le reprend sans rouvrir la liste. Sur un écran
		// tactile, le curseur reste rendu, comme après un choix unique.
		if(input.dataset.autocompleteKeepQuery && this.isFullscreen() === false) {
			this.focus(input);
			input.setSelectionRange(0, input.value.length);
		}

	};

	static hover(input, direction, e) {

		// Sans liste, la flèche l'ouvre, comme le clic dans le champ qui a déjà le curseur
		if(this.hasDropdown(input) === false) {
			e.preventDefault();
			this.query(input);
			return;
		}

		// Seules les lignes choisissables comptent : les en-têtes et les liens n'ont pas de data-n,
		// et les compter dans les rangs faisait chercher un li[data-n] inexistant.
		const list = this.getDropdown(input).qsa('li[data-n]');
		const length = list.length;

		if(length === 0) {
			return;
		}

		e.preventDefault();

		let currentPosition = null;

		list.forEach((entry, position) => {

			if(entry.classList.contains('selected')) {

				entry.classList.remove('selected');

				currentPosition = position;

			}

		});

		let newPosition;

		if(direction === 'up') {

			if(currentPosition === null || currentPosition === 0) {
				newPosition = length - 1;
			} else {
				newPosition = currentPosition - 1;
			}

		} else {

			if(currentPosition === null || currentPosition === length - 1) {
				newPosition = 0;
			} else {
				newPosition = currentPosition + 1;
			}

		}

		list[newPosition].classList.add('selected');

	};

	static removeItem(item) {

		const wrapper = item.firstParent('.autocomplete-items');
		item.firstParent('.autocomplete-item').remove();

		const input = qs('[data-autocomplete-items="'+ wrapper.id +'"]');

		if(input !== null) {
			this.onUpdate(input);
		}

	}

	static upItem(target) {

		const item = target.firstParent('.autocomplete-item');
		item.parentElement.insertBefore(item, item.previousSibling);

	}

	/*
	 * Le haut de ce qui se voit au-dessus du champ. La liste, posée en absolu dans le conteneur du champ
	 * (`getDropdown()`), n'est rognée que par les ancêtres qui défilent à partir de son bloc conteneur : un ancêtre
	 * plus proche ne la coupe pas, comme le corps d'une feuille (`util-sheet-body`) sous `util-sheet-panel`. La tête d'un
	 * panneau la couvre. Même calcul que le haut de `UtilOmnibox.getVisibleBounds()` (main/main/static/js/omnibox.js),
	 * que le cadriciel n'appelle pas, à partir du bloc conteneur.
	 */
	static getVisibleTop(input, dropdown) {

		let top = 0;

		for(let node = dropdown.offsetParent; node !== null && node !== document.body; node = node.parentElement) {

			const style = window.getComputedStyle(node);

			if(style.overflowY !== 'visible') {
				top = Math.max(top, node.getBoundingClientRect().top + node.clientTop);
			}

			if(style.position === 'fixed') {
				break;
			}

		}

		const panel = input.closest('.panel');

		if(panel !== null) {
			top = Math.max(top, input.closest('.panel > :not(.panel-backdrop)').getBoundingClientRect().top);
			panel.qs('.panel-header', header => top = Math.max(top, header.getBoundingClientRect().bottom));
		}

		return top;

	}

	static downItem(target) {

		const item = target.firstParent('.autocomplete-item');
		item.parentElement.insertBefore(item.nextSibling, item);

	}

	static remove(input) {

		const dropdown = this.getDropdown(input);

		if(dropdown !== null) {

			if(this.isFullscreen()) {
				Lime.History.popLayer(dropdown);
			} else {
				this.internalRemove(input);
			}

		}

	};

	static restore(input) {

		if(this.isFullscreen()) {
			qs('#'+ input.id +'-placeholder', placeholder => placeholder.insertAdjacentElement('afterend', input));
		}

	}

	static internalRemove(input) {

		// L'écoute se retire même sans liste : un champ rendu de nouveau sous le même id n'en poserait pas d'autre
		if(this.isFullscreen() === false) {
			document.removeEventListener('click', this.clickListener[input.id], {once: true})
			delete this.clickListener[input.id];
		}

		const dropdown = this.getDropdown(input);

		if(dropdown === null) {
			return;
		}

		input.classList.remove('autocomplete-open');

		this.renew(input);

		if(this.opened === input) {
			this.opened = null;
		}

		if(this.isFullscreen()) {

			this.restore(input);

			qs('#'+ input.id +'-placeholder', placeholder => placeholder.remove());

			qs('#'+ input.id +'-wrapper', wrapper => wrapper.remove());

			document.body.classList.remove('autocomplete-fullscreen-open');

			setTimeout(() => {
				window.scrollTo(0, input.dataset.scroll);
				input.dataset.scroll = null;
			}, 0);

		}

		dropdown.remove();

		return true;

	}

	static isFullscreen() {
		return document.body.matches('[data-touch="yes"]');
	};

};

class PasswordField {

	static toggleVisibility(target) {

		const input = target.previousSibling;

		if(target.dataset.visible === '0') {

			input.type = 'text';
			target.dataset.visible = '1';

		} else {

			input.type = 'password';
			target.dataset.visible = '0';

		}

	}

}

/*
 * Une rubrique de FormUi::cards() ou de layout() qui se replie (`data-form-fold`). Sa tête l'ouvre et la ferme.
 * Son résumé, écrit à l'affichage d'après les valeurs reçues, ne dit plus vrai dès qu'un de ses champs change : il
 * s'efface alors, et la rubrique refermée ne montre plus que son titre. Un envoi refusé ouvre les rubriques fermées
 * qui portent une erreur, et un champ que le navigateur refuse à l'envoi ouvre la sienne avant qu'il le cherche,
 * sans quoi l'envoi s'arrêterait sans rien montrer. Les délégués sont posés sur `document` : ils valent pour un
 * formulaire ouvert en ajax, sans rien à initialiser au réveil.
 */
document.delegateEventListener('click', '[data-form-fold] > .util-title > .util-fold-head', function(e) {

	e.preventDefault();

	this.closest('[data-form-fold]').classList.toggle('util-fold-open');

});

document.delegateEventListener('input', '[data-form-fold]', function() {
	this.qs(':scope > .util-fold-summary', summary => summary.remove());
});

document.delegateEventListener('change', '[data-form-fold]', function() {
	this.qs(':scope > .util-fold-summary', summary => summary.remove());
});

document.addEventListener('ajaxAfterFetch', e => {

	if(e.detail.failed === false) {
		return;
	}

	// La section en faute se reconnaît une par une, sans :has(), que Firefox 115 ESR refuse
	e.detail.trigger?.closest('form')?.qsa('[data-form-fold]:not(.util-fold-open)', section => {
		if(section.qs('.form-error-wrapper') !== null) {
			section.classList.add('util-fold-open');
		}
	});

});

// L'événement ne remonte pas, d'où l'écoute en capture.
document.addEventListener('invalid', e => {
	e.target.closest?.('[data-form-fold]:not(.util-fold-open)')?.classList.add('util-fold-open');
}, true);

// Un refus de champ juge la valeur envoyée : dès qu'elle change, il n'a plus d'objet et tombe avec son message, au
// lieu de rester affiché sur une saisie corrigée jusqu'au prochain envoi.
document.addEventListener('input', e => {

	const wrapper = e.target.closest?.('.form-error-wrapper');

	if(wrapper) {

		Lime.Alert.hideErrors(wrapper);

		// Le liseré du bouton d'envoi (`.form-error [type="submit"]`, form.css) tombe avec le dernier champ en faute
		const form = wrapper.closest('.form-error');

		if(form !== null && form.querySelector('.form-error-wrapper') === null) {
			form.classList.remove('form-error');
		}

	}

});
