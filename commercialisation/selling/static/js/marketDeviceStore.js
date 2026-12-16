/**
 * Ce que cet appareil garde de ses postes de caisse (chantier caisse, lots L3b et L3c-file), dans la base IndexedDB
 * `selling-market-device`. La caisse (SellingMarketDevice), l'envoi (SellingMarketDeviceSend) et la déconnexion
 * (SellingMarketDeviceLogout) la partagent, et ce fichier ne fait rien à son chargement.
 *
 * Trois magasins :
 * - `service`, une entrée par poste sous la clé [structure, marché, utilisateur], qui porte la clé du service
 *   (`key`) et son état (`state`) : `taking` tant que la prise est partie sans réponse, l'entrée gardant le secret
 *   pour la rejouer à l'identique ; `open` une fois le serveur d'accord, le secret remplacé par sa `cryptoKey` non
 *   extractible ; `returning` quand la fermeture est demandée et attend le serveur ; `ended` quand le serveur dit le
 *   service rendu ou déclaré fermé et qu'une vente refusée, ou une file pas encore partie, retient l'entrée : le
 *   poste ne vend plus, et l'entrée n'a plus de `cryptoKey`. `sequence` et `chainHash` sont le dernier numéro tiré
 *   par cet appareil et son maillon : ceux du serveur à la prise, avancés à chaque vente ;
 * - `draft`, les ventes en cours, sans numéro, sous [structure, marché, utilisateur, id], chacune à sa `revision` ;
 * - `sale`, la file des ventes scellées sous [clé du service, numéro] (SellingMarketDeviceQueue), et les ventes
 *   reçues que l'écran gardé ne porte pas encore (`sent`). La clé du service et non le poste : une vente refusée
 *   survit à son poste, et le poste suivant du même vendeur repart à 1.
 *
 * Deux magasins rouvrent l'écran de la caisse sans réseau (lot L3d, SellingMarketDeviceShell) :
 * - `snapshot`, l'écran de la caisse tel que le serveur l'a rendu au dernier chargement en ligne, sous [structure,
 *   marché, utilisateur], avec la version de la caisse qui l'a rendu ;
 * - `contact`, une seule ligne, l'utilisateur que le serveur a vu en dernier sur cet appareil : la coquille ne rouvre
 *   que l'écran de celui-là.
 * Ni l'un ni l'autre ne porte de clé, de CryptoKey ou de vente : ce qui les efface ne touche jamais à la file.
 *
 * Le service worker de la caisse charge aussi ce fichier, pour ouvrir la base au même numéro de version que les
 * pages. Il n'en appelle que open() et des lectures : SellingMarketDeviceQueue et SellingMarketDeviceDraft n'y sont
 * pas chargés.
 *
 * Toute écriture d'une entrée de `service` relit l'entrée dans sa propre transaction et n'en change que ce
 * qu'elle dit : un tirage (draw()) avance `sequence` sans tenir le verrou du poste, et une écriture partie d'une
 * lecture plus ancienne le ferait reculer, donc tirer deux fois le même numéro. Seules la prise et sa confirmation
 * écrivent une entrée entière, et la prise refusée l'efface sans la relire, toutes trois sous le verrou du poste et
 * avant toute vente.
 *
 * Chaque écriture qui change ce qu'un autre onglet affiche le lui dit par le canal `selling-market-device`, qui ne
 * porte que le poste : l'onglet qui reçoit relit cette base.
 */
class SellingMarketDeviceStore {

	static databaseName = 'selling-market-device';
	static database = null;
	static channel = null;

	static open() {

		if(this.database === null) {

			this.database = new Promise((resolve, reject) => {

				const request = indexedDB.open(this.databaseName, 3);

				// Un onglet qui garde une version plus ancienne retient la montée jusqu'à ce qu'il se ferme ou se
				// recharge : l'ouverture attend, sans lever, et onblocked ne fait rien. Un onglet resté sur une
				// version plus ancienne, lui, reçoit une VersionError à sa prochaine ouverture, jusqu'à ce qu'il se
				// recharge : onversionchange lui a retiré sa base
				request.onupgradeneeded = event => {

					const database = request.result;

					if(event.oldVersion < 1) {
						database.createObjectStore('service', {keyPath: ['structure', 'market', 'user']})
							.createIndex('user', 'user');
					}

					if(event.oldVersion < 2) {

						const draft = database.createObjectStore('draft', {keyPath: ['structure', 'market', 'user', 'id']});
						draft.createIndex('user', 'user');
						draft.createIndex('poste', ['structure', 'market', 'user']);

						const sale = database.createObjectStore('sale', {keyPath: ['key', 'sequence']});
						sale.createIndex('key', 'key');
						sale.createIndex('user', 'user');
						sale.createIndex('poste', ['structure', 'market', 'user']);

					}

					if(event.oldVersion < 3) {

						const snapshot = database.createObjectStore('snapshot', {keyPath: ['structure', 'market', 'user']});
						snapshot.createIndex('user', 'user');
						snapshot.createIndex('market', 'market');

						database.createObjectStore('contact');

					}

				};

				request.onsuccess = () => {

					const database = request.result;

					// Une version plus récente chargée dans un autre onglet monte sans attendre qu'on ferme celui-ci
					database.onversionchange = () => {
						database.close();
						this.database = null;
					};

					resolve(database);

				};

				request.onerror = () => reject(request.error);

			});

			// Une ouverture refusée (navigation privée, stockage plein, onglet resté sur une version plus ancienne) se
			// retente au geste suivant
			this.database.catch(() => this.database = null);

		}

		return this.database;

	}

