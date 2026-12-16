<?php
namespace map;

/**
 * Le pont de pierre qu'un chemin ou une route pose sur un cours d'eau qu'il croise (`static/js/sceneDecor.js`, `MapSceneDecor.bridge()`
 * et `crossings()`) : personne ne le pose, la scène le déduit des tracés montrés, et le refait quand l'un d'eux bouge, disparait ou se
 * cache. Le modèle `pont` s'étire par tranches (`shapeBridge()`) : l'arche s'ouvre à l'eau, les parapets gardent leur mesure, les
 * rampes aussi sur un chemin, et s'allongent sur une route, dont le tablier prend la chaussée. Ses pierres ne s'étirent pas : la
 * clé et les bornes gardent leur mesure, et les pierres de taille des murs, pièce `pierre` du modèle, se posent une à une, d'autant
 * plus nombreuses que le mur est long (`layBridgeStones()`). Avec eux se refait le marquage du
 * milieu des routes (`stripe()`), qui s'interrompt aux carrefours (`junctions()`) et monte sur les ponts.
 *
 * Éprouvé sous node, avec le vrai modèle cuit (`base/scene/static/model/models.json` et `models.bin`) lu par `sceneBuildModel()` et
 * monté par `sceneCreateFigure()`, comme le navigateur le monte. Aucune écriture, aucune base ouverte.
 *
 * Lancement : dev/test package=map file=DecorBridge
 */
class DecorBridgeTest extends \Test {

