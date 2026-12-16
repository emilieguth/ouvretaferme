// Les véhicules du bourg. Chargé après `town.js`, dont `ROUTES` lit `TownRoads` à sa déclaration.

/**
 * Les véhicules : un camion, un tracteur et sa remorque, une camionnette. Le camion fait un passage chaque mois, comme
 * dans la maquette, du dépôt au cochon et retour, et n'y porte une palette que le mois qui règle un achat, avec un plan.
 * Avec un plan, le tracteur ne sort que le mois d'un achat assez gros ou de la livraison d'un équipement, de la raquette
 * du hangar du stock au quai de la place et retour, par la concession le mois d'un équipement ; sans plan, il fait seul
 * le tour du champ dessiné aux mois de son travail, comme dans la maquette, et le mois d'un équipement, avec une
 * remorque, va à la concession à la place de ce tour (`getFarm()`). Un plan sans parcelle tracée n'en a pas. La camionnette se gare au
 * rond des clients ; avec un plan, elle va chercher au hangar la récolte qu'ils achètent, sur un cycle de quatre mois
 * (`getCycle()`).
 *
 * Le camion fait un tour fermé (`getTour()`) et s'arrête sur la place, hayon abattu, où il fait son demi-tour : une
 * marche arrière à l'allure `REVERSING`, un arrêt, puis le départ en avant à sa croisière. Il rentre au dépôt en marche
 * arrière, à l'allure `DOCKING`, et s'y gare le cul contre le rideau. La palette avance au bout
 * du hayon, où le magasinier la prend et la porte jusqu'à la remorque du tracteur arrêté au quai, qui la rapporte au
 * hangar du stock (`getCargo()`, `TownPeople.carry()`). L'équipement sort de la concession, saute sur la remorque et
 * saute à sa place au hangar. La camionnette recule sur l'aire du hangar jusqu'à sa porte, dans la moitié que laissent
 * les vantaux repliés, où elle s'arrête portes arrière ouvertes dans la baie, le temps qu'on la charge. Le tracteur fait
 * demi-tour par une boucle au bout du sien. Leurs modèles viennent de la paire commune, qui arrive après la première
 * image (`mount()`) : d'ici là, et pour un modèle que la cuisson ne porte pas, la place reste vide.
 *
 * Ni clic ni étiquette, comme les chaussées.
 */
class TownVehicles {

	// La taille de chaque véhicule, par modèle de la paire commune : celle de la maquette, qui grandit les siens de 1,2 (POC
	// annee.js:21, plan.js:467), rapportée à la longueur hors tout de son modèle. Le camion de la maquette fait 8 m, son
	// tracteur 4,6, sa camionnette 5,4 et sa remorque 6,9, timon compris (plan.js:469) ; ceux de la paire commune 7, 4,17,
	// 4,52 et 5,67, qu'une même taille ferait lire de 9 à 18 % plus courts que ceux de la maquette (Vehicles)
	static SCALES = { camion: 1.371, tracteur: 1.324, remorque: 1.46, utilitaire: 1.434 };

	// La taille de la palette et de ce qu'elle porte, celle de la maquette (POC annee.js:320)
	static PALLET_SCALE = 1.5;

	// Ce qu'est un passage : l'aller et le retour dans le mois, ou, à faux, une seule traite, le véhicule attendant à l'autre
	// bout le mois de sa prochaine sortie. Le seul endroit où ce choix se lit
	static IS_ROUND = true;

	// Dans le repère d'un modèle, en mètres : l'arrière du tracteur derrière son origine, et le timon de la remorque devant
	// la sienne
	static HITCH = [2.09, 3.42];

	// La hauteur de l'attelage dans le repère des modèles, en mètres
	static HITCH_HEIGHT = .5;

	// Le véhicule qui fume quand on le clique, et le haut de son pot d'échappement, dans le repère de son modèle (avant vers
	// +X), en mètres, d'où le décor fait partir ses bouffées. Le modèle vient de la paire commune, que le bourg ne cuit pas :
	// la place est mesurée sur sa géométrie plutôt que lue sur une ancre
	static TRACTOR = 'tractor';
	static EXHAUST = [1, 2.75, -.32];


	// Le véhicule qui n'existe qu'avec l'étalage
	static VAN = 'van';

	// Le véhicule qui décharge une palette pendant l'attente du bout de son trajet
	static UNLOAD = 'truck';

	// La demi-longueur et la demi-largeur de sa caisse, en mètres du modèle, celles de la boite de `camion` (Vehicles) :
	// les pièces la contournent à l'arrêt (`TownCoins.getStops()`), qu'elles planifient avant que la paire commune,
	// qui porte le modèle, ne soit chargée
	static UNLOAD_BOX = [3.5, 1.165];

	// La demi-longueur et la demi-largeur de la caisse de la camionnette, en mètres du modèle, celles de la boite de
	// `utilitaire` (Vehicles) : garée à sa place la plus grande part de l'année, au bord de la terre de sa rue, elle se
	// contourne comme le camion, pour la même raison
	static VAN_BOX = [2.26, .875];

	// L'abscisse de son ancre `chargement` et la demi-profondeur de la palette posée en travers derrière lui, en mètres
	// des modèles, celles de `camion` et de `palette` (Vehicles) : les pièces contournent aussi la palette que le
	// magasinier prend derrière lui, pour la même raison
	static UNLOAD_PALLET = [-3.4, .4];

	// Le tracteur et sa remorque, l'arrière et l'avant de leur boite le long de leur axe et leur demi-largeur, en mètres
	// des modèles, ceux de `tracteur` et de `remorque` (Vehicles) : les pièces les contournent arrêtés au quai, pour la
	// même raison
	static HAUL_BOXES = { tracteur: [-2.0894, 2.08, 1.14], remorque: [-2.25, 3.42, 1.165] };

	// La part du mois que prend une pièce mobile pour s'ouvrir, et autant pour se fermer : une attente commence par
	// l'ouvrir et finit par la fermer
	static OPEN = .025;

	// Le rideau du dépôt, comme au POC (annee.js:525) : il attend cette part du mois après le départ du camion pour se
	// baisser, et prend la seconde pour descendre, puis autant pour remonter avant son retour
	static SHUTTER = [.03, .05];

	// Les pièces mobiles des modèles, par leur nom dans la cuisson : l'axe autour duquel elles tournent sur leur pivot, et
	// de combien une fois ouvertes. Le hayon s'abat vers l'arrière en quai à hauteur de plancher, les portes arrière
	// s'ouvrent chacune vers son flanc, un peu au-delà de l'équerre, comme sur les images de référence du modèle
	static PIECES = {
		hayon: ['z', Math.PI / 2],
		porteG: ['y', -100 * Math.PI / 180],
		porteD: ['y', 100 * Math.PI / 180]
	};

	// Les roues des modèles, par leur nom dans la cuisson, chacune sur le pivot de son moyeu (FLX-70). Elles tournent de la
	// distance roulée sur leur rayon, et seules celles de l'avant, `roueAV`, braquent
	static WHEELS = ['roueAVG', 'roueAVD', 'roueARG', 'roueARD', 'roueG', 'roueD'];

	// Le braquage des roues avant, aux lois de la maquette du bourg : tant de radians par radian de cap sur un mètre,
	// au plus de tant de radians
	static STEER = [3.4, .55];

	// La palette sur le hayon, dans le repère du camion depuis son ancre `chargement` au seuil de la caisse : elle part de
	// 75 cm à l'intérieur et s'arrête au milieu du hayon abattu, long de 1,5 m. Le magasinier vient l'y prendre, debout
	// derrière le hayon, dans l'axe du camion, à tant de mètres du modèle derrière l'ancre (FLX-50)
	static PALLET_GATE = [.75, -.75];
	static PALLET_DROP = -2.1;

	// La demi-longueur de la palette, en mètres du modèle `palette`, que `Vehicles` compare à sa boite : le magasinier se
	// rend à sa place sur la remorque (`getSlot()`), qu'il lit avant que la paire commune, qui porte le modèle, ne soit
	// chargée
	static PALLET_HALF = .6;

	// Le tracteur sort le mois qui règle au moins tant d'euros d'achats, ou qui reçoit un équipement (`getEquipments()`)
	static PAID = 500;

	// Les pièces de la palette : une par tranche de tant d'euros d'achats réglés dans le mois, à l'arrondi le plus proche,
	// une au moins et tant au plus, comme dans la maquette (`plan.js`)
	static PALLET = [4000, 6];

	// Ce que porte la palette change d'une livraison à la suivante, et le fichier comptable ne dit pas ce qui a été
	// livré : la forme suit le rang de la livraison dans l'exercice (`getShape()`), parmi les six de la maquette
	// (`annee.js`). Chacune a son modèle cuit du bourg, ou le volume simple qu'en fait `getSimple()`, une caisse de bois
	// ou un fût, son emprise sur la palette, une pièce seule ou non, et la place de sa pièce `i` sur `n`,
	// `[x, étage, z, cap, échelle]` : x et z en mètres de la palette de la maquette, l'étage en hauteurs de pièce
	static SHAPES = [
		{ model: 'carton', footprint: .62, place: i => [(i % 2 - .5) * .7, Math.floor(i / 2), .08 * Math.sin(i * 3), .2 * Math.sin(i * 5), 1] },
		{ model: 'sac', footprint: .95, place: i => [.05 * Math.sin(i * 4), Math.floor(i / 2) * .82, (i % 2 - .5) * .62, .1 * Math.sin(i * 5), 1] },
		{ model: 'pneu', footprint: .68, place: i => [(i % 2 - .5) * .74, Math.floor(i / 2), 0, i * 1.1, 1] },
		{ model: 'jerrican', footprint: .42, place: (i, n) => [(i % 3 - 1) * .48, 0, (n > 3) ? (Math.floor(i / 3) - .5) * .52 : 0, .3 * Math.sin(i * 7), 1] },
		{ model: null, simple: 'crate', footprint: 1.06, single: true, place: (i, n) => [0, 0, 0, 0, .72 + .08 * n] },
		{ model: null, simple: 'drum', footprint: .524, place: (i, n) => [(i % 3 - 1) * .5, 0, (n > 3) ? (Math.floor(i / 3) - .5) * .56 : 0, 0, 1] }
	];

	// La palette de la maquette mesure 1,5 m sur 1,3, celle de la paire commune 1,2 sur 0,8 : ses pièces s'y posent à
	// cette part de leurs places et de leurs emprises, la largeur de la nôtre débordée de quelques centimètres
	static SHAPE_FIT = .7;

	// La caisse du socle, à sa taille dans les mains d'une personne et dans la récolte, 45 cm de long comme dans la scène
	// de la production
	static CRATE = .45;

	// Les couleurs des deux volumes simples, celles de la maquette : le bois clair et sombre de la caisse, le bleu du fût et
	// la tôle de ses cercles
	static WOOD = ['#c79a62', '#6f4b32'];
	static DRUM = ['#3b6fb5', '#6f7a80'];

	// Au plus tant de livraisons d'équipement dans l'exercice, les plus chères d'abord
	static DELIVERIES = 8;

	// Le modèle de tout équipement, qui arrive en caisse et, avec un plan, reste rangé au hangar : rien ne se pose à côté du
	// bâtiment, une chambre froide ou un quad se lisant comme les autres par l'étiquette et la fiche du lieu (décidé le 2026-10-31)
	static PACKING = 'caisse';

	// Les secondes que met à s'effacer la caisse posée devant le garage, sans plan, une fois le tracteur reparti : la
	// maquette ne la laisse pas sur place, l'achat se lisant ensuite dans la fiche (`annee.js:564`)
	static FADE = .6;

	// Sans plan, son trajet part et finit dans le virage serré du repos, où une remorque de cette longueur se plierait :
	// elle grandit une fois dans l'alignement du tracteur, `TOW_AFTER` secondes après son départ, et rétrécit dès qu'il
	// quitte la caisse, en `TOW_FADE` secondes
	static TOW_AFTER = .3;
	static TOW_FADE = .25;

	// Le temps, en secondes, que met l'équipement à monter sur la remorque, autant à en sauter jusqu'à la porte du hangar et
	// à y entrer, la moitié pour chacun, comme la palette (`SITES`), et la hauteur de ce saut en mètres (DET-19). Ce qui
	// quitte la remorque ne s'en écarte ni ne pivote avant la part `HOP_CLEAR` de son saut : sa largeur traverserait la
	// ridelle
	static GLIDE = 1.1;
	static HOP = 2.5;
	static HOP_CLEAR = .15;
	// Sans plan, la caisse saute par le flanc de la remorque, dont sa largeur reste au-dessus sur presque tout le saut : elle le
	// passe plus haut
	static HOP_SIDE = 5;

	// La hauteur, en mètres, dont le magasinier lève la palette en la posant par-dessus la ridelle (`placePallet()`)
	static HOP_SET = 1.2;

	// La hauteur dont le chargement dépasse le plancher de la remorque, palette la plus haute comprise, et le jeu qu'une
	// pièce garde autour de la boite d'un véhicule pour le hayon, les portes et les rétroviseurs, en mètres (`getSolids()`)
	static LOAD_TOP = 3;
	static SOLID_MARGIN = 1;

	// La pièce du modèle `caisse` qui la remplit de récolte : l'équipement en caisse arrive et reste fermé au hangar, où
	// il se lirait sinon comme les cagettes de la récolte, du même modèle, à quelques mètres de lui
	static CONTENTS = 'contenu';

	// Le couvercle qui la ferme, posé sur sa boite sombre, qui, vue de haut, se lirait sinon comme un bac de terreau : un
	// plateau du bois clair des lattes, aux mesures du modèle (`caisse.js`, 0,9 × 0,6 m, la boite à 0,43 m), en trois
	// planches que séparent deux joints du bois sombre, `[x, largeur]`. Six triangles, vus d'en haut seulement
	static LID = { width: .9, depth: .6, height: .435, joints: [[-.15, .03], [.15, .03]] };

