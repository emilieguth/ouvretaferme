/*
 * Le pavé de l'écran Récoltes (`HarvestKeypadUi`), une feuille pour la page. Le « + » touché y pose son nom, son jour,
 * la vignette de sa ligne, ses unités et ce que sa route reçoit (`post-*`), puis OK poste le formulaire vers cette route,
 * dont la réponse referme la feuille. Le bouton de l'unité passe à l'unité suivante du « + », la touche sous lui ajoute
 * une personne au temps, et la saisie détaillée, chargée à l'ouverture, porte sous les cases le temps de chaque personne
 * puis, dans un pli, ce que le pavé ne saisit pas (`HarvestEntryUi::getKeypadDetail()`). La croix, le voile et Échap la
 * referment sans rien poster. Une quantité ou des minutes du jour l'ouvrent de même en remplacement
 * (`HarvestKeypadUi::getReplaceOpener()`, décidé le 2026-12-08).
 */
document.addEventListener('keydown', e => {

	if(e.key === 'Escape' && PlanningHarvestKeypad.isOpen()) {
		PlanningHarvestKeypad.close();
	} else if(e.key === 'Escape' && qs('#planning-harvest-search') !== null) {
		PlanningHarvestSearch.close();
	}

});

// Le couple choisi dans la saisie détaillée écrit dans l'unité de son intervention : le bouton de l'unité la prend
document.delegateEventListener('change', '#planning-harvest-keypad [data-planning-harvest-units] select', function() {

	PlanningHarvestKeypad.couple(this.closest('[data-planning-harvest-units]'));

});

// Le choix de la recherche de « Nouvelle récolte » redemande l'ouvreur sur lui (`HarvestKeypadUi::getSearch()`)
document.delegateEventListener('autocompleteSelect', '#planning-harvest-search-field', function(e) {

	PlanningHarvestSearch.select(String(e.detail.value ?? ''));

});

// Les minutes de la case Temps suivent dans la saisie détaillée, et la case les lit en heures. Des chiffres
// tapés font oublier la case vidée par Annuler (`forgetCleared()`), et allument Annuler.
document.delegateEventListener('input', '#planning-harvest-keypad [data-keypad-time]', function() {

	if(this.value !== '') {
		PlanningHarvestKeypad.forgetCleared(this);
	}

	PlanningHarvestKeypad.readHours();
	PlanningHarvestKeypad.writeTime();
	PlanningHarvestKeypad.toggleUndo(this);
	PlanningHarvestKeypad.batch();

});

// Le temps d'une personne de la saisie détaillée se lit en heures comme Mon temps, et part dans son champ caché
document.delegateEventListener('input', '#planning-harvest-keypad [data-keypad-person-time]', function() {

	if(this.value !== '') {
		PlanningHarvestKeypad.forgetCleared(this);
	}

	PlanningHarvestKeypad.readHours(this);
	PlanningHarvestKeypad.writePerson(this);
	PlanningHarvestKeypad.toggleUndo(this);

});

// Les parts de « Récolter » sur une sélection suivent la quantité du pavé et le poids d'une caisse
document.delegateEventListener('input', '#planning-harvest-keypad :is([data-keypad-number], [data-keypad-crate-weight])', function() {

	PlanningHarvestKeypad.batch();
	PlanningHarvestKeypad.toggleOk();

});

// Le bouton de l'unité dit le poids d'une caisse qu'on tape
document.delegateEventListener('input', '#planning-harvest-keypad [data-keypad-crate-weight]', function() {

	PlanningHarvestKeypad.crate();

});

// Une espèce réduite à ses séries en garde une au moins : la dernière cochée ne se décoche pas (retour 87)
document.delegateEventListener('change', '#planning-harvest-keypad [data-keypad-cultivations] input[type="checkbox"]', function() {

	if(this.closest('[data-keypad-cultivations]').qs('input[type="checkbox"]:checked') === null) {
		this.checked = true;
	}

});

// Une personne choisie dans la liste de la touche, que `PlanningHarvestTime.add()` vient de montrer : planning.js, chargé
// avant ce fichier, pose son délégué le premier. La liste ouverte est sous `body`, d'où le délégué part de l'entrée.
document.delegateEventListener('click', '[data-dropdown-id="planning-harvest-keypad-team-list"] [data-planning-harvest-add]', function() {

	PlanningHarvestKeypad.team();

});

// Le jour choisi sous la tête du pavé ouvert sans jour imposé (`HarvestKeypadUi::getPick()`)
document.delegateEventListener('click', '#planning-harvest-keypad [data-keypad-pick-day]', function() {

	PlanningHarvestKeypad.pickDay(this);

});

// Le nom d'une espèce vendue du bloc du bas est un lien sans adresse, comme le « + » : Entrée et Espace l'ouvrent
document.delegateEventListener('keydown', '#planning-harvest-sold [data-keypad-opener]', function(e) {

	if(e.key === 'Enter' || e.key === ' ') {
		e.preventDefault();
		this.click();
	}

});

class PlanningHarvestKeypad extends MainKeypad {

	static sheet = null;
	static opener = null;
	static units = [];

	// Les minutes de la personne connectée que Mon temps reçoit en remplacement : inchangées, elles ne se postent pas
	static timePrefill = null;

	// Ouvert par les minutes d'un jour : Mon temps prend le focus à la réponse du remplacement (`load()`)
	static openedOnTime = false;

	// Pour chaque case du temps, Mon temps ou celle d'une personne, sa valeur avant chaque durée toute faite ajoutée, et
	// si elle était vidée par Annuler (`markCleared()`), que la touche Annuler rend une à une (`undoTime()`)
	static timeAdded = new Map();

	static init(sheet) {

		this.listen(sheet);
		this.listenSheet(sheet);

		this.touch(sheet);

	}

	// Au doigt, le pavé remplace le clavier du système, dans ses cases et dans celles de la saisie détaillée
	static touch(node) {

		if(document.body.dataset.touch === 'yes') {
			node.qsa('.util-keypad-fields input:not([type="hidden"])', input => {
				input.inputMode = 'none';
				input.readOnly = true;
			});
		}

	}

	static getCurrent() {
		return (this.sheet !== null && this.sheet.isConnected && this.sheet.hidden === false) ? this.sheet.qs('.util-keypad') : null;
	}

