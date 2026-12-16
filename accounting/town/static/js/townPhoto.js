/**
 * La photo de l'équipe attablée, que prend l'appareil posé sur la table des salaires (`TownDecor.placePhotoCamera()`). Au
 * clic sur l'appareil, ou par Entrée sur son bouton tenu au clavier, la lecture s'arrête, la montgolfière quitte le ciel et
 * chacun gagne sa place sur la photo (`TownPeople.PHOTO`), pendant que la caméra se pose face au groupe. Puis l'éclair, et
 * une carte qui montre la photo et l'enregistre en PNG. « Fermer », Échap ou un clic hors de la carte rendent la scène telle
 * qu'elle était : la caméra, la vue qu'elle tenait et la lecture. Pris pendant que les gens se montent ou que la table se
 * remplit, le geste s'arme, comme ceux du décor : la caméra part vers le groupe, et l'obturateur attend le dernier convive
 * attablé. Un échec de `TownScene.populate()` ferme la photo et rend la scène (`abandon()`), et Échap ou un clic ferment toute attente.
 *
 * La photo se rend à part, sur sa propre caméra et à sa propre taille (`SIZE`), quelle que soit la forme de l'écran : sur
 * un téléphone tenu droit, le cadre de l'écran est vertical, la photo reste en 3:2. Rien de ce qui roule ne se met entre
 * l'objectif et le groupe (`getCrossing()`), quel que soit l'instant, ni personne qui n'est pas de l'équipe (`getStrangers()`).
 */
class TownPhoto {

	// La photo enregistrée, en pixels
	static SIZE = [1800, 1200];

	// La hauteur de la vue au-dessus de l'horizon, en degrés. Son cap est celui de la table : de face, du côté du banc de
	// devant, où regardent les attablés du fond
	static ELEVATION = 14;

	// La part de la hauteur de l'image laissée libre au-dessus et au-dessous du groupe, et autant de chaque côté
	static AIR = .1;

	// Les retouches du cadre, chacune plus juste que la précédente (`getFraming()`) : au-delà, l'écart est sous le pixel
	static STEPS = 20;

	// Ce que la vue cadre de chacun, en mètres : la carrure, de part et d'autre de son pied, et la hauteur de ses mains levées
	static GIRTH = .5;
	static REACH = 2.6;

	// Les deux temps du geste, en secondes : la marche des convives jusqu'à leur place, que la caméra suit pour se poser face
	// au groupe, puis l'attente du déclic, le temps que chacun tienne sa pose. Sous `prefers-reduced-motion`, ni l'une ni
	// l'autre : chacun est à sa place d'un coup, et la photo se prend à l'image suivante
	static WALK = 1.2;
	static HOLD = .4;

	// Le diamètre, en pixels de l'écran, sous lequel l'appareil ne se vise plus : à la vue de départ, il n'en fait qu'un ou
	// deux, et la table le porte sans pouvoir le grossir davantage (`TownDecor.PHOTO_CAMERA`). Une boule qui ne se dessine
	// pas l'entoure, que le rayon touche quelle que soit sa matière, et qui garde ce diamètre à l'écran de près comme de loin
	static AIM = 12;

	/**
	 * `town` est la scène du bourg, dont la photo arrête la lecture et prend la caméra le temps du geste, `anchors` rend les
	 * ancres d'un modèle du bourg, comme pour `TownPeople.plan()`. Sans appareil sur la table, rien ne se monte, ni quand
	 * `?sans=decor` coupe les gestes du décor, dont celui de l'appareil (`TownScene.getGestures()`) : son bouton du clavier
	 * part avec lui.
	 */
	constructor(town, anchors) {

		this.town = town;
		this.anchors = anchors;

		// La photo en cours, de son déclenchement à sa fermeture, null hors d'elle
		this.taken = null;

		this.button = null;
		this.label = null;
		this.veil = null;
		this.aim = null;

		// La taille du cadre du bouton, relue à chaque focus, null hors du focus (`placeButton()`)
		this.fit = null;

		// Si `TownScene.populate()` a échoué (`abandon()`)
		this.unmounted = false;

		const camera = town.decor.photoCamera;

		if(camera === null || town.address.without.has('decor')) {
			return;
		}

		const { THREE, addons } = town.three;

		this.lens = new THREE.PerspectiveCamera(TownScene.FOV, TownPhoto.SIZE[0] / TownPhoto.SIZE[1]);

		camera.root.userData.gesture = () => this.take(false);

		// La boite se lit dans le monde, avant la première image, qui seule mettrait à jour le repère de la table
		camera.root.updateWorldMatrix(true, true);

		const box = new THREE.Box3().setFromObject(camera.root);

		this.center = box.getCenter(new THREE.Vector3());
		this.reach = box.getSize(new THREE.Vector3()).length() / 2;
		this.scale = new THREE.Vector3();
		this.aim = new THREE.Mesh(new THREE.SphereGeometry(1, 8, 6), new THREE.MeshBasicMaterial({ visible: false }));
		this.aim.position.copy(camera.root.worldToLocal(this.center.clone()));
		camera.root.add(this.aim);

		// Le bouton du clavier, posé sur l'objectif : il ne se voit qu'au focus, la souris clique l'appareil lui-même, dans la
		// scène. Il se tabule à la place que son étiquette prend dans le calque des étiquettes
		this.button = document.createElement('button');
		this.button.type = 'button';
		this.button.className = 'btn btn-primary btn-sm town-photo-take';
		this.button.textContent = town.texts.photo.take;
		this.button.addEventListener('click', () => this.take(true));
		// La taille rendue, fractionnaire : `CSS2DRenderer` applique `center` en part de celle-ci, et l'arrondi de `offsetHeight` se
		// multiplierait par un `center` d'autant plus grand que l'objectif est loin hors du canevas
		this.button.addEventListener('focus', () => {
			const { width, height } = this.label.element.getBoundingClientRect();
			this.fit = { width, height, lift: this.button.getBoundingClientRect().height / 2 };
		});
		this.button.addEventListener('blur', () => this.fit = null);

		// Le cadre que town.css borde de l'espace du bouton : le même espace le sépare de l'objectif et des bords du canevas
		const frame = document.createElement('div');
		frame.className = 'town-photo-take-frame';
		frame.append(this.button);

		this.label = new addons.CSS2DObject(frame);
		this.label.position.set(...camera.lens);
		camera.root.add(this.label);

		this.point = new THREE.Vector3();

	}

