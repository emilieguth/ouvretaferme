/*
 * Le champ de saisie (`EntryUi::getMenu()`, `EntryUi::getHarvestCell()`), posé sur l'omnibox
 * (`main/main/static/js/omnibox.js`). Une page en porte plusieurs, celui du menu et ceux des cases
 * d'un jour de récolte : chacun se tient par sa classe `entry-field`, depuis le nœud qui reçoit le geste.
 *
 * L'omnibox porte le châssis, ce fichier ne fait que deux choses : il traduit le choix d'une
 * suggestion selon sa nature (`intention:`, `plant:`, `object:`, `cultivation:`, `task:`, `category:`, `duration:`, `all`,
 * `write`, `date:` et `dateOther` dans toutes les intentions, pour une vente `validate`, `line:`, `status:`,
 * `discount:`, et pour une intervention les mêmes puces d'état, avec `week:` et `weekOther`, `method:`, `tool:`,
 * `describe` et `description`), et il tient à jour ce que la
 * lecture suivante enverra au serveur
 * (`data-suggestions-body`).
 *
 * Le serveur relit toute la phrase à chaque demande : les jetons posés font le préfixe, la frappe la
 * suite, la réponse à la question voyage à part. Rien de la lecture n'est tenu ici que ce qu'elle
 * rend pour l'écran (`EntryUi::getEntry()`).
 */
class EntryField {

	// La case ouverte qu'un `pointerdown` a quittée, dont le clic qui suit ne fait que la fermer (HN-B19).
	static cellOutside = null;

	// Le délai, en millisecondes, sous lequel un appui suit encore celui qui a validé l'article (`pick()`).
	static VALIDATE_DELAY = 500;

	/*
	 * Les jetons que le plein écran du téléphone ne montre pas (`data-aside`, component.css) : leur valeur se lit et
	 * se change dans le ticket ou par une puce allumée, et le champ n'y garde que le verbe et l'objet, la saisie sur un
	 * rang à elle. Un article validé y entre, l'article qu'on tape non : sans quantité, il n'est encore dans aucun
	 * ticket. Ils restent dans le champ, qui fait d'eux la phrase envoyée (`refresh()`).
	 */
	static ASIDE = ['date', 'week', 'day', 'variety', 'harvestSize', 'unit', 'method', 'tool', 'description'];

	static setAside(box) {

		box.qsa('.util-omnibox-token', token => {
			token.toggleAttribute('data-aside', (
				EntryField.ASIDE.includes(token.dataset.group) ||
				(token.dataset.group === 'line' && token.classList.contains('is-done'))
			));
		});

	}

	static getBox(node) {
		return node.closest('.entry-field');
	}

	/*
	 * Le message d'une écriture perdue et les jetons des verbes se relèvent sur l'enveloppe, au premier focus : le
	 * plein écran du bas emporte la boîte hors d'elle (`UtilOmnibox.openFullscreen()`) dès le focus, et `init()`
	 * passe avant lui.
	 */
	static init(box) {

		box.entryPlaceholder ??= box.qs('.util-omnibox-input').placeholder;
		box.entryLostWrite ??= box.closest('[data-lost-write]').dataset.lostWrite;
		box.entryIntentionTokens ??= JSON.parse(box.closest('[data-intention-tokens]').dataset.intentionTokens);
		EntryField.links ??= JSON.parse(box.closest('[data-links]').dataset.links);
		box.entrySay ??= JSON.parse(box.closest('[data-entry-say]').dataset.entrySay);

	}

	/*
	 * Ce que fermer le champ jetterait : un jeton qui n'est ni le verbe, ni le moment, ni la personne, ou un objet que
	 * la frappe nomme. Ils ne disent pas ce qu'on saisit : le bouton du « + » pose le verbe, la saisie précédente
	 * laisse le jour et la personne (`reset()`), et les reposer coûte un geste.
	 */
	static hasDraft(box) {

		if(UtilOmnibox.getTokens(box).some(token => ['intention', 'date', 'day', 'week', 'user'].includes(token.group) === false)) {
			return true;
		}

		return (box.qs('.util-omnibox-input').value.trim() !== '' && (box.entry?.object ?? null) !== null);

	}

	/*
	 * Le libellé du jeton d'un verbe, qui se relit comme lui (`IntentionUi::getToken()`), que le choisisse un geste
	 * du champ vide ou la liste des verbes : « Temps », que « Temps de travail » dit dans la liste.
	 */
	static getIntentionToken(box, intention) {
		return box.entryIntentionTokens[intention] ?? null;
	}

	/*
	 * La croix ramène au départ, un champ vide. Après une écriture, son verbe reste en jeton (`intention`, rendu
	 * par `doWrite`), devant lui comme le pose un geste : la phrase suivante se lit sous lui, jamais sous un verbe
	 * que le champ ne montre pas, et sa croix le retire pour en dire un autre (décidé le 2026-11-03). Le jour
	 * qu'elle a dit reste aussi (`date`), avec la personne dont elle a écrit le temps (`user`), et l'objet écrit
	 * (`again`) fait proposer la suite tant que rien n'est tapé (`HarvestIntentionUi::getAgainResults()`).
	 */
	static reset(box, date = null, user = null, intention = null, again = null) {

		box.entryPlant = undefined;
		box.entryRetyped = undefined;

		box.qsa('.util-omnibox-token', token => token.remove());
		box.qs('.util-omnibox-input').value = '';
		UtilOmnibox.forgetRead(box);

		// Les réponses voyagent par leurs jetons, que la ligne vient de retirer, sauf « Toutes les séries », l'état et
		// la remise choisis en puce, qui n'en ont pas : sans cela, la phrase suivante cocherait toutes les séries ou
		// reprendrait l'état et la remise sans qu'on les choisisse. La description en cours d'écriture non
		// plus : la phrase suivante se lirait comme une description. Ni les familles touchées (`chosen`) : sur la
		// coche suivante, l'absence de jetons retirerait ce que l'intervention porte.
		const body = EntryField.getBody(box);
		delete body.all;
		delete body.describing;
		delete body.phrase;
		delete body.chosen;
		delete body.again;
		if(again !== null) {
			body.again = again;
		}
		body.dateKept = (date !== null) ? 1 : 0;
		box.dataset.suggestionsBody = JSON.stringify(body);

		EntryField.forgetChoices(box);

		EntryField.setCompletion(box, null);
		EntryField.setReceipt(box, null);
		EntryField.setPad(box, null);
		box.entryPadClosed = null;
		box.entryPadCurrent = null;
		box.entryPadKept = {};
		EntryField.restorePlaceholder(box);

		if(intention !== null) {
			UtilOmnibox.addToken(box, 'intention', intention, EntryField.getIntentionToken(box, intention) ?? intention);
		}

		// Le jour repris, que l'écran dit tel, tant que la phrase ne le change pas (`refresh()`).
		if(date !== null) {
			UtilOmnibox.addToken(box, 'date', date.value, date.label).dataset.kept = '1';
		}

		if(user !== null) {
			UtilOmnibox.addToken(box, 'user', String(user.value), user.label);
		}

		UtilOmnibox.change(box);

		// Comme `UtilOmnibox.clear()` : remis au départ, le champ ne propose rien avant la frappe suivante. Le plein
		// écran du bas reste ouvert pour la saisie suivante, et sa liste est tout ce qu'il montre au-dessus du champ :
		// elle revient à ce que le focus propose au champ remis au départ.
		if(UtilOmnibox.isFullscreenBottom(box)) {
			UtilOmnibox.render(box);
		} else {
			UtilOmnibox.close(box);
		}

	}

	/*
	 * La ligne rouverte (`retype()`) reprend son jeton et sa place, telle qu'elle était avant la correction, et les
	 * produits mis de côté avec elle reviennent derrière.
	 */
	static restoreRetyped(box) {

		const retyped = box.entryRetyped;

		if(retyped === undefined) {
			return null;
		}

		box.entryRetyped = undefined;

		// Le jeton rendu garde ses cases : celles que la correction avait changées partent avec elle.
		box.entryPadCurrent = null;

		// Comme `UtilOmnibox.addToken()`, après le dernier jeton quand celui qui le suivait est parti.
		const anchor = (retyped.next !== null && box.contains(retyped.next)) ? retyped.next :
			(box.qs('.util-omnibox-clear-all') ?? box.qs('.util-omnibox-tail'));

		anchor.before(retyped.token);

		UtilOmnibox.synchronizeFields(box);

		EntryField.restoreOpenLines(box, retyped.held);

		return retyped;

	}

	/*
	 * La croix du champ n'efface que la frappe : les jetons restent, chacun avec sa croix, et la vente commencée
	 * garde ses articles et son ticket. Un article rouvert (`retype()`) reprend son jeton
	 * tel qu'il était : la croix annule la correction, elle ne retire pas un article validé (décidé le 2026-10-31).
	 * Sans jeton, il ne reste rien de la phrase, qui repart du départ comme avec `reset()`.
	 */
	static clearTyping(box) {

		const retyped = EntryField.restoreRetyped(box);

		if(box.qs('.util-omnibox-token') === null) {
			EntryField.reset(box);
			return;
		}

		// La correction annulée, le champ revient à ce qu'il était avant elle, la ligne qu'on tapait comprise.
		box.qs('.util-omnibox-input').value = EntryField.withTyping('', retyped?.typing ?? '');

		EntryField.refresh(box);

	}

	/*
	 * La fin du mot en frappe que la lecture propose (`EntryLib::getCompletion()`), pour le texte du champ
	 * qu'elle a lu. La frappe qui suit la reprend tant qu'elle la suit, jusqu'à la lecture suivante.
	 * Sans elle, le grisé peut dire ce que la phrase attend ensuite (`hint`, `EntryLib::getHint()`) : un mot
	 * que Tab prend comme une fin de mot, ou la place d'un mot à taper, « ? kg », qu'aucun geste ne prend.
	 */
	static setCompletion(box, suffix, hint = null) {

		const value = box.qs('.util-omnibox-input').value;

		if(suffix !== null) {
			box.entryCompletion = {value: value, suffix: suffix, takable: true};
		} else if(hint !== null) {
			box.entryCompletion = {value: value, suffix: hint.suffix, takable: hint.takable};
		} else {
			box.entryCompletion = null;
		}

		EntryField.showCompletion(box);

	}

	static getCompletion(box) {

		const completion = box.entryCompletion ?? null;
		const value = box.qs('.util-omnibox-input').value;

		if(completion === null || value.startsWith(completion.value) === false) {
			return null;
		}

		// Le grisé se compare à la frappe sur la même longueur, sans les accents ni la casse : `normalize()` retire
		// aussi les espaces des bords, et une espace tapée devant « de ? kg » ne serait pas vue comme prise.
		const typed = value.slice(completion.value.length);

		if(UtilOmnibox.normalize(completion.suffix.slice(0, typed.length)) !== UtilOmnibox.normalize(typed)) {
			return null;
		}

		const rest = completion.suffix.slice(typed.length);

		return (rest === '') ? null : rest;

	}

	/*
	 * Le grisé ne se pose qu'à la fin d'un texte qui tient dans le champ, grisé compris : ailleurs, il ne
	 * prolongerait pas ce qui est sous les yeux, ou passerait sous la croix du champ. Le clavier le prend aux
	 * mêmes conditions, qu'il relit lui-même : la touche peut précéder le `selectionchange` qui aurait posé le
	 * grisé.
	 */
	static getVisibleCompletion(box) {

		const input = box.qs('.util-omnibox-input');

		if(
			document.activeElement !== input ||
			input.readOnly ||
			input.selectionStart !== input.value.length
		) {
			return null;
		}

		const rest = EntryField.getCompletion(box);

		if(rest === null) {
			return null;
		}

		const style = getComputedStyle(input);
		const width = input.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);

