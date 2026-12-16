/**
 * Le poste de caisse de cet appareil, pris par la session sans clé d'API (chantier caisse, lot L3b), sous drapeau.
 *
 * L'appareil tire la clé et le secret de son service, et le serveur ne rend jamais le secret. Tant que la prise
 * n'a pas reçu de réponse, l'entrée garde le secret pour rejouer la même prise, que le serveur reconnait sans
 * consommer de plafond. Une réponse qui porte le service le remplace par une CryptoKey non extractible. Une
 * réponse de refus efface l'entrée, secret compris : aucun refus ne se lève sur une prise déjà réussie, et le
 * geste suivant tire une clé neuve.
 *
 * Toute lecture-écriture de l'entrée passe sous un verrou propre au poste (navigator.locks), pour que deux onglets
 * qui chargent ensemble ne prennent qu'un service. Une vente payée tire son numéro sous un verrou à part, qui ne
 * couvre aucune requête (lot L3c-file) : la reprise tient le verrou du poste pendant qu'elle attend le serveur, et
 * une vente payée hors ligne ne doit pas l'attendre. La file et le rendu passent par SellingMarketDeviceSend, la vente
 * en cours et la liste par SellingMarketDeviceSale (lot L3c-vente).
 *
 * Trois formes de réponse comptent ici : une réponse qui porte `service`, une réponse lisible sans `service` (un
 * refus, que la chaine d'erreur affiche d'elle-même, ou un 4xx), et pas de réponse (coupure, 5xx).
 */
class SellingMarketDevice {

	// L'état que montre la marque, pour les gestes qui le lisent au clic : load, open, returning ou ended, et null tant
	// que la reprise n'a pas rendu, ce qu'attend un clic arrivé avant elle (ready)
	static state = null;
	static id = null;
	static ready = Promise.resolve();

	// La part de la reprise qui ne lit que la base de l'appareil, avant tout appel au serveur : au premier chargement, la
	// vente que nomme l'adresse se dessine dès qu'elle a rendu (SellingMarketDeviceSale.wakeup())
	static painted = Promise.resolve();

	// Ce que la marque et la liste montraient au dernier rendu, par poste : la page suivante de la caisse le repeint dans
	// la tâche même où elle se pose, sans quoi le navigateur peindrait l'écran du serveur seul le temps que la reprise
	// relise l'appareil, un aller-retour au serveur. Une navigation peut mener à la caisse d'un autre marché, dont le
	// poste ne doit jamais se peindre avec ce qu'un autre montrait
	static remembered = new Map();

	// L'attente de la file se lève au chargement de la page, au retour du réseau, au retour de l'onglet et à la reprise
	// périodique, jamais à chaque rendu de la caisse : sinon chaque navigation renverrait toute la file
	static woken = false;

	// La reprise périodique, qui ne tourne que tant que l'appareil a quelque chose à envoyer (watch())
	static WATCH_DELAY = 15000;
	static watcher = null;

	// La clôture repart une fois le poste rendu : son second envoi ne s'intercepte pas
	static closing = false;

	// Le canal entre onglets s'écoute une fois par page, et ses messages se regroupent en un passage par tâche
	static listening = false;
	static refreshing = false;

	// Le bandeau d'un geste qui attend le réseau reste affiché jusqu'à ce que la marque se repeigne en ligne
	static networkShown = false;

	// Le marché dont la page s'est relue parce qu'il ne vend plus (leaveSelling()), ou null
	static sellingLeft = null;

	// La clôture partie sans réponse : la caisse a pu être clôturée, et le second appui la relit sans attendre que la
	// marque se dise en ligne (submitServer())
	static closeLost = false;

	// Les classes des requêtes nées d'un geste vers le serveur, par classe du cadriciel (getAnswerless())
	static answerless = new Map();

	// L'état de l'écran de la caisse (getScreenState()), le verdict de l'écran gardé qui l'a donné, et l'entrée qu'il a
	// lue : null tant que l'appareil n'a rien relu, et rien de ce qui en dépend ne se montre
	static screen = null;
	static screenKept = null;
	static screenEntry = null;

	// Ce que l'écran montre dans son état (getScreenShown())
	static screenShown = [];

	// La clôture, que la caisse ne demande pas au serveur sans réseau (openOffline())
	static CLOSE = '/selling/market:close';

	// Le panneau de la caisse qui quitte l'historique (closePanel()), ou null
	static panelClosing = null;

	// Le menu en plein écran qui quitte l'historique (purgeDropdown()), ou null
	static dropdownClosing = null;

	// Les actions du bureau ouvertes depuis le client d'une vente, dont la caisse prend le rechargement à son compte
	// (absorbReload()). Toute autre action recharge la page : ce que la caisse relit ne vaut que pour celles-ci
	static RELOADS_ABSORBED = ['/selling/customer:doUpdate', '/payment/wallet:doCreate', '/payment/wallet:doEnable'];

	static isSupported() {

		return (
			window.isSecureContext === true &&
			navigator.locks !== undefined &&
			window.indexedDB !== undefined &&
			window.crypto !== undefined &&
			window.crypto.subtle !== undefined &&
			window.BroadcastChannel !== undefined
		);

	}

	static getMark() {
		return document.getElementById('market-device-mark');
	}

	/** Vrai si la structure de la caisse a l'offre qui encaisse sans réseau (`Sale::acceptMarketOffline()`). */
	static isOffline() {
		return (this.getMark()?.dataset.offline !== undefined);
	}

	// Le message de chaque raison de getPayRefusal(), que l'écran écrit aussi sous « Vente payée » grisée
	static PAY_REFUSALS = {
		closed: 'MarketDevice::payClosed',
		offline: 'MarketDevice::payOffline',
		disconnected: 'MarketDevice::payDisconnected',
		denied: 'MarketDevice::payDenied'
	};

	/**
	 * Vrai sur la page d'une caisse clôturée (`data-closed` sur la marque), que la caisse relit dès qu'une réponse du
	 * serveur dit que le marché ne vend plus (SellingMarketDevice.leaveSelling()). Une vente payée ensuite serait mise
	 * de côté par le serveur (MarketDeviceSetAside, AFTER_CLOSE). Un marché qui ne vend pas encore n'est pas clôturé :
	 * la réponse seule ne suffit donc pas à le dire.
	 */
	static isClosed() {
		return (this.getMark()?.dataset.closed !== undefined);
	}

	/**
	 * Ce qui empêche de payer une vente sur cet appareil : `closed` sur une caisse clôturée, `denied` sur un rôle de
	 * vente que le serveur a dit retiré, l'un et l'autre offre comprise, `offline` sans réseau, `disconnected` avec une
	 * session perdue, null sinon. Sans l'offre, une vente ne se paie qu'en ligne et sous une session valide, la file ne
	 * relayant alors qu'un envoi qui a échoué : encaisser sans le serveur, c'est ce que l'offre réserve (lot R13b). Le
	 * rôle retiré se garde hors ligne, jusqu'à la réponse qui le dit rendu : une vente payée sans lui n'entrerait pas.
	 * Une vente déjà en file part toujours.
	 */
	static getPayRefusal() {

		if(this.isClosed()) {
			return 'closed';
		}

		if(SellingMarketDeviceSend.denied) {
			return 'denied';
		}

		if(this.isOffline()) {
			return null;
		}

		if(SellingMarketDeviceSend.network === 'offline') {
			return 'offline';
		}

		if(SellingMarketDeviceSend.disconnected) {
			return 'disconnected';
		}

		return null;

	}

	/**
	 * Le poste nommé par la marque, ou par le panneau du geste quand il est ouvert à son adresse : rien n'est alors
	 * affiché sous lui.
	 */
	static getContext(node = null) {

		const source = this.getMark() ?? (node === null ? null : node.firstParent('.panel[data-market]'));

		if(source === null) {
			return null;
		}

		return {
			structure: parseInt(source.dataset.structure),
			market: parseInt(source.dataset.market),
			user: parseInt(source.dataset.user)
		};

	}

	static lock(context, callback) {
		return SellingMarketDeviceSend.lockPoste(context, callback);
	}

	/**
	 * Posé en onrender sur la marque, rejoué à chaque rendu de la caisse : il ne lève jamais, une exception y ferait
	 * tomber tous les onrender suivants de la page. `wake` lève l'attente de la file, ce que fait aussi le premier
	 * rendu de la page.
	 */
	static resume(wake = false) {

		const context = this.getContext();

		if(context === null) {
			return;
		}

		if(this.isSupported() === false) {
			this.paintScreen('unsupported', null);
			return;
		}

		this.listen();

		// Rien de ce qui se peint avant la relecture n'autorise un geste : les clics attendent `ready`, et la vente
		// dessinée depuis la mémoire n'en accepte aucun (SellingMarketDeviceSale.drawRemembered())
		const remembered = this.paintRemembered(context);

		// Au premier chargement, sans rien en mémoire, la base de l'appareil se peint avant l'aller-retour au serveur. La
		// mémoire, elle, s'est peinte avant le verdict présumé de l'écran monté, que seul l'état de l'écran reprend
		this.painted = this.prime(context)
			.then(() => remembered ?
				this.paintScreen(this.getScreenState(true, this.screenEntry), SellingMarketDeviceShell.kept) :
				this.read(context).then(data => this.paint(context, this.remember(context, data))))
			.catch(() => null);

		// Le poste que cette relecture rend ou efface, une fermeture demandée qui aboutit enfin, un rendu dont la réponse
		// s'est perdue, figure encore dans la liste que le serveur a rendue avant elle : la page Postes de caisse se
		// relit, comme après le geste (close()), et le panneau de clôture aussi, qui sinon montrerait le poste ouvert sur
		// un autre appareil
		this.ready = this.painted
			.then(() => this.lock(context, () => this.synchronize(context)))
			.catch(() => null)
			.then(result => this.render(context).then(() => {

				// L'ouverture du poste aboutie à la reprise retire le message de celle restée sans réponse (showTakeNetwork())
				if(result === 'open') {
					Lime.Alert.hideStaticErrors();
					this.refreshCancel(context);
				}

				if(this.leaveSelling(context)) {
					return;
				}

				if(
					result === 'returned' &&
					(
						document.getElementById('market-devices') !== null ||
						this.isClosePanelOpen()
					)
				) {
					this.navigate(location.href);
				}

			}))
			.catch(() => null);

		const woken = (wake || this.woken === false);
		this.woken = true;

		// La reprise renvoie ce qui attendait, après le verrou du poste : la file ne s'envoie jamais sous lui que pour
		// un rendu ou un poste fermé ailleurs
		this.ready
			.then(() => SellingMarketDeviceStore.read(context))
			.then(entry => {

				if(entry === null || entry.state !== 'open') {
					return null;
				}

				return (woken ? SellingMarketDeviceStore.wake(context, entry.key) : Promise.resolve()).then(() => this.send(context, entry.key));

			})
			.catch(() => null);

	}

	/**
	 * La file du poste relevée avant la reprise, qui peut l'envoyer avant le premier dessin
	 * (SellingMarketDeviceSale.prime()), et le verdict de l'écran monté présumé avant ce dessin
	 * (SellingMarketDeviceShell.presume()) : sans lui, une caisse chargée se peindrait à charger le temps de la reprise.
	 */
	static prime(context) {

		// Sur l'accueil, la marque fait partie de l'écran que SellingMarketDeviceShell.mount() rend : le montage attend
		// déjà son verdict quand resume() part, et la présomption lit la base en même temps que la file
		return Promise.all([
			SellingMarketDeviceStore.read(context)
				.then(entry => (entry === null || entry.state === 'taking') ? [] : SellingMarketDeviceStore.getSales(entry.key))
				.then(sales => SellingMarketDeviceSale.prime(sales)),
			SellingMarketDeviceShell.presume(this.isOffline())
		])
			.catch(() => null);

	}

	/** La file du service `key` envoyée par cet onglet si aucun autre ne l'envoie, puis la marque redessinée. */
	static send(context, key) {

		return SellingMarketDeviceSend.flush(context, key)
			.catch(() => null)
			.then(() => this.leaveSelling(context) ? null : this.render(context))
			.catch(() => null);

	}

