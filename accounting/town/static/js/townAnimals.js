/**
 * Les animaux du bourg, qui l'animent sans rien dire des comptes : une grenouille au bord d'une mare, trois poules qui
 * picorent, deux corbeaux posés sur un épouvantail et, d'avril à septembre, trois hirondelles qui parcourent tout le décor, bourg
 * et champ. Cliquée, la grenouille plonge, comme quand on clique sur la mare ; les poules s'égaillent et reviennent, les corbeaux
 * font un tour et se reposent. Les hirondelles ne répondent à aucun clic. Le saut du cochon appartient au cochon (`TownPiggyBank.jump()`).
 *
 * Chacun a sa place sur le plateau, à l'écart des lieux, de leurs sentiers et des rues, celle du sud comprise, qui n'existe
 * qu'avec l'étalage (`TownRoads.PARTS`), sauf deux qui suivent le champ, posé à l'ouest du bourg : avec un plan, les
 * poules picorent sur la prairie, au pied du hangar du bourg (`TownField.HANGAR`) ; sans plan, l'épouvantail se tient sur
 * le champ dessiné. Un geste suit l'horloge de la page, que `TownScene.frame()` passe à chaque image : un clic l'arme, et
 * la première image qui suit le date. Sous `prefers-reduced-motion`, les animaux restent posés et un clic ne les fait
 * pas bouger. Les hirondelles ne se montrent pas, car immobiles en plein ciel elles se liraient comme un défaut.
 *
 * Leurs matières sont celles du cache du bourg, rendues avec lui, et leurs géométries sont dans la scène, que
 * `TownScene.close()` parcourt pour les rendre : ils n'ont rien à libérer eux-mêmes.
 */
class TownAnimals {

	// Leur taille, plus grande que celle des gens, à laquelle ils ne se liraient pas à l'ouverture
	static SCALE = 1.8;

	// Ce que la scène lit dans les modèles du bourg, par modèle : les os qu'elle fait tourner et les ancres où elle pose. Un
	// nom que la cuisson ne porte pas fait lever la page, l'ancre au dessin du bourg, l'os à chaque image : PlaceSentinel le
	// tient avant
	static NAMES = {
		poule: { bones: ['tete'], anchors: [] },
		epouvantail: { bones: [], anchors: ['brasG', 'brasD'] },
		corbeau: { bones: ['aile-g', 'aile-d'], anchors: [] },
		hirondelle: { bones: ['aile-g', 'aile-d'], anchors: [] }
	};

	// La mare, modèle de la paire commune : sa place `[x, z]` sur le plateau et son cap, en mètres et en radians, puis l'angle,
	// depuis son centre, de la berge où se tient la grenouille, celle du sud-est, à l'écart des roseaux, et sa taille, celle
	// d'un lieu plus que d'un animal, à laquelle son emprise tient entre les chemins
	static POND = { model: 'mare', at: [23, 62], turn: 0, bank: 1, scale: 1.5 };

	// Le plongeon : le bond jusqu'au milieu de la mare, le temps sous l'eau puis le retour sur la berge, en secondes, et la
	// hauteur du bond, en mètres
	static DIVE = [.7, 2.2, .4];
	static LEAP = 2.2;

	// Les poules : le centre de leur groupe sans plan, sur le plateau, puis avec un plan, au pied du flanc ouest du hangar du
	// bourg (POS-39), à 3,2 m de lui et aux 55 centièmes de sa longueur depuis le fond, comme dans la maquette, et pour
	// chacune son écart à ce centre, son cap et la couleur de son plumage. Le centre avec un plan s'écrit en écart au centre
	// du hangar, comme l'épouvantail sur le champ dessiné. Toutes se tiennent à l'est du centre : l'allée de la première colonne
	// du nord, où les pousseurs passent avec leur brouette, longe ce centre à 0,8 m à l'ouest. Le pousseur qui se retourne au bout
	// de cette allée balaie 3,13 m autour de lui, et les 4 m de terre qu'elle laisse au hangar ne permettent pas de l'éviter
	// partout : celle du milieu se tient au sud du centre, à 0 au détecteur sur onze structures le 2026-11-02, et un plan neuf peut l'atteindre
	static HENS = {
		at: [-12, 52],
		hangar: [-10.88, 1.31],
		hens: [[.9, 5.6, 1.2, '#f6f3ea'], [.7, 2.2, -.5, '#e2b74e'], [1.2, -5.2, 2.6, '#b9553a']]
	};

