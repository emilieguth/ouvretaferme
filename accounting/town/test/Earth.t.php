<?php
namespace town;

/**
 * La terre du bourg dessinée d'un seul tenant (`TownRoads.getSoil()`), éprouvée sous node sur les fichiers servis, sans
 * three : le bourg au complet, ses lieux, leurs sentiers et leurs bâtiments, et le champ d'une structure, dont les
 * zones sont écrites ici. Chaque pièce de terre reste de la terre, rien ne s'ajoute à moins de 2 m d'un bâti, la cour
 * du hangar se tient d'un seul tenant jusqu'à la route, le tracteur roule sur la terre de bout en bout, le sentier des
 * associés sort par le portillon sans toucher au muret, les allées s'arrêtent au bout de leurs colonnes, deux pièces
 * voisines se fondent sans laisser d'herbe entre elles, le bord n'ondule que vers l'herbe, et le calcul tient sous 0,4 s sur
 * la grille de ce champ.
 *
 * Lancement : dev/test package=town file=Earth
 */
class EarthTest extends \Test {

	/**
	 * Une pièce de terre, sentier, rond, rue, allée ou placette, reste de la terre une fois peinte : la fermeture, le flou
	 * et la coupe au pied des bâtis ne rognent jamais ce que les gens et les véhicules suivent.
	 */
	public function testEveryPieceStaysEarth(): void {

		$result = $this->soil('
			const { shapes, soil } = scene();

			let texels = 0;
			let grass = 0;

			for(const shape of shapes) {
				for(const point of texelsOf(soil, box(shape, 0))) {
					if(covers(shape, point)) {
						texels++;
						grass += (read(soil, point) > 0) ? 1 : 0;
					}
				}
			}

			emit({ texels, grass });
		');

		$this->assertTrue(($result['texels'] ?? 0) > 10000, 'les pièces couvrent des milliers de texels ('.($result['texels'] ?? 0).')');
		$this->assertEquals(0, $result['grass'] ?? NULL, 'aucun texel d\'une pièce de terre n\'est peint en herbe');

	}

	/**
	 * À moins de 2 m d'un bâti, lieu, hangar ou zone du champ, la terre est celle de ses pièces et rien
	 * d'autre : ni fermeture, ni flou, ni ondulation n'y gagnent sur l'herbe (décidé le 2026-10-29). L'ondulation, que la
	 * bande compte à part, y laisse la terre telle qu'elle serait sans elle.
	 */
	public function testNothingIsAddedNearAWall(): void {

		$result = $this->soil('
			const { shapes, walls, soil } = scene();
			const near = 2;
			const { amplitude } = TownRoads.SOIL_NOISE;

			TownRoads.SOIL_NOISE.amplitude = 0;
			const flat = TownRoads.getSoil(shapes, walls);
			TownRoads.SOIL_NOISE.amplitude = amplitude;

			let close = 0;
			let added = 0;
			let waved = 0;
			const seen = new Set();

			for(const wall of walls) {

				const nearby = shapes.filter(shape => overlaps(box(shape, 0), box(wall, near)));

				for(const point of texelsOf(soil, box(wall, near))) {

					const key = point.join(",");
					const distance = gap(walls, point);

					// L ondulation se compte sur toute la bande, bord compris : la coupe la tient à 2 m au moins
					if(seen.has(key) === false && distance < near && read(soil, point) !== read(flat, point)) {
						waved++;
					}

					// Le bord de la bande, à un demi-texel près, appartient aux deux côtés
					if(seen.has(key) || distance >= near - soil.step / 2) {
						continue;
					}

					seen.add(key);
					close++;

					if(read(soil, point) <= 0 && nearby.some(shape => covers(shape, point)) === false) {
						added++;
					}

				}

			}

			emit({ close, added, waved });
		');

		$this->assertTrue(($result['close'] ?? 0) > 10000, 'la bande de 2 m autour des bâtis compte des milliers de texels ('.($result['close'] ?? 0).')');
		$this->assertEquals(0, $result['added'] ?? NULL, 'aucune terre ne s\'ajoute à moins de 2 m d\'un bâti');
		$this->assertEquals(0, $result['waved'] ?? NULL, 'l\'ondulation ne change aucun texel à moins de 2 m d\'un bâti');

	}

	/**
	 * Deux pièces voisines se fondent : aucune poche d'herbe de moins de 20 m² ne reste prise dans la terre, loin des
	 * bâtis. Sans fermeture, le sol se lisait comme une juxtaposition de traits et de cercles (retour du 2026-10-29).
	 */
	public function testNoGrassIsLeftBetweenPieces(): void {

		$result = $this->soil('
			const { walls, soil } = scene();
			const visited = new Uint8Array(soil.width * soil.height);
			const pockets = [];

			for(let start = 0; start < visited.length; start++) {

				if(visited[start] === 1 || soil.field[start] <= 0) {
					continue;
				}

				const component = [start];
				visited[start] = 1;

				for(let read = 0; read < component.length; read++) {
					const index = component[read];
					const column = index % soil.width;
					for(const next of [(column > 0) ? index - 1 : -1, (column < soil.width - 1) ? index + 1 : -1, index - soil.width, index + soil.width]) {
						if(next >= 0 && next < visited.length && visited[next] === 0 && soil.field[next] > 0) {
							visited[next] = 1;
							component.push(next);
						}
					}
				}

				if(component.length > 80) {
					continue;
				}

				// Une poche au pied d un bâti peut être l herbe que la coupe y laisse
				const points = component.map(index => [soil.west + (index % soil.width) * soil.step, soil.north + Math.floor(index / soil.width) * soil.step]);

				if(points.every(point => gap(walls, point) >= 2)) {
					pockets.push(points[0]);
				}

			}

			emit({ pockets });
		');

		$this->assertEquals([], $result['pockets'] ?? NULL, 'aucune poche d\'herbe ne reste entre deux pièces de terre');

	}

	/**
	 * L'ondulation ne fait que pousser le bord vers l'herbe : la terre ondulée couvre au moins celle qui ne l'est pas, et
	 * la dépasse par endroits de plus d'un mètre.
	 */
	public function testEdgeOnlyWavesTowardTheGrass(): void {

		$result = $this->soil('
			const { shapes, walls, soil } = scene();
			const { amplitude } = TownRoads.SOIL_NOISE;

			TownRoads.SOIL_NOISE.amplitude = 0;
			const flat = TownRoads.getSoil(shapes, walls);
			TownRoads.SOIL_NOISE.amplitude = amplitude;

			let receded = 0;
			let pushed = 0;

			soil.field.forEach((value, index) => {
				receded = Math.max(receded, value - flat.field[index]);
				pushed = Math.max(pushed, flat.field[index] - value);
			});

			emit({ receded, pushed });
		');

		$this->assertTrue(($result['receded'] ?? INF) < 1e-6, 'le bord ne recule nulle part ('.($result['receded'] ?? '?').' m)');
		$this->assertTrue(($result['pushed'] ?? 0) > 1, 'il avance par endroits de plus d\'un mètre ('.round($result['pushed'] ?? 0, 2).' m)');

	}

	/**
	 * La cour du hangar, sa desserte et ses quatre placettes, se peint d'un seul tenant, et ce tenant rejoint la route du
	 * champ : la cour des brouettes, à 15 m à l'ouest de la porte, ne reste pas un ilot de terre dans l'herbe. Le tenant
	 * tient au tracé des placettes, qui se recouvrent de la porte à la route et couvrent la desserte, et non à la
	 * fermeture : sans les placettes, la cour des brouettes et la grande placette de l'est se détachent de la porte.
	 */
	public function testHangarYardIsOnePiece(): void {

		$result = $this->soil('
			const { soil } = scene();
			const { lane, squares } = TownField.getYard();

			const [doorX] = lane[0];
			const reached = flood(soil, lane[1]);

			emit({
				squares: squares.map(([x, z]) => reached(x, z)),
				road: reached(doorX, TownField.getRoadZ(doorX))
			});
		');

		$this->assertEquals([TRUE, TRUE, TRUE, TRUE, TRUE], $result['squares'] ?? NULL, 'chaque placette de la cour tient au même tenant que la desserte');
		$this->assertTrue($result['road'] ?? FALSE, 'la cour rejoint la route du champ sans herbe entre elles');

	}

	/**
	 * Le mois d'un équipement, le tracteur roule sur la terre de bout en bout, flancs compris au demi-texel près, avec un plan
	 * (`ROUTES.tractor.fetch`) comme sans plan (`drawn.fetch`), biais de la concession compris. Cette terre entoure le
	 * centre de la pile de la concession d'un ilot d'herbe, que la fermeture n'avale pas : son aire dépasse celle du disque
	 * de la pile la plus large. Il n'est pas centré, et ce disque en déborde côté est, débord admis le 04/11. À part, ce test
	 * garde la terre à plus de 2 m du centre pour voir une dérive, choix du test : ce seuil laisse passer un débord jusqu'à
	 * 2,24 m. Un plan sans parcelle tracée n'a pas de tracteur, donc pas cette terre.
	 */
	public function testTractorRollsOnEarthAllAlongItsFetch(): void {

		$result = $this->soil('
			const half = JSON.parse(readFileSync('.json_encode(LIME_DIRECTORY.'/base/scene/static/model/models.json').', "utf8")).models.tracteur.box[1][2] * TownVehicles.SCALES.tracteur;
			const concession = TownScene.PLACES.investments.pile;

			const outside = (soil, { points, radius }) => {
				const path = TownMotion.getPath(points, radius);
				const off = [];
				for(let distance = 0; distance <= path.length; distance += .25) {
					const [x, z, yaw] = path.at(distance);
					// `read()` prend le texel le plus proche : le flanc se lit un demi-texel en deçà
					for(const side of [0, half - soil.step / 2, soil.step / 2 - half]) {
						const point = [x + Math.sin(yaw) * side, z + Math.cos(yaw) * side];
						if(read(soil, point) > 0) {
							off.push(point);
						}
					}
				}
				return off;
			};

			const rounded = off => off.map(point => point.map(value => Math.round(value * 10) / 10));

			// L herbe qui tient à la pile, en m², si elle rejoint le bord de la grille, et la terre la plus proche du centre
			const island = soil => {
				const rows = soil.field.length / soil.width;
				const seen = new Set();
				const stack = [[Math.round((concession[0] - soil.west) / soil.step), Math.round((concession[1] - soil.north) / soil.step)]];
				let open = false;
				let clear = Infinity;
				while(stack.length > 0) {
					const [column, row] = stack.pop();
					if(column < 0 || row < 0 || column >= soil.width || row >= rows) {
						open = true;
						continue;
					}
					const index = row * soil.width + column;
					if(soil.field[index] <= 0) {
						clear = Math.min(clear, Math.hypot(soil.west + column * soil.step - concession[0], soil.north + row * soil.step - concession[1]));
						continue;
					}
					if(seen.has(index)) {
						continue;
					}
					seen.add(index);
					stack.push([column + 1, row], [column - 1, row], [column, row + 1], [column, row - 1]);
				}
				return { area: seen.size * soil.step * soil.step, open, clear };
			};

			const { fetch, drawn: { fetch: drawnFetch } } = TownVehicles.ROUTES.tractor;
			const plan = scene();
			const drawn = scene({ drawn: true });

			emit({
				half,
				plan: rounded(outside(plan.soil, fetch)),
				drawn: rounded(outside(drawn.soil, drawnFetch)),
				joined: flood(plan.soil, fetch.points[0])(...fetch.points.at(-1)),
				drawnJoined: flood(drawn.soil, drawnFetch.points[0])(...drawnFetch.points.at(-1)),
				island: island(plan.soil),
				drawnIsland: island(drawn.soil),
				widest: Math.PI * (TownScene.PILE_STEP * 2 + TownCoins.DRUM[0]) ** 2,
				noTractor: TownField.getEarth(null, false).length
			});
		');

		$this->assertTrue(($result['half'] ?? 0) > .5, 'la demi-largeur du tracteur se lit sur sa cuisson ('.($result['half'] ?? '?').' m)');
		$this->assertEquals([], $result['plan'] ?? NULL, 'avec un plan, il roule sur la terre de bout en bout');
		$this->assertEquals([], $result['drawn'] ?? NULL, 'sans plan, il roule sur la terre de bout en bout');
		$this->assertTrue($result['joined'] ?? FALSE, 'avec un plan, cette terre relie sa raquette au bout du trajet');
		$this->assertTrue($result['drawnJoined'] ?? FALSE, 'sans plan, cette terre relie son garage au bout du trajet');
		$this->assertFalse($result['island']['open'] ?? TRUE, 'avec un plan, la terre entoure l\'herbe de la pile de la concession');
		$this->assertFalse($result['drawnIsland']['open'] ?? TRUE, 'sans plan, la terre entoure l\'herbe de la pile de la concession');
		$this->assertTrue(($result['island']['area'] ?? 0) > ($result['widest'] ?? INF), 'avec un plan, l\'ilot de la pile reste plus grand que sa pile la plus large ('.($result['island']['area'] ?? '?').' m²)');
		$this->assertTrue(($result['drawnIsland']['area'] ?? 0) > ($result['widest'] ?? INF), 'sans plan, l\'ilot de la pile reste plus grand que sa pile la plus large ('.($result['drawnIsland']['area'] ?? '?').' m²)');
		$this->assertTrue(($result['island']['clear'] ?? 0) > 2, 'avec un plan, la terre reste à plus de 2 m du centre de la pile ('.($result['island']['clear'] ?? '?').' m)');
		$this->assertTrue(($result['drawnIsland']['clear'] ?? 0) > 2, 'sans plan, la terre reste à plus de 2 m du centre de la pile ('.($result['drawnIsland']['clear'] ?? '?').' m)');
		$this->assertEquals(0, $result['noTractor'] ?? NULL, 'un plan sans parcelle tracée n\'a pas de tracteur, donc pas cette terre');

	}

	/**
	 * Le sentier des associés sort de leur cour par le portillon, et leur parvis se tient dehors, contre le muret : aucune
	 * terre ne touche le muret ailleurs qu'au portillon. Tracé droit du seuil au cochon, sans portillon, il passe par le
	 * muret ouest, et le relevé le voit.
	 */
	public function testAssociatesLeaveByTheGate(): void {

		$result = $this->soil('
			const place = TownScene.PLACES[TownPlaces.ASSOCIATES];
			const model = baked[place.model];
			const [[west, , north], [east, , south]] = model.box;
			const [gate] = model.anchors.portillon;

			// Le pied du muret, à 30 cm en dedans de la boite du modèle, tous les 25 cm, hors du passage du portillon, de la
			// demi-largeur du sentier et d un texel, que le bord du sentier peut prendre
			const inset = .3;
			const half = (TownPlaces.PATHS[TownPlaces.ASSOCIATES] / 2 + TownRoads.SOIL_STEP) / place.scale;
			const along = (from, to) => Array.from({ length: Math.floor((to - from) / .25) + 1 }, (_, index) => from + index * .25);
			const foot = [
				...along(west + inset, east - inset).flatMap(x => [[x, north + inset], [x, south - inset]]),
				...along(north + inset, south - inset).flatMap(z => [[west + inset, z], [east - inset, z]])
			].filter(([x, z]) => (Math.abs(z - (south - inset)) < 1e-9 && Math.abs(x - gate) < half) === false).map(point => TownPeople.getPoint(place, point));

			const touching = soil => foot.filter(point => read(soil, point) <= 0).length;

			const { soil, earth } = scene();
			const straight = scene({ anchors: slug => (slug === place.model) ? { ...model.anchors, portillon: undefined } : anchors(slug) });

			const parvis = earth.find(({ name }) => name === TownPlaces.ASSOCIATES + ".parvis");
			const [gateX, gateZ] = TownPeople.getPoint(place, [gate, model.anchors.portillon[2]]);

			emit({
				foot: foot.length,
				touching: touching(soil),
				straight: touching(straight.soil),
				gate: read(soil, [gateX, gateZ]) <= 0,
				parvis: Math.hypot(parvis.points[0][0] - gateX, parvis.points[0][1] - gateZ) - parvis.half
			});
		');

		$this->assertTrue(($result['foot'] ?? 0) > 100, 'le pied du muret compte plus de cent points ('.($result['foot'] ?? 0).')');
		$this->assertEquals(0, $result['touching'] ?? NULL, 'aucune terre ne touche le muret hors du portillon');
		$this->assertTrue(($result['straight'] ?? 0) > 0, 'un sentier droit du seuil au cochon touche le muret ('.($result['straight'] ?? 0).' points) : le relevé sait échouer');
		$this->assertTrue($result['gate'] ?? FALSE, 'le portillon est sur la terre du sentier');
		$this->assertTrue(abs($result['parvis'] ?? INF) < 1e-6, 'le parvis touche le muret au portillon, dehors ('.($result['parvis'] ?? '?').')');

	}

	/**
	 * Une allée du champ ne va pas plus loin que la plus profonde des zones de sa bande : elle les dessert, elle ne file
	 * pas dans l'herbe au-delà (POC plan.js:651).
	 */
	public function testAlleysStopBesideTheirColumns(): void {

		$result = $this->soil('
			const { outline } = scene();

			emit(outline.alleys.map(alley => {
				const deepest = Math.max(...outline.areas.filter(area => Math.sign(area.reduce((sum, [, z]) => sum + z, 0) / area.length - TownField.MIDDLE) === alley.band).flat().map(([, z]) => Math.abs(z - TownField.MIDDLE)));
				const [, end] = TownField.getAlley(alley).at(-1);
				return deepest - Math.abs(end - TownField.MIDDLE);
			}));
		');

		$this->assertEquals(4, count($result), 'le champ relevé a deux allées par bande');

		foreach($result as $rank => $margin) {
			$this->assertTrue($margin >= 0, 'l\'allée '.$rank.' s\'arrête avant le bout de la plus profonde zone de sa bande, à '.round($margin, 2).' m');
		}

	}

	/**
	 * La terre se calcule au chargement de la scène : sur la grille du champ relevé, moins de 300 000 texels et moins
	 * de 0,4 s, comptés comme la médiane de trois calculs. L'octet de la texture dit la même distance que le calcul.
	 */
	public function testSoilIsQuickOnTheRecordedField(): void {

		$result = $this->soil('
			const { shapes, walls, soil } = scene();

			const times = Array.from({ length: 3 }, () => {
				const start = performance.now();
				TownRoads.getSoil(shapes, walls);
				return performance.now() - start;
			}).sort((first, second) => first - second);

			let encoded = 0;

			soil.field.forEach((value, index) => {
				const decoded = (soil.data[index] - 128) * TownRoads.SOIL_REACH / 128;
				if(Math.abs(value) < TownRoads.SOIL_REACH - 1) {
					encoded = Math.max(encoded, Math.abs(decoded - value));
				}
			});

			emit({ texels: soil.width * soil.height, median: times[1], encoded, step: soil.step });
		');

		$this->assertTrue(($result['texels'] ?? INF) < 300000, 'la grille du champ relevé compte moins de 300 000 texels ('.($result['texels'] ?? '?').')');
		$this->assertTrue(($result['median'] ?? INF) < 400, 'la terre du champ relevé se calcule en moins de 0,4 s ('.round($result['median'] ?? 0).' ms)');
		$this->assertTrue(($result['encoded'] ?? INF) <= ($result['step'] ?? 0) / 8, 'l\'octet de la texture rend la distance au seizième de mètre ('.($result['encoded'] ?? '?').')');

	}

	/**
	 * Joue un scénario sous node sur les fichiers de la scène, et rend ce qu'il émet. Le scénario dispose de `scene()`,
	 * le bourg avec le champ relevé et sa terre (`{ earth, shapes, walls, outline, soil }`), où `anchors` peut
	 * remplacer les ancres de la cuisson, de `read()`, la distance peinte au texel d'un point, de `texelsOf()`, les
	 * centres des texels d'une boite, de `box()`, `overlaps()`, `covers()` et `gap()`, sur les pièces au format de
	 * `TownRoads.getShapes()`, et de `flood()`, qui rend ce que la terre relie à un point.
	 */
	private function soil(string $scenario): array {

		$script = '
			const { readFileSync } = require("node:fs");
			const emit = value => process.stdout.write(JSON.stringify(value));

			const document = { addEventListener() {} };
			const source = ["townMotion.js", "town.js", "townVehicles.js", "townCurves.js", "townField.js", "townPeople.js"].map(file => readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/js/').' + file, "utf8")).join("\n");
			const { TownScene, TownCoins, TownPlaces, TownRoads, TownPeople, TownField, TownVehicles, TownMotion } = new Function("document", source + "; return { TownScene, TownCoins, TownPlaces, TownRoads, TownPeople, TownField, TownVehicles, TownMotion };")(document);
			const baked = JSON.parse(readFileSync('.json_encode(LIME_DIRECTORY.'/accounting/town/static/model/models.json').', "utf8")).models;
			const anchors = slug => baked[slug]?.anchors ?? null;

			// Les zones du champ relevé, saison 2025, en [x, z] du bourg, au mètre, relevées dans Chrome le 30/10
			// (`TownScene.current.outline.areas`)
			const AREAS = [
				[[-97, 11], [-81, 10], [-81, 51], [-97, 53]],
				[[-121, 10], [-105, 10], [-105, 51], [-121, 52]],
				[[-168, 10], [-161, 10], [-161, 35], [-169, 35]],
				[[-129, 10], [-129, 50], [-137, 50], [-137, 10]],
				[[-145, 10], [-145, 50], [-153, 50], [-153, 10]],
				[[-145, -105], [-145, -3], [-173, -2], [-171, -105]],
				[[-181, -108], [-181, -2], [-207, -3], [-206, -108]],
				[[-110, -190], [-100, -153], [-110, -2], [-137, -3], [-131, -146], [-137, -184]]
			];

			// L emprise du champ dessiné, relevée dans Chrome le 04/11 (`TownScene.current.fieldBox`) : ce harnais tourne sans three,
			// que demande `getDrawnBox()`. `Field.t.php`, qui a three, juge la terre contre la vraie emprise
			const DRAWN_BOX = [-50.7, 7.95, -22.3, 30.05];

			// Le bourg tel que la scène le peint avec un plan, ou sans plan avec son champ dessiné, `drawn` : la terre de ses rues
			// et de ses lieux, celle du champ, et ses bâtis, chaque lieu par la boite de son modèle, comme la scène les lit sur
			// leurs maillages
			const scene = ({ anchors: anchorsOf = anchors, drawn = false } = {}) => {

				const parts = TownRoads.getParts({ hasPiles: () => true }, drawn === false, drawn);
				const earth = TownRoads.getEarth(parts);
				const walls = [];

				for(const [name, place] of Object.entries(TownScene.getPlaces(drawn))) {

					if(name === TownPlaces.STAFF) {
						earth.push(...TownPlaces.getEarth(name, place.pile, anchorsOf, parts));
						continue;
					}

					const model = baked[place.model];
					const [anchorX, , anchorZ] = model.anchors[place.door];
					earth.push(...TownPlaces.getEarth(name, TownPeople.getPoint(place, [anchorX, anchorZ]), anchorsOf, parts));

					const [[west, , north], [east, , south]] = model.box;
					walls.push({ points: [[west, north], [east, north], [east, south], [west, south]].map(point => TownPeople.getPoint(place, point)) });

				}

				const alleys = TownField.getAlleys(AREAS);
				const outline = drawn ? null : { areas: AREAS, alleys, west: Math.min(...AREAS.flat().map(([x]) => x), ...alleys.map(({ x }) => x)) + TownField.ROAD_START };

				walls.push(...TownField.getWalls(outline, drawn ? DRAWN_BOX : null));

				const shapes = [...TownRoads.getShapes(earth), ...TownField.getEarth(outline, drawn).flatMap(piece => piece.shapes)];

				return { earth, shapes, walls, outline, soil: TownRoads.getSoil(shapes, walls) };

			};

			const read = (soil, [x, z]) => soil.field[Math.round((z - soil.north) / soil.step) * soil.width + Math.round((x - soil.west) / soil.step)];

			const texelsOf = (soil, [west, north, east, south]) => {
				const points = [];
				for(let row = Math.max(0, Math.ceil((north - soil.north) / soil.step)); row <= Math.min(soil.height - 1, Math.floor((south - soil.north) / soil.step)); row++) {
					for(let column = Math.max(0, Math.ceil((west - soil.west) / soil.step)); column <= Math.min(soil.width - 1, Math.floor((east - soil.west) / soil.step)); column++) {
						points.push([soil.west + column * soil.step, soil.north + row * soil.step]);
					}
				}
				return points;
			};

			const box = (shape, margin) => (shape.points === undefined)
				? [shape.center[0] - shape.radius - margin, shape.center[1] - shape.radius - margin, shape.center[0] + shape.radius + margin, shape.center[1] + shape.radius + margin]
				: [Math.min(...shape.points.map(([x]) => x)) - margin, Math.min(...shape.points.map(([, z]) => z)) - margin, Math.max(...shape.points.map(([x]) => x)) + margin, Math.max(...shape.points.map(([, z]) => z)) + margin];

			const overlaps = (first, second) => first[0] <= second[2] && second[0] <= first[2] && first[1] <= second[3] && second[1] <= first[3];

			const covers = (shape, [x, z]) => {
				if(shape.points === undefined) {
					return Math.hypot(x - shape.center[0], z - shape.center[1]) <= shape.radius;
				}
				let inside = false;
				shape.points.forEach(([x1, z1], index) => {
					const [x2, z2] = shape.points[(index + 1) % shape.points.length];
					if((z1 <= z) !== (z2 <= z) && x < x1 + (z - z1) * (x2 - x1) / (z2 - z1)) {
						inside = !inside;
					}
				});
				return inside;
			};

			// La distance d un point au plus proche des polygones `shapes`, nulle dedans
			const gap = (shapes, point) => Math.min(...shapes.map(shape => covers(shape, point) ? 0 : Math.min(...shape.points.map(([x1, z1], index) => {
				const [x2, z2] = shape.points[(index + 1) % shape.points.length];
				const length = (x2 - x1) ** 2 + (z2 - z1) ** 2;
				const t = Math.max(0, Math.min(1, ((point[0] - x1) * (x2 - x1) + (point[1] - z1) * (z2 - z1)) / length));
				return Math.hypot(point[0] - x1 - t * (x2 - x1), point[1] - z1 - t * (z2 - z1));
			}))));

			// Les texels de terre que relie au point `[x, z]` un chemin de texels de terre voisins, et si le texel d un point en est
			const flood = (soil, [x, z]) => {
				const reached = new Uint8Array(soil.width * soil.height);
				const start = Math.round((z - soil.north) / soil.step) * soil.width + Math.round((x - soil.west) / soil.step);
				const stack = (soil.field[start] <= 0) ? [start] : [];
				reached[start] = stack.length;
				while(stack.length > 0) {
					const index = stack.pop();
					const column = index % soil.width;
					for(const next of [(column > 0) ? index - 1 : -1, (column < soil.width - 1) ? index + 1 : -1, index - soil.width, index + soil.width]) {
						if(next >= 0 && next < reached.length && reached[next] === 0 && soil.field[next] <= 0) {
							reached[next] = 1;
							stack.push(next);
						}
					}
				}
				return (pointX, pointZ) => reached[Math.round((pointZ - soil.north) / soil.step) * soil.width + Math.round((pointX - soil.west) / soil.step)] === 1;
			};

			'.$scenario.'
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve la terre du bourg');

	}

}
?>