	/**
	 * L'écoute du canal entre onglets, posée une fois : un message qui nomme le poste de la page fait relire la base et
	 * redessiner la marque, regroupés en un seul passage par tâche, puis envoyer ce qui peut l'être. Rien d'autre
	 * n'est lu du message, et l'attente d'une vente n'est jamais levée par lui.
	 */
	static listen() {

		const channel = SellingMarketDeviceStore.getChannel();

		if(this.listening || channel === null) {
			return;
		}

		this.listening = true;

		// Le renvoi parti du minuteur de cet onglet ne lui revient pas par le canal : il redessine la marque du poste
		// de la page, et d'elle seule, la déconnexion pouvant poser le minuteur d'un autre poste
		SellingMarketDeviceSend.onScheduled = context => {

			const contextPage = this.getContext();

			if(SellingMarketDeviceQueue.isMessage(context, contextPage)) {
				this.render(contextPage).catch(() => null);
			}

		};

		channel.addEventListener('message', event => {

			const context = this.getContext();

			if(
				SellingMarketDeviceQueue.isMessage(event.data, context) === false ||
				this.refreshing
			) {
				return;
			}

			this.refreshing = true;

			setTimeout(() => {

				this.refreshing = false;

				SellingMarketDeviceStore.read(context)
					.then(entry => (entry === null || entry.state !== 'open') ? this.render(context) : this.send(context, entry.key))
					.catch(() => null);

			});

		});

	}

	/**
	 * Le poste relu auprès du serveur. Rend le résultat du rendu quand la relecture le lance (returnService()), et
	 * `returned` quand elle efface un poste que le serveur tient déjà fermé, ce que resume() lit.
	 */
	static synchronize(context) {

		return SellingMarketDeviceStore.read(context).then(entry => {

			if(entry === null) {
				return;
			}

			if(entry.state === 'taking') {
				return this.sendTake(entry, null);
			}

			return this.readService(entry).then(answer => {

				// Sans réponse, l'entrée reste telle quelle jusqu'à la reprise suivante
				if(answer === null) {
					return;
				}

				// Le poste rendu ou déclaré fermé ailleurs ne vend plus, dès cette lecture : il perd sa CryptoKey, qui
				// ne scellerait plus que des ventes que le serveur mettrait de côté, puis sa file part, déjà scellée,
				// chaque vente mise de côté par le serveur, et l'appareil l'oublie. Une vente refusée le retient,
				// terminé (décision du 18/10)
				if(
					answer.service === null ||
					answer.service.status !== 'open'
				) {
					return SellingMarketDeviceStore.setState(entry, entry.key, 'ended')
						.then(() => SellingMarketDeviceStore.wake(entry, entry.key))
						.then(() => SellingMarketDeviceSend.flush(entry, entry.key, {wait: true, force: true}))
						.then(() => this.erasePoste(entry, entry.key))
						.then(erased => erased ? 'returned' : null);
				}

				// Les ventes mises de côté que le gérant a reprises entrent dans le marché : la liste et le panneau du
				// poste les lisent alors comme reçues, réseau coupé compris. Le fichier et la route ne se déploient pas au
				// même instant, et un appareil garde son fichier jusqu'au rechargement : une route d'avant `resumed` ne
				// le rend pas, et ne dit alors aucune reprise
				const resumed = (answer.resumed === undefined) ? [] : answer.resumed;

				return SellingMarketDeviceStore.markResumed(entry, entry.key, resumed).then(() => {

					// Un marché qui ne vend plus, ou un drapeau coupé, n'a plus besoin du poste, comme celui dont la
					// fermeture est demandée : le rendu fait partir la file avant lui, et reste demandé tant qu'une vente
					// attend, ce qui garde la reprise périodique. Une vente refusée le retient, le temps qu'on l'écarte
					// (SellingMarketDeviceSend.returnService())
					if(
						entry.state === 'returning' ||
						answer.selling === false
					) {
						return this.returnService(entry);
					}

				});

			});

		});

	}

	/**
	 * Pose la reprise suivante tant qu'une vente attend son envoi, que la fermeture est demandée ou que l'ouverture du
	 * poste n'a pas eu sa réponse, et la retire dès que plus rien n'attend. Une ouverture restée sans réponse laissait
	 * sinon l'écran sur son sablier jusqu'au rechargement de la page. Le réseau revient souvent sans événement
	 * `online`, sur un wifi qui accroche ou une 4G
	 * faible : sans elle, une fermeture demandée n'aurait plus d'occasion de partir avant le retour de l'onglet, et la
	 * file attendrait jusqu'à une minute entre deux essais. Une session perdue l'arrête : seule la reconnexion, qui
	 * recharge la caisse, peut la rétablir, et chaque essai effacerait « Me reconnecter » de la marque.
	 */
	static watch(entry, sales) {

		const next = (entry === null) ? null : SellingMarketDeviceQueue.getNext(sales, 0, true);

		const waiting = (
			entry !== null &&
			entry.disconnected !== true &&
			(
				entry.state === 'taking' ||
				(
					next?.suspended !== true &&
					(entry.state === 'returning' || next !== null)
				)
			)
		);

		if(waiting === false) {
			clearTimeout(this.watcher);
			this.watcher = null;
			return;
		}

		if(this.watcher !== null) {
			return;
		}

		this.watcher = setTimeout(() => {
			this.watcher = null;
			this.resume(true);
		}, this.WATCH_DELAY);

	}

	/**
	 * Ce que la marque et la liste montrent du poste de `context`, lu dans la base de l'appareil : son entrée, la file de
	 * son service, les ventes refusées de ses postes précédents et ses ventes en cours.
	 */
	static read(context) {

		return SellingMarketDeviceStore.read(context).then(entry => {

			const key = (entry === null || entry.state === 'taking') ? null : entry.key;

			return Promise.all([
				(key === null) ? Promise.resolve([]) : SellingMarketDeviceStore.getSales(key),
				SellingMarketDeviceStore.getRefusedByPoste(context, key),
				SellingMarketDeviceStore.getDrafts(context)
			]).then(([sales, previous, drafts]) => ({entry: entry, sales: sales, previous: previous, drafts: drafts}));

		});

	}

	static getPosteKey(context) {
		return context.structure +'-'+ context.market +'-'+ context.user;
	}

	/** `data`, lu par read(), gardé comme ce que montre le poste de `context`. */
	static remember(context, data) {

		this.remembered.set(this.getPosteKey(context), data);

		return data;

	}

	static getRemembered(context) {
		return this.remembered.get(this.getPosteKey(context)) ?? null;
	}

	/**
	 * La marque et la liste repeintes depuis ce que le poste de `context` montrait au dernier rendu. Appelé dans un
	 * onrender, il ne lève jamais. Rend vrai quand il y avait quelque chose en mémoire.
	 */
	static paintRemembered(context) {

		const data = this.getRemembered(context);

		if(data === null) {
			return false;
		}

		try {
			this.paint(context, data);
		} catch(error) {
			// Un repeint qui échoue en chemin est refait en entier par le rendu qui suit la relecture
		}

		return true;

	}

	static render(context) {

		return this.read(context).then(data => {

			const entry = data.entry;

			if(entry !== null) {
				SellingMarketDeviceSend.schedule(context, entry.key, data.sales);
			}

			this.watch(entry, data.sales);

			// Sans marque, aucun écran n'est à garder : c'est le panneau de prise ouvert seul
			if(this.getMark() === null) {
				return {saved: Promise.resolve(true)};
			}

			this.state = this.getState(entry);
			this.id = this.getId(entry);

			SellingMarketDeviceShare.schedule(context, entry);

			this.remember(context, data);
			this.paintMark(data);

			const offline = this.isOffline();

			// L'écran se garde pour la coquille tant que l'appareil tient le poste, et le service worker qui le rouvre
			// s'inscrit alors (SellingMarketDeviceShell.save()) : un appareil sans poste ne vend pas hors ligne, ni une
			// structure sans l'offre
			const saved = (this.state === 'open' || this.state === 'returning') ?
				SellingMarketDeviceShell.save(context, entry.key, offline) :
				Promise.resolve(false);

			// La garde rendue repeint l'écran avec son verdict (paintScreen())
			saved.then(() => this.paintScreen(this.getScreenState(true, this.screenEntry), SellingMarketDeviceShell.kept));

			if(offline === false) {
				SellingMarketDeviceShell.disarm(context).catch(() => null);
			}

			// Les ventes refusées d'un poste précédent ne se montrent que dans la liste : elles ne retiennent ni le poste en
			// cours, ni sa marque. Le rendu rend la garde de l'écran qu'il a demandée, enveloppée pour qu'elle ne se
			// résolve pas avec lui : la prise du poste de caisse en a besoin hors de l'accueil (take())
			return SellingMarketDeviceSale.list(context, data.sales, data.previous, this.getDraftsListed(data)).then(() => ({saved: saved}));

		});

	}

	/**
	 * L'état de l'écran de la caisse, qui décide du bloc de chargement montré à la place de l'accueil, et de
	 * « Nouvelle vente » (planche R15, A1) : `unsupported` pour un navigateur incapable, `load` sans poste de caisse,
	 * `pending` pendant la prise, `ended` pour un poste de caisse fermé ailleurs, `open` une fois le poste de caisse
	 * tenu. Seul `open` laisse vendre, sans attendre que l'écran soit gardé (`kept`, SellingMarketDeviceShell) : après
	 * une mise en production, la garde retélécharge la coquille et ses fichiers, ce qui prend plusieurs minutes sur un
	 * réseau de marché, et la vente part au serveur en attendant (décidé le 2026-11-28, poste rendu sans vente au bout
	 * de 3 min 44 le 2026-11-27). Seule la réouverture sans réseau attend la garde.
	 */
	static getScreenState(supported, entry) {

		if(supported === false) {
			return 'unsupported';
		}

		if(entry === null) {
			return 'load';
		}

		if(entry.state === 'taking') {
			return 'pending';
		}

		if(entry.state === 'ended') {
			return 'ended';
		}

		return 'open';

	}

	static paintScreen(state, kept) {

		this.screen = state;
		this.screenKept = kept;
		this.screenShown = this.getScreenShown(state, SellingMarketDeviceShell.mounted, this.screenEntry);

		document.qsa('[data-market-device-shown]', node => this.showScreen(node));

	}

	/**
	 * Ce que montre l'écran dans l'état `state` : cet état, et `away` sur une page qui n'a pas monté l'écran et
	 * l'attend gardé. Seul l'accueil de la caisse monte l'écran et le fait garder, et une telle page n'y mène par
	 * aucun autre lien (« Ouvrir un poste de caisse », MarketUi::getSales()).
	 *
	 * S'y ajoute `held` quand l'appareil tient son poste ouvert (`entry`), `unheld` sinon. Un geste en ligne scellé
	 * sous la clé du poste, comme le remplacement d'un mode de règlement sur une vente reçue (lot R19b), n'attend que
	 * le poste : l'écran gardé ne sert qu'à rouvrir la caisse sans réseau, et une page qui n'en monte aucun le juge
	 * non gardé tant que l'accueil n'a pas gardé celui de la version servie (SellingMarketDeviceShell.judge()).
	 */
	static getScreenShown(state, mounted, entry = null) {

		const held = (entry !== null && entry.state === 'open');

		return [
			state,
			...((state === 'pending' && mounted === false) ? ['away'] : []),
			held ? 'held' : 'unheld',
			...(held ? ['poste-'+ entry.id] : [])
		];

	}

	/**
	 * Posé en onrender sur ce qui ne se montre que dans certains états de l'écran (MarketDeviceUi::getShown()), et
	 * repeint par paintScreen(). Le chargement en cours dit « Réessayer » quand l'écran n'a pas pu être gardé.
	 */
	static showScreen(node) {

		// Avant la première peinture, le nœud reste tel que la page l'a rendu : ce qu'elle montre d'office (« Nouvelle
		// vente » grisée) ne disparait pas pour reparaitre à la peinture
		if(this.screen === null) {
			return;
		}

		const states = node.dataset.marketDeviceShown.split(' ');

		// Une vente que l'avoir du poste annule déjà (SellingMarketDeviceSale.drawCorrectedSale()) ne se corrige plus : ses
		// gestes se montrent grisés de la raison commune, dans l'état `corrected` (MarketUi::getSaleClosedMore())
		const screenShown = (node.closest('[data-market-device-corrected]') === null) ? this.screenShown : this.screenShown.filter(state => ['held', 'unheld'].includes(state) === false && state.startsWith('poste-') === false).concat(['corrected']);

		const shown = states.some(state => screenShown.includes(state));

		node.classList.toggle('hide', (node.dataset.marketDeviceShownNot === undefined) ? (shown === false) : shown);
		node.qsa('[data-market-device-retry]', button => button.classList.toggle('hide', button.dataset.marketDeviceRetry !== ((this.screenKept === false) ? 'failed' : 'waiting')));

	}

	/** L'état que montre la marque pour l'entrée `entry` : load, open, returning ou ended. */
	static getState(entry) {
		return (entry === null || entry.state === 'taking') ? 'load' : entry.state;
	}

