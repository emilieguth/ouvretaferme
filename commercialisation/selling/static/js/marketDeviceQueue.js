/**
 * Ce que la file d'un poste de caisse décide (chantier caisse, lot L3c-file) : l'état d'une vente après chaque
 * envoi, l'ordre des envois, l'attente, ce qui bloque la déconnexion et le rendu, et l'état que montre la marque.
 * Rien ici ne touche au DOM, à IndexedDB, aux verrous ni au réseau : SellingMarketDeviceSend applique ce que ce
 * module rend, et le test MarketDeviceQueue l'éprouve sous node. L'heure arrive en argument.
 *
 * Une vente de la file est dans l'un de ces états :
 * - `queued` : scellée, elle attend son envoi, après `retryAt` (millisecondes) ;
 * - `sending` : un onglet l'envoie sous le verrou d'envoi ;
 * - `refused` : le serveur l'a refusée en la montrant (`show`) ; rien ne l'efface, et elle ne sort de cet état que
 *   mise de côté par le serveur, à la demande du vendeur (lot L4). Tant qu'elle y est, le poste ne se rend plus
 *   depuis l'appareil (décision du 18/10). `refusedKept` dit que le serveur a refusé aussi de la mettre de
 *   côté : elle reste alors sur l'appareil, et seul un administrateur ferme le poste ;
 * - `setAside` : le serveur l'a gardée hors des totaux, à l'envoi ou à la demande du vendeur ; elle reste visible
 *   jusqu'à l'effacement du poste ;
 * - `sent` : le serveur l'a reçue (`received`), sous l'id `saleId`. Elle a quitté la file, mais reste sur l'appareil
 *   tant que l'écran gardé pour la coquille ne la porte pas, pour que l'écran rouvert sans réseau la compte
 *   (SellingMarketDeviceShell.save()). Elle s'efface aussi avec ce qui rouvre l'écran, à la déconnexion et à la
 *   désinscription du service worker.
 * Ni `setAside` ni `sent` n'attendent : rien ne les renvoie, et elles ne retiennent ni la déconnexion, ni le rendu,
 * ni l'effacement du poste.
 *
 * Le ticket d'une vente (lot L5b) se garde à côté de son état, hors du corps scellé : `ticketAt` est l'heure de
 * l'appareil à la première impression, `ticketSeal` l'acte scellé qui le dit au serveur, `ticketSent` vrai une fois
 * que le serveur l'a pris, `ticketRefused` vrai quand il a dit ne jamais le prendre (lot R7). L'acte part avec la
 * vente quand elle est encore en file, seul après elle sinon. Une vente `sent` ou `setAside` dont l'acte n'est pas
 * parti retient l'effacement du poste : perdu, il laisserait la vente annulable en ligne alors que son ticket est
 * entre les mains du client. Refusé, il ne retient plus rien, et l'appareil imprime toujours « Duplicata ».
 *
 * Le ticket demandé par e-mail (lot ticket-differe) se garde aussi hors du corps scellé, sous `ticketEmail` : null, ou
 * `{email, customer, requestedAt, sentAt, refusedAt, refused}`. `email` est l'adresse tapée, null quand le serveur lit
 * celle de la fiche du client (`customer`) ; elle ne reste sur l'appareil que jusqu'à l'envoi pris, et une vente mise
 * de côté, qui n'enverra jamais, la perd aussi. `requestedAt` est l'instant de la demande, en millisecondes, par
 * lequel le serveur reconnait une demande déjà envoyée ; `sentAt` et `refusedAt` celui de la réponse, et `refused`
 * vaut `email` pour une adresse refusée, que le vendeur corrige, ou `sale` pour une vente qui n'en aura pas. La
 * demande part seule, une fois la vente reçue et l'acte de son ticket imprimé parti : celui-ci ferme la vente, et le
 * ticket envoyé est alors un duplicata. Demandé, le ticket compte comme sorti tant qu'il n'est pas refusé
 * (isTicketIssued()), et n'est un original sorti qu'une fois parti (isTicketDuplicate()). Un ticket sorti ferme le
 * remplacement des modes de règlement, jamais la correction (acceptCorrect()).
 *
 * Le remplacement du mode d'un règlement (lot R19) se garde de même hors du corps scellé, dans `replaces`, un acte
 * scellé par geste, dans l'ordre : `from` et `to` désignent les modes, `replacedAt` est l'heure de l'appareil, `sent`
 * et `refused` disent ce que le serveur en a fait. Le geste ne se fait que jusqu'au ticket, qui ferme la vente : un
 * acte de ticket ne part donc jamais avant les remplacements de sa vente, que le serveur refuserait après lui.
 */
class SellingMarketDeviceQueue {

	static BACKOFF_FIRST = 2000;
	static BACKOFF_LAST = 60000;

	// Les statuts d'un intermédiaire qui n'a pas joint le serveur de l'application : nginx pendant un arrêt ou un
	// redémarrage, un répartiteur, un proxy. Une page de maintenance en 503 vaut aussi un serveur injoignable : la
	// vente reste gardée et repart quand il répond, ce qui est voulu. Le service worker les lit aussi
	static UNREACHED = [502, 503, 504];

	// Trop de requêtes : le serveur est joint mais n'a pas lu celle-ci. Lue comme un refus, elle effacerait la prise
	// d'un poste ou ferait oublier le remplacement d'un mode de règlement
	static THROTTLED = 429;

