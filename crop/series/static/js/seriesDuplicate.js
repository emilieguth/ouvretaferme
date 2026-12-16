/*
 * Le formulaire de duplication des séries (SeriesUi::duplicate()). Chaque copie est une rangée par série, ses frises
 * décalées du nombre de semaines de son champ : la frise glisse d'autant de colonnes de l'axe, et ses numéros de
 * semaine se récrivent pour la copie, dans l'année de la saison choisie.
 *
 * Chaque copie (.series-duplicate-copy) porte une rangée par série. Une série seule prend plusieurs copies, numérotées
 * sans trou : une copie retirée renumérote celles qui la suivent. Plusieurs séries se copient une fois, sans décalage.
 * La synthèse au-dessus du bouton suit le nombre de copies et la saison.
 *
 * Il sert aussi Dupliquer l'itinéraire (\sequence\SequenceUi::duplicate()) : sans champ de saison, la saison est celle de
 * la frise, et chaque rangée nomme ses champs (data-field-name, data-field-interval, data-field-wrapper).
 */
class SeriesDuplicate {

	static start(form) {

		// La place que demande le nom d'un mois tel que l'axe l'écrit à cette largeur, lue avant que la fenêtre ne le
		// réduise ; le premier mois de chaque trimestre garde son initiale quand les autres s'effacent
		const months = Object.keys(JSON.parse(form.dataset.window).months).sort();

		form.dataset.monthLabel = Math.max(0, ...Array.from(form.qsa('.series-duplicate-axis .series-season-month > span')).map(span => span.getBoundingClientRect().width));
		// L'année écrit son texte à même sa case, qui couvre toutes ses semaines : seul un Range en donne la largeur
		form.dataset.yearLabel = Math.max(0, ...Array.from(form.qsa('.series-duplicate-axis .series-season-year')).map(node => {
			const range = document.createRange();
			range.selectNodeContents(node);
			return range.getBoundingClientRect().width;
		}));

		form.qsa('.series-duplicate-axis .series-season-month', (node, index) => {
			if((parseInt(months[index]?.substring(5, 7)) - 1) % 3 === 0) {
				node.dataset.seriesDuplicateQuarter = '';
			}
		});

		this.render(form);

	}

	// Un nom prend la hauteur de ce qu'il porte par field-sizing (series.css), que Firefox ignore
	static sizeNames(form) {

		if(CSS.supports('field-sizing', 'content')) {
			return;
		}

		const names = Array.from(form.qsa('textarea[data-series-duplicate-field="name"]'));

		names.forEach(name => name.style.height = 'auto');

		const heights = names.map(name => name.scrollHeight + name.offsetHeight - name.clientHeight);

		names.forEach((name, position) => name.style.height = heights[position] +'px');

	}

	static clamp(form, value) {
		const interval = JSON.parse(form.dataset.interval);
		return Math.max(interval.min, Math.min(interval.max, value));
	}

	static season(form) {
		const field = form.qs('[data-series-duplicate-season]');
		return parseInt(field === null ? form.dataset.season : field.value);
	}

	static field(node) {
		return node.qs('[data-series-duplicate-field="interval"]');
	}

	// L'événement efface le refus de l'ancienne valeur (form.js)
	static write(input, value) {

		if(input.value === String(value)) {
			return;
		}

		input.value = value;
		input.dispatchEvent(new Event('input', {bubbles: true}));

	}

	static setShift(input, value) {

		const form = input.firstParent('form');

		this.write(input, this.clamp(form, value));
		this.render(form);

	}

	// Une copie de plus, sur le modèle de la dernière : chaque décalage avance du pas de la première copie, deux
	// semaines si elle n'est pas décalée
	static add(form) {

		const copies = form.qsa('.series-duplicate-copy');

		if(copies.length >= parseInt(form.dataset.copies)) {
			return;
		}

		const last = copies[copies.length - 1];
		const copy = last.cloneNode(true);

		copy.qsa('[data-series-duplicate-field="name"]', input => delete input.dataset.edited);
		copy.qsa('.form-error-wrapper', node => node.classList.remove('form-error-wrapper'));
		copy.qsa('.form-error-message', node => node.remove());

		const first = copies[0];

		copy.qsa('.series-duplicate-row', (row, position) => {
			const step = parseInt(this.field(first.qsa('.series-duplicate-row')[position]).value) || 2;
			this.field(row).value = this.clamp(form, parseInt(this.field(row).value) + step);
		});

		last.after(copy);

		this.renumber(form);
		this.render(form);

	}

	static remove(button) {

		const form = button.firstParent('form');

		if(form.qsa('.series-duplicate-copy').length === 1) {
			return;
		}

		button.firstParent('.series-duplicate-copy').remove();

		this.renumber(form);
		this.render(form);

	}

