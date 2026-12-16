/**
 * La carte que l'appareil fait passer au TPE pour la vente en cours (chantier caisse, lot L3e-b), sous drapeau. La
 * carte s'écrit sur la vente en cours (`charge`, SellingMarketDeviceDraft) : elle survit au rechargement et se reprend
 * au rendu suivant. Seuls deux états vivent dans l'onglet, une carte que le TPE n'a pas pu recevoir et un envoi dont on
 * n'a rien retrouvé : il n'y a alors plus rien à reprendre, le vendeur renvoie ou choisit un autre moyen.
 *
 * Les décisions sont des fonctions pures de SellingMarketDeviceDraft ; ici ne se tiennent que les appels au serveur
 * et l'ordre des écritures. Chaque écriture passe par SellingMarketDeviceStore.applyDraft(), qui relit la vente dans
 * sa transaction.
 */
class SellingMarketDeviceCharge {

	// Les ventes dont la carte n'a pas atteint le TPE, par id avec le TPE choisi : `unreached` quand le serveur l'a dit,
	// `silent` quand rien n'est revenu et qu'aucun envoi n'a été retrouvé
	static unreached = new Map();
	static silent = new Map();

	// Le décompte de l'attente, par id de vente : les secondes que le serveur a rendues et l'instant de leur lecture
	static remaining = new Map();

	// Les ventes en cours déjà reprises par cet onglet depuis son chargement (§4.1 du plan), et celles qu'il envoie
	// lui-même, dont il attend la réponse
	static resumed = new Set();

	// Les ventes dont la reprise attend que doCharge ne puisse plus répondre, par id avec leur minuteur
	static deferred = new Map();

	static countdown = null;

	// Les ventes dont le prestataire du TPE ne rend pas encore la carte (verdict `uncertain`), par id avec l'instant de
	// leur dernière relecture : l'écran du TPE répond plus vite que le prestataire, qui a mis sept minutes à rendre une
	// carte réussie, et une relecture toutes les deux secondes l'appellerait sans fin pendant que le vendeur regarde le TPE
	static uncertain = new Map();

	static UNCERTAIN_INTERVAL = 30000;

	// Les ventes dont la dernière relecture a rendu `uncertain` : c'est le prestataire qui ne répond pas, et non le
	// serveur ou le réseau, que `uncertain` garde aussi pour espacer les relectures
	static terminalSilent = new Set();

	// Les gestes de la carte que la marque porte (`TerminalLib::getCharge()`) : l'adresse de leur page, et les refus qui
	// disent que le TPE n'a pas reçu le montant. Sans prestataire, aucune carte ne part
	static terminal = {route: null, unreached: []};

	// Ce que « Non » fait après avoir écarté la carte trouvée, par id de vente (lot carte-libre) : `send` quand doCharge
	// l'a proposée au lieu d'envoyer au TPE, et la carte part alors au TPE ; `otherwise` quand « Autre moyen » l'a
	// retrouvée, et les moyens s'ouvrent. Sans entrée, dont une carte retrouvée par la reprise, la vente revient au vendeur
	static found = new Map();

	/**
	 * Ce que montre la vente `draft` de sa carte : la rangée d'attente (`wait`), la rangée de la carte payée (`paid`),
	 * l'un des blocs (`unreached`, `silent`, `lost`, `terminal-silent`, `failed`, `found`, `attached`), ou null.
	 * `terminal-silent` est la carte `lost` dont le prestataire ne dit rien, et le vendeur ne peut que lire l'écran du TPE.
	 */
	static getShown(draft) {

		const charge = draft.charge ?? null;

		if(charge === null) {

			if(this.unreached.has(draft.id)) {
				return 'unreached';
			}

			return this.silent.has(draft.id) ? 'silent' : null;

		}

		switch(charge.state) {

			case 'requested' :
				return (SellingMarketDeviceDraft.getRequestDelay(draft, Date.now(), SellingMarketDeviceSend.timeout) > 0) ? 'wait' : 'silent';

			case 'sent' :
				return 'wait';

			case 'lost' :
				return this.terminalSilent.has(draft.id) ? 'terminal-silent' : 'lost';

			default :
				return charge.state;

		}

	}

