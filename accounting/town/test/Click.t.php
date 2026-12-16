<?php
namespace town;

/**
 * Le clic et le survol du bourg (`static/js/town.js`, `TownScene.getAim()`, `pick()`, `touch()`, `readHover()`,
 * `hover()`), éprouvés sous node avec three, sur un vrai rayon lancé dans une petite scène : l'ordre de ce qui le prend,
 * l'arbre qui le garde, ce qui a une clé sans fiche et laisse passer, le geste devant ou derrière ce qui a une clé et celui
 * qui laisse passer, la fiche qui se ferme sans clé, la clé de fiche de chaque mois, le lieu choisi, le pointeur relevé,
 * le survol qui n'écrit qu'au changement, puis les réglages de l'adresse. Quelle clé a une fiche est dit par une liste
 * (`sheets`), que `Sheet` éprouve sur `TownSheet` lui-même.
 *
 * Lancement : dev/test package=town file=Click
 */
class ClickTest extends \Test {

	/**
	 * Ce qui porte une clé prend le clic dans l'ordre où le rayon le touche, et un arbre devant le garde pour lui seul. Ce
	 * qui ne se voit pas, par lui-même ou par un parent, ne compte pas, ni ce qui porte une clé sans répondre au clic : le
	 * rayon le traverse, comme à la maquette (`cleSous()`).
	 */
	public function testTheFirstShownKeyBeforeTheFirstTreeTakesTheClick(): void {

		$clicks = $this->run('
			emit({
				front: click(({ place, quay }) => { place.position.z = 0; quay.position.z = -2; }),
				back: click(({ place, quay }) => { place.position.z = -2; quay.position.z = 0; }),
				tree: click(({ place, tree }) => { place.position.z = -2; tree.position.z = 0; }),
				treeBehind: click(({ place, tree }) => { place.position.z = 0; tree.position.z = -2; }),
				hidden: click(({ place, quay, groups }) => { place.position.z = 0; quay.position.z = -2; groups.places.visible = false; }),
				silent: click(({ place, quay }) => { place.position.z = -2; quay.position.z = 0; quay.userData = { place: "unknown" }; }),
				nothing: click(() => {})
			});
		');

		$this->assertEquals([['follow', 'customers'], ['showPlace', 'customers']], $clicks['front'], 'le lieu devant le quai prend le clic, se choisit et ouvre sa fiche');
		$this->assertEquals([['showPlace', 'quay']], $clicks['back'], 'le quai devant le lieu prend le clic et ouvre sa fiche, sans changer le lieu choisi');
		$this->assertEquals([['showPlace', NULL]], $clicks['tree'], 'un arbre devant le lieu garde le clic : rien ne s\'ouvre et la fiche ouverte se ferme');
		$this->assertEquals([['follow', 'customers'], ['showPlace', 'customers']], $clicks['treeBehind'], 'un arbre derrière le lieu ne change rien');
		$this->assertEquals([['showPlace', 'quay']], $clicks['hidden'], 'un lieu dont le groupe est caché ne prend pas le clic, que three lui donnerait');
		$this->assertEquals([['follow', 'customers'], ['showPlace', 'customers']], $clicks['silent'], 'une clé sans fiche devant le lieu laisse le clic au lieu');
		$this->assertEquals([['showPlace', NULL]], $clicks['nothing'], 'un clic sur rien ferme la fiche ouverte et garde le lieu choisi');

	}

	/**
	 * Un geste devant ce qui a une clé se joue et arrête le clic, sauf s'il laisse passer, comme le tracteur ou une bâche
	 * posée sous le champ qui porte le geste. Un geste derrière ne se joue pas. `?sans` coupe un geste par son nom, celui de
	 * l'appareil photo avec le reste du décor.
	 */
	public function testAGestureInFrontPlaysAndStopsUnlessItPasses(): void {

		$clicks = $this->run('
			const front = ({ place, gesture }) => { place.position.z = -2; gesture.position.z = 0; };

			emit({
				animal: click(front, { gesture: "animals" }),
				tractor: click(front, { gesture: "vehicles" }),
				tarp: click(front, { gesture: "field" }),
				behind: click(({ place, gesture }) => { place.position.z = 0; gesture.position.z = -2; }, { gesture: "animals" }),
				cut: click(front, { gesture: "animals", search: "?sans=animaux" }),
				photo: click(front, { gesture: "photo" }),
				photoCut: click(front, { gesture: "photo", search: "?sans=decor" }),
				alone: click(({ place, gesture }) => { place.position.z = 50; gesture.position.z = 0; }, { gesture: "animals" })
			});
		');

		$this->assertEquals([['gesture', 'animals']], $clicks['animal'], 'un animal devant le lieu joue son geste et arrête le clic');
		$this->assertEquals([['gesture', 'vehicles'], ['follow', 'customers'], ['showPlace', 'customers']], $clicks['tractor'], 'le tracteur joue son geste et laisse le clic au lieu derrière lui');
		$this->assertEquals([['gesture', 'field'], ['follow', 'customers'], ['showPlace', 'customers']], $clicks['tarp'], 'la bâche touchée laisse passer par le champ qui porte le geste');
		$this->assertEquals([['follow', 'customers'], ['showPlace', 'customers']], $clicks['behind'], 'un animal derrière le lieu ne joue pas');
		$this->assertEquals([['follow', 'customers'], ['showPlace', 'customers']], $clicks['cut'], '`?sans=animaux` coupe le geste, et le clic va au lieu');
		$this->assertEquals([['gesture', 'photo']], $clicks['photo'], 'l\'appareil photo devant le lieu prend la photo et arrête le clic');
		$this->assertEquals([['follow', 'customers'], ['showPlace', 'customers']], $clicks['photoCut'], '`?sans=decor` coupe l\'appareil avec le reste du décor, et le clic va au lieu');
		$this->assertEquals([['gesture', 'animals']], $clicks['alone'], 'un geste sans rien derrière lui arrête aussi le clic, sans fermer la fiche');

	}

	/**
	 * Un mois du sud arrête la lecture à sa fin et ouvre la fiche de la trésorerie du mois, ou celle du lieu que le ruban
	 * suit dans le mois. Un mois du résultat ouvre la fiche de ce qu'il touche, produits, charges ou résultat du mois, sans
	 * rien arrêter, comme à la maquette où seul le sud arrête la lecture. Un segment du choix du jeu montre son jeu et ferme
	 * la fiche. Le cochon se choisit, saute, sauf `?sans=cochon`, et ouvre la fiche de la trésorerie de l'exercice. La
	 * présidente ouvre la sienne et salue, sauf `?sans=decor`, et le socle, le fanion du plus bas et la remorque ont chacun
	 * leur fiche.
	 */
	public function testMonthsSetsAndKeys(): void {

		$clicks = $this->run('
			const on = key => ({ place }) => { place.position.z = 0; place.userData = key; };

			emit({
				treasury: click(on({ place: null, month: 3 })),
				followed: click(on({ place: null, month: 3 }), { followed: "customers" }),
				result: click(on({ place: TownScene.RESULT, month: 3 })),
				income: click(on({ place: TownScene.RESULT, month: 3, part: TownScene.INCOME })),
				expense: click(on({ place: TownScene.RESULT, month: 3, part: TownScene.EXPENSE })),
				set: click(on({ place: null, chooser: { getSet: () => "products" } })),
				pig: click(on({ place: TownScene.PIG })),
				still: click(on({ place: TownScene.PIG }), { search: "?sans=cochon" }),
				president: click(on({ place: TownScene.PRESIDENT })),
				quiet: click(on({ place: TownScene.PRESIDENT }), { search: "?sans=decor" }),
				year: click(on({ place: TownScene.YEAR })),
				lowest: click(on({ place: TownScene.LOWEST })),
				trailer: click(on({ place: TownScene.TRAILER }))
			});
		');

		$this->assertEquals([['stopAt', 3], ['showPlace', 'treasury:3']], $clicks['treasury'], 'un mois de la trésorerie arrête la lecture et ouvre la fiche de la trésorerie du mois');
		$this->assertEquals([['stopAt', 3], ['showPlace', 'month:customers:3']], $clicks['followed'], 'un mois du lieu suivi arrête la lecture et ouvre la fiche du lieu dans le mois, sans changer le lieu choisi');
		$this->assertEquals([['showPlace', 'result:3']], $clicks['result'], 'un mois du résultat ouvre la fiche du résultat du mois et laisse la lecture continuer');
		$this->assertEquals([['showPlace', 'income:3']], $clicks['income'], 'le volume des produits ouvre la fiche des produits du mois');
		$this->assertEquals([['showPlace', 'expense:3']], $clicks['expense'], 'celui des charges, la fiche des charges du mois');
		$this->assertEquals([['showSet', 'products']], $clicks['set'], 'un segment du choix du jeu montre son jeu, sans choisir de lieu');
		$this->assertEquals([['jump'], ['follow', NULL], ['showPlace', 'pig']], $clicks['pig'], 'le cochon saute, se choisit, le ruban revient à la trésorerie et sa fiche s\'ouvre');
		$this->assertEquals([['follow', NULL], ['showPlace', 'pig']], $clicks['still'], '`?sans=cochon` coupe le saut, pas le choix ni la fiche');
		$this->assertEquals([['wave'], ['showPlace', 'president']], $clicks['president'], 'la présidente salue quand sa fiche s\'ouvre, comme à la maquette');
		$this->assertEquals([['showPlace', 'president']], $clicks['quiet'], '`?sans=decor` coupe le salut, pas la fiche');
		$this->assertEquals([['showPlace', 'year']], $clicks['year'], 'un socle ouvre la fiche de l\'exercice');
		$this->assertEquals([['showPlace', 'lowest']], $clicks['lowest'], 'le fanion du plus bas ouvre la sienne');
		$this->assertEquals([['showPlace', 'trailer']], $clicks['trailer'], 'la remorque, celle des investissements');

	}

	/**
	 * Le survol tire une fois par image et n'écrit le curseur, les étiquettes et le voile qu'au changement de ce qu'il vise.
	 * Un geste qui arrête le clic arrête aussi le survol.
	 */
	public function testHoverWritesOnlyOnChange(): void {

		$hover = $this->run('
			const { scene, meshes, calls, writes } = create();
			meshes.place.position.z = 0;

			const frame = (point, gesture = 50) => {
				meshes.gesture.position.z = gesture;
				Object.values(meshes).forEach(mesh => mesh.updateMatrixWorld(true));
				scene.hoverPoint = point;
				scene.hover();
				return [scene.renderer.domElement.style.cursor, scene.places.element.hovered];
			};

			const first = frame([0, 0]);
			const once = calls.filter(([name]) => name === "cast").length;
			const again = frame([0, 0]);
			const gestureFront = frame([0, 0], 1);
			const away = frame([.9, .9]);
			const back = frame([0, 0]);

			emit({ first, once, again, gestureFront, away, back, writes: writes.cursor });
		');

		$this->assertEquals(['pointer', TRUE], $hover['first'], 'sur un lieu, la main et son étiquette cernée');
		$this->assertEquals(3, $hover['once'], 'un survol est un tir : les arbres, ce qui a une clé, les gestes');
		$this->assertEquals(['pointer', TRUE], $hover['again'], 'au même endroit, rien ne change');
		$this->assertEquals(['', FALSE], $hover['gestureFront'], 'un geste qui arrête le clic devant le lieu ôte la main et décerne l\'étiquette');
		$this->assertEquals(['', FALSE], $hover['away'], 'hors de tout, la flèche reste');
		$this->assertEquals(['pointer', TRUE], $hover['back'], 'de retour sur le lieu, la main revient');
		$this->assertEquals(3, $hover['writes'], 'le curseur ne s\'écrit qu\'aux trois changements, jamais deux fois de suite pour la même cible');

	}

	/**
	 * Ce qui répond au clic répond au survol. Une étiquette survolée vaut sa clé, sans tir. Celle d'un lieu donne la main et se
	 * cerne. Celle du cochon donne la main, puisqu'un clic le choisit. Un mois de la frise du sud donne la main, puisqu'un clic
	 * y arrête la lecture, et la présidente aussi, puisqu'elle a sa fiche.
	 */
	public function testHoverAnswersWhatTheClickAnswers(): void {

		$hover = $this->run('
			const look = (prepare) => {
				const { scene, meshes, calls } = create();
				prepare(scene, meshes);
				Object.values(meshes).forEach(mesh => mesh.updateMatrixWorld(true));
				scene.hover();
				return [scene.renderer.domElement.style.cursor, scene.places.element.hovered, calls.filter(([name]) => name === "cast").length];
			};

			emit({
				place: look(scene => { scene.hoverLabel = "customers"; }),
				pig: look(scene => { scene.hoverLabel = TownScene.PIG; }),
				south: look((scene, meshes) => { meshes.place.position.z = 0; meshes.place.userData = { place: null, month: 3 }; scene.hoverPoint = [0, 0]; }),
				president: look((scene, meshes) => { meshes.place.position.z = 0; meshes.place.userData = { place: TownScene.PRESIDENT }; scene.hoverPoint = [0, 0]; }),
				none: look((scene, meshes) => { meshes.place.position.z = 0; meshes.place.userData = { place: "unknown" }; scene.hoverPoint = [0, 0]; })
			});
		');

		$this->assertEquals(['pointer', TRUE, 0], $hover['place'], 'l\'étiquette d\'un lieu donne la main et se cerne, sans tir');
		$this->assertEquals(['pointer', FALSE, 0], $hover['pig'], 'l\'étiquette du cochon donne la main : un clic le choisit');
		$this->assertEquals(['pointer', FALSE, 3], $hover['south'], 'un mois du sud donne la main : un clic y arrête la lecture');
		$this->assertEquals(['pointer', FALSE, 3], $hover['president'], 'la présidente donne la main : un clic ouvre sa fiche');
		$this->assertEquals(['', FALSE, 3], $hover['none'], 'une clé sans fiche ne donne pas la main');

	}

	/**
	 * Le choix du jeu de l'étalage (`TownChooser`) est un seul sprite : le clic montre le jeu du segment que le rayon touche,
	 * et le survol pose une pastille légère sous ce segment, sauf sur le jeu déjà montré, qui garde sa pastille d'encre. Le
	 * rail ne se redessine qu'au changement de ce que le survol vise.
	 */
	public function testTheChooserAnswersTheSegmentUnderTheRay(): void {

		$chooser = $this->run('
			// Le rail fait 6 m de large au milieu de l\'image : le milieu de chaque segment tombe à 15 % du milieu du canevas, de part
			// et d\'autre
			const mount = () => {

				const { scene, calls } = create();
				const chooser = new TownChooser(THREE, TownSales.SETS, ["Produits", "Espèces"], .5);

				chooser.setScale(6 / chooser.canvas.width);
				chooser.sprite.position.y = -chooser.sprite.scale.y / 2;
				chooser.sprite.userData = { place: null, chooser };
				new THREE.Group().add(chooser.sprite).updateMatrixWorld(true);

				scene.stall = Object.assign(Object.create(TownStall.prototype), { set: "products", hovered: null, choices: [chooser], getTargets: () => [chooser.sprite] });
				scene.stall.drawChoices();

				return { scene, calls, chooser };

			};

			const ink = { [TownPlate.PAPER]: "rail", [TownPlate.INK]: "encre", [TownChooser.HOVER]: "survol" };

			const press = clientX => {
				const { scene, calls } = mount();
				scene.pick({ clientX, clientY: 50 });
				return calls.filter(([name]) => name !== "cast");
			};

			const { scene, chooser } = mount();
			const draws = chooser.context.draws;

			const look = x => {
				scene.hoverPoint = [x, 0];
				scene.hover();
				return { hovered: scene.stall.hovered, cursor: scene.renderer.domElement.style.cursor, draws: draws.length, last: draws.at(-1).map(color => ink[color]) };
			};

			emit({
				left: press(35),
				right: press(65),
				still: look(.9),
				plants: look(.3),
				again: look(.3),
				shown: look(-.3),
				away: look(.9)
			});
		');

		$this->assertEquals([['showSet', 'products']], $chooser['left'], 'le segment de gauche montre les produits');
		$this->assertEquals([['showSet', 'plants']], $chooser['right'], 'celui de droite, les espèces, sur le même sprite');
		$this->assertEquals(['hovered' => NULL, 'cursor' => '', 'draws' => 1, 'last' => ['rail', 'encre']], $chooser['still'], 'au repos, le rail et la pastille d\'encre du jeu montré, dessinés une fois');
		$this->assertEquals(['hovered' => 'plants', 'cursor' => 'pointer', 'draws' => 2, 'last' => ['rail', 'encre', 'survol']], $chooser['plants'], 'le segment des espèces survolé reçoit la pastille légère et la main');
		$this->assertEquals(2, $chooser['again']['draws'], 'au même endroit, le rail ne se redessine pas');
		$this->assertEquals(['hovered' => 'products', 'cursor' => 'pointer', 'draws' => 3, 'last' => ['rail', 'encre']], $chooser['shown'], 'le jeu montré survolé garde sa pastille d\'encre, sans pastille légère');
		$this->assertEquals(['hovered' => NULL, 'cursor' => '', 'draws' => 4, 'last' => ['rail', 'encre']], $chooser['away'], 'hors du rail, la pastille légère s\'en va');

	}

	/**
	 * Le pointeur qui se déplace (`readHover()`) relève, sur une étiquette, sa clé, et dans la scène le point du canevas
	 * converti, jamais les deux. Celle du résultat vaut le mois que la lecture montre, une ligne de la carte des écritures
	 * sa propre clé. Un bouton enfoncé fait un glissé, qui ne relève rien.
	 */
	public function testPointerMoveReadsLabelOrPoint(): void {

		$moves = $this->run('
			const { scene } = create();
			const element = name => ({ name });
			const labels = { pig: element("pig"), customers: element("customers"), curve: element("curve"), closing: element("closing") };
			const line = { dataset: { townPlace: "closing:61" } };

			scene.labelled = new Map([[labels.pig, TownScene.PIG], [labels.customers, "customers"], [labels.curve, TownScene.RESULT], [labels.closing, TownScene.RESULT]]);
			scene.month = 4;

			const target = (label, row = null) => ({ closest: selector => (selector === ".town-scene-label") ? label : row });

			const move = event => {
				scene.readHover({ clientX: 25, clientY: 75, buttons: 0, ...event });
				return [scene.hoverLabel ?? "undefined", scene.hoverPoint];
			};

			emit({
				canvas: move({ target: target(null) }),
				place: move({ target: target(labels.customers) }),
				result: move({ target: target(labels.curve) }),
				line: move({ target: target(labels.closing, line) }),
				card: move({ target: target(labels.closing) }),
				dragLabel: move({ target: target(labels.customers), buttons: 1 }),
				dragCanvas: move({ target: target(null), buttons: 1 })
			});
		');

		$this->assertEquals(['undefined', [-.5, -.5]], $moves['canvas'], 'dans la scène, le point du canevas converti, sans étiquette');
		$this->assertEquals(['customers', NULL], $moves['place'], 'sur l\'étiquette d\'un lieu, sa clé, sans point');
		$this->assertEquals(['result:4', NULL], $moves['result'], 'sur celle du résultat, le mois que la lecture montre');
		$this->assertEquals(['closing:61', NULL], $moves['line'], 'sur une ligne de la carte des écritures, la clé de son écriture');
		$this->assertEquals(['result:4', NULL], $moves['card'], 'sur la carte hors de ses lignes, le résultat du mois');
		$this->assertEquals(['undefined', NULL], $moves['dragLabel'], 'un glissé sur une étiquette ne relève rien');
		$this->assertEquals(['undefined', NULL], $moves['dragCanvas'], 'ni un glissé dans la scène');

	}

	/**
	 * Un clic d'étiquette (`readPress()` puis `click()`) touche sa clé et ne tire pas dans la scène : une étiquette sans clé,
	 * comme la pastille de tête du ruban, couvre ce qu'elle cache et ne fait rien, sans fermer la fiche ouverte. Un appui
	 * dans la scène tire, et un glissé ne clique pas.
	 */
	public function testALabelWithoutKeyCoversWhatItHides(): void {

		$clicks = $this->run('
			const target = label => ({ closest: selector => (selector === ".town-scene-label") ? label : null });

			const press = (label, release = {}) => {

				const { scene, meshes, calls } = create();
				const labels = { pig: { name: "pig" }, still: { name: "still" } };

				scene.labelled = new Map([[labels.pig, TownScene.PIG]]);
				meshes.place.position.z = 0;
				Object.values(meshes).forEach(mesh => mesh.updateMatrixWorld(true));

				scene.readPress({ target: target((label === null) ? null : labels[label]), isPrimary: true, clientX: 50, clientY: 50 });
				scene.click({ button: 0, clientX: 50, clientY: 50, ...release });

				return calls.filter(([name]) => name !== "cast");

			};

			emit({
				still: press("still"),
				pig: press("pig"),
				scene: press(null),
				drag: press(null, { clientX: 90 })
			});
		');

		$this->assertEquals([], $clicks['still'], 'la pastille posée devant le lieu ne l\'ouvre pas, et ne ferme pas la fiche ouverte');
		$this->assertEquals([['jump'], ['follow', NULL], ['showPlace', 'pig']], $clicks['pig'], 'l\'étiquette du cochon touche sa clé, devant le lieu, sans tirer dans la scène');
		$this->assertEquals([['follow', 'customers'], ['showPlace', 'customers']], $clicks['scene'], 'un appui dans la scène tire et ouvre le lieu');
		$this->assertEquals([], $clicks['drag'], 'un glissé ne clique pas');

	}

	/**
	 * Chaque réglage de l'adresse, lu par `getAddress()` : bon, il est pris ; faux, vide ou hors de ses bornes, il retombe
	 * en silence sur la scène sans adresse.
	 */
	public function testAddressFallsBackOnEachParameter(): void {

		$address = $this->run('
			const read = search => {
				const { without, ...rest } = TownScene.getAddress(search, 120);
				return { ...rest, without: [...without] };
			};

			emit({
				none: read(""),
				good: read("?t=30&pause&vitesse=2&large&mesure&attente=500&sans=jongleur,cochon,inconnu&largeur=800.4&hauteur=600"),
				words: read("?t=abc&vitesse=x&attente=y&largeur=z&hauteur=w"),
				empty: read("?t=&vitesse=&attente=&largeur=&hauteur="),
				low: read("?t=-1&vitesse=-1&attente=-1&largeur=319&hauteur=239"),
				high: read("?t=121&attente=60001&largeur=3841&hauteur=2161")
			});
		');

		$none = ['time' => NULL, 'paused' => FALSE, 'speed' => NULL, 'overview' => FALSE, 'measure' => FALSE, 'wait' => 0, 'width' => NULL, 'height' => NULL, 'without' => []];

		$this->assertEquals($none, $address['none'], 'sans adresse, la scène telle qu\'elle s\'ouvre');
		$this->assertEquals(['time' => 30, 'paused' => TRUE, 'speed' => 2, 'overview' => TRUE, 'measure' => TRUE, 'wait' => 500, 'width' => 800, 'height' => 600, 'without' => ['jongleur', 'cochon']], $address['good'], 'chaque réglage lu, un geste inconnu de `?sans` écarté et le cadre arrondi au pixel');
		$this->assertEquals($none, $address['words'], 'un mot à la place d\'un nombre retombe sur le défaut');
		$this->assertEquals($none, $address['empty'], 'une valeur vide aussi, sans valoir zéro');
		$this->assertEquals($none, $address['low'], 'sous sa borne, chaque nombre retombe');
		$this->assertEquals($none, $address['high'], 'au-dessus aussi');

	}

	/**
	 * Un lieu cliqué arme sa scénette, que `?sans` coupe par le nom de la maquette (`scenettes.js`) : `associes` pour la tête
	 * à la fenêtre, `drapeau` pour le drapeau du palais, chacun sans toucher l'autre.
	 */
	public function testWithoutCutsEachPlaceScene(): void {

		$touched = $this->run('
			const touch = (without, key) => {
				const touched = [];
				const scene = { address: { without: new Set(without) }, decor: { touch: place => touched.push(place) }, pig: { jump() {} }, people: { wave() {} }, choose() {}, showPlace() {}, hasSheet: () => false };
				TownScene.prototype.touch.call(scene, key);
				return touched;
			};

			emit({
				both: [touch([], "associates"), touch([], "state")],
				flag: [touch(["drapeau"], "associates"), touch(["drapeau"], "state")],
				peek: [touch(["associes"], "associates"), touch(["associes"], "state")],
				other: touch([], "customers")
			});
		');

		$this->assertEquals([['associates'], ['state']], $touched['both'], 'sans adresse, chaque lieu arme sa scénette');
		$this->assertEquals([['associates'], []], $touched['flag'], '`?sans=drapeau` coupe le drapeau, pas la tête à la fenêtre');
		$this->assertEquals([[], ['state']], $touched['peek'], '`?sans=associes` coupe la tête à la fenêtre, pas le drapeau');
		$this->assertEquals([], $touched['other'], 'un lieu sans scénette n\'arme rien');

	}

	/**
	 * Une petite scène, devant une caméra qui regarde vers -z depuis z = 10 : un lieu, le quai, un arbre et un geste, chacun
	 * un cube d'un mètre dans l'axe, que `place()` pose. `click()` relève ce que le clic au milieu du canevas déclenche.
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

				const files = ["production/series/static/js/seriesSheet.js", "production/map/static/js/scene.js", "accounting/town/static/js/townMotion.js", "accounting/town/static/js/town.js", "accounting/town/static/js/townVehicles.js", "accounting/town/static/js/townCurves.js"];
				const source = files.map(file => readFileSync(directory + "/" + file).toString("utf8")).join("\n");
				// Un canevas relève, à chaque dessin, l\'encre de chaque forme remplie, dans l\'ordre : un dessin commence par tout effacer
				const canvas = () => {
					const context = { draws: [], measureText: text => ({ width: text.length * 40 }), clearRect() { context.draws.push([]); }, fill() { context.draws.at(-1).push(context.fillStyle); }, save() {}, restore() {}, beginPath() {}, roundRect() {}, stroke() {}, fillText() {} };
					return { width: 0, height: 0, getContext: () => context };
				};

				// Les plaques ne lisent du décor que sa fonte
				const context = vm.createContext({ window: {}, document: { addEventListener: () => {}, createElement: canvas }, console, clearTimeout, matchMedia: () => ({ matches: false }), URLSearchParams, TownDecor: { FONT: "sans-serif" } });
				const { TownScene, TownSales, TownPlate, TownChooser, TownStall } = vm.runInContext(source + "\n;({ TownScene, TownSales, TownPlate, TownChooser, TownStall })", context);

				// Les clés qui ont une fiche, hors de celles des mois
				const sheets = new Set(["customers", TownScene.QUAY, TownScene.PIG, TownScene.PRESIDENT, TownScene.YEAR, TownScene.LOWEST, TownScene.TRAILER]);

				const create = ({ gesture = "animals", search = "", followed = null } = {}) => {

					const calls = [];
					const writes = { cursor: 0 };
					const cube = userData => Object.assign(new THREE.Mesh(new THREE.BoxGeometry(1, 1, 1)), { userData });
					const group = (...children) => { const root = new THREE.Group(); root.add(...children); root.updateMatrixWorld(true); return root; };

					const meshes = {
						place: cube({ place: "customers" }),
						quay: cube({ place: TownScene.QUAY }),
						tree: cube({}),
						gesture: cube({})
					};

					// Le geste du champ se pose sur sa racine, et le rayon touche une bâche ; les autres sur l\'objet touché
					const carrier = group(meshes.gesture);
					((gesture === "field") ? carrier : meshes.gesture).userData.gesture = () => calls.push(["gesture", gesture]);

					[meshes.place, meshes.quay, meshes.tree, meshes.gesture].forEach(mesh => mesh.position.z = 100);

					const groups = { places: group(meshes.place), quay: group(meshes.quay), trees: group(meshes.tree) };
					const empty = { getTargets: () => [] };
					const carried = { getTargets: () => [(gesture === "field") ? carrier : meshes.gesture] };

					const camera = new THREE.PerspectiveCamera(50, 1, .1, 1000);
					camera.position.set(0, 0, 10);
					camera.updateMatrixWorld(true);

					const raycaster = new THREE.Raycaster();
					const intersectObjects = raycaster.intersectObjects.bind(raycaster);
					raycaster.intersectObjects = (...parameters) => { calls.push(["cast"]); return intersectObjects(...parameters); };

					const style = {};
					Object.defineProperty(style, "cursor", { get: () => style.value ?? "", set: value => { writes.cursor++; style.value = value; } });

					const placeElement = { hovered: false, classList: { toggle: (name, on) => { placeElement.hovered = on; } } };
					const label = () => ({ classList: { toggle() {} } });

					const scene = Object.assign(Object.create(TownScene.prototype), {
						address: TownScene.getAddress(search, 120),
						renderer: { domElement: { style, getBoundingClientRect: () => ({ left: 0, top: 0, width: 100, height: 100 }) } },
						picked: new THREE.Vector2(), camera, raycaster,
						pig: { root: group(), element: label(), label: "pig", jump: () => calls.push(["jump"]) },
						places: { targets: groups.places, element: placeElement, has: key => key === "customers", get: () => ({ label: "customers" }), getElements: () => [["customers", placeElement]] },
						quay: { targets: groups.quay, getElements: () => [] },
						curve: { targets: group(), isHidden: () => false },
						treasuryCurve: { targets: group(), followed, isHidden: () => false, getLowestTargets: () => [], follow: place => calls.push(["follow", place]) },
						coins: empty, stall: { ...empty, hover() {} },
						trees: { getScreens: () => [groups.trees], getTargets: () => [] },
						// L\'appareil photo est une cible du décor comme les autres
						decor: { barrow: null, getTargets: () => (gesture === "photo") ? [meshes.gesture] : [], touch() {} },
						animals: (gesture === "animals") ? carried : empty,
						vehicles: (gesture === "vehicles") ? carried : empty,
						field: (gesture === "field") ? carried : null,
						season: empty, balloon: empty, people: { ...empty, getPresident: () => [], getBarrows: () => [], wave: () => calls.push(["wave"]) },
						trailers: [], convoys: { root: group() }, stock: null,
						sheets: { has: key => sheets.has(key) || /^(result|income|expense|treasury):\\d+$/.test(key) || /^month:customers:\\d+$/.test(key) },
						hoverVeil: { visible: false },
						// La table du banc est au complet : l\'appareil n\'attend personne
						photo: { isWaiting: () => false },
						getHoverBox: () => null,
						getFollowed: () => null,
						stopAt: month => calls.push(["stopAt", month]),
						showSet: set => calls.push(["showSet", set]),
						showPlace: place => calls.push(["showPlace", place])
					});

					return { scene, meshes, groups, calls, writes };

				};

				// Pose la scène, clique au milieu du canevas et rend ce que le clic a déclenché, sans les tirs
				const click = (place, options = {}) => {
					const { scene, meshes, groups, calls } = create(options);
					place({ ...meshes, groups });
					Object.values(meshes).forEach(mesh => mesh.updateMatrixWorld(true));
					scene.pick({ clientX: 50, clientY: 50 });
					return calls.filter(([name]) => name !== "cast");
				};

				'.$scenario.'
			})().catch(error => {
				process.stderr.write(String(error.stack));
				process.exit(1);
			});
		';

		return \scene\NodeTest::run($this, $script, 'ce test éprouve le clic du bourg');

	}

}
?>
