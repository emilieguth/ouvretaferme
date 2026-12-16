<?php
namespace town;

/**
 * La saison du bourg (`static/js/townSeason.js`, `TownSeason`) lit les tables de la scène du plan par `MapSceneSeason` et le
 * lissage de `MapScene`, des classes de production/map qui changent pour le plan 3D sans raison de lire le bourg. Un
 * membre renommé, ou une clé de lumière retirée, y passe sans erreur au chargement et ne se voit qu'à l'écran. Cette
 * sentinelle tient l'inventaire de ce que `TownSeason` lit de ces classes, avec la forme que chaque membre a dans son
 * fichier, et celui des clés de lumière qu'elle ne reprend pas, avec leur raison : un membre lu qui n'est pas déclaré, une
 * déclaration que le bourg ne lit plus, ou une forme qui a changé dans son fichier échoue en nommant le membre. Elle tient
 * aussi les clés de matière de l'herbe du bourg, toutes passées à la saison, et les seuils de la neige, égaux à ceux de
 * l'appoint d'hiver du plan.
 *
 * Le code fait foi des deux côtés : un membre lu se déclare ici, une forme changée dans production/map se reporte d'abord
 * dans `TownSeason`, éprouvé par `Season`, puis ici.
 *
 * Aucune écriture, aucune base ouverte : elle ne lit que des fichiers.
 *
 * Lancement : dev/test package=town file=SeasonContractSentinel
 */
class SeasonContractSentinelTest extends \Test {

	const string SCENE = 'production/map/static/js/scene.js';

	/**
	 * Ce que `TownSeason` lit, par le chemin qu'il y écrit : la classe qui le porte, sa forme (une signature de méthode, une
	 * clé de l'objet que rend `read()`, ou une clé d'une table statique de la classe, cherchée dans cette table), et ce que le
	 * bourg en fait.
	 */
	const array CONTRACT = [
		'new' => ['MapSceneSeason', 'constructor(THREE)', "les tables de l'année, montées une fois par bourg"],
		'season.at' => ['MapSceneSeason', 'at(date)', "la lumière du jour montré, arrivée de l'hiver comprise"],
		'season.read' => ['MapSceneSeason', 'read(m)', "la lumière du 1er juillet, à laquelle l'herbe et les chemins du bourg se rapportent"],
		'MapScene.smooth' => ['MapScene', 'static smooth(a, b, x)', "la neige qui commence et finit sans saut, et le soir qui tombe sur le dernier jour"],
		'light.grass' => ['MapSceneSeason', 'grass: ', "la teinte de l'herbe, sur ses deux matières"],
		'light.sky' => ['MapSceneSeason', 'sky: ', "la teinte du ciel et de la brume, telle quelle"],
		'light.sun' => ['MapSceneSeason', 'sun: ', "la couleur du soleil, telle quelle"],
		'light.force' => ['MapSceneSeason', 'force: ', "la force du soleil, telle quelle"],
		'light.fill' => ['MapSceneSeason', 'fill: ', "la force de l'appoint du ciel, telle quelle"],
		'light.offset' => ['MapSceneSeason', 'offset: ', "la place du soleil autour de sa cible, d'où partent les ombres"],
		'light.path' => ['MapSceneSeason', 'path: ', "la teinte de la terre et des chemins du bourg, et celle du chemin du décor"],
	];

	/**
	 * Les clés que rend `MapSceneSeason` et que `TownSeason` ne lit pas, avec leur raison.
	 */
	const array NOT_TAKEN = [
		'light.height' => ['MapSceneSeason', 'height: ', "portée par `offset`, dont elle fait la hauteur"],
	];

	const string SEASON = 'accounting/town/static/js/townSeason.js';

	const string TOWN = 'accounting/town/static/js/town.js';

	const string MODELS = 'accounting/town/static/model/models.json';

