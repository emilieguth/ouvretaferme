/**
 * La cagnotte que l'appareil fait régler pour la vente en cours (lot cagnotte-en-ligne). Le solde se lit au choix du
 * client, seulement avec le réseau, et ne quitte jamais la mémoire de l'onglet : ni la base partagée, ni le partage des
 * ventes en cours ne le portent. La case Cagnotte pose une ligne de règlement, qui se change et se retire comme une
 * autre tant que la vente n'est pas payée. Rien ne se débite avant « Vente payée » : la cagnotte se débite à la
 * réception de la vente (`MarketLib::createFromMarketDevice()`), qui la met de côté si la cagnotte ne peut plus payer.
 * Une ligne qui dépasse le solde connu se dit sous le règlement (getShown()) sans rien empêcher : « Vente payée »
 * reste le geste du vendeur, qui la paie en le sachant ou change de moyen.
 *
 * Les décisions sont des fonctions pures de SellingMarketDeviceDraft ; ici ne se tiennent que le solde et l'ordre des
 * écritures, chacune par SellingMarketDeviceCharge.write(), qui relit la vente dans sa transaction.
 */
class SellingMarketDeviceWallet {

	// Le solde de la cagnotte du client, en centimes, par id de vente : lu au choix du client, il reste à l'écran et
	// n'entre ni dans la base partagée ni dans le partage des ventes en cours
	static balances = new Map();

	// La relecture du solde en vol, par id de vente, que read() rend à une seconde demande au lieu d'en lancer une autre
	static reading = new Map();

	// Les ventes dont le vendeur a ouvert le crédit ou l'activation de la cagnotte du client au bureau, par id : le solde
	// se relit à la fermeture du panneau (refresh())
	static stale = new Set();

	// De même depuis une vente payée, par id de client : elle n'a pas de solde à relire, seulement si son client a une
	// cagnotte (refreshCustomer())
	static staleCustomers = new Set();

	// Le client a-t-il une cagnotte, par id de client, à la dernière lecture en ligne de l'onglet : une vente payée n'a
	// plus de vente en cours où le lire, et son menu ne propose ni crédit ni activation sans le savoir
	static customers = new Map();

	// Le solde de cette lecture, en centimes, par id de client : la carte de ses ventes le montre sous son nom
	static customerBalances = new Map();

	// Les clients dont une vente réglée par la cagnotte attend sa réception, par id (setDebiting()) : leur solde ne se
	// relit pas avant, le serveur rendrait celui d'avant le débit
	static debiting = new Set();

	// Les clients dont le solde se lit pour la carte de la vente ouverte, par id : une seule lecture en vol par client
	static readingCustomers = new Set();

	// Les clients dont cette lecture a échoué, par id : elle ne repart qu'à l'ouverture d'une vente ou au retour du
	// réseau (retryCustomers()), jamais en boucle sur le rendu de la caisse
	static failedCustomers = new Set();

	/**
	 * Le solde du client `customer` lu pour la vente `id`, en euros, ou retiré quand le client n'a pas de cagnotte. La
	 * lecture dit aussi si ce client a une cagnotte, ce que ses ventes payées lisent (hasCustomerWallet()).
	 */
	static setBalance(id, balance, customer) {

		if(typeof balance === 'number' && Number.isFinite(balance)) {
			this.balances.set(id, Math.round(balance * 100));
		} else {
			this.balances.delete(id);
		}

		this.setCustomer(customer, balance);

	}

	/**
	 * Ce qu'une lecture en ligne dit du client `customer` : s'il a une cagnotte, et son solde en euros. Le solde ne se
	 * retient pas tant qu'une vente réglée par sa cagnotte attend sa réception (`debiting`) : toute lecture, d'où
	 * qu'elle parte, rend alors celui d'avant le débit.
	 */
	static setCustomer(customer, balance) {

		const wallet = (typeof balance === 'number' && Number.isFinite(balance));

		this.customers.set(customer, wallet);

		if(wallet && this.debiting.has(customer) === false) {
			this.customerBalances.set(customer, Math.round(balance * 100));
		} else {
			this.customerBalances.delete(customer);
		}

	}