	/**
	 * Une transaction sur `names`, dont `callback` reçoit les magasins par leur nom. Elle rend ce que rend `callback`
	 * une fois validée : le résultat d'une requête, ou un objet que ses requêtes ont rempli.
	 */
	static run(names, mode, callback) {

		return this.open().then(database => new Promise((resolve, reject) => {

			const transaction = database.transaction(names, mode);
			const stores = Object.fromEntries(names.map(name => [name, transaction.objectStore(name)]));
			const value = callback(stores);

			transaction.oncomplete = () => resolve((value instanceof IDBRequest) ? value.result : value);
			transaction.onerror = () => reject(transaction.error);
			transaction.onabort = () => reject(transaction.error);

		}));

	}

	static getChannel() {

		// globalThis et non window : le service worker de la caisse charge aussi ce fichier
		if(this.channel === null && globalThis.BroadcastChannel !== undefined) {
			this.channel = new BroadcastChannel('selling-market-device');
		}

		return this.channel;

	}

	/** Le poste seul, jamais un objet lu dans la base : un clonage y ferait passer une CryptoKey. */
	static notify(context) {

		const channel = this.getChannel();

		if(channel !== null) {
			channel.postMessage({
				structure: context.structure,
				market: context.market,
				user: context.user
			});
		}

	}

	static getKey(context) {
		return [context.structure, context.market, context.user];
	}

	static read(context) {
		return this.run(['service'], 'readonly', stores => stores.service.get(this.getKey(context)))
			.then(entry => entry ?? null);
	}

	static getByUser(user) {
		return this.run(['service'], 'readonly', stores => stores.service.index('user').getAll(user));
	}

	/** La prise et sa confirmation, sous le verrou du poste et avant toute vente du service. */
	static write(entry) {
		return this.run(['service'], 'readwrite', stores => stores.service.put(entry))
			.then(() => this.notify(entry));
	}

	/** L'entrée d'une prise refusée, qui n'a jamais eu de vente. */
	static erase(context) {
		return this.run(['service'], 'readwrite', stores => stores.service.delete(this.getKey(context)))
			.then(() => this.notify(context));
	}

	/**
	 * Passe l'entrée du service `key` à `state`, relue dans la même transaction, et la rend, ou null quand le poste
	 * n'est plus celui-là. Une entrée terminée perd sa CryptoKey dans la même écriture : elle ne doit plus rien
	 * sceller, et aucun moment ne la laisse terminée avec sa clé. `flags.returnRefused` dit que le serveur vient de
	 * refuser le rendu, `flags.returnDenied` qu'il l'a refusé faute du droit, `flags.disconnected` qu'il l'a laissé en
	 * attente d'une reconnexion : chaque passage les réécrit, donc une fermeture redemandée oublie le refus ou la
	 * session perdue de la précédente.
	 */
	static setState(context, key, state, flags = {}) {

		return this.run(['service'], 'readwrite', stores => {

			const result = {entry: null};
			const request = stores.service.get(this.getKey(context));

			request.onsuccess = () => {

				const entry = request.result;

				if(entry !== undefined && entry.key === key) {

					entry.state = state;
					entry.returnRefused = (flags.returnRefused === true);
					entry.returnDenied = (flags.returnDenied === true);
					entry.disconnected = (flags.disconnected === true);

					if(state === 'ended') {
						delete entry.cryptoKey;
					}

					stores.service.put(entry);
					result.entry = entry;
				}

			};

			return result;

		})
			.then(result => {
				this.notify(context);
				return result.entry;
			});

	}

	/**
	 * Les envois que le vendeur a dits étrangers à ses ventes sur le poste de l'entrée `entry` (lot carte-libre), que
	 * doCharge ne lui propose plus. Ils vivent sur l'appareil et non sur le serveur : un poste est un appareil, sa clé
	 * ne passe à aucun autre, et la carte reste aux cartes à vérifier du gérant. Une entrée écrite par une caisse
	 * d'avant ce lot n'en porte pas.
	 */
	static getDeclined(entry) {
		return (entry !== null && Array.isArray(entry.declined)) ? entry.declined : [];
	}

	/** Écarte l'envoi `checkout` pour le poste du service `key`, sur l'entrée relue dans la transaction, comme setState(). */
	static decline(context, key, checkout) {

		return this.run(['service'], 'readwrite', stores => {

			const request = stores.service.get(this.getKey(context));

			request.onsuccess = () => {

				const entry = request.result;

				if(entry !== undefined && entry.key === key) {

					const declined = this.getDeclined(entry);

					if(declined.includes(checkout) === false) {
						entry.declined = [...declined, checkout];
						stores.service.put(entry);
					}

				}

			};

		});

	}

	/** Les ventes de la file du service `key`, par numéro croissant. */
	static getSales(key) {
		return this.run(['sale'], 'readonly', stores => stores.sale.index('key').getAll(key));
	}

