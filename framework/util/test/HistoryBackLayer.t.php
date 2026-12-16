<?php
namespace util;

/**
 * Un panneau rendu seul (ouvert par son adresse) demande un rechargement de la page au retour arrière qui le quitte
 * (`Lime.History.forceRefreshOnBack`, posé par `Lime.Panel.layer()`). Une couche ouverte par-dessus, comme le
 * formulaire d'un commentaire, se ferme elle aussi par un retour arrière (`BackAction`) : ce retour reste sur le
 * panneau, et seule la fermeture de la couche s'y joue, qui recharge le panneau par sa propre requête. Lancés
 * ensemble, le rechargement de la page coupait cette requête, et le bandeau de développement la disait sans réponse
 * JSON (relevé le 13/12/2026 sur une intervention du planning ouverte par son adresse, après un commentaire).
 *
 * `Lime.History` tourne entier dans node, sur un `window`, un `document` et un `Ajax.Navigation` réduits à ce que
 * `window.onpopstate` touche.
 *
 * Lancement : dev/test package=util file=HistoryBackLayer
 */
class HistoryBackLayerTest extends \Test {

	public function testBackClosingALayerKeepsThePage(): void {

		$result = $this->popBack(force: TRUE, layers: 1);

		$this->assertEquals(1, $result['popped'], 'le retour ferme la couche');
		$this->assertEquals(0, $result['reloaded'], 'et ne recharge pas la page qui la porte');
		$this->assertEquals(0, $result['navigated'], 'ni ne la redemande');
		$this->assertEquals(TRUE, $result['force'], 'le retour qui quittera le panneau rechargera encore la page');

	}

	public function testBackLeavingThePanelReloadsThePage(): void {

		$result = $this->popBack(force: TRUE, layers: 0);

		$this->assertEquals(1, $result['reloaded'], 'le retour qui quitte le panneau rendu seul recharge la page');
		$this->assertEquals(0, $result['navigated'], 'sans lancer en même temps une navigation que le rechargement couperait');

	}

	public function testBackWithoutPanelNavigates(): void {

		$result = $this->popBack(force: FALSE, layers: 0);

		$this->assertEquals(0, $result['reloaded'], 'une page ordinaire ne se recharge pas au retour');
		$this->assertEquals(1, $result['navigated'], 'elle se redemande par une navigation');

	}

	/**
	 * Joue un retour arrière sur `Lime.History`, extrait de lime.js, avec `$force` pour `forceRefreshOnBack` et
	 * `$layers` couches ouvertes. Rend le nombre de couches fermées, de rechargements de la page et de navigations, et
	 * la valeur de `forceRefreshOnBack` après le retour.
	 */
	private function popBack(bool $force, int $layers): array {

		$lime = file_get_contents(__DIR__.'/../static/js/lime.js');

		$start = strpos($lime, "\nLime.History = class {");
		$end = ($start === FALSE) ? FALSE : strpos($lime, "\nLime.Instruction = class {", $start);

		if($this->assertTrue($start !== FALSE and $end !== FALSE, 'lime.js déclare Lime.History') === FALSE) {
			return [];
		}

		$history = substr($lime, $start, $end - $start);

		$script = '
			const vm = require("vm");

			const counts = {popped: 0, reloaded: 0, navigated: 0};

			const window = {scrollY: 0, scrollTo: () => {}};
			const context = vm.createContext({
				window: window,
				history: {state: null},
				location: {href: "/ferme/1/planning/intervention/2"},
				document: {title: "", body: {dataset: {}}, location: {reload: () => { counts.reloaded++; }}},
				Ajax: {
					Navigation: class {
						constructor() { this.headers = new Map(); }
						url() { return this; }
						skipHistory() { return this; }
						fetch() { counts.navigated++; return Promise.resolve(); }
					}
				},
				Lime: {}
			});

			vm.runInContext(source + ";globalThis.Lime = Lime;", context);

			const History = context.Lime.History;

			History.init();
			History.popped = true;
			History.currentTimestamp = 2;
			History.forceRefreshOnBack = '.json_encode($force).';

			for(let i = 0; i < '.$layers.'; i++) {
				History.layers.push({id: "layer-" + i, element: {style: {}}, onPop: () => { counts.popped++; }, scrollY: 0, title: "", backReload: null});
			}

			window.onpopstate({state: 1});

			counts.force = History.forceRefreshOnBack;

			setTimeout(() => process.stdout.write(JSON.stringify(counts)), 10);
		';

		return $this->evalNode('const source = '.json_encode('const Lime = {};'.$history).';'.$script) ?? [];

	}

}
?>