	// Les copies se numérotent de 0 sans trou, dans l'ordre de l'écran ; un nom qu'on n'a pas changé suit son numéro
	static renumber(form) {

		form.qsa('.series-duplicate-copy', (copy, index) => {

			copy.dataset.copy = index;
			copy.qsa('[data-series-duplicate-rank]', node => node.textContent = String(index + 1));

			copy.qsa('.series-duplicate-series', row => {

				row.qs('.series-duplicate-shift').dataset.wrapper = row.dataset.fieldWrapper +'-'+ index;
				row.qs('.series-duplicate-name').dataset.wrapper = row.dataset.fieldWrapper +'-'+ index +'-name';
				this.field(row).name = row.dataset.fieldInterval +'['+ index +']';
				row.qs('[data-series-duplicate-field="name"]').name = row.dataset.fieldName +'['+ index +']';

			});

		});

		this.rename(form);

	}

	// Un nom qu'on n'a pas changé suit le numéro de sa copie. Une série ou un itinéraire garde son nom sur chaque copie,
	// un @copy qu'il porte prenant le rang de la copie (SeriesUi::getDuplicateName(), SequenceUi::getDuplicateName()).
	static rename(form) {

		form.qsa('.series-duplicate-copy', (copy, index) => {

			copy.qsa('.series-duplicate-series', row => {

				const name = row.qs('[data-series-duplicate-field="name"]');

				if(name.dataset.edited !== undefined) {
					return;
				}

				this.write(name, row.dataset.name.replaceAll('@copy', String(index + 1)));

				// edit() vient de le prendre pour un nom tapé
				delete name.dataset.edited;

			});

		});

	}

	// Un nom tapé ne suit plus son numéro ; vidé, il le suit de nouveau. Collé, il reste d'une seule ligne.
	static edit(name) {

		if(/[\r\n]/.test(name.value)) {
			name.value = name.value.replace(/\s*[\r\n]+\s*/g, ' ');
		}

		this.sizeNames(name.firstParent('form'));

		if(name.value.trim() === '') {
			delete name.dataset.edited;
		} else {
			name.dataset.edited = '1';
		}

	}

	// ---- Le rendu ------------------------------------------------------------------------------------------

	static render(form) {

		const weeks = parseInt(form.dataset.weeks);
		const axis = JSON.parse(form.dataset.window);
		const season = this.season(form);
		const interval = JSON.parse(form.dataset.interval);
		const copies = form.qsa('.series-duplicate-copy');
		const texts = JSON.parse(form.dataset.texts);
		const off = Array.from(form.qsa('[data-series-duplicate-action]')).filter(input => input.checked === false).map(input => input.dataset.seriesDuplicateAction);
		let otherSeason = false;
		let from = axis.from;
		let to = axis.to;

		// L'original reste à ses semaines ; la copie glisse de ses années, comptées comme la duplication les compte
		// (SeriesLib::duplicateCollection()) depuis la première étape de la série, puis de son décalage
		form.qsa('.series-duplicate-series', row => {

			const shift = parseInt(this.field(row).value) || 0;
			const years = season - parseInt(row.dataset.season);
			const still = (years === 0 && shift === 0);
			const week = row.qs('[data-series-duplicate-week]')?.dataset.seriesDuplicateWeek ?? row.dataset.season +'-W26';
			const move = this.yearWeeks(week, years) + shift;

			otherSeason ||= (years !== 0);

			row.qsa('[data-series-duplicate-moved]', node => node.classList.toggle('hide', (node.dataset.seriesDuplicateMoved === '1') === still));

			if(axis.first !== null) {
				from = Math.min(from, this.monthStart(axis.months, axis.first + move));
				to = Math.max(to, this.monthEnd(axis.months, axis.last + move, weeks));
			}

			row.qsa('[data-series-duplicate-move]', node => {
				node.style.setProperty('--shift', move);
				node.style.setProperty('--weeks', weeks);
			});

			row.qsa('.series-duplicate-gap', gap => {
				const start = parseInt(gap.dataset.start) + Math.min(0, move);
				gap.style.left = ((start + 0.5) / weeks * 100) +'%';
				gap.style.width = (Math.abs(move) / weeks * 100) +'%';
				gap.classList.toggle('hide', move === 0);
			});

			row.qsa('[data-series-duplicate-week]', node => node.textContent = this.weekLabel(texts, node.dataset.seriesDuplicateWeek, shift, years, season));

			row.qsa('[data-series-duplicate-task]', task => task.classList.toggle('hide', off.includes(task.dataset.seriesDuplicateTask)));

			row.dataset.years = years;

		});

		// L'écart à l'original ne s'écrit sous le compteur que d'une saison à l'autre, le compteur le dit déjà dans la même
		// saison
		form.qsa('.series-duplicate-series', row => row.qs('[data-series-duplicate-distance]', node => {
			const years = parseInt(row.dataset.years);
			node.textContent = (years === 0) ? '' : this.distanceLabel(texts, years, parseInt(this.field(row).value) || 0);
			node.classList.toggle('hide', years === 0);
		}));

		// Le moins et le plus s'arrêtent aux bornes, où l'écran invite à changer de saison
		form.qsa('.series-duplicate-shift-cell .input-group-count', group => {

			const value = parseInt(this.field(group).value) || 0;

			group.qs('[data-series-duplicate-step="-1"]').disabled = (value <= interval.min);
			group.qs('[data-series-duplicate-step="1"]').disabled = (value >= interval.max);

			group.parentElement.qs('.series-duplicate-limit')?.classList.toggle('hide', value < interval.max && value > interval.min);

		});

		form.qsa('[data-series-duplicate-remove]', button => button.classList.toggle('hide', copies.length === 1));
		form.qsa('[data-series-duplicate-add]', button => button.classList.toggle('hide', copies.length >= parseInt(form.dataset.copies)));

		// Après les croix, dont la venue resserre la colonne du nom au téléphone
		this.sizeNames(form);

		this.renderWindow(form, Math.max(0, from), Math.min(weeks - 1, to));

		form.qs('.series-duplicate-season')?.classList.toggle('hide', otherSeason === false);

		form.qs('[data-series-duplicate-summary]', node => node.textContent = ((copies.length === 1) ? texts.summary : texts.summaryCopies.replace('{value}', copies.length)).replace('{season}', season));

	}

