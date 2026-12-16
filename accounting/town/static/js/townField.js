/**
 * Le champ de la structure, posé à l'ouest du bourg sur sa prairie : le plan 3D de la saison du mois montré, dessiné
 * par `MapSceneField` tel que la page du plan le dessine, ses zones rangées en deux bandes de part et d'autre de la
 * route du champ (`getBands()`) et réduites à l'échelle de la maquette. Une saison sans parcelle tracée laisse sa place
 * vide. Une charge sans plan, parce que la structure n'en a pas ou que le lecteur n'a pas le droit de la production,
 * montre le champ dessiné de la paire du bourg (`model/champ.js`) sur le plateau, en `PLACE`, planté par le même chemin
 * qu'un vrai plan, d'un plan écrit ici (`getDrawnPlan()`).
 *
 * Le champ ne lit de la production que `MapSceneField`, et les jours de `MapScene.addDays()` : la terre, les abris et les
 * cultures viennent de `MapSceneField`, la route qui le traverse entre ses deux bandes et le relie au bourg, les deux
 * allées qui serpentent dans chaque bande et le hangar du bourg, en tête de la première étagère du nord avec sa desserte,
 * viennent d'ici. Le bourg ne pose aucun décor, ni celui que la structure a enregistré (`TownLib::getPlans()`), ni celui
 * que `MapSceneDecor` tire par défaut, comme la maquette, qui n'a que ses zones. La vue d'ensemble tient son enveloppe
 * (`getOutline()`), tirée des plans avant qu'il se monte, et qui le place au montage ; il n'a pas d'étiquette. Le champ
 * dessiné n'a ni chemin ni hangar, et tient dans le cadre du bourg. Seules les bâches des abris répondent au clic : elles
 * s'embuent toutes ensemble, sans ouvrir de fiche.
 *
 * Repère du bourg : x vers l'est, z vers le sud, en mètres. Repère d'un plan : x vers l'est, n vers le nord.
 */
class TownField {

	// Le bord est des zones du champ, et la route du champ entre ses deux bandes, qu'elle traverse avant de partir vers le
	// bourg. Ce bord se tient à l'ouest de la descente de la route (`getDescent()`), comme dans la maquette, où les zones
	// finissent en x = -80,4 et la descente passe en -75,2 (POC plan.js:618-664, 743) : le champ laisse au plateau une
	// bande de prairie, où passent la descente et son virage, et où le hangar en tête de l'étagère du nord avance
	static EAST = -81.4;
	static MIDDLE = 4;

	// Où la route du champ descend vers le plateau, en mètres à l'ouest de son bord, comme dans la maquette
	static DESCENT = 5.2;

	// La route du champ ondule autour de son axe jusqu'au coude de sa descente, comme dans la maquette (POC plan.js:735) : en
	// mètres, son amplitude, ramenée de 1,3 à 0,9 pour que sa terre reste hors des bandes du champ, à 6 m de l'axe (Q4 de
	// R10e), la longueur d'onde divisée par 2π et sa phase, la longueur sur laquelle elle s'efface avant le coude, qui garde
	// son rayon, et le pas auquel ce qui la suit en prend les points. Sa phase est celle de la maquette retournée : la cour
	// des brouettes (`YARD`) ne touche la route que de 3 cm, et l'onde de la maquette, de 0,81 m vers le sud au droit de son
	// centre, l'en détacherait, ses pousseurs passant hors de la terre entre elles deux
	static WAVE = { amplitude: .9, length: 19, phase: .8 + Math.PI, fade: 5, step: 3 };

	// La route du champ commence à cette distance à l'est du bord ouest des zones et des allées, comme dans la maquette, où
	// elle part de `x0 + 12` et le champ de `x0`, 9 m à l'ouest de ce bord (POC plan.js:739)
	static ROAD_START = 3;

	// Les deux allées de chaque bande, qui serpentent entre ses colonnes de zones (POC plan.js:640, 800-804) : la largeur de la
	// première depuis le bord est puis celle du fond, un sentier, le rayon de la placette où chacune rejoint la route, le pas
	// de ses points le long de son axe, ce qui sépare son bout du bout de la plus profonde zone qu'elle longe, sa longueur la
	// plus courte, qu'une zone peu profonde n'abrège pas plus (POC plan.js:651), et son serpentement, en mètres du bourg :
	// l'amplitude, la longueur d'onde divisée par 2π, ce que chaque mètre de son abscisse décale l'onde, pour que deux allées
	// ne serpentent pas ensemble, et la longueur sur laquelle il nait depuis la route. L'écart d'une allée à la plus proche
	// colonne, quand elle passe au bout d'une bande, est la moitié d'une allée entre deux colonnes (`BAND_ALLEY`)
	static ALLEYS = { widths: [2.9, 2.2], squares: [3.2, 2.6], step: 6, short: 3, least: 20, amplitude: 1.4, length: 9, pace: .7, fade: 10 };

	// L'échelle du champ, celle de la maquette, quelle que soit sa taille : un grand champ sort du cadre de départ par la gauche
	// et la vue d'ensemble le montre en entier (`TownScene.VIEWS`)
	static SCALE = .8;

	// Les deux bandes du champ (`getBands()`), en mètres du plan : l'écart de chacune à la ligne de la route du champ, puis
	// l'allée entre deux colonnes, 6 et 8 m du bourg comme sur la maquette
	static BAND_ROAD = 6 / TownField.SCALE;
	static BAND_ALLEY = 8 / TownField.SCALE;

	// Le champ de la maquette sur la 7, en mètres du bourg (`getShelves()`) : sa largeur d'est en ouest, puis ce que ses
	// étagères prennent au plus depuis le bord de chaque bande, au nord, où la première étagère n'a pas de borne, et au sud.
	// Ce sont les bords de ses zones posées par sa table (POC plan.js:618-664), relevés dans la page de la maquette : de
	// -250,1 à -80,4 en x, et de la route, à z = -2,5, jusqu'à -166,7 au nord et 82 au sud, moins `BAND_ROAD`
	static FIELD = { width: 170, north: 158, south: 78.5 };

	// Les triangles que le champ ne dépasse à aucun mois de l'exercice, relevés le 31/10 de 350 000 pour qu'une planche
	// occupée se lise pleine : le bourg en porte lui-même, et la scène entière la plus garnie reste sous le plafond de 1,2
	// million (`ScenePeak`). L'écart des pieds se règle pour y tenir, visé sous la marge : un compte refait au nouvel écart ne
	// retombe pas exactement sur son estimation
	static BUDGET = 550000;
	static MARGIN = .95;
	// Chaque compte plante tout l'exercice : le réglage s'arrête là, au plus large des écarts essayés
	static PASSES = 6;
	static WIDEN = 1.25;

	// Le jour de la semaine où le champ se plante, en jours après le lundi : le jeudi, comme la maquette. Le champ change une
	// fois par semaine, jamais à l'image
	static THURSDAY = 3;

	// La vitesse du vent sur les cultures, celle du plan 3D
	static WIND_PACE = .8;

	// La bâche et les arceaux d'un abri, et l'ombre de la terre qu'il couvre, aux couleurs du plan 3D
	static FILM = ['#ffffff', .32];

	// L'embuage : l'opacité que la bâche atteint, puis la durée du geste, le temps de s'embuer et celui de s'éclaircir, en
	// secondes
	static FOG = .88;
	static FOG_TIMES = [6, 1.2, 2.6];
	static ARCHES = '#9aa7b4';
	static SHADE = .95;

	// Le décalage des ondes de chaque chemin de terre du champ, pour que deux chemins ne respirent pas ensemble
	// (`TownRoads.getRibbon()`)
	static SEEDS = { road: 2.6, yard: 5 };

	// Les files des quatre brouettes sur la route du champ, en mètres de son axe, positives à droite en allant du plateau au
	// champ : la première du côté du hangar, chacune à 1,5 m de la suivante, de quoi croiser un pousseur sur la file voisine
	// sans le toucher
	static BARROW_LANES = [3.2, 1.7, .2, -1.3];

	// Le hangar du bourg, de la paire commune, que le champ pose avec un plan, le même pour tout plan et à chaque saison
	// (POS-19) : en tête de la première étagère du nord, au bord est du champ (`EAST`), au nord de la route du champ, pignon
	// et porte au sud, vers elle, grossi comme dans la maquette (CHA-02), où il se tient dans la première zone de la première
	// étagère du nord (POC plan.js:633-635, 722-730). `at` est son centre, `[x, z]` du bourg, `turn` son cap, que lisent
	// comme celui de toute pose `TownPeople.getPoint()` et ce qui se range autour de lui. Les colonnes de la première étagère
	// du nord se rangent à l'ouest de lui (`getShelves()`), à une allée de son flanc ouest : les poules qui picorent à son
	// pied (`TownAnimals.HENS`) et la cour des brouettes tiennent dans cette allée ; le pied de sa porte, à -11, laisse ses
	// placettes au nord de la route, qui passe à cette abscisse dans son coude
	static HANGAR = { model: 'hangar', at: [-84.32, -23.6], scale: 1.4, turn: 0 };

	// Ce que le bourg lit du modèle du hangar dans la paire commune, sous la forme de son index : sa boite et ses ancres, en
	// mètres du modèle. Le champ range ses colonnes autour de lui et la cour du hangar se pose au chargement de la scène,
	// quand la camionnette, celui qui charge et les pousseurs planifient leurs trajets autour d'elle, et la paire commune
	// n'arrive qu'après la première image. Field tient ces valeurs face à la cuisson
	static HANGARS = {
		hangar: { box: [[-5.4855, 0, -9.35], [5.4855, 6.88, 9.35]], anchors: { porte: [2.5, 0, 9] } }
	};

	// Les vantaux de sa porte coulissante, par leur nom dans la cuisson. Ils glissent tous deux vers l'ouest le long de la
	// façade, chacun de la largeur d'un vantail, le droit prenant la place du gauche : le montant du bord est ferme la porte
	// de l'autre côté (Q7 de R10e)
	static LEAVES = ['vantailGauche', 'vantailDroit'];

	// Le fond de la porte, que le modèle pose derrière les vantaux fermés dans la baie du pignon, et qui se retire dès
	// qu'ils s'entrouvrent : on voit alors le dedans du hangar
	static BACK = 'porteFond';

	// Les vantaux s'ouvrent aussi à l'œil qui approche de la porte, en mètres de lui au pied de la porte : sous le premier
	// seuil, et ne se referment qu'au-delà du second, pour qu'un œil arrêté entre les deux ne les fasse pas battre. Ils
	// mettent `SWING` secondes de l'image à s'ouvrir ou à se fermer à l'approche, et le font d'un coup sous
	// `prefers-reduced-motion`
	static APPROACH = [50, 60];
	static SWING = .8;

