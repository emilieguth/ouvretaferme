<?php
namespace amap;

/**
 * Qui passe chaque porte d'un contrat ?
 *
 * Préparer un contrat s'ouvre au collectif (`Contract::canPrepare()`), le publier aussi quand il
 * l'a préparé (`Contract::canPublish()`), l'archiver s'ouvre au bureau une fois le contrat fini
 * (`Contract::canArchive()`), et composer ses lignes de produit s'ouvre au bureau et au référent
 * désigné quand le producteur autorise l'AMAP à gérer ses contrats (`Contract::canCompose()`). Le partage ne tient
 * qu'à trois choses que rien ne rappelle à celui qui ajoutera une route ou un droit : la paire que
 * chaque route de `ContractPage` valide, les `can*` que `Contract` surcharge, et l'absence de
 * `canUpdate()`, qui retombe sur `canWrite()` et tient fermées les routes de produit qui le valident. Un
 * `canUpdate()` épinglé sur `canPrepare()` les ouvrirait toutes d'un coup, sans qu'aucune route
 * change.
 *
 * Inventaires dérivés du code seul : le code fait foi, la déclaration se corrige, après avoir
 * vérifié que la nouvelle porte est voulue.
 *
 * Lancement : dev/test package=amap file=ContractWriteGateSentinel
 */
class ContractWriteGateSentinelTest extends \Test {

	const PRODUCER = 'producteur seul';
	const PREPARE = 'producteur, bureau de l\'AMAP, référent désigné';
	const READ = 'producteur, bureau et référents du collectif';
	const COMPOSE = 'producteur ; bureau et référent désigné quand le producteur en autorise la gestion';
	const ARCHIVE = 'producteur ; bureau de l\'AMAP sur un contrat fini';

	/**
	 * Chaque route de `ContractPage`, avec la paire qu'elle valide et qui la passe.
	 */
	const ACTIONS = [
		'doCreate' => [['canCreate', 'acceptCreate'], self::PREPARE],
		'doUpdateSettings' => [['canPrepare', 'acceptUpdate'], self::PREPARE],
		'updateRule' => [['canPrepare', 'acceptUpdate'], self::PREPARE],
		'doUpdateRule' => [['canPrepare', 'acceptUpdate'], self::PREPARE],
		'doPublish' => [['canPublish', 'acceptPublish'], 'producteur ; bureau et référent désigné sur un brouillon de source AMAP'],
		'exportBalance' => [['canExportBalance'], 'propriétaire de la ferme ou de l\'AMAP, une fois le contrat archivé'],
		// L'état se valide dans le corps, après la redirection d'un contrat archivé vers sa fiche.
		'archive' => [['canArchive'], self::ARCHIVE],
		'doArchive' => [['canArchive', 'acceptArchive'], self::ARCHIVE],
		'duplicate' => [['canPrepare', 'acceptCreate', 'acceptDuplicate'], self::PREPARE],
		'doDuplicate' => [['canPrepare', 'acceptCreate', 'acceptDuplicate'], self::PREPARE],
		'getDuplicateTerms' => [['canPrepare', 'acceptCreate', 'acceptDuplicate'], self::PREPARE],
		'renew' => [['canWrite', 'acceptRenew'], self::PRODUCER],
		'doRenew' => [['canWrite', 'acceptRenew'], self::PRODUCER],
		'doRemindRenewals' => [['canWrite', 'acceptRenew'], self::PRODUCER],
		'doDelete' => [['canDelete', 'acceptDelete'], self::PREPARE.', ce dernier trio seulement sur un brouillon que le collectif a préparé'],
		'createProduct' => [['canCompose', 'acceptUpdate'], self::COMPOSE],
		'createProductPrice' => [['canCompose', 'acceptUpdate'], self::COMPOSE],
		'queryProduct' => [['canCompose', 'acceptUpdate'], self::COMPOSE],
		'createProductIngredient' => [['canUpdate', 'acceptUpdate'], self::PRODUCER],
		'doCreateProduct' => [['canCompose', 'acceptUpdate'], self::COMPOSE],
		'doCreateNewProduct' => [['canUpdate', 'acceptUpdate'], self::PRODUCER],
		'doUpdateProducts' => [['canUpdate', 'acceptUpdate'], self::PRODUCER],
		// Le règlement se ferme chez un producteur retiré (`Contract::acceptUpdatePayment()`) ; le panneau
		// « Le règlement » et l'onglet Paramètres posent la même question dans leur corps, leur paire
		// valant aussi pour les réglages qui restent ouverts.
		'doUpdatePayment' => [['canUpdate', 'acceptUpdatePayment'], self::PRODUCER],
	];