	/**
	 * Les clés de matière sous lesquelles le bourg dessine son herbe, avec l'expression que `TownScene.draw()` passe à
	 * `TownSeason` pour chacune : le cache `material()` de town.js range une matière par chaîne de couleur, donc une herbe
	 * nommée d'une autre façon est une autre matière, que la saison ne teinterait pas.
	 */
	const array GRASSES = [
		'#8fbf72' => ['material(TownScene.GRASS)', "la prairie, sous le bourg et sous le champ (`TownScene.GRASS`)"],
	];

	/**
	 * Les clés de matière sous lesquelles le bourg dessine sa terre et ses chemins, avec l'expression que `TownScene.draw()` passe
	 * à `TownSeason`, comme `GRASSES`. Les parties des modèles cuits à la même couleur ont une autre clé (sans `#`) et gardent
	 * leur teinte : dans la maquette, seule la matière de la route (`matRoute`) change avec la saison.
	 */
	const array PATHS = [
		'#dccfae' => ['material(TownScene.PATH)', "la terre du bourg, les chemins du champ et le socle d'un lieu sans modèle (`TownScene.PATH`)"],
	];

	/**
	 * Les modèles dont le bourg ne monte pas la partie d'herbe, avec la forme qui la retire : la prairie la remplace, et une
	 * herbe jamais dessinée n'a pas à être teinte.
	 */
	const array GRASS_DROPPED = [
		'champ' => ['accounting/town/static/js/townField.js', ".filter(part => '#'+ part.color !== TownScene.GRASS)", "l'herbe de l'ilot du champ dessiné (`TownField.getDrawnParts()`)"],
	];

	/**
	 * Les seuils de la neige de `TownSeason`, et la forme sous laquelle `MapSceneSeason.read()` écrit les mêmes pour l'appoint
	 * d'hiver : la neige et la lumière d'hiver arrivent ensemble.
	 */
	const array SNOW = [
		'SNOW_END' => 'MapScene.smooth(%s, %s, m)',
		'SNOW_START' => 'MapScene.smooth(%s, %s, m)',
	];

	/**
	 * @return string[] les chemins que `TownSeason` lit de production/map
	 */
	private function getRead(): array {

		$source = file_get_contents(LIME_DIRECTORY.'/'.self::SEASON);

		$read = [];

		if(str_contains($source, 'new MapSceneSeason(')) {
			$read[] = 'new';
		}

		preg_match_all('/this\.season\.(\w+)\(/', $source, $matches);

		foreach($matches[1] as $method) {
			$read[] = 'season.'.$method;
		}

		preg_match_all('/\bMapScene\.(\w+)\(/', $source, $matches);

		foreach($matches[1] as $method) {
			$read[] = 'MapScene.'.$method;
		}

		// Une clé d'une table statique, que le premier segment en majuscules distingue d'une méthode
		preg_match_all('/\bMapScene\.([A-Z]\w*\.\w+)/', $source, $matches);

		foreach($matches[1] as $key) {
			$read[] = 'MapScene.'.$key;
		}

		// Les clés de la lumière, lues sur ce que rendent `at()` et `read()` : par leur nom, ou par celui que `tint()` reçoit
		preg_match_all('/\b(?:light|reference)\.(\w+)/', $source, $matches);

		foreach($matches[1] as $key) {
			$read[] = 'light.'.$key;
		}

		preg_match_all('/\btint\([^;]*?\'(\w+)\'\)/', $source, $matches);

		foreach($matches[1] as $key) {
			$read[] = 'light.'.$key;
		}

		$read = array_unique($read);
		sort($read);

		return $read;

	}

	/**
	 * Le corps de la classe `$class` du fichier de la scène, de sa ligne `class` à la suivante.
	 */
	private function getClass(string $class): ?string {

		$source = file_get_contents(LIME_DIRECTORY.'/'.self::SCENE);

		if(preg_match('/^class '.$class.'\b.*?(?=^class |\z)/ms', $source, $match) !== 1) {
			return NULL;
		}

		return $match[0];

	}