	// Devant la porte du hangar : la desserte qui la relie à la route du champ, de sa largeur dans la maquette (CHE-21) plus
	// 5 cm, sans lesquels un coin de la camionnette, dans le virage où elle reprend la route du champ, sort de 2 cm de la
	// terre entre la desserte, la deuxième placette et la raquette, et
	// les placettes de terre de la maquette, chacune par l'écart de son centre au pied de la porte, `[x, z]`, son rayon et
	// son tirage, qui l'aplatit et la tourne. La deuxième tient l'aire où la camionnette recule jusqu'au seuil (CHE-22),
	// 2 m plus au sud, 0,3 m plus à l'est et d'un demi-mètre plus large que dans la maquette : ses coins, dans le virage où
	// elle recule de la route du champ vers le seuil, sortiraient de l'aire de la maquette. La troisième tient la cour des
	// brouettes, à 15 m à l'ouest de la porte et 9 m devant (CHE-01, FLX-64), dans l'allée entre le hangar et la première
	// colonne du nord. La quatrième est la raquette où le tracteur se range et fait demi-tour, 13,5 m devant la porte comme
	// dans la maquette (`AIRES.hangar`), de la largeur d'un rond autour de sa boucle (`TownRoads.ROUND`) : 16 m à l'est de
	// la porte, et non 13, sa boucle touche au hangar la file est de la descente, où il la quitte à 3,5 m de la file de la
	// camionnette (`TownVehicles.ROUTES.tractor`). La cinquième prolonge la cour vers l'ouest, sous les postes des pousseurs
	// que la maquette serrait à 1,5 m (`TownPeople.POSTS`, retour du 2026-11-01), et la troisième passe de 4 m à 4,4 m pour
	// tenir le chemin du poste le plus à l'est
	static YARD = { width: 5.45, squares: [[0, 3.5, 6.2, 2.1], [-0.7, 7.5, 7.5, Math.PI / 2], [-15, 9, 4.4, Math.PI / 2], [16, 13.5, TownVehicles.ROUTES.tractor.radius + TownRoads.ROUND, Math.PI / 2], [-21.7, 9, 4.5, Math.PI / 2]] };

	// Ce qui sépare le milieu des zones de celui de l'étalage, en mètres du bourg : celui de la maquette
	// (`VERS_LA_TRESORERIE`), où la vue tient l'étalage et la trésorerie sans effacer une famille du quai
	static STALL_SHIFT = 24;

	// Le plus loin à l'ouest du bord est du champ (`EAST`) que va le milieu de cette emprise, en mètres du bourg : le milieu
	// de l'étalage de la maquette sur la 7, x = -145,6 (`window.__bourg.plan`), compté depuis `EAST`. Au-delà, le départ
	// suivrait le champ au lieu du bourg, et un grand champ y rapetisserait le bourg jusqu'à la vue d'ensemble
	static STALL_REACH = 64.2;

	// Le champ dessiné : son modèle dans la paire du bourg, ses planches par leurs ancres, et le centre fictif de son plan.
	// Il se pose sur le plateau à la place de la maquette du bourg, sans tourner, à sa taille, 2,5 m plus à l'ouest pour que
	// son coin sud-est laisse passer le sentier de l'État, que la maquette n'a pas à cet endroit ; `ENTRANCE` est l'ancre
	// `entree` du modèle, en x et z, d'où se place le lieu des salaires (`TownScene.getStaff()`), et que Scene tient face à
	// la cuisson
	static MODEL = 'champ';
	static BED = 'planche-';
	static CENTER = [0, 0];
	static PLACE = [-36.5, 19];
	static ENTRANCE = [14.2, 0];

	// Le calendrier du champ dessiné, une espèce par planche dans l'ordre des ancres, le même chaque année, celui de la
	// maquette du bourg : pour chaque culture, la mise en place, la première récolte et la fin, en mois-jour, et si l'espèce
	// se sème en place. La laitue se cultive deux fois dans l'année
	static CROPS = [
		{ fqn: 'laitue', sown: false, color: '#9cc45a', cycles: [['03-07', '04-19', '05-31'], ['06-13', '07-19', '09-25']] },
		{ fqn: 'carotte', sown: true, color: '#e8892c', cycles: [['04-01', '07-01', '09-25']] },
		{ fqn: 'tomate', sown: false, color: '#d8402f', cycles: [['05-01', '07-07', '10-31']] },
		{ fqn: 'chou-blanc', sown: false, color: '#b6c99a', cycles: [['06-16', '09-16', '11-30']] },
		{ fqn: 'courge', sown: false, color: '#e0a030', cycles: [['05-13', '08-16', '10-31']] },
		{ fqn: 'ble', sown: true, color: '#d6b85a', cycles: [['03-01', '06-01', '07-31']] }
	];

	/**
	 * Les mois de l'exercice, `months` en 'AAAA-MM', où une culture du champ dessiné est en récolte (`CROPS`), de sa
	 * première récolte à sa fin.
	 */
	static getPicking(months) {

		const cycles = TownField.CROPS.flatMap(({ cycles }) => cycles);

		return months.map(month => cycles.some(([, first, end]) => first <= month.slice(5) +'-31' && end >= month.slice(5) +'-01'));

	}

	/**
	 * Les pièces du champ dessiné que le bourg monte, au format de `sceneBuildModel()` : son sol clair et ses planches.
	 * L'herbe de son ilot ferait une seconde prairie, que la saison ne teinte pas, et les flancs de terre de l'ilot, qui
	 * descendent sous le zéro, perceraient la prairie, posée juste en dessous (`TownScene.drawPlateau()`) : seuls restent les
	 * triangles au-dessus du zéro.
	 */
	static getDrawnParts(THREE, champ) {

		return champ.parts
			.filter(part => '#'+ part.color !== TownScene.GRASS)
			.map(part => {

				const { position, normal } = part.geometry.attributes;
				const kept = [];

				for(let vertex = 0; vertex < position.count; vertex += 3) {
					if(Math.min(position.getY(vertex), position.getY(vertex + 1), position.getY(vertex + 2)) > 0) {
						kept.push(vertex, vertex + 1, vertex + 2);
					}
				}

				const geometry = new THREE.BufferGeometry();
				geometry.setAttribute('position', new THREE.Float32BufferAttribute(kept.flatMap(vertex => [position.getX(vertex), position.getY(vertex), position.getZ(vertex)]), 3));
				geometry.setAttribute('normal', new THREE.Float32BufferAttribute(kept.flatMap(vertex => [normal.getX(vertex), normal.getY(vertex), normal.getZ(vertex)]), 3));

				return { ...part, geometry };

			});

	}

	/**
	 * L'emprise du champ dessiné sur le plateau, `[x0, z0, x1, z1]` en mètres du bourg : celle des pièces que le bourg monte
	 * (`getDrawnParts()`), posées en `PLACE`. C'est elle que les arbres laissent libre.
	 */
	static getDrawnBox(THREE, champ) {

		const box = new THREE.Box3();

		for(const { geometry } of TownField.getDrawnParts(THREE, champ)) {
			geometry.computeBoundingBox();
			box.union(geometry.boundingBox);
			geometry.dispose();
		}

		const [x, z] = TownField.PLACE;

		return [x + box.min.x, z + box.min.z, x + box.max.x, z + box.max.z];

	}

	/**
	 * Le plan du champ dessiné pour la saison `season`, au format de `\map\SceneLib::getByStructure()` : une zone, un jardin de
	 * plein champ et ses six planches lues aux ancres du modèle, une série par culture de `CROPS`, sans nom, sans décor, sans
	 * personne. `anchors` sont celles du modèle, en mètres de son repère, `week` la semaine ISO d'un jour.
	 */
	static getDrawnPlan(season, anchors, week) {

		const [lng0, lat0] = TownField.CENTER;
		const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
		const ky = 110540;

		// La projection inverse de `ScenePlanGeometry` : le repère du modèle devient celui du plan
		const coordinates = (x, z) => [lng0 + x / kx, lat0 - z / ky];

		const beds = [];
		const bedsDrawn = [];
		const places = [];
		const series = [];
		const tasks = [];

		const corners = [];

		TownField.CROPS.forEach(({ fqn, sown, color, cycles }, index) => {

			const number = index + 1;
			const [x0, , z0] = anchors[TownField.BED + number +'-ouest'];
			const [x1, , z1] = anchors[TownField.BED + number +'-est'];

			corners.push([x0, z0], [x1, z1]);

			beds.push({ id: number, name: null, plot: 1, zoneFill: false, plotFill: false, length: x1 - x0, width: (z1 - z0) * 100, alleyWidth: null });

			// Du coin sud-ouest, la largeur au nord et la longueur à sa droite (`DrawLib::getLine()`)
			bedsDrawn.push({ bed: number, plot: 1, season, corner: coordinates(x0, z1), angle: 0 });

			for(const [start, harvest, stop] of cycles) {

				const id = number * 10 + series.length;
				const startDate = season +'-'+ start;

				// Chaque semaine de la première récolte à la fin : une espèce récoltée entière sort au fil de ces semaines, et
				// tiendrait sinon sa planche une semaine après la première
				const harvestWeeks = [];

				for(let day = season +'-'+ harvest; day <= season +'-'+ stop; day = MapScene.addDays(day, 7)) {
					harvestWeeks.push(week(day));
				}

				series.push({
					id, name: fqn, season, cycle: 'annual', status: 'open',
					start: startDate,
					stop: season +'-'+ stop,
					cultivations: [{
						id, fqn, plant: fqn, color, varieties: [],
						startAction: sown ? 'sowing' : 'planting',
						harvested: 0, unit: 'kg', harvestWeeks: [],
						harvestWeeksExpected: harvestWeeks,
						harvestDone: false
					}]
				});

				places.push({ id, bed: number, series: id, length: x1 - x0 });

				// Un semis en place se lit à sa tâche faite : sans elle, la série pousserait comme un plant repiqué
				if(sown) {
					tasks.push([id, id, id, 1, null, null, startDate, 1, null, null]);
				}

			}

		});

		const xs = corners.map(([x]) => x);
		const zs = corners.map(([, z]) => z);
		const [west, east, north, south] = [Math.min(...xs), Math.max(...xs), Math.min(...zs), Math.max(...zs)];

		return {
			version: 2, structure: null, name: null, season,
			center: TownField.CENTER,
			zones: [{ id: 1, name: null, area: 0, coordinates: [coordinates(west, north), coordinates(east, north), coordinates(east, south), coordinates(west, south), coordinates(west, north)] }],
			plots: [{ id: 1, name: null, zone: 1, zoneFill: true, mode: 'open-field', decorGreenhouse: 'straight', length: null, width: null, area: 0, coordinates: null }],
			beds, bedsDrawn,
			layers: [], decor: [], buildings: [],
			terrain: { grass: 'tender', soil: 'loam' },
			places, series,
			actions: [{ id: 1, name: null, fqn: 'semis-direct', color: '#000000' }],
			columns: {
				tasks: ['id', 'series', 'cultivation', 'action', 'plannedWeek', 'doneWeek', 'doneDate', 'done', 'harvest', 'harvestUnit'],
				harvests: ['date', 'series', 'cultivation', 'quantity', 'unit'],
				crew: ['date', 'members']
			},
			tasks, harvests: [], crew: []
		};

	}