		return (EntryField.getTextWidth(style, input.value + rest) <= width) ? rest : null;

	}

	// La largeur d'un texte dans la police du champ, sans le poser dans la page.
	static getTextWidth(style, text) {

		EntryField.textContext ??= document.createElement('canvas').getContext('2d');

		const context = EntryField.textContext;
		context.font = style.font;

		return context.measureText(text).width;

	}

	static showCompletion(box) {

		const input = box.qs('.util-omnibox-input');
		const rest = EntryField.getVisibleCompletion(box);

		const left = input.offsetLeft;

		let ghost = box.qs('.entry-completion');

		if(rest === null) {
			ghost?.remove();
			return;
		}

		if(ghost === null) {
			ghost = document.createElement('span');
			ghost.className = 'entry-completion';
			input.after(ghost);
		}

		const typed = document.createElement('span');

		typed.className = 'entry-completion-typed';
		typed.textContent = input.value;

		ghost.replaceChildren(typed, rest);
		ghost.style.left = left +'px';

	}

	/*
	 * Tab, la flèche à droite ou la ligne de tête prennent la fin du mot, avec l'espace qui le finit : la
	 * lecture passe au mot suivant comme après une frappe.
	 */
	static complete(box) {

		const rest = EntryField.getCompletion(box);

		if(rest === null || box.entryCompletion.takable === false) {
			return false;
		}

		const input = box.qs('.util-omnibox-input');

		input.value += rest +' ';
		input.focus();

		EntryField.setCompletion(box, null);

		input.dispatchEvent(new Event('input', {bubbles: true}));

		return true;

	}

	/*
	 * Le texte indicatif suit la lecture (`EntryUi::getPlaceholder()`), et le champ vidé n'en lit
	 * aucune : il reprend celui de la page, que la liste des gestes accompagne. Il est relevé au
	 * premier focus (`init()`), avant lequel aucune lecture n'a pu le changer.
	 */
	static restorePlaceholder(box) {

		if(box.entryPlaceholder !== undefined) {

			const input = box.qs('.util-omnibox-input');
			input.placeholder = box.entryPlaceholder;

			// Le texte indicatif change sans frappe : sous Firefox, la largeur d'une case le suit par `size`.
			if(box.classList.contains('util-omnibox-scroll')) {
				UtilOmnibox.sizeInput(input);
			}

		}

	}

	static getBody(box) {
		return JSON.parse(box.dataset.suggestionsBody);
	}

	/*
	 * Le corps de la prochaine lecture. Le préfixe est fait des libellés des jetons, dans l'ordre où
	 * ils sont posés : le serveur les lit comme s'ils avaient été tapés.
	 */
	static refresh(box, changes = {}) {

		const body = {...EntryField.getBody(box), ...changes};

		// Une vente sans client rouvre son choix sans emporter les articles : ils attendent sous leur jeton (`held`), que
		// le préfixe ne lit pas, sans quoi leurs noms chercheraient le client suivant. Le client choisi les reprend tous,
		// dans leur ordre (`releaseHeld()`). La règle tient à l'état et non au retrait du client : un article rouvert
		// pendant ce retrait revient au champ après lui (`restoreRetyped()`), et une ligne ne naît que derrière un client.
		// Une correction en cours s'abandonne avec le client : l'article rouvert revient tel qu'il était, et sa frappe
		// quitte le champ, où elle chercherait le client.
		if(UtilOmnibox.getTokens(box).some(token => token.group === 'object') === false) {

			if(EntryField.restoreRetyped(box) !== null) {
				box.qs('.util-omnibox-input').value = '';
			}

			box.qsa('.util-omnibox-token[data-group="line"]', token => token.dataset.group = 'held');

		}

		// Au plein écran du téléphone, les articles validés ne se montrent pas dans le champ (`ASIDE`), ni la croix qui
		// les retire : l'article rouvert trouve son retrait dans la liste (`SaleIntentionUi::getRemoveResult()`), tant que
		// la saisie lit son produit, que le serveur compare à la valeur de son jeton.
		if(box.entryRetyped !== undefined && UtilOmnibox.isFullscreenBottom(box)) {
			body.retyped = box.entryRetyped.token.dataset.value;
		} else {
			delete body.retyped;
		}

		// Les objets des lignes voyagent aussi par leurs jetons, dans l'ordre des lignes : leur libellé ne les
		// départage pas toujours (`lines`, `EntryLib::read()`).
		body.lines = UtilOmnibox.getTokens(box)
			.filter(token => token.group === 'line')
			.map(token => token.value)
			.join(',');

		// Les lignes validées sont celles que leur jeton fige entières, toujours en tête (`validate()`).
		body.done = UtilOmnibox.getTokens(box)
			.filter(token => token.group === 'line' && token.done)
			.length;

		// Les cases du pavé que la personne a changées, que la phrase ne dit pas, par position de ligne
		// (`getLineKeypads()`). Le corps part à plat, une clé par case (`keypad`, `SaleIntentionLib::readKeypad()`).
		Object.keys(body)
			.filter(key => key.startsWith('keypad['))
			.forEach(key => delete body[key]);

		EntryField.getLineKeypads(box).forEach((keypad, position) => {
			if(keypad !== null) {
				Object.entries({product: keypad.product, ...keypad.values}).forEach(([name, value]) => body['keypad['+ position +']['+ name +']'] = value);
			}
		});

		// Le champ tient le pavé de l'article en cours, au bureau comme au téléphone (`setPad()`).
		body.pad = 1;

		// Les jours qu'un temps ajoute au sien aussi, que la phrase ne dit pas (`TimeIntentionLib::getDays()`).
		body.days = UtilOmnibox.getTokens(box)
			.filter(token => token.group === 'day')
			.map(token => token.value)
			.join(',');

		// Les méthodes et le matériel d'une intervention aussi, un jeton par puce, et sa description notée.
		['method', 'tool'].forEach(group => {
			body[group +'s'] = UtilOmnibox.getTokens(box)
				.filter(token => token.group === group)
				.map(token => token.value)
				.join(',');
		});

		body.description = UtilOmnibox.getTokens(box).find(token => token.group === 'description')?.value ?? '';

		// Le jour repris de l'écriture précédente, tant que son jeton reste (`reset()`).
		body.dateKept = (box.qs('.util-omnibox-token[data-group="date"][data-kept]') !== null) ? 1 : 0;

		// Les réponses à la question voyagent à part, chacune portée par son jeton, comme la personne d'une puce « Par ».
		['cultivation', 'task', 'addCultivation', 'addNoSeries', 'category', 'user'].forEach(group => {

			const answer = UtilOmnibox.getTokens(box).find(token => token.group === group);

			if(answer === undefined) {
				delete body[group];
			} else {
				body[group] = answer.value;
			}

		});

		// Le produit choisi avant son client et les articles d'une vente dont on a retiré le client attendent la vente :
		// le verbe retiré les emporte (`releaseHeld()`).
		if(UtilOmnibox.getTokens(box).some(token => token.group === 'intention') === false) {
			box.qsa('.util-omnibox-token[data-group="held"]', token => token.remove());
		}

		// Une espèce retirée emporte la réponse qui la concernait. Une espèce tapée sans être choisie
		// n'a pas de jeton : la réponse posée à sa suite reste.
		const plantRemoved = (
			(box.entryTokens ?? '').includes('plant:') &&
			UtilOmnibox.getTokens(box).some(token => token.group === 'plant') === false &&
			box.entryPlant === undefined
		);

		// La variété et le calibre aussi, qui ne valent que pour elle.
		if(plantRemoved) {
			delete body.cultivation;
			delete body.all;
			box.qsa('.util-omnibox-token[data-group="cultivation"], .util-omnibox-token[data-group="variety"], .util-omnibox-token[data-group="harvestSize"]', token => token.remove());
		}

		// De même pour l'intervention d'un temps seul et la réponse qui la précisait, la série ou la catégorie où
		// l'ajouter, les jours où l'écrire, et pour « Toutes les séries » de la coche, qui n'a pas de jeton. Les
		// méthodes, le matériel et la description d'une intervention partent avec son action, et la phrase mise de
		// côté pendant que la description s'écrivait revient dans le champ.
		const objectRemoved = (
			(box.entryTokens ?? '').includes('object:') &&
			UtilOmnibox.getTokens(box).some(token => token.group === 'object') === false
		);

		if(objectRemoved) {
			if(body.describing !== undefined) {
				box.qs('.util-omnibox-input').value = body.phrase;
			}
			delete body.all;
			delete body.days;
			delete body.methods;
			delete body.tools;
			delete body.description;
			delete body.describing;
			delete body.phrase;
			delete body.chosen;
			['task', 'addCultivation', 'addNoSeries', 'category', 'day', 'method', 'tool', 'description'].forEach(group => {
				delete body[group];
				box.qsa('.util-omnibox-token[data-group="'+ group +'"]', token => token.remove());
			});
		}

		// Retiré, ou emporté avec l'action, le jeton de série rend l'espèce qu'il avait remplacée, et la question se
		// repose. Après les retraits : la série partie avec l'action laisserait sinon l'espèce cachée dans le préfixe.
		if(
			box.entryPlant !== undefined &&
			UtilOmnibox.getTokens(box).some(token => EntryField.getSeriesGroups().includes(token.group)) === false
		) {

			const {value, label, icon} = box.entryPlant;

			box.entryPlant = undefined;

			UtilOmnibox.addToken(box, 'plant', value, label, icon);

		}

		// Le préfixe se fait des jetons restés après ces retraits. L'espèce que le jeton de série a remplacée se
		// lit toujours : c'est d'elle que le serveur tire la question et la confirmation. Une durée part en minutes
		// et non par son libellé : « 1 h » suivi de la quantité tapée se lirait « 1 h 5 », une heure et cinq
		// minutes. La variété et le calibre partent par le mot que leur jeton porte, leur nom ou le mot-clé de la
		// part sans couple, que le libellé « Non spécifiée » ne dit pas, et l'unité par le mot que le serveur lit.
		body.prefix = UtilOmnibox.getTokens(box)
			.filter(token => ['intention', 'date', 'week', 'plant', 'object', 'line', 'duration', 'variety', 'harvestSize', 'unit'].includes(token.group))
			.map(token => EntryField.getPrefixWord(token))
			.concat(box.entryPlant === undefined ? [] : [box.entryPlant.label])
			.join(' ');

		box.entryTokens = EntryField.getSignature(box);

		box.dataset.suggestionsBody = JSON.stringify(body);

		// La mémoire de l'omnibox ne connaît que la frappe : à frappe égale, une réponse changée
		// ne redemanderait rien.
		box.omniboxLoaded = undefined;

		// Le dernier jeton retiré vide le champ sans frappe, et sans lecture : la question posée par celle d'avant
		// resterait sous la liste des gestes.
		if(UtilOmnibox.isIdle(box)) {
			EntryField.restorePlaceholder(box);
		}

		EntryField.setAside(box);

		UtilOmnibox.render(box);
		EntryField.sizeList(box);

	}

	/*
	 * Une réponse choisie, ce que la phrase a déjà dit passe en jetons et le champ se vide des mots qui l'ont dit
	 * (`EntryUi::getEntry()`) : le verbe tapé, en tête, puis l'objet, puis l'espèce qu'un temps lit après son
	 * action. Une série dit déjà l'espèce : son jeton prend la place de celui de l'espèce, que la boîte garde pour
	 * le préfixe et pour le rendre si on retire la série (`refresh()`). L'objet d'une récolte est cette espèce. Le
	 * reste de la frappe, une quantité ou un jour, reste la phrase à relire.
	 */
	static setSaid(box, kind) {

		const input = box.qs('.util-omnibox-input');
		const typingPrefix = box.entry?.typingPrefix ?? false;

		const verb = box.entry?.intention ?? null;

		if(verb !== null && box.qs('.util-omnibox-token[data-group="intention"]') === null) {
			const first = box.qs('.util-omnibox-token');
			const token = UtilOmnibox.addToken(box, 'intention', verb.value, verb.label);
			first?.before(token);
			input.value = EntryField.withoutPending(input.value, verb.named, typingPrefix);
		}

		const object = box.entry?.object ?? null;

		// L'espèce choisie dans la liste d'une récolte est son objet : son jeton, ou l'espèce que garde la série qui
		// l'a remplacé, le dit déjà, et un second jeton le redirait. L'id et le nom ensemble la reconnaissent, sans
		// confondre une intervention du temps avec une espèce de même id.
		const plants = UtilOmnibox.getTokens(box).filter(token => token.group === 'plant');

		if(box.entryPlant !== undefined) {
			plants.push(box.entryPlant);
		}

		if(
			kind !== 'cultivation' &&
			object !== null &&
			box.qs('.util-omnibox-token[data-group="object"]') === null &&
			plants.some(plant => plant.value === String(object.value) && plant.label === object.label) === false
		) {
			UtilOmnibox.addToken(box, 'object', String(object.value), object.label, object.icon ?? undefined);
			input.value = EntryField.withoutPending(input.value, object.named, typingPrefix);
		}

		const species = (kind === 'cultivation') ? object : (box.entry?.plant ?? null);
		const replaced = EntryField.getSeriesGroups().includes(kind);
		const plant = box.qs('.util-omnibox-token[data-group="plant"]');

		if(plant !== null) {

			if(replaced) {
				box.entryPlant = {value: plant.dataset.value, label: plant.dataset.label, icon: plant.dataset.icon};
				plant.remove();
			}

		} else if(species !== null && box.entryPlant === undefined) {

			if(replaced) {
				box.entryPlant = {value: String(species.value), label: species.label, icon: species.icon ?? undefined};
			} else {
				UtilOmnibox.addToken(box, 'plant', String(species.value), species.label, species.icon ?? undefined);
			}

			input.value = EntryField.withoutPending(input.value, species.named, typingPrefix);

		}

	}

	// Les réponses qui nomment une série, et disent donc l'espèce.
	static getSeriesGroups() {
		return ['cultivation', 'addCultivation'];
	}

	static getPrefixWord(token) {

		switch(token.group) {

			case 'duration' :
				return token.value +' min';

			case 'variety' :
			case 'harvestSize' :
			case 'unit' :
				return token.value;

			default :
				return token.label;

		}

	}

	static getSignature(box) {

		const signature = UtilOmnibox.getTokens(box).map(token => token.group +':'+ token.value);

		if(box.entryPlant !== undefined) {
			signature.push('plant:'+ box.entryPlant.value);
		}

		return signature.join(' ');

	}

	/*
	 * Pourquoi Entrée sans rien visé ne prend rien, par la clé de sa phrase dans `entrySay`, ou NULL quand elle prend la
	 * ligne qu'elle vise (`UtilOmnibox.getDefault()`). Devant plusieurs choix, l'ordre de la liste choisirait à la place
	 * de qui tape ; devant des noms proches seuls, qu'elle ne prend jamais (`EntryUi::getCloseResults()`), elle le dit
	 * aussi. Les choix repliés derrière « Voir les N autres » comptent : ils restent possibles. Une valeur retenue ne
	 * compte pas, `UtilOmnibox.enter()` l'écarte aussi : elle est déjà dans la phrase.
	 */
	static getEnterRefusal(box) {

		const choices = box.qsa('.util-omnibox-family:not(.util-omnibox-family-chips) .util-omnibox-item:not(.util-omnibox-more, .is-selected, [data-explicit])');

		if(choices.length > 1) {
			return 'several';
		}

		if(
			choices.length === 0 &&
			[...box.qsa('.util-omnibox-item[data-explicit]')].some(item => item.dataset.group === box.entrySay.closeGroup)
		) {
			return 'close';
		}

		return null;

	}

	/*
	 * Le texte tapé moins les mots en attente, que le serveur rend découpés et normalisés comme
	 * `EntryLib::split()` (minuscules, sans accents ni emoji, « d' » détaché, « 12kg » coupé) : chaque mot tapé
	 * est découpé de la même façon et les morceaux sont retrouvés en partant de la fin. Un mot tapé dont
	 * un morceau est retrouvé ne garde que ses autres morceaux, élision exceptée : « d'aub » part entier,
	 * « 12courg » laisse « 12 ».
	 * Sans mot en attente, rien : la lecture a compris chaque mot tapé, « vente » compris quand on choisit le
	 * client qu'il demande.
	 * La lecture rend les mots en attente sans leurs liaisons (`EntryLib::readText()`) : une liaison tapée entre
	 * deux mots retrouvés, ou derrière le dernier, part avec eux, « chou de b » et « chou de␠ » pour Chou de
	 * Bruxelles (HN-B67).
	 */
	static withoutPending(value, pending, typingPrefix) {

		const {words, pieces} = EntryField.matchPending(value, pending);

		const kept = words
			.map((word, index) => {
				const own = pieces.filter(piece => piece.index === index);
				return own.some(piece => piece.matched) ?
					own.filter(piece => piece.matched === false && piece.piece !== "d'").map(piece => piece.piece).join('') :
					word;
			})
			.filter(word => word !== '');

		// Un choix pose l'espace qui suit, pour que le mot d'après ne se colle pas au dernier. Pas derrière un
		// mot que la lecture n'a pris que pour un début (`typingPrefix`, `EntryLib::isTypingPrefix()`) et que
		// le choix laisse : l'espace en ferait un mot fini, et « 4 p » ne se lirait plus en pièces.
		const prefix = (
			typingPrefix &&
			/\s$/.test(value) === false &&
			pieces.some(piece => piece.index === words.length - 1 && piece.matched) === false
		);

		return kept.length === 0 ? '' : kept.join(' ') + (prefix ? '' : ' ');

	}

	/*
	 * Les mots tapés et leurs morceaux, ceux des mots en attente marqués (`withoutPending()`).
	 */
	static matchPending(value, pending) {

		const normalize = word => word.toLowerCase().normalize('NFD').replace(/\p{Mn}/gu, '').replace(/[\p{So}\p{Sk}\p{Cf}]/gu, ' ');

		const words = value.trim().split(/\s+/).filter(word => word !== '');
		const pieces = words.flatMap((word, index) => normalize(word)
			.replace(/[’‘]/g, "'")
			.replace(/^d'/, "d' ")
			.replace(/([0-9])([^0-9,.])/g, '$1 $2')
			.replace(/(\p{L}{3,})([0-9])/gu, '$1 $2')
			.split(' ')
			.filter(piece => piece !== '')
			.map(piece => ({piece, index, matched: false})));

		const remaining = (pending === null) ? [] : pending.split(' ');

		for(let position = pieces.length - 1; position >= 0 && remaining.length > 0; position--) {

			if(pieces[position].piece === remaining[remaining.length - 1]) {
				pieces[position].matched = true;
				remaining.pop();
			}

		}

		const matched = pieces.flatMap((piece, position) => piece.matched ? [position] : []);

		for(let position = matched[0] + 1; position < matched[matched.length - 1]; position++) {

			if(EntryField.links.includes(pieces[position].piece)) {
				pieces[position].matched = true;
			}

		}

		// Sans mot retrouvé, aucune liaison n'est à eux.
		const trailing = (matched.length === 0) ? [] : pieces.slice(matched[matched.length - 1] + 1);

		if(trailing.every(piece => EntryField.links.includes(piece.piece))) {
			trailing.forEach(piece => piece.matched = true);
		}

		return {words, pieces};

	}

	/*
	 * La ligne en cours de frappe, telle qu'elle est tapée : depuis son premier mot en attente, ce qui suit compris,
	 * sa quantité par exemple, ou à défaut ce que la lecture laisse au champ (`rest`). Une ligne complète n'en
	 * laisse rien, elle passe en jeton.
	 */
	static getTyping(box) {

		const pending = box.entry?.pending ?? null;

		if(pending === null) {
			return (box.entry?.rest ?? '').trim();
		}

		const {words, pieces} = EntryField.matchPending(box.qs('.util-omnibox-input').value, pending);
		const first = pieces.find(piece => piece.matched);

		return (first === undefined) ? '' : words.slice(first.index).join(' ');

	}

	/*
	 * Le produit choisi depuis le champ vide avant tout client, ou les articles d'une vente dont on a retiré le client
	 * (`held`), deviennent les lignes de la vente : leurs jetons passent derrière celui du client, dans leur ordre, et
	 * portent leur id jusqu'au serveur (`lines`). Un article validé le reste.
	 */
	static releaseHeld(box) {

		box.qsa('.util-omnibox-token[data-group="held"]', held => {

			held.remove();

			const token = UtilOmnibox.addToken(box, 'line', held.dataset.value, held.dataset.label, held.dataset.icon);

			if(held.classList.contains('is-done')) {
				token.classList.add('is-done');
			}

		});

	}

	/*
	 * Les produits choisis dans la liste qui attendent encore leur quantité. Ils suivent les lignes que la lecture
	 * redit en jetons (`setTokens()`), qui ne redit que des lignes entières : au-delà de leur nombre, un jeton est
	 * une ligne ouverte, et celui qu'une quantité tapée a complété est compté parmi elles. Ils quittent le champ avec
	 * ce qu'il faut pour les y reposer.
	 */
	static holdOpenLines(box) {

		const read = box.entry.tokens.filter(token => token.group === 'line').length;
		const held = [...box.querySelectorAll('.util-omnibox-token[data-group="line"]')].slice(read);

		held.forEach(token => token.remove());

		return held.map(token => ({value: token.dataset.value, label: token.dataset.label, icon: token.dataset.icon}));

	}

	static restoreOpenLines(box, held) {
		held.forEach(line => UtilOmnibox.addToken(box, 'line', line.value, line.label, line.icon));
	}

	static pick(box, item) {

		// La famille s'arrête au premier deux-points : la valeur d'une puce du couple est un nom, qui peut en porter.
		const [kind, ...rest] = item.dataset.value.split(':');
		const value = (rest.length === 0) ? undefined : rest.join(':');

		const label = item.dataset.label;
		const input = box.qs('.util-omnibox-input');

		// L'article se valide sur sa ligne, que la lecture suivante remplace par l'article validé, puis par les produits
		// suivants et « Valider la vente » : l'appui qui suit de près celui qui a validé le continue, et ne rouvre,
		// ne choisit ni n'écrit rien (`validateLine()`).
		if(Date.now() - (box.entryValidatedAt ?? 0) < EntryField.VALIDATE_DELAY) {
			return;
		}

		// Un geste pendant que la description s'écrit la note d'abord : la frappe redevient la phrase, que les gestes
		// lisent et changent. La ligne qui écrit l'emporte telle quelle (`entry.p.php`).
		if(kind !== 'write') {
			EntryField.noteDescription(box);
		}

		switch(kind) {

			// Le jeton remplace les mots qui l'ont fait proposer, « patate d » pour Patate douce : ce
			// qui était tapé à côté, une quantité par exemple, reste.
			// Un geste du champ vide (`EntryUi::getMenu()`) dit « Une récolte » dans la liste, et son
			// jeton dit le verbe, comme celui que la lecture propose.
			case 'intention' :
			case 'plant' :
			case 'object' :

				// Une intention qui lit des lignes redit la phrase en jetons (`setTokens()`), pour que l'objet
				// choisi vienne après elles dans la phrase relue. Il ouvre une ligne : son jeton en est une, et
				// porte son id jusqu'au serveur, que son nom ne départage pas toujours d'un autre.
				// Pendant une correction, le produit choisi prend la place de la ligne mise de côté, comme hors
				// correction il prend celle de la ligne commencée (`retype()`).
				if(kind === 'object' && (box.entry?.tokens ?? null) !== null) {
					if(box.entryRetyped !== undefined) {
						box.entryRetyped.typing = '';
						box.entryRetyped.held = [];
					}
					EntryField.validate(box);
					UtilOmnibox.addToken(box, 'line', value, label, item.dataset.icon);
					EntryField.refresh(box);
					break;
				}

				// Un objet ou une espèce répond à la phrase : ce qu'elle a déjà dit passe d'abord en jetons, l'action
				// tapée en entier devant l'espèce qu'elle demande (`setSaid()`).
				if(kind !== 'intention') {
					EntryField.setSaid(box, kind);
				}

				// Une intention choisie dans la liste d'une vignette porte, derrière sa clé, l'état que son libellé
				// promet (`IntentionUi::getVignetteStatus()`). La valeur d'une espèce ou d'un objet peut contenir
				// un deux-points et ne se découpe pas.
				const [token, status] = (kind === 'intention') ? value.split(':') : [value];

				UtilOmnibox.addToken(box, kind, token, ((kind === 'intention') ? EntryField.getIntentionToken(box, token) : null) ?? label, item.dataset.icon);
				input.value = EntryField.withoutPending(input.value, box.entry?.pending ?? null, box.entry?.typingPrefix ?? false);

				// Le produit choisi avant son client devient la ligne de la vente, derrière le client choisi.
				if(kind === 'object') {
					EntryField.releaseHeld(box);
				}

				EntryField.refresh(box, (status === undefined) ? {} : {status: status});
				break;

			// Ce que le champ vide a trouvé chez une intention que la phrase n'a pas prise (`EntryUi::getSearchResults()`) :
			// son choix pose le verbe de cette intention, puis ce qu'il désigne, à la place des mots qui l'ont cherché.
			// Un produit choisi avant son client attend sous son jeton (`held`), que le préfixe ne lit pas.
			case 'search' : {

				const [intention, kindSearched, ...valueSearched] = value.split(':');

				box.qs('.util-omnibox-token[data-group="intention"]')?.remove();
				UtilOmnibox.addToken(box, 'intention', intention, EntryField.getIntentionToken(box, intention) ?? intention);
				UtilOmnibox.addToken(box, kindSearched, valueSearched.join(':'), label, item.dataset.icon);

				input.value = EntryField.withoutPending(input.value, box.entry?.searched?.[intention] ?? null, box.entry?.typingPrefix ?? false);
				EntryField.refresh(box);
				break;

			}

			// « Encore » une série de l'espèce qui vient d'être écrite (`HarvestIntentionUi::getAgainResults()`) : la série
			// prend la place de l'espèce, que la boîte garde pour le préfixe, comme après la question des séries.
			case 'again' : {
				const [plant, cultivation] = value.split(':');
				box.entryPlant = {value: plant, label: item.dataset.token, icon: item.dataset.icon};
				UtilOmnibox.addToken(box, 'cultivation', cultivation, label, item.dataset.icon);
				EntryField.refresh(box);
				break;
			}

			// La réponse à la question voyage à part, portée par son jeton, après ce que la phrase a déjà dit
			// (`setSaid()`). Une puce de série, sous une série retenue (`HarvestIntentionUi::getSeriesResults()`),
			// répond de même et remplace le jeton d'une série choisie avant elle ; celle qui est allumée est déjà la
			// série de la phrase.
			case 'cultivation' :
				if(item.classList.contains('is-selected') === false) {
					box.qs('.util-omnibox-token[data-group="cultivation"]')?.remove();
					EntryField.setSaid(box, kind);
					UtilOmnibox.addToken(box, kind, value, label, item.dataset.icon, item.dataset.badge);
					EntryField.refresh(box);
				}
				break;

			// Les autres réponses aux questions, de même.
			case 'task' :
			case 'addCultivation' :
			case 'addNoSeries' :
			case 'category' :
				EntryField.setSaid(box, kind);
				UtilOmnibox.addToken(box, kind, value, label, item.dataset.icon, item.dataset.badge);
				EntryField.refresh(box);
				break;

			// Une puce de durée ajoute au temps déjà dit (`DurationComplementUi::getAdditionResults()`) ou le fait
			// avancer d'un pas, en plus ou en moins (`DurationComplementUi::getStepResults()`) : sa valeur est le
			// temps qu'elle donne, qui remplace le jeton ou la durée tapée, et son jeton le dit (`token`). Sous la
			// coche (`DoneIntentionUi::getResults()`), la phrase devient un temps.
			// Sa valeur est un total, calculé sur le temps de la phrase que la liste a lue : elle ne se prend que sur une
			// liste qui répond à la phrase du champ (`omniboxpick`).
			case 'duration' : {
				const named = box.entry?.complementsNamed?.duration ?? null;
				box.qs('.util-omnibox-token[data-group="duration"]')?.remove();
				if(named !== null) {
					input.value = EntryField.withoutPending(input.value, named, box.entry?.typingPrefix ?? false);
				}
				UtilOmnibox.addToken(box, 'duration', value, item.dataset.token);
				EntryField.refresh(box);
				break;
			}

			// Une puce qui tape son mot à la suite de la phrase, qui se relit : le colis ou l'unité d'une vente après
			// un nombre qui ne dit ni l'un ni l'autre, « 2 » devenant « 2 colis » ou « 2 kg ».
			case 'type' :
				EntryField.type(box, value +' ');
				EntryField.refresh(box);
				break;

			case 'all' :
				EntryField.refresh(box, {all: 1});
				break;

			// La coche de la même phrase, sous le temps (`DoneIntentionUi::getTimedResult()`).
			case 'timeDone' :
				EntryField.markDone(box, item.dataset.value.split(':').slice(1).join(':'));
				return;

			case 'completion' :
				EntryField.complete(box);
				break;

			case 'write' :
				EntryField.write(box);
				return;

			case 'validate' :
				EntryField.validateLine(box);
				break;

			// L'article rouvert part avec sa correction, et le champ revient à ce qu'il était avant elle, sans lui
			// (`clearTyping()` le rend à sa place).
			case 'remove' : {
				const retyped = box.entryRetyped;
				box.entryPadCurrent = null;
				if(retyped !== undefined) {
					box.entryRetyped = undefined;
					input.value = EntryField.withTyping('', retyped.typing);
					EntryField.restoreOpenLines(box, retyped.held);
				}
				EntryField.refresh(box);
				break;
			}

			// Un article validé se rouvre : les lignes encore tapées passent d'abord en jetons, pour que sa position
			// soit celle de son jeton, et la ligne en cours avec elles, que le geste vers une autre valide. Une ligne
			// commencée sans être complète, « poireau » tapé ou Poireau choisi dans la liste, attend que l'article
			// rouvert repasse en jeton (`retype()`).
			case 'line' : {
				const typing = EntryField.getTyping(box);
				const held = EntryField.holdOpenLines(box);
				const typingKept = EntryField.setTokens(box);
				const heldKept = EntryField.holdOpenLines(box);
				const typingAll = [typingKept, typing].filter(text => text !== '').join(' ');
				EntryField.retype(box, Number(value), typingAll, [...heldKept, ...held]);
				break;
			}

			// Un produit de la vente attend sa quantité (`SaleIntentionUi::getAwaitingResults()`) : rien ne s'écrit
			// sans elle, et un article validé ne s'y rouvre pas, le produit tapé n'ayant pas encore de jeton. Le geste
			// clôt le nombre en frappe, que la lecture laisse de côté tant qu'il peut encore changer : « 0 » pourrait
			// devenir « 0,5 » (`SaleIntentionLib::readQuantity()`), et se lit alors pour dire son refus.
			case 'awaiting' :
				if(/[0-9][.,]?$/.test(input.value)) {
					input.value += ' ';
					EntryField.refresh(box);
				}
				break;

			case 'date' :
				EntryField.date(box, value);
				break;

			// Un autre jour se dit avec le vocabulaire du champ (`DateComplementLib`) : « le 12 », « lundi ». Le jeton
			// du jour retenu reste en tête de la phrase jusqu'à ce que la frappe dise un autre jour (`load()`).
			// Sous une intention sans lignes, sans jetons à redire, le jour que la phrase disait part, et l'autre se tape
			// à sa place.
			case 'dateOther' :
				if((box.entry?.tokens ?? null) === null) {
					EntryField.unsay(box, ['date']);
					EntryField.type(box, 'le ');
				} else {
					input.value = EntryField.withTyping('', EntryField.setTokens(box)) +'le ';
				}
				EntryField.refresh(box);
				break;

			// La semaine d'une intervention à faire se pose en jeton, comme le jour d'une puce, et remplace le jour ou
			// la semaine que la phrase disait. Une autre semaine se tape par son numéro (« semaine 46 »,
			// `WeekComplementLib`).
			case 'week' :
				EntryField.unsay(box, ['date', 'week']);
				UtilOmnibox.addToken(box, 'week', value, label);
				EntryField.refresh(box);
				break;

			case 'weekOther' :
				EntryField.unsay(box, ['date', 'week']);
				EntryField.type(box, 'semaine ');
				EntryField.refresh(box);
				break;

			// L'état d'une intervention change ce qui la date, le jour d'une faite, la semaine d'une à faire : ce que la
			// phrase en disait part avec lui. Celui d'une vente laisse le jour, qui vaut pour les deux.
			case 'status' :
				if((box.entry?.tokens ?? null) === null) {
					EntryField.unsay(box, ['date', 'week']);
				}
				EntryField.refresh(box, {status: value});
				break;

			// La remise d'une vente, comme son état, voyage avec chaque lecture jusqu'à ce que la vente s'écrive ou perde
			// son client (`forgetChoices()`). Les mots qui la disaient dans la phrase partent avec la puce, que la phrase
			// sinon remplacerait.
			case 'discount' : {
				const named = box.entry?.complementsNamed?.discount ?? null;
				if(named !== null) {
					input.value = EntryField.withoutPending(input.value, named, box.entry?.typingPrefix ?? false);
				}
				EntryField.refresh(box, {discount: value});
				break;
			}

			// Une puce du couple ou d'unité devient un jeton, un par famille, et remplace ce qui disait déjà la famille,
			// son jeton ou ses mots tapés (« cœur de bœuf », « bottes »), comme le début de nom tapé qui l'a fait
			// proposer. La puce retenue, choisie de nouveau, se décoche : ce qui la disait part et la famille redevient
			// libre, l'unité revenant à celle de la semaine. Comme une réponse, la puce fait d'abord passer en jetons ce
			// que la phrase a déjà dit (`setSaid()`).
			case 'variety' :
			case 'harvestSize' :
			case 'unit' : {
				EntryField.setSaid(box, kind);
				const named = (kind === 'unit') ?
					(box.entry?.complementsNamed?.unit ?? null) :
					(box.entry?.couple?.named[kind] ?? null);
				box.qs('.util-omnibox-token[data-group="'+ kind +'"]')?.remove();
				if(named !== null) {
					input.value = EntryField.withoutPending(input.value, named, box.entry?.typingPrefix ?? false);
				}
				if(item.classList.contains('is-selected') === false) {
					UtilOmnibox.addToken(box, kind, value, label);
				}
				input.value = EntryField.withoutPending(input.value, box.entry?.pending ?? null, box.entry?.typingPrefix ?? false);
				EntryField.refresh(box);
				break;
			}

			// Une méthode ou un matériel d'une intervention s'ajoute aux autres, un jeton par puce, et se décoche en le
			// retirant.
			case 'method' :
			case 'tool' : {
				EntryField.setSaid(box, kind);
				EntryField.choose(box, kind);
				const token = box.qs('.util-omnibox-token[data-group="'+ kind +'"][data-value="'+ value +'"]');
				if(token === null) {
					UtilOmnibox.addToken(box, kind, value, label);
				} else {
					token.remove();
				}
				EntryField.refresh(box);
				break;
			}

			// La description d'une intervention s'écrit dans le champ : la phrase que la frappe portait est mise de côté,
			// et la description déjà notée revient pour qu'on la reprenne. Entrée, ou la même ligne, la note
			// (`noteDescription()`, plus haut).
			case 'describe' : {
				EntryField.setSaid(box, kind);
				EntryField.choose(box, 'description');
				const token = box.qs('.util-omnibox-token[data-group="description"]');
				const phrase = input.value;
				input.value = token?.dataset.value ?? item.dataset.token;
				token?.remove();
				EntryField.refresh(box, {describing: 1, phrase: phrase});
				break;
			}

			case 'description' :
				EntryField.refresh(box);
				break;

			// Une puce de jour s'ajoute aux autres, un jeton par jour, et se décoche en le retirant. Celle du jour que
			// la phrase tape n'a pas de jeton : elle reste cochée tant que la phrase le dit. Aujourd'hui, coché sans
			// jeton quand la phrase ne tape aucun jour, n'est qu'un défaut que la première puce choisie remplace :
			// choisi, il prend un jeton comme les autres, et le résultat ne dépend pas de l'ordre des choix.
			case 'day' : {
				EntryField.setSaid(box, kind);
				const chosen = UtilOmnibox.getTokens(box).some(token => token.group === 'day' && token.value === value);
				const typed = (box.entry?.complementsNamed?.date ?? null) !== null;
				if(chosen) {
					box.qs('.util-omnibox-token[data-group="day"][data-value="'+ value +'"]')?.remove();
				} else if(item.classList.contains('is-selected') === false || typed === false) {
					UtilOmnibox.addToken(box, 'day', value, label);
				}
				input.value = EntryField.withoutPending(input.value, box.entry?.pending ?? null, box.entry?.typingPrefix ?? false);
				EntryField.refresh(box);
				break;
			}

			// Une puce « Par » remplace la personne choisie avant elle, et « Vous », sans id, la retire : le temps de qui
			// saisit n'a pas de jeton (`TimeIntentionUi::getUserResults()`).
			case 'user' : {
				EntryField.setSaid(box, kind);
				box.qsa('.util-omnibox-token[data-group="user"]', token => token.remove());
				if(value !== '') {
					UtilOmnibox.addToken(box, 'user', value, item.dataset.token);
				}
				input.value = EntryField.withoutPending(input.value, box.entry?.pending ?? null, box.entry?.typingPrefix ?? false);
				EntryField.refresh(box);
				break;
			}

		}

		input.focus();

	}

	/*
	 * La première puce touchée d'une famille, méthodes, matériel ou description, fait passer en jetons ce que la liste
	 * en montre retenu, ce que porte l'intervention cochée : les jetons en disent ensuite le tout, et une puce
	 * décochée est une puce retirée (`chosen`, `DoneIntentionLib::getDetailProperties()`). La description revient dans
	 * le champ par sa ligne (`describe`).
	 */
	static choose(box, kind) {

		if(EntryField.getChosen(box).includes(kind)) {
			return;
		}

		box.qsa('.util-omnibox-item.is-selected[data-group]', item => {

			const [group, ...rest] = item.dataset.value.split(':');
			const value = rest.join(':');

			if(group === kind && box.qs('.util-omnibox-token[data-group="'+ kind +'"][data-value="'+ value +'"]') === null) {
				UtilOmnibox.addToken(box, kind, value, item.dataset.label);
			}

		});

		EntryField.unfold(box, kind);

	}

	/*
	 * La famille entre dans celles que la personne a touchées, sans que ses puces retenues passent en jetons : c'est
	 * tout ce que « Par » ouvert demande, sa personne retenue ayant déjà son jeton et qui saisit n'en ayant pas
	 * (`TimeIntentionUi::getUserResults()`).
	 */
	static unfold(box, kind) {

		const chosen = EntryField.getChosen(box);

		if(chosen.includes(kind)) {
			return;
		}

		const body = EntryField.getBody(box);

		body.chosen = [...chosen, kind].join(',');

		box.dataset.suggestionsBody = JSON.stringify(body);

	}

	static getChosen(box) {
		return (EntryField.getBody(box).chosen ?? '').split(',').filter(group => group !== '');
	}

	/*
	 * La description en cours d'écriture passe en jeton, et la phrase mise de côté revient dans le champ. Une
	 * description vide n'en pose pas. Hors de l'écriture d'une description, rien.
	 */
	static noteDescription(box) {

		const body = EntryField.getBody(box);

		if(body.describing === undefined) {
			return;
		}

		const input = box.qs('.util-omnibox-input');
		const description = input.value.trim();

		if(description !== '') {
			UtilOmnibox.addToken(box, 'description', description, description);
		}

		input.value = body.phrase;

		delete body.describing;
		delete body.phrase;

		box.dataset.suggestionsBody = JSON.stringify(body);

	}

	// L'état et la remise choisis en puce valent pour une vente : la phrase suivante repart de ceux par défaut.
	static forgetChoices(box) {

		const body = EntryField.getBody(box);

		delete body.status;
		delete body.discount;

		box.dataset.suggestionsBody = JSON.stringify(body);

	}

	/*
	 * La ligne en cours passe en jeton, comme `validate()`, et l'heure où la lecture qui suit arrive est notée par
	 * `load()` : c'est elle qui remplace la ligne validée, et un appui qui la suit de près continue celui qui a
	 * validé (`pick()`). Une Entrée tapée pendant la lecture attend sa réponse (`UtilOmnibox.afterRead()`), que `load()`
	 * reçoit avant elle : l'heure ne peut donc pas se noter dans une attente, que cette Entrée remplacerait.
	 */
	static validateLine(box) {

		EntryField.validate(box);
		EntryField.refresh(box);

		box.entryValidating = true;

	}

	/*
	 * Les lignes complètes passent en jetons validés (`setTokens()`), la ligne en cours comprise, et le champ ne
	 * garde que ce qui les suit.
	 */
	static validate(box) {

		const typing = EntryField.setTokens(box);

		box.qs('.util-omnibox-input').value = EntryField.withTyping(box.entry.rest, typing);

	}

	// Ce que la lecture laisse au champ, suivi de la ligne mise de côté par un article rouvert (`retype()`).
	static withTyping(value, typing) {
		return (typing === '') ? value : value + typing +' ';
	}

	/*
	 * Un article choisi dans la vente revient dans le champ, sous le libellé de son jeton, pour qu'on en retape
	 * la quantité, qui est sélectionnée. Il est relu après les autres et passe donc en dernier. Un article encore
	 * tapé n'a pas de jeton : il est déjà dans le champ.
	 * Seul dans le champ, il se relit sans la ligne qu'on tapait (`typing`, `held` pour un produit choisi), qui
	 * l'aurait suivi ou précédé dans la phrase : elle revient quand il repasse en jeton (`setTokens()`), ou que la
	 * croix l'y remet.
	 */
	static retype(box, position, typing, held) {

		const token = [...box.querySelectorAll('.util-omnibox-token[data-group="line"]')][position];

		if(token === undefined) {
			return;
		}

		const input = box.qs('.util-omnibox-input');
		const label = token.dataset.label;

		input.value = label;

		// Ses cases reviennent au pavé avec lui, et partent avec sa correction (`setTokens()`).
		box.entryPadCurrent = (token.dataset.entryKeypad === undefined) ? null : JSON.parse(token.dataset.entryKeypad);

		// Le jeton est gardé hors du champ avec celui qui le suit, pour que la croix le rende à sa place
		// (`restoreRetyped()`), jusqu'à ce que la phrase repasse en jetons, sa correction avec elle (`setTokens()`). Un
		// jeton et non un rang : le retrait du client décale tous les rangs.
		const tokens = [...box.querySelectorAll('.util-omnibox-token')];
		box.entryRetyped = {token: token, next: tokens[tokens.indexOf(token) + 1] ?? null, typing: typing, held: held};

		token.remove();

		// La quantité est le dernier nombre du libellé (`SaleIntentionUi::getLineLabel()`) : le nom du produit peut
		// en porter, l'unité jamais.
		const quantity = [...label.matchAll(/\d+(?:,\d+)?/g)].pop();

		if(quantity !== undefined) {
			input.setSelectionRange(quantity.index, quantity.index + quantity[0].length);
		}

		EntryField.refresh(box);

	}

	/*
	 * Le jour d'une puce : son jeton en tête, comme celui que `reset()` repose, ou aucun pour
	 * aujourd'hui. Un jour encore tapé (« le 12 ») passe d'abord en jeton, pour être remplacé lui aussi. Une
	 * intention sans lignes n'a pas de jetons à redire : ce que la phrase a déjà dit y passe en jetons
	 * (`setSaid()`), et le jour tapé s'efface du champ.
	 */
	static date(box, label) {

		const input = box.qs('.util-omnibox-input');

		if(box.entry.tokens === null) {
			EntryField.unsay(box, ['date']);
		} else {
			EntryField.validate(box);
			box.qsa('.util-omnibox-token[data-group="date"]', token => token.remove());
		}

		if(label !== '') {

			const first = box.qs('.util-omnibox-token');
			const token = UtilOmnibox.addToken(box, 'date', label, label);

			first?.before(token);

		}

		EntryField.refresh(box);

	}

	/*
	 * Ce que la phrase dit de ces compléments part, jetons comme mots tapés, pour qu'une puce le dise à sa place.
	 * Le reste de ce qu'elle a déjà dit passe d'abord en jetons (`setSaid()`). Le groupe d'un jeton est le nom du
	 * complément qu'il dit.
	 */
	static unsay(box, complements) {

		const input = box.qs('.util-omnibox-input');

		EntryField.setSaid(box, complements[0]);

		complements.forEach(complement => {

			const named = box.entry?.complementsNamed?.[complement] ?? null;

			if(named !== null) {
				input.value = EntryField.withoutPending(input.value, named, box.entry?.typingPrefix ?? false);
			}

			box.qsa('.util-omnibox-token[data-group="'+ complement +'"]', token => token.remove());

		});

	}

	// Le début d'un complément à finir de taper, après ce qui reste de la frappe.
	static type(box, words) {

		const input = box.qs('.util-omnibox-input');

		input.value = (input.value.trim() === '') ? words : input.value.trim() +' '+ words;

	}

	/*
	 * Le temps et la coche d'un même geste (lot S4c) : le verbe de la coche se pose en jeton, en tête comme le
	 * dit la phrase, et la phrase relue par le serveur est celle de la coche. `step` vaut `write:<verbe>`, qui
	 * écrit aussitôt, ou `ask:<verbe>`, qui relit la phrase pour que la coche pose sa question.
	 */
	static markDone(box, step) {

		const [action, verb] = step.split(':');

		const first = box.qs('.util-omnibox-token');
		const token = UtilOmnibox.addToken(box, 'intention', 'done', verb);

		first?.before(token);

		// Le préfixe de l'écriture est celui que pose la lecture (`refresh()`), avec le verbe avant. L'écriture
		// part sans attendre la réponse de cette lecture, que le serveur refait de toute façon : elle n'a rien
		// à montrer avant, et l'attendre la ferait dépendre de l'ordre des réponses.
		EntryField.refresh(box);

		if(action === 'write') {
			EntryField.send(box);
		} else {
			box.qs('.util-omnibox-input').focus();
		}

	}

	/*
	 * L'écriture ne recharge pas la page : la réponse pose la pastille de la récolte, avec son lien
	 * « Annuler », puis, sur l'accueil, réécrit les blocs qu'elle touche (`entry.v.php`). Le champ
	 * reste ouvert et repart vide pour la saisie suivante. Refusée, la saisie
	 * reste sous les yeux : `Ajax.Query` résout aussi une réponse en erreur, seule l'écriture porte
	 * `written`. `entryWrite` dit l'écriture aux écrans que la réponse ne réécrit pas : émis depuis le
	 * champ qui a écrit, il remonte jusqu'au document, et la case d'un jour de récolte s'y retrouve.
	 *
	 * La pastille part du champ qui écrit (`EntryUi::TOAST_FROM`), que la page ne départage pas sans
	 * `data-entry-sending` quand elle en porte plusieurs.
	 *
	 * Une lecture en cours passe devant : sa réponse, arrivée après l'écriture, reposerait sous un
	 * champ remis à zéro la liste et la consigne de la saisie qu'on vient d'enregistrer.
	 */
	static write(box) {
		UtilOmnibox.afterRead(box, () => EntryField.send(box));
	}

	static send(box) {

		const body = new URLSearchParams(EntryField.getBody(box));
		const input = box.qs('.util-omnibox-input');
		const sent = input.value;

		body.set('query', sent);

		EntryField.setContext(body);

		box.dataset.entrySending = '';

		new Ajax.Query(box)
			.url('/entry/entry:doWrite')
			.body(body)
			.fetch()
			.then(json => {

				if(json.written === true) {

					// Comme effacer, écrire est une étape de la saisie : on reste dans le champ, que le clic sur la ligne
					// qui écrit lui a pris, sauf si le focus est allé ailleurs pendant l'écriture. Le focus passe avant
					// `reset()`, qui règle la liste que son `focusin` rouvre.
					if(document.activeElement === document.body || box.contains(document.activeElement)) {
						input.focus();
					}

					// Le champ ne vide que la phrase envoyée : ce qui s'est tapé pendant l'écriture est la saisie
					// suivante, qui se relit une fois le champ remis au départ.
					// Une Entrée tapée sur cette suite attend sa lecture avec la frappe qu'elle retient : elle porte
					// sur la suite et non sur la phrase envoyée, et se rejoue donc sur le champ remis au départ.
					const typed = EntryField.getTypedSince(sent, input.value);
					const waiting = UtilOmnibox.takeAfterRead(box);

					EntryField.reset(box, json.date, json.user, json.intention, json.again);
					EntryField.makeToastRoom(box);
					box.dispatchEvent(new CustomEvent('entryWrite', {detail: json.event, bubbles: true}));

					if(typed !== '') {
						input.value = typed;
						input.dispatchEvent(new Event('input', {bubbles: true}));
						UtilOmnibox.replay(box, waiting);
					} else {
						// Le verbe resté en jeton propose ses objets, comme quand un geste le pose.
						EntryField.refresh(box);
					}
				}

			}, () => EntryField.lost(EntryField.getLostWrite(box), box))
			.finally(() => delete box.dataset.entrySending);

	}

	/*
	 * Ce que le champ porte de plus que la phrase envoyée : la suite tapée derrière elle, ou tout le texte quand
	 * il l'a remplacée. Une phrase seulement raccourcie n'a rien de neuf.
	 */
	static getTypedSince(sent, value) {

		if(value.startsWith(sent)) {
			return value.slice(sent.length).trimStart();
		}

		return sent.startsWith(value) ? '' : value;

	}

	/*
	 * Le message d'une écriture sans réponse lisible, relevé sur l'enveloppe du champ (`init()`).
	 */
	static getLostWrite(box) {
		return box.entryLostWrite;
	}

	/*
	 * « Annuler » sur la pastille d'une écriture (`EntryUi::getUndo()`). Il passe par ici plutôt que par
	 * `data-ajax` pour que son échec soit traité comme celui de l'écriture (`lost()`). La pastille,
	 * figée par le clic, part à la réponse, quelle qu'elle soit : la requête porte sur son lien, qui doit
	 * rester dans le document pour qu'un refus s'y affiche.
	 *
	 * La pastille est un enfant de `body` et survit à une navigation ajax, qui ne remplace que `main` :
	 * les blocs de l'accueil se lisent donc sur la page affichée au clic, comme à l'écriture, et non
	 * sur le lien (`setContext()`). L'adresse est celle de l'intention qui annule, que le lien porte
	 * (`IntentionUi::getCancelUrl()`).
	 */
	static cancel(link) {

		const body = new URLSearchParams();
		const toast = link.closest('.util-toast');

		link.post(body);

		EntryField.setContext(body);

		new Ajax.Query(link)
			.url(link.dataset.entryCancel)
			.body(body)
			.fetch()
			.then(
				json => {
					Lime.Alert.hideToast(toast, false);
					if(json.cancelled !== undefined) {
						EntryField.forgetReads();
						document.dispatchEvent(new CustomEvent('entryCancel', {detail: json.cancelled}));
					}
				},
				() => {
					Lime.Alert.hideToast(toast, false);
					EntryField.lost(link.dataset.lost);
				}
			);

	}

	/*
	 * Au plein écran du téléphone, la pastille de l'écriture se pose en haut de l'écran, sur la tête de la liste, où
	 * se lit la suite qu'elle propose (« Encore … »). Le plein écran descend sous la pastille, et garde cette place
	 * jusqu'au geste suivant, qui change la liste de toute façon : rendue au départ de la pastille, elle ferait
	 * remonter la liste sous le doigt.
	 */
	static makeToastRoom(box) {

		const stack = qs('body > .util-toast-stack');

		if(UtilOmnibox.isFullscreenBottom(box) === false || stack === null) {
			return;
		}

		const wrapper = box.closest('.util-omnibox-wrapper-bottom');

		wrapper.style.paddingTop = stack.getBoundingClientRect().bottom +'px';

		box.removeEventListener('input', EntryField.freeToastRoom);
		box.removeEventListener('omniboxpick', EntryField.freeToastRoom);

		box.addEventListener('input', EntryField.freeToastRoom, {once: true});
		box.addEventListener('omniboxpick', EntryField.freeToastRoom, {once: true});

	}

	static freeToastRoom(e) {

		const box = e.currentTarget;

		box.removeEventListener('input', EntryField.freeToastRoom);
		box.removeEventListener('omniboxpick', EntryField.freeToastRoom);

		box.closest('.util-omnibox-wrapper-bottom')?.style.removeProperty('padding-top');

	}

	/*
	 * Une annulation change ce que les champs de la page lisent, le total du jour d'une série ou l'intervention remise
	 * à faire, sans changer leur phrase : la mémoire de l'omnibox, qui ne connaît que la frappe, rendrait la liste
	 * d'avant. Un champ dont la liste est sous les yeux relit sa phrase tout de suite, les autres à leur ouverture.
	 */
	static forgetReads() {

		qsa('.entry-field', box => {

			UtilOmnibox.forgetRead(box);

			if(box.qs('.util-omnibox-list.is-open') !== null || UtilOmnibox.isFullscreenBottom(box)) {
				UtilOmnibox.render(box);
			}

		});

	}

	/*
	 * Une réponse illisible : une erreur levée par le serveur, qu'`Ajax.Query` rejette parce qu'elle
	 * n'est pas du JSON, ou le réseau coupé. Le cadriciel rend la vue après le COMMIT : la base a donc
	 * pu valider ce que l'écran n'a pas montré (cas vu le 2026-09-28, 90 kg écrits et la réponse en
	 * erreur). Revalider la même phrase l'écrirait deux fois.
	 *
	 * Le champ est vidé tout de suite, pour qu'Entrée ne puisse rien renvoyer même si le rechargement
	 * échoue à son tour. La page est ensuite rechargée, sans entrée d'historique, pour montrer ce
	 * que la base porte, et le bandeau d'erreur dit que la demande a pu passer. Une annulation n'a pas de
	 * champ à vider.
	 *
	 * Le plein écran du bas, ouvert par l'écriture ou derrière la pastille d'une annulation, couvrirait la page
	 * à vérifier : il se referme d'abord. Sa fermeture restaure le défilement de la page une fois l'historique
	 * dépilé (`UtilOmnibox.closeFullscreen()`), et le rechargement attend ce défilement pour ne pas être déplacé.
	 */
	static lost(message, box = null) {

		if(box !== null) {
			EntryField.reset(box);
		}

		const menu = qs('#entry-omnibox');
		const closed = (menu !== null) ? UtilOmnibox.closeFullscreen(menu) : Promise.resolve();

		closed.then(() => {
			new Ajax.Navigation(document.body)
				.url(location.href)
				.skipHistory()
				.fetch()
				.then(() => Lime.Alert.showStaticError(message.encode()));
		});

	}

	/*
	 * L'accueil dit les blocs qu'il montre (`EntryUi::getHomeContext()`) : le serveur en rend ce qui change.
	 * Ailleurs, il ne rend que la pastille.
	 */
	static setContext(body) {

		const context = qs('#entry-context');

		if(context === null) {
			return;
		}

		// Les blocs se lisent sur la page au moment de poster : une réponse précédente a pu en retirer ou en
		// ajouter. Le préfixe de leur id vient du serveur, qui le pose.
		if(context.dataset.origin !== undefined) {

			const prefix = context.dataset.block;

			body.set('origin', context.dataset.origin);
			body.set('blocks', Array.from(document.querySelectorAll('[id^="'+ prefix +'"]'), node => node.id.substring(prefix.length)).join(','));

		}

	}

	/*
	 * Ce que la lecture rend pour l'écran.
	 */
	static load(box, entry) {

		box.entry = entry;

		if(box.entryValidating === true) {
			box.entryValidatedAt = Date.now();
			delete box.entryValidating;
		}

		// Une réponse que la lecture n'a pas retenue (l'espèce ou l'action tapée a changé) ne reste pas
		// affichée au-dessus d'une confirmation qui porte sur une autre culture ou une autre intervention.
		const dropped = UtilOmnibox.getTokens(box).filter(token => (
			(token.group === 'cultivation' && String(entry.cultivation) !== token.value) ||
			(token.group === 'task' && String(entry.task) !== token.value) ||
			(token.group === 'addCultivation' && String(entry.addCultivation) !== token.value) ||
			(token.group === 'addNoSeries' && String(entry.addNoSeries) !== token.value)
		));

		if(dropped.length > 0) {
			dropped.forEach(token => box.qs('.util-omnibox-token[data-group="'+ token.group +'"]').remove());
			EntryField.refresh(box);
			return;
		}

		// De même pour un jour ajouté par sa puce que l'écriture écarte, quand la phrase dit un jour d'une autre
		// semaine : il ne reviendrait pas en douce quand elle cesse de le dire (`IntentionUi::getDays()`).
		const daysDropped = (entry.days === null) ? [] : [...box.qsa('.util-omnibox-token[data-group="day"]')].filter(token => entry.days.includes(token.dataset.value) === false);

		if(daysDropped.length > 0) {
			daysDropped.forEach(token => token.remove());
			EntryField.refresh(box);
			return;
		}

		// De même pour la personne d'une puce « Par » que la lecture ne retient pas : une intention qui n'écrit que le
		// temps de qui saisit, ou une semaine où elle n'est plus dans l'équipe (`TimeIntentionLib::resolveUser()`). Tant
		// que la lecture ne sait pas encore à qui va le temps (`user` à `null`), le jeton attend.
		const usersDropped = (entry.user === null) ? [] : [...box.qsa('.util-omnibox-token[data-group="user"]')].filter(token => token.dataset.value !== String(entry.user));

		if(usersDropped.length > 0) {
			usersDropped.forEach(token => token.remove());
			EntryField.refresh(box);
			return;
		}

		// De même pour le jeton du jour qu'une puce a posé, dès que la frappe dit un autre jour : le champ ne montre
		// que celui qui s'écrira, et la phrase relue sans lui ne le garde pas en douce. Le jeton d'une puce porte le
		// libellé pour valeur, celui de la lecture la date : les deux se comparent par le libellé. Une lecture sans
		// lignes ne rend pas de jetons (`EntryUi::getEntry()`) : sous une intention sans lignes, `date()` retire lui-même le jour.
		if(entry.step === 'write' && entry.tokens !== null) {

			const date = entry.tokens.find(token => token.group === 'date');
			const dateDropped = [...box.qsa('.util-omnibox-token[data-group="date"]')].filter(token => token.dataset.label !== date?.label);

			if(dateDropped.length > 0) {
				dateDropped.forEach(token => token.remove());
				EntryField.refresh(box);
				return;
			}

		}

		// Le client tapé jusqu'à ce que la lecture le nomme répond comme celui qu'on choisit dans la liste : le produit
		// choisi avant lui devient la ligne de la vente, derrière son jeton (`releaseHeld()`). Sans cela, la phrase
		// relue sans le produit en attente ferait prendre à Entrée le premier produit que la quantité tapée propose.
		if((entry.object ?? null) !== null && box.qs('.util-omnibox-token[data-group="held"]') !== null) {
			EntryField.setSaid(box, 'object');
			EntryField.releaseHeld(box);
			EntryField.refresh(box);
			return;
		}

		// Sans objet, la phrase n'est plus la vente pour laquelle l'état et la remise ont été choisis.
		if(['intention', 'object'].includes(entry.step)) {
			EntryField.forgetChoices(box);
		}

		EntryField.setCompletion(box, entry.completion, entry.hint);

		if(entry.receiptKept === false) {
			EntryField.setReceipt(box, entry.receipt);
		}

		EntryField.setPad(box, entry.pad);

		box.qs('.util-omnibox-input').placeholder = entry.placeholder;

		// Un jeton posé ou retiré liste fermée n'a pas pu se mesurer : la liste que la réponse rouvre se mesure ici,
		// une fois, et les lectures suivantes à jetons égaux ne mesurent plus rien.
		if(box.entryListTokens !== EntryField.getSignature(box)) {
			EntryField.sizeList(box);
		}

		// Une case tient sur une ligne, et la piste de ses jetons défile quand ils ne laissent plus de place au texte
		// (`util-omnibox-scroll`) : celui que la lecture vient de poser le repousse alors au-delà du bord, et c'est là
		// que la frappe reprend. Le champ du menu passe à la ligne et ne défile pas. Le texte indicatif de la lecture
		// change sans frappe : sous Firefox, la largeur de la case le suit par `size`.
		if(box.classList.contains('util-omnibox-scroll')) {

			UtilOmnibox.sizeInput(box.qs('.util-omnibox-input'));

			const track = box.qs('.util-omnibox-track');
			track.scrollLeft = track.scrollWidth;

		}

	}

	/*
	 * Le ticket de la phrase (`IntentionUi::getReceipt()`), `null` pour le cacher. Ses lignes se comparent à celles
	 * d'avant, chacune par son produit et sa quantité : celle qui vient d'arriver s'allume. Un ticket qui apparaît
	 * n'allume rien, tout y serait neuf. Changé, il montre sa dernière ligne, la plus récente.
	 */
	static setReceipt(box, html) {

		const receipt = EntryField.getReceipt(box, html !== null);

		if(receipt === null || receipt.entryHtml === html) {
			return;
		}

		const before = receipt.hidden ? null : [...receipt.qsa('[data-entry-receipt]')].map(row => row.dataset.entryReceipt);

		receipt.entryHtml = html;
		receipt.hidden = (html === null);
		receipt.innerHTML = html ?? '';

		EntryField.placeReceipt(box, receipt);

		if(html !== null) {
			EntryField.showReceiptLast(receipt);
		}

		if(before === null) {
			return;
		}

		const added = [...receipt.qsa('[data-entry-receipt]')].filter(row => {

			const index = before.indexOf(row.dataset.entryReceipt);

			if(index === -1) {
				return true;
			}

			before.splice(index, 1);
			return false;

		});

		if(added.length > 0) {
			added.forEach(row => MainJuiciness.flash(row, 'success'));
		}

		// La feuille fermée ne montre pas la ligne qui arrive : le bouton qui la compte s'allume à sa place.
		const opener = receipt.qs(':scope > .entry-receipt-opener');

		if(added.length > 0 && opener !== null && EntryField.isReceiptOpen(receipt) === false) {
			MainJuiciness.flash(opener, 'success');
		}

	}

	/*
	 * Le ticket se pose dans la place à côté de la liste (`EntryUi::getMenu()`, `aside`), au-dessus du bouton qui
	 * écrit : à droite de la liste dans le déroulant du « + », entre la liste et le champ au plein écran du téléphone,
	 * où la place suit le champ dans l'enveloppe (`UtilOmnibox.openFullscreen()`). Il s'y crée au premier ticket.
	 */
	static getReceipt(box, create) {

		const place = box.qs(':scope > .util-omnibox-aside');

		if(place === null) {
			return null;
		}

		let receipt = place.qs(':scope > .entry-receipt');

		if(receipt === null && create) {

			receipt = document.createElement('div');
			receipt.className = 'entry-receipt';
			receipt.hidden = true;

			// Le clavier qui se lève ou se baisse change la place du ticket sans rien lui rendre : il retrouve sa
			// dernière ligne à chaque hauteur.
			new ResizeObserver(() => {
				if(receipt.hidden === false) {
					EntryField.showReceiptLast(receipt);
				}
			}).observe(receipt);

			place.prepend(receipt);

		}

		return receipt;

	}

	/*
	 * Au plein écran du téléphone, le ticket qui porte son bouton (`SaleIntentionUi::getReceipt()`) ne prend pas la
	 * hauteur de la liste : il passe dans le corps de sa feuille, fermée, et le bouton se range à gauche de celui qui
	 * écrit (`util-omnibox-beside`). La feuille ouverte le reste d'une lecture à l'autre, que chaque article ajouté ou
	 * corrigé refait. Ailleurs, le ticket reste à côté de la liste et le bouton ne se montre pas (entry.css).
	 */
	static placeReceipt(box, receipt) {

		const sheet = receipt.qs(':scope > #entry-receipt-sheet');
		const placed = (sheet !== null && UtilOmnibox.isFullscreenBottom(box));

		receipt.classList.toggle('util-omnibox-beside', placed && receipt.qs(':scope > .entry-receipt-opener') !== null);

		if(placed === false) {
			receipt.entryOpen = false;
			return;
		}

		sheet.qs('.util-sheet-body').append(receipt.qs(':scope > .entry-receipt-ticket'));

		if(receipt.entryOpen === true) {
			EntryField.openReceipt(receipt);
		}

	}

	static isReceiptOpen(receipt) {
		return receipt.qs(':scope > #entry-receipt-sheet:not([hidden])') !== null;
	}

	/*
	 * Comme le bon de l'étal (`SellingStall.openTicket()`), la feuille s'arrête au-dessus de la rangée du bouton, qui
	 * reste en vue et la referme : sa hauteur se mesure à l'ouverture, et le clavier qui se lève ou se baisse la déplace
	 * (`followReceipt()`). Elle passe au-dessus du plein écran, comme toute couche qui s'ouvre sur lui, qui couvre déjà
	 * la page : `util-sheet-open` n'a rien à y bloquer, et le plein écran quitté par le retour ne le laisse pas en place.
	 */
	static openReceipt(receipt) {

		const sheet = receipt.qs(':scope > #entry-receipt-sheet');
		const opener = receipt.qs(':scope > .entry-receipt-opener');

		if(sheet === null || opener === null) {
			EntryField.closeReceipt(receipt);
			return;
		}

		receipt.entryOpen = true;

		sheet.style.zIndex = Lime.getZIndex();
		sheet.hidden = false;

		opener.classList.add('active');

		EntryField.followReceipt(receipt);
		EntryField.showReceiptLast(receipt);

	}

	static closeReceipt(receipt) {

		receipt.entryOpen = false;

		const sheet = receipt.qs(':scope > #entry-receipt-sheet');

		if(sheet !== null) {
			sheet.hidden = true;
		}

		receipt.qs(':scope > .entry-receipt-opener')?.classList.remove('active');

	}

	static followReceipt(receipt) {

		if(EntryField.isReceiptOpen(receipt) === false) {
			return;
		}

		const top = receipt.qs(':scope > .entry-receipt-opener').getBoundingClientRect().top;

		receipt.qs(':scope > #entry-receipt-sheet').style.setProperty('--entry-receipt-bottom', (window.innerHeight - top) +'px');

	}

	/*
	 * Un ticket plus haut que la place qu'on lui cède défile jusqu'à sa dernière ligne d'article, la plus récente,
	 * entière au-dessus du total, qui reste au bas du ticket (entry.css).
	 */
	static showReceiptLast(receipt) {

		const ticket = receipt.qs('.entry-receipt-ticket');
		const lines = ticket.qsa('[data-entry-receipt]');

		if(lines.length === 0) {
			return;
		}

		const line = lines[lines.length - 1].getBoundingClientRect();
		const total = ticket.qs('.util-basket-total').getBoundingClientRect();

		// Dans la feuille du panier, le ticket suit sa hauteur, et c'est le corps de la feuille qui défile.
		const scroller = ticket.closest('.util-sheet-body') ?? ticket;

		scroller.scrollTop += Math.max(0, line.bottom - total.top);

	}

	/*
	 * Le pavé de l'article en cours (`SaleIntentionUi::getPad()`), `null` sans article à compter. Le champ le garde tant
	 * que la ligne est la même et que la personne écrit dans ses cases : la lecture qu'elles relancent n'y change que les
	 * refus, qu'elle dit sous leur case, et aucune réponse n'écrase une case en cours de saisie. Ailleurs, la réponse le
	 * remplace, avec les cases que la lecture a reçues.
	 * Au téléphone, il prend la place du clavier du système, sous le ticket (`entry-pad-wrapper`) : il s'ouvre quand la
	 * ligne attend sa quantité (`awaiting`), sur une lecture de la phrase que le champ porte encore, et la suit jusqu'à
	 * sa validation. Au bureau, il se pose sous la ligne « Article en cours » (`placePad()`).
	 */
	static setPad(box, html) {

		const template = document.createElement('template');
		template.innerHTML = html ?? '';

		const pad = template.content.firstElementChild;

		if(pad === null) {

			// Une lecture sans pavé, un produit encore à choisir, ne perd pas les cases changées de la ligne qu'il quitte :
			// elles restent à sa position, où le pavé suivant les reprend.
			const left = box.entryPadNode?.dataset.entryPadPosition;

			if(left !== undefined && (box.entryPadCurrent ?? null) !== null) {
				box.entryPadKept ??= {};
				box.entryPadKept[left] = box.entryPadCurrent;
				box.entryPadCurrent = null;
			}

			EntryField.removePad(box);
			box.entryPad = false;
			EntryField.showPad(box);
			return;

		}

		const kept = (
			EntryField.getPadKeypad(box)?.contains(document.activeElement) === true &&
			box.entryPadNode.dataset.entryPadLine === pad.dataset.entryPadLine
		);

		if(kept) {

			['entryPad', 'entryPadUnit', 'entryPadErrors'].forEach(key => box.entryPadNode.dataset[key] = pad.dataset[key]);

		} else {

			// Le pavé passe à une autre ligne, celle qu'une frappe de la suivante valide : les cases changées de la ligne
			// qu'il quitte restent à sa position, et celles de la ligne où il revient lui sont rendues (`getLineKeypads()`).
			const left = box.entryPadNode?.dataset.entryPadPosition;
			const position = pad.dataset.entryPadPosition;

			if(left !== undefined && left !== position) {

				box.entryPadKept ??= {};

				if((box.entryPadCurrent ?? null) !== null) {
					box.entryPadKept[left] = box.entryPadCurrent;
				}

				box.entryPadCurrent = box.entryPadKept[position] ?? null;
				delete box.entryPadKept[position];

			}

			// Les cases changées valent pour leur produit : la ligne qui en nomme un autre repart de sa grille.
			if(box.entryPadCurrent?.product !== pad.dataset.entryPadLine) {
				box.entryPadCurrent = null;
			}

			EntryField.removePad(box);

			box.entryPadNode = pad;
			box.entryPadKeypad = pad.qs('.util-keypad');
			box.entryPadHead = undefined;

			// Au téléphone, le pavé remplit sa place sous le ticket, les touches au bas. Au bureau, il se pose sous la ligne
			// de l'article en cours, au bord de sa famille de la liste, et ses touches ne viennent qu'au doigt, où OK
			// remplace « Valider l'article » (`placePad()`).
			const bottom = (box.closest('.util-omnibox-wrapper-bottom') !== null);

			box.entryPadKeypad.classList.toggle('util-keypad-fill', bottom);
			box.entryPadKeypad.classList.toggle('util-keypad-inset', bottom === false);
			box.entryPadKeypad.qs('.util-keypad-keys')?.classList.toggle('util-keypad-keys-touch', bottom === false);

			SellingEntryKeypad.init(box.entryPadKeypad, document.body.dataset.touch === 'yes' || bottom);

			// La case où l'on écrit, que le rendu de la liste retire et que `placePad()` repose : un focus parti hors des
			// cases, au champ ou ailleurs, n'y revient pas. Il part vers sa cible dès qu'il la nomme, avant le rendu que
			// le clic dans la phrase relance ; la case retirée du rendu ne nomme rien, et se juge une fois le rendu passé.
			const keypad = box.entryPadKeypad;
			keypad.addEventListener('focusin', () => box.entryPadFocused = true);
			keypad.addEventListener('focusout', e => {

				if(e.relatedTarget !== null && keypad.contains(e.relatedTarget) === false) {
					box.entryPadFocused = false;
					return;
				}

				setTimeout(() => {
					if(keypad.isConnected && keypad.contains(document.activeElement) === false) {
						box.entryPadFocused = false;
					}
				}, 0);

			});

			box.entryPadOriginal = EntryField.getPadValues(box.entryPadKeypad);

		}

		Lime.Alert.showErrors(box.entryPadKeypad, JSON.parse(box.entryPadNode.dataset.entryPadErrors));

		const wrapper = box.closest('.util-omnibox-wrapper-bottom');

		if(wrapper === null) {
			EntryField.placePad(box);
			return;
		}

		let place = wrapper.qs('.entry-pad-wrapper');

		if(place === null) {

			place = document.createElement('div');
			place.className = 'entry-pad-wrapper';
			place.hidden = true;

			// Le pavé vit hors de la boîte : un appui sur lui n'en ferme pas la liste (`UtilOmnibox`)
			place.addEventListener('click', e => e.stopPropagation());

			box.after(place);

		}

		if(kept === false) {
			place.replaceChildren(pad);
		}

		const input = box.qs('.util-omnibox-input');

		if(
			box.entryPadNode.dataset.entryPad === 'awaiting' &&
			box.entryPad !== true &&
			box.omniboxLoaded === input.value &&
			box.entryPadClosed !== input.value.trim()
		) {
			box.entryPad = true;
		}

		EntryField.showPad(box);

	}

	// Les cases du pavé que le champ montre, ou `null`.
	static getPadKeypad(box) {
		return (box?.entryPadKeypad?.isConnected === true) ? box.entryPadKeypad : null;
	}

	static removePad(box) {

		box.entryPadNode?.remove();
		box.entryPadKeypad?.remove();

		box.entryPadNode = null;
		box.entryPadKeypad = null;
		box.entryPadFocused = false;

	}

	/*
	 * Au téléphone, le pavé ouvert cache le champ et sa liste (`is-entry-pad`, entry.css) et écrit dans Vendu, qui prend
	 * le focus : `inputmode="none"` garde le clavier du système fermé si on touche le champ.
	 */
	static showPad(box) {

		const wrapper = box.closest('.util-omnibox-wrapper-bottom');
		const place = wrapper?.qs('.entry-pad-wrapper') ?? null;

		if(place === null) {
			return;
		}

		const shown = (box.entryPad === true && box.entryPadKeypad !== null);
		const input = box.qs('.util-omnibox-input');

		place.hidden = (shown === false);
		wrapper.classList.toggle('is-entry-pad', shown);

		if(shown) {

			input.inputMode = 'none';

			if(box.entryPadKeypad.contains(document.activeElement) === false) {
				input.blur();
				SellingEntryKeypad.getFreeField(box.entryPadKeypad)?.focus({preventScroll: true});
			}

		} else {
			input.removeAttribute('inputmode');
		}

	}

	/*
	 * Au bureau, les cases se posent sous la ligne de l'article en cours, dans sa famille de la liste. La liste se vide à
	 * chaque rendu (`UtilOmnibox.render()`, `omniboxrender`) : les cases y reviennent, et la case où l'on écrivait
	 * retrouve le focus sans que sa valeur se sélectionne (`MainKeypad.restoring`, main/main/static/js/keypad.js).
	 */
	static placePad(box) {

		const keypad = box.entryPadKeypad ?? null;

		if(keypad === null || box.closest('.util-omnibox-wrapper-bottom') !== null) {
			return;
		}

		const anchor = box.qs('.util-omnibox-list .util-omnibox-item:is([data-value="validate"], [data-value="awaiting"])');

		if(anchor === null) {
			keypad.remove();
			return;
		}

		if(anchor.nextElementSibling !== keypad) {
			anchor.after(keypad);
		}

		// La famille qui porte le pavé ne suit pas l'attente de la lecture (entry.css)
		anchor.parentElement.classList.add('entry-pad-family');

		// Au doigt, OK du pavé valide l'article : le bouton de la ligne ferait double emploi
		anchor.qs('.util-omnibox-item-action')?.classList.toggle('hide', document.body.dataset.touch === 'yes');

		const field = SellingEntryKeypad.keyField;

		// Le focus rendu ne sélectionne rien : ni la sélection du pavé (`restoring`), ni celle que le champ porte en
		// attribut (`onfocus`, ItemUi), sans quoi la frappe suivante remplacerait ce qui est déjà tapé.
		if(box.entryPadFocused === true && field !== null && keypad.contains(field) && document.activeElement !== field) {

			const onfocus = field.onfocus;

			SellingEntryKeypad.restoring = true;
			field.onfocus = null;
			field.focus({preventScroll: true});
			field.onfocus = onfocus;
			SellingEntryKeypad.restoring = false;

		}

	}

	/*
	 * Les cases que la personne a changées, sans Vendu, que la phrase dit, ni la case que le cadenas fait calculer :
	 * Vendu changé la recalcule, ce qui ne change rien à ce que la personne a dit.
	 */
	static getPadValues(keypad) {

		const values = {};

		keypad.qsa('input[name]', field => values[field.name.replace(/\[[0-9]*\]$/, '')] = field.value);

		delete values.number;

		return values;

	}

	static isPadChanged(values, original) {

		const locked = {'price': 'price', 'unit-price': 'unitPrice'}[values.locked] ?? null;
		const compared = object => JSON.stringify({...object, [locked]: null});

		return compared(values) !== compared(original);

	}

	/*
	 * Une case du pavé a changé. Vendu se réécrit dans la phrase, après le produit, avec son mot : « colis » quand la
	 * case Colisage est là, l'unité du produit sinon, et une espace qui clôt le nombre (`pick()`, `awaiting`). Un produit
	 * dont l'unité s'appelle « colis » n'a pas de mot du colis (`data-entry-pad-packaging` vide) : le mot y dirait
	 * l'unité, et ses colis s'écrivent multipliés par le colisage, dans l'unité (`SaleIntentionUi::getLineLabel()`). Les autres
	 * cases, dès que l'une a changé, partent avec la phrase sur la position de la ligne (`refresh()`), et la lecture qui
	 * suit dit leurs refus.
	 */
	static changePad(box) {

		const pad = box.entryPadNode;
		const keypad = box.entryPadKeypad;

		if(keypad === null || keypad === undefined) {
			return;
		}

		const input = box.qs('.util-omnibox-input');

		const head = EntryField.getPadPrefix(box);
		const packaged = (keypad.qs('.item-write-packaging-field:not(.hide)') !== null);
		const packagingSaid = (packaged && pad.dataset.entryPadPackaging !== '');
		const word = packagingSaid ? pad.dataset.entryPadPackaging : pad.dataset.entryPadUnit;

		let number = keypad.qs('input[name^="number["]').value;

		if(packaged && packagingSaid === false && number !== '') {
			number = String(Math.round(Number(number) * Number(keypad.qs('input[name^="packaging["]').value) * 10000) / 10000);
		}

		const sentence = head + ((number === '') ? '' : [number.replace('.', ','), word].filter(part => part !== '').join(' ') +' ');

		const values = EntryField.getPadValues(keypad);
		const current = ((box.entryPadCurrent ?? null) !== null || EntryField.isPadChanged(values, box.entryPadOriginal)) ? {product: pad.dataset.entryPadLine, values: values} : null;

		if(sentence === input.value && JSON.stringify(current) === JSON.stringify(box.entryPadCurrent ?? null)) {
			return;
		}

		input.value = sentence;
		box.entryPadCurrent = current;

		EntryField.refresh(box);

	}

	/*
	 * Ce qui précède la quantité dans le champ, le produit tapé : la phrase sans la quantité que la lecture y a lue
	 * (`quantity`), ni son mot. Il reste le même tant que le pavé l'est : seul Vendu réécrit ce qui le suit.
	 */
	static getPadPrefix(box) {

		if(box.entryPadHead === undefined) {

			const input = box.qs('.util-omnibox-input');
			const head = (box.entryPadNode.dataset.entryPad === 'quantity') ? input.value.replace(/-?[0-9]+(?:[.,][0-9]*)?(?:\s+[^\s0-9]+)?\s*$/, '') : input.value;

			box.entryPadHead = (head.trim() === '') ? '' : head.trimEnd() +' ';

		}

		return box.entryPadHead;

	}

	/*
	 * OK et Entrée dans une case valident l'article comme sa ligne de la liste, sur la lecture des cases telles qu'elles
	 * sont : une lecture en route s'attend (`UtilOmnibox.afterRead()`), et un article refusé ne se valide pas.
	 */
	static validatePad(box) {

		UtilOmnibox.afterRead(box, () => {

			if(UtilOmnibox.getSuggestions(box).some(one => one.value === 'validate') === false) {
				return;
			}

			// Le pavé part avec son article : une case qu'il laisse encore à l'écran récrirait la phrase validée
			// (`changePad()`), et le focus revient au champ pour l'article suivant.
			EntryField.removePad(box);
			box.entryPad = false;
			EntryField.showPad(box);

			if(box.closest('.util-omnibox-wrapper-bottom') === null) {
				box.qs('.util-omnibox-input').focus();
			}

			EntryField.validateLine(box);

		});

	}

	// Le produit touché rend le clavier du système, pour retaper la phrase : le pavé se ferme jusqu'au produit suivant,
	// que dit une autre phrase sans quantité. Celle-ci, retrouvée en effaçant la quantité au clavier, ne le rouvre pas.
	static closePad(box) {

		const input = box.qs('.util-omnibox-input');

		box.entryPad = false;
		box.entryPadClosed = EntryField.getPadPrefix(box).trim();

		EntryField.showPad(box);

		input.focus();

	}

	/*
	 * Dans le panneau du « + », la liste du champ prend la hauteur que l'écran lui laisse sous le champ, au lieu du
	 * plafond de 20rem : une réponse qui nomme variété et calibre se lit alors sans défiler. Les vignettes au-dessus du
	 * champ le placent plus ou moins haut, d'où la mesure. Pas de plancher : le panneau est sous le « + », et une
	 * liste plus haute que la place qu'elle a sortirait de l'écran sans qu'on puisse l'y ramener. Là où le champ est
	 * en bas de l'écran, il passe en plein écran dès qu'on y entre (`EntryUi::getField()`, `fullscreenBottom`) :
	 * la boîte quitte alors `#entry-menu` pour l'enveloppe, qui borne sa liste. Seuls l'ouverture, un jeton posé ou
	 * retiré et le clavier d'une tablette changent la place de la liste : la mesure les suit, jamais la frappe.
	 */
	static sizeList(box) {

		if(box.closest('#entry-menu') === null) {
			return;
		}

		if(box.qs('.util-omnibox-list.is-open') === null) {
			return;
		}

		const height = EntryField.getListRoom(box);

		box.style.setProperty('--util-omnibox-list-height', EntryField.getListHeight(height));
		box.entryListTokens = EntryField.getSignature(box);

	}

	// La place que l'écran laisse à la liste ouverte sous le champ, ou au-dessus quand le déroulant s'ouvre au-dessus de
	// son déclencheur (`EntryCreate.choose()`). Le bas est celui de ce qu'on voit : le clavier d'une tablette le
	// remonte sans toujours changer `innerHeight`. Elle se compte depuis le champ, sans l'écart que la liste prend pour le
	// bouton qui écrit : il va et vient d'une lecture à l'autre sans que rien ne se mesure (`getListHeight()`).
	static getListRoom(box) {

		const list = box.qs('.util-omnibox-list');
		const opened = list.getBoundingClientRect();
		const style = window.getComputedStyle(list);

		if(box.closest('.entry-create-list-above') !== null) {
			return opened.bottom + parseFloat(style.marginBottom) - window.visualViewport.offsetTop;
		}

		return window.visualViewport.offsetTop + window.visualViewport.height - (opened.top - parseFloat(style.marginTop));

	}

	// La hauteur de la liste dans la place mesurée, moins celle du bouton qui écrit quand il est là
	// (`--util-omnibox-action-room`, component.css).
	static getListHeight(room) {
		return 'calc('+ room +'px - var(--space-md) - var(--util-omnibox-action-room, 0px))';
	}

	/*
	 * Les cases changées de chaque ligne, par position : celles d'un article validé sur son jeton (`setTokens()`),
	 * celles d'une ligne que la frappe de la suivante a validée à la position où le pavé les a laissées (`setPad()`), et
	 * celles de l'article en cours à la position que son pavé porte (`SaleIntentionUi::getPad()`). Le jeton d'un
	 * produit choisi dans la liste n'est pas validé : il n'a pas de cases et ne compte pas.
	 */
	static getLineKeypads(box) {

		const keypads = [...box.querySelectorAll('.util-omnibox-token.is-done[data-group="line"]')].map(token => (token.dataset.entryKeypad === undefined) ? null : JSON.parse(token.dataset.entryKeypad));

		Object.entries(box.entryPadKept ?? {}).forEach(([position, keypad]) => keypads[Number(position)] = keypad);

		if((box.entryPadCurrent ?? null) !== null) {
			const position = box.entryPadNode?.dataset.entryPadPosition;
			keypads[(position === undefined) ? keypads.length : Number(position)] = box.entryPadCurrent;
		}

		return keypads;

	}

	/*
	 * Les jetons d'une intention qui lit des lignes (`EntryUi::getEntry()`) remplacent ceux du champ de leurs
	 * groupes, et la frappe des lignes complètes avec eux. Le jour se remplace toujours : la réponse ne le
	 * porte que s'il n'est pas aujourd'hui, si bien qu'un jour absent de la réponse est un « aujourd'hui »
	 * tapé contre le jour que `reset()` a reposé.
	 */
	static setTokens(box) {

		// La ligne rouverte vient d'être relue et redevient un jeton, avec sa correction : la croix n'a plus rien à
		// rendre, et la ligne qu'on tapait avant de la rouvrir revient au champ, que l'appelant y remet.
		const typing = box.entryRetyped?.typing ?? '';
		const held = box.entryRetyped?.held ?? [];

		box.entryRetyped = undefined;

		// Les cases de chaque ligne passent sur son jeton, aux positions que `refresh()` poste (`getLineKeypads()`).
		const lineKeypads = EntryField.getLineKeypads(box);
		const keypads = Array.from({length: lineKeypads.length}, (value, position) => (lineKeypads[position] ?? null) === null ? null : JSON.stringify(lineKeypads[position]));

		box.entryPadCurrent = null;
		box.entryPadKept = {};

		const groups = [...box.entry.tokens.map(token => token.group), 'date'];

		box.qsa('.util-omnibox-token', token => {
			if(groups.includes(token.dataset.group)) {
				token.remove();
			}
		});

		// Une ligne que le serveur rend en jeton est entière : elle est validée (`done`, `EntryLib::read()`).
		box.entry.tokens.forEach(token => {

			const node = UtilOmnibox.addToken(box, token.group, String(token.value), token.label, token.icon ?? undefined);

			if(token.group === 'line') {

				node.classList.add('is-done');

				const keypad = keypads.shift() ?? null;

				if(keypad !== null) {
					node.dataset.entryKeypad = keypad;
				}

			}

		});

		EntryField.restoreOpenLines(box, held);

		return typing;

	}

}

