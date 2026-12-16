/**
 * La mémoire d'appareil de la page de saisie d'un réseau.
 *
 * Un réseau rediffuse le même lien ouvert à chaque collecte. La ferme qui revient par lui, sans
 * l'e-mail qui porte son lien de retour, repart de zéro alors que sa réponse existe : ce navigateur
 * retient donc le jeton de la réponse qu'il a saisie, un par réseau, et le lien ouvert y ramène.
 *
 * Ce n'est pas une identité, et ce n'est pas une connexion : la page ramenée nomme la ferme
 * retrouvée avant toute confirmation, et « Recommencer de zéro » oublie le jeton.
 *
 * Le serveur décide seul de ce que fait cette mémoire, par les attributs qu'il pose sur le nœud :
 * retenir un jeton, l'oublier, ou ramener sur la réponse retenue. Le JS ne lit jamais l'adresse.
 */
class QuotationResponse {

	static prefix = 'quotation-response-';
	static version = 'v1';

	/* Un an : au-delà, le réseau a tenu d'autres collectes et la ferme a reçu autant d'e-mails. */
	static maxAge = 86400 * 365;

	static key(community) {
		return this.prefix + this.version +'-'+ community;
	}

	/**
	 * localStorage lève en navigation privée et quand les données de site sont bloquées : la page
	 * se comporte alors comme si rien n'était retenu, elle ne cesse pas de fonctionner.
	 */
	static read(community) {

		try {

			const memory = JSON.parse(localStorage.getItem(this.key(community)) || 'null');

			if(memory === null || !memory.token) {
				return null;
			}

			if(memory.savedAt < Date.now() / 1000 - this.maxAge) {
				this.forget(community);
				return null;
			}

			return memory;

		} catch(e) {
			return null;
		}

	}

	static remember(community, token) {

		try {
			localStorage.setItem(this.key(community), JSON.stringify({
				token: token,
				savedAt: Math.round(Date.now() / 1000)
			}));
		} catch(e) {
		}

	}

	static forget(community) {

		try {
			localStorage.removeItem(this.key(community));
		} catch(e) {
		}

	}

	static run() {

		const node = qs('#quotation-response-memory');

		if(node === null) {
			return;
		}

		const community = node.dataset.community;

		if(node.dataset.forget) {
			this.forget(community);
			return;
		}

		if(node.dataset.token) {
			this.remember(community, node.dataset.token);
			return;
		}

		const memory = this.read(community);

		if(memory === null) {
			return;
		}

		/* replace et non href : le lien ouvert ne doit pas rester dans l'historique, sinon un
		   retour arrière depuis l'écran de reconnaissance y revient et redirige de nouveau. */
		location.replace(node.dataset.recognize.replace('__token__', encodeURIComponent(memory.token)));

	}

}

document.addEventListener('navigation.wakeup', () => QuotationResponse.run());
