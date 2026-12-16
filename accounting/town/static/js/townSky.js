/**
 * La foudre que lâche un nuage cliqué, dessinée comme un dessin animé, celle de la maquette (`effets.js`) : le nuage grisonne,
 * un éclair en descend jusqu'au crâne de la personne la plus proche de lui, deux fois de suite, puis pendant une
 * seconde elle n'est plus qu'un squelette noir aux os blancs devant une grande étoile jaune bordée d'orange, qui revient deux
 * fois un instant comme un néon qui grésille (demandé ainsi : « l'éclair atteint un humain qui se prend la foudre
 * pendant 1s avec un effet et qui revient à la normale »). Le dessin est plat, tourné vers la caméra, et passe devant tout :
 * il est posé sur l'image, ce n'est pas un objet du bourg. Il ne part que d'un nuage qu'on voit et ne vise qu'une tête dans
 * l'image, pour qu'il ne tombe jamais de nulle part ni hors du cadre. Il cherche les gens du bourg, comme la maquette ses
 * marcheurs (`scenettes.js:504`), jamais les passagers de la montgolfière, qui n'en sont pas. Rien n'est écrit, la
 * personne reprend ensuite son apparence au pas où elle en est.
 *
 * Un clic arme la frappe et la première image qui suit la date, sur l'horloge de la page que `TownScene.frame()` passe. Sous
 * `prefers-reduced-motion`, un clic sur un nuage ne fait rien.
 *
 * Les dessins sont dans la scène, que `TownScene.close()` parcourt pour rendre leurs géométries ; leurs matières et les copies
 * effacées de celle des gens ne sont pas du cache du bourg, et `dispose()` les rend.
 */
class TownLightning {

	// La durée d'une frappe, en secondes, où le nuage reste gris : l'éclair tombe d'abord, s'éteint un instant et retombe
	static LENGTH = 1.1;
	static STROKE = .45;
	static GAP = [.18, .25];

	// Le squelette, de son début à sa fin, puis les instants où il grésille et la durée de chacun, en secondes de la frappe
	static SKELETON = [.05, 1.05];
	static CRACKLE = [.4, .7];
	static CRACKLE_LENGTH = .05;

	// L'étoile bat un peu, au rythme de la foudre : son ampleur, puis sa vitesse en radians par seconde
	static BEAT = [.06, 55];

	// Les couleurs des pièces du dessin, dans l'ordre où elles se rendent : l'étoile et son bord, l'éclair, puis le squelette
	static COLORS = { rim: '#f08a24', star: '#ffd23f', bolt: '#fff6b0', flesh: '#1d1a16', bones: '#fbf6ea', sockets: '#1d1a16' };

	// Le rang de rendu de la première pièce : après tout ce que le bourg rend, l'étoile du lieu choisi comprise
	static ORDER = 40;

	// Le tracé de l'éclair, du dessous du nuage (0) au crâne (-1), en parts de sa longueur, puis l'écart en travers du trait,
	// en hauteurs de ciel
	static TRACE = [[0, 0], [-.13, -.3], [.05, -.36], [-.1, -.64], [.06, -.7], [-.04, -.9], [0, -1]];

	// La hauteur du ciel, en hauteurs de la personne : sans nuage dans le plan du dessin, l'éclair en tombe droit. Elle donne
	// aussi sa largeur et ses brisures, quelle que soit sa longueur : un nuage lointain l'allonge sans l'épaissir. La largeur,
	// en hauteurs de ciel, va de la première valeur plus la seconde sous le nuage à la seconde seule sur le crâne
	static SKY = 4;
	static WIDTH = [.04, .006];

	// La largeur la plus mince du trait à l'écran, en pixels, sous le nuage puis sur le crâne. Celui de la maquette mesure sur la
	// 6920 1,4 puis 0,18 px à 1 854 px de large, 0,61 puis 0,08 px à 360 : sous le pixel, un trait scintille ou disparait. Deux
	// pixels sous le nuage, parce que le lissage étale un trait d'un pixel sur deux à demi-teinte et le pâlit ; un sur le crâne,
	// où la pointe entre dans l'étoile
	static FLOOR = [2, 1];

	// Le dessin, pieds à l'origine, sur une hauteur de 1 : le sommet du crâne, puis le milieu de l'étoile
	static CROWN = .985;
	static STAR = .55;

	// Le squelette : chaque membre va de l'épaule ou de la hanche au coude ou au genou, puis à la main ou à la cheville. Les
	// bras sont levés, la jambe droite se replie vers l'arrière, le pied à mi-mollet de l'autre
	static LIMBS = [
		[[-.13, .72], [-.25, .85], [-.29, 1]], [[.13, .72], [.26, .84], [.28, .99]],
		[[-.06, .41], [-.08, .21], [-.09, .04]], [[.06, .41], [.19, .27], [.1, .12]]
	];
	static FEET = [[[-.09, .03], [-.17, .02]], [[.1, .11], [.17, .07]]];

	// Les branches de l'étoile, inégales : une étoile parfaite se lit comme une construction. Elle tient dans un peu plus que la
	// hauteur de la personne : plus grande, elle cacherait les gens et les étals voisins
	static RAYS = [.66, .54, .62, .57, .69, .51, .64, .59, .56, .67, .52, .61];

	// La hauteur du sommet du crâne au-dessus du pivot de la tête, en mètres du personnage : où l'éclair vise dans l'image
	static AIM = .3;

	/**
	 * Les pièces du dessin, sous leur nom de `COLORS`, chacune en sommets de triangles dans le plan du dessin.
	 */
	static getDrawing() {

		const shape = () => {

			const vertices = [];

			const self = {
				vertices,
				segment([fromX, fromY], [toX, toY], width) {
					const length = Math.hypot(toX - fromX, toY - fromY);
					const [normalX, normalY] = [-(toY - fromY) / length * width / 2, (toX - fromX) / length * width / 2];
					vertices.push(fromX + normalX, fromY + normalY, 0, fromX - normalX, fromY - normalY, 0, toX + normalX, toY + normalY, 0, toX + normalX, toY + normalY, 0, fromX - normalX, fromY - normalY, 0, toX - normalX, toY - normalY, 0);
					return self;
				},
				// Un contour convexe, en éventail depuis son premier point
				polygon(points) {
					for(let index = 1; index + 1 < points.length; index++) {
						vertices.push(...points[0], 0, ...points[index], 0, ...points[index + 1], 0);
					}
					return self;
				},
				disc([x, y], radius, count) {
					for(let index = 0; index < count; index++) {
						const [from, to] = [index / count * Math.PI * 2, (index + 1) / count * Math.PI * 2];
						vertices.push(x, y, 0, x + Math.cos(from) * radius, y + Math.sin(from) * radius, 0, x + Math.cos(to) * radius, y + Math.sin(to) * radius, 0);
					}
					return self;
				},
				star([x, y], rays, hollow) {
					rays.forEach((ray, index) => {
						const [from, middle, to] = [index, index + .5, index + 1].map(step => step / rays.length * Math.PI * 2);
						const next = rays[(index + 1) % rays.length];
						vertices.push(x, y, 0, x + Math.cos(from) * ray, y + Math.sin(from) * ray, 0, x + Math.cos(middle) * hollow, y + Math.sin(middle) * hollow, 0);
						vertices.push(x, y, 0, x + Math.cos(middle) * hollow, y + Math.sin(middle) * hollow, 0, x + Math.cos(to) * next, y + Math.sin(to) * next, 0);
					});
					return self;
				}
			};

			return self;

		};

		const { LIMBS, FEET, RAYS, STAR, CROWN, SKY } = TownLightning;

		// La silhouette : la chair autour des os
		const flesh = shape().disc([0, .86], .125, 12).segment([0, .8], [0, .7], .09).polygon([[-.15, .77], [.15, .77], [.1, .46], [.1, .38], [-.1, .38], [-.1, .46]]);

		for(const [shoulder, elbow, hand] of LIMBS) {
			flesh.segment(shoulder, elbow, .09).segment(elbow, hand, .08).disc(elbow, .045, 6);
		}

		for(const [, , hand] of LIMBS.slice(0, 2)) {
			flesh.disc(hand, .05, 6);
		}

		for(const [ankle, toe] of FEET) {
			flesh.segment(ankle, toe, .06);
		}

		const bones = shape().disc([0, .87], .095, 10).segment([-.045, .785], [.045, .785], .03).segment([0, .76], [0, .44], .026).segment([-.12, .735], [.12, .735], .02).segment([-.075, .42], [.075, .42], .05);

		for(const [y, half] of [[.69, .095], [.63, .09], [.57, .075]]) {
			bones.segment([-half, y], [half, y], .022);
		}

		for(const [shoulder, elbow, hand] of LIMBS) {
			bones.segment(shoulder, elbow, .028).segment(elbow, hand, .026).disc(hand, .028, 6);
		}

		for(const [ankle, toe] of FEET) {
			bones.segment(ankle, toe, .022);
		}

		const sockets = shape().disc([-.038, .88], .026, 8).disc([.038, .88], .026, 8).segment([0, .845], [0, .825], .018);

		const bolt = [];
		TownLightning.trace(bolt, [0, CROWN + SKY]);

		return {
			rim: shape().star([0, STAR], RAYS.map(ray => ray * 1.14), .41).vertices,
			star: shape().star([0, STAR], RAYS, .36).vertices,
			bolt,
			flesh: flesh.vertices,
			bones: bones.vertices,
			sockets: sockets.vertices
		};

	}