	// Où passe ce que le tracteur rapporte au hangar, `[x, z]` du bourg (POC plan.js:1017-1018, annee.js:393-396). La
	// palette et l'équipement glissent de la remorque jusqu'à `door`, devant la façade, au milieu de la baie que laissent
	// les vantaux repliés (`TownField.LEAVES`), de leur bord est, x -80,88, au mur du jambage, x -77,74 : la caisse de
	// l'équipement, 2,98 m sur 1,99, n'y passe que de face, à 8 cm de chaque bord. Ils la traversent tout droit jusqu'à
	// `through`, derrière les vantaux, puis longent la façade vers l'ouest jusqu'à `aside`, hors du tas de la récolte
	// (`TownHarvest.PILE`), qui tient l'est de la porte : entre les vantaux, au sud, et le tas, au nord, la caisse n'a que
	// 2,2 m, et `through` la tient à 7 cm des vantaux. De là, ils vont à leur place, `inside` pour la palette, qui s'y
	// efface, et la sienne (`STORE`) pour l'équipement. `inside` ne passe pas à l'est d'`aside`, sans quoi `enter()` ferait
	// faire à la palette le détour par `lane`. Ce qui se range à l'est de `aside` monte d'abord derrière la brouette de
	// celui qui charge (`TownPeople.POSTS`, `loader`), puis passe à `lane` avant de rejoindre sa place en biais. Entre
	// celui qui charge et la caisse rangée à l'ouest de la dernière place, le biais laisse 2 cm à la boite de sa
	// silhouette, qui ne contient pas ses gestes, et 4 cm à la caisse rangée, lus par Racket toutes les 5 ms. Ils
	// s'écrivent en nombres : ce fichier se charge avant `TownField`, et Racket les tient face à la baie du hangar
	static SITES = {
		door: [-79.31, -9.5],
		through: [-79.31, -11.975],
		aside: [-80.38, -11.975],
		lane: [-80.3, -18.9],
		inside: [-80.38, -18]
	};

	// La porte de la concession, sur le plan de son ancre `sortie`, puis l'intérieur d'où l'équipement vient jusqu'à elle
	// avant de sauter sur la remorque (`stow()`) : assez loin derrière la façade pour que la caisse y soit entière, et
	// `sill` au-dessus de la route, ce qui la pose sur le seuil au lieu de l'y enfoncer
	static DEALERSHIP = { door: [27, -33.1], inside: [27, -37], sill: .08 };

	// L'équipement en caisse reste au hangar une fois livré, une place par livraison dans l'ordre des livraisons, `[x, z]`
	// du bourg : deux colonnes autour de l'axe de la porte, sur quatre rangs depuis le fond. Celle de l'ouest se tient à
	// 18 cm du tas du stock (`TownStock.FROM_DOOR`) pour laisser sa place au biais de `SITES`. À la taille de la remorque
	// (`stow()`), une caisse fait 3 m de large et 2 m de profondeur : le rang de devant laisse 2 m derrière `inside`, où
	// s'efface ce qui ne reste pas, et une caisse entre jusqu'à sa place sans passer sur une autre, celles de devant
	// arrivant après elle. Il y en a autant que de `DELIVERIES`
	static STORE = [
		[-83.25, -28.5], [-79.17, -28.5],
		[-83.25, -26], [-79.17, -26],
		[-83.25, -23.5], [-79.17, -23.5],
		[-83.25, -21], [-79.17, -21]
	];

	// Le chemin de chaque entrée au hangar (`enter()`), ses points et ses longueurs, pris une fois par place : il se lit à
	// chaque image du glissé
	static entries = new WeakMap();

	// Le garage du tracteur de la ferme, sans plan, `[x, z, cap]`, porte au sud du modèle, au nord-ouest du champ dessiné,
	// porte vers le repos du tracteur, à 66 cm de son tour et à 2,7 m de ce que balaie le camion (Field). La maquette n'en
	// dessine que l'aire, et sa place, devant la porte du cochon, est sur le passage des cueilleurs et du camion, qui la
	// touchent à 57 cm et à 0. Avec un plan, le tracteur se range dans la raquette du hangar du stock
	static GARAGE = { model: 'garage', drawn: [-54.5, -10, 0], scale: 1.4 };

	// Le plancher de la remorque dans le repère de son modèle, mesuré sur sa géométrie : ses bords arrière et avant, sa
	// hauteur et sa demi-largeur. La palette en tient l'avant, l'équipement le carré de l'arrière
	static BED = [-2.17, 1.67, 1.05, 1.02];

	// La caisse d'un véhicule sur ses ressorts, aux lois de la maquette. Elle se cabre au départ et pique au freinage, en
	// radians par m/s², au plus de tant de radians
	static PITCH = [.0022, .045];

	// Elle penche vers l'extérieur d'un virage, en radians par m/s et par radian de cap sur un mètre, au plus de tant
	static ROLL = [.012, .05];

	// Elle vibre avec le moteur : de tant de mètres au plus, tant de fois par mètre parcouru, à plein dès tant de m/s
	static SHAKE = [.035, 1.3, 6];

	// Elle plonge du nez à chaque arrêt d'un rebond qui s'éteint : son amplitude en radians, sa pulsation et son
	// amortissement par seconde. Le rebond part de zéro, la course finissant à accélération nulle (`TownMotion.ease()`) :
	// parti de son amplitude, il ferait sauter la caisse d'un coup à l'arrêt
	static SETTLE = [.035, 13, 5];

	// Le pas de temps, en secondes, où se lisent la vitesse et l'accélération d'un véhicule
	static DELTA = .05;

	/**
	 * `value` ramenée entre `-max` et `max`, pour les angles de la caisse comme pour le sinus de l'inclinaison de la
	 * remorque.
	 */
	static clamp(value, max) {
		return Math.min(max, Math.max(-max, value));
	}

	/**
	 * La caisse d'un véhicule et de ce qu'il tire à un instant, `[tangage, roulis, hauteur]` chacun, lue en différences
	 * finies sur `driveAt()`. `boxes` sont les boites de ses modèles. Un véhicule bascule sur le bord de sa boite qui reste
	 * au sol, jamais sur son origine, qui est au milieu : la hauteur le remonte d'autant. Ce qu'il tire prend son roulis
	 * sans vibrer, et s'incline sur l'arrière de sa boite pour que son timon reste à la hauteur de l'attelage. Garé, sans
	 * traite ou avant la première, rien ne bouge : les différences finies n'y ont rien à lire.
	 */
	static getBody(vehicle, time, boxes) {

		if(vehicle.trips.length === 0 || time < vehicle.trips[0].start) {
			return TownVehicles.getBodies(vehicle, boxes, 0, 0, 0);
		}

		const delta = TownVehicles.DELTA;
		const [behind, here, ahead] = [time - delta, time, time + delta].map(moment => TownMotion.driveAt(vehicle.trips, moment));

		const speed = (ahead - behind) / (2 * delta);
		const acceleration = (ahead - 2 * here + behind) / (delta * delta);
		const yaw = vehicle.path.at(here + .5)[2] - vehicle.path.at(here - .5)[2];
		const turn = Math.atan2(Math.sin(yaw), Math.cos(yaw)) * Math.sign(speed);

		const [pitchRate, pitchMax] = TownVehicles.PITCH;
		const [rollRate, rollMax] = TownVehicles.ROLL;
		const [shake, period, full] = TownVehicles.SHAKE;
		const [settle, frequency, damping] = TownVehicles.SETTLE;

		const last = vehicle.trips.filter(({ run }) => run.start + run.duration <= time).at(-1);
		const since = (last === undefined) ? null : time - last.run.start - last.run.duration;
		const bounce = (since === null) ? 0 : settle * Math.exp(-damping * since) * Math.sin(frequency * since);

		const pitch = TownVehicles.clamp(acceleration * pitchRate, pitchMax) - bounce;
		const roll = TownVehicles.clamp(turn * Math.abs(speed) * rollRate, rollMax);

		const [[west, , north], [east, , south]] = boxes[0];
		const lowest = Math.min(...[west, east].flatMap(x => [north, south].map(z => x * Math.sin(pitch) - z * Math.sin(roll) * Math.cos(pitch))));
		const lift = (shake * Math.abs(Math.sin(here * period)) * Math.min(1, Math.abs(speed) / full) - lowest) * TownVehicles.SCALES[vehicle.models[0]];

		return TownVehicles.getBodies(vehicle, boxes, pitch, roll, lift);

	}

	/**
	 * Les caisses d'un véhicule sous le tangage, le roulis et la levée de sa caisse de tête, comme `getBody()` les rend :
	 * la remorque suit le tracteur par son timon, y compris à l'arrêt, où l'attelage la tient inclinée.
	 */
	static getBodies(vehicle, boxes, pitch, roll, lift) {

		const [scale, towedScale] = vehicle.models.map(model => TownVehicles.SCALES[model]);
		const bodies = [[pitch, roll, lift]];

		if(boxes.length > 1) {

			const [back] = TownVehicles.HITCH;
			const [[rear, , side]] = boxes[1];
			const [, [front]] = boxes[1];
			const sway = Math.abs(side * Math.sin(roll));
			// Le timon monte, en mètres de la remorque, de ce que monte l'arrière du tracteur, et de l'écart entre les deux
			// hauteurs d'attelage : la même dans les deux modèles, qui ne se rendent pas à la même taille
			const hitch = (lift - back * Math.sin(pitch) * scale + TownVehicles.HITCH_HEIGHT * (scale - towedScale)) / towedScale;
			const tilt = Math.asin(TownVehicles.clamp((hitch - sway) / (front - rear), 1));

			bodies.push([tilt, roll, (sway - rear * Math.sin(tilt)) * towedScale]);

		}

		return bodies;

	}

	/**
	 * Les roues d'un véhicule à un instant, `[distance, braquage]` : la distance qu'il a roulée depuis le début de
	 * l'exercice, en mètres du plateau, comptée en arrière quand il recule, et l'angle de ses roues avant. La distance
	 * s'additionne trajet par trajet, et non d'après la place sur le trajet, qui revient à zéro quand un trajet en boucle
	 * repart de son repos : les roues y sauteraient d'un tour arbitraire. Le braquage suit la courbure du trajet là où il se
	 * tient, et non sa vitesse : un véhicule arrêté dans un virage garde ses roues tournées, et ne les redresse pas d'un
	 * coup en repartant. Il se compte sur l'avance du cap : en marche arrière, un même virage du trajet se braque de
	 * l'autre côté, et les roues changent de côté au rebroussement, où le véhicule s'arrête.
	 */
	static getWheels({ path, trips, rest = null }, time) {

		const place = (rest === null) ? TownMotion.driveAt(trips, time) : rest;
		const rolled = trips.reduce((sum, trip) => (trip.start > time) ? sum : sum + TownVehicles.getAhead(path, TownMotion.driveAt([trip], time)) - TownVehicles.getAhead(path, trip.from), 0);
		const yaw = path.at(place + .5)[2] - path.at(place - .5)[2];
		const sense = (path.cusps.reduce((count, cusp) => (cusp < place) ? count + 1 : count, 0) % 2 === 0) ? 1 : -1;
		const [rate, max] = TownVehicles.STEER;

		return [rolled, Math.min(max, Math.max(-max, Math.atan2(Math.sin(yaw), Math.cos(yaw)) * rate * sense))];

	}

	/**
	 * La distance que le cap d'un véhicule a parcourue en avant de 0 à `place` sur son trajet `path` : entre deux
	 * rebroussements, un tronçon sur deux se roule en marche arrière, le cap regardant à l'opposé du sens du trajet
	 * (`TownMotion.getPath()`), et s'y compte à rebours.
	 */
	static getAhead({ cusps }, place) {
		return cusps.reduce((ahead, cusp, rank) => ahead + ((rank % 2 === 0) ? -2 : 2) * Math.max(0, place - cusp), place);
	}

	// L'allure de la marche arrière du camion sur la place, en part de sa vitesse de croisière : il y recule au pas,
	// puis repart en avant à sa croisière. Il y recule à 4,4 m/s : au quart de la croisière qui tient son repos au
	// rideau du dépôt (`ROUTES.truck`), il reculerait à 6,8 m/s, et la boite qu'il pousse derrière lui atteindrait celui
	// qui se tient à l'est de la place (PER-04)
	static REVERSING = .16;

	// L'allure de sa marche arrière jusqu'au rideau du dépôt, droite, en part de sa vitesse de croisière : plus vite que
	// celle de la place, qui tourne, pour qu'il reparte de la place quand le tracteur a quitté le quai (`ROUTES.truck`).
	// Plus vite encore, elle raccourcirait le freinage de tout son passage (`TownMotion.drive()`), et il arriverait
	// lancé sur la place, sa boite poussée jusqu'à ceux qui cueillent au nord-ouest, sans plan (PER-04)
	static DOCKING = .4;

	// Le pas d'angle des boucles d'un tour (`getTour()`), en radians, et son pas droit de part et d'autre de l'arrêt de
	// départ, en mètres : déclarés avant `ROUTES`, qui les lit à sa déclaration
	static TURN_STEP = .12;
	static EDGE = .1;

	// Le tour du tracteur sur le plateau, avec un plan : du coin de la file est de la descente de la route du champ, par la
	// rue du sud, à 1,3 m au nord de son axe, jusqu'à la place, où il fait demi-tour assez au nord pour que la remorque passe
	// le cochon, et retour au même coin : déclaré avant `ROUTES`, qui le lit à sa déclaration. Le côté ouest de son
	// demi-tour, à x = -7, arrête la remorque à 6,6 m de la palette sur le hayon, la distance que le magasinier la porte
	// (décidé le 2026-10-31). Si près du cochon, la remorque coupe le virage du coin sud-ouest : le demi-tour passe à
	// z = 17,5, où elle reste à 87 cm du cochon grandi, quand elle y entrerait de 42 cm à z = 16
	static HAUL = [[-73.82, 34.7], [17, 34.7], [17, 17.5], [-7, 17.5], [-7, 34.7], [-73.82, 34.7]];