	static open(opener) {

		const sheet = qs('#planning-harvest-keypad');

		if(sheet === null) {
			return;
		}

		this.sheet = sheet;
		this.opener = opener;
		this.keyboard = false;
		this.forgetDetail();

		const form = sheet.qs('form');

		sheet.qs('[data-keypad-name]').textContent = opener.dataset.keypadName;
		sheet.qs('[data-keypad-series]').innerHTML = opener.dataset.keypadSeries;

		// Ouvert sans jour imposé, le pavé choisit la semaine et le jour sous sa tête (retour 31)
		const pick = sheet.qs('[data-keypad-pick]');

		if(opener.dataset.keypadPick !== undefined) {
			sheet.qs('[data-keypad-day]').textContent = '';
			pick.renderInner(opener.dataset.keypadPick);
			pick.hidden = false;
		} else {
			sheet.qs('[data-keypad-day]').textContent = opener.dataset.keypadDay;
			pick.innerHTML = '';
			pick.hidden = true;
		}

		// Une espèce et les séries de son détail prennent la vignette de son rang, une série de la saisie par série celle
		// de l'intertitre de son espèce, le premier rang au-dessus qui en porte une. Une espèce vendue du bloc du bas
		// porte la sienne dans sa ligne.
		let group = opener.closest('.util-table-row') ?? opener.closest('.planning-harvest-sold .util-row');

		while(group !== null && group.qs('[data-keypad-vignette-source]') === null) {
			group = group.previousElementSibling;
		}

		const vignette = group?.qs('[data-keypad-vignette-source]');

		if(opener.dataset.keypadVignette !== undefined) {
			sheet.qs('[data-keypad-vignette]').innerHTML = opener.dataset.keypadVignette;
		} else {
			sheet.qs('[data-keypad-vignette]').innerHTML = (vignette === null || vignette === undefined) ? '' : vignette.innerHTML;
		}

		form.dataset.ajaxForm = opener.dataset.keypadUrl;

		const posted = form.qs('.planning-harvest-keypad-posted');
		posted.innerHTML = '';

		opener.post().forEach((value, name) => {
			const input = document.createElement('input');
			input.type = 'hidden';
			input.name = name;
			input.value = value;
			posted.append(input);
		});

		// Le détail ouvert le reste après la réponse
		const detail = PlanningHarvestPlant.getOpenDetail();

		if(detail !== null) {
			const input = document.createElement('input');
			input.type = 'hidden';
			input.name = 'detail';
			input.value = detail;
			posted.append(input);
		}

		// La saisie détaillée de l'ouverture d'avant part, et son pli se referme à chaque ouverture
		this.closeTeam();
		delete form.dataset.keypadMoreOpen;
		form.qs('[data-keypad-detail]').innerHTML = '';

		const replace = this.isReplace();

		this.units = Object.entries(JSON.parse(opener.dataset.keypadUnits));

		// Les caisses suivent les kilos, choisies d'emblée quand l'espèce a le poids d'une caisse, comme au tiroir
		const kg = this.units.findIndex(([unit]) => unit === 'kg');
		const crate = (opener.dataset.keypadCrate !== undefined && kg !== -1);

		if(crate) {
			this.units.splice(kg + 1, 0, ['crate', opener.dataset.keypadCrate]);
		}

		form.qs('[data-keypad-crate-weight]').value = opener.dataset.keypadCrateWeight ?? '';

		// Un remplacement s'ouvre sur les kilos, que Récolté porte : les caisses ne viennent que par le bouton de l'unité
		this.setUnit((crate && opener.dataset.keypadCrateWeight !== '' && replace === false) ? kg + 1 : 0);

		// Une seule unité : le bouton de l'unité n'a rien à parcourir
		sheet.qs('[data-keypad-unit]').disabled = (this.units.length < 2);

		form.qsa('.form-error-message', node => node.remove());

		// La case Temps, que seul le « + » d'une structure qui suit le temps demande : sans elle, rien ne se poste
		const time = opener.dataset.keypadTime !== undefined;
		const timeField = form.qs('[data-keypad-time]');
		timeField.value = '';
		this.forgetCleared(timeField);
		timeField.name = 'time';
		timeField.disabled = (time === false);
		form.qs('[data-keypad-time-field]').dataset.wrapper = 'time';
		form.qs('[data-keypad-time-field]').toggleAttribute('data-keypad-time-asked', time);
		this.showTime(time);
		this.timeAdded = new Map();
		sheet.qs('[data-keypad-time-steps] [data-keypad-time-undo]').disabled = true;
		this.readHours();

		// Un remplacement écrit la quantité du jour (`harvestDay`), préremplie de celle de la case, 0 compris
		const field = form.qs('[data-keypad-number]');
		field.name = replace ? 'harvestDay' : 'harvestMore';
		field.value = replace ? opener.dataset.keypadReplace : '';
		form.qs('[data-keypad-quantity]').dataset.wrapper = field.name;
		this.forgetText();

		this.timePrefill = null;
		this.openedOnTime = (replace && time && opener.closest('.planning-harvest-day-minutes') !== null);

		// La touche OK dit ce qu'elle fait au jour (retour 88)
		const ok = replace ? sheet.dataset.keypadOkReplace : sheet.dataset.keypadOkAdd;
		sheet.qsa('.util-keypad-keys [data-key="ok"]', button => button.textContent = ok);

		// Le temps de chaque personne se lit pli fermé : la saisie détaillée vient dès l'ouverture, du serveur ou du « + »
		delete form.dataset.keypadLoading;

		const inline = this.getInline();

		if(opener.dataset.keypadDetail !== undefined) {
			this.load();
		} else if(inline !== null) {
			form.qs('[data-keypad-detail]').renderInner(inline.innerHTML);
			this.detailed();
		} else {
			this.team();
		}

		// Au-dessus de ce qui s'est ouvert avant lui, comme un panneau : la barre d'une sélection dont « Récolter » l'ouvre
		sheet.style.zIndex = Lime.getZIndex();
		sheet.hidden = false;
		document.body.classList.add('util-sheet-open');

		if(this.openedOnTime === false) {
			field.focus({preventScroll: true});
		}

	}

