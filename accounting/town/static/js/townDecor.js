/**
 * Le décor du bourg, qui ne dit rien des comptes : le nom de la structure en lettres debout au fond, l'adresse du site tondue dans l'herbe, le tag
 * du mur du dépôt, un banc devant l'État, la table et le barbecue des salaires
 * quand ils sont au parc, un cabas au bout de l'étal, une brouette au pied du dépôt et six bottes de paille au bord du
 * champ dessiné. L'hiver, un bonhomme de neige prend la place du barbecue.
 *
 * Sur la nappe de la table des salaires, un appareil photo prend l'équipe attablée quand on le clique (`TownPhoto`).
 *
 * Quelques-uns répondent au clic par une scénette qui se joue sur place : le bonhomme soulève son chapeau, le cabas
 * balance ses légumes, la brouette penche sur sa roue. Les autres scénettes passent par un
 * objet qu'une autre classe tient, et ne lisent de lui qu'une place : le tracteur lâche trois bouffées par son pot
 * (`TownVehicles.getExhaust()`), une tête passe la façade des associés quand on clique sur leur maison (`touch()`). Le
 * jonglage du vendeur et le salut de la présidente, qui marche et s'assied sur le banc, sont aux gens
 * (`TownPeople.juggle()`, `wave()`), l'embuage des serres au champ (`TownField.fog()`). La foudre ne vise que les gens du
 * bourg (`TownPeople.getHeads()`) : la tête est du décor, et un éclair ne la trouve pas.
 *
 * Un geste suit l'horloge de la page, comme ceux des animaux : un clic l'arme, la première image qui suit le date, et un
 * clic pendant qu'il se joue ne le relance pas. Sous `prefers-reduced-motion`, rien ne bouge et le barbecue ne fume pas.
 * Ce qui est caché ne se clique pas : three lance son rayon sans lire `visible`, `getTargets()` ne rend que ce qui se voit.
 *
 * Les modèles prennent les matières du cache du bourg. La fumée et les lettres tondues ont les leurs,
 * rendues par `dispose()` ; toutes les géométries sont dans la scène, que `TownScene.close()` parcourt pour les rendre.
 */
class TownDecor {

	// La taille de ce qui se tient à côté des gens et des animaux, la leur
	static SCALE = TownPeople.SCALE;

	// Les lettres tondues dans l'herbe, celles de la maquette du bourg : la hauteur d'une majuscule et l'écart d'une ligne au
	// bout de ce qu'elle suit, en mètres, et de combien le voile noir des lettres fonce l'herbe. Le voile suit ainsi l'herbe
	// de chaque saison et l'ombre qui passe dessus
	static LETTERS = 4.2;
	static LETTERS_GAP = 6;
	static MOWN = .3;

	// Le voile se pose 2 cm au-dessus de la terre (`TownRoads.HEIGHT`), dont des lettres tondues peuvent croiser les chemins
	static LETTERS_HEIGHT = TownRoads.HEIGHT + .02;

	// Les lettres de la maquette, et leur dessin sur le canevas : la taille de la ligne en pixels. L'adresse, seule à s'y
	// écrire, reste sous les 2 048 pixels de large que toute carte graphique accepte
	static FONT = 'system-ui, -apple-system, "Segoe UI", sans-serif';
	static FONT_SIZE = 150;

	// L'adresse du site, au bout du socle de la trésorerie, sur sa ligne médiane
	static ADDRESS = 'ouvretaferme.org';

	// L'enseigne du fond, celle de la maquette (`monde.js`) : le nom de la structure en capitales plantées au nord du quai des
	// achats, face à la vue de départ, à la façon de celles d'Hollywood. Sa place `[x, z]`, la hauteur d'une lettre et la plus
	// grande longueur du nom, en mètres. La maquette n'a pas de borne : un nom long y passerait le cadre, ici ses lettres
	// rapetissent pour tenir dans la longueur
	static SIGN = { at: [5, -205], letters: 6, length: 130 };

	// Le dessin d'une lettre, en mètres d'une lettre de 6 m ramenée ensuite à sa hauteur : sa largeur et sa hauteur, l'épaisseur
	// du trait et de la plaque, le pas d'une lettre à la suivante, la garde au sol, et le côté et l'écart au dos de la plaque
	// d'un piquet
	static GLYPH = { width: 4, height: 6, stroke: .9, depth: .4, step: 5.1, foot: 1.6, stake: .24, behind: .22 };

	// Les couleurs de la maquette : les plaques blanches, les piquets de tôle sombre
	static SIGN_COLORS = { plate: '#f6f3ea', stake: '#6f7a80' };

	// Le bas des lettres que ni une étiquette ni une bulle ne couvrent, en part de la hauteur de l'enseigne : au-dessus de leurs
	// pieds, comme dans la maquette (`main.js`)
	static SIGN_FEET = .35;