	// L'écart entre l'original et la copie, years saisons et shift semaines plus loin
	static distanceLabel(texts, years, shift) {

		const yearsText = (Math.abs(years) === 1) ? texts.year : texts.years.replace('{value}', Math.abs(years));
		const weeksText = (Math.abs(shift) === 1) ? texts.weekOne : texts.weeks.replace('{value}', Math.abs(shift));

		let text;

		if(shift === 0) {
			text = (years > 0) ? texts.after : texts.before;
		} else if(years > 0) {
			text = (shift > 0) ? texts.afterPlus : texts.afterMinus;
		} else {
			text = (shift < 0) ? texts.beforeMinus : texts.beforePlus;
		}

		return text.replace('{years}', yearsText).replace('{weeks}', weeksText);

	}

	// L'axe ne montre que les semaines from à to, des mois entiers ; l'année d'un mois coupé à gauche reste lisible
	static renderWindow(form, from, to) {

		const weeks = parseInt(form.dataset.weeks);
		const months = JSON.parse(form.dataset.window).months;
		const width = form.qs('.series-duplicate-axis .series-duplicate-window').getBoundingClientRect().width;

		// Un mois qui n'a plus la place de son nom passe à l'initiale, et l'axe perd ses semaines
		form.classList.toggle('series-duplicate-dense', width * 52 / 12 / (to - from + 1) < parseFloat(form.dataset.monthLabel) * 1.2);

		form.style.setProperty('--series-duplicate-from', from);
		form.style.setProperty('--series-duplicate-visible', to - from + 1);

		const ranks = Object.entries(months).map(([month, rank]) => [month.substring(0, 4), rank]);
		const years = Array.from(form.qsa('.series-duplicate-axis .series-season-year')).map(node => {

			const year = node.textContent.trim();
			const start = Math.min(...ranks.filter(([y]) => y === year).map(([, rank]) => rank));
			const after = ranks.filter(([y]) => y > year).map(([, rank]) => rank);
			const stop = (after.length > 0) ? Math.min(...after) : weeks;

			return {node, start, stop, shown: (Math.min(stop, to + 1) - Math.max(start, from)) * width / (to - from + 1)};

		});

		// Une année ne s'écrit que si la part de la fenêtre qui lui revient tient son texte, sinon il tomberait sur la
		// suivante ou serait coupé au bord ; la plus large reste quand aucune ne le tient
		const widest = years.reduce((best, year) => (year.shown > best.shown) ? year : best, years[0]);

		years.forEach(({node, start, stop, shown}) => {
			node.classList.toggle('series-duplicate-year-mute', shown < parseFloat(form.dataset.yearLabel) && node !== widest.node);
			node.style.paddingLeft = (Math.max(0, Math.min(from, stop) - start) / (stop - start) * 100) +'%';
		});

	}

	// Le rang de la première semaine du mois de la semaine rank
	static monthStart(months, rank) {
		return Math.max(0, ...Object.values(months).filter(start => start <= rank));
	}

	// Le rang de la dernière semaine du mois de la semaine rank
	static monthEnd(months, rank, weeks) {
		const next = Object.values(months).filter(start => start > rank);
		return (next.length > 0) ? Math.min(...next) - 1 : weeks - 1;
	}