	/*
	 * Le pavé ouvert hors d'une ligne (`harvestWeek:opener`) : la page qui n'a pas la feuille la reçoit du modèle que
	 * la réponse apporte, puis le « + » caché l'ouvre.
	 */
	static adopt(container) {

		if(qs('#planning-harvest-keypad') === null) {
			document.body.renderAdjacentHTML('beforeend', container.qs('template').innerHTML);
		}

		this.open(container.qs(':scope > a'));

	}

	/*
	 * Le jour choisi sous la tête part en `date` et en `open`, que les routes de l'écran par espèce veulent égaux. La
	 * saisie détaillée suivait l'autre jour : elle se recharge (`load()`). Une sélection (`getInline()`) ne change que
	 * `date`, et sa saisie détaillée ne dépend pas du jour.
	 */
	static pickDay(day) {

		const date = day.dataset.keypadPickDay;

		this.sheet.qsa('[data-keypad-pick-day]', node => {

			const selected = (node === day);

			node.classList.toggle('is-selected', selected);
			node.qs('.util-calendar', calendar => calendar.classList.toggle('util-calendar-selected', selected));

		});
		// Le jour ouvert d'une sélection reste celui de l'écran, que la réponse redessine (`harvestWeek:doBatchHarvest`)
		const posted = (this.getInline() === null) ? 'input[name="date"], .planning-harvest-keypad-posted input[name="open"]' : 'input[name="date"]';
		this.sheet.qsa('.planning-harvest-keypad-posted '+ posted, input => input.value = date);

		if(this.opener.dataset.keypadDetail !== undefined) {
			this.load();
		}

	}

	// Une saisie détaillée demandée avant l'ouverture ou la fermeture qui suit ne se pose plus (`PlanningHarvestKeypad.Detail`)
	static forgetDetail() {
		this.sheet.dataset.keypadSequence = String(Number(this.sheet.dataset.keypadSequence ?? 0) + 1);
	}

	// Ouvert par une quantité ou des minutes du jour (`HarvestKeypadUi::getReplaceOpener()`)
	static isReplace() {
		return (this.opener?.dataset.keypadReplace !== undefined);
	}

	/*
	 * La saisie détaillée se charge à l'ouverture, son pli fermé (décidé le 2026-12-12) : le temps de chaque personne se lit
	 * sans rien ouvrir, et la tête « Plus de détails » ne vient qu'avec ce que le pli contient, que seul le serveur sait.
	 * Elle se recharge sur un autre jour (`pickDay()`) et, pour une espèce, sur une autre unité (`nextUnit()`), qui
	 * changent ce qu'elle propose : les personnes ajoutées et les minutes tapées passent sur la nouvelle, et le pli
	 * ouvert le reste (`data-keypad-more-open`, sur le formulaire que la réponse ne remplace pas).
	 *
	 * En remplacement, elle porte le temps de chaque personne, dont celui de la personne connectée prérempli Mon temps,
	 * et la suppression du jour. Jusqu'à la réponse, OK ne poste rien et Mon temps reste fermé, qui ne connaît pas encore
	 * le temps à remplacer. En ajout, OK poste sans elle, comme avant qu'elle n'existe.
	 */
	static load() {

		const form = this.sheet.qs('form');
		const opener = this.opener;
		const replace = this.isReplace();

		// Une réponse d'un autre jour ou d'une autre unité ne se pose plus, et la liste de l'équipe ouverte, déplacée sous
		// `body`, ne survit pas à la saisie qu'elle accompagne
		this.forgetDetail();
		this.closeTeam();

		// La touche de la personne attend la liste de la réponse (`team()`)
		this.sheet.qs('#planning-harvest-keypad-team')?.classList.add('hide');

		const kept = this.keepTeam();
		const choice = this.keepChoice();

		// Le jour du pavé, choisi sous sa tête ou celui de sa ligne, sinon le jour ouvert à l'écran
		const posted = this.sheet.qs('.planning-harvest-keypad-posted input[name="date"]');
		const pick = (opener.dataset.keypadPick !== undefined && posted !== null);
		const open = pick ? posted.value : PlanningHarvest.getOpen();
		let url = opener.dataset.keypadDetail;

		if(pick) {
			url = url.setArgument('date', posted.value);
		}

		// Les clés de « Répartition » d'une espèce dépendent de l'unité de sa saisie
		if(this.isSpecies()) {
			form.dataset.keypadDetailUnit = this.sheet.qs('[data-keypad-unit-value]').value;
			url = url.setArgument('harvestUnit', form.dataset.keypadDetailUnit);
		}

		// OK attend la réponse en remplacement, et quand une saisie d'un autre jour ou d'une autre unité est déjà là : elle
		// posterait son jour. À la première ouverture d'un ajout, rien ne l'attend
		if(replace || this.getDetail() !== null) {
			form.dataset.keypadLoading = '';
		}

		if(replace) {
			form.qs('[data-keypad-time]').disabled = true;
		}

		new PlanningHarvestKeypad.Detail(this.sheet, this.sheet)
			.method('get')
			.url((open === null) ? url : url.setArgument('open', open))
			.fetch()
			.then(() => {

				delete form.dataset.keypadLoading;

				this.restoreTeam(kept);
				this.restoreChoice(choice);

				if(replace) {
					this.prefillTime();
				}

				this.detailed();

				// Mon temps fermé, faute de ligne pour la personne connectée, laisse le focus à Récolté
				if(replace && this.openedOnTime) {
					const time = form.qs('[data-keypad-time]');
					(time.disabled ? form.qs('[data-keypad-number]') : time).focus({preventScroll: true});
				}

			});

	}

	// La saisie détaillée d'une espèce de l'écran par espèce (`harvestWeek:openOutside`, `species`)
	static isSpecies() {
		return (this.opener?.dataset.keypadDetail ?? '').includes('species=1');
	}

	// Les personnes ajoutées et les minutes tapées de la saisie détaillée, que la suivante reprend (`restoreTeam()`)
	static keepTeam() {

		const kept = [];

		this.sheet.qsa('[data-keypad-detail] [data-planning-harvest-person]', person => {

			const field = person.qs('[data-keypad-person-time]');

			kept.push({
				user: person.dataset.planningHarvestPerson,
				added: (person.dataset.planningHarvestAdded !== undefined),
				digits: (field !== null && field.value !== field.defaultValue) ? field.value : null
			});

		});

		return kept;

	}

