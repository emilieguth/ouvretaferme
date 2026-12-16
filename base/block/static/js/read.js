/**
 * Ce que la lecture d'un bloc demande au navigateur, et rien de l'éditeur (`block.js`) : ce fichier
 * n'est chargé que par le rendu des types qui en ont besoin, la vidéo
 * (`BlockTypeUi::getVideoFrame()`), en lecture comme dans l'éditeur, l'instant d'une étape
 * (`BlockTypeUi::getStepAt()`) et les réponses qui ont une meilleure (`BlockTypeUi::renderAnswers()`),
 * en lecture seulement, les onglets et l'accordéon (`BlockTypeUi::renderComposite()`), en lecture
 * comme dans l'éditeur.
 *
 * Une vidéo ne demande rien à son hébergeur tant qu'on ne l'a pas lancée : le cadre ne porte qu'un
 * lien, et l'adresse du lecteur attend dans `data-block-video`, composée par le serveur depuis la
 * liste des hébergeurs, avec ce qui le fait démarrer. Le clic pose le lecteur à la place du lien et
 * du nom de l'hébergeur, et retient le navigateur de suivre le lien, qui mène au même lecteur
 * sans démarrage et ne sert que sans script. Avec Ctrl ou Cmd, le lien garde son geste et s'ouvre dans
 * un autre onglet.
 *
 * Un hébergeur refuse un lecteur dont il ne connait pas l'origine, et la politique de référent du
 * document peut être plus stricte que ce qu'il attend : le lien (`BlockTypeUi::getVideoFrame()`) et
 * le lecteur posé ici déclarent donc chacun la leur, qui n'annonce que l'origine de la page.
 *
 * Seul un enfant direct d'un cadre de vidéo est écouté : le sélecteur lit une parenté, que le rendu
 * du type est seul à écrire (`BlockTypeUi::getVideoFrame()`), et non un attribut, qu'il suffit de
 * savoir nommer. Le script n'a ainsi pas à connaitre ce que chaque texte de la page laisse passer
 * (`BlockTypeTest::testVideo()` fige que celui d'un bloc ne produit pas cette parenté). L'adresse
 * lue reste jugée ici : une adresse qui n'est pas en `https:` n'est jamais posée, et le lien garde
 * alors son geste.
 *
 * Le clic s'écoute sur le document : rien n'est à armer à l'arrivée d'un écran, et une leçon atteinte
 * en navigation ajax est servie par le même écouteur.
 *
 * Un lecteur posé s'annonce par l'événement `blockVideoPlay`, émis sur son cadre et qui remonte au
 * document. Le moteur de blocs ne sait pas qui l'écoute : ce qui se passe dans un lecteur d'une autre
 * origine n'atteint pas la page, et c'est le seul moment où elle peut apprendre qu'une vidéo a été
 * lancée.
 */
class BlockVideo {

	static play(poster) {
		return BlockVideo.load(poster.parentElement, poster.dataset.blockVideo);
	}

	/**
	 * L'instant d'une étape lance la vidéo de son objet à ce moment-là, qu'elle attende son premier clic
	 * ou qu'elle soit déjà lancée : le lecteur est reposé sur l'adresse du départ. La vidéo est celle du
	 * plus proche conteneur de l'étape qui en porte une, en remontant la page : la liste des blocs d'un
	 * objet, ou ce qui l'entoure quand l'usage pose la vidéo à part. L'objet n'en a qu'une
	 * (`Block::url.video`). Le cadre se désigne par le rendu, jamais par ce qu'écrit une étape, qui
	 * ne donne que des secondes, relues ici en entier.
	 */
	static jump(button) {

		const at = parseInt(button.dataset.blockAt, 10);

		if(Number.isInteger(at) === false || at < 0) {
			return false;
		}

		let frame = null;

		for(let node = button.parentElement; node !== null && frame === null; node = node.parentElement) {
			frame = node.querySelector('.block-video-frame[data-block-video-start]');
		}

		if(frame === null) {
			return false;
		}

		if(BlockVideo.load(frame, frame.dataset.blockVideoStart.replace('{s}', String(at))) === false) {
			return false;
		}

		// L'étape se lit souvent loin de la vidéo, posée en tête de l'objet ou à part par l'usage : lancée
		// hors de la fenêtre, elle s'entendrait sans se voir. L'usage règle l'écart sous sa barre collée
		// par le `scroll-margin-top` du cadre.
		frame.scrollIntoView({block: 'nearest'});

		return true;

	}