	/** Les noms des refus d'une réponse, que le cadriciel porte en instructions `errors` (`Instruction::errors()`). */
	static getFailNames(json) {

		return (json?.__instructions ?? [])
			.filter(([name]) => name === 'js')
			.flatMap(([, instructions]) => instructions)
			.filter(([name]) => name === 'errors')
			.flatMap(([, [errors]]) => errors)
			.map(([name]) => name);

	}

	/** Les gestes de la carte, lus sur la marque `node`, qui les porte sur chaque page de la caisse. */
	static readTerminal(node) {

		this.terminal = (node.dataset.chargeRoute === undefined) ?
			{route: null, unreached: []} :
			{route: node.dataset.chargeRoute, unreached: JSON.parse(node.dataset.chargeUnreached)};

	}

	/**
	 * Une route de la carte postée pour le poste de `context`, à l'adresse des gestes que la marque tient du prestataire
	 * (readTerminal()), et son issue : `{verdict}` pour l'envoi que rend le
	 * serveur, `{refused}` avec les noms des refus, que la chaîne d'erreur a déjà montrés, ou `{lost}` sans réponse
	 * lisible. Le nœud `node`, quand il y en a un, porte le verrou anti-double-envoi. La requête est bornée au délai
	 * d'envoi, sauf `late`, dont l'appelant lit la réponse venue après.
	 */
	static post(context, node, route, body, {late = false} = {}) {

		const query = SellingMarketDeviceSend.query(node, {late: late});

		const response = SellingMarketDeviceStore.read(context)
			.then(entry => {

				if(entry === null || entry.key === undefined || this.terminal.route === null) {
					return Promise.reject();
				}

				return query
					.url(this.terminal.route + route)
					.body({market: context.market, key: entry.key, ...body})
					.fetch();

			})
			.then(
				json => {

					SellingMarketDeviceSend.setNetwork(true);

					if(json !== null && typeof json === 'object' && json.charge !== undefined) {
						return {verdict: json.charge};
					}

					return {refused: this.getFailNames(json)};

				},
				() => {

					const failure = SellingMarketDeviceQueue.getFailure(query.status);

					SellingMarketDeviceSend.setNetwork(failure !== 'unanswered');

					return (failure === 'refused') ? {refused: []} : {lost: true};

				}
			);

		return response;

	}

	/** L'issue de `response`, ou `{lost}` au délai de l'envoi d'une vente, la réponse pouvant encore arriver. */
	static race(response) {
		const delay = new Promise(resolve => setTimeout(() => resolve({lost: true, late: true}), SellingMarketDeviceSend.timeout));
		return Promise.race([response, delay]);
	}

	/** La vente `id` écrite par `apply`, puis redessinée si l'écran la montre, et la liste avec elle. */
	static write(context, id, apply) {

		return SellingMarketDeviceStore.applyDraft(context, id, apply)
			.then(result => {

				if(result !== null && result.refused !== undefined) {
					Lime.Alert.showStaticError(SellingMarketDeviceSale.messages[result.refused]);
				}

				return SellingMarketDeviceSale.redraw(context, id).then(() => result);

			});

	}

	/**
	 * Les ids d'envoi que l'appareil porte déjà, hors de la vente `id`, et si une autre vente attend la réponse de son
	 * doCharge (`requested`), dont l'envoi n'a pas encore d'id sur l'appareil.
	 */
	static getCheckouts(context, id) {

		return SellingMarketDeviceStore.read(context)
			.then(entry => Promise.all([
				SellingMarketDeviceStore.getDrafts(context),
				(entry === null || entry.key === undefined) ? [] : SellingMarketDeviceStore.getSales(entry.key)
			]))
			.then(([drafts, sales]) => ({
				checkouts: SellingMarketDeviceDraft.getCheckouts(drafts.filter(draft => draft.id !== id), sales),
				requested: drafts.some(draft => draft.id !== id && draft.charge?.state === 'requested'),
				sales: sales
			}));

	}