	/*
	 * Les séries cochées et la répartition choisies dans le pli d'une espèce, que la saisie rechargée sur une autre unité
	 * reprend (`restoreChoice()`) : sans elles, elle repartirait de toutes les séries et posterait celles qu'on a écartées.
	 */
	static keepChoice() {

		const detail = this.getDetail();

		if(detail === null) {
			return null;
		}

		const cultivations = detail.qs('[data-keypad-cultivations]');

		return {
			cultivations: (cultivations === null) ? null : Array.from(cultivations.qsa('input[type="checkbox"]:checked')).map(input => input.value),
			distribution: detail.qs('input[name="distribution"]:checked')?.value ?? null
		};

	}

	static restoreChoice(choice) {

		const detail = this.getDetail();

		if(choice === null || detail === null) {
			return;
		}

		const checkboxes = Array.from(detail.qsa('[data-keypad-cultivations] input[type="checkbox"]'));

		// Une série au moins reste cochée (retour 87) : sans aucune des séries d'avant, la saisie garde les siennes
		if(choice.cultivations !== null && checkboxes.some(input => choice.cultivations.includes(input.value))) {
			checkboxes.forEach(input => input.checked = choice.cultivations.includes(input.value));
		}

		// La clé d'avant, quand l'unité nouvelle la propose encore
		if(choice.distribution !== null) {
			detail.qs('input[name="distribution"][value="'+ choice.distribution +'"]', input => input.checked = true);
		}

	}

	static restoreTeam(kept) {

		const form = this.sheet.qs('form');

		// Les durées ajoutées se rangent par case, et les cases d'avant ont quitté la page
		this.timeAdded.forEach((added, field) => {
			if(field.isConnected === false) {
				this.timeAdded.delete(field);
			}
		});

		if(kept.length === 0) {
			return;
		}

		kept.forEach(({user, added, digits}) => {

			const person = form.qs('[data-keypad-detail] [data-planning-harvest-person="'+ user +'"]');

			if(person === null) {
				return;
			}

			if(added) {
				person.toggleAttribute('data-planning-harvest-added', true);
			}

			const field = person.qs('[data-keypad-person-time]');

			if(digits !== null && field !== null) {
				field.value = digits;
				this.writePerson(field);
			}

		});

		PlanningHarvestTime.team(form);

	}

	// Mon temps reçoit en minutes le temps du jour de la personne connectée, que porte sa ligne de la saisie détaillée
	static prefillTime() {

		const online = this.getTime();
		const field = this.sheet.qs('[data-keypad-time]');

		if(online === null || this.sheet.qs('[data-keypad-time-asked]') === null) {
			return;
		}

		const hours = parseFloat(online.value);
		this.timePrefill = Number.isNaN(hours) ? '' : this.toDigits(Math.round(hours * 60));
		field.value = this.timePrefill;
		this.readHours();
		this.toggleUndo(field);

	}

	// La saisie détaillée, quand elle est là
	static getDetail() {

		const container = this.sheet.qs('[data-keypad-detail]');

		return (container.childElementCount > 0) ? container : null;

	}

	// Le pli « Plus de détails » ouvert, que le formulaire garde d'une saisie détaillée à la suivante
	static isMore() {
		return (this.sheet.qs('form').dataset.keypadMoreOpen !== undefined);
	}

	/*
	 * Ce qui se règle dans le pli se montre avec lui ouvert, ou d'emblée quand la saisie détaillée est là sans pli à
	 * ouvrir : rien n'y est alors caché (planning.css retire le pli sans champ).
	 */
	static isMoreShown() {

		if(this.isMore()) {
			return true;
		}

		const fold = this.sheet.qs('[data-keypad-detail] [data-keypad-more]');

		return (this.getDetail() !== null && (fold === null || window.getComputedStyle(fold).display === 'none'));

	}

	// La saisie détaillée rendue avec le « + » (`HarvestKeypadUi::getOpener()`, `$detailInline`)
	static getInline() {
		return this.opener?.qs(':scope > template[data-keypad-detail-inline]') ?? null;
	}

	/*
	 * Les unités que le couple choisi de « Récolter » aux Récoltes impose (`harvestWeek:batchHarvestChoice`), ses caisses
	 * en kilos comme à l'ouverture.
	 */
	static changeUnits(labels) {

		this.units = Object.entries(labels);

		const kg = this.units.findIndex(([unit]) => unit === 'kg');

		if(this.opener.dataset.keypadCrate !== undefined && kg !== -1) {
			this.units.splice(kg + 1, 0, ['crate', this.opener.dataset.keypadCrate]);
		}

		this.setUnit(0);
		this.sheet.qs('[data-keypad-unit]').disabled = (this.units.length < 2);

	}

	/*
	 * Les parts de « Récolter » sur une sélection, dans le pli « Plus de détails » : elles lisent la quantité et l'unité du pavé
	 * (`PlanningTaskBatchHarvest.update()`).
	 */
	static batch() {
		this.sheet?.qs('[data-keypad-detail] [data-planning-batch-harvest]', block => PlanningTaskBatchHarvest.update(block));
	}

	/*
	 * La quantité du pavé et son unité, en kilos quand elle est en caisses, comme `HarvestWeekLib::getCrateQuantity()` la
	 * convertit : `[quantité, unité]`.
	 */
	static getQuantity() {

		const typed = PlanningHarvestCrate.read(this.sheet.qs('[data-keypad-number]').value);
		const quantity = isNaN(typed) ? 0 : typed;

		if(this.getUnit() !== 'crate') {
			return [quantity, this.getUnit()];
		}

		const weight = PlanningHarvestCrate.read(this.sheet.qs('[data-keypad-crate-weight]').value);

		return [isNaN(weight) ? 0 : Math.round(quantity * weight * 10) / 10, 'kg'];

	}

	// Une autre semaine relit l'ouvreur (`harvestWeek:opener`), qui rouvre le pavé sur elle
	static pickWeek(week) {

		new Ajax.Query(this.sheet)
			.method('get')
			.url(this.opener.dataset.keypadReload.setArgument('week', week))
			.fetch();

	}

	static close() {

		if(this.sheet === null || this.sheet.hidden) {
			return;
		}

		this.forgetText();
		this.forgetDetail();
		this.closeTeam();
		this.sheet.hidden = true;
		this.keyField = null;
		document.body.classList.remove('util-sheet-open');

		// Au clavier, le « + » qui a ouvert le pavé reprend le focus, et Tab repart de sa ligne. Après OK, la réponse
		// remplace la ligne et ce « + » avec elle : le focus ne reste pas sur la page.
		this.opener?.focus({preventScroll: true});

	}

