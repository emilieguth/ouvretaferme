/**
 * L'écran de vente de l'appareil (chantier caisse, lot L3c-vente), sous drapeau : la vente en cours que l'appareil
 * garde, dessinée depuis les gabarits que la page de la caisse a rendus, et les ventes de l'appareil dans la liste
 * des ventes.
 *
 * Rien ici ne fabrique de markup : chaque dessin clone le gabarit de la vente, retire les blocs que l'état de la vente
 * ne montre pas et écrit les valeurs par `textContent`. Les blocs se retirent plutôt que de se cacher, la feuille de
 * la caisse lisant la présence de certains d'entre eux (`:has(.market-item-sold)`).
 *
 * Chaque geste est une valeur, que SellingMarketDeviceStore.applyDraft() joue dans une transaction sur la vente
 * relue (SellingMarketDeviceDraft.apply()), puis la vente se redessine depuis ce qui est écrit. Les clics et les
 * envois arrivent par les deux écouteurs de SellingMarketDevice, qui ne confient ici que ce qui nait dans la vente
 * dessinée, ses menus, son panneau de remise ou les lignes de l'appareil dans la liste.
 *
 * Les gabarits de la vente ne sont que sur l'écran de la caisse : ailleurs, ouvrir une vente de l'appareil mène à cet
 * écran, qui la nomme dans son adresse (`draft`, ou `sequence` pour une vente payée).
 *
 * Le paiement différé part sur le moment, hors de la file (SellingMarketDevice.notPaid()) : pendant l'envoi, la
 * vente se fige, et une vente dont l'envoi n'a pas eu de réponse montre ce qui reste à faire, la renvoyer ou
 * l'encaisser autrement. Ces deux états vivent dans l'onglet qui envoie, jamais dans la base : un rechargement les
 * oublie, et la vente revient telle que l'appareil la garde.
 */
class SellingMarketDeviceSale {

	// Ce que la page de la caisse a rendu pour calculer et juger la vente en cours, lu une fois par écran
	static screen = null;
	static messages = {};
	static labels = {};

	// « Annuler » reste ce temps à la place de « Vente payée », avant que la vente prenne son numéro
	static PAY_DELAY = 3000;

	// Les ventes payées qui n'ont pas encore leur numéro, par id : le jeton que partagent le minuteur et « Annuler »,
	// jamais l'état de l'écran, et la carte qui la paie. Le jeton tombe dès que SellingMarketDevice.pay() part, et
	// « Annuler » ne peut plus rien ; la vente reste payée à l'écran et dans la liste jusqu'à l'issue du numéro
	static paying = new Map();

	// La vente montrée, `{draft}` ou `{sequence, key}`, et ce que montre son dessin, pour ne le refaire que si elle a
	// changé. `key` est la clé du service d'une vente refusée sur un poste précédent, et null pour le poste en cours
	static current = null;
	static view = null;

	// Les ventes payées de l'appareil que la liste montrait : l'une qui la quitte a été reçue, et la liste du serveur
	// la porte désormais
	static listed = null;

	// Les ventes en cours dont le différé attend sa réponse, par id, et celles dont le différé n'en a pas eu, par id
	// avec la révision envoyée
	static sending = new Set();
	static lost = new Map();

	// Les ventes en cours, par id, qui suivent un avoir que le serveur a refusé ou mis de côté, relues à chaque liste :
	// « Vente payée » s'y grise avec le message, avant que le client paie (SellingMarketDeviceQueue.isCorrectionRefused())
	static correctionsRefused = new Set();

	// Le client que la recherche du panneau a rendu, gardé pour que l'enregistrement le joue sans réseau
	static chosen = null;

	// Les ventes en cours du poste au dernier rendu de la liste, dont la carte de l'une grise celle des autres
	static drafts = [];

	// Chaque ouverture qui attend la reprise prend un numéro, et seule la dernière s'ouvre : la vente choisie dans la
	// liste pendant la reprise l'emporte sur celle que l'adresse nommait
	static opening = 0;

	// Vrai pendant l'envoi d'un remplacement sur une vente que l'appareil n'a pas en mémoire (replaceSalePayment())
	static replacingSale = false;

	// La correction que la confirmation ouverte attend, et l'écriture de l'avoir en cours
	static correctOpened = null;
	static correcting = false;

	// La vente reçue qui quitte l'historique (closeReceived()), ou null
	static receivedClosing = null;

	// La dernière lecture d'une vente reçue demandée par une ligne (showReceived())
	static receivedReading = Promise.resolve();

	static getScreen() {
		return document.getElementById('market-device-screen');
	}

	static getContainer() {
		return document.getElementById('market-device-sale');
	}

	/**
	 * La vente que le serveur a reçue, ou la vente en cours d'un autre poste, ouverte à côté de l'écran de la caisse
	 * (showReceived()), ou null.
	 */
	static getReceived() {
		return document.getElementById('market-device-received');
	}

	/**
	 * Posé en onrender sur l'écran, rejoué à chaque rendu de la caisse : il ne lève jamais, une exception y ferait
	 * tomber tous les onrender suivants de la page. La vente que nomme l'adresse s'ouvre une fois la reprise rendue.
	 */
	static wakeup() {

		try {

			const node = this.getScreen();
			const context = SellingMarketDevice.getContext();

			this.screen = JSON.parse(node.dataset.marketDeviceScreen);
			this.messages = JSON.parse(node.dataset.marketDeviceMessages);
			this.labels = JSON.parse(node.dataset.marketDeviceLabels);
			this.current = null;
			this.view = null;

			const search = new URLSearchParams(location.search);
			let target = null;

			if(search.has('draft')) {
				target = {draft: parseInt(search.get('draft'))};
			} else if(search.has('sequence')) {
				target = {sequence: parseInt(search.get('sequence')), key: search.get('key')};
			}

			if(context === null || target === null) {
				return;
			}

			this.showWhenReady(context, target);

			// La vente se dessine telle que l'appareil la montrait, dans la tâche où la page se pose ou, au premier
			// chargement, dès la lecture de sa base, en attendant d'être relue : sans quoi l'accueil du serveur se
			// peindrait le temps de l'aller-retour
			if(this.drawRemembered(context, target) === false) {

				SellingMarketDevice.painted
					.then(() => {
						if(node.isConnected && this.current === null) {
							this.drawRemembered(context, target);
						}
					})
					.catch(() => null);

			}

		} catch(error) {
			return;
		}

	}

	/**
	 * La vente `target` dessinée depuis ce que la caisse montrait au dernier rendu du poste de `context`, en attendant
	 * que open() la relise : jusque-là elle n'accepte aucun geste (`remembered`). Une vente que le calcul refuse attend
	 * la relecture, qui dit pourquoi. Rend faux quand rien ne se dessine.
	 */
	static drawRemembered(context, target) {

		const data = SellingMarketDevice.getRemembered(context);
		const view = (data === null) ? null : this.getRememberedView(data, target);

		if(
			view === null ||
			SellingMarketDeviceDraft.calculate(view, this.screen).refused !== undefined
		) {
			return false;
		}

		this.current = target;
		this.draw({...view, remembered: true});
		this.select();

		return true;

	}

	/** La vente `target` parmi ce que la caisse a gardé en mémoire (`data`), cherchée comme read() la cherche dans la base. */
	static getRememberedView(data, target) {

		if(target.draft !== undefined) {

			const draft = data.drafts.find(draft => draft.id === target.draft) ?? null;

			return (draft === null) ? null : this.getOpenedView(draft);

		}

		const sales = (target.key === null) ? data.sales : data.previous.filter(sale => sale.key === target.key);
		const sale = sales.find(sale => sale.sequence === target.sequence) ?? null;

		return (sale === null) ? null : this.getSealedView(sale, this.getPoste(data.entry, target.key), sales);

	}

	/**
	 * La vente `target` montrée une fois la reprise rendue, puis la liste redessinée, sauf si une ouverture plus récente
	 * attend aussi ou si le vendeur a quitté la page entre-temps : avant la relecture, la page ne montre que ce que la
	 * caisse avait en mémoire, qui n'autorise aucun geste.
	 */
	static showWhenReady(context, target) {

		const opening = ++this.opening;
		const mark = SellingMarketDevice.getMark();

		return SellingMarketDevice.ready
			.then(() => {

				if(
					opening !== this.opening ||
					mark === null ||
					mark.isConnected === false
				) {
					return null;
				}

				return this.show(context, target).then(() => SellingMarketDevice.render(context));

			})
			.catch(() => null);

	}

	/** « Nouvelle vente » : une vente en cours neuve, sous un id que le poste n'a pas encore donné. */
	static create(context) {

		const attempt = (id, remaining) => SellingMarketDeviceStore.addDraft(context, SellingMarketDeviceDraft.create(context, id, SellingMarketDeviceQueue.getSoldAt(new Date())))
			.then(() => id, error => (remaining > 0) ? attempt(id + 1, remaining - 1) : Promise.reject(error));

		SellingMarketDevice.probe(context);

		return attempt(Date.now(), 3)
			.then(id => this.show(context, {draft: id}))
			.then(() => SellingMarketDevice.render(context));

	}

	/**
	 * La vente `target` ouverte sur cet écran, à la place de la vente reçue qu'il montrait, ou l'écran de la caisse qui la
	 * nomme quand la page n'en a pas les gabarits.
	 */
	static show(context, target) {

		if(this.getScreen() !== null) {
			return this.open(context, target, {leave: true});
		}

		const search = new URLSearchParams((target.draft !== undefined) ? {draft: target.draft} : {sequence: target.sequence});

		if(target.key !== undefined && target.key !== null) {
			search.set('key', target.key);
		}

		return SellingMarketDevice.navigate(SellingMarketDevice.getMark().dataset.marketUrl +'?'+ search.toString());

	}

	/**
	 * La vente `target` dessinée sur l'écran. Seul le geste du vendeur quitte la vente reçue montrée à côté (`leave`) :
	 * ce que la caisse rouvre d'elle-même, une vente payée sous son numéro ou rendue par le TPE, se dessine dessous,
	 * cachée, et l'adresse attend le retour à l'écran (leaveReceived()). Elle se quitte une fois la vente lue, pour que
	 * l'écran ne montre pas entre-temps la vente qu'il cachait.
	 */
	static open(context, target, {leave = false} = {}) {

		return this.read(context, target).then(view => leave ? this.closeReceived().then(() => view) : view).then(view => {

			if(view === null) {
				this.close();
				return;
			}

			this.current = target;

			if(this.getReceived() === null) {
				this.writeAddress(target);
			}

			// Ouvrir une vente est un geste : le solde qu'une lecture en échec a laissé inconnu se relit pour sa carte
			SellingMarketDeviceWallet.retryCustomers();

			if(target.draft !== undefined) {
				SellingMarketDeviceWallet.followCustomer(view);
			}

			this.draw(view);
			this.select();

			// La lecture du solde pour la carte ne retient pas l'ouverture : ce qui suit open() n'attend pas le réseau
			if(target.draft === undefined) {
				SellingMarketDeviceWallet.readCustomer(context, this.getContainer(), view);
				return;
			}

			// Le crédit ou l'activation de la cagnotte enregistré au bureau recharge la page, et le panneau s'en va sans dire
			// sa fermeture (SellingMarketDeviceWallet.refreshShown())
			const opened = SellingMarketDeviceWallet.stale.has(view.id) ?
				SellingMarketDeviceWallet.refresh(context, this.getContainer(), view) :
				SellingMarketDeviceWallet.restore(context, this.getContainer(), view);

			opened.then(() => SellingMarketDeviceWallet.readCustomer(context, this.getContainer(), view)).catch(() => null);

			return opened;

		});

	}

	/** L'adresse de l'écran nomme la vente `target` qu'il montre, ou aucune pour null. */
	static writeAddress(target) {

		if(target === null) {
			history.removeArgument('draft');
			history.removeArgument('sequence');
		} else if(target.draft !== undefined) {
			history.removeArgument('sequence');
			history.removeArgument('key');
			history.updateArgument('draft', target.draft);
		} else {
			history.removeArgument('draft');
			history.updateArgument('sequence', target.sequence);

			if(target.key === null) {
				history.removeArgument('key');
			} else {
				history.updateArgument('key', target.key);
			}

		}

	}

	/** La vente `target` telle que l'appareil la garde, en cours ou payée, ou null quand il ne la garde plus. */
	static read(context, target) {

		if(target.draft !== undefined) {
			return SellingMarketDeviceStore.readDraft(context, target.draft).then(draft => (draft === null) ? null : this.getOpenedView(draft));
		}

		return Promise.all([
			SellingMarketDeviceStore.read(context),
			this.readSales(context, target.key)
		]).then(([entry, sales]) => {

			const sale = sales.find(sale => sale.sequence === target.sequence) ?? null;

			return (sale === null) ? null : this.getSealedView(sale, this.getPoste(entry, target.key), sales);

		});

	}

	/**
	 * Les ventes parmi lesquelles se cherche une vente payée : celles du poste en cours pour une clé null, et sinon les
	 * ventes refusées des postes précédents de ce vendeur sur ce marché sous cette clé, les seules que la liste montre
	 * d'eux (SellingMarketDeviceStore.getRefusedByPoste()). Une clé lue dans l'adresse ne mène ainsi à rien d'autre.
	 */
	static readSales(context, key) {

		return SellingMarketDeviceStore.read(context).then(entry => {

			const keyCurrent = (entry === null || entry.state === 'taking') ? null : entry.key;

			if(key === null) {
				return (keyCurrent === null) ? [] : SellingMarketDeviceStore.getSales(keyCurrent);
			}

			return SellingMarketDeviceStore.getRefusedByPoste(context, keyCurrent).then(sales => sales.filter(sale => sale.key === key));

		});

	}

	/**
	 * L'id sur le serveur du poste de l'entrée `entry`, pour une vente cherchée sous la clé `key` : celui du poste de
	 * l'appareil pour une clé null, et null pour un poste précédent, dont l'appareil ne garde pas l'id.
	 */
	static getPoste(entry, key) {
		return (key === null && entry !== null && entry.state !== 'taking') ? entry.id : null;
	}

	/** La vente en cours `draft` telle qu'elle s'ouvre : payée, en lecture seule, tant qu'elle attend son numéro. */
	static getOpenedView(draft) {

		const paying = this.paying.get(draft.id);

		return (paying === undefined) ? this.getDraftView(draft) : (this.getPayingView(draft, paying.card) ?? this.getDraftView(draft));

	}

	/**
	 * La vente en cours `draft` payée, dessinée comme la vente payée qu'elle va devenir, depuis ce que
	 * SellingMarketDevice.pay() en scellera, et sans autre geste que « Annuler » et son ticket tant qu'elle n'a pas son
	 * numéro (`paying`) : le ticket ne s'imprime que d'une vente numérotée, et le demander la numérote aussitôt
	 * (settleNow()). Null quand le sceau la refuserait, ce que son issue dira.
	 */
	static getPayingView(draft, card) {

		const charged = (card || draft.charge?.state === 'paid');
		const paid = charged ? SellingMarketDeviceDraft.payCharge(draft, this.screen) : {draft: draft};

		if(paid.refused !== undefined) {
			return null;
		}

		const prepared = SellingMarketDeviceDraft.prepare(paid.draft, this.screen);

		if(prepared.refused !== undefined) {
			return null;
		}

		return {
			...this.getDraftView(paid.draft),
			items: prepared.items,
			payments: prepared.payments,
			sealed: true,
			paying: true,
			state: 'queued',
			poste: null,
			ticket: false,
			ticketEmail: null,
			ticketEmailAccept: true,
			refused: false,
			refusedKept: false,
			readerNames: SellingMarketDeviceDraft.getReaderNames(draft, this.screen, charged),
			setAside: false,
			canceled: false
		};

	}

	static getDraftView(draft) {
		// Une vente en cours écrite avant que l'appareil ne connaisse la grille n'en porte pas
		return {...draft, grid: draft.grid ?? {}, sealed: false, refused: false, replace: false, replaceClosed: false};
	}

	/**
	 * Une vente payée se montre comme une vente en cours, en lecture seule, depuis ce qu'elle a scellé. Seules celles
	 * que la liste montre s'ouvrent, la vente mise de côté comprise : le vendeur y lit qu'elle attend un administrateur.
	 * `poste` est l'id du poste sur le serveur, que le ticket imprime avec le numéro de la vente, et null pour une vente
	 * d'un poste précédent. Seul le poste en cours scelle le remplacement d'un mode de règlement (`replace`), sous la
	 * clé de son service, et dit qu'un ticket sorti l'a fermé (`replaceClosed`), comme une correction ferme son origine et
	 * elle-même. `sales` sont les ventes voisines, où se lit l'avoir qui corrige celle-ci.
	 */
	static getSealedView(sale, poste = null, sales = []) {

		if(['queued', 'sending', 'refused', 'setAside', 'sent'].includes(sale.state) === false) {
			return null;
		}

		const corrected = SellingMarketDeviceQueue.isCorrected(sales, sale.sale.marketSeal);
		const correction = SellingMarketDeviceQueue.isCorrection(sale);

		return {
			key: sale.key,
			sequence: sale.sequence,
			seal: sale.sale.marketSeal,
			saleId: sale.saleId,
			poste: poste,
			// Un ticket demandé par e-mail ferme la vente comme un ticket imprimé
			ticket: SellingMarketDeviceQueue.isTicketIssued(sale),
			ticketEmail: sale.ticketEmail ?? null,
			ticketEmailAccept: SellingMarketDeviceQueue.acceptTicketEmail(sale),
			state: sale.state,
			createdAt: SellingMarketDeviceQueue.getCreatedAt(sale),
			// Une vente mise en file avant que l'appareil ne connaisse le client n'en porte ni l'id ni le nom
			customer: sale.sale.customer ?? null,
			customerName: sale.customerName ?? null,
			customerEmail: (sale.customerEmail === true),
			// Hors du sceau et de la file : SellingMarketDeviceWallet.hasCustomerWallet() le déduit, ou ne le sait pas
			customerWallet: null,
			// Une vente payée se lit aux prix de ses lignes : ses tuiles non vendues restent au prix du marché
			grid: {},
			discountPercent: sale.sale.discountPercent,
			discountValue: sale.sale.discountValue,
			round: sale.sale.round,
			items: sale.sale.items,
			payments: SellingMarketDeviceQueue.getPayments(sale),
			sealed: true,
			replace: (poste !== null && corrected === false && correction === false && SellingMarketDeviceQueue.acceptReplace(sale)),
			replaceClosed: (poste !== null && corrected === false && correction === false && SellingMarketDeviceQueue.isReplaceable(sale) && SellingMarketDeviceQueue.isTicketPrinted(sale)),
			corrected: corrected,
			correction: correction,
			correct: (poste !== null && SellingMarketDeviceQueue.acceptCorrect(sale, sales)),
			refused: (sale.state === 'refused'),
			refusedKept: (sale.refusedKept === true),
			// Le nom du TPE de chaque carte se garde hors du sceau, sur l'entrée de la file (SellingMarketDeviceQueue.create()).
			// Une ligne écrite avant le lot R16b ne porte qu'une carte, nommée par `readerName`
			readerNames: sale.readerNames ?? Object.fromEntries(sale.sale.payments
				.filter(payment => payment.checkout !== undefined)
				.map(payment => [payment.checkout, sale.readerName ?? null])),
			setAside: (sale.state === 'setAside'),
			canceled: SellingMarketDeviceQueue.isCanceled(sale)
		};

	}

