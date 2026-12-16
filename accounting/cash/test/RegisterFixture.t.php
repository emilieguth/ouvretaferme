<?php
namespace cash;

/**
 * Le décor commun des tests du paquet, monté par le test et non emprunté à la base.
 *
 * Demandé le 16/09 : « corrige tout pour que ça ne dépende pas du contenu ». Les tests du paquet
 * empruntaient les cahiers #3 (Stripe) et #4 (SumUp) de la structure 7 et des ventes réelles : un
 * rechargement depuis la production les a mis au rouge d'un coup, et chaque essai manuel dans le produit
 * déplaçait ce qu'ils mesuraient. Ils posent désormais leur cahier, leur client, leurs ventes et leurs
 * mouvements bancaires ici, dans la transaction de la méthode, que le `tearDown()` emporte.
 *
 * Ce décor porte ce qui ne tient pas au partenaire : le sac des couches et leur remise à zéro, le cahier
 * et son solde initial, le client, la vente, le marché, le mouvement bancaire, le partenaire et le tiers
 * d'une facture électronique. Le mode de règlement, lui, est propre au partenaire de la caisse, et
 * chaque décor le rend par `getMethod()` :
 * `SumupFixtureTest` pour `sumup-card`, `StripeFixtureTest` pour `online-card`.
 *
 * La structure hôte est celle du test (`static::STRUCTURE`) et non une structure neuve : celle-ci
 * n'aurait ni exercice, ni plan de comptes, ni `securing`, et `StructureLib::create()` émet un
 * `CREATE DATABASE` qui validerait la transaction. Ce qui se lit sans être posé se limite à ce décor
 * comptable et aux pièces uniques par schéma, que chaque décor déclare plutôt que de les supposer.
 *
 * ⚠️ Le rollback ne protège de rien dès qu'un DDL valide la transaction en cours, ce que fait toute
 * migration en MySQL. Un test n'écrit donc que pour la structure connectée : `SaleLib::create()` et
 * `CustomerLib::create()` appellent `StructureLib::connectDatabase()` sur la structure du document, qui
 * migre une base qui ne l'est pas. Un témoin d'une autre structure s'écrit sans le Lib, dans la base
 * commune seulement (`ReconciliateManualGuard`).
 */
abstract class RegisterFixtureTest extends \account\AccountingTest {

	/**
	 * Les comptes des cahiers de caisse : la trésorerie pour le cahier, la banque pour ce qui en sort.
	 * Nommés une fois parce qu'une structure qui ne les a pas ouverts doit les ouvrir avant le cahier.
	 */
	const ACCOUNT_REGISTER = '5113';
	const ACCOUNT_REGISTER_BANK = '5121';

	/**
	 * Les éléments déjà montés par les couches, indexés par leur clé. Un seul sac plutôt qu'une propriété
	 * par couche : ce que `setUp()` doit remettre à zéro ne se déclare alors nulle part, donc ne s'oublie
	 * pas, ni ici, ni dans les fichiers qui héritent et ajoutent les leurs.
	 */
	private array $fixtures = [];

	/** Le mode de règlement du décor, propre au partenaire. */
	abstract protected function getMethod(): \payment\Method;

	/**
	 * `\Test` garde l'objet d'une méthode à l'autre et n'appelle `init()` qu'une fois : sans cette remise
	 * à zéro, la méthode suivante réutiliserait des éléments dont la transaction a été annulée.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->fixtures = [];

	}

	/**
	 * Le rollback défait la base, pas la mémoire : `MethodLib` mémoïse les modes par structure et ne vide
	 * son cache que sur écriture, donc le mode annulé y reste après sa transaction. Même raison que la
	 * purge de `FinancialYearLib` que fait déjà `AccountingTest::tearDown()`.
	 *
	 * Mesuré le 16/09 : aucun fichier n'en dépend aujourd'hui, `MethodLib::create()` vidant le cache et
	 * `getMethod()` étant le premier geste de chaque méthode. Ce qu'elle couvre est l'ordre inverse, lire
	 * les modes de la structure avant d'avoir créé le sien, qui rendrait celui de la méthode précédente.
	 */
	public function tearDown(): void {

		parent::tearDown();

		\payment\MethodLib::deleteCache($this->eStructure);

		if(array_key_exists('reconciliationGapMax', $this->fixtures)) {
			\structure\Structure::getConnected()->conf(\account\Configuration::class)['reconciliationDifferenceAmountMax'] = $this->fixtures['reconciliationGapMax'];
		}

	}