	/**
	 * L'enveloppe du champ sur tout l'exercice, tirée des seuls plans, sans rien monter : c'est elle qui place chaque saison au
	 * montage et que la vue d'ensemble tient, si bien que le champ arrive là où le cadre l'attendait. Elle réunit, saison
	 * par saison, l'emprise de chaque ilot (`plateau`).
	 *
	 * Les plans sont ceux que `getBands()` a rangés : ils partagent un centre, et la route du champ passe en n = 0. Rend
	 * `envelope`, l'enveloppe convexe en `{ x, n }` du plan, `position`, la place du champ réduit (le bord est de ses zones
	 * en `EAST`, que `getBands()` pose en x = 0, route sur `MIDDLE`), `ground`, l'ilot vu de haut en `{ x, n }` du bourg,
	 * `middle`, le milieu en x du bourg des zones de toutes les saisons, `corners`, les coins `[x, y, z]` du champ et d'une
	 * rue autour, que la vue d'ensemble tient, `zones`, la boite `[x0, z0, x1, z1]` des zones de toutes les saisons, que
	 * l'ombre portée couvre (`TownSeason`), null sans zone, `areas`, le contour `[x, z]` du bourg de chaque zone de chaque
	 * saison, contre lequel la terre bute (`getWalls()`), `alleys`, les allées du champ (`getAlleys()`), et `west`,
	 * l'abscisse du bourg d'où part la route du champ, `ROAD_START` à l'est du bord ouest des zones et des allées, null sans
	 * zone. Null sans ilot.
	 */
	static getOutline(plans) {

		if(plans.length === 0) {
			return null;
		}

		const G = ScenePlanGeometry;

		const points = [];
		const outlines = [];

		plans.forEach(plan => {

			const geometry = new ScenePlanGeometry(plan);

			points.push(...geometry.land.islands.flatMap(island => island.plateau));
			outlines.push(...geometry.zones.values());

		});

		if(points.length === 0) {
			return null;
		}

		const envelope = G.hull(points);

		// Comme three réduit le champ (`holder.scale`), en `{ x, n }` du bourg
		const unplaced = envelope.map(q => G.mul(q, TownField.SCALE));

		const position = { x: TownField.EAST, z: TownField.MIDDLE };

		const ground = unplaced.map(q => ({ x: q.x + position.x, n: q.n - position.z }));

		// Les zones de toutes les saisons, en `[x, z]` du bourg, comme `ground` puis `corners`
		const placed = outlines.map(outline => outline.map(q => [q.x * TownField.SCALE + position.x, position.z - q.n * TownField.SCALE]));
		const zones = placed.flat();

		// Un exercice sans zone n'a que ses ilots pour enveloppe : son milieu est celui du sol
		const across = (zones.length > 0) ? zones.map(([x]) => x) : ground.map(q => q.x);

		const alleys = TownField.getAlleys(placed);

		return {
			envelope,
			position,
			ground,
			middle: (Math.min(...across) + Math.max(...across)) / 2,
			corners: ScenePlanLand.swollen(ground, TownRoads.WIDTH).map(q => [q.x, 0, -q.n]),
			zones: (zones.length > 0) ? [Math.min(...zones.map(([x]) => x)), Math.min(...zones.map(([, z]) => z)), Math.max(...zones.map(([x]) => x)), Math.max(...zones.map(([, z]) => z))] : null,
			areas: placed,
			alleys,
			west: (zones.length > 0) ? Math.min(...zones.map(([x]) => x), ...alleys.map(({ x }) => x)) + TownField.ROAD_START : null
		};

	}

	/**
	 * Les allées du champ, deux par bande, qui serpentent entre ses colonnes de zones depuis la route, comme dans la
	 * maquette (POC plan.js:640, 800-804). `zones` sont les contours des zones rangées de toutes les saisons, en `[x, z]`
	 * du bourg : chacune est dans la bande du côté de la route où tombe son milieu, et ses saisons se fondent d'ouest en
	 * est en colonnes. Une allée passe au milieu de l'intervalle entre deux colonnes, celui qui tombe au plus près du tiers
	 * de la bande depuis l'est, puis celui qui tombe au plus près des deux tiers ; faute de deux intervalles, au bout ouest
	 * de la bande, puis au bout est, à une demi-allée de la colonne. La maquette les pose d'une table écrite pour sa
	 * structure : le produit les tire de ses zones. Chaque allée va de la route jusqu'à `short` mètres avant le bout de la
	 * plus profonde des colonnes qu'elle longe, sur `least` mètres au moins. Rend `{ x, band, length, rank }` : son
	 * abscisse sur la route, sa bande, -1 au nord et 1 au sud, sa longueur depuis la route et son rang dans sa bande depuis
	 * l'est, qui donne sa largeur (`ALLEYS`).
	 */
	static getAlleys(zones) {

		const side = TownField.BAND_ALLEY * TownField.SCALE / 2;

		return [-1, 1].flatMap(band => {

			const columns = zones
				.filter(points => Math.sign(points.reduce((sum, [, z]) => sum + z, 0) / points.length - TownField.MIDDLE) === band)
				.map(points => ({
					west: Math.min(...points.map(([x]) => x)),
					east: Math.max(...points.map(([x]) => x)),
					depth: Math.max(...points.map(([, z]) => Math.abs(z - TownField.MIDDLE)))
				}))
				.sort((first, second) => second.east - first.east)
				.reduce((merged, column) => {

					const last = merged.at(-1);

					if(last !== undefined && column.east >= last.west) {
						last.west = Math.min(last.west, column.west);
						last.depth = Math.max(last.depth, column.depth);
					} else {
						merged.push({ ...column });
					}

					return merged;

				}, []);

			if(columns.length === 0) {
				return [];
			}

			const [east, west] = [columns[0].east, columns.at(-1).west];

			const gaps = columns.slice(1).map((column, index) => ({ x: (columns[index].west + column.east) / 2, beside: [columns[index], column] }));
			const ends = [
				{ x: west - side, beside: [columns.at(-1)] },
				{ x: east + side, beside: [columns[0]] }
			];

			const chosen = [];

			if(gaps.length >= 2) {
				[1, 2].forEach(third => {
					const target = east - (east - west) * third / 3;
					const left = gaps.filter(gap => chosen.includes(gap) === false);
					chosen.push(left.reduce((best, gap) => (Math.abs(gap.x - target) < Math.abs(best.x - target)) ? gap : best));
				});
			} else {
				chosen.push(...[...gaps, ...ends].slice(0, 2));
			}

			return chosen
				.sort((first, second) => second.x - first.x)
				.map(({ x, beside }, rank) => ({ x, band, length: Math.max(TownField.ALLEYS.least, ...beside.map(({ depth }) => depth - TownField.ALLEYS.short)), rank }));

		});

	}

	/**
	 * L'axe de l'allée `alley` (`getAlleys()`), `[x, z]` du bourg : de la route, sur son onde, jusqu'à son bout, un point tous
	 * les `step` mètres, chacun écarté en x de son serpentement, qui nait depuis la route sur `fade` mètres (POC `xAllee`).
	 */
	static getAlley({ x, band, length }) {

		const { step, amplitude, length: wave, pace, fade } = TownField.ALLEYS;
		const points = [[x, TownField.MIDDLE + TownField.getWave(x)]];

		for(let along = step; along <= length; along += step) {
			points.push([x + amplitude * Math.sin(band * along / wave + x * pace) * TownField.smooth(along / fade), TownField.MIDDLE + band * along]);
		}

		return points;

	}

	/**
	 * La courbe en S de `k`, 0 en deçà de 0 et 1 au-delà de 1, de pente nulle aux deux bouts.
	 */
	static smooth(k) {

		const clamped = Math.min(1, Math.max(0, k));

		return clamped * clamped * (3 - 2 * clamped);

	}

	/**
	 * Le milieu en x de l'étalage devant le champ (`bilan.poserEtal()` de la maquette) : `STALL_SHIFT` à l'est du milieu des
	 * zones de `outline` (`getOutline()`), jamais à plus de `STALL_REACH` à l'ouest du bord est du champ.
	 */
	static getStallMiddle(outline) {
		return Math.max(outline.middle + TownField.STALL_SHIFT, TownField.EAST - TownField.STALL_REACH);
	}

	/**
	 * `socle` est ce que rend `SceneLoader.loadCrop()`, dont `baked`, la paire commune, porte le hangar. `champ` est le
	 * champ dessiné monté par `sceneBuildModel()` depuis la paire du bourg, que la scène ne passe que sans plan, null sinon.
	 * `plans` sont les plans de la charge, un par saison (`TownLib::getPlans()`), `months` les mois de l'exercice, et
	 * `outline` leur enveloppe (`getOutline()`), null sans parcelle tracée : sans elle, ni route ni hangar. `moving` dit si
	 * les bâches s'embuent au clic et si les vantaux du hangar font leur course à l'approche de l'œil plutôt que de
	 * s'ouvrir d'un coup (faux sous `prefers-reduced-motion`). `walls` sont les murs des bâtiments du bourg : le
	 * hangar en prend la matière, et l'œil n'y entre pas plus qu'en eux (`TownStop`).
	 */
	constructor({ socle, sceneBuildModel, champ, plans, months, material, gradientMap, outline, walls, moving = true }) {

		const { THREE, addons } = socle;

		this.socle = socle;
		this.THREE = THREE;
		this.addons = addons;
		this.champ = champ;
		this.months = months;
		this.material = material;
		this.gradientMap = gradientMap;
		this.walls = walls;

		this.plans = new Map(plans.map(plan => [plan.season, plan]));

		// L'échelle, l'écart des pieds et le choix des variantes légères valent pour tout l'exercice : un 1er janvier ne change pas
		// la taille du champ. L'écart part de 1, au plein, et les deux se comptent sur le champ planté (`fit()`), une fois le
		// constructeur fini
		this.frame = { scale: TownField.SCALE, spacing: 1, light: false };

		// La place de chaque saison, celle que la vue d'ensemble a tenue avant le montage
		this.outline = outline;

		this.root = new THREE.Group();

		// Les matières du champ, celles du plan 3D sans ses textures : la terre est celle du plateau
		this.soil = new THREE.MeshToonMaterial({ color: TownScene.EARTH, gradientMap });
		this.soilGreenhouse = new THREE.MeshToonMaterial({ color: new THREE.Color(TownScene.EARTH).multiplyScalar(TownField.SHADE), gradientMap });
		this.film = new THREE.MeshBasicMaterial({ color: TownField.FILM[0], transparent: true, opacity: TownField.FILM[1], side: THREE.DoubleSide, depthWrite: false });
		this.arches = new THREE.LineBasicMaterial({ color: TownField.ARCHES });

		this.wind = { value: 0 };

		// Les abris de la saison montée, tels que `MapSceneField` les remplit, l'instant où l'embuage a commencé, en secondes de
		// l'horloge de la page, et s'il vient d'être armé. Une bâche touchée remonte jusqu'à la racine du champ, qui porte le geste
		this.moving = moving;
		this.shelters = [];
		this.fogged = -Infinity;
		this.armed = false;
		this.root.userData.gesture = () => this.fog();

		this.season = null;
		this.field = null;
		this.inner = null;
		this.pieces = [];

		// Le hangar et sa desserte ne viennent qu'avec l'enveloppe de l'exercice : ils se montent une fois, et restent quand une
		// saison se démonte
		this.hangar = null;
		this.leaves = [];
		this.backs = [];
		this.slide = 0;

		// L'approche de l'œil (`approach()`) : le pied de la porte, posé avec le hangar, si l'œil est assez près pour
		// l'ouvrir, et la part de la course faite, de 0 à 1
		this.door = null;
		this.near = false;
		this.swing = 0;

		if(outline !== null) {
			this.hangar = this.buildHangar(sceneBuildModel, socle.baked);
			this.root.add(this.hangar);
		}

		// Le jeudi planté, et ce qui reste à faire pour planter le suivant pendant la lecture, une étape par image (`show()`)
		this.day = null;
		this.steps = [];

		this.fit();

	}

	/**
	 * L'écart des pieds de l'exercice, compté une fois sur tout le plan : chaque mois d'une saison qui a son plan se plante à
	 * son jour montré, et le plus fort compte de triangles du champ fait le pic. L'écart part de 1, avec les modèles pleins.
	 * S'ils dépassent `BUDGET`, le champ prend les variantes légères des modèles et des fruits qui en ont : de la forme et de
	 * la taille du plein, à moitié moins de triangles, elles posent plus de pieds sous le même budget sans en déformer aucun.
	 * Tant que le pic dépasse encore `BUDGET`, les deux derniers comptes séparent ce qui suit l'écart (les pieds) de ce qui ne
	 * le suit pas (terre, abris, décor, chemins), et l'écart suivant est celui où les pieds tiennent dans ce qui reste sous la
	 * marge. Un rang ne porte qu'un nombre entier de pieds, si bien qu'un écart un peu plus large peut ne rien retirer : l'écart
	 * s'élargit alors d'un quart au moins. Un plan dont ce qui ne suit pas l'écart dépasse déjà la cible ne peut pas tenir : le
	 * réglage s'arrête dès que les deux derniers comptes le montrent, et au plus tard après `PASSES` comptes aux variantes
	 * retenues, au-dessus du plafond.
	 */
	fit() {

		const target = TownField.BUDGET * TownField.MARGIN;

		this.frame.spacing = 1;
		this.frame.light = false;

		let peak = this.peak();

		if(peak > TownField.BUDGET) {
			this.unmount();
			this.frame.light = true;
			peak = this.peak();
		}

		let previous = null;

		for(let pass = 1; pass < TownField.PASSES && peak > TownField.BUDGET; pass++) {

			const spacing = this.frame.spacing;
			let next = spacing * peak / target;

			if(previous !== null && peak >= previous.peak) {
				next = Math.max(next, spacing * TownField.WIDEN);
			} else if(previous !== null) {

				const plants = (previous.peak - peak) / (1 / previous.spacing - 1 / spacing);
				const fixed = peak - plants / spacing;

				if(fixed >= target) {
					break;
				}

				next = Math.max(next, plants / (target - fixed));

			}

			previous = { spacing, peak };

			this.unmount();
			this.frame.spacing = next;

			peak = this.peak();

		}

	}

