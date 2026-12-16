/*
 * Le glissé d'une carte de util-list-cards au téléphone, qui découvre le plateau des gestes du rang
 * (`util-list-swipe`, `\main\DesignUi::getListSwipe()`). Le doigt ou la souris tire la carte vers la gauche ;
 * relâchée au-delà de la moitié du plateau, elle reste ouverte, en deçà elle revient. Une seule carte est
 * ouverte à la fois, et elle se referme par un glissé vers la droite, un toucher ailleurs ou l'ouverture d'une
 * autre. Le toucher qui referme ne fait rien d'autre : sur une carte, il ouvrirait la fiche que la carte
 * couvre. Le geste vit tant que la liste est en cartes : sous 768 px, ou, pour une util-table-stack-md-down, sous
 * 992 px. Ailleurs, le plateau est caché et rien ne glisse.
 *
 * Au clavier, Tab atteint les gestes du plateau qui ont un lien. Celui qui prend le focus découvre le plateau
 * comme un glissé, et la carte se referme quand le focus quitte le plateau. Le décalage est la largeur du plateau,
 * qui suit ses libellés : la feuille ne peut pas l'écrire, le script le pose comme à la fin d'un glissé, et un
 * glissé qui suit part de la carte ouverte. Le toucher qui referme une carte ouverte au clavier ne fait rien
 * d'autre non plus, et un glissé qui recouvre le geste focalisé rend le focus au rang.
 *
 * Les écouteurs sont délégués sur `document` : ils valent pour toute liste présente ou à venir, y compris pour
 * un rang remplacé par une réponse ajax. Chaque geste lit la largeur du plateau avant d'écrire le décalage.
 */
class MainListSwipe {

	static open = null;
	static drag = null;
	static swallow = false;
	// La carte que le focus d'un geste a ouverte
	static focused = null;
	// Le dernier geste vient d'un pointeur et non du clavier
	static pointing = false;
	// La carte ouverte au clavier qu'un pointeur a laissée au clic qui suit
	static waiting = null;

	// La liste du rang passe en table à 768 px. Une table util-table-stack-md-down, là où la feuille du socle montre le
	// plateau, y passe à 992 px. Le script lit la carte dans `--util-table-stack-cards`, que pose la feuille, pour
	// qu'elle seule écrive ce palier.
	static narrow(row) {

		const table = row.closest('table.util-table-stack-md-down');

		if(table === null) {
			return window.matchMedia('(min-width: 768px)').matches === false;
		}

		return window.getComputedStyle(table).getPropertyValue('--util-table-stack-cards').trim() === '1';

	}

	// Le lien d'une carte se tirerait à la souris en glisser-déposer, avec son image fantôme, à la place du glissé.
	// Une carte sans plateau ne glisse pas, mais le geste qui découvre le plateau de ses voisines y tire son lien : la
	// garde vaut pour toute la liste dès qu'un rang porte un plateau, tant qu'elle est en cartes. Elle vit ici et non
	// dans la feuille, où elle demanderait un :has() de la liste suivi de ses liens, que chaque nœud ajouté à la liste
	// ferait recalculer.
	static undraggable(target) {

		if(target instanceof HTMLAnchorElement === false) {
			return false;
		}

		const parent = target.closest('table.util-list-cards > tbody, .util-table.util-list-cards');

		if(parent === null) {
			return false;
		}

		const list = parent.matches('tbody') ? parent.parentElement : parent;

		if(list.querySelector(':scope > tbody > tr > .util-list-swipe, :scope > .util-table-row > .util-list-swipe') === null) {
			return false;
		}

		return window.matchMedia(list.matches('.util-table-stack-md-down') ? '(min-width: 992px)' : '(min-width: 768px)').matches === false;

	}

	static getWidth(row) {
		return row.querySelector(':scope > .util-list-swipe').offsetWidth;
	}

	static set(row, x) {

		row.style.setProperty('--util-list-swipe-x', x +'px');

		if(x !== 0) {
			row.classList.add('util-list-swiped');
		}

	}

	static close(row) {

		MainListSwipe.set(row, 0);

		if(MainListSwipe.open === row) {
			MainListSwipe.open = null;
		}

		if(MainListSwipe.focused === row) {
			MainListSwipe.focused = null;
		}

		if(MainListSwipe.waiting === row) {
			MainListSwipe.waiting = null;
		}

		// Sans mouvement, quand le système demande moins d'animations, aucune fin de transition n'arrive.
		setTimeout(() => MainListSwipe.release(row), 400);

	}

