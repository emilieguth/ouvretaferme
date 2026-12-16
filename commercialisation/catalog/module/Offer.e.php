<?php
namespace catalog;

class Offer extends OfferElement {

	const STOCK_STATE_OUT = 'out';
	const STOCK_STATE_LOW = 'low';
	const STOCK_STATE_QUANTITY = 'quantity';

	public static function getSelection(): array {

		return parent::getSelection() + [
			'product' => \product\Product::getSelection(),
			'date' => ['structure', 'type', 'catalogs', 'status'],
			'catalog' => fn($e) => \catalog\CatalogLib::ask($e['catalog'], $e['structure'])
		];

	}

	/**
	 * La sélection d'une lecture d'offres de plusieurs structures, dont l'espèce des produits se complète
	 * ensuite par `\product\ProductLib::fillPlants()` (`Product::getSelectionWithoutPlant()`).
	 */
	public static function getSelectionWithoutPlant(): array {

		return [
			'product' => \product\Product::getSelectionWithoutPlant()
		] + self::getSelection();

	}

	public function getAvailable(): ?float {

		$this->expects([
			'catalog'
		]);

		switch($this['catalog']->getAvailability()) {

			case Catalog::CUSTOM :
				return $this['available'];

			case Catalog::STOCK :

				$stock = $this['product']['stock'];

				if($stock === NULL) {
					return NULL;
				} else {
					if($this['packaging'] !== NULL) {
						return (int)($stock / $this['packaging']);
					} else {
						return $stock;
					}
				}


		}

	}

	/**
	 * Ce que la boutique dit du stock de l'offre sur sa date : rupture, stock faible, quantité
	 * disponible, ou rien. Qui le lit sans panier, la page en décide (`shop\Date::stockWithoutBasket`).
	 * Une offre en rupture n'arrive ici que si la boutique la montre (`OfferLib::findAvailable()`,
	 * `outOfStock`).
	 */
	public function getStockState(\shop\Shop $eShop): ?string {

		$this->expects(['reallyAvailable', 'limitMax']);
		$eShop->expects(['accurateStock']);

		$displayAvailable = $this['reallyAvailable']['display'];

		if(
			$displayAvailable === NULL or
			(
				$this['limitMax'] !== NULL and
				$this['limitMax'] * \product\ProductSetting::STOCK_FACTOR <= $displayAvailable
			) or
			(
				$eShop['accurateStock'] === FALSE and
				$displayAvailable >= \product\ProductSetting::STOCK_LOW
			)
		) {
			return NULL;
		}

		if($displayAvailable <= 0) {
			return Offer::STOCK_STATE_OUT;
		}

		if(
			($this['limitMax'] !== NULL and $this['limitMax'] < $displayAvailable) or
			$eShop['accurateStock'] === FALSE
		) {
			return Offer::STOCK_STATE_LOW;
		}

		return Offer::STOCK_STATE_QUANTITY;

	}

	public function getTaxes(): string {
		return \selling\CustomerUi::getTaxes($this['type']);
	}

	/**
	 * Le prix unitaire de cette offre pour cette quantité.
	 *
	 * Le palier retenu est le dernier dont le seuil est atteint, et son prix s'applique à **toute**
	 * la quantité commandée, pas seulement aux unités au-delà du seuil. Une table vide rend le prix
	 * de l'offre : le prix unique d'aujourd'hui est le cas sans palier.
	 *
	 * Le seuil se compare à la quantité telle que le client la saisit, c'est-à-dire en colis quand
	 * l'offre en porte un : c'est le même nombre des deux côtés, il n'y a rien à convertir.
	 *
	 * Une grille de prix personnalisée n'a pas à être interrogée ici : `OfferLib::applyGrid()` vide
	 * la table quand elle s'applique.
	 */
	public function getPriceForNumber(float $number): float {

		$price = $this['price'];

		foreach($this->getEffectivePriceSteps() as $step) {

			if($number >= $step['from']) {
				$price = $step['price'];
			}

		}

		return $price;

	}

	/** Les paliers de cette offre qui s'appliquent vraiment, cf. `ProductLib::getEffectivePriceSteps()`. */
	public function getEffectivePriceSteps(): array {

		$this->expects(['price', 'priceSteps']);

		return \product\ProductLib::getEffectivePriceSteps($this['priceSteps'], $this['price']);

	}

