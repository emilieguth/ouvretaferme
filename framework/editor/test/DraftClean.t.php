<?php
namespace editor;

/**
 * Un brouillon se relit dans le stockage de l'onglet, que la page n'a pas nettoyé comme le serveur nettoie un
 * enregistrement. Une image collée avec un `onerror`, puis une frappe et un rechargement : le `onerror` s'exécutait à
 * la reprise. `EditorDraft.clean()` le rend inerte, sans changer un caractère de ce que l'éditeur pose.
 *
 * node n'a pas de parseur HTML : l'arbre vient de libxml (`DOMDocument::loadHTML()`), node le reçoit, et le nettoyage
 * (`EditorDraft.clean()`) tourne dessus et rend le fragment nettoyé. C'est donc son code qui juge chaque nœud. Ce que
 * libxml ne lit pas comme un navigateur n'est pas éprouvé ici : les espaces de noms (seul un élément sous un <svg> est
 * tenu pour SVG), le contenu d'un <template> imbriqué, et l'analyse du navigateur elle-même. Cela se joue dans Chrome.
 *
 * Lancement : dev/test package=editor file=DraftClean
 */
class DraftCleanTest extends \Test {

	/**
	 * Ce que le rendu d'édition pose : texte mis en forme, lien, liste, figure de deux images avec leurs data-* et leur
	 * légende, vidéo dans son <iframe>, citation et son icône <svg>, grille.
	 */
	public function testALegitimateDraftIsUnchanged(): void {

		$xml = '<main>'.
			'<h2>Titre</h2>'.
			'<p>Un <b>gras</b>, <i>italique</i>, <u>souligné</u> et <a href="https://exemple.org/">lien</a>.</p>'.
			'<ul><li>a</li><li>b</li></ul>'.
			'<figure interactive="true" size="compressed">'.
				'<image url="https://media.exemple.org/a.jpg" color="#a1b2c3" width="1000" height="750" title="Une photo" link="https://exemple.org/page"/>'.
				'<image url="https://media.exemple.org/b.jpg" color="#000000" width="20" height="30"/>'.
				'<figcaption>Légende</figcaption>'.
			'</figure>'.
			'<figure interactive="false"><video source="youtube" url="https://www.youtube-nocookie.com/embed/abcdefghijk?rel=0" width="854" height="480"/></figure>'.
			'<figure interactive="false"><quote about="quote"><p>Citation</p></quote></figure>'.
			'<figure interactive="false"><grid border="dashed-primary" columns="3"><cell><p>A</p></cell><cell><p>B</p></cell></grid></figure>'.
		'</main>';

		$html = new EditorFormatterUi()->getFromXml($xml);

		// Ce que la mise en page de la galerie et la sélection ajoutent dans le navigateur
		$html = str_replace('<figure data-interactive="true"', '<figure style="height: 320px" data-interactive="true"', $html);
		$html .= '<p><span style="color: #ff0000">rouge</span> <img src="data:image/png;base64,iVBORw0KGgo=" alt=""></p>';

		$tree = $this->toTree($html);

		foreach(['iframe', 'svg', 'use', 'img', 'figcaption', 'blockquote'] as $tag) {
			$this->assertTrue(str_contains(json_encode($tree), '"tag":"'.$tag.'"'), 'le contenu éprouvé porte un <'.$tag.'>');
		}

		$this->assertEquals($tree, $this->clean($html), 'le brouillon ressort identique');

	}

	public function testAnImageLosesItsHandlerAndStays(): void {

		$this->assertCleaned(
			'<p>Avant<img src="x" onerror="window.zzXss=1" OnLoad="alert(1)" alt="photo"></p>',
			'<p>Avant<img src="x" alt="photo"></p>'
		);

	}

