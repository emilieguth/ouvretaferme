/*
 * L'omnibox : un champ unique où l'on cherche, et où ce qu'on a choisi reste sous les
 * yeux en jetons.
 *
 * Le composant ne porte que le châssis — le markup, le clavier, l'ouverture et la
 * fermeture de la liste. Ce qui alimente les suggestions et ce qu'un choix déclenche
 * appartient à la page, et c'est ce qui permet aux deux modes de cohabiter sans que
 * l'utilisateur ait à distinguer lequel il a sous la main :
 *
 * - mode navigation : la suggestion porte une `url`, la choisir change de page. L'état
 *   reste dans la requête, donc le lien partagé et le bouton retour restent justes, et
 *   le rendu reste celui du serveur.
 * - mode local : la suggestion n'a pas d'url, la choisir pose un jeton et émet
 *   l'événement `omnibox` sur la boîte. La page écoute et filtre ce qu'elle a déjà.
 *
 * Rien ne se déclenche tant qu'on n'a rien choisi : le texte tapé ne fait que réduire
 * les suggestions. C'est ce qui rend les deux modes identiques à l'usage — un critère
 * actif est toujours un jeton, jamais du texte resté dans le champ. Un champ qui
 * filtrerait aussi en direct ferait cohabiter deux mécanismes dans le même endroit,
 * dont un seul laisse une trace visible.
 *
 * Délégation sur `document` plutôt qu'un accrochage nœud par nœud : la navigation est
 * ajax, une boîte est remplacée sans prévenir. Un `onrender` ferait le même travail,
 * mais une exception dedans avorte toute la boucle de parseRender et emporterait les
 * autocomplétions de la même page.
 */
class UtilOmnibox {

	// Les variables qui placent la liste, que `keepInView()` pose sur elle quand la page ne les lui donne pas.
	static SIDE_PROPERTIES = ['--util-omnibox-list-top', '--util-omnibox-list-bottom', '--util-omnibox-list-height'];

	static getBox(node) {

		return node.closest('.util-omnibox');

	}