	// Chaque véhicule : ses modèles, le sien puis ce qu'il tire, les points `[x, z]` de son trajet depuis sa place
	// de repos, le rayon de ses virages, la largeur de sa terre (`TownRoads.getEarth()`), où il s'arrête à l'autre
	// bout, la part du mois que prend son passage, celle qu'il passe arrêté avant chacune de ses traites, à sa place
	// de repos puis à l'autre bout, prise dans ce passage, et l'allure de chacune (`paces`), en part de sa
	// croisière, quand elles n'y roulent pas toutes. Un véhicule `field` ne roule qu'avec un plan, et se tient sans
	// lui à `idle`, `[x, z, cap]`. Tout passage finit avant la fin du mois, où se montre un mois choisi
	// (`TownScene.stopAt()`) : un mois arrêté montre chaque véhicule à l'arrêt
	static ROUTES = {
		// Un tour fermé, celui de `allerRetour()` de la maquette (`monde.js`) : il attend au dépôt le cul contre son rideau,
		// cap au sud, dans l'axe de la porte, l'arrière à 30 cm de la barre basse du rideau, entre les montants du
		// chambranle, où le hayon s'abat dans la baie, et s'arrête sur la place, cap à l'ouest, le nez à 3,45 m de son bord,
		// et non à 2,25 m comme dans la maquette (POS-30) : plus à l'ouest, sa caisse passerait sur les planches du champ
		// dessiné. Il sort du dépôt tout droit, puis prend à gauche sa boucle du dépôt vers la place, à 3,5 m de rayon : à
		// celui de ses autres boucles, son nez entrerait dans le garage du tracteur de la ferme, sans plan. Derrière le
		// dépôt, le coin arrondi du plateau ne laisse pas la place de faire demi-tour. Il le fait sur la place : un douzième
		// de tour en marche arrière (`reverse`), au pas (`REVERSING`), un arrêt, puis en avant vers le nord, à sa croisière. Une
		// boucle entière de son rayon passerait plus près du champ dessiné que son arrêt, qui en tient sa chaussée à 2,60 m.
		// Il quitte la place vers l'ouest le long de z = 1,5, puis rejoint sa voie : en diagonale, son retour couperait les
		// pièces au nord-ouest de la place. Il rentre par la rue du nord, cap à l'ouest, sur z = -27, finit sa boucle du
		// dépôt cap au sud dans l'axe de la porte, s'y arrête et recule tout droit jusqu'au rideau (`DOCKING`), sans
		// demi-tour devant la porte ni glissement de côté. Ses voies se croisent en (-27,2 ; -8,5) et en (-19,7 ; 1,6), sans
		// contact, une seule traite roulant à la fois. Ses coins s'arrondissent au rayon de ses boucles, celui de la
		// maquette (`RAYON`) : plus serré, le coin du point de passage pincerait sa terre. L'aller y passe à 1,54 m de l'axe
		// et le retour à 1,31 m, à 2,75 m l'un de l'autre, pour 2,7 m dans la maquette (`VOIE`, 1,35 m de part et d'autre de
		// l'axe) : les arrondis de ses coins les écartent de l'axe autrement qu'un tracé droit, et ses points de passage sont
		// placés pour garder au moins l'écart de la maquette. Sa terre a 80 cm de plus que les autres rues : sa caisse de
		// 10,5 m, au virage du point de passage, en déborderait de 39 cm. Il sort tous les mois (FLX-76), et attend sur la
		// place que le tracteur vienne au quai puis en reparte, avant sa manœuvre.
		//
		// Son passage tient entre son départ, assez tard pour arriver sur la place à l'instant où il y arrivait de la rue du
		// nord, et la fin du mois moins le repos qu'il y prend, cul au rideau : il repart de la place 0,15 s au moins après
		// que le tracteur a quitté le quai, sauf le mois où celui-ci passe d'abord à la concession (`fetch`), et rentre au plus
		// à 29 m/s, l'allure la plus haute du bourg (décidé le 2026-11-01)
		truck: {
			models: ['camion'],
			...TownVehicles.getTour({
				door: [-60.42, -34.16],
				home: { stop: [-60.42, -26.25], center: [-56.92, -26.25], turn: -1 },
				dest: { stop: [-16.8, 19], center: [-16.8, 14], turn: 1, reverse: Math.PI / 6 },
				via: [[-31.6, -14.55]],
				back: [[-16.5, 1.5], [-24.84, 1.5], [-28.79, -15.52], [-31.5, -27]]
			}),
			radius: 5,
			width: 5.8,
			far: [-16.8, 19],
			window: [.057, .85],
			waits: [0, .2905, 0, 0],
			paces: [1, TownVehicles.REVERSING, 1, TownVehicles.DOCKING]
		},
		tractor: {
			models: ['tracteur', 'remorque'],
			// De son repos au nord de sa boucle, dans la raquette du hangar (`TownField.YARD`), cap à l'est comme dans la
			// maquette : sa remorque est du côté de la porte du hangar, et la palette qu'il rapporte n'a qu'à glisser vers
			// elle, derrière l'attelage, sans passer par-dessus (décidé le 2026-10-30). Il fait le tour de sa boucle par l'est
			// et le sud, sort tout droit par la file est de la descente de la route du champ, à 3,5 m de celle de la
			// camionnette, suit `HAUL`, remonte la même file jusqu'au bord ouest de sa boucle et rentre à son repos. Son repos
			// au nord, et non à l'ouest, met trois quarts de sa boucle à l'aller : ses deux traites, de longueurs moins égales,
			// se partagent moins de temps de démarrage et de freinage, et il tient son tour sous son plafond d'allure,
			// 25,8 m/s (décidé le 2026-10-28). Sa boucle est le carré de son rayon, que ses virages arrondissent en cercle
			points: [[-64.82, -6.5], [-55.82, -6.5], [-55.82, 11.5], [-73.82, 11.5], ...TownVehicles.HAUL, [-73.82, -6.5], [-64.82, -6.5]],
			radius: 9,
			width: TownRoads.WIDTH,
			far: [-7, 24.5],
			// Dès le début du mois, pour tenir son tour sous son plafond d'allure : il part avant le camion
			window: [0, .85],
			// Le temps que le magasinier pose la palette sur la remorque (`TownPeople.carry()`), et
			// guère plus : chaque seconde d'arrêt se reprend en allure sur son tour
			waits: [0, .09],
			field: true,
			// La terre de son tour sur le plateau (`TownRoads.PARTS.haul`), de la sortie de sa raquette, un rayon avant le
			// virage qui l'en tire vers la descente : ce virage déborde du gravier de la raquette. Puis la place et retour
			street: { points: [[-64.82, 11.5], [-73.82, 11.5], ...TownVehicles.HAUL], radius: 9, width: TownRoads.WIDTH },
			// Le mois d'un équipement, il va le chercher à la concession avant le quai, deux arrêts qu'aucun report ne peut
			// séparer, une structure qui règle des achats chaque mois n'ayant pas de mois libre (FLX-31). Il prend
			// la rue du nord, s'arrête la remorque face à la concession, contourne par l'est la pile
			// des investissements, que les deux piles voisines ne laissent pas traverser, en biais à 5,49 m au moins de son
			// centre, le rayon de la plus large (3,99 m) plus la moitié de la largeur du tracteur, quelle que soit la pile
			// du mois, et arrive au quai par le nord du virage de son tour, qu'il reprend là. Il quitte le quai après que le
			// camion, à heure fixe, a commencé sa marche arrière, dont le bout passe à 1,44 m de la remorque au plus près, de
			// bord à bord. Son arrêt est celui du saut de la caisse, le temps qu'il y prend se reprenant en allure sur tout le
			// tour. `stop` y désigne le coin arrondi le plus proche, un arrêt ne tombant jamais au milieu d'une droite
			// (`TownMotion.getDistance()`) : ce coin est celui du biais, et le déplacer déplace l'arrêt devant la concession
			fetch: {
				points: [[-64.82, -6.5], [-51, -6.5], [-51, -25.8], [34.85, -25.8], [32.8, -10.75], [17, -10.75], [17, 17.5], [-7, 17.5], [-7, 34.7], [-73.82, 34.7]],
				radius: 9,
				stop: [27.2, -25.8],
				wait: .03
			},
			// Sans plan, le tracteur seul, sans remorque comme dans la maquette, fait le tour du champ dessiné : de son
			// repos devant la porte du garage, cap à l'est, il longe le nord des planches, s'arrête au champ et rentre par
			// l'ouest, au cap de son départ. Ses coins sont ceux de l'aire du garage de la maquette, et il sort les mois de
			// son travail au champ, de mars à novembre (`tracteurChamp`, annee.js de la maquette, sur une année civile),
			// mois du calendrier comme la cueillette (`TownField.getPicking()`), dans la part du mois où son départ de la
			// maquette, à 0,66, tient avant les 85 % du bourg
			drawn: {
				models: ['tracteur'],
				points: [[-54.5, .8], [-38, .8], [-38, 6.15], [-57.75, 6.15], [-57.75, .8], [-54.5, .8]],
				radius: 3.25,
				// Au sortir de son virage de l'est, cap à l'ouest, au nord des planches. Ce qui est droit devant lui dans ce virage
				// vise le poste du premier cueilleur : le virage tourne à x -38, à 58 cm de lui au plus près, quand il passerait
				// dessus à 92 cm à x -36 et plus à l'est
				far: [-40.75, 6.15],
				window: [.55, .84],
				waits: [0, .03],
				season: [3, 11],
				// Le mois d'un équipement, à la place de ce tour, il attelle la remorque et va à la concession : la rue du nord,
				// le même arrêt et le même biais qu'avec un plan, puis l'ouest au nord du cochon, jusqu'au dernier virage de son
				// tour (`rejoin`), qu'il reprend là. Il y pose la caisse (`site`), devant la porte du garage, entre ses deux voies,
				// là où ni la remorque arrêtée ni le tracteur à son repos ne la touchent. Il part après que le camion, à heure
				// fixe, est passé au coin de la place, et y repasse après que celui-ci en est reparti : `window` tient l'écart de
				// l'un à l'autre, sans plafond à relever, dans un mois que rien d'autre ne partage, ni hangar, ni camionnette
				fetch: {
					models: ['tracteur', 'remorque'],
					points: [[-54.5, .8], [-31, .8], [-29, -25.8], [34.85, -25.8], [32.8, -10.75], [-19, -10.75], [-33, 6.15], [-55.075, 6.15]],
					radius: 9,
					stop: [27.2, -25.8],
					rejoin: [-55.075, 6.15],
					wait: .06,
					window: [.2, .92],
					site: [-49.7, 2.6],
					// Le dernier virage, court et serré, tient cette part du mois au lieu de son prorata : à l'allure du passage, le
					// tracteur y tournerait à 7,02 rad/s, contre 4,34 dans ce même virage le mois de son tour. Il finit donc après
					// `window`, sans rien décaler avant lui
					turn: .049
				}
			}
		},
		// De sa place au rond des clients, où elle est garée nez à l'ouest et ses portes arrière vers l'étal, au hangar par la
		// rue du sud et la route du champ, puis retour par les mêmes routes jusqu'à la rue du sud. Sa file est à 1 m au sud de
		// l'axe de la rue, sa caisse à 20 cm de son bord, hors de portée des marcheurs qui longent la rue (PER-04). Sur la
		// descente de la route du champ, elle roule à 1 m de l'axe, pour que sa caisse reste sur les 8 m de terre, et suit ses
		// deux virages de 12 m (`TownRoads.PARTS.field.radius`) par des points pris sur leurs arcs : une file d'équerre
		// couperait les virages dans l'herbe. Au hangar, elle suit la route du champ vers l'ouest et s'y arrête. Le mois du
		// chargement, elle recule au nord jusqu'à la porte du hangar, cap au sud, dans la moitié est de la porte, la seule que
		// laissent les vantaux repliés (`TownField.LEAVES`), ses portes arrière dans la baie, où celui qui charge lui apporte
		// la récolte du tas rangé derrière la porte (`TownHarvest`). Elle en repart avant que la remorque y fasse glisser ce
		// qu'elle rapporte (`SITES`), en avant, s'écarte à l'ouest et attend portes fermées à la sortie de l'aire, d'où elle
		// rentre le mois suivant. Elle entre en marche arrière, et non par un demi-tour devant la porte, parce qu'un demi-tour
		// balaie tout autour du seuil (PER-04). Au retour, elle contourne l'étal par le nord jusqu'à son arrêt en
		// (30,6 ; 24,3), d'où elle recule à sa place, ses portes arrière face à l'étal. Ses rebroussements (`cusps`, rangs dans
		// `points`) sont le bout de sa course sur la route, la porte et cet arrêt. Ses virages sont ceux de l'aire de la
		// maquette, 3,5 m (CHE-22), où un rayon plus court la ferait tourner presque sur place. La terre de la route se dessine
		// au même rayon (`TownRoads.getEarth()`), si bien que le rond des clients, sur la rue du sud, s'élargit avec lui. Ses
		// courses (`getCycle()`) s'arrêtent à `stops` : le bout de sa course sur la route du champ, la porte, la sortie de
		// l'aire, la rue du sud et l'arrêt d'où elle recule à sa place
		van: {
			models: ['utilitaire'],
			points: [[36, 22], [32, 22], [32, TownRoads.SOUTH + 1], [-64.2, 37], [-70.7, 35.26], [-75.46, 30.5], [-77.2, 24], [-77.4, 16], [-78.85, 10.6], [-85, 4.4], [-87, 4.4], [-79.31, 4.4], [-79.31, -7.16], [-79.31, -3.6], [-85, -.6], [-85, 4.4], [-78.85, 10.6], [-77.4, 16], [-77.2, 24], [-75.46, 30.5], [-70.7, 35.26], [-64.2, 37], [39, TownRoads.SOUTH + 1], [39, 19], [33, 19], [30.6, 24.3], [32.04, 22], [36, 22]],
			radius: 3.5,
			width: TownRoads.WIDTH,
			cusps: [10, 12, 25],
			stops: [[-87, 4.4], [-79.31, -7.16], [-85, 3], [39, TownRoads.SOUTH + 1], [30.6, 24.3]],
			field: true,
			idle: [36, 22, 0]
		}
	};

	// Les courses de la camionnette, en parts du mois, entre deux arrêts de `stops` : le mois B, de sa place au bout de
	// sa course sur la route du champ, derrière le tracteur ; le mois C, en marche arrière jusqu'à la porte, où elle
	// charge (`TownPeople.getLoading()`), puis à la sortie de l'aire, assez tôt pour avoir quitté la porte quand la
	// remorque y fait glisser ce qu'elle rapporte, à 85 % du mois (`ROUTES.tractor`) ; le mois D, une fois le tracteur
	// sorti par la même route, la route jusqu'à la rue du sud, puis au pas autour de l'étal jusqu'à son arrêt, et en
	// marche arrière jusqu'à sa place, assez lentement pour que sa distance d'arrêt n'atteigne ni le vendeur ni un
	// acheteur (PER-04). Entre deux courses, elle s'arrête : chacune a son allure (`TownMotion.drive()`)
	static RUNS = [[[.37, .76]], [[.02, .27], [.78, .98]], [[.16, .52], [.53, .69], [.70, .86]]];