	/**
	 * Les droits que `Contract` écrit lui-même. `canUpdate` n'y est pas, et c'est l'objet du fichier.
	 */
	const CAN_DECLARED = [
		'canRead' => self::READ,
		'canEnroll' => self::PREPARE,
		'canExportBalance' => 'canPersonalData() de la ferme ou de l\'AMAP',
		'canReadWallets' => 'canSelling() de la ferme ou canManage() de l\'AMAP, jamais le référent seul',
		'canWrite' => self::PRODUCER,
		'canPrepare' => self::PREPARE,
		'canCompose' => self::COMPOSE,
		'canCreate' => 'épinglé sur canPrepare()',
		'canDelete' => 'canWrite(), ou canPrepare() sur un brouillon de source AMAP',
		'canPublish' => 'canWrite(), ou canPrepare() sur un brouillon de source AMAP',
		'canArchive' => 'canWrite(), ou canManage() de l\'AMAP sur un contrat fini',
	];

	/**
	 * Chaque route de `ContractProductPage`, la roue d'une ligne. Leur paire est celle du cadriciel,
	 * et c'est `ContractProduct::canWrite()` qui décide : il s'appuie sur `Contract::canCompose()`, donc
	 * ces trois routes s'ouvrent au référent sans qu'aucune paire change ici, sur les seules lignes
	 * qu'il aurait pu poser. Les déclarer est ce qui fait voir une route de plus.
	 */
	const PRODUCT_ACTIONS = [
		'updateProduct' => [['canUpdate', 'acceptUpdate'], self::COMPOSE],
		'doUpdateProduct' => [['canUpdate', 'acceptUpdate'], self::COMPOSE],
		'doDeleteProduct' => [['canDelete', 'acceptDelete'], self::COMPOSE],
	];

	/**
	 * Les routes qui demandent `canWrite` en propre. Une route de plus ou de moins se décide exprès.
	 */
	const CAN_WRITE = ['renew', 'doRenew', 'doRemindRenewals'];

	/**
	 * La paire d'une route qui n'en pose pas, lue sur les signatures de `ModulePage`
	 * (`framework/core/Module.php`).
	 */
	const DEFAULTS = [
		'read' => ['canRead', 'acceptRead'],
		'create' => ['canCreate', 'acceptCreate'],
		'update' => ['canUpdate', 'acceptUpdate'],
		'write' => ['canWrite', 'acceptWrite'],
		'doCreate' => ['canCreate', 'acceptCreate'],
		'doUpdate' => ['canUpdate', 'acceptUpdate'],
		'doUpdateProperties' => ['canUpdate', 'acceptUpdate'],
		'doDelete' => ['canDelete', 'acceptDelete'],
	];

	public function testEveryActionIsDeclaredWithItsPair(): void {

		$found = $this->getActions();

		$this->assertTrue(count($found) > 0, 'aucune route lue dans page/contract.p.php : le balayage ne trouve plus `new \\amap\\ContractPage()`');

		$missing = array_diff(array_keys($found), array_keys(self::ACTIONS));
		$stale = array_diff(array_keys(self::ACTIONS), array_keys($found));

		$this->assertEquals([], array_values($missing), 'routes de ContractPage non déclarées dans ACTIONS, à déclarer avec leur paire et qui les passe : '.implode(', ', $missing));
		$this->assertEquals([], array_values($stale), 'routes déclarées dans ACTIONS que ContractPage ne porte plus, à retirer de la déclaration : '.implode(', ', $stale));

		$changed = [];

		foreach(array_intersect_key($found, self::ACTIONS) as $action => $pair) {

			if($pair !== self::ACTIONS[$action][0]) {
				$changed[] = $action.' valide '.implode('/', $pair).' et non '.implode('/', self::ACTIONS[$action][0]);
			}

		}

		$this->assertEquals([], $changed, 'paires changées dans page/contract.p.php, la déclaration se corrige si le changement est voulu : '.implode(' ; ', $changed));

	}