	public function testAJavascriptLinkKeepsItsText(): void {

		$this->assertCleaned(
			'<p><a href="javascript:alert(1)">un</a> <a href=" JaVa&#9;Script:alert(2)">deux</a> <a href="data:text/html,x">trois</a> <a href="https://exemple.org/">quatre</a></p>',
			'<p><a>un</a> <a>deux</a> <a>trois</a> <a href="https://exemple.org/">quatre</a></p>'
		);

	}

	public function testScriptsFramesAndControlsAreRemoved(): void {

		$this->assertCleaned(
			'<p>a<script>window.zzXss=1</script></p>'.
			'<iframe src="https://evil.example.org/"></iframe>'.
			'<div class="editor-video"><iframe src="javascript:alert(1)"></iframe></div>'.
			'<template><img src="x" onerror="alert(1)"></template><noscript>a</noscript><xmp>b</xmp><noembed>c</noembed><noframes>d</noframes>'.
			'<div class="editor-video"><iframe srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;" src="https://www.youtube-nocookie.com/embed/abcdefghijk?rel=0"></iframe></div>'.
			'<form action="https://evil.example.org/"><input name="x"><button>ok</button><textarea></textarea><select></select></form>'.
			'<style>p{}</style><link rel="stylesheet" href="https://evil.example.org/a.css"><meta http-equiv="refresh" content="0"><base href="https://evil.example.org/">'.
			'<object data="x"></object><embed src="x">'.
			'<p>c</p>',
			'<p>a</p><div class="editor-video"></div><div class="editor-video"><iframe src="https://www.youtube-nocookie.com/embed/abcdefghijk?rel=0"></iframe></div><p>c</p>'
		);

	}

	/**
	 * Une <iframe> n'est gardée que sous un `.editor-video` HTML, en https, et reconnue par la liste des hébergeurs.
	 */
	public function testAFrameIsKeptOnlyForAKnownVideo(): void {

		$video = '<iframe src="https://www.youtube-nocookie.com/embed/abcdefghijk?rel=0"></iframe>';

		$this->assertCleaned(
			'<div class="editor-video"><iframe src="https://evil.example.org/embed/abcdefghijk"></iframe></div>'.
			'<div class="editor-video"><iframe src="http://www.youtube.com/embed/abcdefghijk"></iframe></div>'.
			'<div class="editor-other">'.$video.'</div>'.
			'<svg><a class="editor-video">'.$video.'</a></svg>'.
			'<div class="editor-video">'.$video.'</div>',
			'<div class="editor-video"></div><div class="editor-video"></div><div class="editor-other"></div><svg><a class="editor-video"></a></svg><div class="editor-video">'.$video.'</div>'
		);

		$this->assertEquals($this->toTree('<div class="editor-video"></div>'), $this->clean('<div class="editor-video">'.$video.'</div>', video: FALSE), 'sans la liste des hébergeurs, la vidéo part');

	}

	public function testCommentsAreRemoved(): void {

		$this->assertCleaned(
			'<!-- a --><p>b<!--<img src=x onerror=alert(1)>--></p><div><span>c<!-- d --></span></div>',
			'<p>b</p><div><span>c</span></div>'
		);

	}

	public function testAnSvgKeepsOnlyWhatTheQuoteIconUses(): void {

		$this->assertCleaned(
			'<svg class="asset-icon" onload="alert(1)"><use xlink:href="javascript:alert(1)"></use><animate attributeName="href" to="javascript:alert(1)"></animate><set attributeName="href" to="javascript:alert(1)"></set></svg>',
			'<svg class="asset-icon"><use></use></svg>'
		);

	}

	private function assertCleaned(string $html, string $expected): void {
		$this->assertEquals($this->toTree($expected), $this->clean($html), $html);
	}

	/**
	 * L'arbre de `$html` : un texte, un commentaire `{comment}`, ou un élément `{tag, attributes: [[nom, valeur]], children}`.
	 */
	private function toTree(string $html): array {

		$dom = new \DOMDocument();
		$dom->loadHTML('<?xml encoding="utf-8"?><body><div id="draft">'.$html.'</div></body>', LIBXML_NOERROR);

		return $this->readChildren($dom->getElementById('draft'));

	}