/*
 * La ligne d'import en tête de la liste (`IntentionUi::getAttach()`) est un lien, que l'omnibox suit elle-même : elle
 * ouvre le panneau vide, où le téléphone propose aussi l'appareil photo. Un fichier glissé sur le champ tant que la
 * liste la propose part dans la zone util-drop de ce panneau, comme s'il y avait été choisi. Le panneau le reçoit par
 * son propre champ, et n'en envoie rien avant son geste. Seule une ligne que le serveur déclare `drop` reçoit un fichier
 * glissé : la ligne qui mène à l'aperçu de l'offre (`IntentionLib::ATTACH_PREVIEW`) ne la porte pas, et le champ ne
 * réagit alors à aucun fichier, l'aperçu n'ayant pas de zone util-drop où le remettre.
 */
class EntryAttach {

	// Au repos, le champ garde la dernière liste lue sans la montrer : elle ne propose plus rien.
	static get(box) {

		if(UtilOmnibox.isIdle(box)) {
			return null;
		}

		return UtilOmnibox.getSuggestions(box).find(one => one.value === 'attach' && one.drop === true) ?? null;

	}

	/*
	 * Comme `UtilOmnibox.navigate()` : le plein écran se dépile avant la navigation, sans quoi son retour en arrière
	 * tomberait sur l'adresse qu'elle pose, et la boîte se referme au retour de la requête. Le panneau est rendu,
	 * son `onrender` joué, avant que la navigation ne se résolve (`Ajax.Navigation.renderOk()`).
	 */
	static open(box, url, files) {

		const closed = (box.omniboxPlaceholder !== undefined) ? UtilOmnibox.closeFullscreen(box) : Promise.resolve();

		const close = () => {
			UtilOmnibox.close(box);
			box.qs('.util-omnibox-input').blur();
		};

		closed
			.then(() => new Ajax.Navigation(box).url(url).fetch())
			.then(json => {

				close();

				if(json.__panel === undefined) {
					return;
				}

				const panel = document.getElementById(json.__panel);

				if(panel === null) {
					return;
				}

				const input = panel.qs('.util-drop input[type="file"]');

				if(input === null) {
					return;
				}

				const transfer = new DataTransfer();
				files.forEach(file => transfer.items.add(file));

				input.files = transfer.files;
				input.dispatchEvent(new Event('change', {bubbles: true}));

			}, close);

	}

}