	/*
	 * La tête « Plus de détails » ouvre le pli, qui ne se referme plus : elle part, comme le lien de `MainFold.open()`
	 * (décidé le 2026-12-12). Le formulaire garde le pli ouvert, que la saisie rechargée rouvre (`fold()`).
	 */
	static more() {

		this.sheet.qs('form').dataset.keypadMoreOpen = '';

		this.fold();
		this.crate();

		// La tête retirée avait le focus : il passe au premier choix du pli (case, bouton radio, liste), sinon il revient à
		// Récolté. `MainFold.open()` le donne aussi à une zone de texte ; le pavé non, elle ouvrirait le clavier du système
		const field = this.sheet.qs('[data-keypad-detail] [data-keypad-more] > .util-fold-content :is(input[type="checkbox"], input[type="radio"], select):enabled');
		(field ?? this.sheet.qs('[data-keypad-number]')).focus({preventScroll: true});

	}

	static fold() {

		if(this.isMore() === false) {
			return;
		}

		this.sheet.qs('[data-keypad-detail] [data-keypad-more]', fold => {
			fold.classList.add('util-fold-open');
			// Sans :has(), que Firefox 115 ESR refuse
			Array.from(fold.children).find(child => child.matches('.form-group') && child.qs('.util-fold-head') !== null)?.remove();
		});

	}

	/*
	 * Pli fermé, en ajout et dans « Récolter », ce qu'il porte ne part pas, comme avant que la saisie détaillée ne vienne
	 * à l'ouverture : ses champs s'éteignent le temps de l'envoi, et seuls ceux-là se rallument. En remplacement, ils
	 * partent tels que la saisie les a reçus, comme quand elle était cachée.
	 */
	static foldOff() {

		if(this.isMore() || this.isReplace()) {
			return [];
		}

		const fields = Array.from(this.sheet.qsa('[data-keypad-detail] [data-keypad-more] > .util-fold-content :is(input, select, textarea):enabled'));

		fields.forEach(field => field.disabled = true);

		return fields;

	}

	/*
	 * Le nom d'une espèce vendue du bloc du bas demande son « + » au serveur (`harvestWeek:opener`), au jour ouvert de
	 * l'écran, et la réponse ouvre le pavé dessus.
	 */
	static request(link) {

		const open = PlanningHarvest.getOpen();
		const url = link.dataset.keypadOpener;

		new Ajax.Query(link)
			.method('get')
			.url((open === null) ? url : url.setArgument('open', open))
			.fetch();

	}

	/*
	 * La saisie détaillée posée : le poids d'une caisse se montre dans son pli ouvert, les caisses choisies. La case Temps
	 * reste celle de la personne connectée, dont la ligne du temps de chaque personne se cache (planning.css) : ses
	 * minutes partent dans le champ de cette ligne (`getTime()`), qui seul se poste, et un refus de ce champ se lit
	 * sous la case (retour 44, 2026-12-08).
	 */
	static detailed() {

		const form = this.sheet.qs('form');
		const container = this.getDetail();

		this.fold();
		this.crate();

		// Le temps de chaque personne, en remplacement prérempli de ses minutes, se lit en heures comme Mon temps, et
		// sa case pleine allume son Annuler
		if(container !== null) {
			this.touch(container);
			container.qsa('[data-keypad-person-time]', field => {
				this.readHours(field);
				this.toggleUndo(field);
			});
		}

		// Le stock se lit dans l'unité de son ouverture : il suit celle que le pavé montre
		PlanningHarvestStock.reload(form);

		const people = (container !== null && container.qs('.planning-harvest-time') !== null);
		const online = this.getTime();
		const timeField = form.qs('[data-keypad-time-field]');

		if(timeField.dataset.keypadTimeAsked !== undefined) {

			// Une saisie détaillée sans la personne connectée ne lui laisse pas de temps à saisir
			const hidden = (form.qs('[data-keypad-detail] .planning-harvest-time') !== null && online === null);

			this.showTime(hidden === false);
			timeField.dataset.wrapper = (online === null) ? 'time' : 'time '+ online.name;
			form.qs('[data-keypad-time]').disabled = hidden;
			form.qs('[data-keypad-time]').name = people ? '' : 'time';

			this.writeTime();

		}

		this.team();

		// Les parts lisent le temps que la case vient d'écrire
		this.batch();

	}

	/*
	 * La touche de la personne, à côté de Mon temps (`HarvestKeypadUi::getSheet()`), ouvre la liste de l'équipe venue avec
	 * la saisie détaillée (`HarvestEntryUi::getTimeAdd()`), qui ne propose que les personnes cachées, comme
	 * `PlanningHarvestTime.team()` pour le lien « Ajouter une personne ». Elle se cache sans liste, sans Mon temps, et avec
	 * la dernière personne montrée.
	 */
	static team() {

		const touch = this.sheet.qs('#planning-harvest-keypad-team');
		const list = qs('[data-dropdown-id="planning-harvest-keypad-team-list"]');
		const shown = new Set();

		this.sheet.qsa('[data-keypad-detail] [data-planning-harvest-person]:not(.hide)', person => shown.add(person.dataset.planningHarvestPerson));

		list?.qsa('[data-planning-harvest-add]', item => item.classList.toggle('hide', shown.has(item.dataset.planningHarvestAdd)));

		touch.classList.toggle('hide', (
			list === null ||
			this.sheet.qs('[data-keypad-time-field]').classList.contains('hide') ||
			list.qs('[data-planning-harvest-add]:not(.hide)') === null
		));

	}

	// La liste de l'équipe ouverte est sous `body` (`Lime.Dropdown.open()`) : elle revient à sa place avant que sa saisie ne parte
	static closeTeam() {

		const touch = this.sheet.qs('#planning-harvest-keypad-team');

		if(touch.dataset.dropdownDisplay !== undefined) {
			Lime.Dropdown.close(touch);
		}

	}

	static getUnit() {
		return this.units[parseInt(this.sheet.qs('[data-keypad-unit]').dataset.position, 10)]?.[0];
	}