	// Les barres de chaque signe de l'enseigne, d'axe en axe, `[x0, y0, x1, y1]` dans le dessin de `GLYPH`, et `feet`, où une
	// lettre touche ses piquets, `[x, hauteur du contact]`, un piquet au milieu sous la barre du bas pour celles qui n'y sont
	// pas : ceux de la maquette (`modeles/enseigne.js`). Un signe absent se lit comme une espace
	static GLYPHS = (() => {

		const { width: W, height: H, stroke: S } = TownDecor.GLYPH;
		const [A, B, C, LOW, HIGH, MID] = [S / 2, W - S / 2, W / 2, S / 2, H - S / 2, H / 2];

		const LEFT = [A, 0, A, H];
		const RIGHT = [B, 0, B, H];
		const TOP = [S, HIGH, W - S, HIGH];
		const BOTTOM = [S, LOW, W - S, LOW];
		const BAR = [S, MID, W - S, MID];
		const O = [LEFT, RIGHT, BOTTOM, TOP];
		const FIVE = [[0, HIGH, W, HIGH], [A, MID, A, H - S], BAR, [B, S, B, MID], [0, LOW, W, LOW]];

		const bars = {
			A: [[A, 0, C, H], [B, 0, C, H], [1.2, 2, W - 1.2, 2]],
			B: [LEFT, [S, HIGH, W - 1.2, HIGH], [S, MID, W - S, MID], [S, LOW, W - S, LOW], [B - .3, MID + A, B - .3, H - .5], [B, .5, B, MID - A]],
			C: [LEFT, [S, HIGH, W, HIGH], [S, LOW, W, LOW]],
			// La panse est une pointe, deux pans qui se rejoignent à mi-hauteur : à angles droits, le D se lit comme un O
			D: [LEFT, [S, HIGH, 2, HIGH], [S, LOW, 2, LOW], [1.9, HIGH, B, MID + .2], [1.9, LOW, B, MID - .2]],
			E: [LEFT, [S, HIGH, W, HIGH], [S, MID, W - 1, MID], [S, LOW, W, LOW]],
			F: [LEFT, [S, HIGH, W, HIGH], [S, MID, W - 1, MID]],
			G: [LEFT, [S, HIGH, W, HIGH], BOTTOM, [B, 0, B, MID], [2, MID, W - S, MID]],
			H: [LEFT, RIGHT, BAR],
			I: [[C, 0, C, H], [1, HIGH, 3, HIGH], [1, LOW, 3, LOW]],
			J: [RIGHT, BOTTOM, [A, 0, A, 2.2]],
			K: [LEFT, [S, MID, B, H], [1.5, MID, B, 0]],
			L: [LEFT, [S, LOW, W, LOW]],
			M: [LEFT, RIGHT, [A, H - .2, C, 2.4], [B, H - .2, C, 2.4]],
			N: [LEFT, RIGHT, [A, H - .3, B, .3]],
			O,
			P: [LEFT, TOP, BAR, [B, MID - A, B, H]],
			Q: [...O, [2.3, 1.7, W, -.2]],
			R: [LEFT, TOP, BAR, [B, MID - A, B, H], [1.7, MID, B, 0]],
			S: FIVE,
			T: [[0, HIGH, W, HIGH], [C, 0, C, H - S]],
			U: [LEFT, RIGHT, BOTTOM],
			V: [[A, H, C, .3], [B, H, C, .3]],
			W: [LEFT, RIGHT, [A, .2, C, 3.6], [B, .2, C, 3.6]],
			X: [[A, 0, B, H], [A, H, B, 0]],
			Y: [[A, H, C, MID], [B, H, C, MID], [C, 0, C, MID]],
			Z: [[0, HIGH, W, HIGH], [0, LOW, W, LOW], [B, H - S, A, S]],
			0: O,
			1: [[C, 0, C, H], [1, 4.5, C, H - .2]],
			2: [[0, HIGH, W, HIGH], [B, MID, B, H - S], BAR, [A, S, A, MID], [0, LOW, W, LOW]],
			3: [RIGHT, [0, HIGH, W - S, HIGH], [1, MID, W - S, MID], [0, LOW, W - S, LOW]],
			4: [RIGHT, [A, MID, A, H], BAR],
			5: FIVE,
			6: [LEFT, [S, HIGH, W, HIGH], BAR, BOTTOM, [B, 0, B, MID]],
			7: [[0, HIGH, W, HIGH], [B, H - S, 1.5, 0]],
			8: [...O, BAR],
			9: [RIGHT, TOP, BAR, [A, MID, A, H], [0, LOW, W - S, LOW]],
			'-': [[.8, MID, W - .8, MID]],
			"'": [[C, 4.3, C, H]]
		};

		const TWO = [[A, 0], [B, 0]];
		const ONE = [[A, 0]];

		const feet = { A: TWO, H: TWO, M: TWO, N: TWO, R: TWO, W: TWO, X: TWO, K: TWO, F: ONE, P: ONE, 4: [[B, 0]], 7: [[1.5, 0]], '-': [[C, MID - S / 2]], "'": [[C, 4.3]] };

		return { bars, feet };

	})();

	// Ce que le décor lit dans les modèles de la cuisson du bourg : les os qu'il fait tourner et les ancres où il pose.
	// PlaceSentinel les tient face à la cuisson. Les places de la table et le poste du barbecue sont ceux des équipiers à la
	// fête des salaires (`TownPeople.PARTY`)
	static NAMES = {
		barbecue: { bones: [], anchors: ['fumee', 'poste'] },
		'table-pique-nique': { bones: [], anchors: ['place1', 'place2', 'place3', 'place4', 'appareil'] },
		'appareil-photo': { bones: [], anchors: ['objectif'] },
		'bonhomme-neige': { bones: ['chapeau'], anchors: [] },
		cabas: { bones: ['legumes'], anchors: [] }
	};

	// La brouette, de la paire commune, et l'ancre de la roue sur laquelle elle penche. PlaceSentinel la tient aussi
	static BARROW = { model: 'brouette', anchor: 'roue' };

	// La personne qui se penche à la fenêtre des associés, de la paire commune : une silhouette dont aucun poste n'est à moins
	// de 40 m de leur maison, la règle de `TownPeople.CAST`, car plus près l'œil la rapprocherait des deux associés qui se
	// tiennent devant. PlaceSentinel la tient aussi
	static PEEKER = { model: 'paysan-b' };

	// Ce qui se pose, par modèle : sa place `[x, z]` et son cap, en mètres et en radians, dans le repère du modèle du lieu
	// `place` (`TownPeople.getPoint()`), qui l'emmène s'il bouge. `y` est la hauteur en mètres du plateau, `shadow` dit s'il
	// porte l'ombre et `receive` s'il reçoit celle des autres, comme `shadow` à défaut. `scale` est la taille : `SCALE` pour
	// ce qui se tient à côté des gens et prend leur taille, et le cabas grossi de moitié pour se lire au bout de l'étal depuis
	// la vue de départ, comme dans la maquette
	static SPOTS = {
		// Debout sur le grand mur du dépôt qui tourne le dos à la place, à la place de la maquette (`monde.js`), à la taille du
		// bâtiment. Il se pose sur le nu du mur, à z −6,6 du modèle `depot`, comme dans la maquette, et non au bord de
		// l'avant-toit qui déborde jusqu'à −6,85 : c'est le modèle qui s'en décolle, de 2 cm pour la frappe et de 3 cm pour la
		// bombe, qui passe par-dessus. Il ne porte pas d'ombre mais reçoit celle du dépôt, comme dans la maquette : la peinture
		// prend le jour du mur qui la porte, sans quoi elle luirait sur un mur à l'ombre
		graffiti: { place: 'suppliers', at: [-2.1, -6.6], turn: Math.PI, y: 4.2, scale: 1.4, shadow: false, receive: true },
		// À l'est du palais de l'État, au nord de son sentier, le dos au palais, à la place de la maquette (`monde.js`)
		banc: { place: 'state', at: [1, 15], turn: 0, y: 0, scale: TownDecor.SCALE, shadow: true },
		// Le pique-nique des salaires, dans leur clairière : il se voit depuis la vue de départ, que le palais de l'État cachait à
		// la place d'avant, plein nord de lui. La maquette (`monde.js`) le pose au centre de la clairière, où le bout est de la
		// table touchait presque le socle de la pile des pièces, qui ne bouge pas. La tablée en recule d'un bloc, table, barbecue
		// et convives ensemble : 3,75 m vers l'ouest et 2 m vers le sud, tournée de 0,25 rad, ce qui écarte de la pile la place
		// debout du bout est. Entre le socle de la pile la plus haute et le convive le plus proche reste la largeur du plateau ;
		// plus à l'ouest, un convive passerait derrière le palais de l'État (`People::testTableShowsFromTheStartView()`), et plus
		// au sud, la tablée irait au houppier de l'arbre de l'ouest ou à la rue du champ réel
		// (`Trees::testPicnicStandsOffThePileInItsClearing()`). Le barbecue est là où la maquette le pose dans le repère de la
		// table, 1,75 m plus loin, soit à 7,1 m de son milieu : à sa place, sa cuve mordait le bout ouest de la table et de ses
		// bancs, cuits plus grands que dans la maquette, et il en reste à 0,9 m. Ils ne se posent qu'au milieu du parc, avec un
		// plan, comme sur la maquette : à l'entrée du champ dessiné, ils tomberaient sur ses planches (`getSpots()`)
		'table-pique-nique': { place: 'staff', at: [-3.75, 2], turn: .6, y: 0, scale: TownDecor.SCALE, shadow: true },
		barbecue: { place: 'staff', at: [-8.36, 7.41], turn: 2.8, y: 0, scale: TownDecor.SCALE, shadow: true },
		// Le bonhomme, d'un dixième plus grand que les gens, comme dans la maquette (1,7 contre leurs 1,55, `scenettes.js`)
		'bonhomme-neige': { place: 'staff', at: [-8.36, 7.41], turn: 2.8, y: 0, scale: TownDecor.SCALE * 1.7 / 1.55, shadow: true },
		// Au sol, au bout est de l'étal des clients
		cabas: { place: 'customers', at: [4.1, 4], turn: -.3, y: 0, scale: 1.5, shadow: true }
	};