	/**
	 * Le prix à barrer au-dessus de celui que cette quantité obtient, ou NULL quand rien ne le réduit.
	 *
	 * C'est la colonne `unitPriceInitial` de la ligne de vente, « le prix avant réduction » du
	 * module : franchir un palier est une réduction comme une autre, et la page de confirmation, la
	 * facture et la caisse la montrent alors comme elles montrent une remise.
	 *
	 * Une promotion posée par le producteur l'emporte comme prix d'origine : c'est elle, et non le
	 * prix courant, qui dit ce que le produit vaut sans réduction.
	 */
	public function getPriceInitialForNumber(float $number): ?float {

		$this->expects(['price', 'priceInitial', 'priceSteps']);

		if($this['priceInitial'] !== NULL) {
			return $this['priceInitial'];
		}

		return ($this->getPriceForNumber($number) === $this['price']) ? NULL : $this['price'];

	}

	/**
	 * Le blocage des commandes qui s'applique ici : `['days' => …, 'time' => …]`, le nombre de jours
	 * avant la livraison et l'heure de ce jour-là, ou NULL sans blocage.
	 *
	 * Il vit sur le produit et nulle part ailleurs : une contrainte de fabrication ne change pas
	 * d'un catalogue à l'autre, et le catalogue pouvait le redéfinir jusqu'au 2026-09-07 (arbitrage
	 * rendu ce jour-là, la redéfinition est retirée).
	 *
	 * La délégation reste plutôt que sept lectures de `$eOffer['product']` :
	 * elle porte l'`expects()` qui dit ce que la sélection doit charger.
	 */
	public function getPreparationDelay(): ?array {

		$this->expects(['product' => ['preparationDays', 'preparationTime']]);

		if($this['product']['preparationDays'] === NULL) {
			return NULL;
		}

		return [
			'days' => $this['product']['preparationDays'],
			'time' => $this['product']['preparationTime']
		];

	}

	/**
	 * L'instant où la commande de ce produit ferme sur cette livraison.
	 *
	 * NULL quand rien ne la ferme en avance : pas de blocage, ou une livraison qui ne dit pas quand
	 * elle livre. La borne se compte depuis `deliveryDate` : le délai couvre la fabrication, et
	 * c'est la livraison qu'elle doit tenir, pas la fermeture des commandes.
	 */
	public function getPreparationEndAt(\shop\Date $eDate): ?string {

		$eDate->expects(['deliveryDate']);

		$delay = $this->getPreparationDelay();

		if(
			$delay === NULL or
			$eDate['deliveryDate'] === NULL
		) {
			return NULL;
		}

		return date('Y-m-d', strtotime($eDate['deliveryDate'].' - '.$delay['days'].' days')).' '.$delay['time'];

	}

	/**
	 * Le moment de commander ce produit est-il passé sur cette livraison ?
	 */
	public function isPreparationClosed(\shop\Date $eDate): bool {

		$endAt = $this->getPreparationEndAt($eDate);

		return ($endAt !== NULL and $endAt < \Clock::datetime());

	}

	/**
	 * La carte de cette offre est-elle éteinte ?
	 *
	 * Fermée par le délai et rien de commandé : le client ne peut plus rien y faire. Une quantité
	 * déjà commandée la laisse allumée, avec son compteur borné à cette quantité, pour qu'il puisse
	 * encore la réduire — la limite ferme l'ajout, elle ne retire rien.
	 *
	 * Lit deux propriétés préparées par la page, `preparation` et `reallyAvailable` : elle ne vaut
	 * donc que pour une offre simple passée par `OfferLib::findAvailable()`. Une famille agrège l'état
	 * de ses variantes et n'a pas de disponibilité propre.
	 */
	public function isPreparationOff(): bool {

		$this->expects(['preparation', 'reallyAvailable']);

		return (
			$this['preparation']['closed'] and
			$this['reallyAvailable']['ordered'] <= 0
		);

	}

