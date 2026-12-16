/*
 * L'appui long sur un rang d'une liste à cases, au téléphone (`\main\DesignUi::getListPress()`) : tenu 500 ms,
 * il coche la case du rang et ouvre le mode de sélection, où un toucher sur un rang, ses liens compris, bascule
 * sa case au lieu d'ouvrir ce qu'il ouvre. Le mode n'a pas d'état à lui : il dure tant qu'une case du groupe de
 * la barre de sélection est cochée, ou de la liste quand elle n'a pas de barre. Le geste vit tant que la liste est en
 * cartes : sous 768 px, ou, pour une util-table-stack-md-down, sous 992 px. Ailleurs, rien ne change.
 *
 * La liste porte `data-list-press`, ses enfants sont les rangs, et la case d'un rang est son `batch[]` actif :
 * un rang sans case, ou à la case désactivée, garde son toucher hors du mode, mais son appui long, et dans le mode
 * son toucher, sont refusés : le rang tremble un instant (`MainJuiciness.refuse()`). L'en-tête et les intertitres
 * n'ont pas d'appui. Le navigateur émet `pointercancel` dès qu'il prend le doigt pour un défilement, si bien que le
 * défilement l'emporte toujours, et le clic qui termine l'appui est avalé. Un pointeur qu'un autre geste a déjà pris, comme
 * le glisser d'une pastille de frise, par `preventDefault()` sur son `pointerdown`, n'appuie pas.
 *
 * Avant de cocher, l'appui long émet `listpress` sur le rang. Une liste qui a son propre mode de sélection porte
 * `data-list-press="mode"` et ouvre son mode à cet événement, comme le mode « Modifier » du Plan de culture
 * (`SeriesPlanEdit`, seriesPlan.js) : listPress n'y prend alors aucun toucher, que le mode de la liste garde à ses
 * gestes, n'y refuse aucun rang, laisse à ses champs de saisie et à ses boutons leur appui et leur menu, et son appui
 * long, que le mode soit ouvert ou non, coche la case du rang sans jamais la décocher.
 *
 * Les écouteurs sont délégués sur `document` et sur `window` : ils valent pour toute liste présente ou à venir,
 * y compris pour un rang remplacé par une réponse ajax.
 */
class MainListPress {

	static DELAY = 500;

	// Au-delà, le doigt défile : le seuil des gestes du planning (`PlanningPointer.THRESHOLD`)
	static THRESHOLD = 8;

	static press = null;

	// Le rang dont l'appui long vient d'aboutir : le clic qui le termine, s'il en vient un, est le sien.
	static swallow = null;

	// `contextmenu` ne dit pas quel pointeur l'a ouvert.
	static pointerType = 'mouse';

	// Un écran qui écoute lui aussi le clic en capture sur `window` appelle `click()` en tête de son écouteur, pour
	// passer après ce geste quel que soit l'ordre de chargement des scripts : le même clic rend alors la même
	// réponse sans basculer la case deux fois.
	static clicks = new WeakMap();

	static getRow(target) {

		if((target instanceof Element) === false) {
			return null;
		}

		const row = target.closest('[data-list-press] > *');

		if(row === null || this.getCheck(row) === null) {
			return null;
		}

		return row;

	}

	// Un rang de la liste qui n'a pas de case active, hors de l'en-tête et des intertitres : son appui long est refusé.
	static getRefused(target) {

		if((target instanceof Element) === false) {
			return null;
		}

		const row = target.closest('[data-list-press] > *');

		if(row === null || this.hasMode(row) || row.matches('.util-table-head, .util-table-title, .tr-title, .tr-sub') || this.getCheck(row) !== null) {
			return null;
		}

		return row;

	}

	static getCheck(row) {
		return row.qs('[name="batch[]"]:not(:disabled)');
	}

	// La liste qui a son propre mode de sélection, que `listpress` ouvre.
	static hasMode(row) {
		return row.parentElement.getAttribute('data-list-press') === 'mode';
	}

	// Le mode d'une liste qui a le sien saisit dans ses rangs : l'appui long et le menu du navigateur y restent au champ,
	// comme au bouton qui l'enregistre.
	static isModeField(row, target) {
		return this.hasMode(row) && target.closest('input:not([type="checkbox"], [type="radio"]), textarea, select, button, [contenteditable]') !== null;
	}

	// Le mode vaut pour le groupe de la barre (`data-batch`), que plusieurs listes peuvent partager, une par `tbody`.
	static isSelecting(row) {
		return (row.parentElement.closest('[data-batch]') ?? row.parentElement).qs('[name="batch[]"]:checked:not(:disabled)') !== null;
	}

