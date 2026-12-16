<?php
namespace util;

/**
 * `encode()` en PHP et `String.prototype.encode` dans `lime.js` rendent la même chaîne d'un même texte : chacune protège
 * un texte posé dans du HTML, contenu ou attribut. L'apostrophe en fait partie, sans quoi un texte encodé ferme un
 * attribut écrit entre apostrophes. `htmlspecialchars()` l'encode depuis PHP 8.1, la version JS l'oubliait.
 */
class EncodeTest extends \Test {

	const TEXTS = [
		'L\'Atelier',
		'"cité"',
		'<b>gras</b> & co',
		'\' onmouseover=\'x',
		'sans rien à encoder',
	];

	public function testSameAsPhp() {

		$js = $this->runJs(self::TEXTS);

		foreach(self::TEXTS as $text) {
			$this->assertEquals(encode($text), $js[$text], 'JS, « '.$text.' »');
		}

		$this->assertEquals('L&#039;Atelier', $js['L\'Atelier'], 'l\'apostrophe s\'encode');

	}

	/**
	 * Joue `String.prototype.encode`, extraite de `lime.js`, sur chaque texte sous node. Le script part par l'entrée
	 * standard, la commande ne se compose que de littéraux (`ShellCommandSentinel`). Quand la fonction est introuvable
	 * ou que node ne rend rien, l'échec est déjà dit : chaque texte rend alors NULL, et les assertions du test
	 * échouent sur sa valeur au lieu de lever sur une clé absente.
	 */
	private function runJs(array $texts): array {

		$source = file_get_contents(__DIR__.'/../static/js/lime.js');

		$start = strpos($source, "\nString.prototype.encode = function() {");
		$end = ($start === FALSE) ? FALSE : strpos($source, "\n}\n", $start);

		if($this->assertDecorPresent($start !== FALSE and $end !== FALSE, 'lime.js déclare String.prototype.encode') === FALSE) {
			return array_fill_keys($texts, NULL);
		}

		$script = '
			const vm = require("vm");
			const context = vm.createContext({texts: '.json_encode($texts).'});
			vm.runInContext('.json_encode(substr($source, $start, $end - $start + 2)).', context);
			process.stdout.write(JSON.stringify(vm.runInContext("Object.fromEntries(texts.map(text => [text, text.encode()]))", context)));
		';

		return $this->evalNode($script) ?? array_fill_keys($texts, NULL);

	}

}
?>