	/**
	 * Une offre de catalogue comme une offre posée sur une livraison hors catalogue : les deux
	 * portent leur source de prix, et l'écran leur propose le même cadenas.
	 *
	 * ⚠️ Le type de retour était `string` : Element::validate() ne refuse que sur `=== FALSE`, et un
	 * FALSE converti en `""` n'a jamais rien refusé. Une condition `catalog` non vide, restée sans
	 * effet pendant tout ce temps, a fermé les offres de livraison dès le passage en `bool`.
	 */
	public function acceptUpdatePriceSource(): bool {

		$this->expects(['product', 'variantOf', 'priceSource']);

		return $this->hasOwnPrice();

	}

	/**
	 * Cette offre est-elle la tête de famille d'un catalogue ?
	 *
	 * Une tête porte le contenant d'une famille de variantes. Elle tient ce qui vaut pour toute la
	 * famille dans ce catalogue, et ne se vend pas : le contenant n'accepte aucune vente
	 * (Product::acceptSell(), déjà appliqué par selling\Item::product.sellable), et aucune liste de
	 * produits vendables ne la propose (OfferLib::getByCatalogs()).
	 *
	 * Aucune colonne ne la distingue : `variantOf` est le rattachement des sous-lignes, vide sur la
	 * tête comme sur une offre ordinaire. C'est le produit qui le dit, et Offer::getSelection() le
	 * porte déjà.
	 */
	public function isFamily(): bool {

		$this->expects(['product']);

		return (
			$this['product']->notEmpty() and
			$this['product']['variants'] > 0
		);

	}

	/**
	 * Cette tête tient-elle le prix de sa famille dans son catalogue ?
	 *
	 * Le régime du contenant gouverne le catalogue : en « prix propre à chaque
	 * variante », la tête ne porte aucun prix, et son `priceSource` reste vide. En prix commun,
	 * elle le porte pour toute la famille.
	 *
	 * ⚠️ Le régime ne suffit pas, et c'est le canal qui l'ajoute : un contenant sans prix sur le
	 * canal de ce catalogue n'a **aucun** prix commun à donner, quel que soit son régime — aucun
	 * écran ne lui en écrit un hors « prix commun », et `price` est NOT NULL. Répondre VRAI dans ce
	 * cas faisait descendre un zéro sur toutes les lignes de la famille, en vente et inéditables.
	 */
	public function holdsFamilyPrice(): bool {

		if($this->isFamily() === FALSE) {
			return FALSE;
		}

		$this->expects(['type', 'product' => ['priceMode']]);

		return (
			$this['product']['priceMode'] === \product\Product::SHARED and
			$this['product'][$this['type'].'Price'] !== NULL
		);

	}

	/**
	 * Le prix est-il commun à la famille de cette ligne, sur le canal de son catalogue ?
	 *
	 * Posée sans regarder `variantOf` : la question est celle du régime et du canal, pas celle du
	 * rattachement de cette ligne-ci. Même définition que holdsFamilyPrice(), vue depuis la
	 * variante — le contenant s'y lit par `product.variantOf`.
	 */
	public function hasFamilyPrice(): bool {

		$this->expects(['type', 'product']);

		return (
			$this['product']->notEmpty() and
			$this['product']['variantOf']->notEmpty() and
			$this['product']['variantOf']['priceMode'] === \product\Product::SHARED and
			$this['product']['variantOf'][$this['type'].'Price'] !== NULL
		);

	}

	/**
	 * Le prix de cette sous-ligne appartient-il à sa famille ?
	 *
	 * Le rattachement `variantOf` porte toute l'offre, mais le prix n'en fait partie que si sa famille
	 * en tient un : sinon la sous-ligne garde le sien et l'édite comme n'importe quelle ligne de
	 * catalogue.
	 */
	public function followsFamilyPrice(): bool {

		$this->expects(['variantOf']);

		return (
			$this['variantOf']->notEmpty() and
			$this->hasFamilyPrice()
		);

	}

