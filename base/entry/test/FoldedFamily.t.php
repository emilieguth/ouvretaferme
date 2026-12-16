<?php
namespace entry;

/**
 * Le matériel s'ouvre replié dans le champ (`InterventionIntentionUi::getToolResults()`, HN-B83). Une fois ouvert,
 * il reste déplié jusqu'à ce que le champ reparte de zéro, y compris quand une autre famille relit la phrase
 * (décidé le 2026-11-01) : l'ouvrir vaut d'y toucher, et la famille entre dans `chosen`, que le serveur lit pour ne
 * plus la replier. La réserve d'une famille trop longue, « Voir les N autres », garde son comportement.
 *
 * omnibox.js et entry.js tournent dans node, sur des nœuds factices qui ne portent que ce que `showMore()` et
 * `choose()` touchent : c'est leur code qui s'exécute, et non une relecture du source.
 *
 * Lancement : dev/test package=entry file=FoldedFamily
 */
class FoldedFamilyTest extends \Test {

	public function testUnfoldingAFoldedFamilyIsAnnounced(): void {

		$result = $this->unfold(TRUE);

		$this->assertEquals(['omniboxunfold'], $result['events'], 'la famille repliée par le serveur dit qu\'on l\'a ouverte');
		$this->assertEquals('tool:2', $result['item'], 'par la première entrée qu\'elle montrait');
		$this->assertEquals(0, $result['hidden'], 'et se déplie');

	}

	public function testReserveOfALongFamilyStaysSilent(): void {

		$result = $this->unfold(FALSE);

		$this->assertEquals([], $result['events'], 'la réserve « Voir les N autres » se déplie sans rien dire');
		$this->assertEquals(0, $result['hidden'], 'elle se déplie toujours');

	}

	public function testOpeningTheToolsKeepsThemChosen(): void {

		$result = $this->play('
			box.dataset.suggestionsBody = JSON.stringify({phrase: "Fertilisation carotte", chosen: "method"});
			listeners.omniboxunfold.call(box, {detail: {item: {dataset: {value: "tool:2"}}}});
		');

		$this->assertEquals('method,tool', $result['chosen'], 'le matériel ouvert entre dans les familles touchées');
		$this->assertEquals(['tool:1'], $result['tokens'], 'le matériel retenu passe en jeton, comme à la première puce touchée');

	}

	/**
	 * « Par » ouvert au téléphone (`TimeIntentionUi::getUserResults()`, HN-B151) entre dans les familles touchées, sans
	 * poser de jeton : « Vous » retenu n'en a pas, et une personne retenue a déjà le sien.
	 */
	public function testOpeningTheTeamPosesNoToken(): void {

		$result = $this->play('
			box.dataset.suggestionsBody = JSON.stringify({phrase: "Désherbage carotte 2 h"});
			listeners.omniboxunfold.call(box, {detail: {item: {dataset: {value: "user:12"}}}});
		', ['value' => 'user:', 'label' => 'Vous']);

		$this->assertEquals('user', $result['chosen'], 'l\'équipe ouverte entre dans les familles touchées');
		$this->assertEquals([], $result['tokens'], '« Vous » retenu ne passe pas en jeton');

	}

	/**
	 * Une famille de trois entrées, la première en vue, les deux autres cachées derrière la ligne qui déplie,
	 * repliée par le serveur ou non.
	 */
	private function unfold(bool $folded): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const ignore = {addEventListener: () => {}, delegateEventListener: () => {}};

			const events = [];

			class Item {

				constructor(value, hidden) {
					this.dataset = {value: value};
					this.hidden = hidden;
					this.classList = {
						remove: name => this.hidden = (name === "hide") ? false : this.hidden,
						add: () => {},
						contains: () => false
					};
				}

				scrollIntoView() {
				}

			}

			const items = [new Item("tool:1", false), new Item("tool:2", true), new Item("tool:3", true)];

			const family = {
				qs: () => items.find(item => item.hidden) ?? null,
				qsa: (selector, callback) => items.filter(item => item.hidden).forEach(callback),
				dispatchEvent: event => events.push(event)
			};

			const more = {
				dataset: '.($folded ? '{folded: ""}' : '{}').',
				classList: {contains: () => false},
				closest: () => family,
				remove: () => {}
			};

			class CustomEvent {

				constructor(type, init) {
					this.type = type;
					this.detail = init.detail;
				}

			}

			const context = vm.createContext({document: ignore, window: ignore, CustomEvent: CustomEvent});

			const UtilOmnibox = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/main/main/static/js/omnibox.js').', "utf8") +"\n;UtilOmnibox", context);

			UtilOmnibox.showMore(more);

			process.stdout.write(JSON.stringify({
				events: events.map(event => event.type),
				item: events[0]?.detail.item.dataset.value ?? null,
				hidden: items.filter(item => item.hidden).length
			}));
		';

		// Sans résultat, l'échec est déjà dit : les assertions du test échouent ensuite sur des valeurs nulles
		// au lieu de lever sur une clé absente
		return $this->evalNode($script) ?? ['events' => NULL, 'item' => NULL, 'hidden' => NULL];

	}

	/**
	 * Un champ dont la liste montre une puce retenue, de matériel sans `$selected`, puis `$gestures`.
	 */
	private function play(string $gestures, array $selected = ['value' => 'tool:1', 'label' => 'Fourche-bêche']): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const listeners = {};

			const document = {
				addEventListener: () => {},
				delegateEventListener: (type, selector, listener) => listeners[type] = (selector === ".entry-field") ? listener : listeners[type]
			};

			const tokens = [];

			const selected = {dataset: '.json_encode($selected).'};

			const box = {
				dataset: {},
				qs: () => null,
				qsa: (selector, callback) => (selector === ".util-omnibox-item.is-selected[data-group]") ? [selected].forEach(callback) : null
			};

			const context = vm.createContext({
				document: document,
				window: {addEventListener: () => {}, visualViewport: {addEventListener: () => {}}},
				UtilOmnibox: {
					addToken: (box, group, value) => tokens.push(group +":"+ value)
				}
			});

			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/base/entry/static/js/entry.js').', "utf8"), context);

			'.$gestures.'

			process.stdout.write(JSON.stringify({
				chosen: JSON.parse(box.dataset.suggestionsBody).chosen,
				tokens: tokens
			}));
		';

		// Sans résultat, l'échec est déjà dit : les assertions du test échouent ensuite sur des valeurs nulles
		// au lieu de lever sur une clé absente
		return $this->evalNode($script) ?? ['chosen' => NULL, 'tokens' => NULL];

	}

}
?>
