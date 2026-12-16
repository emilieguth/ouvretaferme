/**
 * Les arbres du bourg, ses oiseaux et la pomme. Les arbres sont un décor du plan 3D (`MapSceneDecor`) monté sans écran, aux places,
 * essences, tailles et caps du bourg de référence : la même forêt dans tous les bourgs, à la saison de `TownSeason`. Le merle et
 * le rouge-gorge sont ceux du plan (`MapSceneFauna`), sans hérisson. Un fruitier chargé, cliqué, lâche une pomme.
 *
 * Repère d'un plan : x vers l'est, n vers le nord, soit n = -z du bourg.
 */
class TownTrees {

	// Les arbres du bourg de référence, dans l'ordre de son tirage et relevés dans son repère, que SHIFT ramène à celui du bourg :
	// [x, z, essence, cap, phase, hauteur, posé sans plan, posé avec un plan, échelle, coeur, graine]. Le cap est la rotation autour de la
	// verticale, la phase décale le balancement et le retard de saison d'un arbre à l'autre, la hauteur est celle de l'arbre posé,
	// en mètres, l'échelle celle que la référence a tirée pour lui, qui écarte sa volée de feuilles de son tronc, et le coeur la
	// hauteur en mètres du point vers lequel son houppier se rétrécit à l'automne, nulle pour un sapin, qui ne perd rien. La graine
	// est celle que la référence a passée à son modèle, qui fait sa forme : base/scene en cuit la forme (`GRAINES` de son module).
	// Les huit derniers sont le pré planté, que la référence ne pose qu'avec un plan, à la place du champ dessiné. Avec un plan,
	// elle efface les arbres de la route du champ, du tour de la remorque et de sa diagonale. Un arbre dont le tronc tombe dans une
	// emprise du bourg (`getFootprints()`), ou la cime dans un bâtiment, n'est pas posé, et seulement lui : la colonne reprend le
	// contact que mesure `Trees::testEveryRemovalIsAContact()`, qui échoue dès qu'une emprise la contredit
	static TREES = [
		[11.94, -39.73, 'sapin', 5.232, 4.39, 7.218, false, false, 1.137, null, 1],
		[-28.05, -30.35, 'rond', 4.553, 4.06, 7.165, false, false, 1.139, 4.542, 2],
		[3.79, -30.3, 'peuplier', 1.673, 0.07, 7.802, true, true, 1.137, 4.08, 3],
		[34.57, 26.98, 'rond', 5.934, 5.81, 5.435, false, false, 0.897, 3.553, 4],
		[35.07, 44.94, 'peuplier', 4.279, 3.14, 7.783, true, true, 1.092, 4.036, 5],
		[73.07, -53.02, 'rond', 3.826, 3.7, 6.486, true, true, 1.013, 4.18, 6],
		[27, -11.44, 'fruitier', 5.884, 6.11, 4.149, true, true, 0.98, 2.977, 7],
		[-10.19, -53.84, 'rond', 0.231, 4.07, 7.092, true, false, 1.137, 4.65, 8],
		[-19.92, -24.52, 'sapin', 2.876, 3.04, 6.853, false, false, 1.118, null, 9],
		[27.32, -3.34, 'sapin', 2.358, 2.3, 7.137, true, true, 1.085, null, 10],
		[73.71, -5.2, 'rond', 3.064, 1.36, 6.129, true, true, 1.025, 3.934, 11],
		// Reculé de 1,46 m au nord de la place de la référence (z -38,8) : tout son tronc sort de l'aire du virage
		// où le camion rentre par la rue du nord (`TownRoads.PARTS.depot`), et sa cime de la voie de ce camion
		[-27.86, -40.26, 'rond', 1.425, 0.96, 7.035, true, true, 1.107, 4.524, 12],
		[58.77, -49.51, 'rond', 2.919, 4.18, 6.641, true, true, 1.132, 4.398, 14],
		[-33.44, -35.89, 'sapin', 4.484, 5.33, 5.951, false, false, 0.956, null, 15],
		[-13.49, -27.21, 'peuplier', 3.712, 5.5, 7.258, true, true, 1.061, 3.733, 16],
		[74.91, 43.34, 'peuplier', 1.107, 0.31, 6.528, true, true, 0.955, 3.378, 17],
		[-9.33, 48.27, 'peuplier', 1.012, 2.85, 8.453, false, true, 1.154, 4.361, 20],
		[42.4, -29.35, 'sapin', 2.444, 1.89, 6.34, true, true, 0.98, null, 21],
		[51.73, -57.74, 'peuplier', 5.797, 0.67, 6.367, true, true, 0.94, 3.336, 22],
		[1.79, -49.36, 'rond', 1.786, 4.77, 6.269, true, true, 1.048, 4.008, 23],
		[75.56, 49.73, 'sapin', 5.231, 2.34, 6.001, true, true, 0.976, null, 25],
		[-18.43, -53.4, 'rond', 4.255, 4.21, 6.222, true, true, 1.125, 4.198, 26],
		[0.71, -65.02, 'sapin', 0.255, 3.29, 6.72, true, true, 1.03, null, 27],
		[47.98, -64.34, 'rond', 1.745, 2.69, 6.786, true, true, 1.103, 4.36, 29],
		[66.41, -53.53, 'rond', 3.221, 5.78, 5.382, true, true, 0.852, 3.5, 30],
		[-13.46, 35.76, 'peuplier', 0.657, 3.03, 5.853, false, false, 0.898, 3.021, 31],
		[-22.55, -60.2, 'rond', 1.024, 4.88, 6.445, true, true, 1.066, 4.366, 32],
		[75.61, 5.94, 'sapin', 3.301, 1.73, 6.371, true, true, 0.949, null, 33],
		[-3.37, -56.74, 'peuplier', 5.699, 5.19, 6.424, true, true, 0.979, 3.34, 34],
		[-26.84, -51.69, 'peuplier', 3.651, 1.96, 6.249, true, true, 0.851, 3.214, 35],
		[7.27, -62.91, 'rond', 6.184, 1.01, 6.24, true, true, 1.038, 4.301, 36],
		[-15.82, -38.28, 'peuplier', 0.729, 5.2, 6.702, false, false, 1.036, 3.48, 37],
		[-21.83, -34.98, 'rond', 4.916, 5.96, 6.174, false, false, 1.04, 4.092, 38],
		// Déplacé de 4,5 m au nord-est de la place de la référence (x -46,7, z -10,12) : tout son tronc sort de la cour de la ferme
		// (`TownRoads.PARTS.farm`), et sa cime du garage et de la voie du tracteur du champ dessiné
		[-43.7, -13.5, 'fruitier', 0.163, 2.35, 5.332, true, true, 1.189, 3.722, 39],
		[-19.24, 52.64, 'peuplier', 5.801, 0.77, 6.945, true, true, 1.035, 3.592, 40],
		[-3.77, -47.43, 'sapin', 3.009, 0.66, 6.745, true, true, 1.081, null, 41],
		[-30.92, 33.96, 'rond', 5.647, 4.68, 7.356, true, false, 1.187, 4.853, 42],
		[-4.31, -25.14, 'sapin', 0.889, 5.84, 7.358, true, true, 1.136, null, 44],
		[-13.83, 53.94, 'sapin', 2.612, 4.41, 7.693, true, true, 1.134, null, 46],
		[70.49, -59.63, 'rond', 0.03, 4.94, 5.652, true, true, 0.953, 3.86, 47],
		[75.91, 12.85, 'rond', 2.279, 0.62, 4.891, true, true, 0.859, 3.388, 48],
		// Déplacé de 1,2 m au sud-sud-est de la place de la référence (x 34,81, z -14,95) : le mois d'un équipement sans plan, le tracteur
		// passe sur le biais de `TownVehicles.ROUTES.tractor.drawn.fetch` quand sortent les pièces de la concession, et celles qu'il
		// soulève (`TownCoins.getOver()`) entraient dans cette cime
		[35.24, -13.83, 'rond', 5.108, 3.55, 6.235, true, true, 1.036, 4.079, 49],
		[-53.27, 1.31, 'rond', 2.537, 2.35, 6.615, false, false, 1.15, 4.412, 50],
		[-22.4, -47.11, 'rond', 4.844, 5.3, 6.376, false, false, 1.05, 4.142, 52],
		[48.31, -43.26, 'rond', 1.238, 2.84, 7.305, true, true, 1.192, 4.882, 53],
		[58.76, -56.54, 'rond', 3.369, 2.69, 5.872, true, true, 1.016, 3.8, 54],
		[-19.83, 42.33, 'rond', 5.865, 2.94, 7.461, false, true, 1.199, 4.973, 55],
		[-55.97, 7.89, 'rond', 4.983, 5.45, 6.077, true, true, 0.97, 4, 56],
		[-31.24, -59.61, 'rond', 2.166, 0.62, 7.414, true, true, 1.189, 4.805, 57],
		[-9.21, -43.85, 'rond', 1.732, 1.83, 6.31, false, false, 1.062, 4.2, 58],
		[-30.38, -23.14, 'sapin', 3.164, 4.84, 7.693, false, false, 1.186, null, 156],
		[-9.82, -35.5, 'rond', 2.155, 2.94, 5.83, false, false, 0.949, 3.781, 157],
		[8.31, -35.43, 'rond', 2.869, 1.48, 6.471, false, false, 1.123, 4.27, 158],
		[4.95, -39.03, 'rond', 0.503, 3.64, 6.046, true, true, 0.974, 3.888, 159],
		// Déplacé de 1,2 m à l'est-sud-est de la place de la référence (x 36,58, z -22,61) : le tracteur et la caisse d'un équipement,
		// qui contournent la pile des investissements (`TownVehicles.ROUTES.tractor.fetch`), passent entre sa cime et cette pile
		[37.68, -22.14, 'fruitier', 5.861, 4.25, 3.96, true, true, 0.926, 2.864, 160],
		[-24.77, 23.55, 'peuplier', 2.265, 5.8, 5.785, false, false, 0.869, 3.02, 161],
		[-30.89, 26.68, 'rond', 3.758, 4.72, 7.541, false, false, 1.189, 4.95, 162],
		[-14.87, -59.68, 'peuplier', 0.384, 3.95, 6.792, true, false, 1.035, 3.512, 163],
		[6.92, -55.69, 'fruitier', 6.174, 5.84, 4.026, true, true, 0.913, 2.751, 164],
		[67.25, -3.94, 'sapin', 5.99, 3.05, 6.623, true, true, 1.051, null, 165],
		[42, 29, 'fruitier', 3.765, 3.49, 4.15, false, false, 0.971, 2.91, 60],
		[49.4, 29, 'fruitier', 5.831, 3.05, 3.866, true, true, 0.899, 2.686, 61],
		[56.8, 29, 'fruitier', 5.437, 5, 3.611, true, true, 0.832, 2.497, 62],
		[64.2, 29, 'fruitier', 1.86, 3.77, 4.174, true, true, 0.989, 2.968, 63],
		[43.2, 37.6, 'fruitier', 3.465, 4.94, 3.516, true, true, 0.837, 2.5, 64],
		[50.6, 37.6, 'fruitier', 5.053, 4.26, 3.571, true, true, 0.811, 2.557, 65],
		[58, 37.6, 'fruitier', 1.467, 3.79, 3.933, true, true, 0.852, 2.746, 66],
		[65.4, 37.6, 'fruitier', 2.376, 2.82, 3.565, true, true, 0.873, 2.556, 67],
		[42, 46.2, 'fruitier', 5.149, 3.46, 3.722, true, true, 0.858, 2.619, 68],
		[49.4, 46.2, 'fruitier', 0.844, 3.72, 4.158, true, true, 0.929, 2.992, 69],
		[56.8, 46.2, 'fruitier', 2.842, 4.39, 4.003, true, true, 0.845, 2.742, 70],
		[64.2, 46.2, 'fruitier', 3.129, 2.91, 4.013, true, true, 0.865, 2.791, 71],
		[-43.69, 4.62, 'rond', 3.949, 0.04, 6.492, false, true, 1.056, 4.298, 80],
		[-35.9, 1.99, 'fruitier', 1.211, 3.77, 5.37, false, true, 1.132, 3.67, 81],
		[-28.23, 0.59, 'rond', 0.499, 6.04, 5.802, false, true, 0.957, 3.908, 82],
		[-45.84, 12.43, 'fruitier', 1.571, 1.64, 3.978, false, true, 0.925, 2.871, 84],
		[-42.78, 20.46, 'rond', 5.595, 4.39, 6.6, false, false, 1.055, 4.369, 85],
		[-31.72, -5.82, 'rond', 1.001, 5.96, 5.165, false, true, 0.869, 3.386, 87],
		[-49.32, 7.27, 'sapin', 2.067, 0.4, 6.781, false, true, 1.048, null, 88],
		[-40.9, -3.6, 'rond', 1.561, 1.04, 6.337, false, false, 1.059, 4.244, 90]
	];
	static SHIFT = [-1, 9];