	// L'appareil photo, posé sur l'ancre `appareil` de la table, dont il suit la place et le cap. Il est grossi de `scale`
	// fois l'échelle de la table, la plus grande qui le garde plus petit que le plat de la nappe, et se vise par une cible
	// plus large que lui (`TownPhoto.AIM`). Il se tourne de `turn` sur la table, de trois quarts vers la vue de départ, où
	// l'objectif et le flash se lisent
	static PHOTO_CAMERA = { model: 'appareil-photo', anchor: 'appareil', scale: 2.5, turn: -.9 };

	// La brouette, au pied du dépôt, au sud-est de sa porte, hors de l'aire où l'attelage fait demi-tour et du trajet du
	// camion qui rentre au rideau par la rue du nord (`TownVehicles.ROUTES.truck`)
	static BARROW_SPOT = { place: 'suppliers', at: [9.6, 7.5], turn: 2.4 };

	// Les bottes de paille, couchées en quinconce à l'ouest du coin sud-ouest du champ dessiné, sur deux rangs de trois : la
	// première à `from` mètres de son bord ouest, chacune `step` plus à l'ouest, à un tirage près de `jitter`, une sur deux
	// `stagger` plus au sud, le rang nord à `north` mètres au nord de son bord sud, chacune tournée d'un tirage de `turn`
	// radians au plus. La maquette (`monde.js`) les couche au sud du champ, où passe ici la rue du sud quand les ventes
	// ont des tas (`TownRoads.getParts()`), et le palais de l'État au-delà. Elle les écarte de 4,6 m : six bottes à ce pas,
	// parties du champ, passeraient le bord ouest du plateau (`TownScene.PLATEAU`), d'où `step`. Les tirages suivent la
	// graine `seed`, pour qu'un rechargement repose les bottes où elles étaient
	static BALES = { model: 'botte-paille', count: 6, from: 3, step: 2.6, jitter: 1, north: 6, stagger: 3.2, turn: 3, seed: 37 };

	// La fenêtre de l'étage des associés où passe la tête : depuis l'ancre `seuil` de leur maison, en mètres du modèle, le
	// décalage jusqu'au pied de la façade sous la fenêtre, et la hauteur où passe le milieu de la tête, dans le haut de la
	// vitre. Plus bas, l'écharpe dépasse sous l'appui
	static WINDOW = { place: 'associates', anchor: 'seuil', shift: [0, -3.07], height: 6.2 };

	// La tête : de combien la personne penche par la fenêtre, en radians, et la profondeur, en mètres du plateau, où son pied
	// se tient derrière la façade, rentrée puis sortie. Le pied reste loin dans la maison et seule la penche porte la tête
	// dehors : la tête et l'écharpe passent la vitre, le corps reste derrière le mur, et le visage se tourne vers la caméra,
	// qui la voit de haut
	static LEAN = .45;
	static INSIDE = [2.5, .95];

	// La durée de chaque geste, en secondes
	static LENGTHS = {
		hat: 1.6,
		puff: 1.8,
		peek: 3.4,
		tilt: 1.2,
		hop: .9,
		flag: 3.6
	};

	// Ce que le drapeau de l'État descend au clic sur le palais, en mètres du modèle : le bas de l'étoffe touche alors le
	// toit, comme dans la maquette (`scenettes.js`)
	static FLAG_DROP = 1.6;

	// Le sursaut du tracteur cliqué, en secondes, comme dans la maquette (`scenettes.js`)
	static JOLT = 1.1;

	// Les fumées de la maquette (`saisons.js`), des bouffées à facettes qui grossissent en montant puis se dissolvent : celle
	// du barbecue, un filet qui monte à hauteur d'homme, et celle du pot du tracteur quand il roule. Pour chacune, ses
	// bouffées en vol à la fois, leur rythme, en tours par seconde, ce qu'elles dérivent et montent sur un tour, en mètres.
	// Celle du pot se lisait, grise et de la taille d'une tête, comme quelqu'un dans la cabine : son rayon gagne `size` sur
	// `PUFF_FLOOR` puis y redescend, et sa teinte passe au-delà du blanc de `gain`, qui éclaire son côté à l'ombre.
	// Elle monte avant de dériver, et son rayon, presque nul sur le pot, ne rattrape jamais ce qu'elle a monté : elle reste
	// au-dessus du toit de la cabine, à la hauteur du pot
	static BARBECUE = { count: 4, pace: .45, drift: 1.1, rise: 3.4 };
	static EXHAUST = { count: 4, pace: 2, drift: 1.2, rise: 1.6, size: .22, gain: 1.5 };

	// Le plus petit rayon d'une bouffée : une échelle nulle n'a pas d'orientation
	static PUFF_FLOOR = .02;

	// La vitesse au-dessus de laquelle le tracteur fume, en mètres par seconde de l'histoire : les 0,5 m/s de la maquette,
	// dont le mois dure 10 s, sur le mois de 20 s du bourg (`TownScene.MONTH`)
	static ROLLING = .25;

