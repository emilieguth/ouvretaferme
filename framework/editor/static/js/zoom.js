/**
 * L'agrandissement d'une image, ouvert par un élément qui porte `data-zoom`. Sa valeur est l'adresse de
 * l'image agrandie, et à défaut son `href`, puis l'image qu'il montre déjà. En option sur l'élément :
 * - `data-zoom-label` et `data-zoom-caption`, le libellé et la légende écrits au-dessus de l'image ;
 * - un `<template data-zoom-actions>` enfant de l'élément, les gestes de l'image pour qui peut les faire, recopiés
 *   à droite de la légende. Un lien que la navigation suit ferme l'agrandi derrière lui ; un geste `data-ajax` le
 *   laisse ouvert, et l'agrandi suit sa réponse : une image retirée par `remove(vanish: TRUE)` cède la place à la
 *   suivante, à défaut à la précédente, et l'agrandi se ferme sur la dernière. Seul un enfant direct compte : les
 *   gestes viennent du code qui rend l'élément, jamais d'un contenu qu'il porte ;
 * - un ancêtre `[data-zoom-neighbours]`, dont les autres `[data-zoom]` visibles sont les voisines, dans
 *   l'ordre de la page. Un élément sans boîte, ouvert par script pour une copie qui le montre ailleurs, a
 *   pour voisines toutes celles du conteneur, visibles ou non. Il n'y a pas de boucle : les flèches du
 *   clavier s'arrêtent à la première et à la dernière, comme les boutons, et un clic sur l'image ou un
 *   glissement qui va plus loin ferme.
 *
 * Ouvert par script, l'agrandi peut rendre le focus à un autre élément que celui qu'il montre (`opener`),
 * la copie que la page a cliquée quand l'élément n'a pas de boîte : c'est lui qu'il suit dans la pile des
 * panneaux, et l'adresse, le libellé et les gestes restent ceux de l'élément.
 *
 * La copie de l'élément se pose dans `body`, l'élément restant à sa place : un ancêtre collé ou transformé
 * enfermerait l'élément lui-même dans son contexte d'empilement, sous ce qui le recouvre.
 *
 * L'agrandi prend son rang dans la pile de `Lime.getZIndex()` : ouvert depuis un panneau, il passe au-dessus,
 * et un panneau ouvert ensuite passe au-dessus de lui. Tant qu'il est le dernier de la pile, le reste de la
 * page est inerte et ne défile plus, Échap le ferme et les flèches du clavier le parcourent ; un panneau
 * ouvert au-dessus garde tout cela pour lui.
 */
document.delegateEventListener('click', '[data-zoom]', function(e) {

	if(EditorZoom.isModifiedClick(e)) {
		return;
	}

	e.preventDefault();

	EditorZoom.open(this);

});

// Un lien s'ouvre déjà à Entrée par son clic, un autre élément non
document.delegateEventListener('keydown', '[data-zoom]', function(e) {

	if(e.key !== 'Enter' || this.hasAttribute('href')) {
		return;
	}

	e.preventDefault();

	EditorZoom.open(this);

});

document.addEventListener('keydown', e => EditorZoom.keydown(e));

// La rotation du téléphone change la largeur de l'image, donc la hauteur de sa légende
window.addEventListener('resize', () => {
	if(EditorZoom.zoom !== null) {
		EditorZoom.fit();
	}
});

// Les événements d'un panneau ne remontent pas : ils s'écoutent en capture
document.addEventListener('panelAfterShow', e => EditorZoom.raise(e.target), true);
document.addEventListener('panelAfterPaint', e => EditorZoom.leave(e.target), true);
document.addEventListener('panelClose', e => EditorZoom.leave(e.target), true);

document.addEventListener('navigation.wakeup', () => EditorZoom.close(false));

document.addEventListener('ajaxVanish', e => EditorZoom.vanish(e.target));

Lime.Escape.register(() => EditorZoom.isLast() && EditorZoom.close());