	/**
	 * Écrit dans `vertices` l'éclair du point `[x, y]` du plan du dessin, en hauteurs de la personne, à son crâne : large
	 * sous le nuage, en pointe sur le crâne, sans jamais s'amincir à rien, toujours en autant de sommets. `floor` est la
	 * largeur la plus mince sous le nuage puis sur le crâne, dans les mêmes unités.
	 */
	static trace(vertices, [x, y], [floorWide, floorTip] = [0, 0]) {

		const { TRACE, SKY, WIDTH: [wide, tip], CROWN } = TownLightning;
		const steps = TRACE.length - 1;
		const [downX, downY] = [x, y - CROWN];
		const length = Math.hypot(downX, downY);
		const [acrossX, acrossY] = [-downY / length, downX / length];

		// Le point de rang `index` du tracé, le long du trait du nuage au crâne, écarté en travers de sa brisure
		const point = (index, side) => {
			const [swing, along] = TRACE[index];
			const share = 1 - index / steps;
			const gap = swing * SKY + side * Math.max(SKY * (wide * share + tip), (floorWide * share + floorTip * (1 - share)) / 2);
			return [x + downX * along + acrossX * gap, y + downY * along + acrossY * gap];
		};

		vertices.length = 0;

		for(let index = 0; index < steps; index++) {
			for(const [rank, side] of [[index, -1], [index, 1], [index + 1, 1], [index, -1], [index + 1, 1], [index + 1, -1]]) {
				vertices.push(...point(rank, side), 0);
			}
		}

	}

	/**
	 * `season` porte les nuages, déjà posés, `people` les gens du bourg, `moving` dit si un clic lâche la foudre (faux sous
	 * `prefers-reduced-motion`).
	 */
	constructor(THREE, { season, people, moving }) {

		this.season = season;
		this.moving = moving;

		this.people = people;

		this.root = new THREE.Group();

		// Transparentes, bien qu'opaques : elles passent ainsi après la bâche des serres, rendue après tout ce qui est opaque
		this.materials = new Map(Object.values(TownLightning.COLORS).map(color => [color, new THREE.MeshBasicMaterial({ color, side: THREE.DoubleSide, fog: false, transparent: true, depthTest: false, depthWrite: false })]));

		// Un dessin par nuage, alloué une fois : une frappe ne réécrit que les sommets de son éclair
		this.bolts = season.clouds.map(() => {

			const drawing = new THREE.Group();
			const pieces = {};

			Object.entries(TownLightning.getDrawing()).forEach(([name, vertices], rank) => {

				const geometry = new THREE.BufferGeometry();
				geometry.setAttribute('position', new THREE.Float32BufferAttribute(vertices, 3));

				const mesh = new THREE.Mesh(geometry, this.materials.get(TownLightning.COLORS[name]));
				mesh.renderOrder = TownLightning.ORDER + rank;

				// Le dessin se tourne vers la caméra à chaque image : sa boite de départ ne dirait rien de sa place
				mesh.frustumCulled = false;

				drawing.add(pieces[name] = mesh);

			});

			drawing.visible = false;
			this.root.add(drawing);

			return { drawing, pieces, started: -Infinity, head: null, figure: null };

		});

		this.armed = new Set();

		// Les gens effacés, chacun avec ses maillages et leur matière d'avant, et la copie effacée de chaque matière : une
		// personne effacée garde son ombre au sol, qui se calcule à part, avec la profondeur seule
		this.erased = new Map();
		this.copies = new Map();

		this.vertices = [];
		this.width = 0;
		this.point = new THREE.Vector3();
		this.foot = new THREE.Vector3();
		this.view = new THREE.Vector3();
		this.plane = new THREE.Plane();
		this.ray = new THREE.Ray();
		this.box = new THREE.Box3();
		this.size = new THREE.Vector3();

	}

	/**
	 * La largeur du canevas, en pixels, d'où le trait tire sa largeur la plus mince.
	 */
	resize(width) {
		this.width = width;
	}

	/**
	 * Arme la frappe du nuage de rang `index`, au clic.
	 */
	arm(index) {

		if(this.moving) {
			this.armed.add(index);
		}

	}

	/**
	 * La foudre à l'instant `now` de l'horloge de la page, en millisecondes, vue par `camera`, après que les gens ont pris
	 * leur pas de cette image.
	 */
	update(now, camera) {

		const seconds = now / 1000;

		camera.updateMatrixWorld();

		// Un clic ne relance pas la frappe d'un nuage qui n'a pas fini de tomber
		for(const index of this.armed) {

			const bolt = this.bolts[index];

			if(seconds - bolt.started > TownLightning.LENGTH) {

				const head = this.aim(index, camera);

				if(head !== null) {

					bolt.started = seconds;
					bolt.head = head;
					bolt.figure = this.people.getFigure(head);

					// Le dessin prend la hauteur de la personne, ce qu'elle tient compris, au moment du coup
					bolt.drawing.scale.setScalar(this.box.setFromObject(bolt.figure.root).getSize(this.size).y);

					this.season.shade(index, true);

				}

			}

		}

		this.armed.clear();

		const { SKELETON: [start, end], CRACKLE, CRACKLE_LENGTH, GAP: [from, to], STROKE, BEAT: [amplitude, speed], STAR } = TownLightning;
		const erasing = new Map();

		// La personne frappée est surprise de l'éclair jusqu'à ce que son squelette s'efface (`effets.js:238`). Deux nuages
		// peuvent frapper la même : elle le reste tant que l'un des deux squelettes se montre, sans que le premier qui finit
		// lui rende son visage
		const struck = new Map();

		for(const bolt of this.bolts.filter(({ head }) => head !== null)) {
			struck.set(bolt.head, struck.get(bolt.head) === true || (seconds - bolt.started < end));
		}

		struck.forEach((surprised, head) => this.people.feel(head, surprised ? TownPeople.STRUCK_MOOD : null));

		this.bolts.forEach((bolt, index) => {

			if(bolt.head === null) {
				return;
			}

			const age = seconds - bolt.started;
			const { drawing, pieces } = bolt;

			if(age > TownLightning.LENGTH) {
				bolt.head = null;
				bolt.figure = null;
				drawing.visible = false;
				this.season.shade(index, false);
				return;
			}

			const skeleton = (age >= start && age < end);
			const crackling = (skeleton && CRACKLE.some(at => age >= at && age < at + CRACKLE_LENGTH));

			drawing.visible = true;
			pieces.bolt.visible = (age < STROKE && (age <= from || age >= to));
			pieces.rim.visible = pieces.star.visible = skeleton;
			pieces.flesh.visible = pieces.bones.visible = pieces.sockets.visible = (skeleton && crackling === false);

			const beat = 1 + amplitude * Math.sin(age * speed);

			for(const mesh of [pieces.rim, pieces.star]) {
				mesh.scale.setScalar(beat);
				mesh.position.y = STAR * (1 - beat);
			}

			// Aux pieds de la personne, à son pas de cette image, face à la caméra
			bolt.figure.root.getWorldPosition(drawing.position);
			drawing.quaternion.copy(camera.quaternion);
			drawing.updateMatrixWorld(true);

			if(pieces.bolt.visible) {
				this.draw(bolt, index, camera);
			}

			if(pieces.flesh.visible) {
				erasing.set(bolt.figure.root, bolt.figure.kept);
			}

		});

		this.erase(erasing);

	}

