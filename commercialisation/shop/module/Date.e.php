<?php
namespace shop;

class Date extends DateElement {

	const SALES_ALL = 'all';
	const SALES_WEEK = 'week';
	const SALES_TO_DELIVER = 'toDeliver';

	const STEP_PRODUCTS = 'products';
	const STEP_ORDERS = 'orders';
	const STEP_DELIVERY = 'delivery';
	const STEP_SUMMARY = 'summary';

	const PANEL_PRODUCTS = 'products';
	const PANEL_STRUCTURES = 'structures';
	const PANEL_SALES = 'sales';
	const PANEL_POINTS = 'points';
	const PANEL_SUMMARY = 'summary';

	public static function getSelection(): array {
		return Date::model()->getProperties() + [
			'isOrderable' => new \Sql('(orderStartAt < NOW() OR orderStartAt IS NULL) AND (orderEndAt > NOW() OR orderEndAt IS NULL)', 'bool'),
			'isDeliverable' => new \Sql('deliveryDate = CURDATE()', 'bool'),
			'isSoonOpen' => new \Sql('orderStartAt > NOW()', 'bool'),
		];
	}

	public function getAverageBasket(bool $hasVat): float {
		return $this->getAmountValid($hasVat) / $this['sales']['countValid'];
	}

	public function getTaxes(): string {
		return \selling\CustomerUi::getTaxes($this['type']);
	}

	public function getAmountValid(bool $hasVat, string $property = 'sales'): float {

		$this->expects(['type', $property]);

		if($hasVat === FALSE) {
			return $this[$property]['amountValidExcludingVat'];
		}

		return match($this['type']) {
			Date::PRIVATE => $this[$property]['amountValidIncludingVat'],
			Date::PRO => $this[$property]['amountValidExcludingVat']
		};

	}

	public function getCopyDates(): array {

		$this->expects(['orderStartAt', 'orderEndAt', 'deliveryDate']);

		return [
			'orderStartAt' => date('Y-m-d H:i:s', strtotime($this['orderStartAt'].' + 7 days')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime($this['orderEndAt'].' + 7 days')),
			'deliveryDate' => date('Y-m-d', strtotime($this['deliveryDate'].' + 7 days'))
		];

	}

	public function isCopyUpcoming(): bool {
		return ($this->getCopyDates()['deliveryDate'] >= \Clock::date());
	}

	/**
	 * La date à laquelle les ventes se sont fermées, quand elle est connue.
	 *
	 * shopDate n'enregistre aucune date de changement d'état : seule une fenêtre arrivée à terme dit
	 * quand la fermeture a eu lieu. Un créneau clos par un geste ne le dit pas, et rend NULL. La fin
	 * est celle que les écrans annoncent (`getOrderEndShown()`), pour que le jour dit soit celui de
	 * la branche fermée qui l'affiche.
	 */
	public function getClosedAt(): ?string {

		$this->expects(['status', 'orderEndAt']);

		if($this['status'] === Date::CLOSED) {
			return NULL;
		}

		$orderEndAt = $this->getOrderEndShown();

		if(
			$orderEndAt !== NULL and
			$orderEndAt < \Clock::datetime()
		) {
			return $orderEndAt;
		}

		return NULL;

	}

	public function assertAll(): bool {
		return $this['structure']->canWriteSelling();
	}

	public function canRead(): bool {

		$this->expects(['shop']);
		return $this['shop']->canRead();

	}

	public function canCreate(): bool {

		$this->expects(['structure']);

		return $this['structure']->canManage();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);