	/** La vente de l'appareil fermée. Sous une vente reçue, l'accueil et l'adresse attendent le retour à l'écran (leaveReceived()). */
	static close() {

		const container = this.getContainer();
		const received = (this.getReceived() !== null);

		if(container !== null) {
			container.remove();
		}

		if(this.current !== null && received === false) {
			this.writeAddress(null);
		}

		this.current = null;
		this.view = null;

		this.select();

		if(received === false) {
			document.qsa('.market-default', node => node.classList.remove('hide'));
		}

	}

	/**
	 * La vente `view` dessinée à la place de l'accueil de la caisse. Le gabarit se reclone entier à chaque dessin : un
	 * menu ouvert, le pavé et le rendu de monnaie se referment, comme l'écran en ligne les referme en se rechargeant.
	 */
	static draw(view) {

		const calculated = SellingMarketDeviceDraft.calculate(view, this.screen);

		if(calculated.refused !== undefined) {
			this.close();
			Lime.Alert.showStaticError(this.messages[calculated.refused]);
			return;
		}

		SellingMarketDevice.purgeDropdown();

		const screen = this.getScreen();
		const wrapper = document.createElement('div');
		wrapper.appendChild(screen.qs('template[data-market-device-template="sale"]').content.cloneNode(true));

		const total = calculated.priceIncludingVat;
		const lines = new Map(view.items.map(item => [item.parent, item]));
		const used = view.payments.map(payment => payment.method);

		// La remise montrée est celle que le calcul rend et que la vente emporte, arrondi compris, comme l'écran en ligne
		// qui lit la remise écrite sur la vente
		const discountValue = calculated.discountValue;

		// Une vente dont le différé attend sa réponse se fige : ni geste, ni règlement, ni arrondi. Une vente qui part à
		// un autre poste de caisse aussi, mais garde ses règlements sous les yeux (lot R18)
		const transferring = (view.sealed === false && SellingMarketDeviceDraft.isTransferring(view));
		const sending = (view.sealed === false && (this.sending.has(view.id) || transferring));

		// Une vente dont la carte attend un geste du vendeur se fige entière (SellingMarketDeviceDraft.isFrozen()). Une carte
		// envoyée ou payée, ou une ligne déjà payée au TPE, ne fige que ce qui changerait son montant, et laisse les
		// autres règlements modifiables (SellingMarketDeviceDraft.isLocked())
		const frozenCharge = (view.sealed === false && sending === false && SellingMarketDeviceDraft.isFrozen(view));
		const lockedCharge = (view.sealed === false && sending === false && SellingMarketDeviceDraft.isLocked(view));
		const lockedCard = (lockedCharge && SellingMarketDeviceDraft.isChargeLocked(view));
		const wallet = (view.sealed || sending) ? null : SellingMarketDeviceWallet.getShown(view);
		const walletPayment = (view.sealed || sending) ? null : SellingMarketDeviceDraft.getWalletPayment(view, this.screen);
		const charge = (view.sealed || sending) ? null : SellingMarketDeviceCharge.getShown(view);
		const cardPayment = (view.sealed || this.screen.card.method === null) ? null : SellingMarketDeviceDraft.getCardPayment(view, this.screen);

		const states = new Set([
			view.sealed ? 'sealed' : (sending ? (transferring ? 'transfer-pending' : 'sending') : (frozenCharge ? 'frozen' : (lockedCharge ? 'locked' : 'draft'))),
			(view.discountPercent > 0 || discountValue > 0) ? 'discount' : 'discount-none',
			(view.correction === true) ? 'title-correction' : 'title-sale'
		]);

		if(lockedCharge) {
			states.add(SellingMarketDeviceDraft.isCharging(view) ? 'locked-charging' : 'locked-paid');
		}

		const payment = SellingMarketDeviceDraft.getPayment(view, total, this.screen);

		this.getPayStates(view, payment, sending, frozenCharge).forEach(state => states.add(state));

		// « Annuler » tient la place de « Vente payée » jusqu'au départ du numéro, qui fait tomber le jeton (settlePay())
		if(view.paying === true && (this.paying.get(view.id)?.token ?? null) !== null) {
			states.add('pay-undo');
		}

		// Le paiement différé part au serveur sur le moment (SellingMarketDevice.notPaid()) : sans réseau, il se grise
		if(frozenCharge || lockedCharge) {
			states.add('not-paid-charge');
		} else if(view.sealed === false && sending === false && SellingMarketDeviceDraft.hasWallet(view, this.screen)) {
			states.add('not-paid-wallet');
		} else if(SellingMarketDeviceSend.network === 'offline') {
			states.add('not-paid-offline');
		} else {
			states.add((view.customer === null) ? 'not-paid-customer-none' : 'not-paid');
		}

		// La cagnotte ne compte parmi les moyens restants que pour un client qui en a une
		const methodsOffered = this.screen.methods.filter(method => method !== this.screen.wallet || view.customerWallet === true).length;

		if(sending) {
			states.add(transferring ? 'transfer-pending' : 'sending');
		} else if(frozenCharge) {
			states.add('frozen');
		} else if(lockedCharge) {

			if(view.payments.length < methodsOffered) {
				states.add('payment-add');
			}

		} else if(view.sealed === false) {

			this.getEditStates(view).forEach(state => states.add(state));

			if(view.payments.length === 0) {
				states.add('payment-none');
			} else if(view.payments.length < methodsOffered && wallet === null) {
				states.add('payment-add');
			}

		} else if(view.payments.length === 0) {
			states.add('payment-sealed-none');
		}

		if(view.sealed) {

			if(view.setAside) {
				states.add('set-aside');
			} else {
				states.add(view.canceled ? 'canceled' : 'delivered');
			}

			if(view.corrected) {
				states.add('corrected');
			}

			if(view.paying !== true && view.setAside === false && view.refused === false && view.canceled === false && view.correction === false) {
				states.add((view.correct && SellingMarketDeviceDraft.acceptCorrect(view, this.screen)) ? 'correct' : 'correct-closed');
				states.add((view.state === 'sent' && Number.isInteger(view.saleId) && SellingMarketDeviceSend.network !== 'offline') ? 'sealed-links' : 'sealed-links-closed');
				states.add('sealed-more');
			}

		} else if(typeof view.correctedAt === 'string') {
			states.add('corrected-draft');
		}

		// « Vente annulée » efface la vente ou la scelle annulée, et ne se propose pas sur une carte passée au TPE ou
		// dont le sort reste à connaitre (SellingMarketDeviceDraft.getCancel())
		if(
			view.sealed === false &&
			sending === false &&
			view.items.length > 0 &&
			SellingMarketDeviceDraft.getCancel(view, this.screen) !== null
		) {
			states.add('cancel');
		}

		// Le ticket d'une vente payée, sauf refusée : elle se ressaisit dans une nouvelle vente, qui aura le sien. Une
		// vente annulée n'en a pas. L'e-mail se demande sans réseau et part du serveur une fois la vente reçue, jamais
		// pour celle qu'il a mise de côté. Une vente payée qui attend son numéro le montre déjà (settleNow())
		if(view.sealed && view.canceled === false && view.corrected !== true && view.correction !== true && SellingMarketDeviceQueue.acceptTicket(view)) {

			states.add('ticket');

			if(view.setAside) {
				states.add('ticket-email-aside');
			} else if(view.ticketEmailAccept) {
				states.add('ticket-email');
			}

		}

		if(view.sealed && view.ticket) {
			states.add('ticket-printed');
		}

		// Ce que la ligne de la liste dit de son envoi, la vente le dit aussi : en file, puis refusée, et rien une fois reçue
		if(view.sealed && ['queued', 'sending'].includes(view.state)) {
			states.add('send-queued');
		}

		if(view.refused) {
			states.add('refused');
			states.add(view.refusedKept ? (view.payments.some(payment => payment.checkout !== undefined) ? 'refused-kept-card' : 'refused-kept') : 'refused-open');
		}

		if(charge !== null && charge !== 'wait') {
			states.add('charge-'+ charge);
		}

		if(wallet !== null) {
			states.add('wallet-'+ wallet);
		}

		if(sending === false && view.sealed === false && this.lost.has(view.id)) {
			states.add('lost');
		}

		// Le transfert dans le menu, ou la raison qui le grise (planche R18, E1), et la vente qui attend le réseau pour
		// partir, une fois sa requête sans réponse
		const transfer = (view.sealed === false && sending === false) ? this.getTransferState(view) : null;

		if(transfer !== null) {
			states.add(transfer);
		}

		// Le client choisi a son menu, dont les adresses du bureau demandent le réseau (MarketUi::getSaleCustomer()). Il
		// change comme le lien du client anonyme, sur une vente qu'aucune carte ne fige, et se grise tant que la ligne de
		// la cagnotte est là (SellingMarketDeviceDraft.acceptWalletGesture())
		const customerChange = (states.has('draft') || states.has('locked-paid'));

		if(view.customer === null) {
			states.add(customerChange ? 'customer-none-edit' : 'customer-none-closed');
		} else {

			const offline = (SellingMarketDeviceSend.network === 'offline') ? '-offline' : '';

			states.add('customer-menu');
			states.add('customer-view'+ offline);
			states.add('customer-update'+ offline);

			// Ni crédit ni activation quand l'onglet ne sait pas si le client a une cagnotte : l'un des deux serait faux
			const customerWallet = SellingMarketDeviceWallet.hasCustomerWallet(view);

			if(customerWallet !== null) {
				states.add((customerWallet ? 'customer-wallet-credit' : 'customer-wallet-enable') + offline);
			}

			if(customerChange) {
				states.add((walletPayment === null) ? 'customer-change' : 'customer-change-wallet');
			}

		}

		if(transferring && SellingMarketDeviceShare.inflight.has(view.id) === false) {
			states.add('transferring');
		}

		if(view.discountPercent > 0) {
			states.add('discount-percent');
		}

		if(discountValue > 0) {
			states.add('discount-value');
		}

		if(view.discountPercent > 0 && discountValue > 0) {
			states.add('discount-both');
		}

		if(calculated.discountPercentCalculated > 0) {
			states.add('price-initial');
		}

		// Le solde de la cagnotte du client, sous son nom, tant que l'onglet le connait. Sa ligne garde sa place le temps
		// d'une lecture, qui l'écrit ensuite sans déplacer le reste de la carte
		const walletPending = SellingMarketDeviceWallet.isCustomerPending(view);

		if(walletPending || SellingMarketDeviceWallet.getCustomerBalance(view) !== null) {
			states.add('wallet-balance');
		}

		const rounded = SellingMarketCalculation.getRound(SellingMarketDeviceDraft.getContent(view, this.screen));

		if(
			view.sealed === false &&
			sending === false &&
			frozenCharge === false &&
			lockedCharge === false &&
			this.screen.round &&
			// L'arrondi automatique se fait à chaque geste, sans bouton (`SellingMarketDeviceDraft.settle()`)
			this.screen.roundAuto !== true &&
			total > 0 &&
			rounded !== total &&
			// L'arrondi est une remise faite pour la monnaie : la cagnotte se débite au centime
			walletPayment === null
		) {
			states.add('round');
		}

		// Le rendu de monnaie suit l'écran en ligne : une vente qui a des articles et un total à payer, sans règlement ou
		// réglée en partie en espèces
		if(
			sending === false &&
			view.corrected !== true &&
			view.correction !== true &&
			view.items.length > 0 &&
			total > 0 &&
			(view.payments.length === 0 || view.payments.some(payment => this.screen.cash.includes(payment.method)))
		) {
			states.add('money');
		}

		const paymentTemplate = screen.qs('template[data-market-device-template="payment"]');
		const paymentsNode = wrapper.qs('[data-market-device-payments]');

		// Les règlements d'une vente figée par son différé ne se montrent pas : le différé n'en porte aucun
		((sending && transferring === false) ? [] : view.payments).forEach(payment => {

			const node = paymentTemplate.content.firstElementChild.cloneNode(true);
			// Un règlement rendu par le serveur porte son nom : son mode peut manquer au gabarit de l'appareil (lot R19c)
			const name = payment.methodName ?? this.getMethodName(paymentTemplate, payment.method);

			node.dataset.marketDevicePaymentMethod = payment.method;
			node.qsa('[data-market-device-text="method"]', text => text.textContent = name);
			node.qsa('[data-market-device-text="amount"]', text => text.textContent = money(payment.amount / 100));
			// Le champ écrit ses centimes, « 4,60 » et non « 4,6 », comme le montant affiché à côté
			node.qs('[data-market-device-field="amount"]').value = (payment.amount / 100).toFixed(2);

			const sum = view.payments.reduce((sum, payment) => sum + payment.amount, 0);
			node.qs('[data-market-device-action="paymentFill"]').classList.toggle('not-visible', sum === total);

			// La ligne de la carte envoyée ou payée se lit sans se saisir, comme celle d'une carte précédente, et les autres
			// restent modifiables
			const charged = SellingMarketDeviceDraft.isPaymentCharged(payment);

			// Payée, la vente change le mode d'un règlement sur sa ligne jusqu'au ticket (lot R19), sauf ce que le serveur ne
			// remplace pas (\payment\Payment::acceptMarketReplaceMethod()) : une carte passée au TPE, un règlement que le
			// prestataire identifie (`external`, connu de l'appareil par la réponse d'un refus, comme la file le refuse), une
			// carte par SumUp quand la caisse a un TPE apparié, et un mode que le menu ne propose pas en remplacement
			const replace = (
				view.replace &&
				payment.checkout === undefined &&
				payment.external !== true &&
				(payment.method !== this.screen.card.method || this.screen.card.readers.length === 0) &&
				node.qs('[data-market-device-action="paymentReplace"][data-method="'+ payment.method +'"]') !== null
			);

			if(replace) {
				node.dataset.marketDevicePaymentState = 'replace';
				this.drawReplaceMethods(node, view, payment, used);
			} else {
				node.dataset.marketDevicePaymentState = (view.sealed || transferring || frozenCharge || charged || (lockedCard && payment === cardPayment)) ? 'frozen' : 'draft';
			}

			paymentsNode.appendChild(node);

			(payment.traces ?? []).forEach(trace => paymentsNode.appendChild(this.getReplacedTrace(paymentTemplate, trace)));

			if(view.sealed || charged || payment === cardPayment) {
				this.drawCharge(paymentTemplate, paymentsNode, view, payment, charge);
			}

			if(payment === walletPayment) {
				this.drawWallet(paymentTemplate, paymentsNode, view);
			}

		});

		if(view.replaceClosed && view.payments.some(payment => payment.checkout === undefined)) {
			paymentsNode.appendChild(paymentTemplate.content.qs('[data-market-device-payment-closed]').cloneNode(true));
		}

		if(view.sealed && view.ticketEmail !== null && view.ticketEmail !== undefined) {
			paymentsNode.appendChild(this.getTicketEmailLine(paymentTemplate, view));
		}

		// Un moyen déjà porté par un règlement ne se propose plus, ni à l'ajout ni au changement
		wrapper.qsa('[data-market-device-action="paymentAdd"], [data-market-device-action="paymentUpdate"]', node => {

			if(used.includes(parseInt(node.dataset.method))) {
				node.remove();
			}

		});

		this.drawCardReasons(wrapper, view, used);
		this.drawWalletTiles(wrapper, view, used);
		this.drawChargeReaders(wrapper);

		const isTileShown = (show, line, article) => {

			switch(show) {

				case 'sold' :
					return (line !== undefined);

				case 'unsold' :
					return (line === undefined);

				case 'discount' :
					return (line !== undefined && line.unitPriceInitial !== null);

				case 'article-discount' :
					return (line === undefined && article.unitPriceInitial !== null);

			}

			return false;

		};

		// Un bloc se montre dans chacun des états qu'il nomme, séparés par des espaces. Dans la ligne d'un règlement, c'est
		// l'état de la ligne qui compte : seule la ligne de la carte se fige pendant l'envoi
		const keep = node => {

			const payment = node.closest('[data-market-device-payment-state]');
			const statesNode = (payment === null) ? states : new Set([payment.dataset.marketDevicePaymentState]);

			if(
				node.dataset.marketDeviceShow !== undefined &&
				node.dataset.marketDeviceShow.split(' ').some(state => statesNode.has(state)) === false
			) {
				return false;
			}

			if(node.dataset.marketDeviceTileShow !== undefined) {

				const tile = node.closest('[data-item]');

				// Un bloc imbriqué dans un bloc déjà retiré n'a plus de tuile au-dessus de lui, et part avec son parent
				if(tile === null) {
					return false;
				}

				const parent = parseInt(tile.dataset.item);

				return isTileShown(node.dataset.marketDeviceTileShow, lines.get(parent), SellingMarketDeviceDraft.getArticle(view, this.screen, parent));

			}

			return true;

		};

		wrapper.qsa('[data-market-device-show], [data-market-device-tile-show]', node => {

			if(keep(node)) {
				node.classList.remove('hide');
			} else {
				node.remove();
			}

		});

		const setText = (name, value) => wrapper.qsa('[data-market-device-text="'+ name +'"]', node => node.textContent = value);
		const setLabel = (name, value) => wrapper.qsa('[data-market-device-text="'+ name +'"]', node => node.textContent = node.dataset.marketDeviceLabel.replace('{value}', value));

		// Le titre, avec les secondes comme celui d'une vente du serveur (MarketUi, DateUi::TIME)
		setText('time', view.createdAt.substring(11, 19));

		if(states.has('corrected-draft')) {
			wrapper.qsa('[data-market-device-text="corrected-draft"]', node => node.textContent = node.dataset.marketDeviceLabel.replace('{time}', () => view.correctedAt));
		}

		if(view.sealed && Number.isInteger(view.saleId)) {
			wrapper.qsa('[data-market-device-link]', node => node.setAttribute('href', node.dataset.marketDeviceLink + view.saleId));
		}

		if(view.customer !== null) {
			wrapper.qsa('[data-market-device-customer-link]', node => node.setAttribute('href', node.dataset.marketDeviceCustomerLink + view.customer));
		}

		// Les blocs de la carte disent le montant envoyé et l'heure que le serveur a donnée à l'envoi
		if(view.sealed === false && view.charge !== null) {

			const replace = text => text
				.replace('{amount}', () => money(view.charge.amount / 100))
				.replace('{time}', () => (view.charge.createdAt ?? view.createdAt).substring(11, 16));

			wrapper.qsa('[data-market-device-charge-text]', node => node.textContent = replace(node.textContent));

		}

		if(wallet !== null) {
			this.drawWalletBlocks(wrapper, view);
		}

		if(cardPayment !== null) {
			wrapper.qsa('[data-market-device-action="chargeOtherwise"][data-market-device-confirm]', node => node.dataset.marketDeviceConfirm = node.dataset.marketDeviceConfirm.replace('{amount}', () => money(cardPayment.amount / 100)));
		}

		wrapper.qsa('[data-market-device-action="setAsideRefused"]', node => node.dataset.marketDeviceConfirm = node.dataset.marketDeviceConfirm
			.replace('{time}', view.createdAt.substring(11, 16))
			.replace('{amount}', money(total / 100)));

		// Les postes de caisse auxquels transférer, rendus par le serveur au dernier partage, dont la confirmation dit la vente
		wrapper.qsa('[data-market-device-transfer]', node => node.innerHTML = SellingMarketDeviceShare.targetsHtml);
		wrapper.qsa('[data-market-device-action="transfer"]', node => node.dataset.marketDeviceConfirm = node.dataset.marketDeviceConfirm
			.replace('{time}', () => view.createdAt.substring(11, 19))
			.replace('{amount}', () => money(total / 100)));

		if(transferring) {
			wrapper.qsa('[data-market-device-text="transferring"]', node => node.textContent = node.dataset.marketDeviceLabel.replace('{ofSeller}', () => view.transferring.ofSeller));
		}

		// Le gabarit nomme le client anonyme : seul un client choisi remplace ce nom
		if(view.customerName !== null) {
			setText('customer', view.customerName);
		}

		wrapper.qsa('[data-market-device-text="items"]', node => node.textContent = ((view.items.length > 1) ? node.dataset.marketDeviceLabelPlural : node.dataset.marketDeviceLabel).replace('{value}', view.items.length));
		setText('discount-base', money((calculated.discountBase ?? 0) / 100));
		setText('total', money(total / 100));

		const walletBalance = SellingMarketDeviceWallet.getCustomerBalance(view);

		if(walletBalance !== null) {
			// Le montant sans signe, comme le bloc du solde qui ne suffit pas : « débitrice » le porte
			wrapper.qsa('[data-market-device-text="wallet-balance"]', node => node.textContent = node.dataset[(walletBalance < 0) ? 'marketDeviceNegative' : 'marketDeviceLabel'].replace('{value}', () => money(Math.abs(walletBalance) / 100)));
		} else if(walletPending) {
			setText('wallet-balance', '\u00a0');
		}

		setLabel('round', money(rounded / 100));

		setLabel('pay-under', money(payment.amount / 100));
		setLabel('pay-over', money(payment.amount / 100));
		setLabel('pay-charge', money(total / 100));

		setLabel('discount-percent', view.discountPercent);
		setText('discount-value', money(discountValue / 100));

		const values = SellingMarketCalculation.getMoney(total);

		['given', 'change'].forEach(kind => {

			Array.from(wrapper.querySelectorAll('[data-market-device-money="'+ kind +'"]')).forEach((node, index) => {

				if(index >= values.length) {
					node.remove();
				} else {
					node.textContent = (kind === 'given') ? money(values[index].given / 100, 0) : money(values[index].change / 100);
				}

			});

		});

		wrapper.qs('[data-market-device-field="money"]').dataset.marketDeviceTotal = total / 100;

		const frozen = (view.sealed || sending || frozenCharge || lockedCharge);

		// Les boutons de la vente restent à leur place pendant l'envoi, désactivés : la rangée ne change pas de largeur
		if(sending || frozenCharge) {
			wrapper.qsa('[data-market-device-buttons] .btn', node => node.classList.add('disabled'));
		}

		wrapper.qsa('.market-item-wrapper', node => {
			node.classList.remove('market-item-draft');
			node.classList.add(frozen ? 'market-item-delivered' : 'market-item-draft');
		});

		wrapper.qsa('.market-item[data-item]', tile => {

			tile.classList.toggle('market-item-highlight', lines.has(parseInt(tile.dataset.item)));

			// Une vente payée ou figée par son envoi ne se saisit plus : sa tuile n'ouvre plus le pavé
			if(frozen) {
				tile.removeAttribute('onclick');
			}

		});

		wrapper.qsa('[data-market-device-tile-text]', node => {

			const parent = parseInt(node.closest('[data-item]').dataset.item);
			const line = lines.get(parent);
			const article = SellingMarketDeviceDraft.getArticle(view, this.screen, parent);

			// La tuile non vendue montre l'article tel que la grille du client le donne
			node.textContent = {
				'unit-price': () => money(line.unitPrice / 10000),
				'unit-price-initial': () => money(line.unitPriceInitial / 10000),
				'number': () => String(line.number / 10000).replace('.', ','),
				'price': () => money(line.price / 100),
				'article-unit-price': () => money(article.unitPrice),
				'article-unit-price-initial': () => money(article.unitPriceInitial)
			}[node.dataset.marketDeviceTileText]();

		});

		const container = this.getContainer() ?? this.createContainer();

		container.replaceChildren(...wrapper.childNodes);

		document.qsa('.market-default', node => node.classList.add('hide'));

		this.fillMerchants(container, view);
		this.drawPayTimer(container, view);
		this.view = {...view, otherCharging: view.sealed ? undefined : this.getOtherCharging(view)?.id, network: SellingMarketDeviceSend.network, disconnected: SellingMarketDeviceSend.disconnected, denied: SellingMarketDeviceSend.denied, correctionRefused: this.correctionsRefused.has(view.id), targets: SellingMarketDeviceShare.targetsHtml, inflight: SellingMarketDeviceShare.inflight.has(view.id)};

		container.parseRender();

	}