	/**
	 * Le plus fort compte de triangles du champ sur les mois de l'exercice dont la saison a son plan, chacun planté au jeudi de
	 * sa mi-mois, à l'écart des pieds de `frame`. Le champ reste monté sur le dernier mois compté.
	 */
	peak() {

		let peak = 0;

		this.months.forEach(period => {

			const season = Number(period.slice(0, 4));

			if(this.plans.has(season)) {
				this.plant(season, TownField.getThursday(this.socle.stage, period +'-15'));
				peak = Math.max(peak, TownField.count(this.root));
			}

		});

		return peak;

	}

	/**
	 * Les triangles que dessinent les maillages visibles de `root`, un maillage instancié autant de fois qu'il a d'instances.
	 */
	static count(root) {

		let count = 0;

		root.traverseVisible(object => {
			if(object.isMesh) {
				const geometry = object.geometry;
				count += (geometry.index ?? geometry.attributes.position).count / 3 * (object.isInstancedMesh ? object.count : 1);
			}
		});

		return count;

	}

	/**
	 * Les plans de l'exercice rangés en deux bandes, au nord et au sud de la route du champ, en étagères comme la maquette
	 * (POC plan.js:618-664) : posé sur sa géographie réelle, un champ s'étale sur des centaines de mètres et laisse le bourg
	 * dans un anneau vide (CAM-38). Chaque zone se déplace d'un bloc, tournée puis posée, avec ses jardins et ses planches
	 * tracées : sa forme et la place de ses planches ne changent pas. Le décor n'a pas de colonne, et le bourg n'en pose pas
	 * (`TownLib::getPlans()`).
	 *
	 * Les zones se trient par la surface de leurs planches, la plus cultivée au bord de la route, puis par aire : un verger
	 * d'une seule planche qui couvre la zone ne repousse pas le maraichage loin du bourg. Chacune prend une colonne, son grand
	 * côté du nord au sud, sur la première étagère où elle tient, à l'est d'abord, la première du nord commençant à l'ouest du
	 * hangar (`getShelves()`). Le champ a la largeur de
	 * celui de la maquette (`FIELD`) ; une zone qui a des planches à dimensions et ne tient nulle part l'élargit juste assez
	 * pour que toutes ces zones tiennent (`getWidth()`). Une zone qui n'en a pas et ne tient pas reste hors du bourg, avec
	 * ses jardins, ses planches et ce qui y est planté : sur la 7, les deux vergers qui couvrent chacun leur zone d'une
	 * seule planche (décidé le 2026-10-29).
	 *
	 * La ligne de la route est n = 0, et la première colonne de chaque bande a son bord est en x = 0. Le déplacement se
	 * calcule en mètres, dans le repère de `ScenePlanGeometry` centré sur le premier plan, puis repasse en degrés : une
	 * rotation de degrés écraserait la zone d'est en ouest. Tous les plans prennent ce centre, et chaque zone garde sa
	 * colonne d'une saison à l'autre, à la plus large et à la plus profonde de ses saisons.
	 *
	 * `ScenePlanLand` passe après : il rapproche les zones à plus de `JOIN` l'une de l'autre, ce qui défairait le rangement et
	 * tirerait une zone jusque sur la route. Il juge sur les tracés et le rangement sur leurs boites : deux zones voisines d'une
	 * étagère peuvent garder plus de `JOIN` entre leurs tracés. Le plan rangé se déclare donc `joined`, et son champ ne forme
	 * qu'un ilot quelle que soit sa forme.
	 */
	static getBands(plans) {

		if(plans.length === 0) {
			return plans;
		}

		const G = ScenePlanGeometry;

		const [lng0, lat0] = plans[0].center;
		const [kx, ky] = [111320 * Math.cos(lat0 * Math.PI / 180), 110540];

		const metres = ([lng, lat]) => ({ x: (lng - lng0) * kx, n: (lat - lat0) * ky });
		const degrees = ({ x, n }) => [lng0 + x / kx, lat0 + n / ky];

		const turned = (q, angle) => ({ x: q.x * Math.cos(angle) - q.n * Math.sin(angle), n: q.x * Math.sin(angle) + q.n * Math.cos(angle) });
		const box = points => ({
			west: Math.min(...points.map(q => q.x)), east: Math.max(...points.map(q => q.x)),
			south: Math.min(...points.map(q => q.n)), north: Math.max(...points.map(q => q.n))
		});

		// Par saison, chaque zone tracée : le cap qui pose son grand côté du nord au sud, le moindre des deux sens, la surface de
		// ses planches et sa boite une fois tournée. Une planche qui remplit sa zone ou son jardin n'a pas de dimensions et ne
		// compte pas.
		//
		// La boite tient le tracé de la zone et les coins des planches que le bourg y monte (`ScenePlanGeometry.straighten()`) :
		// une planche non tracée se range à la suite des tracées (`ScenePlanGeometry.arrange()`), parfois tout entière hors de
		// sa zone, et la colonne voisine, rangée contre le seul tracé, se poserait dessus. Les planches se lisent dans le repère de la
		// géométrie, centré sur le plan et où chaque ilot est rapproché des autres (`ScenePlanLand`) : leur zone les ramène dans
		// le repère du rangement, du même pas que ses propres sommets
		const seasons = plans.map(plan => {

			const outlines = new Map(plan.zones.filter(zone => zone.coordinates !== null).map(zone => [zone.id, zone.coordinates.slice(0, -1).map(metres)]));
			const plotZones = new Map(plan.plots.map(plot => [plot.id, plot.zone]));
			const cropped = new Map();

			const { geometry } = ScenePlanGeometry.straighten(plan);
			const framed = new Map([...outlines].map(([id, outline]) => [id, [...outline]]));

			for(const bed of geometry.beds) {
				if(framed.has(bed.zone)) {
					const step = G.sub(outlines.get(bed.zone)[0], geometry.zones.get(bed.zone)[0]);
					framed.get(bed.zone).push(...geometry.corners(bed).map(q => G.add(q, step)));
				}
			}

			for(const bed of plan.beds) {
				if(bed.length !== null && bed.width !== null) {
					const zone = plotZones.get(bed.plot);
					cropped.set(zone, (cropped.get(zone) ?? 0) + bed.length * bed.width);
				}
			}

			const zones = new Map([...outlines].map(([id, outline]) => {

				const { u } = G.minRectangle(outline);
				const angle = Math.PI / 2 - Math.atan2(u.n, u.x);
				const turn = angle - Math.PI * Math.round(angle / Math.PI);

				return [id, {
					turn,
					cropped: cropped.get(id) ?? 0,
					area: G.area(outline),
					box: box(framed.get(id).map(q => turned(q, turn)))
				}];

			}));

			return { plan, zones, plotZones };

		});

		// Les colonnes, sur toutes les saisons : par zone, la surface de ses planches, son aire, sa largeur et sa profondeur, au
		// plus grand de ses saisons
		const columns = new Map();

		for(const { zones } of seasons) {
			for(const [id, { cropped, area, box }] of zones) {

				const column = columns.get(id) ?? { id, cropped: 0, area: 0, width: 0, depth: 0 };

				columns.set(id, {
					id,
					cropped: Math.max(column.cropped, cropped),
					area: Math.max(column.area, area),
					width: Math.max(column.width, box.east - box.west),
					depth: Math.max(column.depth, box.north - box.south)
				});

			}
		}

		const sorted = [...columns.values()].sort((a, b) => (b.cropped - a.cropped) || (b.area - a.area) || (a.id - b.id));
		const places = TownField.getShelves(sorted, TownField.getWidth(sorted));

		return seasons.map(({ plan, zones, plotZones }) => {

			// Chaque zone tournée, son bord est sur sa colonne, et son bord du côté de la route à `BAND_ROAD` de son étagère
			const moves = new Map([...zones].filter(([id]) => places.has(id)).map(([id, { turn, box }]) => {

				const { band, east, at } = places.get(id);
				const road = at + TownField.BAND_ROAD;
				const shift = { x: east - box.east, n: (band === 'north') ? road - box.south : -road - box.north };

				return [id, { turn, shift }];

			}));

			const moved = (move, coordinates) => degrees(G.add(turned(metres(coordinates), move.turn), move.shift));

			// Une zone tracée qui ne tient pas part avec ce qu'elle porte ; une zone sans tracé n'a pas de place à prendre
			const kept = zone => zone.coordinates === null || moves.has(zone.id);
			const plots = plan.plots.filter(plot => kept(plan.zones.find(zone => zone.id === plot.zone) ?? { coordinates: null }));
			const plotIds = new Set(plots.map(plot => plot.id));
			const beds = plan.beds.filter(bed => plotIds.has(bed.plot));
			const bedIds = new Set(beds.map(bed => bed.id));

			return {
				...plan,
				center: plans[0].center,
				joined: true,
				zones: plan.zones.filter(kept).map(zone => moves.has(zone.id) ? { ...zone, coordinates: zone.coordinates.map(coordinates => moved(moves.get(zone.id), coordinates)) } : zone),
				plots: plots.map(plot => (moves.has(plot.zone) && plot.coordinates !== null) ? { ...plot, coordinates: plot.coordinates.map(coordinates => moved(moves.get(plot.zone), coordinates)) } : plot),
				beds,
				// Le cap d'une planche se compte dans le sens horaire depuis le nord (`ScenePlanGeometry.destination()`) : la zone
				// tournée dans le sens trigonométrique le lui retire
				bedsDrawn: plan.bedsDrawn.filter(bedDrawn => plotIds.has(bedDrawn.plot)).map(bedDrawn => {
					const move = moves.get(plotZones.get(bedDrawn.plot));
					return (move === undefined) ? bedDrawn : { ...bedDrawn, corner: moved(move, bedDrawn.corner), angle: bedDrawn.angle - move.turn };
				}),
				places: plan.places.filter(place => bedIds.has(place.bed))
			};

		});

	}