	/** La ligne du poste de cet appareil, null pour un poste terminé, dont la ligne n'est plus la sienne et qu'il ne peut plus rendre. */
	static getId(entry) {
		return (entry === null || entry.state === 'taking' || entry.state === 'ended') ? null : entry.id;
	}

	/** Les ventes en cours que la liste montre : celles d'un poste ouvert seulement. */
	static getDraftsListed(data) {
		return (data.entry !== null && data.entry.state === 'open') ? data.drafts : [];
	}

	/**
	 * La marque et la liste dessinées depuis `data`, sans rien écrire ni rien envoyer : c'est tout ce que la mémoire
	 * repeint avant la relecture de l'appareil, et le rendu le refait ensuite avec ce qu'il a relu.
	 */
	static paint(context, data) {

		if(this.getMark() === null) {
			return;
		}

		this.paintMark(data);

		// La liste cache les ventes que le serveur rend pour ce poste et dessine les siennes à leur place : sans l'id du
		// poste, celui du rendu n'étant pas encore connu au premier dessin, chacune y figurait deux fois
		this.id = this.getId(data.entry);

		SellingMarketDeviceSale.paintList(context, data.sales, data.previous, this.getDraftsListed(data));

	}

	static paintMark(data) {

		const mark = this.getMark();
		const entry = data.entry;
		const id = this.getId(entry);

		this.screenEntry = entry;
		this.paintScreen(this.getScreenState(true, entry), SellingMarketDeviceShell.kept);

		const state = SellingMarketDeviceQueue.getMark(entry, data.sales, SellingMarketDeviceSend.network, SellingMarketDeviceSend.disconnected, SellingMarketDeviceSend.denied);

		mark.qsa('[data-market-device-state]', node => node.classList.toggle('hide', node.dataset.marketDeviceState !== state));

		mark.qsa('[data-market-device-waiting]', node => node.textContent = node.dataset.marketDeviceWaiting.replace('{value}', SellingMarketDeviceQueue.countWaiting(data.sales)));

		this.paintThis(document, id);

		const open = document.getElementById('market-devices-open');

		if(open !== null) {
			this.showOwn(open, id);
		}

		if(this.networkShown && SellingMarketDeviceSend.network === 'online') {
			Lime.Alert.hideStaticErrors();
			this.networkShown = false;
		}
		this.showClose(id);

		this.showChargingReason(id, data.drafts);

	}

	/**
	 * La raison grisée de « Fermer le poste », dans la ligne des Réglages du poste de cet appareil (`id`) : le serveur n'y
	 * connait que l'heure de l'envoi, l'appareil y pose celle de la vente qui attend la carte, comme dans son panneau.
	 */
	static showChargingReason(id, drafts) {

		const reason = (id === null) ? null : document.qs('[data-market-device-id="'+ id +'"] [data-market-device-charging-reason]');
		const draftCharging = drafts.find(draft => SellingMarketDeviceDraft.isCharging(draft)) ?? null;

		if(
			reason !== null &&
			draftCharging !== null
		) {
			reason.textContent = reason.dataset.marketDeviceLabel.replace('{time}', draftCharging.createdAt.substring(11, 16));
		}

	}

	/** Posé en onrender sur la liste des postes, des Réglages comme de la clôture. */
	static showThis(table) {
		this.paintThis(table, this.id);
	}

	/**
	 * Sur la page Postes de caisse, le poste de cet appareil (`id`) quitte le tableau pour son bloc, que le serveur a
	 * rendu masqué pour chaque poste ouvert (MarketDeviceUi::getOpen()), et le tableau ne garde que les autres. Posé en
	 * onrender sur les postes ouverts, qu'une action rend de nouveau, et rejoué à chaque rendu de la caisse (paintMark()),
	 * qui met à jour le bloc du poste.
	 */
	static showOwn(open, id = this.id) {

		const own = (id === null) ? null : open.qs('[data-market-device-own="'+ id +'"]');

		if(own === null) {
			return;
		}

		own.classList.remove('hide');

		const table = open.qs('.market-devices-table');

		table.qs('[data-market-device-id="'+ id +'"]', row => row.remove());

		const others = table.qsa('[data-market-device-id]').length;

		open.qsa('[data-market-device-others]', title => title.classList.toggle('hide', title.dataset.marketDeviceOthers !== '1'));
		open.qs('[data-market-device-others-count]', count => {
			count.textContent = String(others);
			count.classList.toggle('hide', others === 0);
		});
		open.qs('[data-market-device-others-none]', none => none.classList.toggle('hide', others > 0));
		table.classList.toggle('hide', others === 0);

		this.showPoste(own.qs('[data-market-device-refused]'));

		// Une vente payée reste en cours le temps de son « Annuler » (SellingMarketDeviceSale.PAY_DELAY) : la page ouverte
		// pendant ce délai la lirait encore en cours, et seul le rendu qui suit son passage dans la file la retire
		own.qs('[data-market-device-drafts]', block => this.showDrafts(block));

	}

	/**
	 * Sur la ligne du poste de cet appareil (`id`) dans `root`, « Cet appareil » se montre, et ce qui ne vaut que pour
	 * les postes des autres appareils se cache, comme « Fermer » à la clôture, qui ferme déjà celui-ci.
	 */
	static paintThis(root, id) {

		root.qsa('[data-market-device-id]', node => {

			const isThis = (parseInt(node.dataset.marketDeviceId) === id);

			node.qsa('[data-market-device-this]', badge => badge.classList.toggle('hide', isThis === false));
			node.qsa('[data-market-device-not-this]', other => other.classList.toggle('hide', isThis));

		});

	}

	/**
	 * Le panneau de clôture rend une consigne, une pesée et un bouton par poste ouvert, et ceux de l'appareil qui n'en
	 * tient aucun : le poste de cet appareil se ferme avec la clôture (submitClose()), qui ne laisse ouverts que les
	 * autres. L'appareil montre ceux de son poste, à la même lecture que la marque « Cet appareil » (paintMark()).
	 * Posé en onrender sur le lien « Clôturer plus tard », présent dans chaque variante : le pied du panneau se rend après son corps (Lime.Panel.paint()).
	 */
	static showClose(id) {

		const nodes = Array.from(document.qsa('[data-market-device-close-for]'));
		const chosen = this.getCloseFor(id, nodes.map(node => node.dataset.marketDeviceCloseFor));

		nodes.forEach(node => node.classList.toggle('hide', node.dataset.marketDeviceCloseFor !== chosen));

	}

	/** Les blocs de la clôture que montre l'appareil dont le poste est `id` parmi ceux de `fors` : les siens, sinon ceux d'un appareil sans poste. */
	static getCloseFor(id, fors) {
		return (id !== null && fors.includes(String(id))) ? String(id) : '';
	}

	/**
	 * Posé en onrender sur le bloc du navigateur incapable, dans le panneau qui charge la caisse : il prend la place de
	 * la pesée et du bouton dès l'ouverture.
	 */
	static showUnsupported(node) {

		if(this.isSupported()) {
			return;
		}

		node.classList.remove('hide');
		node.parentElement.qs('[data-market-device-supported]', supported => supported.classList.add('hide'));

	}

	/**
	 * Posé en onrender sur le bloc des ventes en cours, dans le panneau du poste, sur la page Postes de caisse et dans
	 * le panneau de la clôture : chaque vente en cours qui a un montant retient le poste, qui les emporterait en
	 * s'effaçant, et la clôture, qui le ferme. Le bloc les liste et mène à chacune, et les boutons de la clôture ne
	 * partent plus tant qu'il en reste ; « Fermer le poste » se retire avec le panneau du poste (showPoste()). Une vente dont la carte attend sur le TPE
	 * a déjà son bloc.
	 */
	static showDrafts(block) {

		const context = this.getContext(block);

		if(
			context === null ||
			this.isSupported() === false
		) {
			return;
		}

		SellingMarketDeviceStore.read(context)
			.then(entry => (entry === null || entry.state !== 'open') ? [] : SellingMarketDeviceStore.getDrafts(context))
			.then(drafts => {

				const unfinished = this.getDraftsUnfinished(drafts);

				block.classList.toggle('hide', unfinished.length === 0);
				block.qsa('[data-market-device-drafts-plural]', title => title.classList.toggle('hide', title.dataset.marketDeviceDraftsPlural !== (unfinished.length > 1 ? 'many' : 'one')));
				block.qsa('[data-market-device-drafts-count]', count => count.textContent = String(unfinished.length));

				block.qs('[data-market-device-drafts-links]', links => {

					const template = block.qs('template[data-market-device-drafts-link]');

					links.replaceChildren(...unfinished.map(draft => {

						const line = template.content.firstElementChild.cloneNode(true);

						line.qs('a', link => {
							link.dataset.marketDeviceOpenDraft = draft.id;
							link.textContent = link.dataset.marketDeviceLabel
								.replace('{time}', draft.createdAt.substring(11, 16))
								.replace('{amount}', money(draft.total / 100));
						});

						return line;

					}));

				});

				block.firstParent('form')?.qsa('[type="submit"]', button => button.disabled = (unfinished.length > 0));

			})
			.catch(() => null);

	}

	/** Les ventes en cours de `drafts` qui retiennent le poste, hors de celle dont la carte attend sur le TPE. */
	static getDraftsUnfinished(drafts) {
		return drafts.filter(draft => SellingMarketDeviceDraft.isUnfinished(draft) && SellingMarketDeviceDraft.isCharging(draft) === false);
	}