	/**
	 * La tête que vise le nuage de rang `index` : parmi celles des gens du bourg que l'image tient, la plus proche du dessous
	 * du nuage. Null quand aucune n'est dans l'image, ou que le dessous du nuage n'y est pas : un nuage qui dépasse du haut
	 * de l'image lâcherait un éclair venu d'en dehors.
	 */
	aim(index, camera) {

		const foot = this.season.getFoot(index, this.foot);

		if(TownLightning.isFramed(foot, camera) === false) {
			return null;
		}

		let nearest = null;
		let distance = Infinity;

		for(const head of this.people.getHeads()) {

			if(TownLightning.isFramed(this.crown(head, this.point), camera) === false) {
				continue;
			}

			const between = this.point.distanceTo(foot);

			if(between < distance) {
				nearest = head;
				distance = between;
			}

		}

		return nearest;

	}

	/**
	 * Si le point `point` de la scène tombe dans l'image de `camera`.
	 */
	static isFramed(point, camera) {

		const { x, y, z } = point.clone().project(camera);

		return (Math.abs(x) <= 1 && Math.abs(y) <= 1 && Math.abs(z) <= 1);

	}

	/**
	 * Le sommet du crâne de la tête `head`, dans le repère de la scène.
	 */
	crown(head, target) {

		head.getWorldPosition(target);
		head.getWorldScale(this.size);

		return target.setY(target.y + TownLightning.AIM * this.size.y);

	}

	/**
	 * Réécrit l'éclair de `bolt` du nuage de rang `index` là où l'image le montre : le rayon de la caméra vers le dessous du
	 * nuage, coupé par le plan du dessin. Le nuage avance avec le vent, le trait le suit.
	 */
	draw(bolt, index, camera) {

		const top = this.season.getFoot(index, this.point);

		this.plane.setFromNormalAndCoplanarPoint(camera.getWorldDirection(this.view), bolt.drawing.position);
		this.ray.origin.copy(camera.position);
		this.ray.direction.copy(top).sub(camera.position).normalize();

		if(this.ray.intersectPlane(this.plane, top) === null) {
			return;
		}

		bolt.drawing.worldToLocal(top);

		// Les pixels de l'image par unité du dessin, en travers, à la place de la personne
		const origin = bolt.drawing.localToWorld(this.view.set(0, 0, 0)).project(camera).x;
		const across = (bolt.drawing.localToWorld(this.foot.set(1, 0, 0)).project(camera).x - origin) * this.width / 2;

		TownLightning.trace(this.vertices, [top.x, top.y], TownLightning.FLOOR.map(pixels => pixels / Math.abs(across)));

		const position = bolt.pieces.bolt.geometry.attributes.position;
		position.array.set(this.vertices);
		position.needsUpdate = true;

	}

	/**
	 * Efface les gens de `erasing`, chacun sous sa racine avec ce qu'il tient ou pousse et qui reste à sa place, et rend leur
	 * apparence à ceux qui n'y sont plus.
	 */
	erase(erasing) {

		for(const [root, meshes] of this.erased) {
			if(erasing.has(root) === false) {
				meshes.forEach(([mesh, material]) => mesh.material = material);
				this.erased.delete(root);
			}
		}

		for(const [root, kept] of erasing) {

			if(this.erased.has(root)) {
				continue;
			}

			const meshes = [];
			const walk = object => {

				if(kept.includes(object)) {
					return;
				}

				if(object.isMesh) {
					meshes.push([object, object.material]);
				}

				object.children.forEach(walk);

			};

			walk(root);

			meshes.forEach(([mesh, material]) => mesh.material = this.getCopy(material));
			this.erased.set(root, meshes);

		}

	}

	// La matière `material` qui ne s'écrit plus à l'écran, une copie par matière
	getCopy(material) {

		if(this.copies.has(material) === false) {
			const copy = material.clone();
			copy.colorWrite = false;
			copy.depthWrite = false;
			this.copies.set(material, copy);
		}

		return this.copies.get(material);

	}

	dispose() {
		this.erase(new Map());
		[...this.materials.values(), ...this.copies.values()].forEach(material => material.dispose());
	}

}

/**
 * La montgolfière : quand la lecture atteint le 15 décembre de l'exercice, elle traverse l'image de la vue de départ, ses deux
 * passagers dans sa nacelle, apparue et disparue d'un pouf (`getCourse()`). Cliquée, son brûleur crache, elle monte puis
 * redescend, et ses passagers saluent, sans fiche.
 *
 * Son vol se trace en pixels (`trace()`), et chaque point s'en reporte dans le monde depuis l'œil de la vue de départ, à
 * chaque image : posé une fois pour toutes dans le monde, il sortirait de sa place entre l'enseigne et les boutons dès que la
 * fiche fait glisser le cadre. Quand on se promène, elle reste où ce report la pose.
 *
 * Son vol suit l'horloge de la page et non la lecture : le retour de la lecture au début de l'exercice ne la coupe pas, seul
 * un mois choisi avant le 15 décembre l'efface. Un 15 décembre atteint pendant un vol ne la relance pas. Sous
 * `prefers-reduced-motion`, elle ne passe pas, comme les hirondelles.
 *
 * Elle est un modèle de la paire du bourg, sur les matières de son cache, rendues avec lui. Ses passagers sont des
 * personnages de la même paire, montés par la fabrique du socle comme la présidente (`mount()`), une fois chargée : ils se
 * peignent par sommet, sur une matière à elle, que `dispose()` rend. Leurs géométries sont dans la scène, que
 * `TownScene.close()` parcourt pour les rendre.
 */
class TownBalloon {

	// Ce que la scène lit dans les modèles : l'os de la flamme, les deux places de la nacelle, et les os de chaque passager qui
	// bougent, le buste, la tête et les deux bras. PlaceSentinel les tient face à la cuisson
	static NAMES = {
		montgolfiere: { bones: ['flamme'], anchors: ['passager-g', 'passager-d'] },
		'passager-g': { bones: ['torse', 'tete', 'brasG', 'brasD'], anchors: [] },
		'passager-d': { bones: ['torse', 'tete', 'brasG', 'brasD'], anchors: [] }
	};

	// Chaque passager, sa place dans la nacelle, le bras qu'il lève, celui du côté du vide, et l'autre, du côté de son voisin :
	// `way` est le sens où le bras se lève, et la tête se tourne à l'opposé pendant le salut. `phase` décale leurs gestes,
	// pour qu'ils ne regardent pas ensemble du même côté
	static CREW = [
		{ slug: 'passager-g', anchor: 'passager-g', arm: 'brasG', other: 'brasD', way: 1, phase: 0 },
		{ slug: 'passager-d', anchor: 'passager-d', arm: 'brasD', other: 'brasG', way: -1, phase: 2.1 }
	];

	// Sa taille dans le bourg, 30 m du pied de la nacelle au sommet de l'enveloppe, celle de la maquette (`GROSSIE`), et celle
	// de ses passagers dans la nacelle, à l'échelle du modèle
	static SCALE = 3.2;
	static SEAT = .58;

	// Le jour de décembre où elle part
	static DAY = 15;

	// Son vol, celui de la maquette : l'altitude du pied de la nacelle, en mètres, la durée du tracé entier, en secondes, qui
	// commence et finit à `OVERFLOW` pixels hors de l'image, où elle apparait et disparait à `INSIDE` pixels des bords, à
	// `AIR` pixels de ce qu'elle longe
	static ALTITUDE = 60;
	static FLIGHT = 50;
	static OVERFLOW = 90;
	static INSIDE = 80;
	static AIR = 12;

	// Un tracé posé pendant le vol se rejoint en `GLIDE` secondes, depuis là où elle était, au lieu d'y sauter
	static GLIDE = 1.5;

	// Le carré de l'écart, en mètres, sous lequel un tracé neuf rejoint le pied de la nacelle sans glisser
	static STILL = 1e-6;

	// Les passes au plus qui abaissent le tracé sous les boites qu'il évite (`getCourse()`)
	static PASSES = 16;

	// Les pas où se mesure le vol de repli (`getFallbackSteps()`)
	static STEPS = 200;