	/**
	 * Pose le bouton tenu au clavier au-dessus de l'objectif, et le serre dans le canevas, entre l'en-tête et la barre de
	 * lecture quand elles le couvrent : centré sur un appareil proche d'un bord, comme à la vue de départ d'un téléphone, il
	 * sortirait de l'écran. Le cadre se pose par son centre, compté en part de sa taille (`CSS2DObject.center`), que le
	 * serrage décale. Il se mesure au focus et non à chaque image, où la mesure forcerait un calcul de la page.
	 */
	placeButton() {

		const { size, camera } = this.town;

		if(this.fit === null || this.fit.width === 0 || size === null) {
			return;
		}

		const { width, height, lift } = this.fit;
		const point = this.label.getWorldPosition(this.point).project(camera);
		const x = (point.x + 1) / 2 * size.width;
		const y = (1 - point.y) / 2 * size.height;

		// Sur un canevas plus étroit que le cadre, le bouton tient par sa gauche
		const left = Math.max(0, Math.min(x - width / 2, size.width - width));
		const top = Math.max(size.above, Math.min(y - lift - height, size.height - size.below - height));

		this.label.center.set((x - left) / width, (y - top) / height);

	}

	/**
	 * Le cadre de la vue qui regarde vers `forward` (un vecteur de longueur 1) et tient tous les `points` dans une image
	 * de `aspect` fois sa hauteur de large, `AIR` gardé sur chaque bord, sous l'angle de la scène (`TownScene.FOV`). Comme
	 * `TownScene.getFraming()`, l'œil recule du moins qu'il peut, et la cible est le point de l'axe qui touche le sol : la
	 * caméra de la scène y ramène la sienne à chaque image (`followCamera()`). Rend `{ position, target, distance }`.
	 */
	static getFraming(THREE, forward, points, aspect) {

		const across = new THREE.Vector3().crossVectors(forward, new THREE.Vector3(0, 1, 0)).normalize();
		const up = new THREE.Vector3().crossVectors(across, forward);

		const vertical = Math.tan(TownScene.FOV * Math.PI / 360) * (1 - 2 * TownPhoto.AIR);
		const horizontal = vertical * aspect;

		const offsets = points.map(point => [point.dot(across), point.dot(up), point.dot(forward)]);

		// L'œil part du milieu des points, reculé de ce que demande le plus loin de l'axe, puis se recale et s'avance ou
		// recule jusqu'à ce que les points touchent le cadre sur deux bords opposés. La perspective rapproche du centre ce qui
		// est loin : centrer les points dans l'espace laisserait au cadre un bord vide, celui du fond, quand le barbecue est
		// devant et le bout de la table derrière. De gauche à droite, le groupe se tient au milieu ; de haut en bas, ses pieds
		// se posent sur la marge du bas, et la place qui reste va au ciel et aux arbres, plutôt qu'à l'herbe devant lui
		let [middleAcross, middleUp] = [0, 1].map(axis => {
			const values = offsets.map(offset => offset[axis]);
			return (Math.min(...values) + Math.max(...values)) / 2;
		});

		let recoil = Math.max(...offsets.map(([x, y, z]) => Math.max(Math.abs(x - middleAcross) / horizontal, Math.abs(y - middleUp) / vertical) - z));

		for(let step = 0; step < TownPhoto.STEPS; step++) {

			const depths = offsets.map(([, , z]) => z + recoil);
			const depth = depths.reduce((sum, value) => sum + value, 0) / depths.length;
			const [[leftmost, rightmost], [lowest, highest]] = [0, 1].map(axis => {
				const slopes = offsets.map((offset, index) => (offset[axis] - [middleAcross, middleUp][axis]) / depths[index]);
				return [Math.min(...slopes), Math.max(...slopes)];
			});

			middleAcross += (leftmost + rightmost) / 2 * depth;
			middleUp += (lowest + vertical) * depth;
			recoil += (Math.max((rightmost - leftmost) / horizontal, (highest - lowest) / vertical) / 2 - 1) * depth;

		}

		const position = across.clone().multiplyScalar(middleAcross).addScaledVector(up, middleUp).addScaledVector(forward, -recoil);
		const target = position.clone().addScaledVector(forward, -position.y / forward.y);

		return { position, target, distance: position.distanceTo(target) };

	}