	/**
	 * Le solde de la cagnotte du client de la vente `view`, en centimes, que la carte de la vente montre sous le client,
	 * ou null quand l'onglet ne le connait pas ou que le client n'a pas de cagnotte. C'est la dernière lecture en ligne
	 * de ce client, la même pour toutes ses ventes, qu'une vente réglée par la cagnotte fait oublier en partant
	 * (forgetCustomerBalance()). Cette vente-là ne le montre pas avant d'être reçue : une lecture faite entre-temps
	 * rend encore le solde d'avant son débit.
	 */
	static getCustomerBalance(view) {

		if(this.hasCustomerWallet(view) !== true) {
			return null;
		}

		if(
			view.sealed &&
			(view.state === 'queued' || view.state === 'sending') &&
			view.payments.some(payment => payment.method === SellingMarketDeviceSale.screen.wallet)
		) {
			return null;
		}

		return this.customerBalances.get(view.customer) ?? null;

	}

	/**
	 * Le solde lu pour la vente en cours `draft` suit la dernière lecture de son client, qu'une autre de ses ventes a pu
	 * faire depuis : la case Cagnotte et le bloc du solde (getShown()) ne contredisent pas la carte.
	 */
	static followCustomer(draft) {

		if(draft.customer !== null && this.customerBalances.has(draft.customer)) {
			this.balances.set(draft.id, this.customerBalances.get(draft.customer));
		}

	}

	/**
	 * Les clients qui attendent un débit de leur cagnotte : ceux des ventes payées `views` de l'appareil pas encore
	 * reçues, et ceux des ventes en cours `drafts` parties payées qui n'ont pas encore leur numéro. Entre les deux, la
	 * vente n'est ni en cours ni en file, et forgetCustomerBalance() a déjà retenu son client. L'avoir d'une vente que
	 * la cagnotte a réglée est une de ces ventes payées, qui la recréditera : le solde connu de ces clients s'oublie,
	 * et se relit à la réception (readCustomer()).
	 */
	static setDebiting(views, drafts) {

		const wallet = payment => payment.method === SellingMarketDeviceSale.screen.wallet;

		this.debiting = new Set([
			...views.filter(view => (view.state === 'queued' || view.state === 'sending') && view.payments.some(wallet)),
			...drafts.filter(draft => draft.payments.some(wallet))
		].map(sale => sale.customer).filter(customer => customer !== null));

		this.debiting.forEach(customer => this.customerBalances.delete(customer));

	}

	/**
	 * Le solde du client de la vente `view` se lit-il pour sa carte : un client connu, dont l'onglet ne sait pas qu'il
	 * n'a pas de cagnotte, sans solde connu (après un rechargement, ou une vente que sa cagnotte vient de régler), avec
	 * le réseau, sans débit en attente et sans lecture déjà en échec.
	 */
	static acceptCustomerRead(view) {

		return (
			view.customer !== null &&
			this.hasCustomerWallet(view) !== false &&
			// Une cagnotte désactivée depuis : le règlement d'une vente payée dit encore qu'elle existait
			this.customers.get(view.customer) !== false &&
			this.customerBalances.has(view.customer) === false &&
			SellingMarketDeviceSend.network === 'online' &&
			this.debiting.has(view.customer) === false &&
			this.failedCustomers.has(view.customer) === false
		);

	}

	/** La carte de la vente `view` garde-t-elle la place de la ligne du solde, qu'une lecture va écrire sans la déplacer. */
	static isCustomerPending(view) {
		return (view.paying !== true && this.getCustomerBalance(view) === null && this.acceptCustomerRead(view));
	}

	/**
	 * Ce que l'onglet sait de la cagnotte du client `customer` et du solde lu pour la vente `id`, avec l'état du
	 * réseau : une relecture qui rend la même chose ne redessine rien (refresh(), refreshCustomer()).
	 */
	static getKnown(id, customer) {
		return [
			this.balances.get(id) ?? null,
			this.customers.get(customer) ?? null,
			this.customerBalances.get(customer) ?? null,
			SellingMarketDeviceSend.network
		].join('/');
	}

	/** Un geste du vendeur ou le retour du réseau : une lecture en échec peut repartir. */
	static retryCustomers() {
		this.failedCustomers.clear();
	}

