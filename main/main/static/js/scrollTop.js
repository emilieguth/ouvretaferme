/*
 * Le geste de `util-scroll-top` : le disque qui remonte en haut d'une longue page.
 *
 * Le script ne règle que le disque qu'il a démarré (`start()`) : un disque posé sans lui, comme sa
 * démonstration sur la page design system, garde l'état qu'on lui a écrit.
 *
 * Il suit le contenu qui le porte, son parent. Quand la marge à droite de ce contenu loge le disque et
 * son écart au bord, il se pose au milieu de cette marge et paraît dès 500 px de défilement. Sinon, il
 * se pose contre le bord de l'écran, par-dessus le texte : il ne paraît alors qu'en remontant, et
 * repart au premier pas vers le bas ou après 2,5 s sans geste.
 *
 * Les écouteurs sont posés une fois, sur `window`, et cherchent le disque à chaque événement : une
 * navigation ajax qui remplace la page n'en laisse aucun derrière elle.
 *
 * Une pastille (`util-toast`) tient le même coin, au-dessus du disque (`component.css`) : tant que la pile
 * en porte une et passe sous lui, le disque monte au-dessus d'elle, à l'écart qui sépare deux pastilles,
 * pour rester joignable (`lift()`). La pile naît dans `body` à la première pastille (`Lime.Alert`) :
 * le script la guette là, puis suit sa taille, qui change à chaque pastille posée ou partie.
 */
class MainScrollTop {

	static THRESHOLD = 500;
	static DELAY = 2500;

	static listening = false;
	static button = null;
	static stack = null;
	static lastScroll = 0;
	static timer = null;

	static start(button) {

		if(MainScrollTop.listening === false) {

			MainScrollTop.listening = true;

			window.addEventListener('scroll', () => MainScrollTop.place(), {passive: true});
			// La place du disque, une fois écrite, dit s'il passe au-dessus de la pile : `lift()` la mesure après.
			window.addEventListener('resize', () => {
				MainScrollTop.place();
				MainScrollTop.lift();
			});

			new MutationObserver(() => MainScrollTop.watchStack()).observe(document.body, {childList: true});

		}

		MainScrollTop.button = button;
		MainScrollTop.lastScroll = window.scrollY;

		button.addEventListener('click', () => window.scrollTo({top: 0, behavior: 'smooth'}));

		MainScrollTop.watchStack();
		MainScrollTop.place();

	}

	static watchStack() {

		const stack = qs('body > .util-toast-stack');

		if(
			stack === null ||
			stack === MainScrollTop.stack
		) {
			return;
		}

		MainScrollTop.stack = stack;

		new ResizeObserver(() => MainScrollTop.lift()).observe(stack);

	}

	static lift() {

		const button = MainScrollTop.button;
		const stack = MainScrollTop.stack;

		if(
			button === null ||
			button.isConnected === false
		) {
			return;
		}

		// Toutes les mesures avant la première écriture.
		const occupied = (stack !== null && stack.isConnected && stack.childElementCount > 0);
		const rectStack = occupied ? stack.getBoundingClientRect() : null;
		const rectButton = button.getBoundingClientRect();
		const root = getComputedStyle(document.documentElement);
		const gap = parseFloat(root.getPropertyValue('--space-xs')) * parseFloat(root.fontSize);
		const viewport = document.documentElement.clientHeight;

		const below = (
			rectStack !== null &&
			rectStack.left < rectButton.right &&
			rectStack.right > rectButton.left
		);

		button.style.bottom = below ? (viewport - rectStack.top + gap) +'px' : '';

	}

	static place() {

		const button = MainScrollTop.button;

		if(
			button === null ||
			button.isConnected === false
		) {
			return;
		}

		// Toutes les mesures avant la première écriture.
		const viewport = document.documentElement.clientWidth;
		const content = button.parentElement.getBoundingClientRect();
		const width = button.offsetWidth;
		// L'écart au bord est --space-md (`component.css`), lu sur le jeton : `right`, que la ligne plus bas
		// écrit, ne le dit plus. L'échelle s'écrit en rem.
		const root = getComputedStyle(document.documentElement);
		const gutter = parseFloat(root.getPropertyValue('--space-md')) * parseFloat(root.fontSize);
		const scroll = window.scrollY;

		const margin = viewport - content.right;
		const wide = (margin > width + gutter);
		const up = (scroll < MainScrollTop.lastScroll - 2);
		const down = (scroll > MainScrollTop.lastScroll + 2);

		MainScrollTop.lastScroll = scroll;

		button.style.right = wide ? (margin - width) / 2 +'px' : '';

		if(wide) {
			button.classList.toggle('is-active', scroll > MainScrollTop.THRESHOLD);
			return;
		}

		clearTimeout(MainScrollTop.timer);

		if(scroll <= MainScrollTop.THRESHOLD || down) {
			button.classList.remove('is-active');
			return;
		}

		if(up) {
			button.classList.add('is-active');
		}

		MainScrollTop.timer = setTimeout(() => button.classList.remove('is-active'), MainScrollTop.DELAY);

	}

}