	/** La vente `sequence` du service `key` telle que la base la tient, ou null. */
	static readSale(key, sequence) {
		return this.run(['sale'], 'readonly', stores => stores.sale.get([key, sequence]))
			.then(sale => sale ?? null);
	}

	/** Les ventes du poste [structure, marché, utilisateur] de `context`, de toutes ses clés de service. */
	static getSalesByPoste(context) {
		return this.run(['sale'], 'readonly', stores => stores.sale.index('poste').getAll(this.getKey(context)));
	}

	static getSalesByUser(user) {
		return this.run(['sale'], 'readonly', stores => stores.sale.index('user').getAll(user));
	}

	/**
	 * Les ventes refusées d'un poste précédent sur [structure, marché, utilisateur] : celles d'une autre clé que `key`,
	 * le service en cours, ou de toutes quand l'appareil n'en tient pas (null). Aucune entrée ne désigne plus leur clé,
	 * donc seul ce poste les montre, et à son vendeur seul.
	 *
	 * Une vente que le serveur a refusé aussi de mettre de côté (`refusedKept`) en fait partie, sans limite de durée :
	 * elle n'est dans aucun total ni chez aucun gérant, et l'appareil est seul à la porter. La retirer de la liste la
	 * perdrait, alors que le vendeur peut encore la refaire dans une nouvelle vente.
	 */
	static getRefusedByPoste(context, key) {
		return this.run(['sale'], 'readonly', stores => stores.sale.index('poste').getAll(this.getKey(context)))
			.then(sales => sales.filter(sale => sale.state === 'refused' && sale.key !== key));
	}

	/**
	 * Écrit sur la vente `sale` son nouvel état, ses essais, son attente, ce qu'elle attend et sa session, relue dans la même
	 * transaction : une vente effacée entre-temps n'est pas recréée. Du ticket, seul `ticketSent` s'écrit, et
	 * seulement vers vrai : l'envoi part d'une lecture antérieure, et un ticket imprimé pendant l'envoi garderait sinon
	 * une émission perdue.
	 */
	static updateSale(sale) {

		return this.run(['sale'], 'readwrite', stores => {

			const request = stores.sale.get([sale.key, sale.sequence]);

			request.onsuccess = () => {

				const saleStored = request.result;

				if(saleStored !== undefined) {
					saleStored.state = sale.state;
					saleStored.attempts = sale.attempts;
					saleStored.retryAt = sale.retryAt;
					saleStored.disconnected = sale.disconnected;
					saleStored.saleId = sale.saleId;
					saleStored.refusedKept = (sale.refusedKept === true);

					// Absente plutôt que fausse : la vente garde la forme qu'elle avait sans elle
					if(sale.chargeWaiting === true) {
						saleStored.chargeWaiting = true;
					} else {
						delete saleStored.chargeWaiting;
					}

					if(sale.ticketSent === true) {
						saleStored.ticketSent = true;
					}

					stores.sale.put(saleStored);
				}

			};

		})
			.then(() => this.notify(sale));

	}

	/**
	 * L'impression du ticket de la vente `sequence` du service `key`, relue dans la transaction
	 * (SellingMarketDeviceQueue.printTicket()) : deux onglets qui impriment ensemble n'obtiennent qu'un original. Rend
	 * `duplicate`, ou null quand la vente n'est plus sur l'appareil.
	 */
	static printTicket(context, key, sequence, now, seal, sent = false) {

		return this.run(['sale'], 'readwrite', stores => {

			const result = {duplicate: null};
			const request = stores.sale.get([key, sequence]);

			request.onsuccess = () => {

				if(request.result === undefined) {
					return;
				}

				const printed = SellingMarketDeviceQueue.printTicket(request.result, now, seal, sent);

				stores.sale.put(printed.sale);
				result.duplicate = printed.duplicate;

			};

			return result;

		})
			.then(result => {
				this.notify(context);
				return result.duplicate;
			});

	}

	/**
	 * Le verdict `verdict` de doTicket sur l'acte du ticket de la vente `sale`, écrit sur la ligne relue
	 * (SellingMarketDeviceQueue.settleTicketVerdict()). La ligne d'une clé qu'aucune entrée du poste ne désigne plus
	 * ne restait que pour son acte (keepTicket()) : rien d'autre ne l'effacerait, elle part dès que l'acte est pris ou
	 * refusé.
	 */
	static writeTicketVerdict(context, sale, verdict) {

		return this.run(['service', 'sale'], 'readwrite', stores => {

			const requestEntry = stores.service.get(this.getKey(context));
			const requestSale = stores.sale.get([sale.key, sale.sequence]);

			requestSale.onsuccess = () => {

				const saleStored = requestSale.result;

				if(saleStored === undefined) {
					return;
				}

				const settled = SellingMarketDeviceQueue.settleTicketVerdict(saleStored, verdict);

				if(settled === saleStored) {
					return;
				}

				if(requestEntry.result === undefined || requestEntry.result.key !== saleStored.key) {
					stores.sale.delete([saleStored.key, saleStored.sequence]);
				} else {
					stores.sale.put(settled);
				}

			};

		})
			.then(() => this.notify(context));

	}