	/**
	 * Le solde du client de la vente ouverte `view`, lu pour sa carte quand l'onglet ne le connait pas
	 * (acceptCustomerRead()). Une vente en cours le lit comme au retour du panneau du bureau (refresh()), une
	 * vente payée comme refreshCustomer(). Le nœud `node` porte le verrou anti-double-envoi.
	 */
	static readCustomer(context, node, view) {

		const customer = view.customer;

		if(
			this.acceptCustomerRead(view) === false ||
			this.readingCustomers.has(customer) ||
			view.paying === true ||
			(view.sealed === false && this.reading.has(view.id))
		) {
			return Promise.resolve();
		}

		this.readingCustomers.add(customer);

		// Dans la chaine : un verrou refusé lève à la pose, et ne doit pas laisser la lecture marquée en vol
		return Promise.resolve()
			.then(() => view.sealed ? this.refreshCustomer(context, node, customer) : this.refresh(context, node, view))
			.catch(() => null)
			.then(() => {

				this.readingCustomers.delete(customer);

				const read = (this.customerBalances.has(customer) || this.customers.get(customer) === false);

				if(read === false) {
					this.failedCustomers.add(customer);
				}

				// L'écran a pu passer à une autre vente de ce client pendant la lecture, que la lecture n'a pas redessinée,
				// et sans réponse la place gardée pour la ligne se rend
				const shown = SellingMarketDeviceSale.view;

				if(shown === null || shown.customer !== customer) {
					return;
				}

				if(shown.sealed) {

					if(read === false || view.sealed === false) {
						SellingMarketDeviceSale.draw(shown);
					}

				} else if(read === false || view.sealed || shown.id !== view.id) {
					return SellingMarketDeviceSale.redrawSale(context, shown.id);
				}

			});

	}

	/**
	 * Un règlement d'une vente déjà envoyée du client `customer` vient de passer en cagnotte : le serveur l'a débité en
	 * répondant, et le solde lu avant ne vaut plus pour ses autres ventes. Il revient à la prochaine lecture de ce client.
	 */
	static forgetCustomer(customer) {
		this.customerBalances.delete(customer);
	}

	/**
	 * La vente `draft` part payée : la réception débitera sa ligne de la cagnotte, et le solde lu pour son client ne
	 * vaut plus pour ses autres ventes. Il revient à la prochaine lecture de ce client.
	 */
	static forgetCustomerBalance(draft) {

		if(SellingMarketDeviceDraft.getWalletPayment(draft, SellingMarketDeviceSale.screen) !== null) {
			this.customerBalances.delete(draft.customer);
			this.debiting.add(draft.customer);
		}

	}

	/**
	 * Le client de la vente `view` a-t-il une cagnotte, ou null quand l'onglet ne le sait pas. Une vente en cours le
	 * porte, sauf écrite avant que la caisse ne connaisse la cagnotte. Une vente payée ne le scelle pas. Pour ces deux-là,
	 * un règlement par la cagnotte le prouve, sinon seule une lecture en ligne de ce client le dit.
	 */
	static hasCustomerWallet(view) {

		if(view.customer === null) {
			return null;
		}

		if(typeof view.customerWallet === 'boolean') {
			return view.customerWallet;
		}

		if(view.payments.some(payment => payment.method === SellingMarketDeviceSale.screen.wallet)) {
			return true;
		}

		return this.customers.get(view.customer) ?? null;

	}

	/**
	 * Ce que la cagnotte de la vente `draft` laissera au solde une fois payée, en centimes, ou null quand l'onglet ne
	 * connait pas le solde (SellingMarketDeviceDraft.getWalletDebit()).
	 */
	static getLeft(draft) {

		const balance = this.balances.get(draft.id);
		const debit = SellingMarketDeviceDraft.getWalletDebit(draft, SellingMarketDeviceSale.screen);

		if(balance === undefined || debit === null) {
			return null;
		}

		return balance - debit;

	}

	/**
	 * Le bloc du solde qui ne suffit pas (`low`), ou null : ce que la cagnotte de la vente `draft` débitera dépasse le
	 * solde que l'onglet connait (getLeft()). Il suit la vente et le solde à chaque rendu, sans rien retenir, et
	 * n'empêche pas de payer.
	 */
	static getShown(draft) {

		const left = this.getLeft(draft);

		return (left !== null && left < 0) ? 'low' : null;

	}

	/** La vente `draft` porte-t-elle une ligne de la cagnotte dont l'onglet ne connait pas le solde (restore()). */
	static isUnread(draft) {
		return (SellingMarketDeviceDraft.getWalletPayment(draft, SellingMarketDeviceSale.screen) !== null && this.balances.has(draft.id) === false);
	}