	// Le blanc du plumage dans la cuisson, que chaque poule remplace par le sien
	static PLUMAGE = 'f6f3ea';

	// La fuite : sa durée, en secondes, la distance que chacune prend au centre du groupe, en mètres, puis le temps qu'elle
	// met à revenir, à la fin de la fuite
	static FLEE = 3.4;
	static FLEE_REACH = 3.2;
	static FLEE_BACK = 1.6;

	// L'épouvantail : sa place `[x, z]` avec un plan, sans plan sa place en mètres du champ dessiné, celle de
	// l'épouvantail de ce champ dans la maquette (`scenettes.js`), puis son cap avec un plan, celui que la maquette lui
	// donne sur l'herbe (POC scenettes.js:141), et sans plan, celui de la pièce de son champ dessiné (POC champ.js:71)
	static SCARECROW = { at: [-14, -46], drawn: [-11.5, -9.25], turn: .15, drawnTurn: .35 };

	// Le balancement de l'épouvantail du champ dessiné au vent, celui de la maquette (`saisons.js`) : son angle, en radians,
	// et son rythme, en radians par seconde
	static SWAY = .06;
	static SWAY_PACE = 2.2;

	// Le tour des corbeaux : sa durée, en secondes, son rayon et sa hauteur au-dessus du perchoir, en mètres, et leur taille au
	// plus haut du vol, pour se lire de loin, de 80 % plus grande que posés, comme dans la maquette (`scenettes.js`)
	static FLIGHT = 5;
	static FLIGHT_REACH = 5.5;
	static FLIGHT_HEIGHT = 4.5;
	static FLIGHT_SCALE = TownAnimals.SCALE * 1.8;

	// Un corbeau posé rabat ses ailes le long du dos : `aile-g` balaie vers l'arrière puis retombe, en radians, et `aile-d`
	// prend l'inverse. C'est la pose de la référence du modèle (`corbeau-pose.png`)
	static FOLDED = [1.36, -.21];

	// Les hirondelles : chacune boucle par `points` points tirés dans l'emprise du décor (`roam()`), rentrée de `inset` mètres,
	// chacun dans son secteur, décalé d'au plus `reach` secteur, entre `near` et 1 de la distance du milieu au bord, et à une
	// hauteur tirée dans `height`. Elle la parcourt à une vitesse tirée dans `speed`, en mètres par seconde, depuis une
	// place tirée sur la boucle. Les tirages suivent la graine `seed` : un même décor a les mêmes vols à chaque ouverture.
	// Elles n'évitent rien : la bande passe au-dessus des toits et des arbres, et ce qu'un montant élève plus haut, un tas ou
	// une pièce lancée, se traverse comme un nuage (décidé le 2026-11-05). Le roulis dans les virages est celui d'un vol
	// réel, borné à `roll` radians, et leur taille, pour se lire de si haut, ne suit pas celle des animaux posés
	static SWALLOWS = { points: 10, inset: 20, near: .2, reach: .6, height: [30, 42], speed: [9, 14], roll: .6, seed: 11, scale: 1.91 };

	// La pesanteur, en mètres par seconde au carré, qui donne le roulis d'un virage à sa vitesse
	static GRAVITY = 9.81;

