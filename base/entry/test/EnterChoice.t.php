<?php
namespace entry;

/**
 * Entrée sans rien sous le curseur ne prend qu'un choix unique (HN-B107) : devant plusieurs, elle dit
 * « Plusieurs choix possibles », devant des noms proches seuls, pourquoi elle ne fait rien. Échap devant une
 * saisie en cours prévient au premier appui, et seul le second ferme.
 *
 * omnibox.js et entry.js tournent ensemble dans node, sur un champ factice qui ne porte que ce que `enter()`,
 * `say()`, `close()` et les écouteurs du champ touchent : c'est leur code qui s'exécute, et non une relecture du
 * source. `pick()` et `render()` sont remplacés par un relevé, ce sont les deux gestes que la règle décide : ce que
 * `pick()` efface et la liste que `render()` garde ouverte pour la phrase se constatent dans Chrome.
 *
 * Lancement : dev/test package=entry file=EnterChoice
 */
class EnterChoiceTest extends \Test {

	public function testSingleChoiceIsTaken(): void {

		$result = $this->play(['choices' => ['plant:1']], 'UtilOmnibox.enter(box);');

		$this->assertEquals(['plant:1'], $result['picked'], 'un choix unique se prend à Entrée');
		$this->assertEquals(NULL, $result['said'], 'sans rien dire');

	}

	public function testSeveralChoicesAreSaid(): void {

		$result = $this->play(['choices' => ['plant:1', 'plant:2']], 'UtilOmnibox.enter(box);');

		$this->assertEquals([], $result['picked'], 'devant plusieurs choix, Entrée ne prend pas le premier');
		$this->assertEquals('several', $result['said'], 'elle dit qu\'il y a plusieurs choix');

	}

	public function testCursorIsTakenAmongSeveral(): void {

		$result = $this->play(['choices' => ['plant:1', 'plant:2'], 'cursor' => 'plant:2'], 'UtilOmnibox.enter(box);');

		$this->assertEquals(['plant:2'], $result['picked'], 'un choix visé au clavier se prend, même parmi plusieurs');
		$this->assertEquals(NULL, $result['said'], 'sans rien dire');

	}

	public function testCloseNamesAloneAreSaid(): void {

		$result = $this->play(['explicit' => ['Noms proches']], 'UtilOmnibox.enter(box);');

		$this->assertEquals([], $result['picked'], 'un nom proche ne se prend jamais à Entrée');
		$this->assertEquals('close', $result['said'], 'elle dit pourquoi elle ne prend rien');

	}

	public function testOtherExplicitChoicesStaySilent(): void {

		$result = $this->play(['explicit' => ['Unité']], 'UtilOmnibox.enter(box);');

		$this->assertEquals([], $result['picked'], 'rien à prendre');
		$this->assertEquals(NULL, $result['said'], 'une puce explicite qui n\'est pas un nom proche ne fait rien dire');

	}

	/**
	 * Ce que `enter()` écarte du premier choix, chaque fois devant la seule ligne de la liste : rien n'est pris, quand
	 * `testSingleChoiceIsTaken` prend la même ligne sans sa marque. Devant un choix ordinaire, une pastille, une valeur
	 * retenue ou une puce explicite ne compte pas, et c'est lui qui est pris.
	 */
	public function testEnterSkipsWhatTheListDoesNotOffer(): void {

		foreach([
			'chips' => 'une pastille ne se prend pas à Entrée',
			'hidden' => 'une ligne cachée ne se prend pas à Entrée',
			'selected' => 'une valeur retenue ne se prend pas à Entrée, son geste la retirerait',
			'explicit' => 'une puce qui ne se prend qu\'au clic ou à la flèche ne se prend pas à Entrée'
		] as $kind => $message) {

			$result = $this->play([$kind => ['plant:1']], 'UtilOmnibox.enter(box);');
			$this->assertEquals([], $result['picked'], $message);

		}

		// Une ligne cachée compte encore parmi les choix d'entry.js, qui dit alors qu'il y en a plusieurs : une pastille,
		// une valeur retenue et une puce explicite laissent prendre le choix qui les suit.
		foreach([
			'chips' => 'la pastille écartée, Entrée prend le choix ordinaire qui la suit',
			'selected' => 'la valeur retenue écartée, Entrée prend le choix ordinaire qui la suit',
			'explicit' => 'la puce explicite écartée, Entrée prend le choix ordinaire qui la suit'
		] as $kind => $message) {

			$result = $this->play([$kind => ['plant:9'], 'choices' => ['plant:1']], 'UtilOmnibox.enter(box);');
			$this->assertEquals(['plant:1'], $result['picked'], $message);

		}

		$result = $this->play(['selected' => ['plant:9'], 'choices' => ['plant:1', 'plant:2']], 'UtilOmnibox.enter(box);');
		$this->assertEquals('several', $result['said'], 'la valeur retenue écartée, deux choix restent, Entrée dit qu\'il y en a plusieurs');

		$result = $this->play(['hidden' => ['plant:9'], 'choices' => ['plant:1']], 'UtilOmnibox.enter(box);');
		$this->assertEquals('several', $result['said'], 'un choix replié derrière « Voir les N autres » reste possible, Entrée dit qu\'il y en a plusieurs');

		$result = $this->play(['hidden' => ['plant:9'], 'choices' => ['plant:1', 'plant:2'], 'cursor' => 'plant:9'], 'UtilOmnibox.enter(box);');
		$this->assertEquals([], $result['picked'], 'une ligne cachée n\'est jamais sous le curseur');

	}

