<?php
namespace scene;

/**
 * Le lancement de node par les tests qui éprouvent un script hors du navigateur : ceux de ce package,
 * ceux du bourg, et ceux des autres packages qui chargent leur JS sous node.
 *
 * La classe est abstraite pour que l'exécuteur la saute. Son unique méthode est statique, et non
 * héritée d'un parent commun, parce qu'une classe PHP n'a qu'un parent et qu'un test qui lance node
 * peut en avoir besoin d'un autre : `PlacesTest`, `ResultTest` et `SceneTest` du bourg héritent ainsi
 * de `\account\AccountingTest`. L'appelant se passe donc en premier argument, et c'est sur lui que
 * tombent les deux échecs possibles. La classe hérite de `\Test` pour pouvoir appeler
 * `assertTrue()`, protégée, sur cet appelant.
 *
 * Qui lance node par cette aide se retrouve par `git grep -n "NodeTest::run("`.
 */
abstract class NodeTest extends \Test {

	/**
	 * Lance node sur `$script`, passé sur l'entrée standard, et rend ce qu'il écrit en JSON sur la
	 * sortie standard.
	 *
	 * @param string $purpose Ce que le test éprouve, pour le message qui dit que node manque (« ce test éprouve les brouettes du bourg »)
	 * @param array $arguments Les arguments de node, `-` lisant le script sur l'entrée standard
	 * @param array $environment Les variables d'environnement à ajouter à `PATH`, rappelées par le message d'échec
	 */
	public static function run(\Test $test, string $script, string $purpose, array $arguments = ['-'], array $environment = []): array {

		$process = proc_open(['node', ...$arguments], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, NULL, ['PATH' => getenv('PATH')] + $environment);

		if($test->assertTrue(is_resource($process), 'node ne se lance pas ici : '.$purpose.' sous node, l\'installer sur la machine qui lance les tests') === FALSE) {
			return [];
		}

		fwrite($pipes[0], $script);
		fclose($pipes[0]);

		$output = stream_get_contents($pipes[1]);
		$errors = stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		$result = json_decode($output, TRUE);

		$variables = array_map(fn(string $name, string $value) => $name.'='.$value, array_keys($environment), $environment);

		$test->assertTrue(is_array($result), 'node rend son résultat'.($variables === [] ? '' : ' ('.implode(', ', $variables).')').' : '.$output.$errors);

		// Un scalaire JSON n'est pas un résultat : l'échec est déjà compté, l'appelant lit un tableau vide.
		return is_array($result) ? $result : [];

	}

}
?>