	// Un clic sur le tracteur lui fait lâcher trois bouffées sombres, l'une après l'autre, celles de la maquette
	// (`scenettes.js`) : l'écart entre deux départs et la vie d'une bouffée, en secondes, son rayon au départ et ce qu'il
	// gagne, puis ce qu'elle monte, en mètres par seconde
	static PUFFS = 3;
	static PUFF_GAP = .25;
	static PUFF_LIFE = 1.3;
	static PUFF_SIZE = [.3, .72];
	static PUFF_RISE = 3.4;
	static SMOKE_COLORS = ['#ffffff', '#5d6367'];

	// La part de neige au-delà de laquelle le bonhomme remplace le barbecue, le seuil de la maquette
	// (`scenettes.js`)
	static SNOW_SHOWN = .5;

	/**
	 * Les entrées de `SPOTS` qui se posent, selon que le bourg montre le champ dessiné (`drawnField`) : sans le pique-nique
	 * des salaires quand il le montre.
	 */
	static getSpots(drawnField) {
		return Object.fromEntries(Object.entries(TownDecor.SPOTS).filter(([, spot]) => drawnField === false || spot.place !== TownPlaces.STAFF));
	}

	/**
	 * La place `[x, z]` et le cap d'une entrée de `SPOTS` ou de `BARROW_SPOT`, en mètres et en radians du plateau. Le lieu
	 * des salaires suit le champ, que `drawnField` dit dessiné ou non (`TownScene.getStaff()`).
	 */
	static getSpot({ place, at, turn }, drawnField) {

		const spot = TownScene.getPlaces(drawnField)[place];

		return [...TownPeople.getPoint(spot, at), spot.turn + turn];

	}

	/**
	 * Le milieu de la table et du barbecue, avec un plan : le centre du sol qui ouvre les salaires sous la fête
	 * (`TownScene.STAFF.feast`).
	 */
	static getFeast() {

		const [tableX, tableZ] = TownDecor.getSpot(TownDecor.SPOTS['table-pique-nique'], false);
		const [grillX, grillZ] = TownDecor.getSpot(TownDecor.SPOTS.barbecue, false);

		return [(tableX + grillX) / 2, (tableZ + grillZ) / 2];

	}

	/**
	 * Les bottes de paille `[x, z, cap]` en mètres et en radians du plateau, à l'ouest de `fieldBox`, l'emprise du champ dessiné
	 * `[ouest, nord, est, sud]` (`TownField.getDrawnBox()`) : aucune quand le bourg ne le montre pas (`fieldBox` null), comme
	 * la maquette n'en pose qu'à une structure qui produit.
	 */
	static getBales(fieldBox) {

		if(fieldBox === null) {
			return [];
		}

		const { count, from, step, jitter, north, stagger, turn, seed } = TownDecor.BALES;
		const [west, , , south] = fieldBox;
		const draw = MapSceneCrops.random(seed);

		return Array.from({ length: count }, (_, index) => [west - from - index * step - draw() * jitter, south - north + (index % 2) * stagger, draw() * turn]);

	}

	/**
	 * `build` monte un modèle de la paire du bourg, `material` rend la matière d'une couleur et `ramp` les marches du toon.
	 * `name` est le nom de la structure, écrit sur l'enseigne. `vehicles` et `treasury` sont les véhicules et le ruban de la
	 * trésorerie du bourg, dont le décor ne lit qu'une place, et le tracteur, dont il change la taille quand il le fait
	 * tressauter. `drawnField` dit si le bourg montre le champ dessiné, sans pique-nique alors (`getSpots()`). `moving` dit
	 * si le décor bouge (faux sous `prefers-reduced-motion`). `flag` est le pivot du drapeau du palais de l'État
	 * (`TownPlaces.WIND`), null sans lui. `fieldBox` est l'emprise du champ dessiné, au bord de laquelle se couchent les
	 * bottes de paille (`getBales()`), null sans lui.
	 * `team` est le nombre des membres de l'équipe attablée, sans qui l'appareil photo n'a personne à prendre.
	 */
	constructor(THREE, { build, anchors, material, ramp, name, vehicles, treasury, drawnField, moving, flag = null, fieldBox = null, team = 0 }) {

		this.THREE = THREE;
		this.build = build;
		this.material = material;
		this.vehicles = vehicles;
		this.drawnField = drawnField;
		this.picnic = (drawnField === false);
		this.flag = (flag === null) ? null : { pivot: flag, y: flag.position.y };
		this.moving = moving;

		this.root = new THREE.Group();
		this.targets = [];

		this.started = Object.fromEntries(Object.keys(TownDecor.LENGTHS).map(gesture => [gesture, -Infinity]));
		this.armed = new Set();

		this.point = new THREE.Vector3();
		this.matrix = new THREE.Matrix4();
		this.euler = new THREE.Euler();
		this.color = new THREE.Color();

		this.models = {};

		for(const [slug, spot] of Object.entries(TownDecor.getSpots(drawnField))) {
			this.models[slug] = this.pose(slug, spot);
		}

		if(this.picnic) {
			this.target(this.models['bonhomme-neige'].root, 'hat');
		}

		this.target(this.models.cabas.root, 'hop');

		this.drawBales(TownDecor.getBales(fieldBox));

		this.sign = this.drawSign(name);

		const addressWest = Math.max(...treasury.getCorners().map(([x]) => x)) + TownDecor.LETTERS_GAP;
		const addressAt = [addressWest, treasury.ribbon];

		this.address = this.drawLetters(TownDecor.ADDRESS, addressAt, TownDecor.LETTERS);
		this.ramp = ramp;

		// La fenêtre des associés, que les ancres ne placent qu'ici, et la personne qui s'y penche, qui n'arrive qu'avec la
		// fabrique des personnages (`lookOut()`)
		this.window = TownDecor.getWindow(anchors);
		this.head = null;

		this.smoke = new THREE.MeshToonMaterial({ color: '#ffffff', gradientMap: ramp });
		this.puffs = this.instances(new THREE.IcosahedronGeometry(1, 0), this.smoke, TownDecor.BARBECUE.count + TownDecor.EXHAUST.count + TownDecor.PUFFS);

		this.barrow = null;

		// L'emprise de la table sur le plateau : `setFromObject()` ne recalcule que la matrice de son objet, celle de ses
		// parents se recalcule d'abord
		this.tableCorners = null;

		if(this.picnic) {
			const table = this.models['table-pique-nique'].root;
			table.updateWorldMatrix(true, false);
			const { min, max } = new THREE.Box3().setFromObject(table);
			this.tableCorners = TownScene.getBox(min.x, max.x, min.z, max.z, max.y);
		}

		// L'appareil se pose après l'emprise de la table, qu'il ne change pas : il tient sur la nappe
		this.photoCamera = (this.picnic && team > 0) ? this.placePhotoCamera() : null;

		this.update(0, null, 0);

	}