	static load(frame, href) {

		let url;

		try {
			url = new URL(href);
		} catch(e) {
			return false;
		}

		if(url.protocol !== 'https:') {
			return false;
		}

		const iframe = document.createElement('iframe');

		iframe.src = url.href;
		// Un navigateur bloque le démarrage d'une vidéo dans un cadre d'une autre origine tant que la
		// page ne le lui permet pas : le clic qui charge le lecteur ne suffirait pas à le lancer. La
		// permission vaut pour tout lecteur, puisque l'adresse d'un bloc porte toujours le paramètre de
		// démarrage de son hébergeur (`BlockSetting::getVideo()`).
		iframe.allow = 'autoplay; fullscreen; picture-in-picture';
		iframe.referrerPolicy = 'strict-origin-when-cross-origin';

		frame.replaceChildren(iframe);
		frame.dispatchEvent(new CustomEvent('blockVideoPlay', {bubbles: true}));

		return true;

	}

}

document.addEventListener('click', e => {

	const poster = (e.target instanceof Element) ? e.target.closest('.block-video-frame > [data-block-video]') : null;

	if(
		poster === null ||
		e.ctrlKey ||
		e.metaKey
	) {
		return;
	}

	if(BlockVideo.play(poster)) {
		e.preventDefault();
	}

});

/**
 * L'instant n'est écouté que sous la parenté que son rendu est seul à écrire (`BlockTypeUi::getStepAt()`) :
 * une étape ou une sous-étape, son conteneur d'instant, puis le bouton.
 */
document.addEventListener('click', e => {

	const button = (e.target instanceof Element) ? e.target.closest(':is(.util-procedure-step, .util-procedure-substep) > .block-step-at > [data-block-at]') : null;

	if(button === null) {
		return;
	}

	BlockVideo.jump(button);

});

/**
 * La meilleure réponse se révèle au clic sur « Voir la meilleure réponse » : chaque réponse marquée
 * de la grille prend la forme révélée que porte son `<template>`, et le bouton part avec son
 * enveloppe. Comme pour la vidéo, le clic s'écoute sur le document et le sélecteur lit une parenté que
 * le rendu du type est seul à écrire (`BlockTypeUi::renderAnswers()`) : la grille, puis l'enveloppe du
 * bouton.
 */
class BlockAnswers {

	static reveal(button) {

		const wrapper = button.parentElement;

		wrapper.previousElementSibling.qsa(':scope > [data-block-answer-best]', answer => {
			answer.replaceWith(answer.qs(':scope > template').content.cloneNode(true));
		});

		wrapper.remove();

	}

}

document.addEventListener('click', e => {

	const button = (e.target instanceof Element) ? e.target.closest('.block-answers + div > [data-block-answers-reveal]') : null;

	if(button === null) {
		return;
	}

	BlockAnswers.reveal(button);

});

/**
 * La mosaïque d'une photo se mesure à la largeur de son texte, au rendu puis au redimensionnement de
 * la fenêtre seulement (`GalleryEditor`) : dans un onglet non choisi ou un pli fermé, que le composant
 * retire de la mise en page, cette largeur est nulle et la photo s'ouvrirait à 0 px. Le texte qui
 * devient visible est donc remis en grille à chaque fois, puisque la fenêtre a pu changer de largeur
 * pendant qu'il était caché. Ni l'onglet (`Lime.Tab.select()`) ni le pli (`DesignUi::getDeckToggle()`)
 * n'annoncent leur ouverture : le clic s'écoute sur le document, en bulle, après leur `onclick`, sous
 * la parenté que le rendu du type est seul à écrire (`BlockTypeUi::renderComposite()`,
 * `renderChild()`).
 */
class BlockReveal {

	static tab(item) {

		const panel = item.closest('.tabs').qs(':scope > .tab-panel.selected');

		if(panel !== null) {
			BlockReveal.reorganize(panel);
		}

	}

	static deck(head) {

		const deck = head.parentElement;

		if(deck.classList.contains('util-deck-open')) {
			BlockReveal.reorganize(deck.qs(':scope > .util-deck-fold'));
		}

	}