	public function testSaidIsDroppedWhenTheListCloses(): void {

		$result = $this->play(['choices' => ['plant:1', 'plant:2']], 'UtilOmnibox.enter(box); UtilOmnibox.close(box);');

		$this->assertEquals(NULL, $result['said'], 'la phrase répondait à la liste ouverte, elle ne revient pas à la réouverture');

	}

	public function testAnswerToTheInputOutlivesTheList(): void {

		$result = $this->play(['value' => 'zzz'], 'UtilOmnibox.say(box, "Rien", true); UtilOmnibox.close(box);');

		$this->assertEquals('Rien', $result['said'], 'la liste rouverte sur le même texte n\'est pas relue, elle n\'aurait plus rien à dire');

	}

	public function testEscapeWarnsBeforeClosingADraft(): void {

		$result = $this->play(['tokens' => ['intention', 'plant']], 'escape(); escape();');

		$this->assertEquals([TRUE, FALSE], $result['prevented'], 'le premier Échap est retenu, le second laisse fermer');
		$this->assertEquals('escape', $result['said'], 'le premier prévient');
		$this->assertEquals([], $result['closed'], 'hors plein écran, la fermeture reste celle de la page');

	}

	public function testEscapeWarnsAgainOnceTheWarningIsGone(): void {

		$result = $this->play(['tokens' => ['intention', 'plant']], 'escape(); UtilOmnibox.close(box); escape();');
		$this->assertEquals([TRUE, TRUE], $result['prevented'], 'la liste fermée entre deux Échap, l\'avertissement n\'est plus à l\'écran : le suivant avertit de nouveau');

		$result = $this->play(['tokens' => ['intention', 'plant']], 'escape(); input.value = "2 kg"; escape();');
		$this->assertEquals([TRUE, TRUE], $result['prevented'], 'une saisie changée entre deux Échap fait de même, quel que soit le chemin');

		$result = $this->play(['tokens' => ['intention', 'plant']], 'escape(); tokens.pop(); escape();');
		$this->assertEquals([TRUE, FALSE], $result['prevented'], 'un jeton retiré fait tomber la phrase, et sans saisie en cours Échap ferme');
		$this->assertEquals(NULL, $result['said'], 'la phrase ne reste pas au-dessus d\'un champ qui ne la justifie plus');

	}

	public function testEscapeClosesOnlyOnItsOwnWarning(): void {

		$result = $this->play(['choices' => ['plant:1', 'plant:2'], 'tokens' => ['intention', 'plant']], 'UtilOmnibox.enter(box); escape(); escape();');

		$this->assertEquals([TRUE, FALSE], $result['prevented'], '« Plusieurs choix possibles » à l\'écran, Échap avertit d\'abord, puis ferme');

	}

	public function testSaidIsDroppedWhenATokenChangesValue(): void {

		$result = $this->play(['tokens' => ['intention', 'plant']], 'escape(); tokens[1].dataset.value = "plant:9"; escape();');

		$this->assertEquals([TRUE, TRUE], $result['prevented'], 'un jeton du même groupe qui change de valeur change la saisie, l\'avertissement est à redire');

	}

	public function testEscapeAfterAnArrowCloses(): void {

		$result = $this->play(['tokens' => ['intention', 'plant']], 'escape(); key("ArrowDown"); escape();');

		$this->assertEquals([TRUE, FALSE], $result['prevented'], 'l\'avertissement encore à l\'écran, le second Échap ferme comme il le dit');

	}

