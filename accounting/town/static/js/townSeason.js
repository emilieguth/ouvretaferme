/**
 * La saison du bourg : la teinte du pré, du ciel et de la lumière au jour montré, la place du soleil et l'ombre qu'il porte,
 * le soir du dernier jour, et la brume de l'horizon à la teinte du ciel.
 *
 * Les tables sont celles de la scène du plan (`MapSceneSeason`), qui sont celles de la maquette (`saisons.js`), pour que les
 * deux scènes vivent la même année. Le ciel, le soleil et l'appoint du ciel en prennent la couleur, la force et la hauteur
 * telles quelles. L'herbe et les chemins du bourg suivent le rapport des tables du jour montré à celles du 1er juillet, sur
 * leurs couleurs de base, qui sont celles des tables ce jour-là : ils ont les couleurs de la maquette.
 *
 * Le jour montré se lit sur les mois de l'exercice, jamais sur l'horloge de la machine : un exercice qui commence en juillet
 * montre l'hiver en janvier comme un autre. Seule la dérive des nuages suit l'horloge.
 */
class TownSeason {

	// Le mois de scène du 1er juillet (`MapSceneSeason`, 0 au 1er janvier), auquel l'herbe et les chemins du bourg se
	// rapportent : ce jour-là, ils ont les couleurs que le bourg a sans saison
	static REFERENCE = 6;

	// L'hiver du décor tient pleinement jusqu'à mi-février et s'achève à mi-mars, revient fin novembre et tient pleinement à
	// partir du 21 décembre, en mois de scène : le pré de MapSceneSeason, figé de novembre à décembre, prend l'hiver sans
	// changer. Ce sont les seuils de l'appoint d'hiver de `MapSceneSeason.read()`, pour que la neige du décor et la lumière
	// d'hiver arrivent ensemble : SeasonContractSentinel les tient égaux
	static SNOW_END = [1.4, 2.6];
	static SNOW_START = [10.9, 11.7];

	// Les trois nuages de la maquette (`saisons.js`), plats, haut au-dessus du nord du plateau, plus haut que tout ce que la
	// scène porte (« les nuages sont pas assez hauts »). Ils ne portent pas d'ombre : sur la place, leurs taches se lisaient
	// comme un défaut du sol. La maquette les tire d'une suite qui passe d'abord par les plants de son plan : avec et sans plan,
	// ils n'ont donc ni la même place ni la même vitesse, et chaque mode a ici ceux qu'elle montre sur la structure 7, relus
	// dans son bourg à l'instant 0 de l'horloge, celui où ils restent sous `prefers-reduced-motion`. Pour chacun, `x` est sa
	// course sur la boucle à cet instant, depuis son bout ouest, puis sa hauteur, sa place selon Z et sa vitesse, en mètres et
	// en mètres par seconde
	static CLOUDS = {
		plan: [
			{ x: 196.683, y: 115.063, z: -12.497, speed: 2.37228 },
			{ x: 50.977, y: 113.375, z: -8.611, speed: 2.80627 },
			{ x: 66.457, y: 112.605, z: -13.433, speed: 2.86596 }
		],
		drawn: [
			{ x: 27.881, y: 112.312, z: -14.179, speed: 2.30563 },
			{ x: 14.448, y: 112.454, z: -18.546, speed: 2.71018 },
			{ x: 165.338, y: 115.788, z: -19.134, speed: 2.27562 }
		]
	};

	// La boucle de la maquette, d'ouest en est : son bout ouest, en mètres du bourg, et sa longueur. Un nuage qui en sort à
	// l'est revient à l'ouest d'un coup, comme dans la maquette, mais hors de l'image (`bringBack()`)
	static CLOUD_LOOP = [-131, 260];
	// Au-delà de ce trou entre deux images (s), une entrée dans le bourg ou un onglet repris trouve le ciel sur la boucle, comme
	// au chargement, et non en attente d'un retour. Rien ne les distingue d'une page gelée aussi longtemps sous les yeux, où le
	// nuage change donc de place
	static CLOUD_UNSEEN = 10;
	// Le temps (s) qu'un nuage reste hors de l'image avant d'en revenir : un glisser ou un zoom tenu moins longtemps le retrouve où il allait
	static CLOUD_ABSENCE = 15;