	/**
	 * Le tour fermé du camion, `{ points, cusps }`, comme `allerRetour()` dans la maquette (`monde.js`) jusqu'à la place :
	 * de l'arrêt de `home`, il quitte sa boucle vers le premier point de `via`, suit `via` et entre dans la boucle de `dest`
	 * jusqu'à son arrêt. Il y fait demi-tour en manœuvre : en marche arrière sur `dest.reverse` radians de la boucle de même
	 * rayon de l'autre côté de l'arrêt, puis en avant sur celle qui la prolonge, d'où il repart vers le premier point de
	 * `back`, suit `back` et rentre par sa boucle à l'arrêt de départ. Une boucle se donne par son arrêt, son centre et son
	 * sens, `turn` à -1 quand l'ilot est à gauche. Le premier point de `via` et le dernier de `back` sont de part et
	 * d'autre de l'axe, et chaque boucle rejoint ses points par sa tangente, calculée. `cusps` sont les rangs des deux
	 * rebroussements, l'arrêt de la place et la fin de la marche arrière (`TownMotion.getPath()`).
	 *
	 * Avec `door`, `[x, z]`, il se gare là, sur la tangente de `home` à son arrêt, du côté d'où la boucle y arrive : il en
	 * sort tout droit jusqu'à l'arrêt de `home`, qu'il passe sans s'y arrêter, et y revient en marche arrière depuis cet
	 * arrêt, troisième rebroussement de `cusps`.
	 */
	static getTour({ door = null, home, dest, via, back }) {

		const loop = ({ stop: [x, z], center: [centerX, centerZ], turn }) => ({ center: [centerX, centerZ], radius: Math.hypot(x - centerX, z - centerZ), turn, angle: Math.atan2(z - centerZ, x - centerX) });
		const at = ({ center: [centerX, centerZ], radius }, angle) => [centerX + radius * Math.cos(angle), centerZ + radius * Math.sin(angle)];

		// L'angle du point de la boucle d'où elle part vers `point`, ou, `leaving` à faux, où elle arrive depuis lui : des
		// deux tangentes, celle que la boucle parcourt dans son sens
		const tangent = (circle, [pointX, pointZ], leaving) => {

			const [centerX, centerZ] = circle.center;
			const base = Math.atan2(pointZ - centerZ, pointX - centerX);
			const opening = Math.acos(circle.radius / Math.hypot(pointX - centerX, pointZ - centerZ));

			return [base + opening, base - opening].find(angle => {
				const [x, z] = at(circle, angle);
				return ((pointX - x) * -Math.sin(angle) + (pointZ - z) * Math.cos(angle)) * circle.turn * (leaving ? 1 : -1) > 0;
			});

		};

		const arc = (circle, from, to) => {

			const sweep = (((to - from) * circle.turn) % (2 * Math.PI) + 2 * Math.PI) % (2 * Math.PI);
			const count = Math.max(1, Math.ceil(sweep / TownVehicles.TURN_STEP));

			return Array.from({ length: count + 1 }, (_, index) => at(circle, from + circle.turn * sweep * index / count));

		};

		// La boucle tangente à `circle` en son point d'angle `angle`, de l'autre côté de lui : le véhicule y passe sans
		// tourner son cap, en changeant de sens de virage. Parcourue dans le même sens de rotation, elle le fait reculer
		// quand `circle` le faisait avancer, et l'inverse
		const across = (circle, angle) => {

			const [x, z] = at(circle, angle);
			const center = [2 * x - circle.center[0], 2 * z - circle.center[1]];

			return { center, radius: circle.radius, turn: circle.turn, angle: Math.atan2(z - center[1], x - center[0]) };

		};

		// Le point à `EDGE` mètres avant celui de la boucle d'angle `angle`, sur sa tangente : à un rebroussement, le trajet
		// y arrive et en repart par ce même point, au cap exact de l'arrêt, quand la dernière corde de l'arc l'en écarterait
		// d'un demi-pas d'angle
		const edge = (circle, angle) => {
			const [x, z] = at(circle, angle);
			return [x + Math.sin(angle) * circle.turn * TownVehicles.EDGE, z - Math.cos(angle) * circle.turn * TownVehicles.EDGE];
		};

		const [start, end] = [loop(home), loop(dest)];

		const out = [...arc(start, start.angle, tangent(start, via[0], true)), ...via, ...arc(end, tangent(end, via.at(-1), false), end.angle).slice(0, -1), edge(end, end.angle), at(end, end.angle)];

		const reversing = across(end, end.angle);
		const turned = reversing.angle + reversing.turn * dest.reverse;
		const reverse = [at(end, end.angle), edge(end, end.angle), ...arc(reversing, reversing.angle, turned).slice(1, -1), edge(reversing, turned), at(reversing, turned)];

		const forward = across(reversing, turned);
		const onward = [at(forward, forward.angle), edge(reversing, turned), ...arc(forward, forward.angle, tangent(forward, back[0], true)).slice(1)];

		const inward = [...back, ...arc(start, tangent(start, back.at(-1), false), start.angle)];

		// Le trajet n'arrondit pas ses deux bouts : un pas de `EDGE` mètres sur la tangente, de part et d'autre de l'arrêt de
		// départ, l'y fait arriver et en repartir au même cap, quand les cordes de la boucle l'en écarteraient chacune d'un
		// demi-pas d'angle
		const [stopX, stopZ] = at(start, start.angle);
		const [alongX, alongZ] = [-Math.sin(start.angle) * start.turn * TownVehicles.EDGE, Math.cos(start.angle) * start.turn * TownVehicles.EDGE];
		const route = [[stopX, stopZ], [stopX + alongX, stopZ + alongZ], ...[...out, ...reverse.slice(1), ...onward.slice(1), ...inward].slice(1, -1), [stopX - alongX, stopZ - alongZ], [stopX, stopZ]];

		const points = (door === null) ? route : [door, ...route, door];
		const cusps = [out.length, out.length + reverse.length - 1];

		// Au centimètre : l'arrêt de chaque boucle tombe alors sur son point exact
		return {
			points: points.map(point => point.map(value => Math.round(value * 100) / 100)),
			cusps: (door === null) ? cusps : [...cusps.map(cusp => cusp + 1), route.length]
		};

	}

	/**
	 * Le trajet et les traites de chaque véhicule dans l'exercice, rangées à son allure par `TownMotion.drive()`. `isMoving`
	 * à faux ne planifie aucun passage. `assets` sont les immobilisations de la charge, vides pour qui n'a pas le droit de
	 * les lire, `hasPlan` dit que le bourg montre le plan de la structure, `harvest` est sa récolte (`TownHarvest`), et
	 * `drawnField` dit qu'il montre le champ dessiné, sans plan dans la charge, dont les mois de l'exercice, `calendar`,
	 * en `AAAA-MM`, disent la saison du tracteur de la ferme.
	 *
	 * Chaque véhicule porte ses `models`. Le tracteur porte aussi son garage, `garage`, null avec un plan, où il se range
	 * dans la raquette du hangar, et les caisses d'équipement rangées au hangar, `stored`, `{ at, from }`, chacune à sa
	 * place (`STORE`) à partir de l'instant `from` où celle de la remorque y arrive. Sans plan, c'est le tracteur de la
	 * ferme (`ROUTES.tractor.drawn`), sans remorque le mois sans équipement (`getFarm()`) ; un plan sans parcelle tracée
	 * n'a pas de tracteur, faute de champ où il irait (CHA-40).
	 *
	 * La camionnette a des `visits` : les mois d'une vente où elle est à sa place, `{ start, from, until }`, le début du
	 * mois et la part du mois où elle y est, ceux où l'on vient à elle (`TownPeople.GESTURES`, `serves`).
	 */
	static plan(purchases, sales, months, monthLength, isMoving, assets, hasPlan, harvest, drawnField, calendar) {

		const equipments = TownVehicles.getEquipments(assets, months);

		// Le camion sort tous les mois (FLX-76), le tracteur le mois d'un achat assez gros ou d'un équipement
		const leaves = {
			truck: () => true,
			tractor: month => purchases.getPaid(month) >= TownVehicles.PAID || equipments[month] !== undefined
		};

		const vehicles = {};

		for(const [key, { models, points, cusps, radius, far, field = false, idle, window, waits, paces }] of Object.entries(TownVehicles.ROUTES)) {

			// La camionnette dit l'étalage : sans lui, elle n'a ni place ni rue (`TownRoads.getParts()`)
			if(key === TownVehicles.VAN && sales.hasPiles() === false) {
				continue;
			}

			if(key === TownVehicles.TRACTOR && hasPlan === false) {

				if(drawnField) {
					vehicles[key] = TownVehicles.getFarm(calendar, monthLength, isMoving, equipments);
				}

				continue;

			}

			// Sans plan, la camionnette se tient à sa place, sur un trajet d'un mètre dont elle ne bouge pas
			if(field && hasPlan === false) {

				const [x, z, yaw] = idle;

				vehicles[key] = { models, path: TownMotion.getPath([[x, z], [x + Math.cos(yaw), z - Math.sin(yaw)]], 0), trips: [], visits: [], open: 0, cargo: [], openings: [], crates: [], departures: [], shuts: [] };

			} else if(key === TownVehicles.VAN) {

				const path = TownMotion.getPath(points, radius, cusps);
				const { trips, openings, crates, departures } = isMoving ? TownVehicles.getCycle(path, TownVehicles.ROUTES.van.stops, months, monthLength, harvest) : { trips: [], openings: [], crates: [], departures: [] };

				vehicles[key] = { models, path, trips, visits: [], open: TownVehicles.OPEN * monthLength, cargo: [], openings, crates, departures, shuts: [] };

			} else {

				// Il s'arrête aussi à chaque rebroussement d'après son arrêt, où il change de sens
				const route = TownMotion.getPath(points, radius, cusps);
				const stop = route.getDistance(far);
				const stops = [0, stop, ...route.cusps.filter(distance => distance > stop), route.length];

				const leaving = isMoving ? Array.from({ length: months }, (_, month) => month).filter(leaves[key]) : [];
				const fetches = (key === TownVehicles.TRACTOR && TownVehicles.IS_ROUND) ? leaving.filter(month => equipments[month] !== undefined) : [];

				const span = window.map(share => share * monthLength);
				const seconds = waits.map(share => share * monthLength);

				const { path, fetchStops } = (key === TownVehicles.TRACTOR) ? TownVehicles.getFetch(route, stop, TownVehicles.ROUTES.tractor.fetch) : { path: route, fetchStops: [] };

				const trips = TownMotion.drive([
					...TownMotion.plan(leaving.filter(month => fetches.includes(month) === false).map(month => month * monthLength), span, stops, TownVehicles.IS_ROUND, seconds, paces),
					...fetches.flatMap(month => TownMotion.plan([month * monthLength], span, fetchStops, TownVehicles.IS_ROUND, TownVehicles.getFetchWaits(purchases.getPaid(month), seconds.at(-1), monthLength)))
				].sort((first, second) => first.start - second.start));

				const open = TownVehicles.OPEN * monthLength;

				vehicles[key] = { models, path, trips, visits: [], open, cargo: [], openings: [], crates: [], departures: [], shuts: [] };

				if(key === TownVehicles.TRACTOR) {

					const cargo = TownVehicles.getCargo(trips, vehicles.truck, purchases, equipments, monthLength);
					const stored = cargo.filter(({ equipment }) => equipment).map(({ inside, park }) => ({ at: inside, from: park + TownVehicles.GLIDE }));

					// Celui qui porte la palette du hayon à la remorque, que `TownPeople.plan()` y met : `placePallet()` la pose
					// dans ses mains, là où il se tient à chaque image
					Object.assign(vehicles[key], { cargo, garage: null, stored, bearer: null, stocker: null });

				}

			}

		}

		// La camionnette est à sa place tout le mois A, jusqu'à son départ en B, et depuis son retour en D ; sans plan, tous
		// les mois
		if(vehicles[TownVehicles.VAN] !== undefined && isMoving) {

			const { departures } = vehicles[TownVehicles.VAN];

			vehicles[TownVehicles.VAN].visits = Array.from({ length: months }, (_, month) => month)
				.filter(month => sales.isSold(month) && departures.includes(month - 1) === false)
				.map(month => ({
					start: month * monthLength,
					from: departures.includes(month - 2) ? TownVehicles.RUNS.at(-1).at(-1)[1] : 0,
					until: departures.includes(month) ? TownVehicles.RUNS[0][0][0] : 1
				}));

		}

		return vehicles;

	}

	/**
	 * Le trajet du tracteur le mois où il va à la concession, à la suite de son tour, `route`, dont il garde le départ et
	 * dont `stop` est l'arrêt au quai, ou sans plan son dernier virage : `path`, qui rend le tour jusqu'à sa longueur, puis
	 * `ROUTES.tractor.fetch`, ou `ROUTES.tractor.drawn.fetch`, jusqu'à cet arrêt et la fin du tour. Le départ et les 7,76 m
	 * d'attelage derrière l'arrêt sont communs aux deux, si bien que la remorque passe de l'un à l'autre sans bouger, et le
	 * mois sans équipement reste celui du tour seul. `fetchStops` sont les bornes de ses traites : le départ, la concession,
	 * cet arrêt et le retour au repos.
	 */
	static getFetch(route, stop, { points, radius, stop: dealer }) {

		const fetch = TownMotion.getPath(points, radius);
		const quay = fetch.getDistance(route.at(stop));

		const at = distance => {

			if(distance <= route.length) {
				return route.at(distance);
			}

			return (distance <= route.length + quay) ? fetch.at(distance - route.length) : route.at(distance - route.length - quay + stop);

		};

		return {
			path: { ...route, at },
			fetchStops: [route.length, route.length + fetch.getDistance(dealer), route.length + quay, route.length + quay + route.length - stop]
		};

	}

	/**
	 * Les secondes d'arrêt du tracteur avant chaque traite le mois où il va à la concession : rien au départ, celles de la
	 * concession, et celles du quai, `quay`, s'il y a une palette à prendre, ces achats `paid` en faisant une (`getPieces()`).
	 * Sans palette, il les passe à la concession : il roule ainsi à la même allure, donc aux mêmes instants, ce qui le garde
	 * loin du camion, à heure fixe, sur la rue du nord et au quai, palette ou non.
	 */
	static getFetchWaits(paid, quay, monthLength) {

		const wait = TownVehicles.ROUTES.tractor.fetch.wait * monthLength;

		return (TownVehicles.getPieces(paid) > 0) ? [0, wait, quay] : [0, wait + quay, 0];

	}

