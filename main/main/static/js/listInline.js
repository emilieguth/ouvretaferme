/*
 * La largeur des parts d'une `util-list-cards-inline` au téléphone : chaque part prend celle de la plus longue
 * de sa colonne dans la liste, pour commencer au même endroit d'une carte à l'autre. Le CSS ne peut pas la
 * donner, aucun sélecteur ne lisant la largeur d'un voisin, et une grille partagée mêlerait la case, la vignette
 * et les parts dans les mêmes pistes, les cellules de la carte étant toutes sœurs. Le script pose la largeur en
 * `--util-list-cards-inline-width` sur chaque part, que la feuille ne lit que sous 768 px. Un écran qui ne
 * charge pas ce fichier garde des parts à la largeur de leur texte.
 *
 * Cinq choses font bouger la réponse : l'arrivée d'un écran (`navigation.wakeup`), une valeur ou un rang
 * remplacé par une réponse ajax, l'édition rapide comprise (un `MutationObserver` qui ne réveille la mesure que
 * pour une mutation dans une table de la variante), un changement de largeur de la fenêtre, rotation du téléphone
 * comprise (`resize`, le passage de 768 px compris), et l'arrivée des polices, qui changent la largeur du texte.
 */
class MainListInline {

	static SELECTOR = 'table.util-list-cards-inline';
	static PROPERTY = '--util-list-cards-inline-width';

	static media = null;
	static frame = null;

	static getCells(table) {
		return Array.from(table.querySelectorAll(':scope > tbody > .util-list-row > [data-label]'));
	}

	/*
	 * Ce que la feuille envoie sous la ligne (`flex-basis: 100%`, les paliers et le prix barré) ne compte pas dans la
	 * largeur : il est retiré le temps de la mesure. Le test lit la feuille plutôt que de redire ses sélecteurs.
	 */
	static isUnder(node) {
		return getComputedStyle(node).flexBasis === '100%';
	}

	/*
	 * Toutes les lectures, puis toutes les écritures (code.md, « Mesurer puis écrire ») : avant les écritures de mesure,
	 * on ne lit que la largeur des tables et les styles calculés, sur une mise en page encore propre. Les écritures de
	 * mesure rendent à chaque part sa largeur naturelle sur une ligne, sans la largeur posée la fois d'avant ; une part
	 * que l'écran cache (`hide-sm-down`) ne compte pas.
	 *
	 * La largeur de chaque colonne est celle de sa plus longue part dans la liste, tant que leur somme tient dans la
	 * place que laisse le rang une fois son geste posé. Une variante décalée sous sa famille a moins de place que les
	 * autres rangs, et n'est déjà plus alignée sur eux : ses colonnes se resserrent alors jusqu'à la plus longue part
	 * de son propre retrait, sans descendre en dessous, et restent alignées entre elles. Quand même cela ne tient pas
	 * (écran étroit, prix long, police agrandie), aucune part ne se rétrécit sous son texte : les colonnes gardent la
	 * largeur de la liste, et le rang en `flex-wrap` passe la dernière part à la rangée suivante.
	 */
	static apply() {

		if(this.media.matches) {
			return;
		}

		// Une table cachée (onglet fermé) garde la largeur posée la dernière fois qu'elle était rendue.
		const tables = Array.from(document.querySelectorAll(this.SELECTOR)).filter(table => table.offsetWidth > 0);
		const cells = tables.map(table => this.getCells(table));
		const under = cells.flat().flatMap(cell => Array.from(cell.children).filter(child => this.isUnder(child)));
		const gestures = tables.flatMap(table => Array.from(table.querySelectorAll(':scope > tbody > .util-list-row > :last-child:not([data-label])')));

		cells.flat().concat(gestures).forEach(cell => {
			cell.style.removeProperty(this.PROPERTY);
			cell.style.flex = '0 0 auto';
			cell.style.whiteSpace = 'nowrap';
		});

		under.forEach(child => child.style.display = 'none');

		const widths = new Map();

		tables.forEach((table, index) => {

			const rows = Array.from(table.querySelectorAll(':scope > tbody > .util-list-row')).filter(row => row.offsetWidth > 0);
			const max = new Map();
			const groups = new Map();
			const lefts = new Map();

			rows.forEach(row => {

				const style = getComputedStyle(row);
				const gesture = row.querySelector(':scope > :last-child:not([data-label])');
				const left = Math.round(row.getBoundingClientRect().left);
				const parts = Array.from(row.querySelectorAll(':scope > [data-label]'))
					.map(cell => [cell.dataset.label, Math.ceil(cell.getBoundingClientRect().width)])
					.filter(([, width]) => width > 0);

				const line = row.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
				const gap = parseFloat(style.columnGap) || 0;
				const room = line - (gesture === null ? 0 : gesture.getBoundingClientRect().width) - gap * parts.length;

				const group = groups.get(left) ?? {room: room, line: line, gap: gap, max: new Map()};

				group.room = Math.min(group.room, room);
				group.line = Math.min(group.line, line);

				parts.forEach(([label, width]) => {
					max.set(label, Math.max(max.get(label) ?? 0, width));
					group.max.set(label, Math.max(group.max.get(label) ?? 0, width));
				});

				groups.set(left, group);
				lefts.set(row, left);

			});

			const sum = widths => Array.from(widths.values()).reduce((total, width) => total + width, 0);

			groups.forEach((group, left) => {

				const own = sum(group.max);
				const slack = sum(max) - own;

				if(sum(max) <= group.room) {
					groups.set(left, max);
					return;
				}

				// Rien ne tient : la dernière part s'élargit juste assez pour ne plus tenir après les autres, et passe à
				// la rangée suivante avec le geste, qui ne s'y retrouve jamais seul.
				if(own > group.room) {

					const labels = Array.from(max.keys());
					const last = labels.pop();
					const before = labels.reduce((total, label) => total + max.get(label) + group.gap, 0);

					groups.set(left, new Map(max).set(last, Math.max(max.get(last), Math.ceil(group.line - before) + 1)));
					return;

				}

				// Chaque colonne reprend, de la place qui reste au retrait, la part de ce qui la séparait de la liste.
				const share = (group.room - own) / slack;

				groups.set(left, new Map(Array.from(max.keys()).map(label => {
					const width = group.max.get(label) ?? 0;
					return [label, width + Math.floor((max.get(label) - width) * share)];
				})));

			});

			rows.forEach(row => widths.set(row, groups.get(lefts.get(row))));

		});

		under.forEach(child => child.style.removeProperty('display'));

		gestures.forEach(gesture => {
			gesture.style.removeProperty('flex');
			gesture.style.removeProperty('white-space');
		});

		cells.flat().forEach(cell => {

			cell.style.removeProperty('flex');
			cell.style.removeProperty('white-space');

			const max = widths.get(cell.parentElement);

			if(max !== undefined && max.has(cell.dataset.label)) {
				cell.style.setProperty(this.PROPERTY, max.get(cell.dataset.label) +'px');
			}

		});

	}