	/**
	 * La demande du ticket de la vente `sequence` du service `key` par e-mail, vers `email` ou vers la fiche du client
	 * quand il vaut null, à l'instant `now`, relue dans la transaction (SellingMarketDeviceQueue.acceptTicketEmail()) :
	 * un autre onglet a pu la demander depuis que cet écran a lu la vente. Rend vrai si elle s'est écrite.
	 */
	static requestTicketEmail(context, key, sequence, email, now) {

		return this.run(['sale'], 'readwrite', stores => {

			const result = {written: false};
			const request = stores.sale.get([key, sequence]);

			request.onsuccess = () => {

				if(
					request.result === undefined ||
					SellingMarketDeviceQueue.acceptTicketEmail(request.result) === false
				) {
					return;
				}

				stores.sale.put(SellingMarketDeviceQueue.requestTicketEmail(request.result, email, now));
				result.written = true;

			};

			return result;

		})
			.then(result => {
				this.notify(context);
				return result.written;
			});

	}

	/**
	 * Le verdict `verdict` de doTicketEmail sur la demande de la vente `sale`, à l'instant `now`, écrit sur la ligne
	 * relue (SellingMarketDeviceQueue.settleTicketEmailVerdict()). Comme writeReplaceVerdict(), la ligne d'une clé
	 * qu'aucune entrée du poste ne désigne plus part dès que plus aucun de ses actes n'attend.
	 */
	static writeTicketEmailVerdict(context, sale, verdict, reason, now) {

		return this.run(['service', 'sale'], 'readwrite', stores => {

			const requestEntry = stores.service.get(this.getKey(context));
			const requestSale = stores.sale.get([sale.key, sale.sequence]);

			requestSale.onsuccess = () => {

				const saleStored = requestSale.result;

				// Une nouvelle demande écrite pendant l'envoi garde son attente
				if(
					saleStored === undefined ||
					SellingMarketDeviceQueue.isTicketEmailRequested(saleStored) === false ||
					saleStored.ticketEmail.requestedAt !== sale.ticketEmail.requestedAt
				) {
					return;
				}

				const settled = SellingMarketDeviceQueue.settleTicketEmailVerdict(saleStored, verdict, reason, now);

				if(settled === saleStored) {
					return;
				}

				if(
					(requestEntry.result === undefined || requestEntry.result.key !== saleStored.key) &&
					SellingMarketDeviceQueue.isActWaiting(settled) === false
				) {
					stores.sale.delete([saleStored.key, saleStored.sequence]);
				} else {
					stores.sale.put(settled);
				}

			};

		})
			.then(() => this.notify(context));

	}

	/**
	 * Le remplacement du mode `from` par `to` sur la vente `sequence` du service `key`, sous l'acte `seal`, relu dans
	 * la transaction (SellingMarketDeviceQueue.acceptReplacePayment()) : un autre onglet a pu imprimer le ticket ou
	 * remplacer le même règlement depuis que cet écran a lu la vente. Rend vrai s'il s'est écrit. `sent` dit un
	 * remplacement que le serveur a déjà pris, parti hors de la file (SellingMarketDeviceSale.replaceWallet()).
	 */
	static replacePayment(context, key, sequence, from, to, replacedAt, seal, sent = false) {

		return this.run(['sale'], 'readwrite', stores => {

			const result = {written: false};
			const request = stores.sale.get([key, sequence]);

			request.onsuccess = () => {

				if(
					request.result === undefined ||
					SellingMarketDeviceQueue.acceptReplacePayment(request.result, from, to) === false
				) {
					return;
				}

				stores.sale.put(SellingMarketDeviceQueue.replacePayment(request.result, from, to, replacedAt, seal, sent));
				result.written = true;

			};

			return result;

		})
			.then(result => {
				this.notify(context);
				return result.written;
			});

	}

	/**
	 * Le verdict `verdict` de doReplacePayment sur le premier remplacement en attente de la vente `sale`, avec les
	 * règlements `payments` que le serveur rend sur un refus, écrit sur la ligne relue
	 * (SellingMarketDeviceQueue.settleReplaceVerdict()). Comme writeTicketVerdict(), la ligne d'une clé qu'aucune entrée
	 * du poste ne désigne plus part dès que plus aucun de ses actes n'attend.
	 */
	static writeReplaceVerdict(context, sale, verdict, payments) {

		return this.run(['service', 'sale'], 'readwrite', stores => {

			const requestEntry = stores.service.get(this.getKey(context));
			const requestSale = stores.sale.get([sale.key, sale.sequence]);

			requestSale.onsuccess = () => {

				const saleStored = requestSale.result;

				if(saleStored === undefined) {
					return;
				}

				const settled = SellingMarketDeviceQueue.settleReplaceVerdict(saleStored, verdict, payments);

				if(settled === saleStored) {
					return;
				}

				if(
					(requestEntry.result === undefined || requestEntry.result.key !== saleStored.key) &&
					SellingMarketDeviceQueue.isActWaiting(settled) === false
				) {
					stores.sale.delete([saleStored.key, saleStored.sequence]);
				} else {
					stores.sale.put(settled);
				}

			};

		})
			.then(() => this.notify(context));

	}