	// Le gris d'un nuage qui lâche la foudre (`TownLightning`)
	static CLOUD_GREY = '#8d939b';

	// Le soir du 31 décembre de la maquette (`saisons.js`, `main.js`) : il tombe en `seconds` secondes de lecture après la fin
	// de l'année ; le ciel et le soleil y prennent ces teintes, le soleil y perd `force` de sa force et `height` de sa hauteur
	static EVENING = { seconds: 2, sky: '#e6cdbd', sun: '#ffb98a', force: .3, height: .35 };

	/**
	 * Le jour montré à l'instant `time` de la lecture, en 'AAAA-MM-JJ', d'après les mois de l'exercice (`AAAA-MM`), comme
	 * `TownScene.getMonth()` : le dernier mois tient jusqu'au bout de la lecture.
	 */
	static getDate(months, time, monthLength) {

		const month = Math.min(months.length - 1, Math.floor(time / monthLength));
		const part = Math.min(1, Math.max(0, time / monthLength - month));

		const [year, number] = months[month].split('-').map(Number);
		const days = new Date(Date.UTC(year, number, 0)).getUTCDate();
		const day = Math.min(days, 1 + Math.floor(part * days));

		return months[month] +'-'+ String(day).padStart(2, '0');

	}

	/**
	 * La part du soir, de 0 à 1, `after` secondes de lecture après la fin de l'année : nulle avant elle.
	 */
	static getEvening(after) {
		return MapScene.smooth(0, TownSeason.EVENING.seconds, after);
	}

	/**
	 * La part de l'hiver du décor le jour `date`, de 0 à 1 (`TownDecor`).
	 */
	static getSnow(date) {

		const [year, month, day] = date.split('-').map(Number);
		const m = month - 1 + (day - 1) / new Date(Date.UTC(year, month, 0)).getUTCDate();

		return Math.max(1 - MapScene.smooth(...TownSeason.SNOW_END, m), MapScene.smooth(...TownSeason.SNOW_START, m));

	}

	/**
	 * `months` sont les mois de l'exercice (`AAAA-MM`), `monthLength` la durée d'un mois à l'écran, `grasses` les matières qui
	 * portent l'herbe du bourg, `paths` celles de sa terre et des chemins du champ, `moving` dit si les nuages dérivent
	 * (faux sous `prefers-reduced-motion` : ils restent alors à leur place). La brume de `scene` prend la teinte du ciel. `shadow` est le cadre de l'ombre portée (`TownScene.SHADOW`),
	 * `cover` la boite `[x0, z0, x1, z1]` des zones du champ qu'elle doit couvrir en plus, null sans plan.
	 */
	constructor(THREE, { months, monthLength, scene, renderer, sun, hemisphere, grasses, paths, moving, shadow, cover = null }) {

		this.months = months;
		this.monthLength = monthLength;
		this.renderer = renderer;
		this.sun = sun;
		this.hemisphere = hemisphere;
		this.grasses = grasses;
		this.paths = paths;
		this.moving = moving;
		this.scene = scene;
		this.shadow = shadow;
		this.clouds = [];
		this.grey = null;

		this.season = new MapSceneSeason(THREE);
		this.reference = this.season.read(TownSeason.REFERENCE);

		this.base = {
			grasses: grasses.map(grass => grass.color.clone()),
			paths: paths.map(path => path.color.clone())
		};

		this.evenings = {
			sky: new THREE.Color(TownSeason.EVENING.sky),
			sun: new THREE.Color(TownSeason.EVENING.sun)
		};

		// Les coins de ce que l'ombre couvre en plus, au sol et à sa hauteur, et la vue du soleil qui les cadre
		this.cover = (cover === null) ? [] : (() => {
			const [x0, z0, x1, z1] = cover;
			const { margin, height } = shadow;
			return [x0 - margin, x1 + margin].flatMap(x => [z0 - margin, z1 + margin].flatMap(z => [0, height].map(y => new THREE.Vector3(x, y, z))));
		})();
		this.view = new THREE.Matrix4();
		this.corner = new THREE.Vector3();

		// La carte d'ombres coute une seconde passe sur toute la scène : `update()`, appelée à chaque image, la fait refaire une
		// image sur deux, comme la maquette (`main.js`)
		sun.shadow.autoUpdate = false;
		this.shadowPasses = 0;

		this.color = new THREE.Color();
		this.path = null;
		this.date = null;
		this.evening = 0;

	}