	/**
	 * La barre de « Annuler » sur la vente payée `view`, qui décompte ce qui reste du délai : une vente redessinée
	 * pendant le délai reprend la barre où elle en était. Sans animation voulue, le bouton reste seul.
	 */
	static drawPayTimer(container, view) {

		const bar = container.qs('[data-market-device-pay-timer]');

		if(bar === null) {
			return;
		}

		const paying = this.paying.get(view.id);

		if(paying === undefined || matchMedia('(prefers-reduced-motion: reduce)').matches) {
			bar.remove();
			return;
		}

		bar.animate([{transform: 'scaleX(1)'}, {transform: 'scaleX(0)'}], {
			duration: this.PAY_DELAY,
			delay: paying.startedAt - Date.now(),
			fill: 'forwards'
		});

	}

	/**
	 * Le menu du remplacement sur la ligne du règlement `payment` de la vente `view` : les modes que la vente porte déjà
	 * en partent, la carte que le TPE garde pour lui comprise, et celui du règlement reste grisé, avec sa raison. La
	 * cagnotte d'un client qui en a une se propose, ou se grise avec la sienne (getReplaceWallet()).
	 */
	static drawReplaceMethods(node, view, payment, used) {

		const wallet = this.getReplaceWallet(view, used);

		node.qsa('[data-market-device-replace-wallet]', tile => (wallet === 'open') ? tile.classList.remove('hide') : tile.remove());
		node.qsa('[data-market-device-replace-wallet-offline]', tile => (wallet === 'offline') ? tile.classList.remove('hide') : tile.remove());

		node.qsa('[data-market-device-action="paymentReplace"]', tile => {

			if(used.includes(parseInt(tile.dataset.method))) {
				tile.remove();
			}

		});

		node.qsa('[data-market-device-replace-reader]', tile => {

			if(used.includes(parseInt(tile.dataset.marketDeviceReplaceReader))) {
				tile.remove();
			}

		});

		node.qsa('[data-market-device-replace-current]', tile => {

			if(parseInt(tile.dataset.marketDeviceReplaceCurrent) === payment.method) {
				tile.classList.remove('hide');
			} else {
				tile.remove();
			}

		});

	}

	/**
	 * La cagnotte du menu de remplacement, pour un client dont l'onglet sait qu'il en a une, sur une vente qui ne la porte
	 * pas déjà (`used`, ses modes), ou null. Elle se propose (`open`) quand l'acte peut partir sur le moment, la vente
	 * reçue sous son id et le réseau là (replaceWallet()), et se grise avec sa raison sinon (`offline`).
	 */
	static getReplaceWallet(view, used) {

		if(
			SellingMarketDeviceWallet.hasCustomerWallet(view) !== true ||
			used.includes(this.screen.wallet)
		) {
			return null;
		}

		return (
			view.state === 'sent' &&
			Number.isInteger(view.saleId) &&
			SellingMarketDeviceSend.network !== 'offline'
		) ? 'open' : 'offline';

	}

	/**
	 * La trace sous un règlement dont le mode a été remplacé : l'ancien mode barré, l'heure du geste, et « à envoyer »
	 * tant que le serveur ne l'a pas pris. Un remplacement que le serveur a refusé laisse le mode d'avant, et la trace
	 * dit le mode qu'il visait. Une trace rendue par le serveur nomme le mode d'avant par le nom que l'historique a
	 * gardé (lot R19c), qu'un mode retiré depuis de la caisse garde aussi.
	 */
	static getReplacedTrace(paymentTemplate, replaced) {

		if(replaced.refused) {

			const refused = paymentTemplate.content.qs('[data-market-device-payment-replace-refused]').cloneNode(true);

			refused.textContent = refused.dataset.marketDeviceLabel
				.replace('{method}', () => this.getMethodName(paymentTemplate, replaced.to))
				.replace('{time}', () => replaced.replacedAt.substring(11, 16));

			return refused;

		}

		const trace = paymentTemplate.content.qs('[data-market-device-payment-replaced]').cloneNode(true);
		const time = trace.qs('[data-market-device-label]');

		trace.qs('[data-market-device-text="replaced"]').textContent = replaced.fromName ?? this.getMethodName(paymentTemplate, replaced.from);
		time.textContent = time.dataset.marketDeviceLabel.replace('{time}', () => replaced.replacedAt.substring(11, 16));

		if(replaced.sent) {
			trace.qs('[data-market-device-replaced-waiting]').remove();
		}

		return trace;

	}

	static getMethodName(paymentTemplate, method) {
		return paymentTemplate.content.qs('[data-method="'+ method +'"]').textContent;
	}

	/**
	 * La rangée de la carte sous le règlement par carte `payment` : la carte payée au TPE d'une vente scellée ou d'une
	 * ligne précédente, l'attente de la carte, la carte payée avec l'envoi du reste au même TPE, ou l'envoi au TPE tant
	 * que rien n'est parti, et sans réseau ce qui reste à faire à sa place. Sans TPE apparié, la carte se déclare comme un autre moyen et n'a pas de rangée. Le nom des
	 * TPE et le reste s'écrivent par `textContent`, jamais en markup.
	 */
	static drawCharge(paymentTemplate, paymentsNode, view, payment, charge) {

		const clone = name => {
			const row = paymentTemplate.content.qs('[data-market-device-charge="'+ name +'"]').cloneNode(true);
			row.classList.remove('hide');
			return paymentsNode.appendChild(row);
		};

		const clonePaid = readerName => {

			const row = clone('paid');

			row.qs('[data-market-device-charge-paid]', text => {
				if(readerName !== null) {
					text.textContent = text.dataset.marketDeviceLabel.replace('{value}', () => readerName);
				}
			});

			return row;

		};

		if(view.sealed || SellingMarketDeviceDraft.isPaymentCharged(payment)) {

			if(SellingMarketDeviceDraft.isPaymentCharged(payment)) {
				clonePaid(view.sealed ? view.readerNames[payment.checkout] : SellingMarketDeviceDraft.getReaderName(payment.reader, this.screen));
			}

			return;

		}

		const readers = this.screen.card.readers;

		if(readers.length === 0) {
			return;
		}

		// « Annuler l'envoi » est là dès la demande : sans id, la carte se retire et l'envoi s'annule sans lui
		// (SellingMarketDeviceCharge.cancel())
		if(charge === 'wait') {
			clone('wait');
			return;
		}

		if(charge === 'paid') {

			const readerName = SellingMarketDeviceDraft.getReaderName(view.charge.reader, this.screen);
			const remainder = SellingMarketDeviceDraft.getRemainder(view);
			const row = clonePaid(readerName);

			// Le reste part au TPE de la carte payée, sans choix : un TPE retiré depuis le grise, comme le réseau perdu
			// ou une autre vente qui attend le TPE
			if(remainder > 0) {
				row.qs('[data-market-device-action="chargeRemainder"]', button => {
					button.classList.remove('hide');
					button.classList.toggle('disabled', readerName === null || this.getCardReason(view) !== null);
					button.qs('[data-market-device-label]', label => label.textContent = label.dataset.marketDeviceLabel.replace('{amount}', () => money(remainder / 100)));
				});
			}

			return;

		}

		// Sans réseau, la carte ne part pas : ce qui reste à faire prend la place de l'envoi
		if(charge === null && this.getCardReason(view) === 'offline') {
			clone('offline');
			return;
		}

		if(
			charge !== null ||
			this.getCardReason(view) !== null
		) {
			return;
		}

		if(readers.length === 1) {
			clone('send-one').qs('[data-market-device-action="chargeSend"]').dataset.marketDeviceReader = readers[0].id;
			return;
		}

		const row = clone('send-many');

		row.qs('.dropdown-title', title => title.textContent = title.dataset.marketDeviceLabel.replace('{amount}', () => money(payment.amount / 100)));

		const item = row.qs('[data-market-device-reader]');

		readers.forEach(reader => {

			const entry = item.cloneNode(true);
			entry.dataset.marketDeviceReader = reader.id;
			entry.textContent = reader.name;

			item.parentElement.appendChild(entry);

		});

		item.remove();

	}

	/**
	 * « Encaisser » propose la carte une fois par TPE apparié, sous le nom du TPE ajouté en texte après son icône. Sans TPE, la
	 * carte se déclare payée comme un autre moyen. La raison qui grise la carte (drawCardReasons()) les a déjà retirées.
	 */
	static drawChargeReaders(wrapper) {

		const readers = this.screen.card.readers;

		wrapper.qsa('[data-market-device-action="charge"][data-market-device-reader]', item => {

			if(readers.length > 0) {

				readers.forEach(reader => {

					const entry = item.cloneNode(true);
					entry.dataset.marketDeviceReader = reader.id;
					entry.append(entry.dataset.marketDeviceLabel.replace('{reader}', () => reader.name));

					item.before(entry);

				});

				item.parentElement.qs('[data-market-device-action="charge"][data-method="'+ item.dataset.method +'"]:not([data-market-device-reader])', entry => entry.remove());

			}

			item.remove();

		});

	}

	/**
	 * Les états de la vente en cours `view` que le vendeur peut encore modifier. « Supprimer la vente » vient avec la vente
	 * vide, et avec la vente recréée dont l'avoir est refusé (`correction-refused`), que le message sous « Vente payée »
	 * demande de supprimer : elle ne s'encaissera pas, quels que soient ses articles.
	 */
	static getEditStates(view) {

		const states = ['discount-edit', (view.items.length === 0) ? 'empty' : 'items'];

		if(this.correctionsRefused.has(view.id)) {
			states.push('correction-refused');
		}

		return states;

	}

	/**
	 * Les états du bouton d'encaissement de la vente `view`, sur ce que dit `payment` (SellingMarketDeviceDraft.getPayment()).
	 * Le bouton n'est vert que si le vendeur peut encaisser (`pay-equal`, `pay-none`) ; sinon il se grise avec ce qui
	 * manque dessous (`pay-under`, `pay-over`, `pay-card`). La raison de l'appareil qui refuserait de payer
	 * (SellingMarketDevice.getPayRefusal()) vient en dernier. Une vente scellée n'a aucun état, pour qu'aucune raison ne
	 * s'y écrive seule, et une vente vide n'a que la place du bouton (`pay-empty`), sans raison non plus.
	 */
	static getPayStates(view, payment, sending, frozenCharge) {

		if(view.sealed) {
			return [];
		}

		// Une vente vide garde la place du bouton qui encaisse, que son premier article fait paraître
		if(sending === false && frozenCharge === false && view.items.length === 0) {
			return ['pay-empty'];
		}

		// Une carte à passer sans réseau ne passera pas : la raison qui grise le bouton est le réseau, que l'offre
		// n'excuse pas ici, et non la carte, que le bloc sous le règlement dit déjà
		const cardOffline = (payment.state === 'card' && SellingMarketDeviceSend.network === 'offline');
		const refusal = SellingMarketDevice.getPayRefusal() ?? (this.correctionsRefused.has(view.id) ? 'correction' : null) ?? (cardOffline ? 'offline' : null);
		const states = [];

		switch(payment.state) {

			case 'none' :
				states.push((refusal === null) ? 'pay-none' : 'pay-none-off');
				break;

			// Le bloc du solde qui ne suffit pas ne grise rien : payer en le lisant est le choix du vendeur
			case 'equal' :
				if(refusal === null && SellingMarketDeviceWallet.isUnread(view) === false) {
					states.push('pay-equal');
				} else {
					states.push('pay-off');
					// Le solde perdu au rechargement et que le serveur n'a pas rendu se relit au geste du vendeur. Sans réseau,
					// dans le mode hors ligne du poste qui ne refuse pas de payer, il attend le retour du réseau (follow())
					if(refusal === null && SellingMarketDeviceWallet.isUnread(view)) {
						states.push((SellingMarketDeviceSend.network === 'offline') ? 'pay-wallet-offline' : 'pay-wallet-unread');
					}
				}
				break;

			default :
				states.push(cardOffline ? 'pay-off' : 'pay-'+ payment.state);
				break;

		}

		if(refusal !== null) {
			states.push('pay-'+ refusal);
		}

		return states;

	}

	/**
	 * Ce qui empêche la vente `view` d'envoyer une carte au TPE : `offline` sans réseau, `charging` quand une autre
	 * vente du poste attend déjà sa carte (SellingMarketDeviceDraft.isCharging()), ou null.
	 */
	static getCardReason(view) {

		if(SellingMarketDeviceSend.network === 'offline') {
			return 'offline';
		}

		return (this.getOtherCharging(view) === null) ? null : 'charging';

	}

	/**
	 * Le transfert de la vente `view` dans son menu (planche R18, E1) : `transfer` quand il se propose, sinon la raison
	 * qui le grise, que le serveur opposerait aussi (MarketDeviceDraftLib::transfer()), ou null quand aucun autre poste
	 * de caisse n'est ouvert, que le menu tait. Une carte dont l'issue attend, sur cette vente ou une autre du poste,
	 * passe avant une carte payée : elle se règle d'abord.
	 */
	static getTransferState(view) {

		// Sans réseau, le compte des autres postes est celui du dernier partage : un poste qui était seul le reste
		if(SellingMarketDeviceShare.targets === 0) {
			return null;
		}

		if(SellingMarketDeviceSend.network === 'offline') {
			return 'transfer-offline';
		}

		if(
			SellingMarketDeviceDraft.isChargeOpen(view) ||
			SellingMarketDeviceDraft.isFrozen(view) ||
			this.getOtherCharging(view) !== null
		) {
			return 'transfer-charging';
		}

		if(SellingMarketDeviceDraft.isLocked(view)) {
			return 'transfer-card';
		}

		return 'transfer';

	}

	/** L'autre vente en cours du poste dont la carte attend sur le TPE, ou null. */
	static getOtherCharging(view) {
		return this.drafts.find(draft => draft.id !== view.id && SellingMarketDeviceDraft.isCharging(draft)) ?? null;
	}

	/**
	 * La carte dans les menus des moyens : proposée, ou grisée avec la raison que dit getCardReason(). Sans TPE
	 * apparié, ou quand la vente porte déjà la carte, les raisons partent.
	 */
	static drawCardReasons(wrapper, view, used) {

		const method = this.screen.card.method;
		const reason = (
			view.sealed ||
			method === null ||
			this.screen.card.readers.length === 0 ||
			used.includes(method)
		) ? null : this.getCardReason(view);

		wrapper.qsa('[data-market-device-card-reason]', node => {

			if(node.dataset.marketDeviceCardReason !== reason) {
				node.remove();
				return;
			}

			node.classList.remove('hide');

			node.qs('[data-market-device-label]', more => more.textContent = more.dataset.marketDeviceLabel.replace('{time}', () => this.getOtherCharging(view).createdAt.substring(11, 16)));

		});

		if(reason !== null) {
			wrapper.qsa('[data-market-device-action="paymentAdd"][data-method="'+ method +'"], [data-market-device-action="paymentUpdate"][data-method="'+ method +'"], [data-market-device-action="charge"][data-method="'+ method +'"]', node => node.remove());
		}

	}

