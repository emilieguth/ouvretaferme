/**
 * Les envois d'un poste de caisse (chantier caisse, lot L3c-file) : sa file de ventes scellées vers doSend, en
 * série, les actes des tickets sortis après leur vente vers doTicket (lot L5b), et son rendu scellé vers doReturn.
 * La caisse (SellingMarketDevice) et la déconnexion (SellingMarketDeviceLogout) passent par ici, depuis n'importe
 * quelle page : le fichier ne pose aucun écouteur et ne lit aucun nœud. Ce que deviennent les ventes est décidé par
 * SellingMarketDeviceQueue.
 *
 * Trois verrous, suffixés par le poste : celui du poste (prise, reprise, rendu, clôture), celui du numéro (le seul
 * tirage, sans réseau) et celui de l'envoi (la file, une requête à la fois). On prend le poste puis l'envoi, le
 * numéro toujours seul : aucun autre ordre n'existe, donc aucun interblocage. Le verrou d'envoi n'est jamais tenu
 * pendant une attente, hormis l'intervalle entre deux requêtes (pace()).
 */
class SellingMarketDeviceSend {

	// Une requête sans réponse ne retient pas la file au-delà : la vente se renvoie, et le serveur rend reçue une
	// vente déjà reçue sous le même numéro et le même sceau, donc une réponse tardive ne fait jamais de doublon. Le
	// délai vient du serveur (readTimeout()), qui n'honore le jeton d'un ticket original que dans ce délai
	static sendTimeout = null;

	/**
	 * Le délai d'envoi que la page rend sur `node`, en secondes (`data-send-timeout`, MarketDeviceLib::SEND_TIMEOUT).
	 * Il se lit dans un `onrender`, qui ne lève jamais : une exception y ferait tomber tous les `onrender` suivants de
	 * la page (Element.prototype.parseRender). Une page qui ne rend pas l'attribut laisse le délai non lu, et c'est son
	 * usage qui lève, plutôt qu'un délai vide qui expirerait aussitôt et ferait passer chaque envoi pour une requête
	 * sans réponse.
	 */
	static readTimeout(node) {

		if(node.dataset.sendTimeout !== undefined) {
			this.timeout = parseInt(node.dataset.sendTimeout) * 1000;
		}

	}

	static get timeout() {

		if(this.sendTimeout === null) {
			throw new Error('SellingMarketDeviceSend : le délai d\'envoi n\'est pas lu (readTimeout())');
		}

		return this.sendTimeout;

	}

	static set timeout(timeout) {
		this.sendTimeout = timeout;
	}

	// Le prochain renvoi de chaque service, posé par chaque onglet qui lit la file : celui qui tenait le verrou peut
	// se fermer pendant l'attente
	static timers = {};

	// Ce que l'onglet fait après un renvoi parti de son minuteur, que la caisse pose pour redessiner sa marque : le
	// canal entre onglets ne revient jamais à l'onglet qui écrit, et ce fichier ne lit aucun nœud
	static onScheduled = null;

	// Ce que la dernière requête du poste a dit du réseau, que la marque montre : `offline` sans réponse de
	// l'application ou au-delà du délai, `online` dès qu'elle répond, refus et erreur du serveur compris
	static network = 'online';

	// Les postes de caisse dont une vente reçue appelle un pointage (`point` de doSend), jusqu'à leur file vidée.
	// Une indication seulement, que le serveur rejuge : perdue avec l'onglet, elle ne retarde le pointage que jusqu'à
	// la prochaine vente par carte, qui reprend tous les règlements du marché
	static points = new Set();

	static setNetwork(answered) {
		this.network = answered ? 'online' : 'offline';
	}

	// Ce que la dernière réponse lisible du serveur a dit de la session : perdue, elle ne se rétablit que par la
	// reconnexion, qui recharge la page. Sans l'offre, la caisse ne paie plus jusque-là (SellingMarketDevice.getPayRefusal())
	static disconnected = false;

	// Ce que la dernière réponse lisible du serveur a dit du rôle de vente du compte : retiré, la caisse ne paie plus
	// et la marque le dit, jusqu'à une réponse qui le dit rendu. La file part toujours, et passe une fois le rôle rendu
	static denied = false;

	// Les marchés que la dernière réponse lisible du serveur, la lecture du service comme l'envoi d'une vente, dit ne
	// plus vendre pour l'appareil, clôturés depuis un autre appareil par exemple. La caisse se relit alors sur ce que
	// le serveur rend (SellingMarketDevice.leaveSelling())
	static closedMarkets = new Set();