	/**
	 * Un chemin d'un mètre en travers d'un cours d'eau de deux : un pont, au croisement, ouvert à l'eau et à sa berge, large du chemin
	 * et de ses parapets. Ses sommets sont ceux du modèle, pierres de taille comprises, et les six de la nappe d'eau sous l'arche.
	 */
	public function testAStraightCrossingMakesOneBridge(): void {

		$result = $this->run('
			const decor = draw([trace(1, "chemin", [[-20, 0], [20, 0]], 1), trace(2, "cours-eau", [[0, -20], [0, 20]], 2)]);
			await settled();
			const [bridge] = crossingsOf(decor);
			emit({ count: crossingsOf(decor).length, x: bridge.point.x, n: bridge.point.n, sine: bridge.sine, track: bridge.track, water: bridge.water, vertices: decor.bridges.geometry.attributes.position.count, model: modelVertices, stones: stonePositions.length / 3, ...extent(decor) });
		');

		$this->assertEquals(1, $result['count'] ?? NULL, "un chemin qui croise un cours d'eau y pose un pont");
		$this->assertEquals(0.0, round($result['x'] ?? 99, 3), "le pont est au croisement, en x");
		$this->assertEquals(0.0, round($result['n'] ?? 99, 3), "le pont est au croisement, en n");
		$this->assertEquals(1.0, round($result['sine'] ?? 0, 3), "un croisement droit a un sinus de un");
		$this->assertEquals(1.3, round($result['track'] ?? 0, 3), "le chemin d'un mètre compte sa marge de 0,3 m");
		$this->assertEquals(2.0, round($result['water'] ?? 0, 3), "l'eau a la largeur du cours");
		$this->assertEquals(30, $result['stones'] ?? NULL, "la pièce `pierre` du modèle porte cinq pierres de taille, de deux triangles");
		$this->assertEquals(($result['model'] ?? -1) + 30 + 6, $result['vertices'] ?? NULL, "le pont est le modèle, ses cinq pierres de taille posées à part, et une nappe de deux triangles");
		$this->assertEquals(2.4 + 2.4, round($result['length'] ?? 0, 2), "l'arche s'ouvre à 2,4 m (2 m d'eau et 0,4 de berge), les rampes gardent 2,4 m");
		$this->assertEquals(1.9, round($result['width'] ?? 0, 2), "le tablier fait la largeur du chemin, sa marge et 0,6 m de parapets");

	}

	/**
	 * L'arche s'ouvre d'autant que le chemin croise l'eau en biais ; sous trente degrés, elle s'allongerait sans fin, et le gué reste.
	 */
	public function testAnObliqueCrossingStretchesAndAGrazingOneMakesNone(): void {

		$result = $this->run('
			const oblique = draw([trace(1, "chemin", [[-20, -20], [20, 20]], 1), trace(2, "cours-eau", [[-20, 0], [20, 0]], 2)]);
			const grazing = draw([trace(1, "chemin", [[-20, 0], [20, 0]], 1), trace(2, "cours-eau", [[-20, -7.28], [20, 7.28]], 2)]);
			await settled();
			emit({ oblique: crossingsOf(oblique).map(bridge => bridge.sine), grazing: crossingsOf(grazing).length, grazingMesh: grazing.bridges === null });
		');

		$this->assertEquals([0.707], array_map(fn($sine) => round($sine, 3), $result['oblique'] ?? []), "un croisement à 45° fait un pont, au sinus de 0,707");
		$this->assertEquals(0, $result['grazing'] ?? NULL, "un croisement à 20° ne fait pas de pont");
		$this->assertTrue($result['grazingMesh'] ?? FALSE, "la scène n'a aucun pont à montrer");

	}

	/**
	 * Sur un croisement en biais, la nappe sous l'arche reste dans l'eau : ses six sommets, les derniers de la géométrie, sont tous à
	 * la demi-largeur du cours, que le tracé aille dans un sens ou dans l'autre. Un pont tourné du mauvais côté, ou une nappe biaisée
	 * à l'envers, l'en écarterait.
	 */
	public function testTheWaterSheetFollowsAnObliqueStream(): void {

		$result = $this->run('
			const sheetDistances = decor => {
				const positions = decor.bridges.geometry.attributes.position;
				return Array.from({ length: 6 }, (_, i) => Math.abs(positions.getZ(positions.count - 6 + i)));
			};
			const road = draw([trace(1, "route", [[-20, -20], [20, 20]], null), trace(2, "cours-eau", [[-20, 0], [20, 0]], 2)]);
			const reversed = draw([trace(1, "chemin", [[20, 20], [-20, -20]], 1), trace(2, "cours-eau", [[-20, 0], [20, 0]], 1)]);
			await settled();
			emit({ road: sheetDistances(road), reversed: sheetDistances(reversed) });
		');

		$this->assertEquals(array_fill(0, 6, 1.0), array_map(fn($distance) => round($distance, 3), $result['road'] ?? []), "une route à 45° sur 2 m d'eau garde sa nappe à 1 m de l'axe du cours");
		$this->assertEquals(array_fill(0, 6, 0.5), array_map(fn($distance) => round($distance, 3), $result['reversed'] ?? []), "un chemin tracé à l'envers sur 1 m d'eau garde sa nappe à 0,5 m de l'axe du cours");

	}

	/**
	 * Un chemin qui recroise l'eau à moins d'une longueur de pont du premier croisement passe sur le premier pont. Un pont qui
	 * dépasserait le bout du chemin ne se pose pas. Un chemin et une route sans eau gardent leur carrefour.
	 */
	public function testMeandersEndsAndDryCrossingsMakeNoSecondBridge(): void {

		$result = $this->run('
			const meander = draw([trace(1, "chemin", [[-20, 0], [20, 0]], 1), trace(2, "cours-eau", [[-1, -20], [-1, 1.5], [1, 1.5], [1, -20]], 1)]);
			const end = draw([trace(1, "chemin", [[-1, 0], [20, 0]], 1), trace(2, "cours-eau", [[0, -20], [0, 20]], 1)]);
			const dry = draw([trace(1, "chemin", [[-20, 0], [20, 0]], 1), trace(2, "route", [[0, -20], [0, 20]], null)]);
			await settled();
			emit({ meander: crossingsOf(meander).length, end: crossingsOf(end).length, dry: dry.bridges === null });
		');

		$this->assertEquals(1, $result['meander'] ?? NULL, "deux croisements à deux mètres d'écart font un seul pont");
		$this->assertEquals(0, $result['end'] ?? NULL, "un pont qui dépasserait le bout du chemin ne se pose pas");
		$this->assertTrue($result['dry'] ?? FALSE, "un chemin qui croise une route ne fait pas de pont");

	}

	/**
	 * Une route de cinq mètres sur l'eau : son tablier couvre la chaussée et son bas-côté d'un mètre, plus les parapets.
	 */
	public function testARoadBridgeCoversItsVerge(): void {

		$result = $this->run('
			const decor = draw([trace(1, "route", [[-20, 0], [20, 0]], null), trace(2, "cours-eau", [[0, -20], [0, 20]], 3)]);
			await settled();
			emit({ count: crossingsOf(decor).length, lift: crossingsOf(decor)[0]?.lift, ...extent(decor) });
		');

		$this->assertEquals(1, $result['count'] ?? NULL, "une route sur l'eau fait un pont");
		$this->assertEquals(6.6, round($result['width'] ?? 0, 2), "le tablier d'une route fait 5 m, 1 m de bas-côté et 0,6 m de parapets");
		$this->assertEquals(3.4 + 2.4 * 3, round($result['length'] ?? 0, 2), "l'arche s'ouvre à 3,4 m sur 3 m d'eau, les rampes s'allongent du triple");
		$this->assertEquals(0.12, round($result['lift'] ?? 0, 3), "la nappe se pose sur la chaussée, la plus haute couche de la route");

	}

	/**
	 * Sur une route, les rampes s'allongent et le tablier prend le gris de la chaussée ; la longueur que `crossings()` compte pour
	 * placer le pont est celle du pont dessiné. Sur un chemin, rien ne change : rampes du modèle, tablier clair.
	 */
	public function testARoadBridgeHasLongRampsAndAGreyDeck(): void {

		$result = $this->run('
			const colors = decor => {
				const color = decor.bridges.geometry.attributes.color;
				const count = hex => {
					const tint = new THREE.Color(hex);
					return Array.from({ length: color.count }, (_, i) => Math.abs(color.getX(i) - tint.r) + Math.abs(color.getY(i) - tint.g) + Math.abs(color.getZ(i) - tint.b) < 1e-4).filter(Boolean).length;
				};
				return { deck: count(MapSceneDecor.BRIDGE_DECK), road: count(MapSceneDecor.ROAD.at(-1)[2]) };
			};
			const road = draw([trace(1, "route", [[-20, 0], [20, 0]], null), trace(2, "cours-eau", [[0, -20], [0, 20]], 1)]);
			const path = draw([trace(1, "chemin", [[-20, 0], [20, 0]], 1), trace(2, "cours-eau", [[0, -20], [0, 20]], 1)]);
			await settled();
			emit({ road: { counted: crossingsOf(road)[0].length, ...extent(road), ...colors(road) }, path: { counted: crossingsOf(path)[0].length, ...extent(path), ...colors(path) } });
		');

		$this->assertEquals(round($result['road']['counted'] ?? -1, 3), round($result['road']['length'] ?? 0, 3), "le pont d'une route est aussi long que celui que ses règles comptent");
		$this->assertEquals(1.4 + 2.4 * 3, round($result['road']['length'] ?? 0, 2), "sur 1 m d'eau, l'arche d'une route s'ouvre à 1,4 m et ses rampes s'allongent du triple");
		$this->assertEquals(72, $result['road']['road'] ?? NULL, "les 72 sommets du tablier d'une route prennent le gris de la chaussée");
		$this->assertEquals(0, $result['road']['deck'] ?? NULL, "il ne reste rien du tablier clair sur une route");
		$this->assertEquals(round($result['path']['counted'] ?? -1, 3), round($result['path']['length'] ?? 0, 3), "le pont d'un chemin est aussi long que celui que ses règles comptent");
		$this->assertEquals(1.4 + 2.4, round($result['path']['length'] ?? 0, 2), "un chemin garde les rampes du modèle");
		$this->assertEquals(72, $result['path']['deck'] ?? NULL, "un chemin garde son tablier clair");

	}

	/**
	 * Le pont allongé d'une route tient la règle du bout de tracé : sur une route courte, il dépasserait et ne se pose pas, là où le
	 * pont plus court d'un chemin du même tracé se pose.
	 */
	public function testAShortRoadMakesNoLongBridge(): void {

		$result = $this->run('
			const road = draw([trace(1, "route", [[-4, 0], [6, 0]], null), trace(2, "cours-eau", [[0, -20], [0, 20]], 1)]);
			const path = draw([trace(1, "chemin", [[-4, 0], [6, 0]], 1), trace(2, "cours-eau", [[0, -20], [0, 20]], 1)]);
			await settled();
			emit({ road: crossingsOf(road).length, path: crossingsOf(path).length });
		');

		$this->assertEquals(0, $result['road'] ?? NULL, "à 4 m du bout de la route, un pont de 8,6 m ne se pose pas");
		$this->assertEquals(1, $result['path'] ?? NULL, "le même tracé en chemin porte un pont de 3,8 m");

	}

	/**
	 * Une route droite porte des tirets de ROAD_DASH mètres tous les ROAD_PITCH mètres, deux triangles chacun, à ROAD_MARK du sol ; un
	 * chemin n'en porte aucun, ni une route au calque caché.
	 */
	public function testAStraightRoadIsDashedAndAPathIsNot(): void {

		$result = $this->run('
			const road = draw([trace(1, "route", [[-20, 0], [20, 0]], null)]);
			const path = draw([trace(1, "chemin", [[-20, 0], [20, 0]], 1)]);
			const hidden = draw([{ ...trace(1, "route", [[-20, 0], [20, 0]], null), layer: 12 }]);
			await settled();
			hidden.layers.hidden.add(12);
			hidden.layersChanged();
			await settled();
			const positions = road.stripes.geometry.attributes.position;
			const xs = Array.from({ length: positions.count }, (_, i) => positions.getX(i));
			emit({ vertices: positions.count, heights: [...new Set(Array.from({ length: positions.count }, (_, i) => Math.round(positions.getY(i) * 1000)))], from: Math.min(...xs), to: Math.max(...xs), path: path.stripes === null, hidden: hidden.stripes === null });
		');

		$this->assertEquals(7 * 6, $result['vertices'] ?? NULL, "40 m de route droite portent sept tirets de deux triangles");
		$this->assertEquals([140], $result['heights'] ?? NULL, "le marquage est à 0,14 m, un cran au-dessus de la chaussée");
		$this->assertEquals(-18.5, round($result['from'] ?? 0, 2), "le premier tiret commence à un demi-intervalle du bout");
		$this->assertEquals(20.0, round($result['to'] ?? 0, 2), "le dernier tiret s'arrête au bout de la route");
		$this->assertTrue($result['path'] ?? FALSE, "un chemin n'a pas de marquage");
		$this->assertTrue($result['hidden'] ?? FALSE, "une route au calque caché n'a pas de marquage");

	}

	/**
	 * Le marquage s'interrompt à un carrefour, en croix comme en T : aucun tiret dans la chaussée de l'autre route, bas-côté compris.
	 * Une route qui s'arrête au bord d'une autre en coupe le milieu ; deux routes qui se touchent bout à bout se continuent, trois
	 * routes parties du même point font un carrefour.
	 */
	public function testTheMarkingStopsAtJunctions(): void {

		$result = $this->run('
			const near = decor => {
				const positions = decor.stripes.geometry.attributes.position;
				return Math.min(...Array.from({ length: positions.count }, (_, i) => Math.hypot(positions.getX(i), positions.getZ(i))));
			};
			const cross = draw([trace(1, "route", [[-20, 0], [20, 0]], null), trace(2, "route", [[0, -20], [0, 20]], null)]);
			const tee = draw([trace(1, "route", [[-20, 0], [20, 0]], null), trace(2, "route", [[0, 3], [0, 20]], null)]);
			const path = draw([trace(1, "route", [[-20, 0], [20, 0]], null), trace(2, "chemin", [[0, -20], [0, 20]], 2)]);
			await settled();
			const bands = decor => decor.stripes.geometry.attributes.position.count / 6;
			const angle = 20 * Math.PI / 180;
			const tip = [20 * Math.cos(angle), 20 * Math.sin(angle)];
			const joined = draw([trace(1, "route", [[-20, 0], [0, 0]], null), trace(2, "route", [[0, 0], tip], null)]);
			const bent = draw([trace(1, "route", [[-20, 0], [0, 0], tip], null)]);
			const star = draw([trace(1, "route", [[0, 0], [-20, 0]], null), trace(2, "route", [[0, 0], [20, 0]], null), trace(3, "route", [[0, 0], [0, 20]], null)]);
			const overshoot = draw([trace(1, "route", [[-20, 0], [1, 0]], null), trace(2, "route", [[0, 0], [0, 20]], null)]);
			await settled();
			emit({ cross: near(cross), tee: near(tee), path: near(path), joined: bands(joined), bent: bands(bent), star: near(star), overshoot: near(overshoot) });
		');

		$this->assertTrue(($result['cross'] ?? 0) >= 2.99, "en croix, le marquage s'arrête à 3 m du centre, au bord de l'autre route et de son bas-côté : ".($result['cross'] ?? 'rien'));
		$this->assertTrue(($result['tee'] ?? 0) >= 2.99, "en T, la route qui s'arrête au bord de l'autre en coupe le marquage : ".($result['tee'] ?? 'rien'));
		// Le coude d'une route seule y ajoute deux bandes à un tiret, que deux routes séparées n'ont pas : le tiret s'arrête au bout
		// de la première et reprend au pas de la seconde
		$this->assertTrue(($result['joined'] ?? 0) >= ($result['bent'] ?? 0) - 2, "deux routes bout à bout à 20° gardent leur marquage comme une seule route coudée : ".($result['joined'] ?? 'rien')." bandes contre ".($result['bent'] ?? 'rien'));
		$this->assertTrue(($result['star'] ?? 0) >= 2.99, "trois routes parties du même point font un T et coupent leur marquage : ".($result['star'] ?? 'rien'));
		$this->assertTrue(($result['overshoot'] ?? 0) >= 2.99, "une route qui dépasse d'un mètre la branche qui la rejoint garde son carrefour : ".($result['overshoot'] ?? 'rien'));
		$this->assertTrue(($result['path'] ?? 0) >= 1.14, "un chemin de 2 m coupe aussi le marquage, sur sa largeur et sa marge : ".($result['path'] ?? 'rien'));

	}

	/**
	 * Sur un pont, le marquage quitte la chaussée pour le dessus du tablier, au même pas : au sommet de l'arche, il passe au-dessus
	 * d'un mètre, et il ne reste aucun tiret au niveau du sol sous le pont.
	 */
	public function testTheMarkingClimbsOnTheBridge(): void {

		$result = $this->run('
			const decor = draw([trace(1, "route", [[-20, 0], [20, 0]], null), trace(2, "cours-eau", [[0, -20], [0, 20]], 1)]);
			await settled();
			const [bridge] = crossingsOf(decor);
			const positions = decor.stripes.geometry.attributes.position;
			const points = Array.from({ length: positions.count }, (_, i) => [positions.getX(i), positions.getY(i)]);
			emit({ top: Math.max(...points.map(([, y]) => y)), sunk: points.filter(([x, y]) => Math.abs(x) < bridge.length / 2 - .01 && y < .15).length, deck: points.filter(([x, y]) => Math.abs(x) < 1 && y > 1).length });
		');

		$this->assertTrue(($result['top'] ?? 0) > 1.05, "au sommet de l'arche, le marquage passe au-dessus du tablier : ".($result['top'] ?? 'rien'));
		$this->assertTrue(($result['deck'] ?? 0) > 0, "un tiret passe sur le milieu du pont");
		$this->assertEquals(0, $result['sunk'] ?? NULL, "aucun tiret ne reste au sol sous le pont");

	}

	/**
	 * Une route se pose en travers d'un cours d'eau, qu'elle passe sur son pont, dans un sens comme dans l'autre. Une haie, une bande
	 * fleurie et une clôture butent toujours sur elle (`MapSceneDecor.clash()`).
	 */
	public function testARoadCrossesAStreamButNotAHedge(): void {

		$result = $this->run('
			const crossing = [[0, -20], [0, 20]];
			const decor = draw([
				trace(1, "route", [[-20, 0], [20, 0]], null),
				trace(2, "cours-eau", crossing, 2),
				trace(3, "haie", crossing, null),
				trace(4, "bande-fleurie", crossing, null),
				{ ...trace(5, "cloture", crossing, null), model: "sheep" }
			]);
			await settled();
			const [road, stream, ...barred] = decor.elements;
			const clash = (e, other) => decor.clash(e, other, MapSceneDecor.footprint(e), null);
			emit({
				bridges: crossingsOf(decor).length,
				stream: [clash(road, stream), clash(stream, road)],
				barred: Object.fromEntries(barred.map(e => [e.kit, [clash(road, e), clash(e, road)]]))
			});
		');

		$this->assertEquals(1, $result['bridges'] ?? NULL, "une route posée en travers d'un cours d'eau y trouve son pont");
		$this->assertEquals([FALSE, FALSE], $result['stream'] ?? NULL, "une route et un cours d'eau se croisent, quel que soit celui qu'on pose");
		$this->assertEquals([
			'haie' => [TRUE, TRUE],
			'bande-fleurie' => [TRUE, TRUE],
			'cloture' => [TRUE, TRUE]
		], $result['barred'] ?? NULL, "une haie, une bande fleurie et une clôture butent sur la route, quel que soit celui qu'on pose");

	}

	/**
	 * L'étirement par tranches garde l'épaisseur des parapets (0,3 m) et la longueur des rampes (1,2 m) à toutes les largeurs.
	 * Sur la plus longue arche (6,8 m) et sous les rampes triplées d'une route, la clé garde ses 0,3 m et les bornes leurs 0,36 m,
	 * au bout d'un pont qui reste aussi long que ses règles le comptent.
	 */
	public function testStretchingKeepsParapetsAndRamps(): void {

		$result = $this->run('
			const positions = Float32Array.from(modelPositions);
			const kept = [1.9, 3.9, 6.6].map(width => {
				const shaped = MapSceneDecor.shapeBridge(Float32Array.from(positions), cuts, 3, (width - MapSceneDecor.BRIDGE_ACROSS) / 2);
				const at = (axis, value) => [...positions.keys()].filter(i => i % 3 === axis && Math.abs(positions[i] - value) < 1e-3).map(i => shaped[i]);
				return { parapet: Math.min(...at(2, 1.3)) - Math.max(...at(2, 1)), ramp: Math.min(...at(0, 2.5)) - Math.max(...at(0, 1.3)) };
			});
			const long = MapSceneDecor.shapeBridge(Float32Array.from(positions), cuts, 6.8, 1.8, 3);
			const at = value => [...positions.keys()].filter(i => i % 3 === 0 && Math.abs(positions[i] - value) < 1e-3).map(i => long[i]);
			emit({ kept, key: Math.max(...at(cuts.key)) - Math.min(...at(-cuts.key)), post: Math.max(...at(cuts.end)) - Math.min(...at(cuts.post)), posts: at(cuts.post).length, length: Math.max(...long.filter((_, i) => i % 3 === 0)) * 2 });
		');

		$this->assertEquals(0.3, round($result['key'] ?? 0, 3), "la clé garde 0,3 m sur une arche ouverte à 6,8 m");
		$this->assertTrue(($result['posts'] ?? 0) > 0, "le modèle a des sommets à la face de ses bornes, là où son ancre `borne` le dit");
		$this->assertEquals(0.36, round($result['post'] ?? 0, 3), "les bornes gardent 0,36 m au bout de rampes triplées");
		$this->assertEquals(6.8 + 2.4 * 3, round($result['length'] ?? 0, 3), "le pont reste long de son arche et de ses rampes triplées");

		$result = $result['kept'] ?? [];

		foreach([1.9, 3.9, 6.6] as $i => $width) {
			$this->assertEquals(0.3, round($result[$i]['parapet'] ?? 0, 3), "les parapets gardent 0,3 m sur un tablier de ".$width." m");
			$this->assertEquals(1.2, round($result[$i]['ramp'] ?? 0, 3), "les rampes gardent 1,2 m sur un tablier de ".$width." m");
		}

	}

	/**
	 * Une pierre de taille ne s'étire pas : sur le pont d'une route aux rampes triplées, d'équerre comme sur une arche ouverte à
	 * 6,7 m par une eau croisée de biais, chaque pierre a l'une des cinq mesures du modèle. Leur nombre suit la longueur du mur, zone par
	 * zone : cinq sur le pont que rien n'étire, onze sur la route (quatre par rampe garnie), dix-sept sur la longue arche (trois
	 * par demi-arche garnie). Le pont que rien n'étire porte ses pierres où le modèle les a, et un pont refait porte les mêmes.
	 */
	public function testStonesKeepTheirSizeAndFollowTheLength(): void {

		$result = $this->run('
			// Les pierres d\'un pont dessiné sur l\'axe des x : après le modèle, avant la nappe, six sommets chacune
			const stonesOf = decor => {
				const positions = decor.bridges.geometry.attributes.position;
				const corners = Array.from({ length: positions.count - modelVertices - 6 }, (_, i) => [positions.getX(modelVertices + i), positions.getY(modelVertices + i), positions.getZ(modelVertices + i)]);
				return Array.from({ length: corners.length / 6 }, (_, i) => corners.slice(i * 6, i * 6 + 6));
			};
			const span = (stone, axis) => Math.max(...stone.map(corner => corner[axis])) - Math.min(...stone.map(corner => corner[axis]));
			const sizes = stones => [...new Set(stones.map(stone => span(stone, 0).toFixed(3) + "x" + span(stone, 1).toFixed(3)))].sort();

			// Une eau de 2 m croisée sur la pente 12/5 ouvre l\'arche à 2,6 m sous un chemin de 2 m : le pont du modèle, que rien n\'étire
			const plain = draw([trace(1, "chemin", [[-20, 0], [20, 0]], 2), trace(2, "cours-eau", [[-7.5, -18], [7.5, 18]], 2)]);
			const road = draw([trace(1, "route", [[-20, 0], [20, 0]], null), trace(2, "cours-eau", [[0, -20], [0, 20]], 2)]);
			const oblique = draw([trace(1, "route", [[-20, 0], [20, 0]], null), trace(2, "cours-eau", [[-17, -10], [17, 10]], 3)]);
			await settled();

			const first = Array.from(road.bridges.geometry.attributes.position.array);
			road.bridge();
			const positions = plain.bridges.geometry.attributes.position;

			emit({
				chord: crossingsOf(oblique).map(bridge => (bridge.water + MapSceneDecor.BRIDGE_BANK) / bridge.sine),
				count: { plain: stonesOf(plain).length, road: stonesOf(road).length, oblique: stonesOf(oblique).length },
				sizes: { plain: sizes(stonesOf(plain)), road: sizes(stonesOf(road)), oblique: sizes(stonesOf(oblique)) },
				flat: [plain, road, oblique].map(decor => Math.max(...stonesOf(decor).map(stone => span(stone, 2)))),
				courses: [...new Set(stonesOf(road).filter(stone => Math.abs(stone[0][0]) > 1.2).map(stone => Math.min(...stone.map(corner => corner[1])).toFixed(2)))].sort(),
				humps: new Set(stonesOf(oblique).filter(stone => Math.abs(stone[0][0]) < 3.3).map(stone => Math.min(...stone.map(corner => corner[1])).toFixed(3))).size,
				proud: stonesOf(road).map(stone => Math.abs(stone[0][2]) - 6.6 / 2 - (1.34 - 1.3)),
				astray: Math.max(...stonesOf(plain).flat().map(([x, y]) => Math.min(...Array.from({ length: stonePositions.length / 3 }, (_, i) => Math.max(Math.abs(x - stonePositions[i * 3]), Math.abs(y - stonePositions[i * 3 + 1])))))),
				moved: Math.max(...Array.from({ length: modelVertices }, (_, i) => Math.max(Math.abs(positions.getX(i) - modelPositions[i * 3]), Math.abs(positions.getY(i) - modelPositions[i * 3 + 1])))),
				same: first.every((value, i) => value === road.bridges.geometry.attributes.position.array[i])
			});
		');

		$this->assertEquals([6.71], array_map(fn($chord) => round($chord, 2), $result['chord'] ?? []), "une eau de 3 m croisée à 30° ouvre l'arche à 6,7 m, deux fois et demie celle du modèle");
		$this->assertEquals(['plain' => 5, 'road' => 11, 'oblique' => 17], $result['count'] ?? NULL, "le nombre de pierres suit la longueur du mur");
		$this->assertEquals(5, count($result['sizes']['plain'] ?? []), "les cinq pierres du modèle ont chacune leur mesure");
		$this->assertEquals($result['sizes']['plain'] ?? NULL, $result['sizes']['road'] ?? [], "sur une route, chaque pierre garde l'une des mesures du modèle");
		$this->assertEquals($result['sizes']['plain'] ?? NULL, $result['sizes']['oblique'] ?? [], "sur une longue arche, chaque pierre garde l'une des mesures du modèle");
		$this->assertEquals([0.0, 0.0, 0.0], array_map(fn($depth) => round($depth, 4), $result['flat'] ?? []), "une pierre reste à plat sur son mur");
		$this->assertEquals([-0.034], array_values(array_unique(array_map(fn($gap) => round($gap, 3), $result['proud'] ?? []))), "sur une route, les pierres s'écartent avec leur mur, 6 mm devant lui et derrière la couronne");
		$this->assertEquals(['0.20', '0.25', '0.40', '0.45'], $result['courses'] ?? NULL, "sur les rampes d'une route, une pierre sur deux monte d'une assise de 0,2 m : les deux pierres de rampe du modèle, à 0,20 et 0,25 m, et leurs copies montées");
		$this->assertEquals(9, $result['humps'] ?? NULL, "au-dessus d'une longue arche, les copies d'une pierre suivent le dos d'âne, chacune des neuf à sa hauteur");
		$this->assertTrue(($result['astray'] ?? 1) < 1e-4, "le pont que rien n'étire porte chaque coin de pierre sur un coin de pierre du modèle : ".($result['astray'] ?? 'rien'));
		$this->assertTrue(($result['moved'] ?? 1) < 1e-4, "le pont que rien n'étire garde les sommets du modèle le long de son axe et en hauteur : ".($result['moved'] ?? 'rien'));
		$this->assertTrue($result['same'] ?? FALSE, "un pont refait porte les mêmes pierres aux mêmes places");

	}

	/**
	 * Le pont suit ses tracés : il se déplace avec l'eau qu'on déplace, disparait avec un calque caché ou un tracé masqué, revient
	 * quand on le remontre, part avec l'eau retirée, et la scène fermée ne le refait plus.
	 */
	public function testTheBridgeFollowsMovesLayersAndClosing(): void {

		$result = $this->run('
			const decor = draw([trace(1, "chemin", [[-20, 0], [20, 0]], 1), { ...trace(2, "cours-eau", [[0, -20], [0, 20]], 2), layer: 12 }]);
			const stream = decor.elements.find(e => e.kit === "cours-eau");
			const steps = {};
			await settled();

			stream.p = { x: stream.p.x + 5, n: stream.p.n };
			decor.settle(stream);
			await settled();
			steps.moved = center(decor);

			decor.layers.hidden.add(12);
			decor.layersChanged();
			await settled();
			steps.hidden = (decor.bridges === null);

			decor.layers.hidden.delete(12);
			decor.layersChanged();
			await settled();
			steps.shown = (decor.bridges !== null);

			decor.mask(stream, true);
			await settled();
			steps.masked = (decor.bridges === null);

			decor.mask(stream, false);
			await settled();
			steps.unmasked = (decor.bridges !== null);

			// Comme `erase()`, qui retire de la scène puis de la liste dans le même tour
			decor.drop(stream);
			decor.elements.splice(decor.elements.indexOf(stream), 1);
			await settled();
			steps.removed = (decor.bridges === null);

			let rebuilt = 0;
			decor.bridge = () => rebuilt++;
			decor.dispose();
			await settled();
			steps.rebuiltAfterClose = rebuilt;

			emit(steps);
		');

		$this->assertEquals(5.0, round($result['moved'] ?? 0, 2), "l'eau déplacée de 5 m emporte le pont");
		$this->assertTrue($result['hidden'] ?? FALSE, "le calque de l'eau caché retire le pont");
		$this->assertTrue($result['shown'] ?? FALSE, "le calque remontré remet le pont");
		$this->assertTrue($result['masked'] ?? FALSE, "l'eau masquée retire le pont");
		$this->assertTrue($result['unmasked'] ?? FALSE, "l'eau remontrée remet le pont");
		$this->assertTrue($result['removed'] ?? FALSE, "l'eau retirée emporte le pont");
		$this->assertEquals(0, $result['rebuiltAfterClose'] ?? NULL, "la scène fermée ne refait pas ses ponts");

	}

	/**
	 * Le pire que la scène admette, 2 700 m de tracés posés au mètre et lissés, se croise sans comparer chaque segment de chemin à
	 * chaque segment d'eau : la grille ne lui montre que l'eau de ses cases. Comparés deux à deux, les quelque 5 400 segments de chaque
	 * côté feraient 29 millions de calculs, plusieurs secondes. Le test pèse la complexité et non l'horloge du poste, qu'une borne en
	 * millisecondes lisait : le même cas réduit de moitié, chemin et eaux, se croise en deux fois moins de temps par la grille et en
	 * quatre fois moins tout à tout. Le rapport des deux durées, chacune la meilleure de neuf passes jouées en alternance, se mesure
	 * jusqu'à ce que deux mesures tombent du même côté de 3,4, trois au plus, et le test borne leur médiane à 3,4. Une mesure isolée
	 * s'écarte sur un poste chargé ; la médiane, sous douze et vingt-quatre tests joués en parallèle, est montée à 3,03 sur le code
	 * linéaire et n'est pas descendue sous 3,79 sur un tout à tout : la borne passe entre les deux.
	 */
	public function testTheWorstCaseIsCheap(): void {

		$result = $this->run('
			const zigzag = (from, to, step, shift) => Array.from({ length: Math.round((to - from) / step) + 1 }, (_, i) => ({ x: from + i * step, n: (i % 2) * shift }));
			const worst = length => ({
				walked: [{ kit: "chemin", p: { x: 0, n: 0 }, path: MapSceneDecor.smooth(zigzag(0, length, 1, .5)), wide: 1, def: { layers: MapSceneDecor.TRACK } }],
				streams: Array.from({ length: Math.floor(length / 30) }, (_, k) => ({ kit: "cours-eau", p: { x: 15 + k * 30, n: -15 }, path: MapSceneDecor.smooth(Array.from({ length: 31 }, (_, i) => ({ x: (i % 2) * .5, n: i }))), wide: 1, def: { wide: 1 } }))
			});
			const half = worst(675);
			const full = worst(1350);
			const segments = ({ walked, streams }) => walked[0].path.length + streams.reduce((sum, stream) => sum + stream.path.length, 0);
			const bridges = MapSceneDecor.crossings(full.walked, full.streams, 2.4).length;
			const ratios = cheapness(({ walked, streams }) => MapSceneDecor.crossings(walked, streams, 2.4), half, full);
			emit({ ratios, ratio: [...ratios].sort((a, b) => a - b)[1], bridges, segments: segments(full), grown: segments(full) / segments(half) });
		');

		$this->assertTrue(($result['segments'] ?? 0) > 5000, "le cas éprouvé compte plus de 5 000 segments lissés : ".($result['segments'] ?? 0));
		$this->assertTrue(($result['grown'] ?? 0) > 1.9, "le cas réduit compte deux fois moins de segments : ".($result['grown'] ?? 0));
		$this->assertEquals(45, $result['bridges'] ?? NULL, "chaque eau croisée fait son pont");
		$this->assertTrue(($result['ratio'] ?? 1000) < 3.4, "les croisements du pire cas se trouvent sans comparer tout à tout, rapports : ".json_encode($result['ratios'] ?? NULL));

	}

	/**
	 * Ponts et marquage se refont ensemble à chaque geste sur un tracé. Sur le pire cas de la scène, 1 350 m de route en zigzag au
	 * mètre, 45 cours d'eau qui la croisent et un chemin aussi long qui part d'elle en T, les deux passes trouvent les croisements de
	 * la route avec l'eau (`crossings()`) et ses carrefours avec les tracés marchés (`junctions()`) ; une comparaison de chaque segment
	 * de la route à ceux du chemin en prendrait plusieurs secondes. Sans le chemin, la route ne se comparait qu'à elle-même, qu'elle
	 * saute, et un tout à tout de `junctions()` ne coûtait presque rien. Comme pour les croisements seuls, le test pèse la complexité :
	 * le même cas réduit de moitié, rapporté au cas entier, sur les deux recherches et elles seules. Chronométrer `bridge()` et
	 * `stripe()` entiers y mêlait les maillages, linéaires, qui diluaient la part quadratique, et le ramasse-miettes, qui dispersait le
	 * rapport sous charge. Même médiane de deux ou trois mesures, même borne à 3,4.
	 */
	public function testBridgesAndMarkingTogetherAreCheap(): void {

		$result = $this->run('
			const zigzag = (from, to, step, shift) => Array.from({ length: Math.round((to - from) / step) + 1 }, (_, i) => [from + i * step, (i % 2) * shift]);
			// Un chemin part de la route en T, puis la longe à 20 m, hors de l\'eau : junctions() a un second tracé marché à comparer
			const worst = length => draw([
				trace(1, "route", zigzag(0, length, 1, .5), null),
				trace(1000, "chemin", [[7, 0], ...zigzag(7, length, 1, .5).map(([x, n]) => [x, n + 20])], null),
				...Array.from({ length: Math.floor(length / 30) }, (_, k) => trace(2 + k, "cours-eau", Array.from({ length: 31 }, (_, i) => [15 + k * 30 + (i % 2) * .5, i - 15]), 1))
			]);
			const half = worst(675);
			const full = worst(1350);
			await settled();
			// Les tracés que bridge() et stripe() lisent
			const lines = decor => {
				const walked = shown(decor).filter(e => e.path !== undefined && MapSceneDecor.WALKED.includes(e.kit));
				return { walked, roads: walked.filter(e => e.def.marked === true), streams: shown(decor).filter(e => e.kit === "cours-eau") };
			};
			const ratios = cheapness(({ walked, roads, streams }) => {
				MapSceneDecor.crossings(walked, streams, 2.4);
				MapSceneDecor.junctions(roads, walked);
			}, lines(half), lines(full));
			emit({ ratios, ratio: [...ratios].sort((a, b) => a - b)[1], roads: lines(full).roads.length, junctions: MapSceneDecor.junctions(lines(full).roads, lines(full).walked)[0].length, bridges: crossingsOf(full).length, halfBridges: crossingsOf(half).length, dashes: full.stripes.geometry.attributes.position.count / 6 });
		');

		$this->assertEquals(1, $result['roads'] ?? NULL, "la route porte son marquage");
		$this->assertEquals(1, $result['junctions'] ?? NULL, "le chemin rencontre la route en T");
		$this->assertEquals(45, $result['bridges'] ?? NULL, "chaque eau croisée fait son pont");
		$this->assertEquals(22, $result['halfBridges'] ?? NULL, "le cas réduit porte deux fois moins de ponts");
		$this->assertTrue(($result['dashes'] ?? 0) > 150, "la route porte son marquage : ".($result['dashes'] ?? 0)." bandes");
		$this->assertTrue(($result['ratio'] ?? 1000) < 3.4, "ponts et marquage du pire cas se refont sans comparer tout à tout, rapports : ".json_encode($result['ratios'] ?? NULL));

	}

	/**
	 * Joue un scénario sous node avec les fichiers du décor chargés comme le navigateur les charge, three, et le vrai modèle cuit, et
	 * rend ce qu'il émet.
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
				const THREE = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.module.min.js");
				const addons = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.BufferGeometryUtils.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");
				const { sceneCreateGeometry } = await import("file://" + directory + "/base/scene/static/js/geometry.js");
				const { sceneCreateFigure } = await import("file://" + directory + "/base/scene/static/js/figure.js");

				const load = file => readFileSync(directory + "/" + file);
				const bin = load("base/scene/static/model/models.bin");
				const baked = { index: JSON.parse(load("base/scene/static/model/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				const figure = sceneCreateFigure(THREE, addons, sceneCreateGeometry(THREE, addons), sceneBuildModel);
				// Le modèle sans ses pierres de taille, sa pièce `pierre`, que la scène pose à part
				const modelParts = sceneBuildModel(THREE, baked, "pont").parts;
				const modelPositions = modelParts.filter(part => part.name !== "pierre").flatMap(part => [...part.geometry.attributes.position.array]);
				const modelVertices = modelPositions.length / 3;
				const stonePositions = modelParts.filter(part => part.name === "pierre").flatMap(part => [...part.geometry.attributes.position.array]);
				const { anchors, box: modelBox } = baked.index.models.pont;
				const cuts = { key: anchors.cle[0], foot: anchors.arche[0], post: anchors.borne[0], end: modelBox[1][0] };

				const source = ["base/scene/static/js/plan.js", "base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "production/map/static/js/sceneLayer.js", "production/map/static/js/sceneDecor.js"].map(file => readFileSync(directory + "/" + file, "utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, clearTimeout });
				const { MapSceneDecor, ScenePlanLand } = vm.runInContext(source + "\n;({ MapSceneDecor, ScenePlanLand })", context);

				const trace = (id, kit, points, width) => ({ id, kit, seed: id, angle: 0, size: 1, building: null, layer: null, diameter: null, laying: null, width, model: null, hedge: false, gate: null, zone: null, plot: null, coordinates: [0, 0], trace: points });
				const draw = rows => new MapSceneDecor({
					socle: { THREE, addons, figure, baked },
					plan: { center: [4.85, 45.75], terrain: { grass: "meadow", soil: "brown" }, zones: [], decor: rows, layers: [{ id: 12, name: "Eau", type: null }] },
					geometry: { beds: [], plots: new Map(), zones: new Map(), land: new ScenePlanLand([]), project: ([x, n]) => ({ x, n }), height: () => 0, relief: null },
					parent: new THREE.Group(),
					gradientMap: null,
					diameterLabel: null,
					changed: () => {},
					walked: () => {}
				});
				// Les ponts se refont dans une microtâche du contexte de la scène : un tour de la boucle les laisse passer
				const settled = () => new Promise(resolve => setTimeout(resolve, 0));
				const shown = decor => decor.elements.filter(e => decor.shows(e));
				const crossingsOf = decor => MapSceneDecor.crossings(shown(decor).filter(e => MapSceneDecor.WALKED.includes(e.kit)), shown(decor).filter(e => e.kit === "cours-eau"), 2.4);
				const box = decor => new THREE.Box3().setFromBufferAttribute(decor.bridges.geometry.attributes.position);
				const extent = decor => {
					const { min, max } = box(decor);
					return { length: max.x - min.x, width: Math.max(Math.abs(min.z), Math.abs(max.z)) * 2 - 2 * (1.34 - 1.3) };
				};
				const center = decor => {
					const { min, max } = box(decor);
					return (min.x + max.x) / 2;
				};
				// Le rapport de durée du cas entier `full` au cas réduit de moitié `half` sous `pass`, chacune la meilleure de neuf passes
				// jouées en alternance, mesuré jusqu\'à ce que deux mesures tombent du même côté de 3,4 : un rapport par mesure
				const cheapness = (pass, half, full) => {
					const ratios = [];
					while(ratios.filter(ratio => ratio < 3.4).length < 2 && ratios.filter(ratio => ratio >= 3.4).length < 2) {
						const times = { half: [], full: [] };
						for(let i = 0; i < 9; i++) {
							for(const [size, lines] of [["half", half], ["full", full]]) {
								const start = performance.now();
								pass(lines);
								times[size].push(performance.now() - start);
							}
						}
						ratios.push(Math.min(...times.full) / Math.min(...times.half));
					}
					return ratios;
				};

				'.$scenario.'
			})();
		';

		return $this->evalNode($script) ?? [];

	}

}
