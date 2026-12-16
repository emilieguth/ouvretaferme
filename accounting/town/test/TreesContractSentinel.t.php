<?php
namespace town;

/**
 * Les arbres du bourg (`static/js/townTrees.js`, `TownTrees`) montent le décor du plan 3D par `MapSceneDecor` et ses oiseaux par
 * `MapSceneFauna`, en tirant leurs essences des constantes du décor et leur saison de son calendrier. Ce sont des classes de
 * production/map, qui changent pour le plan 3D sans raison de lire le bourg, et un argument déplacé y passe sans erreur au
 * chargement.
 *
 * Cette sentinelle tient trois inventaires. Le premier est celui de ce que `TownTrees` lit de ces classes, avec la forme que
 * chaque membre a dans son fichier : un membre lu qui n'est pas déclaré, une déclaration que le bourg ne lit plus, ou une forme
 * qui a changé échoue en nommant le membre. Les membres que `FieldContractSentinel` tient déjà se citent depuis sa
 * déclaration. `ScenePlanGeometry`, dont les deux bourgs ne lisent que des fonctions de géométrie plane, n'y est pas.
 *
 * Le second est celui des objets réduits que `TownTrees` passe à `MapSceneFauna` à la place de ceux du plan : la faune n'en
 * doit lire que ce que le bourg y met. Une lecture neuve dans `sceneFauna.js` y vaudrait `undefined` sans erreur, et un oiseau
 * se poserait sur une rue.
 *
 * Le troisième est celui des lignes du décor que `TownTrees` compense pour poser les arbres de la référence à leur place, à leur
 * cap et à leur retard de saison : changées, elles déplaceraient chaque arbre sans erreur.
 *
 * Le code fait foi des deux côtés : un membre lu se déclare ici, une forme changée dans production/map se reporte d'abord dans
 * `TownTrees`, éprouvé par `Trees`, puis ici.
 *
 * Aucune écriture, aucune base ouverte : elle ne lit que des fichiers.
 *
 * Lancement : dev/test package=town file=TreesContractSentinel
 */
class TreesContractSentinelTest extends \Test {

	const string TREES = 'accounting/town/static/js/townTrees.js';
	const string DECOR = 'production/map/static/js/sceneDecor.js';
	const string FAUNA = 'production/map/static/js/sceneFauna.js';
	const string SCENE = 'production/map/static/js/scene.js';

