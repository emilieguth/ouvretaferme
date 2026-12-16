<?php
namespace payment;

class MethodLib extends MethodCrud {

	use \ModuleDeferred;

	const CARD = 'card';
	const ONLINE_CARD = 'online-card';
	const SUMUP_CARD = 'sumup-card';
	const CASH = 'cash';
	const CHECK = 'check';
	const TRANSFER = 'transfer';
	const DIRECT_DEBIT = 'direct-debit';
	const BILL_EXCHANGE = 'bill-exchange';
	const WALLET = 'wallet';
	const WERO = 'wero';

	/** Ce que la reprise des modes Wero créés fait d'un mode (`getCreatedWeroPlan()`) */
	const WERO_SORT = 'sort';
	const WERO_GUARD = 'guard';
	const WERO_STOP = 'stop';

	const CARDS = [self::CARD, self::ONLINE_CARD, self::SUMUP_CARD];

	// Les modes qu'un prestataire encaisse : relier le compte les active, et leur état ne se change pas à la main (`Method::acceptStatusUpdate()`)
	const PARTNER_CARDS = [self::ONLINE_CARD, self::SUMUP_CARD];

	/** Les prestataires d'une carte créée par la structure, dans l'ordre de la liste (`payment\Method::cardProvider`). */
	const PROVIDERS = [Method::SQUARE, Method::ZETTLE, Method::MYPOS, Method::UP2PAY, Method::VIVA, Method::OTHER];

	/**
	 * Les modes qui arrivent sur le compte bancaire : ils se rapprochent d'une opération bancaire et n'entrent dans aucun
	 * cahier de caisse (`getForCash()`), le compte 53 ne recevant que des espèces (PCG, art. 1215-53). Wero est un
	 * virement instantané (décidé le 2026-12-09).
	 */
	const BANK = [self::TRANSFER, self::DIRECT_DEBIT, self::BILL_EXCHANGE, self::WERO];

	/**
	 * Les modes fournis par défaut avec lesquels une structure paie un fournisseur. Les autres ne servent
	 * qu'à encaisser (paiement en ligne, terminal SumUp, cagnotte, Wero), et un mode personnalisé n'a pas de fqn.
	 */
	const PURCHASE = [self::CARD, self::CHECK, self::CASH, self::TRANSFER, self::DIRECT_DEBIT, self::BILL_EXCHANGE];

	const SUMUP_NAME = 'Carte bancaire par SumUp';

	const SUMUP_SYSTEM = 'system';
	const SUMUP_CONVERTED = 'converted';
	const SUMUP_CREATED = 'created';
	const SUMUP_AMBIGUOUS = 'ambiguous';