	/*
	 * Les espaces insécables, normale et fine, se replient sur une espace ordinaire : la typographie les
	 * pose devant « ? » ou « ! » sans que personne ne les tape, et la recherche compare des sous-chaînes.
	 * TaskSearchLib::normalize() tient la même forme côté serveur.
	 */
	static normalize(value) {

		return value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[\u00a0\u202f]/g, ' ').trim();

	}

	/*
	 * Les suggestions, dans l'ordre de préférence de leur source :
	 *
	 * 1. celles que la page a posées par setSuggestions() ;
	 * 2. le JSON de l'attribut, quand la page les connaît au rendu ;
	 * 3. l'événement `omniboxsuggest`, pour une page qui les tire de ce qu'elle
	 *    affiche déjà — le plan de culture les relève sur ses propres lignes. C'est
	 *    aussi par là que passera un jour une liste demandée en ajax.
	 *
	 * Le calcul n'est fait qu'une fois par boîte : la liste porte parfois une centaine
	 * d'entrées et se recalcule à chaque frappe.
	 */
	static getSuggestions(box) {

		if(box.omniboxSuggestions === undefined) {

			// Source distante : la liste dépend de ce qui est tapé, elle ne peut pas
			// être connue d'avance. On rend ce qu'on a — rien la première fois — et
			// loadSuggestions() rejouera le rendu quand la réponse arrivera.
			if(box.dataset.suggestionsUrl !== undefined) {

				return [];

			} else if(box.dataset.suggestions !== undefined) {

				try {
					UtilOmnibox.setSuggestions(box, JSON.parse(box.dataset.suggestions));
				} catch(e) {
					UtilOmnibox.setSuggestions(box, []);
				}

			} else {

				box.dispatchEvent(new CustomEvent('omniboxsuggest', {bubbles: true}));

				if(box.omniboxSuggestions === undefined) {
					UtilOmnibox.setSuggestions(box, []);
				}

			}

		}

		return box.omniboxSuggestions;

	}

	/*
	 * Un champ distant peut porter une liste à lui (`data-suggestions-idle`, que l'appelant pose en JS,
	 * comme le « + » d'`EntryCreate`), montrée tant que rien n'est tapé ni posé : il n'y a encore rien
	 * à lire, et le focus ne coûte aucune requête. Relue à chaque rendu, la page peut la changer sans
	 * prévenir le composant.
	 */
	static isIdle(box) {

		return (
			box.dataset.suggestionsIdle !== undefined &&
			UtilOmnibox.isEmpty(box)
		);

	}

	static isEmpty(box) {

		return (
			box.qs('.util-omnibox-input').value === '' &&
			box.qs('.util-omnibox-token') === null
		);

	}

	/*
	 * Les lignes qui reprennent le texte tapé (`typed`) : « Clients nommés dupont ». Elles passent avant les autres,
	 * qu'aucun filtre ne retient pour elles, puisque c'est le texte même qu'elles proposent de chercher. Le texte va
	 * dans l'adresse encodé, et le libellé reste du texte au rendu.
	 */
	static getTyped(box, text) {

		const value = text.trim();

		if(value === '') {
			return [];
		}

		return UtilOmnibox.getSuggestions(box)
			.filter(one => one.typed === true && (one.pattern === undefined || new RegExp(one.pattern).test(value)))
			.map(one => ({
				group: one.group,
				label: one.label.replaceAll('{value}', () => value),
				value: value,
				url: one.url.replaceAll('{value}', () => encodeURIComponent(value)),
				search: ''
			}));

	}

	static getSuggestionsIdle(box) {
		return JSON.parse(box.dataset.suggestionsIdle);
	}

	// `terms` élargit la recherche d'une suggestion à des mots qu'elle n'affiche pas : une question
	// de la FAQ se trouve aussi par sa réponse, sans que la liste la recopie.
	static setSuggestions(box, suggestions) {

		box.omniboxSuggestions = suggestions.map(one => ({...one, search: UtilOmnibox.normalize(one.terms === undefined ? one.label : one.label +' '+ one.terms)}));

	}

	// Ce que la page lit pour filtrer. Un jeton porte son groupe et sa valeur : deux
	// « Carotte », l'une espèce et l'autre variété, ne se confondent pas.
	static getTokens(box) {

		return [...box.qsa('.util-omnibox-token')].map(token => ({
			group: token.dataset.group ?? '',
			value: token.dataset.value ?? '',
			label: token.dataset.label ?? '',
			icon: token.dataset.icon,
			badge: token.dataset.badge,
			done: token.classList.contains('is-done')
		}));

	}

	/*
	 * Les jetons rangés par famille, `{famille: [valeurs]}`.
	 *
	 * C'est la forme que doit lire une page qui filtre, parce que c'est elle qui porte
	 * la règle : dans une famille les critères s'ajoutent (« Ail » et « Artichaut », ce
	 * sont les deux espèces), entre familles ils se croisent (« Ail » et « Germidour »,
	 * c'est l'ail de cette variété-là). Croiser deux critères d'une même famille ne
	 * rendrait jamais rien : aucune ligne n'est deux espèces à la fois.
	 */
	static getTokenGroups(box) {

		const groups = {};

		UtilOmnibox.getTokens(box).forEach(token => (groups[token.group] ??= []).push(token.value));

		return groups;

	}

	/*
	 * Le plafond est par famille, jamais global : rangées famille par famille, quatre-
	 * vingts espèces mangeraient à elles seules une liste plafonnée en tout, et les
	 * variétés comme le matériel ne s'afficheraient jamais à champ vide. Le champ
	 * annonce alors trois choses et n'en montre qu'une.
	 */
	static groupLimit = 8;

	/*
	 * Une famille en puces tient ses choix sur une ou deux lignes au lieu d'une ligne chacun : elle
	 * peut donc tout montrer bien au-delà du plafond d'une liste, les douze mois d'un exercice comme
	 * les moyens de paiement, sans que le déroulant ne s'allonge pour autant.
	 */
	static chipLimit = 24;

	static getChips(box) {
		return (box.dataset.chips === undefined) ? [] : JSON.parse(box.dataset.chips);
	}

	static getChipsRail(box) {
		return (box.dataset.chipsRail === undefined) ? [] : JSON.parse(box.dataset.chipsRail);
	}

	/*
	 * Va chercher les suggestions au serveur, quand la boîte en désigne un.
	 *
	 * Quatre précautions, et aucune n'est facultative :
	 *
	 * - un anti-rebond, sans quoi « carotte » part en sept requêtes ;
	 * - un numéro d'ordre, pris dès la frappe et non au départ de la requête, sans quoi
	 *   « car » répondant après « carotte », ou pendant l'anti-rebond de « carotte »,
	 *   écrase la liste précise par la périmée ;
	 * - une requête sans contexte : `Ajax.Query` verrouille son contexte jusqu'à la
	 *   réponse et lève `LOCK_FAILED` sur la requête suivante, qui ne part alors jamais,
	 *   laissant la liste voilée sur une frappe dépassée ;
	 * - la mémoire de ce qui a été demandé, sans quoi le rendu déclenché par la réponse
	 *   redemanderait aussitôt la même chose.
	 */
	static loadSuggestions(box) {

		const needle = box.qs('.util-omnibox-input').value;

		// Un rendu sans frappe (une flèche, le focus) ne relance pas la lecture déjà en route. Le
		// corps en fait partie : l'appelant qui le change attend une autre réponse au même texte.
		const request = needle +'\n'+ (box.dataset.suggestionsBody ?? '');

		if(box.omniboxReading === true && box.omniboxRequest === request) {
			return;
		}

		clearTimeout(box.omniboxPending);

		const sequence = (box.omniboxSequence = (box.omniboxSequence ?? 0) + 1);

		// Revenu au texte déjà lu (« abc » effacé en « ab »), la lecture de « abc » encore en route
		// ne doit plus rien poser.
		if(box.omniboxLoaded === needle) {
			box.omniboxReading = false;
			box.classList.remove('is-loading');
			return;
		}

		box.omniboxReading = true;
		box.omniboxRequest = request;

		// La toute première demande part sans attendre : à l'ouverture il n'y a rien à
		// regrouper, et un quart de seconde de panneau vide se lit comme une panne. Les
		// suivantes attendent, même tant que la première n'a pas répondu.
		const delay = (box.omniboxLoaded === undefined && box.omniboxReading !== true) ? 0 : 250;

		box.omniboxPending = setTimeout(() => {

			const body = new URLSearchParams();

			Object.entries(JSON.parse(box.dataset.suggestionsBody ?? '{}')).forEach(([key, value]) => body.set(key, value));

			body.set('query', needle);

			box.classList.add('is-loading');

			new Ajax.Query()
				.url(box.dataset.suggestionsUrl)
				.body(body)
				.fetch()
				.then((json) => {

					if(sequence !== box.omniboxSequence) {
						return;
					}

					box.classList.remove('is-loading');
					box.omniboxLoaded = needle;
					box.omniboxReading = false;

					// La réponse renouvelle la liste, elle ne rouvre pas celle d'un champ qu'on a quitté
					// entre-temps : une page peut en porter plusieurs, et seul celui qui a le focus parle.
					// Le rendu a lieu quand même, Entrée attend la liste de ce texte (`afterRead()`).
					const shown = (
						box.qs('.util-omnibox-list.is-open') !== null ||
						box.contains(document.activeElement)
					);

					UtilOmnibox.setSuggestions(box, json.results ?? []);

					if(json.said !== undefined) {
						UtilOmnibox.say(box, json.said, true);
					} else {
						UtilOmnibox.render(box);
					}

					if(shown === false) {
						UtilOmnibox.close(box);
					}

					box.dispatchEvent(new CustomEvent('omniboxload', {bubbles: true, detail: {json: json}}));

					UtilOmnibox.settle(box, true);

				})
				.catch(() => {

					if(sequence !== box.omniboxSequence) {
						return;
					}

					// L'échec ne se mémorise pas : sans ça, la frappe suivante croirait la
					// réponse déjà connue et ne redemanderait jamais. Le voile reste sur la
					// liste précédente, qui est encore ce qu'on a de plus juste.
					box.classList.remove('is-loading');
					box.omniboxLoaded = undefined;
					box.omniboxReading = false;

					// Les suggestions reprises de la boîte remplacée (`inherit()`) ne se prennent pas : sans leur lecture,
					// la liste se ferme comme celle d'une boîte qui n'a encore rien lu.
					if(box.omniboxInherited === true) {
						box.omniboxInherited = undefined;
						box.omniboxSuggestions = undefined;
						UtilOmnibox.close(box);
					}

					UtilOmnibox.settle(box, false);

				});

		}, delay);

	}

	/*
	 * Un geste qui porte sur la liste (Entrée) ou sur le texte (l'écriture d'un appelant) attend la
	 * lecture du texte courant : pris sur la liste d'une frappe dépassée, il choisirait ce qui n'est
	 * plus proposé. `callback` reçoit `false` si la lecture a échoué.
	 *
	 * Le geste porte sur le texte tel qu'il était quand on l'a demandé : « ail », Entrée, puis « 2 »
	 * choisit l'ail, puis tape la quantité. Les caractères tapés au bout du texte pendant l'attente sont
	 * donc retenus hors du champ (`beforeinput`), avec les gestes demandés après eux, qui portent sur le
	 * texte qu'ils complètent, et tout est rendu dans l'ordre après le geste (`replay()`). Un second
	 * geste sans frappe entre les deux porte sur le même texte et remplace le premier. Toute autre
	 * retouche du texte annule l'attente, qui ne porterait plus sur ce qu'on a vu.
	 *
	 * `held` est ce qu'une attente précédente retenait derrière ce geste.
	 */
	static afterRead(box, callback, held = []) {

		const remote = (box.dataset.suggestionsUrl !== undefined);

		if(remote === false || UtilOmnibox.isIdle(box)) {
			callback(true);
			UtilOmnibox.replay(box, held);
			return;
		}

		if(box.omniboxAfterRead !== undefined && box.omniboxHeld.length > 0) {
			box.omniboxHeld.push(callback);
			return;
		}

		box.omniboxAfterRead = callback;
		box.omniboxHeld = held;

		// Une lecture échouée n'a rien laissé en attente : on la relance pour ce texte.
		if(box.omniboxReading !== true) {

			if(box.omniboxLoaded === box.qs('.util-omnibox-input').value) {
				UtilOmnibox.settle(box, true);
			} else {
				UtilOmnibox.loadSuggestions(box);
			}

		}

	}

	static settle(box, ok) {

		// La réponse a pu relancer une lecture (un jeton retiré par `omniboxload`) : l'attente va
		// à la suivante.
		if(box.omniboxReading === true || box.omniboxAfterRead === undefined) {
			return;
		}

		const callback = box.omniboxAfterRead;
		const held = box.omniboxHeld;

		box.omniboxAfterRead = undefined;
		box.omniboxHeld = undefined;

		callback(ok);

		UtilOmnibox.replay(box, held);

	}

	/*
	 * Ce qu'une attente a retenu reprend après son geste, comme s'il l'avait suivi : la frappe continue la
	 * phrase que le geste a laissée dans le champ, et le geste suivant attend la lecture de cette phrase. Un
	 * geste qui en appelle un autre en attente (un choix qui écrit) lui passe le tout.
	 */
	static replay(box, held) {

		if(held.length === 0) {
			return;
		}

		if(box.omniboxAfterRead !== undefined) {
			box.omniboxHeld = held.concat(box.omniboxHeld);
			return;
		}

		const next = held.findIndex(one => typeof one === 'function');
		const text = ((next === -1) ? held : held.slice(0, next)).join('');

		if(text !== '') {

			const input = box.qs('.util-omnibox-input');

			input.value += text;
			input.dispatchEvent(new Event('input', {bubbles: true}));

		}

		if(next !== -1) {
			UtilOmnibox.afterRead(box, held[next], held.slice(next + 1));
		}

	}

	// L'attente renonce, avec les gestes qu'elle retenait, et la frappe retenue revient au bout du texte, où elle a
	// été tapée. La retouche qui annule l'attente porte sur le curseur : dans le texte, il reste où il était ; au bout,
	// il passe derrière la frappe retenue, qui précède la retouche.
	static cancelAfterRead(box) {

		if(box.omniboxAfterRead === undefined) {
			return;
		}

		const held = box.omniboxHeld;

		box.omniboxAfterRead = undefined;
		box.omniboxHeld = undefined;

		const input = box.qs('.util-omnibox-input');
		const start = input.selectionStart;
		const end = input.selectionEnd;
		const inside = (start < input.value.length);

		input.value += held.filter(one => typeof one === 'string').join('');

		if(inside) {
			input.setSelectionRange(start, end);
		}

	}

	// Le geste en attente, suivi de ce qu'il retenait, retiré de la boîte pour qu'un appelant qui remet le champ à
	// neuf le rejoue ensuite par `replay()` sur le texte qu'il y repose.
	static takeAfterRead(box) {

		if(box.omniboxAfterRead === undefined) {
			return [];
		}

		const waiting = [box.omniboxAfterRead, ...box.omniboxHeld];

		box.omniboxAfterRead = undefined;
		box.omniboxHeld = undefined;

		return waiting;

	}

	// Une frappe retenue est du texte que le champ ne montre pas encore.
	static hasHeldText(box) {
		return (box.omniboxAfterRead !== undefined && box.omniboxHeld.some(one => typeof one === 'string'));
	}

	// Sans rien de visé, Entrée prend la première suggestion : le champ ne déclenche rien par
	// lui-même, une frappe suivie d'Entrée resterait sinon sans effet et se lirait comme une panne.
	// Une boîte dont les puces précisent une phrase (`data-chips-explicit`) ne les laisse prendre qu'au
	// clic ou à la flèche : Entrée répétée sur une phrase qui n'écrit pas les poserait l'une après l'autre. Une ligne
	// `explicit` non plus : elle propose un autre geste que la réponse attendue, qu'Entrée ne doit pas lancer par défaut.
	//
	// La page peut garder Entrée sans rien visé pour elle (`omniboxenter`, annulable) : celle qui ne prend qu'un choix
	// unique, et dit sinon pourquoi elle ne prend rien (`say()`). Celle-là annule aussi `omniboxdefault`, qui marquerait
	// sinon une ligne qu'Entrée ne prend pas (`render()`).
	static enter(box) {

		const cursor = box.qs(':is(.util-omnibox-item, .util-omnibox-action).is-cursor');

		if(cursor !== null) {
			UtilOmnibox.pick(box, cursor);
			return;
		}

		const item = UtilOmnibox.getDefault(box);

		if(box.dispatchEvent(new CustomEvent('omniboxenter', {bubbles: true, cancelable: true, detail: {item: item}})) === false) {
			return;
		}

		if(item !== null) {
			UtilOmnibox.pick(box, item);
		}

	}

	// La ligne qu'Entrée prend quand rien n'est visé. Le bouton de la boîte (`renderButton()`) ne se prend à Entrée que
	// sous le curseur : il conclut la saisie. Une valeur retenue (`is-selected`) non plus : son geste la retire, et Entrée
	// ajoute ce qu'on cherche. La marque de cette ligne (`is-default`) n'est pas lue ici : une page peut la taire.
	static getDefault(box) {

		const first = (box.dataset.chipsExplicit === undefined) ?
			'.util-omnibox-item:not(.hide, .is-selected, [data-explicit])' :
			'.util-omnibox-family:not(.util-omnibox-family-chips) .util-omnibox-item:not(.hide, .is-selected, [data-explicit])';

		return box.qs(first);

	}

	/*
	 * Les mots tapés que le jeton n'a pas pris, dans l'ordre où ils l'ont été : « pucerons courgette » pose Courgette et
	 * laisse « pucerons » à chercher. Un mot est pris quand chacune de ses parties se lit dans ce que la suggestion
	 * cherche (`search`), comme le filtre le juge, et comme le catalogue du serveur (`CatalogLib::getSuggestions()`).
	 * Quand aucun ne s'y lit, le jeton a été trouvé autrement, par un synonyme du serveur ou une ligne qui reprend le
	 * texte tapé (`typed`) : il a tout pris, et le champ se vide comme avant.
	 */
	static getRest(box, item) {

		// Le bouton (`renderButton()`) ne porte pas de `search` : rien n'y est pris, le champ se vide.
		const search = item.omniboxSearch ?? '';
		const words = box.qs('.util-omnibox-input').value.split(/\s+/).filter(word => word !== '');

		const isTaken = word => UtilOmnibox.normalize(word)
			.split(/[^a-z0-9]+/)
			.filter(part => part !== '')
			.every(part => search.includes(part));

		const rest = words.filter(word => isTaken(word) === false);

		return (rest.length === words.length) ? '' : rest.join(' ');

	}

	/*
	 * Une phrase que la boîte dit en tête de sa liste, sur une ligne qui ne se choisit pas : elle répond au geste qui
	 * l'a demandée, sur la saisie telle qu'elle était, et la liste qui se refait le temps d'une lecture la garde.
	 * `answer` la dit comme une réponse à la saisie elle-même : la liste rouverte sur le même texte n'est pas relue, et
	 * sans la phrase elle resterait fermée, muette.
	 */
	static say(box, text, answer = false) {

		box.omniboxSaid = {text: text, phrase: UtilOmnibox.getSaidPhrase(box), answer: answer};

		UtilOmnibox.render(box);

	}

	/*
	 * Ce que la boîte dit encore. La phrase tombe dès que la saisie change, quel que soit le chemin, frappe, croix,
	 * jeton retiré ou champ remis à neuf par la page, puisqu'elle parlait de l'ancienne ; et au choix suivant comme à
	 * la fermeture de la liste (`pick()`, `close()`), qui répondent au geste à sa place.
	 */
	static getSaid(box) {

		if(box.omniboxSaid !== undefined && box.omniboxSaid.phrase !== UtilOmnibox.getSaidPhrase(box)) {
			box.omniboxSaid = undefined;
		}

		return box.omniboxSaid?.text;

	}

	static getSaidPhrase(box) {

		return JSON.stringify([
			box.qs('.util-omnibox-input').value,
			UtilOmnibox.getTokens(box).map(token => token.group +'\n'+ token.value)
		]);

	}

	static renderSaid(box, list) {

		const said = UtilOmnibox.getSaid(box);

		if(said === undefined) {
			return;
		}

		const family = document.createElement('div');
		const notice = document.createElement('div');

		// Rangée comme les familles qui la suivent, la phrase commence sous leurs choix.
		family.className = 'util-omnibox-family';
		family.classList.toggle('util-omnibox-family-aside', box.dataset.familyAside !== undefined);
		notice.className = 'util-omnibox-notice';
		notice.textContent = said;

		family.append(notice);
		list.prepend(family);

	}

	static render(box) {

		const list = box.qs('.util-omnibox-list');
		const input = box.qs('.util-omnibox-input');

		if(list === null || input === null) {
			return;
		}

		if(box.classList.contains('util-omnibox-scroll')) {
			UtilOmnibox.sizeInput(input);
		}

		const idle = UtilOmnibox.isIdle(box);
		const remote = (box.dataset.suggestionsUrl !== undefined && idle === false);

		// Vidé, le champ revient à sa liste au repos, qui ne se lit pas : la lecture d'une frappe effacée, en route ou
		// retenue par l'anti-rebond, répondrait sur un champ qui n'attend plus rien, et la page appliquerait la réponse
		// d'une phrase qui n'existe plus.
		if(idle) {
			UtilOmnibox.forgetRead(box);
		} else if(remote) {
			UtilOmnibox.loadSuggestions(box);
		}

		const needle = UtilOmnibox.normalize(input.value);
		const posed = UtilOmnibox.getTokens(box).map(token => token.group +'\n'+ token.value);

		// Un serveur qui cherche sait le faire mieux que ce filtre : synonymes, nom
		// latin, tolérance à la faute. Refiltrer ici jetterait ses bonnes réponses.
		const matches = [
			...((idle || remote) ? [] : UtilOmnibox.getTyped(box, input.value)),
			...(idle ? UtilOmnibox.getSuggestionsIdle(box) : UtilOmnibox.getSuggestions(box))
				.filter(one => one.typed !== true)
				.filter(one => remote || needle === '' || one.search.includes(needle))
				// Ce qu'une famille ne montre que devant du texte tapé, un mois hors des pastilles (`searched`).
				.filter(one => remote || one.searched !== true || needle !== '')
				.filter(one => one.selected === true || posed.includes((one.group ?? '') +'\n'+ (one.value ?? one.label)) === false)
		];

		// L'entrée qui conclut ce que la liste propose (`button`) se pose en bouton hors d'elle, entre elle et le champ :
		// elle ne défile pas avec la liste et garde la même place quelle qu'en soit la longueur.
		const button = matches.find(one => one.button === true);
		const suggestions = matches.filter(one => one !== button);

		const groups = [];
		const chips = UtilOmnibox.getChips(box);
		const chipsRail = UtilOmnibox.getChipsRail(box);
		const icons = suggestions.some(one => one.icon !== undefined || one.vignette !== undefined);

		// Au bureau, une puce prend la forme de ce qu'elle choisit : un mois en pastille de calendrier, une durée dans
		// un rail, un mode de règlement avec son icône. Au téléphone, la liste garde ses puces de texte.
		const shaped = window.matchMedia('(min-width: 768px)').matches;

		suggestions.forEach(one => {

			const group = groups.find(group => group.label === one.group) ?? groups[groups.push({label: one.group, items: []}) - 1];

			group.items.push(one);

		});

		list.replaceChildren();
		box.qsa(':scope > .util-omnibox-action, :scope > .util-omnibox-aside > :is(.util-omnibox-action, .util-omnibox-action-detail)').forEach(node => node.remove());

		if(groups.length === 0 && button === undefined && UtilOmnibox.getSaid(box) === undefined) {
			UtilOmnibox.close(box);
			return;
		}

		if(button !== undefined) {
			UtilOmnibox.renderButton(box, list, button);
		}

		groups.forEach(group => {

			// Chaque famille dans son conteneur : c'est ce qui permet à son en-tête de
			// coller au défilement puis d'être chassé par le suivant. Posés à plat, deux
			// en-têtes collants se superposent au lieu de se relayer.
			const family = document.createElement('div');

			family.className = 'util-omnibox-family';

			const isChips = chips.includes(group.label);

			// Une famille dont les entrées demandent `uncapped` se montre entière : ce sont les lignes d'un
			// récapitulatif, qu'aucune frappe ne filtre et dont la réserve cacherait une partie.
			const uncapped = group.items.some(one => one.uncapped === true);
			const cap = isChips ? UtilOmnibox.chipLimit : UtilOmnibox.groupLimit;

			// Une seule entrée en réserve se montre : la ligne qui la déplierait prendrait sa place. Les valeurs retenues
			// ne comptent pas, aucune n'allant en réserve (`isHidden`).
			const free = group.items.filter(one => one.selected !== true).length;
			const limit = (uncapped || free <= cap + 1) ? group.items.length : cap;

			// Une famille dont les entrées disent `partial` n'est qu'un échantillon, coupé par le serveur : son nombre
			// serait celui de l'échantillon, et c'est la frappe, pas la réserve, qui mène au reste.
			const partial = group.items.some(one => one.partial === true);

			// Une famille dont les entrées portent `folded`, le libellé de la ligne qui la déplie, s'ouvre repliée : seules
			// ses entrées retenues restent en vue, rien n'étant retenu sans se voir, avec celles qui demandent `kept`, et
			// le reste attend un geste. Celle qui demande `foldedBottom` ne se replie qu'au plein écran posé en bas, où
			// ses rangs chasseraient le haut de la liste, et se montre entière ailleurs.
			const foldedBy = group.items.find(one => one.folded !== undefined);
			const folded = (foldedBy?.foldedBottom === true && UtilOmnibox.isFullscreenBottom(box) === false) ? undefined : foldedBy?.folded;

			// Ce qui dépasse le plafond, ou que la famille repliée garde, est rendu caché, pour que la dernière ligne le
			// montre sur place. Une valeur retenue reste en vue dans les deux cas : sa puce est le seul geste qui la retire.
			const isHidden = (one, position) => (one.selected !== true) && ((folded === undefined) ? (position >= limit) : (one.kept !== true));
			const reserve = group.items.filter(isHidden).length;

			family.classList.toggle('util-omnibox-family-chips', isChips);
			family.classList.toggle('util-omnibox-family-aside', box.dataset.familyAside !== undefined);

			// Le rail ne garde rien en réserve : la ligne qui la déplie ne vise que les enfants de la famille.
			const rail = (isChips && shaped && reserve === 0 && chipsRail.includes(group.label)) ? document.createElement('div') : null;

			if(rail !== null) {
				rail.className = 'util-filter-options';
			}

			const title = document.createElement('div');

			title.className = 'util-omnibox-group';
			title.textContent = group.label;

			// Le nombre de la famille dans son titre, quand elle en garde en réserve : le filet qui sépare deux
			// familles le rattache à la sienne, sans qu'il semble compter celle du dessus.
			if(reserve > 0 && partial === false) {

				const count = document.createElement('span');

				count.className = 'util-omnibox-group-count';
				count.textContent = group.items.length;

				title.append(count);

			}

			// Une liste qui ne montre qu'une famille n'a rien à départager : une boîte dont le libellé dit déjà ce qu'elle
			// propose tait son titre (`OmniboxUi::get()`, `loneTitle`), et sa première ligne vient sous le champ.
			if(groups.length > 1 || box.dataset.loneUntitled === undefined) {
				family.append(title);
			}

			group.items.forEach((one, position) => {

				const hidden = isHidden(one, position);

				// Hors de util-omnibox-item, la ligne échappe aux flèches, à Entrée et au clic,
				// qui ne visent que les entrées.
				if(one.notice === true) {

					const notice = document.createElement('div');

					notice.className = 'util-omnibox-notice';
					notice.classList.toggle('hide', hidden);
					notice.textContent = one.label;

					family.append(notice);

					return;

				}

				const item = document.createElement('a');

				item.className = 'util-omnibox-item';

				// Un add, et non un toggle : une classe qu'un script bascule devient un état pour
				// SocleContradictionSentinel (readStates()), et util-filter-option cesserait de borner le socle.
				if(rail !== null) {
					item.classList.add('util-filter-option');
				}

				item.classList.toggle('hide', hidden);
				item.classList.toggle('is-cursor', one.cursor === true && hidden === false);

				// La valeur retenue d'une famille, qui reste à sa place parmi les autres.
				item.classList.toggle('is-selected', one.selected === true);
				item.dataset.group = one.group ?? '';
				item.dataset.value = one.value ?? one.label;
				item.dataset.label = one.label;

				// Ce que la suggestion cherche, que le choix compare à la saisie (`getRest()`).
				item.omniboxSearch = one.search;

				// Le libellé du jeton, quand il ne redit pas celui de la suggestion : la puce « +30 min » pose 1 h 30.
				if(one.token !== undefined) {
					item.dataset.token = one.token;
				}

				if(one.icon !== undefined) {
					item.dataset.icon = one.icon;
				}

				if(one.badge !== undefined) {
					item.dataset.badge = one.badge;
				}

				// La teinte d'une marque (`badge-*`, qui ne pose que `--badge-tint`) ou l'encre d'un état (`util-text-state
				// util-deck-accent-*`), pour qu'une puce prenne la couleur que sa valeur a dans la liste.
				if(one.tint !== undefined && isChips) {
					item.dataset.tint = '';
					item.classList.add(...one.tint.split(' '));
				}

				// La teinte d'une marque dont la couleur est une donnée, posée comme le `--badge-tint` de cette marque.
				if(one.color !== undefined && isChips) {
					item.dataset.tint = '';
					setBadgeTint(item, one.color);
				}

				// Une ligne qui mène à un autre geste que celui que la liste attend ne se prend qu'au clic ou à la flèche (`enter()`).
				if(one.explicit === true) {
					item.dataset.explicit = '';
				}

				/*
				 * La vignette est facultative, et la suggestion porte son href entier :
				 * le composant n'a pas à connaître le sprite du package qui l'alimente,
				 * ni à deviner qu'un symbole y existe. Ce qu'aucun sprite ne porte, un
				 * avatar ou une photo, arrive en `vignette`, du HTML rendu par le serveur
				 * comme `sub`, à la même place.
				 *
				 * Dès qu'une entrée en porte une, toutes réservent la place, vide s'il
				 * le faut : sans ça les libellés démarrent à deux abscisses différentes
				 * et la liste se lit comme deux colonnes mal rangées. Les puces n'ont
				 * pas de colonne à aligner, et ne la réservent pas.
				 */
				if(one.vignette !== undefined) {

					const vignette = document.createElement('span');

					vignette.className = 'util-omnibox-item-icon';
					vignette.innerHTML = one.vignette;

					item.append(vignette);

				} else if(isChips && shaped && one.icon !== undefined) {

					// Une puce n'a pas de colonne à aligner : seule celle qui a une icône la porte.
					const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
					const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');

					svg.setAttribute('class', 'util-omnibox-item-icon');
					use.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', one.icon);
					use.setAttribute('href', one.icon);

					svg.append(use);
					item.append(svg);

				} else if(icons && isChips === false) {

					const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');

					svg.setAttribute('class', 'util-omnibox-item-icon');

					if(one.icon !== undefined) {

						const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');

						use.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', one.icon);
						use.setAttribute('href', one.icon);

						svg.append(use);

					}

					item.append(svg);

				}

				// Le cachet (`stamp`, un mot) et l'ami d'une offre (`friend`, du HTML rendu par le serveur) suivent le
				// libellé dans la même boite, pour passer à la ligne avec lui plutôt que de serrer le détail.
				const label = document.createElement('span');

				label.className = 'util-omnibox-item-label';
				label.textContent = one.label;

				if(one.stamp) {

					const stamp = document.createElement('span');

					stamp.className = 'util-stamp ml-1';
					stamp.textContent = one.stamp;

					label.append(stamp);

				}

				if(one.friend) {

					const friend = document.createElement('span');

					// L'espace ordinaire d'un ami dans une phrase, et non la marge du cachet : l'ami suit le mot.
					friend.className = 'util-friend-inline';
					friend.innerHTML = one.friend;

					label.append(' ', friend);

				}

				// La seconde ligne est du HTML rendu par le serveur, le libellé reste du texte.
				if(one.sub !== undefined) {

					const body = document.createElement('span');
					const sub = document.createElement('span');

					body.className = 'util-omnibox-item-body';
					sub.className = 'util-omnibox-item-sub';
					sub.innerHTML = one.sub;

					body.append(label, sub);
					item.append(body);

				} else if(one.stamp || one.friend) {
					item.append(label);
				} else if(isChips && shaped && one.calendar !== undefined) {

					const day = document.createElement('span');
					const month = document.createElement('span');

					item.classList.add('util-calendar');
					day.className = 'util-calendar-day';
					day.textContent = one.calendar[0];
					month.className = 'util-calendar-month';
					month.textContent = one.calendar[1];

					item.append(day, month);

				} else if(isChips) {
					// Le libellé d'une puce garde sa boite : l'ellipse qui la borne à la largeur de sa famille
					// (component.css) ne prend pas sur un texte nu.
					item.append(label);
				} else {
					item.append(document.createTextNode(one.label));
				}

				// Ce qui lève une ambiguïté sans faire partie du nom : deux variétés
				// « Black Beauty » ne se distinguent que par leur espèce. Poussé à droite
				// et effacé, pour rester lisible sans concurrencer le libellé.
				if(one.detail !== undefined) {

					const detail = document.createElement('span');

					detail.className = 'util-omnibox-item-detail';
					detail.textContent = one.detail;

					item.append(detail);

				}

				// Le bouton dit ce que fait le choix de la ligne, sans ouvrir un second geste : la ligne
				// reste la seule cible du clic, d'Entrée et du doigt. Une ligne déjà faite n'a plus rien à
				// proposer, elle porte sa coche à la place.
				if(one.done === true) {

					const done = document.createElement('span');

					done.className = 'util-omnibox-item-done';
					done.append(UtilOmnibox.getCheck(box));

					item.append(done);

				} else if(one.action !== undefined) {

					const action = document.createElement('span');

					action.className = 'btn btn-sm btn-success util-omnibox-item-action';
					action.append(UtilOmnibox.getCheck(box), document.createTextNode(' '+ one.action));

					item.append(action);

				}

				// Une suggestion qui mène ailleurs est un vrai lien : elle s'ouvre dans
				// un nouvel onglet, se copie, et fonctionne sans le JS de la liste.
				if(one.url !== undefined) {

					item.href = one.url;

					if(one.fill !== undefined) {
						item.dataset.fill = JSON.stringify(one.fill);
					}

					// Le délégué de navigation ajax (ajax.js, 'a[href]') est enregistré avant
					// celui de la liste et ne peut pas être arrêté depuis lui : sans ce
					// jalon, un clic charge la page deux fois, par lui puis par pick().
					item.dataset.ajaxNavigation = 'never';

				}

				(rail ?? family).append(item);

				// La puce « Autre mois » pose son sélecteur à la suite de la rangée, fermé ou à l'année qu'il montrait.
				if(one.months !== undefined) {

					item.dataset.months = '';
					family.insertAdjacentHTML('beforeend', one.months);

					MainOmniboxMonths.show(box, family.lastElementChild, box.omniboxMonths ?? null);

				}

			});

			if(rail !== null) {
				family.append(rail);
			}

			// La dernière ligne de la famille montre sur place ce qu'elle garde en réserve. C'est une entrée, que les
			// flèches, Entrée, le clic et le doigt atteignent comme les autres (`pick()`), et son chevron se pose là où
			// une ligne porte sa vignette.
			if(reserve > 0) {

				const more = document.createElement('a');

				more.className = 'util-omnibox-item util-omnibox-more';
				more.append(box.qs('.util-omnibox-more-template').content.cloneNode(true));

				if(folded !== undefined) {
					more.dataset.folded = '';
					more.append(document.createTextNode(folded));
				} else if(partial) {
					more.append(document.createTextNode(list.dataset.morePartial));
				} else {
					more.append(document.createTextNode(list.dataset.more.replace('{count}', reserve)));
				}

				family.append(more);

			}

			// Le bout d'un échantillon dit le geste qui mène au reste. Caché avec la réserve, il vient en dernier quand on la déplie.
			if(partial) {

				const notice = document.createElement('div');

				notice.className = 'util-omnibox-notice';
				notice.classList.toggle('hide', reserve > 0);

				// La place de la vignette, comme sur une entrée : la phrase commence sous les noms.
				if(icons) {

					const slot = document.createElementNS('http://www.w3.org/2000/svg', 'svg');

					slot.setAttribute('class', 'util-omnibox-item-icon');

					notice.append(slot);

				}

				notice.append(document.createTextNode((input.value === '') ? list.dataset.partialIdle : list.dataset.partialTyped));

				family.append(notice);

			}

			list.append(family);

		});

		UtilOmnibox.renderSaid(box, list);

		// Ce qu'une page garde dans la liste d'un rendu à l'autre, que celui-ci vient de vider, y revient avant que la
		// liste se mesure, focus compris (`EntryField.placePad()`).
		box.dispatchEvent(new CustomEvent('omniboxrender', {bubbles: true}));

		// La ligne qu'Entrée prendra se marque comme au survol, tant que rien n'est visé : une page qui garde Entrée la
		// tait (`omniboxdefault`, annulable, comme `omniboxenter`). La flèche la retire en posant son curseur (`move()`),
		// la souris en survolant une autre ligne (le `pointerover` délégué, plus bas). Une liste rendue sous la souris
		// n'en marque pas : ses lignes, recréées, ne se disent survolées qu'à l'image suivante, et la marque passerait
		// d'une image sur la première à chaque frappe. La liste, elle, reste et se lit survolée. Au doigt, le survol
		// resté sur la dernière ligne touchée ne compte pas.
		if(
			box.qs(':is(.util-omnibox-item, .util-omnibox-action).is-cursor') === null &&
			(document.body.dataset.touch === 'yes' || list.matches(':hover') === false)
		) {

			const next = UtilOmnibox.getDefault(box);

			if(next !== null && box.dispatchEvent(new CustomEvent('omniboxdefault', {bubbles: true, cancelable: true, detail: {item: next}}))) {
				next.classList.add('is-default');
			}

		}

		// Comme les listes de l'autocomplete et des menus déroulants, au-dessus des en-têtes de tableau
		// collants (z-index 99, reboot.css) qui suivent la boîte dans la page.
		const opening = (list.classList.contains('is-open') === false);

		if(opening) {
			list.style.zIndex = Lime.getZIndex();
		}

		list.classList.add('is-open');

		if(opening) {
			UtilOmnibox.keepInScreen(list);
			UtilOmnibox.keepInView(box, list);
		}

		// Le bouton, refait à chaque rendu, suit la liste où elle s'est posée.
		const action = list.parentElement.qs(':scope > .util-omnibox-action');

		if(action !== null) {
			action.style.zIndex = list.style.zIndex;
			action.style.translate = list.style.translate;
			UtilOmnibox.followSide(list, action);
		}

	}

	/*
	 * Le bouton se choisit comme une entrée, que les flèches, Entrée, le clic et le doigt atteignent (`pick()`), sans en
	 * prendre la classe, dont le fond de survol et de curseur couvrirait le sien. Il ne porte que son verbe : son détail se
	 * lit en tête de la liste, du côté du bouton, sur une ligne qui ne se choisit pas.
	 */
	static renderButton(box, list, one) {

		const button = document.createElement('a');

		button.className = 'btn btn-primary btn-lg util-omnibox-action';
		button.classList.toggle('is-cursor', one.cursor === true);
		button.dataset.group = one.group ?? '';
		button.dataset.value = one.value ?? one.label;
		button.dataset.label = one.label;
		button.textContent = one.label;

		// La boîte qui a une place à côté de sa liste (`OmniboxUi::get(aside: TRUE)`) y range le bouton, et son détail
		// au-dessus de lui, sous ce que la page y pose : ils ne se glissent plus entre le champ et les choix, qui ne
		// bougent pas quand ils paraissent.
		const aside = box.qs(':scope > .util-omnibox-aside');

		if(aside !== null) {
			aside.append(button);
		} else {
			list.before(button);
		}

		if(one.detail === undefined && one.sub === undefined) {
			return;
		}

		// La ligne du détail reprend ce que la ligne d'une entrée porte : sa vignette, son détail et sa seconde ligne,
		// du HTML rendu par le serveur.
		const detail = document.createElement('div');

		detail.className = 'util-omnibox-notice util-omnibox-action-detail';

		if(one.vignette !== undefined) {

			const vignette = document.createElement('span');

			vignette.className = 'util-omnibox-item-icon';
			vignette.innerHTML = one.vignette;

			detail.append(vignette);

		}

		const body = document.createElement('span');

		body.className = 'util-omnibox-item-body';

		if(one.detail !== undefined) {
			body.append(document.createTextNode(one.detail));
		}

		if(one.sub !== undefined) {

			const sub = document.createElement('span');

			sub.className = 'util-omnibox-item-sub';
			sub.innerHTML = one.sub;

			body.append(sub);

		}

		detail.append(body);

		if(aside !== null) {
			button.before(detail);
		} else {
			list.append(detail);
		}

	}

	/*
	 * Une liste plus large que son champ peut sortir de l'écran, comme celle de la case d'un jour de récolte
	 * dans une grille qui défile de côté : le CSS ne connaît pas l'abscisse du champ, et seule la mesure dit
	 * de combien la décaler pour la tenir à 1rem du bord. Elle se refait à chaque ouverture, la grille ayant
	 * pu défiler depuis la précédente, et part d'un décalage remis à zéro, sans quoi le nouveau s'ajouterait
	 * à l'ancien. La largeur de la liste ne dépend pas de ce qu'elle porte : pendant la frappe, rien ne bouge.
	 * Une liste qui tient dans l'écran garde sa place au pixel près, la liste en plein écran comprise.
	 */
	static keepInScreen(list) {

		list.style.translate = '';

		const bounds = list.getBoundingClientRect();
		const width = document.documentElement.clientWidth;

		if(bounds.left >= 0 && bounds.right <= width) {
			return;
		}

		const margin = rem();

		let shift = Math.min(0, width - margin - bounds.right);

		if(bounds.left + shift < margin) {
			shift = margin - bounds.left;
		}

		list.style.translate = shift +'px 0';

	}

	/*
	 * Une liste ouverte près du bas de ce qui la rogne, la fenêtre ou un ancêtre qui défile comme la fenêtre d'un
	 * panneau, s'ouvre au-dessus du champ quand la place y est plus grande, par les variables qui retournent la liste
	 * d'un champ posé en bas de l'écran (`--util-omnibox-list-top`, `--util-omnibox-list-bottom`). Quand son plafond ne
	 * tient d'aucun côté, elle prend la hauteur que lui laisse le côté choisi (`--util-omnibox-list-height`). Le côté se
	 * choisit sur ce plafond et non sur ce que la liste porte, que la recherche remplit après l'ouverture : rien ne bouge
	 * pendant la frappe. Une page qui place elle-même la liste pose ces variables sur la boîte ou sur un ancêtre, et la
	 * liste, qui en hérite, reste où elle la met. Le champ du menu les pose juste après le rendu
	 * (`EntryField.sizeList()`), d'où la mesure au cadre suivant, qui précède encore le premier affichage de la liste.
	 */
	static keepInView(box, list) {

		UtilOmnibox.SIDE_PROPERTIES.forEach(property => list.style.removeProperty(property));

		if(box.classList.contains('is-fullscreen')) {
			return;
		}

		requestAnimationFrame(() => {

			if(list.classList.contains('is-open') === false) {
				return;
			}

			const style = window.getComputedStyle(list);

			if(UtilOmnibox.SIDE_PROPERTIES.some(property => style.getPropertyValue(property) !== '')) {
				return;
			}

			// La liste se place contre ce qui la positionne, la boîte ou, repliée, son bloc principal.
			const field = (list.offsetParent ?? box).getBoundingClientRect();
			const view = UtilOmnibox.getVisibleBounds(box);
			const opened = list.getBoundingClientRect();
			// Sans plafond, celui d'une page qui le lève, la liste tient à ce qu'elle porte.
			const ceiling = parseFloat(style.maxHeight) || list.scrollHeight;
			const margin = rem();

			// L'écart entre le champ et la liste, celui du bouton qui conclut la saisie compris, vaut des deux côtés.
			const offset = opened.top - field.bottom;
			const below = view.bottom - margin - opened.top;

			if(ceiling <= below) {
				return;
			}

			const above = field.top - offset - margin - view.top;

			if(above > below) {
				list.style.setProperty('--util-omnibox-list-top', 'auto');
				list.style.setProperty('--util-omnibox-list-bottom', 'calc(100% + var(--util-omnibox-list-gap))');
			}

			const room = Math.max(above, below);

			if(ceiling > room) {
				list.style.setProperty('--util-omnibox-list-height', Math.max(room, 0) +'px');
			}

			const action = list.parentElement.qs(':scope > .util-omnibox-action');

			if(action !== null) {
				UtilOmnibox.followSide(list, action);
			}

		});

	}

	// Le bouton qui conclut la saisie se pose du côté de la liste ; la hauteur n'est qu'à elle.
	static followSide(list, action) {

		['--util-omnibox-list-top', '--util-omnibox-list-bottom'].forEach(property => {
			action.style.setProperty(property, list.style.getPropertyValue(property));
		});

	}

	/*
	 * Le haut et le bas de ce qu'on voit d'une boîte : la zone visible de l'écran, que le clavier d'une tablette réduit
	 * sans changer `innerHeight`, coupée par chaque ancêtre dont le défilement rogne ce qui en sort. Un ancêtre fixé
	 * sort sa descendance du rognage des ancêtres au-dessus de lui : la remontée s'y arrête. Dans un panneau, la feuille
	 * ou la fenêtre qui porte la boîte coupe aussi le haut, la feuille du téléphone par un clip-path que la remontée ne
	 * voit pas (lime.css), et ce qui colle à ses bords, sa tête et son pied, cache ce qui passe dessous. La barre
	 * collante d'une page n'est pas comptée.
	 */
	static getVisibleBounds(box) {

		const viewport = window.visualViewport;

		let top = viewport.offsetTop;
		let bottom = viewport.offsetTop + viewport.height;

		for(let node = box.parentElement; node !== null && node !== document.body; node = node.parentElement) {

			const style = window.getComputedStyle(node);

			if(style.overflowY !== 'visible') {

				const bounds = node.getBoundingClientRect();

				top = Math.max(top, bounds.top + node.clientTop);
				bottom = Math.min(bottom, bounds.top + node.clientTop + node.clientHeight);

			}

			if(style.position === 'fixed') {
				break;
			}

		}

		const panel = box.closest('.panel');

		// Les bornes de la tête et du pied d'un panneau sont celles de `Lime.Form.revealError()` (lime.js:1568).
		if(panel !== null) {

			top = Math.max(top, box.closest('.panel > :not(.panel-backdrop)').getBoundingClientRect().top);
			panel.qs('.panel-header', header => top = Math.max(top, header.getBoundingClientRect().bottom));
			panel.qs('.panel-footer:not(:empty)', footer => bottom = Math.min(bottom, footer.getBoundingClientRect().top));

		}

		return {top, bottom};

	}

	/*
	 * Le texte tapé d'une boîte `util-omnibox-scroll`, ou son texte indicatif, garde sa largeur par `field-sizing`,
	 * que Firefox ignore : il y garderait ses 20 caractères par défaut, que la queue compterait. Même repli que le
	 * titre d'une note (`NoteUpdate.sizeTitle()`), un caractère de plus pour le curseur ; `OmniboxUi::get()` pose le
	 * premier au rendu. `render()` le recalcule à chaque frappe ; une page qui change le texte ou le texte indicatif
	 * sans frappe le recalcule elle-même.
	 */
	static sizeInput(input) {
		input.size = Math.max(Math.max(input.value.length, input.placeholder.length) + 1, 2);
	}

	/*
	 * Au doigt, la recherche prend l'écran.
	 *
	 * Même règle de déclenchement que les autocomplétions du framework — `data-touch`
	 * posé une fois sur le body — et non un palier de largeur : ce qui change le geste,
	 * c'est le doigt, pas le nombre de pixels. Une tablette large se pilote au doigt, un
	 * navigateur rétréci à la souris.
	 *
	 * Le mécanisme est celui d'`AutocompleteField.move()` : un jalon prend la place de la
	 * boîte, la boîte part dans une enveloppe fixée en haut de l'écran, et une couche
	 * d'historique rend le bouton retour du téléphone au geste qu'on attend de lui.
	 * Sans elle, « retour » quitterait la page au lieu de refermer la recherche.
	 *
	 * Le champ posé en bas (`OmniboxUi::get(fullscreenBottom: TRUE)`) suit au contraire la largeur : il
	 * n'est en bas que sous la condition qui y met la nav, et au-dessus, au doigt comme à la souris, il
	 * reste à sa place dans la colonne. Sans boîte, la question est celle du doigt.
	 */
	static isFullscreen(box = null) {

		if(box?.matches('[data-fullscreen="bottom"]')) {
			return window.matchMedia('not all and (min-width: 1100px) and (min-height: 600px)').matches;
		} else {
			return document.body.matches('[data-touch="yes"]');
		}

	}

	static isFullscreenBottom(box) {
		return box.omniboxPlaceholder !== undefined && box.matches('[data-fullscreen="bottom"]');
	}

	static openFullscreen(box) {

		// Une boîte posée en place (`OmniboxUi::get(fullscreen: FALSE)`) y reste au doigt aussi.
		if(UtilOmnibox.isFullscreen(box) === false || box.matches('[data-inline]') || box.omniboxPlaceholder !== undefined) {
			return;
		}

		const placeholder = document.createElement('div');

		placeholder.className = 'util-omnibox-placeholder';

		box.before(placeholder);
		box.omniboxPlaceholder = placeholder;

		const wrapper = document.createElement('div');

		wrapper.className = 'util-omnibox-wrapper';
		wrapper.style.zIndex = Lime.getZIndex();

		document.body.append(wrapper);
		wrapper.append(box);

		box.classList.add('is-fullscreen');
		document.body.classList.add('util-omnibox-fullscreen-open');

		if(box.matches('[data-fullscreen="bottom"]')) {

			wrapper.classList.add('util-omnibox-wrapper-bottom');
			document.body.classList.add('util-omnibox-fullscreen-bottom-open');

			UtilOmnibox.followViewport(box, wrapper);
			UtilOmnibox.showTail(box);

		}

		// Déplacer un nœud lui fait perdre le focus : sans ce rappel, le panneau s'ouvre
		// et le clavier ne monte pas, alors que c'est le geste qui vient de le demander.
		// Le framework corrige la même chose au même endroit dans ses autocomplétions.
		// Rappeler focus() ici ne boucle pas : openFullscreen() rend la main tout de
		// suite tant que le jalon est posé.
		box.qs('.util-omnibox-input').focus();

		Lime.History.pushLayer(wrapper, () => UtilOmnibox.unmountFullscreen(box), document.location.href, null);

	}

	/*
	 * Le clavier du téléphone réduit la zone visible sans changer la fenêtre : l'enveloppe se cale sur
	 * `visualViewport` pour que le champ reste juste au-dessus de lui. La zone visible se relit aussi sur
	 * le redimensionnement de la fenêtre, parce que celui de `visualViewport` arrive parfois avant que sa
	 * hauteur ait bougé.
	 */
	static followViewport(box, wrapper) {

		const viewport = window.visualViewport;

		const follow = () => {
			const height = viewport.height;
			const top = viewport.offsetTop;
			wrapper.style.setProperty('--util-omnibox-viewport-height', height +'px');
			wrapper.style.setProperty('--util-omnibox-viewport-top', top +'px');
		};

		follow();

		viewport.addEventListener('resize', follow);
		viewport.addEventListener('scroll', follow);
		window.addEventListener('resize', follow);

		box.omniboxViewport = follow;

	}

	/*
	 * La sortie du plein écran, pour tous les gestes qui ne viennent pas du retour du navigateur : elle dépile la
	 * couche d'historique que l'ouverture a posée, et le démontage suit (`unmountFullscreen()`). Refermer sans
	 * dépiler laisserait une entrée morte, sur laquelle le retour suivant ne ferait rien. La promesse se résout
	 * une fois la boîte rendue à la page et le défilement de la couche restauré : ce qui défile ensuite attend.
	 */
	static closeFullscreen(box) {

		if(box.omniboxPlaceholder === undefined) {
			return Promise.resolve();
		}

		return Lime.History.popLayer(box.closest('.util-omnibox-wrapper')) || Promise.resolve();

	}

	static unmountFullscreen(box) {

		const placeholder = box.omniboxPlaceholder;

		if(placeholder === undefined) {
			return;
		}

		placeholder.before(box);
		placeholder.remove();

		box.omniboxPlaceholder = undefined;

		if(box.omniboxViewport !== undefined) {

			window.visualViewport.removeEventListener('resize', box.omniboxViewport);
			window.visualViewport.removeEventListener('scroll', box.omniboxViewport);
			window.removeEventListener('resize', box.omniboxViewport);

			box.omniboxViewport = undefined;

		}

		document.body.classList.remove('util-omnibox-fullscreen-bottom-open');

		box.classList.remove('is-fullscreen');
		document.body.classList.remove('util-omnibox-fullscreen-open');

		qsa('.util-omnibox-wrapper', wrapper => wrapper.remove());

		// Le champ repart dans la page : lui laisser le focus rouvrirait le clavier sur
		// un écran qu'on vient de demander à revoir.
		box.qs('.util-omnibox-input').blur();

		UtilOmnibox.close(box);
		UtilOmnibox.fold(box);

	}

	// Ce que la boîte disait (`say()`) répondait à un geste fait sur la liste ouverte : il ne survit pas à sa fermeture,
	// sauf la réponse à la saisie, qui vaut tant que le texte ne change pas (`getSaid()`).
	static close(box) {

		if(box === null || box === undefined) {
			return;
		}

		if(box.omniboxSaid?.answer !== true) {
			box.omniboxSaid = undefined;
		}

		box.qs('.util-omnibox-list')?.classList.remove('is-open');

	}

	/*
	 * Un clic dans le champ qui avait déjà le focus ne passe pas par le focusin : après un choix à la souris, qui
	 * referme la liste sans quitter le champ, ou après Échap, il la rouvre comme la frappe ou une flèche. Le plein
	 * écran garde le geste du doigt, qui n'y rouvre rien.
	 */
	static reopen(box, input) {

		const pressedFocused = box.omniboxPressedFocused;
		box.omniboxPressedFocused = undefined;

		if(
			pressedFocused !== true ||
			document.activeElement !== input ||
			box.omniboxPlaceholder !== undefined ||
			box.qs('.util-omnibox-list.is-open') !== null
		) {
			return;
		}

		UtilOmnibox.render(box);

	}

	/*
	 * Échap renonce à la lecture en route avec la liste : sa réponse, arrivée après, rouvrirait sous
	 * le curseur ce qu'on vient de fermer. Le texte reste, la frappe ou une flèche le relisent.
	 */
	static dismiss(box) {

		UtilOmnibox.cancelAfterRead(box);
		UtilOmnibox.abandonRead(box);
		UtilOmnibox.close(box);

	}

	// Le numéro d'ordre avance sans requête : la réponse de la lecture en route ne sera plus la dernière demandée.
	// Le geste qui l'attendait part avec elle, et la frappe qu'il retenait aussi, puisqu'on renonce au texte (la croix,
	// un champ remis à neuf). Échap, qui garde le texte, rend d'abord la frappe au champ (`dismiss()`).
	static abandonRead(box) {

		clearTimeout(box.omniboxPending);

		box.omniboxSequence = (box.omniboxSequence ?? 0) + 1;
		box.omniboxReading = false;
		box.omniboxAfterRead = undefined;
		box.omniboxHeld = undefined;
		box.classList.remove('is-loading');

	}

	// Un champ vidé, au clavier (`render()`), par la croix ou par un appelant qui le remet à neuf : ce qui se tapera
	// ensuite est une autre phrase, lue même si elle redit l'ancienne.
	static forgetRead(box) {

		UtilOmnibox.abandonRead(box);
		box.omniboxLoaded = undefined;

	}

	/*
	 * Au bureau, une boîte repliée n'est qu'une loupe tant qu'on n'y cherche rien. Le champ ne s'y
	 * montre que le temps de la saisie, ou tant qu'un critère est posé, et il se replie dès qu'on en
	 * sort ; au téléphone, il reste ouvert. C'est la feuille de style qui décide, d'après la largeur,
	 * `is-unfolded` et `is-filled`.
	 */
	static unfold(box) {

		box.classList.add('is-unfolded');

		box.qs('.util-omnibox-input').focus();

	}

	static fold(box) {

		if(box.classList.contains('util-omnibox-folded') === false) {
			return;
		}

		// Une lecture encore en route rouvrirait la liste sous la loupe en répondant : repliée, la boîte
		// n'attend plus rien.
		UtilOmnibox.forgetRead(box);

		box.qs('.util-omnibox-input').value = '';
		box.classList.remove('is-unfolded');

		UtilOmnibox.close(box);

	}

	static move(box, delta) {

		const items = [...box.qsa('.util-omnibox-item:not(.hide), .util-omnibox-action')];

		if(items.length === 0) {
			return;
		}

		const current = items.findIndex(one => one.classList.contains('is-cursor'));
		const next = (current === -1) ? (delta > 0 ? 0 : items.length - 1) : (current + delta + items.length) % items.length;

		items.forEach(one => one.classList.remove('is-cursor', 'is-default'));

		items[next].classList.add('is-cursor');
		items[next].scrollIntoView({block: 'nearest'});

	}

	// La ligne qui déplie laisse sa place à la première entrée qu'elle montrait, où le curseur passe s'il était sur elle.
	static showMore(more) {

		// La réserve est faite des enfants cachés de la famille, pas de ce qu'une entrée cache en elle-même.
		const family = more.closest('.util-omnibox-family');
		const first = family.qs(':scope > .hide');

		family.qsa(':scope > .hide', one => one.classList.remove('hide'));

		if(more.classList.contains('is-cursor')) {
			first.classList.add('is-cursor');
		}

		more.remove();

		first.scrollIntoView({block: 'nearest'});

		// Une famille repliée par le serveur se replierait au rendu suivant : la page qui l'a repliée apprend
		// qu'on l'a ouverte, par la première entrée qu'elle montrait. La réserve d'une famille trop longue n'a rien
		// à dire, la frappe suivante la refait.
		if(more.dataset.folded !== undefined) {
			family.dispatchEvent(new CustomEvent('omniboxunfold', {bubbles: true, detail: {item: first}}));
		}

	}

	// Un choix qui mène ailleurs suit la règle d'un lien du site (ajax.js, délégué de 'a[href]') : une ancre ou
	// une adresse d'une autre origine change la page sans ajax, le reste passe par ajax avec la boîte pour
	// contexte, qui refuse un second envoi tant que le premier n'est pas revenu.
	static navigate(box, link, keep = false, rest = '') {

		const href = link.getAttribute('href');

		if(href.startsWith('#') || Ajax.Navigation.isUrlValid(href) === false) {
			window.location = href;
			return;
		}

		// En plein écran, la couche d'historique se dépile avant de naviguer : dépilée après, son retour en arrière
		// tomberait sur l'adresse que la navigation vient de poser.
		if(box.omniboxPlaceholder !== undefined) {

			UtilOmnibox.closeFullscreen(box).then(() => {
				// Démontée, la boîte a repris sa place dans la page, où sa remplaçante prendra la même.
				const reopen = (keep || rest !== '') ? UtilOmnibox.reopenAfter(box, href, rest) : () => {};

				new Ajax.Navigation(box)
					.url(href)
					.fetch()
					.then(json => {
						UtilOmnibox.fill(link, json);
						reopen();
					});
			});

			return;

		}

		// La navigation ajax ne réécrit que le contenu de la page : une boîte posée hors de lui, comme celle de
		// la barre latérale, y survivrait avec sa liste ouverte et le focus. Elle se referme au retour de la
		// requête et pas avant : un second clic retombe ainsi sur la suggestion, que le verrou refuse, et non
		// sur le lien de la page que la liste couvrait.
		const close = () => {
			UtilOmnibox.close(box);
			box.qs('.util-omnibox-input').blur();
		};

		// Les mots que le jeton n'a pas pris rouvrent la recherche sur la page d'arrivée, comme l'appui long (`pick()`).
		const reopen = (keep || rest !== '') ? UtilOmnibox.reopenAfter(box, href, rest) : () => {};

		new Ajax.Navigation(box)
			.url(href)
			.fetch()
			.then(json => {
				close();
				UtilOmnibox.fill(link, json);
				reopen();
			}, close);

	}

	/*
	 * Ce qui rouvre la recherche après la navigation d'un appui long (`MainOmniboxPress`). La réponse a remplacé la
	 * boîte posée dans le contenu de la page : sa remplaçante est celle qui tient son rang parmi les boîtes du
	 * document, la page étant la même liste à un critère près. Une suggestion qui mène à une autre page n'a pas de
	 * recherche à rouvrir. Rendre le focus au champ rouvre la liste par le focusin, et le plein écran avec lui.
	 *
	 * Les mots que le jeton n'a pas pris (`rest`) vont dans le champ rouvert. Une boîte posée hors du contenu survit à la
	 * navigation avec toute sa saisie, que `pick()` ne vide pas avant de partir : vers une autre page, elle ne garde que
	 * ces mots, ceux du jeton ayant servi. Quand le jeton les a tous pris, rien ne la réécrit et elle garde sa saisie,
	 * comme avant ce reste.
	 */
	static reopenAfter(box, href, rest = '') {

		if(new URL(href, document.location.href).pathname !== document.location.pathname) {

			return () => {
				if(rest !== '' && box.isConnected) {
					box.qs('.util-omnibox-input').value = rest;
				}
			};

		}

		const index = [...document.querySelectorAll('.util-omnibox')].indexOf(box);

		return () => {

			const next = box.isConnected ? box : document.querySelectorAll('.util-omnibox')[index];

			if(next === undefined) {
				return;
			}

			if(next !== box) {
				UtilOmnibox.inherit(box, next);
			}

			const input = next.qs('.util-omnibox-input');

			if(rest !== '') {
				input.value = rest;
			}

			if(document.activeElement === input) {
				UtilOmnibox.render(next);
			} else if(next.classList.contains('util-omnibox-folded')) {
				UtilOmnibox.unfold(next);
			} else {
				input.focus();
			}

		};

	}

	/*
	 * La remplaçante d'une boîte dont les suggestions viennent d'une route (`suggestionsUrl`) n'a encore rien lu : rouverte
	 * telle quelle, sa liste resterait fermée le temps de sa première lecture, et l'appui long se lirait comme une
	 * fermeture. D'ici là, elle montre les suggestions de la boîte qu'elle remplace, chaque valeur que ses jetons posent
	 * marquée retenue. Leurs adresses sont celles d'avant le choix et perdraient le critère qu'on vient de poser : aucune
	 * ne se prend jusqu'à la première lecture (`pick()`), et un échec de cette lecture les retire. La liste reste sous le
	 * pointeur, pour qu'un clic sur elle ne tombe pas sur la page.
	 */
	static inherit(box, next) {

		if(next.dataset.suggestionsUrl === undefined || next.omniboxSuggestions !== undefined || box.omniboxSuggestions === undefined) {
			return;
		}

		const posed = UtilOmnibox.getTokens(next).map(token => token.group +'\n'+ token.value);

		next.omniboxSuggestions = box.omniboxSuggestions.map(one => ({...one, selected: posed.includes((one.group ?? '') +'\n'+ (one.value ?? one.label))}));
		next.omniboxInherited = true;

		next.addEventListener('omniboxload', () => next.omniboxInherited = undefined, {once: true});

	}

	// Un choix qui porte des valeurs à poser (`fill`) les écrit dans les champs du panneau que sa réponse a ouvert
	// (`__panel`), et nulle part quand elle n'en ouvre pas, une réponse d'erreurs ou une page entière : un texte
	// saisi ne voyage pas dans l'adresse, qui finit dans les journaux et dont la longueur est bornée, ni dans un
	// corps, qu'un panneau n'accepte pas (`SmartPanelTemplate::build()`). Le champ reste à la personne, et le
	// formulaire le valide à l'envoi comme toute saisie.
	static fill(link, json) {

		if(link.dataset.fill === undefined || json.__panel === undefined) {
			return;
		}

		// Le panneau est rendu avant que la navigation ne se résolve (`Ajax.Navigation.renderOk()`).
		const panel = document.getElementById(json.__panel);

		Object.entries(JSON.parse(link.dataset.fill)).forEach(([name, value]) => {
			panel.qsa('form [name="'+ CSS.escape(name) +'"]', field => {
				field.value = value;
				field.dispatchEvent(new Event('input', {bubbles: true}));
			});
		});

	}

	static pick(box, item, keep = false) {

		if(box.omniboxInherited === true) {
			return;
		}

		box.omniboxSaid = undefined;

		if(item.classList.contains('util-omnibox-more')) {

			UtilOmnibox.showMore(item);

			// Le clic a fait quitter le champ, et les flèches ne parcourraient plus la liste dépliée. Le focus y
			// revient sans le focusin, qui la rendrait de nouveau repliée. En plein écran, la liste est celle d'un écran
			// tactile, où il rouvrirait le clavier.
			if(box.omniboxPlaceholder === undefined) {
				box.omniboxRefocus = true;
				box.qs('.util-omnibox-input').focus();
				box.omniboxRefocus = undefined;
			}

			return;

		}

		if(box.dispatchEvent(new CustomEvent('omniboxpick', {bubbles: true, cancelable: true, detail: {item: item}})) === false) {
			return;
		}

		const rest = UtilOmnibox.getRest(box, item);

		if(item.href) {
			UtilOmnibox.navigate(box, item, keep, rest);
			return;
		}

		UtilOmnibox.addToken(box, item.dataset.group, item.dataset.value, item.dataset.token ?? item.dataset.label);

		const input = box.qs('.util-omnibox-input');

		input.value = rest;

		UtilOmnibox.change(box);

		// L'appui long (`MainOmniboxPress`) garde la liste ouverte, plein écran compris, pour enchaîner un autre choix :
		// elle se redessine avec celui-ci retenu. Les mots que le jeton n'a pas pris la gardent aussi : ils sont le
		// choix suivant, et la liste se refait sur eux.
		if(keep || rest !== '') {

			if(box.omniboxPlaceholder === undefined) {
				box.omniboxRefocus = true;
				input.focus();
				box.omniboxRefocus = undefined;
			}

			UtilOmnibox.render(box);
			return;

		}

		// Au doigt, choisir applique et referme tout : le panneau couvre l'écran, et y
		// rester devant une liste vidée de ce qu'on vient de prendre ne laisse rien à
		// faire ni rien à voir. Poser un second critère se fait en rouvrant, ce qui est
		// un geste de plus mais jamais une impasse.
		//
		// À la souris la boîte reste en place : seule la liste se referme, parce que ce
		// qu'on vient de choisir a changé ce qu'il y a derrière et que le premier geste
		// est de le regarder. Reprendre la frappe, une flèche ou un clic dans le champ la rouvre.
		if(box.omniboxPlaceholder !== undefined) {

			UtilOmnibox.closeFullscreen(box);

		} else if(document.body.dataset.touch === 'yes') {

			// Une boîte qui ne prend pas l'écran au doigt, comme celle de l'étal : le champ quitte le focus pour que le
			// clavier se range et laisse voir ce que le choix vient de filtrer.
			input.blur();

			UtilOmnibox.close(box);

		} else {

			// Rendre le focus au champ déclenche le focusin, qui rouvrirait la liste sur la
			// recherche vide : il se tait pendant ce focus-là.
			box.omniboxRefocus = true;
			input.focus();
			box.omniboxRefocus = undefined;

			UtilOmnibox.close(box);

		}

	}

	// La coche d'une suggestion, clonée d'un gabarit posé par le serveur pour la même raison que le jeton.
	static getCheck(box) {

		return box.qs('.util-omnibox-check-template').content.firstElementChild.cloneNode(true);

	}

	// Le jeton est cloné d'un gabarit posé par le serveur : son icône est celle du
	// thème, que le JS ne sait pas fabriquer.
	static addToken(box, group, value, label, icon = undefined, badge = undefined) {

		// Un critère par famille : le nouveau remplace l'ancien au lieu de s'y
		// ajouter, pour les écrans où deux espèces à la fois n'ont pas de sens.
		if(box.dataset.singleByGroup !== undefined) {
			box.qsa('.util-omnibox-token', token => {
				if(token.dataset.group === (group ?? '')) {
					token.remove();
				}
			});
		}

		const token = box.qs('.util-omnibox-token-template').content.firstElementChild.cloneNode(true);

		token.dataset.group = group ?? '';
		token.dataset.value = value ?? label;
		token.dataset.label = label;

		const labelNode = document.createElement('span');
		labelNode.className = 'util-omnibox-token-label';
		labelNode.textContent = label;
		token.prepend(labelNode);

		if(badge !== undefined) {
			token.dataset.badge = badge;
			labelNode.after(document.createRange().createContextualFragment(badge));
		}

		if(icon !== undefined) {

			const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
			const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');

			svg.setAttribute('class', 'util-omnibox-token-icon');
			use.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', icon);
			use.setAttribute('href', icon);

			svg.append(use);
			token.prepend(svg);

			token.dataset.icon = icon;

		}

		// Repliée, la boîte pose ses jetons sur leur rangée, devant « Tout effacer ».
		(box.qs('.util-omnibox-clear-all') ?? box.qs('.util-omnibox-tail')).before(token);

		// Des pages appellent addToken() sans change() derrière : le champ suit donc chaque jeton posé.
		UtilOmnibox.synchronizeFields(box);
		UtilOmnibox.showTail(box);

		return token;

	}

	/*
	 * Une boîte qui porte `data-name` est un champ de formulaire : chaque jeton poste sa valeur dans un
	 * champ caché `<name>[]`. Les champs suivent la boîte et non son contenu, parce qu'openFullscreen()
	 * l'accroche à document.body, hors du formulaire : ils restent alors à la suite du jalon, qui tient sa
	 * place. Ils se refont d'après les jetons, qui restent le seul endroit où le choix se lit.
	 */
	static synchronizeFields(box) {

		if(box.dataset.name === undefined) {
			return;
		}

		const anchor = box.omniboxPlaceholder ?? box;

		while(anchor.nextElementSibling !== null && anchor.nextElementSibling.matches('input[data-omnibox-field]')) {
			anchor.nextElementSibling.remove();
		}

		const fields = UtilOmnibox.getTokens(box).map(token => {

			const field = document.createElement('input');

			field.type = 'hidden';
			field.name = box.dataset.name +'[]';
			field.value = token.value;
			field.dataset.omniboxField = '';

			return field;

		});

		anchor.after(...fields);

	}

	/*
	 * Poser, remplacer ou retirer un critère depuis la page.
	 *
	 * Un écran peut avoir d'autres façons de choisir qu'un déroulant — le plan de
	 * culture pose sa semaine en cliquant sur la graduation. Le jeton reste alors le
	 * seul endroit où le critère se lit et s'efface, et c'est ce qui compte : un filtre
	 * posé ailleurs et visible ailleurs se perd.
	 *
	 * `previous` désigne le jeton à retirer quand la valeur change (une semaine dont on
	 * a modifié les actions n'a plus la même). `value` à NULL ne fait que retirer.
	 */
	static setToken(box, group, value, label, previous = null) {

		box.qsa('.util-omnibox-token', token => {
			if(token.dataset.group === group && token.dataset.value === (previous ?? value)) {
				token.remove();
			}
		});

		value === null || UtilOmnibox.addToken(box, group, value, label);

		UtilOmnibox.change(box);

	}

	/*
	 * Un jeton validé (`is-done`) se corrige au lieu de se retirer : la page qui l'a posé le rend au champ
	 * (`omniboxretype`). Seule sa croix le retire (`isTokenCross()`).
	 */
	static retypeToken(token) {

		const box = UtilOmnibox.getBox(token);

		box.dispatchEvent(new CustomEvent('omniboxretype', {bubbles: true, detail: {token: token}}));

		UtilOmnibox.showTail(box);

	}

	/*
	 * Au-delà de deux rangs, les jetons du plein écran posé en bas défilent dans le champ (component.css) : le champ
	 * revient au bout, sur le dernier jeton et le texte tapé, quand un jeton s'y pose ou qu'on en rouvre un rang plus
	 * haut.
	 */
	static showTail(box) {

		if(UtilOmnibox.isFullscreenBottom(box) === false) {
			return;
		}

		// Un appel par jeton posé (`addToken()`) : la mesure attend le dernier, une seule fois par image.
		if(box.omniboxTailFrame !== undefined) {
			return;
		}

		box.omniboxTailFrame = requestAnimationFrame(() => {
			box.omniboxTailFrame = undefined;
			const field = box.qs('.util-omnibox-field');
			field.scrollTop = field.scrollHeight;
		});

	}

	// La croix est tout ce qui suit le libellé, jusqu'au bout du jeton : sous le doigt, l'icône seule serait trop petite.
	static isTokenCross(token, e) {
		return e.clientX >= token.qs('.util-omnibox-token-label').getBoundingClientRect().right;
	}

	static removeToken(token) {

		const box = UtilOmnibox.getBox(token);

		token.remove();

		UtilOmnibox.change(box);

		// Le critère retiré redevient proposable, mais seulement si la liste est déjà
		// ouverte : retirer un jeton n'est pas une demande de suggestions.
		box.qs('.util-omnibox-list.is-open') === null || UtilOmnibox.render(box);

	}

	static clear(box) {

		box.qsa('.util-omnibox-token', token => token.remove());

		const input = box.qs('.util-omnibox-input');

		input.value = '';

		UtilOmnibox.forgetRead(box);

		/*
		 * Reprendre le focus est ce qu'il faut à la souris : on efface pour retaper.
		 *
		 * Au doigt, non : le focus rouvrirait le panneau plein écran et ferait monter le
		 * clavier, alors que la croix demandait exactement le contraire — effacer et
		 * rendre la main sur ce qu'on regarde. Dans le panneau déjà ouvert, en revanche,
		 * on reste dans la recherche : effacer y est une étape, pas une sortie.
		 */
		if(UtilOmnibox.isFullscreen(box) === false || box.omniboxPlaceholder !== undefined) {
			input.focus();
		}

		UtilOmnibox.change(box);
		UtilOmnibox.close(box);

	}

	static change(box) {

		box.classList.toggle('is-filled', box.qs('.util-omnibox-token') !== null);

		UtilOmnibox.synchronizeFields(box);
		UtilOmnibox.countFilters();

		box.dispatchEvent(new CustomEvent('omnibox', {bubbles: true}));

	}

	/*
	 * Dans l'en-tête d'un écran, les jetons tiennent sur un rang et défilent sous la queue du champ :
	 * quand ils débordent, le nombre de filtres posés dit qu'il y en a d'autres sous le fondu. Un jeton
	 * seul se voit coupé, le nombre ne s'affiche qu'à partir de deux.
	 *
	 * Toutes les largeurs se lisent avant la moindre écriture, sinon chaque lecture recalculerait la
	 * mise en page entière.
	 */
	static countFilters() {

		const measures = [];

		// Ailleurs, les jetons passent à la ligne ou défilent pour d'autres raisons (le filtre de sol de
		// l'assolement) : un nombre de filtres n'y désignerait rien de caché.
		qsa('.util-page-header-search .util-omnibox-filters', badge => {

			const field = badge.closest('.util-omnibox-field');

			// Le nombre déjà affiché élargit la queue : sa place ne compte pas dans le débordement, sans
			// quoi il se maintiendrait de lui-même une fois les jetons retirés.
			const badgeWidth = (badge.textContent === '') ? 0 : badge.offsetWidth + parseFloat(getComputedStyle(badge.parentNode).columnGap);

			measures.push({
				badge: badge,
				tokens: field.qsa('.util-omnibox-token').length,
				overflows: (field.scrollWidth - badgeWidth > field.clientWidth)
			});

		});

		measures.forEach(({badge, tokens, overflows}) => {
			badge.textContent = (tokens >= 2 && overflows) ? badge.dataset.label.replace('{value}', tokens) : '';
		});

	}

}