	/**
	 * Ce que `TownTrees` lit de production/map, par le chemin qu'il y écrit : le fichier et la classe qui le portent, la forme
	 * du membre (une signature de méthode, une affectation, ou la déclaration d'une constante), et ce que le bourg en fait.
	 */
	const array CONTRACT = [
		'new MapSceneDecor' => [self::DECOR, 'MapSceneDecor', 'constructor({ socle, plan, geometry, parent, gradientMap, diameterLabel, changed, walked, calendar = MapSceneDecor.calendar(), graine = null })', "les arbres montés sans écran, sous la racine de TownTrees, sur l'année de la référence, chacun à la forme de sa graine"],
		'new MapSceneFauna' => [self::FAUNA, 'MapSceneFauna', 'constructor({ THREE, socle, crew, decor, crops, geometry, ambience, canvas, covers, parent, hedgehog = true, perch = MapSceneFauna.PERCH })', "le merle et le rouge-gorge, sans hérisson, sur les objets réduits, posés contre la cime"],
		'decor.elements' => [self::DECOR, 'MapSceneDecor', 'this.elements = [];', "les arbres montés, que le vent balance, d'où part la volée, et qui cachent au clic ce qui est derrière eux"],
		'decor.season' => 'decor.season',
		'decor.glide' => 'decor.glide',
		'decor.leaves' => [self::DECOR, 'MapSceneDecor', 'leaves(late)', "ce qui reste des feuilles d'un feuillu, d'où la force de sa volée"],
		'decor.fruits' => [self::DECOR, 'MapSceneDecor', 'fruits(late)', "ce qui reste des fruits d'un fruitier, d'où la fenêtre du clic"],
		'decor.tintAt' => [self::DECOR, 'MapSceneDecor', 'tintAt(day)', "la teinte du jour, que prend la volée"],
		'decor.dispose' => [self::DECOR, 'MapSceneDecor', 'dispose()', "le retrait des arbres"],
		'fauna.frame' => [self::FAUNA, 'MapSceneFauna', 'frame(time, date, week, camera, controls)', "les oiseaux à chaque image, sans semaine"],
		'fauna.resize' => [self::FAUNA, 'MapSceneFauna', 'resize()', "la hauteur du canevas relue après un redimensionnement"],
		'fauna.dispose' => [self::FAUNA, 'MapSceneFauna', 'dispose()', "le retrait des oiseaux"],
		'MapSceneDecor.KITS' => [self::DECOR, 'MapSceneDecor', 'static KITS = {', "l'essence, le cap et le vert qu'un kit tire de sa graine, d'où la graine de chaque arbre"],
		'MapSceneDecor.calendar' => [self::DECOR, 'MapSceneDecor', 'static calendar()', "l'année du plan, dont le bourg garde la durée du virage"],
		'MapSceneDecor.SEASON_LEAF' => [self::DECOR, 'MapSceneDecor', 'static SEASON_LEAF = ', "les sommets d'une feuille, d'où le houppier d'où part la volée"],
		'MapSceneDecor.SEASON_FRUIT' => [self::DECOR, 'MapSceneDecor', 'static SEASON_FRUIT = ', "les sommets d'un fruit, d'où partent les pommes"],
		'MapSceneDecor.segments' => [self::DECOR, 'MapSceneDecor', 'static segments(line, half)', "les rues et les trajets en rectangles, que les oiseaux évitent"],
		'MapSceneCrops.random' => [self::SCENE, 'MapSceneCrops', 'static random(seed)', "le hasard à graine fixe que le kit lit"],
		'MapScene.smooth' => [self::SCENE, 'MapScene', 'static smooth(a, b, x)', "le roulé et l'effacement de la pomme"],
	];

	/**
	 * Ce que `TownTrees::getRows()`, `getSeed()` et `update()` refont ou compensent de `MapSceneDecor`, par une ligne qu'aucun membre ne nomme :
	 * le modèle tourné de `turn` et grandi de `scale` puis recentré sur sa boite (`make()`), d'où la place et le cap de chaque
	 * arbre, le retard de saison d'un plant, d'où la graine, le premier vert qui laisse au modèle le sien, et la pose de repos
	 * (`settle()`), que le balancement réécrit en entier à chaque image, et le nom de la forme d'une graine (`form()`), d'où la boite
	 * que `getRows()` mesure. Chacune se cherche telle quelle dans le corps de sa méthode.
	 */
	const array MIRRORED = [
		'make(e)' => [
			"this.base(plant.model, plant.green, false).clone().applyMatrix4(matrix.compose(new THREE.Vector3(plant.x, 0, plant.z), new THREE.Quaternion().setFromAxisAngle(new THREE.Vector3(0, 1, 0), plant.turn), new THREE.Vector3(plant.scale, plant.scale, plant.scale)))",
			"(index * 5 + seed) % this.calendar.late,",
			"geometry.translate(-centre.x, 0, -centre.z);"
		],
		'form(e, plant, index, random)' => [
			"return plant.slug +'@'+ graine;"
		],
		'base(slug, green, centered)' => [
			"const geometry = this.figure.prop(this.baked, slug, this.material).geometry;",
			"if(green > 0) {"
		],
		// Le bourg n'a pas de relief : sa pose de repos garde la hauteur 0, que `height()` rend sur un plan sans relief, et aucun
		// élément n'y prend de soubassement ni n'y creuse le sol
		'settle(e)' => [
			"let y = this.geometry.height(e.p.x, e.p.n);",
			"e.root.position.set(e.p.x, y, -e.p.n);",
			"e.root.rotation.y = e.angle;"
		]
	];