	// Les mois où elles sont là, d'avril au dernier jour de septembre, comptés depuis 0 pour janvier
	static SWALLOWS_MONTHS = [3, 9];

	/**
	 * La part d'un geste à l'âge `age`, en secondes : elle monte de 0 à 1 en `rise`, tient, puis redescend jusqu'à 0 en `fall`,
	 * pour finir à `length`.
	 */
	static bump(age, length, rise, fall) {
		return (age < 0 || age > length) ? 0 : Math.min(MapScene.smooth(0, rise, age), MapScene.smooth(0, fall, length - age));
	}

	// Le centre du groupe des poules, selon que le bourg montre le champ dessiné ou non
	static getHens(drawnField) {

		const [x, z] = TownAnimals.HENS.hangar;

		return drawnField ? TownAnimals.HENS.at : [TownField.HANGAR.at[0] + x, TownField.HANGAR.at[1] + z];

	}

	// La place de l'épouvantail, selon que le bourg montre le champ dessiné ou non
	static getScarecrow(drawnField) {

		const [x, z] = TownAnimals.SCARECROW.drawn;

		return drawnField ? [TownField.PLACE[0] + x, TownField.PLACE[1] + z] : TownAnimals.SCARECROW.at;

	}

	// Le cap de l'épouvantail, selon que le bourg montre le champ dessiné ou non
	static getScarecrowTurn(drawnField) {
		return drawnField ? TownAnimals.SCARECROW.drawnTurn : TownAnimals.SCARECROW.turn;
	}

	/**
	 * `build` monte un modèle de la paire du bourg, `material` rend la matière d'une couleur, `drawnField` dit si le
	 * bourg montre le champ dessiné, `field` porte les coins `[x, y, z]` du champ, celui du plan ou le champ dessiné, que
	 * les hirondelles parcourent avec le plateau, `moving` dit si les animaux bougent (faux sous `prefers-reduced-motion`).
	 */
	constructor(THREE, { build, material, drawnField, field, moving }) {

		this.THREE = THREE;
		this.build = build;
		this.material = material;
		this.moving = moving;

		this.root = new THREE.Group();
		this.targets = [];

		// La durée de chaque geste, l'instant où il a commencé, en secondes de l'horloge de la page, et ceux qu'un clic vient
		// d'armer
		this.lengths = { dive: TownAnimals.DIVE.reduce((sum, length) => sum + length, 0), flee: TownAnimals.FLEE, flight: TownAnimals.FLIGHT };
		this.started = { dive: -Infinity, flee: -Infinity, flight: -Infinity };
		this.armed = new Set();

		const [hensX, hensZ] = TownAnimals.getHens(drawnField);

		this.hensAt = [hensX, hensZ];
		this.hens = TownAnimals.HENS.hens.map(([x, z, turn, plumage], index) => {

			const hen = this.pose('poule', hensX + x, hensZ + z, turn, color => (color === TownAnimals.PLUMAGE) ? plumage : color);
			this.target(hen.root, 'flee');

			return { ...hen, x: hensX + x, z: hensZ + z, turn, phase: index * 2.1 };

		});

		const scarecrow = this.pose('epouvantail', ...TownAnimals.getScarecrow(drawnField), TownAnimals.getScarecrowTurn(drawnField));
		this.target(scarecrow.root, 'flight');

		scarecrow.root.updateMatrixWorld(true);

		// Sans plan, il est celui du champ dessiné, que le vent balance sur son pied autour de l'axe Z du champ, comme la
		// maquette (`saisons.js`) : le cap d'abord, le balancement ensuite. Avec un plan, la maquette le plante sur l'herbe et
		// il ne bouge pas. Les corbeaux gardent leur perchoir, posé avant tout balancement, comme dans la maquette
		this.scarecrow = drawnField ? scarecrow.root : null;

		if(this.scarecrow !== null) {
			this.scarecrow.rotation.order = 'ZYX';
		}

		this.crows = TownAnimals.NAMES.epouvantail.anchors.map((anchor, index) => {

			const perch = scarecrow.root.localToWorld(new THREE.Vector3(...scarecrow.anchors[anchor]));
			// Leur cap ne suit pas celui de l'épouvantail, comme dans la maquette (POC scenettes.js:147)
			const turn = .5 - index;
			const crow = this.pose('corbeau', perch.x, perch.z, turn);

			this.target(crow.root, 'flight');

			return { ...crow, perch, turn, phase: index * 1.7, way: (index === 0) ? 1 : -1 };

		});

		this.swallows = [0, 1, 2].map(index => {

			const swallow = this.pose('hirondelle', 0, 0, 0, color => color, false);
			swallow.root.scale.setScalar(TownAnimals.SWALLOWS.scale);

			return { ...swallow, phase: index * 2.1, curve: null, length: 0, speed: 0, start: 0 };

		});

		this.roam(field);

		this.pond = null;
		this.frog = null;

		this.update(0, null);

	}

