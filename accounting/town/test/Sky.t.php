<?php
namespace town;

/**
 * La foudre et la montgolfière du bourg (`static/js/townSky.js`, `TownLightning` et `TownBalloon`), éprouvées sous node sur
 * les fichiers servis et sur la paire cuite du bourg, avec three : la frappe qu'un clic sur un nuage arme et que la première
 * image qui suit date, la tête visée, la plus proche du nuage parmi celles que l'image montre, le nuage gris le temps de la
 * frappe, le dessin plat de la maquette et la personne effacée sous son squelette, et rien sans tête dans l'image ; la montgolfière qui part au 15 décembre de l'exercice, que le retour de la lecture
 * ne coupe pas et qu'un mois choisi avant le 15 efface, tracée dans l'image de la vue de départ, qui apparait et disparait
 * d'un pouf, ne se clique que pendant son vol, monte de 15 m au clic, haute de 30 m, et ses deux
 * passagers, montés par la fabrique des personnages, qui saluent les 3 s qui suivent le clic ; rien des deux sous
 * `prefers-reduced-motion`.
 *
 * `Date` n'y est servi qu'avec un argument, et `Date.now()`, `performance.now()` et `Math.random()` lèvent : la foudre et le
 * vol suivent l'horloge que `TownScene.frame()` passe, jamais celle de la machine.
 *
 * Lancement : dev/test package=town file=Sky
 */
class SkyTest extends \Test {

