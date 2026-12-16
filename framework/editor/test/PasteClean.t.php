<?php
namespace editor;

/**
 * Un contenu collé, déposé ou posé par insertHTML se voyait dans l'éditeur tel qu'il était arrivé, et l'enregistrement
 * (`XmlLib::fromHtml()`) en retirait ensuite une partie sans rien dire : un lien en javascript:, un style que le texte ne
 * garde pas, une figure de type inconnu, une image sans adresse web, une vidéo d'un hébergeur hors liste, une figure
 * dans un texte qui n'en accepte pas. Décidé le 2026-12-07 : le collage est ramené à ce qui s'enregistre dès son
 * arrivée (`EditorMutation._nodeElement()`), le texte restant quand son enveloppe part.
 *
 * Chaque cas passe le fragment au vrai nettoyage de l'éditeur, sous node sur un DOM réduit à ce qu'il touche, puis le
 * résultat au vrai `XmlLib::fromHtml()` : ce que le serveur retire encore de ce que l'éditeur montre (texte, adresse
 * d'un lien, média, style) fait échouer le cas. C'est la garde qui tient d'accord les deux nettoyages, dont le style
 * (`EditorMutation._nodeStyle()`, `XmlLib::cleanStyleNode()`) recopie le motif. Le collage lui-même, l'annulation et
 * l'analyse du navigateur se jouent dans Chrome.
 *
 * Lancement : dev/test package=editor file=PasteClean
 */
class PasteCleanTest extends \Test {

	const FIGURE = '<figure data-widget="figure" data-interactive="false" contenteditable="false" id="editor-figure-90">';

	public function testALinkWithARefusedAddressKeepsItsText(): void {

		$result = $this->assertSeenIsSaved('<p><a href=" JaVaScript:alert(1)">un</a> <a href="data:text/html,x">deux</a> <a href="https://exemple.org/">trois</a> <a href="mailto:a@exemple.org">quatre</a></p>');

		$this->assertEquals('<p>un deux <a href="https://exemple.org/">trois</a> <a href="mailto:a@exemple.org">quatre</a></p>', $result);

	}

	public function testAStyleKeepsWhatTheServerKeeps(): void {

		$result = $this->assertSeenIsSaved(
			'<h2 style="color: red; text-align: center">Titre</h2>'.
			'<p style="text-align: start; margin: 0">a</p>'.
			'<p style="text-align: right">b <span style="font-size: 30px; background-color: yellow; color: rgb(255, 0, 0)">rouge</span> <b style="font-family: Arial">gras</b> <span style="color: inherit">c</span></p>'
		);

		$this->assertEquals('<h2 style="text-align: center;">Titre</h2><p>a</p><p style="text-align: right;">b <span style="color: rgb(255, 0, 0);">rouge</span> <b>gras</b> <span>c</span></p>', $result);

	}

	public function testAnUnknownBlockBecomesItsText(): void {

		$result = $this->assertSeenIsSaved(
			self::FIGURE.'<div class="editor-media" data-type="table"><p>cellule <i>une</i></p><p>cellule deux</p></div></figure>'.
			self::FIGURE.'<div class="editor-media" data-type="table">texte nu</div></figure>'
		);

		$this->assertEquals('<p>cellule <i>une</i></p><p>cellule deux</p><p>texte nu</p>', $result);

	}