	/**
	 * Pose la mare, dont le modèle est dans la paire commune, qui n'arrive qu'après la première image, puis la grenouille sur sa
	 * berge : sans sa mare, elle n'aurait pas où plonger. Jusque-là, ni l'une ni l'autre ne se clique.
	 */
	mount(sceneBuildModel, pair) {

		if(Object.hasOwn(pair.index.models, TownAnimals.POND.model) === false) {
			return;
		}

		const { at: [x, z], turn, bank } = TownAnimals.POND;

		const pond = TownAnimals.assemble(this.THREE, this.material, sceneBuildModel(this.THREE, pair, TownAnimals.POND.model), color => color, true);

		pond.root.scale.setScalar(TownAnimals.POND.scale);
		pond.root.position.set(x, 0, z);
		pond.root.rotation.y = turn;
		pond.root.updateMatrixWorld(true);

		this.root.add(pond.root);
		this.target(pond.root, 'dive');

		// La berge, à un sixième de rayon au-delà du bord de l'eau, où la grenouille tient sans y tremper
		const box = new this.THREE.Box3().setFromObject(pond.root);
		const middle = box.getCenter(new this.THREE.Vector3()).setY(0);
		const radius = box.getSize(new this.THREE.Vector3()).multiplyScalar(.58);

		const frog = this.pose('grenouille', middle.x + radius.x * Math.cos(bank), middle.z + radius.z * Math.sin(bank), 0);

		// Le museau vers l'eau : le cap d'abord, puis le plongeon penche la grenouille dans son propre repère
		frog.root.rotation.order = 'YXZ';
		frog.root.rotation.y = Math.atan2(middle.x - frog.root.position.x, middle.z - frog.root.position.z);

		this.target(frog.root, 'dive');

		this.pond = pond;
		this.frog = { ...frog, bank: frog.root.position.clone(), middle };

	}

	/**
	 * Ce que le clic de la scène lit, à côté des lieux : chaque animal qui répond, et la mare.
	 */
	getTargets() {
		return this.targets;
	}

	/**
	 * Les animaux à l'instant `now` de l'horloge de la page, en millisecondes, et au jour montré `date` ('AAAA-MM-JJ', null
	 * avant la première image), celui que `TownSeason` a calculé pour cette image.
	 */
	update(now, date) {

		const seconds = now / 1000;

		// Un clic n'arme pas un geste qui n'a pas fini de se jouer
		for(const gesture of this.armed) {
			if(seconds - this.started[gesture] > this.lengths[gesture]) {
				this.started[gesture] = seconds;
			}
		}

		this.armed.clear();

		this.updateHens(seconds);
		this.updateCrows(seconds);

		if(this.scarecrow !== null) {
			this.scarecrow.rotation.z = this.moving ? TownAnimals.SWAY * Math.sin(seconds * TownAnimals.SWAY_PACE) : 0;
		}

		this.updateSwallows(seconds, date);

		if(this.frog !== null) {
			this.updateFrog(seconds);
		}

	}