	/**
	 * Ce que dit une requête de la caisse qui n'a pas rendu de json, d'après son statut, seul endroit où un statut se
	 * lit (lot R8) :
	 * - `unanswered` : personne de l'application n'a répondu, comme sur un réseau coupé. Sans statut, sur un
	 *   intermédiaire (`UNREACHED`), et sur un 2xx ou un 3xx illisible : l'application ne rend un succès qu'en json
	 *   et un refus de donnée qu'en 404, donc une page en 200 vient d'ailleurs, un portail ou un proxy ;
	 * - `refused` : un 4xx, le serveur a jugé et refusé ;
	 * - `failed` : tout autre 5xx et le 429 (`THROTTLED`), le serveur a répondu sans rien juger.
	 */
	static getFailure(status) {

		if(
			status === null ||
			this.UNREACHED.includes(status) ||
			status < 400
		) {
			return 'unanswered';
		}

		return (status < 500 && status !== this.THROTTLED) ? 'refused' : 'failed';

	}

	/**
	 * La ligne de la file pour la vente scellée `sale` (le corps que doSend reçoit, sans `pending`), construite champ
	 * par champ : rien d'autre que ce qui est nommé ici n'entre dans la base partagée par les comptes du navigateur.
	 * Le client n'entre dans le corps que pour une vente qui en a un, comme le sceau l'omet, et la carte que pour le
	 * règlement passé au TPE. Le nom du client (`customerName`) et celui du TPE de chaque carte, par id d'envoi
	 * (`readerNames`), restent sur la ligne, hors du corps : l'écran les montre, le serveur ne les reçoit jamais. De
	 * même `customerEmail`, vrai quand la fiche du client a une adresse, qui propose de lui envoyer le ticket.
	 */
	static create(context, key, sale, customerName = null, readerNames = {}, customerEmail = false) {

		return {
			key: key,
			sequence: sale.marketSequence,
			structure: context.structure,
			market: context.market,
			user: context.user,
			sale: {
				key: sale.key,
				marketSequence: sale.marketSequence,
				marketChainHash: sale.marketChainHash,
				marketSeal: sale.marketSeal,
				soldAt: sale.soldAt,
				createdAt: sale.createdAt,
				discountPercent: sale.discountPercent,
				discountValue: sale.discountValue,
				round: sale.round,
				...((sale.customer === undefined) ? {} : {customer: sale.customer}),
				...((sale.canceled === true) ? {canceled: true} : {}),
				...((sale.corrects === undefined) ? {} : {corrects: {sequence: sale.corrects.sequence, seal: sale.corrects.seal}}),
				...((sale.creditNote === undefined) ? {} : {creditNote: {sequence: sale.creditNote.sequence, seal: sale.creditNote.seal}}),
				// Hors de la forme scellée : la vente en cours d'où sort la vente, que le serveur retire de la liste partagée
				// à la réception. Un avoir n'en sort pas
				...((sale.draft === undefined) ? {} : {draft: sale.draft}),
				items: sale.items.map(item => ({
					parent: item.parent,
					locked: item.locked,
					number: item.number,
					unitPrice: item.unitPrice,
					unitPriceInitial: item.unitPriceInitial,
					price: item.price,
					packaging: item.packaging
				})),
				payments: sale.payments.map(payment => ({
					method: payment.method,
					amount: payment.amount,
					...((payment.checkout === undefined) ? {} : {checkout: payment.checkout})
				}))
			},
			customerName: customerName,
			readerNames: readerNames,
			state: 'queued',
			attempts: 0,
			retryAt: 0,
			disconnected: false,
			saleId: null,
			refusedKept: false,
			ticketAt: null,
			ticketSeal: null,
			ticketSent: false,
			ticketRefused: false,
			ticketEmail: null,
			customerEmail: customerEmail,
			replaces: []
		};

	}

	/**
	 * Le corps que doSend reçoit pour `sale`, avec le nombre de ventes qui la suivent dans la file, et l'acte de son
	 * ticket quand il est sorti, sauf derrière un remplacement qui n'est pas parti : il partira seul après lui.
	 * `pending` et `ticketSeal` restent hors de `sale.sale`, qui part tel qu'il a été scellé.
	 */
	static getBody(sale, pending) {
		return {...sale.sale, pending: pending, ...((this.isTicketPrinted(sale) && this.isReplacePending(sale) === false) ? {ticketSeal: sale.ticketSeal} : {})};
	}

	/**
	 * Vrai quand l'original du ticket est sorti de cet appareil. Une ligne écrite avant le lot L5b ne porte aucun des
	 * champs du ticket et se lit ici comme non imprimée : c'est la seule lecture de `ticketAt`.
	 */
	static isTicketPrinted(sale) {
		return (typeof sale.ticketAt === 'number');
	}

	/** Vrai quand le ticket de `sale` a été demandé par e-mail, envoyé, refusé ou en attente. */
	static isTicketEmailRequested(sale) {
		return (typeof sale.ticketEmail === 'object' && sale.ticketEmail !== null);
	}

	/**
	 * Vrai quand un ticket de `sale` est sorti de cet appareil, imprimé, ou demandé par e-mail sans avoir été refusé :
	 * ses modes de règlement ne se remplacent plus. Une demande refusée n'a rien fait sortir, et la vente redevient ce qu'elle était.
	 */
	static isTicketIssued(sale) {
		return (
			this.isTicketPrinted(sale) ||
			(this.isTicketEmailRequested(sale) && sale.ticketEmail.refusedAt === null)
		);
	}

	/**
	 * Vrai quand l'original du ticket de `sale` est déjà sorti, imprimé sur cet appareil ou parti par e-mail : un
	 * ticket imprimé ensuite est un duplicata. Une demande en attente n'a encore rien fait sortir, et l'impression
	 * pose alors l'original et son acte, qui ferme la vente sur le serveur même si l'e-mail est refusé ensuite.
	 */
	static isTicketDuplicate(sale) {
		return (
			this.isTicketPrinted(sale) ||
			(this.isTicketEmailRequested(sale) && sale.ticketEmail.sentAt !== null)
		);
	}