	/**
	 * La couche `$key` telle que `$build` la monte, montée une seule fois par méthode de test.
	 *
	 * Le sac est vidé par `setUp()`, y compris pour les couches qui ne sont que lues et qu'aucun rollback
	 * ne défait : les remonter coûte une requête et dispense d'une exception que le lecteur suivant devrait
	 * comprendre.
	 */
	protected function once(string $key, \Closure $build): mixed {

		return $this->fixtures[$key] ??= $build();

	}

	/**
	 * L'écart d'arrondi que la passe par l'heure admet est le minimum du réglage de la structure et de
	 * `CashSetting::PARTNER_RECONCILIATION_GAP_MAX`. Le réglage s'édite dans le produit : un cas qui forme un
	 * couple à 0,07 € d'écart deviendrait muet, sans rougir, le jour où une structure le passe à 0. Les cas
	 * qui en dépendent le posent donc eux-mêmes.
	 *
	 * L'écriture est en mémoire, le réglage étant mémoïsé par structure, et `tearDown()` rend la valeur lue,
	 * ce qu'aucun rollback ne ferait, la mémoire ne participant pas à la transaction.
	 */
	protected function setReconciliationGapMax(float $amount): void {

		$eConfiguration = \structure\Structure::getConnected()->conf(\account\Configuration::class);

		$this->once('reconciliationGapMax', fn() => $eConfiguration['reconciliationDifferenceAmountMax']);

		$eConfiguration['reconciliationDifferenceAmountMax'] = $amount;

	}

	/**
	 * Un test n'a personne en ligne, quand plusieurs écritures datent leur geste de l'utilisateur connecté :
	 * `StripeLib::create()` pour `createdBy`, `SaleLib::close()` pour `closedBy`. Un administrateur de la
	 * structure le porte.
	 */
	protected function setAdminOnline(): void {

		$eMember = \structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get();

		\user\ConnectionLib::setOnline($eMember['user']);

	}

	/**
	 * `AccountingTest` ne sélectionne que l'identifiant et la version de la structure, quand une vente lit
	 * le type de la sienne.
	 */
	protected function getStructureFull(): \structure\Structure {

		return $this->once('structureFull', fn() => \structure\StructureLib::getById($this->eStructure['id']));

	}

	/**
	 * Le partenaire qu'une facture électronique du décor porte dans `partner`, tiré une fois par méthode.
	 *
	 * La colonne est un identifiant, et le produit ne lit d'elle que s'il désigne le partenaire de la
	 * connexion (`\invoicing\Invoicing::isFromConnectedPartner()`). Le décor ne se connecte à aucune
	 * plateforme : ses factures viennent d'un partenaire qui n'est pas connecté, et ne déclarent rien à la
	 * plateforme quand on les rapproche. Un cas qui éprouve une facture du partenaire connecté pose le sien
	 * avec le connecteur.
	 */
	protected function getPartner(): int {

		return $this->once('partner', fn() => random_int(900000000, 999999999));

	}

