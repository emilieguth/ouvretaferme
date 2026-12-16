<?php
namespace town;

/**
 * Le ruban du sud qui suit le lieu choisi (`static/js/townCurves.js`, `TownTreasuryCurve.follow()`), éprouvé sous node avec
 * three : bâti une fois par lieu, à la hauteur de la trésorerie, rouge ou vert selon son sens, avec sa marche de clôture, sa
 * montée depuis le socle, et ce qui l'accompagne, le titre, l'ouverture à zéro, la pastille et le fanion du plus bas.
 *
 * Lancement : dev/test package=town file=Follow
 */
class FollowTest extends \Test {

	/**
	 * Le ruban d'un lieu se bâtit à son premier choix et se retrouve ensuite ; le choisir montre le sien, son titre, son
	 * ouverture à zéro et son nom dans la pastille, revenir au cochon rend tout à la trésorerie.
	 */
	public function testFollowingSwapsTheRibbonAndWhatGoesWithIt(): void {

		$follow = $this->run('
			const { treasuryCurve } = curves();
			const read = () => ({
				ribbon: treasuryCurve.treasuryRibbon.visible,
				roots: Object.fromEntries([...treasuryCurve.follows].map(([place, { root }]) => [place, root.visible])),
				title: treasuryCurve.getTitlePlate() === treasuryCurve.titlePlate ? "trésorerie" : [...treasuryCurve.titles].find(([, plate]) => plate === treasuryCurve.getTitlePlate())?.[0],
				shownTitles: [treasuryCurve.titlePlate, ...treasuryCurve.titles.values()].filter(({ sprite }) => sprite.visible).length,
				openings: treasuryCurve.openingPlates.map(({ sprite }) => sprite.visible),
				pill: treasuryCurve.element.firstChild.textContent
			});

			treasuryCurve.follow("customers", place(() => 500));
			const customers = read();
			const root = treasuryCurve.follows.get("customers").root;

			treasuryCurve.follow("bank", place(() => 200));
			const bank = read();

			treasuryCurve.follow("customers", place(() => 9999));
			const again = treasuryCurve.follows.get("customers").root === root;

			treasuryCurve.follow(null);

			emit({ customers, bank, again, size: treasuryCurve.follows.size, pig: read() });
		');

		$this->assertEquals(['ribbon' => FALSE, 'roots' => ['customers' => TRUE], 'title' => 'customers', 'shownTitles' => 1, 'openings' => [FALSE, TRUE], 'pill' => 'Les ventes'], $follow['customers'], 'un lieu choisi : son ruban à la place de la trésorerie, son titre seul, l\'ouverture à zéro et son nom dans la pastille');
		$this->assertEquals(['customers' => FALSE, 'bank' => TRUE], $follow['bank']['roots'], 'un autre lieu cache le premier');
		$this->assertTrue($follow['again'], 'rechoisi, un lieu retrouve son ruban sans le rebâtir');
		$this->assertEquals(2, $follow['size'], 'un ruban par lieu choisi, pas un par choix');
		$this->assertEquals(['ribbon' => TRUE, 'roots' => ['customers' => FALSE, 'bank' => FALSE], 'title' => 'trésorerie', 'shownTitles' => 1, 'openings' => [TRUE, FALSE], 'pill' => 'Trésorerie'], $follow['pig'], 'le cochon rend le ruban, le titre, l\'ouverture et la pastille à la trésorerie');

	}

	/**
	 * Le plus haut point du ruban d'un lieu monte aussi haut que le plus haut solde de la trésorerie, quel que soit son
	 * montant, et sa couleur suit son sens : vert pour ce qu'il a rendu, rouge pour ce qu'il a pris.
	 */
	public function testRibbonScaleAndColor(): void {

		$ribbon = $this->run('
			const { treasuryCurve } = curves();
			const top = place => {
				treasuryCurve.follow(place.title, place);
				const { root } = treasuryCurve.follows.get(place.title);
				return Math.round(new THREE.Box3().setFromObject(root, true).max.y * 100) / 100;
			};
			const colors = name => [...new Set(treasuryCurve.follows.get(name).root.children.map(mesh => mesh.material.userData.color))];

			emit({
				ceiling: Math.round(treasuryCurve.getTop(treasuryCurve.highest) * 100) / 100,
				large: top({ ...place(time => 50000 * time / 1000), title: "large" }),
				small: top({ ...place(time => 3 + time / 1000), title: "small" }),
				taken: top({ ...place(() => -400), title: "taken" }),
				green: colors("large"), red: colors("taken"),
				colors: { green: TownTreasuryCurve.GREEN, red: TownTreasuryCurve.RED }
			});
		');

		$this->assertEquals($ribbon['ceiling'], $ribbon['large'], 'un lieu à 50 000 € monte au plus haut solde de la trésorerie');
		$this->assertEquals($ribbon['ceiling'], $ribbon['small'], 'un lieu à quelques euros aussi : chacun à sa propre échelle');
		$this->assertEquals($ribbon['ceiling'], $ribbon['taken'], 'ce qu\'un lieu a pris monte de sa valeur absolue, jamais sous le socle');
		$this->assertEquals([$ribbon['colors']['green']], $ribbon['green'], 'ce qu\'un lieu rend est vert');
		$this->assertEquals([$ribbon['colors']['red']], $ribbon['red'], 'ce qu\'il prend est rouge');

	}

	/**
	 * Ce que la clôture ajoute au montant du lieu monte en une marche au bout du ruban, sur la part jouée de la clôture ;
	 * sans écart à la clôture, pas de marche.
	 */
	public function testClosingStep(): void {

		$step = $this->run('
			const { treasuryCurve } = curves({ moving: false });
			const end = 12 * TownScene.MONTH;

			treasuryCurve.follow("closing", place((time, closing) => 100 + 300 * closing));
			const { step } = treasuryCurve.follows.get("closing");
			const at = closing => {
				treasuryCurve.update(end, "x", false, closing, 1);
				return [step.visible, Math.round(step.scale.y * 100) / 100];
			};

			treasuryCurve.follow("flat", place(() => 100));

			emit({ before: (treasuryCurve.follow("closing"), at(0)), half: at(.5), done: at(1), flat: treasuryCurve.follows.get("flat").step });
		');

		$this->assertEquals([FALSE, 0], $step['before'], 'avant la clôture, la marche ne se voit pas');
		$this->assertEquals([TRUE, 0.5], $step['half'], 'à mi-clôture, elle est à moitié montée');
		$this->assertEquals([TRUE, 1], $step['done'], 'puis entière');
		$this->assertEquals(NULL, $step['flat'], 'un lieu que la clôture ne change pas n\'a pas de marche');

	}

	/**
	 * Ce que suit le ruban d'un lieu (`TownScene.getFollowed()`) : le solde de l'emprunt pour la banque et celui du compte
	 * courant pour les associés, une dette, donc rouge quand elle monte ; le net des autres lieux, qui garde son signe.
	 */
	public function testDebtFollowsItsBalanceAndTurnsItsSense(): void {

		$followed = $this->run('
			const read = [];
			const scene = Object.assign(Object.create(TownScene.prototype), {
				texts: { places: { bank: "La banque", associates: "Les associés", customers: "Les ventes" } },
				getYearEnd: () => 100,
				flows: {
					balanceAt: (root, time, closing) => { read.push([root, time, closing]); return 800; },
					netAt: (place, time) => { read.push([place, time]); return 300; }
				}
			});

			const follow = place => {
				const { title, value, sense } = scene.getFollowed(place);
				return [title, value(150, .5), sense(5)];
			};

			emit({ bank: follow("bank"), associates: follow("associates"), customers: follow("customers"), read });
		');

		$this->assertEquals(['La banque', 800, -5], $followed['bank'] ?? NULL, 'la banque suit le solde de son emprunt, une dette qui monte en rouge');
		$this->assertEquals(['Les associés', 800, -5], $followed['associates'] ?? NULL, 'les associés suivent le solde de leur compte courant, une dette aussi');
		$this->assertEquals(['Les ventes', 300, 5], $followed['customers'] ?? NULL, 'les autres lieux suivent leur net, qui garde son signe');
		$this->assertEquals([['16', 100, .5], ['455', 100, .5], ['customers', 100]], $followed['read'] ?? NULL, 'chacun lu au plus tard au dernier jour de l\'année, la dette à la part de la clôture');

	}

	/**
	 * Le ruban choisi monte du socle en RISE secondes depuis l'image qui suit le choix, d'un coup sans mouvement ; le fanion
	 * du plus bas, qui est celui de la trésorerie, se tait tant qu'un lieu est suivi.
	 */
	public function testRiseAndFlag(): void {

		$rise = $this->run('
			const end = 12 * TownScene.MONTH;
			const at = (treasuryCurve, seconds) => {
				treasuryCurve.update(end, "x", false, 0, seconds);
				return Math.round(treasuryCurve.follows.get("customers").root.scale.y * 1000) / 1000;
			};

			const moving = curves().treasuryCurve;
			moving.follow("customers", place(() => 500));
			const steps = [at(moving, 10), at(moving, 10 + TownTreasuryCurve.RISE / 2), at(moving, 10 + TownTreasuryCurve.RISE), at(moving, 20)];
			const followedFlag = moving.flag.visible;

			moving.follow(null);
			moving.update(end, "x", false, 0, 21);

			const still = curves({ moving: false }).treasuryCurve;
			still.follow("customers", place(() => 500));

			emit({ steps, still: at(still, 10), followedFlag, pigFlag: moving.flag.visible });
		');

		$this->assertEquals([0.001, 0.5, 1, 1], $rise['steps'], 'le ruban part du socle à l\'image qui suit le choix, est à mi-hauteur à mi-montée, puis entier');
		$this->assertEquals(1, $rise['still'], 'sans mouvement, il est entier dès la première image');
		$this->assertFalse($rise['followedFlag'], 'le fanion du plus bas se tait quand un lieu est suivi');
		$this->assertTrue($rise['pigFlag'], 'et revient avec la trésorerie');

	}

	/**
	 * La trésorerie de douze mois de Scene (`frieze()`), 1 000 € à l'ouverture et un plus bas à -500 € le 15 mars, ses
	 * plaques posées avec le titre de deux lieux et l'ouverture à zéro. `place()` rend ce qu'un lieu suivi lit, à partir de
	 * son montant à l'instant `time` et à la part `closing` de la clôture.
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
				const { mergeGeometries } = await import("file://" + directory + "/base/scene/static/lib/three-0.170.0.BufferGeometryUtils.js");

				const context2d = { measureText: text => ({ width: text.length * 40 }), clearRect() {}, beginPath() {}, roundRect() {}, fill() {}, fillText() {} };
				const createElement = tag => (tag === "canvas") ?
					{ width: 0, height: 0, getContext: () => context2d } :
					{ className: "", textContent: "", innerHTML: "", firstChild: {}, lastChild: {}, classList: { toggle() {} }, append() {} };

				const source = readFileSync(directory + "/accounting/town/static/js/town.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townVehicles.js", "utf8") + readFileSync(directory + "/accounting/town/static/js/townCurves.js", "utf8");
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, createElement }, console, TownDecor: { FONT: "sans-serif" } });
				const { TownScene, TownTreasury, TownTreasuryCurve } = vm.runInContext(source + "\n;({ TownScene, TownTreasury, TownTreasuryCurve })", context);

				const addons = { CSS2DObject: class extends THREE.Object3D {}, mergeGeometries };
				const material = color => Object.assign(new THREE.MeshBasicMaterial(), { userData: { color } });
				const coin = { parts: [{ geometry: new THREE.BoxGeometry(1, 1, 1), color: "f2b632" }] };
				const months = Array.from({ length: 12 }, (_, index) => "2026-" + String(index + 1).padStart(2, "0"));

				const curves = ({ moving = true } = {}) => {

					const payload = {
						opening: 1000, in: [100], out: [100],
						balance: Array(12).fill(800),
						weeks: [{ end: "2026-03-08", balance: 900 }, { end: "2026-03-22", balance: 900 }],
						lowest: { balance: -500, date: "2026-03-15" }
					};

					const treasury = new TownTreasury(payload, TownScene.MONTH, 100);
					const treasuryCurve = new TownTreasuryCurve(THREE, addons, material, treasury, TownTreasury.getKnots(payload, months, TownScene.MONTH), 60, "Trésorerie");
					treasuryCurve.drawPlates(THREE, material, {
						months: months.map((month, index) => "m" + (index + 1)), title: "Trésorerie", opening: ["1 janv.", "1 000 €"], lowest: ["Au plus bas", "-500 € le 15 mars"],
						places: { customers: "Les ventes", bank: "La banque" }, zero: ["1 janv.", "0 €"]
					}, coin, moving);

					return { treasury, treasuryCurve };

				};

				const place = value => ({ title: "Les ventes", value, sense: amount => amount });

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le ruban suivi');

	}

}
?>