	static start(e) {

		if(e.button > 0) {
			return;
		}

		// Le rang d'un tableau, ou celui en div d'une util-table
		const row = e.target.closest('tr, .util-table-row');

		if(
			row === null ||
			row.querySelector(':scope > .util-list-swipe') === null ||
			MainListSwipe.narrow(row) === false ||
			e.target.closest('.util-list-swipe, input, label, select, textarea, .dropdown-list') !== null
		) {
			return;
		}

		MainListSwipe.drag = {
			row: row,
			x: e.clientX,
			y: e.clientY,
			base: (MainListSwipe.open === row) ? -MainListSwipe.getWidth(row) : 0,
			moved: false,
			pointer: e.pointerId
		};

	}

	static move(e) {

		const drag = MainListSwipe.drag;

		if(drag === null || drag.pointer !== e.pointerId) {
			return;
		}

		const dx = e.clientX - drag.x;
		const dy = e.clientY - drag.y;

		if(drag.moved === false) {

			if(Math.abs(dx) < 8) {
				return;
			}

			// Un geste plus vertical qu'horizontal fait défiler la page.
			if(Math.abs(dy) > Math.abs(dx)) {
				MainListSwipe.drag = null;
				return;
			}

			drag.moved = true;

			if(MainListSwipe.open !== null && MainListSwipe.open !== drag.row) {
				MainListSwipe.uncover(MainListSwipe.open);
				MainListSwipe.close(MainListSwipe.open);
			}

			drag.row.classList.add('util-list-dragging', 'util-list-swiped');
			drag.row.setPointerCapture(drag.pointer);

		}

		const width = MainListSwipe.getWidth(drag.row);

		// Au-delà du plateau, la carte résiste : elle ne suit plus que le quart du geste.
		let x = Math.min(0, drag.base + dx);

		if(x < -width) {
			x = -width - (-width - x) / 4;
		}

		MainListSwipe.set(drag.row, x);

	}

	static end(e) {

		const drag = MainListSwipe.drag;

		if(drag === null || drag.pointer !== e.pointerId) {
			return;
		}

		MainListSwipe.drag = null;

		if(drag.moved === false) {
			return;
		}

		// Le clic qui suit le relâché ouvrirait la fiche que la carte couvre.
		MainListSwipe.swallow = true;
		setTimeout(() => MainListSwipe.swallow = false, 50);

		const width = MainListSwipe.getWidth(drag.row);
		const x = parseFloat(drag.row.style.getPropertyValue('--util-list-swipe-x')) || 0;

		drag.row.classList.remove('util-list-dragging');

		if(x < -width / 2) {
			MainListSwipe.set(drag.row, -width);
			MainListSwipe.open = drag.row;
			MainListSwipe.waiting = null;
		} else {
			MainListSwipe.uncover(drag.row);
			MainListSwipe.close(drag.row);
		}

	}

	static click(e) {

		if(MainListSwipe.swallow) {
			MainListSwipe.swallow = false;
			e.preventDefault();
			e.stopPropagation();
			return;
		}

		const open = MainListSwipe.open;

		if(open === null) {
			return;
		}

		// Un geste du plateau suit son cours, et la carte se referme derrière lui. Activé au clavier, il garde le
		// focus : la carte reste ouverte jusqu'à ce que le focus quitte le plateau.
		if(e.target.closest('.util-list-swipe') !== null && open.contains(e.target)) {

			if(MainListSwipe.focused !== open || document.activeElement.matches(':focus-visible') === false) {
				MainListSwipe.close(open);
			}

			return;

		}

		MainListSwipe.close(open);

		// Dans la liste, le toucher ne fait que refermer ; ailleurs, il garde son effet.
		if(e.target.closest('.util-list-cards') !== null) {
			e.preventDefault();
			e.stopPropagation();
		}

	}

	// Un geste du plateau qui prend le focus au clavier ouvre sa carte. Le focus d'un toucher ou d'un clic n'est pas
	// :focus-visible : il ne change rien.
	static focus(e) {

		if(
			e.target instanceof Element === false ||
			e.target.closest('.util-list-swipe') === null ||
			MainListSwipe.drag !== null ||
			e.target.matches(':focus-visible') === false
		) {
			return;
		}

		const row = e.target.closest('.util-list-swipe').parentElement;

		if(MainListSwipe.narrow(row) === false) {
			return;
		}

		if(MainListSwipe.open !== null && MainListSwipe.open !== row) {
			MainListSwipe.close(MainListSwipe.open);
		}

		MainListSwipe.set(row, -MainListSwipe.getWidth(row));
		MainListSwipe.open = row;
		MainListSwipe.focused = row;

	}

