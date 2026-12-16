<?php
namespace util;

/**
 * `batch-open` sur le body dit qu'une barre de sélection est affichée (`Batch.updateBody()`), et cache au
 * téléphone la barre de structure et l'en-tête. Une action de masse qui recharge la page ou son panneau
 * dans le même contexte (`ReloadAction`, `ReloadLayerAction`) retire la barre sans `navigation.wakeup`,
 * qu'`ajax.js` n'émet que pour un contexte neuf : la classe doit tomber quand même, à la fin de la réponse.
 */
class BatchBodyTest extends \Test {

	public function testAjaxResponseClosesTheBody() {

		$this->assertEquals(['before' => TRUE, 'after' => FALSE], $this->runEvent('ajaxAfterFetch'), 'la réponse qui a retiré la barre retire batch-open');

	}

	public function testWakeupStillClosesTheBody() {

		$this->assertEquals(['before' => TRUE, 'after' => FALSE], $this->runEvent('navigation.wakeup'), 'une navigation retire toujours batch-open');

	}

	/**
	 * Charge `batch.js` sous node, ouvre une barre, la retire du document comme le ferait le contenu rechargé,
	 * puis émet `$event`. Rend l'état de `batch-open` avant et après. Le script part par l'entrée standard,
	 * la commande ne se compose que de littéraux (`ShellCommandSentinel`).
	 */
	private function runEvent(string $event): array {

		$script = '
			const vm = require("vm");
			const source = require("fs").readFileSync('.json_encode(__DIR__.'/../static/js/batch.js').', "utf8");

			const listeners = {};
			const classes = new Set();
			let bar = {};

			const context = vm.createContext({
				document: {
					addEventListener: (name, callback) => { (listeners[name] ??= []).push(callback); },
					body: {classList: {toggle: (name, on) => { on ? classes.add(name) : classes.delete(name); }, contains: (name) => classes.has(name)}}
				},
				qs: (selector) => selector.startsWith(".batch-group-wrapper") ? bar : null,
				qsa: () => []
			});

			vm.runInContext(source + ";globalThis.Batch = Batch;", context);

			context.Batch.updateBody();
			const before = classes.has("batch-open");

			bar = null;
			(listeners['.json_encode($event).'] ?? []).forEach(callback => callback({detail: {}}));

			process.stdout.write(JSON.stringify({before: before, after: classes.has("batch-open")}));
		';

		return $this->evalNode($script) ?? [];

	}

}
?>
