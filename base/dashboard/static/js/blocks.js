/**
 * Les emplacements des blocs en décalé, que le socle écrit avant leur donnée (`DashboardUi::getBlock()`).
 * Ceux qu'un même rendu pose partent ensemble, une requête qui rend une instruction par emplacement
 * (L155) : chacune payait l'amorçage de la structure, du membre et de la session, qui pesait plus que
 * la donnée de la plupart des blocs.
 */
class DashboardBlocks {

	static timeout = null;

	/*
	 * Chaque emplacement appelle ce point à son rendu : la requête part une fois les `onrender` du
	 * rendu passés, avec tous ceux qui attendent.
	 */
	static request() {

		if(this.timeout !== null) {
			return;
		}

		this.timeout = setTimeout(() => this.send(), 0);

	}

	static send() {

		this.timeout = null;

		// Le réglage pose ses emplacements sous une autre adresse que l'accueil (`setting=1`), et un geste
		// du réglage peut en rendre un pendant qu'un autre attend encore : on groupe par adresse.
		const requests = {};

		// La marque garde un emplacement d'être demandé deux fois.
		qsa('.dashboard-block-pending[data-block]:not([data-requested])', node => {
			node.dataset.requested = '';
			(requests[node.dataset.url] ??= []).push(node);
		});

		Object.entries(requests).forEach(([url, nodes]) => {

			const query = new URLSearchParams();
			nodes.forEach(node => query.append('blocks[]', node.dataset.block));

			// Un bloc qui lève fait tomber la réponse entière : chaque emplacement se redemande alors par
			// la route d'un bloc, et celui qui lève n'emporte que le sien.
			new Ajax.Query()
				.method('GET')
				.url(url + (url.includes('?') ? '&' : '?') + query.toString())
				.fetch()
				.then(null, () => nodes.forEach(node => {
					if(node.isConnected) {
						new Ajax.Query().method('GET').url(node.dataset.urlBlock).fetch();
					}
				}));

		});

	}

}