/*
 * Le sélecteur de mois d'une famille qui n'en montre que quelques-uns (`OmniboxUi::getMonthSelector()`) : sa puce
 * « Autre mois » l'ouvre ou le ferme sous la rangée, et ses flèches changent l'année montrée. Les mois d'une année
 * cachée, comme ceux du sélecteur fermé, portent `hide`, que les flèches du clavier sautent. L'année ouverte se garde
 * sur la boîte (`omniboxMonths`) : la liste redessinée, à la réponse de la route des factures, la rouvre.
 */
class MainOmniboxMonths {

	// `year` à null ferme le sélecteur, qui garde alors en place l'année qu'il montrera.
	static show(box, panel, year) {

		box.omniboxMonths = year;

		if(year !== null) {
			panel.dataset.year = year;
		}

		const shown = year ?? Number(panel.dataset.year);

		// Fermé par `hidden` et non par `hide` : « Voir les N autres » montre les enfants `hide` de la famille, et
		// ouvrirait un sélecteur sans mois à choisir.
		panel.hidden = (year === null);

		panel.qsa(':scope > [data-year]', block => {

			const current = (Number(block.dataset.year) === shown);

			block.classList.toggle('hide', current === false);
			block.qsa('.util-omnibox-item', item => item.classList.toggle('hide', year === null || current === false));

		});

	}