	/**
	 * La vente refusée `sequence` d'un poste précédent, que le serveur vient de mettre de côté ou de rendre reçue :
	 * aucune entrée ne désigne plus sa clé, donc rien d'autre ne l'effacerait. Relue dans la transaction, elle ne
	 * s'efface que si elle est encore `refused` : rien n'efface une vente refusée sans réponse du serveur.
	 */
	static deleteRefused(context, key, sequence) {

		return this.run(['sale'], 'readwrite', stores => {

			const request = stores.sale.get([key, sequence]);

			request.onsuccess = () => {

				if(request.result !== undefined && request.result.state === 'refused') {
					stores.sale.delete([key, sequence]);
				}

			};

		})
			.then(() => this.notify(context));

	}

	/**
	 * La vente refusée `settled` d'un poste précédent, mise de côté ou rendue reçue par le serveur avec un acte de
	 * ticket qu'il n'a pas pris : au lieu de s'effacer (deleteRefused()), la ligne reste pour cet acte, que
	 * SellingMarketDeviceSend.drainTickets() envoie avec ceux du poste et dont le verdict l'efface
	 * (writeTicketVerdict()). Rien ne la montre plus, la liste ne lisant que les refusées : elle est réduite
	 * (SellingMarketDeviceQueue.reduceSent()). Relue dans la transaction, elle ne s'écrit que si elle est encore
	 * `refused`, comme deleteRefused().
	 */
	static keepTicket(context, settled) {

		return this.run(['sale'], 'readwrite', stores => {

			const request = stores.sale.get([settled.key, settled.sequence]);

			request.onsuccess = () => {

				if(request.result !== undefined && request.result.state === 'refused') {
					stores.sale.put(SellingMarketDeviceQueue.reduceSent({
						...request.result,
						state: settled.state,
						saleId: settled.saleId,
						ticketSent: (request.result.ticketSent === true || settled.ticketSent === true)
					}));
				}

			};

		})
			.then(() => this.notify(context));

	}

	/**
	 * Écrit sur chaque vente mise de côté du service `key` l'id de la vente née de sa reprise, d'après `resumed`, la
	 * liste `{sequence, sha256, sale}` que rend la lecture du poste. Un même numéro peut porter plusieurs mises de côté
	 * (SEQUENCE_REUSED) : une vente ne se lit reprise que si son numéro et l'empreinte de sa forme scellée, recalculée
	 * sur ce que l'appareil a envoyé (MarketDeviceSetAsideLib::getSha256()), sont ceux d'une reprise. L'empreinte se
	 * calcule avant la transaction, qu'une attente de crypto.subtle refermerait, et la vente s'y relit avant d'être
	 * écrite. Les autres onglets ne sont prévenus que d'un changement : la lecture revient à chaque reprise de la caisse.
	 */
	static markResumed(context, key, resumed) {

		// Le cas courant d'un poste dont rien n'a été repris : la lecture du poste revient à chaque reprise de la caisse,
		// et ne doit pas relire à chaque fois toutes ses ventes
		if(resumed.length === 0) {
			return Promise.resolve();
		}

		const sequences = new Set(resumed.map(({sequence}) => sequence));

		return this.getSales(key)
			.then(sales => Promise.all(
				sales
					.filter(sale => sale.state === 'setAside' && sequences.has(sale.sequence) && SellingMarketDeviceQueue.isResumed(sale) === false)
					.map(sale => SellingMarketDeviceSeal.getSha256(SellingMarketDeviceQueue.getSealedContent(sale)).then(sha256 => (
						resumed.find(entry => entry.sequence === sale.sequence && entry.sha256 === sha256)
					)))
			))
			.then(found => found.filter(entry => entry !== undefined))
			.then(found => (found.length === 0) ? null : this.run(['sale'], 'readwrite', stores => {

				found.forEach(entry => {

					const request = stores.sale.get([key, entry.sequence]);

					request.onsuccess = () => {
						if(request.result !== undefined && request.result.state === 'setAside') {
							stores.sale.put({...request.result, resumedSaleId: entry.sale});
						}
					};

				});

			}).then(() => this.notify(context)));

	}

	/**
	 * Les ventes reçues du service `key` que porte l'écran gardé, dont le serveur a rendu les ids `saleIds`, sauf
	 * celles dont l'acte d'un ticket ou d'un remplacement attend encore son envoi.
	 */
	static deleteSent(context, key, saleIds) {

		return this.run(['sale'], 'readwrite', stores => {

			const request = stores.sale.index('key').getAll(key);

			request.onsuccess = () => request.result
				.filter(sale => sale.state === 'sent' && saleIds.includes(sale.saleId) && SellingMarketDeviceQueue.isActWaiting(sale) === false)
				.forEach(sale => stores.sale.delete([sale.key, sale.sequence]));

		})
			.then(() => this.notify(context));

	}

	/**
	 * Lève l'attente et la session à rétablir des ventes qui attendent : un retour du réseau, un onglet qui revient
	 * au premier plan ou une reprise de la caisse les renvoient tout de suite.
	 */
	static wake(context, key) {

		return this.run(['sale'], 'readwrite', stores => {

			const request = stores.sale.index('key').getAll(key);

			request.onsuccess = () => request.result
				.filter(sale => sale.state === 'queued' && (sale.retryAt > 0 || sale.disconnected))
				.forEach(sale => {
					sale.retryAt = 0;
					sale.disconnected = false;
					stores.sale.put(sale);
				});

		})
			.then(() => this.notify(context));

	}