	/**
	 * Posé en onrender sur le bloc de la vente refusée, dans le panneau du poste, et rejoué sur la page Postes de caisse
	 * pour le poste de cet appareil (showOwn()) : une vente refusée retient le poste sur l'appareil, qui ne propose
	 * plus de le fermer. Le bloc dit combien de ventes le retiennent et mène à chacune, nommée par son heure et son
	 * montant. Il demande de mettre de côté celles que le vendeur peut encore mettre de côté et, dès que le serveur en a refusé une aussi à la mise de côté, il dit que le poste se ferme depuis les
	 * Réglages de la caisse. Les deux phrases s'ajoutent quand les deux sortes se côtoient, et les liens suivent leur ordre : les
	 * ventes à mettre de côté d'abord, puis celles à refaire. Une fermeture refusée par le serveur se
	 * montre jusqu'à la suivante, avec la consigne du serveur quand le refus vient du droit, puisqu'encaisser et
	 * refermer ne sont plus ouverts au vendeur. Sinon, l'appareil écrit ce que lui seul connait dans les lignes
	 * `data-market-device-poste` que le serveur a laissées vides : l'heure d'ouverture et les ventes reçues, que le
	 * gabarit hors ligne rend sans le poste, les ventes à envoyer, et, hors ligne, l'absence du réseau, datée de la
	 * plus ancienne vente qui attend, qui est partie sans réponse. Hors ligne, le bloc de la file dit ce qu'elle devient
	 * et « Fermer le poste » attend que tout soit parti ; en ligne, il dit combien de ventes partiront avant le rendu.
	 */
	static showPoste(node) {

		const context = this.getContext(node);

		if(
			context === null ||
			this.isSupported() === false
		) {
			return;
		}

		SellingMarketDeviceStore.read(context)
			.then(entry => Promise.all([
				(entry === null || entry.state === 'taking') ? Promise.resolve([]) : SellingMarketDeviceStore.getSales(entry.key),
				SellingMarketDeviceStore.getDrafts(context)
			]).then(([sales, drafts]) => {

				const panel = node.parentElement;
				const refusedSales = sales.filter(sale => sale.state === 'refused');
				const refused = refusedSales.length;
				const settable = refusedSales.filter(sale => sale.refusedKept !== true);
				const kept = refused - settable.length;
				const waiting = sales.filter(sale => SellingMarketDeviceQueue.isWaiting(sale));
				const offline = (SellingMarketDeviceSend.network === 'offline');

				const show = (name, text) => panel.qsa('[data-market-device-poste="'+ name +'"]', row => {

					row.classList.remove('hide');

					if(row.tagName === 'DD' && text !== null) {
						row.textContent = text;
					}

				});

				node.classList.toggle('hide', refused === 0);
				node.qsa('[data-market-device-refused-plural]', title => title.classList.toggle('hide', title.dataset.marketDeviceRefusedPlural !== (refused > 1 ? 'many' : 'one')));
				node.qsa('[data-market-device-refused-count]', count => count.textContent = String(refused));
				node.qsa('[data-market-device-refused-text]', text => text.classList.toggle('hide', text.dataset.marketDeviceRefusedText !== ((settable.length === 0) ? null : ((kept > 0) ? 'mixed-' : '') + (settable.length > 1 ? 'many' : 'one'))));
				node.qsa('[data-market-device-refused-kept]', text => text.classList.toggle('hide', kept === 0));

				node.qs('[data-market-device-refused-links]', links => {

					const template = node.qs('template[data-market-device-refused-link]');

					// Deux ventes de la même minute ne se distinguent que par leur montant, celui de leur ligne dans la liste
					links.replaceChildren(...[...settable, ...refusedSales.filter(sale => sale.refusedKept === true)].map(sale => {

						const line = template.content.firstElementChild.cloneNode(true);

						line.qs('[data-market-device-open]', link => {
							link.dataset.marketDeviceOpen = sale.sequence;
							link.textContent = ((sale.refusedKept === true) ? link.dataset.marketDeviceLabelKept : link.dataset.marketDeviceLabel)
								.replace('{time}', SellingMarketDeviceQueue.getCreatedAt(sale).substring(11, 16))
								.replace('{amount}', money(sale.sale.payments.reduce((sum, payment) => sum + payment.amount, 0) / 100));
						});

						return line;

					}));

				});

				// Le serveur montre l'envoi qu'il connait ; l'appareil, celui qui n'a pas encore de réponse et la vente qui l'attend
				const draftCharging = drafts.find(draft => SellingMarketDeviceDraft.isCharging(draft)) ?? null;
				const charging = (draftCharging !== null || this.armChargingSentDeadline(node, panel.qs('[data-market-device-charging-sent]')));

				panel.qs('[data-market-device-charging]', block => {

					block.classList.toggle('hide', charging === false);

					if(draftCharging === null) {
						return;
					}

					const time = draftCharging.createdAt.substring(11, 16);

					block.qs('[data-market-device-charging-text]', text => text.textContent = text.dataset.marketDeviceLabel.replace('{time}', time));
					block.qs('[data-market-device-charging-link]', line => {

						line.classList.remove('hide');
						line.qs('a', link => {
							link.dataset.marketDeviceOpenDraft = draftCharging.id;
							link.textContent = link.dataset.marketDeviceLabel
								.replace('{time}', time)
								.replace('{amount}', money(draftCharging.charge.amount / 100));
						});

					});

				});

				// Une vente envoyée que le prestataire du TPE retient : le vendeur l'apprend avant de fermer le poste, qui la fera passer à un
				// administrateur (SellingMarketDeviceSend.closeReturn())
				const chargeWaiting = SellingMarketDeviceQueue.getChargeWaiting(sales);

				panel.qs('[data-market-device-terminal]', block => {

					block.classList.toggle('hide', chargeWaiting === null);

					if(chargeWaiting === null) {
						return;
					}

					// La fermeture demandée ne se propose plus : le bloc dit quand elle aboutira
					block.qs('[data-market-device-terminal-text]', text => text.textContent = ((entry !== null && entry.state === 'returning') ? text.dataset.marketDeviceLabelReturning : text.dataset.marketDeviceLabel)
						.replace('{time}', SellingMarketDeviceQueue.getCreatedAt(chargeWaiting).substring(11, 16))
						.replace('{amount}', money(chargeWaiting.sale.payments.reduce((sum, payment) => sum + payment.amount, 0) / 100)));

				});

				panel.qs('[data-market-device-returnable]', returnable => returnable.classList.toggle('hide', refused > 0 || charging || this.getDraftsUnfinished(drafts).length > 0));
				panel.qs('[data-market-device-return-refused]', block => block.classList.toggle('hide', refused > 0 || entry === null || entry.returnRefused !== true));
				panel.qsa('[data-market-device-return-reason]', reason => reason.classList.toggle('hide', reason.dataset.marketDeviceReturnReason !== ((entry !== null && entry.returnDenied === true) ? 'denied' : 'retry')));

				if(entry !== null && entry.openedAt !== undefined) {
					panel.qs('dd[data-market-device-poste="opened"]', () => show('opened', entry.openedAt.substring(11, 16)));
				}

				if(entry !== null && entry.sequence !== undefined) {
					panel.qs('dd[data-market-device-poste="received"]', () => show('received', String(SellingMarketDeviceQueue.countReceived(entry.sequence, sales))));
				}

				// La page Postes de caisse redessine le poste à chaque rendu de la caisse (showOwn()) : la file qui se vide et le
				// réseau qui revient s'y effacent
				panel.qs('dd[data-market-device-poste="waiting"]', row => row.innerHTML = (waiting.length > 0) ? '<b>'+ waiting.length +'</b>' : row.dataset.marketDeviceNone);

				if(offline) {
					show('network', (waiting.length > 0) ? panel.qs('dd[data-market-device-poste="network"]').dataset.since.replace('{value}', waiting[0].sale.soldAt.substring(11, 16)) : null);
				} else {
					panel.qsa('[data-market-device-poste="network"]', row => row.classList.add('hide'));
				}

				panel.qs('[data-market-device-offline]', block => {

					block.classList.toggle('hide', offline === false || waiting.length === 0);
					block.qsa('[data-market-device-plural]', line => line.classList.toggle('hide', line.dataset.marketDevicePlural !== (waiting.length > 1 ? 'many' : 'one')));
					block.qsa('[data-market-device-count]', count => count.textContent = String(waiting.length));

				});

				panel.qs('[data-market-device-close]', button => {

					if(offline) {
						button.textContent = button.dataset.marketDeviceOfflineLabel;
					} else if(waiting.length > 0) {
						button.textContent = button.dataset.marketDeviceClose.replace('{value}', waiting.length);
					}

				});

			}))
			.catch(() => null);

	}

	/**
	 * Pose sur le bloc de l'envoi que le serveur a montré l'échéance de son compte à rebours, rendu en secondes, et
	 * arme le redessin du panneau à cette échéance, puis dit si l'envoi attend encore. Une réponse perdue laisse
	 * l'appareil sans vente qui attende : seul ce compte à rebours rend « Fermer le poste » sans recharger la page.
	 * L'échéance se compte depuis la première lecture, sur l'horloge de l'appareil, qui peut ne pas être à l'heure du
	 * serveur, et ne se pose qu'une fois par bloc, comme le redessin.
	 */
	static armChargingSentDeadline(node, sent) {

		if(sent === null) {
			return false;
		}

		if(sent.dataset.marketDeviceChargingUntil === undefined) {

			const remaining = parseInt(sent.dataset.marketDeviceChargingSent, 10) * 1000;

			sent.dataset.marketDeviceChargingUntil = String(Date.now() + remaining);
			setTimeout(() => this.showPoste(node), remaining);

		}

		return Date.now() < parseInt(sent.dataset.marketDeviceChargingUntil, 10);

	}

	static take(button) {

		const context = this.getContext(button);

		if(context === null) {
			return;
		}

		// Le panneau montre déjà au navigateur incapable qu'il ne peut pas servir de caisse (showUnsupported())
		if(this.isSupported() === false) {
			return;
		}

		this.lock(context, () => SellingMarketDeviceStore.read(context).then(entry => this.isEnded(entry).then(ended => {

			if(entry === null || ended) {

				const bytes = crypto.getRandomValues(new Uint8Array(32));

				entry = {
					...context,
					key: this.getUuid(crypto),
					secret: SellingMarketDeviceSeal.toHex(bytes),
					state: 'taking'
				};

				bytes.fill(0);

				return SellingMarketDeviceStore.write(entry).then(() => this.sendTake(entry, button));

			}

			if(entry.state === 'taking') {
				return this.sendTake(entry, button);
			}

			return (entry.state === 'ended') ? 'ended' : 'open';

		})))
			// Sur l'accueil, qui monte l'écran, le panneau se quitte sans attendre sa garde, qui télécharge la coquille et
			// continue derrière (getScreenState()). Une autre page ne monte pas l'écran et n'en fait que juger la garde : un
			// écran déjà gardé y laisse quitter le panneau, sinon il mène à l'accueil, qui le garde
			.then(result => this.render(context).then(rendered => (result === 'open' && SellingMarketDeviceShell.mounted === false) ? rendered.saved : true).then(saved => {

				if(result === 'open') {
					Lime.Alert.hideStaticErrors();
					this.refreshCancel(context);
				}

				// Sans réseau, la caisse ne se charge pas : le dire sur place, et non par le bandeau d'un geste qui attend
				if(result === 'offline') {
					this.showTakeNetwork(button);
				}

				if(result === 'open') {

					if(saved) {
						this.leavePanel(button);
					} else {
						this.leaveToHome(button);
					}

				}

			}));

	}

	/**
	 * Un identifiant de version 4 pour la clé du service, que `crypto.randomUUID()` tire sur les navigateurs qui le
	 * connaissent, et que les autres (Chrome avant la 92) tirent de `crypto.getRandomValues()`, au même format : la
	 * version 4 dans le septième octet, la variante 10 dans les deux bits de poids fort du neuvième.
	 */
	static getUuid(crypto) {

		if(crypto.randomUUID !== undefined) {
			return crypto.randomUUID();
		}

		const bytes = crypto.getRandomValues(new Uint8Array(16));

		bytes[6] = (bytes[6] & 0x0f) | 0x40;
		bytes[8] = (bytes[8] & 0x3f) | 0x80;

		const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');

		return hex.slice(0, 8) +'-'+ hex.slice(8, 12) +'-'+ hex.slice(12, 16) +'-'+ hex.slice(16, 20) +'-'+ hex.slice(20);

	}

	/**
	 * La prise sans réseau, dite par le message que la marque ou le panneau a rendu. Le retour du réseau ne le retire
	 * pas, comme il retire celui d'un geste qui attend (showNetwork()) : la caisse n'est toujours pas chargée, jusqu'à
	 * la prise qui réussit.
	 */
	static showTakeNetwork(node) {

		const source = this.getMark() ?? node.firstParent('.panel[data-market]');

		if(source !== null) {
			Lime.Alert.showStaticError(source.dataset.marketDeviceTakeNetwork);
		}

	}

	/**
	 * Un poste terminé laisse prendre le suivant une fois sa file et les actes de ses ventes partis : sa vente refusée
	 * reste sous la clé de son service, et le poste suivant en tire une neuve. L'entrée neuve remplace celle-ci, et
	 * plus rien n'enverrait un acte resté sous l'ancienne clé, alors que le client tient son ticket.
	 */
	static isEnded(entry) {

		if(entry === null || entry.state !== 'ended') {
			return Promise.resolve(false);
		}

		return SellingMarketDeviceStore.getSales(entry.key).then(sales => (
			SellingMarketDeviceQueue.countWaiting(sales) === 0 &&
			sales.some(sale => SellingMarketDeviceQueue.isActWaiting(sale)) === false
		));

	}

	/**
	 * Un poste ouvert ou rendu change ce que l'écran de la caisse dit de l'annulation et le nombre de postes de
	 * l'onglet Postes, que le serveur rend : la réponse de la prise et du rendu reste celle que l'appareil lit.
	 */
	static refreshCancel(context) {

		if(
			document.getElementById('market-device-cancel') === null &&
			document.getElementById('market-menu-devices-'+ context.market) === null
		) {
			return;
		}

		SellingMarketDeviceSend.query()
			.method('get')
			.url('/selling/marketDevice:marketCancel?market='+ context.market)
			.fetch()
			.catch(() => null);

	}

	/**
	 * Le geste fait, le panneau se ferme sur l'écran qui l'a ouvert. Ouvert seul, à son adresse ou rechargé, il n'a
	 * derrière lui qu'un historique sans la caisse : il mène à l'écran de la caisse de son marché.
	 */
	/** Le panneau quitté pour l'accueil de la caisse, la seule page qui monte son écran et le garde (SellingMarketDeviceShell.save()). */
	static leaveToHome(node) {

		const panel = node.firstParent('.panel');

		if(panel === null) {
			return;
		}

		this.navigate(panel.dataset.marketUrl, node);

	}

	static leavePanel(node) {

		const panel = node.firstParent('.panel');

		if(panel === null) {
			return;
		}

		if(panel.dataset.context === 'new') {
			this.navigate(panel.dataset.marketUrl, node);
		} else {
			Lime.Panel.closeLast();
		}

	}

	static sendTake(entry, node) {

		// Bornée au délai d'envoi (SellingMarketDeviceSend.getBounded()), la requête ne rend plus une réponse venue après :
		// le verrou du poste est rendu, et un autre geste a pu écrire dans l'entrée une séquence plus récente, que la
		// sienne ferait reculer
		const query = SellingMarketDeviceSend.query(node);

		return query
			.url('/selling/marketDevice:doTake')
			.body({
				market: entry.market,
				key: entry.key,
				secret: entry.secret
			})
			.fetch()
			.then(json => {

				if(json.service === undefined) {
					return SellingMarketDeviceStore.erase(entry).then(() => 'refused');
				}

				return this.confirm(entry, json.service).then(() => 'open');

			}, () => {

				const failure = SellingMarketDeviceQueue.getFailure(query.status);

				if(failure === 'refused') {
					return SellingMarketDeviceStore.erase(entry).then(() => 'refused');
				}

				if(failure === 'unanswered') {
					SellingMarketDeviceSend.setNetwork(false);
				}

				return 'offline';

			});

	}

