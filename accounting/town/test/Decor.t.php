<?php
namespace town;

/**
 * Le décor du bourg (`static/js/townDecor.js`, `TownDecor`) et le jonglage du vendeur (`TownPeople.juggle()`), éprouvés
 * sous node sur les fichiers servis et sur les deux paires cuites, avec three : le barbecue et le bonhomme de neige selon
 * le jour, chaque scénette armée par le clic et datée par l'image qui suit, finie là où elle a commencé, rien qui bouge
 * sous `prefers-reduced-motion`, le nom de la structure posé en texte, et chaque objet au sol hors des lieux, des rues,
 * des sentiers et des trajets.
 *
 * `Date` n'y est servi qu'avec un argument, et `Date.now()`, `performance.now()` et `Math.random()` lèvent : un geste suit
 * l'horloge que `TownScene.frame()` passe.
 *
 * Lancement : dev/test package=town file=Decor
 */
class DecorTest extends \Test {

	public function testDaySwapsBarbecueAndSnowman(): void {

		$days = $this->run('
			const { decor } = create();
			const read = () => {
				const shown = slug => decor.models[slug].root.visible;
				const clicked = slug => decor.getTargets().includes(decor.models[slug].root);
				return { barbecue: shown("barbecue"), snowman: shown("bonhomme-neige"), snowmanClicked: clicked("bonhomme-neige") };
			};

			const days = { first: read() };

			for(const date of ["2026-01-15", "2026-02-20", "2026-03-10", "2026-06-15", "2026-12-07", "2026-12-14", "2026-12-20"]) {
				decor.update(1000, date, 0);
				days[date] = { ...read(), snow: TownSeason.getSnow(date) };
			}

			emit(days);
		');

		$this->assertEquals(['barbecue' => TRUE, 'snowman' => FALSE, 'snowmanClicked' => FALSE], $days['first'], 'avant la première image, le barbecue est là, sans bonhomme');
		$this->assertEquals(['barbecue' => FALSE, 'snowman' => TRUE, 'snowmanClicked' => TRUE], array_diff_key($days['2026-01-15'], ['snow' => 1]), 'en janvier, le bonhomme de neige prend la place du barbecue');
		$this->assertEquals(['barbecue' => TRUE, 'snowman' => FALSE, 'snowmanClicked' => FALSE], array_diff_key($days['2026-06-15'], ['snow' => 1]), 'en juin, le barbecue, et le bonhomme caché ne se clique pas');
		$this->assertEquals(['barbecue' => FALSE, 'snowman' => TRUE, 'snowmanClicked' => TRUE], array_diff_key($days['2026-12-20'], ['snow' => 1]), 'sous la neige de décembre, le bonhomme remplace le barbecue');

		// Le seuil de la maquette : la neige qui tient à moitié, de part et d'autre à la fonte comme à la venue
		foreach(['2026-02-20' => TRUE, '2026-03-10' => FALSE, '2026-12-07' => FALSE, '2026-12-14' => TRUE] as $date => $snowed) {
			$this->assertTrue($snowed ? $days[$date]['snow'] > .5 : ($days[$date]['snow'] > 0 and $days[$date]['snow'] < .5), 'le '.$date.' a la neige que le cas attend ('.round($days[$date]['snow'], 2).')');
			$this->assertEquals([!$snowed, $snowed], [$days[$date]['barbecue'], $days[$date]['snowman']], $snowed ? 'le '.$date.', la neige tient à plus de moitié : le bonhomme remplace le barbecue' : 'le '.$date.', la neige tient à moins de moitié : le barbecue reste');
		}

	}

	public function testEachGestureStartsOnTheImageAfterTheClick(): void {

		$gestures = $this->run('
			const { decor } = create();
			const triggers = {
				hat: ["2026-01-15", () => decor.models["bonhomme-neige"].root.userData.gesture()],
				hop: ["2026-06-15", () => decor.models.cabas.root.userData.gesture()],
				tilt: ["2026-06-15", () => decor.barrow.root.userData.gesture()],
				peek: ["2026-06-15", () => decor.touch(TownPlaces.ASSOCIATES)],
				flag: ["2026-06-15", () => decor.touch(TownPlaces.STATE)],
				puff: ["2026-06-15", () => decor.arm("puff")]
			};

			const result = {};

			for(const [gesture, [date, trigger]] of Object.entries(triggers)) {
				decor.update(100000, date, 0);
				trigger();
				const armed = decor.started[gesture];
				decor.update(101000, date, 0);
				const started = decor.started[gesture];
				trigger();
				decor.update(101500, date, 0);
				result[gesture] = { armed: Number.isFinite(armed), started, again: decor.started[gesture] };
				decor.update(200000, date, 0);
			}

			decor.update(300000, "2026-06-15", 0);
			decor.touch(TownPlaces.INVESTMENTS);
			decor.update(301000, "2026-06-15", 0);

			emit({ gestures: result, others: [decor.started.peek, decor.started.flag].some(started => Number.isFinite(started) && started > 300) });
		');

		foreach($gestures['gestures'] as $gesture => $times) {
			$this->assertFalse($times['armed'], 'le geste « '.$gesture.' » ne commence pas au clic, qui n\'a pas l\'horloge de la page');
			$this->assertEquals(101, $times['started'], 'le geste « '.$gesture.' » commence à la première image qui suit le clic');
			$this->assertEquals(101, $times['again'], 'un clic pendant le geste « '.$gesture.' » ne le recommence pas');
		}

		$this->assertFalse($gestures['others'], 'seule la maison des associés montre une tête à sa fenêtre, et seul le palais met son drapeau en berne');

	}

	/**
	 * Au milieu de chaque scénette, ce qui bouge tient à sa place : la brouette penche sans que sa roue quitte le sol,
	 * les bouffées partent du pot, la tête passe la vitre dans le haut de la fenêtre. À la fin, tout est revenu.
	 */
	public function testEachGestureHoldsItsPlaceAndEndsWhereItStarted(): void {

		$scenes = $this->run('
			const { decor, tractor, flag } = create();
			const date = "2026-10-15";
			const round = value => Math.round(value * 1000) / 1000;
			// L ancre de la roue, dans le modèle de la brouette que le groupe de bascule porte
			const roll = () => decor.barrow.tilt.children[0].localToWorld(new THREE.Vector3(...common.index.models[TownDecor.BARROW.model].anchors[TownDecor.BARROW.anchor])).toArray().map(round);

			const read = () => {
				decor.root.updateMatrixWorld(true);
				return {
					hat: [decor.models["bonhomme-neige"].bones.chapeau.position.y, ...decor.models["bonhomme-neige"].bones.chapeau.rotation.toArray().slice(0, 3)].map(round),
					cabas: [decor.models.cabas.bones.legumes.position.y, ...decor.models.cabas.bones.legumes.rotation.toArray().slice(0, 3)].map(round),
					barrow: decor.barrow.tilt.rotation.toArray().slice(0, 3).map(round),
					flag: round(flag.position.y),
					tractor: tractor.scale.toArray().map(round),
					head: decor.head.root.visible,
					puffs: decor.puffs.count
				};
			};

			decor.update(1000, date, 0);
			const before = read();

			// La pose que la cuisson donne aux modèles, où chaque scénette doit finir : des os sans rotation, le chapeau sur son
			// pivot. Elle s écrit en dur pour ne rien devoir au décor qu on éprouve
			const rest = { ...before, hat: [round(decor.models["bonhomme-neige"].pivots.chapeau[1]), 0, 0, 0], cabas: [round(decor.models.cabas.pivots.legumes[1]), 0, 0, 0], barrow: [0, 0, 0], flag: round(town.index.models.etat.pivots.drapeau[1]), tractor: Array(3).fill(round(TownVehicles.SCALES.tracteur)) };
			const wheel = roll();

			for(const target of decor.getTargets()) {
				target.userData.gesture();
			}

			// Le bonhomme, caché en octobre, ne se clique pas : son geste est armé directement, comme les bouffées du tracteur
			decor.touch(TownPlaces.ASSOCIATES);
			decor.touch(TownPlaces.STATE);
			decor.arm("puff");
			decor.arm("hat");
			decor.update(2000, date, 0);
			decor.update(2600, date, 0);
			decor.root.updateMatrixWorld(true);

			const playing = read();
			const matrix = new THREE.Matrix4();
			const point = new THREE.Vector3();
			const ys = mesh => Array.from({ length: mesh.count }, (_, index) => {
				mesh.getMatrixAt(index, matrix);
				return point.setFromMatrixPosition(matrix).y;
			});

			const middle = {
				tilted: decor.barrow.tilt.rotation.x,
				wheel: roll(),
				// Les bouffées du pot suivent les quatre du barbecue
				exhaust: Math.min(...ys(decor.puffs).slice(TownDecor.BARBECUE.count)),
				puffs: decor.puffs.count - TownDecor.BARBECUE.count,
				head: decor.head.root.visible ? decor.head.bones.tete.getWorldPosition(new THREE.Vector3()).y : null,
				headShadow: (() => { let cast = false; decor.head.root.traverse(object => cast = cast || object.castShadow === true); return cast; })()
			};

			decor.update(30000, date, 0);
			const after = read();

			emit({ rest, before, playing, middle, after, wheel, window: TownDecor.WINDOW.height * TownScene.PLACES.associates.scale, smoke: TownDecor.BARBECUE.count });
		');

		$middle = $scenes['middle'];

		$this->assertTrue($middle['tilted'] > 0.1, 'la brouette penche');
		$this->assertEquals($scenes['wheel'], $middle['wheel'], 'la brouette penche sur sa roue, qui ne bouge pas');
		$this->assertTrue($middle['puffs'] > 0, 'le tracteur lâche ses bouffées');
		$this->assertTrue($middle['exhaust'] >= 2, 'les bouffées partent du pot, et montent');
		$this->assertTrue($middle['head'] !== NULL and abs($middle['head'] - $scenes['window']) < 1, 'la tête passe la vitre à sa hauteur ('.round($middle['head'] ?? 0, 2).' m pour '.round($scenes['window'], 2).')');
		$this->assertFalse($middle['headShadow'], 'la personne à la fenêtre ne porte aucune ombre, qui trahirait son corps sur le crépi');
		foreach(['hat' => 'le bonhomme soulève son chapeau', 'cabas' => 'les légumes du cabas sautent', 'barrow' => 'la brouette penche', 'flag' => 'le drapeau descend', 'tractor' => 'le tracteur tressaute'] as $key => $message) {
			$this->assertTrue($scenes['rest'][$key] !== $scenes['playing'][$key], $message);
		}

		$this->assertEquals($scenes['rest'], $scenes['before'], 'avant tout clic, chaque modèle garde sa pose de repos');
		$this->assertEquals($scenes['rest'], $scenes['after'], 'chaque scénette finie, tout est revenu à la pose de repos');
		$this->assertEquals(['head' => FALSE, 'puffs' => $scenes['smoke']], array_intersect_key($scenes['after'], ['head' => 1, 'puffs' => 1]), 'la tête se cache, seule la fumée du barbecue reste');

	}

	/**
	 * Les scénettes du cabas, du drapeau, du tracteur et de la fenêtre des associés suivent les formules de la maquette
	 * (`scenettes.js`), réécrites ici sans rien emprunter au décor, et le bonhomme a sa taille, d'un dixième plus grand que
	 * les gens.
	 */
	public function testScenesFollowTheMockup(): void {

		$scenes = $this->run('
			const { decor, tractor, flag } = create();
			const date = "2026-06-15";
			const smooth = k => { k = Math.max(0, Math.min(1, k)); return k * k * (3 - 2 * k); };
			const bump = (age, length, rise, fall) => (age < 0 || age > length) ? 0 : Math.min(smooth(age / rise), smooth((length - age) / fall));
			const gap = (got, wanted) => Math.max(...got.map((value, index) => Math.abs(value - wanted[index])));

			const legumes = decor.models.cabas.pivots.legumes[1];
			const top = town.index.models.etat.pivots.drapeau[1];
			const { x, z, turn, scale } = decor.head;

			decor.models.cabas.root.userData.gesture();
			decor.touch(TownPlaces.STATE);
			decor.touch(TownPlaces.ASSOCIATES);
			decor.arm("puff");
			decor.update(1000, date, 0);

			const gaps = { hop: [], flag: [], jolt: [], peek: [], puffs: [] };
			const matrix = new THREE.Matrix4();
			const position = new THREE.Vector3();
			const quaternion = new THREE.Quaternion();
			const size = new THREE.Vector3();

			for(const age of [.1, .25, .6, 1.05, 1.7, 2.9]) {

				decor.update(1000 + age * 1000, date, 0);

				const hop = (age < .9) ? 1 - age / .9 : 0;
				gaps.hop.push(gap([decor.models.cabas.bones.legumes.position.y, decor.models.cabas.bones.legumes.rotation.z], [legumes + .7 * Math.abs(Math.sin(age * 11)) * hop, .3 * Math.sin(age * 17) * hop]));
				gaps.flag.push(Math.abs(flag.position.y - (top - 1.6 * bump(age, 3.6, 1, 1.6))));

				const jolt = (age < 1.1) ? Math.abs(Math.sin(age * 14)) * (1 - age / 1.1) : 0;
				gaps.jolt.push(gap(tractor.scale.toArray(), [1 - .05 * jolt, 1 + .18 * jolt, 1 - .05 * jolt].map(value => value * TownVehicles.SCALES.tracteur)));

				const peek = bump(age, 3.4, .4, .5);
				const aside = .5 * scale * Math.sin(age * 2.4) * peek;
				const depth = TownDecor.INSIDE[0] + (TownDecor.INSIDE[1] - TownDecor.INSIDE[0]) * peek;
				gaps.peek.push(gap([decor.head.root.position.x, decor.head.root.position.z, decor.head.bones.tete.rotation.y], [x - depth * Math.sin(turn) + aside * Math.cos(turn), z - depth * Math.cos(turn) - aside * Math.sin(turn), .7 * Math.sin(age * 2.4) * peek]));

				// Les bouffées du clic suivent les quatre du barbecue : chacune part un quart de seconde après la précédente et vit 1,3 s
				const wanted = [0, 1, 2].map(i => age - i * .25).map((own, i) => [own, i]).filter(([own]) => own > 0 && own < 1.3).map(([own, i]) => [-40 + .5 * Math.sin(own * 3 + i), 2.75 + 3.4 * own, -26, .3 + .72 * own]);
				const got = Array.from({ length: decor.puffs.count - TownDecor.BARBECUE.count }, (_, index) => {
					decor.puffs.getMatrixAt(TownDecor.BARBECUE.count + index, matrix);
					matrix.decompose(position, quaternion, size);
					return [...position.toArray(), size.x];
				});
				gaps.puffs.push((got.length === wanted.length) ? Math.max(0, ...got.map((puff, index) => gap(puff, wanted[index]))) : Infinity);

			}

			emit({ gaps: Object.fromEntries(Object.entries(gaps).map(([name, values]) => [name, Math.max(...values)])), snowman: decor.models["bonhomme-neige"].root.scale.x / TownPeople.SCALE });
		');

		foreach(['hop' => 'les légumes sautent dans le cabas', 'flag' => 'le drapeau descend de 1,6 m en berne et remonte, en 3,6 s', 'jolt' => 'le tracteur tressaute 1,1 s', 'peek' => 'la tête glisse à la fenêtre en regardant de chaque côté', 'puffs' => 'les trois bouffées montent du pot en grossissant'] as $name => $message) {
			// Les matrices d'instances sont en flottants de 32 bits. Un nombre de bouffées faux rend un écart infini, que JSON
			// écrit null : il doit échouer, pas passer pour un écart nul
			$this->assertTrue(is_numeric($scenes['gaps'][$name]) and $scenes['gaps'][$name] < 1e-4, $message.', comme dans la maquette (écart '.$scenes['gaps'][$name].')');
		}

		$this->assertEquals(round(1.7 / 1.55, 6), round($scenes['snowman'], 6), 'le bonhomme est d\'un dixième plus grand que les gens, comme dans la maquette');

	}

	/**
	 * Les fumées sont celles de la maquette (`saisons.js`), réécrites ici sans rien emprunter au décor : quatre bouffées du
	 * barbecue, levées de son pied à la hauteur de son ancre, et quatre du pot du tracteur tant qu'il roule à plus de
	 * 0,25 m/s, vers son arrière. Les trois d'un clic s'y ajoutent.
	 */
	public function testSmokeIsTheMockups(): void {

		$smoke = $this->run('
			// Un tracteur qui roule à 0,3 m/s jusqu\'à l\'instant 5 de l\'exercice, à 0,2 m/s jusqu\'à 10, puis garé, le cap à 0,7 rad
			const { decor } = create({ rolling: time => [(time < 5) ? .3 : ((time < 10) ? .2 : 0), .7] });
			const date = "2026-06-15";
			const smooth = k => { k = Math.max(0, Math.min(1, k)); return k * k * (3 - 2 * k); };
			const mod = (x, m) => ((x % m) + m) % m;

			const barbecue = decor.models.barbecue.root;
			barbecue.updateMatrixWorld(true);
			const foot = barbecue.getWorldPosition(new THREE.Vector3());
			const height = barbecue.localToWorld(new THREE.Vector3(...decor.models.barbecue.anchors.fumee)).y;

			const expected = (T, rolling) => {
				const puffs = [];
				for(let i = 0; i < 4; i++) {
					const k = mod(T * .45 + i / 4, 1);
					puffs.push({ at: [foot.x + k * 1.1 + .15 * Math.sin(T * 1.7 + i * 2), height + k * 3.4, foot.z + .15 * Math.sin(T * 1.3 + i)], size: (.16 + .34 * k) * (1 - smooth((k - .7) / .3)), euler: [T * .6 + i, T * .4, 0] });
				}
				if(rolling) {
					for(let i = 0; i < 4; i++) {
						const k = mod(T * 2 + i / 4, 1);
						puffs.push({ at: [-40 - Math.cos(.7) * k * k * 1.2, 2.75 + k * 1.6, -26 + Math.sin(.7) * k * k * 1.2], size: .02 + .22 * 4 * k * (1 - k), euler: [0, 0, 0] });
					}
				}
				return puffs;
			};

			const matrix = new THREE.Matrix4();
			const position = new THREE.Vector3();
			const quaternion = new THREE.Quaternion();
			const scale = new THREE.Vector3();
			const color = new THREE.Color();
			const got = () => Array.from({ length: decor.puffs.count }, (_, index) => {
				decor.puffs.getMatrixAt(index, matrix);
				matrix.decompose(position, quaternion, scale);
				decor.puffs.getColorAt(index, color);
				return { at: position.toArray(), size: scale.x, quaternion: quaternion.toArray(), color: color.getHexString(), red: color.r };
			});
			const gap = (puffs, wanted) => (puffs.length !== wanted.length) ? Infinity : Math.max(...puffs.map((puff, index) => Math.max(
				...puff.at.map((value, axis) => Math.abs(value - wanted[index].at[axis])),
				Math.abs(puff.size - wanted[index].size),
				new THREE.Quaternion().fromArray(puff.quaternion).angleTo(new THREE.Quaternion().setFromEuler(new THREE.Euler(...wanted[index].euler)))
			)));

			const instants = {};
			for(const [now, time] of [[0, 1], [1300, 2], [7000, 4]]) {
				decor.update(now, date, time);
				const puffs = got();
				instants[now] = { count: puffs.length, gap: gap(puffs, expected(now / 1000, true)), colors: [...new Set(puffs.map(puff => puff.color))], reds: [...new Set(puffs.map(puff => puff.red))] };
			}

			decor.update(8000, date, 7);
			const slow = { count: decor.puffs.count, gap: gap(got(), expected(8, false)) };

			decor.update(9000, date, 12);
			const parked = decor.puffs.count;

			// Un clic pendant que le tracteur roule et que le barbecue fume : les onze bouffées en vol à la fois
			decor.arm("puff");
			decor.update(10000, date, 1);
			decor.update(10800, date, 1);
			const all = { count: decor.puffs.count, capacity: decor.puffs.instanceMatrix.count, dark: got().slice(8).map(puff => puff.color) };

			const { decor: alone } = create({ rolling: () => null });
			alone.update(1000, date, 1);

			emit({ instants, slow, parked, all, unmounted: alone.puffs.count, geometry: decor.puffs.geometry.parameters, type: decor.puffs.geometry.type });
		');

		foreach($smoke['instants'] as $now => $instant) {
			$this->assertEquals(8, $instant['count'], 'à '.$now.' ms, quatre bouffées au barbecue et quatre au pot du tracteur qui roule');
			$this->assertTrue($instant['gap'] < 1e-4, 'à '.$now.' ms, chaque bouffée est à sa place, à sa taille et à son angle, ceux de la maquette pour le barbecue (écart '.$instant['gap'].')');
			$this->assertEquals(['ffffff'], $instant['colors'], 'à '.$now.' ms, la fumée est blanche, comme dans la maquette');
			$this->assertEquals([1, 1.5], $instant['reds'], 'à '.$now.' ms, celle du pot passe au-delà du blanc, pour rester claire à l\'ombre');
		}

		$this->assertEquals(4, $smoke['slow']['count'], 'à 0,2 m/s, sous le seuil, le tracteur ne fume pas');
		$this->assertTrue($smoke['slow']['gap'] < 1e-4, 'le barbecue fume seul, à la place de la maquette');
		$this->assertEquals(4, $smoke['parked'], 'garé, le tracteur ne fume pas');
		$this->assertEquals(0 + 4, $smoke['unmounted'], 'tant que le tracteur n\'est pas monté, seul le barbecue fume');
		$this->assertEquals([11, 11], [$smoke['all']['count'], $smoke['all']['capacity']], 'un clic sur le tracteur qui roule, barbecue allumé : onze bouffées, autant que l\'instanciation en porte');
		$this->assertEquals(['5d6367', '5d6367', '5d6367'], $smoke['all']['dark'], 'les bouffées du clic sont du gris sombre de la maquette');
		$this->assertEquals(['IcosahedronGeometry', 1, 0], [$smoke['type'], $smoke['geometry']['radius'], $smoke['geometry']['detail']], 'une bouffée est un icosaèdre à facettes d\'un mètre, celui de la maquette');

	}

	public function testBarrowAnswersOnlyOnceThere(): void {

		$targets = $this->run('
			const { decor } = create({ barrow: false });

			decor.update(1000, "2026-06-15", 0);
			const before = decor.barrow;

			decor.mount(sceneBuildModel, common);
			decor.update(2000, "2026-06-15", 0);

			emit({ before, barrow: decor.getTargets().includes(decor.barrow.root) });
		');

		$this->assertTrue($targets['before'] === NULL, 'avant la paire commune, pas de brouette');
		$this->assertTrue($targets['barrow'], 'la brouette se clique une fois la paire commune montée');

	}

	public function testNothingMovesUnderReducedMotion(): void {

		$still = $this->run('
			const { decor } = create({ moving: false, rolling: () => [3, 0] });
			const read = () => {
				const values = [];
				decor.root.traverse(object => values.push(...object.position.toArray(), ...object.rotation.toArray().slice(0, 3), ...object.scale.toArray(), object.visible));
				return values;
			};

			decor.update(1000, "2026-10-15", 0);
			const before = read();

			for(const target of decor.getTargets()) {
				target.userData.gesture();
			}

			decor.touch(TownPlaces.ASSOCIATES);
			decor.arm("puff");
			decor.update(2000, "2026-10-15", 0);
			decor.update(2600, "2026-10-15", 0);

			const after = read();

			emit({ same: before.every((value, index) => value === after[index]), started: Object.values(decor.started).every(value => value === -Infinity), puffs: decor.puffs.count });
		');

		$this->assertTrue($still['same'], 'sous prefers-reduced-motion, rien du décor ne bouge, même cliqué');
		$this->assertTrue($still['started'], 'sous prefers-reduced-motion, un clic n\'arme aucun geste');
		$this->assertEquals(0, $still['puffs'], 'sous prefers-reduced-motion, ni le barbecue ni le tracteur qui roule ne fument');

	}

	/**
	 * Le nom de la structure est saisi par elle : il ne passe ni par un canevas ni par du balisage, il se plante en plaques
	 * sur l'enseigne. Seule l'adresse du site s'écrit sur un canevas, par `fillText()`.
	 */
	public function testNameIsNeverWrittenAsText(): void {

		$letters = $this->run('
			const { decor } = create({ name: "<img src=x onerror=alert(1)> & Fils" });
			emit({ written: canvases.map(canvas => canvas.written), html: canvases.some(canvas => "html" in canvas), address: TownDecor.ADDRESS, plates: decor.sign.root.children.length });
		');

		$this->assertEquals([[$letters['address']]], $letters['written'], 'seule l\'adresse du site s\'écrit sur un canevas, jamais le nom');
		$this->assertFalse($letters['html'], 'les lettres ne passent jamais par innerHTML');
		$this->assertEquals(2, $letters['plates'], 'le nom se plante en plaques et en piquets');

	}

	/**
	 * L'adresse se pose à l'est du ruban de la trésorerie, sur sa ligne. Le cadrage d'ouverture tient l'adresse seule, que
	 * les tas et les bulles évitent : l'enseigne n'y entre pas, comme dans la maquette.
	 */
	public function testLettersKeepTheirPlace(): void {

		$letters = $this->run('
			const { decor } = create({ name: "La Bergerie" });
			const xs = decor.address.corners.map(([x]) => x);
			const zs = decor.address.corners.map(([, , z]) => z);
			emit({
				framed: decor.getCorners(),
				boxes: decor.getLetterBoxes(),
				corners: decor.address.corners,
				address: { west: Math.min(...xs), middle: (Math.max(...zs) + Math.min(...zs)) / 2 },
				gap: TownDecor.LETTERS_GAP,
				letters: TownDecor.LETTERS,
				ribbon: treasuryRibbon,
				east: treasuryEast
			});
		');

		$this->assertEquals($letters['corners'], $letters['framed'], 'le cadrage d\'ouverture tient les quatre coins de l\'adresse, et rien de l\'enseigne');
		$this->assertEquals([$letters['corners']], $letters['boxes'], 'la seule boite de lettres tondues, que les tas et les bulles évitent, est celle de l\'adresse');
		$this->assertTrue(abs($letters['address']['west'] - $letters['east'] - $letters['gap']) < 1e-6, 'l\'adresse commence à '.$letters['gap'].' m à l\'est du ruban de la trésorerie');
		$this->assertTrue(abs($letters['address']['middle'] - $letters['ribbon']) < $letters['letters'] / 2, 'l\'adresse tient la ligne du ruban');

	}

	/**
	 * L'enseigne de la maquette (`modeles/enseigne.js`) : le nom en capitales sans accents, chaque lettre une plaque épaisse
	 * sur ses piquets, aucune à la même hauteur, des lettres de 6 m plantées en (5 ; −205), qui ne portent pas d'ombre. Un
	 * signe sans dessin se lit comme une espace, et un nom long rapetisse pour tenir dans la longueur de l'enseigne, jusqu'aux
	 * plus longs du parc, de 45 et de 86 signes.
	 */
	public function testSignStandsInCapitalsOnStakes(): void {

		$sign = $this->run('
			const vertices = (name, part) => {
				const color = TownDecor.SIGN_COLORS[part];
				const found = TownDecor.buildSign(THREE, name, TownDecor.SIGN).find(built => built.color === color);
				return found ? Array.from(found.geometry.attributes.position.array) : [];
			};
			const extent = (name, axis) => {
				const values = vertices(name, "plate").filter((value, index) => index % 3 === axis);
				return { min: Math.min(...values), max: Math.max(...values) };
			};
			const lowest = (name, east) => Math.min(...vertices(name, "plate").filter((value, index, all) => index % 3 === 1 && (all[index - 1] > 0) === east));
			const read = name => {
				const across = extent(name, 0);
				const up = extent(name, 1);
				return { length: across.max - across.min, height: up.max - up.min, signs: [...name].length };
			};
			const { decor } = create({ name: "Élan" });
			const meshes = decor.sign.root.children;
			const top = Math.max(...decor.sign.corners.map(([, y]) => y));
			emit({
				accents: vertices("Élan", "plate").join() === vertices("ELAN", "plate").join(),
				ligatures: vertices("Œufs & Bœuf", "plate").join() === vertices("OEUFS   BOEUF", "plate").join(),
				// L a deux barres et un piquet, A trois barres et deux piquets : 36 sommets par barre, 21 par piquet
				plate: vertices("LA", "plate").length / 3,
				stake: vertices("LA", "stake").length / 3,
				blank: vertices("L&A", "plate").length / 3,
				blankSpan: read("L&A").length - read("LA").length,
				lifts: [lowest("II", false), lowest("II", true)],
				single: read("I"),
				short: read("La Bergerie"),
				medium: read("Ferme du Grand Pré, maraichage et AMAP du val"),
				longest: read("Groupement agricole d exploitation en commun des Quatre Vents de la vallée de la Loire"),
				place: decor.sign.root.position.toArray(),
				at: TownDecor.SIGN.at,
				letters: TownDecor.SIGN.letters,
				length: TownDecor.SIGN.length,
				step: TownDecor.GLYPH.step,
				shadows: meshes.map(mesh => mesh.castShadow),
				corners: decor.sign.corners.length,
				feet: Math.min(...decor.sign.corners.map(([, y]) => y)) / top,
				empty: create({ name: "&&&" }).decor.sign.corners,
				signCorners: [decor.getSignCorners(), create({ name: "&&&" }).decor.getSignCorners()],
				signed: decor.sign.corners
			});
		');

		$this->assertTrue($sign['accents'], 'les accents tombent, les minuscules se lèvent en capitales');
		$this->assertTrue($sign['ligatures'], 'Œ et Æ s\'écrivent OE et AE, & se lit comme un blanc');
		$this->assertEquals(5 * 36, $sign['plate'], 'une plaque épaisse par barre de chaque lettre');
		$this->assertEquals(3 * 21, $sign['stake'], 'chaque lettre sur ses piquets, à trois pans et un dessus');
		$this->assertEquals($sign['plate'], $sign['blank'], 'un signe sans dessin ne se plante pas');
		$this->assertTrue(abs($sign['blankSpan'] - $sign['step']) < .1, 'il se lit comme une espace');
		$this->assertTrue(abs($sign['lifts'][0] - $sign['lifts'][1]) > .1, 'deux lettres voisines ne sont pas à la même hauteur');
		$this->assertTrue(abs($sign['single']['height'] - $sign['letters']) < 1e-3, 'une lettre fait '.$sign['letters'].' m de haut');
		$this->assertTrue($sign['short']['height'] >= $sign['letters'], 'un nom court garde ses lettres de '.$sign['letters'].' m, qui ne rapetissent pas');
		$this->assertEquals([$sign['at'][0], 0, $sign['at'][1]], $sign['place'], 'l\'enseigne se plante à sa place, au nord du quai des charges');
		$this->assertEquals([FALSE, FALSE], $sign['shadows'], 'ni les plaques ni les piquets ne portent d\'ombre');
		$this->assertEquals(8, $sign['corners'], 'la boite de l\'enseigne tient huit coins');
		$this->assertTrue(abs($sign['feet'] - .35) < 1e-6, 'elle commence au-dessus des pieds des lettres');
		$this->assertEquals([], $sign['empty'], 'un nom sans aucun signe dessiné n\'a pas de boite');
		$this->assertEquals([[$sign['signed']], []], $sign['signCorners'], 'l\'enseigne rend ses coins à l\'écran, aucun sans signe');

		foreach(['medium' => 45, 'longest' => 86] as $name => $signs) {
			$this->assertEquals($signs, $sign[$name]['signs'], 'le nom de '.$signs.' signes est bien de cette longueur');
			$this->assertTrue($sign[$name]['length'] <= $sign['length'] + .5, 'un nom de '.$signs.' signes tient dans '.$sign['length'].' m, il en prend '.round($sign[$name]['length'], 1));
			$this->assertTrue($sign[$name]['height'] < $sign['letters'], 'ses lettres rapetissent, à '.round($sign[$name]['height'], 2).' m');
		}

	}

	/**
	 * Le vendeur jongle à l'image qui suit le clic, un clic pendant le jonglage ne le relance pas, et à la fin ses balles
	 * se cachent et sa pose est oubliée, pour que `TownPeople.update()` lui rende celle de son poste.
	 */
	public function testJugglerJugglesThenGetsHisPoseBack(): void {

		$juggle = $this->run('
			// `holding` : le vendeur porte une caisse quand on clique, ou en prend une pendant qu il jongle. `away` : il n est pas
			// libre à son poste (en route, penché, qui salue) quand on clique, ou le quitte pendant qu il jongle
			const read = (moving, holding = null, away = null) => {

				const body = () => ({ root: new THREE.Group(), torso: new THREE.Group(), bones: { brasG: new THREE.Group(), tete: new THREE.Group() }, arms: [new THREE.Group(), new THREE.Group()], tool: null });
				const people = new TownPeople(THREE, null, { seller: { slug: "vendeur", carries: null, moves: [], at: [0, 0] }, buyer: { slug: "client", carries: null, moves: [], at: [3, 0] } }, [], moving);
				// `mount()` tire de la durée d un geste d attente le calendrier des gestes de chacun
				people.mount({ assemble: body, gestures: { names: [], length: 1.5 } }, { index: { models: { vendeur: {}, client: {} } } });

				const seller = people.figures.seller;
				seller.shown = "au poste";
				seller.isHolding = (holding === "clic");
				seller.isFree = (away !== "clic");

				if(holding === "pendant") {
					people.updateJuggle(1000);
					seller.body.root.userData.gesture();
					people.updateJuggle(1500);
					seller.isHolding = true;
				}

				if(away === "pendant") {
					people.updateJuggle(1000);
					seller.body.root.userData.gesture();
					people.updateJuggle(1500);
					seller.isFree = false;
				}

				const arms = () => seller.body.arms.map(arm => arm.rotation.x);
				const balls = () => people.balls.map(ball => ball.visible);

				people.updateJuggle(1000);
				seller.body.root.userData.gesture();
				people.updateJuggle(2000);
				people.updateJuggle(2300);
				const middle = { arms: arms(), balls: balls(), shown: seller.shown, juggled: people.juggled };

				// La caisse posée, une image plus tard : le clic donné bras chargés ne doit rien avoir laissé d armé
				if(holding === "clic") {
					seller.isHolding = false;
					people.updateJuggle(2400);
					middle.released = balls();
				}

				seller.body.root.userData.gesture();
				people.updateJuggle(2600);
				const again = people.juggled;
				people.updateJuggle(2000 + TownPeople.JUGGLE * 1000 + 100);

				return { targets: people.getTargets().map(target => target === seller.body.root), place: seller.body.root.userData.place, middle, again, balls: balls(), shown: seller.shown };

			};

			emit({ moving: read(true), still: read(false), loaded: read(true, "clic"), picking: read(true, "pendant"), away: read(true, null, "clic"), leaving: read(true, null, "pendant") });
		');

		$moving = $juggle['moving'];

		$this->assertEquals([TRUE], $moving['targets'], 'seul le vendeur répond au clic');
		$this->assertEquals('customers', $moving['place'], 'cliqué, le vendeur ouvre la fiche des clients');
		$this->assertEquals(2, $moving['middle']['juggled'], 'le jonglage commence à l\'image qui suit le clic');
		$this->assertEquals([TRUE, TRUE, TRUE], $moving['middle']['balls'], 'les trois balles volent');
		$this->assertTrue(min($moving['middle']['arms']) < -0.9, 'les bras sont levés');
		$this->assertEquals(2, $moving['again'], 'un clic pendant le jonglage ne le relance pas');
		$this->assertEquals([FALSE, FALSE, FALSE], $moving['balls'], 'le jonglage fini, les balles se cachent');
		$this->assertEquals(NULL, $moving['shown'], 'et la pose du vendeur est oubliée, qu\'update() refait');
		$this->assertEquals([FALSE, FALSE, FALSE], $juggle['still']['middle']['balls'], 'sous prefers-reduced-motion, le vendeur ne jongle pas');
		$this->assertEquals('au poste', $juggle['still']['shown'], 'sous prefers-reduced-motion, sa pose reste celle de son poste');
		$this->assertEquals([FALSE, FALSE, FALSE], $juggle['loaded']['middle']['balls'], 'une caisse dans les bras, le vendeur ne jongle pas');
		$this->assertEquals('au poste', $juggle['loaded']['middle']['shown'], 'et garde sa pose');
		$this->assertEquals(NULL, $juggle['loaded']['middle']['juggled'], 'le clic ne lui laisse aucun jonglage qui partirait une fois la caisse posée');
		$this->assertEquals([FALSE, FALSE, FALSE], $juggle['loaded']['middle']['released'], 'la caisse posée, le clic donné bras chargés ne le fait pas jongler');
		$this->assertEquals([FALSE, FALSE, FALSE], $juggle['picking']['middle']['balls'], 'il s\'arrête de jongler quand il prend une caisse');
		$this->assertEquals([FALSE, FALSE, FALSE], $juggle['away']['middle']['balls'], 'hors de son poste ou au milieu d\'un geste, le vendeur ne jongle pas');
		$this->assertEquals('au poste', $juggle['away']['middle']['shown'], 'et garde sa pose');
		$this->assertEquals([FALSE, FALSE, FALSE], $juggle['leaving']['middle']['balls'], 'il s\'arrête de jongler quand il quitte son poste');

	}

	/**
	 * Chaque objet posé au sol, par la boite cuite de son modèle à sa place, à sa taille et à son cap, se tient hors des
	 * bâtiments et des dalles des lieux, de la place, des rues et de leurs aires, des sentiers des pièces, des trajets des
	 * véhicules et de la mare, des pas du vendeur qui garnit l'étal et de ceux des acheteurs qui viennent au comptoir, et
	 * sur le plateau. La table, le barbecue et le bonhomme de neige, la fête des salaires, se tiennent dans leur clairière,
	 * que le sol de leur lieu n'épuise pas, et hors de tout le reste.
	 */
	public function testDecorStandsClearOfPlacesRoadsAndPaths(): void {

		$clear = $this->run('
			const baked = town.index.models;

			// Les points d une boite cuite posée, tous les 25 cm
			const footprint = (box, [x, z, turn], scale) => {
				const [[minX, , minZ], [maxX, , maxZ]] = box;
				const points = [];
				for(let along = minX; along <= maxX + 1e-9; along += Math.min(.25, (maxX - minX) / 2)) {
					for(let across = minZ; across <= maxZ + 1e-9; across += Math.min(.25, (maxZ - minZ) / 2)) {
						points.push([x + (along * Math.cos(turn) + across * Math.sin(turn)) * scale, z + (across * Math.cos(turn) - along * Math.sin(turn)) * scale]);
					}
				}
				return points;
			};

			const bounds = points => [Math.min(...points.map(([x]) => x)), Math.max(...points.map(([x]) => x)), Math.min(...points.map(([, z]) => z)), Math.max(...points.map(([, z]) => z))];

			// L écart d un point à un rectangle [ouest, est, nord, sud], ou à un segment d une demi-largeur : négatif dedans
			const gap = ([x, z], [west, east, north, south]) => {
				const outX = Math.max(west - x, x - east);
				const outZ = Math.max(north - z, z - south);
				return (outX < 0 && outZ < 0) ? Math.max(outX, outZ) : Math.hypot(Math.max(outX, 0), Math.max(outZ, 0));
			};
			const away = ([x, z], [[fromX, fromZ], [toX, toZ]], half) => {
				const k = Math.min(1, Math.max(0, ((x - fromX) * (toX - fromX) + (z - fromZ) * (toZ - fromZ)) / ((toX - fromX) ** 2 + (toZ - fromZ) ** 2)));
				return Math.hypot(x - fromX - (toX - fromX) * k, z - fromZ - (toZ - fromZ) * k) - half;
			};
			const pairs = line => line.slice(1).map((to, index) => [line[index], to]);

			// Ce qui ne dépend pas du champ : la place, les rues, les trajets et la mare
			const rectangles = {};
			const segments = {};

			// Une aire compte par sa boite : la place, une superellipse, déborde ainsi un peu de ce qu elle couvre
			for(const { name, shape, points, half } of TownRoads.getEarth(Object.keys(TownRoads.PARTS))) {
				if(shape === "area") {
					rectangles[(name === "plaza") ? "place" : "rue " + name] = bounds(points);
				} else {
					pairs(points).forEach((segment, part) => segments["rue " + name + "." + part] = [segment, half]);
				}
			}

			for(const [name, { points, width }] of Object.entries(TownVehicles.ROUTES)) {
				pairs(points).forEach((segment, index) => segments["trajet " + name + " " + index] = [segment, width / 2]);
			}

			// Les pas du marché, du poste de chacun à sa place du comptoir, et du vendeur à la dépose par le bout de l étal, de la
			// demi-largeur d un corps de la taille des gens
			const anchors = slug => baked[slug]?.anchors ?? null;
			const market = TownPeople.getMarket(anchors);
			const [seller] = TownPeople.getPost(TownPeople.SELLER, anchors);
			pairs([seller, market.bend, market.stall]).forEach((segment, index) => segments["pas du vendeur " + index] = [segment, TownPeople.SCALE / 2]);
			TownPeople.CUSTOMERS.forEach(role => market.spots.forEach((spot, index) => segments["pas de " + role + " " + index] = [[TownPeople.getPost(role, anchors)[0], spot], TownPeople.SCALE / 2]));

			const { model: pond, at: [pondX, pondZ], turn: pondTurn, scale: pondScale } = TownAnimals.POND;
			rectangles.mare = bounds(footprint(common.index.models[pond].box, [pondX, pondZ, pondTurn], pondScale));

			// Le bord du plateau tel qu il se dessine : chaque coin arrondi par ses cordes, pas par sa courbe
			const [west, east, north, south] = TownScene.PLATEAU;
			const corner = TownScene.PLATEAU_CORNER;
			const bend = ([fromX, fromZ], [byX, byZ], [toX, toZ]) => Array.from({ length: TownScene.PLATEAU_CHORDS + 1 }, (_, step) => step / TownScene.PLATEAU_CHORDS).map(k => [(1 - k) ** 2 * fromX + 2 * k * (1 - k) * byX + k ** 2 * toX, (1 - k) ** 2 * fromZ + 2 * k * (1 - k) * byZ + k ** 2 * toZ]);
			const rim = [
				...bend([west, north + corner], [west, north], [west + corner, north]),
				...bend([east - corner, north], [east, north], [east, north + corner]),
				...bend([east, south - corner], [east, south], [east - corner, south]),
				...bend([west + corner, south], [west, south], [west, south - corner])
			];

			// Un point est sur le plateau quand une demi-droite qui en part croise son bord un nombre impair de fois
			const inside = ([x, z]) => rim.reduce((crossed, [fromX, fromZ], index) => {
				const [toX, toZ] = rim[(index + 1) % rim.length];
				return ((fromZ > z) !== (toZ > z) && x < fromX + (toX - fromX) * (z - fromZ) / (toZ - fromZ)) ? !crossed : crossed;
			}, false);

			// La boite du champ dessiné, [ouest, nord, est, sud] comme TownField la rend
			const [fieldWest, fieldNorth, fieldEast, fieldSouth] = TownField.getDrawnBox(THREE, sceneBuildModel(THREE, town, "champ"));

			// Le décor propre d un lieu, posé dans sa clairière : la fête des salaires, à l écart de leur pile, ce que tient
			// `Trees::testPicnicStandsOffThePileInItsClearing()`. Tout autre objet se tient hors de tous les lieux
			const ownDecor = { [TownPlaces.STAFF]: ["table-pique-nique", "barbecue", "bonhomme-neige"] };

			// Le bourg avec un plan, les salaires au parc, puis sans plan, les salaires à l entrée du champ dessiné
			const check = drawnField => {

				const placeRectangles = { ...rectangles };
				const placeSegments = { ...segments };

				for(const [name, place] of Object.entries(TownScene.getPlaces(drawnField))) {

					const [width, depth] = TownScene.getBlock(name).map(side => side * place.scale);
					const [x, z] = place.at;
					const radius = TownScene.STAFF.radius;

					if(name === TownPlaces.STAFF) {
						placeRectangles["lieu " + name] = [x - radius, x + radius, z - radius, z + radius];
					} else if(place.model === null) {
						placeRectangles["lieu " + name] = [x - width / 2, x + width / 2, z - depth / 2, z + depth / 2];
					} else {
						placeRectangles["lieu " + name] = bounds(footprint(baked[place.model].box, [x, z, place.turn], place.scale));
					}

					// Le sentier des pièces, de la porte du lieu au bord du cochon, comme TownPlaces le pose
					let entry;

					if(name === TownPlaces.STAFF) {
						entry = place.pile;
					} else if(place.model === null) {
						entry = TownPlaces.getBlockDoor(name, place);
					} else {
						const [anchorX, , anchorZ] = baked[place.model].anchors[place.door];
						entry = TownPeople.getPoint(place, [anchorX, anchorZ]);
					}

					for(const { name: piece, points, half } of TownPlaces.getEarth(name, entry, slug => baked[slug]?.anchors ?? null, Object.keys(TownRoads.PARTS))) {
						pairs(points).forEach((segment, part) => placeSegments["terre " + piece + "." + part] = [segment, half]);
					}

				}

				if(drawnField) {
					placeRectangles["champ dessiné"] = [fieldWest, fieldEast, fieldNorth, fieldSouth];
				}

				// Le graffiti est peint sur le mur du dépôt, au-dessus du sol
				const objects = {};

				for(const [slug, spot] of Object.entries(TownDecor.getSpots(drawnField)).filter(([, spot]) => spot.y === 0)) {
					objects[slug] = footprint(baked[slug].box, TownDecor.getSpot(spot, drawnField), spot.scale);
				}

				objects[TownDecor.BARROW.model] = footprint(common.index.models[TownDecor.BARROW.model].box, TownDecor.getSpot(TownDecor.BARROW_SPOT, drawnField), TownDecor.SCALE);

				// Les bottes de paille ne se couchent qu au bord du champ dessiné
				TownDecor.getBales(drawnField ? [fieldWest, fieldNorth, fieldEast, fieldSouth] : null).forEach((bale, index) => objects["botte " + index] = footprint(baked[TownDecor.BALES.model].box, bale, 1));

				const result = {};

				for(const [name, points] of Object.entries(objects)) {

					let margin = Infinity;
					let nearest = null;

					// Le décor d un lieu se tient dans sa clairière, et hors de tout autre lieu : son propre sol ne compte pas comme obstacle
					const own = Object.keys(ownDecor).find(place => ownDecor[place].includes(name)) ?? null;

					for(const point of points) {

						for(const [obstacle, rectangle] of Object.entries(placeRectangles)) {

							if(own !== null && obstacle === "lieu " + own) {
								continue;
							}

							const value = gap(point, rectangle);
							if(value < margin) {
								[margin, nearest] = [value, obstacle];
							}
						}

						for(const [obstacle, [segment, half]] of Object.entries(placeSegments)) {
							const value = away(point, segment, half);
							if(value < margin) {
								[margin, nearest] = [value, obstacle];
							}
						}

					}

					result[name] = { margin: Math.floor(margin * 100) / 100, nearest, inland: points.every(inside) };

				}

				return result;

			};

			emit({ park: check(false), drawn: check(true) });
		');

		$this->assertEquals(6, count($clear['park'] ?? []), 'avec un plan, cinq objets au sol et la brouette');
		$this->assertEquals(['table-pique-nique', 'barbecue', 'bonhomme-neige'], array_values(array_diff(array_keys($clear['park'] ?? []), array_keys($clear['drawn'] ?? []))), 'sans plan, le pique-nique des salaires reste au parc qui ne se montre pas');

		foreach($clear as $mode => $objects) {
			foreach($objects as $name => ['margin' => $margin, 'nearest' => $nearest, 'inland' => $inland]) {
				$this->assertTrue($margin > 0, '« '.$name.' » ('.$mode.') se tient hors des lieux autres que le sien, des rues, des sentiers, des trajets, des pas du marché et du champ dessiné (il entre de '.(-$margin).' m dans « '.$nearest.' »)');
				$this->assertTrue($inland, '« '.$name.' » ('.$mode.') se tient sur le plateau');
			}
		}

	}

	/**
	 * Le banc de la présidente est où la maquette le pose, à 15 × 1,4 m à l'est du palais de l'État et 1,4 m au nord, le
	 * dos au mur (`monde.js`) : (-30 ; 55,6) dans le repère du bourg, avec ou sans plan.
	 */
	public function testBenchStandsWhereTheMockupPutsIt(): void {

		$benches = $this->run('
			emit([true, false].map(drawnField => TownDecor.getSpot(TownDecor.SPOTS.banc, drawnField).slice(0, 2)));
		');

		foreach($benches as [$x, $z]) {
			$this->assertTrue(hypot($x + 30, $z - 55.6) <= 0.5, 'le banc est à 0,5 m au plus du point de la maquette, il est en ('.round($x, 1).' ; '.round($z, 1).')');
		}

	}

	/**
	 * Le banc porte son ombre et reçoit celle des autres.
	 */
	public function testBenchCastsAndReceivesShadows(): void {

		$bench = $this->run('
			const { decor } = create();
			const meshes = [];
			decor.models.banc.root.traverse(object => object.isMesh && meshes.push(object));
			emit({ cast: meshes.every(mesh => mesh.castShadow), receive: meshes.every(mesh => mesh.receiveShadow) });
		');

		$this->assertEquals(['cast' => TRUE, 'receive' => TRUE], $bench, 'le banc porte et reçoit');

	}

	/**
	 * Sans plan, le décor ne pose pas le pique-nique des salaires, et les jours qui passent ne le cherchent pas.
	 */
	public function testPicnicStaysInThePark(): void {

		$drawn = $this->run('
			const { decor } = create({ drawnField: true });
			const posed = Object.keys(decor.models);
			for(const date of ["2026-01-15", "2026-06-15", "2026-09-25", "2026-12-20"]) {
				decor.update(1000, date, 0);
			}
			emit({ posed, targets: decor.getTargets().length });
		');

		$this->assertTrue(count($drawn['posed'] ?? []) > 0, 'le décor sans plan pose ses objets');
		$this->assertEquals([], array_values(array_intersect(['barbecue', 'bonhomme-neige', 'table-pique-nique'], $drawn['posed'] ?? [])), 'sans plan, ni table, ni barbecue, ni bonhomme de neige');
		$this->assertTrue(($drawn['targets'] ?? 0) > 0, 'le reste du décor se clique toujours');

	}

	/**
	 * L'emprise de la table des salaires, que la scène protège (`TownScene.getProtectedBoxes()`) : celle de la table posée
	 * sur le plateau, à sa place et tournée. Sans pique-nique, quand le champ est dessiné, aucune.
	 */
	public function testTableCornersAreThoseOfThePlacedTable(): void {

		$table = $this->run('
			const { decor } = create();
			decor.root.updateMatrixWorld(true);
			const { min, max } = new THREE.Box3().setFromObject(decor.models["table-pique-nique"].root);
			const corners = decor.getTableCorners();
			emit({
				count: corners.length,
				same: JSON.stringify(corners) === JSON.stringify([TownScene.getBox(min.x, max.x, min.z, max.z, max.y)]),
				away: Math.hypot((min.x + max.x) / 2, (min.z + max.z) / 2) > 1,
				drawn: create({ drawnField: true }).decor.getTableCorners().length
			});
		');

		$this->assertEquals(1, $table['count'], 'une emprise, celle de la table');
		$this->assertTrue($table['away'], 'la table est posée loin de l\'origine du plateau');
		$this->assertTrue($table['same'], 'son emprise est celle de la table posée, au monde (mutant : la boite lue sans la pose)');
		$this->assertEquals(0, $table['drawn'], 'sans pique-nique, aucune emprise (mutant : la table toujours rendue)');

	}

	/**
	 * Joue un scénario sous node avec les fichiers du bourg chargés comme le navigateur les charge, three et les deux paires,
	 * et rend ce qu'il émet. Le scénario dispose de `create(options)`, qui monte le décor comme `TownScene.draw()` puis
	 * `dig()`, de `pair(dossier)`, `common` et `sceneBuildModel`, et des classes du bourg.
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
				const { sceneBuildModel } = await import("file://" + directory + "/base/scene/static/js/model.js");
				const utils = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.BufferGeometryUtils.js");
				const { sceneCreateGeometry } = await import("file://" + directory + "/base/scene/static/js/geometry.js");
				const { sceneCreateFigure } = await import("file://" + directory + "/base/scene/static/js/figure.js");

				// L\'horloge et le hasard de la machine lèvent : le décor suit l\'horloge de la page
				const Clockless = class extends Date {
					constructor(...values) {
						if(values.length === 0) {
							throw new Error("Date sans argument dans le décor du bourg");
						}
						super(...values);
					}
					static now() {
						throw new Error("Date.now() dans le décor du bourg");
					}
				};
				const performance = { now() { throw new Error("performance.now() dans le décor du bourg"); } };
				const random = new Proxy(Math, { get: (target, key) => (key === "random") ? () => { throw new Error("Math.random() dans le décor du bourg"); } : target[key] });

				const load = file => readFileSync(directory + "/" + file);
				const json = file => JSON.parse(load(file).toString("utf8"));
				const pair = folder => {
					const bin = load(folder + "/models.bin");
					return { index: json(folder + "/models.json"), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				};
				const common = pair("base/scene/static/model");
				const town = pair("accounting/town/static/model");

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townDecor.js", "accounting/town/static/js/townLedger.js", "base/scene/static/js/plan.js", "production/map/static/js/sceneDecor.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");

				// Les lettres tondues s\'écrivent sur un canevas, qui garde ce qu\'on y écrit dans `written`, et un innerHTML écrit dans
				// `html`. Une police de chasse fixe : un signe vaut six dixièmes de sa taille, l\'encre monte de sept dixièmes
				const canvases = [];
				const canvas = () => {
					const drawn = { width: 0, height: 0, written: [], set innerHTML(value) { this.html = value; } };
					const size = () => Number(/(\\d+)px/.exec(drawn.context.font)[1]);
					drawn.context = {
						font: "",
						measureText: text => ({ width: text.length * size() * .6, actualBoundingBoxAscent: size() * .7, actualBoundingBoxDescent: size() * .2 }),
						fillText: text => drawn.written.push(text)
					};
					drawn.getContext = () => drawn.context;
					canvases.push(drawn);
					return drawn;
				};
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, createElement: canvas }, console, clearTimeout, matchMedia: () => ({ matches: false }), Date: Clockless, performance, Math: random });
				const { TownScene, TownPlaces, TownRoads, TownVehicles, TownPeople, TownAnimals, TownField, TownDecor, TownTreasuryCurve, TownSeason, TownStock, ScenePlanGeometry } = vm.runInContext(source + "\n;({ TownScene, TownPlaces, TownRoads, TownVehicles, TownPeople, TownAnimals, TownField, TownDecor, TownTreasuryCurve, TownSeason, TownStock, ScenePlanGeometry })", context);

				// Le ruban de la trésorerie, dont le décor ne lit que l\'est et la ligne, celle d\'un bourg sans plan
				const treasuryEast = 12;
				const treasuryRibbon = TownTreasuryCurve.getLine(null, [0, 0]).line;
				const treasury = { getCorners: () => [[-30, 0, 70], [treasuryEast, 0, 88]], ribbon: treasuryRibbon };

				// Le décor tel que `TownScene.draw()` le monte, sur la paire du bourg et le cache de ses matières, avec
				// un tracteur dont il ne lit qu\'une place, puis la brouette comme `TownScene.dig()` la pose, sur la
				// paire commune, et la personne de la fenêtre des associés comme `TownScene.populate()` la pose, par la fabrique
				// des gens. Par défaut, le bourg d\'une charge qui a un plan, où les salaires et leur pique-nique sont au parc
				// `rolling` rend la vitesse et le cap du tracteur à un instant de l\'exercice : par défaut, il est garé
				const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };
				const figure = sceneCreateFigure(THREE, addons, sceneCreateGeometry(THREE, addons), sceneBuildModel);

				const create = ({ moving = true, name = "La Bergerie", barrow = true, drawnField = false, rolling = () => [0, 0] } = {}) => {
					const materials = new Map();
					const material = color => {
						if(materials.has(color) === false) {
							materials.set(color, new THREE.MeshToonMaterial({ color: new THREE.Color(color.startsWith("#") ? color : "#" + color) }));
						}
						return materials.get(color);
					};
					const build = slug => sceneBuildModel(THREE, town, slug);
					const tractor = new THREE.Group();
					tractor.userData.scale = TownVehicles.SCALES.tracteur;
					tractor.scale.setScalar(tractor.userData.scale);
					const vehicles = { getExhaust: target => target.set(-40, 2.75, -26), getRolling: rolling, getTargets: () => [tractor] };
					// Le pivot du drapeau, comme `TownPlaces` le pose sur le palais : au pied du mât, au haut de l\'étoffe
					const flag = new THREE.Group();
					flag.position.set(...town.index.models.etat.pivots.drapeau);
					const anchors = slug => town.index.models[slug]?.anchors ?? null;
					const decor = new TownDecor(THREE, { build, anchors, material, ramp: null, name, vehicles, treasury, drawnField, moving, flag });
					if(barrow) {
						decor.mount(sceneBuildModel, common);
					}
					decor.lookOut(figure, common);
					return { decor, tractor, flag };
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le décor');

	}

}
?>