	// Le kit du décor qui pose chaque essence, et le modèle qu'il doit tirer de la graine. Le fruitier de référence porte des fruits
	// rouges
	static ESSENCES = {
		rond: ['arbre', 'arbre'],
		sapin: ['arbre', 'arbre.sapin'],
		peuplier: ['arbre', 'arbre.peuplier'],
		fruitier: ['fruitier', 'fruitier.rouge']
	};

	// Le nombre de graines essayées avant de dire qu'un kit ne tire plus l'essence demandée
	static SEEDS = 10000;

	// Le balancement d'un arbre autour de z et de x : l'angle en radians, la pulsation en radians par seconde, et la part de la
	// phase de l'arbre qui le décale de ses voisins
	static SWAY = { z: [.022, 1.3, 1], x: [.016, 1.7, 2] };

	// La volée de l'automne de la référence : le nombre de feuilles, leur largeur et leur hauteur en mètres, la graine de leur tirage,
	// le vert qu'elles prennent avant la teinte du jour, et les mois où elles volent
	static FLIGHT = { count: 360, leaf: [.34, .22], seed: 5, green: '#4d9a4a', months: [9, 11.4] };

	// Le retard d'un arbre à l'autre, en jours : jusqu'à un demi-mois de la référence
	static LATE = Math.ceil(.5 * 365 / 12);