	/**
	 * Le type de client n'entre pas dans l'API : chaque propriété de ces listes y devient obligatoire pour tout client
	 * (`\ModuleApi::convertProperties()`), et un mode créé par l'API reste proposé à tous, la valeur par défaut.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ($origin === 'api') ? ['name'] : ['name', 'customerType', 'status'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return function(Method $e) use($origin) {

			$properties = [];

			if($e->acceptStatusUpdate()) {
				$properties[] = 'status';
			}

			if(
				$origin !== 'api' and
				$e->acceptCustomerTypeUpdate()
			) {
				$properties[] = 'customerType';
			}

			// Le nom d'une carte se fait de son prestataire, qui seul se modifie
			if($e['cardProvider'] !== NULL) {
				if($origin !== 'api') {
					$properties[] = 'cardProvider';
					$properties[] = 'cardProviderOther';
				}
			} else if($e['fqn'] === NULL) {
				$properties[] = 'name';
			}

			// Comme le prestataire d'une carte, le numéro Wero ne se saisit qu'à l'écran : l'élément de l'API ne le rend pas
			if(
				$origin !== 'api' and
				$e['fqn'] === MethodLib::WERO
			) {
				$properties[] = 'phone';
			}

			if($e->acceptRestrictions()) {
				$properties = array_merge($properties, ['limitGroups', 'excludeGroups', 'limitCustomers', 'excludeCustomers']);
			}

			return $properties;

		};

	}

	/**
	 * Les modes Wero qu'une structure a créés avant le mode fourni : sans fqn ni prestataire de carte, non supprimés, et
	 * dont le nom porte le mot « wero » une fois mis en minuscules et sans accents (« Wéro 06 12 34 56 78 », pas
	 * « Werotel »). Le script de copie du mode fourni écarte leurs structures, la reprise les range sous le fqn : les deux
	 * lisent cette règle (`migration/2026-12-09-wero-reference.md`).
	 */
	public static function getCreatedWero(): \Collection {

		// Le classement de `name` ignore la casse et les accents dans un LIKE, pas dans un REGEXP : le mot se juge ici
		return Method::model()
			->select(['id', 'name', 'fqn', 'structure', 'cardProvider', 'phone', 'status'])
			->whereStructure('!=', NULL)
			->whereFqn(NULL)
			->whereCardProvider(NULL)
			->whereStatus('!=', Method::DELETED)
			->whereName('LIKE', '%wero%')
			->sort(['id' => SORT_ASC])
			->getCollection()
			->find(function(Method $eMethod) {

				$name = \Normalizer::normalize(mb_strtolower($eMethod['name']), \Normalizer::FORM_D);

				return preg_match('/\bwero\b/u', preg_replace('/\p{Mn}/u', '', $name)) === 1;

			});

	}

	/**
	 * La reprise des modes de `getCreatedWero()`, mode par mode, que les étapes 2 et 3 de
	 * `migration/2026-12-09-wero-reference.md` ont jouée (leur script est retiré du dépôt). Un mode se range sous le fqn `wero` avec le numéro que son nom porte
	 * (`WERO_SORT`), ou arrête la reprise sur un cas que personne n'a tranché (`WERO_STOP`) : deux modes Wero dans la
	 * structure, une structure qui a déjà le mode fourni, des chiffres qui ne font pas un numéro de téléphone.
	 *
	 * Un mode sur lequel un cahier de caisse est ouvert, ou qu'un cahier reçoit, est gardé tel quel (`WERO_GUARD`, décidé
	 * le 2026-12-09) : Wero entre dans les modes bancaires, que `getForCash()` ne propose à aucun nouveau cahier, et le
	 * cahier d'un mode bancaire se traite à part (`cash\Register::acceptUpdateInitial()`) : ranger le mode changerait le
	 * traitement d'un cahier qui tourne déjà. Le mode reste personnalisé, sans fqn ni numéro, et sa structure n'a pas reçu
	 * la copie du mode fourni. Un cahier qui s'ajoute à un autre cas arrête quand même.
	 *
	 * @return array<int, array{eMethod: Method, phone: ?string, problems: string[], registers: int[], verdict: string}>
	 */
	public static function getCreatedWeroPlan(): array {

		$cMethod = self::getCreatedWero();

		$structures = $cMethod->getColumnCollection('structure')->getIds();

		$structuresWithReference = ($structures === []) ? [] : Method::model()
			->select(['structure'])
			->whereStructure('IN', $structures)
			->whereFqn(self::WERO)
			->getCollection()
			->getColumnCollection('structure')
			->getIds();

		$countByStructure = array_count_values($cMethod->makeArray(fn(Method $eMethod) => $eMethod['structure']['id']));

		$plan = [];

		foreach($cMethod as $eMethod) {

			$phone = self::extractWeroPhone($eMethod['name']);

			$problems = [];

			if($countByStructure[$eMethod['structure']['id']] > 1) {
				$problems[] = 'plusieurs modes Wero dans la structure';
			}

			if(in_array($eMethod['structure']['id'], $structuresWithReference, TRUE)) {
				$problems[] = 'la structure a déjà le mode fourni';
			}

			if(
				$phone === NULL and
				preg_match('/[0-9]/', $eMethod['name']) === 1
			) {
				$problems[] = 'des chiffres sans numéro de téléphone lisible';
			}

			$registers = self::getCashRegisters($eMethod);

			if($problems !== []) {

				if($registers !== []) {
					$problems[] = 'cahiers de caisse '.implode(', ', $registers);
				}

				$verdict = self::WERO_STOP;

			} else if($registers !== []) {
				$verdict = self::WERO_GUARD;
			} else {
				$verdict = self::WERO_SORT;
			}

			$plan[] = [
				'eMethod' => $eMethod,
				'phone' => $phone,
				'problems' => $problems,
				'registers' => $registers,
				'verdict' => $verdict,
			];

		}

		return $plan;

	}