	public function testSaidIsDroppedWhenThePhraseChanges(): void {

		$result = $this->play(['choices' => ['plant:1', 'plant:2'], 'value' => 'to'], 'UtilOmnibox.enter(box); input.value = "tom"; UtilOmnibox.getSaid(box);');

		$this->assertEquals(NULL, $result['said'], '« Plusieurs choix possibles » parlait de l\'ancienne frappe');

	}

	public function testEscapeClosesFullscreenOnSecondPress(): void {

		$result = $this->play(['tokens' => ['intention', 'plant'], 'fullscreen' => TRUE], 'escape(); escape();');

		$this->assertEquals([TRUE, TRUE], $result['prevented'], 'en plein écran, le second Échap est pris par le champ');
		$this->assertEquals(['dismiss', 'closeFullscreen'], $result['closed'], 'pour fermer d\'un coup la liste et le plein écran');

	}

	public function testEscapeWithoutDraftCloses(): void {

		$result = $this->play(['tokens' => ['intention', 'date', 'day', 'week'], 'value' => 'tom'], 'escape();');

		$this->assertEquals([FALSE], $result['prevented'], 'le verbe, le jour et une frappe qui ne nomme rien ne retiennent pas Échap');
		$this->assertEquals(NULL, $result['said'], 'rien à dire');

	}

	public function testEscapeWithNamedObjectWarns(): void {

		$result = $this->play(['tokens' => ['intention'], 'value' => 'tomate 2 kg', 'object' => TRUE], 'escape();');

		$this->assertEquals([TRUE], $result['prevented'], 'une frappe qui nomme un objet est une saisie en cours');

	}

	/**
	 * Un champ du « + » dont la liste montre `choices` (valeurs des choix ordinaires) et `explicit` (familles des
	 * choix qui ne se prennent qu'au clic), avec `cursor` sous le curseur, `tokens` (groupes des jetons posés),
	 * `value` dans la frappe, `object` pour une lecture qui nomme son objet, et `fullscreen`, puis `$gestures`.
	 * Devant les choix ordinaires, la liste peut aussi montrer `chips` (valeurs d'une famille en pastilles),
	 * `hidden` (valeurs cachées, `hide`) et `selected` (valeurs retenues, `is-selected`).
	 */
	private function play(array $field, string $gestures): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const field = '.json_encode($field + ['choices' => [], 'explicit' => [], 'cursor' => NULL, 'tokens' => [], 'value' => '', 'object' => FALSE, 'fullscreen' => FALSE, 'chips' => [], 'hidden' => [], 'selected' => []]).';

			const delegates = {};
			const keydowns = [];

			const document = {
				addEventListener: () => {},
				delegateEventListener: (type, selector, listener) => delegates[type +" "+ selector] = listener
			};

			const window = {
				addEventListener: (type, listener, capture) => {
					if(type === "keydown" && capture === true) {
						keydowns.push(listener);
					}
				},
				visualViewport: {addEventListener: () => {}}
			};

			class Element {
			}

			class CustomEvent {

				constructor(type, init) {
					this.type = type;
					this.detail = init.detail;
					this.cancelable = init.cancelable;
					this.defaultPrevented = false;
				}

				preventDefault() {
					this.defaultPrevented = (this.cancelable === true);
				}

			}

			// Chaque ligne porte ce que les sélecteurs de enter() et de entry.js lisent dans le DOM : ses classes, son
			// attribut data-explicit et la famille qui la contient.
			const classList = names => ({contains: name => names.includes(name)});

			const family = {
				chips: {classList: classList(["util-omnibox-family", "util-omnibox-family-chips"])},
				list: {classList: classList(["util-omnibox-family"])}
			};

			const item = (value, group, options = {}) => {

				const names = ["util-omnibox-item", ...(options.classes ?? [])];

				// Le curseur ne se pose jamais sur une ligne cachée (`render()`, `move()` dans omnibox.js).
				if(value !== "" && value === field.cursor && names.includes("hide") === false) {
					names.push("is-cursor");
				}

				const dataset = {value: value, group: group};

				if(options.explicit === true) {
					dataset.explicit = "";
				}

				return {dataset: dataset, classList: classList(names), family: options.family ?? family.list};

			};

