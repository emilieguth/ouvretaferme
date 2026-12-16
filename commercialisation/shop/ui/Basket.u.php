<?php
namespace shop;

class BasketUi {

	/**
	 * Basket steps
	 */
	const STEP_SUMMARY = 1;
	const STEP_PAYMENT = 2;
	const STEP_CONFIRMATION = 3;

	/**
	 * La date de livraison coiffe le premier bloc de la page, et lui seul.
	 *
	 * Plusieurs blocs du tunnel ouvrent par ce titre parce que chacun peut être
	 * le premier de sa page ; sur la confirmation, ils se suivent et le titre
	 * serait écrit deux fois.
	 */
	private bool $deliveryTitleShown = FALSE;

	public function __construct() {

		\Asset::css('shop', 'basket.css');
		\Asset::js('shop', 'basket.js');

	}

	public function getSearch(\Collection $cShare): string {

		$label = s("Producteur");

		$h = '<div id="basket-search" data-label="'.$label.'">';
			$h .= '<a data-dropdown="bottom-end" class="btn btn-outline-secondary dropdown-toggle">';
				$h .= \Asset::icon('producer-fill');
				$h .= '<span id="basket-search-label">'.$label.'</span>';
			$h .= '</a>';
			$h .= '<div class="dropdown-list">';
				foreach($cShare as $eShare) {
					$h .= '<a onclick="ShopMenu.searchStructure(this, '.$eShare['structure']['id'].')" class="dropdown-item">'.encode($eShare['structure']['name']).'</a>';
				}
			$h .= '</div>';
			$h .= '<a id="basket-search-close" onclick="ShopMenu.closeSearchStructure()" class="hide">'.\Asset::icon('x-lg').'</a>';
		$h .= '</div>';

		return $h;

	}

	public function getSearchBasket(): string {

		$h = '<div id="basket-in" class="hide">';
			$h .= '<a onclick="ShopMenu.searchBasket()" class="btn btn-outline-secondary">';
				$h .= \Asset::icon('basket');
				$h .= '<span id="basket-in-label">'.s("Dans mon panier").'</span>';
			$h .= '</a>';
			$h .= '<a id="basket-in-close" onclick="ShopMenu.closeSearchBasket()">'.\Asset::icon('x-lg').'</a>';
		$h .= '</div>';

		return $h;

	}

	public function getHeader(Shop $eShop): string {


		$logo = $eShop['logo'] ? '<div class="hide-xs-down">'.ShopUi::getLogo($eShop, '4rem').'</div>' : '';

		return \main\DesignUi::getVignette('div', $logo, '<div class="shop-header-content">'.\main\DesignUi::getActionBar('<h1>'.encode($eShop['name']).'</h1>').'</div>', 'mb-0');

	}

	public function getDeliveryTitle(Date $eDate): string {

		if($eDate['deliveryDate'] === NULL or $this->deliveryTitleShown) {
			return '';
		} else {

			$this->deliveryTitleShown = TRUE;

			$h = '<h2>';
				$h .= s("Livraison du {value}", \util\DateUi::getDayName(date('N', strtotime($eDate['deliveryDate']))).' '.\util\DateUi::textual($eDate['deliveryDate']));
			$h .= '</h2>';

			return $h;

		}

	}

	/**
	 * Après un refus, le bloc qui nomme les produits changés dit déjà que la commande n'est pas validée : le titre
	 * ne garde que la durée du panier. La carte, seul mode proposé, retirée sous son minimum (`isCardOnlyWithdrawn()`)
	 * ne laisse aucun mode à choisir : le bloc de `getPayment()` dit seul quoi faire.
	 */
	public function getSteps(Shop $eShop, Date $eDate, ?int $currentStep, bool $refused = FALSE, bool $sharedCard = FALSE, bool $cardOnlyWithdrawn = FALSE): string {

		if($currentStep === NULL) {
			return '';
		}

		$h = '<div class="shop-block mb-2">';

			// 30 minutes annoncées pour une vente gardée une heure (expiresAt, SaleLib) : l'écart est voulu, le client qui
			// dépasse un peu le délai annoncé retrouve encore son panier au lieu de le perdre (décidé le 2026-12-06)
			$h .= '<h3>'.($refused ?
				s("Votre panier est enregistré pendant 30 minutes") :
				s("Votre commande n'est pas encore confirmée")
			).'</h3>';

			$h .= '<p>';
				if($refused === FALSE) {
					$h .= s("Votre panier est enregistré pendant 30 minutes.").' ';
				}
				switch($currentStep) {

					case BasketUi::STEP_SUMMARY :

						if($eShop['hasPayment'] or $sharedCard) {
							$h .= s("Veuillez vérifier puis valider votre panier pour passer à l'étape de paiement.");
						} else {
							$h .= s("Veuillez vérifier puis valider votre panier pour confirmer votre commande.");
						}

						break;

					case BasketUi::STEP_PAYMENT :

						if($cardOnlyWithdrawn === FALSE) {
							$h .= s("Veuillez choisir votre mode de règlement pour confirmer votre commande.");
						}

						break;


				}
			$h .= '</p>';


			if(
				in_array($currentStep, [BasketUi::STEP_PAYMENT, BasketUi::STEP_SUMMARY]) and
				$eDate->isOrderSoonExpired()
			) {
				$h .= '<p class="color-danger-on-light">'.\Asset::icon('exclamation-circle').' '.s("Attention, il ne vous reste plus que quelques minutes pour finaliser votre commande. Après {value}, votre panier sera supprimé et vous ne pourrez pas terminer votre achat.", \util\DateUi::numeric($eDate['orderEndAt'], \util\DateUi::TIME_HOUR_MINUTE)).'</p>';
			}

		$h.= '</div>';

		return $h;

	}

	private function getStepsList(Shop $eShop, Date $eDate): array {

		$steps = [];

		$steps[] = [
			self::STEP_SUMMARY,
			s("Panier")
		];

		if($eShop['hasPayment']) {

			$steps[] = [
				self::STEP_PAYMENT,
				s("Paiement")
			];

		}

		$steps[] = [
			self::STEP_CONFIRMATION,
			s("Confirmation")

		];

		return $steps;

	}

	public function getPriceChanges(array $changes, float $price, bool $approximate): string {

		if($changes === []) {
			return '';
		}

		$sentences = [];

		foreach($changes as $change) {
			$sentences[] = s("Le prix de {product} est passé de {before} à {now} depuis votre commande.", [
				'product' => '<b>'.encode($change['name']).'</b>',
				'before' => \util\TextUi::money($change['before']),
				'now' => \util\TextUi::money($change['now'])
			]);
		}

		if($approximate) {
			$sentences[] = s("Le montant total est recalculé à environ {value}.", \util\TextUi::money($price));
		} else {
			$sentences[] = s("Le montant total est recalculé à {value}.", \util\TextUi::money($price));
		}

		return '<div class="util-block-info"><p>'.implode('<br/>', $sentences).'</p></div>';

	}

	/**
	 * Ce que le panier a changé depuis la sélection du client, en tête de page : un panier refusé à la validation
	 * revient ici, et seul ce rendu connaît la quantité demandée et ce qui reste.
	 *
	 * Un refus à la validation dit que la commande n'est pas validée. Un panier chargé sans qu'on l'ait validé dit
	 * seulement qu'il a changé : aucune validation n'a encore été refusée.
	 */
	public function getChanged(\selling\Sale $eSaleReference, array $products, bool $refused): string {

		if($products === []) {
			return '';
		}

		$modify = (
			$eSaleReference->notEmpty() and
			$eSaleReference['preparationStatus'] !== \selling\Sale::BASKET
		);

		$count = count($products);

		$h = '<div class="util-block-danger mb-2">';
			$h .= '<h4>';
				if($refused === FALSE) {
					$h .= p("Un produit de votre panier a changé depuis que vous l'avez choisi.", "{value} produits de votre panier ont changé depuis que vous les avez choisis.", $count, ['value' => $count]);
				} else if($modify) {
					$h .= p("Votre modification n'est pas validée, un produit a changé.", "Votre modification n'est pas validée, {value} produits ont changé.", $count, ['value' => $count]);
				} else {
					$h .= p("Votre commande n'est pas validée, un produit a changé.", "Votre commande n'est pas validée, {value} produits ont changé.", $count, ['value' => $count]);
				}
			$h .= '</h4>';
			$h .= '<ul class="mb-0">';
				foreach($products as $product) {
					$h .= '<li>'.$this->getChangedProduct($product).'</li>';
				}
			$h .= '</ul>';
		$h .= '</div>';

		return $h;

	}

	protected function getChangedProduct(array $product): string {

		$eOffer = $product['offer'];
		$eProduct = $eOffer['product'];

		$name = '<b>'.encode($eProduct->getName(withPrincipal: TRUE)).'</b>';

		$quantity = fn(float $number) => ($eOffer['packaging'] === NULL) ?
			\product\UnitUi::getValue($number, $eProduct['unit']) :
			s("{value} colis", $number);

		return match($product['warning']) {
			'number' => $this->getChangedNumber($product, $name, $quantity),
			'preparation' => s("{product} se commande au plus tard {value}, il est désormais trop tard pour le commander sur cette livraison.", ['product' => $name, 'value' => \catalog\OfferUi::getPreparationDelayLabel($eOffer->getPreparationDelay())]),
			'min' => s("{product} se commande à partir de {value}, la quantité a été relevée à ce minimum.", ['product' => $name, 'value' => $quantity($eOffer['limitMin'])]),
			'vat' => s("{product} ne peut pas être commandé pour le moment. Retirez-le de votre panier pour valider votre commande.", ['product' => $name])
		};

	}

