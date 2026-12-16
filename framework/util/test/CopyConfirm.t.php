<?php
namespace util;

/**
 * La confirmation d'une copie par `doCopy()` (lime.js) : une pastille de deux secondes dit le message, et l'icône du
 * presse-papiers devient la coche le même temps, libellé gardé ; un élément sans icône et une entrée de menu, que le
 * clic referme, ne changent pas. Un message vide, celui d'un bouton réduit à son icône, n'ouvre pas de pastille.
 *
 * `doCopy()` et `String.prototype.encode()` tournent dans node, extraites telles quelles de lime.js, sur des
 * doublures du porteur, du presse-papiers et de `Lime.Alert.showToast()`. La fermeture du menu et la pastille
 * affichée s'éprouvent dans Chrome.
 *
 * Une copie posée sur un élément qui envoie aussi (`data-ajax`) copie avant l'envoi : le clic traverse les écouteurs
 * de window en capture, puis les délégués de document, puis la cible, comme dans un navigateur, sur l'élément que rend
 * `TextUi::copy()`, avec les écouteurs extraits de lime.js et le délégué `[data-ajax]` de ajax.js.
 *
 * Lancement : dev/test package=util file=CopyConfirm
 */
class CopyConfirmTest extends \Test {

	public function testAMenuItemConfirmsByAToast() {

		foreach([FALSE, TRUE] as $icon) {

			$result = $this->play(TRUE, 'Lien copié', $icon);
			$label = ($icon ? '<clipboard> ' : '').'Copier le lien';

			$this->assertEquals(['https://exemple/sujet/1'], $result['copied'] ?? NULL, 'le texte du porteur part au presse-papiers');
			$this->assertEquals([['message' => 'Lien copié', 'key' => 'copy', 'duration' => 2000]], $result['toasts'] ?? NULL, 'une pastille de deux secondes dit le message');
			$this->assertEquals([$label, FALSE], [$result['during'] ?? NULL, $result['marked'] ?? NULL], 'l\'entrée du menu ne change pas, icône comprise');

		}

	}

	/**
	 * L'icône du presse-papiers devient la coche, le libellé reste ; sans icône, rien ne change dans l'élément, comme le
	 * code d'une invitation, qui est le texte copié lui-même. La pastille confirme dans les deux cas.
	 */
	public function testAButtonConfirmsInItself() {

		$result = $this->play(FALSE, 'Lien copié', TRUE);

		$this->assertEquals(['https://exemple/sujet/1'], $result['copied'] ?? NULL, 'le texte du porteur part au presse-papiers');
		$this->assertEquals([['message' => 'Lien copié', 'key' => 'copy', 'duration' => 2000]], $result['toasts'] ?? NULL, 'avec une icône, une pastille de deux secondes dit le message');
		$this->assertEquals(['<icon> Copier le lien', TRUE], [$result['during'] ?? NULL, $result['marked'] ?? NULL], 'la coche prend la place de l\'icône, le libellé reste');
		$this->assertEquals('<clipboard> Copier le lien', $result['after'] ?? NULL, 'puis l\'icône revient');

		$result = $this->play(FALSE, 'Code copié', FALSE);

		$this->assertEquals(['https://exemple/sujet/1'], $result['copied'] ?? NULL, 'sans icône, le texte du porteur part au presse-papiers');
		$this->assertEquals([['message' => 'Code copié', 'key' => 'copy', 'duration' => 2000]], $result['toasts'] ?? NULL, 'sans icône, la pastille seule confirme');
		$this->assertEquals(['Copier le lien', FALSE], [$result['during'] ?? NULL, $result['marked'] ?? NULL], 'sans icône, l\'élément ne change pas');
		$this->assertEquals('Copier le lien', $result['after'] ?? NULL, 'ni après');

	}

	/**
	 * Un bouton réduit à son icône prend un message vide : la coche seule confirme, sans pastille.
	 */
	public function testAnEmptyMessageOpensNoToast() {

		$result = $this->play(FALSE, '', TRUE, '');

		$this->assertEquals([], $result['toasts'] ?? NULL, 'aucune pastille');
		$this->assertEquals(['<icon> ', TRUE], [$result['during'] ?? NULL, $result['marked'] ?? NULL], 'la coche à la place de l\'icône');

	}