	private function readChildren(\DOMNode $node): array {

		$children = [];

		foreach($node->childNodes as $childNode) {

			if($childNode instanceof \DOMText) {
				$children[] = $childNode->data;
			} else if($childNode instanceof \DOMComment) {
				$children[] = ['comment' => $childNode->data];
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
	 * `EditorDraft.clean()` sur l'arbre de `$html`, avec la liste des hébergeurs de vidéo que pose `EditorUi::init()`
	 * quand `$video`. Le <template> du test reçoit l'arbre en JSON au lieu du HTML, et ses nœuds ne portent que ce que
	 * lit le nettoyage.
	 */
	private function clean(string $html, bool $video = TRUE): array {

		$script = '
			const vm = require("vm");
			const fs = require("fs");

			const noop = new Proxy(function() {}, {
				get: (target, name) => (name === Symbol.toPrimitive) ? () => "" : noop,
				apply: () => noop,
				construct: () => noop
			});

			const descendants = parent => parent.childNodes.flatMap(child => (child.nodeType === 1) ? [child, ...descendants(child)] : []);

			const build = (items, parent, parentElement) => items.map(item => {

				if(typeof item === "string") {
					return item;
				}

				if(item.comment !== undefined) {

					const comment = {
						nodeType: 8,
						data: item.comment,
						remove: () => parent.childNodes = parent.childNodes.filter(child => child !== comment)
					};

					return comment;

				}

				const node = {
					nodeType: 1,
					localName: item.tag,
					namespaceURI: (item.tag === "svg" || parentElement?.namespaceURI === "http://www.w3.org/2000/svg") ? "http://www.w3.org/2000/svg" : "http://www.w3.org/1999/xhtml",
					attributes: item.attributes.map(([name, value]) => ({name: name, value: value})),
					parentElement: parentElement,
					classList: {
						contains: name => (node.attributes.find(attribute => attribute.name === "class")?.value ?? "").split(" ").includes(name)
					},
					getAttribute: name => node.attributes.find(attribute => attribute.name === name)?.value ?? null,
					removeAttribute: name => node.attributes = node.attributes.filter(attribute => attribute.name !== name),
					remove: () => parent.childNodes = parent.childNodes.filter(child => child !== node)
				};

				node.childNodes = build(item.children, node, node);

				return node;

			});

			const dump = parent => parent.childNodes.map(child => (typeof child === "string") ? child : (child.nodeType === 8) ? {comment: child.data} : {
				tag: child.localName,
				attributes: child.attributes.map(attribute => [attribute.name, attribute.value]),
				children: dump(child)
			});

			const template = () => {

				const content = {
					querySelectorAll: selector => (selector === "*") ? descendants(content) : noop
				};

				return {
					content: content,
					set innerHTML(json) {
						content.childNodes = build(JSON.parse(json), content, null);
					}
				};

			};

			const context = vm.createContext({
				document: new Proxy({}, {
					get: (target, name) => (name === "createElement") ? (tag => (tag === "template") ? template() : noop) : noop
				}),
				window: noop,
				Lime: noop,
				Node: {COMMENT_NODE: 8}
			});

			const {EditorDraft, Editor} = vm.runInContext(fs.readFileSync('.json_encode(LIME_DIRECTORY.'/framework/editor/static/js/editor.js').', "utf8") +"\n;({EditorDraft, Editor})", context);

			Editor.conf = '.($video ? '{video: '.json_encode(EditorSetting::VIDEO).'}' : '{}').';

			process.stdout.write(JSON.stringify(dump(EditorDraft.clean('.json_encode(json_encode($this->toTree($html))).'))));
		';

		return $this->evalNode($script) ?? [];

	}

}
?>