	// Tant qu'aucun tracé n'est posé, une ligne droite au nord du plateau, derrière l'enseigne, en mètres
	static LINE = { from: -620, to: 620, y: 30, z: -240 };

	// Le pouf : sa durée, en secondes, ses bouffées et leur couleur, le crème des plaques du bourg
	static POUF = 1.4;
	static PUFFS = 7;
	static PUFF = '#fbf6ea';

	// Cliquée : le temps que crache le brûleur, celui de la montée et de la descente, en secondes, et la hauteur prise, en
	// mètres
	static BURN = 3.6;
	static CLIMB = 8;
	static RISE = 15;

	// La lueur du brûleur sur l'enveloppe pendant la chauffe : sa couleur, sa force quand la flamme est la plus haute, et la part
	// de la hauteur de l'enveloppe, depuis la bouche, où elle s'éteint. La veilleuse ne luit pas, sa flamme reste dans la gorge
	static GLOW = { color: '#ff7a1f', strength: 1.2, reach: .7 };

	// Son balancement au-dessus et au-dessous de son vol, en mètres
	static BOB = 1.2;

	// Le salut des passagers au clic, `salutNacelle` de la maquette : sa durée, en secondes, le bras levé, en radians depuis
	// le bras tombant, la main qui s'agite autour sans que le corps rebondisse, et le bras porté en avant pour passer
	// par-dessus le bord. La tête se tourne de `LOOK` vers le voisin et le buste se renverse de `LEAN`, le visage joyeux.
	// Le bras monte plus haut qu'à la maquette (1,8 et 0,3) : presque à l'horizontale, il se couchait sur le bord et ne se
	// lisait pas de la caméra du bourg. Levé à 2,6, la main passe plus de 0,3 m au-dessus du bord
	static WAVE = 3;
	static RAISE = [2.6, .2];
	static REACH = -.15;
	static LOOK = .2;
	static LEAN = -.05;

	// Au repos, `attend` de la maquette : la tête qui regarde d'un côté puis de l'autre, le buste et les bras qui se
	// balancent à peine, en radians
	static IDLE = { look: .55, sway: .03, swing: .06 };

	/**
	 * Les instants de la lecture, en secondes, où l'exercice de mois `months` (`AAAA-MM`) atteint un 15 décembre, comme
	 * `TownSeason.getDate()` compte les jours : dans l'ordre de l'exercice, jamais par le numéro du mois.
	 */
	static getPassages(months, monthLength) {
		return months.flatMap((month, index) => month.endsWith('-12') ? [(index + (TownBalloon.DAY - 1) / 31) * monthLength] : []);
	}

	/**
	 * Le point du ciel à l'altitude du vol que l'œil `eye` voit au pixel (`x`, `y`) d'un canevas de `width` × `height`, écrit
	 * dans `target`. `ray` est un vecteur de travail.
	 */
	static toSky(eye, x, y, { width, height }, target, ray) {

		ray.set(x / width * 2 - 1, 1 - y / height * 2, .5).unproject(eye).sub(eye.position);

		return target.copy(eye.position).addScaledVector(ray, (TownBalloon.ALTITUDE - eye.position.y) / ray.y);

	}

