<?php
namespace town;

/**
 * Le champ du bourg (`static/js/townField.js`, `TownField`) monte le champ du plan 3D par `MapSceneField`, puis le plante,
 * l'anime et en lit la place par les objets que celui-ci porte : ses cultures et son décor, puis les bâches qu'il range dans l'abri que `TownField` lui prête. Ce sont des classes
 * de production/map et de base/scene, qui changent pour le plan 3D sans raison de lire le bourg, et un argument déplacé y
 * passe sans erreur au chargement. Cette sentinelle tient l'inventaire de ce que `TownField` lit de ce champ, avec la forme
 * que chaque membre a dans son fichier : un membre lu qui n'est pas déclaré, une déclaration que le bourg ne lit plus, ou
 * une forme qui a changé dans son fichier échoue en nommant le membre.
 *
 * Le code fait foi des deux côtés : un membre lu se déclare ici, une forme changée dans production/map ou base/scene se
 * reporte d'abord dans `TownField`, éprouvé par `Field`, puis ici.
 *
 * Aucune écriture, aucune base ouverte : elle ne lit que des fichiers.
 *
 * Lancement : dev/test package=town file=FieldContractSentinel
 */
class FieldContractSentinelTest extends \Test {

	/**
	 * Ce que `TownField` lit du champ, par le chemin qu'il y écrit : le fichier et la classe qui le portent, la forme du
	 * membre (une signature de méthode, ou l'affectation d'une propriété dans la classe), et ce que le bourg en fait.
	 */
	const array CONTRACT = [
		'new' => ['production/map/static/js/scene.js', 'MapSceneField', 'constructor({ socle, plan, geometry, parent, gradientMap, gradientMapCrops = gradientMap, wind, soil, soilGreenhouse, shelter, arches, spacing, diameterLabel, changed, avatars = null, crew = true, zoneSoil = false, light = false })', "le champ monté sous le repère du plan, à l'écart des pieds et aux variantes réglés par TownField.fit(), sans l'équipe du planning"],
		'dispose' => ['production/map/static/js/scene.js', 'MapSceneField', 'dispose()', "le retrait d'une saison"],
		'pieces' => ['production/map/static/js/scene.js', 'MapSceneField', 'this.pieces =', "la terre des planches, masquée sous le champ dessiné"],
		'crops.render' => ['production/map/static/js/scene.js', 'MapSceneCrops', 'render(date, zone, species, playing, selected = null)', "les cultures au jour montré d'un mois, sans zone ni espèce mise en avant, à l'arrêt"],
		'crops.face' => ['production/map/static/js/scene.js', 'MapSceneCrops', 'face(camera)', "les noms des cultures sans modèle tournés vers la caméra"],
		'decor.season' => ['production/map/static/js/sceneDecor.js', 'MapSceneDecor', 'season(date, path)', "la teinte du décor au jour montré"],
		'decor.glide' => ['production/map/static/js/sceneDecor.js', 'MapSceneDecor', 'glide(days)', "le décor posé sans glissement"],
		'decor.animate' => ['production/map/static/js/sceneDecor.js', 'MapSceneDecor', 'animate(time)', "le décor à chaque image"],
		'held.meshes' => ['production/map/static/js/scene.js', 'MapSceneField', 'held.meshes.push(film);', "les bâches des abris, que le clic embue"],
	];

	const string FIELD = 'accounting/town/static/js/townField.js';

	/**
	 * @return string[] les chemins que `TownField` lit du champ, `<membre>` ou `<objet>.<membre>`
	 */
	private function getRead(): array {

		$source = file_get_contents(LIME_DIRECTORY.'/'.self::FIELD);

		$read = [];

		if(str_contains($source, 'new MapSceneField(')) {
			$read[] = 'new';
		}

		// Les objets du champ, lus par `this.field.<objet>` ou tirés de `this.field` par déstructuration
		$objects = ['crops', 'decor'];

		preg_match_all('/this\.field\??\.(\w+)(?:\??\.(\w+))?/', $source, $matches, PREG_SET_ORDER);

		foreach($matches as $match) {
			$read[] = (in_array($match[1], $objects) and isset($match[2])) ? $match[1].'.'.$match[2] : $match[1];
		}

		preg_match_all('/\{([^}]*)\}\s*=\s*this\.field\b/', $source, $destructured);

		foreach($destructured[1] as $names) {

			foreach(array_map('trim', explode(',', $names)) as $name) {

				$read[] = $name;

				preg_match_all('/(?<![\w.?])'.preg_quote($name, '/').'\.(\w+)/', $source, $members);

				foreach($members[1] as $member) {
					$read[] = $name.'.'.$member;
				}

			}

		}

		// Un objet du champ tenu dans une constante locale (`const decor = this.field.decor`) se lit par elle
		preg_match_all('/const (\w+) = this\.field\??\.('.implode('|', $objects).');/', $source, $aliases, PREG_SET_ORDER);

		foreach($aliases as [, $alias, $object]) {

			preg_match_all('/(?<![\w.?])'.preg_quote($alias, '/').'\.(\w+)/', $source, $members);

			foreach($members[1] as $member) {
				$read[] = $object.'.'.$member;
			}

		}

		// Ce que le champ range dans l'abri que TownField lui prête, `held`, et que TownField relit ensuite
		preg_match_all('/\bheld\.(\w+)/', $source, $held);

		foreach($held[1] as $member) {
			$read[] = 'held.'.$member;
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

		$this->assertEquals([], array_values(array_diff($read, $declared)), 'membres du champ que TownField lit sans les déclarer dans FieldContractSentinel::CONTRACT, avec leur fichier, leur classe et leur forme : '.implode(', ', array_diff($read, $declared)));
		$this->assertEquals([], array_values(array_diff($declared, $read)), 'déclarations que TownField ne lit plus, à retirer de FieldContractSentinel::CONTRACT : '.implode(', ', array_diff($declared, $read)));

	}

	public function testEveryMemberKeepsItsForm(): void {

		$changed = [];

		foreach(self::CONTRACT as $path => [$file, $class, $form]) {

			$body = $this->getClass($file, $class);

			if($body === NULL) {
				$changed[] = $path.' (classe '.$class.' absente de '.$file.')';
				continue;
			}

			$found = (str_starts_with($form, 'this.') or str_starts_with($form, 'held.')) ?
				str_contains($body, $form) :
				(preg_match('/^\t'.preg_quote($form, '/').' \{$/m', $body) === 1);

			if($found === FALSE) {
				$changed[] = $path.' ('.$class.'::'.$form.' introuvable dans '.$file.')';
			}

		}

		$this->assertEquals([], $changed, 'membres du champ dont la forme a changé : reporter le changement dans TownField, l\'éprouver par Field, puis corriger la forme dans FieldContractSentinel::CONTRACT : '.implode(', ', $changed));

	}

}
?>