	static confirm(entry, service) {

		return SellingMarketDeviceSeal.importKey(entry.secret)
			.then(cryptoKey => SellingMarketDeviceStore.write({
				structure: entry.structure,
				market: entry.market,
				user: entry.user,
				key: entry.key,
				id: service.id,
				sequence: service.sequence,
				chainHash: service.chainHash,
				cryptoKey: cryptoKey,
				// Le panneau ouvert hors ligne n'a que l'appareil pour dire depuis quand il tient le poste
				openedAt: SellingMarketDeviceQueue.getSoldAt(new Date()),
				state: 'open'
			}))
			// La file vit dans ce navigateur : le stockage protégé se demande sans rien montrer au vendeur, qui n'a aucun
			// geste pour répondre à un refus (décision du 18/10)
			.then(() => (navigator.storage !== undefined && navigator.storage.persist !== undefined) ? navigator.storage.persist().catch(() => null) : null);

	}

	/**
	 * Le service lu sur le serveur, ou null sans réponse. Un refus, une session perdue par exemple, ne dit rien du
	 * service : il vaut une absence de réponse, et l'entrée reste telle quelle. La session perdue se retient
	 * (SellingMarketDeviceSend.disconnected).
	 */
	static readService(entry) {

		// Bornée au délai d'envoi, la requête ne rend plus une réponse venue après : un échange servi depuis a pu dire la
		// caisse clôturée (setSelling()) ou la session perdue, que sa lecture périmée effacerait
		const query = SellingMarketDeviceSend.query();

		return query
			.method('get')
			.url('/selling/marketDevice:service?market='+ entry.market +'&key='+ entry.key)
			.fetch()
			.then(json => {
				SellingMarketDeviceSend.setNetwork(true);
				SellingMarketDeviceSend.disconnected = (json.disconnected === true);
				SellingMarketDeviceSend.denied = (json.denied === true);
				SellingMarketDeviceSend.setSelling(entry.market, json.selling);
				return (json.service === undefined) ? null : json;
			}, () => {
				SellingMarketDeviceSend.setNetwork(SellingMarketDeviceQueue.getFailure(query.status) !== 'unanswered');
				return null;
			});

	}

	/**
	 * La lecture du poste que font « Nouvelle vente » et le choix d'un règlement : la saisie d'une vente ne demande
	 * rien au serveur, et la marque dirait le poste en ligne jusqu'au paiement sur un réseau coupé entre-temps. Elle
	 * ne retient pas le geste, et la caisse ne se redessine que sur un réseau, une session ou un rôle de vente qui ont
	 * changé (lots R5 et R13b).
	 */
	static probe(context) {

		const network = SellingMarketDeviceSend.network;
		const disconnected = SellingMarketDeviceSend.disconnected;
		const denied = SellingMarketDeviceSend.denied;

		return SellingMarketDeviceStore.read(context)
			.then(entry => (entry === null || entry.state !== 'open') ? null : this.readService(entry))
			.then(() => (this.leaveSelling(context) || (SellingMarketDeviceSend.network === network && SellingMarketDeviceSend.disconnected === disconnected && SellingMarketDeviceSend.denied === denied)) ? null : this.render(context))
			.catch(() => null);

	}

	static isClosePanelOpen() {
		return (document.querySelector('form[data-ajax-form="/selling/market:doClose"]') !== null);
	}

	/**
	 * La page rendue sur un marché en vente se relit quand le serveur dit qu'il ne vend plus pour l'appareil, clôturé
	 * depuis un autre appareil par exemple : la caisse passe à ce que le serveur rend, sans « Nouvelle vente ». Les
	 * ventes payées restent dans la file de l'appareil, qui les envoie depuis la page relue. Hors ligne, rien ne se relit
	 * (navigate()) : le prochain échange réussi s'en charge. Une fois par marché : une page qui se dirait encore en vente
	 * ne se relit pas en boucle. Rend vrai quand la page se relit.
	 */
	static leaveSelling(context) {

		const source = this.getMark();

		if(
			SellingMarketDeviceSend.closedMarkets.has(context.market) === false ||
			SellingMarketDeviceSend.network === 'offline' ||
			source === null ||
			source.dataset.selling === undefined ||
			this.sellingLeft === context.market
		) {
			return false;
		}

		this.sellingLeft = context.market;

		// La clôture perdue a eu lieu : le second appui n'a plus rien à rejouer
		this.closeLost = false;

		// Le panneau de clôture ne se relit pas sur une caisse clôturée, que son adresse refuse : la caisse se relit
		// dessous, et dit qu'elle est clôturée, la clôture dont la réponse s'est perdue comprise
		this.navigate(this.isClosePanelOpen() ? source.dataset.marketUrl : location.href);

		return true;

	}

	/**
	 * « Fermer le poste », depuis son panneau ou depuis sa ligne dans les Réglages. Hors ligne, la fermeture demandée
	 * suffit à répondre au geste : la marque la montre et le panneau se ferme dès qu'elle est écrite, sans attendre
	 * que chaque vente de la file ait échoué à partir.
	 */
	static close(node) {

		const context = this.getContext(node);

		if(
			context === null ||
			this.isSupported() === false
		) {
			return;
		}

		let left = false;

		const leave = () => {

			if(left === false) {
				left = true;
				this.leavePanel(node);
			}

		};

		const requested = (SellingMarketDeviceSend.network === 'offline') ? () => this.render(context).catch(() => null).then(leave) : () => null;

		this.lock(context, () => this.returnService(context, node, requested))
			.catch(() => 'offline')
			.then(result => this.render(context).catch(() => null).then(() => {

				if(this.showReturnRefused(context, node, result)) {

					// Le panneau resté ouvert dit le refus, comme la marque
					if(['refused', 'charging', 'drafts'].includes(result)) {
						node.firstParent('.panel')?.qs('[data-market-device-refused]', block => this.showPoste(block));
					}

					return;

				}

				if(result === 'returned') {
					this.refreshCancel(context);
				}

				leave();

				// Le poste fermé change la liste des Réglages, que le serveur rend : sans réseau, le serveur n'a rien appris
				if(
					document.getElementById('market-devices') !== null &&
					SellingMarketDeviceSend.network !== 'offline'
				) {
					this.navigate(location.href);
				}

			}));

	}

	/**
	 * « Fermer le poste » sur la ligne de cet appareil dans les Réglages. L'appareil rend son poste lui-même, sauf quand
	 * seules des ventes gardées le retiennent, une fois partie la file qui les suit : ce rendu ne passerait jamais, et le
	 * serveur ferme le poste comme depuis un autre appareil. L'avertissement de cet autre appareil ne s'affiche pas,
	 * puisqu'aucune vente n'attend plus d'être envoyée. Les ventes gardées restent sur l'appareil, comme celles d'un
	 * poste précédent, et la lecture du poste qui suit lui apprend qu'il est fermé.
	 *
	 * La séquence déclarée est celle que le serveur tient au moment du geste, relue sous le verrou : celle de la ligne
	 * date du rendu des Réglages, et toute vente reçue depuis l'a dépassée, ce que le serveur refuse comme une vente
	 * qui resterait à envoyer. Sans cette lecture, l'appareil rend son poste lui-même. Un poste que le serveur a déjà
	 * fermé ailleurs ne se rend plus : l'appareil le relit, comme à une reprise, et l'oublie.
	 */
	static closeFromSettings(link) {

		const context = this.getContext(link);

		if(context === null) {
			return Promise.resolve();
		}

		// Le poste que le serveur ferme efface ses ventes en cours, comme celui que l'appareil rend (SellingMarketDeviceSend.returnService())
		return this.lock(context, () => SellingMarketDeviceStore.getDrafts(context)
			.then(drafts => (this.getDraftsUnfinished(drafts).length > 0) ? 'drafts' : SellingMarketDeviceSend.flushUntilKeptOnly(context)
				.then(keptOnly => keptOnly ? SellingMarketDeviceStore.read(context).then(entry => this.readService(entry)) : null)))
			.catch(() => null)
			.then(answer => {

				if(answer === 'drafts') {
					this.showReturnRefused(context, link, answer);
					return null;
				}

				if(answer === null) {
					this.close(link);
					return null;
				}

				if(
					answer.service === null ||
					answer.service.status !== 'open'
				) {
					return this.lock(context, () => this.synchronize(context))
						.then(() => this.render(context))
						.catch(() => null);
				}

				return new this.Query(link)
					.url('/selling/marketDevice:doDeclareReturned')
					.body({
						id: link.getAttribute('post-id'),
						sequence: answer.service.sequence,
						origin: link.getAttribute('post-origin')
					})
					.fetch()
					.then(() => this.lock(context, () => this.synchronize(context)))
					.then(() => this.render(context))
					.catch(() => null);

			});

	}

	/**
	 * Le rendu que le poste ne peut pas faire depuis cet appareil s'affiche, sur un texte que la page a rendu : une
	 * vente refusée l'empêche, que le vendeur peut mettre de côté ou non, ou le sceau ne se pose pas. Un refus du
	 * serveur s'affiche déjà par la chaîne d'erreur. Rend vrai quand le geste s'arrête là.
	 */
	static showReturnRefused(context, node, result) {

		const source = this.getMark() ?? node.firstParent('.panel[data-market]');

		if(['blocked', 'kept', 'drafts', 'sealFailed'].includes(result)) {

			if(source !== null) {
				Lime.Alert.showStaticError({
					blocked: source.dataset.marketDeviceBlocked,
					kept: source.dataset.marketDeviceKept,
					drafts: source.dataset.marketDeviceDraftsRefused,
					sealFailed: source.dataset.marketDeviceSeal
				}[result]);
			}

			// Une vente en cours a pu naître dans un autre onglet depuis que le panneau les a listées
			if(result === 'drafts') {
				document.qsa('[data-market-device-drafts]', block => this.showDrafts(block));
			}

			return true;

		}

		// Le panneau dit déjà qu'une carte attend sur le TPE, et ne propose plus de fermer le poste
		return ['refused', 'charging'].includes(result);

	}