	/** Retient ce que la réponse `selling` du serveur dit du marché `market` : une réponse qui ne le porte pas ne dit rien. */
	static setSelling(market, selling) {

		if(selling === true) {
			this.closedMarkets.delete(market);
		} else if(selling === false) {
			this.closedMarkets.add(market);
		}

	}

	/**
	 * Vrai quand l'issue `outcome` d'un envoi dit que l'application a répondu : une réponse lisible, ou une requête
	 * rejetée dont le statut n'est pas une absence de réponse (SellingMarketDeviceQueue.getFailure()). Un délai passé
	 * n'en dit rien.
	 */
	static isAnswered(outcome) {

		if(outcome.timeout === true) {
			return false;
		}

		return ('status' in outcome) ? (SellingMarketDeviceQueue.getFailure(outcome.status) !== 'unanswered') : true;

	}

	/**
	 * Vrai quand la requête `query`, rejetée, n'a eu aucune réponse de l'application : elle vaut une coupure, et rien
	 * ne se montre. En dev, une réponse reçue mais illisible se dit en console, une sortie parasite devant le json
	 * devenant sinon une coupure muette. La route s'y nomme sans ses paramètres, qui portent la clé du poste.
	 */
	static isUnanswered(query) {

		if(SellingMarketDeviceQueue.getFailure(query.status) !== 'unanswered') {
			return false;
		}

		if(
			typeof Dev !== 'undefined' &&
			Number.isInteger(query.status)
		) {
			console.warn('Réponse illisible de '+ query.fetchUrl.split('?')[0] +' ('+ query.status +'), comptée comme une coupure');
		}

		return true;

	}

	/**
	 * Une requête de la caisse dont l'absence de réponse est prévue, et que l'appelant traite comme une coupure : la
	 * marque seule dit qu'on est hors ligne. Sans réponse de l'application, une page 502 ou celle d'un portail
	 * comprises, elle ne montre donc rien, là où Ajax.Query montre en dev le bloc d'une réponse illisible
	 * (Dev.showError()), à chaque essai de la reprise. Un refus et une erreur du serveur se montrent toujours.
	 * Elle est bornée au délai d'envoi (getBounded()), sauf `late` : l'appelant lit alors lui-même une réponse venue
	 * après son délai, qui dit seule ce qu'est devenu le geste.
	 */
	static query(node = null, {late = false} = {}) {

		const Query = late ? Ajax.Query : this.getBounded(Ajax.Query);

		const query = (node === null) ? new Query() : new Query(node);
		const renderKo = query.renderKo;

		query.renderKo = function(text) {

			if(SellingMarketDeviceSend.isUnanswered(this) === false) {
				return renderKo.call(this, text);
			}

			if(this.isWaiter) {
				this.hideWaiter();
			}

			return Promise.resolve();

		};

		return query;

	}

	// Les classes de requête bornées, une par classe du cadriciel
	static bounded = new Map();

	// Les écritures qui créent une vente attendent leur réponse au-delà du délai, comme `late` : peinte hors ligne, la
	// vente créée quand même se referait au geste suivant, et un doublon de vente coûte plus qu'une attente
	static LATE = ['/selling/market:doCreateSale', '/selling/sale:doDuplicate'];

	/**
	 * La classe de requête `parent` bornée au délai d'envoi (Ajax.Query.timeout()). Une requête qui pend retenait sans
	 * fin ce qui l'attend : le verrou du poste et la caisse prête (SellingMarketDevice.ready), le partage suivant
	 * (SellingMarketDeviceShare.run()), l'ouverture d'une vente payée et le lien qui la porte. Au délai, le navigateur
	 * l'abandonne et elle échoue comme une requête restée sans réponse, sans message : la marque seule dit la coupure.
	 * Aucune réponse tardive n'arrive donc plus, qui effacerait ce qu'un autre geste a écrit depuis.
	 */
	static getBounded(parent) {

		if(this.bounded.has(parent) === false) {

			this.bounded.set(parent, class extends parent {

				late = false;

				// La route se lit sur l'adresse donnée, avant qu'Ajax.Navigation.url() la rende absolue
				url(url) {
					this.late = SellingMarketDeviceSend.LATE.includes(url.split('?')[0]);
					return super.url(url);
				}

				fetch() {

					if(this.late === false) {
						this.timeout(SellingMarketDeviceSend.timeout);
					}

					return super.fetch();

				}

				// Le cadriciel rend le verrou du nœud de lui-même à 5 s, avant le délai (Ajax.Query.lock()). Le rendre
				// encore au délai libérerait celui d'une requête partie depuis du même nœud
				unlock() {

					if(this.expired) {
						return false;
					}

					return super.unlock();

				}

			});

		}

		return this.bounded.get(parent);

	}