	/** « Envoyer au TPE » : la carte de la vente `id` part au TPE `reader` (request()). */
	static send(context, node, id, reader) {
		return this.request(context, node, id, draft => SellingMarketDeviceDraft.requestCharge(draft, reader, SellingMarketDeviceSale.screen, Date.now()));
	}

	/** « Envoyer le reste au TPE » : le reste de la vente `id`, dont la carte est payée, part au même TPE (request()). */
	static sendRemainder(context, node, id) {
		return this.request(context, node, id, draft => SellingMarketDeviceDraft.chargeRemainder(draft, SellingMarketDeviceSale.screen, Date.now()));
	}

	/**
	 * La vente `id` passe en `requested` par le geste `apply`, puis doCharge part. Sans réponse dans le délai, la carte
	 * reste en `requested` et la vente montre que le TPE n'a pas répondu, ce que l'onglet garde si un autre efface la
	 * carte en la reprenant. Le verdict, qu'il arrive dans le délai ou après, se juge sur la vente relue
	 * (settleResponse()) : un autre onglet a pu y toucher entre-temps. Un refus tardif se lit comme dans le délai, et
	 * une réponse perdue rend la carte à la reprise (resume()).
	 */
	static request(context, node, id, apply) {

		this.unreached.delete(id);
		this.silent.delete(id);

		// Avant l'écriture, dont le rendu reprend les ventes : cet onglet attend lui-même la réponse de doCharge
		this.resumed.add(id);

		return this.write(context, id, apply)
			.then(result => {

				if(result === null || result.refused !== undefined) {
					return null;
				}

				const request = {reader: result.charge.reader, amount: result.charge.amount};

				const response = this.getExcluded(context, result)
					// Le verdict de l'envoi compte encore venu après le délai (race())
					.then(excluded => this.post(context, node, 'doCharge', {reader: request.reader, amount: request.amount / 100, excluded: excluded}, {late: true}));

				return this.race(response)
					.then(outcome => {

						if(outcome.late === true) {
							this.silent.set(id, request.reader);
							response.then(late => (late.verdict === undefined) ? this.settleSent(context, id, request, late) : this.settleResponse(context, id, request, late.verdict)).catch(() => null);
							return SellingMarketDeviceSale.redraw(context, id);
						}

						if(outcome.verdict !== undefined) {
							return this.settleResponse(context, id, request, outcome.verdict);
						}

						return this.settleSent(context, id, request, outcome);

					});

			});

	}

	/**
	 * Les envois que doCharge ne propose pas à la vente `draft` au lieu d'envoyer au TPE (lot carte-libre) : ceux que
	 * les ventes de l'appareil portent déjà, la sienne comprise, et ceux que le vendeur a dits étrangers à sa vente.
	 */
	static getExcluded(context, draft) {

		return Promise.all([SellingMarketDeviceStore.read(context), this.getCheckouts(context, draft.id)])
			.then(([entry, {checkouts}]) => [
				...checkouts,
				...SellingMarketDeviceDraft.getOwnCheckouts(draft),
				...SellingMarketDeviceStore.getDeclined(entry)
			]);

	}

	/**
	 * Le refus de doCharge, ou l'absence de réponse lisible. Personne ne répondra plus à cette carte : cet onglet cesse
	 * de l'attendre, et sa reprise la tranche au terme du délai. Un refus nommé a déjà son alerte, et la vente revient
	 * au vendeur sans autre bloc que celui du TPE injoignable.
	 */
	static settleSent(context, id, request, outcome) {

		if(outcome.lost === true) {
			this.resumed.delete(id);
			return SellingMarketDeviceSale.redraw(context, id);
		}

		this.silent.delete(id);

		const refused = SellingMarketDeviceDraft.getRefusedCharge(outcome.refused, this.terminal.unreached);

		if(refused === 'recover') {
			return this.recover(context, id, null, true);
		}

		if(refused === 'unreached') {
			this.unreached.set(id, request.reader);
		}

		return this.write(context, id, draft => SellingMarketDeviceDraft.setCharge(draft, null));

	}