class EditorZoom {

	static zoom = null;
	static items = [];
	static position = 0;
	static opener = null;
	static clicked = false;
	static inerted = [];
	static touch = null;

	/**
	 * Un agrandi déjà ouvert est remplacé : recouvert par un panneau, il ne se voit plus et ne doit pas
	 * empêcher d'en ouvrir un autre.
	 */
	static open(element, opener = element) {

		// Une image n'est agrandie que lue : sous un éditeur, l'élément et ses gestes peuvent venir d'un collage
		if(isUnderEditable(element)) {
			return;
		}

		EditorZoom.close(false);

		EditorZoom.items = EditorZoom.getNeighbours(element);
		EditorZoom.position = EditorZoom.items.indexOf(element);
		EditorZoom.opener = opener;
		EditorZoom.clicked = false;

		document.body.insertAdjacentHTML('beforeend', '<div class="editor-zoom">'+
			'<button type="button" class="btn btn-only-icon btn-bare editor-zoom-close">'+ Lime.Asset.icon('x') +'</button>'+
			'<button type="button" class="btn btn-only-icon btn-bare editor-zoom-previous">'+ Lime.Asset.icon('chevron-left') +'</button>'+
			'<button type="button" class="btn btn-only-icon btn-bare editor-zoom-next">'+ Lime.Asset.icon('chevron-right') +'</button>'+
			'<figure class="editor-zoom-figure">'+
				'<figcaption class="editor-zoom-caption"><div class="util-label editor-zoom-label"></div><div class="util-title mb-0"><div class="editor-zoom-text"></div><div></div></div></figcaption>'+
				'<div class="editor-zoom-image"></div>'+
			'</figure>'+
		'</div>');

		const zoom = document.body.lastElementChild;

		zoom.style.zIndex = Lime.getZIndex();

		zoom.addEventListener('click', e => {

			// Un geste qui est un lien est déjà suivi, en capture, par la navigation (ajax.js), y compris au second clic
			// d'un double-clic : l'agrandi se ferme derrière lui. La garde est celle de la navigation : Ctrl et Cmd
			// ouvrent le lien dans un autre onglet et laissent l'agrandi ouvert, Maj ferme comme un clic simple. Un
			// geste data-ajax, sans adresse, le laisse ouvert : sa réponse le fait évoluer (`vanish()`).
			if(EditorZoom.getActions().contains(e.target)) {

				if(e.target.closest('a[href]') !== null && e.ctrlKey === false && e.metaKey === false) {
					EditorZoom.close();
				}

				return;

			}

			// Le second clic d'un double-clic sur l'image de la page tombe sur l'agrandi que le premier a ouvert
			if(e.detail > 1 && EditorZoom.clicked === false) {
				return;
			}

			EditorZoom.clicked = true;

			if(e.target.closest('.editor-zoom-previous') !== null) {
				EditorZoom.move(-1);
			} else if(e.target.closest('.editor-zoom-next, .editor-zoom-image') !== null) {
				EditorZoom.move(1);
			} else {
				EditorZoom.close();
			}

		});

		// Un doigt ferait défiler la page derrière, deux agrandissent l'image : seul le premier est retenu.
		// Son glissement, mesuré du premier contact au dernier, change d'image.
		zoom.addEventListener('touchstart', e => {
			EditorZoom.touch = (e.touches.length === 1) ? {x: e.touches[0].clientX, y: e.touches[0].clientY} : null;
		});

		zoom.addEventListener('touchmove', e => {
			if(e.touches.length === 1) {
				e.preventDefault();
			} else {
				EditorZoom.touch = null;
			}
		}, {passive: false});

		zoom.addEventListener('touchend', e => EditorZoom.swipe(e.changedTouches[0]));

		EditorZoom.zoom = zoom;

		EditorZoom.show();
		EditorZoom.lock();

		zoom.qs('.editor-zoom-close').focus({preventScroll: true});

	}