	/**
	 * La vente `draft` rouverte après un rechargement, que l'onglet sait réglée par la cagnotte sans plus en connaitre
	 * le solde : il se relit. Sans réseau, la vente attend (isUnread()). Le nœud `node` porte le verrou anti-double-envoi.
	 */
	static restore(context, node, draft) {

		const payment = SellingMarketDeviceDraft.getWalletPayment(draft, SellingMarketDeviceSale.screen);

		if(payment === null || this.balances.has(draft.id)) {
			return Promise.resolve();
		}

		return this.read(context, node, draft).then(() => SellingMarketDeviceSale.redrawSale(context, draft.id));

	}

	/** La vente `id` écrite par `apply`, puis redessinée si l'écran la montre, et la liste avec elle. */
	static write(context, id, apply) {
		return SellingMarketDeviceCharge.write(context, id, apply);
	}

	/**
	 * Le solde de la cagnotte du client de la vente `draft`, relu au serveur comme au choix du client, quand l'onglet
	 * ne le connait plus après un rechargement. Rend le solde en centimes, ou null sans réponse ou sans cagnotte. Le
	 * nœud `node` porte le verrou anti-double-envoi.
	 */
	static read(context, node, draft) {

		if(this.balances.has(draft.id)) {
			return Promise.resolve(this.balances.get(draft.id));
		}

		// L'ouverture de la vente et le retour du réseau (SellingMarketDeviceSale.follow()) la relisent sur le même nœud,
		// dont le verrou refuserait la seconde lecture
		if(this.reading.has(draft.id)) {
			return this.reading.get(draft.id);
		}

		const query = SellingMarketDeviceSend.query(node);

		// Le nœud porte aussi la lecture d'une autre vente et l'envoi en paiement différé : le verrou ne vaut que pour
		// la lecture de cette vente
		const reading = query
			.lockAs('wallet-'+ draft.id)
			.method('get')
			.url('/selling/marketDevice:grid?market='+ context.market +'&customer='+ draft.customer)
			.fetch()
			.then(json => {

				SellingMarketDeviceSend.setNetwork(true);

				this.setBalance(draft.id, json.customerWallet, draft.customer);

				return this.balances.get(draft.id) ?? null;

			}, () => {

				SellingMarketDeviceSend.setNetwork(SellingMarketDeviceQueue.getFailure(query.status) !== 'unanswered');

				return null;

			})
			.finally(() => this.forgetReading(draft.id, reading));

		this.reading.set(draft.id, reading);

		return reading;

	}

	/** La lecture `reading` de la vente `id` est finie, et ne s'efface que si une relecture n'a pas pris sa place (refresh()). */
	static forgetReading(id, reading) {

		if(this.reading.get(id) === reading) {
			this.reading.delete(id);
		}

	}

	/**
	 * La case Cagnotte : la vente fait régler par la cagnotte tout ce qui reste, sans que le vendeur saisisse rien, et
	 * dans le menu du règlement par le moyen `from`, la part de ce règlement, dont elle prend la place. Elle pose la
	 * ligne sans payer la vente, sauf sous « Encaisser » (`pay`), dont chaque moyen paie.
	 */
	static request(context, node, draft, from = null, pay = false) {
		return this.read(context, node, draft).then(balance => (balance === null) ? SellingMarketDeviceSale.redrawSale(context, draft.id) : this.decide(context, draft, balance, from, pay));
	}

	/**
	 * Ce que la case Cagnotte fait de la vente `draft` au solde `balance`, en centimes, à la place du moyen `from`, et
	 * la vente payée dans le même geste sous « Encaisser » (`pay`). Un solde qui ne couvre pas la ligne ne paie pas
	 * dans ce geste : le vendeur n'a pas encore lu le bloc du solde, et « Vente payée » reste à lui.
	 */
	static decide(context, draft, balance, from = null, pay = false) {

		const amount = SellingMarketDeviceDraft.getWalletAmount(draft, from, SellingMarketDeviceSale.screen);

		// Il ne reste rien à régler : la cagnotte ne pose pas de ligne à zéro, qui ne débiterait rien, et sa case se grise
		// (SellingMarketDeviceSale.drawWalletTiles())
		if(amount <= 0) {
			return SellingMarketDeviceSale.redrawSale(context, draft.id);
		}

		return this.write(context, draft.id, draftRead => this.apply(draftRead, amount, from))
			.then(draftNew => (
				pay &&
				amount <= balance &&
				draftNew !== null &&
				draftNew.refused === undefined &&
				SellingMarketDeviceDraft.isSettled(draftNew)
			) ? SellingMarketDeviceSale.schedulePay(context, draft.id, draftNew.revision, false) : draftNew);

	}

