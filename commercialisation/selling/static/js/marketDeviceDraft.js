/**
 * La vente en cours sur l'appareil (chantier caisse, lot L3c-vente) : ce que chaque geste de l'écran lui fait, et ce
 * que l'appareil refuse avant de lui tirer un numéro. Rien ici ne touche au DOM, à IndexedDB, aux verrous ni au
 * réseau : SellingMarketDeviceSale lit les gestes sur l'écran, SellingMarketDeviceStore applique ce que ce module
 * rend dans une transaction, et le test MarketDeviceDraft l'éprouve sous node.
 *
 * Une vente en cours est en entiers, comme l'appareil la scelle : quantités, prix unitaires et colis en
 * dix-millièmes, montants et remise en valeur en centimes, remise en pourcentage en points. Ses lignes portent les
 * valeurs que leur calcul déduit (SellingMarketCalculation), une ligne par article du marché (`parent`), dans
 * l'ordre où elles ont été saisies, qui est celui du calcul du serveur.
 *
 * `screen` porte ce que la page de la caisse a rendu, lu une fois sur elle : les bornes des colonnes lues dans le
 * schéma (`bounds`), les articles du marché par id (`articles`, avec leur taux de TVA, leur remise et leur barème),
 * les moyens de règlement proposés (`methods`), le moyen par défaut (`method`), l'arrondi permis (`round`) et les
 * plafonds d'une vente envoyée (`lines`, `payments`).
 *
 * Elle garde aussi son total TTC (`total`, en centimes), que chaque geste recalcule : la liste des ventes le montre
 * sur tous les écrans de la caisse, et seul celui de la vente porte de quoi le calculer.
 *
 * Son client (`customer`) est l'id que la recherche en ligne a rendu, ou null pour une vente anonyme, et son nom
 * (`customerName`) celui que l'écran montre sans réseau. Le nom ne quitte jamais l'appareil : seul l'id part. De même
 * `customerEmail`, vrai quand la fiche du client a une adresse, lu avec sa grille : le ticket lui est alors proposé par
 * e-mail sans que l'adresse passe par l'appareil.
 *
 * La grille de prix du client (`grid`) est lue au choix du client et gardée avec la vente, pour qu'elle se calcule
 * sans réseau : par id d'article du marché, les prix et les paliers que la grille donne à l'article (en euros, comme
 * `screen.articles`), et le texte de chaque palier (`volumes`). Elle ne quitte jamais l'appareil : ni le contenu payé,
 * ni le différé, ni la file ne la portent.
 *
 * La carte envoyée au TPE (`charge`, lot L3e-b) vit sur la vente en cours, pour que l'attente reprenne après un
 * rechargement : null sans carte, et sinon `{state, reader, amount, checkout, createdAt, requestedAt}`, le montant en
 * centimes, `checkout` l'id de l'envoi que le serveur a rendu et `requestedAt` l'instant de la demande, en millisecondes
 * de l'horloge de l'appareil, que tous ses onglets lisent. Ses états :
 * - `requested` : doCharge est parti sans réponse encore, et l'envoi n'a pas d'id ;
 * - `sent` : le TPE attend la carte ;
 * - `lost` : le résultat de l'envoi n'arrive plus, et l'id de l'envoi est connu ;
 * - `failed` : la carte n'est pas passée, et la vente redevient modifiable ;
 * - `found` : un envoi passé, retrouvé sans id, attend que le vendeur dise s'il est celui de la vente ;
 * - `paid` : le TPE a accepté la carte, et la vente reste ouverte tant que ses règlements n'égalent pas son total ;
 * - `attached` : la carte est déjà comptée dans une vente reçue.
 * `checkout` ne s'écrit sur la carte que par settleCharge(). Sur un règlement, il ne s'écrit que par payCharge(), au
 * moment de sceller, ou par chargeRemainder(), qui envoie au TPE le reste d'une carte payée (lot R16b) : la ligne de
 * la carte payée garde alors son id et son TPE (`reader`), et une nouvelle ligne de carte porte le reste. Une vente
 * peut ainsi porter plusieurs cartes payées, mais une seule en cours, `charge`. Le TPE d'une ligne reste sur
 * l'appareil, comme le nom du client, et n'entre pas dans ce que la vente scelle. Le serveur reste juge de chaque
 * carte, qu'il relit à la réception de la vente.
 *
 * Une carte envoyée ou payée fige ce qui ferait changer son montant : la ligne de la carte, les articles, la remise et
 * l'arrondi, et le client tant que la carte attend (acceptChargeGesture()). Une ligne payée par une carte précédente
 * fige de même les articles, la remise et l'arrondi, et aucun geste ne la touche. Les autres règlements restent
 * modifiables.
 *
 * La cagnotte (lot cagnotte-en-ligne) se débite à la réception de la vente, comme les autres règlements s'y écrivent
 * (`MarketLib::createFromMarketDevice()`). `customerWallet` dit, comme `customerEmail`, que le client en a une ; son
 * solde, lu au choix du client, reste en mémoire (SellingMarketDeviceWallet) et n'entre jamais dans la vente. La ligne
 * de la cagnotte ne se pose que par setWallet(), puis se change et se retire comme un autre règlement, la vente
 * restant modifiable : rien n'est débité avant qu'elle soit payée. Elle ne retient que le client, dont la cagnotte
 * paiera (acceptWalletGesture()).
 */
class SellingMarketDeviceDraft {

	static LOCKED = ['price', 'number', 'unit-price'];

	static CHARGE_STATES = ['requested', 'sent', 'lost', 'failed', 'found', 'paid', 'attached'];

	// Les états où l'envoi existe forcément sur le serveur, et dont l'id est donc connu
	static CHARGE_STATES_CHECKOUT = ['sent', 'lost', 'found', 'paid', 'attached'];

	/** Une vente en cours neuve du poste `context`, sans ligne ni règlement. */
	static create(context, id, createdAt) {

		return this.copy({
			structure: context.structure,
			market: context.market,
			user: context.user,
			id: id,
			revision: 1,
			createdAt: createdAt,
			customer: null,
			customerName: null,
			customerEmail: false,
			customerWallet: false,
			grid: {},
			discountPercent: 0,
			discountValue: 0,
			round: false,
			total: 0,
			items: [],
			payments: [],
			charge: null,
			transfer: null,
			transferring: null,
			correctedAt: null,
			creditNote: null
		});

	}

	/**
	 * Vrai quand le contenu de la vente `origin` se corrige par son opposé exact : le serveur refuse une remise en euros,
	 * un arrondi avec écart, une carte, et l'appareil a besoin de chaque article pour recréer la vente. `correctable`
	 * manque à un écran gardé par une version précédente de la caisse, qui ne corrige rien tant qu'il n'est pas relu.
	 */
	static acceptCorrect(origin, screen) {

		const correctable = screen.correctable ?? [];

		return (
			origin.discountValue === 0 &&
			origin.items.length > 0 &&
			origin.items.every(item => screen.articles[item.parent] !== undefined) &&
			origin.payments.length > 0 &&
			origin.payments.every(payment => payment.checkout === undefined && correctable.includes(payment.method)) &&
			origin.payments.reduce((sum, payment) => sum + payment.amount, 0) > 0 &&
			(origin.round === false || this.calculate(origin, screen, true).priceIncludingVat === this.calculate(origin, screen, false).priceIncludingVat)
		);

	}

	/**
	 * Ce que l'avoir de la vente `origin` scelle, hors de son numéro et de ses heures : l'opposé de ses quantités, de ses
	 * montants et de ses règlements, remplacements compris, le serveur comparant à ce qu'il tient. `0 - x` et non `-x`,
	 * pour que zéro reste zéro dans la forme scellée.
	 */
	static getCorrection(origin) {

		return {
			discountPercent: origin.discountPercent,
			discountValue: 0,
			round: false,
			...((origin.customer === null) ? {} : {customer: origin.customer}),
			corrects: {sequence: origin.sequence, seal: origin.seal},
			items: origin.items.map(item => ({
				parent: item.parent,
				locked: item.locked,
				number: 0 - item.number,
				unitPrice: item.unitPrice,
				unitPriceInitial: item.unitPriceInitial,
				price: 0 - item.price,
				packaging: item.packaging
			})),
			payments: origin.payments.map(payment => ({method: payment.method, amount: 0 - payment.amount}))
		};

	}

	/**
	 * La vente en cours `draft`, neuve, reprend les lignes, la remise en pourcentage et les moyens de règlement de la
	 * vente `origin`, que le vendeur change s'il le faut : seul, un règlement prend le nouveau total, et plusieurs gardent
	 * leurs montants (fillDefault()). Sans client, qui ne se repose qu'avec sa grille
	 * (SellingMarketDeviceSale.restoreCorrectCustomer()), ni cagnotte, qui ne se règle qu'au nom d'un client.
	 */
	static fillCorrected(draft, origin, screen) {

		draft.items = origin.items.map(item => ({
			parent: item.parent,
			locked: item.locked,
			number: item.number,
			unitPrice: item.unitPrice,
			unitPriceInitial: item.unitPriceInitial,
			price: item.price,
			packaging: item.packaging
		}));
		draft.discountPercent = origin.discountPercent;
		draft.payments = origin.payments
			.filter(payment => payment.method !== screen.wallet)
			.map(payment => ({method: payment.method, amount: payment.amount}));
		draft.correctedAt = origin.createdAt.substring(11, 19);

		return this.settle(draft, screen, {lines: true});

	}