	/**
	 * Ce que la photo cadre : chaque convive à sa place, de sa carrure à ses mains levées, la table et ses bancs, et le
	 * barbecue, dont le bonhomme de neige prend la place.
	 */
	getPoints(THREE, places, forward) {

		const across = new THREE.Vector3().crossVectors(forward, new THREE.Vector3(0, 1, 0)).normalize();
		const grill = new THREE.Box3().setFromObject(this.town.decor.models.barbecue.root);

		return [
			...Object.values(places).flatMap(({ at: [x, z] }) => [-1, 1].flatMap(side => [0, TownPhoto.REACH].map(y => new THREE.Vector3(x, y, z).addScaledVector(across, side * TownPhoto.GIRTH)))),
			...this.getTablePoints(THREE),
			grill.min,
			grill.max
		];

	}

	/**
	 * Les huit coins de la table et de ses bancs, dans son repère : la table est tournée, et la boite alignée sur les axes
	 * du monde (`TownDecor.getTableCorners()`) déborde d'elle aux deux coins où il n'y a que de l'herbe, que le cadre
	 * tiendrait alors comme s'ils comptaient. L'appareil et la boule qui le vise ne comptent pas.
	 */
	getTablePoints(THREE) {

		const table = this.town.decor.models['table-pique-nique'].root;
		const inverse = table.matrixWorld.clone().invert();
		const box = new THREE.Box3();

		table.children
			.filter(child => child !== this.town.decor.photoCamera.root)
			.forEach(child => child.traverse(object => {
				if(object.isMesh) {
					object.geometry.computeBoundingBox();
					box.union(object.geometry.boundingBox.clone().applyMatrix4(inverse.clone().multiply(object.matrixWorld)));
				}
			}));

		return [box.min, box.max].flatMap(({ x }) => [box.min, box.max].flatMap(({ y }) => [box.min, box.max].map(({ z }) => new THREE.Vector3(x, y, z).applyMatrix4(table.matrixWorld))));

	}

	/**
	 * Prend la photo : `keyboard` dit si le geste vient du bouton tenu au clavier, où le focus revient à la fermeture.
	 * Une photo en cours ne se reprend pas, et sans les gens, dont le montage a échoué, aucune ne se prend.
	 */
	take(keyboard) {

		if(this.taken !== null || this.unmounted) {
			return;
		}

		const town = this.town;
		const { THREE } = town.three;

		const snowed = TownDecor.isSnowed(town.season.date);
		// La vue se pose sur ceux qui ont un corps et sur les convives qui restent à attabler (`TownPeople.seat()`), que la
		// photo attend : une silhouette qui manque laisserait sa place vide au bord de l'image. Avant le montage, personne n'a
		// encore de corps, et chaque convive du plan compte, pour que la vue parte tout de suite vers le groupe entier
		const roles = (town.people.figure === null) ? Object.keys(town.people.people) : [...Object.keys(town.people.figures), ...town.people.seating];
		const places = Object.fromEntries(roles
			.filter(role => Object.hasOwn(TownPeople.PHOTO, role))
			.map(role => [role, TownPeople.photo(role, this.anchors, snowed)])
			.filter(([, place]) => place !== null));

		const [, , turn] = TownDecor.getSpot(TownDecor.SPOTS[TownPeople.TABLE], false);
		const elevation = TownPhoto.ELEVATION * Math.PI / 180;
		const forward = new THREE.Vector3(-Math.sin(turn) * Math.cos(elevation), -Math.sin(elevation), -Math.cos(turn) * Math.cos(elevation));
		const points = this.getPoints(THREE, places, forward);
		const photo = this.aimLens(places, forward);

		this.taken = {
			keyboard,
			playing: town.playing,
			held: town.held,
			damping: town.controls.enableDamping,
			from: { position: town.camera.position.clone(), target: town.controls.target.clone() },
			to: TownPhoto.getFraming(THREE, forward, points, town.camera.aspect),
			forward,
			photo,
			hidden: this.getStrangers(THREE, places),
			start: null,
			seated: null,
			posed: false,
			shot: false,
			url: null
		};

		town.play(false);
		town.release();

		// Sans amorti, un pas applique ce qui reste de l'élan du dernier geste puis le remet à zéro : la caméra part d'où elle
		// est. Elle reste sans amorti jusqu'à la fermeture, sans quoi chaque pas du glissé emporterait celui d'avant
		town.controls.enableDamping = false;
		town.controls.update();
		town.controls.enabled = false;

		// La montgolfière porte des passagers qui ne sont pas de l'équipe, et son vol se règle à chaque image (`TownBalloon`) :
		// elle quitte la scène plutôt que d'être cachée
		town.scene.remove(town.balloon.root);
		this.taken.hidden.forEach(root => root.visible = false);

		town.people.posing = { places, share: 0 };

		this.showVeil();

		// Le voile couvre la scène pendant que les gens se montent et que la table se remplit, et l'appareil y garde son attente
		// (`isWaiting()`)
		if(this.isFilling()) {
			this.veil.style.cursor = 'progress';
		}

		// Le focus passe au voile, d'où Échap remonte à la scène : le bouton tenu au clavier ne reste pas affiché au milieu de
		// la scène pendant que chacun gagne sa place, et rien de ce que le voile couvre ne se tabule plus (`showVeil()`)
		this.veil.focus({ preventScroll: true });

	}

