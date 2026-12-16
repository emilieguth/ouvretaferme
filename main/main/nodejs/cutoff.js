'use strict';

/**
 * Sur une instance coupée, le Chrome que pilote un script de ce dossier ne joint que le site lui-même.
 *
 * Deux barrières, parce qu'aucune ne voit tout. L'interception de Puppeteer nomme chaque refus, mais ne voit que les
 * requêtes de la page qu'on lui donne : un WebSocket, une fenêtre ouverte par la page, un service worker et les requêtes
 * de fond de Chrome lui échappent. Le proxy les arrête : Chrome est lancé vers un proxy qui n'existe pas, dont seuls
 * le domaine du site et ses sous-domaines sont dispensés. `<-loopback>` retire à la boucle locale la dispense que
 * Chrome lui accorde d'office, sans quoi une page atteindrait les services qui n'écoutent que sur la machine.
 *
 * Un proxy ne porte que du TCP : l'UDP d'une connexion WebRTC (STUN, TURN) partirait à côté de lui. Chrome est donc
 * lancé avec la consigne de n'ouvrir en WebRTC que ce qui passe par le proxy, c'est-à-dire rien.
 *
 * Le verrou et le domaine arrivent du lanceur PHP (`--cutOff`, `--domain`), qui les lit sur l'instance : un script ne
 * les devine pas. Preuve : main/main/test/CutOff.t.php.
 */

// Le port 9 de la boucle locale : même si un service y écoutait, la requête ne quitterait pas la machine.
const PROXY = 'http://127.0.0.1:9';

const OPAQUE_PROTOCOLS = ['data:', 'blob:', 'about:'];

/**
 * Le domaine auquel le Chrome d'une instance coupée est borné, NULL sur une instance qui ne l'est pas.
 * Un verrou sans domaine ne borne rien : le script s'arrête plutôt que de lancer Chrome.
 */
const getDomain = (argv) => {

	if(argv.cutOff !== 1) {
		return null;
	}

	if(typeof argv.domain !== 'string' || argv.domain === '') {
		console.error('cutOff: --cutOff=1 needs --domain, given by the PHP launcher');
		process.exit(1);
	}

	return argv.domain.toLowerCase();

};

const getLaunchArguments = (domain) => {

	if(domain === null) {
		return [];
	}

	return [
		'--proxy-server=' + PROXY,
		'--proxy-bypass-list=<-loopback>;' + domain + ';*.' + domain,
		'--webrtc-ip-handling-policy=disable_non_proxied_udp',
	];

};

/**
 * Ce qu'une adresse refusée laisse au journal : son protocole et son hôte. Jamais le chemin ni les paramètres,
 * où voyage une signature.
 */
const getRefusal = (address, domain) => {

	let parsed;

	try {
		parsed = new URL(address);
	} catch(error) {
		return 'unreadable address';
	}

	if(OPAQUE_PROTOCOLS.includes(parsed.protocol)) {
		return null;
	}

	const hostname = parsed.hostname.toLowerCase();

	if(hostname !== '' && (hostname === domain || hostname.endsWith('.' + domain))) {
		return null;
	}

	return parsed.protocol + '//' + hostname;

};

/**
 * À appeler avant page.goto(). `isAdmitted` porte la règle propre au script, qui s'ajoute au verrou et ne le remplace
 * pas : une page n'accepte qu'un jeu d'écouteurs qui décident d'une requête.
 */
const filter = async (page, domain, isAdmitted = null) => {

	if(domain === null && isAdmitted === null) {
		return;
	}

	await page.setRequestInterception(true);

	page.on('request', request => {

		const refusal = (domain !== null) ? getRefusal(request.url(), domain) : null;

		if(refusal !== null) {
			console.error('cutOff: refused ' + refusal);
			request.abort('blockedbyclient');
		} else if(isAdmitted !== null && isAdmitted(request) === false) {
			request.abort('aborted');
		} else {
			request.continue();
		}

	});

};

/**
 * Ce qu'un script écrit d'une erreur. Sur une instance coupée, chaque adresse y est réduite à son protocole et à son
 * hôte : Puppeteer cite en entier l'adresse d'une navigation refusée, signature comprise, et la sortie du script
 * finit dans une exception du lanceur.
 */
const getFailure = (error, domain) => {

	const message = String((error && error.message) || error);

	if(domain === null) {
		return message;
	}

	// L'adresse court jusqu'au premier blanc : Chrome n'encode ni une parenthèse ni une apostrophe dans un chemin
	return message.replace(/[a-z][a-z0-9+.-]*:\/\/\S*/gi, address => {

		try {
			const parsed = new URL(address);
			return parsed.protocol + '//' + parsed.hostname;
		} catch(error) {
			return 'unreadable address';
		}

	});

};

module.exports = {getDomain, getLaunchArguments, filter, getFailure};
