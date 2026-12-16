/**
 * L'écran de la caisse monté par l'appareil (chantier caisse, lot L3d). En ligne, la page de caisse rend son écran
 * dans un <template>, que mount() monte puis garde comme instantané de l'utilisateur quand l'appareil tient son
 * poste. Sans réseau, le service worker sert la coquille, où restore() remonte cet instantané : le chemin en ligne
 * passe donc par le même montage que le hors ligne, et une divergence se voit à chaque chargement.
 *
 * Seul l'instantané du dernier utilisateur que le serveur a vu sur l'appareil se rouvre, et seulement tant que son
 * poste est ouvert sur ce marché (choose()). Ce fichier ne fait rien à son chargement.
 */
class SellingMarketDeviceShell {

	// Le même motif que celui du service worker (SellingMarketDeviceWorker.PATH), l'id du marché en plus
	static PATH = /^\/caisse\/([0-9]+)\/(articles|ventes|configuration|postes|vente\/[0-9]+)?$/;

	// L'écran rendu par le serveur au dernier montage, en attente d'un poste ouvert pour être gardé
	static pending = null;

	// La garde du dernier écran pris par save(), vraie quand il est gardé ou n'avait pas à l'être : la prise du poste
	// l'attend avant de quitter son panneau (SellingMarketDevice.take())
	static saving = Promise.resolve(true);

	// Le verdict sur l'écran de la caisse, que la caisse lit pour offrir « Nouvelle vente »
	// (SellingMarketDevice.getScreenState()) : nul tant qu'aucun n'est rendu, puis vrai ou faux. Il vient de save() sur
	// l'écran monté, présumé vrai par presume() en attendant, et de judge() sur une page qui n'en monte aucun
	static kept = null;

	// Vrai dès qu'un écran est monté sur cette page : son verdict est celui de save(), jamais celui de judge()
	static mounted = false;

	// Le montage en cours, que la présomption compare au sien (presume()) : save() vide `pending` dès son départ, qui
	// ne peut donc pas dire si un autre écran s'est monté depuis
	static mounting = null;

	// Les structures dont cette page a déjà retiré l'armement : la caisse se rend à chaque geste
	static disarmed = new Set();

	/** Posé en onrender sur le nœud de montage de la page de caisse, à côté du <template> de l'écran. */
	static mount(node) {

		const main = node.parentElement;
		const template = main.querySelector('template[data-market-device-snapshot]');

		if(template === null) {
			return;
		}

		const html = template.innerHTML;

		this.pending = {
			html: html,
			version: node.dataset.marketDeviceVersion,
			worker: node.dataset.marketDeviceWorker,
			shell: node.dataset.marketDeviceShell
		};

		this.kept = null;
		this.mounted = true;
		this.mounting = {};

		main.renderInner(html);

		const mark = document.getElementById('market-device-mark');

		if(
			mark !== null &&
			window.indexedDB !== undefined
		) {
			SellingMarketDeviceStore.writeContact(parseInt(mark.dataset.user)).catch(() => null);
		}

	}

	/**
	 * L'écran en attente gardé pour le poste de `context`, que la caisse appelle quand l'appareil le tient ouvert sous
	 * le service `key`, et seulement avec l'offre qui encaisse sans réseau (`offline`). Les ventes reçues que cet écran
	 * porte quittent ensuite l'appareil, offre ou pas : la liste rendue par le serveur les montre, et les garder les
	 * compterait deux fois. Une vente reçue après le rendu reste.
	 *
	 * Avec l'offre, l'écran ne s'écrit qu'une fois actif le service worker de sa version, coquille en cache (install()) :
	 * la coquille ne rouvre que l'écran de sa version (choose()), et un écran écrit sous un service worker plus ancien
	 * remplacerait celui que ce dernier rouvre encore. Sans lui, rien ne s'écrit ni ne part : l'écran et les ventes
	 * gardés au montage précédent restent ensemble, et le montage suivant réessaie. Un navigateur sans service worker
	 * (fenêtre privée, politique qui les bloque) ne rouvre jamais rien sans réseau : l'écran n'y a pas à être gardé,
	 * et la caisse y vit en ligne, ses ventes reçues partant comme sans l'offre. Rend vrai quand l'écran est gardé ou
	 * n'avait pas à l'être.
	 *
	 * Le verdict passe dans `kept` à sa résolution, sauf si un montage plus récent attend déjà le sien. Sans écran en
	 * attente, l'écran monté garde le verdict de sa garde, et une page qui n'en a monté aucun fait juger le sien une
	 * fois (judge()).
	 */
	static save(context, key, offline) {

		if(this.pending === null) {
			return (this.mounted || this.kept !== null) ? Promise.resolve(true) : this.judge(offline);
		}

		const pending = this.pending;
		this.pending = null;

		const written = (offline && ('serviceWorker' in navigator)) ?
			this.install(pending).then(installed => installed ?
				SellingMarketDeviceStore.writeSnapshot({
					structure: context.structure,
					market: context.market,
					user: context.user,
					version: pending.version,
					html: pending.html,
					writtenAt: Date.now()
				}).then(() => true) :
				false) :
			Promise.resolve(true);

		const saving = written
			.then(kept => kept ? SellingMarketDeviceStore.deleteSent(context, key, this.getSaleIds(pending.html)).then(() => true) : false)
			.catch(() => false)
			.then(kept => {

				if(
					this.saving === saving &&
					this.pending === null
				) {
					this.kept = kept;
				}

				return kept;

			});

		this.saving = saving;

		return saving;

	}

