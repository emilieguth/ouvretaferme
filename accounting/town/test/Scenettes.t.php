<?php
namespace town;

/**
 * Les scénettes du bourg reprises de la maquette (`scenettes.js`, `monde.js`), éprouvées sous node sur les fichiers servis,
 * three et les deux paires cuites : la cascade du vendeur qui jongle, le pas de côté de celui qui grille quand le bonhomme de
 * neige prend la place du barbecue, le cahot d'une brouette poussée qu'on clique, et les six bottes de paille du champ
 * dessiné. town.js n'y est que lu, pour `TownScene`, `TownPurchases` et `TownSales`.
 *
 * Lancement : dev/test package=town file=Scenettes
 */
class ScenettesTest extends \Test {

	/**
	 * Les balles du vendeur suivent la cascade de la maquette (`scenettes.js:351`), rapportée à la hauteur du corps : chacune
	 * passe d'une main à l'autre par un arc au-dessus de la tête, 1,5 lancer par seconde, les trois à un tiers de lancer, et
	 * change de sens à chaque lancer. Balles et bras viennent en 0,3 s et s'en vont en 0,4 s, et à pleine cascade les bras
	 * prennent l'angle de la maquette.
	 */
	public function testJugglerThrowsTheMockupsCascade(): void {

		$cascade = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			// Un corps haut de 2, que la cascade ignore puisqu elle s écrit dans son repère comme la maquette, posé à l origine du plateau
			const body = () => ({ root: new THREE.Group(), torso: new THREE.Group(), bones: { brasG: new THREE.Group(), tete: new THREE.Group() }, arms: [new THREE.Group(), new THREE.Group()], tool: null, h: 2 });
			const people = new TownPeople(THREE, null, { seller: { slug: "vendeur", carries: null, moves: [] } }, [], true);
			// `mount()` tire de la durée d un geste d attente le calendrier des gestes de chacun
			people.mount({ assemble: body, gestures: { names: [], length: 1.5 } }, { index: { models: { vendeur: {} } } });

			const seller = people.figures.seller;
			seller.shown = "au poste";
			// Le corps monté prend la taille des gens (`SCALE`) : les balles se relisent dans son repère
			const balls = () => people.balls.map(ball => [ball.position.x, ball.position.y, ball.position.z].map(value => round(value / TownPeople.SCALE)));
			const read = now => {
				people.updateJuggle(now);
				return { balls: balls(), scales: people.balls.map(ball => round(ball.scale.x)), arms: seller.body.arms.map(arm => [round(arm.rotation.x), round(arm.rotation.z)]) };
			};

			// Le clic à 0,5 s, que l image d une seconde date
			people.updateJuggle(500);
			seller.body.root.userData.gesture();
			people.updateJuggle(1000);

			emit({ rising: read(1150), one: read(2000), two: read(3000), turned: [read(1500).balls[0], read(2166.667).balls[0]], radius: round(people.balls[0].geometry.parameters.radius / TownPeople.SCALE) });
		');

		$this->assertEquals([[0, 2.65, 0.5], [-0.28, 2.028, 0.5], [-0.28, 2.028, 0.5]], $cascade['one']['balls'] ?? NULL, 'une seconde après le clic, la première balle au sommet de son arc, les deux autres à un tiers de lancer de part et d\'autre');
		$this->assertEquals([[0.42, 1.25, 0.5], [0.14, 2.494, 0.5], [-0.14, 2.494, 0.5]], $cascade['two']['balls'] ?? NULL, 'deux secondes après, la première dans la main gauche, les deux autres en vol');
		$this->assertEquals([[0.21, 2.3, 0.5], [-0.21, 2.3, 0.5]], $cascade['turned'] ?? NULL, 'au même point de deux lancers qui se suivent, la balle va dans l\'autre sens');
		$this->assertEquals([1, 1, 1], $cascade['one']['scales'] ?? NULL, 'à pleine cascade, les balles ont leur taille');
		$this->assertEquals([0.5, 0.5, 0.5], $cascade['rising']['scales'] ?? NULL, 'au milieu de leurs 0,3 s de venue, elles ont la moitié de leur taille');
		$this->assertEquals(round(.32 / 1.55, 3), $cascade['radius'] ?? NULL, 'une balle a le rayon de celles de la maquette, 0,32 pour des gens grandis de 1,55, rapporté à leur repère');

		foreach([[0, 1], [1, -1]] as [$index, $side]) {
			$this->assertEquals([round(-1.25 + .3 * sin(2 * M_PI * 1.5 * 2 + $side), 3), round($side * .2, 3)], $cascade['one']['arms'][$index] ?? NULL, 'à pleine cascade, le bras '.$index.' prend l\'angle de la maquette');
		}

	}