	/** Le verdict de doCharge, jugé sur la vente relue et les envois que l'appareil porte. */
	static settleResponse(context, id, request, verdict) {

		return Promise.all([SellingMarketDeviceStore.readDraft(context, id), this.getCheckouts(context, id)])
			.then(([draft, {checkouts}]) => {

				switch(SellingMarketDeviceDraft.getLateCharge(draft, request, verdict, checkouts)) {

					case 'settle' :
						this.silent.delete(id);
						return this.settleVerdict(context, id, verdict);

					case 'cancel' :
						return this.post(context, null, 'doCancelCharge', {checkout: verdict.id});

				}

				return null;

			});

	}

	/** Le verdict `verdict` d'un envoi de la vente `id`, rendu par doCharge, doCheckCharge ou doCancelCharge. */
	static settleVerdict(context, id, verdict) {

		if(verdict.verdict !== 'uncertain') {
			this.uncertain.delete(id);
			this.terminalSilent.delete(id);
		}

		switch(verdict.verdict) {

			case 'sent' :
				this.remaining.set(id, {remaining: verdict.remaining, at: Date.now()});
				return this.write(context, id, draft => SellingMarketDeviceDraft.settleCharge(draft, verdict, 'sent'))
					.then(() => this.watch(context));

			case 'successful' :
				return this.settlePaid(context, id, draft => SellingMarketDeviceDraft.settleCharge(draft, verdict, 'paid'));

			// Le prestataire ne dit pas encore ce qu'est devenue la transaction : l'écran du TPE le dit au vendeur, et la carte se relit
			// tant qu'il ne l'a pas dit (watch())
			case 'uncertain' :
				this.remaining.delete(id);
				this.uncertain.set(id, Date.now());
				this.terminalSilent.add(id);
				return this.write(context, id, draft => SellingMarketDeviceDraft.settleCharge(draft, verdict, 'lost'));

			case 'failed' :
				this.remaining.delete(id);
				return this.write(context, id, draft => SellingMarketDeviceDraft.settleCharge(draft, verdict, 'failed'));

			case 'attached' :
				this.remaining.delete(id);
				return this.attach(context, id, verdict);

			// Rien n'est parti au TPE : une carte du poste passée sans vente, au même montant, attend que le vendeur dise si
			// elle est la sienne
			case 'free' :
				this.remaining.delete(id);
				this.found.set(id, 'send');
				return this.write(context, id, draft => SellingMarketDeviceDraft.settleCharge(draft, verdict, 'found'));

		}

		return null;

	}

	/**
	 * La carte de la vente `id` passée `paid` par `apply` : la vente se paie si ses règlements égalent son total, et
	 * reste ouverte sinon, la ligne de la carte figée, pour que le vendeur encaisse le reste par un autre moyen.
	 */
	static settlePaid(context, id, apply) {

		this.remaining.delete(id);

		return this.write(context, id, apply)
			.then(draft => (
				draft !== null &&
				draft.refused === undefined &&
				SellingMarketDeviceDraft.isSettled(draft)
			) ? this.pay(context, id) : null);

	}

	/**
	 * La vente `id` payée par la carte que le TPE a acceptée : la pastille court, puis la vente prend son numéro à la
	 * révision qu'elle a alors (SellingMarketDeviceSale.schedulePay()).
	 */
	static pay(context, id) {

		this.remaining.delete(id);

		return SellingMarketDeviceSale.schedulePay(context, id, null, true);

	}