	static getLockName(prefix, context) {
		return prefix + context.structure +'-'+ context.market +'-'+ context.user;
	}

	static lockPoste(context, callback) {
		return navigator.locks.request(this.getLockName('selling-market-device-', context), callback);
	}

	static lockNumber(context, callback) {
		return navigator.locks.request(this.getLockName('selling-market-device-sale-', context), callback);
	}

	/**
	 * Vide la file du service `key` autant que le réseau le permet, et rend le nombre de ventes qui attendent encore.
	 * Sans `wait`, un autre onglet qui envoie déjà garde la main, et rien ne part d'ici. `force` (le rendu, la
	 * déconnexion) ignore l'attente de la tête et s'arrête à la première vente que le serveur fait garder, sans
	 * jamais faire passer la suivante devant. `returning` (le rendu seul) dit au serveur que le poste se ferme : une
	 * carte que le prestataire ne rend pas n'y retient plus la vente au-delà de deux minutes, qui part chez le gérant.
	 */
	static flush(context, key, {wait = false, force = false, returning = false} = {}) {

		const options = wait ? {} : {ifAvailable: true};

		return navigator.locks.request(this.getLockName('selling-market-device-send-', context), options, lock => (lock === null) ? null : this.drain(context, key, force, returning))
			.then(drained => SellingMarketDeviceStore.getSales(key).then(sales => {

				// Une vente écrite par un autre onglet pendant que celui-ci relâchait le verrou n'a trouvé personne pour
				// l'envoyer, son onglet ayant trouvé le verrou pris : une relecture après la relâche la rattrape
				if(drained !== null && wait === false) {

					const next = SellingMarketDeviceQueue.getNext(sales, Date.now());

					if(next !== null && next.sale !== undefined) {
						return this.flush(context, key);
					}

				}

				this.schedule(context, key, sales);

				return SellingMarketDeviceQueue.countWaiting(sales);

			}));

	}

	/**
	 * La file envoyée vente par vente, sous le verrou d'envoi : chaque réponse fait relire la tête. Une fois la file
	 * vide, les remplacements de mode de règlement partent un par un, puis les actes des tickets sortis après leur
	 * vente, ceux de tout le poste : le ticket ferme la vente, et le serveur refuserait un remplacement venu après lui.
	 */
	static drain(context, key, force, returning) {

		const step = () => SellingMarketDeviceStore.getSales(key).then(sales => {

			const next = SellingMarketDeviceQueue.getNext(sales, Date.now(), force);

			if(next === null) {
				this.pointAfterPaid(context, key);
				return this.drainReplaces(context).then(() => this.drainTickets(context));
			}

			if(next.sale === undefined) {
				return true;
			}

			const sale = next.sale;
			const pending = SellingMarketDeviceQueue.getPending(sales, sale.sequence);

			return SellingMarketDeviceStore.updateSale({...sale, state: 'sending'})
				.then(() => this.pace())
				.then(() => this.sendSale(context, sale, pending, returning))
				.then(outcome => {

					this.setNetwork(this.isAnswered(outcome));

					if(outcome.point === true) {
						this.points.add(key);
					}

					if(outcome.disconnected !== undefined) {
						this.disconnected = outcome.disconnected;
					}

					if(outcome.denied !== undefined) {
						this.denied = outcome.denied;
					}

					this.setSelling(context.market, outcome.selling);

					const settled = SellingMarketDeviceQueue.settle(sale, outcome, Date.now());

					return SellingMarketDeviceStore.updateSale(settled).then(() => (force && settled.state === 'queued') ? true : step());

				});

		});

		return SellingMarketDeviceStore.getSales(key)
			.then(sales => Promise.all(SellingMarketDeviceQueue.recover(sales)
				.filter((sale, index) => sale.state !== sales[index].state)
				.map(sale => SellingMarketDeviceStore.updateSale(sale))))
			.then(step);

	}

	// Les envois de la file partent au plus à 5 requêtes par seconde : une longue file qui se vide d'un coup ne doit pas
	// atteindre la limite du serveur, dont le 429 retarderait toute la file
	static PACE_INTERVAL = 200;
	static pacedAt = 0;
	static paced = Promise.resolve();

	/**
	 * Résout quand la requête suivante peut partir, les appels passant l'un après l'autre : plusieurs postes peuvent
	 * vider leur file en même temps à la déconnexion. L'attente reste bornée à un intervalle, une horloge de l'appareil
	 * remise en arrière ne pouvant pas retenir la file.
	 */
	static pace() {

		this.paced = this.paced.then(() => {

			const wait = Math.min(this.PACE_INTERVAL, Math.max(0, this.pacedAt + this.PACE_INTERVAL - Date.now()));

			return new Promise(resolve => setTimeout(resolve, wait)).then(() => {
				this.pacedAt = Date.now();
			});

		});

		return this.paced;

	}