	/**
	 * La vente en cours recopiée champ par champ : rien d'autre que ce qui est nommé ici n'entre dans la base
	 * partagée par les comptes du navigateur, et la copie ne partage aucune référence avec ce qu'elle recopie. Une
	 * vente en cours écrite avant que l'appareil ne connaisse le client n'en porte pas, et reste anonyme.
	 */
	static copy(draft) {

		const toInteger = value => Math.round(Number(value));
		const toIntegerOrNull = value => (value === null || value === undefined) ? null : toInteger(value);

		const customer = toIntegerOrNull(draft.customer);

		return {
			structure: toInteger(draft.structure),
			market: toInteger(draft.market),
			user: toInteger(draft.user),
			id: toInteger(draft.id),
			revision: toInteger(draft.revision),
			createdAt: String(draft.createdAt),
			customer: customer,
			customerName: (customer === null) ? null : String(draft.customerName),
			// Une vente en cours écrite avant le lot ticket-differe ne le porte pas, et son client ne se propose pas
			customerEmail: (customer !== null && draft.customerEmail === true),
			// Une vente en cours écrite avant le lot cagnotte-en-ligne ne le porte pas : null, que la caisse tient pour
			// inconnu jusqu'à la prochaine lecture de ce client (SellingMarketDeviceWallet.hasCustomerWallet())
			customerWallet: (customer === null) ? false : ((typeof draft.customerWallet === 'boolean') ? draft.customerWallet : null),
			// Une vente en cours écrite avant que l'appareil ne connaisse la grille n'en porte pas
			grid: this.copyGrid(draft.grid ?? {}),
			discountPercent: toInteger(draft.discountPercent),
			discountValue: toInteger(draft.discountValue),
			round: (draft.round === true),
			total: toInteger(draft.total),
			items: draft.items.map(item => ({
				parent: toInteger(item.parent),
				locked: String(item.locked),
				number: toInteger(item.number),
				unitPrice: toInteger(item.unitPrice),
				unitPriceInitial: toIntegerOrNull(item.unitPriceInitial),
				price: toInteger(item.price),
				packaging: toIntegerOrNull(item.packaging)
			})),
			payments: draft.payments.map(payment => this.copyPayment(payment)),
			// L'heure de la vente qu'elle remplace après une correction, que l'écran dit tant qu'elle n'est pas payée
			correctedAt: (typeof draft.correctedAt === 'string') ? draft.correctedAt : null,
			// L'avoir de la correction, que la vente scelle pour n'entrer dans le marché qu'avec lui
			// (MarketDeviceLib::isReplacement()). Une vente en cours écrite avant le lot G2l ne le porte pas
			creditNote: this.copyCreditNote(draft.creditNote ?? null),
			// Une vente en cours écrite avant que l'appareil ne connaisse la carte n'en porte pas
			charge: this.copyCharge(draft.charge ?? null),
			// La ligne du serveur qu'une vente reçue par transfert prend à son partage, et le poste de caisse auquel part
			// une vente qui attend le réseau (lot R18). Une vente écrite avant n'en porte pas
			transfer: toIntegerOrNull(draft.transfer),
			transferring: this.copyTransferring(draft.transferring ?? null),
			// La clé du paiement différé déjà envoyé (SellingMarketDeviceStore.keepNotPaidKey()). Une vente écrite avant
			// le lot notpaid-cle n'en porte pas
			notPaid: this.copyNotPaid(draft.notPaid ?? null)
		};

	}

	/**
	 * La clé d'envoi du paiement différé et la révision de la vente qu'elle a envoyée, ou null quand elle n'a pas la
	 * forme que SellingMarketDeviceStore.keepNotPaidKey() écrit, celle que `MarketDeviceNotPaid` accepte.
	 */
	static copyNotPaid(notPaid) {

		if(
			notPaid === null ||
			typeof notPaid !== 'object' ||
			/^[0-9a-f]{32}$/.test(notPaid.key) === false ||
			Number.isInteger(notPaid.revision) === false
		) {
			return null;
		}

		return {
			key: notPaid.key,
			revision: notPaid.revision
		};

	}

	/**
	 * La vente attend le réseau pour partir à un autre poste de caisse (SellingMarketDeviceShare.transfer()) : aucun geste
	 * ne la change plus. Une vente écrite avant le lot R18 ne porte pas le champ.
	 */
	static isTransferring(draft) {
		return ((draft.transferring ?? null) !== null);
	}

	/** Le poste de caisse auquel part la vente, ou null quand il n'a pas la forme que SellingMarketDeviceShare.transfer() écrit. */
	static copyTransferring(transferring) {

		if(
			transferring === null ||
			typeof transferring !== 'object' ||
			Number.isInteger(transferring.target) === false
		) {
			return null;
		}

		return {
			target: transferring.target,
			ofSeller: String(transferring.ofSeller)
		};

	}

	/**
	 * L'avoir que la vente recréée suit, sur le poste qui l'a scellé, ou null quand il n'a pas la forme que
	 * SellingMarketDevice.correct() écrit. Le numéro et le sceau sont ceux que MarketDeviceLib::buildContent() accepte.
	 */
	static copyCreditNote(creditNote) {

		if(
			creditNote === null ||
			typeof creditNote !== 'object' ||
			typeof creditNote.key !== 'string' ||
			Number.isInteger(creditNote.sequence) === false ||
			creditNote.sequence <= 0 ||
			/^[0-9a-f]{64}$/.test(creditNote.seal) === false
		) {
			return null;
		}

		return {
			key: creditNote.key,
			sequence: creditNote.sequence,
			seal: creditNote.seal
		};

	}

	/**
	 * Le règlement recopié, avec l'id de l'envoi qui l'a payé au TPE et ce TPE quand l'id est celui d'un envoi : un id
	 * d'une autre forme se jette avec son TPE, et le règlement reste à payer, comme une carte mal formée tombe.
	 */
	static copyPayment(payment) {

		const copied = {
			method: Math.round(Number(payment.method)),
			amount: Math.round(Number(payment.amount))
		};

		if(this.isCheckout(payment.checkout)) {
			copied.checkout = payment.checkout;
			copied.reader = Number.isInteger(payment.reader) ? payment.reader : null;
		}

		return copied;

	}

	/** La ligne de la cagnotte de la vente, ou null. */
	static getWalletPayment(draft, screen) {
		return draft.payments.find(payment => payment.method === screen.wallet) ?? null;
	}

	/**
	 * Ce que la cagnotte de la vente `draft` débitera, en centimes, ou null sans sa ligne. Une vente dont les règlements
	 * dépassent le total ne se paie pas : la cagnotte débitera ce que « Corriger le trop-perçu » lui laisse
	 * (correctExcess()), et non sa ligne telle qu'elle est.
	 */
	static getWalletDebit(draft, screen) {

		if(this.getWalletPayment(draft, screen) === null) {
			return null;
		}

		const draftCorrected = {...draft, payments: draft.payments.map(payment => ({...payment}))};

		if(this.getRemainder(draftCorrected) < 0) {
			this.correctExcess(draftCorrected, screen);
		}

		return this.getWalletPayment(draftCorrected, screen).amount;

	}

	/** La vente porte une ligne de cagnotte, que la cagnotte de son client paiera. */
	static hasWallet(draft, screen) {

		return (
			screen.wallet !== null &&
			screen.wallet !== undefined &&
			this.getWalletPayment(draft, screen) !== null
		);

	}

	/**
	 * La clé du refus que la cagnotte oppose au geste `gesture`, ou null. Sa ligne ne se pose que par setWallet(), qui
	 * exige une cagnotte au client, jamais par l'ajout ou le changement de moyen d'un autre règlement. Posée, elle suit
	 * les gestes d'un autre règlement, et le bloc du solde suit ce qu'elle débitera (SellingMarketDeviceWallet.getShown()). Le client
	 * ne change pas tant qu'elle est là : c'est sa cagnotte qui paiera, et le solde lu est le sien.
	 */
	static acceptWalletGesture(draft, gesture, screen) {

		if(screen.wallet === null || screen.wallet === undefined) {
			return null;
		}

		switch(gesture.action) {

			case 'paymentUpdate' :
			case 'paymentAdd' :
				return (gesture.method === screen.wallet) ? 'MarketDevice::walletRefused' : null;

			case 'paymentFill' :
			case 'paymentAmount' :
				return (gesture.method === screen.wallet && this.hasWallet(draft, screen) === false) ? 'MarketDevice::walletRefused' : null;

			case 'customer' :
				return this.hasWallet(draft, screen) ? 'MarketDevice::walletCustomer' : null;

		}

		return null;

	}

	/**
	 * La clé du refus que la cagnotte oppose au paiement de la vente, ou null. Sa ligne suit le total comme un autre
	 * règlement (fillDefault()) : un montant négatif créditerait la cagnotte à la réception de la vente. Une ligne nulle
	 * ne se refuse que si la vente la scellerait, seule ou sans que les autres règlements couvrent le total : à côté d'un
	 * règlement qui couvre la vente, prepare() la retire comme tout règlement nul, et la vente part sans elle.
	 */
	static acceptWalletPay(draft, screen) {

		const payment = this.hasWallet(draft, screen) ? this.getWalletPayment(draft, screen) : null;

		if(payment === null || payment.amount > 0) {
			return null;
		}

		if(payment.amount < 0) {
			return 'MarketDevice::walletAmount';
		}

		const others = draft.payments.filter(other => other.method !== screen.wallet);
		const covered = (
			others.some(other => other.amount !== 0) &&
			others.reduce((sum, other) => sum + other.amount, 0) >= draft.total
		);

		return covered ? null : 'MarketDevice::walletAmount';

	}

	/**
	 * La vente qui fait régler `amount` centimes par la cagnotte de son client : la ligne de la cagnotte porte ce
	 * montant, que le vendeur a choisi au regard du solde (SellingMarketDeviceWallet). Refusée sans cagnotte au client
	 * ou à la caisse, pendant une carte en cours, et pour un montant nul ou au-delà de ce que les autres règlements
	 * laissent à régler.
	 */
	static setWallet(draft, amount, screen) {

		if(
			this.isTransferring(draft) ||
			this.isFrozen(draft) ||
			this.isCharging(draft) ||
			draft.customerWallet !== true ||
			screen.wallet === null ||
			screen.wallet === undefined ||
			screen.methods.includes(screen.wallet) === false
		) {
			return {refused: 'MarketDevice::walletRefused'};
		}

		const others = draft.payments
			.filter(payment => payment.method !== screen.wallet)
			.reduce((sum, payment) => sum + payment.amount, 0);

		if(
			Number.isInteger(amount) === false ||
			amount <= 0 ||
			amount > draft.total - others
		) {
			return {refused: 'Payment::amountIncludingVat.check'};
		}

		const draftNew = this.copy(draft);
		const payment = this.getWalletPayment(draftNew, screen);

		if(payment === null) {
			draftNew.payments.push({method: screen.wallet, amount: amount});
		} else {
			payment.amount = amount;
		}

		return {draft: draftNew};

	}

	/**
	 * La vente qui fait régler par la cagnotte `amount` centimes à la place de son règlement par le moyen `from`, choisie
	 * dans le menu de ce règlement : il se retire, et la cagnotte se pose comme par setWallet(). Refusée sur un moyen
	 * que la vente ne règle pas ou que seule la carte envoyée règle encore.
	 */
	static setWalletFrom(draft, from, amount, screen) {

		if(
			from === screen.wallet ||
			draft.payments.some(payment => payment.method === from && this.isPaymentCharged(payment) === false) === false
		) {
			return {refused: 'MarketDevice::walletRefused'};
		}

		const draftNew = this.copy(draft);

		draftNew.payments = draftNew.payments.filter(payment => payment.method !== from || this.isPaymentCharged(payment));

		return this.setWallet(draftNew, amount, screen);

	}

	/**
	 * Ce que la case Cagnotte fait régler par la cagnotte, en centimes : tout ce qui reste, avec la part qu'elle règle
	 * déjà, et dans le menu du règlement par le moyen `from`, la part de ce règlement, dont elle prend la place.
	 */
	static getWalletAmount(draft, from, screen) {

		return this.getRemainder(draft) + draft.payments
			.filter(payment => payment.method === screen.wallet || (from !== null && payment.method === from && this.isPaymentCharged(payment) === false))
			.reduce((sum, payment) => sum + payment.amount, 0);

	}