	/**
	 * Les voisines d'un élément affiché sont les images affichées de son conteneur : une image qu'il cache,
	 * comme celles d'une mosaïque coupée derrière « +N », n'en est pas. Un élément sans boîte est montré
	 * ailleurs par une copie qui l'ouvre : ses voisines sont toutes celles du conteneur, chacune à son rang,
	 * affichées ou non. Hors de tout conteneur, l'élément se montre seul. Une image d'un conteneur posé dans
	 * celui-ci, comme une figure dans le texte d'une section, a les siennes et n'est pas une voisine.
	 */
	static getNeighbours(element) {

		const container = element.parentElement.closest('[data-zoom-neighbours]');

		if(container === null) {
			return [element];
		}

		const shown = (element.getClientRects().length > 0);

		return Array.from(container.qsa('[data-zoom]')).filter(node => (
			node.parentElement.closest('[data-zoom-neighbours]') === container &&
			(shown === false || node.getClientRects().length > 0)
		));

	}

	/**
	 * Le conteneur des gestes, à droite de la légende, trouvé par sa place : il reste un div sans classe, qui seul
	 * reçoit de util-title l'écart et le repli de ses boutons (component.css).
	 */
	static getActions() {
		return EditorZoom.zoom.qs('.editor-zoom-caption').lastElementChild.lastElementChild;
	}

	/**
	 * Les gestes que l'élément porte pour l'image, ou `null`.
	 */
	static getTemplate(element) {
		return Array.from(element.children).find(node => node.matches('template[data-zoom-actions]')) ?? null;
	}

	/**
	 * La copie perd ce qui la ferait agir comme l'élément : ses identifiants, son lien, ses gestes, ses scripts, son
	 * rang dans la tabulation et ses `data-zoom`, sans quoi un clic sur elle rouvrirait un agrandissement. Son
	 * image ne choisit plus sa source par la largeur de lecture (`srcset`), qui l'emporterait sur l'adresse
	 * agrandie. Elle montre d'abord l'image de la page, déjà chargée, et prend l'agrandie une fois arrivée.
	 */
	static show() {

		const zoom = EditorZoom.zoom;
		const element = EditorZoom.items[EditorZoom.position];
		const copy = element.cloneNode(true);

		[copy, ...copy.qsa('[id]')].forEach(node => node.removeAttribute('id'));
		copy.qsa('script', node => node.remove());
		EditorZoom.getTemplate(copy)?.remove();

		['href', 'target', 'rel', 'tabindex', 'data-zoom', 'data-zoom-label', 'data-zoom-caption'].forEach(attribute => copy.removeAttribute(attribute));

		copy.classList.add('editor-zoom-copy');

		const image = copy.matches('img') ? copy : copy.qs('img');

		if(image !== null) {

			['srcset', 'sizes', 'loading'].forEach(attribute => image.removeAttribute(attribute));
			image.classList.add('editor-zoom-picture');

			const source = element.dataset.zoom || element.getAttribute('href') || image.getAttribute('src');
			const page = element.matches('img') ? element : element.qs('img');

			EditorZoom.measure(page);

			if(source !== image.getAttribute('src')) {

				const loader = new Image();

				loader.addEventListener('load', () => {

					if(EditorZoom.items[EditorZoom.position] === element) {
						image.setAttribute('src', source);
						EditorZoom.measure(loader);
					}

				}, {once: true});

				loader.src = source;

			}

		}

		const label = element.dataset.zoomLabel ?? '';
		const caption = element.dataset.zoomCaption ?? '';
		const template = EditorZoom.getTemplate(element);
		const actions = EditorZoom.getActions();

		zoom.qs('.editor-zoom-label').textContent = label;
		zoom.qs('.editor-zoom-label').hidden = (label === '');
		zoom.qs('.editor-zoom-text').textContent = caption;
		zoom.qs('.editor-zoom-text').hidden = (caption === '');

		actions.replaceChildren(...(template === null ? [] : [template.content.cloneNode(true)]));
		actions.hidden = (actions.children.length === 0);

		// La légende et les gestes partagent une rangée, qui garde l'écart de la légende si elle reste vide
		actions.parentElement.hidden = (caption === '' && actions.hidden);

		zoom.qs('.editor-zoom-caption').hidden = (label === '' && actions.parentElement.hidden);

		const isLast = (EditorZoom.position === EditorZoom.items.length - 1);

		zoom.qs('.editor-zoom-previous').hidden = (EditorZoom.position === 0);
		zoom.qs('.editor-zoom-next').hidden = isLast;

		// Un clic sur l'image passe à la suivante, et après la dernière il ferme
		const frame = zoom.qs('.editor-zoom-image');

		frame.classList.toggle('editor-zoom-image-next', isLast === false);
		frame.replaceChildren(copy);

		EditorZoom.fit();

	}