	/**
	 * Le pointage que demande le poste de caisse `key`, posté une fois quand sa file se vide. Il part sans être
	 * attendu : la lecture du prestataire peut durer, et le verrou d'envoi n'est jamais tenu pendant une attente. Son échec
	 * ne se renvoie pas, la prochaine vente par carte en redemande un. Sa réponse ne dit que le rôle de vente, et la
	 * caisse se redessine elle-même quand il change, aucun rendu n'attendant la requête.
	 */
	static pointAfterPaid(context, key) {

		if(this.points.delete(key) === false) {
			return;
		}

		const denied = this.denied;

		this.query()
			.url('/selling/marketDevice:doPointAfterPaid')
			.body({
				market: context.market,
				key: key
			})
			.fetch()
			.then(json => {

				this.denied = (json.denied === true);

				if(this.denied !== denied) {
					return SellingMarketDevice.render(context);
				}

			})
			.catch(() => null);

	}

	/**
	 * Une vente postée à doSend, et l'issue que lit SellingMarketDeviceQueue.settle(). `returning` ne part que vrai :
	 * le serveur lit la chaîne « false » comme vraie.
	 */
	static sendSale(context, sale, pending, returning = false) {

		const query = this.query();

		const response = query
			.url('/selling/marketDevice:doSend')
			.body({
				market: context.market,
				sale: JSON.stringify(SellingMarketDeviceQueue.getBody(sale, pending)),
				...(returning ? {returning: 1} : {})
			})
			.fetch()
			.then(
				json => ({verdict: json.verdict, sale: json.sale, disconnected: json.disconnected === true, denied: json.denied === true, ticket: json.ticket === true, point: json.point === true, chargeWaiting: json.chargeWaiting === true, selling: json.selling}),
				() => ({status: query.status})
			);

		// Une réponse dont le rendu échoue ne résout ni ne rejette la promesse d'Ajax.Query : le délai couvre aussi ce
		// cas
		const delay = new Promise(resolve => setTimeout(() => resolve({timeout: true}), this.timeout));

		return Promise.race([response, delay]);

	}

	/**
	 * Les actes de ticket en attente sur le poste de `context`, depuis tout onglet : la file vidée, ou la vente refusée
	 * d'un poste précédent mise de côté avec un acte que le serveur n'a pas pris (SellingMarketDeviceSale.setAsideRefused()).
	 */
	static sendTickets(context) {
		return navigator.locks.request(this.getLockName('selling-market-device-send-', context), () => this.drainTickets(context));
	}

	/**
	 * Les actes en attente du poste de `context`, sous le verrou d'envoi, par numéro : ceux du service en cours, et
	 * ceux d'un poste précédent qu'aucune entrée ne désigne plus (SellingMarketDeviceStore.keepTicket()). Un acte pris
	 * ou refusé pour de bon laisse passer le suivant ; tout autre verdict arrête la boucle, et l'acte repartira au
	 * prochain envoi, comme une vente gardée.
	 */
	static drainTickets(context) {

		return SellingMarketDeviceStore.getSalesByPoste(context).then(sales => {

			const sale = SellingMarketDeviceQueue.getNextTicket(sales);

			if(sale === null) {
				return this.drainTicketEmails(context);
			}

			return this.pace().then(() => this.sendTicket(context, sale)).then(outcome => {

				this.setNetwork(this.isAnswered(outcome));

				if(outcome.denied !== undefined) {
					this.denied = outcome.denied;
				}

				if(SellingMarketDeviceQueue.settleTicketVerdict(sale, outcome.verdict) !== sale) {
					return SellingMarketDeviceStore.writeTicketVerdict(context, sale, outcome.verdict).then(() => this.drainTickets(context));
				}

				return true;

			});

		});

	}