	/**
	 * L'envoi déjà compté dans une vente reçue : la vente en cours s'efface quand c'est la vente scellée de sa propre
	 * file, que l'écran montre alors à sa place ; sinon elle se fige, sans jamais rendre la vente au vendeur.
	 */
	static attach(context, id, verdict) {

		return Promise.all([SellingMarketDeviceStore.readDraft(context, id), this.getCheckouts(context, id)])
			.then(([draft, {sales}]) => {

				if(draft === null) {
					return null;
				}

				if(SellingMarketDeviceDraft.getAttachedCharge(draft, verdict, sales) === 'attach') {
					return this.write(context, id, draftRead => SellingMarketDeviceDraft.settleCharge(draftRead, verdict, 'attached'));
				}

				const sale = sales.find(sale => sale.sale.payments.some(payment => payment.checkout === verdict.id));
				const shown = (SellingMarketDeviceSale.current !== null && SellingMarketDeviceSale.current.draft === id);

				return SellingMarketDeviceStore.deleteDraft(context, id, draft.revision)
					.then(() => shown ? SellingMarketDeviceSale.show(context, {sequence: sale.sequence, key: null}) : null)
					.then(() => SellingMarketDevice.render(context));

			});

	}

	/**
	 * Le dernier envoi du poste relu sans id, quand la réponse de doCharge s'est perdue : repris seul s'il attend la
	 * carte au même montant, proposé au vendeur si une carte du même montant est passée, oublié sinon, et annulé s'il
	 * attend sur le TPE sans qu'aucune vente de l'appareil ne le porte. Avec `reader`, c'est « Réessayer » : un envoi
	 * qu'on ne retrouve pas repart vers ce TPE. Avec `answered`, le serveur a refusé doCharge et l'alerte l'a dit :
	 * l'envoi oublié ne laisse pas croire que le TPE s'est tu.
	 */
	static recover(context, id, reader, answered = false) {

		return this.post(context, null, 'doCheckCharge', {})
			.then(outcome => Promise.all([SellingMarketDeviceStore.readDraft(context, id), this.getCheckouts(context, id)]).then(([draft, {checkouts, requested}]) => {

				if(draft === null || outcome.lost === true) {
					return SellingMarketDeviceSale.redraw(context, id);
				}

				const recovered = (outcome.verdict === undefined) ? 'none' : SellingMarketDeviceDraft.getRecoveredCharge(draft, outcome.verdict, checkouts, requested);

				switch(recovered) {

					case 'sent' :
						this.silent.delete(id);
						return this.settleVerdict(context, id, outcome.verdict);

					case 'found' :
						this.silent.delete(id);
						return this.write(context, id, draftRead => SellingMarketDeviceDraft.settleCharge(draftRead, outcome.verdict, 'found'));

				}

				const readerSent = reader ?? draft.charge?.reader ?? null;
				const cancelled = (recovered === 'cancel') ? this.post(context, null, 'doCancelCharge', {checkout: outcome.verdict.id}).catch(() => null) : Promise.resolve(null);
				const erased = this.write(context, id, draftRead => SellingMarketDeviceDraft.setCharge(draftRead, null));

				// L'annulation de l'envoi orphelin libère le poste : un nouvel envoi parti avant buterait encore sur `chargeSent`
				if(reader !== null) {
					return Promise.all([erased, cancelled]).then(() => this.send(context, null, id, reader));
				}

				if(
					readerSent !== null &&
					answered === false
				) {
					this.silent.set(id, readerSent);
				}

				return erased;

			}));

	}

	/**
	 * « Réessayer » : la vente sans réponse reprend d'abord l'envoi qui a pu partir, les autres renvoient le montant au
	 * même TPE.
	 */
	static retry(context, node, draft) {

		const shown = this.getShown(draft);
		const reader = draft.charge?.reader ?? this.unreached.get(draft.id) ?? this.silent.get(draft.id);

		if(shown === 'silent') {
			return this.recover(context, draft.id, reader);
		}

		this.unreached.delete(draft.id);

		return this.write(context, draft.id, draftRead => SellingMarketDeviceDraft.setCharge(draftRead, null))
			.then(() => this.send(context, node, draft.id, reader));

	}