	/**
	 * Un numéro français, en chiffres séparés ou non par des espaces ou des points : c'est la forme des noms mesurés. Des
	 * chiffres collés devant ou derrière en feraient un autre numéro, qui arrête la reprise plutôt que d'être tronqué.
	 */
	private static function extractWeroPhone(string $name): ?string {

		if(preg_match('/(?<![0-9])(?:\+33 ?|0)[1-9](?:[ .]?[0-9]{2}){4}(?![0-9])/', $name, $match) !== 1) {
			return NULL;
		}

		return str_replace('.', ' ', $match[0]);

	}

	/**
	 * Les cahiers de caisse ouverts sur le mode, ou qui le reçoivent, dans la base de la structure, branchée sans
	 * migration ; aucun quand la comptabilité n'a pas de base (une copie de dev sans elle). Une base qu'aucune visite n'a
	 * migrée n'a pas encore `cashRegisterMethod` : une table absente n'y désigne aucun mode. Le processus reste branché sur
	 * la base de la structure du mode.
	 *
	 * @return int[]
	 */
	private static function getCashRegisters(Method $eMethod): array {

		$eStructure = \structure\StructureLib::getById($eMethod['structure']);
		$base = \structure\StructureSetting::getDatabaseName($eStructure);

		if(
			$eStructure->hasAccounting() === FALSE or
			\data\SchemaLib::hasDatabase($base) === FALSE
		) {
			return [];
		}

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$registers = \cash\Register::model()
			->select(['id'])
			->wherePaymentMethod($eMethod)
			->getCollection()
			->getIds();

		if(\data\SchemaLib::hasTable($base, 'cashRegisterMethod')) {

			$registers = array_merge($registers, \cash\RegisterMethod::model()
				->select(['register'])
				->wherePaymentMethod($eMethod)
				->getCollection()
				->getColumnCollection('register')
				->getIds());

		}

		return array_values(array_unique($registers));

	}

	/**
	 * Recopie le référentiel dans la structure, et se rejoue sur une structure qui a déjà ses moyens : la contrainte
	 * `(structure, fqn)` saute ceux qu'elle porte déjà, que la structure les ait renommés, désactivés ou restreints.
	 * C'est ce qui permet au bac à sable de garnir les structures de test créées sans référentiel
	 * (`commercialisation/payment/migration/2026-11-23-bac-a-sable-moyens-de-paiement.php`).
	 */
	public static function duplicateForStructure(\structure\Structure $eStructure): void {

		$cMethod = Method::model()
			->select(Method::getSelection())
			->whereStructure(NULL)
			->getCollection();

		$cMethod->map(function(Method $eMethod) use($eStructure) {
			$eMethod['id'] = NULL;
			$eMethod['structure'] = $eStructure;
		});

		Method::model()
			->option('add-ignore')
			->insert($cMethod);

		self::deleteCache($eStructure);

	}

	public static function isSelectable(\structure\Structure $eStructure, Method $eMethod): bool|Method {

		return Method::model()
			->select(Method::getSelection())
			->whereStructure($eStructure)
			->whereOnline(FALSE)
			->get($eMethod);
	}

