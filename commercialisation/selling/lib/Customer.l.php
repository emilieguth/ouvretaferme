<?php
namespace selling;

class CustomerLib extends CustomerCrud {

	const NUMBER = 100;

	// La catégorie choisit le jeu de propriétés à construire, ici comme à la modification : le web la
	// poste avec le formulaire, l'API la porte sur le client faute de $_POST (Customer_0_1betaApi::load()
	// pour celle qui est demandée, Customer::getSelection() pour celle du client existant).
	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		// La structure décide de l'adresse de facturation électronique (`getPropertiesDefault()`) : sans elle, l'adresse
		// postée ne serait ni construite ni refusée.
		if($origin === 'api') {
			return fn(Customer $e) => CustomerLib::getPropertiesDefault('create', var_filter($e['category'] ?? NULL), $e['structure']);
		}

		// Le particulier créé depuis la recherche d'un champ est posé par la page (`customer:create`) et sa catégorie ne se
		// lit pas du formulaire : un envoi contourné n'en ferait pas un client que la caisse ou l'abonnement refuse.
		// Les groupes suivent la catégorie dans la liste, l'étape `owned` lisant le type que la catégorie pose.
		return fn(Customer $e) => match(POST('origin')) {
			'field' => array_values(array_diff(CustomerLib::getPropertiesDefault('create', Customer::PRIVATE), ['category'])),
			default => array_merge(
				CustomerLib::getPropertiesDefault('create', POST('category'), $e['structure']),
				in_array(POST('category'), [Customer::PRO, Customer::PRIVATE], TRUE) ? ['groups'] : []
			)
		};

	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return fn(Customer $e) => array_merge(
			CustomerLib::getPropertiesDefault(
				'update',
				($origin === 'api') ?
					var_filter($e['category'] ?? NULL) :
					POST('category', default: $e->getCategory()),
				$e['structure']
			),
			match($e->getCategory()) {
				Customer::PRO => ['discount', 'color', 'orderFormEmail', 'deliveryNoteEmail', 'invoiceEmail', 'groups'],
				Customer::PRIVATE => ['discount', 'groups'],
				Customer::COLLECTIVE => ['color'],
			},
			// Le rétablissement d'un client écarté de la précomptabilité : proposé seulement à qui
			// peut le voir, donc sur une structure qui tient sa comptabilité et pour un client
			// effectivement écarté
			$e->acceptAccountingRestore() ? ['accountingIgnored'] : [],
			// La déclaration d'autoconsommation, bornée par ce que l'écran offre et non par l'origine
			// de l'appel : la même méthode décide des deux côtés (Customer::assertSelfConsumption()),
			// et la liste doit être la même vue du web et de l'API
			// (CustomerApi::testPropertiesUpdateMatchesWeb).
			// Conserver cet ordre est indispensable : le compte se remet à NULL en lisant la nature,
			// que build() n'a posée que si elle précède (SelfConsumptionRights le tient).
			$e->assertSelfConsumption() ? ['accountingNature', 'accountingAccountNumber'] : [],
		);

	}

	public static function getPropertiesDefault(string $for, string $category, \structure\Structure $eStructure = new \structure\Structure()): array {

		// Conserver cet ordre est indispensable : 'firstName', 'lastName', 'commercialName', 'name'
		$properties = ['firstName', 'lastName', 'commercialName', 'name', 'legalName', 'deliveryCountry', 'invoiceCountry'];
		$propertiesEntity = ['invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity', 'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'siret',  'vatNumber', 'vatApplication', 'email', 'defaultPaymentMethod', 'phone'];

		if($for === 'create') {
			$properties[] = 'walletEnabled';
		}

		return match($category) {

			Customer::PRO => array_merge(['category'], $properties, $propertiesEntity, ['contactName'], ($eStructure->acceptInvoicing() ? ['electronicAddress'] : [])),
			Customer::PRIVATE => array_merge(['category'], $properties, $propertiesEntity),
			Customer::COLLECTIVE => match($for) {
				'create' => array_merge(['category'], $properties),
				'update' => $properties
			},
			default => ['category']

		};

	}

	public static function getForRestrictions(array $customers): \Collection {
		return self::getByIds($customers, sort: ['lastName' => SORT_ASC, 'firstName' => SORT_ASC]);
	}

	public static function getFromQuery(string $query, \structure\Structure $eStructure, ?string $type = NULL, ?string $destination = NULL, ?bool $wallet = NULL, ?array $properties = []): \Collection {

		if(str_starts_with($query, '#') and ctype_digit(substr($query, 1))) {

			Customer::model()->whereId(substr($query, 1));

		} else if($query !== '') {

			$query = preg_replace('/\s+\/(\s+\w+)+$/i', '', $query);

			// Un % ou un _ de la saisie se cherche tel quel, et non comme un joker qui rendrait tous les clients
			$query = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query);

			Customer::model()
				->where('
					name LIKE '.Customer::model()->format('%'.$query.'%').'
				')
				->sort([
					new \Sql('
						IF(
							name LIKE '.Customer::model()->format($query.'%').',
							5,
							IF(name LIKE '.Customer::model()->format('%'.$query.'%').', 4, 0)
						) DESC'),
					'name' => SORT_ASC
				]);

		} else {
			Customer::model()->sort('name');
		}

		switch($destination) {

			case Customer::INDIVIDUAL :
				Customer::model()
					->or(
						fn() => $this->whereDestination(NULL),
						fn() => $this->whereDestination(Customer::INDIVIDUAL)
					);
				break;

			case Customer::COLLECTIVE :
				Customer::model()->whereDestination(Customer::COLLECTIVE);
				break;

		}

		if($wallet !== NULL) {

			if($wallet) {
				Customer::model()->whereWallet('!=', NULL);
			} else {
				Customer::model()->whereWallet(NULL);
			}
		}

		return Customer::model()
			->select($properties ?: Customer::getSelection())
			->whereStructure($eStructure)
			->whereType($type, if: $type !== NULL)
			->whereStatus(Customer::ACTIVE)
			->getCollection();

	}

	public static function hasMarketByStructure(\structure\Structure $eStructure): bool {

		return Customer::model()
			->whereStatus(Customer::ACTIVE)
			->whereStructure($eStructure)
			->whereType(Customer::PRIVATE)
			->whereDestination(Customer::COLLECTIVE)
			->exists();

	}

	public static function getMarketByStructure(\structure\Structure $eStructure): \Collection {

		return Customer::model()
			->select(Customer::getSelection() + [
				'cSale' => Sale::model()
					->select('id', 'deliveredAt')
					->whereProfile(Sale::MARKET)
					->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::SELLING, Sale::DELIVERED])
					->whereDeliveredAt('>', new \Sql('NOW() - INTERVAL 1 YEAR'))
					->sort(['deliveredAt' => SORT_DESC])
					->delegateCollection('customer')
			])
			->whereStatus(Customer::ACTIVE)
			->whereStructure($eStructure)
			->whereType(Customer::PRIVATE)
			->whereDestination(Customer::COLLECTIVE)
			->sort(['name' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le nom et l'absence de compte rattaché, que la recherche de `getByStructure()` partage avec la vue
	 * « sans adhésion » d'une AMAP (`amap\CustomerLib::getWithoutMembership()`) : les deux listes ont le
	 * même bloc de recherche (`amap\CustomerUi::getSearch()`).
	 */
	public static function applySearch(CustomerModel $mCustomer, \Search $search): CustomerModel {

		return $mCustomer
			// Un % ou un _ de la saisie se cherche tel quel, et non comme un joker qui rendrait tous les clients
			->whereName('LIKE', fn() => '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search->get('name')).'%', if: $search->get('name'))
			->whereUser(NULL, if: $search->get('withoutAccount'));

	}

	public static function getByStructure(\structure\Structure $eStructure, bool $selectPrices = FALSE, bool $selectSales = FALSE, bool $selectInvite = FALSE, int $page = 0, \Search $search = new \Search()): \Collection {

		if($selectPrices) {
			Customer::model()
				->select([
					'prices' => Grid::model()
						->group(['customer'])
						->delegateProperty('customer', new \Sql('COUNT(*)', 'int'), fn($value) => $value ?? 0)
				]);
		}

		if($selectSales) {
			Customer::model()
				->select([
					'eSaleTotal' => Sale::model()
						->select([
							'customer',
							'year' => new \Sql('SUM(IF(EXTRACT(YEAR FROM deliveredAt) = '.\Clock::year().', priceExcludingVat, 0))', 'float'),
							'yearBefore' => new \Sql('SUM(IF(EXTRACT(YEAR FROM deliveredAt) = '.(\Clock::year() - 1).', priceExcludingVat, 0))', 'float'),
						])
						->wherePreparationStatus(Sale::DELIVERED)
						->where(new \Sql('EXTRACT(YEAR FROM deliveredAt)'), 'IN', [\Clock::year(), \Clock::year() - 1])
						->group(['customer'])
						->delegateElement('customer')
				]);
		}

		$search->validateSort(['id', 'name', 'firstName', 'lastName', 'wallet']);

		switch($search->get('category')) {

			case Customer::PRO :
				Customer::model()->whereType(Customer::PRO);
				break;

			case Customer::PRIVATE :
				Customer::model()
					->whereType(Customer::PRIVATE)
					->whereDestination(Customer::INDIVIDUAL);
				break;

			case Customer::COLLECTIVE :
				Customer::model()
					->whereType(Customer::PRIVATE)
					->whereDestination(Customer::COLLECTIVE);
				break;

		}

		self::applySearch(Customer::model(), $search);

		$position = $page * self::NUMBER;

		$cCustomer = Customer::model()
			->select(Customer::getSelection())
			->option('count')
			->whereStructure($eStructure)
			// Une fiche absorbée n'a plus rien à donner et son historique vit ailleurs : elle sort de
			// la liste, son bandeau renvoyant vers la fiche conservée (décision du 2026-09-06).
			->whereMergedTo(NULL)
			->where(fn() => new \Sql('JSON_CONTAINS('.Customer::model()->field('groups').', \''.(int)$search->get('group')['id'].'\')'), if: $search->get('group')?->notEmpty())
			->whereType($search->get('type'), if: $search->get('type'))
			->whereEmail('LIKE', fn() => '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search->get('email')).'%', if: $search->get('email'))
			->whereStatus($search->get('status'), if: $search->get('status'))
			->sort($search->buildSort([
				'firstName' => fn($direction) => match($direction) {
					SORT_ASC => new \Sql('IF(firstName IS NULL, name, firstName), lastName, id'),
					SORT_DESC => new \Sql('IF(firstName IS NULL, name, firstName) DESC, lastName DESC, id DESC')
				},
				'lastName' => fn($direction) => match($direction) {
					SORT_ASC => new \Sql('IF(lastName IS NULL, name, lastName), firstName, id'),
					SORT_DESC => new \Sql('IF(lastName IS NULL, name, lastName) DESC, firstName DESC, id DESC')
				}
			]))
			->getCollection($position, self::NUMBER);

		if($selectInvite) {
			CustomerInviteLib::fillValidByCustomers($cCustomer);
		}

		return $cCustomer;

	}

	public static function getCountsByStructure(\structure\Structure $eStructure): array {

		$counts = [
			Customer::ACTIVE => 0,
			Customer::INACTIVE => 0
		];

		$cCustomer = Customer::model()
			->select(['status', 'total' => new \Sql('COUNT(*)', 'int')])
			->whereStructure($eStructure)
			->whereMergedTo(NULL)
			->group('status')
			->getCollection(NULL, NULL, 'status');

		foreach($cCustomer as $status => $eCustomer) {
			$counts[$status] = $eCustomer['total'];
		}

		return $counts;

	}

	/**
	 * Les clients actifs par catégorie, que comptent les tuiles de la liste. Un point de vente, client particulier
	 * par son type, est compté à part. Les comptes ignorent la recherche, pour qu'un filtre ne fasse pas disparaître
	 * les tuiles qui mènent ailleurs.
	 */
	public static function getCountsByCategory(\structure\Structure $eStructure): array {

		$counts = [
			Customer::PRIVATE => 0,
			Customer::PRO => 0,
			Customer::COLLECTIVE => 0
		];

		$cCustomer = Customer::model()
			->select(['type', 'destination', 'total' => new \Sql('COUNT(*)', 'int')])
			->whereStructure($eStructure)
			->whereMergedTo(NULL)
			->whereStatus(Customer::ACTIVE)
			->group(['type', 'destination'])
			->getCollection();

		foreach($cCustomer as $eCustomer) {
			// Comme la liste filtrée (`getByStructure()`) : un professionnel reste un professionnel, quelle que soit sa destination.
			$category = ($eCustomer->isPrivate() and $eCustomer->isCollective()) ? Customer::COLLECTIVE : $eCustomer['type'];
			$counts[$category] += $eCustomer['total'];
		}

		return $counts;

	}

	/**
	 * Une structure dont tous les clients sont désactivés en a encore : sa liste vide mène vers eux, pas vers l'affiche
	 * de départ. Une fiche absorbée par une fusion, inactive elle aussi, n'en est plus une.
	 */
	public static function hasInactive(\structure\Structure $eStructure): bool {

		return Customer::model()
			->whereStructure($eStructure)
			->whereMergedTo(NULL)
			->whereStatus(Customer::INACTIVE)
			->exists();

	}

	/**
	 * Une seule catégorie ne trie rien : ses tuiles rendraient la liste entière.
	 */
	public static function hasSeveralCategories(array $counts): bool {
		return count(array_filter($counts)) > 1;
	}

	public static function getByGroup(CustomerGroup $eCustomerGroup, bool $onlyActive = FALSE): \Collection {

		$eCustomerGroup->expects(['structure']);

		return Customer::model()
			->select(Customer::getSelection())
			->whereStructure($eCustomerGroup['structure'])
			->where('JSON_CONTAINS('.Customer::model()->field('groups').', \''.$eCustomerGroup['id'].'\')')
			->whereStatus(Customer::ACTIVE, if: $onlyActive)
			->sort(new \Sql('COALESCE('.Customer::model()->field('lastName').', '.Customer::model()->field('name').'), '.Customer::model()->field('firstName')))
			->getCollection();

	}

	public static function countByGroup(CustomerGroup $eCustomerGroup): int {

		$eCustomerGroup->expects(['structure']);

		return Customer::model()
			->whereStructure($eCustomerGroup['structure'])
			->where('JSON_CONTAINS('.Customer::model()->field('groups').', \''.$eCustomerGroup['id'].'\')')
			->count();

	}

	public static function getRestrictedByCollection(\Collection $c): \Collection {

		$customers = array_merge(...$c->getColumn('limitCustomers'), ...$c->getColumn('excludeCustomers'));

		return Customer::model()
			->select(Customer::getSelection())
			->whereId('IN', $customers)
			->getCollection(NULL, NULL, 'id');

	}

	public static function getPrivateByUser(\user\User $eUser): \Collection {

		return Customer::model()
			->select(Customer::getSelection())
			->whereUser($eUser)
			->whereType(Customer::PRIVATE)
			->getCollection(NULL, NULL, 'id');

	}

	public static function getProByUser(\user\User $eUser): \Collection {

		return Customer::model()
			->select(Customer::getSelection())
			->select([
				'nSale' => Sale::model()
					->wherePreparationStatus('NOT IN', [Sale::DRAFT, Sale::CANCELED])
					->group('customer')
					->delegateProperty('customer', new \Sql('COUNT(*)', 'int'))
			])
			->whereUser($eUser)
			->whereType(Customer::PRO)
			->getCollection();

	}

	/**
	 * L'espace client, sur `/mes-commandes` et sur l'accueil `/` hors de l'accueil communautaire : les producteurs chez
	 * qui l'utilisateur commande, en AMAP, en boutique et en vente directe, avec ses dernières commandes et ses dernières
	 * factures.
	 */
	public static function getSpaceByUser(\user\User $eUser): array {

		$cCustomerPro = self::getProByUser($eUser);
		$cCustomerPrivate = self::getPrivateByUser($eUser);

		foreach($cCustomerPrivate as $eCustomer) {
			$eCustomer['walletOnline'] = $eCustomer->acceptPublicWalletOnline();
		}

		$cCustomerAmap = \amap\CustomerLib::acceptSpaceForCustomers(
			$cCustomerPrivate->find(fn(Customer $eCustomer) => $eCustomer->acceptAmapHome())
		);

		// La seconde porte de la carte « Mon AMAP » n'existe que pour un référent, et elle se prépare en
		// une requête pour toutes les cartes : une lecture par carte ferait payer l'espace client au
		// prorata du nombre d'AMAP.
		$amapIds = \amap\ReferentLib::getAmapIdsByUser($eUser, $cCustomerAmap->getColumnCollection('structure'));

		foreach($cCustomerAmap as $eCustomer) {
			$eCustomer['isReferent'] = in_array($eCustomer['structure']['id'], $amapIds, TRUE);
		}

		$cShop = \shop\ShopLib::getByCustomers(
			new \Collection()
				->mergeCollection($cCustomerPrivate)
				->mergeCollection($cCustomerPro)
		);

		// La boutique d'une AMAP est réservée à ses adhérents (`Shop::acceptAmapCustomer()`) : une fiche sortie ou
		// fusionnée n'y mène plus. Elle ne les sert que si l'AMAP l'a allumée (`Shop::acceptAmapShop()`), quels que
		// soient ses contrats : les commandes par date se prennent par le contrat, sans elle.
		$amapIdsCustomer = $cCustomerAmap->getColumnCollection('structure')->getIds();

		$cShop = $cShop->find(fn(\shop\Shop $eShop) => (
			$eShop['structure']['type'] !== \structure\Structure::AMAP or (
				in_array($eShop['structure']['id'], $amapIdsCustomer, TRUE) and
				$eShop->acceptAmapShop()
			)
		));

		// La date d'une boutique d'AMAP annonce la fin des commandes de ses contrats
		// (`shop\Date::getOrderEndShown()`). Un adhérent l'est d'une ou deux AMAP : une pose par boutique.
		foreach($cShop as $eShop) {
			if($eShop['structure']['type'] === \structure\Structure::AMAP) {
				\amap\ContractLib::fillOrdersDeadlineByShopDates(new \Collection([$eShop['date']]), $eShop['structure']);
			}
		}

		if($cCustomerPrivate->notEmpty()) {

			$cSale = SaleLib::getByCustomers($cCustomerPrivate, limit: 5);
			$cInvoice = InvoiceLib::getByCustomers($cCustomerPrivate, limit: 5, withDraft: FALSE);

		} else {
			$cSale = new \Collection();
			$cInvoice = new \Collection();
		}

		return [
			'cCustomerPro' => $cCustomerPro,
			'cCustomerPrivate' => $cCustomerPrivate,
			'cCustomerAmap' => $cCustomerAmap,
			'cShop' => $cShop,
			'cSale' => $cSale,
			'cInvoice' => $cInvoice,
			'sellerTypesSale' => array_unique($cSale->getColumnCollection('structure')->getColumn('type')),
			'sellerTypesInvoice' => array_unique($cInvoice->getColumnCollection('structure')->getColumn('type')),
		];

	}

	public static function countByUser(\user\User $eUser): int {

		return Customer::model()
			->whereUser($eUser)
			->count();

	}

	/**
	 * Le client qu'une vente de l'appareil peut prendre, cherché dans la structure du marché et jamais dans la
	 * structure connectée : l'id vient de l'appareil et peut désigner le client d'une autre structure. Une fiche
	 * absorbée par une fusion est inactive, elle ne se lit donc pas.
	 */
	public static function getForMarketDevice(Sale $eSaleMarket, Customer $eCustomer): Customer {

		$eSaleMarket->expects(['structure']);

		if($eCustomer->empty()) {
			return new Customer();
		}

		$eCustomer = Customer::model()
			->select(CustomerElement::getSelection())
			->whereId($eCustomer)
			->whereStructure($eSaleMarket['structure'])
			->whereStatus(Customer::ACTIVE)
			->get();

		return $eCustomer->acceptSaleMarket() ? $eCustomer : new Customer();

	}

	public static function getBySiret(\structure\Structure $eStructure, string $siret): Customer {

		return Customer::model()
			->select(Customer::getSelection())
			->whereSiret($siret)
			->whereStructure($eStructure)
			->get();

	}

	/**
	 * La fiche qu'une adresse désigne dans une structure, la plus ancienne si plusieurs la portent.
	 *
	 * Une fusion laisse son adresse à la fiche absorbée (`CustomerMergeLib::merge()`), et
	 * `(structure, email)` n'est qu'un INDEX : sans la borne `mergedTo`, la lecture rend une fiche
	 * que tous les comptages ignorent. En retour, une adresse qui ne vit plus que sur une absorbée
	 * n'est plus reconnue, et le départage est l'ancienneté et jamais l'état, une fiche retirée
	 * pouvant précéder une active.
	 */
	public static function getByEmailAndStructure(string $email, \structure\Structure $eStructure): Customer {

		if($email === '') {
			return new \selling\Customer();
		}

		return Customer::model()
			->select(Customer::getSelection())
			->whereEmail($email)
			->whereStructure($eStructure)
			->whereMergedTo(NULL)
			->sort([
				'id' => SORT_ASC
			])
			->get();

	}

	/**
	 * Le foyer que la structure connaît sous ce courriel, celui de `getByEmailAndStructure()` ou, quand
	 * seule une fiche absorbée porte le courriel, la fiche conservée au bout de `mergedTo`. Sans ce
	 * détour, l'adresse ne désignerait personne et l'appelant créerait une troisième fiche au foyer.
	 * Une fiche conservée peut être absorbée à son tour, d'où la boucle, qui finit toujours : la
	 * fusion refuse de conserver une fiche déjà absorbée (`CustomerMergeLib::merge()`, clé
	 * `merge.keptMerged`), donc aucune chaîne ne se referme.
	 */
	public static function getByEmailAndStructureKept(string $email, \structure\Structure $eStructure): Customer {

		$eCustomer = self::getByEmailAndStructure($email, $eStructure);

		if($eCustomer->notEmpty()) {
			return $eCustomer;
		}

		$eCustomerMerged = Customer::model()
			->select(['mergedTo'])
			->whereEmail($email)
			->whereStructure($eStructure)
			->whereMergedTo('!=', NULL)
			->sort(['id' => SORT_DESC])
			->get();

		if($eCustomerMerged->empty()) {
			return new Customer();
		}

		$eCustomerKept = self::getById($eCustomerMerged['mergedTo']['id'], Customer::getSelection());

		while($eCustomerKept['mergedTo']->notEmpty()) {
			$eCustomerKept = self::getById($eCustomerKept['mergedTo']['id'], Customer::getSelection());
		}

		return $eCustomerKept;

	}

	public static function getByUserAndStructure(\user\User $eUser, \structure\Structure $eStructure): Customer {

		if($eUser->exists() === FALSE) {
			return new \selling\Customer();
		}

		return Customer::model()
			->select(Customer::getSelection())
			->whereUser($eUser)
			->whereStructure($eStructure)
			->get();

	}

	public static function getOrAutocreateByStructure(\user\User $eUser, \structure\Structure $eStructure): Customer {

		if($eUser->exists() === FALSE) {
			return new \selling\Customer();
		}

		$eCustomer = self::getByUserAndStructure($eUser, $eStructure);

		if($eCustomer->notEmpty()) {
			return $eCustomer;
		}

		try {
			return \selling\CustomerLib::createFromUser($eUser, $eStructure);
		} catch(\DuplicateException $e) {

			// Une requête concurrente a créé la fiche entre la lecture et l'écriture : UNIQUE(structure,
			// user) l'a arrêtée ici, et c'est la fiche gagnante qu'il faut rendre. La relire demande un
			// instantané postérieur à son écriture : hors transaction, chaque requête en ouvre un.
			$eCustomer = self::getByUserAndStructure($eUser, $eStructure);

			if($eCustomer->empty()) {
				throw $e;
			}

			return $eCustomer;

		}

	}

	/**
	 * La fiche de ce compte dans la structure, ou à défaut celle que la structure tient sans compte
	 * sous son adresse, la plus ancienne si plusieurs la portent. Rien ne s'écrit.
	 *
	 * Une personne que la structure a d'abord connue par son adresse, puis qui crée son compte, garde
	 * ainsi sa fiche : cherchée par le seul compte, elle n'est plus trouvée, et la création qui suit
	 * en fait une seconde pour la même personne.
	 *
	 * L'adresse du compte suffit, vérifiée ou non (décidé le 2026-11-24, en sachant
	 * qu'un compte inscrit sous l'adresse d'un autre reçoit alors sa fiche).
	 */
	public static function getByUserOrEmailAndStructure(\user\User $eUser, \structure\Structure $eStructure): Customer {

		$eCustomer = self::getByUserAndStructure($eUser, $eStructure);

		if($eCustomer->notEmpty()) {
			return $eCustomer;
		}

		return self::getWithoutUserByEmail($eUser, $eStructure);

	}

	/**
	 * Comme `getOrAutocreateByStructure()`, mais la fiche sans compte de `getByUserOrEmailAndStructure()`
	 * reçoit le compte au lieu d'en voir naitre une seconde.
	 */
	public static function getOrAttachByStructure(\user\User $eUser, \structure\Structure $eStructure): Customer {

		if(self::getByUserAndStructure($eUser, $eStructure)->empty()) {

			$eCustomer = self::getWithoutUserByEmail($eUser, $eStructure);

			// L'adresse de la fiche est celle du compte
			if($eCustomer->notEmpty()) {
				self::associateUser($eCustomer, new \user\User(['id' => $eUser['id'], 'email' => $eCustomer['email']]));
			}

		}

		// Relue par le compte : une requête concurrente a pu rattacher une autre fiche entre-temps, et
		// `associateUser()` tait alors son refus
		return self::getOrAutocreateByStructure($eUser, $eStructure);

	}

	private static function getWithoutUserByEmail(\user\User $eUser, \structure\Structure $eStructure): Customer {

		if($eUser->exists() === FALSE) {
			return new Customer();
		}

		// Relue : l'appelant n'a pas toujours chargé l'adresse du compte
		$email = \user\UserLib::getById($eUser['id'], ['email'])['email'];

		if($email === NULL) {
			return new Customer();
		}

		return Customer::model()
			->select(Customer::getSelection())
			->whereEmail($email)
			->whereUser(NULL)
			->whereMergedTo(NULL)
			->whereStructure($eStructure)
			->sort(['id' => SORT_ASC])
			->get();

	}

	public static function getOrAutocreateAnonymousByStructure(\user\User $eUser, \structure\Structure $eStructure): Customer {

		$eUser->expects(['email']);

		if($eUser['email'] === NULL) {
			return new \selling\Customer();
		}

		$eCustomer = Customer::model()
			->select(Customer::getSelection())
			->whereEmail($eUser['email'])
			->whereType($eUser['type'])
			->whereUser(NULL)
			->whereStructure($eStructure)
			->sort([
				'id' => SORT_ASC
			])
			->get();

		if($eCustomer->empty()) {
			// Possible problème de DUPLICATE si le customer a été créé entre cette instruction et la précédente
			$eCustomer = \selling\CustomerLib::createFromUser($eUser, $eStructure);
		}

		return $eCustomer;

	}

	public static function deleteAnonymousSession(): void {

		\session\SessionLib::delete('shopCustomerAnonymous');

	}

	public static function getByUserAndStructures(\user\User $eUser, \Collection $cStructure): \Collection {

		if($eUser->exists() === FALSE) {
			return new \Collection();
		}

		return Customer::model()
			->select(Customer::getSelection())
			->whereUser($eUser)
			->whereStructure('IN', $cStructure)
			->getCollection(index: 'structure');

	}

	public static function createFromUser(\user\User $eUser, \structure\Structure $eStructure): Customer {

		$eUser->expects(['email']);

		$eCustomer = new Customer([
			'type' => $eUser['type'],
			'email' => $eUser['email'],
			'phone' => $eUser['phone'],
			'destination' => match($eUser['type']) {
				Customer::PRIVATE => Customer::INDIVIDUAL,
				Customer::PRO => NULL
			},
			'structure' => $eStructure,
			'user' => $eUser,
		]);

		$eUser->copyDeliveryAddress($eCustomer);

		if($eUser->exists()) {
			$eUser->copyInvoiceAddress($eCustomer);
		} else {
			$eCustomer['invoiceCountry'] = $eCustomer['deliveryCountry'];
		}

		// Le pays est facultatif sur un compte et obligatoire sur une fiche client. Il se pose sur la
		// fiche et non sur le compte, qu'un même appelant passe d'une structure à l'autre.
		foreach(['deliveryCountry', 'invoiceCountry'] as $property) {
			if($eCustomer[$property]->empty()) {
				$eCustomer[$property] = $eStructure['legalCountry'];
			}
		}

		switch($eUser['type']) {

			case \user\User::PRIVATE :
				$eCustomer->merge([
					'firstName' => $eUser['firstName'],
					'lastName' => $eUser['lastName'],
				]);
				break;

			case \user\User::PRO :
				$eCustomer->merge([
					'commercialName' => $eUser['legalName'],
					'contactName' => self::getNameFromUser($eUser),
					'siret' => $eUser['siret'],
				]);
				break;

		}

		self::create($eCustomer);

		NotificationLib::customerCreated($eCustomer);

		return $eCustomer;

	}

	/**
	 * ⚠️ Aucune cagnotte n'est reprise : elle poserait `usedWallet` au premier mouvement, et une fiche
	 * qui le porte ne peut plus être fusionnée.
	 */
	public static function createFromCustomer(Customer $eCustomerSource, \structure\Structure $eStructure): Customer {

		$eCustomerSource->expects([
			'type', 'email', 'phone', 'destination',
			'firstName', 'lastName', 'commercialName', 'contactName', 'siret',
			'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry'
		]);

		$eCustomer = new Customer([
			'type' => $eCustomerSource['type'],
			'email' => $eCustomerSource['email'],
			'phone' => $eCustomerSource['phone'],
			'destination' => $eCustomerSource['destination'],
			'structure' => $eStructure,
			'deliveryStreet1' => $eCustomerSource['deliveryStreet1'],
			'deliveryStreet2' => $eCustomerSource['deliveryStreet2'],
			'deliveryPostcode' => $eCustomerSource['deliveryPostcode'],
			'deliveryCity' => $eCustomerSource['deliveryCity'],
			'deliveryCountry' => $eCustomerSource['deliveryCountry'],
			'invoiceCountry' => $eCustomerSource['deliveryCountry'],
		]);

		$eCustomer->merge(match($eCustomerSource['type']) {

			Customer::PRIVATE => [
				'firstName' => $eCustomerSource['firstName'],
				'lastName' => $eCustomerSource['lastName']
			],

			Customer::PRO => [
				'commercialName' => $eCustomerSource['commercialName'],
				'contactName' => $eCustomerSource['contactName'],
				'siret' => $eCustomerSource['siret']
			]

		});

		self::create($eCustomer);

		NotificationLib::customerCreated($eCustomer);

		return $eCustomer;

	}

	public static function create(Customer $e): void {

		$e->expects(['structure']);

		$e['walletEnabled'] ??= FALSE; // Facultatif à l'entrée
		$e['email'] ??= NULL; // Points de vente sans e-mail

		self::fillName($e);

		$e['document'] = ConfigurationLib::getNextDocumentCustomers($e['structure']);
		$e['number'] = $e->calculateNumber();

		parent::create($e);

		if($e['walletEnabled']) {
			\payment\WalletLib::enable($e, 0.0);
		}

		if($e['email'] !== NULL) {
			\mail\ContactLib::autoCreate($e['structure'], $e['email']);
		}

	}

	public static function createForAmap(Customer $e, bool $invite): void {

		$e->expects(['structure', 'email']);

		if($invite and $e['email'] === NULL) {
			Customer::fail('email.inviteEmpty');
			return;
		}

		$fw = new \FailWatch();

		Customer::model()->beginTransaction();

		self::create($e);

		if($invite) {

			\structure\InviteLib::create(new \structure\Invite([
				'structure' => $e['structure'],
				'type' => \structure\Invite::CUSTOMER,
				'email' => $e['email'],
				'eCustomer' => $e
			]));

		}

		$fw->validate(
			onOk: fn() => Customer::model()->commit(),
			onKo: fn() => Customer::model()->rollBack()
		);

	}

	public static function fillName(Customer $e): void {
		
		if($e->getCategory() === Customer::PRIVATE) {

			$e->expects(['firstName', 'lastName']);

			if($e['firstName'] !== NULL and $e['lastName'] !== NULL) {
				$e['name'] = $e['firstName'].' '.mb_strtoupper($e['lastName']);
			} else if($e['lastName'] !== NULL) {
				$e['name'] = mb_strtoupper($e['lastName']);
			} else {
				$e['name'] = $e['firstName'];
			}

		} else if($e->getCategory() === Customer::PRO) {

			$e->expects(['commercialName']);

			$e['name'] = $e['commercialName'];
		}

	}

	public static function getNameFromUser(\user\User $eUser): string {

		$eUser->expects(['firstName', 'lastName']);

		if($eUser['firstName'] === NULL) {
			return $eUser['lastName'];
		} else {
			return $eUser['firstName'].' '.mb_strtoupper($eUser['lastName']);
		}

	}

	public static function associateUser(Customer $e, \user\User $eUser): void {

		$eUser->expects(['email']);

		try {

			Customer::model()->update($e, [
				'user' => $eUser,
				'email' => $eUser['email']
			]);

		} catch(\DuplicateException) {
		}

	}

	public static function dissociateUser(Customer $e): void {

		Customer::model()->update($e, [
			'user' => NULL
		]);

		$e['user'] = new \user\User();

	}

	/** Le SIREN du client départage le tiers rattaché et celui qu'on propose, ou ne départage rien. */
	const THIRD_PARTY_REPLACE = 'replace';
	const THIRD_PARTY_KEEP = 'keep';
	const THIRD_PARTY_UNDECIDED = 'undecided';

	/**
	 * Rattache un client au tiers qui le représente en comptabilité.
	 *
	 * Le SIREN du client arbitre : le tiers qui le porte gagne, quel que soit celui des deux. Une
	 * société remplacée par une autre déplace donc le rattachement, le compte client restant le même,
	 * et un document émis du temps de l'ancienne ne le ramène pas en arrière. Quand le SIREN ne
	 * départage pas, deux entités ont été confondues quelque part : ça se signale et ça se tranche à
	 * la main depuis la fiche du tiers, ça ne s'écrase pas.
	 */
	public static function associateThirdParty(Customer $e, \thirdParty\ThirdParty $eThirdParty): void {

		$e->expects(['thirdParty']);

		if($e['thirdParty']->notEmpty()) {

			if($e['thirdParty']['id'] === $eThirdParty['id']) {
				return;
			}

			$decision = self::getThirdPartyDecision($e, $eThirdParty);

			if($decision === self::THIRD_PARTY_KEEP) {
				return;
			}

			if($decision === self::THIRD_PARTY_UNDECIDED) {

				trigger_error('selling\Customer #'.$e['id'].' is already linked to thirdParty\ThirdParty #'.$e['thirdParty']['id'].', ignoring link to #'.$eThirdParty['id']);

				return;

			}

		}

		Customer::model()->update($e, ['thirdParty' => $eThirdParty]);

		$e['thirdParty'] = $eThirdParty;

		\thirdParty\ThirdPartyLib::fillFromCustomer($eThirdParty, $e);

	}

	/**
	 * Lequel des deux tiers porte l'identité du client.
	 *
	 * Les deux sont relus : le rattachement n'est chargé que par sa clé étrangère, et rien n'oblige
	 * l'appelant à passer un élément qui porte son identité.
	 */
	private static function getThirdPartyDecision(Customer $e, \thirdParty\ThirdParty $eThirdParty): string {

		$e->expects(['structure', 'siret']);

		if($e->getSiren() === NULL) {
			return self::THIRD_PARTY_UNDECIDED;
		}

		\structure\StructureLib::connectDatabase($e['structure']);

		$sirenLinked = \thirdParty\ThirdPartyLib::getById($e['thirdParty']['id'])->getSiren();
		$sirenProposed = \thirdParty\ThirdPartyLib::getById($eThirdParty['id'])->getSiren();

		if($sirenLinked === $e->getSiren()) {
			return self::THIRD_PARTY_KEEP;
		}

		// Un tiers sans identité ne se fait pas chasser : rien ne prouve qu'il désigne quelqu'un d'autre
		if($sirenLinked !== NULL and $sirenProposed === $e->getSiren()) {
			return self::THIRD_PARTY_REPLACE;
		}

		return self::THIRD_PARTY_UNDECIDED;

	}

	/** Vide en entreprise individuelle : la contrepartie y est le compte de l'exploitant, il ne se choisit pas. */
	public static function getSelfConsumptionAccounts(Customer $e): \Collection {

		$e->expects(['structure']);

		\structure\StructureLib::connectDatabase($e['structure']);

		return $e['structure']->isIndividual() ?
			new \Collection() :
			\account\AccountLib::getAssociates(\financialYear\FinancialYearLib::getLastFinancialYear());

	}

	/** Le formulaire ne propose que des comptes d'associé, mais un POST se contourne. */
	public static function acceptSelfConsumptionAccount(Customer $e, string $class): bool {

		$e->expects(['structure']);

		\structure\StructureLib::connectDatabase($e['structure']);

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		return (
			$eFinancialYear->notEmpty() and
			self::isSelfConsumptionCounterpart($e['structure'], \account\AccountLib::askByClass($class, eFinancialYear: $eFinancialYear, eStructure: $e['structure']), $eFinancialYear)
		);

	}

	/**
	 * Les clients de la structure déclarés en autoconsommation, ceux dont la clôture demande la valeur. Un
	 * client que la structure a choisi de toujours ignorer en est écarté, comme de l'import des ventes.
	 * `$customersKept` y ajoute les clients qui ont déjà une valeur saisie : elle reste au point quand la
	 * fiche n'est plus déclarée, ses écritures pouvant être passées.
	 */
	public static function getSelfConsumptionByStructure(\structure\Structure $eStructure, array $customersKept = []): \Collection {

		$conditions = [
			fn() => $this
				->whereAccountingNature(Customer::SELF_CONSUMPTION)
				->whereAccountingIgnoredAt(NULL),
		];

		if($customersKept !== []) {
			$conditions[] = fn() => $this->whereId('IN', $customersKept);
		}

		return Customer::model()
			->select(['id', 'name', 'accountingAccountNumber', 'accountingNature'])
			->whereStructure($eStructure)
			->or(...$conditions)
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * La contrepartie d'autoconsommation qu'une fiche accepte : le compte de l'exploitant en entreprise
	 * individuelle, un compte courant d'associé actif en société. Le point de clôture la repose à chaque
	 * écriture (`financialYear\SelfConsumptionLib::getCounterpart()`), parce que la fiche garde son compte
	 * quand la structure change de forme juridique.
	 */
	public static function isSelfConsumptionCounterpart(\structure\Structure $eStructure, \account\Account $eAccount, \financialYear\FinancialYear $eFinancialYear): bool {

		if($eAccount->isActive() === FALSE) {
			return FALSE;
		}

		// OWNER_S_ACCOUNT_CLASS est un entier là où sa voisine ASSOCIATE_ACCOUNT_PRINCIPAL_CLASS est une
		// chaîne : sans le cast, la comparaison stricte est fausse quoi qu'il arrive.
		if($eStructure->isIndividual()) {
			return $eAccount['class'] === (string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS;
		} else {
			return \account\AccountLib::isAssociateClass($eAccount['class'], $eFinancialYear);
		}

	}

	/**
	 * Rendue en Account et non en booléen : getSelfConsumptionProductAlert() écrit trois messages selon
	 * que l'exercice est vide, que le compte manque au plan ou qu'il est désactivé. Deux de ces branches
	 * tombent si quelqu'un « simplifie » le retour.
	 *
	 * ⚠️ Sans exercice, askByClass() répond depuis le plan générique, dont le défaut est l'agricole
	 * (CompanySetting::DEFAULT_PLAN), qui porte un 73 : ce serait ouvrir la fonctionnalité sur une
	 * supposition au lieu du plan de la structure. D'où le retour vide avant l'appel.
	 */
	public static function getSelfConsumptionProductAccount(Customer $e, \financialYear\FinancialYear $eFinancialYear): \account\Account {

		$e->expects(['structure']);

		if($eFinancialYear->empty()) {
			return new \account\Account();
		}

		return \account\AccountLib::askByClass(
			(string)\account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS,
			eFinancialYear: $eFinancialYear,
			eStructure: $e['structure']
		);

	}

	public static function hasSelfConsumptionProductAccount(Customer $e): bool {

		$e->expects(['structure']);

		\structure\StructureLib::connectDatabase($e['structure']);

		return self::getSelfConsumptionProductAccount($e, \financialYear\FinancialYearLib::getLastOpen())->isActive();

	}

	/** La garde n'est pas cosmétique : connectDatabase() déclenche une migration. */
	public static function fillSelfConsumption(Customer $e): void {

		if($e->assertAccountingNature() === FALSE) {
			return;
		}

		\structure\StructureLib::connectDatabase($e['structure']);

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();
		$eAccountProduct = self::getSelfConsumptionProductAccount($e, $eFinancialYear);

		$e['isIndividual'] = $e['structure']->isIndividual();
		$e['cAccount'] = self::getSelfConsumptionAccounts($e);
		$e['eFinancialYearSelfConsumption'] = $eFinancialYear;
		$e['eAccountSelfConsumptionProduct'] = $eAccountProduct;
		$e['hasSelfConsumptionProduct'] = $eAccountProduct->isActive();
		$e['eAccountSelfConsumptionCounterpart'] = self::getSelfConsumptionCounterpartAccount($e, $eFinancialYear);

		// Customer::getSelection() ne délègue du tiers que son id, et la remarque des deux tiers le nomme.
		if($e['thirdParty']->notEmpty()) {
			$e['thirdParty'] = \thirdParty\ThirdPartyLib::getById($e['thirdParty']['id']);
		}

	}

	/** Vide aussi quand le compte enregistré ne figure plus au plan : l'écran ne peut rien en dire de vrai. */
	public static function getSelfConsumptionCounterpartAccount(Customer $e, \financialYear\FinancialYear $eFinancialYear): \account\Account {

		$e->expects(['structure', 'accountingAccountNumber']);

		if($e['accountingAccountNumber'] === NULL or $eFinancialYear->empty()) {
			return new \account\Account();
		}

		return \account\AccountLib::askByClass(
			$e['accountingAccountNumber'],
			eFinancialYear: $eFinancialYear,
			eStructure: $e['structure']
		);

	}

	/**
	 * Retire des clients de la structure les comptes de contrepartie que `$classesKept` ne contient pas,
	 * à la réinitialisation de la comptabilité (`ResetLib::reset()`) : le plan qui les portait est effacé.
	 * Écriture de masse en tableau : le geste retire une valeur de fiche, sans rien changer d'autre au
	 * client.
	 */
	public static function removeAccountNumbers(\structure\Structure $eStructure, array $classesKept): void {

		Customer::model()
			->whereStructure($eStructure)
			->whereAccountingAccountNumber('NOT IN', $classesKept)
			->update(['accountingAccountNumber' => NULL]);

	}

	public static function ignoreAccounting(Customer $e): void {

		$e['accountingIgnoredAt'] = Customer::model()->now();

		Customer::model()->update($e, $e->extracts(['accountingIgnoredAt']));

	}

	public static function update(Customer $e, array $properties): void {

		$e->expects(['structure', 'email']);

		// Le tiers tire ses adresses des factures du client (`ThirdPartyLib::updateElectronicAddresses()`) : l'effacement
		// au passage en particulier n'y change rien, et ne lui vaut pas d'ouvrir la base de la structure
		$electronicAddressTyped = in_array('electronicAddress', $properties);

		if(count(array_intersect($properties, ['firstName', 'lastName', 'name', 'commercialName', 'legalName'])) > 0) {
			$properties[] = 'name';
			self::fillName($e);
		}

		if(array_delete($properties, 'category')) {

			$properties[] = 'type';
			$properties[] = 'destination';

			// Le contact et les adresses des documents n'appartiennent qu'au professionnel : le formulaire d'un
			// particulier ne les montre plus, et l'envoi des documents, la fiche, le Factur-X et l'API les lisent sans
			// regarder le type. Ils se vident donc ici, là où le client quitte la catégorie, et un retour au
			// professionnel les retrouve vides (décidé le 2026-12-05).
			if($e['type'] !== Customer::PRO) {

				$e->merge([
					'contactName' => NULL,
					'electronicAddress' => NULL,
					'invoiceEmail' => NULL,
					'deliveryNoteEmail' => NULL,
					'orderFormEmail' => NULL,
				]);

				$properties = array_merge($properties, ['contactName', 'electronicAddress', 'invoiceEmail', 'deliveryNoteEmail', 'orderFormEmail']);

			}

		}

		// Le formulaire porte un oui/non, la base une date
		if(array_delete($properties, 'accountingIgnored')) {
			$properties[] = 'accountingIgnoredAt';
		}

		if(
			in_array('deliveryCountry', $properties) and
			$e->hasInvoiceAddress() === FALSE
		) {

			$e['invoiceCountry'] = $e['deliveryCountry'];
			$properties[] = 'invoiceCountry';

		}

		Customer::model()->beginTransaction();

		parent::update($e, $properties);

		if(
			in_array('status', $properties) and
			$e['email'] !== NULL
		) {

			\mail\ContactLib::synchronizeCustomerStatus($e);

		}

		if(in_array('email', $properties)) {
			\mail\ContactLib::synchronizeCustomerEmail($e);
			CustomerInviteLib::deleteByEmailChanged($e);
		}

		if($electronicAddressTyped and $e['thirdParty']->notEmpty()) {
			\structure\StructureLib::connectDatabase($e['structure']);
			\thirdParty\ThirdPartyLib::updateElectronicAddresses($e['structure'], $e['thirdParty']);
		}

		// Un particulier rattaché à un tiers, ou un client rattaché qui devient particulier, en donne la nature au tiers
		if(
			array_intersect(['thirdParty', 'type'], $properties) !== [] and
			$e['thirdParty']->notEmpty()
		) {
			\structure\StructureLib::connectDatabase($e['structure']);
			\thirdParty\ThirdPartyLib::fillFromCustomer($e['thirdParty'], $e);
		}

		Customer::model()->commit();

	}

	public static function fillThirdParty(Customer $e, \structure\Structure $eStructure): void {

		$e->expects(['type', 'thirdParty']);

		if($e['type'] !== Customer::PRO) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		if($e['thirdParty']->notEmpty()) {
			$e['thirdParty'] = \thirdParty\ThirdPartyLib::getById($e['thirdParty']);
		}

	}

	public static function calculateVatApplication(Customer $eCustomer): string {

		$eCustomer->expects([
			'structure' => ['legalCountry']
		]);

		$eCountryStructure = \user\Country::ask($eCustomer['structure']['legalCountry']);

		if($eCountryStructure->isFrance() === FALSE) {
			return Customer::NORMAL;
		}

		$eCountryCustomer = \user\Country::ask($eCustomer->getCountry());

		if(
			$eCustomer['type'] === Customer::PRIVATE or
			$eCountryCustomer->empty() or
			$eCountryCustomer->isFrance()
		) {

			return Customer::NORMAL;

		} else if($eCountryCustomer['eu']) {

			if($eCustomer['vatNumber'] !== NULL) {
				return Customer::INTRACOM;
			} else {
				return Customer::NORMAL;
			}

		} else {
			return Customer::EXTRACOM;
		}

	}

	public static function associateGroup(\Collection $cCustomer, CustomerGroup $eCustomerGroup): void {

		Customer::model()
			->where('JSON_CONTAINS('.Customer::model()->field('groups').', \''.$eCustomerGroup['id'].'\') = 0')
			->whereDestination('!=', Customer::COLLECTIVE, if: $eCustomerGroup['type'] === Customer::PRIVATE)
			->whereType($eCustomerGroup['type'])
			->whereId('IN', $cCustomer)
			->update([
				'groups' => new \Sql(Customer::model()->pdo()->api->jsonAdd('groups', $eCustomerGroup['id'])),
			]);

	}

	public static function dissociateGroup(\Collection $cCustomer, CustomerGroup $eCustomerGroup): void {

		Customer::model()
			->where('JSON_CONTAINS('.Customer::model()->field('groups').', \''.$eCustomerGroup['id'].'\')')
			->whereId('IN', $cCustomer)
			->whereDestination('!=', Customer::COLLECTIVE)
			->whereType($eCustomerGroup['type'])
			->update([
				'groups' => new \Sql(Customer::model()->pdo()->api->jsonRemove('groups', $eCustomerGroup['id']))
			]);

	}

	public static function delete(Customer $e): void {

		$e->expects(['id', 'structure']);

		if(
			Sale::model()
				->whereStructure($e['structure'])
				->whereCustomer($e)
				->exists() or
			Invoice::model()
				->whereStructure($e['structure'])
				->whereCustomer($e)
				->exists() or
			Sale::model()
				->whereSharedCustomer($e)
				->exists()
		) {
			Customer::fail('deletedUsed');
			return;
		}

		// Une fiche qui a porté une cagnotte garde des lignes qui la nomment : elle ne se supprime pas
		// plus qu'elle ne se fusionne. `acceptDelete()` pose la même question côté élément, mais lit
		// aussi la structure, que cette sélection ne charge pas.
		if($e['usedWallet']) {
			Customer::fail('deletedWallet');
			return;
		}

		Customer::model()->beginTransaction();

			Grid::model()
				->whereCustomer($e)
				->delete();

			Customer::model()->delete($e);

			\mail\ContactLib::deleteCustomer($e);
			CustomerInviteLib::deleteByCustomer($e);

		Customer::model()->commit();

	}

	public static function buildCollection(\Element $e, mixed &$customers, bool $checkType): bool {

		$e->expects(['structure']);

		if($checkType) {
			$e->expects(['type']);
		}

		$customers = \selling\Customer::model()
			->select('id')
			->whereId('IN', (array)($customers ?? []))
			->whereStructure($e['structure'])
			->whereType(fn() => $e['type'], if: $checkType)
			->getColumn('id');

		return TRUE;

	}

}
?>
