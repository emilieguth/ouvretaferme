<?php
namespace editor;

/**
 * La réponse d'un formulaire envoyé est rendue avant que l'envoi ne se conclue (`Ajax.Query.ok()`).
 * Quand elle redessine l'éditeur, comme le panneau d'une note enregistrée, le nouvel éditeur démarre
 * alors que le brouillon de ce qui vient d'être enregistré existe encore : il le récupérait et montrait
 * « Des modifications non enregistrées ont été récupérées » sous « La note a bien été mise à jour. ».
 * Les brouillons d'un formulaire sont donc tenus pendant son envoi (`EditorDraft.holdForm()`).
 *
 * editor.js tourne dans node, sur des nœuds factices qui ne portent que ce que `EditorDraft` touche :
 * c'est son code qui s'exécute, et non une relecture du source.
 *
 * Lancement : dev/test package=editor file=DraftHold
 */
class DraftHoldTest extends \Test {

	public function testAnEditorRedrawnByTheResponseDoesNotRestoreTheSavedDraft(): void {

		$result = $this->play('
			EditorDraft.holdForm(formSent);
			redraw();
			EditorDraft.flushForm(formSent);
		');

		$this->assertEquals(0, $result['bars'], 'l\'éditeur redessiné ne montre pas de brouillon récupéré');
		$this->assertEquals('<p>enregistré</p>', $result['html'], 'il montre ce que le serveur a rendu');
		$this->assertEquals('<p>enregistré</p>', $result['htmlStart'], 'et le prend pour départ, que l\'ancien éditeur ne remplace pas');
		$this->assertEquals(NULL, $result['stored'], 'le brouillon est oublié');
		$this->assertEquals(0, $result['held'], 'et n\'est plus tenu');

	}

	/**
	 * Le témoin : sans la tenue, la même réponse récupère le brouillon. C'est ce que montrait la production.
	 */
	public function testWithoutHoldTheRedrawnEditorRestoresTheDraft(): void {

		$result = $this->play('
			redraw();
			EditorDraft.flushForm(formSent);
		');

		$this->assertEquals(1, $result['bars'], 'le brouillon est récupéré par l\'éditeur redessiné');

	}

	public function testARefusedSendKeepsTheDraft(): void {

		$result = $this->play('
			EditorDraft.holdForm(formSent);
			EditorDraft.releaseForm(formSent);
		');

		$this->assertEquals('<p>enregistré</p><p></p>', $result['stored'], 'le brouillon reste');
		$this->assertEquals(0, $result['held'], 'et n\'est plus tenu, un prochain éditeur le récupérera');

	}

	/**
	 * Un champ vide ne récupère pas un brouillon vide : la barre « Des modifications non enregistrées ont été
	 * récupérées » s'affichait sur une réponse vide, d'un brouillon `<p><br></p>` laissé par une autre.
	 */
	public function testAnEmptyDraftIsNotRestored(): void {

		foreach(['<p><br></p>', '<p>&nbsp; </p>', "<p>\u{200B}</p>", '<figure></figure><p><br></p>'] as $empty) {

			$result = $this->play('
				sessionStorage.setItem("editor-draft:note-content-1", JSON.stringify({html: '.json_encode($empty).', at: 2}));
				dom["#note-content"] = editor("");
				EditorDraft.start("#note-content", "");
			');

			$this->assertEquals(0, $result['bars'], $empty.' : aucune barre de brouillon récupéré');
			$this->assertEquals('', $result['html'], $empty.' : le champ reste vide');
			$this->assertEquals(NULL, $result['stored'], $empty.' : le brouillon vide est oublié');

		}

	}

	/**
	 * Le témoin : un brouillon qui porte quelque chose se récupère, y compris une légende seule ou un média sans texte.
	 */
	public function testADraftWithContentIsRestored(): void {

		$drafts = [
			'<p>Une réponse</p>',
			'<figure><figcaption>Légende</figcaption></figure>',
			'<figure><div class="editor-media" data-type="image"></div></figure>'
		];

		foreach($drafts as $draft) {

			$result = $this->play('
				sessionStorage.setItem("editor-draft:note-content-1", JSON.stringify({html: '.json_encode($draft).', at: 2}));
				dom["#note-content"] = editor("");
				EditorDraft.start("#note-content", "");
			');

			$this->assertEquals(1, $result['bars'], $draft.' : le brouillon est récupéré');
			$this->assertEquals($draft, $result['html'], $draft.' : et montré');

		}

	}

	/**
	 * Le brouillon repris est posé nettoyé (DraftClean éprouve le nettoyage), et la frappe écrit ce que l'éditeur
	 * porte : le nettoyage ne passe qu'à la reprise.
	 */
	public function testOnlyTheRestoreCleansTheDraft(): void {

		$result = $this->play('
			EditorDraft.clean = html => ({html: "nettoyé:"+ html});
			dom["#note-content"].innerHTML = "<p>frappe</p>";
			EditorDraft.touch("#note-content");
			EditorDraft.save("#note-content");
			dom["#note-content"] = editor("");
			EditorDraft.start("#note-content", "");
		');

		$this->assertEquals('<p>frappe</p>', $result['stored'], 'la frappe écrit le brouillon tel quel');
		$this->assertEquals('nettoyé:<p>frappe</p>', $result['html'], 'la reprise le pose nettoyé');

	}

	public function testAnEditorEmptiedWritesNoDraft(): void {

		$result = $this->play('
			dom["#note-content"].innerHTML = "<p><br></p>";
			EditorDraft.touch("#note-content");
			EditorDraft.save("#note-content");
		');

		$this->assertEquals(NULL, $result['stored'], 'un champ vidé n\'écrit pas de brouillon, il oublie celui qui existait');

	}

	/**
	 * Un éditeur dont le brouillon diffère de ce que le serveur rendra, puis `$gestures`. `redraw()`
	 * remplace l'éditeur par celui de la réponse, sous le même identifiant.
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
				setItem: (key, value) => storage[key] = value,
				removeItem: key => delete storage[key]
			};

			const dom = {};

			let bars = 0;

			const editor = html => ({
				id: "note-content",
				dataset: {draft: "note-content-1", draftOwner: "1"},
				innerHTML: html,
				parentElement: {qs: () => null},
				insertAdjacentHTML: () => bars++,
				replaceChildren(fragment) {
					this.innerHTML = fragment.html;
				},
				dispatchEvent: () => {},
				// Ces éditeurs ne portent ni barre ni figure, que `Editor.removeInterface()` chercherait
				qsa: () => [],
				cloneNode() {
					return {innerHTML: this.innerHTML, qsa: () => []};
				}
			});

			const form = instance => ({qsa: (selector, callback) => [instance].forEach(callback)});

			// Le <template> de `EditorDraft.isEmpty()` : node n\'a pas de DOM, ce faux n\'en lit que ce qu\'il cherche,
			// un média de figure par sa classe et le texte sans les balises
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
						// Le nettoyage de la reprise n\'a rien à retirer d\'un faux qui n\'analyse pas : DraftClean l\'éprouve
						querySelectorAll: () => [],
						querySelector: selector => (selector === ".editor-media" && /class="[^"]*\\beditor-media\\b/.test(html)) ? {} : null,
						get textContent() {
							return html.replace(/<[^>]*>/g, "").replace(/&nbsp;/g, "\\u00A0");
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
				CustomEvent: class {},
				setInterval: () => 1,
				clearInterval: () => {},
				qs: selector => dom[selector] ?? null
			});

			const {EditorDraft, EditorFigure, Editor} = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/editor/static/js/editor.js').', "utf8") +"\n;({EditorDraft, EditorFigure, Editor})", context);

			EditorFigure.reorganizeInstance = () => {};
			Editor.labels = {};

			const instanceSent = editor("<p>enregistré</p><p></p>");
			dom["#note-content"] = instanceSent;
			EditorDraft.start("#note-content", "<p>avant</p>");
			sessionStorage.setItem("editor-draft:note-content-1", JSON.stringify({html: instanceSent.innerHTML, at: 1}));

			const formSent = form(instanceSent);

			const redraw = () => {
				dom["#note-content"] = editor("<p>enregistré</p>");
				EditorDraft.start("#note-content", "<p>enregistré</p>");
			};

			'.$gestures.'

			const stored = sessionStorage.getItem("editor-draft:note-content-1");

			process.stdout.write(JSON.stringify({
				bars: bars,
				html: dom["#note-content"].innerHTML,
				htmlStart: EditorDraft.instances["#note-content"].htmlStart,
				stored: (stored === null) ? null : JSON.parse(stored).html,
				held: EditorDraft.held.size
			}));
		';

		// Sans résultat, l'échec est déjà dit : les assertions du test échouent ensuite sur des valeurs nulles
		// au lieu de lever sur une clé absente
		return $this->evalNode($script) ?? ['bars' => NULL, 'html' => NULL, 'htmlStart' => NULL, 'stored' => NULL, 'held' => NULL];

	}

}
?>