/*
 * Le « + » du champ de saisie et son éventail (`EntryUi::getCreate()`). Un rond choisi ferme l'éventail et ouvre le
 * champ sur son verbe : dans le déroulant du « + » quand la nav est en colonne, en plein écran en bas ailleurs. Le
 * déroulant ouvert vit sous `body` (`Lime.Dropdown.open()`) : ses parties se cherchent dans la page, pas sous le « + ».
 */
class EntryCreate {

	// Le « + » dont l'éventail est ouvert, pour l'y rendre.
	static create = null;

	// Le déclencheur qui a ouvert l'éventail, auquel s'ancre ensuite le champ du « + » (`choose()`) : une page peut en
	// porter plusieurs, dont un que sa mise en page masque.
	static trigger = null;

	// Le guet du déroulant ouvert par un rond, dont la fermeture fait tomber le voile.
	static veil = null;

	// Le recentrage du champ ouvert sur la page, à chaque redimensionnement de la fenêtre : `Lime.Stick` replace le
	// déroulant au même écart du « + », alors que la page, elle, a changé de largeur (`center()`).
	static recenter = null;

	// L'air, en pixels, entre l'éventail et le bord de l'écran : `--space-xxs`.
	static MARGIN = 4;

	// L'air, en pixels, entre la croix et les ronds qu'elle a ouverts : `--space-sm`, celui des ronds entre eux, pour
	// que la croix se lise comme le premier pas de la colonne.
	static HEART_MARGIN = 12;