	// Le focus revient au champ sans rouvrir la liste par le focusin, comme après « Voir les N autres » (`pick()`). En
	// plein écran, il rouvrirait le clavier du téléphone.
	static refocus(box) {

		if(box.omniboxPlaceholder === undefined) {
			box.omniboxRefocus = true;
			box.qs('.util-omnibox-input').focus();
			box.omniboxRefocus = undefined;
		}

	}

}

// Choisir la puce, au clic, par Entrée ou à l'appui long, ouvre ou ferme le sélecteur au lieu de poser un jeton.
document.delegateEventListener('omniboxpick', '.util-omnibox', function(e) {

	const item = e.detail.item;

	if(item.dataset.months === undefined) {
		return;
	}

	e.preventDefault();

	const panel = item.closest('.util-omnibox-family').qs('.util-omnibox-months');
	const open = panel.hidden;

	MainOmniboxMonths.show(this, panel, open ? Number(panel.dataset.year) : null);
	MainOmniboxMonths.refocus(this);

});

document.delegateEventListener('click', '.util-omnibox-months-step[data-months-year]', function(e) {

	e.preventDefault();

	const box = UtilOmnibox.getBox(this);

	MainOmniboxMonths.show(box, this.closest('.util-omnibox-months'), Number(this.dataset.monthsYear));
	MainOmniboxMonths.refocus(box);

});