	/*
	 * Les caisses partent en kilos, avec `crate`, que `HarvestWeekLib::buildCrate()` lit avec le poids d'une caisse.
	 */
	static setUnit(position) {

		const [unit, label] = this.units[position];
		const crate = this.sheet.qs('[data-keypad-crate-value]');

		this.sheet.qs('[data-keypad-unit-value]').value = (unit === 'crate') ? 'kg' : unit;
		this.sheet.qs('[data-keypad-unit]').textContent = label;
		this.sheet.qs('[data-keypad-unit-label]').textContent = (unit === 'crate') ? this.sheet.qs('[data-keypad-crate-field]').dataset.cratePlural : label;
		this.sheet.qs('[data-keypad-unit]').dataset.position = position;

		crate.disabled = (unit !== 'crate');

		this.prefill(unit === 'crate');
		this.toggleOk();

		this.crate();
		this.batch();

		PlanningHarvestStock.reload(this.sheet.qs('form'));

	}

	/*
	 * Un remplacement s'ouvre sur les kilos du jour : ce nombre ne vaut pas des caisses, qui le multiplieraient par
	 * le poids d'une caisse. Le passage en caisses le retire tant qu'il n'a pas changé, et le retour en kilos le remet
	 * sur un champ resté vide. Rien ne se convertit : une caisse se compte, des kilos convertis tomberaient entre deux.
	 */
	static prefill(crate) {

		const replace = this.opener?.dataset.keypadReplace;

		if(replace === undefined || replace === '') {
			return;
		}

		const field = this.sheet.qs('[data-keypad-number]');

		if(crate) {
			if(field.value === replace) {
				field.value = '';
				this.forgetText();
			}
		} else if(field.value === '') {
			field.value = replace;
			this.forgetText();
		}

	}

	/*
	 * En caisses, un remplacement vide n'a rien à écrire : `prefill()` a retiré les kilos du jour, que la touche ne
	 * doit ni supprimer ni remettre à zéro. Elle s'éteint jusqu'à ce qu'un nombre de caisses soit tapé.
	 */
	static isCrateEmpty() {
		return (
			this.isReplace() &&
			this.sheet.qs('[data-keypad-crate-value]').disabled === false &&
			this.sheet.qs('[data-keypad-number]').value === ''
		);
	}

	static toggleOk() {
		const off = this.isCrateEmpty();
		this.sheet.qsa('.util-keypad-keys [data-key="ok"]', button => button.disabled = off);
	}

	/*
	 * Le poids d'une caisse ne se montre qu'avec les caisses : d'emblée quand l'espèce n'en a pas, que le pavé demande
	 * avant d'écrire, et avec ce que règle le pli « Plus de détails » pour qui peut le changer (`isMoreShown()`). Caché,
	 * il ne se poste pas. Le bouton de l'unité
	 * porte le poids, celui de l'espèce ou celui qu'on tape, « caisses » tant qu'il n'y en a pas (retour 82).
	 */
	static crate() {

		const field = this.sheet.qs('[data-keypad-crate-field]');
		const weight = this.opener.dataset.keypadCrateWeight ?? '';
		const shown = (
			this.getUnit() === 'crate' &&
			(weight === '' || (this.isMoreShown() && this.opener.dataset.keypadCrateWrite === '1'))
		);

		field.classList.toggle('hide', shown === false);
		field.qs('[data-keypad-crate-weight]').disabled = (shown === false);

		if(this.getUnit() === 'crate') {

			const typed = PlanningHarvestCrate.read(field.qs('[data-keypad-crate-weight]').value);

			this.sheet.qs('[data-keypad-unit]').textContent = (isNaN(typed) || typed <= 0) ?
				field.dataset.cratePlural :
				field.dataset.crateUnit.replace('{value}', PlanningHarvestCrate.format(typed));

		}

	}

	/*
	 * Le couple choisi : l'unité de son intervention de la semaine (`HarvestEntryUi::getUnits()`), ajoutée au bouton quand
	 * le « + » ne la proposait pas.
	 */
	static couple(choice) {

		const form = choice.closest('form');
		const units = JSON.parse(choice.dataset.planningHarvestUnits);
		const key = PlanningHarvestChoice.getValue(form, 'variety') +'-'+ PlanningHarvestChoice.getValue(form, 'harvestSize');
		const unit = units[key] ?? units['*'];

		if(this.units.some(([value]) => value === unit.value) === false) {
			this.units.push([unit.value, unit.label]);
			this.sheet.qs('[data-keypad-unit]').disabled = false;
		}

		this.setUnit(this.units.findIndex(([value]) => value === unit.value));

	}

	// Le bouton de l'unité : l'unité suivante, la première après la dernière
	static nextUnit() {

		if(this.units.length < 2) {
			return;
		}

		const position = parseInt(this.sheet.qs('[data-keypad-unit]').dataset.position, 10);

		this.setUnit((position + 1) % this.units.length);

		// La « Répartition » d'une espèce suit l'unité de la saisie (`load()`) ; les caisses partent en kilos
		if(this.isSpecies() && this.sheet.qs('[data-keypad-unit-value]').value !== this.sheet.qs('form').dataset.keypadDetailUnit) {
			this.load();
		}

	}

	// Le champ du temps de la personne connectée dans la saisie détaillée (`HarvestEntryUi::getKeypadTimeWindow()`)
	static getTime() {
		return this.sheet.qs('[data-keypad-detail] [data-planning-harvest-online] input[name^="time["]');
	}

	/*
	 * Les minutes de la case Temps, en heures dans le champ de la personne connectée quand la saisie détaillée est là.
	 * « Ajouter une personne » réécrit ce champ (`PlanningHarvestTime.team()`) : OK le réécrit avant d'envoyer.
	 * En remplacement, 0 remplace le temps de la personne, et ses minutes préremplies laissent le champ tel que la
	 * saisie détaillée l'a reçu, sans l'arrondir à la minute.
	 */
	static writeTime() {

		const hidden = this.getTime();

		// Sans case Temps, la ligne de la personne connectée reste dans la saisie détaillée, avec sa case
		if(hidden === null || this.sheet.qs('[data-keypad-time-asked]') === null) {
			return;
		}

		const field = this.sheet.qs('[data-keypad-time]');

		if(this.timePrefill !== null && field.value === this.timePrefill) {
			return;
		}

		const minutes = this.getMinutes();
		const asked = (field.disabled === false && Number.isNaN(minutes) === false && (minutes > 0 || (minutes === 0 && this.isReplace())));

		hidden.value = asked ? String(Math.round(minutes / 60 * 1000000) / 1000000) : '';
		hidden.disabled = (asked === false);

	}