	/*
	 * Ouvert, l'éventail quitte la nav pour `body` : la nav est collante, donc un contexte d'empilement que les
	 * bandeaux collants de la page recouvrent, quel que soit le rang de l'éventail.
	 */
	static open(trigger) {

		const create = qs('.entry-create');
		const fan = create.qs('.entry-fan');

		// La case de la barre du téléphone (`EntryUi::getCreateBar()`) empile ses ronds au-dessus d'elle. Le « + » de la
		// tête de la colonne (`StructureTemplate::getNavEntry()`, décidé le 2026-10-31) et celui de la rangée des
		// univers, sans tableau de bord (décidé le 2026-11-01), les alignent sous eux.
		const below = (trigger.closest('.structure-nav-actions, .entry-create') !== null);

		fan.hidden = false;
		fan.classList.toggle('entry-fan-list-below', below);

		document.body.append(fan);
		document.body.classList.add('entry-create-open');

		EntryCreate.create = create;
		EntryCreate.trigger = trigger;

		if(below) {
			EntryCreate.drawListBelow(fan, trigger);
		} else {
			EntryCreate.drawList(fan, trigger);
		}

	}

	/*
	 * Sur le téléphone, les ronds s'empilent au-dessus de la barre, chacun son mot à sa gauche. La colonne des ronds
	 * tombe sur le « + », que la croix remplace, et le rond le plus proche de lui jaillit le premier.
	 */
	static drawList(fan, trigger) {

		const heart = EntryCreate.getHeart(trigger);
		const parts = fan.qsa('.entry-fan-part');
		const round = parts[0].qs('.entry-fan-round').offsetWidth;
		const barTop = trigger.getBoundingClientRect().top;

		const column = fan.qs('.entry-fan-parts');
		column.style.left = '';
		column.style.top = '';
		column.style.right = Math.max(EntryCreate.MARGIN, window.innerWidth - heart.x - round / 2) +'px';
		column.style.bottom = (window.innerHeight - Math.min(barTop, heart.y - heart.size / 2) + EntryCreate.HEART_MARGIN) +'px';

		EntryCreate.setHeart(fan, heart);

		parts.forEach((part, index) => part.style.setProperty('--entry-fan-index', parts.length - 1 - index));

	}