	/**
	 * Le vol dans l'image de la vue de départ vue par `eye`, sur un canevas de `size`, comme la maquette (`tracerLeVol()`,
	 * `main.js`) : il entre par la gauche sous l'en-tête `head` et sous la carte du dernier jour `card`, qui tient le même
	 * coin, monte par-dessus le quai et le haut de l'enseigne `sign`, redescend sous les boutons des vues `tools` et sort par la
	 * droite ; sans plan, au-dessus de `families`, les étiquettes du quai, et de `plates`, le choix du jeu de l'étalage. Il
	 * évite les boites de `covers`, par-dessus quand il y tient sous l'en-tête, les boutons et le haut du canevas, et dessous
	 * sinon, sauf si le dessous la ferait descendre sous `bound`, la borne du bas du ciel, ou sous le bas du canevas sans
	 * borne : la montgolfière traverse alors la boite, sur le vol qu'elle aurait sans `card` ni `covers`. Les boites sont en
	 * pixels du canevas, centrées, null hors de lui.
	 * `reach` donne sa hauteur et son rayon dans le bourg. Rend la courbe du pied de la nacelle, paramétrée à vitesse
	 * constante, et les parts de sa longueur où elle entre dans l'image et en sort, `{ curve, from, to }`.
	 */
	static getCourse(THREE, eye, size, { head, card = null, tools, sign, families = [], plates = [], covers = [], bound = null }, reach) {

		const { width, height } = size;
		const { OVERFLOW, INSIDE, AIR } = TownBalloon;
		const clamp = (value, min, max) => Math.min(max, Math.max(min, value));
		const edges = ({ x, y, width, height }) => ({ left: x - width / 2, top: y - height / 2, right: x + width / 2, bottom: y + height / 2 });
		const ray = new THREE.Vector3();
		const point = new THREE.Vector3();
		const toScreenY = at => (1 - point.copy(at).project(eye).y) / 2 * height;

		// Sans en-tête ni boutons sur le canevas, elle longe les coins du haut. La carte du dernier jour se pose dans le coin de
		// l'en-tête : le coin tient de l'une et de l'autre
		const corners = [head, card].filter(box => box !== null).map(edges);
		const top = (corners.length === 0) ? { right: 0, bottom: 0 } : { right: Math.max(...corners.map(box => box.right)), bottom: Math.max(...corners.map(box => box.bottom)) };
		const corner = (tools === null) ? { left: width, bottom: 0 } : edges(tools);
		const signTop = sign ?? top.bottom + 60;

		// Sa hauteur et sa demi-largeur à l'écran, mesurées là où elle passe sous l'en-tête
		const foot = TownBalloon.toSky(eye, top.right, top.bottom + 140, size, new THREE.Vector3(), ray);
		const tall = toScreenY(foot) - toScreenY(foot.clone().setY(TownBalloon.ALTITUDE + reach.height));
		const half = tall * reach.radius / reach.height;

		// Le bas de la montée, sous l'en-tête, et son haut. La carte descend bien plus bas que l'en-tête, et une montée partie
		// de dessous elle couperait son bord : elle part de sa droite, comme sans plan sous les familles du quai
		const lowX = Math.min(top.right + 60, width * .3);
		let low = [(card === null) ? lowX : Math.max(lowX, top.right + half + AIR), top.bottom + 50 + tall];
		let high = [Math.min(top.right + 190, width * .45), Math.max(signTop - 30, 100)];

		// Sans plan, la famille la plus à l'ouest monte dans le couloir de la montée : elle passe sous celles qui débordent sur
		// le bas de la montée, ne monte qu'une fois sortie de dessous l'en-tête, presque droit, et finit au-dessus de la plus
		// haute. `AIR` couvre ce que leur montant, plus long en fin d'année, les fait bouger
		if(families.length > 0) {

			const boxes = families.map(edges);
			const ceiling = Math.min(high[1], Math.min(...boxes.map(box => box.top)) - AIR);
			const x = Math.max(lowX, top.right + half + AIR);
			const under = boxes.filter(box => box.left < x + half + AIR).map(box => box.bottom + AIR);

			low = [x, Math.max(top.bottom + 50, ...under) + tall];
			high = [clamp(Math.min(...boxes.map(box => box.left)) - half - AIR, x + (low[1] - ceiling) * .25, high[0]), ceiling];

		}

		const points = [
			[-OVERFLOW, low[1]],
			low,
			high,
			[width * .6, high[1] + 10],
			[corner.left - 110, signTop - 9],
			[corner.left - 48, corner.bottom + 16 + tall],
			[width + OVERFLOW, corner.bottom + 60 + tall]
		].map(([x, y]) => new THREE.Vector3(x, y, 0));

		// Sur un canevas étroit dont les boutons des vues tiennent le coin, la descente partirait en deçà de la montée : chaque
		// point se tient au moins à l'abscisse du précédent, sinon le vol reculerait, et `reachX()` cherche ses bords sur un
		// tracé qui va de gauche à droite
		for(let index = 1; index < points.length; index++) {
			points[index].x = Math.max(points[index].x, points[index - 1].x);
		}

		const curve = new THREE.CatmullRomCurve3(points, false, 'centripetal');
		const sample = new THREE.Vector3();

		// Le bas de sa boite à l'écran est le bord de son cercle le plus proche de l'œil, plus bas que le pied de la nacelle
		const base = TownBalloon.toSky(eye, low[0], low[1], size, new THREE.Vector3(), ray);
		const front = toScreenY(base.clone().add(eye.position.clone().sub(base).setY(0).setLength(reach.radius))) - low[1];

		// Sans plan, elle passe au-dessus du choix du jeu de l'étalage, que l'arrivée sur le bas de la montée survole : c'est
		// le tracé posé qui se mesure, plaque par plaque, et l'arrivée entière remonte de ce qui manque
		if(plates.length > 0) {

			const boxes = plates.map(edges);

			let missing = 0;

			for(let step = 0; step <= 200; step++) {

				curve.getPoint(step / 200, sample);

				for(const box of boxes) {
					if(sample.x + half > box.left && sample.x - half < box.right) {
						missing = Math.max(missing, sample.y + front + AIR - box.top);
					}
				}

			}

			if(missing > 0) {
				points[0].y -= missing;
				points[1].y -= missing;
				curve.updateArcLengths();
			}

		}

		// Plus près de l'œil, elle est plus grande que là où le reste du tracé la mesure
		const reckon = TownBalloon.getReckoner(THREE, eye, size, reach);

		// Le plus haut où peut se tenir son pied, de taille `sized`, à `air` pixels du haut du canevas, et de l'en-tête ou des
		// boutons des vues quand elle passe à leur aplomb entre les abscisses `left` et `right`
		const ceilingAt = (left, right, sized, air) => Math.max(sized.tall + air, ...[
			[left - air - sized.half < top.right, top.bottom],
			[right + air + sized.half > corner.left, corner.bottom]
		].filter(([near]) => near).map(([, bottom]) => bottom + air + sized.tall));

		// Elle passe au-dessus de ce que `covers` pose sur le canevas, où elle se cacherait, quand elle y tient sous ce plafond,
		// et dessous sinon. Le dessus est le plus court chemin pour une étiquette posée bas, et le dessous le seul pour une
		// boite collée en haut
		const boxes = covers.map(edges).map(box => {
			const sized = reckon((box.left + box.right) / 2, box.top - AIR);
			return { ...box, over: box.top - AIR - sized.front >= ceilingAt(box.left, box.right, sized, AIR) };
		});

		const start = points.map(point => point.y);
		const startPath = Array.from({ length: 201 }, (_, step) => curve.getPoint(step / 200, new THREE.Vector3()));

		// Un point du tracé dont la boite touche l'une d'elles déplace les deux points de son segment, chacun de ce qui lui
		// manque au prorata de sa proximité, pour ne pas emmener loin de la boite un point qui en est loin. Une courbe de
		// Catmull-Rom passe par ses points mais s'arrondit entre eux : déplacer deux points déplace moins le milieu de leur
		// segment, qui peut toucher encore, d'où une nouvelle passe tant qu'un point touche. Elle passe en dernier : rien de
		// ce qui la suit ne ramène le tracé sur une boite
		for(let pass = 0; pass < TownBalloon.PASSES && boxes.length > 0; pass++) {

			const floors = points.map(point => point.y);
			const roofs = points.map(point => point.y);
			const before = [];
			const lifting = new Set();

			for(let step = 0; step <= 200; step++) {

				curve.getPoint(step / 200, sample);
				before.push(sample.clone());

				const along = step / 200 * (points.length - 1);
				const segment = Math.min(points.length - 2, Math.floor(along));
				const share = along - segment;
				const sized = reckon(sample.x, sample.y);

				for(const box of boxes) {

					if(sample.x + sized.half > box.left - AIR && sample.x - sized.half < box.right + AIR && sample.y - sized.tall < box.bottom + AIR && sample.y + sized.front > box.top - AIR) {

						if(box.over) {
							const missing = sample.y + sized.front - (box.top - AIR);
							roofs[segment] = Math.min(roofs[segment], points[segment].y - missing * (1 - share));
							roofs[segment + 1] = Math.min(roofs[segment + 1], points[segment + 1].y - missing * share);
							lifting.add(box);
						} else {
							const missing = box.bottom + AIR + sized.tall - sample.y;
							floors[segment] = Math.max(floors[segment], points[segment].y + missing * (1 - share));
							floors[segment + 1] = Math.max(floors[segment + 1], points[segment + 1].y + missing * share);
						}

					}

				}

			}

			// Un point qu'une boite abaisse et qu'une autre remonte passe sous la première : dessous, rien ne la borne
			const places = points.map((point, index) => (floors[index] !== point.y) ? floors[index] : roofs[index]);

			if(places.every((place, index) => place === points[index].y)) {
				break;
			}

			points.forEach((point, index) => point.y = places[index]);
			curve.updateArcLengths();

			// Le dessus d'une boite se juge à son aplomb, mais le prorata remonte aussi les deux bouts de chaque segment, et la
			// courbe avec eux, loin d'elle : jusque sous l'en-tête ou les boutons des vues. Là où la courbe remontée, dans
			// l'image, les touche, sans plus d'air, les boites qui la remontent passent dessous, et le tracé reprend d'avant
			// `covers`, pour que rien de ce qu'elles ont remonté ne reste
			const crossed = lifting.size > 0 && before.some((was, step) => {
				curve.getPoint(step / 200, sample);
				const sized = reckon(sample.x, sample.y);
				return sample.x + sized.half > 0 && sample.x - sized.half < width && sample.y < was.y && sample.y < ceilingAt(sample.x, sample.x, sized, 0);
			});

			if(crossed) {
				lifting.forEach(box => box.over = false);
				points.forEach((point, index) => point.y = start[index]);
				curve.updateArcLengths();
			}

		}

		// Une boite qu'elle ne peut passer ni dessus ni dessous sans quitter le ciel ne compte pas : l'étiquette ne la cache
		// qu'un instant, quand l'éviter la poserait sur l'étalage ou la barre de lecture. Ce dessous se juge sur le tracé fini,
		// pas au bord de la boite, parce que la nacelle grandit en descendant et que le prorata des passes creuse encore : là où,
		// dans l'image, il la descend plus bas que le tracé d'avant `covers` et pose le bas de sa boite sous la borne, elle
		// reprend le vol qu'elle aurait sans la carte ni les boites : ne pouvant les éviter toutes, elle ne fait de détour pour
		// aucune, et la carte en fin d'année comme l'étiquette au passage ne la cachent qu'un instant
		const sunk = boxes.some(box => box.over === false) && startPath.some((was, step) => {
			curve.getPoint(step / 200, sample);
			const sized = reckon(sample.x, sample.y);
			return sample.x + sized.half > 0 && sample.x - sized.half < width && sample.y > was.y && sample.y + sized.front > (bound ?? height);
		});

		if(sunk) {
			return TownBalloon.getCourse(THREE, eye, size, { head, tools, sign, families, plates }, reach);
		}

		// La part de la longueur où le tracé passe à `x` pixels, par dichotomie : il va de gauche à droite
		const reachX = x => {

			let [before, after] = [0, 1];

			for(let step = 0; step < 24; step++) {

				const middle = (before + after) / 2;

				if(curve.getPointAt(middle, sample).x < x) {
					before = middle;
				} else {
					after = middle;
				}

			}

			return (before + after) / 2;

		};

		return { curve, from: reachX(INSIDE), to: reachX(width - INSIDE) };

	}

	/**
	 * Ce que mesure `getCourse()` de la nacelle vue par `eye` sur un canevas de `size` : une fonction qui rend, quand son pied
	 * est au pixel `x`, `y`, sa hauteur `tall`, sa demi-largeur `half`, le bas de son cercle sous son pied `front` et ce dont
	 * ce dont son pied se déplace à l'écran au plus haut et au plus bas de son balancement, `climb` quand un clic la fait
	 * monter de `RISE`, `sink` sans clic.
	 */
	static getReckoner(THREE, eye, size, reach) {

		const ray = new THREE.Vector3();
		const point = new THREE.Vector3();
		const toScreenY = at => (1 - point.copy(at).project(eye).y) / 2 * size.height;
		const toScreenX = at => (point.copy(at).project(eye).x + 1) / 2 * size.width;
		const shift = (at, x, shown, altitude) => ({ x: toScreenX(at.clone().setY(altitude)) - x, y: toScreenY(at.clone().setY(altitude)) - shown });

		return (x, y) => {
			const at = TownBalloon.toSky(eye, x, y, size, new THREE.Vector3(), ray);
			const shown = toScreenY(at);
			const rise = shown - toScreenY(at.clone().setY(TownBalloon.ALTITUDE + reach.height));
			return { tall: rise, half: rise * reach.radius / reach.height, front: toScreenY(at.clone().add(eye.position.clone().sub(at).setY(0).setLength(reach.radius))) - shown, climb: shift(at, x, shown, TownBalloon.ALTITUDE + TownBalloon.RISE + TownBalloon.BOB), sink: shift(at, x, shown, TownBalloon.ALTITUDE - TownBalloon.BOB) };
		};

	}