	/**
	 * « Autre moyen » : la carte se retire et le menu des moyens s'ouvre. Sans réponse du TPE, l'envoi qui a pu partir
	 * s'annule d'abord, et son verdict se lit avant d'ouvrir les moyens (lot carte-libre) : une carte du même montant
	 * passée sur un envoi que l'appareil ne porte pas peut être celle du client, qui paierait deux fois, et le vendeur
	 * dit si elle est la sienne. Une réponse de doCharge arrivée trop tard s'annule à son tour (settleResponse()).
	 */
	static otherwise(context, draft) {

		const reader = draft.charge?.reader ?? this.silent.get(draft.id) ?? null;
		const cancelled = (this.getShown(draft) === 'silent') ? this.race(this.cancelUnknown(context, draft.id)) : Promise.resolve(null);

		this.unreached.delete(draft.id);
		this.silent.delete(draft.id);

		return Promise.all([cancelled, this.getExcluded(context, draft)])
			.then(([outcome, excluded]) => this.write(context, draft.id, draftRead => SellingMarketDeviceDraft.settleOtherwise(draftRead, reader, outcome?.verdict ?? null, excluded, SellingMarketDeviceSale.screen, Date.now())))
			.then(result => {

				if(result !== null && result.charge?.state === 'found') {
					this.found.set(draft.id, 'otherwise');
					return null;
				}

				return SellingMarketDeviceSale.payOtherwise();

			});

	}

	/**
	 * L'annulation du dernier envoi du poste, sans id, que la vente `id` a pu faire partir sans en connaitre la réponse.
	 * Elle ne part pas quand une autre vente de l'appareil a une carte en cours, dont l'envoi serait le dernier, et rend
	 * alors null. Son verdict ne s'applique jamais tel quel à la vente : l'envoi annulé n'est peut-être pas le sien, et
	 * seul le vendeur dit qu'une carte passée est la sienne (otherwise()). Une réponse de doCharge arrivée après passe
	 * par getLateCharge(), qui l'annule par son id.
	 */
	static cancelUnknown(context, id) {

		return SellingMarketDeviceStore.getDrafts(context)
			.then(drafts => SellingMarketDeviceDraft.hasChargeOpen(drafts, id) ? null : this.post(context, null, 'doCancelCharge', {}))
			.catch(() => null);

	}

	/**
	 * « Annuler l'envoi » : le vendeur sait ce qu'il fait, la carte se retire sans bloc. La carte passée entre-temps se
	 * paie, le serveur ayant le dernier mot. Avant la réponse de doCharge, la carte se retire de l'appareil d'abord, puis
	 * l'envoi s'annule sans id (cancelUnknown()).
	 */
	static cancel(context, node, draft) {

		if(SellingMarketDeviceDraft.isCharging(draft) === false) {
			return Promise.resolve(null);
		}

		if(SellingMarketDeviceDraft.isCheckout(draft.charge.checkout) === false) {

			this.unreached.delete(draft.id);
			this.silent.delete(draft.id);
			this.remaining.delete(draft.id);

			return this.write(context, draft.id, draftRead => SellingMarketDeviceDraft.setCharge(draftRead, null))
				.then(() => this.cancelUnknown(context, draft.id));

		}

		return this.post(context, node, 'doCancelCharge', {checkout: draft.charge.checkout})
			.then(outcome => {

				switch(SellingMarketDeviceDraft.getCancelOutcome(outcome.verdict ?? null)) {

					case 'settle' :
						return this.settleVerdict(context, draft.id, outcome.verdict);

					case 'erase' :
						this.remaining.delete(draft.id);
						return this.write(context, draft.id, draftRead => SellingMarketDeviceDraft.setCharge(draftRead, null));

				}

				return null;

			});

	}

