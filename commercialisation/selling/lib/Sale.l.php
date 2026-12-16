<?php
namespace selling;

class SaleLib extends SaleCrud {

	use \Notifiable;

	// L'arrondi ne remise jamais plus d'un euro (`getRoundDiscountValue()`)
	const ROUND_CENTS = 100;

	/**
	 * La valeur de recherche des ventes qui attendent encore un règlement, sans état de règlement, non payées,
	 * payées en partie ou en échec. Elle n'est pas un état de la vente : l'adresse la porte à la place d'un
	 * `paymentStatus`.
	 */
	const SEARCH_TO_PAY = 'to-pay';

	/**
	 * Les valeurs de recherche des avoirs, miroir des ventes : remboursés, ou qui attendent encore leur remboursement,
	 * rendus en partie compris. Payé et À payer ne retiennent que des ventes.
	 */
	const SEARCH_REFUNDED = 'refunded';
	const SEARCH_TO_REFUND = 'to-refund';

	/**
	 * La valeur de recherche des factures d'avoirs d'abonnement déduits de ce que doit la souscription
	 * (`\pass\PaymentLib::getCreditNotesDeducted()`, `InvoiceLib::getByStructure()`) : ni remboursés, ni à rembourser.
	 * La liste des ventes ne la propose pas, et retient encore ces avoirs sous Remboursé.
	 */
	const SEARCH_DEDUCTED = 'deducted';

	/**
	 * La valeur de recherche des factures finales d'abonnement que leurs avoirs soldent
	 * (`\pass\PaymentLib::applyFinalsSettled()`, `InvoiceLib::getByStructure()`), que Non payé et Payé partiellement ne
	 * retiennent plus. La liste des ventes la propose à une structure qui tient des abonnements, et retient la
	 * souscription dont la finale est soldée (`\pass\PaymentLib::applySubscriptionsSettled()`).
	 */
	const SEARCH_SETTLED = 'settled';

	public static function getPropertiesCreate(?string $origin = NULL): \Closure {

		return function(Sale $e) use($origin) {

			// Une vente envoyée par un appareil de caisse, la même liste pour le web et pour l'API
			if($origin === 'market') {
				return ['marketSequence', 'marketChainHash', 'marketSeal', 'marketSoldAt', 'soldAt', 'createdAt'];
			}

			if($e->isComposition()) {

				// Côté API, 'source' est posé dès la construction (cf Composition_0_1betaApi) comme pour
				// une vente ordinaire : une composition ne se remplit jamais depuis un catalogue. Sur le web,
				// elle garde celui d'où elle part, qui lui donne ses prix (`CompositionLib::applyCatalog()`).
				return ($origin === 'api') ?
					['customer', 'deliveredAt', 'productsList'] :
					['customer', 'deliveredAt', 'source', 'catalogs', 'productsList'];

			}

			if($origin === 'api') {

				// Un marché se remplit depuis des catalogues, et 'source' commande cette lecture :
				// 'source.check' le refuse vide dès que acceptCatalog(), qui vaut isMarket(). La
				// livraison, elle, n'a pas de sens sur un marché.
				if($e->isMarket()) {
					return ['customer', 'deliveredAt', 'source', 'catalogs', 'productsList', 'preparationStatus'];
				}

				return ['customer', 'deliveredAt', 'productsList', 'shipping', 'preparationStatus'];

			}

			return ['customer', 'shopDate', 'deliveredAt', 'source', 'catalogs', 'productsList', 'shipping', 'preparationStatus', 'comment'];

		};

	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {

		return function(Sale $e) use($origin) {

			$e->expects(['preparationStatus']);

			$properties = [
				'comment'
			];

			if($e->isLocked() === FALSE) {

				// La date d'une vente d'abonnement suit sa livraison (`Sale::acceptUpdateDeliveredAt()`)
				if($e->isPass() === FALSE) {
					$properties[] = 'deliveredAt';
				}

				// Le contenu d'une composition se modifie sur le web avec sa date ; l'API garde
				// composition/{id}/addProducts, et son PATCH n'a pas à exiger la liste
				if(
					$e->isComposition() and
					$origin !== 'api'
				) {
					$properties[] = 'source';
					$properties[] = 'productsList';
				}

				if(
					$e->acceptDiscount() and
					$e->isOverpaidAllocationFrozen() === FALSE
				) {
					$properties[] = 'discountPercent';
					$properties[] = 'discountValue';
				}

			}

			// Le prix ne bouge plus sous un trop-perçu dont le choix est en comptabilité
			if(
				$e->acceptUpdateDelivery() and
				$e->isOverpaidAllocationFrozen() === FALSE
			) {

				$properties[] = 'shipping';

				if($e['hasVat']) {
					$properties[] = 'shippingVatRate';
				}

			}

			if($e->acceptUpdateShopPoint()) {
				$properties[] = 'shopPointPermissive';
			}

			if($e->acceptUpdateDeliveryAddress()) {
				$properties = array_merge($properties, ['deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry']);
			}

			return $properties;

		};

	}

	public static function getExample(\structure\Structure $eStructure, string $type, \shop\Shop $eShop = new \shop\Shop()): Sale {

		$id = match($type) {
			Customer::PRO => SellingSetting::EXAMPLE_SALE_PRO,
			Customer::PRIVATE => SellingSetting::EXAMPLE_SALE_PRIVATE,
		};

		$eMethod = \payment\MethodLib::getByFqn($eStructure, get('paymentMethod', 'string', \payment\MethodLib::CARD));
		if($eMethod->empty()) {
			$cPayment = new \Collection();
		} else {
			$cPayment = new \Collection([
				new \payment\Payment([
					'method' => $eMethod,
					'status' => \payment\Payment::PAID,
				])
			]);
		}
		$eSale = \selling\SaleLib::getById($id);

		if(OTF_DEMO) {

			$eSale['customer'] = new Customer([
				'siret' => '00000000000000',
				'vatNumber' => 'FR0000000000',
				'invoiceStreet1' => '3 rue des pissenlits',
				'invoiceStreet2' => '',
				'invoiceCity' => 'Fleurville',
				'invoiceCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
			]);

		}

		$eSale['document'] = '123';
		$eSale['structure'] = $eStructure;
		$eSale['hasVat'] = $eStructure->hasVat();
		$eSale['customer']['legalName'] = '[Nom du client]';
		$eSale['customer']['invoiceStreet1'] = '[Addresse]';
		$eSale['customer']['invoiceStreet2'] = NULL;
		$eSale['customer']['invoicePostcode'] = '[Code postal]';
		$eSale['customer']['invoiceCity'] = '[Ville]';
		$eSale['deliveryStreet1'] = $eSale['customer']['invoiceStreet1'];
		$eSale['deliveryStreet2'] = $eSale['customer']['invoiceStreet2'];
		$eSale['deliveryPostcode'] = $eSale['customer']['invoicePostcode'];
		$eSale['deliveryCity'] = $eSale['customer']['invoiceCity'];
		$eSale['deliveryCountry'] = $eSale['customer']['invoiceCountry'];
		$eSale['customer']['name'] = 'Julien Lepois';
		$eSale['customer']['email'] = 'client@example.org';
		$eSale['customer']['electronicAddress'] = NULL;
		$eSale['deliveryNoteDate'] = \Clock::date();
		$eSale['deliveryNoteHeader'] = $eStructure->conf(Configuration::class)['deliveryNoteHeader'];
		$eSale['deliveryNoteFooter'] = $eStructure->conf(Configuration::class)['deliveryNoteFooter'];
		$eSale['orderFormValidUntil'] = \Clock::date();
		$eSale['orderFormPaymentCondition'] = $eStructure->conf(Configuration::class)['orderFormPaymentCondition'];
		$eSale['orderFormHeader'] = $eStructure->conf(Configuration::class)['orderFormHeader'];
		$eSale['orderFormFooter'] = $eStructure->conf(Configuration::class)['orderFormFooter'];
		$eSale['invoice']['profile'] = Invoice::FINAL;
		$eSale['invoice']['structure'] = $eStructure;
		$eSale['invoice']['nature'] = Invoice::GOOD;
		$eSale['invoice']['organic'] = TRUE;
		$eSale['invoice']['conversion'] = FALSE;
		$eSale['invoice']['sales'] = [$eSale['id']];
		$eSale['invoice']['taxes'] = \selling\Invoice::INCLUDING;
		$eSale['invoice']['hasVat'] = $eStructure->hasVat();
		$eSale['invoice']['vatByRate'] = $eSale['vatByRate'];
		$eSale['invoice']['vat'] = $eSale['vat'];
		$eSale['invoice']['number'] = Configuration::getNumber($eStructure->conf(Configuration::class)['invoicePrefix'], 123);
		$eSale['invoice']['priceExcludingVat'] = $eSale['priceExcludingVat'];
		$eSale['invoice']['priceIncludingVat'] = $eSale['priceIncludingVat'];
		$eSale['invoice']['netPriceIncludingVat'] = $eSale['priceIncludingVat'];
		$eSale['invoice']['date'] = \Clock::date();
		$eSale['invoice']['dueDate'] = date('Y-m-d', \Clock::timestamp() + 86400 * 7);
		$eSale['invoice']['remindedAt'] = date('Y-m-d', \Clock::timestamp() + 86400 * 15);
		$eSale['invoice']['paymentCondition'] = $eStructure->conf(Configuration::class)['invoicePaymentCondition'];
		$eSale['invoice']['header'] = $eStructure->conf(Configuration::class)['invoiceHeader'];
		$eSale['invoice']['footer'] = $eStructure->conf(Configuration::class)['invoiceFooter'];
		$eSale['invoice']['customer'] = $eSale['customer'];
		$eSale['invoice']['customerElectronicAddress'] = NULL;
		$eSale['invoice']['structureElectronicAddress'] = NULL;
		$eSale['invoice']['deposits'] = [];
		$eSale['invoice']['paymentStatus'] = NULL;
		$eSale['invoice']['paymentAmount'] = NULL;
		$eSale['invoice']['paymentDepositAmount'] = NULL;
		$eSale['invoice']['paymentAmounts'] = \invoicing\UblBuilderLib::getPaymentAmounts($eSale['invoice']);
		$eSale['invoice']['mentionArticle293'] = FALSE;
		$eSale['invoice']['mentionArticle259'] = FALSE;
		$eSale['invoice']['mentionArticle262'] = FALSE;
		$eSale['invoice']['mentionAutoliquidation'] = FALSE;
		$eSale['invoice']['mentionCashChargeability'] = FALSE;
		$eSale['invoice']['mentionDebitsOption'] = $eStructure->conf()['vatDebitsOption'];
		$eSale['invoice']['cSale'] = new \Collection([$eSale]);
		$eSale['invoice']['cPayment'] = $cPayment;
		$eSale['cItem'] = ItemLib::getBySale($eSale);
		$eSale['cPayment'] = $cPayment;
		$eSale['ccPdf'] = new \Collection();

		$position = 0;
		foreach($eSale['cItem'] as $eItem) {
			$eItem['name'] = 'Produit '.(++$position);
		}

		if($eShop->notEmpty()) {

			$eShop->expects(['hasPayment', 'paymentOfflineHow', 'paymentTransferHow']);

			$eSale['shop'] = $eShop;
			$eSale['shop']['structure'] = $eStructure;
			$eSale['shopDate'] = new \shop\Date([
				'id' => 123,
				'deliveryDate' => \Clock::date(),
				'type' => $eShop['type']
			]);
			$eSale['shopPoints'] = [
				\shop\Point::PLACE => new \shop\Point([
					'type' => \shop\Point::PLACE,
					'name' => s("[Nom du point de retrait]"),
					'description' => s("[Informations sur le point de retrait]"),
					'address' => $eSale['deliveryStreet1'],
					'place' => $eSale['deliveryCity']
				]),
				\shop\Point::HOME => new \shop\Point([
					'type' => \shop\Point::HOME
				])
			];
		}

		return $eSale;
		
	}

	public static function getForLabelsByIds(\structure\Structure $eStructure, array $ids, bool $selectItems = FALSE): \Collection {

		Sale::model()
			->where('m1.id', 'IN', $ids)
			->sort(new \Sql('IF(lastName IS NULL, name, lastName), firstName, m1.id'))
			->where('m1.structure', $eStructure);

		return self::getForLabels($selectItems);
	}

	public static function getForLabelsByDate(\structure\Structure $eStructure, \shop\Date $eDate, bool $selectItems = FALSE, bool $selectPoint = FALSE): \Collection {

		Sale::model()
			->whereShopDate($eDate)
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED])
			->sort(new \Sql('shopPoint, IF(lastName IS NULL, name, lastName), firstName, m1.id'))
			->where('m1.structure', $eStructure, if: $eStructure->notEmpty());