	/**
	 * Les poules picorent, la tête plongeant par à-coups plus souvent qu'elle ne se relève. Effrayées, chacune fuit dans l'axe
	 * qui l'éloigne du centre du groupe, en sautillant, et revient au pas.
	 */
	updateHens(seconds) {

		const age = seconds - this.started.flee;
		const share = TownAnimals.bump(age, TownAnimals.FLEE, .35, TownAnimals.FLEE_BACK);
		const fleeing = (share > .02);
		const [centerX, centerZ] = this.hensAt;

		for(const hen of this.hens) {

			const awayX = hen.x - centerX;
			const awayZ = hen.z - centerZ;
			const away = Math.hypot(awayX, awayZ);
			const reach = TownAnimals.FLEE_REACH * share / away;

			hen.root.position.set(hen.x + awayX * reach, fleeing ? .3 * Math.abs(Math.sin(age * 13 + hen.phase)) * share : 0, hen.z + awayZ * reach);
			hen.root.rotation.y = fleeing ? Math.atan2(awayX, awayZ) + ((age > TownAnimals.FLEE - TownAnimals.FLEE_BACK) ? Math.PI : 0) : hen.turn;

			hen.bones.tete.rotation.x = (fleeing || this.moving === false) ? 0 : 1.15 * MapScene.smooth(0, 1, Math.sin(seconds * 3.1 + hen.phase) * 2 - .6) * (.6 + .4 * Math.sin(seconds * 11 + hen.phase));

		}

	}

	/**
	 * Posés, les corbeaux tournent la tête, tout le corps pivotant un peu. Effrayés, chacun fait un tour au-dessus de son
	 * perchoir, dans son sens, le rayon et la hauteur s'ouvrant puis se refermant, et ouvre ses ailes pour battre.
	 */
	updateCrows(seconds) {

		const age = seconds - this.started.flight;
		const share = TownAnimals.bump(age, TownAnimals.FLIGHT, 1, 1.2);
		const open = MapScene.smooth(0, .2, share);
		const [sweep, drop] = TownAnimals.FOLDED;

		for(const crow of this.crows) {

			// Un tour jamais joué a un âge infini, dont le sinus n'est pas un nombre : posé, le corbeau est sur son perchoir
			const angle = (share > 0) ? crow.way * age * 1.9 + crow.phase : crow.phase;
			const reach = TownAnimals.FLIGHT_REACH * share;

			crow.root.position.set(crow.perch.x + reach * Math.sin(angle), crow.perch.y + TownAnimals.FLIGHT_HEIGHT * share, crow.perch.z + reach * Math.cos(angle));
			crow.root.scale.setScalar(TownAnimals.SCALE + (TownAnimals.FLIGHT_SCALE - TownAnimals.SCALE) * share);

			if(share > .02) {
				crow.root.rotation.y = angle + crow.way * Math.PI / 2;
			} else {
				crow.root.rotation.y = crow.turn + (this.moving ? .25 * Math.sin(seconds * .8 + crow.phase) : 0);
			}

			const beat = 1.2 * Math.sin(seconds * 10 + crow.phase) * open;

			crow.bones['aile-g'].rotation.set(0, sweep * (1 - open), drop * (1 - open) + beat);
			crow.bones['aile-d'].rotation.set(0, -sweep * (1 - open), -drop * (1 - open) - beat);

		}

	}

