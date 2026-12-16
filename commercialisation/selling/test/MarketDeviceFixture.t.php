<?php
namespace selling;

/**
 * Le décor des tests de la caisse hors ligne : un appareil n'envoie que sous un service pris sur le marché
 * (chantier caisse, lot L2a), et depuis le lot L2b une vente finie, entière et scellée sous le secret du service.
 * Le service se prend et se rend par le Lib, comme la route de l'API le fait, au nom du porteur du jeton de dev,
 * seul à pouvoir envoyer sous lui.
 *
 * Chaque marché du décor propose un article à 3 €, que la vente par défaut reprend une fois et règle en entier
 * par le premier moyen de la caisse. Un test qui éprouve autre chose que le contenu ne pose que l'en-tête, et
 * seal() complète et scelle l'envoi comme l'appareil le ferait.
 */
abstract class MarketDeviceFixtureTest extends \catalog\CatalogFixtureTest {

	/**
	 * Le marché du décor et son article. Le marché s'écrit avant l'article, et son id passe à `$market` entre les
	 * deux : un décor validé pour de bon (runOnDecor()) le retire ainsi même quand l'article ne s'écrit pas. Resté en
	 * base, il garderait un numéro de document que la remise du compteur redonnerait à la vente suivante, refusée
	 * alors comme doublon.
	 */
	protected function createMarket(array $properties = [], ?int &$market = NULL): Sale {

		$eSaleMarket = parent::createMarket($properties);
		$market = $eSaleMarket['id'];

		// Les produits du décor sont ceux de la structure du test : un marché d'une autre ne les propose pas
		if($eSaleMarket['structure']->is($this->eStructure)) {
			$this->createItem($eSaleMarket, $this->getProduct(), 1.0, 3.0);
		}

		return $this->getMarketWithChoice($eSaleMarket);

	}

	/**
	 * Les anomalies de la chaîne de `$source` que le cas a pu causer : celles de ses maillons, d'id postérieur à
	 * `$signatureLast`, et celle du repère, sans la ligne que `controlHmac()` écrit par maillon. Une rupture plus
	 * ancienne, laissée par un autre test, ne se rejette pas sur le décor.
	 */
	protected function controlChain(string $source, int $signatureLast): array {

		ob_start();
		$anomalies = \securing\SignatureControlLib::controlHmac($this->eStructure, $source);
		ob_end_clean();

		return array_filter(
			$anomalies,
			fn(int $signature) => ($signature === \securing\SignatureControlLib::TAIL or $signature > $signatureLast),
			ARRAY_FILTER_USE_KEY
		);

	}

	/** Le journal des routes que les cas appellent, depuis `$apiLogLast` : la base est partagée avec les autres sessions. */
	/**
	 * Le marché relu avec le choix de sa caisse, comme le lisent les routes de la caisse (`MarketLib::applyDeviceChoice()`),
	 * sous la structure qui le tient.
	 */
	protected function getMarketWithChoice(Sale $eSaleMarket): Sale {

		return $this->inStructure($eSaleMarket['structure'], function() use($eSaleMarket) {

			$eSaleMarket = SaleLib::getById($eSaleMarket['id']);

			MarketLib::applyDeviceChoice(new \Collection([$eSaleMarket]));

			return $eSaleMarket;

		});

	}

	/**
	 * Le marché que sa première vente en ligne garde sur l'ancienne caisse : une vente créée sans poste de caisse, par
	 * le Lib que la page emprunte.
	 */
	protected function createMarketOnline(array $properties = [], ?int &$market = NULL): Sale {

		$eSaleMarket = $this->createMarket($properties + ['preparationStatus' => Sale::SELLING], $market);

		$fw = new \FailWatch();

		return $this->inStructure($eSaleMarket['structure'], function() use($eSaleMarket, $fw) {

			MarketLib::createFromMarket($eSaleMarket);

			$this->assertTrue($fw->ok(), 'vente en ligne du décor refusée : '.json_encode($fw->get()));

			return $this->getMarketWithChoice($eSaleMarket);

		});

	}