	/**
	 * Pose la brouette, dont le modèle est dans la paire commune, qui n'arrive qu'après la première image : jusque-là, elle ne
	 * se clique pas. Elle penche sur sa roue, dans un groupe posé sur l'ancre de celle-ci.
	 */
	mount(sceneBuildModel, pair) {

		const { model, anchor } = TownDecor.BARROW;

		if(Object.hasOwn(pair.index.models, model) === false) {
			return;
		}

		const barrow = TownAnimals.assemble(this.THREE, this.material, sceneBuildModel(this.THREE, pair, model), color => color, true);
		const wheel = barrow.anchors[anchor];
		const tilt = new this.THREE.Group();

		tilt.position.set(...wheel);
		barrow.root.position.set(-wheel[0], -wheel[1], -wheel[2]);
		tilt.add(barrow.root);

		const [x, z, turn] = TownDecor.getSpot(TownDecor.BARROW_SPOT, this.drawnField);
		const holder = new this.THREE.Group();

		holder.scale.setScalar(TownDecor.SCALE);
		holder.position.set(x, 0, z);
		holder.rotation.y = turn;
		holder.add(tilt);

		this.root.add(holder);
		this.target(holder, 'tilt');

		this.barrow = { root: holder, tilt };

	}

	getTargets() {
		return this.targets.filter(target => target.visible);
	}

	/**
	 * Pose l'appareil photo sur la nappe, enfant de la table (`PHOTO_CAMERA`), et le rend avec l'ancre de son objectif, en mètres
	 * de son modèle. Son clic est à la photo (`TownPhoto`), qui y pose son geste : la scène le lit dans `targets`, comme
	 * ceux du décor.
	 */
	placePhotoCamera() {

		const { model, anchor, scale, turn } = TownDecor.PHOTO_CAMERA;
		const table = this.models['table-pique-nique'];
		const built = this.build(model);
		const placed = TownAnimals.assemble(this.THREE, this.material, built, color => color, true);

		placed.root.scale.setScalar(scale);
		placed.root.position.set(...table.anchors[anchor]);
		placed.root.rotation.y = turn;

		table.root.add(placed.root);
		this.targets.push(placed.root);

		return { root: placed.root, lens: built.anchors.objectif };

	}

	/**
	 * Arme le geste `gesture`, que l'image suivante date. Sous `prefers-reduced-motion`, rien ne s'arme.
	 */
	arm(gesture) {

		if(this.moving) {
			this.armed.add(gesture);
		}

	}

	/**
	 * Un lieu cliqué, dans la scène ou par son étiquette : la maison des associés montre une tête à sa fenêtre, le palais
	 * de l'État met son drapeau en berne puis le hisse.
	 */
	touch(place) {

		if(place === TownPlaces.ASSOCIATES) {
			this.arm('peek');
		}

		if(place === TownPlaces.STATE) {
			this.arm('flag');
		}

	}

	/**
	 * Le décor à l'instant `now` de l'horloge de la page, en millisecondes, au jour montré `date` ('AAAA-MM-JJ', null avant
	 * la première image), celui que `TownSeason` a calculé pour cette image, et à l'instant `time` de l'exercice, où roule le
	 * tracteur.
	 */
	update(now, date, time) {

		const seconds = now / 1000;

		for(const gesture of this.armed) {
			if(seconds - this.started[gesture] > TownDecor.LENGTHS[gesture]) {
				this.started[gesture] = seconds;
			}
		}

		this.armed.clear();

		this.updateSeason(date);

		// Un geste jamais joué a un âge infini, dont le sinus n'est pas un nombre et qu'aucun facteur nul ne rattrape : l'âge
		// s'arrête une seconde après la fin du geste, où chaque scénette est revenue au repos
		const age = gesture => Math.min(seconds - this.started[gesture], TownDecor.LENGTHS[gesture] + 1);

		this.updateHat(age('hat'));
		this.updateHop(age('hop'));
		this.updateFlag(age('flag'));
		this.updateTilt(age('tilt'));
		this.updatePeek(age('peek'));
		this.updateSmoke(seconds, age('puff'), time);

	}

	/**
	 * L'hiver montre le bonhomme de neige et cache le barbecue, dont la fumée s'arrête, dès que la neige tient à moitié.
	 * Avant la première image, le barbecue est là. Sans pique-nique, ni l'un ni l'autre.
	 */
	updateSeason(date) {

		if(this.picnic) {
			const snowed = TownDecor.isSnowed(date);
			this.show('barbecue', snowed === false);
			this.show('bonhomme-neige', snowed);
		}

	}

	/**
	 * Si le bonhomme de neige tient la place du barbecue à la date `date` de la scène, que celui qui grille lit aussi
	 * (`TownPeople.stepAside()`). Avant la première image, `date` est null, et le barbecue est là.
	 */
	static isSnowed(date) {
		return (date !== null && TownSeason.getSnow(date) > TownDecor.SNOW_SHOWN);
	}

	show(slug, visible) {
		this.models[slug].root.visible = visible;
	}

	// Le bonhomme soulève son chapeau, l'incline et le repose
	updateHat(age) {

		if(this.picnic === false) {
			return;
		}

		const snowman = this.models['bonhomme-neige'];
		const share = TownAnimals.bump(age, TownDecor.LENGTHS.hat, .4, .5);

		snowman.bones.chapeau.position.y = snowman.pivots.chapeau[1] + .35 * share;
		snowman.bones.chapeau.rotation.z = .5 * share;

	}

	// Le poireau et la salade sautent dans le panier, de moins en moins haut, en se balançant
	updateHop(age) {

		const { bones, pivots } = this.models.cabas;
		const share = (age < 0 || age > TownDecor.LENGTHS.hop) ? 0 : 1 - age / TownDecor.LENGTHS.hop;

		bones.legumes.position.y = pivots.legumes[1] + .7 * Math.abs(Math.sin(age * 11)) * share;
		bones.legumes.rotation.z = .3 * Math.sin(age * 17) * share;

	}

	// Le drapeau de l'État descend le long de son mât, puis remonte
	updateFlag(age) {

		if(this.flag !== null) {
			this.flag.pivot.position.y = this.flag.y - TownDecor.FLAG_DROP * TownAnimals.bump(age, TownDecor.LENGTHS.flag, 1, 1.6);
		}

	}

	// La brouette penche sur sa roue, les poignées en l'air, et retombe
	updateTilt(age) {

		if(this.barrow !== null) {
			this.barrow.tilt.rotation.x = .35 * TownAnimals.bump(age, TownDecor.LENGTHS.tilt, .35, .6);
		}

	}

