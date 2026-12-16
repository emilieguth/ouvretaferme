/*
 * La réserve d'une barre fixée au bas de la fenêtre (`util-basket-bar-fixed`) : le pied de page garde sous lui la
 * hauteur de la barre, pour que la fin de la page ne passe pas dessous. La barre appelle `MainBasketBar.fix(this)` à
 * son rendu ; la hauteur est écrite sur le pied seul, à chaque changement de taille de la barre, et non sur la racine,
 * dont chaque nœud de la page hériterait. Aucun calcul ne se fait au défilement.
 *
 * Le pied reste d'un écran à l'autre en navigation ajax : la barre retirée de la page, ou qui perd
 * `util-basket-bar-fixed`, lui retire sa réserve.
 */
class MainBasketBar {

	static observer = null;

	static fix(bar) {

		this.observer?.disconnect();

		this.observer = new ResizeObserver(entries => {

			const footer = qs('body > footer');

			if(footer === null) {
				return;
			}

			if(bar.isConnected === false || bar.classList.contains('util-basket-bar-fixed') === false) {
				this.release(footer);
				return;
			}

			footer.classList.add('util-basket-bar-reserve');
			footer.style.setProperty('--util-basket-bar-height', Math.ceil(entries[0].borderBoxSize[0].blockSize)+'px');

		});

		this.observer.observe(bar);

	}

	static release(footer) {

		this.observer?.disconnect();
		this.observer = null;

		footer.classList.remove('util-basket-bar-reserve');
		footer.style.removeProperty('--util-basket-bar-height');

	}

}