	public function testAnImageOrAVideoTheServerRefusesLeaves(): void {

		$image = fn(string $url) => '<div class="editor-media" data-type="image" data-url="'.$url.'" data-color="#000000" data-w="20" data-h="30"><div class="editor-image"></div></div>';
		$video = fn(string $source, string $url) => '<div class="editor-media" data-type="video" data-source="'.$source.'" data-url="'.$url.'" data-w="854" data-h="480"></div>';

		$result = $this->assertSeenIsSaved(
			'<figure data-widget="figure" data-interactive="true" id="editor-figure-91">'.
				$image('data:image/png;base64,iVBORw0KGgo=').
				$image('https://media.exemple.org/a.jpg').
				'<figcaption contenteditable="true">Légende</figcaption>'.
			'</figure>'.
			'<figure data-widget="figure" data-interactive="true" id="editor-figure-92">'.
				$image('javascript:alert(1)').
				'<figcaption contenteditable="true">Légende seule</figcaption>'.
			'</figure>'.
			self::FIGURE.$video('dailymotion', 'https://www.dailymotion.com/embed/video/x1').'</figure>'.
			self::FIGURE.$video('constructor', 'https://evil.example.org/').'</figure>'.
			self::FIGURE.$video('vimeo', 'https://player.vimeo.com/video/123?dnt=1').'</figure>'
		);

		$this->assertEquals(
			'<figure data-widget="figure" data-interactive="true" id="editor-figure-91">'.$image('https://media.exemple.org/a.jpg').'<figcaption contenteditable="true">Légende</figcaption></figure>'.
			'<p>Légende seule</p>'.
			self::FIGURE.$video('vimeo', 'https://player.vimeo.com/video/123?dnt=1').'</figure>',
			$result
		);

	}

	/**
	 * Une légende ne se voit dans l'éditeur que sous `display: block` (editor.css, `div.editor figure > figcaption`).
	 * Chrome retire d'un insertHTML le texte qui ne s'affiche pas, avant tout observateur : la légende cachée arrive
	 * vide, c'est l'arbre de ce cas, et rien ne s'enregistre de ce que l'auteur n'a pas vu. Une légende affichée, celle
	 * d'une figure copiée dans l'éditeur, sort en paragraphe quand sa figure part, le serveur jetant une figure sans
	 * média avec sa légende (`XmlLib::cleanFigureNode()`).
	 */
	public function testTheCaptionOfARemovedFigureKeepsWhatWasSeen(): void {

		$video = '<div class="editor-media" data-type="video" data-source="dailymotion" data-url="https://www.dailymotion.com/video/x8zzG"></div>';

		$this->assertEquals('', $this->assertSeenIsSaved('<figure data-widget="y">'.$video.'<figcaption></figcaption></figure>'));

		$this->assertEquals('<p>légende vue</p>', $this->assertSeenIsSaved('<figure data-widget="y">'.$video.'<figcaption style="display: block">légende vue</figcaption></figure>'));

		$this->assertEquals('<p>bloc</p><p>légende vue</p>', $this->assertSeenIsSaved('<figure data-widget="x"><div data-type="zzinconnu"><p>bloc</p></div><figcaption style="display: block">légende vue</figcaption></figure>'));

	}

	/**
	 * Une figure qui n'a pas la forme que l'enregistrement garde rend son texte en paragraphes, et une citation ou une
	 * grille gardée voit son texte nettoyé comme celui de l'éditeur.
	 */
	public function testAFigureOfAnotherShapeKeepsItsText(): void {

		$image = '<div class="editor-media" data-type="image" data-url="https://media.exemple.org/a.jpg" data-w="2" data-h="3"></div>';
		$quote = fn(string $text) => '<div class="editor-media" data-type="quote" data-about="quote"><div class="editor-quote"><div class="editor-quote-image"></div><blockquote contenteditable="true"><p>'.$text.'</p></blockquote></div></div>';

		$cases = [
			'citation sans enveloppe' => [self::FIGURE.'<div class="editor-media" data-type="quote"><p>texte citation</p></div></figure>', '<p>texte citation</p>'],
			'citation avec légende' => ['<figure data-widget="figure" data-interactive="true" id="editor-figure-95">'.$quote('Citée').'<figcaption contenteditable="true">leg</figcaption></figure>', '<p>Citée</p><p>leg</p>'],
			'séparateur et image' => ['<figure data-widget="figure" data-interactive="true" id="editor-figure-96"><div class="editor-media" data-type="hr"><div class="editor-hr">• • •</div></div>'.$image.'</figure>', ''],
			'légende avant le média' => ['<figure data-widget="figure" data-interactive="true" id="editor-figure-97"><figcaption contenteditable="true">leg</figcaption>'.str_replace('data-w=', 'data-color="#000000" data-w=', $image).'</figure>', '<p>leg</p><figure data-widget="figure" data-interactive="true" id="editor-figure-97">'.str_replace('data-w=', 'data-color="#000000" data-w=', $image).'</figure>'],
			'grille sans cellule' => [self::FIGURE.'<div class="editor-media" data-type="grid"><p>cellule</p></div></figure>', '<p>cellule</p>'],
			'image sans couleur' => ['<figure data-widget="figure" data-interactive="true" id="editor-figure-99">'.$image.'</figure>', ''],
			'citation à lien javascript:' => [self::FIGURE.$quote('<a href="javascript:alert(1)">x</a> <span style="font-size:40px">grand</span>').'</figure>', self::FIGURE.$quote('x <span>grand</span>').'</figure>'],
		];

		foreach($cases as $name => [$html, $expected]) {
			$this->assertEquals($expected, $this->assertSeenIsSaved($html), $name);
		}

	}