	/**
	 * La vente en cours `id` payée, telle que l'écran la montre à la révision `revision` : elle prend le numéro qui
	 * suit le dernier tiré par cet appareil, son maillon et son sceau, puis entre dans la file. Une vente que le
	 * serveur refuserait (SellingMarketDeviceDraft.accept()) ne prend pas de numéro. Le numéro se tire sous son verrou,
	 * sans réseau ; le sceau se calcule hors de toute transaction, et l'écriture le jette si la vente en cours ou le
	 * poste ont changé depuis sa lecture. Seul le poste changé fait recommencer : une vente en cours changée ne se
	 * scelle pas sur ce que l'écran n'a pas montré.
	 *
	 * Rend `queued`, `closed` quand le poste ne vend plus, `missing`, `changed` quand la vente n'est plus celle que
	 * montre l'écran, ou `{refused}` avec la clé du refus.
	 *
	 * La raison de l'appareil (getPayRefusal()) se juge au geste qui paie, jamais ici : la vente arrive au terme du
	 * délai pour annuler (SellingMarketDeviceSale.settlePay()), quand le client a payé. Une clôture apprise ou une
	 * coupure survenue entre-temps la rendraient au vendeur comme une vente en cours, que plus rien ne paierait sur une
	 * caisse clôturée. Scellée, elle part au retour du réseau, et le serveur met de côté celle qui arrive après la
	 * clôture (MarketDeviceSetAside, AFTER_CLOSE).
	 *
	 * Avec `card`, la vente est payée par la carte que le TPE a acceptée : son règlement par carte porte l'id de
	 * l'envoi (SellingMarketDeviceDraft.payCharge()), et la file garde le nom du TPE de chaque carte payée, hors du
	 * sceau. Une vente dont la carte est déjà payée (`paid`) la porte de même, quel que soit le geste qui la paie.
	 *
	 * Avec `canceled`, la vente se scelle annulée (SellingMarketDeviceDraft.getCancel()) : elle prend son numéro et part
	 * comme une autre, avec ses règlements, sans carte.
	 */
	static pay(context, id, revision, screen, card = false, canceled = false) {

		const read = () => SellingMarketDeviceStore.read(context).then(entry => {

			if(entry === null || entry.state !== 'open') {
				return {result: 'closed'};
			}

			return SellingMarketDeviceStore.readDraft(context, id).then(draftRead => {

				if(draftRead === null) {
					return {result: 'missing'};
				}

				if(draftRead.revision !== revision) {
					return {result: 'changed'};
				}

				const draftCopied = SellingMarketDeviceDraft.copy(draftRead);

				return this.readCreditNote(entry, draftCopied, canceled).then(creditNote => {

					if(creditNote === false) {
						return {result: {refused: 'MarketDevice::payCorrectionRefused'}};
					}

					const charged = (canceled === false && (card || draftCopied.charge?.state === 'paid'));
					const paid = charged ? SellingMarketDeviceDraft.payCharge(draftCopied, screen) : {draft: draftCopied};

					if(paid.refused !== undefined) {
						return {result: paid};
					}

					const draft = paid.draft;
					const prepared = canceled ? SellingMarketDeviceDraft.prepareCancel(draft, screen) : SellingMarketDeviceDraft.prepare(draft, screen);

					if(prepared.refused !== undefined) {
						return {result: prepared};
					}

					const content = {
						market: context.market,
						key: entry.key,
						soldAt: SellingMarketDeviceQueue.getSoldAt(new Date()),
						// Hors de la forme scellée (SellingMarketDeviceSeal.getCanonical()) : elle nomme la vente, le serveur la borne
						createdAt: draft.createdAt,
						discountPercent: draft.discountPercent,
						discountValue: draft.discountValue,
						round: draft.round,
						...((draft.customer === null) ? {} : {customer: draft.customer}),
						...(canceled ? {canceled: true} : {}),
						...((creditNote === null) ? {} : {creditNote: creditNote}),
						items: prepared.items,
						payments: prepared.payments
					};

					const refused = SellingMarketDeviceDraft.accept(content, screen, prepared.total);

					return (refused === null) ? {
						entry: entry,
						content: content,
						customerName: draft.customerName,
						customerEmail: (draft.customerEmail === true),
						readerNames: SellingMarketDeviceDraft.getReaderNames(draftCopied, screen, charged)
					} : {result: {refused: refused}};

				});

			});

		});

		const attempt = remaining => read().then(({result, entry, content, customerName, customerEmail, readerNames}) => {

			if(result !== undefined) {
				return result;
			}

			const sequence = entry.sequence + 1;

			return SellingMarketDeviceSeal.chain(entry.chainHash, sequence).then(chainHash => {

				const sealed = {
					...content,
					sequence: sequence,
					chainHash: chainHash
				};

				return SellingMarketDeviceSeal.seal(entry.cryptoKey, sealed).then(seal => {

					const sale = SellingMarketDeviceQueue.create(context, entry.key, {
						key: sealed.key,
						marketSequence: sealed.sequence,
						marketChainHash: sealed.chainHash,
						marketSeal: seal,
						soldAt: sealed.soldAt,
						createdAt: sealed.createdAt,
						discountPercent: sealed.discountPercent,
						discountValue: sealed.discountValue,
						round: sealed.round,
						...((sealed.customer === undefined) ? {} : {customer: sealed.customer}),
						...((sealed.canceled === undefined) ? {} : {canceled: sealed.canceled}),
						...((sealed.creditNote === undefined) ? {} : {creditNote: sealed.creditNote}),
						items: sealed.items,
						payments: sealed.payments,
						draft: id
					}, customerName, readerNames, customerEmail);

					return SellingMarketDeviceStore.draw(context, {key: entry.key, sequence: entry.sequence, draft: id, revision: revision}, sale)
						.then(written => written ? 'queued' : ((remaining > 0) ? attempt(remaining - 1) : 'closed'));

				});

			});

		});

		// Le refus de la vente se juge avant le verrou du numéro, qui n'attend alors personne, puis de nouveau sous
		// lui sur ce qui sera scellé. La file s'envoie une fois le verrou relâché : l'attendre sous lui y mettrait le
		// réseau
		return read()
			.then(({result}) => (result !== undefined) ? result : SellingMarketDeviceSend.lockNumber(context, () => attempt(3)))
			.then(result => {

				if(result === 'queued') {
					SellingMarketDeviceStore.read(context)
						.then(entry => (entry === null) ? null : this.send(context, entry.key))
						.catch(() => null);
				}

				return result;

			});

	}

	/**
	 * L'avoir que la vente en cours `draft` scelle quand elle est payée : null pour une vente qui ne suit aucun avoir de
	 * ce service, ou qui s'annule, `false` quand le serveur a déjà mis cet avoir de côté sans reprise ou l'a refusé, la
	 * vente ne devant alors pas encaisser le client. Un avoir encore en file part avant elle, et le serveur la juge à
	 * son tour (MarketLib::hasMarketDeviceCreditNote()). Un avoir d'un service précédent ne se désigne plus : son
	 * numéro n'est pas celui du poste qui recevra la vente.
	 */
	static readCreditNote(entry, draft, canceled) {

		if(canceled || (draft.creditNote ?? null) === null || draft.creditNote.key !== entry.key) {
			return Promise.resolve(null);
		}

		return SellingMarketDeviceStore.readSale(draft.creditNote.key, draft.creditNote.sequence).then(sale => {

			if(SellingMarketDeviceQueue.isCreditNoteRefused(sale)) {
				return false;
			}

			return {sequence: draft.creditNote.sequence, seal: draft.creditNote.seal};

		});

	}

	/**
	 * La vente `origin` annulée par un avoir scellé, sans le serveur, et, avec `recreate`, remplacée par une vente en cours
	 * de mêmes lignes : c'est la correction, l'annulation seule n'en ouvre pas. L'avoir part dans la suite du poste comme
	 * une vente, et le serveur le juge à sa réception. Rend `{key, sent}`, avec `draft`, l'id de la vente en cours, après
	 * une correction, ou `{refused}` avec la clé du refus. La file s'envoie une fois le verrou relâché, comme à pay(), et
	 * `sent` se résout quand l'envoi a fini, parti ou non.
	 */
	static correct(context, origin, screen, recreate) {

		const refusal = this.getPayRefusal();

		if(refusal !== null) {
			return Promise.resolve({refused: this.PAY_REFUSALS[refusal]});
		}

		const refused = {refused: recreate ? 'MarketDevice::correctRefused' : 'MarketDevice::reverseRefused'};

		if(SellingMarketDeviceDraft.acceptCorrect(origin, screen) === false) {
			return Promise.resolve(refused);
		}

		const attempt = remaining => SellingMarketDeviceStore.read(context).then(entry => {

			if(entry === null || entry.state !== 'open') {
				return refused;
			}

			const now = SellingMarketDeviceQueue.getSoldAt(new Date());
			const filled = recreate ? SellingMarketDeviceDraft.fillCorrected(SellingMarketDeviceDraft.create(context, Date.now(), now), origin, screen) : {draft: null};

			if(filled.refused !== undefined) {
				return filled;
			}

			const sequence = entry.sequence + 1;

			return SellingMarketDeviceSeal.chain(entry.chainHash, sequence).then(chainHash => {

				const sealed = {
					market: context.market,
					key: entry.key,
					sequence: sequence,
					chainHash: chainHash,
					soldAt: now,
					createdAt: now,
					...SellingMarketDeviceDraft.getCorrection(origin)
				};

				return SellingMarketDeviceSeal.seal(entry.cryptoKey, sealed).then(seal => {

					const sale = SellingMarketDeviceQueue.create(context, entry.key, {
						key: sealed.key,
						marketSequence: sealed.sequence,
						marketChainHash: sealed.chainHash,
						marketSeal: seal,
						soldAt: sealed.soldAt,
						createdAt: sealed.createdAt,
						discountPercent: sealed.discountPercent,
						discountValue: sealed.discountValue,
						round: sealed.round,
						...((sealed.customer === undefined) ? {} : {customer: sealed.customer}),
						corrects: sealed.corrects,
						items: sealed.items,
						payments: sealed.payments
					}, origin.customerName);

					// La vente recréée scellera l'avoir, pour que le serveur ne la fasse entrer qu'avec lui
					const draft = recreate ? {...filled.draft, creditNote: {key: entry.key, sequence: sequence, seal: seal}} : null;

					return SellingMarketDeviceStore.correct(context, {key: entry.key, sequence: entry.sequence, origin: origin.seal}, sale, draft)
						.then(written => {

							if(written) {
								return {key: entry.key, ...(recreate ? {draft: draft.id} : {})};
							}

							return (remaining > 0) ? attempt(remaining - 1) : refused;

						});

				});

			});

		});

		return SellingMarketDeviceSend.lockNumber(context, () => attempt(3)).then(result => {

			if(result.refused !== undefined) {
				return result;
			}

			return {...result, sent: this.send(context, result.key).catch(() => null)};

		});

	}

	/**
	 * La vente en cours `id` mise en paiement différé, telle que l'écran la montre à la révision `revision` : elle part
	 * sur le moment vers doSendNotPaid, hors de la file, sans numéro, maillon ni sceau, et le poste n'avance pas. Une
	 * vente que le serveur refuserait (SellingMarketDeviceDraft.acceptNotPaid()) ne part pas. Elle part sous une clé
	 * d'envoi gardée avec elle, la même à chaque renvoi tant qu'elle ne change pas. Enregistrée, elle
	 * s'efface à la révision envoyée : changée entre-temps par un autre onglet, elle reste, plutôt que d'effacer ce
	 * qui n'est jamais parti.
	 *
	 * Rend `{result, response}`. `result` vaut `sent`, `refused`, `lost` quand ni réponse ni refus n'est arrivé dans
	 * le délai, `closed`, `missing`, `changed`, ou `{refused}` avec la clé du refus, `Sale::canNotSell` pour un 4xx
	 * qui n'est pas lisible. `response` est la promesse de l'issue, que l'écran attend encore après un délai passé :
	 * la réponse tardive dit seule si la vente est enregistrée.
	 */
	static notPaid(context, node, id, revision, screen) {

		return SellingMarketDeviceStore.read(context).then(entry => {

			if(entry === null || entry.state !== 'open') {
				return {result: 'closed'};
			}

			return SellingMarketDeviceStore.readDraft(context, id).then(draft => {

				if(draft === null) {
					return {result: 'missing'};
				}

				if(draft.revision !== revision) {
					return {result: 'changed'};
				}

				const content = SellingMarketDeviceDraft.getNotPaidContent(draft, screen, entry.key);

				if(content.refused !== undefined) {
					return {result: content};
				}

				const refused = SellingMarketDeviceDraft.acceptNotPaid(content, screen);

				if(refused !== null) {
					return {result: {refused: refused}};
				}

				// La clé d'envoi (`notPaidKey`, MarketDeviceNotPaidLib) : le serveur rend la vente du premier envoi à
				// celui qui renvoie le même contenu sous la même clé, au lieu d'en créer une seconde
				const drawn = SellingMarketDeviceSeal.toHex(crypto.getRandomValues(new Uint8Array(16)));

				return SellingMarketDeviceStore.keepNotPaidKey(context, id, revision, drawn).then(notPaidKey => {

					if(notPaidKey === null) {
						return {result: 'changed'};
					}

					const response = SellingMarketDeviceSend.sendNotPaid(context, node, {...content, notPaidKey: notPaidKey}).then(outcome => {

						const result = SellingMarketDeviceDraft.settleNotPaid(outcome);

						if(result === 'sent') {
							return SellingMarketDeviceStore.deleteDraft(context, id, revision).then(() => result);
						}

						// Une réponse lisible a déjà montré son refus par la chaîne d'erreur, un 4xx brut n'a rien montré
						if(result === 'refused' && outcome.json === undefined) {
							return {refused: 'Sale::canNotSell'};
						}

						return result;

					});

					const delay = new Promise(resolve => setTimeout(() => resolve('lost'), SellingMarketDeviceSend.timeout));

					return Promise.race([response, delay]).then(result => ({result: result, response: response}));

				});

			});

		});

	}

	/** La clôture depuis cet appareil rend d'abord son poste, puis repart. Un refus du rendu arrête la clôture. */
	static submitClose(event) {

		const form = event.target;

		if(
			this.closing ||
			(form instanceof HTMLFormElement) === false ||
			form.getAttribute('data-ajax-form') !== '/selling/market:doClose' ||
			(this.state !== 'open' && this.state !== 'returning')
		) {
			return;
		}

		const context = this.getContext();

		if(context === null) {
			return;
		}

		event.preventDefault();
		event.stopImmediatePropagation();

		const submitter = event.submitter;

		this.lock(context, () => this.returnService(context, form))
			.catch(() => 'offline')
			.then(result => this.render(context).catch(() => null).then(() => {

				// Un rendu resté sans réponse laisse la clôture en attente, et le dit : le serveur rend tel quel un rendu
				// rejoué, et un second appui clôture au retour du réseau
				if(result === 'offline') {
					this.showNetwork(form);
					return;
				}

				if(result !== 'returned') {
					this.showReturnRefused(context, form, result);
					return;
				}

				this.closing = true;
				form.requestSubmit(submitter);
				this.closing = false;

			}));

	}