	// Le lundi d'une semaine AAAA-Wnn
	static monday(week) {

		const [year, rank] = week.split('-W').map(value => parseInt(value));
		const date = new Date(Date.UTC(year, 0, 4));

		date.setUTCDate(date.getUTCDate() - ((date.getUTCDay() + 6) % 7) + (rank - 1) * 7);

		return date;

	}

	// Le jour où la duplication porte le lundi d'une semaine, years années et shift semaines plus loin. strtotime('AAAA-Wnn
	// +N YEAR') ne garde pas la date : il part du 1er janvier de l'année de la semaine, avance de N années, puis remet
	// les jours que le lundi comptait depuis ce 1er janvier (SeriesLib::duplicateCollection())
	static moved(week, years, shift) {

		const year = parseInt(week);
		const days = Math.round((this.monday(week) - Date.UTC(year, 0, 1)) / 86400000);

		return new Date(Date.UTC(year + years, 0, 1 + days + shift * 7));

	}

	// Les semaines dont glisse une étape de la semaine week portée de years années
	static yearWeeks(week, years) {

		const date = this.moved(week, years, 0);

		date.setUTCDate(date.getUTCDate() - ((date.getUTCDay() + 6) % 7));

		return Math.round((date - this.monday(week)) / 604800000);

	}

	// La semaine d'une étape de la copie, comptée comme la duplication la compte
	static weekLabel(texts, week, shift, years, season) {

		const date = this.moved(week, years, shift);

		const thursday = new Date(date);
		thursday.setUTCDate(thursday.getUTCDate() - ((thursday.getUTCDay() + 6) % 7) + 3);

		const year = thursday.getUTCFullYear();
		const number = 1 + Math.round((date - this.monday(year +'-W1')) / 604800000 - ((date.getUTCDay() + 6) % 7) / 7);

		// Un itinéraire nomme ses années n-1 et n+1 (texts.yearLabels, de l'écart à la saison)
		if(year === season) {
			return texts.week.replace('{value}', number);
		} else {
			return texts.weekYear.replace('{week}', number).replace('{year}', texts.yearLabels?.[year - season] ?? year);
		}

	}

}

document.delegateEventListener('click', '#series-duplicate [data-series-duplicate-step]', function() {
	const input = SeriesDuplicate.field(this.parentElement);
	SeriesDuplicate.setShift(input, (parseInt(input.value) || 0) + parseInt(this.dataset.seriesDuplicateStep));
});

document.delegateEventListener('change', '#series-duplicate [data-series-duplicate-field="interval"]', function() {
	SeriesDuplicate.setShift(this, parseInt(this.value) || 0);
});

// Entrée dans un décalage le valide, sans envoyer le formulaire
document.delegateEventListener('keydown', '#series-duplicate [data-series-duplicate-field="interval"]', function(e) {
	if(e.key === 'Enter') {
		e.preventDefault();
		SeriesDuplicate.setShift(this, parseInt(this.value) || 0);
	}
});

document.delegateEventListener('click', '#series-duplicate [data-series-duplicate-add]', function() {
	SeriesDuplicate.add(this.firstParent('form'));
});

document.delegateEventListener('click', '#series-duplicate [data-series-duplicate-remove]', function() {
	SeriesDuplicate.remove(this);
});

document.delegateEventListener('change', '#series-duplicate :is([data-series-duplicate-season], [data-series-duplicate-action])', function() {
	SeriesDuplicate.render(this.firstParent('form'));
});

// « Tout cocher » et « Tout décocher » changent les cases sans événement (CheckboxField.check()) : les pastilles des
// frises se relisent après leur onclick, d'où l'écoute à la remontée et non à la capture
document.delegateEventListener('click', '#series-duplicate .field-radio-group-action a', function() {
	SeriesDuplicate.render(this.firstParent('form'));
}, {capture: false});

document.delegateEventListener('input', '#series-duplicate textarea[data-series-duplicate-field="name"]', function() {
	SeriesDuplicate.edit(this);
});

// Entrée dans un nom le garde, sans envoyer le formulaire
document.delegateEventListener('keydown', '#series-duplicate textarea[data-series-duplicate-field="name"]', function(e) {
	if(e.key === 'Enter') {
		e.preventDefault();
	}
});

// Un décalage refusé se dit sous sa rangée, que l'envoi depuis le pied a pu laisser hors de la vue. Son data-wrapper est en
// display: contents (series.css) : sans boîte, Lime.Alert.revealError() ne peut pas l'y ramener.
document.addEventListener('ajaxAfterFetch', e => {

	if(e.detail.failed === false) {
		return;
	}

	const wrapper = e.detail.trigger?.closest('#series-duplicate')?.querySelector('.form-error-wrapper');

	if(wrapper?.matches('.series-duplicate-shift')) {
		wrapper.qs('.series-duplicate-refusal').scrollIntoView({block: 'center'});
	}

});