	// Les fruits de la référence se rétrécissent vers le pivot de leur pièce, sur le tronc du fruitier : hauteurs du coeur et du
	// pivot de son modèle, en mètres, dont le rapport ramène le pivot au coeur de chaque arbre
	static FRUIT_PIVOT = { coeur: 3.1, pivot: 2.2 };

	/**
	 * L'année des arbres de la référence pour le décor (`MapSceneDecor.calendar()`), écrite en mois depuis le 1er janvier comme elle :
	 * les feuilles poussent de m 2,3 à 4,2 et tombent de 9,7 à 10,8, le houppier d'un bloc ; les fruits viennent de 6,6 à 7,6 et
	 * tombent de 9,4 à 9,9, sans retard ; la teinte multiplie la feuille ; d'un arbre à l'autre, le retard va jusqu'à un demi-mois et
	 * le virage en prend la moitié. Un mois vaut 365 / 12 jours, et la chute se compte depuis le 1er octobre d'une année de 365
	 * jours, comme le décor. La durée du virage du plan n'entre pas dans une teinte posée. Le houppier de chaque ligne de `rows` fond
	 * vers son coeur, et ses fruits vers leur pivot, que le décor prend sur le tronc.
	 */
	static calendar(rows) {

		const day = m => m * 365 / 12;
		const october = 273;
		const spring = [1.6, 1.5, .7];
		const tint = [[0, spring], [2.3, spring], [4.4, [1, 1, 1]], [9, [1, 1, 1]], [9.35, [5.6, 1.4, .6]], [9.7, [8.5, .42, .4]], [10.9, [6.5, .3, .4]], [11.4, spring], [12, spring]];

		const { coeur, pivot } = TownTrees.FRUIT_PIVOT;

		// Un élément porte l'id de sa ligne (`getPlan()`)
		const crown = e => rows[e.id - 1].coeur;

		return {
			late: TownTrees.LATE,
			grow: { from: day(2.3), days: day(4.2 - 2.3) },
			fall: { from: day(9.7) - october, days: day(10.8 - 9.7), fade: day(10.8 - 9.7) },
			turn: { ...MapSceneDecor.calendar().turn, share: .5 },
			fruit: { from: day(6.6), days: day(7.6 - 6.6), share: 0, fall: { from: day(9.4) - october, days: day(9.9 - 9.4) }, pivot: e => (crown(e) === null) ? null : crown(e) * pivot / coeur },
			tint: tint.map(([m, rgb]) => [day(m), rgb]),
			crown
		};

	}

	// La suite de la référence (`suite()` de son mouvement) : même graine, mêmes tirages, d'où la même volée
	static suite(seed) {

		let s = seed * 9301 + 49297;

		return () => {
			s = (s * 16807) % 2147483647;
			return (s & 0xffffff) / 0x1000000;
		};

	}

	// Les bandes qui tiennent les oiseaux hors du plateau, en mètres : plus profondes que la plus longue place qu'un oiseau prend
	// loin de son arbre
	static FAR = 100;

	// La pomme, en secondes et en mètres : sa durée, la part de sa chute que prend son rebond, ce qu'elle roule vers la caméra
	// de départ, et le temps où elle s'efface
	static APPLE = 3;
	static BOUNCE = .15;
	static ROLL = 1.2;
	static FADE = 1;
	static GRAVITY = 9.81;

	// Le dessus de l'herbe du plateau (`TownScene.drawPlateau()`), où la pomme se pose
	static GRASS = .01;

	// Le centre fictif du plan des arbres (`getPlan()`), en longitude et latitude : son origine est celle du bourg
	static CENTER = [0, 0];

