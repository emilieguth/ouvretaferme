<?php
namespace thirdParty;

/**
 * La recherche d'un SIREN ou d'un SIRET dans l'annuaire de l'administration (`MainPlace.querySiren()` et
 * `querySiret()`, main/main/static/js/place.js), dans chaque formulaire qui saisit le numéro d'un tiers : la
 * modification rapide en bulle, l'ajout et la modification d'un tiers, et le panneau qui paramètre la facturation
 * électronique d'un client. Le bloc trouvé s'affiche partout, et « Utiliser ces informations » seulement quand le
 * formulaire porte un champ que le bouton remplit, le pays compris ; un clic remplit alors ces champs-là.
 *
 * Le formulaire est celui que rend le produit (`FormUi::quick()`, `ThirdPartyUi::create()` et `update()`,
 * `CustomerUi::updateForElectronicAddress()`), lu par DOMDocument puis monté dans node sur des doublures
 * d'éléments. La classe `MainPlace` et les méthodes d'élément qu'elle appelle (`qs()`, `firstParent()`, `hide()`,
 * `removeHide()`) sont extraites telles quelles de place.js et de lime.js ; la frappe passe par l'attribut oninput
 * du champ, le clic par l'attribut onclick du bouton. La route `/main/place:siren` (ou `:siret`) est doublée par une
 * réponse de la forme que rend l'annuaire, sur un numéro de la série fictive, sans appel au service.
 *
 * L'affichage du bloc, la mise en page et le pays choisi à l'écran s'éprouvent dans Chrome.
 *
 * Lancement : dev/test package=thirdParty file=CompanyFound
 */
class CompanyFoundTest extends \Test {

	const RESULT = [
		'siren' => '000000018',
		'siret' => '00000001800002',
		'legalName' => 'Coopérative des Essais',
		'legalStreet1' => '1 chemin des Essais',
		'legalStreet2' => NULL,
		'legalPostcode' => '05000',
		'legalCity' => 'Gap',
	];

	public function tearDown() {

		\structure\Structure::resetConnected();

		parent::tearDown();

	}

	/**
	 * La bulle ne porte que le numéro et les champs cachés de la modification rapide : le bloc trouvé s'y affiche,
	 * sans bouton, puisqu'il n'a rien à remplir, et sans erreur.
	 */
	public function testTheQuickFormShowsTheBlockWithoutButton() {

		foreach(['siren' => '000000018', 'siret' => '00000001800002'] as $property => $number) {

			$result = $this->play(new \util\FormUi()->quick($this->getThirdParty(), $property), $property, $number);

			$this->assertEquals([], $result['errors'] ?? NULL, $property.' en bulle : aucune erreur');
			$this->assertEquals('/main/place:'.$property.'?'.$property.'='.$number, $result['url'] ?? NULL, $property.' en bulle : la recherche part');
			$this->assertEquals([TRUE, 'Coopérative des Essais'], [$result['found'] ?? NULL, $result['name'] ?? NULL], $property.' en bulle : le bloc trouvé s\'affiche avec la raison sociale');
			$this->assertFalse($result['button'] ?? TRUE, $property.' en bulle : pas de bouton, rien à remplir');

		}

	}

	/**
	 * L'ajout d'un tiers ne porte pas d'adresse (`ThirdPartyLib::getPropertiesCreate()`) : le bouton remplit la raison
	 * sociale, le nom encore vide, l'autre numéro et le pays.
	 */
	public function testTheCreateFormFillsWhatItHas() {

		$eStructure = $this->getStructure();

		if($eStructure->empty()) {
			return;
		}

		$panel = new ThirdPartyUi()->create($eStructure, $this->getThirdParty(), new \proof\Proof());
		$result = $this->play($panel->body, 'siren', '000000018');

		$this->assertEquals([], $result['errors'] ?? NULL, 'aucune erreur');
		$this->assertTrue($result['button'] ?? FALSE, 'le bouton s\'affiche');
		$this->assertEquals([
			'legalName' => 'Coopérative des Essais',
			'name' => 'Coopérative des Essais',
			'siret' => '00000001800002',
			'country' => '75'
		], array_intersect_key($result['after'] ?? [], array_flip(['legalName', 'name', 'siret', 'country'])), 'raison sociale, nom, SIRET et pays remplis');
		$this->assertTrue($result['closed'] ?? FALSE, 'le bloc se referme');

	}