	/** La vente `draft` que la cagnotte règle à `amount` centimes, à la place du moyen `from` quand il est donné. */
	static apply(draft, amount, from) {

		return (from === null) ?
			SellingMarketDeviceDraft.setWallet(draft, amount, SellingMarketDeviceSale.screen) :
			SellingMarketDeviceDraft.setWalletFrom(draft, from, amount, SellingMarketDeviceSale.screen);

	}

	/**
	 * Le solde de la cagnotte du client de la vente `draft`, relu après son crédit ou son activation dans le panneau du
	 * bureau, que le vendeur l'ait enregistré ou non, et ce qu'il change à la vente : la case Cagnotte se propose au
	 * client dont la cagnotte vient de s'activer, et le bloc du solde suit le nouveau solde (getShown()). Seule la
	 * vente se redessine, et seulement quand la lecture a changé ce que l'onglet savait : un panneau refermé sans
	 * rien enregistrer ne touche pas l'écran. La fiche modifiée depuis la caisse se relit de même : la réponse porte
	 * le nom du client et dit s'il a une adresse e-mail, que la vente reprend. Le nœud `node` porte le verrou
	 * anti-double-envoi.
	 */
	static refresh(context, node, draft) {

		let failed = false;
		let read = {};

		const known = this.getKnown(draft.id, draft.customer);

		// Une lecture en vol tient le même verrou (read()) : la relecture part après elle, et prend sa place pour qu'une
		// lecture demandée entre-temps la reprenne au lieu de lever sur le verrou
		const reading = (this.reading.get(draft.id) ?? Promise.resolve(null))
			.then(() => {

				const query = SellingMarketDeviceSend.query(node);

				const fetched = query
					.lockAs('wallet-'+ draft.id)
					.method('get')
					.url('/selling/marketDevice:grid?market='+ context.market +'&customer='+ draft.customer)
					.fetch();

				// Après la pose du verrou : un verrou refusé lève avant, et laisse la vente à relire à sa prochaine ouverture
				// (SellingMarketDeviceSale.open())
				this.stale.delete(draft.id);

				return fetched.then(json => {

					SellingMarketDeviceSend.setNetwork(true);

					this.setBalance(draft.id, json.customerWallet, draft.customer);

					read = {name: json.customerName, email: json.customerEmail};

					return this.balances.get(draft.id) ?? null;

				}, () => {

					SellingMarketDeviceSend.setNetwork(SellingMarketDeviceQueue.getFailure(query.status) !== 'unanswered');

					failed = true;

					return null;

				});

			})
			.finally(() => this.forgetReading(draft.id, reading));

		this.reading.set(draft.id, reading);

		return reading.then(balance => {

			if(failed) {
				return null;
			}

			const wallet = (balance !== null);

			if(
				wallet !== draft.customerWallet ||
				(typeof read.name === 'string' && read.name !== draft.customerName) ||
				(typeof read.email === 'boolean' && read.email !== draft.customerEmail)
			) {
				return this.write(context, draft.id, draftRead => SellingMarketDeviceDraft.setCustomerRead(draftRead, draft.customer, {wallet, ...read}));
			}

			return (this.getKnown(draft.id, draft.customer) === known) ? null : SellingMarketDeviceSale.redrawSale(context, draft.id);

		});

	}

