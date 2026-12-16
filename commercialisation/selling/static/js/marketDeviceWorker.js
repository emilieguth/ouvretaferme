/**
 * Le service worker de la caisse (chantier caisse, lot L3d), de portée `/caisse/`, servi par
 * `/caisse/service-worker.js` après `marketDeviceStore.js` et `marketDeviceQueue.js`. Il ne fait qu'une chose :
 * quand le réseau manque, la navigation vers l'écran d'une caisse reçoit la coquille gardée à l'installation, qui
 * rouvre l'instantané du dernier utilisateur vu sur l'appareil (SellingMarketDeviceShell). Les fichiers statiques de
 * la coquille se servent depuis son cache.
 *
 * Tout le reste part au réseau comme sans lui : ventes, envois, ajax et médias ne passent jamais par son cache, et
 * une réponse du réseau n'y entre jamais. La file part de la page, jamais d'ici. Il n'écoute que `install`,
 * `activate` et `fetch`.
 *
 * Du magasin, il n'appelle que open() et des lectures, et de SellingMarketDeviceQueue, chargé avant lui, que la liste
 * des statuts qui valent une coupure ; SellingMarketDeviceDraft n'est pas chargé ici. Le réseau passe par le `fetch`
 * natif et non par `Ajax.Query`, qui n'existe pas dans un worker.
 */
class SellingMarketDeviceWorker {

	// L'écran d'une caisse et ses pages : sans réseau, une page rouverte reçoit aussi la coquille, qui rend la vente et
	// dit dans son corps que la page attend le réseau (SellingMarketDeviceShell.restore())
	static PATH = /^\/caisse\/[0-9]+\/(articles|ventes|configuration|postes|vente\/[0-9]+)?$/;
	static STATIC = /^\/(static|minify)\//;

	// Un réseau présent mais muet, que navigator.onLine ne voit pas : passé ce délai, la caisse se rouvre sur
	// l'appareil plutôt que de laisser le vendeur devant une page blanche
	static NAVIGATION_TIMEOUT = 4000;

	static version = null;
	static shell = null;

	// La réponse du réseau arrivée après la coquille, le temps que l'onglet la redemande (replace())
	static late = null;

	static getCacheName(version) {
		return 'selling-caisse-' + version;
	}

	/**
	 * Ce que le service worker fait d'une requête : `navigation` pour l'écran d'une caisse, `cache` pour un fichier
	 * statique, rien sinon, et la requête part alors au réseau sans lui. Seule la même origine est servie.
	 */
	static decide(request, origin) {

		if(request.method !== 'GET') {
			return null;
		}

		const url = new URL(request.url);

		if(url.origin !== origin) {
			return null;
		}

		if(request.mode === 'navigate') {
			return this.PATH.test(url.pathname) ? 'navigation' : null;
		}

		return this.STATIC.test(url.pathname) ? 'cache' : null;

	}

	/**
	 * Une adresse lue dans la coquille ou dans l'une de ses feuilles, résolue. Une autre origine ou une adresse qui
	 * n'est pas un fichier statique fait échouer l'installation : rien de ce qui dépend d'une session n'entre en cache.
	 */
	static resolve(value, base, origin) {

		const url = new URL(value.replaceAll('&amp;', '&'), base);

		if(
			url.origin !== origin ||
			this.STATIC.test(url.pathname) === false
		) {
			throw new Error('Unexpected address ' + url.href);
		}

		return url.href;

	}