	/**
	 * Le tracteur de la ferme, sans plan : son tour (`ROUTES.tractor.drawn`), aller et retour dans le mois de chaque mois de
	 * l'exercice, `calendar` en `AAAA-MM`, que `season` compte au calendrier, rien sous `isMoving` à faux, et son garage.
	 * Le mois d'un équipement de `equipments`, quelle que soit la saison, le tour laisse la place à la concession
	 * (`drawn.fetch`) : la remorque ne se montre que le temps de ce trajet, `towing`, `[début, fin]`, et les autres mois restent
	 * ceux d'un tracteur seul, comme dans la maquette (`annee.js:561`). `cargo` dit ces livraisons, à la façon de
	 * `getCargo()` : pas de palette ni de hangar, la caisse saute à terre à `park`, à `site`, et s'efface à `gone`, une
	 * fois le tracteur reparti (`annee.js:563-566`). `gone` se compte sur `window` et non sur le tracteur, que `turn` fait
	 * rentrer après : la caisse rétrécit donc déjà quand il finit son dernier virage, à l'écart de lui.
	 * Seule la dernière traite est reprise après `drive()` : elle garde sa forme d'allure, et rien ne se lit après elle.
	 */
	static getFarm(calendar, monthLength, isMoving, equipments) {

		const { models, points, radius, far, window, waits, season: [first, last], fetch: { models: towed, rejoin, wait, window: span, site, turn } } = TownVehicles.ROUTES.tractor.drawn;

		const route = TownMotion.getPath(points, radius);
		const stop = route.getDistance(far);
		const stops = [0, stop, route.length];

		const { path, fetchStops } = TownVehicles.getFetch(route, route.getDistance(rejoin), TownVehicles.ROUTES.tractor.drawn.fetch);

		const fetches = (isMoving && TownVehicles.IS_ROUND) ? calendar.map((month, index) => index).filter(index => equipments[index] !== undefined) : [];

		const starts = isMoving ?
			calendar.map((month, index) => [Number(month.slice(5)), index]).filter(([number, index]) => number >= first && number <= last && fetches.includes(index) === false).map(([, index]) => index * monthLength) :
			[];

		const trips = TownMotion.drive([
			...TownMotion.plan(starts, window.map(share => share * monthLength), stops, TownVehicles.IS_ROUND, waits.map(share => share * monthLength)),
			...TownMotion.plan(fetches.map(month => month * monthLength), span.map(share => share * monthLength), fetchStops, TownVehicles.IS_ROUND, [0, wait * monthLength, TownVehicles.GLIDE])
		].sort((one, other) => one.start - other.start)).map(trip => (trip.to === fetchStops.at(-1)) ? { ...trip, duration: turn * monthLength, run: { ...trip.run, duration: turn * monthLength } } : trip);

		const cargo = fetches.map(month => {

			const [leaving, passing, returning] = trips.filter(trip => Math.floor(trip.start / monthLength) === month);

			return { appear: passing.start - TownVehicles.GLIDE, fetch: passing.start, park: passing.start + passing.duration, unload: passing.start + passing.duration, pieces: 0, shape: null, equipment: true, inside: null, site, gone: (month + span[1]) * monthLength + TownVehicles.FADE, towing: [leaving.start + TownVehicles.TOW_AFTER, returning.start + TownVehicles.TOW_FADE] };

		});

		return {
			models: (cargo.length > 0) ? towed : models,
			path,
			trips,
			visits: [],
			open: TownVehicles.OPEN * monthLength,
			cargo,
			openings: [],
			crates: [],
			departures: [],
			shuts: [],
			garage: TownVehicles.GARAGE.drawn,
			stored: [],
			towing: cargo.map(({ towing }) => towing)
		};

	}

	/**
	 * Le cycle de la camionnette sur `path`, sa route, qui s'arrête à `stops` (`ROUTES.van`) : un mois A garée, puis B,
	 * l'aller au hangar, C, le chargement à la porte, et D, le retour, que suit toujours un A. Un mois devient un B quand
	 * celui d'avant est un A, que le mois qui suit son D tient dans l'exercice et que le chargement de son C trouve au
	 * moins une caisse (`TownHarvest.getTake()`) : sinon il reste un A, et le suivant est candidat à son tour. Arrivée à
	 * la fin du D, la camionnette se décharge au mois qui suit, en moins d'un mois même pleine
	 * (`TownPeople.getUnloading()`) : sans ce mois, l'exercice se clôt au milieu du déchargement, et les caisses restent
	 * au tas, sans départ ni chargement. Le premier candidat est le mois 0 d'un exercice de douze mois, qui loge ainsi
	 * trois cycles et le déchargement du dernier, le mois 1 sinon. Rend ses traites, ses `openings`, `[début, fin]` des
	 * portes arrière ouvertes à la porte du hangar, de son arrêt jusqu'à leur fermeture, le compte de caisses de chaque
	 * chargement, `crates`, et les mois B, `departures`.
	 */
	static getCycle(path, stops, months, monthLength, harvest) {

		const at = [0];

		for(const stop of stops) {
			at.push(path.getDistance(stop, at.at(-1)));
		}

		at.push(path.length);

		// Les arrêts de chaque mois : B jusqu'au bout de sa course, C de là jusqu'à la sortie de l'aire, D jusqu'à sa place
		const legs = [at.slice(0, 2), at.slice(1, 4), at.slice(3)];
		const cycle = { trips: [], openings: [], crates: [], departures: [] };

		const takes = [];
		let taken = 0;
		let month = (months === 12) ? 0 : 1;

		while(month + 3 < months) {

			const crates = harvest.getTake(month + 1, taken, takes);

			if(crates === 0) {
				month++;
				continue;
			}

			TownVehicles.RUNS.forEach((runs, leg) => runs.forEach(([from, to], index) => cycle.trips.push({ start: (month + leg + from) * monthLength, duration: (to - from) * monthLength, from: legs[leg][index], to: legs[leg][index + 1], wait: 0, pace: 1 })));

			const docked = (month + 1 + TownVehicles.RUNS[1][0][1]) * monthLength;
			const { end, taken: picked } = TownPeople.getLoading(docked, crates, TownVehicles.OPEN * monthLength);

			cycle.openings.push([docked, end]);
			cycle.crates.push(crates);
			cycle.departures.push(month);

			taken += crates;
			takes.push(...picked);

			// Le C, le D, puis le A qui le suit
			month += 4;

		}

		cycle.trips = TownMotion.drive(cycle.trips);

		return cycle;

	}

	/**
	 * L'équipement livré chaque mois, par le rang du mois : une livraison par fiche d'équipement, au mois de la fiche, ou
	 * au premier mois qui suit sans autre livraison. Les fiches se placent les plus chères d'abord, qui prennent donc leur
	 * mois les premières, et l'exercice en reçoit `DELIVERIES` au plus : une fiche dont la livraison ne tient plus dans les
	 * `months` de l'exercice n'a pas lieu, et laisse sa place à la suivante.
	 */
	static getEquipments(assets, months) {

		const equipments = [];
		const ranked = assets.filter(({ equipment }) => equipment).sort((first, second) => second.value - first.value);
		let delivered = 0;

		for(const asset of ranked) {

			let month = asset.month;

			while(equipments[month] !== undefined) {
				month++;
			}

			if(month < months) {
				equipments[month] = asset;
				delivered++;
			}

			if(delivered === TownVehicles.DELIVERIES) {
				break;
			}

		}

		return equipments;

	}

	/**
	 * Les pièces de la palette du mois : rien sous `PAID` euros d'achats réglés, sinon une par tranche de `PALLET`, à
	 * l'arrondi le plus proche, entre une et le plafond.
	 */
	static getPieces(paid) {

		const [share, most] = TownVehicles.PALLET;

		return (paid < TownVehicles.PAID) ? 0 : Math.min(most, Math.max(1, Math.round(paid / share)));

	}

	/**
	 * La forme de la palette de rang `rank` dans l'exercice, par son indice dans `SHAPES` : celle de la maquette, qui fait
	 * se suivre des formes éloignées.
	 */
	static getShape(rank) {
		return (rank * 5 + 2) % TownVehicles.SHAPES.length;
	}

	/**
	 * Dit qu'une traite d'un véhicule le ramène à sa place de repos : elle part de l'autre bout, la seule traite qui part
	 * de 0 étant celle qui en sort (`isDeparture()`), et n'est pas la marche arrière du demi-tour (`isReversing()`).
	 */
	static isReturn(trip) {
		return trip.from > 0 && TownVehicles.isReversing(trip) === false;
	}

	/**
	 * Dit qu'une traite d'un véhicule le fait sortir de sa place de repos : la seule qui part de 0.
	 */
	static isDeparture(trip) {
		return trip.from === 0;
	}

	/**
	 * Dit qu'une traite est une marche arrière du camion, à son allure : celle du demi-tour sur la place (`REVERSING`)
	 * ou celle qui le gare au rideau du dépôt (`DOCKING`), ni un départ ni un retour. La boucle qui le
	 * remet en avant sur la place appartient à son retour.
	 */
	static isReversing(trip) {
		return trip.pace === TownVehicles.REVERSING || trip.pace === TownVehicles.DOCKING;
	}

	/**
	 * Où le camion `truck` s'arrête sur la place, `[x, z, cap]`, au point lointain de son tour (`ROUTES.truck.far`) : là
	 * où le magasinier prend la palette, et ce que contournent les pièces (`TownCoins.getStops()`).
	 */
	static getStop(truck) {
		return truck.path.at(truck.path.getDistance(TownVehicles.ROUTES.truck.far));
	}

	/**
	 * Où se tient le magasinier qui prend la palette sur le hayon, `[x, z, cap]` : derrière le camion arrêté sur la place,
	 * dans son axe, à `PALLET_DROP` mètres du modèle derrière son ancre `chargement`, dont `anchor` donne l'abscisse.
	 */
	static getDrop(truck, anchor) {

		const [x, z, yaw] = TownVehicles.getStop(truck);
		const along = (anchor + TownVehicles.PALLET_DROP) * TownVehicles.SCALES[truck.models[0]];

		return [x + Math.cos(yaw) * along, z - Math.sin(yaw) * along, yaw];

	}

	/**
	 * Où est la palette au milieu du hayon abattu du camion `truck` arrêté à l'instant `time`, `[x, z]`, dans son axe
	 * (`PALLET_GATE`) : là où le gardien la pose au dépôt (`TownPeople.stock()`).
	 */
	static getGate(truck, time) {

		const [[x, z, yaw]] = TownVehicles.placeAt(truck, time);
		const along = (TownVehicles.UNLOAD_PALLET[0] + TownVehicles.PALLET_GATE[1]) * TownVehicles.SCALES[truck.models[0]];

		return [x + Math.cos(yaw) * along, z - Math.sin(yaw) * along];

	}

	/**
	 * Où est la palette posée sur la remorque du tracteur `tractor` à l'instant `time`, `[x, z, cap]`, l'avant contre
	 * l'avant du plancher (`BED`), là où `mount()` la pose.
	 */
	static getSlot(tractor, time) {

		const [, [x, z, yaw]] = TownVehicles.placeAt(tractor, time);
		const bed = TownVehicles.SCALES[tractor.models[1]];
		const along = TownVehicles.BED[1] * bed - TownVehicles.PALLET_HALF * TownVehicles.PALLET_SCALE;

		return [x + Math.cos(yaw) * along, z - Math.sin(yaw) * along, yaw];

	}

	/**
	 * Ce que le tracteur rapporte à chacune de ses sorties, en secondes. La palette du mois, de `pieces` pièces de la forme
	 * `shape`, part du dépôt dans le camion à `leave`, avance sur le hayon abattu à `slide` et en atteint le bout à
	 * `ready`. Le tracteur l'attend au quai de `load` à `loaded`, le magasinier l'y prend et la porte jusqu'à sa remorque
	 * (`TownPeople.carry()`), comme dans la maquette (POC annee.js:343-400). L'équipement du mois, quand `equipment` le
	 * dit, sort en caisse de la concession à `appear`, saute sur la remorque arrêtée sur la rue à `fetch`, où elle
	 * repart, et, à `park`, saute à la porte du hangar puis y entre jusqu'à sa place, `inside`, `[x, z]` (`stow()`), où il
	 * reste (`STORE`) ; `inside` est null sans équipement. La palette saute de la même façon et y entre, à sa taille
	 * (`placePallet()`), à `unload` : `park`, ou, derrière l'équipement, une fois celui-ci passé, puisque les deux vont à
	 * la même porte, par le même chemin. `site` et `gone` sont ceux de la caisse posée à terre, sans plan (`getFarm()`) :
	 * ici, elle ne quitte plus le hangar une fois entrée.
	 *
	 * Le tracteur de la ferme va lui-même à la concession (`ROUTES.tractor.fetch`), sans le second attelage de FLX-31.
	 */
	static getCargo(trips, truck, purchases, equipments, monthLength) {

		const open = TownVehicles.OPEN * monthLength;
		const month = time => Math.floor(time / monthLength);

		let rank = 0;
		let stored = 0;

		return [...new Set(trips.filter(trip => trip.wait > 0).map(trip => month(trip.start)))]
			.map(current => {

				const passage = trips.filter(trip => month(trip.start) === current);
				const { start, wait, duration } = passage.at(-1);
				const leaving = truck.trips.find(trip => TownVehicles.isDeparture(trip) && month(trip.start) === month(start));
				const arrival = leaving.start + leaving.duration;
				const pieces = TownVehicles.getPieces(purchases.getPaid(month(start)));
				const equipment = (equipments[month(start)] !== undefined);
				const fetch = equipment ? passage.find(trip => trip.wait > 0).start : null;

				return {
					leave: leaving.start,
					appear: equipment ? fetch - TownVehicles.GLIDE : passage[0].start,
					fetch,
					slide: arrival + open,
					ready: arrival + 2 * open,
					load: start - wait,
					loaded: start,
					park: start + duration,
					unload: start + duration + ((pieces > 0 && equipment) ? TownVehicles.GLIDE : 0),
					pieces,
					shape: (pieces === 0) ? null : TownVehicles.getShape(rank++),
					equipment,
					inside: equipment ? TownVehicles.STORE[stored++] : null,
					site: null,
					gone: start + duration + TownVehicles.GLIDE
				};

			});

	}

	/**
	 * Où en est la palette d'une sortie du tracteur à un instant, que le magasinier prend à `lift` et pose à `put`
	 * (`TownPeople.carry()`) : null quand elle n'est pas là, dans le camion ou rangée, `['gate', k]` sur le hayon, avancée
	 * de la part `k` de son chemin, `['wait']` au bout du hayon, `['lift', k]` en montant dans ses mains, `['held']` dans
	 * ses mains, `['set', k]` en descendant sur la remorque, `['trailer']` sur elle, `['store', k]` en entrant au hangar.
	 * `open` est le temps d'ouvrir le hayon, celui que prend l'avancée.
	 */
	static getLoad({ pieces, slide, ready, unload }, { lift, put }, time, open) {

		const ease = (from, length) => TownMotion.ease(Math.min(1, (time - from) / length), TownMotion.RAMP);

		if(pieces === 0 || time < slide || time >= unload + TownVehicles.GLIDE) {
			return null;
		} else if(time < ready) {
			return ['gate', ease(slide, open)];
		} else if(time < lift) {
			return ['wait'];
		} else if(time < lift + TownPeople.PALLET_LIFT) {
			return ['lift', ease(lift, TownPeople.PALLET_LIFT)];
		} else if(time < put) {
			return ['held'];
		} else if(time < put + TownPeople.PALLET_SET) {
			return ['set', ease(put, TownPeople.PALLET_SET)];
		} else if(time < unload) {
			return ['trailer'];
		}

		return ['store', ease(unload, TownVehicles.GLIDE)];

	}

