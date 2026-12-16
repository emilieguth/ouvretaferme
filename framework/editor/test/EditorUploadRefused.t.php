<?php
namespace editor;

/**
 * Une photo déposée dans l'éditeur part au serveur, qui peut la refuser (`MediaLib::putFile()`). Le refus arrive dans une
 * réponse lisible, que `Ajax.Query` résout comme une réussite : l'éditeur lisait alors `json.media`, absent, levait une
 * TypeError, laissait la tuile « Traitement... » dans le texte et ne rendait jamais la main à la file d'`ImageStorage`.
 *
 * `EditorImage.upload()` est le vrai, tiré d'editor.js et joué dans node, comme la lecture des refus d'une réponse, tirée
 * d'ajax.js. `ImageStorage` et `ImageLoader` appartiennent au package media, que le cadriciel ne charge pas : le test les
 * remplace par ce qu'en attend l'éditeur. Le DOM, la lecture d'une image et l'envoi sont joués par le test.
 *
 * Lancement : dev/test package=editor file=EditorUploadRefused
 */
class EditorUploadRefusedTest extends \Test {

	public function testEveryServerRefusalIsSaidAndLeavesNoTile(): void {

		$result = $this->play('
			upload(["un.svg", "deux.svg"]);
			await settle();
			answer(0, [["mediaInvalid", "Le fichier un.svg est refusé.", null]]);
			answer(1, [["mediaInvalid", "Le fichier deux.svg est refusé.", null]]);
			await settle();
		');

		$this->assertEquals(['Le fichier un.svg est refusé.', 'Le fichier deux.svg est refusé.'], $result['refusals'], 'chaque refus du serveur rejoint la liste du choix');
		$this->assertEquals(2, $result['removedNodes'], 'les deux tuiles quittent le texte');
		$this->assertEquals(2, $result['removedProgress'], 'avec leur progression');
		$this->assertEquals(2, $result['resolved'], 'et la file d\'ImageStorage reprend la main pour chacune');
		$this->assertEquals([], $result['exceptions'], 'sans exception');

	}

	public function testARefusalWithoutItsOwnMessageSaysTheImageIsInvalid(): void {

		$result = $this->play('
			upload(["un.svg"]);
			await settle();
			answer(0, [["mediaInvalid", "mediaInvalid", null]]);
			await settle();
		');

		$this->assertEquals(['Invalide'], $result['refusals'], 'un refus sans message à lui ne laisse pas de ligne vide');
		$this->assertEquals(1, $result['removedNodes']);

	}

	public function testAFailedSendIsSaidAndLeavesNoTile(): void {

		$result = $this->play('
			upload(["un.jpg"]);
			await settle();
			fail(0);
			await settle();
		');

		$this->assertEquals(['Envoi impossible'], $result['refusals'], 'l\'échec d\'envoi se dit');
		$this->assertEquals(1, $result['removedNodes'], 'la tuile quitte le texte');
		$this->assertEquals(1, $result['resolved']);

	}

	public function testAnAcceptedPhotoTakesItsPlace(): void {

		$result = $this->play('
			upload(["un.jpg"]);
			await settle();
			answer(0, null, {hash: "abcdefghijklmnopqrst", urls: {l: "https://media.example.org/l.jpg", original: "https://media.example.org/o.jpg"}, width: 800, height: 600, version: 1, color: "#fff"});
			await settle();
		');

		$this->assertEquals('image', $result['nodeType'], 'la tuile devient une image');
		$this->assertEquals('https://media.example.org/l.jpg', $result['nodeUrl']);
		$this->assertEquals(0, $result['removedNodes'], 'aucune tuile retirée');
		$this->assertEquals([], $result['refusals'], 'aucun refus');
		$this->assertEquals(1, $result['resolved']);
		$this->assertEquals([], $result['exceptions']);

	}

	/**
	 * L'éditeur quitte la page entre le choix et la lecture : un formulaire redemandé pose un nouvel éditeur sous le même
	 * id, et `EditorFormat.end()` retire la boîte de ligne de l'ancien.
	 */
	public function testAnEditorThatLeftThePageTakesNothing(): void {

		$result = $this->play('
			upload(["un.jpg"]);
			replaceEditor();
			await settle();
		');

		$this->assertEquals([], $result['exceptions'], 'aucune exception à la fermeture d\'une boîte de ligne partie');
		$this->assertEquals(0, $result['created'], 'aucune figure, ni dans l\'ancien éditeur ni dans le nouveau');
		$this->assertEquals(0, $result['sent'], 'aucun envoi');
		$this->assertEquals(1, $result['resolved'], 'et la file reprend la main');

	}

	/**
	 * L'éditeur quitte la page pendant l'envoi : sa tuile est partie avec lui.
	 */
	public function testATileThatLeftThePageIsLeftAlone(): void {

		$result = $this->play('
			upload(["un.svg", "deux.jpg"]);
			await settle();
			replaceEditor();
			answer(0, [["mediaInvalid", "Le fichier un.svg est refusé.", null]]);
			answer(1, null, {hash: "abcdefghijklmnopqrst", urls: {l: "https://media.example.org/l.jpg"}, width: 800, height: 600, version: 1, color: "#fff"});
			await settle();
		');

		$this->assertEquals([], $result['exceptions'], 'aucune exception sur une tuile partie');
		$this->assertEquals(0, $result['removedProgress'], 'rien à retirer');
		$this->assertEquals(null, $result['nodeType'], 'rien à remplacer');
		$this->assertEquals(2, $result['resolved'], 'et la file reprend la main pour chacune');
		$this->assertEquals(['Le fichier un.svg est refusé.'], $result['refusals'], 'le refus se dit quand même');

	}

	/**
	 * Une file à deux envois : les deux premières photos sont refusées avant que la troisième soit lue, et leur figure,
	 * vidée, quitte le texte. Les suivantes en ouvrent une autre.
	 */
	public function testAFigureEmptiedByRefusalsIsNotReused(): void {

		$result = $this->play('
			upload(["un.svg", "deux.svg", "trois.svg", "quatre.jpg"]);
			await settle();
			answer(0, [["mediaInvalid", "Le fichier un.svg est refusé.", null]]);
			answer(1, [["mediaInvalid", "Le fichier deux.svg est refusé.", null]]);
			await settle();
			answer(2, [["mediaInvalid", "Le fichier trois.svg est refusé.", null]]);
			answer(3, null, {hash: "abcdefghijklmnopqrst", urls: {l: "https://media.example.org/l.jpg"}, width: 800, height: 600, version: 1, color: "#fff"});
			await settle();
		', 'slow');

		$this->assertEquals([], $result['exceptions'], 'aucune exception sur la figure partie');
		$this->assertEquals(4, $result['sent'], 'chaque photo part');
		$this->assertEquals(4, $result['resolved'], 'et la file finit');
		$this->assertEquals(2, $result['created'], 'une seconde figure prend la place de la première');
		$this->assertEquals('image', $result['nodeType']);

	}

	private function play(string $gestures, string $speed = 'fast'): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const noop = new Proxy(function() {}, {
				get: (target, name) => (name === Symbol.toPrimitive) ? () => "" : noop,
				apply: () => noop,
				construct: () => noop
			});

			const element = (attributes = {}) => ({
				attributes: attributes,
				isConnected: true,
				getAttribute: name => attributes[name] ?? null,
				setAttribute: (name, value) => attributes[name] = String(value),
				classList: {add: () => {}, remove: () => {}, contains: () => false}
			});

			// Le format d\'un éditeur vit dans <body> (`EditorFormat.start()`) et en part avec lui (`EditorFormat.end()`)
			const dom = {
				"#news-content": element({"data-speed": "'.$speed.'"}),
				"#news-content-box-line": element()
			};

			const replaceEditor = () => {
				dom["#news-content"].isConnected = false;
				nodes.forEach(node => node.isConnected = false);
				delete dom["#news-content-box-line"];
				dom["#news-content"] = element({"data-speed": "fast"});
			};

			const refusals = [];
			const answers = [];
			const nodes = [];
			const exceptions = [];

			let created = 0;
			let removedNodes = 0;
			let removedProgress = 0;
			let resolved = 0;
			let nodeType = null;
			let nodeUrl = null;

			// Ce que l\'éditeur attend du package media : une lecture par fichier, qui finit par onLoad, jamais plus de
			// `parallel` à la fois, et la liste des refus du choix
			const ImageStorage = {
				refuse: message => refusals.push(message),
				upload: (files, maxFiles, type, onLoad, onError, parallel) => {
					let next = 0;
					const read = () => {
						if(next >= files.length) {
							return;
						}
						const position = next++;
						queueMicrotask(() => {
							try {
								onLoad(() => {
									resolved++;
									read();
								}, files[position], position, {naturalWidth: 1600, naturalHeight: 1200});
							} catch(e) {
								exceptions.push(String(e));
							}
						});
					};
					for(let i = 0; i < parallel; i++) {
						read();
					}
				}
			};

			// La progression d\'une tuile se retire de la page : partie avec l\'éditeur, elle n\'y est plus (`ImageLoader.remove()`)
			const ImageLoader = {
				start: id => id,
				getPreview: () => null,
				update: () => {},
				remove: id => {
					if(nodes.find(node => node.progress === id).isConnected === false) {
						throw new Error("progression absente de la page : "+ id);
					}
					removedProgress++;
				}
			};

			// La lecture des refus d\'une réponse est celle du cadriciel, tirée d\'ajax.js, que le contexte ne charge pas
			const getErrors = new Function("json", fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/util/static/js/ajax.js').', "utf8").match(/static getErrors\(json\) \{([\s\S]*?)\n\t\}/)[1]);

			const context = vm.createContext({
				document: noop,
				window: noop,
				Lime: noop,
				qs: (selector, each) => {
					const node = dom[selector] ?? null;
					if(node !== null && each) {
						each(node);
					}
					return node;
				},
				qsa: () => [],
				setInterval: () => 1,
				clearInterval: () => {},
				Image: class {},
				FormData: class { append() {} },
				CustomEvent: class {},
				ImageStorage: ImageStorage,
				ImageLoader: ImageLoader,
				ImageMessage: {imageInvalid: "Invalide", internalUpload: "Envoi impossible"},
				Ajax: {Query: class {
					url() { return this; }
					body() { return this; }
					xmlHttpRequest() { return this; }
					then(ok, ko) { answers.push({ok: ok, ko: ko}); }
				}, Instruction: {getErrors: getErrors}}
			});

			const {EditorImage, EditorFigure} = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/editor/static/js/editor.js').', "utf8") +"\n;({EditorImage, EditorFigure})", context);

			// Une figure quitte le texte avec sa dernière tuile (`EditorFigure.reorganize()`)
			EditorFigure.create = () => {
				created++;
				const figureId = "#figure-"+ created;
				dom[figureId] = element();
				dom[figureId].tiles = 0;
				return figureId;
			};

			EditorFigure.addNode = (instanceId, figureId, progress) => {
				const figure = dom[figureId];
				figure.getAttribute("data-size");
				figure.tiles++;
				const node = element();
				node.progress = progress;
				node.figure = figureId;
				nodes.push(node);
				return node;
			};

			EditorFigure.removeNode = (instanceId, node) => {
				if(node.isConnected === false) {
					throw new Error("tuile absente de la page");
				}
				node.isConnected = false;
				removedNodes++;
				if(--dom[node.figure].tiles === 0) {
					delete dom[node.figure];
				}
			};

			EditorFigure._applyAttributes = (node, attributes) => {
				nodeType = node.getAttribute("data-type");
				nodeUrl = attributes.url;
			};

			const upload = names => EditorImage.upload("#news-content", null, null, names.map(name => ({name: name, size: 1000})));

			// Une réponse lisible, refus ou réussite, comme `Ajax.Query` la résout (`ok()`, ajax.js)
			const answer = (position, errors, media) => {
				const json = (errors === null) ? {media: media} : {__instructions: [["js", [["errors", [errors]]]]]};
				Promise.resolve().then(() => answers[position].ok(json)).catch(e => exceptions.push(String(e)));
			};

			const fail = position => {
				Promise.resolve().then(() => answers[position].ko("")).catch(e => exceptions.push(String(e)));
			};

			const settle = async () => {
				for(let i = 0; i < 10; i++) {
					await new Promise(resolve => setImmediate(resolve));
				}
			};

			(async () => {

				'.$gestures.'

				process.stdout.write(JSON.stringify({
					refusals: refusals,
					exceptions: exceptions,
					created: created,
					sent: answers.length,
					removedNodes: removedNodes,
					removedProgress: removedProgress,
					resolved: resolved,
					nodeType: nodeType,
					nodeUrl: nodeUrl
				}));

			})();
		';

		// Sans résultat, l'échec est déjà dit : les assertions du test échouent ensuite sur des valeurs nulles
		return $this->evalNode($script) ?? ['refusals' => NULL, 'exceptions' => NULL, 'created' => NULL, 'sent' => NULL, 'removedNodes' => NULL, 'removedProgress' => NULL, 'resolved' => NULL, 'nodeType' => NULL, 'nodeUrl' => NULL];

	}

}
?>