	/**
	 * La vente dont le client `customer` vient d'être relu, après un crédit, une activation ou une modification de sa
	 * fiche au bureau : `read` dit s'il a une cagnotte (`wallet`), son nom (`name`) et s'il a une adresse e-mail
	 * (`email`). Une réponse qui ne porte pas le nom ou l'adresse garde ceux de la vente. Un autre client choisi
	 * entre-temps garde ce que la vente savait du sien.
	 */
	static setCustomerRead(draft, customer, read) {

		const draftNew = this.copy(draft);

		if(draftNew.customer === customer) {

			draftNew.customerWallet = read.wallet;

			if(typeof read.name === 'string') {
				draftNew.customerName = read.name;
			}

			if(typeof read.email === 'boolean') {
				draftNew.customerEmail = read.email;
			}

		}

		return {draft: draftNew};

	}

	/** Le règlement est payé par une carte dont l'envoi est connu (copyPayment()) : aucun geste ne le touche plus. */
	static isPaymentCharged(payment) {
		return (payment.checkout !== undefined);
	}

	/**
	 * La carte recopiée, ou null quand elle n'a pas la forme que requestCharge() et settleCharge() écrivent : un état
	 * inconnu, un id d'envoi qui n'est pas un entier strictement positif, un id absent là où il est dû, ou présent avant
	 * toute réponse, une demande sans son instant. Comme une entrée de la grille, la forme fautive se jette entière plutôt
	 * que d'en garder une part.
	 */
	static copyCharge(charge) {

		if(
			charge === null ||
			typeof charge !== 'object' ||
			this.CHARGE_STATES.includes(charge.state) === false ||
			(charge.checkout !== null && this.isCheckout(charge.checkout) === false) ||
			(charge.checkout === null && this.CHARGE_STATES_CHECKOUT.includes(charge.state)) ||
			(charge.checkout !== null && charge.state === 'requested') ||
			(charge.state === 'requested' && Number.isFinite(charge.requestedAt) === false)
		) {
			return null;
		}

		return {
			state: charge.state,
			reader: Math.round(Number(charge.reader)),
			amount: Math.round(Number(charge.amount)),
			checkout: charge.checkout,
			createdAt: (charge.createdAt === null) ? null : String(charge.createdAt),
			requestedAt: Number.isFinite(charge.requestedAt) ? Math.round(charge.requestedAt) : null
		};

	}

	/** Un id d'envoi au TPE tel que `MarketDeviceLib::buildContent()` l'accepte : un entier strictement positif. */
	static isCheckout(checkout) {
		return (Number.isInteger(checkout) && checkout > 0);
	}

	/**
	 * Une carte attend sur le TPE, ou son sort est inconnu : la carte des autres ventes se grise, le poste ne se ferme
	 * pas et la liste marque la vente. Une vente lue telle que la base la garde, écrite avant que l'appareil ne
	 * connaisse la carte, n'en porte pas.
	 */
	static isCharging(draft) {
		return ['requested', 'sent', 'lost'].includes(draft.charge?.state);
	}

	/**
	 * Une vente en cours qui retient le poste et la clôture, comme une vente à terminer en ligne
	 * (Sale::isMarketSaleUnfinished()) : c'est le montant qui compte, et une vente à 0,00 € n'engage personne.
	 */
	static isUnfinished(draft) {
		return (draft.total !== 0);
	}

	/** Le TPE attend la carte de la vente, ou son résultat n'arrive plus : l'envoi se relit par son id (`watch()`). */
	static isWatched(draft) {
		return ['sent', 'lost'].includes(draft.charge?.state);
	}

	/**
	 * Les millisecondes pendant lesquelles doCharge peut encore répondre à la carte demandée de `draft`, à l'instant
	 * `now`, sous le délai `timeout` de l'envoi : aucun onglet ne la reprend avant, ni celui qui l'envoie, ni un autre,
	 * qui la croirait perdue et l'effacerait sous la réponse.
	 */
	static getRequestDelay(draft, now, timeout) {
		return (draft.charge?.state === 'requested') ? Math.max(0, draft.charge.requestedAt + timeout - now) : 0;
	}

	/**
	 * Le vendeur doit trancher le sort d'une carte, trouvée sans id ou déjà comptée ailleurs : aucun geste ne change la
	 * vente, hormis sa suppression.
	 */
	static isFrozen(draft) {
		return ['found', 'attached'].includes(draft.charge?.state);
	}

	/** La carte en cours attend sur le TPE ou y est payée : son montant ne doit plus changer (acceptChargeGesture()). */
	static isChargeLocked(draft) {
		return (this.isCharging(draft) || draft.charge?.state === 'paid');
	}

	/**
	 * La carte en cours fige son montant, ou une ligne est déjà payée au TPE : les articles, la remise et l'arrondi ne
	 * changent plus, sans quoi le total ne serait plus celui que les cartes ont réglé.
	 */
	static isLocked(draft) {
		return (this.isChargeLocked(draft) || draft.payments.some(payment => this.isPaymentCharged(payment)));
	}

	/**
	 * Une carte en cours : envoyée sans issue connue, ou retrouvée sans que le vendeur ait dit si elle est la sienne.
	 * C'est la seule définition que lisent « Annuler l'envoi » et « Autre moyen » avant d'annuler un envoi sans id.
	 */
	static isChargeOpen(draft) {
		return ['requested', 'sent', 'lost', 'found'].includes(draft.charge?.state);
	}

	/**
	 * Une vente de `drafts` autre que `id` a une carte en cours : un envoi annulé sans id pourrait être le sien, et ne
	 * part pas.
	 */
	static hasChargeOpen(drafts, id) {
		return drafts.some(draft => draft.id !== id && this.isChargeOpen(draft));
	}

	/** Les règlements de la vente égalent son total. */
	static isSettled(draft) {
		return (draft.payments.reduce((sum, payment) => sum + payment.amount, 0) === draft.total);
	}

	/**
	 * Ce que dit le bouton d'encaissement de la vente `draft` au total `total`, en centimes : `none` sans règlement, et
	 * « Encaisser » propose les moyens pour le total ; `card` quand la carte doit encore passer au TPE ; `under` et
	 * `over` avec l'écart au total ; `equal` quand la vente peut se payer. Une carte payée au TPE compte comme un
	 * règlement.
	 */
	static getPayment(draft, total, screen) {

		if(draft.payments.length === 0) {
			return {state: 'none', amount: total};
		}

		if(
			screen.card.readers.length > 0 &&
			this.getCardPayment(draft, screen) !== null &&
			draft.charge?.state !== 'paid'
		) {
			return {state: 'card', amount: 0};
		}

		const sum = draft.payments.reduce((sum, payment) => sum + payment.amount, 0);

		if(sum < total) {
			return {state: 'under', amount: total - sum};
		}

		if(sum > total) {
			return {state: 'over', amount: sum - total};
		}

		return {state: 'equal', amount: 0};

	}

	/**
	 * La clé du refus que la carte envoyée ou payée de `draft` oppose au geste `gesture`, ou null. La ligne de la carte,
	 * les articles, la remise et l'arrondi ne changent plus, ni le client tant que la carte attend : sa grille ou sa
	 * remise changeraient le total. Une carte payée laisse changer le client tant que le total ne bouge pas (apply()).
	 * Une ligne déjà payée par une carte précédente ne fige que les articles, la remise et l'arrondi : la ligne de carte
	 * du reste se règle comme une autre tant qu'aucune carte n'est en cours, et les gestes ne touchent jamais la ligne
	 * payée.
	 */
	static acceptChargeGesture(draft, gesture, screen) {

		if(this.isLocked(draft) === false) {
			return null;
		}

		const refused = this.isCharging(draft) ? 'MarketDevice::chargeFrozen' : 'MarketDevice::chargePaidFrozen';
		const card = this.isChargeLocked(draft) ? screen.card.method : null;

		switch(gesture.action) {

			case 'line' :
			case 'step' :
			case 'remove' :
			case 'discount' :
			case 'round' :
				return refused;

			case 'customer' :
				return this.isCharging(draft) ? refused : null;

			case 'paymentUpdate' :
				return [gesture.from, gesture.method].includes(card) ? refused : null;

			case 'paymentAdd' :
			case 'paymentFill' :
			case 'paymentRemove' :
			case 'paymentAmount' :
				return (gesture.method === card) ? refused : null;

		}

		return null;

	}

	/**
	 * Le règlement de la vente qui passe par le TPE, ou null : un moyen ne porte qu'un règlement par vente, hors des
	 * lignes déjà payées au TPE, qui ne repassent jamais par lui.
	 */
	static getCardPayment(draft, screen) {
		return draft.payments.find(payment => payment.method === screen.card.method && this.isPaymentCharged(payment) === false) ?? null;
	}

	/** Ce qui reste à régler sur la vente, en centimes, au-delà de ses règlements. */
	static getRemainder(draft) {
		return draft.total - draft.payments.reduce((sum, payment) => sum + payment.amount, 0);
	}

	/**
	 * La vente qui envoie au TPE `reader` le montant de son règlement par carte, avant que doCharge ne parte, à
	 * l'instant `now`. Refusée sans ce règlement, sur un TPE que l'écran ne propose pas, quand la vente attend déjà un
	 * geste de carte, quand sa carte est déjà payée, dont le reste ne part que par chargeRemainder(), et pour un montant
	 * au-delà de ce que les autres règlements laissent à régler.
	 */
	static requestCharge(draft, reader, screen, now) {

		if(this.isFrozen(draft) || this.isCharging(draft)) {
			return {refused: 'MarketDevice::chargeFrozen'};
		}

		if(draft.charge?.state === 'paid') {
			return {refused: 'MarketDevice::chargePaid'};
		}

		const payment = this.getCardPayment(draft, screen);

		if(
			payment === null ||
			payment.amount <= 0 ||
			screen.card.readers.some(entry => entry.id === reader) === false
		) {
			return {refused: 'Sale::market.payments'};
		}

		const others = draft.payments
			.filter(entry => entry !== payment)
			.reduce((sum, entry) => sum + entry.amount, 0);

		if(payment.amount > draft.total - others) {
			return {refused: 'MarketDevice::chargeExcess'};
		}

		const draftNew = this.copy(draft);
		draftNew.charge = {state: 'requested', reader: reader, amount: payment.amount, checkout: null, createdAt: null, requestedAt: now};

		return {draft: draftNew};

	}