	protected function getChangedNumber(array $product, string $name, \Closure $quantity): string {

		if($product['number'] === 0.0) {
			return s("{product} n'est plus disponible.", ['product' => $name]);
		}

		$eOffer = $product['offer'];

		// « qu'un » ne se dit que d'un produit compté sans unité ni colis
		if(
			$product['number'] === 1.0 and
			$eOffer['packaging'] === NULL and
			$eOffer['product']['unit']->empty()
		) {
			return s("{product}, il n'en reste qu'un, vous en aviez demandé {ordered}.", ['product' => $name, 'ordered' => $quantity($product['ordered'])]);
		}

		return s("{product}, il n'en reste que {value}, vous en aviez demandé {ordered}.", ['product' => $name, 'value' => $quantity($product['number']), 'ordered' => $quantity($product['ordered'])]);

	}

	public function getSummary(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference, \Collection $cItem, \Collection $cItemDue, float $priceDue, array $basketByStructure): string {

		\Asset::css('catalog', 'offer.css');

		$eDate->expects(['cOffer']);

		$lines = array_reduce($basketByStructure, fn($sum, $basket) => $sum + count($basket['products']), 0);

		$h = '';

		$approximateDue = FALSE;

		if($cItemDue->notEmpty()) {
			$h .= $this->getSummaryDue($eShop, $eDate, $cItemDue, $priceDue, $basketByStructure === [], $approximateDue);
		}

		$h .= \main\DesignUi::getTitle(
			'h2',
			$cItemDue->empty() ?
				s("Mon panier").' (<span id="shop-basket-articles">'.$lines.'</span>)' :
				s("En plus cette semaine").($lines > 0 ? ' '.\main\DesignUi::getCounter($lines, attributes: ['id' => 'shop-basket-articles']) : ''),
			'<a href="'.ShopUi::dateModifyUrl($eShop, $eDate, $eSaleReference).'" class="btn btn-outline-primary">'.\main\DesignUi::getGestureLabel('chevron-left', s("Modifier ma sélection")).'<span class="hide-sm-up">'.s("Modifier").'</span></a>'
		);

		$total = 0.0;
		$approximate = FALSE;

		$h .= '<div id="shop-basket-summary-list" class="mb-2">';

			if($basketByStructure === []) {

				$h .= '<div class="util-empty">'.s("Aucun produit").'</div>';

			} else {

				$h .= '<table class="table-unstyled stick-xs tr-bordered">';

					// La colonne Colis ne s'écrit que si un produit du panier se vend au colis, comme sur la facture
					$withPackaging = (
						$eDate['type'] === Date::PRO and
						array_any($basketByStructure, fn(array $basket) => array_any($basket['products'], fn(array $product) => $product['offer']['packaging'] !== NULL))
					);

					$columns = 6 + (int)$withPackaging;

					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th colspan="2">'.s("Produit").'</th>';
							if($withPackaging) {
								$h .= '<th class="hide-sm-down">'.s("Colis").'</th>';
							}
							$h .= '<th>'.s("Quantité").'</th>';
							$h .= '<th class="text-end hide-xs-down">'.s("Prix unitaire").'</th>';
							$h .= '<th class="text-end">'.s("Total").'</th>';
							$h .= '<th class="basket-summary-action hide-xs-down"></th>';
						$h .= '</tr>';
					$h .= '</thead>';

					foreach($basketByStructure as $basket) {

						$eStructure = $basket['structure'];

						if($eShop['shared']) {
							$h .= '<tbody>';
								$h .= '<tr class="shop-basket-summary-structure">';
									$h .= '<td colspan="'.$columns.'">'.encode($eStructure['name']).'</td>';
								$h .= '</tr>';
							$h .= '</tbody>';
						}

						$total += $basket['price'];

						$subTotal = 0;
						$subApproximate = FALSE;

						$h .= $this->getProducts($eShop, $eDate, $cItem, $basket['products'], $withPackaging, $subTotal, $subApproximate);

						$h .= '<tbody>';

							$approximate = $subApproximate ?: $approximate;
							$isTotal = (
								count($basketByStructure) === 1 and
								$cItemDue->empty()
							);

							if($basket['priceInitial'] !== NULL) {

								$discountAmount = -1 * ($basket['priceInitial'] - $basket['price']);

								$h .= $this->getSummaryTotal(
									$withPackaging,
									$subApproximate,
									$isTotal ? s("Total avant remise") : s("Sous-total avant remise"),
									\util\TextUi::money($basket['priceInitial']).' '.\catalog\OfferUi::getTaxes($eDate)
								);
								$h .= $this->getSummaryTotal($withPackaging, $subApproximate, s("Remise <i>- {value} %</i>", $basket['discount']), \util\TextUi::money($discountAmount).' '.\catalog\OfferUi::getTaxes($eDate), $isTotal);

							}

							$h .= $this->getSummaryTotal(
								$withPackaging,
								$subApproximate,
								$isTotal ? s("Total") : s("Sous-total"),
								\util\TextUi::money($basket['price']).' '.\catalog\OfferUi::getTaxes($eDate)
							);

						$h .= '</tbody>';

					}

					if($cItemDue->notEmpty()) {

						$h .= '<tfoot>';
							$h .= $this->getSummaryTotal($withPackaging, $approximate or $approximateDue, s("Total de la semaine, contrats compris"), \util\TextUi::money(round($total + $priceDue, 2)).' '.\catalog\OfferUi::getTaxes($eDate), TRUE);
						$h .= '</tfoot>';

					} else if(count($basketByStructure) > 1) {

						$h .= '<tfoot>';
							$h .= $this->getSummaryTotal($withPackaging, $approximate, s("Total"), \util\TextUi::money($total).' '.\catalog\OfferUi::getTaxes($eDate), TRUE);
						$h .= '</tfoot>';

					}

				$h .= '</table>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getSummaryDue(Shop $eShop, Date $eDate, \Collection $cItemDue, float $priceDue, bool $withTotal, bool &$approximate): string {

		// La colonne Colis ne s'écrit que si une ligne se vend au colis, comme sur la facture
		$withPackaging = ($eDate['type'] === Date::PRO and $cItemDue->contains(fn(\selling\Item $eItem) => $eItem['packaging'] !== NULL));

		$h = '<h2>'.s("Dû au titre de mes contrats").' '.\main\DesignUi::getCounter($cItemDue->count()).'</h2>';

		$h .= '<div id="shop-basket-summary-due" class="mb-2">';
			$h .= '<table class="table-unstyled stick-xs tr-bordered">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th colspan="2">'.s("Produit").'</th>';
						if($withPackaging) {
							$h .= '<th class="hide-sm-down">'.s("Colis").'</th>';
						}
						$h .= '<th>'.s("Quantité").'</th>';
						$h .= '<th class="text-end hide-xs-down">'.s("Prix unitaire").'</th>';
						$h .= '<th class="text-end">'.s("Total").'</th>';
						$h .= '<th class="basket-summary-action hide-xs-down"></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				foreach($cItemDue as $eItem) {

					$number = $eItem['number'];

					if($eItem['packaging'] !== NULL) {
						$number *= $eItem['packaging'];
					}

					// Un particulier lit ses prix sans mention, un client professionnel lit « HT » derrière ses prix hors taxes,
					// même sur une date pour les particuliers
					$taxes = match($eItem['sale']['taxes']) {
						\selling\Sale::INCLUDING => '',
						\selling\Sale::EXCLUDING => $eItem['sale']->getTaxes()
					};

					$unitPrice = \util\TextUi::money($eItem['unitPrice']).' '.$taxes.\product\UnitUi::getBy($eItem['unit'], short: TRUE);

					$packaging = ($eItem['packaging'] === NULL) ? NULL : s("Colis de {value}", \product\UnitUi::getValue($eItem['packaging'], $eItem['unit'], TRUE));

					$itemApproximate = (
						$eShop->isApproximate() and
						$eItem['unit']->notEmpty() and
						$eItem['unit']['approximate']
					);

					$h .= '<tbody>';
						$h .= '<tr>';
							$h .= '<td class="td-min-content">';
								if(
									$eItem['product']->notEmpty() and
									$eItem['product']['vignette'] !== NULL
								) {
									$h .= \product\ProductUi::getVignette($eItem['product'], '3rem', public: TRUE);
								}
							$h .= '</td>';
							$h .= '<td class="basket-summary-product">';
								$h .= encode($eItem['name']);
								if($eShop['shared']) {
									$h .= '<div class="util-annotation">'.encode($eItem['structure']['name']).'</div>';
								}
								$h .= '<div class="hide-sm-up">';
									$h .= '<small style="white-space: nowrap">'.$unitPrice.'</small>';
									// Le colis suit le prix sous le nom du produit : sous 576 px, ni sa colonne ni celle du prix unitaire ne s'affichent
									if($packaging !== NULL) {
										$h .= '<div><small>'.$packaging.'</small></div>';
									}
								$h .= '</div>';
							$h .= '</td>';
							if($withPackaging) {
								$h .= '<td class="hide-sm-down">';
									if($packaging !== NULL) {
										$h .= $packaging;
									}
								$h .= '</td>';
							}
							$h .= '<td>'.\product\UnitUi::getValue($number, $eItem['unit'], TRUE).'</td>';
							$h .= '<td class="text-end hide-xs-down">';
								$h .= $unitPrice;
								// De 576 à 767 px, la colonne Colis est masquée et le prix paraît : le colis passe d'une cellule du tableau à une autre, ce que le CSS ne sait pas faire
								if($packaging !== NULL) {
									$h .= '<div class="hide-md-up">'.$packaging.'</div>';
								}
							$h .= '</td>';
							$h .= '<td class="text-end">';
								if($itemApproximate) {
									$h .= '<div class="shop-product-around">'.s("environ").'</div>';
								}
								$h .= \util\TextUi::money($eItem['price']).' '.$taxes;
							$h .= '</td>';
							$h .= '<td class="basket-summary-action hide-xs-down"></td>';
						$h .= '</tr>';
					$h .= '</tbody>';

					$approximate = ($approximate or $itemApproximate);

				}

				if($withTotal) {
					$h .= '<tfoot>';
						$h .= $this->getSummaryTotal($withPackaging, $approximate, s("Total de la semaine, contrats compris"), \util\TextUi::money($priceDue).' '.\catalog\OfferUi::getTaxes($eDate), TRUE);
					$h .= '</tfoot>';
				}

			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	protected function getSummaryTotal(bool $withPackaging, bool $approximate, string $label, string $content, bool $isTotal = FALSE): string {

		$h = '<tr class="'.($isTotal ? 'shop-basket-summary-structure' : '').'">';
			$h .= '<td class="hide-xs-down"></td>';
			if($withPackaging) {
				$h .= '<td class="hide-sm-down"></td>';
			}
			$h .= '<td class="text-end" colspan="3"><b>'.$label.'</b></td>';
			$h .= '<td class="text-end" style="font-weight: bold">';
				if($approximate) {
					$h .= '<div class="shop-product-around">'.s("environ").'</div>';
				}
				$h .= $content;
			$h .= '</td>';
			$h .= '<td class="basket-summary-action hide-xs-down"></td>';
		$h .= '</tr>';

		return $h;

	}

	public function getProducts(Shop $eShop, Date $eDate, \Collection $cItem, array $products, bool $withPackaging, float &$total, bool &$approximate): string {

		$h = '';

		foreach($products as $product) {

			$eOffer = $product['offer'];
			$eProduct = $eOffer['product'];

			[
				'order' => $available
			] = \catalog\OfferLib::getReallyAvailable($eOffer, $eProduct, $cItem, $eDate);

			$deleteAttributes = [
				'data-confirm' => s("Souhaitez-vous réellement supprimer ce produit ?"),
				'onclick' => 'BasketManage.deleteProduct('.$eDate['id'].', '.$eProduct['id'].')',
			];

			// Le palier retenu dépend de la quantité de cette ligne : le prix affiché ici est celui
			// que la vente figera, et l'ancien passe au-dessus, barré, comme pour une remise.
			$stepPrice = $eOffer->getPriceForNumber($product['number']);
			$stepPriceInitial = $eOffer->getPriceInitialForNumber($product['number']);

			$unitPrice = '';
			$unit = ' '.\catalog\OfferUi::getTaxes($eOffer).\product\UnitUi::getBy($eProduct['unit'], short: TRUE);

			if($stepPriceInitial !== NULL) {
				$unitPrice .= new \product\PriceUi()->priceWithoutDiscount($stepPriceInitial, unit: $unit);
			}

			$unitPrice .= \util\TextUi::money($stepPrice).$unit;
			$price = round($stepPrice * $product['number'] * ($eOffer['packaging'] ?? 1), 2);
			$packaging = ($eOffer['packaging'] === NULL) ? NULL : s("Colis de {value}", \product\UnitUi::getValue($eOffer['packaging'], $eProduct['unit'], TRUE));

			$h .= '<tbody>';
				$h .= '<tr class="'.($product['warning'] !== NULL ? 'basket-summary-changed' : '').'">';
					$h .= '<td class="td-min-content">';
						if($eProduct['vignette'] !== NULL) {
							$h .= \product\ProductUi::getVignette($eProduct, '3rem', public: TRUE);
						}
					$h .= '</td>';
					$h .= '<td class="basket-summary-product">';
						$h .= encode($eProduct->getName(withPrincipal: TRUE));
						$h .= '<div class="hide-sm-up">';
							$h .= '<small style="white-space: nowrap">'.$unitPrice.'</small>';
							// Le colis suit le prix sous le nom du produit : sous 576 px, ni sa colonne ni celle du prix unitaire ne s'affichent
							if($packaging !== NULL) {
								$h .= '<div><small>'.$packaging.'</small></div>';
							}
						$h .= '</div>';
					$h .= '</td>';
					if($withPackaging) {
						$h .= '<td class="hide-sm-down">';
							if($packaging !== NULL) {
								$h .= $packaging;
							}
						$h .= '</td>';
					}
					$h .= '<td>';
						// Une ligne à zéro n'a plus rien à corriger : elle reste pour que le client voie ce qu'il a perdu
						if($product['number'] === 0.0) {
							$h .= match($product['warning']) {
								'number' => '<span class="badge badge-danger">'.\Asset::icon('x-circle-fill').' '.s("Rupture de stock").'</span>',
								'preparation', 'vat' => \product\UnitUi::getValue(0.0, $eProduct['unit'], TRUE)
							};
						} else {
							$h .= \catalog\OfferUi::numberOrder($eShop, $eDate, $eProduct, $eOffer, $product['number'], $available);
						}
					$h .= '</td>';
					$h .= '<td class="text-end hide-xs-down">';
						$h .= $unitPrice;
						if($packaging !== NULL) {
							$h .= '<div class="hide-md-up">'.$packaging.'</div>';
						}
					$h .= '</td>';
					$h .= '<td class="text-end">';

						if(
							$eShop->isApproximate() and
							$eProduct['unit']->notEmpty() and
							$eProduct['unit']['approximate']
						) {
							$h .= '<div class="shop-product-around">'.s("environ").'</div>';
							$approximate = TRUE;
						}

						$h .= \util\TextUi::money($price).' '.\catalog\OfferUi::getTaxes($eOffer);

					$h .= '</td>';
					$h .= '<td class="basket-summary-action hide-xs-down text-center">';
						$h .= '<a '.attrs($deleteAttributes).'>'.\Asset::icon('trash').'</a>';
					$h .= '</td>';
				$h .= '</tr>';
			$h .= '</tbody>';

			$total += $price;

		}

		return $h;

	}

	public function getAuthenticateAccount(): string {

		$h = '<div class="shop-block">';
		$h .= '<h4>'.s("Connexion nécessaire").'</h4>';
		$h .= '<p>'.s("Pour continuer, veuillez vous connecter avec le compte qui vous a servi à passer cette commande.").'</p>';
		$h .= '</div>';
		$h .= new \user\UserUi()->logInBasic();

		return $h;

	}

	public function getAuthenticateAll(\user\User $eUser): string {

		$h = '';

		$h .= '<div class="shop-block">';
		$h .= '<h4>'.s("Votre panier est enregistré !").'</h4>';
		$h .= '<p>'.s("Pour confirmer votre commande, veuillez vous connecter si vous avez déjà un compte. Si vous êtes un nouveau client, saisissez quelques informations qui permettront à votre producteur de vous reconnaître !").'</p>';
		$h .= '</div>';

		$h .= '<div class="shop-identification">';
			$h .= '<div>';
				$h .= '<h2>'.s("Déjà inscrit ?").'</h2>';
				$h .= new \user\UserUi()->logInBasic();
			$h .= '</div>';
			$h .= '<div>';
				$h .= '<h2>'.s("Nouveau client ?").'</h2>';
				$h .= new \user\UserUi()->signUp('/inscription/client', $eUser, new \structure\Invite(), LIME_REQUEST, origin: 'shop');
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	public function getPaymentOrder(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference, bool $withModify = TRUE): string {

		$eSaleReference->expects(['isApproximate']);

		$h = \main\DesignUi::getTitle('h2', s("Ma commande"), $withModify ? '<a href="'.ShopUi::dateModifyUrl($eDate['shop'], $eDate, $eSaleReference).'&edit" target="_parent" class="btn btn-outline-primary">'.\Asset::icon('chevron-left').' '.s("Modifier la commande").'</a>' : '');
		$h .= '<div class="mb-2">';
			$h .= '<dl class="shop-summary shop-summary-2">';
				$h .= '<dt>'.s("Nom").'</dt>';
				$h .= '<dd>'.encode($eSaleReference['customer']->getName()).'</dd>';
				$h .= '<dt>'.s("Montant à régler").'</dt>';
				$h .= '<dd>';
					if($eSaleReference['isApproximate']) {
						$h .= s("environ").' ';
					}
					$h .= \util\TextUi::money($eSaleReference['priceIncludingVat']);
				$h .= '</dd>';
			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	public function getAccount(\user\User $eUser): string {

		if($eUser->exists() === FALSE) {
			return '<br/>';
		}

		$h = \main\DesignUi::getTitle('h2', s("Mon compte client"), \user\UserSetting::$accountOpen ? '<a href="/user/settings:updateUser" class="btn btn-outline-primary">'.s("Mettre à jour").'</a>' : '');
		$h .= '<div class="mb-2">';
			$h .= '<dl class="shop-summary shop-summary-'.($eUser['phone'] ? 3 : 2).'">';
				$h .= '<dt>'.s("Nom").'</dt>';
				$h .= '<dd>'.encode($eUser['firstName'].' '.$eUser['lastName']).'</dd>';
				$h .= '<dt>'.s("Adresse-mail").'</dt>';
				$h .= '<dd>'.encode($eUser['email']).'</dd>';

				if($eUser['phone']) {
					$h .= '<dt>'.s("Numéro téléphone").'</dt>';
					$h .= '<dd>'.encode($eUser['phone']).'</dd>';
				}
			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	public function getComment(Shop $eShop, \selling\Sale $eSaleExisting): string {

		if($eShop['comment'] === FALSE) {
			return '';
		}

		$h = '<h2>'.s("Laisser un commentaire").'</h2>';

		if($eShop['commentCaption'] !== NULL) {
			$h .= '<h4>'.encode($eShop['commentCaption']).'</h4>';
		}

		$h .= '<div class="mb-3">';
			$h .= (new \util\FormUi())->dynamicField($eSaleExisting, 'shopComment', function(\PropertyDescriber $d) {
				$d->attributes['id'] = 'basket-comment';
			});
		$h .= '</div>';


		return $h;

	}

	public function getSubmitBasket(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference, \user\User $eUserOnline, Point $ePointSelected): string {

		$class = (
			$eShop['anonymous'] or
			$eShop['hasPoint'] === FALSE or
			$eDate['ccPoint']->empty() or
			(
				$ePointSelected->notEmpty() and (
					($ePointSelected['type'] === Point::HOME and $eUserOnline->hasDeliveryAddress()) or
					($ePointSelected['type'] === Point::PLACE)
				)
			)
		) ? '' : 'hide';

		if($eShop['anonymous']) {
			$class .= ' shop-basket-anonymous';
		}

		$h = '<div id="shop-basket-submit" class="'.$class.'" onrender="BasketManage.checkBasketButtons('.$eDate['id'].');">';

			$h .= \main\DesignUi::getTitle('h2', match($eShop['type']) {
				Shop::PRO => s("Valider ma commande"),
				Shop::PRIVATE => s("Valider ma commande de <span>{value}</span> {taxes}", ['span' => '<span id="shop-basket-price">', 'taxes' => \catalog\OfferUi::getTaxes($eDate)])
			});

			$h .= '<div class="shop-basket-submit-order-error color-danger-on-light hide">'.s("Vous n'avez pas atteint le minimum de commande pour ce mode de livraison, nous vous remercions de bien vouloir compléter vos achats !").'</div>';

			if(
				($eShop['hasPoint'] === FALSE or $eDate['ccPoint']->empty()) and
				$eShop['orderMin'] > 0
			) {
				$h .= '<div id="shop-basket-order-min" class="color-danger-on-light mb-1 hide" data-order-min="'.$eShop['orderMin'].'">'.\Asset::icon('cart').'  '.s("Minimum de commande de {value} non atteint", \util\TextUi::money($eShop['orderMin'])).'</div>';
			}
			$h .= '<div id="shop-basket-submit-approximate" class="shop-info hide">'.s("J'ai bien noté que certains produits de ma commande nécessitent une pesée, et que le montant communiqué par le producteur pourra être légèrement différent de celui affiché sur cette page.").'</div>';
			$h .= '<div class="shop-basket-submit-order-valid">';

				$h .= $this->getTermsBasket($eShop);

				if(
					$eSaleReference->notEmpty() and
					$eSaleReference['preparationStatus'] === \selling\Sale::BASKET
				) {

					$h .= '<div class="basket-buttons hide" data-ref="basket-update">';
						$h .= '<a onclick="BasketManage.doUpdate('.$eDate['id'].');" class="btn btn-lg btn-secondary">'.s("Valider ma commande").' '.\Asset::icon('chevron-right').'</a> ';
					$h .= '</div>';

				} else {

					$h .= '<div class="basket-buttons hide" data-ref="basket-create">';
						$h .= '<a onclick="BasketManage.doCreate('.$eDate['id'].');" class="btn btn-lg btn-secondary">'.s("Valider ma commande").' '.\Asset::icon('chevron-right').'</a> ';
					$h .= '</div>';

					$h .= '<div class="basket-buttons hide" data-ref="basket-update">';
						$h .= '<a onclick="BasketManage.doUpdate('.$eDate['id'].');" class="btn btn-lg btn-secondary">'.s("Valider la modification de commande").' '.\Asset::icon('chevron-right').'</a> ';
						$h .= '<a href="'.\shop\ShopUi::confirmationUrl($eShop, $eDate, $eSaleReference).'" class="btn btn-lg btn-outline-secondary">'.s("Conserver ma commande initiale").'</a> ';
					$h .= '</div>';

				}

			$h .= '</div>';

			$h .= '<br/><br/><br/>';

		$h .= '</div>';


		return $h;

	}

	public function getTermsBasket(Shop $eShop): string {

		$eShop->expects(['terms', 'termsField']);

		if($eShop['terms'] === NULL) {
			return '';
		}

		if($eShop['termsField']) {

			$h = '<label class="mb-1">';
				$h .= new \util\FormUi()->inputCheckbox('terms').'  ';
				$h .= s("J'ai lu et j'accepte les <link>conditions générales de vente</link>.", ['link' => '<a href="'.ShopUi::url($eShop).':conditions">']);
			$h .= '</label>';

		} else {

			$h = '<div class="mb-1">';
				$h .= s("En validant ma commande, je confirme que j'ai lu et que j'accepte les <link>conditions générales de vente</link>.", ['link' => '<a href="'.ShopUi::url($eShop).':conditions">']);
			$h .= '</div>';

		}

		return $h;

	}

	public function getTerms(Shop $eShop): \Panel {

		if($eShop['terms'] !== NULL) {
			$h = new \editor\EditorUi()->value($eShop['terms']);
		} else {
			$h = '<div class="util-empty">'.s("Il n'y a pas encore de conditions générales de vente sur la boutique.").'</div>';
		}

		return new \Panel(
			id: 'panel-basket-conditions',
			title: s("Conditions générales de vente"),
			body: $h
		);

	}

	public function getDeliveryForm(Shop $eShop, Date $eDate, \Collection $ccPoint, \user\User $eUser, Point $ePointSelected): string {

		$h = '';

		if(
			$eShop['hasPoint'] === FALSE or
			$ccPoint->empty()
		) {

			if($eUser->exists() === FALSE) {
				$h .= '<div id="shop-basket-address-wrapper">';
					$h .= $this->getContactForm($eShop, $eDate, $eUser);
				$h .= '</div>';
			}

			return $h;

		}

		$h .= '<div id="shop-basket-point">';
			$h .= new PointUi()->getField($eShop, $ccPoint, $ePointSelected);
		$h .= '</div>';

		$h .= '<div id="shop-basket-address-wrapper" data-type="'.($ePointSelected->empty() ? '' : $ePointSelected['type']).'">';

			if($eUser->exists()) {

				$h .= $this->getAddress($eUser);

				if($eUser->hasDeliveryAddress() === FALSE) {
					$h .= $this->getAddressForm($eShop, $eDate, $eUser, withForm: TRUE);
				}

			} else {
				$h .= $this->getContactForm($eShop, $eDate, $eUser);
			}

		$h .= '</div>';

		return $h;

	}

	public function getContactForm(Shop $eShop, Date $eDate, \user\User $eUser): string {

		$form = new \util\FormUi();

		$h = $form->open('shop-basket-anonymous');

			$h .= '<div class="mb-2">';

				$h .= '<h2>'.s("Mes coordonnées").'</h2>';
				$h .= '<p class="shop-info">'.s("Votre producteur a besoin de vos coordonnées pour vous contacter en cas de besoin à propos de votre commande.").'</p>';
				$h .= '<h3>'.s("J'ai un compte client").' '.\Asset::icon('arrow-right-short').' <a href="'.ShopUi::getLogInUrl().'" class="btn btn-outline-secondary">'.s("Je me connecte").'</a></h3>';

				$h .= '<div class="form-columns form-columns-33">';
					$h .= \main\DesignUi::getTitle('h3', s("Je n'ai pas de compte client"), '<a onclick="BasketManage.resetAnonymous()" id="shop-basket-anonymous-reset" class="hide btn btn-outline-secondary">'.s("Réinitialiser").'</a>');
					$h .= $form->dynamicGroups($eUser, ['firstName', 'lastName', 'email', 'phone']);
				$h .= '</div>';
				$h .= '<div id="shop-basket-create-user" class="shop-block mt-1">';
					$h .= \main\DesignUi::getActionBar(
						s("Créez un compte client pour enregistrer vos coordonnées si vous pensez commander régulièrement !"),
						' <a onclick="BasketManage.createUser()" class="btn btn-outline-secondary">'.s("Créer un compte").'</a>',
						'shop-basket-create-question'
					);
					$h .= '<div class="shop-basket-create-answer hide">';
						$h .= s("Pour créer un compte client, il vous suffit de taper un mot de passe.<br/>Vous retrouverez ensuite l'historique de vos commandes et pourrez vous connecter avec votre adresse e-mail la prochaine fois.");
						$h .= new \user\UserUi()->getPasswordFields($form);
					$h .= '</div>';
				$h .= '</div>';

			$h .= '</div>';

			$h .= $this->getAddressForm($eShop, $eDate, $eUser, withForm: FALSE);

		$h .= $form->close();

		return $h;

	}

	public function getPhoneForm(Shop $eShop, Date $eDate, \user\User $eUser): string {

		$h = '<h2>'.s("Mon numéro de téléphone").'</h2>';
		$h .= '<p class="shop-info">';
			$h .= s("Un numéro de téléphone est nécessaire pour que le producteur puisse vous contacter en cas de besoin à propos de votre commande.");
		$h .= '</p>';

		$form = new \util\FormUi();

		$h .= $form->openAjax(\shop\ShopUi::userUrl($eShop, $eDate, ':doUpdatePhone'));

			$h .= $form->dynamicField($eUser, 'phone').'<br/><br/>';
			$h .= $form->submit(s("Enregistrer le numéro").' '.\Asset::icon('chevron-right'), ['class' => 'btn btn-lg btn-secondary']);

		$h .= $form->close();

		return $h;

	}

	public function getAddressForm(Shop $eShop, Date $eDate, \user\User $eUser, bool $withForm): string {

		$h = '<div id="shop-basket-address-form" data-wrapper="address">';

			$h .= '<h2>'.s("Mon adresse de livraison").'</h2>';
			$h .= '<p class="shop-info">';
				$h .= s("Veuillez saisir une adresse qui correspond au lieu de livraison que vous avez choisi.");
			$h .= '</p>';

			$form = new \util\FormUi();

			if($withForm) {
				$h .= $form->openAjax(\shop\ShopUi::userUrl($eShop, $eDate, ':doUpdateAddress'), ['style' => 'max-width: 40rem']);
			}

				$h .= $form->address('delivery', $eUser).'<br/>';

			if($withForm) {

					$h .= $form->submit(s("Enregistrer l'adresse").' '.\Asset::icon('chevron-right'), ['class' => 'btn btn-lg btn-secondary']);

				$h .= $form->close();

			}

		$h .= '</div>';

		return $h;

	}

	public function getAddress(\user\User $eUser): string {

		$h = '<div id="shop-basket-address-show">';

			$h .= \main\DesignUi::getTitle('h2', s("Mes coordonnées de livraison"), \user\UserSetting::$accountOpen ? '<a href="/user/settings:updateUser" class="btn btn-outline-primary">'.s("Mettre à jour").'</a>' : '');

			$h .= '<dl class="shop-summary shop-summary-1">';
				$h .= '<dt>'.s("Nom").'</dt>';
				$h .= '<dd>'.$eUser->getName().'</dd>';
				if($eUser->hasDeliveryAddress()) {
					$h .= '<dt class="shop-basket-address-lines">'.s("Adresse").'</dt>';
					$h .= '<dd class="shop-basket-address-lines" style="line-height: 1.2">'.\util\TextUi::multiline($eUser->getDeliveryAddress()).'</dd>';
				}
				$h .= '<dt>'.s("Téléphone").'</dt>';
				$h .= '<dd id="shop-basket-address-phone">'.encode($eUser['phone']).'</dd>';
			$h .= '</dl>';

			$h .= '<br/><br/>';

		$h .= '</div>';

		return $h;

	}

	public function getPayment(Shop $eShop, Date $eDate, \selling\Sale $eSale, bool $walletOnline): string {

		$eShop->expects(['paymentsSelected', 'cardMinimum']);

		\Asset::js('shop', 'basket.js');


		$h = '<h2>'.s("Mon mode de règlement").'</h2>';

		// La carte retirée pour le montant n'est pas un oubli du producteur : seul le minimum le dit
		if(
			count($eShop['paymentsSelected']) === 0 and
			$eShop['cardMinimum'] === NULL
		) {
			$h .= \main\DesignUi::getCallout('danger', s("Votre producteur n'a pas configuré de mode de règlement, veuillez vous rapprocher de lui pour finaliser la commande !"));
		}

		// La condition du geste de la carte Cagnotte, la même que dans getWalletBlock() ; la cagnotte se teste en premier, puisque acceptWalletPayment() exige le solde du client
		$walletButton = (
			in_array(\payment\MethodLib::WALLET, $eShop['paymentsSelected']) and
			($eSale->acceptWalletPayment() or $walletOnline)
		);

		// La carte retirée sous son minimum peut laisser la liste vide : une grille vide creuserait l'espace sous le titre
		if($eShop['paymentsSelected'] !== []) {

			$h .= '<div class="shop-payments">';

				foreach($this->sortPaymentWays($eShop['paymentsSelected'], $walletButton) as $payment) {

					$block = $this->getPaymentBlock($eShop, $eDate, $eSale, $payment, $walletOnline);

					// Sans geste, la carte de la cagnotte dit encore le solde, mais un clic ne ferait que lever le refus de SaleLib::createWalletPayment()
					if(
						$payment === \payment\MethodLib::WALLET and
						$walletButton === FALSE
					) {
						$h .= '<div class="shop-block shop-payment shop-payment-inert">'.$block.'</div>';
					} else {
						$h .= '<a data-ajax="'.ShopUi::userUrl($eShop, $eDate, ':doCreatePayment').ShopUi::getSalesQuery($eSale).'" post-payment="'.$payment.'" class="shop-block shop-payment">'.$block.'</a>';
					}

				}

			$h .= '</div>';

		}

		if($eShop['cardMinimum'] !== NULL) {

			// La carte était le seul mode : seul un panier modifié se règle
			if(self::isCardOnlyWithdrawn($eShop)) {
				$h .= '<div class="util-block-todo">';
					$h .= '<div class="util-block-info-text">'.self::getCardMinimumModify($eShop['cardMinimum']).'</div>';
					$h .= '<div class="util-block-info-actions">';
						$h .= '<a href="'.ShopUi::dateModifyUrl($eDate['shop'], $eDate, $eSale).'&edit" target="_parent" class="btn">'.s("Modifier la commande").'</a>';
					$h .= '</div>';
				$h .= '</div>';
			} else {
				$h .= '<p class="shop-info">'.self::getCardMinimum($eShop['cardMinimum']).'</p>';
			}

		}

		$h .= $this->getCancelOrder($eShop, $eDate, $eSale);

		return $h;

	}

	/**
	 * La carte, seul mode proposé pour cette commande, retirée sous son minimum : le bloc de getPayment() porte alors le seul
	 * « Modifier la commande » de la page, celui de getPaymentOrder() le doublerait
	 */
	public static function isCardOnlyWithdrawn(Shop $eShop): bool {

		$eShop->expects(['paymentsSelected', 'cardMinimum']);

		return (
			$eShop['cardMinimum'] !== NULL and
			$eShop['paymentsSelected'] === []
		);

	}

	public static function getCardMinimum(float $amount): string {
		return s("La carte bancaire n'est pas acceptée en dessous de {amount}.", ['amount' => \util\TextUi::money($amount)]);
	}

	public static function getCardMinimumModify(float $amount): string {
		return s("La carte bancaire n'est pas acceptée en dessous de {amount}. Modifiez votre commande pour pouvoir la régler.", ['amount' => \util\TextUi::money($amount)]);
	}

	protected function getCancelOrder(Shop $eShop, Date $eDate, \selling\Sale $eSale): string {

		if(
			$eSale->acceptCancelByCustomer() === FALSE or
			$eSale->canWriteFromShop($eShop) === FALSE
		) {
			return '';
		}

		$h = '<br/>';
		$h .= '<br/>';
		$h .= '<div class="shop-block">';
			$h .= '<h4>'.s("Vous ne souhaitez plus commander ?").'</h4>';
			$h .= '<a data-ajax="'.ShopUi::dateModifyUrl($eShop, $eDate, $eSale, ':doCancelCustomer').'" class="btn btn-outline-secondary" data-confirm="'.s("Êtes-vous sûr de vouloir annuler cette commande ?").'">'.s("Annuler la commande").'</a>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le choix du règlement d'une commande collective que la carte paie (`SharedPaymentLib::isCardPayable()`) : la
	 * carte, qui paie chaque producteur en une saisie, et le règlement en direct avec chaque producteur. Sans carte, la
	 * page n'est pas servie : la commande y est confirmée en direct.
	 */
	public function getSharedPayment(Shop $eShop, Date $eDate, \selling\Sale $eSale, \Collection $cSale): string {

		$h = '<h2>'.s("Mon mode de règlement").'</h2>';

		$h .= '<div class="shop-payments">';

			$h .= '<a href="'.ShopUi::sharedCardUrl($eShop, $eDate, $eSale).'" class="shop-block shop-payment">'.$this->getSharedCardBlock($eDate, $cSale).'</a>';
			$h .= '<a data-ajax="'.ShopUi::userUrl($eShop, $eDate, ':doCreatePayment').ShopUi::getSalesQuery($eSale).'" post-payment="direct" class="shop-block shop-payment">'.$this->getSharedDirectBlock($eDate).'</a>';

		$h .= '</div>';

		$h .= $this->getCancelOrder($eShop, $eDate, $eSale);

		return $h;

	}

	public function getSharedCardBlock(Date $eDate, \Collection $cSale): string {

		$h = '<div>';
			$h .= '<h4>'.s("Carte bancaire").'</h4>';
			$h .= '<p class="shop-payment-description">';
				$h .= s("Payez maintenant votre commande en ligne en une fois.");
				if($cSale->count() > 1) {
					$h .= ' '.s("Vous verrez un règlement pour chaque producteur dans votre relevé.");
				}
			$h .= '</p>';
			$h .= '<div class="mt-1">'.$this->getSharedParts($cSale, FALSE, $cSale->count() > 1).'</div>';
		$h .= '</div>';
		$h .= $this->getNotCancel($eDate);
		$h .= '<div class="shop-payment-submit">';
			$h .= '<span class="btn btn-secondary">'.s("Payer {value} par carte bancaire", \util\TextUi::money($this->getSharedTotal($cSale))).'</span>';
		$h .= '</div>';

		return $h;

	}

	public function getSharedDirectBlock(Date $eDate): string {

		$h = '<div>';
			$h .= '<h4>'.s("Régler chaque producteur en direct").'</h4>';
			$h .= '<p class="shop-payment-description">';
				$h .= s("Vous réglez chaque producteur au retrait de la commande, avec le mode de règlement qu'il propose.");
			$h .= '</p>';
		$h .= '</div>';
		$h .= $this->getCancel($eDate);
		$h .= '<div class="shop-payment-submit">';
			$h .= '<span class="btn btn-secondary">'.s("Choisir le règlement en direct").'</span>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * La saisie de la carte d'une commande collective. Le prestataire rend le champ de la carte autour du texte et du
	 * bouton (`SharedCardUi::getForm()`) : il enregistre la carte, puis fait prélever chaque part par le serveur.
	 */
	public function getSharedCard(Shop $eShop, Date $eDate, \selling\Sale $eSale, \Collection $cSale): string {

		$query = ShopUi::getSalesQuery($eSale);

		$h = '<h2>'.s("Paiement par carte bancaire").'</h2>';

		// L'enregistrement de la carte, puis chaque part chez son producteur
		$content = '<p class="mt-1">';
			if($cSale->count() > 1) {
				$content .= s("Votre banque peut vous demander de valider l'enregistrement de votre carte, puis chacun des {value} paiements.", $cSale->count());
			} else {
				$content .= s("Votre banque peut vous demander de valider l'enregistrement de votre carte, puis le paiement.");
			}
		$content .= '</p>';

		$content .= '<button type="submit" class="btn btn-lg btn-secondary" data-waiter="'.s("Paiement en cours...").'">'.s("Payer {value}", \util\TextUi::money($this->getSharedTotal($cSale))).'</button>';

		$h .= SharedCardUi::getForm([
			'setupUrl' => ShopUi::userUrl($eShop, $eDate, ':doSharedCardSetup').$query,
			'chargeUrl' => ShopUi::userUrl($eShop, $eDate, ':doSharedCardCharge').$query,
			'returnUrl' => ShopUi::sharedCardUrl($eShop, $eDate, $eSale),
			'declinedUrl' => ShopUi::confirmationUrl($eShop, $eDate, $eSale).'&declined=1',
			'declined' => s("Votre carte a été refusée. Aucun paiement n'a été débité et votre commande n'est pas encore confirmée."),
			'failed' => s("Le paiement n'a pas pu être envoyé à votre banque. Aucun paiement n'a été débité, vous pouvez réessayer dans quelques minutes.")
		], $content);

		$h .= '<a href="'.ShopUi::paymentUrl($eShop, $eDate, $eSale).'" class="btn btn-outline-primary">'.\Asset::icon('chevron-left').' '.s("Choisir un autre mode de règlement").'</a>';

		return $h;

	}

	/**
	 * La part de chaque producteur : dans la carte du règlement, avec le total que rien ne précède, et dans la
	 * confirmation, sous le montant de la commande.
	 */
	protected function getSharedParts(\Collection $cSale, bool $withHeader, bool $withTotal): string {

		\Asset::css('selling', 'order.css');

		$h = '<table class="table-unstyled tr-bordered">';

			if($withHeader) {
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Producteur").'</th>';
						$h .= '<th class="text-end">'.s("Montant").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
			}

			$h .= '<tbody>';

				foreach($cSale as $eSale) {
					$h .= '<tr>';
						$h .= '<td>'.encode($eSale['structure']['name']).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($eSale['priceIncludingVat']).'</td>';
					$h .= '</tr>';
				}

				if($withTotal) {
					$h .= '<tr class="order-summary-total">';
						$h .= '<td><b>'.s("Total").'</b></td>';
						$h .= '<td class="text-end"><b>'.\util\TextUi::money($this->getSharedTotal($cSale)).'</b></td>';
					$h .= '</tr>';
				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	// La somme des parts que la carte débite, une par vente, sur les ventes affichées à côté
	protected function getSharedTotal(\Collection $cSale): float {
		return round($cSale->sum('priceIncludingVat'), 2);
	}

	/**
	 * Les modes dans l'ordre reçu, sauf une cagnotte sans geste : elle n'a rien à choisir, donc elle passe
	 * après les modes qui portent un bouton, pour ne pas les repousser sous l'écran d'un téléphone.
	 */
	public function sortPaymentWays(array $payments, bool $walletButton): array {

		if(in_array(\payment\MethodLib::WALLET, $payments) and $walletButton === FALSE) {
			return [...array_values(array_diff($payments, [\payment\MethodLib::WALLET])), \payment\MethodLib::WALLET];
		}

		return $payments;

	}

	public function getPaymentBlock(Shop $eShop, Date $eDate, \selling\Sale $eSale, ?string $payment, bool $walletOnline): string {

		$eDate->expects(['orderEndAt']);

		return match($payment) {
			\payment\MethodLib::ONLINE_CARD => $this->getOnlineCardBlock($eShop, $eDate, $eSale),
			\payment\MethodLib::TRANSFER => $this->getTransferBlock($eShop, $eDate),
			\payment\MethodLib::WALLET => $this->getWalletBlock($eShop, $eDate, $eSale, $walletOnline),
			default => $this->getDirectBlock($eShop, $eDate),
		};

	}

	public function getOnlineCardBlock(Shop $eShop, Date $eDate, \selling\Sale $eSale): string {

		$h = '<div>';
			$h .= '<h4>'.s("Carte Bancaire").'</h4>';
			$h .= '<p class="shop-payment-description">';
				$h .= s("Payez maintenant votre commande en ligne avec votre carte bancaire.");
			$h .= '</p>';
		$h .= '</div>';
		$h .= $this->getCancelStatus($eShop, $eDate, \payment\MethodLib::ONLINE_CARD);
		$h .= '<div class="shop-payment-submit">';
			$h .= '<span class="btn btn-secondary">'.s("Payer {value} par carte bancaire", \util\TextUi::money($eSale['priceIncludingVat'])).'</span>';
		$h .= '</div>';

		return $h;

	}

	public function getTransferBlock(Shop $eShop, Date $eDate): string {

		$h = '<div>';
			$h .= '<h4>'.s("Virement Bancaire").'</h4>';
			$h .= '<p class="shop-payment-description">';
				$h .= $eShop['paymentTransferHow'] ? encode($eShop['paymentTransferHow']) : s("Vous paierez plus tard votre commande par virement bancaire à réception de facture.");
			$h .= '</p>';
		$h .= '</div>';
		$h .= $this->getCancelStatus($eShop, $eDate, \payment\MethodLib::TRANSFER);
		$h .= '<div class="shop-payment-submit">';
			$h .= '<span class="btn btn-secondary">'.s("Choisir le paiement par virement bancaire").'</span>';
		$h .= '</div>';

		return $h;

	}

	public function getWalletBlock(Shop $eShop, Date $eDate, \selling\Sale $eSale, bool $walletOnline): string {

		$wallet = $eSale['customer']['wallet'];


		$h = '<div>';
			$h .= '<h4>'.s("Cagnotte").'</h4>';
			if($eSale->acceptWalletPayment() or $walletOnline) {
				$h .= '<p class="shop-payment-description">';
					$h .= s("Vous disposez de {value} sur votre cagnotte.", \util\TextUi::money($wallet));
				$h .= '</p>';
			} else {
				$h .= '<p class="mb-0">';
					$h .= s("Votre cagnotte de {value} ne couvre pas cette commande.", \util\TextUi::money($wallet));
				$h .= '</p>';
			}
			if(get_exists('refilled')) {
				$h .= '<div class="color-secondary mt-1" style="grid-row: span 2">';
					$h .= \Asset::icon('check-circle').' '.s("Votre paiement a réussi et votre cagnotte a bien été créditée du montant que vous avez réglé !");
				$h .= '</div>';
			}
		$h .= '</div>';

		if($eSale->acceptWalletPayment()) {

			$h .= $this->getCancelStatus($eShop, $eDate, \payment\MethodLib::WALLET);

			$h .= '<div class="shop-payment-submit">';
				$h .= '<span class="btn btn-secondary">'.s("Payer {value} avec ma cagnotte", \util\TextUi::money($eSale['priceIncludingVat'])).'</span>';
			$h .= '</div>';

		} else if($walletOnline) {

			$h .= '<div class="color-secondary mt-1">';
				$h .= \Asset::icon('x-circle').' '.s("Vous ne pouvez pas utiliser votre cagnotte comme mode de règlement car elle est insuffisamment approvisionnée.");
			$h .= '</div>';
			$h .= '<div class="shop-payment-submit">';
				$h .= '<span class="btn btn-secondary">'.s("Recharger ma cagnotte maintenant").'</span>';
			$h .= '</div>';

		}

		return $h;

	}

	public function getDirectBlock(Shop $eShop, Date $eDate): string {

		$h = '<div>';
			$h .= '<h4>'.s("Paiement avec le producteur").'</h4>';
			$h .= '<p class="shop-payment-description">';
				$h .= $eShop['paymentOfflineHow'] ? encode($eShop['paymentOfflineHow']) : s("Vous gérez le paiement de votre commande directement avec votre producteur.");
			$h .= '</p>';
		$h .= '</div>';
		$h .= $this->getCancelStatus($eShop, $eDate, NULL);
		$h .= '<div class="shop-payment-submit">';
			$h .= '<span class="btn btn-secondary">'.s("Choisir le paiement avec le producteur").'</span>';
		$h .= '</div>';

		return $h;

	}

	protected function getCancelStatus(Shop $eShop, Date $eDate, ?string $method): string {

		if($eShop->acceptCancelPaymentMethod($method)) {
			return $this->getCancel($eDate);
		} else {
			return $this->getNotCancel($eDate);
		}

	}

	protected function getCancel(Date $eDate): string {

		if($eDate['deliveryDate'] !== NULL) {
			return '<div>'.\Asset::icon('check-lg').' '.s("Commande annulable et modifiable jusqu'au {value}.", ['value' => \util\DateUi::textual($eDate['orderEndAt'], \util\DateUi::DATE_HOUR_MINUTE)]).'</div>';
		} else {
			return '';
		}

	}

	protected function getNotCancel(Date $eDate): string {

		if($eDate['deliveryDate'] !== NULL) {
			return '<div>'.s("Commande non annulable et non modifiable.").'</div>';
		} else {
			return '';
		}

	}

	public function getPaymentStatus(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference): string {

		$class = '';
		$content = '';

		if($eSaleReference->isShared() and $eSaleReference['paymentStatus'] === \selling\Sale::PAID) {

			$content .= '<h2>'.\Asset::icon('check').' '.s("Votre commande est confirmée et payée").'</h2>';
			$content .= '<p>'.s("Vous avez reçu un e-mail de confirmation.").'</p>';

		} else if($eSaleReference->isShared() and $eSaleReference['sharedAttempt'] === SharedPaymentLib::ATTEMPT_OPEN) {

			$content .= $this->getCheckoutUnverifiedStatus($eShop, $eDate, $eSaleReference);

		} else if(
			$eSaleReference->isShared() and
			$eSaleReference['preparationStatus'] === \selling\Sale::BASKET and
			$eSaleReference['sharedAttempt'] === SharedPaymentLib::ATTEMPT_FAILED
		) {

			$content .= '<h2>'.\Asset::icon('exclamation-triangle-fill').' '.s("Le paiement de votre commande a échoué").'</h2>';
			$content .= '<p>'.s("Le paiement par carte n'a pas abouti. Aucun paiement n'a été débité et votre commande n'est pas encore confirmée.").'</p>';
			$content .= '<div class="shop-shared-retry">';
				$content .= '<a href="'.ShopUi::paymentUrl($eShop, $eDate, $eSaleReference).'" class="btn btn-transparent">'.s("Retenter un paiement").'</a>';
				$content .= '<a data-ajax="'.ShopUi::userUrl($eShop, $eDate, ':doCreatePayment').ShopUi::getSalesQuery($eSaleReference).'" post-payment="direct" class="btn btn-transparent">'.s("Régler chaque producteur en direct").'</a>';
			$content .= '</div>';

		} else if($eShop->isPersonal() and $eSaleReference['cPayment']->notEmpty()) {

			$ePayment = $eSaleReference['cPayment']->first();
			switch($ePayment['method']['fqn']) {

				case \payment\MethodLib::ONLINE_CARD :
				case \payment\MethodLib::SUMUP_CARD :

					switch($eSaleReference['paymentStatus']) {

						case \selling\Sale::PAID :
							$content .= $this->getPaidStatus();
							break;

						case \selling\Sale::FAILED :
						case \selling\Sale::NOT_PAID :
							$content .= match($eSaleReference['checkoutWaiting']) {
								\payment\PaymentOnlineLib::CHECKOUT_PAID => $this->getCheckoutPaidStatus(),
								\payment\PaymentOnlineLib::CHECKOUT_UNVERIFIED => $this->getCheckoutUnverifiedStatus($eShop, $eDate, $eSaleReference),
								NULL => $this->getFailedStatus($eShop, $eDate, $eSaleReference)
							};
							break;

					};
					break;

				case \payment\MethodLib::TRANSFER :

					$content .= $this->getConfirmedStatus();
					$content .= '<p>';
						if($eShop['hasPayment']) {
							$content .= s("Vous avez choisi de régler cette commande par virement bancaire.<br/>Vous recevrez ultérieurement une facture de votre producteur afin de procéder au règlement.");
						} else {
							$content .= s("Cette commande sera à régler par virement bancaire.<br/>Vous recevrez ultérieurement une facture de votre producteur afin de procéder au règlement.");
						}
					$content .= '</p>';
					break;

				case \payment\MethodLib::WALLET :

					switch($eSaleReference['paymentStatus']) {

						case \selling\Sale::PAID :
							$content .= $this->getPaidStatus();
							$content .= '<p>';
								if($eShop['hasPayment']) {
									$content .= s("Vous avez choisi de régler cette commande avec votre cagnotte.<br/>Le solde de votre cagnotte est désormais de {value}.", \util\TextUi::money($eSaleReference['customer']['wallet']));
								} else {
									$content .= s("Cette commande a été réglée avec votre cagnotte.<br/>Le solde de votre cagnotte est désormais de {value}.", \util\TextUi::money($eSaleReference['customer']['wallet']));
								}
							$content .= '</p>';
							break;

						case \selling\Sale::NOT_PAID :
							$content .= $this->getConfirmedStatus();
							$content .= '<p>';
								if($eShop['hasPayment']) {
									$content .= s("Vous avez choisi de régler cette commande avec votre cagnotte.<br/>Le solde de votre cagnotte est actuellement de {value} et sera débité par votre producteur ultérieurement.", \util\TextUi::money($eSaleReference['customer']['wallet']));
								} else {
									$content .= s("Cette commande sera réglée avec votre cagnotte.<br/>Le solde de votre cagnotte est actuellement de {value} et sera débité par votre producteur ultérieurement.", \util\TextUi::money($eSaleReference['customer']['wallet']));
								}
							$content .= '</p>';
							break;

					};

					break;

				case NULL :

					$content .= $this->getConfirmedStatus();
					$content .= '<p>';
						$content .= s("Vous avez choisi de régler cette commande en direct avec votre producteur.");
					$content .= '</p>';
					break;

			}

		} else {

			$content .= '<h2>'.\Asset::icon('check').' '.s("Votre commande est confirmée !").'</h2>';
			$content .= '<p>'.s("Vous avez reçu un e-mail de confirmation.").'</p>';

		}

		$h = $this->getDeliveryTitle($eDate);
		$h .= '<div class="basket-flow '.$class.'">';
			$h .= $content;

		if($eShop['embedOnly']) {
			$h .= '<div class="mt-1">';
				$h .= '<a href="'.encode($eShop['embedUrl']).'" class="color-white"><u>'.s("Retourner sur le site du producteur").'</u></a>';
			$h .= '</div>';
		}

		$h .= '</div>';

		// Une page Stripe peut-être payée ne laisse ni modifier ni annuler la commande, que l'avis du paiement va confirmer
		if(
			$eSaleReference->acceptUpdateByCustomer() and
			$eSaleReference['checkoutWaiting'] === NULL
		) {
			$h .= '<div>';
				$h .= DateUi::getUpdateLinks($eShop, $eDate, $eSaleReference);
			$h .= '</div>';
			$h .= '<br/>';
		}

		$h .= '<br/>';

		return $h;

	}

	protected function getFailedStatus(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference): string {

		$h = '<h2>'.\Asset::icon('exclamation-triangle-fill').' '.s("Le paiement de votre commande a échoué !").'</h2>';
		$h .= '<p>'.s("Votre compte n'a pas été débité et votre commande n'est pas encore confirmée. Pour confirmer votre commande, veuillez retenter un paiement.").'</p>';
		$h .= '<a href="'.\shop\ShopUi::paymentUrl($eShop, $eDate, $eSaleReference).'" class="btn btn-transparent">'.s("Retenter un paiement").'</a> ';

		return $h;

	}

	protected function getCheckoutPaidStatus(): string {

		$h = '<h2>'.\Asset::icon('hourglass-split').' '.s("Votre paiement est en cours de validation").'</h2>';
		$h .= '<p>'.s("Votre commande sera confirmée dans quelques minutes et vous recevrez un e-mail de confirmation. Vous n'avez rien à faire de plus.").'</p>';

		return $h;

	}

	protected function getCheckoutUnverifiedStatus(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference): string {

		$h = '<h2>'.\Asset::icon('exclamation-circle').' '.s("Nous ne savons pas encore si votre paiement a abouti").'</h2>';
		$h .= '<p>'.s("Pour ne pas payer deux fois, attendez l'e-mail de confirmation ou vérifiez de nouveau dans quelques minutes.").'</p>';
		$h .= '<a href="'.\shop\ShopUi::confirmationUrl($eShop, $eDate, $eSaleReference).'" class="btn btn-transparent">'.s("Vérifier mon paiement").'</a> ';

		return $h;

	}

	protected function getConfirmedStatus(): string {

		$h = '<h2>'.\Asset::icon('check').' '.s("Votre commande est confirmée !").'</h2>';
		$h .= '<p>'.s("Vous avez reçu un e-mail de confirmation.").'</p>';

		return $h;

	}

	protected function getPaidStatus(): string {

		$h = '<h2>'.\Asset::icon('check').' '.s("Votre commande est confirmée et payée !").'</h2>';
		$h .= '<p>'.s("Vous avez reçu un e-mail de confirmation.").'</p>';

		return $h;

	}

	// La commande que la structure a annulée, que son client a payée par carte ou dont il a ouvert la page de carte
	public function getConfirmationCanceled(Shop $eShop, bool $paid): string {

		$structure = encode($eShop['structure']['name']);

		$h = '<div class="shop-block">';
			$h .= '<h4>'.s("Commande annulée").'</h4>';
			if($paid) {
				$h .= '<p>'.s("{value} a annulé cette commande et vous rembourse ce que vous avez payé par carte.", $structure).'</p>';
			} else {
				$h .= '<p>'.s("{value} a annulé cette commande. Si vous l'avez payée par carte, {value} vous la rembourse.", $structure).'</p>';
			}
			$h .= '<a href="'.ShopUi::url($eShop).'" class="btn btn-secondary">'.s("Revenir sur la boutique").'</a>';
		$h .= '</div>';

		return $h;

	}

	public function getConfirmation(Shop $eShop, Date $eDate, \selling\Sale $eSaleReference, \Collection $cSale, \Collection $cItem): string {

		$h = '';

		$h .= '<div class="sale-confirmation-container">';

			$h .= '<h2>'.s("Résumé de votre commande").'</h2>';

			if($eShop->isPersonal()) {

				$h .= '<dl class="shop-summary shop-summary-2">';

					if($eSaleReference['priceIncludingVat'] !== NULL) {
						$h .= '<dt>'.s("Montant de la commande").'</dt>';
						$h .= '<dd>';
							if($eSaleReference['isApproximate']) {
								$h .= s("environ").' ';
							}
							if($eSaleReference['hasVat'] and $eSaleReference['type'] === \selling\Sale::PRO) {
								$h .= \util\TextUi::money($eSaleReference['priceExcludingVat']).' '.$eSaleReference->getTaxes();
							} else {
								$h .= \util\TextUi::money($eSaleReference['priceIncludingVat']);
							}
						$h .= '</dd>';
					}

					$h .= '<dt>'.s("État de la commande").'</dt>';
					$h .= '<dd>'.\selling\SaleUi::getPreparationStatusForCustomer($eSaleReference).'</dd>';

					$h .= '<dt>'.s("Votre nom").'</dt>';
					$h .= '<dd>';
						$h .= encode($eSaleReference['customer']->getName());
					$h .= '</dd>';
					$h .= '<dt>'.s("Votre adresse e-mail").'</dt>';
					$h .= '<dd>';
						$h .= encode($eSaleReference['customer']['email']);
					$h .= '</dd>';
					$h .= '<dt>'.s("Votre numéro de téléphone").'</dt>';
					$h .= '<dd>';
						$h .= encode($eSaleReference['customer']['phone']);
					$h .= '</dd>';

					if($eShop['hasPayment']) {

						$h .= '<dt>'.s("Paiement").'</dt>';
						$h .= '<dd>';
							$payment = \payment\PaymentTransactionUi::getPaymentMethodName($eSaleReference);
							if(mb_strlen($payment) === 0) {
								$h .= s("Direct avec le producteur");
							} else {
								$h .= $payment;
							}
							if(
								$eSaleReference->acceptUpdatePaymentByCustomer() and
								$eSaleReference['checkoutWaiting'] === NULL and
								$eSaleReference->canWriteFromShop($eShop) and
								count($eShop['paymentsSelected']) > 1
							) {
								$h .= ' (<a data-ajax="'.ShopUi::dateModifyUrl($eShop, $eDate, $eSaleReference, ':doUpdatePayment').'" data-confirm="'.s("En retournant sur la page de choix du mode de règlement, votre commande NE SERA PLUS CONFIRMÉE jusqu'à ce que vous ayez sélectionné un nouveau mode de règlement. Voulez-vous continuer ?").'">'.s("changer").'</a>)';
							}
						$h .= '</dd>';

						// Un autre hôte qui sert la boutique ne montre pas au client l'état de son paiement, que la
						// notification du prestataire peut ne pas avoir encore réglé (décidé le 2026-10-25)
						if(
							$eSaleReference->isPaymentOnline() and
							ShopUi::isHosted() === FALSE
						) {
							$h .= '<dt>'.s("État du paiement").'</dt>';
							$h .= '<dd>'.\selling\SaleUi::getPaymentStatusForCustomer($eSaleReference).'</dd>';
						}

					}

				$h .= '</dl>';
				$h .= '<br/>';

			}


			if(
				$eSaleReference->isShared() and
				$eSaleReference['paymentStatus'] === \selling\Sale::PAID
			) {

				$h .= '<dl class="shop-summary shop-summary-2">';
					$h .= '<dt>'.s("Montant de la commande").'</dt>';
					$h .= '<dd>'.\util\TextUi::money($this->getSharedTotal($cSale)).'</dd>';
					$h .= '<dt>'.s("Paiement").'</dt>';
					$h .= '<dd>'.s("Carte bancaire").'</dd>';
				$h .= '</dl>';

				$h .= '<div class="mt-2 mb-2">';
					$h .= '<h3>'.s("Vos paiements").'</h3>';
					$h .= '<div class="shop-shared-parts">'.$this->getSharedParts($cSale, TRUE, FALSE).'</div>';
					if($cSale->count() > 1) {
						$h .= '<p>'.s("Sur votre relevé, vous verrez un débit par producteur.").'</p>';
					}
				$h .= '</div>';

			}

			if($eSaleReference['shopPoint']->notEmpty()) {
				$h .= '<h3>'.s("Mode de livraison").'</h3>';
				$h .= new \selling\OrderUi()->getPointBySale($eSaleReference, 'shop-block');
			}

			if($eSaleReference['shopComment'] !== NULL) {
				$h .= '<h3>'.s("Commentaire").'</h3>';
				$h .= '<div class="shop-block">'.encode($eSaleReference['shopComment']).'</div>';
			}

			$h .= '<br/>';

			$h .= \main\DesignUi::getTitle('h3', s("Articles commandés"));

			$ccItemBySale = $cItem->reindex(['sale']);

			foreach($cSale as $eSale) {

				if($eShop['shared']) {
					$h .= '<h5 class="mt-2">'.encode($eSale['structure']['name']).'</h5>';
				}
				$h .= new \selling\OrderUi()->getItemsBySale($eSale, $ccItemBySale[$eSale['id']] ?? new \Collection(), $eShop->isApproximate());
			}

		$h .= '</div>';

		return $h;
	}

	public function getJsonBasket(?array $products, ?string $saleReference): string {

		if($products === NULL) {

			return '{}';

		} else {

			$h = '{';
				$h .= 'createdAt: '.\Clock::machine().',';
				$h .= 'saleReference: '.($saleReference ? '"'.$saleReference.'"' : 'null').',';
				$h .= 'products: '.json_encode($products, JSON_FORCE_OBJECT).'';
			$h .= '}';

			return $h;

		}

	}

}
