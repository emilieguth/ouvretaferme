/**
 * La Pépinière (NurseryUi) : le bloc des plateaux qui se replie, et la pastille qui choisit son graphique, sans recharger
 * la page. L'adresse garde les deux pour un rechargement.
 */
class SeriesNursery {

	/**
	 * Le bloc des plateaux arrive déplié du serveur ; un téléphone le replie, sauf quand l'adresse garde son état.
	 */
	static fold(nursery) {

		const params = new URL(location.href).searchParams;

		if(window.matchMedia('(min-width: 576px)').matches === false && params.has('open') === false) {
			nursery.qs('.util-fold')?.classList.remove('util-fold-open');
			this.keep(false);
		}

	}

	/**
	 * Le bloc des plateaux se déplie ou se replie sur son titre, et l'adresse garde son état pour un rechargement, replié
	 * compris : sans elle, la page le rouvrirait selon la largeur de l'écran.
	 */
	static toggle(head) {

		const fold = head.closest('.util-fold');
		const open = fold.classList.toggle('util-fold-open');
		const url = new URL(location.href);

		url.searchParams.set('open', open ? '1' : '0');

		history.replaceState(history.state, '', url.toString());

		this.keep(open);

	}

	/**
	 * L'état du bloc suit dans les liens de la Pépinière qui le portent, ceux des semaines et ceux des saisons, que la
	 * page qu'ils ouvrent le reprenne.
	 */
	static keep(open) {

		qsa('a[href*="/pepiniere"][href*="open="]', link => {
			const href = new URL(link.getAttribute('href'), location.href);
			href.searchParams.set('open', open ? '1' : '0');
			link.href = href.toString();
		});

	}

	/**
	 * Un jeton choisit le graphique montré, la surface ou un plateau, sans recharger ni déplacer la page.
	 */
	static chart(chip) {

		const fold = chip.closest('.util-fold');

		fold.qsa('.util-chip[data-chart]', node => node.classList.toggle('is-active', node === chip));
		fold.qsa('.nursery-param[data-chart]', row => row.classList.toggle('hide', row.dataset.chart !== chip.dataset.chart));
		fold.qsa('.nursery-trays > [data-chart]', row => row.classList.toggle('hide', row.dataset.chart !== chip.dataset.chart));

		// Le choix suit dans l'adresse et dans les liens de la page qui le portent (les semaines du graphique, les flèches
		// et le menu de la semaine, les tris de la liste), que la page rechargée le reprenne
		const url = new URL(location.href);
		url.searchParams.set('chart', chip.dataset.chart);
		history.replaceState(history.state, '', url.toString());

		chip.closest('#nursery').qsa('a[href*="chart="]', link => {
			const href = new URL(link.getAttribute('href'), location.href);
			href.searchParams.set('chart', chip.dataset.chart);
			link.href = href.toString();
		});

	}

}