	/**
	 * L'allongement et la largeur propre de l'image : agrandie au-delà de sa largeur propre, une capture
	 * d'écran deviendrait floue. Une image pas encore chargée laisse les valeurs d'avant.
	 */
	static measure(image) {

		if(image === null || image.naturalHeight === 0) {
			return;
		}

		EditorZoom.zoom.style.setProperty('--editor-zoom-ratio', image.naturalWidth / image.naturalHeight);
		EditorZoom.zoom.style.setProperty('--editor-zoom-natural', image.naturalWidth +'px');

		EditorZoom.fit();

	}

	/**
	 * La légende prend la largeur de l'image, qui dépend de la hauteur que la légende lui laisse : sa hauteur
	 * se mesure une fois l'image posée à sa largeur, s'écrit, et se mesure de nouveau si l'image a changé de
	 * largeur. Chaque passe lit avant d'écrire.
	 */
	static fit() {

		const zoom = EditorZoom.zoom;
		const caption = zoom.qs('.editor-zoom-caption');

		for(let pass = 0; pass < 2; pass++) {

			const height = caption.hidden ? 0 : caption.offsetHeight;

			if(zoom.style.getPropertyValue('--editor-zoom-caption') === height +'px') {
				return;
			}

			zoom.style.setProperty('--editor-zoom-caption', height +'px');

		}

	}

	/**
	 * Ctrl, Cmd, Maj ou un autre bouton que le gauche laissent un lien faire ce qu'il fait sans script.
	 */
	static isModifiedClick(e) {
		return (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey);
	}

	static move(direction) {

		const position = EditorZoom.position + direction;

		if(
			position < 0 ||
			position >= EditorZoom.items.length ||
			EditorZoom.items[position].isConnected === false
		) {
			EditorZoom.close();
			return;
		}

		EditorZoom.position = position;
		EditorZoom.show();

	}

	static swipe(touch) {

		const start = EditorZoom.touch;

		EditorZoom.touch = null;

		if(start === null) {
			return;
		}

		const x = touch.clientX - start.x;
		const y = touch.clientY - start.y;

		if(Math.abs(x) > 50 && Math.abs(x) > Math.abs(y)) {
			EditorZoom.move(x < 0 ? 1 : -1);
		}

	}

	static keydown(e) {

		if(EditorZoom.isLast() === false) {
			return;
		}

		if(e.key === 'ArrowLeft' || e.key === 'ArrowRight') {

			e.preventDefault();

			// La flèche du clavier ne va pas plus loin que le bouton qu'elle double
			if(EditorZoom.zoom.qs(e.key === 'ArrowLeft' ? '.editor-zoom-previous' : '.editor-zoom-next').hidden === false) {
				EditorZoom.move(e.key === 'ArrowLeft' ? -1 : 1);
			}

		}

	}

	/**
	 * Quand un panneau ouvert par-dessus l'agrandi se ferme, Lime remontre celui d'avant sous un rang neuf
	 * (`Lime.Panel.show()`) : si c'est le panneau d'où l'agrandi est parti, l'agrandi reprend sa place
	 * au-dessus de lui, comme avant que l'autre ne s'ouvre.
	 */
	static raise(panel) {

		if(EditorZoom.zoom !== null && panel.contains(EditorZoom.opener)) {
			EditorZoom.zoom.style.zIndex = Lime.getZIndex();
		}

		EditorZoom.lock();

	}