		return $this['structure']->canManage();

	}

	/**
	 * Une date de vente close ne veut plus être touchée, quel que soit celui qui le demande, et par
	 * aucun des trois verbes d'écriture : acceptUpdate() et acceptDelete() héritent d'ici
	 * (framework/core/Data.php). Le droit d'écrire, lui, est dans canWrite(), et assertWrite() pose
	 * les deux questions ensemble.
	 */
	public function acceptWrite(): bool {

		return ($this->isClosed() === FALSE);

	}

	/**
	 * acceptCreate() hérite d'acceptWrite() : sans cette coupure, la création interrogerait le statut
	 * d'une date de vente qui n'existe pas encore, que getCreateElement() ne pose pas. Une date à
	 * naître n'a de toute façon rien à refuser.
	 */
	public function acceptCreate(): bool {

		return TRUE;

	}

	/**
	 * La ligne En continu d'une boutique ne se supprime pas : elle porte les commandes de toute la
	 * boutique et rien ne la recrée à l'identique. La règle coupe l'héritage d'acceptWrite(), qui ne
	 * regarde que le statut.
	 */
	public function acceptDelete(): bool {

		return (
			$this->acceptWrite() and
			$this['deliveryDate'] !== NULL
		);

	}

	public function acceptUpdateOrderCollection(): bool {

		return ($this['deliveryDate'] !== NULL);

	}

	public function acceptUpdateCatalogs(): bool {

		$this->expects(['shop']);

		return $this['shop']->isPersonal();

	}

	/**
	 * Un tableau vide n'est pas un catalogue : deleteCatalogsByShop() laisse [] aux dates dont il a
	 * retiré le dernier catalogue, et elles se remplissent alors produit par produit.
	 */
	public function acceptAddOffer(): bool {

		return ($this->hasCatalog() === FALSE);

	}

	public function acceptDeleteEmpty(): bool {

		$this->expects(['hasSales']);

		return ($this['hasSales'] === FALSE);

	}

	/**
	 * Distinct d'`acceptDelete()`, et non fondu dedans : le drapeau est posé sur les seules dates
	 * affichées (`DateLib::applyHasDistribution()`), quand le geste, lui, appelle `acceptDelete()` sur
	 * un élément où rien n'a été posé. La garde du geste vit dans `DateLib::delete()` ; celle-ci ne sert
	 * qu'à ne pas proposer à l'écran ce que l'action refusera.
	 */
	public function acceptDeleteNoDistribution(): bool {

		$this->expects(['hasDistribution']);

		return ($this['hasDistribution'] === FALSE);

	}

	/**
	 * Le jour d'une date qu'une distribution de l'AMAP porte ne change que par la distribution
	 * (`amap\DistributionLib::updateDay()`) : l'étape `distributed` refuse l'envoi, et le formulaire
	 * montre le champ désactivé avec sa raison plutôt que de laisser saisir un jour refusé ensuite.
	 */
	public function acceptUpdateDeliveryDate(): bool {

		$this->expects(['hasDistribution']);

		return ($this['hasDistribution'] === FALSE);

	}

	/**
	 * On copie une date de vente pour en proposer une autre à l'écart observé : la ligne En continu n'a
	 * pas de date à partir de laquelle compter, et le menu ne propose jamais de la copier.
	 */
	public function acceptCopy(): bool {

		return ($this['deliveryDate'] !== NULL);

	}

	public function canCreateSale(\structure\Structure $eStructure): bool {

		$eShop = $this['shop'];

		if($eShop['shared']) {

			if($this['structure']->is($eStructure)) {
				return FALSE;
			} else {
				return $eShop->canShareRead($eStructure);
			}


		} else {
			return $eShop->canRead();
		}

	}

	/**
	 * L'état que `canCreateSale()` pèse avec le droit, sans membre connecté : `build()` le juge pour
	 * tout appelant, y compris le cron des ventes d'AMAP, qui n'agit au nom de personne.
	 */
	public function acceptSaleBy(\structure\Structure $eStructure): bool {

		$this->expects(['structure', 'shop' => ['shared']]);

		if($this['shop']['shared']) {

			return (
				$this['structure']->is($eStructure) === FALSE and
				ShareLib::match($this['shop'], $eStructure)
			);

		} else {
			return $this['structure']->is($eStructure);
		}

	}

	public function acceptSearchPoints(): bool {

		return (
			$this['deliveryDate'] !== NULL and
			$this['points']
		);

	}

	public function acceptCreateSale(): bool {

		return (
			($this['deliveryDate'] === NULL or $this->isPast() === FALSE)
		);

	}

	public function canDownload(\structure\Structure $eStructure): bool {

		$eShop = $this['shop'];

		if($eStructure->notEmpty()) {
			return $eShop->canShare($eStructure);
		} else {
			return $eShop->canShare($this['structure'], validateShared: 'canWrite');
		}

	}

	public function canDownloadCsv(\structure\Structure $eStructure): bool {

		return (
			$this['structure']->canManage() or
			$eStructure->canManage()
		);

	}

	public function acceptDownload(): bool {

		return ($this['deliveryDate'] !== NULL);

	}

	public function acceptNotShared(): bool {

		$this->expects(['shop' => ['shared']]);

		return $this['shop']['shared'] === FALSE;

	}

	public function acceptSaleUpdatePreparationStatus(): bool {

		return (
			$this['deliveryDate'] === NULL or
			$this->acceptOrder() === FALSE
		);

	}

	public function acceptOrder(): bool {

		$this->expects(['status', 'orderStartAt', 'orderEndAt']);

		return (
			$this['status'] === Date::ACTIVE and
			($this['orderStartAt'] === NULL or $this['orderStartAt'] <= \Clock::datetime()) and
			($this['orderEndAt'] === NULL or \Clock::datetime() <= $this['orderEndAt'])
		);

	}

	/**
	 * La fin des commandes que les écrans annoncent. Sur la date d'une distribution d'AMAP, chaque
	 * contrat en commande par date ferme à son délai, plus tôt ou plus tard que la date : la plus
	 * tardive de ces fermetures (`ordersDeadline`), que les pages posent par
	 * `\amap\ContractLib::fillOrdersDeadlineByShopDates()`. Ailleurs, sur une date d'AMAP qu'aucun de
	 * ces contrats ne couvre, et sur une page qui ne la pose pas, la fermeture de la date. Les gestes de
	 * la boutique, eux, gardent la fermeture de la date (`acceptOrder()`).
	 */
	public function getOrderEndShown(): ?string {

		$this->expects(['orderEndAt']);

		// `ordersDeadline` ne se pose que sur les dates d'une boutique d'AMAP, pour qu'une boutique
		// ordinaire ne paie jamais la lecture des contrats : ses dates, lues par toutes les pages et
		// tous les écrans de la boutique, ne la portent pas.
		if($this->offsetExists('ordersDeadline') and $this['ordersDeadline'] !== NULL) {
			return $this['ordersDeadline'];
		}

		return $this['orderEndAt'];

	}

	/** `acceptOrder()` jusqu'à la fin que les écrans annoncent (`getOrderEndShown()`). */
	public function acceptOrderShown(): bool {

		$this->expects(['status', 'orderStartAt']);

		$orderEndAt = $this->getOrderEndShown();

		return (
			$this['status'] === Date::ACTIVE and
			($this['orderStartAt'] === NULL or $this['orderStartAt'] <= \Clock::datetime()) and
			($orderEndAt === NULL or \Clock::datetime() <= $orderEndAt)
		);

	}

	/** `isExpired()` à la fin que les écrans annoncent (`getOrderEndShown()`). */
	public function isExpiredShown(): bool {
		return \Clock::datetime() > $this->getOrderEndShown();
	}

	/** `isOrderSoonExpired()` à la fin que les écrans annoncent (`getOrderEndShown()`). */
	public function isOrderSoonExpiredShown(): bool {

		$orderEndAt = $this->getOrderEndShown();

		return (
			date('Y-m-d H:i:s', \Clock::timestamp() + 1800) > $orderEndAt and
			\Clock::datetime() <= $orderEndAt
		);

	}

	public function acceptOrderSoon(): bool {

		$this->expects(['status', 'orderStartAt']);

		return (
			$this['status'] === Date::ACTIVE and
			\Clock::datetime() < $this['orderStartAt']
		);

	}

	public function isOrderSoonExpired(): bool {
		return (
			date('Y-m-d H:i:s', \Clock::timestamp() + 1800) > $this['orderEndAt'] and
			\Clock::datetime() <= $this['orderEndAt']
		);
	}

	/**
	 * Un créneau clos ne se modifie plus. La règle vivait dans canWrite(), qui pèse en plus les droits
	 * du membre connecté : nommée à part, elle sert aussi à l'API, qui n'a pas de membre.
	 */
	public function isClosed(): bool {

		$this->expects(['status']);

		return ($this['status'] === Date::CLOSED);

	}

	public function isExpired(): bool {
		return \Clock::datetime() > $this['orderEndAt'];
	}

	public function isPast(): bool {
		return ($this['deliveryDate'] !== NULL and \Clock::date() > $this['deliveryDate']);
	}

	public function getStep(): string {

		$this->expects(['status', 'deliveryDate', 'orderStartAt', 'orderEndAt']);

		if(
			$this['status'] === Date::CLOSED or
			$this->isPast()
		) {
			return Date::STEP_SUMMARY;
		}

		if(
			$this['orderStartAt'] !== NULL and
			\Clock::datetime() < $this['orderStartAt']
		) {
			return Date::STEP_PRODUCTS;
		}

		if(
			$this['orderEndAt'] === NULL or
			\Clock::datetime() <= $this['orderEndAt']
		) {
			return Date::STEP_ORDERS;
		}

		return ($this['deliveryDate'] === NULL) ? Date::STEP_SUMMARY : Date::STEP_DELIVERY;

	}

	public function getPanels(bool $shared): array {

		$this->expects(['sales']);

		$panels = [Date::PANEL_PRODUCTS];

		if(
			$shared and
			$this->isCatalog()
		) {
			$panels[] = Date::PANEL_STRUCTURES;
		}

		$panels[] = Date::PANEL_SALES;
		$panels[] = Date::PANEL_POINTS;

		if(
			$this['deliveryDate'] !== NULL and
			$this->getStep() === Date::STEP_SUMMARY and
			$this['sales']['countValid'] > 0
		) {
			$panels[] = Date::PANEL_SUMMARY;
		}

		return $panels;

	}

	public function getPanel(array $panels, ?string $requested): string {

		if(in_array($requested, $panels, TRUE)) {
			return $requested;
		}

		$panel = match($this->getStep()) {
			Date::STEP_PRODUCTS => Date::PANEL_PRODUCTS,
			Date::STEP_ORDERS, Date::STEP_DELIVERY => Date::PANEL_SALES,
			Date::STEP_SUMMARY => Date::PANEL_SUMMARY,
		};

		return in_array($panel, $panels, TRUE) ? $panel : Date::PANEL_SALES;

	}

	public function isCatalog(): bool {
		return ($this['catalogs'] !== NULL);
	}

	public function isDirect(): bool {
		return ($this['catalogs'] === NULL);
	}

	public function hasCatalog(): bool {
		return ($this['catalogs'] !== NULL and $this['catalogs'] !== []);
	}

	// Un catalogue dissocié de la boutique reste en vente sur les livraisons qui le portaient déjà : il revient ici sans rayon
	public function getRanges(Share $eShare, \Collection $cRange): \Collection {

		$this->expects(['cCatalog']);

		$cRangeDate = clone $cRange;
		$catalogs = $cRange->getColumnCollection('catalog')->getIds();

		foreach($this['cCatalog'] as $eCatalog) {

			if(
				$eCatalog['structure']->is($eShare['structure']) and
				in_array($eCatalog['id'], $catalogs) === FALSE
			) {
				$cRangeDate[] = new Range([
					'id' => NULL,
					'catalog' => $eCatalog,
					'department' => new Department()
				]);
			}

		}

		return $cRangeDate;

	}

	public function acceptCustomerUpdate(): bool {
		return ($this['orderEndAt'] !== NULL and $this['orderEndAt'] > \Clock::datetime());
	}

	public static function properties(\PropertyList $l): void {

		/**
		 * Hors schéma : compile() ne pose ni cast ni set sur une propriété que le modèle ne connaît
		 * pas (framework/core/Data.php), la closure fait donc les deux elle-même. Le web poste '1' ou
		 * '0' (FormUi::getInputValue() sur un booléen), l'API un booléen JSON.
		 */
		$l->property('continuous')
			->replaceCheck(function(mixed $continuous): bool {

				if($continuous === NULL) {
					return FALSE;
				}

				$this['continuous'] = (bool)$continuous;

				return TRUE;

			})
			->addAfterCheck('unique', function(): bool {

				if($this['continuous'] === FALSE) {
					return TRUE;
				}

				return DateLib::getAlwaysByShop($this['shop'])->empty();

			});

		$l->property('status')
			->addAfterCast('bool', function(mixed &$status): bool {

				if(in_array($status, [Date::ACTIVE, Date::INACTIVE])) {
					return TRUE;
				}

				if($status) {
					$status = Date::ACTIVE;
				} else {
					$status = Date::INACTIVE;
				}

				return TRUE;

			});

		$l->property('orderStartAt')
			->addAfterCast('required', function(mixed $value, \PropertyList $l) {
				return match($l->for) {
					'create' => ($value !== NULL),
					'update' => ($this['deliveryDate'] === NULL) ? TRUE : ($value !== NULL)
				};
			});

		$l->property('orderEndAt')
			// End of order must be after start of order.
			->addAfterCast('required', function(mixed $value, \PropertyList $l) {
				return match($l->for) {
					'create' => ($value !== NULL),
					'update' => ($this['deliveryDate'] === NULL) ? TRUE : ($value !== NULL)
				};
			})
			->addAfterCheck('consistency', function(mixed $orderEndAt, \PropertyList $l): bool {

				// Une ouverture que sa propre étape a refusée ne dit rien de juste : la comparer
				// lèverait un second message sur la fermeture, pour une valeur déjà signalée.
				if($l->isInvalid('orderStartAt')) {
					return TRUE;
				}

				$this->expects(['orderStartAt']);

				return (
					$this['orderStartAt'] === NULL or
					$orderEndAt === NULL or
					$orderEndAt > $this['orderStartAt']
				);
			});

		$l->property('deliveryDate')
			// Delivery must be after order.
			->addAfterCast('required', function(mixed &$value) {
				return ($value !== NULL);
			})
			->addAfterCheck('expired', function(mixed $value): bool {

				return (
					$value === NULL or
					$value >= \Clock::date()
				);

			})
			->addAfterCheck('consistency', function($deliveryDate, \PropertyList $l): bool {

				if(
					$l->isBuilt('orderEndAt') === FALSE or
					$l->isInvalid('deliveryDate')
				) {
					return TRUE;
				}

				$this->expects(['orderEndAt']);

				return $deliveryDate >= substr($this['orderEndAt'], 0, 10);
			})
			// Le jour d'une date qu'une distribution porte est celui des paniers que ses souscriptions attendent
			// et des ventes qui en naissent : il ne change que par la distribution, sous la liste `distribution`
			// (`amap\DistributionLib::updateDay()`), et `delete()` refuse la même date pour la même raison.
			// L'étape tourne avant l'écriture, `$this` porte encore le jour en base.
			->addAfterCheck('distributed', function(?string $deliveryDate, \PropertyList $l): bool {

				if(
					$l->for === 'distribution' or
					$this->exists() === FALSE or
					$deliveryDate === $this['deliveryDate']
				) {
					return TRUE;
				}

				DateLib::applyHasDistribution(new \Collection([$this]));

				return $this->acceptUpdateDeliveryDate();

			});

		$l->property('source')
			->replaceCheck(function(?string $source) {

				if($source === NULL) {
					return FALSE;
				}

				if(
					$this['shop']['shared'] or
					$source === 'date-catalog'
				) {
					$this['source'] = 'date-catalog';
				} else {
					$this['source'] = 'date-direct';
				}

			});

		$l->property('catalogs')
			->addAfterCast('source', function(?array &$catalogs, \PropertyList $l) {

				switch($l->for) {

					case 'create' :

						$l->expectsBuilt('source');

						if($this['source'] !== 'date-catalog') {
							$catalogs = NULL;
							return TRUE;
						}

						if(empty($catalogs)) {

							// Une AMAP pose son calendrier avant qu'aucun producteur ait ouvert de contrat, et la
							// première date d'une boutique collective naît avec elle, avant qu'aucun producteur
							// l'ait rejointe : aucun catalogue à cocher, la date naît sans produit. Ailleurs, un
							// catalogue reste exigé.
							if(in_array($l->origin, ['amap', 'start'], TRUE)) {
								$catalogs = [];
								return TRUE;
							}

							return FALSE;

						}

						break;

					default :
						if(empty($catalogs)) {

							if($l->origin === 'collection') {
								return FALSE;
							}

							$catalogs = NULL;
							return TRUE;

						}
						break;

				}

				$this->expects(['structure', 'type']);

				$cCatalog = \catalog\CatalogLib::getForShop($this['shop'], $this['type'], onlyIds: $catalogs);

				if($cCatalog->count() !== count($catalogs)) {
					return FALSE;
				} else {
					$catalogs = $cCatalog->getIds();
					return TRUE;
				}

			});

		$l->property('productsList')
			->replaceCheck(function(mixed $value, \PropertyList $l) {

				$l->expectsBuilt('source');

				if($this['source'] !== 'date-direct') {
					return TRUE;
				}

				$products = POST('products', 'array', []);

				// La mise en route ne choisit pas de produit : la première date d'une boutique naît vide,
				// comme celle d'une boutique collective naît sans catalogue.
				if(
					$l->origin === 'start' and
					$products === []
				) {
					$this['cOffer'] = new \Collection();
					return TRUE;
				}

				$cProduct = \product\ProductLib::getForType($this['structure'], $this['shop']['type'], $products);

				$this['cOffer'] = \catalog\OfferLib::prepareCollection($this, $cProduct, $products, $l->input);

				return TRUE;

			});

		$l->property('points')
			->addAfterCast('ids', function(mixed $points): bool {

				foreach($points as $point) {

					if(\Filter::check('serial32', $point) === FALSE) {
						return FALSE;
					}

				}

				return TRUE;

			})
			->addAfterCast('owned', function(mixed &$points) {

				$this->expects(['structure']);

				$points = Point::model()
					->whereId('IN', $points)
					->whereStatus(Point::ACTIVE)
					->whereStructure($this['structure'])
					->getColumn('id');

				return ($points !== []);

			});

	}
}