	/**
	 * « Le TPE a refusé » : l'envoi s'annule pour ne pas retenir le poste jusqu'à son terme, et la vente revient au
	 * vendeur, sauf si le serveur dit que la carte est passée.
	 */
	static refuse(context, node, draft) {

		const checkout = SellingMarketDeviceDraft.getRefusedCancel(draft);
		const cancelled = (checkout === null) ? Promise.resolve({lost: true}) : this.post(context, node, 'doCancelCharge', {checkout: checkout});

		return cancelled.then(outcome => {

			const verdict = outcome.verdict ?? null;

			if(SellingMarketDeviceDraft.getRefusedOutcome(verdict) === 'pay') {
				return this.settleVerdict(context, draft.id, verdict);
			}

			this.remaining.delete(draft.id);

			return this.write(context, draft.id, draftRead => SellingMarketDeviceDraft.setCharge(draftRead, null));

		});

	}

	/** « Le TPE a accepté » et « Oui, c'est cette vente » : la carte est payée, et la vente avec elle si rien ne reste à régler. */
	static accept(context, draft) {
		return this.settlePaid(context, draft.id, draftRead => SellingMarketDeviceDraft.setCharge(draftRead, 'paid'));
	}

	/**
	 * « Non » : la carte trouvée reste libre sur le serveur, où le gérant la tranche parmi les cartes à vérifier, et le
	 * poste l'écarte, pour que doCharge ne la propose plus à aucune de ses ventes (lot carte-libre). La vente revient
	 * au vendeur, sa carte part au TPE quand doCharge avait proposé la carte trouvée au lieu de l'y envoyer, et les
	 * moyens s'ouvrent quand c'est « Autre moyen » qui l'a retrouvée.
	 */
	static reject(context, draft) {

		const next = this.found.get(draft.id) ?? null;
		const reader = draft.charge.reader;

		this.found.delete(draft.id);

		return this.decline(context, draft.charge.checkout)
			.then(() => this.write(context, draft.id, draftRead => SellingMarketDeviceDraft.setCharge(draftRead, null)))
			.then(result => {

				if(result === null || result.refused !== undefined) {
					return null;
				}

				switch(next) {

					case 'send' :
						return this.send(context, null, draft.id, reader);

					case 'otherwise' :
						return SellingMarketDeviceSale.payOtherwise();

				}

				return null;

			});

	}

	/** L'envoi `checkout` écarté pour le poste de `context`, que doCharge ne proposera plus (getExcluded()). */
	static decline(context, checkout) {

		return SellingMarketDeviceStore.read(context)
			.then(entry => (entry === null || entry.key === undefined) ? null : SellingMarketDeviceStore.decline(context, entry.key, checkout));

	}

	/**
	 * Les ventes en cours reprises au rendu, une fois par onglet : un envoi sans réponse se relit sans id, et une carte
	 * qui attend ou dont le résultat n'arrivait plus se relit (watch()). Les autres états n'appellent pas le réseau. Une
	 * carte que doCharge peut encore servir, envoyée par un autre onglet ou avant un rechargement, se reprend au terme
	 * de son délai : la relire avant l'effacerait sous la réponse.
	 */
	static resume(context, drafts) {

		const now = Date.now();

		drafts.forEach(draft => {

			// Un envoi rendu, à cet onglet ou à un autre, dit que le TPE a répondu
			if(SellingMarketDeviceDraft.isCheckout(draft.charge?.checkout)) {
				this.silent.delete(draft.id);
			}

			if(draft.charge === null || this.resumed.has(draft.id)) {
				return;
			}

			const delay = SellingMarketDeviceDraft.getRequestDelay(draft, now, SellingMarketDeviceSend.timeout);

			if(delay > 0) {

				if(this.deferred.has(draft.id) === false) {
					this.deferred.set(draft.id, setTimeout(() => {
						this.deferred.delete(draft.id);
						SellingMarketDeviceSale.redraw(context, draft.id);
					}, delay));
				}

				return;

			}

			this.resumed.add(draft.id);

			if(draft.charge.state === 'requested') {
				this.recover(context, draft.id, null).catch(() => null);
			}

		});

		if(drafts.some(draft => SellingMarketDeviceDraft.isWatched(draft))) {
			this.watch(context);
		}

	}