	/** Vrai pour une vente que le vendeur a annulée sur le poste de caisse : elle se scelle, mais n'encaisse rien. */
	static isCanceled(sale) {
		return (sale.sale.canceled === true);
	}

	/** Vrai pour l'avoir par lequel un poste de caisse annule une vente du marché, la sienne ou celle d'un autre poste. */
	static isCorrection(sale) {
		return (sale.sale.corrects !== undefined);
	}

	/**
	 * La vente scellée depuis le brouillon commencé à `createdAt`, ou null. Un avoir n'en vient jamais, et il porte l'heure
	 * de la vente neuve écrite avec lui.
	 */
	static findFromDraft(sales, createdAt) {
		return sales.find(sale => this.isCorrection(sale) === false && this.getCreatedAt(sale) === createdAt) ?? null;
	}

	/**
	 * L'avoir de la vente scellée sous `seal` parmi `sales`, quel que soit son sort, ou null. Le sceau la désigne seul :
	 * l'avoir d'une vente d'un autre poste porte le numéro qu'elle a dans la file de ce poste, qu'une vente de celui-ci
	 * peut avoir aussi.
	 */
	static findCorrection(sales, seal) {
		return sales.find(sale => this.isCorrection(sale) && sale.sale.corrects.seal === seal) ?? null;
	}

	/**
	 * Vrai quand la vente scellée sous `seal` se montre annulée : son avoir est parti ou attend de partir. Refusé ou mis
	 * de côté, il n'annule rien, et le gérant lit la vente telle qu'elle est.
	 */
	static isCorrected(sales, seal) {

		const correction = this.findCorrection(sales, seal);

		return (correction !== null && ['queued', 'sending', 'sent'].includes(correction.state));

	}

	/**
	 * Vrai pour une vente que son avoir annule (isCorrected()) et pour cet avoir quand il est parti ou attend de partir :
	 * la liste les barre ensemble. Refusé ou mis de côté, l'avoir n'annule rien et aucun des deux ne se barre.
	 */
	static isCorrectPair(sales, sale) {

		if(this.isCorrection(sale)) {
			return ['queued', 'sending', 'sent'].includes(sale.state);
		}

		return this.isCorrected(sales, sale.sale.marketSeal);

	}

	/**
	 * Vrai quand l'état de `sale` sur l'appareil laisse corriger la vente : elle attend de partir ou est reçue, sans
	 * remplacement en attente, n'est ni annulée ni un avoir, et aucun avoir de cet appareil ne la vise déjà, même
	 * refusé : un second geste ne ferait qu'un second refus. Son ticket sorti ne l'empêche pas, l'avoir ne touchant pas
	 * à la vente qu'il annule : un ticket qui n'est pas encore parti est alors refusé par le serveur, qui ne ferme pas une
	 * vente annulée, comme l'envoi par e-mail qui attend encore.
	 */
	static acceptCorrect(sale, sales) {

		return (
			this.isReplaceable(sale) &&
			this.isCorrection(sale) === false &&
			this.isReplacePending(sale) === false &&
			this.findCorrection(sales, sale.sale.marketSeal) === null
		);

	}

	/**
	 * Une vente refusée n'a pas de ticket : le vendeur la ressaisit dans une nouvelle vente, qui aura le sien. Toutes
	 * les autres l'ont, en file comme reçue ou mise de côté.
	 */
	static acceptTicket(sale) {
		return ['queued', 'sending', 'sent', 'setAside'].includes(sale.state);
	}

	/**
	 * L'impression du ticket de `sale` à l'heure `now`, sous l'acte `seal` : `{sale, duplicate}`. La première pose
	 * l'émission et rend l'original, toute suivante rend un duplicata sur la ligne inchangée. `sent` dit que le
	 * serveur a déjà pris l'émission, quand l'impression est passée par lui. Après un ticket parti par e-mail,
	 * l'impression est un duplicata, sans acte : l'envoi a déjà fermé la vente sur le serveur (isTicketDuplicate()).
	 */
	static printTicket(sale, now, seal, sent = false) {

		if(this.isTicketPrinted(sale)) {
			return {sale: sent ? {...sale, ticketSent: true} : sale, duplicate: true};
		}

		if(this.isTicketDuplicate(sale)) {
			return {sale: sale, duplicate: true};
		}

		return {
			sale: {...sale, ticketAt: now, ticketSeal: seal, ticketSent: (sent || sale.ticketSent === true)},
			duplicate: false
		};

	}

	/**
	 * Vrai quand l'acte du ticket attend son envoi seul, après la vente : une vente en file l'emporte avec elle, et
	 * une vente refusée garde le sien pour sa mise de côté. Une ligne écrite avant le lot R7 ne porte pas
	 * `ticketRefused`, et son acte attend.
	 */
	static isTicketWaiting(sale) {

		return (
			this.isTicketPrinted(sale) &&
			sale.ticketSent !== true &&
			sale.ticketRefused !== true &&
			['sent', 'setAside'].includes(sale.state)
		);

	}

	/** Le premier acte qui attend son envoi seul, par numéro, une fois partis les remplacements de sa vente, ou null. */
	static getNextTicket(sales) {

		return sales
			.filter(sale => this.isTicketWaiting(sale) && this.isReplacePending(sale) === false)
			.reduce((first, sale) => (first === null || sale.sequence < first.sequence) ? sale : first, null);

	}