	/**
	 * Les personnes hors de l'équipe dont le pied ou la tête tombe dans le cadre de la photo : elles s'effacent le temps de la
	 * photo, à l'écran comme sur l'image.
	 */
	getStrangers(THREE, places) {

		const point = new THREE.Vector3();
		const isFramed = () => {
			point.project(this.lens);
			return (Math.abs(point.x) <= 1 && Math.abs(point.y) <= 1 && Math.abs(point.z) <= 1);
		};

		return Object.entries(this.town.people.figures)
			.filter(([role, { body }]) => Object.hasOwn(places, role) === false && body.root.visible)
			.filter(([, { body }]) => [0, TownPhoto.REACH].some(height => {
				point.copy(body.root.position);
				point.y += height;
				return isFramed();
			}))
			.map(([, { body }]) => body.root);

	}

	/**
	 * Efface les personnes qui tombent dans le cadre, tel que la photo le cadre à cet instant, à la place de celles qu'elle
	 * effaçait : qui vient d'être monté n'a sa place qu'après sa première image, et qui s'y est cru dans le cadre revient.
	 */
	eraseStrangers() {

		const taken = this.taken;
		const { THREE } = this.town.three;

		taken.hidden.forEach(root => root.visible = true);
		taken.hidden = this.getStrangers(THREE, this.town.people.posing.places);
		taken.hidden.forEach(root => root.visible = false);

	}

	/**
	 * Ce qui roule et tombe entre l'objectif et le groupe, qui s'efface le temps de la photo, à l'écran comme sur l'image. Un
	 * véhicule y tombe quand une part de sa boite, la fumée du pot comprise pour le tracteur, est dans le cadre et plus près
	 * de l'objectif que le fond du groupe : il part entier, avec ce qu'il tire. Un chargement y tombe de lui-même, ou part
	 * avec le véhicule effacé sur lequel il est posé. Hors du cadre ou derrière le groupe, chacun reste. Rend les objets.
	 */
	getCrossing(THREE, places, forward) {

		const { vehicles } = this.town;
		const lens = this.lens;
		const time = Math.min(this.town.time, this.town.getYearEnd());

		const point = new THREE.Vector3();
		const vertical = Math.tan(TownScene.FOV * Math.PI / 360);
		const horizontal = vertical * lens.aspect;

		const getDepth = corner => -point.copy(corner).applyMatrix4(lens.matrixWorldInverse).z;
		const back = Math.max(...this.getPoints(THREE, places, forward).map(getDepth));

		const isCrossing = corners => {

			const views = corners.map(corner => {
				const { x, y, z } = point.copy(corner).applyMatrix4(lens.matrixWorldInverse);
				return [x / horizontal, y / vertical, -z];
			});

			return (TownPhoto.isFramed(views) && Math.min(...views.map(([, , depth]) => depth)) < back);

		};

		const [reachSide, reachAbove] = TownDecor.getExhaustReach();

		// Sans la garde de `getSolids()`, tenue pour une pièce qui roule : un véhicule qui frôle le bord du cadre sans y entrer reste
		const margin = TownVehicles.SOLID_MARGIN;

		const getCorners = ({ x, z, cos, sin, west, east, north, south, top }) => [west + margin, east - margin].flatMap(along => [north + margin, south - margin].flatMap(across => [0, top].map(y => new THREE.Vector3(x + along * cos + across * sin, y, z - along * sin + across * cos))));

		const getSmoke = solid => ({
			...solid,
			west: solid.west - reachSide,
			east: solid.east + reachSide,
			north: solid.north - reachSide,
			south: solid.south + reachSide,
			top: TownVehicles.EXHAUST[1] * TownVehicles.SCALES[TownVehicles.ROUTES[solid.key].models[0]] + reachAbove
		});

		const solids = vehicles.getSolids(time);
		const keys = new Set(solids
			.filter(solid => isCrossing(getCorners(solid)) || (solid.key === TownVehicles.TRACTOR && solid.index === 0 && isCrossing(getCorners(getSmoke(solid)))))
			.map(({ key }) => key));

		const box = new THREE.Box3();
		const center = new THREE.Vector3();

		const isOn = ({ x, z, cos, sin, west, east, north, south }) => {
			const [dx, dz] = [center.x - x, center.z - z];
			const [along, across] = [dx * cos - dz * sin, dx * sin + dz * cos];
			return (along >= west && along <= east && across >= north && across <= south);
		};

		const loads = vehicles.getLoads().filter(load => {

			box.setFromObject(load);
			box.getCenter(center);

			const corners = [box.min, box.max].flatMap(({ x }) => [box.min, box.max].flatMap(({ y }) => [box.min, box.max].map(({ z }) => new THREE.Vector3(x, y, z))));

			return (isCrossing(corners) || solids.some(solid => keys.has(solid.key) && isOn(solid)));

		});

		return [...[...keys].flatMap(key => vehicles.groups[key]), ...loads];

	}