	/**
	 * Deux clics avant que la première copie se résolve copient deux fois, mais le second ne trouve plus l'icône : le
	 * bouton reprend bien son contenu d'avant. Les deux pastilles demandées portent la même clé, et showToast() garde la
	 * seconde à la place de la première, ce qui se voit dans Chrome.
	 */
	public function testASecondClickBeforeTheCopyKeepsTheLabel() {

		$result = $this->play(FALSE, 'Lien copié', TRUE, clicks: 2);

		$this->assertEquals(2, count($result['copied'] ?? []), 'deux copies');
		$this->assertEquals(['copy', 'copy'], array_column($result['toasts'] ?? [], 'key'), 'deux pastilles sous la même clé');
		$this->assertEquals(['<icon> Copier le lien', TRUE], [$result['during'] ?? NULL, $result['marked'] ?? NULL], 'une seule coche');
		$this->assertEquals('<clipboard> Copier le lien', $result['after'] ?? NULL, 'puis l\'icône revient, et non la coche');

	}

	/**
	 * « J'accepte » de l'adresse de dépôt (`company\ProofAddressUi::accept()`) copie l'adresse et poste l'acceptation
	 * du même clic. Le délégué `[data-ajax]` arrête la propagation : la copie part avant lui, ou elle ne part pas.
	 */
	public function testACopyThatPostsCopiesFirst() {

		$result = $this->click(['data-ajax' => '/company/proofAddress:doAccept']);

		$this->assertEquals(['copie adresse@depot.example.org', 'envoi /company/proofAddress:doAccept'], $result['log'] ?? NULL, 'l\'adresse se copie, puis l\'acceptation part');

	}

	/**
	 * Sous `data-confirm`, la copie part avant la question, et la question avant l'envoi. Une question refusée garde
	 * la copie faite et n'envoie rien.
	 */
	public function testACopyThatConfirmsCopiesBeforeAsking() {

		$result = $this->click(['data-ajax' => '/company/proofAddress:doAccept', 'data-confirm' => 'Accepter ?']);

		$this->assertEquals(['copie adresse@depot.example.org', 'question Accepter ?', 'envoi /company/proofAddress:doAccept'], $result['log'] ?? NULL, 'la copie, la question, puis l\'envoi');

		$result = $this->click(['data-ajax' => '/company/proofAddress:doAccept', 'data-confirm' => 'Accepter ?'], confirm: FALSE);

		$this->assertEquals(['copie adresse@depot.example.org', 'question Accepter ?'], $result['log'] ?? NULL, 'refusée, la copie reste faite et rien ne part');

	}

	/**
	 * Une copie sans envoi part de même, et un clic sur un enfant de l'élément copie aussi. Collée dans un éditeur, elle
	 * ne copie pas : un fragment pris sur une autre page ne pose rien dans le presse-papiers de qui le clique.
	 */
	public function testACopyCopiesOnceAndNotUnderAnEditor() {

		$this->assertEquals(['copie adresse@depot.example.org'], $this->click([])['log'] ?? NULL, 'une copie seule copie une fois');
		$this->assertEquals(['copie adresse@depot.example.org'], $this->click([], child: TRUE)['log'] ?? NULL, 'un clic sur un enfant de l\'élément copie aussi');
		$this->assertEquals([], $this->click([], editable: TRUE)['log'] ?? NULL, 'sous un éditeur, rien ne se copie');

	}

	/**
	 * Le message est un texte, posé dans le bouton comme texte : la pastille, qui le pose en HTML, le reçoit échappé.
	 */
	public function testTheToastMessageIsEscaped() {

		$result = $this->play(TRUE, 'Copié <b>"ici"</b> & là', FALSE);

		$this->assertEquals('Copié &lt;b&gt;&quot;ici&quot;&lt;/b&gt; &amp; là', $result['toasts'][0]['message'] ?? NULL, 'le message passe échappé');

	}