	/**
	 * La tête passe la fenêtre des associés, regarde à gauche puis à droite, et rentre. Rentrée, la personne est cachée :
	 * personne ne la voit derrière la façade, et ses triangles ne se dessinent pas le reste de l'année.
	 */
	updatePeek(age) {

		if(this.head === null) {
			return;
		}

		const share = TownAnimals.bump(age, TownDecor.LENGTHS.peek, .4, .5);
		const { root, bones, x, z, y, turn, scale } = this.head;
		const [inside, outside] = TownDecor.INSIDE;
		const depth = inside + (outside - inside) * share;

		// Elle glisse le long de la façade en regardant de chaque côté, d'un demi-mètre du modèle de la maison
		const aside = .5 * scale * Math.sin(age * 2.4) * share;

		root.visible = (share > 0);
		root.position.set(x - depth * Math.sin(turn) + aside * Math.cos(turn), y, z - depth * Math.cos(turn) - aside * Math.sin(turn));
		root.rotation.x = TownDecor.LEAN * share;
		bones.tete.rotation.y = .7 * Math.sin(age * 2.4) * share;

	}

	/**
	 * La fumée du barbecue, qui monte en continu, celle du pot du tracteur tant qu'il roule, puis les bouffées d'un clic sur
	 * lui, l'une après l'autre. Les deux premières suivent l'horloge de la page, comme la maquette, et la vitesse du tracteur
	 * l'instant `time` de l'exercice.
	 */
	updateSmoke(seconds, age, time) {

		let index = 0;

		if(this.moving && this.picnic && this.models.barbecue.root.visible) {

			const barbecue = this.models.barbecue.root;
			const { count, pace, drift, rise } = TownDecor.BARBECUE;

			// La maquette lève la fumée du pied du barbecue, à la hauteur de son ancre
			const height = barbecue.localToWorld(this.point.set(...this.models.barbecue.anchors.fumee)).y;
			const { x, z } = barbecue.getWorldPosition(this.point);

			for(let i = 0; i < count; i++) {

				const share = TownDecor.mod(seconds * pace + i / count, 1);
				const size = (.16 + .34 * share) * (1 - MapScene.smooth(.7, 1, share));

				this.euler.set(seconds * .6 + i, seconds * .4, 0);
				this.puff(index++, x + share * drift + .15 * Math.sin(seconds * 1.7 + i * 2), height + share * rise, z + .15 * Math.sin(seconds * 1.3 + i), size, 0, this.euler);

			}

		}

		const rolling = this.moving ? this.vehicles.getRolling(time) : null;

		if(rolling !== null && rolling[0] > TownDecor.ROLLING) {

			const [, yaw] = rolling;
			const { count, pace, drift, rise, size, gain } = TownDecor.EXHAUST;
			const { x, y, z } = this.vehicles.getExhaust(this.point);

			// Vers l'arrière du tracteur, quel que soit son sens
			const [backX, backZ] = [-Math.cos(yaw), Math.sin(yaw)];

			for(let i = 0; i < count; i++) {

				const share = TownDecor.mod(seconds * pace + i / count, 1);

				this.puff(index++, x + backX * share * share * drift, y + share * rise, z + backZ * share * share * drift, TownDecor.PUFF_FLOOR + size * 4 * share * (1 - share), 0, null, gain);

			}

		}

		this.jolt(age);

		const exhaust = (age >= 0 && age <= TownDecor.LENGTHS.puff) ? this.vehicles.getExhaust(this.point) : null;

		if(exhaust !== null) {

			const [size, growth] = TownDecor.PUFF_SIZE;

			for(let i = 0; i < TownDecor.PUFFS; i++) {

				const own = age - i * TownDecor.PUFF_GAP;

				if(own > 0 && own < TownDecor.PUFF_LIFE) {
					this.puff(index++, exhaust.x + .5 * Math.sin(own * 3 + i), exhaust.y + TownDecor.PUFF_RISE * own, exhaust.z, size + growth * own, 1, null);
				}

			}

		}

		this.puffs.count = index;
		this.puffs.instanceMatrix.needsUpdate = true;
		this.puffs.instanceColor.needsUpdate = true;

	}

	/**
	 * Le tracteur cliqué tressaute : il se tasse et se dresse, de moins en moins, sur sa taille, que rien d'autre n'écrit
	 * (son trajet ne pose que sa place et son cap).
	 */
	jolt(age) {

		const [tractor] = this.vehicles.getTargets();

		if(tractor === undefined) {
			return;
		}

		const share = (age >= 0 && age < TownDecor.JOLT) ? Math.abs(Math.sin(age * 14)) * (1 - age / TownDecor.JOLT) : 0;

		const { scale } = tractor.userData;

		tractor.scale.set(scale * (1 - .05 * share), scale * (1 + .18 * share), scale * (1 - .05 * share));

	}

	// Le reste positif de `value` par `length`, pour un tour qui part d'un instant négatif comme d'un autre
	static mod(value, length) {
		return ((value % length) + length) % length;
	}

	/**
	 * Jusqu'où va la fumée du pot du tracteur, en mètres depuis le pot, ses bouffées d'un clic comprises, rayon compris :
	 * `[de côté, au-dessus]`.
	 */
	static getExhaustReach() {

		const { drift, rise, size } = TownDecor.EXHAUST;
		const [puff, growth] = TownDecor.PUFF_SIZE;
		const clicked = puff + growth * TownDecor.PUFF_LIFE;
		const rolling = TownDecor.PUFF_FLOOR + size;

		return [Math.max(drift + rolling, .5 + clicked), Math.max(rise + rolling, TownDecor.PUFF_RISE * TownDecor.PUFF_LIFE + clicked)];

	}

	/**
	 * Une bouffée de fumée, tournée de `euler` quand il est donné, sa teinte multipliée par `gain`.
	 */
	puff(index, x, y, z, size, shade, euler, gain = 1) {

		if(euler === null) {
			this.matrix.makeScale(size, size, size);
		} else {
			this.matrix.makeRotationFromEuler(euler).scale(this.point.set(size, size, size));
		}

		this.matrix.setPosition(x, y, z);
		this.puffs.setMatrixAt(index, this.matrix);
		this.puffs.setColorAt(index, this.color.set(TownDecor.SMOKE_COLORS[shade]).multiplyScalar(gain));

	}

	/**
	 * Arme le geste `gesture` au clic de `object`, que la scène lit dans son lancer de rayon.
	 */
	target(object, gesture) {

		object.userData.gesture = () => this.arm(gesture);
		this.targets.push(object);

	}

