/**
 * Le montant du mois de chaque flux voyage au-dessus de sa pièce de tête (`TownCoins.getHeads()`). Une bulle ne cherche
 * pas de cran, qui la ferait sauter : elle glisse au bord libre le plus proche, ou attend cachée.
 */
class TownBubbles {

	// Les valeurs de la maquette (`main.js`) : levée en mètres, part du voyage de chaque fondu, écarts en pixels
	static LIFT = 3.6;
	static FADE = .06;
	static AIR = 4;
	static EDGE = 6;

	constructor(THREE, addons, { scene, coins, places, texts, format }) {

		this.addons = addons;
		this.scene = scene;
		this.coins = coins;
		this.places = places;
		this.texts = texts;
		this.format = format;

		// Une bulle par flux, pour tous ses mois
		this.bubbles = new Map();
		this.tags = [];

		this.point = new THREE.Vector3();

	}

	// Avant `TownScene.spread()`, qui mesure les bulles avec les étiquettes
	write() {

		const shown = new Set();

		for(const { flow, month, position, progress } of this.coins.getHeads()) {

			if(this.places.get(flow.place).quiet) {
				continue;
			}

			const bubble = this.bubbles.get(flow) ?? this.create(flow);
			const text = this.format(flow.entering ? flow.amounts[month] : -flow.amounts[month]);

			if(text !== bubble.text) {
				bubble.text = text;
				bubble.element.firstChild.textContent = text;
			}

			bubble.label.position.copy(position).setY(position.y + TownBubbles.LIFT);
			bubble.progress = progress;

			shown.add(bubble);

		}

		for(const bubble of this.bubbles.values()) {
			bubble.active = shown.has(bubble);
		}

	}

	create(flow) {

		const sense = flow.news ?? (flow.entering ? 1 : -1);
		const element = document.createElement('div');

		element.className = 'town-scene-bubble town-scene-bubble-'+ ((sense > 0) ? 'positive' : 'negative');
		element.innerHTML = '<b></b><small></small>';
		element.lastChild.textContent = this.texts[flow.key];
		element.style.opacity = 0;

		const label = new this.addons.CSS2DObject(element);

		// Sous tous les noms du bourg, quelle que soit sa distance : `CSS2DRenderer` range d'abord par `renderOrder`, et une
		// bulle qui voyage ne cache jamais le nom du lieu où elle passe, comme dans la maquette
		label.renderOrder = -1;

		this.scene.add(label);

		const bubble = { label, element, text: null, active: false, progress: 0, measured: null, width: 0, height: 0 };

		this.bubbles.set(flow, bubble);
		this.tags.push(bubble);

		return bubble;

	}

	// Chacune hors de `boxes` et des bulles déjà posées ; rend leurs places
	update(camera, { width, height }, boxes) {

		const { AIR, EDGE, FADE } = TownBubbles;
		const placed = [];
		const clamp = (value, low, high) => Math.max(low, Math.min(high, value));

		for(const bubble of this.bubbles.values()) {

			const { label, element, width: wide, height: tall } = bubble;

			label.visible = bubble.active;

			// Pas encore rendue, elle n'a pas de taille : elle reste montrée à l'opacité nulle pour se mesurer
			if(bubble.active === false || wide === 0) {
				continue;
			}

			const { x, y, z } = this.point.copy(label.position).project(camera);
			const [pointX, pointY] = [(x + 1) / 2 * width, (1 - y) / 2 * height];
			const others = [...boxes, ...placed];
			const free = ([left, top]) => others.every(other => Math.abs(left - other.x) > (wide + other.width) / 2 + AIR - .01 || Math.abs(top - other.y) > (tall + other.height) / 2 + AIR - .01);
			const inside = ([left, top]) => Math.abs(left - width / 2) <= width / 2 - wide / 2 - EDGE + .01 && Math.abs(top - height / 2) <= height / 2 - tall / 2 - EDGE + .01;

			const home = [clamp(pointX, wide / 2 + EDGE, width - wide / 2 - EDGE), clamp(pointY - tall / 2, tall / 2 + EDGE, height - tall / 2 - EDGE)];
			const distance = ([left, top]) => Math.hypot(left - home[0], top - home[1]);

			let at = (z >= 1) ? null : home;

			// Le bord de ce qu'elle touche peut tomber sur un voisin : les bords de tout ce qu'elle évite sont ses places
			if(at !== null && free(at) === false) {

				at = others
					.flatMap(other => {

						const [left, right] = [other.x - (other.width + wide) / 2 - AIR, other.x + (other.width + wide) / 2 + AIR];
						const [top, bottom] = [other.y - (other.height + tall) / 2 - AIR, other.y + (other.height + tall) / 2 + AIR];

						return [[clamp(home[0], left, right), top], [clamp(home[0], left, right), bottom], [left, clamp(home[1], top, bottom)], [right, clamp(home[1], top, bottom)]];

					})
					.filter(place => inside(place) && free(place))
					.reduce((best, place) => (best === null || distance(place) < distance(best)) ? place : best, null);

			}

			label.visible = (at !== null);

			if(at === null) {
				continue;
			}

			placed.push({ x: at[0], y: at[1], width: wide, height: tall });

			// CSS2DRenderer pose une bulle par son centre, compté en part de sa taille
			label.center.set(.5 - (at[0] - pointX) / wide, .5 - (at[1] - pointY) / tall);
			element.style.opacity = Math.min(1, Math.min(bubble.progress, 1 - bubble.progress) / FADE);

		}

		return placed;

	}

}