	/**
	 * `models` sont ceux de la paire du bourg, `eye` et `target` la caméra de départ et ce qu'elle regarde. `drawnField` dit si
	 * le bourg montre le champ dessiné, et `fieldBox` est alors son emprise (`TownField.getDrawnBox()`), null sinon. `moving`
	 * est faux sous `prefers-reduced-motion` : ni oiseau, ni pomme, ni balancement, et la volée reste figée.
	 */
	constructor(THREE, { models, ramp, eye, target, drawnField, fieldBox, moving }) {

		this.THREE = THREE;
		this.models = models;
		this.ramp = ramp;
		this.drawnField = drawnField;
		this.fieldBox = fieldBox;
		this.moving = moving;

		// Le sens, au sol, de la caméra de départ : la pomme part du côté qu'elle voit et roule vers elle
		const ground = Math.hypot(eye.x - target.x, eye.z - target.z);
		this.toward = { x: (eye.x - target.x) / ground, n: -(eye.z - target.z) / ground };

		this.root = new THREE.Group();

		// Les oiseaux ont leur matière : celle du décor teint ce que son attribut `season` désigne, que leurs géométries n'ont pas
		this.feathers = new THREE.MeshToonMaterial({ vertexColors: true, gradientMap: ramp });

		this.apple = new THREE.Mesh(new THREE.IcosahedronGeometry(1, 1), new THREE.MeshToonMaterial({ gradientMap: ramp, transparent: true }));
		this.apple.castShadow = true;
		this.apple.visible = false;
		this.root.add(this.apple);

		this.decor = null;
		this.fauna = null;
		this.flight = null;
		this.fruited = [];
		this.sways = [];

		// Les rotations du balancement, refaites à chaque image sans rien allouer
		this.axisX = new THREE.Vector3(1, 0, 0);
		this.axisZ = new THREE.Vector3(0, 0, 1);
		this.tiltX = new THREE.Quaternion();
		this.tiltZ = new THREE.Quaternion();
		this.targets = [];
		this.covers = [];
		this.date = null;
		this.armed = null;
		this.drop = null;

	}

	/**
	 * Ce qu'un arbre et ses oiseaux laissent libre, en polygones `{ name, points }` et en tracés `{ name, points, half }` du plan,
	 * un bâtiment avec sa hauteur : chaque lieu, dessiné ou non, et sa pile. De la charge, seul compte le champ dessiné
	 * (`drawnField`), dont l'emprise `fieldBox` se garde libre, et que le lieu des salaires et les poules suivent.
	 */
	static getFootprints(town, common, drawnField, fieldBox) {

		const footprints = [];
		const plan = ([x, z]) => ({ x, n: -z });
		const point = (name, at, half) => footprints.push({ name, points: [plan(at), plan(at)], half });

		const box = (name, { box: [[x0, , z0], [x1, , z1]] }, [x, z, turn], scale) => footprints.push({
			name,
			points: [[x0, z0], [x1, z0], [x1, z1], [x0, z1]].map(corner => plan(TownPeople.getPoint({ at: [x, z], turn, scale }, corner)))
		});

		const earth = [];

		for(const [name, place] of Object.entries(TownScene.getPlaces(drawnField))) {

			const [x, z] = place.at;
			// Un lieu dont la cuisson ne porte pas le modèle n'a pas de bâtiment, comme `build()` de town.js le rend null
			const model = (place.model === null) ? null : town[place.model] ?? null;
			let entry;

			if(name === TownPlaces.STAFF) {

				const radius = TownScene.STAFF.radius;
				box(name, { box: [[-radius, 0, -radius], [radius, 0, radius]] }, [x, z, 0], 1);

				entry = TownPlaces.getStaffDoor(place.pile);

			} else if(model === null) {

				const [width, depth] = TownScene.getBlock(name);
				box(name, { box: [[-width / 2, 0, -depth / 2], [width / 2, 0, depth / 2]] }, [x, z, 0], place.scale);

				entry = TownPlaces.getBlockDoor(name, place);

			} else {

				box(name, model, [x, z, place.turn], place.scale);
				footprints.at(-1).height = model.h * place.scale;

				const [anchorX, , anchorZ] = model.anchors[place.door];
				entry = TownPeople.getPoint(place, [anchorX, anchorZ]);

			}

			// Sa terre, comme `TownPlaces` la pose
			earth.push(...TownPlaces.getEarth(name, entry, slug => town[slug]?.anchors ?? null, Object.keys(TownRoads.PARTS)));

			// Sa pile, au plus large de ses colonnes (`TownCoins`) ; celle d'« Autres », au milieu de sa dalle, est
			// déjà couverte
			if(place.pile !== undefined) {
				point(name +'.pile', place.pile, TownScene.PILE_STEP * 2 + TownCoins.DRUM[0]);
			}

		}

		// La terre des rues, toutes celles qu'une charge peut avoir : la forêt est la même dans tous les bourgs
		earth.push(...TownRoads.getEarth(Object.keys(TownRoads.PARTS)));

		// Une aire compte par sa boite, que `getBeds()` lit comme un rectangle par trois de ses coins : la place, une
		// superellipse, en déborde un peu
		for(const { name, shape, points, half } of earth) {

			if(shape === 'area') {
				const [west, east] = [Math.min(...points.map(([x]) => x)), Math.max(...points.map(([x]) => x))];
				const [north, south] = [Math.min(...points.map(([, z]) => z)), Math.max(...points.map(([, z]) => z))];
				footprints.push({ name, points: [[west, north], [east, north], [east, south], [west, south]].map(plan) });
			} else {
				footprints.push({ name, points: points.map(plan), half });
			}

		}

		for(const [name, { points, width }] of Object.entries(TownVehicles.ROUTES)) {
			footprints.push({ name: 'route.'+ name, points: points.map(plan), half: width / 2 });
		}

		footprints.push({ name: 'route.drawn', points: TownVehicles.ROUTES.tractor.drawn.points.map(plan), half: TownRoads.PARTS.farm.half });

		// Le garage du tracteur de la ferme, sans plan
		const { model: garage, scale: garageScale, drawn: garageDrawn } = TownVehicles.GARAGE;
		box('garage.drawn', common[garage], garageDrawn, garageScale);

		const { model: pond, at: [pondX, pondZ], turn: pondTurn, scale: pondScale } = TownAnimals.POND;
		box('pond', common[pond], [pondX, pondZ, pondTurn], pondScale);

		// Le graffiti est peint sur le mur du dépôt, au-dessus du sol
		for(const [slug, spot] of Object.entries(TownDecor.getSpots(drawnField)).filter(([, spot]) => spot.y === 0)) {
			box('decor.'+ slug, town[slug], TownDecor.getSpot(spot, drawnField), spot.scale);
		}

		box('decor.'+ TownDecor.BARROW.model, common[TownDecor.BARROW.model], TownDecor.getSpot(TownDecor.BARROW_SPOT, drawnField), TownDecor.SCALE);

		if(fieldBox !== null) {
			const [west, north, east, south] = fieldBox;
			box('field', { box: [[west, 0, north], [east, 0, south]] }, [0, 0, 0], 1);
		}

		const offsets = TownAnimals.HENS.hens;
		point('hens', TownAnimals.getHens(drawnField), Math.max(...offsets.map(([x, z]) => Math.hypot(x, z))) + TownAnimals.FLEE_REACH);
		point('scarecrow', TownAnimals.getScarecrow(drawnField), TownAnimals.FLIGHT_REACH);

		// Une personne à son poste, par la plus grande demi-largeur de sa silhouette
		Object.entries(TownPeople.POSTS).filter(([, post]) => post.at !== undefined).forEach(([name, post]) => point('post.'+ name, post.at, Math.max(...common[TownPeople.CAST[name]].box.flatMap(([x, , z]) => [Math.abs(x), Math.abs(z)])) * TownPeople.SCALE));

		return footprints;

	}