	/**
	 * Où en est au dépôt une palette que le gardien prend sur la pile à `take` et pose sur le hayon à `drop`
	 * (`TownPeople.stock()`) : null quand elle n'est pas là, dans la pile ou dans la caisse, `['pick', k]` en montant de
	 * la pile dans ses mains, `['borne']` dans ses mains, `['drop', k]` en descendant sur le hayon, `['stow', k]` en
	 * glissant du milieu du hayon dans la caisse, en `open` secondes, le temps d'ouvrir le hayon, avant qu'il se relève.
	 */
	static getStock({ take, drop }, time, open) {

		const ease = (from, length) => TownMotion.ease(Math.min(1, (time - from) / length), TownMotion.RAMP);

		if(time < take || time >= drop + TownPeople.PALLET_SET + open) {
			return null;
		} else if(time < take + TownPeople.PALLET_LIFT) {
			return ['pick', ease(take, TownPeople.PALLET_LIFT)];
		} else if(time < drop) {
			return ['borne'];
		} else if(time < drop + TownPeople.PALLET_SET) {
			return ['drop', ease(drop, TownPeople.PALLET_SET)];
		}

		return ['stow', ease(drop + TownPeople.PALLET_SET, open)];

	}

	/**
	 * L'ouverture des pièces mobiles d'un véhicule à un instant, de 0 (fermées) à 1 : elles s'ouvrent au début de chaque
	 * attente et de chaque `openings`, et se ferment à sa fin, en `open` secondes chaque fois. Une attente se ferme plus
	 * tôt quand l'un des instants de `shuts` y tombe : le hayon du camion se relève dès que la palette en est prise
	 * (`TownPeople.carry()`). Ailleurs, elles sont fermées.
	 */
	static getOpening({ trips, openings, unloads = [], open, shuts }, time) {

		const close = (from, to) => Math.min(to, ...shuts.filter(shut => shut >= from && shut < to).map(shut => shut + open));
		const spans = [...trips.filter(({ wait }) => wait > 0).map(({ start, wait }) => [start - wait, close(start - wait, start)]), ...openings, ...unloads];

		for(const [from, to] of spans) {

			if(time >= from && time <= to) {
				return TownMotion.ease(Math.min(1, (time - from) / open, (to - time) / open), TownMotion.RAMP);
			}

		}

		return 0;

	}

	/**
	 * L'ouverture des vantaux du hangar à un instant, de 0 (fermés) à 1, d'après les véhicules `vehicles` de `plan()` : la
	 * plus grande de celles que demande chaque passage. Elle s'ouvre en `open` secondes pour l'être quand il arrive à la
	 * porte et se ferme une fois qu'il est passé : chaque entrée d'un chargement du tracteur, palette ou équipement, du
	 * premier départ de la remorque, à `park`, à la dernière entrée (`unload`, `GLIDE`), et chaque chargement de la camionnette, portes arrière
	 * ouvertes dans la baie, de son arrêt à leur fermeture (`openings`) : fermés, les vantaux les traverseraient.
	 */
	static getHangarOpening(vehicles, time) {

		const van = vehicles[TownVehicles.VAN];
		const tractor = vehicles[TownVehicles.TRACTOR];

		let opening = 0;

		const pass = (from, to, open) => {
			if(time >= from - open && time <= to + open) {
				opening = Math.max(opening, TownMotion.ease(Math.min(1, (time - from + open) / open, (to + open - time) / open), TownMotion.RAMP));
			}
		};

		if(van !== undefined) {
			for(const [docked, end] of van.openings) {
				pass(docked, end, van.open);
			}
		}

		if(tractor !== undefined) {

			const { cargo, open } = tractor;

			for(const { pieces, equipment, park, unload } of cargo) {
				if(pieces > 0 || equipment) {
					pass(park, unload + TownVehicles.GLIDE, open);
				}
			}

		}

		return opening;

	}

	/**
	 * Le rideau du dépôt à un instant, de 0 (baissé) à 1 (levé) : levé tant que le camion `truck` est chez lui, il se
	 * baisse après chacune de ses sorties (`isDeparture()`) et se relève pour être en haut quand le camion finit son tour,
	 * au bout de son trajet. Sans sortie, il reste levé.
	 */
	static getShutter({ path, trips }, monthLength, time) {

		const [lagShare, rollShare] = TownVehicles.SHUTTER;
		const lag = lagShare * monthLength;
		const roll = rollShare * monthLength;

		// Lu à chaque image : les traites se parcourent sans construire de tableau
		for(const departure of trips) {

			if(TownVehicles.isDeparture(departure) === false) {
				continue;
			}

			const back = trips.find(trip => trip.start > departure.start && trip.to === path.length);
			const from = departure.start + lag;
			const to = back.start + back.duration;

			if(time >= from && time <= to) {
				return 1 - TownMotion.ease(Math.min(1, (time - from) / roll, (to - time) / roll), TownMotion.RAMP);
			}

		}

		return 1;

	}

	/**
	 * Si un véhicule tire ce qu'il a monté à l'instant `time` : toujours, sauf le tracteur de la ferme, qui ne le tire que
	 * sur ses trajets `towing` (`getFarm()`).
	 */
	static isTowing({ towing = null }, time) {
		return (towing === null || towing.some(([from, to]) => time >= from && time <= to));
	}

	/**
	 * La taille de la remorque, de 0 à 1, à cet instant d'un trajet `towing` : elle ne saute pas, elle grandit et rétrécit.
	 */
	static getTowed({ towing = null }, time) {

		if(towing === null) {
			return 1;
		}

		const current = towing.find(([from, to]) => time >= from && time <= to);

		return (current === undefined) ? 0 : TownMotion.ease(Math.min(1, (time - current[0]) / TownVehicles.TOW_FADE, (current[1] - time) / TownVehicles.TOW_FADE), TownMotion.RAMP);

	}

	/**
	 * Où se tient un véhicule à un instant, `[x, z, cap]`, puis ce qu'il tire. La remorque est au point du même trajet
	 * situé une longueur d'attelage derrière, ce qui la fait suivre dans un virage, et son timon vise l'arrière du tracteur.
	 */
	static placeAt({ path, trips, rest = null }, time) {

		const [back, drawbar] = TownVehicles.HITCH.map((length, index) => length * TownVehicles.SCALES[TownVehicles.ROUTES.tractor.models[index]]);

		const distance = (rest === null) ? TownMotion.driveAt(trips, time) : rest;
		const [x, z, yaw] = path.at(distance);
		const [towedX, towedZ] = path.at(distance - back - drawbar);

		return [
			[x, z, yaw],
			[towedX, towedZ, Math.atan2(towedZ - (z + Math.sin(yaw) * back), x - Math.cos(yaw) * back - towedX)]
		];

	}

	constructor(THREE, material, vehicles) {

		this.played = TownPlayed.ALIGNED;

		this.THREE = THREE;
		this.material = material;
		this.vehicles = vehicles;

		this.root = new THREE.Group();

		// Les groupes de chaque véhicule, le sien puis ce qu'il tire, une fois ses modèles montés
		this.groups = {};

		// Par véhicule, les boites de ses modèles, que lit `getBody()`
		this.boxes = {};

		// Chaque modèle de véhicule, que `getSolids()` place à chaque image, repris quand un montage en apporte les boites,
		// puis les mêmes sans la remorque, pour l'image où le tracteur de la ferme ne la tire pas
		this.solids = null;
		this.untowed = null;

		// Par véhicule, ses pièces mobiles : le groupe posé sur le pivot de chacune et son nom dans la cuisson
		this.pieces = {};

		// Par véhicule et par modèle, ses roues : le groupe posé sur le pivot de chacune de leurs pièces, pneu et jante, son
		// nom dans la cuisson et ce pivot. Puis ce que `ground()` lit à chaque image, posé à la première roue montée pour
		// qu'aucune image n'en alloue : le plateau sous le véhicule, ce qui le ramène dans le repère de sa caisse, et la
		// pose d'une roue. Un bourg dont aucun modèle n'a de roue nommée n'en a pas l'usage
		this.wheels = {};
		this.grounding = null;

		// La palette et ses pièces, montées avec le camion qui l'apporte et le tracteur qui la rapporte : l'ancre du camion
		// d'où elle sort, un maillage par part de chaque forme, et la forme et le nombre de pièces qu'elle porte
		this.pallet = null;
		this.anchor = null;

		// La palette que le gardien charge au dépôt (`placeStock()`), la seconde quand la précédente rentre encore au hangar
		this.stock = null;

		// Les places de la palette que `placePallet()` lit à chaque image, posées au montage pour qu'aucune image n'en
		// alloue : en travers de la caisse du camion, devant la porte du hangar (`SITES`), puis ce qu'elle
		// recalcule, deux points, les mains du magasinier et leur cap
		this.landing = null;

		// Vrai une fois monté le tracteur qui rapporte un chargement, que `carry()` pose à chaque image
		this.hauling = false;

		// La caisse d'équipement que rapporte le tracteur une fois montée, les caisses rangées au hangar, `{ group, from }`
		// (`STORE`), puis le garage du tracteur de la ferme, sans plan
		this.equipment = null;
		this.stored = [];
		this.garage = null;

		// Ce que la photo retire de chaque image le temps qu'elle dure (`erase()`)
		this.erased = [];

	}

	/**
	 * Monte les modèles de chaque véhicule depuis `pair`, la paire commune, par `sceneBuildModel`. Un véhicule dont un
	 * modèle manque à la paire ne se pose pas, attelage compris : un tracteur sans sa remorque ne dirait plus ce qu'il porte.
	 * Une pièce nommée que la cuisson pose sur un pivot tourne autour de lui, le reste du modèle est d'un bloc. `build`
	 * monte un modèle cuit du bourg, d'où viennent quatre des six formes de la palette. Le garage du tracteur de la ferme et
	 * la caisse d'équipement viennent aussi de la paire commune, avec le tracteur.
	 */
	mount(sceneBuildModel, pair, build) {

		for(const [key, { models }] of Object.entries(this.vehicles)) {

			if(models.some(slug => Object.hasOwn(pair.index.models, slug) === false)) {
				continue;
			}

			this.pieces[key] = [];
			this.wheels[key] = models.map(() => []);
			this.boxes[key] = models.map(slug => pair.index.models[slug].box);
			this.solids = null;

			this.groups[key] = models.map((slug, index) => {

				const group = new this.THREE.Group();
				group.userData.scale = TownVehicles.SCALES[slug];
				group.scale.setScalar(group.userData.scale);

				const { parts, pivots = {} } = sceneBuildModel(this.THREE, pair, slug);

				for(const part of parts) {

					const mesh = this.mesh(part);

					if(Object.hasOwn(TownVehicles.PIECES, part.name) && Object.hasOwn(pivots, part.name)) {
						this.pieces[key].push([this.pin(group, mesh, pivots[part.name]), part.name]);
					} else if(TownVehicles.WHEELS.includes(part.name) && Object.hasOwn(pivots, part.name)) {
						this.wheels[key][index].push([this.pin(group, mesh, pivots[part.name]), part.name, new this.THREE.Vector3(...pivots[part.name])]);
						this.grounding ??= { road: new this.THREE.Object3D(), under: new this.THREE.Matrix4(), spin: new this.THREE.Matrix4(), steer: new this.THREE.Matrix4() };
					} else {
						group.add(mesh);
					}

				}

				this.root.add(group);

				return group;

			});

		}

		// Sans tracteur, ni garage, ni équipement, ni chargement
		if(this.groups[TownVehicles.TRACTOR] === undefined) {
			return;
		}

		const { garage, cargo } = this.vehicles[TownVehicles.TRACTOR];

		if(garage !== null && Object.hasOwn(pair.index.models, TownVehicles.GARAGE.model)) {
			this.garage = this.place(sceneBuildModel(this.THREE, pair, TownVehicles.GARAGE.model).parts, garage, TownVehicles.GARAGE.scale, 0);
			this.root.add(this.garage);
		}

		if(cargo.length === 0) {
			return;
		}

		const unload = pair.index.models[this.vehicles[TownVehicles.UNLOAD].models[0]];

		const { THREE } = this;
		const [rear, front, floor, half] = TownVehicles.BED;
		const bed = TownVehicles.SCALES[TownVehicles.ROUTES.tractor.models[1]];

		this.hauling = true;

		this.position = new THREE.Vector3();
		this.target = new THREE.Vector3();
		this.rotation = new THREE.Quaternion();
		this.still = new THREE.Quaternion();
		this.size = new THREE.Vector3();
		this.matrix = new THREE.Matrix4();

		// La palette sort par l'ancre `chargement` du camion : sans elle, ou sans le modèle de la palette, le camion roule à
		// vide. Sans magasinier pour la porter, elle ne sort pas : rien ne la mènerait du hayon à la remorque
		if(this.groups[TownVehicles.UNLOAD] !== undefined && Object.hasOwn(unload.anchors ?? {}, 'chargement') && Object.hasOwn(pair.index.models, 'palette') && cargo.some(({ pieces }) => pieces > 0) && this.vehicles[TownVehicles.TRACTOR].bearer !== null) {
			this.anchor = unload.anchors.chargement;

			const [, , stopYaw] = TownVehicles.getStop(this.vehicles[TownVehicles.UNLOAD]);
			const [doorX, doorZ] = TownVehicles.SITES.door;

			this.landing = {
				across: new THREE.Quaternion().setFromAxisAngle(new THREE.Vector3(0, 1, 0), stopYaw + Math.PI / 2),
				door: new THREE.Vector3(doorX, TownRoads.HEIGHT, doorZ),
				slot: new THREE.Vector3(),
				gate: new THREE.Vector3(),
				hands: new THREE.Vector3(),
				held: new THREE.Quaternion(),
				up: new THREE.Vector3(0, 1, 0)
			};
			this.pallet = this.buildPallet(sceneBuildModel, pair, build);
			this.pallet.visible = false;
			this.pallet.userData.slot = [front - TownVehicles.PALLET_HALF * TownVehicles.PALLET_SCALE / bed, floor, 0];
			this.root.add(this.pallet);

			const { stocker } = this.vehicles[TownVehicles.TRACTOR];

			if(stocker !== null) {

				const [[, , restYaw]] = TownVehicles.placeAt(this.vehicles[TownVehicles.UNLOAD], stocker.stocks[0].take);

				this.landing.rest = new THREE.Quaternion().setFromAxisAngle(this.landing.up, restYaw + Math.PI / 2);
				this.landing.pile = new THREE.Vector3();
				this.landing.flat = new THREE.Quaternion();
				this.stock = this.buildPallet(sceneBuildModel, pair, build);
				this.stock.visible = false;
				this.root.add(this.stock);

			}

		}

		if(cargo.some(({ equipment }) => equipment) === false || Object.hasOwn(pair.index.models, TownVehicles.PACKING) === false) {
			return;
		}

		// La caisse tient le carré de l'arrière du plancher, à la taille qui l'y fait entrer
		const [[west, , north], [east, , south]] = pair.index.models[TownVehicles.PACKING].box;
		const fit = 2 * half / Math.max(east - west, south - north);

		this.equipment = new THREE.Group();
		this.equipment.visible = false;
		this.equipment.userData = { slot: [rear + half - (west + east) / 2 * fit, floor, -(north + south) / 2 * fit], fit };
		this.buildEquipment(sceneBuildModel, pair).forEach(part => this.equipment.add(this.mesh(part)));
		this.root.add(this.equipment);

		// Chaque caisse rangée au hangar, à la taille qu'avait la sienne sur la remorque et sous le cap où elle y entre
		for(const { at, from } of this.vehicles[TownVehicles.TRACTOR].stored) {

			const group = this.place(this.buildEquipment(sceneBuildModel, pair), [...at, 0], fit * bed, TownRoads.HEIGHT);
			group.visible = false;
			this.root.add(group);

			this.stored.push({ group, from });

		}

	}