	/**
	 * Si une part de la boite aux coins `views` tombe dans le cadre : chaque coin vaut `[x, y, profondeur]`, ses deux premières
	 * valeurs comptées telles qu'un point du bord du cadre y égale sa profondeur. Une boite que le plan de l'objectif coupe,
	 * comme le tracteur qui passe sous lui, se projetterait à l'envers : elle se lit contre les bords du cadre, et reste dehors
	 * si tous ses coins sont au-delà du même. Une boite tout entière devant l'objectif se lit sur l'image, où sa silhouette et
	 * le cadre sont convexes : ils ne se touchent pas si un côté de la silhouette les sépare, ce que ne voit pas la lecture
	 * par les bords, près d'un coin du cadre.
	 */
	static isFramed(views) {

		const isBeyond = [
			([x, , depth]) => x > depth,
			([x, , depth]) => -x > depth,
			([, y, depth]) => y > depth,
			([, y, depth]) => -y > depth,
			([, , depth]) => depth <= 0
		].some(beyond => views.every(beyond));

		if(isBeyond) {
			return false;
		}

		if(views.some(([, , depth]) => depth <= 0)) {
			return true;
		}

		const points = views.map(([x, y, depth]) => [x / depth, y / depth]);
		const frame = [[-1, -1], [-1, 1], [1, -1], [1, 1]];

		const isSeparated = ([ax, ay], [bx, by]) => {

			const side = ([x, y]) => (bx - ax) * (y - ay) - (by - ay) * (x - ax);

			return [1, -1].some(sign => points.every(point => sign * side(point) >= 0) && frame.every(corner => sign * side(corner) < 0));

		};

		return (points.some(from => points.some(to => from !== to && isSeparated(from, to))) === false);

	}

	/**
	 * Efface ce qui tombe entre l'objectif et le groupe, tel que la photo le cadre à cet instant, à la place de ce qu'elle
	 * effaçait. Ce qui l'était se montre le temps de la lecture, qui ne compte que ce qui se voit (`getLoads()`).
	 */
	eraseCrossing() {

		const { vehicles, people, three: { THREE } } = this.town;

		vehicles.erase([]);
		vehicles.erase(this.getCrossing(THREE, people.posing.places, this.taken.forward));

	}

	/**
	 * Donne à la boule qui se vise autour de l'appareil le rayon de l'appareil, ou celui de `AIM` pixels à la distance où
	 * la caméra le voit, s'il est plus grand. Elle se mesure dans le repère de l'appareil, que la table met à son échelle.
	 */
	updateAim() {

		const { camera, size } = this.town;

		if(size === null) {
			return;
		}

		const distance = camera.position.distanceTo(this.center);
		const pixel = 2 * distance * Math.tan(camera.fov * Math.PI / 360) / size.height;
		const radius = Math.max(this.reach, pixel * TownPhoto.AIM / 2);

		this.aim.scale.setScalar(radius / this.aim.parent.getWorldScale(this.scale).x);

	}