	public function testEveryProductActionIsDeclaredWithItsPair(): void {

		$found = $this->getActions('\amap\ContractProductPage');

		$this->assertTrue(count($found) > 0, 'aucune route lue dans page/contract.p.php : le balayage ne trouve plus `new \\amap\\ContractProductPage()`');

		$declared = array_map(fn(array $action) => $action[0], self::PRODUCT_ACTIONS);

		$this->assertEquals($declared, $found, 'routes ou paires de ContractProductPage changées, la déclaration se corrige si le changement est voulu');

		$this->assertEquals(ContractProduct::class, new \ReflectionMethod(ContractProduct::class, 'canWrite')->getDeclaringClass()->getName(), 'ContractProduct::canWrite() doit rester écrit par le module, qui s\'appuie sur Contract::canCompose()');

	}

	public function testContractDeclaresItsOwnRights(): void {

		$declared = [];

		foreach(new \ReflectionClass(Contract::class)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {

			if(
				str_starts_with($method->getName(), 'can') and
				$method->getDeclaringClass()->getName() === Contract::class
			) {
				$declared[] = $method->getName();
			}

		}

		$missing = array_diff($declared, array_keys(self::CAN_DECLARED));
		$stale = array_diff(array_keys(self::CAN_DECLARED), $declared);

		$this->assertEquals([], array_values($missing), 'droits que Contract écrit et que CAN_DECLARED ne nomme pas ; un canUpdate() ouvrirait les cinq routes de produit à qui il laisse passer : '.implode(', ', $missing));
		$this->assertEquals([], array_values($stale), 'droits déclarés que Contract n\'écrit plus et hérite donc de canWrite(), ce qui referme au collectif ce qui lui était ouvert : '.implode(', ', $stale));

		$this->assertEquals(\Element::class, new \ReflectionMethod(Contract::class, 'canUpdate')->getDeclaringClass()->getName(), 'canUpdate() doit rester celui du cadriciel, qui retombe sur canWrite()');

	}

	public function testOnlyTheProducerGesturesAskForCanWrite(): void {

		$found = array_keys(array_filter($this->getActions(), fn(array $pair) => in_array('canWrite', $pair, TRUE)));

		$missing = array_diff($found, self::CAN_WRITE);
		$stale = array_diff(self::CAN_WRITE, $found);

		$this->assertEquals([], array_values($missing), 'routes qui demandent canWrite sans être déclarées dans CAN_WRITE : '.implode(', ', $missing));
		$this->assertEquals([], array_values($stale), 'routes déclarées dans CAN_WRITE qui ne le demandent plus : '.implode(', ', $stale));

	}

	/**
	 * Les routes de la première chaîne ouverte par `new $page()`, avec la paire qu'elles valident.
	 *
	 * Lues par l'analyseur lexical plutôt que par un motif : une route se déclare sur plusieurs
	 * lignes, et sa paire suit une closure de plusieurs dizaines de lignes. Une paire posée par
	 * position plutôt que par `validate:` ne serait pas lue, et la route prendrait la paire par défaut.
	 * Une route `post()` n'a pas de paire par défaut : sa paire est le premier `->validate()` de son
	 * corps qui nomme un `can*`, et une route postée qui n'en pose pas est lue sans paire.
	 *
	 * @return array<string, string[]>
	 */
	private function getActions(string $page = '\amap\ContractPage'): array {

		$tokens = array_values(array_filter(
			token_get_all(file_get_contents(\Package::getPath('amap').'/page/contract.p.php')),
			fn($token) => (is_array($token) === FALSE or in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE) === FALSE)
		));

		$start = NULL;

		foreach($tokens as $index => $token) {

			if(
				is_array($token) and $token[0] === T_NEW and
				is_array($tokens[$index + 1]) and $tokens[$index + 1][1] === $page
			) {
				$start = $index + 2;
				break;
			}

		}

		if($start === NULL) {
			return [];
		}

		$actions = [];
		$depth = 0;

		for($index = $start; $index < count($tokens); $index++) {

			$token = $tokens[$index];

			if($token === ';' and $depth === 0) {
				break;
			}

			if(in_array($token, ['(', '[', '{'], TRUE) or (is_array($token) and $token[0] === T_CURLY_OPEN)) {
				$depth++;
				continue;
			}

			if(in_array($token, [')', ']', '}'], TRUE)) {
				$depth--;
				continue;
			}

			// La chaîne elle-même est à la profondeur 0 : un `->` plus bas est dans une closure.
			if(
				$depth === 0 and
				is_array($token) and $token[0] === T_OBJECT_OPERATOR and
				is_array($tokens[$index + 1]) and (isset(self::DEFAULTS[$tokens[$index + 1][1]]) or $tokens[$index + 1][1] === 'post')
			) {

				$method = $tokens[$index + 1][1];
				$arguments = $this->getArguments($tokens, $index + 2);

				if($method === 'post') {
					$actions[$this->getLiteral($arguments['positional'][0] ?? []) ?? $method.'@'.$tokens[$index + 1][2]] = $this->getBodyPair($arguments['positional'][1] ?? []);
					continue;
				}

				$name = match($method) {
					'read', 'write', 'doUpdateProperties' => $this->getLiteral($arguments['positional'][0] ?? []),
					default => $this->getLiteral($arguments['named']['page'] ?? []) ?? $method
				};

				$pair = isset($arguments['named']['validate']) ? $this->getStrings($arguments['named']['validate']) : self::DEFAULTS[$method];

				if(isset($arguments['named']['addValidate'])) {
					$pair = array_merge($pair, $this->getStrings($arguments['named']['addValidate']));
				}

				$actions[$name ?? $method.'@'.$tokens[$index + 1][2]] = $pair;

			}

		}

		return $actions;

	}