	static readDraft(context, id) {
		return this.run(['draft'], 'readonly', stores => stores.draft.get([...this.getKey(context), id]))
			.then(draft => draft ?? null);
	}

	/** Les ventes en cours du poste, telles que la base les garde. */
	static getDrafts(context) {
		return this.run(['draft'], 'readonly', stores => stores.draft.index('poste').getAll(this.getKey(context)));
	}

	/** Une vente en cours neuve, que « Nouvelle vente » pose sous un id que le poste n'a pas encore donné. */
	static addDraft(context, draft) {
		return this.run(['draft'], 'readwrite', stores => stores.draft.add(SellingMarketDeviceDraft.copy(draft)))
			.then(() => this.notify(context));
	}

	/**
	 * Une vente en cours reçue d'un autre poste de caisse (lot R18), écrite seulement si aucune vente du poste ne prend
	 * déjà la même ligne du serveur : deux onglets qui la reçoivent n'en font qu'une. Rend vrai si elle est écrite, et
	 * échoue comme addDraft() sur un id déjà donné.
	 */
	static receiveDraft(context, draft) {

		return this.run(['draft'], 'readwrite', stores => {

			const result = {added: false};
			const request = stores.draft.index('poste').getAll(this.getKey(context));

			request.onsuccess = () => {

				if(request.result.some(existing => existing.transfer === draft.transfer)) {
					return;
				}

				stores.draft.add(SellingMarketDeviceDraft.copy(draft));
				result.added = true;

			};

			return result;

		})
			.then(result => {
				this.notify(context);
				return result.added;
			});

	}

	/**
	 * Le geste fait sur la vente en cours `id`, en une seule transaction : la vente se relit, `apply()` la rend
	 * changée (`{draft}`) ou refuse (`{refused}`), et la vente changée s'écrit à la révision suivante. Un onglet qui
	 * joue son geste sur une lecture plus ancienne ne peut donc rien écraser. Rend la vente écrite, `{refused}`, ou
	 * null quand la vente n'existe plus.
	 */
	static applyDraft(context, id, apply) {

		return this.run(['draft'], 'readwrite', stores => {

			const result = {value: null};
			const request = stores.draft.get([...this.getKey(context), id]);

			request.onsuccess = () => {

				if(request.result === undefined) {
					return;
				}

				const applied = apply(SellingMarketDeviceDraft.copy(request.result));

				if(applied.refused !== undefined) {
					result.value = applied;
					return;
				}

				const draft = SellingMarketDeviceDraft.copy(applied.draft);
				draft.revision = request.result.revision + 1;

				stores.draft.put(draft);
				result.value = draft;

			};

			return result;

		})
			.then(result => {
				this.notify(context);
				return result.value;
			});

	}

	/**
	 * La clé d'envoi du paiement différé de la vente en cours `id` à la révision `revision`, en une seule
	 * transaction : celle que la vente garde déjà pour cette révision, sinon `key`, qu'elle garde alors. « Renvoyer »
	 * repart ainsi sous la clé du premier envoi, que le serveur reconnait, et une vente changée depuis en tire une
	 * autre, la même clé sous un autre contenu étant refusée. La révision ne bouge pas : la vente n'a pas changé. Rend
	 * null quand la vente n'existe plus ou n'est plus à cette révision.
	 */
	static keepNotPaidKey(context, id, revision, key) {

		return this.run(['draft'], 'readwrite', stores => {

			const result = {key: null};
			const request = stores.draft.get([...this.getKey(context), id]);

			request.onsuccess = () => {

				if(
					request.result === undefined ||
					request.result.revision !== revision
				) {
					return;
				}

				const draft = SellingMarketDeviceDraft.copy(request.result);

				if(draft.notPaid !== null && draft.notPaid.revision === revision) {
					result.key = draft.notPaid.key;
					return;
				}

				draft.notPaid = {key: key, revision: revision};

				stores.draft.put(draft);
				result.key = key;

			};

			return result;

		})
			.then(result => result.key);

	}

	/**
	 * « Supprimer la vente » : la vente en cours `id` s'efface si elle est encore à la révision montrée, relue dans la
	 * même transaction, comme pour applyDraft(). Un geste d'un autre onglet arrivé entre l'affichage et le clic garde
	 * donc la vente. Rend vrai si elle est effacée.
	 */
	static deleteDraft(context, id, revision) {

		return this.run(['draft'], 'readwrite', stores => {

			const result = {deleted: false};
			const key = [...this.getKey(context), id];
			const request = stores.draft.get(key);

			request.onsuccess = () => {

				if(
					request.result === undefined ||
					request.result.revision !== revision
				) {
					return;
				}

				stores.draft.delete(key);
				result.deleted = true;

			};

			return result;

		})
			.then(result => {
				this.notify(context);
				return result.deleted;
			});

	}

