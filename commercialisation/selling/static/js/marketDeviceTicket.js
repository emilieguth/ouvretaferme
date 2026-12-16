/**
 * Le ticket d'une vente payée sur l'appareil (chantier caisse, lot L5b), imprimé sans réseau : le premier est
 * l'original, tout suivant porte « Duplicata », et l'émission part au serveur par un acte scellé, avec la vente
 * quand elle est encore en file, seule après elle sinon (SellingMarketDeviceQueue, SellingMarketDeviceSend).
 *
 * Le ticket se remplit dans le gabarit que la page de la caisse rend une fois (`data-market-device-template="ticket"`),
 * où l'en-tête de la structure, la largeur du rouleau et les libellés sont déjà écrits : ce fichier ne pose que des
 * valeurs, en `textContent`, et ne fabrique aucun markup. Les montants viennent de SellingMarketCalculation, comme ceux
 * de l'écran de la vente : rien n'y est recalculé ici. getValues() et getPath() ne touchent pas au DOM, et le test
 * MarketDeviceTicketScreen les joue sous node.
 */
class SellingMarketDeviceTicket {

	/**
	 * Le chemin de l'impression de la vente `sale` : `online` passe par le serveur, qui ferme la vente et décide
	 * original ou duplicata, `local` imprime sur l'appareil. Seule une vente reçue a un id que le serveur connaît. Une
	 * vente dont l'original est déjà sorti de cet appareil reste locale même réseau revenu : le serveur, qui n'a pas
	 * encore reçu l'acte, la trouverait ouverte et rendrait un second original. De même après un ticket demandé par
	 * e-mail, que le serveur n'a peut-être pas encore envoyé.
	 */
	static getPath(sale, network) {

		if(
			sale.state === 'sent' &&
			network === 'online' &&
			SellingMarketDeviceQueue.isTicketIssued(sale) === false
		) {
			return 'online';
		}

		return 'local';

	}

	/**
	 * Les valeurs du ticket de la vente `sale` sur le poste `poste` (id du service sur le serveur), en entiers comme
	 * la vente les scelle : quantités et prix unitaires en dix-millièmes, montants en centimes. Les lignes, la TVA par
	 * taux et les totaux sont ceux que SellingMarketCalculation rend pour le contenu scellé, remise et arrondi compris.
	 */
	static getValues(sale, screen, poste) {

		const calculated = SellingMarketCalculation.calculate(SellingMarketDeviceDraft.getContent(sale.sale, screen));

		return {
			poste: poste,
			sequence: sale.sequence,
			soldAt: sale.sale.soldAt,
			items: calculated.items.map(item => ({
				parent: item.parent,
				number: item.number,
				unitPrice: item.unitPrice,
				price: item.price
			})),
			excludingVat: calculated.priceExcludingVat,
			vat: calculated.vatByRate.map(vatByRate => ({
				rate: vatByRate.vatRate,
				amount: vatByRate.vat
			})),
			includingVat: calculated.priceIncludingVat
		};

	}

	/**
	 * Le ticket rempli, cloné du gabarit `template`. Chaque champ du gabarit reçoit sa valeur, et un champ absent n'est
	 * pas rempli : la page n'écrit pas le hors taxe ni la TVA pour une structure sans TVA. Le nom et l'unité de chaque
	 * article viennent du gabarit, qui les écrit par article du marché, l'appareil ne sachant pas formater une unité.
	 * Les nœuds de données et les gabarits de ligne sont retirés avant l'impression. La mention « Duplicata » reste
	 * telle que le gabarit l'écrit : seule l'émission la décide (setDuplicate()).
	 */
	static fill(template, values) {

		const ticket = template.content.cloneNode(true);

		const articles = new Map(Array.from(ticket.querySelectorAll('[data-market-device-ticket-article]'), node => [parseInt(node.dataset.marketDeviceTicketArticle), node]));
		const itemTemplate = ticket.querySelector('template[data-market-device-ticket-item]');
		const vatTemplate = ticket.querySelector('template[data-market-device-ticket-vat]');

		const texts = {
			poste: () => String(values.poste),
			sequence: () => String(values.sequence),
			soldAt: node => this.getSoldAtText(node.dataset.marketDeviceTicketFormat, values.soldAt),
			excludingVat: () => money(values.excludingVat / 100),
			includingVat: () => money(values.includingVat / 100)
		};

		// La liste se fige avant le remplissage : les lignes clonées portent elles aussi des champs, qui ne sont pas
		// ceux du ticket
		ticket.querySelectorAll('[data-market-device-ticket]').forEach(node => {

			switch(node.dataset.marketDeviceTicket) {

				// La mention se décide à l'émission, écrite après le remplissage (setDuplicate())
				case 'duplicate' :
					break;

				case 'items' :
					node.replaceChildren(...values.items.map(item => this.fillItem(itemTemplate, item, articles.get(item.parent))));
					break;

				case 'vat' :
					// Le taux s'écrit comme sur le ticket du serveur (getTicketContent()), pour qu'un duplicata rendu en ligne
					// reproduise l'original sorti sans réseau
					node.replaceChildren(...values.vat.map(vat => this.fillLine(vatTemplate, {
						rate: String(vat.rate),
						amount: money(vat.amount / 100)
					})));
					break;

				default :
					node.textContent = texts[node.dataset.marketDeviceTicket](node);
					break;

			}

		});

		articles.forEach(node => node.remove());
		itemTemplate.remove();
		vatTemplate.remove();

		return ticket;

	}