	/** Les clics que la caisse reprend à son compte, avant les délégués du document. */
	static click(event) {

		if((event.target instanceof Element) === false) {
			return;
		}

		const context = this.getContext();

		if(context === null) {
			return;
		}

		// La ligne du poste de cet appareil le rend elle-même, sans l'avertissement fait pour un autre appareil
		const link = event.target.closest('[data-market-device-return]');

		if(link !== null) {

			if(
				this.id !== null &&
				parseInt(link.dataset.marketDeviceReturn) === this.id
			) {
				event.preventDefault();
				event.stopImmediatePropagation();
				this.closeFromSettings(link);
			}

			return;

		}

		if(this.clickMark(event)) {
			return;
		}

		if(SellingMarketDeviceSale.clickReplaceSale(event, context)) {
			return;
		}

		if(SellingMarketDeviceSale.clickCorrect(event, context)) {
			this.clearOffline();
			return;
		}

		// Les gestes nés dans la vente de l'appareil ou dans ses lignes de la liste sont les siens, et la vente qu'ils
		// ouvrent prend la place de la page qui attendait le réseau
		if(SellingMarketDeviceSale.click(event, context)) {
			this.clearOffline();
			return;
		}

		// « Nouvelle vente » ouvre une vente en cours sur l'appareil qui tient un poste, et sinon le panneau qui charge
		// la caisse, qui dit aussi au navigateur incapable qu'il ne peut pas en servir : sous drapeau, aucune vente ne
		// part plus en ligne
		const button = event.target.closest('[data-ajax="/selling/market:doCreateSale"]');

		if(button === null) {
			this.clickServer(event);
			return;
		}

		event.preventDefault();
		event.stopImmediatePropagation();

		this.ready.then(() => {

			if(this.state === 'open') {
				this.clearOffline();
				return SellingMarketDeviceSale.create(context);
			}

			return this.navigate('/selling/marketDevice:load?market='+ context.market, button);

		}).catch(() => null);

	}

	/**
	 * Les gestes vers le serveur, une fois pris ceux que la caisse joue sur l'appareil. Sans réseau, aucun ne part : il
	 * dit qu'il sera disponible au retour du réseau. Avec le réseau, il part comme sans la caisse, sur une requête qui
	 * conclut à la coupure quand elle reste sans réponse (getAnswerless()) : la classe se pose sur l'élément, que le
	 * cadriciel lit dans `data-ajax-class`, et la navigation d'un lien, que le cadriciel fait toujours sur
	 * Ajax.Navigation, part d'ici. La déconnexion reste à SellingMarketDeviceLogout, et ce qui s'ouvre dans un autre
	 * onglet ou sur un autre site, au navigateur.
	 */
	static clickServer(event) {

		const node = event.target.closest('a[href], [data-ajax], [data-get], [data-ajax-submit]');

		if(
			node === null ||
			node.matches('[data-ajax="/user/log:out"]') ||
			node.getAttribute('target') === '_blank' ||
			event.ctrlKey ||
			event.metaKey
		) {
			return;
		}

		const link = (node.matches('[data-ajax], [data-get], [data-ajax-submit]') === false);

		if(
			link &&
			Ajax.Navigation.isUrlValid(node.getAttribute('href')) === false
		) {
			return;
		}

		if(SellingMarketDeviceSend.network === 'offline') {
			this.stopClick(event, node);
			if(
				link === false ||
				this.openOffline(node.getAttribute('href')) === false
			) {
				this.showNetwork(node);
			}
			return;
		}

		if(link === false) {

			if(
				node.matches('[data-ajax], [data-get]') &&
				node.dataset.ajaxClass === undefined
			) {
				node.dataset.ajaxClass = node.matches('[data-ajax]') ? 'SellingMarketDevice.Query' : 'SellingMarketDevice.Navigation';
			}

			return;

		}

		// Le navigateur charge lui-même une page entière (`data-ajax-navigation`) et un téléchargement
		if(
			node.closest('[data-ajax-navigation]') !== null ||
			node.dataset.ajaxDownload !== undefined
		) {
			return;
		}

		this.stopClick(event, node);

		const enable = startWaiter(node);

		new this.Navigation(node)
			.url(node.getAttribute('href'))
			.fetch()
			.then(enable, enable);

	}

	/**
	 * Le clic que la caisse arrête n'atteint plus le document, où le menu qui porte le geste attend un clic pour se
	 * refermer : la caisse le referme elle-même. Le menu de la barre s'ouvre en plein écran sur un écran tactile, et
	 * resté ouvert, il voile le panneau que le lien ouvre.
	 */
	static stopClick(event, node) {

		event.preventDefault();
		event.stopImmediatePropagation();

		if(node.closest('.dropdown-list') !== null) {
			this.purgeDropdown();
		}

	}

	/**
	 * Hors ligne, un lien vers une page de cette caisse en peint l'absence dans le corps (paintOffline()), et
	 * « Clôturer » ouvre le panneau qui dit que la clôture attend le réseau. Rend faux pour tout autre lien, qui garde
	 * le bandeau du réseau.
	 */
	static openOffline(href) {

		const mark = this.getMark();

		// La caisse se quitte en navigation ajax, vers une page qui ne porte pas sa marque
		if(mark === null) {
			return false;
		}

		const url = new URL(href, location.href);

		if(url.pathname === this.CLOSE) {
			return this.showOfflineClose();
		}

		const page = SellingMarketDeviceShell.getOfflinePage(url.pathname);

		if(
			page === '' ||
			SellingMarketDeviceShell.getMarket(url.pathname) !== parseInt(mark.dataset.market)
		) {
			return false;
		}

		return this.paintOffline(page, url.pathname + url.search);

	}

	/**
	 * Le corps de la caisse dit que la page demandée attend le réseau, depuis le gabarit que porte la marque. Le contenu
	 * qu'il recouvre reste dessous, masqué, pour que « Revenir à la vente » retrouve la vente telle que le vendeur l'a
	 * laissée (leaveOffline()). Ce qu'il faut pour en revenir s'écrit sur le corps lui-même, que toute navigation
	 * remplace avec lui.
	 *
	 * `url` est l'adresse de la page demandée, posée par replaceState : l'historique ne s'allonge pas d'une page qui ne
	 * s'ouvre pas. La coquille n'en passe pas, l'adresse qu'elle a rouverte nommant déjà la page.
	 */
	static paintOffline(page, url = null) {

		const content = document.querySelector('.market-main-content');
		const template = this.getMark()?.qs('template[data-market-device-offline-page="'+ page +'"]') ?? null;

		if(
			content === null ||
			template === null
		) {
			return false;
		}

		if(content.dataset.marketDeviceOfflineBack === undefined) {

			// Seul l'écran de la vente se retrouve en démasquant le corps : sous une autre page, la vente se rouvre par
			// son adresse, que le service worker sert sans réseau
			const home = (
				url === null ||
				SellingMarketDeviceShell.getOfflinePage(location.pathname) === ''
			);

			content.dataset.marketDeviceOfflineBack = this.getMark().dataset.marketUrl;

			if(home === false) {
				content.dataset.marketDeviceOfflineReload = '';
			}

		}

		content.qs('.market-device-offline-page', node => node.remove());
		content.insertAdjacentHTML('afterbegin', '<div class="market-device-offline-page">'+ template.innerHTML +'</div>');

		if(url !== null) {
			history.replaceState(history.state, '', url);
		}

		return true;

	}

	/** « Revenir à la vente », qui remet aussi l'adresse de la vente : un rechargement rouvre la vente, pas la page vide. */
	static leaveOffline() {

		const content = document.querySelector('.market-main-content[data-market-device-offline-back]');

		if(content === null) {
			return;
		}

		if(content.dataset.marketDeviceOfflineReload !== undefined) {
			location.assign(content.dataset.marketDeviceOfflineBack);
			return;
		}

		this.clearOffline();

	}

	/** Le corps rendu à ce qu'il recouvrait, à l'adresse de la vente. */
	static clearOffline() {

		const content = document.querySelector('.market-main-content[data-market-device-offline-back]');

		if(content === null) {
			return;
		}

		history.replaceState(history.state, '', content.dataset.marketDeviceOfflineBack);

		content.qs('.market-device-offline-page', node => node.remove());
		delete content.dataset.marketDeviceOfflineBack;
		delete content.dataset.marketDeviceOfflineReload;

	}

	/** Le panneau de la clôture hors ligne, depuis le gabarit que porte la marque, comme le fait clickMark(). */
	static showOfflineClose() {

		const template = this.getMark().qs('template[data-market-device-offline-page="close"]');

		if(template === null) {
			return false;
		}

		this.renderPanel({
			id: 'panel-market-close',
			title: template.dataset.title.encode(),
			body: template.innerHTML
		});

		return true;

	}

	/** Les envois vers le serveur, sous la règle des gestes (clickServer()). */
	static submitServer(event) {

		const form = event.target;

		if(
			event.defaultPrevented ||
			(form instanceof HTMLFormElement) === false ||
			SellingMarketDeviceLogout.isLogout(form) ||
			(form.hasAttribute('data-ajax-form') === false && form.hasAttribute('action') === false)
		) {
			return;
		}

		// La clôture rejouée se rend telle quelle par le serveur, qui ne clôture pas deux fois (MarketLib::close())
		const closeReplayed = (
			this.closeLost &&
			form.getAttribute('data-ajax-form') === '/selling/market:doClose'
		);

		if(
			SellingMarketDeviceSend.network === 'offline' &&
			closeReplayed === false
		) {
			event.preventDefault();
			event.stopImmediatePropagation();
			this.showNetwork(form);
			return;
		}

		this.closeLost = false;

		if(
			form.hasAttribute('data-ajax-form') &&
			form.dataset.ajaxClass === undefined
		) {
			form.dataset.ajaxClass = 'SellingMarketDevice.Navigation';
		}

	}

	/** Une navigation que la caisse lance elle-même, sous la règle des gestes (clickServer()). */
	static navigate(url, node = null) {

		if(SellingMarketDeviceSend.network === 'offline') {
			this.showNetwork(node);
			return Promise.resolve();
		}

		return new this.Navigation()
			.url(url)
			.fetch()
			.catch(() => null);

	}

	/** Le rendu du poste depuis la caisse, qui efface le poste rendu en nommant les ventes en cours qu'il emporte. */
	static returnService(context, node = null, requested = () => null) {
		return SellingMarketDeviceSend.returnService(context, node, requested, (context, key) => this.erasePoste(context, key));
	}

	/**
	 * Le poste fermé s'efface de l'appareil (SellingMarketDeviceStore.erasePoste()), et les ventes en cours qui
	 * partent avec lui sont dites une fois, chacune à son heure et à son montant : elles n'ont jamais quitté
	 * l'appareil, et rien ne les retrouvera (décision du 23/10). Rend vrai si le poste est effacé.
	 */
	static erasePoste(context, key) {

		return SellingMarketDeviceStore.erasePoste(context, key).then(({erased, drafts}) => {

			const unfinished = drafts.filter(draft => SellingMarketDeviceDraft.isUnfinished(draft));
			const source = this.getMark();

			if(unfinished.length > 0 && source !== null) {

				const format = (label, draft) => label
					.replace('{time}', draft.createdAt.substring(11, 16))
					.replace('{amount}', money(draft.total / 100));

				Lime.Alert.showStaticError((unfinished.length === 1) ?
					format(source.dataset.marketDeviceErasedOne, unfinished[0]) :
					source.dataset.marketDeviceErasedMany.replace('{value}', String(unfinished.length)) +
						unfinished.map(draft => '<br/>' + format(source.dataset.marketDeviceErasedLine, draft)).join(''));

			}

			return erased;

		});

	}

	/** Le geste qui attend le retour du réseau le dit, sur le texte que la marque ou le panneau a rendu. */
	static showNetwork(node = null) {

		const source = this.getMark() ?? node?.firstParent('.panel[data-market]') ?? null;

		if(source !== null) {
			Lime.Alert.showStaticError(source.dataset.marketDeviceNetwork);
			this.networkShown = true;
		}

	}