	/**
	 * La rangée sous la ligne de la cagnotte, avec ce qu'elle laisse au solde quand l'onglet le connait. Le solde
	 * s'écrit par `textContent`.
	 */
	static drawWallet(paymentTemplate, paymentsNode, view) {

		const left = SellingMarketDeviceWallet.getLeft(view);

		// Tant que le bloc du solde se montre, c'est lui qui dit où le débit mène la cagnotte
		if(left === null || SellingMarketDeviceWallet.getShown(view) !== null) {
			return;
		}

		const row = paymentTemplate.content.qs('[data-market-device-wallet="left"]').cloneNode(true);
		row.classList.remove('hide');

		row.qs('[data-market-device-wallet-left]', text => {
			text.textContent = text.dataset.marketDeviceLabel.replace('{value}', () => money(left / 100));
		});

		paymentsNode.appendChild(row);

	}

	/**
	 * La case Cagnotte dans les menus des moyens, pour un client qui a une cagnotte et une vente qui ne la règle pas
	 * encore : proposée avec le solde lu au choix du client, écrit sous les cases du menu tant que la case se propose.
	 * Après un rechargement, l'onglet ne connait plus le solde, et la case le relit à l'appui
	 * (SellingMarketDeviceWallet.request()), ce qui la grise sans réseau. Elle se grise
	 * aussi quand elle n'aurait rien à régler (SellingMarketDeviceDraft.getWalletAmount()) : à l'ajout, sur une vente
	 * que ses règlements couvrent déjà, et dans le menu d'un règlement nul.
	 */
	static drawWalletTiles(wrapper, view, used) {

		const method = this.screen.wallet ?? null;
		const shown = (
			view.sealed === false &&
			method !== null &&
			view.customerWallet === true &&
			used.includes(method) === false
		);
		const balance = SellingMarketDeviceWallet.balances.get(view.id);
		const offline = (balance === undefined && SellingMarketDeviceSend.network === 'offline');

		wrapper.qsa('[data-market-device-action="wallet"], [data-market-device-action="walletCharge"], [data-market-device-action="walletUpdate"]', node => {

			if(shown === false) {
				node.remove();
				return;
			}

			const from = (node.dataset.marketDeviceAction === 'walletUpdate') ? parseInt(node.closest('[data-market-device-payment]').dataset.marketDevicePaymentMethod) : null;
			const reason = offline ? 'offline' : ((SellingMarketDeviceDraft.getWalletAmount(view, from, this.screen) <= 0) ? 'settled' : null);

			Array.from(node.parentElement.children)
				.filter(sibling => sibling.dataset.marketDeviceWalletReason === reason)
				.forEach(sibling => sibling.classList.remove('hide'));

			if(reason !== null) {
				node.remove();
				return;
			}

			node.classList.remove('hide');

			if(balance !== undefined) {
				node.closest('.dropdown-list').qs('[data-market-device-wallet-balance]', text => {
					text.textContent = text.dataset[(balance < 0) ? 'marketDeviceNegative' : 'marketDeviceLabel'].replace('{value}', () => money(Math.abs(balance) / 100));
					text.classList.remove('hide');
				});
			}

		});

		wrapper.qsa('[data-market-device-wallet-reason].hide, [data-market-device-wallet-balance].hide', node => node.remove());

	}

	/**
	 * Le bloc du solde qui ne suffit pas, qui nomme le client, le solde et celui où la vente le laisse. Il s'écrit par
	 * `textContent`.
	 */
	static drawWalletBlocks(wrapper, view) {

		const balance = SellingMarketDeviceWallet.balances.get(view.id);
		const left = SellingMarketDeviceWallet.getLeft(view);

		wrapper.qsa('[data-market-device-show="wallet-low"] [data-market-device-wallet-text]', text => {
			text.textContent = text.dataset[this.getWalletLabel(balance)]
				.replace('{customer}', () => view.customerName ?? '')
				.replace('{balance}', () => money(Math.abs(balance) / 100))
				.replace('{left}', () => money(Math.abs(left) / 100));
		});

	}

	/** La phrase du bloc du solde qui ne suffit pas, selon que la cagnotte est créditée, vide ou déjà débitrice. */
	static getWalletLabel(balance) {

		if(balance < 0) {
			return 'marketDeviceNegative';
		}

		return (balance === 0) ? 'marketDeviceEmpty' : 'marketDeviceLabel';

	}

	static createContainer() {

		const container = document.createElement('div');
		container.id = 'market-device-sale';
		container.addEventListener('change', event => this.change(event));

		// Une vente que la caisse ouvre d'elle-même sous une vente reçue reste cachée jusqu'au retour à l'écran (open())
		container.classList.toggle('hide', this.getReceived() !== null);

		document.querySelector('.market-main-content').appendChild(container);

		return container;

	}

	/**
	 * Le pavé de chaque ligne vendue reprend ses valeurs, comme l'écran en ligne le rend depuis la ligne : le prix de
	 * base et le prix remisé, la quantité, le montant, et la valeur que la ligne déduit, verrouillée. Une vente de
	 * l'appareil est anonyme ou à un client particulier, la recherche de son panneau ne proposant que ceux-là, donc sans
	 * colisage, que le pavé ne propose qu'à un client professionnel.
	 *
	 * La grille du client change le pavé de chaque article qu'elle nomme : ses paliers et leur rappel, et pour un
	 * article qui n'est pas vendu, ses prix. Les articles se parcourent sur l'écran, jamais sur la grille.
	 */
	static fillMerchants(container, view) {

		const current = Merchant.current;
		const names = {'number': 'number', 'price': 'price', 'unit-price': 'unitPrice'};
		const lines = new Map(view.items.map(item => [item.parent, item]));

		Object.keys(this.screen.articles).forEach(key => {

			const parent = parseInt(key);
			const item = lines.get(parent);
			const gridded = Object.hasOwn(view.grid, key);

			if(item === undefined && gridded === false) {
				return;
			}

			const merchant = container.qs('#merchant-'+ parent);
			const input = name => merchant.qs('[name="'+ name +'['+ parent +']"]');
			const article = SellingMarketDeviceDraft.getArticle(view, this.screen, parent);

			if(gridded) {
				this.fillVolumes(merchant, article);
			}

			const line = (item !== undefined) ? item : {
				unitPrice: Math.round(article.unitPrice * 10000),
				unitPriceInitial: (article.unitPriceInitial === null) ? null : Math.round(article.unitPriceInitial * 10000)
			};

			const values = {
				'unit-price': (line.unitPriceInitial ?? line.unitPrice) / 10000,
				'unit-price-discount': (line.unitPriceInitial === null) ? null : line.unitPrice / 10000
			};

			input('unitPrice').value = Merchant.formatInputPrice(values['unit-price']);
			input('unitPriceDiscount').value = (values['unit-price-discount'] === null) ? '' : Merchant.formatInputPrice(values['unit-price-discount']);

			merchant.qsa('[data-price-discount="field"]', node => node.classList.toggle('hide', line.unitPriceInitial === null));

			if(item !== undefined) {

				values['number'] = item.number / 10000;
				values['price'] = item.price / 100;

				input('number').value = values['number'];
				input('price').value = values['price'].toFixed(2);
				input('locked').value = item.locked;

			}

			// setEntryValue() lit le pavé ouvert pour savoir si la quantité s'écrit en entier
			Merchant.current = merchant;
			Object.entries(values).forEach(([property, value]) => Merchant.setEntryValue(parent, property, value));

			if(item !== undefined) {
				Merchant.lockProperty(input(names[item.locked]));
			}

		});

		Merchant.current = current;

	}

	/**
	 * Les paliers que la grille donne à l'article `article`, que le pavé relit à chaque saisie, et leur rappel : une
	 * pastille clonée du gabarit par palier, son texte posé comme texte. Sans palier, le bloc se cache.
	 */
	static fillVolumes(merchant, article) {

		if(article.steps.length === 0) {
			delete merchant.dataset.priceSteps;
			delete merchant.dataset.priceStepsBase;
		} else {
			merchant.dataset.priceSteps = JSON.stringify(article.steps);
			merchant.dataset.priceStepsBase = article.unitPriceInitial ?? article.unitPrice;
		}

		const template = merchant.qs('template[data-market-device-template="volume"]');

		merchant.qs('.merchant-volumes[data-market-device-volumes] .badges').replaceChildren(...article.volumes.map((volume, index) => {

			const node = template.content.firstElementChild.cloneNode(true);
			node.dataset.price = article.steps[index].price;
			node.append(document.createTextNode(volume));

			return node;

		}));

		merchant.qsa('[data-market-device-volumes]', node => node.classList.toggle('hide', article.steps.length === 0));

	}

	/** Vrai pour un geste qui retire de la vente sans rien y ajouter : la suppression, le retrait d'un article, un « -1 ». */
	static isRemoval(node) {
		return (
			['delete', 'remove'].includes(node.dataset.marketDeviceAction) ||
			(node.dataset.marketDeviceAction === 'step' && parseInt(node.dataset.delta) < 0)
		);
	}

	/**
	 * Les clics que l'écran de la vente prend à son compte, confiés par SellingMarketDevice.click() : rend vrai quand
	 * le clic est le sien. Un clic sans geste de l'appareil, le pavé, une famille, le rendu de monnaie, suit son cours.
	 */
	static click(event, context) {

		const target = event.target;

		const line = target.closest('[data-market-device-line]');

		if(line !== null) {

			event.preventDefault();
			event.stopImmediatePropagation();

			const opened = (line.dataset.marketDeviceLine === 'draft') ? {draft: parseInt(line.dataset.marketDeviceKey)} : {sequence: parseInt(line.dataset.marketDeviceKey), key: line.dataset.marketDeviceService ?? null};

			this.showWhenReady(context, opened);

			return true;

		}

		// « Voir la vente de 10:45 », depuis le panneau du poste ou celui de la clôture, qui se ferme sur elle : une vente
		// refusée, une vente en cours qui retient le poste, ou celle dont la carte attend sur le TPE
		const opener = target.closest('[data-market-device-open], [data-market-device-open-draft]');

		if(opener !== null) {

			event.preventDefault();
			event.stopImmediatePropagation();

			const opened = (opener.dataset.marketDeviceOpenDraft === undefined) ? {sequence: parseInt(opener.dataset.marketDeviceOpen), key: null} : {draft: parseInt(opener.dataset.marketDeviceOpenDraft)};

			// La vente s'ouvre une fois le panneau sorti de l'historique : son adresse s'écrit sur l'entrée de la caisse
			((this.getScreen() !== null) ? SellingMarketDevice.closePanel() : Promise.resolve()).then(() => this.showWhenReady(context, opened));

			return true;

		}

		// Une vente reçue ou celle d'un autre poste, depuis la liste de l'écran de la caisse. Sans réseau, le lien suit la
		// règle des gestes (SellingMarketDevice.clickServer()), qui peint l'absence de la page ; avec Ctrl, il s'ouvre
		// dans un autre onglet
		const received = target.closest('.market-sales a[data-market-device-received]');

		if(
			received !== null &&
			this.getScreen() !== null &&
			SellingMarketDeviceSend.network !== 'offline' &&
			event.ctrlKey === false &&
			event.metaKey === false
		) {

			event.preventDefault();
			event.stopImmediatePropagation();

			this.showReceived(received);

			return true;

		}

		// « Transférer sur cet appareil », dans la lecture de la vente d'un poste de caisse qui se tait
		const puller = target.closest('[data-market-device-pull]');

		if(puller !== null) {

			event.preventDefault();
			event.stopImmediatePropagation();

			SellingMarketDeviceShare.pull(context, puller).catch(() => null);

			return true;

		}

		const container = this.getContainer();
		const origin = (container === null) ? null : this.getOrigin(container, target);
		const node = target.closest('[data-market-device-action]');

		// Le lien suit son cours vers le panneau du bureau, à la fermeture duquel le solde se relit
		if(origin !== null && this.view !== null && target.closest('[data-market-device-wallet-refresh]') !== null) {

			SellingMarketDeviceWallet.setStale(this.view);

		}

		if(
			origin === null ||
			node === null ||
			this.view === null
		) {
			return false;
		}

		event.preventDefault();
		event.stopImmediatePropagation();

		// L'écouteur du document qui ferme le menu ne reçoit plus ce clic
		SellingMarketDevice.purgeDropdown();

		// Une vente payée avant son numéro n'accepte que « Annuler », tant que le numéro n'est pas parti (undoPay())
		if(this.view.paying === true && node.dataset.marketDeviceAction === 'payUndo') {

			const paying = this.paying.get(this.current.draft);

			if(paying !== undefined && paying.token !== null) {
				this.undoPay(context, this.current.draft, paying.token);
			}

			return true;

		}

		if(this.view.paying === true && ['ticket', 'ticketEmail'].includes(node.dataset.marketDeviceAction)) {
			this.settleNow(context, this.current.draft, node.dataset.marketDeviceAction).catch(() => null);
			return true;
		}

		// Une vente dessinée depuis la mémoire n'accepte aucun geste avant d'être relue (drawRemembered()), ni une vente
		// payée avant son numéro (getPayingView())
		if(this.view.remembered === true || this.view.paying === true) {
			return true;
		}

		// Une vente figée par son envoi n'accepte aucun geste avant la réponse, ni même le second appui sur l'envoi, ni
		// celle qui part à un autre poste de caisse
		if(
			this.current.draft !== undefined &&
			(this.sending.has(this.current.draft) || SellingMarketDeviceDraft.isTransferring(this.view))
		) {
			return true;
		}

		// Un bouton grisé l'est pour une raison que l'écran dit déjà
		if(node.classList.contains('disabled')) {
			return true;
		}

		// Sur une caisse clôturée, la vente ouverte ne reçoit plus ni article ni règlement. Elle se vide et se supprime,
		// seul chemin vers la fermeture du poste, qui attend que ses ventes en cours soient payées ou supprimées
		if(
			this.view.sealed === false &&
			this.isRemoval(node) === false &&
			SellingMarketDevice.isClosed()
		) {
			Lime.Alert.showStaticError(this.messages['MarketDevice::draftClosed']);
			return true;
		}

		// Pas de `data-confirm` : ce clic, pris en capture sur `window` (marketDevice.js) et arrêté ci-dessus,
		// n'atteint jamais le document, où écoute le délégué `[data-confirm]` de lime.js
		if(
			node.dataset.marketDeviceConfirm !== undefined &&
			confirm(node.dataset.marketDeviceConfirm) === false
		) {
			return true;
		}

		const parent = () => parseInt(node.closest('[data-item]').dataset.item);
		const method = () => parseInt(origin.closest('[data-market-device-payment]').dataset.marketDevicePaymentMethod);

		switch(node.dataset.marketDeviceAction) {

			case 'transfer' :
				// La vente transférée s'efface de l'appareil, et le rendu qui suit ferme sa vue (follow())
				SellingMarketDeviceShare.transfer(context, this.current.draft, this.view.revision, parseInt(node.dataset.target), node.dataset.ofSeller)
					.catch(() => null);
				break;

			case 'delete' : {

				// Ce que l'onglet savait de la cagnotte part avec la vente effacée, telle qu'elle était dessinée au geste
				const view = this.view;

				SellingMarketDeviceStore.deleteDraft(context, this.current.draft, view.revision)
					.then(deleted => {
						if(deleted) {
							SellingMarketDeviceWallet.forget(view.id);
							this.close();
						}
					})
					.then(() => SellingMarketDevice.render(context))
					.catch(() => null);
				break;

			}

			case 'pay' :
				this.lost.delete(this.current.draft);
				this.pay(context).catch(() => null);
				break;

			case 'cancel' :
				this.lost.delete(this.current.draft);
				this.cancel(context).catch(() => null);
				break;

			case 'charge' :
				this.lost.delete(this.current.draft);
				this.charge(context, node, parseInt(node.dataset.method), (node.dataset.marketDeviceReader === undefined) ? null : parseInt(node.dataset.marketDeviceReader)).catch(() => null);
				break;

			case 'paymentExcess' :
				this.play(context, {action: 'paymentExcess'});
				break;

			case 'notPaid' :
				this.notPaid(context).catch(() => null);
				break;

			case 'payOtherwise' :
				this.payOtherwise();
				break;

			case 'setAsideRefused' :
				this.setAsideRefused(context, node).catch(() => null);
				break;

			case 'ticket' :
				this.printTicket(context).catch(() => null);
				break;

			case 'ticketEmail' :
				this.openTicketEmail();
				break;

			case 'customer' :
				this.openCustomer();
				break;

			case 'correct' :
			case 'reverse' :
				this.openCorrect(this.view, this.screen, this.messages, container.qs('[data-market-device-payment-state="replace"]') !== null, node.dataset.marketDeviceAction === 'correct');
				break;

			case 'discount' :
				this.openDiscount();
				break;

			case 'round' :
				this.play(context, {action: 'round'});
				break;

			case 'step' :
				this.play(context, {action: 'step', parent: parent(), delta: parseInt(node.dataset.delta)});
				break;

			case 'remove' :
				this.play(context, {action: 'remove', parent: parent()}).then(() => Merchant.hide());
				break;

			case 'paymentAdd' :
				this.lost.delete(this.current.draft);
				this.play(context, {action: 'paymentAdd', method: parseInt(node.dataset.method)});
				SellingMarketDevice.probe(context);
				break;

			case 'paymentUpdate' :
				this.lost.delete(this.current.draft);
				this.play(context, {action: 'paymentUpdate', from: method(), method: parseInt(node.dataset.method)});
				SellingMarketDevice.probe(context);
				break;

			case 'paymentReplace' :
				this.replacePayment(context, method(), parseInt(node.dataset.method)).catch(() => null);
				break;

			case 'paymentRemove' :
				this.lost.delete(this.current.draft);
				this.play(context, {action: 'paymentRemove', method: method()});
				break;

			case 'paymentFill' :
				this.lost.delete(this.current.draft);
				this.play(context, {action: 'paymentFill', method: method()});
				break;

			case 'chargeSend' :
				SellingMarketDeviceCharge.send(context, node, this.current.draft, parseInt(node.dataset.marketDeviceReader)).catch(() => null);
				break;

			case 'chargeRemainder' :
				SellingMarketDeviceCharge.sendRemainder(context, node, this.current.draft).catch(() => null);
				break;

			case 'chargeCancel' :
				SellingMarketDeviceCharge.cancel(context, node, this.view).catch(() => null);
				break;

			case 'chargeRetry' :
				SellingMarketDeviceCharge.retry(context, node, this.view).catch(() => null);
				break;

			case 'chargeOtherwise' :
				SellingMarketDeviceCharge.otherwise(context, this.view).catch(() => null);
				break;

			case 'chargeAccepted' :
			case 'chargeFound' :
				SellingMarketDeviceCharge.accept(context, this.view).catch(() => null);
				break;

			case 'chargeRefused' :
				SellingMarketDeviceCharge.refuse(context, node, this.view).catch(() => null);
				break;

			case 'chargeNotFound' :
				SellingMarketDeviceCharge.reject(context, this.view).catch(() => null);
				break;

			case 'wallet' :
				this.lost.delete(this.current.draft);
				SellingMarketDeviceWallet.request(context, node, this.view).catch(() => null);
				break;

			case 'walletCharge' :
				this.lost.delete(this.current.draft);
				SellingMarketDeviceWallet.request(context, node, this.view, null, true).catch(() => null);
				break;

			case 'walletUpdate' :
				this.lost.delete(this.current.draft);
				SellingMarketDeviceWallet.request(context, node, this.view, method()).catch(() => null);
				break;

			case 'walletRead' :
				SellingMarketDeviceWallet.restore(context, node, this.view).catch(() => null);
				break;

		}

		return true;

	}