	/**
	 * Le tirage d'un numéro (« Vente payée ») : la vente scellée entre dans la file, la vente en cours s'efface et
	 * l'entrée avance d'un numéro, en une seule transaction, à condition que rien n'ait changé depuis la lecture qui a
	 * servi au sceau (`expected` : clé, numéro tiré avant, révision de la vente en cours). Rend vrai si c'est écrit.
	 */
	static draw(context, expected, sale) {

		return this.run(['service', 'draft', 'sale'], 'readwrite', stores => {

			const result = {written: false};
			const requestEntry = stores.service.get(this.getKey(context));
			const requestDraft = stores.draft.get([...this.getKey(context), expected.draft]);

			requestDraft.onsuccess = () => {

				const entry = requestEntry.result;
				const draft = requestDraft.result;

				if(
					entry === undefined ||
					entry.state !== 'open' ||
					entry.key !== expected.key ||
					entry.sequence !== expected.sequence ||
					draft === undefined ||
					draft.revision !== expected.revision
				) {
					return;
				}

				entry.sequence = sale.sequence;
				entry.chainHash = sale.sale.marketChainHash;

				stores.sale.add(sale);
				stores.draft.delete([...this.getKey(context), expected.draft]);
				stores.service.put(entry);

				result.written = true;

			};

			return result;

		})
			.then(result => {
				this.notify(context);
				return result.written;
			});

	}

	/**
	 * La correction d'une vente : l'avoir `sale` entre dans la file, la vente en cours `draft` qui la remplace naît, sauf
	 * quand la vente est seulement annulée (`draft` à null), et l'entrée avance d'un numéro, en une seule transaction, à
	 * condition que le numéro n'ait pas changé depuis le sceau (`expected` : clé, numéro tiré avant) et qu'aucun avoir ne
	 * vise déjà la vente scellée sous `expected.origin`, ce qu'un second onglet tenterait. Rend vrai si c'est écrit.
	 */
	static correct(context, expected, sale, draft) {

		return this.run(['service', 'draft', 'sale'], 'readwrite', stores => {

			const result = {written: false};
			const requestEntry = stores.service.get(this.getKey(context));
			const requestSales = stores.sale.index('key').getAll(expected.key);

			requestSales.onsuccess = () => {

				const entry = requestEntry.result;

				if(
					entry === undefined ||
					entry.state !== 'open' ||
					entry.key !== expected.key ||
					entry.sequence !== expected.sequence ||
					SellingMarketDeviceQueue.findCorrection(requestSales.result, expected.origin) !== null
				) {
					return;
				}

				entry.sequence = sale.sequence;
				entry.chainHash = sale.sale.marketChainHash;

				stores.sale.add(sale);

				if(draft !== null) {
					stores.draft.add(SellingMarketDeviceDraft.copy(draft));
				}

				stores.service.put(entry);

				result.written = true;

			};

			return result;

		})
			.then(result => {
				this.notify(context);
				return result.written;
			});

	}

	/**
	 * Efface dans `stores` l'entrée `entry`, les ventes mises de côté ou reçues de son service, les ventes en cours de
	 * son poste et l'écran de la caisse gardé pour lui, quand `SellingMarketDeviceQueue.blocksErase()` le permet :
	 * l'entrée part entière, ou reste entière. `onErased` reçoit les ventes en cours effacées. Le constat et
	 * l'effacement tiennent dans la transaction de l'appelant, pour qu'aucune vente écrite entre les deux n'échappe au
	 * constat.
	 */
	static eraseEntry(stores, entry, keepDrafts, onErased) {

		const requestSales = stores.sale.index('key').getAll(entry.key);
		const requestDrafts = stores.draft.index('poste').getAll(this.getKey(entry));

		requestDrafts.onsuccess = () => {

			const sales = requestSales.result;
			const drafts = requestDrafts.result;

			if(SellingMarketDeviceQueue.blocksErase(sales, drafts, keepDrafts)) {
				return;
			}

			sales.forEach(sale => stores.sale.delete([sale.key, sale.sequence]));
			drafts.forEach(draft => stores.draft.delete([...this.getKey(entry), draft.id]));
			stores.service.delete(this.getKey(entry));
			stores.snapshot.delete(this.getKey(entry));

			onErased(drafts);

		};

	}

	/**
	 * Le poste rendu ou déclaré fermé s'efface, avec ses mises de côté et ses ventes en cours, une fois sa file vide.
	 * Une vente refusée le retient : rien ne l'efface (décision du 18/10). Avec `keepDrafts`, une vente en
	 * cours le retient aussi : seule la caisse peut dire au vendeur celles qu'il perd. Rend `{erased, drafts}`, les
	 * ventes en cours effacées, que la caisse dit avoir perdues (SellingMarketDevice.erasePoste()).
	 */
	static erasePoste(context, key, keepDrafts = false) {

		return this.run(['service', 'draft', 'sale', 'snapshot'], 'readwrite', stores => {

			const result = {erased: false, drafts: []};
			const request = stores.service.get(this.getKey(context));

			request.onsuccess = () => {

				if(request.result !== undefined && request.result.key === key) {
					this.eraseEntry(stores, request.result, keepDrafts, drafts => {
						result.erased = true;
						result.drafts = drafts;
					});
				}

			};

			return result;

		})
			.then(result => {
				this.notify(context);
				return result;
			});

	}