	public function testStrikeStartsOnTheImageAfterTheClick(): void {

		$strike = $this->run('
			const { lightning, season, camera, heads } = create();
			const bolt = lightning.bolts[0];
			const grey = () => season.clouds.map(cloud => cloud.root.children.every(mesh => mesh.material === season.grey));

			lightning.update(1000, camera);
			season.clouds[0].root.userData.gesture();
			const armed = [Number.isFinite(bolt.started), grey()];

			lightning.update(2000, camera);
			const dated = [bolt.started, bolt.head === heads.near, grey(), bolt.pieces.bolt.visible];

			lightning.update(2200, camera);
			const gap = bolt.pieces.bolt.visible;

			lightning.update(2300, camera);
			const again = bolt.pieces.bolt.visible;

			season.clouds[0].root.userData.gesture();
			lightning.update(2600, camera);
			const restarted = [bolt.started, bolt.pieces.bolt.visible, grey()[0]];

			lightning.update(3200, camera);
			const ended = [bolt.head === null, bolt.drawing.visible, grey()];

			emit({ armed, dated, gap, again, restarted, ended });
		');

		$this->assertEquals([FALSE, [FALSE, FALSE, FALSE]], $strike['armed'], 'la frappe ne commence pas au clic, qui n\'a pas l\'horloge de la page');
		$this->assertEquals([2, TRUE, [TRUE, FALSE, FALSE], TRUE], $strike['dated'], 'la frappe commence à la première image qui suit le clic, sur la tête la plus proche, et seul le nuage cliqué grisonne');
		$this->assertFalse($strike['gap'], 'l\'éclair s\'éteint un instant entre ses deux coups');
		$this->assertTrue($strike['again'], 'puis retombe');
		$this->assertEquals([2, FALSE, TRUE], $strike['restarted'], 'un clic pendant la frappe ne la relance pas, et le nuage reste gris jusqu\'au bout');
		$this->assertEquals([TRUE, FALSE, [FALSE, FALSE, FALSE]], $strike['ended'], 'au bout de 1,1 s, le dessin est éteint et le nuage reprend ses couleurs');

	}

	public function testDrawingIsFlatFacingTheCameraAndAboveAll(): void {

		$drawing = $this->run('
			const { lightning, season, camera, people } = create();
			const bolt = lightning.bolts[0];

			season.clouds[0].root.userData.gesture();
			lightning.update(2000, camera);

			const feet = people[0].root.getWorldPosition(new THREE.Vector3());
			const pieces = Object.entries(bolt.pieces);

			emit({
				names: pieces.map(([name]) => name),
				orders: pieces.map(([, mesh]) => mesh.renderOrder),
				flat: pieces.every(([, mesh]) => mesh.geometry.attributes.position.array.every((value, index) => index % 3 !== 2 || value === 0)),
				facing: bolt.drawing.quaternion.angleTo(camera.quaternion),
				feet: bolt.drawing.position.distanceTo(feet),
				height: bolt.drawing.scale.y,
				above: pieces.every(([, mesh]) => mesh.material.depthTest === false && mesh.material.depthWrite === false && mesh.material.fog === false && mesh.material.side === THREE.DoubleSide),
				culled: lightning.bolts.some(({ pieces }) => Object.values(pieces).some(mesh => mesh.frustumCulled)),
				shadow: lightning.bolts.some(({ pieces }) => Object.values(pieces).some(mesh => mesh.castShadow || mesh.receiveShadow)),
				triangles: pieces.map(([, mesh]) => mesh.geometry.attributes.position.count / 3)
			});
		');

		$this->assertEquals(['rim', 'star', 'bolt', 'flesh', 'bones', 'sockets'], $drawing['names'], 'le dessin a les six pièces de la maquette, du fond au premier plan');
		$this->assertEquals([40, 41, 42, 43, 44, 45], $drawing['orders'], 'elles se rendent dans cet ordre, après tout ce que le bourg rend');
		$this->assertTrue($drawing['flat'], 'le dessin est plat');
		$this->assertTrue($drawing['facing'] < 1e-6, 'il fait face à la caméra');
		$this->assertTrue($drawing['feet'] < 1e-6, 'il est posé aux pieds de la personne frappée');
		$this->assertEquals(1.8, round($drawing['height'], 3), 'il prend la hauteur de la personne, ce qu\'elle tient compris');
		$this->assertTrue($drawing['above'], 'il passe devant tout, sans brume, des deux faces');
		$this->assertFalse($drawing['culled'], 'une pièce n\'est jamais écartée par sa boite de départ, qui ne dit rien de sa place');
		$this->assertFalse($drawing['shadow'], 'le dessin ne porte ni ne reçoit d\'ombre');
		$this->assertEquals(12, $drawing['triangles'][2], 'l\'éclair pèse 12 triangles, ses six brisures');

	}

	public function testBoltGoesFromTheCloudToTheCrown(): void {

		$bolt = $this->run('
			const { lightning, season, camera } = create();
			const bolt = lightning.bolts[0];

			season.clouds[0].root.userData.gesture();
			lightning.update(2000, camera);

			// En pixels de l\'image, que le dessin plat ne garde que là : le nuage est loin derrière lui
			const pixel = point => point.clone().project(camera).multiply(new THREE.Vector3(550, 335, 0));
			const positions = bolt.pieces.bolt.geometry.attributes.position.array;
			const vertices = Array.from({ length: positions.length / 3 }, (_, index) => pixel(bolt.drawing.localToWorld(new THREE.Vector3().fromArray(positions, index * 3))));
			const nearest = point => Math.min(...vertices.map(vertex => vertex.distanceTo(point)));

			const foot = pixel(season.getFoot(0, new THREE.Vector3()));
			const crown = pixel(bolt.drawing.localToWorld(new THREE.Vector3(0, TownLightning.CROWN, 0)));

			// Le nuage avance avec le vent : le trait le suit à l\'image suivante
			const before = positions.slice(0, 3);
			season.clouds[0].root.position.x += 20;
			season.clouds[0].root.updateMatrixWorld(true);
			lightning.update(2100, camera);

			emit({ foot: nearest(foot), crown: nearest(crown), follows: Array.from(before).join() !== Array.from(bolt.pieces.bolt.geometry.attributes.position.array.slice(0, 3)).join() });
		');

		$this->assertTrue($bolt['foot'] < 3, 'l\'éclair part du dessous du nuage, à l\'image');
		$this->assertTrue($bolt['crown'] < 3, 'l\'éclair arrive sur le crâne du dessin');
		$this->assertTrue($bolt['follows'], 'l\'éclair suit le nuage qui avance');

	}

	public function testBoltKeepsAFloorOfPixels(): void {

		$floor = $this->run('
			// Vu de loin, le trait de la maquette passerait sous le pixel : la caméra recule à 3 000 m
			const width = far => {
				const { lightning, season, camera } = create();
				camera.position.multiplyScalar(far);
				camera.far = 10000;
				camera.updateProjectionMatrix();
				camera.updateMatrixWorld();
				season.clouds[0].root.userData.gesture();
				lightning.update(2000, camera);
				const bolt = lightning.bolts[0];
				const positions = bolt.pieces.bolt.geometry.attributes.position.array;
				const pixel = index => bolt.drawing.localToWorld(new THREE.Vector3().fromArray(positions, index * 3)).project(camera).multiply(new THREE.Vector3(550, 335, 0));
				// Le dernier segment : ses deux sommets du crâne, de part et d\'autre du trait
				const count = positions.length / 3;
				return [pixel(count - 4).distanceTo(pixel(count - 1)), pixel(0).distanceTo(pixel(1))];
			};
			emit({ near: width(1), far: width(5) });
		');

		$this->assertTrue(abs($floor['far'][0] - 1) < 0.05, 'de loin, le trait garde un pixel sur le crâne : '.($floor['far'][0] ?? 'aucun'));
		$this->assertTrue(abs($floor['far'][1] - 2) < 0.05, 'et deux pixels sous le nuage : '.($floor['far'][1] ?? 'aucun'));
		$this->assertTrue($floor['near'][0] > 0.95 and $floor['near'][1] > 1.95, 'de près non plus, il ne s\'amincit pas sous son plancher');

	}

	public function testSkeletonErasesThePersonAndKeepsItsShadow(): void {

		$skeleton = $this->run('
			const { lightning, season, camera, people, feelings } = create();
			const bolt = lightning.bolts[0];
			const [{ body, crate }] = people;
			const look = () => [bolt.pieces.flesh.visible, bolt.pieces.star.visible, body.material.colorWrite, body.material.depthWrite, body.castShadow, crate.material === people.crateMaterial];

			season.clouds[0].root.userData.gesture();
			lightning.update(2000, camera);
			const strike = look();

			lightning.update(2200, camera);
			const erased = look();
			const beat = bolt.pieces.star.scale.x;

			lightning.update(2420, camera);
			const crackle = look();

			lightning.update(2500, camera);
			const again = look();

			lightning.update(3200, camera);
			const ended = [bolt.drawing.visible, body.material === people.bodyMaterial, crate.material === people.crateMaterial];

			lightning.update(3400, camera);

			emit({ strike, erased, beat, crackle, again, ended, feelings });
		');

		$this->assertEquals([FALSE, FALSE, TRUE, TRUE, TRUE, TRUE], $skeleton['strike'], 'au coup, la personne est encore là et le squelette pas encore');
		$this->assertEquals([TRUE, TRUE, FALSE, FALSE, TRUE, TRUE], $skeleton['erased'], 'pendant le squelette, la personne ne s\'écrit plus à l\'écran mais porte son ombre, et la caisse reste');
		$this->assertTrue(abs($skeleton['beat'] - 1) > 0.001, 'l\'étoile bat');
		$this->assertEquals([FALSE, TRUE, TRUE, TRUE, TRUE, TRUE], $skeleton['crackle'], 'quand le squelette grésille, la personne revient un instant devant l\'étoile');
		$this->assertEquals([TRUE, TRUE, FALSE, FALSE, TRUE, TRUE], $skeleton['again'], 'puis s\'efface de nouveau');
		$this->assertEquals([FALSE, TRUE, TRUE], $skeleton['ended'], 'au bout de la frappe, le dessin s\'éteint et la personne reprend sa matière');
		$this->assertEquals([[0, 'surpris'], [0, 'surpris'], [0, 'surpris'], [0, 'surpris'], [0, NULL]], $skeleton['feelings'], 'la personne frappée est surprise tant que son squelette dure, puis la foudre la lâche, une fois');

	}

	public function testStrikeAimsOnlyAHeadInTheImage(): void {

		$aim = $this->run('
			// Une tête juste au-dessus du premier nuage, plus proche de lui que toute autre, mais au-dessus du haut de l\'image
			const framed = () => {
				const { lightning, season, camera, heads } = create({ heads: [[65.7, 250, -12.5], [10, 2, 0]] });
				const above = TownLightning.isFramed(lightning.crown(heads.near, new THREE.Vector3()), camera);

				season.clouds[0].root.userData.gesture();
				lightning.update(2000, camera);

				return [above, lightning.bolts[0].head === heads.far];
			};

			const without = (heads, zoom = 1) => {
				const { lightning, season, camera } = create({ heads });

				camera.zoom = zoom;
				camera.updateProjectionMatrix();

				season.clouds[0].root.userData.gesture();
				lightning.update(2000, camera);

				return [lightning.bolts[0].started, lightning.bolts[0].drawing.visible, season.clouds[0].root.children.some(mesh => mesh.material === season.grey)];
			};

			// Serrée sur le milieu du bourg, la caméra garde la tête qui s\'y tient et perd le nuage
			emit({ framed: framed(), none: without([]), outside: without([[0, 0, 4000]]), cloud: without([[10, 2, 0]], 6) });
		');

		$this->assertEquals([FALSE, TRUE], $aim['framed'], 'la foudre vise la tête la plus proche parmi celles que l\'image montre');
		$this->assertEquals([NULL, FALSE, FALSE], $aim['none'], 'sans personne, un clic sur un nuage ne fait rien');
		$this->assertEquals([NULL, FALSE, FALSE], $aim['outside'], 'sans tête dans l\'image, un clic sur un nuage ne fait rien : pas d\'éclair hors du cadre');
		$this->assertEquals([NULL, FALSE, FALSE], $aim['cloud'], 'un nuage dont le dessous sort de l\'image ne lâche rien : pas d\'éclair venu d\'en dehors');

	}

	public function testEveryCloudIsATarget(): void {

		$targets = $this->run('
			const { season } = create();

			emit({ roots: season.getTargets().map(target => season.clouds.findIndex(cloud => cloud.root === target)) });
		');

		$this->assertEquals([0, 1, 2], $targets['roots'], 'les trois nuages se cliquent');

	}

	public function testLightningMaterialsAreItsOwn(): void {

		$material = $this->run('
			const { lightning, season, camera, materials, people } = create();

			season.clouds[0].root.userData.gesture();
			lightning.update(2000, camera);
			lightning.update(2200, camera);

			const own = [...new Set(lightning.bolts.flatMap(({ pieces }) => Object.values(pieces).map(mesh => mesh.material))), people[0].body.material];
			const cached = own.some(material => [...materials.values()].includes(material));
			const freed = new Set();
			own.forEach(material => material.addEventListener("dispose", () => freed.add(material)));

			lightning.dispose();

			emit({ count: own.length, cached, freed: freed.size, back: people[0].body.material === people.bodyMaterial, shared: lightning.bolts.every(({ pieces }) => pieces.flesh.material === pieces.sockets.material) });
		');

		$this->assertFalse($material['cached'], 'les matières du dessin et la copie effacée ne sont pas du cache du bourg');
		$this->assertTrue($material['shared'], 'une couleur, une matière, partagée par les nuages et les pièces');
		$this->assertEquals([6, 6], [$material['count'], $material['freed']], 'la foudre rend ses cinq matières et la copie effacée de la personne');
		$this->assertTrue($material['back'], 'une personne effacée au départ de la page reprend sa matière');

	}

	public function testBalloonPassesOnEachFifteenthOfDecember(): void {

		$passages = $this->run('
			emit({
				civil: TownBalloon.getPassages(months("2025-01", 12), 10),
				shifted: TownBalloon.getPassages(months("2025-07", 12), 10),
				long: TownBalloon.getPassages(months("2024-12", 18), 10),
				current: TownBalloon.getPassages(months("2025-01", 10), 10)
			});
		');

		$this->assertEquals([round((11 + 14 / 31) * 10, 6)], array_map(fn($passage) => round($passage, 6), $passages['civil']), 'un exercice civil passe le 15 décembre dans son dernier mois');
		$this->assertEquals([round((5 + 14 / 31) * 10, 6)], array_map(fn($passage) => round($passage, 6), $passages['shifted']), 'un exercice qui commence en juillet le passe dans son sixième mois, dans l\'ordre de l\'exercice');
		$this->assertEquals(2, count($passages['long']), 'un exercice de dix-huit mois qui porte deux décembres a deux passages');
		$this->assertEquals([], $passages['current'], 'un exercice sans décembre n\'en a aucun');

	}

	public function testFifteenthReachedDuringAFlightDoesNotRestartIt(): void {

		// Dix-huit mois de 8 s : les deux 15 décembre tombent vers 3,6 et 99,6 s, et d'un tour à l'autre 48 s seulement séparent
		// le second du premier, moins que les 50 s d'un vol
		$departures = $this->run('
			const { balloon } = create({ year: months("2024-12", 18), monthLength: 8 });
			const departures = [];

			for(let step = 0; step <= 5000; step++) {
				const flight = balloon.flight;
				balloon.update(1000 + step * 100, (step / 10) % 144);
				if(balloon.flight !== null && balloon.flight !== flight) {
					departures.push(balloon.flight.passage);
				}
			}

			emit({ departures, passages: balloon.passages });
		');

		[$first, $second] = $departures['passages'];

		$this->assertEquals([$first, $second, $second, $second], $departures['departures'], 'un 15 décembre atteint pendant un vol ne le relance pas : à partir du deuxième tour, un exercice de dix-huit mois ne la voit passer qu\'une fois');

	}

	public function testBalloonFliesFromTheFifteenthAndTheLoopDoesNotCutIt(): void {

		$flight = $this->run('
			const { balloon } = create();
			const [passage] = balloon.passages;
			const state = () => [balloon.root.visible, balloon.getTargets().length];

			balloon.update(1000, passage - 1);
			const before = state();

			balloon.update(1100, passage + .1);
			const departed = [balloon.flight !== null, balloon.flight?.departure];

			balloon.update(1100 + TownBalloon.FLIGHT * 500, 119);
			const middle = [...state(), balloon.balloon.root.position.x, balloon.balloon.root.scale.x];

			// La lecture revient au début de l\'exercice
			balloon.update(2100 + TownBalloon.FLIGHT * 500, 1);
			const looped = state();

			balloon.update(1200 + TownBalloon.FLIGHT * 1000, 5);
			const ended = state();

			emit({ before, departed, middle, looped, ended, from: TownBalloon.LINE.from, to: TownBalloon.LINE.to });
		');

		$this->assertEquals([FALSE, 0], $flight['before'], 'avant le 15 décembre, la montgolfière n\'est ni dans l\'image ni sous le clic');
		$this->assertEquals([TRUE, 1.1], $flight['departed'], 'elle part à l\'image où la lecture passe le 15 décembre');
		$this->assertEquals([TRUE, 1], array_slice($flight['middle'], 0, 2), 'en vol, elle se voit et se clique');
		$this->assertTrue($flight['middle'][2] > $flight['from'] and $flight['middle'][2] < $flight['to'], 'elle traverse le ciel d\'ouest en est');
		$this->assertEquals(3.2, round($flight['middle'][3], 4), 'au milieu de sa course, elle a toute sa taille : le pouf n\'est qu\'aux deux bouts');
		$this->assertEquals([TRUE, 1], $flight['looped'], 'le retour de la lecture au début de l\'exercice ne coupe pas son vol');
		$this->assertEquals([FALSE, 0], $flight['ended'], 'au bout de sa traversée, elle n\'est plus nulle part');

	}

	public function testChosenMonthBeforeTheFifteenthErasesTheFlight(): void {

		$rewind = $this->run('
			const { balloon } = create();
			const [passage] = balloon.passages;

			balloon.update(1000, passage - 1);
			balloon.update(1100, passage + .1);

			// Un mois choisi après le 15 ne l\'efface pas, un mois choisi avant si
			balloon.rewind(passage + 5);
			balloon.update(1200, passage + 5);
			const after = balloon.root.visible;

			balloon.rewind(passage - 20);
			balloon.update(1300, passage - 20);
			const erased = [balloon.root.visible, balloon.getTargets().length];

			// La lecture repasse le 15 décembre : elle repart
			balloon.update(1400, passage + .1);
			const again = [balloon.root.visible, balloon.flight.departure];

			// Lecture avant le 15, puis un mois choisi en arrière : ce n\'est pas le retour de la boucle, rien ne part
			const { balloon: before } = create();
			before.update(1000, passage - 30);
			before.rewind(5);
			before.update(1100, 5);
			const backward = before.flight;

			emit({ after, erased, again, backward });
		');

		$this->assertTrue($rewind['after'], 'un mois choisi après le 15 décembre ne l\'efface pas');
		$this->assertEquals([FALSE, 0], $rewind['erased'], 'un mois choisi avant le 15 décembre l\'efface');
		$this->assertEquals([TRUE, 1.4], $rewind['again'], 'et la lecture qui repasse le 15 la fait repartir');
		$this->assertEquals(NULL, $rewind['backward'], 'un mois choisi en arrière, la lecture étant avant le 15 décembre, ne fait partir aucun vol');

	}

	public function testDecemberChosenBeforeTheFirstImageStartsTheFlight(): void {

		$first = $this->run('
			const { balloon } = create();
			const [passage] = balloon.passages;

			// Décembre choisi dès l\'ouverture, avant que la scène ait rendu une image
			balloon.rewind(120 - 1e-6);
			balloon.update(1000, 120 - 1e-6);

			emit({ passage, flight: balloon.flight, visible: balloon.root.visible });
		');

		$this->assertEquals(['passage' => $first['passage'], 'departure' => 1], $first['flight'], 'décembre choisi avant la première image fait partir le vol du 15');
		$this->assertTrue($first['visible'], 'et elle se montre dès cette image');

	}

	public function testClickedBalloonClimbsBurnsAndWaves(): void {

		$click = $this->run('
			const { balloon } = create();
			const [passage] = balloon.passages;
			const read = () => [balloon.balloon.root.position.y, balloon.balloon.bones.flamme.scale.y, ...balloon.crew.map(({ arm, way }) => arm.rotation.z * way)];
			// Le visage de chacun : vrai quand il montre celui du repos
			const resting = () => balloon.crew.map(({ body: { face } }) => face.mesh.geometry === face.rest);

			balloon.update(1000, passage - 1);
			balloon.update(2000, passage);
			balloon.update(20000, passage);
			const still = read();
			const stillFaces = resting();

			balloon.balloon.root.userData.gesture();
			const armed = balloon.climbed;

			balloon.update(21000, passage);
			const dated = balloon.climbed;

			// Le salut, lu à chaque image
			const waving = Array.from({ length: 30 }, (_, step) => {
				balloon.update(21000 + step * 100, passage);
				return read();
			});
			const [up, late] = [waving[15], waving[28]];
			const highest = Math.max(...waving.map(arms => Math.max(...arms.slice(2))));
			const wavingFaces = resting();

			balloon.update(24500, passage);
			const waved = read();
			const wavedFaces = resting();

			balloon.balloon.root.userData.gesture();
			balloon.update(25500, passage);
			const again = balloon.climbed;

			balloon.update(30000, passage);
			const down = read();

			emit({ still, armed: Number.isFinite(armed), dated, up, late, highest, waved, again, down, rise: TownBalloon.RISE, faces: [stillFaces, wavingFaces, wavedFaces], wave: TownBalloon.WAVE });
		');

		[, , $left, $right] = $click['up'];

		$this->assertFalse($click['armed'], 'le clic arme la montée sans la dater');
		$this->assertEquals(21, $click['dated'], 'la montée commence à l\'image qui suit le clic');
		$this->assertTrue($click['waved'][0] > $click['still'][0] + $click['rise'] / 2, 'cliquée, elle monte');
		$this->assertTrue($left > 1.4 and $right > 1.4, 'ses deux passagers lèvent le bras du côté du vide');
		$this->assertTrue($click['highest'] > 2.6 and $click['highest'] <= 2.8, 'à 2,6 rad, la main qui s\'agite de 0,2 autour, jamais plus haut (PER-15, '.round($click['highest'], 2).' rad)');
		$this->assertEquals(3, $click['wave'], 'le salut dure 3 s après le clic, comme `SALUT_S` de la maquette (montgolfiere.js:20)');
		$this->assertTrue($click['late'][2] > 0 and $click['late'][3] > 0, '2,8 s après le clic, ils saluent encore (PER-50)');
		$this->assertTrue(abs($click['waved'][2]) < 1e-9 and abs($click['waved'][3]) < 1e-9, '3,5 s après, leur salut fini, ils ont baissé le bras pendant qu\'elle monte encore (PER-50)');
		$this->assertEquals([[TRUE, TRUE], [FALSE, FALSE], [TRUE, TRUE]], $click['faces'], 'ils sourient le temps du salut, comme `salutNacelle` de la maquette (acteurs.js:152), et reprennent le visage du repos ensuite');
		$this->assertEquals(21, $click['again'], 'un clic pendant la montée ne la relance pas');
		$this->assertTrue(abs($click['down'][0] - $click['still'][0]) < 3 and abs($click['down'][2]) < 1e-9 and abs($click['down'][3]) < 1e-9, 'la montée finie, elle est redescendue et ses passagers ont baissé le bras');

	}

	public function testBurnerFlaresOnClick(): void {

		$flame = $this->run('
			const { balloon } = create();
			const [passage] = balloon.passages;

			balloon.update(1000, passage - 1);
			balloon.update(2000, passage);
			const idle = balloon.balloon.bones.flamme.scale.y;

			balloon.balloon.root.userData.gesture();
			balloon.update(3000, passage);
			balloon.update(4500, passage);

			emit({ idle, burning: balloon.balloon.bones.flamme.scale.y });
		');

		$this->assertTrue(abs($flame['idle'] - .35) < .01, 'en vol, le brûleur est en veilleuse');
		$this->assertTrue($flame['burning'] > 1.5, 'cliquée, il crache');

	}

	public function testFlameNeverHangsBelowTheMouth(): void {

		// Le pied de la flamme relevé en veilleuse, puis sur toute la chauffe qui suit un clic, une image toutes les 10 ms : un pas
		// plus large manquerait le sommet du sinus de 31 rad/s qui fait vaciller l'os, donc son échelle la plus forte
		$flame = $this->run('
			const { balloon } = create();
			const [passage] = balloon.passages;
			const { flamme, enveloppe } = balloon.balloon.bones;
			const low = bone => new THREE.Box3().setFromObject(bone, true).min.y;
			const read = () => {
				balloon.root.updateMatrixWorld(true);
				return { scale: flamme.scale.y, foot: low(flamme), mouth: low(enveloppe) };
			};

			// En veilleuse une fois le pouf d\'entrée passé : pendant, la montgolfière est trop petite pour qu\'un écart se lise
			balloon.update(1000, passage - 1);
			balloon.update(2000, passage);
			balloon.update(20000, passage);
			const idle = read();

			balloon.balloon.root.userData.gesture();
			balloon.update(21000, passage);

			const burning = Array.from({ length: 400 }, (_, step) => {
				balloon.update(21000 + step * 10, passage);
				return read();
			});
			const strongest = burning.reduce((top, frame) => (frame.scale > top.scale) ? frame : top);

			emit({ idle, strongest, lowest: Math.min(...burning.map(frame => frame.foot - frame.mouth)) });
		');

		$this->assertTrue(abs($flame['idle']['scale'] - .35) < .01, 'relevée en veilleuse');
		$this->assertTrue($flame['strongest']['scale'] > 2.7, 'relevée au sommet de la chauffe, l\'os étiré à '.round($flame['strongest']['scale'], 3).' (TownBalloon.update(), au plus 2,75)');
		$this->assertTrue($flame['idle']['foot'] >= $flame['idle']['mouth'], 'en veilleuse, la flamme ne dépasse pas sous la bouche de l\'enveloppe ('.round($flame['idle']['mouth'] - $flame['idle']['foot'], 3).' m dessous) : son pivot est à la bouche (os « flamme », montgolfiere.blend)');
		$this->assertTrue($flame['strongest']['foot'] >= $flame['strongest']['mouth'], 'au sommet de la chauffe, la flamme ne dépasse pas sous la bouche de l\'enveloppe ('.round($flame['strongest']['mouth'] - $flame['strongest']['foot'], 3).' m dessous) : elle pousse vers le haut, dans l\'enveloppe');
		$this->assertTrue($flame['lowest'] >= 0, 'à aucune image de la chauffe la flamme ne sort sous la bouche');

	}

	public function testEnvelopeGlowsFromTheMouthWhileBurning(): void {

		// La lueur relevée comme la flamme, en veilleuse puis sur la chauffe qui suit un clic, et sous prefers-reduced-motion
		// après un clic. Le programme se compile sur la carte : la copie de la matière se compile ici sur les sources du toon de
		// three, pour lire ce que la lueur y ajoute
		$glow = $this->run('
			const play = (moving, clicked) => {

				const { balloon, materials } = create({ moving });
				const [passage] = balloon.passages;

				balloon.update(1000, passage - 1);
				balloon.update(2000, passage);
				balloon.update(20000, passage);
				const idle = balloon.glow.value;

				balloon.balloon.root.userData.gesture();
				const burning = Array.from({ length: 400 }, (_, step) => {
					balloon.update(21000 + step * 10, passage);
					return balloon.glow.value;
				});

				return { balloon, materials, idle, strongest: Math.max(...burning), after: burning.at(-1) };

			};

			const { balloon, materials, idle, strongest, after } = play(true);
			const still = play(false);

			const pieces = [];
			balloon.balloon.root.traverse(object => object.isMesh && pieces.push(object));
			const envelope = new Set();
			balloon.balloon.bones.enveloppe.traverse(object => object.isMesh && envelope.add(object));

			const [glowing] = balloon.glowing;
			const shader = { uniforms: {}, vertexShader: THREE.ShaderLib.toon.vertexShader, fragmentShader: THREE.ShaderLib.toon.fragmentShader };
			glowing.onBeforeCompile(shader);
			const [, from, to] = shader.fragmentShader.match(/smoothstep\(([\d.-]+), ([\d.-]+), vBalloonHeight\)/) ?? [];
			const height = new THREE.Box3();
			envelope.forEach(piece => height.union(new THREE.Box3().setFromBufferAttribute(piece.geometry.attributes.position)));

			emit({
				idle, strongest, after, strength: TownBalloon.GLOW.strength,
				still: [still.idle, still.strongest],
				envelope: [...envelope].every(mesh => balloon.glowing.includes(mesh.material)),
				others: pieces.filter(mesh => envelope.has(mesh) === false).every(mesh => balloon.glowing.includes(mesh.material) === false),
				shared: balloon.glowing.every(material => [...materials.values()].some(cached => cached.color === material.color && cached !== material)),
				uniform: shader.uniforms.balloonGlow === balloon.glow,
				varying: shader.vertexShader.includes("vBalloonHeight = position.y;"),
				band: [Number(from), Number(to), height.min.y, height.max.y]
			});
		');

		$this->assertEquals(0, $glow['idle'], 'en veilleuse, l\'enveloppe ne luit pas');
		$this->assertTrue($glow['strongest'] > .95 * $glow['strength'], 'au sommet de la chauffe, l\'enveloppe luit à '.round($glow['strongest'], 3).' (TownBalloon.GLOW, au plus '.$glow['strength'].')');
		$this->assertEquals(0, $glow['after'], 'la chauffe passée, la lueur s\'éteint avec la flamme');
		$this->assertEquals([0, 0], $glow['still'], 'sous prefers-reduced-motion, l\'enveloppe ne luit jamais, même après un clic');
		$this->assertTrue($glow['envelope'], 'chaque pièce de l\'enveloppe porte la lueur');
		$this->assertTrue($glow['others'], 'la nacelle, le brûleur et la flamme ne la portent pas');
		$this->assertTrue($glow['shared'], 'la matière qui luit est une copie de celle du cache et en partage la couleur : une couleur posée sur l\'une vaut pour l\'autre');
		$this->assertTrue($glow['uniform'], 'le programme lit la force que TownBalloon.update() règle');
		$this->assertTrue($glow['varying'], 'la lueur se règle sur la hauteur dans le modèle');

		[$from, $to, $bottom, $top] = $glow['band'];

		$this->assertTrue(abs($from - $bottom) < .01, 'la lueur est pleine à la bouche de l\'enveloppe ('.round($from, 3).' m, bouche à '.round($bottom, 3).' m)');
		$this->assertTrue($to > $from and $to < $top - 1, 'elle s\'éteint en montant, à '.round($to, 3).' m, plus d\'un mètre sous le sommet de l\'enveloppe ('.round($top, 3).' m) : l\'enveloppe entière ne se colore pas');

	}

	public function testNothingUnderReducedMotion(): void {

		$still = $this->run('
			const { lightning, season, camera, balloon } = create({ moving: false });
			const [passage] = balloon.passages;

			season.clouds[0].root.userData.gesture();
			lightning.update(1000, camera);
			lightning.update(2000, camera);

			balloon.update(1000, passage - 1);
			balloon.update(2000, passage + .1);

			emit({ strike: [lightning.bolts[0].started, lightning.bolts[0].drawing.visible], balloon: [balloon.root.visible, balloon.getTargets().length] });
		');

		$this->assertEquals([NULL, FALSE], $still['strike'], 'sous prefers-reduced-motion, un clic sur un nuage ne lâche pas la foudre');
		$this->assertEquals([FALSE, 0], $still['balloon'], 'sous prefers-reduced-motion, la montgolfière ne passe pas');

	}

	public function testBalloonSeatsBothPassengersWithoutShadow(): void {

		$balloon = $this->run('
			const { balloon, materials } = create();
			const cached = new Set(materials.values());
			const passengers = new Set(balloon.crew.flatMap(({ body }) => { const meshes = []; body.root.traverse(object => object.isMesh && meshes.push(object)); return meshes; }));
			const meshes = [];
			balloon.root.traverse(object => object.isMesh && meshes.push(object));

			emit({
				names: balloon.crew.map(({ slug }) => slug),
				cached: meshes.filter(mesh => passengers.has(mesh) === false).every(mesh => cached.has(mesh.material) !== balloon.glowing.includes(mesh.material)),
				painted: [...passengers].every(mesh => mesh.material === balloon.material && mesh.material.vertexColors && mesh.material.gradientMap !== null),
				shadow: meshes.some(mesh => mesh.castShadow || mesh.receiveShadow),
				seats: balloon.crew.map(({ body }) => [body.root.parent === balloon.balloon.root, body.root.scale.x, body.root.position.toArray()]),
				anchors: TownBalloon.CREW.map(({ anchor }) => balloon.balloon.anchors[anchor]),
				arms: balloon.crew.map(({ arm, other, body: { bones } }) => [arm === bones.brasG, other === bones.brasG]),
				hands: balloon.crew.map(({ body }) => [body.tool, Object.hasOwn(body.bones, "objet")]),
				triangles: balloon.crew.map(({ body }) => { let count = 0; body.root.traverse(object => { if(object.isMesh) { count += object.geometry.index === null ? object.geometry.attributes.position.count / 3 : object.geometry.index.count / 3; } }); return count; })
			});
		');

		$this->assertEquals(['passager-g', 'passager-d'], $balloon['names'], 'les deux passagers sont dans la nacelle, montés de la paire du bourg');
		$this->assertTrue($balloon['cached'], 'chaque matière de la montgolfière vient du cache du bourg, que TownScene.close() rend, sauf celles de la lueur de l\'enveloppe, qu\'elle rend elle-même');
		$this->assertTrue($balloon['painted'], 'ses passagers se peignent par sommet, sur la matière de la montgolfière, aux marches du toon du bourg');
		$this->assertFalse($balloon['shadow'], 'la montgolfière et ses passagers ne portent ni ne reçoivent d\'ombre');
		$this->assertEquals(array_map(fn($anchor) => [TRUE, 0.58, $anchor], $balloon['anchors']), $balloon['seats'], 'chaque passager est posé sur sa place de la nacelle, à 0,58 de sa taille, comme dans la maquette (PER-51)');
		$this->assertEquals([0.27, -0.27], array_map(fn($anchor) => round($anchor[0], 4), $balloon['anchors']), 'chacun à 0,27 de l\'axe de la nacelle, l\'un à gauche, l\'autre à droite (PER-51)');
		$this->assertEquals([[TRUE, FALSE], [FALSE, TRUE]], $balloon['arms'], 'chacun salue du bras du côté du vide, le passager de gauche du gauche et celui de droite du droit');
		$this->assertEquals([[NULL, FALSE], [NULL, FALSE]], $balloon['hands'], 'ils n\'ont rien en main');
		$this->assertTrue(max($balloon['triangles']) <= 2000, 'chacun sous le plafond de 2 000 triangles d\'un personnage de scène ('.implode(', ', $balloon['triangles']).')');

	}

	public function testWavingHandsRiseAboveTheRim(): void {

		$wave = $this->run('
			const { balloon } = create();
			const [passage] = balloon.passages;
			const root = balloon.balloon.root;
			const passengers = new Set(balloon.crew.flatMap(({ body }) => { const meshes = []; body.root.traverse(object => object.isMesh && meshes.push(object)); return meshes; }));
			// Dans le repère de la montgolfière, à sa taille de modèle : ce qui ne monte pas plus haut que 1,1 m est la nacelle
			// (osier et rangs), le plancher cuit avec les montants, les suspentes et le brûleur montent au-delà
			const local = (mesh, index) => root.worldToLocal(new THREE.Vector3().fromBufferAttribute(mesh.geometry.attributes.position, index).applyMatrix4(mesh.matrixWorld));
			const tops = mesh => Array.from({ length: mesh.geometry.attributes.position.count }, (_, index) => local(mesh, index));

			balloon.update(1000, passage - 1);
			balloon.update(2000, passage);
			balloon.update(20000, passage);
			balloon.balloon.root.userData.gesture();
			balloon.update(21000, passage);
			balloon.update(22200, passage);
			balloon.root.updateMatrixWorld(true);

			const basket = [];
			root.traverse(object => object.isMesh && passengers.has(object) === false && basket.push(object));
			const rim = Math.max(...basket.map(mesh => Math.max(...tops(mesh).map(point => point.y))).filter(top => top <= 1.1));

			emit({
				rim,
				shoulders: balloon.crew.map(({ arm }) => root.worldToLocal(arm.getWorldPosition(new THREE.Vector3())).y),
				hands: balloon.crew.map(({ arm }) => { const points = []; arm.traverse(object => object.isMesh && points.push(...tops(object))); return points.reduce((top, point) => point.y > top.y ? point : top); }).map(point => [point.x, point.y])
			});
		');

		$this->assertEquals(1.0, round($wave['rim'], 3), 'le bord de la nacelle est à 1 m de son pied');
		$this->assertTrue(min($wave['shoulders']) > $wave['rim'] + .1, 'leurs épaules dépassent le bord de la nacelle ('.implode(', ', array_map(fn($y) => round($y, 2), $wave['shoulders'])).' m)');
		$this->assertTrue(min(array_column($wave['hands'], 1)) > $wave['rim'] + .3, '1,2 s après le clic, chaque main est en l\'air, à plus de 0,3 m au-dessus du bord ('.implode(', ', array_map(fn($hand) => round($hand[1], 2), $wave['hands'])).' m)');
		$this->assertTrue(max(array_map(fn($hand) => abs($hand[0]), $wave['hands'])) < .6, 'et reste en deçà des suspentes des coins');

	}

	public function testBalloonIsThirtyMetresTall(): void {

		$size = $this->run('
			const { balloon } = create();
			const [passage] = balloon.passages;

			balloon.update(1000, passage - 1);
			balloon.update(2000, passage);
			balloon.update(2000 + TownBalloon.FLIGHT * 500, passage);

			emit({ scale: balloon.balloon.root.scale.x, height: new THREE.Box3().setFromObject(balloon.balloon.root).getSize(new THREE.Vector3()).y });
		');

		$this->assertEquals(3.2, round($size['scale'], 4), 'grossie 3,2 fois, comme `GROSSIE` de la maquette (montgolfiere.js:8)');
		$this->assertTrue($size['height'] > 29.5 and $size['height'] < 31, 'elle mesure 30 m de haut dans le bourg, du pied de la nacelle au sommet de l\'enveloppe ('.round($size['height'], 1).' m)');

	}

	public function testBalloonWithoutCrewFliesAndDisposesItsCrew(): void {

		$crew = $this->run('
			const empty = create({ crew: false }).balloon;
			const [passage] = empty.passages;
			empty.update(1000, passage - 1);
			empty.balloon.root.userData.gesture();
			empty.update(2000, passage);
			empty.update(3000, passage);
			empty.dispose();

			const { balloon } = create();
			let disposed = 0;
			balloon.material.addEventListener("dispose", () => disposed++);
			const faces = balloon.crew.flatMap(({ body: { face } }) => [face.rest]);
			faces.forEach(geometry => geometry.addEventListener("dispose", () => disposed++));
			balloon.glowing.forEach(material => material.addEventListener("dispose", () => disposed++));
			balloon.dispose();

			emit({ empty: [empty.crew.length, empty.root.visible], disposed, faces: faces.length, glowing: balloon.glowing.length });
		');

		$this->assertEquals([0, TRUE], $crew['empty'], 'tant que la fabrique des personnages n\'est pas chargée, elle vole et se clique sans passagers');
		$this->assertTrue($crew['glowing'] > 0, 'l\'enveloppe a ses matières de lueur');
		$this->assertEquals(1 + $crew['faces'] + $crew['glowing'], $crew['disposed'], 'sa fermeture rend la matière des passagers, le visage du repos de chacun et les matières de la lueur de l\'enveloppe');

	}

	public function testClickedBalloonRisesFifteenMetresAndBurnsOverThreeSeconds(): void {

		$climb = $this->run('
			const { balloon } = create();
			const [passage] = balloon.passages;
			const root = balloon.balloon.root;

			balloon.update(1000, passage - 1);
			balloon.update(2000, passage);
			balloon.update(20000, passage);
			const still = root.position.y;

			balloon.balloon.root.userData.gesture();
			balloon.update(21000, passage);

			// La hauteur prise, image par image, sur les 8 s de la montée, et le brûleur 3,2 s puis 3,7 s après le clic
			const heights = Array.from({ length: 81 }, (_, step) => {
				balloon.update(21000 + step * 100, passage);
				return root.position.y;
			});

			balloon.update(24200, passage);
			const burning = balloon.balloon.bones.flamme.scale.y;
			balloon.update(24700, passage);
			const idle = balloon.balloon.bones.flamme.scale.y;

			emit({ rise: Math.max(...heights) - still, burning, idle });
		');

		$this->assertTrue($climb['rise'] > 13.5 and $climb['rise'] < 16.5, 'cliquée, elle monte de 15 m, comme la maquette (scenettes.js:487), au balancement de 1,2 m près ('.round($climb['rise'], 1).' m)');
		$this->assertTrue($climb['burning'] > 1.5, '3,2 s après le clic, le brûleur crache encore : il chauffe 3,6 s, `MONTE_S * .45` de la maquette');
		$this->assertTrue(abs($climb['idle'] - .35) < .01, '3,7 s après, il est revenu à la veilleuse');

	}

	public function testCourseNeverTurnsBackOnANarrowCanvas(): void {

		// Un téléphone de 360 px : l'en-tête au-dessus du canevas, des boutons des vues de 150 px qui en tiennent le coin
		$course = $this->run('
			const { balloon, camera } = create();
			const size = { width: 332, height: 341 };
			const tools = { x: 240, y: 30, width: 150, height: 44 };

			balloon.trace(camera, size, { head: null, tools, sign: null, families: [], plates: [] });

			const samples = Array.from({ length: 801 }, (_, step) => balloon.course.curve.getPointAt(step / 800, new THREE.Vector3()).x);

			emit({ back: Math.max(...samples.slice(1).map((x, index) => samples[index] - x)) });
		');

		$this->assertTrue($course['back'] < .5, 'le vol ne revient jamais sur ses pas, même quand les boutons des vues tiennent le coin d\'un canevas étroit');

	}

	public function testCourseCrossesTheStartViewImage(): void {

		// La caméra de départ du ciel, sur un canevas de 1100 × 670 : l'en-tête en haut à gauche, les boutons des vues en haut à
		// droite, le haut de l'enseigne à 230 px
		$course = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const head = { x: 160, y: 50, width: 320, height: 100 };
			const tools = { x: 1030, y: 40, width: 100, height: 48 };
			const sign = 230;

			balloon.trace(camera, size, { head, tools, sign, families: [], plates: [] });

			const { curve, from, to } = balloon.course;
			const at = progress => curve.getPointAt(progress, new THREE.Vector3());
			const samples = Array.from({ length: 401 }, (_, step) => at(step / 400));

			// Chaque pied de nacelle reporté dans le monde retombe à l écran sur le point du tracé, à l altitude du vol
			const placed = [.1, .4, .7].map(progress => {
				const place = balloon.getPlace(progress, new THREE.Vector3());
				const screen = place.clone().project(camera);
				const point = at(progress);
				return [place.y, Math.hypot((screen.x + 1) / 2 * size.width - point.x, (1 - screen.y) / 2 * size.height - point.y)];
			});

			// Le vol : il part au pouf d entrée, et la montgolfière disparait au bout du pouf de sortie
			const [passage] = balloon.passages;
			balloon.update(1000, passage - 1);
			balloon.update(2000, passage);
			const length = (to - from) * TownBalloon.FLIGHT;
			balloon.update(2000 + (length - .05) * 1000, passage);
			const last = balloon.root.visible;
			balloon.update(2000 + (length + .05) * 1000, passage);
			const gone = balloon.root.visible;

			emit({
				ends: [samples[0].x, samples[400].x],
				entry: [at(from).x, at(from).y],
				exit: [at(to).x, at(to).y],
				highest: Math.min(...samples.map(point => point.y)),
				underTools: samples.filter(point => Math.abs(point.x - (tools.x - tools.width / 2 - 48)) < 3).map(point => point.y),
				placed,
				length,
				flight: [last, gone]
			});
		');

		$this->assertEquals([-90, 1190], array_map(fn($x) => (int)round($x), $course['ends']), 'le tracé va de 90 px hors de l\'image à gauche à 90 px hors d\'elle à droite');
		$this->assertEquals(80, (int)round($course['entry'][0]), 'elle apparait à 80 px du bord gauche (DET-37)');
		$this->assertTrue($course['entry'][1] > 100, 'sous l\'en-tête (DET-34)');
		$this->assertEquals(1020, (int)round($course['exit'][0]), 'et disparait à 80 px du bord droit (DET-37)');
		$this->assertTrue($course['highest'] <= 230 - 30 + .5, 'elle monte au-dessus de l\'enseigne, à 30 px de son haut (DET-34, '.round($course['highest']).' px)');
		$this->assertTrue(count($course['underTools']) > 0 and min($course['underTools']) > 64, 'elle redescend sous les boutons des vues (DET-34)');
		$this->assertEquals([[60, 0], [60, 0], [60, 0]], array_map(fn($place) => [(int)round($place[0]), (int)round($place[1])], $course['placed']), 'le vol est tracé dans l\'image : chaque point se reporte dans le monde à 60 m et retombe à l\'écran sur le tracé (DET-35, DET-36)');
		$this->assertTrue($course['length'] > 35 and $course['length'] < 50, 'sa traversée dans l\'image tient dans les 50 s du tracé entier (DET-45, '.round($course['length'], 1).' s)');
		$this->assertEquals([TRUE, FALSE], $course['flight'], 'elle se voit jusqu\'à sa sortie de l\'image, et plus après');

	}

	public function testClockBeforeTheDepartureHoldsTheBalloonAtItsEntry(): void {

		// Un appelant qui force ses images sur sa propre horloge (`TownScene.frame(now)`) passe un `now` très en arrière de
		// celui où la page a fait partir le vol : la montgolfière l'attend à son entrée, et le vol de la page n'en est pas changé
		$clock = $this->run('
			const trace = balloon => {
				const camera = new THREE.PerspectiveCamera(30, 1100 / 670, 1, 3000);
				camera.position.set(-220, 325, 504);
				camera.lookAt(5, 0, 4);
				camera.updateProjectionMatrix();
				camera.updateMatrixWorld();
				balloon.trace(camera, { width: 1100, height: 670 }, { head: { x: 160, y: 50, width: 320, height: 100 }, tools: { x: 1030, y: 40, width: 100, height: 48 }, sign: 230, families: [], plates: [] });
			};
			const place = balloon => balloon.balloon.root.position.toArray();

			const { balloon } = create();
			const { balloon: twin } = create();
			[balloon, twin].forEach(trace);

			const [passage] = balloon.passages;
			[balloon, twin].forEach(each => {
				each.update(1000, passage - .1);
				each.update(200000, passage);
			});
			const flight = balloon.flight;

			// L horloge du script, de 0 à 752 ms, quand la page a pris le départ à 200 s
			const held = Array.from({ length: 48 }, (_, index) => {
				balloon.update(index * 16, passage);
				return balloon.balloon.root.position.distanceTo(balloon.getPlace(balloon.course.from, new THREE.Vector3()).setY(balloon.balloon.root.position.y));
			});
			const visible = balloon.root.visible;

			balloon.update(210000, passage);
			twin.update(210000, passage);

			emit({ from: balloon.course.from, held: Math.max(...held), visible, kept: balloon.flight === flight, resumed: [place(balloon), place(twin)] });
		');

		$this->assertTrue($clock['from'] > 0, 'le tracé de la vue de départ entre dans l\'image après son début : un `now` assez en arrière passerait avant lui');
		$this->assertTrue($clock['held'] < 1e-6, 'une horloge sous le départ tient la montgolfière au point d\'entrée de son tracé, au lieu de chercher un point avant son début');
		$this->assertTrue($clock['visible'], 'elle reste dans son vol');
		$this->assertTrue($clock['kept'], 'le vol n\'est ni coupé ni recalé');
		$this->assertEquals($clock['resumed'][1], $clock['resumed'][0], 'à l\'image suivante de la page, elle est où le même vol sans images forcées l\'aurait mise');

	}

	public function testCourseWithoutPlanPassesOverFamiliesAndPlates(): void {

		$course = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const head = { x: 160, y: 50, width: 320, height: 100 };
			const tools = { x: 1030, y: 40, width: 100, height: 48 };
			const sign = 230;

			// Une famille du quai au pied de la montée, une plus haute à droite, et une plaque Espèces sous l arrivée
			const families = [{ x: 420, y: 330, width: 90, height: 40 }, { x: 560, y: 260, width: 90, height: 40 }];
			const plates = [{ x: 200, y: 470, width: 120, height: 30 }];

			balloon.trace(camera, size, { head, tools, sign, families: [], plates: [] });
			const bare = balloon.course.curve.points.map(point => point.y);

			balloon.trace(camera, size, { head, tools, sign, families, plates: [] });
			const above = balloon.course.curve.points.map(point => [point.x, point.y]);

			balloon.trace(camera, size, { head, tools, sign, families, plates });
			const raised = balloon.course.curve.points.map(point => point.y);
			const samples = Array.from({ length: 401 }, (_, step) => balloon.course.curve.getPoint(step / 400, new THREE.Vector3()));

			emit({ bare, above, raised, overPlate: samples.filter(point => point.x > 140 && point.x < 260).map(point => point.y) });
		');

		[, $low, $high] = $course['above'];

		$this->assertTrue($high[1] <= 260 - 20 - 12 + .5, 'sans plan, le haut de la montée passe au-dessus de la plus haute famille du quai, à 12 px d\'elle (DET-33)');
		$this->assertTrue($high[0] < 560 - 45, 'et à gauche de la famille la plus à l\'ouest qu\'elle survole (DET-33)');
		$this->assertTrue($low[1] > 100 + 50, 'le bas de la montée reste sous l\'en-tête');
		$this->assertTrue($course['raised'][0] < $course['above'][0][1] and $course['raised'][1] < $course['above'][1][1], 'une plaque Espèces ou Produits sous l\'arrivée la fait remonter (DET-33)');
		$this->assertTrue(max($course['overPlate']) < 470 - 15, 'et elle passe au-dessus de la plaque');
		$this->assertTrue($course['bare'] !== array_column($course['above'], 1), 'les familles changent le tracé');

	}

	public function testCourseAvoidsTheLastDayCard(): void {

		// La carte du dernier jour tient le coin de l'en-tête, en haut à gauche, bien plus bas que lui, sur le canevas de 1100 ×
		// 670 des autres tracés
		$course = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const head = { x: 160, y: 50, width: 320, height: 100 };
			const card = { x: 208, y: 166, width: 384, height: 300 };
			const tools = { x: 1030, y: 40, width: 100, height: 48 };

			balloon.trace(camera, size, { head, tools, sign: 230 });
			const under = covered(balloon, camera, size, [card]).length;

			balloon.trace(camera, size, { head, card, tools, sign: 230 });
			const { curve, from, to } = balloon.course;

			emit({
				under,
				hidden: covered(balloon, camera, size, [card]).length,
				low: [curve.points[1].x, curve.points[1].y],
				ends: [curve.getPointAt(from, new THREE.Vector3()).x, curve.getPointAt(to, new THREE.Vector3()).x]
			});
		');

		$this->assertTrue($course['under'] > 40, 'le tracé de l\'en-tête seul passe sous la carte ('.$course['under'].' pas sur 401) : le cas éprouve ce qu\'il doit');
		$this->assertEquals(0, $course['hidden'], 'avec la carte, aucun pas du vol ne la touche');
		$this->assertTrue($course['low'][0] > 400 and $course['low'][1] > 316 + 50, 'la montée part de la droite de la carte, sous elle');
		$this->assertEquals([80, 1020], array_map(fn($x) => (int)round($x), $course['ends']), 'elle apparait et disparait toujours à 80 px des bords (DET-37)');

	}

	public function testCourseWithoutCardOrCoversIsUnchanged(): void {

		// Sans carte ni boite à passer dessous, le tracé de tous les jours : la montée part à 60 px de l'en-tête, ou aux trois
		// dixièmes de la largeur
		$course = $this->run('
			const { balloon, camera } = create();
			const head = { x: 160, y: 50, width: 320, height: 100 };
			const tools = { x: 1030, y: 40, width: 100, height: 48 };
			const families = [{ x: 420, y: 330, width: 90, height: 40 }];
			const plates = [{ x: 200, y: 470, width: 120, height: 30 }];

			const points = (size, boxes) => {
				balloon.trace(camera, size, boxes);
				return balloon.course.curve.points.map(point => point.toArray());
			};

			emit({
				same: [{ head, tools, sign: 230 }, { head, tools, sign: null, families, plates }, { head: null, tools, sign: null }].map(boxes => [{ width: 1100, height: 670 }, { width: 897, height: 593 }].map(size => JSON.stringify(points(size, boxes)) === JSON.stringify(points(size, { ...boxes, card: null, covers: [] })))).flat(),
				lows: [{ width: 1100, height: 670 }, { width: 1600, height: 900 }].map(size => points(size, { head, tools, sign: 230 })[1][0])
			});
		');

		$this->assertEquals(array_fill(0, 6, TRUE), $course['same'], 'une carte et des boites absentes rendent le tracé sans elles');
		$this->assertEquals([330, 380], array_map(fn($x) => (int)round($x), $course['lows']), 'sans carte, la montée part aux trois dixièmes de la largeur, au plus à 60 px de l\'en-tête');

	}

	public function testCoursePassesUnderACover(): void {

		// L'étiquette des écritures du 31 décembre, en haut au milieu du canevas, là où le vol passe au-dessus de l'enseigne
		$course = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const boxes = { head: { x: 160, y: 50, width: 320, height: 100 }, tools: { x: 1030, y: 40, width: 100, height: 48 }, sign: 230 };
			const cover = { x: 620, y: 120, width: 270, height: 190 };

			balloon.trace(camera, size, boxes);
			const under = covered(balloon, camera, size, [cover]).length;
			const before = balloon.course.curve.points.map(point => point.toArray());

			balloon.trace(camera, size, { ...boxes, covers: [cover] });
			const { curve, from, to } = balloon.course;
			const margin = TownBalloon.AIR / 2;

			emit({
				under,
				hidden: covered(balloon, camera, size, [{ ...cover, width: cover.width + 2 * margin, height: cover.height + 2 * margin }]).length,
				entry: before[0][1] === curve.points[0].y,
				lowered: curve.points.map((point, index) => point.y - before[index][1]),
				ends: [curve.getPointAt(from, new THREE.Vector3()).x, curve.getPointAt(to, new THREE.Vector3()).x]
			});
		');

		$this->assertTrue($course['under'] > 40, 'sans elle, le vol passe sous l\'étiquette ('.$course['under'].' pas sur 401)');
		$this->assertTrue($course['lowered'][2] > 40 and $course['lowered'][1] < $course['lowered'][2] / 3, 'le haut de la montée descend sous elle, et le bas de la montée, loin d\'elle, bien moins ('.round($course['lowered'][1]).' px contre '.round($course['lowered'][2]).')');
		$this->assertEquals(0, $course['hidden'], 'avec elle, il passe dessous sans la toucher, en gardant de l\'air autour d\'elle');
		$this->assertTrue($course['entry'], 'l\'entrée, loin d\'elle, ne bouge pas');
		$this->assertEquals([80, 1020], array_map(fn($x) => (int)round($x), $course['ends']), 'elle apparait et disparait toujours à 80 px des bords');

	}

	public function testCoursePassesOverALowCover(): void {

		// L'étiquette posée bas à droite, sur la descente vers les boutons des vues : le vol a la place de passer au-dessus
		$course = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const boxes = { head: { x: 160, y: 50, width: 320, height: 100 }, tools: { x: 1030, y: 40, width: 100, height: 48 }, sign: 230 };
			const cover = { x: 900, y: 270, width: 270, height: 200 };

			balloon.trace(camera, size, boxes);
			const under = covered(balloon, camera, size, [cover]).length;
			const before = balloon.course.curve.points.map(point => point.toArray());

			balloon.trace(camera, size, { ...boxes, covers: [cover] });
			const { curve, from, to } = balloon.course;
			const margin = TownBalloon.AIR / 2;

			emit({
				under,
				hidden: covered(balloon, camera, size, [{ ...cover, width: cover.width + 2 * margin, height: cover.height + 2 * margin }]).length,
				moved: curve.points.map((point, index) => point.y - before[index][1]),
				ends: [curve.getPointAt(from, new THREE.Vector3()).x, curve.getPointAt(to, new THREE.Vector3()).x]
			});
		');

		$this->assertTrue($course['under'] > 20, 'sans elle, le vol passe sous l\'étiquette ('.$course['under'].' pas sur 401)');
		$this->assertEquals(0, $course['hidden'], 'avec elle, il ne la touche plus');
		$this->assertTrue(max($course['moved']) <= 0 and min($course['moved']) > -80, 'il passe au-dessus, de peu, au lieu de plonger dessous (points déplacés de '.implode(', ', array_map(fn($y) => round($y), $course['moved'])).' px)');
		$this->assertEquals([80, 1020], array_map(fn($x) => (int)round($x), $course['ends']), 'elle apparait et disparait toujours à 80 px des bords');

	}

	public function testCoverWithoutRoomAboveItsSegmentPassesUnder(): void {

		// L'étiquette assez bas pour qu'il y ait de l'air au-dessus d'elle, mais sur le segment qui part du bas de la montée,
		// sous l'en-tête : passer dessus remonterait ce point sous l'en-tête, il passe donc dessous
		$course = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const head = { x: 160, y: 50, width: 320, height: 100 };
			const boxes = { head, tools: { x: 1030, y: 40, width: 100, height: 48 }, sign: 230 };
			const cover = { x: 500, y: 200, width: 270, height: 190 };

			balloon.trace(camera, size, boxes);
			const before = balloon.course.curve.points.map(point => point.toArray());

			balloon.trace(camera, size, { ...boxes, covers: [cover] });
			const { curve } = balloon.course;
			const margin = TownBalloon.AIR / 2;

			emit({
				head: covered(balloon, camera, size, [head]).length,
				hidden: covered(balloon, camera, size, [{ ...cover, width: cover.width + 2 * margin, height: cover.height + 2 * margin }]).length,
				moved: curve.points.map((point, index) => point.y - before[index][1])
			});
		');

		$this->assertEquals(0, $course['head'], 'il ne monte pas sous l\'en-tête');
		$this->assertEquals(0, $course['hidden'], 'il ne touche pas l\'étiquette');
		$this->assertTrue(min($course['moved']) >= 0, 'il passe dessous, aucun point ne remonte (points déplacés de '.implode(', ', array_map(fn($y) => round($y), $course['moved'])).' px)');

	}

	public function testCoverWithoutRoomUnderTheViewButtonsPassesUnder(): void {

		// L'étiquette en haut à droite : il y a de l'air au-dessus d'elle à son aplomb, mais la descente qu'il faudrait remonter
		// pour l'y faire passer remonte avec elle la courbe sous les boutons des vues, plus à droite. Il passe donc dessous,
		// depuis le tracé d'avant elle : rien de ce qu'il a remonté en essayant le dessus ne reste
		$courses = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const head = { x: 160, y: 50, width: 320, height: 100 };
			const tools = { x: 1030, y: 40, width: 100, height: 48 };
			const boxes = { head, tools, sign: 230 };
			const margin = TownBalloon.AIR / 2;

			balloon.trace(camera, size, boxes);
			const before = balloon.course.curve.points.map(point => point.toArray());

			emit([{ x: 800, y: 200, width: 270, height: 190 }, { x: 800, y: 160, width: 200, height: 120 }].map(cover => {
				balloon.trace(camera, size, { ...boxes, covers: [cover] });
				return {
					tools: covered(balloon, camera, size, [tools]).length,
					head: covered(balloon, camera, size, [head]).length,
					hidden: covered(balloon, camera, size, [{ ...cover, width: cover.width + 2 * margin, height: cover.height + 2 * margin }]).length,
					moved: balloon.course.curve.points.map((point, index) => point.y - before[index][1])
				};
			}));
		');

		foreach($courses as $course) {
			$this->assertEquals(0, $course['tools'], 'il ne passe pas sous les boutons des vues');
			$this->assertEquals(0, $course['head'], 'il ne monte pas sous l\'en-tête');
			$this->assertEquals(0, $course['hidden'], 'il ne touche pas l\'étiquette');
			$this->assertTrue(min($course['moved']) >= 0, 'il passe dessous, aucun point ne remonte (points déplacés de '.implode(', ', array_map(fn($y) => round($y), $course['moved'])).' px)');
		}

	}

	public function testCoverItCannotPassWithoutLeavingTheSkyIsCrossed(): void {

		// La borne du bas du ciel posée juste sous ce que le dessous demanderait : l'étiquette du haut du canevas, qu'il passe
		// dessous d'emblée, puis celle de droite, qu'il ne passe dessous qu'après avoir essayé le dessus
		$courses = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const boxes = { head: { x: 160, y: 50, width: 320, height: 100 }, tools: { x: 1030, y: 40, width: 100, height: 48 }, sign: 230 };

			balloon.trace(camera, size, boxes);
			const before = balloon.course.curve.points.map(point => point.y);
			const moved = () => balloon.course.curve.points.map((point, index) => point.y - before[index]);

			emit([[{ x: 620, y: 120, width: 270, height: 190 }, 280], [{ x: 800, y: 200, width: 270, height: 190 }, 350]].map(([cover, bound]) => {
				balloon.trace(camera, size, { ...boxes, covers: [cover] });
				const free = moved();
				balloon.trace(camera, size, { ...boxes, covers: [cover], bound });
				return { free, bounded: moved() };
			}));
		');

		foreach($courses as $course) {
			$this->assertTrue(max($course['free']) > 40, 'sans borne, le vol passe sous l\'étiquette (points déplacés de '.implode(', ', array_map(fn($y) => round($y), $course['free'])).' px)');
			$this->assertEquals([0, 0, 0, 0, 0, 0, 0], array_map(fn($y) => (int)round($y), $course['bounded']), 'au-dessus de la borne, il la traverse sur le tracé qu\'il aurait sans elle');
		}

	}

	public function testCoverPassedUnderNeverLeavesTheSky(): void {

		// L'étiquette du bas à gauche, que le vol passe dessous : la borne de 500 laisse croire, au bord de la boite, que le
		// dessous tient, mais la nacelle grandit en descendant et le prorata creuse le tracé, au-delà de 500. Celle de 550 le
		// laisse passer. La carte du dernier jour abaisse l'entrée du vol, que le repli ne garde pas. La bande sous la borne
		// commence 12 pixels plus bas, l'écart entre le cercle de la nacelle, sur lequel le tracé se juge, et la boite de tout
		// son modèle, que la sonde projette
		$courses = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const boxes = { head: { x: 160, y: 50, width: 320, height: 100 }, tools: { x: 1030, y: 40, width: 100, height: 48 }, sign: 230 };
			const card = { x: 180, y: 120, width: 320, height: 140 };
			const cover = { x: 400, y: 280, width: 270, height: 190 };

			balloon.trace(camera, size, boxes);
			const before = balloon.course.curve.points.map(point => point.y);
			balloon.trace(camera, size, { ...boxes, card });
			const entry = balloon.course.curve.points[0].y - before[0];

			emit([500, 550].map(bound => {
				balloon.trace(camera, size, { ...boxes, card, covers: [cover], bound });
				const ground = bound + 12;
				return {
					bound,
					moved: balloon.course.curve.points.map((point, index) => point.y - before[index]),
					sunk: covered(balloon, camera, size, [{ x: size.width / 2, y: (ground + size.height) / 2, width: size.width, height: size.height - ground }]).length,
					entry
				};
			}));
		');

		$this->assertTrue($courses[0]['entry'] > 40, 'la carte seule abaisse l\'entrée du vol de '.round($courses[0]['entry']).' px');

		foreach($courses as $course) {
			$this->assertEquals(0, $course['sunk'], 'avec la borne à '.$course['bound'].', la nacelle ne descend jamais dessous');
		}

		$this->assertEquals([0, 0, 0, 0, 0, 0, 0], array_map(fn($y) => (int)round($y), $courses[0]['moved']), 'avec la borne à 500, il traverse l\'étiquette sur le tracé qu\'il aurait sans elle ni la carte');
		$this->assertTrue(max($courses[1]['moved']) > 40, 'avec la borne à 550, il passe dessous (points déplacés de '.implode(', ', array_map(fn($y) => round($y), $courses[1]['moved'])).' px)');

	}

	public function testRetraceAfterAChosenMonthErasedTheFlightDoesNotThrow(): void {

		// Un mois choisi efface le vol en cours, et la carte du dernier jour retrace avant l'image suivante, qui cache la nacelle
		$after = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const boxes = { head: { x: 160, y: 50, width: 320, height: 100 }, tools: { x: 1030, y: 40, width: 100, height: 48 }, sign: 230 };

			balloon.trace(camera, size, boxes);

			const [passage] = balloon.passages;
			balloon.update(1000, passage - .1);
			balloon.update(2000, passage);
			balloon.update(3000, passage);

			const flying = balloon.root.visible;

			balloon.rewind(passage - 10);
			balloon.trace(camera, size, { ...boxes, card: { x: 208, y: 166, width: 384, height: 300 } });
			balloon.update(3016, passage - 10);

			emit({ flying, glide: balloon.glide, visible: balloon.root.visible });
		');

		$this->assertTrue($after['flying'], 'le cas part d\'un vol en cours');
		$this->assertEquals(NULL, $after['glide'], 'le tracé neuf ne glisse rien, il n\'y a plus de vol');
		$this->assertFalse($after['visible'], 'la montgolfière disparait à l\'image suivante');

	}

	public function testNewCourseDuringAFlightGlides(): void {

		// La carte du dernier jour monte pendant le vol, quand la montgolfière passe sous elle : le tracé change sous elle
		$glide = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const boxes = { head: { x: 160, y: 50, width: 320, height: 100 }, tools: { x: 1030, y: 40, width: 100, height: 48 }, sign: 230 };
			const card = { x: 208, y: 166, width: 384, height: 300 };
			const frame = 1000 / 60;

			balloon.trace(camera, size, boxes);

			const [passage] = balloon.passages;
			balloon.update(1000, passage - .1);
			balloon.update(2000, passage);

			let now = 2000;
			const steps = [];
			const step = () => {
				const before = balloon.foot.clone();
				now += frame;
				balloon.update(now, passage);
				steps.push(balloon.foot.distanceTo(before));
			};

			Array.from({ length: 5 * 60 }, step);
			const cruise = Math.max(...steps);

			balloon.trace(camera, size, { ...boxes, card });

			const progress = at => balloon.course.from + (at - 2000) / 1000 / TownBalloon.FLIGHT;
			const jump = balloon.foot.distanceTo(balloon.getPlace(progress(now + frame), new THREE.Vector3()));

			steps.length = 0;
			Array.from({ length: 30 }, step);
			const half = balloon.foot.distanceTo(balloon.getPlace(progress(now), new THREE.Vector3()));
			Array.from({ length: 62 }, step);

			emit({
				cruise,
				jump,
				glide: Math.max(...steps),
				half: half / jump,
				ended: balloon.glide === null,
				joined: balloon.foot.distanceTo(balloon.getPlace(progress(now), new THREE.Vector3()))
			});
		');

		$this->assertTrue($glide['jump'] > 10 * $glide['cruise'], 'le cas éprouve un saut : le nouveau tracé est à '.round($glide['jump'], 1).' m d\'elle, quand une image en vol la déplace de '.round($glide['cruise'], 2).' m');
		$this->assertTrue($glide['glide'] < $glide['jump'] / 10, 'elle rejoint le nouveau tracé en glissant, sans sauter ('.round($glide['glide'], 2).' m au plus par image)');
		$this->assertTrue($glide['half'] < .35, 'le glissé part vite : au tiers de sa durée, il reste moins d\'un tiers du chemin ('.round($glide['half'], 2).')');
		$this->assertTrue($glide['ended'], 'le glissé finit en 1,5 s');
		$this->assertTrue($glide['joined'] < 1e-6, 'elle est alors sur le nouveau tracé');

	}

	public function testCourseRetracedAndRestoredBetweenTwoImagesFliesOn(): void {

		// Sans plan, `readOverlays()` trace sans les familles et `spread()` retrace avec elles avant l'image suivante : la
		// montgolfière doit voler comme une jumelle qui n'a vu que le second tracé
		$flown = $this->run('
			const size = { width: 1100, height: 670 };
			const boxes = { head: { x: 160, y: 50, width: 320, height: 100 }, tools: { x: 1030, y: 40, width: 100, height: 48 }, sign: 230 };
			const card = { x: 208, y: 166, width: 384, height: 300 };
			const frame = 1000 / 60;

			const fly = retrace => {
				const { balloon, camera } = create();
				balloon.trace(camera, size, boxes);
				const [passage] = balloon.passages;
				balloon.update(1000, passage - .1);
				balloon.update(2000, passage);
				let now = 2000;
				const steps = [];
				Array.from({ length: 300 }, (_, index) => {
					if(index === 150) {
						retrace(balloon, camera);
					}
					const before = balloon.foot.clone();
					now += frame;
					balloon.update(now, passage);
					steps.push(balloon.foot.distanceTo(before));
				});
				return { steps, glide: balloon.glide };
			};

			const twin = fly(() => {});
			const back = fly((balloon, camera) => {
				balloon.trace(camera, size, { ...boxes, card });
				balloon.trace(camera, size, boxes);
			});
			const moved = fly((balloon, camera) => balloon.trace(camera, size, { ...boxes, card }));

			emit({
				back: Math.max(...back.steps.map((step, index) => Math.abs(step - twin.steps[index]))),
				cruise: twin.steps[150],
				first: moved.steps[150]
			});
		');

		$this->assertTrue($flown['back'] < 1e-9, 'un tracé posé puis repris avant l\'image suivante ne fait ni glisser ni caler la montgolfière (écart '.$flown['back'].' m par image)');
		$this->assertTrue($flown['first'] > $flown['cruise'] / 2, 'à la première image d\'un glissé, elle avance encore ('.round($flown['first'], 3).' m, '.round($flown['cruise'], 3).' m en croisière)');

	}

	public function testFallbackStepsLieInsideTheBalloonWhateverItAvoids(): void {

		// Le vol où elle se replie, celui que la carte des écritures du 31 décembre ne doit jamais cacher en entier : la carte du
		// dernier jour, une boite à passer dessous et la borne du bas du ciel ne le changent pas, chaque pas est dans la boite
		// de son modèle à l'écran, celle que mesure la sonde de Chrome, et ceux de ses poufs se réduisent à son pied
		$steps = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const head = { x: 160, y: 50, width: 320, height: 100 };
			const tools = { x: 1030, y: 40, width: 100, height: 48 };
			const card = { x: 208, y: 166, width: 384, height: 300 };
			const cover = { x: 700, y: 200, width: 200, height: 120 };

			const plain = balloon.getFallbackSteps(camera, size, { head, tools, sign: 230 });
			const avoiding = balloon.getFallbackSteps(camera, size, { head, card, tools, sign: 230, covers: [cover], bound: 600 });

			// La boite du modèle à chaque pas, posé sur le vol de repli, comme `covered()` la projette
			balloon.trace(camera, size, { head, tools, sign: 230 });

			const root = balloon.balloon.root;
			const box = new THREE.Box3();
			const corner = new THREE.Vector3();
			const { from, to } = balloon.course;
			root.scale.setScalar(TownBalloon.SCALE);

			// Chaque coin se lit dès sa projection : `corner` les porte tous l un après l autre. Montée de `lift` mètres, la boite
			// du pas se lit déplacée de `shift`, `climb` au plus haut, `sink` au plus bas
			const outside = (lift, shift = null) => plain.filter((step, index) => {
				balloon.getPlace(from + (to - from) * index / TownBalloon.STEPS, root.position);
				root.position.y += lift;
				root.updateMatrixWorld(true);
				box.setFromObject(root);
				const [left, top, right, bottom] = [[box.min.x, box.max.x], [box.min.y, box.max.y], [box.min.z, box.max.z]]
					.reduce((corners, values) => corners.flatMap(point => values.map(value => [...point, value])), [[]])
					.map(([x, y, z]) => ({ ...corner.set(x, y, z).project(camera) }))
					.reduce(([left, top, right, bottom], { x, y }) => {
						const [screenX, screenY] = [(x + 1) / 2 * size.width, (1 - y) / 2 * size.height];
						return [Math.min(left, screenX), Math.min(top, screenY), Math.max(right, screenX), Math.max(bottom, screenY)];
					}, [Infinity, Infinity, -Infinity, -Infinity]);
				const [x, y] = (shift === null) ? [step.x, step.y] : [step.x + shift(step).x, step.y + shift(step).y];
				return x - step.width / 2 < left || x + step.width / 2 > right || y - step.height / 2 < top || y + step.height / 2 > bottom;
			}).length;

			emit({ steps: TownBalloon.STEPS, count: plain.length, same: JSON.stringify(plain) === JSON.stringify(avoiding), outside: outside(0), climbed: outside(TownBalloon.RISE + TownBalloon.BOB, step => step.climb), sunk: outside(-TownBalloon.BOB, step => step.sink), rising: plain.filter(step => step.climb.y < 0).length, sinking: plain.filter(step => step.sink.y > 0).length, feet: plain.filter(step => step.width === 0 && step.height === 0).length, poufs: plain.filter((step, index) => Math.min(index, TownBalloon.STEPS - index) * (to - from) / TownBalloon.STEPS <= TownBalloon.POUF / TownBalloon.FLIGHT).length, under: covered(balloon, camera, size, [card]).length });
		');

		$this->assertEquals($steps['steps'] + 1, $steps['count'], 'un pas de plus que STEPS, des deux bouts du vol');
		$this->assertTrue($steps['same'], 'la carte du dernier jour, une boite et la borne ne changent pas le vol de repli (mutant : getFallbackSteps lit la carte)');
		$this->assertEquals(0, $steps['outside'], 'chaque pas est dans la boite du modèle à l\'écran (mutant : boite centrée sur le pied)');
		$this->assertEquals(0, $steps['climbed'], 'et, montée de RISE au clic et au plus haut de son balancement, dans celle du modèle monté (mutant : montée comptée sur la hauteur du modèle)');
		$this->assertEquals(0, $steps['sunk'], 'et, au plus bas de son balancement, dans celle du modèle descendu (mutant : balancement compté vers le haut)');
		$this->assertEquals($steps['count'], $steps['sinking'], 'chaque pas porte le bas de son balancement (mutant : sans le balancement)');
		$this->assertEquals($steps['count'], $steps['rising'], 'chaque pas porte sa montée, ceux des poufs compris (mutant : sans la montée du clic)');
		$this->assertTrue($steps['feet'] > 0, 'il y a des pas réduits au pied');
		$this->assertEquals($steps['poufs'], $steps['feet'], 'ce sont ceux des deux poufs, où elle nait et disparait (mutant : sans les poufs)');
		$this->assertTrue($steps['under'] > 0, 'le vol de repli passe sous la carte ('.$steps['under'].' pas sur 401) : le cas éprouve ce qu\'il doit');

	}

	public function testPlacedClosingLabelRetracesOnlyWhenItMoves(): void {

		// `spread()` sur une scène réduite à l'étiquette des écritures du 31 décembre, comme `TownScene` la tient
		$read = $this->run('
			const scene = {
				tags: [], obstacleSources: [], overlays: [], pileTags: [], tagPoint: {}, familyScale: 1, bubbles: { tags: [] }, outline: null, starLabel: null,
				labels: { getSize: () => ({ width: 1100, height: 670 }), domElement: { style: { setProperty() {} } } },
				camera: { updateMatrixWorld() {} },
				decor: { getLetterBoxes: () => [], getSignCorners: () => [] },
				spread: TownScene.prototype.spread,
				getOpeningBox: () => null,
				getObstacles: TownScene.prototype.getObstacles,
				addObstacles: TownScene.prototype.addObstacles,
				spreadPiles: TownScene.prototype.spreadPiles,
				getScreenTop: TownScene.prototype.getScreenTop,
				getScreenBox: TownScene.prototype.getScreenBox,
				held: "start", flightStale: false, flightCover: null, phone: false,
				closingTag: { active: true, placed: false, x: 900, y: 270, width: 270, height: 200 }
			};

			const spread = change => {
				Object.assign(scene.closingTag, change.tag ?? {});
				scene.held = change.held ?? "start";
				scene.obstaclesStale = false;
				scene.spread(1000 / 60);
				return [scene.obstaclesStale, scene.flightCover && scene.flightCover.x];
			};

			emit([
				spread({}),
				spread({ tag: { placed: true } }),
				...Array.from({ length: 30 }, (_, index) => spread({ tag: { x: 900 + index / 10 } })),
				spread({ tag: { x: 920 } }),
				spread({ tag: { x: 960 }, held: "place" }),
				spread({ tag: { active: false } }),
				spread({})
			]);
		');

		$this->assertEquals([FALSE, NULL], $read[0], 'une étiquette pas encore posée n\'entre pas dans le tracé');
		$this->assertEquals([TRUE, 900], $read[1], 'posée et active, elle y entre, par la relecture des boites');
		$this->assertEquals([FALSE], array_unique(array_map(fn($entry) => $entry[0], array_slice($read, 2, 30))), 'replacée de quelques pixels à chaque image, elle ne relance pas la relecture');
		$this->assertEquals([TRUE, 920], $read[32], 'déplacée de plus que l\'air que garde le vol, elle le retrace');
		$this->assertEquals([FALSE, 920], $read[33], 'hors de la vue de départ, sa place n\'est pas lue');
		$this->assertEquals([TRUE, NULL], $read[34], 'retirée, elle sort du tracé');
		$this->assertEquals([FALSE, NULL], $read[35], 'et n\'y revient pas d\'elle-même');

	}

	public function testUnchangedCourseOrSlightlyMovedLabelDoesNotRetrace(): void {

		$same = $this->run('
			const { balloon, camera } = create();
			const size = { width: 1100, height: 670 };
			const boxes = { head: { x: 160, y: 50, width: 320, height: 100 }, tools: { x: 1030, y: 40, width: 100, height: 48 }, sign: 230 };
			const cover = { x: 620, y: 120, width: 270, height: 190 };

			balloon.trace(camera, size, { ...boxes, covers: [cover] });

			const [passage] = balloon.passages;
			balloon.update(1000, passage - .1);
			balloon.update(2000, passage);
			balloon.update(12000, passage);

			// La même réunion de boites, retracée en vol, ne change rien
			const course = balloon.course;
			balloon.trace(camera, size, { ...boxes, covers: [{ ...cover }] });
			const kept = (balloon.course === course && balloon.glide === null);

			// L étiquette qui glisse vers sa place de 3 px par image, une seconde durant, autour de la place prise en compte
			const drift = Array.from({ length: 60 }, (_, index) => ({ ...cover, x: cover.x + 3 * Math.sin(index), y: cover.y - 3 * Math.cos(index), height: cover.height + (index % 3) }));

			emit({
				kept,
				moved: drift.filter(box => TownBalloon.hasMoved(cover, box)).length,
				far: [TownBalloon.hasMoved(cover, { ...cover, y: cover.y + 12 }), TownBalloon.hasMoved(cover, { ...cover, height: cover.height + 24 })],
				presence: [TownBalloon.hasMoved(null, cover), TownBalloon.hasMoved(cover, null), TownBalloon.hasMoved(null, null)]
			});
		');

		$this->assertTrue($same['kept'], 'les mêmes boites, retracées pendant le vol, gardent le tracé et ne lancent aucun glissé');
		$this->assertEquals(0, $same['moved'], 'une étiquette qui se replace de quelques pixels ne retrace pas le vol, à aucune image');
		$this->assertEquals([TRUE, TRUE], $same['far'], 'un bord qui bouge de 12 px, la marge qu\'elle garde, le retrace');
		$this->assertEquals([TRUE, TRUE, FALSE], $same['presence'], 'une étiquette qui arrive ou se retire le retrace');

	}

	public function testBalloonAppearsAndVanishesInAPouf(): void {

		$pouf = $this->run('
			const { balloon, materials } = create();
			const [passage] = balloon.passages;
			const root = balloon.balloon.root;
			const shown = () => balloon.puffs.filter(mesh => mesh.visible).length;

			balloon.update(1000, passage - 1);
			balloon.update(2000, passage);
			const born = [root.scale.x, shown()];
			balloon.update(2100, passage);
			const growing = [root.scale.x, shown()];
			balloon.update(2500, passage);
			const swelling = root.scale.x;
			balloon.update(3700, passage);
			const whole = [root.scale.x, shown()];

			// La sortie : 0,5 s avant la fin du vol
			const end = 2 + (1 - 0) * TownBalloon.FLIGHT;
			balloon.update((end - .5) * 1000, passage);
			const leaving = [root.scale.x, shown(), balloon.root.visible];

			emit({
				born, growing, swelling, whole, leaving,
				count: balloon.puffs.length,
				color: balloon.puffs.every(mesh => mesh.material === materials.get(TownBalloon.PUFF)),
				shadow: balloon.puffs.some(mesh => mesh.castShadow || mesh.receiveShadow),
				pouf: TownBalloon.POUF
			});
		');

		$this->assertEquals(7, $pouf['count'], 'sept bouffées (DET-48)');
		$this->assertTrue($pouf['color'], 'crème #fbf6ea, du cache du bourg');
		$this->assertFalse($pouf['shadow'], 'sans ombre');
		$this->assertEquals(1.4, $pouf['pouf'], 'le pouf dure 1,4 s');
		$this->assertTrue($pouf['born'][0] < .01, 'au départ, elle n\'a encore aucune taille');
		$this->assertTrue($pouf['growing'][0] > .5 and $pouf['growing'][0] < 3.2 and $pouf['growing'][1] === 7, '0,1 s après, elle grandit dans son nuage');
		$this->assertTrue($pouf['swelling'] > 3.3, '0,5 s après, elle dépasse sa taille avant de s\'y poser');
		$this->assertEquals([3.2, 0], [round($pouf['whole'][0], 4), $pouf['whole'][1]], 'le pouf fini, elle a sa taille et le nuage est rangé');
		$this->assertTrue($pouf['leaving'][0] < 3.2 and $pouf['leaving'][1] === 7 and $pouf['leaving'][2], '0,5 s avant la fin, elle rapetisse dans son nuage de sortie');

	}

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
				const utils = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.BufferGeometryUtils.js");
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");
				const { sceneCreateGeometry } = await import("file://" + directory + "/base/scene/static/js/geometry.js");
				const { sceneCreateFigure } = await import("file://" + directory + "/base/scene/static/js/figure.js");
				const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };
				const figure = sceneCreateFigure(THREE, addons, sceneCreateGeometry(THREE, addons), sceneBuildModel);

				// L\'horloge et le hasard de la machine lèvent : la foudre et le vol suivent l\'horloge de la page
				const Clockless = class extends Date {
					constructor(...values) {
						if(values.length === 0) {
							throw new Error("Date sans argument dans le ciel du bourg");
						}
						super(...values);
					}
					static now() {
						throw new Error("Date.now() dans le ciel du bourg");
					}
				};
				const performance = { now() { throw new Error("performance.now() dans le ciel du bourg"); } };
				const random = new Proxy(Math, { get: (target, key) => (key === "random") ? () => { throw new Error("Math.random() dans le ciel du bourg"); } : target[key] });

				const load = file => readFileSync(directory + "/" + file);
				const bin = load("accounting/town/static/model/models.bin");
				const town = { index: JSON.parse(load("accounting/town/static/model/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townSky.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, clearTimeout, matchMedia: () => ({ matches: false }), Date: Clockless, performance, Math: random });
				const { TownSeason, TownLightning, TownBalloon, TownScene } = vm.runInContext(source + "\n;({ TownSeason, TownLightning, TownBalloon, TownScene })", context);

				const months = (first, count) => {
					const [year, month] = first.split("-").map(Number);
					return Array.from({ length: count }, (_, index) => {
						const at = year * 12 + month - 1 + index;
						return Math.floor(at / 12) + "-" + String(at % 12 + 1).padStart(2, "0");
					});
				};

				// Le ciel tel que `TownScene.draw()` le monte, sur la paire du bourg et le cache de ses matières, vu par la caméra de
				// départ, les passagers de la montgolfière posés comme `TownScene.populate()` les pose, sauf `crew` faux. Les gens
				// sont des têtes posées au sol : une près du premier nuage, une sous le milieu du bourg
				const create = ({ moving = true, heads: places = [[60, 2, -10], [10, 2, 0]], year = months("2025-01", 12), monthLength = 10, crew = true } = {}) => {
					const materials = new Map();
					const material = color => {
						if(materials.has(color) === false) {
							materials.set(color, new THREE.MeshToonMaterial({ color: new THREE.Color(color.startsWith("#") ? color : "#" + color) }));
						}
						return materials.get(color);
					};
					const build = slug => sceneBuildModel(THREE, town, slug);

					const scene = new THREE.Scene();
					const renderer = { domElement: { style: { setProperty() {} } } };
					const season = new TownSeason(THREE, { months: months("2025-01", 12), monthLength: 10, scene, renderer, sun: new THREE.DirectionalLight(), hemisphere: new THREE.HemisphereLight(), grasses: [], paths: [], moving });
					season.drawClouds(THREE, build("nuage"), material, false);

					// Chacun debout à son pied, son corps de 1,6 m et sa tête à la hauteur donnée, une caisse de 1,8 m au bras du
					// premier, que la foudre laisse à sa place
					const bodyMaterial = new THREE.MeshToonMaterial({ color: "#ff0000" });
					const crateMaterial = new THREE.MeshToonMaterial({ color: "#00ff00" });

					const people = places.map(([x, y, z], index) => {
						const root = new THREE.Group();
						root.position.set(x, 0, z);
						const body = new THREE.Mesh(new THREE.BoxGeometry(.5, 1.6, .3).translate(0, .8, 0), bodyMaterial);
						body.castShadow = true;
						const head = new THREE.Group();
						head.position.y = y;
						const crate = new THREE.Mesh(new THREE.BoxGeometry(.4, .4, .4).translate(0, 1.6, 0), crateMaterial);
						root.add(body, head);
						if(index === 0) {
							body.add(crate);
						}
						scene.add(root);
						return { root, body, head, crate, kept: (index === 0) ? [crate] : [] };
					});
					people.bodyMaterial = bodyMaterial;
					people.crateMaterial = crateMaterial;
					scene.updateMatrixWorld(true);

					const heads = people.map(({ head }) => head);
					heads.near = heads[0];
					heads.far = heads[1];

					const getFigure = head => {
						const { root, kept } = people.find(person => person.head === head);
						return { root, kept };
					};

					// Ce que la foudre fait ressentir, tête par tête, dans l ordre
					const feelings = [];
					const feel = (head, emotion) => feelings.push([heads.indexOf(head), emotion]);

					const lightning = new TownLightning(THREE, { season, people: { getHeads: () => heads, getFigure, feel }, moving });
					lightning.resize(1100);
					scene.add(lightning.root);
					season.clouds.forEach((cloud, index) => cloud.root.userData.gesture = () => lightning.arm(index));

					const camera = new THREE.PerspectiveCamera(30, 1100 / 670, 1, 3000);
					camera.position.set(-220, 325, 504);
					camera.lookAt(5, 0, 4);
					camera.updateProjectionMatrix();
					camera.updateMatrixWorld();

					const ramp = new THREE.DataTexture(new Uint8Array([105, 165, 215, 255]), 4, 1, THREE.RedFormat);
					const balloon = new TownBalloon(THREE, { build, material, ramp, months: year, monthLength, time: 0, moving });

					if(crew) {
						balloon.mount(figure, town);
					}

					return { season, lightning, camera, heads, people, balloon, materials, feelings, ramp };
				};

				// Les parts du vol posé où la montgolfière, à sa taille et sans balancement, touche à l écran une boite de pixels
				// centrée de `boxes`, comme la sonde de Chrome : la boite de son modèle, projetée par l œil du tracé
				const covered = (balloon, camera, size, boxes, steps = 400) => {
					const root = balloon.balloon.root;
					const box = new THREE.Box3();
					const corner = new THREE.Vector3();
					const { from, to } = balloon.course;
					root.scale.setScalar(TownBalloon.SCALE);
					return Array.from({ length: steps + 1 }, (_, step) => from + (to - from) * step / steps).filter(progress => {
						balloon.getPlace(progress, root.position);
						root.updateMatrixWorld(true);
						box.setFromObject(root);
						const [left, top, right, bottom] = [[box.min.x, box.max.x], [box.min.y, box.max.y], [box.min.z, box.max.z]]
							.reduce((corners, values) => corners.flatMap(point => values.map(value => [...point, value])), [[]])
							.map(([x, y, z]) => corner.set(x, y, z).project(camera))
							.reduce(([left, top, right, bottom], { x, y }) => {
								const [screenX, screenY] = [(x + 1) / 2 * size.width, (1 - y) / 2 * size.height];
								return [Math.min(left, screenX), Math.min(top, screenY), Math.max(right, screenX), Math.max(bottom, screenY)];
							}, [Infinity, Infinity, -Infinity, -Infinity]);
						return boxes.some(({ x, y, width, height }) => left < x + width / 2 && right > x - width / 2 && top < y + height / 2 && bottom > y - height / 2);
					});
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le ciel du bourg');

	}

}
?>
