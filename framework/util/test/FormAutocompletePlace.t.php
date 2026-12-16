<?php
namespace util;

/**
 * La place de la liste d'une autocomplétion à la souris (`AutocompleteField.source()`) : sous le champ, ou au-dessus
 * quand elle sortirait du bas de la fenêtre et qu'elle tient au-dessus.
 */
class FormAutocompletePlaceTest extends \Test {

	public function testBelow() {

		$this->assertEquals(1, $this->getTranslateY(top: 400, bottom: 430, height: 200, window: 900), 'une liste qui tient sous le champ comme au-dessus n\'est pas posée dessous');

	}

	public function testAboveNearBottom() {

		$this->assertEquals(-233, $this->getTranslateY(top: 778, bottom: 809, height: 201, window: 900), 'une liste qui sort du bas ne passe pas au-dessus du champ');

	}

	public function testBelowWithoutRoomAbove() {

		$this->assertEquals(1, $this->getTranslateY(top: 150, bottom: 180, height: 201, window: 300), 'une liste qui ne tient pas au-dessus y est posée');

	}

	public function testFullscreenUntouched() {

		$this->assertEquals(1, $this->getTranslateY(top: 778, bottom: 809, height: 201, window: 900, fullscreen: TRUE), 'en plein écran, la liste change de place');

	}

	public function testBelowWhenClippedAbove() {

		$this->assertEquals(1, $this->getTranslateY(top: 778, bottom: 809, height: 201, window: 900, clipTop: 700), 'une liste qui tient dans la fenêtre mais pas sous le haut de son bloc conteneur qui rogne est posée au-dessus');

	}

	public function testAboveWhenClippedInsideContainingBlock() {

		$this->assertEquals(-233, $this->getTranslateY(top: 778, bottom: 809, height: 201, window: 900, innerClipTop: 700), 'un ancêtre qui défile sous le bloc conteneur, qui ne rogne pas la liste, la garde dessous');

	}

	/**
	 * Le décalage vertical que `source()` pose sur la liste, rendue d'abord juste sous le champ. `$clipTop` fait
	 * défiler le bloc conteneur de la liste à partir de ce haut, `$innerClipTop` un parent du champ plus proche que lui.
	 * `form.js` tourne dans un contexte de node, avec le peu de document que `source()` touche.
	 */
	private function getTranslateY(int $top, int $bottom, int $height, int $window, bool $fullscreen = FALSE, ?int $clipTop = NULL, ?int $innerClipTop = NULL): ?int {

		$script = '
			const vm = require("vm");
			const source = require("fs").readFileSync('.json_encode(__DIR__.'/../static/js/form.js').', "utf8");

			const list = {
				style: {},
				scroll: () => {},
				getBoundingClientRect: () => ({top: '.$bottom.', left: 0, width: 300, height: '.$height.'})
			};

			const dropdown = {
				innerHTML: "",
				qs: (selector, callback) => (selector === "ul.autocomplete-list") ? callback(list) : null,
				qsa: () => null,
				offsetParent: '.($clipTop === NULL ? '{overflowY: "visible", parentElement: null}' : '{overflowY: "auto", clientTop: 0, parentElement: null, getBoundingClientRect: () => ({top: '.$clipTop.'})}').'
			};

			const input = {
				id: "field",
				value: "a",
				dataset: {},
				parentElement: '.($innerClipTop === NULL ? 'null' : '{overflowY: "auto", clientTop: 0, parentElement: null, getBoundingClientRect: () => ({top: '.$innerClipTop.'})}').',
				closest: () => null,
				getBoundingClientRect: () => ({top: '.$top.', bottom: '.$bottom.', left: 0, width: 300, height: '.($bottom - $top).'})
			};

			const context = vm.createContext({
				document: {
					delegateEventListener: () => {},
					addEventListener: () => {},
					body: {matches: () => '.json_encode($fullscreen).'}
				},
				window: {innerHeight: '.$window.', scrollY: 0, getComputedStyle: node => ({overflowY: node.overflowY ?? "visible", position: "static"})},
				Lime: {Escape: {closers: []}}
			});

			vm.runInContext(source + ";globalThis.AutocompleteField = AutocompleteField;", context);

			const field = context.AutocompleteField;
			field.getDropdown = () => dropdown;
			field.source(input, [{value: 1, itemHtml: "Carotte"}]);

			process.stdout.write(JSON.stringify({transform: list.style.transform ?? null}));
		';

		$result = $this->evalNode($script);

		if($result === NULL or preg_match('/translate\([^,]+px, (-?[0-9.]+)px\)/', $result['transform'] ?? '', $match) !== 1) {
			$this->assertTrue(FALSE, 'la liste n\'a pas reçu de décalage : '.json_encode($result));
			return NULL;
		}

		return (int)$match[1];

	}

}
?>