	// Un temps et un poids ne se retirent pas : ± ne vaut que pour Récolté, et pour l'ajout, un remplacement donnant la quantité du jour
	static acceptSign(field) {
		return field.matches('[data-keypad-number]') && this.isReplace() === false;
	}

	// Mon temps et le temps d'une personne se tapent en heures et minutes, sans virgule
	static press(button) {

		if(button.dataset.key === 'comma' && this.keyField?.matches('[data-keypad-time], [data-keypad-person-time]')) {
			return;
		}

		super.press(button);

	}

	// La case Temps et ses durées toutes faites, montrées ou cachées ensemble
	static showTime(shown) {

		this.sheet.qs('[data-keypad-time-field]').classList.toggle('hide', shown === false);
		this.sheet.qs('[data-keypad-time-steps]').classList.toggle('hide', shown === false);

	}

	/*
	 * Les chiffres de Mon temps se lisent en heures : les deux derniers sont les minutes, ceux d'avant les heures
	 * (retour 82). 130 vaut 1 h 30, et 90, sans heure, 90 minutes. Des minutes à 60 ou plus après une heure passent à
	 * l'heure suivante : 175 vaut 2 h 15, que la case montre (`readHours()`). La case d'une personne de la saisie
	 * détaillée se lit de même (`field`).
	 */
	static getMinutes(field = this.sheet.qs('[data-keypad-time]')) {

		const digits = field.value;

		// Vidée par Annuler, la case revient à rien du tout (`markCleared()`)
		if(digits === '' && field.dataset.keypadCleared !== undefined) {
			return 0;
		}

		if(/^[0-9]+$/.test(digits) === false) {
			return NaN;
		}

		const number = parseInt(digits, 10);

		return Math.floor(number / 100) * 60 + number % 100;

	}

	// Des minutes dans les chiffres de Mon temps
	static toDigits(minutes) {
		return (minutes < 60) ? String(minutes) : String(Math.floor(minutes / 60) * 100 + minutes % 60);
	}

	/*
	 * Trois chiffres ou plus se lisent « 1 h 30 » dans la case, par le texte qu'elle montre à la place du champ
	 * (`data-typed`, keypad.css) ; un ou deux restent des minutes. Le texte dit les minutes que la case enverra
	 * (`getMinutes()`), jamais « 1 h 75 ».
	 */
	static readHours(field = this.sheet.qs('[data-keypad-time]')) {

		const box = field.closest('[data-keypad-hours]');

		if(/^[0-9]{3,}$/.test(field.value)) {
			const minutes = this.getMinutes(field);
			box.dataset.typed = box.dataset.keypadHours
				.replace('{hours}', String(Math.floor(minutes / 60)))
				.replace('{minutes}', String(minutes % 60).padStart(2, '0'));
		} else {
			delete box.dataset.typed;
		}

	}

	// La case du temps de durées toutes faites : Mon temps, ou la personne de la saisie détaillée qui les porte
	static getTimeField(button) {

		const person = button.closest('.planning-harvest-keypad-person');

		return (person === null) ? this.sheet.qs('[data-keypad-time]') : person.qs('[data-keypad-person-time]');

	}

	// Une durée toute faite ajoute ses minutes à sa case
	static addTime(button, minutes) {

		const field = this.getTimeField(button);

		if(field.disabled) {
			return;
		}

		const current = this.getMinutes(field);

		// Une case vidée repart du temps grisé, celui que la personne a déjà : la durée s'y ajoute, au lieu de le remplacer
		const start = Number.isNaN(current) ? this.getHintMinutes(field) : current;

		if(this.timeAdded.has(field) === false) {
			this.timeAdded.set(field, []);
		}

		this.timeAdded.get(field).push({value: field.value, cleared: (field.dataset.keypadCleared !== undefined)});
		this.forgetText();
		this.write(field, this.toDigits(start + minutes));

		button.closest('.planning-harvest-keypad-steps').qs('[data-keypad-time-undo]').disabled = false;

	}

	// Les minutes que montre en grisé la case vidée d'une personne qui a déjà du temps (`HarvestEntryUi::getMinutesHint()`), zéro sinon
	static getHintMinutes(field) {

		const person = field.closest('.planning-harvest-keypad-hint');

		return (person === null) ? 0 : Math.round(parseFloat(person.closest('.planning-harvest-time').dataset.keypadInitial) * 60);

	}

	/*
	 * La touche Annuler rend sa case d'avant la dernière durée ajoutée, puis, plus rien à annuler, vide la case, comme
	 * celle d'un champ par pas (`PlanningDurationStep.undo()`, retour du 12/12). La marque se pose avant l'écriture, dont
	 * l'événement `input` relit aussitôt la case (`writeTime()`, `writePerson()`).
	 */
	static undoTime(button) {

		const field = this.getTimeField(button);
		const added = this.timeAdded.get(field) ?? [];

		if(added.length === 0 && field.value === '') {
			return;
		}

		const before = (added.length > 0) ? added.pop() : {value: '', cleared: true};

		if(before.cleared) {
			this.markCleared(field);
		}

		this.forgetText();
		this.write(field, before.value);

	}

	// Annuler reste allumé tant qu'une durée ajoutée reste à annuler, ou que la case n'est pas vide (`undoTime()`)
	static toggleUndo(field) {

		const steps = field.matches('[data-keypad-time]') ?
			this.sheet.qs('[data-keypad-time-steps]') :
			field.closest('.planning-harvest-keypad-person').qs('[data-keypad-person-steps]');

		steps.qs('[data-keypad-time-undo]').disabled = ((this.timeAdded.get(field) ?? []).length === 0 && field.value === '');

	}