	/*
	 * Sous le « + » de la tête de la colonne ou de la rangée des univers, les ronds s'alignent en colonne sous la
	 * croix, chacun son mot à sa droite, sur la page voilée : le « + » est à gauche de l'écran, et les mots se lisent
	 * vers la page. Le rond le plus proche de la croix jaillit le premier.
	 */
	static drawListBelow(fan, trigger) {

		const heart = EntryCreate.getHeart(trigger);
		const parts = fan.qsa('.entry-fan-part');
		const round = parts[0].qs('.entry-fan-round').offsetWidth;

		const column = fan.qs('.entry-fan-parts');
		column.style.right = '';
		column.style.bottom = '';
		column.style.left = Math.max(EntryCreate.MARGIN, heart.x - round / 2) +'px';
		column.style.top = (heart.y + heart.size / 2 + EntryCreate.HEART_MARGIN) +'px';

		EntryCreate.setHeart(fan, heart);

		parts.forEach((part, index) => part.style.setProperty('--entry-fan-index', index));

	}

	/*
	 * La croix prend la place exacte du jeton du « + » qui a ouvert l'éventail : son centre, sa taille, son arrondi et
	 * le corps de son icône, qui diffèrent d'une largeur à l'autre.
	 */
	static getHeart(trigger) {

		const square = trigger.qs('.structure-nav-section-icon');
		const squareBox = square.getBoundingClientRect();
		const squareStyle = window.getComputedStyle(square);
		const squareScale = squareBox.width / square.offsetWidth;

		return {
			x: squareBox.left + squareBox.width / 2,
			y: squareBox.top + squareBox.height / 2,
			size: squareBox.width,
			radius: parseFloat(squareStyle.borderTopLeftRadius) * squareScale,
			font: parseFloat(squareStyle.fontSize) * squareScale,
		};

	}