	/**
	 * Un lien vers `#section-<ancre>` qui vise un bloc dans un volet fermé ou un onglet caché : ils
	 * s'ouvrent, du plus haut au plus bas, avant que la page ne s'y rende. Un volet visé s'ouvre aussi.
	 * La cible reçoit ensuite `blockReveal`, que l'usage écoute pour ce que le moteur ne sait pas faire,
	 * comme choisir une étape dans le lecteur d'une leçon.
	 */
	static open(hash) {

		if(hash.startsWith('#section-') === false) {
			return;
		}

		const target = document.getElementById(hash.substring(1));

		if(target === null) {
			return;
		}

		const nodes = [];

		for(let node = target; node !== null; node = node.parentElement) {
			nodes.unshift(node);
		}

		nodes.forEach(node => {

			if(node.classList.contains('util-deck') && node.classList.contains('util-deck-open') === false) {
				node.classList.add('util-deck-open');
				BlockReveal.reorganize(node.qs(':scope > .util-deck-fold'));
			} else if(node.classList.contains('tab-panel') && node.classList.contains('selected') === false) {
				const item = node.closest('.tabs').qs(':scope > .tabs-item > .tab-item[data-tab="'+ node.dataset.tab +'"]');
				if(item !== null) {
					Lime.Tab.select(item);
					BlockReveal.tab(item);
				}
			}

		});

		target.scrollIntoView();
		target.dispatchEvent(new CustomEvent('blockReveal', {bubbles: true}));

	}

	static reorganize(container) {
		container.qsa('div.reador', reador => Reador.reorganizeInstance('#'+ reador.id));
	}

	/**
	 * Copie l'adresse de la page jusqu'au titre ancré (`BlockTypeUi::getAnchorTitle()`), puis le dit par
	 * une pastille. Le clic s'arrête au bouton : posé dans la tête d'un volet, il le plierait.
	 */
	static copy(button, e) {

		e.stopPropagation();

		const url = new URL(location.href);
		url.hash = button.dataset.anchor;

		const toast = () => Lime.Alert.showToast({message: button.dataset.copied, key: 'block-anchor'});
		const fallback = () => {
			if(BlockReveal.copyByField(url.href)) {
				toast();
			}
		};

		if(navigator.clipboard === undefined) {
			fallback();
		} else {
			navigator.clipboard.writeText(url.href).then(toast, fallback);
		}

	}

	/**
	 * `navigator.clipboard` n'existe que dans un contexte sécurisé, et son écriture peut être refusée : le
	 * texte passe alors par un champ hors de l'écran, sélectionné le temps de la copie. Sélectionner prend
	 * le focus, qui revient ensuite à l'élément qui l'avait. Rend vrai si la copie a eu lieu ; un
	 * navigateur qui refuse la commande peut lever au lieu de rendre faux.
	 */
	static copyByField(text) {

		const field = document.createElement('textarea');
		field.value = text;
		field.setAttribute('readonly', '');
		field.style.position = 'fixed';
		field.style.left = '-9999px';

		const focused = document.activeElement;

		document.body.append(field);
		field.select();
		field.setSelectionRange(0, text.length);

		let copied = false;

		try {
			copied = document.execCommand('copy');
		} catch(e) {
		}

		field.remove();

		if(focused instanceof HTMLElement) {
			focused.focus({preventScroll: true});
		}

		return copied;

	}

}

document.addEventListener('click', e => {

	if(e.target instanceof Element === false) {
		return;
	}

	const item = e.target.closest('.block-list .tabs > .tabs-item > .tab-item[data-tab]');

	if(item !== null) {
		BlockReveal.tab(item);
		return;
	}

	const head = e.target.closest('.block-list .util-deck > .util-deck-head');

	if(head !== null) {
		BlockReveal.deck(head);
	}

});

document.addEventListener('click', e => {

	if(e.target instanceof Element === false) {
		return;
	}

	const link = e.target.closest('a[href*="#section-"]');

	// Un clic déjà pris en charge, comme celui que suit la navigation ajax, n'est pas à refaire : la
	// page rendue s'ouvre à son ancre (`navigation.wakeup`, plus bas).
	if(link !== null && link.pathname === location.pathname && e.defaultPrevented === false) {
		BlockReveal.open(link.hash);
	}

});

window.addEventListener('hashchange', () => BlockReveal.open(location.hash));

document.addEventListener('navigation.wakeup', () => BlockReveal.open(location.hash));