	/**
	 * Le vendeur qu'on clique pendant qu'il prend ou tend une cagette à un acheteur ne jongle pas : la cascade ne part que
	 * de son poste, les mains libres, et un clic donné à ce moment n'en laisse aucune pour après.
	 */
	public function testJugglerWaitsWhileHeServes(): void {

		$serving = $this->run('
			const { people } = harvested();
			// Le jonglage ne s arme que dans une scène qui bouge (`juggle()`)
			const crowd = new TownPeople(THREE, null, people, [], true);
			crowd.mount(figure, common, townPair);
			const seller = crowd.figures[TownPeople.SELLER];
			const [take, tend] = ["take", "tend"].map(kind => people.seller.moves.find(([, name]) => name === kind)[0]);

			// Le clic donné à `time` de la scène, à 1 s de l horloge de la page, que l image de 1,5 s date : les balles se lisent
			// au milieu de la cascade qu il aurait lancée
			const read = time => {
				crowd.update(time);
				crowd.updateJuggle(1000);
				seller.body.root.userData.gesture();
				crowd.updateJuggle(1500);
				crowd.updateJuggle(1500 + TownPeople.JUGGLE * 500);
				const balls = crowd.balls.some(ball => ball.visible);
				crowd.updateJuggle(1500 + TownPeople.JUGGLE * 1000 + 100);
				return [seller.isFree, balls];
			};

			emit({ taking: read(take + TownPeople.STOW / 2), tending: read(tend + TownPeople.TEND / 2), free: read(TownScene.MONTH * .99) });
		');

		$this->assertEquals([FALSE, FALSE], $serving['taking'], 'penché sur la cagette qu\'il prend sous l\'étal, il ne jongle pas');
		$this->assertEquals([FALSE, FALSE], $serving['tending'], 'bras tendus vers l\'acheteur, il ne jongle pas');
		$this->assertEquals([TRUE, TRUE], $serving['free'], 'à son poste, les mains libres, il jongle au clic');

	}

	/**
	 * Avec un plan, quand le bonhomme de neige a pris la place du barbecue (`TownDecor.isSnowed()`), celui qui grille fait
	 * 2,6 m de côté le long de ses épaules et attend debout, comme dans la maquette (`scenettes.js:171`). Au dégel, il revient
	 * à la grille ; les autres convives ne bougent pas.
	 */
	public function testCookStepsAsideUnderTheSnow(): void {

		$cook = $this->run('
			const round = value => Math.round(value * 1000) / 1000;
			const { people } = harvested(true, true, undefined, Array(Object.keys(TownPeople.PARTY).length).fill(null));
			const crowd = mount(people);
			const read = date => {
				crowd.update(1, date);
				return Object.fromEntries(Object.keys(TownPeople.PARTY).map(role => {
					const { body, shown } = crowd.figures[role];
					return [role, { at: [round(body.root.position.x), round(body.root.position.z)], pose: shown.split(" ")[3], heading: round(body.root.rotation.y) }];
				}));
			};

			emit({ snowed: [TownDecor.isSnowed("2026-01-15"), TownDecor.isSnowed("2026-07-15"), TownDecor.isSnowed(null)], summer: read("2026-07-15"), winter: read("2026-01-15"), thaw: read("2026-07-15"), none: read(null) });
		');

		$this->assertEquals([TRUE, FALSE, FALSE], $cook['snowed'] ?? NULL, 'la neige tient à la mi-janvier, pas à la mi-juillet, ni sans jour');

		$summer = $cook['summer']['guestThird'] ?? ['at' => [0, 0], 'pose' => NULL];
		$winter = $cook['winter']['guestThird'] ?? ['at' => [0, 0], 'pose' => NULL];

		$this->assertEquals('grill', $summer['pose'], 'l\'été, il grille');
		$this->assertEquals('stand', $winter['pose'], 'sous la neige, il attend debout');
		$this->assertEquals(2.6, round(hypot($winter['at'][0] - $summer['at'][0], $winter['at'][1] - $summer['at'][1]), 2), 'à 2,6 m de la grille');
		// Le sens de la maquette, `PAS_DE_COTE = -2.6` porté par `cos(cap)` et `-sin(cap)`, sur le cap qu'il tient à la grille
		$heading = $summer['heading'] ?? 0;
		$this->assertEquals([round(-2.6 * cos($heading), 1), round(2.6 * sin($heading), 1)], [round($winter['at'][0] - $summer['at'][0], 1), round($winter['at'][1] - $summer['at'][1], 1)], 'du côté où la maquette le fait aller');
		$this->assertEquals($cook['summer'], $cook['thaw'] ?? NULL, 'au dégel, chacun revient à sa place et à sa pose');
		$this->assertEquals($cook['summer'], $cook['none'] ?? NULL, 'sans jour, personne ne bouge');

		foreach(['guestFirst', 'guestSecond', 'guestFourth', 'guestFifth', 'guestSixth', 'guestSeventh', 'guestEighth', 'guestNinth'] as $role) {
			$this->assertEquals($cook['summer'][$role] ?? NULL, $cook['winter'][$role] ?? NULL, '« '.$role.' » ne bouge pas sous la neige');
		}

	}

	/**
	 * Une brouette poussée qu'on clique cahote à l'image qui suit le clic, 0,9 s, comme dans la maquette (`scenettes.js:381`) :
	 * elle saute sur sa roue et roule d'un bord sur l'autre, de moins en moins, puis revient exactement où la pose de son
	 * pousseur l'a laissée. Le pousseur ne bouge pas. Un clic pendant le cahot ne le relance pas, et sous
	 * `prefers-reduced-motion` rien ne s'arme.
	 */
	public function testPushedBarrowJoltsAndComesBack(): void {

		$jolt = $this->run('
			const { people } = harvested(true);
			const crowd = mount(people);
			const state = object => [...object.position.toArray(), ...object.quaternion.toArray()];
			const same = (first, second) => first.every((value, index) => Math.abs(value - second[index]) < 1e-9);

			crowd.update(1);

			const pushers = TownPeople.PUSHERS.filter(role => crowd.figures[role] !== undefined && crowd.figures[role].barrow !== null);
			const role = pushers[0];
			const { barrow, body } = crowd.figures[role];
			const rest = state(barrow);
			const pusher = () => [...state(body.root), ...body.arms.flatMap(arm => arm.rotation.toArray().slice(0, 3))];
			const before = pusher();

			crowd.updateJolt(500);
			barrow.userData.gesture();
			const armed = same(state(barrow), rest);
			crowd.updateJolt(1000);
			const dated = crowd.jolted;
			crowd.updateJolt(1100);
			const lifted = barrow.position.y - rest[1];
			const rolled = !same(state(barrow).slice(3), rest.slice(3));
			// À 0,1 s, le roulis est l angle qui sépare la brouette de son repos, et le saut ce qui reste de sa hauteur une fois
			// ce roulis appliqué au repos
			const turn = barrow.quaternion.clone().multiply(new THREE.Quaternion(...rest.slice(3)).invert());
			const amplitude = [Math.round(2 * Math.acos(Math.min(1, Math.abs(turn.w))) * 1000) / 1000, Math.round((barrow.position.y - new THREE.Vector3(...rest.slice(0, 3)).applyQuaternion(turn).y) * 1000) / 1000];
			barrow.userData.gesture();
			crowd.updateJolt(1300);
			const again = crowd.jolted;
			crowd.updateJolt(1850);
			const late = Math.abs(barrow.position.y - rest[1]);
			const moved = !same(pusher(), before);
			crowd.updateJolt(1950);
			const back = same(state(barrow), rest);

			// Sous prefers-reduced-motion : le même rôle, monté sur des gens immobiles
			const still = new TownPeople(THREE, null, people, [], false);
			still.mount(figure, common, townPair);
			still.update(1);
			const stillBarrow = still.figures[role].barrow;
			const stillRest = state(stillBarrow);
			stillBarrow.userData.gesture();
			still.updateJolt(1000);
			still.updateJolt(1300);

			emit({
				pushers: pushers.length,
				targets: crowd.getBarrows().length,
				pusherTarget: crowd.getBarrows().includes(body.root),
				armed, dated, lifted, rolled, amplitude, again, late, moved, back,
				stillMoved: !same(state(stillBarrow), stillRest)
			});
		');

		$this->assertTrue(($jolt['pushers'] ?? 0) > 0, 'avec un plan, des pousseurs ont leur brouette');
		$this->assertEquals($jolt['pushers'], $jolt['targets'] ?? NULL, 'chaque brouette poussée répond au clic');
		$this->assertFalse($jolt['pusherTarget'] ?? TRUE, 'son pousseur n\'en est pas');
		$this->assertTrue($jolt['armed'] ?? FALSE, 'le clic ne bouge rien avant l\'image qui suit');
		$this->assertEquals(1, $jolt['dated'] ?? NULL, 'l\'image qui suit date le cahot');
		$this->assertTrue(($jolt['lifted'] ?? 0) > .2, 'la brouette saute sur sa roue');
		$this->assertTrue($jolt['rolled'] ?? FALSE, 'et roule d\'un bord sur l\'autre');
		// La maquette à 0,1 s : roulis 0,22 sin(0,1 × 21) et saut 0,45 |sin(0,1 × 13)|, chacun éteint de 1 − 0,1 / 0,9
		$fade = 1 - .1 / .9;
		$this->assertEquals([round(.22 * sin(.1 * 21) * $fade, 3), round(.45 * abs(sin(.1 * 13)) * $fade, 3)], $jolt['amplitude'] ?? NULL, 'le roulis et le saut ont l\'amplitude et la durée de la maquette');
		$this->assertEquals(1, $jolt['again'] ?? NULL, 'un clic pendant le cahot ne le relance pas');
		$this->assertTrue(($jolt['late'] ?? 1) < .05, 'le cahot s\'éteint à la fin de ses 0,9 s');
		$this->assertFalse($jolt['moved'] ?? TRUE, 'le pousseur et ses bras ne bougent pas');
		$this->assertTrue($jolt['back'] ?? FALSE, 'la brouette revient exactement où son pousseur l\'a posée');
		$this->assertFalse($jolt['stillMoved'] ?? TRUE, 'sous prefers-reduced-motion, rien ne s\'arme');

	}

	/**
	 * Les six bottes de paille se couchent en quinconce à l'ouest du champ dessiné, sur deux rangs, à la même place à chaque
	 * chargement et sans tirer au hasard de la machine. Sans champ dessiné, c'est-à-dire avec un plan, il n'y en a aucune.
	 * Qu'elles se tiennent hors des lieux, des rues et des trajets est éprouvé avec le reste du décor (`Decor`).
	 */
	public function testBalesLieBesideTheDrawnFieldOnly(): void {

		$bales = $this->run('
			const box = TownField.getDrawnBox(THREE, sceneBuildModel(THREE, townPair, "champ"));
			const bales = TownDecor.getBales(box);
			const { model } = TownDecor.BALES;
			const [[minX, , minZ], [maxX, , maxZ]] = town.models[model].box;
			const reach = Math.hypot(Math.max(-minX, maxX), Math.max(-minZ, maxZ));

			emit({
				count: bales.length,
				again: JSON.stringify(TownDecor.getBales(box)) === JSON.stringify(bales),
				west: bales.every(([x]) => x + reach < box[0]),
				along: bales.every(([, z]) => z > box[1] && z < box[3]),
				rows: [...new Set(bales.map(([, z]) => Math.round(z * 1000)))].length,
				apart: bales.every(([x, z], index) => bales.every(([otherX, otherZ], other) => other === index || Math.hypot(x - otherX, z - otherZ) > 2 * reach * .8)),
				planned: TownDecor.getBales(null).length
			});
		');

		$this->assertEquals(6, $bales['count'] ?? NULL, 'six bottes, comme la maquette');
		$this->assertTrue($bales['again'] ?? FALSE, 'à la même place à chaque chargement');
		$this->assertTrue($bales['west'] ?? FALSE, 'toutes à l\'ouest du champ dessiné, sans y entrer');
		$this->assertTrue($bales['along'] ?? FALSE, 'le long de son bord ouest');
		$this->assertEquals(2, $bales['rows'] ?? NULL, 'en quinconce, sur deux rangs');
		$this->assertTrue($bales['apart'] ?? FALSE, 'sans qu\'une botte entre dans sa voisine');
		$this->assertEquals(0, $bales['planned'] ?? NULL, 'avec un plan, aucune botte');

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
				const lib = directory + "/base/scene/static/lib/";
				const js = directory + "/base/scene/static/js/";
				const THREE = await import("file://" + lib + "three-0.170.0.module.min.js");
				const utils = await import("file://" + lib + "three-0.170.0.BufferGeometryUtils.js");
				const { sceneBuildModel } = await import("file://" + js + "model.js");
				const { sceneCreateGeometry } = await import("file://" + js + "geometry.js");
				const { sceneCreateFigure } = await import("file://" + js + "figure.js");

				const load = file => readFileSync(directory + "/" + file);
				const bin = load("base/scene/static/model/models.bin");
				const common = { index: JSON.parse(load("base/scene/static/model/models.json").toString("utf8")), buffer: bin.buffer.slice(bin.byteOffset, bin.byteOffset + bin.byteLength) };
				const town = JSON.parse(load("accounting/town/static/model/models.json").toString("utf8"));
				const townBin = load("accounting/town/static/model/models.bin");
				const townPair = { index: town, buffer: townBin.buffer.slice(townBin.byteOffset, townBin.byteOffset + townBin.byteLength) };

				const files = ["base/scene/static/js/crew.js", "production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townSeason.js", "accounting/town/static/js/townAnimals.js", "accounting/town/static/js/townPeople.js", "accounting/town/static/js/townField.js", "accounting/town/static/js/townDecor.js"];
				const source = files.map(file => load(file).toString("utf8")).join("\n");
				// Le hasard de la machine lève : les bottes de paille se posent sur une graine, à la même place à chaque chargement
				const random = new Proxy(Math, { get: (target, key) => (key === "random") ? () => { throw new Error("Math.random() dans les scénettes du bourg"); } : target[key] });
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {} }, console, clearTimeout, matchMedia: () => ({ matches: false }), Math: random });
				const { TownScene, TownPurchases, TownSales, TownVehicles, TownPeople, TownField, TownHarvest, TownDecor } = vm.runInContext(source + "\n;({ TownScene, TownPurchases, TownSales, TownVehicles, TownPeople, TownField, TownHarvest, TownDecor })", context);

				// Les ancres comme `TownScene.draw()` les lit dans la paire du bourg
				const anchors = slug => town.models[slug]?.anchors ?? null;

				// `months` sont les instants des dépôts, en mois de l exercice
				// `team` est l équipe attablée avec un plan
				const harvested = (hasPlan = true, isMoving = true, months = [.5, 1.5], team = []) => {
					const year = { monthLength: TownScene.MONTH, months: 8, coin: 100 };
					const nothing = Array(8).fill(0);
					const amounts = Array(8).fill(16000);
					const sold = new TownSales(Object.fromEntries(["plants", "products"].map(set => [set, { total: amounts, top: [{ name: "Tomate", fqn: "tomate", months: amounts }], others: { count: 0, months: nothing }, none: nothing }])), year);
					// Une semaine de récolte sur tout l exercice, sur une planche au sud de la route, au bout de son allée
					const weeks = [{ start: 0, end: 8 * TownScene.MONTH, bed: [-120, 20], alley: [[-120, TownField.MIDDLE], [-120, 20]] }];
					const harvest = new TownHarvest(months.map(month => month * TownScene.MONTH), sold, TownScene.MONTH, hasPlan ? weeks : null);
					const vehicles = TownVehicles.plan(new TownPurchases([], year), sold, 8, TownScene.MONTH, isMoving, [], hasPlan, harvest, hasPlan === false, Array.from({ length: 8 }, (_, month) => "2026-"+ String(month + 1).padStart(2, "0")));
					// Le garnissage de l étal se planifie avant les gens, comme dans `TownScene.draw()`
					if(vehicles.van !== undefined) {
						harvest.plan(vehicles.van, anchors);
					}
					return { vehicles, harvest, people: TownPeople.plan(vehicles, anchors, 8, TownScene.MONTH, isMoving, undefined, harvest, hasPlan === false, team, sold.getAmounts(8)) };
				};

				const addons = { mergeGeometries: utils.mergeGeometries, mergeVertices: utils.mergeVertices, toCreasedNormals: utils.toCreasedNormals };
				const figure = sceneCreateFigure(THREE, addons, sceneCreateGeometry(THREE, addons), sceneBuildModel);

				const mount = people => {
					const crowd = new TownPeople(THREE, null, people, []);
					crowd.mount(figure, common, townPair);
					return crowd;
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve les scénettes du bourg');

	}

}