	/**
	 * « Envoyer le reste au TPE » (lot R16b) : la vente dont la carte est payée envoie au même TPE ce qui reste à
	 * régler, à l'instant `now`. En une seule écriture, pour qu'aucun onglet ne voie la vente entre deux états : la
	 * ligne de la carte payée garde son id et son TPE, une ligne de carte porte le reste, et la carte en cours devient
	 * celle du reste, demandée comme par requestCharge(). Refusée quand la vente attend un geste de carte, sans carte
	 * payée ou sans reste, quand la ligne de carte ne porte plus le montant payé, quand le TPE n'est plus proposé et
	 * quand un règlement de plus dépasserait le plafond.
	 */
	static chargeRemainder(draft, screen, now) {

		if(this.isFrozen(draft) || this.isCharging(draft)) {
			return {refused: 'MarketDevice::chargeFrozen'};
		}

		const charge = draft.charge;
		const remainder = this.getRemainder(draft);

		if(
			charge?.state !== 'paid' ||
			remainder <= 0
		) {
			return {refused: 'MarketDevice::chargeRemainder'};
		}

		const payment = this.getCardPayment(draft, screen);

		if(
			payment === null ||
			payment.amount !== charge.amount
		) {
			return {refused: 'MarketDevice::chargeRemainderAmount'};
		}

		if(screen.card.readers.some(entry => entry.id === charge.reader) === false) {
			return {refused: 'MarketDevice::chargeRemainderReader'};
		}

		if(draft.payments.length >= screen.payments) {
			return {refused: 'Sale::market.payments'};
		}

		const draftNew = this.copy(draft);
		const index = draft.payments.indexOf(payment);

		draftNew.payments[index] = {...draftNew.payments[index], checkout: charge.checkout, reader: charge.reader};
		draftNew.payments.push({method: payment.method, amount: remainder});
		draftNew.charge = {state: 'requested', reader: charge.reader, amount: remainder, checkout: null, createdAt: null, requestedAt: now};

		return {draft: draftNew};

	}

	/**
	 * La seule écriture de l'id d'un envoi sur la carte : celui que rend le verdict `verdict` de doCharge ou de
	 * doCheckCharge, sous l'état `state`. Un id qui n'est pas un entier strictement positif ne s'écrit pas, et la carte
	 * tombe entière.
	 */
	static settleCharge(draft, verdict, state) {

		const draftNew = this.copy(draft);

		draftNew.charge = (draftNew.charge === null || this.isCheckout(verdict.id) === false) ? null : {
			...draftNew.charge,
			state: state,
			checkout: verdict.id,
			createdAt: String(verdict.createdAt)
		};

		return {draft: draftNew};

	}

	/**
	 * « Autre moyen » après une réponse perdue de doCharge, sur le verdict `verdict` de l'annulation sans id (null sans
	 * annulation) : la carte du même montant passée sur un envoi que l'appareil ne porte ni n'a écarté (`excluded`) peut
	 * être celle du client, qui paierait deux fois, et devient `found` pour que le vendeur dise si elle est la sienne,
	 * que la carte de la vente soit encore demandée ou déjà oubliée par la reprise, auquel cas elle se redemande au TPE
	 * `reader` à l'instant `now`. La carte se retire sinon.
	 */
	static settleOtherwise(draft, reader, verdict, excluded, screen, now) {

		if(
			verdict === null ||
			verdict.verdict !== 'successful' ||
			excluded.includes(verdict.id)
		) {
			return this.setCharge(draft, null);
		}

		const requested = (draft.charge === null && reader !== null) ? this.requestCharge(draft, reader, screen, now) : {draft: draft};

		if(
			requested.refused !== undefined ||
			requested.draft.charge === null ||
			requested.draft.charge.state !== 'requested' ||
			requested.draft.charge.amount !== verdict.amount
		) {
			return this.setCharge(draft, null);
		}

		return this.settleCharge(requested.draft, verdict, 'found');

	}

	/**
	 * La carte passée à l'état `state` sans toucher à l'id qu'elle porte : `lost` quand le résultat n'arrive plus,
	 * `failed` quand la carte n'est pas passée, ou retirée (`state` null) quand elle ne concerne plus la vente.
	 */
	static setCharge(draft, state) {

		const draftNew = this.copy(draft);
		draftNew.charge = (state === null || draftNew.charge === null) ? null : {...draftNew.charge, state: state};

		return {draft: draftNew};

	}

	/**
	 * L'écriture de l'id d'un envoi sur un règlement au moment de sceller : la vente qui va se sceller, son règlement
	 * par carte payé au TPE et sa carte retirée. Elle ne s'écrit pas dans la vente en cours gardée, qui garde sa carte
	 * jusqu'à ce que la vente scellée la remplace. Refusée quand le TPE n'a pas pu accepter la carte (`requested`,
	 * `failed`, `attached`), sans id, ou quand le règlement n'est plus du montant envoyé. Une carte `paid` y passe au
	 * sceau de la vente, quel que soit le geste qui la paie. Seule la ligne de carte qui n'est pas encore payée reçoit
	 * l'id : celles des cartes précédentes portent déjà le leur (chargeRemainder()).
	 */
	static payCharge(draft, screen) {

		const charge = draft.charge;
		const payment = this.getCardPayment(draft, screen);

		if(
			charge === null ||
			['sent', 'lost', 'found', 'paid'].includes(charge.state) === false ||
			this.isCheckout(charge.checkout) === false ||
			payment === null ||
			payment.amount !== charge.amount
		) {
			return {refused: 'Sale::market.checkout'};
		}

		const draftNew = this.copy(draft);
		const index = draft.payments.indexOf(payment);

		draftNew.charge = null;
		draftNew.payments[index] = {...draftNew.payments[index], checkout: charge.checkout};

		return {draft: draftNew};

	}

	/**
	 * Le nom du TPE `reader`, que la vente payée montre hors de ce qu'elle scelle, ou null pour un TPE que l'écran ne
	 * propose plus.
	 */
	static getReaderName(reader, screen) {
		return screen.card.readers.find(entry => entry.id === reader)?.name ?? null;
	}

	/**
	 * Le nom du TPE de chaque carte payée de la vente, par id d'envoi : les lignes déjà payées et, avec `charged`, la
	 * carte en cours que payCharge() écrit au sceau. La file les garde hors du sceau (SellingMarketDeviceQueue.create()).
	 */
	static getReaderNames(draft, screen, charged) {

		const names = {};

		draft.payments
			.filter(payment => this.isPaymentCharged(payment))
			.forEach(payment => names[payment.checkout] = this.getReaderName(payment.reader, screen));

		if(charged) {
			names[draft.charge.checkout] = this.getReaderName(draft.charge.reader, screen);
		}

		return names;

	}

	/** Les ids d'envoi que la vente porte elle-même : sa carte en cours et ses lignes déjà payées au TPE. */
	static getOwnCheckouts(draft) {

		return [
			draft.charge?.checkout,
			...draft.payments.map(payment => payment.checkout)
		].filter(checkout => this.isCheckout(checkout));

	}

	/**
	 * Les ids d'envoi que l'appareil porte déjà : les cartes de chaque vente en cours `drafts`, en cours ou payées, et
	 * les règlements de chaque vente de la file `sales`, telles que la base les garde. Aucun ne se reprend pour une
	 * autre vente.
	 */
	static getCheckouts(drafts, sales) {

		return [
			...drafts.flatMap(draft => this.getOwnCheckouts(draft)),
			...sales.flatMap(sale => sale.sale.payments.map(payment => payment.checkout))
		].filter(checkout => this.isCheckout(checkout));

	}

	/**
	 * Ce que fait l'appareil de la réponse de doCharge, `request` portant le TPE et le montant envoyés, sur la vente
	 * relue (null quand elle n'existe plus) : dans son délai comme après, la vente a pu cesser de l'attendre. `settle`
	 * quand elle l'attend encore ; `cancel` quand le vendeur est passé à autre chose et que le TPE affiche le montant ;
	 * `ignore` sinon, dont un envoi que la vente elle-même, une autre vente ou la file porte déjà (`checkouts`), qu'une
	 * annulation retirerait à la vente qui l'attend.
	 */
	static getLateCharge(draft, request, verdict, checkouts) {

		const charge = (draft === null) ? null : draft.charge;

		if(
			checkouts.includes(verdict.id) ||
			(draft !== null && this.getOwnCheckouts(draft).includes(verdict.id))
		) {
			return 'ignore';
		}

		if(
			charge !== null &&
			charge.state === 'requested' &&
			charge.reader === request.reader &&
			charge.amount === request.amount
		) {
			return 'settle';
		}

		return (verdict.verdict === 'sent') ? 'cancel' : 'ignore';

	}

	/**
	 * Ce que fait l'appareil du dernier envoi du poste, relu sans id parce que la réponse de doCharge s'est perdue :
	 * `sent` quand il attend la carte au même montant, l'unique envoi en attente du poste étant forcément celui-là ;
	 * `found` quand une carte du même montant est passée sur un envoi que ni la vente elle-même ni aucune autre vente de
	 * l'appareil ne porte (`checkouts`), que le vendeur seul peut dire sien, la vente précédente ayant pu être déclarée
	 * refusée à tort ;
	 * `cancel` quand un envoi d'un autre montant attend sur le TPE sans qu'aucune vente de l'appareil ne le porte ni
	 * n'attende la réponse de son doCharge (`requested`) : il retiendrait le poste jusqu'à son terme, chaque nouvel
	 * envoi refusé par `chargeSent` ; `none` sinon.
	 */
	static getRecoveredCharge(draft, verdict, checkouts, requested = false) {

		const carried = (checkouts.includes(verdict.id) || this.getOwnCheckouts(draft).includes(verdict.id));

		if(
			draft.charge !== null &&
			verdict.amount === draft.charge.amount
		) {

			if(verdict.verdict === 'sent') {
				return 'sent';
			}

			if(verdict.verdict === 'successful' && carried === false) {
				return 'found';
			}

		}

		if(
			verdict.verdict === 'sent' &&
			carried === false &&
			requested === false
		) {
			return 'cancel';
		}

		return 'none';

	}

	/**
	 * Ce que fait l'appareil d'un envoi déjà compté dans une vente reçue : `erase` quand c'est la vente scellée de sa
	 * propre file, la vente en cours n'ayant plus lieu d'être ; `attach` sinon, qui fige la vente sur le texte du
	 * serveur, sans la rendre au vendeur, qui ferait payer le client une seconde fois.
	 */
	static getAttachedCharge(draft, verdict, sales) {

		return (
			draft.charge !== null &&
			draft.charge.checkout === verdict.id &&
			sales.some(sale => sale.sale.payments.some(payment => payment.checkout === verdict.id))
		) ? 'erase' : 'attach';

	}

	/**
	 * Ce que fait l'appareil d'un doCharge refusé, sur les noms des refus `names` : `recover` quand le poste a déjà un
	 * envoi qui attend, le plus souvent le premier doCharge d'un « Réessayer » qui avait perdu sa course, et que la
	 * reprise retrouve ; `unreached` quand le TPE n'a pas pu recevoir le montant, sur l'un des refus `unreached` que le
	 * prestataire déclare (SellingMarketDeviceCharge.readTerminal()) ; `erase` sinon, le refus étant celui de la vente ou du poste, que la
	 * chaîne d'erreur a montré.
	 */
	static getRefusedCharge(names, unreached) {

		if(names.includes('MarketDevice::chargeSent')) {
			return 'recover';
		}

		if(names.some(name => unreached.includes(name))) {
			return 'unreached';
		}

		return 'erase';

	}