	/**
	 * La cagnotte du client `customer` relue après son crédit ou son activation dans le panneau du bureau ouvert depuis
	 * une vente payée, que le vendeur l'ait enregistré ou non : son menu propose alors le crédit ou l'activation d'après
	 * cette lecture. Une lecture en échec laisse ce que l'onglet savait, et une lecture qui n'apprend rien ne
	 * redessine rien.
	 */
	static refreshCustomer(context, node, customer) {

		const known = this.getKnown(null, customer);
		const query = SellingMarketDeviceSend.query(node);

		// Le nœud porte aussi d'autres envois : le verrou ne vaut que pour la lecture de ce client
		const fetched = query
			.lockAs('wallet-customer-'+ customer)
			.method('get')
			.url('/selling/marketDevice:grid?market='+ context.market +'&customer='+ customer)
			.fetch();

		// Après l'envoi : un verrou refusé lève avant, et laisse le client à relire à la prochaine fermeture
		this.staleCustomers.delete(customer);

		return fetched.then(json => {

			SellingMarketDeviceSend.setNetwork(true);

			this.setCustomer(customer, json.customerWallet);

			// Le rendu de la caisse ne redessine pas une vente payée : son menu et son solde suivent la lecture ici
			const view = SellingMarketDeviceSale.view;

			if(this.getKnown(null, customer) !== known && view !== null && view.sealed && view.customer === customer) {
				SellingMarketDeviceSale.draw(view);
			}

		}, () => {

			SellingMarketDeviceSend.setNetwork(SellingMarketDeviceQueue.getFailure(query.status) !== 'unanswered');

		});

	}

	/**
	 * La vente `view` dont le client se relira : son solde et sa fiche pour une vente en cours, pour une vente payée
	 * seulement s'il a une cagnotte, sa fiche étant scellée avec elle.
	 */
	static setStale(view) {

		if(view.sealed) {
			this.staleCustomers.add(view.customer);
		} else {
			this.stale.add(view.id);
		}

	}

	/**
	 * La vente ouverte relue quand elle est à relire (setStale()) : le panneau du bureau ouvert depuis son client vient
	 * de se fermer, ou son enregistrement vient d'être pris par la caisse (SellingMarketDevice.absorbReload()). Rend
	 * la relecture, déjà rattrapée.
	 */
	static refreshShown() {

		const context = SellingMarketDevice.getContext();
		const view = SellingMarketDeviceSale.view;
		const container = SellingMarketDeviceSale.getContainer();

		if(context === null || view === null || container === null) {
			return Promise.resolve();
		}

		if(view.sealed) {
			return this.staleCustomers.has(view.customer) ? this.refreshCustomer(context, container, view.customer).catch(() => null) : Promise.resolve();
		}

		return this.stale.has(view.id) ? this.refresh(context, container, view).catch(() => null) : Promise.resolve();

	}

	/** Le client de la vente `id` change ou la vente s'efface : ce que l'onglet savait de sa cagnotte part. */
	static forget(id) {
		this.balances.delete(id);
	}

	/**
	 * La caisse quittée pour une autre page, où une livraison marquée ou un crédit a pu changer une cagnotte : chaque
	 * solde lu devient à relire. Celui d'une vente en cours se relit à sa réouverture (SellingMarketDeviceSale.open()),
	 * celui d'une vente payée à l'ouverture qui ne le connait plus (readCustomer()).
	 */
	static sleep() {

		this.balances.forEach((balance, id) => this.stale.add(id));
		this.customerBalances.clear();

	}

	/** Le retour sur la caisse depuis le cache arrière du navigateur, qui rend la vente ouverte sans la rouvrir. */
	static wake() {

		this.sleep();

		const context = SellingMarketDevice.getContext();
		const view = SellingMarketDeviceSale.view;
		const container = SellingMarketDeviceSale.getContainer();

		if(context === null || view === null || container === null || view.customer === null) {
			return Promise.resolve();
		}

		const read = (view.sealed || this.stale.has(view.id) === false) ?
			Promise.resolve() :
			this.refresh(context, container, view);

		return read
			.catch(() => null)
			.then(() => this.readCustomer(context, container, view));

	}

}

// Le retour sur la caisse : par la navigation du produit, elle se rend de nouveau et rouvre sa vente ; depuis le cache
// arrière du navigateur, la page revient telle quelle
document.addEventListener('navigation.sleep', () => SellingMarketDeviceWallet.sleep());

window.addEventListener('pageshow', event => {
	if(event.persisted) {
		SellingMarketDeviceWallet.wake();
	}
});

// Le panneau ne remonte pas sa fermeture : seule la capture la voit passer. La relecture part dès qu'il commence à
// se fermer, pour que le solde arrive sous son fondu et non sur la caisse déjà revenue
document.addEventListener('panelClose', () => SellingMarketDeviceWallet.refreshShown(), true);