	/*
	 * Une case vide laisse le temps tel qu'il est, une case vidée par Annuler le ramène à zéro (`getMinutes()`), ce qui
	 * efface en remplacement le temps de la personne ce jour-là. Celle d'une personne quitte alors son temps grisé, qui
	 * dirait le contraire, pour le « ? » de Mon temps : ses classes et son texte se gardent, rendus par `forgetCleared()`.
	 */
	static markCleared(field) {

		const box = field.closest('[data-keypad-hours]');
		const hints = ['planning-harvest-keypad-hint', 'planning-harvest-keypad-hint-hours'].filter(name => box.classList.contains(name));

		field.dataset.keypadCleared = '';

		if(hints.length > 0) {
			box.dataset.keypadHintClasses = hints.join(' ');
			box.classList.remove(...hints);
			field.dataset.keypadHint = field.placeholder;
			field.placeholder = this.sheet.qs('[data-keypad-time]').placeholder;
		}

	}

	// La case n'est plus vidée par Annuler : des chiffres y sont écrits, ou le pavé se rouvre
	static forgetCleared(field) {

		if(field.dataset.keypadCleared === undefined) {
			return;
		}

		delete field.dataset.keypadCleared;

		const box = field.closest('[data-keypad-hours]');

		if(box.dataset.keypadHintClasses !== undefined) {
			box.classList.add(...box.dataset.keypadHintClasses.split(' '));
			field.placeholder = field.dataset.keypadHint;
			delete box.dataset.keypadHintClasses;
			delete field.dataset.keypadHint;
		}

	}

	/*
	 * Les minutes de la case d'une personne de la saisie détaillée, en heures dans son champ caché
	 * (`HarvestEntryUi::getKeypadTimeWindow()`), que `PlanningHarvestTime.write()` active ou non. La case vidée, ou
	 * revenue aux chiffres qu'elle a reçus, rend la durée d'où elle part : celle de la personne ce jour-là en
	 * remplacement, sans l'arrondir à la minute, et zéro en ajout.
	 */
	static writePerson(field) {

		const wrapper = field.closest('.planning-harvest-time');
		// Le champ caché ne garde pas sa valeur d'origine : chaque écriture change aussi son `defaultValue`
		const initial = parseFloat(wrapper.dataset.keypadInitial || '0');
		const minutes = this.getMinutes(field);

		const time = (field.value === field.defaultValue || Number.isNaN(minutes)) ?
			initial :
			Math.round(minutes / 60 * 1000000) / 1000000;

		wrapper.dataset.sent = String(time);

		PlanningHarvestTime.write(wrapper, time);

	}

	static validate() {

		const form = this.sheet?.qs('form');

		if(form === null || form === undefined) {
			return;
		}

		// La saisie détaillée attendue n'est pas encore là : rien ne part
		if(form.dataset.keypadLoading !== undefined) {
			return;
		}

		this.writeTime();

		// La touche éteinte (`toggleOk()`) laisse encore passer la touche Entrée du clavier du système
		if(this.isCrateEmpty()) {
			return;
		}

		// En remplacement, Récolté vidé supprime le jour, avec sa confirmation (`HarvestEntryUi::getKeypadDelete()`).
		// Sans suppression, sur une autre unité que celle de l'intervention, il remet cette unité à zéro.
		if(this.isReplace() && form.qs('[data-keypad-number]').value === '') {

			const remove = form.qs('[data-keypad-detail] [data-keypad-delete]');

			if(remove !== null) {
				remove.click();
				return;
			}

			form.qs('[data-keypad-number]').value = '0';

		}

		// Un temps seul s'écrit sur la récolte du jour, sans quantité
		let time = (form.qs('[data-keypad-time]:enabled')?.value ?? '') !== '';
		form.qsa('[data-keypad-detail] .planning-harvest-time', wrapper => time = (time || PlanningHarvestTime.get(wrapper) > 0));

		if(form.qs('[data-keypad-number]').value === '' && time === false) {
			return;
		}

		// Mon temps inchangé laisse le temps de la personne connectée tel qu'il est
		const timeField = form.qs('[data-keypad-time]');
		const kept = (this.timePrefill !== null && timeField.value === this.timePrefill && timeField.disabled === false);

		if(kept) {
			timeField.disabled = true;
		}

		// La route reçoit des minutes, la case porte les chiffres lus en heures : le temps du formulaire, envoyé tel qu'il
		// est au moment de `requestSubmit()`, les reçoit le temps de l'envoi
		const digits = timeField.value;
		const minutes = this.getMinutes();

		if(Number.isNaN(minutes) === false) {
			timeField.value = String(minutes);
		}

		const folded = this.foldOff();

		form.requestSubmit();

		timeField.value = digits;
		folded.forEach(field => field.disabled = false);

		if(kept) {
			timeField.disabled = false;
		}

	}

}

/*
 * La recherche de « Nouvelle récolte » (`HarvestKeypadUi::getSearch()`), dans sa feuille : une espèce choisie sous
 * « Hors série » porte sa nature (`plant:<id>`, `TaskQueryUi::getPlant()`).
 */
class PlanningHarvestSearch {

	static select(value) {

		const sheet = qs('#planning-harvest-search');

		if(sheet === null || value === '') {
			return;
		}

		const url = value.startsWith('plant:') ?
			sheet.dataset.keypadSearch.setArgument('plant', value.substring(6)) :
			sheet.dataset.keypadSearch.setArgument('cultivation', value);

		new Ajax.Query(sheet)
			.method('get')
			.url(url)
			.fetch();

	}

	static close() {

		qs('#planning-harvest-search')?.remove();
		document.body.classList.remove('util-sheet-open');

	}

}

/**
 * La saisie détaillée d'un pavé, numérotée sur la feuille. La vue l'écrit dans la feuille quel que soit le pavé ouvert
 * (`harvestWeek:open`) : une réponse arrivée après la fermeture ou une autre ouverture ne fait rien, sinon la saisie
 * d'une case partirait avec la suivante, temps des personnes et suppression compris. Chaque demande a son verrou, sinon
 * une quantité touchée pendant le chargement de la précédente n'ouvrirait rien (`LOCK_FAILED`).
 */
PlanningHarvestKeypad.Detail = class extends Ajax.Query {

	constructor(sheet, context) {

		super(context);

		this.sheet = sheet;
		this.sequence = sheet.dataset.keypadSequence;

		this.lockAs('keypad-detail-'+ this.sequence);

	}

	ok(text, resolve, reject) {

		if(this.sheet.dataset.keypadSequence !== this.sequence) {
			return;
		}

		super.ok(text, resolve, reject);

	}

};