/**
 * L'étoile du lieu choisi, à gauche de son nom, ou au-dessus du lieu quand il n'est pas montré. Elle rebondit sur
 * l'horloge de la page, année en pause comprise, et se compte en pixels pour se voir de loin.
 */
class TownStar {

	// Les valeurs de la maquette (`main.js`) : rayon, rebond et écart en pixels, battement, pivot et ampleur
	static RADIUS = 17;
	static BOUNCE = 10;
	static GAP = 6;
	static BEAT = 3.4;
	static TURN = [1.6, .9];

	static TIP = 1.7;

	static getBox(x, y, width) {
		return { x: x - width / 2 - TownStar.GAP - TownStar.RADIUS, y, width: 2 * TownStar.RADIUS, height: 2 * TownStar.RADIUS + TownStar.BOUNCE };
	}

	constructor(THREE) {

		const rim = Array.from({ length: 10 }, (_, index) => {
			const [angle, radius] = [index * Math.PI / 5, (index % 2) ? .72 : TownStar.TIP];
			return [Math.sin(angle) * radius, Math.cos(angle) * radius, 0];
		});

		const positions = [.5, -.5].flatMap(z => rim.flatMap((point, index) => {
			const next = rim[(index + 1) % rim.length];
			return [0, 0, z, ...((z > 0) ? [...next, ...point] : [...point, ...next])];
		}));

		const geometry = new THREE.BufferGeometry();
		geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3));
		geometry.computeVertexNormals();

		// Elle se dessine après tout le reste et sans lire la profondeur : un arbre devant le lieu ne la cache pas
		this.material = new THREE.MeshLambertMaterial({ color: '#ffd23f', emissive: '#a86a00', flatShading: true, depthTest: false });
		this.mesh = new THREE.Mesh(geometry, this.material);
		this.mesh.renderOrder = 10;
		this.mesh.visible = false;

		this.point = new THREE.Vector3();
		this.up = new THREE.Vector3();

	}

	// `drawn` est la boite où le nom est montré, null sans nom montré
	update(camera, { width, height }, label, drawn, seconds) {

		this.mesh.visible = (label !== null);

		if(label === null) {
			return;
		}

		const { RADIUS, BOUNCE, GAP, BEAT, TURN } = TownStar;
		const point = label.getWorldPosition(this.point);
		const perPixel = 2 * camera.position.distanceTo(point) * Math.tan(camera.fov * Math.PI / 360) / (height * camera.zoom);
		const bounce = BOUNCE * Math.abs(Math.sin(seconds * BEAT));

		this.mesh.scale.setScalar(RADIUS * perPixel / TownStar.TIP);

		if(drawn === null) {
			this.mesh.position.copy(point).addScaledVector(this.up.set(0, 1, 0).applyQuaternion(camera.quaternion), (RADIUS + 4 + bounce) * perPixel);
		} else {
			const depth = point.project(camera).z;
			this.mesh.position.set((drawn.x - drawn.width / 2 - GAP - RADIUS) / width * 2 - 1, 1 - (drawn.y + BOUNCE / 2 - bounce) / height * 2, depth).unproject(camera);
		}

		this.mesh.quaternion.copy(camera.quaternion);
		this.mesh.rotateY(Math.sin(seconds * TURN[0]) * TURN[1]);

	}

	dispose() {
		this.material.dispose();
	}

}