	/**
	 * Le nœud de la vente dessinée d'où part le clic : la cible elle-même, ou le bouton du menu ouvert quand le clic
	 * vient d'un menu, que Lime.Dropdown a déplacé sous `body`. Null quand le clic n'a rien à voir avec la vente.
	 */
	static getOrigin(container, target) {

		if(container.contains(target)) {
			return target;
		}

		if(target.closest('.dropdown-list') === null) {
			return null;
		}

		const button = qs('[data-dropdown-display]');

		return (button !== null && container.contains(button)) ? button : null;

	}

	/**
	 * Les envois que l'écran de la vente prend à son compte, confiés par SellingMarketDevice.submit() : le pavé d'une
	 * ligne, lu champ par champ, le panneau de remise et celui du client. Rend vrai quand l'envoi est le sien.
	 */
	static submit(event, context) {

		const form = event.target;
		const container = this.getContainer();

		if(
			(form instanceof HTMLFormElement) === false ||
			this.view === null
		) {
			return false;
		}

		const panel = form.closest('#panel-market-device-discount');
		const panelCustomer = form.closest('#panel-market-device-customer');
		const panelTicketEmail = form.closest('#panel-market-device-ticket-email');

		if(panel === null && panelCustomer === null && panelTicketEmail === null && (container === null || container.contains(form) === false)) {
			return false;
		}

		event.preventDefault();
		event.stopImmediatePropagation();

		// La vente payée ne se modifie plus, mais son ticket se demande
		if(panelTicketEmail !== null) {
			this.submitTicketEmail(context, form).catch(() => null);
			return true;
		}

		if(this.view.remembered === true || this.view.paying === true) {
			return true;
		}

		if(panelCustomer !== null) {
			this.submitCustomer(context, form);
			return true;
		}

		// Le pavé et la remise changent les articles, que la vente ouverte d'une caisse clôturée ne reçoit plus (click())
		if(
			this.view.sealed === false &&
			SellingMarketDevice.isClosed()
		) {
			Lime.Alert.showStaticError(this.messages['MarketDevice::draftClosed']);
			return true;
		}

		if(panel !== null) {

			this.play(context, {
				action: 'discount',
				discountPercent: form.qs('[name="discountPercent"]').value,
				discountValue: form.qs('[name="discountValue"]').value
			}).then(played => {

				if(played) {
					SellingMarketDevice.closePanel();
				}

			});

			return true;

		}

		const parent = parseInt(form.closest('.merchant').dataset.item);

		// Un champ verrouillé porte la valeur que la ligne déduit : comme l'envoi en ligne, qui ne poste pas un champ
		// désactivé, le pavé ne la donne pas
		const read = name => {
			const input = form.qs('[name="'+ name +'['+ parent +']"]');
			return (input === null || input.disabled) ? null : input.value;
		};

		this.play(context, {
			action: 'line',
			parent: parent,
			locked: form.qs('[name="locked['+ parent +']"]').value,
			number: read('number'),
			unitPrice: read('unitPrice'),
			unitPriceDiscount: read('unitPriceDiscount'),
			price: read('price'),
			packaging: read('packaging')
		}).then(played => {

			if(played) {
				Merchant.hide();
			}

		});

		return true;

	}

	/** Le montant d'un règlement, changé dans son champ. */
	static change(event) {

		const field = event.target.closest('[data-market-device-field="amount"]');
		const context = SellingMarketDevice.getContext();

		if(field === null || context === null || this.view === null || this.view.remembered === true || this.view.paying === true) {
			return;
		}

		this.play(context, {
			action: 'paymentAmount',
			method: parseInt(field.closest('[data-market-device-payment]').dataset.marketDevicePaymentMethod),
			amount: field.value
		});

	}

	/**
	 * Le geste `gesture` joué sur la vente en cours ouverte, puis la vente redessinée depuis ce qui est écrit. Un
	 * refus montre le message de l'écran en ligne et laisse la vente telle quelle. Rend vrai quand le geste est écrit,
	 * ou, sans `draw`, la vente écrite, que l'appelant dessine lui-même.
	 */
	static play(context, gesture, draw = true) {

		// Le premier geste sur la vente retire le bloc d'une carte qui n'a pas atteint le TPE, comme celui d'une carte
		// qui n'est pas passée (SellingMarketDeviceDraft.apply())
		SellingMarketDeviceCharge.unreached.delete(this.current.draft);
		SellingMarketDeviceCharge.silent.delete(this.current.draft);

		return SellingMarketDeviceStore.applyDraft(context, this.current.draft, draft => SellingMarketDeviceDraft.apply(draft, gesture, this.screen))
			.then(result => {

				if(result === null) {
					this.close();
					return false;
				}

				if(result.refused !== undefined) {
					Lime.Alert.showStaticError(this.messages[result.refused]);
					return false;
				}

				if(draw === false) {
					return result;
				}

				// Le refus d'un geste précédent reste affiché jusqu'à une réponse du serveur, qu'aucun geste de la vente ne
				// demande : le geste accepté le retire, comme le ferait cette réponse
				Lime.Alert.hideStaticErrors();
				this.draw(this.getDraftView(result));

				return SellingMarketDevice.render(context).then(() => true);

			})
			.catch(() => false);

	}

	/** « Vente payée » : le délai pour annuler court, si rien ne refuse le geste (schedulePay()). */
	static pay(context) {
		return this.schedulePay(context, this.current.draft, this.view.revision, false);
	}

	/**
	 * « Encaisser » par le moyen `method` : la ligne prend le total, puis la vente se paie, ou part au TPE `reader`
	 * pour la carte, qui la paie quand elle passe. Une vente qui suit un avoir refusé n'encaisse rien, carte comprise.
	 */
	static charge(context, node, method, reader) {

		const id = this.current.draft;

		return SellingMarketDeviceStore.readDraft(context, id)
			.then(draft => (draft === null) ? false : this.readCorrectionRefused(context, draft))
			.then(refused => {

				if(refused) {
					Lime.Alert.showStaticError(this.messages['MarketDevice::payCorrectionRefused']);
					return null;
				}

				// Sans TPE, la vente passe tout de suite à « Annuler » : dessinée entre les deux, elle montrerait un instant
				// « Vente payée »
				return this.play(context, {action: 'paymentFill', method: method}, reader !== null);

			})
			.then(played => {

				if(played === null || played === false) {
					return null;
				}

				if(reader !== null) {
					return SellingMarketDeviceCharge.send(context, node, id, reader);
				}

				Lime.Alert.hideStaticErrors();

				return this.schedulePay(context, id, played.revision, false)
					.then(scheduled => (scheduled === null) ? this.redraw(context, id) : scheduled);

			});

	}

	/**
	 * La vente `id` payée, à la révision `revision` que l'écran montrait, ou à celle qu'elle a au terme pour la carte
	 * passée au TPE (`card`), dont le montant et la vente sont figés. Elle passe aussitôt dans « Ventes payées », et
	 * l'écran qui la montrait reste sur elle, payée, comme l'écran en ligne reste sur la vente qu'il vient de payer.
	 * « Annuler » prend la place de « Vente payée » pendant PAY_DELAY ms ; seul son terme lui tire un numéro (settlePay()).
	 * Rien n'est scellé ni imprimé avant : un onglet fermé pendant le délai laisse la vente en cours, sa carte payée gardée.
	 */
	static schedulePay(context, id, revision, card) {

		// La carte passée au TPE est déjà payée : l'avoir refusé se dit alors au terme, comme avant (settlePay())
		return SellingMarketDeviceStore.readDraft(context, id)
			.then(draft => (draft === null || card) ? {draft: draft, refused: false} : this.readCorrectionRefused(context, draft).then(refused => ({draft: draft, refused: refused})))
			.then(({draft, refused}) => {

				if(draft === null || this.paying.has(id)) {
					return null;
				}

				// Chaque geste qui paie passe ici, « Vente payée », « Encaisser » et la cagnotte, et la raison de l'appareil
				// se juge au geste, jamais au terme. La carte passée au TPE y échappe : le client a payé
				const refusalDevice = card ? null : SellingMarketDevice.getPayRefusal();

				if(refusalDevice !== null) {
					Lime.Alert.showStaticError(this.messages[SellingMarketDevice.PAY_REFUSALS[refusalDevice]]);
					return null;
				}

				if(refused) {
					Lime.Alert.showStaticError(this.messages['MarketDevice::payCorrectionRefused']);
					return null;
				}

				const refusedWallet = SellingMarketDeviceDraft.acceptWalletPay(draft, this.screen);

				if(refusedWallet !== null) {
					Lime.Alert.showStaticError(this.messages[refusedWallet]);
					return null;
				}

				SellingMarketDeviceWallet.forgetCustomerBalance(draft);

				const token = {};

				this.paying.set(id, {
					token: token,
					revision: revision,
					card: card,
					startedAt: Date.now(),
					timeout: setTimeout(() => this.settlePay(context, id, revision, card, token), this.PAY_DELAY)
				});

				if(this.current?.draft === id) {
					Lime.Alert.hideStaticErrors();
					this.draw(this.getOpenedView(draft));
				}

				return SellingMarketDevice.render(context);

			});

	}

	/**
	 * Vrai quand la vente en cours `draft` suit un avoir de ce service que le serveur a refusé ou mis de côté : elle ne
	 * se paie pas, et le vendeur le lit au geste, avant de faire payer le client : au terme du délai, le client aurait
	 * déjà payé.
	 */
	static readCorrectionRefused(context, draft) {

		return SellingMarketDeviceStore.read(context)
			.then(entry => (entry === null || entry.state !== 'open') ? null : SellingMarketDevice.readCreditNote(entry, draft, false))
			.then(creditNote => (creditNote === false));

	}

	/** Le symbole de la coche, lu sur l'icône du cadriciel pour que la pastille d'un remplacement suive son jeu d'icônes. */
	static getToastIcon() {

		const icon = document.createElement('div');
		icon.innerHTML = Lime.Asset.icon('check-lg');

		return icon.qs('use').getAttribute('xlink:href');

	}

	/** « Annuler » sur la vente payée : elle revient en cours, ses règlements et sa carte payée intacts, sans remboursement. */
	static undoPay(context, id, token) {

		const paying = this.paying.get(id);

		if(paying === undefined || paying.token !== token) {
			return Promise.resolve(null);
		}

		clearTimeout(paying.timeout);
		this.paying.delete(id);

		return this.open(context, {draft: id})
			.then(() => SellingMarketDevice.render(context))
			.catch(() => null);

	}

	/**
	 * Le ticket demandé pendant le délai, `ticket` ou `ticketEmail` : la vente prend son numéro sans attendre le terme,
	 * puis le ticket sort de la vente numérotée. Refusée, elle se rouvre avec son message, sans ticket.
	 */
	static settleNow(context, id, action) {

		const paying = this.paying.get(id);

		if(paying === undefined || paying.token === null) {
			return Promise.resolve(null);
		}

		clearTimeout(paying.timeout);

		return this.settlePay(context, id, paying.revision, paying.card, paying.token).then(() => {

			if(this.view === null || this.view.sealed !== true || this.view.paying === true || this.current?.sequence === undefined) {
				return null;
			}

			return (action === 'ticket') ? this.printTicket(context) : this.openTicketEmail();

		});

	}

	/**
	 * Le terme du délai : le jeton tombe avec « Annuler », puis la vente prend son numéro (SellingMarketDevice.pay()), et
	 * son issue se montre par settlePayResult(). La raison de l'appareil, jugée au geste (pay()), ne se rejuge pas : une
	 * caisse clôturée ou un réseau coupé pendant le délai ne rendent pas au vendeur une vente que le client a payée.
	 */
	static settlePay(context, id, revision, card, token) {

		const paying = this.paying.get(id);

		if(paying === undefined || paying.token !== token) {
			return Promise.resolve(null);
		}

		this.paying.set(id, {...paying, token: null});

		if(this.current?.draft === id) {
			this.getContainer()?.qs('[data-market-device-action="payUndo"]', node => node.remove());
		}

		const read = (revision === null) ? SellingMarketDeviceStore.readDraft(context, id).then(draft => draft?.revision ?? 0) : Promise.resolve(revision);

		return read
			.then(revisionRead => SellingMarketDevice.pay(context, id, revisionRead, this.screen, card))
			.then(result => this.settlePayResult(context, id, result))
			// Une lecture ou un numéro qui échoue rend la vente à la caisse, rouverte comme une vente refusée
			// (settlePayResult()) : gardée dans paying, elle resterait payée sans numéro et sans geste
			.catch(() => {
				this.paying.delete(id);
				return this.reopen(context, id)
					.then(() => Lime.Alert.showStaticError(this.messages['MarketDevice::payFailed']))
					.then(() => SellingMarketDevice.render(context));
			});

	}

	/**
	 * L'issue du numéro tiré pour la vente `id`, payée ou annulée : refusée ou changée entre-temps, elle se rouvre avec
	 * son message, jamais en silence. Un poste qui ne vend plus, ou une vente effacée par un autre onglet, se montrent
	 * par le rendu de la caisse.
	 */
	static settlePayResult(context, id, result) {

		this.paying.delete(id);

		// La vente payée que l'écran montrait s'y relit sous son numéro, avec son ticket
		if(result === 'queued' && this.current?.draft === id && this.getScreen() !== null) {
			return this.openSealed(context, this.view.createdAt).then(() => SellingMarketDevice.render(context));
		}

		if(['queued', 'closed', 'missing'].includes(result)) {
			return SellingMarketDevice.render(context);
		}

		const message = (result === 'changed') ? 'MarketDevice::payChanged' : result.refused;

		return this.reopen(context, id)
			.then(() => Lime.Alert.showStaticError(this.messages[message]))
			.then(() => SellingMarketDevice.render(context));

	}

	/**
	 * La vente en cours `id` rouverte sur l'écran de la caisse, qui a pu être quitté pendant le délai (Réglages,
	 * Postes) : la vente reste alors dans « Ventes en cours », et seul son message se montre.
	 */
	static reopen(context, id) {
		return (this.getScreen() === null) ? Promise.resolve() : this.open(context, {draft: id});
	}

	/** La vente du poste en cours commencée à `createdAt` ouverte sous son numéro, quand l'appareil la garde. */
	static openSealed(context, createdAt) {

		return this.readSales(context, null).then(sales => {

			const sale = SellingMarketDeviceQueue.findFromDraft(sales, createdAt);

			return (sale === null) ? this.close() : this.open(context, {sequence: sale.sequence, key: null});

		});

	}

	/**
	 * « Vente annulée », confirmée au geste : la vente sans règlement s'efface de l'appareil, et celle qui en porte se
	 * scelle annulée, sans pastille, puis part comme une vente payée (SellingMarketDevice.pay()). Le serveur la garde
	 * annulée, hors des totaux du marché.
	 */
	static cancel(context) {

		const id = this.current.draft;
		const revision = this.view.revision;

		return SellingMarketDeviceStore.readDraft(context, id).then(draft => {

			if(draft === null || draft.revision !== revision) {
				return this.redraw(context, id);
			}

			switch(SellingMarketDeviceDraft.getCancel(draft, this.screen)) {

				case 'erase' :
					return SellingMarketDeviceStore.deleteDraft(context, id, revision)
						.then(deleted => {
							if(deleted) {
								this.close();
							}
						})
						.then(() => SellingMarketDevice.render(context));

				case 'cancel' : {

					const refusal = SellingMarketDevice.getPayRefusal();

					if(refusal !== null) {
						Lime.Alert.showStaticError(this.messages[SellingMarketDevice.PAY_REFUSALS[refusal]]);
						return null;
					}

					Lime.Alert.hideStaticErrors();
					this.close();

					return SellingMarketDevice.pay(context, id, revision, this.screen, false, true)
						.then(result => this.settlePayResult(context, id, result));

				}

				default :
					return this.redraw(context, id);

			}

		});

	}

	/**
	 * « Vente en paiement différé », ou « Renvoyer » après un envoi resté sans réponse : la vente se fige le temps de
	 * l'envoi. Enregistrée, elle quitte l'appareil, le message de la réponse disant où la retrouver. Refusée, elle
	 * reste telle qu'elle était. Sans réponse dans le délai, elle montre ce qui reste à faire. L'issue se juge
	 * toujours sur la vente et la révision envoyées, jamais sur celle que l'écran montre au moment où elle arrive.
	 */
	static notPaid(context) {

		const id = this.current.draft;
		const revision = this.view.revision;

		this.sending.add(id);
		this.lost.delete(id);
		this.draw(this.view);

		const settle = result => {

			this.sending.delete(id);

			if(result === 'lost') {
				this.lost.set(id, revision);
			}

			if(result.refused !== undefined) {
				Lime.Alert.showStaticError(this.messages[result.refused]);
			}

			return this.redraw(context, id);

		};

		return SellingMarketDevice.notPaid(context, this.getContainer(), id, revision, this.screen)
			.then(({result, response}) => {

				// La réponse arrivée après le délai dit seule ce qu'est devenue la vente : enregistrée, elle s'efface et
				// la liste suit ; refusée alors que l'écran attend encore le choix du vendeur, rien n'a été écrit, et le
				// bloc qui le préviendrait d'un double se retire
				if(result === 'lost') {
					response.then(late => {

						const refused = (late === 'refused' || late.refused !== undefined);

						if(late === 'sent' || (refused && this.lost.get(id) === revision)) {
							this.lost.delete(id);
							this.redraw(context, id);
						}

						if(refused && late.refused !== undefined) {
							Lime.Alert.showStaticError(this.messages[late.refused]);
						}

					}).catch(() => null);
				}

				return settle(result);

			}, error => {
				this.sending.delete(id);
				return this.redraw(context, id).then(() => Promise.reject(error));
			});

	}

	/**
	 * « Mettre de côté » la vente refusée montrée (lot L4) : le serveur la met de côté sous REFUSED, pour que le gérant
	 * la reprenne ou l'écarte, et elle cesse de retenir le poste. Celle du poste en cours reste dans la liste, marquée
	 * « Mise de côté », jusqu'à l'effacement du poste, comme une vente mise de côté à l'envoi (Q6 A du lot L3) ; celle
	 * d'un poste précédent quitte l'appareil, puisqu'aucune entrée ne désigne plus sa clé, sauf si le serveur n'a pas
	 * pris l'acte de son ticket : elle reste alors pour lui, qui part aussitôt (lot R7). Refusée encore, elle reste
	 * refusée, gardée, et son bloc le dit d'un voile, sans bandeau : la réponse n'en porte pas (doSetAsideRefused). Sans
	 * réponse, rien ne change et le vendeur recommence.
	 */
	static setAsideRefused(context, node) {

		const target = this.current;

		return this.readSales(context, target.key).then(sales => {

			const sale = sales.find(sale => sale.sequence === target.sequence && sale.state === 'refused') ?? null;

			if(sale === null) {
				return SellingMarketDevice.render(context);
			}

			return SellingMarketDeviceSend.setAsideRefused(context, node, sale, SellingMarketDeviceQueue.getPending(sales, sale.sequence))
				.then(outcome => {

					const settled = SellingMarketDeviceQueue.settleSetAside(sale, outcome);

					if(settled === sale) {
						return null;
					}

					// Mise de côté, la vente n'est plus refusée : le refus de son envoi, resté affiché, ne vaut plus, comme
					// celui qu'un geste accepté retire (play())
					if(settled.state !== 'refused') {
						Lime.Alert.hideStaticErrors();
					}

					if(target.key !== null) {

						if(settled.state === 'refused') {
							return SellingMarketDeviceStore.updateSale(settled);
						}

						if(SellingMarketDeviceQueue.isTicketWaiting(settled) || SellingMarketDeviceQueue.isTicketEmailWaiting(settled)) {
							// L'acte part sans retenir le rendu de la caisse, qu'une absence de réponse ferait attendre tout le délai
							return SellingMarketDeviceStore.keepTicket(context, settled)
								.then(() => {
									SellingMarketDeviceSend.sendTickets(context).catch(() => null);
								});
						}

						return SellingMarketDeviceStore.deleteRefused(context, target.key, sale.sequence);

					}

					return SellingMarketDeviceStore.updateSale(settled)
						.then(() => SellingMarketDeviceStore.read(context))
						// Un poste terminé ne restait sur l'appareil que pour sa vente refusée
						.then(entry => (entry !== null && entry.state === 'ended') ? SellingMarketDevice.erasePoste(context, entry.key) : null);

				})
				.then(() => SellingMarketDevice.render(context))
				.then(() => {

					if(this.view !== null && this.view.refusedKept) {
						this.getContainer()?.qs('[data-market-device-show~="refused"]', block => MainJuiciness.flash(block));
					}

				});

		});

	}