	/** La mention « Duplicata » du ticket `ticket`, montrée sur tout ticket qui suit l'original. */
	static setDuplicate(ticket, duplicate) {
		ticket.querySelectorAll('[data-market-device-ticket="duplicate"]').forEach(node => node.hidden = (duplicate === false));
	}

	/** La ligne de l'article `article` vendu par `item`. */
	static fillItem(template, item, article) {

		const number = String(item.number / 10000).replace('.', ',');
		const unit = (article.dataset.unit === '') ? '' : '\u00a0'+ article.dataset.unit;

		return this.fillLine(template, {
			name: article.dataset.name,
			quantity: number + unit +' × '+ money(item.unitPrice / 10000),
			price: money(item.price / 100)
		});

	}

	/** Une ligne clonée du gabarit `template`, dont chaque champ reçoit le texte de `texts`. */
	static fillLine(template, texts) {

		const line = template.content.cloneNode(true);

		line.querySelectorAll('[data-market-device-ticket]').forEach(node => node.textContent = texts[node.dataset.marketDeviceTicket]);

		return line;

	}

	/**
	 * L'heure de la vente `soldAt` (`Y-m-d H:i:s`, heure de l'appareil) écrite dans la forme `format` que la page a
	 * rendue pour sa langue, en `{d}`, `{m}`, `{Y}`, `{H}` et `{i}` : l'appareil ne choisit pas l'ordre d'une date.
	 */
	static getSoldAtText(format, soldAt) {

		return format
			.replace('{d}', soldAt.substring(8, 10))
			.replace('{m}', soldAt.substring(5, 7))
			.replace('{Y}', soldAt.substring(0, 4))
			.replace('{H}', soldAt.substring(11, 13))
			.replace('{i}', soldAt.substring(14, 16));

	}

	/**
	 * « Ticket » sur la vente scellée `sale`, telle que l'écran la montre. Rend `printed` une fois l'impression
	 * lancée, `refused` pour une vente sans ticket, qui n'est plus sur l'appareil ou n'est pas du poste, `sealFailed`
	 * quand l'original ne peut pas se sceller (le poste n'a plus sa CryptoKey), et `failed` quand le serveur refuse le
	 * chemin en ligne, dont la chaîne d'erreur a montré la raison.
	 *
	 * Le chemin se décide sur la ligne que la base tient, et non sur l'objet de l'écran : un autre onglet a pu imprimer
	 * l'original depuis que cet écran a lu la vente, et le chemin en ligne en rendrait un second.
	 */
	static print(context, sale, screen) {

		return Promise.all([
			SellingMarketDeviceStore.read(context),
			SellingMarketDeviceStore.readSale(sale.key, sale.sequence)
		]).then(([entry, saleStored]) => {

			// Une vente annulée n'a pas de ticket : le serveur refuserait l'acte, et le signalerait au gérant
			if(
				saleStored === null ||
				SellingMarketDeviceQueue.acceptTicket(saleStored) === false ||
				SellingMarketDeviceQueue.isCanceled(saleStored)
			) {
				return 'refused';
			}

			if(this.getPath(saleStored, SellingMarketDeviceSend.network) === 'online') {
				return this.printOnline(context, saleStored).then(printed => (printed === null) ? this.printLocal(context, entry, saleStored, screen) : printed);
			}

			return this.printLocal(context, entry, saleStored, screen);

		});

	}