document.addEventListener('navigation.wakeup', () => UtilOmnibox.countFilters());
window.addEventListener('resize', () => UtilOmnibox.countFilters());

// Pendant qu'un geste attend la lecture (`afterRead()`), un caractère tapé au bout du texte est retenu, et
// l'effacement du dernier caractère retenu le reprend. Le reste, une insertion ailleurs, un collage, une composition
// au clavier du téléphone que le navigateur ne laisse pas retenir, annule le geste.
document.delegateEventListener('beforeinput', '.util-omnibox-input', function(e) {

	const box = UtilOmnibox.getBox(this);

	if(box.omniboxAfterRead === undefined) {
		return;
	}

	const end = (this.selectionStart === this.value.length && this.selectionEnd === this.value.length);

	const last = box.omniboxHeld.at(-1);

	if(e.inputType === 'insertText' && end && e.cancelable) {
		e.preventDefault();
		box.omniboxHeld.push(e.data);
	} else if(e.inputType === 'deleteContentBackward' && end && typeof last === 'string' && e.cancelable) {
		e.preventDefault();
		box.omniboxHeld.pop();
	} else {
		UtilOmnibox.cancelAfterRead(box);
	}

});

// Un texte changé par un appelant annule aussi le geste en attente.
document.delegateEventListener('input', '.util-omnibox-input', function() {

	const box = UtilOmnibox.getBox(this);

	UtilOmnibox.cancelAfterRead(box);

	UtilOmnibox.render(box);

});