	/**
	 * L'emprise du bourg sur la prairie, en points du plan, chaque coin arrondi par ses cordes, pas par sa courbe. Rien ne la
	 * marque dans l'herbe : c'est la limite où s'arrêtent les arbres, et que les oiseaux ne franchissent pas.
	 */
	static getRim() {

		const [west, east, north, south] = TownScene.PLATEAU;
		const corner = TownScene.PLATEAU_CORNER;
		const chords = TownScene.PLATEAU_CHORDS;

		const bend = ([fromX, fromZ], [byX, byZ], [toX, toZ]) => Array.from({ length: chords + 1 }, (_, step) => step / chords).map(k => ({
			x: (1 - k) ** 2 * fromX + 2 * k * (1 - k) * byX + k ** 2 * toX,
			n: -((1 - k) ** 2 * fromZ + 2 * k * (1 - k) * byZ + k ** 2 * toZ)
		}));

		return [
			...bend([west, north + corner], [west, north], [west + corner, north]),
			...bend([east - corner, north], [east, north], [east, north + corner]),
			...bend([east, south - corner], [east, south], [east - corner, south]),
			...bend([west + corner, south], [west, south], [west, south - corner])
		];

	}

	/**
	 * L'écart d'un point du plan à une emprise de `getFootprints()` : négatif dans un polygone.
	 */
	static distance(p, { points, half = null }) {

		const G = ScenePlanGeometry;
		const closed = (half === null);
		const near = Math.min(...points.slice(closed ? 0 : 1).map((b, index) => G.distanceToSegment(p, closed ? points[(index + 1) % points.length] : points[index], b)));

		if(closed) {
			return G.inside(p, points) ? -near : near;
		}

		return near - half;

	}

	/**
	 * Les emprises et le dehors du plateau en rectangles de planche, que les oiseaux évitent (`MapSceneFauna.blocks()`). Le plateau
	 * est convexe : une bande au-delà de chaque arête n'en couvre rien, et toutes couvrent ce qui l'entoure.
	 */
	static getBeds(footprints) {

		const G = ScenePlanGeometry;
		const rim = TownTrees.getRim();
		const center = G.centroid(rim);
		const far = TownTrees.FAR;

		// Les côtés se prennent sur les coins : le passage de z à n retourne le sens de parcours, une normale tournée sortirait de la
		// boite. Un côté nul donnerait un sens NaN, que `MapSceneFauna.clear()` lirait comme une place libre
		const rectangle = (origin, along, across) => {

			const length = G.length(G.sub(along, origin));
			const width = G.length(G.sub(across, origin));

			if(length === 0 || width === 0) {
				throw new Error('Emprise sans surface dans le bourg');
			}

			return { origin, u: G.norm(G.sub(along, origin)), w: G.norm(G.sub(across, origin)), length, width };

		};

		return [
			...footprints.flatMap(({ points, half = null }) => (half === null) ? [rectangle(points[0], points[1], points[3])] : MapSceneDecor.segments(points, half)),
			...rim.map((a, index) => {

				const b = rim[(index + 1) % rim.length];
				const u = G.norm(G.sub(b, a));
				const out = (G.dot({ x: u.n, n: -u.x }, G.sub(a, center)) > 0) ? 1 : -1;

				return { origin: G.sub(a, G.mul(u, far)), u, w: { x: u.n * out, n: -u.x * out }, length: G.length(G.sub(b, a)) + 2 * far, width: far };

			})
		];

	}

	/**
	 * La première graine dont `kit` tire `slug` dans le premier vert du décor (`MapSceneDecor.GREENS`), qui laisse au modèle le
	 * sien, avec le retard de saison `late` que `make()` du décor donne à un kit d'un seul plant sous le calendrier du bourg.
	 */
	static getSeed(kit, slug, late) {

		const D = MapSceneDecor;
		const lates = TownTrees.LATE;

		for(let seed = 1; seed <= TownTrees.SEEDS; seed++) {

			const [plant] = D.KITS[kit].plants(MapSceneCrops.random(seed));

			if(plant.slug === slug && plant.green === 0 && seed % lates === late) {
				return { seed, plant };
			}

		}

		throw new Error('Le kit '+ kit +' du décor ne tire plus '+ slug);

	}