	/** Le marché en vente qu'un premier poste de caisse, pris sous `$key`, tient sur la caisse de l'appareil. */
	protected function createMarketWithDevice(string $key, array $properties = [], ?int &$market = NULL): Sale {

		$eSaleMarket = $this->createMarket($properties + ['preparationStatus' => Sale::SELLING], $market);

		$this->takeService($eSaleMarket, $key);

		return $this->getMarketWithChoice($eSaleMarket);

	}

	/** La première vente que le poste pris sous `$key` envoie, réglée : la seule vente d'un marché tenu par ses postes. */
	protected function createSaleFromDevice(Sale $eSaleMarket, string $key): Sale {

		return $this->sendFromDevice($eSaleMarket, [
			'key' => $key,
			'pending' => 0,
			'marketSequence' => 1,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 09:30:00',
		]);

	}

	/** Le secret que l'appareil du décor tire pour un service : propre à la clé, pour qu'un test le retrouve. */
	protected function getSecret(string $key): string {
		return hash('sha256', 'secret '.$key);
	}

	protected function takeService(Sale $eSaleMarket, string $key, ?string $secret = NULL, \user\User $eUser = new \user\User()): MarketDevice {

		$fw = new \FailWatch();

		$eMarketDevice = new MarketDevice([
			'structure' => $eSaleMarket['structure'],
			'market' => $eSaleMarket,
			'key' => $key,
			'secret' => $secret ?? $this->getSecret($key),
			'user' => $eUser->empty() ? $this->getAdmin() : $eUser,
		]);

		MarketDeviceLib::create($eMarketDevice);

		$this->assertTrue($fw->ok(), 'le service est pris : '.json_encode($fw->get()));

		return $eMarketDevice;

	}

	protected function returnService(MarketDevice $eMarketDevice, int $sequence): void {

		$fw = new \FailWatch();

		MarketDeviceLib::returnService($eMarketDevice, ['sequence' => $sequence, 'pending' => 0], $eMarketDevice['user']);

		$this->assertTrue($fw->ok(), 'le service est rendu : '.json_encode($fw->get()));

	}

	/**
	 * Clôture le marché par l'API en listant ses services ouverts, comme la personne qui clôture les a sous les
	 * yeux (lot L2c) : un service ouvert absent de la liste refuserait la clôture.
	 */
	protected function closeFromApi(Sale $eSaleMarket): array {

		$marketDevices = MarketDevice::model()
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDevice::OPEN)
			->getColumn('id');