	/**
	 * Ce que devient la vente après « Annuler l'envoi », sur le verdict du serveur : `settle` quand la carte est passée
	 * entre-temps, payée ou déjà comptée, `erase` quand l'envoi est annulé, sans bloc puisque le vendeur l'a voulu,
	 * `keep` sans verdict.
	 */
	static getCancelOutcome(verdict) {

		if(verdict === null) {
			return 'keep';
		}

		switch(verdict.verdict) {

			case 'successful' :
			case 'attached' :
				return 'settle';

			case 'failed' :
				return 'erase';

		}

		return 'keep';

	}

	/**
	 * L'envoi que « Le TPE a refusé » annule avant de rendre la vente au vendeur, ou null quand l'appareil n'en connait
	 * pas l'id : sans annulation, le TPE retiendrait le poste jusqu'au terme de l'envoi.
	 */
	static getRefusedCancel(draft) {
		return (draft.charge !== null && this.isCheckout(draft.charge.checkout)) ? draft.charge.checkout : null;
	}

	/**
	 * Ce que devient la vente après l'annulation demandée par « Le TPE a refusé », sur le verdict du serveur (null sans
	 * réponse) : `pay` quand la carte est passée malgré tout, le serveur ayant le dernier mot, `erase` sinon.
	 */
	static getRefusedOutcome(verdict) {
		return (verdict !== null && verdict.verdict === 'successful') ? 'pay' : 'erase';
	}

	/**
	 * La grille recopiée en euros, sans l'arrondi des entiers de la vente : une entrée dont un nombre n'est pas fini,
	 * ou dont un texte de palier n'est pas une chaîne, se jette. Les articles qu'elle nomme se contrôlent là où l'écran
	 * est connu, au choix du client (getGrid()) et à la lecture (getArticle()).
	 */
	static copyGrid(grid) {

		const copied = {};

		Object.entries(grid).forEach(([parent, article]) => {

			const entry = this.copyGridArticle(article);

			if(entry !== null) {
				copied[parent] = entry;
			}

		});

		return copied;

	}

	/**
	 * Une entrée de la grille recopiée, ou null quand elle n'a pas la forme que la route `grid` rend : un texte par
	 * palier, dans l'ordre des paliers.
	 */
	static copyGridArticle(article) {

		const toFinite = value => (typeof value === 'number' || (typeof value === 'string' && value !== '')) ? Number(value) : NaN;

		if(
			article === null ||
			typeof article !== 'object' ||
			Array.isArray(article.steps) === false ||
			Array.isArray(article.volumes) === false
		) {
			return null;
		}

		const entry = {
			unitPrice: toFinite(article.unitPrice),
			unitPriceInitial: (article.unitPriceInitial === null) ? null : toFinite(article.unitPriceInitial),
			steps: article.steps.map(step => (step === null || typeof step !== 'object') ? {from: NaN, price: NaN} : {from: toFinite(step.from), price: toFinite(step.price)}),
			volumes: article.volumes.map(volume => (typeof volume === 'string') ? volume : null)
		};

		if(
			Number.isFinite(entry.unitPrice) === false ||
			(entry.unitPriceInitial !== null && Number.isFinite(entry.unitPriceInitial) === false) ||
			entry.steps.some(step => Number.isFinite(step.from) === false || Number.isFinite(step.price) === false) ||
			entry.volumes.includes(null) ||
			entry.volumes.length !== entry.steps.length
		) {
			return null;
		}

		return entry;

	}

	/**
	 * La grille `grid` reçue au choix d'un client, recopiée, ou null quand l'appareil la refuse : un article qui n'est
	 * pas sur l'écran, ou des prix que `Grid::properties()` refuserait, un prix négatif, un prix barré qui n'est pas
	 * au-dessus du prix, un palier sans quantité positive ou à prix négatif.
	 */
	static getGrid(grid, screen) {

		if(grid === null || typeof grid !== 'object' || Array.isArray(grid)) {
			return null;
		}

		const copied = {};

		for(const [parent, article] of Object.entries(grid)) {

			const entry = this.copyGridArticle(article);

			if(
				Object.hasOwn(screen.articles, parent) === false ||
				entry === null ||
				entry.unitPrice < 0 ||
				(entry.unitPriceInitial !== null && entry.unitPriceInitial <= entry.unitPrice) ||
				entry.steps.some(step => step.from <= 0 || step.price < 0)
			) {
				return null;
			}

			copied[parent] = entry;

		}

		return copied;

	}

	/**
	 * L'article `parent` tel que la vente le voit : celui du marché, sous les prix et les paliers que la grille du
	 * client lui donne. Une entrée de la grille qui n'est pas un article de l'écran n'est jamais lue.
	 */
	static getArticle(draft, screen, parent) {

		const article = screen.articles[parent];

		if(article === undefined || Object.hasOwn(draft.grid, parent) === false) {
			return article;
		}

		return {...article, ...draft.grid[parent]};

	}

	/** Le contenu que SellingMarketCalculation.calculate() reçoit pour la vente en cours. */
	static getContent(draft, screen, round = draft.round) {

		return {
			taxes: 'including',
			discountPercent: draft.discountPercent,
			discountValue: draft.discountValue,
			round: round,
			bounds: screen.bounds,
			items: draft.items.map(item => ({
				...item,
				vatRate: screen.articles[item.parent].vatRate,
				discountable: screen.articles[item.parent].discountable
			}))
		};

	}

	/** Le calcul de la vente en cours, ou `{refused}` quand une ligne sort des bornes de sa colonne. */
	static calculate(draft, screen, round = draft.round) {

		try {
			return SellingMarketCalculation.calculate(this.getContent(draft, screen, round));
		} catch(error) {

			if(error.refused === true) {
				return {refused: 'Item::price.bounds'};
			}

			throw error;

		}

	}

	/**
	 * La vente en cours après le geste `gesture`, ou `{refused}` avec la clé du message que l'écran en ligne montre
	 * pour le même refus : la vente reste alors telle quelle. Le geste est une valeur, jamais une liste de lignes,
	 * pour que deux onglets qui jouent chacun le leur sur la même vente n'en perdent aucun.
	 */
	static apply(draft, gesture, screen) {

		if(this.isTransferring(draft)) {
			return {refused: 'MarketDeviceDraft::transfer.waiting'};
		}

		if(this.isFrozen(draft)) {
			return {refused: 'MarketDevice::chargeFrozen'};
		}

		const refusedWallet = this.acceptWalletGesture(draft, gesture, screen);

		if(refusedWallet !== null) {
			return {refused: refusedWallet};
		}

		const refusedCharge = this.acceptChargeGesture(draft, gesture, screen);

		if(refusedCharge !== null) {
			return {refused: refusedCharge};
		}

		const draftNew = this.copy(draft);

		// Hors d'une carte envoyée ou payée, la vente n'a de carte que celle qui n'est pas passée, dont le bloc part au
		// premier geste
		if(this.isChargeLocked(draftNew) === false) {
			draftNew.charge = null;
		}

		switch(gesture.action) {

			case 'line' :
			case 'step' : {

				const line = (gesture.action === 'line') ? this.getLine(gesture, screen) : this.getStep(draftNew, gesture, screen);

				if(line.refused !== undefined) {
					return line;
				}

				if(line.remove === true) {
					draftNew.items = draftNew.items.filter(item => item.parent !== gesture.parent);
				} else {

					const index = draftNew.items.findIndex(item => item.parent === line.parent);

					if(index === -1) {
						draftNew.items.push(line);
					} else {
						draftNew.items[index] = line;
					}

				}

				return this.settle(draftNew, screen, {lines: true});

			}

			case 'remove' :
				draftNew.items = draftNew.items.filter(item => item.parent !== gesture.parent);
				return this.settle(draftNew, screen, {lines: true});

			case 'discount' : {

				const percent = this.toNumber(gesture.discountPercent);
				const value = this.toNumber(gesture.discountValue);

				if(
					percent === undefined ||
					value === undefined ||
					Number.isInteger(percent ?? 0) === false ||
					(percent ?? 0) < 0 ||
					(percent ?? 0) > 100 ||
					(value ?? 0) < 0
				) {
					return {refused: 'Sale::market.discount'};
				}

				draftNew.discountPercent = percent ?? 0;
				draftNew.discountValue = Math.round((value ?? 0) * 100);

				if(this.acceptDiscountChange(draftNew.discountPercent, draft.discountPercent, draft, screen) === false) {
					return {refused: 'Sale::discountPercent.discountable'};
				}

				if(this.acceptDiscountChange(draftNew.discountValue, draft.discountValue, draft, screen) === false) {
					return {refused: 'Sale::discountValue.discountable'};
				}

				return this.settle(draftNew, screen, {lines: true});

			}

			case 'customer' : {

				const applied = this.applyCustomer(draftNew, gesture, screen);

				// La grille ou la remise du client changeraient le total que la carte payée a réglé
				if(
					applied.draft !== undefined &&
					this.isLocked(draft) &&
					(applied.draft.total !== draft.total || JSON.stringify(applied.draft.items) !== JSON.stringify(draft.items))
				) {
					return {refused: 'MarketDevice::chargePaidFrozen'};
				}

				return applied;

			}

			case 'round' :

				if(screen.round === false) {
					return {refused: 'Sale::market.discount'};
				}

				draftNew.round = true;

				return this.settle(draftNew, screen, {lines: false});

			case 'paymentAdd' :
			case 'paymentFill' :
				return this.fillPayment(draftNew, gesture.method, screen);

			case 'paymentUpdate' : {

				if(
					screen.methods.includes(gesture.method) === false ||
					draftNew.payments.some(payment => payment.method === gesture.method)
				) {
					return {draft: draftNew};
				}

				draftNew.payments.filter(payment => payment.method === gesture.from && this.isPaymentCharged(payment) === false).forEach(payment => payment.method = gesture.method);

				return {draft: draftNew};

			}

			case 'paymentRemove' :
				draftNew.payments = draftNew.payments.filter(payment => payment.method !== gesture.method || this.isPaymentCharged(payment));
				return {draft: draftNew};

			case 'paymentExcess' :
				this.correctExcess(draftNew, screen);
				return {draft: draftNew};

			case 'paymentAmount' : {

				const amount = this.toNumber(gesture.amount);

				// Un montant négatif sur la ligne de la cagnotte la créditerait à la réception de la vente
				if(
					amount === undefined ||
					(gesture.method === screen.wallet && (amount ?? 0) < 0)
				) {
					return {refused: 'Payment::amountIncludingVat.check'};
				}

				draftNew.payments.filter(payment => payment.method === gesture.method && this.isPaymentCharged(payment) === false).forEach(payment => payment.amount = Math.round((amount ?? 0) * 100));

				return {draft: draftNew};

			}

			default :
				throw new Error('Geste inconnu : '+ gesture.action);

		}

	}