	/**
	 * La hauteur du feuillage d'un modèle cuit, dont `position` est la géométrie fondue, pièces dans leur ordre. La hauteur d'un
	 * arbre de la référence est celle de son feuillage, qu'elle pose sans charpente : la taille se donne donc au feuillage, et rien
	 * de ce que le modèle porte d'autre n'y entre.
	 */
	static getCrown(model, position) {

		let from = 0;
		let crown = 0;

		for(const part of model.parts) {

			if(part.name === 'feuillage') {
				for(let i = from; i < from + part.count; i++) {
					crown = Math.max(crown, position.getY(i));
				}
			}

			from += part.count;

		}

		return crown;

	}

	/**
	 * Les arbres du bourg en lignes du décor. Le kit tourne son modèle du `turn` de la graine, puis le recentre sur sa boite
	 * (`make()` du décor) : le cap de la ligne retranche le premier et sa place rend le second, pour que l'arbre ait le tronc et le
	 * cap de la référence. Sa forme est celle que la cuisson a tirée de la graine de la référence, et sa taille donne au feuillage
	 * de cette forme (`getCrown()`) la hauteur de la référence. Le retard de saison est celui de la référence, un
	 * demi-mois fois la phase sur un tour, arrondi au jour et borné au dernier retard du calendrier.
	 */
	getRows(socle) {

		const THREE = this.THREE;
		const [shiftX, shiftZ] = TownTrees.SHIFT;
		const up = new THREE.Vector3(0, 1, 0);
		const point = new THREE.Vector3();
		const geometries = new Map();
		const lates = TownTrees.LATE;

		const trees = TownTrees.TREES.filter(([, , , , , , drawn, planned]) => this.drawnField ? drawn : planned);

		const rows = trees.map(([x, z, essence, cap, phase, height, , , scale, coeur, graine]) => {

			const [kit, slug] = TownTrees.ESSENCES[essence];
			const model = slug +'@'+ graine;
			const late = Math.min(lates - 1, Math.round(phase / (2 * Math.PI) * 365 / 24));
			const { seed, plant } = TownTrees.getSeed(kit, slug, late);
			const angle = cap - plant.turn;

			if(geometries.has(model) === false) {
				geometries.set(model, socle.figure.prop(socle.baked, model, null).geometry);
			}

			const position = geometries.get(model).attributes.position;
			const size = height / (plant.scale * TownTrees.getCrown(socle.baked.index.models[model], position));
			const box = new THREE.Box3();

			for(let i = 0; i < position.count; i++) {
				box.expandByPoint(point.fromBufferAttribute(position, i).multiplyScalar(plant.scale).applyAxisAngle(up, plant.turn));
			}

			// Le recentrage du kit, dans le repère de la racine, puis tourné du cap de la ligne
			const centre = box.getCenter(new THREE.Vector3()).setY(0).multiplyScalar(size);
			const shift = centre.clone().applyAxisAngle(up, angle);
			const at = new THREE.Vector3(x + shiftX, 0, z + shiftZ);

			return { kit, seed, size, angle, phase, essence, scale, late, coeur, graine, p: { x: at.x + shift.x, n: -(at.z + shift.z) }, sway: { at, centre, cap, turn: plant.turn } };

		});

		geometries.forEach(geometry => geometry.dispose());

		return rows;

	}

	/**
	 * Le plan des arbres au format de `\map\SceneLib::getByStructure()`, avec une zone sur le plateau, sans laquelle
	 * `ScenePlanGeometry` ne projette rien. Toutes les clés que le décor compare à null sont écrites.
	 */
	static getPlan(rows) {

		const [lng0, lat0] = TownTrees.CENTER;
		const coordinates = ({ x, n }) => [lng0 + x / (111320 * Math.cos(lat0 * Math.PI / 180)), lat0 + n / 110540];
		const [west, east, north, south] = TownScene.PLATEAU;
		const corners = [[west, north], [east, north], [east, south], [west, south], [west, north]].map(([x, z]) => coordinates({ x, n: -z }));

		return {
			center: TownTrees.CENTER,
			zones: [{ id: 1, name: null, area: 0, coordinates: corners }],
			plots: [], beds: [], bedsDrawn: [], layers: [],
			decor: rows.map(({ kit, seed, size, angle, p }, index) => ({
				id: index + 1, kit, seed, size, angle, coordinates: coordinates(p),
				trace: null, zone: null, plot: null, width: null, model: null, layer: null, diameter: null, laying: null
			})),
			decorAdopted: true,
			terrain: { grass: 'tender', soil: 'loam' }
		};

	}