	/**
	 * Les fichiers que la coquille cite : les balises que `Asset::importHtml()` écrit, et le bloc
	 * `market-device-assets`, qui porte ce que la page charge sans balise.
	 */
	static extractShell(html, origin) {

		const base = origin + '/';

		const scripts = [...html.matchAll(/<script\b[^>]*\ssrc="([^"]+)"/g)]
			.map(match => this.resolve(match[1], base, origin));

		const sheets = [...html.matchAll(/<link\b[^>]*>/g)]
			.map(match => match[0])
			.filter(tag => /\srel="stylesheet"/.test(tag))
			.map(tag => this.resolve(tag.match(/\shref="([^"]+)"/)[1], base, origin));

		const block = html.match(/<script type="application\/json" id="market-device-assets">([^<]*)<\/script>/);
		const files = (block === null) ? [] : JSON.parse(block[1]).map(value => this.resolve(value, base, origin));

		return {sheets: sheets, files: [...scripts, ...files]};

	}

	/** Les fontes d'une feuille, seules adresses des feuilles dont la caisse a besoin sans réseau. */
	static extractFonts(css, sheet, origin) {

		const fonts = [];

		for(const block of css.matchAll(/@font-face\s*\{[^}]*\}/g)) {

			for(const match of block[0].matchAll(/url\(\s*['"]?([^'")]+)['"]?\s*\)/g)) {

				if(match[1].startsWith('data:') === false) {
					fonts.push(this.resolve(match[1], sheet, origin));
				}

			}

		}

		return fonts;

	}

	// Sans cookie : rien de ce que l'installation demande ne dépend d'une session
	static request(url) {

		return fetch(new Request(url, {credentials: 'omit'})).then(response => {

			if(response.ok === false) {
				throw new Error('Unexpected response ' + response.status + ' for ' + url);
			}

			return response;

		});

	}

	/**
	 * La coquille et ses fichiers, tous ou rien : une installation échouée laisse en place le service worker précédent.
	 * La coquille s'écrit après tous ses fichiers, si bien que sa présence en cache vaut installation complète (repair()).
	 */
	static install(origin) {

		return caches.open(this.getCacheName(this.version)).then(cache => this.request(this.shell)
			.then(shell => shell.clone().text().then(html => {

				const {sheets, files} = this.extractShell(html, origin);

				const putFiles = files.map(url => this.request(url).then(response => cache.put(url, response)));

				const putSheets = sheets.map(url => this.request(url)
					.then(response => response.clone().text().then(css => cache.put(url, response).then(() => css)))
					.then(css => Promise.all(this.extractFonts(css, url, origin)
						.map(font => this.request(font).then(response => cache.put(font, response))))));

				return Promise.all([...putFiles, ...putSheets]).then(() => cache.put(this.shell, shell));

			})));

	}

	/**
	 * Un `register()` sur un onglet resté ouvert ravive le service worker sans le réinstaller, et son cache peut avoir
	 * été vidé entre-temps par la désinscription : l'installation se rejoue alors quand une navigation a eu le réseau,
	 * sans quoi la caisse ne se rouvrirait pas sans lui. Un échec se tait, la navigation suivante réessaie. Un 404 sur
	 * la coquille est attendu quand ce service worker est d'une ancienne version, que le serveur ne sert plus : c'est
	 * la mise à jour du service worker, et non cette réparation, qui remet alors la coquille en cache.
	 */
	static repair(origin) {

		return caches.open(this.getCacheName(this.version))
			.then(cache => cache.match(this.shell))
			.then(response => (response === undefined) ? this.install(origin) : null)
			.catch(() => null);

	}

	/** Les caches des autres versions, jamais celui de l'interrupteur de coupure de la dev. */
	static activate() {

		return caches.keys()
			.then(names => Promise.all(names
				.filter(name => name.startsWith('selling-caisse-') && name !== this.getCacheName(this.version))
				.map(name => caches.delete(name))))
			.then(() => self.clients.claim());

	}