	/**
	 * Vrai quand le ticket de `sale` peut se demander par e-mail : la vente a un ticket, n'est ni annulée ni un avoir,
	 * va entrer dans le marché ou y est, et aucune demande n'attend déjà. Une demande envoyée ou refusée se refait,
	 * vers la même adresse ou une autre.
	 */
	static acceptTicketEmail(sale) {

		return (
			this.acceptTicket(sale) &&
			sale.state !== 'setAside' &&
			this.isCanceled(sale) === false &&
			this.isCorrection(sale) === false &&
			(this.isTicketEmailRequested(sale) === false || sale.ticketEmail.sentAt !== null || sale.ticketEmail.refusedAt !== null)
		);

	}

	/**
	 * La demande du ticket de `sale` par e-mail à l'instant `now` (millisecondes), vers l'adresse `email`, ou vers celle
	 * de la fiche du client de la vente quand `email` est null.
	 */
	static requestTicketEmail(sale, email, now) {

		return {
			...sale,
			ticketEmail: {
				email: email,
				customer: (email === null),
				requestedAt: now,
				sentAt: null,
				refusedAt: null,
				refused: null
			}
		};

	}

	/**
	 * Vrai quand la demande d'e-mail de `sale` attend son envoi : la vente est reçue, et le serveur n'a ni envoyé ni
	 * refusé le ticket.
	 */
	static isTicketEmailWaiting(sale) {

		return (
			this.isTicketEmailRequested(sale) &&
			sale.ticketEmail.sentAt === null &&
			sale.ticketEmail.refusedAt === null &&
			sale.state === 'sent'
		);

	}

	/**
	 * La première demande d'e-mail qui attend son envoi, par numéro, une fois partis les actes de sa vente, ticket
	 * imprimé et remplacements, ou null.
	 */
	static getNextTicketEmail(sales) {

		return sales
			.filter(sale => this.isTicketEmailWaiting(sale) && this.isTicketWaiting(sale) === false && this.isReplacePending(sale) === false)
			.reduce((first, sale) => (first === null || sale.sequence < first.sequence) ? sale : first, null);

	}

	/**
	 * La vente après le verdict de doTicketEmail à l'instant `now` : `taken` efface l'adresse et note l'envoi,
	 * `refused` note le refus et garde l'adresse que le vendeur corrige (`reason` vaut `email`), et tout le reste
	 * laisse la demande attendre.
	 */
	static settleTicketEmailVerdict(sale, verdict, reason, now) {

		switch(verdict) {

			case 'taken' :
				return {...sale, ticketEmail: {...sale.ticketEmail, email: null, sentAt: now}};

			// Seule une adresse refusée se corrige : sur tout autre refus, elle ne sert plus et quitte l'appareil
			case 'refused' :
				return (reason === 'email') ?
					{...sale, ticketEmail: {...sale.ticketEmail, refusedAt: now, refused: 'email'}} :
					{...sale, ticketEmail: {...sale.ticketEmail, email: null, refusedAt: now, refused: 'sale'}};

		}

		return sale;

	}

	/** La vente mise de côté `sale`, dont la demande d'e-mail qui n'est pas partie ne partira plus, et perd son adresse. */
	static setAsideTicketEmail(sale) {

		if(this.isTicketEmailRequested(sale) === false || sale.ticketEmail.sentAt !== null) {
			return sale;
		}

		return {...sale, ticketEmail: {...sale.ticketEmail, email: null}};

	}

	/**
	 * Les remplacements de mode de règlement de `sale`, dans l'ordre des gestes. Une ligne écrite avant le lot R19
	 * n'en porte pas.
	 */
	static getReplaces(sale) {
		return sale.replaces ?? [];
	}

	/**
	 * Les règlements de `sale` tels que ses remplacements les laissent : chacun garde son montant, prend le mode du
	 * dernier remplacement pris qui le touche, et porte sous `traces` tous ceux qui l'ont touché dans l'ordre des gestes
	 * (le mode d'avant, l'heure du geste, son envoi), un refus ne masquant jamais un remplacement pris avant lui. Un
	 * remplacement refusé laisse le mode d'avant et sa trace dit le mode qu'il visait. Quand le serveur a rendu ses
	 * règlements avec le refus (lot R19c), ils prennent la place de ceux de l'appareil, avec les traces que le serveur
	 * garde, d'un autre poste de caisse comme de celui-ci, et le refus sous le règlement qu'il visait. Le corps scellé
	 * reste tel quel, c'est lui qui part et que la mise de côté renvoie.
	 */
	static getPayments(sale) {

		const withTrace = (payment, trace) => ({...payment, traces: [...(payment.traces ?? []), trace]});

		return this.getReplaces(sale)
			.reduce((payments, replace) => {

				// Pris, le règlement quitte le nom que le serveur lui avait rendu, qui était celui du mode remplacé
				if(replace.refused === false) {
					return payments.map(payment => (payment.method === replace.from) ?
						(({methodName, ...replaced}) => ({...withTrace(replaced, {from: replace.from, replacedAt: replace.replacedAt, sent: replace.sent, refused: false}), method: replace.to}))(payment) :
						payment);
				}

				const refused = {to: replace.to, replacedAt: replace.replacedAt, refused: true};

				if(replace.server === undefined) {
					return payments.map(payment => (payment.method === replace.from) ? withTrace(payment, refused) : payment);
				}

				// La carte passée au TPE reste à son règlement, que le serveur ne décrit pas dans la forme de l'appareil
				const getCheckout = payment => payments.find(local => local.method === payment.method && local.amount === payment.amount)?.checkout;

				// Le serveur ne connait pas les refus : chacun reste au règlement du même mode, et ceux du règlement visé, ou
				// d'un mode que le serveur ne porte plus, vont au règlement qu'il désigne, ou au premier quand plusieurs gestes
				// d'autres postes l'ont perdu. Ils se rangent à leur heure parmi ses remplacements, et le refus qui fait
				// relire la vente vient en dernier
				const target = Math.max(replace.server.findIndex(payment => payment.target), 0);

				const getHolder = local => {
					const same = replace.server.findIndex(payment => payment.method === local.method);
					return (local.method === replace.from || same === -1) ? target : same;
				};

				return replace.server.map((payment, index) => ({
					method: payment.method,
					methodName: payment.methodName,
					amount: payment.amount,
					...(getCheckout(payment) === undefined ? {} : {checkout: getCheckout(payment)}),
					...(payment.external ? {external: true} : {}),
					traces: [
						...[
							...payment.replaces.map(trace => ({fromName: trace.fromName, replacedAt: trace.replacedAt, sent: true, refused: false})),
							...payments
								.filter(local => getHolder(local) === index)
								.flatMap(local => (local.traces ?? []).filter(trace => trace.refused))
						].sort((first, second) => first.replacedAt.localeCompare(second.replacedAt)),
						...((index === target) ? [refused] : [])
					]
				}));

			}, sale.sale.payments);

	}