	protected function getThirdParty(): \thirdParty\ThirdParty {

		return $this->once('thirdParty', function() {

			$eThirdParty = new \thirdParty\ThirdParty();

			$fw = new \FailWatch();

			$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => 'Tiers du décor']);

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

			\thirdParty\ThirdPartyLib::create($eThirdParty);

			return $eThirdParty;

		});

	}

	/**
	 * Ce qu'une facture électronique du décor exige avant d'être posée. Le partenaire est un identifiant tiré
	 * à chaque méthode (`getPartner()`), il ne manque jamais : reste le tiers, que la facture prend pour
	 * vendeur ou acheteur.
	 */
	protected function requirePartner(): bool {

		return $this->assertTrue($this->getThirdParty()->notEmpty(), 'un tiers, que la facture électronique prend pour vendeur ou acheteur');

	}

	/**
	 * Un mode de règlement neuf, sans `fqn`, que rien de la structure ne porte et que rien ne réserve.
	 *
	 * C'est le seul mode réellement étanche du décor : celui de chaque partenaire occupe une paire
	 * `UNIQUE [structure, fqn]` que la production occupe aussi, `bank\MethodLib::SCHEMES` étant indexée
	 * par `fqn`. Un cas qui parle de ce que fait le cadriciel d'un mode quelconque — le cahier que rend un
	 * mode, la vente qu'un cahier ne propose pas — le pose donc ici plutôt que d'emprunter celui du
	 * partenaire, dont il lirait les règlements réels.
	 */
	protected function createMethod(): \payment\Method {

		$eMethod = new \payment\Method([
			'structure' => $this->eStructure,
			'fqn' => NULL,
			'name' => 'Mode du décor de caisse '.uniqid(),
			'online' => FALSE,
			'status' => \payment\Method::ACTIVE,
		]);

		\payment\MethodLib::create($eMethod);

		return $eMethod;

	}

	/**
	 * Un cahier neuf sur le mode du décor, ouvert par son solde initial.
	 *
	 * Le solde initial n'est pas un détail du scénario : `CashLib::create()` refuse toute écriture sur un
	 * cahier qui n'en a pas. Le cahier n'est jamais clôturé, donc `getImportMinimumDate()` rend la date
	 * d'ouverture et aucune borne ne dépend plus de ce que porte la production.
	 *
	 * Sans date, le cahier reste non initialisé : c'est l'état voulu par les cas qui ne portent que sur la
	 * sélection d'un cahier par son mode, et l'ouvrir leur donnerait une écriture dont ils ne disent rien.
	 */
	protected function createRegister(?string $dateOpen = NULL, float $balance = 0.0, \payment\Method $eMethod = new \payment\Method(), bool $hasAccounts = FALSE): Register {

		$eRegister = new Register([
			'paymentMethod' => $eMethod->notEmpty() ? $eMethod : $this->getMethod(),
			'hasAccounts' => $hasAccounts,
			// Ce sont les comptes posés qui décident si une ligne de frais porte un compte
			// (`TransactionLib`), pas leur valeur.
			'accountNumber' => $hasAccounts ? self::ACCOUNT_REGISTER : NULL,
			'bankAccountNumber' => $hasAccounts ? self::ACCOUNT_REGISTER_BANK : NULL,
		]);

		// Le compte du cahier se crée au plan au nom de qui crée le cahier (`RegisterLib::buildAccount()`)
		if($hasAccounts) {
			$this->setAdminOnline();
		}

		RegisterLib::create($eRegister);

		if($dateOpen !== NULL) {

			CashLib::create(new Cash([
				'register' => $eRegister,
				'date' => $dateOpen,
				'type' => Cash::CREDIT,
				'source' => Cash::INITIAL,
				'amountIncludingVat' => $balance,
			]));

		}

		return RegisterLib::getById($eRegister['id']);

	}

	/**
	 * Le cas courant : un cahier ouvert dès la première date que la structure autorise, donc prêt à
	 * recevoir une écriture. La date d'ouverture d'un cahier se lit dans une UI (`CashUi::getFirstDate()`),
	 * que le produit lui-même interroge depuis `Cash.e.php` et `Register.l.php` : la nommer ici une fois
	 * évite que chaque fichier du paquet la redemande, et le jour où elle descend dans un Setting, un seul
	 * appel suivra.
	 */
	protected function createRegisterOpen(float $balance = 0.0, \payment\Method $eMethod = new \payment\Method(), bool $hasAccounts = FALSE): Register {

		return $this->createRegister(CashUi::getFirstDate(), $balance, $eMethod, $hasAccounts);

	}

	/**
	 * Les cahiers reliés actifs de la structure ont tous un import qui couvre ce jour : le cahier carte ne
	 * retient plus les règlements carte de ce jour pour eux (lot 8 du chantier cahier-a-traiter, R3). Sans
	 * cet import, un règlement du jour attend l'import suivant d'un cahier relié, et le cahier carte ne le
	 * voit pas.
	 */
	protected function importLinkedRegistersUntil(string $day): void {

		foreach(RegisterLib::getActive()->find(fn($eRegister) => $eRegister->isLinked()) as $eRegister) {

			ImportLib::create(new Import([
				'register' => $eRegister,
				'partner' => $eRegister->getPartner(),
				'startDate' => $day.' 00:00:00',
				'endDate' => date('Y-m-d', strtotime($day.' + 1 day')).' 00:00:00',
				'result' => [],
				'status' => Import::FULL,
				'automatic' => FALSE,
			]));

		}

	}

	/**
	 * Le client des ventes du décor, créé plutôt que pris parmi ceux de la structure : le premier client
	 * actif d'une base rechargée n'est pas le même d'une fois sur l'autre, et rien n'oblige la production
	 * à en garder un. L'adresse est en `example.org`, domaine réservé où aucun envoi n'est délivré.
	 */
	protected function getCustomer(): \selling\Customer {

		return $this->once('customer', function() {

			$eCustomer = new \selling\Customer([
				'structure' => $this->getStructureFull(),
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::INDIVIDUAL,
				'name' => 'Client du décor de caisse '.uniqid(),
				'firstName' => 'Décor',
				'lastName' => 'Caisse',
				'email' => 'register-fixture-ai-'.uniqid().'@example.org',
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			\selling\CustomerLib::create($eCustomer);

			return \selling\CustomerLib::getById($eCustomer['id']);

		});

	}

	/** Le client d'un marché est collectif : `Sale::acceptMarket()` n'en accepte pas d'autre. */
	protected function getCustomerCollective(): \selling\Customer {

		return $this->once('customerCollective', function() {

			$eCustomer = new \selling\Customer([
				'structure' => $this->getStructureFull(),
				'type' => \selling\Customer::PRIVATE,
				'destination' => \selling\Customer::COLLECTIVE,
				'name' => 'Marché du décor de caisse '.uniqid(),
				'email' => 'register-fixture-ai-market-'.uniqid().'@example.org',
				'invoiceCountry' => \user\CountryLib::getByCode('FR'),
				'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			]);

			\selling\CustomerLib::create($eCustomer);

			return \selling\CustomerLib::getById($eCustomer['id']);

		});

	}

	/**
	 * Une vente payée par le mode du décor, avec son article et son règlement, telle que l'import la
	 * trouve. `$properties` l'emporte sur les valeurs par défaut.
	 */
	protected function createSale(float $amount, string $paidAt, string $profile = \selling\Sale::SALE, array $properties = [], bool $withPayment = TRUE, bool $withItem = TRUE): \selling\Sale {

		$eStructure = $this->getStructureFull();
		$eCustomer = $this->getCustomer();

		$eSale = new \selling\Sale($properties + [
			'structure' => $eStructure,
			'profile' => $profile,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'taxes' => \selling\Sale::INCLUDING,
			'hasVat' => TRUE,
			'vatApplication' => \selling\Sale::NORMAL,
			'preparationStatus' => \selling\Sale::DELIVERED,
			'deliveredAt' => substr($paidAt, 0, 10),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		\selling\SaleLib::create($eSale);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		if($withItem) {
			$this->createItem($eSale, $amount);
		}

		if($withPayment) {

			\payment\PaymentTransactionLib::createForTransaction($eSale, new \payment\Payment([
				'method' => $this->getMethod(),
				'status' => \payment\Payment::PAID,
				'amountIncludingVat' => $amount,
				'paidAt' => substr($paidAt, 0, 10),
			]));

		}

		return \selling\SaleLib::getById($eSale['id']);

	}

	/**
	 * Un marché clos et ses ventes de caisse, une par montant, toutes payées par le mode du décor, ou
	 * par `$eMethod` : `PaymentMarketLib::fillMethod()` refuse un mode en ligne, et un décor dont le mode
	 * l'est (Stripe) encaisse ses ventes de caisse par un mode tenu à la main, comme au stand.
	 *
	 * Le marché suit le chemin du produit et rien d'autre : garni, ouvert, encaissé vente par vente, clos
	 * par `MarketLib::close()`. C'est la clôture qui pose `closed` sur le marché **et** sur ses ventes de
	 * caisse, et qui fait naître le règlement groupé par `PaymentMarketLib::updateAggregation()` ; le poser
	 * à la main donnerait un marché clos sans groupé, que le produit ne fabrique jamais, et
	 * `SaleLib::update()` refuse d'ailleurs `closed` dans ses propriétés.
	 *
	 * Les deux conditions comptent pour `joinMarketHandled()` : une vente de caisse ne se rapproche qu'une
	 * fois son marché clos, et le groupé de son mode ne doit pas être déjà traité, il ne l'est pas ici,
	 * il vient de naître.
	 *
	 * L'article du marché porte le plus gros des montants : c'est lui le parent des articles des ventes de
	 * caisse (`Item::parent`, `replaceCheck`), et son prix ne sert à aucune des assertions, le marché tirant
	 * son total de l'agrégation de ses ventes.
	 */
	protected function createMarket(array $amounts, string $paidAt, \payment\Method $eMethod = new \payment\Method()): \selling\Sale {

		$eSaleMarket = $this->createMarketOpen($amounts, $paidAt, $eMethod);

		\selling\MarketLib::close(\selling\SaleLib::getById($eSaleMarket['id']));

		return \selling\SaleLib::getById($eSaleMarket['id']);

	}

	/**
	 * Le même marché avant sa clôture : ses ventes de caisse sont encaissées, aucun règlement groupé n'est né.
	 * C'est l'état que le pointage lit (lot 3 du rapprochement SumUp), et que le cahier retient.
	 *
	 * `$amounts` accepte un mode par vente, `[montant, mode]`, pour un marché où le vendeur a mêlé les modes.
	 */
	protected function createMarketOpen(array $amounts, string $paidAt, \payment\Method $eMethod = new \payment\Method()): \selling\Sale {

		$this->setAdminOnline();

		$eMethodMarket = $eMethod->notEmpty() ? $eMethod : $this->getMethod();

		$sales = array_map(fn($amount) => is_array($amount) ? $amount : [$amount, $eMethodMarket], $amounts);

		$eStructure = $this->getStructureFull();
		$date = substr($paidAt, 0, 10);

		$eSaleMarket = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::MARKET,
			'customer' => $this->getCustomerCollective(),
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'deliveredAt' => $date,
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		\selling\SaleLib::fillVat($eSaleMarket);
		\selling\SaleLib::create($eSaleMarket);

		$eItemMarket = $this->createItem($eSaleMarket, max(array_column($sales, 0)))->first();

		\selling\SaleLib::updatePreparationStatus(\selling\SaleLib::getById($eSaleMarket['id']), \selling\Sale::SELLING);

		foreach($sales as [$amount, $eMethodSale]) {

			$eSale = \selling\MarketLib::createFromMarket(\selling\SaleLib::getById($eSaleMarket['id']));

			$this->createItem(\selling\SaleLib::getById($eSale['id']), $amount, $eItemMarket);

			$eSale = \selling\SaleLib::getById($eSale['id']);

			\payment\PaymentMarketLib::fillMethod($eSale, $eMethodSale);

			\selling\MarketLib::doPaidMarketSale(\selling\SaleLib::getById($eSale['id']));

		}

		/**
		 * `PaymentMarketLib::pay()` encaisse au jour du geste, et le groupé se date sur `deliveredAt`
		 * (`calculateAggregation()`) : un marché daté d'hier sortirait d'ici avec des ventes de caisse
		 * réglées aujourd'hui et un groupé daté d'hier, ce que la production ne connaît pas, elle encaisse
		 * le marché le jour où il se tient. Aucun geste du produit ne date un encaissement dans le passé, et
		 * `PaymentLib::update()` refuse de toute façon un règlement clos : les deux dates se rejoignent par
		 * une écriture de masse, annulée avec la transaction du test.
		 *
		 * Elle garde un **tableau** de valeurs et non un élément : `getUpdateCondition()`
		 * (`framework/core/Module.php:3989`) ajoute `AND id = <id>` dès qu'on lui passe un élément porteur
		 * d'un id, ce qui réduirait la portée à un seul règlement sans rien signaler.
		 */
		if($date !== \Clock::date()) {

			\payment\Payment::model()
				->whereSale('IN', \selling\SaleLib::getByParent(\selling\SaleLib::getById($eSaleMarket['id']), FALSE))
				->update(['paidAt' => $date]);

		}

		return \selling\SaleLib::getById($eSaleMarket['id']);

	}

	/** Le cas à une vente, pour les fichiers qui n'ont besoin que d'elle. */
	protected function createMarketSale(float $amount, string $paidAt, \payment\Method $eMethod = new \payment\Method()): \selling\Sale {

		$eSaleMarket = $this->createMarket([$amount], $paidAt, $eMethod);

		return \selling\SaleLib::getById(\selling\SaleLib::getByParent($eSaleMarket, FALSE)->first()['id']);

	}

	/** Les règlements des ventes de caisse d'un marché sur le mode du décor, dans l'ordre de leur création. */
	protected function getMarketSalePayments(\selling\Sale $eSaleMarket): array {

		return \payment\Payment::model()
			->select('id')
			->join(\selling\Sale::model(), 'm1.sale = m2.id')
			->where('m2.marketParent', $eSaleMarket['id'])
			->where('m1.method', $this->getMethod())
			->sort(['m1.id' => SORT_ASC])
			->getCollection()
			->getIds();

	}

	/** Le règlement groupé que la clôture du marché a fait naître sur le mode du décor. */
	protected function getMarketPaymentGroup(\selling\Sale $eSaleMarket): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection())
			->whereSale($eSaleMarket)
			->whereMethod($this->getMethod())
			->get();

	}

	/**
	 * Le règlement d'une vente rapproché d'un mouvement bancaire de son montant, comme le panneau le poste :
	 * `build()` traverse l'étape `reconcilable` de `Reconciliation.e.php`, qui refuse une vente de caisse d'un
	 * marché ouvert et un marché déjà traité de l'autre côté, puis `ReconciliationLib::create()` écrit. Rend le
	 * rapprochement relu, vide si `build()` l'a refusé.
	 */
	protected function reconciliateSalePayment(\payment\Payment $ePayment, string $label): \bank\Reconciliation {

		$eCashflow = self::createCashflow(\bank\Cashflow::CREDIT, $ePayment['amountIncludingVat'], 'Règlement du décor rapproché en banque');

		$fw = new \FailWatch();

		$eReconciliation = new \bank\Reconciliation(['source' => \bank\Reconciliation::SALE, 'payment' => $ePayment]);

		$eReconciliation->build(\bank\ReconciliationLib::getPropertiesCreate(), [
			'source' => \bank\Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $ePayment['method']['id'],
			'amount' => $ePayment['amountIncludingVat'],
		]);

		if($this->assertTrue($fw->ok(), $label.' se rapproche en banque, refus '.json_encode($fw->get())) === FALSE) {
			return new \bank\Reconciliation();
		}

		\bank\ReconciliationLib::create($eReconciliation);

		return \bank\ReconciliationLib::getById($eReconciliation['id']);

	}

	/**
	 * L'article d'une vente, construit comme le formulaire le poste : `ItemLib::buildFromInput()` est le
	 * seul chemin qui calcule les prix et la TVA de la vente.
	 */
	protected function createItem(\selling\Sale $eSale, float $amount, \selling\Item $eItemParent = new \selling\Item(), float $vatRate = 5.5): \Collection {

		$input = [];

		$properties = ['product' => '', 'nature' => \selling\Item::GOOD, 'organic' => \product\Product::NO, 'qualities' => [], 'name' => 'Panier du décor de caisse', 'packaging' => '', 'locked' => \selling\Item::PRICE, 'unit' => '', 'unitPrice' => $amount, 'unitPriceDiscount' => '', 'number' => 1, 'price' => '', 'vatRate' => $vatRate];

		if($eItemParent->notEmpty()) {
			$properties['parent'] = $eItemParent['id'];
		}

		foreach($properties as $property => $value) {
			$input[$property][0] = $value;
		}

		$fw = new \FailWatch();
		$cItem = \selling\ItemLib::buildFromInput($eSale, $input, TRUE);
		$this->assertTrue($fw->ok(), 'article de la vente refusé : '.json_encode($fw->get()));

		\selling\ItemLib::createCollection($eSale, $cItem);

		return $cItem;

	}

	/** Le dernier maillon de la chaîne d'une ligne signe la ligne telle qu'en base, et son HMAC se recalcule. */
	protected function assertLastSignatureMatches(Cash $eCash): void {

		$eCashStored = CashLib::getById($eCash['id']);

		$eSignature = \securing\Signature::model()
			->select(\securing\Signature::getSelection())
			->whereSource(\securing\Signature::CASH)
			->whereReference($eCash['id'])
			->sort(['id' => SORT_DESC])
			->get();

		$this->assertEquals(serialize(CashLib::getSignatureData($eCashStored)), $eSignature['data'], 'le dernier maillon signe la ligne telle qu\'en base');
		$this->assertEquals(\securing\SignatureLib::getHmac($eSignature), $eSignature['hmac'], 'et son HMAC se recalcule');

	}

	/**
	 * Un mouvement bancaire de la structure, écrit en base et daté du jour. Son import doit exister, la
	 * propriété n'étant pas nullable. C'est `SuggestionLib` qui décide, sur le libellé et rien d'autre,
	 * s'il ressemble à un versement du compte du partenaire (`bank\MethodLib::SCHEMES`).
	 *
	 * Sans instance, pour un fichier qui a besoin d'une opération bancaire sans étendre ce décor : un cahier
	 * Stripe ou SumUp ne s'ouvre qu'une fois la banque importée (`Register::properties()`).
	 */
	public static function createCashflow(string $type, float $amount, string $memo, string $date = ''): \bank\Cashflow {

		$eImport = new \bank\Import([
			'filename' => 'register-fixture-ai.ofx',
			'startDate' => \Clock::datetime(),
			'endDate' => \Clock::datetime(),
			'result' => [],
			'status' => \bank\Import::FULL,
			'source' => \bank\Import::OFX,
		]);

		\bank\ImportLib::create($eImport);

		$eCashflow = new \bank\Cashflow([
			'import' => $eImport,
			'date' => ($date === '') ? \Clock::date() : $date,
			'type' => $type,
			'amount' => $amount,
			'memo' => $memo,
			'status' => \bank\Cashflow::WAITING,
			'cashStatus' => \bank\Cashflow::WAITING,
		]);

		\bank\CashflowLib::create($eCashflow);

		return $eCashflow;

	}

}
?>