	/**
	 * Les objets réduits que `TownTrees` passe à `MapSceneFauna`, et tout ce que `sceneFauna.js` a le droit d'en lire. `clear` est
	 * un rectangle de `beds`, que le bourg écrit lui-même (`TownTrees::getBeds()`) au lieu de le prendre à `ScenePlanGeometry`.
	 */
	const array REDUCED = [
		'crew' => ['scale', 'material'],
		'crops' => ['blooms'],
		'ambience' => ['intro'],
		'geometry' => ['beds', 'height', 'plots'],
		'clear' => ['length', 'origin', 'u', 'w', 'width'],
	];

	/**
	 * @return string[] les chemins que `TownTrees` lit de production/map
	 */
	private function getRead(): array {

		// Les commentaires citent des membres que le bourg ne lit pas, pour dire ce qu'il imite ou ce qui le lit
		$source = preg_replace(['~/\*.*?\*/~s', '~//[^\n]*~'], '', file_get_contents(LIME_DIRECTORY.'/'.self::TREES));

		$read = [];

		foreach(['MapSceneDecor', 'MapSceneFauna'] as $class) {
			if(str_contains($source, 'new '.$class.'(')) {
				$read[] = 'new '.$class;
			}
		}

		preg_match_all('/this\.(decor|fauna)\.(\w+)/', $source, $members, PREG_SET_ORDER);

		foreach($members as [, $object, $member]) {
			$read[] = $object.'.'.$member;
		}

		// `D` est le nom court de `MapSceneDecor` dans chaque méthode qui le pose. Un membre d'un autre objet (`this.D.x`) n'en est pas
		// un, mais une décomposition (`...MapSceneDecor.x`) le lit
		preg_match_all('/(?<!\w)(?<!\w\.)(MapSceneDecor|D|MapSceneFauna|MapSceneCrops|MapScene)\.(\w+)/', $source, $statics, PREG_SET_ORDER);

		foreach($statics as [, $class, $member]) {
			$read[] = ($class === 'D' ? 'MapSceneDecor' : $class).'.'.$member;
		}

		$read = array_unique($read);
		sort($read);

		return $read;

	}

	/**
	 * Le corps de la classe `$class` dans `$file`, de sa ligne `class` à la suivante.
	 */
	private function getClass(string $file, string $class): ?string {

		$source = file_get_contents(LIME_DIRECTORY.'/'.$file);

		if(preg_match('/^class '.$class.'\b.*?(?=^class |\z)/ms', $source, $match) !== 1) {
			return NULL;
		}

		return $match[0];

	}

	public function testEveryMemberReadIsDeclared(): void {

		$read = $this->getRead();
		$declared = array_keys(self::CONTRACT);

		$this->assertEquals([], array_values(array_diff($read, $declared)), 'membres de production/map que TownTrees lit sans les déclarer dans TreesContractSentinel::CONTRACT, avec leur fichier, leur classe et leur forme : '.implode(', ', array_diff($read, $declared)));
		$this->assertEquals([], array_values(array_diff($declared, $read)), 'déclarations que TownTrees ne lit plus, à retirer de TreesContractSentinel::CONTRACT : '.implode(', ', array_diff($declared, $read)));

	}

	public function testEveryMemberKeepsItsForm(): void {

		$changed = [];

		foreach(self::CONTRACT as $path => $declaration) {

			if(is_string($declaration)) {

				if(isset(FieldContractSentinelTest::CONTRACT[$declaration]) === FALSE) {
					$changed[] = $path.' (cité de FieldContractSentinel::CONTRACT, qui ne le déclare plus : le déclarer ici avec sa forme)';
				}

				continue;

			}

			[$file, $class, $form] = $declaration;

			$body = $this->getClass($file, $class);

			if($body === NULL) {
				$changed[] = $path.' (classe '.$class.' absente de '.$file.')';
				continue;
			}

			if(str_starts_with($form, 'this.')) {
				$found = str_contains($body, $form);
			} else if(str_ends_with($form, '= ') or str_ends_with($form, '= {')) {
				$found = (preg_match('/^\t'.preg_quote($form, '/').'/m', $body) === 1);
			} else {
				$found = (preg_match('/^\t'.preg_quote($form, '/').' \{$/m', $body) === 1);
			}

			if($found === FALSE) {
				$changed[] = $path.' ('.$class.'::'.$form.' introuvable dans '.$file.')';
			}

		}

		$this->assertEquals([], $changed, 'membres de production/map dont la forme a changé : reporter le changement dans TownTrees, l\'éprouver par Trees, puis corriger la forme dans TreesContractSentinel::CONTRACT : '.implode(', ', $changed));

	}