	/**
	 * Le réseau d'abord, et sa réponse telle quelle, redirection ou erreur comprises ; la coquille quand il échoue,
	 * ou quand il se tait alors que la coquille rouvrirait l'écran du dernier utilisateur vu sur ce marché. Sans cet
	 * écran, rien ne se rouvrirait : seul le réseau répond, aussi lent soit-il. Une réponse du réseau arrivée après la
	 * coquille la remplace dans l'onglet (replace()). Une navigation qui a eu le réseau vérifie aussi que la coquille
	 * est en cache (repair()).
	 */
	static navigate(request, clientId = '', waitUntil = promise => promise) {

		if(
			this.late !== null &&
			this.late.url === request.url
		) {

			const response = this.late.response;
			this.late = null;

			return Promise.resolve(response);

		}

		const market = parseInt(new URL(request.url).pathname.split('/')[2]);

		const network = this.network(request).catch(() => null);

		// Posé avant tout `then`, pendant que l'événement `fetch` se distribue encore : plus tard, rien ne garantit
		// que l'événement vit toujours, sa réponse pouvant être rendue avant que la réparation ne commence
		waitUntil(network.then(response => (response === null) ? null : this.repair(new URL(request.url).origin)));

		const timeout = SellingMarketDeviceStore.hasContactSnapshot(market)
			.catch(() => false)
			.then(exists => new Promise(resolve => {
				if(exists) {
					setTimeout(() => resolve('timeout'), this.NAVIGATION_TIMEOUT);
				}
			}));

		return Promise.race([network, timeout]).then(response => {

			if(response === 'timeout') {
				waitUntil(network.then(late => this.replace(clientId, request.url, late)));
				return this.getShell();
			}

			return response ?? this.getShell();

		});

	}

	/**
	 * L'onglet qui a reçu la coquille en attendant le réseau navigue de nouveau vers l'écran, et cette navigation
	 * reçoit la réponse déjà arrivée, sans redemander l'écran au serveur : une seconde lecture consommerait une
	 * deuxième fois ce que la page ne sert qu'une fois, comme le pointage demandé après un paiement. La réponse ne
	 * vit que le temps de cette navigation.
	 */
	static replace(clientId, url, response) {

		if(response === null) {
			return Promise.resolve(null);
		}

		return self.clients.get(clientId)
			.then(client => {

				if(client === undefined) {
					return null;
				}

				this.late = {url: url, response: response};

				return client.navigate(url);

			})
			.catch(() => null)
			.finally(() => this.late = null);

	}

	static getShell() {

		return caches.open(this.getCacheName(this.version))
			.then(cache => cache.match(this.shell))
			.then(response => response ?? Response.error());

	}

	/** Un fichier de la coquille depuis son cache, et le réseau pour tout autre fichier statique. */
	static serve(request) {

		return caches.open(this.getCacheName(this.version))
			.then(cache => cache.match(request))
			.then(response => response ?? this.network(request));

	}

	/**
	 * Le réseau du worker. Un intermédiaire qui n'a pas joint l'application (SellingMarketDeviceQueue.UNREACHED) vaut
	 * une coupure, comme dans la page : la caisse se rouvre sur la coquille au lieu de la page de nginx, et une
	 * réponse tardive de ce genre ne la remplace pas.
	 */
	static network(request) {

		return this.reach(request).then(response => SellingMarketDeviceQueue.UNREACHED.includes(response.status) ?
			Promise.reject(new TypeError('Unreached ' + response.status + ' for ' + request.url)) :
			response);

	}

	// La requête partie au réseau, que l'interrupteur de coupure de la dev remplace
	static reach(request) {
		return fetch(request);
	}

	static start(version, shell) {

		this.version = version;
		this.shell = new URL(shell, self.location.origin).href;

		self.addEventListener('install', event => {
			self.skipWaiting();
			event.waitUntil(this.install(self.location.origin));
		});

		self.addEventListener('activate', event => event.waitUntil(this.activate()));

		self.addEventListener('fetch', event => {

			const decision = this.decide(event.request, self.location.origin);

			if(decision === 'navigation') {
				event.respondWith(this.navigate(event.request, event.resultingClientId, promise => event.waitUntil(promise)));
			} else if(decision === 'cache') {
				event.respondWith(this.serve(event.request));
			}

		});

	}

}