	/**
	 * Le chemin de l'écran en ligne : doCloseTicket ferme la vente reçue et charge le ticket que le serveur rend, puis
	 * l'appareil garde que le ticket est sorti et que le serveur le sait. Rend null sans réponse dans le délai de
	 * l'envoi, pour que l'appelant imprime sur l'appareil.
	 *
	 * La réponse du serveur imprime d'elle-même son ticket (`Market.printTicket`), et l'appareil imprime le sien dès
	 * le délai passé : une réponse tardive n'est donc pas rendue, et un rendu commencé dans le délai l'emporte sur lui,
	 * sans quoi deux originaux sortiraient.
	 */
	static printOnline(context, sale) {

		const query = SellingMarketDeviceSend.query();
		const renderOk = query.renderOk;

		let expired = false;
		let rendered = false;

		query.renderOk = function(json) {

			if(expired) {
				return Promise.resolve(false);
			}

			rendered = true;

			return renderOk.call(this, json);

		};

		const response = query
			.url('/selling/market:doCloseTicket')
			.body({id: sale.saleId})
			.fetch()
			.then(
				() => 'answered',
				() => (SellingMarketDeviceQueue.getFailure(query.status) === 'unanswered') ? null : 'failed'
			);

		const delay = new Promise(resolve => setTimeout(() => {

			if(rendered === false) {
				expired = true;
				resolve(null);
			}

		}, SellingMarketDeviceSend.timeout));

		return Promise.race([response, delay]).then(outcome => {

			SellingMarketDeviceSend.setNetwork(outcome !== null);

			if(outcome === 'answered') {
				return SellingMarketDeviceStore.printTicket(context, sale.key, sale.sequence, Date.now(), null, true).then(() => 'printed');
			}

			return outcome;

		});

	}

	/**
	 * Le chemin de l'appareil : le ticket se remplit, l'acte se scelle sous la CryptoKey du service, l'émission
	 * s'écrit dans la base (qui dit original ou duplicata), le ticket s'imprime, puis l'acte part avec la file. Un
	 * duplicata n'a pas besoin de l'acte, déjà gardé avec l'original : il s'imprime aussi sur un poste terminé, qui n'a
	 * plus sa CryptoKey.
	 *
	 * Le ticket se remplit avant toute écriture : un gabarit incomplet rejette la promesse sans émission, sans quoi le
	 * geste suivant rendrait le duplicata d'un original que personne n'a reçu.
	 */
	static printLocal(context, entry, sale, screen) {

		// Un acte scellé sous une autre clé que celle du service, le serveur le refuse à chaque envoi, et la ligne qui
		// l'attend retiendrait l'effacement du poste
		if(entry === null || sale.key !== entry.key) {
			return Promise.resolve('refused');
		}

		const template = document.qs('template[data-market-device-template="ticket"]');
		const ticket = this.fill(template, this.getValues(sale, screen, entry.id));

		// L'entrée terminée a perdu sa CryptoKey dans l'écriture qui l'a terminée (SellingMarketDeviceStore.setState())
		const cryptoKey = (entry.state === 'ended') ? null : entry.cryptoKey;

		const sealed = (cryptoKey === null) ? Promise.resolve(null) : SellingMarketDeviceSeal.sealTicket(cryptoKey, sale.key, sale.sequence);

		return sealed.then(seal => {

			if(seal === null && SellingMarketDeviceQueue.isTicketDuplicate(sale) === false) {
				return 'sealFailed';
			}

			return SellingMarketDeviceStore.printTicket(context, sale.key, sale.sequence, Date.now(), seal).then(duplicate => {

				if(duplicate === null) {
					return 'refused';
				}

				this.setDuplicate(ticket, duplicate);
				this.printNode(ticket, template.dataset.marketDeviceTicketCss);

				SellingMarketDeviceSend.flush(context, sale.key, {wait: true}).catch(() => null);

				return 'printed';

			});

		}, () => 'sealFailed');

	}

	/**
	 * Le ticket `ticket` imprimé dans une iframe cachée, sous la feuille `css` des tickets, que le service worker sert
	 * depuis son cache sans réseau. Le document de l'iframe se construit nœud par nœud, et l'impression part quand la
	 * feuille est chargée, ou a échoué : un ticket sans sa mise en forme se remet quand même au client.
	 */
	static printNode(ticket, css) {

		const iframe = document.createElement('iframe');

		iframe.style.visibility = 'hidden';
		iframe.style.position = 'absolute';
		iframe.style.width = '0';
		iframe.style.height = '0';
		iframe.style.border = '0';

		iframe.addEventListener('load', () => {

			const frame = iframe.contentDocument;
			const link = frame.createElement('link');

			const print = () => {
				iframe.contentWindow.addEventListener('afterprint', () => iframe.remove());
				iframe.contentWindow.print();
			};

			link.rel = 'stylesheet';
			link.href = css;
			link.addEventListener('load', print, {once: true});
			link.addEventListener('error', print, {once: true});

			frame.head.appendChild(link);
			frame.body.appendChild(frame.importNode(ticket, true));

		}, {once: true});

		iframe.srcdoc = '<!doctype html><meta charset="utf-8">';

		document.body.appendChild(iframe);

	}

}