	/*
	 * Un `setTimeout` et non un `requestAnimationFrame`, comme dans `stickyColumn.js` : une image n'est jamais
	 * peinte dans un onglet caché, et la mesure n'y partirait pas. Le délai nul regroupe une rafale de mutations.
	 */
	static refresh() {

		if(this.frame !== null) {
			return;
		}

		this.frame = setTimeout(() => {
			this.frame = null;
			this.apply();
		}, 0);

	}

	/*
	 * Une mutation compte quand elle tombe dans une table de la variante, ou qu'elle en apporte une. Le test ne lit
	 * aucune géométrie, et les écritures du script sont des attributs, que l'observateur ne suit pas.
	 */
	static concerns(records) {

		for(const record of records) {

			if(
				record.target.nodeType === Node.ELEMENT_NODE &&
				record.target.closest(this.SELECTOR) !== null
			) {
				return true;
			}

			for(const node of record.addedNodes) {

				if(
					node.nodeType === Node.ELEMENT_NODE &&
					(node.matches(this.SELECTOR) || node.querySelector(this.SELECTOR) !== null)
				) {
					return true;
				}

			}

		}

		return false;

	}

	static start() {

		if(this.media !== null) {
			this.refresh();
			return;
		}

		this.media = window.matchMedia('(min-width: 768px)');

		// La place d'un rang suit la largeur de la fenêtre ; un défilement qui replie la barre d'adresse ne change que
		// la hauteur, et ne remesure rien.
		let width = window.innerWidth;

		window.addEventListener('resize', () => {

			if(window.innerWidth !== width) {
				width = window.innerWidth;
				this.refresh();
			}

		});

		new MutationObserver(records => {

			if(this.concerns(records)) {
				this.refresh();
			}

		}).observe(document.body, {childList: true, subtree: true});

		document.fonts.ready.then(() => this.refresh());

		this.refresh();

	}

}

document.addEventListener('navigation.wakeup', () => MainListInline.start());