	/**
	 * La largeur du champ, en mètres du plan, pour les colonnes `columns` dans l'ordre où elles se rangent (`getBands()`) :
	 * celle de la maquette (`FIELD`), sinon une largeur où toutes les colonnes qui ont des planches à dimensions tiennent
	 * (`getShelves()`), alors qu'une colonne cultivée tombe sur un mètre du bourg de moins. Une colonne sans planche à
	 * dimensions, un verger ou une prairie, n'élargit pas le champ : elle n'y entre que s'il lui reste de la place.
	 *
	 * La largeur se cherche par sauts doublés puis par dichotomie, au mètre du bourg : chaque essai range toutes les colonnes,
	 * et une grande structure en demanderait des centaines d'un mètre à l'autre, au chargement de la page. Le rangement est
	 * glouton, si bien qu'un champ plus large peut perdre une colonne qu'un champ plus étroit gardait : la recherche ne rend
	 * donc pas toujours la moindre largeur, mais toujours une largeur essayée où tout tient.
	 */
	static getWidth(columns) {

		const kept = metres => {
			const places = TownField.getShelves(columns, metres / TownField.SCALE);
			return columns.every(column => column.cropped === 0 || places.has(column.id));
		};

		let lost = TownField.FIELD.width;

		if(kept(lost)) {
			return lost / TownField.SCALE;
		}

		let step = 1;

		while(kept(lost + step) === false) {
			lost += step;
			step *= 2;
		}

		let fits = lost + step;

		while(fits - lost > 1) {

			const middle = Math.floor((lost + fits) / 2);

			if(kept(middle)) {
				fits = middle;
			} else {
				lost = middle;
			}

		}

		return fits / TownField.SCALE;

	}

	/**
	 * La place de chaque colonne de `columns`, dans l'ordre où elles se rangent (`getBands()`), sur un champ large de `width`
	 * mètres du plan : `{ band, east, at }`, sa bande, le bord est de sa zone et l'écart de son étagère au bord de la bande,
	 * par id de zone. Une colonne qui ne tient nulle part n'en a pas.
	 *
	 * Chaque bande empile ses étagères depuis la route, comme la maquette, qui en a deux au nord et une au sud. Le hangar
	 * tient la tête de la première étagère du nord, comme une colonne déjà posée (`getHangarRow()`) : les colonnes de cette
	 * étagère se rangent à l'ouest de lui, et une colonne d'une étagère du fond peut se tenir derrière lui. Une colonne
	 * prend l'étagère la plus proche de la route où elle tient, la bande dont l'étagère va le moins loin vers l'ouest à
	 * égalité, le nord d'abord, et s'y pose à une allée à l'ouest de la dernière. Le hangar ne compte pas dans ce que va
	 * une étagère : la première colonne prend la tête du nord derrière lui, comme la zone 932 de la maquette, et la
	 * suivante celle du sud (POC plan.js:636-640). Sur une étagère du fond, elle se tient à
	 * une allée de la plus profonde des colonnes devant elle, et ne se pose pas où aucune n'est devant elle, ni où une
	 * colonne d'une étagère plus éloignée occupe déjà ce qu'elle couvrirait. Elle tient quand elle ne dépasse pas la largeur
	 * du champ et, hors de la première étagère du nord, que rien ne borne, la profondeur de sa bande (`FIELD`).
	 */
	static getShelves(columns, width) {

		const alley = TownField.BAND_ALLEY;
		const depths = { north: TownField.FIELD.north / TownField.SCALE, south: TownField.FIELD.south / TownField.SCALE };

		const placed = { north: [TownField.getHangarRow()], south: [] };
		const places = new Map();

		// Ce que couvrent deux colonnes posées l'une à côté de l'autre sans l'allée qui les sépare
		const across = (one, other) => one.west < other.east + alley && one.east > other.west - alley;

		for(const column of columns) {

			const options = ['north', 'south'].flatMap(band => {

				const rows = placed[band];
				const levels = rows.reduce((count, row) => Math.max(count, row.level + 1), 0);

				return Array.from({ length: levels + 1 }, (_, level) => {

					const shelf = rows.filter(row => row.level === level);
					const east = (shelf.length === 0) ? 0 : Math.min(...shelf.map(row => row.west)) - alley;
					const spot = { east, west: east - column.width };
					const reach = shelf.some(row => row.hangar !== true) ? east : 0;

					const front = rows.filter(row => row.level < level && across(row, spot));
					const at = Math.max(0, ...front.map(row => row.at + row.depth + alley));

					const fits = (
						-spot.west <= width &&
						(level === 0 || front.length > 0) &&
						rows.some(row => row.level > level && across(row, spot)) === false &&
						((band === 'north' && level === 0) || at + column.depth <= depths[band])
					);

					return fits ? { band, level, at, reach, ...spot } : null;

				}).filter(option => option !== null);

			});

			if(options.length === 0) {
				continue;
			}

			const { band, level, at, east, west } = options.sort((a, b) => (a.level - b.level) || (b.reach - a.reach))[0];

			placed[band].push({ level, at, east, west, depth: column.depth });
			places.set(column.id, { band, east, at });

		}

		return places;

	}

	/**
	 * Le hangar du bourg (`HANGAR`) en tête de la première étagère du nord, sous la forme d'une colonne posée de
	 * `getShelves()` : `{ level, at, east, west, depth, hangar }`, son étagère, l'écart de son pignon sud au bord de la
	 * bande, ses bords est et ouest et sa profondeur, en mètres du plan dont le bord est des zones est en x = 0
	 * (`getBands()`), lus sur sa boite (`getHangarCorners()`), puis `hangar`, vrai, qui le distingue d'une zone. Le bord
	 * de la bande est à `BAND_ROAD` de la route, comme celui des zones.
	 */
	static getHangarRow() {

		const corners = TownField.getHangarCorners(TownField.HANGARS);
		const xs = corners.map(([x]) => (x - TownField.EAST) / TownField.SCALE);
		const ns = corners.map(([, , z]) => (TownField.MIDDLE - z) / TownField.SCALE);
		const south = Math.min(...ns);

		return {
			level: 0,
			at: south - TownField.BAND_ROAD,
			east: Math.max(...xs),
			west: Math.min(...xs),
			depth: Math.max(...ns) - south,
			hangar: true
		};

	}

	/**
	 * La route du champ, `[x, z]` du bourg, du point `from` à la hauteur `MIDDLE`, jusqu'au bout de son ruban sur le
	 * plateau (`TownRoads.PARTS.field`) : vers l'est jusqu'à sa descente, `DESCENT` mètres avant le bord du plateau, puis au
	 * sud jusqu'à l'axe de la rue du sud, et vers l'est sur le plateau. Ses coins ne sont pas arrondis : la droite qui suit
	 * la descente porte son second coude entier, qui finit sur le plateau, comme dans la maquette. C'est son axe sans
	 * l'onde (`getWave()`), que sa terre et les files des brouettes y ajoutent : un point de plus avant la descente y
	 * couperait le premier segment, et `TownMotion.round()` n'y loge plus le coude, qui prend la moitié d'un segment au plus.
	 */
	static getRoad(from) {

		const [edge, end] = TownRoads.PARTS.field.ribbons[0];
		const x = TownField.getDescent();

		return [from, [x, from[1]], [x, edge[1]], end];

	}

	/**
	 * L'abscisse de la descente de la route du champ, `DESCENT` mètres à l'ouest du bord de son ruban sur le plateau.
	 */
	static getDescent() {
		return TownRoads.PARTS.field.ribbons[0][0][0] - TownField.DESCENT;
	}

	/**
	 * L'écart de la route du champ à son axe, en z du bourg, à l'abscisse `x` (`WAVE`) : nul à partir du coude de sa
	 * descente, qui commence un rayon avant elle, et lissé sur `fade` mètres avant lui. Sa terre, les allées, les files des
	 * brouettes et la desserte du hangar le lisent ici.
	 */
	static getWave(x) {

		const { amplitude, length, phase, fade } = TownField.WAVE;

		return amplitude * Math.sin(x / length + phase) * TownField.smooth((TownField.getDescent() - TownRoads.PARTS.field.radius - x) / fade);

	}

	/**
	 * Une file qui suit l'onde de la route du champ, de `[x, z]` jusqu'à l'abscisse `to`, `z` étant sa hauteur sans onde : ses
	 * deux bouts, et entre eux des points tous les `step` mètres au plus là où l'onde n'est pas nulle, chacun décalé de
	 * `getWave()`. Après le coude de la descente, la file va droit d'un point au suivant.
	 */
	static getWaving([x, z], to) {

		const east = TownField.getDescent() - TownRoads.PARTS.field.radius;
		const [from, until] = [x, to].map(along => Math.min(east, along));
		const count = Math.max(1, Math.ceil(Math.abs(until - from) / TownField.WAVE.step));

		const points = [x, ...Array.from({ length: count + 1 }, (_, index) => from + (until - from) * index / count), to];

		return points
			.filter((along, index) => index === 0 || along !== points[index - 1])
			.map(along => [along, z + TownField.getWave(along)]);

	}

	/**
	 * La file de rang `rank` des brouettes (`BARROW_LANES`), en z du bourg sans l'onde de la route.
	 */
	static getBarrowLane(rank) {
		return TownField.MIDDLE - TownField.BARROW_LANES[rank];
	}

	/**
	 * Les semaines de récolte des plans `plans`, où les pousseurs vont au champ (`TownPeople.loop()`), dans l'ordre :
	 * `start` et `end`, du lundi au lundi suivant en secondes de l'exercice dont `months` sont les mois, bornés à lui,
	 * `bed`, le milieu en `[x, z]` du bourg de la planche récoltée cette semaine-là la plus proche d'une allée, et
	 * `alley`, les points de l'allée la plus proche d'elle dans sa bande (`getAlley()`), de la route jusqu'à sa
	 * hauteur. Une semaine sans planche tracée n'y est pas. `outline` est l'enveloppe de l'exercice (`getOutline()`),
	 * `stage` le calendrier du socle.
	 */
	static getHarvestedBeds(plans, outline, months, stage, monthLength) {

		const { position, alleys } = outline;

		// Un exercice sans zone n'a pas d'allée (`getAlleys()`) : personne ne va au champ
		if(alleys.length === 0) {
			return [];
		}

		// `[semaine, milieu]` de chaque planche tracée qui porte une culture en récolte cette semaine-là
		const picked = plans.flatMap(plan => {

			const { geometry } = ScenePlanGeometry.straighten(plan);
			const drawn = new Map(geometry.beds.map(bed => [bed.id, bed]));

			return plan.series.flatMap(({ id, cultivations }) => {

				const centers = plan.places
					.filter(place => place.series === id && drawn.has(place.bed))
					.map(place => {
						const [first, , third] = geometry.corners(drawn.get(place.bed));
						return [position.x + (first.x + third.x) / 2 * TownField.SCALE, position.z - (first.n + third.n) / 2 * TownField.SCALE];
					});

				// Une culture sans récolte n'a pas de semaines
				return [...new Set(cultivations.flatMap(({ harvestWeeks }) => harvestWeeks ?? []))].flatMap(week => centers.map(center => [week, center]));

			});

		});

		// Un jour 'AAAA-MM-JJ' à minuit, en secondes de l'exercice, borné à lui
		const getSecond = date => {

			const index = months.indexOf(date.slice(0, 7));

			if(index === -1) {
				return (date < months[0]) ? 0 : months.length * monthLength;
			}

			const days = new Date(Date.UTC(Number(date.slice(0, 4)), Number(date.slice(5, 7)), 0)).getUTCDate();

			return (index + (Number(date.slice(8)) - 1) / days) * monthLength;

		};

		// L'allée la plus proche en x d'un milieu de planche, dans sa bande. Une planche peut tomber de l'autre côté de la route
		// que le milieu de sa zone, qui range les allées
		const getNearest = ([x, z]) => {
			const band = Math.sign(z - TownField.MIDDLE);
			const side = alleys.filter(alley => alley.band === band);
			return ((side.length > 0) ? side : alleys).reduce((best, candidate) => (Math.abs(candidate.x - x) < Math.abs(best.x - x)) ? candidate : best);
		};

		// La brouette s'arrête sur l'allée, au droit de la planche : celle qui borde une allée se rejoint, puis celle qui est la
		// plus proche à pied du bord est du champ
		const getCost = center => [Math.abs(getNearest(center).x - center[0]), Math.abs(center[1] - TownField.MIDDLE) - center[0]];
		const isCloser = (center, best) => {
			const [gap, walk] = getCost(center);
			const [gapBest, walkBest] = getCost(best);
			return (gap < gapBest) || (gap === gapBest && walk < walkBest);
		};

		return [...new Set(picked.map(([week]) => week))]
			.map(week => {

				const monday = stage.monday(Number(week.slice(0, 4)), Number(week.slice(6)));
				const bed = picked.filter(([text]) => text === week).map(([, center]) => center).reduce((best, center) => isCloser(center, best) ? center : best);
				const alley = getNearest(bed);
				const depth = Math.abs(bed[1] - TownField.MIDDLE);

				return {
					start: getSecond(monday),
					end: getSecond(MapScene.addDays(monday, 7)),
					bed,
					alley: TownField.getAlley(alley).filter(([, z], index) => index === 0 || Math.abs(z - TownField.MIDDLE) <= depth)
				};

			})
			.filter(({ start, end }) => end > start)
			.sort((first, second) => first.start - second.start);

	}