	/**
	 * Ce que l'éditeur pose lui-même passe sans changer : citation et grille neuves et vides, séparateur, image en cours
	 * d'envoi, vidéo YouTube et Vimeo écrites par `EditorVideo.convert()` dans leur adresse d'intégration.
	 */
	public function testWhatTheEditorPutsIsKept(): void {

		$empty = '<p><br></p>';
		$video = fn(string $source, string $url) => '<figure data-widget="figure" data-caption="true" data-interactive="true" contenteditable="false" id="editor-figure-80" data-size="compressed"><div class="editor-media" data-type="video" data-w="854" data-h="480" data-source="'.$source.'" data-url="'.$url.'"><div class="editor-video"><iframe frameborder="0" allowfullscreen="true" src="'.$url.'"></iframe></div></div><figcaption contenteditable="true" placeholder="Légende"></figcaption><span contenteditable="false"></span></figure>';

		$figures = [
			self::FIGURE.'<div class="editor-media" data-type="quote" data-about="quote"><div class="editor-quote"><div class="editor-quote-image" data-action="quote-image"></div><blockquote contenteditable="true" tabindex="-1">'.$empty.'</blockquote></div></div><span contenteditable="false"></span></figure>',
			self::FIGURE.'<div class="editor-media" data-type="grid"><div class="editor-grid" data-columns="2"><div contenteditable="true" tabindex="-1">'.$empty.'</div><div contenteditable="true" tabindex="-1">'.$empty.'</div></div></div><span contenteditable="false"></span></figure>',
			self::FIGURE.'<div class="editor-media" data-type="hr"><div class="editor-hr">• • •</div></div><span contenteditable="false"></span></figure>',
			'<figure data-widget="figure" data-interactive="true" id="editor-figure-81"><div class="editor-media" data-type="progress" data-w="20" data-h="30"></div><figcaption contenteditable="true"></figcaption></figure>',
			$video('youtube', 'https://www.youtube-nocookie.com/embed/abcdefghijk?rel=0'),
			$video('vimeo', 'https://player.vimeo.com/video/123?dnt=1'),
		];

		foreach($figures as $figure) {
			$this->assertEquals($this->toTree($figure), $this->toTree($this->paste($figure)), $figure);
		}

	}

	public function testAFigureInATextWithoutFiguresBecomesItsText(): void {

		$quote = self::FIGURE.'<div class="editor-media" data-type="quote" data-about="quote"><div class="editor-quote"><blockquote contenteditable="true"><p>Citée</p></blockquote></div></div></figure>';

		$result = $this->assertSeenIsSaved($quote.'<figure data-widget="figure" data-interactive="true" id="editor-figure-93"><div class="editor-media" data-type="image" data-url="https://media.exemple.org/a.jpg" data-color="#000000" data-w="20" data-h="30"></div><figcaption contenteditable="true">Sous l\'image</figcaption></figure>', figure: '0');

		$this->assertEquals('<p>Citée</p><p>Sous l\'image</p>', $result);

		$result = $this->assertSeenIsSaved($quote, figure: '1', onlyImage: TRUE);

		$this->assertEquals('<p>Citée</p>', $result, 'un texte qui n\'accepte que des images rend la citation en texte');

	}