	/**
	 * La photo à l'instant `now` de l'horloge de la page, avant l'image de la scène (`TownScene.frame()`) : la caméra qui
	 * glisse vers le groupe, et la part du chemin de chacun, du même pas quand la table est déjà au complet. La photo se
	 * prend à l'image qui suit celle où tout le monde a tenu sa pose : `TownPeople.update()` l'a posée entre les deux.
	 */
	update(now) {

		if(this.aim !== null) {
			this.updateAim();
			this.placeButton();
		}

		const taken = this.taken;

		if(taken === null) {
			return;
		}

		// La paire qui se charge monte ses véhicules et ses gens à n'importe quelle image tant que la photo dure, carte ouverte
		// comprise, et chacun ne pose son chargement ou ne prend sa place qu'à l'image d'après : aucune lecture faite plus tôt ne
		// vaudrait pour celle-ci
		this.eraseCrossing();
		this.eraseStrangers();

		if(taken.shot) {
			return;
		}

		if(taken.posed) {
			this.shoot();
			return;
		}

		const town = this.town;

		taken.start ??= now;

		const glide = town.moving ? Math.min(1, (now - taken.start) / 1000 / TownPhoto.WALK) : 1;
		const along = MapScene.smooth(0, 1, glide);

		town.camera.position.lerpVectors(taken.from.position, taken.to.position, along);
		town.controls.target.lerpVectors(taken.from.target, taken.to.target, along);
		town.camera.lookAt(town.controls.target);

		// La caméra s'approche pendant que les gens se montent et que la table se remplit, et chacun gagne sa place au dernier
		// convive attablé
		if(this.isFilling()) {
			return;
		}

		if(taken.seated === null) {
			taken.seated = now;
			this.complete();
		}

		const seconds = (now - taken.seated) / 1000;
		const share = town.moving ? Math.min(1, seconds / TownPhoto.WALK) : 1;

		town.people.posing.share = share;

		taken.posed = (share === 1 && seconds >= (town.moving ? TownPhoto.WALK + TownPhoto.HOLD : 0));

	}

	/**
	 * Pose la caméra de la photo sur `places`, regardée vers `forward`, et rend son cadre (`getFraming()`).
	 */
	aimLens(places, forward) {

		const { THREE } = this.town.three;
		const photo = TownPhoto.getFraming(THREE, forward, this.getPoints(THREE, places, forward), this.lens.aspect);

		this.lens.position.copy(photo.position);
		this.lens.lookAt(photo.target);
		this.lens.updateMatrixWorld();

		return photo;

	}

	/**
	 * La table au complet : l'appareil ne montre plus d'attente, et un convive que son avatar n'a pas attablé
	 * (`TownPeople.seat()`) perd sa place, que la photo laisserait vide au bord de l'image.
	 */
	complete() {

		const taken = this.taken;
		const { figures, posing } = this.town.people;
		const places = Object.fromEntries(Object.entries(posing.places).filter(([role]) => Object.hasOwn(figures, role)));

		if(Object.keys(places).length < Object.keys(posing.places).length) {
			posing.places = places;
			taken.photo = this.aimLens(places, taken.forward);
		}

		this.veil.style.cursor = '';

	}

	/**
	 * Rend la photo sur sa caméra, à sa taille, sans ce qui n'est pas du bourg : les plaques des frises, l'étoile du lieu
	 * choisi, le voile du survol, et l'appareil lui-même ; sans les pièces non plus, qui disent les comptes et non la fête
	 * (`getCoins()`). La carte d'ombres du soleil ne se refait que sur demande (`TownSeason`), et celle de la dernière image
	 * porte les pièces : elle se redemande pour la photo, sans l'ombre des pièces, puis pour la scène, qui les retrouve. Le
	 * canevas ne garde pas son image après l'affichage (sans `preserveDrawingBuffer`, qui coûterait à chaque image pour un
	 * geste rare) : elle se lit dans la tâche même qui la dessine, et se pose sur le ciel, que la page peint derrière le
	 * canevas transparent (town.css). La scène se rend ensuite à sa taille.
	 *
	 * Elle se lit par `readPixels`, en RGBA par contrat de WebGL, sans passer par une copie du canevas : les photos sorties par
	 * `drawImage` puis `toBlob` ont eu sous Firefox le rouge et le bleu échangés (relevé le 2026-11-01), la scène à l'écran
	 * gardant ses couleurs. Le canevas 2D ne fait ensuite que recevoir ces octets et les encoder, d'où `willReadFrequently`,
	 * qui demande de le garder en mémoire plutôt que sur la carte.
	 */
	shoot() {

		const town = this.town;
		const taken = this.taken;
		const { THREE } = town.three;
		const { renderer, scene } = town;
		const lens = this.lens;
		const [width, height] = TownPhoto.SIZE;

		taken.shot = true;

		lens.near = TownScene.getNear(taken.photo.distance);
		lens.far = town.camera.far;
		lens.updateProjectionMatrix();

		const hidden = [...town.plates.map(({ sprite }) => sprite), town.star.mesh, town.hoverVeil, town.decor.photoCamera.root, ...this.getCoins()].filter(object => object.visible);
		const fog = [scene.fog.near, scene.fog.far];
		const ratio = renderer.getPixelRatio();
		const size = renderer.getSize(new THREE.Vector2());

		hidden.forEach(object => object.visible = false);
		[scene.fog.near, scene.fog.far] = TownScene.getFog(taken.photo.distance);

		renderer.setPixelRatio(1);
		renderer.setSize(width, height, false);
		town.sun.shadow.needsUpdate = true;
		renderer.render(scene, lens);

		const gl = renderer.getContext();
		const pixels = new Uint8Array(width * height * 4);

		gl.readPixels(0, 0, width, height, gl.RGBA, gl.UNSIGNED_BYTE, pixels);

		const canvas = document.createElement('canvas');
		canvas.width = width;
		canvas.height = height;

		const context = canvas.getContext('2d', { willReadFrequently: true });
		const image = context.createImageData(width, height);

		TownPhoto.compose(pixels, width, height, town.season.color.getHex(), image.data);
		context.putImageData(image, 0, 0);

		renderer.setPixelRatio(ratio);
		renderer.setSize(size.x, size.y, false);
		[scene.fog.near, scene.fog.far] = fog;
		hidden.forEach(object => object.visible = true);

		town.sun.shadow.needsUpdate = true;
		renderer.render(scene, town.camera);

		canvas.toBlob(blob => this.show(blob), 'image/png');

	}