	/**
	 * Vrai pour une vente payée dont un règlement change de mode jusqu'à son ticket (lot R19, arbitrage Y) : en file
	 * ou reçue, et pas annulée. Refusée ou mise de côté, elle n'est dans aucun marché où le serveur la retrouverait.
	 */
	static isReplaceable(sale) {
		return (['queued', 'sending', 'sent'].includes(sale.state) && this.isCanceled(sale) === false);
	}

	/** Vrai quand un règlement de `sale` change encore de mode sur l'appareil : le ticket ferme la vente. */
	static acceptReplace(sale) {
		return (this.isReplaceable(sale) && this.isTicketIssued(sale) === false);
	}

	/**
	 * Vrai quand le règlement en mode `from` de `sale` peut passer en mode `to` : la vente l'accepte, le règlement est
	 * là sans être passé au TPE, et aucun autre n'est déjà en mode `to`, comme le serveur le refuserait.
	 */
	static acceptReplacePayment(sale, from, to) {

		const payments = this.getPayments(sale);

		return (
			this.acceptReplace(sale) &&
			from !== to &&
			// Ni une carte passée au TPE, ni un règlement que le prestataire identifie (`external`)
			payments.some(payment => payment.method === from && payment.checkout === undefined && payment.external !== true) &&
			payments.some(payment => payment.method === to) === false
		);

	}

	/**
	 * Le remplacement du mode `from` par `to` sur `sale`, à l'heure `replacedAt` de l'appareil (`Y-m-d H:i:s`), sous
	 * l'acte `seal`, à la suite des précédents. Déjà pris par le serveur (`sent`), il n'attend rien dans la file.
	 */
	static replacePayment(sale, from, to, replacedAt, seal, sent = false) {
		return {...sale, replaces: [...this.getReplaces(sale), {from: from, to: to, replacedAt: replacedAt, seal: seal, sent: sent, refused: false}]};
	}

	/** Le premier remplacement de `sale` que le serveur n'a ni pris ni refusé, ou null. */
	static getReplacePending(sale) {
		return this.getReplaces(sale).find(replace => replace.sent === false && replace.refused === false) ?? null;
	}

	static isReplacePending(sale) {
		return (this.getReplacePending(sale) !== null);
	}

	/**
	 * Vrai quand un remplacement attend son envoi seul : il part une fois la vente reçue, le serveur la retrouvant
	 * alors sous son numéro.
	 */
	static isReplaceWaiting(sale) {
		return (sale.state === 'sent' && this.isReplacePending(sale));
	}

	/** La première vente dont un remplacement attend son envoi seul, par numéro, ou null. */
	static getNextReplace(sales) {

		return sales
			.filter(sale => this.isReplaceWaiting(sale))
			.reduce((first, sale) => (first === null || sale.sequence < first.sequence) ? sale : first, null);

	}

	/**
	 * Le verdict de doReplacePayment d'après l'issue `outcome` de son envoi (SellingMarketDeviceSend.sendReplace()) :
	 * celui de la réponse quand elle est lisible, `refused` sur un 4xx, le serveur ayant jugé l'acte sans lui répondre
	 * en json, et `keep` sinon, rien n'ayant été jugé.
	 */
	static getReplaceVerdict(outcome) {

		if(outcome.verdict !== undefined) {
			return outcome.verdict;
		}

		return ('status' in outcome && this.getFailure(outcome.status) === 'refused') ? 'refused' : 'keep';

	}

	/**
	 * La vente après le verdict de doReplacePayment sur son premier remplacement en attente, comme
	 * settleTicketVerdict() : `taken` le note pris, `refused` le note refusé, et tout le reste le laisse attendre. Le
	 * refus garde sous `server` les règlements `payments` que le serveur a rendus avec lui (lot R19c), s'il en a rendu.
	 */
	static settleReplaceVerdict(sale, verdict, payments = null) {

		const pending = this.getReplacePending(sale);

		if(pending === null || ['taken', 'refused'].includes(verdict) === false) {
			return sale;
		}

		const settle = replace => (verdict === 'refused' && payments !== null) ?
			{...replace, sent: false, refused: true, server: payments} :
			{...replace, sent: (verdict === 'taken'), refused: (verdict === 'refused')};

		return {
			...sale,
			replaces: this.getReplaces(sale).map(replace => (replace === pending) ? settle(replace) : replace)
		};

	}

