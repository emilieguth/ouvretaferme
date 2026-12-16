/**
 * Le sceau des envois d'un poste de caisse (chantier caisse, lot L3c) : les octets que l'appareil signe et leur
 * signature, jumeaux octet pour octet de MarketDeviceLib::getCanonical(), getCanonicalReturn(), getCanonicalTicket(),
 * getCanonicalReplace(), getCanonicalReplaceSale(), chain(), seal(), sealReturn(), sealTicket(), sealReplace() et
 * sealReplaceSale(). Un octet d'écart met toutes les ventes en SEAL_INVALID et tout rendu ou
 * ticket en refus : le test MarketDeviceSeal les compare sous node, ce qui interdit ici le DOM et lime.js. Le module
 * ne demande que crypto.subtle et TextEncoder.
 *
 * Les formes ne portent que des entiers, des booléens, null et des chaînes ASCII : JSON.stringify() y rend les
 * octets de json_encode(…, JSON_UNESCAPED_SLASHES), pourvu que les clés viennent dans le même ordre. Un objet JS
 * garde l'ordre d'insertion de ses clés non numériques, d'où une forme construite clé après clé.
 *
 * Cinq clés s'omettent, comme côté serveur : `customer`, `canceled`, `corrects`, `creditNote`, et `checkout` sur un
 * règlement. JSON.stringify() omet une clé `undefined` mais écrit `"customer":null` : la clé n'est donc posée que pour
 * un client, une annulation, un avoir, une vente qui en remplace une autre ou une carte, jamais pour `undefined` ni
 * `null`, et une vente qui n'en a pas garde ses octets.
 */
class SellingMarketDeviceSeal {

	/**
	 * La CryptoKey HMAC d'un service, non extractible. Le serveur signe sous le secret tel qu'il le garde, la chaîne
	 * hexadécimale tirée à la prise (hash_hmac(), MarketDeviceLib::seal()) : la clé en est les octets de la chaîne,
	 * pas les 32 octets qu'elle code.
	 */
	static importKey(secret) {
		return crypto.subtle.importKey('raw', new TextEncoder().encode(secret), {name: 'HMAC', hash: 'SHA-256'}, false, ['sign']);
	}

	static toHex(bytes) {
		return Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
	}

	static getCanonical(content) {

		const canonical = {
			market: content.market,
			key: content.key,
			sequence: content.sequence,
			chainHash: content.chainHash,
			soldAt: content.soldAt,
			discountPercent: content.discountPercent,
			discountValue: content.discountValue,
			round: content.round
		};

		if(content.customer !== undefined && content.customer !== null) {
			canonical.customer = content.customer;
		}

		// Seule la valeur `true` existe : le serveur refuse toute autre
		if(content.canceled === true) {
			canonical.canceled = true;
		}

		if(content.corrects !== undefined) {
			canonical.corrects = {
				sequence: content.corrects.sequence,
				seal: content.corrects.seal
			};
		}

		if(content.creditNote !== undefined) {
			canonical.creditNote = {
				sequence: content.creditNote.sequence,
				seal: content.creditNote.seal
			};
		}

		canonical.items = content.items.map(item => ({
			parent: item.parent,
			locked: item.locked,
			number: item.number,
			unitPrice: item.unitPrice,
			unitPriceInitial: item.unitPriceInitial,
			price: item.price,
			packaging: item.packaging
		}));

		canonical.payments = content.payments.map(payment => ({
			method: payment.method,
			amount: payment.amount,
			...((payment.checkout === undefined || payment.checkout === null) ? {} : {checkout: payment.checkout})
		}));

		return JSON.stringify(canonical);

	}

	/** L'empreinte de la forme scellée de `content`, celle sous laquelle le serveur range une mise de côté. */
	static getSha256(content) {

		const bytes = new TextEncoder().encode(this.getCanonical(content));

		return crypto.subtle.digest('SHA-256', bytes).then(digest => this.toHex(new Uint8Array(digest)));

	}

	static getCanonicalReturn(key, id, sequence) {

		return JSON.stringify({
			action: 'return',
			key: key,
			id: id,
			sequence: sequence
		});

	}

	static getCanonicalTicket(key, sequence) {

		return JSON.stringify({
			action: 'ticket',
			key: key,
			sequence: sequence
		});

	}

	static getCanonicalReplace(key, sequence, from, to, replacedAt) {

		return JSON.stringify({
			action: 'replace',
			key: key,
			sequence: sequence,
			from: from,
			to: to,
			replacedAt: replacedAt
		});

	}

	/** Le remplacement sur la vente `sale` du marché, désignée par son id : celle que l'appareil n'a pas en mémoire. */
	static getCanonicalReplaceSale(key, sale, from, to, replacedAt) {

		return JSON.stringify({
			action: 'replace',
			key: key,
			sale: sale,
			from: from,
			to: to,
			replacedAt: replacedAt
		});

	}

	/** Le maillon de la vente `sequence`, chaîné sur celui de la vente précédente, null pour la première. */
	static chain(chainHashPrevious, sequence) {

		const bytes = new TextEncoder().encode((chainHashPrevious ?? '') +':'+ sequence);

		return crypto.subtle.digest('SHA-256', bytes).then(digest => this.toHex(new Uint8Array(digest)));

	}

	static sign(cryptoKey, canonical) {

		return crypto.subtle.sign('HMAC', cryptoKey, new TextEncoder().encode(canonical))
			.then(signature => this.toHex(new Uint8Array(signature)));

	}

	static seal(cryptoKey, content) {
		return this.sign(cryptoKey, this.getCanonical(content));
	}

	static sealReturn(cryptoKey, key, id, sequence) {
		return this.sign(cryptoKey, this.getCanonicalReturn(key, id, sequence));
	}

	static sealTicket(cryptoKey, key, sequence) {
		return this.sign(cryptoKey, this.getCanonicalTicket(key, sequence));
	}

	static sealReplace(cryptoKey, key, sequence, from, to, replacedAt) {
		return this.sign(cryptoKey, this.getCanonicalReplace(key, sequence, from, to, replacedAt));
	}

	static sealReplaceSale(cryptoKey, key, sale, from, to, replacedAt) {
		return this.sign(cryptoKey, this.getCanonicalReplaceSale(key, sale, from, to, replacedAt));
	}

}