	/**
	 * Le verdict d'une page de la caisse qui ne monte aucun écran (Articles, Ventes, Réglages, Postes de caisse, une
	 * vente) : celui de l'écran que la coquille rouvrirait sans réseau à cette adresse (isKept()), pour la version du
	 * service worker qui sert la page (getWorkerVersion()). Une telle page laisse vendre comme l'accueil, et ne le doit
	 * qu'à un appareil qui se rouvrirait sans réseau au même endroit. Sans l'offre, ou sans service worker, rien ne se
	 * rouvre jamais sans réseau et rien ne se lit : la caisse y vit en ligne, comme dans save().
	 *
	 * Le verdict passe dans `kept` avec la garde de save() : un montage ou une garde arrivés pendant la lecture
	 * rendent le leur, que celle-ci n'écrase pas.
	 */
	static judge(offline) {

		const controller = ('serviceWorker' in navigator) ? (navigator.serviceWorker.controller ?? null) : null;
		const version = this.getWorkerVersion((controller === null) ? null : controller.scriptURL, document.getElementById('market-device-mark').dataset.version);

		const judging = this.readKept(offline, version)
			.catch(() => false)
			.then(kept => {

				if(
					this.saving === judging &&
					this.pending === null
				) {
					this.kept = kept;
				}

				return kept;

			});

		this.saving = judging;

		return judging;

	}

	/**
	 * Le verdict de l'écran monté tant que sa garde n'a pas rendu le sien, lu dans prime() avant la première peinture de
	 * la caisse : vrai quand l'appareil rouvrirait déjà sans réseau l'écran de cette version à cette adresse, la règle de
	 * judge(). Une caisse chargée qu'on recharge se peint ainsi ouverte dès la relecture de l'appareil, sans attendre
	 * l'aller-retour au serveur ni la garde, qui sur un réseau de marché prennent plusieurs secondes.
	 *
	 * Il ne rend jamais faux : seule la garde dit qu'un écran ne se rouvre pas, et elle écrit son verdict par-dessus à
	 * sa résolution (save()). Il ne remplace aucun verdict déjà rendu, ni celui d'un montage plus récent, qui présume
	 * pour lui-même.
	 */
	static presume(offline) {

		if(
			this.pending === null ||
			this.kept !== null
		) {
			return Promise.resolve();
		}

		const mounting = this.mounting;

		return this.readKept(offline, this.pending.version)
			.then(kept => {

				if(
					kept &&
					this.mounting === mounting &&
					this.kept === null
				) {
					this.kept = true;
				}

			})
			.catch(() => null);

	}

	/**
	 * La version de la coquille qui rouvrirait sans réseau une page servie par le service worker de `scriptURL`, celle
	 * de son adresse (MarketDeviceUi::urlWorker()), et `server`, la version du serveur, pour une page qu'aucun ne sert.
	 * Après une mise en production, seul l'accueil installe le service worker de la nouvelle version (install()) :
	 * jusque-là, celui de la précédente sert toutes les pages de la caisse et rouvre son propre écran, et une page sans
	 * écran monté qui jugerait sur la version du serveur demanderait de charger une caisse qui se rouvre déjà.
	 */
	static getWorkerVersion(scriptURL, server) {
		return (scriptURL === null) ? server : (new URL(scriptURL).searchParams.get('v') ?? server);
	}