	/**
	 * Le client choisi dans le panneau avec sa grille, ou aucun (`customer: null`), qui rend la vente anonyme sans
	 * toucher à sa remise. Une ligne qui était au prix de son article, ou à un de ses paliers, suit l'article tel que
	 * la nouvelle grille le donne : au choix du client elle en prend le prix, à son retrait elle revient à celui du
	 * marché. Une ligne saisie à la main reste. La remise du client ne s'applique qu'à une vente qui n'en porte pas,
	 * comme `SaleLib::updateCustomer()` le fait en ligne : une remise posée à la main reste celle du vendeur.
	 */
	static applyCustomer(draft, gesture, screen) {

		let grid = {};

		if(gesture.customer !== null) {

			grid = this.getGrid(gesture.grid, screen);

			if(
				this.isCustomer(gesture.customer) === false ||
				typeof gesture.customerName !== 'string' ||
				Number.isInteger(gesture.discount) === false ||
				gesture.discount < 0 ||
				gesture.discount > 100 ||
				grid === null
			) {
				return {refused: 'Sale::market.customer'};
			}

		}

		const articlesBefore = draft.items.map(item => this.getArticle(draft, screen, item.parent));

		draft.customer = gesture.customer;
		draft.customerName = (gesture.customer === null) ? null : gesture.customerName;
		draft.customerEmail = (gesture.customer !== null && gesture.customerEmail === true);
		draft.customerWallet = (gesture.customer !== null && gesture.customerWallet === true);
		draft.grid = grid;

		let changed = false;

		for(const [index, item] of draft.items.entries()) {

			if(item.locked !== 'price' || this.isAtArticle(item, articlesBefore[index]) === false) {
				continue;
			}

			const line = this.followArticle(item, this.getArticle(draft, screen, item.parent), screen);

			if(line.refused !== undefined) {
				return line;
			}

			if(line.unitPrice !== item.unitPrice || line.unitPriceInitial !== item.unitPriceInitial) {
				draft.items[index] = line;
				changed = true;
			}

		}

		if(gesture.customer !== null && draft.discountPercent === 0 && gesture.discount > 0) {
			draft.discountPercent = gesture.discount;
			changed = true;
		}

		return changed ? this.settle(draft, screen, {lines: true}) : {draft: draft};

	}

	/**
	 * La ligne `item` est au prix de l'article `article` : à son prix, ou à un de ses paliers depuis sa base, la forme
	 * que getStep() écrit. C'est la lecture de `SellingMarketCalculation.getStepUnitPrice()`, écrite à part parce
	 * qu'elle compare deux prix et non un seul. La ligne est en dix-millièmes, l'article en euros.
	 */
	static isAtArticle(item, article) {

		const toUnit = value => (value === null) ? null : Math.round(Number(value) * 10000);
		const base = toUnit(article.unitPriceInitial ?? article.unitPrice);

		if(
			item.unitPrice === toUnit(article.unitPrice) &&
			item.unitPriceInitial === toUnit(article.unitPriceInitial)
		) {
			return true;
		}

		return (
			item.unitPriceInitial === base &&
			article.steps.some(step => toUnit(step.price) === item.unitPrice)
		);

	}

	/**
	 * La ligne `item` repartie de l'article `article` : sa quantité reste, son prix est celui que les paliers de
	 * l'article donnent à cette quantité, et getLine() la juge comme une saisie.
	 */
	static followArticle(item, article, screen) {

		const number = item.number / 10000;
		const base = article.unitPriceInitial ?? article.unitPrice;
		const unitPrice = SellingMarketCalculation.getStepUnitPrice(article.steps, base, article.unitPrice, number);

		return this.getLine({
			parent: item.parent,
			locked: item.locked,
			number: number,
			unitPrice: base,
			unitPriceDiscount: (unitPrice < base) ? unitPrice : null,
			price: item.price / 100,
			packaging: (item.packaging === null) ? null : item.packaging / 10000
		}, screen);

	}

	/** Un id de client tel que `MarketDeviceLib::buildContent()` l'accepte : un entier strictement positif. */
	static isCustomer(customer) {
		return (Number.isInteger(customer) && customer > 0);
	}

	/**
	 * Un nombre saisi : null pour un champ vide, undefined pour ce qui n'est pas un nombre, que l'appelant refuse.
	 */
	static toNumber(value) {

		if(value === null || value === undefined || value === '') {
			return null;
		}

		const number = Number(value);

		return Number.isFinite(number) ? number : undefined;

	}

	/**
	 * La ligne que le pavé enregistre, sous les mêmes refus que `Item::properties()` sur une vente de caisse : la
	 * valeur que `locked` désigne se déduit, et peut arriver vide ; les deux autres sont dues, et celle qui divise ne
	 * vaut pas zéro. Un prix remisé n'est permis que plus bas que le prix de base, qui devient alors le prix initial.
	 */
	static getLine(gesture, screen) {

		if(
			screen.articles[gesture.parent] === undefined ||
			this.LOCKED.includes(gesture.locked) === false
		) {
			return {refused: 'Sale::market.items'};
		}

		const number = this.toNumber(gesture.number);
		const unitPriceBase = this.toNumber(gesture.unitPrice);
		const unitPriceDiscount = this.toNumber(gesture.unitPriceDiscount);
		const price = this.toNumber(gesture.price);
		const packaging = this.toNumber(gesture.packaging);

		if([number, unitPriceBase, unitPriceDiscount, price, packaging].includes(undefined)) {
			return {refused: 'Sale::market.items'};
		}

		if(number === null && gesture.locked !== 'number') {
			return {refused: 'Item::number.empty'};
		}

		if(price === null && gesture.locked !== 'price') {
			return {refused: 'Item::price.locked'};
		}

		if(unitPriceBase === null && gesture.locked !== 'unit-price') {
			return {refused: 'Item::unitPrice.check'};
		}

		if(unitPriceDiscount !== null && unitPriceBase !== null && unitPriceDiscount >= unitPriceBase) {
			return {refused: 'Item::unitPriceDiscount.value'};
		}

		if(unitPriceDiscount !== null && unitPriceBase !== null && unitPriceBase >= 0 && unitPriceDiscount < 0) {
			return {refused: 'Item::unitPriceDiscount.negative'};
		}

		const unitPrice = (unitPriceDiscount !== null) ? unitPriceDiscount : unitPriceBase;

		if(gesture.locked === 'number' && unitPrice === 0) {
			return {refused: (unitPriceDiscount !== null) ? 'Item::unitPriceDiscount.division' : 'Item::unitPrice.division'};
		}

		if(gesture.locked === 'unit-price' && number === 0) {
			return {refused: 'Item::number.division'};
		}

		return {
			parent: gesture.parent,
			locked: gesture.locked,
			number: Math.round((number ?? 0) * 10000),
			unitPrice: Math.round((unitPrice ?? 0) * 10000),
			unitPriceInitial: (unitPriceDiscount !== null && unitPriceBase !== null) ? Math.round(unitPriceBase * 10000) : null,
			price: Math.round((price ?? 0) * 100),
			// Un colis vide ou nul n'est pas un colisage : la colonne le refuserait, et la vente partirait en `show`
			packaging: (packaging === null || packaging === 0) ? null : Math.round(packaging * 10000)
		};

	}

	/**
	 * Le « +1 » ou le « -1 » d'une tuile, comme l'écran en ligne le poste (`MarketUi::getSaleItem()`) : la nouvelle
	 * quantité, le prix unitaire que le barème lui donne, et le montant de la ligne telle qu'elle est. Une ligne qui
	 * redescend à zéro se retire. L'article est celui que la grille du client donne (getArticle()).
	 */
	static getStep(draft, gesture, screen) {

		const article = this.getArticle(draft, screen, gesture.parent);

		if(article === undefined) {
			return {refused: 'Sale::market.items'};
		}

		const item = draft.items.find(item => item.parent === gesture.parent) ?? null;

		const current = (item === null) ? {
			locked: article.locked,
			number: 0,
			unitPrice: article.unitPrice,
			unitPriceInitial: article.unitPriceInitial,
			price: article.price,
			packaging: null
		} : {
			locked: item.locked,
			number: item.number / 10000,
			unitPrice: item.unitPrice / 10000,
			unitPriceInitial: (item.unitPriceInitial === null) ? null : item.unitPriceInitial / 10000,
			price: item.price / 100,
			packaging: (item.packaging === null) ? null : item.packaging / 10000
		};

		const number = SellingMarketCalculation.round(current.number + gesture.delta, 4);

		if(number <= 0) {
			return {remove: true};
		}

		const base = current.unitPriceInitial ?? current.unitPrice;
		const unitPrice = SellingMarketCalculation.getStepUnitPrice(article.steps, base, current.unitPrice, number);

		return this.getLine({
			parent: gesture.parent,
			locked: current.locked,
			number: number,
			unitPrice: base,
			unitPriceDiscount: (unitPrice < base) ? unitPrice : null,
			price: current.price,
			packaging: current.packaging
		}, screen);

	}

	/**
	 * La vente recalculée après un geste : les lignes gardent les valeurs que leur calcul déduit, et un changement des
	 * lignes ou de la remise retire l'arrondi, que le total suivant rendrait faux, sauf quand la structure arrondit
	 * automatiquement (`roundAuto`) : la vente se recalcule alors entière, puis s'arrondit, comme
	 * `SaleLib::recalculateRounded()`. Les règlements suivent comme `PaymentMarketLib::fillMethod()` les fait suivre en
	 * ligne.
	 */
	static settle(draft, screen, {lines}) {

		if(lines) {
			draft.round = (screen.roundAuto === true);
		}

		const calculated = this.calculate(draft, screen);

		if(calculated.refused !== undefined) {
			return calculated;
		}

		draft.items = calculated.items;
		draft.total = calculated.priceIncludingVat;

		this.fillDefault(draft, calculated.priceIncludingVat, screen);

		return {draft: draft};

	}

	/**
	 * `PaymentMarketLib::fillMethod()` sans moyen nommé : un règlement seul prend le total, une vente sans
	 * règlement prend le moyen par défaut de la caisse, et plusieurs règlements restent tels quels.
	 */
	static fillDefault(draft, total, screen) {

		if(draft.payments.length === 1) {
			draft.payments[0].amount = total;
		} else if(draft.payments.length === 0 && screen.method !== null && screen.methods.includes(screen.method)) {
			draft.payments.push({method: screen.method, amount: total});
		}

	}

	/** `PaymentMarketLib::fillMethod()` sur le moyen `method` : il prend ce qui reste à régler. */
	static fillPayment(draft, method, screen) {

		if(screen.methods.includes(method) === false) {
			return {draft: draft};
		}

		const calculated = this.calculate(draft, screen);

		if(calculated.refused !== undefined) {
			return calculated;
		}

		const sum = draft.payments.reduce((sum, payment) => sum + payment.amount, 0);
		const payment = draft.payments.find(payment => payment.method === method && this.isPaymentCharged(payment) === false) ?? null;

		const total = calculated.priceIncludingVat;
		const bound = amount => this.boundPayment(amount, method, draft.payments, total, screen);

		if(payment === null) {
			draft.payments.push({method: method, amount: bound(total - sum)});
		} else {
			payment.amount = bound(total - sum + payment.amount);
		}

		return {draft: draft};

	}