	/**
	 * La route du champ depuis son arrivée, sur la ligne du champ (`MIDDLE`) deux rayons de son coude avant sa descente,
	 * jusqu'à son bout sur le plateau (`getRoad()`). C'est le dernier point de la route de la maquette dans le champ (POC
	 * plan.js:739-745) : plus près, le coude se serrerait à la moitié du segment et la remorque du tracteur s'y replierait.
	 * À l'ouest de cette arrivée, la route traverse le champ sur son propre chemin (`getEarth()`).
	 */
	static getRoute() {
		return TownField.getRoad([TownField.getDescent() - 2 * TownRoads.PARTS.field.radius, TownField.MIDDLE]);
	}

	/**
	 * Montre le jour `date` de la scène, en 'AAAA-MM-JJ' : la saison de son année, remontée quand elle change, plantée au jeudi
	 * de sa semaine. Le chemin du décor y prend `path`, la couleur que `TownSeason` donne aux chemins du bourg : deux tons se
	 * liraient comme deux revêtements. `camera` tourne vers elle les noms des cultures sans modèle.
	 *
	 * À l'arrêt (`still`), tout se fait dans l'image. Pendant la lecture, une saison qui change se monte seule dans son image,
	 * et la semaine se plante à l'image suivante (`steps`) : monter un plan construit tout le champ de `MapSceneField`, bien
	 * plus long que d'en planter une semaine. Une semaine qui arrive avant que la précédente soit plantée la remplace.
	 */
	show(date, path, camera, still = true) {

		const season = Number(date.slice(0, 4));
		const thursday = TownField.getThursday(this.socle.stage, date);

		// Une semaine à cheval sur deux années a son jeudi dans l'une des deux : dans l'autre, le champ se plante au bout de sa
		// saison le plus proche, pour ne jamais planter une saison à une date qui n'est pas la sienne
		const year = date.slice(0, 4);
		const day = (thursday.slice(0, 4) === year) ? thursday : ((thursday > date) ? year +'-12-31' : year +'-01-01');

		if(day !== this.day || season !== this.season) {

			this.day = day;
			this.steps = (season === this.season) ? [] : [() => this.remount(season)];

			this.steps.push(() => {
				this.plant(season, day);
				this.tint(day, path);
				this.face(camera);
			});

		}

		do {
			this.steps.shift()?.();
		} while(still && this.steps.length > 0);

	}

	/**
	 * Le jeudi de la semaine du jour `date`, en 'AAAA-MM-JJ', par le calendrier `stage` du socle (`sceneCreateStage()`) : le
	 * champ s'y plante, et la récolte de la semaine y arrive au tas (`TownHarvest`).
	 */
	static getThursday(stage, date) {

		const { year, week } = stage.week(date);

		return MapScene.addDays(stage.monday(year, week), TownField.THURSDAY);

	}

	/**
	 * Plante d'un coup le champ de la saison `season` au jour `day`, en montant d'abord la saison quand elle change.
	 */
	plant(season, day) {

		this.remount(season);

		if(this.field === null) {
			return;
		}

		this.field.crops.render(day, null, null, false, null);

	}

	/**
	 * Teint le décor du champ planté au jour `day`, son chemin à la couleur `path` (`show()`). Le compte des triangles
	 * (`peak()`) plante sans teindre : la teinte ne change aucune géométrie.
	 */
	tint(day, path) {

		if(this.field === null) {
			return;
		}

		this.field.decor.season(day, path);
		this.field.decor.glide(0);

	}

	/**
	 * Monte la saison `season` si elle change.
	 */
	remount(season) {

		if(season !== this.season) {
			this.unmount();
			this.mount(season);
		}

	}

	face(camera) {
		this.field?.crops.face(camera);
	}

	/**
	 * Monte le champ de la saison : son plan s'il en a un, le champ dessiné sans aucun plan. Avec des plans, une saison sans
	 * parcelle tracée laisse sa place vide.
	 */
	mount(season) {

		const THREE = this.THREE;

		this.season = season;

		const real = this.plans.get(season) ?? null;

		if(real === null && this.champ === null) {
			return;
		}

		const { plan, geometry } = ScenePlanGeometry.straighten(real ?? TownField.getDrawnPlan(season, this.champ.anchors, date => {
			const { year, week } = this.socle.stage.week(date);
			return year +'-W'+ String(week).padStart(2, '0');
		}));

		// Le champ vit dans le repère de son plan (inner), réduit et posé à l'ouest du bourg (holder)
		const holder = new THREE.Group();
		const inner = new THREE.Group();

		holder.add(inner);
		this.root.add(holder);

		this.inner = inner;

		this.field = new MapSceneField({
			socle: this.socle,
			plan, geometry,
			parent: inner,
			gradientMap: this.gradientMap,
			wind: this.wind,
			soil: this.soil,
			soilGreenhouse: this.soilGreenhouse,
			shelter: () => {

				const held = { film: this.film, meshes: [], pieces: [], rectangle: null };
				this.shelters.push(held);

				return held;

			},
			arches: this.arches,
			spacing: this.frame.spacing,
			light: this.frame.light,
			diameterLabel: null,
			changed: () => {},
			crew: false
		});

		if(real === null) {
			this.mountDrawn(holder, inner);
			return;
		}

		holder.scale.setScalar(this.frame.scale);
		holder.position.set(this.outline.position.x, 0, this.outline.position.z);

	}

	/**
	 * Pose le champ dessiné en `PLACE`, à sa taille et sans tourner, sans chemin. Le modèle se pose sur `holder`,
	 * pas dans `inner` : `inner` est relevé pour asseoir les plants sur les planches, et le modèle garde sa hauteur, son sol
	 * clair juste au-dessus de la prairie. Le modèle porte la terre et les planches : celle de `MapSceneField` se retire.
	 */
	mountDrawn(holder, inner) {

		const THREE = this.THREE;

		for(const part of TownField.getDrawnParts(THREE, this.champ)) {
			const mesh = new THREE.Mesh(part.geometry, this.material(part.color));
			mesh.receiveShadow = true;
			holder.add(mesh);
			this.pieces.push(mesh);
		}

		const soil = new THREE.Box3();

		this.field.pieces.forEach(piece => {
			soil.expandByObject(piece);
			piece.visible = false;
		});

		const [, top] = this.champ.anchors[TownField.BED +'1'];
		inner.position.y = top - soil.max.y;

		holder.position.set(TownField.PLACE[0], 0, TownField.PLACE[1]);

	}

	/**
	 * L'axe de la route du champ, en z du bourg, à l'abscisse `x`, son onde comprise (`getWave()`). Dans le champ, à l'ouest
	 * de son arrivée (`getRoute()`), elle file à la hauteur `MIDDLE`. Plus à l'est, la route ne passe qu'une fois à chaque
	 * abscisse jusqu'à sa descente.
	 */
	static getRoadZ(x) {

		const { radius, lines: [[, corner]] } = TownRoads.PARTS.field;
		const road = TownMotion.round([...TownField.getRoute(), corner], radius);

		const crossing = road.findIndex(([along]) => along >= x);

		if(crossing === 0) {
			return TownField.MIDDLE + TownField.getWave(x);
		}

		const [[x1, z1], [x2, z2]] = [road[crossing - 1], road[crossing]];

		return z1 + (z2 - z1) * (x - x1) / (x2 - x1) + TownField.getWave(x);

	}

	/**
	 * La cour du hangar (`HANGAR`) : `lane`, l'axe de la desserte, du pied de sa porte à l'axe de la route, qu'elle rejoint
	 * d'équerre avec l'onde de la maquette, `squares`, ses placettes de `YARD` en `[x, z, rayon, tirage]` du bourg, et
	 * `pile`, le pied du tas de la récolte (`TownHarvest.PILE`). Elle ne dépend d'aucun plan : la scène la lit au
	 * chargement, où la camionnette, celui qui charge et les pousseurs planifient leurs trajets autour d'elle, et où sa
	 * terre se peint avec celle du bourg (`getEarth()`).
	 */
	static getYard() {

		const [doorX, doorZ] = TownField.getHangarDoor(TownField.HANGARS);
		const roadZ = TownField.getRoadZ(doorX);

		return {
			lane: [[doorX, doorZ - 1], [doorX + .8, (doorZ + roadZ) / 2], [doorX, roadZ]],
			squares: TownField.YARD.squares.map(([x, z, reach, draw]) => [doorX + x, doorZ + z, reach, draw]),
			pile: TownHarvest.PILE
		};

	}