	/**
	 * La saison au jour montré à l'instant `time` de la lecture, le soir `evening` du dernier jour (`getEvening()`), et la
	 * dérive des nuages à l'instant `now` de l'horloge, en millisecondes.
	 */
	update(time, now, evening = 0) {

		// La première image comprise, sans quoi la scène s'ouvrirait sans ombre ; l'ombre d'un marcheur a au plus une image de retard
		this.sun.shadow.needsUpdate = (this.shadowPasses++ % 2 === 0);

		const date = TownSeason.getDate(this.months, time, this.monthLength);

		if(date !== this.date || evening !== this.evening) {
			this.date = date;
			this.evening = evening;
			this.light(date, evening);
		}

		if(this.moving) {
			this.drift(now / 1000);
		}

	}

	light(date, evening) {

		const light = this.season.at(date);
		const reference = this.reference;
		const { force, height } = TownSeason.EVENING;

		// Un rapport peut dépasser 1 : l'herbe d'une saison peut être plus claire que celle de juillet sur une base déjà claire
		const tint = (target, base, key) => target.setRGB(...base.toArray().map((value, index) => Math.min(1, value * light[key][index] / reference[key][index])));

		this.color.setRGB(...light.sky).lerp(this.evenings.sky, evening);
		this.renderer.domElement.style.setProperty('--town-sky', this.color.getStyle());

		// La prairie se fond dans le ciel à l'horizon
		this.scene.fog.color.copy(this.color);

		this.sun.color.setRGB(...light.sun).lerp(this.evenings.sun, evening);
		this.sun.intensity = light.force * (1 - force * evening);
		this.hemisphere.intensity = light.fill;

		this.sun.position.copy(this.sun.target.position).add(light.offset.setY(light.offset.y * (1 - height * evening)));

		if(this.cover.length > 0) {
			this.frameShadow();
		}

		this.grasses.forEach((grass, index) => tint(grass.color, this.base.grasses[index], 'grass'));
		this.paths.forEach((path, index) => tint(path.color, this.base.paths[index], 'path'));

		// La couleur du chemin du décor, que le bourg passe à `MapSceneDecor.season()` comme la scène du plan
		this.path = light.path;

	}

	/**
	 * Étend l'ombre portée aux coins de `cover`, comme la maquette (`cadrerOmbre()`) : le soleil recule le long de son rayon,
	 * puisque le champ est de son côté et que seule sa direction éclaire, et le cadre de la caméra d'ombre, repris de
	 * `shadow` à chaque appel, s'élargit à ce qu'elle voit des coins. La place du soleil vient d'être posée par `light()`.
	 */
	frameShadow() {

		const { left, right, top, bottom, near, far, back, margin } = this.shadow;
		const camera = this.sun.shadow.camera;
		const target = this.sun.target.position;
		const distance = this.sun.position.distanceTo(target);

		this.sun.position.sub(target).multiplyScalar(back).add(target);

		Object.assign(camera, { left, right, top, bottom, near: near + (back - 1) * distance, far: far + (back - 1) * distance });

		this.view.lookAt(this.sun.position, target, camera.up).setPosition(this.sun.position).invert();

		for(const point of this.cover) {

			const { x, y, z } = this.corner.copy(point).applyMatrix4(this.view);

			camera.left = Math.min(camera.left, x);
			camera.right = Math.max(camera.right, x);
			camera.bottom = Math.min(camera.bottom, y);
			camera.top = Math.max(camera.top, y);
			camera.near = Math.min(camera.near, -z - margin);
			camera.far = Math.max(camera.far, -z + margin);

		}

		camera.updateProjectionMatrix();

	}

