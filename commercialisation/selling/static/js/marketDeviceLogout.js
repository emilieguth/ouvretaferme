/**
 * Le garde de la déconnexion (chantier caisse, lots L3b et L3c-file) : avant qu'elle parte, cet appareil envoie les
 * ventes qu'il garde pour le compte connecté. S'il n'en reste aucune, il rend ses postes, chaque rendu scellé par la
 * CryptoKey du service, puis les oublie. S'il en reste, la déconnexion attend une confirmation, et la file reste
 * entière sur l'appareil (décision du 18/10). Dans tous les cas, avant que la déconnexion parte, il efface
 * ce qui rouvrirait la caisse sans réseau : les instantanés du compte et le dernier contact s'il le nomme. À son
 * chargement, il écrit ce dernier contact, sans rien lire de la file.
 *
 * Il couvre le formulaire « Me déconnecter » du menu du compte et les liens `data-ajax="/user/log:out"`, comme
 * « Changer de compte » de l'AMAP. Il ne bloque jamais la déconnexion sur sa propre erreur : base indisponible,
 * navigation privée ou réseau absent la laissent partir. Un poste qui n'a pas pu se rendre reste alors sur
 * l'appareil, CryptoKey comprise : en fermeture demandée, la reprise suivante du même vendeur le rend ; encore
 * ouvert, il se ferme depuis la caisse.
 */
class SellingMarketDeviceLogout {

	// Le geste rejoué une fois le garde passé ne s'intercepte pas une seconde fois
	static passing = false;

	// Un envoi ou une fermeture sans réponse ne retient pas la déconnexion au-delà de ce délai
	static timeout = 5000;

	// Le temps laissé aux rendus des postes après l'envoi de la file, même quand celui-ci a pris tout le délai
	static floor = 2000;

	// Une ouverture de la base peut rester en attente sans fin, retenue par un onglet resté sur une version plus
	// ancienne, et le garde ne retient jamais la déconnexion sur sa propre erreur. L'effacement qui n'aboutit pas dans
	// ce délai laisse l'appareil comme un navigateur fermé sans déconnexion, cas accepté le 17/10
	static eraseTimeout = 2000;

	static getUser() {

		const node = document.getElementById('market-device-logout');

		return (node === null) ? null : parseInt(node.dataset.user);

	}

	/**
	 * Rend le nombre de ventes de ce compte qui attendent encore leur envoi, après une tentative de les envoyer :
	 * zéro, et les postes sans vente refusée sont rendus puis oubliés, sauf ceux dont le rendu n'est pas arrivé au
	 * serveur ; plus, et rien n'est rendu ni effacé, la file et la CryptoKey restant à ce vendeur pour sa prochaine
	 * connexion. Une erreur du garde rend zéro.
	 */
	static guard(user) {

		const startedAt = Date.now();
		const wait = minimum => new Promise(resolve => setTimeout(() => resolve(0), Math.max(minimum, this.timeout - (Date.now() - startedAt))));

		// Dans une promesse, toute exception devient un rejet que le garde laisse passer
		const flushes = Promise.resolve()
			.then(() => SellingMarketDeviceStore.getByUser(user))
			.then(entries => Promise.all(entries
				.filter(entry => entry.state !== 'taking')
				.map(entry => SellingMarketDeviceStore.wake(entry, entry.key)
					.then(() => SellingMarketDeviceSend.flush(entry, entry.key, {force: true}))
					.catch(() => null))
			));

		// Le compte se lit même quand l'envoi n'a pas répondu dans le délai : c'est lui qui dit s'il reste des ventes
		const count = Promise.race([flushes, wait(0)])
			.catch(() => null)
			.then(() => Promise.race([
				SellingMarketDeviceStore.getSalesByUser(user).then(sales => sales.filter(sale => SellingMarketDeviceQueue.blocksLogout(sale)).length),
				wait(1000)
			]))
			.catch(() => 0);

		return count.then(waiting => {

			if(waiting > 0) {
				return waiting;
			}

			// Chaque poste se rend par le même chemin que « Fermer le poste » : sous son verrou, le tirage fermé avant
			// le compte de la file, qui se vide encore une fois avant le rendu scellé
			const returns = Promise.resolve()
				.then(() => SellingMarketDeviceStore.getByUser(user))
				.then(entries => Promise.all(entries.map(entry => SellingMarketDeviceSend.lockPoste(entry, () => SellingMarketDeviceSend.returnService(entry))
					.catch(() => null))));

			// L'effacement suit les rendus, jamais le délai : parti avant eux, il retirerait la CryptoKey d'un poste
			// dont le rendu n'est pas encore scellé. Une page qui part avant laisse l'entrée entière, que la reprise
			// suivante rend
			const erases = returns
				.catch(() => null)
				.then(() => SellingMarketDeviceStore.eraseEnded(user));

			// Seule la déconnexion est bornée, avec un plancher pour les rendus quand l'envoi a pris tout le délai
			return Promise.race([erases, wait(this.floor)])
				.catch(() => null)
				.then(() => 0);

		});

	}