	/**
	 * Un groupe des parts `parts` d'un modèle de la paire commune, posé en `[x, z, cap]` à la hauteur `height`, à la taille
	 * `scale`.
	 */
	place(parts, [x, z, yaw], scale, height) {

		const group = new this.THREE.Group();
		group.position.set(x, height, z);
		group.rotation.y = yaw;
		group.scale.setScalar(scale);

		for(const part of parts) {
			group.add(this.mesh(part));
		}

		return group;

	}

	/**
	 * Ce que le clic de la scène lit : le tracteur, une fois monté, dont la scène pose le geste.
	 */
	getTargets() {
		return (this.groups[TownVehicles.TRACTOR] === undefined) ? [] : [this.groups[TownVehicles.TRACTOR][0]];
	}

	/**
	 * Ce que tire le tracteur, une fois monté : sa remorque, et rien pour le tracteur de la ferme d'un exercice sans
	 * équipement, qui n'en a pas (`ROUTES.tractor.drawn`).
	 */
	getTrailer() {
		return (this.groups[TownVehicles.TRACTOR] === undefined) ? [] : this.groups[TownVehicles.TRACTOR].slice(1);
	}

	/**
	 * Ce qu'une pièce qui roule ne traverse pas à l'instant `time`, quel que soit l'ordre où s'écrivent les images : pour
	 * chaque modèle de véhicule monté, `{ x, z, cos, sin, west, east, north, south, top }`, sa place et son cap, sa boite
	 * dans son repère et le haut de son chargement, en mètres du plateau.
	 */
	getSolids(time) {

		if(this.solids === null) {

			const margin = TownVehicles.SOLID_MARGIN;

			this.solids = Object.entries(this.boxes).flatMap(([key, boxes]) => boxes.map(([[west, , north], [east, height, south]], index) => {

				const size = TownVehicles.SCALES[TownVehicles.ROUTES[key].models[index]];
				const top = (key === TownVehicles.TRACTOR && index === 1) ? size * TownVehicles.BED[2] + TownVehicles.LOAD_TOP : size * height;

				return { key, index, x: 0, z: 0, yaw: 0, cos: 1, sin: 0, west: size * west - margin, east: size * east + margin, north: size * north - margin, south: size * south + margin, top };

			}));

			this.untowed = this.solids.filter(({ key, index }) => key !== TownVehicles.TRACTOR || index === 0);

		}

		for(const solid of this.solids) {
			[solid.x, solid.z, solid.yaw] = TownVehicles.placeAt(this.vehicles[solid.key], this.played.at(solid.key, time))[solid.index];
			solid.cos = Math.cos(solid.yaw);
			solid.sin = Math.sin(solid.yaw);
		}

		// Une remorque qui n'est pas là n'arrête aucune pièce
		return (this.vehicles[TownVehicles.TRACTOR] === undefined || TownVehicles.isTowing(this.vehicles[TownVehicles.TRACTOR], this.played.at(TownVehicles.TRACTOR, time))) ? this.solids : this.untowed;

	}

	/**
	 * Le haut du pot du tracteur à la dernière image, en mètres du plateau, écrit dans `target` : null quand il ne fume pas
	 * (`hasExhaust()`).
	 */
	getExhaust(target) {

		if(this.hasExhaust() === false) {
			return null;
		}

		const [tractor] = this.groups[TownVehicles.TRACTOR];

		tractor.updateWorldMatrix(true, false);

		return tractor.localToWorld(target.set(...TownVehicles.EXHAUST));

	}

	/**
	 * La vitesse du tracteur à l'instant `time` de l'exercice, en mètres par seconde de l'exercice, et son cap, `[vitesse,
	 * cap]` : null quand il ne fume pas (`hasExhaust()`). La vitesse se lit sur la distance roulée un vingtième de seconde
	 * avant et après, comme la maquette (`annee.js`).
	 */
	getRolling(time) {

		if(this.hasExhaust() === false) {
			return null;
		}

		time = this.played.at(TownVehicles.TRACTOR, time);

		const tractor = this.vehicles[TownVehicles.TRACTOR];
		const { trips, rest = null } = tractor;
		const [[, , yaw]] = TownVehicles.placeAt(tractor, time);

		if(rest !== null) {
			return [0, yaw];
		}

		const step = TownVehicles.DELTA;

		return [Math.abs(TownMotion.driveAt(trips, time + step) - TownMotion.driveAt(trips, time - step)) / (2 * step), yaw];

	}

	mesh(part) {

		const mesh = new this.THREE.Mesh(part.geometry, this.material(part.color));
		mesh.castShadow = true;
		mesh.receiveShadow = true;

		return mesh;

	}

	/**
	 * Pose dans `group` le maillage d'une pièce nommée sur son pivot, `[x, y, z]` en mètres du modèle, et rend le groupe
	 * qui tourne autour de lui.
	 */
	pin(group, mesh, [x, y, z]) {

		const piece = new this.THREE.Group();

		piece.position.set(x, y, z);
		mesh.position.set(-x, -y, -z);
		piece.add(mesh);
		group.add(piece);

		return piece;

	}

	/**
	 * La palette de la paire commune, à la taille de la maquette, avec les pièces de ses six formes, un maillage instancié par
	 * part de chacune, toutes vides : `loadPallet()` les remplit. Une forme dont le modèle manque à la cuisson du bourg est
	 * une boite, comme au quai.
	 */
	buildPallet(sceneBuildModel, pair, build) {

		const { THREE } = this;
		const group = new THREE.Group();
		group.scale.setScalar(TownVehicles.PALLET_SCALE);

		for(const part of sceneBuildModel(THREE, pair, 'palette').parts) {
			group.add(this.mesh(part));
		}

		this.top = pair.index.models.palette.box[1][1];

		group.userData.loaded = null;
		group.userData.loads = TownVehicles.SHAPES.map(({ model, simple, footprint }) => {

			const parts = (model === null) ? this.getSimple(simple) : (build(model)?.parts ?? TownQuay.getSpare(THREE));
			const bounds = new THREE.Box3();

			for(const part of parts) {
				part.geometry.computeBoundingBox();
				bounds.union(part.geometry.boundingBox);
			}

			const size = bounds.getSize(new THREE.Vector3());

			const meshes = parts.map(part => {

				const mesh = new THREE.InstancedMesh(part.geometry, this.material(part.color), TownVehicles.PALLET[1]);
				mesh.castShadow = true;
				mesh.frustumCulled = false;
				mesh.count = 0;
				group.add(mesh);

				return mesh;

			});

			return { meshes, scale: footprint * TownVehicles.SHAPE_FIT / Math.max(size.x, size.z), height: size.y, base: bounds.min.y };

		});

		return group;

	}

	/**
	 * Les parts de la caisse d'équipement montée par `sceneBuildModel` depuis `pair`, sans sa récolte et sous son
	 * couvercle (`CONTENTS`, `LID`).
	 */
	buildEquipment(sceneBuildModel, pair) {

		const { THREE } = this;
		const { parts } = sceneBuildModel(THREE, pair, TownVehicles.PACKING);

		const [light, dark] = TownVehicles.WOOD;
		const { width, depth, height, joints } = TownVehicles.LID;
		const plank = (x, size, y, color) => ({ geometry: new THREE.PlaneGeometry(size, depth).rotateX(-Math.PI / 2).translate(x, y, 0), color });

		return [
			...parts.filter(({ name }) => name !== TownVehicles.CONTENTS),
			plank(0, width, height, light),
			...joints.map(([x, size]) => plank(x, size, height + .003, dark))
		];

	}

	/**
	 * Les parts d'un volume simple de la palette, au format de celles d'un modèle monté, comme dans la maquette : la
	 * caisse de bois et ses trois lattes sous son couvercle, ou le fût et ses trois cercles.
	 */
	getSimple(simple) {

		const { THREE } = this;
		const box = (x, y, width, height, depth, color) => ({ geometry: new THREE.BoxGeometry(width, height, depth).translate(x, y + height / 2, 0), color });
		const drum = (y, radius, height, color) => ({ geometry: new THREE.CylinderGeometry(radius, radius, height, 8).translate(0, y + height / 2, 0), color });

		if(simple === 'crate') {
			const [light, dark] = TownVehicles.WOOD;
			return [box(0, 0, 1, .9, 1, light), ...[-.36, 0, .36].map(x => box(x, 0, .14, .92, 1.04, dark)), box(0, .9, 1.06, .07, 1.06, dark)];
		}

		const [blue, tin] = TownVehicles.DRUM;

		return [drum(0, .25, .8, blue), drum(.26, .262, .06, tin), drum(.56, .262, .06, tin), drum(.8, .2, .04, tin)];

	}

	/**
	 * Pose sur la palette `pallet` (`buildPallet()`) `pieces` pièces de la forme `shape`, une seule pour une forme d'une
	 * pièce, et vide les autres formes. Ne refait rien pour la même charge.
	 */
	loadPallet(pallet, pieces, shape) {

		const key = shape +':'+ pieces;

		if(pallet.userData.loaded === key) {
			return;
		}

		pallet.userData.loaded = key;

		const { THREE } = this;
		const matrix = new THREE.Matrix4();
		const position = new THREE.Vector3();
		const rotation = new THREE.Quaternion();
		const size = new THREE.Vector3();
		const up = new THREE.Vector3(0, 1, 0);
		const fit = TownVehicles.SHAPE_FIT;

		pallet.userData.loads.forEach(({ meshes, scale, height, base }, index) => {

			const { single = false, place } = TownVehicles.SHAPES[index];
			const count = (index !== shape) ? 0 : (single ? 1 : pieces);

			for(let piece = 0; piece < count; piece++) {

				const [x, floor, z, yaw, factor] = place(piece, pieces);
				const grown = scale * factor;

				matrix.compose(position.set(x * fit, this.top + (floor * height - base) * grown, z * fit), rotation.setFromAxisAngle(up, yaw), size.setScalar(grown));
				meshes.forEach(mesh => mesh.setMatrixAt(piece, matrix));

			}

			for(const mesh of meshes) {
				mesh.count = count;
				mesh.instanceMatrix.needsUpdate = true;
			}

		});

	}

	update(year) {

		for(const [key, groups] of Object.entries(this.groups)) {

			const time = this.played.at(key, year);
			const vehicle = this.vehicles[key];
			const places = TownVehicles.placeAt(vehicle, time);
			const bodies = TownVehicles.getBody(vehicle, time, this.boxes[key]);

			groups.forEach((group, index) => {

				const [x, z, yaw] = places[index];
				const [pitch, roll, lift] = bodies[index];

				group.position.set(x, TownRoads.HEIGHT + lift, z);
				group.rotation.set(roll, yaw, pitch, 'YZX');

			});

			if(groups.length > 1) {
				this.hitch(groups, places, this.boxes[key]);
				groups[1].visible = TownVehicles.isTowing(vehicle, time);
				groups[1].scale.setScalar(groups[1].userData.scale * TownVehicles.getTowed(vehicle, time));
			}

			const [distance, steer] = TownVehicles.getWheels(vehicle, time);

			groups.forEach((group, index) => this.ground(group, places[index][2], this.wheels[key][index], distance, steer));

			const opening = TownVehicles.getOpening(vehicle, time);

			for(const [piece, name] of this.pieces[key]) {
				const [axis, angle] = TownVehicles.PIECES[name];
				piece.rotation[axis] = angle * opening;
			}

		}

		const time = this.played.at(TownVehicles.TRACTOR, year);

		// Une caisse rangée prend la suite de celle de la remorque à l'instant où celle-ci arrive à sa place, d'où elle ne
		// bouge plus
		for(const { group, from } of this.stored) {
			group.visible = (time >= from);
		}

		if(this.hauling) {
			this.carry(time);
		}

		// Après le chargement, dont `carry()` décide à chaque image s'il se montre
		this.erased.forEach(object => object.visible = false);

	}

	/**
	 * Retire de chaque image `objects`, des véhicules et ce qu'ils portent, à la place de ce qui l'était : ce qui revient
	 * retrouve sa place à l'instant de la scène, que rien n'a cessé de calculer.
	 */
	erase(objects) {

		this.erased.forEach(object => object.visible = true);
		this.erased = objects;
		this.erased.forEach(object => object.visible = false);

	}

	/**
	 * Le chargement qui se montre à la dernière image : la palette du magasinier, celle du gardien et la caisse d'équipement.
	 */
	getLoads() {
		return [this.pallet, this.stock, this.equipment].filter(load => load !== null && load.visible);
	}

	/**
	 * Le pot du tracteur fume s'il est monté et que la photo ne l'a pas retiré (`erase()`).
	 */
	hasExhaust() {
		return (this.groups[TownVehicles.TRACTOR] !== undefined && this.groups[TownVehicles.TRACTOR][0].visible);
	}

	/**
	 * Pose le chargement du tracteur à un instant : la palette (`placePallet()`), et la caisse d'équipement, sur la
	 * remorque, puis de la remorque au hangar (`SITES`), où elle entre et reste à sa place (`STORE`, `update()`), ou à
	 * terre sans plan, où elle s'efface.
	 */
	carry(time) {

		const { cargo } = this.vehicles[TownVehicles.TRACTOR];
		const [, trailer] = this.groups[TownVehicles.TRACTOR];

		trailer.updateMatrixWorld(true);

		if(this.pallet !== null) {
			this.placePallet(time, trailer);
		}

		if(this.stock !== null) {
			this.placeStock(time);
		}

		if(this.equipment === null) {
			return;
		}

		const current = cargo.find(({ appear, gone, equipment }) => equipment && time >= appear && time < gone);

		this.equipment.visible = (current !== undefined);

		if(this.equipment.visible) {
			this.stow(current, time, trailer, this.equipment.userData.slot, this.equipment.userData.fit);
			this.equipment.position.copy(this.position);
			this.equipment.quaternion.copy(this.rotation);
			this.equipment.scale.copy(this.size);
		}

	}