	/**
	 * Ce que l'éditeur pose lui-même ressort tel quel : texte mis en forme, lien, liste, et chaque figure de son rendu
	 * d'édition, copiée dans l'éditeur puis collée.
	 */
	public function testALegitimatePasteIsUnchanged(): void {

		$xml = '<main>'.
			'<figure interactive="true" size="compressed">'.
				'<image url="https://media.exemple.org/a.jpg" color="#a1b2c3" width="1000" height="750" title="Une photo" link="https://exemple.org/page"/>'.
				'<image url="https://media.exemple.org/b.jpg" color="#000000" width="20" height="30"/>'.
				'<figcaption>Légende</figcaption>'.
			'</figure>'.
			'<figure interactive="true"><video source="youtube" url="https://www.youtube-nocookie.com/embed/abcdefghijk?rel=0" width="854" height="480"/></figure>'.
			'<figure interactive="false"><quote about="quote"><p>Citation</p></quote></figure>'.
			'<figure interactive="false"><grid border="dashed-primary" columns="2"><cell><p>A</p></cell><cell><p>B</p></cell></grid></figure>'.
		'</main>';

		$figures = new EditorFormatterUi()->getFromXml($xml);

		$text = '<p>Un <b>gras</b>, <i>italique</i>, <u>souligné</u>, <s>barré</s>, <span style="color: rgb(12, 34, 56);">couleur</span>, <span data-size="large">grand</span> et <a href="https://exemple.org/">lien</a>.</p>'.
			'<p style="text-align: center;">centré</p>'.
			'<ul><li>a</li><li>b<ul><li>c</li></ul></li></ul>';

		$result = $this->assertSeenIsSaved($text.$figures);

		$this->assertEquals($this->toTree($text.$figures), $this->toTree($result));

	}

	/**
	 * Une figure servie à l'ouverture, que la galerie réorganise, ne change pas avant l'enregistrement, même quand le
	 * serveur la retirera ; l'image en cours d'envoi, que le serveur ne connait pas, reste aussi.
	 */
	public function testAFigureInPlaceOrUploadingIsLeftAlone(): void {

		$video = self::FIGURE.'<div class="editor-media" data-type="video" data-source="dailymotion" data-url="https://www.dailymotion.com/embed/video/x1"></div></figure>';

		$this->assertEquals($video, $this->paste($video, added: FALSE));

		$progress = self::FIGURE.'<div class="editor-media" data-type="progress" data-w="20" data-h="30"></div></figure>';

		$this->assertEquals($progress, $this->paste($progress));

	}

	/**
	 * `$html` collé dans un éditeur, puis le résultat passé à l'enregistrement : le serveur n'en retire plus rien de visible.
	 */
	private function assertSeenIsSaved(string $html, string $figure = '1', bool $onlyImage = FALSE): string {

		$result = $this->paste($html, figure: $figure, onlyImage: $onlyImage);

		$saved = new XmlLib()->fromHtml($result, [
			'acceptFigure' => ($figure === '1'),
			'figureOnlyImage' => $onlyImage,
			'figureCaption' => FALSE
		]);

		$this->assertEquals($this->getSeen($result), $this->getSaved($saved), 'ce que l\'éditeur montre s\'enregistre : '.$html);

		return $result;

	}

	/**
	 * Ce qui se voit d'un contenu de l'éditeur : son texte, l'adresse de ses liens, ses médias et ses styles.
	 */
	private function getSeen(string $html): array {

		$dom = new \DOMDocument();
		$dom->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>', LIBXML_NOERROR);

		$xpath = new \DOMXPath($dom);

		return [
			'text' => $this->getText($xpath->query('//body//text()')),
			'links' => array_map(fn($node) => $node->getAttribute('href'), iterator_to_array($xpath->query('//a'))),
			'medias' => array_map(fn($node) => $node->getAttribute('data-type'), iterator_to_array($xpath->query('//figure/div[@data-type]'))),
			'styles' => array_map(fn($node) => $node->getAttribute('style'), iterator_to_array($xpath->query('//*[not(ancestor-or-self::figure)][@style]')))
		];

	}