	/**
	 * Les entrées de `$declaration` dont la forme n'est plus dans leur classe : une méthode par sa signature, une clé par son
	 * nom dans un objet que rend ou que porte la classe, en tête de ligne ou après une accolade ou une virgule. La forme d'une
	 * clé finit par deux-points et une espace, celle d'une méthode par sa parenthèse.
	 */
	private function getChanged(array $declaration): array {

		$changed = [];

		foreach($declaration as $path => [$class, $form]) {

			$body = $this->getClass($class);

			if($body === NULL) {
				$changed[] = $path.' (classe '.$class.' absente de '.self::SCENE.')';
				continue;
			}

			// Une clé d'une table statique se cherche dans le corps de cette table : la même clé ailleurs dans la classe ne dit pas
			// que la table lue existe encore
			if(preg_match('/^\w+\.([A-Z]\w*)\.\w+$/', $path, $table) === 1) {
				$body = (preg_match('/^\tstatic '.$table[1].' = \{$.*?^\t\};$/ms', $body, $match) === 1) ? $match[0] : '';
			}

			$found = str_ends_with($form, ': ') ?
				(preg_match('/(?:^\t+|[{,] )'.preg_quote($form, '/').'/m', $body) === 1) :
				(preg_match('/^\t'.preg_quote($form, '/').' \{$/m', $body) === 1);

			if($found === FALSE) {
				$changed[] = $path.' ('.$class.'::'.trim($form).' introuvable dans '.self::SCENE.')';
			}

		}

		return $changed;

	}

	public function testEveryMemberReadIsDeclared(): void {

		$read = $this->getRead();
		$declared = array_keys(self::CONTRACT);

		$this->assertEquals([], array_values(array_diff($read, $declared)), 'membres de production/map que TownSeason lit sans les déclarer dans SeasonContractSentinel::CONTRACT, avec leur classe, leur forme et ce que le bourg en fait : '.implode(', ', array_diff($read, $declared)));
		$this->assertEquals([], array_values(array_diff($declared, $read)), 'déclarations que TownSeason ne lit plus, à retirer de SeasonContractSentinel::CONTRACT, ou à passer dans NOT_TAKEN avec leur raison si c\'est une clé de lumière : '.implode(', ', array_diff($declared, $read)));

	}

	public function testKeysNotTakenAreNotRead(): void {

		$read = array_intersect($this->getRead(), array_keys(self::NOT_TAKEN));

		$this->assertEquals([], array_values($read), 'clés de lumière que TownSeason lit alors que SeasonContractSentinel::NOT_TAKEN les dit non reprises : les passer dans CONTRACT, avec ce que le bourg en fait, et les retirer de NOT_TAKEN : '.implode(', ', $read));

	}

	public function testEveryMemberKeepsItsForm(): void {

		$changed = $this->getChanged(self::CONTRACT);

		$this->assertEquals([], $changed, 'membres de production/map dont la forme a changé : reporter le changement dans TownSeason, l\'éprouver par Season, puis corriger la forme dans SeasonContractSentinel::CONTRACT : '.implode(', ', $changed));

		$stale = $this->getChanged(self::NOT_TAKEN);

		$this->assertEquals([], $stale, 'clés de lumière que MapSceneSeason ne rend plus, à retirer de SeasonContractSentinel::NOT_TAKEN : '.implode(', ', $stale));

	}