	/**
	 * « Imprimer » sur la vente payée ouverte. L'original ou le duplicata se décide sur la ligne que l'appareil garde
	 * (SellingMarketDeviceTicket.print()), puis la caisse se redessine : la vente prend le cadenas une fois son ticket
	 * sorti. Un ticket refusé ou qui n'a pas pu se signer ne sort pas, et le message dit quoi faire ; un refus du
	 * serveur en ligne a déjà le sien, par la chaîne d'erreur.
	 */
	static printTicket(context) {

		return SellingMarketDeviceTicket.print(context, this.view, this.screen)
			.then(result => {

				if(result === 'refused') {
					Lime.Alert.showStaticError(this.messages['MarketDevice::ticketRefused']);
				} else if(result === 'sealFailed') {
					Lime.Alert.showStaticError(this.messages['MarketDevice::ticketSealFailed']);
				}

				return SellingMarketDevice.render(context);

			});

	}

	/**
	 * La ligne qui dit, sous les règlements de la vente payée `view`, ce qu'il advient de son ticket demandé par e-mail :
	 * à envoyer, envoyé à son heure, adresse refusée, ou parti nulle part. L'adresse tapée ne se montre que jusqu'à
	 * l'envoi, le client de la fiche par son nom.
	 */
	static getTicketEmailLine(paymentTemplate, view) {

		const request = view.ticketEmail;

		const getTime = at => {
			const date = new Date(at);
			return String(date.getHours()).padStart(2, '0') +':'+ String(date.getMinutes()).padStart(2, '0');
		};

		let variant;

		if(request.sentAt !== null) {
			variant = request.customer ? 'sentCustomer' : 'sent';
		} else if(view.setAside || request.refused === 'sale') {
			variant = 'lost';
		} else if(request.refused === 'email') {
			variant = request.customer ? 'refusedCustomer' : 'refused';
		} else {
			variant = 'waiting';
		}

		const node = paymentTemplate.content.qs('[data-market-device-ticket-email="'+ variant +'"]').cloneNode(true);

		node.qsa('[data-market-device-text="ticketEmailTo"]', text => text.textContent = request.customer ? (view.customerName ?? '') : (request.email ?? ''));
		node.qsa('[data-market-device-text="ticketEmailAt"]', text => text.textContent = getTime(request.sentAt ?? request.refusedAt));

		return node;

	}

	/**
	 * Le panneau d'envoi du ticket de la vente payée ouverte par e-mail, rendu sans réseau depuis son gabarit
	 * (MarketUi::getTicketEmailTemplate()). Quand la fiche du client de la vente a une adresse, il propose de lui
	 * envoyer, et « Autre adresse » ouvre le champ. Après un refus de l'adresse, il s'ouvre sur le champ, rempli de
	 * l'adresse refusée quand elle avait été tapée.
	 */
	static openTicketEmail() {

		const template = this.getScreen().qs('template[data-market-device-template="ticket-email"]');
		const request = this.view.ticketEmail;
		const refused = (request !== null && request.refused === 'email');

		const panel = SellingMarketDevice.renderPanel({
			id: 'panel-market-device-ticket-email',
			title: template.dataset.marketDeviceTitle.encode(),
			dialogOpen: template.dataset.marketDeviceDialogOpen,
			dialogClose: template.dataset.marketDeviceDialogClose,
			body: template.innerHTML,
			footer: template.dataset.marketDeviceFooter
		});

		const customer = panel.qs('[data-market-device-ticket-email-customer]');
		const address = panel.qs('[data-market-device-ticket-email-address]');
		const input = address.qs('[name="email"]');

		const toCustomer = (
			this.view.customer !== null &&
			this.view.customerEmail === true &&
			(refused && request.customer) === false
		);

		customer.classList.toggle('hide', toCustomer === false);
		address.classList.toggle('hide', toCustomer);
		customer.qsa('[data-market-device-text="customerName"]', text => text.textContent = this.view.customerName ?? '');

		input.value = (refused && request.email !== null) ? request.email : '';

		customer.qs('[data-market-device-action="ticketEmailOther"]').addEventListener('click', () => {
			customer.classList.add('hide');
			address.classList.remove('hide');
			input.focus();
		});

	}

	/**
	 * La demande du panneau gardée sur la ligne de la vente, puis la caisse redessinée et la file envoyée : la demande
	 * part tout de suite quand la vente est reçue et le réseau là, plus tard sinon. Le champ caché envoie à la fiche du
	 * client. Une adresse vide ne se garde pas ; une adresse mal formée se garde, le serveur la refuse et la vente dit
	 * de la corriger.
	 */
	static submitTicketEmail(context, form) {

		const view = this.view;
		const address = form.qs('[data-market-device-ticket-email-address]');
		const email = address.classList.contains('hide') ? null : form.qs('[name="email"]').value.trim();

		if(email === '') {
			Lime.Alert.showStaticError(this.messages['Sale::ticket.email']);
			return Promise.resolve();
		}

		return SellingMarketDeviceStore.requestTicketEmail(context, view.key, view.sequence, email, Date.now())
			.then(written => {

				if(written === false) {
					Lime.Alert.showStaticError(this.messages['MarketDevice::ticketRefused']);
					return;
				}

				Lime.Alert.hideStaticErrors();
				SellingMarketDevice.closePanel();

				SellingMarketDevice.send(context, view.key);

				return SellingMarketDevice.render(context);

			});

	}

	/**
	 * Le mode `to` choisi sur la ligne du règlement en mode `from` de la vente payée ouverte (lot R19, arbitrage X).
	 * L'acte se scelle sous la CryptoKey du service, s'écrit sur la ligne que la base tient, puis part avec la file,
	 * après la vente quand elle attend encore. Une vente qui n'est plus sur l'appareil, ou dont un autre onglet a
	 * imprimé le ticket, ne change pas, et le message dit pourquoi.
	 */
	static replacePayment(context, from, to) {

		if(to === this.screen.wallet) {
			return this.replaceWallet(context, from, to);
		}

		const view = this.view;
		const paymentTemplate = this.getScreen().qs('template[data-market-device-template="payment"]');

		return SellingMarketDeviceStore.read(context)
			.then(entry => {

				// L'entrée terminée a perdu sa CryptoKey dans l'écriture qui l'a terminée (SellingMarketDeviceStore.setState())
				if(entry === null || entry.key !== view.key || entry.state === 'ended') {
					return 'refused';
				}

				const replacedAt = SellingMarketDeviceQueue.getSoldAt(new Date());

				return SellingMarketDeviceSeal.sealReplace(entry.cryptoKey, view.key, view.sequence, from, to, replacedAt).then(
					seal => SellingMarketDeviceStore.replacePayment(context, view.key, view.sequence, from, to, replacedAt, seal)
						.then(written => written ? 'replaced' : 'refused'),
					() => 'sealFailed'
				);

			})
			.then(result => {

				switch(result) {

					case 'replaced' :
						Lime.Alert.hideStaticErrors();
						this.showReplaced(paymentTemplate, from, to);
						// Le verdict efface « à envoyer » de la trace : la caisse se redessine une fois l'acte parti
						SellingMarketDevice.send(context, view.key);
						break;

					case 'refused' :
						Lime.Alert.showStaticError(this.messages['MarketDevice::replaceRefused']);
						break;

					case 'sealFailed' :
						Lime.Alert.showStaticError(this.messages['MarketDevice::replaceSealFailed']);
						break;

				}

				return SellingMarketDevice.render(context);

			});

	}

	/**
	 * Le règlement de la vente de l'appareil passé en cagnotte, qui débite le client aussitôt : l'acte part sur le
	 * moment, sous l'id que le serveur a donné à la vente, et n'entre jamais dans la file, d'où l'appareil le rejouerait
	 * sans que personne ait vu le solde (\payment\PaymentMarketLib::replaceMethod()). Pris, il s'écrit sur la vente comme
	 * un remplacement déjà envoyé. Refusé, le serveur dit pourquoi quand le solde ne suffit pas.
	 */
	static replaceWallet(context, from, to) {

		const view = this.view;
		const paymentTemplate = this.getScreen().qs('template[data-market-device-template="payment"]');

		return SellingMarketDeviceStore.read(context)
			.then(entry => {

				// L'entrée terminée a perdu sa CryptoKey dans l'écriture qui l'a terminée (SellingMarketDeviceStore.setState())
				if(entry === null || entry.key !== view.key || entry.state === 'ended' || Number.isInteger(view.saleId) === false) {
					return {verdict: 'refused', refusal: null};
				}

				const replacedAt = SellingMarketDeviceQueue.getSoldAt(new Date());

				return SellingMarketDeviceSeal.sealReplaceSale(entry.cryptoKey, entry.key, view.saleId, from, to, replacedAt).then(
					seal => SellingMarketDeviceSend.sendReplace(context, {key: entry.key, sale: view.saleId}, {from, to, replacedAt, seal}).then(outcome => {

						SellingMarketDeviceSend.setNetwork(SellingMarketDeviceSend.isAnswered(outcome));

						if(outcome.disconnected !== undefined) {
							SellingMarketDeviceSend.disconnected = outcome.disconnected;
						}

						if(outcome.denied !== undefined) {
							SellingMarketDeviceSend.denied = outcome.denied;
						}

						// Le rôle retiré laisse l'acte sans jugement, et rien ne le garde ici : le vendeur lit pourquoi le mode n'a pas changé
						const verdict = (outcome.denied === true) ? 'denied' : SellingMarketDeviceQueue.getReplaceVerdict(outcome);

						if(verdict === 'taken') {
							SellingMarketDeviceWallet.forgetCustomer(view.customer);
							return SellingMarketDeviceStore.replacePayment(context, view.key, view.sequence, from, to, replacedAt, seal, true).then(() => ({verdict}));
						}

						return {verdict, refusal: outcome.refusal ?? null};

					}),
					() => ({verdict: 'sealFailed'})
				);

			})
			.then(result => {

				switch(result.verdict) {

					case 'taken' :
						Lime.Alert.hideStaticErrors();
						this.showReplaced(paymentTemplate, from, to);
						break;

					case 'refused' :
						Lime.Alert.showStaticError(result.refusal ?? this.messages['MarketDevice::replaceSaleRefused']);
						break;

					case 'denied' :
						Lime.Alert.showStaticError(this.messages['MarketDevice::replaceDenied']);
						break;

					case 'sealFailed' :
						Lime.Alert.showStaticError(this.messages['MarketDevice::replaceSealFailed']);
						break;

					// Sans réponse, sur un verrou du serveur ou une session perdue, rien n'est jugé et rien n'attend : le
					// vendeur refait le geste
					default :
						Lime.Alert.showStaticError(this.messages['MarketDevice::replaceRetry']);
						break;

				}

				return SellingMarketDevice.render(context);

			});

	}

	/** La pastille du remplacement, les noms des modes posés en texte. */
	static showReplaced(paymentTemplate, from, to) {
		this.showReplacedToast(this.labels.replaced, this.getMethodName(paymentTemplate, from), this.getMethodName(paymentTemplate, to));
	}

	static showReplacedToast(label, fromName, toName) {

		const toast = Lime.Alert.showToast({message: '', icon: this.getToastIcon()});

		toast.qs('.util-toast-text > span').textContent = label
			.replace('{from}', () => fromName)
			.replace('{to}', () => toName);

	}

	/**
	 * Le mode choisi dans le menu d'un règlement d'une vente payée que l'appareil n'a pas en mémoire, sur l'écran de la
	 * vente reçue (lot R19b, MarketUi::getSalePaymentReplace()), confié par SellingMarketDevice.click() : rend vrai
	 * quand le clic est le sien.
	 */
	static clickReplaceSale(event, context) {

		const node = event.target.closest('.dropdown-list [data-market-device-action="paymentReplace"]');

		if(node === null) {
			return false;
		}

		// Le menu ouvert est déplacé sous `body` : la ligne du règlement se retrouve par le bouton qui l'a ouvert, comme
		// dans getOrigin()
		const line = qs('[data-dropdown-display]')?.closest('[data-market-device-replace-from]') ?? null;

		if(line === null) {
			return false;
		}

		event.preventDefault();
		event.stopImmediatePropagation();

		// L'écouteur du document qui ferme le menu ne reçoit plus ce clic
		SellingMarketDevice.purgeDropdown();

		// Le second appui pendant l'envoi ne poste pas un second acte
		if(this.replacingSale) {
			return true;
		}

		// La cagnotte ne se pose qu'en ligne (replaceWallet()) : sans réseau, le geste dit d'attendre son retour
		if(node.dataset.marketDeviceReplaceWallet !== undefined && SellingMarketDeviceSend.network === 'offline') {
			SellingMarketDevice.showNetwork(node);
			return true;
		}

		this.replacingSale = true;

		this.replaceSalePayment(context, line.closest('[data-market-device-replace-sale]'), line, parseInt(node.dataset.method), node.textContent)
			.catch(() => null)
			.finally(() => this.replacingSale = false);

		return true;

	}

	/**
	 * Les deux gestes de la correction nés hors de la vente de l'appareil : « Corriger la vente » ou « Annuler la vente »
	 * depuis le menu d'une vente reçue que le serveur a rendue, dont la page n'a pas l'écran de la caisse : le menu porte
	 * ce que la vente a scellé (MarketLib::applyCorrect()), l'écran et ses messages. Et la confirmation, dans son
	 * panneau. Rend vrai quand le clic est le leur.
	 */
	static clickCorrect(event, context) {

		const item = event.target.closest('.dropdown-list [data-market-device-correct]');

		if(item !== null) {

			const sale = item.closest('[data-market-device-correct-sale]');

			event.preventDefault();
			event.stopImmediatePropagation();

			// L'écouteur du document qui ferme le menu ne reçoit plus ce clic
			SellingMarketDevice.purgeDropdown();

			// La vente neuve s'ouvrirait sur l'écran de la caisse, que seul le réseau peut rendre depuis cette page. La
			// vente d'un autre poste ne s'annule pas non plus sans réseau : l'appareil n'en a que ce que la page a lu, que
			// son poste a pu changer depuis, et l'avoir refusé à son arrivée le serait une fois le client parti
			if(
				SellingMarketDeviceSend.network === 'offline' &&
				(
					item.dataset.marketDeviceCorrect === 'correct' ||
					SellingMarketDevice.screenShown.includes('poste-'+ JSON.parse(sale.dataset.marketDeviceCorrectSale).poste) === false
				)
			) {
				SellingMarketDevice.showNetwork(item);
				return true;
			}

			this.openCorrect(
				JSON.parse(sale.dataset.marketDeviceCorrectSale),
				JSON.parse(sale.dataset.marketDeviceCorrectScreen),
				JSON.parse(sale.dataset.marketDeviceCorrectMessages),
				// Ouverte à côté de l'écran, la vente reçue se lit seule : la vente de l'appareil cachée dessous a ses lignes
				(this.getReceived() ?? document).qs('[data-market-device-replace-from]:not(.hide)') !== null,
				item.dataset.marketDeviceCorrect === 'correct'
			);

			return true;

		}

		if(event.target.closest('#panel-market-device-correct [data-market-device-correct-go]') === null) {
			return false;
		}

		event.preventDefault();
		event.stopImmediatePropagation();

		// Le second appui pendant l'écriture ne scelle pas un second avoir
		if(this.correcting === false) {

			this.correcting = true;

			this.correct(context)
				.catch(() => Lime.Alert.showStaticError(this.correctOpened.messages[this.correctOpened.recreate ? 'MarketDevice::correctRefused' : 'MarketDevice::reverseRefused']))
				.finally(() => this.correcting = false);

		}

		return true;

	}

	/**
	 * La confirmation de la correction de `origin`, ou de son annulation seule quand `recreate` est faux, sans le
	 * serveur : son gabarit est sur la page. Le renvoi vers le mode de règlement ne se lit que si une ligne de la vente
	 * le propose (`replaceable`).
	 */
	static openCorrect(origin, screen, messages, replaceable, recreate) {

		const template = document.qs('template[data-market-device-template="'+ (recreate ? 'correct' : 'reverse') +'"]');
		const amount = money(- origin.payments.reduce((sum, payment) => sum + payment.amount, 0) / 100);

		const panel = SellingMarketDevice.renderPanel({
			id: 'panel-market-device-correct',
			title: template.dataset.marketDeviceTitle.replace('{time}', () => origin.createdAt.substring(11, 19)).encode(),
			body: template.innerHTML.replaceAll('{amount}', () => amount)
		});

		if(replaceable === false) {
			panel.qs('[data-market-device-correct-same]').remove();
		}

		this.correctOpened = {origin, screen, messages, recreate};

	}

	/**
	 * La correction confirmée : la vente neuve s'ouvre à la place de l'origine, ou le refus se dit. Annulée seulement,
	 * l'origine se relit avec son avoir : sur l'écran de la caisse, qui la garde, ou sur la page du serveur une fois
	 * l'avoir parti, cette page ne lisant que ce que le serveur a reçu.
	 */
	static correct(context) {

		const {origin, screen, messages, recreate} = this.correctOpened;

		// La suite attend que le panneau ait quitté l'historique : elle ouvre une vente ou navigue
		return SellingMarketDevice.correct(context, origin, screen, recreate).then(result => SellingMarketDevice.closePanel().then(() => result)).then(result => {

			if(result.refused !== undefined) {
				Lime.Alert.showStaticError(messages[result.refused]);
				return null;
			}

			Lime.Alert.hideStaticErrors();

			if(recreate === false) {

				// La vente reçue ouverte à côté de l'écran se relit comme sa page, une fois l'avoir reçu
				if(this.getReceived() !== null) {
					return result.sent.then(() => (SellingMarketDeviceSend.network === 'online') ? this.refreshReceived(context) : null);
				}

				if(this.getScreen() !== null) {
					return this.open(context, this.current).then(() => SellingMarketDevice.render(context));
				}

				// La page se relit une fois l'avoir reçu. Sans réseau, l'envoi qui a échoué l'a repeinte : la vente annulée, ses
				// gestes grisés et l'avoir « à envoyer » dans la liste, que la reprise enverra
				return result.sent.then(() => (SellingMarketDeviceSend.network === 'online') ? SellingMarketDevice.navigate(location.href) : null);

			}

			return this.show(context, {draft: result.draft})
				.then(() => SellingMarketDevice.render(context))
				.then(() => this.restoreCorrectCustomer(context, result.draft, origin, screen));

		});

	}