	/**
	 * Monte les arbres sur le socle des cultures, puis leurs oiseaux. Les fruits se relèvent dans l'attribut `season` du décor.
	 */
	mount(socle, canvas) {

		const THREE = this.THREE;
		const D = MapSceneDecor;

		const footprints = TownTrees.getFootprints(this.models, socle.baked.index.models, this.drawnField, this.fieldBox);
		const rows = this.getRows(socle);
		const plan = TownTrees.getPlan(rows);
		const geometry = new ScenePlanGeometry(plan);

		// L'ombre du bourg se refait à chaque image, et personne ne marche entre ses arbres
		this.decor = new MapSceneDecor({ socle, plan, geometry, parent: this.root, gradientMap: this.ramp, diameterLabel: null, changed: () => {}, walked: () => {}, calendar: TownTrees.calendar(rows), graine: e => rows[e.id - 1].graine });

		// Un élément porte l'id de sa ligne (`getPlan()`)
		this.sways = this.moving ? this.decor.elements.map(e => {

			const { phase, sway: { at, centre, cap, turn } } = rows[e.id - 1];
			const up = new THREE.Vector3(0, 1, 0);

			return { root: e.root, phase, at, centre, cap: new THREE.Quaternion().setFromAxisAngle(up, cap), unturn: new THREE.Quaternion().setFromAxisAngle(up, -turn) };

		}) : [];

		for(const e of this.decor.elements) {

			const mesh = e.root.children[0];
			const { season, position, color } = mesh.geometry.attributes;
			const fruits = new Map();
			let late = 0;

			for(let i = 0; i < season.count; i++) {

				if(season.getX(i) !== D.SEASON_FRUIT) {
					continue;
				}

				late = season.getY(i);

				// Tous les fruits se rétrécissent vers le même pivot : un fruit se reconnait au rang de chute que portent tous ses sommets
				const key = season.getZ(i);
				const fruit = fruits.get(key) ?? { points: [], color: [color.getX(i), color.getY(i), color.getZ(i)] };

				fruit.points.push(new THREE.Vector3(position.getX(i), position.getY(i), position.getZ(i)));
				fruits.set(key, fruit);

			}

			if(fruits.size === 0) {
				continue;
			}

			const tree = {
				e, mesh, late,
				fruits: [...fruits.values()].map(({ points, color }) => {

					const center = points.reduce((sum, point) => sum.add(point), new THREE.Vector3()).divideScalar(points.length);
					const radius = Math.max(...points.map(point => point.distanceTo(center)));

					return { center, color, at: mesh.localToWorld(center.clone()), radius: radius * e.size };

				})
			};

			e.root.userData.gesture = () => this.arm(tree);
			this.fruited.push(tree);

		}

		this.flight = this.getFlight(rows);
		this.root.add(this.flight.mesh);

		if(this.moving) {

			this.fauna = new MapSceneFauna({
				THREE, socle,
				crew: { scale: TownPeople.SCALE, material: this.feathers },
				decor: this.decor,
				crops: { blooms: new Map() },
				// Les emprises du bourg et son dehors tiennent lieu des planches et des abris du plan
				geometry: { beds: TownTrees.getBeds(footprints), plots: new Map(), height: () => 0 },
				// Le bourg ne survole rien à l'ouverture
				ambience: { intro: null },
				canvas,
				covers: () => this.covers,
				parent: this.root,
				hedgehog: false,
				// Grossis six à douze fois, les oiseaux se poseraient de 2 à 11 m au-delà de la cime
				perch: [0, .05]
			});

		}

	}

	/**
	 * La volée de l'automne : chaque feuille suit un feuillu, à son tour dans l'ordre des arbres, tourne autour de son tronc et
	 * descend du coeur de son houppier, que le calendrier du bourg pose sur toutes ses feuilles (`crown`). Le tirage est celui de
	 * la référence, une feuille après l'autre.
	 */
	getFlight(rows) {

		const THREE = this.THREE;
		const D = MapSceneDecor;
		const { count, leaf, seed, green } = TownTrees.FLIGHT;
		const draw = TownTrees.suite(seed);

		const trees = this.decor.elements.filter(e => rows[e.id - 1].essence !== 'sapin').map(e => {

			const { late, scale, sway: { at } } = rows[e.id - 1];
			const mesh = e.root.children[0];
			const { season, anchor } = mesh.geometry.attributes;
			let i = 0;

			while(i < season.count && season.getX(i) !== D.SEASON_LEAF) {
				i++;
			}

			if(i === season.count) {
				throw new Error('Feuillu sans feuille : '+ rows[e.id - 1].essence);
			}

			e.root.updateMatrixWorld(true);

			return { at, late, scale, crown: mesh.localToWorld(new THREE.Vector3().fromBufferAttribute(anchor, i)).y, leaves: 0 };

		});

		const mesh = new THREE.InstancedMesh(new THREE.PlaneGeometry(...leaf), new THREE.MeshBasicMaterial({ side: THREE.DoubleSide }), count);
		mesh.frustumCulled = false;
		mesh.visible = false;

		return {
			mesh, trees,
			leaves: Array.from({ length: count }, () => [draw(), draw(), draw(), draw()]),
			green: new THREE.Color(green),
			month: 0,
			// L'image d'une feuille, refaite à chaque image sans rien allouer
			matrix: new THREE.Matrix4(),
			place: new THREE.Vector3(),
			turn: new THREE.Quaternion(),
			euler: new THREE.Euler(),
			unit: new THREE.Vector3(1, 1, 1),
			none: new THREE.Matrix4().makeScale(0, 0, 0)
		};

	}

	/**
	 * `below` est ce que la barre des mois couvre du bas du canevas. La fiche de côté n'y entre pas : la faune n'écarte qu'une
	 * bande du haut ou du bas, et une fiche haute comme le canevas lui cacherait tout. Un oiseau peut se poser sous elle.
	 */
	resize(width, height, below) {

		this.covers = (below > 0) ? [[0, height - below, width, height]] : [];

		if(this.fauna !== null) {
			this.fauna.resize();
		}

	}

	/**
	 * Un fruitier ne répond au clic que de ses fruits pleins au premier qui tombe : le reste de l'année, ils ne se voient pas.
	 */
	isFruiting(tree) {
		return this.decor.fruits(tree.late) === 1;
	}

	getTargets() {
		return this.targets;
	}

	/**
	 * Les arbres, qui n'ont ni fiche ni geste et cachent au clic ce qui est derrière eux, comme les écrans de la maquette
	 * (`cleSous()`). Avant le montage du socle, aucun.
	 */
	getScreens() {
		return (this.decor === null) ? [] : this.decor.elements.map(e => e.root);
	}

	// L'image suivante date la chute, qu'un clic pendant qu'elle tombe ne relance pas
	arm(tree) {

		if(this.moving && this.drop === null) {
			this.armed = tree;
		}

	}

