'use strict';

const argv = require('minimist')(process.argv.slice(2));
const puppeteer = require('puppeteer-core');
const fs = require('fs');
const { PDFDocument, StandardFonts, rgb, degrees } = require('pdf-lib');
const cutoff = require('./cutoff.js');

// CLI Args
const url = argv.url;
const destination = argv.destination;
const headerTemplate = argv.header || null;
const title = argv.title || null;
const footerTemplate = argv.footer || null;
const landscape = !!(argv.landscape || false);
const width = argv.width || null; // Utilisé pour les tickets de caisse
const isolated = !!(argv.isolated || false);

// Le verrou de l'instance, que seul le lanceur du produit sait dire (main\PdfLib::execute()). Il est exigé,
// 0 ou 1 : une commande composée ailleurs échoue ici, au lieu d'imprimer sans marque sur une instance coupée.
if(argv.cutOff !== 0 && argv.cutOff !== 1) {
	console.error('pdf.js needs --cutOff=0 or --cutOff=1, given by main\\PdfLib::execute()');
	process.exit(1);
}

const cutOff = (argv.cutOff === 1);

// La durée que le rendu s'accorde, en secondes, 0 pour aucune : le lanceur la donne sur une instance coupée, où
// n'importe quel visiteur demande un PDF. Le minuteur part avant Chrome, pour qu'un lancement qui ne finit pas
// soit arrêté lui aussi, et sortir fait tuer Chrome par puppeteer, qui l'a lancé dans son propre groupe de
// processus : le signal de `timeout` ne l'atteindrait pas.
const timeout = Number.isInteger(argv.timeout) && argv.timeout > 0 ? argv.timeout : 0;

if(timeout > 0) {
	setTimeout(() => {
		console.error('pdf.js stopped after ' + timeout + ' s');
		process.exit(1);
	}, timeout * 1000).unref();
}
const domain = cutoff.getDomain(argv);
const decodeTemplate = (template) => decodeURIComponent((template + '').replace(/\+/g, '%20'));

// Chromium imprime ses propres en-tête et pied — la date, le titre du document, la
// pagination — dès que displayHeaderFooter est vrai sans gabarit fourni. Demander une
// pagination seule faisait donc apparaître la date et le titre en haut de chaque page :
// les deux gabarits sont fournis, vides à défaut.
// Sur une instance coupée, chaque page de chaque PDF dit qu'il ne vaut rien. La marque se dessine dans le PDF
// imprimé et non dans la page : aucune feuille de style ni aucun contenu, celui d'un tiers compris, ne peut
// la masquer ou la recouvrir. Elle court d'un coin à l'autre, à la même proportion sur un A4, un paysage
// et un ticket.
const markPages = async (pdfDoc) => {

	const text = 'SANS VALEUR LÉGALE';
	const font = await pdfDoc.embedFont(StandardFonts.HelveticaBold);

	for(const pdfPage of pdfDoc.getPages()) {

		const {width, height} = pdfPage.getSize();
		const angle = Math.atan2(height, width);
		const size = 0.7 * Math.hypot(width, height) / font.widthOfTextAtSize(text, 1);
		const length = font.widthOfTextAtSize(text, size);

		// Le texte part de sa ligne de base : le recul le long de la diagonale le centre en longueur,
		// le décalage perpendiculaire, d'un tiers du corps, en hauteur.
		pdfPage.drawText(text, {
			x: width / 2 - Math.cos(angle) * length / 2 + Math.sin(angle) * size * 0.35,
			y: height / 2 - Math.sin(angle) * length / 2 - Math.cos(angle) * size * 0.35,
			size,
			font,
			color: rgb(0x37 / 255, 0x37 / 255, 0x37 / 255),
			opacity: 0.3,
			rotate: degrees(angle * 180 / Math.PI),
		});

	}

};

const headerFooterArgs = (headerTemplate || footerTemplate) ? {
	displayHeaderFooter: true,
	headerTemplate: headerTemplate ? decodeTemplate(headerTemplate) : '<span></span>',
	footerTemplate: footerTemplate ? decodeTemplate(footerTemplate) : '<span></span>',
	margin: {bottom: '1cm'}
} : {};