			const items = [
				...field.chips.map(value => item(value, "Mois", {family: family.chips})),
				...field.explicit.map(group => item("", group, {explicit: true})),
				...field.hidden.map(value => item(value, "Espèce", {classes: ["hide"]})),
				...field.selected.map(value => item(value, "Espèce", {classes: ["is-selected"]})),
				...field.choices.map(value => item(value, "Espèce"))
			];

			const is = (one, name) => one.classList.contains(name);
			const inList = one => one.family.classList.contains("util-omnibox-family-chips") === false;
			const isExplicit = one => one.dataset.explicit !== undefined;

			// Ce que chaque sélecteur rendrait sur ces lignes ; un sélecteur absent de la table lève, pour qu\'un
			// changement de omnibox.js ou de entry.js se relise ici au lieu de passer à vide.
			const selectors = {
				":is(.util-omnibox-item, .util-omnibox-action).is-cursor": one => is(one, "is-cursor"),
				".util-omnibox-family:not(.util-omnibox-family-chips) .util-omnibox-item:not(.hide, .is-selected, [data-explicit])": one => inList(one) && is(one, "hide") === false && is(one, "is-selected") === false && isExplicit(one) === false,
				".util-omnibox-family:not(.util-omnibox-family-chips) .util-omnibox-item:not(.util-omnibox-more, .is-selected, [data-explicit])": one => inList(one) && is(one, "util-omnibox-more") === false && is(one, "is-selected") === false && isExplicit(one) === false,
				".util-omnibox-item[data-explicit]": one => isExplicit(one)
			};

			const match = selector => {
				if(selectors[selector] === undefined) {
					throw new Error("sélecteur inattendu : "+ selector);
				}
				return items.filter(selectors[selector]);
			};

			const tokens = field.tokens.map(group => ({dataset: {group: group, value: group}, classList: {contains: () => false}}));
			const input = {value: field.value};

			const box = {
				dataset: {chipsExplicit: ""},
				entrySay: {several: "several", close: "close", escape: "escape", closeGroup: "Noms proches"},
				entry: {object: field.object ? {} : null},
				qs: selector => {
					if(selector === ".util-omnibox-input") {
						return input;
					} else if(selector === ".util-omnibox-list") {
						return null;
					} else if(selector === ":scope > .util-omnibox-aside") {
						// Échap ferme en premier la feuille du panier, absente de ce champ sans place ni ticket.
						return null;
					} else {
						return match(selector)[0] ?? null;
					}
				},
				qsa: selector => {
					if(selector === ".util-omnibox-token") {
						return tokens;
					} else {
						return match(selector);
					}
				},
				dispatchEvent: event => {
					delegates[event.type +" .entry-field"]?.call(box, event);
					return (event.defaultPrevented === false);
				}
			};

			if(field.fullscreen) {
				box.omniboxPlaceholder = {};
			}

			const context = vm.createContext({document: document, window: window, Element: Element, CustomEvent: CustomEvent});

			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/main/main/static/js/omnibox.js').', "utf8"), context);
			vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/base/entry/static/js/entry.js').', "utf8"), context);

			const UtilOmnibox = vm.runInContext("UtilOmnibox", context);

			const picked = [];
			const closed = [];

			UtilOmnibox.pick = (box, item) => picked.push(item.dataset.value);
			UtilOmnibox.render = () => {};
			UtilOmnibox.dismiss = () => closed.push("dismiss");
			UtilOmnibox.closeFullscreen = () => closed.push("closeFullscreen");

			const prevented = [];

			const key = name => {

				const target = new Element();
				target.closest = selector => (selector === "#entry-omnibox") ? box : null;

				const event = {
					key: name,
					target: target,
					defaultPrevented: false,
					preventDefault: () => event.defaultPrevented = true,
					stopImmediatePropagation: () => {}
				};

				keydowns.forEach(listener => listener(event));

				return event.defaultPrevented;

			};

			const escape = () => prevented.push(key("Escape"));

			'.$gestures.'

			process.stdout.write(JSON.stringify({
				picked: picked,
				said: box.omniboxSaid?.text ?? null,
				prevented: prevented,
				closed: closed
			}));
		';

		// Sans résultat, l'échec est déjà dit : les assertions du test échouent ensuite sur des valeurs nulles
		// au lieu de lever sur une clé absente
		return $this->evalNode($script) ?? ['picked' => NULL, 'said' => NULL, 'prevented' => NULL, 'closed' => NULL];

	}

}
?>