	/**
	 * Écrit dans `target`, opaques et de haut en bas, les `pixels` lus du canevas : WebGL les rend de bas en haut, et leur
	 * couleur déjà multipliée par leur opacité, puisque le canevas se compose ainsi sur la page. Ce que l'opacité laisse
	 * passer vient donc du ciel `sky`, une couleur en hexadécimal, sans jamais diviser la couleur du pixel.
	 */
	static compose(pixels, width, height, sky, target) {

		const [skyRed, skyGreen, skyBlue] = [sky >> 16 & 255, sky >> 8 & 255, sky & 255];

		for(let row = 0; row < height; row++) {

			let from = (height - 1 - row) * width * 4;
			let to = row * width * 4;

			for(let column = 0; column < width; column++) {

				const open = (255 - pixels[from + 3]) / 255;

				target[to] = pixels[from] + skyRed * open;
				target[to + 1] = pixels[from + 1] + skyGreen * open;
				target[to + 2] = pixels[from + 2] + skyBlue * open;
				target[to + 3] = 255;

				from += 4;
				to += 4;

			}

		}

	}

	/**
	 * Les pièces du bourg : les piles, leurs socles et les pièces en route ou en saut (`TownCoins`), celles des convois
	 * (`TownConvoys`) et la pièce de tête de chaque frise (`TownCoins.putHead()`).
	 */
	getCoins() {

		const town = this.town;

		return [town.coins.root, town.convoys.root, town.curve.coin, town.treasuryCurve.coin];

	}

	/**
	 * Le voile posé sur la scène dès le déclenchement : il prend les clics et la molette, qui ne vont plus à la caméra, et
	 * un clic sur lui, hors de la carte et de l'appareil (`isOnCamera()`), ferme la photo. La carte y arrive avec l'image (`show()`).
	 */
	showVeil() {

		this.veil = document.createElement('div');
		this.veil.className = 'town-photo';
		this.veil.tabIndex = -1;

		// Tab tourne entre les boutons de la carte, et ne sort pas du voile : la lecture, le plein écran ou le bouton de
		// l'appareil, qu'il couvre, ne se prennent pas sous la photo
		this.veil.addEventListener('keydown', event => {

			if(event.key !== 'Tab') {
				return;
			}

			event.preventDefault();

			const buttons = [...this.veil.querySelectorAll('a[href], button')];

			if(buttons.length > 0) {
				const index = buttons.indexOf(document.activeElement);
				const next = (index === -1) ? (event.shiftKey ? buttons.length - 1 : 0) : (index + (event.shiftKey ? -1 : 1) + buttons.length) % buttons.length;
				buttons[next].focus();
			}

		});
		this.veil.addEventListener('click', event => {

			if(event.target.closest('.town-photo-card') === null && this.isOnCamera(event) === false) {
				this.close();
			}

		});
		this.veil.addEventListener('wheel', event => event.preventDefault(), { passive: false });

		this.town.container.append(this.veil);

	}

	/**
	 * Si le clic `event` sur le voile retombe sur l'appareil avant que la photo soit prise : c'est le même geste, cliqué
	 * deux fois, et il ne relance ni n'annule rien. Ailleurs sur la scène, le clic annule l'attente.
	 */
	isOnCamera(event) {

		if(this.taken.shot) {
			return false;
		}

		// Le tir du clic et du survol : ce qui cache l'appareil à un clic le cache aussi au second
		const { gesture } = this.town.getAim(this.town.getPoint(event));

		return (gesture !== null && gesture.object === this.town.decor.photoCamera.root);

	}

