<?php
namespace shop;

class SaleUi {

	public function getCurrent(Shop $eShop, Date $eDate, \Collection $cSale): string {

		$countBasket = $cSale->find(fn(\selling\Sale $eSale) => $eSale['preparationStatus'] === \selling\Sale::BASKET)->count();
		$countRegistered = $cSale->count() - $countBasket;

		$date = ['date' => \util\DateUi::textual($eDate['deliveryDate'], \util\DateUi::DATE_HOUR_MINUTE)];

		$saleIdMain = $this->getCurrentMainId($cSale);

		$h = '<div class="shop-block shop-order-current">';

			$h .= '<div class="shop-order-current-header">';
				$h .= '<div>';
					$h .= '<h3>'.s("Bonjour {name} !", ['name' => \user\ConnectionLib::getOnline()->getName()]).'</h3>';
					$h .= '<p class="shop-order-current-intro">';

						if($countRegistered === 0) {
							$h .= \Asset::icon('exclamation-circle').' '.p("Vous avez une commande en cours pour le {date}, elle n'est pas encore confirmée.", "Vous avez {value} commandes en cours pour le {date}, elles ne sont pas encore confirmées.", $countBasket, $date);
						} else {

							if($countBasket > 0) {
								$h .= \Asset::icon('exclamation-circle').' ';
							}

							$h .= p("Vous avez une commande enregistrée pour le {date}.", "Vous avez {value} commandes enregistrées pour le {date}.", $countRegistered, $date);

							if($countBasket > 0) {
								$h .= ' '.p("Une autre est en cours et n'est pas encore confirmée.", "{value} autres sont en cours et ne sont pas encore confirmées.", $countBasket);
							}

						}

					$h .= '</p>';
				$h .= '</div>';
			$h .= '</div>';

			foreach($cSale as $eSale) {

				$acceptUpdate = $eSale->acceptUpdateByCustomer();
				$basket = ($eSale['preparationStatus'] === \selling\Sale::BASKET);
				$btn = ($eSale['id'] === $saleIdMain) ? 'btn-secondary' : 'btn-outline-secondary';

				$h .= '<div class="shop-order-current-sale '.($basket ? 'shop-order-current-sale-basket' : '').'">';

					if($cSale->count() > 1) {
						$h .= '<h4>'.s("Commande du {value}", \util\DateUi::numeric($eSale['createdAt'], \util\DateUi::DATE_HOUR_MINUTE)).'</h4>';
					}

					foreach($eSale['cSale'] as $eSaleChild) {
						$h .= \mail\CustomizeUi::getShopProducts($eSaleChild['cItem'], mode: 'html');
					}

					$h .= '<div class="shop-order-current-footer">';

						if($basket) {

							// Une commande collective au panier attend le choix de son règlement, que la page du paiement confirme en direct sans carte
							$url = ($eShop['hasPayment'] or $eSale->isShared()) ? ShopUi::paymentUrl($eShop, $eDate, $eSale) : ShopUi::confirmationUrl($eShop, $eDate, $eSale);

							$h .= '<a href="'.$url.'" class="btn '.$btn.'">'.s("Finaliser ma commande").'</a>';
							$h .= '<p class="shop-order-current-note">'.s("Cette commande n'est pas encore confirmée.").'</p>';

						} else {

							$h .= '<a href="'.ShopUi::confirmationUrl($eShop, $eDate, $eSale).'" class="btn '.$btn.'">'.s("Voir la commande").'</a>';

							if($acceptUpdate) {

								$until = \util\DateUi::textual($eDate['orderEndAt'], \util\DateUi::DATE_HOUR_MINUTE);

								$h .= '<p class="shop-order-current-note">';
									$h .= $eSale->acceptCancelByCustomer() ?
										s("Modifiable et annulable jusqu'au {value}.", $until) :
										s("Modifiable jusqu'au {value}.", $until);
								$h .= '</p>';

							}

						}

					$h .= '</div>';

				$h .= '</div>';

			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * La vente dont le geste mène la zone, ou NULL quand aucune ne précède les autres. Une commande
	 * seule mène ; à plusieurs, un panier seul mène, puisqu'il reste à finaliser ; deux paniers, ou
	 * plusieurs commandes confirmées, sont des voies égales.
	 *
	 * L'id se lit sur la vente et non sur la clé de la collection : une commande collective créée
	 * à la volée arrive sous la clé 0 (`SaleLib::getCurrentSalesForDateShared()`).
	 */
	public function getCurrentMainId(\Collection $cSale): ?int {

		if($cSale->count() === 1) {
			return $cSale->first()['id'];
		}

		$cSaleBasket = $cSale->find(fn(\selling\Sale $eSale) => $eSale['preparationStatus'] === \selling\Sale::BASKET);

		if($cSaleBasket->count() === 1) {
			return $cSaleBasket->first()['id'];
		}

		return NULL;

	}

}
