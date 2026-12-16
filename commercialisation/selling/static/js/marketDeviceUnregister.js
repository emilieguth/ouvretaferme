/**
 * La désinscription du service worker de la caisse (chantier caisse, lot L3d), posée sur les pages connectées d'un
 * compte dont aucune structure n'a la caisse sur appareil : un appareil ne garde pas une caisse que plus rien ne
 * charge. Seule sur ces pages, sans le magasin de la caisse : toutes les pages connectées de ces comptes la chargent.
 *
 * Elle ne demande les inscriptions que si la base de la caisse existe, ou si le navigateur ne sait pas le dire, et
 * n'ouvre la base que si elle a trouvé l'inscription : un poste qui n'a jamais eu la caisse n'en reçoit pas. Le
 * dernier contact s'efface toujours, puisque la page appartient à un autre compte que le vendeur qu'il nomme, et
 * qu'il suffirait sinon à rouvrir sa caisse hors ligne sur un appareil partagé. Un appareil qui tient encore un poste
 * garde son service worker : le vendeur retrouve la réouverture sans réseau à sa prochaine page connectée, qui réécrit
 * son contact, et le poste rendu, la page suivante désinscrit. Désinscrit, l'appareil perd avec les écrans gardés les
 * ventes reçues qu'ils servaient à montrer (`sent`), sauf celles dont le ticket est remis au client sans que le
 * serveur le sache (lot L5b), que la prochaine prise de leur vendeur sur ce marché enverra. Rien n'efface la file :
 * une vente qui attend, ou qu'on a refusée, part à la prochaine connexion de son vendeur.
 *
 * Une vente reçue qui reste sur l'appareil, poste tenu ou non, perd le nom du client et celui du TPE (lot R7) : le
 * serveur a la vente, et la page appartient à un autre compte que le vendeur qui les a saisis.
 */
class SellingMarketDeviceUnregister {

	// Le nom de la base de SellingMarketDeviceStore, que cette page ne charge pas
	static databaseName = 'selling-market-device';

	static run() {

		// Premier onrender des pages connectées, rien n'en sort, sans quoi les onrender qui le suivent tomberaient avec
		// lui : un IndexedDB coupé (null) ou interdit (lu, il lève) se lit dans la promesse, dont l'échec est rattrapé
		Promise.resolve()
			.then(() => {

				if(
					!window.indexedDB ||
					('serviceWorker' in navigator) === false
				) {
					return false;
				}

				return (typeof indexedDB.databases === 'function') ?
					indexedDB.databases().then(databases => databases.some(database => database.name === this.databaseName)) :
					true;

			})
			.then(found => found ? navigator.serviceWorker.getRegistrations() : [])
			.then(registrations => {

				const registration = registrations.find(registration => registration.scope === location.origin + '/caisse/');

				if(registration === undefined) {
					return null;
				}

				return this.open().then(database => this.holdsPoste(database)
					.then(holds => holds ? this.clearContact(database) : this.unregister(registration, database))
					.finally(() => database.close()));

			})
			.catch(() => null);

	}

	/**
	 * Sans numéro de version, la base que la caisse a créée s'ouvre telle quelle. Une base absente n'est pas créée :
	 * vide, à la version 1, elle ferait sauter à la caisse la création de ses magasins.
	 */
	static open() {

		return new Promise((resolve, reject) => {

			const request = indexedDB.open(this.databaseName);

			request.onupgradeneeded = () => request.transaction.abort();
			request.onsuccess = () => resolve(request.result);
			request.onerror = () => reject(request.error);

		});

	}

	static holdsPoste(database) {

		return new Promise((resolve, reject) => {

			const request = database.transaction(['service'], 'readonly').objectStore('service').count();

			request.onsuccess = () => resolve(request.result > 0);
			request.onerror = () => reject(request.error);

		});

	}

	static unregister(registration, database) {

		return registration.unregister()
			.then(() => caches.keys())
			.then(names => Promise.all(names
				.filter(name => name.startsWith('selling-caisse-'))
				.map(name => caches.delete(name))))
			.then(() => this.clear(database, ['snapshot', 'contact']))
			.then(() => this.deleteSent(database));

	}

	/** Le dernier contact effacé, et les ventes reçues du poste tenu réduites, dans une seule transaction. */
	static clearContact(database) {

		return new Promise((resolve, reject) => {

			const transaction = database.transaction(['contact', 'sale'], 'readwrite');
			const sales = transaction.objectStore('sale');
			const request = sales.getAll();

			transaction.objectStore('contact').clear();

			request.onsuccess = () => request.result
				.filter(sale => sale.state === 'sent')
				.forEach(sale => sales.put(this.reduce(sale)));

			transaction.oncomplete = () => resolve();
			transaction.onerror = () => reject(transaction.error);

		});

	}

	static deleteSent(database) {

		return new Promise((resolve, reject) => {

			const transaction = database.transaction(['sale'], 'readwrite');
			const sales = transaction.objectStore('sale');
			const request = sales.getAll();

			request.onsuccess = () => request.result
				.filter(sale => sale.state === 'sent')
				.forEach(sale => {

					if(this.isActWaiting(sale)) {
						sales.put(this.reduce(sale));
					} else {
						sales.delete([sale.key, sale.sequence]);
					}

				});

			transaction.oncomplete = () => resolve();
			transaction.onerror = () => reject(transaction.error);

		});

	}

	// Les règles de SellingMarketDeviceQueue.isActWaiting() et reduceSent(), réécrites ici pour une vente reçue :
	// ce script, posé sur toutes les pages connectées, reste seul et minimal (lot L3d), et le test confronte les deux
	static isActWaiting(sale) {
		return (
			(typeof sale.ticketAt === 'number' && sale.ticketSent !== true && sale.ticketRefused !== true) ||
			(sale.replaces ?? []).some(replace => replace.sent === false && replace.refused === false) ||
			(typeof sale.ticketEmail === 'object' && sale.ticketEmail !== null && sale.ticketEmail.sentAt === null && sale.ticketEmail.refusedAt === null)
		);
	}

	static reduce(sale) {

		const {readerName, ...reduced} = sale;

		return {...reduced, customerName: null, readerNames: null};

	}

	static clear(database, names) {

		return new Promise((resolve, reject) => {

			const transaction = database.transaction(names, 'readwrite');

			names.forEach(name => transaction.objectStore(name).clear());

			transaction.oncomplete = () => resolve();
			transaction.onerror = () => reject(transaction.error);

		});

	}

}