	/**
	 * L'éclair, puis la carte de la photo, son image, « Enregistrer l'image », qui la télécharge sous le nom de la structure
	 * et de l'exercice, et « Fermer ». Une photo fermée avant que son image soit prête n'en montre aucune. Sous
	 * `prefers-reduced-motion`, pas d'éclair.
	 */
	show(blob) {

		if(this.taken === null) {
			return;
		}

		const texts = this.town.texts.photo;

		this.taken.url = URL.createObjectURL(blob);

		const card = document.createElement('div');
		card.className = 'util-card town-photo-card';

		const image = document.createElement('img');
		image.className = 'town-photo-image';
		image.src = this.taken.url;
		image.alt = texts.alt;
		image.width = TownPhoto.SIZE[0];
		image.height = TownPhoto.SIZE[1];

		const actions = document.createElement('div');
		actions.className = 'town-photo-actions';

		const save = document.createElement('a');
		save.className = 'btn btn-primary';
		save.href = this.taken.url;
		save.download = texts.file;
		save.textContent = texts.save;

		const close = document.createElement('button');
		close.type = 'button';
		close.className = 'btn btn-form';
		close.textContent = texts.close;
		close.addEventListener('click', () => this.close());

		actions.append(save, close);
		card.append(image, actions);
		this.veil.append(card);

		// L'éclair passe sur la carte, qui apparait sous lui
		if(this.town.moving) {
			const flash = document.createElement('div');
			flash.className = 'town-photo-flash';
			flash.addEventListener('animationend', () => flash.remove());
			this.veil.append(flash);
		}

		// Au clavier, le focus passe à « Enregistrer l'image », d'où « Fermer » se tabule. À la souris, il reste au voile, d'où
		// Échap remonte à la scène
		if(this.taken.keyboard) {
			save.focus();
		}

	}

	isTaken() {
		return (this.taken !== null);
	}

	/**
	 * Si les gens se montent ou si la table se remplit : `TownPeople.mount()` pose sa fabrique en premier et nomme les convives
	 * qui restent à attabler dans la même tâche, entre deux images, et un montage qui lève en chemin passe par `abandon()`.
	 */
	isFilling() {

		const { figure, seating } = this.town.people;

		return (this.unmounted === false && (figure === null || seating.length > 0));

	}

	/**
	 * `TownScene.populate()` a échoué, à n'importe laquelle de ses étapes : la table n'est plus sûre de se remplir. La photo armée
	 * se ferme et rend la scène, et la suivante ne s'arme pas.
	 */
	abandon() {

		this.unmounted = true;
		this.close();

	}

	/**
	 * Si `object`, que vise le pointeur, est l'appareil pendant que les gens se montent ou que la table se remplit : la photo
	 * attendra le dernier convive, et le curseur le dit (`TownScene.hover()`).
	 */
	isWaiting(object) {
		return (this.aim !== null && object === this.town.decor.photoCamera.root && this.isFilling());
	}

	/**
	 * Ferme la photo et rend la scène telle qu'elle était au déclenchement : chacun à son tour de l'instant, la montgolfière
	 * et ceux que la photo a effacés, personnes et véhicules, la caméra, la vue qu'elle tenait, la lecture, et le focus à ce qui l'avait.
	 */
	close() {

		const taken = this.taken;

		if(taken === null) {
			return;
		}

		const town = this.town;

		this.taken = null;

		town.people.posing = null;
		town.scene.add(town.balloon.root);
		taken.hidden.forEach(root => root.visible = true);
		town.vehicles.erase([]);

		town.camera.position.copy(taken.from.position);
		town.controls.target.copy(taken.from.target);
		town.camera.lookAt(taken.from.target);
		town.controls.update();
		town.controls.enableDamping = taken.damping;
		town.controls.enabled = true;

		town.held = taken.held;
		town.placeCamera();
		town.showOverviewButton();

		if(taken.playing) {
			town.play(true);
		}

		if(taken.url !== null) {
			URL.revokeObjectURL(taken.url);
		}

		const focused = this.veil.contains(document.activeElement);

		this.veil.remove();
		this.veil = null;

		if(taken.keyboard) {
			this.button.focus();
		} else if(focused) {
			town.container.focus({ preventScroll: true });
		}

	}

	/**
	 * Libère la photo quand la scène se ferme, sans la rendre : la caméra et ses commandes partent avec la scène, et une
	 * exception ici priverait les disposables suivants de leur tour.
	 */
	dispose() {

		if(this.taken !== null) {

			if(this.taken.url !== null) {
				URL.revokeObjectURL(this.taken.url);
			}

			this.taken = null;
			this.veil.remove();
			this.veil = null;

		}

		if(this.button !== null) {
			this.label.element.remove();
			this.aim.geometry.dispose();
			this.aim.material.dispose();
		}

	}

}
