<?php
namespace dev;

/**
 * L'arbre des catégories de la référence OpenAPI, tel que GitBook le lit par l'extension x-parent :
 * chaque tag déclaré une seule fois, et rangé sous un tag déclaré qui remonte jusqu'à un scope.
 *
 * Un tag déclaré deux fois, ou rangé sous lui-même, vide toute la section Endpoints du site publié,
 * sans erreur nulle part : la spécification reste valide pour GitBook, qui n'affiche plus rien. Le
 * cas vient d'un groupe titré comme sa ressource (`apiLabels()` d'un `Dev.o.php`), et il est arrivé
 * trois fois : « Catalogues » (bc2912880, corrigé par 9a29e7572), « Formations » (corrigé par
 * 2156a5897), puis « Notes » (eab76e2fe), qui a laissé la référence vide douze jours. Le contrôle
 * existait depuis le 17/10 dans un test de comportement, que la porte de /push ne joue pas : il passe
 * ici pour arrêter le push qui pose le titre. Le workflow api-doc-ai refait la même vérification sur
 * l'openapi.json généré, avant de publier.
 *
 * Lancement : dev/test package=dev file=ApiDocTagTreeSentinel
 */
class ApiDocTagTreeSentinelTest extends \Test {

	private array $tags;

	public function init(): void {

		$libModule = new ModuleLib();
		$libModule->load();

		$this->tags = ApiDocLib::buildOpenApiSpec(ApiDocLib::getExposedModules(), $libModule)['tags'];

	}

	public function testEveryTagIsDeclaredOnce(): void {

		$names = array_column($this->tags, 'name');

		$doubles = array_keys(array_filter(array_count_values($names), fn($count) => $count > 1));

		$this->assertEquals([], $doubles, 'tags déclarés plusieurs fois, souvent un groupe titré comme l\'une de ses ressources dans l\'apiLabels() de son Dev.o.php, dont le titre de groupe se distingue (« Catalogues de vente ») : '.implode(', ', $doubles));

	}

	public function testEveryTagReachesAScope(): void {

		$parents = [];

		foreach($this->tags as $tag) {
			$parents[$tag['name']] = $tag['x-parent'] ?? NULL;
		}

		$broken = [];

		foreach(array_keys($parents) as $name) {

			$seen = [];
			$current = $name;

			while($parents[$current] !== NULL) {

				$seen[$current] = TRUE;
				$current = $parents[$current];

				if(array_key_exists($current, $parents) === FALSE) {
					$broken[] = $name.' (parent « '.$current.' » non déclaré)';
					break;
				}

				if(isset($seen[$current])) {
					$broken[] = $name.' (boucle par « '.$current.' »)';
					break;
				}

			}

		}

		$this->assertEquals([], $broken, 'tags dont la chaîne x-parent ne remonte pas à un scope, que GitBook ne range nulle part : '.implode(', ', $broken));

	}

}
?>