	/**
	 * Trace la boucle de chaque hirondelle dans la boite du plateau et des coins `[x, y, z]` du champ `field`, en mètres, la
	 * même emprise que celle que la vue d'ensemble cadre au sol (`TownScene.getPoses()`). La boucle passe par ses points en
	 * courbe de Catmull-Rom fermée, centripète pour tourner sans boucle ni rebroussement.
	 */
	roam(field) {

		const { points, inset, near, reach, height: [low, high], speed: [slow, fast], seed } = TownAnimals.SWALLOWS;
		const [plateauWest, plateauEast, plateauNorth, plateauSouth] = TownScene.PLATEAU;
		const corners = [[plateauWest, 0, plateauNorth], [plateauEast, 0, plateauSouth], ...field];
		const xs = corners.map(([x]) => x);
		const zs = corners.map(([, , z]) => z);
		const [west, east, north, south] = [Math.min(...xs) + inset, Math.max(...xs) - inset, Math.min(...zs) + inset, Math.max(...zs) - inset];
		const draw = MapSceneCrops.random(seed);
		const between = (from, to) => from + draw() * (to - from);
		const [middleX, middleZ, halfX, halfZ] = [(west + east) / 2, (north + south) / 2, (east - west) / 2, (south - north) / 2];

		// Un cercle étiré au carré, pour que les coins de l'emprise aient leurs points comme ses côtés
		const square = value => Math.max(-1, Math.min(1, value * Math.SQRT2));

		for(const [index, swallow] of this.swallows.entries()) {

			// Des points tirés n'importe où se suivent parfois en épingle, où l'oiseau ferait demi-tour sur place : ils se tirent
			// donc chacun dans son secteur, au tour de l'emprise, à une distance du milieu tirée, et chaque oiseau tourne dans le
			// sens contraire de sa voisine. La boite rentrée est le plus loin qu'ils aillent
			const way = (index % 2 === 0) ? 1 : -1;
			const path = Array.from({ length: points }, (_, rank) => {
				const angle = way * (rank + between(0, reach)) * 2 * Math.PI / points;
				const away = between(near, 1);
				return new this.THREE.Vector3(middleX + away * halfX * square(Math.cos(angle)), between(low, high), middleZ + away * halfZ * square(Math.sin(angle)));
			});

			swallow.curve = new this.THREE.CatmullRomCurve3(path, true, 'centripetal');
			swallow.length = swallow.curve.getLength();
			swallow.speed = between(slow, fast);
			swallow.start = draw();

		}

	}

	/**
	 * D'avril à septembre, les hirondelles parcourent leur boucle à vitesse constante, penchées dans les virages : quelques
	 * battements, puis elles planent. Leur place ne dépend que de l'horloge de la page.
	 */
	updateSwallows(seconds, date) {

		const [from, to] = TownAnimals.SWALLOWS_MONTHS;
		const month = (date === null) ? null : Number(date.split('-')[1]) - 1;
		const present = (this.moving && month !== null && month >= from && month < to);
		const { roll } = TownAnimals.SWALLOWS;

		for(const swallow of this.swallows) {

			swallow.root.visible = present;

			if(present === false) {
				continue;
			}

			// Le cap se lit sur la tangente, et le virage sur ce qu'il change en un pas d'un dixième de seconde
			const share = swallow.start + seconds * swallow.speed / swallow.length;
			const step = .1 * swallow.speed / swallow.length;
			const toward = swallow.curve.getTangentAt(share - Math.floor(share));
			const ahead = swallow.curve.getTangentAt(share + step - Math.floor(share + step));
			const heading = Math.atan2(toward.x, toward.z);
			const change = Math.atan2(ahead.x, ahead.z) - heading;
			const turn = Math.atan2(Math.sin(change), Math.cos(change)) / .1;
			// Un virage à gauche fait augmenter le cap, et l'oiseau s'y penche à gauche : un `rotation.z` positif lève l'aile
			// gauche (`hirondelle.reference.md`), d'où le signe
			const bank = -Math.atan(swallow.speed * turn / TownAnimals.GRAVITY);

			swallow.curve.getPointAt(share - Math.floor(share), swallow.root.position);
			swallow.root.rotation.set(0, heading, Math.max(-roll, Math.min(roll, bank)));

			const beat = .55 * Math.sin(seconds * 15 + swallow.phase) * ((Math.sin(seconds * 1.3 + swallow.phase) > 0) ? 1 : .12);

			swallow.bones['aile-g'].rotation.z = beat;
			swallow.bones['aile-d'].rotation.z = -beat;

		}

	}