	/** Le message qui demande confirmation d'une déconnexion avec des ventes encore à envoyer, rendu par la page. */
	static getMessage(waiting) {

		const node = document.getElementById('market-device-logout');

		return ((waiting === 1) ? node.dataset.waitingOne : node.dataset.waitingMany).replace('{value}', waiting);

	}

	static intercept(event, replay) {

		const user = this.getUser();

		if(
			this.passing ||
			user === null ||
			window.indexedDB === undefined
		) {
			return;
		}

		event.preventDefault();
		event.stopImmediatePropagation();

		this.guard(user).then(waiting => {

			// Une vente qui attend retient la déconnexion, sauf confirmation : elle reste alors sur cet appareil
			if(
				waiting > 0 &&
				confirm(this.getMessage(waiting)) === false
			) {
				return;
			}

			// Ce qui rouvre la caisse sans réseau part avant la déconnexion, file ou pas : `guard()` ne passe pas par
			// `eraseEnded()` quand une vente attend, et la navigation qui suit `replay()` couperait un effacement en
			// cours. La file et la CryptoKey restent au vendeur pour sa reconnexion
			const erased = SellingMarketDeviceStore.eraseUser(user).catch(() => null);
			const wait = new Promise(resolve => setTimeout(resolve, this.eraseTimeout));

			Promise.race([erased, wait]).then(() => {
				this.passing = true;
				replay();
				this.passing = false;
			});

		});

	}

	/**
	 * Le dernier utilisateur que le serveur a vu sur cet appareil, écrit à chaque page connectée : la coquille ne
	 * rouvre que sa caisse. La base ne s'ouvre que si elle existe déjà, pour n'en créer aucune sur les postes qui n'ont
	 * jamais eu la caisse ; sans `indexedDB.databases()`, elle s'ouvre quand même, faute de quoi la caisse du vendeur
	 * précédent redeviendrait ouvrable.
	 */
	static touch(node) {

		SellingMarketDeviceSend.readTimeout(node);

		const user = parseInt(node.dataset.user);

		// Joué sur chaque page connectée, rien n'en sort, sans quoi les onrender qui le suivent tomberaient avec lui : un
		// IndexedDB coupé (null) ou interdit (lu, il lève) se lit dans la promesse, dont l'échec est rattrapé
		Promise.resolve()
			.then(() => {

				if(!window.indexedDB) {
					return false;
				}

				return (typeof indexedDB.databases === 'function') ?
					indexedDB.databases().then(databases => databases.some(database => database.name === SellingMarketDeviceStore.databaseName)) :
					true;

			})
			.then(found => found ? SellingMarketDeviceStore.writeContact(user) : null)
			.catch(() => null);

	}

	static submit(event) {

		const form = event.target;

		if(
			(form instanceof HTMLFormElement) &&
			this.isLogout(form)
		) {
			const submitter = event.submitter;
			this.intercept(event, () => form.requestSubmit(submitter));
		}

	}

	/**
	 * La cible se lit sur l'attribut : `form.action` rend le champ d'un formulaire qui en porte un nommé `action`, et
	 * l'écouteur voit passer tous les formulaires de la page. Seul le chemin résolu se compare : une cible s'écrit en
	 * URL complète, en chemin ou pas du tout, et la déconnexion se poste sur le domaine principal même depuis celui
	 * d'une boutique.
	 */
	static isLogout(form) {

		return new URL(form.getAttribute('action') ?? '', location.href).pathname === '/user/log:out';

	}

	static click(event) {

		const link = (event.target instanceof Element) ? event.target.closest('[data-ajax="/user/log:out"]') : null;

		if(link !== null) {
			this.intercept(event, () => link.click());
		}

	}

}

// En capture sur window, pour passer avant les délégués que lime.js et form.js posent en capture sur le document
window.addEventListener('submit', event => SellingMarketDeviceLogout.submit(event), true);
window.addEventListener('click', event => SellingMarketDeviceLogout.click(event), true);
