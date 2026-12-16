class ShopAudit {

	static async run(bouton) {

		const fqn = qs('#audit-shop').value;
		const largeurs = qs('#audit-widths').value.split(',').map(v => parseInt(v.trim())).filter(v => v > 0);
		const themes = qs('#audit-templates').dataset.templates.split(',');

		const affichages = qs('#audit-display').value === 'all' ? ['grid', 'line'] : [qs('#audit-display').value];
		const etapes = qs('#audit-steps').value === 'all' ? Object.keys(this.etapes) : [qs('#audit-steps').value];

		const combinaisons = [];

		for(const theme of themes) {
			for(const etape of etapes) {
					// Le mode d'affichage ne concerne que le catalogue : le panier, le
					// paiement et la confirmation n'ont pas de grille de produits.
					for(const affichage of (etape === 'produits' ? affichages : [affichages[0]])) {
					for(const largeur of largeurs) {
						combinaisons.push({theme, affichage, etape, largeur});
					}
				}
			}
		}

		bouton.classList.add('disabled');

		const progression = qs('#audit-progress');
		const resultats = qs('#audit-results');

		resultats.innerHTML = '';

		const anomalies = [];

		for(const [index, combinaison] of combinaisons.entries()) {

			progression.innerHTML = (index + 1) + ' / ' + combinaisons.length + ' — ' +
				combinaison.theme + ', ' + combinaison.etape +
				', ' + combinaison.affichage +
				', ' + combinaison.largeur + ' px';

			const problemes = await this.mesure(fqn, combinaison);

			if(problemes.length > 0) {
				anomalies.push({combinaison, problemes});
				resultats.innerHTML = this.tableau(anomalies);
			}

		}

		progression.innerHTML = combinaisons.length + ' combinaisons contrôlées, ' +
			(anomalies.length === 0 ? 'aucune anomalie.' : anomalies.length + ' en anomalie.');

		bouton.classList.remove('disabled');

	}

	static get etapes() {
		return {
			produits: '',
			panier: '/panier',
			paiement: '/paiement',
			confirmation: '/confirmation'
		};
	}

	/**
	 * Identifiant de la livraison en cours de la boutique.
	 *
	 * Les trois étapes du tunnel vivent sous /{boutique}/{date}/… : sans la date,
	 * la boutique renvoie sur son catalogue et l'audit mesurait la mauvaise page.
	 * Le catalogue porte lui-même le lien vers le panier, c'est de là qu'on la
	 * lit.
	 */
	static async chemin(fqn, etape) {

		if(etape === 'produits') {
			return '/' + fqn;
		}

		const date = await this.date(fqn);

		if(date === null) {
			return null;
		}

		// La confirmation ne se rend que pour une commande désignée : sans sa
		// référence, la boutique répond « aucune commande enregistrée ». Le lien
		// que porte le catalogue une fois la commande passée l'apporte.
		if(etape === 'confirmation') {
			return this.references[fqn] ?? null;
		}

		return '/' + fqn + '/' + date + this.etapes[etape];

	}

	static async date(fqn) {

		if(this.dates === undefined) {
			this.dates = {};
		}

		if(this.dates[fqn] === undefined) {

			const reponse = await fetch('/' + fqn);
			const page = new DOMParser().parseFromString(await reponse.text(), 'text/html');

			// N'importe quel lien de la boutique qui porte une livraison fait
			// l'affaire : l'onglet des dates comme le bouton du panier. Le panier
			// disparaît une fois la commande passée, pas les onglets.
			const motif = new RegExp('/' + fqn + '/(\\d+)');

			this.dates[fqn] = null;

			for(const lien of page.querySelectorAll('a[href]')) {

				const trouve = lien.getAttribute('href').match(motif);

				if(trouve !== null && this.dates[fqn] === null) {
					this.dates[fqn] = trouve[1];
				}

			}

			if(this.references === undefined) {
				this.references = {};
			}

			const confirmation = page.querySelector('a[href*="/confirmation?reference="]');

			this.references[fqn] = confirmation === null ? null : confirmation.getAttribute('href').replace(/^https?:\/\/[^/]+/, '');

		}

		return this.dates[fqn];

	}

	static tableau(anomalies) {

		let h = '<table class="audit-table"><thead><tr>';
		h += '<th>Thème</th><th>Étape</th><th>Affichage</th><th>Largeur</th><th>Anomalies</th>';
		h += '</tr></thead><tbody>';

		for(const {combinaison, problemes} of anomalies) {
			h += '<tr>';
			h += '<td>' + combinaison.theme + '</td>';
			h += '<td>' + combinaison.etape + '</td>';
			h += '<td>' + (combinaison.etape === 'produits' ? combinaison.affichage : '—') + '</td>';
			h += '<td>' + combinaison.largeur + '</td>';
			h += '<td><ul><li>' + problemes.join('</li><li>') + '</li></ul></td>';
			h += '</tr>';
		}

		return h + '</tbody></table>';

	}

	static async mesure(fqn, {theme, largeur, affichage, etape}) {

		const cadre = document.createElement('iframe');

		cadre.className = 'audit-frame';
		cadre.style.width = (largeur + 15) + 'px';
		const chemin = await this.chemin(fqn, etape);

		if(chemin === null) {
			return ['étape inatteignable : la boutique n\'a pas de commande en cours à mesurer'];
		}

		cadre.src = chemin + '?customize' +
			'&customDesign=' + theme +
			'&customDisplay=' + affichage;

		document.body.appendChild(cadre);

		await new Promise(resolve => {
			cadre.onload = resolve;
			setTimeout(resolve, 15000);
		});

		await new Promise(resolve => setTimeout(resolve, 1200));

		// Transitions et animations coupées avant toute mesure : une couleur lue en
		// pleine interpolation revient en oklab(...) — une valeur intermédiaire qui
		// n'est ni celle de départ ni celle d'arrivée, et qui faisait conclure à des
		// contrastes catastrophiques sur des boutons parfaitement lisibles.
		try {

			const arret = cadre.contentDocument.createElement('style');

			arret.textContent = '*, *::before, *::after { transition: none !important; animation: none !important; }';

			cadre.contentDocument.head.appendChild(arret);

			await new Promise(resolve => setTimeout(resolve, 120));

		} catch(e) {
		}

		let problemes;

		try {
			problemes = this.controles(cadre.contentDocument, cadre.contentWindow, etape);
		} catch(e) {
			problemes = ['mesure impossible : ' + e.message];
		}

		cadre.remove();

		return problemes;

	}

	static controles(doc, vue, etape = 'produits') {

		const problemes = [];
		const viewport = doc.documentElement.clientWidth;

		if(doc.body.scrollWidth > viewport + 1) {
			problemes.push('la page déborde horizontalement (' + doc.body.scrollWidth + ' pour ' + viewport + ')');
		}

		this.controleLisibilite(doc, vue, problemes);
		this.controleSaisies(doc, vue, problemes);
		this.controleChevauchements(doc, vue, problemes);

		if(etape !== 'produits') {

			return problemes;

		}

		const cartes = [...doc.querySelectorAll('.shop-display-grid .shop-product')];

		if(cartes.length === 0 && doc.querySelector('.shop-display-line .shop-product') === null) {
			problemes.push('aucun produit à mesurer — la vente est-elle ouverte ?');
			return problemes;
		}

		this.controleCartes(doc, vue, problemes);
		this.controleGabarit(cartes, vue, problemes);
		this.controleAlignements(cartes, problemes);

		// Le menu n'est plus un réglage : il est là ou non selon la taille du
		// catalogue du jour, on le contrôle donc s'il est rendu.
		if(doc.getElementById('shop-menu-list')) {
			this.controleMenu(doc, vue, viewport, problemes);
		}

		return problemes;

	}

	/**
	 * Contraste d'un texte sur son fond, au sens WCAG.
	 *
	 * Le fond est cherché en remontant les ancêtres jusqu'au premier aplat opaque :
	 * un thème pose souvent sa couleur sur la carte et non sur le texte lui-même.
	 * Les éléments posés sur une image ou un dégradé sont écartés — leur fond réel
	 * ne se lit pas en CSS, et les mesurer produirait des alertes fantômes.
	 */

	/**
	 * Ramène n'importe quelle couleur calculée à ses canaux sRGB et son alpha.
	 *
	 * Le passage par un pixel de canvas n'est pas un détour : les thèmes composent
	 * leurs teintes en oklch, et getComputedStyle rend alors `oklch(...)` — dont
	 * les trois nombres n'ont rien à voir avec du rouge, du vert et du bleu. Les
	 * lire comme tels donnait des contrastes de 1,1:1 sur des textes parfaitement
	 * lisibles.
	 */
	static get pinceau() {

		if(this.contexte === undefined) {

			const toile = document.createElement('canvas');

			toile.width = 1;
			toile.height = 1;

			this.contexte = toile.getContext('2d', {willReadFrequently: true});

		}

		return this.contexte;

	}

	static resoudre(couleur) {

		const pinceau = this.pinceau;

		const peindre = fond => {
			pinceau.clearRect(0, 0, 1, 1);
			pinceau.fillStyle = fond;
			pinceau.fillRect(0, 0, 1, 1);
			pinceau.fillStyle = couleur;
			pinceau.fillRect(0, 0, 1, 1);
			return pinceau.getImageData(0, 0, 1, 1).data;
		};

		const surBlanc = peindre('#ffffff');
		const surNoir = peindre('#000000');

		const alpha = 1 - (surBlanc[0] - surNoir[0]) / 255;

		if(alpha <= 0.004) {
			return null;
		}

		return {r: surNoir[0] / alpha, v: surNoir[1] / alpha, b: surNoir[2] / alpha, a: alpha};

	}

	static luminance({r, v, b}) {

		const canal = valeur => {
			valeur = Math.min(255, Math.max(0, valeur)) / 255;
			return (valeur <= 0.03928) ? valeur / 12.92 : Math.pow((valeur + 0.055) / 1.055, 2.4);
		};

		return 0.2126 * canal(r) + 0.7152 * canal(v) + 0.0722 * canal(b);

	}

	static fond(element, vue) {

		let noeud = element;

		while(noeud !== null && noeud.nodeType === 1) {

			const style = vue.getComputedStyle(noeud);

			if(style.backgroundImage !== 'none') {
				return null;
			}

			const couleur = this.resoudre(style.backgroundColor);

			if(couleur !== null && couleur.a > 0.85) {
				return couleur;
			}

			noeud = noeud.parentElement;

		}

		return null;

	}

	static contraste(couleurTexte, fond) {

		let texte = this.resoudre(couleurTexte);

		if(texte === null || fond === null) {
			return null;
		}

		// Un texte translucide se lit sur son fond : c'est la couleur composée qui
		// compte, pas la couleur déclarée.
		if(texte.a < 1) {
			texte = {
				r: texte.r * texte.a + fond.r * (1 - texte.a),
				v: texte.v * texte.a + fond.v * (1 - texte.a),
				b: texte.b * texte.a + fond.b * (1 - texte.a)
			};
		}

		const clairTexte = this.luminance(texte);
		const clairFond = this.luminance(fond);

		return (Math.max(clairTexte, clairFond) + 0.05) / (Math.min(clairTexte, clairFond) + 0.05);

	}

	static controleLisibilite(doc, vue, problemes) {

		const faibles = new Map();

		doc.qsa('main *, header *, #shop-basket *, .shop-product-ordered *', element => {

			const texte = [...element.childNodes]
				.filter(n => n.nodeType === 3)
				.map(n => n.textContent.trim())
				.join('');

			if(texte === '' || element.getBoundingClientRect().width === 0) {
				return;
			}

			const style = vue.getComputedStyle(element);

			if(style.visibility === 'hidden' || parseFloat(style.opacity) < 0.5) {
				return;
			}

			const fond = this.fond(element, vue);

			if(fond === null) {
				return;
			}

			const ratio = this.contraste(style.color, fond);

			if(ratio === null) {
				return;
			}

			const taille = parseFloat(style.fontSize);
			const gras = (parseInt(style.fontWeight) >= 600 || taille >= 24);
			const seuil = (taille >= 18.66 && gras) || taille >= 24 ? 3 : 4.5;

			if(ratio < seuil) {

				const cle = String(element.className).split(' ')[0] || element.tagName.toLowerCase();

				if(faibles.has(cle) === false || faibles.get(cle) > ratio) {
					faibles.set(cle, ratio);
				}

			}

		});

		if(faibles.size > 0) {

			const liste = [...faibles.entries()]
				.sort((a, b) => a[1] - b[1])
				.slice(0, 5)
				.map(([cle, ratio]) => cle + ' ' + ratio.toFixed(1) + ':1');

			problemes.push('contraste insuffisant : ' + liste.join(', '));

		}

	}

	static controleSaisies(doc, vue, problemes) {

		const fautifs = new Set();

		doc.qsa('input:not([type="hidden"]):not([type="radio"]):not([type="checkbox"]):not([type="color"]), select, textarea', champ => {

			// La barre de personnalisation n'appartient pas à la boutique : elle ne
			// s'affiche qu'en prévisualisation et n'a pas à être auditée.
			if(champ.getBoundingClientRect().width === 0 || champ.closest('.customize-bar') !== null) {
				return;
			}

			const style = vue.getComputedStyle(champ);
			const fond = this.fond(champ, vue);

			if(fond === null) {
				return;
			}

			const ratio = this.contraste(style.color, fond);

			if(ratio !== null && ratio < 4.5) {
				fautifs.add((champ.name || champ.type) + ' ' + ratio.toFixed(1) + ':1');
			}

			const placeholder = vue.getComputedStyle(champ, '::placeholder');
			const ratioPlaceholder = this.contraste(placeholder.color, fond);

			if(champ.placeholder && ratioPlaceholder !== null && ratioPlaceholder < 3) {
				fautifs.add((champ.name || champ.type) + ' placeholder ' + ratioPlaceholder.toFixed(1) + ':1');
			}

		});

		if(fautifs.size > 0) {
			problemes.push('saisie peu lisible : ' + [...fautifs].slice(0, 5).join(', '));
		}

	}

	/**
	 * Chevauchements anormaux : deux frères dans le flux dont les textes se
	 * recouvrent. La comparaison porte sur l'encre et non sur les boîtes — la
	 * boîte d'une pastille de prix en inline-block déborde couramment d'une
	 * douzaine de pixels sur la bande voisine sans que rien ne se superpose à
	 * l'écran. Les éléments positionnés sont écartés, un recouvrement y étant le
	 * plus souvent voulu (badge, pastille, voile).
	 */
	static rectangleTexte(element) {

		const plage = element.ownerDocument.createRange();

		plage.selectNodeContents(element);

		const rectangle = plage.getBoundingClientRect();

		plage.detach();

		return (rectangle.width > 0 && rectangle.height > 0) ? rectangle : element.getBoundingClientRect();

	}

	static controleChevauchements(doc, vue, problemes) {

		const paires = new Set();

		doc.qsa('main, header, .shop-product, .shop-block, .basket-flow', conteneur => {

			const enfants = [...conteneur.children].filter(enfant => {

				const style = vue.getComputedStyle(enfant);
				const boite = enfant.getBoundingClientRect();

				return (
					style.position === 'static' &&
					style.display !== 'none' &&
					style.float === 'none' &&
					boite.width > 0 &&
					boite.height > 0 &&
					enfant.innerText !== undefined &&
					enfant.innerText.trim() !== ''
				);

			});

			for(let i = 0; i < enfants.length; i++) {
				for(let j = i + 1; j < enfants.length; j++) {

					const a = this.rectangleTexte(enfants[i]);
					const b = this.rectangleTexte(enfants[j]);

					const largeur = Math.min(a.right, b.right) - Math.max(a.left, b.left);
					const hauteur = Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top);

					if(largeur > 4 && hauteur > 4) {
						paires.add(
							(String(enfants[i].className).split(' ')[0] || enfants[i].tagName.toLowerCase()) + ' × ' +
							(String(enfants[j].className).split(' ')[0] || enfants[j].tagName.toLowerCase())
						);
					}

				}
			}

		});

		if(paires.size > 0) {
			problemes.push('blocs qui se chevauchent : ' + [...paires].slice(0, 4).join(', '));
		}

	}

	static controleCartes(doc, vue, problemes) {

		const sortis = new Set();

		doc.qsa('.shop-product', carte => {

			const limites = carte.getBoundingClientRect();

			if(limites.width === 0) {
				return;
			}

			// L'ornement des thèmes déborde par construction : ruban, punaise,
			// adhésif. C'est son rôle, pas un défaut.
			carte.qsa('*:not(.shop-product-decor)', element => {

				const boite = element.getBoundingClientRect();

				if(boite.width > 0 && (boite.right > limites.right + 2 || boite.left < limites.left - 2)) {
					sortis.add(String(element.className).split(' ')[0]);
				}

			});

		});

		if(sortis.size > 0) {
			problemes.push('sort de la carte : ' + [...sortis].join(', '));
		}

	}

	static controleGabarit(cartes, vue, problemes) {

		const sansAire = new Set();
		let incoherent = null;

		for(const carte of cartes) {

			const style = vue.getComputedStyle(carte);
			const bandes = parseInt((style.gridRow.match(/span (\d+)/) || [0, 0])[1]);
			const aires = (style.gridTemplateAreas.match(/"/g) || []).length / 2;

			if(bandes !== aires) {
				incoherent = bandes + ' bandes pour ' + aires + ' aires nommées';
			}

			for(const enfant of carte.children) {

				const styleEnfant = vue.getComputedStyle(enfant);

				if(
					styleEnfant.position === 'static' &&
					styleEnfant.display !== 'none' &&
					styleEnfant.gridArea === 'auto / auto / auto / auto' &&
					enfant.getBoundingClientRect().width > 0
				) {
					sansAire.add(String(enfant.className).split(' ')[0]);
				}

			}

		}

		if(incoherent !== null) {
			problemes.push('gabarit incohérent : ' + incoherent);
		}

		if(sansAire.size > 0) {
			problemes.push('sans aire dans le gabarit : ' + [...sansAire].join(', '));
		}

	}

	static ecartAuBas(carte, selecteur) {

		const element = carte.querySelector(selecteur);

		if(element === null) {
			return null;
		}

		let haut = 0;
		let noeud = element;

		while(noeud !== null && noeud !== carte) {
			haut += noeud.offsetTop;
			noeud = noeud.offsetParent;
		}

		return carte.offsetHeight - haut - element.offsetHeight;

	}

	static disperse(valeurs) {

		return (valeurs.length > 1 && Math.max(...valeurs) - Math.min(...valeurs) > 2);

	}

	static controleAlignements(cartes, problemes) {

		const lignes = {};

		cartes.forEach(carte => {
			const cle = carte.offsetTop;
			lignes[cle] = lignes[cle] || [];
			lignes[cle].push(carte);
		});

		let prix = 0;
		let saisies = 0;
		let ecart = 0;

		for(const ligne of Object.values(lignes)) {

			if(ligne.length < 2) {
				continue;
			}

			const bas = ligne
				.map(carte => this.ecartAuBas(carte, '.shop-product-buy-price'))
				.filter(valeur => valeur !== null);

			const hauts = ligne
				.map(carte => this.ecartAuBas(carte, '.shop-product-number'))
				.filter(valeur => valeur !== null);

			if(this.disperse(bas)) {
				prix++;
				ecart = Math.max(ecart, Math.max(...bas) - Math.min(...bas));
			}

			if(this.disperse(hauts)) {
				saisies++;
			}

		}

		if(prix > 0) {
			problemes.push(prix + ' ligne(s) où les prix ne s\'alignent pas, jusqu\'à ' + ecart + ' px d\'écart');
		}

		if(saisies > 0) {
			problemes.push(saisies + ' ligne(s) où les sélecteurs ne s\'alignent pas');
		}

	}

	static controleMenu(doc, vue, viewport, problemes) {

		const menu = doc.querySelector('#shop-menu-list');

		if(menu === null) {
			problemes.push('le menu est absent alors qu\'il est demandé');
			return;
		}

		if(menu.getBoundingClientRect().right > viewport + 1) {
			problemes.push('le menu sort de l\'écran');
		}

		if(doc.querySelector('.shop-menu-search-input') === null) {
			problemes.push('la recherche est absente du menu');
		}

		if(vue.getComputedStyle(menu).flexDirection !== 'row') {
			problemes.push('le menu est en ' + vue.getComputedStyle(menu).flexDirection + ' au lieu de row');
		}

	}

}