	static setHeart(fan, heart) {

		const node = fan.qs('.entry-fan-heart');
		node.style.left = heart.x +'px';
		node.style.top = heart.y +'px';
		node.style.setProperty('--entry-fan-heart-size', heart.size +'px');
		node.style.setProperty('--entry-fan-heart-radius', heart.radius +'px');
		node.style.setProperty('--entry-fan-heart-font', heart.font +'px');

	}

	/*
	 * Une navigation qui a réécrit la nav sous l'éventail ouvert a posé un autre « + » : l'éventail du précédent n'a
	 * plus de place et disparaît.
	 */
	static close() {

		const create = EntryCreate.create;

		// Échap ferme l'éventail de toute page, ouvert ou non.
		if(create === null) {
			return;
		}

		const fan = qs('body > .entry-fan');

		EntryCreate.veil?.disconnect();
		EntryCreate.veil = null;

		window.removeEventListener('resize', EntryCreate.recenter);
		EntryCreate.recenter = null;

		fan.classList.remove('entry-fan-veil');

		if(create.isConnected) {
			fan.hidden = true;
			create.append(fan);
		} else {
			fan.remove();
		}

		document.body.classList.remove('entry-create-open');

		EntryCreate.create = null;
		EntryCreate.trigger = null;

		qs('.entry-create-list')?.classList.remove('entry-create-list-above');

	}

	/*
	 * Le déroulant du champ se centre sur la page, à droite de la nav, et garde la hauteur que son déclencheur lui
	 * donne (décidé le 2026-10-31). Le ticket encore absent y garde sa place en marge droite, au-delà de l'air que
	 * la marge gauche garde aussi (entry.css) : le champ et le ticket se centrent ensemble, et le champ ne bouge pas
	 * quand le ticket paraît. Le cadriciel pose un déroulant à un écart du bord de son déclencheur (`Lime.Stick`) :
	 * l'écart se pose sur `trigger.stick`, que `Lime.Dropdown.openAround()` ne crée qu'après `dropdownBeforeShow`,
	 * une fois le déroulant posé. Au tactile, le déroulant s'ouvre en plein écran, sans `Lime.Stick` ni écart à
	 * poser. Plus large que la page, il part de son bord gauche, et le cadriciel le ramène dans l'écran : juste
	 * au-dessus de la largeur où la nav passe en colonne, le champ couvre alors le bord de la nav, voilée pendant la
	 * saisie, d'une vingtaine de pixels au plus.
	 */
	static center(trigger, list) {

		if(trigger.dataset.dropdownDisplay !== 'around') {
			return;
		}

		const page = qs('main').getBoundingClientRect();
		const style = window.getComputedStyle(list);
		const width = list.offsetWidth + parseFloat(style.marginRight) - parseFloat(style.marginLeft);
		const left = page.left + Math.max(0, (page.width - width) / 2);

		trigger.stick.offset.x = left - trigger.getBoundingClientRect().left;
		trigger.stick.move();

	}

	/*
	 * Le champ du « + », ouvert dans son déroulant, se lit sur le voile de l'éventail, qui reste posé sous lui : les
	 * ronds et la croix se retirent, et le voile tombe avec le déroulant, de quelque façon qu'il se ferme. Le cadriciel
	 * n'émet rien à la fermeture d'un déroulant : elle se lit au retrait de `data-dropdown-display` sur son bouton,
	 * le déclencheur de l'éventail.
	 */
	static keepVeil(fan) {

		fan.classList.add('entry-fan-veil');

		const button = EntryCreate.trigger;

		EntryCreate.veil = new MutationObserver(() => {

			if(button.hasAttribute('data-dropdown-display') === false) {
				EntryCreate.close();
			}

		});

		EntryCreate.veil.observe(button, {attributes: true, attributeFilter: ['data-dropdown-display']});

	}

	/*
	 * Un rond recommence la phrase sur son verbe. Celui qui ouvre plusieurs verbes
	 * les propose en liste au repos du champ, à la place de rien. Le champ du « + » est caché dans son déroulant, où le
	 * focus ne prend pas : il s'ouvre avec le déroulant quand la nav est en colonne, et part en plein écran en bas
	 * ailleurs (`UtilOmnibox.openFullscreen()`).
	 */
	static choose(part) {

		const box = qs('#entry-omnibox');
		const menu = (box.closest('.entry-create-list') !== null);
		const column = (menu && window.matchMedia(Structure.TABS_COLUMN).matches);

		if(column) {
			EntryCreate.keepVeil(qs('body > .entry-fan'));
		} else {
			EntryCreate.close();
		}

		// Le champ du « + » est grand, déroulé sous la colonne comme en plein écran : ses jetons y ont le corps de
		// son texte.
		box.classList.toggle('util-omnibox-lg', box.closest('.entry-create-list') !== null);

		if(box.closest('.entry-create-list') === null) {
			box.qs('.util-omnibox-input').focus();
		} else if(column) {
			// Le déclencheur dit où sa liste s'ouvre (`data-entry-create`), sous lui par défaut. Le délégué de
			// `data-dropdown` l'ouvrirait au clic, avant que le rond ne soit choisi.
			const trigger = EntryCreate.trigger;
			const position = (trigger.dataset.entryCreate === '') ? 'bottom-start' : trigger.dataset.entryCreate;
			const list = box.closest('.entry-create-list');
			list.classList.toggle('entry-create-list-above', position.startsWith('top'));
			Lime.Dropdown.toggle(trigger, position);
			EntryCreate.center(trigger, list);
			EntryCreate.recenter = () => EntryCreate.center(trigger, list);
			window.addEventListener('resize', EntryCreate.recenter);
			box.qs('.util-omnibox-input').focus();
		} else {
			// Le focus de `openFullscreen()` arrive la boîte déjà sortie de son enveloppe, où `init()` lit.
			EntryField.init(box);
			UtilOmnibox.openFullscreen(box);
		}

		EntryField.reset(box);
		box.dataset.suggestionsIdle = part.dataset.intentions ?? '[]';

		// Le champ du « + » montre le ticket de la phrase, à côté de sa liste dans le déroulant, entre la liste et le
		// champ au plein écran.
		const body = EntryField.getBody(box);

		if(menu) {
			body.receipt = 1;
		} else {
			delete body.receipt;
		}

		box.dataset.suggestionsBody = JSON.stringify(body);

		if(part.dataset.intention !== undefined) {
			EntryField.pick(box, {dataset: {value: 'intention:'+ part.dataset.intention, label: ''}});
		} else {
			UtilOmnibox.render(box);
		}

	}

}

document.delegateEventListener('click', '[data-entry-create]', function(e) {

	e.preventDefault();

	EntryCreate.open(this);

});

document.delegateEventListener('click', '[data-entry-create-close]', function(e) {

	e.preventDefault();

	EntryCreate.close();

});

// En capture, et le clic s'arrête là : le délégué du document de `omnibox.js` referme la liste d'une boîte que le
// clic n'a pas touchée, et refermerait celle que le rond vient d'ouvrir. Le rond d'un geste est un lien vers son écran
// (`EntryUi::getVignettes()`) : l'éventail se ferme et le clic suit son cours jusqu'à la navigation, qui ouvre aussi
// bien un panneau qu'une page.
window.addEventListener('click', e => {

	if((e.target instanceof Element) === false) {
		return;
	}

	const part = e.target.closest('.entry-fan-part');

	if(part === null) {
		return;
	}

	if(part.hasAttribute('href')) {
		EntryCreate.close();
		return;
	}

	e.preventDefault();
	e.stopImmediatePropagation();

	EntryCreate.choose(part);

}, true);

document.addEventListener('navigation.wakeup', () => EntryCreate.close());

document.addEventListener('keydown', e => {

	if(e.key === 'Escape') {
		EntryCreate.close();
	}

});

// En capture, avant le délégué de `omnibox.js` qui retirerait aussi le jeton de l'intention.
document.addEventListener('click', function(e) {

	const clear = e.target.closest('.entry-field .util-omnibox-clear');

	if(clear === null) {
		return;
	}

	e.preventDefault();
	e.stopImmediatePropagation();

	const box = EntryField.getBox(clear);

	// Comme `UtilOmnibox.clear()` : effacer est une étape de la saisie, on reste dans le champ. Le focus passe donc
	// avant `reset()`, qui règle la liste que son `focusin` vient de rouvrir : fermée dans le panneau, remise au
	// départ dans le plein écran du bas.
	box.qs('.util-omnibox-input').focus();

	// La croix du champ n'efface que la frappe (`util-omnibox-typing`), celle d'une case recommence sa récolte
	// (`EntryUi::getField()`, `restart`).
	if(box.classList.contains('util-omnibox-typing')) {
		EntryField.clearTyping(box);
	} else {
		EntryField.reset(box);
	}

}, true);

document.delegateEventListener('omniboxpick', '.entry-field', function(e) {

	// Un geste du « + » est un lien : l'omnibox le suit elle-même (`UtilOmnibox.pick()`).
	if(e.detail.item.href) {
		return;
	}

	e.preventDefault();

	// Une suggestion ne se prend que sur la liste qui répond à la phrase du champ. Un choix change la phrase et
	// oublie la lecture (`refresh()`), qu'une réponse seule repose : jusque-là, la liste montre encore ce qui vient
	// d'être choisi, et un double clic le poserait deux fois. Une lecture en cours ou échouée ne laisse rien prendre ;
	// la liste au repos, qui ne se lit pas, se prend toujours.
	if(UtilOmnibox.isIdle(this) === false && this.omniboxLoaded !== this.qs('.util-omnibox-input').value) {
		return;
	}

	EntryField.pick(this, e.detail.item);

});

// Entrée sans rien visé ne prend qu'un choix unique, et dit sinon pourquoi elle ne prend rien (`getEnterRefusal()`).
document.delegateEventListener('omniboxenter', '.entry-field', function(e) {

	const refusal = EntryField.getEnterRefusal(this);

	if(refusal !== null) {
		e.preventDefault();
		UtilOmnibox.say(this, this.entrySay[refusal]);
	}

});

// La marque de la ligne qu'Entrée prendrait tombe quand Entrée ne la prend pas.
document.delegateEventListener('omniboxdefault', '.entry-field', function(e) {

	if(EntryField.getEnterRefusal(this) !== null) {
		e.preventDefault();
	}

});

// Échap ferme le champ du « + », et la phrase avec lui : le champ repart vide à sa prochaine ouverture
// (`EntryCreate.choose()`). Devant une saisie en cours, le premier appui le dit, et seul le second ferme, plein écran
// compris, où il fermerait sinon la liste d'abord. En capture sur `window`, avant `Lime.Escape`, qui fermerait le
// déroulant dès le premier appui. Le second appui ne ferme que si l'avertissement est encore à l'écran : c'est lui
// que la personne a lu, et il tombe avec tout ce qui change la saisie ou ferme la liste (`UtilOmnibox.getSaid()`).
window.addEventListener('keydown', e => {

	if(e.key !== 'Escape') {
		return;
	}

	const box = (e.target instanceof Element) ? e.target.closest('#entry-omnibox') : null;

	if(box === null) {
		return;
	}

	// La feuille du panier ouverte se ferme d'abord, sans rien dire de la saisie.
	const receipt = EntryField.getReceipt(box, false);

	if(receipt !== null && EntryField.isReceiptOpen(receipt)) {
		e.preventDefault();
		e.stopImmediatePropagation();
		EntryField.closeReceipt(receipt);
		return;
	}

	if(UtilOmnibox.getSaid(box) === box.entrySay.escape) {

		if(box.omniboxPlaceholder !== undefined) {
			e.preventDefault();
			e.stopImmediatePropagation();
			UtilOmnibox.dismiss(box);
			UtilOmnibox.closeFullscreen(box);
		}

		return;

	}

	if(EntryField.hasDraft(box) === false) {
		return;
	}

	e.preventDefault();
	e.stopImmediatePropagation();

	UtilOmnibox.say(box, box.entrySay.escape);

}, true);