	/**
	 * L'agrandi part avec l'élément qui l'a ouvert : le panneau qui le porte se ferme, par sa croix ou par le
	 * retour arrière du navigateur, ou se repeint et le remplace (`data-close="reload"`). Ses voisines sont
	 * parties avec lui, et le focus n'a plus où revenir.
	 */
	static leave(panel) {

		if(
			EditorZoom.zoom !== null &&
			(panel.contains(EditorZoom.opener) || EditorZoom.opener.isConnected === false)
		) {
			EditorZoom.close(false);
		} else {
			EditorZoom.lock();
		}

	}

	/**
	 * Une réponse retire de la page un nœud par `remove(vanish: TRUE)`, qui l'annonce avant de le retirer. S'il
	 * porte l'image montrée, l'agrandi passe à la suivante, à défaut à la précédente, et se ferme quand il n'en
	 * reste aucune ; s'il porte une voisine, elle quitte la liste. Le focus va à l'image montrée quand celle qui a
	 * ouvert l'agrandi part.
	 */
	static vanish(node) {

		if(EditorZoom.zoom === null) {
			return;
		}

		const items = EditorZoom.items.filter(item => node.contains(item) === false);

		if(items.length === EditorZoom.items.length) {
			return;
		}

		if(items.length === 0) {
			EditorZoom.close(node.contains(EditorZoom.opener) === false);
			return;
		}

		// L'image montrée si elle reste, sinon la première qui la suit, sinon la dernière qui la précède
		const next = EditorZoom.items.slice(EditorZoom.position).find(item => items.includes(item));

		EditorZoom.items = items;
		EditorZoom.position = items.indexOf(next ?? items.at(-1));

		if(node.contains(EditorZoom.opener)) {
			EditorZoom.opener = items[EditorZoom.position];
		}

		EditorZoom.show();

	}

	/**
	 * Le dernier de la pile : aucun panneau ouvert par-dessus.
	 */
	static isLast() {

		if(EditorZoom.zoom === null) {
			return false;
		}

		const zIndex = parseInt(EditorZoom.zoom.style.zIndex);

		return Array.from(qsa('.panel.open:not(.closing)')).some(panel => parseInt(panel.style.zIndex) > zIndex) === false;

	}

	/**
	 * Le reste de la page est inerte et ne défile plus quand l'agrandi est le dernier de la pile, et seulement
	 * alors : un panneau ouvert au-dessus de lui reste vivant. Ce que la page avait déjà rendu inerte le reste.
	 */
	static lock() {

		EditorZoom.unlock();

		if(EditorZoom.isLast() === false) {
			return;
		}

		EditorZoom.inerted = Array.from(document.body.children).filter(node => node !== EditorZoom.zoom && node.inert === false);
		EditorZoom.inerted.forEach(node => node.inert = true);

		document.body.classList.add('editor-zoom-open');

	}

	static unlock() {

		EditorZoom.inerted.forEach(node => node.inert = false);
		EditorZoom.inerted = [];

		document.body.classList.remove('editor-zoom-open');

	}

	/**
	 * Le focus revient à l'élément qui a ouvert, même après un passage aux voisines, sauf quand la page qui le
	 * portait est partie.
	 */
	static close(focus = true) {

		if(EditorZoom.zoom === null) {
			return false;
		}

		EditorZoom.unlock();

		EditorZoom.zoom.remove();
		EditorZoom.zoom = null;
		EditorZoom.items = [];
		EditorZoom.touch = null;

		if(focus && EditorZoom.opener.isConnected) {
			EditorZoom.opener.focus({preventScroll: true});
		}

		EditorZoom.opener = null;

		return true;

	}

}
