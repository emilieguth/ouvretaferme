'use strict';

/**
 * Ouvre une page dans Chrome sans écran, attend qu'elle lève window.imageReady, puis écrit dans --destination l'image
 * PNG que porte window.image, en adresse data:. C'est le chemin d'une image que le serveur ne sait pas rendre, comme
 * celle d'un avatar en 3D (`user\UserAvatarLib::capture()`).
 *
 * --check lance Chrome et vérifie qu'il ouvre un contexte WebGL 2, celui de three.js, sans ouvrir de page du site.
 *
 * --cutOff dit le verrou de l'instance et --domain le domaine du site : sur une instance coupée, Chrome ne joint que lui
 * (cutoff.js).
 *
 * --timeout dit la durée que le rendu s'accorde, en secondes, 0 pour aucune : le lanceur la donne sur une instance coupée.
 *
 * Sort en erreur sans rien écrire si la page lève une exception ou ne rend pas son image dans le délai.
 */

const argv = require('minimist')(process.argv.slice(2));
const puppeteer = require('puppeteer-core');
const fs = require('fs');
const cutoff = require('./cutoff.js');

const PREFIX = 'data:image/png;base64,';
const TIMEOUT = 30000;

// Le verrou de l'instance, que seul le lanceur du produit sait dire (user\UserAvatarLib::execute()). Il est exigé,
// 0 ou 1 : une commande composée ailleurs échoue ici, au lieu d'ouvrir un Chrome sans filtre sur une instance coupée.
if(argv.cutOff !== 0 && argv.cutOff !== 1) {
	console.error('image.js needs --cutOff=0 or --cutOff=1, given by user\\UserAvatarLib::execute()');
	process.exit(1);
}

const domain = cutoff.getDomain(argv);

// Le minuteur part avant Chrome, pour qu'un lancement qui ne finit pas soit arrêté lui aussi, et sortir fait tuer
// Chrome par puppeteer, qui l'a lancé dans son propre groupe de processus.
const timeout = Number.isInteger(argv.timeout) && argv.timeout > 0 ? argv.timeout : 0;

if(timeout > 0) {
	setTimeout(() => {
		console.error('image.js stopped after ' + timeout + ' s');
		process.exit(1);
	}, timeout * 1000).unref();
}

(async() => {

	// Le tas de V8 est borné : Chrome réserve un espace d'adressage que `ulimit -v` refuse, et ne se borne pas autrement
	// Un rendu borné peut être tué par `timeout` sans que le minuteur ait pu fermer Chrome, que puppeteer lance dans
	// son propre groupe de processus et que le signal n'atteint pas. Piloté par un tube, Chrome s'arrête quand le
	// tube se ferme, donc à la mort de ce script.
	// Chrome 157 refuse une page en http dont l'hôte ne répond pas en https (ERR_BLOCKED_BY_CLIENT), cas de la dev
	const browser = await puppeteer.launch({
		executablePath: '/usr/bin/google-chrome',
		pipe: timeout > 0,
		args: ['--no-sandbox', '--disable-features=HttpsFirstBalancedModeAutoEnable', '--js-flags=--max-old-space-size=256', ...cutoff.getLaunchArguments(domain)]
	});

	try {

		const page = await browser.newPage();

		await cutoff.filter(page, domain);

		if(argv.check) {

			const version = await page.evaluate(() => document.createElement('canvas').getContext('webgl2')?.getParameter(WebGL2RenderingContext.VERSION) ?? null);

			if(version === null) {
				throw new Error('Chrome n\'ouvre pas de contexte WebGL 2');
			}

			console.log(await browser.version() +' · '+ version);
			return;

		}

		const errors = [];
		page.on('pageerror', error => errors.push(error.message));

		await page.goto(argv.url, { waitUntil: 'load', timeout: TIMEOUT });

		await page.waitForFunction(() => window.imageReady === true, { timeout: TIMEOUT })
			.catch(() => {
				throw new Error('aucune image après '+ (TIMEOUT / 1000) +' s'+ (errors.length > 0 ? ' : '+ errors.join(' · ') : ''));
			});

		const image = await page.evaluate(() => window.image);

		if(typeof image !== 'string' || image.startsWith(PREFIX) === false) {
			throw new Error('image hors PNG');
		}

		fs.writeFileSync(argv.destination, Buffer.from(image.slice(PREFIX.length), 'base64'));

	} finally {
		await browser.close();
	}

})().catch(error => {
	console.error(cutoff.getFailure(error, domain));
	process.exit(1);
});