	/**
	 * Pose le modèle `slug` de la paire du bourg à sa place.
	 */
	pose(slug, { y, scale, shadow, receive = shadow, ...spot }) {

		const model = this.build(slug);
		const placed = TownAnimals.assemble(this.THREE, this.material, model, color => color, shadow, receive);
		const [x, z, turn] = TownDecor.getSpot(spot, this.drawnField);

		placed.root.scale.setScalar(scale);
		placed.root.position.set(x, y, z);
		placed.root.rotation.y = turn;

		this.root.add(placed.root);

		return { ...placed, pivots: model.pivots ?? {} };

	}

	/**
	 * Tond `text` dans l'herbe, à plat, lisible depuis la vue de départ : les lettres s'écrivent sur un canevas par
	 * `fillText()`, jamais en balisage, et se posent en voile sur deux triangles. `at` est le point `[x, z]` du plateau où la
	 * ligne commence, à mi-hauteur des lettres. `letters` est la hauteur d'une majuscule, en mètres.
	 */
	drawLetters(text, [x, z], letters) {

		const THREE = this.THREE;
		const canvas = document.createElement('canvas');
		const context = canvas.getContext('2d');

		const font = size => '700 '+ size +'px '+ TownDecor.FONT;

		const size = TownDecor.FONT_SIZE;

		context.font = font(size);
		const { width, actualBoundingBoxAscent: ascent, actualBoundingBoxDescent: descent } = context.measureText(text);
		const capital = context.measureText('H').actualBoundingBoxAscent;

		// Une marge d'un pixel autour de l'encre : le filtrage de la texture ne la coupe pas
		canvas.width = Math.ceil(width) + 2;
		canvas.height = Math.ceil(ascent + descent) + 2;

		// Le redimensionnement a effacé les réglages du canevas
		context.font = font(size);
		context.fillStyle = '#ffffff';
		context.fillText(text, 1, 1 + ascent);

		const perPixel = letters / capital;
		const long = canvas.width * perPixel;
		const high = canvas.height * perPixel;

		const texture = new THREE.CanvasTexture(canvas);
		texture.anisotropy = 8;

		const material = new THREE.MeshBasicMaterial({
			color: '#000000',
			alphaMap: texture,
			transparent: true,
			opacity: TownDecor.MOWN,
			depthWrite: false
		});

		// Tourné à plat, le haut des lettres regarde le nord : la caméra de départ, au sud, les lit à l'endroit
		const mesh = new THREE.Mesh(new THREE.PlaneGeometry(long, high).rotateX(-Math.PI / 2), material);

		// Le canevas descend vers le sud : le milieu de l'encre, à mi-hauteur des lettres, tombe sur `z`
		const middle = 1 + (ascent + descent) / 2 - canvas.height / 2;

		const center = z - middle * perPixel;

		mesh.position.set(x + long / 2, TownDecor.LETTERS_HEIGHT, center);

		this.root.add(mesh);

		const [north, south] = [center - high / 2, center + high / 2];

		return { texture, material, corners: [[x, 0, north], [x + long, 0, north], [x, 0, south], [x + long, 0, south]] };

	}

	/**
	 * Plante le nom `name` sur l'enseigne du fond, à sa place (`SIGN`), face au sud, sans porter d'ombre : elle tomberait sur
	 * la prairie loin de tout, et la maquette n'en donne pas (`monde.js`). Rend sa racine et les coins de ses lettres
	 * au-dessus de leurs pieds (`SIGN_FEET`), en mètres du plateau, sans coins quand aucun signe du nom ne s'écrit.
	 */
	drawSign(name) {

		const THREE = this.THREE;
		const root = new THREE.Group();
		const [x, z] = TownDecor.SIGN.at;

		const parts = TownDecor.buildSign(THREE, name, TownDecor.SIGN);

		for(const { color, geometry } of parts) {
			const mesh = new THREE.Mesh(geometry, this.material(color));
			mesh.castShadow = false;
			mesh.receiveShadow = true;
			root.add(mesh);
		}

		root.position.set(x, 0, z);
		this.root.add(root);

		if(parts.length === 0) {
			return { root, corners: [] };
		}

		const box = new THREE.Box3();
		parts.forEach(({ geometry }) => {
			geometry.computeBoundingBox();
			box.union(geometry.boundingBox);
		});

		const corners = [];

		for(const across of [box.min.x, box.max.x]) {
			for(const height of [box.max.y * TownDecor.SIGN_FEET, box.max.y]) {
				for(const depth of [box.min.z, box.max.z]) {
					corners.push([x + across, height, z + depth]);
				}
			}
		}

		return { root, corners };

	}

	/**
	 * L'enseigne du nom `name`, en capitales sans accents, chaque lettre une plaque épaisse sur ses piquets, comme dans la
	 * maquette (`modeles/enseigne.js`) : aucune tout à fait d'aplomb ni à la même hauteur, c'est ce désordre qui les fait lire
	 * comme des panneaux dressés et non comme un texte posé sur l'image. Les lettres font `letters` mètres de haut, et
	 * rapetissent pour que le nom tienne dans `length` mètres. Rend une géométrie à facettes par couleur, `{ color, geometry }`,
	 * la face vers +Z, le sol à y = 0, centrée sur sa longueur.
	 */
	static buildSign(THREE, name, { letters, length }) {

		const { width: W, height: H, stroke: S, depth, step, foot, stake, behind } = TownDecor.GLYPH;
		const { bars, feet } = TownDecor.GLYPHS;

		// NFD ne décompose pas les ligatures, qui s'écrivent donc en deux lettres avant que les accents tombent
		const signs = [...name.replace(/[Œœ]/g, 'OE').replace(/[Ææ]/g, 'AE').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase()];
		const scale = Math.min(letters / H, length / ((signs.length - 1) * step + W));

		const positions = { plate: [], stake: [] };
		const add = (part, geometry) => {
			positions[part].push(...geometry.toNonIndexed().attributes.position.array);
			geometry.dispose();
		};

		// Un piquet : trois pans et un dessus, sans fond puisqu'il est planté, sept triangles au lieu des douze d'une boite
		const post = height => {
			const sides = new THREE.CylinderGeometry(stake, stake, height, 3, 1, true);
			const points = Array.from(sides.toNonIndexed().attributes.position.array);
			sides.dispose();
			for(const k of [0, 2, 1]) {
				points.push(Math.sin(k * Math.PI * 2 / 3) * stake, height / 2, Math.cos(k * Math.PI * 2 / 3) * stake);
			}
			return new THREE.BufferGeometry().setAttribute('position', new THREE.Float32BufferAttribute(points, 3));
		};

		signs.forEach((sign, index) => {

			if(Object.hasOwn(bars, sign) === false) {
				return;
			}

			// Chaque panneau a son écart : un peu plus haut, un peu tourné, un peu penché
			const lift = foot + Math.sin(index * 2.3) * .45;
			const yaw = Math.sin(index * 1.3 + 1) * .09;
			const lean = Math.sin(index * 3.1) * .035;
			const x = (index - (signs.length - 1) / 2) * step;

			const place = geometry => geometry.translate(-W / 2, 0, 0).rotateZ(lean).rotateY(yaw).translate(x, lift, 0).scale(scale, scale, scale);

			for(const [x0, y0, x1, y1] of bars[sign]) {
				const bar = new THREE.BoxGeometry(Math.hypot(x1 - x0, y1 - y0), S, depth).rotateZ(Math.atan2(y1 - y0, x1 - x0)).translate((x0 + x1) / 2, (y0 + y1) / 2, 0);
				add('plate', place(bar));
			}

			// Les piquets, derrière la plaque : du sol au premier contact avec la lettre, où le trait les cache, jamais plus haut
			for(const [x0, y0] of feet[sign] ?? [[W / 2, 0]]) {
				const [top, bottom] = [y0 + S * .45, -lift - .2];
				add('stake', place(post(top - bottom).translate(x0, (top + bottom) / 2, -depth / 2 - behind)));
			}

		});

		return Object.entries(positions)
			.filter(([, values]) => values.length > 0)
			.map(([part, values]) => {
				const geometry = new THREE.BufferGeometry().setAttribute('position', new THREE.Float32BufferAttribute(values, 3));
				geometry.computeVertexNormals();
				return { color: TownDecor.SIGN_COLORS[part], geometry };
			});

	}