	/**
	 * La terre du champ, que la scène peint avec celle du bourg au chargement (`TownRoads.getSoil()`), pour tout l'exercice :
	 * ses allées (`alley`), chacune avec sa placette sur la route (`square`), la route, qui le traverse entre ses deux bandes
	 * depuis l'ouest de ses zones (`west`, `road`), passe devant le hangar et descend au plateau (`getRoad()`, `descent`),
	 * sur lequel elle entre par l'ouest, au nord du palais, comme dans la maquette (POC plan.js:739, 778), puis la cour du
	 * hangar (`getYard()`), sa desserte (`lane`) et ses placettes (`yard`), enfin la sortie du tracteur, de sa raquette à la
	 * rue du nord et autour de la pile de la concession (`fetch`). Sans zone, la route part de son arrivée (`getRoute()`). `outline` est l'enveloppe de l'exercice
	 * (`getOutline()`). Sans `outline`, il ne reste que les tronçons de pré du tracteur de la ferme si le bourg montre le
	 * champ dessiné, `drawnField` : un plan sans parcelle tracée n'a pas de tracteur. Rend `{ name, shapes }` par chemin et
	 * par placette, ses pièces au format de `TownRoads.getShapes()` : un chemin a un quadrilatère par pas de son tracé, entre
	 * ses deux bords qui respirent (`TownRoads.getRibbon()`), une placette son contour (`getSquare()`).
	 */
	static getEarth(outline, drawnField) {

		// Le mois d'un équipement, le tracteur coupe le pré vers la rue du nord, puis contourne la pile de la concession : ces
		// tronçons ont leur terre, tracée sur ses virages. Celle du biais a la largeur du ruban de la ferme : elle entoure la
		// pile d'un ilot d'herbe, dont le socle d'une pile large déborde côté est. La terre s'arrête ici, hors de `TownRoads.PARTS`, dont la forêt lit les emprises
		// (`TownTrees.getFootprints()`)
		const stretch = ({ points, radius }, half, from, to) => ({ name: 'fetch', shapes: TownRoads.getShapes([{ shape: 'band', points: TownMotion.round(points.slice(from, to), radius), half }]) });

		// Sans plan, il repart aussi par le pré vers son garage, sur le ruban de la ferme, qui longe le champ dessiné sans y entrer
		if(outline === null) {
			const { fetch: drawn } = TownVehicles.ROUTES.tractor.drawn;
			return drawnField ? [stretch(drawn, TownRoads.PARTS.farm.half, 0, 3), stretch(drawn, TownRoads.PARTS.farm.half, 2, 6), stretch(drawn, TownRoads.PARTS.farm.half, 5)] : [];
		}

		const ribbon = (name, points, width, options) => {
			const sides = TownRoads.getRibbon(points, width, options);
			return { name, shapes: sides.slice(1).map(([left, right], index) => ({ points: [sides[index][0], left, right, sides[index][1]] })) };
		};

		const square = (name, [x, z], reach, draw) => ({ name, shapes: [{ points: TownField.getSquare([x, z], reach, draw) }] });

		const { widths, squares } = TownField.ALLEYS;
		const earth = [];

		// Les graines de la maquette : chaque allée respire et s'aplatit d'après son abscisse et sa bande
		for(const alley of outline.alleys) {
			const points = TownField.getAlley(alley);
			earth.push(ribbon('alley', points, widths[alley.rank], { seed: alley.x + alley.band }));
			earth.push(square('square', points[0], squares[alley.rank], alley.x * 1.3 + alley.band));
		}

		const road = TownField.getRoute();
		const [entry] = road;

		// Dans le champ, la route a son propre chemin, tracé de son arrivée vers l'ouest de ses zones : la largeur d'un chemin
		// respire depuis son premier point, si bien que celle de la route, de son arrivée au plateau, garde la phase qui porte
		// les files des brouettes et de la camionnette sans sortir de sa terre, et que les deux chemins, partis du même point
		// avec la même graine, y ont la même largeur, sans marche à leur jointure
		if(outline.west !== null && outline.west < entry[0]) {
			earth.push(ribbon('road', [entry, [outline.west, TownField.MIDDLE]], TownRoads.FIELD, { seed: TownField.SEEDS.road, offset: TownField.getWave }));
		}

		// La route se prolonge sur le plateau jusqu'au premier coin de sa terre, où celle de la rue prend sa suite
		const { radius, lines: [[, corner]] } = TownRoads.PARTS.field;
		earth.push(ribbon('descent', TownMotion.round([...road, corner], radius), TownRoads.FIELD, { seed: TownField.SEEDS.road, offset: TownField.getWave }));

		const { lane, squares: yard } = TownField.getYard();
		earth.push(ribbon('lane', lane, TownField.YARD.width, { seed: TownField.SEEDS.yard }));
		earth.push(...yard.map(([x, z, reach, draw]) => square('yard', [x, z], reach, draw)));
		earth.push(stretch(TownVehicles.ROUTES.tractor.fetch, TownRoads.WIDTH / 2, 0, 3));
		earth.push(stretch(TownVehicles.ROUTES.tractor.fetch, TownRoads.PARTS.farm.half, 2, 6));

		return earth;

	}

	/**
	 * Ce contre quoi la terre bute, au format de `TownRoads.getShapes()` (`TownRoads.getSoil()`) : avec un plan
	 * (`outline`), l'emprise du hangar (`getHangarCorners()`) et chaque zone de chaque saison (`areas`), sans plan, l'emprise
	 * du champ dessiné, `fieldBox` (`getDrawnBox()`), quand le bourg le montre.
	 */
	static getWalls(outline, fieldBox) {

		const walls = [];

		if(outline !== null) {
			const corners = TownField.getHangarCorners(TownField.HANGARS).filter(([, y]) => y === 0);
			walls.push({ points: [corners[0], corners[2], corners[3], corners[1]].map(([x, , z]) => [x, z]) });
			walls.push(...outline.areas.map(points => ({ points })));
		}

		if(fieldBox !== null) {
			const [west, north, east, south] = fieldBox;
			walls.push({ points: [[west, north], [east, north], [east, south], [west, south]] });
		}

		return walls;

	}

	/**
	 * Le contour d'une placette de terre de la maquette, `[x, z]` du bourg, centrée en `[x, z]`, de rayon `reach`, aplatie et
	 * tournée de `draw` : neuf côtés, ceux du cylindre de la maquette (POC `place()`).
	 */
	static getSquare([x, z], reach, draw) {

		const flat = .78 + .2 * Math.sin(draw);

		return Array.from({ length: 9 }, (_, index) => {

			const angle = index / 9 * 2 * Math.PI;
			const [alongX, alongZ] = [reach * Math.sin(angle), reach * Math.cos(angle) * flat];

			return [x + alongX * Math.cos(draw) + alongZ * Math.sin(draw), z - alongX * Math.sin(draw) + alongZ * Math.cos(draw)];

		});

	}

	/**
	 * Le hangar du bourg, à sa place. Sa cour se peint avec la terre du bourg (`getEarth()`).
	 */
	buildHangar(sceneBuildModel, pair) {

		const THREE = this.THREE;
		const group = new THREE.Group();

		const model = this.buildModel(sceneBuildModel, pair, TownField.HANGAR.model, TownField.HANGAR.scale);
		model.position.set(TownField.HANGAR.at[0], 0, TownField.HANGAR.at[1]);
		group.add(model);
		this.walls.add(model);

		// Un vantail ouvert glisse de l'écart entre le bord ouest du droit et celui du gauche, dans le repère du modèle
		const [left, right] = TownField.LEAVES.map(name => Math.min(...model.children.filter(mesh => mesh.name === name).map(mesh => {
			mesh.geometry.computeBoundingBox();
			return mesh.geometry.boundingBox.min.x;
		})));

		this.leaves = model.children.filter(mesh => TownField.LEAVES.includes(mesh.name));
		this.backs = model.children.filter(mesh => mesh.name === TownField.BACK);
		this.slide = right - left;
		this.door = TownField.getHangarDoor(pair.index.models);

		return group;

	}

	/**
	 * Le pied de la porte du hangar (`HANGAR`), `[x, z]` du bourg, lu sur l'ancre `porte` du modèle dont `models` est
	 * l'index, celui de la paire commune ou `HANGARS`.
	 */
	static getHangarDoor(models) {

		const [doorX, , doorZ] = models[TownField.HANGAR.model].anchors.porte;

		return TownPeople.getPoint(TownField.HANGAR, [doorX, doorZ]);

	}

	/**
	 * Les huit coins du hangar (`HANGAR`), `[x, y, z]` du bourg, lus sur la boite du modèle comme sa porte
	 * (`getHangarDoor()`).
	 */
	static getHangarCorners(models) {

		const [[west, , north], [east, top, south]] = models[TownField.HANGAR.model].box;
		const hangar = TownField.HANGAR;

		return [west, east].flatMap(x => [north, south].flatMap(z => {
			const [cornerX, cornerZ] = TownPeople.getPoint(hangar, [x, z]);
			return [0, top].map(y => [cornerX, y * hangar.scale, cornerZ]);
		}));

	}

	/**
	 * Le modèle `model` de la paire commune, à l'échelle `scale`, sur les matières des murs du bourg.
	 */
	buildModel(sceneBuildModel, pair, model, scale) {

		const group = new this.THREE.Group();
		group.scale.setScalar(scale);

		for(const part of sceneBuildModel(this.THREE, pair, model).parts) {

			const mesh = new this.THREE.Mesh(part.geometry, this.walls.wall(part.color));
			mesh.castShadow = true;
			mesh.receiveShadow = true;

			// Une pièce nommée se retrouve à son nom : les vantaux du hangar coulissent
			if(part.name !== undefined) {
				mesh.name = part.name;
			}

			group.add(mesh);

		}

		return group;

	}

	/**
	 * Ce que le clic de la scène lit : les bâches des abris de la saison montée qui se voient. Un plan sans abri, ou sans
	 * plan, n'en a aucune.
	 */
	getTargets() {
		return this.shelters.flatMap(held => held.meshes).filter(mesh => mesh.visible);
	}

	/**
	 * Arme l'embuage des bâches, que l'image suivante date. Sous `prefers-reduced-motion`, rien ne s'arme.
	 */
	fog() {

		if(this.moving) {
			this.armed = true;
		}

	}

	/**
	 * La course des vantaux du hangar vers l'ouverture ou la fermeture pendant `delta` secondes, d'après la distance de
	 * l'œil de `camera`, dans le repère du bourg, au pied de la porte (`APPROACH`). Sans hangar, rien.
	 */
	approach({ position: eye }, delta) {

		if(this.hangar === null) {
			return;
		}

		const [doorX, doorZ] = this.door;
		const [near, far] = TownField.APPROACH;
		const distance = Math.hypot(eye.x - doorX, eye.y, eye.z - doorZ);

		if(distance < near) {
			this.near = true;
		} else if(distance > far) {
			this.near = false;
		}

		const step = this.moving ? delta / TownField.SWING : 1;

		this.swing = this.near ? Math.min(1, this.swing + step) : Math.max(0, this.swing - step);

	}

	/**
	 * À chaque image, `now` en millisecondes : l'embuage des bâches, le vent, le décor du champ, et les vantaux
	 * du hangar, ouverts de `opening`, de 0 à 1, ce que demandent les véhicules (`TownVehicles.getHangarOpening()`), ou
	 * de ce que leur donne l'œil de `camera` à l'approche de la porte, sur les `delta` secondes depuis l'image d'avant
	 * (`approach()`), la plus grande des deux. Entrouverts, ils découvrent le dedans du hangar (`BACK`).
	 */
	update(now, opening, camera, delta) {

		this.approach(camera, delta);

		const open = Math.max(opening, TownMotion.ease(this.swing, TownMotion.RAMP));

		for(const leaf of this.leaves) {
			leaf.position.x = -this.slide * open;
		}

		for(const back of this.backs) {
			back.visible = (open === 0);
		}

		this.wind.value = now / 1000 * TownField.WIND_PACE;

		const seconds = now / 1000;
		const [length, rise, fall] = TownField.FOG_TIMES;

		// Un clic pendant que les bâches s'embuent ne relance pas l'embuage. Elles partagent une matière, et s'embuent ensemble
		if(this.armed && seconds - this.fogged > length) {
			this.fogged = seconds;
		}

		this.armed = false;
		this.film.opacity = TownField.FILM[1] + (TownField.FOG - TownField.FILM[1]) * TownAnimals.bump(seconds - this.fogged, length, rise, fall);

		if(this.field !== null) {
			this.field.decor.animate(now);
		}

	}

	unmount() {

		this.field?.dispose();
		this.field = null;
		this.inner = null;
		this.shelters = [];

		this.pieces.forEach(piece => piece.geometry.dispose());
		this.pieces = [];

		this.root.clear();

		if(this.hangar !== null) {
			this.root.add(this.hangar);
		}

		this.season = null;

	}

	dispose() {

		this.unmount();
		this.root.clear();

		this.hangar?.traverse(object => {
			if(object.isMesh) {
				object.geometry.dispose();
			}
		});

		[this.soil, this.soilGreenhouse, this.film, this.arches].forEach(material => material.dispose());

		this.root.removeFromParent();

	}

}

/**
 * La récolte de la structure, du champ aux clients : chaque semaine de récolte de son plan pose une brouette de caisses
 * au tas, rangé dans le hangar derrière sa porte, d'où la camionnette les emporte à l'étal des clients
 * (`TownVehicles.getCycle()`). Elle en emporte une par tranche de `EUROS` vendus, ce que le tas peut donner, `MOST` au
 * plus. Celui qui la charge (`TownPeople.LOADER`) les lui porte, à la main ou dans sa brouette
 * (`TownPeople.getLoading()`) ; à l'étal, elles se posent une à une, puis partent avec les clients jusqu'à la fin du mois
 * suivant.
 *
 * Tout est une fonction du temps, comme les véhicules : les calculs se jouent sans three, qui n'arrive qu'au montage.
 */
class TownHarvest {