	/**
	 * Pose le vol de la vue de départ vue par `eye`, sur un canevas de `size`, autour de `boxes` (`getCourse()`). Un tracé
	 * identique au précédent ne change rien. Un tracé neuf posé pendant le vol garde l'écart entre le pied de la nacelle à
	 * l'image d'avant et sa place sur lui au même instant, et le résorbe en `GLIDE` secondes : elle continue d'avancer en le
	 * rejoignant. Deux tracés posés entre deux images ne comptent que pour le dernier, et un retour au tracé d'avant n'a
	 * aucun écart à résorber. L'œil est gardé, et non copié : le report du vol dans le monde suit le cadre que la fiche fait
	 * glisser.
	 */
	trace(eye, size, boxes) {

		const course = { ...TownBalloon.getCourse(this.THREE, eye, size, boxes, this.reach), eye, size: { ...size } };

		if(this.course !== null && TownBalloon.isSameCourse(this.course, course)) {
			return;
		}

		this.course = course;

		// Hors vol, il n'y a rien à faire glisser. C'est le vol qui le dit et non la visibilité, qui ne retombe qu'à l'image
		// suivante quand `rewind()` l'efface
		if(this.flight === null) {
			return;
		}

		const progress = Math.min(this.getProgress(course.from, this.seconds), 1);
		const offset = this.foot.clone().sub(this.getPlace(progress, new this.THREE.Vector3()));

		this.glide = (offset.lengthSq() < TownBalloon.STILL) ? null : { offset, since: null };

	}

	/**
	 * La boite de la nacelle que mesure `getReckoner()` à chacun des `STEPS` pas de la part du vol qui est dans l'image, vue
	 * par `eye` sur un canevas de `size`, sur le vol que `getCourse()` rend sans carte du dernier jour ni boite à éviter, celui
	 * où elle se replie. Sa hauteur et son rayon sont ceux de son modèle (`reach`), au droit de son pied : la boite du modèle
	 * à l'écran la contient, et une étiquette qui ne contient aucune de ces boites ne cache jamais la nacelle en entier. Ce vol
	 * ne dépend d'aucune boite qu'elle évite : l'étiquette qui s'en sert pour se poser ne fait pas dépendre d'elle-même ce
	 * qu'elle lit. Pendant ses poufs, elle grandit depuis son pied ou rapetisse jusqu'à lui (`updatePouf()`) : toute boite qui
	 * contient son pied finit par la contenir entière, et le pas s'y réduit. Elle se balance de `BOB` autour de son vol, et un
	 * clic la fait monter de `RISE` à tout moment : chaque pas porte ce dont sa boite se déplace à l'écran au plus bas, `sink`,
	 * et au plus haut, `climb`, et la nacelle balaie tout l'écart entre les deux. Les boites sont en pixels du canevas,
	 * centrées.
	 */
	getFallbackSteps(eye, size, { head, tools, sign, families = [], plates = [] }) {

		const { curve, from, to } = TownBalloon.getCourse(this.THREE, eye, size, { head, tools, sign, families, plates }, this.reach);
		const reckon = TownBalloon.getReckoner(this.THREE, eye, size, this.reach);
		const point = new this.THREE.Vector3();

		// La part du vol que prend chaque pouf
		const pouf = TownBalloon.POUF / TownBalloon.FLIGHT;

		return Array.from({ length: TownBalloon.STEPS + 1 }, (_, step) => {

			const part = from + (to - from) * step / TownBalloon.STEPS;

			curve.getPointAt(part, point);

			const { tall, half, front, climb, sink } = reckon(point.x, point.y);

			if(part - from <= pouf || to - part <= pouf) {
				return { x: point.x, y: point.y, width: 0, height: 0, climb, sink };
			}

			return { x: point.x, y: point.y + (front - tall) / 2, width: 2 * half, height: tall + front, climb, sink };

		});

	}

	// La part du tracé qui part de `from` où en est le vol en cours à `seconds`
	getProgress(from, seconds) {
		return from + Math.max(0, seconds - this.flight.departure) / TownBalloon.FLIGHT;
	}

	// Deux tracés du même œil, sur un canevas de même taille, aux mêmes points et aux mêmes bords d'image
	static isSameCourse(course1, course2) {
		return course1.eye === course2.eye &&
			course1.size.width === course2.size.width &&
			course1.size.height === course2.size.height &&
			course1.from === course2.from &&
			course1.to === course2.to &&
			course1.curve.points.every((point, index) => point.equals(course2.curve.points[index]));
	}

	/**
	 * Si la boite `box` qu'elle évite a bougé depuis `kept`, celle que le vol a pris en compte, au point de devoir le retracer :
	 * l'une est là et l'autre non, ou l'un de ses bords a bougé de `AIR` pixels, la marge qu'elle garde. Une étiquette dont
	 * la place se reprend de quelques pixels d'une image à l'autre ne retrace rien. Les boites sont en pixels du canevas,
	 * centrées, ou null.
	 */
	static hasMoved(kept, box) {

		if(kept === null || box === null) {
			return kept !== box;
		}

		const edges = ({ x, y, width, height }) => [x - width / 2, y - height / 2, x + width / 2, y + height / 2];
		const before = edges(kept);

		return edges(box).some((edge, index) => Math.abs(edge - before[index]) >= TownBalloon.AIR);

	}

	/**
	 * Le pied de la nacelle à la part `progress` de son vol, écrit dans `target` : sur le tracé, ou la ligne droite sans tracé.
	 */
	getPlace(progress, target) {

		if(this.course === null) {
			const { from, to, y, z } = TownBalloon.LINE;
			return target.set(from + (to - from) * progress, y, z);
		}

		const { curve, eye, size } = this.course;

		curve.getPointAt(progress, this.point);

		return TownBalloon.toSky(eye, this.point.x, this.point.y, size, target, this.ray);

	}

	/**
	 * `build` monte un modèle de la paire du bourg, `material` rend la matière d'une couleur, `ramp` porte les marches du
	 * toon des personnages, `months` sont les mois de l'exercice et `monthLength` la durée d'un mois à l'écran, `time`
	 * l'instant de la lecture à l'ouverture, `moving` dit si elle passe (faux sous `prefers-reduced-motion`).
	 */
	constructor(THREE, { build, material, ramp, months, monthLength, time, moving }) {

		this.THREE = THREE;
		this.ramp = ramp;
		this.moving = moving;
		this.passages = TownBalloon.getPassages(months, monthLength);

		this.balloon = TownAnimals.assemble(THREE, material, build('montgolfiere'), color => color, false);
		this.balloon.root.userData.gesture = () => {
			if(this.moving) {
				this.armed = true;
			}
		};

		// La force de la lueur, que `update()` règle sur la chauffe, et les matières de l'enveloppe qui la portent
		this.glow = { value: 0 };
		this.glowing = this.makeGlow(THREE);

		// Les passagers, une fois montés (`mount()`), la fabrique qui les a montés et leur matière
		this.crew = [];
		this.figure = null;
		this.material = null;

		// Sa hauteur et son rayon dans le bourg, en mètres
		const box = new THREE.Box3().setFromObject(this.balloon.root);
		this.reach = { height: box.max.y * TownBalloon.SCALE, radius: Math.max(box.max.x, -box.min.x, box.max.z, -box.min.z) * TownBalloon.SCALE };

		// Les bouffées du pouf, à côté de la montgolfière et non sur elle, qui grandit et rapetisse pendant qu'elles gonflent.
		// Leur matière est du cache du bourg, et leur géométrie, dans la scène, se rend avec elle
		const puff = new THREE.IcosahedronGeometry(1, 0);
		this.puffs = Array.from({ length: TownBalloon.PUFFS }, () => new THREE.Mesh(puff, material(TownBalloon.PUFF)));

		this.root = new THREE.Group();
		this.root.add(this.balloon.root, ...this.puffs);
		this.root.visible = false;

		// Le vol tracé dans l'image (`trace()`), null tant que la scène n'en a posé aucun, et deux vecteurs de travail
		this.course = null;
		this.point = new THREE.Vector3();
		this.ray = new THREE.Vector3();

		// Le pied de la nacelle à la dernière image, sans son balancement, l'horloge de cette image, et le glissé vers un tracé
		// posé pendant le vol, `{ offset, since }`, null hors d'un glissé : `offset` est l'écart à résorber, `since` l'horloge
		// de sa première image
		this.foot = new THREE.Vector3();
		this.seconds = 0;
		this.glide = null;

		// Le vol en cours, `{ passage, departure }`, son départ en secondes de l'horloge, et la lecture à l'image d'avant. Avant
		// la première image, celle de l'ouverture tient lieu d'image d'avant : un mois choisi entre l'ouverture et cette image est
		// un passage comme un autre
		this.flight = null;
		this.last = time;

		this.armed = false;
		this.climbed = -Infinity;

	}