	/**
	 * « Corriger le trop-perçu » sur la vente `draft`, qu'il change : le geste de la baguette à l'envers. De la dernière
	 * ligne modifiable vers la première, chacune revient à ce que les autres laissent du total, bornée comme par
	 * « Compléter » (boundPayment()), tant que les règlements dépassent le total : une ligne arrêtée à zéro passe le
	 * reste à celle d'avant, la cagnotte comprise, qui ne règle plus alors que le total. La ligne d'une carte envoyée ou
	 * payée ne bouge pas. Une cagnotte ramenée à zéro ne donne plus le sens des autres lignes (boundPayment()) : sur un
	 * total négatif, les espèces arrêtées à zéro par elle descendent alors au total, d'où le tour suivant, tant qu'une
	 * ligne bouge encore.
	 */
	static correctExcess(draft, screen) {

		const card = this.isChargeLocked(draft) ? screen.card.method : null;
		const getSum = () => draft.payments.reduce((sum, payment) => sum + payment.amount, 0);
		const payments = draft.payments
			.filter(payment => payment.method !== card && this.isPaymentCharged(payment) === false)
			.reverse();

		let changed = true;

		while(changed && getSum() > draft.total) {

			changed = false;

			payments.forEach(payment => {

				const sum = getSum();

				if(sum > draft.total) {

					const amount = this.boundPayment(draft.total - sum + payment.amount, payment.method, draft.payments, draft.total, screen);

					if(amount !== payment.amount) {
						payment.amount = amount;
						changed = true;
					}

				}

			});

		}

	}

	/**
	 * Le montant `amount` que « Compléter » donne au moyen `method`, comme `PaymentMarketLib::boundFill()` : il s'arrête
	 * à zéro plutôt que de passer contre le total `total`, un excédent reste, et accept() le refuse. Sur une vente qui
	 * porte la cagnotte, c'est elle qui donne le sens et non le total, même négatif : un autre moyen rendrait ce qu'elle
	 * a payé, et elle-même deviendrait un recrédit, que la caisse sur appareil ne fait pas (acceptWalletPay()). Ramenée à
	 * zéro, elle ne donne plus le sens aux autres moyens, que le total oriente, et reste elle-même positive. Une carte
	 * payée au TPE au-delà du total ne se reprend pas : les espèces rendent ce trop-payé, jusqu'à lui et pas plus loin
	 * (getChargedExcess()), et les autres moyens s'arrêtent à zéro.
	 */
	static boundPayment(amount, method, payments, total, screen) {

		const excess = this.getChargedExcess(payments, total, screen);

		if(excess > 0) {
			return screen.cash.includes(method) ? Math.max(amount, -excess) : Math.max(amount, 0);
		}

		const wallet = payments
			.filter(payment => payment.method === screen.wallet)
			.reduce((sum, payment) => sum + payment.amount, 0);

		const negative = (wallet !== 0 || method === screen.wallet) ? (wallet < 0) : (total < 0);

		return negative ? Math.min(amount, 0) : Math.max(amount, 0);

	}

	/**
	 * Ce que les cartes payées au TPE de `payments` ont réglé au-delà du total `total`, en centimes, comme
	 * `PaymentMarketLib::getChargedExcess()` : zéro sans trop-payé, et sur une vente qui porte la cagnotte.
	 */
	static getChargedExcess(payments, total, screen) {

		if(payments.some(payment => payment.method === screen.wallet)) {
			return 0;
		}

		const charged = payments
			.filter(payment => this.isPaymentCharged(payment))
			.reduce((sum, payment) => sum + payment.amount, 0);

		// Sans carte payée, une vente à total négatif n'a rien de trop : elle rend ce que le total dit
		return (charged > 0) ? Math.max(charged - total, 0) : 0;

	}

	/**
	 * Les règlements `payments` rendent en espèces le trop-payé de leurs cartes (getChargedExcess()), sans aller plus
	 * loin, comme `PaymentMarketLib::acceptChargedExcess()` : seules les espèces y sont négatives, et pas en deçà de ce
	 * trop-payé. accept() admet alors des règlements contre le total, une fois leur somme tombée juste.
	 */
	static acceptChargedExcess(payments, total, screen) {

		const excess = this.getChargedExcess(payments, total, screen);

		if(excess === 0) {
			return false;
		}

		const others = payments.filter(payment => this.isPaymentCharged(payment) === false);
		const cash = others
			.filter(payment => screen.cash.includes(payment.method))
			.reduce((sum, payment) => sum + payment.amount, 0);

		return (
			cash >= -excess &&
			others.some(payment => payment.amount < 0 && screen.cash.includes(payment.method) === false) === false
		);

	}

	/**
	 * Les lignes et les règlements que la vente en cours scelle : les lignes recalculées, les règlements nuls
	 * retirés comme `PaymentMarketLib::clean()` les retire à la vente payée en ligne. Une vente gratuite garde son
	 * premier règlement, une vente envoyée en portant au moins un.
	 */
	static prepare(draft, screen) {

		const calculated = this.calculate(draft, screen);

		if(calculated.refused !== undefined) {
			return calculated;
		}

		let payments = draft.payments.filter(payment => payment.amount !== 0);

		if(payments.length === 0 && draft.payments.length > 0 && calculated.priceIncludingVat === 0) {
			payments = [draft.payments[0]];
		}

		return {
			items: calculated.items,
			// L'id d'envoi d'une carte payée part avec son règlement, jamais son TPE, qui reste sur l'appareil
			payments: payments.map(payment => ({
				method: payment.method,
				amount: payment.amount,
				...((payment.checkout === undefined) ? {} : {checkout: payment.checkout})
			})),
			total: calculated.priceIncludingVat
		};

	}

	/**
	 * Ce que « Vente annulée » fait de la vente en cours `draft` : `erase` l'efface de l'appareil quand elle ne porte
	 * aucun règlement, `cancel` la scelle annulée pour garder la trace de ses règlements (Q2 du lot R16), et null quand
	 * sa carte est passée au TPE, ou que son sort reste à connaitre, comme quand une ligne est déjà payée au TPE : une
	 * carte payée ne s'annule pas. Une ligne de carte que le TPE a refusée n'est pas un règlement.
	 */
	static getCancel(draft, screen) {

		if(
			(draft.charge !== null && draft.charge.state !== 'failed') ||
			draft.payments.some(payment => this.isPaymentCharged(payment))
		) {
			return null;
		}

		return (this.getCancelPayments(draft, screen).length === 0) ? 'erase' : 'cancel';

	}

	/**
	 * Les règlements que garde une vente annulée : ceux qui ne sont pas nuls, sans la ligne de la carte que le TPE a
	 * refusée, qui n'a rien encaissé, ni celle de la cagnotte, que seule la réception d'une vente payée débite.
	 */
	static getCancelPayments(draft, screen) {

		const failed = (draft.charge !== null && draft.charge.state === 'failed');

		return draft.payments
			.filter(payment => payment.amount !== 0)
			.filter(payment => failed === false || payment.method !== screen.card.method)
			.filter(payment => payment.method !== screen.wallet)
			.map(payment => ({
				method: payment.method,
				amount: payment.amount
			}));

	}

	/** Les lignes et les règlements que la vente en cours scelle quand on l'annule (getCancel()). */
	static prepareCancel(draft, screen) {

		const calculated = this.calculate(draft, screen);

		if(calculated.refused !== undefined) {
			return calculated;
		}

		return {
			items: calculated.items,
			payments: this.getCancelPayments(draft, screen),
			total: calculated.priceIncludingVat
		};

	}

	/**
	 * La clé du refus que le serveur opposerait au contenu `content` avant de l'accepter, ou null : la forme de
	 * `MarketDeviceLib::buildContent()`, les bornes des colonnes et le règlement de `MarketLib::doPaidMarketSale()`.
	 * Le serveur reste juge, mais une vente qu'il refuserait ne prend pas de numéro. Une vente annulée (`canceled`)
	 * n'encaisse rien : ni sa carte ne passe au TPE, ni ses règlements n'ont à faire son total.
	 */
	static accept(content, screen, total) {

		if(content.payments.length === 0) {
			return 'Market::emptyPayment';
		}

		const refusedItems = this.acceptItems(content, screen);

		if(refusedItems !== null) {
			return refusedItems;
		}

		const paymentsAccepted = (
			content.payments.length <= screen.payments &&
			content.payments.every(payment => (
				Number.isInteger(payment.method) &&
				Number.isInteger(payment.amount) &&
				screen.methods.includes(payment.method) &&
				(payment.checkout === undefined || this.isCheckout(payment.checkout))
			))
		);

		if(paymentsAccepted === false) {
			return 'Sale::market.payments';
		}

		// Q2 A : en ligne, avec un TPE apparié, la carte SumUp passe par lui. Sans TPE, elle se déclare payée comme un
		// autre moyen, ce que le serveur accepte toujours
		const canceled = (content.canceled === true);

		if(
			canceled === false &&
			screen.card.readers.length > 0 &&
			content.payments.some(payment => payment.method === screen.card.method && payment.checkout === undefined)
		) {
			return 'MarketDevice::chargeRequired';
		}

		if(this.acceptDiscount(content, screen) === false) {
			return 'Sale::market.discount';
		}

		// Une vente sans client n'en porte pas la clé : `null` n'est pas une forme que le serveur accepte
		if(content.customer !== undefined && this.isCustomer(content.customer) === false) {
			return 'Sale::market.customer';
		}

		if(canceled) {
			return null;
		}

		const sum = content.payments.reduce((sum, payment) => sum + payment.amount, 0);

		// Les règles de MarketLib::doPaidMarketSale() : une vente à total nul ou négatif ne demande rien au client, et
		// aucun règlement ne va contre le total
		if(sum !== total && total <= 0) {
			return 'Market::inconsistencyTotalMismatch';
		}

		if(sum > total) {
			return 'Market::inconsistencyTotalExcess';
		}

		if(sum < total) {
			return 'Market::inconsistencyTotal';
		}

		// Seule exception, une carte payée au TPE au-delà du total, que les espèces rendent
		if(this.acceptChargedExcess(content.payments, total, screen)) {
			return null;
		}

		if(total < 0 && content.payments.some(payment => payment.amount > 0)) {
			return 'Market::paymentPositive';
		}

		if(total >= 0 && content.payments.some(payment => payment.amount < 0)) {
			return 'Market::paymentNegative';
		}

		return null;

	}