	/**
	 * Ce que le cadrage d'ouverture tient des lettres tondues : l'adresse. L'enseigne n'y entre pas, comme dans la maquette
	 * (`main.js`) : elle se tient au fond, au-dessus du quai, là où la vue de départ la montre sans reculer pour elle.
	 */
	getCorners() {
		return this.address.corners;
	}

	/**
	 * Les coins de l'adresse : `TownScene.spread()` en tire la boite qu'elle prend à l'écran, que les tas et les bulles
	 * évitent.
	 */
	getLetterBoxes() {
		return [this.address.corners];
	}

	/**
	 * Les coins de l'enseigne, au-dessus des pieds de ses lettres, où une étiquette cacherait le nom : `TownScene.spread()` en
	 * tire la boite qu'elle prend à l'écran. Aucun quand aucun signe du nom ne s'écrit.
	 */
	getSignCorners() {
		return (this.sign.corners.length === 0) ? [] : [this.sign.corners];
	}

	/**
	 * Les coins de la table des salaires, qu'aucune étiquette ni bulle ne couvre (`TownScene.getProtectedBoxes()`), avec ses
	 * convives (`TownPeople.getGuestCorners()`) : l'emprise de la table et de ses bancs, telle qu'elle est posée. Aucun
	 * quand le bourg montre le champ dessiné, sans pique-nique (`getSpots()`). La table ne bouge pas : son emprise se lit
	 * une fois, à la construction
	 */
	getTableCorners() {
		return (this.tableCorners === null) ? [] : [this.tableCorners];
	}

	/**
	 * La fenêtre des associés, depuis `anchors`, les ancres des modèles de la paire du bourg : le pied de la façade sous la
	 * fenêtre, en mètres du plateau, la hauteur où passe le milieu de la tête, le cap et la taille de la maison. La maison
	 * n'est lue que par ses ancres, sans être construite.
	 */
	static getWindow(anchors) {

		const { place, anchor, shift, height } = TownDecor.WINDOW;
		const spot = TownScene.PLACES[place];
		const [anchorX, , anchorZ] = anchors(spot.model)[anchor];
		const [x, z] = TownPeople.getPoint(spot, [anchorX + shift[0], anchorZ + shift[1]]);

		return { x, z, height: height * spot.scale, turn: spot.turn, scale: spot.scale };

	}

	/**
	 * La personne qui passe la tête à la fenêtre des associés (`PEEKER`), de `pair`, la paire commune, montée par `figure`, la
	 * fabrique des personnages du socle, qui n'arrive qu'avec les gens (`TownScene.populate()`) : avant elle, un clic sur la
	 * maison ne montre personne. Sans ombre et cachée hors du geste, son pied se pose sous la fenêtre, à la hauteur où sa tête
	 * penchée arrive dans le haut de la vitre, sur une matière à elle que `dispose()` rend.
	 */
	lookOut(figure, pair) {

		const { model } = TownDecor.PEEKER;

		if(Object.hasOwn(pair.index.models, model) === false) {
			return;
		}

		const material = new this.THREE.MeshToonMaterial({ vertexColors: true, gradientMap: this.ramp });
		const body = figure.assemble(pair, model, material);
		const { x, z, height, turn, scale } = this.window;

		// Le milieu de la tête, à peu près à mi-chemin de l'os `tete` au sommet du crâne, rabattu par la penche
		const middle = (body.pivots.tete[1] + body.h) / 2 * TownDecor.SCALE * Math.cos(TownDecor.LEAN);

		body.root.scale.setScalar(TownDecor.SCALE);
		body.root.rotation.order = 'YXZ';
		body.root.rotation.y = turn;
		body.root.visible = false;

		this.root.add(body.root);

		this.head = { root: body.root, bones: body.bones, material, x, z, y: height - middle, turn, scale };

	}

	/**
	 * Couche les bottes de paille `bales` (`getBales()`), une instance par botte dans un maillage par couleur du modèle : elles
	 * ne bougent pas et ne se cliquent pas.
	 */
	drawBales(bales) {

		if(bales.length === 0) {
			return;
		}

		for(const part of this.build(TownDecor.BALES.model).parts) {

			const mesh = new this.THREE.InstancedMesh(part.geometry, this.material(part.color), bales.length);
			mesh.castShadow = true;
			mesh.receiveShadow = true;

			bales.forEach(([x, z, turn], index) => mesh.setMatrixAt(index, this.matrix.makeRotationY(turn).setPosition(x, 0, z)));

			this.root.add(mesh);

		}

	}

	instances(geometry, material, count) {

		const mesh = new this.THREE.InstancedMesh(geometry, material, count);

		mesh.castShadow = false;
		mesh.frustumCulled = false;
		mesh.count = 0;

		// La couleur de chaque instance se pose avant la première image, que three lit à sa compilation
		for(let i = 0; i < count; i++) {
			mesh.setColorAt(i, this.color.set('#ffffff'));
		}

		this.root.add(mesh);

		return mesh;

	}

	// Les géométries partent avec la scène, que `TownScene.close()` parcourt
	dispose() {
		this.smoke.dispose();
		if(this.head !== null) {
			this.head.material.dispose();
		}
		this.address.texture.dispose();
		this.address.material.dispose();
	}

}