	/**
	 * Pose les deux passagers à leurs places de la nacelle, montés depuis `town`, la paire du bourg, par `figure`, la fabrique
	 * des personnages du socle, qui arrive après la montgolfière (`TownScene.populate()`). Ils n'ont rien en main, et la
	 * nacelle les tient sans ombre, comme elle. Un passager qui manque à la paire laisse sa place vide.
	 */
	mount(figure, town) {

		this.figure = figure;
		this.material = new this.THREE.MeshToonMaterial({ vertexColors: true, gradientMap: this.ramp });

		this.crew = TownBalloon.CREW.flatMap(({ slug, anchor, arm, other, way, phase }) => {

			if(Object.hasOwn(town.index.models, slug) === false) {
				return [];
			}

			const body = figure.assemble(town, slug, this.material);

			body.root.position.set(...this.balloon.anchors[anchor]);
			body.root.scale.setScalar(TownBalloon.SEAT);
			this.balloon.root.add(body.root);

			return [{ slug, body, arm: body.bones[arm], other: body.bones[other], way, phase, joyful: false }];

		});

	}

	/**
	 * Ce que le clic de la scène lit : la montgolfière pendant son vol, rien sinon, car three touche aussi ce qui est caché.
	 */
	getTargets() {
		return this.root.visible ? [this.balloon.root] : [];
	}

	/**
	 * Un mois choisi à l'instant `time` de la lecture : un vol parti d'un 15 décembre qui n'est pas encore atteint s'efface.
	 */
	rewind(time) {

		if(this.flight !== null && time < this.flight.passage) {
			this.flight = null;
		}

		// Un mois choisi en arrière n'est pas le retour de la boucle au début de l'exercice : sans cela, l'image suivante le
		// prendrait pour un tour complet et ferait partir un vol. Un mois choisi en avant reste un passage, au même titre que la
		// lecture qui avance
		if(time < this.last) {
			this.last = time;
		}

	}

	/**
	 * La montgolfière à l'instant `now` de l'horloge de la page, en millisecondes, et à l'instant `time` de la lecture, en
	 * secondes. Elle part quand la lecture passe un 15 décembre, en avançant ou en revenant au début de l'exercice.
	 */
	update(now, time) {

		const seconds = now / 1000;

		if(this.moving && this.flight === null) {

			const passed = this.passages.find(passage => (this.last <= time) ? (passage > this.last && passage <= time) : (passage > this.last || passage <= time));

			if(passed !== undefined) {
				this.flight = { passage: passed, departure: seconds };
			}

		}

		this.last = time;

		// Le vol part où le tracé entre dans l'image, au pouf d'entrée, et finit où il en sort, au bout du pouf de sortie. Une
		// horloge passée sous le départ, celle d'un appelant qui force ses images, est un instant d'avant l'envol : la montgolfière
		// y reste à son entrée, sans rien changer au vol, que la page reprend à son image suivante. Le tracé n'a pas de point avant
		// son début (`getPlace()`)
		const { from, to } = this.course ?? { from: 0, to: 1 };
		const progress = (this.flight === null) ? 0 : this.getProgress(from, seconds);

		if(this.flight !== null && progress > to) {
			this.flight = null;
		}

		this.root.visible = (this.flight !== null);

		if(this.flight === null) {
			this.glide = null;
			return;
		}

		// Un clic ne relance pas une montée qui n'a pas fini
		if(this.armed && seconds - this.climbed > TownBalloon.CLIMB) {
			this.climbed = seconds;
		}

		this.armed = false;

		const climb = seconds - this.climbed;
		const root = this.balloon.root;

		this.getPlace(progress, root.position);

		// L'écart se résorbe vite d'abord, puis doucement : ce qu'une boite neuve couvre, elle le quitte dans ses premières images
		if(this.glide !== null) {

			this.glide.since ??= seconds;

			const part = Math.max(0, seconds - this.glide.since) / TownBalloon.GLIDE;

			if(part >= 1) {
				this.glide = null;
			} else {
				root.position.addScaledVector(this.glide.offset, Math.pow(1 - part, 3));
			}

		}

		this.foot.copy(root.position);
		this.seconds = seconds;
		root.position.y += TownBalloon.BOB * Math.sin(seconds * .5) + TownBalloon.RISE * TownAnimals.bump(climb, TownBalloon.CLIMB, 3, 4);
		root.rotation.y = .3 * Math.sin(seconds * .07);

		this.updatePouf((progress - from) * TownBalloon.FLIGHT, (to - progress) * TownBalloon.FLIGHT);

		// Le brûleur ne chauffe que pour monter : une veilleuse le reste du temps. La flamme chauffée est dans l'enveloppe, que la
		// caméra du bourg voit de haut : c'est la lueur qui la montre
		const heat = TownAnimals.bump(climb, TownBalloon.BURN, .2, .5) * (.8 + .2 * Math.sin(seconds * 31));

		this.balloon.bones.flamme.scale.set(1, .35 + 2.4 * heat, 1);
		this.glow.value = TownBalloon.GLOW.strength * heat;

		this.updateCrew(seconds, climb);

	}

	/**
	 * Fait luire l'enveloppe par le bas : chacune de ses pièces passe sur une copie de sa matière qui partage sa couleur et
	 * ajoute `glow` fois `GLOW.color`, pleine à la bouche et éteinte à `GLOW.reach` de la hauteur de l'enveloppe. Les matières
	 * du cache restent telles quelles, leurs couleurs habillent aussi le reste du bourg. Rend les copies, que `dispose()`
	 * libère.
	 */
	makeGlow(THREE) {

		const pieces = [];
		this.balloon.bones.enveloppe.traverse(object => {
			if(object.isMesh) {
				pieces.push(object);
			}
		});

		// Les pièces sont posées dans le repère du modèle, décalées de leur pivot : leur hauteur dans la géométrie est celle de
		// la maquette, la bouche en bas
		const box = new THREE.Box3();
		pieces.forEach(piece => {
			piece.geometry.computeBoundingBox();
			box.union(piece.geometry.boundingBox);
		});

		const from = box.min.y;
		const to = from + TownBalloon.GLOW.reach * (box.max.y - box.min.y);
		const color = new THREE.Color(TownBalloon.GLOW.color);

		const copies = new Map();

		for(const piece of pieces) {

			if(copies.has(piece.material) === false) {

				const glowing = piece.material.clone();
				glowing.color = piece.material.color;

				glowing.onBeforeCompile = shader => {

					shader.uniforms.balloonGlow = this.glow;

					shader.vertexShader = shader.vertexShader
						.replace('#include <common>', '#include <common>\nvarying float vBalloonHeight;')
						.replace('#include <begin_vertex>', '#include <begin_vertex>\nvBalloonHeight = position.y;');

					shader.fragmentShader = shader.fragmentShader
						.replace('#include <common>', '#include <common>\nvarying float vBalloonHeight;\nuniform float balloonGlow;')
						.replace('#include <emissivemap_fragment>', `#include <emissivemap_fragment>
							totalEmissiveRadiance += vec3(${color.r.toFixed(3)}, ${color.g.toFixed(3)}, ${color.b.toFixed(3)}) * balloonGlow * (1. - smoothstep(${from.toFixed(3)}, ${to.toFixed(3)}, vBalloonHeight));`);

				};

				glowing.customProgramCacheKey = () => 'town-balloon-glow';

				copies.set(piece.material, glowing);

			}

			piece.material = copies.get(piece.material);

		}

		return [...copies.values()];

	}