	private function getSaved(?string $xml): array {

		if($xml === NULL) {
			return $this->getSeen('');
		}

		$dom = new \DOMDocument();
		$dom->loadXML($xml);

		$xpath = new \DOMXPath($dom);

		return [
			'text' => $this->getText($xpath->query('//text()')),
			'links' => array_map(fn($node) => $node->getAttribute('url'), iterator_to_array($xpath->query('//a'))),
			'medias' => array_map(fn($node) => $node->nodeName, iterator_to_array($xpath->query('//figure/*[not(self::figcaption)]'))),
			'styles' => array_map(fn($node) => $node->getAttribute('style'), iterator_to_array($xpath->query('//*[@style]')))
		];

	}

	// L'enregistrement pose une espace insécable devant une ponctuation et resserre les blancs : seuls les signes comptent
	private function getText(\DOMNodeList $nodes): string {

		$text = implode('', array_map(fn($node) => $node->data, iterator_to_array($nodes)));

		return preg_replace('/[\s\x{A0}]+/u', '', $text);

	}

	private function toTree(string $html): array {

		$dom = new \DOMDocument();
		$dom->loadHTML('<?xml encoding="utf-8"?><body><div id="paste">'.$html.'</div></body>', LIBXML_NOERROR);

		return $this->readChildren($dom->getElementById('paste'));

	}

	private function readChildren(\DOMNode $node): array {

		$children = [];

		foreach($node->childNodes as $childNode) {

			if($childNode instanceof \DOMText) {
				$children[] = $childNode->data;
			} else if($childNode instanceof \DOMElement) {

				$attributes = [];

				foreach($childNode->attributes as $attribute) {
					$attributes[] = [$attribute->nodeName, $attribute->value];
				}

				$children[] = [
					'tag' => $childNode->nodeName,
					'attributes' => $attributes,
					'children' => $this->readChildren($childNode)
				];

			}

		}

		return $children;

	}