// Au téléphone, la flèche du plein écran et l'espace libre sous la liste ferment le champ du « + » comme Échap
// (`UtilOmnibox.closeFullscreen()`), et la même garde vaut pour eux : devant une saisie en cours, le premier toucher
// le dit, le second ferme, tant que l'avertissement est encore à l'écran. En capture sur `window` : la fermeture se
// délègue en capture sur `document` (`document.delegateEventListener()`), où l'ordre des `<script>` déciderait.
window.addEventListener('click', e => {

	if((e.target instanceof Element) === false) {
		return;
	}

	const exit = e.target.closest('.util-omnibox-back') ?? (e.target.classList.contains('util-omnibox-wrapper') ? e.target : null);
	const box = exit?.closest('.util-omnibox-wrapper')?.qs('#entry-omnibox') ?? null;

	if(
		box === null ||
		UtilOmnibox.getSaid(box) === box.entrySay.back ||
		EntryField.hasDraft(box) === false
	) {
		return;
	}

	e.preventDefault();
	e.stopImmediatePropagation();

	UtilOmnibox.say(box, box.entrySay.back);

}, true);

// Un rechargement ou un onglet fermé jetterait ce que le champ porte (`hasDraft()`) : le navigateur demande
// confirmation, seul avertissement qu'une page peut donner à ce moment-là. Rien n'est gardé pour la réouverture, une
// vente qui se rejouerait seule surprendrait (décidé le 2026-11-04). Seul compte un champ à l'écran : celui du « + »
// refermé garde sa phrase, que sa réouverture efface (`EntryCreate.choose()`). Une navigation ajax ne passe pas par
// ici : `navigationStart` n'est pas annulable.
window.addEventListener('beforeunload', e => {

	if(Array.from(document.querySelectorAll('.entry-field')).some(box => box.getClientRects().length > 0 && EntryField.hasDraft(box))) {
		e.preventDefault();
	}

});

// Une famille que le serveur replie tant qu'on n'y a pas touché (`InterventionIntentionUi::getToolResults()`,
// `TimeIntentionUi::getUserResults()`) reste dépliée une fois ouverte, jusqu'à ce que le champ reparte de zéro : la
// replier au choix d'une autre famille aurait l'air d'une erreur (décidé le 2026-11-01). L'ouvrir vaut d'y toucher
// (`choose()`), sauf pour « Par », qui n'a pas de jetons à poser (`unfold()`).
document.delegateEventListener('omniboxunfold', '.entry-field', function(e) {

	const kind = e.detail.item.dataset.value.split(':')[0];

	if(kind === 'user') {
		EntryField.unfold(this, kind);
	} else {
		EntryField.choose(this, kind);
	}

});

// Le ticket accompagne la liste : l'appui n'ôte pas le focus au champ, et le clic s'arrête en capture, avant le
// délégué du document de `omnibox.js` qui refermerait la liste. Une ligne rend son article au champ,
// comme dans « Cette vente » quand le ticket ne la reprend pas, sous la même garde : la liste qui répond à la phrase
// du champ (`omniboxpick`).
document.delegateEventListener('mousedown', '.entry-receipt', function(e) {
	e.preventDefault();
});

// Dans le panneau du « + », la liste et ce qui l'accompagne sont des étapes de la phrase : l'appui sur un choix, une
// puce, un titre ou le bouton qui écrit n'ôte pas le focus au champ, et la frappe continue sans y revenir. Le champ
// quitté resserrerait aussi sa queue (component.css, `.util-omnibox-tail:not(:focus-within)`), et sa hauteur changerait
// sous le pointeur. Seules les cases du pavé de l'article en cours prennent la frappe (`setPad()`) : l'appui sur l'une
// d'elles lui donne le focus. Le plein écran en est exclu : c'est l'écran du doigt, où quitter le champ baisse le
// clavier qui cachait la liste. La case d'une grille aussi, dont le champ n'a pas de queue qui se resserre.
document.delegateEventListener('mousedown', '#entry-omnibox:not(.is-fullscreen) > :is(.util-omnibox-list, .util-omnibox-aside)', function(e) {

	if(e.target.matches('.util-keypad-fields input')) {
		return;
	}

	e.preventDefault();

});

window.addEventListener('click', e => {

	if((e.target instanceof Element) === false) {
		return;
	}

	const receipt = e.target.closest('.entry-receipt');

	if(receipt === null) {
		return;
	}

	e.preventDefault();
	e.stopImmediatePropagation();

	if(e.target.closest('.entry-receipt-opener') !== null) {

		if(EntryField.isReceiptOpen(receipt)) {
			EntryField.closeReceipt(receipt);
		} else {
			EntryField.openReceipt(receipt);
		}

		return;

	}

	if(e.target.closest('.util-sheet-scrim, .util-sheet-close') !== null) {
		EntryField.closeReceipt(receipt);
		return;
	}

	const line = e.target.closest('[data-entry-line]');
	const box = qs('#entry-omnibox');

	if(line === null || (UtilOmnibox.isIdle(box) === false && box.omniboxLoaded !== box.qs('.util-omnibox-input').value)) {
		return;
	}

	// L'article rendu au champ se corrige sous la liste : la feuille du panier qui le montrait se referme.
	EntryField.closeReceipt(receipt);

	box.qs('.util-omnibox-input').focus();

	EntryField.pick(box, {dataset: {value: 'line:'+ line.dataset.entryLine, label: ''}});

}, true);

// Un article validé se rouvre par sa puce comme par sa ligne du ticket, quantité sélectionnée, pour qu'un chiffre
// tapé la remplace (`omniboxretype`, `retype()`). La position est celle de son jeton parmi les articles.
// Comme pour le ticket, la puce attend que la phrase tapée soit relue : la rouvrir valide cette phrase, ce qui
// demande une phrase que la lecture a pu redire en jetons. Une vente sans client n'en a pas (`EntryUi`), et
// seules la croix et Suppr y retirent un article.
document.delegateEventListener('omniboxretype', '.entry-field', function(e) {

	const input = this.qs('.util-omnibox-input');

	if(
		(UtilOmnibox.isIdle(this) === false && this.omniboxLoaded !== input.value) ||
		(this.entry?.tokens ?? null) === null
	) {
		return;
	}

	const position = [...this.qsa('.util-omnibox-token[data-group="line"]')].indexOf(e.detail.token);

	input.focus();

	EntryField.pick(this, {dataset: {value: 'line:'+ position, label: ''}});

});

// Le produit en tête du pavé, au téléphone, rend le clavier du système (`closePad()`) : son appui ne prend pas le focus
// aux cases.
document.delegateEventListener('mousedown', '.entry-pad-wrapper [data-entry-pad-keyboard]', function(e) {
	e.preventDefault();
});

document.delegateEventListener('click', '.entry-pad-wrapper [data-entry-pad-keyboard]', function(e) {

	e.preventDefault();

	EntryField.closePad(qs('#entry-omnibox'));

});

// La liste rendue a perdu les cases du pavé, qui y reviennent (`placePad()`).
document.delegateEventListener('omniboxrender', '.entry-field', function() {
	EntryField.placePad(this);
});

// Retirer un jeton est une étape de la saisie, comme choisir une puce : on reste dans le champ, curseur au bout
// du texte, pour retaper aussitôt. L'appui sur un jeton ne retire donc pas le focus au champ, et le clic le rend
// au champ quand il était ailleurs. En capture, avant le délégué de `omnibox.js` qui retire le jeton : retiré, le
// jeton n'a plus de champ où rendre le focus.
document.delegateEventListener('mousedown', '.entry-field .util-omnibox-token', function(e) {
	e.preventDefault();
});

document.addEventListener('click', function(e) {

	const token = e.target.closest('.entry-field .util-omnibox-token');

	if(token === null) {
		return;
	}

	const input = EntryField.getBox(token).qs('.util-omnibox-input');

	input.focus();
	input.setSelectionRange(input.value.length, input.value.length);

}, true);

// Un jeton retiré (la croix, le retour arrière) change la phrase autant qu'un jeton posé. Les jetons
// posés ici passent par `refresh()`, qui tient la signature à jour : ils ne relancent rien.
document.delegateEventListener('omnibox', '.entry-field', function() {

	if(EntryField.getSignature(this) !== this.entryTokens) {
		EntryField.refresh(this);
	}

});

// Sur la fenêtre, en capture : avant tout délégué du document, dont celui de `omnibox.js` qui rend la liste au
// focus et emporte la boîte en plein écran, quel que soit l'ordre dans lequel les scripts se chargent.
window.addEventListener('focusin', function(e) {

	if(e.target.matches('.entry-field .util-omnibox-input')) {
		EntryField.init(EntryField.getBox(e.target));
	}

}, true);

// Un clic dans un champ qui a déjà le focus ne déclenche pas de `focusin`, qui ouvre la liste : la liste fermée par
// la croix ou par Échap se rouvre au clic, comme au focus.
document.delegateEventListener('click', '.entry-field .util-omnibox-input', function() {

	const box = EntryField.getBox(this);

	if(box.qs('.util-omnibox-list.is-open') === null) {
		UtilOmnibox.render(box);
	}

});

// La liste se mesure ouverte, et `omnibox.js` l'ouvre au focus par un délégué du document : la fenêtre reçoit
// l'événement après tous ceux du document, quel que soit l'ordre dans lequel les scripts se chargent.
window.addEventListener('focusin', e => {

	if(e.target instanceof Element && e.target.matches('#entry-menu .util-omnibox-input')) {
		EntryField.sizeList(EntryField.getBox(e.target));
	}

});

// Le clavier qui se lève ou se baisse déplace la rangée sous la feuille du panier ouverte (`EntryField.followReceipt()`).
window.visualViewport.addEventListener('resize', () => {
	document.qsa('.entry-receipt', receipt => EntryField.followReceipt(receipt));
});

// Le clavier d'une tablette réduit la place que l'écran laisse à une liste déjà ouverte.
window.visualViewport.addEventListener('resize', () => {

	const box = qs('#entry-menu .util-omnibox');

	if(box !== null) {
		EntryField.sizeList(box);
	}

});

document.delegateEventListener('input', '.entry-field .util-omnibox-input', function() {

	const box = EntryField.getBox(this);

	// La liste qui répond à la frappe passe sous la feuille du panier : la frappe la referme, comme une ligne touchée.
	const receipt = EntryField.getReceipt(box, false);

	if(receipt !== null) {
		EntryField.closeReceipt(receipt);
	}

	if(UtilOmnibox.isIdle(box)) {
		EntryField.restorePlaceholder(box);
	}

	EntryField.showCompletion(box);

});

document.delegateEventListener('keydown', '.entry-field .util-omnibox-input', function(e) {

	const box = EntryField.getBox(this);

	// Sans grisé, ou devant la place d'un mot à taper (« ? kg »), Tab et la flèche gardent leur geste.
	const accept = (
		((e.key === 'Tab' && e.shiftKey === false) || e.key === 'ArrowRight') &&
		EntryField.getVisibleCompletion(box) !== null
	);

	if(accept && EntryField.complete(box)) {
		e.preventDefault();
	}

});

// Échap rend une case du planning telle qu'elle s'est ouverte, vide : elle n'est qu'une cellule de la grille, où
// ce qui est tapé sans être écrit s'annule. Le champ du menu garde le geste de l'omnibox, qui ferme la liste.
document.delegateEventListener('keydown', '.entry-cell .util-omnibox-input', function(e) {

	if(e.key === 'Escape') {
		EntryField.reset(EntryField.getBox(this));
	}

});

// Le premier clic à côté d'une case ouverte avec sa liste ne fait que la fermer, comme Échap : la case couvre ses
// voisines, et ce clic visait à en sortir, non le total ou la case d'à côté (HN-B19). Tout s'écoute en capture sur
// `window`, avant les délégués du document, qui sont eux aussi en capture (`delegateEventListener()`, lime.js).
// La case se lit au `pointerdown` : le focus qui part au lien referme la liste avant le clic (délégué `focusout`
// de l'omnibox). Le focus ne part pas (`mousedown`), sans quoi une case voisine s'ouvrirait, et le clic qui suit
// s'arrête là, le lien n'étant pas suivi. Un toucher qui fait défiler s'annule (`pointercancel`) sans clic, et
// ne doit pas garder la case pour le clic d'après.
// Seul le bouton principal compte, et le clic du clavier (`detail` à 0) passe : un clic droit ne suit pas de
// `click`, et laisserait la case retenue pour la prochaine Entrée. Ctrl ou Cmd sur un lien ouvre un onglet sans
// quitter la case, et passe aussi, comme les clics ailleurs du planning (`PlanningTask.outside()`).
window.addEventListener('pointerdown', e => {

	EntryField.cellOutside = null;

	if(e.button !== 0 || ((e.ctrlKey || e.metaKey) && e.target.closest('a[href]') !== null)) {
		return;
	}

	const path = e.composedPath();

	qsa('.entry-cell .util-omnibox-list.is-open', list => {

		const box = list.closest('.util-omnibox');

		if(path.includes(box) === false) {
			EntryField.cellOutside = box;
		}

	});

}, true);

window.addEventListener('pointercancel', () => {
	EntryField.cellOutside = null;
}, true);

window.addEventListener('mousedown', e => {

	if(EntryField.cellOutside !== null) {
		e.preventDefault();
	}

}, true);

window.addEventListener('click', e => {

	const box = EntryField.cellOutside;

	EntryField.cellOutside = null;

	if(box === null || e.detail === 0 || e.composedPath().includes(box)) {
		return;
	}

	e.preventDefault();
	e.stopImmediatePropagation();

	// `reset()` ferme aussi la liste de la case.
	EntryField.reset(box);
	box.qs('.util-omnibox-input').blur();

}, true);

// Le grisé suit le curseur et le focus : il ne reste pas sous un champ qu'on a quitté. Le focus dit le champ
// qu'il quitte ou gagne, la sélection celui qui a le focus.
['focusin', 'focusout'].forEach(type => document.addEventListener(type, e => {

	const box = (e.target instanceof Element) ? EntryField.getBox(e.target) : null;

	if(box !== null) {
		EntryField.showCompletion(box);
	}

}));

// Le texte indicatif d'une lecture parle à qui est dans le champ. Quitté vide, après une écriture ou sans rien
// y avoir tapé, le champ reprend celui de la page : une case du planning se lit comme ses voisines.
document.delegateEventListener('focusout', '.entry-field', function(e) {

	if(
		this.contains(e.relatedTarget) === false &&
		this.qs('.util-omnibox-input').value === '' &&
		this.qs('.util-omnibox-token') === null
	) {
		EntryField.restorePlaceholder(this);
	}

});

document.addEventListener('selectionchange', () => {

	const box = (document.activeElement instanceof Element) ? EntryField.getBox(document.activeElement) : null;

	if(box !== null) {
		EntryField.showCompletion(box);
	}

});

document.delegateEventListener('omniboxload', '.entry-field', function(e) {
	EntryField.load(this, e.detail.json.entry);
});

document.delegateEventListener('click', '[data-entry-cancel]', function(e) {

	e.preventDefault();

	EntryField.cancel(this);

});

// Le champ reçoit un fichier glissé tant que sa liste propose de le déposer, et ne réagit à rien d'autre : un texte
// glissé, un fichier à une autre étape ou sans l'offre, garde le geste du navigateur.
document.delegateEventListener('dragover', '.entry-field .util-omnibox-field', function(e) {

	if(
		e.dataTransfer.types.includes('Files') &&
		EntryAttach.get(EntryField.getBox(this)) !== null
	) {
		MainDrop.over(e, this);
	}

});

document.delegateEventListener('dragleave', '.entry-field .util-omnibox-field', function(e) {

	if(
		this.classList.contains('util-drop-over') &&
		this.contains(e.relatedTarget) === false
	) {
		MainDrop.leave(this);
	}

});

document.delegateEventListener('drop', '.entry-field .util-omnibox-field', function(e) {

	const box = EntryField.getBox(this);
	const attach = EntryAttach.get(box);

	if(
		attach === null ||
		e.dataTransfer.files.length === 0
	) {
		return;
	}

	e.preventDefault();
	MainDrop.leave(this);

	EntryAttach.open(box, attach.url, Array.from(e.dataTransfer.files));

});