	// `now` est l'horloge de la page, en millisecondes, `date` le jour de `TownSeason` et `path` la couleur de son chemin
	update(now, date, path, camera, controls) {

		if(this.decor === null) {
			return;
		}

		if(date !== this.date) {

			this.date = date;
			this.decor.season(date, path);
			this.decor.glide(0);

			this.targets = this.moving ? this.fruited.filter(tree => this.isFruiting(tree)).map(tree => tree.e.root) : [];

			const [year, month, day] = date.split('-').map(Number);
			const days = (Date.UTC(year, month - 1, day) - Date.UTC(year, 0, 1)) / 86400000;

			this.flight.month = days * 12 / 365;
			this.flight.mesh.material.color.setRGB(...this.decor.tintAt(days)).multiply(this.flight.green);

			for(const tree of this.flight.trees) {
				tree.leaves = this.decor.leaves(tree.late);
			}

			// Sous prefers-reduced-motion, la volée se pose une fois par jour, à l'instant 0, sans tourner
			if(this.moving === false) {
				this.flutter(0);
			}

		}

		// La référence balance un arbre autour de son tronc, de x puis de son cap puis de z, sur un modèle qui n'a pas de `turn`. La
		// racine du décor porte le cap moins le `turn` que le kit a mis dans la géométrie, et se tient à côté du tronc, du recentrage
		// du kit : elle prend la rotation de la référence, défaite du `turn`, et sa place autour du tronc. Au repos, ce sont celles
		// que `settle()` lui pose
		const seconds = now / 1000;
		const { z: [swayZ, pulseZ, shareZ], x: [swayX, pulseX, shareX] } = TownTrees.SWAY;

		for(const { root, phase, at, centre, cap, unturn } of this.sways) {
			this.tiltX.setFromAxisAngle(this.axisX, swayX * Math.sin(pulseX * seconds + shareX * phase));
			this.tiltZ.setFromAxisAngle(this.axisZ, swayZ * Math.sin(pulseZ * seconds + shareZ * phase));
			root.quaternion.copy(this.tiltX).multiply(cap).multiply(this.tiltZ).multiply(unturn);
			root.position.copy(centre).applyQuaternion(root.quaternion).add(at);
		}

		// La semaine ne règle que le hérisson, que le bourg ne monte pas
		if(this.fauna !== null) {
			this.fauna.frame(now, date, null, camera, controls);
		}

		this.fall(seconds);

		if(this.moving) {
			this.flutter(seconds);
		}

	}

	// Chaque feuillu lâche des feuilles tant que son houppier fond, d'autant plus qu'il en est à la moitié
	flutter(seconds) {

		const { mesh, trees, leaves, month, matrix, place, turn, euler, unit, none } = this.flight;
		const [from, to] = TownTrees.FLIGHT.months;

		mesh.visible = (month > from && month < to);

		if(mesh.visible === false) {
			return;
		}

		for(let i = 0; i < leaves.length; i++) {

			const tree = trees[i % trees.length];
			const [around, start, out, share] = leaves[i];
			const force = (tree.leaves > 0 && tree.leaves < 1) ? Math.sin(Math.PI * tree.leaves) : 0;

			if(share > force) {
				mesh.setMatrixAt(i, none);
				continue;
			}

			const k = (start + seconds * (.16 + .1 * share)) % 1;
			const angle = around * 6.28;
			const radius = (.4 + 1.6 * out) * tree.scale;

			place.set(tree.at.x + Math.cos(angle) * radius + .5 * Math.sin(seconds * 1.4 + i) + k * .8, tree.crown * (1 - k) + .06, tree.at.z + Math.sin(angle) * radius + .4 * Math.cos(seconds * 1.1 + i));
			mesh.setMatrixAt(i, matrix.compose(place, turn.setFromEuler(euler.set(seconds * 2.2 + i, i, seconds * 1.7 + i * 2)), unit));

		}

		mesh.instanceMatrix.needsUpdate = true;

	}

	// La pomme part du fruit le plus bas du côté de la caméra de départ, pour qu'on la voie tomber
	fall(seconds) {

		const G = ScenePlanGeometry;

		if(this.armed !== null) {

			const { e, mesh, fruits } = this.armed;

			// L'arbre se balance : ses fruits se relisent là où l'image les montre
			e.root.updateMatrixWorld(true);
			for(const fruit of fruits) {
				fruit.at = mesh.localToWorld(fruit.center.clone());
			}
			const facing = fruits.filter(fruit => G.dot({ x: fruit.at.x - e.p.x, n: -fruit.at.z - e.p.n }, this.toward) > 0);
			const fruit = ((facing.length > 0) ? facing : fruits).reduce((low, other) => (other.at.y < low.at.y) ? other : low);

			this.drop = { start: seconds, fruit, height: fruit.at.y - fruit.radius - TownTrees.GRASS };
			this.apple.scale.setScalar(fruit.radius);
			this.apple.material.color.setRGB(...fruit.color);
			this.armed = null;

		}

		if(this.drop === null) {
			return;
		}

		const { start, fruit, height } = this.drop;
		const age = seconds - start;

		if(age >= TownTrees.APPLE) {
			this.drop = null;
			this.apple.visible = false;
			return;
		}

		const g = TownTrees.GRAVITY;
		const falling = Math.sqrt(2 * height / g);
		const bounce = Math.sqrt(2 * g * height * TownTrees.BOUNCE);
		const after = Math.max(0, age - falling);
		const rolled = TownTrees.ROLL * MapScene.smooth(0, TownTrees.APPLE - falling, after);
		const lift = (age < falling) ? height - g * age ** 2 / 2 : Math.max(0, bounce * after - g * after ** 2 / 2);

		this.apple.visible = true;
		this.apple.position.set(fruit.at.x + this.toward.x * rolled, TownTrees.GRASS + fruit.radius + lift, fruit.at.z - this.toward.n * rolled);
		this.apple.rotation.z = -rolled / fruit.radius;
		this.apple.material.opacity = 1 - MapScene.smooth(TownTrees.APPLE - TownTrees.FADE, TownTrees.APPLE, age);

	}

	dispose() {

		if(this.fauna !== null) {
			this.fauna.dispose();
		}

		if(this.decor !== null) {
			this.decor.dispose();
		}

		if(this.flight !== null) {
			this.flight.mesh.geometry.dispose();
			this.flight.mesh.material.dispose();
		}

		this.feathers.dispose();
		this.apple.geometry.dispose();
		this.apple.material.dispose();

	}

}