	/**
	 * Les demandes de ticket par e-mail en attente sur le poste de `context`, une fois partis les actes des tickets
	 * imprimés, sous le verrou d'envoi et par numéro, comme drainTickets() : une demande envoyée ou refusée pour de bon
	 * laisse passer la suivante, tout autre verdict arrête la boucle jusqu'au prochain envoi.
	 */
	static drainTicketEmails(context) {

		return SellingMarketDeviceStore.getSalesByPoste(context).then(sales => {

			const sale = SellingMarketDeviceQueue.getNextTicketEmail(sales);

			if(sale === null) {
				return true;
			}

			return this.pace().then(() => this.sendTicketEmail(context, sale)).then(outcome => {

				this.setNetwork(this.isAnswered(outcome));

				if(outcome.denied !== undefined) {
					this.denied = outcome.denied;
				}

				// Sans json, la demande attend, comme l'acte d'un ticket (settleTicketVerdict()) : un 403 tient à la session,
				// pas à la demande, et le vendeur du poste la fera partir plus tard
				const verdict = outcome.verdict ?? 'keep';

				if(SellingMarketDeviceQueue.settleTicketEmailVerdict(sale, verdict, outcome.reason ?? null, 0) !== sale) {
					return SellingMarketDeviceStore.writeTicketEmailVerdict(context, sale, verdict, outcome.reason ?? null, Date.now()).then(() => this.drainTicketEmails(context));
				}

				return true;

			});

		});

	}

	/**
	 * La demande d'e-mail de la vente `sale` postée seule à doTicketEmail, et l'issue comme sendTicket(). Elle porte
	 * l'adresse tapée, ou `customer` pour la fiche du client, que le serveur lit lui-même, et l'instant de la demande,
	 * qui lui fait reconnaitre une demande déjà envoyée dont la réponse s'est perdue.
	 */
	static sendTicketEmail(context, sale) {

		const query = this.query();

		const response = query
			.url('/selling/marketDevice:doTicketEmail')
			.body({
				market: context.market,
				key: sale.key,
				sequence: sale.sequence,
				requestedAt: sale.ticketEmail.requestedAt,
				...(sale.ticketEmail.customer ? {customer: 1} : {email: sale.ticketEmail.email})
			})
			.fetch()
			.then(
				json => ({verdict: json.verdict, reason: json.reason ?? null, disconnected: json.disconnected === true, denied: json.denied === true}),
				() => ({status: query.status})
			);

		// Une réponse dont le rendu échoue ne résout ni ne rejette la promesse d'Ajax.Query : sans délai, la demande
		// retiendrait le verrou d'envoi
		const delay = new Promise(resolve => setTimeout(() => resolve({timeout: true}), this.timeout));

		return Promise.race([response, delay]);

	}

	/**
	 * Les remplacements de mode de règlement en attente sur le poste de `context`, sous le verrou d'envoi, par numéro
	 * de vente puis dans l'ordre des gestes, comme drainTickets() : un remplacement pris ou refusé pour de bon laisse
	 * passer le suivant, tout autre verdict arrête la boucle jusqu'au prochain envoi.
	 */
	static drainReplaces(context) {

		return SellingMarketDeviceStore.getSalesByPoste(context).then(sales => {

			const sale = SellingMarketDeviceQueue.getNextReplace(sales);

			if(sale === null) {
				return true;
			}

			return this.pace().then(() => this.sendReplace(context, {key: sale.key, sequence: sale.sequence}, SellingMarketDeviceQueue.getReplacePending(sale))).then(outcome => {

				this.setNetwork(this.isAnswered(outcome));

				if(outcome.denied !== undefined) {
					this.denied = outcome.denied;
				}

				const verdict = SellingMarketDeviceQueue.getReplaceVerdict(outcome);

				if(SellingMarketDeviceQueue.settleReplaceVerdict(sale, verdict, outcome.payments ?? null) !== sale) {
					return SellingMarketDeviceStore.writeReplaceVerdict(context, sale, verdict, outcome.payments ?? null).then(() => this.drainReplaces(context));
				}

				return true;

			});

		});

	}

	/**
	 * Le remplacement `replace` posté seul à doReplacePayment, et l'issue comme sendTicket(). La cible `target` porte la
	 * clé du service et désigne la vente, par son numéro `sequence` sur ce poste ou, pour une vente que l'appareil n'a
	 * pas en mémoire (lot R19b), par son id `sale` dans le marché. Le serveur retrouve le règlement par son mode d'avant,
	 * et le sceau dit que cet appareil a fait le geste.
	 */
	static sendReplace(context, target, replace) {

		const query = this.query();

		const response = query
			.url('/selling/marketDevice:doReplacePayment')
			.body({
				market: context.market,
				...target,
				from: replace.from,
				to: replace.to,
				replacedAt: replace.replacedAt,
				replaceSeal: replace.seal
			})
			.fetch()
			.then(
				json => ({verdict: json.verdict, disconnected: json.disconnected === true, denied: json.denied === true, payments: json.payments ?? null, refusal: json.refusal ?? null}),
				() => ({status: query.status})
			);

		// Une réponse dont le rendu échoue ne résout ni ne rejette la promesse d'Ajax.Query : sans délai, l'acte
		// retiendrait le verrou d'envoi
		const delay = new Promise(resolve => setTimeout(() => resolve({timeout: true}), this.timeout));

		return Promise.race([response, delay]);

	}