document.delegateEventListener('focusin', '.util-omnibox-input', function() {

	const box = UtilOmnibox.getBox(this);

	if(box.omniboxRefocus === true) {
		return;
	}

	UtilOmnibox.openFullscreen(box);
	UtilOmnibox.render(box);

});

document.delegateEventListener('keydown', '.util-omnibox-input', function(e) {

	const box = UtilOmnibox.getBox(this);

	if(e.key === 'ArrowDown' || e.key === 'ArrowUp') {

		e.preventDefault();

		if(box.qs('.util-omnibox-list.is-open') === null) {
			UtilOmnibox.render(box);
		}

		UtilOmnibox.move(box, e.key === 'ArrowDown' ? 1 : -1);

	} else if(e.key === 'Enter') {

		e.preventDefault();

		UtilOmnibox.afterRead(box, ok => {
			if(ok) {
				UtilOmnibox.enter(box);
			}
		});

	} else if(e.key === 'Escape') {

		// Un plein écran dont le champ est vide n'a rien à garder : fermer la liste d'abord le laisserait réduit
		// au champ seul. Une liste au repos s'ouvre sur un champ vide, d'où cette branche en tête.
		if(box.omniboxPlaceholder !== undefined && UtilOmnibox.isEmpty(box)) {
			UtilOmnibox.dismiss(box);
			UtilOmnibox.closeFullscreen(box);
		} else if(box.qs('.util-omnibox-list.is-open') !== null || box.omniboxReading === true) {
			UtilOmnibox.dismiss(box);
		} else if(box.omniboxPlaceholder !== undefined) {
			UtilOmnibox.closeFullscreen(box);
		} else if(box.classList.contains('is-unfolded')) {
			this.blur();
			UtilOmnibox.fold(box);
		} else {
			this.value = '';
			UtilOmnibox.render(box);
		}

	} else if(e.key === 'Backspace' && this.value === '' && UtilOmnibox.hasHeldText(box) === false) {

		// Le geste attendu de tout champ à jetons : effacer le dernier posé, ou le rouvrir quand il est validé. Il
		// n'atteint que ce qui se voit : un jeton que le plein écran du bas efface (`data-aside`) partirait sans
		// que rien ne bouge à l'écran.
		const tokens = [...box.qsa(UtilOmnibox.isFullscreenBottom(box) ? '.util-omnibox-token:not([data-aside])' : '.util-omnibox-token')];

		if(tokens.length > 0) {

			e.preventDefault();

			const last = tokens[tokens.length - 1];

			if(last.href) {
				UtilOmnibox.navigate(box, last);
			} else if(last.classList.contains('is-done')) {
				UtilOmnibox.retypeToken(last);
			} else {
				UtilOmnibox.removeToken(last);
			}

		}

	}

});

