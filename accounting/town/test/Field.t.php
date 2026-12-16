<?php
namespace town;

/**
 * Le champ du bourg (`static/js/townField.js`, `TownField`), éprouvé sous node sur les fichiers servis, avec three, les
 * modèles cuits de la paire commune et le socle des cultures montés comme `SceneLoader.create()` les monte dans la
 * page : la pose à l'ouest du bourg (bord est du champ à x = -101, route du champ à z = 4) et la route qui descend au
 * plateau, le rangement en deux bandes et l'échelle, l'écart des pieds réglé sur le pic de triangles de l'exercice, un
 * élément du décor dessiné et le décor par défaut tiré sans écran, la saison suivante remontée
 * au 1er janvier, l'enveloppe de l'exercice et ce qu'elle tient du décor, le champ dessiné d'une charge sans plan, pris
 * dans la paire du bourg, le hangar avec un plan, sa desserte et les poules à son pied, et le retrait.
 *
 * Les plans sont écrits ici, au format de `\map\SceneLib::getByStructure()` : aucune base n'est lue. Le dessin d'un nom
 * de culture sans modèle demande un canevas, que le contexte simule.
 *
 * Lancement : dev/test package=town file=Field
 */
class FieldTest extends \Test {

	// La part de la largeur du cadre que prend le plateau (-71 à 81 en x) au départ de la maquette, mesurée dans Chrome le
	// 21/10 sur un canevas de 1422 × 812 (`window.__bourg.vue`, vue « depart »)
	private const float POC_SHARE = .366;

	// Les parts du canevas que couvrent les zones de la 7 rangée par `TownStall.getField()`, avec des ventes puis sans, sur
	// 1854 × 1083, relevées le 22/10 et arrondies à l'inférieur : l'arbre ne descend pas en dessous. Depuis R3, aucune fiche
	// n'est ouverte à l'arrivée et le socle du résultat recule à 12 m du plateau : le cadre prend le canevas entier et un bourg
	// plus large. Les valeurs d'avant R3 (c6c910f1b), avec une fiche de 336 px et le socle à 4 m, suivent chaque plancher

	// La bande qui va du bord gauche au bourg, au départ : .2441 et .2352 avant R3
	private const array START_BAND = ['full' => .2527, 'empty' => .2466];

	// Le canevas entier, au départ : .0646 et .0632 hors de la fiche avant R3. Depuis R4c, le cadre tient aussi la frise de
	// trésorerie et la clôture du socle du résultat, comme toute scène close : .0686 avec des ventes avant R4c. Depuis R13, le
	// départ se cadre par le recul et ce que vise la caméra, comme `cadrer()` de la maquette : .0680 et .0672 avant. Ce cadre
	// est plus serré que celui de la maquette, le plateau y prend .422 de la largeur contre .375, et le champ rangé par
	// `TownStall.getField()` sort du cadre par la gauche, comme avant R13, là où celui de la maquette y tient en entier. Le
	// plancher remontera avec le rangement du champ
	private const array START_FRAME = ['full' => .0649, 'empty' => .0641];

	// Le canevas entier, en vue d'ensemble : .0438 et .0486 hors de la fiche avant R3, sur un canevas que la fiche réduisait.
	// Depuis R4c, la frise de trésorerie et la clôture du socle comme au départ : .0319 avec des ventes avant R4c
	private const array OVERVIEW_FRAME = ['full' => .0305, 'empty' => .0325];

