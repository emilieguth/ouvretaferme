<?php
namespace selling;

/**
 * Le parcours des routes d'écriture qui touchaient une vente, une facture ou une fiche sans le refus que l'écran pose
 * (glaçon G1 de l'API, lot 1), une méthode par typologie, chacune sur toutes les routes qui la portent :
 *
 * - une vente facturée garde le contenu de ses paniers quand leur composition change (POST et PUT compositionItem,
 *   PATCH composition/{id}/addProducts, POST composition) ;
 * - les règlements remplacés en bloc refusent un corps sans `payments` et un statut inconnu, et gardent le montant
 *   d'un règlement en échec (PATCH sale/{id}/payments et invoice/{id}/payments) ; deux remplacements simultanés ne
 *   s'écrasent pas ;
 * - une fiche client ne perd pas ses groupes sur un groupe refusé, ni son nom sur un changement de catégorie
 *   (PUT customer/{id}) ;
 * - une offre a un catalogue et un produit (POST catalogOffer) ;
 * - un article de caisse sans prix prend celui de l'étal (POST marketSaleItem) ;
 * - une vente déclarée ne cite que des articles du marché, des moyens et un client de la structure, sur un marché
 *   ouvert (POST marketSaleUnsealed) ;
 * - un taux de TVA est un taux du pays de la structure (POST et PUT saleItem, POST et PUT compositionItem, POST sale,
 *   POST composition, PATCH sale/{id}/addProducts, PATCH composition/{id}/addProducts).
 *
 * Lancement : dev/test package=selling file=ApiFrozenSaleTour
 */