	// Le focus quitte le plateau que le clavier a découvert, vers le chevron du rang comme ailleurs : la carte se
	// referme. Un pointeur déplace le focus avant son clic : la carte reste alors ouverte pour ce clic, qui la referme
	// et s'arrête là, comme après un glissé.
	static blur(e) {

		const row = MainListSwipe.focused;
		const plate = (e.target instanceof Element) ? e.target.closest('.util-list-swipe') : null;

		if(
			row === null ||
			plate === null ||
			plate.parentElement !== row ||
			plate.contains(e.relatedTarget)
		) {
			return;
		}

		if(MainListSwipe.pointing) {
			MainListSwipe.focused = null;
			MainListSwipe.waiting = row;
			return;
		}

		MainListSwipe.close(row);

	}

	// Une touche suit un pointeur. Le clic qui devait refermer la carte n'est pas venu (clic droit, pression relâchée hors
	// de la fenêtre) : la touche la referme, avant que le focus ne passe au chevron d'une carte encore décalée.
	static key() {

		MainListSwipe.pointing = false;

		if(MainListSwipe.waiting !== null) {
			MainListSwipe.close(MainListSwipe.waiting);
		}

	}

	// Un glissé qui recouvre le geste focalisé au clavier rend le focus au lien du rang, ou au rang lui-même, pour
	// qu'il ne reste pas sur un geste que la carte cache.
	static uncover(row) {

		const plate = row.querySelector(':scope > .util-list-swipe');

		if(
			plate === null ||
			plate.contains(document.activeElement) === false ||
			document.activeElement.matches(':focus-visible') === false
		) {
			return;
		}

		const link = row.querySelector('a.util-link-cover[href]');

		if(link !== null) {
			link.focus({preventScroll: true});
			return;
		}

		if(row.hasAttribute('tabindex') === false) {
			row.tabIndex = -1;
		}

		row.focus({preventScroll: true});

	}

	// Le décalage retombé à zéro, le rang quitte l'état décalé, et le lien qui le couvre retrouve le rang entier.
	static release(row) {

		if(
			row instanceof Element &&
			row.classList.contains('util-list-swiped') &&
			row.classList.contains('util-list-dragging') === false &&
			(parseFloat(row.style.getPropertyValue('--util-list-swipe-x')) || 0) === 0
		) {
			row.classList.remove('util-list-swiped');
		}

	}

	// Une navigation remplace la liste : la carte ouverte qui n'est plus dans la page est oubliée.
	static wakeup() {

		if(MainListSwipe.open !== null && MainListSwipe.open.isConnected === false) {
			MainListSwipe.open = null;
		}

		if(MainListSwipe.focused !== null && MainListSwipe.focused.isConnected === false) {
			MainListSwipe.focused = null;
		}

		if(MainListSwipe.waiting !== null && MainListSwipe.waiting.isConnected === false) {
			MainListSwipe.waiting = null;
		}

		MainListSwipe.drag = null;

	}

}

document.addEventListener('pointerdown', e => MainListSwipe.start(e));
document.addEventListener('pointermove', e => MainListSwipe.move(e));
document.addEventListener('pointerup', e => MainListSwipe.end(e));
document.addEventListener('pointercancel', e => MainListSwipe.end(e));
document.addEventListener('focusin', e => MainListSwipe.focus(e));
document.addEventListener('focusout', e => MainListSwipe.blur(e));
document.addEventListener('pointerdown', () => MainListSwipe.pointing = true, true);
document.addEventListener('keydown', () => MainListSwipe.key(), true);
// Sur `window`, avant les liens `data-ajax`, que le cadriciel écoute en capture sur `document` et dont il arrête le clic.
window.addEventListener('click', e => MainListSwipe.click(e), true);
document.addEventListener('transitionend', e => MainListSwipe.release(e.target.parentElement));
document.addEventListener('dragstart', e => {
	if(e.target instanceof Element && e.target.closest('.util-list-dragging') !== null) {
		e.preventDefault();
	} else if(MainListSwipe.undraggable(e.target)) {
		e.preventDefault();
	}
});
document.addEventListener('navigation.wakeup', () => MainListSwipe.wakeup());