	/**
	 * Les modes de règlement d'une structure, lus une fois par processus.
	 *
	 * Le cache est porté ici et non par getCache() du module, qui n'offre aucun effacement : une
	 * écriture le laisserait périmé jusqu'à la fin du processus, et toute lecture postérieure du
	 * même processus verrait l'état d'avant.
	 *
	 * Indexé par structure et jamais dans un scalaire : un même processus en traverse plusieurs
	 * (StructureLib::runAll()), et une entrée unique servirait à la seconde ce que la première a lu.
	 */
	private static array $cMethodByStructure = [];

	public static function deferred(\structure\Structure $eStructure): \Collection {

		return self::$cMethodByStructure[$eStructure['id']] ??= Method::model()
			->select(Method::getSelection())
			->whereStructure($eStructure)
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Sans structure sur la ligne écrite, rien ne dit quelle entrée est périmée : les modes vivent
	 * dans la base commune, donc la structure connectée n'est pas forcément celle de la ligne, et
	 * une ligne modèle (structure NULL) est copiée chez toutes. Tout effacer coûte alors une
	 * relecture, pour une écriture qui est rare.
	 */
	private static function clearCache(Method $e): void {

		$e->expects(['structure']);

		$eStructure = $e['structure'];

		if($eStructure->notEmpty()) {
			unset(self::$cMethodByStructure[$eStructure['id']]);
		} else {
			self::$cMethodByStructure = [];
		}

	}

	public static function deleteCache(\structure\Structure $eStructure): void {

		$eStructure->expects(['id']);

		unset(self::$cMethodByStructure[$eStructure['id']]);

	}

	public static function getByStructure(\structure\Structure $eStructure, ?bool $online, bool $onlyActive = TRUE): \Collection {

		return self::askCollection(fn(Method $e) => (
			($online === NULL or $e['online'] === $online) and
			($onlyActive === FALSE or $e['status'] === Method::ACTIVE)
		), $eStructure);

	}

	public static function getDefaultForShop(\structure\Structure $eStructure): \Collection {

		return self::askCollection(fn(Method $e) => (
			$e['status'] === Method::ACTIVE and
			$e['online'] === FALSE
		), $eStructure);

	}

	public static function getForBatch(\structure\Structure $eStructure): \Collection {

		return self::askCollection(fn(Method $e) => (
			$e['status'] === Method::ACTIVE and
			$e['fqn'] !== MethodLib::WALLET
		), $eStructure);

	}

	public static function getForBank(\structure\Structure $eStructure): \Collection {

		return self::askCollection(fn(Method $e) => in_array($e['fqn'], MethodLib::BANK), $eStructure);

	}

	/**
	 * Ce qu'une structure propose à ses clients, activé ou réservé à un type de client, ne dit rien de la
	 * façon dont elle paie ses fournisseurs : la liste ne lit ni `status` ni `customerType`.
	 */
	public static function getForPurchase(\structure\Structure $eStructure): \Collection {

		return self::askCollection(fn(Method $e) => $e->acceptPurchase(), $eStructure);

	}

	public static function getForCash(\structure\Structure $eStructure): \Collection {

		return self::askCollection(fn(Method $e) => (
			$e['status'] === Method::ACTIVE and
			in_array($e['fqn'], MethodLib::BANK) === FALSE and
			$e['fqn'] !== MethodLib::WALLET
		), $eStructure);

	}

	/**
	 * La caisse vend toujours comme à un particulier, même à un client nommé : elle refuse les clients professionnels
	 * (`\selling\Customer::acceptSaleMarket()`), et un mode réservé aux professionnels n'y a pas sa place.
	 */
	public static function getForMarket(\structure\Structure $eStructure, \selling\Customer $eCustomer): \Collection {

		return self::getByStructure($eStructure, FALSE)->find(fn(Method $eMethod) => (
			$eMethod->acceptCustomer($eCustomer) and
			$eMethod->acceptCustomerType(new \selling\Customer())
		));

	}

	/**
	 * Les moyens que la caisse en ligne propose à la vente `$eSale` : ceux de son client, sans la cagnotte sur une vente
	 * à total négatif qui ne peut rien lui rendre. Un tel total la recréditerait, et « Vente payée » ne recrédite que ce
	 * que l'avoir doit à la cagnotte (`PaymentMarketLib::getWalletCredit()`, `\selling\MarketLib::doPaidMarketSale()`).
	 */
	public static function getForMarketSale(\selling\Sale $eSale): \Collection {

		$eSale->expects(['structure', 'customer', 'priceIncludingVat']);

		$cMethod = self::getForMarket($eSale['structure'], $eSale['customer']);

		if(
			$eSale['priceIncludingVat'] < 0.0 and
			PaymentMarketLib::getWalletCredit($eSale, $eSale['customer']) <= 0.0
		) {
			return $cMethod->find(fn(Method $eMethod) => $eMethod['fqn'] !== self::WALLET);
		}

		return $cMethod;

	}

	/**
	 * Les moyens que l'écran de l'appareil propose à chacune de ses ventes, avant d'en connaitre le client : ceux de la
	 * caisse et la cagnotte, que l'écran ne propose qu'à un client qui en a une (`customerWallet`) et que la réception
	 * rejuge (`\selling\MarketLib::createFromMarketDevice()`).
	 */
	public static function getForMarketScreen(\structure\Structure $eStructure): \Collection {

		return self::getByStructure($eStructure, FALSE)->find(fn(Method $eMethod) => $eMethod->acceptCustomerType(new \selling\Customer()));

	}

	/**
	 * Le mode par défaut de la caisse (`\selling\Configuration::marketSalePaymentMethod`), parmi ceux qu'elle propose :
	 * un réglage posé avant que son mode ne soit réservé aux professionnels, ou désactivé depuis, se lit comme vide.
	 */
	public static function getMarketDefault(\structure\Structure $eStructure): Method {

		$eMethod = $eStructure->conf(\selling\Configuration::class)['marketSalePaymentMethod'];

		if($eMethod->empty()) {
			return new Method();
		}

		$cMethod = self::getForMarket($eStructure, new \selling\Customer());

		return $cMethod->offsetExists($eMethod['id']) ? $cMethod[$eMethod['id']] : new Method();

	}

	/**
	 * Les moyens qu'une vente envoyée par un appareil de caisse peut porter, par id : ceux de la caisse, désactivés
	 * compris, l'appareil ayant pu encaisser hors ligne avant que le gérant en désactive un. Un moyen supprimé n'en
	 * fait plus partie. La cagnotte en est, quel que soit le client : la réception la rejuge sous le verrou de la fiche
	 * du client, et met de côté la vente dont la cagnotte a été désactivée ou le client retiré depuis
	 * (`\selling\MarketLib::createFromMarketDevice()`).
	 */
	public static function getForMarketDevice(\structure\Structure $eStructure): \Collection {

		return self::getByStructure($eStructure, FALSE, onlyActive: FALSE)->find(fn(Method $e) => $e['status'] !== Method::DELETED);

	}

	public static function getForPayment(\structure\Structure $eStructure, \selling\Customer $eCustomer, bool $onlyActive): \Collection {

		return self::getByStructure($eStructure, NULL, onlyActive: $onlyActive)->find(fn($ePayment) => (
			$ePayment->acceptCustomer($eCustomer) and
			($eStructure->isAmap() === FALSE or \amap\SubscriptionPaymentLib::isMethodAccepted($ePayment))
		));

	}

	/**
	 * Les moyens de règlement qu'une personne peut choisir elle-même dans un formulaire.
	 *
	 * Le règlement en ligne en est absent : il n'est posé que par l'encaissement Stripe, qui seul
	 * connaît le `payment_intent` par lequel le cahier de caisse le rapprochera ensuite.
	 * `getForPayment()` reste plus large, c'est elle qui valide la méthode d'un règlement déjà
	 * enregistré, y compris en ligne.
	 */
	public static function getForManualPayment(\structure\Structure $eStructure, \selling\Customer $eCustomer): \Collection {

		return self::getForPayment($eStructure, $eCustomer, onlyActive: TRUE)->find(fn(Method $eMethod) => (
			$eMethod->isOnline() === FALSE and
			$eMethod->acceptCustomerType($eCustomer)
		));

	}

	/**
	 * Le mode par défaut du client, que reçoit le règlement d'une vente neuve. Une carte en ligne n'est posée que par Stripe
	 * et ne vaut aucun mode ici : les fiches qui la portent ne sont pas reprises (décidé le 2026-12-02), elles se lisent
	 * sans elle. Un mode désactivé depuis reste posé, comme le règlement qu'il aurait reçu à la main.
	 */
	public static function getDefaultForCustomer(\selling\Customer $eCustomer): Method {

		$eCustomer->expects(['defaultPaymentMethod']);

		if($eCustomer['defaultPaymentMethod']->empty()) {
			return new Method();
		}

		$eMethod = self::getById($eCustomer['defaultPaymentMethod']);

		if($eMethod->empty() or $eMethod->isOnline()) {
			return new Method();
		}

		return $eMethod;

	}

	public static function getForWallet(\structure\Structure $eStructure): \Collection {

		// Un crédit du porte-monnaie est saisi : la carte en ligne n'y est posée que par Stripe
		return self::getByStructure($eStructure, NULL)->find(fn($eMethod) => (
			$eMethod['fqn'] !== MethodLib::WALLET and
			$eMethod->isOnline() === FALSE
		));

	}

	public static function getByFqn(\structure\Structure $eStructure, string $fqn): Method {

		$cMethod = self::askCollection(fn(Method $e) => $e['fqn'] === $fqn, $eStructure);

		if($cMethod->notEmpty()) {
			return $cMethod->first();
		} else {
			return new Method();
		}

	}

	public static function findSumupMethods(\structure\Structure $eStructure): \Collection {

		return Method::model()
			->select(Method::getSelection())
			->whereStructure($eStructure)
			->whereStatus('!=', Method::DELETED)
			->getCollection()
			->find(fn(Method $e) => (
				$e['fqn'] === self::SUMUP_CARD or
				($e['fqn'] === NULL and str_contains(preg_replace('/[\s\-_]+/', '', mb_strtolower($e['name'])), 'sumup'))
			));

	}

	public static function getSumupState(\Collection $cMethod): string {

		if($cMethod->find(fn(Method $e) => $e['fqn'] === self::SUMUP_CARD)->notEmpty()) {
			return self::SUMUP_SYSTEM;
		}

		return match($cMethod->count()) {
			0 => self::SUMUP_CREATED,
			1 => self::SUMUP_CONVERTED,
			default => self::SUMUP_AMBIGUOUS,
		};

	}

	public static function getOrCreateSumup(\structure\Structure $eStructure): array {

		$cMethod = self::findSumupMethods($eStructure);
		$state = self::getSumupState($cMethod);

		switch($state) {

			case self::SUMUP_SYSTEM :
				$eMethod = $cMethod->find(fn(Method $e) => $e['fqn'] === self::SUMUP_CARD, limit: 1);
				break;

			case self::SUMUP_CONVERTED :
				$eMethod = $cMethod->first();
				$eMethod['fqn'] = self::SUMUP_CARD;
				$eMethod['name'] = self::SUMUP_NAME;
				$eMethod['status'] = Method::ACTIVE;
				self::update($eMethod, ['fqn', 'name', 'status']);
				break;

			case self::SUMUP_CREATED :
			case self::SUMUP_AMBIGUOUS :
				$eMethod = self::getNewSumup($eStructure);
				self::create($eMethod);
				break;

		}

		return ['state' => $state, 'eMethod' => $eMethod];

	}

	public static function getTemplates(): \Collection {

		return Method::model()
			->select(Method::getSelection())
			->whereStructure(NULL)
			->sort('name')
			->getCollection();

	}

	public static function getOrCreateSumupTemplate(): Method {

		$eMethod = Method::model()
			->select(Method::getSelection())
			->whereStructure(NULL)
			->whereFqn(self::SUMUP_CARD)
			->get();

		if($eMethod->empty()) {
			$eMethod = self::getNewSumup(new \structure\Structure());
			self::create($eMethod);
		}

		return $eMethod;

	}

	private static function getNewSumup(\structure\Structure $eStructure): Method {

		return new Method([
			'structure' => $eStructure,
			'fqn' => self::SUMUP_CARD,
			'name' => self::SUMUP_NAME,
			'online' => FALSE,
			'status' => Method::INACTIVE,
		]);

	}

	public static function activate(Method $e): void {

		if($e['status'] === Method::ACTIVE) {
			return;
		}

		$e['status'] = Method::ACTIVE;

		self::update($e, ['status']);

	}

	public static function getOnline(): \Collection {

		return Method::model()
			->select(Method::getSelection())
			->whereOnline(TRUE)
			->getCollection();

	}

	public static function updateCustomer(\selling\Customer $eCustomerFrom, \selling\Customer $eCustomerTo): void {

		foreach(['limitCustomers', 'excludeCustomers'] as $property) {

			$cMethod = Method::model()
				->select(['id', $property])
				->or(
					fn() => $this->whereStructure($eCustomerFrom['structure']),
					fn() => $this->whereStructure(NULL)
				)
				->where(new \Sql('JSON_CONTAINS('.$property.', "'.$eCustomerFrom['id'].'")'))
				->getCollection();

			foreach($cMethod as $eMethod) {

				$customers = array_values(array_unique(array_map(
					fn($customer) => ($customer === $eCustomerFrom['id']) ? $eCustomerTo['id'] : $customer,
					$eMethod[$property]
				)));

				Method::model()->update($eMethod, [$property => $customers]);

			}

		}

		// Les lignes modèles que balaie la requête (structure NULL) n'entrent dans aucun mémo, que
		// deferred() borne à une structure : seule celle du client est à relire.
		self::deleteCache($eCustomerFrom['structure']);

	}

	/**
	 * Ce qui distingue une carte d'une autre dans la structure, et en fait le nom : son prestataire, ou le nom donné à un
	 * autre prestataire, sans casse, accents, espaces ni ponctuation, pour qu'un « Up 2 Pay » saisi ne double pas Up2Pay.
	 * Un autre prestataire sans nom vaut `Method::OTHER`, et n'en admet donc qu'un.
	 */
	public static function getCardKey(string $cardProvider, ?string $cardProviderOther): string {

		if(
			$cardProvider === Method::OTHER and
			$cardProviderOther !== NULL
		) {
			return toFqn($cardProviderOther, '');
		}

		return $cardProvider;

	}

	/**
	 * Vrai pour un nom d'autre prestataire qui désigne SumUp ou Stripe : ils ont leur mode à eux, et un nom qui contient
	 * « sumup » ferait prendre la carte pour un mode SumUp (`findSumupMethods()`).
	 */
	public static function isCardProviderOtherReserved(string $cardProviderOther): bool {

		$key = self::getCardKey(Method::OTHER, $cardProviderOther);

		return (
			str_contains($key, 'sumup') or
			str_contains($key, 'stripe')
		);

	}

	/**
	 * Les cartes que la structure a déjà (`getCardKey()`), hors mode supprimé, sauf celle de `$eMethodExcept`.
	 *
	 * @return list<string>
	 */
	public static function getCardKeys(\structure\Structure $eStructure, Method $eMethodExcept = new Method(), bool $lock = FALSE): array {

		$mMethod = Method::model()
			->select(['cardProvider', 'cardProviderOther'])
			->whereStructure($eStructure)
			->whereCardProvider('!=', NULL)
			->whereStatus('!=', Method::DELETED);

		// Un mode en création n'a pas encore d'identifiant
		if($eMethodExcept->exists()) {
			$mMethod->whereId('!=', $eMethodExcept['id']);
		}

		if($lock) {
			$mMethod->option('for-update');
		}

		return $mMethod
			->getCollection()
			->makeArray(fn(Method $eMethod) => self::getCardKey($eMethod['cardProvider'], $eMethod['cardProviderOther']));

	}

	/**
	 * Une carte prend le nom de son prestataire (`MethodUi::getProviderName()`), à la création comme quand il change. Le
	 * doublon, refusé par `build()`, se relit sous verrou : deux ajouts simultanés du même prestataire en feraient deux.
	 */
	private static function prepareCardProvider(Method $e): bool {

		// Le nom saisi n'appartient qu'à un autre prestataire
		$e->add(['cardProviderOther' => NULL]);

		if($e['cardProvider'] !== Method::OTHER) {
			$e['cardProviderOther'] = NULL;
		}

		if(
			$e['cardProviderOther'] !== NULL and
			self::isCardProviderOtherReserved($e['cardProviderOther'])
		) {
			Method::fail('cardProviderOther.reserved');
			return FALSE;
		}

		if(in_array(self::getCardKey($e['cardProvider'], $e['cardProviderOther']), self::getCardKeys($e['structure'], $e, lock: TRUE), TRUE)) {
			Method::fail(($e['cardProvider'] === Method::OTHER) ? 'cardProviderOther.duplicate' : 'cardProvider.duplicate');
			return FALSE;
		}

		// Seule la reprise de `migration/2026-12-09-prestataire-carte.md`, qui ne passait pas par `build()`, a pu ranger un
		// mode en autre prestataire sans nom : il garde alors le sien
		if(
			$e['cardProvider'] !== Method::OTHER or
			$e['cardProviderOther'] !== NULL
		) {
			$e['name'] = MethodUi::getProviderName($e['cardProvider'], $e['cardProviderOther']);
		}

		return TRUE;

	}

	public static function create(Method $e): void {

		$e->add(['cardProvider' => NULL]);

		if($e['cardProvider'] === NULL) {
			parent::create($e);
		} else {

			Method::model()->beginTransaction();

			// Rien n'est écrit : la transaction se referme sans défaire celle d'un appelant
			if(self::prepareCardProvider($e) === FALSE) {
				Method::model()->commit();
				return;
			}

			parent::create($e);

			Method::model()->commit();

		}

		self::clearCache($e);

	}

	public static function update(Method $e, array $properties): void {

		if(in_array('cardProvider', $properties)) {

			Method::model()->beginTransaction();

			// Rien n'est écrit : la transaction se referme sans défaire celle d'un appelant
			if(self::prepareCardProvider($e) === FALSE) {
				Method::model()->commit();
				return;
			}

			parent::update($e, array_unique(array_merge($properties, ['cardProviderOther', 'name'])));

			Method::model()->commit();

		} else {
			parent::update($e, $properties);
		}

		self::clearCache($e);

		if(in_array('status', $properties)) {

			if(
				$e['fqn'] === self::WALLET and
				$e['status'] === Method::ACTIVE
			) {

				\structure\FeatureLib::updateFeature($e['structure'], 'hasWallet', TRUE);

			}

		}

	}

	public static function delete(Method $e): void {

		$e->expects(['id', 'structure']);

		if(
			Payment::model()
				->whereStructure($e['structure'])
				->whereMethod($e)
				->exists()
		) {
			Method::fail('deleteUsed');
			return;
		}

		if($e['structure']->hasAccounting()) {

			$e['structure'] = \structure\StructureLib::getById($e['structure']);
			\structure\StructureLib::connectDatabase($e['structure']);

			// Un mode reçu par un cahier « Carte bancaire » y est utilisé comme le mode d'un cahier
			if(
				\cash\Register::model()
				->wherePaymentMethod($e)
				->exists() or
				\cash\RegisterMethod::model()
				->wherePaymentMethod($e)
				->exists()
			) {
				Method::fail('deleteCashUsed');
				return;

			};

		}

		parent::delete($e);

		self::clearCache($e);

	}
}