class ApiFrozenSaleTourTest extends MarketDeviceFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	private function getCodes(array $response): array {
		return array_column($response['body'], 'code');
	}

	private function assertRefusedBy(string $code, array $response, string $message): void {
		$this->assertEquals([400, [$code]], [$response['status'], $this->getCodes($response)], $message);
	}

	/** Une vente directe en brouillon, sans remise, à laquelle les règlements et les lignes s'écrivent. */
	private function createSaleDraft(): Sale {

		return $this->createSale($this->getCustomerOther(), ['preparationStatus' => Sale::DRAFT]);

	}

	/**
	 * Pose sur des ventes la facture qui les fige, sans passer par sa génération, dont le PDF et la numérotation n'ont
	 * rien à voir ici : `build()` aurait vérifié les mentions légales de la structure et les dates, que le cas ne lit pas.
	 */
	private function invoice(\Collection $cSale, Customer $eCustomer): Invoice {

		$price = $cSale->sum('priceIncludingVat');

		$eInvoice = new Invoice([
			'structure' => $this->eStructure,
			'customer' => $eCustomer,
			'number' => 'AI-'.uniqid(),
			'profile' => Invoice::FINAL,
			'sales' => $cSale->getIds(),
			'taxes' => Invoice::INCLUDING,
			'hasVat' => FALSE,
			'vatByRate' => [],
			'vat' => 0.0,
			'priceExcludingVat' => $price,
			'priceIncludingVat' => $price,
			'netPriceIncludingVat' => $price,
			'paymentCondition' => 'Ai conditions de paiement',
			'header' => 'Ai en-tête',
			'footer' => 'Ai pied de page',
			'status' => Invoice::GENERATED,
			'date' => \Clock::date(),
		]);

		Invoice::model()->insert($eInvoice);

		Sale::model()
			->whereId('IN', $cSale->getIds())
			->update(['invoice' => $eInvoice]);

		return InvoiceLib::getById($eInvoice['id']);

	}

	private function getItem(array $override = []): array {

		return $override + [
			'product' => $this->getProduct()['id'],
			'nature' => Item::GOOD,
			'organic' => Item::NO,
			'qualities' => [],
			'name' => NULL,
			'packaging' => NULL,
			'locked' => Item::PRICE,
			'unit' => NULL,
			'unitPrice' => 2.0,
			'unitPriceInitial' => NULL,
			'number' => 3,
			'price' => NULL,
			'vatRate' => 5.5
		];

	}

	private function getProductComposition(): \product\Product {

		return $this->once('productComposition', fn() => $this->createProduct('Panier du parcours', [
			'profile' => \product\Product::COMPOSITION,
			'plant' => NULL,
			'unit' => NULL,
			'private' => TRUE,
			'privatePrice' => 12.0,
			'pro' => FALSE,
			'proPrice' => NULL,
		]));

	}

	/** Le contenu d'un panier vendu, tel que la vente le rend : produit et quantité de chaque ingrédient. */
	private function getIngredients(int $sale): array {

		$read = $this->callApi('GET', 'sale/{id}', get: ['id' => $sale]);

		return array_map(fn(array $ingredient) => [$ingredient['product'], $ingredient['number']], $read['body']['items'][0]['ingredients'] ?? []);

	}

	/**
	 * Chaque route qui réécrit une composition laisse le panier de la vente facturée tel que sa facture le porte, et
	 * réécrit celui de la vente qui ne l'est pas, témoin que la route a bien recalculé.
	 */
	public function testCompositionKeepsInvoicedSale(): void {

		$eProduct = $this->getProductComposition();
		$eCustomer = $this->getCustomerOther();

		$date = date('Y-m-d', \Clock::shift('+ 10 days'));

		$composition = $this->callApi('POST', 'composition', body: [
			'product' => $eProduct['id'],
			'deliveredAt' => $date,
			'productsList' => [$this->getItem()]
		]);

		$this->assertEquals(201, $composition['status']);

		$sales = [];

		foreach(['invoiced', 'open'] as $name) {

			$sale = $this->callApi('POST', 'sale', body: [
				'customer' => $eCustomer['id'],
				'deliveredAt' => date('Y-m-d', \Clock::shift('+ 12 days')),
				'shipping' => NULL,
				'preparationStatus' => Sale::DRAFT,
				'productsList' => [$this->getItem(['product' => $eProduct['id'], 'unitPrice' => 12.0, 'number' => 1])]
			]);

			$this->assertEquals(201, $sale['status']);

			$sales[$name] = $sale['body']['id'];

		}

		$this->invoice(SaleLib::getByIds([$sales['invoiced']]), $eCustomer);

		$ingredientsInvoiced = $this->getIngredients($sales['invoiced']);

		$this->assertEquals(1, count($ingredientsInvoiced), 'témoin : le panier de la vente facturée a son ingrédient');

		$routes = [
			'POST compositionItem' => fn() => $this->callApi('POST', 'compositionItem', body: $this->getItem(['composition' => $composition['body']['id'], 'product' => $this->getProductOther()['id'], 'number' => 1])),
			'PUT compositionItem/{id}' => function() use($composition) {

				$item = Item::model()
					->whereSale($composition['body']['id'])
					->sort(['id' => SORT_ASC])
					->getColumn('id');

				return $this->callApi('PUT', 'compositionItem/{id}', body: ['properties' => ['number'], 'number' => 7], get: ['id' => $item[0]]);

			},
			'PATCH composition/{id}/addProducts' => fn() => $this->callApi('PATCH', 'composition/{id}/addProducts', body: [
				'productsList' => [$this->getItem(['product' => $this->getProductThird()['id'], 'number' => 2])]
			], get: ['id' => $composition['body']['id']]),
			'POST composition' => fn() => $this->callApi('POST', 'composition', body: [
				'product' => $eProduct['id'],
				'deliveredAt' => date('Y-m-d', \Clock::shift('+ 11 days')),
				'productsList' => [$this->getItem(['number' => 9])]
			]),
		];

		foreach($routes as $route => $call) {

			$ingredientsOpen = $this->getIngredients($sales['open']);

			$response = $call();

			$this->assertTrue(in_array($response['status'], [200, 201], TRUE), $route.' : la composition est écrite ('.json_encode($response['body']).')');
			$this->assertTrue($ingredientsOpen !== $this->getIngredients($sales['open']), $route.' : témoin, le panier de la vente non facturée est réécrit');
			$this->assertEquals($ingredientsInvoiced, $this->getIngredients($sales['invoiced']), $route.' : le panier de la vente facturée garde le contenu de sa facture');

		}

	}

	/** Les deux routes des règlements, chacune sur un document qui en accepte. */
	private function getPaymentRoutes(): array {

		$eSaleForInvoice = $this->createSale($this->getCustomerOther());

		return [
			'sale/{id}/payments' => $this->createSaleDraft()['id'],
			'invoice/{id}/payments' => $this->invoice(SaleLib::getByIds([$eSaleForInvoice['id']]), $this->getCustomerOther())['id'],
		];

	}

	private function getPaymentsOf(string $route, int $id): \Collection {

		return \payment\Payment::model()
			->select(['id', 'status', 'amountIncludingVat', 'paidAt'])
			->whereSale($id, if: $route === 'sale/{id}/payments')
			->whereInvoice($id, if: $route === 'invoice/{id}/payments')
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	private function payPaid(string $route, int $id, float $amount): array {

		return $this->callApi('PATCH', $route, body: ['payments' => [[
			'method' => $this->getMethod()['id'],
			'status' => \payment\Payment::PAID,
			'amountIncludingVat' => $amount,
			'paidAt' => \Clock::date(),
		]]], get: ['id' => $id]);

	}

	/**
	 * Un corps sans `payments` ou avec `payments` nul ne vaut pas une liste vide : il se refuse, et le règlement
	 * enregistré reste. Un statut inconnu se refuse au lieu de ranger le règlement non payé sans son montant.
	 */
	public function testPaymentsRefuseIncompleteBody(): void {

		foreach($this->getPaymentRoutes() as $route => $id) {

			$this->assertEquals(200, $this->payPaid($route, $id, 5.0)['status'], $route.' : témoin, le règlement payé est écrit');

			$this->assertRefusedBy('Payment::payments.missing', $this->callApi('PATCH', $route, body: [], get: ['id' => $id]), $route.' : un corps sans payments est refusé');
			$this->assertRefusedBy('Payment::payments.missing', $this->callApi('PATCH', $route, body: ['payments' => NULL], get: ['id' => $id]), $route.' : payments nul est refusé');

			$ePayment = $this->getPaymentsOf($route, $id)->first();

			$response = $this->callApi('PATCH', $route, body: ['payments' => [[
				'id' => $ePayment['id'],
				'method' => $this->getMethod()['id'],
				'status' => 'refunded',
				'amountIncludingVat' => 5.0,
				'paidAt' => \Clock::date(),
			]]], get: ['id' => $id]);

			$this->assertRefusedBy('Payment::status.check', $response, $route.' : un statut inconnu est refusé');

			$this->assertEquals([[\payment\Payment::PAID, 5.0]], $this->getPaymentsOf($route, $id)->makeArray(fn(\payment\Payment $ePayment) => [$ePayment['status'], $ePayment['amountIncludingVat']]), $route.' : le règlement payé reste tel quel après les refus');

			$this->assertEquals(200, $this->callApi('PATCH', $route, body: ['payments' => []], get: ['id' => $id])['status'], $route.' : une liste vide supprime les règlements');
			$this->assertEquals(0, $this->getPaymentsOf($route, $id)->count(), $route.' : plus aucun règlement après la liste vide');

		}

	}

	/**
	 * Un règlement en échec renvoyé tel que la lecture le rend garde son statut et son montant, comme le formulaire qui
	 * repostait son statut. Seul un règlement déjà en échec peut l'être : une ligne neuve ou payée ne le devient pas.
	 */
	public function testPaymentsKeepFailedAmount(): void {

		foreach($this->getPaymentRoutes() as $route => $id) {

			$this->assertEquals(200, $this->payPaid($route, $id, 8.0)['status'], $route.' : témoin, le règlement payé est écrit');

			$ePayment = $this->getPaymentsOf($route, $id)->first();

			$failed = [
				'id' => $ePayment['id'],
				'method' => $this->getMethod()['id'],
				'status' => \payment\Payment::FAILED,
				'amountIncludingVat' => 8.0,
				'paidAt' => NULL,
			];

			$this->assertRefusedBy('Payment::status.check', $this->callApi('PATCH', $route, body: ['payments' => [$failed]], get: ['id' => $id]), $route.' : un règlement payé ne passe pas en échec par l\'API');

			$ePaymentPaid = \payment\PaymentLib::getById($ePayment['id']);

			// unpay() écrit par `whereStatus()` et l'id de l'élément : vide, il passerait en échec chaque règlement payé
			if($this->assertDecorPresent($ePaymentPaid->notEmpty(), $route.' : le règlement payé par le témoin') === FALSE) {
				return;
			}

			\payment\PaymentLib::unpay($ePaymentPaid);

			$this->assertEquals(200, $this->callApi('PATCH', $route, body: ['payments' => [$failed]], get: ['id' => $id])['status'], $route.' : le règlement en échec renvoyé tel quel est accepté');

			$this->assertEquals([[\payment\Payment::FAILED, 8.0, NULL]], $this->getPaymentsOf($route, $id)->makeArray(fn(\payment\Payment $ePayment) => [$ePayment['status'], $ePayment['amountIncludingVat'], $ePayment['paidAt']]), $route.' : le règlement en échec garde son montant, sans date');

			foreach(['à 99' => 99.0, 'sans montant' => NULL] as $label => $amount) {

				$this->assertEquals(200, $this->callApi('PATCH', $route, body: ['payments' => [['amountIncludingVat' => $amount] + $failed]], get: ['id' => $id])['status'], $route.' : le règlement en échec renvoyé '.$label);

				$this->assertEquals([[\payment\Payment::FAILED, 8.0]], $this->getPaymentsOf($route, $id)->makeArray(fn(\payment\Payment $ePayment) => [$ePayment['status'], $ePayment['amountIncludingVat']]), $route.' : le montant posté ('.$label.') ne remplace pas celui du règlement en échec');

			}

			// Deux règlements en échec renvoyés ensemble le restent : plusieurs règlements sont rangés payés, sauf celui qui
			// est déjà en échec
			$paid = [
				'id' => NULL,
				'method' => $this->getMethod()['id'],
				'status' => \payment\Payment::PAID,
				'paidAt' => \Clock::date(),
			];

			$this->assertEquals(200, $this->callApi('PATCH', $route, body: ['payments' => [['amountIncludingVat' => 8.0] + $paid, ['amountIncludingVat' => 2.0] + $paid]], get: ['id' => $id])['status'], $route.' : témoin, deux règlements payés sont écrits');

			foreach($this->getPaymentsOf($route, $id) as $ePaymentEach) {

				$ePaymentPaid = \payment\PaymentLib::getById($ePaymentEach['id']);

				if($this->assertDecorPresent($ePaymentPaid->notEmpty(), $route.' : le règlement payé par le témoin') === FALSE) {
					return;
				}

				\payment\PaymentLib::unpay($ePaymentPaid);

			}

			$cPaymentFailed = $this->getPaymentsOf($route, $id);

			$this->assertEquals(200, $this->callApi('PATCH', $route, body: ['payments' => $cPaymentFailed->makeArray(fn(\payment\Payment $ePayment) => [
				'id' => $ePayment['id'],
				'method' => $this->getMethod()['id'],
				'status' => \payment\Payment::FAILED,
				'amountIncludingVat' => $ePayment['amountIncludingVat'],
				'paidAt' => NULL,
			])], get: ['id' => $id])['status'], $route.' : deux règlements en échec renvoyés tels quels sont acceptés');

			$this->assertEquals([[\payment\Payment::FAILED, 8.0], [\payment\Payment::FAILED, 2.0]], $this->getPaymentsOf($route, $id)->makeArray(fn(\payment\Payment $ePayment) => [$ePayment['status'], $ePayment['amountIncludingVat']]), $route.' : chacun garde son statut et son montant');

			$new = ['id' => NULL] + $failed;

			$this->assertRefusedBy('Payment::status.check', $this->callApi('PATCH', $route, body: ['payments' => [$new]], get: ['id' => $id]), $route.' : une ligne neuve ne naît pas en échec');

		}

	}

	/**
	 * Deux remplacements simultanés lisent le même état avant d'écrire. Le second, préparé sur l'état d'avant le premier,
	 * se refuse au lieu d'effacer ce que le premier a écrit. Les deux routes lisent l'empreinte avant `prepare()` et la
	 * passent à `replaceCollection()`, ce qu'un seul processus ne peut pas entrelacer : le cas joue le Lib entre les deux.
	 */
	public function testPaymentsRefuseConcurrentReplace(): void {

		foreach($this->getPaymentRoutes() as $route => $id) {

			$e = ($route === 'sale/{id}/payments') ? SaleLib::getById($id) : InvoiceLib::getById($id);

			$state = \payment\PaymentTransactionLib::getState($e);

			$this->assertEquals(200, $this->payPaid($route, $id, 7.0)['status'], $route.' : le premier remplacement est écrit');

			$fw = new \FailWatch();

			$cPayment = \payment\PaymentTransactionLib::prepare($e, ['payments' => [[
				'method' => $this->getMethod()['id'],
				'status' => \payment\Payment::PAID,
				'amountIncludingVat' => 3.0,
				'paidAt' => \Clock::date(),
			]]], 'api');

			$this->assertTrue($fw->ok(), $route.' : le second remplacement se prépare');

			\payment\PaymentTransactionLib::replaceCollection($e, $cPayment, ['externalId'], $state);

			$this->assertTrue($fw->has('Payment::concurrent'), $route.' : le second remplacement, préparé sur l\'état d\'avant, est refusé');
			$this->assertEquals([7.0], $this->getPaymentsOf($route, $id)->getColumn('amountIncludingVat'), $route.' : le règlement du premier remplacement reste seul');

			// Le refus attendu ne doit pas remonter au tour suivant, qui ouvre son propre guet
			unset($fw);

		}

	}

	private function putCustomer(Customer $eCustomer, array $body): array {
		return $this->callApi('PUT', 'customer/{id}', body: $body, get: ['id' => $eCustomer['id']]);
	}

	private function getGroups(Customer $eCustomer): array {
		return CustomerLib::getById($eCustomer['id'])['groups'];
	}

	/** Un groupe refusé se refuse, et le client garde ses groupes ; un groupe de la structure et du bon type passe. */
	public function testCustomerGroupsRefused(): void {

		$eCustomer = $this->createCustomerIndividual(['groups' => [$this->getCustomerGroup()['id']]]);
		$groupsBefore = $this->getGroups($eCustomer);

		$this->assertEquals(1, count($groupsBefore), 'témoin : le client du décor est dans un groupe');

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		$this->assertDecorPresent($eStructureForeign->notEmpty(), 'la structure F2 du décor');

		$eCustomerGroupForeign = new CustomerGroup([
			'structure' => $eStructureForeign,
			'name' => 'Groupe étranger du parcours '.uniqid(),
			'type' => CustomerGroup::PRIVATE,
		]);

		// Sans build() : un groupe d'une autre structure, que le formulaire de la structure du test ne peut pas créer
		$this->inStructure($eStructureForeign, fn() => CustomerGroupLib::create($eCustomerGroupForeign));

		$eCustomerGroupPro = new CustomerGroup([
			'structure' => $this->eStructure,
			'name' => 'Groupe pro du parcours '.uniqid(),
			'type' => CustomerGroup::PRO,
		]);

		// Sans build() : il vérifierait le nom saisi, et le décor pose un groupe professionnel complet
		CustomerGroupLib::create($eCustomerGroupPro);

		$refused = [
			'un groupe d\'une autre structure' => [$eCustomerGroupForeign['id']],
			'un groupe professionnel sur un particulier' => [$eCustomerGroupPro['id']],
			'une chaîne' => ['abc'],
			'un groupe inconnu' => [999999999],
		];

		foreach($refused as $case => $groups) {

			$this->assertRefusedBy('Customer::groups.owned', $this->putCustomer($eCustomer, ['properties' => ['groups'], 'groups' => $groups]), $case.' est refusé');
			$this->assertEquals($groupsBefore, $this->getGroups($eCustomer), $case.' : le client garde ses groupes');

		}

		$eCustomerGroupOther = new CustomerGroup([
			'structure' => $this->eStructure,
			'name' => 'Second groupe du parcours '.uniqid(),
			'type' => CustomerGroup::PRIVATE,
		]);

		// Sans build() : il vérifierait le nom saisi, et le décor pose un second groupe complet
		CustomerGroupLib::create($eCustomerGroupOther);

		$this->assertEquals(200, $this->putCustomer($eCustomer, ['properties' => ['groups'], 'groups' => [$eCustomerGroupOther['id']]])['status'], 'un groupe de la structure et du bon type passe');
		$this->assertEquals([$eCustomerGroupOther['id']], $this->getGroups($eCustomer), 'le client est dans le groupe écrit');

	}

	/**
	 * Un changement de catégorie qui n'écrit pas le nom qu'elle demande se refuse quand le client n'en a pas, et un
	 * particulier sans compte ne perd pas à la fois son prénom et son nom.
	 */
	public function testCustomerKeepsAName(): void {

		$eCustomer = $this->createCustomerIndividual(['firstName' => NULL]);

		$this->assertRefusedBy('Customer::category.name', $this->putCustomer($eCustomer, ['properties' => ['category'], 'category' => Customer::PRO]), 'un particulier qui passe pro sans nom commercial est refusé');
		$this->assertEquals(Customer::PRIVATE, CustomerLib::getById($eCustomer['id'])['type'], 'le client reste particulier');

		$this->assertRefusedBy('Customer::lastName.empty', $this->putCustomer($eCustomer, ['properties' => ['lastName'], 'lastName' => NULL]), 'un particulier sans prénom ne perd pas son nom');
		$this->assertEquals(200, $this->putCustomer($eCustomer, ['properties' => ['firstName'], 'firstName' => NULL])['status'], 'un prénom vide passe tant que le client garde son nom');
		$this->assertTrue(CustomerLib::getById($eCustomer['id'])['lastName'] !== NULL, 'le client garde son nom');

		$eCustomerNamed = $this->createCustomerIndividual(['lastName' => NULL]);

		$this->assertRefusedBy('Customer::firstName.empty', $this->putCustomer($eCustomerNamed, ['properties' => ['firstName'], 'firstName' => NULL]), 'un particulier sans nom ne perd pas son prénom');

		$update = $this->putCustomer($eCustomer, ['properties' => ['category', 'commercialName'], 'category' => Customer::PRO, 'commercialName' => 'Restaurant du parcours']);

		$this->assertEquals(200, $update['status'], 'le passage en pro avec son nom commercial passe ('.json_encode($update['body']).')');

	}

	/** Une offre sans produit ou sans catalogue se refuse, comme une offre du formulaire n'existe pas sans eux. */
	public function testOfferRequiresCatalogAndProduct(): void {

		$catalog = $this->callApi('POST', 'catalog', body: [
			'name' => 'Catalogue du parcours '.uniqid(),
			'type' => 'private',
			'availability' => 'custom'
		]);

		$this->assertEquals(201, $catalog['status'], 'témoin : le catalogue est créé');

		$body = [
			'catalog' => $catalog['body']['id'],
			'product' => $this->getProduct()['id'],
			'price' => 4.0,
			'priceInitial' => NULL,
			'packaging' => NULL,
			'promotion' => 'none',
			'promotionCustom' => NULL,
			'limitMin' => NULL,
			'limitMax' => NULL,
			'limitStartAt' => NULL,
			'limitEndAt' => NULL
		];

		$this->assertRefusedBy('Offer::product.empty', $this->callApi('POST', 'catalogOffer', body: ['product' => NULL] + $body), 'une offre sans produit est refusée');
		$this->assertRefusedBy('Offer::catalog.empty', $this->callApi('POST', 'catalogOffer', body: ['catalog' => NULL] + $body), 'une offre sans catalogue est refusée');

	}

	/** Un article de caisse dont le prix n'est pas envoyé prend celui de l'étal, comme la caisse le préremplit. */
	public function testMarketSaleItemTakesStallPrice(): void {

		$eSaleMarket = $this->createMarketOnline();

		$eSale = Sale::model()
			->select(['id'])
			->whereMarketParent($eSaleMarket)
			->get();

		$eItemParent = $this->getItemParent($eSaleMarket['id']);

		$response = $this->callApi('POST', 'marketSaleItem', body: [
			'sale' => $eSale['id'],
			'parent' => $eItemParent['id'],
			'packaging' => NULL,
			'number' => 2,
			'unitPrice' => NULL,
			'unitPriceInitial' => NULL,
			'price' => NULL,
			'locked' => Item::PRICE
		]);

		$this->assertEquals(201, $response['status'], 'la ligne de caisse est écrite ('.json_encode($response['body']).')');
		$this->assertEquals([3.0, 6.0], [$response['body']['unitPrice'] ?? NULL, $response['body']['price'] ?? NULL], 'la ligne prend le prix de l\'étal');

	}

	private function getDeclaration(Sale $eSaleMarket, array $more = []): array {

		return $more + [
			'market' => $eSaleMarket['id'],
			'key' => bin2hex(random_bytes(16)),
			'reason' => MarketDeviceSetAside::SERVICE_UNANSWERED,
			'soldAt' => \Clock::date().' 10:00:00',
			'discountPercent' => 0,
			'discountValue' => 0,
			'round' => FALSE,
			'items' => [[
				'parent' => $this->getItemParent($eSaleMarket['id'])['id'],
				'locked' => Item::PRICE,
				'number' => 10000,
				'unitPrice' => 30000,
				'unitPriceInitial' => NULL,
				'price' => 300,
				'packaging' => NULL,
			]],
			'payments' => [[
				'method' => $this->getMethod()['id'],
				'amount' => 300,
			]],
			'total' => 300,
		];

	}

	const KEY = '7c41e9a2-3b8d-4f60-9a1e-5d2c8b7f0e34';

	private function declare(array $body): array {
		return $this->callApi('POST', 'marketSaleUnsealed', body: $body);
	}

	private function getDeclared(array $body): MarketDeviceSetAside {

		return MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereKey($body['key'])
			->get();

	}

	/** La vente scellée de numéro `$sequence` sur le poste du décor, que l'appareil envoie par `POST marketSale`. */
	private function postSealed(Sale $eSaleMarket, int $sequence, array $more = []): array {

		return $this->callApi('POST', 'marketSale', body: ['market' => $eSaleMarket['id']] + $this->seal($eSaleMarket, $more + [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 10:05:00',
		]));

	}

	private function assertDeclaredWaiting(array $body, string $case): void {

		$response = $this->declare($body);

		$this->assertEquals(201, $response['status'], $case.' : la vente déclarée est reçue ('.json_encode($response['body']).')');
		$this->assertEquals(MarketDeviceSetAside::WAITING, $this->getDeclared($body)['status'] ?? NULL, $case.' : elle attend le gérant, hors des totaux');

	}

	/**
	 * Seul un article, un moyen ou un client d'une autre structure refuse la vente déclarée, et rien ne s'écrit. Le même
	 * article sur une vente scellée la met de côté : la vente déclarée n'a pas de poste, et rien ne la rattache à la
	 * structure qui la reçoit.
	 */
	public function testDeclaredSaleRefusesForeignReferences(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$eStructureForeign = \structure\StructureLib::getById(\structure\FixtureLib::F2);
		$cMethodForeign = \payment\MethodLib::getForMarketDevice($eStructureForeign);

		$itemForeign = Item::model()
			->whereStructure('!=', $this->eStructure)
			->whereProfile(Item::MARKET)
			->getValue('id');

		if($this->assertDecorPresent($cMethodForeign->notEmpty() and $itemForeign !== NULL, 'un moyen de caisse de F2 et un article de marché d\'une autre structure') === FALSE) {
			return;
		}

		$eCustomerForeign = new Customer([
			'structure' => $eStructureForeign,
			'type' => Customer::PRIVATE,
			'destination' => Customer::INDIVIDUAL,
			'user' => new \user\User(),
			'firstName' => 'Client',
			'lastName' => 'Étranger '.uniqid(),
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
		]);

		// Sans build(), comme createCustomerIndividual() : le cas ne veut que l'identité d'un client d'une autre structure
		$this->inStructure($eStructureForeign, fn() => CustomerLib::create($eCustomerForeign));

		$item = $this->getDeclaration($eSaleMarket)['items'][0];

		$refused = [
			'MarketDeviceSetAside::parent' => ['items' => [['parent' => $itemForeign] + $item]],
			'MarketDeviceSetAside::method' => ['payments' => [['method' => $cMethodForeign->first()['id'], 'amount' => 300]]],
			'MarketDeviceSetAside::customer' => ['customer' => $eCustomerForeign['id']],
		];

		foreach($refused as $code => $more) {

			$body = $this->getDeclaration($eSaleMarket, $more);

			$this->assertRefusedBy($code, $this->declare($body), $code.' : la vente déclarée est refusée');
			$this->assertTrue($this->getDeclared($body)->empty(), $code.' : rien n\'est mis de côté');

		}

	}

	/**
	 * Un marché qui n'a pas encore ouvert reçoit la vente déclarée comme un marché clôturé : un téléphone dont
	 * l'ouverture n'a jamais été reçue a pu vendre, et un refus lui laisserait la vente sans issue.
	 */
	public function testDeclaredSaleOnPreparingMarketIsKept(): void {

		foreach([Sale::DRAFT, Sale::CONFIRMED, Sale::DELIVERED] as $preparationStatus) {

			$eSaleMarket = $this->createMarket(['preparationStatus' => $preparationStatus]);

			$this->assertDeclaredWaiting($this->getDeclaration($eSaleMarket), 'marché '.$preparationStatus);
			$this->assertEquals(0, Sale::model()->whereMarketParent($eSaleMarket)->count(), 'marché '.$preparationStatus.' : aucune vente n\'entre au marché');

		}

	}

	/**
	 * Ce qu'une vente scellée met de côté sans la refuser, un article retiré du marché depuis la vente, l'article d'un
	 * autre marché, un moyen supprimé, la vente déclarée le garde aussi, en attente du gérant.
	 */
	public function testDeclaredSaleKeepsWhatSealedSaleSetsAside(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY);

		$eSaleMarketOther = $this->createMarket(['preparationStatus' => Sale::SELLING]);

		$eItemRemoved = $this->createItem($eSaleMarket, $this->getProductOther(), 1.0, 2.0)->first();
		$itemRemoved = $eItemRemoved['id'];

		ItemLib::delete(ItemLib::getById($itemRemoved));

		$this->assertTrue(Item::model()->whereId($itemRemoved)->exists() === FALSE, 'témoin : l\'article est retiré du marché');

		$eMethodDeleted = new \payment\Method(['structure' => $this->eStructure]);
		$eMethodDeleted->build(\payment\MethodLib::getPropertiesCreate(), ['name' => 'Moyen supprimé du parcours', 'customerType' => \payment\Method::ALL], new \PropertyList('create'));
		\payment\MethodLib::create($eMethodDeleted);

		$eMethodDeleted['status'] = \payment\Method::DELETED;
		\payment\MethodLib::update($eMethodDeleted, ['status']);

		$item = $this->getDeclaration($eSaleMarket)['items'][0];

		$cases = [
			'article retiré du marché' => [MarketDeviceSetAside::ITEM_UNKNOWN, ['items' => [['parent' => $itemRemoved] + $item]]],
			'article d\'un autre marché' => [MarketDeviceSetAside::ITEM_UNKNOWN, ['items' => [['parent' => $this->getItemParent($eSaleMarketOther['id'])['id']] + $item]]],
			'moyen supprimé' => [MarketDeviceSetAside::METHOD_DELETED, ['payments' => [['method' => $eMethodDeleted['id'], 'amount' => 300]]]],
		];

		$sequence = 0;

		foreach($cases as $case => [$reason, $more]) {

			$sealed = $this->postSealed($eSaleMarket, ++$sequence, $more);

			$this->assertEquals([202, $reason], [$sealed['status'], $sealed['body']['setAside']['reason'] ?? NULL], $case.' : la vente scellée est mise de côté ('.json_encode($sealed['body']).')');

			$this->assertDeclaredWaiting($this->getDeclaration($eSaleMarket, $more), $case);

		}

	}

	/**
	 * Un total qui ne rend pas les règlements, ou une ligne dont le prix ne suit pas sa quantité, mettent la vente
	 * scellée de côté. La vente déclarée se garde, et le gérant la voit sans pouvoir l'ajouter au marché.
	 */
	public function testDeclaredSaleKeepsWrongTotal(): void {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$this->takeService($eSaleMarket, self::KEY);

		$body = $this->getDeclaration($eSaleMarket, ['total' => 999]);

		$this->assertDeclaredWaiting($body, 'total faux');
		$this->assertTrue($this->getDeclared($body)->isDeclaredTotalMismatch(), 'total faux : le gérant ne peut pas l\'ajouter au marché');

		$item = ['price' => 999] + $this->getDeclaration($eSaleMarket)['items'][0];

		$sealed = $this->postSealed($eSaleMarket, 1, ['items' => [$item]]);

		$this->assertEquals([202, MarketDeviceSetAside::MISMATCH], [$sealed['status'], $sealed['body']['setAside']['reason'] ?? NULL], 'ligne au prix faux : la vente scellée est mise de côté ('.json_encode($sealed['body']).')');

		$this->assertDeclaredWaiting($this->getDeclaration($eSaleMarket, ['items' => [$item], 'payments' => [['method' => $this->getMethod()['id'], 'amount' => 999]], 'total' => 999]), 'ligne au prix faux');

	}

	/**
	 * Le contrôle du taux ne vaut que là où le texte a été lu (`ProductSetting::getVatRatesControlled()`), une
	 * structure par zone, posée en mémoire : l'étape `legal` relit la structure par sa clé, et seule la structure
	 * F1 du décor, en métropole, la joue de bout en bout (`testVatRateOutOfCountryRefused()`).
	 */
	public function testVatRateControlledByZone(): void {

		$france = [0.0, 2.1, 5.5, 10.0, 20.0];
		$dom = [0.0, 1.05, 1.75, 2.1, 8.5];

		$zones = [
			'la métropole' => ['FR', '75011', $france],
			'la Guadeloupe' => ['FR', '97100', $dom],
			'la Martinique' => ['FR', '97200', $dom],
			'La Réunion' => ['FR', '97400', $dom],
			'la Corse' => ['FR', '20000', NULL],
			'la Guyane' => ['FR', '97300', NULL],
			'Mayotte' => ['FR', '97600', NULL],
			'Saint-Pierre-et-Miquelon' => ['FR', '97500', NULL],
			'Saint-Barthélemy' => ['FR', '97133', NULL],
			'Saint-Martin' => ['FR', '97150', NULL],
			'la Belgique' => ['BE', '1000', NULL],
		];

		foreach($zones as $zone => [$country, $postcode, $expected]) {

			$eStructure = new \structure\Structure([
				'legalCountry' => \user\CountryLib::getByCode($country),
				'legalPostcode' => $postcode,
			]);

			$vatRates = \product\ProductSetting::getVatRatesControlled($eStructure);

			$this->assertEquals($expected, ($vatRates === NULL) ? NULL : array_map(floatval(...), $vatRates), $zone.' : les taux contrôlés');

		}

	}

	/**
	 * Un taux de TVA hors de la grille de la structure, en métropole, est refusé sur chaque route qui écrit une ligne.
	 * Une ligne déjà enregistrée à un tel taux le garde, et se modifie tant que son taux ne change pas.
	 */
	public function testVatRateOutOfCountryRefused(): void {

		$eSale = $this->createSaleDraft();

		$this->assertDecorPresent(
			$eSale['hasVat'] and \product\ProductSetting::getVatRates(\structure\StructureLib::getById($this->eStructure['id'], ['legalCountry', 'legalPostcode']))[2] === 5.5,
			'la structure F1 du décor est assujettie, en France métropolitaine'
		);

		$eProduct = $this->getProductComposition();

		$composition = $this->callApi('POST', 'composition', body: [
			'product' => $eProduct['id'],
			'deliveredAt' => date('Y-m-d', \Clock::shift('+ 10 days')),
			'productsList' => [$this->getItem()]
		]);

		$this->assertEquals(201, $composition['status'], 'témoin : la composition est créée');

		$item = $this->getItem(['vatRate' => 5.96]);

		$routes = [
			'POST saleItem' => fn() => $this->callApi('POST', 'saleItem', body: ['sale' => $eSale['id']] + $item),
			'POST compositionItem' => fn() => $this->callApi('POST', 'compositionItem', body: ['composition' => $composition['body']['id']] + $item),
			'POST sale' => fn() => $this->callApi('POST', 'sale', body: [
				'customer' => $this->getCustomerOther()['id'],
				'deliveredAt' => \Clock::date(),
				'shipping' => NULL,
				'preparationStatus' => Sale::DRAFT,
				'productsList' => [$item]
			]),
			'POST composition' => fn() => $this->callApi('POST', 'composition', body: [
				'product' => $eProduct['id'],
				'deliveredAt' => date('Y-m-d', \Clock::shift('+ 11 days')),
				'productsList' => [$item]
			]),
			'PATCH sale/{id}/addProducts' => fn() => $this->callApi('PATCH', 'sale/{id}/addProducts', body: ['productsList' => [$item]], get: ['id' => $eSale['id']]),
			'PATCH composition/{id}/addProducts' => fn() => $this->callApi('PATCH', 'composition/{id}/addProducts', body: ['productsList' => [$item]], get: ['id' => $composition['body']['id']]),
			'POST market' => fn() => $this->callApi('POST', 'market', body: [
				'customer' => $this->getCustomerOther()['id'],
				'deliveredAt' => \Clock::date(),
				'source' => 'sale-direct',
				'catalogs' => [],
				'productsList' => [$item],
				'preparationStatus' => Sale::DRAFT
			]),
		];

		foreach($routes as $route => $call) {

			$response = $call();

			$this->assertEquals(400, $response['status'], $route.' : un taux de 5,96 % est refusé');
			$this->assertTrue(in_array('Item::vatRate.legal', $this->getCodes($response), TRUE), $route.' : le refus nomme le taux ('.json_encode($this->getCodes($response)).')');

		}

		foreach(['saleItem/{id}' => $eSale['id'], 'compositionItem/{id}' => NULL] as $route => $sale) {

			$create = ($sale === NULL) ?
				$this->callApi('POST', 'compositionItem', body: ['composition' => $composition['body']['id']] + $this->getItem(['product' => $this->getProductOther()['id']])) :
				$this->callApi('POST', 'saleItem', body: ['sale' => $sale] + $this->getItem());

			$this->assertEquals(201, $create['status'], $route.' : témoin, une ligne à 5,5 % est écrite');

			// La ligne passe à un taux que le formulaire refuse désormais, celui que la production porte sur des lignes
			// anciennes : seule une écriture directe pose cet état
			Item::model()
				->whereId($create['body']['id'])
				->update(['vatRate' => 5.96]);

			$this->assertEquals(200, $this->callApi('PUT', $route, body: ['properties' => ['number'], 'number' => 2], get: ['id' => $create['body']['id']])['status'], $route.' : une ligne à 5,96 % se modifie sans toucher au taux');
			$this->assertEquals(200, $this->callApi('PUT', $route, body: ['properties' => ['vatRate'], 'vatRate' => 5.96], get: ['id' => $create['body']['id']])['status'], $route.' : une ligne à 5,96 % garde son taux renvoyé tel quel');

			$response = $this->callApi('PUT', $route, body: ['properties' => ['vatRate'], 'vatRate' => 5.97], get: ['id' => $create['body']['id']]);

			$this->assertTrue(in_array('Item::vatRate.legal', $this->getCodes($response), TRUE), $route.' : un autre taux hors grille est refusé');
			$this->assertEquals(5.96, Item::model()->select(['vatRate'])->whereId($create['body']['id'])->get()['vatRate'], $route.' : la ligne garde son taux');

		}

	}

}
?>