	/**
	 * Vrai quand un acte de la vente reçue attend son envoi seul, celui de son ticket, un remplacement ou une demande
	 * d'e-mail : perdu, il laisserait le serveur sur ce que le client n'a pas en main, ou le client sans son ticket. La
	 * ligne reste sur l'appareil tant qu'il attend.
	 */
	static isActWaiting(sale) {
		return (this.isTicketWaiting(sale) || this.isReplaceWaiting(sale) || this.isTicketEmailWaiting(sale));
	}

	/** `ticketSent` après une réponse du serveur : il passe à vrai quand le serveur a pris l'acte, et n'en revient jamais. */
	static settleTicket(sale, outcome) {
		return {...sale, ticketSent: (sale.ticketSent === true || outcome.ticket === true)};
	}

	/**
	 * La vente après le verdict de doTicket sur son acte posté seul : `taken` le note pris, `refused` le note refusé,
	 * et tout le reste, verdict absent compris, le laisse attendre. Seule la chaîne exacte `refused` fait oublier
	 * l'acte, puisque rien ne le renverra plus.
	 */
	static settleTicketVerdict(sale, verdict) {

		switch(verdict) {

			case 'taken' :
				return {...sale, ticketSent: true};

			case 'refused' :
				return {...sale, ticketRefused: true};

		}

		return sale;

	}

	/**
	 * La ligne d'une vente que le serveur a reçue, gardée sur l'appareil pour l'acte de son ticket et son duplicata,
	 * sans le nom du client ni celui du TPE : ils ne servent qu'à l'écran, et le serveur ne les reçoit jamais. Le corps
	 * scellé reste, le duplicata s'imprimant depuis lui.
	 */
	static reduceSent(sale) {

		// Une ligne écrite avant le lot R16b porte le nom de son unique TPE sous `readerName`, et doit le perdre de même
		const {readerName, ...reduced} = sale;

		return {...reduced, customerName: null, readerNames: null};

	}

	/**
	 * La vente après l'issue de son envoi. `outcome` vaut `{verdict, sale, disconnected}` pour une réponse lisible,
	 * `sale` étant l'id de la vente reçue, `{status}` pour une requête rejetée, `{timeout: true}` pour un délai passé.
	 *
	 * Seul le verdict `show` refuse une vente. Une requête rejetée vient de la coupure, du serveur, ou de la garde de
	 * la route (drapeau retiré, droit perdu, marché introuvable) : rien de cela ne tient à la vente, qui se renvoie,
	 * alors qu'une vente refusée ne s'efface jamais (arbitrage du chef, condition S3 de la sécurité).
	 */
	static settle(sale, outcome, now) {

		switch(outcome.verdict) {

			case 'received' :
				return {...this.settleTicket(sale, outcome), state: 'sent', disconnected: false, saleId: outcome.sale};

			case 'setAside' :
				return {...this.setAsideTicketEmail(this.settleTicket(sale, outcome)), state: 'setAside', disconnected: false};

			// La demande d'e-mail garde son adresse : la vente refusée peut encore être reçue par sa mise de côté
			// (settleSetAside()), et la demande partira alors
			case 'show' :
				return {...sale, state: 'refused', disconnected: false};

		}

		const attempts = sale.attempts + 1;

		// Une vente que le serveur garde parce que le prestataire du TPE ne rend pas encore sa carte le dit au vendeur, et non une
		// absence de réseau. La marque ne se lit que sur une vente qui attend (getChargeWaiting()) : une vente reçue,
		// mise de côté ou refusée peut la garder sans effet
		return {
			...sale,
			state: 'queued',
			attempts: attempts,
			retryAt: now + this.getBackoff(attempts),
			disconnected: (outcome.disconnected === true),
			chargeWaiting: (outcome.chargeWaiting === true)
		};

	}

	/**
	 * La vente refusée après la réponse à sa mise de côté par le vendeur (doSetAsideRefused), qui rend les verdicts de
	 * l'envoi : `outcome` vaut `{verdict, sale}` pour une réponse lisible, `{status}` sinon. Mise de côté, elle passe
	 * `setAside` comme à l'envoi ; déjà reçue sous ce numéro, elle passe `sent` sous l'id rendu ; refusée encore
	 * (`show`), elle reste `refused` et le garde (`refusedKept`). Tout le reste vaut une absence de réponse : la vente
	 * reste telle quelle, et le vendeur recommence son geste.
	 */
	static settleSetAside(sale, outcome) {

		switch(outcome.verdict) {

			case 'received' :
				return {...this.settleTicket(sale, outcome), state: 'sent', saleId: outcome.sale};

			case 'setAside' :
				return {...this.setAsideTicketEmail(this.settleTicket(sale, outcome)), state: 'setAside'};

			case 'show' :
				return {...sale, refusedKept: true};

		}

		return sale;

	}

	/**
	 * Ce qui empêche de rendre le poste depuis l'appareil : `blocked` tant qu'une vente refusée peut encore être mise
	 * de côté, `kept` quand toutes celles qui restent ont été refusées aussi à la mise de côté, et null sans vente
	 * refusée. Les deux ne disent pas le même geste : le vendeur met de côté dans le premier cas, un administrateur
	 * ferme le poste dans le second.
	 */
	static getBlocked(sales) {

		const refused = sales.filter(sale => sale.state === 'refused');

		if(refused.length === 0) {
			return null;
		}

		return refused.every(sale => sale.refusedKept === true) ? 'kept' : 'blocked';

	}

	/**
	 * Vrai quand seules des ventes refusées aussi à la mise de côté retiennent le poste : aucune n'attend son envoi, et
	 * aucune ne peut plus être mise de côté. Le rendu depuis l'appareil ne passera alors jamais.
	 */
	static isKeptOnly(sales) {
		return (this.getBlocked(sales) === 'kept' && sales.some(sale => this.isWaiting(sale)) === false);
	}