	/**
	 * L'acte du ticket de la vente `sale` posté seul à doTicket : `{verdict, disconnected, denied}` pour une réponse lisible,
	 * `{status}` pour une requête rejetée, `{timeout: true}` pour un délai passé. Il ne porte que la clé, le numéro et
	 * l'acte scellé : le serveur retrouve la vente sous ce numéro, et le sceau dit que cet appareil l'a imprimée.
	 */
	static sendTicket(context, sale) {

		const query = this.query();

		const response = query
			.url('/selling/marketDevice:doTicket')
			.body({
				market: context.market,
				key: sale.key,
				sequence: sale.sequence,
				ticketSeal: sale.ticketSeal
			})
			.fetch()
			.then(
				json => ({verdict: json.verdict, disconnected: json.disconnected === true, denied: json.denied === true}),
				() => ({status: query.status})
			);

		// Une réponse dont le rendu échoue ne résout ni ne rejette la promesse d'Ajax.Query : sans délai, l'acte
		// retiendrait le verrou d'envoi
		const delay = new Promise(resolve => setTimeout(() => resolve({timeout: true}), this.timeout));

		return Promise.race([response, delay]);

	}

	/**
	 * La vente refusée `sale` postée à doSetAsideRefused, que le vendeur met de côté, et l'issue que lit
	 * SellingMarketDeviceQueue.settleSetAside(). Le corps est celui de l'envoi refusé, tel que la file le garde et que
	 * getBody() l'envoie : ni rescellé, ni reconstruit, sans quoi le serveur y lirait un sceau faux et la mettrait de
	 * côté sous SEAL_INVALID, qui ne se reprend pas. `pending` se recompte comme à l'envoi, hors du sceau. Le nœud
	 * `node` porte le verrou anti-double-envoi et reçoit les erreurs de la réponse.
	 */
	static setAsideRefused(context, node, sale, pending) {

		const query = this.query(node);

		// Ajax.Query lève sur un nœud encore verrouillé, avant toute promesse : la levée devient un rejet comme un autre
		return Promise.resolve()
			.then(() => query
				.url('/selling/marketDevice:doSetAsideRefused')
				.body({
					market: context.market,
					sale: JSON.stringify(SellingMarketDeviceQueue.getBody(sale, pending))
				})
				.fetch())
			.then(
				json => {
					this.setNetwork(true);
					// Le rôle retiré garde la vente refusée et le dit sur le geste, puis la marque le garde jusqu'au rôle rendu
					this.denied = (json.denied === true);
					return {verdict: json.verdict, sale: json.sale, ticket: json.ticket === true};
				},
				() => {
					const outcome = {status: query.status};
					this.setNetwork(this.isAnswered(outcome));
					return outcome;
				}
			);

	}

	/**
	 * Une vente en paiement différé postée à doSendNotPaid, hors de la file, et l'issue que lit
	 * SellingMarketDeviceDraft.settleNotPaid() : `{json}` pour une réponse lisible, `{status}` pour une requête
	 * rejetée. Le nœud `node` porte l'effacement des erreurs précédentes et reçoit celles de la réponse. Son verrou se
	 * relâche à cinq secondes, avant le délai de l'appelant : c'est l'écran qui garde la vente d'un second envoi.
	 */
	static sendNotPaid(context, node, content) {

		// La réponse venue après le délai de l'appelant dit seule ce qu'est devenue la vente (SellingMarketDevice.notPaid())
		const query = this.query(node, {late: true});

		// Ajax.Query lève sur un nœud encore verrouillé, avant toute promesse : la levée devient un rejet comme un autre
		return Promise.resolve()
			.then(() => query
				.url('/selling/marketDevice:doSendNotPaid')
				.body({
					market: context.market,
					sale: JSON.stringify(content)
				})
				.fetch())
			.then(
				json => ({json: json}),
				() => ({status: query.status})
			);

	}

	/** Pose le renvoi de la tête de la file à son heure, s'il y en a un à attendre. */
	static schedule(context, key, sales) {

		clearTimeout(this.timers[key]);
		delete this.timers[key];

		const next = SellingMarketDeviceQueue.getNext(sales, Date.now());

		if(next !== null && next.wait !== undefined) {
			this.timers[key] = setTimeout(() => {
				delete this.timers[key];
				this.flush(context, key)
					.then(() => this.onScheduled?.(context))
					.catch(() => null);
			}, next.wait);
		}

	}

