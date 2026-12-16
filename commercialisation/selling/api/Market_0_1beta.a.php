<?php
namespace selling;

/**
 * La caisse enregistreuse : un marché est une selling\Sale de profil MARKET, dont les lignes sont les
 * articles proposés à la vente ce jour-là, avec leur prix du jour. Les ventes encaissées sont d'autres
 * ventes, rattachées par marketParent, cf MarketSale_0_1betaApi.
 *
 * Le marché suit son propre cycle : préparé (brouillon ou confirmé), ouvert à la vente (selling), puis
 * clôturé (delivered). Ses totaux ne sont pas ceux de ses lignes mais l'agrégat des ventes encaissées,
 * recalculé par MarketLib::updateSaleMarket() à chaque vente payée.
 *
 * Les cinq ressources qui portent selling\Sale déclarent chacune leur sortie : Api::element() les
 * empile et getElement() retient celle dont le prédicat de profil accepte la vente. Aucune n'en pose
 * sans prédicat, si bien qu'une vente d'un profil sans ressource — l'achat, seul dans ce cas et
 * délibérément hors API — échoue à l'export au lieu d'en emprunter une qui ne la décrit pas. Les
 * getNewModel() la filtrent déjà en amont.
 */
class Market_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'market';

	// Un groupe lit sans écrire les ventes et la caisse : l'inscription à une formation écrit seule la vente de la place (`ApiData::validateCommunityWrite()`)
	const COMMUNITY_WRITE = FALSE;

	public function __construct() {

		$this->list(
			'marketList',
			[
				'?customer' => Sale::getValidator('customer'),
				'?preparationStatus' => Sale::getValidator('preparationStatus'),
				'?deliveredAtFrom' => new \FilterValidator('date'),
				'?deliveredAtTo' => new \FilterValidator('date'),
			]
		);

		/**
		 * Les structures où la personne du jeton gère les ventes, et leurs marchés ouverts, pour la caisse mobile
		 * seule : la route ne porte aucune structure (`ApiRoute::run()` la refuse à une clé). Ce que
		 * l'écran montre à cette personne : le sélecteur de structures (`StructureLib::getOnline()`), la page de la
		 * caisse (`commercialisation/selling/page/index.p.php`, `/ferme/{id}/caisse`), que `canSelling()` lui ouvre.
		 * `subscription` dit si l'offre de la structure ouvre la caisse mobile, que la route d'une structure refuse
		 * sans elle (`ApiData::authorizedOfficial()`). `rights` dit les gestes que la personne y peut faire
		 * (`MarketLib::getRightsBy()`).
		 */
		$this->requestGet('marketStructureList', [], function(\ApiData $data) {

			// La route n'ouvre aucune structure : les adhésions se lisent par le compte du jeton, puis les ventes de
			// marché des structures qu'elles désignent
			$cStructure = \structure\StructureLib::getSellingByUser($data->eAccessToken['user']);
			$ccSale = MarketLib::getSellingByStructures($cStructure);

			$list = [];

			foreach($cStructure as $eStructure) {

				$list[] = [
					'id' => $eStructure['id'],
					'name' => $eStructure['name'],
					'logo' => new \media\StructureLogoUi()->getUrlByHash($eStructure['logo'], 'm'),
					'subscription' => $eStructure->acceptFeature(\structure\Structure::FEATURE_MARKET_MOBILE),
					'rights' => MarketLib::getRightsBy($eStructure, $data->eAccessToken['user']),
					'markets' => $data->exportCollection($ccSale[$eStructure['id']] ?? new \Collection()),
				];

			}

			$data->push('list', $list);

		}, reference: FALSE);

		/**
		 * Ce que la caisse mobile lit à l'ouverture, en un appel : les réglages de la caisse, les moyens de paiement
		 * qu'elle propose et les marchés ouverts. Ce sont ceux que l'écran de la caisse applique à qui gère les ventes
		 * (`sellingMarketSettings()`, `commercialisation/selling/page/market.p.php`) et que celui de l'appareil propose
		 * (`\payment\MethodLib::getForMarketScreen()`). L'adresse de facturation électronique, réglage de la gestion,
		 * n'en est pas : le scope de la caisse ne la montre pas.
		 */
		$this->requestGet('marketConfiguration', [], function(\ApiData $data) {

			$eConfiguration = $data->eStructure->conf(Configuration::class);
			$ePaymentMethod = \payment\MethodLib::getMarketDefault($data->eStructure);

			$data->push('marketSaleClosing', $eConfiguration['marketSaleClosing']);
			$data->push('marketSalePaymentMethod', $ePaymentMethod->empty() ? NULL : $ePaymentMethod['id']);
			$data->push('marketSaleDefaultDecimal', $eConfiguration['marketSaleDefaultDecimal']);
			$data->push('marketSaleGroup', $eConfiguration['marketSaleGroup']);
			$data->push('marketReceiptRollSize', $eConfiguration['marketReceiptRollSize']);
			$data->push('marketRound', $eConfiguration['marketRound']);
			$data->push('marketRoundAuto', $eConfiguration['marketRoundAuto']);
			$data->push('paymentMethods', $data->exportCollection(\payment\MethodLib::getForMarketScreen($data->eStructure)));
			$data->push('markets', $data->exportCollection(MarketLib::getSellingByStructures(new \Collection([$data->eStructure]))[$data->eStructure['id']] ?? new \Collection()));

		});

		$this->create('market');
		$this->read('market/{id}');

		/**
		 * Un marché ne se supprime que tant qu'il n'a pas ouvert : Sale::getDeleteStatuses() ne retient ni
		 * SELLING ni DELIVERED, et la clôture pose closed, qui ferme aussi tout retour en arrière. Une
		 * journée de caisse ne s'efface donc pas — c'est déjà la règle du web, acceptDelete() étant la
		 * même garde des deux côtés.
		 *
		 * Si des ventes existent malgré tout, SaleLib::delete() les rend autonomes plutôt que de les
		 * emporter : profil ordinaire, plus de marketParent, lignes détachées de leur article.
		 */
		$this->delete('market/{id}');

		// Les articles accompagnent déjà market/{id} : cette liste sert à les paginer sur un marché
		// fourni, et à les lire sans traîner le reste de la vente. Un panier proposé à l'étal rend son
		// contenu comme partout ailleurs, d'où la sous-sélection des ingrédients.
		$this->listBy('market/{id}/itemsList', fn(\ApiData $data) => new ItemModel()
			->select(['cItemIngredient' => ItemLib::delegateByIngredientOf()])
			->whereStructure($data->eStructure)
			->whereSale($data->e)
			->whereIngredientOf(NULL));

		// Les ventes encaissées sur ce marché. Une vente de caisse n'existe pas hors d'un marché : elle
		// se liste donc sous lui, et les filtres portent sur son avancement.
		$this->listBy(
			'market/{id}/salesList',
			fn(\ApiData $data) => new SaleModel()
				->whereStructure($data->eStructure)
				->whereMarketParent($data->e)
				->wherePreparationStatus(fn() => $data->get('preparationStatus'), if: $data->exists('preparationStatus'))
				->wherePaymentStatus(fn() => $data->get('paymentStatus'), if: $data->exists('paymentStatus')),
			[
				'?preparationStatus' => Sale::getValidator('preparationStatus'),
				'?paymentStatus' => Sale::getValidator('paymentStatus'),
			]
		);

		/**
		 * Les services d'appareil ouverts sur ce marché, ceux que la clôture constate et que `market/{id}/close` attend
		 * dans `marketDevices` (`MarketDeviceLib::getOpenByMarket()`), un service déclaré perdu compris : il n'est pas
		 * rendu. Le panneau de clôture de la caisse les montre à qui encaisse (`commercialisation/selling/page/market.p.php`,
		 * `close`). La liste se lit sans pagination : un marché ne tient que `SellingSetting::MARKET_DEVICE_OPEN` services
		 * ouverts à la fois.
		 *
		 * Ni la clé, ni la chaîne, ni les ventes en attente n'en sortent, pas plus que la page ne les lit
		 * (`MarketDeviceLib::getSelectionScreen()`) : un vendeur qui voit la liste n'a pas à recevoir ceux d'un collègue.
		 * La liste n'emprunte donc pas la sortie de `marketDevice/{id}`, qui les rend au preneur et à qui gère
		 * (`MarketDevice::canReadKeyBy()`). La perte d'un service, la page
		 * Postes de caisse la montre déjà à tout vendeur. Le numéro reçu ne sert à aucun geste sans être le preneur ou un
		 * administrateur (`MarketDevice::canReturnBy()`), les seuls à qui la page le pose sur le bouton de fermeture.
		 */
		$this->requestGet('market/{id}/devicesList', [], function(\ApiData $data) {

			$cMarketDevice = MarketDeviceLib::getOpenByMarket($data->e);

			$data->push('count', $cMarketDevice->count());
			$data->push('list', $cMarketDevice->makeArray(fn(MarketDevice $eMarketDevice) => [
				'id' => $eMarketDevice['id'],
				// Un compte fermé ne se nomme plus, comme sur le panneau (`MarketDeviceUi::getSeller()`)
				'user' => [
					'id' => $eMarketDevice['user']['id'],
					'firstName' => ($eMarketDevice['user']['status'] === \user\User::CLOSED) ? NULL : $eMarketDevice['user']['firstName'],
					'lastName' => ($eMarketDevice['user']['status'] === \user\User::CLOSED) ? NULL : $eMarketDevice['user']['lastName'],
				],
				'status' => $eMarketDevice['status'],
				'sequence' => $eMarketDevice['sequence'],
				'sales' => $eMarketDevice['sales'],
				// L'heure de création de la ligne est celle de la prise de service
				'takenAt' => $eMarketDevice['createdAt'],
				'lastSeenAt' => $eMarketDevice['lastSeenAt'],
				'lost' => ($eMarketDevice['lostAt'] !== NULL),
				'lostAt' => $eMarketDevice['lostAt'],
			]));

		});

		/**
		 * Les chiffres d'un marché que montre la page des ventes de la caisse (`sellingMarketSales()`,
		 * `commercialisation/selling/page/market.p.php`), ouvert comme clos : le nombre de ventes payées et leur montant
		 * tels que le marché les tient (`MarketLib::updateSaleMarket()`), le panier moyen du panneau de clôture
		 * (`MarketLib::getAverageBasket()`), la répartition par heure (`MarketLib::getByHour()`) et les règlements par
		 * mode, calculés sur les ventes payées tant que le marché n'est pas clos et enregistrés par sa clôture ensuite
		 * (`\payment\PaymentMarketLib::getAggregation()`), chacun avec le nombre de ventes qui le portent
		 * (`\payment\PaymentMarketLib::applySales()`).
		 *
		 * Les cumuls par article sont ceux de `market/{id}/itemsList`.
		 */
		$this->requestGet('market/{id}/stats', [], function(\ApiData $data) {

			$ccSale = SaleLib::getByParent($data->e);

			$cPayment = \payment\PaymentMarketLib::getAggregation($data->e, $ccSale);
			\payment\PaymentMarketLib::applySales($cPayment, $ccSale);

			$data->push('sales', $data->e['marketSales']);
			$data->push('priceIncludingVat', $data->e['priceIncludingVat']);
			$data->push('averageBasket', MarketLib::getAverageBasket($ccSale->notEmpty() ? $ccSale[Sale::DELIVERED] : new \Collection()));
			$data->push('hours', array_values(MarketLib::getByHour($data->e)));
			$data->push('methods', $cPayment->makeArray(fn(\payment\Payment $ePayment) => [
				'method' => $ePayment['method']['id'],
				'methodName' => $ePayment['method']['name'],
				'sales' => $ePayment['sales'],
				'amountIncludingVat' => $ePayment['amountIncludingVat'],
			]));

		});

		/**
		 * Le cycle d'un marché, en trois gestes : on le confirme quand il est prêt, on ouvre la caisse
		 * le jour venu, on clôture le soir. Chacun est une action et non l'écriture d'un champ — la
		 * clôture annule les paniers restés en cours et fige le marché.
		 *
		 * Les gardes sont celles du web (Sale::acceptStatus*()), et le refus est explicite : MarketLib::close()
		 * se contente d'un return quand le marché n'est pas ouvert, ce qui donnerait un succès sans effet.
		 */
		$this->requestPatch('market/{id}/confirm', [], function(\ApiData $data) {

			if($data->e->acceptStatusConfirmed() === FALSE) {
				throw new \ApiException('Can not confirm this market', 'accept_status_confirmed', 412);
			}

			SaleLib::updatePreparationStatus($data->e, Sale::CONFIRMED);

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Remettre en brouillon un marché confirmé par erreur, pour le reprendre avant de l'ouvrir — le
		 * pendant de doUpdateDraftCollection côté web. C'est le seul retour en arrière possible :
		 * Sale::acceptStatusDraft() exige closed === FALSE, qu'une clôture referme définitivement.
		 */
		$this->requestPatch('market/{id}/draft', [], function(\ApiData $data) {

			if($data->e->acceptStatusDraft() === FALSE) {
				throw new \ApiException('Can not move this market back to draft', 'accept_status_draft', 412);
			}

			SaleLib::updatePreparationStatus($data->e, Sale::DRAFT);

			$data->pushObject(NULL, $this->getById($data));

		});

		$this->requestPatch('market/{id}/open', [], function(\ApiData $data) {

			// Ce que l'écran demande déjà par `acceptWrite` : une école ne tient pas de caisse
			if($data->e->acceptWrite() === FALSE) {
				throw new \ApiException('A school can not sell', 'market_school', 412);
			}

			if($data->e->acceptStatusSelling() === FALSE) {
				throw new \ApiException('Can not open this market', 'accept_status_selling', 412);
			}

			// Comme le web : l'ouverture d'un marché annulé puis reconfirmé y rétablit les ventes mises de côté que
			// l'annulation avait laissées hors du marché (MarketDeviceSetAsideLib::restoreCanceled())
			SaleLib::updatePreparationStatusCollection(new \Collection([$data->e]), Sale::SELLING);

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Clôturer un marché. Les refus sont ceux de l'écran (MarketLib::close()) : un montant parti au TPE, un
		 * règlement déjà encaissé sur une vente en cours, une vente en cours dont le montant diffère de zéro, une vente
		 * livrée qui se remet en cours et dont le règlement diffère du total, une vente en cours qu'un poste de caisse
		 * retient (`Market::draftsHeld`), ou un service d'appareil ouvert absent de `marketDevices`, la liste des ids des services ouverts que l'appelant
		 * clôture en connaissance de cause. Une vente en cours sans montant est annulée par la clôture.
		 */
		$this->requestPatch('market/{id}/close', [], function(\ApiData $data) {

			if($data->e->acceptWrite() === FALSE) {
				throw new \ApiException('A school can not sell', 'market_school', 412);
			}

			if($data->e->isMarketSelling() === FALSE) {
				throw new \ApiException('Market is not selling', 'market_not_selling', 412);
			}

			$marketDevices = $data->body['marketDevices'] ?? [];

			if(
				is_array($marketDevices) === FALSE or
				array_is_list($marketDevices) === FALSE or
				array_filter($marketDevices, fn(mixed $id) => is_int($id) === FALSE) !== []
			) {
				throw new \ApiException('marketDevices must be a list of integers', 'invalid_market_devices', 400);
			}

			$fw = new \FailWatch();

			MarketLib::close($data->e, $marketDevices);

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Ajuster les prix affichés à l'étal, marché ouvert. Une route à part est nécessaire : les
		 * articles d'un marché en cours de vente refusent l'écriture ordinaire (Item::acceptWrite()
		 * n'accepte que draft, confirmed et prepared), et ItemLib::update() passerait par
		 * preparePricing(), qui remet à zéro le prix et la quantité d'un article de marché en cours —
		 * c'est-à-dire les cumuls vendus. Avant l'ouverture, saleItem suffit.
		 *
		 * Le prix est donc construit par Item::build(), comme partout, mais écrit par MarketLib, seul à
		 * savoir qu'ici seul le prix unitaire bouge.
		 */
		$this->requestPatch('market/{id}/prices', [], function(\ApiData $data) {

			if($data->e->isMarketSelling() === FALSE) {
				throw new \ApiException('Market is not selling', 'market_not_selling', 412);
			}

			$prices = $data->body['prices'] ?? throw new \ApiException('Missing prices', 'missing_prices', 400);

			$cItem = ItemLib::getBySale($data->e, index: 'id');
			$cItemUpdate = new \Collection();

			$fw = new \FailWatch();

			foreach($prices as $position => $price) {

				$price = (array)$price;

				$id = $price['item'] ?? NULL;

				if($id === NULL or $cItem->offsetExists($id) === FALSE) {
					throw new \ApiException('Unknown item '.var_export($id, TRUE), 'unknown_item', 404);
				}

				// Un prix absent laisse l'article tel quel, comme le champ vide du formulaire web
				// (MarketLib::checkNewPrices()) : la liste peut porter tous les articles du marché.
				if(($price['unitPrice'] ?? NULL) === NULL) {
					continue;
				}

				$eItem = $cItem[$id];

				// locked est construit avec sa valeur actuelle, jamais avec celle du corps : sans lui,
				// 'unitPrice.division' refuserait le prix de zéro que le web accepte, faute de savoir
				// qu'aucune division ne suivra.
				$eItem->buildIndex(
					['locked', 'unitPrice'],
					[
						'locked' => [$position => $eItem['locked']],
						'unitPrice' => [$position => $price['unitPrice']]
					],
					$position,
					new \PropertyList('update', 'api')
				);

				$cItemUpdate[] = $eItem;

			}

			if($fw->ko()) {
				throw new \ResourceApiException($fw);
			}

			MarketLib::updateMarketPrices($data->e, $cItemUpdate);

			$data->pushObject(NULL, $this->getById($data));

		});

		/**
		 * Un marché ne se facture ni ne se livre, et ne porte pas de remise : ses totaux sont ceux des
		 * ventes encaissées. Les articles proposés n'accompagnent que le marché désigné.
		 */
		$this->element(
			'selling\Sale',
			fn(\ApiData $data) => [
				'id', 'customer', 'customerName', 'deliveredAt',
				'type', 'taxes', 'hasVat', 'vatApplication',
				'priceExcludingVat', 'priceIncludingVat', 'vat',
				'itemsCount', 'marketSales', 'organic', 'conversion', 'nature',
				'preparationStatus', 'paymentStatus', 'closed', 'secured',
				...($this->isDesignated($data) ? ['items', 'readerCheckoutSent'] : [])
			],
			[
				'itemsCount' => fn(\ApiData $data, Sale $e) => $e['items'],
				'items' => fn(\ApiData $data, Sale $e) => $data->exportCollection($e['cItem']),
				// Le client d'un marché est son point de vente : deux marchés du même jour ne se distinguent que par lui.
				// Le schéma admet une vente sans client, que build() refuse pour un marché
				'customerName' => fn(\ApiData $data, Sale $e) => $e['customer']->empty() ? NULL : $e['customer']['name'],
				'readerCheckoutSent' => fn(\ApiData $data, Sale $e) => $e['readerCheckoutSent'],
			],
			fn(Sale $e) => $e['profile'] === Sale::MARKET
		);

	}

	/**
	 * Les articles et l'envoi au TPE n'accompagnent qu'un marché désigné : ni une liste, ni l'ouverture de la caisse
	 * mobile (`marketConfiguration`), qui porte ses marchés sans leur sous-sélection.
	 *
	 * Le test est ici et non dans la closure de element() : ApiDocLib::getObjectFields() lit le source
	 * de celle-ci et prend toute chaîne entre apostrophes pour un nom de champ, si bien que 'List' et
	 * 'requestRoute' finissaient publiés comme propriétés du schéma.
	 */
	private function isDesignated(\ApiData $data): bool {

		$route = $data->routeInfo['requestRoute'];

		return (
			str_ends_with($route, 'List') === FALSE and
			$route !== 'marketConfiguration'
		);

	}

	/**
	 * Les articles proposés n'accompagnent que le marché désigné : la liste en porterait autant que de
	 * marchés, pour un écran qui n'en affiche jamais qu'un. L'envoi au TPE est celui que la clôture refuse
	 * (`MarketLib::checkForClosing()`), d'une vente du marché ou d'un service, et se lit par le même appel qu'elle,
	 * pour que la lecture et le refus ne divergent pas.
	 */
	public function getSelection(\ModuleModel $m): array {

		return parent::getSelection($m) + [
			'cItem' => ItemLib::delegateBySale(),
			'readerCheckoutSent' => fn(Sale $e) => \payment\TerminalLib::isSentByMarket($e)
		];

	}

	public function getList(\ApiData $data): SaleModel {

		return $this->getNewModel($data)
			->whereCustomer(fn() => $data->get('customer'), if: $data->exists('customer'))
			->wherePreparationStatus(fn() => $data->get('preparationStatus'), if: $data->exists('preparationStatus'))
			->whereDeliveredAt('>=', fn() => $data->get('deliveredAtFrom'), if: $data->exists('deliveredAtFrom'))
			->whereDeliveredAt('<=', fn() => $data->get('deliveredAtTo'), if: $data->exists('deliveredAtTo'));

	}

	public function getNewModel(\ApiData $data): SaleModel {

		return new SaleModel()
			->whereStructure($data->eStructure)
			->whereProfile(Sale::MARKET);

	}

	public function getNewElement(\ApiData $data): Sale {

		return new Sale([
			'structure' => $data->eStructure,
			'profile' => Sale::MARKET,
			'source' => 'sale-direct',
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date()
		]);

	}

}
?>