	/**
	 * Vrai quand l'appareil peut vendre à cette adresse sans attendre de garder l'écran de la version `version` : sans
	 * l'offre, ou sans service worker, rien ne se rouvre jamais sans réseau et rien ne se lit (isKept()).
	 */
	static readKept(offline, version) {

		const armed = (offline && ('serviceWorker' in navigator));

		return (armed ? this.read(this.getMarket(location.pathname)) : Promise.resolve({contact: null, snapshots: [], entries: []}))
			.then(read => this.isKept(armed, location.pathname, version, read.contact, read.snapshots, read.entries));

	}

	/**
	 * Vrai quand l'appareil peut vendre sur la page `pathname` sans écran monté : sans l'offre (`armed` faux), ou quand
	 * la coquille y rouvrirait l'écran de la version `version` (choose()).
	 */
	static isKept(armed, pathname, version, contact, snapshots, entries) {
		return (armed === false || this.choose(pathname, version, contact, snapshots, entries) !== null);
	}

	/** Ce que l'appareil garde pour rouvrir le marché `market` sans réseau : son dernier utilisateur, ses écrans, ses postes. */
	static read(market) {

		return Promise.all([
			SellingMarketDeviceStore.readContact(),
			SellingMarketDeviceStore.getSnapshotsByMarket(market)
		])
			.then(([contact, snapshots]) => ((contact === null) ? Promise.resolve([]) : SellingMarketDeviceStore.getByUser(contact.user))
				.then(entries => ({contact: contact, snapshots: snapshots, entries: entries})));

	}

	/**
	 * Le service worker de la version de l'écran `pending`, inscrit à l'adresse qui porte cette version : une adresse
	 * changée fait toujours installer le service worker qu'elle sert, alors que `register()` à la même adresse ne
	 * fait rien, et c'est le seul geste qui le met à jour sous un onglet resté ouvert. Rend vrai une fois ce service
	 * worker actif et la coquille de cette version dans son cache, que l'installation écrit en dernier : le script
	 * servi est celui de la version du serveur au moment de la lecture, qui peut avoir changé depuis le rendu de
	 * l'écran, et seul le cache dit quelle coquille rouvrira l'écran.
	 */
	static install(pending) {

		return navigator.serviceWorker.register(pending.worker, {scope: '/caisse/'})
			.then(registration => this.waitActivated(registration, new URL(pending.worker, location.origin).href))
			.then(activated => activated ?
				caches.match(new URL(pending.shell, location.origin).href, {cacheName: this.getCacheName(pending.version)}) :
				undefined)
			.then(response => response !== undefined)
			.catch(() => false);

	}

	/**
	 * Le service worker de `registration` servi par `url`, attendu jusqu'à ce qu'il soit actif (vrai) ou écarté
	 * (faux), par exemple quand son installation, tout ou rien, a échoué : le précédent reste alors en place.
	 */
	static waitActivated(registration, url) {

		const worker = [registration.installing, registration.waiting, registration.active]
			.find(worker => worker !== null && worker.scriptURL === url);

		if(worker === undefined) {
			return Promise.resolve(false);
		}

		return new Promise(resolve => {

			const settle = () => {

				if(
					worker.state === 'activated' ||
					worker.state === 'redundant'
				) {
					worker.removeEventListener('statechange', settle);
					resolve(worker.state === 'activated');
				}

			};

			worker.addEventListener('statechange', settle);
			settle();

		});

	}

	/** Le cache où le service worker de `version` garde sa coquille (SellingMarketDeviceWorker.getCacheName()). */
	static getCacheName(version) {
		return 'selling-caisse-' + version;
	}