	/**
	 * `$html` arrive dans une instance vide, comme le voit l'observateur : chaque nœud ajouté passe par
	 * `EditorMutation._nodeElement()` ou `_nodeText()`, puis l'instance par `_organizeInstance()`. Rend le HTML de
	 * l'instance, sans la ligne vide que l'éditeur garde en dernier.
	 */
	private function paste(string $html, string $figure = '1', bool $onlyImage = FALSE, bool $added = TRUE): string {

		$instance = [
			'data-editor' => '',
			'contenteditable' => 'true',
			'data-figure' => $figure,
			'data-figure-only-image' => $onlyImage ? '1' : '0',
			'data-figure-caption' => $onlyImage ? '0' : '1'
		];

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const noop = new Proxy(function() {}, {
				get: (target, name) => (name === Symbol.toPrimitive) ? () => "" : noop,
				apply: () => noop,
				construct: () => noop
			});

			const VOID = ["br", "img", "hr"];

			const escape = (value, attribute) => value.replace(/&/g, "&amp;").replace(attribute ? /"/g : /</g, attribute ? "&quot;" : "&lt;").replace(/>/g, attribute ? ">" : "&gt;");

			const serialize = node => (node.nodeType === 3) ? escape(node.nodeValue, false) :
				"<"+ node.localName + node.attributes.map(attribute => " "+ attribute.name +"=\""+ escape(attribute.value, true) +"\"").join("") +">"+
				(VOID.includes(node.localName) ? "" : node.childNodes.map(serialize).join("") +"</"+ node.localName +">");

			class FakeNode {

				constructor(nodeType) {
					this.nodeType = nodeType;
					this.parentElement = null;
					this.childNodes = [];
				}

				get parentNode() { return this.parentElement; }
				get firstChild() { return this.childNodes[0] ?? null; }
				get lastChild() { return this.childNodes[this.childNodes.length - 1] ?? null; }
				get children() { return this.childNodes.filter(child => child.nodeType === 1); }
				get textContent() { return (this.nodeType === 3) ? this.nodeValue : this.childNodes.map(child => child.textContent).join(""); }
				get innerHTML() { return this.childNodes.map(serialize).join(""); }
				get tagName() { return this.localName.toUpperCase(); }
				get id() { return this.getAttribute("id") ?? ""; }

				getAttribute(name) { return this.attributes.find(attribute => attribute.name === name)?.value ?? null; }
				hasAttribute(name) { return this.getAttribute(name) !== null; }
				setAttribute(name, value) {
					const attribute = this.attributes.find(attribute => attribute.name === name);
					if(attribute) { attribute.value = String(value); } else { this.attributes.push({name: name, value: String(value)}); }
				}
				removeAttribute(name) {
					const position = this.attributes.findIndex(attribute => attribute.name === name);
					if(position !== -1) { this.attributes.splice(position, 1); }
				}

				removeChild(child) {
					this.childNodes.splice(this.childNodes.indexOf(child), 1);
					child.parentElement = null;
					return child;
				}
				insertBefore(child, reference) {
					if(child.parentElement) { child.parentElement.removeChild(child); }
					const position = (reference === null) ? this.childNodes.length : this.childNodes.indexOf(reference);
					this.childNodes.splice(position, 0, child);
					child.parentElement = this;
					return child;
				}
				appendChild(child) { return this.insertBefore(child, null); }
				replaceChild(child, old) { this.insertBefore(child, old); return this.removeChild(old); }
				remove() { if(this.parentElement) { this.parentElement.removeChild(this); } }

				get lastElementChild() { return this.children.at(-1) ?? null; }

				// Un nom de balise, ou un attribut et sa valeur
				querySelectorAll(selector) {
					const attribute = /^\[([a-z-]+)="([^"]*)"\]$/.exec(selector);
					const matches = node => (attribute === null) ? (node.localName === selector) : (node.getAttribute(attribute[1]) === attribute[2]);
					return this.children.flatMap(child => [...(matches(child) ? [child] : []), ...child.querySelectorAll(selector)]);
				}
				qsa() { return []; }

			}

			const createElement = tag => {
				const node = new FakeNode(1);
				node.localName = tag.toLowerCase();
				node.attributes = [];
				return node;
			};

			const build = (items, parent) => items.forEach(item => {
				let node;
				if(typeof item === "string") {
					node = new FakeNode(3);
					node.nodeValue = item;
				} else {
					node = createElement(item.tag);
					item.attributes.forEach(([name, value]) => node.setAttribute(name, value));
					build(item.children, node);
				}
				parent.appendChild(node);
			});

			const context = vm.createContext({
				document: new Proxy({}, {
					get: (target, name) => (name === "createElement") ? createElement : noop
				}),
				window: noop,
				Lime: noop,
				browser: {isSafari: false},
				CSS: {escape: value => value},
				Node: {ELEMENT_NODE: 1, TEXT_NODE: 3, COMMENT_NODE: 8}
			});

			const {Editor, EditorMutation, EditorRange} = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/editor/static/js/editor.js').', "utf8") +"\n;({Editor, EditorMutation, EditorRange})", context);

			Editor.conf = {video: '.json_encode(EditorSetting::VIDEO).'};

			const instance = createElement("div");
			Object.entries('.json_encode($instance).').forEach(([name, value]) => instance.setAttribute(name, value));

			build('.json_encode($this->toTree($html)).', instance);

			EditorRange.state = true;

			[...instance.childNodes].forEach(node => {
				if(node.nodeType === 1) {
					EditorMutation._nodeElement("#instance", node, '.($added ? 'true' : 'false').');
				} else {
					EditorMutation._nodeText("#instance", node);
				}
			});

			EditorMutation._organizeInstance(instance);

			if(instance.lastChild?.localName === "p" && instance.lastChild.innerHTML === "<br>") {
				instance.removeChild(instance.lastChild);
			}

			process.stdout.write(JSON.stringify(instance.innerHTML));
		';

		$process = proc_open(['node', '-'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

		fwrite($pipes[0], $script);
		fclose($pipes[0]);

		$output = stream_get_contents($pipes[1]);
		$errors = stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		$result = json_decode($output, TRUE);

		$this->assertTrue(is_string($result), 'node rend son résultat : '.$output.$errors);

		return $result ?? '';

	}

}
?>
