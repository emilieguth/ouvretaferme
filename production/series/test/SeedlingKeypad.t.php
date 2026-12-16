<?php
namespace series;

/**
 * Le pavé du stock de l'Approvisionnement (`SeriesSeedlingKeypad`, seedlingKeypad.js) rend le défilement de la page
 * quand il se referme. Sa réponse réussie recharge la page, qui remplace la feuille sans passer par `close()` : la classe
 * `util-sheet-open` restait sur `body`, et aucune page ne défilait plus jusqu'au rechargement complet. Un refus laisse la
 * feuille ouverte, et la réponse d'une autre requête n'y touche pas.
 *
 * seedlingKeypad.js tourne dans node tel quel, `MainKeypad` doublé. Le test envoie à l'écoute de `ajaxAfterFetch` la
 * réponse de chaque cas, avec son déclencheur, puis relève si `body` porte encore `util-sheet-open`.
 *
 * Lancement : dev/test package=series file=SeedlingKeypad
 */
class SeedlingKeypadTest extends \Test {

	public function testTheResponseOfTheSheetGivesTheScrollBack(): void {

		// [déclencheur de la requête, réponse refusée] => body porte encore util-sheet-open
		$cases = [
			'la réponse de OK, qui recharge la page' => ['form', FALSE, FALSE],
			'le refus de OK' => ['form', TRUE, TRUE],
			'la réponse d\'une autre requête de la page' => ['other', FALSE, TRUE],
			'une navigation' => ['navigation', FALSE, FALSE],
		];

		$results = $this->run(array_values(array_map(fn($case) => array_slice($case, 0, 2), $cases)));

		if($results === NULL) {
			return;
		}

		foreach(array_keys($cases) as $position => $case) {
			$this->assertEquals($cases[$case][2], $results[$position], $case.', la page ne retrouve pas son défilement comme attendu');
		}

	}

	private function run(array $cases): ?array {

		$source = file_get_contents(LIME_DIRECTORY.'/production/series/static/js/seedlingKeypad.js');

		if($this->assertDecorPresent(str_contains($source, 'class SeriesSeedlingKeypad extends MainKeypad'), 'seedlingKeypad.js déclare la classe SeriesSeedlingKeypad') === FALSE) {
			return NULL;
		}

		$script = strtr(self::SCRIPT, [
			'__SOURCE__' => json_encode($source),
			'__CASES__' => json_encode($cases),
		]);

		$results = \scene\NodeTest::run($this, $script, 'ce test éprouve la fermeture du pavé du stock');

		if($this->assertTrue(count($results) === count($cases), 'node rend un résultat par cas') === FALSE) {
			return NULL;
		}

		return $results;

	}

	private const SCRIPT = <<<'JS'
const vm = require('vm');

const listeners = [];
const classes = new Set();

const context = vm.createContext({
	document: {
		addEventListener: (type, listener) => listeners.push([type, listener]),
		body: {classList: {add: name => classes.add(name), remove: name => classes.delete(name)}},
	},
	MainKeypad: class {
		static forgetText() {}
	},
});

vm.runInContext(__SOURCE__ + '\nthis.SeriesSeedlingKeypad = SeriesSeedlingKeypad;', context);

const dispatch = (type, event) => listeners.filter(([name]) => name === type).forEach(([, listener]) => listener(event));

const results = __CASES__.map(([trigger, failed]) => {

	const form = {};
	const other = {};

	// La feuille ouverte : `open()` a posé util-sheet-open
	const sheet = {hidden: false, contains: node => node === form};
	context.SeriesSeedlingKeypad.sheet = sheet;
	classes.add('util-sheet-open');

	if(trigger === 'navigation') {
		dispatch('navigation.wakeup', {});
	} else {
		dispatch('ajaxAfterFetch', {detail: {trigger: (trigger === 'form') ? form : other, failed: failed}});
	}

	const open = classes.has('util-sheet-open');

	classes.clear();
	context.SeriesSeedlingKeypad.sheet = null;

	return open;

});

process.stdout.write(JSON.stringify(results));
JS;

}
?>