	public function testRealFieldIsPlacedWestOfTheBourg(): void {

		$result = $this->run('
			const field = create(TownField.getBands([plan({ hangar: true })]));
			field.show(mid(field, 5), decorPath, camera);

			emit({
				frame: field.frame,
				elements: field.field.decor.elements.map(e => e.kit),
				zones: field.outline.zones,
				head: TownField.EAST + (TownField.getHangarRow().west - TownField.BAND_ALLEY) * TownField.SCALE,
				crops: instances(field.field.crops.parent)
			});

			field.dispose();
		');

		$this->assertEquals(['scale' => .8, 'spacing' => 1, 'light' => FALSE], $result['frame'] ?? NULL, 'le champ prend l\'échelle de la maquette, et deux planches gardent leurs pieds pleins');
		$this->assertEquals(['hangar'], $result['elements'] ?? NULL, 'l\'élément du décor de la structure est dessiné');
		$this->assertEquals(round($result['head'] ?? 0, 6), round($result['zones'][2] ?? 0, 6), 'rangée, la zone prend la tête de l\'étagère du nord, à une allée à l\'ouest du hangar');
		$this->assertTrue(($result['zones'][3] ?? INF) < 4, 'au nord de la route du champ, en z = 4');
		$this->assertTrue(($result['crops'] ?? 0) > 0, 'la laitue de juin est plantée');

	}

	/**
	 * Le chemin du décor du champ prend la couleur que la saison passe à `show()`, à chaque jeudi planté, comme dans la scène
	 * du plan, où `MapSceneDecor.season()` la rapporte à son chemin d'été.
	 */
	public function testDecorPathFollowsTheSeason(): void {

		$result = $this->run('
			const field = create([plan({ hangar: true })]);
			const tinted = () => field.field.decor.seasonUniforms.decorPath.value.toArray().map(value => Math.round(value * 1e6) / 1e6);
			const ratio = path => { const summer = new THREE.Color(MapSceneDecor.PATH_SUMMER); return [path[0] / summer.r, path[1] / summer.g, path[2] / summer.b].map(value => Math.round(value * 1e6) / 1e6); };
			const winter = [.75, .7, .5];

			field.show(mid(field, 5), decorPath, camera);
			const june = tinted();

			field.show(mid(field, 0), winter, camera);
			const january = tinted();

			emit({ june, january, expected: [ratio(decorPath), ratio(winter)] });

			field.dispose();
		');

		$this->assertEquals($result['expected'][0] ?? NULL, $result['june'] ?? NULL, 'en juin, le chemin du décor a la couleur passée, celle de l\'été');
		$this->assertEquals($result['expected'][1] ?? NULL, $result['january'] ?? NULL, 'planté à un autre jeudi, il prend la nouvelle couleur passée');

	}

	/**
	 * La route du champ : de son arrivée à la hauteur `MIDDLE`, deux rayons de son coude avant sa descente (POC
	 * plan.js:739-745), vers l'est jusqu'à cette descente, `DESCENT` mètres avant le bord du plateau, au sud jusqu'à l'axe de
	 * la rue du sud, puis sur le plateau, dans des coudes d'au moins 12 m de rayon, large de 8 m, jusqu'au premier coin de la
	 * terre du plateau, où celle de la rue prend sa suite. Jusqu'au coude de sa descente, sa terre ondule autour de son
	 * axe (CHE-34), d'au plus 0,9 m, ce qui la tient hors des bandes du champ, à 6 m de l'axe (Q4 de R10e).
	 */
	public function testFieldRoadComesDownToThePlateau(): void {

		$result = $this->run('
			const field = create([plan({ hangar: true })]);
			field.show(mid(field, 5), decorPath, camera);
			field.root.updateMatrixWorld(true);

			const road = TownField.getRoute();

			// Le rayon du cercle qui passe par trois points voisins du tracé roulé, là où il tourne
			const rounded = TownMotion.round(road, TownRoads.PARTS.field.radius);
			const radii = rounded.slice(2).map(([x3, z3], index) => {
				const [[x1, z1], [x2, z2]] = [rounded[index], rounded[index + 1]];
				const cross = (x2 - x1) * (z3 - z1) - (z2 - z1) * (x3 - x1);
				return (Math.abs(cross) < 1e-6) ? Infinity : Math.hypot(x2 - x1, z2 - z1) * Math.hypot(x3 - x2, z3 - z2) * Math.hypot(x3 - x1, z3 - z1) / (2 * Math.abs(cross));
			});

			// La terre de la route, de son arrivée au plateau : sa largeur sur le plateau
			const descent = earth(field.outline, "descent");
			const widths = Array.from({ length: 37 }, (_, k) => -68 + k).map(x => Array.from({ length: 401 }, (_, k) => 26 + k * .05).filter(z => onEarth(descent, x, z)).length * .05);

			emit({
				road: road.map(point => point.map(value => Math.round(value * 100) / 100)),
				smallest: Math.min(...radii),
				width: widths.reduce((sum, width) => sum + width, 0) / widths.length,
				descentEast: Math.max(...corners(descent).map(([x]) => x)),
				// La route se lit sur le ruban de `TownRoads.PARTS.field` : le reculer de 10 m recule sa descente d\'autant
				moved: (() => {
					const [edge, end] = TownRoads.PARTS.field.ribbons[0];
					TownRoads.PARTS.field.ribbons[0] = [[edge[0] - 10, edge[1]], end];
					const road = TownField.getRoad([-120, 4]);
					TownRoads.PARTS.field.ribbons[0] = [edge, end];
					return road[1].map(value => Math.round(value * 100) / 100);
				})(),
				// L onde de la route, lue sur sa terre : chaque paire de bords que pose son ruban, de part et d autre d un de ses
				// points, a son milieu sur l onde de `getWave()`. Et sur l axe, d un bout à l autre
				wave: (() => {
					const middles = descent.map(({ points: [, [x1, z1], [x2, z2]] }) => [(x1 + x2) / 2, (z1 + z2) / 2]);
					const waving = middles.filter(([x]) => x > TownField.getRoute()[0][0] && x < TownField.getDescent() - TownRoads.PARTS.field.radius);
					const axis = Array.from({ length: 401 }, (_, k) => -110 + k * .1);
					return {
						points: waving.length,
						off: Math.max(...waving.map(([x, z]) => Math.abs(z - TownField.MIDDLE - TownField.getWave(x)))),
						widest: Math.max(...axis.map(x => Math.abs(TownField.getWave(x)))),
						still: Math.max(...axis.filter(x => x >= TownField.getDescent() - TownRoads.PARTS.field.radius).map(x => Math.abs(TownField.getWave(x)))),
						field: Math.max(...axis.filter(x => x < TownField.EAST - TownField.WAVE.fade).map(x => Math.abs(TownField.getWave(x)))),
						half: TownRoads.PARTS.field.half
					};
				})()
			});

			field.dispose();
		');

		[$from, $out, $down, $end] = $result['road'] ?? [[0, 0], [0, 0], [0, 0], [0, 0]];
		$wave = $result['wave'] ?? [];

		$this->assertEquals([-100.2, 4.0], array_map(floatval(...), $from), 'la route arrive à la hauteur MIDDLE, deux rayons de son coude avant sa descente');
		$this->assertEquals([-76.2, 4.0], array_map(floatval(...), $out), 'elle file vers l\'est jusqu\'à sa descente, 5,2 m avant le bord du plateau');
		$this->assertEquals([-76.2, 36.0], array_map(floatval(...), $down), 'elle descend jusqu\'à l\'axe de la rue du sud');
		$this->assertEquals([-31.0, 36.0], array_map(floatval(...), $end), 'et file sur le plateau jusqu\'au bout de son ruban');
		$this->assertTrue(($result['smallest'] ?? 0) >= 12 - .05, 'ses coudes ont au moins 12 m de rayon ('.round($result['smallest'] ?? 0, 2).' m)');
		$this->assertTrue(abs(($result['width'] ?? 0) - 8) <= .5, 'elle est large de 8 m en moyenne sur le plateau ('.round($result['width'] ?? 0, 2).' m)');
		$this->assertTrue(abs(($result['descentEast'] ?? 0) + 18) < .01, 'sa terre s\'arrête au premier coin de celle de la rue, qui prend sa suite ('.round($result['descentEast'] ?? 0, 2).')');
		$this->assertEquals([-86.2, 4.0], array_map(floatval(...), $result['moved'] ?? [0, 0]), 'la descente suit le ruban de TownRoads.PARTS.field, seule source de la route');

		$this->assertTrue(($wave['widest'] ?? 0) > .3 and ($wave['widest'] ?? INF) <= .9, 'elle ondule, d\'au plus 0,9 m ('.round($wave['widest'] ?? 0, 2).' m)');
		$this->assertTrue(($wave['still'] ?? INF) < 1e-9, 'sans écart dans le coude de sa descente, qui garde son rayon');
		$this->assertTrue(($wave['field'] ?? 0) > .3, 'et ondule encore dans le champ, à l\'ouest de son bord est ('.round($wave['field'] ?? 0, 2).' m)');
		$this->assertTrue(($wave['points'] ?? 0) > 5 and ($wave['off'] ?? INF) < 1e-4, 'sa terre suit l\'onde de TownField.getWave(), seule source de la courbe, sur ses '.($wave['points'] ?? 0).' points');
		$this->assertTrue(($wave['half'] ?? INF) + .9 < 6, 'sa terre, de '.round($wave['half'] ?? 0, 2).' m de part et d\'autre, et son onde restent en deçà des bandes, à 6 m de l\'axe');

	}

	/**
	 * La route du champ le traverse en droite ligne entre ses deux bandes, depuis `ROAD_START` à l'est du bord ouest de ses
	 * zones, comme dans la maquette (POC plan.js:732-739) : la boucle beige qui faisait le tour de l'ilot n'est plus tracée,
	 * et aucun chemin ne passe au nord ni au sud des zones.
	 */
	public function testFieldRoadCrossesTheFieldWithoutTheRing(): void {

		$result = $this->run('
			const measure = plans => {

				const outline = TownField.getOutline(plans);
				const [x0, z0, x1, z1] = outline.zones;
				const paths = TownField.getEarth(outline).filter(({ name }) => ["alley", "square", "road", "descent"].includes(name));
				const inField = corners(paths.flatMap(({ shapes }) => shapes)).filter(([x]) => x < TownField.EAST - 1);
				const road = corners(earth(outline, "road"));
				// La demi-largeur des deux rubans là où ils se joignent : la distance de l arrivée de la route, sur son onde, à leur
				// plus proche sommet, celui de leur première section, la suivante étant à `RIBBON_STEP` de là
				const [[entryX, entryZ]] = TownField.getRoute();
				const entryWave = entryZ + TownField.getWave(entryX);
				const across = points => Math.min(...points.map(([x, z]) => Math.hypot(x - entryX, z - entryWave)));

				return {
					west: outline.west,
					zonesWest: x0,
					alleysWest: Math.min(...outline.alleys.map(({ x }) => x)),
					roadWest: Math.min(...road.map(([x]) => x)),
					roadAcross: road.map(([, z]) => Math.abs(z - TownField.MIDDLE)).reduce((max, value) => Math.max(max, value), 0),
					// Le plus grand débord d un chemin au nord ou au sud de la boite des zones
					beyond: inField.map(([, z]) => Math.max(z0 - z, z - z1)).reduce((max, value) => Math.max(max, value), -Infinity),
					pieces: paths.length,
					alleys: outline.alleys.length,
					joint: Math.abs(across(road) - across(corners(earth(outline, "descent"))))
				};

			};

			// La zone du plan de test poussée de 10 m au nord, dans la bande nord : une colonne seule, une allée à chaque bout
			const north = plan();
			north.zones = north.zones.map(zone => ({ ...zone, coordinates: zone.coordinates.map(([lng, lat]) => [lng, lat + 10 / 110540]) }));

			emit({ plan: measure([plan()]), seven: measure(TownField.getBands([seven()])), north: measure([north]), start: TownField.ROAD_START, half: TownRoads.FIELD / 2, amplitude: TownField.WAVE.amplitude });
		');

		$this->assertEquals(3, $result['start'] ?? NULL, 'la route part 3 m à l\'est du bord ouest, comme dans la maquette (x0 + 12, x0 étant ce bord moins 9 m)');

		foreach(['plan', 'seven', 'north'] as $name) {

			$measured = $result[$name] ?? [];

			$this->assertEquals(round(min($measured['zonesWest'] ?? 0, $measured['alleysWest'] ?? INF) + ($result['start'] ?? 0), 6), round($measured['west'] ?? INF, 6), $name.' : la route part ROAD_START à l\'est du bord ouest des zones et des allées');
			$this->assertTrue(abs(($measured['roadWest'] ?? INF) - ($measured['west'] ?? 0)) < 1, $name.' : son ruban part de là ('.round($measured['roadWest'] ?? 0, 2).' contre '.round($measured['west'] ?? 0, 2).')');
			$this->assertTrue(($measured['roadAcross'] ?? INF) < ($result['half'] ?? 0) * 1.5 + ($result['amplitude'] ?? 0), $name.' : en droite ligne sur MIDDLE, dans son onde ('.round($measured['roadAcross'] ?? 0, 2).')');
			$this->assertTrue(($measured['beyond'] ?? INF) < 0, $name.' : aucun chemin ne fait le tour des zones ('.round($measured['beyond'] ?? 0, 2).' m au-delà)');
			$this->assertTrue(($measured['joint'] ?? INF) < .01, $name.' : sans marche où son ruban du champ rejoint celui de la descente ('.round($measured['joint'] ?? INF, 3).' m)');
			$this->assertEquals(2 * ($measured['alleys'] ?? 0) + 2, $measured['pieces'] ?? 0, $name.' : chaque allée, sa placette, puis la route dans le champ et jusqu\'au plateau');

		}

		$this->assertEquals(0, $result['plan']['alleys'] ?? -1, 'plan : sa zone unique est sur la route, sans bande, donc sans allée');
		$this->assertTrue(($result['north']['alleysWest'] ?? INF) < ($result['north']['zonesWest'] ?? -INF), 'north : son allée du bout ouest passe à l\'ouest de la zone, et la route part d\'elle');

	}

	/**
	 * Rangées par `getBands()`, les zones de la structure 7 ont deux allées par bande, comme dans la maquette (POC
	 * plan.js:629-640) : chacune passe entre deux colonnes sans entrer dans une zone, serpente depuis la route, va jusqu'à
	 * `short` mètres avant le bout de la plus profonde des zones qu'elle longe, et la plus à l'est de sa bande est la plus large.
	 */
	public function testAlleysWindBetweenTheColumns(): void {

		$result = $this->run('
			const G = ScenePlanGeometry;
			const plans = TownField.getBands([seven({ season: 2025 }), seven({ season: 2026, moved: 60, narrow: 50 })]);
			const outline = TownField.getOutline(plans);
			const { position } = outline;

			// Les zones de toutes les saisons, en `{ x, n }` du bourg avec n = -z, et leur bande
			const zones = plans.flatMap(plan => [...new ScenePlanGeometry(plan).zones.values()]).map(points => {
				const placed = points.map(q => ({ x: q.x * TownField.SCALE + position.x, n: q.n * TownField.SCALE - position.z }));
				const band = Math.sign(-placed.reduce((sum, q) => sum + q.n, 0) / placed.length - TownField.MIDDLE);
				return { placed, band, west: Math.min(...placed.map(q => q.x)), east: Math.max(...placed.map(q => q.x)), depth: Math.max(...placed.map(q => Math.abs(-q.n - TownField.MIDDLE))) };
			});

			const alleys = outline.alleys.map(alley => {

				const points = TownField.getAlley(alley);
				const mine = zones.filter(zone => zone.band === alley.band);
				const westOf = mine.filter(zone => zone.east < alley.x);
				const eastOf = mine.filter(zone => zone.west > alley.x);
				// Les colonnes qu il longe : de part et d autre, la zone la plus proche et, de proche en proche, toutes celles
				// de sa bande qui la recouvrent en x, une zone du fond pouvant en couvrir plusieurs de devant
				const column = near => {
					const found = [near];
					for(let grown = true; grown; ) {
						const more = mine.filter(zone => found.includes(zone) === false && found.some(other => zone.west <= other.east && zone.east >= other.west));
						found.push(...more);
						grown = more.length > 0;
					}
					return found;
				};
				const nearest = list => list.length === 0 ? [] : [list.reduce((best, zone) => (Math.abs(zone.east - alley.x) + Math.abs(zone.west - alley.x) < Math.abs(best.east - alley.x) + Math.abs(best.west - alley.x)) ? zone : best)];
				const beside = [...nearest(westOf), ...nearest(eastOf)].flatMap(column);

				return {
					band: alley.band,
					rank: alley.rank,
					between: westOf.length > 0 && eastOf.length > 0,
					crossed: points.filter(([x, z]) => mine.some(zone => G.inside({ x, n: -z }, zone.placed))).length,
					reach: Math.max(...points.map(([, z]) => Math.abs(z - TownField.MIDDLE))),
					deepest: Math.max(...beside.map(zone => zone.depth)),
					length: alley.length,
					// Le plus grand écart en x de son axe à son départ : elle serpente
					wind: Math.max(...points.map(([x]) => Math.abs(x - alley.x))),
					// L écart à `xAllee` de la maquette (POC plan.js:801), en z signé depuis la route, sur tous ses points sauf le premier,
					// posé sur l onde de la route
					poc: Math.max(...points.slice(1).map(([x, z]) => {
						const k = Math.min(1, Math.abs(z - TownField.MIDDLE) / 10);
						return Math.abs(x - (alley.x + 1.4 * Math.sin((z - TownField.MIDDLE) / 9 + alley.x * .7) * k * k * (3 - 2 * k)));
					})),
					start: points[0][1] - TownField.MIDDLE - TownField.getWave(alley.x),
					step: points.length > 2 ? Math.abs(points[2][1] - points[1][1]) : 0
				};

			});

			emit({ alleys, short: TownField.ALLEYS.short, step: TownField.ALLEYS.step, amplitude: TownField.ALLEYS.amplitude, widths: TownField.ALLEYS.widths, squares: TownField.ALLEYS.squares });
		');

		$alleys = $result['alleys'] ?? [];

		$this->assertEquals([-1 => 2, 1 => 2], array_count_values(array_map(fn($alley) => $alley['band'], $alleys)) + [-1 => 0, 1 => 0], 'deux allées par bande');
		$this->assertEquals([0, 1, 0, 1], array_map(fn($alley) => $alley['rank'], $alleys), 'la première de chaque bande est la plus à l\'est');
		$this->assertEquals([2.9, 2.2], $result['widths'] ?? [], 'de 2,9 m puis 2,2 m, comme dans la maquette');
		$this->assertEquals([3.2, 2.6], $result['squares'] ?? [], 'avec une placette de 3,2 m puis 2,6 m');

		foreach($alleys as $index => $alley) {

			$name = 'allée '.$index.' (bande '.$alley['band'].')';

			$this->assertTrue($alley['between'], $name.' : entre deux colonnes de zones');
			$this->assertEquals(0, $alley['crossed'], $name.' : sans entrer dans une zone');
			$this->assertEquals(0.0, round($alley['start'], 6), $name.' : part de la route, sur son onde');
			$this->assertEquals(round(max(20, $alley['deepest'] - ($result['short'] ?? 0)), 6), round($alley['length'], 6), $name.' : s\'arrête 3 m avant le bout des zones qu\'elle longe, à 20 m de la route au moins');
			$this->assertTrue($alley['reach'] <= $alley['length'] + 1e-9 and $alley['reach'] > $alley['length'] - ($result['step'] ?? 0), $name.' : et va jusque-là, au pas près ('.round($alley['reach'], 2).' sur '.round($alley['length'], 2).')');
			$this->assertTrue($alley['wind'] > ($result['amplitude'] ?? 0) / 2, $name.' : en serpentant ('.round($alley['wind'], 2).' m)');
			$this->assertTrue($alley['poc'] < 1e-9, $name.' : comme xAllee de la maquette, à '.$alley['poc'].' m près');
			$this->assertEquals(round($result['step'] ?? 0, 6), round($alley['step'], 6), $name.' : un point tous les step mètres');

		}

	}

	/**
	 * Faute de deux intervalles entre les colonnes d'une bande, ses allées vont au bout ouest puis au bout est, à une demi-allée
	 * de la colonne ; avec plus de deux intervalles, elles prennent ceux du tiers et des deux tiers depuis l'est. Deux zones
	 * qui se recouvrent en x, d'une saison à l'autre, font une seule colonne.
	 */
	public function testAlleysFallBackToTheBandEnds(): void {

		$result = $this->run('
			const rectangle = (west, east, band, depth) => {
				const [near, far] = [TownField.MIDDLE + band * 6, TownField.MIDDLE + band * depth];
				return [[west, near], [east, near], [east, far], [west, far]];
			};

			const pick = alleys => alleys.map(({ x, band, length, rank }) => [band, rank, Math.round(x * 100) / 100, Math.round(length * 100) / 100]);

			emit({
				side: TownField.BAND_ALLEY * TownField.SCALE / 2,
				short: TownField.ALLEYS.short,
				// Au nord une colonne seule ; au sud deux colonnes, dont la première faite de deux zones qui se recouvrent
				few: pick(TownField.getAlleys([
					rectangle(-200, -150, -1, 30),
					rectangle(-200, -170, 1, 20),
					rectangle(-185, -175, 1, 25),
					rectangle(-160, -130, 1, 40)
				])),
				// Au sud quatre colonnes de 20 m, de -290 à -130 : trois intervalles
				many: pick(TownField.getAlleys([
					rectangle(-290, -270, 1, 30),
					rectangle(-240, -220, 1, 30),
					rectangle(-200, -180, 1, 50),
					rectangle(-150, -130, 1, 30)
				])),
				// Une colonne de 15 m de profondeur : son allée garde 20 m, comme dans la maquette
				shallow: pick(TownField.getAlleys([rectangle(-200, -150, -1, 15)])),
				none: TownField.getAlleys([])
			});
		');

		$side = $result['side'] ?? 0;
		$short = $result['short'] ?? 0;
		// Le JSON rend -146 en entier et -146,5 en flottant : chaque nombre se compare en flottant
		$floats = fn(array $alleys) => array_map(fn($alley) => array_map(floatval(...), $alley), $alleys);

		$this->assertEquals($floats([
			[-1, 0, round(-150 + $side, 2), 30 - $short],
			[-1, 1, round(-200 - $side, 2), 30 - $short],
			[1, 0, -165.0, 40 - $short],
			[1, 1, round(-200 - $side, 2), 25 - $short]
		]), $floats($result['few'] ?? []), 'une colonne seule a ses deux bouts, deux colonnes leur intervalle puis le bout ouest');

		$this->assertEquals($floats([
			[1, 0, -165, 50 - $short],
			[1, 1, -255, 30 - $short]
		]), $floats($result['many'] ?? []), 'trois intervalles : celui du tiers puis celui des deux tiers depuis l\'est');

		$this->assertEquals($floats([[-1, 0, round(-150 + $side, 2), 20], [-1, 1, round(-200 - $side, 2), 20]]), $floats($result['shallow'] ?? []), 'une allée le long d\'une zone peu profonde garde 20 m');
		$this->assertEquals([], $result['none'] ?? NULL, 'sans zone, aucune allée');

	}

	/**
	 * Le bourg ne tire pas le décor par défaut (décidé le 2026-10-29) : il se pose sur la géographie réelle autour des
	 * parcelles, que les étagères ne gardent pas. Le plan sans décor adopté d'une structure qui n'a pas le sien n'en montre
	 * donc aucun, que le tirage du plan 3D aurait posé sur le même champ.
	 */
	public function testBourgDrawsNoDefaultDecor(): void {

		$result = $this->run('
			// Un plan sans décor adopté, tel que le plan 3D le lit pour une structure qui n a pas le sien
			const unadopted = { ...plan(), decorAdopted: false, decorReach: { center: plan().center, distance: 5000 } };
			const field = create([unadopted]);
			field.show(mid(field, 5), decorPath, camera);
			field.update(1000, 0, camera, 0);

			const elements = field.field.decor.elements.length;
			const paths = TownField.getEarth(field.outline).filter(({ name }) => ["road", "descent"].includes(name)).length;

			// Le mutant : le tirage que fait le plan 3D, sur le même champ
			field.field.byDefault(unadopted, { boards: [], sign: [], eye: { x: -60, y: 60, z: 60 } });
			const drawn = field.field.decor.elements.length;

			field.dispose();

			emit({ elements, drawn, paths, children: field.root.children.length });
		');

		$this->assertEquals(0, $result['elements'] ?? NULL, 'sans décor adopté, le bourg ne pose aucun élément');
		$this->assertTrue(($result['drawn'] ?? 0) > 0, 'le tirage du plan 3D en aurait posé : la mesure mord ('.($result['drawn'] ?? 0).')');
		$this->assertEquals(2, $result['paths'] ?? NULL, 'la route du champ se trace, dans le champ puis jusqu\'au plateau');
		$this->assertEquals(0, $result['children'] ?? NULL, 'le retrait vide le champ');

	}

	/**
	 * Le plan de test, quarante planches, reste loin du plafond arrêté : le plafond se baisse ici sous son pic, et c'est le
	 * réglage qui s'éprouve, pas le chiffre. Juste sous le pic des pieds pleins, les variantes légères suffisent et les pieds
	 * ne s'écartent pas ; sous celui des variantes, ils s'écartent.
	 */
	public function testSpacingKeepsThePeakUnderBudget(): void {

		$result = $this->run('
			// Le pic se compte comme une image le dessine, après sa mise à jour
			const peak = field => Math.max(...field.months.map((period, month) => {
				field.show(mid(field, month), decorPath, camera);
				field.update(1000, 0, camera, 0);
				return TownField.count(field.root);
			}));

			const loose = create([plan({ beds: 40, planted: 40 })]);
			const free = peak(loose);
			loose.dispose();

			TownField.BUDGET = free - 1;
			const lightened = create([plan({ beds: 40, planted: 40 })]);
			const light = { light: lightened.frame.light, spacing: lightened.frame.spacing, peak: peak(lightened) };
			lightened.dispose();

			// Sans marge, le compte refait au nouvel écart, qui ne retombe pas exactement sur son estimation, dépasserait le plafond
			TownField.BUDGET = Math.round(light.peak * 2 / 3);
			TownField.MARGIN = 1;

			const tight = create([plan({ beds: 40, planted: 40 })]);
			const fitted = { light: tight.frame.light, spacing: tight.frame.spacing, peak: peak(tight) };
			tight.dispose();

			// Le pic de la seconde saison compte autant que celui de la première
			const straddling = create([plan({ beds: 2, planted: 1 }), plan({ beds: 40, planted: 40, season: 2027 })], { months: ["2026-06", "2026-12", "2027-01", "2027-06"] });
			const straddled = straddling.frame.spacing;
			straddling.dispose();

			const budget = TownField.BUDGET;

			// Un plafond sous la terre, le décor et le véhicule seuls : aucun écart ne le tient
			TownField.BUDGET = 1000;
			const impossible = create([plan({ beds: 40, planted: 40 })]);
			const stuck = { spacing: impossible.frame.spacing, peak: peak(impossible) };
			impossible.dispose();

			emit({
				budget,
				stuck,
				free,
				light,
				fitted,
				straddled
			});
		');

		$this->assertTrue(($result['light']['light'] ?? FALSE) === TRUE and ($result['light']['spacing'] ?? 0) === 1, 'juste sous le pic des pieds pleins, les variantes légères se plantent sans écarter les pieds');
		$this->assertTrue(($result['light']['peak'] ?? PHP_INT_MAX) < ($result['free'] ?? 0) * .8, 'et allègent le pic de plus d\'un cinquième : '.($result['light']['peak'] ?? 0).' pour '.($result['free'] ?? 0));
		$this->assertTrue(($result['light']['peak'] ?? 0) > ($result['budget'] ?? 0), 'aux variantes légères et à l\'écart 1, le plan de test dépasse le plafond baissé');
		$this->assertTrue(($result['fitted']['light'] ?? FALSE) === TRUE and ($result['fitted']['spacing'] ?? 0) > 1, 'au-dessus du plafond, les pieds s\'écartent, aux variantes légères');
		$this->assertTrue(($result['fitted']['peak'] ?? PHP_INT_MAX) <= ($result['budget'] ?? 0), 'le pic de l\'exercice tient sous le plafond');
		$this->assertTrue(($result['fitted']['peak'] ?? 0) > ($result['budget'] ?? 0) * .5, 'sans écarter les pieds plus qu\'il ne faut');
		$this->assertTrue(is_finite($result['stuck']['spacing'] ?? INF) and ($result['stuck']['spacing'] ?? 0) > 1, 'un plan qui ne peut pas tenir arrête le réglage sur un écart fini');
		$this->assertTrue(($result['stuck']['peak'] ?? 0) > 1000, 'et reste au-dessus du plafond');
		$this->assertTrue(($result['straddled'] ?? 0) > 1, 'le plan chargé de la seconde saison écarte aussi les pieds');
	}

	/**
	 * Un pied du champ garde les proportions de son modèle, ligneux ou non, que le plafond écarte les pieds ou non : aucun
	 * modèle ne se déforme pour remplir sa planche. Le pied posé est son modèle tourné sur lui-même et mis à l'échelle d'un
	 * même facteur dans les deux axes au sol, si bien que les deux valeurs singulières de la partie au sol de sa matrice
	 * d'instance sont égales et que le rapport des axes de son emprise reste celui du modèle, quel que soit le cap tiré pour
	 * lui. Sa hauteur ne s'étire pas non plus : le rapport de sa hauteur à son emprise ne dépend que de sa planche et de son
	 * stade (`crop.size()`), pas de l'écart des pieds ni de la variante légère plantée à la place du modèle, si bien qu'un
	 * plafond serré, qui plante les variantes légères et écarte encore les pieds, ne pose dans chaque variante que des rapports
	 * déjà posés sans plafond.
	 */
	public function testPlantsKeepTheProportionsOfTheirModel(): void {

		$result = $this->run('
			// Pour chaque instance, le rapport de la plus grande à la plus petite valeur singulière de la partie au sol, x et z, de sa
			// matrice, et celui de sa hauteur, la colonne y que le cisaillement de pente ne touche pas, à son emprise. Les rapports
			// de hauteur se rangent par variante, sans doublon
			const shapes = field => {
				const matrix = new THREE.Matrix4();
				const ratios = [];
				const slender = {};
				for(const [key, { mesh }] of field.field.crops.pools) {
					const values = new Set();
					for(let index = 0; index < mesh.count; index++) {
						mesh.getMatrixAt(index, matrix);
						const e = matrix.elements;
						const q = Math.hypot((e[0] + e[10]) / 2, (e[2] - e[8]) / 2);
						const r = Math.hypot((e[0] - e[10]) / 2, (e[2] + e[8]) / 2);
						ratios.push((q + r) / Math.abs(q - r));
						values.add(Math.round(Math.hypot(e[4], e[5], e[6]) / (q + r) * 1e6) / 1e6);
					}
					slender[key] = [...values];
				}
				return { ratios, slender };
			};

			const planted = fqn => {
				const field = plan({ beds: 40, planted: 40 });
				field.series[0].cultivations[0].fqn = fqn;
				return field;
			};

			const shaped = (fqn, budget) => {
				TownField.BUDGET = budget;
				const field = create([planted(fqn)]);
				field.show(mid(field, 5), decorPath, camera);
				const out = { light: field.frame.light, spacing: field.frame.spacing, ...shapes(field) };
				field.dispose();
				return out;
			};

			const out = {};

			for(const fqn of ["laitue", "chou-fleur", "chicoree-frisee", "poireau", "tomate", "cassis"]) {
				TownField.BUDGET = Infinity;
				const counted = create([planted(fqn)]);
				const free = counted.peak();
				counted.dispose();
				// Une variante légère porte la moitié des triangles de son modèle au plus : le plafond serré se pose à 15 % du pic
				// plein, assez bas pour qu\'elle ne suffise pas et que les pieds s\'écartent encore de plus de deux fois
				out[fqn] = { woody: socle.species.woody(socle.species.get(fqn, fqn)), loose: shaped(fqn, Infinity), tight: shaped(fqn, Math.round(free * .15)) };
			}

			emit(out);
		');

		$range = fn(array $values) => ($values === []) ? 'aucun pied' : 'de '.round(min($values), 6).' à '.round(max($values), 6).' sur '.count($values).' instances';
		$round = fn(array $values) => ($values !== [] and max($values) < 1 + 1e-6);

		$this->assertTrue(($result['cassis']['woody'] ?? FALSE) === TRUE and ($result['laitue']['woody'] ?? TRUE) === FALSE, 'un ligneux et des pieds qui n\'en sont pas sont éprouvés');

		foreach(['laitue', 'chou-fleur', 'chicoree-frisee', 'poireau', 'tomate', 'cassis'] as $fqn) {

			$loose = $result[$fqn]['loose']['ratios'] ?? [];
			$tight = $result[$fqn]['tight']['ratios'] ?? [];

			$this->assertTrue($round($loose) and ($result[$fqn]['loose']['light'] ?? TRUE) === FALSE, $fqn.', sans plafond, plante son modèle plein et en garde les proportions : '.$range($loose));
			$this->assertTrue(($result[$fqn]['tight']['spacing'] ?? 0) > 2, $fqn.', le plafond serré écarte ses pieds de plus de deux fois : '.($result[$fqn]['tight']['spacing'] ?? 0));
			$this->assertTrue($round($tight), $fqn.', sous un plafond serré, les garde aussi : '.$range($tight));

			$stretched = [];
			foreach($result[$fqn]['tight']['slender'] ?? [] as $key => $values) {
				$known = $result[$fqn]['loose']['slender'][$key] ?? [];
				foreach($values as $value) {
					if(in_array($value, $known, TRUE) === FALSE) {
						$stretched[] = $key.' '.$value.' (sans plafond : '.implode(', ', $known).')';
					}
				}
			}

			$this->assertTrue(($result[$fqn]['tight']['slender'] ?? []) !== [], $fqn.', le plafond serré pose des pieds');
			$this->assertEquals([], $stretched, $fqn.', sous un plafond serré, la hauteur de ses pieds rapportée à leur emprise ne change pas');

		}

	}

	/**
	 * Au-dessus du plafond, le champ plante les variantes légères avant d'écarter les pieds : une planche garde ses pieds tant
	 * que les variantes suffisent. Les modèles et les fruits sont alors ceux de la cuisson légère, et seulement eux : un modèle
	 * sans variante (le chou-fleur) et un fruit sans forme légère restent pleins.
	 */
	public function testLightVariantsComeBeforeTheSpacing(): void {

		$result = $this->run('
			const planted = fqn => {
				const field = plan({ beds: 40, planted: 40 });
				field.series[0].cultivations[0].fqn = fqn;
				return field;
			};

			const mounted = (fqn, budget) => {
				TownField.BUDGET = budget;
				const field = create([planted(fqn)]);
				field.show(mid(field, 5), decorPath, camera);
				const crops = field.field.crops;
				const out = {
					light: field.frame.light,
					spacing: field.frame.spacing,
					peak: field.peak(),
					triangles: [...crops.models.values()].map(model => model.triangles),
					fruits: Object.fromEntries([...crops.fruitShapes].map(([name, geometry]) => [name, geometry.index ? geometry.index.count / 3 : geometry.attributes.position.count / 3]))
				};
				field.dispose();
				return out;
			};

			const out = {};
			for(const fqn of ["laitue", "poivron", "chou-fleur"]) {
				const full = mounted(fqn, Infinity);
				out[fqn] = { full, light: mounted(fqn, full.peak - 1) };
			}

			// La boite de chaque forme de fruit, pleine et légère : une forme légère se pose à la place de la pleine, aux mêmes
			// tailles et aux mêmes ancres
			const boxes = shapes => Object.fromEntries([...shapes].map(([name, geometry]) => {
				geometry.computeBoundingBox();
				return [name, [...geometry.boundingBox.min.toArray(), ...geometry.boundingBox.max.toArray()]];
			}));
			const triangles = shapes => Object.fromEntries([...shapes].map(([name, geometry]) => [name, (geometry.index ? geometry.index.count : geometry.attributes.position.count) / 3]));

			emit({
				out,
				baked: Object.fromEntries(["laitue", "laitue.leger", "poivron", "poivron.leger", "chou-fleur", "chou-fleur.leger"].map(slug => [slug, baked.index.models[slug]?.triangles ?? null])),
				boxes: { full: boxes(socle.fruit.shapes()), light: boxes(socle.fruit.shapes({ light: true })) },
				triangles: { full: triangles(socle.fruit.shapes()), light: triangles(socle.fruit.shapes({ light: true })) }
			});
		');

		$out = $result['out'] ?? [];
		$baked = $result['baked'] ?? [];

		$this->assertTrue(($baked['chou-fleur'] ?? NULL) !== NULL and array_key_exists('chou-fleur.leger', $baked) and $baked['chou-fleur.leger'] === NULL, 'le chou-fleur n\'a pas de variante légère dans la cuisson');

		$full = $result['boxes']['full'] ?? [];
		$light = $result['boxes']['light'] ?? [];
		$moved = [];
		foreach($full as $name => $box) {
			$gap = max(array_map(fn($a, $b) => abs($a - $b), $box, $light[$name] ?? array_fill(0, 6, INF)));
			if($gap > 1e-6) {
				$moved[] = $name.' ('.$gap.')';
			}
		}

		$this->assertTrue(count($full) > 5 and array_keys($full) === array_keys($light), 'les formes de fruits pleines et légères portent les mêmes noms');
		$this->assertEquals([], $moved, 'formes de fruits légères qui n\'ont pas la boite de leur forme pleine, et que la scène poserait à une autre taille : garder la boite dans LIGHT de fruit.js');

		// Les sept formes de LIGHT, et elles seules, changent, chacune à la moitié des triangles de sa pleine au plus : une forme
		// légère qui ne gagne rien prendrait sa place dans LIGHT sans libérer de pieds
		$lightened = [];
		$heavy = [];
		foreach($result['triangles']['full'] ?? [] as $name => $count) {
			$lighter = $result['triangles']['light'][$name] ?? $count;
			if($lighter !== $count) {
				$lightened[] = $name;
				if($lighter * 2 > $count) {
					$heavy[] = $name.' ('.$lighter.' triangles pour '.$count.')';
				}
			}
		}

		$this->assertEquals(['boule', 'courge', 'melon', 'pasteque', 'cloche', 'cylindre', 'fuseau'], $lightened, 'les formes de fruits qui changent sous light sont celles de LIGHT dans fruit.js : une forme de LIGHT qui ne change plus rien s\'allège ou sort de LIGHT et de cette liste, une forme ajoutée à LIGHT s\'ajoute à cette liste');
		$this->assertEquals([], $heavy, 'formes de fruits légères au-dessus de la moitié des triangles de leur forme pleine : alléger la forme dans LIGHT de fruit.js, ou la retirer de LIGHT');

		foreach(['laitue', 'poivron'] as $fqn) {

			$this->assertTrue(($out[$fqn]['full']['light'] ?? TRUE) === FALSE and ($out[$fqn]['full']['spacing'] ?? 0) === 1, $fqn.', sans plafond, plante ses pieds pleins à l\'écart 1');
			$this->assertEquals([$baked[$fqn] ?? NULL], array_values(array_unique($out[$fqn]['full']['triangles'] ?? [])), $fqn.', sans plafond, plante son modèle plein');
			$this->assertTrue(($out[$fqn]['light']['light'] ?? FALSE) === TRUE and ($out[$fqn]['light']['spacing'] ?? 0) === 1, $fqn.', juste sous son pic plein, plante ses variantes légères sans écarter ses pieds');
			$this->assertEquals([$baked[$fqn.'.leger'] ?? NULL], array_values(array_unique($out[$fqn]['light']['triangles'] ?? [])), $fqn.', sous le plafond, plante sa variante légère');
			$this->assertTrue(($out[$fqn]['light']['peak'] ?? PHP_INT_MAX) < ($out[$fqn]['full']['peak'] ?? 0), $fqn.', ses variantes légères tiennent sous son pic plein');

		}

		$this->assertTrue(($out['poivron']['light']['fruits']['cloche'] ?? PHP_INT_MAX) * 2 <= ($out['poivron']['full']['fruits']['cloche'] ?? 0), 'le poivron allégé porte des cloches de moitié moins de triangles : '.($out['poivron']['light']['fruits']['cloche'] ?? 0).' pour '.($out['poivron']['full']['fruits']['cloche'] ?? 0));
		$this->assertEquals($out['poivron']['full']['fruits']['aubergine'] ?? NULL, $out['poivron']['light']['fruits']['aubergine'] ?? 0, 'une forme de fruit sans variante légère reste pleine');
		$this->assertEquals($out['chou-fleur']['full']['triangles'] ?? NULL, $out['chou-fleur']['light']['triangles'] ?? [], 'le chou-fleur, sans variante, reste plein sous le plafond');

	}

	public function testNextSeasonRemountsTheField(): void {

		$result = $this->run('
			const twoYears = create([plan({ season: 2025 }), plan({ season: 2026 })], { months: ["2025-12", "2026-01"] });
			twoYears.show(mid(twoYears, 0), decorPath, camera);
			const before = twoYears.field;
			twoYears.show(mid(twoYears, 1), decorPath, camera);

			emit({ season: twoYears.season, remounted: before !== twoYears.field });
		');

		$this->assertEquals(2026, $result['season'] ?? NULL, 'le 1er janvier remonte la saison suivante');
		$this->assertEquals(TRUE, $result['remounted'] ?? NULL, 'le champ de la saison suivante est un autre');

	}

	/**
	 * Le champ se plante au jeudi de la semaine montrée, une fois par semaine. Pendant la lecture, la saison qui change se
	 * monte seule dans son image et la semaine se plante à l'image suivante ; à l'arrêt, tout se fait dans l'image.
	 */
	public function testShownWeekIsPlantedOnItsThursday(): void {

		$result = $this->run('
			const twoYears = create([plan({ season: 2025 }), plan({ season: 2026 })], { months: ["2025-12", "2026-01"] });

			const planted = [];
			const plant = twoYears.plant.bind(twoYears);
			twoYears.plant = (season, day) => {
				planted.push(day);
				plant(season, day);
			};

			const look = () => ({ season: twoYears.season, planted: [...planted] });

			twoYears.show("2025-12-15", decorPath, camera);
			const stopped = look();

			twoYears.show("2025-12-17", decorPath, camera, false);
			const sameWeek = look();

			twoYears.show("2026-01-06", decorPath, camera, false);
			const mounted = look();

			twoYears.show("2026-01-07", decorPath, camera, false);
			const next = look();

			twoYears.show("2026-01-12", decorPath, camera, false);
			const following = look();

			// La semaine du lundi 29 décembre 2025 a son jeudi le 1er janvier 2026 : décembre se plante au 31, une fois
			const straddling = create([plan({ season: 2025 }), plan({ season: 2026 })], { months: ["2025-12", "2026-01"] });
			const straddled = [];
			const plantStraddling = straddling.plant.bind(straddling);
			straddling.plant = (season, day) => {
				straddled.push(day);
				plantStraddling(season, day);
			};
			straddling.show("2025-12-30", decorPath, camera);
			straddling.show("2025-12-31", decorPath, camera);

			emit({ stopped, sameWeek, mounted, next, following, straddling: { season: straddling.season, planted: straddled } });
		');

		$this->assertEquals(['season' => 2025, 'planted' => ['2025-12-18']], $result['stopped'] ?? NULL, 'à l\'arrêt, le lundi 15 décembre plante le jeudi 18 dans l\'image');
		$this->assertEquals(['2025-12-18'], $result['sameWeek']['planted'] ?? NULL, 'un autre jour de la même semaine ne replante rien');
		$this->assertEquals(['season' => 2026, 'planted' => ['2025-12-18']], $result['mounted'] ?? NULL, 'en lecture, la saison suivante se monte seule dans son image');
		$this->assertEquals(['2025-12-18', '2026-01-08'], $result['next']['planted'] ?? NULL, 'et sa semaine se plante à l\'image suivante, au jeudi 8 janvier');
		$this->assertEquals(['2025-12-18', '2026-01-08', '2026-01-15'], $result['following']['planted'] ?? NULL, 'dans la même saison, la semaine suivante se plante dans son image');
		$this->assertEquals(['season' => 2025, 'planted' => ['2025-12-31']], $result['straddling'] ?? NULL, 'une semaine dont le jeudi tombe dans l\'année suivante plante sa saison une fois, au 31 décembre');

	}

	/**
	 * La terre du tracteur de la ferme ne touche pas l'emprise du champ dessiné (`TownField.getEarth()`, `getDrawnBox()`).
	 */
	public function testTractorEarthStaysOffTheDrawnField(): void {

		$result = $this->run('
			const [west, north, east, south] = TownField.getDrawnBox(THREE, champ());
			const points = TownField.getEarth(null, true).flatMap(({ shapes }) => shapes).flatMap(({ points }) => points);

			emit({ points: points.length, touched: points.filter(([x, z]) => x > west && x < east && z > north && z < south).length });
		');

		$this->assertTrue(($result['points'] ?? 0) > 0, 'le tracteur de la ferme a sa terre');
		$this->assertEquals(0, $result['touched'] ?? NULL, 'cette terre reste hors du champ dessiné');

	}

	/**
	 * Sans plan, le champ dessiné se pose en `PLACE`, sans tourner, à sa taille, sur l'emprise que les arbres laissent libre
	 * (`getDrawnBox()`), et ses planches se plantent au calendrier de `CROPS` : vides en janvier et en décembre, plantées en
	 * juin, le chou seul en novembre. Il n'a ni décor ni chemin, et la terre de `MapSceneField` se retire sous la sienne.
	 */
	public function testDrawnFieldIsPlanted(): void {

		$result = $this->run('
			const field = create([], { champ: true });
			field.root.updateMatrixWorld(true);

			const months = [];
			const outside = [];
			const box = TownField.getDrawnBox(THREE, champ());

			for(let month = 0; month < 12; month++) {

				field.show(mid(field, month), decorPath, camera);
				field.update(1000, 0, camera, 0);
				field.root.updateMatrixWorld(true);
				months.push(instances(field.field.crops.parent));

				// Chaque plant tient sur l emprise du champ dessiné
				field.field.crops.parent.traverse(object => {
					if(object.isInstancedMesh && object.visible && object.count > 0) {
						object.computeBoundingBox();
						const planted = object.boundingBox.clone().applyMatrix4(object.matrixWorld);
						if(planted.min.x < box[0] - .5 || planted.max.x > box[2] + .5 || planted.min.z < box[1] - .5 || planted.max.z > box[3] + .5) {
							outside.push(month);
						}
					}
				});

			}

			const posed = new THREE.Box3();
			field.pieces.forEach(piece => posed.expandByObject(piece));

			const soilShown = field.field.pieces.filter(piece => piece.visible).length;

			const twoYears = create([], { champ: true, months: ["2025-12", "2026-01"] });
			twoYears.show(mid(twoYears, 0), decorPath, camera);
			const before = twoYears.field;
			twoYears.show(mid(twoYears, 1), decorPath, camera);

			emit({
				months, outside, box,
				posed: [posed.min.x, posed.min.z, posed.max.x, posed.max.z],
				drawn: { scale: field.pieces[0].getWorldScale(new THREE.Vector3()).x, turn: field.pieces[0].getWorldQuaternion(new THREE.Quaternion()).y, spacing: field.frame.spacing },
				decor: field.field.decor.elements.length,
				targets: field.getTargets().length,
				soilShown,
				paths: field.pieces.length - TownField.getDrawnParts(THREE, field.champ).length,
				season: twoYears.season,
				remounted: before !== twoYears.field
			});

			field.dispose();
		');

		$months = $result['months'] ?? array_fill(0, 12, 0);

		$this->assertEquals(0, $months[0], 'le 15 janvier, aucune planche n\'est plantée');
		$this->assertTrue($months[5] > 0, 'le 15 juin, les planches sont plantées');
		$this->assertTrue($months[10] > 0 and $months[10] < $months[5], 'le 15 novembre, le chou tient seul sa planche (plants par mois : '.implode(', ', $months).')');
		$this->assertEquals(0, $months[11], 'le 15 décembre, tout est récolté');
		$this->assertEquals([], $result['outside'] ?? ['?'], 'chaque plant tient sur l\'emprise du champ dessiné');
		$this->assertEquals(array_map(fn($value) => round($value, 2), $result['box'] ?? []), array_map(fn($value) => round($value, 2), $result['posed'] ?? ['?']), 'le champ se pose sur l\'emprise que les arbres laissent libre');
		// `SCALE` ne vaut que pour un plan : le champ dessiné est un modèle du bourg, à la taille de ses voisins
		$this->assertEquals(['scale' => 1, 'turn' => 0, 'spacing' => 1], $result['drawn'] ?? NULL, 'le champ dessiné garde sa taille, son cap et l\'écart de ses pieds');
		$this->assertEquals(0, $result['decor'] ?? NULL, 'le champ dessiné ne porte aucun décor');
		$this->assertEquals(0, $result['targets'] ?? NULL, 'sans abri, le champ dessiné n\'a rien à cliquer : un clic à son entrée revient aux salaires');
		$this->assertEquals(0, $result['soilShown'] ?? NULL, 'la terre de MapSceneField se retire sous celle du modèle');
		$this->assertEquals(0, $result['paths'] ?? NULL, 'le champ dessiné n\'a ni allée ni route : ses seules pièces sont celles du modèle');
		$this->assertEquals(2026, $result['season'] ?? NULL, 'le 1er janvier remonte la saison suivante');
		$this->assertTrue($result['remounted'] ?? FALSE, 'le champ de la saison suivante est un autre');

	}

	/**
	 * Le champ dessiné se pose par `bedsDrawn` : chaque planche posée couvre le rectangle de ses ancres, le même que celui que
	 * décrivent son coin et son angle. La convention de `DrawLib` met la longueur à droite de la largeur : le champ part donc
	 * de son coin sud-ouest, largeur au nord, longueur à l'est. Les coins posés se comparent en ensembles, qui ne voient pas
	 * le sens de la largeur ; l'origine et la direction de la largeur de chaque planche le fixent, puisque les cultures se
	 * rangent depuis l'origine, le long de la largeur.
	 */
	public function testDrawnFieldIsPosedFromBedsDrawn(): void {

		$result = $this->run('
			const G = ScenePlanGeometry;
			const [lng0, lat0] = TownField.CENTER;
			const anchors = champ().anchors;
			const drawn = TownField.getDrawnPlan(2026, anchors, () => "2026-W26");
			const geometry = new G(drawn);

			const key = points => points.map(p => Math.round(p.x * 100) + " " + Math.round(p.n * 100)).sort().join(", ");
			const at = (x, z) => geometry.project([lng0 + x / (111320 * Math.cos(lat0 * Math.PI / 180)), lat0 - z / 110540]);
			const heading = angle => ({ x: Math.sin(angle), n: Math.cos(angle) });

			const beds = geometry.beds.map(bed => {
				const [x0, , z0] = anchors[TownField.BED + bed.id + "-ouest"];
				const [x1, , z1] = anchors[TownField.BED + bed.id + "-est"];
				const { corner, angle } = drawn.bedsDrawn.find(entry => entry.bed === bed.id);
				const { width, length } = drawn.beds.find(entry => entry.id === bed.id);
				const c = geometry.project(corner);
				const across = G.add(c, G.mul(heading(angle), width / 100));
				const direction = vector => Math.round(vector.x * 1000) + " " + Math.round(vector.n * 1000);
				return {
					posed: key(geometry.corners(bed)),
					anchors: key([at(x0, z0), at(x1, z0), at(x1, z1), at(x0, z1)]),
					bedsDrawn: key([c, across, G.add(across, G.mul(heading(angle + Math.PI / 2), length)), G.add(c, G.mul(heading(angle + Math.PI / 2), length))]),
					origin: [key([bed.origin]), key([c]), key([at(x0, z1)])],
					width: [direction(bed.w), direction(heading(angle)), direction({ x: 0, n: 1 })]
				};
			});

			emit({ beds, entries: drawn.bedsDrawn.length, series: drawn.series.length, crops: TownField.CROPS.reduce((sum, crop) => sum + crop.cycles.length, 0) });
		');

		$beds = $result['beds'] ?? [];

		$this->assertEquals(6, count($beds), 'les six planches du champ dessiné sont posées');
		$this->assertEquals(6, $result['entries'] ?? NULL, 'une entrée de bedsDrawn par planche');
		$this->assertEquals($result['crops'] ?? NULL, $result['series'] ?? '?', 'une série par culture de CROPS, la laitue deux fois');

		foreach($beds as $index => $bed) {
			$this->assertEquals($bed['anchors'], $bed['posed'], 'la planche '.($index + 1).' couvre le rectangle de ses ancres');
			$this->assertEquals($bed['posed'], $bed['bedsDrawn'], 'le coin et l\'angle de la planche '.($index + 1).' décrivent le rectangle posé');
			$this->assertEquals($bed['origin'][1], $bed['origin'][0], 'la planche '.($index + 1).' part de son coin');
			$this->assertEquals($bed['width'][1], $bed['width'][0], 'sa largeur part au cap de son angle');
			$this->assertEquals($bed['origin'][2], $bed['origin'][1], 'son coin est celui du sud-ouest de ses ancres');
			$this->assertEquals($bed['width'][2], $bed['width'][1], 'sa largeur part au nord');
		}

	}

	/**
	 * Les zones se rangent en étagères de part et d'autre de la route du champ, comme la maquette (POS-50, POS-52) : chacune
	 * garde sa forme, ses planches et son décor, d'un seul déplacement. Sur chaque étagère, elles se suivent de la route vers
	 * l'ouest par leurs planches puis leur aire, à une allée l'une de l'autre, et une colonne d'une étagère du fond se tient à
	 * une allée de la plus profonde de celles devant elle. Les neuf zones cultivées de la 7 tiennent dans la largeur du champ
	 * de la maquette, et ses trois vergers, qui couvrent chacun leur zone d'une seule planche, restent hors du bourg avec ce
	 * qui leur revient, même quand les deux zones du bord de la route rétrécissent de 50 m d'une saison à l'autre. Une planche
	 * se juge à la distance de ses coins au centre
	 * de sa zone, un élément du décor à l'angle entre son cap et la direction du centre de sa zone : une rotation comptée
	 * dans le mauvais sens les change.
	 */
	public function testZonesAreBandedAlongTheRoad(): void {

		$result = $this->run('
			const G = ScenePlanGeometry;
			const scattered = [seven({ season: 2025 }), seven({ season: 2026, moved: 60, narrow: 50 })];
			const plans = TownField.getBands(scattered);

			const zonesOf = plan => new ScenePlanGeometry(plan).zones;
			const round = value => Math.round(value * 10) / 10;

			// Ce qu\'un déplacement rigide garde d\'une zone : son aire, ses côtés, la place de sa planche tracée, qu\'un verger n\'a
			// pas, sa planche remplissant la zone
			const kept = (plan, ids) => {

				const geometry = new ScenePlanGeometry(plan);
				const centers = new Map([...geometry.zones].map(([id, points]) => [id, G.centroid(points)]));

				return {
					zones: [...geometry.zones].filter(([id]) => ids.includes(id)).map(([id, points]) => {
						const { length, width } = G.minRectangle(points);
						const bed = geometry.beds.find(bed => bed.zone === id);
						return [id, round(G.area(points)), [round(length), round(width)], orchards.includes(id) ? [] : geometry.corners(bed).map(q => G.length(G.sub(q, centers.get(id))))];
					})
				};

			};

			// Les étagères de la seconde saison, où les zones du bord de la route sont les plus étroites : par bande et par écart
			// au bord de la bande, chacune de l\'est vers l\'ouest. L\'ordre se lit sur l\'aire de la première, la plus grande
			const zones = zonesOf(plans[1]);
			const widest = zonesOf(plans[0]);
			const edges = [...zones].map(([id, points]) => {
				const box = { west: Math.min(...points.map(q => q.x)), east: Math.max(...points.map(q => q.x)), south: Math.min(...points.map(q => q.n)), north: Math.max(...points.map(q => q.n)) };
				const band = (box.south > 0) ? "north" : ((box.north < 0) ? "south" : "across");
				const at = ((band === "north") ? box.south : -box.north) - TownField.BAND_ROAD;
				return { id, area: G.area(widest.get(id)), cropped: !orchards.includes(id), ...box, band, at, depth: box.north - box.south };
			});

			const shelves = Object.values(Object.groupBy(edges, edge => edge.band + " " + Math.round(edge.at))).map(shelf => shelf.sort((a, b) => b.east - a.east));

			// Une colonne du fond et la plus proche de celles devant elle, qui finissent avant elle du côté de la route et qu\'elle
			// chevauche d\'est en ouest à une allée près
			const behind = edges.filter(edge => edge.at > .01).map(edge => {
				const front = edges.filter(other => other.band === edge.band && other.at + other.depth < edge.at + .01 && other.west < edge.east + TownField.BAND_ALLEY && other.east > edge.west - TownField.BAND_ALLEY);
				return Math.min(...front.map(other => edge.at - other.at - other.depth));
			});

			const ids = [...zones.keys()];
			const before = kept(scattered[0], ids);
			const after = kept(plans[0], ids);

			// La projection du plan n\'a pas la même échelle sur ses deux axes (`ScenePlanGeometry.arrange()`) : une planche tracée
			// par son cap s\'y allonge d\'au plus 0,7 % selon sa direction (111 320 et 110 540 m le degré contre 111 195), quel que
			// soit le sens du rangement
			const drift = Math.max(...before.zones.flatMap(([, , , corners], index) => corners.map((distance, corner) => Math.abs(after.zones[index][3][corner] - distance) / distance)));

			const xs = edges.flatMap(edge => [edge.west, edge.east]);

			emit({
				before: { ...before, zones: before.zones.map(zone => zone.slice(0, 3)) },
				after: { ...after, zones: after.zones.map(zone => zone.slice(0, 3)) },
				drift,
				kept: plans.map(plan => plan.zones.map(zone => zone.id).sort((a, b) => a - b)),
				left: plans.map(plan => [plan.plots, plan.beds, plan.bedsDrawn].map(rows => rows.every(row => zonesOf(plan).has(row.zone ?? row.plot)))),
				across: edges.filter(edge => edge.band === "across").length,
				sorted: shelves.every(shelf => shelf.every((edge, index) => index === 0 || shelf[index - 1].cropped > edge.cropped || (shelf[index - 1].cropped === edge.cropped && shelf[index - 1].area >= edge.area))),
				largest: edges.find(edge => edge.area === Math.max(...edges.filter(edge => edge.cropped).map(edge => edge.area))),
				road: Math.min(...edges.map(edge => (edge.band === "north") ? edge.south : -edge.north)),
				alleys: shelves.flatMap(shelf => shelf.slice(1).map((edge, index) => shelf[index].west - edge.east)),
				behind,
				width: Math.max(...xs) - Math.min(...xs),
				east: round(Math.max(...xs)),
				head: TownField.getHangarRow().west - TownField.BAND_ALLEY,
				centers: plans.map(plan => plan.center),
				column: [0, 1].map(season => round(Math.max(...zonesOf(plans[season]).get(932).map(q => q.x)))),
				field: TownField.FIELD.width / TownField.SCALE,
				bandRoad: TownField.BAND_ROAD,
				bandAlley: TownField.BAND_ALLEY
			});
		');

		$cropped = [2, 5, 6, 7, 34, 38, 96, 309, 932];

		$this->assertEquals([$cropped, $cropped], $result['kept'] ?? NULL, 'les neuf zones cultivées de la 7 tiennent, ses trois vergers restent hors du bourg');
		$this->assertEquals([[TRUE, TRUE, TRUE], [TRUE, TRUE, TRUE]], $result['left'] ?? NULL, 'leurs jardins, leurs planches et leurs planches tracées partent avec eux');
		$this->assertTrue(($result['width'] ?? INF) <= ($result['field'] ?? 0) + .01, 'elles tiennent dans la largeur du champ de la maquette ('.round($result['width'] ?? 0, 1).' m du plan)');
		$this->assertEquals($result['before']['zones'] ?? [], $result['after']['zones'] ?? [[]], 'chaque zone garde son aire et ses côtés');
		$this->assertTrue(($result['drift'] ?? 1) < .01, 'chaque planche tracée garde sa place dans sa zone, à la projection près : son cap tourne avec elle, dans le bon sens ('.round(($result['drift'] ?? 1) * 100, 2).' %)');
		$this->assertEquals(0, $result['across'] ?? NULL, 'aucune zone ne passe sur la route du champ');
		$this->assertTrue(($result['road'] ?? 0) >= ($result['bandRoad'] ?? INF) - .01, 'chaque bande s\'écarte de la route d\'au moins 6 m du bourg');
		$this->assertTrue($result['sorted'] ?? FALSE, 'sur chaque étagère, les zones cultivées puis les vergers se rangent par aire, de la route vers l\'ouest');
		$this->assertEquals('north', $result['largest']['band'] ?? NULL, 'la plus grande zone cultivée est au nord');
		$this->assertTrue(abs($result['largest']['at'] ?? INF) < .01 and abs(($result['largest']['east'] ?? INF) - ($result['head'] ?? 0)) < .01, 'en tête de la première étagère, à une allée à l\'ouest du hangar ('.json_encode($result['largest'] ?? NULL).' contre '.($result['head'] ?? '').')');
		$this->assertTrue(min($result['alleys'] ?? [0]) >= ($result['bandAlley'] ?? INF) - .01, 'deux colonnes voisines d\'une étagère laissent une allée de 8 m du bourg au moins');
		$this->assertTrue(count($result['behind'] ?? []) > 0, 'une étagère du fond porte des zones');
		$this->assertTrue(min($result['behind'] ?? [0]) >= ($result['bandAlley'] ?? INF) - .01, 'une colonne du fond laisse une allée à celles devant elle ('.json_encode($result['behind'] ?? []).')');
		$this->assertEquals(0.0, (float)($result['east'] ?? 1), 'le bord est des zones est en x = 0 du plan, EAST dans le bourg');
		$this->assertEquals($result['centers'][0] ?? NULL, $result['centers'][1] ?? 0, 'les saisons partagent un centre');
		$this->assertEquals($result['column'][0] ?? NULL, $result['column'][1] ?? 0, 'une zone déplacée d\'une saison à l\'autre garde sa colonne');

	}

	/**
	 * Le champ ne garde la largeur de la maquette que tant que les zones cultivées y tiennent : une structure de vingt zones
	 * cultivées, chacune de 40 m sur 60 m du plan, les garde toutes, avec leurs planches, sur un champ élargi juste assez,
	 * au mètre du bourg près, sans que ses vergers, qui n'ont pas de planche à dimensions, l'élargissent.
	 */
	public function testCroppedZonesWidenTheField(): void {

		$result = $this->run('
			const [lng0, lat0] = [3.1, 45.6];
			const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
			const ky = 110540;
			const at = (x, n) => [lng0 + x / kx, lat0 + n / ky];

			// Vingt zones cultivées et deux vergers, éparses sur une grille de 200 m
			const ids = Array.from({ length: 22 }, (_, index) => index + 1);
			const orchard = id => id > 20;
			const square = (id, length, width) => {
				const [x, n] = [((id - 1) % 5) * 200, Math.floor((id - 1) / 5) * 200];
				return [at(x, n), at(x + width, n), at(x + width, n + length), at(x, n + length), at(x, n)];
			};

			const scattered = {
				...plan({ season: 2026 }),
				zones: ids.map(id => ({ id, name: String(id), area: orchard(id) ? 300 * 300 : 40 * 60, coordinates: orchard(id) ? square(id, 300, 300) : square(id, 60, 40) })),
				plots: ids.map(id => ({ id, name: null, zone: id, zoneFill: true, mode: "open-field", decorGreenhouse: "straight", length: null, width: null, area: 2400, coordinates: null })),
				beds: ids.map(id => orchard(id) ? { id, name: String(id), plot: id, zoneFill: true, plotFill: true, length: null, width: null, alleyWidth: null } : { id, name: String(id), plot: id, zoneFill: false, plotFill: false, length: 10, width: 80, alleyWidth: 40 }),
				bedsDrawn: [],
				places: []
			};

			const [banded] = TownField.getBands([scattered]);
			const zones = new ScenePlanGeometry(banded).zones;
			const xs = [...zones.values()].flat().map(q => q.x);

			// Les colonnes des zones, cultivées puis vergers : droites, leur grand côté du nord au sud. Les vingt cultivées sont
			// identiques, si bien que leur ordre entre elles ne change pas la largeur
			const columns = ids.map(id => orchard(id) ? { id, cropped: 0, area: 300 * 300, width: 300, depth: 300 } : { id, cropped: 10 * 80, area: 40 * 60, width: 40, depth: 60 });
			const width = TownField.getWidth(columns);
			const cropped = places => ids.filter(id => orchard(id) === false && places.has(id)).length;

			emit({
				kept: [...zones.keys()].sort((a, b) => a - b),
				beds: banded.beds.map(bed => bed.id).sort((a, b) => a - b),
				ranged: (Math.max(...xs) - Math.min(...xs)) * TownField.SCALE,
				width: width * TownField.SCALE,
				fits: cropped(TownField.getShelves(columns, width)),
				// La même structure, sur un champ d\'un mètre du bourg de moins
				narrower: cropped(TownField.getShelves(columns, width - 1 / TownField.SCALE)),
				field: TownField.FIELD.width
			});
		');

		$cropped = range(1, 20);

		$this->assertEquals($cropped, $result['kept'] ?? NULL, 'les vingt zones cultivées tiennent, ses deux vergers restent hors du bourg');
		$this->assertEquals($cropped, $result['beds'] ?? NULL, 'avec toutes leurs planches');
		$this->assertTrue(($result['width'] ?? 0) > ($result['field'] ?? INF), 'le champ s\'élargit au-delà de celui de la maquette ('.round($result['width'] ?? 0, 1).' m du bourg)');
		$this->assertEquals(20, $result['fits'] ?? NULL, 'sur cette largeur, les vingt zones cultivées tiennent');
		$this->assertTrue(($result['narrower'] ?? 20) < 20, 'sur un mètre du bourg de moins, une zone cultivée ne tient plus : le champ s\'élargit juste assez');
		$this->assertTrue(($result['ranged'] ?? INF) <= ($result['width'] ?? 0) + .01, 'le champ rangé tient dans cette largeur ('.round($result['ranged'] ?? 0, 1).' m du bourg)');

	}

	/**
	 * Seule la première étagère du nord n'a pas de profondeur bornée (`getShelves()`) : une colonne plus profonde que
	 * `FIELD.north` s'y pose quand même, et une seconde aussi profonde, qui ne tient ni sur une étagère du fond ni au sud,
	 * se range à l'ouest de la première.
	 */
	public function testFirstNorthShelfTakesAnyDepth(): void {

		$result = $this->run('
			const depth = 2 * Math.max(TownField.FIELD.north, TownField.FIELD.south) / TownField.SCALE;
			const columns = [1, 2].map(id => ({ id, cropped: 1, area: 400, width: 20, depth }));
			const places = TownField.getShelves(columns, 1000);

			emit(columns.map(({ id }) => places.has(id) ? { band: places.get(id).band, at: places.get(id).at } : null));
		');

		$this->assertEquals([['band' => 'north', 'at' => 0], ['band' => 'north', 'at' => 0]], $result, 'deux colonnes deux fois plus profondes que le champ tiennent sur la première étagère du nord, et nulle part ailleurs');

	}

	/**
	 * Une petite zone rangée au sud reste à sa place, à `BAND_ROAD` de la route, même à plus de `ScenePlanLand.JOIN` du tracé de
	 * sa voisine du nord, dont la boite est près d'elle mais dont le tracé fuit en biais : le plan rangé ne forme qu'un ilot.
	 * Le plan que la production pose, lui, ne se déclare pas `joined`, et la même zone y serait rapprochée, jusqu'au-delà de la
	 * route.
	 */
	public function testBandedFieldKeepsAFarZoneInItsBand(): void {

		$result = $this->run('
			const [lng0, lat0] = [3.1, 45.6];
			const [kx, ky] = [111320 * Math.cos(lat0 * Math.PI / 180), 110540];
			const ring = points => [...points, points[0]].map(([x, n]) => [lng0 + x / kx, lat0 + n / ky]);

			const scattered = {
				...plan(),
				zones: [
					{ id: 1, name: "Biais", area: 20000, coordinates: ring([[-150, 0], [-140, 0], [-20, 240], [-20, 260], [-150, 260]]) },
					{ id: 2, name: "Sud", area: 300, coordinates: ring([[400, -40], [410, -40], [410, -10], [400, -10]]) }
				],
				plots: [], beds: [], bedsDrawn: [], places: []
			};

			const [banded] = TownField.getBands([scattered]);
			const { joined, ...undeclared } = banded;
			const geometry = new ScenePlanGeometry(banded);
			const north = points => Math.max(...points.map(q => q.n));

			emit({
				road: TownField.BAND_ROAD,
				islands: geometry.land.islands.length,
				zone: north(geometry.zones.get(2)),
				declared: Object.hasOwn(scattered, "joined"),
				apart: new ScenePlanGeometry(undeclared).land.islands.length,
				pulled: north(new ScenePlanGeometry(undeclared).zones.get(2))
			});
		');

		$this->assertEquals(1, $result['islands'] ?? NULL, 'le champ rangé ne forme qu\'un ilot');
		$this->assertEquals(round(-$result['road'], 3), round($result['zone'] ?? 0, 3), 'la zone reste à sa place dans la bande du sud');
		$this->assertFalse($result['declared'] ?? TRUE, 'un plan qui n\'est pas passé par le rangement ne se déclare pas joined');
		$this->assertEquals(2, $result['apart'] ?? NULL, 'sans la déclaration, le tracé la laisse à part : le cas existe');
		$this->assertTrue(($result['pulled'] ?? -INF) > 0, 'et elle passerait de l\'autre côté de la route');

	}

	/**
	 * CAM-38 : rangé, le champ de la 7 se tient contre le bourg dans la vue d'ensemble à 1854 px, sans anneau vide entre
	 * eux : ses zones vont jusqu'au bourg et couvrent l'essentiel de ce qui les en sépare. Le bourg est la boite de `Scene`,
	 * le cadre celui que `setView()` pose. Au départ (CAM-36), comme sur la maquette, le cadre tient aussi l'étalage posé
	 * devant le champ, sur la ligne de la trésorerie (`TownTreasuryCurve.getLine()`) : les zones remplissent la gauche
	 * jusqu'au bord, et le bourg reste à droite, au canevas de la maquette comme à 1854 px, que le plan ait des ventes ou
	 * non. Le champ se range comme `sow()` le range, par `TownStall.getField()`, qui rend aussi le milieu de l'étalage. Sur
	 * 1854 × 1083, la part du canevas que couvrent les zones ne descend pas sous ses planchers, au départ comme en vue
	 * d'ensemble.
	 */
	public function testBandsHoldTheFieldBesideTheTown(): void {

		$result = $this->run('
			const square = TownScene.getBox(-71, 81, -63, 71, 10);
			const point = new THREE.Vector3();

			// Le socle du résultat d\'un exercice clos de douze mois, écarté du plateau comme avec un plan : ses quatre coins au sol tels
			// que `getCorners()` les rend, clôture comprise, tiennent au cadre, à l\'est du bourg
			const resultBase = TownResultCurve.prototype.getCorners.call({ result: { months: 12 }, step: TownResultCurve.STEP, shift: TownResultCurve.getShift(true), ribbon: 0, closing: TownResultCurve.CLOSING }).slice(0, 4);

			// La caméra de la vue `view` posée sur un canevas de `width` × `height` pixels, et ce qu\'elle fait d\'un coin. Le départ
			// garde à droite du bourg la place de la pastille du résultat, large de 208 pixels sur la 7
			const frame = (poses, view, [width, height, side]) => {

				const margins = TownScene.getMargins(view, height, true, side);
				const eye = poses[view].eye;
				TownScene.getFraming(THREE, eye, view, poses[view].corners, { width, height }, margins, (view === "start") ? 208 + TownScene.BESIDE_RESULT : 0);

				return corner => {
					point.set(...corner).project(eye);
					return { x: (point.x + 1) / 2 * width, n: (1 - point.y) / 2 * height };
				};

			};

			const inside = (polygon, p) => polygon.reduce((odd, a, i) => {
				const b = polygon[(i + 1) % polygon.length];
				return ((a.n > p.n) !== (b.n > p.n) && p.x < a.x + (p.n - a.n) / (b.n - a.n) * (b.x - a.x)) ? !odd : odd;
			}, false);

			// La part d\'un rectangle de l\'écran que couvrent les zones projetées, sur une grille de points, dont `kept` écarte ceux
			// que la fiche recouvre. Les planchers sont relevés sur cette grille : la changer change leurs valeurs
			const STEPS = 60;
			const share = (projected, [west, east], [top, bottom], kept = () => true) => {
				let hits = 0;
				let all = 0;
				for(let i = 0; i < STEPS; i++) {
					for(let j = 0; j < STEPS; j++) {
						const p = { x: west + (i + .5) / STEPS * (east - west), n: top + (j + .5) / STEPS * (bottom - top) };
						if(kept(p)) {
							all++;
							hits += projected.some(polygon => inside(polygon, p)) ? 1 : 0;
						}
					}
				}
				return hits / all;
			};

			// Le canevas entier, sans la fiche à sa droite
			const free = (canvas, projected) => share(projected, [0, canvas[0]], [0, canvas[1]], p => p.x <= canvas[0] - canvas[2]);

			// Le champ rangé et l\'emprise de l\'étalage posé devant lui. Un plan sans ventes a l\'étalage d\'une dalle vide ;
			// un étalage plein en a onze piles sur ses deux jeux, avec Espèces et Produits, à sa place
			const sold = { getPiles: () => [{}], hasOthers: () => true };
			const unsold = { getPiles: () => [], hasOthers: () => false };

			const fields = Object.fromEntries([["full", sold], ["empty", unsold]].map(([key, sales]) => {
				const { plans, middle } = TownStall.getField([seven()], sales);
				const outline = TownField.getOutline(plans);
				const band = TownStall.getBand(sales, middle);
				const { line } = TownTreasuryCurve.getLine(outline, band);
				// Les zones rangées, posées dans le bourg comme `mount()` les pose
				const outlines = [...new ScenePlanGeometry(plans[0]).zones.values()].map(points => points.map(q => [q.x * TownField.SCALE + outline.position.x, 0, -q.n * TownField.SCALE + outline.position.z]));
				// La frise de trésorerie d\'un exercice de douze mois, posée sur cette ligne comme dans toute scène close : c\'est elle qui
				// borne le sud du cadre réel, plus loin que le socle du résultat. Un solde toujours positif garde son zéro au socle
				const treasury = TownTreasuryCurve.prototype.getCorners.call({ step: TownTreasuryCurve.STEP, months: 12, ribbon: line, zero: 0 });
				return [key, { plans, outline, outlines, treasury, slab: TownScene.getBox(...band, line - TownStall.BACK, line + TownStall.ALONG.front, 0) }];
			}));

			const width = 1854;
			const { outline, outlines, treasury } = fields.full;
			const pixel = frame(TownScene.getPoses(THREE, [...square, ...resultBase, ...treasury], outline.corners), "overview", [width, 1083, 0]);

			const east = Math.max(...outlines.flat().map(corner => pixel(corner).x));
			const plateau = Math.min(...square.map(corner => pixel(corner).x));

			// Le départ comme `draw()` le pose, le bourg et l\'emprise de l\'étalage, au canevas de la maquette, à celui d\'une
			// fenêtre de 1854 px et sur 1854 × 1083. La bande va du bord gauche au bourg, haute comme lui ; le canevas s\'arrête
			// à la fiche
			const start = ({ outline, outlines, treasury, slab }, canvas) => {

				// L\'étalage est devant le champ, hors du bourg : il entre dans le cadre, pas dans la bande que les zones couvrent
				const pixel = frame(TownScene.getPoses(THREE, [...square, ...resultBase, ...treasury, ...slab], outline.corners), "start", canvas);

				const projected = outlines.map(points => points.map(pixel));
				const left = Math.min(...square.map(corner => pixel(corner).x));
				const [top, bottom] = [Math.min, Math.max].map(pick => pick(...square.map(corner => pixel(corner).n)));

				// Le bord du bourg se lit sur ce que la fiche laisse libre à droite, sa taille sur le canevas entier, comme celle de
				// la maquette, qui n\'a pas de fiche
				const plateau = square.map(corner => pixel(corner).x);

				return {
					zones: Math.min(...projected.flat().map(p => p.x)), town: left / (canvas[0] - canvas[2]), share: (Math.max(...plateau) - Math.min(...plateau)) / canvas[0],
					band: share(projected, [0, left], [top, bottom]), frame: free(canvas, projected)
				};

			};

			const overview = ({ outline, outlines, treasury }, canvas) => {
				const pixel = frame(TownScene.getPoses(THREE, [...square, ...resultBase, ...treasury], outline.corners), "overview", canvas);
				return free(canvas, outlines.map(points => points.map(pixel)));
			};

			// Aucune fiche n\'est ouverte à l\'arrivée : le cadre prend le canevas entier
			const canvases = [[1127, 643, 0], [1422, 812, 0], [1854, 1083, 0]];
			const starts = Object.fromEntries(Object.entries(fields).flatMap(([key, field]) => canvases.map(canvas => [key + " " + canvas[0], start(field, canvas)])));
			const overviews = Object.fromEntries(Object.entries(fields).map(([key, field]) => [key, overview(field, canvases[2])]));

			// L\'anneau vide se lit au sol de l\'ilot : la part qu\'en couvrent les zones, rangées ou laissées sur leur
			// géographie réelle
			const covered = source => {
				const geometry = new ScenePlanGeometry(source[0]);
				const zoned = [...geometry.zones.values()].reduce((sum, points) => sum + ScenePlanGeometry.area(points), 0);
				return zoned * TownField.SCALE ** 2 / ScenePlanGeometry.area(TownField.getOutline(source).ground);
			};

			emit({ east, town: plateau, width, banded: covered(fields.full.plans), scattered: covered([seven()]), starts, overviews, margin: TownScene.MARGIN_SIDE });
		');

		$this->assertEquals(6, count($result['starts'] ?? []), 'le départ se pose aux trois canevas, avec et sans étalage');

		foreach($result['starts'] ?? [] as $case => ['zones' => $zones, 'town' => $town, 'share' => $share]) {
			$this->assertTrue($share >= .9 * self::POC_SHARE, 'au départ ('.$case.'), le plateau prend au moins 90 % de la part du cadre que lui donne la maquette ('.round($share * 100).' % pour '.round(self::POC_SHARE * 100).' %)');
			$this->assertTrue($zones <= ($result['margin'] ?? 0), 'au départ ('.$case.'), les zones vont jusqu\'au bord gauche du cadre ('.round($zones).' px)');
			$this->assertTrue($town >= .4, 'au départ ('.$case.'), le bourg commence au-delà de 40 % de la largeur que la fiche laisse libre ('.round($town * 100).' %)');
		}

		foreach(['full' => 'avec des ventes', 'empty' => 'sans ventes'] as $key => $label) {
			$start = $result['starts'][$key.' 1854'] ?? ['band' => 0, 'frame' => 0];
			$this->assertTrue($start['band'] >= self::START_BAND[$key], 'au départ sur 1854 px, '.$label.', les zones couvrent au moins '.self::START_BAND[$key].' de la bande qui va du bord gauche au bourg ('.round($start['band'], 4).')');
			$this->assertTrue($start['frame'] >= self::START_FRAME[$key], 'au départ sur 1854 px, '.$label.', au moins '.self::START_FRAME[$key].' du canevas ('.round($start['frame'], 4).')');
			$this->assertTrue(($result['overviews'][$key] ?? 0) >= self::OVERVIEW_FRAME[$key], 'en vue d\'ensemble sur 1854 px, '.$label.', au moins '.self::OVERVIEW_FRAME[$key].' du canevas ('.round($result['overviews'][$key] ?? 0, 4).')');
		}

		$this->assertTrue(($result['town'] ?? 0) - ($result['east'] ?? 0) < .05 * ($result['width'] ?? 0), 'les zones s\'arrêtent à moins de 5 % de la largeur du bourg ('.round(($result['town'] ?? 0) - ($result['east'] ?? 0)).' px)');
		$this->assertTrue(($result['banded'] ?? 0) >= .4, 'rangées, elles couvrent au moins 40 % du sol de l\'ilot ('.round(($result['banded'] ?? 0) * 100).' %)');
		$this->assertTrue(($result['banded'] ?? 0) >= 1.5 * ($result['scattered'] ?? 1), 'éparses, elles en laissaient une fois et demie moins, en anneau vide ('.round(($result['scattered'] ?? 0) * 100).' %)');

	}

	/**
	 * L'étalage se pose au pied du champ, comme dans la maquette : sur le champ que `TownStall.getField()` range, tel que
	 * `getBands()` le rend, sans que la bande sud s'écarte de lui, son emprise (`TownStall.getBand()`) ne couvre rien de
	 * l'ilot. Le bord nord de sa dalle, sur la ligne de la trésorerie (`TownTreasuryCurve.getLine()`), est au sud de tout
	 * l'ilot entre ses deux bouts, avec des ventes ou sans.
	 */
	public function testStallStandsAtTheFootOfTheField(): void {

		$result = $this->run('
			const sold = { getPiles: () => [{}], hasOthers: () => true };
			const unsold = { getPiles: () => [], hasOthers: () => false };

			emit(Object.fromEntries([["full", sold], ["empty", unsold]].map(([key, sales]) => {

				const { plans, middle } = TownStall.getField([seven()], sales);
				const outline = TownField.getOutline(plans);
				const [west, east] = TownStall.getBand(sales, middle);
				const { line } = TownTreasuryCurve.getLine(outline, [west, east]);

				const under = outline.ground.filter(q => q.x >= west && q.x <= east).map(q => -q.n);

				return [key, {
					same: JSON.stringify(plans) === JSON.stringify(TownField.getBands([seven()])),
					spare: (line - TownStall.BACK) - Math.max(...under),
					under: under.length
				}];

			})));
		');

		foreach(['full' => 'avec des ventes', 'empty' => 'sans ventes'] as $key => $label) {
			['same' => $same, 'spare' => $spare, 'under' => $under] = $result[$key] ?? ['same' => FALSE, 'spare' => -INF, 'under' => 0];
			$this->assertTrue($same, $label.', le champ est celui que getBands() range, d\'une seule passe');
			$this->assertTrue($under > 0, $label.', l\'ilot passe entre les deux bouts de l\'étalage');
			$this->assertTrue($spare >= 0, $label.', la dalle de l\'étalage reste au sud de l\'ilot ('.round($spare, 2).' m)');
		}

	}

	/**
	 * Rangée en bandes, une zone garde sa colonne d'une saison à l'autre, même quand la structure l'a déplacée :
	 * l'enveloppe des deux saisons est celle d'une seule, chaque saison montée tombe dans l'ilot, et ses chemins ne bougent
	 * pas. La seconde saison est la première dont la zone et ses planches sont poussées de 60 m vers l'est, centre gardé.
	 */
	public function testOutlineHoldsEverySeason(): void {

		$result = $this->run('
			const moved = (source, dx) => {
				const push = ([lng, lat]) => [lng + dx / (111320 * Math.cos(lat * Math.PI / 180)), lat];
				return {
					...source,
					zones: source.zones.map(zone => ({ ...zone, coordinates: zone.coordinates.map(push) })),
					bedsDrawn: source.bedsDrawn.map(entry => ({ ...entry, corner: push(entry.corner) }))
				};
			};

			const width = outline => Math.max(...outline.envelope.map(q => q.x)) - Math.min(...outline.envelope.map(q => q.x));
			const plans = TownField.getBands([plan({ season: 2025 }), moved(plan({ season: 2026 }), 60)]);

			const field = create(plans, { months: ["2025-12", "2026-01"] });

			const seasons = [0, 1].map(month => {

				field.show(mid(field, month), decorPath, camera);
				field.root.updateMatrixWorld(true);

				const geometry = new ScenePlanGeometry(field.plans.get(field.season));
				const inside = [...geometry.zones.values()].flat().every(p => {
					const world = new THREE.Vector3(p.x, 0, -p.n).applyMatrix4(field.inner.matrixWorld);
					return ScenePlanGeometry.inside({ x: world.x, n: -world.z }, field.outline.ground);
				});

				const box = field.pieces.reduce((union, mesh) => union.union(bounds(mesh)), new THREE.Box3());
				return { inside, paths: [box.min.x, box.min.z, box.max.x, box.max.z].map(value => Math.round(value * 100) / 100) };

			});

			emit({
				alone: width(TownField.getOutline([plans[0]])),
				both: width(TownField.getOutline(plans)),
				seasons,
				none: TownField.getOutline([])
			});
		');

		$seasons = $result['seasons'] ?? [[], []];

		$this->assertEquals(round($result['alone'] ?? 0, 2), round($result['both'] ?? -1, 2), 'la zone déplacée de 60 m garde sa colonne : l\'enveloppe des deux saisons est celle d\'une seule');
		$this->assertTrue(($seasons[0]['inside'] ?? FALSE) and ($seasons[1]['inside'] ?? FALSE), 'montée, la zone de chaque saison tombe dans l\'ilot');
		$this->assertEquals($seasons[0]['paths'] ?? NULL, $seasons[1]['paths'] ?? 0, 'la route et les allées ne bougent pas d\'une saison à l\'autre');
		$this->assertTrue(array_key_exists('none', $result) and $result['none'] === NULL, 'sans plan, pas d\'enveloppe, ni de boite des zones que l\'ombre couvrirait');

	}

	/**
	 * La boite des zones, que l'ombre portée couvre avec un plan (`TownSeason.frameShadow()`), comme celle de la maquette : en x
	 * et z du bourg, toutes les zones de la 7 posées comme `mount()` les pose, sans la marge ni le décor de l'enveloppe. Sans
	 * plan, aucune.
	 */
	public function testOutlineBoxesTheZones(): void {

		$result = $this->run('
			const plans = TownField.getBands([seven()]);
			const outline = TownField.getOutline(plans);
			const points = [...new ScenePlanGeometry(plans[0]).zones.values()].flat().map(q => [q.x * TownField.SCALE + outline.position.x, -q.n * TownField.SCALE + outline.position.z]);
			const round = value => Math.round(value * 1000) / 1000;

			emit({
				zones: outline.zones.map(round),
				expected: [Math.min(...points.map(p => p[0])), Math.min(...points.map(p => p[1])), Math.max(...points.map(p => p[0])), Math.max(...points.map(p => p[1]))].map(round),
				ground: [Math.min(...outline.ground.map(q => q.x)), Math.max(...outline.ground.map(q => q.x))].map(round),
				count: plans[0].zones.length
			});
		');

		$this->assertTrue(($result['count'] ?? 0) > 1, 'le plan éprouvé a plusieurs zones, que la boite doit toutes tenir');
		$this->assertEquals($result['expected'] ?? NULL, $result['zones'] ?? [], 'la boite des zones est celle de toutes les zones posées dans le bourg');
		$this->assertTrue(($result['ground'][0] ?? 0) < ($result['zones'][0] ?? 0) and ($result['ground'][1] ?? 0) > ($result['zones'][2] ?? 0), 'la boite des zones tient dans l\'ilot du champ, sans sa marge');

	}

	/**
	 * Cliquer une bâche embue toutes celles de la saison, à partir de l'image qui suit le clic, puis les rend claires ; un clic
	 * pendant l'embuage ne le relance pas. Sous `prefers-reduced-motion`, la bâche reste claire, et un champ sans abri n'a
	 * rien à cliquer.
	 */
	public function testShelterClickFogsTheFilmOnce(): void {

		$result = $this->run('
			const fog = moving => {

				const field = create([plan({ mode: "greenhouse" })], { moving });
				field.show(mid(field, 5), decorPath, camera);

				const opacity = now => {
					field.update(now, 0, camera, 0);
					return Math.round(field.film.opacity * 1000) / 1000;
				};

				const rest = opacity(1000);
				const targets = field.getTargets();
				const hit = targets.every(mesh => {
					let object = mesh;
					while(object.userData.gesture === undefined && object.parent !== null) {
						object = object.parent;
					}
					return object === field.root;
				});

				field.root.userData.gesture();
				const armed = opacity(2000);
				const peak = opacity(4000);
				field.root.userData.gesture();
				const again = opacity(4100);
				const end = opacity(9000);

				return { rest, targets: targets.length, hit, armed, peak, again, end };

			};

			const open = create([plan()]);
			open.show(mid(open, 5), decorPath, camera);

			// Une bâche cachée ne se clique pas
			const hidden = create([plan({ mode: "greenhouse" })]);
			hidden.show(mid(hidden, 5), decorPath, camera);
			const shown = hidden.getTargets().length;
			hidden.getTargets()[0].visible = false;

			// Une serre en 2026, du plein air en 2027 : les bâches de la saison démontée ne restent pas à cliquer
			const seasons = create([plan({ mode: "greenhouse" }), plan({ season: 2027 })], { months: ["2026-06", "2026-12", "2027-01", "2027-06"] });
			seasons.show(mid(seasons, 1), decorPath, camera);
			const greenhouse = seasons.getTargets().length;
			seasons.show(mid(seasons, 3), decorPath, camera);

			emit({ moving: fog(true), still: fog(false), open: open.getTargets().length, none: create([]).getTargets().length, hidden: [shown, hidden.getTargets().length], seasons: [greenhouse, seasons.getTargets().length] });
		');

		$moving = $result['moving'] ?? [];

		$this->assertTrue(($moving['targets'] ?? 0) > 0, 'la serre du plan a sa bâche à cliquer');
		$this->assertTrue($moving['hit'] ?? FALSE, 'une bâche touchée remonte jusqu\'à la racine du champ, qui porte le geste');
		$this->assertEquals(0.32, $moving['armed'] ?? NULL, 'le clic n\'embue rien avant l\'image qui suit');
		$this->assertEquals(0.88, $moving['peak'] ?? NULL, 'deux secondes après, la bâche est embuée');
		$this->assertEquals(0.88, $moving['again'] ?? NULL, 'un clic pendant l\'embuage ne le relance pas');
		$this->assertEquals(0.32, $moving['end'] ?? NULL, 'le geste fini, la bâche est redevenue claire');
		$this->assertEquals([0.32, 0.32, 0.32], [$result['still']['rest'] ?? NULL, $result['still']['peak'] ?? NULL, $result['still']['end'] ?? NULL], 'sous prefers-reduced-motion, la bâche reste claire, même cliquée');
		$this->assertEquals(0, $result['open'] ?? NULL, 'un champ de plein air n\'a rien à cliquer');
		$this->assertEquals(0, $result['none'] ?? NULL, 'sans plan, rien à cliquer');
		$this->assertEquals(($result['hidden'][0] ?? 0) - 1, $result['hidden'][1] ?? NULL, 'une bâche cachée ne se clique pas');
		$this->assertTrue(($result['seasons'][0] ?? 0) > 0, 'la serre de 2026 a sa bâche');
		$this->assertEquals(0, $result['seasons'][1] ?? NULL, 'la saison suivante de plein air montée, celle de la serre ne se clique plus');

	}

	/**
	 * Les abris dont la donnée se contredit (`ScenePlanGeometry.straighten()`, plan `sheltered()`) : de deux bâches imbriquées, seule
	 * la plus grande se pose, et deux abris voisins tracés de 10 cm l'un sur l'autre gardent chacun la leur ; une planche
	 * d'abri qui n'y tient qu'à 40 % ne se monte pas, avec ce qui y est planté, celle qui passe son pignon de 20 cm reste, et
	 * celle d'un jardin de plein champ sous l'abri aussi ; un abri sans tracé qui prend une zone 46 fois plus grande que sa
	 * surface déclarée n'a sa bâche que sur ses planches ; celui qui n'a pas de planche à dimensions garde la bâche de sa zone
	 * entière, sauf si elle couvre la planche d'un autre jardin.
	 */
	public function testContradictorySheltersAreStraightened(): void {

		$result = $this->run('
			const G = ScenePlanGeometry;
			const original = sheltered();
			const { plan: mounted, geometry } = ScenePlanGeometry.straighten(original);

			const greenhouses = [...geometry.plots.values()].filter(({ plot }) => plot.mode === "greenhouse").map(({ plot }) => plot.id);
			const rectangle = geometry.plots.get(5).rectangle;
			const footprint = geometry.beds.filter(bed => bed.plot === 5).flatMap(bed => geometry.corners(bed));

			const field = create([original]);
			field.show(mid(field, 5), decorPath, camera);

			emit({
				greenhouses,
				beds: geometry.beds.map(bed => bed.id).sort((a, b) => a - b),
				arranged: geometry.beds.every(bed => JSON.stringify(geometry.corners(bed)) === JSON.stringify(geometry.corners(new ScenePlanGeometry(original).beds.find(other => other.id === bed.id)))),
				places: mounted.places.map(place => place.bed),
				untouched: original.places.length,
				covered: Math.round(rectangle.length * rectangle.width * 100) / 100,
				fits: footprint.every(q => ScenePlanGeometry.areaIn([q, G.add(q, { x: .001, n: 0 }), G.add(q, { x: .001, n: .001 }), G.add(q, { x: 0, n: .001 })], { ...rectangle, origin: G.sub(rectangle.origin, G.add(G.mul(rectangle.u, .01), G.mul(rectangle.w, .01))), length: rectangle.length + .02, width: rectangle.width + .02 }) > 0),
				zone: Math.round(G.area(geometry.zones.get(2))),
				bedless: Math.round(geometry.plots.get(7).rectangle.length * geometry.plots.get(7).rectangle.width),
				films: field.getTargets().length
			});

			field.dispose();
		');

		$this->assertEquals([1, 3, 5, 7], $result['greenhouses'] ?? NULL, 'les bâches posées : le grand abri, son voisin tracé 10 cm sur lui, l\'abri sans tracé ramené à ses planches, l\'abri sans planche seul dans sa zone ; ni l\'abri imbriqué, ni l\'abri sans planche qui couvrirait celle d\'un autre jardin');
		$this->assertEquals(800, $result['bedless'] ?? NULL, 'l\'abri sans planche garde la bâche de sa zone');
		$this->assertEquals([11, 12, 21, 41, 51, 52, 53, 54, 55, 61, 91], $result['beds'] ?? NULL, 'seule la planche à 40 % sous son abri ne se monte pas : celle qui passe son pignon de 20 cm, celle de l\'abri imbriqué et celle de plein champ sous un abri restent');
		$this->assertTrue($result['arranged'] ?? FALSE, 'les planches qui restent gardent leur place');
		$this->assertEquals([11], $result['places'] ?? NULL, 'la culture de la planche retirée part avec elle, celle de la planche gardée reste');
		$this->assertEquals(2, $result['untouched'] ?? NULL, 'le plan reçu n\'est pas touché');
		$this->assertEquals(round((4 * 1.2 + .8) * 10, 2), (float)($result['covered'] ?? 0), 'la bâche de l\'abri sans tracé couvre l\'emprise de ses cinq planches, pas sa zone de '.($result['zone'] ?? '').' m²');
		$this->assertTrue($result['fits'] ?? FALSE, 'et chacune de ses planches tient dessous');
		$this->assertEquals(4, $result['films'] ?? NULL, 'monté, le champ a quatre bâches à cliquer');

	}

	/**
	 * Chaque bâche se double de sa face du fond, opaque et de la couleur `LINING` : la doublure ne se dessine que de face
	 * (`FrontSide`), et chacun de ses triangles regarde vers l'intérieur de l'abri (`MapSceneField.lining()`), si bien que vue du dehors,
	 * d'où que ce soit, seul se dessine ce qui est au fond, pignons compris. Elle prend les triangles de sa bâche, compte dans
	 * ceux du champ, ne se clique pas et ne s'embue pas.
	 */
	public function testFilmIsLinedOnItsFarSide(): void {

		$result = $this->run('
			// Un tunnel de 8 m sur 100, du nord au sud : son pignon sud fait face à la caméra
			const field = create([plan({ mode: "greenhouse", width: 8, beds: 0, planted: 0 })]);
			field.show(mid(field, 5), decorPath, camera);
			field.root.updateMatrixWorld(true);

			const films = field.getTargets();
			const linings = [];
			field.root.traverse(object => {
				if(object.isMesh && object.material === field.field.liningMaterial) {
					linings.push(object);
				}
			});

			// Les faces de la doublure qui se dessinent, vues d\'un œil au sud de l\'abri puis au sud-est, à 35° au-dessus de
			// l\'horizon comme la caméra du bourg : une face est de face quand l\'œil est du côté où pointe sa normale, tirée de
			// l\'ordre de ses sommets comme three la tire. Chacune doit être au fond, derrière une autre face de l\'abri sur le
			// rayon qui va de l\'œil à son milieu ; une face de face que rien ne cache devant elle voilerait l\'abri
			const facing = (mesh, [x, z]) => {
				const position = mesh.geometry.attributes.position;
				const center = new THREE.Box3().setFromObject(mesh).getCenter(new THREE.Vector3());
				const eye = center.clone().add(new THREE.Vector3(x, Math.hypot(x, z) * Math.tan(35 * Math.PI / 180), z));
				const both = new THREE.Mesh(mesh.geometry, new THREE.MeshBasicMaterial({ side: THREE.DoubleSide }));
				both.matrixWorld.copy(mesh.matrixWorld);
				const raycaster = new THREE.Raycaster();
				const [a, b, c] = [new THREE.Vector3(), new THREE.Vector3(), new THREE.Vector3()];
				let front = 0, bare = 0;
				for(let vertex = 0; vertex < position.count; vertex += 3) {
					[a, b, c].forEach((point, index) => point.fromBufferAttribute(position, vertex + index).applyMatrix4(mesh.matrixWorld));
					const normal = new THREE.Vector3().subVectors(b, a).cross(new THREE.Vector3().subVectors(c, a));
					if(normal.dot(new THREE.Vector3().subVectors(eye, a)) <= 0) {
						continue;
					}
					front++;
					const middle = new THREE.Vector3().add(a).add(b).add(c).divideScalar(3);
					const distance = eye.distanceTo(middle);
					raycaster.set(eye, middle.clone().sub(eye).normalize());
					const first = raycaster.intersectObject(both, false)[0] ?? null;
					if(first === null || first.distance > distance - .01) {
						bare++;
					}
				}
				return { front, bare };
			};

			// Une multichapelle de quatre nefs sur 36 m : la face intérieure d\'une nef du bord descend vers son chéneau, et le milieu
			// du sol de l\'abri passe sous son plan. Elle se double du même côté que les autres faces de la couverture
			const chapels = create([plan({ mode: "greenhouse", width: 36, beds: 0, planted: 0, decorGreenhouse: "chapel-4" })]);
			chapels.show(mid(chapels, 5), decorPath, camera);
			chapels.root.updateMatrixWorld(true);

			const chapelLinings = [];
			chapels.root.traverse(object => {
				if(object.isMesh && object.material === chapels.field.liningMaterial) {
					chapelLinings.push(object);
				}
			});

			const chapelFacing = [[0, 60], [45, 45], [60, 0]].map(eye => facing(chapelLinings[0], eye));
			chapels.dispose();

			const before = field.film.opacity;
			field.root.userData.gesture();
			field.update(2000, 0, camera, 0);
			field.update(4000, 0, camera, 0);

			emit({
				films: films.length,
				linings: linings.length,
				shared: linings.every(lining => films.some(film => film.parent === lining.parent && film.geometry.attributes.position.count === lining.geometry.attributes.position.count)),
				side: field.field.liningMaterial.side === THREE.FrontSide,
				opaque: field.field.liningMaterial.transparent === false && field.field.liningMaterial.opacity === 1,
				color: "#" + field.field.liningMaterial.color.getHexString(),
				facing: [[0, 60], [45, 45], [60, 0]].map(eye => facing(linings[0], eye)),
				chapelLinings: chapelLinings.length,
				chapelFacing,
				counted: TownField.count(field.root),
				hidden: (() => { linings.forEach(lining => { lining.visible = false; }); const count = TownField.count(field.root); linings.forEach(lining => { lining.visible = true; }); return count; })(),
				triangles: linings[0].geometry.attributes.position.count / 3,
				targets: field.getTargets().every(mesh => mesh.material === field.film),
				fogged: [Math.round(before * 100) / 100, Math.round(field.film.opacity * 100) / 100, field.field.liningMaterial.opacity]
			});

			field.dispose();
		');

		$this->assertEquals(1, $result['films'] ?? NULL, 'le champ a sa bâche');
		$this->assertEquals(1, $result['linings'] ?? NULL, 'elle a sa doublure');
		$this->assertTrue($result['shared'] ?? FALSE, 'la doublure prend les triangles de sa bâche, sous le même parent');
		$this->assertTrue($result['side'] ?? FALSE, 'la doublure ne se dessine que de face');
		$this->assertTrue($result['opaque'] ?? FALSE, 'la doublure est opaque');
		$this->assertEquals('#e9eee6', $result['color'] ?? NULL, 'de la couleur de la doublure');
		foreach(['sud', 'sud-est', 'est'] as $index => $side) {
			$facing = $result['facing'][$index] ?? [];
			$this->assertTrue(($facing['front'] ?? 0) > 0 and ($facing['bare'] ?? 1) === 0, 'vue du '.$side.', la doublure ne se dessine qu\'au fond de l\'abri, derrière une autre de ses faces, pignon compris ('.json_encode($facing).')');
		}
		$this->assertEquals(1, $result['chapelLinings'] ?? NULL, 'la multichapelle a sa doublure');
		foreach(['sud', 'sud-est', 'est'] as $index => $side) {
			$facing = $result['chapelFacing'][$index] ?? [];
			$this->assertTrue(($facing['front'] ?? 0) > 0 and ($facing['bare'] ?? 1) === 0, 'vue du '.$side.', la doublure de la multichapelle ne se dessine qu\'au fond, nefs du bord comprises ('.json_encode($facing).')');
		}
		$this->assertEquals(($result['hidden'] ?? 0) + ($result['triangles'] ?? 0), $result['counted'] ?? NULL, 'ses triangles comptent dans ceux du champ');
		$this->assertTrue($result['targets'] ?? FALSE, 'seule la bâche se clique');
		$this->assertEquals([.32, .88, 1], $result['fogged'] ?? NULL, 'la bâche s\'embue, la doublure reste opaque');

	}

	/**
	 * Une colonne se mesure sur le tracé de sa zone et les planches qui y sont montées (`getBands()`) : une planche non tracée
	 * qui se range hors de sa zone (`ScenePlanGeometry.arrange()`) garde sa place, et la zone voisine se range après elle, à
	 * une allée. Sur le plan `strayedPlan()`, la zone 3 a vingt planches qui sortent de 22 m de son bord est : rangée contre le
	 * seul tracé, elle les poserait sur la colonne voisine, comme e4 sur 19o dans la zone 932 de la 7.
	 */
	public function testColumnsHoldTheBedsOutsideTheirZone(): void {

		$result = $this->run('
			const G = ScenePlanGeometry;

			const measure = original => {

				const geometry = new ScenePlanGeometry(TownField.getBands([original])[0]);
				const beds = geometry.beds.map(bed => ({ zone: bed.zone, corners: geometry.corners(bed), bed }));

				let overlap = 0;
				let gap = Infinity;

				for(const one of beds) {
					for(const other of beds.filter(other => other.zone !== one.zone)) {
						overlap += ScenePlanGeometry.areaIn(one.corners, other.bed);
						gap = Math.min(gap, G.gap(one.corners, other.corners).distance);
					}
					for(const [id, outline] of geometry.zones) {
						if(id !== one.zone) {
							overlap += ScenePlanGeometry.areaIn(one.corners, G.minRectangle(outline));
							gap = Math.min(gap, G.gap(one.corners, outline).distance);
						}
					}
				}

				const outside = beds.filter(({ zone, corners }) => corners.some(q => G.inside(q, geometry.zones.get(zone)) === false)).length;

				return { overlap: Math.round(overlap * 100) / 100, gap: Math.round(gap * 100) / 100, outside, zones: geometry.zones.size };

			};

			emit({ strayed: measure(strayedPlan()), kept: measure(strayedPlan({ strayed: 0 })), alley: TownField.BAND_ALLEY });
		');

		$strayed = $result['strayed'] ?? [];

		$this->assertEquals(3, $strayed['zones'] ?? NULL, 'les trois zones tiennent dans le champ');
		$this->assertTrue(($strayed['outside'] ?? 0) >= 14, 'les planches rangées hors de leur zone y restent ('.($strayed['outside'] ?? 0).')');
		$this->assertEquals(0.0, (float)($strayed['overlap'] ?? 1), 'aucune planche ne se pose sur une autre zone ni sur ses planches');
		$this->assertTrue(($strayed['gap'] ?? 0) >= round($result['alley'] ?? INF, 2) - .01, 'une allée au moins sépare les planches d\'une zone de la zone voisine ('.($strayed['gap'] ?? '').' m contre '.round($result['alley'] ?? 0, 2).')');
		$this->assertTrue(($result['kept']['gap'] ?? 0) >= round($result['alley'] ?? INF, 2) - .01, 'sans planche hors de son tracé, une allée sépare toujours les zones');

	}

	/**
	 * Le hangar du bourg tient la tête de la première étagère du nord, comme dans la maquette (POC plan.js:633-635,
	 * 722-730) : les colonnes de cette étagère se rangent à une allée à l'ouest de lui (`getHangarRow()`), et celles du sud
	 * partent du bord est des zones (`EAST`), que la descente de la route laisse dégagé de sa terre. Il reste à l'ouest du
	 * plateau, hors de la route et des allées, porte au sud vers la route, et sa desserte part de la porte et rejoint la
	 * route.
	 */
	public function testHangarHeadsTheNorthShelf(): void {

		$result = $this->run('
			const measure = plans => {

				const field = create(plans);
				field.show(mid(field, 5), decorPath, camera);
				field.root.updateMatrixWorld(true);

				const [model] = field.hangar.children;
				const box = bounds(model);
				const inside = ([x, z]) => x > box.min.x && x < box.max.x && z > box.min.z && z < box.max.z;

				// La raquette du tracteur, quatrième placette de la cour, mord sur le plateau, où il roule
				const paths = earth(field.outline, "alley", "square", "road", "descent");
				const lane = earth(field.outline, "lane");
				const squares = TownField.getEarth(field.outline).filter(({ name }) => name === "yard").filter((yard, index) => index !== 3).flatMap(({ shapes }) => shapes);

				const [doorX, doorZ] = TownField.getHangarDoor(socle.baked.index.models);

				const measured = {
					hangar: [box.min.x, box.min.z, box.max.x, box.max.z],
					yard: Math.max(...corners([...lane, ...squares]).map(([x]) => x)),
					onPaths: corners(paths).filter(inside).length,
					door: [doorX, doorZ],
					center: model.position.z,
					fromDoor: onEarth(lane, doorX, doorZ - .5),
					toRoad: onEarth(earth(field.outline, "descent"), doorX, Math.max(...corners(lane).map(([, z]) => z)) - 1),
					triangles: TownField.count(model)
				};

				field.dispose();

				return measured;

			};

			// Deux colonnes de 20 m du plan sur un champ sans borne, leur bord est en x du bourg
			const shelve = () => {
				const columns = [1, 2].map(id => ({ id, cropped: 1, area: 400, width: 20, depth: 20 }));
				const places = TownField.getShelves(columns, 1000);
				return columns.map(({ id }) => places.get(id)).map(({ band, east }) => ({ band, east: TownField.EAST + east * TownField.SCALE }));
			};

			const real = { plan: measure([plan()]), seven: measure([seven()]), shelves: shelve() };

			// Les mutants : le hangar posé sur la descente de la route doit se voir sur ses chemins, et sans lui en tête de
			// l étagère, la première colonne du nord passerait sous lui
			const row = TownField.getHangarRow;
			TownField.getHangarRow = () => ({ level: 0, at: 0, east: TownField.BAND_ALLEY, west: TownField.BAND_ALLEY, depth: 0 });
			const headless = shelve();
			TownField.getHangarRow = row;

			TownField.HANGAR = { ...TownField.HANGAR, at: [-76.2, 20] };
			const descent = measure([plan()]);

			emit({
				...real,
				headless,
				descent: descent.onPaths,
				plateau: TownScene.PLATEAU[0],
				east: TownField.EAST,
				alley: TownField.BAND_ALLEY * TownField.SCALE,
				earth: TownField.getDescent() - TownRoads.FIELD / 2,
				triangles: socle.baked.index.models.hangar.triangles
			});
		');

		foreach(['plan', 'seven'] as $name) {

			$measured = $result[$name] ?? [];
			[$west, $north, $east, $south] = $measured['hangar'] ?? [0, 0, 0, 0];

			$this->assertTrue($east < ($result['plateau'] ?? -INF), $name.' : le hangar se tient à l\'ouest du plateau ('.round($east, 2).')');
			$this->assertEquals(0, $measured['onPaths'] ?? -1, $name.' : aucun point de la route ni des allées ne passe sous lui');
			$this->assertTrue(($measured['yard'] ?? INF) < ($result['plateau'] ?? -INF), $name.' : sa desserte et ses placettes non plus ('.round($measured['yard'] ?? 0, 2).')');

			[$doorX, $doorZ] = $measured['door'] ?? [0, 0];
			$this->assertTrue($doorX > $west and $doorX < $east and abs($doorZ - $south) < .6, $name.' : la porte est sur son pignon sud');
			$this->assertTrue($doorZ > ($measured['center'] ?? INF), $name.' : tournée vers la route');
			$this->assertTrue($measured['fromDoor'] ?? FALSE, $name.' : la desserte part de la porte');
			$this->assertTrue($measured['toRoad'] ?? FALSE, $name.' : et rejoint la route');
			$this->assertEquals($result['triangles'] ?? NULL, $measured['triangles'] ?? 0, $name.' : le hangar est celui de la paire commune, entier');

		}

		$hangarWest = $result['plan']['hangar'][0] ?? 0;
		[$first, $second] = $result['shelves'] ?? [[], []];

		$this->assertEquals('north', $first['band'] ?? NULL, 'la première colonne prend l\'étagère du nord');
		$this->assertEquals(round($hangarWest - ($result['alley'] ?? 0), 2), round($first['east'] ?? 0, 2), 'à une allée à l\'ouest du hangar, qui en tient la tête');
		$this->assertEquals(['south', round($result['east'] ?? 0, 2)], [$second['band'] ?? NULL, round($second['east'] ?? 0, 2)], 'la deuxième prend la tête du sud, au bord est des zones');
		$this->assertTrue(($result['earth'] ?? -INF) > ($result['east'] ?? INF), 'entre le bord est des zones et la terre de la descente, un écart ('.round(($result['earth'] ?? 0) - ($result['east'] ?? 0), 2).' m)');

		$this->assertTrue(($result['descent'] ?? 0) > 0, 'posé sur la descente, il se verrait sur la route : la mesure mord');
		$this->assertTrue(($result['headless'][0]['east'] ?? -INF) > $hangarWest, 'sans le hangar en tête, la première colonne du nord passerait sous lui : la mesure mord');

	}

	public function testHangarIsMountedOnceAndOnlyWithAPlan(): void {

		$result = $this->run('
			const field = create([plan()], { months: ["2026-12", "2027-01"] });
			const hangar = field.hangar;

			const present = () => field.root.children.filter(child => child === hangar).length;

			field.show(mid(field, 0), decorPath, camera);
			const planted = present();

			// 2027 n\'a pas de plan : la saison se démonte et laisse sa place vide, le hangar reste
			field.show(mid(field, 1), decorPath, camera);
			const empty = { hangar: present(), season: field.field };

			field.show(mid(field, 0), decorPath, camera);
			const back = { same: field.hangar === hangar, count: present() };

			const geometries = [];
			hangar.traverse(object => {
				if(object.isMesh) {
					geometries.push(object.geometry);
				}
			});

			let disposed = 0;
			geometries.forEach(geometry => geometry.addEventListener("dispose", () => disposed++));

			field.dispose();

			const drawn = create([], { champ: true });
			drawn.show(mid(drawn, 5), decorPath, camera);

			emit({ planted, empty, back, disposed, geometries: geometries.length, children: field.root.children.length, without: drawn.hangar });
		');

		$this->assertEquals(1, $result['planted'] ?? NULL, 'avec un plan, le hangar est posé une fois');
		$this->assertEquals(1, $result['empty']['hangar'] ?? NULL, 'il reste quand une saison sans plan laisse sa place vide');
		$this->assertTrue(array_key_exists('empty', $result) and $result['empty']['season'] === NULL, 'cette saison n\'a pas de champ monté');
		$this->assertTrue(($result['back']['same'] ?? FALSE) and ($result['back']['count'] ?? 0) === 1, 'le retour à une saison plantée garde le même hangar, une fois');
		$this->assertTrue(($result['geometries'] ?? 0) > 0 and ($result['disposed'] ?? 0) === ($result['geometries'] ?? -1), 'le retrait libère toutes ses géométries ('.($result['disposed'] ?? 0).' sur '.($result['geometries'] ?? 0).')');
		$this->assertEquals(0, $result['children'] ?? NULL, 'et vide le champ');
		$this->assertTrue(array_key_exists('without', $result) and $result['without'] === NULL, 'sans plan, pas de hangar');

	}

	/**
	 * Le hangar est un bâtiment du bourg (REN-07, 12 ; POC main.js:126, modeles.js:93) : sa boite, celle du modèle seul,
	 * compte parmi celles où l'œil n'entre pas (`TownStop`), et toutes ses pièces portent la matière à deux faces des murs,
	 * dont le dedans se voit par la porte ouverte. Rien ne s'en coupe en zoomant (décidé le 2026-11-01). Sa desserte n'en
	 * est pas : elle se peint avec la terre du bourg (`TownField.getEarth()`). Le champ dessiné, sans hangar, n'ajoute aucune
	 * boite.
	 */
	public function testHangarStandsAsTheBuildings(): void {

		$result = $this->run('
			const field = create([plan()]);
			const [model, ...yard] = field.hangar.children;
			const parts = [];
			model.traverse(object => {
				if(object.isMesh) {
					parts.push(object);
				}
			});

			const [box] = field.walls.boxes;
			const modelBox = new THREE.Box3().setFromObject(model);

			const drawn = create([], { champ: true });

			emit({
				boxes: field.walls.boxes.length,
				model: box !== undefined && box.equals(modelBox),
				walls: parts.filter(part => part.material.side === THREE.DoubleSide && [...field.walls.materials.values()].includes(part.material)).length,
				cut: parts.filter(part => (part.material.clippingPlanes ?? []).length > 0).length,
				parts: parts.length,
				yard: yard.length,
				drawn: drawn.walls.boxes.length
			});
		');

		$this->assertEquals(1, $result['boxes'] ?? NULL, 'le hangar ajoute une boite, une seule');
		$this->assertTrue($result['model'] ?? FALSE, 'celle du modèle du hangar, sans la desserte');
		$this->assertTrue(($result['parts'] ?? 0) > 0 and ($result['walls'] ?? -1) === ($result['parts'] ?? 0), 'toutes ses pièces sont des murs à deux faces ('.($result['walls'] ?? 0).' sur '.($result['parts'] ?? 0).')');
		$this->assertEquals(0, $result['cut'] ?? NULL, 'aucune pièce du hangar ne se coupe');
		$this->assertEquals(0, $result['yard'] ?? NULL, 'le hangar ne porte que son modèle, sa desserte est dans la terre du bourg');
		$this->assertEquals(0, $result['drawn'] ?? NULL, 'le champ dessiné n\'a pas de hangar');

	}

	/**
	 * Les vantaux du hangar coulissent sur leur rail (DET-21, Q7 de R10e) : fermés à 0, ils glissent tous deux vers l'ouest
	 * d'une largeur de vantail à 1, le droit à la place du gauche, sans rien déplacer d'autre du modèle. Ils suivent
	 * l'ouverture que la scène leur donne, celle des portes de la camionnette au seuil.
	 */
	public function testHangarLeavesSlideAlongTheirRail(): void {

		$result = $this->run('
			const field = create([plan()], { months: ["2026-12"] });
			const [model] = field.hangar.children;
			const edge = mesh => {
				mesh.geometry.computeBoundingBox();
				return Math.round((mesh.geometry.boundingBox.min.x + mesh.position.x) * 1000) / 1000;
			};
			const slid = opening => {
				field.update(1000, opening, camera, 0);
				return {
					leaves: TownField.LEAVES.map(name => Math.min(...model.children.filter(mesh => mesh.name === name).map(edge))),
					moved: model.children.filter(mesh => mesh.position.x !== 0).length
				};
			};
			emit({ shut: slid(0), half: slid(.5), open: slid(1), count: field.leaves.length, named: model.children.filter(mesh => TownField.LEAVES.includes(mesh.name)).length });
		');

		[$left, $right] = $result['shut']['leaves'] ?? [0, 0];

		$this->assertEquals(4, $result['count'] ?? NULL, 'les quatre pièces des deux vantaux, panneau et traverse de chacun, coulissent');
		$this->assertEquals($result['named'] ?? NULL, $result['count'] ?? NULL, 'et elles seules');
		$this->assertTrue($right > $left, 'fermé, le vantail droit est à l\'est du gauche');
		$this->assertEquals(0, $result['shut']['moved'] ?? NULL, 'fermé, rien ne bouge');
		$this->assertEquals([round($left - ($right - $left) / 2, 3), round($right - ($right - $left) / 2, 3)], $result['half']['leaves'] ?? [], 'à moitié ouvert, chacun a glissé d\'une demi-largeur vers l\'ouest');
		$this->assertEquals([round(2 * $left - $right, 3), round($left, 3)], $result['open']['leaves'] ?? [], 'ouvert, le gauche a glissé d\'une largeur et le droit a pris sa place');

	}

	/**
	 * Les vantaux du hangar s'ouvrent à l'œil qui approche de sa porte (`TownField.APPROACH`, lot porte-hangar) : fermés à
	 * 70 m du pied de la porte, ouverts à 40 m au bout de leur course (`SWING`), encore ouverts à 55 m en revenant de
	 * 40 m, refermés au-delà de 60 m. La course prend son temps, et se fait d'un coup sous `prefers-reduced-motion`.
	 * L'ouverture que demandent les véhicules s'y ajoute, la plus grande des deux l'emportant, et le fond de la porte
	 * (`BACK`) se retire dès qu'ils s'entrouvrent.
	 */
	public function testHangarOpensAsTheEyeApproaches(): void {

		$result = $this->run('
			const [doorX, doorZ] = TownField.getHangarDoor(TownField.HANGARS);

			// Un œil à `distance` mètres du pied de la porte, au sud et en hauteur, comme la vue du bourg qui avance vers elle
			const eye = distance => ({ position: new THREE.Vector3(doorX, distance * Math.sin(.6), doorZ + distance * Math.cos(.6)) });

			// L\'ouverture rendue, lue sur le premier vantail, et si le fond de la porte se voit, après `seconds` secondes d\'images
			// de `step` secondes, une au moins, à `distance` mètres, les véhicules demandant `opening`
			const hold = (field, distance, seconds, opening = 0, step = .016) => {
				for(let frame = 0; frame < Math.max(1, Math.round(seconds / step)); frame++) {
					field.update(1000 + frame * step * 1000, opening, eye(distance), step);
				}
				return { open: Math.round(-field.leaves[0].position.x / field.slide * 100) / 100, back: field.backs.every(mesh => mesh.visible) };
			};

			const walk = create([plan()], { months: ["2026-12"] });

			const far = hold(walk, 70, 1);
			const halfway = hold(walk, 40, .4);
			const near = hold(walk, 40, 1);
			const between = hold(walk, 55, 2);
			const away = hold(walk, 61, 1);
			const back = hold(walk, 55, 2);

			const still = create([plan()], { months: ["2026-12"], moving: false });
			hold(still, 70, 0);

			// La même approche en images de 50 ms : la course suit le temps passé, pas le nombre d\'images
			const coarse = create([plan()], { months: ["2026-12"] });
			hold(coarse, 70, 0);

			const van = create([plan()], { months: ["2026-12"] });

			emit({
				backs: walk.backs.length,
				far, halfway, near, between, away, back,
				still: hold(still, 40, 0),
				coarse: hold(coarse, 40, .4, 0, .05),
				van: hold(van, 70, .5, 1),
				both: hold(van, 40, 1, .3)
			});
		');

		$this->assertEquals(1, $result['backs'] ?? NULL, 'le modèle porte un fond de porte à retirer');
		$this->assertEquals(['open' => 0, 'back' => TRUE], $result['far'] ?? NULL, 'à 70 m, les vantaux sont fermés sur le fond de la porte');
		$this->assertTrue(($result['halfway']['open'] ?? 0) > 0 and ($result['halfway']['open'] ?? 1) < 1, 'à 40 m, ils s\'ouvrent sur leur course ('.json_encode($result['halfway'] ?? NULL).' au bout de 0,4 s)');
		$this->assertEquals($result['halfway'] ?? NULL, $result['coarse'] ?? [], 'au même point de leur course en images de 50 ms qu\'en images de 16 ms');
		$this->assertEquals(['open' => 1, 'back' => FALSE], $result['near'] ?? NULL, 'puis sont grands ouverts, le fond retiré');
		$this->assertEquals(['open' => 1, 'back' => FALSE], $result['between'] ?? NULL, 'à 55 m en revenant de 40 m, ils restent ouverts');
		$this->assertEquals(['open' => 0, 'back' => TRUE], $result['away'] ?? NULL, 'au-delà de 60 m, ils se referment');
		$this->assertEquals(['open' => 0, 'back' => TRUE], $result['back'] ?? NULL, 'et à 55 m en revenant de loin, ils restent fermés');
		$this->assertEquals(['open' => 1, 'back' => FALSE], $result['still'] ?? NULL, 'sous prefers-reduced-motion, ils s\'ouvrent d\'un coup');
		$this->assertEquals(['open' => 1, 'back' => FALSE], $result['van'] ?? NULL, 'l\'œil loin, ils s\'ouvrent à ce que demandent les véhicules');
		$this->assertEquals(['open' => 1, 'back' => FALSE], $result['both'] ?? NULL, 'l\'œil près, ils s\'ouvrent en grand quand les véhicules ne les demandent qu\'entrouverts');

	}

	/**
	 * Ce que le bourg lit du modèle du hangar avant que la paire commune n'arrive (`TownField.HANGARS`) est ce que la
	 * cuisson porte : sa boite et son ancre `porte`.
	 */
	public function testHangarsMatchTheBake(): void {

		$result = $this->run('
			const { models } = socle.baked.index;
			const cooked = slug => ({ box: models[slug].box, porte: models[slug].anchors?.porte ?? null });
			const kept = slug => ({ box: TownField.HANGARS[slug].box, porte: TownField.HANGARS[slug].anchors.porte ?? null });

			emit({
				slugs: Object.keys(TownField.HANGARS),
				baked: Object.fromEntries(Object.keys(TownField.HANGARS).map(slug => [slug, cooked(slug)])),
				kept: Object.fromEntries(Object.keys(TownField.HANGARS).map(slug => [slug, kept(slug)]))
			});
		');

		$this->assertEquals(['hangar'], $result['slugs'] ?? NULL, 'le modèle du hangar du bourg, seul');
		$this->assertEquals($result['baked'] ?? NULL, $result['kept'] ?? [], 'sa boite et sa porte sont celles de la cuisson');

	}

	/**
	 * La cour du hangar se pose au pied de sa porte, sans plan : la desserte de la porte à la route, que la route croise à
	 * l'abscisse de la porte, onde comprise, et les placettes de `YARD` autour de la porte, puis le tas de la récolte à
	 * `TownHarvest.PILE`.
	 */
	public function testYardStandsAtTheHangarDoor(): void {

		$result = $this->run('
			const yard = TownField.getYard();

			const [doorX, doorZ] = TownField.getHangarDoor(socle.baked.index.models);
			const { radius, lines: [[, corner]] } = TownRoads.PARTS.field;
			const road = TownMotion.round([...TownField.getRoute(), corner], radius);
			const crossing = road.findIndex(([x]) => x >= doorX);
			const [[x1, z1], [x2, z2]] = [road[crossing - 1], road[crossing]];
			const roadZ = z1 + (z2 - z1) * (doorX - x1) / (x2 - x1) + TownField.getWave(doorX);

			emit({
				lane: yard.lane,
				wantedLane: [[doorX, doorZ - 1], [doorX + .8, (doorZ + roadZ) / 2], [doorX, roadZ]],
				squares: yard.squares,
				wantedSquares: TownField.YARD.squares.map(([x, z, reach, draw]) => [doorX + x, doorZ + z, reach, draw]),
				pile: [yard.pile, TownHarvest.PILE]
			});
		');

		$this->assertEquals($result['wantedLane'] ?? NULL, $result['lane'] ?? [], 'la desserte va du pied de sa porte à la route');
		$this->assertEquals($result['wantedSquares'] ?? NULL, $result['squares'] ?? [], 'les placettes sont au pied de sa porte');
		$this->assertEquals($result['pile'][1] ?? NULL, $result['pile'][0] ?? [], 'le tas est à TownHarvest.PILE');

	}

	public function testHensPeckAtTheFootOfTheHangar(): void {

		$result = $this->run('
			const field = create([seven()]);
			field.show(mid(field, 5), decorPath, camera);
			field.root.updateMatrixWorld(true);

			const box = bounds(field.hangar.children[0]);
			field.dispose();

			const [x, z] = TownAnimals.getHens(false);
			// Au plus loin de leur fuite, chacune s\'écarte du centre du groupe de FLEE_REACH dans son axe (`updateHens()`)
			const fled = TownAnimals.HENS.hens.map(([dx, dz]) => x + dx * (1 + TownAnimals.FLEE_REACH / Math.hypot(dx, dz)));
			const west = Math.min(...fled);
			const east = Math.max(...fled);

			emit({
				gap: box.min.x - x,
				share: (z - box.min.z) / (box.max.z - box.min.z),
				// Le bord est de la première colonne du nord, à une allée du flanc ouest du hangar (`getShelves()`)
				west, edge: box.min.x - TownField.BAND_ALLEY * TownField.SCALE,
				clear: east < box.min.x,
				// L\'allée de cette colonne, où passe une brouette de `BARROW_CLEAR` de large (`getAlleys()`), au milieu de la leur
				lane: Math.min(...TownAnimals.HENS.hens.map(([dx]) => x + dx)) - (box.min.x - TownField.BAND_ALLEY * TownField.SCALE / 2),
				barrow: TownPeople.BARROW_CLEAR,
				plateau: TownAnimals.getHens(true),
				at: TownAnimals.HENS.at
			});
		');

		$this->assertEquals(3.2, round($result['gap'] ?? 0, 1), 'avec un plan, les poules picorent à 3,2 m du flanc ouest du hangar, comme dans la maquette');
		$this->assertEquals(.55, round($result['share'] ?? 0, 2), 'aux 55 centièmes de sa longueur depuis le fond');
		$this->assertTrue(($result['west'] ?? -INF) > ($result['edge'] ?? INF), 'égaillées, elles restent dans l\'allée entre le hangar et la première colonne du nord ('.round($result['west'] ?? 0, 2).' contre '.round($result['edge'] ?? 0, 2).')');
		$this->assertTrue($result['clear'] ?? FALSE, 'sans entrer dans le hangar');
		$this->assertTrue(($result['lane'] ?? 0) >= ($result['barrow'] ?? INF), 'à leur place, aucune n\'est sur le passage d\'une brouette dans cette allée (au plus près à '.round($result['lane'] ?? 0, 2).' m de son axe)');
		$this->assertEquals($result['at'] ?? NULL, $result['plateau'] ?? [], 'sans plan, elles gardent leur place sur le plateau');

	}

	/**
	 * Le tour du tracteur, de la raquette du hangar au quai, passe à l'écart du hangar, du tas plein, de celui qui charge et
	 * de la cour des brouettes, et reste à l'est du bord des zones (`EAST`). Il roule sur la terre de la cour, dont il
	 * partage l'aire de demi-tour avec la camionnette, sans la croiser (Vehicles). Sans plan, le garage reste hors du tour
	 * du tracteur de la ferme et de celui du camion. Se mesurent les coins et les milieux des deux boites que pose
	 * `TownVehicles.placeAt()`, celle du tracteur et celle de sa remorque, tous les 25 cm du tour.
	 */
	public function testTractorTourKeepsClearOfTheField(): void {

		$result = $this->run('
			const models = socle.baked.index.models;
			const rim = ([[west, , north], [east, , south]]) => [-1, 0, 1].flatMap(i => [-1, 0, 1].filter(j => i !== 0 || j !== 0).map(j => [(west + east) / 2 + i * (east - west) / 2, (north + south) / 2 + j * (south - north) / 2]));

			const toBox = ([x, z], { min, max }) => {
				const outside = Math.hypot(Math.max(min.x - x, 0, x - max.x), Math.max(min.z - z, 0, z - max.z));
				return (outside > 0) ? outside : -Math.min(x - min.x, max.x - x, z - min.z, max.z - z);
			};

			// L écart d un point à la boite d un modèle posé en `[x, z, cap]` à `size`, lu dans le repère du modèle
			const toModel = ([pointX, pointZ], slug, [x, z, yaw], size) => {
				const dx = (pointX - x) / size;
				const dz = (pointZ - z) / size;
				const [[west, , north], [east, , south]] = models[slug].box;
				const [u, w] = [dx * Math.cos(yaw) - dz * Math.sin(yaw), dx * Math.sin(yaw) + dz * Math.cos(yaw)];
				return toBox([u, w], { min: { x: west, z: north }, max: { x: east, z: south } }) * size;
			};

			// Les points du bord des boites d un trajet, tous les 25 cm
			const sweepOf = ({ models: slugs, points, radius, cusps = [] }) => {
				const path = TownMotion.getPath(points, radius, cusps);
				const rims = slugs.map(slug => rim(models[slug].box));
				const place = ([x, z, yaw], corners, scale) => corners.map(([u, w]) => [x + (u * Math.cos(yaw) + w * Math.sin(yaw)) * scale, z + (w * Math.cos(yaw) - u * Math.sin(yaw)) * scale]);
				return Array.from({ length: Math.floor(path.length / .25) + 1 }, (_, step) => TownVehicles.placeAt({ path, trips: [], rest: step * .25 }, 5).slice(0, rims.length).flatMap((pose, index) => place(pose, rims[index], TownVehicles.SCALES[slugs[index]]))).flat();
			};

			const gapOf = (points, slug, pose, size) => Math.min(...points.map(point => toModel(point, slug, pose, size)));
			const { GARAGE, ROUTES } = TownVehicles;
			const { HANGAR } = TownField;
			const points = sweepOf(ROUTES.tractor);

			// Le tas plein, la boite de ses caisses au pas qui les sépare ; celui qui charge, le cercle qui contient sa boite
			// cuite ; la cour des brouettes, la troisième placette, aplatie par son tirage
			const [[minX, minY, minZ], [maxX, maxY, maxZ]] = models.caisse.box;
			const crate = TownVehicles.CRATE / (maxX - minX) * TownPeople.SCALE;
			const size = [maxX - minX, maxY - minY, maxZ - minZ].map(length => length * crate * TownHarvest.GAP);
			const spots = Array.from({ length: TownHarvest.MOST }, (_, index) => TownHarvest.getPileSpot(size, index));
			const pile = { min: { x: Math.min(...spots.map(([x]) => x)) - size[0] / 2, z: Math.min(...spots.map(([, , z]) => z)) - size[2] / 2 }, max: { x: Math.max(...spots.map(([x]) => x)) + size[0] / 2, z: Math.max(...spots.map(([, , z]) => z)) + size[2] / 2 } };
			const body = models[TownPeople.CAST.loader].box;
			const loader = Math.hypot(...[0, 2].map(axis => Math.max(...body.map(corner => Math.abs(corner[axis]))))) * TownPeople.SCALE;
			const [yardX, yardZ, yardReach, yardDraw] = TownField.getYard().squares[2];

			const drawn = sweepOf(ROUTES.tractor.drawn);
			const truck = sweepOf(ROUTES.truck);

			emit({
				hangar: gapOf(points, HANGAR.model, [...HANGAR.at, HANGAR.turn], HANGAR.scale),
				pile: Math.min(...points.map(point => toBox(point, pile))),
				loader: Math.min(...points.map(([x, z]) => Math.hypot(x - TownPeople.POSTS.loader.at[0], z - TownPeople.POSTS.loader.at[1]))) - loader,
				yard: Math.min(...points.map(([x, z]) => Math.hypot(x - yardX, (z - yardZ) / (.78 + .2 * Math.sin(yardDraw))))) - yardReach,
				field: Math.min(...points.map(([x]) => x)) - TownField.EAST,
				garageFarm: gapOf(drawn, GARAGE.model, GARAGE.drawn, GARAGE.scale),
				garageTruck: gapOf(truck, GARAGE.model, GARAGE.drawn, GARAGE.scale)
			});
		');

		$labels = [
			'hangar' => 'l\'attelage ne touche pas le hangar',
			'pile' => 'ni le tas plein',
			'loader' => 'ni celui qui charge',
			'yard' => 'ni la cour des brouettes',
			'field' => 'et reste à l\'est du bord des zones',
			'garageFarm' => 'sans plan, le garage est hors du tour du tracteur de la ferme',
			'garageTruck' => 'et du tour du camion'
		];

		foreach($labels as $key => $label) {
			$this->assertTrue(($result[$key] ?? -INF) > 0, $label.' ('.round($result[$key] ?? 0, 2).' m)');
		}

	}

	/**
	 * La camionnette descend au champ sur sa terre : hors du plateau, les quatre coins de sa caisse restent sur la route du
	 * champ ou la cour du hangar, d'un bout à l'autre de son trajet, virages de la descente compris. La
	 * route s'y arrondit sur 12 m (`TownRoads.PARTS.field.radius`) : une file tracée d'équerre la ferait rouler dans l'herbe.
	 * Les coins se lisent tous les 5 cm : tous les 25 cm, un coin qui sortait de 2 cm au virage du hangar passait entre deux
	 * lectures.
	 */
	public function testVanKeepsToTheFieldRoad(): void {

		$result = $this->run('
			const [[west, , north], [east, , south]] = socle.baked.index.models.utilitaire.box;
			const scale = TownVehicles.SCALES.utilitaire;

			const measure = (built, points, cusps = []) => {

				const field = create([built]);
				field.show(mid(field, 5), decorPath, camera);
				field.root.updateMatrixWorld(true);

				const ground = TownField.getEarth(field.outline).flatMap(({ shapes }) => shapes);
				const on = ([x, z]) => onEarth(ground, x, z);

				const path = TownMotion.getPath(points, TownVehicles.ROUTES.van.radius, cusps);
				const off = [];

				for(let distance = 0; distance <= path.length; distance += .05) {
					const [x, z, yaw] = path.at(distance);
					const corners = [west, east].flatMap(u => [north, south].map(w => [x + (u * Math.cos(yaw) + w * Math.sin(yaw)) * scale, z + (w * Math.cos(yaw) - u * Math.sin(yaw)) * scale]));
					off.push(...corners.filter(([cornerX]) => cornerX < TownScene.PLATEAU[0]).filter(corner => on(corner) === false));
				}

				field.dispose();

				return off.length;

			};

			// Le mutant : la descente tracée d équerre, à -79 de x, comme avant que la file suive les virages de la route
			const square = [[36, 22], [39, 22], [39, TownRoads.SOUTH + 1], [-79, TownRoads.SOUTH + 1], [-79, 6.8], [-83.8, 6.8], [-83.8, -6.5], [-77.8, -6.5], [-77.8, 3], [-79, 6.8], [-79, TownRoads.SOUTH + 1], [39, TownRoads.SOUTH + 1]];

			emit({
				plan: measure(plan(), TownVehicles.ROUTES.van.points, TownVehicles.ROUTES.van.cusps),
				seven: measure(seven(), TownVehicles.ROUTES.van.points, TownVehicles.ROUTES.van.cusps),
				square: measure(plan(), square)
			});
		');

		$this->assertEquals(0, $result['plan'] ?? -1, 'plan : aucun coin de la caisse ne sort de la terre hors du plateau');
		$this->assertEquals(0, $result['seven'] ?? -1, 'seven : non plus');
		$this->assertTrue(($result['square'] ?? 0) > 0, 'une descente tracée d\'équerre sortirait de la route ('.($result['square'] ?? 0).' coins dans l\'herbe)');

	}

	/**
	 * Au hangar, la camionnette recule de la route du champ jusqu'au seuil, sur des virages de 3,5 m (CHE-22). Le coin de sa
	 * caisse, balayé sur tout le tour, de la route du champ au seuil puis de nouveau à la route, reste à l'écart du tas
	 * plein, du corps de celui qui charge et de la cour des brouettes.
	 */
	public function testVanTurnsClearOfThePileTheLoaderAndTheYard(): void {

		$result = $this->run('
			const { models } = socle.baked.index;
			const [[west, , north], [east, , south]] = models.utilitaire.box;
			const scale = TownVehicles.SCALES.utilitaire;

			// Le tas plein : la boite de ses caisses, au pas qui les sépare
			const [[minX, minY, minZ], [maxX, maxY, maxZ]] = models.caisse.box;
			const crate = TownVehicles.CRATE / (maxX - minX) * TownPeople.SCALE;
			const size = [maxX - minX, maxY - minY, maxZ - minZ].map(length => length * crate * TownHarvest.GAP);
			const spots = Array.from({ length: TownHarvest.MOST }, (_, index) => TownHarvest.getPileSpot(size, index));
			const pile = [[Math.min(...spots.map(([x]) => x)) - size[0] / 2, Math.min(...spots.map(([, , z]) => z)) - size[2] / 2], [Math.max(...spots.map(([x]) => x)) + size[0] / 2, Math.max(...spots.map(([, , z]) => z)) + size[2] / 2]];

			// Celui qui charge : le cercle qui contient sa boite cuite, quel que soit son cap
			const body = models[TownPeople.CAST.loader].box;
			const loader = Math.hypot(...[0, 2].map(axis => Math.max(...body.map(corner => Math.abs(corner[axis]))))) * TownPeople.SCALE;

			// La cour des brouettes, troisième placette devant la porte, aplatie par son tirage
			const [yardX, yardZ, yardReach, yardDraw] = TownField.getYard().squares[2];

			// Le tour au hangar, de l entrée de la route du champ dans l aire à sa sortie
			const { points, radius, cusps, stops } = TownVehicles.ROUTES.van;
			const path = TownMotion.getPath(points, radius, cusps);
			const outline = [];

			for(let distance = 0; distance <= path.length; distance += .1) {
				const [x, z, yaw] = path.at(distance);
				if(z > stops[0][1]) {
					continue;
				}
				for(const [u, w] of [[west, north], [east, north], [east, south], [west, south], [west, north]].flatMap((corner, index, corners) => (index === 0) ? [] : Array.from({ length: 10 }, (_, step) => corners[index - 1].map((value, axis) => value + (corner[axis] - value) * step / 10)))) {
					outline.push([x + (u * Math.cos(yaw) + w * Math.sin(yaw)) * scale, z + (w * Math.cos(yaw) - u * Math.sin(yaw)) * scale]);
				}
			}

			emit({
				radius,
				pile: Math.min(...outline.map(([x, z]) => Math.hypot(Math.max(pile[0][0] - x, 0, x - pile[1][0]), Math.max(pile[0][1] - z, 0, z - pile[1][1])))),
				loader: Math.min(...outline.map(([x, z]) => Math.hypot(x - TownPeople.POSTS.loader.at[0], z - TownPeople.POSTS.loader.at[1]))) - loader,
				yard: Math.min(...outline.map(([x, z]) => Math.hypot(x - yardX, (z - yardZ) / (.78 + .2 * Math.sin(yardDraw))))) - yardReach
			});
		');

		$this->assertEquals(3.5, $result['radius'] ?? NULL, 'l\'aire de la porte de la maquette, 3,5 m');

		foreach(['pile' => 'du tas plein', 'loader' => 'de celui qui charge', 'yard' => 'de la cour des brouettes'] as $key => $label) {
			$this->assertTrue(($result[$key] ?? -INF) > 0, 'le coin balayé reste à l\'écart '.$label.' ('.round($result[$key] ?? 0, 2).' m)');
		}

	}

	/**
	 * Les quatre pousseurs vont chercher la récolte sur leur terre : de leur poste dans la cour qui touche la route du
	 * champ, chacun jusqu'au bout de sa file (`getHaul()`). Ils restent sur la terre jusqu'à l'arrivée de la route dans le
	 * champ (`getRoute()`), à l'est du poste le plus à l'ouest, comme jusqu'à une allée à l'ouest de tous les postes, le cas où
	 * le plus à l'ouest prend la file la plus au nord et où deux trajets restent à plus d'un mètre l'un de l'autre. Pour une
	 * allée plus à l'est, il revient sur ses pas, et ne part que si son chemin laisse ses voisins rangés (`TownPeople.loop()`).
	 * Sur sa file, chacun suit l'onde de la route (CHE-34). La camionnette ne va jamais aussi loin à l'ouest qu'eux.
	 */
	public function testPushersWalkTheEarthToTheFieldEdge(): void {

		$result = $this->run('
			const measure = built => {

				const field = create([built]);
				// À l\'ouest de tous les postes : une allée plus à l\'est ramène le plus à l\'ouest sur ses pas, à portée du poste
				// voisin, et aucun écart entre trajets ne tient plus
				const reach = Math.min(TownField.getRoute()[0][0], ...TownPeople.PUSHERS.map(role => TownPeople.POSTS[role].at[0] - 2));
				field.show(mid(field, 5), decorPath, camera);
				field.root.updateMatrixWorld(true);

				const ground = TownField.getEarth(field.outline).flatMap(({ shapes }) => shapes);
				const on = ([x, z]) => onEarth(ground, x, z);

				const paths = TownPeople.PUSHERS.map(role => TownMotion.getPath(TownPeople.getHaul(role, reach), TownPeople.BEND));
				const walks = paths.map(path => Array.from({ length: Math.floor(path.length / .25) + 1 }, (_, step) => path.at(step * .25)));

				const arrival = TownPeople.PUSHERS.map(role => TownMotion.getPath(TownPeople.getHaul(role, TownField.getRoute()[0][0]), TownPeople.BEND));
				const arriving = arrival.map(path => Array.from({ length: Math.floor(path.length / .25) + 1 }, (_, step) => path.at(step * .25)));

				const measured = {
					off: [...walks, ...arriving].flat().filter(point => on(point) === false).length,
					reach,
					// Le bout de chaque trajet, hors de l onde de la route
					ends: paths.map(path => path.at(path.length)).map(([x, z]) => [x, z - TownField.getWave(x)]),
					// Le plus grand écart à l onde, sur la file, à plus d un mètre et demi à l ouest du poste, hors du tournant
					wave: Math.max(...TownPeople.PUSHERS.flatMap((role, index) => {
						const lane = TownField.getBarrowLane(TownPeople.GESTURES[role].lane);
						return walks[index].filter(([x]) => x < TownPeople.POSTS[role].at[0] - 1.5).map(([x, z]) => Math.abs(z - lane - TownField.getWave(x)));
					})),
					east: Math.max(...walks.flat().map(([x]) => x)),
					// Le plus court écart entre deux trajets, sur toutes les paires, sans étaler les produits croisés, trop longs pour
					// les arguments d une fonction
					apart: walks.reduce((least, points, index) => walks.slice(index + 1).reduce((pair, others) => points.reduce((near, [x, z]) => others.reduce((closest, [otherX, otherZ]) => Math.min(closest, Math.hypot(x - otherX, z - otherZ)), near), pair), least), Infinity)
				};

				field.dispose();

				return measured;

			};

			// Le bord ouest de la caisse de la camionnette, au plus loin qu elle va : son point le plus à l ouest, moins sa
			// demi-diagonale, quel que soit son cap
			const [[minX, , minZ], [maxX, , maxZ]] = socle.baked.index.models.utilitaire.box;
			const van = Math.min(...TownVehicles.ROUTES.van.points.map(([x]) => x)) - Math.hypot(maxX - minX, maxZ - minZ) / 2 * TownVehicles.SCALES.utilitaire;

			emit({
				plan: measure(plan()),
				seven: measure(seven()),
				van,
				lanes: TownPeople.PUSHERS.map(role => TownField.getBarrowLane(TownPeople.GESTURES[role].lane)),
				posts: TownPeople.PUSHERS.map(role => TownPeople.POSTS[role].at[0])
			});
		');

		$lanes = $result['lanes'] ?? [];
		$posts = $result['posts'] ?? [];

		$sorted = $lanes;
		sort($sorted);
		$this->assertEquals($sorted, $lanes, 'plus le poste est à l\'est, plus la file est au sud');
		$this->assertEquals(count($posts), count(array_unique($posts)), 'un poste par pousseur');

		foreach(['plan', 'seven'] as $name) {

			$measured = $result[$name] ?? [];

			$this->assertEquals(0, $measured['off'] ?? -1, $name.' : aucun ne quitte jamais la terre');
			$this->assertEquals(array_map(fn($lane) => round($lane, 6), $lanes), array_map(fn($end) => round($end[1], 6), $measured['ends'] ?? []), $name.' : chacun va au bout de sa file');
			$this->assertEquals(array_fill(0, count($lanes), round($measured['reach'] ?? 0, 6)), array_map(fn($end) => round($end[0], 6), $measured['ends'] ?? []), $name.' : jusqu\'à l\'abscisse visée, à l\'ouest des postes');
			$this->assertTrue(($measured['wave'] ?? INF) < .1, $name.' : chacun suit l\'onde de la route sur sa file, à '.round($measured['wave'] ?? 0, 3).' m près');
			$this->assertTrue(($measured['apart'] ?? 0) > 1, $name.' : deux trajets restent à plus d\'un mètre ('.round($measured['apart'] ?? 0, 2).' m)');
			$this->assertTrue(($result['van'] ?? -INF) > ($measured['east'] ?? INF), $name.' : la caisse de la camionnette reste à l\'est de leurs trajets ('.round($result['van'] ?? 0, 2).' contre '.round($measured['east'] ?? 0, 2).')');

		}

	}

	/**
	 * Joue un scénario sous node avec les fichiers de la scène chargés comme le navigateur les charge, three, la paire commune
	 * et le socle des cultures, et rend ce qu'il émet. Le scénario dispose de `create(plans, options)`, qui monte un `TownField`
	 * sur l'enveloppe de ses plans, de `plan(options)`, qui écrit un plan, de `camera`, `bounds()` et `instances()`, et de
	 * `earth()`, `corners()` et `onEarth()`, qui lisent la terre du champ.
	 */
	private function run(string $scenario): array {

		$script = '
			const directory = '.json_encode(LIME_DIRECTORY).';
			const emit = value => process.stdout.write(JSON.stringify(value));

			// Les crochets de la cuisson font lire three en module ES, qu\'aucun package.json ne déclare tel
			require("node:module").register("file://" + directory + "/base/scene/bake/resolve.mjs");

			(async () => {
				const { readFileSync } = await import("node:fs");
				const vm = await import("node:vm");
				const lib = directory + "/base/scene/static/lib/";
				const js = directory + "/base/scene/static/js/";
				const THREE = await import("file://" + lib + "three-0.170.0.module.min.js");
				const utils = await import("file://" + lib + "three-0.170.0.BufferGeometryUtils.js");
				const { sceneBuildModel } = await import("file://" + js + "model.js");

				const modules = {};
				for(const name of ["geometry", "species", "stage", "crop", "fruit", "figure"]) {
					modules[name] = await import("file://" + js + name + ".js");
				}

				const read = file => readFileSync(directory + "/" + file);
				const json = file => JSON.parse(read(file).toString("utf8"));
				const bin = read("base/scene/static/model/models.bin");
				const baked = { index: json("base/scene/static/model/models.json"), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				const catalog = { species: json("base/scene/model/species.json"), alias: json("base/scene/model/alias.json") };

				// Un nom de culture sans modèle se peint sur un canevas, qui ne sert ici qu\'à ne pas lever
				const canvas = () => ({ width: 0, height: 0, getContext: () => ({ measureText: text => ({ width: text.length * 40 }), strokeText: () => {}, fillText: () => {} }) });

				const files = ["base/scene/static/js/loader.js", "base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "crop/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js", "production/map/static/js/sceneDecorDefault.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townDecor.js"];
				const source = files.map(file => read(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, createElement: canvas }, console, clearTimeout, structuredClone, matchMedia: () => ({ matches: false }) });
				const { SceneLoader, TownWalls, TownScene, TownField, TownHarvest, TownRoads, TownMotion, TownVehicles, TownPeople, TownStall, TownSales, TownTreasuryCurve, TownResultCurve, TownAnimals, ScenePlanGeometry, ScenePlanLand, MapSceneDecor } = vm.runInContext(source + "\n;({ SceneLoader, TownWalls, TownScene, TownField, TownHarvest, TownRoads, TownMotion, TownVehicles, TownPeople, TownStall, TownSales, TownTreasuryCurve, TownResultCurve, TownAnimals, ScenePlanGeometry, ScenePlanLand, MapSceneDecor })", context);

				const socle = SceneLoader.create({ three: { THREE, addons: { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals }, sceneBuildModel }, modules, baked, catalog }, ["species.get", "species.woody", "crop.models", "crop.layout", "crop.scatter", "crop.material", "crop.pool", "crop.tint", "crop.ridge", "crop.ridgeGeometry", "crop.placeRidges", "fruit.shapes", "fruit.material", "fruit.place", "fruit.harvestedWhole", "fruit.underground", "stage.timeline", "stage.at", "stage.monday", "stage.week", "figure.prop"]);

				const materials = new Map();
				const material = color => {
					if(materials.has(color) === false) {
						materials.set(color, new THREE.MeshToonMaterial({ color: new THREE.Color(color.startsWith("#") ? color : "#" + color) }));
					}
					return materials.get(color);
				};

				// `hangar` pose un hangar dans le décor du plan, celui que le champ dessine avec ses zones
				const plan = ({ hangar = false, beds = 2, width = 100, planted = 1, season = 2026, mode = "open-field", decorGreenhouse = "straight" } = {}) => {
					const [lng0, lat0] = [3.1, 45.6];
					const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
					const ky = 110540;
					const at = (x, n) => [lng0 + x / kx, lat0 + n / ky];
					const half = width / 2;
					const rows = Array.from({ length: beds }, (_, index) => index);
					return {
						version: 2, structure: 1, name: null, season, center: [lng0, lat0],
						zones: [{ id: 1, name: "Parcelle", area: width * 100, coordinates: [at(-half, -50), at(half, -50), at(half, 50), at(-half, 50), at(-half, -50)] }],
						plots: [{ id: 1, name: null, zone: 1, zoneFill: true, mode, decorGreenhouse, length: null, width: null, area: width * 100, coordinates: null }],
						beds: rows.map(index => ({ id: index + 1, name: String(index + 1), plot: 1, zoneFill: false, plotFill: false, length: 10, width: 80, alleyWidth: 40 })),
						bedsDrawn: rows.map(index => ({ bed: index + 1, plot: 1, season, corner: at(-40 + (index % 60) * 1.2, -30 + Math.floor(index / 60) * 12), angle: Math.PI / 2 })),
						layers: [],
						decor: hangar ? [{ id: 1, layer: null, kit: "hangar", coordinates: at(30, 30), angle: 0, size: 1, seed: 1, width: null, model: null, trace: null, diameter: null, laying: null, zone: null, plot: null, hedge: false, gate: null }] : [],
						buildings: [],
						terrain: { grass: "tender", soil: "loam" },
						places: Array.from({ length: Math.min(planted, beds) }, (_, index) => ({ id: index + 1, bed: index + 1, series: 1, length: 10 })),
						series: [{ id: 1, name: "Laitue", season, cycle: "annual", status: "open", start: season + "-04-01", stop: season + "-07-31", cultivations: [{ id: 1, fqn: "laitue", plant: "Laitue", color: "#9cc45a", varieties: [], startAction: "planting", harvested: 0, unit: "kg", harvestWeeks: [], harvestWeeksExpected: [season + "-W26"], harvestDone: false }] }],
						actions: [],
						columns: { tasks: ["id", "series", "cultivation", "action", "plannedWeek", "doneWeek", "doneDate", "done", "harvest", "harvestUnit"], harvests: ["date", "series", "cultivation", "quantity", "unit"], crew: ["date", "members"] },
						tasks: [], harvests: [], crew: Array.from({ length: 12 }, (_, month) => [season + "-" + String(month + 1).padStart(2, "0") + "-15", 9])
					};
				};

				// Un champ aux zones de la structure 7, de leurs longueurs et largeurs mesurées le 21/10 dans le plan réel, éparses sur
				// 900 m et tournées chacune à sa façon, une planche tracée de biais dans chacune, un hangar posé hors de la sienne, une
				// mare dans une autre, une route tracée, et un arbre à 70 m de chaque flanc de la zone 1643, deux arbres qui écartent
				// ses voisines, et une cuve à 15 m de chaque flanc de la 932, qui élargit sa colonne.
				// Les trois plus grandes sont des vergers, d\'une seule planche qui remplit la zone. `moved` pousse la zone 932 de 60 m
				// vers l\'est, centre gardé, et `narrow` retire ce nombre de mètres à la largeur des zones 932 et 38, au bord de la
				// route une fois rangées
				const orchards = [1642, 1643, 1664];
				const seven = ({ season = 2026, moved = 0, narrow = 0 } = {}) => {
					const [lng0, lat0] = [3.1, 45.6];
					const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
					const ky = 110540;
					const at = ({ x, n }) => [lng0 + x / kx, lat0 + n / ky];
					const sizes = [[2, 98, 38], [5, 90, 51], [6, 55, 46], [7, 27, 23], [34, 36, 29], [38, 92, 91], [96, 151, 53], [309, 34, 21], [932, 127, 91], [1642, 184, 117], [1643, 140, 114], [1664, 231, 223]];
					const zones = sizes.map(([id, length, full], index) => {
						const width = [932, 38].includes(id) ? full - narrow : full;
						const turn = .37 * index;
						const center = { x: -450 + (index % 4) * 300 + ((id === 932) ? moved : 0), n: -300 + Math.floor(index / 4) * 300 };
						const corner = (u, w) => ({ x: center.x + u * Math.cos(turn) - w * Math.sin(turn), n: center.n + u * Math.sin(turn) + w * Math.cos(turn) });
						const points = [[-1, -1], [1, -1], [1, 1], [-1, 1], [-1, -1]].map(([u, w]) => corner(u * length / 2, w * width / 2));
						return { id, center, corner, points, coordinates: points.map(at), area: length * width };
					});
					const row = values => ({ id: values.id, layer: null, coordinates: null, angle: .2, size: 1, seed: 1, width: null, model: null, trace: null, diameter: null, laying: null, zone: null, plot: null, hedge: false, gate: null, building: null, ...values });
					return {
						...plan({ season }),
						zones: zones.map(({ id, area, coordinates }) => ({ id, name: String(id), area, coordinates })),
						plots: zones.map(({ id, area }) => ({ id, name: null, zone: id, zoneFill: true, mode: "open-field", decorGreenhouse: "straight", length: null, width: null, area, coordinates: null })),
						beds: zones.map(({ id }) => orchards.includes(id) ? { id, name: String(id), plot: id, zoneFill: true, plotFill: true, length: null, width: null, alleyWidth: null } : { id, name: String(id), plot: id, zoneFill: false, plotFill: false, length: 10, width: 80, alleyWidth: 40 }),
						bedsDrawn: zones.map(({ id, corner }) => ({ bed: id, plot: id, season, corner: at(corner(5, 3)), angle: .3 })),
						decor: [
							row({ id: 1, kit: "hangar", coordinates: at(zones[2].corner(0, 46 / 2 + 15)) }),
							row({ id: 2, kit: "mare", coordinates: at(zones[5].corner(10, 10)) }),
							row({ id: 3, kit: "route", trace: [at(zones[1].corner(-20, 0)), at(zones[1].corner(20, 0))] }),
							row({ id: 4, kit: "arbre", coordinates: at(zones[10].corner(0, 114 / 2 + 70)) }),
							row({ id: 5, kit: "arbre", coordinates: at(zones[10].corner(0, -114 / 2 - 70)) }),
							row({ id: 6, kit: "cuve", zone: 932, coordinates: at(zones[8].corner(0, 91 / 2 + 15)) }),
							row({ id: 7, kit: "cuve", zone: 932, coordinates: at(zones[8].corner(0, -91 / 2 - 15)) })
						],
						places: []
					};
				};

				// Des abris dont la donnée se contredit, en mètres du plan, x vers l\'est et n vers le nord. Dans la zone 1, de 60 m
				// sur 40 : le jardin 1, un abri de 20 m sur 10, porte une planche dedans (11), une qui passe son pignon nord de 20 cm
				// (12), comme celles de 25 m des Serres 1 à 3 de la 7 dans leur abri de 24,84 m, et une qui n\'y tient qu\'à 40 % (13),
				// plantée ; le jardin 2, un abri de 10 m sur 12 aux 5/6 sous le premier, porte sa planche (21) ; le jardin 3, un abri
				// voisin du premier, tracé 10 cm sur lui ; le jardin 4, de plein champ, a une planche sous le premier abri (41). Dans
				// la zone 2, de 128 m sur 36, comme celle de JR1T sur un plan réel, le jardin 5 est un abri sans tracé qui déclare 100 m²
				// et prend toute la zone, ses cinq planches dans un coin (51 à 55), et le jardin 6, de plein champ, a la sienne au
				// milieu (61). Dans la zone 3, de 40 m sur 20, le jardin 7 est un abri sans tracé de 50 m² qui n\'a que la planche
				// qui le remplit (71). Dans la zone 4, de 40 m sur 20 aussi, le jardin 8 est un abri sans tracé de 50 m² sans planche,
				// et le jardin 9, de plein champ, y a la sienne (91). Chaque planche tracée part de son coin nord-ouest, 80 cm vers
				// l\'est et 10 m vers le sud
				const sheltered = ({ season = 2026 } = {}) => {
					const [lng0, lat0] = [3.1, 45.6];
					const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
					const ky = 110540;
					const at = (x, n) => [lng0 + x / kx, lat0 + n / ky];
					const square = (west, south, east, north) => [at(west, south), at(east, south), at(east, north), at(west, north), at(west, south)];
					const garden = (id, zone, mode, area, coordinates) => ({ id, name: String(id), zone, zoneFill: coordinates === null, mode, decorGreenhouse: "straight", length: null, width: null, area, coordinates });
					const beds = [[11, 1, -18, 5], [12, 1, -16, 5.2], [13, 1, -10, 11], [21, 2, -12, 5], [41, 4, -2, 5], ...[51, 52, 53, 54, 55].map((id, index) => [id, 5, 50 + index * 1.2, 15]), [61, 6, 100, 5], [91, 9, 270, 5]];
					return {
						...plan({ season }),
						zones: [
							{ id: 1, name: "1", area: 2400, coordinates: square(-30, -20, 30, 20) },
							{ id: 2, name: "2", area: 4608, coordinates: square(40, -18, 168, 18) },
							{ id: 3, name: "3", area: 800, coordinates: square(200, -10, 240, 10) },
							{ id: 4, name: "4", area: 800, coordinates: square(260, -10, 300, 10) }
						],
						plots: [
							garden(1, 1, "greenhouse", 200, square(-20, -5, 0, 5)),
							garden(2, 1, "greenhouse", 120, square(-15, -6, -5, 6)),
							garden(3, 1, "greenhouse", 200, square(-.1, -5, 19.9, 5)),
							garden(4, 1, "open-field", 2400, null),
							garden(5, 2, "greenhouse", 100, null),
							garden(6, 2, "open-field", 4608, null),
							garden(7, 3, "greenhouse", 50, null),
							garden(8, 4, "greenhouse", 50, null),
							garden(9, 4, "open-field", 800, null)
						],
						beds: [
							...beds.map(([id, plot]) => ({ id, name: String(id), plot, zoneFill: false, plotFill: false, length: 10, width: 80, alleyWidth: 40 })),
							{ id: 71, name: "71", plot: 7, zoneFill: false, plotFill: true, length: null, width: null, alleyWidth: null }
						],
						bedsDrawn: beds.map(([id, plot, x, n]) => ({ bed: id, plot, season, corner: at(x, n), angle: Math.PI / 2 })),
						places: [{ id: 1, bed: 11, series: 1, length: 10 }, { id: 2, bed: 13, series: 1, length: 10 }]
					};
				};

				// Trois zones de 40 m sur 60, cultivées, que le rangement pose sur des étagères : les zones 1 et 2 ont chacune trente
				// planches tracées dans leur tracé, la zone 3 deux planches tracées à son bord est, et `strayed` planches non tracées,
				// que `ScenePlanGeometry.arrange()` range à leur suite, vers l\'est, hors de la zone dès la septième
				const strayedPlan = ({ strayed = 20 } = {}) => {
					const [lng0, lat0] = [3.1, 45.6];
					const kx = 111320 * Math.cos(lat0 * Math.PI / 180);
					const ky = 110540;
					const at = (x, n) => [lng0 + x / kx, lat0 + n / ky];
					const square = (west, south, east, north) => [at(west, south), at(east, south), at(east, north), at(west, north), at(west, south)];
					const wests = [-300, 0, 300];
					const drawn = [
						...[1, 2].flatMap(zone => Array.from({ length: 30 }, (_, index) => [zone * 100 + index, zone, wests[zone - 1] + 2 + index * 1.2, 25])),
						[301, 3, wests[2] + 36, 25], [302, 3, wests[2] + 37.2, 25]
					];
					const undrawn = Array.from({ length: strayed }, (_, index) => [310 + index, 3]);
					return {
						...plan({ season: 2026 }),
						zones: wests.map((west, index) => ({ id: index + 1, name: String(index + 1), area: 2400, coordinates: square(west, -30, west + 40, 30) })),
						plots: wests.map((west, index) => ({ id: index + 1, name: null, zone: index + 1, zoneFill: true, mode: "open-field", decorGreenhouse: "straight", length: null, width: null, area: 2400, coordinates: null })),
						beds: [...drawn, ...undrawn].map(([id, plot]) => ({ id, name: String(id), plot, zoneFill: false, plotFill: false, length: 10, width: 80, alleyWidth: 40 })),
						bedsDrawn: drawn.map(([id, plot, x, n]) => ({ bed: id, plot, season: 2026, corner: at(x, n), angle: Math.PI / 2 })),
						places: []
					};
				};

				// Le champ dessiné, tel que la scène le monte depuis la paire du bourg quand la charge n\'a pas de plan
				const townBin = read("accounting/town/static/model/models.bin");
				const town = { index: json("accounting/town/static/model/models.json"), buffer: townBin.buffer.slice(townBin.byteOffset, townBin.byteOffset + townBin.byteLength) };
				const champ = () => sceneBuildModel(THREE, town, TownField.MODEL);

				const create = (plans, { champ: drawn = false, months = Array.from({ length: 12 }, (_, month) => "2026-" + String(month + 1).padStart(2, "0")), outline = TownField.getOutline(plans), moving = true } = {}) => new TownField({
					socle, sceneBuildModel, champ: drawn ? champ() : null, plans, months, material, gradientMap: null, outline, moving, walls: new TownWalls(THREE, null)
				});

				const camera = new THREE.PerspectiveCamera();
				// Le chemin du décor au 1er juillet, celui que `TownSeason` passe ce jour-là
				const decorPath = new THREE.Color(TownScene.PATH).toArray();

				// Le 15 du mois `month` de l\'exercice de `field`, au milieu du mois comme la scène arrêtée sur lui
				const mid = (field, month) => field.months[month] + "-15";

				const bounds = object => new THREE.Box3().setFromObject(object);

				// La terre du champ que la scène peint, celle des chemins `names` (`TownField.getEarth()`), et ce qui en est : un
				// point est sur une pièce quand une demi-droite tirée de lui en croise le contour un nombre impair de fois
				const earth = (outline, ...names) => TownField.getEarth(outline).filter(({ name }) => names.includes(name)).flatMap(({ shapes }) => shapes);
				const corners = shapes => shapes.flatMap(({ points }) => points);
				const onEarth = (shapes, x, z) => shapes.some(({ points }) => points.reduce((inside, [x1, z1], index) => {
					const [x2, z2] = points[(index + 1) % points.length];
					return ((z1 > z) !== (z2 > z) && x < x1 + (z - z1) * (x2 - x1) / (z2 - z1)) ? !inside : inside;
				}, false));

				const instances = root => {
					let count = 0;
					root.traverse(object => {
						if(object.isInstancedMesh && object.visible) {
							count += object.count;
						}
					});
					return count;
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve la scène');

	}

}
?>