	// La liste du rang passe en table à 768 px. Une util-table-stack-md-down, sur la liste ou sur la table dont un
	// `tbody` porte `data-list-press`, y passe à 992 px. Le script lit la carte dans `--util-table-stack-cards`, que
	// pose la feuille, pour qu'elle seule écrive ce palier.
	static isDesktop(row) {

		const list = row.closest('.util-table-stack-md-down');

		if(list === null) {
			return window.matchMedia('(min-width: 768px)').matches;
		}

		return window.getComputedStyle(list).getPropertyValue('--util-table-stack-cards').trim() !== '1';

	}

	// Par le clic de la case, comme une case touchée : le navigateur la bascule et émet `input`, que la barre écoute.
	// Ce clic-là a la case pour cible, et `click()` le laisse passer.
	static toggle(row) {
		this.getCheck(row).click();
	}

	static down(e) {

		this.pointerType = e.pointerType;
		this.swallow = null;

		if(e.button !== 0 || e.defaultPrevented) {
			return;
		}

		const row = this.getRow(e.target) ?? this.getRefused(e.target);

		// Le mode ouvert, un rang se coche déjà au clic (`click()`), sauf dans une liste qui a son mode.
		if(row === null || this.isDesktop(row) || (this.hasMode(row) === false && this.isSelecting(row)) || this.isModeField(row, e.target)) {
			return;
		}

		this.cancel();

		this.press = {
			row,
			refused: (this.getCheck(row) === null),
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

		const {row, refused} = this.press;

		this.press = null;

		// Une réponse ajax a pu remplacer le rang sous le doigt.
		if(row.isConnected === false) {
			return;
		}

		this.swallow = row;

		// Le clic qui termine l'appui refusé n'ouvre pas le rang non plus.
		if(refused) {
			MainJuiciness.refuse(row);
			return;
		}

		row.dispatchEvent(new CustomEvent('listpress', {bubbles: true}));

		// Dans une liste qui a son mode, l'appui long sur un rang déjà coché le laisse coché.
		const check = this.getCheck(row);

		if(check !== null && check.checked === false) {
			this.toggle(row);
		}

	}

	/**
	 * Rend vrai quand le clic est pris ici : celui qui termine l'appui long, ou dans le mode, tout clic sur un rang,
	 * qui bascule sa case, ses liens compris. La case et son étiquette restent au navigateur. Seul un clic de
	 * pointeur (`detail` à 1 au moins) peut terminer l'appui long : celui d'Entrée au clavier (`detail` à 0) vaut
	 * un clic sur le rang, et la case que `fire()` vient de cliquer laisse `swallow` au clic du relâchement.
	 */
	static click(e) {

		if(this.clicks.has(e) === false) {
			this.clicks.set(e, this.take(e));
		}

		return this.clicks.get(e);

	}

	// `swallow` n'est posé que par un appui long, que `down()` refuse au bureau.
	static take(e) {

		if(e.detail > 0) {

			const swallow = this.swallow;

			this.swallow = null;

			if(swallow !== null && (e.target instanceof Node) && swallow.contains(e.target)) {
				e.preventDefault();
				e.stopPropagation();
				return true;
			}

		}

		const row = this.getRow(e.target);

		// Le mode d'une liste qui a le sien garde ses touchers.
		if(row !== null && this.hasMode(row)) {
			return false;
		}

		if(row === null) {

			// Dans le mode, un rang sans case active est grisé : son toucher est refusé comme son appui long.
			const refused = this.getRefused(e.target);

			if(refused === null || this.isDesktop(refused) || this.isSelecting(refused) === false) {
				return false;
			}

			e.preventDefault();
			e.stopPropagation();

			MainJuiciness.refuse(refused);

			return true;

		}

		if(this.isDesktop(row) || this.isSelecting(row) === false) {
			return false;
		}

		const check = this.getCheck(row);
		const label = check.closest('label');

		if(e.target === check || (label !== null && label.contains(e.target))) {
			return false;
		}

		e.preventDefault();
		e.stopPropagation();

		this.toggle(row);

		return true;

	}

	static contextmenu(e) {

		if(this.pointerType === 'mouse') {
			return;
		}

		const row = this.getRow(e.target) ?? this.getRefused(e.target);

		if(row !== null && this.isDesktop(row) === false && this.isModeField(row, e.target) === false) {
			e.preventDefault();
		}

	}

}

document.addEventListener('pointerdown', e => MainListPress.down(e));
document.addEventListener('pointermove', e => MainListPress.move(e));
document.addEventListener('pointerup', () => MainListPress.cancel());
document.addEventListener('pointercancel', () => MainListPress.cancel());
document.addEventListener('scroll', () => MainListPress.cancel(), true);
document.addEventListener('contextmenu', e => MainListPress.contextmenu(e));
// Sur `window`, avant les liens `data-ajax`, que le cadriciel écoute en capture sur `document` et dont il arrête le clic.
window.addEventListener('click', e => MainListPress.click(e), true);