	public function testMirroredLinesStay(): void {

		$source = file_get_contents(LIME_DIRECTORY.'/'.self::DECOR);
		$changed = [];

		foreach(self::MIRRORED as $signature => $lines) {

			$body = $this->getMethod($source, $signature);

			if($body === NULL) {
				$changed[] = 'MapSceneDecor::'.$signature.' introuvable';
				continue;
			}

			foreach($lines as $line) {
				if(str_contains($body, $line) === FALSE) {
					$changed[] = 'MapSceneDecor::'.$signature.' sans « '.$line.' »';
				}
			}

		}

		$this->assertEquals([], $changed, 'lignes de '.self::DECOR.' que TownTrees::getRows(), getSeed() et update() refont ou compensent, et qui ont changé : reporter le changement dans TownTrees, l\'éprouver par Trees (testReferenceTreesStandWhereTheReferencePutsThem, testEveryTreeTakesTheFormOfItsSeed, testSeedGivesTheEssenceGreenAndLateness, testTreesSwayLikeTheReference), puis corriger TreesContractSentinel::MIRRORED : '.implode(', ', $changed));

	}

	/**
	 * Ce que `sceneFauna.js` lit des objets réduits, par le chemin qu'il y écrit. Une occurrence de `this.geometry` qui ne nomme
	 * pas de membre (une déstructuration, un passage en argument) compte sous `geometry.*` : elle pourrait tout lire.
	 */
	public function testFaunaReadsOnlyWhatTheTownGives(): void {

		$source = file_get_contents(LIME_DIRECTORY.'/'.self::FAUNA);

		$read = [];

		preg_match_all('/(?<![\w.])crew\.(\w+)/', $source, $crew);
		$read['crew'] = $crew[1];

		foreach(['crops', 'ambience', 'geometry'] as $object) {

			preg_match_all('/this\.'.$object.'\b(?!\s*=\s*'.$object.';)(?:\.(\w+))?/', $source, $members);
			$read[$object] = array_map(fn(string $member) => ($member === '') ? '*' : $member, $members[1]);

		}

		$clear = $this->getMethod($source, 'static clear(p, blocks, margin)');

		if($this->assertTrue($clear !== NULL, 'MapSceneFauna::clear(p, blocks, margin) introuvable dans '.self::FAUNA.' : les rectangles que TownTrees::getBeds() écrit ne sont plus lus par elle, reporter le changement dans TownTrees puis ici') === FALSE) {
			return;
		}

		preg_match_all('/(?<![\w.])r\.(\w+)/', $clear, $rectangle);
		$read['clear'] = $rectangle[1];

		foreach(self::REDUCED as $object => $declared) {

			$found = array_values(array_unique($read[$object]));
			sort($found);

			$this->assertEquals([], array_values(array_diff($found, $declared)), 'lectures de '.$object.' dans '.self::FAUNA.' que TownTrees ne fournit pas : les ajouter d\'abord à l\'objet que TownTrees::mount() passe à MapSceneFauna, l\'éprouver par Trees, puis à TreesContractSentinel::REDUCED : '.implode(', ', array_diff($found, $declared)));
			$this->assertEquals([], array_values(array_diff($declared, $found)), 'lectures de '.$object.' déclarées dans TreesContractSentinel::REDUCED que '.self::FAUNA.' ne fait plus, à retirer : '.implode(', ', array_diff($declared, $found)));

		}

	}

	/**
	 * Le corps de la méthode de signature `$signature`, de son en-tête à l'accolade fermante de même retrait.
	 */
	private function getMethod(string $source, string $signature): ?string {

		if(preg_match('/^\t'.preg_quote($signature, '/').' \{$.*?^\t\}$/ms', $source, $match) !== 1) {
			return NULL;
		}

		return $match[0];

	}

}
?>