	/**
	 * Cette ligne détient-elle un prix, c'est-à-dire un prix qu'elle affiche et qu'elle peut régler ?
	 *
	 * ⚠️ **Une seule question, et un seul endroit qui y répond.** Ce que le panneau montre, ce que
	 * `OfferLib::getPropertiesUpdate()` construit et ce que la liste affiche doivent dire la même
	 * chose : deux gardes écrites séparément ont divergé le 2026-09-08, et le panneau d'une tête a
	 * rendu sept champs de prix que la liste de propriétés jetait ensuite sans un mot.
	 *
	 * Trois façons de ne rien détenir : ne déclarer aucune source (une tête de famille sans prix
	 * commun), suivre le prix de sa famille, ou être une tête que le régime
	 * ou le canal de son contenant prive de prix commun.
	 */
	public function hasOwnPrice(): bool {

		$this->expects(['priceSource']);

		return (
			$this['priceSource'] !== NULL and
			$this->followsFamilyPrice() === FALSE and
			($this->isFamily() === FALSE or $this->holdsFamilyPrice())
		);

	}

	/**
	 * Le prix d'une offre d'un catalogue ou d'une boutique professionnels, quand la structure saisit ses prix
	 * pro toutes taxes comprises.
	 */
	public function isPriceIncluding(): bool {

		$this->expects(['type', 'product']);

		return (
			$this['type'] === Offer::PRO and
			$this['product']->isProPriceIncluding()
		);

	}

	/**
	 * La valeur postée de `priceInput` décide, le réglage ne fait que l'admettre, comme
	 * `product\Product::isProPriceInputIncluding()`.
	 */
	public function isPriceInputIncluding(\PropertyList $l): bool {

		return (
			$l->isBuilt('priceInput') and
			$this['priceInput'] === \product\Configuration::INCLUDING and
			$this->isPriceIncluding()
		);

	}

	/**
	 * Une sous-ligne dont le prix appartient à sa famille ne le détient pas : la tête le lui recopie à
	 * chaque écriture. Le lui laisser modifier rendrait le « = » de l'écran faux jusqu'à la
	 * prochaine écriture de la tête.
	 */
	public function acceptUpdatePrice(): bool {

		return ($this->followsFamilyPrice() === FALSE);

	}

	public function acceptUpdateVariants(): bool {

		$this->expects(['catalog', 'variantOf', 'product']);

		return (
			$this['catalog']->notEmpty() and
			$this['variantOf']->empty() and
			$this->isFamily()
		);

	}

	public function canRead(): bool {

		return $this['structure']->canSelling();

	}

	public function canWrite(): bool {

		return $this['structure']->canWriteSelling();

	}