	/**
	 * Pose les nuages, un maillage par pièce du modèle `nuage` (au contrat de `sceneBuildModel()`) et par nuage, sur les
	 * matières du bourg, ceux de la maquette sans plan quand le bourg montre le champ dessiné (`drawnField`). Ils sont dans la
	 * scène, que `TownScene.close()` parcourt pour rendre leurs géométries ; leurs matières sont celles du cache du bourg,
	 * rendues avec lui.
	 */
	drawClouds(THREE, model, material, drawnField) {

		this.grey = material(TownSeason.CLOUD_GREY);

		this.clouds = TownSeason.CLOUDS[drawnField ? 'drawn' : 'plan'].map(cloud => {

			const root = new THREE.Group();

			for(const part of model.parts) {
				root.add(new THREE.Mesh(part.geometry, material(part.color)));
			}

			root.position.set(cloud.x, cloud.y, cloud.z);
			this.scene.add(root);

			return { root, materials: root.children.map(mesh => mesh.material), laps: 0, seenAt: -Infinity, ...cloud };

		});

		// Sur une copie : le nuage est déjà à sa place
		this.cloudBox = new THREE.Box3().setFromObject(new THREE.Group().add(...this.clouds[0].root.children.map(mesh => mesh.clone())));
		this.cloudAt = new THREE.Box3();
		this.frustum = new THREE.Frustum();
		this.matrix = new THREE.Matrix4();
		this.point = new THREE.Vector3();

		this.driftedAt = 0;
		this.drift(0);

	}

	/**
	 * Ce que le clic de la scène lit. Une étiquette ou une fiche posée sur un nuage garde son propre clic : le canevas ne le
	 * reçoit pas.
	 */
	getTargets() {
		return this.clouds.map(cloud => cloud.root);
	}

	/**
	 * Le dessous du nuage de rang `index`, d'où tombe la foudre, écrit dans `target` : le modèle a son origine sous lui.
	 */
	getFoot(index, target) {
		return target.copy(this.clouds[index].root.position);
	}

	/**
	 * Grise le nuage de rang `index` pendant qu'il lâche la foudre, ou lui rend ses couleurs. Le gris se pose maillage par
	 * maillage : les matières sont celles du cache, partagées par les trois nuages et par tout ce qui a la même couleur.
	 */
	shade(index, isGrey) {

		const { root, materials } = this.clouds[index];

		root.children.forEach((mesh, rank) => mesh.material = isGrey ? this.grey : materials[rank]);

	}

	/**
	 * Les nuages à l'instant `seconds` de l'horloge : chacun avance vers l'est à sa vitesse, sans jamais changer de taille. Il
	 * ne revient à l'ouest que par `bringBack()`, qui compte ses tours, sauf après un trou d'images, où rien de ce qu'on a vu ne
	 * le retient : ses tours se posent alors sans regarder le cadre.
	 */
	drift(seconds) {

		const [west, length] = TownSeason.CLOUD_LOOP;
		const isUnseen = (seconds - this.driftedAt > TownSeason.CLOUD_UNSEEN);

		this.driftedAt = seconds;

		for(const cloud of this.clouds) {

			const run = cloud.x + seconds * cloud.speed;

			if(isUnseen) {
				cloud.laps = Math.floor(run / length);
			}

			cloud.root.position.x = west + run - cloud.laps * length;

		}

	}