	/**
	 * Les arguments d'un appel dont `$open` est la parenthèse ouvrante, répartis en positionnels et
	 * nommés, chacun en suite de jetons.
	 */
	private function getArguments(array $tokens, int $open): array {

		$arguments = ['positional' => [], 'named' => []];
		$current = [];
		$depth = 0;

		for($index = $open; $index < count($tokens); $index++) {

			$token = $tokens[$index];

			if(in_array($token, ['(', '[', '{'], TRUE) or (is_array($token) and $token[0] === T_CURLY_OPEN)) {

				$depth++;

				if($depth === 1) {
					continue;
				}

			} else if(in_array($token, [')', ']', '}'], TRUE)) {

				$depth--;

				if($depth === 0) {
					$this->pushArgument($arguments, $current);
					break;
				}

			} else if($token === ',' and $depth === 1) {
				$this->pushArgument($arguments, $current);
				$current = [];
				continue;
			}

			$current[] = $token;

		}

		return $arguments;

	}

	/**
	 * La paire que le corps d'une route postée valide lui-même : le premier `->validate()` qui nomme
	 * un `can*`, les `->validate()` sans argument d'un `FailWatch` mis à part.
	 *
	 * @return string[]
	 */
	private function getBodyPair(array $tokens): array {

		foreach($tokens as $index => $token) {

			if(
				is_array($token) and $token[0] === T_OBJECT_OPERATOR and
				is_array($tokens[$index + 1] ?? NULL) and $tokens[$index + 1][1] === 'validate' and
				($tokens[$index + 2] ?? NULL) === '('
			) {

				$pair = $this->getStrings(array_merge(...$this->getArguments($tokens, $index + 2)['positional']));

				if($pair !== [] and str_starts_with($pair[0], 'can')) {
					return $pair;
				}

			}

		}

		return [];

	}

	private function pushArgument(array &$arguments, array $current): void {

		if($current === []) {
			return;
		}

		if(is_array($current[0]) and $current[0][0] === T_STRING and ($current[1] ?? NULL) === ':') {
			$arguments['named'][$current[0][1]] = array_slice($current, 2);
		} else {
			$arguments['positional'][] = $current;
		}

	}

	private function getLiteral(array $tokens): ?string {

		if(count($tokens) === 1 and is_array($tokens[0]) and $tokens[0][0] === T_CONSTANT_ENCAPSED_STRING) {
			return substr($tokens[0][1], 1, -1);
		}

		return NULL;

	}

	/** @return string[] */
	private function getStrings(array $tokens): array {

		return array_values(array_map(
			fn(array $token) => substr($token[1], 1, -1),
			array_filter($tokens, fn($token) => is_array($token) and $token[0] === T_CONSTANT_ENCAPSED_STRING)
		));

	}

}
?>