	/**
	 * La relecture des cartes qui attendent, toutes les deux secondes (`isDue()`), par un seul onglet, sous son verrou pris s'il est
	 * libre : les autres suivent la base. Elle s'arrête quand plus aucune carte n'attend, et relit les ventes une fois le
	 * verrou rendu : une carte envoyée entre la dernière lecture et la libération s'est vu refuser le verrou.
	 */
	static watch(context) {

		this.tick();

		navigator.locks.request(SellingMarketDeviceSend.getLockName('selling-market-device-charge-', context), {ifAvailable: true}, lock => {

			if(lock === null) {
				return false;
			}

			const step = () => new Promise(resolve => setTimeout(resolve, 2000))
				.then(() => SellingMarketDeviceStore.getDrafts(context))
				.then(drafts => {

					const waiting = drafts.filter(draft => SellingMarketDeviceDraft.isWatched(draft));

					if(waiting.length === 0) {
						return true;
					}

					return Promise.all(waiting.filter(draft => this.isDue(draft)).map(draft => this.check(context, draft))).then(step);

				});

			return step();

		})
			.then(released => released ? SellingMarketDeviceStore.getDrafts(context) : [])
			.then(drafts => drafts.some(draft => SellingMarketDeviceDraft.isWatched(draft)) ? this.watch(context) : null)
			.catch(() => null);

	}

	/** La carte de la vente `draft` est à relire : toutes les deux secondes, et toutes les trente quand le prestataire ne la rend pas encore. */
	static isDue(draft) {

		const checkedAt = this.uncertain.get(draft.id);

		return (
			checkedAt === undefined ||
			draft.charge.state !== 'lost' ||
			Date.now() - checkedAt >= this.UNCERTAIN_INTERVAL
		);

	}

	/** La carte de la vente `draft` relue par son id. Sans verdict, son résultat n'arrive plus. */
	static check(context, draft) {

		return this.race(this.post(context, null, 'doCheckCharge', {checkout: draft.charge.checkout}))
			.then(outcome => {

				if(outcome.verdict !== undefined) {
					return this.settleVerdict(context, draft.id, outcome.verdict);
				}

				// Un refus du serveur, la déconnexion comprise, ne dit rien de la carte : elle a pu passer, et seul l'écran
				// du TPE le dit au vendeur
				this.remaining.delete(draft.id);
				this.terminalSilent.delete(draft.id);

				return (draft.charge.state === 'lost') ? null : this.write(context, draft.id, draftRead => SellingMarketDeviceDraft.setCharge(draftRead, 'lost'));

			})
			.catch(() => null);

	}

	/**
	 * Le décompte de l'attente, chaque seconde, dans la rangée de la vente montrée : il n'écrit que son texte, sans
	 * redessiner la vente ni lire de géométrie.
	 */
	static tick() {

		if(this.countdown !== null) {
			return;
		}

		const write = () => {

			const current = SellingMarketDeviceSale.current;
			const container = SellingMarketDeviceSale.getContainer();

			if(this.remaining.size === 0) {
				clearInterval(this.countdown);
				this.countdown = null;
			}

			if(current === null || current.draft === undefined || container === null) {
				return;
			}

			const entry = this.remaining.get(current.draft) ?? null;

			container.qs('[data-market-device-charge-remaining]', node => {

				const seconds = (entry === null) ? 0 : Math.max(0, entry.remaining - Math.floor((Date.now() - entry.at) / 1000));

				node.textContent = (seconds > 0) ? node.dataset.marketDeviceLabel.replace('{value}', seconds) : '';

			});

		};

		this.countdown = setInterval(write, 1000);
		write();

	}

}