	// Les caisses d'une brouette, posées au tas chaque semaine de récolte (FLX-73), puis le plus du tas, d'un chargement et
	// de l'étal, et ce qu'il faut vendre, en euros, pour une caisse emportée
	static BARROW = 9;
	static MOST = 24;
	static EUROS = 4000;

	// Le tas, `[x, z]` de son milieu, dans le hangar derrière l'est de sa porte, où la camionnette n'entre pas (FLX-64) :
	// à l'est de là où celui qui charge prend ses piles (`TownPeople.DOCK`), et hors de ce que la remorque fait glisser par
	// la porte (`TownVehicles.SITES`)
	static PILE = [-78.11, -13.83];

	// Les caisses de l'étal, en largeur, en profondeur et en hauteur
	static LAYOUT = [3, 2, 4];

	// Celles du tas, en largeur, en hauteur et en profondeur : il se monte et se défait par tranches de huit, chacune deux
	// colonnes de quatre, la plus proche de la porte d'abord défaite. Une pile portée à la main (`TownPeople.HAND_PILE`) en
	// retire une colonne
	static PILE_LAYOUT = [2, 4, 3];

	// Le pas d'une caisse à sa voisine, rapporté à sa taille : deux faces jointives scintilleraient, et le tas se lirait comme
	// un seul bloc
	static GAP = 1.04;

	/**
	 * `deposits` sont les instants, en secondes de l'exercice, où la récolte d'une semaine arrive au tas
	 * (`getDeposits()`), `sales` les ventes (`TownSales`), `monthLength` la durée d'un mois, en secondes, et `weeks`
	 * les semaines de récolte où les pousseurs vont aux planches (`TownField.getHarvestedBeds()`), null sans plan. Sans
	 * plan, `picking` dit, mois par mois, si le champ dessiné est en récolte (`TownField.getPicking()`), que suivent
	 * ses équipiers ; null avec un plan.
	 */
	constructor(deposits, sales, monthLength, weeks = null, picking = null) {

		this.deposits = deposits;
		this.weeks = weeks;
		this.picking = picking;
		this.sales = sales;
		this.monthLength = monthLength;

		// Les chargements de la camionnette et l'étal, `[x, z]` (`plan()`), le tas, `[instant, caisses]` à chaque
		// changement (`getLevels()`), puis les caisses une fois montées (`mount()`)
		this.loads = [];
		this.stall = null;
		this.levels = [];
		this.root = null;
		this.meshes = null;

	}

	/**
	 * Les instants où la récolte d'une semaine arrive au tas : un par semaine de récolte des cultures des plans `plans`, comptée une
	 * fois, au jeudi de la semaine (`TownField.getThursday()`), si ce jeudi tombe dans l'exercice, dont `months` sont les
	 * mois, en 'AAAA-MM'. `stage` est le calendrier du socle.
	 */
	static getDeposits(plans, months, stage, monthLength) {

		// Une culture sans récolte n'a pas de semaines
		const weeks = new Set(plans.flatMap(({ series }) => series.flatMap(({ cultivations }) => cultivations.flatMap(({ harvestWeeks }) => harvestWeeks ?? []))));

		return [...weeks]
			.map(text => TownField.getThursday(stage, stage.monday(Number(text.slice(0, 4)), Number(text.slice(6)))))
			.filter(thursday => months.includes(thursday.slice(0, 7)))
			.map(thursday => {
				const days = new Date(Date.UTC(Number(thursday.slice(0, 4)), Number(thursday.slice(5, 7)), 0)).getUTCDate();
				return (months.indexOf(thursday.slice(0, 7)) + (Number(thursday.slice(8)) - .5) / days) * monthLength;
			})
			.sort((first, second) => first - second);

	}

	/**
	 * Les caisses que la camionnette emporte au chargement du mois `month`, `taken` étant celles qu'elle a déjà emportées,
	 * prises au tas aux instants de `takes`, `[instant, caisses]` : ce que les ventes des mois d'avant demandent, une par
	 * `EUROS`, et ce que le tas montre au début du mois (`getLevels()`), `TownPeople.HAND_MOST` au plus. Un mois de ventes
	 * qui ne fait pas une caisse reste dû au suivant, et ce que le tas ne porte pas ou qui passe ce plafond aussi.
	 */
	getTake(month, taken, takes = []) {

		const sold = (month === 0) ? 0 : this.sales.summary('products', month - 1).total;
		const due = Math.floor(sold / TownHarvest.EUROS) - taken;
		const pile = this.getLevels(takes, month * this.monthLength).at(-1)?.[1] ?? 0;

		return Math.max(0, Math.min(due, pile, TownPeople.HAND_MOST));

	}

	/**
	 * Les chargements de la camionnette `van` (`TownVehicles.plan()`) : leur début, leurs caisses, les instants où celui
	 * qui charge les prend au tas (`TownPeople.getLoading()`) et l'arrivée à l'étal, à la fin de son retour
	 * (`TownVehicles.RUNS`), puis leur déchargement par le second vendeur (`TownPeople.getUnloading()`) et `stows`, les
	 * instants où une de ses poses monte l'étal. L'étal est l'ancre `depose` des clients, où se posent les caisses livrées :
	 * `anchors` rend les ancres d'un modèle du bourg, et sans elle, l'étal reste null.
	 */
	plan(van, anchors) {

		const market = TownPeople.getMarket(anchors);

		this.stall = (market === null) ? null : market.depose;

		// Sans le modèle des clients, il n'y a ni étal ni vendeur : les caisses se posent toutes à l'arrivée
		this.loads = van.openings.map(([start], index) => {

			const crates = van.crates[index];
			const arrival = (van.departures[index] + 2 + TownVehicles.RUNS.at(-1).at(-1)[1]) * this.monthLength;
			const unloading = (market === null) ? null : TownPeople.getUnloading(market, arrival, crates, van.open);

			return {
				start,
				crates,
				taken: TownPeople.getLoading(start, crates, van.open).taken,
				arrival,
				unloading,
				stows: unloading?.stows ?? [arrival]
			};

		});

		van.unloads = this.loads.filter(({ unloading }) => unloading !== null).map(({ arrival, unloading: { end } }) => [arrival, end]);

		this.levels = this.getLevels(this.loads.flatMap(({ taken }) => taken));

	}

	/**
	 * Le tas à chaque changement avant `until`, `[instant, caisses]` : chaque brouette des pousseurs (`deposits`) y ajoute
	 * ses caisses jusqu'à `MOST`, chaque prise de `takes`, `[instant, caisses]`, en retire les siennes. Ce qui passe `MOST`
	 * ne s'y pose pas : le tas montre ainsi chaque prise, et la camionnette n'emporte que ce qu'il montre (`getTake()`).
	 */
	getLevels(takes, until = Infinity) {

		const changes = [
			...this.deposits.map(deposit => [deposit, TownHarvest.BARROW]),
			...takes.map(([at, count]) => [at, -count])
		].filter(([at]) => at < until).sort(([first], [second]) => first - second);

		let pile = 0;

		return changes.map(([at, count]) => {
			pile = Math.min(TownHarvest.MOST, pile + count);
			return [at, pile];
		});

	}

	/**
	 * Le tas et l'étal à l'instant `time` : `{ pile, stall }`, leurs caisses. Rien ne se retient d'une image à l'autre : un
	 * mois sauté ou un retour en arrière redonnent le compte de leur instant.
	 */
	getState(time) {

		let stall = 0;

		for(const load of this.loads) {

			if(load.start > time) {
				break;
			}

			// L'étal monte de sa part des caisses à chaque pose, puis se vide de la dernière à la fin du mois qui suit la
			// dernière pose : un déchargement commencé en fin de mois finit le mois suivant, et l'étal garde un mois entier
			// pour se vider
			const placed = load.stows.filter(stow => stow <= time).length;
			const filled = load.stows.at(-1);
			const end = (Math.ceil(filled / this.monthLength) + 1) * this.monthLength;

			if(placed === 0) {
				continue;
			}

			const left = Math.ceil(load.crates * Math.max(0, end - time) / (end - filled));

			stall = (placed < load.stows.length) ? Math.ceil(load.crates * placed / load.stows.length) : left;

		}

		const level = this.levels.findLast(([at]) => at <= time);

		return { pile: (level === undefined) ? 0 : level[1], stall };

	}

	// La place de la caisse `index` de l'étal posé en `[x, z]`, `[x, y, z]`, pour des caisses de `size`, `[x, y, z]`
	static getSpot([x, z], [width, height, depth], index) {

		const [across, deep] = TownHarvest.LAYOUT;

		return [x + (index % across - 1) * width, Math.floor(index / (across * deep)) * height, z + (Math.floor(index / across) % deep - .5) * depth];

	}

	// La place de la caisse `index` du tas (`PILE`, `PILE_LAYOUT`), `[x, y, z]`, pour des caisses de `size`, `[x, y, z]` :
	// colonne par colonne, de la tranche du fond à celle de la porte, au nord
	static getPileSpot([width, height, depth], index) {

		const [across, up, deep] = TownHarvest.PILE_LAYOUT;
		const [x, z] = TownHarvest.PILE;
		const slice = Math.floor(index / (across * up));

		return [x + (Math.floor(index / up) % across - (across - 1) / 2) * width, index % up * height, z + ((deep - 1) / 2 - slice) * depth];

	}

	/**
	 * Monte les caisses depuis la paire commune, `pair`, et rend leur groupe : le tas et l'étal. Sans la caisse, rien ne se
	 * monte.
	 */
	mount(THREE, sceneBuildModel, pair, material) {

		const { models } = pair.index;

		this.root = new THREE.Group();

		if(Object.hasOwn(models, 'caisse') === false) {
			return this.root;
		}

		const [[minX, minY, minZ], [maxX, maxY, maxZ]] = models.caisse.box;
		const scale = TownVehicles.CRATE / (maxX - minX) * TownPeople.SCALE;
		const size = [maxX - minX, maxY - minY, maxZ - minZ].map(length => length * scale * TownHarvest.GAP);

		this.matrix = new THREE.Matrix4();
		this.position = new THREE.Vector3();
		this.rotation = new THREE.Quaternion();
		this.size = new THREE.Vector3().setScalar(scale);
		this.offset = new THREE.Vector3(-(minX + maxX) / 2 * scale, -minY * scale, -(minZ + maxZ) / 2 * scale);

		const parts = sceneBuildModel(THREE, pair, 'caisse').parts;
		const instanced = (count, spot) => parts.map(part => {

			const mesh = new THREE.InstancedMesh(part.geometry, material(part.color), count);
			mesh.castShadow = true;
			mesh.frustumCulled = false;
			mesh.count = 0;

			for(let index = 0; index < count; index++) {
				mesh.setMatrixAt(index, this.matrix.compose(this.position.set(...spot(index)).add(this.offset), this.rotation, this.size));
			}

			this.root.add(mesh);

			return mesh;

		});

		// L'étal est sur la terre du bourg, le tas sur le sol du hangar
		this.meshes = {
			pile: instanced(TownHarvest.MOST, index => TownHarvest.getPileSpot(size, index)),
			stall: instanced(TownHarvest.MOST, index => TownHarvest.getSpot(this.stall, size, index).map((value, axis) => (axis === 1) ? value + TownRoads.HEIGHT : value))
		};

		return this.root;

	}

	/**
	 * Pose les caisses du tas et de l'étal à l'instant `time` (`getState()`).
	 */
	update(time) {

		if(this.meshes === null) {
			return;
		}

		const { pile, stall } = this.getState(time);

		this.meshes.pile.forEach(mesh => mesh.count = pile);
		this.meshes.stall.forEach(mesh => mesh.count = stall);

	}

	dispose() {

		if(this.meshes !== null) {
			Object.values(this.meshes).flat().forEach(mesh => mesh.dispose());
		}

	}

}