		return self::getForLabels($selectItems, $selectPoint);

	}

	public static function reorderSalesByCustomerForLabels(\Collection $cSale): \Collection {

		$cSaleOutput = new \Collection();

		foreach($cSale as $eSale) {

			if($eSale['ccItem']->empty()) {
				continue;
			}

			$eUser = $eSale['customer']['user'];

			if($eUser->notEmpty()) {
				$key = 'user-'.$eUser['id'];
			} else if($eSale['sharedParent']->notEmpty()) {
				$key = 'shared-'.$eSale['sharedParent']['id'];
			} else if($eSale['customer']['name'] !== NULL) {
				$key = 'name-'.mb_strtolower(preg_replace('/\s+/', ' ', trim($eSale['customer']['name'])));
			} else {
				$key = 'sale-'.$eSale['id'];
			}

			if($cSaleOutput->offsetExists($key)) {

				$eSaleOutput = $cSaleOutput[$key];

				foreach($eSale['ccItem'] as $itemKey => $cItem) {

					if($itemKey === '') {
						$eSaleOutput['ccItem']['']->mergeCollection($cItem);
					} else {
						$eSaleOutput['ccItem'][$itemKey] = $cItem;
					}

				}

			} else {

				$cSaleOutput[$key] = (clone $eSale)->merge([
					'cSale' => new \Collection()
				]);

			}

			$cSaleOutput[$key]['cSale'][] = $eSale;

		}

		// On refait le tri des items avec la ferme et le nom en lecture naturelle
		foreach($cSaleOutput as $eSaleOutput) {
			$eSaleOutput['ccItem']['']->sort(function($e1, $e2) {

				if($e1['structure']->is($e2['structure']) === FALSE) {
					return $e1['structure']['id'] <=> $e2['structure']['id'];
				}

				if($e1['name'] !== $e2['name']) {
					return strnatcasecmp($e1['name'], $e2['name']);
				}

				return $e1['id'] <=> $e2['id'];

			});
		}

		return $cSaleOutput;

	}

	public static function fillItems(\Collection $cSale): void {

		if($cSale->empty()) {
			return;
		}

		Sale::model()
			->select([
				'cItem' => Item::model()
					->select(Item::getSelection())
					->whereIngredientOf(NULL)
					->sort([
						new \Sql('nature = "'.Item::SILENT.'"'),
						'name' => SORT_ASC,
						'id' => SORT_ASC
					])
					->delegateCollection('sale')
			])
			->get($cSale);

	}

	public static function fillForExport(\Collection $cSale): void {

		if($cSale->empty()) {
			return;
		}

		// Les seules colonnes que lisent les PDF et le CSV : un export porte jusqu'à des dizaines de milliers
		// d'articles, et la sélection complète d'un article, vente, client et catalogue compris, en quadruple
		// la mémoire
		Sale::model()
			->select([
				'ccItem' => Item::model()
					->select([
						'id', 'name', 'additional', 'type', 'number', 'packaging', 'price', 'vatRate', 'deliveredAt',
						'composition', 'ingredientOf',
						'structure' => ['name'],
						'unit' => \product\Unit::getSelection(),
						'product' => ['reference', 'profile', 'organic'],
					])
					->sort([
						new \Sql('nature = "'.Item::SILENT.'"'),
						'name' => SORT_ASC,
						'id' => SORT_ASC
					])
					->delegateCollection('sale', index: ['ingredientOf', NULL])
			])
			->get($cSale);

	}

	/**
	 * La date de boutique d'une vente à créer, refusée sans le droit d'y vendre.
	 *
	 * Le droit se vérifie ici et non dans `build()`, qui ne juge que l'état de la date
	 * (`\shop\Date::acceptSaleBy()`) : le cron des ventes d'AMAP le traverse sans membre connecté.
	 *
	 * La date d'une boutique collective appartient à la structure qui la tient. Le droit sur la structure ouverte se
	 * juge avant sa lecture, pour qu'une structure ouverte depuis la requête par qui n'en est pas membre n'apprenne
	 * rien des boutiques où elle participe. Une date hors de ces boutiques est introuvable.
	 */
	public static function getShopDateForCreate(\structure\Structure $eStructure, ?int $date): \shop\Date {

		if($date === NULL) {
			return new \shop\Date();
		}

		$eStructure->canWrite() ?: throw new \NotAllowedAction();

		$eDate = \shop\DateLib::getById($date, \shop\Date::getSelection() + [
			'shop' => \shop\ShopElement::getSelection()
		])->validate();

		if(\shop\ShareLib::getStructureIdsByShopJoined($eDate['shop']) === []) {
			throw new \NotExpectedAction('Date out of the shops of the structure');
		}

		$eDate->canCreateSale($eStructure) ?: throw new \NotAllowedAction();

		return $eDate;

	}

	public static function fillForCreate(Sale $eSale): void {

		$eSale->expects(['structure', 'customer']);

		$filter = NULL;

		if(get_exists('shopDate')) {
			$eDate = self::getShopDateForCreate($eSale['structure'], GET('shopDate', 'int'));
			$filter = 'date';
		} else {
			$eDate = new \shop\Date();
		}

		if(get_exists('catalog')) {

			$eCatalog = \catalog\CatalogLib::getById(GET('catalog'))
				->validateProperty('structure', $eSale['structure']);

			$filter = 'catalog';

		} else {
			$eCatalog = new \catalog\Catalog();
		}

		// Une vente ouverte depuis la page Paniers ne propose que ce panier (retour du 2026-12-05)
		if(get_exists('basket')) {

			$eSale['basket'] = \product\ProductLib::getById(GET('basket'))
				->validateProperty('structure', $eSale['structure'])
				->validate('isBasket');

			$filter = 'basket';

		} else {
			$eSale['basket'] = new \product\Product();
		}

		if($eSale['customer']->empty()) {

			$eSale->merge([
				'type' => NULL,
				'shopDate' => $eDate,
				'offers' => FALSE,
				'shop' => $eDate->empty() ? new \shop\Shop() : $eDate['shop'],
				'cProduct' => new \Collection(),
				'discountPercent' => 0,
				'discountValue' => 0,
			]);

			if($eSale['shopDate']->notEmpty()) {
				$eSale['type'] = $eSale['shopDate']['type'];
			} else if($eCatalog->notEmpty()) {
				$eSale['type'] = $eCatalog['type'];
			}

		} else {

			$eSale->merge([
				'type' => $eSale['customer']['type'],
				'discountPercent' => $eSale['customer']['discount'],
				'discountValue' => 0,
				'shopDate' => $eDate,
				'offers' => FALSE,
				'shop' => $eDate->empty() ? new \shop\Shop() : $eDate['shop']
			]);

			if($eDate->notEmpty()) {
				$eDate->validateProperty('type', $eSale['type']);
			}

			if($eCatalog->notEmpty()) {
				$eCatalog->validateProperty('type', $eSale['type']);
			}

			if($eSale['shopDate']->notEmpty()) {


				if($eSale['shop']['shared']) {

					$eSale['shop']['cShare'] = \shop\ShareLib::getByShop($eSale['shop']);

				}

				$eSale['cProduct'] = \catalog\OfferLib::exportAsSelling(\catalog\OfferLib::getByDate($eSale['shopDate'], $eSale['customer']));
				$eSale['offers'] = TRUE;
			} else if($eCatalog->notEmpty()) {
				$eSale['cProduct'] = \catalog\OfferLib::exportAsSelling(\catalog\OfferLib::getByCatalog($eCatalog));
				$eSale['offers'] = TRUE;
			} else if($eSale['basket']->notEmpty()) {
				$eSale['cProduct'] = self::getForSale($eSale)->find(fn($eProduct) => $eProduct->is($eSale['basket']));
			} else {
				$eSale['cProduct'] = self::getForSale($eSale);
			}

			if($eSale->acceptCatalog()) {
				$eSale['cCatalog'] = \catalog\CatalogLib::getForMarket($eSale['structure']);
			}

		}

		$eSale['cCatalogSearch'] = ($filter or $eSale['customer']->empty()) ?
			new \Collection() :
			\catalog\CatalogLib::getByStructure($eSale['structure'], $eSale['type']);

	}

	private static function getForLabels(bool $selectItems = FALSE, bool $selectPoint = FALSE): \Collection {

		if($selectPoint) {
			Sale::model()->select([
				'shopPoint' => \shop\Point::getSelection()
			]);
		}

		$selection = Sale::getSelection();
		$selection['customer']['user'] = \user\UserElement::getSelection();

		$cSale = Sale::model()
			->join(Customer::model(), 'm1.customer = m2.id')
			->select($selection)
			->whereProfile(Sale::SALE)
			->getCollection();

		if($selectItems) {
			self::fillForExport($cSale);
		}

		return $cSale;

	}

	/**
	 * Moins de `$number` ventes dans la structure : les ventes, les caisses et les ventes passées en caisse, sans les
	 * achats, les compositions ni les ventes partagées, qui ne sont pas des ventes de la structure. La lecture s'arrête
	 * à `$number` lignes : une structure qui en porte des milliers n'en paie que `$number`.
	 */
	public static function hasFewerByStructure(\structure\Structure $eStructure, int $number): bool {

		return Sale::model()
			->select('id')
			->whereStructure($eStructure)
			->whereProfile('IN', [Sale::SALE, Sale::MARKET, Sale::SALE_MARKET])
			->getCollection(0, $number)
			->count() < $number;

	}

	public static function getMarketsByStructure(\structure\Structure $eStructure, ?int $position = NULL, ?int $number = NULL, \Search $search = new \Search()): \Collection {

		Sale::model()->whereProfile(Sale::MARKET);

		return self::getByStructure($eStructure, $position, $number, $search);

	}

	public static function getSalesByStructure(\structure\Structure $eStructure, ?int $position = NULL, ?int $number = NULL, \Search $search = new \Search()): \Collection {

		// Les avoirs de livraisons d'abonnement déduits de ce que doit la souscription (`getByStructure()`) se lisent
		// avant que la liste pose ses conditions sur le modèle de la vente, que les calculs de l'abonnement requêtent aussi
		$cSaleDeducted = in_array($search->get('paymentStatus'), [self::SEARCH_REFUNDED, self::SEARCH_TO_REFUND], TRUE) ?
			\pass\PaymentLib::getCreditNotesDeductedByStructure($eStructure) :
			new \Collection();

		Sale::model()->whereProfile('IN', [Sale::SALE, Sale::MARKET, Sale::PASS]);

		return self::getByStructure($eStructure, $position, $number, $search, $cSaleDeducted);

	}

	/**
	 * L'état que la colonne Règlement d'une liste de ventes dit à la place de celui de la pièce (`paymentStatusShown`),
	 * pour qu'il soit celui de la valeur de recherche qui retient la vente (`getByStructure()`), `NULL` quand la pièce
	 * dit le sien. La pièce est la facture quand la vente est facturée, la vente sinon.
	 * - Un avoir de livraisons d'abonnement que le trop-perçu ne rembourse pas est déduit de ce que doit la souscription
	 *   (`\pass\PaymentLib::getCreditNotesDeducted()`) : Déduit (`Sale::DEDUCTED`), que la recherche retient sous
	 *   Remboursé. Rien n'y est réglé ni rendu, l'état PAID d'un remboursement serait faux. Celui dont une part a déjà
	 *   été rendue au client dit ce remboursement : Remboursé en partie, chiffré de ce qui est rendu (`refundedShown`).
	 * - Une vente annulée, non facturée, que ses règlements laissent créditrice : Trop-perçu, chiffré de ce que ses
	 *   règlements gardent (`overpaidShown`), puisqu'une annulée ne doit plus rien.
	 * - Un autre avoir qui attend son remboursement, sans règlement : À rembourser (`Sale::NOT_PAID`).
	 * - La souscription d'un abonnement dont les avoirs soldent la finale (`\pass\PaymentLib::getFinalsSettled()`) :
	 *   Soldée (`Sale::SETTLED`), avec le réglé, le déduit, les avoirs et le jour qui la solde (`settledShown`), posés
	 *   aussi sur sa facture, dont la colonne Règlement d'une vente facturée dit l'état. La cliente le lit de même sur sa
	 *   commande. La recherche des ventes la retient sous Soldée.
	 * - La souscription dont les avoirs couvrent la finale au-delà de ce qu'elle doit : Trop-perçu, chiffré comme sur la
	 *   fiche de l'abonnement (`overpaidShown`), posé aussi sur sa facture, que la recherche retient sous Trop-perçu.
	 *   L'état de ses règlements dirait Payé, ou Non payé quand tout est réglé sur la vente.
	 */
	public static function fillPaymentStatusShown(\Collection $cSale): void {

		$awaiting = [NULL, Sale::NOT_PAID, Sale::PARTIAL_PAID, Sale::FAILED];

		// Facturée, une vente se règle sur sa facture : un avoir regroupé dans une facture positive est à payer
		$getDocument = fn(Sale $eSale) => $eSale['invoice']->notEmpty() ? $eSale['invoice'] : $eSale;

		$cSaleCredit = $cSale->find(fn(Sale $eSale) => (
			$getDocument($eSale)['priceIncludingVat'] < 0.0 and
			$eSale['preparationStatus'] !== Sale::CANCELED and
			in_array($getDocument($eSale)['paymentStatus'], $awaiting, TRUE)
		));

		$cSaleCanceled = $cSale->find(fn(Sale $eSale) => (
			$eSale['invoice']->empty() and
			$eSale['preparationStatus'] === Sale::CANCELED and
			$eSale['priceIncludingVat'] !== NULL and
			$eSale['priceIncludingVat'] >= 0.0 and
			in_array($eSale['paymentStatus'], $awaiting, TRUE)
		));

		$cSaleDeducted = \pass\PaymentLib::getCreditNotesDeducted($cSaleCredit->find(fn(Sale $eSale) => $eSale->hasPass()));

		// Une facture qui regroupe d'autres ventes attend aussi leur règlement
		['settled' => $settled, 'overpaid' => $overpaid] = \pass\PaymentLib::getFinalsSettled($cSale->find(fn(Sale $eSale) => (
			$eSale->isPassSubscription() and
			$eSale['invoice']->notEmpty() and
			count($eSale['invoice']['sales']) === 1
		)));

		$cPayment = $cSaleCanceled->empty() ? new \Collection() : \payment\Payment::model()
			->select(['sale', 'amount' => new \Sql('SUM(amountIncludingVat)', 'float')])
			->whereSale('IN', $cSaleCanceled)
			->whereStatus(\payment\Payment::PAID)
			->group('sale')
			->getCollection(index: 'sale');

		$credits = $cSaleCredit->getIds();
		$canceled = $cSaleCanceled->getIds();

		foreach($cSale as $eSale) {

			$eSale['refundedShown'] = NULL;
			$eSale['settledShown'] = NULL;

			if(array_key_exists($eSale['id'], $settled)) {

				$eSale['paymentStatusShown'] = Sale::SETTLED;
				$eSale['settledShown'] = $settled[$eSale['id']];
				$eSale['invoice']['settledShown'] = $settled[$eSale['id']];

			} else if(array_key_exists($eSale['id'], $overpaid)) {

				$eSale['paymentStatusShown'] = Sale::OVERPAID;
				$eSale['overpaidShown'] = $overpaid[$eSale['id']];
				$eSale['invoice']['overpaidShown'] = $overpaid[$eSale['id']];

			} else if($cSaleDeducted->offsetExists($eSale['id'])) {

				$refunded = $cSaleDeducted[$eSale['id']]['refunded'];

				if($refunded > 0.0) {

					$eSale['paymentStatusShown'] = Sale::PARTIAL_PAID;
					$eSale['refundedShown'] = $refunded;

					// La colonne Règlement d'une vente facturée dit l'état de sa facture, qui porte alors le chiffre
					if($eSale['invoice']->notEmpty()) {
						$eSale['invoice']['refundedShown'] = $refunded;
					}

				} else {
					$eSale['paymentStatusShown'] = Sale::DEDUCTED;
				}

			} else if(
				in_array($eSale['id'], $canceled, TRUE) and
				$cPayment->offsetExists($eSale['id']) and
				$cPayment[$eSale['id']]['amount'] > 0.0
			) {
				$eSale['paymentStatusShown'] = Sale::OVERPAID;
				$eSale['overpaidShown'] = round($cPayment[$eSale['id']]['amount'], 2);
			} else if(
				in_array($eSale['id'], $credits, TRUE) and
				in_array($getDocument($eSale)['paymentStatus'], [NULL, Sale::NOT_PAID], TRUE)
			) {
				$eSale['paymentStatusShown'] = Sale::NOT_PAID;
			} else {
				$eSale['paymentStatusShown'] = NULL;
			}

		}

	}

	/**
	 * Le moyen qu'attend une vente sans règlement qui n'en reçoit aucun à la main (`eMethodAwaited`) : la souscription d'un
	 * abonnement réglé par la cagnotte, que les livraisons faites débitent par ce moyen (`\payment\WalletLib::debitSale()`).
	 * La zone de règlement le nomme dès la souscription (`\payment\PaymentTransactionUi::getPaymentBox()`). Le mode des
	 * offres est déjà lu (`\pass\PaymentLib::fillPaymentMode()` ou `\pass\PassLib::fillBySales()`).
	 */
	public static function fillPaymentMethodAwaited(\Collection $cSale): void {

		foreach($cSale as $eSale) {

			if(
				$eSale['cPayment']->empty() and
				$eSale['invoice']->empty() and
				$eSale['preparationStatus'] !== Sale::CANCELED and
				$eSale->isPassWallet()
			) {
				$eSale['eMethodAwaited'] = \payment\MethodLib::getByFqn($eSale['structure'], \payment\MethodLib::WALLET);
			} else {
				$eSale['eMethodAwaited'] = new \payment\Method();
			}

		}

	}

	public static function getPurchasesByStructure(\structure\Structure $eStructure, ?int $position = NULL, ?int $number = NULL, \Search $search = new \Search()): \Collection {

		Sale::model()->whereProfile(Sale::PURCHASE);

		return self::getByStructure($eStructure, $position, $number, $search);

	}

	/**
	 * Les commandes en retard de livraison : confirmées ou préparées, livrables dans les
	 * `SellingSetting::LATE_DELIVERY_DAYS` jours passés, hier compris. C'est le critère de la ligne de l'accueil et du
	 * filtre `late` de la liste qu'elle ouvre, posé ici une fois pour que les deux comptent pareil. Un
	 * avoir ne se livre pas, et son critère est le signe du montant (`Sale::isCreditNote()`), dont le
	 * `COALESCE` garde une commande sans prix. Une vente saisie après sa date de livraison, comme le champ de
	 * saisie en écrit une au passé, dit une livraison déjà remise : elle reste confirmée mais ne compte
	 * jamais en retard (décidé le 2026-10-31).
	 */
	public static function applyLateDelivery(SaleModel $mSale): void {

		$mSale
			->whereProfile(Sale::SALE)
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::PREPARED])
			->whereDeliveredAt('BETWEEN', new \Sql($mSale->format(date('Y-m-d', \Clock::shift('- '.SellingSetting::LATE_DELIVERY_DAYS.' days'))).' AND '.$mSale->format(date('Y-m-d', \Clock::shift('- 1 day')))))
			->where('DATE(m1.createdAt) <= m1.deliveredAt')
			->where('COALESCE(m1.priceExcludingVat, 0) >= 0');

	}

	/**
	 * @param \Collection $cSaleDeducted Les avoirs de livraisons d'abonnement que le trop-perçu ne rembourse pas
	 * (`\pass\PaymentLib::getCreditNotesDeducted()`) : déduits de ce que doit la souscription, ils ne rendent rien au
	 * client. Remboursé les retient, À rembourser les écarte.
	 */
	public static function getByStructure(\structure\Structure $eStructure, ?int $position = NULL, ?int $number = NULL, \Search $search = new \Search(), \Collection $cSaleDeducted = new \Collection()): \Collection {

		if($search->get('late')) {
			self::applyLateDelivery(Sale::model());
		}

		if($search->get('customerName')) {
			$cCustomer = CustomerLib::getFromQuery($search->get('customerName'), $eStructure);
			Sale::model()->where('m1.customer', 'IN', $cCustomer);
		}

		if($search->get('invoicing')) {
			Sale::model()
				->whereInvoice(NULL)
				->whereProfile(Sale::SALE)
				->whereItems('>', 0)
				->wherePreparationStatus(Sale::DELIVERED);
		}

		$search->validateSort(['id', 'firstName', 'lastName', 'deliveredAt', 'items', 'priceExcludingVat', 'preparationStatus'], 'preparationStatus-');

		$sort = 'FIELD(preparationStatus, "'.Sale::SELLING.'", "'.Sale::DRAFT.'", "'.Sale::CONFIRMED.'", "'.Sale::PREPARED.'", "'.Sale::DELIVERED.'", "'.Sale::EXPIRED.'", "'.Sale::CANCELED.'")';

		$joins = 1;

		if(str_starts_with($search->getSort(), 'firstName') or str_starts_with($search->getSort(), 'lastName')) {
			$joins++;
			Sale::model()->join(Customer::model(), 'm1.customer = m'.($joins).'.id');
		}

		if($search->get('paymentMethod')) {

			$paymentMethod = $search->get('paymentMethod');

			if($paymentMethod === '-1') {
				// `NOT` est un opérateur, pas une colonne : il se concatène. Passé en premier argument,
				// il serait pris pour le champ comparé et la requête chercherait une colonne `NOT`.
				Sale::model()
					->where('NOT '.new \payment\PaymentModel()
						->whereSale(new \Sql('m1.id'))
						->existsSql())
					->where('NOT '.new \payment\PaymentModel()
						->whereInvoice(new \Sql('m1.invoice'))
						->existsSql());
			} else {
				Sale::model()->or(
					fn() => $this->where(
						new \payment\PaymentModel()
							->whereSale(new \Sql('m1.id'))
							->whereMethod($paymentMethod)
							->existsSql()
					),
					fn() => $this->where(
						new \payment\PaymentModel()
							->whereInvoice(new \Sql('m1.invoice'))
							->whereMethod($paymentMethod)
							->existsSql()
					)
				);
			}

		}

		// Une vente sort dans chaque mois où elle a reçu un règlement, à elle ou à sa facture : réglée en deux fois sur
		// deux mois, elle sort dans les deux.
		if($search->get('paidAt')) {

			$paidMonth = $search->get('paidAt').'%';

			Sale::model()->or(
				fn() => $this->where(
					new \payment\PaymentModel()
						->whereSale(new \Sql('m1.id'))
						->whereStatus(\payment\Payment::PAID)
						->wherePaidAt('LIKE', $paidMonth)
						->existsSql()
				),
				fn() => $this->where(
					new \payment\PaymentModel()
						->whereInvoice(new \Sql('m1.invoice'))
						->whereStatus(\payment\Payment::PAID)
						->wherePaidAt('LIKE', $paidMonth)
						->existsSql()
				)
			);

		}

		if($search->get('paymentStatus')) {

			$paymentStatus = $search->get('paymentStatus');

			// Un document négatif rend de l'argent au client, il n'en attend aucun : Payé et À payer ne retiennent que
			// des ventes, Remboursé et À rembourser que des avoirs, et un avoir remboursé en partie n'est pas à payer
			$applyPaymentStatus = function() use($paymentStatus) {

				if(in_array($paymentStatus, [SaleLib::SEARCH_TO_PAY, SaleLib::SEARCH_TO_REFUND], TRUE)) {
					$this->or(
						fn() => $this->wherePaymentStatus(NULL),
						fn() => $this->wherePaymentStatus('IN', [Sale::NOT_PAID, Sale::PARTIAL_PAID, Sale::FAILED])
					);
				} else if(in_array($paymentStatus, [Sale::PAID, SaleLib::SEARCH_REFUNDED], TRUE)) {
					$this->wherePaymentStatus(Sale::PAID);
				} else if($paymentStatus === Sale::NOT_PAID) {
					$this->or(
						fn() => $this->wherePaymentStatus(NULL),
						fn() => $this->wherePaymentStatus(Sale::NOT_PAID)
					);
				} else {
					$this->wherePaymentStatus($paymentStatus);
				}

				if(in_array($paymentStatus, [Sale::PAID, SaleLib::SEARCH_TO_PAY], TRUE)) {
					$this->or(
						fn() => $this->wherePriceIncludingVat(NULL),
						fn() => $this->wherePriceIncludingVat('>=', 0.0)
					);
				} else if(in_array($paymentStatus, [SaleLib::SEARCH_REFUNDED, SaleLib::SEARCH_TO_REFUND], TRUE)) {
					$this->wherePriceIncludingVat('<', 0.0);
				}

			};

			// Facturée, une vente se règle sur sa facture (PaymentTransactionLib::associateFinalInvoice()) et garde l'état qu'elle avait avant.
			$wheres = [
				fn() => $applyPaymentStatus->call($this->whereInvoice(NULL)),
				function() use($applyPaymentStatus) {

					$mInvoice = new InvoiceModel()->whereId(new \Sql('m1.invoice'));
					$applyPaymentStatus->call($mInvoice);

					$this->where($mInvoice->existsSql());

				}
			];

			if($paymentStatus === SaleLib::SEARCH_REFUNDED and $cSaleDeducted->notEmpty()) {
				$wheres[] = fn() => $this->where('m1.id', 'IN', $cSaleDeducted);
			}

			// Une vente annulée n'attend plus rien du client. Celle que ses règlements laissent créditrice, un acompte
			// encaissé puis rendu en partie, a perçu ce qu'elle ne doit plus : un trop-perçu. Une annulée ne se facture
			// pas, et celle qui est réglée en entier garde son état Payé.
			// La souscription d'un abonnement dont les avoirs couvrent la finale au-delà de ce qu'elle doit est aussi à
			// trop-perçu, quel que soit l'état des règlements de sa finale, sauf quand celle-ci ne sera pas payée.
			if($paymentStatus === Sale::OVERPAID) {

				$wheres[] = function() {

					$mPayment = new \payment\PaymentModel()
						->select(['amount' => new \Sql('SUM(amountIncludingVat)', 'float')])
						->whereSale(new \Sql('m1.id'))
						->whereStatus(\payment\Payment::PAID);

					$this
						->whereInvoice(NULL)
						->wherePreparationStatus(Sale::CANCELED)
						->wherePriceIncludingVat('>=', 0.0)
						->or(
							fn() => $this->wherePaymentStatus(NULL),
							fn() => $this->wherePaymentStatus('IN', [Sale::NOT_PAID, Sale::PARTIAL_PAID, Sale::FAILED])
						)
						->where($mPayment->getSql().' > 0');

				};

				$wheres[] = function() {

					$mInvoice = new InvoiceModel()
						->whereId(new \Sql('m1.invoice'))
						->or(
							fn() => $this->wherePaymentStatus(NULL),
							fn() => $this->wherePaymentStatus('!=', Invoice::NEVER_PAID)
						)
						->wherePriceIncludingVat('>', 0.0);

					// La vente sans abonnement s'écarte d'abord (`applySubscriptionsOverpaid()`), avant de lire sa facture
					\pass\PaymentLib::applySubscriptionsOverpaid($this);
					$this->where($mInvoice->existsSql());

				};

			}

			// Soldée n'est l'état d'aucune pièce en base : la valeur ne retient que la souscription dont la finale est soldée,
			// celle-ci attendant encore un règlement en base, comme la recherche des factures (`InvoiceLib::getByStructure()`)
			if($paymentStatus === SaleLib::SEARCH_SETTLED) {

				$wheres = [
					function() {

						$mInvoice = new InvoiceModel()
							->whereId(new \Sql('m1.invoice'))
							->or(
								fn() => $this->wherePaymentStatus(NULL),
								fn() => $this->wherePaymentStatus('IN', [Invoice::NOT_PAID, Invoice::PARTIAL_PAID, Invoice::FAILED])
							)
							->wherePriceIncludingVat('>', 0.0);

						// La vente sans abonnement s'écarte d'abord (`applySubscriptionsSettled()`), avant de lire sa facture
						\pass\PaymentLib::applySubscriptionsSettled($this);
						$this->where($mInvoice->existsSql());

					}
				];

			}

			// La souscription dont les avoirs couvrent la finale se dit Soldée ou Trop-perçu, jamais l'état des règlements
			// de sa finale : aucune valeur qui attend un règlement ne la retient, et Payé laisse celle à trop-perçu à
			// Trop-perçu.
			if(in_array($paymentStatus, [SaleLib::SEARCH_TO_PAY, Sale::NOT_PAID, Sale::PARTIAL_PAID, Sale::FAILED], TRUE)) {
				\pass\PaymentLib::applySubscriptionsNotCovered(Sale::model());
			} else if($paymentStatus === Sale::PAID) {
				\pass\PaymentLib::applySubscriptionsNotOverpaid(Sale::model());
			}

			Sale::model()
				->or(...$wheres)
				->wherePreparationStatus('!=', Sale::CANCELED, if: in_array($paymentStatus, [SaleLib::SEARCH_TO_PAY, SaleLib::SEARCH_TO_REFUND], TRUE))
				->where('m1.id', 'NOT IN', $cSaleDeducted, if: ($paymentStatus === SaleLib::SEARCH_TO_REFUND and $cSaleDeducted->notEmpty()));

		}

		return Sale::model()
			->select(Sale::getSelection())
			->select([
				'ccPdf' => Pdf::model()
					->select(Pdf::getSelection())
					->sort(['version' => SORT_DESC])
					->delegateCollection('sale', ['type', NULL]),
			])
			->option('count')
			->where('m1.id', 'NOT IN', $search->get('notIds'), if: $search->get('notIds'))
			->whereDocument($search->get('document'), if: $search->get('document'))
			->where('m1.id', 'IN', fn() => explode(',', $search->get('ids')), if: $search->get('ids'))
			->where('m1.structure', $eStructure)
			->where('m1.type', $search->get('type'), if: $search->get('type') !== NULL)
			->where('m1.customer', $search->get('customer'), if: $search->get('customer'))
			->whereDeliveredAt('LIKE', $search->get('deliveredAt').'%', if: $search->get('deliveredAt'))
			->whereDeliveredAt('>', new \Sql('CURDATE() - INTERVAL '.Sale::model()->format($search->get('delivered')).' DAY'), if: $search->get('delivered'))
			// Les ventes à livrer d'ici `coming` jours, aujourd'hui compris, la fenêtre de l'écran des récoltes
			// (`ItemLib::getForComingDays()`) où le pied des ventes à venir de l'accueil mène, et dans les
			// seuls états que cette fenêtre compte, sauf état demandé.
			->whereDeliveredAt('BETWEEN', fn() => new \Sql(Sale::model()->format(\Clock::date()).' AND '.Sale::model()->format(date('Y-m-d', \Clock::shift('+'.$search->get('coming').' days')))), if: $search->get('coming') !== NULL)
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::PREPARED], if: ($search->get('coming') !== NULL and $search->isFiltered('preparationStatus') === FALSE))
			->wherePreparationStatus($search->get('preparationStatus'), if: $search->get('preparationStatus'))
			->sort($search->buildSort([
				'firstName' => fn($direction) => match($direction) {
					SORT_ASC => new \Sql('IF(firstName IS NULL, name, firstName), lastName, m1.id'),
					SORT_DESC => new \Sql('IF(firstName IS NULL, name, firstName) DESC, lastName DESC, m1.id DESC')
				},
				'lastName' => fn($direction) => match($direction) {
					SORT_ASC => new \Sql('IF(lastName IS NULL, name, lastName), firstName, m1.id'),
					SORT_DESC => new \Sql('IF(lastName IS NULL, name, lastName) DESC, firstName DESC, m1.id DESC')
				},
				'preparationStatus' => fn($direction) => match($direction) {
					SORT_ASC => new \Sql('
						(deliveredAt = CURDATE()) ASC,
						(preparationStatus = "'.Sale::DRAFT.'") ASC,
						(deliveredAt < CURDATE()) DESC,
						IF(deliveredAt > CURDATE(), TO_DAYS(deliveredAt), TO_DAYS(deliveredAt) * -1) DESC,
						'.$sort.' DESC,
						m1.id ASC
					'),
					SORT_DESC => new \Sql('
						(deliveredAt = CURDATE()) DESC,
						(preparationStatus = "'.Sale::DRAFT.'") DESC,
						(deliveredAt < CURDATE()) ASC,
						IF(deliveredAt > CURDATE(), TO_DAYS(deliveredAt), TO_DAYS(deliveredAt) * -1) ASC,
						'.$sort.' ASC,
						m1.id DESC
					')
				}
			]))
			->getCollection($position, $number);

	}

	/**
	 * Ce qu'une vente écrite ou annulée par le champ de saisie change à la première page de la liste des ventes,
	 * d'après cette page relue après coup avec une vente de plus (`$cSaleRead`, 101 au plus) : la ligne qui entre
	 * (`eSale`), à placer après `previous` ou avant `next`, et celle qui part (`removed`, et `eSaleRemoved` quand
	 * elle est encore en base). Une écriture pousse hors de la page la 101e vente ; une annulation y fait remonter
	 * la 100e. `NULL` quand la page ne change pas : la vente écrite n'y est pas ou y est déjà affichée, la vente
	 * annulée n'y était pas affichée (`$shown`).
	 */
	public static function getEntryChange(\Collection $cSaleRead, string $action, int $saleId, bool $shown): ?array {

		$ids = array_slice(array_values($cSaleRead->getIds()), 0, 100);

		return match($action) {
			// Une vente déjà affichée a été lue avant l'écriture qui la signale : la liste l'a déjà.
			'write' => $shown ? NULL : self::getEntryWritten($cSaleRead, $ids, $saleId),
			'cancel' => $shown ? self::getEntryCancelled($cSaleRead, $ids, $saleId) : NULL,
		};

	}

	private static function getEntryWritten(\Collection $cSaleRead, array $ids, int $saleId): ?array {

		$position = array_search($saleId, $ids, TRUE);

		if($position === FALSE) {
			return NULL;
		}

		return [
			'eSale' => $cSaleRead->findById($saleId),
			'previous' => ($position > 0) ? $ids[$position - 1] : NULL,
			'next' => ($position < count($ids) - 1) ? $ids[$position + 1] : NULL,
			'removed' => ($cSaleRead->count() > 100) ? $cSaleRead->last()['id'] : NULL,
			'eSaleRemoved' => ($cSaleRead->count() > 100) ? $cSaleRead->last() : new Sale(),
		];

	}

	private static function getEntryCancelled(\Collection $cSaleRead, array $ids, int $saleId): array {

		$full = (count($ids) === 100);

		return [
			'eSale' => $full ? $cSaleRead->findById($ids[99]) : new Sale(),
			'previous' => $full ? $ids[98] : NULL,
			'next' => NULL,
			'removed' => $saleId,
			'eSaleRemoved' => new Sale(),
		];

	}

	/**
	 * Les cinq prochains jours de vente, complétés par les plus récents des jours passés quand il en
	 * manque. Chaque jour porte `past`, qui dit de quel côté d'aujourd'hui il tombe.
	 */
	public static function getNextByStructure(\structure\Structure $eStructure, ?string $type = NULL): array {

		$getSales = fn(string $sign, int $sort, int $number, bool $past) => Sale::model()
			->select([
				'deliveredAt',
				'turnover' => new \Sql('SUM(priceExcludingVat)', 'float')
			])
			->whereStructure($eStructure)
			->whereType($type, if: $type !== NULL)
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::PREPARED, Sale::SELLING, Sale::DELIVERED])
			->whereDeliveredAt($sign, \Clock::date())
			// La souscription d'un abonnement sort du chiffre du jour : chaque livraison le compte dans sa vente
			->whereProfile('IN', [Sale::MARKET, Sale::SALE, Sale::PASS])
			->wherePass(NULL)
			->group('deliveredAt')
			->sort(['deliveredAt' => $sort])
			->getCollection(0, $number)
			->map(fn(Sale $eSale) => $eSale['past'] = $past)
			->getArrayCopy();

		$sales = $getSales('>=', SORT_ASC, 5, FALSE);

		if(count($sales) < 5) {

			$oldSales = $getSales('<', SORT_DESC, 5 - count($sales), TRUE);

			if($oldSales) {
				$sales = array_merge($sales, $oldSales);
			}

		}

		return $sales;

	}

	public static function getByStructureForLabel(\structure\Structure $eStructure): \Collection {

		return Sale::model()
			->select(Sale::getSelection())
			->whereStructure($eStructure)
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::PREPARED])
			->whereType(Customer::PRO)
			->sort(new \Sql('FIELD(preparationStatus, "'.Sale::CONFIRMED.'", "'.Sale::PREPARED.'") DESC, deliveredAt ASC, id ASC'))
			->getCollection();

	}

	public static function getByDeliveredDay(\structure\Structure $eStructure, string $date, ?string $type = NULL): \Collection {

		if($type !== NULL) {
			Sale::model()->whereType($type);
		}

		return Sale::model()
			->select(Sale::getSelection())
			->whereStructure($eStructure)
			->whereDeliveredAt($date)
			// Les ventes du chiffre du jour (`getNextByStructure()`), qui ouvre cette page : un marché encore ouvert en caisse
			// en fait partie, avec ce qu'il a déjà vendu
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::PREPARED, Sale::SELLING, Sale::DELIVERED])
			->whereProfile('IN', [Sale::MARKET, Sale::SALE, Sale::PASS])
			->wherePass(NULL)
			->getCollection(NULL, NULL, 'id');

	}

	public static function getByDate(
		\shop\Shop $eShop,
		\shop\Date $eDate,
		\structure\Structure $eStructure,
		string $sort,
		int $page,
		int $number
	): \Collection {

		$groupBy = [];
		$indexBy = [];

		if($eDate['deliveryDate'] === NULL) {
			$groupBy[] = 'date';
			$indexBy[] = 'createdDate';
		}

		if(
			$sort === 'point' and
			$eDate->acceptSearchPoints()
		) {
			$groupBy[] = 'point';
			$indexBy[] = 'shopPoint';
		}

		if($eShop->isShared()) {
			$groupBy[] = 'customer';
			$indexBy[] = 'sharedCustomer';
		}

		$indexBy[] = 'id';

		if($eDate['deliveryDate'] === NULL) {
			Sale::model()->sort(['m1.createdAt' => SORT_DESC, 'm1.id' => SORT_DESC]);
		}

		$cxSale = Sale::model()
			->join(Customer::model(), 'm1.customer = m2.id')
			->select([
				'shopPoint' => \shop\PointElement::getSelection(),
				'sharedCustomer' => CustomerElement::getSelection(),
				'createdDate' => new \Sql('DATE(m1.createdAt)')
			] + \selling\Sale::getSelection())
			->whereProfile(Sale::SALE)
			->whereShopDate($eDate)
			->where('m1.structure', $eStructure, if: $eStructure->notEmpty())
			->getCollection($page * $number, $number, $indexBy);

		$eDate['groupBy'] = $groupBy;

		$sort = $eShop->isShared() ? 'sharedCustomer' : 'customer';

		$cxSale->sort(function(Sale $e1, Sale $e2) use ($sort) {

			if($e1[$sort]->empty()) {
				return -1;
			} else if($e2[$sort]->empty()) {
				return 1;
			}

			return \L::getCollator()->compare(
				$e1[$sort]->getName(),
				$e2[$sort]->getName()
			);

		}, depth: $cxSale->getDepth());

		return $cxSale;

	}

	public static function countByDate(
		\shop\Date $eDate,
		\structure\Structure $eStructure
	): int {

		return Sale::model()
			->whereShopDate($eDate)
			->whereProfile(Sale::SALE)
			->whereStructure($eStructure, if: $eStructure->notEmpty())
			->count();

	}

	public static function getSalesByCustomer(Customer $eCustomer): \Collection {

		Sale::model()
			->select(['cPayment' => \payment\PaymentTransactionLib::delegateBySale()])
			->whereProfile('IN', [Sale::SALE, Sale::MARKET, Sale::SALE_MARKET]);

		return self::getByCustomer($eCustomer);

	}

	public static function getPurchasesByCustomer(Customer $eCustomer): \Collection {

		Sale::model()
			->whereProfile(Sale::PURCHASE);

		return self::getByCustomer($eCustomer);

	}

	protected static function getByCustomer(Customer $eCustomer): \Collection {

		return Sale::model()
			->select(Sale::getSelection())
			->select([
				'ccPdf' => Pdf::model()
					->select(Pdf::getSelection())
					->sort(['version' => SORT_DESC])
					->delegateCollection('sale', ['type', NULL])
			])
			->whereCustomer($eCustomer)
			->sort(new \Sql('FIELD(preparationStatus, "'.Sale::DRAFT.'", "'.Sale::CONFIRMED.'", "'.Sale::PREPARED.'", "other") DESC, id DESC'))
			->getCollection();

	}

	public static function getByInvoice(Invoice $eInvoice): \Collection {

		return Sale::model()
			->select(Sale::getSelection())
			->whereInvoice($eInvoice)
			->sort(['deliveredAt' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les ventes qu'une facture peut reprendre. Une souscription d'abonnement ne se facture que par `\pass\PassLib`,
	 * à son règlement (`$pass`, origine `pass` du `build()` de la facture) : aucune autre voie ne la reprend.
	 * Une vente déjà en comptabilité en fait partie, à facturer seule (`Invoice::sales.accounted`).
	 */
	public static function getAcceptedForInvoice(Customer $eCustomer, array $ids, bool $pass = FALSE): \Collection {

		$cSale = Sale::model()
			->select(SaleElement::getSelection())
			->select([
				'cPayment' => \payment\PaymentTransactionLib::delegateBySale()
			])
			->whereCustomer($eCustomer)
			->whereId('IN', $ids)
			->whereItems('>', 0)
			->whereInvoice(NULL)
			->whereProfile(Sale::SALE)
			->wherePass(NULL, if: $pass === FALSE)
			->whereImported(FALSE)
			// Le trop-perçu choisi sur la vente serait écrit sur sa facture, qui ne le connaît pas (`Sale::acceptGenerateCommonInvoice()`)
			// Le trop-perçu choisi sur la vente serait écrit sur sa facture, qui ne le connaît pas (`Sale::acceptGenerateCommonInvoice()`)
			->whereOverpaidAllocation(NULL)
			// Livrée, ou payée en entier avant sa livraison (`Sale::acceptGenerateInvoice()`)
			->or(
				fn() => $this->wherePreparationStatus('IN', SellingSetting::SALE_INVOICE_STATUS),
				fn() => $this
					->wherePreparationStatus('IN', SellingSetting::SALE_INVOICE_PAID_STATUS)
					->wherePaymentStatus(Sale::PAID)
			)
			->sort(['id' => SORT_ASC])
			->getCollection();

		self::fillItems($cSale);

		return $cSale;

	}

	public static function fillForInvoice(Invoice $eInvoice): void {

		// Le PDF dit le déjà réglé et le net à payer de son Factur-X, qui se construit juste après lui dans
		// `InvoiceLib::generate()` sur le même état de paiement
		$eInvoice['paymentAmounts'] = \invoicing\UblBuilderLib::getPaymentAmounts($eInvoice);

		$eInvoice['cSale'] = Sale::model()
			->select(Sale::getSelection())
			->select([
				'ccPdf' => Pdf::model()
					->select(Pdf::getSelection())
					->sort(['version' => SORT_DESC])
					->delegateCollection('sale', ['type', NULL])
			])
			->whereId('IN', match($eInvoice['profile']) {
				Invoice::FINAL => $eInvoice['sales'],
				Invoice::DEPOSIT => [$eInvoice['depositSale']['id']]
			})
			->getCollection();

		switch($eInvoice['profile']) {

			case Invoice::FINAL :

				$eInvoice['cInvoiceDeposit'] = \selling\InvoiceLib::getDepositsByInvoice($eInvoice);
				$eInvoice['cInvoiceCorrected'] = \selling\InvoiceLib::getCorrectedForPdf($eInvoice);

				self::fillItems($eInvoice['cSale']);

				// La finale d'une souscription désigne les produits de l'abonnement, que sa vente ne porte pas, et l'avoir de
				// ses livraisons ceux qu'il retire
				if($eInvoice->isPassFinal()) {
					$eInvoice['passContent'] = \pass\PassLib::getInvoiceContent($eInvoice['cSale']->first());
				} else if($eInvoice->isPassCreditNote()) {
					$eInvoice['passContent'] = \pass\PassLib::getCreditNoteContent($eInvoice['cSale']->first());
				}

				break;

			case Invoice::DEPOSIT :

				Sale::model()
					->select(Sale::getSelection())
					->select([
						'ccPdf' => Pdf::model()
							->select(Pdf::getSelection())
							->sort(['version' => SORT_DESC])
							->delegateCollection('sale', ['type', NULL])
					])
					->get($eInvoice['depositSale']);

				// L'avoir d'acompte cite la facture d'acompte qu'il corrige
				if($eInvoice['creditNoteOf']->notEmpty()) {

					// Celui d'un acompte d'abonnement désigne aussi l'acompte annulé, par la date et le moyen de son règlement
					if($eInvoice['depositSale']->isPassSubscription()) {
						Invoice::model()->select(['depositPayment' => ['paidAt', 'methodName']]);
					}

					Invoice::model()
						->select(['number', 'date'])
						->get($eInvoice['creditNoteOf']);

				}

				// L'acompte d'une souscription désigne la commande qu'il paie, produit par produit, et son avoir la même
				// commande, sa vente restant celle de l'acompte
				if($eInvoice['depositSale']->isPassSubscription()) {
					$eInvoice['passContent'] = \pass\PassLib::getInvoiceContent($eInvoice['depositSale']);
				}

				break;

		}

	}

	public static function existsWithoutInvoice(array $ids): bool {

		return Sale::model()
			->whereId('IN', $ids)
			->whereInvoice(NULL)
			->exists();

	}

	public static function getForInvoiceByCustomer(Customer $eCustomer, \Collection $cSaleSelected, int $since): \Collection {

		if($cSaleSelected->notEmpty()) {

			// Une vente déjà en comptabilité se facture seule (`Invoice::sales.accounted`)
			if($cSaleSelected->contains(fn(Sale $eSale) => $eSale->isAccounted())) {
				return new \Collection();
			}

			Sale::model()
				->whereId('NOT IN', $cSaleSelected)
				->whereDeliveredAt('LIKE', substr($cSaleSelected->first()['deliveredAt'], 0, 7).'%')
				->whereAccountingHash(NULL)
				->where('NOT '.new \payment\PaymentModel()
					->whereSale(new \Sql('m1.id'))
					->whereAccountingHash('!=', NULL)
					->existsSql());

		} else {

			Sale::model()
				->whereDeliveredAt('>', new \Sql('CURDATE() - INTERVAL '.$since.' DAY'));

		}

		return Sale::model()
			->select(Sale::getSelection())
			->select([
				'ccPdf' => Pdf::model()
					->select(Pdf::getSelection())
					->sort(['version' => SORT_DESC])
					->delegateCollection('sale', ['type', NULL]),
			])
			->option('count')
			->whereInvoice(NULL)
			->whereProfile(Sale::SALE)
			->whereImported(FALSE)
			->whereOverpaidAllocation(NULL)
			->whereItems('>', 0)
			// Livrée, ou payée en entier avant sa livraison (`Sale::acceptGenerateInvoice()`)
			->or(
				fn() => $this->wherePreparationStatus('IN', SellingSetting::SALE_INVOICE_STATUS),
				fn() => $this
					->wherePreparationStatus('IN', SellingSetting::SALE_INVOICE_PAID_STATUS)
					->wherePaymentStatus(Sale::PAID)
			)
			->where('m1.customer', $eCustomer)
			->sort([
				'deliveredAt' => SORT_DESC,
				'document' => SORT_DESC
			])
			->getCollection();

	}

	public static function countTransferForMonthlyInvoice(\structure\Structure $eStructure, string $month): int {

		$ePaymentMethod = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER);

		return Sale::model()
			->join(\payment\Payment::model(), 'm1.id = m2.sale')
			->option('index-force', ['structure', 'deliveredAt'])
			->where('m2.method', $ePaymentMethod)
			->where('m1.structure', $eStructure)
			->whereProfile(Sale::SALE)
			->wherePreparationStatus(Sale::DELIVERED)
			->whereDeliveredAt('LIKE', $month.'%')
			->where('m1.invoice', NULL)
			->or(
				fn() => $this->where('m1.paymentStatus', Sale::NOT_PAID),
				fn() => $this->where('m1.paymentStatus', Sale::FAILED),
				fn() => $this->where('m1.paymentStatus', NULL)
			)
			->getValue(new \Sql('COUNT(*)'));

	}

	public static function getForMonthlyInvoice(\structure\Structure $eStructure, string $month, ?string $type): \Collection {

		if($type !== NULL and ctype_digit($type)) {
			$eCustomerGroup = CustomerGroupLib::getById($type);
		} else {
			$eCustomerGroup = new CustomerGroup();
		}

		$mSale = Sale::model();

		self::applyInvoiceable($mSale, $eStructure, []);

		$mSale
			->whereCustomer('IN', fn() => CustomerLib::getByGroup($eCustomerGroup), if: $eCustomerGroup->notEmpty())
			->where('m1.type = '.Sale::model()->format($type), if: in_array($type, [Customer::PRIVATE, Customer::PRO]))
			->whereDeliveredAt('LIKE', $month.'%')
			->group(['m1.customer', 'taxes', 'hasVat', 'profile']);

		if($type === \payment\MethodLib::TRANSFER) {
			$eMethodTransfer = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER);
			$mSale
				->join(\payment\Payment::model(), 'm1.id = m3.sale')
				->where('m3.method = '.$eMethodTransfer['id']);
		}

		return $mSale
			->getCollection()
			->sort(['m1.customer' => ['name']]);

	}

	public static function getForInvoiceBySales(\structure\Structure $eStructure, array $sales): \Collection {

		if($sales === []) {
			return new \Collection();
		}

		// Une facture ne mêle pas deux mois de livraison (`Invoice::sales.month`), et la liste peut en couvrir plusieurs.
		$month = new \Sql('SUBSTRING(m1.deliveredAt, 1, 7)');

		$mSale = Sale::model();

		self::applyInvoiceable($mSale, $eStructure, ['month' => $month]);

		return $mSale
			->where('m1.id', 'IN', $sales)
			->group(['m1.customer', 'taxes', 'hasVat', 'profile', $month])
			->getCollection()
			->sort(['month' => SORT_ASC, 'm1.customer' => ['name']]);

	}

	private static function applyInvoiceable(SaleModel $mSale, \structure\Structure $eStructure, array $properties): void {

		$mSale
			->select([
				'customer' => CustomerElement::getSelection(),
				'hasVat', 'taxes', 'profile',
				'priceExcludingVat' => new \Sql('SUM(priceExcludingVat)', 'float'),
				'priceIncludingVat' => new \Sql('SUM(priceIncludingVat)', 'float'),
				'number' => new \Sql('COUNT(*)'),
				'list' => new \Sql('GROUP_CONCAT(m1.id ORDER BY m1.id SEPARATOR ",")')
			] + $properties)
			->join(Customer::model(), 'm1.customer = m2.id')
			->where('m2.destination IS NULL OR m2.destination = '.Customer::model()->format(Customer::INDIVIDUAL))
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.invoice',NULL)
			->where('m1.accountingHash', NULL)
			->whereProfile(Sale::SALE)
			// Une souscription d'abonnement ne se facture que par `\pass\PassLib` (`getAcceptedForInvoice()`)
			->where('m1.pass', NULL)
			->whereImported(FALSE)
			->wherePreparationStatus(Sale::DELIVERED)
			->or(
				fn() => $this->wherePaymentStatus(Sale::NOT_PAID),
				fn() => $this->wherePaymentStatus(Sale::FAILED),
				fn() => $this->wherePaymentStatus(NULL)
			);

	}

	public static function getByCustomers(\Collection $cCustomer, ?int $limit = NULL, int $offset = 0): \Collection {

		if($cCustomer->empty()) {
			return new \Collection();
		}

		$cSale = self::applyCustomerHistory(Sale::model())
			->select(Sale::getSelection())
			->whereCustomer('IN', $cCustomer)
			->sort([
				'id' => SORT_DESC
			])
			->getCollection($offset, $limit);

		// Les commandes d'un client se lisent ici pour l'espace client comme pour « Toutes mes commandes », et toutes deux
		// nomment une cotisation d'AMAP pour ce qu'elle est, disent d'une souscription l'état de son abonnement et d'une
		// place de formation payée qu'elle est payée.
		\amap\MembershipLib::fillBySales($cSale);
		\pass\PassLib::fillStatusBySales($cSale);
		\payment\DateEnrollmentSaleLib::fillBySales($cSale);

		return $cSale;

	}

	/**
	 * Les commandes confirmées d'un client qui restent à livrer, de la plus proche à la plus lointaine, avec leurs
	 * articles. Une vente de marché se vend au marché même, elle n'est jamais à venir.
	 */
	public static function getUpcomingByCustomers(\Collection $cCustomer): \Collection {

		if($cCustomer->empty()) {
			return new \Collection();
		}

		$cSale = Sale::model()
			->select(Sale::getSelection())
			->whereCustomer('IN', $cCustomer)
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::PREPARED])
			->whereProfile(Sale::SALE)
			->whereDeliveredAt('>=', \Clock::date())
			->sort([
				'deliveredAt' => SORT_ASC,
				'id' => SORT_ASC
			])
			->getCollection();

		$ccItem = ItemLib::getBySales($cSale, public: TRUE, index: ['sale', NULL]);

		foreach($cSale as $eSale) {
			$eSale['cItem'] = $ccItem[$eSale['id']] ?? new \Collection();
		}

		return $cSale;

	}

	/**
	 * Le nombre de commandes d'un client, par structure, sur les états que `getByCustomers()` lit.
	 */
	public static function countByCustomers(\Collection $cCustomer): array {

		if($cCustomer->empty()) {
			return [];
		}

		return self::applyCustomerHistory(Sale::model())
			->select([
				'structure',
				'count' => new \Sql('COUNT(*)', 'int')
			])
			->whereCustomer('IN', $cCustomer)
			->group('structure')
			->getCollection()
			->getColumn('count', 'structure');

	}

	/**
	 * La date de la dernière commande de l'historique chez chaque structure, indexée par structure.
	 */
	public static function getLastByCustomers(\Collection $cCustomer): array {

		if($cCustomer->empty()) {
			return [];
		}

		return self::applyCustomerHistory(Sale::model())
			->select([
				'structure',
				'last' => new \Sql('MAX(createdAt)')
			])
			->whereCustomer('IN', $cCustomer)
			->group('structure')
			->getCollection()
			->getColumn('last', 'structure');

	}

	/**
	 * Les commandes qu'un client retrouve dans son historique, que la liste et son décompte lisent toutes deux.
	 */
	private static function applyCustomerHistory(SaleModel $mSale): SaleModel {

		return $mSale
			->wherePreparationStatus('IN', [Sale::CONFIRMED, Sale::PREPARED, Sale::DELIVERED, Sale::CANCELED])
			->whereProfile('IN', [Sale::MARKET, Sale::SALE, Sale::PASS]);

	}

	/**
	 * Une page des ventes des producteurs sous une commande collective, pour celle qui tient la boutique, avec leur
	 * nombre (`sharedSale/{id}/salesList`). Les ventes appartiennent aux participants, présents ou partis : la
	 * commande les borne, lue sous le jeton de celle qui la tient.
	 *
	 * @return array{int, \Collection}
	 */
	public static function getPageBySharedParent(Sale $eSaleShared, ?string $preparationStatus, int $position, int $number): array {

		return self::getPage(fn() => new SaleModel()
			->whereProfile(Sale::SALE)
			->whereSharedParent($eSaleShared)
			->wherePreparationStatus($preparationStatus, if: $preparationStatus !== NULL), $position, $number);

	}

	/**
	 * Comme `getPageBySharedParent()`, pour les ventes d'une date de boutique (`shopDate/{id}/salesList`), bornées par
	 * la date, que l'appelant a refusée à qui ne tient pas la boutique.
	 *
	 * @return array{int, \Collection}
	 */
	public static function getPageByShopDate(\shop\Date $eDate, ?string $preparationStatus, int $position, int $number): array {

		return self::getPage(fn() => self::getModelByShopDate($eDate, $preparationStatus), $position, $number);

	}

	/**
	 * Les ventes d'une date de boutique, que lisent ses deux pages d'API, celle des ventes et celle de leurs articles.
	 */
	public static function getModelByShopDate(\shop\Date $eDate, ?string $preparationStatus): SaleModel {

		return new SaleModel()
			->whereProfile(Sale::SALE)
			->whereShopDate($eDate)
			->wherePreparationStatus($preparationStatus, if: $preparationStatus !== NULL);

	}

	/**
	 * Le nombre des ventes et la page demandée, triée par identifiant. `$mSale` rend une requête neuve à chaque appel,
	 * le compte consommant celle qu'il lit.
	 *
	 * @return array{int, \Collection}
	 */
	private static function getPage(\Closure $mSale, int $position, int $number): array {

		return [
			$mSale()->count(),
			$mSale()
				->select(Sale::getSelection())
				->sort(['id' => SORT_ASC])
				->getCollection($position, $number)
		];

	}

	public static function getByParent(Sale $eSale, bool $indexByStatus = TRUE): \Collection {

		if($eSale->isMarket() === FALSE) {
			return new \Collection();
		}

		// Une correction du poste de caisse scelle son avoir puis la vente neuve dans la même seconde, et la chaîne du poste
		// fait recevoir l'avoir le premier : l'id départage ce que la seconde ne sépare pas
		$ccSale = Sale::model()
			->select(Sale::getSelection() + [
				'createdBy' => ['firstName', 'lastName', 'vignette'],
				'cPayment' => \payment\PaymentTransactionLib::delegateBySale()
			])
			->whereStructure($eSale['structure'])
			->whereMarketParent($eSale)
			->sort(new \Sql('FIELD(preparationStatus, "'.Sale::DRAFT.'", "'.Sale::CONFIRMED.'", "'.Sale::CANCELED.'") ASC, createdAt DESC, id DESC'))
			->getCollection(NULL, NULL, $indexByStatus ? ['preparationStatus', NULL] : NULL);

		if($ccSale->empty()) {
			return $ccSale;
		}

		if($indexByStatus) {
			$ccSale[Sale::DRAFT] ??= new \Collection();
			$ccSale[Sale::DELIVERED] ??= new \Collection();
			$ccSale[Sale::CANCELED] ??= new \Collection();
		}

		MarketLib::applyCorrectPair($indexByStatus ? $ccSale->linearize() : $ccSale);

		return $ccSale;

	}

	public static function getForSale(Sale $eSale, bool $excludeComposition = FALSE): \Collection {

		$eSale->expects(['structure', 'type', 'profile']);

		return \product\Product::model()
			->select(\product\Product::getSelection())
			->whereStructure($eSale['structure'])
			->where($eSale['type'], TRUE, if: $eSale['profile'] !== Sale::PURCHASE)
			->whereStatus(\product\Product::ACTIVE)
			->whereVariants(0)
			->whereProfile('NOT IN', \product\Product::COMPOSED, if: $excludeComposition)
			->sort(['name' => SORT_ASC])
			->getCollection(NULL, NULL, 'id');

	}

	/**
	 * `$eUser` signe l'historique et le premier état de la vente à la place du compte connecté, quand il n'est pas
	 * vide. `createdBy` se pose chez l'appelant, comme toute autre propriété de la vente.
	 */
	/**
	 * `$eMethod` est le mode de règlement choisi à la création (« Nouvelle vente »). Sans lui, une vente hors boutique
	 * prend celui de la fiche du client.
	 */
	public static function create(Sale $e, \user\User $eUser = new \user\User(), \payment\Method $eMethod = new \payment\Method()): void {

		$e->expects([
			'structure' => ['type'],
			'profile',
			'type', 'taxes', 'hasVat',
			'customer',
		]);

		if($eUser->notEmpty()) {
			$e['statusBy'] = $eUser;
		}

		Sale::model()->beginTransaction();

		// Nouvelle composition de produit
		if($e->isComposition()) {

			$e->expects(['compositionOf']);

			$e['preparationStatus'] = Sale::COMPOSITION;

		}

		if($e->isMarket()) {
			$e['marketSales'] = 0;
			$e['preparationStatus'] ??= Sale::CONFIRMED;
		} else if($e->isMarketSale()) {
			$e['preparationStatus'] ??= Sale::DRAFT;
		} else {
			$e['preparationStatus'] ??= Sale::CONFIRMED;
		}

		if($e['preparationStatus'] === Sale::BASKET) {
			$e['expiresAt'] = new \Sql('NOW() + INTERVAL 1 HOUR');
		}

		$e['document'] = ConfigurationLib::getNextDocumentSales($e['structure']);

		$e['shipping'] ??= NULL;

		try {

			parent::create($e);

		} catch(\DuplicateException $e) {

			switch($e->getInfo()['duplicate']) {

				case ['compositionOf', 'deliveredAt'] :
					Sale::fail('deliveredAt.composition');
					break;

				// Le même envoi d'un appareil est arrivé deux fois au même instant : ce n'est pas une erreur,
				// MarketLib::createFromMarket() relit et rend la vente de l'autre envoi
				case ['marketDevice', 'marketSequence'] :
					break;

			}

			Sale::model()->rollBack();

			return;

		}

		HistoryLib::createByElement($e, 'sale-created', eUser: $eUser);

		if($e->isComposition() === FALSE) {
			HistoryLib::createByElement($e, 'sale-'.$e['preparationStatus'], eUser: $eUser);
		}

		// Une vente née confirmée sur une boutique est une commande reçue, sans passage d'état pour le dire
		\shop\SaleLib::emitByCreation($e);

		if(
			($e->isSale() or $e->isMarket()) and
			$e['structure']->conf(\structure\Feature::class)['hasSales'] === FALSE
		) {

			\structure\FeatureLib::updateFeature($e['structure'], 'hasSales', TRUE);

		}

		if(
			$e->isMarket() and
			$e['structure']->conf(\structure\Feature::class)['hasMarket'] === FALSE
		) {

			\structure\FeatureLib::updateFeature($e['structure'], 'hasMarket', TRUE);

		}

		if(
			$e->isPurchase() and
			$e['structure']->conf(\structure\Feature::class)['hasPurchases'] === FALSE
		) {

			\structure\FeatureLib::updateFeature($e['structure'], 'hasPurchases', TRUE);

		}

		if($e['shipping'] !== NULL) {
			self::updateShipping($e);
		}

		// Une composition créée entre deux autres s'arrête la veille de la suivante : sa période se fixe avant ses
		// produits, dont l'ajout réécrit les paniers vendus sur elle (`recalculateComposition()`)
		if($e->isComposition()) {
			self::reorderComposition($e);
		}

		// Ajouter des produits
		if(($e['cItemCreate'] ?? new \Collection())->notEmpty()) {
			\selling\ItemLib::createCollection($e, $e['cItemCreate']);
		}

		if($e->isSale()) {

			$e->expects(['shop']);

			if(
				$eMethod->empty() and
				$e['shop']->empty()
			) {
				$eMethod = \payment\MethodLib::getDefaultForCustomer($e['customer']);
			}

			if($eMethod->notEmpty()) {

				$ePayment = new \payment\Payment([
					'status' => Sale::NOT_PAID,
					'method' => $eMethod
				]);

				\payment\PaymentTransactionLib::createForTransaction($e, $ePayment);

			}

		}

		Sale::model()->commit();

	}

	public static function fillVat(Sale $e): void {

		$e->expects([
			'customer',
		]);

		if($e->isShared()) {
			$e['hasVat'] = FALSE;
		} else {

			if($e['structure']->conf()['hasVat']) {

				if($e['customer']->empty()) {
					$e['hasVat'] = TRUE;
				} else {

					$e['customer']->expects(['vatApplication']);

					$e['vatApplication'] = $e['customer']['vatApplication'];
					$e['hasVat'] = in_array($e['vatApplication'], [Sale::INTRACOM, Sale::EXTRACOM]) === FALSE;

				}

			} else {
				$e['hasVat'] = FALSE;
			}

		}

	}

	/**
	 * Modifie ou supprime une composition existante. Un panier d'une vente facturée garde le contenu que sa
	 * facture porte : la composition ne réécrit que les paniers des ventes qui ne le sont pas. `$from` borne les paniers
	 * réécrits à ceux livrés à partir de cette date (`recalculateCompositionLeft()`).
	 */
	public static function recalculateComposition(Sale $e, \Collection $cItemCopy, ?string $from = NULL): void {

		$e->expects(['deliveredAt', 'compositionEndAt']);

		$eProductComposition = $e['compositionOf'];

		$cItemComposition = Item::model()
			->select(ItemElement::getSelection() + ['sale' => ['invoice']])
			->whereStructure($e['structure'])
			->whereProduct($eProductComposition)
			->whereDeliveredAt('>=', $e['deliveredAt'])
			->whereDeliveredAt('>=', $from, if: $from !== NULL)
			->whereDeliveredAt('<=', $e['compositionEndAt'], if: $e['compositionEndAt'] !== NULL)
			->getCollection()
			->find(fn(Item $eItem) => $eItem['sale']['invoice']->empty());

		if($cItemComposition->empty()) {
			return;
		}

		// Un panier commandé avant cette composition est encore rattaché à la précédente
		Item::model()
			->whereId('IN', $cItemComposition)
			->update([
				'composition' => $e
			]);

		// Un panier personnalisé dans sa vente garde ses ingrédients (`ItemLib::deleteIngredient()`), et retrouve
		// cette composition s'il y revient (`ItemLib::uncustomize()`)
		$cItemComposition = $cItemComposition->find(fn(Item $eItem) => $eItem['customized'] === FALSE);

		if($cItemComposition->empty()) {
			return;
		}

		Item::model()
			->whereSale('IN', $cItemComposition->getColumn('sale'))
			->whereIngredientOf('IN', $cItemComposition)
			->delete();

		$cItemIngredient = new \Collection();

		foreach($cItemComposition as $eItemComposition) {
			ItemLib::buildIngredients($cItemIngredient, $eItemComposition, $cItemCopy);
		}

		Item::model()->insert($cItemIngredient);


	}

	/**
	 * Chaque composition du panier s'arrête la veille de la suivante. `$e` reçoit la fin de sa propre période, que
	 * `recalculateComposition()` lit pour borner les paniers qu'elle réécrit.
	 */
	public static function reorderComposition(Sale $e): void {

		$cSale = Sale::model()
			->select('id', 'compositionEndAt', 'deliveredAt')
			->whereCompositionOf($e['compositionOf'])
			->where('compositionEndAt IS NULL OR compositionEndAt >= CURDATE() - INTERVAL '.(SellingSetting::COMPOSITION_LOCKED + 1).' DAY')
			->sort(new \Sql('deliveredAt ASC'))
			->getCollection();

		foreach($cSale as $offset => $eSale) {

			$eSaleNext = $cSale[$offset + 1] ?? new Sale();

			$eSale['compositionEndAt'] = $eSaleNext->empty() ?
				NULL :
				date('Y-m-d', strtotime($eSaleNext['deliveredAt'].' - 1 day'));

			Sale::model()
				->select(['compositionEndAt'])
				->update($eSale);

			if($eSale->is($e)) {
				$e['compositionEndAt'] = $eSale['compositionEndAt'];
			}

		}

	}

	/** Les lignes d'une vente hors ingrédients : pour une composition, ce que `recalculateComposition()` recopie dans les paniers de sa période. */
	private static function getCompositionItems(Sale $e): \Collection {

		return Item::model()
			->select(ItemElement::getSelection())
			->whereSale($e)
			->whereIngredientOf(NULL)
			->sort([
				'id' => SORT_ASC
			])
			->getCollection();

	}

	/**
	 * Les paniers qu'une composition déplacée ou supprimée laisse hors de sa période (relecture du 2026-12-06) : chacun
	 * prend la composition qui vaut à sa date, comme `whereCompositionAt()` la choisit, réécrite sur toute sa période.
	 * Un panier qu'aucune ne couvre redevient un panier vendu avant la première composition, sans composition ni
	 * ingrédient (`ItemLib::build()`), sauf personnalisé : il garde alors ses ingrédients et son lien, que sa page lit.
	 * Un panier facturé garde ce que porte sa facture et le lien qu'en lit le PDF, comme dans `recalculateComposition()`.
	 * `$from` ne rattache que les paniers livrés à partir de cette date, et ne réécrit qu'à partir d'elle la composition
	 * qui les couvre (reprise de `migration/2026-12-06-paniers-compositions-supprimees.md`,
	 * retour du 2026-12-06).
	 */
	public static function recalculateCompositionLeft(Sale $e, ?string $from = NULL): void {

		$e->expects(['structure', 'compositionOf']);

		// Relue : une composition supprimée n'a plus de période, et tous ses paniers sont à rattacher
		$eSalePeriod = Sale::model()
			->select(['deliveredAt', 'compositionEndAt'])
			->whereId($e)
			->get();

		$cItemLeft = Item::model()
			->select(['id', 'deliveredAt', 'customized', 'sale' => ['invoice']])
			->whereStructure($e['structure'])
			->whereProduct($e['compositionOf'])
			->whereComposition($e)
			->whereDeliveredAt('>=', $from, if: $from !== NULL)
			->or(
				fn() => $this->whereDeliveredAt('<', $eSalePeriod['deliveredAt']),
				fn() => $this->whereDeliveredAt('>', $eSalePeriod['compositionEndAt'] ?? '9999-12-31'),
				if: $eSalePeriod->notEmpty()
			)
			->getCollection()
			->find(fn(Item $eItem) => $eItem['sale']['invoice']->empty());

		if($cItemLeft->empty()) {
			return;
		}

		$cSale = Sale::model()
			->select(['id', 'structure', 'compositionOf', 'deliveredAt', 'compositionEndAt'])
			->whereCompositionOf($e['compositionOf'])
			->whereId('!=', $e)
			->whereDeliveredAt('<=', max($cItemLeft->getColumn('deliveredAt')))
			->sort(['deliveredAt' => SORT_DESC])
			->getCollection(index: 'id');

		$cSaleCovering = new \Collection();
		$cItemUncovered = new \Collection();

		foreach($cItemLeft as $eItem) {

			$eSaleCovering = $cSale->find(fn(Sale $eSale) => (
				$eSale['deliveredAt'] <= $eItem['deliveredAt'] and
				($eSale['compositionEndAt'] === NULL or $eSale['compositionEndAt'] >= $eItem['deliveredAt'])
			), limit: 1, clone: FALSE, default: new Sale());

			if($eSaleCovering->notEmpty()) {
				$cSaleCovering[$eSaleCovering['id']] = $eSaleCovering;
			} else if($eItem['customized'] === FALSE) {
				$cItemUncovered[] = $eItem;
			}

		}

		foreach($cSaleCovering as $eSaleCovering) {
			self::recalculateComposition($eSaleCovering, self::getCompositionItems($eSaleCovering), $from);
		}

		if($cItemUncovered->notEmpty()) {

			Item::model()
				->whereIngredientOf('IN', $cItemUncovered)
				->delete();

			Item::model()
				->whereId('IN', $cItemUncovered)
				->update([
					'composition' => NULL
				]);

		}

	}

	public static function buildDuplicate(Sale $eSale, array $input): Sale {

		if($eSale->acceptDuplicate() === FALSE) {
			throw new \UnsupportedException();
		}

		$eSaleNew = self::getClone($eSale);

		if($eSale->isSale() or $eSale->isMarket()) {
			$properties = ['deliveredAt', 'preparationStatus', 'source', 'catalogs', 'productsList'];
		} else if($eSale->isMarketSale()) {

			$eSale->validateMarketParentNotClosed();

			$eSaleNew['preparationStatus'] = Sale::DRAFT;

			$properties = ['deliveredAt', 'source', 'catalogs', 'productsList'];

		} else {
			throw new \UnsupportedException();
		}

		$eSaleNew->build($properties, $input, new \PropertyList('create'));

		return $eSaleNew;

	}

	/**
	 * Dupliquer une vente
	 */
	public static function duplicate(Sale $eSale): void {

		$eSale->expects(['cItemCreate']);

		self::create($eSale);

	}

	/**
	 * `$refund` construit l'avoir qu'on rembourse en le créant (`creditNote()`) : il est livré dès sa création, seul état
	 * où Stripe le rembourse (`Sale::acceptOnlineRefund()`). L'avoir d'une vente ne reprend la livraison que si la case
	 * est cochée (`creditShipping`).
	 */
	public static function buildCreditNote(Sale $eSale, array $input, bool $refund = FALSE): Sale {

		if($eSale->acceptCreditNote() === FALSE) {
			throw new \UnsupportedException();
		}

		$l = new \PropertyList('create', 'creditNote');

		$eSaleNew = self::getClone($eSale);
		$eSaleNew['source'] = 'sale-direct';

		if($refund) {

			if($eSale->isSale() === FALSE) {
				throw new \UnsupportedException();
			}

			$eSaleNew['preparationStatus'] = Sale::DELIVERED;

			$properties = ['deliveredAt', 'productsList'];

		} else if($eSale->isSale()) {
			$properties = ['deliveredAt', 'preparationStatus', 'productsList'];
		} else if($eSale->isMarketSale()) {

			$eSale->validateMarketParentNotClosed();

			$eSaleNew['preparationStatus'] = Sale::DRAFT;

			// L'avoir reçoit la remise de la vente sur les seuls articles qu'il rend (`getCreditNoteDiscountPercent()`) : reprise
			// telle quelle, elle porterait aussi sur un article vendu en échange, qui ne prend que la remise posée sur l'avoir
			$eSaleNew['discountPercent'] = 0;
			$eSaleNew['discountValue'] = 0.0;
			$eSaleNew['discountRound'] = 0.0;

			$properties = ['deliveredAt', 'productsList'];

		} else {
			throw new \UnsupportedException();
		}

		// La livraison ne se reprend que si la case est cochée : avant `build()`, dont `creditNoteEmpty` la lit
		if(
			$eSale->isSale() and
			var_filter($input['creditShipping'] ?? NULL, 'bool') === FALSE
		) {
			$eSaleNew['shipping'] = NULL;
		}

		$eSaleNew->build($properties, $input, $l);

		if($l->isBuilt('productsList')) {

			foreach($eSaleNew['cItemCreate'] as $key => $eItem) {

				if($eItem['unitPrice'] < 0.0) {
					\Fail::log('Item::unitPrice.negative', wrapper: 'unitPrice['.$key.']');
				}

				// creditNote() passe la quantité et le montant en négatif : l'un ou l'autre négatif ferait de la ligne une vente
				if($eItem['number'] < 0.0) {
					\Fail::log('Item::number.negative', wrapper: 'number['.$key.']');
				}

				if($eItem['price'] < 0.0) {
					\Fail::log('Item::price.negative', wrapper: 'price['.$key.']');
				}

			}

		}

		return $eSaleNew;

	}

	/**
	 * Créer un avoir. `$ePaymentRefund` est le règlement d'origine qu'on rembourse en créant l'avoir, porteur de la
	 * demande (`refundAmount`, `refundKey`, `refundState`, `lastCreditNote`) : l'avoir et sa demande s'écrivent alors
	 * ensemble ou pas du tout, la demande posée rendue dans `ePaymentRefund`. `creditNoteExceeded` rend ce dont les avoirs
	 * de la vente dépassent son montant, quand l'argent sorti a fait passer l'avoir au-delà du reste
	 * (`acceptCreditNoteRemaining()`), et `creditNotePrevious` si la vente en avait déjà, lus tous deux sous le verrou.
	 */
	public static function creditNote(Sale $eSale, \payment\Payment $ePaymentStripe = new \payment\Payment(), \payment\Payment $ePaymentRefund = new \payment\Payment(), \cash\Transaction $eTransaction = new \cash\Transaction()): void {

		$eSale->expects(['cItemCreate']);

		$eSale['creditNoteExceeded'] = 0.0;
		$eSale['creditNotePrevious'] = FALSE;

		Sale::model()->beginTransaction();

			// Le verrou de la vente d'origine vient en premier : ce que l'avoir juge ensuite est lu après lui
			if(
				$ePaymentRefund->notEmpty() and
				\payment\OnlineRefundLib::lockRefund($eSale['duplicateOf'], $ePaymentRefund) === FALSE
			) {
				Sale::model()->commit();
				return;
			}

			// Une vente de caisse ne prend qu'un avoir (Sale::acceptCreditNote()), et la correction du poste verrouille la même
			// origine pour poser la même question : deux avoirs envoyés ensemble ne passent pas tous les deux.
			// Le refus ferme par `commit()`, rien n'étant écrit et `rollBack()` défaisant aussi la transaction d'un appelant
			if(
				$eSale->isMarketSale() and
				self::hasCreditNoteForUpdate($eSale['duplicateOf'])
			) {
				Sale::model()->commit();
				Sale::fail('creditNote.exists');
				return;
			}

			// Un avoir ne dépasse pas ce que les avoirs non annulés laissent à couvrir sur la vente (décidé le 2026-11-24) : la
			// règle se relit sous le verrou de la vente, et un second envoi voit l'avoir du premier. Le remboursement tient déjà
			// ce verrou (`lockRefund()`), et relit la vente après lui, jamais celle lue avant la transaction. L'avoir qui
			// constate un remboursement déjà sorti va jusqu'au plus grand du reste et de l'argent sorti, relu lui aussi après le
			// verrou : deux envois partis ensemble ne constatent pas deux fois le même argent
			if($eSale->isSale()) {

				$eSaleOrigin = $ePaymentRefund->empty() ? self::getOriginForUpdate($eSale['duplicateOf'], $ePaymentStripe) : self::getById($eSale['duplicateOf']['id']);

				if($ePaymentStripe->notEmpty()) {
					$ePaymentStripe = \payment\OnlineRefundLib::getPaymentForCreditNote($eSaleOrigin, $ePaymentStripe['id']);
					$refunded = $ePaymentStripe->empty() ? 0.0 : $ePaymentStripe['owed'];
				} else {
					$refunded = self::getTransactionUncredited($eSaleOrigin, $eTransaction);
				}

				// Jugé avant `prepareCreditNote()`, qui inverse les signes que le calcul inverse lui-même
				if(self::acceptCreditNoteRemaining($eSale, $eSaleOrigin, $refunded) === FALSE) {
					Sale::model()->commit();
					return;
				}

			}

			self::prepareCreditNote($eSale, $eSale['cItemCreate']);

			if(self::acceptCreditNoteItems($eSale, $eSale['cItemCreate']) === FALSE) {
				Sale::model()->commit();
				return;
			}

			// L'avoir remboursé ne doit porter que la demande : `claim()` refuse un avoir qui a déjà un règlement
			if(
				$ePaymentRefund->notEmpty() and
				$eSale['customer']->notEmpty()
			) {
				$eSale['customer'] = clone $eSale['customer'];
				$eSale['customer']['defaultPaymentMethod'] = new \payment\Method();
			}

			self::create($eSale);

			// Un avoir rend ce qui a été vendu : un panier personnalisé y garde son contenu (décidé le 2026-12-05)
			if($eSale->isSale()) {
				ItemLib::copyCustomizedIngredients($eSale);
			}

			// La facture de la vente d'origine garde la trace de l'avoir, lue dans la transaction qui le crée
			$eInvoiceOrigin = Sale::model()
				->select(['invoice' => ['structure']])
				->whereId($eSale['duplicateOf'])
				->get()['invoice'];

			if($eInvoiceOrigin->notEmpty()) {
				HistoryLib::createByElement($eInvoiceOrigin, 'invoice-credit-note-created', eSaleLinked: $eSale);
			}

			if($ePaymentRefund->notEmpty()) {
				self::claimRefund($eSale, $ePaymentRefund);
			}

			if($eSale->isMarketSale()) {
				\payment\PaymentMarketLib::creditWallet($eSale);
				\payment\PaymentMarketLib::fillMethod($eSale);
			}

			if(
				$eSale->isSale() and
				$ePaymentStripe->notEmpty() and
				$ePaymentStripe['source'] === \payment\Payment::SALE
			) {
				\payment\OnlineRefundLib::createRefunded($eSale, $ePaymentStripe);
			}

		Sale::model()->commit();

		ExternalRegisterLib::synchronizeSales($eSale['structure'], [$eSale['duplicateOf']['id']]);

		self::notify('creditNoteCreated', $eSale);

	}

	/**
	 * Les articles de chaque vente de la facture (`cSale`), et ce qui ferme chacune à un avoir (`creditNoteRefusal`,
	 * `getCreditNoteRefusalByInvoice()`), que le geste « Créer un avoir » de la facture lit.
	 */
	public static function fillItemsForInvoice(Invoice $eInvoice): void {

		$eInvoice->expects(['cSale']);

		$ccItem = ItemLib::getBySales($eInvoice['cSale'], index: ['sale', NULL]);

		foreach($eInvoice['cSale'] as $eSale) {
			$eSale['cItem'] = $ccItem->offsetExists($eSale['id']) ? $ccItem[$eSale['id']] : new \Collection();
			$eSale['creditNoteRefusal'] = self::getCreditNoteRefusalByInvoice($eInvoice, $eSale);
		}

	}

	/**
	 * NULL quand la vente prend un avoir depuis sa page (`Sale::assertCreditNote()`), et sinon ce qui la ferme. `refused`
	 * tient à la facture, à la structure ou à l'utilisateur, donc vaut pour toutes les ventes de la facture à la fois (ou à
	 * un profil de vente qui ne prend jamais d'avoir), et `creditNote` désigne un avoir rangé dans la facture : le geste ne
	 * montre ni l'un ni l'autre. Les autres raisons tiennent à la vente seule, dans l'ordre de `Sale::acceptCreditNote()`.
	 */
	private static function getCreditNoteRefusalByInvoice(Invoice $eInvoice, Sale $eSale): ?string {

		if(
			$eInvoice->acceptCreditNote() === FALSE or
			$eSale->assertWrite() === FALSE or
			$eSale['structure']->isCommunity()
		) {
			return 'refused';
		}

		if($eSale->assertCreditNote()) {
			return NULL;
		}

		if($eSale->isCreditNote()) {
			return 'creditNote';
		} else if($eSale['priceIncludingVat'] <= 0) {
			return 'empty';
		} else if($eSale->isMarketSale()) {
			return 'market';
		} else if($eSale->isSale()) {
			return 'covered';
		} else {
			return 'refused';
		}

	}

	/**
	 * L'avoir rend la quantité vendue au prix unitaire de la vente, quel que soit le verrou, qui ne dit que la valeur
	 * recalculée des deux autres : la ligne reçoit ainsi la remise de la vente (`Item::isInDiscountBase()`). La
	 * livraison est rendue de même.
	 */
	private static function prepareCreditNote(Sale $eSale, \Collection $cItem): void {

		$cItem->map(function($eItem) {

			$eItem['unitPriceInitial'] = NULL;
			$eItem['priceInitial'] = NULL;

			if($eItem['number'] !== NULL) {
				$eItem['number'] *= -1;
			}

			if($eItem['price'] !== NULL) {
				$eItem['price'] *= -1;
			}

		});

		if($eSale['shipping']) {
			$eSale['shipping'] = -1 * $eSale['shipping'];
		}

	}

	/**
	 * Pose la demande de remboursement sur l'avoir qui vient d'être créé, dans la transaction de `creditNote()`. Un avoir
	 * absent, un total qui n'est pas celui que l'utilisateur a confirmé, ou une demande refusée défont tout : l'avoir ne
	 * reste jamais sans la demande pour laquelle on l'a créé.
	 */
	private static function claimRefund(Sale $eSale, \payment\Payment $ePaymentRefund): void {

		// `create()` sort par `rollBack()` sur un doublon, et la pile entière est alors défaite
		if(Sale::model()->inTransaction() === FALSE) {
			throw new \Exception('Credit note of sale #'.$eSale['duplicateOf']['id'].' not created for its refund');
		}

		$priceIncludingVat = Sale::model()
			->whereId($eSale)
			->getValue('priceIncludingVat');

		if(round(-1 * $priceIncludingVat, 2) !== $ePaymentRefund['refundAmount']) {
			Sale::model()->rollBack();
			throw new \Exception('Credit note of sale #'.$eSale['duplicateOf']['id'].' differs from the refund confirmed ('.$priceIncludingVat.')');
		}

		$ePaymentClaimed = \payment\OnlineRefundLib::claim($eSale, $ePaymentRefund['refundKey']);

		if($ePaymentClaimed->empty()) {
			Sale::model()->rollBack();
			throw new \Exception('Refund not claimed on credit note #'.$eSale['id']);
		}

		$ePaymentRefund['ePaymentRefund'] = $ePaymentClaimed;

	}

	/**
	 * Le total TTC, positif, de l'avoir que `creditNote()` créerait d'après `buildCreditNote()`, sans rien écrire. Les
	 * calculs se rejouent dans l'ordre où `create()` les fait : la livraison est écrite avant les articles, et le
	 * recalcul qu'elle déclenche ramène déjà la remise en euros à sa base. `claimRefund()` refuse ensuite un avoir dont le
	 * total écrit n'est pas celui-ci.
	 */
	public static function calculateCreditNote(Sale $eSale): float {
		return round(-1 * self::calculateCreditNoteSale($eSale)['priceIncludingVat'], 2);
	}

	/**
	 * L'avoir construit ne dépasse pas ce qui reste à couvrir sur sa vente (`Sale::getCreditNoteRemaining()`), comparé
	 * dans la base de taxe de la vente : un refus est posé en fail. Quand l'avoir tiendrait sans la livraison, le refus
	 * la nomme. Un refus porte sur le total de l'avoir, et non sur un article : son wrapper est `creditNote`, tiré de son
	 * nom. `$eSale` est l'avoir tel que `buildCreditNote()` le rend.
	 *
	 * `$refunded` est l'argent déjà sorti que l'avoir constate, toujours TTC : l'avoir passe aussi s'il n'en dépasse pas le
	 * montant TTC (décidé le 2026-11-24, le plus grand des deux). Les avoirs de la vente passent alors son montant, et
	 * `creditNoteExceeded` en porte l'écart, dans la base de taxe de la vente, pour que l'écran le dise (décidé le
	 * 2026-11-25 : un signal, pas un refus).
	 */
	public static function acceptCreditNoteRemaining(Sale $eSale, Sale $eSaleOrigin, float $refunded = 0.0): bool {

		$remaining = $eSaleOrigin->getCreditNoteRemaining();
		$eSaleCalculated = self::calculateCreditNoteSale($eSale);

		if(round(-1 * $eSaleCalculated->getPriceByTaxes(), 2) <= $remaining) {
			return TRUE;
		}

		if($refunded > 0.0) {

			if(round(-1 * $eSaleCalculated['priceIncludingVat'], 2) <= $refunded) {
				$eSale['creditNoteExceeded'] = round(-1 * $eSaleCalculated->getPriceByTaxes() - $remaining, 2);
				$eSale['creditNotePrevious'] = ($eSaleOrigin['credited'] > 0.0);
				return TRUE;
			}

			if($remaining <= 0.0) {
				Sale::fail('creditNote.covered');
			} else if($refunded <= $remaining) {
				// Le reste couvre l'argent sorti : la borne est le reste, et le refus ne nomme que lui
				Sale::fail('creditNote.remaining', ['eSale' => $eSaleOrigin, 'amount' => $remaining]);
			} else {
				Sale::fail('creditNote.refunded', ['eSale' => $eSaleOrigin, 'refunded' => $refunded, 'remaining' => $remaining]);
			}

			return FALSE;

		}

		if($remaining <= 0.0) {
			Sale::fail('creditNote.covered');
			return FALSE;
		}

		if($eSale['shipping'] !== NULL) {

			$eSaleWithoutShipping = clone $eSale;
			$eSaleWithoutShipping['shipping'] = NULL;

			if(round(-1 * self::calculateCreditNoteSale($eSaleWithoutShipping)->getPriceByTaxes(), 2) <= $remaining) {
				Sale::fail('creditNote.remainingShipping', ['eSale' => $eSaleOrigin, 'amount' => $remaining]);
				return FALSE;
			}

		}

		Sale::fail('creditNote.remaining', ['eSale' => $eSaleOrigin, 'amount' => $remaining]);
		return FALSE;

	}

	// L'avoir que `creditNote()` créerait, ses totaux calculés en mémoire et de signe négatif (`calculateCreditNote()`).
	private static function calculateCreditNoteSale(Sale $eSale): Sale {

		$eSale->expects(['cItemCreate', 'structure', 'shipping', 'shippingVatRate', 'discountPercent', 'discountValue', 'taxes']);

		$eSaleCalculated = clone $eSale;
		$cItem = new \Collection();

		foreach($eSale['cItemCreate'] as $eItem) {

			$eItemCalculated = clone $eItem;
			$eItemCalculated['sale'] = $eSaleCalculated;

			$cItem[] = $eItemCalculated;

		}

		self::prepareCreditNote($eSaleCalculated, $cItem);

		$cItem->map(fn(Item $eItem) => ItemLib::prepareCreate($eItem));

		if($eSaleCalculated['shipping'] !== NULL) {

			$eItemShipping = new Item([
				'sale' => $eSaleCalculated,
				'structure' => $eSaleCalculated['structure'],
				'product' => \product\ProductLib::getShippingByStructure($eSaleCalculated['structure']),
				'locked' => Item::PRICE,
				'number' => 1,
				'packaging' => NULL,
				'unitPrice' => $eSaleCalculated['shipping'],
				'unitPriceInitial' => NULL,
				'vatRate' => $eSaleCalculated['shippingVatRate'],
				'organic' => Item::NO,
			]);

			ItemLib::prepareCreate($eItemShipping);

			self::limitDiscountValue($eSaleCalculated, new \Collection([$eItemShipping]));

			$cItemAll = new \Collection([$eItemShipping]);

			foreach($cItem as $eItem) {
				$cItemAll[] = $eItem;
			}

			if($eSaleCalculated['shippingVatRate'] === NULL) {
				$eItemShipping['vatRate'] = self::getShippingVatRate($eSaleCalculated, $cItemAll);
			}

		} else {
			$cItemAll = $cItem;
		}

		self::applyDiscount($eSaleCalculated, $cItemAll, TRUE);
		self::fillTotals($eSaleCalculated, $cItemAll);

		return $eSaleCalculated;

	}

	/**
	 * Les avoirs de ventes : des ventes clonées à partir d'elles, donc de total négatif.
	 * $amount, s'il est fourni, est le montant remboursé (positif).
	 */
	public static function getCreditNotes(\Collection $cSale, ?float $amount = NULL): \Collection {

		if($cSale->empty()) {
			return new \Collection();
		}

		return Sale::model()
			->select(Sale::getSelection())
			->whereDuplicateOf('IN', $cSale->getIds())
			->where('priceIncludingVat < 0')
			->wherePriceIncludingVat(-1 * $amount, if: $amount !== NULL)
			->sort(['id' => SORT_DESC])
			->getCollection();

	}

	/**
	 * Ce que la ligne de cahier d'un remboursement laisse encore à constater en avoir sur la vente : son montant, moins les
	 * avoirs non annulés créés depuis son import. Rien quand la ligne ne réclame plus d'avoir sur cette vente.
	 */
	private static function getTransactionUncredited(Sale $eSaleOrigin, \cash\Transaction $eTransaction): float {

		if($eTransaction->empty()) {
			return 0.0;
		}

		$eTransaction = \cash\TransactionLib::getById($eTransaction['id']);

		if(\cash\TransactionLib::getSaleWaitingCreditNote($eTransaction)->is($eSaleOrigin) === FALSE) {
			return 0.0;
		}

		$credited = self::getCreditNotes(new \Collection([$eSaleOrigin]))
			->find(fn(Sale $eSaleCreditNote) => (
				$eSaleCreditNote['preparationStatus'] !== Sale::CANCELED and
				$eSaleCreditNote['createdAt'] >= $eTransaction['createdAt']
			))
			->sum('priceIncludingVat');

		return round($eTransaction['amount'] + $credited, 2);

	}

	/**
	 * Verrouille la vente d'origine d'un avoir, puis le règlement Stripe que l'avoir constate, et relit la vente après les
	 * deux verrous. Le dû d'un règlement de facture se partage entre ses ventes, que le verrou de la vente ne couvre pas.
	 * Aucune lecture nue ne vient entre les deux verrous : elle ouvrirait la vue de la transaction, et le dû relu derrière
	 * le verrou du règlement resterait celui d'avant l'attente (`getForUpdate()`).
	 */
	private static function getOriginForUpdate(Sale $eSaleOrigin, \payment\Payment $ePaymentStripe = new \payment\Payment()): Sale {

		Sale::model()
			->select('id')
			->whereId($eSaleOrigin['id'])
			->getForUpdate();

		if($ePaymentStripe->notEmpty()) {

			\payment\Payment::model()
				->select('id')
				->whereId($ePaymentStripe)
				->getForUpdate();

		}

		return self::getById($eSaleOrigin['id']);

	}

	/** Verrouille la vente d'origine et dit si elle a déjà un avoir non annulé. */
	private static function hasCreditNoteForUpdate(Sale $eSaleOrigin): bool {

		Sale::model()
			->select('id')
			->whereId($eSaleOrigin['id'])
			->getForUpdate();

		return self::hasCreditNote($eSaleOrigin);

	}

	/**
	 * Ce que couvrent les avoirs non annulés de chaque vente, en positif, en une requête pour toute une liste : la roue de
	 * chaque ligne demande si un avoir reste possible (`Sale::acceptCreditNote()`). Le montant est dans la base de taxe
	 * de la vente (`Sale::getPriceByTaxes()`), que chaque avoir reprend d'elle (`getClone()`).
	 */
	public static function delegateCredited(): SaleModel {

		return self::whereCreditNote(new SaleModel(), 'm')
			->group('duplicateOf')
			->delegateProperty('duplicateOf', new \Sql('-SUM(IF(m1.taxes = \''.Sale::EXCLUDING.'\', m1.priceExcludingVat, m1.priceIncludingVat))', 'float'), fn($value) => round($value ?? 0.0, 2));

	}

	// Un avoir non annulé de la vente a-t-il déjà rendu sa livraison : la case qui la reprend dans l'avoir est alors décochée.
	public static function isShippingCredited(\Collection $cSaleCreditNote): bool {

		return $cSaleCreditNote->contains(fn(Sale $eSaleCreditNote) => (
			$eSaleCreditNote['preparationStatus'] !== Sale::CANCELED and
			$eSaleCreditNote['shipping'] < 0.0
		));

	}

	/** La vente a-t-elle un avoir non annulé : la lecture d'une garde sous le verrou de la vente, par l'appelant. */
	public static function hasCreditNote(Sale $eSale): bool {

		return self::whereCreditNote(new SaleModel()->whereDuplicateOf($eSale), 'm')->exists();

	}

	/**
	 * Un avoir non annulé de la vente rend-il au moins un article, quel que soit son total : un échange, qui rend des
	 * articles et en vend d'autres, n'est pas un avoir pour `hasCreditNote()` dès que son total n'est pas négatif.
	 */
	public static function hasCreditNoteItems(Sale $eSale): bool {

		$cSaleCredit = Sale::model()
			->select('id')
			->whereDuplicateOf($eSale)
			->wherePreparationStatus('!=', Sale::CANCELED)
			->getCollection();

		return (
			$cSaleCredit->notEmpty() and
			Item::model()
				->whereSale('IN', $cSaleCredit)
				->whereIngredientOf(NULL)
				->where('price < 0')
				->exists()
		);

	}

	/**
	 * Les avoirs qui comptent face à un remboursement constaté chez le prestataire de paiement : un avoir annulé n'a
	 * rien rendu. `$alias` nomme la table de la vente dans la requête qui la cite (`m`, `s`…).
	 */
	public static function whereCreditNote(SaleModel $mSale, string $alias): SaleModel {

		return $mSale
			->where($alias.'1.priceIncludingVat', '<', 0)
			->where($alias.'1.preparationStatus', '!=', Sale::CANCELED);

	}

	/**
	 * Verrouille l'origine d'un avoir de caisse. Tout écrivain d'un avoir la tient pendant qu'il juge ce que rendent les
	 * avoirs (`acceptCreditNoteItems()`, `acceptCreditNoteTotal()`), avant la vente elle-même : la clôture du marché
	 * verrouille l'origine avant l'avoir (`MarketLib::lockDraftsForClosing()`). Une lecture verrouillante, qui ne fige
	 * pas l'instantané de la transaction. Le retour du TPE fait exception : le prestataire tient déjà la vente quand il
	 * la paie, et prend l'origine après elle.
	 */
	public static function lockCreditNoteOrigin(Sale $eSale): void {

		$eSale->expects(['profile', 'duplicateOf']);

		if(
			$eSale->isMarketSale() and
			$eSale['duplicateOf']->notEmpty()
		) {

			Sale::model()
				->select('id')
				->whereId($eSale['duplicateOf'])
				->getForUpdate();

		}

	}

	/**
	 * Un avoir de caisse ne rend jamais plus que sa vente (décidé le 2026-11-19). Pour chaque article du marché, une vente
	 * de caisse n'en portant qu'une ligne, la quantité que rendent les avoirs non annulés de la vente, celui-ci compris,
	 * ne dépasse pas la quantité vendue, et aucune ligne ne rend à un prix unitaire plus élevé que celui de la vente. Une
	 * ligne rend quand son montant est négatif.
	 *
	 * `$cItem` sont les lignes que l'appelant va écrire sur l'avoir : elles remplacent celles de même identifiant ou de
	 * même article, comme `ItemLib::updateSaleCollection()` les remplace. Un refus est posé en fail, sur la ligne qui le
	 * cause quand elle est de `$cItem`. Se lit sous le verrou de l'origine (`lockCreditNoteOrigin()`).
	 */
	public static function acceptCreditNoteItems(Sale $eSale, \Collection $cItem = new \Collection()): bool {

		$eSale->expects(['profile', 'duplicateOf']);

		if(
			$eSale->isMarketSale() === FALSE or
			$eSale['duplicateOf']->empty()
		) {
			return TRUE;
		}

		$properties = ['id', 'sale', 'parent', 'name', 'locked', 'number', 'packaging', 'unitPrice', 'price'];

		$cItemSold = Item::model()
			->select($properties + ['unit' => \product\Unit::getSelection()])
			->whereSale($eSale['duplicateOf'])
			->whereIngredientOf(NULL)
			->where('price > 0')
			->getCollection();

		$cSaleCredit = Sale::model()
			->select('id')
			->whereDuplicateOf($eSale['duplicateOf'])
			->wherePreparationStatus('!=', Sale::CANCELED)
			->getCollection();

		// Les lignes que `$cItem` remplace sur l'avoir ne rendent plus rien
		$cItemCredited = Item::model()
			->select($properties)
			->whereSale('IN', $cSaleCredit)
			->whereIngredientOf(NULL)
			->where('price < 0')
			->getCollection()
			->find(fn(Item $eItem) => (
				$eItem['sale']->is($eSale) === FALSE or
				$cItem->contains(fn(Item $eItemNew) => (
					$eItemNew->is($eItem) or
					(
						$eItemNew['parent']->notEmpty() and
						$eItemNew['parent']->is($eItem['parent'])
					)
				)) === FALSE
			));

		$key = fn(Item $eItem): string => $eItem['parent']->empty() ? 'name '.$eItem['name'] : 'parent '.$eItem['parent']['id'];

		$sold = [];

		foreach($cItemSold as $eItem) {

			$sold[$key($eItem)] ??= ['item' => $eItem, 'number' => 0.0, 'unitPrice' => 0.0, 'returned' => 0.0];
			// Une ligne sans conditionnement se vend à l'unité de sa quantité
			$sold[$key($eItem)]['number'] += abs($eItem['number'] * ($eItem['packaging'] ?? 1.0));
			$sold[$key($eItem)]['unitPrice'] = max($sold[$key($eItem)]['unitPrice'], abs($eItem['unitPrice']));

		}

		foreach([[$cItemCredited, FALSE], [$cItem, TRUE]] as [$cItemReturn, $written]) {

			foreach($cItemReturn as $index => $eItem) {

				$return = self::getCreditNoteItemReturn($eItem);

				if($return === NULL) {
					continue;
				}

				[$number, $unitPrice] = $return;

				$item = $key($eItem);
				$wrapper = $written ? 'number['.$index.']' : NULL;

				if(array_key_exists($item, $sold) === FALSE) {
					Item::fail('creditNoteUnknown', ['name' => $eItem['name']], $wrapper);
					return FALSE;
				}

				if(round($unitPrice, 4) > round($sold[$item]['unitPrice'], 4)) {
					Item::fail('creditNoteUnitPrice', ['name' => $sold[$item]['item']['name']], $wrapper);
					return FALSE;
				}

				$returnable = $sold[$item]['number'] - $sold[$item]['returned'];

				if(round($number, 4) > round($returnable, 4)) {
					Item::fail('creditNoteNumber', ['eItem' => $sold[$item]['item'], 'number' => max(0.0, $returnable)], $wrapper);
					return FALSE;
				}

				$sold[$item]['returned'] += $number;

			}

		}

		return TRUE;

	}

	/**
	 * Ce que rend une ligne d'avoir, sa quantité et son prix unitaire, ou NULL si elle ne rend rien. Une ligne que
	 * l'appelant va écrire n'a pas encore la valeur que son cadenas déduit des deux autres (`ItemLib::preparePricing()`).
	 */
	private static function getCreditNoteItemReturn(Item $eItem): ?array {

		// Une ligne de caisse sans les deux valeurs que garde son cadenas ne s'écrit pas (`ItemLib::updateSaleCollection()`),
		// et un zéro parmi elles ne rend rien ou ne se divise pas
		$values = match($eItem['locked']) {
			Item::PRICE => [$eItem['number'], $eItem['unitPrice']],
			Item::NUMBER => [$eItem['unitPrice'], $eItem['price']],
			Item::UNIT_PRICE => [$eItem['number'], $eItem['price']],
		};

		if(
			in_array(NULL, $values, TRUE) or
			in_array(0.0, $values, TRUE)
		) {
			return NULL;
		}

		// Une ligne sans conditionnement se vend à l'unité de sa quantité
		$packaging = $eItem['packaging'] ?? 1.0;

		[$number, $unitPrice] = match($eItem['locked']) {
			Item::PRICE => [$eItem['number'], $eItem['unitPrice']],
			Item::NUMBER => [$eItem['price'] / $eItem['unitPrice'] / $packaging, $eItem['unitPrice']],
			Item::UNIT_PRICE => [$eItem['number'], $eItem['price'] / $eItem['number'] / $packaging],
		};

		// Le montant de la ligne a le signe de ce produit, le conditionnement étant positif
		if($number * $unitPrice >= 0.0) {
			return NULL;
		}

		// La quantité déduite d'un montant s'arrête au centième, comme `ItemLib::preparePricing()` l'écrit sur la vente,
		// une fois le signe jugé : arrondie à zéro, une ligne qui rend de l'argent passerait pour une ligne qui ne rend rien
		if($eItem['locked'] === Item::NUMBER) {
			$number = round($number, 2);
		}

		return [abs($number * $packaging), abs($unitPrice)];

	}

	/**
	 * Les avoirs non annulés d'une vente de caisse ne rendent pas plus que ce qu'elle a été payée, après sa remise,
	 * remise en euros et arrondi de caisse compris (décidé le 2026-11-19) : chaque avoir reprend cette remise au prorata
	 * de ce qu'il rend (`getCreditNoteDiscountPercent()`), et l'avoir de toute la vente retombe sur ce montant. Le
	 * montant se juge au paiement de l'avoir, sur les totaux relus sous le verrou de l'origine : une remise change le
	 * total d'un avoir sans en changer les lignes.
	 */
	public static function acceptCreditNoteTotal(Sale $eSale): bool {

		$eSale->expects(['profile', 'duplicateOf']);

		if(
			$eSale->isMarketSale() === FALSE or
			$eSale['duplicateOf']->empty()
		) {
			return TRUE;
		}

		$eSaleOrigin = Sale::model()
			->select('id', 'hasVat', 'taxes', 'priceIncludingVat', 'priceExcludingVat')
			->whereId($eSale['duplicateOf'])
			->get();

		// Les avoirs reprennent la base de taxe de la vente (`getClone()`)
		$sold = match($eSaleOrigin['taxes']) {
			Sale::INCLUDING => $eSaleOrigin['priceIncludingVat'],
			Sale::EXCLUDING => $eSaleOrigin['priceExcludingVat'],
		};

		$returned = -1 * (Sale::model()
			->whereDuplicateOf($eSale['duplicateOf'])
			->wherePreparationStatus('!=', Sale::CANCELED)
			->where('priceIncludingVat < 0')
			->getValue(new \Sql(match($eSaleOrigin['taxes']) {
				Sale::INCLUDING => 'SUM(priceIncludingVat)',
				Sale::EXCLUDING => 'SUM(priceExcludingVat)',
			}, 'float')) ?? 0.0);

		if(round($returned, 2) > round($sold, 2)) {
			Sale::fail('creditNoteTotal', ['eSale' => $eSaleOrigin, 'amount' => $sold]);
			return FALSE;
		}

		return TRUE;

	}

	protected static function getClone(Sale $eSale): Sale {

		$propertiesExclude = [
			'id', 'createdAt', 'createdBy',
			'closed', 'closedBy', 'closedAt',
			'secured', 'securedAt',
			'statusAt', 'statusBy',
			'items', 'imported',
			'paymentAmount', 'paymentStatus', 'paymentCondition',
			'priceInitial', 'priceExcludingVat', 'priceIncludingVat', 'vat', 'vatByRate',
			'invoice', 'pass', 'orderFormValidUntil', 'orderFormPaymentCondition',
			// On ne conserve pas les informations de boutique
			'shop', 'shopDate', 'shopShared', 'shopUpdated', 'shopPoint', 'shopComment',
			// Un numéro de suite ne désigne qu'une vente de son appareil : la copie n'a été envoyée par aucun
			'marketDevice', 'marketSequence', 'marketChainHash', 'marketSeal', 'marketSoldAt',
		];

		$propertiesKeep = array_diff(
			Sale::model()->getProperties(),
			$propertiesExclude
		);

		$eSale->expects($propertiesKeep);

		$eSaleNew = new Sale($eSale->extracts($propertiesKeep));
		$eSaleNew['duplicateOf'] = $eSale;

		$eSaleNew['shop'] = new \shop\Shop();
		$eSaleNew['shopDate'] = new \shop\Date();

		if($eSaleNew->isMarket()) {
			$eSaleNew['marketSales'] = 0;
		}

		return $eSaleNew;

	}

	public static function associateInvoice(Sale $e, Invoice $eInvoice): void {

		$e['invoice'] = $eInvoice;
		$properties = ['invoice'];

		if($e->acceptSecuring()) {
			self::fillSecured($e, $properties);
		}

		Sale::model()->beginTransaction();

		Sale::model()
			->select($properties)
			->update($e);

		if(in_array('secured', $properties)) {
			self::signSecured($e);
		}

		Sale::model()->commit();

	}

	public static function dissociateInvoice(Invoice $eInvoice): void {

		Sale::model()
			->whereStructure($eInvoice['structure'])
			->whereInvoice($eInvoice)
			->update([
				'invoice' => new Invoice()
			]);

	}

	public static function recalculateDeposit(Sale $e): void {

		$newValues = Invoice::model()
			->select([
				'paymentDepositAmount' => new \Sql('SUM(priceIncludingVat)')
			])
			->whereDepositSale($e)
			->whereStatus(Invoice::GENERATED)
			->get()
			->getArrayCopy();

		Sale::model()->update($e, $newValues);

	}

	public static function associateShop(Sale $e, array $input): void {

		$fw = new \FailWatch();

		$e->build(['shopDate'], $input, new \PropertyList('update', origin: 'associate'));

		$fw->validate();

		Sale::model()->beginTransaction();

			self::update($e, ['shop', 'shopDate', 'shopShared']);

			// Une vente déjà confirmée qui rejoint une boutique y est une commande reçue
			\shop\SaleLib::emitByAssociation($e);

		Sale::model()->commit();

		\payment\LinkLib::deleteByElement($e);

	}

	public static function dissociateShop(Sale $e): void {

		$e->build(['shopDate'], [], new \PropertyList('update'));

		$properties = ['shop', 'shopDate', 'shopShared', 'sharedCustomer'];

		if($e['preparationStatus'] === Sale::BASKET) {

			$e['preparationStatus'] = Sale::DRAFT;
			$properties[] = 'preparationStatus';

		}

		self::update($e, $properties);

	}

	public static function ignoreAccounting(Sale $e): void {

		$e['accountingIgnoredAt'] = Sale::model()->now();

		Sale::model()->update($e, $e->extracts(['accountingIgnoredAt']));

	}

	/** `$eUser` change l'état de la vente à la place du compte connecté, quand il n'est pas vide. */
	public static function update(Sale $e, array $properties, \user\User $eUser = new \user\User()): void {

		$e->expects(['secured', 'closed']);

		Sale::model()->beginTransaction();

		if(in_array('preparationStatus', $properties)) {

			$eSaleOld = Sale::model()
				->select('id', 'preparationStatus', 'sharedParent', 'structure', 'shop', 'profile')
				->whereId($e)
				->get();

			if($eSaleOld->empty()) {
				throw new \Exception('Sale #'.$e['id'].' does not exist');
			}

			$e['oldPreparationStatus'] = $eSaleOld['preparationStatus'];
			$e['sharedParent'] = $eSaleOld['sharedParent'];

			$updatePreparationStatus = ($e['oldPreparationStatus'] !== $e['preparationStatus']);

		} else {
			$updatePreparationStatus = FALSE;
		}

		if(in_array('paymentStatus', $properties)) {

			if(
				$e['paymentStatus'] === Sale::PAID or
				$e['paymentStatus'] === Sale::OVERPAID or
				$e['paymentStatus'] === Sale::PARTIAL_PAID
			) {

				if($e->acceptSecuring()) {
					self::fillSecured($e, $properties);
				}

			}

		}

		if(in_array('closed', $properties)) {
			throw new \Exception("Clôture par des fonctions dédiées");
		}

		// La liste construite n'est pas une colonne : elle remplace les articles plus bas, et 'source',
		// qui l'accompagne, n'existe que pour sa construction
		$replaceItems = in_array('productsList', $properties);

		if($replaceItems) {
			array_delete($properties, 'source');
			array_delete($properties, 'productsList');
		}

		if(in_array('shopPointPermissive', $properties)) {

			$properties[] = 'shopPoint';
			array_delete($properties, 'shopPointPermissive');
			$e['shopPoint'] = $e['shopPointPermissive'];

			if($e['shopPoint']->notEmpty()) {

				switch($e['shopPoint']['type']) {

					case \shop\Point::HOME :

						if(
							($e['oldShopPoint']->empty() or $e['oldShopPoint']['type'] !== \shop\Point::HOME) and
							$e['customer']['user']->notEmpty()
						) {

							$eUser = \user\UserLib::getById($e['customer']['user']);
							$eUser->copyDeliveryAddress($e, $properties);

						}
						break;

					case \shop\Point::PLACE :
						$e->emptyDeliveryAddress($properties);
						break;

				}

			}


		}

		if(
			in_array('shopDate', $properties) and
			$e['shopDate']->notEmpty()
		) {

			$e['shopDate']->expects('deliveryDate');

			if($e['shopDate']['deliveryDate'] !== NULL) {
				$properties[] = 'deliveredAt';
				$e['deliveredAt'] = $e['shopDate']['deliveryDate'];
			}

		}

		if($updatePreparationStatus) {

			$properties[] = 'statusAt';
			$properties[] = 'statusBy';

			$e['statusAt'] = new \Sql('NOW()');
			$e['statusBy'] = $eUser->empty() ? \user\ConnectionLib::getOnline() : $eUser;

			if($e['preparationStatus'] !== Sale::CANCELED) {

				$properties[] = 'expiresAt';

				if($e['preparationStatus'] === Sale::BASKET) {
					$e['expiresAt'] = new \Sql('NOW() + INTERVAL 1 HOUR');
				} else {
					$e['expiresAt'] = NULL;
				}

			}

			if(
				$e['preparationStatus'] === Sale::DELIVERED and
				$e->acceptSecuring()
			) {

				self::fillSecured($e, $properties);

			}

		}

		// L'état de paiement d'avant, que la vente d'une place de formation compare au nouveau
		// (`DateEnrollmentSaleLib::synchronize()`) : lu avant l'écriture, il ne se relit plus après. L'abonnement de
		// la vente est lu avec lui, pour ne chercher la facture d'une souscription que sur une souscription.
		if(in_array('paymentStatus', $properties)) {

			$eSalePayment = Sale::model()
				->select(['paymentStatus', 'pass', 'duplicateOf'])
				->whereId($e)
				->get();

			$paymentStatusOld = $eSalePayment['paymentStatus'] ?? NULL;

		}

		// La remise en euros saisie est celle du vendeur, sans l'arrondi qu'elle portait : un arrondi automatique se
		// refait au recalcul (`recalculateRounded()`), celui du bouton se redemande. Un pourcentage seul, posé par le
		// client choisi, laisse l'arrondi à part dans la remise, que le recalcul retire
		if(in_array('discountValue', $properties)) {
			$e['discountRound'] = 0.0;
			$properties[] = 'discountRound';
		}

		parent::update($e, $properties);

		$affected = self::getAffected();

		// Une composition déplacée change de période avant ses produits, dont le remplacement réécrit les paniers
		// vendus sur elle (`recalculateComposition()`), et avant celles de ses voisines
		if(in_array('deliveredAt', $properties) and $e->isComposition()) {
			self::reorderComposition($e);
		}

		// Avant la sortie qui suit : un contenu modifié sans autre changement ne touche aucune ligne de la vente
		if($replaceItems) {
			ItemLib::createCollection($e, $e['cItemCreate'], replace: TRUE);
		}

		// Les paniers de sa nouvelle période la prennent même quand son contenu ne change pas, et ceux qu'elle ne couvre
		// plus retrouvent la composition de leur date (relecture du 2026-12-06)
		if(in_array('deliveredAt', $properties) and $e->isComposition()) {

			if($replaceItems === FALSE) {
				self::recalculateComposition($e, self::getCompositionItems($e));
			}

			self::recalculateCompositionLeft($e);

		}

		// Il n'y a pas eu de modification
		// Gestion de la concurrence pour éviter les post traitements en doublon
		if($affected === 0) {

			Sale::model()->commit();
			return;

		}

		if(in_array('paymentStatus', $properties)) {
			\payment\DateEnrollmentSaleLib::synchronize($e, $paymentStatusOld);

			if(
				$eSalePayment->notEmpty() and
				$eSalePayment->isPassSubscription()
			) {
				\pass\PassLib::invoiceOnPayment($e);
			}

		}

		if(in_array('shipping', $properties)) {
			self::updateShipping($e);
			self::recalculate($e, TRUE);
		}

		$newItems = [];

		if($updatePreparationStatus) {

			if($e['oldPreparationStatus'] === Sale::DELIVERED) {
				HistoryLib::createByElement($e, 'sale-delivered-cancel', eUser: $eUser);
			}

			// Avant l'historique du passage : la boutique y lit le dernier fait de la commande, reçue ou annulée.
			// Sur la vente relue en base, jamais sur celle de l'appelant, qui ne porte pas toujours sa structure
			\shop\SaleLib::emitByStatus($eSaleOld, $e['preparationStatus']);

			HistoryLib::createByElement($e, 'sale-'.$e['preparationStatus'], eUser: $eUser);

			$newItems['status'] = $e['preparationStatus'];

			if(
				$e->isMarketSale() and
				$e['oldPreparationStatus'] === Sale::DELIVERED and
				$e['preparationStatus'] === Sale::DRAFT
			) {
				\payment\PaymentMarketLib::unpay($e);
			}

		}

		if(in_array('shopDate', $properties)) {

			$newItems['shop'] = $e['shop'];
			$newItems['shopDate'] = $e['shopDate'];

			// On doit associer ou dissocier le lien produit / catalogue des articles de la vente
			if($e['shopDate']->notEmpty()) {
				\catalog\OfferLib::associateItems($e, $e['shopDate']['catalogs']);
			} else {
				$newItems['catalog'] = new \catalog\Catalog();
				$newItems['offer'] = new \catalog\Offer();
			}


		}

		if(in_array('deliveredAt', $properties)) {
			$newItems['deliveredAt'] = $e['deliveredAt'];
		}

		if(in_array('profile', $properties)) {
			$newItems['profile'] = $e['profile'];
		}

		if(in_array('type', $properties)) {
			$newItems['type'] = $e['type'];
		}

		if($newItems) {

			Item::model()
				->whereSale($e)
				->update($newItems);

		}

		if($updatePreparationStatus) {

			if($e['oldPreparationStatus'] === Sale::DELIVERED) {
				\amap\SaleLib::refundWallet($e);
			}

			switch($e['preparationStatus']) {

				case Sale::SELLING :
					MarketLib::updateSaleMarket($e);
					break;

				case Sale::DELIVERED :
					\amap\SaleLib::debitWalletByDelivery($e);
					break;

				case Sale::CANCELED :

					\payment\LinkLib::deleteByElement($e);

					self::notify('saleCanceled', $e);

					// Comme pour une suppression, la commande collective du client perd cette vente
					if(
						$e['sharedParent']->notEmpty() and
						in_array($e['oldPreparationStatus'], \shop\SaleLib::getValidStatuses())
					) {
						\shop\SaleLib::synchronizeShared($e);
					}

					break;

				default :
					\payment\LinkLib::deleteByElement($e);
					break;

			}

			if($e->isMarketSale()) {
				MarketLib::updateSaleMarket($e['marketParent']);
			}

		}

		if(
			in_array('shipping', $properties) or
			in_array('discountPercent', $properties) or
			in_array('discountValue', $properties) or
			($e['secured'] and in_array('paidAt', $properties)) or
			($e['secured'] and $updatePreparationStatus) or
			// Un règlement peut sécuriser la vente sans toucher à `paidAt` : c'est le recalcul qui la signe
			in_array('secured', $properties)
		) {
			self::recalculate($e, forceCalculateDiscount: (
				(in_array('discountPercent', $properties) or
				in_array('discountValue', $properties)) and
				($e['discountPercent'] !== ($e['oldDiscountPercent'] ?? NULL) or
				$e['discountValue'] !== ($e['oldDiscountValue'] ?? NULL))
			));
		}

		if(
			$e->isMarketSale() and
			(in_array('discountPercent', $properties) or in_array('discountValue', $properties))
		) {
			\payment\PaymentMarketLib::fillMethod($e);
		}

		Sale::model()->commit();

	}

	private static function fillSecured(Sale $e, array &$properties): void {

		$properties[] = 'secured';
		$properties[] = 'securedAt';

		$e['secured'] = TRUE;
		$e['securedAt'] = Sale::model()->now();

	}

	/**
	 * Revenir en cours remet à payer les règlements d'une vente de caisse (`PaymentMarketLib::unpay()`), et l'annuler
	 * les abandonne. Un règlement encaissé hors de la caisse, au TPE ou par le rapprochement du cahier, ne se défait
	 * ni par l'un ni par l'autre, pas plus qu'un règlement que le prestataire atteste (`Payment::isAttested()`) : la
	 * vente se termine payée, et se rembourse par un avoir. Un règlement seulement pointé ne compte pas, la
	 * réouverture étant ce qui corrige un pointage.
	 *
	 * Le refus vit dans `updatePreparationStatus()`, sous le verrou de la vente, et non dans `Sale::acceptStatus*()` :
	 * une règle d'`accept*` qui demanderait une propriété posée par l'appelant casserait chez tout appelant qui ne la
	 * pose pas, et rien ne l'obligerait à la poser. La propriété sert à ceux qui décident sous leur propre verrou
	 * (`MarketLib`), et au menu de la caisse pour griser ce que ce Lib refuserait.
	 */
	public static function applyHasPaymentCollected(\Collection $cSale): void {

		$cSaleMarket = $cSale->find(fn(Sale $eSale) => $eSale->isMarketSale());

		$salesCollected = $cSaleMarket->empty() ? [] : \payment\Payment::model()
			->whereSale('IN', $cSaleMarket)
			->or(
				fn() => $this->whereUpdatable(FALSE),
				fn() => $this
					->whereStatus(\payment\Payment::PAID)
					->whereExternalId('!=', NULL)
					->whereOnlineCheckoutId('!=', NULL),
				fn() => $this
					->whereStatus(\payment\Payment::PAID)
					->whereExternalId('!=', NULL)
					->whereMethod('IN', \payment\Method::model()
						->select('id')
						->whereStructure('IN', $cSaleMarket->getColumnCollection('structure'))
						->whereFqn(\payment\MethodLib::ONLINE_CARD)
						->getSql())
			)
			->group('sale')
			->getColumn('sale')
			->getIds();

		foreach($cSale as $eSale) {
			$eSale['hasPaymentCollected'] = in_array($eSale['id'], $salesCollected);
		}

	}

	/**
	 * Rend FALSE quand la vente refuse son nouvel état, le refus levé : l'appelant s'arrête avant d'écrire ou
	 * d'annoncer ce qui suit, sans quoi il dirait faite une annulation qui n'a pas eu lieu.
	 */
	public static function updatePreparationStatus(Sale $e, string $newStatus): bool {

		if($e['preparationStatus'] === $newStatus) {
			return TRUE;
		}

		if(
			$newStatus === Sale::CANCELED and
			$e->isMarketSelling()
		) {
			return MarketLib::cancel($e);
		}

		// Les lectures de `checkPaymentRevertible()` se font sous le verrou de la vente, que le prestataire du TPE prend
		// avant de réserver un envoi. Elles ne voient ce qui a été validé avant
		// le verrou que s'il est la première lecture de la transaction (`getForUpdate()`, `framework/core/Module.php`),
		// d'où le verrou du lot entier dans `updatePreparationStatusCollection()`. `commit()` ferme la transaction là où
		// `rollBack()` défairait aussi celle d'un appelant
		if(
			in_array($newStatus, [Sale::CANCELED, Sale::DRAFT]) and
			self::isReaderCheckoutable($e)
		) {

			Sale::model()->beginTransaction();

				// Le numéro se lit sous le verrou : le refus nomme la vente, et aucun appelant n'a à le charger pour elle
				$e->merge(
					Sale::model()
						->select('document')
						->whereId($e['id'])
						->getForUpdate()
				);

				if(self::checkPaymentRevertible($e) === FALSE) {
					Sale::model()->commit();
					return FALSE;
				}

				// Le trop-perçu versé en cagnotte se reprend avec l'annulation, ou la refuse
				if(
					$newStatus === Sale::CANCELED and
					\payment\OverpaidLib::cancel($e) === FALSE
				) {
					Sale::model()->commit();
					return FALSE;
				}

				$e['preparationStatus'] = $newStatus;

				self::update($e, ['preparationStatus']);

			Sale::model()->commit();

			return TRUE;

		}

		$e['preparationStatus'] = $newStatus;

		self::update($e, ['preparationStatus']);

		return TRUE;

	}

	/**
	 * Les ventes qui partent au TPE : celles de la caisse d'un marché, et les autres ventes
	 * (`Sale::acceptTerminalCheckout()`). Une composition, un achat ou un marché n'y partent pas.
	 */
	private static function isReaderCheckoutable(Sale $e): bool {

		$e->expects(['profile']);

		return (
			$e->isMarketSale() or
			$e->isSale()
		);

	}

	/**
	 * Une carte passée au TPE après l'annulation paierait une vente qui n'existe plus, et un règlement encaissé ne se
	 * défait ni par l'annulation ni par le retour en cours. Un envoi encore en attente refuse l'une et l'autre : l'annulation relit
	 * le prestataire avant sa transaction (`TerminalLib::synchronizeBySale()`) pour ne pas refuser un envoi que la
	 * carte a déjà payé. Hors marché, seul l'envoi en attente compte : un règlement encaissé y reste à la vente
	 * annulée, que l'avoir rembourse. Se lit sous le verrou de la vente.
	 */
	private static function checkPaymentRevertible(Sale $e): bool {

		if(\payment\TerminalLib::isSentBySale($e)) {
			Sale::fail('readerCheckoutSent', [$e]);
			return FALSE;
		}

		if($e->isMarketSale() === FALSE) {
			return TRUE;
		}

		self::applyHasPaymentCollected(new \Collection([$e['id'] => $e]));

		if($e['hasPaymentCollected']) {
			Sale::fail('paymentCollected', [$e]);
			return FALSE;
		}

		return TRUE;

	}

	/**
	 * Rend FALSE quand une vente du lot refuse son nouvel état, le refus levé et aucune vente écrite : l'appelant
	 * s'arrête avant d'écrire ou d'annoncer ce qui suit.
	 */
	public static function updatePreparationStatusCollection(\Collection $c, string $newStatus): bool {

		if($newStatus === Sale::DELIVERED) {
			$c->first()['structure']->validateLegalInfo();
		}

		// L'annulation d'un marché qui vend se juge sous ses propres verrous (MarketLib::cancel()) et peut être refusée
		// après que ses voisines du lot ont été annulées, sans rien défaire d'elles : il s'annule seul
		if(
			$newStatus === Sale::CANCELED and
			$c->count() > 1 and
			$c->contains(fn(Sale $e) => $e->isMarketSelling())
		) {
			Sale::fail('market.cancelAlone');
			return FALSE;
		}

		// Seul dans son lot, il prend ses verrous lui-même, les ventes du marché avant le marché comme la clôture et
		// comme toute vente qui s'encaisse : le verrou du lot, posé avant, tiendrait le marché avant ses ventes
		if(
			$newStatus === Sale::CANCELED and
			$c->count() === 1 and
			$c->first()->isMarketSelling()
		) {
			return MarketLib::cancel($c->first());
		}

		Sale::model()->beginTransaction();

		// Tout le lot se verrouille avant la première écriture : chaque vente signée tient la chaîne de signatures de la
		// structure jusqu'à la fin de la transaction, et une vente du lot prise après elle croiserait l'écriture de cette
		// vente seule, qui tient la vente puis attend la chaîne. Le numéro se lit sous le même verrou : un refus nomme la
		// vente, et aucun appelant n'a à le charger pour elle
		$cSaleLocked = Sale::model()
			->select('id', 'document')
			->whereId('IN', $c)
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection(index: 'id');

		if(in_array($newStatus, [Sale::CANCELED, Sale::DRAFT])) {

			$cSaleCheckoutable = $c->find(fn(Sale $e) => self::isReaderCheckoutable($e));

			// Un lot n'a qu'une réponse, et l'utilisateur la lit comme valant pour toutes les ventes cochées : une vente
			// annulée ou remise en cours pendant que sa voisine est refusée resterait sans le dire
			if($cSaleCheckoutable->notEmpty()) {

				foreach($cSaleCheckoutable as $eSale) {

					// Une vente supprimée depuis l'affichage du lot n'a plus de règlement qui attende au TPE
					if($cSaleLocked->offsetExists($eSale['id']) === FALSE) {
						continue;
					}

					$eSale['document'] = $cSaleLocked[$eSale['id']]['document'];

					if(self::checkPaymentRevertible($eSale) === FALSE) {
						Sale::model()->commit();
						return FALSE;
					}

					if(
						$newStatus === Sale::CANCELED and
						\payment\OverpaidLib::checkCancel($eSale) === FALSE
					) {
						Sale::model()->commit();
						return FALSE;
					}

				}

			}

		}

		// Annulée, une vente ne sert plus les paniers de ses souscriptions, et rétablie les sert de nouveau : leur montant
		// suit, une fois pour le lot. Le recalcul est ici et non dans `updatePreparationStatus()`, qui le referait vente par
		// vente : une vente qui porte encore un panier s'annule ou se rétablit par ce chemin, même seule
		$cSubscription = ($newStatus === Sale::CANCELED or $c->contains(fn(Sale $e) => $e['preparationStatus'] === Sale::CANCELED)) ?
			\amap\SaleLib::getSubscriptionsBySales($c) :
			new \Collection();

		foreach($c as $e) {
			self::updatePreparationStatus($e, $newStatus);
		}

		\amap\SubscriptionPaymentLib::recalculateBySubscriptions($cSubscription);

		Sale::model()->commit();

		// Dans la transaction d'un appelant, c'est lui qui synchronise après la sienne : la clôture d'un marché, qui
		// y annule ses ventes en cours, l'a recalculé elle-même avant de le signer
		if(Sale::model()->inTransaction() === FALSE) {

			$cSaleMarket = new \Collection();

			foreach($c as $e) {

				if($e->isMarketSale()) {
					$cSaleMarket[$e['marketParent']['id']] = $e['marketParent'];
				}

			}

			foreach($cSaleMarket as $eSaleMarket) {
				MarketLib::synchronizeSaleMarket($eSaleMarket);
			}

			// Les cartes s'annoncent avant l'écartement des ventes mises de côté, dont elles ne dépendent pas : un
			// écartement qui lève, sur un interblocage avec une reprise, ne fait pas taire l'annonce
			if($newStatus === Sale::CANCELED) {
				MarketDeviceLib::notifyCardsCanceled($c);
				MarketDeviceSetAsideLib::dismissCanceled($c);
			} else if($newStatus === Sale::SELLING) {
				MarketDeviceSetAsideLib::restoreCanceled($c);
			}

		}

		return TRUE;

	}

	/**
	 * Pose sur cette vente le lien vers le groupe d'écritures qui vient de l'importer.
	 *
	 * Le retour en arrière ne passe pas par ici : c'est OperationLib::replaceAccountingHash() qui
	 * dénoue les six tables d'un même geste quand le groupe disparaît.
	 *
	 * N'emprunte pas update(), qui exige « secured » et « closed » pour arbitrer la sécurisation et
	 * la clôture : deux règles qu'un marqueur de suivi ne met pas en jeu, et deux colonnes que
	 * l'appelant comptable ne charge pas.
	 */
	public static function updateAccountingHash(Sale $e, string $hash): void {

		$e['accountingHash'] = $hash;

		Sale::model()
			->select(['accountingHash'])
			->update($e);

	}

	/**
	 * Rattache la vente de souscription à l'abonnement qu'elle facture, écrit après elle dans la même transaction
	 * (`pass\PassLib::subscribe()`).
	 */
	public static function updatePass(Sale $e, \pass\Pass $ePass): void {

		$e['pass'] = $ePass;

		Sale::model()
			->select(['pass'])
			->update($e);

	}

	/**
	 * Pose sur les commandes de ces livraisons la fiche client que la liste groupe, celle de la
	 * structure qui tient la boutique. Elle est vide sur une vente née d'une boutique personnelle,
	 * où la fiche du client est déjà celle de la structure.
	 *
	 * Une écriture de masse garde un tableau de valeurs : `update()` sur un élément porteur d'un id
	 * ajouterait `AND id = <id>` et ne toucherait qu'une ligne.
	 */
	public static function updateSharedCustomerByDates(\Collection $cDate): void {

		if($cDate->empty()) {
			return;
		}

		Sale::model()
			->whereShopDate('IN', $cDate)
			->whereProfile(Sale::SALE)
			->update([
				'sharedCustomer' => new \Sql(Sale::model()->field('customer'))
			]);

	}

	public static function updateSharedCustomer(Customer $eCustomerFrom, Customer $eCustomerTo): void {

		Sale::model()
			->whereSharedCustomer($eCustomerFrom)
			->update(['sharedCustomer' => $eCustomerTo]);

	}

	/**
	 * Changer le client d'une vente. Sur une vente scellée par un appareil, l'ancien client se trace : le client
	 * scellé d'une telle vente est celui que nomme la plus ancienne ligne `sale-customer-dropped` ou
	 * `sale-customer-changed` de son historique, par l'id qui suit `Customer #` ou par `Customer none` pour aucun,
	 * et sans ligne son client actuel.
	 */
	public static function updateCustomer(Sale $e, Customer $eCustomer): void {

		Sale::model()->beginTransaction();

		// Une vente de caisse se relit sous verrou, dans un élément à part : l'appelant qui construit `customer` par
		// build() a déjà remplacé l'ancien client sur l'élément, et sous REPEATABLE READ une lecture simple rendrait
		// l'instantané d'avant un paiement concurrent. Une vente qui n'est pas de caisse ne peut pas le devenir
		if($e->isMarketSale()) {

			$eSaleLocked = Sale::model()
				->select(['profile', 'customer', 'preparationStatus', 'discountPercent', 'marketSeal'])
				->whereId($e['id'])
				->getForUpdate();

		} else {
			$eSaleLocked = new Sale();
		}

		$properties = ['customer'];

		$e['customer'] = $eCustomer;

		if(
			// La remise du client ne s'applique qu'à une vente de caisse en cours et encore sans remise : une vente payée
			// changerait de total, et ses règlements ne la solderaient plus
			$eSaleLocked->notEmpty() and
			$eSaleLocked->isMarketSale() and
			$eSaleLocked['preparationStatus'] === Sale::DRAFT and
			$eSaleLocked['discountPercent'] === 0 and
			$eCustomer->notEmpty() and
			$eCustomer['discount']
		) {

			$e['oldDiscountPercent'] = $e['discountPercent'];
			$e['oldDiscountValue'] = $e['discountValue'];

			$e['discountPercent'] = $eCustomer['discount'];
			$properties[] = 'discountPercent';

		}

		self::update($e, $properties);

		if(
			$eSaleLocked->notEmpty() and
			$eSaleLocked['marketSeal'] !== NULL
		) {

			$comment = $eSaleLocked['customer']->empty() ? 'Customer none' : 'Customer #'.$eSaleLocked['customer']['id'];

			HistoryLib::createByElement($e, 'sale-customer-changed', $comment);

		}

		Pdf::model()
			->whereSale($e)
			->delete();

		Item::model()
			->whereSale($e)
			->update([
				'customer' => $eCustomer,
			]);

		\payment\PaymentTransactionLib::updateCustomer($e, $eCustomer);

		self::notify('saleCustomerUpdated', $e, $eCustomer);

		Sale::model()->commit();

	}

	public static function deleteCollection(\Collection $cSale): void {

		foreach($cSale as $eSale) {
			self::delete($eSale);
		}

	}

	public static function delete(Sale $e): void {

		$e->expects([
			'id', 'structure', 'profile',
			'shopDate',
		]);

		Sale::model()->beginTransaction();

			// Sous le verrou de la vente, que le prestataire du TPE prend avant de réserver un envoi : aucun ne naît
			// entre la lecture de l'attente et la suppression
			$e->merge(
				Sale::model()
					->select('preparationStatus', 'paymentStatus', 'secured', 'document', 'duplicateOf', 'sharedParent')
					->whereId($e['id'])
					->getForUpdate()
			);

			if(
				$e->acceptDelete() and
				self::isReaderCheckoutable($e) and
				\payment\TerminalLib::isSentBySale($e)
			) {
				Sale::model()->commit();
				Sale::fail('readerCheckoutSent', [$e]);
				return;
			}

			$deleted = $e->acceptDelete();

			// Un service d'appareil et une mise de côté sont signés sous leur marché, et la suppression laisserait leur
			// trace sans marché. Aucun ne naît pendant : un marché qui se supprime ne vend pas, et la prise comme
			// l'envoi le refusent sous son verrou
			if(
				$deleted and
				$e->isMarket() and
				(
					MarketDevice::model()->whereMarket($e)->exists() or
					MarketDeviceSetAside::model()->whereMarket($e)->exists()
				)
			) {
				Sale::model()->commit();
				Sale::fail('market.devices');
				return;
			}

			if($deleted) {

				\payment\LinkLib::deleteByElement($e);

				// Lues avant que les lignes qui les nomment disparaissent
				$cSubscription = \amap\SaleLib::getSubscriptionsBySales(new \Collection([$e]));

				Sale::model()->delete($e);

				Item::model()
					->whereSale($e)
					->delete();

				HistoryLib::deleteBySaleLinked($e);

				\amap\SubscriptionPaymentLib::recalculateBySubscriptions($cSubscription);

				if($e->isMarket()) {

					$cSaleMarket = Sale::model()
						->select('id')
						->whereStructure($e['structure'])
						->whereMarketParent($e)
						->getCollection();

					Sale::model()
						->whereId('IN', $cSaleMarket)
						->update([
							'profile' => Sale::SALE,
							'marketParent' => NULL
						]);

					Item::model()
						->whereSale('IN', $cSaleMarket)
						->update([
							'parent' => NULL
						]);

				}

				if($e->isMarketSale()) {
					MarketLib::updateSaleMarket($e['marketParent']);
					self::recalculate($e['marketParent']);
				}

				if($e->isSale()) {
					StockSaleLib::deleteBySale($e);
				}

				if($e->isComposition()) {
					self::reorderComposition($e);
					self::recalculateCompositionLeft($e);
				}

				if($e['sharedParent']->notEmpty()) {
					\shop\SaleLib::synchronizeShared($e);
				}

				\payment\PaymentTransactionLib::deleteAll($e, recalculate: FALSE);

			}

		Sale::model()->commit();

		// Dans la transaction d'un appelant, le recalcul lirait sa vue : c'est à lui de synchroniser après la sienne
		if(
			$deleted and
			$e->isMarketSale() and
			Sale::model()->inTransaction() === FALSE
		) {
			MarketLib::synchronizeSaleMarket($e['marketParent']);
		}

		if($deleted) {

			$saleIds = [$e['id']];

			if($e['duplicateOf']->notEmpty()) {
				$saleIds[] = $e['duplicateOf']['id'];
			}

			ExternalRegisterLib::synchronizeSales($e['structure'], $saleIds);

		}

	}

	public static function delegateIngredients(string $deliveredAt, string $propertyParent): SaleModel {

		return self::whereCompositionAt(Sale::model(), $deliveredAt)
			->select([
				'id',
				'cItem' => new ItemModel()
					->select(Item::getSelection())
					->sort([
						'name' => SORT_ASC,
						'id' => SORT_ASC
					])
					->delegateCollection('sale')
			])
			->delegateProperty('compositionOf', 'cItem', fn($value) => $value ?? new \Collection(), propertyParent: $propertyParent);

	}

	/** La composition d'un panier qui vaut le jour donné : la dernière commencée ce jour-là ou avant, pas encore finie. */
	public static function whereCompositionAt(SaleModel $mSale, string $date): SaleModel {

		return $mSale
			->whereDeliveredAt('<=', $date)
			->or(
				fn() => $this->whereCompositionEndAt(NULL),
				fn() => $this->whereCompositionEndAt('>=', $date)
			);

	}

	/**
	 * Pour chaque produit composé et chaque date, si une composition d'au moins une ligne vaut ce
	 * jour-là : ce que `delegateIngredients()` dirait date par date, en une requête pour toute la
	 * période et sans lire les lignes. Une composition sans ligne compte pour absente, comme la liste
	 * vide que le délégué rendrait.
	 *
	 * @return array<int, array<string, bool>> par identifiant de produit, puis par date
	 */
	public static function getHasIngredientsByDates(\Collection $cProduct, array $dates): array {

		$values = [];

		foreach($cProduct as $eProduct) {
			$values[$eProduct['id']] = array_fill_keys($dates, FALSE);
		}

		if($values === [] or $dates === []) {
			return $values;
		}

		$cSale = Sale::model()
			->select(['compositionOf', 'deliveredAt', 'compositionEndAt'])
			->whereCompositionOf('IN', array_keys($values))
			->whereDeliveredAt('<=', max($dates))
			->or(
				fn() => $this->whereCompositionEndAt(NULL),
				fn() => $this->whereCompositionEndAt('>=', min($dates))
			)
			->where(new ItemModel()->whereSale(new \Sql('m1.id'))->existsSql())
			->getCollection();

		foreach($cSale as $eSale) {

			foreach($dates as $date) {

				if(
					$eSale['deliveredAt'] <= $date and
					($eSale['compositionEndAt'] === NULL or $eSale['compositionEndAt'] >= $date)
				) {
					$values[$eSale['compositionOf']['id']][$date] = TRUE;
				}

			}

		}

		return $values;

	}

	public static function updateShipping(Sale $e): void {

		$eProductShipping = \product\ProductLib::getShippingByStructure($e['structure']);
		$eItemShipping = Item::model()
			->select(ItemElement::getSelection())
			->whereSale($e)
			->whereProduct($eProductShipping)
			->get();

		if($e['shipping'] === NULL) {

			if($eItemShipping->notEmpty()) {
				ItemLib::deleteShipping($eItemShipping);
			}

		} else {

			if($eItemShipping->empty()) {

				$eItemShipping = new \selling\Item([
					'sale' => $e,
					'structure' => $e['structure']
				]);

				ItemLib::createShipping($eItemShipping, $eProductShipping);

			} else {

				$eItemShipping['sale'] = $e;
				$eItemShipping['structure'] = $e['structure'];
				$eItemShipping['product'] = $eProductShipping;
				$eItemShipping['unitPrice'] = $e['shipping'];

				if($e['shippingVatRate'] !== NULL) {

					$eItemShipping['vatRate'] = $e['shippingVatRate'];

					\selling\ItemLib::update($eItemShipping, ['unitPrice', 'vatRate']);

				} else {
					\selling\ItemLib::update($eItemShipping, ['unitPrice']);
				}


			}

		}

	}

	/**
	 * `$fillMethod` reporte l'écart sur le règlement de la caisse en ligne. Une vente envoyée entière s'en passe :
	 * ses règlements sont ceux que l'appareil a scellés, et ils doivent solder le total arrondi tel quel.
	 */
	public static function round(Sale $eSale, bool $fillMethod = TRUE): void {

		Sale::model()->beginTransaction();

			self::recalculateRounded($eSale);

			if($fillMethod) {
				\payment\PaymentMarketLib::fillMethod($eSale);
			}

		Sale::model()->commit();

	}

	/**
	 * Une vente de caisse en cours d'une structure qui arrondit automatiquement se recalcule arrondie
	 * (`recalculateRounded()`). Une vente d'appareil s'arrondit sur l'appareil, qui la scelle avec son total.
	 */
	private static function acceptRoundAuto(Sale $e): bool {

		if(
			$e->isMarketSale() === FALSE or
			$e['marketDevice']->notEmpty() or
			$e['structure']->conf(Configuration::class)['marketRoundAuto'] === FALSE
		) {
			return FALSE;
		}

		// L'état se relit en base : les appelants de `recalculate()` passent des sélections qui ne le portent pas
		$eSaleState = Sale::model()
			->select(['profile', 'closed', 'invoice', 'preparationStatus'])
			->whereId($e)
			->get();

		return ($eSaleState->notEmpty() and $eSaleState->isOpen());

	}

	/**
	 * La vente recalculée sur la seule remise du vendeur, puis arrondie aux dix centimes inférieurs. L'arrondi d'avant,
	 * gardé à part dans `discountRound`, se retire d'abord : laissé dans la remise, le suivant s'y ajouterait, et le
	 * total descendrait d'un recalcul à l'autre.
	 */
	private static function recalculateRounded(Sale $eSale): void {

		$eSaleDiscount = Sale::model()
			->select(['discountValue', 'discountRound'])
			->whereId($eSale)
			->get();

		$eSale['discountValue'] = max(0.0, round($eSaleDiscount['discountValue'] - $eSaleDiscount['discountRound'], 2));
		$eSale['discountRound'] = 0.0;

		if($eSaleDiscount['discountRound'] > 0.0) {
			Sale::model()->update($eSale, $eSale->extracts(['discountValue', 'discountRound']));
		}

		self::recalculate($eSale, TRUE, round: FALSE);

		$cItem = self::getItemsForRound($eSale);
		$discountValue = self::getRoundDiscountValue($eSale, $cItem);

		if($discountValue === $eSale['discountValue']) {
			return;
		}

		$eSale['discountRound'] = round($discountValue - $eSale['discountValue'], 2);
		$eSale['discountValue'] = $discountValue;
		$eSale['discountPercentCalculated'] = self::recalculatePercentCalculated($eSale, $cItem);

		Sale::model()->update($eSale, $eSale->extracts(['discountValue', 'discountRound', 'discountPercentCalculated']));

		self::recalculate($eSale, TRUE, round: FALSE);

	}

	/**
	 * Une vente de boutique d'un client professionnel passe hors taxes sur une date pour les particuliers
	 * (`\shop\SaleLib::convertForCustomer()`), et son total toutes taxes comprises, recalculé sur les lignes hors taxes et
	 * la TVA de chaque taux, peut dépasser de quelques centimes la somme que la boutique a affichée, `$target`. Une
	 * remise en euros absorbe ce dépassement, au plus `$excessMax` : un écart plus grand ne vient pas de l'arrondi
	 * de la conversion, et un total plus bas reste tel quel (décidé le 2026-12-10).
	 */
	public static function absorbExcess(Sale $eSale, float $target, float $excessMax): void {

		$eSale->expects(['priceIncludingVat', 'discountValue']);

		$excess = round($eSale['priceIncludingVat'] - $target, 2);

		if(
			$excess <= 0.0 or
			$excess > $excessMax
		) {
			return;
		}

		$cItem = self::getItemsForRound($eSale);

		$eSale['discountValue'] = self::getDiscountValueForTarget($eSale, $cItem, $target);
		$eSale['discountPercentCalculated'] = self::recalculatePercentCalculated($eSale, $cItem);

		Sale::model()->beginTransaction();

			Sale::model()->update($eSale, $eSale->extracts(['discountValue', 'discountPercentCalculated']));

			self::recalculate($eSale, TRUE);

		Sale::model()->commit();

	}

	/**
	 * Le total que `round()` écrirait, posé sur la vente sans rien écrire : le bouton qui le propose annonce ce total, qui
	 * finit un centime sous les dix centimes visés quand le total arrondi de chaque taux de TVA les saute.
	 */
	public static function applyRound(Sale $eSale): void {

		$eSale->expects(['priceIncludingVat', 'discountValue']);

		$target = floor($eSale['priceIncludingVat'] * 10) / 10;

		if($eSale['priceIncludingVat'] <= $target) {
			$eSale['priceRounded'] = $eSale['priceIncludingVat'];
			return;
		}

		$cItem = self::getItemsForRound($eSale);

		$eSaleRound = clone $eSale;
		$eSaleRound['discountValue'] = self::getRoundDiscountValue($eSale, $cItem);

		self::applyDiscount($eSaleRound, $cItem, TRUE);
		self::fillTotals($eSaleRound, $cItem);

		$eSale['priceRounded'] = $eSaleRound['priceIncludingVat'];

	}

	private static function getItemsForRound(Sale $eSale): \Collection {

		return Item::model()
			->select(ItemElement::getSelection())
			->whereSale($eSale)
			->whereIngredientOf(NULL)
			->sort([
				'id' => SORT_ASC
			])
			->getCollection();

	}

	/**
	 * La remise en euros qui descend le total de la vente aux dix centimes inférieurs : la première, centime après
	 * centime, dont le total ne dépasse plus celui visé, calculée sur des copies sans rien écrire. Le total arrondi de
	 * chaque taux de TVA peut sauter le total visé, et la vente finit alors un centime en dessous. La remise ne monte
	 * ni au-delà de ce qu'elle peut porter (`getDiscountValueMax()`), ni de plus de `ROUND_CENTS` centimes. Jumelle :
	 * `SellingMarketCalculation.roundSale()`.
	 */
	private static function getRoundDiscountValue(Sale $eSale, \Collection $cItem): float {
		return self::getDiscountValueForTarget($eSale, $cItem, floor($eSale['priceIncludingVat'] * 10) / 10);
	}

	/**
	 * La remise en euros qui descend le total de la vente à `$target` ou juste en dessous, sous les bornes de
	 * `getRoundDiscountValue()`, calculée sur des copies sans rien écrire.
	 */
	private static function getDiscountValueForTarget(Sale $eSale, \Collection $cItem, float $target): float {

		$discountValue = $eSale['discountValue'];

		if($eSale['priceIncludingVat'] <= $target) {
			return $discountValue;
		}

		$discountValueMax = self::getDiscountValueMax($eSale, $cItem);

		$eSaleRound = clone $eSale;
		$cItemRound = new \Collection();

		foreach($cItem as $key => $eItem) {
			$cItemRound[$key] = clone $eItem;
		}

		for($cents = 1; $cents <= self::ROUND_CENTS; $cents++) {

			$discountValueRound = round($eSale['discountValue'] + $cents / 100, 2);

			if($discountValueRound > $discountValueMax) {
				break;
			}

			$discountValue = $discountValueRound;

			$eSaleRound['discountValue'] = $discountValue;

			self::applyDiscount($eSaleRound, $cItemRound, TRUE);
			self::fillTotals($eSaleRound, $cItemRound);

			if($eSaleRound['priceIncludingVat'] <= $target) {
				break;
			}

		}

		return $discountValue;

	}

	public static function recalculatePercentCalculated(Sale $eSale, \Collection $cItem): float {

		if($eSale['discountPercent'] > 0 and $eSale['discountValue'] === 0.0) {
			return $eSale['discountPercent'];
		}

		$priceTotal = self::getDiscountBase($cItem);

		if($priceTotal === 0.0) {
			return 0;
		}

		$discount = 0;
		// Seule, la remise en pourcentage garde son taux exact
		if($eSale['discountPercent'] > 0) {
			$discount += ($eSale['discountValue'] > 0) ? self::getDiscountPercentValue($eSale['discountPercent'], $cItem, $priceTotal) : $priceTotal * $eSale['discountPercent'] / 100;
		}
		if($eSale['discountValue'] > 0) {
			$discount += $eSale['discountValue'];
		}

		return max(0, min(100, round($discount / $priceTotal * 100, 4)));

	}

	/**
	 * Ce que la remise en pourcentage retire à la base `$priceTotal` quand une remise en euros s'y ajoute, au centime,
	 * comme le total qui l'affiche : chaque ligne remisée au prix net de `ItemLib::recalculateNetPricing()`, leur somme
	 * arrondie au centime. Une remise de 1,185 € compterait sinon le demi-centime que le total a déjà arrondi, et
	 * l'arrondi aux dix centimes tomberait à côté. Jumelle : `SellingMarketCalculation.getDiscountPercentValue()`.
	 */
	private static function getDiscountPercentValue(int $discountPercent, \Collection $cItem, float $priceTotal): float {

		$priceDiscounted = 0.0;

		foreach($cItem as $eItem) {
			if($eItem->isInDiscountBase()) {
				$priceDiscounted += round($eItem['price'] * ((100 - $discountPercent) / 100), 4);
			}
		}

		return round($priceTotal - round($priceDiscounted, 2), 2);

	}

	/**
	 * La base de la remise : la somme des lignes qui la reçoivent (`Item::isInDiscountBase()`), sans arrondi, dans
	 * l'ordre des lignes. Jumelle : `SellingMarketCalculation.getDiscountBase()`.
	 */
	public static function getDiscountBase(\Collection $cItem): float {
		return (float)$cItem->find(fn(Item $eItem) => $eItem->isInDiscountBase())->sum('price');
	}

	/**
	 * Les lignes d'une vente écrite qui comptent pour sa remise, dans l'ordre où `recalculate()` les additionne. Les
	 * ingrédients d'une composition suivent leur ligne, qui seule est remisée.
	 */
	public static function getItemsForDiscountBase(Sale $e): \Collection {

		return Item::model()
			->select(['discountable', 'unitPrice', 'price'])
			->whereSale($e)
			->whereIngredientOf(NULL)
			->sort([
				'id' => SORT_ASC
			])
			->getCollection();

	}

	/**
	 * La base de la remise de la vente écrite, arrondie au centime, que la vente montre sous sa remise : le montant
	 * avant remise y compterait les consignes et les articles non remisables.
	 */
	public static function applyDiscountBase(Sale $e): void {

		$e->expects(['discountPercent', 'discountValue']);

		if(
			$e['discountPercent'] > 0 or
			$e['discountValue'] > 0
		) {
			$e['discountBase'] = round(self::getDiscountBase(self::getItemsForDiscountBase($e)), 2);
		} else {
			$e['discountBase'] = NULL;
		}

	}

	/**
	 * Recalculer la TVA et les prix de la vente en fonction des items
	 */
	public static function recalculate(Sale $e, bool $forceCalculateDiscount = FALSE, bool $round = TRUE): void {

		$e->expects([
			'structure', 'profile',
			'discountPercent', 'discountValue', 'taxes',
			'shipping', 'shippingVatRate',
			// Lues par la signature d'une vente envoyée par un appareil (getSignatureData())
			'marketDevice', 'marketSequence', 'marketSeal', 'soldAt', 'duplicateOf', 'createdBy',
			// La commande collective du client totalise les ventes de ses producteurs : elle suit chaque montant recalculé ici
			'sharedParent'
		]);

		if(
			$round and
			self::acceptRoundAuto($e)
		) {
			self::recalculateRounded($e);
			return;
		}

		$cItem = self::getCompositionItems($e);

		if($e->isComposition()) {
			self::recalculateComposition($e, $cItem);
		}

		$newValues = [
			'items' => $cItem->count(),
			'crc32' => NULL,
			'nature' => NULL,
			'vat' => 0.0,
			'vatByRate' => [],
			'organic' => FALSE,
			'conversion' => FALSE,
			'priceInitial' => NULL,
			'priceIncludingVat' => NULL,
			'priceExcludingVat' => NULL,
			'discountPercentCalculated' => 0.0,
		];
		$newProperties = array_keys($newValues);

		$e->merge($newValues);

		// Plus rien dans la vente : ce qui reste réglé devient un trop-perçu
		if($cItem->empty()) {

			self::recalculatePayment($e, $newProperties);

			Sale::model()
				->select($newProperties)
				->update($e);

			if($e['secured']) {
				self::sign($e, $cItem);
			}

			self::synchronizeSharedParent($e);

			return;

		}

		$hash = '';

		self::recalculateShipping($e, $cItem, $newProperties);

		if(self::applyDiscount($e, $cItem, $forceCalculateDiscount)) {
			ItemLib::updateNetPricingCollection($cItem);
		}

		// Add items
		foreach($cItem as $eItem) {

			$hash .= json_encode($eItem->extracts(['name', 'additional', 'origin', 'nature', 'packaging', 'unit', 'unitPrice', 'unitPriceInitial', 'discount', 'number', 'price', 'vatRate'], fn($value) => ($value instanceof \Element) ? ($value['id'] ?? NULL) : $value));

			if($eItem['organic'] === \structure\Structure::YES) {
				$e['organic'] = TRUE;
			} else if($eItem['organic'] === \structure\Structure::CONVERSION) {
				$e['conversion'] = TRUE;
			}

			if($eItem['nature'] === Item::GOOD) {
				$e['nature'] = ($e['nature'] === Sale::SERVICE) ? Sale::MIXED : Sale::GOOD;
			} else if($eItem['nature'] === Item::SERVICE) {
				$e['nature'] = ($e['nature'] === Sale::GOOD) ? Sale::MIXED : Sale::SERVICE;
			}

			// On applique la remise commerciale, dont celle qu'un avoir reprend de sa vente (`getCreditNoteDiscountPercent()`)
			if($e['discountPercent'] > 0 or $e['discountValue'] > 0 or $e['discountPercentCalculated'] > 0) {

				$e['priceInitial'] ??= 0;
				$e['priceInitial'] = round($e['priceInitial'] + $eItem['price'], 2);

			}

		}

		if($e['discountValue'] > 0) {
			self::limitDiscountValue($e, $cItem);
			$newProperties[] = 'discountValue';
		}

		self::fillTotals($e, $cItem);

		$hash .= json_encode($e->extracts($newProperties));
		$e['crc32'] = crc32($hash);

		self::recalculatePayment($e, $newProperties);

		if($e['profile'] !== Sale::MARKET) {
			ItemLib::balanceNetPricing($e, $cItem);
		}

		ItemLib::synchronizeIngredientsPricing($cItem);

		Sale::model()
			->select($newProperties)
			->update($e);

		if($e['secured']) {
			self::sign($e, $cItem);
		}

		self::synchronizeSharedParent($e);

	}

	/**
	 * La remise écrite est celle qui a porté : jamais au-delà de sa base, ni négative quand la base l'est, sur un avoir.
	 * Un avoir de caisse qui rend des articles ne porte qu'une remise en pourcentage (`applyDiscount()`).
	 */
	private static function limitDiscountValue(Sale $e, \Collection $cItem): void {

		if($e['discountValue'] > 0) {
			$e['discountValue'] = min(self::getDiscountValueMax($e, $cItem), $e['discountValue']);
		}

	}

	/** La remise en euros la plus forte que la vente peut porter, jamais négative (`limitDiscountValue()`). */
	private static function getDiscountValueMax(Sale $e, \Collection $cItem): float {

		$discountBase = self::getItemsReturned($e, $cItem)->empty() ? self::getDiscountBase($cItem) : 0.0;

		return max(0.0, round($discountBase, 2));

	}

	/**
	 * La remise de la vente posée sur ses articles, sans rien écrire : le pourcentage qu'elle représente, puis le
	 * prix net de chaque article. Rend `FALSE` quand la vente ne se remise pas, ses articles gardant alors le prix
	 * net qu'ils portent.
	 */
	public static function applyDiscount(Sale $e, \Collection $cItem, bool $force = FALSE): bool {

		$cItemReturned = self::getItemsReturned($e, $cItem);
		$discountPercentCreditNote = self::getCreditNoteDiscountPercent($e, $cItemReturned);

		if(
			$e->isMarket() or (
				$discountPercentCreditNote === NULL and
				$e['discountPercent'] <= 0 and
				$e['discountValue'] <= 0 and
				$force === FALSE
			)
		) {
			return FALSE;
		}

		$e['discountPercentCalculated'] = $discountPercentCreditNote ?? self::recalculatePercentCalculated($e, $cItem);
		$cItem->setColumn('sale', $e);

		// Sur un avoir de caisse, la remise de la vente ne va qu'aux articles rendus : un article vendu en échange ne
		// prend que la remise en pourcentage posée sur l'avoir
		foreach($cItem as $eItem) {

			$discountPercent = ($cItemReturned->empty() or $eItem['price'] < 0.0) ?
				NULL :
				(float)$e['discountPercent'];

			ItemLib::recalculateNetPricing($eItem, $discountPercent);

		}

		return TRUE;

	}

	/**
	 * Les lignes d'un avoir de caisse qui rendent un article de sa vente et reçoivent sa remise (`Item::isInDiscountBase()`),
	 * au montant négatif : une ligne au montant positif vend un article en échange. Une copie par « Dupliquer » porte
	 * aussi `duplicateOf`, et rien ne la distingue d'un avoir : ses lignes négatives sont tenues pour rendues.
	 */
	private static function getItemsReturned(Sale $e, \Collection $cItem): \Collection {

		if(
			$e->isMarketSale() === FALSE or
			$e['duplicateOf']->empty()
		) {
			return new \Collection();
		}

		return $cItem->find(fn(Item $eItem) => (
			$eItem->isInDiscountBase() and
			$eItem['price'] < 0.0
		));

	}

	/**
	 * La remise d'un avoir de caisse, en pourcentage de ce qu'il rend (`$cItemReturned`) : celle qui a porté sur sa vente,
	 * remise en euros et arrondi compris, telle que `recalculatePercentCalculated()` l'y a convertie, donc au prorata
	 * (décidé le 2026-11-19). Elle ne va qu'aux lignes rendues, jamais à un article vendu en échange (`applyDiscount()`).
	 * La remise en euros de l'avoir ne porte pas (`recalculate()`), et une remise en pourcentage plus forte posée sur
	 * l'avoir l'emporte : il rend alors moins. Rend NULL pour toute autre vente, dont la remise se calcule sur ses propres
	 * valeurs.
	 */
	private static function getCreditNoteDiscountPercent(Sale $e, \Collection $cItemReturned): ?float {

		if($cItemReturned->empty()) {
			return NULL;
		}

		$discountPercentOrigin = Sale::model()
			->whereId($e['duplicateOf'])
			->getValue('discountPercentCalculated');

		return max($discountPercentOrigin, (float)$e['discountPercent']);

	}

	/**
	 * Les totaux de la vente, taux de TVA par taux de TVA, d'après le prix net de ses articles, sans rien écrire.
	 */
	public static function fillTotals(Sale $e, \Collection $cItem): void {

		$e->merge([
			'vat' => 0.0,
			'priceIncludingVat' => 0.0,
			'priceExcludingVat' => 0.0,
			'vatByRate' => self::getVatByRate($cItem, $e['taxes']),
		]);

		foreach($e['vatByRate'] as ['amountIncludingVat' => $priceIncludingVat, 'amountExcludingVat' => $priceExcludingVat, 'vat' => $vat]) {
			$e['vat'] = round($e['vat'] + $vat, 2);
			$e['priceIncludingVat'] = round($e['priceIncludingVat'] + $priceIncludingVat, 2);
			$e['priceExcludingVat'] = round($e['priceExcludingVat'] + $priceExcludingVat, 2);
		}

	}

	private static function synchronizeSharedParent(Sale $e): void {

		if($e['sharedParent']->notEmpty()) {
			\shop\SaleLib::synchronizeShared($e);
		}

	}

	public static function getVatByRate(\Collection $cItem, string $taxes): array {

		$metadata = [];

		foreach($cItem as $eItem) {

			$metadata[(string)$eItem['vatRate']] ??= [
				'priceIncludingVat' => 0.0,
				'priceExcludingVat' => 0.0,
			];
			$metadata[(string)$eItem['vatRate']]['priceIncludingVat'] += $eItem['netPriceIncludingVat'];
			$metadata[(string)$eItem['vatRate']]['priceExcludingVat'] += $eItem['netPriceExcludingVat'];

		}

		$vatByRate = [];

		foreach($metadata as $vatRate => ['priceIncludingVat' => $priceIncludingVat, 'priceExcludingVat' => $priceExcludingVat]) {

			$priceIncludingVat = round($priceIncludingVat, 2);
			$priceExcludingVat = round($priceExcludingVat, 2);

			$vatByRate[] = [
				'vatRate' => (float)$vatRate,
				'amount' => match($taxes) {
					Sale::INCLUDING => $priceIncludingVat,
					Sale::EXCLUDING => $priceExcludingVat
				},
				'amountIncludingVat' => $priceIncludingVat,
				'amountExcludingVat' => $priceExcludingVat,
				'vat' => round($priceIncludingVat - $priceExcludingVat, 2)
			];

		}

		return $vatByRate;

	}

	protected static function recalculatePayment(Sale $e, array &$newProperties): void {

		if($e['paymentAmount'] > 0) {

			$newProperties[] = 'paymentStatus';

			// Une vente sans article n'a pas de total (`recalculate()`)
			$priceIncludingVat = (float)$e['priceIncludingVat'];

			if($priceIncludingVat > $e['paymentAmount']) {
				$e['paymentStatus'] = Sale::PARTIAL_PAID;
			} else if($priceIncludingVat < $e['paymentAmount']) {
				$e['paymentStatus'] = Sale::OVERPAID;
			} else {
				$e['paymentStatus'] = Sale::PAID;
			}

		}

	}

	protected static function recalculateShipping(Sale $e, \Collection $cItem, array &$newProperties): void {

		if(
			$e['shipping'] !== NULL and
			$e['shippingVatRate'] === NULL
		) {

			$eProductShipping = \product\ProductLib::getShippingByStructure($e['structure']);
			// La ligne de la collection elle-même : les totaux de la vente se calculent ensuite sur elle, au taux posé ici
			$eItemShipping = $cItem->find(fn($eItem) => $eItem['product']->is($eProductShipping), limit: 1, clone: FALSE, default: new Item());

			if($eItemShipping->empty()) {
				throw new \Exception('Missing shipping item in sale '.$e['id']);
			}

			$calculatedVatRate = self::getShippingVatRate($e, $cItem);

			// Le taux de TVA a changé sur la livraison
			if($calculatedVatRate !== $eItemShipping['vatRate']) {

				$eItemShipping['sale'] = $e;
				$eItemShipping['vatRate'] = $calculatedVatRate;

				ItemLib::recalculateShipping($eItemShipping);

			}

		}

	}

	/**
	 * Le taux de TVA de la livraison d'une vente qui n'en fixe pas : celui que la structure a choisi, ou à défaut le plus
	 * bas de ses articles, plafonné au taux normal.
	 */
	public static function getShippingVatRate(Sale $e, \Collection $cItem): float {

		if($e['structure']->conf(Configuration::class)['defaultVatShipping'] !== NULL) {
			return \product\ProductSetting::getVatRate($e['structure'], $e['structure']->conf(Configuration::class)['defaultVatShipping']);
		}

		$eProductShipping = \product\ProductLib::getShippingByStructure($e['structure']);
		$calculatedVatRate = \product\ProductSetting::getStandardVatRate($e['structure']);

		foreach($cItem as $eItem) {

			if($eItem['product']->is($eProductShipping) === FALSE) {
				$calculatedVatRate = min($calculatedVatRate, $eItem['vatRate']);
			}

		}

		return $calculatedVatRate;

	}

	public static function closeMarket(Sale $eSale): void {

		if($eSale->isMarket() === FALSE) {
			throw new \UnsupportedException();
		}

		$now = Sale::model()->now();

		// Les ventes annulées par la clôture se sécurisent et se signent comme les autres : leur annulation est
		// une donnée d'encaissement enregistrée (BOI-TVA-DECLA-30-10-30, § 90)
		$cSaleSecured = Sale::model()
			->select('id')
			->whereStructure($eSale['structure'])
			->whereMarketParent($eSale)
			->whereSecured(FALSE)
			->option('for-update')
			->getCollection();

		if($cSaleSecured->notEmpty()) {

			Sale::model()
				->whereId('IN', $cSaleSecured)
				->update([
					'secured' => TRUE,
					'securedAt' => $now,
				]);

			foreach($cSaleSecured as $eSaleSecured) {
				self::signSecured($eSaleSecured);
			}

		}

		Sale::model()
			->whereStructure($eSale['structure'])
			->whereMarketParent($eSale)
			->whereClosed(FALSE)
			->update([
				'closed' => TRUE,
				'closedAt' => $now,
				'closedBy' => \user\ConnectionLib::getOnline()
			]);

		\payment\PaymentMarketLib::updateAggregation($eSale);

	}

	public static function secure(Sale $eSale): void {

		if($eSale->acceptSecuring() === FALSE) {
			return;
		}

		$properties = [];
		self::fillSecured($eSale, $properties);

		Sale::model()->beginTransaction();

		Sale::model()
			->select($properties)
			->update($eSale);

		self::signSecured($eSale);

		Sale::model()->commit();

	}

	/** `$eUser` signe la clôture à la place du compte connecté, quand il n'est pas vide. */
	public static function close(Sale $eSale, \user\User $eUser = new \user\User()): void {

		$eSale->expects(['type', 'closed', 'secured']);

		$properties = ['closed', 'closedAt', 'closedBy'];

		$eSale['closed'] = TRUE;
		$eSale['closedAt'] = Sale::model()->now();
		$eSale['closedBy'] = $eUser->empty() ? \user\ConnectionLib::getOnline() : $eUser;

		if($eSale->acceptSecuring()) {
			self::fillSecured($eSale, $properties);
		}

		Sale::model()->beginTransaction();

		$affected = Sale::model()
			->select($properties)
			->whereClosed(FALSE)
			->update($eSale);

		if(
			$affected > 0 and
			in_array('secured', $properties)
		) {
			self::signSecured($eSale);
		}

		Sale::model()->commit();

	}

	/**
	 * La vente se signe relue : `controlSignatures()` recalcule le maillon depuis la vente telle qu'en base, et
	 * l'élément de l'appelant peut porter moins, ou autre chose, que ce qui vient d'être écrit.
	 */
	private static function signSecured(Sale $e): void {

		self::sign(self::getById($e['id']));

	}

	public static function sign(Sale $eSale, ?\Collection $cItem = NULL): void {

		\securing\SignatureLib::sign($eSale['structure'], \securing\Signature::SALE, $eSale['id'], self::getSignatureData($eSale, $cItem));

	}

	/**
	 * Vérifications
	 * - Statut
	 * - Montant
	 * - Modes de règlement
	 * - Remplacements de mode de règlement d'une vente de caisse, avec leur auteur et leur poste
	 */
	public static function getSignatureData(Sale $eSale, ?\Collection $cItem = NULL, ?\Collection $cPayment = NULL): array {

		// Les données peuvent être parfois déjà présentes
		$cPayment ??= \payment\PaymentTransactionLib::getAll($eSale);
		$cItem ??= ItemLib::getBySale($eSale);

		$paymentMethods = [];

		foreach((clone $cPayment)->sort('methodName') as $ePayment) {
			$paymentMethods[] = [
				'amountIncludingVat' => $ePayment['amountIncludingVat'],
				'methodName' => $ePayment['methodName'],
				'status' => $ePayment['status']
			];
		}

		$items = [];

		foreach((clone $cItem)->sort('id') as $eItem) {

			$items[] = [
				'name' => $eItem['name'],
				'quantity' => $eItem['number'] * ($eItem['packaging'] ?? 1),
				'unitPrice' => $eItem['unitPrice'],
				'price' => $eItem['price'],
				'vatRate' => $eItem['vatRate']
			];

		}

		$data = [
			'id' => $eSale['id'],
			'status' => $eSale['preparationStatus'],
			'amountIncludingVat' => $eSale['priceIncludingVat'],
			'transactionDate' => $eSale['securedAt'],
			'paymentDate' => $eSale['paidAt'],
			'paymentStatus' => $eSale['paymentStatus'],
			'paymentMethods' => $paymentMethods,
			'items' => $items
		];

		$eSale->expects(['marketDevice']);

		// Seule une vente envoyée par un appareil porte ces données : ajoutées à toutes, elles changeraient la
		// signature des ventes déjà signées, que controlSignatures() recalcule pour les vérifier
		if($eSale['marketDevice']->notEmpty()) {

			$eSale->expects(['marketSequence', 'soldAt']);

			$data['marketDevice'] = $eSale['marketDevice']['id'];
			$data['marketSequence'] = $eSale['marketSequence'];
			$data['soldAt'] = $eSale['soldAt'];

			$eSale->expects(['marketSeal']);

			// De même pour une vente envoyée entière, la seule à porter un sceau : les ventes signées avant elle
			// gardent leurs données
			if($eSale['marketSeal'] !== NULL) {

				$eSale->expects(['marketSoldAt', 'document']);

				$data['marketSeal'] = $eSale['marketSeal'];
				$data['marketSoldAt'] = $eSale['marketSoldAt'];
				$data['document'] = $eSale['document'];
				$data['paymentPaidAt'] = array_values($cPayment->getColumn('paidAt'));

			}

			$eSale->expects(['duplicateOf']);

			// Seul l'avoir d'un poste de caisse porte le lien vers la vente qu'il corrige : les ventes signées avant lui
			// gardent leurs données
			if($eSale['duplicateOf']->notEmpty()) {

				$eSale->expects(['createdBy']);

				$data['duplicateOf'] = $eSale['duplicateOf']['id'];
				$data['createdBy'] = $eSale['createdBy']['id'];

			}

		}

		// Seul un poste de caisse remplace le mode d'un règlement (`\payment\PaymentMarketLib::replaceMethod()`), et
		// les remplacements n'entrent qu'une fois l'un d'eux rattaché à son poste : ceux d'avant n'ont pas noté le leur,
		// et les ajouter changerait la signature des ventes qu'ils ont déjà signées
		if($eSale->isMarketSale()) {

			$paymentMethodReplaced = [];
			$hasMarketDevice = FALSE;

			foreach(HistoryLib::getPaymentMethodReplacedBySale($eSale) as $paymentId => $cHistory) {

				foreach($cHistory as $eHistory) {

					$paymentMethodReplaced[] = [
						'payment' => $paymentId,
						'methodName' => $eHistory['comment'],
						'replacedAt' => $eHistory['date'],
						'user' => $eHistory['user']->empty() ? NULL : $eHistory['user']['id'],
						'marketDevice' => $eHistory['marketDevice']->empty() ? NULL : $eHistory['marketDevice']['id']
					];

					if($eHistory['marketDevice']->notEmpty()) {
						$hasMarketDevice = TRUE;
					}

				}

			}

			if($hasMarketDevice) {
				$data['paymentMethodReplaced'] = $paymentMethodReplaced;
			}

		}

		return $data;

	}

	public static function controlSignatures(\structure\Structure $eStructure, Sale $eSale = new Sale()): void {

		\structure\StructureLib::connectDatabase($eStructure);

		$cSale = Sale::model()
			->select(SaleElement::getSelection())
			->whereStructure($eStructure)
			->whereId($eSale, if: $eSale->notEmpty())
			->whereSecured(TRUE)
			->recordset()
			->sort(['id' => SORT_ASC])
			->getCollection();

		$counter = 0;

		foreach($cSale as $eSale) {

			echo "\r".(++$counter).' verified';

			$eSignature = \securing\Signature::model()
				->select(\securing\Signature::getSelection())
				->whereSource(\securing\Signature::SALE)
				->whereReference($eSale['id'])
				->sort([
					'id' => SORT_DESC
				])
				->get();

			if($eSignature->empty()) {
				echo "\r".'* Sale '.$eSale['id'].': No signature'."\n";
				continue;
			}

			$eSignature['data'] = serialize(self::getSignatureData($eSale));

			$hmac = \securing\SignatureLib::getHmac($eSignature);

			if($hmac !== $eSignature['hmac']) {
				echo "\r".'* Sale '.$eSale['id'].': '.$hmac.' expected, '.$eSignature['hmac'].' found'."\n";
			}

		}

		echo "\n";

	}

	public static function autoClosing(): void {

		// Clôture des caisses
		$cSale = Sale::model()
			->select(Sale::getSelection())
			->join(Configuration::model(), 'm1.structure = m2.structure')
			->whereProfile(Sale::MARKET)
			->wherePreparationStatus(Sale::SELLING)
			->where(new \Sql('GREATEST(COALESCE(DATE(statusAt), "0000-00-00"), COALESCE(deliveredAt, "0000-00-00")) < NOW() - INTERVAL m2.marketSaleClosing DAY'))
			->getCollection();

		MarketLib::closeExpiredCollection($cSale);

	}

}
?>