(async() => {

	// Un rendu borné peut être tué par `timeout` sans que le minuteur ait pu fermer Chrome, que puppeteer lance dans
	// son propre groupe de processus et que le signal n'atteint pas. Piloté par un tube, Chrome s'arrête quand le
	// tube se ferme, donc à la mort de ce script.
	// Chrome 157 refuse une page en http dont l'hôte ne répond pas en https (ERR_BLOCKED_BY_CLIENT), cas de la dev
	const browser = await puppeteer.launch({
		executablePath: '/usr/bin/google-chrome',
		pipe: timeout > 0,
		args: ['--no-sandbox', '--disable-features=HttpsFirstBalancedModeAutoEnable', ...cutoff.getLaunchArguments(domain)]
	});

	const page = await browser.newPage();

	// Une page qui imprime un contenu écrit par un tiers (le corps d'un e-mail reçu) ne doit mener le
	// générateur nulle part ailleurs : aucune directive de politique de contenu n'arrête une redirection,
	// et le générateur imprimerait la réponse d'une adresse choisie par ce tiers, interne comprise. Une
	// navigation ne passe que vers l'adresse demandée, dont Chrome peut changer le protocole en route,
	// donc une redirection du serveur vers la connexion est refusée elle aussi. Le chargement a une
	// limite de temps, une page qui ne finit pas tenant sinon le verrou du PDF.
	const getTarget = (address) => {
		const parsed = new URL(address);
		return parsed.host + parsed.pathname + parsed.search;
	};

	const target = isolated ? getTarget(url) : null;

	// Sur une instance coupée, le filtre s'applique à toute page, isolée ou non, et la règle d'une page isolée s'y ajoute.
	await cutoff.filter(
		page, domain,
		isolated ? (request => request.isNavigationRequest() === false || getTarget(request.url()) === target) : null
	);

	if(width) {
		const widthPx = Math.round(parseFloat(width) * 96 / 25.4);
		await page.setViewport({width: widthPx, height: 100});
	}

	// Ces échecs ne disent rien de la page imprimée, et la même requête se relance :
	// ERR_CERT_VERIFIER_CHANGED n'est pas un refus du certificat, Chrome abandonne les requêtes en vol
	// quand il reconfigure son vérificateur ; les trois autres sont le serveur qui coupe la connexion
	// sans répondre, le temps d'un rechargement ou d'un processus PHP remplacé, d'où l'attente.
	const transientErrors = [
		'net::ERR_CERT_VERIFIER_CHANGED',
		'net::ERR_CONNECTION_CLOSED',
		'net::ERR_CONNECTION_RESET',
		'net::ERR_EMPTY_RESPONSE',
	];

	for(let attempt = 1; ; attempt++) {

		try {
			const response = await page.goto(url, {
				waitUntil: 'networkidle0',
				timeout: isolated ? 30000 : timeout * 1000,
			});

			// Sur une instance coupée, une page refusée (un plafond atteint, une erreur) ne s'imprime pas : son PDF
			// passerait pour le document demandé.
			if(cutOff && response !== null && response.status() >= 400) {
				console.error('pdf.js got status ' + response.status());
				process.exit(1);
			}

			break;
		} catch(error) {

			if(attempt === 3 || transientErrors.some(transientError => error.message.includes(transientError)) === false) {
				throw error;
			}

			await new Promise(resolve => setTimeout(resolve, 1000 * attempt));

		}

	}

	// networkidle0 ne dit rien du rendu WebGL : la carte du plan de ferme pose ses couches
	// et ses étiquettes après le dernier octet reçu. Les pages concernées lèvent pdfWait,
	// puis pdfReady quand elles sont peintes ; les autres ne paient rien.
	if(await page.evaluate(() => window.pdfWait === true)) {
		await page.waitForFunction(() => window.pdfReady === true, {timeout: 15000}).catch(() => {});
	}

	const pdfOptions = {
		printBackground: true,
		scale: 1,
		preferCSSPageSize: true,
		...headerFooterArgs,
		landscape,
	};

	if(width) {

		// media 'print' explicite : c'est ce que page.pdf() utilise en interne,
		// la mesure doit se faire dans le même contexte pour être fiable.
		await page.emulateMediaType('print');

		// scrollHeight ne descend jamais sous la hauteur du viewport (fixée à 100px ci-dessus),
		// donc la valeur mesurée ici reflète bien la hauteur réelle du contenu.
		// Note : passer width/height directement à page.pdf() produit des dimensions
		// permutées avec ce couple puppeteer-core/Chromium ; on passe donc par une
		// règle @page injectée, seul chemin fiable ici (comme pour les autres PDF).
		const heightPx = await page.evaluate(() => document.documentElement.scrollHeight);
		const heightMm = (heightPx * 25.4 / 96) + 5; // marge de sécurité contre l'arrondi

		await page.addStyleTag({content: '@page { size: ' + width + ' ' + heightMm + 'mm; margin: 0; }'});

	} else {

		pdfOptions.format = 'A4';

	}

	// Le titre du document est ce qu'un lecteur de PDF affiche dans son onglet : sans --title, celui de la
	// page imprimée, et aucun plutôt que la chaîne « null ».
	const documentTitle = (title !== null) ? decodeURIComponent((title + '').replace(/\+/g, '%20')) : await page.title();

	// Le PDF reste en mémoire jusqu'à sa seule écriture : un générateur qui lit le fichier sans regarder le code
	// de sortie ne trouve jamais un document auquel la marque manquerait.
	const buffer = await page.pdf(pdfOptions);
	const pdfDoc = await PDFDocument.load(buffer)
	if(documentTitle !== '') {
		pdfDoc.setTitle(documentTitle)
	}
	if(cutOff) {
		await markPages(pdfDoc);
	}
	const pdfBytes = await pdfDoc.save()

	await fs.writeFileSync(destination, pdfBytes);

	await browser.close();


})().catch(error => {
	// Sur une instance coupée, l'erreur ne s'écrit pas avec sa pile : elle cite l'adresse entière d'une navigation refusée
	console.error((domain === null) ? error : cutoff.getFailure(error, domain));
	process.exit(1);
});
