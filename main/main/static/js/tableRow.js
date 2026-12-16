/*
 * Le rang de tableau qui s'ouvre entier, dans un moteur qui ne positionne pas les rangs de tableau.
 *
 * Le socle couvre un rang qui s'ouvre (`util-table-row-open`, `util-link-cover`) par le ::after de son lien, placé en
 * absolu sur le rang, que `position: relative` rend bloc conteneur. Jusqu'à Safari 26, WebKit remet `position: static`
 * sur tout élément en `display: table-row` (`Style::Adjuster`, bug 240961 de WebKit, corrigé dans Safari 27) : le ::after
 * de chaque rang sort alors de son rang et couvre la page, et le lien du dernier rang, posé au-dessus des autres, prend
 * tous les clics de la liste.
 *
 * Le script le constate sur un rang témoin, et non sur le nom du navigateur : il lit la position calculée d'un rang posé
 * en `position: relative`, et pose `data-table-row-static` sur `body` quand le moteur l'a remise à `static`.
 * `component.css` retire alors le ::after des rangs d'un tableau resté tableau, et le script ouvre le rang à leur place :
 * un clic sur le rang, hors de ses gestes et de ses liens, part sur le lien qui l'aurait couvert. Une carte, dont le rang
 * n'est plus un rang de tableau, garde son ::after, que tout moteur place sur elle.
 *
 * L'écouteur est délégué sur `document` : il vaut pour tout rang présent ou à venir, y compris un rang remplacé par une
 * réponse ajax.
 */
class MainTableRow {

	static detect() {

		const table = document.createElement('table');
		table.style.position = 'absolute';
		table.style.visibility = 'hidden';
		table.innerHTML = '<tbody><tr style="position: relative"><td></td></tr></tbody>';

		document.body.append(table);

		const ignored = (window.getComputedStyle(table.rows[0]).position === 'static');

		table.remove();

		if(ignored) {
			document.body.dataset.tableRowStatic = 'yes';
		}

	}

	// Le lien qui couvre le rang est celui dont le socle place le ::after en absolu, à la largeur où il le fait : la
	// feuille dit seule quand un lien couvre son rang. Le dernier l'emporte, comme le ::after posé au-dessus des autres.
	static getCover(row) {

		const links = row.qsa(':scope > .util-table-stack-action > a[href], a.util-link-cover[href]');

		for(let index = links.length - 1; index >= 0; index--) {

			const link = links[index];

			if(
				link.getClientRects().length > 0 &&
				window.getComputedStyle(link, '::after').position === 'absolute'
			) {
				return link;
			}

		}

		return null;

	}

	static click(e) {

		if(
			document.body.dataset.tableRowStatic !== 'yes' ||
			e.defaultPrevented ||
			e.button !== 0 ||
			(e.target instanceof Element) === false
		) {
			return;
		}

		const row = e.target.closest('tr');

		if(row === null) {
			return;
		}

		// Seul un geste posé dans le rang garde son clic : un ancêtre du tableau qui porte [onclick] ou [data-ajax] ne compte pas.
		// Le menu d'une roue est dans le rang, à côté de son bouton (`Lime.Dropdown`) : son titre et ses séparateurs aussi.
		// Un bouton en lecture seule (btn-readonly) n'est pas un geste : le socle le laisse sous le lien qui couvre le rang.
		const control = e.target.closest('a, button, input, select, textarea, label, summary, .btn:not(.btn-readonly), .dropdown-list, [onclick], [data-ajax], [contenteditable]');

		if(
			window.getComputedStyle(row).display !== 'table-row' ||
			(control !== null && row.contains(control))
		) {
			return;
		}

		const link = this.getCover(row);

		if(link === null) {
			return;
		}

		// Un texte sélectionné à la souris n'ouvre pas le rang, comme un clic qui glisse sur un lien.
		if(window.getSelection().isCollapsed === false && row.contains(window.getSelection().anchorNode)) {
			return;
		}

		link.dispatchEvent(new MouseEvent('click', {
			bubbles: true,
			cancelable: true,
			view: window,
			button: 0,
			detail: e.detail,
			ctrlKey: e.ctrlKey,
			metaKey: e.metaKey,
			shiftKey: e.shiftKey,
			altKey: e.altKey
		}));

	}

}

document.addEventListener('navigation.wakeup', () => MainTableRow.detect());

document.addEventListener('click', e => MainTableRow.click(e));