	/**
	 * Les requêtes nées d'un geste vers le serveur, nommées par `data-ajax-class` : sans réponse de l'application, une
	 * page 502 ou celle d'un portail comprises, elles concluent à la coupure et disent que le geste sera disponible au
	 * retour du réseau, là où Ajax.Query montre en dev le bloc d'une réponse illisible (Dev.showError()). Un refus et
	 * une erreur du serveur se rendent comme sans la caisse. Elles se font au premier geste et non au chargement de
	 * ce fichier, que les tests sous node chargent sans le cadriciel.
	 */
	static get Query() {
		return this.getAnswerless(Ajax.Query);
	}

	static get Navigation() {
		return this.getAnswerless(Ajax.Navigation);
	}

	/**
	 * Le rechargement de page `redirects` qu'une action enregistrée à `url` demande se prend-il sur place : une des
	 * actions de RELOADS_ABSORBED, répondant par le seul rechargement de la page entière (`ReloadAction`), alors que
	 * l'écran de la caisse montre une vente. Sous une vente reçue ouverte à côté de l'écran, le rechargement de la page
	 * entière ou de la vente reçue en haut des couches se prend sur place : il redemanderait l'écran ou la page de la
	 * vente entière (SellingMarketDeviceSale.reloadReceived()). Un panneau ouvert au-dessus d'elle se recharge seul,
	 * comme sans elle. Ailleurs, la page se recharge comme sans la caisse.
	 */
	static acceptAbsorbReload(url, redirects) {

		if(
			redirects.length !== 1 ||
			SellingMarketDeviceSale.getScreen() === null
		) {
			return false;
		}

		const [mode, , layer] = redirects[0];

		if(mode !== 'ajaxReload') {
			return false;
		}

		if(SellingMarketDeviceSale.getReceived() !== null) {
			const layers = Lime.History.getElementsOfLayers();
			return (layer === false || layers[layers.length - 1] === SellingMarketDeviceSale.getReceived());
		}

		return (
			SellingMarketDeviceSale.view !== null &&
			layer === false &&
			this.RELOADS_ABSORBED.includes(new URL(url, location.href).pathname)
		);

	}

	/**
	 * Le rechargement pris sur place : les panneaux et les menus se ferment comme le ferait le rechargement
	 * (`Ajax.Instruction.renderRedirect()` du cadriciel), puis le client de la vente ouverte se relit, et la vente seule se redessine
	 * quand la lecture a changé son nom ou sa cagnotte (SellingMarketDeviceWallet.refresh()). Une fiche enregistrée fait
	 * aussi relire la colonne des ventes. L'écran n'est pas remonté. La promesse rendue se tient quand le client est relu. Sans réponse, la vente reste à relire et se relit à sa prochaine ouverture.
	 */
	static absorbReload(url) {

		if(SellingMarketDeviceSale.getReceived() !== null) {
			return SellingMarketDeviceSale.reloadReceived(this.getContext());
		}

		SellingMarketDeviceWallet.setStale(SellingMarketDeviceSale.view);

		// Un panneau qui recharge la page à sa fermeture (`close: 'reload'`) la redemanderait en quittant l'historique
		qsa('.panel', panel => delete panel.dataset.close);

		this.purgeDropdown();
		Lime.Panel.purge();

		return Lime.History.purgeLayers().then(() => {

			// Le nom d'une fiche se lit aussi sur les ventes que le serveur rend dans la colonne, reçues ou partagées
			if(new URL(url, location.href).pathname === '/selling/customer:doUpdate') {
				SellingMarketDeviceSale.refreshList(this.getContext());
			}

			// La suite attend la relecture : le message de l'action arrive sur un solde déjà à jour
			return SellingMarketDeviceWallet.refreshShown();

		});

	}

	/**
	 * Un panneau du bureau qui s'ouvre sur l'écran de la caisse pour une des actions de RELOADS_ABSORBED ne recharge
	 * plus la page à sa fermeture : fermé sans enregistrer, il n'a rien écrit, et la vente se relit de toute façon à
	 * sa fermeture (SellingMarketDeviceWallet.refreshShown()).
	 */
	static absorbPanelReload(panel) {

		if(panel.dataset.close !== 'reload') {
			return;
		}

		// Sous une vente reçue, la page rechargée remonterait l'écran : la vente se relit sur place à la fermeture
		if(SellingMarketDeviceSale.getReceived() !== null) {
			delete panel.dataset.close;
			panel.dataset.marketDeviceRefresh = '';
			return;
		}

		if(
			SellingMarketDeviceSale.getScreen() === null ||
			SellingMarketDeviceSale.view === null
		) {
			return;
		}

		const absorbed = Array.from(panel.querySelectorAll('form[data-ajax-form]'))
			.some(form => this.RELOADS_ABSORBED.includes(new URL(form.dataset.ajaxForm, location.href).pathname));

		if(absorbed) {
			delete panel.dataset.close;
		}

	}

	/** Le panneau fermé qui aurait rechargé la page sous une vente reçue (absorbPanelReload()) la relit à la place. */
	static refreshPanelClosed(panel) {

		if(panel.dataset.marketDeviceRefresh !== undefined && SellingMarketDeviceSale.getReceived() !== null) {
			SellingMarketDeviceSale.refreshReceived(this.getContext());
		}

	}

	/**
	 * Un panneau que la caisse rend sur l'appareil, inscrit comme une couche de l'historique : le retour arrière du
	 * navigateur le ferme et laisse la caisse sur la vente ouverte, au lieu de quitter l'écran. Le cadriciel n'inscrit
	 * que les panneaux arrivés par navigation (`Lime.Panel.layer()`).
	 */
	static renderPanel(data) {

		const panel = Lime.Panel.render(data);

		if(Lime.History.getElementsOfLayers().includes(panel) || panel.dataset.context === 'layer') {
			return panel;
		}

		panel.dataset.context = 'layer';

		const push = () => Lime.History.pushLayer(panel, history => Lime.Panel.internalClose(panel, history), location.href, null);

		// Le retour arrière d'un panneau ou d'un menu qui se ferme emporterait l'entrée posée avant lui
		const closing = [this.panelClosing, this.dropdownClosing].filter(promise => promise !== null);

		if(closing.length === 0) {
			push();
		} else {
			Promise.all(closing).then(push);
		}

		return panel;

	}

	/**
	 * Le menu ouvert se ferme. Sur un écran tactile, il s'ouvre en plein écran et quitte l'historique par un retour
	 * arrière que le navigateur joue plus tard : le panneau qu'un choix du menu ouvre aussitôt attend ce retour
	 * (renderPanel()).
	 */
	static purgeDropdown() {

		const closing = Lime.Dropdown.purge();

		this.dropdownClosing = closing;

		closing.finally(() => {

			if(this.dropdownClosing === closing) {
				this.dropdownClosing = null;
			}

		});

	}

	/**
	 * Le dernier panneau ouvert se ferme. Inscrit dans l'historique, il le quitte par un retour arrière que le
	 * navigateur joue plus tard : ce qui change l'adresse ensuite attend la promesse rendue, sans quoi l'adresse
	 * s'écrirait sur l'entrée du panneau.
	 */
	static closePanel() {

		// Tant que l'historique n'est pas revenu, le panneau est encore ouvert : un second appel le dépilerait à vide et
		// laisserait sa suite partir avant le retour arrière du premier
		if(this.panelClosing !== null) {
			return this.panelClosing;
		}

		const panels = qsa('.panel.open:not(.closing)');

		if(panels.length === 0) {
			return Promise.resolve();
		}

		const panel = panels[panels.length - 1];

		if(panel.dataset.context !== 'layer') {
			Lime.Panel.close(panel);
			return Promise.resolve();
		}

		this.panelClosing = Promise.resolve(Lime.History.popLayer(panel)).finally(() => {
			this.panelClosing = null;
		});

		return this.panelClosing;

	}

	static getAnswerless(parent) {

		if(this.answerless.has(parent) === false) {

			this.answerless.set(parent, class extends SellingMarketDeviceSend.getBounded(parent) {

				// Le rechargement se lit dans la réponse, avant qu'elle soit rendue : `Ajax.Instruction` la rend d'un
				// bloc, sans point où une requête puisse retenir sa redirection. Les instructions restantes (le message
				// de succès) se rendent une fois les panneaux fermés, comme après le rechargement.
				renderOk(json) {

					if(
						json.__redirect === undefined ||
						SellingMarketDevice.acceptAbsorbReload(this.fetchUrl, json.__redirect) === false
					) {
						return super.renderOk(json);
					}

					if(this.isWaiter) {
						this.hideWaiter();
					}

					return SellingMarketDevice.absorbReload(this.fetchUrl).then(() => {

						const errors = new Ajax.Instruction({__instructions: json.__instructions}, this.requestedWith, this.context).render();

						// Comme `Ajax.Query.renderOk()` : une réponse rendue efface l'erreur de développement affichée
						if(typeof Dev !== 'undefined') {
							Dev.hideError();
						}

						return errors;

					});

				}

				renderKo(text) {

					if(SellingMarketDeviceSend.isUnanswered(this) === false) {
						return super.renderKo(text);
					}

					if(this.isWaiter) {
						this.hideWaiter();
					}

					SellingMarketDeviceSend.setNetwork(false);

					if(new URL(this.fetchUrl, location.href).pathname === '/selling/market:doClose') {
						SellingMarketDevice.closeLost = true;
					}

					// Une page de la caisse restée sans réponse se peint comme si la coupure avait été connue au clic, la vente
					// payée que sa ligne lit à côté de l'écran comprise (SellingMarketDeviceSale.readReceived())
					const painted = (
						(
							this instanceof Ajax.Navigation &&
							SellingMarketDevice.openOffline(this.fetchUrl)
						) ||
						(
							this.triggerNode?.dataset?.marketDeviceReceived !== undefined &&
							SellingMarketDevice.openOffline(this.triggerNode.getAttribute('href'))
						)
					);

					if(painted === false) {
						SellingMarketDevice.showNetwork(this.triggerNode);
					}

					// La caisse se repeint sur la coupure apprise, la carte de la vente ouverte comprise
					const context = SellingMarketDevice.getContext(this.triggerNode);

					if(context !== null) {
						SellingMarketDevice.render(context).catch(() => null);
					}

					return Promise.resolve();

				}

			});

		}

		return this.answerless.get(parent);

	}

	/**
	 * Sans réseau, la marque d'un poste ouvert ouvre le panneau du poste depuis son gabarit, rendu par le serveur avec
	 * la marque, au lieu de le demander au serveur : le vendeur ferme ainsi son poste hors ligne, et le rendu part au
	 * retour du réseau (resume()). En ligne, le lien de la marque mène à la page Postes de caisse. Rend vrai quand le clic
	 * est pris.
	 */
	static clickMark(event) {

		const link = event.target.closest('#market-device-mark [data-market-device-state]');

		if(
			link === null ||
			SellingMarketDeviceSend.network !== 'offline' ||
			['open', 'offline', 'queued', 'sending', 'terminal', 'refused', 'returnRefused'].includes(link.dataset.marketDeviceState) === false
		) {
			return false;
		}

		const template = this.getMark().qs('template[data-market-device-panel]');

		if(template === null) {
			return false;
		}

		event.preventDefault();
		event.stopImmediatePropagation();

		this.renderPanel({
			id: 'panel-market-device',
			title: template.dataset.title.encode(),
			body: template.innerHTML
		});

		return true;

	}

	/** Les envois que la caisse reprend à son compte : ceux de la vente de l'appareil, puis la clôture. */
	static submit(event) {

		const context = this.getContext();

		if(
			context !== null &&
			SellingMarketDeviceSale.submit(event, context)
		) {
			return;
		}

		this.submitClose(event);
		this.submitServer(event);

	}

}

// En capture sur window, pour passer avant les délégués que lime.js et form.js posent en capture sur le document
window.addEventListener('click', event => SellingMarketDevice.click(event), true);
window.addEventListener('submit', event => SellingMarketDevice.submit(event), true);
// Le panneau ne remonte pas son rendu : seule la capture le voit passer. Son formulaire n'existe qu'une fois peint
document.addEventListener('panelAfterPaint', event => SellingMarketDevice.absorbPanelReload(event.target), true);
document.addEventListener('panelClose', event => SellingMarketDevice.refreshPanelClosed(event.target), true);
// Le retour du réseau et l'onglet revenu au premier plan lèvent l'attente de la file : la reprise la renvoie
window.addEventListener('online', () => {
	SellingMarketDeviceSend.setNetwork(true);
	SellingMarketDevice.resume(true);
});
window.addEventListener('offline', () => {
	SellingMarketDeviceSend.setNetwork(false);
	SellingMarketDevice.resume();
});
document.addEventListener('visibilitychange', () => {

	if(document.visibilityState === 'visible') {
		SellingMarketDevice.resume(true);
	}

});