	/**
	 * La clé du refus que le serveur opposerait au différé `content` (`MarketDeviceLib::buildNotPaidContent()`), ou
	 * null : les lignes et la remise passent les contrôles de la vente payée, et le client est dû, `MarketLib::
	 * createNotPaidFromMarketDevice()` refusant une vente différée sans client.
	 */
	static acceptNotPaid(content, screen) {

		const refusedItems = this.acceptItems(content, screen);

		if(refusedItems !== null) {
			return refusedItems;
		}

		if(this.acceptDiscount(content, screen) === false) {
			return 'Sale::market.discount';
		}

		if(this.isCustomer(content.customer) === false) {
			return 'Sale::market.customer';
		}

		return null;

	}

	/** Le refus que les lignes de `content` appellent, ou null, pour la vente payée comme pour le différé. */
	static acceptItems(content, screen) {

		const isInteger = value => Number.isInteger(value);
		const isIntegerOrNull = value => (value === null || Number.isInteger(value));
		const inBounds = (value, [min, max]) => (value >= min && value <= max);

		const itemsAccepted = (
			content.items.length > 0 &&
			content.items.length <= screen.lines &&
			new Set(content.items.map(item => item.parent)).size === content.items.length &&
			content.items.every(item => (
				isInteger(item.parent) &&
				screen.articles[item.parent] !== undefined &&
				this.LOCKED.includes(item.locked) &&
				isInteger(item.number) &&
				isInteger(item.unitPrice) &&
				isIntegerOrNull(item.unitPriceInitial) &&
				isInteger(item.price) &&
				isIntegerOrNull(item.packaging) &&
				(item.locked !== 'number' || item.unitPrice !== 0) &&
				(item.locked !== 'unit-price' || item.number !== 0) &&
				inBounds(item.number, screen.bounds.number) &&
				inBounds(item.unitPrice, screen.bounds.unitPrice) &&
				(item.unitPriceInitial === null || inBounds(item.unitPriceInitial, screen.bounds.unitPriceInitial)) &&
				(item.packaging === null || inBounds(item.packaging, screen.bounds.packaging))
			))
		);

		if(itemsAccepted === false) {
			return 'Sale::market.items';
		}

		// Item::properties() refuse un prix remisé qui ne descend pas sous le prix de base
		if(content.items.some(item => item.unitPriceInitial !== null && item.unitPriceInitial <= item.unitPrice)) {
			return 'Item::unitPriceDiscount.value';
		}

		// ni un prix remisé négatif sur un article à prix positif
		if(content.items.some(item => item.unitPriceInitial !== null && item.unitPriceInitial >= 0 && item.unitPrice < 0)) {
			return 'Item::unitPriceDiscount.negative';
		}

		return null;

	}

	/**
	 * `Sale::acceptDiscountChange()` : une remise qui change pour `value` se pose sur une vente sans ligne, ou dont une
	 * ligne la reçoit. La vente d'un appareil arrive neuve au serveur, qui ne pose pas la question : l'écran la pose au
	 * geste, comme la caisse en ligne la pose au champ.
	 */
	static acceptDiscountChange(value, valueOld, draft, screen) {

		if(
			value <= 0 ||
			value === valueOld ||
			draft.items.length === 0
		) {
			return true;
		}

		return this.getContent(draft, screen).items.some(item => SellingMarketCalculation.isInDiscountBase(item));

	}

	/** La remise et l'arrondi de `content` tels que le serveur les accepte. */
	static acceptDiscount(content, screen) {

		return (
			Number.isInteger(content.discountPercent) &&
			Number.isInteger(content.discountValue) &&
			content.discountPercent >= 0 &&
			content.discountPercent <= 100 &&
			content.discountValue >= 0 &&
			typeof content.round === 'boolean' &&
			(content.round === false || screen.round !== false)
		);

	}

	/**
	 * Le corps que doSendNotPaid reçoit pour la vente en cours `draft` du service `key`, ou `{refused}` : les seules
	 * clés que `MarketDeviceLib::buildNotPaidContent()` accepte, sans règlement, numéro ni heure de vente, et le total
	 * que le vendeur a vu, que le serveur recalcule et compare. Le client n'y est que pour une vente qui en a un.
	 */
	static getNotPaidContent(draft, screen, key) {

		// Le différé ne porte aucun règlement : une carte envoyée ou payée s'y perdrait
		if(this.isLocked(draft) || this.isFrozen(draft)) {
			return {refused: 'MarketDevice::chargeNotPaid'};
		}

		// Le règlement en cagnotte s'y perdrait de même, et le vendeur croirait le solde débité
		if(this.hasWallet(draft, screen)) {
			return {refused: 'MarketDevice::walletNotPaid'};
		}

		const prepared = this.prepare(draft, screen);

		if(prepared.refused !== undefined) {
			return prepared;
		}

		return {
			key: key,
			...((draft.customer === null) ? {} : {customer: draft.customer}),
			discountPercent: draft.discountPercent,
			discountValue: draft.discountValue,
			round: draft.round,
			items: prepared.items.map(item => ({
				parent: item.parent,
				locked: item.locked,
				number: item.number,
				unitPrice: item.unitPrice,
				unitPriceInitial: item.unitPriceInitial,
				price: item.price,
				packaging: item.packaging
			})),
			total: prepared.total,
			createdAt: draft.createdAt
		};

	}

	/**
	 * L'issue d'un différé : `{json}` pour une réponse lisible, `{status}` pour une requête rejetée, `{timeout: true}`
	 * pour un délai passé. Seule une réponse qui nomme la vente créée (`sale`) l'a enregistrée (`sent`). Une réponse
	 * lisible qui ne la nomme pas, la chaîne d'erreur ou un 4xx, est un refus : rien n'a été écrit (`refused`). Tout le
	 * reste, la coupure, le délai, un 5xx ou une page qui n'est pas du json, ne dit pas si la vente est enregistrée
	 * (`lost`).
	 */
	static settleNotPaid(outcome) {

		if(outcome.json !== undefined) {

			const sale = (outcome.json !== null && typeof outcome.json === 'object') ? outcome.json.sale : undefined;

			return (Number.isInteger(sale) && sale > 0) ? 'sent' : 'refused';

		}

		if(
			'status' in outcome &&
			SellingMarketDeviceQueue.getFailure(outcome.status) === 'refused'
		) {
			return 'refused';
		}

		return 'lost';

	}

	/**
	 * Les lignes que la liste des ventes ajoute à celles du serveur : les ventes en cours de l'appareil dans « Ventes
	 * en cours », celles qui attendent leur envoi ou qu'on a refusées dans « Ventes payées », les plus récentes
	 * d'abord comme le serveur les range. Une vente reçue y reste tant que la liste du serveur affichée ne la porte pas
	 * (`shown`, les ids de ses lignes) : l'écran rouvert sans réseau est plus ancien qu'elle. Une vente mise de côté y
	 * reste, marquée, jusqu'à l'effacement du poste (Q6 A du lot L3) : le serveur la garde hors de ses ventes, et
	 * l'appareil est le seul à la montrer au vendeur.
	 *
	 * Les ventes refusées d'un poste précédent, `previous`, s'y ajoutent sous leur clé (`key`), que n'ont pas les
	 * lignes du poste en cours : le poste suivant repart à 1, et un même numéro peut désigner deux ventes.
	 *
	 * Une vente en cours payée qui attend son numéro (`paying`, leurs ids) est déjà dans « Ventes payées », en file
	 * comme elle le sera, sans attendre la fin de la pastille : elle garde son id de vente en cours (`draft`), par
	 * lequel elle s'ouvre jusqu'à ce que la file la porte.
	 */
	static listLines(drafts, sales, shown, previous = [], paying = []) {

		const lines = [];

		// Une vente en cours ou une vente en file écrites avant que l'appareil ne connaisse le client n'ont pas de nom
		drafts.forEach(draft => lines.push(paying.includes(draft.id) ? {
			list: 'paid',
			id: draft.id,
			at: draft.createdAt,
			price: draft.total,
			customerName: draft.customerName ?? null,
			sign: 'queued',
			key: null,
			draft: true
		} : {
			list: 'draft',
			id: draft.id,
			at: draft.createdAt,
			price: draft.total,
			customerName: draft.customerName ?? null,
			sign: this.isCharging(draft) ? 'charging' : null,
			key: null
		}));

		sales
			.filter(sale => (
				['queued', 'sending', 'refused'].includes(sale.state) ||
				// Reprise par le gérant, elle se lit dans la liste du serveur comme une vente reçue, sous la vente née de la reprise
				(sale.state === 'setAside' && (SellingMarketDeviceQueue.isResumed(sale) === false || shown.includes(sale.resumedSaleId) === false)) ||
				(sale.state === 'sent' && shown.includes(sale.saleId) === false)
			))
			.forEach(sale => lines.push(this.getPaidLine(sale, null, sales)));

		previous.forEach(sale => lines.push(this.getPaidLine(sale, sale.key)));

		return lines.sort((line1, line2) => {

			if(line1.at !== line2.at) {
				return (line1.at < line2.at) ? 1 : -1;
			}

			// Une correction scelle son avoir puis la vente neuve dans la même seconde : le numéro du poste dit l'ordre
			if(this.isSequenced(line1) && this.isSequenced(line2) && line1.key === line2.key) {
				return line2.id - line1.id;
			}

			return 0;

		});

	}

	/** Vrai pour une ligne de vente scellée : son `id` est le numéro du poste, qui suit l'ordre du scellement. */
	static isSequenced(line) {
		return (line.list !== 'draft' && line.draft === undefined);
	}

	/**
	 * La ligne d'une vente scellée, payée ou annulée, sous la clé `key` de son service quand elle vient d'un poste
	 * précédent, null sinon. `sales` sont les ventes voisines, où se lit l'avoir qui annule celle-ci (`correctPair`) : un
	 * poste précédent n'y laisse que des ventes refusées, qu'aucun avoir n'annule.
	 */
	static getPaidLine(sale, key, sales = []) {

		return {
			list: SellingMarketDeviceQueue.isCanceled(sale) ? 'canceled' : 'paid',
			id: sale.sequence,
			at: SellingMarketDeviceQueue.getCreatedAt(sale),
			price: sale.sale.payments.reduce((sum, payment) => sum + payment.amount, 0),
			customerName: sale.customerName ?? null,
			...(SellingMarketDeviceQueue.isCorrection(sale) ? {correction: true} : {}),
			...(SellingMarketDeviceQueue.isCorrectPair(sales, sale) ? {correctPair: true} : {}),
			...(SellingMarketDeviceQueue.isResumed(sale) ? {resumed: true} : {}),
			sign: (sale.state === 'sending') ? 'queued' : sale.state,
			key: key
		};

	}

	/**
	 * Vrai pour une ligne payée qui compte parmi les ventes du marché, comme le serveur les compte : ni refusée, ni mise
	 * de côté sans reprise (SellingMarketDeviceQueue.countReceived()). Elle se liste dans « Ventes payées » sans entrer
	 * dans le nombre de ventes de l'en-tête.
	 */
	static isEntered(line) {
		return (
			line.list === 'paid' &&
			line.sign !== 'refused' &&
			(line.sign !== 'setAside' || line.resumed === true)
		);
	}

}