	/**
	 * Vrai quand le poste ouvert de `context` n'est retenu que par des ventes gardées (SellingMarketDeviceQueue.isKeptOnly()).
	 * Quand des ventes gardées retiennent le poste et que d'autres attendent leur envoi, la file part d'abord, comme au
	 * rendu : le geste vient d'une page en ligne. Une vente refusée à son arrivée, ou une file qui ne part pas, rend faux.
	 */
	static flushUntilKeptOnly(context) {

		return SellingMarketDeviceStore.read(context).then(entry => {

			if(entry === null || entry.id === undefined || entry.state === 'ended') {
				return false;
			}

			return SellingMarketDeviceStore.getSales(entry.key).then(sales => {

				if(SellingMarketDeviceQueue.getBlocked(sales) !== 'kept') {
					return false;
				}

				if(SellingMarketDeviceQueue.isKeptOnly(sales)) {
					return true;
				}

				return SellingMarketDeviceStore.wake(context, entry.key)
					.then(() => this.flush(context, entry.key, {wait: true, force: true}))
					.then(() => SellingMarketDeviceStore.getSales(entry.key))
					.then(salesFlushed => SellingMarketDeviceQueue.isKeptOnly(salesFlushed));

			});

		});

	}

	/**
	 * Rend le poste depuis cet appareil, sous le verrou du poste que l'appelant tient. Rend `returned` quand le serveur
	 * l'a rendu et que l'appareil l'a oublié, `blocked` quand une vente refusée l'empêche, `kept` quand c'est une vente
	 * refusée aussi à la mise de côté (SellingMarketDeviceQueue.getBlocked()), `charging` quand une carte attend sur le
	 * TPE pour une vente en cours (Q4 A), `drafts` quand une vente en cours a un montant (lot R5), `offline` quand la
	 * file ou le rendu attendent le réseau ou la reconnexion (la fermeture reste demandée et repart à la reprise),
	 * `terminal` quand la file attend le prestataire du TPE, qui ne rend pas encore la carte d'une vente (de même,
	 * demandée et reprise),
	 * `sealFailed` quand le sceau ne se pose pas, `refused` sur un refus du serveur, que la chaîne d'erreur affiche, et
	 * `ended`, sans rien à afficher, quand un poste déjà fermé sur le serveur garde encore sa file ou sa vente refusée.
	 *
	 * Une vente refusée n'avance pas la séquence du serveur, qui refuserait le rendu : elle le bloque d'avance, et le
	 * poste reste ouvert jusqu'à ce que le vendeur la mette de côté, ou qu'un administrateur le déclare fermé. Un rendu
	 * que le serveur refuse rouvre le poste (sendReturn()).
	 *
	 * `requested` est appelé dès que la fermeture demandée est écrite, avant que la file parte. `erase` efface le poste
	 * rendu ou terminé et rend vrai s'il l'est : la caisse passe le sien, qui nomme les ventes en cours perdues, et
	 * tout autre appelant garde celui du moteur (erasePoste()).
	 */
	static returnService(context, node = null, requested = () => null, erase = (context, key) => SellingMarketDeviceSend.erasePoste(context, key)) {

		return SellingMarketDeviceStore.read(context).then(entry => {

			if(entry === null || entry.id === undefined) {
				return 'returned';
			}

			return SellingMarketDeviceStore.getSales(entry.key).then(sales => {

				// Un poste terminé est déjà fermé sur le serveur, qui refuserait son rendu : l'appareil l'oublie une fois
				// sa file partie, et rien n'est à demander à personne, pas même pour une vente refusée
				if(entry.state === 'ended') {
					return erase(context, entry.key).then(erased => erased ? 'returned' : 'ended');
				}

				const blocked = SellingMarketDeviceQueue.getBlocked(sales);

				if(blocked !== null) {
					return blocked;
				}

				// La carte qui attend et les ventes en cours se jugent avant que le tirage se ferme : elles doivent encore
				// pouvoir se payer, et le poste effacé les emporterait
				return SellingMarketDeviceStore.getDrafts(context).then(drafts => {

					if(drafts.some(draft => SellingMarketDeviceDraft.isCharging(draft))) {
						return 'charging';
					}

					if(drafts.some(draft => SellingMarketDeviceDraft.isUnfinished(draft))) {
						return 'drafts';
					}

					return this.closeReturn(context, entry, node, requested, erase);

				});

			});

		});

	}

	/**
	 * L'effacement du poste rendu ou terminé hors de la caisse, au garde de la déconnexion : une vente en cours le
	 * retient, comme dans eraseEnded(), puisque seule la caisse peut dire au vendeur celles qu'il emporterait (lot R5).
	 * Rend vrai si le poste est effacé.
	 */
	static erasePoste(context, key) {
		return SellingMarketDeviceStore.erasePoste(context, key, true).then(result => result.erased);
	}

