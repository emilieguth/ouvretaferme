/**
 * Le bourg de l'exercice : la trésorerie d'une structure en cochon tirelire, au milieu d'une place, et
 * autour d'elle les lieux d'où vient l'argent et où il part (les ventes, les charges, les
 * investissements, les associés, l'État, les salaires). Une pièce reçue roule du lieu qui la verse jusqu'à la place et
 * saute dans la fente du cochon ; une pièce versée tombe du bouchon sous son ventre et roule jusqu'à la pile de son
 * lieu (`TownCoins`). Le cochon grandit et rétrécit avec le solde. À l'est du plateau, le résultat se construit mois
 * par mois ; au nord, les achats réglés s'entassent sur un quai, un tas par famille ; au sud, le solde de la trésorerie
 * se déroule en ruban, semaine après semaine, devant l'étalage des ventes livrées, une pile de cageots par espèce ou
 * par produit. Deux rues de terre relient ces bords : un camion et un tracteur avec sa remorque y passent chaque mois,
 * le camion y déchargeant les achats réglés, et une camionnette le mois d'une vente livrée. Dix personnes au plus
 * tiennent ces lieux, chacune à son poste (`TownPeople`, dans `townPeople.js`).
 *
 * Le mouvement est une fonction du temps, jamais une simulation : un instant de l'exercice se rend
 * seul, ce qui fait marcher la barre des mois et la pause sans rien rejouer.
 *
 * Une seule scène vit à la fois. Elle se libère sur `navigation.sleep` : en navigation ajax, la page
 * suivante ne recharge pas le document, et un contexte WebGL oublié tiendrait la carte graphique.
 */
class TownScene {

	static current = null;

	// La durée d'un mois à l'écran, en secondes, à la vitesse ×1 : celle du POC, que la vitesse de lecture divise
	static MONTH = 20;

	// La clôture d'un exercice clos, jouée après la fin de son année, en secondes de lecture à la vitesse ×1 : un demi-mois,
	// comme au POC
	static CLOSING = 10;

	// Le compte courant des associés et les emprunts, dont l'étiquette des associés et celle de la banque disent le
	// solde : des racines de `TownSetting::BALANCES`, que la charge porte dans `balances` (`readDebt()`)
	static DEBT = '455';
	static LOAN = '16';

	// La racine dont un lieu dit le solde sous son montant, celles de la maquette du bourg (`trous.js`) : ce qui est dû
	// aux salariés et le capital (`readComplement()`). La subvention qui reste à amortir ne se dit que dans la fiche de
	// l'État : une ligne de plus allongeait son étiquette sur le champ voisin (décidé le 2026-10-31)
	static COMPLEMENTS = { staff: '421', associates: '101' };

	// L'attente entre la fin de la clôture et la montée de la carte du dernier jour, en millisecondes, celle du POC
	static LAST_DAY = 400;

	// Le temps que met le voile du premier jour à s'effacer, en mois : 0,6 s de la maquette, sur des mois de 10 s
	static VEIL = .06;

	// La durée la plus longue en secondes qu'une image peut faire avancer la lecture, fenêtre masquée comprise
	static FRAME_LONGEST = .1;

	// Le jour où part la scène quand les animations sont réduites, arrêtée, en mois depuis l'ouverture : celui du POC (`T = 65`
	// sur des mois de 10 s), au milieu de l'exercice
	static REDUCED_START = 6.5;

	// Le nombre de pièces que l'argent entré et sorti fait circuler dans l'exercice, d'où la valeur d'une pièce
	static COINS_PER_YEAR = 400;

	// L'allure d'une pièce qui roule entre le cochon et son lieu, en mètres par seconde (`VITESSE` de la maquette)
	static COIN_SPEED = 24;

	// Où une pièce quitte son chemin pour sauter dans la fente, en mètres du centre du cochon : hors de son corps à sa
	// taille pleine
	static COIN_NEAR = 11;

	// Une pièce en route se lit de loin : elle roule plus grosse que nature
	static COIN_ROAD = 1.9;

	// Le plateau, en mètres : l'emprise du bourg sur la prairie, ses bords ouest, est, nord et sud, et l'épaisseur des socles
	// posés de plain-pied avec l'herbe. Le cochon est à l'origine
	static PLATEAU = [-71, 81, -63, 71, 3];

	// Ses coins arrondis, au bord duquel s'arrêtent les arbres (`TownTrees.getRim()`) : leur rayon, et le nombre de cordes qui
	// dessinent chacun. Le bord vrai est celui des cordes
	static PLATEAU_CORNER = 14;
	static PLATEAU_CHORDS = 6;

	// La place du cochon, de terre claire : son centre et ses demi-axes, puis son contour, celui de la maquette du bourg
	// (`monde.js`) : une superellipse d'exposant PLAZA_ROUNDNESS, un rectangle aux angles très ronds, tracée sur PLAZA_POINTS
	// points
	static PLAZA = [-2.5, 8.5, 23, 20.5];
	static PLAZA_ROUNDNESS = 4;
	static PLAZA_POINTS = 96;

	// Les lieux, par la clé que leur donne la charge (`TownSetting::PLACE_*`) : le modèle cuit qui les montre, leur place sur
	// le plateau, leur cap, leur taille, l'ancre du modèle par où passent leurs pièces et la pile qui les compte. Les
	// places, les tailles et les piles sont celles de la maquette du bourg, où un bâtiment se pose agrandi pour tenir
	// face à son étiquette et au cochon, lui-même modelé à cette taille. Une pile se tient hors des trajets des
	// véhicules, son socle plein compris : le dépôt, la concession et les associés, dont la maquette posait la pile au
	// bord de celui du tracteur, l'ont plus loin. La banque et la malle des autres bordent la rue du nord, porte sur
	// elle, et leurs piles se tiennent au sud de la rue, côté place : le tracteur passe devant leur porte comme devant
	// celle de la concession, la malle un peu à l'ouest de la maquette pour laisser le parvis de la concession, et la
	// banque un peu en retrait du bord, que sa façade toucherait. Un lieu dont le modèle manque à la cuisson est un
	// bloc gris (`BLOCK`). Les salaires n'ont pas de place fixe : elle suit le champ (`getStaff()`), et qui lit les lieux passe par
	// `getPlaces()`
	static PLACES = {
		customers: { model: 'clients', at: [54, 14], turn: 0, scale: 1.5, door: 'client2', pile: [51.5, 28.4] },
		suppliers: { model: 'depot', at: [-53, -43], turn: 0, scale: 1.4, door: 'quai', pile: [-67, -16] },
		investments: { model: 'concession', at: [27, -45], turn: 0, scale: 1.4, door: 'sortie', pile: [28, -18] },
		associates: { model: 'associes', at: [64, -22], turn: 0, scale: 1.4, door: 'seuil', pile: [58, -7.5] },
		state: { model: 'etat', at: [-51, 57], turn: Math.PI / 2, scale: 1.4, door: 'parvis', pile: [-31.5, 66.5] },
		staff: { model: null, turn: 0, scale: 1, door: null },
		bank: { model: 'banque', at: [-15, -34.9], turn: 0, scale: 1.4, door: 'porte', pile: [-21, -17.5] },
		other: { model: 'malle', at: [12.3, -30.8], turn: 0, scale: 2.2, door: 'pile', pile: [18, -17.5] }
	};

	// Le lieu des salaires, placé comme dans la maquette du bourg : sans plan, à l'entrée du champ dessiné ; avec un plan, le
	// champ réel est à l'ouest du bourg, et le lieu se tient au milieu du parc qui prend la place du champ dessiné. Pour
	// chacun, la pile où arrivent ses pièces et le centre de son sol, en mètres depuis l'entrée du champ ou depuis sa place,
	// puis le rayon du sol, qui se clique sans se dessiner. Sans plan, le centre est à 2,5 m de l'entrée, et non à 4 m comme
	// dans la maquette : à l'échelle du champ du bourg, le sol n'y atteindrait aucune planche, alors qu'un clic sur le bout
	// d'une planche de la part commune doit ouvrir les salaires comme un clic sur le sol clair. Avec un plan, la fête des
	// salaires se tient à l'écart de la pile (`TownDecor.SPOTS`) et déborde du sol à l'ouest : `feast` est le rayon du sol
	// qui se clique sous elle, autour du milieu de la table et du barbecue, assez grand pour le cuisinier et le danseur
	static STAFF = {
		drawn: { pile: [6.5, 9.5], center: [2.5, 5] },
		park: { pile: [7, 3.5], center: [0, 2] },
		radius: 7,
		feast: 6
	};

	// Le bloc d'un lieu dont le modèle manque à la cuisson, celui de la maquette (`monde.js`) : sa largeur, sa profondeur et sa
	// hauteur, à l'échelle du lieu, puis celui de la banque et de la malle, qui ne se posent que sur certaines structures
	static BLOCK = [12, 10, 7];
	static SMALL_BLOCK = [4, 3, 3];

	// La couleur de ce qui tient la place d'un modèle absent de la cuisson, le gris de la palette des modèles, comme dans la
	// maquette : un bloc qui ne se confond avec rien du bourg, pour que le manque se voie
	static SPARE = '#8d9499';

	// Le cochon plein et ses bornes, ceux de la maquette : entre elles, sa taille suit la racine carrée du solde
	// rapporté au plus haut de l'exercice. Il se tourne de trois quarts vers la caméra de départ (`CAP_DU_COCHON` de la
	// maquette)
	static PIG_FULL = 1.08;
	static PIG_BOUNDS = [.4, 1.08];
	static PIG_TURN = -40 * Math.PI / 180;

	// Une pile de lieu : seize pièces par colonne, une colonne au centre, puis des couronnes de six et de douze
	static PILE_HEIGHT = 16;
	static PILE_STEP = 1.42;
	static COIN_THICKNESS = .24;

	// Le resserrement d'un socle de pile (`getDrum()`)
	static TIGHT = .4;
	static FULL = 20;

	// L'angle de la caméra, en degrés. Chaque vue fait tenir son sujet dans le cadre par son recul et ce qu'elle vise
	// (`getFraming()`), à l'angle de la maquette : le zoom de l'image reste à 1, et la perspective est celle qu'elle montre
	static FOV = 24;

	// Les deux vues, par l'angle d'où la caméra regarde, en degrés. Le départ, presque plein sud et plongeant à 35,5°, tient le
	// bourg, et le champ en sort par la gauche ; la vue d'ensemble tient le bourg et le champ depuis l'est, où les lieux
	// s'étagent : plongeant à 34°, l'angle de la maquette, trois points d'étiquette s'alignent et leurs portées se recouvrent
	static VIEWS = {
		start: { azimuth: 8, elevation: 35.5 },
		overview: { azimuth: 75, elevation: 34 }
	};

	// L'air que chaque vue laisse au bord du cadre, en pixels, en haut puis en bas : sa valeur pour un canevas de `MARGIN_HEIGHT`
	// de haut, réduite avec lui, et son plancher quand la barre de lecture est posée sur le canevas, pour la barre en bas et les
	// étiquettes du quai en haut. Sur les côtés, `MARGIN_SIDE`, plus à droite la fiche qui couvre le canevas
	static MARGINS = {
		start: { top: [195, 118], bottom: [165, 86] },
		overview: { top: [66, 66], bottom: [86, 86] }
	};
	static MARGIN_HEIGHT = 1083;
	static MARGIN_SIDE = 18;

	// En deçà de cette largeur de canevas, avec un plan, la fiche passe à gauche, sur le champ : se serrer à sa gauche
	// rapetissait le bourg, et la gauche du départ est au champ, qui ne porte aucune étiquette
	static SHEET_LEFT = 1300;

	// Sans plan, l'étalage tient la droite du bourg : de cette largeur de canevas à SHEET_LEFT, la fiche s'y resserre
	static SHEET_NARROW = 1100;

	// Une fiche ouverte à droite prend sa place dans le cadre, sa largeur et `SHEET_ROOM` pixels, comme à la maquette : la
	// scène se resserre à sa gauche plutôt que de passer dessous. Elle y glisse à la vitesse `SHEET_GLIDE`, comptée en secondes
	// comme celle d'une étiquette (`LABEL_GLIDE`) pour durer autant à toute cadence d'image : le quart de l'écart par image à
	// 60 images par seconde. Elle s'y pose d'un coup sous `SHEET_SNAP` pixels. Sur un canevas plus étroit que `SHEET_BESIDE`,
	// la fiche couvre la scène : il n'y a pas de place à lui laisser
	static SHEET_ROOM = 24;
	static SHEET_GLIDE = 17;
	static SHEET_SNAP = 2;
	static SHEET_BESIDE = 1100;

	// Sur un téléphone, le départ s'élargit au socle du résultat quand la clôture commence (`glideClosing()`), en une seconde
	// environ à toute cadence d'image, et s'y pose d'un coup sous `CLOSING_SNAP` de l'écart
	static CLOSING_GLIDE = 4;
	static CLOSING_SNAP = .01;

	// Ce qu'un pointeur peut bouger entre l'appui et le relâchement sans que le geste cesse d'être un clic, en pixels, comme
	// la maquette : au-delà, le glissé prend la caméra
	static CLICK = 5;

	// Ce que la frise garde de part et d'autre du nom de mois le plus long quand elle se resserre pour tenir entière, et ce
	// qu'elle peut déborder en restant entière, en pixels : SceneScroll ne pose ses flèches qu'au-delà d'un pixel
	static MONTH_MARGIN = 3;
	static MONTH_SLACK = 1;

	// La caméra se mène comme celle de la maquette (`camera.js`) : l'amorti du geste, le recul le plus court, en mètres, et
	// l'angle à la verticale, en degrés, sous lequel l'œil reste, donc jamais sous le sol. Le recul le plus court se compte
	// jusqu'au sol visé : devant un bâtiment, l'œil s'arrête avant, à son bord par le mur, plus haut par le toit (`TownStop`)
	static DAMPING = .12;
	static CLOSEST = 4;
	static TILT = 80;

	// La molette recule jusqu'à `FARTHEST` fois la vue d'ensemble, pas au-delà, et ce que la caméra vise reste au sol dans la
	// boite des coins de cette vue élargie de `BOUND` mètres : la scène ne se perd pas dans la prairie
	static FARTHEST = 1.5;
	static BOUND = 40;

	// Le plan proche de la caméra, en mètres : `floor` de près, celui de la maquette, qui laisse l'œil s'arrêter près d'un mur,
	// et `share` du recul au-delà. Un tampon de profondeur de 24 bits ne sépare que des surfaces à z² / (near × 2²⁴) l'une de
	// l'autre, soit 630 × z / 2²⁴ sous un mètre pour 630 de recul : 3 cm à 800 m, 4,5 cm à 1 200 m. Sous un plan
	// proche resté à 50 cm, la terre du bourg, à 7 cm de l'herbe, scintillerait dans la vue d'ensemble. Les deux centimètres
	// entre l'herbe et le dessus du socle du résultat tiennent dans un pas, d'où la prairie qui perd à égalité (`drawPlateau()`)
	static NEAR = { floor: .5, share: 1 / 630 };

	// L'écart gardé entre deux étiquettes, en pixels : à 4, deux cadres blancs voisins se lisaient comme un seul
	static LABEL_GAP = 8;

	// L'écart gardé entre une étiquette et le bord du canevas, en pixels, celui du POC
	static LABEL_EDGE = 6;

	// L'échelle commune des étiquettes du quai (`spreadPiles()`) : au plus celle où le nom d'une famille a la taille de celui
	// d'un lieu, 13 px contre 10. Le plancher tient `measureTags()`, qui divise par elle, loin de zéro et du négatif quand
	// deux tas se touchent à l'écran ; plus serrées, les étiquettes se retirent l'une devant l'autre
	static FAMILY_CEILING = 13 / 10;
	static FAMILY_FLOOR = .5;

	// L'échelle sous laquelle l'étiquette entière d'une famille ne se lit plus, son nom passant sous 9 px : le quai se replie
	// alors, chaque étiquette debout sur deux lignes, son nom court au-dessus de son montant. Repliée, elle ne grandit pas
	// au-delà de l'échelle 1, où elle monte déjà de la hauteur de son nom au-dessus de son tas
	static FAMILY_FOLD = .9;
	static FAMILY_FOLDED_CEILING = 1;

	// L'air gardé entre deux étiquettes du quai, et entre chacune et le dessus de son tas, en pixels, ceux du POC
	static FAMILY_AIR = 6;
	static PILE_AIR = 4;

	// Les crans où une étiquette cherche une place quand la sienne est prise, dans l'ordre où ils s'essaient : [de côté, en
	// hauteur], en parts de sa largeur et de sa hauteur plus `LABEL_GAP`. Ce sont ceux du POC pour un nom de lieu ou un
	// montant (`AU_LARGE`) : sans cran libre dans sa portée, elle s'efface
	static NOTCHES = [[0, -1], [0, 1], [0, -2], [.6, -1], [-.6, -1], [.6, 1], [-.6, 1], [0, 2], [0, -3], [1.05, 0], [-1.05, 0], [1.05, -2], [-1.05, -2], [0, 3], [0, -4], [1.05, -1], [-1.05, -1], [1.05, 1], [-1.05, 1], [1.6, 0], [-1.6, 0], [1.6, -2], [-1.6, -2], [1.05, 2], [-1.05, 2]];

	// Jusqu'où le point d'une étiquette sort de l'image avant qu'elle s'efface, en coordonnées de l'image, qui vont de -1 à
	// 1 d'un bord à l'autre, comme au POC
	static LABEL_BEYOND = 1.04;

	// Les formes d'une étiquette qui en a plusieurs (`shapes`), dans l'ordre où elles s'essaient : entière, puis son montant
	// seul, puis un point de `DOT` pixels de côté, qui dit qu'un lieu est là sans place pour son nom et ouvre sa fiche au clic.
	// Le point prend sa taille ici, que la feuille lit (`--town-scene-dot`)
	static WHOLE = 'whole';
	static SHORT = 'short';
	static POINT = 'point';
	static SHAPES = [TownScene.WHOLE, TownScene.SHORT, TownScene.POINT];
	static DOT = 12;

	// La portée d'une étiquette, en pas de cran vertical, sa hauteur plus `LABEL_GAP`, mesurée du centre d'un cran à sa
	// place : au-delà, une étiquette se lit comme la légende d'un voisin
	static LABEL_REACH = 2;

	// Sur un téléphone, la portée du nom d'un lieu ne dépasse pas cette part de la hauteur du canevas (`getReach()`) : le
	// texte y garde sa taille quand l'image rétrécit, et deux pas de cran y mèneraient un nom au quart de l'image, loin du
	// bâtiment qu'il nomme
	static LABEL_REACH_SHARE = .2;

	// Ce qui se pose sur le canevas et qu'aucune étiquette ne couvre : les fiches, la barre de lecture et sa borne quand elle
	// la surmonte, « Avatar » et « Vue d'ensemble », le plein écran, l'en-tête et la carte du dernier jour
	static OVERLAYS = '[data-town-sheet], .town-scene-bar, .town-scene-start-above .town-scene-start, .town-scene-tools, .town-scene-screen, .town-scene-head, .town-scene-lastday';

	// Ceux d'entre eux sous lesquels une plaque des frises ne passe pas : elle s'efface (`hidePlatesUnderBands()`)
	static BANDS = '.town-scene-bar, .town-scene-head';

	// Les bornes des réglages de l'adresse (`getAddress()`) : l'attente en millisecondes, la largeur et la hauteur du cadre en
	// pixels
	static ADDRESS = { wait: [0, 60000], width: [320, 3840], height: [240, 2160] };

	// Les gestes que `?sans` peut couper, par les noms de la maquette (`scenettes.js`) : ceux que le rayon du clic touche
	// (`getGestures()`), le saut du cochon, la tête des associés à leur fenêtre et le drapeau du palais en berne (`touch()`),
	// et le feu d'artifice de la clôture
	static SCENES = ['cochon', 'associes', 'drapeau', 'animaux', 'decor', 'pomme', 'foudre', 'montgolfiere', 'jongleur', 'brouette', 'feu', 'tracteur', 'serre', 'pieces'];

	/**
	 * Un format de montant à l'euro près, dans la langue de la page, qui écrit le signe moins typographique, U+2212, où Intl
	 * met le trait d'union (ETI-36), et l'espace insécable entre les milliers (`visibleThousands()`). Il garde la forme d'un
	 * `Intl.NumberFormat`, `format()`, la seule que lisent les montants de la scène.
	 */
	static getFormat(options = {}) {

		const format = new Intl.NumberFormat(document.documentElement.lang || 'fr', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0, ...options });

		return { format: value => visibleThousands(format.format(value)).replace('-', '\u2212') };

	}

	// Les huit coins d'un volume posé au sol, haut de `top` mètres
	static getBox(west, east, north, south, top) {
		return [west, east].flatMap(x => [north, south].flatMap(z => [0, top].map(y => [x, y, z])));
	}

	// La part de sa taille que garde le socle d'une pile de `count` cagettes ou pièces : au moins `TIGHT` sous une pile
	// basse, pour ne pas se lire comme une mare, et toute passé `FULL` (`piles.js` de la maquette)
	static getDrum(count) {
		return Math.min(1, Math.max(TownScene.TIGHT, TownScene.TIGHT + (1 - TownScene.TIGHT) * (count - 6) / (TownScene.FULL - 6)));
	}

	// D'où la caméra de la vue `view` regarde ce qu'elle vise, en vecteur de longueur 1 : l'angle de `VIEWS`
	static getDirection(THREE, view) {

		const { azimuth, elevation } = TownScene.VIEWS[view];
		const across = azimuth * Math.PI / 180;
		const down = elevation * Math.PI / 180;

		return new THREE.Vector3(Math.sin(across) * Math.cos(down), Math.sin(down), Math.cos(across) * Math.cos(down));

	}

	/**
	 * Le lieu des salaires, au format d'une entrée de `PLACES`, avec `at` au centre de son sol et `pile`, où ses pièces
	 * arrivent, en mètres du plateau. `drawnField` dit si le bourg montre le champ dessiné, c'est-à-dire si la charge n'a
	 * pas de plan : la structure n'en a pas, ou le lecteur n'a pas le droit de la production.
	 */
	static getStaff(drawnField) {

		const [placeX, placeZ] = TownField.PLACE;
		const [x, z] = drawnField ? [placeX + TownField.ENTRANCE[0], placeZ + TownField.ENTRANCE[1]] : [placeX, placeZ];
		const { pile: [pileX, pileZ], center: [centerX, centerZ] } = drawnField ? TownScene.STAFF.drawn : TownScene.STAFF.park;

		return { ...TownScene.PLACES.staff, at: [x + centerX, z + centerZ], pile: [x + pileX, z + pileZ] };

	}

	/**
	 * Le contour de la place du cochon, en points `[x, z]` du plateau.
	 */
	static getPlazaContour() {

		const [x, z, a, b] = TownScene.PLAZA;
		const bend = value => Math.sign(value) * Math.abs(value) ** (2 / TownScene.PLAZA_ROUNDNESS);

		return Array.from({ length: TownScene.PLAZA_POINTS }, (_, index) => {
			const angle = index / TownScene.PLAZA_POINTS * 2 * Math.PI;
			return [x + a * bend(Math.cos(angle)), z - b * bend(Math.sin(angle))];
		});

	}

	/**
	 * Les mois d'une paie, où des pièces sortent vers les salariés, et ceux d'un apport, où des pièces arrivent des associés,
	 * comptés depuis 0, que `TownPeople.plan()` lit. Comme pour `TownPurchases.isPaid()`, un mouvement qui ne fait pas une
	 * pièce ne fait sauter personne.
	 */
	static getOccasions(flows, count) {

		const [, paid] = flows.coins(TownPlaces.STAFF);
		const [contributed] = flows.coins(TownPlaces.ASSOCIATES);
		const months = Array.from({ length: count }, (_, month) => month);

		return { pay: months.filter(month => paid[month] > 0), contribution: months.filter(month => contributed[month] > 0) };

	}

	/**
	 * Les lieux de `PLACES`, celui des salaires posé selon `drawnField` (`getStaff()`).
	 */
	static getPlaces(drawnField) {
		return { ...TownScene.PLACES, staff: TownScene.getStaff(drawnField) };
	}

	/**
	 * Le bloc que pose le lieu `place` quand son modèle manque à la cuisson (`BLOCK`), avant son échelle.
	 */
	static getBlock(place) {
		return TownPlaces.OPTIONAL.includes(place) ? TownScene.SMALL_BLOCK : TownScene.BLOCK;
	}

	/**
	 * Chaque vue de `VIEWS` et ce qu'elle tient : le départ tient le bourg `town`, la vue d'ensemble y ajoute les coins du
	 * champ et de sa voie, `field`, et tient sans plan (`field` null) ce que tient le départ. Chacune a sa caméra, que
	 * chaque redimensionnement pose avec la cible et le recul de son cadre (`getFraming()`).
	 *
	 * Sur un téléphone, où la barre passe sous le canevas, ce que la vue tient est `phoneCorners`. Le bourg, deux fois plus
	 * large que profond, s'y règle sur la largeur d'un canevas presque carré : ses bâtiments n'y feraient que quelques pixels
	 * sous des étiquettes à la taille du texte. Le départ s'y resserre sur `plaza`, la place, le cochon et les lieux, et
	 * laisse l'étalage, le ruban du résultat et celui de la trésorerie à la vue d'ensemble, qui tient tout. Pendant la
	 * clôture, il s'élargit à `closing`, la place et le socle du résultat, où la carte des écritures se pose
	 * (`glideClosing()`). Sans `plaza`, le départ tient le bourg à toute forme d'écran.
	 */
	static getPoses(THREE, town, field, plaza = town, closing = plaza) {

		const overview = (field === null) ? town : [...town, ...field];
		const held = { start: { corners: town, phoneCorners: plaza, closingCorners: closing }, overview: { corners: overview, phoneCorners: overview, closingCorners: overview } };

		return Object.fromEntries(Object.entries(held).map(([view, { corners, phoneCorners, closingCorners }]) => [view, {
			corners,
			phoneCorners,
			closingCorners,
			eye: new THREE.PerspectiveCamera(TownScene.FOV),
			target: new THREE.Vector3(),
			position: new THREE.Vector3(),
			distance: 0
		}]));

	}

	// Où reste ce que la caméra vise : la boite des coins `corners` de la vue d'ensemble, élargie de `BOUND`
	static getBound(THREE, corners) {
		return new THREE.Box3().setFromPoints(corners.map(corner => new THREE.Vector3(...corner))).expandByScalar(TownScene.BOUND);
	}

	/**
	 * Le plus haut que des points du plateau montent à l'écran dans la pose `pose`, mise au cadre par `getFraming()`, en
	 * pixels depuis le haut d'un canevas haut de `height` pixels. `point` est un vecteur de travail.
	 */
	static getPoseTop(pose, points, height, point) {
		return Math.min(...points.map(corner => (1 - point.set(...corner).project(pose.eye).y) / 2 * height));
	}

	/**
	 * Le début et la fin de la brume quand l'œil est à `distance` mètres de ce qu'il vise, comme la maquette (`main.js`) : elle
	 * commence à `share` fois cette distance, jamais avant `near`, et s'épaissit sur `depth` mètres. La maquette l'arrêtait à
	 * 4 800 m, sous son plan lointain : la vue d'ensemble d'un grand champ recule au-delà, et c'est le plan lointain qui suit
	 * la brume (`setPoses()`).
	 */
	static getFog(distance) {

		const { share, near, depth } = TownScene.FOG;
		const start = Math.max(near, share * distance);

		return [start, start + depth];

	}

	// Le plan proche quand l'œil est à `distance` mètres de ce qu'il vise (`NEAR`)
	static getNear(distance) {
		return Math.max(TownScene.NEAR.floor, TownScene.NEAR.share * distance);
	}

	/**
	 * Si la fiche passe à gauche, sur le champ, pour un canevas large de `width` pixels : avec un plan seulement (`planned`),
	 * puisque sans plan, le champ dessiné est dans le bourg.
	 */
	static hasSheetLeft(planned, width) {
		return planned && width < TownScene.SHEET_LEFT;
	}

	static hasSheetNarrow(planned, width) {
		return planned === false && width >= TownScene.SHEET_NARROW && width < TownScene.SHEET_LEFT;
	}

	/**
	 * La largeur, en pixels, où chaque mois se resserre pour que la frise tienne entière dans `room` : le plus long des noms
	 * de mois, larges de `labels` à leur lettre, qui ne change pas, et MONTH_MARGIN de chaque côté. Null quand même ainsi les
	 * mois et les bornes qui les encadrent, larges de `marks`, ne tiennent pas : la frise défile.
	 */
	static getMonthFloor(room, labels, marks) {

		const floor = Math.max(...labels) + 2 * TownScene.MONTH_MARGIN;

		return (labels.length * floor + marks <= room + TownScene.MONTH_SLACK) ? floor : null;

	}

	/**
	 * Où s'arrête la fiche posée à gauche, en pixels depuis le haut du conteneur : SHEET_ABOVE au-dessus de l'étalage de la
	 * vue de départ, dont le haut est à `stallTop`. Null sans étalage. Aucune fiche ouverte n'y entre : la borne se pose avant
	 * la première.
	 */
	static getSheetBound(hasPiles, stallTop) {
		return hasPiles ? stallTop - TownScene.SHEET_ABOVE : null;
	}

	/**
	 * Où s'arrête la carte du dernier jour, de la même façon, à droite comme à gauche puisqu'elle reste en haut à gauche.
	 */
	static getLastDayBound(hasPiles, stallTop) {
		// SHEET_ABOVE est l'air que garde une fiche, pas l'étalage : la carte, qui ne se ferme pas, en prend la moitié, et la
		// moitié qui reste garde un trait de prairie entre elle et les piles, pour que l'étalage se lise comme un lieu à part
		return hasPiles ? stallTop - TownScene.SHEET_ABOVE / 2 : null;
	}

	/**
	 * Ce que la carte du dernier jour retire pour tenir dans `room` pixels, entière de `full` pixels dont `note` pour sa
	 * note : 0 rien, 1 sa note, 2 sa note puis le solde du 1er janvier. Au-delà, ses lignes défilent dans sa borne.
	 */
	static getLastDayCut(full, note, room) {

		if(full <= room) {
			return 0;
		} else if(full - note <= room) {
			return 1;
		} else {
			return 2;
		}

	}

	/**
	 * Les marges de la vue `view` sur un canevas haut de `height` pixels, en pixels, `{ top, bottom, left, right }` : `side`
	 * est la place que la fiche ouverte prend à droite (`glideSheet()`), `above` ce que l'en-tête couvre en haut. Leurs
	 * planchers ne valent que pour la barre posée sur le canevas (`overlaid`) : sur un téléphone, ils prendraient les deux
	 * tiers d'un plateau de 16rem.
	 */
	static getMargins(view, height, overlaid, side, above = 0) {

		const air = Math.min(1, height / TownScene.MARGIN_HEIGHT);
		const { top: [topAir, topFloor], bottom: [bottomAir, bottomFloor] } = TownScene.MARGINS[view];

		return {
			top: Math.max(topAir * air, overlaid ? topFloor : 0, above),
			bottom: Math.max(bottomAir * air, overlaid ? bottomFloor : 0),
			left: TownScene.MARGIN_SIDE,
			right: TownScene.MARGIN_SIDE + side
		};

	}

	/**
	 * Ce que la vue `view` vise et d'où elle le regarde pour poser les coins `corners` dans ce que le canevas de `width` ×
	 * `height` pixels laisse libre, `margins` en pixels, `{ top, bottom, left, right }`, comme la maquette (`cadrer()`,
	 * `camera.js`) : l'œil garde l'angle de la vue et recule du moins qu'il peut. Rend `{ target, position, distance }` et
	 * pose `eye` à ce cadre. Celle du départ laisse `room` pixels libres à droite des coins quand ils tiennent sans reculer
	 * davantage.
	 *
	 * Dans le repère de l'œil, un coin s'écarte de l'axe de `x` sur la largeur et s'en éloigne de `z` : il se voit tant que `x`
	 * reste sous `z` fois la tangente du demi-angle qu'il reste de ce côté une fois la marge ôtée. Sur chaque axe, le recul
	 * que demandent les coins est convexe en la place de l'axe, et son minimum se trouve par dichotomie entre les coins
	 * extrêmes. La cible est le point de l'axe qui touche le sol, et le recul de la vue, la distance jusqu'à elle.
	 */
	static getFraming(THREE, eye, view, corners, { width, height }, { top, bottom, left, right }, room = 0) {

		const forward = TownScene.getDirection(THREE, view).negate();
		const across = new THREE.Vector3().crossVectors(forward, eye.up).normalize();
		const up = new THREE.Vector3().crossVectors(across, forward);

		const points = corners.map(corner => new THREE.Vector3(...corner));
		const depths = points.map(point => point.dot(forward));

		// La tangente du demi-angle par pixel, la même sur les deux axes puisque l'image n'est pas déformée
		const tangent = Math.tan(TownScene.FOV * Math.PI / 360) / (height / 2);

		// La place de l'axe sur `axis` et le recul qu'elle demande, quand l'image laisse `below` pixels libres du côté négatif
		// et `above` du côté positif, depuis son milieu. Le recul se cherche à chaque image où la fiche glisse : une boucle
		// plutôt que des tableaux, qui en feraient des centaines par cadre
		const recede = (axis, below, above) => {

			const offsets = points.map(point => point.dot(axis));
			const [negative, positive] = [tangent * below, tangent * above];

			const need = center => {

				let most = -Infinity;

				for(let index = 0; index < offsets.length; index++) {
					const gap = offsets[index] - center;
					most = Math.max(most, ((gap > 0) ? gap / positive : -gap / negative) - depths[index]);
				}

				return most;

			};

			let [low, high] = [Math.min(...offsets), Math.max(...offsets)];

			// Cinquante tiers, comme la maquette : l'intervalle n'est plus que le milliardième de la boite
			for(let step = 0; step < 50; step++) {

				const [first, second] = [low + (high - low) / 3, high - (high - low) / 3];

				if(need(first) < need(second)) {
					high = second;
				} else {
					low = first;
				}

			}

			return [(low + high) / 2, need((low + high) / 2)];

		};

		const [y, vertical] = recede(up, height / 2 - bottom, height / 2 - top);

		const fit = margin => {
			const [x, horizontal] = recede(across, width / 2 - left, width / 2 - margin);
			return { x, distance: Math.max(horizontal, vertical) };
		};

		// L'air qu'un cadre laisse à gauche et à droite des coins, en pixels
		const getAir = ({ x, distance }) => {
			const shown = points.map((point, index) => (point.dot(across) - x) / ((depths[index] + distance) * tangent));
			return [width / 2 - left + Math.min(...shown), width / 2 - right - Math.max(...shown)];
		};

		// La place de la pastille se prend dans l'air que la hauteur laisse sur les côtés, et le cadre qui la laisse déjà ne
		// bouge pas. Si elle ne tient pas dans cet air, ou demande de reculer, elle n'est pas gardée : le bourg reste où il est,
		// et la pastille qui n'a pas la place s'efface
		const tight = fit(right);
		const [leftAir, rightAir] = getAir(tight);
		const roomy = (rightAir >= room || leftAir + rightAir < room) ? tight : fit(right + room);
		const { x, distance } = (roomy.distance > tight.distance) ? tight : roomy;

		const position = new THREE.Vector3().addScaledVector(across, x).addScaledVector(up, y).addScaledVector(forward, -distance);
		const ground = -position.y / forward.y;
		const target = position.clone().addScaledVector(forward, ground);

		eye.aspect = width / height;
		eye.position.copy(position);
		eye.lookAt(target);
		eye.updateProjectionMatrix();
		eye.updateMatrixWorld();

		return { target, position, distance: ground };

	}

	// En cours d'exercice, une plaque de l'étalage arrondit son montant à tant d'euros
	static SALE_ROUND = 100;

	// L'écart en pixels entre une étiquette qui se tient à côté de son bâtiment et le bord droit de celui-ci, et celui de
	// l'étiquette du résultat à son socle
	static BESIDE = 8;
	static BESIDE_RESULT = 4;

	// L'air en pixels que la fiche posée à gauche garde au-dessus de l'étalage, à la vue de départ. La hauteur sous laquelle
	// elle ne descend pas, quand l'étalage monte haut dans l'image, est dans town.css
	static SHEET_ABOVE = 12;

	// La vitesse à laquelle une étiquette glisse vers sa nouvelle place : elle en fait les deux tiers en un dixième de seconde
	static LABEL_GLIDE = 11;

	// La durée en secondes de chaque moitié du fondu d'une étiquette qui change de place sans glisser
	static LABEL_FADE = .15;

	// Les clés de fiche (`TownSheet`) qu'aucun lieu ne porte. Le résultat, les produits et les charges ont la leur par mois,
	// `result:<mois>`, `income:<mois>` et `expense:<mois>`, la trésorerie aussi, `treasury:<mois>`, et un lieu suivi par le
	// ruban du sud dans un mois, `month:<lieu>:<mois>`
	static RESULT = 'result';
	static INCOME = 'income';
	static EXPENSE = 'expense';
	static TREASURY = 'treasury';
	static PLACE_MONTH = 'month';

	// Celle du quai des achats. La fiche d'une famille s'ouvre sous `TownQuay.getKey()`
	static QUAY = 'quay';

	// Celle de l'étalage des ventes. La fiche d'une pile s'ouvre sous `TownStall.getKey()`
	static STALL = 'stall';

	// Celle des socles des deux frises, l'exercice entier ; celle du fanion du plus bas, sa plaque et son poteau ; celle de
	// la présidente, et celle de la remorque, qui livre les investissements
	static YEAR = 'year';
	static LOWEST = 'lowest';
	static PRESIDENT = 'president';
	static TRAILER = 'trailer';

	// Celle d'un convoi, ses pièces et son étiquette, `convoy:<racine>` : l'usure (68) ou la quote-part de subvention (747)
	static CONVOY = 'convoy';
	// Le cochon a la fiche de la trésorerie de l'exercice, et sa clé le choisit, sous l'étoile : le ruban du sud suit alors
	// la trésorerie (`choose()`)
	static PIG = 'pig';

	// Le voile clair d'un élément des frises ou d'une pile survolé, celui de la maquette (`bilan.js`), et ce qu'il déborde de
	// l'élément, en mètres
	static HOVER = { color: '#ffffff', opacity: .34, margin: .5 };

	// Les couleurs du sol, celles de la palette des modèles (`base/scene/model/helpers.js`)
	static GRASS = '#8fbf72';
	static EARTH = '#9a6b48';
	static PATH = '#dccfae';

	// La prairie va jusqu'à l'horizon, où la brume la fond dans le ciel. La brume suit le recul de l'œil (`getFog()`), aux
	// bornes de la maquette, et le plan lointain de la caméra s'arrête où elle est pleine, au plus grand recul (`setPoses()`)
	static FOG = { share: 1.5, near: 700, depth: 2400 };

	// Le soleil de la maquette vise (14 ; 0 ; 8) dans son repère (`saisons.js`), le bourg décalé de (−1 ; +9) : les ombres
	// partent vers l'arrière et vers l'est, et l'étalage du sud reste au clair. La saison le place (`TownSeason.light()`)
	static SUN_TARGET = [13, 0, 17];

	// La carte d'ombres de la maquette : un carré de texels de MAP de côté, que le matériel peut borner, et le cadre de la
	// caméra d'ombre autour de la cible, en mètres. Un texel fait ainsi six centimètres : en deçà de `bias`, les murs clairs se
	// rayent de leur propre ombre ; au-delà de `normalBias`, l'ombre d'un tronc se détache de son pied. Avec un plan,
	// l'ombre s'étend au champ, à `margin` mètres autour de ses zones et sur `height` mètres de haut, la caméra d'ombre de
	// `margin` mètres devant et derrière eux, et le soleil recule de `back` fois sa distance le long de son rayon pour que le
	// champ, de son côté, tienne devant lui
	static SHADOW = { map: 4096, left: -125, right: 125, top: 120, bottom: -120, near: 20, far: 460, bias: -.002, normalBias: .03, margin: 10, height: 12, back: 2.5 };

	/**
	 * Lit les réglages de l'adresse `search`, ceux de la maquette : `?t` l'instant de départ, en secondes de lecture de 0 à
	 * `end`, `?pause` la lecture arrêtée, `?vitesse` la vitesse, que la barre ne retient que si elle la propose
	 * (`bindPlayer()`), `?large` la vue d'ensemble, `?mesure` le compteur d'images, `?attente` l'écran d'attente gardé
	 * tant de millisecondes après la première image, `?sans` les gestes coupés, parmi `SCENES`, `?largeur` et `?hauteur` le
	 * cadre de la scène, en pixels. Un réglage faux ou hors de ses bornes est celui de la scène sans adresse.
	 */
	static getAddress(search, end) {

		const parameters = new URLSearchParams(search);

		const read = (name, [low, high]) => {

			const value = parameters.get(name);
			const number = (value === null || value.trim() === '') ? NaN : Number(value);

			return (number >= low && number <= high) ? number : null;

		};

		const width = read('largeur', TownScene.ADDRESS.width);
		const height = read('hauteur', TownScene.ADDRESS.height);

		return {
			time: read('t', [0, end]),
			paused: parameters.has('pause'),
			speed: read('vitesse', [0, Infinity]),
			overview: parameters.has('large'),
			measure: parameters.has('mesure'),
			wait: read('attente', TownScene.ADDRESS.wait) ?? 0,
			without: new Set((parameters.get('sans') ?? '').split(',').filter(name => TownScene.SCENES.includes(name))),
			width: (width === null) ? null : Math.round(width),
			height: (height === null) ? null : Math.round(height)
		};

	}

	/**
	 * Appelée par `onrender` : une exception levée ici ferait tomber les `onrender` suivants de la page,
	 * d'où une chaîne de promesse dès la première instruction, dont le rejet s'affiche par le bandeau
	 * d'erreur du cadriciel.
	 */
	static start(container) {

		TownScene.stop();

		const scene = new TownScene(container);
		TownScene.current = scene;

		Promise.resolve()
			.then(() => scene.open())
			.catch(error => {

				// Une scène fermée par une navigation pendant son chargement ne parle plus : la page a changé
				if(scene.closed) {
					return;
				}

				scene.close();
				TownScene.current = null;

				scene.wait.remove();

				console.error(error);
				Lime.Alert.showStaticError(container.dataset.error);

			});

	}

	static stop() {

		if(TownScene.current !== null) {
			TownScene.current.close();
			TownScene.current = null;
		}

	}

	constructor(container) {

		this.container = container;
		this.monthsRow = container.qs('.town-scene-months');
		this.wait = container.qs('.town-scene-wait');
		this.closed = false;

		// Le voile du premier jour, retiré au montage sous `prefers-reduced-motion`, et l'opacité qu'il a reçue
		this.veil = container.qs('.town-scene-veil');
		this.veilOpacity = null;

		this.payload = JSON.parse(container.dataset.town);

		this.texts = JSON.parse(container.dataset.texts);

		// L'en-tête dit l'exercice, et `showMonth()` y écrit le mois montré : rempli dès ici, il a sa hauteur au premier cadrage
		this.head = container.qs('.town-scene-head');
		this.head.qs('[data-town-head="year"]').textContent = this.texts.head.year;
		this.head.qs('[data-town-head="month"]').textContent = this.texts.head.months[0];

		// Sa hauteur à la dernière mesure de la scène (`resize()`), que l'observateur compare à la sienne
		this.headHeight = null;

		// Seul un exercice clos a une clôture, que la charge dit par sa clé `closing` (`TownLib::getPayload()`). Pendant elle,
		// l'en-tête dit sa date au lieu du mois
		this.closes = (this.payload.closing !== undefined);
		this.headClosing = false;

		// La saison du plan que l'en-tête nomme, null quand le champ n'en montre aucun
		this.headSeason = null;

		// La carte du dernier jour, que la page ne pose que pour un exercice clos, puis le moment où la lecture est arrivée au
		// bout de la clôture, d'où elle se montre
		this.lastDayCard = container.qs('.town-scene-lastday');
		this.endedAt = null;
		this.lastDayShown = false;

		// Si la carte s'est mesurée depuis la dernière taille de la scène : cachée, elle n'a pas de hauteur
		this.lastDayFitted = false;

		this.treasury = new TownTreasury(this.payload.treasury, TownScene.MONTH, TownScene.COINS_PER_YEAR, this.payload.places);
		this.flows = new TownFlows(this.payload.places, this.treasury, this.payload.balances);
		this.ledger = new TownLedger(this.payload.places, this.payload.balances, TownScene.MONTH, this.treasury.months);
		this.result = new TownResult(this.payload.result, TownScene.MONTH);
		this.purchases = new TownPurchases(this.payload.places[TownPurchases.PLACE] ?? [], this.treasury);

		// La charge ne porte les ventes livrées que pour qui a le droit de les analyser, et s'il y en a (`TownLib::getPayload()`)
		this.sales = new TownSales(this.payload.sales ?? null, this.treasury);

		// Le champ se range en deux bandes de part et d'autre de sa route une fois pour toutes, la bande sud à l'ouest de
		// l'étalage : le cadre et le montage lisent le même champ
		this.stallMiddle = null;

		if(this.payload.plan !== undefined) {
			({ plans: this.payload.plan, middle: this.stallMiddle } = TownStall.getField(this.payload.plan, this.sales));
		}

		// La clé de la fiche ouverte (`TownSheet`), null sans fiche
		this.place = null;

		// L'étiquette du lieu choisi, un lieu ou le cochon, que l'étoile désigne et dont le ruban du sud suit le lieu
		// (`choose()`) : le cochon dès que la scène est montée
		this.starLabel = null;

		// Ce que la souris survole : le point du canevas où elle est, que la prochaine image résout, puis ce qu'il vise
		// (`hover()`), undefined tant que rien n'a été visé
		this.hovered = undefined;
		this.hoverPoint = null;
		this.hoverLabel = undefined;

		// La clé de chaque étiquette de la scène, que l'appui et le survol lisent (`getLabelKey()`), posée par `bind()`
		this.labelled = new Map();

		// Le jeu de l'étalage qu'on regarde, espèces ou produits
		this.set = this.sales.getOpeningSet();

		// Sans plan dans la charge, parce que la structure n'en a pas ou que le lecteur n'a pas le droit de la production, le
		// champ dessiné de la paire du bourg se pose sur le plateau, et le lieu des salaires se tient à son entrée (`getStaff()`)
		this.drawnField = (this.payload.plan === undefined);
		this.champ = null;
		this.fieldBox = null;
		this.drawnCorners = null;
		this.outline = null;

		// Les véhicules, les plants de l'étalage et le champ se chargent après la première image, une fois
		this.loaded = false;
		this.field = null;
		this.stock = null;
		this.scroll = null;
		this.pointer = null;
		// La clé de l'étiquette où l'appui est tombé, TownScene.PIG pour celle du cochon, TownScene.RESULT pour celle du
		// résultat, null pour une étiquette sans clé, undefined pour un appui dans la scène
		this.pressed = undefined;
		this.spreadAt = null;

		// Ce que les étiquettes évitent en plus des lettres et du véhicule garé (`addObstacles()`), et ce que les fiches,
		// la barre et les boutons couvrent du canevas, relu en tête d'image quand l'un d'eux a changé (`readOverlays()`)
		this.obstacleSources = [];
		// Ce que la scène protège, tel que la dernière pose des étiquettes l'a lu (`spread()`) : les bulles, posées juste après
		// sur la même image, le relisent plutôt que de refaire la boite de chaque convive (`getBubbleBoxes()`)
		this.guardedBoxes = [];
		this.overlays = [];
		this.bands = [];
		this.obstaclesStale = true;

		// Ce que longe le vol de la montgolfière, et s'il attend le quai (`traceFlight()`), puis l'étiquette des écritures du
		// 31 décembre qu'il évite, telle que le vol l'a prise en compte
		this.flightBands = { head: null, card: null, tools: null };
		this.flightStale = false;
		this.flightCover = null;

		// Le vol où la montgolfière se replie, que la carte des écritures ne cache jamais en entier (`TownBalloon.getFallbackSteps()`)
		this.flightSteps = [];

		// Les boutons du conteneur survivent à la scène : close() leur retire ce qui la retiendrait
		this.listeners = new AbortController();

		this.renderer = null;
		this.labels = null;
		this.familyScale = 1;
		this.controls = null;
		this.observer = null;
		this.disposables = [];

		// La vitesse de lecture (`bindPlayer()`). Les deux vues (`TownScene.VIEWS`), celle que la caméra tient, null dès qu'un
		// geste l'a prise (`release()`), la taille du canevas où son cadre se pose, la borne de ce qu'elle vise et la prairie,
		// que le cadre étend
		this.speed = null;
		this.poses = null;
		this.held = 'start';
		this.size = null;
		this.bound = null;

		// Vrai quand la barre de lecture passe sous le canevas au lieu de s'y poser, comme sur un téléphone : les vues s'y
		// resserrent (`setPoses()`) et la portée du nom d'un lieu s'y borne au canevas (`getReach()`)
		this.phone = false;

		// Le rapport de la lettre d'une famille entière à celle de sa forme repliée, lu dans town.css (`resize()`)
		this.foldedYield = 1;
		// La part du chemin que le départ du téléphone a faite vers son cadre de clôture, de 0 à 1 (`glideClosing()`)
		this.widening = 0;
		this.shift = null;
		this.grass = null;

		// La largeur de chaque fiche ouverte, que l'observateur du canevas rapporte, et la place qu'elles prennent à droite du
		// cadre, qui y glisse (`glideSheet()`)
		this.sheetWidths = new Map();
		this.sheetRoom = 0;

		// Le jour que la frise montre rempli (`showProgress()`)
		this.progress = null;

		// Si un jour choisi à la main a levé le voile du premier jour (`showVeil()`)
		this.veilLifted = false;

		this.address = TownScene.getAddress(location.search, this.getEnd());

		if(this.address.width !== null) {
			container.style.width = this.address.width +'px';
		}

		if(this.address.height !== null) {
			container.style.height = this.address.height +'px';
		}

		if(this.address.overview) {
			this.held = 'overview';
		}

		this.playing = (matchMedia('(prefers-reduced-motion: reduce)').matches === false && this.address.paused === false);
		this.time = this.address.time ?? (this.playing ? 0 : Math.min(TownScene.REDUCED_START * TownScene.MONTH, this.getEnd()));
		this.last = null;
		this.month = -1;

		// Le compteur de `?mesure` : les images depuis le dernier relevé, et son instant
		this.measured = { frames: 0, since: null };

		// Si la scène est montée, et le mois choisi dans la frise avant qu'elle le soit, que draw() montre ensuite : la frise
		// vient de la page et se clique pendant le chargement
		this.drawn = false;
		this.chosenMonth = null;

		this.format = TownScene.getFormat();

		// Ce qu'un lieu a apporté ou couté à la trésorerie se lit à son signe
		this.signed = TownScene.getFormat({ signDisplay: 'exceptZero' });

		this.sheets = new TownSheet({ payload: this.payload, texts: this.texts, format: this.format, signed: this.signed, treasury: this.treasury, flows: this.flows, result: this.result, purchases: this.purchases, sales: this.sales });

		// La remorque, une fois montée, quand l'exercice livre un investissement qu'elle porte (`TownSheet.getTrailer()`)
		this.trailers = [];

	}

	open() {

		const target = this.container.qs('#town-scene-canvas');
		const signal = this.listeners.signal;

		this.container.qsa('[data-town-month]', button => button.addEventListener('click', () => this.chooseMonth(Number(button.dataset.townMonth)), { signal }));
		this.container.qsa('[data-town-start]', button => button.addEventListener('click', () => this.chooseMonth(-1), { signal }));
		this.container.qsa('[data-town-end]', button => button.addEventListener('click', () => this.chooseMonth(this.treasury.months), { signal }));

		// load() apporte three et le monteur d'un modèle, loadBake() la paire cuite du bourg, loadStage() le calendrier, d'où se
		// datent les semaines de la récolte que la camionnette emporte. La paire commune, d'où viennent les véhicules, attend
		// la première image (`frame()`)
		return Promise.all([SceneLoader.load(target), SceneLoader.loadBake(target, 'town'), SceneLoader.loadStage(target)])
			.then(([three, baked, stage]) => {

				// La page a pu changer pendant le chargement
				if(this.closed) {
					return;
				}

				this.draw(three, baked, target, stage);

			});

	}

	draw({ THREE, addons, sceneBuildModel }, baked, target, stage) {

		this.renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
		this.renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
		this.renderer.shadowMap.enabled = true;
		this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
		// Chaque ruban s'arrête à un plan que seule sa matière porte
		this.renderer.localClippingEnabled = true;
		target.append(this.renderer.domElement);

		this.labels = new addons.CSS2DRenderer();
		this.labels.domElement.classList.add('town-scene-labels');
		this.labels.domElement.style.setProperty('--town-scene-dot', TownScene.DOT +'px');
		target.append(this.labels.domElement);

		this.scene = new THREE.Scene();

		// La prairie se fond dans le ciel à l'horizon : la saison donne à la brume la teinte du ciel (`TownSeason.light()`), et
		// chaque image ses bornes, sur le recul de l'œil (`followCamera()`)
		this.scene.fog = new THREE.Fog(0xcfe6f2);

		// Les quatre marches du toon des modèles, celles de la scène du plan
		const ramp = new THREE.DataTexture(new Uint8Array([105, 165, 215, 255]), 4, 1, THREE.RedFormat);
		ramp.minFilter = ramp.magFilter = THREE.NearestFilter;
		ramp.needsUpdate = true;
		this.disposables.push(ramp);

		// Les plants de l'étalage, montés plus tard par le socle des cultures, prennent les mêmes marches
		this.ramp = ramp;

		const materials = new Map();
		const planes = [];

		// Une matière par couleur, une autre par couleur et par plan de coupe, le ruban du résultat a le sien, celui de la
		// trésorerie aussi, et une autre par couleur pour ce qui brille, les pièces (`TownCoins.GLOW`, seul éclat du bourg : la clé
		// ne nomme pas l'éclat, un second en voudrait un nom)
		const material = (color, plane = null, glow = null) => {

			if(plane !== null && planes.includes(plane) === false) {
				planes.push(plane);
			}

			const key = color + ((plane === null) ? '' : ':cut'+ planes.indexOf(plane)) + ((glow === null) ? '' : ':glow');

			if(materials.has(key) === false) {

				const created = new THREE.MeshToonMaterial({ color: new THREE.Color(color.startsWith('#') ? color : '#'+ color), gradientMap: ramp, ...glow });

				// Un volume coupé laisse voir son dedans : ses deux faces se dessinent. Sa passe d'ombre est coupée aussi, sans quoi
				// le ruban porterait au sol l'ombre de toute l'année devant sa tête
				if(plane !== null) {
					created.clippingPlanes = [plane];
					created.clipShadows = true;
					created.side = THREE.DoubleSide;
				}

				materials.set(key, created);
				this.disposables.push(created);

			}

			return materials.get(key);

		};

		this.drawLights(THREE);
		this.drawPlateau(THREE, material);

		// Un modèle au contrat de `sceneBuildModel()`, ou null quand la cuisson ne le porte pas
		const build = slug => Object.hasOwn(baked.index.models, slug) ? sceneBuildModel(THREE, baked, slug) : null;

		// Sous `prefers-reduced-motion`, aucun passage n'est planifié : lancer la lecture à la main fait défiler les mois, pas
		// rouler un véhicule. Un clic ne fait alors ni sauter le cochon ni bouger un animal, et la scène se resserre d'un coup
		// devant une fiche (`glideSheet()`)
		const isMoving = (matchMedia('(prefers-reduced-motion: reduce)').matches === false);
		this.moving = isMoving;

		// Rien ne se fond sans mouvement : le voile du premier jour n'a pas lieu d'être
		if(isMoving === false) {
			this.veil.remove();
			this.veil = null;
		}

		// Le cochon porte les ancres `fente` (où les pièces entrent) et `bouchon` (d'où elles sortent), et sa queue est la pièce
		// `girouette`, articulée sur `pivots.girouette`. La pièce n'a ni ancre ni os
		const pig = build('tresorerie');

		this.pig = new TownPiggyBank(THREE, addons, pig, baked.index.models.tresorerie.box, material, this.texts.pig, isMoving);

		this.pig.root.rotation.y = TownScene.PIG_TURN;
		// Il se tient sur la terre de la place
		this.pig.root.position.y = TownRoads.HEIGHT;
		// Cliqué, il saute et se choisit, et la fiche ouverte se ferme (`touch()`)
		this.pig.root.userData.place = TownScene.PIG;
		this.scene.add(this.pig.root);

		// Le champ dessiné, dont l'emprise est celle que les arbres laissent libre
		this.champ = this.drawnField ? build(TownField.MODEL) : null;
		this.fieldBox = (this.champ === null) ? null : TownField.getDrawnBox(THREE, this.champ);
		this.drawnCorners = (this.fieldBox === null) ? null : TownScene.getBox(this.fieldBox[0], this.fieldBox[2], this.fieldBox[1], this.fieldBox[3], 0);

		// L'enveloppe du vrai champ, null sans plan tracé : elle seule fait exister sa route sur le plateau, son véhicule et le
		// chemin qui y mène (`TownField`)
		const planned = (this.drawnField === false);
		this.outline = planned ? TownField.getOutline(this.payload.plan) : null;

		// L'étalage se pose devant le champ, sans plan contre l'ouest du plateau ; le ruban de la trésorerie court sur sa ligne,
		// que le quai suit au nord. Elle se calcule une fois par scène : elle dépend du champ de la structure
		const middle = this.stallMiddle;
		this.line = TownTreasuryCurve.getLine(this.outline, (middle === null) ? [] : TownStall.getBand(this.sales, middle));

		const hasPlan = (this.outline !== null);

		this.roads = new TownRoads(this.sales, hasPlan, this.drawnField);

		// Les murs des bâtiments, leur matière à part
		this.walls = new TownWalls(THREE, ramp);
		this.disposables.push(this.walls);

		this.places = new TownPlaces(THREE, addons, build, material, this.flows, this.texts.places, this.drawnField, this.roads.parts, this.walls);
		this.wind = new TownWind(this.places.wind, isMoving);

		// L'œil n'entre dans aucun bâtiment
		this.stop = new TownStop(THREE, this.walls);
		this.scene.add(this.places.root);
		this.disposables.push(this.places);

		// Sans mouvement, la porte des associés reste fermée, comme les associés restent à leur poste
		this.gates = isMoving ? TownPlaces.getGates(this.flows, TownScene.MONTH) : [];

		const piece = build('piece');

		this.curve = new TownResultCurve(THREE, addons, material, this.result, this.texts.result.since, this.texts.result.year, planned);
		this.curve.drawPlates(THREE, material, { months: this.texts.monthsShort, title: this.texts.result.title, zero: this.format.format(0) }, piece);
		this.scene.add(this.curve.root);

		// Les départs de la maquette (`trous.js`)
		const { investments, state } = this.places.places;

		this.convoys = new TownConvoys(THREE, {
			geometry: piece.parts[0].geometry,
			material,
			balances: this.payload.balances,
			coin: this.treasury.coin,
			monthLength: TownScene.MONTH,
			from: { '68': investments.door, '747': state.pile },
			to: (month, sign, target) => this.curve.getBarTop(month, sign, target)
		});
		this.scene.add(this.convoys.root);
		this.disposables.push(this.convoys);

		for(const { root, mesh } of this.convoys.convoys) {
			mesh.userData.place = TownScene.CONVOY +':'+ root;
		}

		const convoyLabels = new Map(this.convoys.convoys.map(({ root, amount }) => {

			const sign = TownConvoys.ROOTS[root].sign;
			const element = document.createElement('div');
			element.className = 'town-scene-label town-scene-label-still town-scene-place '+ ((sign > 0) ? 'town-scene-positive' : 'town-scene-negative');
			element.innerHTML = '<b></b><small></small>';
			element.firstChild.textContent = this.signed.format(this.amount(sign * amount));
			element.lastChild.textContent = this.texts.convoys[root];
			// CSS2DRenderer la montre avant que spread() l'ait mesurée
			element.style.opacity = 0;

			const label = new addons.CSS2DObject(element);
			this.scene.add(label);

			return [root, [label, element]];

		}));

		// La carte des écritures du dernier jour, pour un exercice clos dont une écriture de ce jour pèse sur le résultat
		const closingLines = this.closes ? TownClosingCard.getLines(this.result.getLastDay()) : [];

		const closingResult = { name: this.texts.result.year, amounts: [this.result.getBeforeLastDay(), this.result.getClosing().result].map(value => this.signed.format(this.amount(value))) };

		this.closingCard = (closingLines.length > 0) ? new TownClosingCard(addons, closingLines, this.texts.result.card, this.sheets.getClosingClasses(), value => this.signed.format(this.amount(value)), this.curve.getCardPoint(), closingResult) : null;

		if(this.closingCard !== null) {
			this.scene.add(this.closingCard.label);
		}

		// La page ne pose la carte du dernier jour que pour un exercice clos
		if(this.closes) {
			this.fillLastDay();
		}

		this.quay = new TownQuay(THREE, addons, build, material, this.purchases, this.texts.families, this.line.line);
		this.scene.add(this.quay.root);
		this.disposables.push(this.quay);

		this.treasuryCurve = new TownTreasuryCurve(THREE, addons, material, this.treasury, TownTreasury.getKnots(this.payload.treasury, this.payload.financialYear.months, TownScene.MONTH), this.line.line, this.texts.balance);
		this.treasuryCurve.drawPlates(THREE, material, {
			months: this.texts.monthsShort,
			title: this.texts.treasury.title,
			opening: [this.texts.treasury.opening, this.format.format(this.amount(this.treasury.opening))],
			lowest: [this.texts.treasury.lowest, this.texts.treasury.lowestOn.replace('{value}', this.format.format(this.amount(this.treasury.lowest)))],
			places: Object.fromEntries(this.places.keys().map(place => [place, this.texts.places[place]])),
			zero: [this.texts.treasury.opening, this.format.format(0)]
		}, piece, isMoving);
		this.scene.add(this.treasuryCurve.root);

		this.stall = new TownStall(THREE, build, material, this.sales, {
			line: this.line.line,
			middle,
			monthLength: TownScene.MONTH,
			end: this.getYearEnd(),
			texts: this.texts.sales,
			read: (set, key, time) => this.readSale(set, key, time)
		});
		this.scene.add(this.stall.root);
		this.disposables.push(this.stall);

		// Toute la terre du bourg, où se pose ce qui s'y tient
		this.earth = [...this.roads.earth, ...this.places.earth];

		// Elle se peint d'un seul tenant, avec les chemins du champ, et bute contre les lieux, le hangar, les zones et le champ
		// dessiné (`TownRoads.getSoil()`). Le sol des salaires n'est pas un bâti : il se clique sans se dessiner
		const walls = [
			...this.places.targets.children.filter(group => group.userData.place !== TownPlaces.STAFF).map(group => TownRoads.getRectangle(new THREE.Box3().setFromObject(group))),
			...TownField.getWalls(this.outline, this.fieldBox)
		];

		const soil = TownRoads.getSoil([...TownRoads.getShapes(this.earth), ...TownField.getEarth(this.outline, this.drawnField).flatMap(({ shapes }) => shapes)], walls);
		const { plane, disposables } = TownRoads.paint(THREE, material(TownScene.PATH), soil);

		this.scene.add(plane);
		this.disposables.push(...disposables);

		this.season = new TownSeason(THREE, { months: this.payload.financialYear.months, monthLength: TownScene.MONTH, scene: this.scene, renderer: this.renderer, sun: this.sun, hemisphere: this.hemisphere, grasses: [material(TownScene.GRASS)], paths: [material(TownScene.PATH)], moving: isMoving, shadow: TownScene.SHADOW, cover: this.outline?.zones ?? null });
		this.season.drawClouds(THREE, build('nuage'), material, this.drawnField);

		this.animals = new TownAnimals(THREE, { build, material, drawnField: this.drawnField, field: [...((this.outline === null) ? [] : this.outline.corners), ...((this.drawnCorners === null) ? [] : this.drawnCorners)], moving: isMoving });
		this.scene.add(this.animals.root);

		this.balloon = new TownBalloon(THREE, { build, material, ramp, months: this.payload.financialYear.months, monthLength: TownScene.MONTH, time: this.time, moving: isMoving });
		this.scene.add(this.balloon.root);
		this.disposables.push(this.balloon);

		const anchors = slug => baked.index.models[slug]?.anchors ?? null;

		// Les semaines de récolte du plan, que la camionnette emporte. Sans plan tracé, il n'y en a aucune ; les équipiers
		// suivent les mois de récolte du champ dessiné là où il se dessine, et un plan sans planche tracée laisse le parc à
		// sa place, où personne ne cueille
		if(hasPlan) {
			const calendar = stage.sceneCreateStage();
			const weeks = TownField.getHarvestedBeds(this.payload.plan, this.outline, this.payload.financialYear.months, calendar, TownScene.MONTH);
			this.harvest = new TownHarvest(TownHarvest.getDeposits(this.payload.plan, this.payload.financialYear.months, calendar, TownScene.MONTH), this.sales, TownScene.MONTH, weeks);
		} else if(this.drawnField) {
			this.harvest = new TownHarvest([], this.sales, TownScene.MONTH, null, TownField.getPicking(this.payload.financialYear.months));
		} else {
			this.harvest = new TownHarvest([], this.sales, TownScene.MONTH);
		}

		// La charge ne porte `assets` qu'à qui a le droit de lire les immobilisations : sans elles, aucun équipement. Le
		// tracteur et la camionnette roulent avec le plan, comme les rues qu'ils empruntent, et le tracteur fait sans plan le
		// tour du champ dessiné
		this.vehicles = new TownVehicles(THREE, material, TownVehicles.plan(this.purchases, this.sales, this.treasury.months, TownScene.MONTH, isMoving, this.payload.assets ?? [], hasPlan, this.harvest, this.drawnField, this.payload.financialYear.months));
		this.scene.add(this.vehicles.root);
		this.disposables.push(this.harvest);

		if(this.vehicles.vehicles[TownVehicles.VAN] !== undefined) {
			this.harvest.plan(this.vehicles.vehicles[TownVehicles.VAN], anchors);
		}

		// Les gens lisent leurs sorties des véhicules : celui qui reçoit le camion ne s'avance que le mois où il sort, le
		// vendeur garnit l'étal de ce que la camionnette livre et y sert autant d'acheteurs que le mois a vendu, celui qui
		// charge lance à la camionnette la récolte que les pousseurs rapportent, et certains sautent de joie les mois d'une
		// paie ou d'un apport. Avec un plan, l'équipe de la saison fait la fête des salaires autour de la table du décor
		// (`TownLib::getPlanTeam()`)
		this.people = new TownPeople(THREE, ramp, TownPeople.plan(this.vehicles.vehicles, anchors, this.treasury.months, TownScene.MONTH, isMoving, TownScene.getOccasions(this.flows, this.treasury.months), this.harvest, this.drawnField, this.payload.team ?? [], this.sales.getAmounts(this.treasury.months)), this.earth, isMoving);
		this.scene.add(this.people.root);
		this.disposables.push(this.people);

		// Les pièces contournent les gens à leur poste : elles se montent après eux
		this.coins = new TownCoins(THREE, piece, material, this.treasury, this.flows, this.places, { earth: this.earth, pig: baked.index.models.tresorerie.box, reserves: TownCoins.getReserves(this.people.people), stops: TownCoins.getStops(this.vehicles.vehicles), payments: TownPeople.getPayments(this.people.people) }, this.vehicles);
		this.scene.add(this.coins.root);
		this.disposables.push(this.coins);
		this.pig.passages = this.coins.passages;

		// Et qui se tient sur la route d'une pièce passée parmi eux s'en écarte (`TownPeople.getYield()`)
		const passes = this.coins.trips.filter(trip => trip.route.among);
		Object.values(this.people.people).forEach(person => person.passes = passes);

		this.played = new TownPlayed(this);
		this.vehicles.played = this.played;
		this.coins.played = this.played;
		this.people.played = this.played;

		// Un nuage cliqué lâche la foudre sur la personne la plus proche de lui. Il ne joue que ce geste, sans fiche
		this.lightning = new TownLightning(THREE, { season: this.season, people: this.people, moving: isMoving });
		this.scene.add(this.lightning.root);
		this.disposables.push(this.lightning);

		this.season.clouds.forEach((cloud, index) => cloud.root.userData.gesture = () => this.lightning.arm(index));

		// Le feu d'artifice de la clôture, qui ne se tire pas sous `prefers-reduced-motion`
		this.fireworks = (isMoving && this.address.without.has('feu') === false) ? new TownFireworks(THREE) : null;

		if(this.fireworks !== null) {
			this.scene.add(this.fireworks.root);
			this.disposables.push(this.fireworks);
		}

		// Le décor ne dit rien des comptes : il lit le pot du tracteur sans rien y écrire, et plante le nom de la structure
		// sur l'enseigne du fond
		this.decor = new TownDecor(THREE, { build, anchors, material, ramp, name: this.texts.structure, vehicles: this.vehicles, treasury: this.treasuryCurve, drawnField: this.drawnField, moving: isMoving, flag: this.places.getFlag(), fieldBox: this.fieldBox, team: (this.payload.team ?? []).length });
		this.scene.add(this.decor.root);
		this.disposables.push(this.decor);

		// Avec un plan, la fête des salaires déborde de leur sol, vers l'ouest
		if(this.drawnField === false) {
			this.places.addFeast(TownDecor.getFeast());
		}

		// `build` ne connait que la paire du bourg : les véhicules et les gens se montent sur la paire commune, par le monteur
		// lui-même, et la fabrique des personnages demande aussi les modules de three
		this.sceneBuildModel = sceneBuildModel;
		this.three = { THREE, addons };

		// Le champ, monté après la première image, prend les matières du bourg
		this.material = material;
		this.build = build;

		this.raycaster = new THREE.Raycaster();
		this.picked = new THREE.Vector2();

		// Le voile clair de ce que la souris survole, qui ne se vise pas lui-même (`hover()`)
		this.veilBox = new THREE.Box3();
		this.veilPart = new THREE.Box3();
		this.hoverVeil = new THREE.Mesh(new THREE.BoxGeometry(1, 1, 1), new THREE.MeshBasicMaterial({ color: TownScene.HOVER.color, transparent: true, opacity: TownScene.HOVER.opacity, depthWrite: false }));
		this.hoverVeil.raycast = () => {};
		this.hoverVeil.visible = false;
		this.hoverVeil.renderOrder = 2;
		this.scene.add(this.hoverVeil);
		this.disposables.push(this.hoverVeil.geometry, this.hoverVeil.material);

		// Les étiquettes de la scène, que spread() écarte les unes des autres. Celles des deux rubans se posent au-dessus de leur
		// point (lift), pour ne pas couvrir la pièce de tête, comme le nom d'un bâtiment (`createTag()`) ; celui des salaires se
		// centre sur le sien et le nom du cochon sur sa croupe, sans jamais descendre sur l'objet qu'ils nomment (`above`), le pied
		// d'un bâtiment seulement pour son nom. Elles prennent leur place par
		// rang (`rank`) : la trésorerie, puis les lieux, comme au POC, puis le résultat et la pastille du solde. La trésorerie
		// est le sujet du bourg, son nom ne cède donc qu'à la page et aux étiquettes déjà posées (`kept`) : les lieux s'arrangent
		// autour d'elle. La carte des écritures ne compte que pendant la clôture (`active`). Au bureau, elle se pose après les
		// lieux, dont les noms gardent ainsi quand elle commence la place qu'ils tenaient (`spread()` dit l'ordre du téléphone).
		// Gardée comme la trésorerie, elle tient aussi son cran tant qu'il reste libre (`holds`), et passe sur le nom d'un lieu
		// que la clôture ne change pas. Celle d'un convoi se pose après la carte, qui couvrirait sinon le convoi de la clôture
		// « Les ventes » se tient à droite de son bâtiment (`beside`), pour ne cacher ni le comptoir, ni les clients, ni le vendeur.
		// Le résultat se tient à droite de son socle, à la hauteur de la tête du ruban, et s'efface au bord de l'image au lieu
		// de s'y rabattre (`edge`) : rabattu, il couvrirait le ruban
		const closingTags = (this.closingCard === null) ? [] : [[this.closingCard.label, this.closingCard.element, .5, 3]];

		this.tags = [[this.pig.label, this.pig.element, 0, 0], ...this.places.getLabels().map(([label, element, rank]) => [label, element, 0, rank]), [this.curve.label, this.curve.element, .5, 2], [this.treasuryCurve.label, this.treasuryCurve.element, .5, 2], ...Array.from(convoyLabels.values(), ([label, element]) => [label, element, 0, 4]), ...closingTags].map((entry, order) => this.createTag(entry, order));
		this.tagPoint = new THREE.Vector3();
		this.plateAxis = new THREE.Vector3();
		this.resultTag = this.tags.find(tag => tag.label === this.curve.label);
		this.closingTag = (this.closingCard === null) ? null : this.tags.find(tag => tag.label === this.closingCard.label);

		// Une étiquette de convoi ne vit que le temps du voyage, au milieu des plaques du résultat : elle passe sur un
		// obstacle plutôt que de se retirer, jamais sur une autre étiquette (`kept`)
		this.convoyTags = new Map(Array.from(convoyLabels, ([root, [label]]) => {

			const tag = this.tags.find(entry => entry.label === label);
			tag.kept = true;

			return [root, tag];

		}));
		this.room = 0;

		this.bubbles = new TownBubbles(THREE, addons, { scene: this.scene, coins: this.coins, places: this.places, texts: this.texts.bubbles, format: value => this.signed.format(this.amount(value)) });
		this.star = new TownStar(THREE);
		this.scene.add(this.star.mesh);
		this.disposables.push(this.star);

		// Les étiquettes évitent tous les bâtiments et le cochon, le leur compris, puis ce qui se pose sur le canevas
		this.addObstacles((width, height) => this.getBuildingBoxes(width, height));
		this.addObstacles(() => this.overlays);

		this.plates = [...this.curve.plates, ...this.treasuryCurve.plates];
		this.disposables.push(...this.plates);
		this.addObstacles((width, height) => this.getPlateBoxes(width, height));
		this.addObstacles((width, height) => this.getProtectedBoxes(width, height));

		// Les étiquettes du quai ne cherchent pas de place : chacune reste au-dessus de son tas, ou se retire. Elles prennent
		// l'échelle commune (`scaled`), et leur taille se garde à l'échelle 1. Repliées (`folded`), elles gardent la largeur de
		// leur forme entière, `fullWidth`, qui décide du retour, et celle qui vient de changer de forme (`reshaped`) attend sa
		// mesure sans se montrer
		this.pileTags = this.quay.getPiles().map(pile => ({ label: pile.label, element: pile.element, pile, scaled: true, folded: false, fullWidth: 0, reshaped: false, measured: null, width: 0, height: 0, pointX: 0, pointY: 0 }));

		// Ce que la vue de départ montre en entier sur un téléphone (`getPoses()`) : la place, le cochon, de son pied à son nom,
		// et chaque lieu, de son pied au-dessus de son étiquette
		const plaza = [
			[0, 0, 0],
			...TownPiggyBank.getNameCorners(baked.index.models.tresorerie.box),
			...this.places.getCorners()
		];

		// Au bureau, le bourg : la place et ses lieux, le socle du résultat, le quai, le ruban de la trésorerie, l'étalage,
		// l'adresse tondue dans l'herbe, et le champ dessiné sans plan. Celui d'un plan y entre jusqu'à l'étalage posé devant
		// lui, et sort par la gauche au-delà
		const town = [
			...plaza,
			...this.curve.getCorners(),
			...this.quay.getCorners(),
			...this.treasuryCurve.getCorners(),
			...this.stall.getCorners(),
			...this.decor.getCorners(),
			...((this.drawnCorners === null) ? [] : this.drawnCorners)
		];

		// Ce que le départ du téléphone tient pendant la clôture (`glideClosing()`) : la place et le socle du résultat, où se
		// pose la carte des écritures
		const closing = [...plaza, ...this.curve.getCorners()];

		this.poses = TownScene.getPoses(THREE, town, (this.outline === null) ? null : this.outline.corners, plaza, closing);
		this.bound = TownScene.getBound(THREE, this.poses.overview.corners);
		this.shift = new THREE.Vector3();

		// Le cadre, qui pose la caméra, sa plus grande distance et son plan lointain, attend la taille du canevas (`resize()`)
		this.camera = new THREE.PerspectiveCamera(TownScene.FOV, 1, TownScene.NEAR.floor);
		this.mountControls(addons);

		// Les arbres se tirent depuis la caméra de départ, pour ne cacher aucun bâtiment à l'ouverture, et se montent après la
		// première image (`grow()`). Ils n'en lisent que le côté d'où elle regarde, que l'angle de la vue donne avant son cadre
		this.trees = new TownTrees(THREE, { models: baked.index.models, ramp, eye: TownScene.getDirection(THREE, 'start'), target: new THREE.Vector3(), drawnField: this.drawnField, fieldBox: this.fieldBox, moving: isMoving });
		this.scene.add(this.trees.root);
		this.disposables.push(this.trees);

		const sheets = this.container.qsa('[data-town-sheet]');
		const bar = this.container.qs('.town-scene-bar');

		const resize = () => {

			const box = this.container.getBoundingClientRect();
			const top = box.top + window.scrollY;
			const { width, height, bottom, top: canvasTop } = target.getBoundingClientRect();

			if(width === 0 || height === 0) {
				return;
			}

			this.fitMonths();

			// Ce que le quai replié cède de son échelle pour garder une famille (`spreadPiles()`) : au plus jusqu'à la lettre de
			// l'étiquette entière, que town.css donne avec la sienne, et qui change avec la largeur. Quand il change, la lettre
			// repliée a changé : une étiquette que le quai a retirée ne se remesure pas d'elle-même, et sa taille d'avant la
			// tiendrait retirée
			const letters = getComputedStyle(this.container);
			const foldedYield = parseFloat(letters.getPropertyValue('--town-family-letter')) / parseFloat(letters.getPropertyValue('--town-family-folded-letter'));

			if(foldedYield !== this.foldedYield) {
				this.foldedYield = foldedYield;
				this.pileTags.filter(tag => tag.label.visible === false).forEach(tag => TownScene.remeasurePile(tag));
			}

			// La fiche se pose avant d'être mesurée
			const sheetLeft = TownScene.hasSheetLeft(planned, width);
			this.container.classList.toggle('town-scene-sheet-left', sheetLeft);
			this.container.classList.toggle('town-scene-sheet-narrow', TownScene.hasSheetNarrow(planned, width));

			// La carte du dernier jour se remesure entière, avec sa nouvelle borne
			this.container.classList.remove('town-scene-lastday-brief', 'town-scene-lastday-terse');
			this.lastDayFitted = false;

			// Ce que la barre couvre du canevas quand elle est posée dessus, en pixels depuis son bas : sur un téléphone elle passe
			// dessous et ne couvre rien
			const { top: barTop, bottom: barBottom } = bar.getBoundingClientRect();
			const below = (barTop < bottom) ? bottom - barTop : 0;

			// Ce que l'en-tête couvre du haut du canevas, en pixels depuis son bord : sur un téléphone, il passe au-dessus du plateau
			const head = this.head.getBoundingClientRect();
			this.headHeight = head.height;
			const above = (head.height > 0 && head.top < bottom && head.bottom > canvasTop) ? head.bottom - canvasTop : 0;

			// La scène finit au bas de la fenêtre, pour que la lecture et les mois se voient à l'arrivée : ce qui la précède
			// (titre, onglets) change de hauteur avec la largeur, d'où la mesure. La hauteur qui en découle rappelle resize
			this.container.style.setProperty('--town-scene-top', top +'px');

			// Sur un téléphone, ce qui entoure le plateau jusqu'au bas de la barre de lecture, en-tête au-dessus, barre dessous :
			// town.css le retranche de la hauteur du plateau. Ni l'un ni l'autre ne suit cette hauteur, la mesure est stable
			this.container.style.setProperty('--town-scene-around', (canvasTop - box.top) + (barBottom - bottom) +'px');

			this.renderer.setSize(width, height, false);
			this.labels.setSize(width, height);
			this.lightning.resize(width);
			this.trees.resize(width, height, below);
			this.obstaclesStale = true;

			// Une étiquette change de taille avec la largeur de l'écran (town.css) : toutes se remesurent
			this.tags.forEach(tag => tag.measured = null);
			this.pileTags.forEach(tag => tag.measured = null);

			// La carte des écritures se remesure et choisit de nouveau sa forme et sa boite, que la caméra de départ déplace. Le
			// vol se retrace de toute façon sur le canevas neuf : sa boite ne change qu'une fois par vol entre deux redimensionnements
			if(this.closingCard !== null) {
				this.closingCard.heights = null;
				[this.closingTag.form, this.closingTag.notch, this.closingTag.choice, this.closingTag.chosenFor] = [null, null, null, 0];
			}
			this.camera.aspect = width / height;
			this.camera.updateProjectionMatrix();

			this.size = { width, height, below, above, sheetLeft };
			this.phone = (below === 0);
			this.setPoses();

			// Les bornes de la fiche posée à gauche et de la carte du dernier jour, comptées depuis le haut du conteneur entre deux
			// rectangles de la fenêtre : `top` porte le défilement de la page. Elles se posent sans qu'aucune fiche soit ouverte,
			// town.css en retranchant le haut de la fiche, et ne suivent pas la caméra, qui s'approche et s'éloigne à chaque geste
			const stallTop = canvasTop - box.top + TownScene.getPoseTop(this.poses.start, this.stall.getTop(), height, this.tagPoint);
			const bounds = {
				'--town-scene-stall-top': TownScene.getSheetBound(this.stall.hasPiles(), stallTop),
				'--town-scene-lastday-bottom': TownScene.getLastDayBound(this.stall.hasPiles(), stallTop)
			};

			Object.entries(bounds).forEach(([property, bound]) => {
				if(bound === null) {
					this.container.style.removeProperty(property);
				} else {
					this.container.style.setProperty(property, bound +'px');
				}
			});

			this.fitLastDay();

			this.placeCamera();

		};

		// La largeur d'une fiche se lit dans ce que l'observateur rapporte, qui la voit aussi paraître et disparaitre : relue
		// dans l'image, elle forcerait le calcul de la page à chaque image tant qu'une fiche est ouverte. L'en-tête ne
		// rappelle resize que s'il change de hauteur, que le plateau du téléphone lui rend : la ligne de la saison
		// s'écrit après la première mesure, et le nom du mois en change la largeur sans rien changer à la scène. La frise des
		// mois se suit à part : la barre qui la porte se taille sur la page, qui peut finir sa mise en page sans que le
		// canevas bouge, et sa largeur ne dépend pas de la forme que `fitMonths()` lui donne
		this.observer = new ResizeObserver(entries => {

			entries
				.filter(entry => entry.target !== target && entry.target !== this.head && entry.target !== this.monthsRow)
				.forEach(entry => this.sheetWidths.set(entry.target, entry.borderBoxSize[0].inlineSize));

			if(entries.some(entry => entry.target === target || (entry.target === this.head && entry.borderBoxSize[0].blockSize !== this.headHeight))) {
				resize();
			} else if(entries.some(entry => entry.target === this.monthsRow)) {
				this.fitMonths();
			}

		});

		this.observer.observe(target);
		this.observer.observe(this.head);
		this.observer.observe(this.monthsRow);
		this.bindVisibility(this.listeners.signal);
		sheets.forEach(sheet => this.observer.observe(sheet));
		resize();

		this.target = target;

		// La photo de l'équipe prend la caméra et pose les convives avant l'image de la scène, et les touches de `bind()`
		// la lisent
		this.photo = new TownPhoto(this, anchors);
		this.disposables.push(this.photo);

		this.bind();

		this.drawn = true;

		// Le cochon est choisi d'office, comme à la maquette : le ruban du sud suit la trésorerie
		this.choose(TownScene.PIG);

		if(this.chosenMonth !== null) {
			this.stopAt(this.chosenMonth);
		}

		this.renderer.setAnimationLoop(now => {
			this.photo.update(now);
			this.frame(now);
		});

	}

	/**
	 * Le soleil et l'appoint du ciel de la maquette, que la saison règle ensuite (`TownSeason`) : couleur, force, hauteur, le
	 * cadre de l'ombre portée et le rythme de sa carte.
	 */
	drawLights(THREE) {

		this.hemisphere = new THREE.HemisphereLight('#dcefff', '#93a06c', 1.4);
		this.scene.add(this.hemisphere);

		const { map, left, right, top, bottom, near, far, bias, normalBias } = TownScene.SHADOW;
		const size = Math.min(map, this.renderer.capabilities.maxTextureSize);

		const sun = new THREE.DirectionalLight('#fff1d6', 2);
		sun.target.position.set(...TownScene.SUN_TARGET);
		sun.castShadow = true;
		sun.shadow.mapSize.set(size, size);
		sun.shadow.bias = bias;
		sun.shadow.normalBias = normalBias;
		Object.assign(sun.shadow.camera, { left, right, top, bottom, near, far });

		this.scene.add(sun, sun.target);
		this.sun = sun;

	}

	/**
	 * La prairie, à plat jusqu'à l'horizon, sans bord ni tranche : le bourg et le champ s'y posent, et la terre du bourg
	 * (`TownRoads`) par-dessus. Son herbe est tachetée comme celle du plan (`MapScene.grassTexture()`), sur une matière à elle
	 * qui partage la couleur de `material()`, celle dont `TownSeason` règle la teinte moyenne.
	 */
	drawPlateau(THREE, material) {

		// Sous la vue d'ensemble, les deux centimètres qui séparent la prairie du dessus du socle du résultat tiennent dans un pas
		// du tampon de profondeur (`NEAR`). Décalée d'une pente de profondeur, elle perd toujours à égalité, et le décalage reste sous le
		// pixel : rien de ce qu'elle couvre ne perce. La matière de `material()` vaut pour tout ce qui a sa couleur, le décalage
		// se pose donc sur une copie
		const grass = material(TownScene.GRASS);

		const meadow = grass.clone();
		meadow.color = grass.color;
		Object.assign(meadow, { polygonOffset: true, polygonOffsetFactor: 1, polygonOffsetUnits: 1 });
		MapScene.grassTexture(meadow, { value: MapScene.GRASSES.tender.step });

		this.disposables.push(meadow);

		// Un carré de deux mètres de côté, que chaque cadre étend jusqu'au plan lointain de la caméra (`setPoses()`)
		this.grass = new THREE.Mesh(new THREE.PlaneGeometry(2, 2).rotateX(-Math.PI / 2), meadow);
		// Sous le zéro, comme le sol du plan (`production/map`, `scene.js`) : la terre du champ, réduite à l'échelle du bourg,
		// n'a que quelques millimètres d'épaisseur et disparaitrait sous une herbe posée au-dessus
		this.grass.position.y = -.02;
		this.grass.receiveShadow = true;

		this.scene.add(this.grass);

	}

	bind() {

		this.playButton = this.container.qs('[data-scene-play]');
		this.pauseButton = this.container.qs('[data-scene-pause]');

		const signal = this.listeners.signal;

		this.playButton.addEventListener('click', () => this.play(true), { signal });
		this.pauseButton.addEventListener('click', () => this.play(false), { signal });

		this.scroll = new SceneScroll({ months: this.monthsRow }, this.container.qsa('[data-scene-scroll]'));

		this.placeSheet = this.container.qs('[data-town-sheet="place"]');

		// Le compteur d'images ne se montre qu'à `?mesure`
		this.measure = this.container.qs('[data-town-measure]');
		this.measure.classList.toggle('hide', this.address.measure === false);

		this.container.qs('[data-town-sheet-close]').addEventListener('click', () => this.showPlace(null), { signal });

		this.bindPlayer();
		this.bindScrub(signal);
		this.bindKeys(signal);
		this.bindOverview(signal);

		new SceneFullscreen(this.container, this.container.qs('[data-scene-fullscreen]'), this.container.qs('[data-scene-fullscreen-exit]'), signal);

		const canvas = this.renderer.domElement;
		const layer = this.labels.domElement;

		// La clé de chaque étiquette, celles du cochon, des lieux, de la courbe du résultat, des familles du quai et des convois
		this.labelled = new Map([[this.pig.element, TownScene.PIG], ...this.places.getElements().map(([place, element]) => [element, place]), [this.curve.element, TownScene.RESULT], ...this.quay.getElements().map(([key, element]) => [element, key])]);

		for(const [root, { element }] of this.convoyTags) {
			this.labelled.set(element, TownScene.CONVOY +':'+ root);
		}

		// La carte des écritures ouvre la fiche du résultat, et chacune de ses lignes celle de son écriture
		if(this.closingCard !== null) {
			this.labelled.set(this.closingCard.element, TownScene.RESULT);
		}

		// MapControls n'écoute que le canevas, et une étiquette est posée par-dessus : l'appui, la molette et le clic droit qui
		// tombent sur elle lui sont rendus, sans quoi la vue ne se déplace ni ne s'approche depuis une étiquette. Le canevas
		// capture le pointeur, puis reçoit une copie de l'appui : le relâché lui arrive, et c'est lui qui décide du clic
		layer.addEventListener('pointerdown', event => {

			this.readPress(event);

			canvas.setPointerCapture(event.pointerId);
			canvas.dispatchEvent(new PointerEvent('pointerdown', event));

		});

		layer.addEventListener('wheel', event => {
			event.preventDefault();
			canvas.dispatchEvent(new WheelEvent('wheel', event));
		}, { passive: false });

		layer.addEventListener('contextmenu', event => event.preventDefault());

		// Un glisser natif du navigateur, né d'un appui dans un texte sélectionné, retirerait le pointeur à la caméra. Seul le
		// texte d'une fiche se sélectionne (town.css), et un appui hors d'elle défait la sélection, qu'un appui sur ce qui ne
		// se sélectionne pas laisserait
		this.container.addEventListener('dragstart', event => event.preventDefault(), { signal });
		this.container.addEventListener('pointerdown', event => {

			if(event.target.closest('[data-town-sheet]') === null) {
				getSelection().removeAllRanges();
			}

		}, { capture: true, signal });

		const leave = () => {
			this.hoverLabel = undefined;
			this.hoverPoint = null;
		};

		for(const element of [canvas, layer]) {
			element.addEventListener('pointermove', event => this.readHover(event));
			element.addEventListener('pointerleave', leave);
		}

		canvas.addEventListener('pointerdown', event => {

			// La copie d'un appui parti d'une étiquette garde ce que l'étiquette a noté
			if(event.isTrusted) {
				this.readPress(event);
			}

		});

		this.bindCamera(canvas);

		canvas.addEventListener('pointercancel', () => this.pointer = null);
		canvas.addEventListener('pointerup', event => this.click(event));

		this.play(this.playing);

	}

	/**
	 * L'appui, sur le canevas ou sur une étiquette : sa place, et ce qu'il touche, comme le survol le relève
	 * (`readHover()`). Une étiquette couvre ce qu'elle cache, qu'elle ait une clé ou non.
	 */
	readPress(event) {

		const element = event.target.closest('.town-scene-label');
		const line = event.target.closest('[data-town-place]');

		// Un second doigt fait un pincement, pas un clic
		this.pointer = event.isPrimary ? [event.clientX, event.clientY] : null;
		this.pressed = (element === null) ? undefined : this.getLabelKey(element, line);

	}

	/**
	 * Le relâché du canevas, qui fait un clic quand il en est un (`isClick()`) : sur une étiquette, il touche sa clé ;
	 * dans la scène, il touche ce qu'il vise (`pick()`). Une étiquette absente de `labelled` ne fait rien : elle ne
	 * répond pas au clic (`town-scene-label-still`, sans main), donc elle ne ferme pas non plus la fiche ouverte, comme le
	 * ferait un clic dans l'herbe.
	 */
	click(event) {

		const pointer = this.pointer;
		this.pointer = null;

		if(TownScene.isClick(pointer, event) === false) {
			return;
		}

		if(this.pressed === undefined) {
			this.pick(event);
		} else if(this.pressed !== null) {
			this.touch(this.pressed);
		}

	}

	/**
	 * La clé de l'étiquette `element` sous le pointeur, ou celle de la ligne `line` de la carte des écritures, null pour
	 * une étiquette sans clé. Celle du résultat, qui n'a pas de mois, ouvre le mois que la lecture montre.
	 */
	getLabelKey(element, line) {

		const key = (line === null) ? (this.labelled.get(element) ?? null) : line.dataset.townPlace;

		return (key === TownScene.RESULT) ? TownScene.RESULT +':'+ this.month : key;

	}

	/**
	 * Le survol se relève ici, à chaque déplacement du pointeur, et se résout une fois par image (`hover()`) : sur une
	 * étiquette, sa clé, lue comme à l'appui ; dans la scène, le point du canevas, converti tout de suite. Un bouton
	 * enfoncé fait un glissé, qui ne survole rien.
	 */
	readHover(event) {

		const element = event.target.closest('.town-scene-label');
		const line = event.target.closest('[data-town-place]');

		this.hoverLabel = (event.buttons !== 0 || element === null) ? undefined : this.getLabelKey(element, line);
		this.hoverPoint = (event.buttons !== 0 || element !== null) ? null : this.getPoint(event);

	}

	/**
	 * Un relâché fait un clic quand il suit un appui du bouton principal sans que le pointeur ait glissé : un glisser et le
	 * clic droit restent à la caméra. `pointer` est la place de l'appui, null quand il n'y en a pas eu ou qu'un second doigt
	 * s'est posé.
	 */
	static isClick(pointer, event) {
		return pointer !== null && event.button === 0 && Math.hypot(event.clientX - pointer[0], event.clientY - pointer[1]) <= TownScene.CLICK;
	}

	// Un pointeur fait un glissé quand, un bouton enfoncé, il s'est écarté de l'appui de plus que ce qu'un clic permet
	static isDrag(pointer, event) {
		return pointer !== null && event.buttons !== 0 && Math.hypot(event.clientX - pointer[0], event.clientY - pointer[1]) > TownScene.CLICK;
	}

	/**
	 * `MapControls` sur le canevas, réglé comme la caméra de la maquette : on se promène comme sur une carte, glisser déplace
	 * la vue sur le sol, la molette ou le pincement rapprochent du point survolé, le clic droit ou deux doigts font tourner.
	 */
	mountControls(addons) {

		this.controls = new addons.MapControls(this.camera, this.renderer.domElement);
		this.controls.enableDamping = true;
		this.controls.dampingFactor = TownScene.DAMPING;
		this.controls.zoomToCursor = true;
		this.controls.minDistance = TownScene.CLOSEST;
		this.controls.maxPolarAngle = TownScene.TILT * Math.PI / 180;
		this.controls.screenSpacePanning = false;

	}

	/**
	 * La caméra se prend par un glissé, la molette ou un second doigt, comme à la maquette, jamais par l'appui, que
	 * `MapControls` annonce (`start`) avant de savoir si le geste sera un clic : un clic ouvre une fiche, et la vue reste
	 * tenue. `this.pointer` est l'appui que `bind()` relève, sur le canevas ou sur une étiquette.
	 *
	 * Tout geste du doigt posé sur le plateau est à la scène, comme au plan 3D : le canevas garde le `none` que `MapControls`
	 * y pose, une étiquette porte le même (town.css), et la page défile hors du plateau. `touch-action` se décide au premier
	 * doigt : un `pan-y` laisserait au navigateur le défilement qu'un premier doigt a lancé avant que le second se pose, et
	 * la page défilerait alors à deux doigts sans que la scène puisse le reprendre.
	 */
	bindCamera(canvas) {

		canvas.addEventListener('pointerdown', event => {

			if(event.isPrimary === false) {
				this.release();
			}

		});

		canvas.addEventListener('pointermove', event => {

			if(TownScene.isDrag(this.pointer, event)) {
				this.release();
			}

		});

		canvas.addEventListener('wheel', () => this.release(), { passive: true });

	}

	/**
	 * Le point du canevas sous le pointeur de `event`, de -1 à 1 sur sa largeur et sa hauteur, lu sur le rectangle du canevas
	 * à l'instant de l'évènement : ni `offsetX`, qu'une étiquette sous le pointeur fausserait, ni une place retenue.
	 */
	getPoint(event) {

		const { left, top, width, height } = this.renderer.domElement.getBoundingClientRect();

		return [(event.clientX - left) / width * 2 - 1, 1 - (event.clientY - top) / height * 2];

	}

	/**
	 * Ce qui porte une clé dans la scène, que le tir (`getAim()`) touche avant les gestes : la présidente et la remorque en
	 * portent une, comme le fanion du plus bas, sa plaque et son poteau.
	 */
	getTargets() {
		return [this.pig.root, this.places.targets, this.curve.targets, this.quay.targets, this.treasuryCurve.targets, ...this.treasuryCurve.getLowestTargets(), ...this.coins.getTargets(), ...this.stall.getTargets(), ...this.people.getPresident(), ...this.trailers, this.convoys.root, ...((this.stock === null) ? [] : [this.stock.root])];
	}

	/**
	 * Les gestes, chacun avec le nom par lequel `?sans` le coupe et s'il laisse le clic continuer vers ce qui est derrière lui,
	 * comme le tracteur, le jongleur, les bâches et la brouette de la maquette (`scenettes.js`).
	 */
	getGestures() {

		const barrow = this.decor.barrow?.root ?? null;
		const decor = this.decor.getTargets();

		return [
			{ name: 'animaux', targets: this.animals.getTargets(), passes: false },
			{ name: 'decor', targets: decor.filter(target => target !== barrow), passes: false },
			{ name: 'decor', targets: decor.filter(target => target === barrow), passes: true },
			{ name: 'pomme', targets: this.trees.getTargets(), passes: false },
			{ name: 'foudre', targets: this.season.getTargets(), passes: false },
			{ name: 'montgolfiere', targets: this.balloon.getTargets(), passes: false },
			{ name: 'jongleur', targets: this.people.getTargets(), passes: true },
			{ name: 'brouette', targets: this.people.getBarrows(), passes: true },
			{ name: 'tracteur', targets: this.vehicles.getTargets(), passes: true },
			{ name: 'serre', targets: (this.field === null) ? [] : this.field.getTargets(), passes: true },
			{ name: 'pieces', targets: this.moving ? this.coins.getTargets() : [], passes: true }
		].filter(({ name }) => this.address.without.has(name) === false);

	}

	/**
	 * Le tir du point `point` du canevas (`getPoint()`), que le clic et le survol lisent tous deux : ils ne peuvent pas
	 * répondre différemment au même endroit. `target` est le premier objet touché dont la clé répond au clic
	 * (`getKey()`, `isAnswering()`), null quand rien ne répond devant le premier arbre, qui n'a ni fiche ni geste et cache
	 * ce qui est derrière lui. Ce qui porte une clé sans répondre ne retient pas le rayon, comme à la maquette (`cleSous()`,
	 * `main.js:648`) : le lieu derrière s'ouvre. Une pièce que le clic traverse (`TownPlaces.SHEER`) ne le retient pas non
	 * plus, et n'est la cible que si rien ne répond derrière elle. `gesture` est le premier geste touché, null quand il n'y en
	 * a pas ou qu'il est derrière `target`.
	 */
	getAim(point) {

		this.picked.set(...point);
		this.raycaster.setFromCamera(this.picked, this.camera);

		const shown = hit => this.isShown(hit);
		const tree = this.raycaster.intersectObjects(this.trees.getScreens(), true).find(shown)?.distance ?? Infinity;
		let target = null;
		let veil = null;

		for(const hit of this.raycaster.intersectObjects(this.getTargets(), true)) {

			if(hit.distance > tree) {
				break;
			}

			const aimed = { ...this.getKey(hit.object, hit.uv), distance: hit.distance };

			if(shown(hit) && this.isAnswering(aimed)) {

				if(hit.object.userData.sheer !== true) {
					target = aimed;
					break;
				}

				veil ??= aimed;

			}

		}

		const gestures = this.getGestures();
		const struck = this.raycaster.intersectObjects(gestures.flatMap(({ targets }) => targets), true).find(shown) ?? null;
		let gesture = null;

		if(struck !== null && struck.distance <= (target?.distance ?? Infinity)) {

			// Le geste est posé sur l'objet touché ou sur l'un de ses parents, la cible d'un groupe qui laisse passer aussi
			const passing = new Set(gestures.filter(({ passes }) => passes).flatMap(({ targets }) => targets));
			let object = struck.object;
			let passes = passing.has(object);

			while(object.userData.gesture === undefined) {
				object = object.parent;
				passes ||= passing.has(object);
			}

			gesture = { object, passes, point: struck.point };

		}

		return { target: target ?? veil, gesture };

	}

	/**
	 * Un objet touché ne compte que s'il se voit : three lance son rayon sans lire `visible`, et la courbe et le ruban ont
	 * chacun leur part cachée.
	 */
	isShown(hit) {

		for(let object = hit.object; object !== null; object = object.parent) {

			if(object.visible === false) {
				return false;
			}

		}

		return this.curve.isHidden(hit) === false && this.treasuryCurve.isHidden(hit) === false;

	}

	/**
	 * La clé que porte `object` ou l'un de ses parents, son mois sur une frise, s'il est au sud, sur le ruban de la
	 * trésorerie ou sa frise, et le jeu du segment que `uv` touche sur le choix du jeu de l'étalage. Un mois a sa clé de fiche
	 * (`TownSheet`) : au sud, celle de la trésorerie du mois ou celle du lieu que le ruban suit dans le mois ; à l'est,
	 * celle des produits ou des charges du mois sur leur volume, celle du résultat du mois sur le ruban et les plaques.
	 */
	getKey(object, uv) {

		while(object.userData.place === undefined) {
			object = object.parent;
		}

		const { place, month = null, part = null, chooser = null } = object.userData;
		const set = (chooser === null) ? null : chooser.getSet(uv);
		const south = (place === null && month !== null);
		let key = place;

		if(south) {
			key = (this.treasuryCurve.followed === null) ? TownScene.TREASURY +':'+ month : TownScene.PLACE_MONTH +':'+ this.treasuryCurve.followed +':'+ month;
		} else if(place === TownScene.RESULT && month !== null) {
			key = (part ?? TownScene.RESULT) +':'+ month;
		}

		return { object, key, month, south, set };

	}

	/**
	 * Si la clé `key` a une fiche (`TownSheet.has()`). Le clic, le survol et le curseur ne lisent que ceci.
	 */
	hasSheet(key) {
		return this.sheets.has(key);
	}

	/**
	 * Ce que vise un tir répond-il au clic : ce qui a une fiche, le cochon, qui se choisit, les mois du sud, où la lecture
	 * s'arrête, et le choix du jeu de l'étalage. Le survol y met la main.
	 */
	isAnswering(target) {
		return target !== null && (this.hasSheet(target.key) || target.key === TownScene.PIG || target.south || target.set !== null);
	}

	/**
	 * Un clic dans la scène, comme à la maquette (`tirer()`) : un geste devant ce qui a une clé se joue, et arrête le clic
	 * sauf s'il laisse passer. Un segment du choix du jeu montre son jeu et ferme la fiche, comme `etal:` à la maquette.
	 * Un mois du sud arrête la lecture à sa fin, puis la clé touchée se choisit et ouvre sa fiche ; sans fiche, la fiche
	 * ouverte se ferme.
	 */
	pick(event) {

		const { target, gesture } = this.getAim(this.getPoint(event));

		if(gesture !== null) {

			gesture.object.userData.gesture(gesture.point);

			if(gesture.passes === false) {
				return;
			}

		}

		if(target !== null && target.set !== null) {
			this.showSet(target.set);
			return;
		}

		if(target?.south) {
			this.stopAt(target.month);
		}

		this.touch(target?.key ?? null);

	}

	/**
	 * Une clé cliquée, dans la scène ou par son étiquette : le cochon saute, la présidente salue et la maison des associés
	 * montre une tête à sa fenêtre, sauf gestes coupés par l'adresse, puis le lieu se choisit et sa fiche s'ouvre, ou la
	 * fiche ouverte se ferme. La présidente salue quand sa fiche s'ouvre, comme à la maquette (`FICHES.president`).
	 */
	touch(key) {

		if(key === TownScene.PIG && this.address.without.has('cochon') === false) {
			this.pig.jump();
		}

		if(key === TownScene.PRESIDENT && this.address.without.has('decor') === false) {
			this.people.wave();
		}

		const name = { [TownPlaces.ASSOCIATES]: 'associes', [TownPlaces.STATE]: 'drapeau' }[key];

		if(name !== undefined && this.address.without.has(name) === false) {
			this.decor.touch(key);
		}

		this.choose(key);
		this.showPlace(this.hasSheet(key) ? key : null);

	}

	/**
	 * Choisit le cochon ou un lieu étiqueté, que l'étoile désigne et que le ruban du sud suit : celui d'un lieu remplace
	 * celui de la trésorerie (`TownTreasuryCurve.follow()`). Toute autre clé laisse le choix tel qu'il est.
	 */
	choose(key) {

		if(key !== TownScene.PIG && this.places.has(key) === false) {
			return;
		}

		this.starLabel = (key === TownScene.PIG) ? this.pig.label : this.places.get(key).label;
		this.treasuryCurve.follow((key === TownScene.PIG) ? null : key, (key === TownScene.PIG) ? null : this.getFollowed(key));
		this.obstaclesStale = true;

	}

	/**
	 * Ce que le ruban d'un lieu suivi trace, le montant de son étiquette (`readPlace()`) : la dette de la banque et des
	 * associés, qui monte en rouge, et le net des autres, rouge pour ce qu'ils ont pris à la trésorerie.
	 */
	getFollowed(place) {

		const root = (place === TownPlaces.BANK) ? TownScene.LOAN : ((place === TownPlaces.ASSOCIATES) ? TownScene.DEBT : null);
		const end = this.getYearEnd();

		return {
			title: this.texts.places[place],
			value: (root === null) ? time => this.flows.netAt(place, Math.min(time, end)) : (time, closing) => this.flows.balanceAt(root, Math.min(time, end), closing),
			sense: (root === null) ? value => value : value => -value
		};

	}

	/**
	 * Un mois cliqué dans la frise : montré tout de suite si la scène est montée, retenu pour draw() sinon.
	 */
	chooseMonth(month) {

		if(this.drawn) {
			this.stopAt(month);
		} else {
			this.chosenMonth = month;
		}

	}

	/**
	 * Un mois choisi se montre arrêté à sa fin, au plus près du mois suivant : les étiquettes donnent alors les montants de
	 * fin de mois des fiches, à l'euro près. Le rang qui suit le dernier mois est celui de la borne de clôture, au bout de la
	 * frise : la lecture s'y arrête où elle finit d'elle-même (`getEnd()`), sur le résultat de l'exercice. Le rang qui précède
	 * le premier mois est celui de la borne d'ouverture, à l'instant 0, où rien de l'année n'est encore versé.
	 */
	stopAt(month) {

		this.time = (month < this.treasury.months) ? Math.max(0, (month + 1) * TownScene.MONTH - TownFlows.STOP) : this.getEnd();
		this.veilLifted = true;
		this.balloon.rewind(this.time);
		this.play(false);

	}

	/**
	 * La frise se glisse comme une tête de lecture, comme au POC : bouton enfoncé ou doigt posé, le jour suit le pointeur
	 * et la lecture s'arrête, pour ne reprendre que par Lecture. Un geste qui reste sous `CLICK` est un clic, qui choisit
	 * son mois. Au-delà, il se décide une fois : de côté, il glisse la frise ; vertical, il laisse au doigt la page, que
	 * town.css lui ouvre (`pan-y`), et le navigateur l'annonce par `pointercancel`.
	 *
	 * Le jour suit le décalage du pointeur depuis l'appui, en pixels de mois, et part du jour sous l'appui : la frise qui
	 * déborde se recentre sur le mois allumé (`showMonth()`) et ferait sinon sauter le jour sous un pointeur immobile.
	 */
	bindScrub(signal) {

		const row = this.monthsRow;

		// L'appui du bouton principal : sa place, et sa part des mois, défilés compris
		let press = null;

		row.addEventListener('pointerdown', event => {

			if(event.isPrimary === false || event.button !== 0) {
				press = null;
				return;
			}

			// Les mois seuls, d'égale largeur : les bornes qui les encadrent ne sont aucun jour de l'année. Le premier mois se lit
			// à sa place défilée, et sa largeur fractionnaire, `offsetWidth` l'arrondit et l'écart se multiplie par le nombre de mois
			const first = row.qs('[data-town-month]').getBoundingClientRect();
			const width = first.width * this.payload.financialYear.months.length;

			press = { id: event.pointerId, x: event.clientX, y: event.clientY, part: (event.clientX - first.left) / width, width, scrubbing: false };

		}, { signal });

		row.addEventListener('pointermove', event => {

			if(press === null || event.pointerId !== press.id) {
				return;
			}

			// Un appui relâché hors de la frise, avant qu'elle prenne le pointeur, ne lui a pas laissé son relâché
			if(event.buttons === 0) {
				press = null;
				return;
			}

			if(press.scrubbing === false) {

				const x = event.clientX - press.x;
				const y = event.clientY - press.y;

				if(Math.hypot(x, y) <= TownScene.CLICK) {
					return;
				}

				if(Math.abs(x) < Math.abs(y)) {
					press = null;
					return;
				}

				// La lecture s'arrête avant la capture, qui lève sur un pointeur que le navigateur ne tient plus
				press.scrubbing = true;
				this.play(false);
				row.setPointerCapture(event.pointerId);

			}

			this.time = TownScene.getDayTime(this.payload.financialYear.months, press.part + (event.clientX - press.x) / press.width);
			this.veilLifted = true;
			this.balloon.rewind(this.time);

		}, { signal });

		for(const type of ['pointerup', 'pointercancel', 'lostpointercapture']) {
			row.addEventListener(type, () => press = null, { signal });
		}

	}

	/**
	 * L'instant du jour que vise la part `part` de la frise, de 0 à 1 : le jour se montre à sa fin, comme un mois choisi
	 * (`stopAt()`), et le dernier de l'année au dernier instant de l'année (`getYearEnd()`). Les mois ont la même largeur sur
	 * la frise, et chacun s'y partage entre ses jours.
	 */
	static getDayTime(months, part) {

		const share = Math.min(1, Math.max(0, part)) * months.length;
		const month = Math.min(months.length - 1, Math.floor(share));

		const [year, number] = months[month].split('-').map(Number);
		const days = new Date(Date.UTC(year, number, 0)).getUTCDate();
		const day = Math.min(days - 1, Math.floor((share - month) * days));

		return (month + (day + 1) / days) * TownScene.MONTH - TownFlows.STOP;

	}

	/**
	 * Ouvre la fiche de la clé `place` (`TownSheet`), ou ferme celle qui est ouverte quand `place` est null. Une fiche est
	 * celle de l'exercice ou d'un mois que sa clé nomme : elle ne suit pas la lecture. Le lieu choisi, que l'étoile désigne,
	 * ne change pas ici (`choose()`).
	 */
	showPlace(place) {

		this.place = place;

		this.placeSheet.classList.toggle('hide', place === null);

		if(place !== null) {
			this.sheets.render(this.placeSheet, place);
		}

		// Ses lignes changent sa hauteur, que les étiquettes évitent
		this.obstaclesStale = true;

		// Sous le plateau d'un téléphone, la fiche d'un lieu s'ouvre sous le bas de l'écran : la page descend de ce qu'il faut
		// pour la montrer, entre les barres fixes que town.css lui donne en marges, et remonte au plateau quand elle se
		// ferme. Déjà en vue, rien ne bouge. Sans animation pour qui l'a coupée dans son système
		const shown = (place !== null) ? this.placeSheet : this.container.qs('#town-scene-canvas');
		const behavior = matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';

		shown.scrollIntoView({ block: 'nearest', behavior });

	}

	/**
	 * Résout le survol relevé depuis l'image précédente : l'étiquette survolée, ou le tir du point du canevas (`getAim()`).
	 * Ce qui répond au clic le dit, à son changement seulement : la main sur le canevas, le nom d'un lieu cerclé, et un voile
	 * clair sur le mois d'une frise ou sur une pile (`getHoverBox()`), une pastille sur le segment visé du choix du jeu. Un
	 * geste devant ce qui a une clé la cache, comme au clic, sauf s'il laisse passer.
	 */
	hover() {

		let target = null;
		let isWaiting = false;

		if(this.hoverLabel !== undefined) {
			target = { object: null, key: this.hoverLabel, month: null, south: false, set: null };
		} else if(this.hoverPoint !== null) {

			const aim = this.getAim(this.hoverPoint);

			target = (aim.gesture === null || aim.gesture.passes) ? aim.target : null;
			isWaiting = (aim.gesture !== null && this.photo.isWaiting(aim.gesture.object));

		}

		const answering = this.isAnswering(target);
		const hovered = answering ? [target.key, target.month, target.south, target.set].join(':') : (isWaiting ? 'waiting' : null);

		if(hovered === this.hovered) {
			return;
		}

		this.hovered = hovered;

		// L'appareil de la photo, visé pendant que la table se remplit, montre qu'il attendra le dernier convive
		let cursor = '';

		if(answering) {
			cursor = 'pointer';
		} else if(isWaiting) {
			cursor = 'progress';
		}

		this.renderer.domElement.style.cursor = cursor;

		// L'étiquette du cochon, d'un lieu ou d'une famille du quai se cerne, comme `is-survol` à la maquette
		for(const [key, element] of [[TownScene.PIG, this.pig.element], ...this.places.getElements(), ...this.quay.getElements()]) {
			element.classList.toggle('town-scene-hovered', answering && key === target.key);
		}

		this.stall.hover(answering ? target.set : null);

		const box = answering ? this.getHoverBox(target) : null;

		this.hoverVeil.visible = (box !== null);

		if(box !== null) {
			box.getCenter(this.hoverVeil.position);
			box.getSize(this.hoverVeil.scale).addScalar(TownScene.HOVER.margin);
		}

	}

	/**
	 * La boite que le voile couvre pour ce que vise `target` : un mois du ruban montré au sud ou du résultat, tant que la
	 * lecture l'a atteint, une pile de l'étalage ou un tas du quai, null pour tout le reste. La dalle du quai, le sol et les
	 * socles ne se voilent pas, comme à la maquette (`bilan.js`, `depenses.js`).
	 */
	getHoverBox(target) {

		const box = this.veilBox.makeEmpty();
		let meshes = [];

		if(target.month !== null && target.month <= this.month) {

			const group = target.south ?
				((this.treasuryCurve.followed === null) ? this.treasuryCurve.treasuryRibbon : this.treasuryCurve.follows.get(this.treasuryCurve.followed).root) :
				this.curve.targets;

			// Le ruban du mois, sans la plaque de son nom, qui se clique aussi
			meshes = group.children.filter(mesh => mesh.isMesh && mesh.userData.month === target.month && mesh.visible);

		} else if(TownStall.getPile(target.key) !== null) {

			// La pile, sans sa plaque, qui se lit à part. Ses cagettes montent : leur boite se recalcule
			const pile = this.stall.getPiles(this.set).find(({ group }) => group.userData.place === target.key);

			if(pile !== undefined) {
				pile.meshes.forEach(mesh => mesh.boundingBox = null);
				meshes = [pile.drum, ...pile.meshes.filter(mesh => mesh.count > 0)];
			}

		} else if(TownQuay.getFamily(target.key) !== null) {

			// Le tas, sans son étiquette ni la dalle. Il monte au fil de l'année : sa boite se recalcule
			const pile = this.quay.families[TownQuay.getFamily(target.key)];

			pile.meshes.forEach(mesh => mesh.boundingBox = null);
			meshes = pile.meshes.filter(mesh => mesh.count > 0);

		}

		meshes.forEach(mesh => box.union(this.veilPart.setFromObject(mesh)));

		return box.isEmpty() ? null : box;

	}

	/**
	 * Retire l'écran d'attente à la première image, ou `?attente` millisecondes après elle (`getAddress()`).
	 */
	removeWait() {

		if(this.address.wait > 0) {
			setTimeout(() => this.wait.remove(), this.address.wait);
		} else {
			this.wait.remove();
		}

	}

	/**
	 * Le compteur de `?mesure`, comme à la maquette : les images par seconde, les triangles et les appels de la dernière
	 * image, relevés chaque seconde.
	 */
	showMeasure(now) {

		const measured = this.measured;

		measured.frames++;
		measured.since ??= now;

		if(now - measured.since < 1000) {
			return;
		}

		const { triangles, calls } = this.renderer.info.render;

		this.measure.textContent = this.texts.measure
			.replace('{frames}', Math.round(measured.frames * 1000 / (now - measured.since)))
			.replace('{triangles}', visibleThousands(triangles.toLocaleString(document.documentElement.lang || 'fr')))
			.replace('{calls}', calls);

		measured.frames = 0;
		measured.since = now;

	}

	/**
	 * Bascule l'étalage entre les espèces et les produits, par le choix du jeu au bout de l'étalage, et ferme la fiche ouverte,
	 * comme à la maquette : celle d'une pile de l'autre jeu n'aurait plus de pile à montrer.
	 */
	showSet(set) {

		this.set = set;

		this.stall.show(set);

		this.showPlace(null);

	}

	/**
	 * Ce que dit l'étiquette d'un lieu à l'instant `time`, avec la part `closing` de la clôture (`TownPlaces.update()`) : son
	 * montant écrit, son sens, le nom qu'elle prend à la place de celui du lieu ou null, sa ligne de complément ou
	 * null, s'il n'a rien à dire (montant arrondi nul et pas de ligne de complément), et si la clôture en cours change
	 * sa ligne de complément. Un lieu est vert avec son signe pour ce qu'il a rendu à la trésorerie, rouge pour ce
	 * qu'il lui a pris, sans couleur tant qu'il n'a rien fait (ETI-49), l'État compris (ETI-73). Les associés et la
	 * banque disent une dette (`readDebt()`).
	 */
	readPlace(place, time, closing) {

		const complement = this.readComplement(place, time, closing);
		const closingChangesLine = (closing > 0 && this.readComplement(place, time, 0) !== this.readComplement(place, time, 1));

		if(place === TownPlaces.BANK) {
			return [...this.readDebt(TownScene.LOAN, this.texts.bank, time, closing), closingChangesLine];
		}

		if(place === TownPlaces.ASSOCIATES) {
			const [amount, sense, name, , empty] = this.readDebt(TownScene.DEBT, this.texts.associates, time, closing);

			return [amount, sense, name, complement, (empty && complement === null), closingChangesLine];

		}

		const net = this.amount(this.flows.netAt(place, time));

		return [this.signed.format(net), Math.sign(net), null, complement, (net === 0 && complement === null), closingChangesLine];

	}

	/**
	 * La ligne qu'un lieu porte sous son montant, le solde que sa racine de `COMPLEMENTS` a à l'instant `time` : ce
	 * qu'il porte sans que la trésorerie le montre. Rien pour un autre lieu, ni sous l'euro, ni pour un solde au débit,
	 * qui ne dit plus ni une dette ni un capital.
	 */
	readComplement(place, time, closing) {

		if(Object.hasOwn(TownScene.COMPLEMENTS, place) === false) {
			return null;
		}

		const amount = this.amount(this.ledger.at(TownScene.COMPLEMENTS[place], time, closing));

		return (amount > 0) ? this.texts.complements[place].replace('{value}', this.format.format(amount)) : null;

	}

	/**
	 * Ce que dit l'étiquette d'une famille d'achats à l'instant montré : ce qu'elle a couté depuis le début de l'exercice,
	 * sans signe pour un achat, et s'il se montre négatif, quand les remboursements passent les achats.
	 */
	readFamily(family, time) {

		const paid = this.amount(this.purchases.paidAt(family, time));

		return [this.format.format(paid), paid < 0];

	}

	/**
	 * Ce que dit la plaque d'une pile de l'étalage à l'instant `time` : ce qui a été livré depuis le début de l'exercice, à
	 * cent euros près en cours d'exercice et à l'euro près à sa fin, et s'il est négatif, quand les achats repris passent les
	 * ventes. `key` est le rang de la pile, ou `TownSales.OTHERS`.
	 */
	readSale(set, key, time) {

		const sold = this.sales.soldAt(set, key, time);
		const amount = (time >= this.getYearEnd()) ? this.amount(sold) : (Math.round(sold / TownScene.SALE_ROUND) * TownScene.SALE_ROUND || 0);

		return [this.format.format(amount), amount < 0];

	}

	/**
	 * Ce que la structure doit à l'instant `time` sur les comptes de la racine `root`, le compte courant des associés
	 * (`TownScene.DEBT`) ou les emprunts (`TownScene.LOAN`) : le solde du 1er jour de l'exercice, ce qui a été apporté
	 * ou rendu en argent, ce qui s'y est écrit sans argent et la part `closing` des écritures du dernier jour. Le 108
	 * de l'exploitant n'est pas une dette : un apport n'y crée rien (ETI-79).
	 *
	 * `texts.owed` tant que la structure doit, « dû X », `texts.owing` quand c'est à elle qu'on doit (ETI-06, 70), et le
	 * montant seul quand personne ne doit rien : « dû 0 € » se lirait comme une dette.
	 * Rouge quand la dette monte, vert quand elle baisse (ETI-68, 72) : un apport ou un emprunt est rouge, un
	 * remboursement vert. Pendant la clôture, la couleur suit ce que les écritures du dernier jour font à la dette
	 * plutôt que le dernier mouvement (ETI-90).
	 */
	readDebt(root, texts, time, closing) {

		const owed = this.flows.balanceAt(root, time, closing);
		const effect = owed - this.flows.balanceAt(root, time, 0);
		const rising = (Math.abs(effect) >= .5) ? Math.sign(effect) : this.flows.balanceSense(root, time);
		const amount = this.amount(owed);
		const text = (amount === 0) ? '{value}' : ((amount > 0) ? texts.owed : texts.owing);

		return [text.replace('{value}', this.format.format(Math.abs(amount))), -rising, null, null, amount === 0];

	}

	/**
	 * Un montant arrondi à l'euro : entre -0,50 € et 0, il s'écrit « 0 € » et non « -0 € », et ne se dit pas négatif.
	 */
	amount(value) {
		return Math.round(value) || 0;
	}

	play(playing) {

		// Arrêtée au bout de l'exercice, la lecture repart de son premier jour
		if(playing && this.time >= this.getEnd()) {
			this.time = 0;
			this.veilLifted = false;
			this.balloon.rewind(this.time);
		}

		this.playing = playing;
		this.last = null;

		if(playing) {
			SceneSwap.swap([this.playButton], [this.pauseButton], this.container);
		} else {
			SceneSwap.swap([this.pauseButton], [this.playButton], this.container);
		}

	}

	getMonth() {
		return Math.min(this.treasury.months - 1, Math.floor(this.time / TownScene.MONTH));
	}

	// La camionnette et le tracteur ouvrent les vantaux chacun à son instant
	getHangarOpening(year) {
		return Math.max(...[TownVehicles.VAN, TownVehicles.TRACTOR].map(key => TownVehicles.getHangarOpening({ [key]: this.vehicles.vehicles[key] }, this.played.at(key, year))));
	}

	/**
	 * Le dernier instant de l'année, la fin du dernier mois, où elle s'arrête comme un mois choisi (`stopAt()`) : les
	 * étiquettes y donnent les montants de fin d'exercice.
	 */
	getYearEnd() {
		return this.treasury.duration - TownFlows.STOP;
	}

	// Le dernier instant de la lecture : la fin de l'année, puis celle de la clôture pour un exercice clos
	getEnd() {
		return this.getYearEnd() + (this.closes ? TownScene.CLOSING : 0);
	}

	// La part de la clôture que la lecture a jouée à l'instant `time`, de 0 à 1, et 0 pour un exercice ouvert
	getClosingPart(time) {
		return this.closes ? Math.min(1, Math.max(0, (time - this.getYearEnd()) / TownScene.CLOSING)) : 0;
	}

	/**
	 * La vitesse de lecture, dont le facteur multiplie le pas de `frame()`. Elle se monte avant la première image, qui la lit.
	 */
	bindPlayer() {
		// `frame()` lit le facteur à chaque image : un changement n'a rien à relancer
		this.speed = new SceneSpeed(this.container, () => {});

		// `?vitesse` ne prend qu'une vitesse que la barre propose
		if(this.address.speed === null) {
			return;
		}

		const item = this.speed.items.find(item => Number(item.dataset.sceneSpeedItem) === this.address.speed);

		if(item !== undefined) {
			this.speed.choose(item);
		}

	}

	/**
	 * Espace lance et arrête la lecture, comme au POC, mais seulement quand la scène a le focus : sur la page, Espace la fait
	 * défiler. Le conteneur prend le focus à chaque appui, sans le cadre du focus clavier, et le garde jusqu'à un clic ailleurs.
	 */
	bindKeys(signal) {

		this.container.tabIndex = -1;

		this.container.addEventListener('pointerdown', () => this.container.focus({ preventScroll: true }), { signal });

		this.container.addEventListener('keydown', event => {

			// Pendant la photo de l'équipe, Échap la ferme et rend la scène, qui ne lit pas d'autre touche
			if(this.photo.isTaken()) {

				if(event.code === 'Escape') {
					event.preventDefault();
					this.photo.close();
				}

				return;

			}

			// Un bouton tenu au clavier reçoit Espace en clic natif, qui bascule déjà. Pris à la souris, Lecture, Pause et le
			// plein écran se cachent en s'activant et rendent le focus à la scène (`SceneSwap.swap()`) : une seule bascule dans
			// les deux cas
			if(event.code !== 'Space' || event.target.closest('input, textarea, select, [contenteditable]') !== null || event.target.matches('button:focus-visible')) {
				return;
			}

			event.preventDefault();
			this.play(this.playing === false);

		}, { signal });

	}

	/**
	 * « Vue d'ensemble » mène la caméra à la vue d'ensemble et la lui fait tenir. Le bouton se montre tant que la caméra ne la
	 * tient pas, dès l'ouverture sur la vue de départ : un clic sur un lieu, qui ne prend pas la caméra, ne change rien.
	 */
	bindOverview(signal) {

		this.overviewButton = this.container.qs('[data-town-overview]');
		this.overviewButton.addEventListener('click', () => this.showOverview(), { signal });

		this.showOverviewButton();

	}

	showOverviewButton() {

		const hidden = (this.held === 'overview');

		// Les étiquettes l'évitent : sa place se relit quand il paraît ou disparait, pas à chaque pas de la caméra
		if(this.overviewButton.classList.contains('hide') !== hidden) {
			this.overviewButton.classList.toggle('hide', hidden);
			this.obstaclesStale = true;
		}

	}

	/**
	 * Le retour est immédiat : l'amorti de `MapControls`, coupé le temps de deux pas, n'emporte pas la caméra hors de la vue avec
	 * l'élan du dernier geste.
	 */
	showOverview() {

		// Sans amorti, un pas applique ce qui reste de l'élan puis le remet à zéro : il se joue avant de poser la vue
		this.controls.enableDamping = false;
		this.controls.update();

		this.held = 'overview';
		this.placeCamera();
		this.controls.update();

		this.controls.enableDamping = true;

		this.showOverviewButton();

	}

	// Un geste prend la caméra : elle ne suit plus le cadre de sa vue, et « Vue d'ensemble » se montre
	release() {

		if(this.held !== null) {
			this.held = null;
			this.showOverviewButton();
		}

	}

	/**
	 * Refait les cadres quand la pastille du résultat, mesurée à l'image précédente, est plus large que la place gardée au
	 * départ, avant que `spread()` ne pose les étiquettes sur la caméra de cette image. Sans redimensionnement, il n'y a pas
	 * encore de cadre à refaire : le premier lira `room`.
	 */
	keepResultRoom() {

		if(this.resultTag.width > this.room) {

			this.room = this.resultTag.width;

			if(this.size !== null) {
				this.setPoses();
				this.placeCamera();
			}

		}

	}

	/**
	 * Chaque vue tient son sujet en entier à toute forme d'écran, dans le cadre moins ses marges. Celle du départ garde à
	 * droite de la boite du bourg la place de la pastille du résultat, posée à côté de son socle : elle l'écarte du bord
	 * sans reculer, et la pastille qui n'a pas la place s'efface. Quand la barre n'est pas posée sur le canevas, chaque vue
	 * tient ce qu'elle tient sur un téléphone (`getPoses()`), et le départ ne garde rien pour la pastille : son socle n'y est
	 * pas dans le cadre.
	 *
	 * La vue d'ensemble borne ensuite la caméra : son recul, que la molette ne dépasse que de `FARTHEST`, la brume à ce recul,
	 * où s'arrête le plan lointain, et la prairie, qui s'étend jusqu'à lui depuis l'œil le plus loin du milieu, au plus grand
	 * recul au-dessus d'un bord de la borne de ce qu'il vise.
	 */
	setPoses() {

		const { THREE } = this.three;
		const { width, height, above } = this.size;
		const overlaid = (this.phone === false);

		Object.entries(this.poses).forEach(([view, pose]) => {

			const margins = TownScene.getMargins(view, height, overlaid, this.sheetRoom, above);
			const room = (view === 'start') ? this.room + TownScene.BESIDE_RESULT : 0;
			const frame = (corners, kept) => TownScene.getFraming(THREE, pose.eye, view, corners, { width, height }, margins, kept);

			const framed = frame(overlaid ? pose.corners : pose.phoneCorners, overlaid ? room : 0);

			// Le cadre de clôture se pose en dernier : l'œil, que `getFraming()` règle à chaque appel, finit sur la pose mêlée. Il
			// ne garde aucune place à la pastille du résultat, que la carte des écritures remplace pendant la clôture
			if(overlaid === false && this.widening > 0 && pose.closingCorners !== pose.phoneCorners) {

				const wide = frame(pose.closingCorners, 0);

				framed.target.lerp(wide.target, this.widening);
				framed.position.lerp(wide.position, this.widening);
				framed.distance += (wide.distance - framed.distance) * this.widening;

				pose.eye.position.copy(framed.position);
				pose.eye.lookAt(framed.target);
				pose.eye.updateMatrixWorld();

			}

			Object.assign(pose, framed);

		});

		const farthest = TownScene.FARTHEST * this.poses.overview.distance;
		const reach = Math.max(...[this.bound.min, this.bound.max].flatMap(({ x, z }) => [Math.abs(x), Math.abs(z)]));

		this.controls.maxDistance = farthest;

		this.camera.far = TownScene.getFog(farthest)[1];
		this.camera.updateProjectionMatrix();

		this.grass.scale.setScalar(this.camera.far + farthest + reach);

	}

	/**
	 * Pose la caméra au cadre de la vue qu'elle tient, que le redimensionnement, la fiche ou la pastille du résultat viennent
	 * de refaire. Une caméra qu'un geste a prise garde sa place, comme à la maquette.
	 */
	placeCamera() {

		if(this.held === null) {
			return;
		}

		const { target, position } = this.poses[this.held];

		this.controls.target.copy(target);
		this.camera.position.copy(position);
		this.camera.lookAt(target);
		this.camera.updateMatrixWorld();

		// Une vue se pose d'un saut, qui peut passer au-dessus d'un bâtiment sans y entrer : la butée part de là
		this.stop.keep(position, target);

	}

	/**
	 * Une fiche ouverte à droite d'un canevas assez large prend sa place dans le cadre, et la scène s'y resserre peu à peu
	 * (`SHEET_ROOM`), de ce que `delta` secondes d'image lui donnent, ou d'un coup sous `prefers-reduced-motion`. La largeur
	 * vient de l'observateur du canevas : rien ne se mesure ici. Avant le premier redimensionnement, il n'y a pas de cadre où
	 * glisser : le premier lira `sheetRoom`.
	 */
	glideSheet(delta) {

		if(this.size === null) {
			return;
		}

		const { width, sheetLeft } = this.size;
		const sheetWidth = Math.max(0, ...this.sheetWidths.values());
		const wanted = (sheetWidth > 0 && width >= TownScene.SHEET_BESIDE && sheetLeft === false) ? sheetWidth + TownScene.SHEET_ROOM : 0;

		if(this.sheetRoom === wanted) {
			return;
		}

		this.sheetRoom = (this.moving === false || Math.abs(wanted - this.sheetRoom) < TownScene.SHEET_SNAP) ? wanted : this.sheetRoom + (wanted - this.sheetRoom) * (1 - Math.exp(-delta * TownScene.SHEET_GLIDE));

		this.setPoses();
		this.placeCamera();

	}

	/**
	 * Sur un téléphone, le départ resserré sur la place s'élargit au socle du résultat quand la clôture commence, de ce que
	 * `delta` secondes d'image lui donnent (`CLOSING_GLIDE`), ou d'un coup sous `prefers-reduced-motion`, et se resserre quand
	 * la lecture revient avant elle : la carte des écritures se pose contre ce socle, hors de la place. Posé, le cadre fait
	 * relire le vol de la montgolfière, que la carte évite dans la vue de départ.
	 */
	glideClosing(delta) {

		if(this.size === null) {
			return;
		}

		const wanted = (this.phone && this.headClosing) ? 1 : 0;

		if(this.widening === wanted) {
			return;
		}

		this.widening = (this.moving === false || Math.abs(wanted - this.widening) < TownScene.CLOSING_SNAP) ? wanted : this.widening + (wanted - this.widening) * (1 - Math.exp(-delta * TownScene.CLOSING_GLIDE));

		this.setPoses();
		this.placeCamera();

		if(this.widening === wanted) {
			this.obstaclesStale = true;
		}

	}

	/**
	 * La caméra de cette image, `delta` secondes après la précédente : la place de la fiche, le pas de `MapControls`, puis ce
	 * qu'elle vise ramené dans sa borne, ce qui déplace l'œil d'autant sans changer ni l'angle ni le recul, comme à la
	 * maquette, et l'œil gardé hors des bâtiments (`TownStop`). La brume et le plan proche suivent ensuite le recul.
	 */
	followCamera(delta) {

		this.glideSheet(delta);
		this.glideClosing(delta);
		this.controls.update();

		const target = this.controls.target;
		const shift = this.shift.copy(target).clamp(this.bound.min, this.bound.max).setY(0).sub(target);

		target.add(shift);
		this.camera.position.add(shift);
		this.stop.hold(this.camera.position, target, this.camera.aspect);
		this.camera.updateMatrixWorld();

		const distance = this.controls.getDistance();
		const near = TownScene.getNear(distance);

		if(this.camera.near !== near) {
			this.camera.near = near;
			this.camera.updateProjectionMatrix();
		}

		[this.scene.fog.near, this.scene.fog.far] = TownScene.getFog(distance);

	}

	// Une plaque des frises grandit quand la caméra recule au-delà de la vue de départ, jusqu'à son plafond (`ceiling`) : la
	// molette et la vue d'ensemble changent toutes deux le recul, et l'échelle à l'écran le suit
	growPlates() {

		const growth = Math.max(1, this.controls.getDistance() / this.poses.start.distance);

		this.plates.forEach(plate => plate.setGrowth(Math.min(plate.ceiling, growth)));

	}

	// L'étiquette d'un convoi suit sa première pièce en vol, et sans elle ne cherche aucune place
	showConvoys(time, closing) {

		this.convoys.update(time, closing);

		const flying = new Map(this.convoys.getLabels().map(({ root, position }) => [root, position]));

		for(const [root, tag] of this.convoyTags) {

			const position = flying.get(root);

			tag.active = (position !== undefined);

			if(tag.active) {
				tag.label.position.copy(position);
			}

		}

	}

	/**
	 * Remplit la frise jusqu'au jour montré. Une écriture seule, posée après la dernière mesure de l'image (`frame()`).
	 */
	showProgress() {

		// À l'arrêt, le jour montré ne bouge pas : la frise n'a pas à se repeindre à chaque image
		if(this.progress === this.time) {
			return;
		}

		this.progress = this.time;
		this.monthsRow.style.setProperty('--p', Math.min(this.time, this.treasury.duration) / this.treasury.duration);

	}

	/**
	 * Le premier jour s'ouvre derrière un voile crème qui s'efface en `VEIL` mois, comme au POC : à l'ouverture, puis chaque
	 * fois que la lecture repart du bout de l'exercice. Un jour choisi à la main se montre sans lui, sans quoi la borne
	 * d'ouverture mènerait à un écran crème, et la lecture relancée de là ne le fait pas revenir d'un coup. Il ne s'écrit que
	 * lorsqu'il change.
	 */
	showVeil() {

		if(this.veil === null) {
			return;
		}

		const opacity = this.veilLifted ? 0 : 1 - MapScene.smooth(0, TownScene.VEIL * TownScene.MONTH, this.time);

		if(opacity !== this.veilOpacity) {
			this.veilOpacity = opacity;
			this.veil.style.opacity = opacity;
			this.veil.hidden = (opacity === 0);
		}

	}

	// Le tas et l'étal à l'horloge de celui qui prend au tas, que le second vendeur, qui pose sur l'étal, partage avec lui
	// dans le groupe du marché (`TownPlayed.build()`) : à toutes les vitesses, l'étal monte à ses poses
	showHarvest(year) {
		this.harvest.update(this.played.at(TownPeople.LOADER, year));
	}

	frame(now) {

		// Avant toute écriture de l'image : relue après, la place des fiches forcerait le calcul de la page en cours d'image
		if(this.obstaclesStale) {
			this.readOverlays();
		}

		// Le survol se résout ici, une fois, avant les écritures de l'image qu'il fait lui-même
		this.hover();

		this.played.watch(this.time);

		if(this.playing) {

			if(this.last !== null) {
				// La clôture et son feu d'artifice gardent leur durée de x1 : seule l'année accélère
				const factor = (this.time >= this.getYearEnd()) ? 1 : this.speed.factor;

				this.time = Math.min(this.time + Math.min(TownScene.FRAME_LONGEST, (now - this.last) / 1000) * factor, this.getEnd());
			}

			this.last = now;

			// La lecture s'arrête au bout de l'exercice, sur ses montants de clôture, comme au POC
			if(this.time === this.getEnd()) {
				this.play(false);
			}

		}

		this.played.tick(now);

		// Tout ce qui vit dans l'année lit son instant, borné à sa fin : pendant la clôture, le bourg reste au soir du dernier
		// jour, et seuls le résultat, l'en-tête et la carte des écritures avancent, à la part de la clôture
		const year = Math.min(this.time, this.getYearEnd());
		const closing = this.getClosingPart(this.time);

		// Le mois se montre d'abord : sa frise se mesure avant que les étiquettes de cette image soient écrites
		const month = this.getMonth();

		if(month !== this.month) {
			this.month = month;
			this.showMonth(month);
		}

		this.showClosing(closing, now);
		this.showVeil();

		// Le soir du dernier jour est celui de la clôture, qu'un exercice ouvert n'a pas : la règle se lit ici, où le soir se
		// décide, plutôt que dans la borne de la lecture que pose `getEnd()`
		this.season.update(year, now, this.closes ? TownSeason.getEvening(this.time - this.getYearEnd()) : 0);
		this.animals.update(now, this.season.date);
		this.balloon.update(now, year);

		// Tiré pendant la clôture, et plus au bout de la lecture, où elle s'arrête : la part de la clôture y retranche la fin de
		// l'exercice d'un instant qui la porte ajoutée à `CLOSING`, et l'arrondi en virgule flottante la laisse parfois sous 1
		this.fireworks?.update(now, (this.time > this.getYearEnd() && this.time < this.getEnd()));

		// Le champ se replante au jeudi de chaque semaine. Pendant la lecture, une étape par image : le montage d'une saison
		// neuve prend son image à lui, sans y ajouter la plantation (`TownField.show()`)
		this.field?.show(this.season.date, this.season.path, this.camera, this.playing === false);
		this.showSeason();

		const balance = this.treasury.balanceAt(year);

		const rounded = this.amount(balance);

		this.pig.update(this.treasury.levelAt(balance), now / 1000, year, this.format.format(rounded), rounded < 0);
		this.wind.update(now / 1000);
		this.places.update(place => this.readPlace(place, year, closing), {
			[TownPurchases.PLACE]: TownVehicles.getShutter(this.vehicles.vehicles[TownVehicles.UNLOAD], TownScene.MONTH, this.played.at(TownVehicles.UNLOAD, year)),
			[TownPlaces.ASSOCIATES]: TownPlaces.getGate(this.gates, TownScene.MONTH, this.played.at(TownVehicles.UNLOAD, year))
		});

		// Un lieu sans montant ni ligne de complément se pose après les autres (`spread()`). Pendant la clôture, un
		// lieu dont elle change la ligne de complément dit ce que la carte du dernier jour écrit : il passe alors sur
		// un bâtiment plutôt que de se retirer, comme le tas
		for(const tag of this.tags) {

			const entry = this.places.find(tag.label);

			if(entry !== undefined) {
				tag.empty = entry.empty;
				tag.kept = entry.closingChangesLine;
			}

		}

		// Le tas ne se monte qu'avec le champ, après la première image : jusque-là, rien ne se lit pour lui
		this.stock?.update(...this.readStock(closing));

		// Une pile montre sa première pièce dès que le lieu a fait entrer ou sortir un euro, pas sur ce que dit son étiquette :
		// celle des associés dit une dette, qui n'est pas de l'argent passé par la trésorerie
		this.coins.update(year, this.pig, place => this.amount(this.flows.netAt(place, year)) !== 0);
		this.coins.updateLeap(now / 1000);
		this.quay.update(year, family => this.readFamily(family, year));
		// La pastille de tête dit le solde, ou ce que dit l'étiquette du lieu que le ruban suit
		if(this.treasuryCurve.followed === null) {
			this.treasuryCurve.update(year, this.format.format(this.amount(balance)), this.amount(balance) < 0, closing, now / 1000);
		} else {
			const [text, sense] = this.readPlace(this.treasuryCurve.followed, year, closing);
			this.treasuryCurve.update(year, text, sense < 0, closing, now / 1000);
		}
		this.stall.update(year);
		this.vehicles.update(year);
		this.showHarvest(year);
		this.people.update(year, this.season.date);
		this.people.updateIdle(now);

		// Après la pose du poste, que les bras du jongleur et de la présidente qui salue recouvrent, et la brouette qui cahote
		this.people.updateJuggle(now);
		this.people.updateWave(now);
		this.people.updateJolt(now);
		// Après la pile et les véhicules, dont il lit la place à cette image
		this.decor.update(now, this.season.date, year);

		const result = this.amount(this.result.resultAt(year, closing));

		this.curve.update(year, this.signed.format(result), result < 0, closing);
		this.closingCard?.showResult(this.signed.format(result), result < 0);

		// Après le résultat, dont un convoi vise les volumes de cette image
		this.showConvoys(year, closing);

		const delta = (this.spreadAt === null) ? 0 : Math.min(.1, (now - this.spreadAt) / 1000);

		this.followCamera(delta);

		// Les vantaux du hangar s'ouvrent à ce que la camionnette charge à leur seuil et le tracteur y fait entrer, ou à l'œil
		// qui approche de leur porte : celui de cette image, une fois la caméra posée
		this.field?.update(now, this.getHangarOpening(year), this.camera, delta);

		// La foudre vise une tête que l'image montre, et les oiseaux se posent dans ce qu'elle montre : tous deux se règlent sur la
		// caméra de cette image
		this.trees.update(now, this.season.date, this.season.path, this.camera, this.controls);
		this.lightning.update(now, this.camera);

		const size = this.labels.getSize();

		this.keepResultRoom();
		this.growPlates();
		this.hidePlatesUnderBands(size);

		// Le texte des bulles s'écrit avant spread(), qui les mesure avec les étiquettes ; elles se posent après elles
		this.bubbles.write();
		const placed = this.spread(delta, this.season.moving ? delta / TownScene.LABEL_FADE : 1);
		this.bubbles.update(this.camera, size, this.getBubbleBoxes(size.width, size.height, placed));
		this.star.update(this.camera, size, this.starLabel, this.tags.find(tag => tag.label === this.starLabel)?.drawn ?? null, now / 1000);
		// Une fois la caméra de cette image posée : c'est elle qui dit ce qui est hors de l'image
		this.season.bringBack(this.camera);
		this.spreadAt = now;
		this.renderer.render(this.scene, this.camera);
		this.labels.render(this.scene, this.camera);
		this.showProgress();

		if(this.address.measure) {
			this.showMeasure(now);
		}

		// La paire commune et le socle des cultures pèsent plus que le bourg entier : ils ne partent qu'une fois la première
		// image rendue, où les rues sont encore vides et les piles sans leur plant. La page a pu changer pendant leur
		// chargement : chacun vérifie `this.closed` à l'arrivée
		if(this.loaded === false) {
			this.loaded = true;
			this.removeWait();
			this.park();
			this.populate();
			this.dig();
			this.plant();
			this.sow();
			this.grow();
		}

	}

	/**
	 * Monte les arbres et leurs oiseaux (`TownTrees`) sur le socle des cultures, dont la promesse est celle du champ. Un
	 * chargement coupé laisse le plateau sans arbres, et rien ne le dit à l'écran.
	 */
	grow() {

		SceneLoader.loadCrop(this.target, ['figure.prop'])
			.then(socle => {

				if(this.closed === false) {
					this.trees.mount(socle, this.renderer.domElement);
				}

			})
			.catch(error => console.error(error));

	}

	/**
	 * Creuse la mare, dont le modèle est dans la paire commune, et pose sa grenouille (`TownAnimals.mount()`), puis la brouette
	 * du décor, qui vient de la même paire (`TownDecor.mount()`). À part de park() :
	 * un échec ici ne vide pas les rues. Un chargement coupé laisse le plateau sans mare, et rien ne le dit à l'écran.
	 */
	dig() {

		SceneLoader.loadBake(this.target, 'scene')
			.then(pair => {

				if(this.closed === false) {
					this.animals.mount(this.sceneBuildModel, pair);
					this.decor.mount(this.sceneBuildModel, pair);
				}

			})
			.catch(error => console.error(error));

	}

	/**
	 * Pose les véhicules et les caisses de la récolte, dont les modèles sont dans la paire commune. Un chargement coupé
	 * laisse les rues vides : le bourg se lit sans eux, et rien ne le dit à l'écran.
	 */
	park() {

		SceneLoader.loadBake(this.target, 'scene')
			.then(pair => {

				if(this.closed === false) {

					this.vehicles.mount(this.sceneBuildModel, pair, this.build);

					// Les caisses vont du tas à la camionnette, puis à l'étal des clients
					if(this.harvest.stall !== null) {
						this.scene.add(this.harvest.mount(this.three.THREE, this.sceneBuildModel, pair, this.material));
					}

					// Un tracteur cliqué lâche trois bouffées par son pot, que le décor dessine
					this.vehicles.getTargets().forEach(tractor => tractor.userData.gesture = () => this.decor.arm('puff'));

					// La remorque ouvre la fiche de ce qu'elle livre, quand l'exercice en livre
					if(this.sheets.has(TownScene.TRAILER)) {
						this.trailers = this.vehicles.getTrailer();
						this.trailers.forEach(trailer => trailer.userData.place = TownScene.TRAILER);
					}

				}

			})
			.catch(error => console.error(error));

	}

	/**
	 * Pose les gens, dont les silhouettes sont dans la paire commune, et pour la présidente et le marchand dans celle du
	 * bourg, déjà chargée, et la fabrique dans les modules des personnages du socle. Les passagers de la montgolfière, de la
	 * paire du bourg (`TownBalloon.mount()`), et la personne à la fenêtre des associés, de la paire commune
	 * (`TownDecor.lookOut()`), se montent par la même fabrique. Les avatars de l'équipe attablée se lisent comme ceux de
	 * l'équipe du plan 3D (`SceneCrew.prepare()`), qui rend null quand l'équipe n'en a aucun ou que leur corps commun ne se
	 * charge pas : la table garde alors ses corps anonymes. À part de park() : ces modules qui n'arrivent pas ne vident pas
	 * les rues, et un chargement coupé laisse les postes vides sans que rien le dise à l'écran.
	 *
	 * Le bourg câble ici la fabrique comme `SceneLoader.create()` le fait pour une scène de cultures, dont il n'a ni le
	 * catalogue ni les modules.
	 */
	populate() {

		Promise.all([SceneLoader.loadBake(this.target, 'scene'), SceneLoader.loadFigure(this.target), SceneLoader.loadBake(this.target, 'town'), SceneCrew.prepare(this.target, { team: this.payload.team ?? [] })])
			.then(([pair, { geometry, figure }, town, avatars]) => {

				if(this.closed === false) {

					const { THREE, addons } = this.three;

					const factory = figure.sceneCreateFigure(THREE, addons, geometry.sceneCreateGeometry(THREE, addons), this.sceneBuildModel);

					this.people.mount(factory, pair, town, avatars);
					this.balloon.mount(factory, town);
					this.decor.lookOut(factory, pair);

				}

			})
			.catch(error => {
				console.error(error);
				this.photo.abandon();
			});

	}

	/**
	 * Coiffe chaque pile de produit de sa photo du catalogue, et les autres du plant de leur espèce. Les espèces se coiffent
	 * dès que le socle des cultures arrive. Les produits l'attendent aussi, et avec lui leurs photos, jusqu'à ce qu'elles
	 * soient toutes là ou que leur attente soit passée (`TownStall.loadPictures()`) : chaque pile prend alors la photo reçue
	 * ou le plant, une fois, et rien ne la remplace ensuite sous les yeux de qui regarde. Un chargement coupé laisse les
	 * piles sans plant ni photo : le bourg se lit sans eux, et rien ne le dit à l'écran.
	 */
	plant() {

		if(this.sales.hasPiles() === false) {
			return;
		}

		const pictures = this.stall.loadPictures();

		SceneLoader.loadCrop(this.target, ['species.get', 'crop.models', 'crop.material', 'crop.pool'])
			.then(socle => {

				if(this.closed) {
					return;
				}

				this.stall.plant(socle, this.ramp, 'plants');

				return pictures.then(pictures => {

					if(this.closed === false) {
						this.stall.plant(socle, this.ramp, 'products', pictures);
					}

				});

			})
			.catch(error => console.error(error));

	}

	/**
	 * Pose le champ de la structure à l'ouest du bourg (`TownField`), sur le socle des cultures, dont la paire commune porte
	 * aussi son véhicule. La liste des noms est ce que `MapSceneField` lit d'un champ monté sans l'équipe du planning, donc des
	 * personnages le seul objet sans os du décor (`figure.prop`). La fabrique des bâtiments composés par la structure
	 * (`building.build`) n'y est pas : le 20/10, il a été décidé que le bourg ne les monte pas, leur forme dans le champ se
	 * tranchant avec les flux, et `TownField.getOutline()` ne leur garde donc pas de place. La liste
	 * reste écrite en clair dans l'appel, comme le socle l'exige de qui le charge (`base/scene/test/ExportSentinel.t.php`),
	 * et Field éprouve que cet appel ne demande pas la fabrique. Sans plan, le champ dessiné se pose sur le plateau, planté
	 * par le même chemin, et la prairie reste nue à l'ouest du bourg. Un chargement coupé laisse le bourg sans champ : il se
	 * lit sans lui, et rien ne le dit à l'écran.
	 */
	sow() {

		const plans = this.payload.plan ?? [];

		if(plans.length === 0 && this.champ === null) {
			return;
		}

		SceneLoader.loadCrop(this.target, ['species.get', 'species.woody', 'crop.models', 'crop.layout', 'crop.scatter', 'crop.material', 'crop.pool', 'crop.tint', 'crop.ridge', 'crop.ridgeGeometry', 'crop.placeRidges', 'fruit.shapes', 'fruit.material', 'fruit.place', 'fruit.harvestedWhole', 'fruit.underground', 'stage.timeline', 'stage.at', 'stage.monday', 'stage.week', 'figure.prop'])
			.then(socle => {

				if(this.closed) {
					return;
				}

				const isMoving = (matchMedia('(prefers-reduced-motion: reduce)').matches === false);

				this.field = new TownField({
					socle,
					sceneBuildModel: this.sceneBuildModel,
					champ: this.champ,
					plans,
					months: this.payload.financialYear.months,
					material: this.material,
					gradientMap: this.ramp,
					outline: this.outline,
					walls: this.walls,
					moving: isMoving
				});

				this.scene.add(this.field.root);

				this.mountStock(socle.baked.index.models);

				// Planté d'un coup, même pendant la lecture : le compte de l'écart des pieds (`TownField.fit()`) l'a laissé sur un
				// autre jour, et la première image le montre au sien
				this.field.show(this.season.date, this.season.path, this.camera);

				// Les noms des cultures sans modèle se tournent vers la caméra quand elle bouge, comme dans le plan 3D
				this.controls.addEventListener('change', () => this.field.face(this.camera));

			})
			.catch(error => console.error(error));

	}

	/**
	 * Le tas du stock devant la porte du hangar, que le champ ne pose qu'avec un plan (`TownField.getHangarDoor()`, où
	 * `models` est l'index de la paire commune), et son étiquette, rangée avec celles des lieux. Un stock nul, du 1er
	 * jour à la clôture, n'a ni tas ni étiquette.
	 */
	mountStock(models) {

		const most = Math.max(this.ledger.stockAt(0), this.ledger.stockAt(this.closes ? 1 : 0));

		if(this.field.hangar === null || this.amount(most) <= 0) {
			return;
		}

		const crate = this.build(TownStock.MODEL);

		if(crate === null) {
			return;
		}

		const { THREE, addons } = this.three;

		const element = document.createElement('div');
		element.className = 'town-scene-label town-scene-place';
		element.innerHTML = '<b></b><small></small>';

		const tag = this.createTag([new addons.CSS2DObject(element), element, 0, TownStock.RANK], this.tags.length);
		this.tags.push(tag);

		// Une cagette vaut une pièce de la trésorerie, ou plusieurs quand le tas passerait `TownStock.MOST`
		this.crate = this.treasury.coin * Math.max(1, Math.ceil(most / this.treasury.coin / TownStock.MOST));

		this.stock = new TownStock(THREE, crate.parts, this.material, TownField.getHangarDoor(models), Math.max(1, Math.round(most / this.crate)), tag);
		this.scene.add(this.stock.root);
		this.disposables.push(this.stock);

		// Le tas se monte après bind(), une fois le champ chargé : son étiquette prend sa clé ici
		this.labelled.set(element, TownStock.KEY);

	}

	/**
	 * Ce que montre le tas à la part `closing` de la clôture (`TownStock.update()`) : son nombre de cagettes, son
	 * montant écrit, la ligne dessous et si la clôture a commencé. Le stock du 1er jour pendant l'exercice, puis celui
	 * de l'inventaire, et ce que l'exercice lui a ajouté ou retiré, à la date de clôture, dès que la clôture commence.
	 *
	 * Cette variation est celle de tous les comptes 3 sur l'exercice, et non la ligne « Variation de stock » de la
	 * carte des écritures du dernier jour : la carte range ses lignes par classe, où le stock d'achats varie par le 603
	 * (classe 60) et le stock produit par le 71, et ne lit que le dernier jour, quand l'à-nouveau peut se solder plus
	 * tôt dans l'exercice.
	 */
	readStock(closing) {

		const value = this.ledger.stockAt(closing);
		const change = this.amount(this.ledger.getStockChange());
		const texts = this.texts.stock;

		let complement = texts.name;

		// Parti de zéro, l'ajout de l'exercice est le stock lui-même : le montant ne se redit pas, la ligne dit sa date
		if(closing > 0 && change !== 0) {
			complement = (this.amount(this.ledger.stockAt(0)) === 0) ? texts.dated : texts.change.replace('{value}', this.signed.format(change));
		}

		// Un stock d'un euro au moins se voit, même quand il vaut moins d'une demi-cagette
		const count = (this.amount(value) > 0) ? Math.max(1, Math.round(value / this.crate)) : 0;

		return [count, this.format.format(this.amount(value)), complement, closing > 0];

	}

	/**
	 * L'étiquette `label` de la scène, telle que spread() l'écarte des autres, `order` disant son rang de création.
	 */
	createTag([label, element, lift, rank], order) {

		const closing = this.closingCard?.label;
		const customers = this.places.places[TownPlaces.CUSTOMERS]?.label;
		const state = this.places.places[TownPlaces.STATE]?.label;

		// Le bâtiment qu'elle nomme, ou le cochon : à côté de lui pour « Les ventes », dessous pour l'État, au-dessus pour les
		// autres (`spread()`). La préfecture se dresse contre le champ, que son nom couvrait posé sur le toit (décidé le
		// 2026-10-31). Le nom d'un bâtiment ne descend pas sur son pied (`foot`), et se tient le pied sur son point, son `lift`
		// à .5, comme dans la maquette : ce `lift` remplace celui de la création des étiquettes. Les salaires, sans bâtiment,
		// ont leur nom à la hauteur de la maquette (`HEIGHTS`), qui en est le centre. Celui des ventes se tient à côté, à
		// mi-hauteur, que `lift` ne change pas
		const entry = this.places.getBuildings().find(building => building.label === label);
		const building = (label === this.pig.label) ? this.pig.bounds : (entry?.corners ?? null);

		let [beside, above, below] = [null, (entry === undefined) ? building : entry.foot, null];
		const place = (this.places.find(label) !== undefined);

		if(label === customers) {
			[beside, above] = [building, null];
		} else if(label === state) {
			[above, below] = [null, building];
		} else if(label === this.curve.label) {
			beside = this.curve.side;
		}

		return {
			label, element, lift: (entry === undefined || beside !== null) ? lift : .5, rank, kept: (label === this.pig.label || label === closing), active: (label !== closing), beside, above, below, gap: (label === this.curve.label) ? TownScene.BESIDE_RESULT : TownScene.BESIDE, edge: (label === this.curve.label) ? 'hide' : 'clamp', order, measured: null, width: 0, height: 0, depth: 0, x: 0, y: 0, pointX: 0, pointY: 0, visible: false, placed: false, empty: false, place, holds: (label === closing), notch: null, form: null, shapes: place, shape: TownScene.WHOLE, shapeShown: TownScene.WHOLE, sizes: null, chrome: null, tied: false, passing: false, crossing: false, aboveBox: null, besideBox: null, belowBox: null, choice: null, chosenFor: 0, repeats: (label === this.treasuryCurve.label), figure: { x: 0, y: 0, width: 0, height: 0 }, avoidsField: (label === this.curve.label || label === this.treasuryCurve.label), avoids: (label === state) ? this.coins.getPileCorners(TownPlaces.STATE) : null, offsetX: 0, offsetY: 0, shownX: null, shownY: null
		};

	}

	/**
	 * Jusqu'où l'étiquette `tag` s'éloigne de sa place pour un cran, en pixels : `LABEL_REACH` pas de cran, sa hauteur plus
	 * `gap`, et pour le nom d'un lieu sur un téléphone (`phone`), pas plus de `LABEL_REACH_SHARE` du canevas haut de `height`.
	 */
	static getReach(tag, gap, height, phone) {

		const reach = TownScene.LABEL_REACH * (tag.height + gap);

		return (phone && tag.place) ? Math.min(reach, TownScene.LABEL_REACH_SHARE * height) : reach;

	}

	/**
	 * Une étiquette n'en recouvre aucune autre, ni rien de ce que `getObstacles()` rend en `obstacles`, d'où que la caméra
	 * regarde, et se tient à `LABEL_EDGE` pixels des bords. Elle s'efface quand son point sort de l'image au-delà de
	 * `LABEL_BEYOND` ou passe derrière la caméra. Elles se posent par rang, la trésorerie, les lieux puis le résultat, et
	 * dans un rang la plus proche d'abord. Chacune garde sa place si elle y est libre. Sinon, le nom d'un objet prend la
	 * première place libre qui le touche (`object`), et à défaut, comme toute autre, le premier cran libre de `NOTCHES`
	 * dans sa portée (`getReach()`). Sans place, elle s'efface et se retire, sauf la trésorerie et la carte des écritures, qui ne cèdent
	 * alors qu'à la page et aux étiquettes déjà posées : le nom du cochon passe sur un bâtiment voisin sans le quitter, la
	 * carte sur le nom d'un lieu que la clôture ne change pas. Aucune ne se pose sur son objet. La pastille d'un lieu suivi,
	 * qui répète son nom (`repeats`), se retire quand il est posé et montré.
	 * L'arrangement se recalcule à chaque image depuis les places des lieux : il ne dépend que de la vue, et deux chemins de
	 * caméra qui finissent au même endroit rendent les mêmes places, sauf pour la carte, qui garde son cran : grande, au
	 * milieu de la frise, elle passerait sinon d'un cran à l'autre à chaque image d'une vue qui glisse, et l'immobilité à
	 * l'écran passe avant ce que le chemin de la caméra lui fait garder. Dans la vue de départ, elle ne le quitte jamais :
	 * pris, elle s'y replie en forme courte si celle-ci y tient, sinon elle s'y efface et y revient en fondu quand il se
	 * libère. Seul ce qui est montré
	 * glisse vers cet arrangement, en `delta` secondes d'image, au lieu d'y sauter. Quand son glissé couperait une autre
	 * étiquette, elle s'efface sur place et revient à la sienne, en gagnant ou perdant `fade` d'opacité par image, d'un coup
	 * à 1. La taille d'une étiquette se mesure quand son intitulé change ou que son montant change de longueur, toutes avant
	 * toute écriture, et sa place se calcule sans rien lire de la page. La carte se mesure une seule fois, ses deux formes
	 * d'une passe (`TownClosingCard.measure()`). Rend ce que les bulles évitent : l'enseigne, l'adresse
	 * tondue dans la prairie, les étiquettes des tas et celles qui sont montrées.
	 */
	spread(delta, fade = 1) {

		// La carte des écritures se mesure à part, une fois (`TownClosingCard.measure()`) : elle se pose à la taille de la boite
		// qu'elle réserve, la plus grande tant qu'elle n'en a choisi aucune, et non à celle de ce qu'elle montre
		const closing = this.closingTag;

		this.closingCard?.measure();
		TownScene.measureTags([...this.tags.filter(tag => tag !== closing), ...this.pileTags, ...this.bubbles.tags], this.familyScale);

		if(closing !== null && closing.form === null && this.closingCard.heights !== null) {
			[closing.width, closing.height] = this.closingCard.getSize(TownClosingCard.WHOLE);
		}

		const { width, height } = this.labels.getSize();
		const gap = TownScene.LABEL_GAP;
		const clamp = (value, size, extent) => Math.max(size / 2 + TownScene.LABEL_EDGE, Math.min(extent - size / 2 - TownScene.LABEL_EDGE, value));

		// Celle qui se tient à côté de son bâtiment se pose à `gap` pixels de son bord droit, à mi-hauteur, celle qui se tient
		// dessous à `gap` pixels de son bas, centrée sur lui. Celle qui nomme un objet ne descend pas plus bas que `gap` pixels
		// au-dessus de lui, à l'aplomb de son point : le cochon, dont le nom est contre la croupe, ou un lieu que la vue
		// écrase, la boite d'un bâtiment montant à l'écran plus haut que son toit. Quand cette place est prise, `find()` lui
		// cherche une des autres places qui touchent l'objet. Elle se compte à la taille de la forme essayée
		const getHome = tag => {

			const { besideBox: beside, aboveBox: above, belowBox: below } = tag;

			if(beside !== null) {
				return [beside.x + beside.width / 2 + tag.gap + tag.width / 2, beside.y];
			}

			if(below !== null) {
				return [below.x, below.y + below.height / 2 + tag.gap + tag.height / 2];
			}

			const homeY = tag.pointY - tag.lift * tag.height;

			return [tag.pointX, (above === null) ? homeY : Math.min(homeY, above.y - above.height / 2 - tag.gap - tag.height / 2)];

		};

		this.camera.updateMatrixWorld();

		const opening = this.getOpeningBox(width, height);

		for(const tag of this.tags) {

			const { x, y, z } = tag.label.getWorldPosition(this.tagPoint).project(this.camera);

			tag.pointX = (x + 1) / 2 * width;
			tag.pointY = (1 - y) / 2 * height;
			tag.depth = z;

			tag.besideBox = (tag.beside === null) ? null : this.getScreenBox(tag.beside, width, height);
			tag.aboveBox = (tag.above === null) ? null : this.getScreenBox(tag.above, width, height);
			tag.belowBox = (tag.below === null) ? null : this.getScreenBox(tag.below, width, height);

			// Une étiquette à plusieurs formes commence chaque image entière (`SHAPES`)
			if(tag.sizes !== null) {
				[tag.width, tag.height] = tag.sizes[TownScene.WHOLE];
			}

			const [homeX, homeY] = getHome(tag);

			tag.x = clamp(homeX, tag.width, width);
			tag.y = clamp(homeY, tag.height, height);
			tag.object = tag.aboveBox;

			// La pastille du solde que la plaque du 1er janvier écarte de sa place se tient contre elle, comme au POC, et non au
			// premier cran libre de sa portée, sous le quai : la plaque devient son objet
			if(tag.repeats && opening !== null && Math.abs(tag.x - opening.x) < (tag.width + opening.width) / 2 + gap && Math.abs(tag.y - opening.y) < (tag.height + opening.height) / 2 + gap) {
				tag.object = opening;
			}

			// Celle qui s'efface au bord n'a pas de place que le bord déplace
			const kept = (tag.edge !== 'hide' || (tag.x === homeX && tag.y === homeY));

			tag.visible = tag.placed = (tag.active && kept && z < 1 && Math.abs(x) < TownScene.LABEL_BEYOND && Math.abs(y) < TownScene.LABEL_BEYOND);

		}

		// En vue d'ensemble, le bourg tient en quelques centaines de pixels, et le quai n'y montre qu'une partie de ses familles :
		// celle qu'il retire de lui-même, sans aucun lieu posé (`spreadPiles()` à blanc), ne garde pas la place de son nom
		// contre le nom d'un lieu qui passe (`crossed`, plus bas). Toute autre étiquette se pose contre la place de chaque
		// famille, pour que la sienne soit dans chaque vue celle qu'elle aurait sans passage (décidé le 2026-11-05)
		const overview = (this.held === 'overview');
		const { letters, overlays, obstacles } = this.getObstacles(width, height);
		const quay = overview ? this.spreadPiles(width, height, gap, letters, obstacles, true) : null;
		const crossed = overview ? obstacles.filter(other => other.family === undefined || quay.includes(other.family)) : obstacles;

		this.guardedBoxes = obstacles.filter(other => other.guarded === true);

		// Le résultat et la pastille de la trésorerie ne se posent pas sur le champ d'un plan (`avoidsField`). Un coin de son
		// enveloppe derrière la caméra la met dans le champ ou tout près : il ne se réserve pas à cette image
		const field = (this.outline === null) ? null : this.getScreenBox(this.outline.corners, width, height);

		// L'étoile du lieu choisi se pose à gauche de son nom, qui ne bouge pas pour elle : les crans de ce nom comptent sa
		// boite, et les étiquettes posées ensuite l'évitent
		const stars = [];

		// La pastille de tête (`repeats`) répète le nom du lieu choisi, que l'étoile désigne et que le ruban suit (`choose()`) :
		// elle lui cède sa place quand il est posé et qu'il était montré à l'image d'avant sans s'effacer (`displayed`). Lire
		// l'image d'avant laisse la pastille en place pendant que le nom entre en fondu, et la laisse revenir dès qu'il
		// s'efface : un nom que la carte des écritures couvre la laisse dire ce qu'il dit. Le cochon choisi, elle dit le solde
		const chosen = this.tags.find(tag => tag.label === this.starLabel && tag.place) ?? null;
		const displayed = tag => (tag.leaving === false && tag.label.visible);
		const echo = tag => ((tag.repeats && chosen !== null && displayed(chosen)) ? chosen : null);

		// Un lieu à 0 € sans ligne de complément n'a rien à dire : il cède sa place à toute autre étiquette, quel que
		// soit son rang. À rang et profondeur égaux, l'ordre de création départage : le tri ne doit rien à l'ordre de
		// l'image précédente. La pastille qui cède se trie juste derrière son nom, sans quoi une étiquette traitée entre
		// les deux éviterait une pastille qui se retire
		const key = tag => (echo(tag) ?? tag);

		// Sur un téléphone, la carte des écritures prend les deux tiers de la largeur du canevas : posée après les lieux, elle
		// n'y trouverait aucune place libre de leurs noms. Elle s'y pose la première, et les noms se replient autour d'elle
		const rank = tag => (tag.holds && this.phone) ? -1 : tag.rank;

		this.tags.sort((tag1, tag2) => {
			const [key1, key2] = [key(tag1), key(tag2)];
			return (key1.empty - key2.empty) || (rank(key1) - rank(key2)) || (key1.depth - key2.depth) || (key1.order - key2.order) || ((tag1.repeats === true) - (tag2.repeats === true));
		});

		// Posée dans son rang (`index`), une étiquette n'a contre elle que celles qui la précèdent. Le nom d'un lieu qui passe
		// (`crossing`) les a toutes contre lui (plus bas)
		const pose = (tag, index, crossing) => {

			// Un obstacle qui porte son étiquette est le titre du ruban, qui dit ce qu'elle dit et qu'elle peut couvrir
			// (`getPlateBoxes()`). La marge d'un demi-pixel garde libre un cran calculé au bord exact d'une voisine
			const fits = (box, boxes) => boxes.every(other => other.label === tag.label || Math.abs(box.x - other.x) > (box.width + other.width) / 2 + gap - .5 || Math.abs(box.y - other.y) > (box.height + other.height) / 2 + gap - .5);
			// Le nom de l'État, posé sous la préfecture, ne se pose pas non plus sur le tas de pièces de son parvis (`avoids`),
			// pas même en point : le tas dit ce que la trésorerie lui a versé, et le nom tomberait sur lui à chaque image où
			// la vue le met sous le bâtiment
			const avoids = (tag.avoids === null) ? null : this.getScreenBox(tag.avoids, width, height);
			const avoided = [...((tag.avoidsField && field !== null) ? [field] : []), ...((avoids === null) ? [] : [avoids])];
			// La carte des écritures ne se pose pas là où elle cacherait en entier la montgolfière sur le vol où celle-ci se replie,
			// lu dans la vue de départ (`TownBalloon.getFallbackSteps()`). Ce vol ne dépend pas d'elle : le vol qui la lit ensuite
			// l'évite, ou se replie sur lui. Son balancement et la montée d'un clic déplacent chaque pas de `sink` à `climb`, et la
			// carte ne contient la nacelle à aucune hauteur de cet écart : chaque écart se compte jusqu'au plus proche des centres
			// qu'elle balaie, un axe après l'autre, ce qui refuse aussi une place où elle ne tiendrait qu'à deux hauteurs
			// différentes, jamais l'inverse
			const steps = (tag.holds && this.held === 'start') ? this.flightSteps : [];
			const apart = (value, from, low, high) => Math.max(0, from + Math.min(low, high) - value, value - from - Math.max(low, high));
			const hides = (x, y, tall) => steps.some(step => apart(x, step.x, step.sink.x, step.climb.x) + step.width / 2 <= tag.width / 2 && apart(y, step.y, step.sink.y, step.climb.y) + step.height / 2 <= tall / 2);
			const clear = (x, y, boxes, tall = tag.height) => fits({ x, y, width: tag.width, height: tall }, [...boxes, ...avoided]) && (tag.label !== this.starLabel || fits(TownStar.getBox(x, y, tag.width), boxes)) && hides(x, y, tall) === false;
			const labels = crossing ? [...this.tags.filter(other => other !== tag && other.placed), ...((tag.label === this.starLabel) ? [] : stars)] : [...this.tags.slice(0, index).filter(other => other.placed), ...stars];
			const against = crossing ? crossed : obstacles;
			const placed = [...against, ...labels];

			// Points 14 et 15 de R2a : la trésorerie, posée la première, n'a ici contre elle que des obstacles. Elle passe sur un
			// bâtiment plutôt que de se retirer, jamais sous la fiche, la barre ou les boutons : quand ils couvrent sa place et
			// toute sa portée, elle se retire comme les autres. Celle qui passe sur un bâtiment évite aussi les étiquettes déjà
			// posées, son objet (`owner`) et ce que la scène protège (`guarded`). La carte des écritures passe seule sur le nom
			// d'un lieu que la clôture ne change pas (`place`, et pas `kept`) : elle est le sujet de la clôture, et sur un petit
			// canevas les lieux lui prennent toute sa portée. Jamais sur un lieu dont elle écrit la ligne. Elle passe sur la
			// pastille du solde (`repeats`) : les écritures du 31 décembre ne déplacent pas d'argent, la carte le dit elle-même,
			// la pastille n'apprend donc rien de neuf pendant la clôture, et la carte du dernier jour répète ce montant juste
			// après. Elle ne se pose jamais sur son montant, qui reste lisible (décidé le 2026-10-29)
			const yields = other => (tag.holds && ((other.place === true && other.kept === false) || other.repeats === true));
			const figures = labels.filter(other => other.repeats === true && yields(other)).map(other => ({ ...other.figure, x: other.x + other.figure.x, y: other.y + other.figure.y }));
			const covered = crossing ? [...overlays, ...labels, ...against.filter(other => other.building !== true || other.owner === tag.label)] : [...overlays, ...labels.filter(other => yields(other) === false), ...figures, ...against.filter(other => other.owner === tag.label || other.guarded === true)];

			// Sa place à sa taille, et, pour la carte, le cran qu'elle tenait, au même écart de sa place, et s'il passait sur un
			// bâtiment. Le point d'un lieu (`POINT`) passe sur un bâtiment comme une étiquette gardée : il ne cache rien de ce
			// qu'il couvre, et c'est le seul signe qui reste d'un lieu sans place
			const settle = form => {

				const home = [tag.x, tag.y];
				const held = (tag.holds && tag.notch !== null) ? [clamp(home[0] + tag.notch[0], tag.width, width), clamp(home[1] + tag.notch[1], tag.height, height), tag.notch[2]] : null;
				const passes = (tag.kept || form === TownScene.POINT || crossing);

				// Sa place, puis le premier cran libre, et, gardée, la première place ou le premier cran libre de la page et des
				// étiquettes
				const find = () => {

					// Le nom d'un objet essaie d'abord les places qui le touchent : au-dessus de lui, glissé d'une demi-largeur, puis à
					// sa droite ou à sa gauche, toujours à `gap` pixels de lui. Un cran entier plus haut, il se lirait comme le nom du
					// voisin. Gardé, le nom du cochon passe sur un bâtiment voisin plutôt que de le quitter ; celui d'un lieu, sans
					// place qui le touche, prend un cran comme les autres
					if(tag.object !== null) {

						const { x: objectX, y: objectY, width: objectWidth, height: objectHeight } = tag.object;
						const [left, right, top] = [objectX - objectWidth / 2 - tag.gap - tag.width / 2, objectX + objectWidth / 2 + tag.gap + tag.width / 2, objectY - objectHeight / 2 - tag.height / 2];
						const sides = [[tag.x, tag.y], [tag.x + tag.width / 2, tag.y], [tag.x - tag.width / 2, tag.y], [right, top], [left, top], [right, objectY], [left, objectY]]
							.map(([x, y]) => [clamp(x, tag.width, width), clamp(y, tag.height, height)]);

						const side = sides.find(([x, y]) => clear(x, y, placed));

						if(side !== undefined) {
							return [...side, false];
						}

						const over = passes ? sides.find(([x, y]) => clear(x, y, covered)) : undefined;

						if(over !== undefined) {
							return [...over, true];
						}

						// Un cran plus loin, elle ne se lirait plus comme son nom : gardée ou liée, elle essaie sa forme suivante, ou se
						// retire. Le point d'un lieu cherche encore un cran, le seul signe qu'il en reste
						if(tag.kept || tag.tied) {
							return null;
						}

					}

					if(clear(tag.x, tag.y, placed)) {
						return [tag.x, tag.y, false];
					}

					const reach = TownScene.getReach(tag, gap, height, this.phone);

					// Les crans à deux pas tombent pile sur la portée : l'arrondi de leur distance les prendrait une image et les
					// refuserait la suivante. Ils gardent la même marge d'un demi-pixel que `fits()`
					const notches = TownScene.NOTCHES
						.map(([across, down]) => [clamp(tag.x + across * (tag.width + gap), tag.width, width), clamp(tag.y + down * (tag.height + gap), tag.height, height)])
						.filter(([x, y]) => Math.hypot(x - home[0], y - home[1]) <= reach + .5);

					const notch = notches.find(([x, y]) => clear(x, y, placed));

					if(notch !== undefined) {
						return [...notch, false];
					}

					const over = passes ? [home, ...notches].find(([x, y]) => clear(x, y, covered)) : undefined;

					return (over === undefined) ? null : [...over, true];

				};

				// Posée, la carte ne quitte plus son cran dans la vue de départ : pris, elle s'efface sur place, et revient en fondu
				// quand il se libère. Le vol l'a lue à cette place, et passer ailleurs la poserait sur lui (décidé le 2026-10-29).
				// Aucune autre vue ne montre le vol, et elle y cherche sa place comme toute étiquette. Le cran est libre de ce qui
				// l'a fait prendre : il ne l'est pas que de la page quand il est sur un bâtiment
				const keeps = (held !== null && this.held === 'start');
				const spot = (tag.visible && labels.includes(echo(tag)) === false) ? (keeps ? (clear(held[0], held[1], held[2] ? covered : placed) ? held : null) : find()) : null;

				return { home, held, spot, keeps };

			};

			// La carte des écritures choisit sa forme à sa première place : toutes ses lignes si elles y tiennent, sinon leur total
			// seul (`TownClosingCard.getForms()`), posée par le haut, où ses lignes grandissent ensuite sans la déplacer. Sans
			// place pour la forme courte, elle ne se montre pas. Chaque forme part de sa place à elle, au-dessus de son point.
			// Un lieu et le tas du stock essaient de même leurs formes (`getShapes()`), chacune à sa place, et se retirent quand le
			// point lui-même n'en a pas. Toute autre étiquette se pose en un passage, à sa taille
			const choosing = (tag.holds && tag.form === null);
			const shapes = (tag.sizes === null) ? [null] : TownScene.getShapes(tag);
			const forms = choosing ? ((this.closingCard.heights === null) ? [] : this.closingCard.getForms()) : (crossing ? shapes.slice(0, shapes.indexOf(tag.placed ? tag.shape : TownScene.POINT)) : shapes);
			const chosen = tag.choice;
			const first = [tag.x, tag.y, tag.width, tag.height];
			let [home, held, spot, keeps] = [[tag.x, tag.y], null, null, false];

			tag.choice = null;

			for(const form of forms) {

				if(choosing) {
					[tag.width, tag.height] = this.closingCard.getSize(form);
					[tag.x, tag.y] = [clamp(tag.pointX, tag.width, width), clamp(tag.pointY - tag.lift * tag.height, tag.height, height)];
				} else if(form !== null) {
					[tag.width, tag.height] = TownScene.getShapeSize(tag, form);
					const [homeX, homeY] = getHome(tag);
					[tag.x, tag.y] = [clamp(homeX, tag.width, width), clamp(homeY, tag.height, height)];
				}

				({ home, held, spot, keeps } = settle(form));

				// Son cran pris dans la vue de départ, la carte entière se replie en forme courte dans le même coin, qui tient dans
				// la boite entière : une boite qui rétrécit ne cache pas une nacelle qu'elle ne cachait pas. Elle ne redevient pas
				// entière, et sa boite change au plus une fois, ce qui retrace au plus une fois le vol (décidé le 2026-10-29). Elle
				// garde son haut et sa place à l'écran : son écart à sa place, qui se compte depuis son pied, change de ce dont sa
				// hauteur rétrécit
				if(spot === null && keeps && tag.visible && tag.form === TownClosingCard.WHOLE) {

					const short = this.closingCard.getSize(TownClosingCard.SHORT)[1];
					const top = held[1] - (tag.height - short) / 2;

					if(clear(held[0], top, held[2] ? covered : placed, short)) {

						const offsetY = held[1] - home[1];

						tag.form = TownClosingCard.SHORT;
						tag.height = short;
						this.closingCard.hold(TownClosingCard.SHORT);

						home = [home[0], clamp(tag.pointY - tag.lift * short, short, height)];
						spot = [held[0], top, held[2]];
						tag.notch = [spot[0] - home[0], spot[1] - home[1], spot[2]];

						if(tag.shownY !== null) {
							tag.shownY += tag.notch[1] - offsetY;
						}

					}

				}

				if(spot === null) {
					continue;
				}

				// Elle ne se montre qu'à la forme et au cran qu'elle a tenus `TownClosingCard.SETTLE` secondes de suite, et
				// choisit de nouveau d'ici là : une étiquette qui entre avec la clôture, ou s'y allonge, ne pèse pas encore à sa
				// première image, et prendrait ensuite la place choisie (décidé le 2026-10-29)
				if(choosing) {

					tag.choice = [form, spot[0] - home[0], spot[1] - home[1]].join(' ');
					tag.chosenFor = (tag.choice === chosen) ? tag.chosenFor + delta : 0;

					if(tag.chosenFor >= TownClosingCard.SETTLE) {
						tag.form = form;
						this.closingCard.hold(form);
					} else {
						spot = null;
					}

				} else if(form !== null) {
					tag.shape = form;
				}

				break;

			}

			// Le nom qui ne passe nulle part garde ce que sa première pose lui a donné
			if(crossing && spot === null) {
				[tag.x, tag.y, tag.width, tag.height] = first;
				return;
			}

			tag.placed ||= crossing;

			// Sans place, elle n'a pas d'arrivée : elle s'efface sur celle qu'elle tenait, sans en reprendre aucune, et dans la forme
			// qu'elle y montrait, `shape`, que seule une place trouvée change
			if(spot === null) {

				tag.placed = false;

				if(tag.sizes !== null) {
					[tag.width, tag.height] = TownScene.getShapeSize(tag, tag.shape);
					const [homeX, homeY] = getHome(tag);
					home = [tag.x, tag.y] = [clamp(homeX, tag.width, width), clamp(homeY, tag.height, height)];
				}

			} else {
				[tag.x, tag.y] = spot;
			}

			tag.passing = (spot !== null && spot[2]);
			tag.crossing = crossing;

			if(tag.holds && keeps === false) {
				tag.notch = (spot === null) ? null : [tag.x - home[0], tag.y - home[1], spot[2]];
			}

			tag.offsetX = tag.x - home[0];
			tag.offsetY = tag.y - home[1];

			// Le nom qui passe emporte son étoile, la seule
			if(tag.placed && tag.label === this.starLabel) {
				if(crossing) {
					stars.length = 0;
				}
				stars.push(TownStar.getBox(tag.x, tag.y, tag.width));
			}

		};

		this.tags.forEach((tag, index) => pose(tag, index, false));

		// En vue d'ensemble, le nom d'un lieu qui n'a pas tenu entier passe sur le bâtiment d'un autre lieu plutôt que de se
		// réduire, jamais sur son propre pied, une plaque, ce que la scène protège, une étiquette ni la page. Il se pose après
		// toutes les autres, qui gardent ce qu'elles ont pris sans passer : il ne retire personne, pas même un point, et dans
		// une forme plus courte que la sienne il garde celle-ci. Hors de la vue d'ensemble, aucun nom ne passe (décidé le
		// 2026-11-05) : la vue de départ ne fait passer aucun nom, et un geste non plus, le cadrage étant alors celui
		// de l'utilisateur
		if(overview) {
			this.tags
				.filter(tag => tag.place && tag.sizes !== null && tag.visible && (tag.placed === false || tag.shape !== TownScene.WHOLE))
				.forEach(tag => pose(tag, null, true));
		}

		// Les étiquettes des tas se posent après celles des lieux, comme au POC, autour des lettres et des places d'arrivée :
		// un lieu et un tas qui visent la même place, le lieu la prend. Ce que rend spreadPiles(), à la suite de ce qu'il
		// reçoit, ce sont les lettres et les tas, que les bulles évitent. Les obstacles, que l'étiquette d'un tas ne couvre pas
		// davantage qu'un lieu, n'en font pas partie : les bulles ont les leurs (`getBubbleBoxes()`)
		const taken = this.tags.filter(tag => tag.placed);
		const piles = this.spreadPiles(width, height, gap, [...letters, ...taken], obstacles).filter(box => taken.includes(box) === false);

		// L'étiquette des écritures du 31 décembre, posée, se lit dans la vue de départ que la caméra tient, au lieu où elle va :
		// le vol l'évite. Elle n'en sort qu'une fois retirée, et ne le retrace que quand elle a assez bougé
		// (`TownBalloon.hasMoved()`), par la même relecture que la fiche et la carte (`readOverlays()`), pas à chaque image. Sa
		// boite ne grandit pas avec ses lignes, et ne rétrécit qu'une fois, quand elle se replie en forme courte : le vol ne la
		// relit qu'à ce moment-là tant qu'elle tient son cran
		let cover = this.flightCover;

		if(closing === null || closing.active === false) {
			cover = null;
		} else if(this.held === 'start' && closing.placed && closing.width > 0) {
			cover = { x: closing.x, y: closing.y, width: closing.width, height: closing.height };
		}

		// Le premier terme laisse la comparaison aux images où quelque chose a changé, et n'appelle pas `TownBalloon` là où le
		// vol n'est pas chargé
		if(cover !== this.flightCover && TownBalloon.hasMoved(this.flightCover, cover)) {
			this.flightCover = cover;
			this.obstaclesStale = true;
		}

		// Sans plan, le vol de la montgolfière se retrace au-dessus des étiquettes du quai, une fois toutes mesurées, dans la vue
		// de départ que la caméra tient
		if(this.flightStale && this.held === 'start' && this.pileTags.every(tag => tag.width > 0)) {
			this.flightStale = false;
			this.traceFlight(this.getQuayBoxes(), this.stall.getChoiceCorners(this.camera).map(corners => this.getScreenBox(corners, width, height)).filter(box => box !== null));
		}

		// Toutes les places d'arrivée sont libres entre elles, et une étiquette ne prend une place que libre
		// des arrivées, de ce qui est déjà montré et de ce que montrait l'image d'avant. Celle dont le glissé couperait une autre
		// s'efface donc sur la place qu'elle tenait et revient à la sienne quand elle s'y voit seule. Celle qui passe sur un
		// bâtiment (`passing`) n'a contre elle que ce qu'elle n'a pas le droit de couvrir : la page et ce que la scène protège.
		// Chacune s'y tient contre les obstacles de sa pose : le nom de la seconde passe sans la place d'une famille que le quai
		// retire en vue d'ensemble, où il peut s'être posé (`crossed`), toute autre avec elle, faute de quoi la place qu'il a
		// prise l'effacerait sans retour
		const settled = this.tags.filter(tag => tag.placed && tag.width > 0);
		const fences = [obstacles, crossed].map(against => {
			const standing = against.filter(other => overlays.includes(other) || other.guarded === true);
			return { against, standing, arrived: [...against, ...settled], passed: [...standing, ...settled] };
		});
		const before = this.tags.flatMap(tag => tag.drawn ?? []);
		const shown = [];
		const glide = 1 - Math.exp(-delta * TownScene.LABEL_GLIDE);

		for(const tag of this.tags) {

			// CSS2DRenderer cache une étiquette retirée : celle qu'il n'a pas encore attachée reste montrée, pour se mesurer
			if(tag.width === 0) {
				continue;
			}

			if(tag.visible === false) {
				tag.label.visible = false;
				tag.drawn = null;
				continue;
			}

			const fence = fences[tag.crossing ? 1 : 0];
			const [homeX, homeY] = [tag.x - tag.offsetX, tag.y - tag.offsetY];
			const free = (x, y, ...lists) => lists.flat().every(other => (other.tag ?? other).label === tag.label || Math.abs(homeX + x - other.x) >= (tag.width + other.width) / 2 || Math.abs(homeY + y - other.y) >= (tag.height + other.height) / 2);

			// L'écart montré rejoint l'écart calculé : posé d'emblée à la première image, comme au retour d'un fondu, glissé ensuite.
			// La trésorerie placée ne s'efface pas en route : passée la première, elle est montrée avant les autres, qui
			// s'effacent devant elle. Sans place, la page couvrant toute sa portée, elle s'efface comme les autres
			if(tag.kept && tag.placed) {

				if(tag.shownX === null) {
					[tag.shownX, tag.shownY, tag.fade] = [tag.offsetX, tag.offsetY, 0];
				} else {
					[tag.shownX, tag.shownY] = [tag.shownX + (tag.offsetX - tag.shownX) * glide, tag.shownY + (tag.offsetY - tag.shownY) * glide];
				}

				tag.leaving = false;

			} else if(tag.shownX === null) {
				[tag.fade, tag.leaving] = [0, true];
			} else if(tag.leaving === false) {

				const [x, y] = [tag.shownX + (tag.offsetX - tag.shownX) * glide, tag.shownY + (tag.offsetY - tag.shownY) * glide];

				if(tag.placed && free(x, y, tag.passing ? fence.passed : fence.arrived, shown, before)) {
					[tag.shownX, tag.shownY] = [x, y];
				} else {
					tag.leaving = true;
				}

			}

			// Elle s'efface tout à fait si une autre a pris sa place, ce que la caméra ou un montant peut faire, ou si un obstacle,
			// qui ne cède rien, s'y pose
			if(tag.leaving) {

				tag.fade = free(tag.shownX, tag.shownY, tag.passing ? fence.standing : fence.against, shown, before) ? Math.max(0, tag.fade - fade) : 0;

				// Seule une étiquette placée à cette image revient, posée ; celle qui n'a pas de place oublie la sienne
				if(tag.fade === 0 && tag.placed === false) {
					[tag.shownX, tag.shownY] = [null, null];
				} else if(tag.fade === 0 && free(tag.offsetX, tag.offsetY, tag.passing ? fence.passed : fence.arrived, shown, before)) {
					[tag.shownX, tag.shownY, tag.leaving] = [tag.offsetX, tag.offsetY, false];
				}

			}

			if(tag.leaving === false) {
				tag.fade = Math.min(1, tag.fade + fade);
			}

			if(tag.shape !== tag.shapeShown) {
				tag.element.classList.toggle('town-scene-short', tag.shape === TownScene.SHORT);
				tag.element.classList.toggle('town-scene-dot', tag.shape === TownScene.POINT);
				tag.shapeShown = tag.shape;
			}

			tag.drawn = null;
			tag.label.visible = (tag.fade > 0);
			tag.element.style.opacity = tag.fade;

			if(tag.label.visible) {
				shown.push(tag.drawn = { tag, x: homeX + tag.shownX, y: homeY + tag.shownY, width: tag.width, height: tag.height });
			}

			// CSS2DRenderer pose une étiquette par son centre, compté en part de sa taille. La carte des écritures se pose par le haut
			// de sa boite, où ses lignes grandissent
			const drawn = (tag === closing) ? this.closingCard.getHeight() : tag.height;

			tag.label.center.set(
				.5 - (homeX + tag.shownX - tag.pointX) / tag.width,
				.5 - (homeY + tag.shownY - (tag.height - drawn) / 2 - tag.pointY) / drawn
			);

		}

		return [...piles, ...this.tags.filter(tag => tag.width > 0 && tag.label.visible)];

	}

	/**
	 * Ce que les étiquettes des lieux et du résultat évitent, dans l'ordre où chaque chose prend sa place, en boites de pixels
	 * d'un canevas de `width` × `height` : chaque source de `addObstacles()`, et l'enseigne du fond. Rend aussi à part
	 * l'enseigne et l'adresse tondue dans la prairie, `letters`, et la fiche, la barre et les boutons, `overlays`, les
	 * seuls auxquels la trésorerie cède quand sa portée est prise. Appelée par spread() une fois les étiquettes mesurées et
	 * leurs points projetés : elle ne lit rien de la page.
	 */
	getObstacles(width, height) {

		// L'adresse tondue dans la prairie, dans la boite que ses coins prennent à l'écran
		const letters = this.decor.getLetterBoxes().map(corners => this.getScreenBox(corners, width, height)).filter(box => box !== null);

		// Rien ne se pose sur l'enseigne du fond, comme dans la maquette (ETI-42)
		const sign = this.decor.getSignCorners().map(corners => this.getScreenBox(corners, width, height)).filter(box => box !== null);

		return {
			letters: [...letters, ...sign],
			overlays: this.overlays,
			// Un texte tondu dans la pelouse se lit sous une étiquette de lieu, comme l'adresse tondue du POC : il n'en écarte
			// aucune, alors que les tas et les bulles, qui le reçoivent par `letters`, le laissent à découvert
			obstacles: [...this.obstacleSources.flatMap(source => source(width, height)), ...sign]
		};

	}

	/**
	 * Enregistre une source d'obstacles : une fonction qui rend, à chaque image, des boites de pixels `{ x, y, width, height }`
	 * centrées, pour un canevas de `width` × `height`. Une boite qui porte le `label` d'une étiquette dit ce qu'elle dit,
	 * comme le titre du ruban (`getPlateBoxes()`), et seule cette étiquette peut la couvrir.
	 * C'est par là qu'entre tout objet de la scène qu'une étiquette ne couvre pas.
	 */
	addObstacles(source) {
		this.obstacleSources.push(source);
	}

	// La boite à l'écran de points du plateau, ou null si l'un d'eux est derrière la caméra
	getScreenBox(corners, width, height) {

		let [left, top, right, bottom] = [Infinity, Infinity, -Infinity, -Infinity];

		for(const corner of corners) {

			const { x, y, z } = this.tagPoint.set(...corner).project(this.camera);

			if(z >= 1) {
				return null;
			}

			left = Math.min(left, (x + 1) / 2 * width);
			right = Math.max(right, (x + 1) / 2 * width);
			top = Math.min(top, (1 - y) / 2 * height);
			bottom = Math.max(bottom, (1 - y) / 2 * height);

		}

		return { x: (left + right) / 2, y: (top + bottom) / 2, width: right - left, height: bottom - top };

	}

	// Une plaque des frises qui passerait sous l'en-tête ou la barre (`bands`) s'efface, hors de la couche que la caméra montre
	hidePlatesUnderBands({ width, height }) {

		const plates = this.plates.filter(({ sprite }) => sprite.visible);
		const touches = (box, other) => Math.abs(box.x - other.x) < (box.width + other.width) / 2 && Math.abs(box.y - other.y) < (box.height + other.height) / 2;

		TownPlate.getShownCorners(plates, this.camera, this.plateAxis, this.tagPoint).forEach((corners, index) => {
			const box = this.getScreenBox(corners, width, height);
			plates[index].sprite.layers.set(+(box !== null && this.bands.some(band => touches(box, band))));
		});

	}

	// Les plaques de l'étalage et des frises sont dessinées dans la scène : aucune étiquette ne se pose sur elles, sauf une
	// plaque des frises trop basse pour se lire (`TownPlate.getLegible()`), ou effacée. Celles de l'étalage restent toutes,
	// parce qu'une pile se clique par elles. Le titre du ruban montré porte l'étiquette de la pastille de tête, qui dit la
	// même chose et peut le couvrir quand la tête arrive au bout du ruban
	getPlateBoxes(width, height) {

		// `getShownCorners()` rend un coin par plaque montrée, dans leur ordre : les plaques reçues déjà triées de la même façon,
		// chaque coin retrouve sa plaque, et son étiquette, par son rang
		const plates = this.plates.filter(({ sprite }) => sprite.visible && sprite.layers.isEnabled(0));
		const labels = new Map([[this.treasuryCurve.getTitlePlate(), this.treasuryCurve.label]]);
		const legible = TownPlate.getLegible(height);

		return [
			...this.stall.getPlateCorners(this.camera).map(corners => this.getScreenBox(corners, width, height)),
			...TownPlate.getShownCorners(plates, this.camera, this.plateAxis, this.tagPoint)
				.map((corners, index) => ({ box: this.getScreenBox(corners, width, height), label: labels.get(plates[index]) }))
				.filter(({ box }) => box?.height >= legible)
				.map(({ box, label }) => ({ ...box, label }))
		].filter(box => box !== null);

	}

	/**
	 * Ce que la scène montre et qu'aucune étiquette ni aucune bulle ne couvre, en boites de pixels d'un canevas de
	 * `width` × `height` : la table des salaires et chacun de ses convives, la place de l'étiquette de chaque tas du quai,
	 * le tas de stock et le champ dessiné. Les étiquettes du quai se posent à ces places par construction
	 * (`spreadPiles()`), et ne les lisent pas, marquées `pile`. Celle du stock se tient contre son tas, qu'elle nomme
	 * (`mountStock()`). Toutes sont marquées `guarded` : une étiquette gardée qui passe sur un bâtiment ne passe pas sur elles
	 * (`spread()`). Le tas lui-même n'en fait pas partie : une étiquette de `spread()`, le nom d'un lieu au premier chef, passe
	 * sur le pied d'un tas sans cacher le nom de la famille ni son montant. Les bulles évitent le tas entier (`getBubbleBoxes()`).
	 * La place d'une étiquette du quai porte son étiquette (`family`) : en vue d'ensemble, celle que le quai retire ne la garde
	 * pas (`spread()`)
	 */
	getProtectedBoxes(width, height) {

		const field = (this.drawnCorners === null) ? [] : [this.drawnCorners];
		const stock = (this.stock === null) ? [] : [this.stock.getCorners()];
		const picnic = [...this.decor.getTableCorners(), ...this.people.getGuestCorners()];
		const piles = this.pileTags.map(tag => [this.getPileNameBox(tag, width, height), tag]).map(([box, family]) => (box === null) ? null : { ...box, family });

		return [
			...picnic.map(corners => this.getScreenBox(corners, width, height)),
			...piles,
			...[...stock, ...field].map(corners => this.getScreenBox(corners, width, height))
		].flatMap(box => (box === null) ? [] : [{ pile: false, ...box, guarded: true }]);

	}

	// Un tas du quai et la place de son étiquette au-dessus de lui (`spreadPiles()`), en boite de pixels d'un canevas de
	// `width` × `height`. Une étiquette pas encore mesurée n'a pas de place
	getPileBox(tag, width, height) {

		const box = this.getScreenBox(tag.pile.box, width, height);

		if(box === null) {
			return null;
		}

		const above = (tag.width === 0) ? 0 : tag.height * this.familyScale + TownScene.PILE_AIR;
		const [top, bottom] = [box.y - box.height / 2 - above, box.y + box.height / 2];

		return { x: box.x, y: (top + bottom) / 2, width: Math.max(box.width, tag.width * this.familyScale), height: bottom - top };

	}

	// La place de l'étiquette d'un tas du quai, de son pied à `PILE_AIR` pixels du haut du tas jusqu'à son haut, aussi large
	// que la place du tas entier (`getPileBox()`), marquée `pile`, ou null quand l'étiquette n'est pas encore mesurée. Les
	// lieux se posent avant les tas, comme au POC : sans cette place, un nom posé au-dessus du quai cacherait la famille qu'il
	// ne couvre pas
	getPileNameBox(tag, width, height) {

		const box = this.getPileBox(tag, width, height);

		if(box === null || tag.width === 0) {
			return null;
		}

		const above = tag.height * this.familyScale + TownScene.PILE_AIR;

		return { x: box.x, y: box.y - box.height / 2 + above / 2, width: box.width, height: above, pile: true };

	}

	// Ce qu'une bulle évite, en boites de pixels d'un canevas de `width` × `height` : les étiquettes posées, `placed`, ce que
	// pose le canevas, les plaques des frises, le cochon, ce que la scène protège, lu par la pose des étiquettes de la même
	// image (`guardedBoxes`), dont chaque tas du quai entier avec la place de son étiquette tient lieu de cette seule place :
	// une bulle prend pour places possibles les bords de ce qu'elle évite, et ceux de la place de l'étiquette la poseraient sur
	// les flancs du tas. Pas les bâtiments : elle voyage par-dessus
	getBubbleBoxes(width, height, placed) {

		const pig = this.getScreenBox(this.pig.getBuilding().corners, width, height);
		const piles = this.pileTags.map(tag => this.getPileBox(tag, width, height)).filter(box => box !== null);

		return [...placed, ...this.overlays, ...this.getPlateBoxes(width, height), ...((pig === null) ? [] : [pig]), ...this.guardedBoxes.filter(box => box.pile !== true), ...piles];

	}

	// La plaque du 1er janvier que le ruban de la trésorerie montre, en boite de pixels d'un canevas de `width` × `height`, ou
	// null quand aucune ne se montre
	getOpeningBox(width, height) {

		const plates = this.treasuryCurve.openingPlates.filter(({ sprite }) => sprite.visible && sprite.layers.isEnabled(0));

		if(plates.length === 0) {
			return null;
		}

		return this.getScreenBox(TownPlate.getShownCorners(plates, this.camera, this.plateAxis, this.tagPoint)[0], width, height);

	}

	// Les bâtiments des lieux et le cochon, devant la caméra, chacun avec l'étiquette qui le nomme (`owner`). Aucune autre
	// étiquette ne passe devant, sauf, en vue d'ensemble, le nom d'un lieu sur le bâtiment d'un autre lieu (`building`,
	// `spread()`). Le nom d'un lieu passe sur le haut de son bâtiment, qui porte donc son `label`, jamais sur son pied
	// (`foot`) : il se lit sur le toit, comme dans la maquette, sans cacher ce qui se passe devant la porte. Le nom du
	// cochon, contre sa croupe, ne le couvre pas
	getBuildingBoxes(width, height) {

		const pig = this.pig.getBuilding();
		const buildings = this.places.getBuildings().flatMap(({ label, corners, foot }) => [{ corners: foot, owner: label, building: true }, ...((foot === corners) ? [] : [{ corners, owner: label, label, building: true }])]);

		return [{ corners: pig.corners, owner: pig.label }, ...buildings]
			.map(({ corners, ...names }) => [this.getScreenBox(corners, width, height), names])
			.flatMap(([box, names]) => (box === null) ? [] : [{ ...box, ...names }]);

	}

	/**
	 * Relit ce que les fiches, la barre et les boutons couvrent du canevas, en boites de pixels du canevas, et à part
	 * l'en-tête et la barre (`bands`). Ce qui ne le touche pas, comme la fiche et la barre posées sous le plateau d'un
	 * téléphone, n'y entre pas. Appelée en tête de `frame()`, avant toute écriture de l'image, et seulement quand l'un d'eux
	 * a changé (`obstaclesStale`).
	 */
	readOverlays() {

		const canvas = this.target.getBoundingClientRect();
		const read = selector => Array.from(this.container.qsa(selector), node => node.getBoundingClientRect())
			.filter(rect => rect.width > 0 && rect.left < canvas.right && rect.right > canvas.left && rect.top < canvas.bottom && rect.bottom > canvas.top)
			.map(rect => ({ x: (rect.left + rect.right) / 2 - canvas.left, y: (rect.top + rect.bottom) / 2 - canvas.top, width: rect.width, height: rect.height }));

		this.overlays = read(TownScene.OVERLAYS);
		this.bands = read(TownScene.BANDS);
		this.flightBands = { head: read('.town-scene-head')[0] ?? null, card: read('.town-scene-lastday')[0] ?? null, tools: read('.town-scene-tools')[0] ?? null };

		this.obstaclesStale = false;

		// Sans plan, le vol de la montgolfière se retrace encore sur le quai (`spread()`)
		this.flightStale = this.drawnField;
		this.traceFlight();

	}

	// Le vol de la montgolfière dans la vue de départ (`TownBalloon.getCourse()`), rien avant le premier redimensionnement
	traceFlight(families = [], plates = []) {

		if(this.size === null) {
			return;
		}

		const { width, height, below } = this.size;
		const sign = this.decor.getSignCorners().flat();

		const bands = { ...this.flightBands, sign: (sign.length === 0) ? null : TownScene.getPoseTop(this.poses.start, sign, height, this.tagPoint), families, plates };

		// La carte des écritures lit le vol de repli du seul tracé qui porte le quai : celui qui l'attend encore longerait
		// d'autres bords, et le cran qu'elle tient se jugerait une image sur un autre vol
		if(this.closingTag !== null && this.flightStale === false) {
			this.flightSteps = this.balloon.getFallbackSteps(this.poses.start.eye, { width, height }, bands);
		}

		// La borne du bas du ciel est celle de la carte du dernier jour, mais sur le canevas et non le conteneur, et sans étalage
		// le haut de la barre de lecture quand elle est posée sur le canevas
		this.balloon.trace(this.poses.start.eye, { width, height }, {
			...bands,
			covers: (this.flightCover === null) ? [] : [this.flightCover],
			bound: TownScene.getLastDayBound(this.stall.hasPiles(), TownScene.getPoseTop(this.poses.start, this.stall.getTop(), height, this.tagPoint)) ?? height - below
		});

	}

	// Les étiquettes du quai que `spreadPiles()` montre, en boites de pixels centrées, lues sur leur point, leur centre et
	// l'échelle commune
	getQuayBoxes() {

		return this.pileTags
			.filter(tag => tag.label.visible && tag.width > 0)
			.map(tag => {

				const [width, height] = [tag.width * this.familyScale, tag.height * this.familyScale];

				return { x: tag.pointX + (.5 - tag.label.center.x) * width, y: tag.pointY + (.5 - tag.label.center.y) * height, width, height };

			});

	}

	/**
	 * Mesure chaque étiquette de `tags` dont l'intitulé change ou dont une ligne, montant ou complément, change de longueur.
	 * Celle du quai se garde à l'échelle 1 : sa mesure se divise par l'échelle commune en vigueur, `familyScale`, que `spreadPiles()` écrit ensuite.
	 */
	static measureTags(tags, familyScale) {

		for(const tag of tags) {

			// Son intitulé et la longueur de chacune de ses lignes, montant et complément compris : deux textes de même longueur
			// totale n'ont pas la même largeur dès que l'intitulé change, et une ligne qui nait change la hauteur
			const measured = [tag.element.firstChild.textContent, ...Array.from(tag.element.children, line => line.textContent.length)].join(':');

			if(measured !== tag.measured) {

				const offsetWidth = tag.element.offsetWidth;

				// CSS2DRenderer n'attache une étiquette qu'à son premier rendu : jusque-là elle ne mesure rien, et se remesure à l'image suivante
				if(offsetWidth > 0) {
					const scale = tag.scaled ? familyScale : 1;
					tag.measured = measured;
					tag.width = offsetWidth / scale;
					tag.height = tag.element.offsetHeight / scale;

					// Une étiquette du quai repliée ne montre plus sa forme entière : la largeur de celle-ci ne se lit que lorsqu'elle
					// est dépliée (`spreadPiles()`)
					if(tag.folded === false) {
						tag.fullWidth = tag.width;
					}

					// Le montant de la pastille du solde, le dernier enfant de son étiquette (`TownTreasuryCurve`), compté depuis son
					// centre et lu dans la même passe : la carte des écritures passe sur la pastille, jamais sur lui. Avant sa première
					// mesure, il est vide comme elle (`createTag()`)
					if(tag.repeats) {
						const { offsetLeft, offsetTop, offsetWidth: figureWidth, offsetHeight: figureHeight } = tag.element.lastChild;
						tag.figure = { x: (offsetLeft + figureWidth / 2) / scale - tag.width / 2, y: (offsetTop + figureHeight / 2) / scale - tag.height / 2, width: figureWidth / scale, height: figureHeight / scale };
					}

					if(tag.shapes) {
						TownScene.measureShapes(tag);
					}
				}

			}

		}

	}

	/**
	 * Les formes qu'essaie une étiquette à plusieurs formes, dans l'ordre de `SHAPES`. Un lieu à 0 € sans ligne de
	 * complément passe de sa forme entière au point : son montant seul, « 0 € », ne dirait rien
	 */
	static getShapes(tag) {
		return (tag.empty === true) ? [TownScene.WHOLE, TownScene.POINT] : TownScene.SHAPES;
	}

	/**
	 * La taille de chaque forme d'une étiquette à plusieurs formes (`SHAPES`), lue dans la forme qu'elle montre : ses lignes
	 * l'une sous l'autre, et ce que son cadre ajoute autour, filet et marges. Entière, elle a la largeur de sa plus longue ligne
	 * et la somme de leurs hauteurs ; courte, celle de son montant seul, que la feuille laisse dans le flux. Le point ne montre
	 * pas son cadre : le cadre se garde de la mesure d'avant
	 */
	static measureShapes(tag) {

		const lines = Array.from(tag.element.children, line => [line.offsetWidth, line.offsetHeight]);
		const { offsetWidth: figureWidth, offsetHeight: figureHeight } = tag.element.querySelector('b');
		const [wholeWidth, wholeHeight] = [Math.max(...lines.map(([lineWidth]) => lineWidth)), lines.reduce((total, [, lineHeight]) => total + lineHeight, 0)];

		if(tag.shapeShown !== TownScene.POINT) {
			const [contentWidth, contentHeight] = (tag.shapeShown === TownScene.SHORT) ? [figureWidth, figureHeight] : [wholeWidth, wholeHeight];
			tag.chrome = [tag.element.offsetWidth - contentWidth, tag.element.offsetHeight - contentHeight];
		}

		const [chromeWidth, chromeHeight] = tag.chrome;

		tag.sizes = {
			[TownScene.WHOLE]: [wholeWidth + chromeWidth, wholeHeight + chromeHeight],
			[TownScene.SHORT]: [figureWidth + chromeWidth, figureHeight + chromeHeight]
		};

		[tag.width, tag.height] = TownScene.getShapeSize(tag, tag.shapeShown);

	}

	// La taille de la forme `shape` d'une étiquette à plusieurs formes, mesurée (`measureShapes()`)
	static getShapeSize(tag, shape) {
		return (shape === TownScene.POINT) ? [TownScene.DOT, TownScene.DOT] : tag.sizes[shape];
	}

	// Le plus haut que des points du plateau montent à l'écran, en pixels depuis le haut du canevas : les coins d'un volume,
	// ou les sommets d'un modèle
	getScreenTop(points, height) {
		return Math.min(...points.map(([x, y, z]) => (1 - this.tagPoint.set(x, y, z).project(this.camera).y) / 2 * height));
	}

	/**
	 * Pose chaque étiquette d'un tas du quai au-dessus de lui, son pied à `PILE_AIR` pixels de ce qu'il occupe à l'écran,
	 * et rend la place que chacune prend, à la suite de `taken`, les boites déjà prises : l'enseigne, l'adresse et les places
	 * d'arrivée des étiquettes des lieux. `obstacles`, ce que les étiquettes des lieux évitent (`getObstacles()`), se tient
	 * à l'écart comme `taken` sans être rendu : les bâtiments des lieux et le cochon, les plaques de l'étalage et des frises,
	 * ce que pose le canevas, l'enseigne et ce que la scène protège (`getProtectedBoxes()`), la place de leurs étiquettes exceptée.
	 * Elles prennent toutes la même échelle, `familyScale`, réglée ici sur l'écart de leurs tas à l'écran. Aucune ne couvre
	 * son tas, une voisine, ce que porte `taken` ni un obstacle : celle qui n'a pas cette place se retire, comme celle dont
	 * le tas est sorti du canevas. Les tas passent par montant décroissant à l'instant montré (`weight`), ceux qui n'ont
	 * encore rien en dernier, dans l'ordre du quai : la place va au plus gros montant. Près d'un bord, elle glisse le long
	 * de lui et s'en tient à `gap` pixels. Quand l'étiquette entière ne se lit plus, toutes se replient debout
	 * (`FAMILY_FOLD`) : plus hautes, elles montent au plus jusqu'au pied de l'enseigne, que
	 * `taken` porte, jamais dessus. Repliées, plutôt que d'en retirer une qui y bute, elles rapetissent ensemble, au plus
	 * jusqu'à `foldedYield` de leur échelle.
	 * Appelée par spread() une fois les étiquettes des lieux posées, et en vue d'ensemble une fois avant, à blanc (`dry`) :
	 * elle ne lit rien de la page. À blanc, elle rend seulement les étiquettes qui auraient leur place, sans les poser ni
	 * changer d'échelle. Le repli du quai, qui ne dépend que de l'écart de ses tas, s'y fait comme dans la passe qui pose,
	 * et une étiquette qui y change de forme ne mesure rien dans l'une comme dans l'autre.
	 */
	spreadPiles(width, height, gap, taken, obstacles = [], dry = false) {

		const placed = [...taken];

		for(const tag of this.pileTags) {
			const point = tag.label.getWorldPosition(this.tagPoint).project(this.camera);
			tag.pointX = (point.x + 1) / 2 * width;
			tag.pointY = (1 - point.y) / 2 * height;
		}

		const quay = this.pileTags;
		const closest = Math.min(...quay.slice(1).map((tag, index) => Math.abs(tag.pointX - quay[index].pointX)));

		// Le quai se replie tout entier quand la plus large de ses étiquettes entières passerait sous FAMILY_FOLD, et se déplie
		// dès qu'elle tient : la décision se prend sur la forme entière, quelle que soit celle montrée. Une étiquette qui change
		// de forme se remesure (`remeasurePile()`)
		const whole = quay.filter(tag => tag.fullWidth > 0);

		if(whole.length > 0) {

			const folded = ((closest - TownScene.FAMILY_AIR) / Math.max(...whole.map(tag => tag.fullWidth)) < TownScene.FAMILY_FOLD);

			for(const tag of quay) {

				if(tag.folded !== folded) {
					tag.folded = folded;
					tag.element.classList.toggle('town-scene-folded', folded);
					tag.element.firstChild.textContent = folded ? tag.pile.shortName : tag.pile.name;
					TownScene.remeasurePile(tag);
				}

			}

		}

		// Une étiquette que CSS2DRenderer n'a pas encore attachée, ou qui vient de changer de forme, ne mesure rien et ne prend
		// aucune place
		const measured = quay.filter(tag => tag.width > 0);

		// Le tri garde l'ordre des tas entre deux montants égaux
		const tags = [...measured].sort((tag1, tag2) => tag2.pile.weight - tag1.pile.weight);
		const tops = new Map(tags.map(tag => [tag, this.getScreenTop(tag.pile.box, height)]));

		// Un lieu à 0 € sans ligne de complément (`empty`) n'a rien à dire et cède sa place à une famille, qui dit ce que le tas a
		// couté : il se retire, comme devant toute autre étiquette (`spread()`). La place protégée de chaque étiquette du quai
		// (`pile`) ne la gêne pas, elle se pose sur la sienne
		const blocking = [...placed.filter(other => other.empty !== true), ...obstacles.filter(other => other.pile !== true)];

		// La place de chaque étiquette à l'échelle `scale`, par montant décroissant, sans rien écrire : celle qui n'a pas la sienne
		// n'en a aucune
		const place = scale => {

			const spots = new Map();

			for(const tag of tags) {

				const [shownWidth, shownHeight] = [tag.width * scale, tag.height * scale];

				const x = Math.max(shownWidth / 2 + gap, Math.min(width - shownWidth / 2 - gap, tag.pointX));
				const y = tops.get(tag) - TownScene.PILE_AIR - shownHeight / 2;
				const spot = { x, y, width: shownWidth, height: shownHeight, scaled: true };

				const inside = (tag.pointX >= 0 && tag.pointX <= width && tag.pointY <= height && y >= shownHeight / 2 + gap && shownWidth + 2 * gap <= width);

				if(inside && [...blocking, ...spots.values()].every(other => TownScene.isPileApart(spot, other, gap))) {
					spots.set(tag, spot);
				}

			}

			return spots;

		};

		// Les étiquettes du quai, côte à côte au-dessus de leurs tas, prennent la même échelle : la plus large tient dans le plus
		// petit écart entre deux tas voisins à l'écran, moins FAMILY_AIR, entre FAMILY_FLOOR et FAMILY_CEILING, ou
		// FAMILY_FOLDED_CEILING repliées, arrondie au centième
		let scale = this.familyScale;

		if(measured.length > 0) {
			const widest = Math.max(...measured.map(tag => tag.width));
			const ceiling = quay.some(tag => tag.folded) ? TownScene.FAMILY_FOLDED_CEILING : TownScene.FAMILY_CEILING;
			scale = Math.round(100 * Math.max(TownScene.FAMILY_FLOOR, Math.min(ceiling, (closest - TownScene.FAMILY_AIR) / widest))) / 100;
		}

		let spots = place(scale);

		// Debout, une étiquette monte d'autant plus haut que sa lettre est grande, et bute sur l'enseigne ou sur une voisine.
		// Plutôt que d'en perdre une, tout le quai rapetisse d'un centième à la fois, jusqu'à ce que reparaissent toutes celles
		// qui tiennent à `foldedYield` de son échelle (`resize()`). Ce qui ne tient pas à cette taille se retire sans rien faire
		// rapetisser
		if(quay.some(tag => tag.folded)) {

			const least = Math.max(TownScene.FAMILY_FLOOR, Math.round(100 * scale * this.foldedYield) / 100);

			if(least < scale) {

				const kept = [...place(least).keys()];

				while(scale > least && kept.some(tag => spots.has(tag) === false)) {
					scale = Math.round(100 * scale - 1) / 100;
					spots = place(scale);
				}

			}

		}

		if(dry) {
			return [...spots.keys()];
		}

		// L'échelle ne s'écrit que lorsqu'elle change : chaque écriture refait la mise en page de toutes les étiquettes
		if(scale !== this.familyScale) {
			this.familyScale = scale;
			this.labels.domElement.style.setProperty('--town-family-scale', String(scale));
		}

		for(const tag of tags) {

			if(tag.reshaped) {
				tag.reshaped = false;
				tag.element.style.visibility = '';
			}

			const spot = spots.get(tag);

			tag.label.visible = (spot !== undefined);

			if(spot === undefined) {
				continue;
			}

			for(const other of placed) {
				if(other.empty === true && other.placed === true && TownScene.isPileApart(spot, other, gap) === false) {
					other.placed = false;
				}
			}

			// CSS2DRenderer pose une étiquette par son centre, compté en part de sa taille
			tag.label.center.set(.5 - (spot.x - tag.pointX) / spot.width, .5 - (spot.y - tag.pointY) / spot.height);

			placed.push(spot);

		}

		return placed;

	}

	// Une étiquette du quai posée en `spot` se tient-elle à l'écart de `other` ? Deux familles voisines se tiennent à l'air
	// que leur échelle leur laisse, et à `gap` pixels de toute autre boite
	static isPileApart(spot, other, gap) {
		const space = (other.scaled === true) ? TownScene.FAMILY_AIR : gap;
		return Math.abs(spot.x - other.x) >= (spot.width + other.width) / 2 + space || Math.abs(spot.y - other.y) >= (spot.height + other.height) / 2 + space;
	}

	// Une étiquette du quai dont la feuille change la taille se remesure à l'image suivante (`measureTags()`) : d'ici là elle
	// ne prend aucune place, et reste dans la page sans se voir, CSS2DRenderer ne laissant dans la page que les étiquettes
	// montrées, et une étiquette hors de la page ne mesurant rien
	static remeasurePile(tag) {
		tag.measured = null;
		tag.width = 0;
		tag.reshaped = true;
		tag.label.visible = true;
		tag.element.style.visibility = 'hidden';
	}

	showMonth(month) {

		const selected = this.container.qs('[data-town-month="'+ month +'"]');

		// Le mois allumé reste en vue sur une frise qui déborde, le premier avec la borne d'ouverture qui le précède : sa place
		// se mesure avant toute écriture
		const center = (month === 0) ? 0 : selected.offsetLeft - this.monthsRow.offsetLeft - (this.monthsRow.clientWidth - selected.offsetWidth) / 2;

		this.container.qsa('[data-town-month]', button => {
			button.classList.toggle('selected', button === selected);
			button.classList.toggle('is-past', Number(button.dataset.townMonth) < month);
		});
		this.monthsRow.scrollLeft = center;
		this.scroll.shade();

		// Le mois change la largeur de l'en-tête, que les étiquettes évitent
		this.head.qs('[data-town-head="month"]').textContent = this.texts.head.months[month];
		this.obstaclesStale = true;

	}

	/**
	 * La clôture d'un exercice clos à sa part `closing`, de 0 à 1 : l'en-tête dit sa date au lieu du mois, la borne au bout de
	 * la frise s'allume, la carte des écritures montre ses lignes l'une après l'autre, et la carte du dernier jour monte
	 * `LAST_DAY` après sa fin, à l'horloge `now` de la page. Un exercice ouvert n'en a rien.
	 */
	showClosing(closing, now) {

		if(this.closes === false) {
			return;
		}

		const closes = (closing > 0);

		if(closes !== this.headClosing) {

			this.headClosing = closes;
			this.head.qs('[data-town-head="month"]').textContent = closes ? this.texts.head.closing : this.texts.head.months[this.month];
			this.container.qs('[data-town-end]').classList.toggle('selected', closes);
			this.obstaclesStale = true;

			// La carte des écritures dit le résultat en tête : l'étiquette du résultat lui cède la clôture, au lieu de chercher sa
			// place contre la sienne au même socle
			if(this.closingTag !== null) {
				this.closingTag.active = closes;
				this.resultTag.active = (closes === false);
			}

		}

		this.closingCard?.update(closing);

		const ended = (this.time === this.getEnd());
		this.endedAt = ended ? (this.endedAt ?? now) : null;

		const shown = (ended && now - this.endedAt >= TownScene.LAST_DAY);

		if(shown !== this.lastDayShown) {
			this.lastDayShown = shown;
			this.lastDayCard.classList.toggle('hide', shown === false);
			this.fitLastDay();
			this.obstaclesStale = true;
		}

	}

	/**
	 * Retire de la carte du dernier jour ce qui la ferait passer sa borne (`getLastDayCut()`), une fois montrée et entière :
	 * ses mesures se lisent toutes avant que ses classes s'écrivent. Sur un téléphone, rien ne la borne.
	 */
	fitLastDay() {

		if(this.closes === false || this.lastDayShown === false || this.lastDayFitted) {
			return;
		}

		const card = this.lastDayCard;
		const style = getComputedStyle(card);
		const note = card.qs('[data-town-lastday="note"]').getBoundingClientRect().bottom - card.qs('.util-figures-line').getBoundingClientRect().bottom;

		// La borne compte le cadre de la carte, que scrollHeight ne compte pas
		const room = (style.maxHeight === 'none') ? Infinity : parseFloat(style.maxHeight) - (card.offsetHeight - card.clientHeight);
		const cut = TownScene.getLastDayCut(card.scrollHeight, note, room);

		this.container.classList.toggle('town-scene-lastday-brief', cut >= 1);
		this.container.classList.toggle('town-scene-lastday-terse', cut >= 2);
		this.lastDayFitted = true;

	}

	/**
	 * Un onglet caché ne reçoit aucune entrée de ResizeObserver : la frise décidée à son premier dessin, avant que la barre
	 * ait pris sa largeur, se redécide quand la page redevient visible.
	 */
	bindVisibility(signal) {

		document.addEventListener('visibilitychange', () => {
			if(document.visibilityState === 'visible') {
				this.fitMonths();
			}
		}, { signal });

	}

	/**
	 * Montre la frise entière, mois resserrés jusqu'à leur plancher (`getMonthFloor()`), dès qu'elle tient dans la place que
	 * la barre lui donne, et la laisse défiler sinon, chaque mois à sa largeur. Quand seule la borne d'ouverture l'en empêche,
	 * celle-ci se pose au-dessus de la barre : elle ne fait jamais perdre un mois. Cette place se lit sur la frise, sous l'une
	 * ou l'autre forme : qui déborde a toute la place, et entière, la frise ne mesure jamais moins que ses mois à leur
	 * plancher, si bien que la décision ne bat pas d'une forme à l'autre. La borne rentre d'abord dans la frise, parce qu'une
	 * frise courte, sans elle, ne s'étire jamais jusqu'à la place que la borne lui demanderait : la forme dépendrait du chemin.
	 * Cette seule écriture, puis toutes les mesures, puis les écritures.
	 */
	fitMonths() {

		this.container.classList.toggle('town-scene-start-above', false);

		const row = this.monthsRow;
		const range = row.ownerDocument.createRange();

		const labels = Array.from(row.qsa('[data-town-month]'), month => {
			range.selectNodeContents(month);
			return range.getBoundingClientRect().width;
		});

		const [start] = Array.from(row.qsa('[data-town-start]'), mark => mark.getBoundingClientRect().width);

		// Celle de clôture, qu'un exercice ouvert n'a pas
		const [end = 0] = Array.from(row.qsa('[data-town-end]'), mark => mark.getBoundingClientRect().width);

		const room = row.getBoundingClientRect().width;
		const floor = TownScene.getMonthFloor(room, labels, end);
		const startFits = (TownScene.getMonthFloor(room, labels, start + end) !== null);

		this.container.classList.toggle('town-scene-months-whole', floor !== null);
		this.container.classList.toggle('town-scene-start-above', floor !== null && startFits === false);

		if(floor === null) {
			this.container.style.removeProperty('--town-scene-month-floor');
		} else {
			this.container.style.setProperty('--town-scene-month-floor', floor +'px');
		}

	}

	/**
	 * Écrit les chiffres de la carte du dernier jour, qui ne changent pas : le solde et le résultat de l'exercice, puis ce
	 * qu'ils étaient à l'ouverture et avant les écritures du dernier jour, et les totaux de l'exercice. Sa montée finie, elle
	 * a sa place, que les étiquettes évitent.
	 */
	fillLastDay() {

		const texts = this.texts.result.lastDayCard;
		const card = this.lastDayCard;
		const write = (key, text) => card.qs('[data-town-lastday="'+ key +'"]').textContent = text;
		// Le solde et le résultat posent leur data-town-lastday sur le chiffre, dont la valeur reçoit le montant
		const value = key => card.qs('[data-town-lastday="'+ key +'"] > .util-figure-value');
		const euros = value => this.format.format(this.amount(value));

		const balance = this.treasury.balances[this.treasury.months - 1];
		const { income, expense, result } = this.result.getClosing();
		const before = this.result.getBeforeLastDay();
		const lastDay = this.result.getLastDayTotal();

		value('balance').textContent = euros(balance);
		write('opening', texts.opening.replace('{value}', euros(this.treasury.opening)));
		value('result').textContent = this.signed.format(this.amount(result));
		write('before', texts.before.replace('{value}', this.signed.format(this.amount(before))));
		write('note', texts.note.replace('{value}', this.signed.format(lastDay)).replace('{income}', euros(income)).replace('{expense}', euros(expense)));

		value('balance').classList.toggle('town-scene-negative', this.amount(balance) < 0);
		value('result').classList.toggle('town-scene-negative', this.amount(result) < 0);

		card.addEventListener('animationend', () => this.obstaclesStale = true, { signal: this.listeners.signal });

	}

	/**
	 * Nomme sous le mois la saison du plan que montre le champ, et se vide quand il n'en montre aucun : le champ dessiné
	 * n'est le plan d'aucune saison.
	 */
	showSeason() {

		const season = (this.field !== null && this.field.plans.has(this.field.season)) ? this.field.season : null;

		if(season !== this.headSeason) {
			this.headSeason = season;
			this.head.qs('[data-town-head="season"]').textContent = (season === null) ? '' : this.texts.head.season.replace('{value}', season);
			this.obstaclesStale = true;
		}

	}

	close() {

		this.closed = true;

		this.renderer?.setAnimationLoop(null);
		this.observer?.disconnect();
		this.listeners.abort();
		this.scroll?.dispose();
		this.controls?.dispose();
		this.field?.dispose();
		this.field = null;

		// Le champ dessiné ne se monte que par copies de ses pièces (`TownField.getDrawnParts()`) : les siennes sont hors de la scène
		this.champ?.parts.forEach(part => part.geometry.dispose());

		this.scene?.traverse(object => {
			if(object.isMesh) {
				object.geometry.dispose();
			}
		});

		this.disposables.forEach(disposable => disposable.dispose());
		this.disposables = [];

		this.labels?.domElement.remove();

		if(this.renderer !== null) {
			this.renderer.dispose();
			this.renderer.forceContextLoss();
			this.renderer.domElement.remove();
		}

		this.renderer = null;
		this.labels = null;
		this.observer = null;
		this.scroll = null;
		this.controls = null;
		this.scene = null;
		this.camera = null;

	}

}

/**
 * La carte des écritures du dernier jour d'un exercice clos, posée pendant sa clôture à l'angle du socle du résultat : une
 * ligne par classe, de la charge la plus lourde au plus gros produit, qui se montrent l'une après l'autre, et dont les
 * montants refont à l'euro ce que le dernier jour change au résultat. Les classes sous `MINIMUM` euros se regroupent en
 * une ligne « Autres écritures » quand elles sont au moins deux à côté d'une classe qui atteint le seuil. Une classe ouvre
 * la fiche de son écriture, sous la clé `closing:<classe>` ; la ligne des autres écritures ouvre la fiche du résultat,
 * comme la carte, qui les nomme une à une.
 */
class TownClosingCard {

	static KEY = 'closing:';

	// Ce qu'une écriture du dernier jour change au moins au résultat pour avoir sa ligne, en euros, comme au POC
	static MINIMUM = 1000;

	// Le temps qu'elle tient la même forme au même cran avant de se montrer, en secondes : trois images à la cadence la plus
	// lente que compte `spread()`, dont le pas plafonne à 0,1 s (`frame()`). Une étiquette qui entre avec la clôture ne pèse
	// qu'à l'image où elle se mesure, après celle où CSS2DRenderer l'attache (`measureTags()`) : plus tôt, la carte se
	// montrerait une image, puis s'effacerait sous elle (décidé le 2026-10-29)
	static SETTLE = .3;

	// La ligne des classes qui n'ont pas la leur
	static OTHERS = 'others';

	// Ses deux formes : toutes ses lignes, ou leur total seul quand elles ne tiennent pas. Elle ne montre jamais une partie
	// de ses lignes, qui ferait lire un effet faux sur le résultat (décidé le 2026-10-29)
	static WHOLE = 'whole';
	static SHORT = 'short';

	static getKey(number) {
		return TownClosingCard.KEY + number;
	}

	static getClass(place) {
		return (typeof place === 'string' && place.startsWith(TownClosingCard.KEY)) ? place.slice(TownClosingCard.KEY.length) : null;
	}

	/**
	 * Les lignes de la carte, parmi celles de `TownResult.getLastDay()`, dans l'ordre où elles se montrent, chacune avec
	 * `shown`, le montant qu'elle écrit, à l'euro. Quand au moins deux classes restent sous `MINIMUM` à côté d'une classe
	 * qui l'atteint, elles se regroupent dans `OTHERS`, qui porte dans `classes` chacune avec son `shown` ; une classe seule
	 * sous le seuil, ou toutes, gardent leur ligne. Les lignes à zéro ne s'écrivent pas.
	 */
	static getLines(lastDay) {

		const small = lastDay.filter(({ effect }) => Math.abs(effect) < TownClosingCard.MINIMUM);
		const grouped = (small.length >= 2 && small.length < lastDay.length);

		const lines = grouped ?
			[...lastDay.filter(line => small.includes(line) === false), { class: TownClosingCard.OTHERS, effect: TownResult.cents(small.reduce((total, { effect }) => total + effect, 0)) }] :
			[...lastDay];

		// Le total est celui du panneau et des fiches (`TownResult.getTotal()`), et la ligne des autres écritures, la dernière,
		// se répartit entre ses classes au montant qu'elle écrit
		const shown = TownClosingCard.round(lines, TownResult.getTotal(lastDay));
		const members = grouped ? TownClosingCard.round(small, shown[lines.length - 1]) : [];

		return lines
			.map((line, index) => (line.class === TownClosingCard.OTHERS) ?
				{ ...line, shown: shown[index], classes: small.map((member, rank) => ({ ...member, shown: members[rank] })) } :
				{ ...line, shown: shown[index] })
			.filter(line => line.shown !== 0)
			.sort((line1, line2) => line1.effect - line2.effect);

	}

	/**
	 * Les montants de `lines` à l'euro, au plus fort reste, pour qu'ils fassent `total` : chacun prend l'euro inférieur,
	 * puis les euros qui manquent vont aux plus forts restes, à reste égal à la plus petite classe. Aucun ne s'écarte
	 * ainsi d'un euro de sa valeur, au prix d'un euro d'écart possible avec la fiche de sa classe, qui arrondit seule.
	 * Calculé en centimes entiers, pour qu'aucun reste ne porte d'erreur de flottant.
	 */
	static round(lines, total) {

		const floors = lines.map(({ effect }) => Math.floor(TownResult.getCents(effect) / 100));
		const rests = lines.map(({ effect }, index) => TownResult.getCents(effect) - floors[index] * 100);
		const missing = total - floors.reduce((sum, floor) => sum + floor, 0);

		const ranks = lines
			.map((line, index) => index)
			.sort((index1, index2) => (rests[index2] - rests[index1]) || String(lines[index1].class).localeCompare(String(lines[index2].class)))
			.slice(0, missing);

		return floors.map((floor, index) => (floor + (ranks.includes(index) ? 1 : 0)) || 0);

	}

	/**
	 * Ce que les lignes `lines` changent ensemble au résultat, de la première seule à toutes : la ligne de total de la forme
	 * courte, que la clôture cumule comme elle montre les lignes. Le dernier refait le total du dernier jour à l'euro
	 * (`TownResult.getTotal()`), puisque les montants des lignes s'arrondissent pour le faire (`getLines()`).
	 */
	static getSums(lines) {
		return lines.map((line, index) => lines.slice(0, index + 1).reduce((sum, { shown }) => sum + shown, 0));
	}

	/**
	 * `names` nomme chaque classe, `format` écrit un montant signé, et `point` est le pied de la carte dans la scène. En tête,
	 * elle dit le résultat de l'exercice, que l'étiquette du résultat cède pendant la clôture (`TownScene.showClosing()`) :
	 * au 31 décembre, une seule carte se pose contre le socle (décidé le 2026-10-30). `result` le nomme (`name`) et donne les
	 * montants qu'il écrit au début et au bout de la clôture (`amounts`), dont le plus long fixe sa largeur.
	 */
	constructor(addons, lines, { title, others, total }, names, format, point, result) {

		this.element = document.createElement('div');
		this.element.className = 'town-scene-label town-scene-closing';

		// Transparente jusqu'à ce que `spread()` l'ait mesurée et placée, comme toute étiquette à sa première image
		this.element.style.opacity = 0;

		// Le résultat se lit comme une ligne de total, au poids du titre, sa puce à son sens
		this.result = document.createElement('div');
		this.result.className = 'town-scene-closing-line town-scene-closing-total';

		const resultName = document.createElement('span');
		resultName.textContent = result.name;

		this.resultAmount = document.createElement('b');

		this.result.append(resultName, this.resultAmount);

		this.heading = document.createElement('strong');
		this.heading.textContent = title;

		this.element.append(this.result, this.heading);

		// Une classe ouvre sa fiche, les autres écritures n'en ont pas : leur ligne n'est pas un lien
		this.lines = lines.map(({ class: number, shown }) => {

			const line = document.createElement((number === TownClosingCard.OTHERS) ? 'div' : 'a');
			line.className = 'town-scene-closing-line hide';
			line.classList.toggle('town-scene-negative', shown < 0);

			if(number !== TownClosingCard.OTHERS) {
				line.dataset.townPlace = TownClosingCard.getKey(number);
			}

			const name = document.createElement('span');
			name.textContent = (number === TownClosingCard.OTHERS) ? others : names[number];

			const amount = document.createElement('b');
			amount.textContent = format(shown);

			line.append(name, amount);
			this.element.append(line);

			return line;

		});

		// La ligne de total de la forme courte, après les lignes, pour que la mesure lise les deux formes d'une passe
		this.total = document.createElement('div');
		this.total.className = 'town-scene-closing-line town-scene-closing-total hide';

		const totalName = document.createElement('span');
		totalName.textContent = total;

		this.totalAmount = document.createElement('b');

		this.total.append(totalName, this.totalAmount);
		this.element.append(this.total);

		this.sums = TownClosingCard.getSums(lines);
		this.format = format;
		this.resultAmounts = result.amounts;

		this.label = new addons.CSS2DObject(this.element);
		this.label.position.set(...point);

		// Les lignes que la clôture a atteintes, la forme où elle s'est posée et ce qu'elle en montre. Sa largeur, sa hauteur
		// à chaque nombre de lignes, de 0 à toutes, et celle de sa forme courte se mesurent une fois (`measure()`)
		this.reached = 0;
		this.form = TownClosingCard.WHOLE;
		this.shown = null;
		this.width = 0;
		this.heights = null;
		this.shortHeight = 0;

	}

	/**
	 * Mesure sa largeur, toutes lignes et le total montrés, sa hauteur à chaque nombre de lignes et celle de sa forme courte,
	 * dans la même passe : tout se montre, se lit, puis reprend son état. C'est le seul calcul de la page qu'elle force, une
	 * fois par mesure, pour se poser dès sa première image à la taille qu'elle prendra. CSS2DRenderer la cache sans la
	 * retirer de la page : elle se mesure aussi cachée, une fois qu'il l'y a attachée.
	 */
	measure() {

		if(this.heights !== null || this.element.isConnected === false) {
			return;
		}

		const display = this.element.style.display;

		this.element.style.display = '';
		this.element.style.width = '';
		[...this.lines, this.total].forEach(line => line.classList.remove('hide'));

		// Le total s'écrit au plus long de ses cumuls, et le résultat au plus long de ses montants, que la largeur des deux
		// formes doit tenir. Le résultat reprend ensuite celui de l'image
		const longest = texts => texts.reduce((kept, text) => (text.length > kept.length) ? text : kept, '');
		const resultAmount = this.resultAmount.textContent;

		this.totalAmount.textContent = longest(this.sums.map(this.format));
		this.resultAmount.textContent = longest(this.resultAmounts);

		// Ce qui suit le total, marge et bord, se compte depuis le bas de la carte entière. Le total de la forme courte prend la
		// place de la première ligne, sous le titre
		const below = this.element.offsetHeight - this.total.offsetTop - this.total.offsetHeight;

		this.width = this.element.offsetWidth;
		this.heights = [this.heading, ...this.lines].map(child => child.offsetTop + child.offsetHeight + below);
		this.shortHeight = this.lines[0].offsetTop + this.total.offsetHeight + below;

		this.element.style.display = display;
		this.resultAmount.textContent = resultAmount;
		this.shown = null;
		this.show();

	}

	// Écrit le résultat de l'exercice à cette image, `amount` déjà formé
	showResult(amount, negative) {

		if(amount !== this.resultAmount.textContent) {
			this.resultAmount.textContent = amount;
			this.result.classList.toggle('town-scene-negative', negative);
		}

	}

	// Les formes qu'elle essaie, de la plus grande à la plus petite. Sans place pour la courte, elle ne se montre pas
	getForms() {
		return [TownClosingCard.WHOLE, TownClosingCard.SHORT];
	}

	// La boite de sa forme `form`, que lisent les autres étiquettes et le vol. Les deux formes prennent la largeur de
	// l'entière : une autre largeur demanderait un second calcul de la page
	getSize(form) {
		return [this.width, (form === TownClosingCard.WHOLE) ? this.heights.at(-1) : this.shortHeight];
	}

	// Sa hauteur à ce qu'elle montre. `spread()` ne la lit qu'à une carte qui a une largeur, et sa largeur ne vient que de sa
	// mesure (`measure()`), rejouée en tête de chaque `spread()`
	getHeight() {
		return (this.form === TownClosingCard.SHORT && this.reached > 0) ? this.shortHeight : this.heights[(this.form === TownClosingCard.WHOLE) ? this.reached : 0];
	}

	/**
	 * Se tient dans la forme `form` où elle s'est posée, à sa largeur.
	 */
	hold(form) {
		this.form = form;
		this.element.style.width = this.width +'px';
		this.show();
	}

	/**
	 * Montre ce que la part `closing` de la clôture a atteint : la ligne `index` arrive passé la part `(index + .5) / (n + 1)`,
	 * comme au POC, la dernière avant la fin. La forme courte en montre le total cumulé.
	 */
	update(closing) {
		this.reached = this.lines.filter((line, index) => closing > (index + .5) / (this.lines.length + 1)).length;
		this.show();
	}

	// Montre les lignes atteintes dans la forme entière, leur total dans la courte
	show() {

		const shown = this.form +' '+ this.reached;

		if(shown === this.shown) {
			return;
		}

		this.shown = shown;

		const short = (this.form === TownClosingCard.SHORT);

		this.lines.forEach((line, index) => line.classList.toggle('hide', short || index >= this.reached));
		this.total.classList.toggle('hide', short === false || this.reached === 0);

		if(short && this.reached > 0) {
			this.totalAmount.textContent = this.format(this.sums[this.reached - 1]);
			this.total.classList.toggle('town-scene-negative', this.sums[this.reached - 1] < 0);
		}

	}

}

/**
 * La trésorerie de la charge, lue dans le temps de la scène : le solde à chaque instant, la valeur
 * d'une pièce, et les pièces qui entrent et sortent mois par mois.
 */
class TownTreasury {

	// Le rapport des flux des lieux à la trésorerie au-delà duquel ces flux font la valeur d'une pièce. Un lieu lit toutes les
	// lignes d'une écriture qui touche la trésorerie : une écriture qui récapitule un exercice sur une petite ligne de
	// trésorerie met la scène en dizaines de milliers de pièces. 3 corrige ce défaut sans toucher un exercice qui ne le montre
	// pas : relevé le 2026-11-03 sur la base de dev, le rapport vaut 61 sur l'exercice fautif, 2,74 au plus sur les 81 autres
	static FLOWS_BEYOND = 3;

	constructor({ opening, in: entries, out: exits, balance, lowest }, monthLength, coinsPerYear, places = {}) {

		this.opening = opening;
		this.balances = balance;
		this.lowest = lowest.balance;

		this.monthLength = monthLength;
		this.months = balance.length;
		this.duration = this.months * monthLength;

		// La valeur d'une pièce suit la taille de l'exercice : l'argent entré et sorti fait autour de coinsPerYear pièces, et
		// la valeur est ronde, la plus proche en proportion sur l'échelle 1, 2, 5
		this.moved = [...entries, ...exits].reduce((sum, value) => sum + value, 0);

		const flowing = Object.values(places).flat().flatMap(account => [...account.in, ...account.out]).reduce((sum, value) => sum + value, 0);
		const counted = (flowing > TownTreasury.FLOWS_BEYOND * this.moved) ? flowing : this.moved;

		this.coin = TownTreasury.round(Math.max(coinsPerYear, counted) / coinsPerYear);

		this.full = Math.max(opening, ...balance, 1);

	}

	static round(value) {

		const decade = 10 ** Math.floor(Math.log10(value));

		return decade * [1, 2, 5, 10].reduce((best, step) => Math.abs(Math.log(value / decade / step)) < Math.abs(Math.log(value / decade / best)) ? step : best);

	}

	// Répartit une série en pièces mois par mois, sans en perdre une à l'arrondi
	static toCoins(amounts, coin) {

		let sum = 0;
		let placed = 0;

		return amounts.map(amount => {

			sum += amount;

			const count = Math.max(0, Math.round(sum / coin) - placed);
			placed += count;

			return count;

		});

	}

	/**
	 * Les nœuds du ruban de la trésorerie, [instant, solde] dans l'ordre du temps : l'ouverture, le soir de chaque dimanche,
	 * la fin de chaque mois et le soir du solde le plus bas, dont l'instant est rendu à part. Le soir d'un jour tombe à sa
	 * part du mois, comptée en jours du calendrier. Un exercice en cours s'arrête à son dernier jour montré : le ruban garde
	 * ensuite son dernier solde jusqu'à la fin du mois.
	 */
	static getKnots({ opening, balance, weeks, lowest }, months, monthLength) {

		const at = date => {

			const [year, month, day] = date.split('-').map(Number);

			// Le jour 0 du mois suivant est le dernier de celui-ci
			return (months.indexOf(date.slice(0, 7)) + day / new Date(Date.UTC(year, month, 0)).getUTCDate()) * monthLength;

		};

		// Le report compte pour le premier jour (`TownLib::getLowest()`) : un plus bas égal à l'ouverture est l'ouverture même,
		// tout autre lui étant strictement inférieur
		const lowestAt = (lowest.balance === opening) ? 0 : at(lowest.date);

		// Par instant : un dimanche qui ferme un mois, ou qui porte le plus bas, ne fait qu'un nœud
		const knots = new Map([[0, opening]]);

		weeks.forEach(({ end, balance }) => knots.set(at(end), balance));
		knots.set(lowestAt, lowest.balance);
		balance.forEach((value, month) => knots.set((month + 1) * monthLength, value));

		return { knots: [...knots].sort(([time1], [time2]) => time1 - time2), lowest: lowestAt };

	}

	start(month) {
		return (month === 0) ? this.opening : this.balances[month - 1];
	}

	// Le solde à un instant : du début du mois à sa fin, au rythme du mois
	balanceAt(time) {

		const month = Math.min(this.months - 1, Math.floor(time / this.monthLength));
		const part = Math.min(1, time / this.monthLength - month);

		// Un rien de mois manquant écrirait 12 € sur le cochon quand la plaque du mois dit 13 €
		if(TownFlows.isComplete(part, this.monthLength)) {
			return this.balances[month];
		}

		return this.start(month) + (this.balances[month] - this.start(month)) * part;

	}

	// Le solde rapporté au plus haut de l'exercice, de 0 à 1
	levelAt(balance) {
		return Math.max(0, Math.min(1, balance / this.full));
	}

}

/**
 * Ce que chaque lieu verse à la trésorerie et en reçoit, lu dans le temps de la scène : ses pièces mois par mois, à la
 * valeur de celles de la trésorerie, son net cumulé à chaque instant, et le détail d'un mois pour sa fiche.
 */
class TownFlows {

	// Les flux de chaque lieu dans son mois (`FLUX` de la maquette, dont le mois fait 10 s) : par sens, `[clé, racines,
	// début, fin, { arrive, news }]` en part du mois, où partent ses pièces, ou bien où elles arrivent au cochon quand le
	// flux se règle sur ses arrivées (`arrive`). La clé nomme la seconde ligne de sa bulle (`TownBubbles`), et `news` la
	// nouvelle qu'il porte quand ce n'est pas son sens : un apport entre et reste dû, un remboursement sort et éteint une
	// dette. Un compte va au flux de sa plus longue racine, et un sens sans flux, ou un compte sans racine, à la fenêtre
	// commune (`TownCoins.plan()`), dont la bulle prend le texte de son lieu et de son sens. À l'État, la TVA versée est en
	// 445 hors 44583 et l'impôt en 69 et 444, le reste en taxes, et une subvention d'investissement arrive avec celles
	// d'exploitation. Le capital apporté aux associés et l'emprunt ont les fenêtres de la maquette du bourg (`donnees.js`)
	static FLOWS = {
		customers: { in: [['sales', [''], .1, .92, { arrive: true }]] },
		suppliers: { out: [['purchases', [''], .24, .74]] },
		investments: { out: [['investments', [''], .54, .69]] },
		associates: { in: [['contributions', [''], .03, .15, { news: -1 }], ['capital', ['101'], .16, .26]], out: [['refunds', [''], .39, .53, { news: 1 }]] },
		state: { in: [['vatRefund', ['44583'], .12, .24], ['grants', ['74', '13'], .26, .36]], out: [['taxes', ['', '44583'], .4, .48], ['vat', ['445'], .4, .49], ['tax', ['69', '444'], .5, .58]] },
		staff: { out: [['wages', [''], .7, .84]] },
		bank: { in: [['loan', [''], .06, .2, { news: -1 }]], out: [['repayments', [''], .58, .66, { news: 1 }]] },
		other: { in: [['otherIn', [''], .36, .44]], out: [['otherOut', [''], .69, .76]] }
	};

	// La part de ce qui entre et sort de la trésorerie sous laquelle un lieu n'a rien à dire (`isQuiet()`)
	static QUIET = .01;

	/**
	 * `balances` porte, par racine de `TownSetting::BALANCES`, ce que les lieux ne voient pas : le solde d'ouverture, ce qui
	 * s'écrit chaque mois sans passer par la trésorerie et, pour un exercice clos, les écritures du dernier jour
	 * (`TownLib::getBalances()`), crédit moins débit.
	 */
	constructor(places, treasury, balances = {}) {

		this.monthLength = treasury.monthLength;
		this.months = treasury.months;
		this.moved = treasury.moved;
		this.places = {};

		for(const [place, accounts] of Object.entries(places)) {

			const sum = key => Array.from({ length: this.months }, (_, month) => accounts.reduce((total, account) => total + account[key][month], 0));

			const entries = sum('in');
			const exits = sum('out');

			let net = 0;

			this.places[place] = {
				accounts,
				entries,
				exits,
				// Le net cumulé à la fin de chaque mois
				nets: entries.map((value, month) => net += value - exits[month]),
				coinsIn: TownTreasury.toCoins(entries, treasury.coin),
				coinsOut: TownTreasury.toCoins(exits, treasury.coin)
			};

		}

		// Le solde d'une racine à la fin de chaque mois, sans son ouverture : ce qui s'est écrit sans trésorerie, plus ce que ses
		// comptes ont versé à la trésorerie, qu'un crédit fait entrer. Seuls ses comptes y entrent, où que leur lieu les range :
		// le 108 des associés n'est pas une dette
		const accounts = Object.values(places).flat();

		this.balances = Object.fromEntries(Object.entries(balances).map(([root, { opening, months, lastDay = 0 }]) => {

			const kept = accounts.filter(({ account }) => account.startsWith(root));

			let net = 0;

			return [root, { opening, lastDay, nets: months.map((value, month) => net += value + kept.reduce((total, account) => total + account.in[month] - account.out[month], 0)) }];

		}));

	}

	has(place) {
		return Object.hasOwn(this.places, place);
	}

	/**
	 * Si ce qui est entré et sorti par le lieu `place` sur l'exercice reste sous `QUIET` de ce qui est entré et sorti
	 * de la trésorerie : ses pièces passent, mais son étiquette ne dirait qu'un reste de comptes.
	 */
	isQuiet(place) {

		const { entries, exits } = this.places[place];

		return [...entries, ...exits].reduce((sum, value) => sum + value, 0) < TownFlows.QUIET * this.moved;

	}

	/**
	 * Les flux du lieu `place`, `{ place, key, news, entering, span, arrive, coins, amounts }` : les pièces de chaque sens
	 * (`coins()`), partagées mois par mois entre ses flux (FLOWS) au plus fort reste de leurs montants, et ces montants.
	 * `span` est nul pour la fenêtre commune, dont la clé est le sens et le lieu.
	 */
	getFlows(place) {

		if(this.has(place) === false) {
			return [];
		}

		const { accounts } = this.places[place];

		return this.coins(place).flatMap((counts, side) => {

			const key = (side === 0) ? 'in' : 'out';
			const rules = TownFlows.FLOWS[place]?.[key] ?? [];
			const kept = rules.some(([, roots]) => roots.includes('')) ? rules : [...rules, [key +'-'+ place, [''], null]];
			const reach = (roots, account) => Math.max(-1, ...roots.filter(root => account.startsWith(root)).map(root => root.length));

			const amounts = kept.map(() => Array(this.months).fill(0));
			accounts.forEach(account => {
				const scores = kept.map(([, roots]) => reach(roots, account.account));
				account[key].forEach((amount, month) => amounts[scores.indexOf(Math.max(...scores))][month] += amount);
			});

			const shares = kept.map(() => []);
			counts.forEach((count, month) => {
				const weights = amounts.map(series => series[month]);
				const total = weights.reduce((sum, weight) => sum + weight, 0);
				const exact = weights.map(weight => (total > 0) ? count * weight / total : 0);
				const floors = exact.map(Math.floor);
				const order = exact.map((value, index) => index).sort((index1, index2) => (exact[index2] - floors[index2]) - (exact[index1] - floors[index1]));
				order.slice(0, count - floors.reduce((sum, value) => sum + value, 0)).forEach(index => floors[index]++);
				floors.forEach((value, index) => shares[index].push(value));
			});

			return kept.map(([flow, , from, to, { arrive = false, news = null } = {}], index) => ({ place, key: flow, news, entering: side === 0, span: (from === null) ? null : [from, to], arrive, coins: shares[index], amounts: amounts[index] }));

		});

	}

	coins(place) {
		return this.has(place) ? [this.places[place].coinsIn, this.places[place].coinsOut] : [[], []];
	}

	// Ce qui sépare de la fin d'un mois l'instant où la scène s'arrête quand on le choisit : à la fin même, elle serait déjà
	// au mois suivant
	static STOP = 1e-6;

	// Un mois est complet dès l'instant d'arrêt, pour le cochon, un lieu ou le résultat : chaque étiquette y dit la ligne
	// « À la fin du mois » de sa fiche. L'instant se reconnait à deux fois sa marge, la part d'un mois étant un flottant
	static isComplete(part, monthLength) {
		return part > 1 - 2 * TownFlows.STOP / monthLength;
	}

	// Ce que le lieu a apporté à la trésorerie depuis le début de l'exercice, moins ce qu'il en a reçu, au rythme du mois.
	// À l'instant d'arrêt, un rien de mois manquant ôterait un euro à un mouvement de 50 000 €
	netAt(place, time) {

		if(this.has(place) === false) {
			return 0;
		}

		return this.cumulateAt(this.places[place].nets, time);

	}

	// Un cumul de fin de mois `nets` lu à l'instant `time`, au rythme du mois
	cumulateAt(nets, time) {

		const month = Math.min(this.months - 1, Math.floor(time / this.monthLength));
		const part = time / this.monthLength - month;
		const start = (month === 0) ? 0 : nets[month - 1];

		if(TownFlows.isComplete(part, this.monthLength)) {
			return nets[month];
		}

		// Au centime, celui des montants : 12,50 € rendus à 12,499999 s'écriraient 12 €
		return Math.round((start + (nets[month] - start) * part) * 100) / 100;

	}

	/**
	 * Le solde des comptes de la racine `root` à l'instant `time`, crédit moins débit, avec la part `closing` des écritures
	 * du dernier jour.
	 */
	balanceAt(root, time, closing) {

		const { opening, lastDay, nets } = this.balances[root];

		return opening + this.cumulateAt(nets, time) + lastDay * closing;

	}

	/**
	 * Le sens du dernier mois où le solde de la racine `root` a bougé d'au moins 50 centimes jusqu'à l'instant `time`, hors
	 * dernier jour : 1 s'il a monté, −1 s'il a baissé, 0 s'il n'a pas encore bougé. Un mois calme garde le sens d'avant.
	 */
	balanceSense(root, time) {

		const { nets } = this.balances[root];
		const month = Math.min(this.months - 1, Math.floor(time / this.monthLength));

		let sense = 0;

		for(let index = 0; index <= month; index++) {

			const moved = ((index === month) ? this.cumulateAt(nets, time) : nets[index]) - ((index === 0) ? 0 : nets[index - 1]);

			if(Math.abs(moved) >= .5) {
				sense = Math.sign(moved);
			}

		}

		return sense;

	}

	month(place, month) {

		if(this.has(place) === false) {
			return { total: { in: 0, out: 0 }, net: { before: 0, after: 0 }, accounts: [] };
		}

		const { accounts, entries, exits, nets } = this.places[place];

		return {
			total: { in: entries[month], out: exits[month] },
			// Le net cumulé depuis le début de l'exercice, que l'étiquette du lieu parcourt pendant le mois
			net: { before: (month === 0) ? 0 : nets[month - 1], after: nets[month] },
			accounts: accounts
				.filter(account => account.in[month] !== 0 || account.out[month] !== 0)
				.map(({ account, label, in: entered, out: exited }) => ({ account, label, net: entered[month] - exited[month] }))
		};

	}

}

/**
 * Les achats et les services réglés, famille par famille, lus dans le temps de la scène : ce que chaque famille a couté
 * depuis le début de l'exercice, le nombre d'objets de son tas, et le détail d'un mois pour sa fiche.
 *
 * La charge dit la famille de chaque compte du lieu des fournisseurs (`TownLib::getFamily()`). Un achat sort de la
 * trésorerie : ce qu'une famille a couté est l'opposé de son net, les sorties moins les entrées, hors taxes.
 */
class TownPurchases {

	// Le lieu dont les comptes portent une famille (`TownSetting::PLACE_SUPPLIERS`)
	static PLACE = 'suppliers';

	// La racine de la TVA déductible qui voyage avec les achats du lieu (`TownSetting::PLACES`)
	static VAT = '44566';

	// La famille qui ramasse le reste des achats ferme le quai, quel que soit son montant (`TownSetting::FAMILY_OTHER`)
	static LAST = 'other';

	constructor(accounts, treasury) {

		this.coin = treasury.coin;

		const families = {};
		const rest = { vat: [], other: [] };

		for(const account of accounts) {

			if(account.family === null) {
				rest[account.account.startsWith(TownPurchases.VAT) ? 'vat' : 'other'].push(account);
			} else {
				(families[account.family] ??= []).push(account);
			}

		}

		this.flows = new TownFlows(families, treasury);

		// Ce que le lieu règle hors des familles : la TVA de ses achats, et ses comptes hors des achats et des services
		this.rest = new TownFlows(rest, treasury);

		const last = family => -this.flows.places[family].nets[treasury.months - 1];

		// Une famille a son tas dès qu'un mois de l'exercice finit sur un montant qui s'écrit : les plus grosses d'abord, à
		// leur montant de fin d'exercice, pour que le quai garde son ordre d'un mois à l'autre
		this.families = Object.keys(families)
			.filter(family => this.flows.places[family].nets.some(net => TownPurchases.count(-net, this.coin) > 0))
			.sort((family1, family2) => ((family1 === TownPurchases.LAST) - (family2 === TownPurchases.LAST)) || (last(family2) - last(family1)));

	}

	/**
	 * Le nombre d'objets d'un tas : un par valeur de pièce, et un dès que le montant s'écrit autrement que « 0 € », achat
	 * ou remboursement.
	 */
	static count(paid, coin) {
		return ((Math.round(paid) || 0) === 0) ? 0 : Math.max(1, Math.round(Math.abs(paid) / coin));
	}

	// Ce qu'une famille a couté depuis le début de l'exercice, au rythme du mois
	paidAt(family, time) {
		return -this.flows.netAt(family, time) || 0;
	}

	countAt(family, time) {
		return TownPurchases.count(this.paidAt(family, time), this.coin);
	}

	// Ce que le mois règle d'achats, toutes familles qui ont leur tas
	getPaid(month) {
		return this.families.reduce((paid, family) => paid + this.month(family, month).paid, 0);
	}

	// Vrai quand le mois règle au moins une pièce d'une famille qui a son tas
	isPaid(month) {
		return this.families.some(family => this.flows.places[family].coinsOut[month] > 0);
	}

	// Le plus d'objets que le montant d'une famille demande : il va d'une fin de mois à la suivante sans les dépasser
	getCapacity(family) {
		return Math.max(...this.flows.places[family].nets.map(net => TownPurchases.count(-net, this.coin)));
	}

	month(family, month) {

		const { total, net, accounts } = this.flows.month(family, month);

		return {
			paid: total.out,
			refunded: total.in,
			before: -net.before || 0,
			after: -net.after || 0,
			accounts: accounts.map(({ account, label, net }) => ({ account, label, paid: -net || 0 }))
		};

	}

	/**
	 * Le quai à la fin d'un mois : chaque famille qui a son tas et ce qu'elle a couté, le total de toutes, la TVA de ces
	 * achats et les autres comptes du lieu. Les trois derniers s'ajoutent en l'opposé du net du lieu.
	 */
	summary(month) {

		const paid = (flows, key) => -flows.month(key, month).net.after || 0;

		return {
			families: this.families.map(family => [family, paid(this.flows, family)]),
			total: Object.keys(this.flows.places).reduce((total, family) => total + paid(this.flows, family), 0),
			vat: paid(this.rest, 'vat'),
			other: paid(this.rest, 'other')
		};

	}

}

/**
 * Les ventes livrées de la charge, lues dans le temps de la scène, en deux jeux : par espèce et par produit. Chaque jeu
 * porte ses dix premières lignes, ce que les autres ont vendu ensemble, ce qui n'a ni espèce ni produit, et son total. Une
 * ligne a sa pile de cageots, à la valeur d'une pièce de la trésorerie le cageot, comme un tas du quai.
 *
 * Ces ventes sont datées de leur livraison, hors taxes : elles ne passent pas par la trésorerie, et le lieu « Les ventes »
 * ne les lit pas. `sales` est null quand la charge n'en porte pas.
 */
class TownSales {

	// Les jeux, par la clé que leur donne la charge (`TownLib::getSales()`) : celui qu'on regarde à l'ouverture d'abord,
	// les produits, que le client achète
	static SETS = ['products', 'plants'];

	// La ligne de ce que les autres ont vendu ensemble, qui a sa pile au bout de l'étalage
	static OTHERS = 'others';

	// Le montant vendu, en euros, à partir duquel une ligne montre une cagette, même quand il ne fait pas une pièce
	static LEAST = 50;

	constructor(sales, treasury) {

		this.coin = treasury.coin;
		this.sets = {};

		if(sales === null) {
			return;
		}

		const zeros = Array.from({ length: treasury.months }, () => 0);

		// Une série de la charge se lit comme un compte qui ne fait qu'entrer : son cumul est le net de `TownFlows`
		const account = months => [{ in: months, out: zeros }];

		for(const set of TownSales.SETS) {

			const { total, top, others, none } = sales[set];

			const flows = new TownFlows({
				...Object.fromEntries(top.map(({ months }, rank) => [rank, account(months)])),
				others: account(others.months),
				none: account(none),
				total: account(total)
			}, treasury);

			this.sets[set] = {
				flows,
				top,
				others: others.count,
				hasNone: none.some(amount => amount !== 0),
				// Une ligne a sa pile dès qu'un mois de l'exercice finit sur une cagette, dans l'ordre de la charge, celui du
				// cumul au dernier mois montré : c'est le rang de la clôture, que l'étalage rejoint en fin d'exercice
				piles: top.map((_, rank) => rank).filter(rank => this.getCapacity(set, rank, flows) > 0),
				hasOthers: others.count > 0 && this.getCapacity(set, TownSales.OTHERS, flows) > 0
			};

		}

	}

	has() {
		return Object.keys(this.sets).length > 0;
	}

	// Le jeu montré à l'ouverture : le premier qui a une pile. Un exercice dont aucun produit n'atteint une cagette ouvre
	// sur ses espèces, sans quoi son étalage n'aurait ni dalle ni pile à cliquer
	getOpeningSet() {
		return TownSales.SETS.find(set => this.getPiles(set).length > 0) ?? TownSales.SETS[0];
	}

	// Les rangs des lignes d'un jeu qui ont leur pile, dans l'ordre de l'étalage
	getPiles(set) {
		return this.has() ? this.sets[set].piles : [];
	}

	// Vrai dès qu'un des deux jeux a une pile : c'est ce qui fait un étalage
	hasPiles() {
		return TownSales.SETS.some(set => this.getPiles(set).length > 0);
	}

	// Vrai quand le mois livre une vente. Le total des produits est celui de toutes les ventes livrées, quel que soit le jeu
	// qu'on regarde
	isSold(month) {
		return this.has() && this.sets.products.flows.places.total.entries[month] > 0;
	}

	// Le montant vendu de chacun des `months` mois, en euros, sur le même total que `isSold()`
	getAmounts(months) {
		return Array.from({ length: months }, (_, month) => this.has() ? this.sets.products.flows.places.total.entries[month] : 0);
	}

	// Vrai quand le jeu a une pile pour ce que ses autres lignes ont vendu ensemble
	hasOthers(set) {
		return this.has() && this.sets[set].hasOthers;
	}

	getName(set, rank) {
		return this.sets[set].top[rank].name;
	}

	// Le nom qualifié de l'espèce d'une ligne, celle du produit pour un produit, ou null
	getFqn(set, rank) {
		return this.sets[set].top[rank].fqn;
	}

	// La couleur de l'espèce d'une ligne, celle du produit pour un produit, ou null
	getColor(set, rank) {
		return this.sets[set].top[rank].color;
	}

	// Ce qu'une ligne, ou les autres ensemble (`OTHERS`), ont vendu depuis le début de l'exercice, au rythme du mois
	soldAt(set, key, time) {
		return this.sets[set].flows.netAt(key, time) || 0;
	}

	// Les cagettes d'un montant : une par pièce entière à l'arrondi, et une au moins dès LEAST euros. En dessous, la ligne
	// n'a rien à montrer : une cagette pour quelques euros pèserait autant à l'œil que pour une pièce. Un cumul négatif,
	// fait de remboursements, n'en porte aucune
	count(sold) {
		return Math.max((sold >= TownSales.LEAST) ? 1 : 0, Math.round(Math.max(0, sold) / this.coin));
	}

	countAt(set, key, time) {
		return this.count(this.soldAt(set, key, time));
	}

	// Le plus de cagettes que le montant d'une ligne demande : il va d'une fin de mois à la suivante sans les dépasser
	getCapacity(set, key, flows = this.sets[set].flows) {
		return Math.max(...flows.places[key].nets.map(net => this.count(net)));
	}

	month(set, rank, month) {

		const { total, net } = this.sets[set].flows.month(rank, month);

		return { sold: total.in, before: net.before, after: net.after };

	}

	/**
	 * Un jeu à la fin d'un mois : chacune de ses lignes et ce qu'elle a vendu, ce que les autres ont vendu ensemble ou null
	 * quand il n'y en a pas, ce qui n'a ni espèce ni produit ou null quand l'exercice n'en porte pas, et le total.
	 */
	summary(set, month) {

		const { flows, top, others, hasNone } = this.sets[set];
		const sold = key => flows.month(key, month).net.after;

		return {
			top: top.map(({ name }, rank) => [name, sold(rank)]),
			others: (others > 0) ? sold('others') : null,
			none: hasNone ? sold('none') : null,
			total: sold('total')
		};

	}

}

/**
 * Les murs des bâtiments du bourg : leur matière, et leurs boites, où l'œil n'entre pas (`TownStop`). Rien ne s'en coupe en
 * zoomant, décidé le 2026-11-01 : la maquette levait le toit d'un bâtiment visé de près (`api.coupe`, `camera.js`), et la
 * molette faisait disparaitre ce qu'on approchait. Ce qui compte au dedans se voit par une ouverture du modèle, la baie du
 * dépôt et la porte du hangar du champ.
 */
class TownWalls {

	// Le dedans d'un bâtiment se voit par ses ouvertures, et la face arrière d'un mur, vue du dedans, est à l'ombre de son
	// toit : elle sortirait noire. Elle rend la couleur du mur à cette clarté, sous un jour qui vient de l'œil, sans soleil
	// ni ombre portée : un mur de face est clair, un mur fuyant plus sombre, et les angles de la pièce se lisent
	static INSIDE = .9;

	constructor(THREE, ramp) {

		this.THREE = THREE;
		this.ramp = ramp;

		this.boxes = [];
		this.materials = new Map();

	}

	/**
	 * La boite de `object`, un bâtiment posé à sa place, où l'œil n'entre pas.
	 */
	add(object) {
		this.boxes.push(new this.THREE.Box3().setFromObject(object));
	}

	/**
	 * La matière d'un bâtiment de couleur `color`, créée une fois : ses deux faces se dessinent, et le dedans prend la clarté
	 * `INSIDE`.
	 */
	wall(color) {

		if(this.materials.has(color) === false) {

			const THREE = this.THREE;
			const material = new THREE.MeshToonMaterial({ color: new THREE.Color(color.startsWith('#') ? color : '#'+ color), gradientMap: this.ramp, side: THREE.DoubleSide });

			// Le dessous d'un volume posé au sol, vu du dedans, est dans le plan du sol du lieu : les deux faces se disputeraient
			// chaque pixel et le sol de la pièce sortirait hachuré. Ce dessous s'écrit un rien plus près de l'œil, de deux fois la
			// pente de sa profondeur, et l'emporte partout : il est le sol de la pièce
			material.onBeforeCompile = shader => {
				shader.fragmentShader = shader.fragmentShader.replace('#include <opaque_fragment>', `gl_FragDepth = gl_FragCoord.z;
if(!gl_FrontFacing) {
	if(dot(normal, (viewMatrix * vec4(0., 1., 0., 0.)).xyz) > .95) gl_FragDepth = gl_FragCoord.z - 2. * fwidth(gl_FragCoord.z) - 4e-7;
	outgoingLight = diffuseColor.rgb * ${TownWalls.INSIDE} * (.55 + .45 * abs(normal.z));
}
#include <opaque_fragment>`);
			};

			this.materials.set(color, material);

		}

		return this.materials.get(color);

	}

	dispose() {

		for(const material of this.materials.values()) {
			material.dispose();
		}

		this.materials.clear();

	}

}

/**
 * La butée de la caméra : l'œil n'entre dans aucun bâtiment, et s'arrête à `GAP` mètres de sa boite. La maquette laissait la
 * molette mener jusque dans un bâtiment (`camera.js`) ; la molette, qui approche du pointeur (`zoomToCursor`), emmenait l'œil
 * au travers du bâtiment visé jusqu'au sol derrière lui. L'œil reste dehors depuis le 2026-10-29, devant les façades, et
 * rien du bâtiment ne se retire à son approche, depuis le 2026-11-01 (`TownWalls`).
 *
 * Un geste qui change le recul, la molette, s'arrête là où son trajet entre dans la boite : le point que montre le pointeur
 * reste sous lui. Par le toit, il s'arrête avant, tant que le bâtiment occupe encore assez du cadre, décidé le 2026-10-30 : à
 * `GAP` du toit, l'œil passé au-dessus de lui ne regardait plus que le sol derrière. Un geste qui garde le
 * recul, un glissé ou une rotation, ne perd que ce qui le pousse dans la boite, et longe le mur. Ce que la caméra vise suit
 * l'œil, puis glisse sur la ligne de visée jusqu'au sol : l'angle ne change pas.
 */
class TownStop {

	// L'écart entre l'œil et la boite d'un bâtiment, en mètres : deux fois le plan proche (`TownScene.NEAR`), qui ne mange ainsi
	// jamais le mur devant lequel l'œil s'arrête
	static GAP = 1;

	// La part du cadre que l'emprise du bâtiment occupe encore quand l'œil s'arrête par le toit (`getRoof()`), et le nombre de
	// points du trajet d'une image où elle se mesure avant d'en chercher le seuil
	static ROOM = .2;
	static STEPS = 16;

	// La distance de l'œil à l'entrée de sa visée dans le bâtiment, en mètres, en deçà de laquelle le toit peut l'arrêter : un
	// toit visé au bas du cadre, ou l'État, haut et profond, perdent du cadre dès que l'œil avance, et sans cette portée la
	// molette s'arrêterait au loin, devant un bâtiment qu'elle n'a pas encore approché
	static REACH = 46;

	// L'écart de recul, en mètres, au-delà duquel le geste de cette image en a changé : un glissé ou une rotation le gardent
	// aux arrondis près
	static RECOIL = 1e-6;

	/**
	 * Les boites des bâtiments, celles de `walls` (`TownWalls.add()`), sont lues à chaque image, le hangar du champ y entrant
	 * après le premier dessin.
	 */
	constructor(THREE, walls) {

		this.THREE = THREE;
		this.walls = walls;

		// La boite où l'œil ne doit pas entrer, élargie de `GAP`
		this.box = new THREE.Box3();

		// L'œil et le recul de l'image précédente, d'où part le geste de celle-ci
		this.from = new THREE.Vector3();
		this.recoil = 0;

		this.move = new THREE.Vector3();
		this.before = new THREE.Vector3();
		this.sight = new THREE.Vector3();

		// Le repère de l'œil, sur lequel se projette l'emprise d'un bâtiment (`getShare()`), et sa visée (`getEntry()`)
		this.ray = new THREE.Ray();
		this.point = new THREE.Vector3();
		this.corner = new THREE.Vector3();
		this.forward = new THREE.Vector3();
		this.right = new THREE.Vector3();
		this.upward = new THREE.Vector3();

	}

	/**
	 * Retient l'œil en `eye` qui vise `target` : le geste de l'image suivante part de là.
	 */
	keep(eye, target) {

		this.from.copy(eye);
		this.recoil = eye.distanceTo(target);

	}

	/**
	 * Ramène l'œil en `eye` hors de tout bâtiment, et `target` avec lui, puis les retient (`keep()`). `aspect` est celui du
	 * cadre, sur lequel se mesure par le toit la part qu'y occupe le bâtiment (`getRoof()`). C'est le trajet depuis
	 * l'image précédente qui se juge, pas son bout : plusieurs crans de molette entre deux images passeraient un bâtiment de
	 * part en part. Un trajet qui part du dedans d'une boite n'y est pas retenu : il en sort librement.
	 */
	hold(eye, target, aspect) {

		const dolly = Math.abs(eye.distanceTo(target) - this.recoil) > TownStop.RECOIL;

		for(const box of this.walls.boxes) {

			this.box.copy(box).expandByScalar(TownStop.GAP);
			this.move.subVectors(eye, this.from);

			// Le trajet entre dans la boite à la part `entry` de son parcours, par la face `wall` de l'axe `axis`, la dernière
			// qu'il franchit, et en sort à la part `exit`. Un trajet qui longe une face sans la franchir n'y entre pas
			let axis = null;
			let wall = null;
			let entry = -Infinity;
			let exit = Infinity;

			for(const side of ['x', 'y', 'z']) {

				if(this.move[side] === 0) {

					if(this.from[side] <= this.box.min[side] || this.from[side] >= this.box.max[side]) {
						exit = -Infinity;
					}

					continue;

				}

				const near = ((this.move[side] > 0 ? this.box.min[side] : this.box.max[side]) - this.from[side]) / this.move[side];
				const far = ((this.move[side] > 0 ? this.box.max[side] : this.box.min[side]) - this.from[side]) / this.move[side];

				if(near > entry) {
					axis = side;
					wall = (this.move[side] > 0) ? this.box.min[side] : this.box.max[side];
					entry = near;
				}

				exit = Math.min(exit, far);

			}

			// La ligne du trajet ne rencontre pas la boite, ou part de son dedans
			if(entry < 0 || entry >= exit) {
				continue;
			}

			this.sight.subVectors(target, eye);

			// Par le toit, la molette s'arrête avant, tant que le bâtiment occupe assez du cadre (`getRoof()`), et même quand ce cran
			// ne mène pas jusqu'à la boite : insister ne fait plus avancer l'œil
			const part = (dolly && axis === 'y' && this.move.y < 0) ? Math.min(entry, this.getRoof(box, eye, aspect)) : entry;

			if(part >= 1) {
				continue;
			}

			this.before.copy(eye);

			if(dolly) {
				eye.lerpVectors(this.from, eye, part);
			} else {
				eye[axis] = wall;
			}

			target.add(this.before.subVectors(eye, this.before));
			target.addScaledVector(this.sight, -target.y / this.sight.y);

		}

		this.keep(eye, target);

	}

	/**
	 * La part du trajet depuis l'image précédente jusqu'à `eye` où l'œil s'arrête par le toit de `box` : la première où
	 * l'emprise du bâtiment occupe moins de `ROOM` du cadre et n'en gagne plus en approchant. Au-delà, l'œil passerait
	 * au-dessus de lui, qui sortirait du cadre, et l'écran ne montrerait que le sol derrière. Un bâtiment qui gagne du cadre en
	 * approchant, encore loin ou au bord du cadre, laisse avancer l'œil ; celui qui n'atteint jamais `ROOM`, l'État vu de face,
	 * l'arrête là où il en occupe le plus.
	 *
	 * Rien n'arrête l'œil tant que la visée n'entre pas dans le bâtiment à moins de `REACH` (`getEntry()`). Un bâtiment haut
	 * et profond, l'État, n'arrête l'œil qu'une fois en partie sorti du cadre, et un toit visé au bas du cadre une fois son
	 * emprise entièrement sortie : l'œil s'arrête alors à la portée.
	 *
	 * La part du cadre se mesure en `STEPS` points du trajet, puis par dichotomie autour du seuil : l'emprise y entre et en
	 * sort par plusieurs bords, et rien ne la donne d'une règle de trois. Un trajet qui part d'un arrêt rend 0, ce qui fait
	 * qu'insister ne fait plus avancer l'œil.
	 */
	getRoof(box, eye, aspect) {

		// `minPolarAngle` laisse la visée descendre à la verticale, qui ne donne aucune direction au bord droit du cadre
		if(Math.hypot(this.sight.x, this.sight.z) === 0) {
			return Infinity;
		}

		this.forward.copy(this.sight).normalize();
		this.right.set(-this.forward.z, 0, this.forward.x).normalize();
		this.upward.crossVectors(this.right, this.forward);

		// La part du cadre sous laquelle le bâtiment, s'il en perd encore, arrête l'œil à la part `part` du trajet : aucune hors
		// de la portée
		const least = part => {
			const entry = this.getEntry(box, this.point.lerpVectors(this.from, eye, part));
			return (entry <= TownStop.REACH) ? TownStop.ROOM : 0;
		};

		const share = part => this.getShare(box, this.point.lerpVectors(this.from, eye, part), aspect);

		let before = 0;
		let shareBefore = share(0);

		for(let step = 1; step <= TownStop.STEPS; step++) {

			const part = step / TownStop.STEPS;
			const shareNow = share(part);

			if(shareNow < least(part) && shareNow <= shareBefore) {

				let low = before;
				let high = part;

				for(let halving = 0; halving < 20; halving++) {

					const middle = (low + high) / 2;

					if(share(middle) >= least(middle)) {
						low = middle;
					} else {
						high = middle;
					}

				}

				// Un arrêt au bord de la portée se pose juste en deçà, là où le toit retient l'œil
				return (least(low) === least(high)) ? low : high;

			}

			before = part;
			shareBefore = shareNow;

		}

		return Infinity;

	}

	/**
	 * La part du cadre, de rapport `aspect`, qu'occupe l'emprise au sol de `box` vue de `position` dans le repère de l'œil
	 * de cette image (`forward`, `right`, `upward`), murs et meubles comptés comme du sol.
	 */
	getShare(box, position, aspect) {

		const tangent = Math.tan(TownScene.FOV * Math.PI / 360);

		// Les coins de l'emprise dans le repère de l'œil, rognés au plan proche, puis rapportés au cadre et rognés à ses bords
		const corners = [[box.min.x, box.min.z], [box.max.x, box.min.z], [box.max.x, box.max.z], [box.min.x, box.max.z]];

		let polygon = corners.map(([x, z]) => {
			this.corner.set(x, box.min.y, z).sub(position);
			return [this.corner.dot(this.right), this.corner.dot(this.upward), this.corner.dot(this.forward)];
		});

		polygon = TownStop.clip(polygon, point => point[2] - TownScene.NEAR.floor)
			.map(([x, y, depth]) => [x / (depth * tangent * aspect), y / (depth * tangent)]);

		polygon = TownStop.clip(polygon, point => 1 - point[0]);
		polygon = TownStop.clip(polygon, point => 1 + point[0]);
		polygon = TownStop.clip(polygon, point => 1 - point[1]);
		polygon = TownStop.clip(polygon, point => 1 + point[1]);

		const area = polygon.reduce((sum, point, index) => {
			const next = polygon[(index + 1) % polygon.length];
			return sum + point[0] * next[1] - next[0] * point[1];
		}, 0);

		return Math.abs(area) / 8;

	}

	/**
	 * Le polygone `polygon` rogné à ce que `distance` garde positif, bord à bord (Sutherland-Hodgman).
	 */
	static clip(polygon, distance) {

		const kept = [];

		polygon.forEach((point, index) => {

			const next = polygon[(index + 1) % polygon.length];
			const from = distance(point);
			const to = distance(next);

			if(from >= 0) {
				kept.push(point);
			}

			if((from >= 0) !== (to >= 0)) {
				kept.push(point.map((value, axis) => value + (next[axis] - value) * from / (from - to)));
			}

		});

		return kept;

	}

	/**
	 * La distance de `position` au point où la visée de cette image (`forward`) entre dans `box`, nulle du dedans, infinie
	 * quand elle passe à côté : celle que borne la portée (`REACH`).
	 */
	getEntry(box, position) {

		if(box.containsPoint(position)) {
			return 0;
		}

		this.ray.set(position, this.forward);

		return (this.ray.intersectBox(box, this.corner) === null) ? Infinity : position.distanceTo(this.corner);

	}

}

/**
 * Les lieux du bourg : un bâtiment par lieu, ou le bloc gris de la maquette quand son modèle manque à la cuisson, un sol
 * qui se clique sans se dessiner pour les salaires, son étiquette, qui porte son net depuis le début de l'exercice, et le
 * chemin qui le relie à la place du cochon. Le lieu « Autres » n'existe que si la charge le porte.
 */
class TownPlaces {

	// Les lieux dont l'étiquette dit une dette, le solde du compte courant des associés ou celui des emprunts
	// (`TownScene.readDebt()`)
	static ASSOCIATES = 'associates';
	static BANK = 'bank';

	// La malle des autres, dont l'étiquette se tait quand presque rien n'y passe (`TownFlows.isQuiet()`)
	static OTHER = 'other';

	// Les lieux qui ne se bâtissent que si la charge les porte : la banque, sur un emprunt même sans mouvement
	// d'argent (`TownLib::getPlaces()`), et la malle des autres, dès qu'un euro y passe
	static OPTIONAL = [TownPlaces.BANK, TownPlaces.OTHER];

	// Le lieu dont la fiche liste les immobilisations achetées (`TownSetting::PLACE_INVESTMENTS`)
	static INVESTMENTS = 'investments';

	// Le lieu dont la fiche nomme la TVA, les subventions et les taxes (`TownSheet.getState()`)
	static STATE = 'state';

	// Le lieu des salaires, sans bâtiment ni dalle (`TownScene.getStaff()`)
	static STAFF = 'staff';

	// L'écart entre le sommet du toit et le point de l'étiquette, où se pose son pied (`createTag()`), en mètres de la scène
	// (ETI-04)
	static LABEL = 1.5;

	// Les lieux dont le nom a sa hauteur à lui, en mètres du sol, ceux de la maquette (ETI-55) : les salaires n'ont pas de
	// toit, et l'étal porte son nom sous l'auvent
	static HEIGHTS = { staff: 5.5, customers: 8 };

	// Le lieu dont le vendeur et les clients se tiennent devant l'étal (`TownPeople.POSTS`)
	static CUSTOMERS = 'customers';

	// Les bâtiments, ceux de la maquette (`materials.bati`, `monde.js`), sur les murs du bourg (`TownWalls`), où l'œil n'entre
	// pas. La malle des autres n'en est pas un, et l'étal non plus, à l'écart de la maquette (décidé le 2026-10-31) : ouvert
	// sur ses côtés, il se voit dessous
	static WALLS = [TownPurchases.PLACE, TownPlaces.INVESTMENTS, TownPlaces.ASSOCIATES, TownPlaces.STATE, TownPlaces.BANK];

	// Les pièces de chaque lieu que le clic traverse (`TownScene.getAim()`) : l'auvent de l'étal couvre le vendeur sous
	// l'angle du jeu, et son geste se joue quand même. Il ouvre l'étal quand rien d'autre n'est derrière lui
	static SHEER = { [TownPlaces.CUSTOMERS]: ['auvent'] };

	// La largeur du sentier de chaque lieu, celle de la maquette du bourg (`LARGEUR_DU_CHEMIN`, `monde.js`) : de quoi y laisser
	// passer un véhicule, se croiser à pied ou laisser rouler une pièce. Celui de l'État va droit au cochon, là où la maquette
	// le courbe autour des salaires : à 5,6 m, il couvrirait leur pile et l'entrée du champ dessiné, il garde donc 3 m.
	// La banque et la malle ouvrent sur la rue du nord, qui leur sert de parvis
	static PATHS = { customers: 5.6, suppliers: 5.6, investments: 5.6, associates: 3.6, state: 3, staff: 2.6, bank: 3.6, other: 3 };

	// Un lieu sans véhicule a un parvis, un rond de terre de ce rayon centré sur son sentier, à PARVIS_DOOR mètres de sa porte :
	// les rayons de la maquette (`monde.js`)
	static PARVIS = { investments: 6, associates: 5, state: 6 };
	static PARVIS_DOOR = 9;

	// Là où des gens se tiennent autour de l'étal des clients, il y a un chemin, aux largeurs de la maquette : l'allée du
	// vendeur, et le coin des acheteurs, une bande et un rond. L'allée va du rond de la rue du sud au poste du vendeur par le
	// bout ouest de l'étal (`TownPeople.MARKET`), le rond tient les postes des acheteurs et les places du comptoir, pour que chacun
	// marche sur la terre (PER-21) : l'étal se pose sur eux comme un bâtiment sur son parvis
	static ALLEY = 4.6;
	static QUEUE = 8;
	static QUEUE_ROUND = 5.5;

	// L'écart entre le bloc d'un modèle manquant et l'endroit où ses pièces s'arrêtent, en mètres
	static BLOCK_DOOR = 1;

	/**
	 * Où s'arrêtent les pièces du lieu `name` posé en `place` quand son modèle manque à la cuisson : devant son bloc, du côté
	 * du cochon, à l'échelle du lieu. La demi-diagonale du bloc le laisse derrière elles quel que soit le côté d'où l'on vient
	 * et quel que soit son quart de tour.
	 */
	static getBlockDoor(name, { at: [x, z], scale }) {

		const [width, depth] = TownScene.getBlock(name);
		const reach = Math.hypot(x, z);
		const distance = Math.hypot(width, depth) * scale / 2 + TownPlaces.BLOCK_DOOR;

		return [x - x / reach * distance, z - z / reach * distance];

	}

	// La hauteur du sol des salaires, celle de la maquette, en mètres
	static GROUND = .06;

	// La pièce de chaque lieu qui s'ouvre, montée sur le pivot que la cuisson lui donne, et ce qu'en fait une ouverture de
	// `share`, de 0 à 1, comme au POC (annee.js:526, :679) : le rideau du dépôt s'enroule vers le haut jusqu'au septième de
	// sa hauteur, la porte des associés tourne de 1,3 rad, à fond dès les cinq septièmes de son ouverture
	static DOORS = {
		[TownPurchases.PLACE]: {
			part: 'rideau',
			open: (pivot, share) => pivot.scale.setY(1 - .86 * share)
		},
		[TownPlaces.ASSOCIATES]: {
			part: 'porte',
			open: (pivot, share) => pivot.rotation.set(0, -1.3 * Math.min(1, share * 1.4), 0)
		}
	};

	// La porte des associés s'ouvre en cloche autour de cette part du mois d'un apport, de la seconde d'un remboursement, sur
	// la largeur de la troisième : les instants de la maquette, dont le mois fait 10 s (POC annee.js:578)
	static GATE = [.12, .62, .11];

	// Les pièces de chaque lieu que le vent fait bouger (`TownWind`), celles de la maquette (`saisons.js`) : le totem et les
	// fanions de la concession, le drapeau de l'État, l'enseigne de l'étal
	static WIND = {
		[TownPlaces.INVESTMENTS]: ['totem', 'fanion1', 'fanion2', 'fanion3'],
		state: ['drapeau'],
		[TownPlaces.CUSTOMERS]: ['enseigne']
	};

	/**
	 * `drawnField` dit si le bourg montre le champ dessiné, d'où suit la place des salaires (`TownScene.getStaff()`). `walls` sont
	 * les murs des bâtiments, qui prennent leur matière et leur emprise.
	 */
	constructor(THREE, addons, build, material, flows, names, drawnField, parts, walls) {

		this.THREE = THREE;
		this.root = new THREE.Group();

		// Ce qu'un clic peut viser, à part des chemins
		this.targets = new THREE.Group();
		this.root.add(this.targets);

		// Le sol des salaires se clique sans se dessiner : le rayon touche un maillage quelle que soit sa matière
		this.hidden = new THREE.MeshBasicMaterial({ visible: false });

		this.places = {};

		// Les pièces au vent, chacune dans le groupe posé sur son pivot, que `TownWind` fait bouger
		this.wind = [];

		// La terre des lieux : leurs sentiers, leurs parvis et les chemins des gens (`getEarth()`)
		this.earth = [];

		for(const [place, spot] of Object.entries(TownScene.getPlaces(drawnField))) {

			if(TownPlaces.OPTIONAL.includes(place) && flows.has(place) === false) {
				continue;
			}

			const { model: slug, at: [x, z], turn, scale, door } = spot;
			const model = (slug === null) ? null : build(slug);
			const paint = TownPlaces.WALLS.includes(place) ? color => walls.wall(color) : material;

			const group = new THREE.Group();
			group.position.set(x, 0, z);
			group.userData.place = place;

			let height;
			let radius;
			let pivot = null;

			if(place === TownPlaces.STAFF) {

				// Sans plan, ce sol déborde sur l'entrée du champ dessiné, qui ne se clique pas : un clic dans cette part commune
				// ouvre les salaires, comme sur la maquette (décidé le 20/10)
				const ground = new THREE.Mesh(new THREE.CircleGeometry(TownScene.STAFF.radius, 16).rotateX(-Math.PI / 2), this.hidden);
				ground.position.y = TownPlaces.GROUND;
				group.add(ground);

				height = 0;
				radius = TownScene.STAFF.radius;

			} else if(model === null) {

				const [width, depth, tall] = TownScene.getBlock(place).map(side => side * scale);

				const block = new THREE.Mesh(new THREE.BoxGeometry(width, tall, depth).translate(0, tall / 2, 0), paint(TownScene.SPARE));
				block.castShadow = true;
				block.receiveShadow = true;
				group.add(block);

				height = tall;
				radius = Math.max(width, depth) / 2;

			} else {

				group.rotation.y = turn;
				group.scale.setScalar(scale);

				const moving = Object.hasOwn(TownPlaces.DOORS, place) ? TownPlaces.DOORS[place].part : null;
				const windy = TownPlaces.WIND[place] ?? [];
				const wind = {};

				for(const part of model.parts) {

					const mesh = new THREE.Mesh(part.geometry, paint(part.color));
					mesh.castShadow = true;
					mesh.receiveShadow = true;

					if((TownPlaces.SHEER[place] ?? []).includes(part.name)) {
						mesh.userData.sheer = true;
					}

					// La pièce qui s'ouvre tourne ou s'enroule autour de son pivot : elle pend à un groupe posé sur lui, où elle
					// est décalée d'autant
					if(part.name === moving) {

						if(pivot === null) {
							pivot = new THREE.Group();
							pivot.position.set(...model.pivots[moving]);
							group.add(pivot);
						}

						mesh.position.set(...model.pivots[moving].map(value => -value));
						pivot.add(mesh);

					} else if(windy.includes(part.name)) {

						// Une pièce au vent prend sa géométrie à elle, recentrée sur son pivot : c'est le repère où la maquette
						// fait onduler une étoffe, sommet par sommet, d'après sa distance au mât. Le drapeau en a trois
						if(wind[part.name] === undefined) {
							wind[part.name] = { name: part.name, pivot: new THREE.Group(), meshes: [] };
							wind[part.name].pivot.position.set(...model.pivots[part.name]);
							group.add(wind[part.name].pivot);
							this.wind.push(wind[part.name]);
						}

						mesh.geometry = part.geometry.clone().translate(...model.pivots[part.name].map(value => -value));
						wind[part.name].pivot.add(mesh);
						wind[part.name].meshes.push(mesh);

					} else {
						group.add(mesh);
					}

				}

				height = model.h * scale;
				radius = model.d * scale / 2;

			}

			this.targets.add(group);
			group.updateMatrixWorld();

			if(TownPlaces.WALLS.includes(place)) {
				walls.add(group);
			}

			// Où ses pièces arrivent et d'où elles partent : le bord de la pile des salaires, l'ancre de son modèle, ou
			// le devant de son bloc
			let entry;

			if(place === TownPlaces.STAFF) {
				const [doorX, doorZ] = TownPlaces.getStaffDoor(spot.pile);
				entry = new THREE.Vector3(doorX, 0, doorZ);
			} else if(model === null) {
				const [doorX, doorZ] = TownPlaces.getBlockDoor(place, spot);
				entry = new THREE.Vector3(doorX, 0, doorZ);
			} else {
				entry = group.localToWorld(new THREE.Vector3(...model.anchors[door]));
			}

			const near = TownPlaces.getNear([entry.x, entry.z]);

			this.earth.push(...TownPlaces.getEarth(place, [entry.x, entry.z], slug => (model !== null && slug === spot.model) ? model.anchors : null, parts));

			const element = document.createElement('div');
			element.className = 'town-scene-label town-scene-place';
			element.innerHTML = '<span></span><b></b>';
			element.firstChild.textContent = names[place];

			// L'étiquette se pose hors du groupe, que sa taille agrandirait avec lui. Celle d'un lieu qui se tait reste
			// hors de la scène, où rien ne la montre ni ne lui cherche de place
			const label = new addons.CSS2DObject(element);
			label.position.set(x, TownPlaces.HEIGHTS[place] ?? height + TownPlaces.LABEL, z);

			const quiet = (place === TownPlaces.OTHER && flows.isQuiet(place));

			if(quiet === false) {
				this.root.add(label);
			}

			this.places[place] = {
				label,
				element,
				at: [x, z],
				height,
				radius,
				door: [entry.x, entry.z],
				near,
				pile: spot.pile ?? [x, z],
				quiet,
				pivot,
				name: names[place],
				nodes: { name: element.firstChild, amount: element.lastChild, complement: null },
				amount: null,
				sense: 0,
				title: null,
				complement: null,
				empty: false,
				closingChangesLine: false
			};

		}

	}

	/**
	 * Les instants où la porte des associés est grande ouverte, en secondes de la scène : un par mois d'un apport, où leurs
	 * pièces partent, et un par mois d'un remboursement, où elles arrivent (`GATE`). Comme pour `TownScene.getOccasions()`,
	 * un mouvement qui ne fait pas une pièce n'ouvre rien.
	 */
	static getGates(flows, monthLength) {

		const [contribution, refund] = TownPlaces.GATE;
		const [contributed, refunded] = flows.coins(TownPlaces.ASSOCIATES);
		const at = (coins, share) => coins.flatMap((count, month) => (count > 0) ? [(month + share) * monthLength] : []);

		return [...at(contributed, contribution), ...at(refunded, refund)];

	}

	/**
	 * L'ouverture de la porte des associés à l'instant `time`, de 0 à 1, en cloche autour de chacun de ses instants `gates`.
	 */
	static getGate(gates, monthLength, time) {

		const width = TownPlaces.GATE[2] * monthLength;

		// Lu à chaque image : les instants se parcourent sans construire de tableau
		return gates.reduce((open, gate) => Math.max(open, Math.exp(-(((time - gate) / width) ** 2))), 0);

	}

	/**
	 * Le bout du sentier qui part de `entry`, côté cochon, hors de son corps.
	 */
	static getNear([x, z]) {

		const distance = Math.hypot(x, z);

		return [x / distance * TownScene.COIN_NEAR, z / distance * TownScene.COIN_NEAR];

	}

	/**
	 * La porte des salaires, qui n'ont que leur pile : le bord de son socle plein, côté cochon, d'où une pièce qu'ils
	 * versent part sans traverser les colonnes.
	 */
	static getStaffDoor([x, z]) {

		const k = 1 - (TownScene.PILE_STEP * 2 + TownCoins.DRUM[0]) / Math.hypot(x, z);

		return [x * k, z * k];

	}

	/**
	 * La terre du lieu `place`, au format de `TownRoads.getEarth()` : son sentier, de `entry`, où ses pièces arrivent, jusqu'à
	 * la place, par le portillon de son modèle s'il en a un, son parvis s'il en a un, devant l'étal des clients le coin où
	 * ils attendent, et si les rues `parts` ont celle du sud, les chemins de son rond. `anchors` rend les ancres d'un
	 * modèle, comme pour `TownPeople.getPost()`.
	 */
	static getEarth(place, entry, anchors, parts) {

		const near = TownPlaces.getNear(entry);
		const straight = (from, to) => TownMotion.round([from, to], 0);
		const round = (name, center, radius) => ({ name, shape: 'round', points: [center, center], half: radius });

		// Un lieu clos par un muret sort par son portillon : le sentier va du seuil au portillon, puis droit dehors jusqu'au
		// milieu du parvis, qui touche le muret. De là, il rejoint la ligne droite de la porte au cochon au bout du parvis
		// qu'elle porterait (`PARVIS_DOOR`), et la suit : hors de la cour, la terre est celle d'après laquelle la référence
		// a retiré ses arbres, et le sentier n'en touche aucun qu'elle garde
		const spot = TownScene.PLACES[place];
		const gate = (spot.model === null) ? null : (anchors(spot.model)?.portillon ?? null);

		if(gate !== null) {

			const [gateX, gateZ] = TownPeople.getPoint(spot, [gate[0], gate[2]]);
			const reach = Math.hypot(gateX - entry[0], gateZ - entry[1]);
			const radius = TownPlaces.PARVIS[place];
			const parvis = [gateX + (gateX - entry[0]) / reach * radius, gateZ + (gateZ - entry[1]) / reach * radius];
			const k = (TownPlaces.PARVIS_DOOR + radius) / Math.hypot(near[0] - entry[0], near[1] - entry[1]);
			const join = [entry[0] + (near[0] - entry[0]) * k, entry[1] + (near[1] - entry[1]) * k];

			return [
				{ name: place +'.path', shape: 'band', points: TownMotion.round([entry, parvis, join, near], 0), half: TownPlaces.PATHS[place] / 2 },
				round(place +'.parvis', parvis, radius)
			];

		}

		const earth = [{ name: place +'.path', shape: 'band', points: straight(entry, near), half: TownPlaces.PATHS[place] / 2 }];

		if(Object.hasOwn(TownPlaces.PARVIS, place)) {
			const k = TownPlaces.PARVIS_DOOR / Math.hypot(near[0] - entry[0], near[1] - entry[1]);
			earth.push(round(place +'.parvis', [entry[0] + (near[0] - entry[0]) * k, entry[1] + (near[1] - entry[1]) * k], TownPlaces.PARVIS[place]));
		}

		if(place === TownPlaces.CUSTOMERS) {

			const market = TownPeople.getMarket(anchors);
			const seller = TownPeople.getPost(TownPeople.SELLER, anchors);

			// Les deux chemins partent du rond où la camionnette fait demi-tour, comme dans la maquette, d'où elle livre l'étal
			const [from] = TownRoads.PARTS.south.rounds;
			const street = parts.includes('south');

			if(street && market !== null) {
				earth.push({ name: place +'.alley', shape: 'band', points: TownMotion.round([from, market.stall, market.bend, seller[0]], TownPeople.BEND), half: TownPlaces.ALLEY / 2 });
			}

			if(market !== null) {

				const stood = [...TownPeople.CUSTOMERS.map(role => TownPeople.getPost(role, anchors)[0]), ...market.spots];
				const queue = [0, 1].map(axis => stood.reduce((sum, point) => sum + point[axis], 0) / stood.length);

				earth.push(round(place +'.queueRound', queue, TownPlaces.QUEUE_ROUND));

				if(street) {
					earth.push({ name: place +'.queue', shape: 'band', points: straight(from, queue), half: TownPlaces.QUEUE / 2 });
				}

			}

		}

		return earth;

	}

	keys() {
		return Object.keys(this.places);
	}

	get(place) {
		return this.places[place];
	}

	// Si `key` est celle d'un lieu étiqueté : le choix n'en retient pas d'autre (`TownScene.choose()`)
	has(key) {
		return Object.hasOwn(this.places, key);
	}

	// Les étiquettes à placer, chacune avec son rang (`createTag()`). Celle des autres, un reste de comptes, se place
	// après les lieux : posée sur la malle, plus près de la caméra que la banque et la concession, elle leur prendrait
	// leur place
	getLabels() {
		return Object.entries(this.places).filter(([, { quiet }]) => quiet === false).map(([place, { label, element }]) => [label, element, (place === TownPlaces.OTHER) ? 2 : 1]);
	}

	getElements() {
		return Object.entries(this.places).map(([place, { element }]) => [place, element]);
	}

	// Le pivot du drapeau du palais de l'État, que le décor met en berne (`TownDecor.updateFlag()`), null quand le modèle du
	// palais manque à la cuisson
	getFlag() {
		return this.wind.find(({ name }) => name === 'drapeau')?.pivot ?? null;
	}

	// Le lieu dont `label` est l'étiquette, ou undefined pour une étiquette qui n'est pas celle d'un lieu
	find(label) {
		return Object.values(this.places).find(entry => entry.label === label);
	}

	// L'emprise au sol de chaque lieu et le dessus de son étiquette, pour le cadrage
	getCorners() {

		return Object.values(this.places).flatMap(({ label, at: [x, z], radius }) => [
			[x - radius, 0, z - radius], [x + radius, 0, z - radius], [x - radius, 0, z + radius], [x + radius, 0, z + radius],
			[x, label.position.y + TownPlaces.LABEL / 2, z]
		]);

	}

	// Le volume de chaque bâtiment, avec l'étiquette de son lieu, le bloc d'un modèle manquant compris : le sol des salaires
	// n'en a pas. `foot` est ce que le nom du lieu ne couvre jamais, comme dans la maquette (`sien`, `main.js`) : le bas, du
	// sol à mi-hauteur, où l'on voit ce qui s'y passe, et le bâtiment entier pour les ventes, nommées à côté de lui, comme
	// pour l'État, nommé dessous (`TownScene.createTag()`)
	getBuildings() {

		return Object.entries(this.places)
			.filter(([, { height }]) => height > 0)
			.map(([place, { label, at: [x, z], height, radius }]) => {
				const corners = TownScene.getBox(x - radius, x + radius, z - radius, z + radius, height);
				return { label, corners, foot: (place === TownPlaces.CUSTOMERS || place === TownPlaces.STATE) ? corners : TownScene.getBox(x - radius, x + radius, z - radius, z + radius, height / 2) };
			});

	}

	/**
	 * `read` rend ce que dit l'étiquette d'un lieu à l'instant montré (`TownScene.readPlace()`) : son montant écrit, son sens
	 * (vert à 1, rouge à −1, sans couleur à 0), le nom qu'elle prend à la place de celui du lieu ou null, la ligne de
	 * complément sous le montant ou null, s'il n'a rien à dire (montant arrondi nul et pas de ligne de complément) et
	 * si la clôture change cette ligne. Une étiquette ne se réécrit que lorsque l'un des quatre premiers change. `doors`
	 * donne l'ouverture de la pièce mobile de chaque lieu de `DOORS`, de 0 à 1.
	 */
	update(read, doors) {

		for(const [place, entry] of Object.entries(this.places)) {

			if(entry.pivot !== null) {
				TownPlaces.DOORS[place].open(entry.pivot, doors[place]);
			}

			const [amount, sense, name, complement, empty, closingChangesLine] = read(place);
			const title = name ?? entry.name;

			entry.empty = empty;
			entry.closingChangesLine = closingChangesLine;

			if(amount === entry.amount && sense === entry.sense && title === entry.title && complement === entry.complement) {
				continue;
			}

			entry.amount = amount;
			entry.sense = sense;
			entry.title = title;
			entry.complement = complement;
			entry.nodes.name.textContent = title;
			entry.nodes.amount.textContent = amount;
			entry.element.classList.toggle('town-scene-positive', sense > 0);
			entry.element.classList.toggle('town-scene-negative', sense < 0);

			// La case nait avec son premier contenu, sous le montant, qui garde la sienne
			if(complement !== null && entry.nodes.complement === null) {
				entry.nodes.complement = document.createElement('small');
				entry.element.append(entry.nodes.complement);
			}

			if(entry.nodes.complement !== null) {
				entry.nodes.complement.textContent = complement ?? '';
			}

		}

	}

	// Un clic sur la table, le barbecue ou un convive ouvre les salaires, comme un clic sur leur sol. Le centre vient du
	// décor, qui se monte après les lieux
	addFeast([x, z]) {

		const group = this.targets.children.find(group => group.userData.place === TownPlaces.STAFF);

		const feast = new this.THREE.Mesh(new this.THREE.CircleGeometry(TownScene.STAFF.feast, 16).rotateX(-Math.PI / 2), this.hidden);
		feast.position.set(x - group.position.x, TownPlaces.GROUND, z - group.position.z);
		group.add(feast);

	}

	dispose() {
		this.hidden.dispose();
	}

}

/**
 * Le quai des achats, au nord du plateau, en face de la trésorerie : un tas par famille d'achats réglés, fait de l'objet de
 * la famille, qui monte avec ce qu'elle a couté depuis le début de l'exercice. Son nom et son montant sont une étiquette
 * posée juste au-dessus du tas. Un exercice sans achat réglé n'a pas de quai.
 */
class TownQuay {

	// Le nom d'une famille va à la ligne dès qu'une ligne passerait ce nombre de signes, un mot plus long restant entier
	// sur la sienne (ETI-61) : les étiquettes du quai sont aussi étroites que leurs mots le permettent
	static WRAP = 10;

	static getLines(name) {

		return name.split(' ').reduce((lines, word) => {

			if(lines.length > 0 && (lines.at(-1) + ' ' + word).length <= TownQuay.WRAP) {
				lines[lines.length - 1] += ' ' + word;
			} else {
				lines.push(word);
			}

			return lines;

		}, []);

	}

	// Le nom court d'une famille, celui de son étiquette repliée : ce qui précède sa première virgule, ou son premier mot
	// quand cela passe SHORT signes
	static SHORT = 13;

	static getShortName(name) {

		const head = name.split(',')[0];

		return (head.length > TownQuay.SHORT) ? head.split(' ')[0] : head;

	}

	// L'objet de chaque famille, par la clé que lui donne la charge (`TownSetting::FAMILY_*`) : le modèle cuit qui la montre
	static FAMILIES = {
		plants: 'plants',
		livestock: 'sac',
		energy: 'jerrican',
		supplies: 'outils',
		maintenance: 'pneu',
		goods: 'carton',
		services: 'classeur',
		other: 'cageot'
	};

	// Ce qui précède la clé d'une famille dans celle de sa fiche : « other » nomme aussi un lieu
	static KEY = 'family:';

	// La dalle, de la pierre des socles, a les bouts du socle de la trésorerie et se tient au nord du plateau à l'écart qui
	// sépare ce socle du plateau, comme dans la maquette (`getBase()`) : sa profondeur, et la marge qu'elle garde à chaque bout
	static DEPTH = 14;
	static MARGIN = 1;

	// Ce que la vue tient au-dessus du plus haut tas plein, en mètres : l'air que gardaient les mâts du quai de la maquette, d'où
	// la vue de départ a été réglée
	static AIR = 28.8;

	// Un objet se lit depuis la vue d'ensemble : il se pose grossi, quatre par couche, deux de front et deux de fond
	static SCALE = 5.25;
	static LAYER = 4;

	// L'écart entre deux objets voisins d'une couche, en mètres
	static GAP = .3;

	// Une couche sur deux tourne d'un rien dans un sens, les autres dans l'autre : le tas n'est pas un mur
	static TILTS = [-.06, .09];

	// L'objet d'une famille dont le modèle manque à la cuisson : sa largeur, sa hauteur et sa profondeur
	static BOX = [1, .6, .7];

	// Les pièces d'un objet dont le modèle manque à la cuisson, au format de celles d'un modèle monté : une boite posée au sol,
	// du gris de la maquette, qu'aucune saison ne touche, pour qu'un manque se voie comme un manque et non comme un décor
	static getSpare(THREE) {

		const [width, height, depth] = TownQuay.BOX;

		return [{ geometry: new THREE.BoxGeometry(width, height, depth).translate(0, height / 2, 0), color: TownScene.SPARE }];

	}

	static getKey(family) {
		return TownQuay.KEY + family;
	}

	// La famille dont `place` est la clé de fiche, ou null
	static getFamily(place) {
		return (typeof place === 'string' && place.startsWith(TownQuay.KEY)) ? place.slice(TownQuay.KEY.length) : null;
	}

	// Le volume d'un tas, du sol au pied de son étiquette : deux objets de front et deux de fond autour de son centre
	static getBox({ at: [x, z], reach: [along, across], label }) {
		return TownScene.getBox(x - along, x + along, z - across, z + across, label.position.y);
	}

	// Les bords ouest, est, nord et sud de la dalle, lus sur le socle de la trésorerie posé sur la ligne `line`
	// (`TownTreasuryCurve.getLine()`) et sur le plateau : le quai suit le socle quand il recule
	static getBase(line) {

		const { WEST, LENGTH, MARGIN, BASE } = TownTreasuryCurve;
		const [, , north, south] = TownScene.PLATEAU;
		const edge = north - (line + BASE[0] - south);

		return [WEST - MARGIN, WEST + LENGTH + MARGIN, edge - TownQuay.DEPTH, edge];

	}

	constructor(THREE, addons, build, material, purchases, names, line) {

		this.purchases = purchases;
		this.line = line;

		this.root = new THREE.Group();

		// Ce qu'un clic peut viser : la dalle et chaque tas
		this.targets = new THREE.Group();
		this.root.add(this.targets);

		this.families = {};

		if(purchases.families.length === 0) {
			return;
		}

		const [west, east, north, south] = TownQuay.getBase(this.line);
		const depth = TownScene.PLATEAU[4];

		// Les familles se partagent la dalle, la première au bout est, comme dans la maquette
		const step = (east - west - 2 * TownQuay.MARGIN) / purchases.families.length;

		// De plain-pied avec le plateau, comme le socle de la trésorerie
		const slab = new THREE.Mesh(new THREE.BoxGeometry(east - west, depth, south - north), material(TownTreasuryCurve.BASE_COLOR));
		slab.position.set((west + east) / 2, TownRoads.HEIGHT - depth / 2, (north + south) / 2);
		slab.receiveShadow = true;
		slab.userData.place = TownScene.QUAY;
		this.targets.add(slab);

		const matrix = new THREE.Matrix4();
		const position = new THREE.Vector3();
		const rotation = new THREE.Quaternion();
		const up = new THREE.Vector3(0, 1, 0);
		const scale = new THREE.Vector3().setScalar(TownQuay.SCALE);
		const bounds = new THREE.Box3();

		purchases.families.forEach((family, index) => {

			const parts = build(TownQuay.FAMILIES[family])?.parts ?? TownQuay.getSpare(THREE);

			bounds.makeEmpty();

			for(const part of parts) {
				part.geometry.computeBoundingBox();
				bounds.union(part.geometry.boundingBox);
			}

			// L'objet se pose face au plateau : sa largeur suit le quai, sa profondeur le traverse
			const along = (bounds.max.x - bounds.min.x) * TownQuay.SCALE + TownQuay.GAP;
			const across = (bounds.max.z - bounds.min.z) * TownQuay.SCALE + TownQuay.GAP;
			const height = bounds.max.y * TownQuay.SCALE;

			const x = east - TownQuay.MARGIN - step * (index + .5);
			const z = (north + south) / 2;
			const capacity = purchases.getCapacity(family);

			const group = new THREE.Group();
			group.userData.place = TownQuay.getKey(family);
			this.targets.add(group);

			// Chaque objet a sa place une fois pour toutes : le tas monte en en montrant plus
			const meshes = parts.map(part => {

				const mesh = new THREE.InstancedMesh(part.geometry, material(part.color), capacity);
				mesh.castShadow = true;
				mesh.receiveShadow = true;
				mesh.frustumCulled = false;
				mesh.count = 0;

				for(let i = 0; i < capacity; i++) {

					const layer = Math.floor(i / TownQuay.LAYER);
					const rank = i % TownQuay.LAYER;

					position.set(x + ((rank % 2) ? along / 2 : -along / 2), layer * height, z + ((rank < 2) ? across / 2 : -across / 2));
					rotation.setFromAxisAngle(up, TownQuay.TILTS[layer % 2]);

					mesh.setMatrixAt(i, matrix.compose(position, rotation, scale));

				}

				group.add(mesh);

				return mesh;

			});

			const element = document.createElement('div');
			element.className = 'town-scene-label town-scene-family';
			element.innerHTML = '<span></span><b></b>';
			const name = TownQuay.getLines(names[family]).join('\n');
			element.firstChild.textContent = name;

			const label = new addons.CSS2DObject(element);
			label.position.set(x, 0, z);
			this.root.add(label);

			const pile = { meshes, label, element, name, shortName: TownQuay.getShortName(names[family]), height, capacity, at: [x, z], reach: [along, across], box: [], weight: 0, count: null, amount: null };
			pile.box = TownQuay.getBox(pile);

			this.families[family] = pile;

		});

	}

	// Chaque tas dans l'ordre du quai, avec son étiquette, son volume (`box`) et son montant sans signe (`weight`)
	getPiles() {
		return Object.values(this.families);
	}

	getElements() {
		return Object.entries(this.families).map(([family, { element }]) => [TownQuay.getKey(family), element]);
	}

	// L'emprise de la dalle et, au-dessus de son bord nord, l'air que la vue garde au-dessus du plus haut tas plein, pour le
	// cadrage
	getCorners() {

		if(this.purchases.families.length === 0) {
			return [];
		}

		const [west, east, north, south] = TownQuay.getBase(this.line);
		const top = Math.max(...Object.values(this.families).map(({ height, capacity }) => Math.ceil(capacity / TownQuay.LAYER) * height)) + TownQuay.AIR;

		return [
			[west, 0, north], [east, 0, north], [west, 0, south], [east, 0, south],
			[west, top, north], [east, top, north]
		];

	}

	/**
	 * `read` rend le montant d'une famille à l'instant montré et dit s'il est négatif. Un tas ne se refait et une étiquette
	 * ne se réécrit que lorsque leur nombre d'objets ou leur montant change.
	 */
	update(time, read) {

		for(const [family, entry] of Object.entries(this.families)) {

			const count = Math.min(entry.capacity, this.purchases.countAt(family, time));

			// Un remboursement pose un tas comme un achat : c'est sa taille qui donne son rang à l'étiquette
			entry.weight = Math.abs(Math.round(this.purchases.paidAt(family, time)));

			if(count !== entry.count) {

				entry.count = count;

				// three garde la sphère englobante d'un maillage instancié à son premier clic : faite sur un tas vide, elle
				// écarterait tous les suivants
				for(const mesh of entry.meshes) {
					mesh.count = count;
					mesh.boundingSphere = null;
				}

				entry.label.position.y = Math.ceil(count / TownQuay.LAYER) * entry.height;

				entry.box = TownQuay.getBox(entry);

			}

			const [amount, negative] = read(family);

			if(amount !== entry.amount) {
				entry.amount = amount;
				entry.element.lastChild.textContent = amount;
				entry.element.classList.toggle('town-scene-negative', negative);
			}

		}

	}

	dispose() {

		for(const { meshes } of Object.values(this.families)) {
			for(const mesh of meshes) {
				mesh.dispose();
			}
		}

	}

}

/**
 * Une plaque du bourg, celles de l'étalage et des deux frises : un canevas tourné vers la caméra (`THREE.Sprite`), ses
 * lignes l'une sous l'autre, la dernière en gras, comme les plaques de la maquette (`bilan.js`, `plaque()`). Le canevas
 * prend une fois pour toutes la taille du plus long texte qu'elle aura à porter, `samples` : il se réécrit sans se
 * redimensionner, et seulement quand son texte ou ses couleurs changent. `anchor` est la part de sa largeur où elle se
 * tient, .5 centrée sur son point, 0 par son bord gauche, 1 par son bord droit ; son pied est sur son point. Une plaque
 * `over` ne se cache derrière rien (ETI-80) : celles des frises, contre un ruban qui monte et descend.
 */
class TownPlate {

	// Le corps du texte, le pas d'une ligne, les marges du haut et du bas ensemble, celles des deux côtés ensemble, et le
	// rayon des coins, en pixels du canevas
	static SIZE = 64;
	static LINE = 78;
	static PAD = 28;
	static SIDE = 56;
	static RADIUS = 26;

	// Le papier et l'encre des plaques du bourg, puis l'inverse pour une plaque allumée : le titre d'une frise, le jeu
	// montré
	static PAPER = '#fbf6ea';
	static INK = '#2f2a3a';
	static COLORS = [TownPlate.PAPER, TownPlate.INK];
	static LIT = [TownPlate.INK, TownPlate.PAPER];

	static getFont(index, count) {
		return ((index === count - 1 && count > 1) ? 700 : 600) +' '+ TownPlate.SIZE +'px '+ TownDecor.FONT;
	}

	// La hauteur d'une plaque de `count` lignes, en pixels du canevas
	static getHeight(count) {
		return TownPlate.PAD + TownPlate.LINE * count;
	}

	// Une plaque posée par-dessus la scène se dessine après tout ce qui a de la profondeur
	static OVER = 4;

	// Une plaque des frises se lit à partir de `LEGIBLE` pixels, ou de la part `LEGIBLE_SHARE` de la hauteur du canevas si
	// elle est plus grande : le cadre tient le même bourg à toute taille, une plaque grandit avec le canevas et une étiquette
	// non, et une plaque qui reste un détail de l'image d'un grand écran n'y chasse pas les noms
	static LEGIBLE = 8;
	static LEGIBLE_SHARE = .01;

	static getLegible(height) {
		return Math.max(TownPlate.LEGIBLE, height * TownPlate.LEGIBLE_SHARE);
	}

	// Ce qu'une plaque grandit au plus quand la caméra recule (`TownScene.growPlates()`), faute d'un plafond propre que sa
	// frise lui donne (`CEILINGS`), la valeur de la maquette (`bilan.js`)
	static GROWTH = 2;

	// Les plaques des frises, en mètres : la hauteur d'une plaque de mois et le pied d'une plaque posée au socle, puis un
	// titre, sur son piquet de POST d'épaisseur, haut de TITLE[0] plus TITLE[1] par ligne
	static MONTH = 2.8;
	static FOOT = .3;
	static TITLE = [1.2, 1.9];
	static POST = .14;

	/**
	 * Pose dans `parent` une plaque des frises, haute de `height` mètres, son pied en `x`, `y`, `z`. Son texte ne change pas :
	 * elle s'écrit une fois.
	 */
	static put(THREE, parent, lines, height, x, y, z, anchor = .5, colors = TownPlate.COLORS) {

		const plate = new TownPlate(THREE, [lines], anchor, true);

		plate.write(lines, colors);
		plate.setHeight(height);
		plate.sprite.position.set(x, y, z);
		parent.add(plate.sprite);

		return plate;

	}

	// Un poteau d'encre de `height` mètres, son pied en `x`, `z`. Il ne porte pas d'ombre : la plaque qu'il tient n'en a pas
	static putPost(THREE, parent, material, x, height, z) {

		const post = new THREE.Mesh(new THREE.BoxGeometry(TownPlate.POST, height, TownPlate.POST).translate(0, height / 2, 0), material(TownPlate.INK));
		post.position.set(x, 0, z);
		parent.add(post);

		return post;

	}

	// Le titre d'une frise, en plaque allumée au bout d'un piquet haut de `height` mètres
	static putOnPost(THREE, parent, material, lines, x, height, z) {

		TownPlate.putPost(THREE, parent, material, x, height, z);

		return TownPlate.put(THREE, parent, lines, TownPlate.TITLE[0] + TownPlate.TITLE[1] * lines.length, x, height, z, .5, TownPlate.LIT);

	}

	/**
	 * Les coins des plaques montrées parmi `plates` dans le plateau, une liste par plaque, pour `camera` : aucune étiquette ne
	 * se pose sur elles (`TownScene.addObstacles()`). `axis` et `point` sont des vecteurs de travail.
	 */
	static getShownCorners(plates, camera, axis, point) {

		const right = axis.setFromMatrixColumn(camera.matrixWorld, 0).normalize().toArray();
		const up = axis.setFromMatrixColumn(camera.matrixWorld, 1).normalize().toArray();

		return plates
			.filter(({ sprite }) => sprite.visible)
			.map(plate => plate.getCorners(plate.sprite.getWorldPosition(point).toArray(), right, up));

	}

	constructor(THREE, samples, anchor, over = false) {

		this.anchor = anchor;
		this.perPixel = 0;
		this.growth = 1;
		this.ceiling = TownPlate.GROWTH;

		this.canvas = document.createElement('canvas');
		this.context = this.canvas.getContext('2d');

		[this.canvas.width, this.canvas.height] = this.getSize(samples);

		this.texture = new THREE.CanvasTexture(this.canvas);
		this.texture.colorSpace = THREE.SRGBColorSpace;

		this.material = new THREE.SpriteMaterial({ map: this.texture, transparent: true, depthTest: (over === false), depthWrite: (over === false) });

		this.sprite = new THREE.Sprite(this.material);
		this.sprite.center.set(anchor, 0);

		if(over) {
			this.sprite.renderOrder = TownPlate.OVER;
		}

		// Ce que le papier couvre du canevas, en pixels : son bord gauche, sa largeur, et sa hauteur depuis le pied
		this.paper = [0, 0, 0];
		this.written = null;

	}

	// Le canevas en pixels, largeur puis hauteur : celui du plus long texte de `samples`, sur le plus de lignes
	getSize(samples) {
		return [Math.ceil(Math.max(...samples.map(lines => this.measure(lines)))) + TownPlate.SIDE, TownPlate.getHeight(Math.max(...samples.map(lines => lines.length)))];
	}

	// La largeur de la plus longue ligne, en pixels du canevas
	measure(lines) {

		return Math.max(...lines.map((line, index) => {
			this.context.font = TownPlate.getFont(index, lines.length);
			return this.context.measureText(line).width;
		}));

	}

	write(lines, [paper, ink]) {

		const written = [...lines, paper].join('\n');

		if(written === this.written) {
			return;
		}

		this.written = written;

		const { canvas, context } = this;

		// Un montant d'entre deux fins de mois peut passer d'un chiffre celui des échantillons : le papier reste dans le canevas
		const width = Math.min(canvas.width, Math.ceil(this.measure(lines)) + TownPlate.SIDE);
		const height = TownPlate.getHeight(lines.length);
		const left = (canvas.width - width) * this.anchor;
		const top = canvas.height - height;

		context.clearRect(0, 0, canvas.width, canvas.height);
		context.fillStyle = paper;
		context.beginPath();
		context.roundRect(left, top, width, height, TownPlate.RADIUS);
		context.fill();

		context.fillStyle = ink;
		context.textAlign = 'center';
		context.textBaseline = 'middle';

		lines.forEach((line, index) => {
			context.font = TownPlate.getFont(index, lines.length);
			context.fillText(line, left + width / 2, top + TownPlate.PAD / 2 + TownPlate.LINE * (index + .5));
		});

		this.paper = [left, width, height];
		this.texture.needsUpdate = true;

	}

	// `perPixel` garde l'échelle de la cote : la croissance s'y applique sans s'y cumuler
	setScale(perPixel) {
		this.perPixel = perPixel;
		this.sprite.scale.set(this.canvas.width * perPixel * this.growth, this.canvas.height * perPixel * this.growth, 1);
	}

	setGrowth(growth) {
		this.growth = growth;
		this.setScale(this.perPixel);
	}

	// Une plaque des frises se cote par la hauteur de son papier, en mètres, pour le nombre de lignes de ses échantillons
	setHeight(metres) {
		this.setScale(metres / this.canvas.height);
	}

	/**
	 * Les quatre coins du papier dans le plateau, `[x, y, z]`, pour la plaque posée en `origin` et une caméra dont `right` et
	 * `up` sont les axes de l'image : un sprite se dessine dans le plan de l'image.
	 */
	getCorners(origin, right, up) {

		const [left, width, height] = this.paper;
		const shift = this.anchor * this.canvas.width;

		return [left, left + width].flatMap(across => [0, height].map(along => [0, 1, 2].map(axis => origin[axis] + (right[axis] * (across - shift) + up[axis] * along) * this.perPixel * this.growth)));

	}

	dispose() {
		this.texture.dispose();
		this.material.dispose();
	}

}

/**
 * Le choix du jeu de l'étalage, un segment par jeu accolé aux autres sur un rail, au dessin des options de filtre de
 * l'interface (`util-filter-options`, `main/main/static/css/component.css`) : le segment du jeu montré est une pastille
 * d'encre, les autres s'écrivent à l'encre sur le rail, et le survol pose une pastille d'encre légère sous celui qu'il vise.
 * Le rail se détache du sol par son ombre, comme un bouton. Un seul sprite porte tous les segments, qui restent ainsi
 * accolés sous tous les angles de la caméra, et le clic lit le sien à l'endroit du sprite que le rayon touche (`getSet()`).
 */
class TownChooser extends TownPlate {

	// L'air du rail autour des segments, et celui d'un segment de part et d'autre de son nom, ensemble, en pixels du canevas
	static RAIL = 10;
	static SIDE = 64;

	// L'ombre du rail, son flou et sa descente en pixels du canevas, et son encre ; le filet qui borde le rail
	static SHADOW = { blur: 16, drop: 6, color: 'rgba(47, 42, 58, .45)' };
	static EDGE = { width: 3, color: 'rgba(47, 42, 58, .2)' };

	// La pastille du segment survolé
	static HOVER = 'rgba(47, 42, 58, .22)';

	/**
	 * `sets` dans l'ordre des segments, de gauche à droite, et `names` leurs noms, `anchor` comme pour une plaque. Les
	 * segments prennent tous la largeur du plus long nom : le rail se lit en parts égales d'un même geste.
	 */
	constructor(THREE, sets, names, anchor) {

		super(THREE, [names], anchor);

		this.sets = sets;
		this.names = names;

		this.paper = [0, this.canvas.width, this.canvas.height];

	}

	// Le rail, ses segments égaux et la marge de son ombre tout autour, descente comprise sous lui
	getSize([names]) {

		const { blur, drop } = TownChooser.SHADOW;

		return [
			2 * (blur + TownChooser.RAIL) + names.length * this.getSegment(names),
			2 * (blur + TownChooser.RAIL) + drop + TownPlate.getHeight(1)
		];

	}

	// La largeur d'un segment, en pixels du canevas
	getSegment(names) {
		return Math.ceil(Math.max(...names.map(name => this.measure([name])))) + TownChooser.SIDE;
	}

	// Le jeu du segment touché au point `uv` du sprite, le plus proche quand le rayon passe dans la marge de l'ombre
	getSet(uv) {

		const start = TownChooser.SHADOW.blur + TownChooser.RAIL;
		const index = Math.floor((uv.x * this.canvas.width - start) / this.getSegment(this.names));

		return this.sets[Math.min(this.sets.length - 1, Math.max(0, index))];

	}

	/**
	 * Dessine le rail avec `chosen` en pastille d'encre et `hovered` en pastille légère, null quand rien n'est survolé. Un
	 * segment choisi survolé reste tel quel : le survol ne promet rien sur un jeu déjà montré.
	 */
	draw(chosen, hovered) {

		const written = chosen +':'+ hovered;

		if(written === this.written) {
			return;
		}

		this.written = written;

		const { canvas, context } = this;
		const { blur } = TownChooser.SHADOW;
		const segment = this.getSegment(this.names);
		const height = TownPlate.getHeight(1);
		const rail = [blur, blur, canvas.width - 2 * blur, height + 2 * TownChooser.RAIL];

		context.clearRect(0, 0, canvas.width, canvas.height);

		context.save();
		context.shadowColor = TownChooser.SHADOW.color;
		context.shadowBlur = blur;
		context.shadowOffsetY = TownChooser.SHADOW.drop;
		context.fillStyle = TownPlate.PAPER;
		context.beginPath();
		context.roundRect(...rail, rail[3] / 2);
		context.fill();
		context.restore();

		context.lineWidth = TownChooser.EDGE.width;
		context.strokeStyle = TownChooser.EDGE.color;
		context.stroke();

		context.font = TownPlate.getFont(0, 1);
		context.textAlign = 'center';
		context.textBaseline = 'middle';

		this.sets.forEach((set, index) => {

			const left = blur + TownChooser.RAIL + index * segment;
			const top = blur + TownChooser.RAIL;
			const fill = (set === chosen) ? TownPlate.INK : ((set === hovered) ? TownChooser.HOVER : null);

			if(fill !== null) {
				context.fillStyle = fill;
				context.beginPath();
				context.roundRect(left, top, segment, height, height / 2);
				context.fill();
			}

			context.fillStyle = (set === chosen) ? TownPlate.PAPER : TownPlate.INK;
			context.fillText(this.names[index], left + segment / 2, top + TownPlate.PAD / 2 + TownPlate.LINE / 2);

		});

		this.texture.needsUpdate = true;

	}

}

/**
 * L'étalage des ventes livrées, sur la ligne du ruban de la trésorerie (`TownTreasuryCurve.getLine()`) : avec un plan, devant
 * le champ, d'où viennent les ventes ; sans plan, tourné d'un quart contre l'ouest du plateau, sa première pile au sud.
 * Une pile de cagettes par espèce, ou par produit, qui monte avec ce qui a été livré depuis le début de l'exercice, teinte
 * de la couleur de son espèce et coiffée de son plant. Les piles se classent au cumul de l'instant et se dépassent en
 * glissant ; la onzième, ce que les autres lignes ont vendu ensemble, reste au bout. Devant chacune, sa plaque dit son nom
 * et son montant. Les deux jeux sont bâtis à l'ouverture et un seul se montre, choisi sur le sélecteur du bout de
 * l'étalage (`TownChooser`) : la bascule ne rebâtit rien. Une charge sans vente livrée n'a pas d'étalage.
 *
 * Ses mesures sont celles de la maquette (`bilan.js`), dans le repère de l'étalage : x le long des piles, z vers les plaques.
 */
class TownStall {

	// Le modèle cuit d'une cagette, celui de la famille « Autres achats » du quai
	static MODEL = 'cageot';

	// Ce qui précède le jeu et la clé d'une pile dans la clé de sa fiche
	static KEY = 'sale:';

	// Le pas d'une pile, et le nombre de piles classées : la onzième prend la case d'après
	static STEP = 10.4;
	static SLOTS = 10;

	// Le socle, en mètres derrière les piles, et sa demi-longueur, qui porte les dix cases avec un mètre de marge
	static BACK = 4.6;
	static END = 53;

	// L'air que l'étalage garde entre son bout est et le socle de la trésorerie, sur la même ligne que lui
	static APART = 6;

	// Les deux poses de la maquette (`PLAQUES_ETAL`). Le long du ruban, avec un plan, le socle s'arrête au pied des plaques
	// (`front`), centrées à `plate` devant leur pile, un nom de plus de `cut` signes coupé en deux lignes ; le choix du jeu
	// est centré sur la case `choice`, entre les deux cases qui précèdent la première pile, et le socle s'allonge de `extra`
	// vers l'ouest pour le porter. Sans plan, tourné d'un quart, l'étalage est à `reach` du bord du plateau, plus l'écart qui
	// sépare le socle de la trésorerie du plateau ; deux piles voisines s'y voient l'une au-dessus de l'autre, et chaque
	// plaque tient donc sur une ligne, à `plate` à droite de sa pile, tenue par son bord gauche. Le choix du jeu est à
	// `choice` au-delà de la dernière pile, tenu par son bord gauche lui aussi, et le socle s'allonge de `extra` vers lui
	static ALONG = { front: 17.3, plate: 17, cut: 10, oneLine: false, anchor: .5, choice: -1.5, extra: 19 };
	static ACROSS = { front: 7, plate: 3, cut: Infinity, oneLine: true, anchor: 0, choice: 3, extra: 3.5, reach: 28.5 };

	// Une cagette grossie, la hauteur d'une couche, l'écart de ses deux colonnes à l'axe de la pile, et le recul d'une
	// couche sur deux. La onzième pile, plus haute qu'aucune autre quand les ventes sont dispersées, se range sur trois rangs
	// de profondeur pour ne pas monter au ciel
	static SCALE = 4.2;
	static LAYER = 1.97;
	static HALF = 2.3;
	static STAGGER = .33;
	static ROWS = [0, -2.7, 2.7];

	// Le plus haut que monte une pile, en mètres : au-delà, elle ne grandit plus et sa plaque porte seule le montant
	static HEIGHT = 16;

	// Le plus haut et le plus large d'un plant qui coiffe une pile, en mètres de la scène, quelle que soit son espèce : un
	// arbre à sa taille vraie écraserait sa pile, et une courge très large couvrirait ses voisines
	static PLANT = 4.4;
	static SPREAD = 8;

	// La photo d'un produit, en pixels de son canevas, à la taille du format `m` des vignettes, et son cercle d'encre
	static PICTURE = 256;
	static RING = 12;

	// L'attente des photos de l'étalage des produits, en millisecondes, après quoi une pile dont la photo manque prend le
	// plant de son espèce. Un compromis chiffré sur les photos seules : dix vignettes `m` à leur poids moyen, 28 753 octets
	// mesurés sur les 26 271 du serveur des médias le 28/10/2026, demandent 1,4 s à 1,6 Mbit/s, le débit « Slow 4G » de
	// Lighthouse, et la borne y ajoute la latence d'un réseau mobile. Elles partagent pourtant le lien avec le socle des
	// cultures, qui les retient d'autant : une photo plus lente encore laisse sa pile au plant, le repli voulu
	static PICTURE_WAIT = 2000;

	// Le socle encre d'une pile, son rayon et sa hauteur, qui se resserre sous une pile basse (`TownScene.getDrum()`)
	static DRUM = [4.6, .2];

	// Les plaques : la hauteur d'une plaque de deux lignes, l'air entre deux plaques voisines le long du ruban, ce que la
	// plaque d'une ligne grandit sans plan, et la hauteur de son pied au-dessus du socle
	static PLATE = 4;
	static PLATE_GAP = 1.2;
	static PLATE_ACROSS = 1.9;
	static PLATE_FOOT = .2;

	// Le classement : un dépassement glisse sur deux fois PASS secondes, la pile qui descend passant DIP mètres derrière
	// l'autre ; les rangs de l'exercice se relèvent tous les SAMPLE secondes
	static PASS = 1.2;
	static SAMPLE = .05;
	static DIP = 3;

	static getKey(set, key) {
		return TownStall.KEY + set +':'+ key;
	}

	// Le jeu et la clé de la pile dont `place` est la clé de fiche : son rang, ou `TownSales.OTHERS`, ou null
	static getPile(place) {

		if(typeof place !== 'string' || place.startsWith(TownStall.KEY) === false) {
			return null;
		}

		const [set, key] = place.slice(TownStall.KEY.length).split(':');

		return [set, (key === TownSales.OTHERS) ? key : Number(key)];

	}

	// Le choix du jeu ne se pose que si les deux jeux ont des piles : sinon, il n'y a rien à choisir
	static hasChoices(sales) {
		return TownSales.SETS.every(set => sales.getPiles(set).length > 0);
	}

	// Les bouts du socle d'ouest en est, dans le repère de l'étalage : la onzième pile l'allonge d'un pas, le choix du jeu
	// de ce que sa pose demande
	static getSpan(sales, pose) {

		const choices = TownStall.hasChoices(sales) ? pose.extra : 0;
		const east = TownStall.END + (TownSales.SETS.some(set => sales.hasOthers(set)) ? TownStall.STEP : 0);

		return (pose === TownStall.ALONG) ? [-TownStall.END - choices, east] : [-TownStall.END, east + choices];

	}

	/**
	 * Le milieu de l'étalage devant le champ de `outline`, en x du plateau : où `TownField.getStallMiddle()` le met, sans
	 * que son bout est vienne à moins de `APART` du socle de la trésorerie, posé sur la même ligne.
	 */
	static getMiddle(outline, sales) {

		const [, east] = TownStall.getSpan(sales, TownStall.ALONG);

		return Math.min(TownField.getStallMiddle(outline), TownTreasuryCurve.WEST - TownTreasuryCurve.MARGIN - TownStall.APART - east);

	}

	/**
	 * Les plans rangés en bandes (`TownField.getBands()`) et le milieu de l'étalage devant eux, null sans ilot. L'étalage se
	 * pose au pied du champ, comme dans la maquette, sur la ligne de la trésorerie, qui suit le bord sud du champ
	 * (`TownTreasuryCurve.getLine()`) : la bande sud n'a pas à s'écarter de lui.
	 */
	static getField(plans, sales) {

		const banded = TownField.getBands(plans);
		const outline = TownField.getOutline(banded);

		return { plans: banded, middle: (outline === null) ? null : TownStall.getMiddle(outline, sales) };

	}

	// L'emprise en x du plateau de l'étalage posé devant le champ, que la ligne du ruban lit (`TownTreasuryCurve.getLine()`)
	static getBand(sales, middle) {
		return TownStall.getSpan(sales, TownStall.ALONG).map(x => middle + x);
	}

	// Sans plan, le x du plateau de la ligne des piles, sous la ligne du ruban `line` : à `reach` du bord ouest du plateau, plus
	// l'écart qui sépare le socle de la trésorerie de son bord sud
	static getAcross(line) {

		const [west, , , south] = TownScene.PLATEAU;

		return west - (line + TownTreasuryCurve.BASE[0] - south) - TownStall.ACROSS.reach;

	}

	// Le x d'une case, dans le repère de l'étalage : les dix cases classées se centrent sur son milieu
	static getSlot(slot) {
		return (slot - (TownStall.SLOTS - 1) / 2) * TownStall.STEP;
	}

	// La place d'une cagette dans le repère de l'étalage, `[x, y, z]`, pour la pile dont `x` est la case
	static getCrate(x, index, others) {

		const perLayer = others ? 2 * TownStall.ROWS.length : 2;
		const layer = Math.floor(index / perLayer);
		const depth = others ? TownStall.ROWS[Math.floor(index / 2) % TownStall.ROWS.length] : (layer % 2) * TownStall.STAGGER;

		return [x + ((index % 2) ? TownStall.HALF : -TownStall.HALF), layer * TownStall.LAYER, depth];

	}

	/**
	 * Les lignes d'une plaque : le nom au-dessus du montant, un nom de plus de `cut` signes coupé à l'espace la plus proche de
	 * son milieu ; sur une ligne quand la pose le demande.
	 */
	static getLines(name, amount, { cut, oneLine }) {

		if(oneLine) {
			return [name +' '+ amount];
		}

		const spaces = [...name.matchAll(/ /g)].map(match => match.index);

		if(name.length <= cut || spaces.length === 0) {
			return [name, amount];
		}

		const middle = spaces.reduce((best, index) => (Math.abs(index - name.length / 2) < Math.abs(best - name.length / 2)) ? index : best);

		return [name.slice(0, middle), name.slice(middle + 1), amount];

	}

	// La largeur et la hauteur du plant d'un modèle sur sa pile : ses proportions, sous PLANT de haut et SPREAD de large.
	// Le socle rend une géométrie d'un mètre d'emprise et d'un mètre de haut, que l'instance met à la taille
	static getPlantSize({ d, h }) {

		const scale = Math.min(TownStall.PLANT / h, TownStall.SPREAD / d);

		return [d * scale, h * scale];

	}

	// Le contenu d'une cagette, à la couleur de son espèce : un pavé dans la caisse, que ses claires-voies laissent voir
	static getFill(THREE, { min, max }) {

		const [width, height, depth] = [max.x - min.x, max.y - min.y, max.z - min.z];

		return new THREE.BoxGeometry(width * .8, height * .5, depth * .8).translate((min.x + max.x) / 2, min.y + height * .45, (min.z + max.z) / 2);

	}

	/**
	 * La seconde somme des rangs `sums` à l'instant `time`. Avant l'ouverture, le rang est celui de l'ouverture ; au-delà du
	 * dernier relevé, celui du dernier.
	 */
	static getSum(sums, time) {

		// `getSums()` cumule par pas de SAMPLE : à rang constant, la somme vaut le rang fois (t² + SAMPLE × t) / 2, et son
		// prolongement avant zéro garde ce terme du premier degré, sans quoi une pile qui ne bouge pas glisse au départ
		if(time <= 0) {
			return time * (time + TownStall.SAMPLE) / 2 * sums[1] / (TownStall.SAMPLE * TownStall.SAMPLE);
		}

		const at = Math.min(time / TownStall.SAMPLE, sums.length - 2.0001);
		const before = Math.floor(at);

		return sums[before] + (sums[before + 1] - sums[before]) * (at - before);

	}

	/**
	 * La case où se montre une pile à l'instant `time` : son rang moyenné deux fois de suite sur PASS secondes, qui part et
	 * arrive en douceur. Elle ne dépend que du temps, et se rejoue à l'identique quand on déplace le curseur.
	 */
	static getPlace(sums, time) {

		const pass = TownStall.PASS;

		return (TownStall.getSum(sums, time) - 2 * TownStall.getSum(sums, time - pass) + TownStall.getSum(sums, time - 2 * pass)) / (pass * pass);

	}

	/**
	 * `line` est la ligne des piles en z du plateau, `middle` leur milieu en x devant le champ, ou null sans plan. `read` rend
	 * ce que dit la plaque d'une pile à un instant (`TownScene.readSale()`), `texts` les textes de l'étalage. `end` est le
	 * dernier instant de la lecture, `monthLength` la durée d'un mois.
	 */
	constructor(THREE, build, material, sales, { line, middle, monthLength, end, texts, read }) {

		this.THREE = THREE;
		this.sales = sales;
		this.set = sales.getOpeningSet();
		this.end = end;
		this.texts = texts;
		this.read = read;
		this.pose = (middle === null) ? TownStall.ACROSS : TownStall.ALONG;

		this.root = new THREE.Group();

		// Ce qu'un clic peut viser, null sans étalage
		this.slab = null;

		this.sets = Object.fromEntries(TownSales.SETS.map(set => [set, { group: new THREE.Group(), piles: [], others: null, sums: [] }]));
		this.material = null;

		// Le choix du jeu (`TownChooser`) dans une liste, qui se lit avec les plaques ; vide quand il n'y a rien à choisir.
		// Le jeu que le survol vise sur lui, null quand il n'en vise aucun
		this.choices = [];
		this.hovered = null;

		// Ce qui pose une cagette ou un plant, gardé pour update(), et ce qui lit une plaque à l'écran
		this.matrix = new THREE.Matrix4();
		this.position = new THREE.Vector3();
		this.rotation = new THREE.Quaternion();
		this.scale = new THREE.Vector3();
		this.point = new THREE.Vector3();
		this.axis = new THREE.Vector3();

		if(middle === null) {
			const [, , north, south] = TownScene.PLATEAU;
			this.root.rotation.y = Math.PI / 2;
			this.root.position.set(TownStall.getAcross(line), 0, (north + south) / 2);
		} else {
			this.root.position.set(middle, 0, line);
		}

		this.span = TownStall.getSpan(sales, this.pose);

		if(this.hasPiles() === false) {
			return;
		}

		const [west, east] = this.span;
		const depth = TownScene.PLATEAU[4];

		// De plain-pied avec le plateau, des piles au pied des plaques, le dessus à la hauteur de la terre du bourg, de
		// la couleur des autres socles
		this.slab = new THREE.Mesh(new THREE.BoxGeometry(east - west, depth, this.pose.front + TownStall.BACK), material(TownTreasuryCurve.BASE_COLOR));
		this.slab.position.set((west + east) / 2, TownRoads.HEIGHT - depth / 2, (this.pose.front - TownStall.BACK) / 2);
		this.slab.receiveShadow = true;
		this.slab.userData.place = TownScene.STALL;
		this.root.add(this.slab);

		const parts = build(TownStall.MODEL)?.parts ?? TownQuay.getSpare(THREE);
		const bounds = new THREE.Box3();

		for(const part of parts) {
			part.geometry.computeBoundingBox();
			bounds.union(part.geometry.boundingBox);
		}

		this.fill = TownStall.getFill(THREE, bounds);

		const [radius, height] = TownStall.DRUM;
		this.drum = new THREE.CylinderGeometry(radius - .2, radius, height, 16).translate(0, height / 2, 0);

		this.scale.setScalar(TownStall.SCALE);

		// Une fin de mois par échantillon des plaques, la dernière à la fin de la lecture, où le montant est exact
		const ends = Array.from({ length: Math.ceil(end / monthLength) }, (_, month) => Math.min((month + 1) * monthLength - TownFlows.STOP, end));

		for(const set of TownSales.SETS) {

			const entry = this.sets[set];
			this.root.add(entry.group);

			entry.piles = sales.getPiles(set).map((rank, slot) => this.addPile(THREE, material, parts, ends, set, rank, slot, sales.getName(set, rank), sales.getColor(set, rank)));

			if(sales.hasOthers(set)) {
				entry.others = this.addPile(THREE, material, parts, ends, set, TownSales.OTHERS, TownStall.SLOTS, texts.others[set], null);
			}

			entry.sums = this.getSums(set);

		}

		if(TownStall.hasChoices(sales)) {

			const chooser = new TownChooser(THREE, TownSales.SETS, TownSales.SETS.map(set => texts.sets[set]), this.pose.anchor);
			const x = (this.pose === TownStall.ALONG) ? TownStall.getSlot(this.pose.choice) : east - this.pose.extra + this.pose.choice;

			chooser.sprite.position.set(x, TownStall.PLATE_FOOT, this.pose.plate);
			// Il choisit un jeu, sans fiche (`TownScene.getKey()`)
			chooser.sprite.userData = { place: null, chooser };
			this.root.add(chooser.sprite);

			this.choices = [chooser];

		}

		// Une seule taille pour toutes les plaques : le long du ruban, la plus large des piles des deux jeux tient dans un pas
		// moins PLATE_GAP, et le choix du jeu dans les deux cases qu'il prend ; sans plan, elles se suivent en colonne et seule
		// leur hauteur compte
		const perPixel = (this.pose === TownStall.ALONG) ?
			Math.min(
				TownStall.PLATE / TownPlate.getHeight(2),
				(TownStall.STEP - TownStall.PLATE_GAP) / Math.max(...TownSales.SETS.flatMap(set => this.getPiles(set).map(({ plate }) => plate.canvas.width))),
				...this.choices.map(chooser => (2 * TownStall.STEP - TownStall.PLATE_GAP) / chooser.canvas.width)
			) :
			TownStall.PLATE_ACROSS * TownStall.PLATE / TownPlate.getHeight(2);

		this.getPlates().forEach(plate => plate.setScale(perPixel));

		this.show(this.set);

	}

	/**
	 * Monte la pile `key` d'un jeu dans sa case `slot` : ses cagettes, chacune à sa place une fois pour toutes, la pile
	 * montant en en montrant plus, son socle encre et sa plaque. `color` teint ses cagettes, du bois sans espèce. `ends` sont
	 * les instants où la plaque prend son plus long texte.
	 */
	addPile(THREE, material, parts, ends, set, key, slot, name, color) {

		const others = (key === TownSales.OTHERS);
		const perLayer = others ? 2 * TownStall.ROWS.length : 2;
		const capacity = Math.min(this.sales.getCapacity(set, key), perLayer * Math.max(1, Math.floor(TownStall.HEIGHT / TownStall.LAYER)));
		const x = TownStall.getSlot(slot);

		const group = new THREE.Group();
		group.userData.place = TownStall.getKey(set, key);
		this.sets[set].group.add(group);

		const drum = new THREE.Mesh(this.drum, material(TownPlate.INK));
		drum.position.x = x;
		drum.receiveShadow = true;
		group.add(drum);

		const pieces = (color === null) ? parts : [...parts, { geometry: this.fill, color }];

		const meshes = pieces.map(part => {

			const mesh = new THREE.InstancedMesh(part.geometry, material(part.color), capacity);
			mesh.castShadow = true;
			mesh.receiveShadow = true;
			mesh.frustumCulled = false;
			mesh.count = 0;

			for(let index = 0; index < capacity; index++) {
				mesh.setMatrixAt(index, this.matrix.compose(this.position.set(...TownStall.getCrate(x, index, others)), this.rotation, this.scale));
			}

			group.add(mesh);

			return mesh;

		});

		const plate = new TownPlate(THREE, ends.map(time => TownStall.getLines(name, this.read(set, key, time)[0], this.pose)), this.pose.anchor);
		plate.sprite.userData.place = group.userData.place;
		plate.sprite.position.set(x, TownStall.PLATE_FOOT, this.pose.plate);
		this.sets[set].group.add(plate.sprite);

		return { set, key, name, group, drum, meshes, plate, capacity, perLayer, count: null, plant: null, picture: null };

	}

	hasPiles() {
		return this.sales.hasPiles();
	}

	// Les piles d'un jeu, la onzième au bout
	getPiles(set) {

		const { piles, others } = this.sets[set];

		return (others === null) ? piles : [...piles, others];

	}

	getPlates() {
		return [...TownSales.SETS.flatMap(set => this.getPiles(set).map(({ plate }) => plate)), ...this.choices];
	}

	/**
	 * Le rang de chaque pile classée d'un jeu à l'instant `time`, dans l'ordre de l'étalage, 0 pour celle qui a le plus
	 * vendu : à ventes égales, l'ordre de la charge départage, pour que rien ne tremble.
	 */
	getRanks(set, time) {

		const piles = this.sets[set].piles;
		const sold = piles.map(({ key }) => this.sales.soldAt(set, key, time));
		const ranks = [];

		piles
			.map((pile, index) => index)
			.sort((index1, index2) => (sold[index2] - sold[index1]) || (index1 - index2))
			.forEach((index, rank) => ranks[index] = rank);

		return ranks;

	}

	/**
	 * Les rangs de l'exercice relevés une fois pour toutes, tous les SAMPLE secondes, et sommés deux fois : la moyenne d'une
	 * moyenne se lit ensuite en trois points de la seconde somme, sans palier (`getPlace()`).
	 */
	getSums(set) {

		const count = Math.ceil(this.end / TownStall.SAMPLE) + 1;
		const piles = this.sets[set].piles;
		const sums = piles.map(() => new Float64Array(count + 1));
		const first = piles.map(() => 0);

		for(let sample = 0; sample < count; sample++) {

			const ranks = this.getRanks(set, Math.min(sample * TownStall.SAMPLE, this.end));

			piles.forEach((pile, index) => {
				first[index] += ranks[index] * TownStall.SAMPLE;
				sums[index][sample + 1] = sums[index][sample] + first[index] * TownStall.SAMPLE;
			});

		}

		return sums;

	}

	/**
	 * Montre un jeu et cache l'autre, plaques comprises. Les piles du jeu montré se refont à la prochaine image : seul le jeu
	 * qu'on regarde se tient à jour.
	 */
	show(set) {

		this.set = set;

		for(const [key, { group }] of Object.entries(this.sets)) {
			group.visible = (key === set);
		}

		for(const pile of this.getPiles(set)) {
			pile.count = null;
		}

		this.drawChoices();

	}

	// Le jeu que le survol vise sur le choix du jeu, null quand il n'en vise aucun (`TownScene.hover()`)
	hover(set) {
		this.hovered = set;
		this.drawChoices();
	}

	drawChoices() {

		for(const chooser of this.choices) {
			chooser.draw(this.set, this.hovered);
		}

	}

	/**
	 * Ce qu'un clic peut viser : la dalle, les piles du jeu montré et les plaques montrées. Le rayon touche aussi ce qui est
	 * caché, d'où une liste de ce qui se voit.
	 */
	getTargets() {

		if(this.slab === null) {
			return [];
		}

		const plates = [...this.getPiles(this.set).map(({ plate }) => plate), ...this.choices];

		return [
			this.slab,
			...this.getPiles(this.set).flatMap(({ meshes, plant, picture }) => [
				...meshes,
				...(plant !== null && plant.mesh.visible) ? [plant.mesh] : [],
				...(picture !== null && picture.visible) ? [picture] : []
			]),
			...plates.map(({ sprite }) => sprite).filter(sprite => sprite.visible)
		];

	}

	/**
	 * Les coins des plaques montrées dans le plateau, une liste par plaque, pour `camera` : aucune étiquette ne se pose sur
	 * elles (`TownScene.addObstacles()`).
	 */
	getPlateCorners(camera) {

		if(this.slab === null) {
			return [];
		}

		return TownPlate.getShownCorners([...this.getPiles(this.set).map(({ plate }) => plate), ...this.choices], camera, this.axis, this.point);

	}

	/**
	 * Les coins du choix du jeu dans le plateau, une liste, vide sans choix, pour `camera` : la montgolfière passe au-dessus
	 * de lui (`TownScene.traceFlight()`).
	 */
	getChoiceCorners(camera) {
		return TownPlate.getShownCorners(this.choices, camera, this.axis, this.point);
	}

	// Le plus haut de l'étalage : la plus haute pile pleine, plant ou photo compris
	getHeight() {
		return Math.max(...TownSales.SETS.flatMap(set => this.getPiles(set).map(({ capacity, perLayer }) => Math.ceil(capacity / perLayer) * TownStall.LAYER))) + TownStall.PLANT;
	}

	// Des points du repère de l'étalage, rendus en points du plateau `[x, y, z]`
	toPlateau(points) {

		this.root.updateMatrixWorld(true);

		return points.map(point => this.root.localToWorld(this.point.set(...point)).toArray());

	}

	// Le socle et le dessus de la plus haute pile à ses deux bouts, pour le cadrage : il ne bouge ni à la bascule ni au fil de
	// l'exercice
	getCorners() {

		const [west, east] = this.span;

		// Sans ventes, l'étalage vide garde devant le champ la place que la vue de départ tient (CAM-36). Sans plan, rien ne le
		// pose devant un champ, et le départ ne tient que le bourg
		if(this.slab === null) {
			return (this.pose === TownStall.ALONG) ? this.toPlateau([[west, 0, -TownStall.BACK], [east, 0, -TownStall.BACK], [west, 0, this.pose.front], [east, 0, this.pose.front]]) : [];
		}

		const top = this.getHeight();

		return this.toPlateau([
			[west, 0, -TownStall.BACK], [east, 0, -TownStall.BACK], [west, 0, this.pose.front], [east, 0, this.pose.front],
			[west, top, 0], [east, top, 0]
		]);

	}

	// Le bord arrière de l'étalage, à la hauteur de sa plus haute pile, à ses deux bouts : la fiche posée à gauche s'arrête
	// au-dessus (`TownScene.SHEET_ABOVE`)
	getTop() {

		if(this.slab === null) {
			return [];
		}

		const top = this.getHeight();

		return this.toPlateau(this.span.map(x => [x, top, -TownStall.BACK]));

	}

	/**
	 * Les photos du catalogue des piles de produits qui en ont une (`TownUi::getPictures()`), chargées par pile, jamais en
	 * échec : une photo qui ne vient pas laisse sa pile au plant de son espèce. Elle se charge en `crossOrigin` pour que three
	 * en fasse une texture, que le serveur des médias n'ouvre qu'aux pages du site, par un en-tête (`main/main/conf/rewrite/`).
	 * La promesse se tient quand toutes sont là, ou à `PICTURE_WAIT`. La liste reste ouverte jusqu'à ce que `plant()` la lise :
	 * le socle des cultures, plus lourd, peut arriver après la borne, et une photo reçue entre-temps coiffe sa pile, qui
	 * n'a encore rien montré.
	 */
	loadPictures() {

		const pictures = new Map();

		const loads = this.sets.products.piles
			.filter(pile => this.texts.pictures[pile.key] !== null)
			.map(pile => new Promise(resolve => {

				const image = new Image();
				image.crossOrigin = 'anonymous';
				image.onload = () => {
					pictures.set(pile, image);
					resolve();
				};
				image.onerror = () => resolve();
				image.src = this.texts.pictures[pile.key];

			}));

		const wait = new Promise(resolve => setTimeout(resolve, TownStall.PICTURE_WAIT));

		return Promise.race([Promise.all(loads), wait]).then(() => pictures);

	}

	/**
	 * Coiffe chaque pile du jeu `set`, celle d'un produit de sa photo du catalogue, `pictures` rendant l'image de chaque pile
	 * qui en a une (`loadPictures()`), et chaque autre pile du plant de son espèce quand elle a un modèle. `socle` est ce que
	 * rend `SceneLoader.loadCrop()` à `TownScene.plant()`, `ramp` les marches du toon de la scène. Une ligne du jeu des espèces se
	 * reconnait à son nom qualifié, sinon à son nom ; un produit seulement au nom qualifié de son espèce, son propre nom
	 * n'étant pas celui d'une espèce. Une espèce sans modèle garde ses cagettes, sans forme de remplacement, comme la onzième
	 * pile. Le bourg n'a pas de vent : le plant ne bouge pas.
	 */
	plant(socle, ramp, set, pictures = new Map()) {

		for(const [pile, image] of pictures) {

			pile.picture = this.getPicture(image);
			pile.group.add(pile.picture);

			// La pile se refait à la prochaine image, sa photo sur sa dernière couche
			pile.count = null;

		}

		const entries = new Map();

		for(const pile of this.sets[set].piles) {

			if(pile.picture !== null) {
				continue;
			}

			const fqn = this.sales.getFqn(set, pile.key);
			const entry = (set === 'plants') ? socle.species.get(fqn, pile.name) : ((fqn === null) ? null : socle.species.get(fqn, ''));

			if(entry !== null) {
				entries.set(pile, entry);
			}

		}

		if(entries.size === 0) {
			return;
		}

		const models = socle.crop.models(socle.baked, [...new Set(entries.values())]);

		// Les deux jeux se coiffent l'un après l'autre, sur une seule matière
		if(this.material === null) {
			this.material = socle.crop.material({ gradientMap: ramp, wind: { value: 0 }, sway: 0 });
		}

		for(const [pile, entry] of entries) {

			const model = models.get(entry.slug);

			// Une instance par pile : le pool en réserve davantage, l'appelant dit combien se montrent
			const pool = socle.crop.pool(pile.group, this.material, model, 1);
			pool.mesh.count = 1;

			// Le socle enfonce le pied d'un plant sous sa planche, d'une part de sa hauteur : sur des cagettes, il se relève
			// d'autant et pose son pied sur la dernière couche
			pool.mesh.geometry.computeBoundingBox();

			const size = TownStall.getPlantSize(model);

			pile.plant = { mesh: pool.mesh, size, lift: -pool.mesh.geometry.boundingBox.min.y * size[1] };

			// La pile se refait à la prochaine image, son plant sur sa dernière couche
			pile.count = null;

		}

	}

	/**
	 * La photo d'un produit en médaillon, comme au catalogue : un disque cerclé d'encre, toujours tourné vers la caméra, de
	 * PLANT de haut, son pied posé sur la dernière couche de sa pile.
	 */
	getPicture(image) {

		const THREE = this.THREE;
		const size = TownStall.PICTURE;
		const radius = size / 2;

		const canvas = document.createElement('canvas');
		canvas.width = size;
		canvas.height = size;

		const context = canvas.getContext('2d');

		context.fillStyle = TownPlate.INK;
		context.beginPath();
		context.arc(radius, radius, radius, 0, 2 * Math.PI);
		context.fill();

		context.beginPath();
		context.arc(radius, radius, radius - TownStall.RING, 0, 2 * Math.PI);
		context.clip();
		context.drawImage(image, TownStall.RING, TownStall.RING, size - 2 * TownStall.RING, size - 2 * TownStall.RING);

		const texture = new THREE.CanvasTexture(canvas);
		texture.colorSpace = THREE.SRGBColorSpace;

		// Le disque coupe net le canevas : le bord transparent ne cache pas ce qui est derrière, quel que soit l'ordre de rendu
		const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: texture, alphaTest: .5 }));
		sprite.center.set(.5, 0);
		sprite.scale.setScalar(TownStall.PLANT);

		return sprite;

	}

	/**
	 * Pose le jeu montré à l'instant `time` : chaque pile à sa hauteur et à la case de son rang lissé, chaque plaque à la
	 * case de son rang. Une plaque ne glisse pas avec sa pile, deux plaques en route se couvriraient : elle change de case
	 * d'un coup, au milieu du dépassement, quand les deux piles sont à la même hauteur. À la fin de la lecture, le classement
	 * est arrêté et plus rien ne glisse.
	 */
	update(time) {

		if(this.slab === null) {
			return;
		}

		const { piles, others, sums } = this.sets[this.set];
		const done = (time >= this.end);
		const now = Math.min(time, this.end);
		const ranks = this.getRanks(this.set, now);
		const cases = done ? ranks : this.getRanks(this.set, Math.max(0, now - TownStall.PASS));

		piles.forEach((pile, index) => {

			const place = done ? ranks[index] : TownStall.getPlace(sums[index], Math.min(now, this.end - TownStall.SAMPLE));
			const away = Math.sin(Math.PI * (place - Math.floor(place))) ** 2;

			// Celle qui monte au classement reste sur la ligne, celle qui descend passe derrière : les deux piles ne se traversent
			// pas, et aucune ne s'avance vers les plaques
			pile.group.position.set((place - index) * TownStall.STEP, 0, Math.min(0, Math.sign(place - ranks[index])) * TownStall.DIP * away);

			this.updatePile(pile, time, cases[index]);

		});

		if(others !== null) {
			this.updatePile(others, time, TownStall.SLOTS);
		}

	}

	// Une pile à l'instant `time`, sa plaque dans la case `slot`. Ce qui n'a pas encore vendu LEAST euros n'a pas de plaque
	updatePile(pile, time, slot) {

		const count = Math.min(pile.capacity, this.sales.countAt(pile.set, pile.key, time));

		if(count !== pile.count) {

			pile.count = count;

			// La sphère englobante d'un maillage instancié se refait avec lui
			for(const mesh of pile.meshes) {
				mesh.count = count;
				mesh.boundingSphere = null;
			}

			const drum = TownScene.getDrum(count);

			pile.drum.visible = (count > 0);
			pile.drum.scale.set(drum, 1, drum);

			if(pile.plant !== null) {

				const { mesh, size: [width, height], lift } = pile.plant;
				const x = pile.drum.position.x;

				// Sans cagette, pas de plant : il coifferait une dalle nue
				mesh.visible = (count > 0);
				mesh.setMatrixAt(0, this.matrix.compose(this.position.set(x, Math.ceil(count / pile.perLayer) * TownStall.LAYER + lift, 0), this.rotation, this.scale.set(width, height, width)));
				mesh.instanceMatrix.needsUpdate = true;
				mesh.boundingSphere = null;

			}

			if(pile.picture !== null) {

				// Sans cagette, pas de photo, comme pas de plant
				pile.picture.visible = (count > 0);
				pile.picture.position.set(pile.drum.position.x, Math.ceil(count / pile.perLayer) * TownStall.LAYER, 0);

			}

		}

		const { sprite } = pile.plate;

		sprite.visible = (Math.abs(this.sales.soldAt(pile.set, pile.key, time)) >= TownSales.LEAST);
		sprite.position.x = TownStall.getSlot(slot);

		if(sprite.visible) {
			pile.plate.write(TownStall.getLines(pile.name, this.read(pile.set, pile.key, time)[0], this.pose), TownPlate.COLORS);
		}

	}

	dispose() {

		for(const set of TownSales.SETS) {
			for(const { meshes, plant, picture } of this.getPiles(set)) {

				for(const mesh of meshes) {
					mesh.dispose();
				}

				plant?.mesh.dispose();
				picture?.material.map.dispose();
				picture?.material.dispose();

			}
		}

		this.getPlates().forEach(plate => plate.dispose());

		this.fill?.dispose();
		this.drum?.dispose();
		this.material?.dispose();

	}

}

/**
 * Le cochon tirelire, à lire sur lui sans légende : il grandit et rétrécit avec le solde, depuis son
 * point de pose, et il respire. Son étiquette porte le solde du moment.
 */
class TownPiggyBank {

	// Ce qu'il gagne en hauteur en respirant, en part de sa taille, et son rythme en radians par seconde
	static BREATH = .012;
	static BREATH_PACE = 1.5;

	// Le point de son nom, contre sa croupe, dont spread() lit la profondeur ; le nom se pose au-dessus de sa boite à l'écran,
	// où il ne couvre ni la fente, ni la queue, ni les pièces qui montent (ETI-48). En mètres depuis son pied, à l'échelle 1,
	// sur les axes de la scène comme la croupe de la maquette (`croupeDuCochon`) : update() les ramène sur les siens, tournés
	// de `TownScene.PIG_TURN`
	static NAME = [-2, 12, -11];

	// Le haut de son nom, pour le cadrage : les quatre coins du dessus de sa boite, à sa plus grande taille, que le cadre doit
	// tenir quel que soit le solde, une étiquette plus haut, puisque son nom se pose au-dessus d'elle, et tournés comme lui.
	// `box` est la boite de son modèle, `[min, max]`
	static getNameCorners([min, max]) {

		const [cos, sin] = [Math.cos(TownScene.PIG_TURN), Math.sin(TownScene.PIG_TURN)];
		const top = max[1] * TownScene.PIG_FULL + TownPlaces.LABEL;

		return [[min[0], min[2]], [max[0], min[2]], [min[0], max[2]], [max[0], max[2]]].map(([x, z]) => [(x * cos + z * sin) * TownScene.PIG_FULL, top, (z * cos - x * sin) * TownScene.PIG_FULL]);

	}

	// La queue remue au vent, comme la girouette de la maquette (`saisons.js`) : deux balancements qui s'ajoutent, chacun son
	// ampleur, en radians, et son rythme, en radians par seconde
	static TAIL = [[.7, .6], [.25, 2.1]];

	// Les ondes d'une pièce qui entre, sur la panse, qui sort, sur les flancs, et de l'une ou l'autre, sur la queue :
	// ampleur, amorti et battement, ceux de la maquette (`tirelire.js`). Une onde s'éteint deux secondes après sa pièce
	static BOUNCE = [.05, 5, 16];
	static SHAKE = [.02, 7, 40];
	static WHIP = [.5, 6, 30];

	// Cliqué, il saute et se dandine : la durée du saut, en secondes, sa hauteur, en mètres du modèle, et l'angle du dandinement,
	// en radians. Le saut du POC, de 1,6 m, ne se voyait pas sur un cochon de 14 m
	static JUMP = .9;
	static JUMP_HEIGHT = 4;
	static WADDLE = .12;

	/**
	 * `box` est la boite de son modèle, `[min, max]`, et `moving` dit s'il saute quand on le clique et s'il réagit aux
	 * pièces (faux sous `prefers-reduced-motion`).
	 */
	constructor(THREE, addons, model, [min, max], material, label, moving) {

		this.root = new THREE.Group();
		this.anchors = model.anchors;
		this.moving = moving;

		// Le corps saute seul, dans la racine : la racine garde la taille du solde, porte l'étiquette, que spread() lit pour
		// placer les autres, et les pièces visent la fente à sa place de repos, le temps d'un saut
		this.body = new THREE.Group();
		this.root.add(this.body);

		// Un clic arme le saut, la première image qui suit le date (`update()`)
		this.jumpArmed = false;
		this.jumpedAt = -Infinity;

		// La queue tourne autour de son pivot : sa pièce est posée dans un groupe placé sur lui, et décalée d'autant
		const pivot = model.pivots.girouette;

		this.tail = new THREE.Group();
		this.tail.position.set(...pivot);
		this.body.add(this.tail);

		for(const part of model.parts) {

			const mesh = new THREE.Mesh(part.geometry, material(part.color));
			mesh.castShadow = true;
			mesh.receiveShadow = true;

			if(part.name === 'girouette') {
				mesh.position.set(-pivot[0], -pivot[1], -pivot[2]);
				this.tail.add(mesh);
			} else {
				this.body.add(mesh);
			}

		}

		// Son nom puis le solde, comme celui d'un lieu (`write()`)
		this.element = document.createElement('div');
		this.element.className = 'town-scene-label town-scene-place';
		this.element.innerHTML = '<span></span><b></b>';
		this.element.firstChild.textContent = label;
		this.written = null;

		this.corner = new THREE.Vector3();

		// Sa boite, dans son repère puis dans celui de la scène, que update() tient à sa taille du moment. Celle du modèle
		// suit son corps, plus long que large : un carré de sa longueur pousserait son nom loin au-dessus de son dos
		this.box = TownScene.getBox(min[0], max[0], min[2], max[2], max[1]);
		this.bounds = this.box.map(corner => [...corner]);

		this.label = new addons.CSS2DObject(this.element);
		this.root.add(this.label);

		this.scale = null;

		// Quand les pièces entrent et sortent (`TownCoins.passages`)
		this.passages = [[], []];

	}

	// Son volume dans le repère de la scène, à sa taille du moment (`update()`), avec son étiquette
	getBuilding() {
		return { label: this.label, corners: this.bounds };
	}

	// Une ancre du modèle dans le repère de la scène, cochon tourné et mis à sa taille du moment
	anchor(name, target) {
		return this.root.localToWorld(target.set(...this.anchors[name]));
	}

	// La fente court sur son dos dans l'axe X du modèle (`tresorerie.reference.md`) : le cap, dans le repère de la scène,
	// d'une pièce qui y entre sur la tranche, et sa taille du moment en part du cochon plein
	getSlot() {
		return [this.root.rotation.y, this.scale / TownScene.PIG_FULL];
	}

	/**
	 * Le fait sauter, sauf sous `prefers-reduced-motion` ou s'il est en l'air.
	 */
	jump() {
		if(this.moving) {
			this.jumpArmed = true;
		}
	}

	/**
	 * Écrit sous son nom le solde `amount`, déjà mis en forme, rouge quand il est `negative`, comme la maquette (`chiffre()`, `main.js`). Chaque
	 * image l'appelle (`update()`) : il ne touche la page que quand le texte change.
	 */
	write(amount, negative) {

		if(amount === this.written) {
			return;
		}

		this.written = amount;
		this.element.lastChild.textContent = amount;
		this.element.classList.toggle('town-scene-negative', negative);

	}

	/**
	 * `seconds` est l'horloge de la page, qui le fait respirer à l'arrêt et remuer sa queue, `time` est l'instant de
	 * l'exercice, qui date ses pièces, et `amount` le solde à cet instant, écrit sous son nom (`write()`).
	 */
	update(level, seconds, time, amount, negative) {

		this.write(amount, negative);

		// La racine carrée du solde, plus franche que celle du volume : à la moitié du plein le cochon garde sept dixièmes de
		// sa taille. Un saut de la barre des mois pose la taille d'un coup, le défilement la fait glisser
		const [low, high] = TownScene.PIG_BOUNDS;
		const target = Math.min(high, Math.max(low, TownScene.PIG_FULL * Math.sqrt(level)));

		this.scale = (this.scale === null || Math.abs(target - this.scale) > .06) ? target : this.scale + (target - this.scale) * .12;

		// Ce que la respiration et le rebond lui donnent en hauteur, il le rend en largeur ; la secousse d'une pièce
		// sortie l'élargit seule
		const [entry, exit] = this.passages.map(instants => time - (instants[TownCoins.upTo(instants, time) - 1] ?? -Infinity));
		const wave = ([part, damping, beat], age) => (this.moving && age < 2) ? part * Math.exp(-damping * age) * Math.sin(beat * age) : 0;
		const breath = TownPiggyBank.BREATH * Math.sin(seconds * TownPiggyBank.BREATH_PACE) - wave(TownPiggyBank.BOUNCE, entry);
		const wide = wave(TownPiggyBank.SHAKE, exit) - breath / 2;

		this.root.scale.set(this.scale * (1 + wide), this.scale * (1 + breath), this.scale * (1 + wide));
		this.root.updateMatrixWorld();

		// Sous `prefers-reduced-motion`, elle reste où le vent la tient à l'instant 0 ; le fouet s'y ajoute, sur un autre axe
		const wind = this.moving ? seconds : 0;

		this.tail.rotation.y = TownPiggyBank.TAIL.reduce((angle, [amplitude, pace]) => angle + amplitude * Math.sin(wind * pace), 0);
		this.tail.rotation.z = wave(TownPiggyBank.WHIP, Math.min(entry, exit));

		if(this.jumpArmed && seconds - this.jumpedAt > TownPiggyBank.JUMP) {
			this.jumpedAt = seconds;
		}

		this.jumpArmed = false;

		// Deux rebonds qui s'amortissent, en se dandinant de moins en moins
		const age = seconds - this.jumpedAt;
		const share = Math.min(1, age / TownPiggyBank.JUMP);

		this.body.position.y = (age < TownPiggyBank.JUMP) ? TownPiggyBank.JUMP_HEIGHT * Math.abs(Math.sin(Math.PI * 2 * share)) * (1 - share) : 0;
		this.body.rotation.z = (age < TownPiggyBank.JUMP) ? TownPiggyBank.WADDLE * Math.sin(age * 22) * (1 - share) : 0;

		// Sa boite suit sa taille, pas sa respiration : son nom se pose au-dessus d'elle, et les autres l'évitent. Un haut qui
		// bat ferait changer de place, caméra immobile, celle qui hésite entre deux. Le temps d'un saut, son haut monte d'un
		// coup de toute la hauteur du saut : le nom passe une fois au-dessus du point le plus haut du corps et redescend une
		// fois, au lieu de rebondir avec lui, et ne couvre jamais son dos, qu'il rattraperait avec un temps de retard
		const rise = (age < TownPiggyBank.JUMP) ? TownPiggyBank.JUMP_HEIGHT : 0;

		this.box.forEach(([x, y, z], index) => this.root.localToWorld(this.corner.set(x / (1 + wide), ((y === 0) ? 0 : y + rise) / (1 + breath), z / (1 + wide))).toArray(this.bounds[index]));

		// Son nom suit sa taille, pas sa respiration : spread() place les autres d'après lui, et un point qui bat ferait
		// changer de côté, caméra immobile, celle qui hésite entre deux places
		const [x, y, z] = TownPiggyBank.NAME;
		const [cos, sin] = [Math.cos(this.root.rotation.y), Math.sin(this.root.rotation.y)];

		this.label.position.set((x * cos - z * sin) / (1 + wide), y / (1 + breath), (x * sin + z * cos) / (1 + wide));

	}

}

/**
 * Les pièces : celles qui roulent entre un lieu et le cochon, et la pile de chaque lieu, d'où part ce qu'il verse et où
 * arrive ce qu'il reçoit. Toutes partagent trois maillages instanciés, un par couleur du modèle.
 */
class TownCoins {

	// Son passage par le cochon (`SORTIE`, `ENTREE` et `TOMBE` de la maquette), en secondes : du bouchon, elle tombe à
	// plat pendant la part FALL de EXIT, puis sort entre les pattes en BOUNCES rebonds ; vers la fente, sa cloche monte
	// de BELL mètres. TRAIL est sa trainée quand elle roule, `[mètres derrière elle, taille]` (`TRAINEE`)
	static EXIT = 1.3;
	static ENTRY = 1.1;
	static FALL = .2;
	static BOUNCES = 3;
	static BELL = 8.5;
	static TRAIL = [[1.5, .72], [3.1, .5], [4.8, .3]];

	// Le rayon d'une pièce à sa taille
	static RADIUS = .6;

	// La pièce qui roule sur la tête d'un ruban, grossie de HEAD, son rayon et la hauteur de son centre au-dessus du ruban
	static HEAD = 2.4;

	// L'éclat de l'or, celui de la maquette (`modeles.js`) : une pièce luit un peu d'elle-même, à l'ombre comme au soleil
	static GLOW = { emissive: '#7a4a00', emissiveIntensity: .35 };
	static HEAD_RADIUS = TownCoins.RADIUS * TownCoins.HEAD;
	static HEAD_ABOVE = .1 + TownCoins.HEAD_RADIUS;

	// Ceux de la maquette (`piles.js`) : le saut entre une pile et son sentier, en secondes, et où il touche le sol, en
	// mètres de la pile ; le socle, son rayon en bas et en haut autour des colonnes, et son épaisseur ; le tassement de
	// la colonne où tombe une pièce, son ampleur, sa durée en secondes, son battement et son amorti
	static HOP = .5;
	static HOP_REACH = 3.2;

	static DRUM = [1.15, .95, .32];
	static SQUASH = [.16, 1.2, 20, 6.5];

	// Le saut d'une pièce d'une pile cliquée, celui de la maquette (`scenettes.js`, J) : elle part de LEAP_LIFT mètres
	// au-dessus du point touché, monte en cloche d'un quart de LEAP_HEIGHT, fait LEAP_TURNS tours sur elle-même et
	// retombe, en LEAP secondes
	static LEAP = 1;
	static LEAP_LIFT = .3;
	static LEAP_HEIGHT = 13;
	static LEAP_TURNS = 2;

	// La pièce d'un acheteur qui paie (`TownPeople.getPayments()`) : lancée de ses mains, elle monte en cloche de
	// TOSS_HEIGHT mètres, fait TOSS_TURNS tours et tombe sur le dessus de la pile des clients, en TOSS secondes. Elle ne
	// compte pas dans la pile, qui suit les ventes du lieu : elle s'y fond en tombant
	static TOSS = 1;
	static TOSS_HEIGHT = 2.5;
	static TOSS_TURNS = 1;

	// L'éclat où elle retombe, celui de la maquette (`effets.js`) : des points, pas des triangles, une étoile à quatre branches
	// sur un halo, à une taille en mètres. BURST_SPARKS étincelles tirées une fois dans un volume de BURST_SIZE mètres posé au
	// point touché, qui partent dans la part BURST_SPREAD de l'éclat et montent de BURST_RISE mètres en ralentissant. Il
	// part à BURST_AT secondes du saut et dure BURST secondes
	static BURST_SPARKS = 24;
	static BURST_SIZE = [1.2, .6, 1.2];
	static BURST_SPREAD = .24;
	static BURST_RISE = 1.2;
	static BURST_AT = .85;
	static BURST = .9;

	// La route d'une pièce, celle de la maquette (`piles.js`) : sur la terre à EARTH_MARGIN mètres de son bord, depuis
	// PIG_START mètres au-delà du cochon plein grandi de PIG_GROWN, `[part, mètres]`. Elle se tient d'une personne de
	// son rayon, PERSON fois sa taille (`controles.js`), plus le sien
	static EARTH_MARGIN = .3;
	static PIG_GROWN = [.1, 2];
	static PIG_START = 1.5;
	static PERSON = .45;
	static TILE = 4;

	// Les chemins d'une pièce ne contournent pas un véhicule qui passe, qu'ils croisent à toute heure : elle saute par-dessus,
	// en partant à `OVER` mètres de sa boite (FLX-20 ne laisse traverser que les gens). Elle ne quitte pas sa route, ce qui
	// ferait un glissement de côté. `OVER_CLEAR` est ce qu'elle laisse au-dessus du haut de sa boite, en mètres, à un camion
	// qui se cabre et se soulève en freinant (`TownVehicles.getBody()`), un bout de sa caisse montant d'un demi-mètre
	static OVER = 4;
	static OVER_CLEAR = .6;

	/**
	 * De combien de mètres s'élève au-dessus du sol une pièce de rayon `radius` posée en `x`, `z`, pour passer au-dessus des
	 * véhicules `solids` (`TownVehicles.getSolids()`). Elle ne dépend que de l'instant : la barre de lecture peut y sauter.
	 */
	static getOver(solids, x, z, radius) {

		let over = 0;

		for(const { x: solidX, z: solidZ, cos, sin, west, east, north, south, top } of solids) {

			const dx = x - solidX;
			const dz = z - solidZ;
			const alongX = dx * cos - dz * sin;
			const alongZ = dx * sin + dz * cos;
			const gap = Math.hypot(Math.max(west - alongX, 0, alongX - east), Math.max(north - alongZ, 0, alongZ - south)) - radius;

			if(gap < TownCoins.OVER) {
				const k = Math.min(1, 1 - gap / TownCoins.OVER);
				over = Math.max(over, (top + TownCoins.OVER_CLEAR) * k * k * (3 - 2 * k));
			}

		}

		return over;

	}

	/**
	 * Ce que contournent les pièces, `[x, z, rayon]` en mètres du plateau : le poste de chaque personne de `people`
	 * (`TownPeople.plan()`) et, pour qui marche, son trajet pris tous les demi-rayons.
	 */
	static getReserves(people) {

		const reach = TownCoins.PERSON * TownPeople.SCALE + TownCoins.RADIUS * TownScene.COIN_ROAD;

		// Une personne passe aussi par les chemins que portent ses traites, comme la présidente vers son banc
		return Object.values(people).flatMap(({ at, path, trips }) => [
			[...at, reach],
			...[...new Set([path, ...trips.map(trip => trip.path)])].filter(walked => walked !== null).flatMap(walked => {
				const steps = Math.ceil(walked.length * 2 / reach);
				return Array.from({ length: steps }, (_, step) => [...walked.at(walked.length * (step + 1) / steps).slice(0, 2), reach]);
			})
		]);

	}

	/**
	 * Ce que contournent toutes les pièces, même celles qui passent parmi les gens, de la même forme que `getReserves()` :
	 * la caisse du camion de `vehicles` (`TownVehicles.plan()`), arrêtée sur la place une part de chaque mois de sortie,
	 * et, quand le tracteur rapporte une palette, la place derrière lui où le magasinier la prend (`TownVehicles.getDrop()`),
	 * puis le tracteur et sa remorque arrêtés au quai, où il la pose, et la camionnette à sa place, quand le plan en a une.
	 */
	static getStops(vehicles) {

		const truck = vehicles[TownVehicles.UNLOAD];
		const van = vehicles[TownVehicles.VAN];
		const parked = [];

		// Sans étalage, il n'y a pas de camionnette (`TownVehicles.plan()`)
		if(van !== undefined) {
			const [length, width] = TownVehicles.VAN_BOX.map(half => half * TownVehicles.SCALES[van.models[0]]);
			const [x, z, yaw] = TownVehicles.placeAt(van, 0)[0];
			parked.push(...TownCoins.getDiscs(x, z, yaw, -length, length, width));
		}

		if(truck.trips.length === 0) {
			return parked;
		}

		// La caisse du camion. Derrière elle, la palette au bout du hayon et la place où le magasinier la prend, plus
		// étroites que la caisse, prolongent la file jusqu'au bord le plus éloigné
		const [length, width] = TownVehicles.UNLOAD_BOX.map(half => half * TownVehicles.SCALES[truck.models[0]]);
		const [anchor, depth] = TownVehicles.UNLOAD_PALLET;
		// Un plan sans parcelle tracée n'a pas de tracteur (`TownVehicles.plan()`)
		const tractor = vehicles[TownVehicles.TRACTOR];
		const cargo = (tractor === undefined) ? [] : tractor.cargo.filter(({ pieces }) => pieces > 0);
		const [x, z, yaw] = TownVehicles.getStop(truck);
		const [dropX, dropZ] = TownVehicles.getDrop(truck, anchor);
		const drop = Math.cos(yaw) * (dropX - x) - Math.sin(yaw) * (dropZ - z);
		const rear = (cargo.length > 0) ? Math.min(-length, drop - depth * TownVehicles.PALLET_SCALE) : -length;

		// Le tracteur et sa remorque arrêtés au quai, où chaque sortie qui rapporte une palette s'arrête au même bout de
		// `TownVehicles.HAUL`. La palette dans les mains du magasinier bouge à chaque pas et ne tient dans aucune boite
		// fixe : c'est le contrôle de la palette portée, dans `Piles`, qui la juge
		const quay = (cargo.length === 0) ? [] : TownVehicles.placeAt(tractor, cargo[0].load).map(([quayX, quayZ, quayYaw], index) => {
			const model = tractor.models[index];
			const [back, front, side] = TownVehicles.HAUL_BOXES[model].map(value => value * TownVehicles.SCALES[model]);
			return TownCoins.getDiscs(quayX, quayZ, quayYaw, back, front, side);
		});

		return [TownCoins.getDiscs(x, z, yaw, rear, length, width), ...quay, parked].flat();

	}

	/**
	 * Une boite posée en `x`, `z`, de cap `yaw`, de `back` à `front` mètres le long de son axe et de `side` de part et
	 * d'autre, en disques posés sur son axe tous les quarts de mètre, chacun de sa demi-largeur et de la pièce : entre
	 * deux disques, le bord recule de moins de 2 cm.
	 */
	static getDiscs(x, z, yaw, back, front, side) {

		const steps = Math.ceil((front - back) * 4);

		return Array.from({ length: steps + 1 }, (_, step) => {
			const along = back + (front - back) * step / steps;
			return [x + Math.cos(yaw) * along, z - Math.sin(yaw) * along, side + TownCoins.RADIUS * TownScene.COIN_ROAD];
		});

	}

	// Une pièce de tête de ruban, dans `parent`, de la forme de celles qui roulent dans le bourg
	static putHead(THREE, parent, material, model) {

		const coin = new THREE.Group();
		coin.scale.setScalar(TownCoins.HEAD);
		model.parts.forEach(part => coin.add(Object.assign(new THREE.Mesh(part.geometry, material(part.color, null, TownCoins.GLOW)), { castShadow: true })));
		parent.add(coin);

		return coin;

	}

	// Combien d'instants de la liste triée `instants` ne dépassent pas `time`
	static upTo(instants, time) {

		const index = instants.findIndex(instant => instant > time);

		return (index < 0) ? instants.length : index;

	}

	// Le rayon des colonnes qu'occupent `count` pièces : la colonne du centre, puis la couronne de six, puis celle de
	// douze
	static getReach(count) {

		const columns = Math.ceil(count / TownScene.PILE_HEIGHT);

		return TownScene.PILE_STEP * ((columns > 1) + (columns > 7));

	}

	/**
	 * La boite du tas de pièces de `place` à sa plus haute, socle compris, ou null pour un lieu sans tas : elle ne suit pas
	 * le nombre de pièces, pour que ce qui l'évite ne bouge pas à chaque pièce qui arrive (`TownScene.spread()`).
	 */
	getPileCorners(place) {

		const pile = this.piles.find(pile => pile.place === place);

		if(pile === undefined) {
			return null;
		}

		const [x, z] = pile.at;
		const radius = pile.reach + TownCoins.DRUM[0];

		return TownScene.getBox(x - radius, x + radius, z - radius, z + radius, TownCoins.DRUM[2] + Math.min(pile.max, TownScene.PILE_HEIGHT) * TownScene.COIN_THICKNESS);

	}

	/**
	 * `ground` est ce que lit la route d'une pièce : `earth`, la terre du bourg, `pig`, la boite du modèle du cochon,
	 * `reserves`, ce qu'elle contourne (`getReserves()`), et `stops`, ce que contourne même la pièce qui passe parmi les
	 * gens (`getStops()`). Il porte aussi `payments`, les pièces que les acheteurs lancent sur la pile des clients
	 * (`TownPeople.getPayments()`).
	 */
	constructor(THREE, model, material, treasury, flows, places, ground, vehicles) {

		this.played = TownPlayed.ALIGNED;

		this.THREE = THREE;
		this.treasury = treasury;
		this.ground = ground;
		this.vehicles = vehicles;

		this.matrix = new THREE.Matrix4();
		this.position = new THREE.Vector3();
		this.rotation = new THREE.Quaternion();
		this.euler = new THREE.Euler();
		this.size = new THREE.Vector3();
		this.slot = new THREE.Vector3();
		this.plug = new THREE.Vector3();

		this.columns = [[0, 0]];

		for(let i = 0; i < 6; i++) {
			this.columns.push([Math.cos(i * Math.PI / 3) * TownScene.PILE_STEP, Math.sin(i * Math.PI / 3) * TownScene.PILE_STEP]);
		}

		for(let i = 0; i < 12; i++) {
			const angle = i * Math.PI / 6;
			const radius = (i % 2) ? TownScene.PILE_STEP * Math.sqrt(3) : TownScene.PILE_STEP * 2;
			this.columns.push([Math.cos(angle) * radius, Math.sin(angle) * radius]);
		}

		this.trips = this.plan(flows, places);
		this.heads = [];
		this.piles = places.keys().map(place => this.count(place, places.get(place).pile));

		// Sans pile des clients, personne ne paie
		const market = this.piles.find(({ place }) => place === TownPlaces.CUSTOMERS);
		this.tosses = (market === undefined) ? [] : ground.payments.map(({ start, from }) => ({ start, from, pile: market }));

		// Les instants où une pièce entre par la fente, puis ceux où une autre sort par le bouchon : le cochon y réagit
		this.passages = [true, false].map(entering => this.trips.filter(trip => trip.entering === entering).map(({ start, route }) => start + route.duration * entering).sort((time1, time2) => time1 - time2));

		// Chaque pile à sa plus haute et tous les départs avec leur trainée : un exercice d'un seul mois met presque
		// toutes ses pièces en route à la fois. La dernière place est celle de la pièce qui saute d'une pile cliquée
		this.capacity = this.piles.reduce((sum, { max }) => sum + max, this.trips.length * (1 + TownCoins.TRAIL.length) + this.tosses.length + 1);
		this.leaping = { from: null, armed: null, at: -Infinity };

		this.root = new THREE.Group();
		this.meshes = model.parts.map(part => {

			const mesh = new THREE.InstancedMesh(part.geometry, material(part.color, null, TownCoins.GLOW), this.capacity);
			mesh.castShadow = true;
			mesh.receiveShadow = true;
			mesh.frustumCulled = false;
			mesh.count = 0;

			this.root.add(mesh);

			return mesh;

		});

		this.burst = this.createBurst(THREE);
		this.root.add(this.burst);

		// Le socle d'une pile, à la largeur de sa plus haute, et le volume de ses pièces, réglé à chaque image sur leur
		// hauteur : une matière qui ne se dessine pas, que le rayon touche quand même. L'un et l'autre ouvrent la fiche
		// du lieu
		const [bottom, top, thickness] = TownCoins.DRUM;

		this.hidden = new THREE.MeshBasicMaterial({ visible: false });
		this.volume = new THREE.CylinderGeometry(1, 1, 1, 12).translate(0, .5, 0);

		for(const pile of this.piles) {

			pile.reach = TownCoins.getReach(pile.max);
			pile.drum = new THREE.Mesh(new THREE.CylinderGeometry(pile.reach + top, pile.reach + bottom, thickness, 12).translate(0, thickness / 2, 0), material(TownPlate.INK));
			pile.drum.receiveShadow = true;
			pile.coins = new THREE.Mesh(this.volume, this.hidden);

			// Un clic sur l'un ou l'autre fait sauter une pièce du point touché, quand la scène les compte parmi ses gestes
			for(const mesh of [pile.drum, pile.coins]) {
				mesh.position.set(pile.at[0], 0, pile.at[1]);
				mesh.userData.place = pile.place;
				mesh.userData.gesture = point => this.leap(point);
				this.root.add(mesh);
			}

		}

	}

	/**
	 * Ce que lit la route d'une pièce qui contourne `reserves`, `[x, z, rayon]` : `isClear(x, z)` dit si elle passe là
	 * hors de ces réserves, `isFree(x, z)` si elle y passe aussi sur la terre, `getStart(pile)` d'où elle part vers la
	 * pile `pile`, au bord du cochon qui la regarde, et `mask` garde les cases déjà jugées pour les routes de tous les
	 * lieux.
	 */
	getWay(reserves) {

		const [[minX, , minZ], [maxX, , maxZ]] = this.ground.pig;
		const [part, meters] = TownCoins.PIG_GROWN;
		const grow = half => half * TownScene.PIG_FULL * (1 + part) + meters;
		const [halfX, halfZ] = [grow((maxX - minX) / 2), grow((maxZ - minZ) / 2)];
		const [cos, sin] = [Math.cos(TownScene.PIG_TURN), Math.sin(TownScene.PIG_TURN)];
		const [middleX, middleZ] = [(minX + maxX) / 2 * TownScene.PIG_FULL, (minZ + maxZ) / 2 * TownScene.PIG_FULL];
		const [centerX, centerZ] = [middleX * cos + middleZ * sin, middleZ * cos - middleX * sin];

		// Du plateau au repère du cochon, le long de son groin puis de son flanc, et retour
		const toPig = (x, z) => [(x - centerX) * cos - (z - centerZ) * sin, (x - centerX) * sin + (z - centerZ) * cos];
		const fromPig = (along, across) => [centerX + along * cos + across * sin, centerZ + across * cos - along * sin];

		// Une pièce de terre ne se mesure que si le point est dans sa boite, et une bande se range droite par droite. Un
		// polygone, la place comme une aire, n'a pas de demi-largeur : sa boite est celle de ses sommets
		const pieces = this.ground.earth.flatMap(piece => (piece.shape === 'band') ? piece.points.slice(1).map((to, index) => ({ ...piece, points: [piece.points[index], to] })) : [piece]).map(piece => {
			const [xs, zs] = [0, 1].map(axis => piece.points.map(point => point[axis]));
			const half = (piece.shape === 'area') ? 0 : piece.half;
			return [piece, Math.min(...xs) - half, Math.max(...xs) + half, Math.min(...zs) - half, Math.max(...zs) + half];
		});

		// Les réserves rangées par carreau de TILE mètres : les trajets des gens qui marchent en font des dizaines
		const tile = (x, z) => (Math.floor(x / TownCoins.TILE) + 32768) * 65536 + Math.floor(z / TownCoins.TILE) + 32768;
		const tiles = new Map();
		reserves.forEach(reserve => {
			const [x, z, radius] = reserve;
			for(let west = x - radius; west < x + radius + TownCoins.TILE; west += TownCoins.TILE) {
				for(let north = z - radius; north < z + radius + TownCoins.TILE; north += TownCoins.TILE) {
					tiles.set(tile(west, north), [...(tiles.get(tile(west, north)) ?? []), reserve]);
				}
			}
		});

		// Sans le cochon : la route part de son bord tourné vers la pile, et Piles garde qu'elle n'y revient pas
		const isClear = (x, z) => (tiles.get(tile(x, z)) ?? []).every(([reserveX, reserveZ, radius]) => Math.hypot(x - reserveX, z - reserveZ) >= radius);

		const isFree = (x, z) => isClear(x, z) && pieces.some(([piece, west, east, north, south]) => x >= west && x <= east && z >= north && z <= south && TownRoads.getGap(piece, [x, z]) < -TownCoins.EARTH_MARGIN);

		const getStart = pile => {
			const [along, across] = toPig(...pile);
			const reach = 1 / Math.hypot(along / halfX, across / halfZ) + TownCoins.PIG_START / Math.hypot(along, across);
			return fromPig(along * reach, across * reach);
		};

		return { isClear, isFree, getStart, mask: new Map() };

	}

	/**
	 * La route d'une pièce de la pile `pile` au cochon, lue sur `way` (`getWay()`) : tout droit de là où elle touche le
	 * sol en sautant de sa pile jusqu'à la terre, puis le plus court sur la terre. Null quand l'un ou l'autre est
	 * barré.
	 */
	getRoute(pile, { isClear, isFree, getStart, mask }) {

		// Cherché depuis la pile : quand des gens barrent son sentier, la terre de son côté s'épuise vite, celle du
		// cochon couvre la place et les rues
		const start = getStart(pile);
		const cells = TownMotion.getShortest(pile, start, isFree, mask);

		if(cells === null) {
			return null;
		}

		const [endX, endZ] = cells[0];
		const length = Math.hypot(endX - pile[0], endZ - pile[1]);
		const landing = Math.min(1, TownCoins.HOP_REACH / length);
		const steps = Math.ceil(length / TownMotion.SIGHT);

		for(let step = 0; step <= steps; step++) {

			const k = landing + (1 - landing) * step / steps;

			if(isClear(pile[0] + (endX - pile[0]) * k, pile[1] + (endZ - pile[1]) * k) === false) {
				return null;
			}

		}

		// Le départ prend la place de sa case, à moins d'un mètre de lui. Une pile posée sur la terre est sa propre
		// case : répétée, elle ferait diviser zéro par zéro à `TownMotion.round()`
		return [pile, ...cells.slice(0, -1), start].filter(([x, z], index, points) => index === 0 || x !== points[index - 1][0] || z !== points[index - 1][1]);

	}

	// Les départs de l'exercice, lieu par lieu et flux par flux, dans la fenêtre de chacun (`TownFlows.FLOWS`). Sans la
	// sienne, une pièce qui entre part pendant la première partie du mois, une pièce qui sort pendant la seconde, pour
	// que la tirelire se remplisse avant de se vider quand le mois fait les deux. Chacune est arrivée avant la fin de
	// son mois. La première pièce d'un flux dans un mois en est la tête (`head`, son flux et son mois), que sa bulle suit
	plan(flows, places) {

		const trips = [];
		const month = this.treasury.monthLength;
		const way = this.getWay([...this.ground.reserves, ...this.ground.stops]);
		const among = this.getWay(this.ground.stops);

		for(const place of places.keys()) {

			const { door, near, pile } = places.get(place);

			// De la pile par le plus court (`getRoute()`), roulée de là où la pièce touche le sol en sautant. Sans plus
			// court parmi les gens, celui qui ne contourne que le camion arrêté, et la pièce passe parmi eux (FLX-20). Sans
			// lui, de la pile par la porte. Les coudes s'arrondissent : un rayon nul y poserait trois fois le même
			// point, où `at()` diviserait zéro par zéro
			const shortest = this.getRoute(pile, way);
			const points = shortest ?? this.getRoute(pile, among) ?? [pile, door, near];
			const path = TownMotion.getPath(points, 2);
			const roll = (path.length - TownCoins.HOP_REACH) / TownScene.COIN_SPEED;
			const [out, back] = [TownCoins.EXIT, TownCoins.ENTRY].map(pass => ({ path, near: points.at(-1), roll, duration: TownCoins.HOP + roll + pass, among: shortest === null }));

			for(const flow of flows.getFlows(place)) {

				const { entering, span, arrive, coins } = flow;

				const route = entering ? back : out;
				const end = month - route.duration - .2;

				// Un flux réglé sur ses arrivées part plus tôt de la durée de son trajet
				const [first, last] = (span === null) ?
					[entering ? .3 : month * .3, entering ? month * .55 : end] :
					span.map(part => Math.max(.3, part * month - (arrive ? route.duration : 0)));
				const to = Math.min(last, end);
				const from = Math.min(first, to);

				coins.forEach((count, index) => {
					for(let i = 0; i < count; i++) {
						trips.push({ start: index * month + from + (to - from) * (i + .5) / count, entering, place, route, head: (i === 0) ? [flow, index] : null });
					}
				});

			}

		}

		return trips.sort((trip1, trip2) => trip1.start - trip2.start);

	}

	/**
	 * La pile du lieu `place`, posée en `at`, comptée en rejouant ses trajets : une pièce qui en part la baisse à son
	 * départ, une qui y arrive la monte à son arrivée, et chacune y a sa place, `slot`. Elle commence l'exercice à son
	 * creux, `initial`, pour ne jamais se vider, et suit de là le net du lieu. `max` est sa plus haute, au plus ses
	 * colonnes.
	 */
	count(place, at) {

		const moves = this.trips
			.filter(trip => trip.place === place)
			.map(trip => trip.entering ? [trip.start, -1, trip] : [trip.start + trip.route.duration, 1, trip])
			.sort(([time1], [time2]) => time1 - time2);

		const ceiling = this.columns.length * TownScene.PILE_HEIGHT;

		let count = 0;

		const initial = -Math.min(0, ...moves.map(([, step]) => count += step));
		const pile = { place, at, initial, departures: [], arrivals: [], max: Math.max(1, initial) };

		count = initial;

		for(const [time, step, trip] of moves) {

			count += step;
			trip.pile = pile;
			trip.slot = Math.min(ceiling - 1, count - Math.max(0, step));

			if(step < 0) {
				pile.departures.push(time);
			} else {
				pile.arrivals.push(time);
			}

			pile.max = Math.max(pile.max, count);

		}

		pile.max = Math.min(ceiling, pile.max);

		return pile;

	}

	// Les pièces de la pile `pile` à l'instant `time`, comme ses trajets les y mettent
	getCount({ initial, arrivals, departures }, time) {
		return initial + TownCoins.upTo(arrivals, time) - TownCoins.upTo(departures, time);
	}

	// La place de la pièce `slot` sur le socle de la pile `pile`, en mètres du plateau
	getSpot({ at: [x, z] }, slot) {

		const [columnX, columnZ] = this.columns[Math.floor(slot / TownScene.PILE_HEIGHT)];

		return [x + columnX, TownCoins.DRUM[2] + (slot % TownScene.PILE_HEIGHT) * TownScene.COIN_THICKNESS, z + columnZ];

	}

	put(index, x, y, z, pitch, yaw, roll, scale, squash = 1) {

		this.position.set(x, y, z);
		this.rotation.setFromEuler(this.euler.set(pitch, yaw, roll, 'YXZ'));
		this.size.set(scale, scale * squash, scale);
		this.matrix.compose(this.position, this.rotation, this.size);

		for(const mesh of this.meshes) {
			mesh.setMatrixAt(index, this.matrix);
		}

	}

	/**
	 * `isShown(place)` dit si l'étiquette du lieu montre un montant : la maquette pose alors au moins une pièce sur sa
	 * pile (`piles.js` de la maquette). Celles qui roulent passent au-dessus des véhicules (`getOver()`).
	 */
	update(time, pig, isShown) {

		let index = 0;

		const [squash, squashing, beat, damping] = TownCoins.SQUASH;
		const thickness = TownCoins.DRUM[2];

		for(const pile of this.piles) {

			const floor = +isShown(pile.place);
			// Une pièce arrive toujours sur le dessus : c'est la colonne du dessus qui tasse
			const count = Math.min(pile.max, Math.max(this.getCount(pile, time), floor));
			const since = time - (pile.arrivals[TownCoins.upTo(pile.arrivals, time) - 1] ?? -Infinity);
			const column = (since < squashing) ? Math.floor((count - 1) / TownScene.PILE_HEIGHT) : -1;
			const pressed = 1 - squash * Math.exp(-damping * since) * Math.cos(beat * since);
			const drum = TownScene.getDrum(count);

			pile.drum.scale.set(drum, 1, drum);

			for(let slot = 0; slot < count; slot++) {
				const [x, y, z] = this.getSpot(pile, slot);
				const k = (Math.floor(slot / TownScene.PILE_HEIGHT) === column) ? pressed : 1;
				this.put(index++, x, thickness + (y - thickness) * k, z, 0, (slot * 2.4) % Math.PI, 0, 1, k);
			}

			pile.coins.visible = (count > 0);
			pile.coins.scale.set(pile.reach + TownCoins.RADIUS, thickness + Math.min(count, TownScene.PILE_HEIGHT) * TownScene.COIN_THICKNESS, pile.reach + TownCoins.RADIUS);

		}

		// Les sentiers et la place sont de la terre : les pièces qui roulent s'y posent
		const ground = TownRoads.HEIGHT;

		const slot = pig.anchor('fente', this.slot).toArray();
		const [slotTurn, slotShare] = pig.getSlot();
		const plug = pig.anchor('bouchon', this.plug).toArray();
		const size = TownScene.COIN_ROAD;
		const radius = TownCoins.RADIUS * size;
		const fall = TownCoins.FALL * TownCoins.EXIT;
		const [hopping, from] = [TownCoins.HOP, TownCoins.HOP_REACH];
		const trails = [];
		const solids = this.vehicles.getSolids(time);

		// Ce qu'une pièce gagne au-dessus des véhicules hors de la route : de rien sur sa pile, sa fente ou son bouchon, à `k` = 0,
		// jusqu'à la hauteur où elle roule, à `k` = 1, pour rejoindre sa route sans à-coup
		const clearing = (x, z, k) => Math.sqrt(k) * TownCoins.getOver(solids, x, z, radius);

		// Le saut entre une pile et son sentier, de la pièce `spot` de la pile à `k` = 0 jusqu'au sol à `k` = 1
		const hop = ([x, y, z], [footX, footZ, yaw], k) => {
			const [atX, atZ] = [x + (footX - x) * k, z + (footZ - z) * k];
			this.put(index++, atX, y + (ground + radius - y) * k + 3 * Math.sin(Math.PI * k) + clearing(atX, atZ, k), atZ, Math.PI / 2 * k, yaw, 0, 1 + (size - 1) * k);
		};

		// Elle roule sur la tranche au bout `along` de sa route, en mètres, tournée de `turned`, vers le cochon quand
		// `way` est positif. Sa trainée se pose après toutes les pièces : chaque trajet en route garde ainsi son rang
		const rolling = ({ path }, along, turned, way) => {
			const [x, z, yaw] = path.at(along);
			this.put(index++, x, ground + radius + TownCoins.getOver(solids, x, z, radius), z, Math.PI / 2, yaw, turned, size);
			for(const [behind, scale] of TownCoins.TRAIL) {
				const at = along - way * behind;
				if(at >= from && at <= path.length) {
					trails.push([path.at(at), turned, scale]);
				}
			}
		};

		this.heads = [];

		// Une pile dit la valeur du jour au calendrier ; une pièce en route garde son allure, à l'horloge du quai qui l'apporte
		const rolled = this.played.at(TownVehicles.UNLOAD, time);

		for(const { start, entering, pile, slot: rank, route, head } of this.trips) {

			const { path, near, roll, duration } = route;

			if(start > rolled) {
				break;
			}

			const age = rolled - start;

			if(age >= duration) {
				continue;
			}

			if(entering) {

				// Elle saute de sa pile, roule de son lieu jusqu'au pied du cochon, puis saute au-dessus de la fente,
				// où elle entre sur la tranche. Pendant ce saut, elle tourne vers l'axe de la fente par le plus court,
				// une pièce retournée étant la même, et se réduit en proportion du cochon, pour passer aussi dans la
				// fente d'un cochon petit. Son modèle part d'une de ses faces : c'est son milieu qui vise la fente
				if(age < hopping) {
					hop(this.getSpot(pile, rank), path.at(from), age / hopping);
				} else if(age < hopping + roll) {
					rolling(route, from + (path.length - from) * (age - hopping) / roll, -age * 6, 1);
				} else {
					const k = (age - hopping - roll) / (duration - hopping - roll);
					const [atX, atZ] = [near[0] + (slot[0] - near[0]) * k, near[1] + (slot[2] - near[1]) * k];
					const y = ground + radius + (slot[1] - ground - radius) * k + TownCoins.BELL * Math.sin(Math.PI * k) + clearing(atX, atZ, 1 - k);
					const heading = path.at(path.length)[2];
					const turn = Math.atan2(Math.sin(2 * (slotTurn - heading)), Math.cos(2 * (slotTurn - heading))) / 2;
					const [yaw, scale] = [heading + turn * k, size * (1 - (1 - .6 * slotShare) * k)];
					const half = TownScene.COIN_THICKNESS / 2 * scale * k;
					this.put(index++, atX - Math.sin(yaw) * half, y, atZ - Math.cos(yaw) * half, Math.PI / 2, yaw, 0, scale);
				}

			} else {

				// Elle tombe à plat du bouchon, sort entre les pattes en se dressant et en rebondissant, roule jusqu'à
				// son lieu, puis saute sur sa pile. Elle sort en proportion du cochon, pour ne pas tomber d'un bouchon plus
				// petit qu'elle, mais sans le resserrement de la fente, le bouchon n'étant pas étroit, et retrouve la taille
				// de la route en gagnant le bout de sa route
				const rolled = duration - hopping - roll;

				if(age < fall) {
					const k = age / fall;
					this.put(index++, plug[0], ground + (plug[1] - ground) * (1 - k), plug[2], 0, 0, 0, size * slotShare);
				} else if(age < rolled) {
					const k = (age - fall) / (rolled - fall);
					const grown = slotShare + (1 - slotShare) * k;
					const [atX, atZ] = [plug[0] + (near[0] - plug[0]) * k, plug[2] + (near[1] - plug[2]) * k];
					const y = ground + radius * grown * k + .9 * Math.abs(Math.sin(Math.PI * TownCoins.BOUNCES * k)) * (1 - k) + clearing(atX, atZ, k);
					this.put(index++, atX, y, atZ, Math.PI / 2 * k, path.at(path.length)[2], 0, size * grown);
				} else if(age < duration - hopping) {
					rolling(route, path.length - (path.length - from) * (age - rolled) / roll, age * 6, -1);
				} else {
					hop(this.getSpot(pile, rank), path.at(from), (duration - age) / hopping);
				}

			}

			// `put()` vient de poser la pièce en `position`
			if(head !== null) {
				this.heads.push({ flow: head[0], month: head[1], position: this.position.clone(), progress: age / duration });
			}

		}

		for(const [[x, z, yaw], turned, scale] of trails) {
			this.put(index++, x, ground + radius * scale + TownCoins.getOver(solids, x, z, radius * scale), z, Math.PI / 2, yaw, turned, size * scale);
		}

		// La pièce lancée vise la place de la pièce qui monterait la pile à l'instant où elle tombe
		for(const { start, from: [fromX, fromY, fromZ], pile } of this.tosses) {

			if(start > rolled) {
				break;
			}

			const k = (rolled - start) / TownCoins.TOSS;

			if(k >= 1) {
				continue;
			}

			const [x, y, z] = this.getSpot(pile, Math.min(this.getCount(pile, start + TownCoins.TOSS), pile.max - 1));
			this.put(index++, fromX + (x - fromX) * k, fromY + (y - fromY) * k + TownCoins.TOSS_HEIGHT * Math.sin(Math.PI * k), fromZ + (z - fromZ) * k, Math.PI * 2 * TownCoins.TOSS_TURNS * k, 0, 0, 1);

		}

		for(const mesh of this.meshes) {
			mesh.count = index;
			mesh.instanceMatrix.needsUpdate = true;
		}

	}

	// Une pièce saute du point `point` d'une pile cliquée, à l'image qui suit (`updateLeap()`)
	leap(point) {
		this.leaping.armed = point.clone();
	}

	// Les étincelles de l'éclat, tirées par une suite fixe : l'éclat est le même à chaque saut
	createBurst(THREE) {

		const random = seed => {
			const value = Math.sin(seed * 127.1 + 311.7) * 43758.5453;
			return value - Math.floor(value);
		};
		const geometry = new THREE.BufferGeometry();
		const sparks = Array.from({ length: TownCoins.BURST_SPARKS }, (_, index) => index);

		geometry.setAttribute('position', new THREE.Float32BufferAttribute(sparks.flatMap(index => [random(index) - .5, random(index + 100), random(index + 200) - .5]), 3));
		// Par étincelle : son départ dans l'éclat, sa montée et sa taille en mètres, une graine
		geometry.setAttribute('spark', new THREE.Float32BufferAttribute(sparks.flatMap(index => [random(index + 300) * TownCoins.BURST_SPREAD, .6 + random(index + 400) * 1.4, .35 + random(index + 500) * .45, random(index + 600)]), 4));

		const uniforms = { progress: { value: 0 }, rise: { value: TownCoins.BURST_RISE / TownCoins.BURST_SIZE[1] }, halfHeight: { value: 400 } };

		const burst = new THREE.Points(geometry, new THREE.ShaderMaterial({
			transparent: true,
			depthWrite: false,
			uniforms,
			vertexShader: `attribute vec4 spark;
				uniform float progress, rise, halfHeight;
				varying float fade;
				void main() {
					float t = progress * ${1 + TownCoins.BURST_SPREAD} - spark.x, alive = step(0., t) * step(t, 1.);
					vec3 p = position + vec3(sin(spark.w * 40. + t * 5.) * .12, spark.y * rise * (1. - (1. - t) * (1. - t)), cos(spark.w * 31. + t * 4.) * .12);
					fade = alive * sin(3.1416 * min(1., t * 1.15));
					gl_Position = projectionMatrix * modelViewMatrix * vec4(p, 1.);
					gl_PointSize = alive * spark.z * halfHeight * projectionMatrix[1][1] / gl_Position.w * (.6 + .4 * sin(3.1416 * t));
				}`,
			fragmentShader: `varying float fade;
				void main() {
					vec2 c = gl_PointCoord - .5;
					float halo = smoothstep(.5, .05, length(c)), star = smoothstep(.06, 0., abs(c.x) * abs(c.y) * 8.) * smoothstep(.5, .1, length(c));
					gl_FragColor = vec4(mix(vec3(1., .93, .62), vec3(1.), star), fade * max(halo * .55, star));
				}`
		}));

		burst.scale.fromArray(TownCoins.BURST_SIZE);
		burst.frustumCulled = false;
		burst.visible = false;
		burst.renderOrder = 30;
		// La taille en mètres se ramène aux pixels de la cible du rendu, que seul le rendu connait
		burst.onBeforeRender = renderer => {
			uniforms.halfHeight.value = (renderer.getRenderTarget()?.height ?? renderer.domElement.height) / 2;
		};

		return burst;

	}

	/**
	 * Après `update()`, dont elle prend la place suivante : la pièce qui saute, sur l'horloge de la page `seconds`, et
	 * non sur l'instant de l'exercice, que la lecture arrêtée fige. Un second clic pendant son saut la relance du
	 * point touché. L'éclat où elle retombe se pose avant elle : il dure au-delà de son saut.
	 */
	updateLeap(seconds) {

		if(this.leaping.armed !== null) {
			this.leaping.from = this.leaping.armed;
			this.leaping.at = seconds;
			this.leaping.armed = null;
		}

		const k = (seconds - this.leaping.at) / TownCoins.LEAP;
		const burst = (seconds - this.leaping.at - TownCoins.BURST_AT) / TownCoins.BURST;

		this.burst.visible = (burst > 0 && burst < 1);
		this.burst.material.uniforms.progress.value = burst;

		if(this.burst.visible) {
			this.burst.position.copy(this.leaping.from).setY(this.leaping.from.y + TownCoins.LEAP_LIFT);
		}

		if(k < 0 || k >= 1) {
			return;
		}

		const { x, y, z } = this.leaping.from;
		const index = this.meshes[0].count;

		this.put(index, x, y + TownCoins.LEAP_LIFT + TownCoins.LEAP_HEIGHT * k * (1 - k), z, Math.PI * 2 * TownCoins.LEAP_TURNS * k, 0, 0, 1);

		for(const mesh of this.meshes) {
			mesh.count = index + 1;
		}

	}

	// Les têtes de flux en route à l'image posée par update() : leur flux, leur mois, leur place et leur avance, de 0 à 1
	getHeads() {
		return this.heads;
	}

	// Le socle et le volume de clic de chaque pile, qui ouvrent la fiche de son lieu
	getTargets() {
		return this.piles.flatMap(({ drum, coins }) => [drum, coins]).filter(mesh => mesh.visible);
	}

	// Les géométries des maillages partent avec la scène, que `TownScene.close()` parcourt ; l'éclat, fait de points qu'elle
	// ne rend pas, se rend ici
	dispose() {

		for(const mesh of this.meshes) {
			mesh.dispose();
		}

		this.hidden.dispose();
		this.burst.geometry.dispose();
		this.burst.material.dispose();

	}

}

/**
 * La terre du bourg, comme dans sa maquette : là où quelqu'un roule ou marche, il y a de la terre, ailleurs de l'herbe. La
 * place du cochon, les rues où roulent les véhicules, les ronds où ils font demi-tour et les aires où ils se garent, et,
 * posés par `TownPlaces`, les sentiers des lieux, leurs parvis et les chemins des gens, et, posés par `TownField`, les
 * chemins du champ, qui respirent (`getRibbon()`).
 *
 * Toute cette terre se dessine d'un seul tenant, comme le parti B de la maquette du sol (« les bords vivants », retenu le
 * 2026-10-29) : ses pièces se rastérisent vues de dessus en une distance au bord, que l'on ferme et que l'on floute, si
 * bien qu'une jonction devient un congé et qu'un rond ne se lit plus posé sur une bande ; le bord ondule vers l'herbe, et
 * une lisière plus sombre le borde (`getSoil()`). Un seul plan la porte (`paint()`).
 *
 * Ni clic ni étiquette : rien ici n'entre dans ce qu'un rayon peut viser.
 */
class TownRoads {

	// La largeur d'une rue
	static WIDTH = 5;

	// La terre du bourg, toute à plat à cette hauteur, comme dans la maquette : ce qui s'y tient s'y pose à cette hauteur, ce
	// qui se tient sur l'herbe à 0 (`getHeight()`). Les socles de plain-pied posés hors de la terre (trésorerie, quai,
	// étalage) y mettent aussi leur dessus : loin de l'œil, la profondeur ne sépare plus deux surfaces à deux centimètres
	// l'une de l'autre, et l'herbe, posée juste sous le zéro, recouvrirait un socle arasé à zéro
	static HEIGHT = .05;

	// Ce qu'un rond ajoute à la boucle du véhicule qui y fait demi-tour, la marge de la maquette
	static ROUND = 3.6;

	// Un chemin du champ (`getRibbon()`) : l'écart de ses points, en mètres, et ses deux ondes de largeur, par la part de la
	// largeur moyenne qu'elles ajoutent ou retirent et leur pas par point, celles de la maquette du bourg
	static RIBBON_STEP = 1;
	static RIBBON_WAVES = [[.17, .19], [.09, .53]];

	// Le dessin de la terre (`getSoil()`), celui du parti B de la maquette du sol (sol.js). Un texel tous les `SOIL_STEP`
	// mètres : à 25 cm, comme la maquette, le calcul passe la seconde sur une structure mesurée, et le bord se lit aussi bien à
	// 50 cm, le flou et l'ondulation étant plus larges que lui. `SOIL_CLOSE` est le rayon de la fermeture, qui comble ce
	// qui sépare deux pièces de moins de deux fois sa valeur et arrondit chaque jonction en congé, `SOIL_BLUR` l'écart type
	// du flou qui arrondit les coins. `SOIL_NOISE` donne l'ondulation du bord, son ampleur, 0,9 × 1,3 dans la maquette, et ses
	// deux octaves, `[pas par mètre, poids, décalage]` : elle ne fait que pousser le bord vers l'herbe, de 0 à 1,46 m, jamais le
	// rentrer. `SOIL_WALL` est la distance à un bâti en deçà de laquelle rien ne s'ajoute à la terre que ses pièces
	// dessinent, ni fermeture ni ondulation (décidé le 2026-10-29), et celle où l'ondulation retrouve toute son ampleur : la
	// terre bute contre un mur, une cour ou une zone de culture sans onduler à son pied. `SOIL_EDGE` est la largeur de la
	// lisière, où la terre se mêle à l'herbe, et `SOIL_SHADE` sa teinte, en deux tons nets, comme l'ombrage de la scène.
	// `SOIL_REACH` borne la distance que garde la texture, qui la porte sur un octet
	static SOIL_STEP = .5;
	static SOIL_CLOSE = 4;
	static SOIL_BLUR = 1.1;
	static SOIL_NOISE = { amplitude: 1.17, octaves: [[.22, 1, 0], [.7, .25, 7]] };
	static SOIL_WALL = [2, 3];
	static SOIL_EDGE = .55;
	static SOIL_SHADE = [.82, .86, .74];
	static SOIL_REACH = 8;

	// L'axe de la rue du sud, que suivent la camionnette et la route du champ
	static SOUTH = 36;

	// La largeur moyenne de la route du champ, celle de la maquette (`getRibbon()`)
	static FIELD = 8;

	// La terre des rues par ce qui la fait exister, chacune nommée d'après le véhicule (`TownVehicles.ROUTES`) qui y roule et
	// qui en donne les virages. `aprons` sont des aires posées sur le plateau, par leurs bords ouest, est, nord et sud,
	// `rounds` les centres `[x, z]` des ronds, chacun celui d'une boucle du véhicule, et `lines` des tracés `[x, z]`, dont
	// les coins s'arrondissent au rayon de ses virages
	static PARTS = {

		// La rue du nord, du dépôt au hangar, pour tout lecteur du bourg
		north: {
			vehicle: 'tractor',
			aprons: [],
			rounds: [],
			ribbons: [],
			lines: [
				[[-62, -26], [42, -26]]
			]
		},

		// Le tour du camion, du dépôt à la place, sa boucle du dépôt, son demi-tour sur la place et ses deux voies. Son tracé
		// est le trajet du camion (`route`), que `TownVehicles` déclare après ce fichier, en un tronçon par sens de marche
		// (`TownMotion.getSections()`) : arrondi d'un seul tenant, un rebroussement ferait une boucle. Le virage serré de son
		// retour au bord ouest de la place a son rond, au centre de ce virage : le nez du camion y balaie l'herbe au-delà de la
		// voie. Son demi-tour tient sur la place. Devant le dépôt, ses aires tiennent sa caisse là où sa voie ne la couvre
		// pas : garée le cul contre le rideau, puis dans sa boucle du dépôt, plus serrée que les autres, et au virage de la rue
		// du nord où il rentre. Un rond, au rayon des boucles de sa rue, couvrirait la cour du dépôt et le garage du tracteur
		// de la ferme, sans plan. La dernière aire tient l'intérieur du virage de son point de passage, que sa caisse coupe
		depot: {
			vehicle: 'truck',
			route: true,
			aprons: [
				[-62.3, -58.4, -39.1, -33.4],
				[-64.2, -53.2, -33.4, -19.1],
				[-37.1, -27.1, -30.8, -22.1],
				[-34.4, -32.1, -18.7, -17.6]
			],
			rounds: [
				[-20.87, -3.5]
			],
			ribbons: [],
			lines: []
		},

		// La route du champ sur le plateau, du bord ouest à la place, sur l'axe de la rue du sud, où roule la camionnette
		// (`TownVehicles.ROUTES.van`) : elle porte son rayon, celui de la maquette, et la demi-largeur qui couvre le chemin
		// du champ au plus large de son souffle (`getRibbon()`). Le chemin la dessine le long de `ribbons`
		// (`TownField.getEarth()`), et jusqu'au premier coin de `lines`, où la terre de la rue prend sa suite
		field: {
			vehicle: null,
			radius: 12,
			half: TownRoads.FIELD / 2 * (1 + TownRoads.RIBBON_WAVES.reduce((sum, [share]) => sum + share, 0)),
			aprons: [],
			rounds: [],
			ribbons: [
				[[-71, TownRoads.SOUTH], [-31, TownRoads.SOUTH]]
			],
			lines: [
				[[-31, TownRoads.SOUTH], [-18, TownRoads.SOUTH], [-7, 29]]
			]
		},

		// Le tour du tracteur sur le plateau, avec un plan : de la sortie de sa raquette, par la descente de la route du
		// champ, à la rue du sud, et son demi-tour sur la place. Sa raquette et la descente sont la cour et la route du
		// champ, qui ont leur terre (`TownField`). Son tracé est celui de `TownVehicles.ROUTES.tractor.street` (`route`),
		// que `TownVehicles` déclare après ce fichier
		haul: {
			vehicle: 'tractor',
			route: 'street',
			aprons: [],
			rounds: [],
			ribbons: [],
			lines: []
		},

		// Le tour du tracteur de la ferme, sans plan, au ruban de 3,4 m de la maquette, et l'aire de gravier de 5,6 m devant la
		// porte de son garage (`yards`, `[x, z, rayon]`), autour de son repos. Son tracé est celui de `TownVehicles.ROUTES.tractor`
		// qu'il nomme (`route`), et sa demi-largeur la sienne, plus étroite que celle du tracteur avec un plan
		farm: {
			vehicle: 'tractor',
			route: 'drawn',
			half: 1.7,
			aprons: [],
			rounds: [],
			yards: [
				[-54.5, .8, 5.6]
			],
			ribbons: [],
			lines: []
		},

		// La rue du sud, où la camionnette se gare au rond des clients, au flanc ouest de leur étal. La rue finit à la hauteur
		// du centre du rond : un bout carré plus court en dépasserait. Deux bouts de rue tiennent ce que le rond ne couvre pas
		// de son tour (`TownVehicles.ROUTES.van`) : sa sortie vers la rue, au droit du bord ouest du rond, et son arrivée
		// au nord du rond, jusqu'à l'arrêt d'où elle recule à sa place, son nez compris
		south: {
			vehicle: 'van',
			aprons: [],
			rounds: [
				[36, 25]
			],
			ribbons: [],
			lines: [
				[[-64, TownRoads.SOUTH], [39, TownRoads.SOUTH], [39, 25]],
				[[32, 27], [32, TownRoads.SOUTH]],
				[[38, 19], [33, 19], [29.3, 27.2]]
			]
		}

	};

	/**
	 * Les rues d'une charge. Le tour du camion est toujours là. La route du champ n'entre sur le plateau qu'avec un vrai
	 * champ, `real`, celui d'un plan qui a son enveloppe (`TownField.getOutline()`), et le tour du tracteur avec elle ; le
	 * tour du tracteur de la ferme, avec le champ dessiné, `drawn`. La rue du sud ne part que d'un étalage : sans le droit
	 * d'analyser les ventes, ou sans vente livrée, rien ne dit qu'il pourrait y en avoir un.
	 */
	static getParts(sales, real, drawn) {

		return [
			'north',
			'depot',
			...(real ? ['field', 'haul'] : []),
			...(drawn ? ['farm'] : []),
			...(sales.hasPiles() ? ['south'] : [])
		];

	}

	/**
	 * La terre de la place et des rues `parts`, en pièces `{ name, shape, points, half }` de points `[x, z]` du plateau :
	 * `band` une bande de demi-largeur `half` le long de `points`, qui portent le cap de chacun (`TownMotion.round()`),
	 * `round` un rond de rayon `half` centré sur `points[0]`, `area` le polygone `points`. Un rond répète son centre : il se
	 * lit comme une bande nulle, et celui qui mesure un écart à un tracé (`TownTrees.distance()`) n'a pas à le distinguer.
	 * Une bande que le chemin du champ dessine porte `ribbon` : elle compte pour ce qui l'évite, et `getShapes()` la laisse au
	 * chemin, qui respire.
	 */
	static getEarth(parts) {

		const box = ([west, east, north, south]) => [[west, north], [east, north], [east, south], [west, south]];
		const earth = [{ name: 'plaza', shape: 'area', points: TownScene.getPlazaContour() }];

		for(const part of parts) {

			const road = TownRoads.PARTS[part];
			const { route = false, aprons, rounds, yards = [], ribbons } = road;
			const trip = TownRoads.getTrip(road);
			const lines = route ? TownMotion.getSections(trip.points, trip.cusps) : road.lines;
			// Une rue a les virages et la largeur de son trajet, sauf à porter les siens
			const { radius = trip.radius, half = trip.width / 2 } = road;

			yards.forEach(([x, z, reach], index) => earth.push({ name: part +'.yard'+ index, shape: 'round', points: [[x, z], [x, z]], half: reach }));
			aprons.forEach((apron, index) => earth.push({ name: part +'.apron'+ index, shape: 'area', points: box(apron) }));
			// Un rond s'élargit d'autant que la rue de son véhicule, plus large que les autres pour tenir une caisse plus longue
			rounds.forEach((center, index) => earth.push({ name: part +'.round'+ index, shape: 'round', points: [center, center], half: radius + TownRoads.ROUND + half - TownRoads.WIDTH / 2 }));
			lines.forEach((line, index) => earth.push({ name: part +'.line'+ index, shape: 'band', points: TownMotion.round(line, radius), half }));
			ribbons.forEach((line, index) => earth.push({ name: part +'.ribbon'+ index, shape: 'band', points: TownMotion.round(line, radius), half, ribbon: true }));

		}

		return earth;

	}

	/**
	 * Le trajet de `TownVehicles.ROUTES` dont une rue de `PARTS` suit le tracé et les virages : celui de son véhicule, ou
	 * celui qu'elle nomme dans ses `route`. Null pour une rue sans véhicule.
	 */
	static getTrip({ vehicle, route = false }) {

		if(vehicle === null) {
			return null;
		}

		return (typeof route === 'string') ? TownVehicles.ROUTES[vehicle][route] : TownVehicles.ROUTES[vehicle];

	}

	/**
	 * L'écart du point `[x, z]` à une pièce de terre de `getEarth()`, en mètres : négatif dessus.
	 */
	static getGap({ shape, points, half }, [x, z]) {

		const toSegment = ([fromX, fromZ], [toX, toZ]) => {
			const dx = toX - fromX;
			const dz = toZ - fromZ;
			const along = Math.max(0, Math.min(1, ((x - fromX) * dx + (z - fromZ) * dz) / Math.max(dx * dx + dz * dz, 1e-12)));
			return Math.hypot(x - fromX - along * dx, z - fromZ - along * dz);
		};

		if(shape !== 'area') {
			return Math.min(...points.slice(1).map((to, index) => toSegment(points[index], to))) - half;
		}

		let inside = false;
		let near = Infinity;

		points.forEach((to, index) => {

			const from = points[(index + points.length - 1) % points.length];

			if((to[1] > z) !== (from[1] > z) && x < (from[0] - to[0]) * (z - to[1]) / (from[1] - to[1]) + to[0]) {
				inside = !inside;
			}

			near = Math.min(near, toSegment(from, to));

		});

		return inside ? -near : near;

	}

	/**
	 * La hauteur du sol au point `[x, z]` du plateau : celle de la terre `earth` s'il y est, celle de l'herbe sinon.
	 */
	static getHeight(earth, point) {
		return earth.some(piece => TownRoads.getGap(piece, point) < 0) ? TownRoads.HEIGHT : 0;
	}

	/**
	 * Les bords d'une bande : chaque point de `points`, `[x, z, cap]`, écarté de `half` de part et d'autre, sur la normale à
	 * son cap. Un coin arrondi (`TownMotion.round()`) garde ainsi sa largeur, là où une normale prise entre deux points voisins
	 * la pincerait.
	 */
	static getSides(points, half) {
		return points.map(([x, z, yaw]) => [[x + Math.sin(yaw) * half, z + Math.cos(yaw) * half], [x - Math.sin(yaw) * half, z - Math.cos(yaw) * half]]);
	}

	/**
	 * Les pièces de la terre `earth` à peindre, au format que lit `getSoil()` : un rond devient un disque `{ center, radius }`,
	 * une forme un polygone `{ points }`, une bande un quadrilatère `{ points }` par pas de son tracé, sans arrondi à ses
	 * bouts. Une bande que le chemin du champ dessine (`ribbon`) se laisse à `TownField.getEarth()`, qui la peint de sa
	 * largeur qui respire.
	 */
	static getShapes(earth) {

		return earth.filter(({ ribbon = false }) => ribbon === false).flatMap(({ shape, points, half }) => {

			if(shape === 'round') {
				return [{ center: points[0].slice(0, 2), radius: half }];
			}

			if(shape === 'area') {
				return [{ points }];
			}

			const sides = TownRoads.getSides(points, half);

			return sides.slice(1).map(([left, right], index) => ({ points: [sides[index][0], left, right, sides[index][1]] }));

		});

	}

	/**
	 * L'emprise au sol de la boite `box`, une `THREE.Box3` du bourg, au format de `getShapes()`.
	 */
	static getRectangle({ min, max }) {
		return { points: [[min.x, min.z], [max.x, min.z], [max.x, max.z], [min.x, max.z]] };
	}

	/**
	 * La terre du bourg dessinée d'un seul tenant, parti B de la maquette du sol (sol.js) : les pièces `shapes`
	 * (`getShapes()`) se fondent en une distance signée, au texel de `SOIL_STEP` mètres, négative dans la terre. Une
	 * fermeture comble ce qui sépare deux pièces voisines et arrondit leurs jonctions en congé, un flou arrondit les coins,
	 * et une ondulation pousse le bord vers l'herbe. Rien ne s'ajoute à moins de `SOIL_WALL[0]` mètres d'un bâti `walls`,
	 * pièces au même format, et chaque pièce reste de la terre : la terre bute contre ce qui se dresse et ne recule jamais
	 * sous ce qui s'y tient. Rend `{ west, north, step, width, height, field, data }` : le coin nord-ouest de la grille, le
	 * centre de son premier texel, son pas et sa taille, la distance de chaque texel, ligne par ligne du nord au sud, en
	 * mètres, et la même sur un octet pour la texture (`paint()`), `SOIL_REACH` mètres au plus de part et d'autre du bord.
	 */
	static getSoil(shapes, walls) {

		const step = TownRoads.SOIL_STEP;
		const margin = TownRoads.SOIL_REACH;

		const xs = shapes.flatMap(shape => (shape.points === undefined) ? [shape.center[0] - shape.radius, shape.center[0] + shape.radius] : shape.points.map(([x]) => x));
		const zs = shapes.flatMap(shape => (shape.points === undefined) ? [shape.center[1] - shape.radius, shape.center[1] + shape.radius] : shape.points.map(([, z]) => z));

		const west = Math.floor((Math.min(...xs) - margin) / step) * step;
		const north = Math.floor((Math.min(...zs) - margin) / step) * step;
		const width = Math.ceil((Math.max(...xs) + margin - west) / step) + 1;
		const height = Math.ceil((Math.max(...zs) + margin - north) / step) + 1;
		const grid = { west, north, step, width, height };

		const earth = TownRoads.getSigned(TownRoads.fill(grid, shapes), width, height, step);

		// La fermeture : la terre gonflée de SOIL_CLOSE, puis rognée d'autant
		const swollen = new Uint8Array(earth.length);
		earth.forEach((value, index) => swollen[index] = (value < TownRoads.SOIL_CLOSE) ? 1 : 0);

		const field = TownRoads.getSigned(swollen, width, height, step).map(value => value + TownRoads.SOIL_CLOSE);

		TownRoads.blur(field, width, height, TownRoads.SOIL_BLUR / step);

		// Un bâti large d'un texel au moins a un centre de texel couvert à moins d'une diagonale de texel de chacun de ses
		// points, coins droits ou obtus compris : la distance au plus proche centre couvert dépasse donc celle au bâti d'au
		// plus une diagonale, et la retirer tient la coupe à `SOIL_WALL[0]` mètres au moins du bâti. Seule la pointe d'un
		// angle aigu peut en rester plus loin : aucune boite de lieu n'en a, une zone du champ peut en avoir
		const wall = TownRoads.getDistance(TownRoads.fill(grid, walls), width, height).map(value => Math.max(0, value - Math.SQRT2) * step);

		const { amplitude, octaves } = TownRoads.SOIL_NOISE;
		const [near, far] = TownRoads.SOIL_WALL;
		const deepest = amplitude * octaves.reduce((sum, [, weight]) => sum + weight, 0);
		const data = new Uint8Array(field.length);

		for(let index = 0; index < field.length; index++) {

			let value = field[index];

			// L'ondulation ne fait que gagner sur l'herbe : loin du bord, elle ne change rien qui se voie, et la lisière seule
			// la lit côté terre
			if(value > -TownRoads.SOIL_EDGE && value < deepest) {
				const x = west + (index % width) * step;
				const z = north + Math.floor(index / width) * step;
				const reach = Math.min(1, Math.max(0, (wall[index] - near) / (far - near)));
				value -= reach * amplitude * octaves.reduce((sum, [pace, weight, shift]) => sum + weight * (1 - TownRoads.getNoise(x * pace + shift, z * pace + shift)), 0);
			}

			value = Math.min(Math.max(value, near - wall[index]), earth[index]);

			field[index] = value;
			data[index] = Math.min(255, Math.max(0, Math.round(128 + value * 128 / TownRoads.SOIL_REACH)));

		}

		return { ...grid, field, data };

	}

	/**
	 * Les texels de la grille `{ west, north, step, width, height }` (`getSoil()`) que couvre l'une des pièces `shapes`, à 1,
	 * les autres à 0 : un texel est couvert quand son centre l'est.
	 */
	static fill({ west, north, step, width, height }, shapes) {

		const mask = new Uint8Array(width * height);

		const span = (row, from, to) => {
			const first = Math.max(0, Math.ceil((from - west) / step));
			const last = Math.min(width - 1, Math.floor((to - west) / step));
			mask.fill(1, row * width + first, (first <= last) ? row * width + last + 1 : row * width + first);
		};

		for(const shape of shapes) {

			if(shape.points === undefined) {

				const { center: [x, z], radius } = shape;

				for(let row = Math.max(0, Math.ceil((z - radius - north) / step)); row <= Math.min(height - 1, Math.floor((z + radius - north) / step)); row++) {
					const across = Math.sqrt(Math.max(0, radius * radius - (north + row * step - z) ** 2));
					span(row, x - across, x + across);
				}

				continue;

			}

			const { points } = shape;
			const zs = points.map(([, z]) => z);

			// Une ligne de texels coupe le contour en un nombre pair de points, et la pièce couvre ce qui est entre le premier et
			// le deuxième, le troisième et le quatrième
			for(let row = Math.max(0, Math.ceil((Math.min(...zs) - north) / step)); row <= Math.min(height - 1, Math.floor((Math.max(...zs) - north) / step)); row++) {

				const z = north + row * step;
				const crossings = [];

				points.forEach(([x1, z1], index) => {
					const [x2, z2] = points[(index + 1) % points.length];
					if((z1 <= z) !== (z2 <= z)) {
						crossings.push(x1 + (z - z1) * (x2 - x1) / (z2 - z1));
					}
				});

				crossings.sort((a, b) => a - b);

				for(let index = 0; index + 1 < crossings.length; index += 2) {
					span(row, crossings[index], crossings[index + 1]);
				}

			}

		}

		return mask;

	}

	/**
	 * La distance signée de chaque texel au bord de `mask`, en mètres au pas `step` : négative dans ce que `mask` couvre,
	 * positive hors de lui, nulle à mi-chemin entre deux texels de part et d'autre du bord.
	 */
	static getSigned(mask, width, height, step) {

		const outside = TownRoads.getDistance(mask, width, height);
		const inside = TownRoads.getDistance(mask.map(value => 1 - value), width, height);

		return outside.map((value, index) => ((value > 0) ? value - .5 : .5 - inside[index]) * step);

	}

	/**
	 * La distance euclidienne de chaque texel au plus proche texel que `mask` couvre, en texels, exacte, en deux passes : le
	 * long des colonnes, puis le long des lignes (Felzenszwalb et Huttenlocher, 2012). Sans texel couvert, toute distance
	 * dépasse 10¹⁰ texels.
	 */
	static getDistance(mask, width, height) {

		// Le long d'une colonne, la distance au plus proche texel couvert, d'un balayage dans chaque sens, ligne après ligne
		// pour lire la grille dans l'ordre où elle est rangée. Une colonne sans texel couvert garde une distance plus longue
		// que la grille, dont le carré dépasse toute autre plutôt que d'être infini : la soustraction de deux infinis, qui
		// croise deux paraboles, ne rendrait pas de nombre
		const far = 1e10;
		const squared = new Float32Array(width * height);

		for(let index = 0; index < width; index++) {
			squared[index] = (mask[index] === 1) ? 0 : far;
		}

		for(let index = width; index < width * height; index++) {
			squared[index] = (mask[index] === 1) ? 0 : squared[index - width] + 1;
		}

		for(let index = width * (height - 1) - 1; index >= 0; index--) {
			squared[index] = Math.min(squared[index], squared[index + width] + 1);
		}

		for(let index = 0; index < width * height; index++) {
			squared[index] *= squared[index];
		}

		const line = new Float32Array(width);
		const parabolas = new Int32Array(width);
		const bounds = new Float32Array(width + 1);

		// Le long d'une ligne, l'enveloppe basse des paraboles posées sur chaque texel, de hauteur sa distance carrée
		for(let row = 0; row < height; row++) {

			const first = row * width;
			line.set(squared.subarray(first, first + width));

			let last = 0;
			parabolas[0] = 0;
			bounds[0] = -Infinity;
			bounds[1] = Infinity;

			for(let index = 1; index < width; index++) {

				let top = parabolas[last];
				let crossing = ((line[index] + index * index) - (line[top] + top * top)) / (2 * index - 2 * top);

				while(crossing <= bounds[last]) {
					last--;
					top = parabolas[last];
					crossing = ((line[index] + index * index) - (line[top] + top * top)) / (2 * index - 2 * top);
				}

				last++;
				parabolas[last] = index;
				bounds[last] = crossing;
				bounds[last + 1] = Infinity;

			}

			let rank = 0;

			for(let index = 0; index < width; index++) {
				while(bounds[rank + 1] < index) {
					rank++;
				}
				squared[first + index] = Math.sqrt((index - parabolas[rank]) ** 2 + line[parabolas[rank]]);
			}

		}

		return squared;

	}

	/**
	 * Floute `field` en place, d'un noyau gaussien d'écart type `sigma` texels, en deux passes, les lignes puis les colonnes.
	 * Au bord de la grille, le noyau se resserre sur ce qui reste.
	 */
	static blur(field, width, height, sigma) {

		const reach = Math.ceil(sigma * 3);
		const kernel = Float32Array.from({ length: reach * 2 + 1 }, (_, index) => Math.exp(-((index - reach) ** 2) / (2 * sigma * sigma)));
		const copy = new Float32Array(field.length);

		// La ligne `line` compte `length` texels, de `start(line)` de `stride` en `stride`. Le noyau se lit en ligne, sans appel
		// par texel : une grille mesurée en compte trois cent mille, à flouter deux fois
		const pass = (count, length, start, stride) => {

			copy.set(field);

			for(let line = 0; line < count; line++) {

				const first = start(line);

				for(let along = 0; along < length; along++) {

					const from = Math.max(-reach, -along);
					const to = Math.min(reach, length - 1 - along);

					let sum = 0;
					let weights = 0;

					for(let offset = from; offset <= to; offset++) {
						const weight = kernel[offset + reach];
						sum += copy[first + (along + offset) * stride] * weight;
						weights += weight;
					}

					field[first + along * stride] = sum / weights;

				}

			}

		};

		pass(height, width, row => row * width, 1);
		pass(width, height, column => column, width);

	}

	/**
	 * Un bruit de valeurs en `[x, z]`, entre 0 et 1, lissé entre les nœuds entiers : celui de la maquette du sol (sol.js).
	 */
	static getNoise(x, z) {

		const hash = (i, j) => {
			const value = Math.sin(i * 127.1 + j * 311.7) * 43758.5453;
			return value - Math.floor(value);
		};

		const [i, j] = [Math.floor(x), Math.floor(z)];
		const [u, v] = [x - i, z - j].map(t => t * t * (3 - 2 * t));

		const top = hash(i, j) + (hash(i + 1, j) - hash(i, j)) * u;
		const bottom = hash(i, j + 1) + (hash(i + 1, j + 1) - hash(i, j + 1)) * u;

		return top + (bottom - top) * v;

	}

	/**
	 * Le plan qui porte la terre `soil` (`getSoil()`), à `HEIGHT`, dans la matière de la terre `material` : le plan couvre la
	 * grille, et un texel hors de la terre ne se dessine pas. La matière est une copie de celle de la terre qui partage sa
	 * couleur, si bien que la saison la teinte avec elle (`TownSeason`). Rend le plan, sa matière et sa texture, qui se
	 * libèrent avec la scène.
	 */
	static paint(THREE, material, soil) {

		const { west, north, step, width, height, data } = soil;

		const texture = new THREE.DataTexture(data, width, height, THREE.RedFormat);
		texture.magFilter = THREE.LinearFilter;
		texture.minFilter = THREE.LinearFilter;
		// Une ligne de la texture fait un octet par texel, sans bourrage
		texture.unpackAlignment = 1;
		texture.needsUpdate = true;

		const painted = material.clone();
		painted.color = material.color;

		const [shadeR, shadeG, shadeB] = TownRoads.SOIL_SHADE;

		painted.onBeforeCompile = shader => {

			shader.uniforms.soil = { value: texture };
			shader.uniforms.soilGrid = { value: new THREE.Vector4(west - step / 2, north - step / 2, width * step, height * step) };

			shader.vertexShader = shader.vertexShader
				.replace('#include <common>', '#include <common>\nvarying vec2 vSoil;')
				.replace('#include <project_vertex>', '#include <project_vertex>\nvSoil = (modelMatrix * vec4(transformed, 1.)).xz;');

			shader.fragmentShader = shader.fragmentShader
				.replace('#include <common>', '#include <common>\nvarying vec2 vSoil;\nuniform sampler2D soil;\nuniform vec4 soilGrid;')
				.replace('#include <color_fragment>', `#include <color_fragment>
					float soilDistance = (texture2D(soil, (vSoil - soilGrid.xy) / soilGrid.zw).r * 255. - 128.) * ${(TownRoads.SOIL_REACH / 128).toFixed(6)};
					if(soilDistance > 0.) discard;
					diffuseColor.rgb *= mix(vec3(1.), vec3(${shadeR.toFixed(3)}, ${shadeG.toFixed(3)}, ${shadeB.toFixed(3)}), step(${(-TownRoads.SOIL_EDGE).toFixed(3)}, soilDistance));`);

		};

		painted.customProgramCacheKey = () => 'town-soil';

		const geometry = new THREE.PlaneGeometry(width * step, height * step).rotateX(-Math.PI / 2).translate(west - step / 2 + width * step / 2, TownRoads.HEIGHT, north - step / 2 + height * step / 2);

		const plane = new THREE.Mesh(geometry, painted);
		plane.receiveShadow = true;

		return { plane, disposables: [geometry, painted, texture] };

	}

	constructor(sales, real, drawn) {

		this.parts = TownRoads.getParts(sales, real, drawn);
		this.earth = TownRoads.getEarth(this.parts);

	}

	/**
	 * Les deux bords d'un chemin de terre du champ le long du tracé `points`, `[x, z]` du plateau, large de `width` mètres en
	 * moyenne, un point tous les `RIBBON_STEP` mètres. Sa largeur respire d'un bout à l'autre, sur deux ondes de périodes
	 * sans rapport, parce qu'un chemin de champ n'a pas de bord tiré au cordeau ; `seed` les décale, pour que deux chemins
	 * voisins ne respirent pas ensemble. `offset`, une fonction de x, décale chaque point en z après l'échantillonnage : le
	 * tracé garde ses points, ses coudes et la respiration de sa largeur, qui se compte au point. Repris de `ruban()` de la
	 * maquette du bourg. Rend `[[gauche], [droite]]` par point, `[x, z]` du plateau.
	 */
	static getRibbon(points, width, { seed = 0, offset = () => 0 } = {}) {

		// Un point tous les RIBBON_STEP mètres : la largeur respire au mètre, quelle que soit la longueur d'un côté du tracé
		const samples = [[points[0][0], points[0][1] + offset(points[0][0])]];

		points.slice(1).forEach(([x, z], index) => {

			const [fromX, fromZ] = points[index];
			const steps = Math.max(1, Math.ceil(Math.hypot(x - fromX, z - fromZ) / TownRoads.RIBBON_STEP));

			for(let step = 1; step <= steps; step++) {
				const along = fromX + (x - fromX) * step / steps;
				samples.push([along, fromZ + (z - fromZ) * step / steps + offset(along)]);
			}

		});

		return samples.map(([x, z], index) => {

			const [previousX, previousZ] = samples[Math.max(0, index - 1)];
			const [nextX, nextZ] = samples[Math.min(samples.length - 1, index + 1)];
			const length = Math.hypot(nextX - previousX, nextZ - previousZ) || 1;

			const half = width / 2 * (1 + TownRoads.RIBBON_WAVES.reduce((sum, [share, pace], rank) => sum + share * Math.sin(index * pace + seed * (1 + 1.3 * rank)), 0));
			const [acrossX, acrossZ] = [-(nextZ - previousZ) / length * half, (nextX - previousX) / length * half];

			return [[x + acrossX, z + acrossZ], [x - acrossX, z - acrossZ]];

		});

	}

}

/**
 * Les mois joués. Au-delà de x1, seul le calendrier accélère : un mobile ne peut lire son instant sur lui sans aller aussi
 * vite. Les véhicules et les personnes gardent donc leur allure de x1 sur une horloge de phase, et ne jouent qu'une partie
 * des mois : à chaque fin de mois, chaque groupe de mobiles saute au mois le plus proche du calendrier dont l'état de départ
 * égale le sien, ce qui ne déplace rien à l'écran. Tant que la lecture n'a pas quitté x1, et depuis tout saut (frise, mois,
 * adresse), `aligned` rend l'instant du calendrier tel quel, un instant redonnant alors un seul état.
 */
class TownPlayed {

	// Ce que lit un montage qui n'a pas de lecture, comme un véhicule monté seul : l'instant demandé
	static ALIGNED = { at: (key, time) => time };

	// Le retard en secondes qu'un mois à équipement peut coûter au quai pour être joué, à l'entrée de ce mois
	static EQUIPMENT_LAG = 40;

	// L'écart admis en secondes entre le calendrier et la semaine de récolte d'un aller de pousseur, à son départ : au-delà,
	// il pousserait une récolte d'une autre saison
	static PUSHER_GAP = 20;

	// Le retard en secondes au-delà duquel la camionnette revenue à x1 ne repart pas : une tournée de trois mois le garderait
	// jusqu'à sa fin
	static VAN_RETURN = 20;

	// Le temps en secondes laissé à un pousseur pour prendre un aller : au-delà, cet aller appartient à une horloge qui vient
	// de rattraper le calendrier, et il partirait de loin sur son trajet
	static PUSHER_START = .5;

	// Le temps en mois qu'il reste aux autres mobiles pour finir, une fois le calendrier au bout : un pousseur ne part pas
	// pour rentrer après eux
	static PUSHER_END = 2;

	// Le temps en secondes qu'un pousseur qui n'a encore joué aucun aller peut marcher après la fin de la clôture, décidé le 2026-11-03 :
	// une traite dure jusqu'à trois minutes et il n'en a souvent qu'une, ce retard le fait jouer sans laisser une scène finie attendre un marcheur
	static PUSHER_LATE = 75;

	// Le temps en secondes qu'un premier aller peut prendre de retard sur sa récolte, trois mois de calendrier, décidé le 2026-11-03 : sans
	// borne, ce retard ne dépendrait que du plan de chaque structure. Au-delà le pousseur reste à son poste
	static PUSHER_GAP_FIRST = 60;

	// Le temps en secondes qui sépare un mobile du début du mois qu'il va jouer, pour lire où il l'attend
	static ARRIVAL = .000001;

	// La précision en mètres et en radians d'un état, assez fine pour qu'un saut entre deux états égaux ne se voie pas
	static STATE_ROUND = 100;

	// Le pas en secondes auquel se lit le mois où un rôle bouge, plus court qu'aucun de ses gestes (`getDue()`)
	static DUE_STEP = .5;

	constructor(scene) {

		this.scene = scene;
		this.months = scene.treasury.months;
		this.yearEnd = scene.getYearEnd();
		this.aligned = true;
		this.seen = scene.time;
		this.last = null;
		this.phase = 0;
		this.factor = null;
		this.edge = null;
		this.clocks = null;
		this.clockOf = null;
		this.quay = null;
		this.market = null;
		this.arrivals = null;
		this.equipments = null;
		this.departures = null;
		this.pushers = null;
		this.pickerRoles = null;
		this.pickers = null;
		this.walkers = null;
		this.shared = 0;

	}

	/**
	 * L'état de chaque groupe au début de chaque mois, lu une fois, à la première image hors de x1. Les groupes sont ceux qui se
	 * passent quelque chose : le quai et son déchargement, le marché et la camionnette qui le fournit. Le reste va seul, sauf
	 * les pousseurs et les équipiers, dont le rythme n'est pas celui du mois (`tickPushers()`, `tickPickers()`).
	 */
	build() {

		const { people } = this.scene.people;
		const { vehicles } = this.scene.vehicles;
		const quay = [TownVehicles.UNLOAD, TownVehicles.TRACTOR, TownPeople.GREETER, TownPeople.TENDER, TownPeople.STOCKER, TownPeople.DEALER, ...TownPeople.PARTNERS];
		const market = [TownVehicles.VAN, TownPeople.LOADER, TownPeople.SELLER, TownPeople.SELLER_SECOND, ...TownPeople.CUSTOMERS];
		const pickers = Object.keys(people).filter(role => people[role].laps !== undefined);
		const grouped = [...quay, ...market, ...TownPeople.PUSHERS, ...pickers];
		const solos = Object.keys(people).filter(role => grouped.includes(role) === false);

		this.clocks = [quay, market, ...solos.map(role => [role])].map(keys => ({
			keys,
			month: 0,
			held: null,
			dues: [],
			states: Array.from({ length: this.months + 1 }, (_, month) => keys.map(key => this.getState(key, Math.min(month * TownScene.MONTH, this.yearEnd))).join('|'))
		}));

		this.pickerRoles = pickers;
		this.quay = this.clocks[0];
		this.market = this.clocks[1];
		this.arrivals = Array.from({ length: this.months }, (_, month) => this.quay.keys.map(key => this.getState(key, Math.max(0, month * TownScene.MONTH - TownPlayed.ARRIVAL))).join('|'));
		this.clockOf = new Map(this.clocks.flatMap(clock => clock.keys.map(key => [key, clock])));

		// Ni le tracteur ni la camionnette n'existent toujours : sans plan ni champ pour l'un, sans étalage pour l'autre
		const { [TownVehicles.TRACTOR]: tractor, [TownVehicles.VAN]: van } = vehicles;

		this.equipments = new Set((tractor === undefined) ? [] : tractor.cargo.filter(({ equipment }) => equipment).map(({ appear }) => Math.floor(appear / TownScene.MONTH)));
		this.departures = (van === undefined) ? [] : van.departures;

		// Ce que `choose()` ne saute pas : un rôle du marché qui ne sort qu'une fois n'a que ce mois pour paraitre, chaque déchargement
		// les mois de ses poses, sans quoi l'étal, qui monte à chacune (`showHarvest()`), monterait d'un coup, et un équipement
		// n'arrive que le sien. Sur le quai, seul l'équipement est dû : ses autres rôles et les solos ne sont pas protégés
		const unloadings = this.scene.harvest.loads.filter(({ unloading }) => unloading !== null).map(({ stows }) => ({ months: [...new Set(stows.map(stow => Math.floor(stow / TownScene.MONTH)))], paid: false }));

		this.market.dues = [...market.map(key => this.getDue(key)), ...unloadings].filter(({ months }) => months.length > 0);
		this.quay.dues = (this.equipments.size > 0) ? [{ months: [...this.equipments], paid: false }] : [];

	}

	// Les mois où `key` bouge dans l'exercice
	getDue(key) {

		const months = new Set();
		const steps = this.yearEnd / TownPlayed.DUE_STEP;
		let before = this.getState(key, 0);

		for(let step = 1; step < steps; step++) {

			const time = step * TownPlayed.DUE_STEP;
			const state = this.getState(key, time);

			if(state !== before) {
				months.add(Math.floor(time / TownScene.MONTH));
			}

			before = state;

		}

		return { months: [...months], paid: false };

	}

	// Où se tient `key` à l'instant `time`. Le geste en cours n'y entre pas : il se finit sur le mois suivant, à la même place
	getState(key, time) {

		const round = value => Math.round(value * TownPlayed.STATE_ROUND) / TownPlayed.STATE_ROUND;
		const vehicle = this.scene.vehicles.vehicles[key];

		if(vehicle !== undefined) {
			return JSON.stringify([TownVehicles.placeAt(vehicle, time).map(place => place.map(round)), round(TownVehicles.getOpening(vehicle, time))]);
		}

		const person = this.scene.people.people[key];

		if(person === undefined) {
			return '';
		}

		const { x, z, heading, pose, carry } = TownPeople.getStep(person, time);

		return [round(x), round(z), round(heading), pose, carry].join();

	}

	// Un instant posé par la frise, un mois ou l'adresse redonne l'état de x1
	watch(time) {

		if(time !== this.seen) {
			this.aligned = true;
			this.seen = time;
			this.last = null;
		}

	}

	/**
	 * Une image de la lecture. Une pause gèle les mobiles avec le calendrier ; une fois la lecture au bout, ils finissent
	 * leur mois, pour que l'année ne s'arrête pas sur des gestes coupés.
	 */
	tick(now) {

		const { time, playing, speed: { factor } } = this.scene;
		const end = this.scene.getEnd();

		if((this.aligned && (factor === 1 || playing === false)) || (playing === false && time !== end)) {
			this.seen = time;
			this.last = null;
			return;
		}

		if(this.aligned) {
			this.start(factor);
		}

		const seconds = (this.last === null) ? 0 : Math.min(TownScene.FRAME_LONGEST, (now - this.last) / 1000);

		// L'instant du calendrier où ce mois finit se calcule une fois par vitesse, sans cumuler aucun pas d'image : `time` et `phase`
		// cumulent les mêmes pas chacun de son côté, et leur arrondi ferait tomber un passage d'un côté ou de l'autre d'un début de mois
		if(factor !== this.factor) {
			this.factor = factor;
			this.edge = this.seen + (TownScene.MONTH - this.phase) * factor;
		}

		this.last = now;
		this.seen = time;
		this.phase += seconds;

		if(this.phase >= TownScene.MONTH) {

			this.phase -= TownScene.MONTH;

			// Hors de x1, le mois se choisit à cet instant et non à l'image qui le constate. Il s'arrête au bout, comme le calendrier
			for(const clock of this.clocks) {
				this.choose(clock, (factor === 1) ? time : Math.min(this.edge, end), factor);
			}

			this.edge += TownScene.MONTH * factor;

		}

		this.tickPushers(seconds, time, factor);
		this.tickPickers(seconds, time);

	}

	// Les horloges partent de l'instant où la lecture quitte x1, chaque mobile y étant où x1 l'a mis
	start(factor) {

		if(this.clocks === null) {
			this.build();
		}

		const month = Math.min(this.months - 1, Math.floor(this.seen / TownScene.MONTH));

		this.phase = this.seen - month * TownScene.MONTH;
		this.factor = null;

		for(const clock of this.clocks) {
			clock.month = month;
			clock.held = null;
			clock.dues.forEach(due => due.paid = false);
		}

		const { people } = this.scene.people;

		this.pushers = TownPeople.PUSHERS
			.filter(role => people[role] !== undefined)
			.map(role => {

				const { trips } = people[role];
				const walk = this.getWalk(role, this.seen);

				// Un aller d'avant cet instant compte comme joué, même franchi d'un geste sur la frise : le plan de x1 l'a passé, et les bornes
				// larges ne servent qu'à celui que son plan laisserait sans aucun aller
				const walked = trips.some(trip => trip.to > 0 && trip.start < this.seen);

				// Un aller en route se finit : seul celui qui part à cet instant se refuse encore, s'il ne rentrerait pas à temps
				const isLeaving = (walk !== -1 && trips[walk].start === this.seen);
				const isBack = (isLeaving && (walked ? this.isBackInTime(trips, walk, this.seen, factor) : this.isBackBeforeLate(trips, walk, this.seen, factor)));
				const stays = (isLeaving && isBack === false);

				return { role, time: this.seen, walk: stays ? -1 : walk, walked: (walked || (stays === false && walk !== -1)) };

			});

		this.pickers = this.pickerRoles.map(role => ({ role, time: this.seen, lap: people[role].laps.findLastIndex(start => start <= this.seen) }));
		this.walkers = new Map([...this.pushers, ...this.pickers].map(walker => [walker.role, walker]));
		this.shared = this.seen;
		this.aligned = false;

	}

	/**
	 * Le mois que `clock` joue ensuite : le plus proche du calendrier parmi ceux qu'on peut rejoindre de l'état où elle finit, ou, pour
	 * le quai revenu à x1, de la place où il attend. Le mois qui suit reste toujours possible, un retard valant mieux qu'un mobile qui saute.
	 * Hors de x1, elle ne dépasse pas le dernier mois d'un dû qu'elle n'a pas encore tenu, un seul de ses mois le tenant : il y va d'un
	 * rôle qui, sans cela, ne paraitrait pas de l'année. Le mois où la lecture repart ne tient rien : on y arrive en cours, son geste
	 * peut être déjà passé.
	 */
	choose(clock, time, factor) {

		const next = Math.min(this.months, clock.month + 1);
		const limit = this.getLimit(clock, factor);

		clock.held = null;

		if(next >= this.months) {
			clock.month = this.months;
			return;
		}

		const state = clock.states[next];

		// Le calendrier au bout, ceux qui sont déjà dans l'état de la fin de l'année n'ont plus de mois à jouer, sauf un dû à tenir
		if(time >= this.yearEnd && state === clock.states[this.months] && limit === Infinity) {
			clock.month = this.months;
			return;
		}

		const current = Math.min(this.months - 1, Math.floor(time / TownScene.MONTH));
		const open = [];

		// Revenu à x1, le quai ne garde pas plus d'un mois de retard : un mois se rejoint dès qu'on l'attend à la même place, le geste
		// qui l'ouvre, comme le gardien qui part au début d'un mois à livraison, se jouant alors comme à x1
		const isOpen = (clock === this.quay && factor === 1) ?
			month => this.arrivals[month] === this.arrivals[next] :
			month => clock.states[month] === state;

		for(let month = next; month <= current; month++) {
			if(isOpen(month)) {
				open.push(month);
			}
		}

		let chosen = open.findLast(month => month <= limit) ?? next;

		// Un équipement ne se voit arriver qu'une fois dans l'année : le quai passe par son mois tant que ce retard reste admis
		if(clock === this.quay && factor !== 1) {
			chosen = open.find(month => this.equipments.has(month) && time - month * TownScene.MONTH <= TownPlayed.EQUIPMENT_LAG) ?? chosen;
		}

		// Revenue à x1 en retard, la camionnette attend à sa place, immobile, le mois où le calendrier la rejoint
		if(clock === this.market && factor === 1 && this.departures.includes(chosen) && time - chosen * TownScene.MONTH > TownPlayed.VAN_RETURN) {

			const stay = open.findLast(month => this.departures.includes(month) === false);

			if(stay === undefined) {
				clock.held = clock.month * TownScene.MONTH + TownScene.MONTH - TownFlows.STOP;
				return;
			}

			chosen = stay;

		}

		clock.month = chosen;

		for(const due of clock.dues) {
			due.paid ||= due.months.includes(chosen);
		}

	}

	// Le mois que `clock`, qui finit le sien, ne doit pas dépasser. Revenue à x1, elle rattrape le calendrier : un plafond la retarderait
	getLimit(clock, factor) {

		if(factor === 1) {
			return Infinity;
		}

		return Math.min(...clock.dues.filter(({ months, paid }) => paid === false && months.at(-1) > clock.month).map(({ months }) => months.at(-1)));

	}

	// L'aller de la traite en cours de `role` à l'instant `time` de son plan, -1 sans traite
	getWalk(role, time) {

		const { trips } = this.scene.people.people[role];

		return trips.findIndex((trip, index) => trip.to > 0 && time >= trip.start && time < this.getBack(trips, index));

	}

	// La fin de la traite dont `index` est l'aller : le retour, puis le geste qui le remet à son poste
	getBack(trips, index) {
		return trips[index + 1].start + trips[index + 1].duration + TownPeople.TURN;
	}

	// La semaine de récolte d'un aller : celle de sa planche que son arrivée touche, ou à défaut la plus proche
	getWeek({ start, duration, bed }) {

		const arrival = start + duration;
		const distance = week => Math.max(0, week.start - arrival, arrival - week.end);

		return this.scene.harvest.weeks
			.filter(week => week.bed.join() === bed.join())
			.reduce((closest, week) => (distance(week) < distance(closest)) ? week : closest);

	}

	/**
	 * Les pousseurs n'ont pas de mois : leurs traites ne suivent pas le calendrier mensuel, et rien n'en fait des états égaux.
	 * Ils lisent le plan de x1 sur une horloge commune, qui rattrape le calendrier dès que tous sont à leur poste. Comme un sous-ensemble
	 * du plan de x1, ce qu'ils jouent ne fait se croiser aucune brouette que x1 ne croise pas : chacun reste à son poste sur les
	 * allers qu'il ne prend pas, et n'en prend que ceux qui partent sous cette horloge, qui disent encore la saison du calendrier et
	 * dont le retour tient avant la fin des autres. Celui qui n'a encore joué aucun aller passe outre la fin des autres, dans la limite
	 * de `PUSHER_LATE`, et lit la saison plus largement, dans la limite de `PUSHER_GAP_FIRST` : refusé par la borne stricte, il resterait à
	 * son poste toute l'année.
	 */
	tickPushers(seconds, time, factor) {

		const calendar = Math.min(time, this.yearEnd);
		const before = this.shared;

		this.shared += seconds;

		if(this.pushers.every(({ walk }) => walk === -1)) {
			this.shared = Math.max(this.shared, calendar);
		}

		for(const pusher of this.pushers) {

			const { trips } = this.scene.people.people[pusher.role];

			if(pusher.walk !== -1 && this.shared >= this.getBack(trips, pusher.walk)) {
				pusher.walk = -1;
			}

			if(pusher.walk !== -1) {
				pusher.time = this.shared;
				continue;
			}

			const index = this.getWalk(pusher.role, this.shared);

			if(index === -1) {
				pusher.time = this.shared;
			} else if(this.isGoing(trips, index, before, time, factor, pusher.walked)) {
				pusher.walk = index;
				pusher.walked = true;
				pusher.time = this.shared;
			} else {
				pusher.time = trips[index].start - TownFlows.STOP;
			}

		}

	}

	isGoing(trips, index, before, time, factor, walked) {

		const trip = trips[index];

		if(trip.start <= before || this.shared - trip.start >= TownPlayed.PUSHER_START || time >= this.yearEnd) {
			return false;
		}

		if(walked === false) {
			return (this.isBackBeforeLate(trips, index, time, factor) && time - this.getWeek(trip).start <= TownPlayed.PUSHER_GAP_FIRST);
		}

		return (this.isBackInTime(trips, index, time, factor) && time - this.getWeek(trip).start <= TownPlayed.PUSHER_GAP);

	}

	// Sa traite finit avant les autres mobiles, qui finissent après le calendrier
	isBackInTime(trips, index, time, factor) {

		const left = (this.yearEnd - Math.min(time, this.yearEnd)) / factor + TownPlayed.PUSHER_END * TownScene.MONTH;

		return (this.getBack(trips, index) - trips[index].start <= left);

	}

	// Sa traite finit au plus `PUSHER_LATE` après la fin de la clôture, dont la durée ne dépend pas de la vitesse
	isBackBeforeLate(trips, index, time, factor) {

		const left = (this.yearEnd - Math.min(time, this.yearEnd)) / factor + this.scene.getEnd() - this.yearEnd + TownPlayed.PUSHER_LATE;

		return (this.getBack(trips, index) - trips[index].start <= left);

	}

	/**
	 * Les équipiers du champ dessiné recommencent le même tour de leur poste à leur poste, sans se caler sur le mois : aucun début
	 * de mois n'en ressemble à un autre, mais tous les débuts de tour se ressemblent. Chacun finit donc son tour à son allure et
	 * reprend à celui du calendrier, et une fois le calendrier au bout, il reste à son poste.
	 */
	tickPickers(seconds, time) {

		const calendar = Math.min(time, this.yearEnd);

		for(const picker of this.pickers) {

			const { laps } = this.scene.people.people[picker.role];
			const next = laps[picker.lap + 1] ?? Infinity;

			picker.time += seconds;

			if(picker.time < next) {
				continue;
			}

			if(time >= this.yearEnd) {
				picker.lap = laps.length;
				picker.time = this.yearEnd;
			} else {
				const lap = Math.max(picker.lap + 1, laps.findLastIndex(start => start <= calendar));
				picker.time = laps[lap] + picker.time - next;
				picker.lap = lap;
			}

		}

	}

	// L'instant où lire `key`, véhicule ou personne, pour un calendrier à `year`
	at(key, year) {

		if(this.aligned) {
			return year;
		}

		const walker = this.walkers.get(key);

		if(walker !== undefined) {
			return walker.time;
		}

		const clock = this.clockOf.get(key);

		return clock.held ?? Math.min(this.yearEnd, clock.month * TownScene.MONTH + this.phase);

	}

}

document.addEventListener('navigation.sleep', () => TownScene.stop());
