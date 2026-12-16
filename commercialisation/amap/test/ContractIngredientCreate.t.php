<?php
namespace amap;

/**
 * Un produit se crée depuis l'exemple de panier d'une formule composée, sans quitter le panneau de
 * la formule : la création s'ouvre par-dessus, et le produit créé revient dans la recherche de
 * l'exemple, que `AmapContract.addIngredient()` écoute pour en faire une ligne.
 *
 * Ce qui s'y prouve :
 * 1. la recherche de l'exemple propose en dernier rang un lien qui ouvre la création avec le texte
 *    cherché et le champ à remplir au retour ; les autres recherches de produits mènent à la
 *    création seule ;
 * 2. la création reprend le nom cherché, garde le champ jusqu'à l'envoi, à travers le choix du
 *    profil, et ne propose pas « Produit composé », puisqu'un panier ne contient pas d'autre panier ;
 * 3. le produit créé depuis la recherche referme son panneau et se pose dans le champ d'où il vient,
 *    alors qu'une création ordinaire mène toujours à la fiche du produit ; la réponse tient quand le
 *    champ n'est plus là, après un rechargement de la page pendant la création ;
 * 4. le rang de création ne se propose pas quand un résultat porte déjà exactement le nom cherché,
 *    casse et espaces ignorés : il mènerait à un doublon que rien ne distingue dans l'exemple. Les
 *    autres recherches gardent leur rang de création seule ;
 * 5. un produit choisi ou créé devient une ligne de l'exemple dont la quantité prend le curseur.
 *
 * Les points 3 et 5 font tourner le JavaScript livré dans node, sur un document simulé : ce que le
 * navigateur exécute est ce qui est éprouvé, et pas une chaîne qui lui ressemble.
 *
 * Le décor des distributions n'apporte ici que sa transaction : le produit écrit par la route de
 * création s'annule avec la méthode.
 *
 * Lancement : dev/test package=amap file=ContractIngredientCreate
 */
class ContractIngredientCreateTest extends DistributionFixtureTest {

	const FIELD = 'amap-contract-ingredient-search';
	const QUERY = 'zzTest rhubarbe';

	public function testTheExampleSearchOffersToCreateTheProduct(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$eStructure = $this->getProducer();

		$body = $this->getSearchBody($eStructure);

		$this->assertEquals(['structure' => $eStructure['id'], 'withComposition' => 0, 'new' => 1, 'autocomplete' => self::FIELD], $body, 'la recherche de l\'exemple demande le rang de création, pour son propre champ');

		$results = $this->query($body + ['query' => self::QUERY]);
		$last = end($results);

		$this->assertEquals('link', $last['type'], 'le dernier rang est un lien');
		$this->assertEquals('/product/product:create?structure='.$eStructure['id'].'&name='.urlencode(self::QUERY).'&autocomplete='.self::FIELD.'&withComposition=0', $last['link'], 'il ouvre la création avec le texte cherché et le champ à remplir au retour');

		$results = $this->query(['structure' => $eStructure['id'], 'new' => 1, 'query' => self::QUERY]);
		$last = end($results);

		$this->assertEquals('/product/product:create?structure='.$eStructure['id'], $last['link'], 'la recherche d\'une vente mène toujours à la création seule');

	}