	/**
	 * Un clic sur un porteur, dans un menu ou non, avec ou sans l'icône du presse-papiers devant `$label`, qui porte
	 * `$message`. Rend le texte copié, les pastilles demandées, le contenu du porteur une fois la copie faite et après
	 * les deux secondes, et s'il est marqué copié. `$clicks` clics partent dans le même tour, avant qu'aucune copie se
	 * résolve.
	 */
	private function play(bool $menu, string $message, bool $icon, string $label = 'Copier le lien', int $clicks = 1): array {

		$source = file_get_contents(LIME_DIRECTORY.'/framework/util/static/js/lime.js');
		$sources = '';

		foreach(["\nfunction doCopy(target) {" => "\n}\n", "\nString.prototype.encode = function() {" => "\n}\n"] as $head => $tail) {

			$start = strpos($source, $head);
			$end = ($start === FALSE) ? FALSE : strpos($source, $tail, $start);

			if($this->assertDecorPresent($start !== FALSE and $end !== FALSE, 'lime.js déclare '.trim($head, "\n {(")) === FALSE) {
				return [];
			}

			$sources .= substr($source, $start, $end - $start + strlen($tail));

		}

		$script = '
			const vm = require("vm");

			const copied = [];
			const toasts = [];
			const timers = [];

			// L\'icône est un enfant direct du porteur, comme la pose TextUi::copy() : sa doublure réécrit le contenu du
			// porteur quand elle est remplacée. append() reste, pour qu\'un doCopy() qui écrirait le message dans le
			// porteur rougisse sur les attendus au lieu de lever
			const target = {
				dataset: {copySelector: "#url", message: '.json_encode($message).'},
				innerHTML: '.json_encode(($icon ? '<clipboard> ' : '').$label).',
				append(text) { this.innerHTML += text; },
				closest: selector => (selector === ".dropdown-list" && '.json_encode($menu).') ? {} : null,
				querySelector: selector => (selector === ":scope > .asset-icon-clipboard" && target.innerHTML.startsWith("<clipboard>")) ? {
					set outerHTML(html) { target.innerHTML = html + target.innerHTML.slice("<clipboard>".length); }
				} : null
			};

			const context = vm.createContext({
				navigator: {clipboard: {writeText: text => { copied.push(text); return Promise.resolve(); }}},
				qs: selector => selector === "#url" ? {textContent: "https://exemple/sujet/1"} : null,
				setTimeout: callback => timers.push(callback),
				Lime: {
					Asset: {icon: () => "<icon>"},
					Alert: {showToast: options => toasts.push(options)}
				}
			});

			vm.runInContext('.json_encode($sources).', context);

			(async () => {

				for(let click = 0; click < '.$clicks.'; click++) {
					context.doCopy(target);
				}
				await new Promise(resolve => setImmediate(resolve));

				const during = target.innerHTML;
				const marked = target.dataset.copied !== undefined;

				timers.splice(0).forEach(callback => callback());

				process.stdout.write(JSON.stringify({copied: copied, toasts: toasts, during: during, marked: marked, after: target.innerHTML}));

			})();
		';

		return $this->evalNode($script) ?? [];

	}

	/**
	 * Un clic sur l'élément que rend `TextUi::copy()` avec `$attributes`, ou sur un enfant de lui, sous un éditeur ou
	 * non, `$confirm` répondu à `data-confirm`. Le clic traverse les écouteurs de window en capture, puis les délégués
	 * de document en capture, dans l'ordre de chargement (lime.js, puis ajax.js), puis l'écouteur écrit sur la cible,
	 * tant que rien n'a arrêté la propagation. Rend le journal : `copie <texte>`, `question <texte>`, `envoi <adresse>`.
	 */
	private function click(array $attributes, bool $child = FALSE, bool $editable = FALSE, bool $confirm = TRUE): array {

		$html = TextUi::copy('#proof-address-accept', 'Adresse copiée', 'J\'accepte', 'btn btn-primary', FALSE, attributes: $attributes);

		if(
			$this->assertDecorPresent(preg_match('/^<a\s([^>]*)>/', $html, $tag) === 1, 'TextUi::copy() rend un a') === FALSE or
			$this->assertDecorPresent(preg_match_all('/([a-z-]+)="([^"]*)"/', $tag[1], $pairs, PREG_SET_ORDER) > 0, 'TextUi::copy() rend des attributs') === FALSE
		) {
			return [];
		}

		$element = [];

		foreach($pairs as [, $name, $value]) {
			$element[$name] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5);
		}

		$sources = '';

		$parts = [
			'framework/util/static/js/lime.js' => [
				"\nString.prototype.encode = function() {" => "\n}\n",
				"\nNode.prototype.delegateEventListener = function(" => "\n};\n",
				"\nfunction isUnderEditable(node) {" => "\n}\n",
				"\nfunction doCopy(target) {" => "\n}\n",
				// L'écouteur de la copie, s'il existe : sans lui, la copie ne part que de l'attribut onclick de la cible
				"\nwindow.addEventListener('click', " => NULL,
				"\ndocument.delegateEventListener('click', '[data-confirm]', function(e) {" => "\n});\n"
			],
			'framework/util/static/js/ajax.js' => [
				"\ndocument.delegateEventListener('click', '[data-ajax]', function(e) {" => "\n});\n"
			]
		];

		foreach($parts as $file => $heads) {

			$source = file_get_contents(LIME_DIRECTORY.'/'.$file);

			foreach($heads as $head => $tail) {

				$start = strpos($source, $head);

				if($tail === NULL) {

					if($start !== FALSE) {
						$end = strpos($source, "\n}, true);\n", $start);
						$sources .= ($end === FALSE) ? '' : substr($source, $start, $end - $start + strlen("\n}, true);\n"));
					}

					continue;

				}

				$end = ($start === FALSE) ? FALSE : strpos($source, $tail, $start);

				if($this->assertDecorPresent($start !== FALSE and $end !== FALSE, $file.' déclare '.trim($head, "\n {(")) === FALSE) {
					return [];
				}

				$sources .= substr($source, $start, $end - $start + strlen($tail));

			}

		}