		return $this->callApi('PATCH', 'market/{id}/close', body: ['marketDevices' => $marketDevices], get: ['id' => $eSaleMarket['id']]);

	}

	/** L'article du marché que la vente par défaut reprend. */
	protected function getItemParent(int $market): Item {

		return Item::model()
			->select(['id', 'unitPrice'])
			->whereSale($market)
			->whereProfile(Item::MARKET)
			->sort(['id' => SORT_ASC])
			->get();

	}

	/**
	 * Un article du marché à un taux de TVA et une remise donnés, chacun sur son produit : un marché refuse deux fois
	 * le même produit. Écrit comme le formulaire le poste, sur le modèle de `createItem()`, qui pose toujours le
	 * taux du produit principal du décor. `$product` complète le produit, son barème par exemple.
	 */
	protected function createItemParent(Sale $eSaleMarket, string $name, float $vatRate, bool $discountable, float $unitPrice = 1.0, array $product = []): Item {

		$eProduct = $this->createProduct($name, $product + [
			'vat' => $this->getVat($vatRate),
			'discountable' => $discountable,
		]);

		$properties = [
			'product' => $eProduct['id'],
			'nature' => Item::GOOD,
			'organic' => \product\Product::NO,
			'qualities' => [],
			'name' => $eProduct['name'],
			'packaging' => '',
			'locked' => Item::PRICE,
			'unit' => '',
			'unitPrice' => $unitPrice,
			'unitPriceDiscount' => '',
			'number' => 1.0,
			'price' => '',
			'vatRate' => $vatRate,
		];

		$input = [];

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		$fw = new \FailWatch();
		$cItem = ItemLib::buildFromInput($eSaleMarket, $input, TRUE);
		$this->assertTrue($fw->ok(), 'article du marché refusé : '.json_encode($fw->get()));

		ItemLib::createCollection($eSaleMarket, $cItem);

		return $this->getItemParentForSale($cItem->first());

	}

	protected function getItemParentForSale(Item $eItemParent): Item {

		return Item::model()
			->select(['id', 'vatRate', 'discountable', 'product' => ['discountable']])
			->whereId($eItemParent)
			->get();

	}

	/** Le moyen par lequel la vente par défaut se règle, un de ceux que la caisse accepte d'un appareil. */
	protected function getMethod(): \payment\Method {

		// La cagnotte demande un client qui en a une, que la vente par défaut n'a pas : elle s'éprouve à part
		// (MarketDeviceWalletTest)
		$cMethod = \payment\MethodLib::getForMarketDevice($this->eStructure)->find(fn(\payment\Method $eMethod) => $eMethod['fqn'] !== \payment\MethodLib::WALLET);

		$this->assertTrue($cMethod->notEmpty(), 'la structure a au moins un moyen de règlement de caisse');

		return $cMethod->first();

	}

	/** Un particulier de la structure du décor, seul client qu'une vente de caisse accepte. `$properties` complète la fiche. */
	protected function createCustomerIndividual(array $properties = []): Customer {

		$eCustomer = new Customer($properties + [
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'destination' => Customer::INDIVIDUAL,
			'user' => new \user\User(),
			'firstName' => 'Caisse',
			'lastName' => 'Client '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		$fw = new \FailWatch();

		// Sans build() : il aurait vérifié les noms, les pays et la cohérence du type et de la destination postés par
		// le formulaire, alors que le décor fixe lui-même ces valeurs, dont le tarif professionnel et la remise que le
		// cas éprouve. L'écriture passe quand même par le Lib, qui calcule le nom et tient la structure à jour
		CustomerLib::create($eCustomer);

		$this->assertTrue($fw->ok(), 'le client du décor est créé : '.json_encode($fw->get()));

		return CustomerLib::getById($eCustomer['id']);

	}

	/** Désactive une fiche comme la page le fait, par le Lib. */
	protected function disableCustomer(Customer $eCustomer): void {

		$eCustomer['status'] = Customer::INACTIVE;

		// Sans build() : il n'aurait vérifié que l'appartenance du statut à son enum, posé ici par sa constante. La
		// page garde aussi le geste par acceptUpdateStatus(), qui ne retient qu'une réactivation, jamais ce retrait
		CustomerLib::update($eCustomer, ['status']);

	}

	/** Absorbe `$eCustomerMerged` dans `$eCustomerKept` par la fusion du produit, fiches relues avant. */
	protected function mergeCustomer(Customer $eCustomerKept, Customer $eCustomerMerged): void {

		$fw = new \FailWatch();

		CustomerMergeLib::merge(CustomerLib::getById($eCustomerKept['id']), CustomerLib::getById($eCustomerMerged['id']));

		$this->assertTrue($fw->ok(), 'la fusion est faite : '.json_encode($fw->get()));

	}

	/**
	 * L'envoi d'un appareil, complété d'une vente par défaut quand il n'en porte pas, et scellé comme l'appareil le
	 * scelle, sous le secret de sa clé ou sous `$secret`. Un sceau déjà posé est gardé, pour éprouver un sceau faux.
	 * Sans clé, l'envoi est un encaissement en ligne et reste tel quel. Le marché est celui de la forme scellée,
	 * dont l'id ne change pas avec le type sous lequel le corps le poste.
	 */
	protected function seal(Sale|int $market, array $input, ?string $secret = NULL): array {

		if(is_string($input['key'] ?? NULL) === FALSE) {
			return $input;
		}

		$market = ($market instanceof Sale) ? $market['id'] : $market;

		$eItemParent = $this->getItemParent($market);

		$input += [
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [[
				'parent' => $eItemParent->empty() ? 1 : $eItemParent['id'],
				'locked' => Item::PRICE,
				'number' => 10000,
				'unitPrice' => 30000,
				'unitPriceInitial' => NULL,
				'price' => 300,
				'packaging' => NULL,
			]],
		];

		$input += [
			'payments' => [[
				'method' => $this->getMethod()['id'],
				'amount' => is_array($input['items']) ? array_sum(array_column($input['items'], 'price')) : 0,
			]],
		];

		if(array_key_exists('marketSeal', $input) === FALSE) {

			// L'en-tête tel que build() le rend : un numéro posté en chaîne devient un entier, une chaîne vide rien
			$content = [
				'market' => $market,
				'key' => $input['key'],
				'sequence' => is_numeric($input['marketSequence'] ?? NULL) ? (int)$input['marketSequence'] : NULL,
				'chainHash' => ($input['marketChainHash'] ?? '') === '' ? NULL : $input['marketChainHash'],
				'soldAt' => ($input['soldAt'] ?? '') === '' ? NULL : $input['soldAt'],
			] + $input;

			$input['marketSeal'] = MarketDeviceLib::seal($secret ?? $this->getSecret($input['key']), $content);

		}

		return $input;

	}

	/**
	 * Une route de `$page`, `selling/marketDevice` par défaut, jouée par le routeur au nom de `$eUser`, forme de
	 * `callPage()` dans `quotation/test/CommunityInvite.t.php`. Rend l'action levée, que la route lève toujours.
	 * Rien ne doit sortir pendant la route : l'appareil lit sa réponse en JSON, et une sortie devant elle, une erreur
	 * affichée en dev par exemple, lui ferait prendre une vente reçue pour une coupure et la renvoyer. La réponse
	 * elle-même se rejoue ensuite comme la page la joue (getAnswerUnreadable()), vue et encodage compris.
	 * Une route qui commence par `/` est l'adresse d'un écran, que le routeur résout sans `$page` : l'appareil ne la
	 * lit pas, sa réponse ne se rejoue donc pas, et sa vue demande la mise en page complète que PageLib::common() pose.
	 */
	protected function executePage(string $route, array $input, \user\User $eUser, string $method = 'POST', string $page = 'selling/marketDevice'): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();

		\user\ConnectionLib::setOnline($eUser);
		$this->forgetMemoization();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		$_REQUEST = $input;

		if($method === 'GET') {
			[$_GET, $_POST] = [$input, []];
		} else {
			[$_GET, $_POST] = [[], $input];
		}

		$level = ob_get_level();
		ob_start();

		try {
			// Le compte en ligne, que les vues lisent : PageLib::common() ne le pose pas en ligne de commande
			$data = new \stdClass();
			$data->eUserOnline = $eUser;

			$request = str_starts_with($route, '/') ? substr($route, 1) : $page.':'.$route;

			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $request), $data);
			throw new \Exception('la route '.$route.' n\'a levé aucune action');
		} catch(\Action $action) {
			$this->assertEquals('', ob_get_clean(), $route.' ne sort rien devant sa réponse');
			if(str_starts_with($route, '/') === FALSE) {
				$this->assertEquals(NULL, $this->getAnswerUnreadable($action), $route.' rend une réponse que l\'appareil lit');
			}
			return $action;
		} finally {
			$this->closeBuffers($level);
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
			$this->forgetMemoization();
		}

	}

	/**
	 * Ce que l'appareil lirait de `$action`, rejouée comme la page la joue après la route (`Page::run()`), la requête
	 * dite ajax comme celle de l'appareil : null pour un json qui se décode en tableau, la sortie sinon. `Page::execute()`
	 * lève l'action sans l'exécuter, donc une sortie de la vue ou un json que `json_encode()` refuse n'apparaissent
	 * qu'ici. Seule une réponse en json est jugée : un refus (`NotAction`) passe par la page d'erreur, que le lot R8
	 * éprouve à part, et une page rendue en html, le ticket à imprimer, ne se lit pas comme un json.
	 */
	protected function getAnswerUnreadable(\Action $action): ?string {

		if(($action instanceof \JsonAction or $action instanceof \ViewAction or $action instanceof \FailAction) === FALSE) {
			return NULL;
		}

		$output = $this->renderAnswer($action);
		$json = str_starts_with($action->getContentType(), 'application/json');

		return ($json === FALSE or is_array(json_decode($output, TRUE))) ? NULL : $output;

	}

	/** La réponse que la vue `$route` de la caisse de l'appareil donne à `$action`, telle que l'appareil la lit. */
	protected function renderAct(string $route, \ViewAction $action): array {

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		require_once \Package::getFileFromUri('selling/marketDevice', 'view');

		$view = \View::get($route, $action);
		$template = new \AjaxTemplate();

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		return $template->pushInstructions()->getOutput();

	}

	/** La sortie de `$action` rejouée comme la page la joue après la route, la requête dite ajax comme celle de l'appareil. */
	protected function renderAnswer(\Action $action): string {

		$requestedWith = new \ReflectionProperty(\Route::class, 'requestedWith');
		$requestedWithInitial = $requestedWith->getValue();
		$requestedWith->setValue(NULL, 'ajax');

		$level = ob_get_level();
		ob_start();

		try {
			$action->run();
		} finally {
			$output = $this->closeBuffers($level);
			$requestedWith->setValue(NULL, $requestedWithInitial);
		}

		return $output;

	}

	/**
	 * Ferme les tampons ouverts au-dessus de `$level` et rend ce qu'ils portaient, dans l'ordre de la sortie.
	 * `ViewAction::run()` ouvre le sien sans le fermer, la page laissant la fin du processus le vider.
	 */
	protected function closeBuffers(int $level): string {

		$output = '';

		while(ob_get_level() > $level) {
			$output = ob_get_clean().$output;
		}

		return $output;

	}

	/**
	 * La grille que l'appareil reçoit au choix de `$customer` sur `$eSaleMarket`, par la route `grid` au nom de
	 * l'administrateur du décor, ou de `$eUser` : la liste de la vue quand la route rend sa vue, l'action levée sinon.
	 */
	protected function requestGrid(Sale $eSaleMarket, Customer|int $customer, \user\User $eUser = new \user\User()): array|\Action {

		$action = $this->executePage('grid', [
			'market' => $eSaleMarket['id'],
			'customer' => is_int($customer) ? $customer : $customer['id'],
		], $eUser->empty() ? $this->getAdmin() : $eUser, 'GET');

		if(($action instanceof \ViewAction) === FALSE) {
			return $action;
		}

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		require_once \Package::getFileFromUri('selling/marketDevice', 'view');

		$view = \View::get('grid', $action);
		$template = new \AjaxTemplate();

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $data, $template);

		return $template->pushInstructions()->getOutput()['grid'];

	}

	/** La grille telle que l'appareil la garde avec la vente : un objet indexé par article, jamais une liste. */
	protected function indexGrid(array $grid): object {

		$indexed = [];

		foreach($grid as $entry) {
			$parent = $entry['parent'];
			unset($entry['parent']);
			$indexed[$parent] = $entry;
		}

		return (object)$indexed;

	}

	/** Le membre en ligne et ses droits sont mémoïsés par processus : chaque route les relit pour son compte. */
	protected function forgetMemoization(): void {

		// La structure ouverte n'est pas une mémoïsation, et `Structure` la tient en statique : sans elle, la base
		// resterait sur une structure que plus rien ne dit ouverte
		$eStructureConnected = \structure\Structure::hasConnected() ? \structure\Structure::getConnected() : NULL;

		foreach([\structure\Structure::class, \structure\ConfigurationLib::class, \structure\FeatureLib::class, \structure\MemberLib::class] as $class) {

			foreach(new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_STATIC) as $property) {

				if($property->getDeclaringClass()->getName() === $class and $property->hasDefaultValue()) {
					$property->setValue(NULL, $property->getDefaultValue());
				}

			}

		}

		if($eStructureConnected !== NULL) {
			\structure\Structure::setConnected($eStructureConnected);
		}

	}

	/**
	 * Joue `$read` sous la coupure globale de la caisse de l'appareil, puis la lève : un poste se prend avant elle.
	 */
	protected function readUnderCut(\Closure $read): mixed {

		SellingSetting::setMarketDeviceActive(FALSE);

		try {
			return $read();
		} finally {
			SellingSetting::setMarketDeviceActive(TRUE);
		}

	}

	/** Envoie par le Lib, au nom du porteur du jeton, comme la route le fait. */
	protected function sendFromDevice(Sale $eSaleMarket, array $input, ?string $secret = NULL): Sale {
		// Comme l'API, qui garde son chemin sur un marché à poste
		return MarketLib::createFromMarket($eSaleMarket, $this->seal($eSaleMarket, $input, $secret), $this->getAdmin(), acceptDeviceEngaged: TRUE);
	}

}
?>