	/** L'attente avant le renvoi d'une vente gardée `attempts` fois, doublée à chaque fois, bornée. */
	static getBackoff(attempts) {
		return Math.min(this.BACKOFF_LAST, this.BACKOFF_FIRST * (2 ** (attempts - 1)));
	}

	static isWaiting(sale) {
		return (sale.state === 'queued' || sale.state === 'sending');
	}

	/**
	 * La vente de `sales` que le serveur garde parce que le prestataire ne rend pas encore sa carte (`chargeWaiting` de
	 * doSend), ou null. La file part par la tête, donc il n'y en a qu'une, et celles qui la suivent l'attendent.
	 */
	static getChargeWaiting(sales) {
		return sales.find(sale => this.isWaiting(sale) && sale.chargeWaiting === true) ?? null;
	}

	/**
	 * La forme scellée de la vente `sale` de la file, telle que doSend l'a reçue et qu'une mise de côté la garde
	 * (MarketDeviceLib::buildContent()) : le marché est celui de la ligne, le reste celui du corps envoyé.
	 */
	static getSealedContent(sale) {

		return {
			market: sale.market,
			key: sale.sale.key,
			sequence: sale.sale.marketSequence,
			chainHash: sale.sale.marketChainHash,
			soldAt: sale.sale.soldAt,
			discountPercent: sale.sale.discountPercent,
			discountValue: sale.sale.discountValue,
			round: sale.sale.round,
			customer: sale.sale.customer,
			canceled: sale.sale.canceled,
			corrects: sale.sale.corrects,
			creditNote: sale.sale.creditNote,
			items: sale.sale.items,
			payments: sale.sale.payments
		};

	}

	/**
	 * Vrai pour une vente mise de côté que le gérant a reprise : le serveur l'a fait entrer dans le marché sous l'id
	 * `resumedSaleId`, que la lecture du poste écrit sur l'appareil (SellingMarketDeviceStore.markResumed()).
	 */
	static isResumed(sale) {
		return (sale.state === 'setAside' && Number.isInteger(sale.resumedSaleId));
	}

	/**
	 * Vrai pour l'avoir `sale` que le serveur a refusé, ou mis de côté sans que le gérant l'ait repris : la vente qui le
	 * suit n'encaisse pas le client, le serveur la mettrait de côté à son tour (MarketLib::hasMarketDeviceCreditNote()).
	 */
	static isCreditNoteRefused(sale) {
		return (sale !== null && (sale.state === 'refused' || (sale.state === 'setAside' && this.isResumed(sale) === false)));
	}

	/**
	 * Vrai pour la vente en cours `draft` qui suit un avoir de ce service, celui de l'entrée `entry`, que les ventes
	 * `sales` de l'appareil disent refusé (isCreditNoteRefused()). Un avoir d'un service précédent ne se juge plus ici.
	 */
	static isCorrectionRefused(draft, entry, sales) {

		// Seule une vente recréée par une correction porte creditNote
		const creditNote = draft.creditNote ?? null;

		if(entry === null || creditNote === null || creditNote.key !== entry.key) {
			return false;
		}

		return this.isCreditNoteRefused(sales.find(sale => sale.sequence === creditNote.sequence) ?? null);

	}

	/**
	 * Les ventes du poste entrées dans le marché, sur `sequence` numéros tirés : chaque numéro est une vente de la
	 * file, et une vente reçue s'efface dès que l'écran gardé la porte. Elles se comptent donc par les numéros qui ne
	 * sont ni en attente, ni refusés, ni mis de côté sans reprise, comme le serveur les compte parmi ses ventes.
	 */
	static countReceived(sequence, sales) {
		return sequence - sales.filter(sale => this.isWaiting(sale) || sale.state === 'refused' || (sale.state === 'setAside' && this.isResumed(sale) === false)).length;
	}

	static blocksLogout(sale) {
		return this.isWaiting(sale);
	}

	static blocksReturn(sale) {
		return (this.isWaiting(sale) || sale.state === 'refused');
	}

	/**
	 * Un poste ne s'efface de l'appareil qu'entier, et seulement quand rien ne le retient : une vente qui attend son
	 * envoi, une vente refusée ou l'acte d'un ticket ou d'un remplacement qui n'est pas parti, et à la déconnexion
	 * (`keepDrafts`) une vente en cours qui engage un montant (SellingMarketDeviceDraft.isUnfinished()), comme pour le
	 * rendu du poste. Un poste
	 * terminé, lui, perd ses ventes en cours, qu'il ne peut plus sceller. Le service worker charge cette classe sans
	 * SellingMarketDeviceDraft : il n'efface rien, et n'atteint donc jamais cette méthode.
	 */
	static blocksErase(sales, drafts, keepDrafts) {
		return (sales.some(sale => this.blocksReturn(sale) || this.isActWaiting(sale)) || (keepDrafts && drafts.some(draft => SellingMarketDeviceDraft.isUnfinished(draft))));
	}

	/**
	 * Les ventes `sending` remises en `queued`. Seul l'onglet qui tient le verrou d'envoi envoie : celle qu'il trouve
	 * en `sending` en prenant le verrou vient d'un onglet fermé pendant son envoi.
	 */
	static recover(sales) {
		return sales.map(sale => (sale.state === 'sending') ? {...sale, state: 'queued'} : sale);
	}