	/**
	 * La modification d'un tiers pose son adresse sous le préfixe `legal` et son pays sans préfixe : le bouton remplit
	 * les deux, vide le code INSEE de l'ancienne commune et garde le nom déjà saisi.
	 */
	public function testTheUpdateFormFillsTheAddress() {

		$eStructure = $this->getStructure();

		if($eStructure->empty()) {
			return;
		}

		$eThirdParty = $this->getThirdParty();
		$eThirdParty['name'] = 'Associé';
		$eThirdParty['legalCityCode'] = '75056';

		foreach(['siren' => '000000018', 'siret' => '00000001800002'] as $property => $number) {

			$panel = new ThirdPartyUi()->update($eStructure, $eThirdParty);
			$result = $this->play($panel->body, $property, $number);

			$this->assertEquals([], $result['errors'] ?? NULL, $property.' : aucune erreur');
			$this->assertTrue($result['button'] ?? FALSE, $property.' : le bouton s\'affiche');
			$this->assertEquals([
				'legalName' => 'Coopérative des Essais',
				'name' => 'Associé',
				'legalStreet1' => '1 chemin des Essais',
				'legalStreet2' => '',
				'legalPostcode' => '05000',
				'legalCity' => 'Gap',
				'legalCityCode' => '',
				'country' => '75',
			], array_intersect_key($result['after'] ?? [], array_flip(['legalName', 'name', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCityCode', 'country'])), $property.' : raison sociale, adresse et pays remplis, code INSEE de l\'ancienne commune vidé, nom gardé');

		}

	}

	/**
	 * Le panneau de la facturation électronique d'un client ne porte que le SIRET et le pays de facturation : le
	 * bouton reste, et ne remplit que le pays.
	 */
	public function testTheElectronicInvoicingPanelFillsTheCountry() {

		$eCustomer = new \selling\Customer([
			'id' => 1,
			'type' => \selling\Customer::PRO,
			'name' => 'Client',
			'legalName' => 'Client',
			'siret' => NULL,
			'invoiceCountry' => new \user\Country(),
		]);

		$panel = new \selling\CustomerUi()->updateForElectronicAddress($eCustomer);
		$result = $this->play($panel->body, 'siret', '00000001800002');

		$this->assertEquals([], $result['errors'] ?? NULL, 'aucune erreur');
		$this->assertTrue($result['button'] ?? FALSE, 'le bouton s\'affiche');
		$this->assertEquals('75', $result['after']['invoiceCountry'] ?? NULL, 'le pays de facturation est rempli');
		$this->assertEquals('00000001800002', $result['after']['siret'] ?? NULL, 'le SIRET reste celui saisi');

	}

	/**
	 * Mon compte d'un client professionnel pose son adresse sous le préfixe `delivery`, comme son inscription, qui
	 * décrit le SIRET de la même façon (`\user\UserUi::querySiret()`). Aucun compte du décor n'est professionnel :
	 * le formulaire se rend ici sur un compte en mémoire.
	 */
	public function testTheProAccountFillsTheDeliveryAddress() {

		$eUser = new \user\User([
			'id' => 1,
			'type' => \user\User::PRO,
			'email' => 'compte@example.org',
			'firstName' => 'Camille',
			'lastName' => 'Essai',
			'phone' => NULL,
			'birthDate' => NULL,
			'sex' => NULL,
			'siret' => NULL,
			'legalName' => NULL,
			'deliveryStreet1' => NULL,
			'deliveryStreet2' => NULL,
			'deliveryPostcode' => NULL,
			'deliveryCity' => NULL,
			'deliveryCountry' => new \user\Country(),
			'invoiceStreet1' => NULL,
			'invoiceStreet2' => NULL,
			'invoicePostcode' => NULL,
			'invoiceCity' => NULL,
			'invoiceCountry' => new \user\Country(),
		]);

		$result = $this->play(new \user\UserUi()->update($eUser), 'siret', '00000001800002');

		$this->assertEquals([], $result['errors'] ?? NULL, 'aucune erreur');
		$this->assertTrue($result['button'] ?? FALSE, 'le bouton s\'affiche');
		$this->assertEquals([
			'legalName' => 'Coopérative des Essais',
			'deliveryStreet1' => '1 chemin des Essais',
			'deliveryPostcode' => '05000',
			'deliveryCity' => 'Gap',
			'invoiceStreet1' => '',
		], array_intersect_key($result['after'] ?? [], array_flip(['legalName', 'deliveryStreet1', 'deliveryPostcode', 'deliveryCity', 'invoiceStreet1'])), 'raison sociale et adresse de livraison remplies, adresse de facturation laissée');

	}

	private function getThirdParty(): ThirdParty {

		return new ThirdParty([
			'id' => 1,
			'structure' => new \structure\Structure(['id' => \structure\FixtureLib::F1]),
			'type' => ThirdParty::LEGAL,
			'name' => NULL,
			'legalName' => NULL,
			'siren' => NULL,
			'siret' => NULL,
			'vatNumber' => NULL,
			'country' => new \user\Country(),
			'legalStreet1' => NULL,
			'legalStreet2' => NULL,
			'legalPostcode' => NULL,
			'legalCity' => NULL,
			'legalCityCode' => NULL,
			'profession' => NULL,
			'contactName' => NULL,
			'contactEmail' => NULL,
			'contactPhone' => NULL,
			'supplierAccountNumber' => NULL,
			'customerAccountNumber' => NULL,
			'naf' => NULL,
			'user' => new \user\User(),
			// Ce que la page du tiers prépare pour le formulaire
			'cUser' => new \Collection(),
			'eFinancialYearAccrual' => new \financialYear\FinancialYear(),
			'supplierAccountNumberNext' => NULL,
			'customerAccountNumberNext' => NULL,
		]);

	}

	private function getStructure(): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F1)
			->get();

		// Les formulaires du tiers postent à l'adresse de la structure connectée (`StructureUi::urlConnected()`)
		if($this->assertDecorPresent($eStructure->notEmpty(), 'la structure F1 du décor existe')) {
			\structure\Structure::setConnected($eStructure);
		}

		return $eStructure;

	}

	/**
	 * Monte le premier formulaire de `$html` dans node, tape `$number` dans le champ `$property` par son attribut
	 * oninput, attend la réponse de la route doublée, puis clique « Utiliser ces informations » s'il s'affiche. Rend
	 * les erreurs levées, l'adresse demandée, si le bloc trouvé et le bouton s'affichent, la raison sociale du bloc,
	 * la valeur de chaque champ nommé après le clic et si le bloc s'est refermé.
	 */
	private function play(string $html, string $property, string $number): array {

		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>');

		$form = $document->getElementsByTagName('form')->item(0);

		if($this->assertDecorPresent($form !== NULL, 'le produit rend un formulaire') === FALSE) {
			return [];
		}

		// Chaque morceau garde son fichier et sa ligne, pour qu'une erreur se lise à sa place dans la source
		$sources = [];

		$parts = [
			'framework/util/static/js/lime.js' => [
				"\nNode.prototype.qs = function(" => "\n}\n",
				"\nElement.prototype.firstParent = function(" => "\n}\n",
				"\nElement.prototype.hide = function(" => "\n}\n",
				"\nElement.prototype.removeHide = function(" => "\n}\n",
			],
			'main/main/static/js/place.js' => [
				"\nclass MainPlace {" => "\n}\n",
			],
		];

		foreach($parts as $file => $heads) {

			$source = file_get_contents(LIME_DIRECTORY.'/'.$file);

			foreach($heads as $head => $tail) {

				$start = strpos($source, $head);
				$end = ($start === FALSE) ? FALSE : strpos($source, $tail, $start + 1);

				if($this->assertDecorPresent($start !== FALSE and $end !== FALSE, $file.' déclare '.trim($head, "\n {(")) === FALSE) {
					return [];
				}

				$sources[] = [
					'file' => basename($file),
					'line' => substr_count($source, "\n", 0, $start),
					'code' => substr($source, $start, $end - $start + strlen($tail)),
				];

			}

		}

		$script = '
			const vm = require("vm");

			const errors = [];
			const urls = [];

			// Une erreur se rend avec sa première ligne de pile, qui la situe dans place.js ou lime.js
			const describe = error => String(error) + ((error.stack ?? "").split("\n").find(line => line.trim().startsWith("at ")) ?? "");

			process.on("unhandledRejection", error => errors.push(describe(error)));

			class Node {
			}

			const document = new Node();

			// Un élément réduit à ce que lisent place.js et les méthodes extraites de lime.js : ses attributs, son
			// dataset, sa valeur, ses classes, querySelector() et matches() sur une suite de sélecteurs simples (balise,
			// classe, attribut) séparés par des espaces. Un autre sélecteur lève, pour qu\'il se relise ici au lieu de
			// passer à vide
			class Element extends Node {

				constructor(tree, parentNode) {
					super();
					this.tagName = tree.tag;
					this.attributes = tree.attributes;
					this.parentNode = parentNode;
					this.innerHTML = tree.text;
					this.value = tree.value;
					this.dataset = {};
					Object.entries(tree.attributes)
						.filter(([name]) => name.startsWith("data-"))
						.forEach(([name, value]) => this.dataset[name.slice(5).replace(/-([a-z])/g, (all, letter) => letter.toUpperCase())] = value);
					const classes = (tree.attributes.class ?? "").split(" ").filter(one => one !== "");
					this.classList = {
						add: one => classes.includes(one) ? null : classes.push(one),
						remove: one => classes.includes(one) ? classes.splice(classes.indexOf(one), 1) : null,
						contains: one => classes.includes(one)
					};
					this.children = tree.children.map(child => new Element(child, this));
				}

				// Comme dans un navigateur, un contenu nul se lit vide
				get innerHTML() {
					return this.html;
				}

				set innerHTML(html) {
					this.html = html === null ? "" : String(html);
				}

				getAttribute(name) {
					return this.attributes[name] ?? null;
				}

				matchesSimple(selector) {
					const parts = selector.match(/^([a-z0-9]*)((?:\.[a-zA-Z0-9_-]+|\[[a-z-]+(?:="[^"]*")?\])*)$/);
					if(parts === null) {
						throw new Error("sélecteur non doublé : "+ selector);
					}
					if(parts[1] !== "" && parts[1] !== this.tagName) {
						return false;
					}
					return (parts[2].match(/\.[a-zA-Z0-9_-]+|\[[a-z-]+(?:="[^"]*")?\]/g) ?? []).every(one => {
						if(one.startsWith(".")) {
							return this.classList.contains(one.slice(1));
						}
						const attribute = one.match(/^\[([a-z-]+)(?:="([^"]*)")?\]$/);
						return attribute[2] === undefined ? attribute[1] in this.attributes : this.attributes[attribute[1]] === attribute[2];
					});
				}

				matches(selector) {
					const chain = selector.trim().split(/\s+/);
					if(this.matchesSimple(chain.pop()) === false) {
						return false;
					}
					let node = this.parentNode;
					while(chain.length > 0) {
						if(node instanceof Element === false) {
							return false;
						}
						if(node.matchesSimple(chain[chain.length - 1])) {
							chain.pop();
						}
						node = node.parentNode;
					}
					return true;
				}

				querySelector(selector) {
					for(const child of this.children) {
						if(child.matches(selector)) {
							return child;
						}
						const found = child.querySelector(selector);
						if(found !== null) {
							return found;
						}
					}
					return null;
				}

				fields(values) {
					if(this.attributes.name !== undefined && ["input", "select"].includes(this.tagName)) {
						values[this.attributes.name] = String(this.value);
					}
					this.children.forEach(child => child.fields(values));
					return values;
				}

			}

			const form = new Element('.json_encode($this->getTree($form)).', document);

			class Query {

				url(address) {
					this.address = address;
					return this;
				}

				method() {
					return this;
				}

				fetch() {
					urls.push(this.address);
					return Promise.resolve({result: '.json_encode(self::RESULT + ['vatNumber' => NULL]).'});
				}

			}

			const context = vm.createContext({
				Node: Node,
				Element: Element,
				document: document,
				Ajax: {Query: Query},
				Event: class {}
			});

			'.json_encode($sources).'.forEach(part => vm.runInContext(part.code, context, {filename: part.file, lineOffset: part.line}));

			(async () => {

				const input = form.querySelector("input[name=\"'.$property.'\"]");
				input.value = '.json_encode($number).';

				context.element = input;
				vm.runInContext("(function() { "+ input.getAttribute("oninput") +" }).call(element)", context);

				await new Promise(resolve => setImmediate(resolve));
				await new Promise(resolve => setImmediate(resolve));

				const found = form.querySelector(".'.$property.'-found");
				const button = found.querySelector("a");
				const shown = found.classList.contains("hide") === false;
				const clickable = shown && button.classList.contains("hide") === false;

				if(clickable) {
					context.element = button;
					try {
						vm.runInContext("(function() { "+ button.getAttribute("onclick") +" }).call(element)", context);
					} catch(error) {
						errors.push(describe(error));
					}
				}

				process.stdout.write(JSON.stringify({
					errors: errors,
					url: urls[0] ?? null,
					found: shown,
					name: found.querySelector(".'.$property.'-name").innerHTML,
					button: clickable,
					after: form.fields({}),
					closed: found.classList.contains("hide")
				}));

			})();
		';

		return $this->evalNode($script) ?? [];

	}

	/**
	 * Un élément et ses enfants, avec ses attributs, son texte quand il n'a pas d'enfant, et sa valeur : celle de
	 * l'attribut d'un input, celle de l'option choisie d'un select.
	 */
	private function getTree(\DOMElement $node): array {

		$attributes = [];

		foreach($node->attributes as $attribute) {
			$attributes[$attribute->name] = $attribute->value;
		}

		$children = [];

		foreach($node->childNodes as $child) {
			if($child instanceof \DOMElement) {
				$children[] = $this->getTree($child);
			}
		}

		$value = '';

		if($node->tagName === 'input') {
			$value = $node->getAttribute('value');
		} else if($node->tagName === 'select') {
			foreach($node->getElementsByTagName('option') as $option) {
				if($option->hasAttribute('selected')) {
					$value = $option->getAttribute('value');
				}
			}
		}

		return [
			'tag' => $node->tagName,
			'attributes' => (object)$attributes,
			'children' => $children,
			'text' => $children === [] ? $node->textContent : '',
			'value' => $value,
		];

	}

}
?>