	public function testTheCreationKeepsTheSearchAndItsField(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$eStructure = $this->getProducer();

		$input = ['structure' => $eStructure['id'], 'name' => self::QUERY, 'autocomplete' => self::FIELD, 'withComposition' => '0'];

		$profiles = $this->createPanel($input)->body;

		$this->assertTrue(str_contains($profiles, 'href="'.encode('/product/product:create?structure='.$eStructure['id'].'&name='.urlencode(self::QUERY).'&autocomplete='.self::FIELD.'&withComposition=0&profile='.\product\Product::PRODUCT).'"'), 'le choix du profil garde le texte cherché et le champ');
		$this->assertFalse(str_contains($profiles, 'profile='.\product\Product::COMPOSITION), 'un panier ne contient pas d\'autre panier : le profil « Produit composé » n\'est pas proposé');
		$this->assertFalse(str_contains($profiles, 'profile='.\product\Product::BASKET), 'ni le type Panier');

		$panel = $this->createPanel($input + ['profile' => \product\Product::PRODUCT]);
		$form = $panel->dialogOpen.$panel->body;

		$this->assertEquals('panel-product-create', $panel->id, 'le panneau de création, que la réponse refermera');
		$this->assertTrue(str_contains($form, 'value="'.self::QUERY.'"'), 'le nom reprend le texte cherché');
		$this->assertTrue(str_contains($form, 'name="autocomplete" type="hidden" value="'.self::FIELD.'"'), 'le champ à remplir part avec le formulaire');

	}