	/**
	 * Ramène à l'ouest le nuage passé au bout est de la boucle, une fois resté hors de ce que `camera` montre pendant
	 * `CLOUD_ABSENCE`, et vers une place qu'elle ne montre pas : le cadre d'une vue peut tenir la boucle entière. Aucune image ne
	 * le montre donc sauter. Il revient de tours entiers, ce qui garde l'écart entre les nuages quelle que soit la vue. Un cadre
	 * large l'envoie loin à l'ouest : tant que ni lui ni sa place un tour plus à l'est ne se voient, il regagne la boucle, sans
	 * quoi il tarderait à revenir une fois la vue resserrée. Seul le nombre de tours dépend ainsi de la vue.
	 */
	bringBack(camera) {

		const [west, length] = TownSeason.CLOUD_LOOP;
		const east = west + length;

		this.frustum.setFromProjectionMatrix(this.matrix.multiplyMatrices(camera.projectionMatrix, camera.matrixWorldInverse));

		const isShown = (cloud, x) => this.frustum.intersectsBox(this.cloudAt.copy(this.cloudBox).translate(this.point.set(x, cloud.y, cloud.z)));

		for(const cloud of this.clouds) {

			let x = cloud.root.position.x;

			if(isShown(cloud, x) || (x < west && isShown(cloud, x + length))) {
				cloud.seenAt = this.driftedAt;
				continue;
			}

			if(this.driftedAt - cloud.seenAt < TownSeason.CLOUD_ABSENCE) {
				continue;
			}

			if(x >= east) {

				do {
					x -= length;
					cloud.laps++;
				} while(x >= east || isShown(cloud, x));

			}

			while(x < west && isShown(cloud, x) === false && isShown(cloud, x + length) === false) {
				x += length;
				cloud.laps--;
			}

			cloud.root.position.x = x;

		}

	}

}

/**
 * Le vent du bourg, celui de la maquette (`saisons.js`) : le totem tourne, l'enseigne se balance, le drapeau et les fanions
 * ondulent. Il suit l'horloge de la page, pas l'année : il souffle aussi quand la lecture est arrêtée. Sous
 * `prefers-reduced-motion`, chaque pièce reste où le vent la tient à l'instant 0.
 */
class TownWind {

	// Ce que le vent fait d'une pièce rigide, autour de son pivot : l'axe, et l'angle en radians à l'instant `seconds`
	static TURNS = {
		totem: ['y', seconds => .45 * seconds],
		enseigne: ['z', seconds => .14 * Math.sin(2.4 * seconds)]
	};

	// L'ampleur de l'ondulation d'une étoffe, en mètres du modèle
	static FABRICS = { drapeau: .42, fanion1: .2, fanion2: .2, fanion3: .2 };

	// La distance au mât, en mètres du modèle, en deçà de laquelle une étoffe est d'autant moins libre qu'elle en est proche :
	// le long du mât, elle ne bouge pas
	static HOLD = 1.2;

	/**
	 * `pieces` sont les pièces au vent de `TownPlaces`, chacune un groupe posé sur son pivot et ses maillages, dont la
	 * géométrie est la leur, recentrée sur ce pivot.
	 */
	constructor(pieces, moving) {

		this.moving = moving;

		this.turns = pieces.filter(({ name }) => Object.hasOwn(TownWind.TURNS, name)).map(({ name, pivot }) => ({ pivot, turn: TownWind.TURNS[name] }));

		// Chaque sommet d'une étoffe ondule à partir de sa place d'origine, gardée une fois
		this.fabrics = pieces.filter(({ name }) => Object.hasOwn(TownWind.FABRICS, name)).flatMap(({ name, meshes }) => meshes.map(({ geometry }) => ({
			geometry,
			amplitude: TownWind.FABRICS[name],
			origin: geometry.attributes.position.array.slice()
		})));

		this.posed = false;

	}

	/**
	 * Les pièces à l'instant `seconds` de l'horloge de la page.
	 */
	update(seconds) {

		// Figé, le vent n'a rien à refaire après la première image
		if(this.moving === false && this.posed) {
			return;
		}

		this.posed = true;

		const wind = this.moving ? seconds : 0;

		for(const { pivot, turn: [axis, angle] } of this.turns) {
			pivot.rotation[axis] = angle(wind);
		}

		for(const { geometry, amplitude, origin } of this.fabrics) {

			const position = geometry.attributes.position;
			const array = position.array;

			for(let index = 0; index < array.length; index += 3) {

				const x = origin[index];
				const hold = Math.min(1, Math.abs(x) / TownWind.HOLD);

				array[index + 1] = origin[index + 1] + Math.sin(x * 1.1 - wind * 4) * amplitude * .25 * hold;
				array[index + 2] = origin[index + 2] + Math.sin(x * 1.7 - wind * 6.5 + origin[index + 1] * .8) * amplitude * hold;

			}

			position.needsUpdate = true;
			geometry.computeVertexNormals();

		}

	}

}