	/**
	 * Le client de `origin` reposé sur la vente neuve `id`, avec sa grille, que seul le serveur connait : sans réseau, ou
	 * sans son nom, que l'appareil ne garde pas toujours, elle reste sans client. La remise reste celle qu'elle a
	 * reprise (`discount` à 0), et le geste vaut pour `id` même si le vendeur a ouvert une autre vente entre-temps.
	 */
	static restoreCorrectCustomer(context, id, origin, screen) {

		if(origin.customer === null || origin.customerName === null || SellingMarketDeviceSend.network === 'offline') {
			return null;
		}

		return SellingMarketDeviceSend.query()
			.method('get')
			.url('/selling/marketDevice:grid?market='+ context.market +'&customer='+ origin.customer)
			.fetch()
			.then(json => {

				if(Array.isArray(json.grid) === false) {
					return null;
				}

				// Comme au choix du client : la vente neuve propose la cagnotte au solde du moment
				SellingMarketDeviceWallet.setBalance(id, json.customerWallet, origin.customer);

				return SellingMarketDeviceStore.applyDraft(context, id, draft => SellingMarketDeviceDraft.apply(draft, {
					action: 'customer',
					customer: origin.customer,
					customerName: origin.customerName,
					customerWallet: (typeof json.customerWallet === 'number'),
					discount: 0,
					grid: Object.fromEntries(json.grid.map(({parent, ...article}) => [parent, article]))
				}, screen));

			})
			.then(result => {

				if(result === null || result.refused !== undefined) {
					return null;
				}

				if(this.current !== null && this.current.draft === id) {
					this.draw(this.getDraftView(result));
				}

				return SellingMarketDevice.render(context);

			})
			.catch(() => null);

	}

	/**
	 * Le mode `to` sur le règlement de la ligne `line` d'une vente payée que l'appareil n'a pas en mémoire (lot R19b,
	 * arbitrage Y). L'acte se scelle sous la CryptoKey du service et part sur le moment, hors de la file : la page de la
	 * vente reçue ne s'ouvre qu'en ligne, et le vendeur qui n'a pas de réponse refait le geste, que le serveur reconnait
	 * s'il l'a déjà pris. La page se relit une fois le geste jugé, avec les règlements et la trace du serveur.
	 */
	static replaceSalePayment(context, wrapper, line, to, toName) {

		const messages = JSON.parse(wrapper.dataset.marketDeviceMessages);
		const sale = parseInt(wrapper.dataset.marketDeviceReplaceSale);
		const from = parseInt(line.dataset.marketDeviceReplaceFrom);
		const fromName = line.qs('.dropdown-toggle').textContent;

		// Le solde qui ne couvre pas la cagnotte, que le serveur dit à la place du refus commun
		let refusal = null;

		return SellingMarketDeviceStore.read(context)
			.then(entry => {

				// L'entrée terminée a perdu sa CryptoKey dans l'écriture qui l'a terminée (SellingMarketDeviceStore.setState())
				if(entry === null || entry.state === 'ended') {
					return 'ended';
				}

				const replacedAt = SellingMarketDeviceQueue.getSoldAt(new Date());

				return SellingMarketDeviceSeal.sealReplaceSale(entry.cryptoKey, entry.key, sale, from, to, replacedAt).then(
					seal => SellingMarketDeviceSend.sendReplace(context, {key: entry.key, sale}, {from, to, replacedAt, seal}).then(outcome => {

						SellingMarketDeviceSend.setNetwork(SellingMarketDeviceSend.isAnswered(outcome));

						if(outcome.disconnected !== undefined) {
							SellingMarketDeviceSend.disconnected = outcome.disconnected;
						}

						if(outcome.denied !== undefined) {
							SellingMarketDeviceSend.denied = outcome.denied;
						}

						refusal = outcome.refusal ?? null;

						// Le rôle retiré laisse l'acte sans jugement, et rien ne le garde ici : le vendeur lit pourquoi le mode n'a pas changé
						return (outcome.denied === true) ? 'denied' : SellingMarketDeviceQueue.getReplaceVerdict(outcome);

					}),
					() => 'sealFailed'
				);

			})
			.then(result => {

				switch(result) {

					case 'taken' :
						Lime.Alert.hideStaticErrors();
						this.showReplacedToast(messages.replaced, fromName, toName);

						if(wrapper.dataset.marketDeviceReplaceCustomer !== undefined && to === this.screen.wallet) {
							SellingMarketDeviceWallet.forgetCustomer(parseInt(wrapper.dataset.marketDeviceReplaceCustomer));
						}

						break;

					case 'refused' :
						Lime.Alert.showStaticError(refusal ?? messages['MarketDevice::replaceSaleRefused']);
						break;

					case 'denied' :
						Lime.Alert.showStaticError(messages['MarketDevice::replaceDenied']);
						return SellingMarketDevice.render(context);

					// Le poste fermé n'a plus de quoi sceller : rien ne part, la page reste telle quelle
					case 'ended' :
						Lime.Alert.showStaticError(messages['MarketDevice::replaceService']);
						return SellingMarketDevice.render(context);

					case 'sealFailed' :
						Lime.Alert.showStaticError(messages['MarketDevice::replaceSealFailed']);
						return SellingMarketDevice.render(context);

					// Sans réponse, sur un verrou du serveur ou une session perdue, rien n'est jugé : la marque dit la session à
					// rétablir
					default :
						Lime.Alert.showStaticError(messages['MarketDevice::replaceRetry']);
						return SellingMarketDevice.render(context);

				}

				if(this.getReceived() !== null) {
					return this.refreshReceived(context);
				}

				return new Ajax.Navigation()
					.url(location.pathname + location.search)
					.skipHistory()
					.fetch();

			});

	}

	/**
	 * La vente `id` redessinée telle que l'appareil la garde, si l'écran la montre encore, puis la marque et la liste :
	 * une vente effacée se ferme par la liste, qui ne la porte plus.
	 */
	static redraw(context, id) {
		return this.redrawSale(context, id).then(() => SellingMarketDevice.render(context));
	}

	/**
	 * La vente `id` seule redessinée, si l'écran la montre encore, sans la marque ni la liste : ce que l'onglet apprend
	 * de la cagnotte de son client ne change ni l'une ni l'autre, et une liste redessinée recharge chaque pastille.
	 */
	static redrawSale(context, id) {

		const shown = (this.current !== null && this.current.draft === id && this.getContainer() !== null);

		return (shown ? SellingMarketDeviceStore.readDraft(context, id) : Promise.resolve(null))
			.then(draft => {

				if(draft !== null && this.current !== null && this.current.draft === id) {
					this.draw(this.getOpenedView(draft));
				}

			});

	}

	/**
	 * « Encaisser autrement » : le bloc de l'envoi sans réponse se ferme et le menu des modes de règlement s'ouvre,
	 * celui d'un règlement posé ou celui d'une vente qui n'en a aucun.
	 */
	static payOtherwise() {

		this.lost.delete(this.current.draft);
		this.draw(this.view);

		const toggle = this.getContainer().qs('.payment-methods [data-dropdown]');

		// Le moyen se change dans le menu de la ligne, ouvert d'office : il ne reste qu'à choisir
		if(toggle !== null) {
			Lime.Dropdown.open(toggle, toggle.dataset.dropdown);
		}

	}

	/**
	 * Le panneau du client, ouvert sur le client de la vente comme `SaleUi::updateCustomer()` le présente. Le choix
	 * fait dans la recherche est gardé tel que la réponse le rend (id, nom, remise), pour que l'enregistrement le joue
	 * sans réseau.
	 */
	static openCustomer() {

		const template = this.getScreen().qs('template[data-market-device-template="customer"]');

		const panel = SellingMarketDevice.renderPanel({
			id: 'panel-market-device-customer',
			title: ((this.view.customer === null) ? template.dataset.marketDeviceTitleNone : template.dataset.marketDeviceTitle).encode(),
			body: template.innerHTML
		});

		const input = panel.qs('[data-autocomplete-field]');

		if(this.view.customer !== null) {
			AutocompleteField.apply(input, {value: this.view.customer, itemText: this.view.customerName});
		}

		this.chosen = (this.view.customer === null) ? null : {
			customer: this.view.customer,
			customerName: this.view.customerName,
			discount: 0
		};

		// Le choix est émis sur le champ, qui ne le fait pas remonter : en plein écran, le champ attend sous `body`
		input.addEventListener('autocompleteSelect', event => {

			this.chosen = (event.detail.value === '') ? null : {
				customer: parseInt(event.detail.value),
				customerName: event.detail.name,
				discount: event.detail.discount
			};

		});

	}

	/**
	 * La recherche du client qui n'aboutit pas, sans réseau ou refusée, dit pourquoi elle ne rend rien à la place de
	 * la liste : la vente continue sans client. Le cadriciel ne montre rien d'une recherche échouée.
	 */
	static showOffline(event) {

		const input = event.detail.trigger;

		if(
			event.detail.failed !== true ||
			(input instanceof HTMLElement) === false ||
			input.dataset.marketDeviceOffline === undefined
		) {
			return;
		}

		AutocompleteField.source(input, [
			{type: 'disabled', itemHtml: input.dataset.marketDeviceCreate},
			{type: 'title', itemHtml: input.dataset.marketDeviceOffline.encode()}
		]);
		AutocompleteField.getDropdown(input).qs('li', item => item.classList.add('autocomplete-list-empty'));

	}

	/**
	 * Le client du panneau enregistré sur la vente : le choix gardé, ou aucun quand le champ a été vidé. Un texte tapé
	 * sans choix n'est pas un client. Le même client ne rejoue rien, sa remise ne s'appliquant qu'au choix. Un client
	 * choisi vient avec sa grille, lue sur le moment et gardée avec la vente : sans réponse, la vente reste telle
	 * qu'elle était et le panneau reste ouvert. Un refus du serveur passe par la chaîne d'erreur.
	 */
	static submitCustomer(context, form) {

		const input = form.qs('[data-autocomplete-field]');
		const hidden = form.qs('input[type="hidden"][name="customer"]');
		const selected = (hidden !== null && hidden.value !== '');

		if(selected === false && input.value !== '') {
			Lime.Alert.showStaticError(this.messages['Sale::customer.check']);
			return;
		}

		const chosen = selected ? this.chosen : null;

		if((chosen === null ? null : chosen.customer) === this.view.customer) {
			SellingMarketDevice.closePanel();
			return;
		}

		const play = gesture => this.play(context, gesture).then(played => {

			if(played) {
				SellingMarketDevice.closePanel();
			}

		});

		// Le solde se pose avant le geste, que le dessin qui le suit écrit sur la case Cagnotte. Un geste refusé laisse la
		// vente sans case : elle porte déjà une ligne de cagnotte (SellingMarketDeviceDraft.acceptWalletGesture())
		const id = this.view.id;

		if(chosen === null) {
			SellingMarketDeviceWallet.forget(id);
			play({action: 'customer', customer: null});
			return;
		}

		const query = SellingMarketDeviceSend.query(form);
		const network = SellingMarketDeviceSend.network;

		query
			.method('get')
			.url('/selling/marketDevice:grid?market='+ context.market +'&customer='+ chosen.customer)
			.fetch()
			.then(json => {

				SellingMarketDeviceSend.setNetwork(true);

				if(Array.isArray(json.grid) === false) {
					return;
				}

				SellingMarketDeviceWallet.forget(id);
				SellingMarketDeviceWallet.setBalance(id, json.customerWallet, chosen.customer);

				play({
					action: 'customer',
					customer: chosen.customer,
					customerName: chosen.customerName,
					customerEmail: (json.customerEmail === true),
					customerWallet: (typeof json.customerWallet === 'number'),
					discount: chosen.discount,
					grid: Object.fromEntries(json.grid.map(({parent, ...article}) => [parent, article]))
				});

			}, () => {

				const failure = SellingMarketDeviceQueue.getFailure(query.status);

				SellingMarketDeviceSend.setNetwork(failure !== 'unanswered');

				if(failure === 'unanswered') {
					Lime.Alert.showStaticError(input.dataset.marketDeviceOffline);
				}

			})
			// La marque se redessine comme après une lecture du poste, sur un réseau qui a changé seulement
			.then(() => (SellingMarketDeviceSend.network === network) ? null : SellingMarketDevice.render(context).catch(() => null));

	}

	/** Le panneau de remise, ouvert sur la remise de la vente comme `SaleUi::getDiscountForm()` la présente. */
	static openDiscount() {

		const template = this.getScreen().qs('template[data-market-device-template="discount"]');
		const discount = (this.view.discountPercent > 0 || this.view.discountValue > 0);

		const panel = SellingMarketDevice.renderPanel({
			id: 'panel-market-device-discount',
			title: (discount ? template.dataset.marketDeviceUpdate : template.dataset.marketDeviceAdd).encode(),
			body: template.innerHTML
		});

		const type = (this.view.discountValue > 0 && this.view.discountPercent === 0) ? 'value' : 'percent';

		panel.qs('[name="discountPercent"]').value = this.view.discountPercent;
		// Une remise en euros se rouvre à ses centimes, « 0,50 » et non « 0,5 », comme le champ d'un règlement
		panel.qs('[name="discountValue"]').value = (this.view.discountValue === 0) ? 0 : (this.view.discountValue / 100).toFixed(2);
		panel.qs('[name="discountType"]').value = type;
		panel.qs('[name="discountPercent"]').classList.toggle('hide', type !== 'percent');
		panel.qs('[name="discountValue"]').classList.toggle('hide', type !== 'value');

	}

	/**
	 * Les ventes de l'appareil dans la liste, rangées à leur heure parmi celles que la page a rendues : ses ventes en cours, ses
	 * ventes payées qui attendent leur envoi ou qu'on a refusées, et ses ventes reçues que la liste du serveur ne porte
	 * pas encore. Les compteurs, celui de l'en-tête compris, ajoutent les siennes à ceux du serveur. Une vente payée
	 * qui n'attend plus a été reçue : la liste du serveur se relit, qui la porte, et sans réseau la vente reste listée
	 * comme reçue. Puis la vente ouverte suit ce qu'elle est devenue, changée par un autre onglet, payée ou reçue.
	 */
	static list(context, sales, previous, drafts) {

		SellingMarketDeviceCharge.resume(context, drafts);

		const entry = SellingMarketDevice.getRemembered(context)?.entry ?? null;
		this.correctionsRefused = new Set(drafts.filter(draft => SellingMarketDeviceQueue.isCorrectionRefused(draft, entry, sales)).map(draft => draft.id));

		const lines = this.paintList(context, sales, previous, drafts);

		SellingMarketDeviceWallet.setDebiting(
			sales.map(sale => this.getSealedView(sale)).filter(view => view !== null),
			drafts.filter(draft => this.paying.has(draft.id))
		);

		if(this.view !== null && this.view.network === 'offline' && SellingMarketDeviceSend.network === 'online') {
			SellingMarketDeviceWallet.retryCustomers();
		}

		this.follow(context, drafts, sales, previous);

		// Une vente reçue ou le réseau revenu rendent lisible le solde que la carte de la vente ouverte ne montre pas
		if(this.view !== null && this.getContainer() !== null) {
			SellingMarketDeviceWallet.readCustomer(context, this.getContainer(), this.view);
		}

		const listed = this.getListed(lines);

		if(
			this.listed !== null &&
			this.listed.some(sequence => listed.includes(sequence) === false)
		) {
			this.listed = listed;
			return this.refreshList(context);
		}

		this.listed = listed;

		return Promise.resolve();

	}

	/**
	 * Les lignes de l'appareil dessinées dans la liste, sans rien attendre ni rien envoyer : la mémoire de la caisse
	 * les repeint ainsi avant la relecture (SellingMarketDevice.paint()). Les lignes que la liste du serveur porte déjà
	 * se lisent sur la page, pour n'être jamais comptées deux fois.
	 */
	static paintList(context, sales, previous, drafts) {

		const shown = Array.from(document.querySelectorAll('.market-sales-item[id^="market-sale-"]'), node => parseInt(node.id.substring('market-sale-'.length)));
		const lines = SellingMarketDeviceDraft.listLines(drafts, sales, shown, previous, Array.from(this.paying.keys()));

		this.drafts = drafts;
		this.drawList(context, lines);
		this.drawCorrectPairs(sales);
		this.drawCorrectedSale(sales);

		return lines;

	}

	/**
	 * Les ventes scellées du poste en cours, payées ou annulées, qui attendent, qu'on a refusées ou mises de côté,
	 * celles dont le départ fait relire la liste. Celles d'un poste précédent n'en sont pas : la liste du serveur n'en
	 * porte jamais.
	 */
	static getListed(lines) {
		return lines.filter(line => line.list !== 'draft' && line.draft === undefined && line.sign !== 'sent' && line.key === null).map(line => line.id);
	}

	/**
	 * Les ventes de la file à l'ouverture de la page, que la liste du serveur rendue avec elle ne porte pas : la reprise
	 * peut les envoyer avant le premier dessin (SellingMarketDevice.synchronize(), sur un poste dont on a demandé la
	 * fermeture), et leur départ fait alors relire la liste comme celui de toute vente que la liste montrait.
	 */
	static prime(sales) {

		if(this.listed === null) {
			this.listed = this.getListed(SellingMarketDeviceDraft.listLines([], sales, []));
		}

	}

	/**
	 * Les lignes du serveur que l'appareil sait annulées avant le serveur, par un avoir qui attend de partir ou que la
	 * liste rendue ne porte pas encore, barrées comme celles de l'appareil. La marque se retire si l'avoir est refusé,
	 * jamais celle que le serveur a posée lui-même (MarketLib::applyCorrectPair()).
	 */
	static drawCorrectPairs(sales) {

		document.qsa('[data-market-device-correct-pair]', node => {
			node.classList.remove('market-sales-item-correct-pair');
			node.removeAttribute('data-market-device-correct-pair');
		});

		sales
			.filter(sale => sale.state === 'sent' && SellingMarketDeviceQueue.isCorrectPair(sales, sale))
			.forEach(sale => {

				const node = document.getElementById('market-sale-'+ sale.saleId);

				if(node !== null && node.classList.contains('market-sales-item-correct-pair') === false) {
					node.classList.add('market-sales-item-correct-pair');
					node.dataset.marketDeviceCorrectPair = '';
				}

			});

	}

	/**
	 * La vente que montre la page du serveur quand un avoir du poste l'annule sans que le serveur l'ait encore reçu : elle
	 * prend la marque « Vente annulée » et grise « Corriger la vente » et « Annuler la vente », comme sur l'appareil, le
	 * poste refusant un second avoir sur la même vente. Sa ligne se barre avec l'avoir, comme dans drawCorrectPairs(),
	 * qui ne la trouve que si le poste garde encore la vente. Refusé ou mis de côté, l'avoir n'annule rien et la vente
	 * se montre telle qu'elle est.
	 */
	static drawCorrectedSale(sales) {

		document.qsa('.dropdown-list[data-market-device-correct-sale]', list => {

			const origin = JSON.parse(list.dataset.marketDeviceCorrectSale);
			const corrected = SellingMarketDeviceQueue.isCorrected(sales, origin.seal);

			list.toggleAttribute('data-market-device-corrected', corrected);

			const line = document.getElementById('market-sale-'+ list.dataset.marketDeviceCorrectId);

			if(corrected && line !== null && line.classList.contains('market-sales-item-correct-pair') === false) {
				line.classList.add('market-sales-item-correct-pair');
				line.dataset.marketDeviceCorrectPair = '';
			}
			list.qsa('[data-market-device-shown]', node => SellingMarketDevice.showScreen(node));

			// Le ticket se retire comme le serveur le retire d'une vente qui a son avoir
			document.qsa('[data-market-device-corrected-waiting]', node => {
				node.classList.toggle('hide', corrected === false);
				node.closest('.market-checkout-head').qs('.market-checkout-button', button => button.classList.toggle('hide', corrected));
			});

		});

	}