// La souris qui survole une autre ligne que celle qu'Entrée prendrait lui retire sa marque : deux lignes du même fond ne
// diraient plus laquelle Entrée prend. Le doigt n'y touche pas, son survol reste sur la dernière ligne touchée.
document.delegateEventListener('pointerover', '.util-omnibox .util-omnibox-item:not(.is-default)', function(e) {

	if(e.pointerType === 'mouse') {
		UtilOmnibox.getBox(this).qs('.util-omnibox-item.is-default')?.classList.remove('is-default');
	}

});

// Une liste montrée à plat, hors de toute omnibox, n'a pas de boîte où poser un choix : la page
// design system en présente ainsi, et son clic reste celui du navigateur.
document.delegateEventListener('click', '.util-omnibox :is(.util-omnibox-item, .util-omnibox-action)', function(e) {

	// Un lien laisse le navigateur faire, sauf clic modifié : un nouvel onglet doit
	// rester possible sur une suggestion qui mène ailleurs.
	if(this.href && (e.ctrlKey || e.metaKey || e.shiftKey)) {
		return;
	}

	e.preventDefault();

	UtilOmnibox.pick(UtilOmnibox.getBox(this), this);

});

document.delegateEventListener('click', '.util-omnibox-token', function(e) {

	if(this.href) {
		return;
	}

	e.preventDefault();

	// Le premier clic d'un double clic a déjà retiré ou rouvert son jeton, et le suivant a pris sa place sous le
	// pointeur : le second clic ne le touche pas.
	if(e.detail > 1) {
		return;
	}

	if(this.classList.contains('is-done') && UtilOmnibox.isTokenCross(this, e) === false) {
		UtilOmnibox.retypeToken(this);
		return;
	}

	UtilOmnibox.removeToken(this);

});