	/**
	 * Au repos, la gorge de la grenouille bat : elle respire. Effrayée, elle plonge d'un bond au milieu de la mare, reste sous
	 * l'eau, puis reparait sur la berge.
	 */
	updateFrog(seconds) {

		const [leap, under, back] = TownAnimals.DIVE;
		const age = seconds - this.started.dive;
		const frog = this.frog;

		frog.root.visible = (age < leap || age >= leap + under);

		if(age < leap) {

			const share = age / leap;

			frog.root.position.lerpVectors(frog.bank, frog.middle, share).setY(TownAnimals.LEAP * Math.sin(Math.PI * share));
			frog.root.rotation.x = -.5 + 1.4 * share;
			frog.root.scale.setScalar(TownAnimals.SCALE);

		} else if(age >= leap + under) {

			const size = TownAnimals.SCALE * MapScene.smooth(0, back, age - leap - under);
			const breath = this.moving ? 1 + .05 * Math.sin(seconds * 4) : 1;

			frog.root.position.copy(frog.bank);
			frog.root.rotation.x = 0;
			frog.root.scale.set(size, size * breath, size);

		}

	}

	/**
	 * Arme le geste `gesture` au clic de `object`, que la scène lit dans son lancer de rayon. Sous `prefers-reduced-motion`,
	 * l'objet arrête le clic sans rien jouer : il ne laisse pas viser ce qu'il cache.
	 */
	target(object, gesture) {

		object.userData.gesture = () => {
			if(this.moving) {
				this.armed.add(gesture);
			}
		};

		this.targets.push(object);

	}

	/**
	 * Pose le modèle `slug` de la paire du bourg à sa taille, à `[x, z]` et au cap `turn`, ses couleurs passées par `recolor`.
	 * Un animal au sol porte et reçoit l'ombre, un oiseau en vol non : sa tache passerait sur la place.
	 */
	pose(slug, x, z, turn, recolor = color => color, shadow = true) {

		const animal = TownAnimals.assemble(this.THREE, this.material, this.build(slug), recolor, shadow);

		animal.root.scale.setScalar(TownAnimals.SCALE);
		animal.root.position.set(x, 0, z);
		animal.root.rotation.y = turn;

		this.root.add(animal.root);

		return animal;

	}

	/**
	 * Un modèle au contrat de `sceneBuildModel()`, monté en groupe sur les matières `material` : chaque pièce nommée d'un os
	 * tourne autour de son pivot, dans un groupe placé sur lui où elle est décalée d'autant. La montgolfière et ses passagers
	 * se montent de même (`TownBalloon`). `shadow` dit si ses pièces portent une ombre, `receive` si elles reçoivent celle
	 * des autres.
	 */
	static assemble(THREE, material, { parts, pivots = {}, anchors = {} }, recolor, shadow, receive = shadow) {

		const root = new THREE.Group();
		const bones = {};

		for(const part of parts) {

			const mesh = new THREE.Mesh(part.geometry, material(recolor(part.color)));
			mesh.castShadow = shadow;
			mesh.receiveShadow = receive;

			if(part.name !== undefined && Object.hasOwn(pivots, part.name)) {

				const pivot = pivots[part.name];

				if(Object.hasOwn(bones, part.name) === false) {
					bones[part.name] = new THREE.Group();
					bones[part.name].position.set(...pivot);
					root.add(bones[part.name]);
				}

				mesh.position.set(-pivot[0], -pivot[1], -pivot[2]);
				bones[part.name].add(mesh);

			} else {
				root.add(mesh);
			}

		}

		return { root, bones, anchors };

	}

}