	/**
	 * Les lignes des ventes que l'appareil garde, dans la colonne des ventes. Une ligne déjà dessinée garde son nœud et
	 * ne reçoit que ce qui a changé, une ligne neuve se clone, une ligne qui n'est plus se retire : la colonne ne
	 * clignote pas à chaque rendu de la caisse, et la pastille d'une ligne ne se redemande pas. L'ordre est celui d'un
	 * dessin sur une colonne vide.
	 */
	static drawList(context, lines) {

		const template = document.querySelector('template[data-market-device-template="list"]');
		const nodes = new Map();

		document.qsa('[data-market-device-line]', node => nodes.set(this.getLineIdentity(node.dataset.marketDeviceLine, node.dataset.marketDeviceKey, node.dataset.marketDeviceService ?? null), node));

		if(template === null) {
			nodes.forEach(node => node.remove());
			return;
		}

		const lists = {};
		const counts = {draft: 0, paid: 0, canceled: 0, market: 0};
		const drawn = new Set();

		document.qsa('[data-market-device-list]', list => lists[list.dataset.marketDeviceList] = list);

		lines.forEach(line => {

			const list = lists[line.list];

			if(list === undefined) {
				return;
			}

			// Une vente payée qui attend son numéro s'ouvre encore par son id de vente en cours
			const opened = (line.draft === undefined) ? line.list : 'draft';
			const identity = this.getLineIdentity(opened, line.id, line.key);

			const node = nodes.get(identity) ?? template.content.firstElementChild.cloneNode(true);

			nodes.delete(identity);

			this.drawListLine(node, line, opened);

			// La place se cherche parmi les lignes du serveur et celles déjà passées, comme sur une colonne vide
			const next = this.getListNext(list, line.at, drawn);

			let after = node.nextElementSibling;

			while(after !== null && after.dataset.marketDeviceLine !== undefined && drawn.has(after) === false) {
				after = after.nextElementSibling;
			}

			if(node.parentNode !== list || after !== next) {
				list.insertBefore(node, next);
			}

			drawn.add(node);

			if(SellingMarketDeviceShare.flashing.delete(line.id)) {
				MainJuiciness.flash(node);
			}

			counts[line.list]++;

			if(SellingMarketDeviceDraft.isEntered(line)) {
				counts.market++;
			}

		});

		nodes.forEach(node => node.remove());

		// Les ventes que les autres postes de caisse partagent, rendues par le serveur, comptent avec celles de l'appareil.
		// Celles que l'appareil partage lui-même y sont aussi, qu'il cache : il en dessine les siennes
		document.qsa('[data-market-device-shared]', node => {

			const own = (parseInt(node.dataset.marketDeviceShared) === SellingMarketDevice.id);

			node.classList.toggle('hide', own);

			if(own === false) {
				counts.draft++;
			}

		});

		// Un compteur qui n'a pas bougé ne se réécrit pas, comme une ligne
		const setCount = (counter, added) => {

			if(counter === null) {
				return;
			}

			const count = String(parseInt(counter.dataset.count) + added);

			if(counter.textContent !== count) {
				counter.textContent = count;
			}

		};

		document.qsa('[data-market-device-count]', counter => setCount(counter, counts[counter.dataset.marketDeviceCount] ?? 0));

		document.qsa('[data-market-device-drafts]', node => node.classList.toggle('hide', counts.draft === 0));

		setCount(document.getElementById('market-sales-count-'+ context.market), counts.draft + counts.paid);

		// L'en-tête compte les ventes du marché, comme le serveur : une vente refusée ou mise de côté reste listée dans
		// « Ventes payées » sans y compter
		setCount(document.getElementById('market-top-sales-'+ context.market), counts.market);

	}

	/**
	 * La ligne avant laquelle se range une ligne de l'appareil commencée à `at`, les plus récentes d'abord : la première
	 * plus ancienne, du serveur ou de l'appareil, sinon « Nouvelle vente », qui ferme la liste des ventes en cours, ou
	 * la fin de la liste.
	 */
	static getListNext(list, at, drawn) {

		// À la même seconde, la ligne de l'appareil passe devant celle du serveur : le serveur ne tient que ce que le poste
		// a déjà envoyé, donc scellé avant elle, comme l'avoir d'une correction avant la vente neuve
		return Array.from(list.children).find(node => (
			node.dataset.marketDeviceAt !== undefined &&
			(node.dataset.marketDeviceLine === undefined || drawn.has(node)) &&
			(node.dataset.marketDeviceAt < at || (node.dataset.marketDeviceAt === at && node.dataset.marketDeviceLine === undefined))
		)) ??
			list.qs('.market-sales-item-new') ??
			null;

	}

	/** Ce qui nomme une ligne de l'appareil d'un dessin à l'autre : sa liste d'ouverture, son id et la clé de son poste. */
	static getLineIdentity(opened, id, key) {
		return [opened, id, key ?? ''].join('/');
	}

	/**
	 * La ligne `line` écrite sur son nœud `node`, neuf ou déjà dessiné : un texte ou un attribut qui n'a pas changé ne se
	 * réécrit pas.
	 */
	static drawListLine(node, line, opened) {

		const setData = (name, value) => {

			if(value === null) {
				delete node.dataset[name];
			} else if(node.dataset[name] !== String(value)) {
				node.dataset[name] = value;
			}

		};

		const setText = (text, value) => {

			if(text.textContent !== value) {
				text.textContent = value;
			}

		};

		setData('marketDeviceLine', opened);
		setData('marketDeviceKey', line.id);
		setData('marketDeviceAt', line.at);
		setData('marketDeviceService', line.key);

		Object.entries({draft: 'draft', paid: 'delivered', canceled: 'canceled'}).forEach(([list, state]) => node.classList.toggle('market-sales-item-'+ state, list === line.list));
		node.classList.toggle('market-sales-item-correct-pair', line.correctPair === true);
		node.classList.toggle('selected', this.isShown(opened, line.id, line.key, line.at));

		node.qs('[data-market-device-text="label"]', text => {

			// Avec les secondes, comme les lignes du serveur que la liste montre à côté (MarketUi::getListLabel())
			const time = line.at.substring(11, 19);

			// Des fonctions, pour qu'un `$` du nom ne se lise pas comme un motif de remplacement
			if(line.correction === true) {
				setText(text, text.dataset.marketDeviceLabelCorrection.replace('{time}', () => time));
			} else if(line.customerName === null) {
				setText(text, text.dataset.marketDeviceLabel.replace('{time}', () => time));
			} else {
				setText(text, text.dataset.marketDeviceLabelCustomer.replace('{user}', () => line.customerName).replace('{time}', () => time));
			}

		});
		node.qs('[data-market-device-text="price"]', text => setText(text, money(line.price / 100)));

		// Le signe qui n'est pas celui de la ligne reste dans le nœud, masqué : la ligne en change sans se recréer
		node.qsa('[data-market-device-sign]', sign => sign.classList.toggle('hide', sign.dataset.marketDeviceSign !== line.sign));

	}

	/**
	 * La vente de la ligne `link` ouverte à côté de l'écran de la caisse, qui reste monté : la lecture que nomme la ligne
	 * (`data-market-device-received`) ne rend que la colonne de droite. La vente de l'appareil se cache sans se fermer, et
	 * l'adresse de la page de la vente s'inscrit comme une couche de l'historique, que le retour arrière quitte pour
	 * retrouver l'écran tel qu'il était. Une seconde vente reçue prend la place de la première, sur la même entrée.
	 * Deux lignes cliquées avant la première réponse se lisent l'une après l'autre, la réponse de la première pouvant
	 * arriver après celle de la seconde et repeindre le nœud : la dernière demandée se montre la dernière.
	 */
	static showReceived(link) {

		const reading = this.receivedReading.then(() => this.readShown(link));

		// Une lecture tombée en erreur ne retient pas les lignes cliquées après elle, et son appelant la voit tomber
		this.receivedReading = reading.catch(() => null);

		return reading;

	}

	static readShown(link) {

		const shown = this.getReceived();
		const received = shown ?? this.createReceived();

		return this.readReceived(received, link.dataset.marketDeviceReceived, link).then(read => {

			if(read === false) {

				if(shown === null) {
					received.remove();
				}

				return;

			}

			received.dataset.path = link.pathname;
			received.classList.remove('hide');

			this.getContainer()?.classList.add('hide');
			document.qsa('.market-default', node => node.classList.add('hide'));

			if(shown === null) {
				Lime.History.pushLayer(received, () => this.leaveReceived(received), link.href, null);
			} else {
				history.replaceState(history.state, '', link.href);
			}

			this.select();
			this.selectTop(true);

		});

	}

	/** L'onglet Ventes de la barre, et le menu qui le replie, marqués tant que la vente reçue se montre, comme sur sa page. */
	static selectTop(selected) {

		document.qsa('[id^="market-top-sales-"], [id^="market-menu-sales-"]', node => node.parentElement.classList.toggle('selected', selected));
		document.qsa('.market-top-menu', node => node.classList.toggle('selected', selected));

	}

	/** Le nœud de la vente reçue, caché jusqu'à ce que sa lecture l'ait rempli. */
	static createReceived() {

		const received = document.createElement('div');
		received.id = 'market-device-received';
		received.classList.add('hide');

		document.querySelector('.market-main-content').appendChild(received);

		return received;

	}

	/**
	 * La vente reçue `received` lue à `url`, depuis l'élément `trigger` qui la demande : vrai quand la réponse l'a
	 * remplie. Sans réponse, la caisse dit que le réseau manque (SellingMarketDevice.getAnswerless()) ; une vente qui
	 * n'est plus à lire redirige vers l'accueil de la caisse, et un vendeur qui a ouvert une autre vente entre-temps a
	 * retiré le nœud.
	 */
	static readReceived(received, url, trigger = null) {

		received.dataset.url = url;

		return ((trigger === null) ? new SellingMarketDevice.Query() : new SellingMarketDevice.Query(trigger))
			.method('get')
			.url(url)
			.fetch()
			.then(json => (json.__redirect === undefined && received.isConnected), () => false);

	}

	/** La vente reçue montrée relue avec la colonne des ventes, comme le rechargement de sa page les relirait. */
	static refreshReceived(context) {

		const received = this.getReceived();

		return this.readReceived(received, received.dataset.url).then(() => this.refreshList(context));

	}

	/**
	 * Un rechargement de la page demandé par une action du bureau, ouverte depuis la vente reçue (ticket envoyé, fiche
	 * du client) : les menus et les panneaux ouverts au-dessus d'elle se ferment, comme le ferait le rechargement, puis
	 * la vente se relit. La couche de la vente reste dans l'historique, sans quoi l'écran reviendrait le temps de la
	 * lecture.
	 */
	static reloadReceived(context) {

		const received = this.getReceived();

		qsa('.panel', panel => delete panel.dataset.close);

		SellingMarketDevice.purgeDropdown();
		Lime.Panel.purge();

		const purge = () => {

			const layers = Lime.History.getElementsOfLayers();
			const top = layers[layers.length - 1] ?? null;

			if(top === null || top === received) {
				return Promise.resolve();
			}

			return Promise.resolve(Lime.History.popLayer(top)).then(purge);

		};

		return purge().then(() => this.refreshReceived(context));

	}

	/** L'écran rendu à la vente qu'il cachait, ou à son accueil, sous l'adresse de ce qu'il montre. */
	static leaveReceived(received) {

		received.remove();

		const container = this.getContainer();

		if(container === null) {
			document.qsa('.market-default', node => node.classList.remove('hide'));
		} else {
			container.classList.remove('hide');
		}

		this.writeAddress(this.current);
		this.select();
		this.selectTop(false);

	}

	/**
	 * La vente reçue quittée, avant d'ouvrir une vente de l'appareil. Inscrite dans l'historique, elle le quitte par un
	 * retour arrière que le navigateur joue plus tard : ce qui écrit l'adresse ensuite attend la promesse rendue.
	 */
	static closeReceived() {

		const received = this.getReceived();

		if(received === null) {
			return Promise.resolve();
		}

		if(this.receivedClosing !== null) {
			return this.receivedClosing;
		}

		if(Lime.History.getElementsOfLayers().includes(received) === false) {
			this.leaveReceived(received);
			return Promise.resolve();
		}

		this.receivedClosing = Promise.resolve(Lime.History.popLayer(received)).finally(() => {
			this.receivedClosing = null;
		});

		return this.receivedClosing;

	}

	/** Vrai quand la ligne `list` de l'appareil, sous l'id `id` et la clé `key`, est la vente montrée. */
	static isShown(list, id, key, at = null) {

		if(this.getReceived() !== null || this.current === null || this.getContainer() === null) {
			return false;
		}

		// La vente payée qui prend son numéro change d'id : la liste et l'écran ne passent pas au numéro dans le même
		// dessin (settlePayResult()), et sa ligne se reconnait entre-temps à l'heure de la vente, de part et d'autre
		const settling = (
			(list !== 'draft' && this.current.draft !== undefined && this.view?.paying === true) ||
			(list === 'draft' && this.current.sequence !== undefined && this.current.key === null && this.view?.sealed === true && this.view.paying !== true)
		);

		if(settling) {
			return (at !== null && at === this.view.createdAt);
		}

		return (
			((list === 'draft') ? this.current.draft : this.current.sequence) === id &&
			(list === 'draft' || this.current.key === key)
		);

	}

	/**
	 * La ligne de la vente montrée marquée dans la liste, comme drawList() la marque. Une vente reçue l'est sur sa ligne du
	 * serveur, qui remplace la sienne (refreshList()), et celle qu'ouvre showReceived() sur la ligne qui mène à sa page.
	 */
	static select() {
		document.qsa('[data-market-device-line]', node => node.classList.toggle('selected', this.isShown(node.dataset.marketDeviceLine, parseInt(node.dataset.marketDeviceKey), node.dataset.marketDeviceService ?? null, node.dataset.marketDeviceAt ?? null)));

		const path = this.getReceived()?.dataset.path ?? null;
		const received = (path === null && this.view !== null && this.view.sealed && this.view.state === 'sent') ? 'market-sale-'+ this.view.saleId : null;

		document.qsa('.market-sales-item:not([data-market-device-line])', node => node.classList.toggle('selected', node.id === received || (path !== null && node.pathname === path)));

	}

	/**
	 * La liste du serveur relue, la vente qu'elle montre ouverte gardée, puis les ventes de l'appareil reposées. Une
	 * vente de l'appareil ouverte que le serveur vient de recevoir y est marquée sous son id, à la place de sa ligne.
	 */
	static refreshList(context) {

		const selectedNode = document.querySelector('.market-sales-item.selected:not([data-market-device-line])');
		const selected = (selectedNode !== null) ?
			selectedNode.id.replace('market-sale-', '') :
			((this.view !== null && this.view.sealed && this.view.state === 'sent' && this.getContainer() !== null) ? this.view.saleId : null);
		const url = '/selling/market:sales?id='+ context.market + ((selected === null) ? '' : '&selected='+ selected) + (Market.hasMenu() ? '&menu' : '');

		// La liste relue se rend dans SellingMarketDevice.ready : bornée au délai d'envoi, elle ne retient pas la caisse
		// plus longtemps, et la relecture suivante dessine ce qu'une réponse venue après aurait montré
		return SellingMarketDeviceSend.query()
			.method('get')
			.url(url)
			.fetch()
			.then(() => {

				// La réponse marque la vente ouverte à son envoi, le vendeur a pu en ouvrir une autre depuis. Une page sans
				// écran de caisse garde la ligne que le serveur a marquée : aucune vente de l'appareil n'y est montrée. La ligne
				// d'une vente en cours d'un autre poste ne se marque que par select()
				if(this.getReceived() !== null || (this.view !== null && this.getContainer() !== null)) {
					this.select();
				}

				return SellingMarketDevice.render(context);

			}, () => null);

	}

	/** La vente ouverte redessinée si elle a changé depuis son dessin, fermée quand l'appareil ne la montre plus. */
	static follow(context, drafts, sales, previous) {

		if(this.current === null || this.view === null || this.getContainer() === null) {
			return;
		}

		if(this.current.draft !== undefined) {

			const draft = drafts.find(draft => draft.id === this.current.draft) ?? null;

			// Une vente payée ne change plus jusqu'à son numéro, sous lequel elle se rouvre (settlePayResult()), même
			// quand l'appareil ne la garde déjà plus en cours
			if(this.paying.has(this.current.draft)) {

				if(draft !== null && this.view.paying !== true) {
					this.draw(this.getOpenedView(draft));
				}

				return;

			}

			// La carte d'une autre vente et le réseau grisent ou rendent celle de la vente ouverte (getCardReason()), et
			// avec la session, le rôle de vente et l'avoir refusé, « Vente payée » (getPayStates())
			if(draft === null) {
				this.close();
			} else if(
				this.view.remembered === true ||
				draft.revision !== this.view.revision ||
				this.getOtherCharging(draft)?.id !== this.view.otherCharging ||
				SellingMarketDeviceShare.targetsHtml !== this.view.targets ||
				SellingMarketDeviceShare.inflight.has(draft.id) !== this.view.inflight ||
				SellingMarketDeviceSend.network !== this.view.network ||
				SellingMarketDeviceSend.disconnected !== this.view.disconnected ||
				SellingMarketDeviceSend.denied !== this.view.denied ||
				this.correctionsRefused.has(draft.id) !== this.view.correctionRefused
			) {

				const networkBack = (this.view.network === 'offline' && SellingMarketDeviceSend.network === 'online');
				const view = this.getDraftView(draft);

				this.draw(view);

				// Le solde qu'une vente rouverte sans réseau n'a pas pu lire se relit au retour du réseau, sans attendre que
				// le vendeur rouvre la vente (SellingMarketDeviceWallet.restore(), qui ne relit rien quand il est connu)
				if(networkBack) {
					SellingMarketDeviceWallet.restore(context, this.getContainer(), view).catch(() => null);
				}

			}

			return;

		}

		const sale = (this.current.key === null) ?
			sales.find(sale => sale.sequence === this.current.sequence) ?? null :
			previous.find(sale => sale.key === this.current.key && sale.sequence === this.current.sequence) ?? null;
		const data = SellingMarketDevice.getRemembered(context);
		const view = (sale === null) ? null : this.getSealedView(sale, this.getPoste((data === null) ? null : data.entry, this.current.key), (this.current.key === null) ? sales : previous);

		if(view === null) {
			this.close();
		} else if(
			this.view.remembered === true ||
			view.state !== this.view.state ||
			view.refusedKept !== this.view.refusedKept ||
			view.ticket !== this.view.ticket ||
			JSON.stringify(view.ticketEmail) !== JSON.stringify(this.view.ticketEmail) ||
			view.poste !== this.view.poste ||
			view.corrected !== this.view.corrected ||
			view.correct !== this.view.correct ||
			// Un remplacement de mode de règlement écrit, pris ou refusé change la ligne du règlement et sa trace
			JSON.stringify(view.payments) !== JSON.stringify(this.view.payments) ||
			SellingMarketDeviceSend.network !== this.view.network
		) {
			this.draw(view);
		}

	}

}

// La recherche du client émet son échec depuis le champ, qui remonte jusqu'au document où qu'il soit déplacé
document.addEventListener('ajaxAfterFetch', event => SellingMarketDeviceSale.showOffline(event));
