<?php
namespace editor;

/**
 * Ce qu'un brouillon garde avec son texte, et à qui il appartient.
 *
 * Les champs que l'écran nomme (`draftFields`) s'écrivent avec le texte et lui reviennent à la restauration, dans
 * `editorDraftRestore`, sans que le cadriciel les repose : seul l'écran sait s'ils tiennent encore.
 *
 * Les brouillons d'un onglet appartiennent à un compte (`data-draft-owner`). Un éditeur servi pour un autre compte,
 * après une déconnexion ou un « se connecter en tant que », les retire tous avant de restaurer ; une page de l'ancien
 * compte, ressortie du cache par un retour arrière, n'écrit plus ; un éditeur sans compte ne restaure ni n'écrit.
 *
 * editor.js tourne dans node, sur des nœuds factices qui ne portent que ce que `EditorDraft` touche, comme `DraftHold`.
 *
 * Lancement : dev/test package=editor file=DraftContext
 */
class DraftContextTest extends \Test {

	public function testTheNamedFieldsAreWrittenWithTheText(): void {

		$result = $this->play('
			dom["#reply-content"] = editor({draftOwner: "1", draftFields: "answered quoted author"}, "");
			EditorDraft.start("#reply-content", "");
			dom["#reply-content"].innerHTML = "<p>Ma réponse</p>";
			EditorDraft.touch("#reply-content");
			EditorDraft.save("#reply-content");
		');

		$this->assertEquals('<p>Ma réponse</p>', $result['stored']['html'] ?? NULL, 'le texte est écrit');
		$this->assertEquals(['answered' => '12', 'quoted' => '7'], $result['stored']['fields'] ?? NULL, 'avec les champs nommés, sauf une liste de boutons, et aucun champ que l\'écran n\'a pas nommé');

	}

	public function testTheFieldsAreGivenBackToTheScreen(): void {

		$result = $this->play('
			sessionStorage.setItem("editor-draft-owner", "1");
			sessionStorage.setItem("editor-draft:reply-content", JSON.stringify({html: "<p>Ma réponse</p>", fields: {answered: "12", quoted: 7, photos: "3"}, at: 2}));
			dom["#reply-content"] = editor({draftOwner: "1", draftFields: "answered quoted"}, "");
			EditorDraft.start("#reply-content", "");
		');

		$this->assertEquals('<p>Ma réponse</p>', $result['html'], 'le brouillon est restauré');
		$this->assertEquals([['editorDraftRestore', ['fields' => ['answered' => '12']]]], $result['events'], 'l\'écran reçoit les champs qu\'il a nommés, en texte, et rien d\'autre');

	}

	public function testADraftWithoutFieldsGivesNone(): void {

		$result = $this->play('
			sessionStorage.setItem("editor-draft-owner", "1");
			sessionStorage.setItem("editor-draft:reply-content", JSON.stringify({html: "<p>Ma réponse</p>", at: 2}));
			dom["#reply-content"] = editor({draftOwner: "1", draftFields: "answered"}, "");
			EditorDraft.start("#reply-content", "");
		');

		$this->assertEquals([['editorDraftRestore', ['fields' => []]]], $result['events'], 'un brouillon écrit avant les champs rend des champs vides');

	}

	public function testCancelTellsTheScreen(): void {

		$result = $this->play('
			sessionStorage.setItem("editor-draft-owner", "1");
			sessionStorage.setItem("editor-draft:reply-content", JSON.stringify({html: "<p>Ma réponse</p>", at: 2}));
			dom["#reply-content"] = editor({draftOwner: "1"}, "");
			EditorDraft.start("#reply-content", "");
			EditorDraft.cancel("#reply-content");
		');

		$this->assertEquals('editorDraftCancel', $result['events'][1][0] ?? NULL, '« Revenir à la version initiale » le dit à l\'écran');
		$this->assertEquals(NULL, $result['stored'], 'et oublie le brouillon');

	}

	public function testAnotherAccountRemovesTheDraftsBeforeRestoring(): void {

		foreach(['un autre compte' => 'sessionStorage.setItem("editor-draft-owner", "1");', 'aucun compte noté' => ''] as $case => $marker) {

			$result = $this->play('
				'.$marker.'
				sessionStorage.setItem("editor-draft:reply-content", JSON.stringify({html: "<p>Texte du premier compte</p>", at: 2}));
				sessionStorage.setItem("editor-draft:note-content-3", JSON.stringify({html: "<p>Autre texte</p>", at: 1}));
				sessionStorage.setItem("lime-other", "gardé");
				dom["#reply-content"] = editor({draftOwner: "2"}, "");
				EditorDraft.start("#reply-content", "");
			');

			$this->assertEquals([], $result['drafts'], $case.' : toutes les clés de brouillon sont retirées');
			$this->assertEquals('', $result['html'], $case.' : rien n\'est restauré');
			$this->assertEquals(0, $result['bars'], $case.' : aucune barre');
			$this->assertEquals('2', $result['owner'], $case.' : l\'onglet appartient au nouveau compte');
			$this->assertEquals('gardé', $result['other'], $case.' : une clé hors brouillon reste');

		}

	}

	public function testTheSameAccountKeepsItsDrafts(): void {

		$result = $this->play('
			sessionStorage.setItem("editor-draft-owner", "1");
			sessionStorage.setItem("editor-draft:reply-content", JSON.stringify({html: "<p>Ma réponse</p>", at: 2}));
			sessionStorage.setItem("editor-draft:note-content-3", JSON.stringify({html: "<p>Autre texte</p>", at: 1}));
			dom["#reply-content"] = editor({draftOwner: "1"}, "");
			EditorDraft.start("#reply-content", "");
		');

		$this->assertEquals(['editor-draft:note-content-3', 'editor-draft:reply-content'], $result['drafts'], 'les brouillons restent');
		$this->assertEquals('<p>Ma réponse</p>', $result['html'], 'et le sien est restauré');

	}

	/**
	 * Une page du premier compte, ressortie du cache par un retour arrière après que l'onglet est passé au second,
	 * garde son minuteur : elle n'écrit plus.
	 */
	public function testAPageOfAnotherAccountWritesNothing(): void {

		$result = $this->play('
			dom["#reply-content"] = editor({draftOwner: "1"}, "");
			EditorDraft.start("#reply-content", "");
			sessionStorage.setItem("editor-draft-owner", "2");
			dom["#reply-content"].innerHTML = "<p>Texte du premier compte</p>";
			EditorDraft.touch("#reply-content");
			EditorDraft.save("#reply-content");
		');

		$this->assertEquals([], $result['drafts'], 'aucun brouillon n\'est écrit sous le second compte');
		$this->assertEquals(TRUE, $result['disabled'], 'et l\'éditeur cesse d\'essayer');

	}

	/**
	 * La même page du premier compte, son texte revenu au départ ou annulé, ne retire pas le brouillon que le second
	 * compte a écrit sous la même clé.
	 */
	public function testAPageOfAnotherAccountForgetsNothing(): void {

		$cases = [
			'texte revenu au départ' => 'dom["#reply-content"].innerHTML = ""; EditorDraft.touch("#reply-content"); EditorDraft.save("#reply-content");',
			'« Revenir à la version initiale »' => 'EditorDraft.cancel("#reply-content");'
		];

		foreach($cases as $case => $gesture) {

			$result = $this->play('
				dom["#reply-content"] = editor({draftOwner: "1"}, "");
				EditorDraft.start("#reply-content", "");
				sessionStorage.setItem("editor-draft-owner", "2");
				sessionStorage.setItem("editor-draft:reply-content", JSON.stringify({html: "<p>Texte du second compte</p>", at: 2}));
				'.$gesture.'
			');

			$this->assertEquals('<p>Texte du second compte</p>', $result['stored']['html'] ?? NULL, $case.' : le brouillon du second compte reste');

		}

	}

	/**
	 * Le témoin : la même page, sous le même compte, écrit son brouillon.
	 */
	public function testAPageOfTheSameAccountWrites(): void {

		$result = $this->play('
			dom["#reply-content"] = editor({draftOwner: "1"}, "");
			EditorDraft.start("#reply-content", "");
			dom["#reply-content"].innerHTML = "<p>Texte</p>";
			EditorDraft.touch("#reply-content");
			EditorDraft.save("#reply-content");
		');

		$this->assertEquals(['editor-draft:reply-content'], $result['drafts'], 'le brouillon est écrit');

	}

	/**
	 * Un éditeur servi sans compte, par un HTML d'avant cette règle, ne restaure ni n'écrit.
	 */
	public function testAnEditorWithoutOwnerHasNoDraft(): void {

		$result = $this->play('
			sessionStorage.setItem("editor-draft-owner", "1");
			sessionStorage.setItem("editor-draft:reply-content", JSON.stringify({html: "<p>Ma réponse</p>", at: 2}));
			dom["#reply-content"] = editor({}, "");
			EditorDraft.start("#reply-content", "");
			dom["#reply-content"].innerHTML = "<p>Autre</p>";
			EditorDraft.touch("#reply-content");
			EditorDraft.save("#reply-content");
		');

		$this->assertEquals('<p>Autre</p>', $result['html'], 'rien n\'est restauré');
		$this->assertEquals(0, $result['bars'], 'aucune barre');
		$this->assertEquals('<p>Ma réponse</p>', $result['stored']['html'] ?? NULL, 'rien n\'est écrit');
		$this->assertEquals(FALSE, $result['started'], 'l\'éditeur n\'a pas de brouillon');

	}

	/**
	 * Un éditeur dans un formulaire qui porte un message visé, une citation et une liste de boutons d'auteur,
	 * puis `$gestures`.
	 */
	private function play(string $gestures): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const noop = new Proxy(function() {}, {
				get: (target, name) => (name === Symbol.toPrimitive) ? () => "" : noop,
				apply: () => noop,
				construct: () => noop
			});

			const storage = {};

			const sessionStorage = {
				getItem: key => storage[key] ?? null,
				setItem: (key, value) => storage[key] = String(value),
				removeItem: key => delete storage[key],
				key: index => Object.keys(storage)[index] ?? null,
				get length() {
					return Object.keys(storage).length;
				}
			};

			const dom = {};
			const events = [];

			let bars = 0;

			const elements = {
				answered: {tagName: "INPUT", value: "12"},
				quoted: {tagName: "INPUT", value: "7"},
				photos: {tagName: "INPUT", value: "3"},
				author: {length: 2, value: "1"}
			};

			const form = {elements: {namedItem: name => elements[name] ?? null}};

			const editor = (dataset, html) => ({
				id: "reply-content",
				dataset: Object.assign({draft: "reply-content"}, dataset),
				innerHTML: html,
				parentElement: {qs: () => null},
				insertAdjacentHTML: () => bars++,
				replaceChildren(fragment) {
					this.innerHTML = fragment.html;
				},
				dispatchEvent: event => events.push([event.type, event.detail ?? null]),
				closest: selector => (selector === "form") ? form : null,
				qsa: () => [],
				cloneNode() {
					return {innerHTML: this.innerHTML, qsa: () => []};
				}
			});

			const template = () => {

				let html = "";

				return {
					set innerHTML(value) {
						html = value;
					},
					content: {
						// Le fragment que pose `replaceChildren()` : le HTML reçu
						get html() {
							return html;
						},
						childNodes: [],
						querySelector: () => null,
						// Le nettoyage de la reprise n\'a rien à retirer d\'un faux qui n\'analyse pas : DraftClean l\'éprouve
						querySelectorAll: () => [],
						get textContent() {
							return html.replace(/<[^>]*>/g, "");
						}
					}
				};

			};

			const document = new Proxy({}, {
				get: (target, name) => (name === "createElement") ? (tag => (tag === "template") ? template() : noop) : noop
			});

			const context = vm.createContext({
				document: document,
				window: noop,
				Lime: noop,
				sessionStorage: sessionStorage,
				CustomEvent: class {
					constructor(type, init) {
						this.type = type;
						this.detail = init?.detail;
					}
				},
				setInterval: () => 1,
				clearInterval: () => {},
				qs: selector => dom[selector] ?? null
			});

			const {EditorDraft, EditorFigure, Editor} = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/editor/static/js/editor.js').', "utf8") +"\n;({EditorDraft, EditorFigure, Editor})", context);

			EditorFigure.reorganizeInstance = () => {};
			Editor.labels = {};

			'.$gestures.'

			const stored = sessionStorage.getItem("editor-draft:reply-content");
			const instance = EditorDraft.instances["#reply-content"];

			process.stdout.write(JSON.stringify({
				bars: bars,
				html: dom["#reply-content"]?.innerHTML ?? null,
				stored: (stored === null) ? null : JSON.parse(stored),
				drafts: Object.keys(storage).filter(name => name.startsWith("editor-draft:")).sort(),
				owner: storage["editor-draft-owner"] ?? null,
				other: storage["lime-other"] ?? null,
				events: events,
				started: instance !== undefined,
				disabled: instance?.disabled ?? null
			}));
		';

		return $this->evalNode($script) ?? ['bars' => NULL, 'html' => NULL, 'stored' => NULL, 'drafts' => NULL, 'owner' => NULL, 'other' => NULL, 'events' => [], 'started' => NULL, 'disabled' => NULL];

	}

}
