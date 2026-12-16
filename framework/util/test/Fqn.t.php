<?php
namespace util;

/**
 * `toFqn()` en PHP et `String.prototype.toFqn` dans `lime.js` fabriquent la même adresse d'un même texte : le
 * formulaire de création d'une boutique ou d'une page la propose en JS, la recherche de produits d'une vente
 * compare une saisie passée en JS à un nom passé en PHP (`data-name`, `Item.u.php`). Une ligature, que la
 * décomposition NFD du navigateur ne sépare pas, est translittérée à part : « Œufs » donnait « ufs » côté JS.
 */
class FqnTest extends \Test {

	const CASES = [
		'Œuvre' => 'oeuvre',
		'cœur' => 'coeur',
		'Ægis' => 'aegis',
		'nævus' => 'naevus',
		'Pomme de terre' => 'pomme-de-terre',
	];

	public function testLigature() {

		$js = $this->runJs(array_keys(self::CASES));

		foreach(self::CASES as $text => $expected) {
			$this->assertEquals($expected, toFqn($text), 'PHP, « '.$text.' »');
			$this->assertEquals($expected, $js[$text], 'JS, « '.$text.' »');
		}

	}

	/**
	 * Joue `String.prototype.toFqn`, extraite de `lime.js`, sur chaque texte sous node. Le script part par l'entrée
	 * standard, la commande ne se compose que de littéraux (`ShellCommandSentinel`). Quand la fonction est introuvable
	 * ou que node ne rend rien, l'échec est déjà dit : chaque texte rend alors NULL, et les assertions du test
	 * échouent sur sa valeur au lieu de lever sur une clé absente.
	 */
	private function runJs(array $texts): array {

		$source = file_get_contents(__DIR__.'/../static/js/lime.js');

		$start = strpos($source, "\nString.prototype.toFqn = function() {");
		$end = ($start === FALSE) ? FALSE : strpos($source, "\n}\n", $start);

		if($this->assertDecorPresent($start !== FALSE and $end !== FALSE, 'lime.js déclare String.prototype.toFqn') === FALSE) {
			return array_fill_keys($texts, NULL);
		}

		$script = '
			const vm = require("vm");
			const context = vm.createContext({texts: '.json_encode($texts).'});
			vm.runInContext('.json_encode(substr($source, $start, $end - $start + 2)).', context);
			process.stdout.write(JSON.stringify(vm.runInContext("Object.fromEntries(texts.map(text => [text, text.toFqn()]))", context)));
		';

		return $this->evalNode($script) ?? array_fill_keys($texts, NULL);

	}

}
?>
