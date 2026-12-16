<?php
namespace util;

/**
 * Un geste refusé laisse son refus dans le bandeau de la page (`Lime.Alert.showStaticError()`), que la requête suivante
 * du même lien ne retire pas : le lien est son contexte, pas la page. Le geste qui réussit ensuite et recharge la page
 * (`ReloadAction`) retire le bandeau, comme une navigation ; le rechargement d'un panneau le laisse (relevé le 19/11/2026
 * sur « Vente payée » de la caisse, refusée puis acceptée sous le bandeau du refus).
 */
class AjaxReloadAlertTest extends \Test {

	public function testPageReloadHidesTheBanner() {

		$this->assertEquals(['hidden' => 1, 'fetched' => 1], $this->runReload('[false, true, ""]'), 'le rechargement de la page retire le bandeau');

	}

	public function testPageReloadKeepingLayersHidesTheBanner() {

		$this->assertEquals(['hidden' => 1, 'fetched' => 1], $this->runReload('[false, false, ""]'), 'le rechargement de la page sous ses panneaux retire le bandeau');

	}

	public function testLayerReloadKeepsTheBanner() {

		$this->assertEquals(['hidden' => 0, 'fetched' => 1], $this->runReload('[true, false, ""]'), 'le rechargement d\'un panneau laisse le bandeau');

	}

	/**
	 * Charge `ajax.js` sous node et lui fait rendre l'instruction `ajaxReload` que `ReloadAction` envoie, avec `$data`
	 * pour `[layer, purgeLayers, success]`. Rend le nombre de retraits du bandeau et de requêtes de rechargement. Le
	 * script part par l'entrée standard, la commande ne se compose que de littéraux (`ShellCommandSentinel`).
	 */
	private function runReload(string $data): array {

		$script = '
			const vm = require("vm");
			const source = require("fs").readFileSync('.json_encode(__DIR__.'/../static/js/ajax.js').', "utf8");

			const counts = {hidden: 0, fetched: 0};

			const context = vm.createContext({
				window: {addEventListener: () => {}},
				document: {delegateEventListener: () => {}, addEventListener: () => {}, dispatchEvent: () => {}, body: {dataset: {context: "/page"}}},
				location: {href: "/page"},
				CustomEvent: class {},
				HTMLFormElement: class {},
				Headers: Headers,
				qsa: () => [],
				qs: () => null,
				Lime: {
					Alert: {hideStaticErrors: () => { counts.hidden++; }},
					History: {currentTimestamp: 1, saveScroll: () => {}, purgeLayers: () => Promise.resolve()},
					Dropdown: {purge: () => {}},
					Panel: {purge: () => {}}
				}
			});

			vm.runInContext(source + ";globalThis.Ajax = Ajax;", context);

			context.Ajax.Query.prototype.fetch = function() { counts.fetched++; return Promise.resolve(); };

			new context.Ajax.Instruction({__redirect: [["ajaxReload", null, ...'.$data.']], __instructions: []}, "query", null).render();

			setTimeout(() => process.stdout.write(JSON.stringify(counts)), 10);
		';

		return $this->evalNode($script) ?? [];

	}

}
?>