	/**
	 * Le retrait de ce qu'une offre passée avait armé sur cet appareil pour la structure de `context` (chantier caisse,
	 * lot R13a), que la caisse appelle à chaque rendu sans l'offre, donc après mount(), qui réécrit le dernier contact.
	 * Les écrans gardés de la structure s'effacent. Le service worker, les caches `selling-caisse-*` et le dernier
	 * contact sont communs à l'appareil : ils ne partent que si aucune autre structure n'y garde d'écran, sans quoi la
	 * caisse d'une structure sans l'offre retirerait sur une tablette partagée la caisse sans réseau d'une structure qui
	 * l'a. Rien de ce qui vend ou envoie n'est touché, file, ventes en cours, ventes reçues, clé et CryptoKey : la caisse
	 * continue en ligne, et la file part de cette page même. Pas de `Clear-Site-Data`, qui viderait aussi la base.
	 */
	static disarm(context) {

		if(this.disarmed.has(context.structure)) {
			return Promise.resolve();
		}

		this.disarmed.add(context.structure);

		return SellingMarketDeviceStore.eraseStructure(context.structure)
			.then(others => others ? null : this.unregister());

	}

	static unregister() {

		if(('serviceWorker' in navigator) === false) {
			return Promise.resolve();
		}

		return navigator.serviceWorker.getRegistrations()
			.then(registrations => Promise.all(registrations
				.filter(registration => registration.scope === location.origin + '/caisse/')
				.map(registration => registration.unregister())))
			.then(() => caches.keys())
			.then(names => Promise.all(names
				.filter(name => name.startsWith('selling-caisse-'))
				.map(name => caches.delete(name))));

	}

	/** Les ventes que la liste du serveur porte dans `html`, par les ids de leurs lignes (`MarketUi::getListItem()`). */
	static getSaleIds(html) {
		return [...html.matchAll(/\sid="market-sale-([0-9]+)"/g)].map(match => parseInt(match[1]));
	}

	/** Posé en onrender dans la coquille, que le service worker sert quand le réseau manque. */
	static restore(node) {

		SellingMarketDeviceSend.setNetwork(false);

		const main = node.parentElement;
		const market = this.getMarket(location.pathname);
		const unavailable = () => main.qs('[data-market-device-unavailable]', node => node.classList.remove('hide'));

		if(
			market === null ||
			window.indexedDB === undefined
		) {
			unavailable();
			return;
		}

		this.read(market)
			.then(read => this.choose(location.pathname, node.dataset.marketDeviceVersion, read.contact, read.snapshots, read.entries))
			.then(snapshot => {

				if(snapshot === null) {
					unavailable();
				} else {

					main.renderInner(snapshot.html);

					// Une page de la caisse rouverte sans réseau montre l'écran de la vente, et dit dans son corps que la
					// page demandée attend le réseau
					const page = this.getOfflinePage(location.pathname);

					if(page !== '') {
						SellingMarketDevice.paintOffline(page);
					}

				}

			})
			.catch(unavailable);

	}

	/** La page de la caisse que nomme `pathname`, celle dont SellingMarketDevice.paintOffline() peint l'absence. */
	static getOfflinePage(pathname) {

		const match = pathname.match(this.PATH);

		if(
			match === null ||
			match[2] === undefined
		) {
			return '';
		}

		if(match[2].startsWith('vente/')) {
			return 'sale';
		}

		return {
			articles: 'items',
			ventes: 'sales',
			configuration: 'settings',
			postes: 'postes'
		}[match[2]];

	}

	static getMarket(pathname) {

		const match = pathname.match(this.PATH);

		return (match === null) ? null : parseInt(match[1]);

	}

	/**
	 * L'instantané que la coquille rouvre, ou null : l'adresse nomme un marché, l'appareil connait son dernier
	 * utilisateur, celui-ci a un instantané de ce marché, son poste y est ouvert ou attend sa fermeture, et
	 * l'instantané a été rendu pour cette version de la coquille. Celui d'un autre utilisateur n'est jamais rendu.
	 */
	static choose(pathname, version, contact, snapshots, entries) {

		const market = this.getMarket(pathname);

		if(
			market === null ||
			contact === null
		) {
			return null;
		}

		const snapshot = snapshots.find(snapshot => snapshot.market === market && snapshot.user === contact.user);

		if(snapshot === undefined) {
			return null;
		}

		const entry = entries.find(entry => entry.structure === snapshot.structure && entry.market === market && entry.user === contact.user);

		if(
			entry === undefined ||
			entry.state === 'taking' ||
			entry.state === 'ended' ||
			snapshot.version !== version
		) {
			return null;
		}

		return snapshot;

	}

}