	public function testEveryGrassIsTinted(): void {

		$town = file_get_contents(LIME_DIRECTORY.'/'.self::TOWN);

		if($this->assertTrue(preg_match('/static GRASS = \'#([0-9a-f]{6})\';/', $town, $match) === 1, 'TownScene.GRASS introuvable dans '.self::TOWN) === FALSE) {
			return;
		}

		$grass = $match[1];

		// Les clés de l'herbe : celle du plateau, et la couleur de chaque partie d'herbe des modèles du bourg
		$found = ['#'.$grass];

		$models = json_decode(file_get_contents(LIME_DIRECTORY.'/'.self::MODELS), TRUE)['models'];

		foreach($models as $name => $model) {

			if(isset(self::GRASS_DROPPED[$name])) {

				[$file, $form] = self::GRASS_DROPPED[$name];

				$this->assertTrue(str_contains(file_get_contents(LIME_DIRECTORY.'/'.$file), $form), 'le modèle '.$name.' ne retire plus son herbe par « '.$form.' » dans '.$file.' : la déclarer dans SeasonContractSentinel::GRASSES et la passer à TownSeason, ou retirer '.$name.' de GRASS_DROPPED');
				continue;

			}

			foreach($model['parts'] as $part) {
				if(strtolower(ltrim($part['color'], '#')) === $grass) {
					$found[] = $part['color'];
				}
			}
		}

		$found = array_values(array_unique($found));
		$declared = array_keys(self::GRASSES);

		$this->assertEquals([], array_values(array_diff($found, $declared)), 'clés de matière de l\'herbe du bourg que SeasonContractSentinel::GRASSES ne déclare pas : les passer à TownSeason dans TownScene.draw(), puis les déclarer avec leur expression : '.implode(', ', array_diff($found, $declared)));
		$this->assertEquals([], array_values(array_diff($declared, $found)), 'clés de matière de l\'herbe que plus rien ne dessine, à retirer de TownScene.draw() puis de SeasonContractSentinel::GRASSES : '.implode(', ', array_diff($declared, $found)));

		$passed = (preg_match('/new TownSeason\(.*?grasses: \[(.*?)\], /', $town, $match) === 1) ? $match[1] : '';
		$missing = array_filter(array_column(self::GRASSES, 0), fn($expression) => str_contains($passed, $expression) === FALSE);

		$this->assertEquals([], array_values($missing), 'herbes déclarées dans SeasonContractSentinel::GRASSES que TownScene.draw() ne passe pas à TownSeason, qui ne les teinte donc pas : '.implode(', ', $missing));

	}

	public function testEveryPathIsTinted(): void {

		$town = file_get_contents(LIME_DIRECTORY.'/'.self::TOWN);

		$declared = (preg_match('/static PATH = \'(#[0-9a-f]{6})\';/', $town, $match) === 1) ? [$match[1]] : [];

		$this->assertEquals(array_keys(self::PATHS), $declared, 'TownScene.PATH n\'est plus la clé que SeasonContractSentinel::PATHS déclare : passer la nouvelle matière à TownSeason dans TownScene.draw(), puis la déclarer');

		$passed = (preg_match('/new TownSeason\(.*?paths: \[(.*?)\], /', $town, $match) === 1) ? $match[1] : '';
		$missing = array_filter(array_column(self::PATHS, 0), fn($expression) => str_contains($passed, $expression) === FALSE);

		$this->assertEquals([], array_values($missing), 'chemins déclarés dans SeasonContractSentinel::PATHS que TownScene.draw() ne passe pas à TownSeason, qui ne les teinte donc pas : '.implode(', ', $missing));

	}

	public function testSnowFollowsWinterLight(): void {

		$season = file_get_contents(LIME_DIRECTORY.'/'.self::SEASON);
		$read = $this->getClass('MapSceneSeason');

		$changed = [];

		foreach(self::SNOW as $constant => $form) {

			if(preg_match('/static '.$constant.' = \[([0-9.]+), ([0-9.]+)\];/', $season, $match) !== 1) {
				$changed[] = $constant.' (introuvable dans '.self::SEASON.')';
				continue;
			}

			$expected = sprintf($form, $match[1], $match[2]);

			if(str_contains($read ?? '', $expected) === FALSE) {
				$changed[] = $constant.' ('.$expected.' introuvable dans MapSceneSeason)';
			}

		}

		$this->assertEquals([], $changed, 'seuils de la neige du bourg qui ne sont plus ceux de l\'appoint d\'hiver de MapSceneSeason.read() : reporter dans TownSeason les seuils de production/map, ou, si l\'écart est voulu, retirer la constante de SeasonContractSentinel::SNOW avec sa raison : '.implode(', ', $changed));

	}

}
?>