	/**
	 * Le pouf, `since` secondes après son entrée dans l'image et `until` secondes avant sa sortie, `poufEntree` et
	 * `poufSortie` de la maquette (`effets.js`) : les bouffées s'écartent en gonflant puis fondent, pendant qu'elle grandit
	 * en dépassant un peu sa taille, ou rapetisse jusqu'à rien.
	 */
	updatePouf(since, until) {

		const { POUF, SCALE } = TownBalloon;
		const smooth = value => MapScene.smooth(0, 1, value);

		let part = null;
		let size = 1;

		if(since <= POUF) {
			part = since / POUF;
			size = TownBalloon.overshoot(part / .5);
		} else if(until <= POUF) {
			part = (POUF - until) / POUF;
			size = 1 - smooth(part / .5);
		}

		this.balloon.root.scale.setScalar(SCALE * Math.max(.001, size));

		const shown = (part !== null && part > 0 && part < 1);

		this.puffs.forEach(mesh => mesh.visible = shown);

		if(shown === false) {
			return;
		}

		const radius = this.reach.radius * 1.5;
		const center = this.point.copy(this.balloon.root.position).setY(this.balloon.root.position.y + this.reach.height * .55);
		const spread = 1 - Math.pow(1 - part, 3);

		this.puffs.forEach((mesh, index) => {

			const angle = index * 2.399;
			const lift = (index % 3 - 1) * .55;
			const away = radius * (.35 + .75 * spread);

			mesh.position.set(center.x + Math.cos(angle) * away, center.y + radius * (lift + .25 * spread), center.z + Math.sin(angle) * away);
			mesh.scale.setScalar(Math.max(.001, radius * (.3 + .12 * (index % 4)) * Math.min(smooth(part / .25), 1 - smooth((part - .45) / .55))));

		});

	}

	// De 0 à 1 en dépassant un peu 1, `outBack` de la maquette (`mouvement.js`)
	static overshoot(value) {

		const back = Math.min(1, Math.max(0, value)) - 1;

		return 1 + 2.70158 * Math.pow(back, 3) + 1.70158 * Math.pow(back, 2);

	}

	/**
	 * Les passagers à `seconds` de l'horloge, `climb` secondes après le dernier clic : au repos, puis le salut qui monte et
	 * redescend sur `WAVE` secondes, par-dessus le repos.
	 */
	updateCrew(seconds, climb) {

		const wave = TownAnimals.bump(climb, TownBalloon.WAVE, .4, .6);
		const { look, sway, swing } = TownBalloon.IDLE;

		for(const passenger of this.crew) {

			const { body: { bones }, arm, other, way, phase } = passenger;
			const rest = Math.sin(seconds * 1.7 + phase);
			const blend = (idle, waving) => idle + (waving - idle) * wave;

			bones.torse.rotation.x = blend(sway * rest, TownBalloon.LEAN);
			bones.tete.rotation.y = blend(look * Math.sin(seconds * .7 + phase), -way * TownBalloon.LOOK);

			// Au repos, les deux bras se balancent en sens contraires ; au salut, l'autre bras retombe
			arm.rotation.x = blend(way * swing * rest, TownBalloon.REACH);
			arm.rotation.z = way * wave * (TownBalloon.RAISE[0] + TownBalloon.RAISE[1] * Math.sin(seconds * 9 + phase));
			other.rotation.x = blend(-way * swing * rest, 0);

			// Le visage change d'un coup, sans se fondre (`figure.face()`), et seulement quand il change
			const joyful = (wave > 0);

			if(joyful !== passenger.joyful) {
				this.figure.face(passenger.body, joyful ? 'joyeux' : null);
				passenger.joyful = joyful;
			}

		}

	}

	/**
	 * Rend la matière des passagers, celles de la lueur de l'enveloppe et les visages des passagers, que la scène ne porte pas
	 * tous : seul celui du moment y est.
	 */
	dispose() {

		this.material?.dispose();
		this.glowing.forEach(material => material.dispose());

		for(const { body: { face } } of this.crew) {
			if(face !== null) {
				[face.rest, ...Object.values(face.painted)].forEach(geometry => geometry.dispose());
			}
		}

	}

}

/**
 * Le feu d'artifice de la clôture, celui de la maquette (`scenettes.js`, H) : pendant les écritures de clôture d'un exercice
 * clos, six gerbes éclatent tour à tour à l'est du plateau, au-dessus du socle du résultat, où rien ne se tient à la vue de
 * départ. Il ne répond à aucun clic. Il se lit sur l'horloge de la page depuis l'entrée dans la clôture : la lecture arrêtée
 * pendant elle, les gerbes repartent en boucle. Des points, que `TownScene.close()` ne rend pas comme les maillages :
 * `dispose()` rend leur géométrie et leur matière.
 */
class TownFireworks {

	// Chaque gerbe, `[x, y, z, départ en secondes, couleur]`, autour de (150 ; -20) et entre 28 et 48 m de haut ; ses
	// étincelles ; sa durée, puis la boucle des six, en secondes ; son rayon et sa chute au bout, en mètres ; la taille d'une
	// étincelle, en mètres
	static SHEAVES = [[128, 30, -26, 0, '#ffd21f'], [158, 42, -36, .6, '#ff3d2e'], [176, 28, -12, 1.2, '#35c8ff'], [144, 48, -46, 1.8, '#ffffff'], [166, 34, -2, 2.4, '#ff8a1f'], [120, 38, -40, 3, '#ff4fc0']];
	static SPARKS = 70;
	static SHEAF = 2.2;
	static LOOP = 5.5;
	static RADIUS = 21;
	static FALL = 9;
	static SIZE = 4.5;

	constructor(THREE) {

		const color = new THREE.Color();
		const colors = [];

		// Des directions réparties sur la sphère par l'angle d'or, sans tirage : la gerbe est la même à chaque passage
		this.directions = [];

		for(let index = 0; index < TownFireworks.SPARKS; index++) {
			const y = 1 - 2 * (index + .5) / TownFireworks.SPARKS;
			const radius = Math.sqrt(1 - y * y);
			this.directions.push([radius * Math.cos(index * 2.39996), y, radius * Math.sin(index * 2.39996)]);
		}

		for(const sheaf of TownFireworks.SHEAVES) {
			color.set(sheaf[4]);
			colors.push(...this.directions.flatMap(() => [color.r, color.g, color.b]));
		}

		this.geometry = new THREE.BufferGeometry();
		this.geometry.setAttribute('position', new THREE.Float32BufferAttribute(colors.length, 3));
		this.geometry.setAttribute('color', new THREE.Float32BufferAttribute(colors, 3));

		this.root = new THREE.Points(this.geometry, new THREE.PointsMaterial({ size: TownFireworks.SIZE, vertexColors: true, transparent: true, depthWrite: false, fog: false }));
		this.root.frustumCulled = false;
		this.root.visible = false;

		this.since = 0;

	}

	// Les gerbes à l'instant `now` de la page, en millisecondes, tirées si `firing`. Avant son départ et après son extinction,
	// une gerbe se range sous le sol
	update(now, firing) {

		if(firing && this.root.visible === false) {
			this.since = now;
		}

		this.root.visible = firing;

		if(firing === false) {
			return;
		}

		const age = (now - this.since) / 1000 % TownFireworks.LOOP;
		const positions = this.geometry.attributes.position;

		TownFireworks.SHEAVES.forEach(([x, y, z, start], sheaf) => {

			const k = Math.min(1, Math.max(0, (age - start) / TownFireworks.SHEAF));
			const radius = TownFireworks.RADIUS * (1 - (1 - k) ** 3);
			const lit = (age >= start && k < 1);

			this.directions.forEach(([dx, dy, dz], index) => {
				positions.setXYZ(sheaf * TownFireworks.SPARKS + index, x + dx * radius, lit ? y + dy * radius - TownFireworks.FALL * k * k : -50, z + dz * radius);
			});

		});

		positions.needsUpdate = true;

	}

	dispose() {
		this.geometry.dispose();
		this.root.material.dispose();
	}

}
