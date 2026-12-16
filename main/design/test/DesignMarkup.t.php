<?php
namespace design;

/**
 * « Le balisage » d'une section de `DesignUi::MARKUP_AS_CALL` montre le corps de la méthode du même nom :
 * une clé sans méthode publique ferait tomber la page entière pour les agents, au premier rendu.
 *
 * Une fiche de `DesignUi::fiches()` à qui manque une rubrique la fait tomber de la même façon, pour
 * tous ses lecteurs : `DesignUi::fiche()` lit chacune sans garde.
 *
 * Lancement : dev/test package=design file=DesignMarkup
 */
class DesignMarkupTest extends \Test {

	/**
	 * Les rubriques obligatoires que lit `DesignUi::fiche()`. La constante suit ces clés : une clé neuve et obligatoire
	 * que `fiche()` lit s'y ajoute, sans quoi aucun test ne voit la fiche qui l'oublie. `title` est facultatif, et
	 * `testCallFichesHaveATitle()` le tient.
	 */
	const FICHE_KEYS = ['class', 'role', 'when', 'not', 'variants', 'markup'];

	/**
	 * Une fiche dont la classe est un appel en code (une parenthèse) porte un `title` en mots, que son h3 et le lien de
	 * « Lequel ? » affichent à la place de l'appel. Un `title` est un texte sans balise.
	 */
	public function testCallFichesHaveATitle(): void {

		foreach(new DesignUi()->fiches() as $section => $fiche) {

			$title = $fiche['title'] ?? NULL;

			if(str_contains($fiche['class'], '(')) {
				$this->assertTrue(is_string($title) and $title !== '', 'la fiche '.$section.' est un appel en code sans title');
			}

			if($title !== NULL) {
				$this->assertEquals($title, strip_tags($title), 'le title de la fiche '.$section.' porte une balise');
			}

		}

	}

	public function testKeysAreSections(): void {

		$this->assertTrue(DesignUi::MARKUP_AS_CALL !== [], 'aucune section ne montre son appel');

		foreach(DesignUi::MARKUP_AS_CALL as $key) {

			$this->assertTrue(method_exists(DesignUi::class, $key), $key.' n\'est pas une méthode de DesignUi');
			$this->assertTrue(new \ReflectionMethod(DesignUi::class, $key)->isPublic(), $key.' n\'est pas une méthode publique de DesignUi');

		}

	}

	/**
	 * Une fiche sans voisin est une fiche incomplète : « Pas pour » dit quel composant prendre à sa
	 * place, et aucune fiche n'en est dispensée.
	 */
	public function testFichesAreComplete(): void {

		$fiches = new DesignUi()->fiches();

		$this->assertTrue($fiches !== [], 'aucune fiche à lire');

		foreach($fiches as $section => $fiche) {

			$missing = array_diff(self::FICHE_KEYS, array_keys($fiche));

			$this->assertEquals([], array_values($missing), 'la fiche '.$section.' n\'a pas '.implode(', ', $missing));

			$neighbours = $fiche['not'] ?? NULL;

			$this->assertTrue(is_array($neighbours) and $neighbours !== [], 'la fiche '.$section.' ne nomme aucun voisin dans not');

			foreach(is_array($neighbours) ? $neighbours : [] as $neighbour) {
				$this->assertTrue(
					is_array($neighbour) and array_keys($neighbour) === [0, 1] and is_string($neighbour[0]) and $neighbour[0] !== '' and is_string($neighbour[1]) and $neighbour[1] !== '',
					'un voisin de la fiche '.$section.' n\'est pas une paire texte, classe'
				);
			}

		}

	}

}
?>