		$script = '
			const vm = require("vm");

			const log = [];
			const windowListeners = [];
			const documentListeners = [];

			// Un élément réduit à ce que lisent les écouteurs : ses attributs, son dataset, son parent, matches() et
			// closest() sur des sélecteurs d\'attribut ou de classe. Un autre sélecteur lève, pour qu\'un écouteur qui en
			// lirait un se relise ici au lieu de passer à vide
			class Element {

				constructor(attributes, parentNode) {
					this.attributes = attributes;
					this.parentNode = parentNode;
					this.innerHTML = "";
					this.dataset = {};
					Object.entries(attributes)
						.filter(([name]) => name.startsWith("data-"))
						.forEach(([name, value]) => this.dataset[name.slice(5).replace(/-([a-z])/g, (all, letter) => letter.toUpperCase())] = value);
				}

				getAttribute(name) {
					return this.attributes[name] ?? null;
				}

				hasAttribute(name) {
					return name in this.attributes;
				}

				matches(selector) {
					return selector.split(",").some(one => {
						one = one.trim();
						let match;
						if((match = one.match(/^\[([a-z-]+)\]$/)) !== null) {
							return match[1] in this.attributes;
						}
						if((match = one.match(/^\[([a-z-]+)="([^"]*)"\]$/)) !== null) {
							return this.attributes[match[1]] === match[2];
						}
						if((match = one.match(/^\.([a-z-]+)$/)) !== null) {
							return (this.attributes.class ?? "").split(" ").includes(match[1]);
						}
						throw new Error("sélecteur non doublé : "+ one);
					});
				}

				closest(selector) {
					for(let node = this; node instanceof Element; node = node.parentNode) {
						if(node.matches(selector)) {
							return node;
						}
					}
					return null;
				}

				querySelector() {
					return null;
				}

				post() {
				}

			}

			class Node {

				addEventListener(type, listener, options) {
					documentListeners.push({type: type, listener: listener, capture: options === true || options?.capture === true});
				}

			}

			const document = new Node();
			const root = new Element('.json_encode($editable ? ['contenteditable' => 'true'] : (object)[]).', document);
			const element = new Element('.json_encode($element).', root);
			const target = '.json_encode($child).' ? new Element({class: "asset-icon"}, element) : element;

			class Query {

				constructor() {
					this.address = null;
				}

				url(address) {
					this.address = address;
					return this;
				}

				method() {
					return this;
				}

				body() {
					return this;
				}

				fetch() {
					log.push("envoi "+ this.address);
					return Promise.resolve();
				}

			}

			const context = vm.createContext({
				Node: Node,
				Element: Element,
				document: document,
				window: {addEventListener: (type, listener, capture) => windowListeners.push({type: type, listener: listener, capture: capture === true})},
				navigator: {clipboard: {writeText: text => { log.push("copie "+ text); return Promise.resolve(); }}},
				qs: selector => selector === "#proof-address-accept" ? {textContent: "adresse@depot.example.org"} : null,
				confirm: question => { log.push("question "+ question); return '.json_encode($confirm).'; },
				setTimeout: () => {},
				startWaiter: () => () => {},
				evalClass: () => Query,
				Ajax: {Query: Query},
				URLSearchParams: URLSearchParams,
				Lime: {
					Asset: {icon: () => "<icon>"},
					Alert: {showToast: () => {}, hideToast: () => {}}
				}
			});

			vm.runInContext('.json_encode($sources).', context);

			// Le clic, comme le navigateur le propage : window en capture, document en capture, puis la cible, dont
			// l\'attribut onclick appelle doCopy(this) quand l\'élément le porte
			const event = {
				target: target,
				stopped: false,
				immediate: false,
				preventDefault() {},
				stopPropagation() { this.stopped = true; },
				stopImmediatePropagation() { this.stopped = true; this.immediate = true; }
			};

			for(const one of windowListeners.filter(one => one.type === "click" && one.capture)) {
				if(event.immediate) {
					break;
				}
				one.listener.call(context.window, event);
			}

			if(event.stopped === false) {
				for(const one of documentListeners.filter(one => one.type === "click" && one.capture)) {
					if(event.immediate) {
						break;
					}
					one.listener.call(document, event);
				}
			}

			if(event.stopped === false && element.getAttribute("onclick") === "doCopy(this)") {
				context.doCopy(element);
			}

			(async () => {

				await new Promise(resolve => setImmediate(resolve));

				process.stdout.write(JSON.stringify({log: log}));

			})();
		';

		return $this->evalNode($script) ?? [];

	}

}
?>