	/**
	 * À la déconnexion, les postes de `user` qui n'ont plus rien à envoyer, aucune vente refusée ni aucune vente en
	 * cours s'effacent, avec leurs mises de côté. Les autres restent entiers, file et CryptoKey comprises, pour ce
	 * vendeur : une vente en cours n'a pas encore été payée, et la reconnexion la retrouve. Un poste dont la fermeture
	 * est demandée reste aussi : son rendu n'est pas arrivé au serveur, et la reprise suivante le rejoue avec la
	 * CryptoKey, qui seule le scelle (arbitrage du chef du 18/10).
	 */
	static eraseEnded(user) {

		return this.run(['service', 'draft', 'sale', 'snapshot'], 'readwrite', stores => {

			const request = stores.service.index('user').getAll(user);

			request.onsuccess = () => request.result
				.filter(entry => entry.state !== 'returning')
				.forEach(entry => this.eraseEntry(stores, entry, true, () => null));

		});

	}

	/** L'écran de la caisse gardé pour [structure, marché, utilisateur], à la version de la caisse qui l'a rendu. */
	static writeSnapshot(snapshot) {
		return this.run(['snapshot'], 'readwrite', stores => stores.snapshot.put(snapshot));
	}

	/** Les écrans gardés pour le marché `market`, de tous les utilisateurs : l'adresse de la caisse ne nomme pas la structure. */
	static getSnapshotsByMarket(market) {
		return this.run(['snapshot'], 'readonly', stores => stores.snapshot.index('market').getAll(market));
	}

	/**
	 * Vrai si un écran du marché `market` est gardé pour le dernier utilisateur vu sur l'appareil, le seul que la
	 * coquille rouvrirait (SellingMarketDeviceShell.choose()), sans lire ce qu'il montre. La clé d'un écran se lit
	 * [structure, marché, utilisateur].
	 */
	static hasContactSnapshot(market) {

		return this.run(['contact', 'snapshot'], 'readonly', stores => {

			const value = {exists: false};
			const requestContact = stores.contact.get('last');

			requestContact.onsuccess = () => {

				if(requestContact.result === undefined) {
					return;
				}

				const requestKeys = stores.snapshot.index('user').getAllKeys(requestContact.result.user);
				requestKeys.onsuccess = () => value.exists = requestKeys.result.some(key => key[1] === market);

			};

			return value;

		}).then(value => value.exists);

	}

	/**
	 * Les écrans gardés de la structure `structure`, de tous ses marchés et de tous ses utilisateurs, effacés, et le
	 * dernier contact avec eux quand aucune autre structure ne garde d'écran : seul, il ne rouvre rien. Rend vrai s'il
	 * reste l'écran d'une autre structure (SellingMarketDeviceShell.disarm()).
	 */
	static eraseStructure(structure) {

		return this.run(['snapshot', 'contact'], 'readwrite', stores => {

			const value = {others: false};
			const request = stores.snapshot.getAllKeys();

			request.onsuccess = () => {

				request.result
					.filter(key => key[0] === structure)
					.forEach(key => stores.snapshot.delete(key));

				value.others = request.result.some(key => key[0] !== structure);

				if(value.others === false) {
					stores.contact.delete('last');
				}

			};

			return value;

		}).then(value => value.others);

	}

	/** L'utilisateur que le serveur vient de voir sur cet appareil. */
	static writeContact(user) {
		return this.run(['contact'], 'readwrite', stores => stores.contact.put({user: user, contactedAt: Date.now()}, 'last'));
	}

	static readContact() {
		return this.run(['contact'], 'readonly', stores => stores.contact.get('last'))
			.then(contact => contact ?? null);
	}

	/**
	 * La déconnexion explicite de `user` : ses écrans gardés, ses ventes reçues qu'ils servaient à montrer, et le
	 * dernier contact s'il le nomme. Rien de ce qui vend ou envoie n'est touché, file, clé, CryptoKey et acte d'un
	 * ticket restant à ce vendeur pour sa reconnexion. Une vente reçue gardée pour son acte perd les noms que seul
	 * l'écran lisait (lot R7) : l'appareil partagé passe à un autre compte.
	 *
	 * Les ventes en cours et les ventes que le serveur n'a pas reçues gardent leur client, nom compris. Elles restent
	 * à ce vendeur, qui les finit, les renvoie ou les ressaisit à sa reconnexion, et le nom est ce qui lui dit à qui il
	 * vendait : il quitte l'appareil avec la vente, jamais avant elle. Une vente reçue, elle, n'a plus que son acte à
	 * envoyer, que le nom ne sert pas (arbitrage du 24/10, lot R9).
	 */
	static eraseUser(user) {

		return this.run(['snapshot', 'contact', 'sale'], 'readwrite', stores => {

			const requestSnapshots = stores.snapshot.index('user').getAllKeys(user);
			const requestSales = stores.sale.index('user').getAll(user);
			const requestContact = stores.contact.get('last');

			requestSnapshots.onsuccess = () => requestSnapshots.result.forEach(key => stores.snapshot.delete(key));

			requestSales.onsuccess = () => requestSales.result
				.filter(sale => sale.state === 'sent')
				.forEach(sale => {

					if(SellingMarketDeviceQueue.isActWaiting(sale)) {
						stores.sale.put(SellingMarketDeviceQueue.reduceSent(sale));
					} else {
						stores.sale.delete([sale.key, sale.sequence]);
					}

				});

			requestContact.onsuccess = () => {

				if(requestContact.result !== undefined && requestContact.result.user === user) {
					stores.contact.delete('last');
				}

			};

		});

	}

}