	/**
	 * La place de l'équipement, `local` dans le repère de la remorque, à la taille `fit` de son modèle, écrite dans
	 * `position`, `rotation` et `size` : de l'intérieur de la concession à sa porte (`DEALERSHIP`) puis sur le plancher,
	 * d'un saut qui le pose au cap de la remorque, sur le plancher, puis du plancher à la porte du hangar (`SITES`), d'un
	 * saut de `HOP` mètres (DET-19) qui lui fait prendre le cap de la porte, et dedans jusqu'à `inside` (`getCargo()`,
	 * `enter()`), comme la palette (`placePallet()`). Sans plan, ce saut prend toute la `GLIDE` et s'achève à terre à `site`,
	 * où il reste à sa taille jusqu'à la part `FADE` qui précède `gone` (`getFarm()`).
	 */
	stow({ fetch, park, inside, site, gone }, time, trailer, local, fit) {

		const [doorX, doorZ] = TownVehicles.SITES.door;
		const size = fit * TownVehicles.SCALES[TownVehicles.ROUTES.tractor.models[1]];
		const glide = k => TownMotion.ease(Math.min(1, Math.max(0, k / TownVehicles.GLIDE)), TownMotion.RAMP);

		this.target.set(...local).applyMatrix4(trailer.matrixWorld);

		if(time < fetch) {

			const { door, inside: within, sill } = TownVehicles.DEALERSHIP;

			// Sa moitié de chemin jusqu'à la porte, tout droit, puis son saut, comme à l'arrivée au hangar à l'envers
			const k = glide(time - fetch + TownVehicles.GLIDE);
			if(k < .5) {
				this.position.set(within[0] + (door[0] - within[0]) * 2 * k, TownRoads.HEIGHT + sill, within[1] + (door[1] - within[1]) * 2 * k);
			} else {

				// Le saut lu de son arrivée : il passe la ridelle à la verticale de sa place, comme celui qui en part
				const [along, height] = TownVehicles.getHop(2 - 2 * k);

				this.position.copy(this.target).lerp(this.target.set(door[0], TownRoads.HEIGHT + sill, door[1]), along);
				this.position.y += height;

			}

			this.rotation.copy(trailer.quaternion);
			this.size.setScalar(size);

			return;

		}

		if(time < park) {
			this.position.copy(this.target);
			this.rotation.copy(trailer.quaternion);
			this.size.setScalar(size);
			return;
		}

		// Il saute de la remorque à la porte sur la première moitié de son entrée, puis entre, comme la palette ; sans plan,
		// il saute à terre sur toute sa durée, et le tracteur ne repart qu'après
		const k = glide(time - park);
		const hop = (site === null) ? Math.min(1, 2 * k) : k;
		const [landX, landZ] = site ?? [doorX, doorZ];

		const [along, height] = TownVehicles.getHop(hop, (site === null) ? TownVehicles.HOP : TownVehicles.HOP_SIDE);

		if(site !== null || k < .5) {
			this.position.copy(this.target).lerp(this.target.set(landX, TownRoads.HEIGHT, landZ), along);
			this.position.y += height;
		} else {
			TownVehicles.enter(inside, 2 * k - 1, this.position);
		}

		this.rotation.slerpQuaternions(trailer.quaternion, this.still, along);
		this.size.setScalar((site === null) ? size : size * TownMotion.ease(Math.min(1, (gone - time) / TownVehicles.FADE), TownMotion.RAMP));

	}

	/**
	 * Où en est, à la part `share` de son saut, ce qui passe la ridelle d'un saut haut de `height` mètres : `[part du chemin
	 * et du pivot faite, hauteur]`.
	 */
	static getHop(share, height = TownVehicles.HOP) {
		return [Math.max(0, (share - TownVehicles.HOP_CLEAR) / (1 - TownVehicles.HOP_CLEAR)), 4 * height * share * (1 - share)];
	}

	/**
	 * Écrit dans `target` le point où en est, à la part `share` de son entrée, ce qui entre au hangar jusqu'à `to`,
	 * `[x, z]` : de la porte (`SITES`, `door`) tout droit à travers la baie jusqu'à `through`, le long de la façade
	 * jusqu'à `aside`, par `lane` quand `to` est plus à l'est, puis jusqu'à `to`, à la même allure sur tout le chemin, à
	 * la hauteur de la route. Aucun cap ne change en chemin : ce qui entre a pris celui de la porte en y arrivant.
	 */
	static enter(to, share, target) {

		if(TownVehicles.entries.has(to) === false) {

			const { door, through, aside, lane } = TownVehicles.SITES;
			const turns = (to[0] > aside[0]) ? [door, through, aside, [aside[0], lane[1]], lane, to] : [door, through, aside, to];

			// Un tronçon de longueur nulle ne se parcourt pas : la part qu'on y prendrait se diviserait par zéro
			const points = turns.filter(([x, z], index) => index === 0 || x !== turns[index - 1][0] || z !== turns[index - 1][1]);
			const lengths = points.slice(1).map(([x, z], index) => Math.hypot(x - points[index][0], z - points[index][1]));

			TownVehicles.entries.set(to, { points, lengths, total: lengths.reduce((sum, length) => sum + length, 0) });

		}

		const { points, lengths, total } = TownVehicles.entries.get(to);

		let along = share * total;

		for(let index = 0; index < lengths.length; index++) {

			if(along <= lengths[index] || index === lengths.length - 1) {
				const from = points[index];
				const next = points[index + 1];
				const part = Math.min(1, along / lengths[index]);
				target.set(from[0] + (next[0] - from[0]) * part, TownRoads.HEIGHT, from[1] + (next[1] - from[1]) * part);
				return;
			}

			along -= lengths[index];

		}

	}

	/**
	 * Pose les roues d'un modèle, `wheels`, au sol sous sa caisse : elles ne prennent ni son tangage, ni son roulis, ni sa
	 * hauteur, comme dans la maquette, où seule la caisse bouge sur ses ressorts. Le groupe du modèle reste la
	 * caisse, que lisent le clic, le pot, l'attelage et le chargement : chaque roue y défait donc ce qui l'incline, en
	 * passant par le plateau sous le véhicule, `yaw` étant son cap. Elle tourne de `distance` sur son rayon, et celles de
	 * l'avant braquent de `steer`.
	 */
	ground(group, yaw, wheels, distance, steer) {

		if(wheels.length === 0) {
			return;
		}

		const { road, under, spin, steer: turn } = this.grounding;

		road.position.set(group.position.x, TownRoads.HEIGHT, group.position.z);
		road.rotation.set(0, yaw, 0);
		road.scale.setScalar(group.scale.x);
		road.updateMatrix();
		group.updateMatrix();

		under.copy(group.matrix).invert().multiply(road.matrix);

		for(const [piece, name, pivot] of wheels) {

			// Le pivot est au moyeu, à la hauteur du rayon au-dessus du sol du modèle. Une roue qui avance vers +x tourne
			// dans le sens des aiguilles d'une montre vue de +z, d'où l'angle négatif
			spin.makeRotationZ(-distance / (pivot.y * group.userData.scale));
			turn.makeRotationY(name.startsWith('roueAV') ? steer : 0);

			piece.matrix.copy(under).multiply(turn.setPosition(pivot)).multiply(spin);
			piece.matrix.decompose(piece.position, piece.quaternion, piece.scale);

		}

	}

	/**
	 * Recale à plat ce que tire un véhicule : la caisse du tracteur avance ou recule son attelage, et l'inclinaison de la
	 * remorque son timon ; la remorque glisse de l'écart entre les deux, pour que le timon reste où il était à l'arrêt.
	 */
	hitch([tractor, trailer], places, [[[tractorRear]], [, [trailerFront]]]) {

		const flat = new this.THREE.Object3D();
		const point = (group, x, place) => {

			if(place !== undefined) {
				flat.position.set(place[0], TownRoads.HEIGHT, place[1]);
				flat.rotation.set(0, place[2], 0);
				flat.scale.setScalar(group.userData.scale);
				flat.updateMatrixWorld(true);
				group = flat;
			} else {
				group.updateMatrixWorld(true);
			}

			return new this.THREE.Vector3(x, TownVehicles.HITCH_HEIGHT, 0).applyMatrix4(group.matrixWorld);

		};

		const move = point(tractor, tractorRear).sub(point(tractor, tractorRear, places[0])).sub(point(trailer, trailerFront).sub(point(trailer, trailerFront, places[1])));

		trailer.position.x += move.x;
		trailer.position.z += move.z;

	}

	/**
	 * Pose la palette là où la met `getLoad()`, chargée de la livraison en cours : sur le hayon, elle suit le camion arrêté,
	 * posée en travers de sa caisse. Le magasinier la soulève dans ses mains, la porte, la pose sur l'avant de la remorque,
	 * puis elle saute de la remorque à la porte du hangar, dont elle prend le cap, et dedans (`enter()`), le long du chemin de
	 * la maquette (POC annee.js:373-396). Ses mains se lisent de là où il se tient à l'instant (`TownPeople.placeAt()`), pas
	 * de côté devant une pièce compris : la palette ne quitte pas ses mains.
	 */
	placePallet(time, trailer) {

		const open = this.vehicles[TownVehicles.UNLOAD].open;
		const { bearer } = this.vehicles[TownVehicles.TRACTOR];
		let current = null;
		let load = null;

		for(const haul of bearer.hauls) {

			load = TownVehicles.getLoad(haul.entry, haul, time, open);

			if(load !== null) {
				current = haul.entry;
				break;
			}

		}

		this.pallet.visible = (current !== null);

		if(current === null) {
			return;
		}

		this.loadPallet(this.pallet, current.pieces, current.shape);

		const [stage, k] = load;
		const [truck] = this.groups[TownVehicles.UNLOAD];
		const [x, y] = this.anchor;
		const [inside, outside] = TownVehicles.PALLET_GATE;
		const { across, door, slot, gate, hands, held } = this.landing;

		slot.fromArray(this.pallet.userData.slot).applyMatrix4(trailer.matrixWorld);

		// Sur la caisse qui rebondit encore à l'arrêt, la palette suit le seuil
		truck.updateMatrixWorld(true);

		this.pallet.scale.setScalar(TownVehicles.PALLET_SCALE);

		if(stage === 'lift' || stage === 'held' || stage === 'set') {
			this.holdPallet(bearer, time);
		}

		if(stage === 'gate') {
			this.pallet.position.copy(truck.localToWorld(gate.set(x + inside + (outside - inside) * k, y, 0)));
			this.pallet.quaternion.copy(across);
		} else if(stage === 'wait') {
			this.pallet.position.copy(truck.localToWorld(gate.set(x + outside, y, 0)));
			this.pallet.quaternion.copy(across);
		} else if(stage === 'lift') {
			this.pallet.position.copy(truck.localToWorld(gate.set(x + outside, y, 0))).lerp(hands, k);
			this.pallet.quaternion.slerpQuaternions(across, held, k);
		} else if(stage === 'held') {
			this.pallet.position.copy(hands);
			this.pallet.quaternion.copy(held);
		} else if(stage === 'set') {
			const [along, height] = TownVehicles.getHop(k, TownVehicles.HOP_SET);
			this.pallet.position.copy(hands).lerp(slot, along);
			this.pallet.position.y += height;
			this.pallet.quaternion.slerpQuaternions(held, trailer.quaternion, along);
		} else if(stage === 'trailer') {
			this.pallet.position.copy(slot);
			this.pallet.quaternion.copy(trailer.quaternion);
		} else if(k < .5) {
			const [along, height] = TownVehicles.getHop(2 * k);
			this.pallet.position.copy(slot).lerp(door, along);
			this.pallet.position.y += height;
			this.pallet.quaternion.slerpQuaternions(trailer.quaternion, this.still, along);
		} else {
			TownVehicles.enter(TownVehicles.SITES.inside, 2 * k - 1, this.pallet.position);
			this.pallet.quaternion.copy(this.still);
		}
	}

	/**
	 * Les mains de `person` à l'instant `time` et leur cap, là où se tient la palette qu'elle porte, dans `landing` : de là
	 * où elle se tient (`TownPeople.placeAt()`), pas de côté devant une pièce compris, pour que la palette ne quitte pas
	 * ses mains.
	 */
	holdPallet(person, time) {

		const [reach, height] = TownPeople.PALLET_HANDS;
		const { hands, held, up } = this.landing;
		const { x, z, heading } = TownPeople.placeAt(person, time);

		hands.set(x + Math.sin(heading) * reach, TownRoads.HEIGHT + height, z + Math.cos(heading) * reach);
		held.setFromAxisAngle(up, heading);

	}

	/**
	 * Pose la palette que le gardien charge au dépôt là où la met `getStock()`, chargée de la livraison qu'elle prépare :
	 * elle sort de la pile de la baie dans ses mains, puis descend en travers du hayon abattu du camion garé et glisse
	 * dans sa caisse avant qu'il se relève (`TownPeople.stock()`).
	 */
	placeStock(time) {

		const open = this.vehicles[TownVehicles.UNLOAD].open;
		const { stocker } = this.vehicles[TownVehicles.TRACTOR];
		let current = null;
		let load = null;

		for(const stock of stocker.stocks) {

			load = TownVehicles.getStock(stock, time, open);

			if(load !== null) {
				current = stock;
				break;
			}

		}

		this.stock.visible = (current !== null);

		if(current === null) {
			return;
		}

		this.loadPallet(this.stock, current.entry.pieces, current.entry.shape);

		const [stage, k] = load;
		const [truck] = this.groups[TownVehicles.UNLOAD];
		const [x, y] = this.anchor;
		const [inside, outside] = TownVehicles.PALLET_GATE;
		const { rest, pile, flat, gate, hands, held } = this.landing;
		const [pileX, pileHeight, pileZ] = current.pile;

		truck.updateMatrixWorld(true);

		if(stage !== 'stow') {
			this.holdPallet(stocker, time);
		}

		if(stage === 'pick') {
			this.stock.position.copy(pile.set(pileX, TownRoads.HEIGHT + pileHeight, pileZ)).lerp(hands, k);
			this.stock.quaternion.slerpQuaternions(flat, held, k);
		} else if(stage === 'borne') {
			this.stock.position.copy(hands);
			this.stock.quaternion.copy(held);
		} else if(stage === 'drop') {
			this.stock.position.copy(hands).lerp(truck.localToWorld(gate.set(x + outside, y, 0)), k);
			this.stock.quaternion.slerpQuaternions(held, rest, k);
		} else {
			this.stock.position.copy(truck.localToWorld(gate.set(x + outside + (inside - outside) * k, y, 0)));
			this.stock.quaternion.copy(rest);
		}

	}

}