	/**
	 * Ce que la file envoie maintenant, dans l'ordre strict des numéros : `{sale}`, `{wait}` (millisecondes) quand la
	 * tête attend, `{suspended: true}` quand la session de la tête est à rétablir, ou null quand rien n'attend. La
	 * suivante ne passe jamais devant la tête : envoyée avant elle, elle lèverait SEQUENCE_GAP chez le gérant.
	 * `force` ignore l'attente de la tête, pour le rendu qui vide la file.
	 */
	static getNext(sales, now, force = false) {

		const head = sales
			.filter(sale => this.isWaiting(sale))
			.reduce((first, sale) => (first === null || sale.sequence < first.sequence) ? sale : first, null);

		if(head === null) {
			return null;
		}

		if(head.disconnected) {
			return {suspended: true};
		}

		if(force === false && head.retryAt > now) {
			return {wait: head.retryAt - now};
		}

		return {sale: head};

	}

	/** Le nombre de ventes de la file qui suivent la vente `sequence`, tel que le serveur l'attend à l'envoi. */
	static getPending(sales, sequence) {
		return sales.filter(sale => this.isWaiting(sale) && sale.sequence > sequence).length;
	}

	static countWaiting(sales) {
		return sales.filter(sale => this.isWaiting(sale)).length;
	}

	/**
	 * L'état que montre la marque pour l'entrée du poste et les ventes de son service : `load`, `returning`,
	 * `returnLogin`, `login`, `disconnected`, `deniedQueued`, `denied`, `refused`, `returnRefused`, `sending`, `terminal`, `queued`, `offline` ou
	 * `open`, dans cet ordre de priorité. En ligne, une file que retient une vente qui attend le prestataire du TPE
	 * (getChargeWaiting()) se dit `terminal` et non `queued`, qui se dit hors ligne : le réseau répond, c'est le
	 * prestataire qui ne rend pas la carte.
	 * Le rendu refusé passe avant la file : la marque est le seul endroit qui le garde. Un poste terminé ne montre plus
	 * que sa file, puis `load` : il ne vend plus, et sa vente refusée n'empêche plus rien. Hors ligne, la fermeture demandée
	 * devient `closing`, et une vente en cours d'envoi attend comme les autres. Laissée en attente par une session
	 * perdue, elle devient `returnLogin`, qui mène à la reconnexion comme `login`. Un poste sans vente qui attend se
	 * dit hors ligne dès que le réseau manque : le vendeur qui saisit une vente sait alors qu'elle partira plus tard
	 * (glaçons du 23/10, lot R5). `disconnected` dit la session perdue sans qu'aucune vente l'ait appris en partant :
	 * en ligne, le poste ouvert sans vente qui attend mène alors à la reconnexion, sans compte (lot R13b). `denied` dit
	 * le rôle de vente retiré : en ligne, le poste ouvert le montre, `deniedQueued` avec ses ventes qui attendent, et non
	 * `queued`, qui se dit hors ligne alors que le serveur répond. La session perdue passe avant, le rôle ne se lisant
	 * que sous une session.
	 */
	static getMark(entry, sales, network = 'online', disconnected = false, denied = false) {

		if(entry === null || entry.state === 'taking') {
			return 'load';
		}

		if(entry.state === 'returning') {

			if(network === 'offline') {
				return 'closing';
			}

			return (entry.disconnected === true) ? 'returnLogin' : 'returning';

		}

		const waiting = sales.filter(sale => this.isWaiting(sale));
		const queued = (network === 'online' && this.getChargeWaiting(waiting) !== null) ? 'terminal' : 'queued';

		if(waiting.some(sale => sale.disconnected)) {
			return 'login';
		}

		if(
			disconnected &&
			network === 'online' &&
			entry.state === 'open' &&
			waiting.length === 0
		) {
			return 'disconnected';
		}

		if(
			denied &&
			network === 'online' &&
			entry.state === 'open'
		) {
			return (waiting.length > 0) ? 'deniedQueued' : 'denied';
		}

		if(entry.state === 'ended') {
			return (waiting.length > 0) ? queued : 'load';
		}

		if(sales.some(sale => sale.state === 'refused')) {
			return 'refused';
		}

		if(entry.returnRefused === true) {
			return 'returnRefused';
		}

		if(
			network === 'online' &&
			waiting.some(sale => sale.state === 'sending')
		) {
			return 'sending';
		}

		if(waiting.length > 0) {
			return queued;
		}

		if(network === 'offline') {
			return 'offline';
		}

		return 'open';

	}

	/**
	 * Un message du canal entre onglets ne vaut que s'il nomme exactement le poste de la page, par trois entiers.
	 * L'onglet qui l'accepte relit sa propre base, et ne lit du message que ce qu'il en vérifie lui-même
	 * (SellingMarketDeviceShare.onWatched()).
	 */
	static isMessage(data, context) {

		return (
			context !== null &&
			data !== null &&
			typeof data === 'object' &&
			Number.isInteger(data.structure) &&
			Number.isInteger(data.market) &&
			Number.isInteger(data.user) &&
			data.structure === context.structure &&
			data.market === context.market &&
			data.user === context.user
		);

	}

	/**
	 * L'heure où la vente de la file `sale` a été commencée, qui la nomme comme la vente en cours dont elle vient, alors
	 * que `soldAt` est l'heure de son paiement. Une ligne mise en file avant le lot R5 ne la porte pas : elle se nomme
	 * par son paiement, comme alors.
	 */
	static getCreatedAt(sale) {
		return sale.sale.createdAt ?? sale.sale.soldAt;
	}

	/** L'heure de vente que le serveur lit, `Y-m-d H:i:s` à l'heure locale de l'appareil. */
	static getSoldAt(date) {

		const pad = value => String(value).padStart(2, '0');

		return date.getFullYear() +'-'+ pad(date.getMonth() + 1) +'-'+ pad(date.getDate()) +' '+ pad(date.getHours()) +':'+ pad(date.getMinutes()) +':'+ pad(date.getSeconds());

	}

}