document.delegateEventListener('keydown', '.util-omnibox-token:not([href])', function(e) {

	if(['Enter', 'Delete', 'Backspace'].includes(e.key) === false) {
		return;
	}

	// Dans un `<fieldset disabled>`, le jeton reste atteignable par Tab : la saisie inactive le garde tel quel. La
	// propriété `disabled` de la saisie ne voit pas le fieldset, `:disabled` voit les deux.
	if(UtilOmnibox.getBox(this).qs('.util-omnibox-input').matches(':disabled')) {
		return;
	}

	e.preventDefault();

	// Au clavier, Suppr tient lieu de la croix d'un jeton validé.
	if(this.classList.contains('is-done') && e.key !== 'Delete') {
		UtilOmnibox.retypeToken(this);
		return;
	}

	/*
	 * Le focus reste dans la rangée, pour enchaîner les retraits, et ne retombe pas sur la page. Le clic ne le
	 * reporte pas : au doigt, le rendre au champ ferait monter le clavier.
	 *
	 * La rangée se relit après le retrait, que l'écouteur de l'événement omnibox peut prolonger d'autres retraits.
	 */
	const box = UtilOmnibox.getBox(this);
	const position = [...box.qsa('.util-omnibox-token')].indexOf(this);

	UtilOmnibox.removeToken(this);

	const tokens = [...box.qsa('.util-omnibox-token')];
	const token = tokens[Math.min(position, tokens.length - 1)];

	if(token !== undefined) {
		token.focus();
		return;
	}

	const input = box.qs('.util-omnibox-input');

	// Repliée et vide, la boîte cache son champ : la loupe qui le déplie le remplace.
	if(input.checkVisibility() === false) {
		box.qs('.util-omnibox-unfold').focus();
		return;
	}

	// Retirer un jeton n'est pas une demande de suggestions : le focusin du champ se tait.
	box.omniboxRefocus = true;
	input.focus();
	box.omniboxRefocus = undefined;

});

document.delegateEventListener('click', '.util-omnibox-clear, .util-omnibox-clear-all', function(e) {

	if(this.href) {
		return;
	}

	e.preventDefault();

	UtilOmnibox.clear(UtilOmnibox.getBox(this));

});

document.delegateEventListener('click', '.util-omnibox-unfold', function(e) {

	e.preventDefault();

	UtilOmnibox.unfold(UtilOmnibox.getBox(this));

});

// Partir au clavier referme la liste, et replie la boîte qui se replie, de quelque élément qu'on en sorte :
// le champ, une suggestion, un jeton de la rangée ou « Tout effacer ». Une page porte parfois plusieurs
// boîtes, et le focus qui passe à l'une ne doit pas laisser la liste de l'autre couvrir la sienne. Un
// clic ailleurs referme aussi, mais par le délégué du document et non ici : le clic sur une suggestion
// fait quitter le champ avant d'arriver à la suggestion, et la liste se fermerait sous le pointeur.
document.delegateEventListener('focusout', '.util-omnibox', function(e) {

	if(e.relatedTarget === null || this.contains(e.relatedTarget)) {
		return;
	}

	UtilOmnibox.close(this);

	if(this.classList.contains('util-omnibox-folded')) {
		UtilOmnibox.fold(this);
	}

});

// Cliquer dans le cadre, mais à côté du champ, met le curseur dedans : le cadre a
// l'apparence d'un champ de saisie, il doit se comporter comme tel.
document.delegateEventListener('click', '.util-omnibox-field', function(e) {

	if(e.target.closest('a, input') === null) {
		this.qs('.util-omnibox-input').focus();
	} else if(e.target.matches('.util-omnibox-input')) {
		UtilOmnibox.reopen(UtilOmnibox.getBox(this), e.target);
	}

});

// Le focus se lit à l'appui, avant que le clic ne le donne : un champ qui le reçoit par ce clic a déjà rouvert sa
// liste par le focusin, et ce clic n'y ajoute rien (`reopen()`).
document.delegateEventListener('pointerdown', '.util-omnibox-input', function() {
	UtilOmnibox.getBox(this).omniboxPressedFocused = (document.activeElement === this);
});

// Dans l'enveloppe plein écran, l'espace laissé libre sous la liste est la sortie :
// c'est le geste attendu d'un panneau qui couvre tout, à côté du bouton retour.
document.delegateEventListener('click', '.util-omnibox-wrapper', function(e) {

	if(e.target === this) {
		UtilOmnibox.closeFullscreen(this.qs('.util-omnibox'));
	}

});

document.delegateEventListener('click', '.util-omnibox-back', function() {
	UtilOmnibox.closeFullscreen(UtilOmnibox.getBox(this));
});

// Un clic hors de la boîte referme les suggestions : la liste couvre ce qu'on lit. Une liste ouverte hors
// d'une boîte, comme celles que la page du design system montre à plat, n'a rien à refermer.
// Le chemin du clic se lit tel qu'il était au clic (`composedPath()`) : un élément de la boîte retiré par
// son propre clic, suggestion refaite à son choix ou jeton ôté, a quitté le document quand le clic arrive
// ici, et `contains()` le dirait hors de la boîte, dont la liste se refermerait.
// Une boîte repliée garde `contains()` : ôter un jeton la replie, le champ ayant perdu le focus au clic. La ligne
// qui déplie une famille, retirée par son clic (`showMore()`), se lit par le chemin : elle laisse la liste ouverte.
document.addEventListener('click', function(e) {

	const path = e.composedPath();
	const isMore = path.some(node => node instanceof Element && node.classList.contains('util-omnibox-more'));

	qsa('.util-omnibox .util-omnibox-list.is-open', list => {

		if(path.includes(list.closest('.util-omnibox')) === false) {
			list.classList.remove('is-open');
		}

	});

	qsa('.util-omnibox-folded.is-unfolded', box => {

		if(box.contains(e.target) === false && (isMore && path.includes(box)) === false && box.omniboxPlaceholder === undefined) {
			UtilOmnibox.fold(box);
		}

	});

});

// Le clavier du téléphone s'ouvre après la liste, qui s'est mesurée sur l'écran entier et passerait sous lui : chaque
// changement de la zone visible la remesure, et elle prend la place qui reste au-dessus du clavier (`keepInView()`).
window.visualViewport?.addEventListener('resize', () => {

	qsa('.util-omnibox .util-omnibox-list.is-open', list => {
		UtilOmnibox.keepInView(list.closest('.util-omnibox'), list);
	});

});

/*
 * L'appui long sur une suggestion, à la souris comme au doigt : tenu 250 ms, il la choisit comme le clic, sans refermer
 * la recherche (`pick()`), pour enchaîner un autre choix. Il suit `MainListPress` (listPress.js) : un défilement
 * l'emporte, par `pointercancel` ou au-delà du seuil, le clic qui termine l'appui est avalé, et au doigt le menu du
 * navigateur ne s'ouvre pas. Il est tenu deux fois moins longtemps que les autres appuis longs (décidé le 2026-11-30),
 * parce qu'il choisit ce que choisirait le clic : un appui court pris pour long ne fait que garder la liste ouverte. À
 * la souris, le délai reste sous la seconde après laquelle Firefox ouvre l'aperçu d'un lien tenu, que la page ne peut
 * pas empêcher.
 */
class MainOmniboxPress {

	static DELAY = 250;

	// Au-delà, le doigt défile : le seuil de `MainListPress.THRESHOLD`
	static THRESHOLD = 8;

	static press = null;

	// Un appui long vient d'aboutir : le clic qui le termine, s'il en vient un, est le sien. Sa réponse a pu redessiner
	// la liste, ou la page, sous le pointeur : ce clic est avalé quelle que soit sa cible.
	static swallow = false;

	// `contextmenu` ne dit pas quel pointeur l'a ouvert.
	static pointerType = 'mouse';

	// La ligne qui déplie une famille n'est pas un choix, et une liste montrée hors de toute boîte n'a rien à garder.
	static getItem(target) {
		return (target instanceof Element) ? target.closest('.util-omnibox .util-omnibox-item:not(.util-omnibox-more)') : null;
	}

	static down(e) {

		this.pointerType = e.pointerType;
		this.swallow = false;

		// Un clic modifié garde le sien, qui ouvre un lien dans un autre onglet.
		if(e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey) {
			return;
		}

		const item = this.getItem(e.target);

		if(item === null) {
			return;
		}

		this.cancel();

		this.press = {
			item,
			x: e.clientX,
			y: e.clientY,
			timer: setTimeout(() => this.fire(), this.DELAY)
		};

	}

	static move(e) {

		if(this.press === null) {
			return;
		}

		if(Math.abs(e.clientX - this.press.x) > this.THRESHOLD || Math.abs(e.clientY - this.press.y) > this.THRESHOLD) {
			this.cancel();
		}

	}

	static cancel() {

		if(this.press !== null) {
			clearTimeout(this.press.timer);
			this.press = null;
		}

	}

	static fire() {

		const {item} = this.press;

		this.press = null;

		// Une lecture a pu refaire la liste sous le pointeur.
		if(item.isConnected === false) {
			return;
		}

		this.swallow = true;

		UtilOmnibox.pick(UtilOmnibox.getBox(item), item, true);

	}

	// Seul un clic de pointeur (`detail` à 1 au moins) termine l'appui : celui d'Entrée au clavier reste un choix.
	static click(e) {

		if(e.detail === 0 || this.swallow === false) {
			return;
		}

		this.swallow = false;

		e.preventDefault();
		e.stopPropagation();

	}

	static contextmenu(e) {

		if(this.pointerType !== 'mouse' && this.getItem(e.target) !== null) {
			e.preventDefault();
		}

	}

}

// En capture sur `window`, comme le clic : un écran qui arrête l'appui avant le document ne doit pas laisser au clic
// suivant l'avalement d'un appui long qui n'a pas fini par un clic.
window.addEventListener('pointerdown', e => MainOmniboxPress.down(e), true);
document.addEventListener('pointermove', e => MainOmniboxPress.move(e));
document.addEventListener('pointerup', () => MainOmniboxPress.cancel());
document.addEventListener('pointercancel', () => MainOmniboxPress.cancel());
document.addEventListener('scroll', () => MainOmniboxPress.cancel(), true);
document.addEventListener('contextmenu', e => MainOmniboxPress.contextmenu(e));
// Sur `window`, avant les écouteurs du document : celui des suggestions, et celui qui referme la liste d'un clic ailleurs.
window.addEventListener('click', e => MainOmniboxPress.click(e), true);