	public function testTheCreatedProductReturnsToItsField(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$eStructure = $this->getProducer();

		$name = self::QUERY.' '.uniqid();

		$action = $this->executePageAction('product/product:doCreate', $this->getCreateInput($eStructure, $name) + ['autocomplete' => self::FIELD]);

		$this->assertTrue($action instanceof \ViewAction, 'la création depuis la recherche répond sans quitter l\'écran : '.($action === NULL ? 'aucune action' : get_class($action)));

		$eProduct = $this->getProductByName($eStructure, $name);

		$this->assertTrue($eProduct->notEmpty(), 'le produit est créé par la route du package product');

		if(($action instanceof \ViewAction) === FALSE or $eProduct->empty()) {
			return;
		}

		$instructions = json_encode($this->renderJson('product/product', 'doCreate', $action)->formatInstructions(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		$this->assertTrue(str_contains($instructions, '"closePanel",["#panel-product-create"]'), 'le panneau de création se referme : '.$instructions);
		$this->assertTrue(strpos($instructions, 'closePanel') < strpos($instructions, 'AutocompleteField.apply'), 'après la fermeture, pour que le champ soit celui du panneau resté ouvert');

		$action = $this->executePageAction('product/product:doCreate', $this->getCreateInput($eStructure, $name.' fiche'));

		$this->assertTrue($action instanceof \RedirectAction, 'une création ordinaire mène toujours à la fiche du produit');

	}

	public function testTheResponseHoldsWithoutItsField(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect($this->userProducer);

		$eStructure = $this->getProducer();

		$name = self::QUERY.' '.uniqid();

		$action = $this->executePageAction('product/product:doCreate', $this->getCreateInput($eStructure, $name) + ['autocomplete' => self::FIELD]);

		if($this->assertTrue($action instanceof \ViewAction, 'témoin : la création depuis la recherche répond sans quitter l\'écran') === FALSE) {
			return;
		}

		$code = $this->findEval($this->renderJson('product/product', 'doCreate', $action)->formatInstructions());

		$script = '
			const vm = require("vm");
			const run = (field) => {
				const applied = [];
				const context = vm.createContext({
					document: {getElementById: id => (id === '.json_encode(self::FIELD).' ? field : null)},
					AutocompleteField: {apply: (input, item) => applied.push([input.name, item.value])}
				});
				try {
					vm.runInContext('.json_encode($code).', context);
					return {applied: applied, error: null};
				} catch(e) {
					return {applied: applied, error: String(e)};
				}
			};
			process.stdout.write(JSON.stringify([run({name: "ingredient"}), run(null)]));
		';

		$result = $this->runNode($script);

		if($this->assertTrue(is_array($result), 'node rend son résultat') === FALSE) {
			return;
		}

		$eProduct = $this->getProductByName($eStructure, $name);

		$this->assertEquals(['applied' => [['ingredient', $eProduct['id']]], 'error' => NULL], $result[0], 'le champ présent, le produit créé s\'y pose');
		$this->assertEquals(['applied' => [], 'error' => NULL], $result[1], 'le champ disparu après un rechargement, la réponse ne lève rien : le produit est créé et le panneau refermé');

	}

	/**
	 * La règle se lit sur `ProductLib::hasName()`, que la route consulte : la recherche passe par un
	 * index plein texte, qui ne voit une ligne qu'une fois sa transaction validée, et le décor n'a aucun
	 * produit. Un produit créé ici ne serait donc jamais un résultat de la route.
	 */
	public function testAnExactNameIsNotOfferedAgain(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$cProduct = new \Collection([
			1 => new \product\Product(['id' => 1, 'name' => 'Rhubarbe']),
			2 => new \product\Product(['id' => 2, 'name' => 'Chou rave violet'])
		]);

		$this->assertTrue(\product\ProductLib::hasName($cProduct, 'Rhubarbe'), 'un résultat porte le nom cherché');
		$this->assertTrue(\product\ProductLib::hasName($cProduct, '  rhuBARBE '), 'casse et espaces autour ignorés');
		$this->assertTrue(\product\ProductLib::hasName($cProduct, 'chou  rave   violet'), 'espaces entre les mots ignorés');
		$this->assertFalse(\product\ProductLib::hasName($cProduct, 'Rhubarb'), 'un nom qui commence pareil n\'est pas le même');
		$this->assertFalse(\product\ProductLib::hasName($cProduct, 'Rhubarbe rouge'), 'ni un nom qui le prolonge');
		$this->assertFalse(\product\ProductLib::hasName(new \Collection(), 'Rhubarbe'), 'aucun résultat, aucun nom');

		$this->connect($this->userProducer);

		$eStructure = $this->getProducer();

		$results = $this->query(['structure' => $eStructure['id'], 'withComposition' => 0, 'new' => 1, 'autocomplete' => self::FIELD, 'query' => self::QUERY]);
		$last = end($results);

		$this->assertEquals('link', $last['type'], 'aucun résultat ne porte le nom cherché : la route garde le rang de création');

	}

	public function testTheNewLineTakesTheCursor(): void {

		$source = file_get_contents(LIME_DIRECTORY.'/commercialisation/amap/static/js/contract.js');

		$start = strpos($source, "class AmapContract {");
		$end = ($start === FALSE) ? FALSE : strpos($source, "\n}\n", $start);

		if($this->assertDecorPresent($start !== FALSE and $end !== FALSE, 'contract.js déclare la classe AmapContract') === FALSE) {
			return;
		}

		$script = '
			const vm = require("vm");
			const run = (existing) => {
				const focused = [];
				const lines = {};
				const line = product => ({qs: () => ({focus: () => focused.push(product)})});
				if(existing) {
					lines["12"] = line("12");
				}
				const context = vm.createContext({
					qs: selector => {
						const match = selector.match(/data-product="([^"]+)"/);
						return (match && lines[match[1]]) ? lines[match[1]] : null;
					},
					Ajax: {Query: class {
						url() { return this; }
						method() { return this; }
						fetch() { lines["12"] = line("12"); return Promise.resolve(); }
					}}
				});
				vm.runInContext('.json_encode(substr($source, $start, $end - $start + 2)).' + ";globalThis.AmapContract = AmapContract;", context);
				const input = {value: "x", dataset: {ingredientUrl: "/amap/contract:createProductIngredient?id=1"}, firstParent: () => ({})};
				context.AmapContract.addIngredient(input, "12");
				return new Promise(resolve => setTimeout(() => resolve({focused: focused, value: input.value}), 0));
			};
			Promise.all([run(false), run(true)]).then(result => process.stdout.write(JSON.stringify(result)));
		';

		$result = $this->runNode($script);

		if($this->assertTrue(is_array($result), 'node rend son résultat') === FALSE) {
			return;
		}

		$this->assertEquals(['focused' => ['12'], 'value' => ''], $result[0], 'la ligne neuve reçue, sa quantité prend le curseur et la recherche se vide');
		$this->assertEquals(['focused' => ['12'], 'value' => ''], $result[1], 'un produit déjà dans l\'exemple renvoie à sa quantité, comme avant');

	}

	/**
	 * La structure productrice du décor, pays vérifié : la création d'un produit refuse une structure
	 * dont le pays ne l'est pas (`validateVerified()`), et le décor n'en pose pas. Sans `build()`, qui
	 * vérifierait le pays saisi dans un formulaire : le test ne veut que l'état qui ouvre la création,
	 * et la transaction de la méthode l'annule.
	 */
	private function getProducer(): \structure\Structure {

		$eStructure = $this->getStructure($this->structureFirst);
		$eStructure['verifiedCountry'] = TRUE;

		\structure\StructureLib::update($eStructure, ['verifiedCountry']);

		$this->forgetSeed();

		return $eStructure;

	}

	/** Ce que le champ de recherche de l'exemple poste, lu sur son rendu. */
	private function getSearchBody(\structure\Structure $eStructure): array {

		$eContract = new Contract([
			'id' => 1,
			'producer' => new Producer(['producer' => $eStructure])
		]);

		$html = new \ReflectionMethod(ContractProductUi::class, 'getIngredientsField')->invoke(new ContractProductUi(), new \util\FormUi(), $eContract);

		preg_match('/data-autocomplete-body="([^"]*)"/', $html, $match);

		return json_decode(html_entity_decode($match[1] ?? '', ENT_QUOTES), TRUE) ?? [];

	}

	/** Les rangs que la recherche des produits rend, sur la vue de la route. */
	private function query(array $input): array {

		$action = $this->executePageAction('product/product:query', $input);

		return $this->renderJson('product/product', 'query', $action)->getOutput()['results'];

	}

	private function createPanel(array $input): \Panel {

		$action = $this->executePageAction('product/product:create', $input, 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$view = $this->getView('product/product', 'create');
		$template = new \ReflectionMethod(\View::class, 'getTemplate')->invoke($view);
		$template->setData($data);

		return new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

	}

	private function renderJson(string $request, string $name, \ViewAction $action): \AjaxTemplate {

		$view = $this->getView($request, $name);
		$template = new \AjaxTemplate();
		$template->setData(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		return $template;

	}

	/** Le POST du formulaire de création d'un produit simple, réduit aux champs utiles. */
	private function getCreateInput(\structure\Structure $eStructure, string $name): array {

		return [
			'structure' => $eStructure['id'],
			'profile' => \product\Product::PRODUCT,
			'name' => $name,
			'unit' => $this->inStructure($eStructure, fn() => \product\UnitLib::getOneByStructure($eStructure, 'unit'))['id'],
			'category' => '',
			'distribution' => \product\Product::PRODUCTION,
			'organic' => \product\Product::NO,
			'qualities' => [],
			'duplicateOf' => '',
			'private' => 1,
			'pro' => 0,
			'privatePrice' => 2.0,
			'vat' => $this->inStructure($eStructure, fn() => $eStructure->conf(\selling\Configuration::class)['defaultVat'])
		];

	}

	/** Le code que la réponse fait évaluer au navigateur, retrouvé parmi ses instructions. */
	private function findEval(array $instructions): string {

		$found = '';

		array_walk_recursive($instructions, function($value) use(&$found) {

			if(is_string($value) and str_contains($value, 'AutocompleteField')) {
				$found = $value;
			}

		});

		return $found;

	}

	/** Le JSON qu'un script écrit sur sa sortie, NULL s'il n'en écrit pas. */
	private function runNode(string $script): ?array {

		$process = proc_open(['node', '-'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		fwrite($pipes[0], $script);
		fclose($pipes[0]);
		$output = stream_get_contents($pipes[1]);
		$errors = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		$result = json_decode($output, TRUE);

		if(is_array($result) === FALSE) {
			$this->assertEquals('', $errors, 'node lève');
		}

		return is_array($result) ? $result : NULL;

	}

	private function getProductByName(\structure\Structure $eStructure, string $name): \product\Product {

		return $this->inStructure($eStructure, fn() => \product\Product::model()
			->select(\product\Product::getSelection())
			->whereStructure($eStructure)
			->whereName($name)
			->get());

	}

}
?>