	/** La suite de returnService(), une fois le poste rendable : le tirage fermé, la file vidée, puis le rendu scellé. */
	static closeReturn(context, entry, node, requested, erase) {

		// Le tirage se ferme ici : une vente payée ensuite dans un autre onglet n'entre plus dans la file
		return SellingMarketDeviceStore.setState(context, entry.key, 'returning')
			.then(() => requested())
			.then(() => SellingMarketDeviceStore.wake(context, entry.key))
			.then(() => this.flush(context, entry.key, {wait: true, force: true, returning: true}))
			.then(() => SellingMarketDeviceStore.getSales(entry.key))
			.then(sales => {

				const blocked = SellingMarketDeviceQueue.getBlocked(sales);

				if(blocked !== null) {
					return SellingMarketDeviceStore.setState(context, entry.key, 'open').then(() => blocked);
				}

				if(SellingMarketDeviceQueue.getChargeWaiting(sales) !== null) {
					return 'terminal';
				}

				if(sales.some(sale => SellingMarketDeviceQueue.isWaiting(sale))) {
					return 'offline';
				}

				return SellingMarketDeviceStore.read(context).then(entryReturning => (entryReturning === null || entryReturning.key !== entry.key) ? 'returned' : this.sendReturn(entryReturning, node, erase));

			});

	}

	/**
	 * Le rendu scellé de `entry`, dont la file est vide : le numéro déclaré est le dernier tiré par l'appareil. Un
	 * refus du serveur, passé par la chaîne d'erreur, rouvre le poste, marqué `returnRefused` : le vendeur continue
	 * d'encaisser et ferme de nouveau, alors qu'une fermeture demandée retiendrait le tirage, et se renverrait à chaque
	 * reprise pour le même refus. Un refus du droit (`denied`) est marqué `returnDenied` en plus : le vendeur a perdu
	 * le rôle de vente, et ni encaisser ni refermer ne lui est plus ouvert. L'alerte de la chaîne d'erreur s'efface,
	 * la marque garde le refus. Une réponse lisible qui ne rend pas le poste et un 4xx sont des refus : ils se
	 * renverraient sans fin. Une session perdue laisse le rendu demandé, pour repartir à la reprise : la réponse porte
	 * alors `disconnected`, que la marque garde jusqu'à la reconnexion. L'absence de réponse de l'application et un
	 * 5xx le laissent demandé aussi, le serveur n'ayant rien jugé (SellingMarketDeviceQueue.getFailure()).
	 */
	static sendReturn(entry, node, erase) {

		const refuse = (denied = false) => SellingMarketDeviceStore.setState(entry, entry.key, 'open', {returnRefused: true, returnDenied: denied}).then(() => 'refused');

		return SellingMarketDeviceSeal.sealReturn(entry.cryptoKey, entry.key, entry.id, entry.sequence)
			.then(seal => {

				// Bornée au délai d'envoi, la requête ne rend plus une réponse venue après : le verrou du poste est rendu, et
				// un rendu rejoué depuis a pu laisser l'entrée terminée, que cette réponse rouvrirait. Un rendu rejoué se
				// rend tel quel par le serveur (MarketDeviceLib::writeReturn()) : le rendu sans réponse se relance sans risque
				const query = this.query(node);

				return query
					.url('/selling/marketDevice:doReturn')
					.body({
						id: entry.id,
						sequence: entry.sequence,
						pending: 0,
						seal: seal
					})
					.fetch()
					.then(json => {

						this.setNetwork(true);

						if(json.disconnected === true) {
							return SellingMarketDeviceStore.setState(entry, entry.key, 'returning', {disconnected: true}).then(() => 'offline');
						}

						// Un acte de ticket qui n'est pas parti retient l'effacement : le poste rendu reste terminé sur
						// l'appareil, sans CryptoKey, le temps que l'acte parte, et une reprise ne renvoie pas son rendu
						if(
							json.service !== undefined &&
							json.service.status === 'returned'
						) {
							return erase(entry, entry.key)
								.then(erased => erased ? null : SellingMarketDeviceStore.setState(entry, entry.key, 'ended'))
								.then(() => 'returned');
						}

						return refuse(json.denied === true);

					}, () => {

						const failure = SellingMarketDeviceQueue.getFailure(query.status);

						this.setNetwork(failure !== 'unanswered');

						return (failure === 'refused') ? refuse() : 'offline';

					});

			}, () => 'sealFailed');

	}

}