	public static function properties(\PropertyList $l): void {

		$l->property('catalog')
			->replaceCheck(function(Catalog $eCatalog): bool {

				$this->expects(['structure']);

				// Le type est lu ici pour product.offerable, qui choisit le produit comme l'écran
				return (
					$eCatalog->empty() or
					Catalog::model()
						->select('type')
						->whereStructure($this['structure'])
						->get($eCatalog)
				);

			})
			// Seule l'API écrit le catalogue et le produit d'une offre, qui n'a pas de sens sans eux
			->addAfterCheck('empty', fn(Catalog $eCatalog): bool => $eCatalog->notEmpty());

		$l->property('product')
			->replaceCheck(function(\product\Product $eProduct): bool {

				$this->expects(['structure']);

				if($eProduct->empty()) {
					return TRUE;
				}

				// Une offre posée par l'API porte une ligne vendable (Product::acceptSell()). Les
				// routes web choisissent le produit dans getForType(), déjà filtré ; ce refus ferme
				// l'API et le POST forgé, comme Item::product.sellable (relecteur du 2026-09-02,
				// déduit n° 2).
				//
				// La tête de famille d'un catalogue, elle, porte bien un contenant — mais personne
				// ne la choisit : OfferLib la fabrique et l'insère avec les variantes, sans passer
				// par build(). Ce refus reste donc entier, et il est ce qui garantit qu'aucune
				// autre tête ne peut naître.
				return (
					\product\Product::model()
						->select(['variants', 'profile'])
						->whereStructure($this['structure'])
						->get($eProduct) and
					$eProduct->acceptSell()
				);

			})
			->addAfterCheck('empty', fn(\product\Product $eProduct): bool => $eProduct->notEmpty())
			// Le produit est l'un de ceux que l'écran propose dans ce catalogue : la même lecture,
			// ProductLib::getForType(), et non ses conditions recopiées (actif, ouvert au type).
			->addAfterCheck('offerable', function(\product\Product $eProduct, \PropertyList $l): bool {

				// Sans catalogue construit, la propriété s'arrête ici sans être posée ; seule l'API la
				// construit, toujours avec le catalogue (catalog.empty)
				$l->skipIfNotBuilt('catalog');

				return \product\ProductLib::getForType($this['structure'], $this['catalog']['type'], [$eProduct['id']])->offsetExists($eProduct['id']);

			});

		$l->property('status')
			->addAfterCast('catalog', function(): bool {

				$this->expects(['catalog']);

				return $this['catalog']->notEmpty();

			});

		$l->property('variantsList')
			// Propriété virtuelle. Aucune case cochée arrive en NULL et vaut « plus
			// aucune »; une case `disabled` ne se poste pas.
			->replaceCheck(function(?array $variants): bool {

				$variants = array_map(intval(...), (array)($variants ?? []));

				$offerable = OfferLib::getVariantsByFamily($this)
					->find(fn($eProductVariant) => $eProductVariant['unofferable'] === NULL)
					->getIds();

				if(array_diff($variants, $offerable) !== []) {
					return FALSE;
				}

				$this['variantsList'] = $variants;

				return TRUE;

			});

		$l->property('limitCustomers')
			->addAfterCast('collection', fn(mixed &$customers) => \selling\CustomerLib::buildCollection($this, $customers, TRUE));

		$l->property('excludeCustomers')
			->addAfterCast('collection', fn(mixed &$customers) => \selling\CustomerLib::buildCollection($this, $customers, TRUE))
			->addAfterCheck('consistency', function($customers): bool {

				if(
					($this['limitCustomers'] === [] and $this['limitGroups'] === [] and $this['excludeGroups'] === [] and $customers === []) or
					($this['limitCustomers'] or $this['limitGroups']) xor ($this['excludeGroups'] or $customers)
				) {
					return TRUE;
				} else {
					return FALSE;
				}

			});

		$l->property('limitGroups')
			->addAfterCast('collection', fn(mixed &$groups) => \selling\CustomerGroupLib::buildCollection($this, $groups, TRUE));

		$l->property('excludeGroups')
			->addAfterCast('collection', fn(mixed &$groups) => \selling\CustomerGroupLib::buildCollection($this, $groups, TRUE));

		$l->property('priceSteps')
			->addAfterCast('format', fn(mixed &$steps) => \product\ProductLib::checkPriceSteps($steps))
			->addAfterCast('including', function(array &$steps, \PropertyList $l): bool {

				if($this->isPriceInputIncluding($l)) {

					foreach($steps as $key => $step) {
						$steps[$key]['price'] = $this['product']->calcPriceExcludingVat($step['price']);
					}

				}

				return TRUE;

			})
			->addAfterCheck('consistency', function(array $steps, \PropertyList $l): bool {

				// Un prix refusé n'est jamais posé sur l'élément, et son refus est déjà levé
				$l->skipIfInvalid('price');

				return \product\ProductLib::checkPriceStepsDecrease($steps, $this['price']);

			});

		$l->property('limitShops')
			->addAfterCast('collection', fn(mixed &$shops) => \shop\ShopLib::buildCollectionByCatalog($this, $shops));

		$l->property('excludeShops')
			->addAfterCast('collection', fn(mixed &$shops) => \shop\ShopLib::buildCollectionByCatalog($this, $shops))
			// Même règle que pour les clients : on autorise ou on interdit, jamais les deux à la fois.
			// La question « et si les deux listes nommaient la même boutique » ne se pose donc pas ici,
			// mais `OfferLib::getByDate()` applique quand même l'exclusion après l'autorisation, pour
			// que la donnée reste juste si elle vient d'ailleurs.
			->addAfterCheck('consistency', function($shops): bool {

				return (
					($this['limitShops'] === [] and $shops === []) or
					($this['limitShops'] xor $shops)
				);

			});

		$l->property('limitMax')
			->addAfterCheck('consistency', function(?float $limitMax, \PropertyList $l): bool {

				if($l->isBuilt('limitMin') === FALSE) {
					return TRUE;
				}

				return (
					$limitMax === NULL or
					$limitMax >= $this['limitMin']
				);

			});

		$l->property('limitEndAt')
			->addAfterCheck('consistency', function($limitEndAt, \PropertyList $l): bool {

				$l->expectsBuilt('limitStartAt');

				if(
					$this['limitStartAt'] === NULL or
					$this['limitEndAt'] === NULL
				) {
					return TRUE;
				}

				return $limitEndAt > $this['limitStartAt'];

			});

		$l->property('priceSource')
			->addAfterCast('old', function (mixed $value, \PropertyList $l) {

				if($l->for === 'update') {
					$this['oldPriceSource'] = $this['priceSource'];
				}

			});

		\product\Configuration::propertyPriceInput($l, 'priceInput');

		$l->property('price')
			->addAfterCast('including', function(?float &$price, \PropertyList $l): bool {

				if(
					$price !== NULL and
					$this->isPriceInputIncluding($l)
				) {
					$price = $this['product']->calcPriceExcludingVat($price);
				}

				return TRUE;

			})
			->addAfterCheck('source', function (mixed $value, \PropertyList $l): bool {

				if($l->for === 'create') {
					return TRUE;
				} else {
					return ($this['priceSource'] === self::OFFER);
				}

			});

		$l->property('priceDiscount')
			->replaceCheck(function (?string &$priceDiscount, \PropertyList $l): bool {

				$this->setQuick((($l->input['property'] ?? NULL) === 'priceDiscount'));

				if(empty($priceDiscount)) {

					$priceDiscount = NULL;

				} else {

					$priceDiscount = (float)$priceDiscount;

				}

				return TRUE;

			})
			// Après la conversion en nombre, que ce contrôle porte, et avant les comparaisons au prix enregistré
			->addAfterCheck('including', function(?float &$priceDiscount, \PropertyList $l): bool {

				if(
					$priceDiscount !== NULL and
					$this->isPriceInputIncluding($l)
				) {
					$priceDiscount = $this['product']->calcPriceExcludingVat($priceDiscount);
				}

				return TRUE;

			})
			->addAfterCheck('value', function (?float $priceDiscount, \PropertyList $l): bool {

				// Si Quick
				if($this->isQuick()) {

					if($priceDiscount === NULL) {
						return TRUE;
					}

					return $this['priceInitial'] > $priceDiscount;
				}

				// Si pas quick
				if($l->isBuilt('price') === FALSE) {
					return TRUE;
				}

				if($priceDiscount === NULL) {
					return TRUE;
				}
				return $this['price'] > $priceDiscount;

			})
			->addAfterCheck('setValue', function (?float $priceDiscount, \PropertyList $l): bool {

				// Si Quick
				if($this->isQuick()) {

					// Reset du prix remisé
					if($priceDiscount === NULL and $this['priceInitial'] !== NULL) {

						$this['price'] = $this['priceInitial'];
						$this['priceInitial'] = NULL;
						$l->addBuilt('priceInitial');
						$l->addBuilt('price');
						throw new \PropertySkip();

					}

					// Modif du prix remisé
					if($priceDiscount !== NULL) {

						$this['price'] = $priceDiscount;
						$l->addBuilt('price');
						throw new \PropertySkip();

					}
				}

				if($this->isQuick() === FALSE and $l->isBuilt('price') === FALSE) {
					throw new \PropertySkip();
				}

				// price a déjà été setté
				if($priceDiscount === NULL) {

					$this['priceInitial'] = NULL;
					$l->addBuilt('priceInitial');
					throw new \PropertySkip();

				}

				$this['priceInitial'] = $this['price'];
				$this['price'] = $priceDiscount;
				$l->addBuilt('priceInitial');
				$l->addBuilt('price');

				throw new \PropertySkip();

			});

		$l->property('promotionCustom')
			->addAfterCast('custom', function(?string &$text, \PropertyList $l): bool {

				$l->expectsBuilt('promotion');

				if($this['promotion'] === self::CUSTOM) {
					return ($text !== NULL);
				} else {
					$text = NULL;
					return TRUE;
				}

			});

	}

}
?>
