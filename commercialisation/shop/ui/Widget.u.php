<?php
namespace shop;

/**
 * Le widget qu'un site internet intègre pour une boutique. Il se met en forme par la feuille des widgets de
 * `website`, que partagent tous les widgets d'un site.
 */
class WidgetUi {

	public function getShop(Shop $eShop, Date $eDate): string {

		\Asset::css('website', 'widget.css');

		$h = '<div class="website-widget-shop">';

			$h .= '<h3>';
				$h .= ShopUi::link($eShop);
			$h .= '</h3>';

			if($eDate->notEmpty()) {

				$h .= new ShopUi()->getDateHeader($eDate, cssPrefix: 'website-widget');

				if($eDate->acceptOrder()) {

					$url = $eShop['embedOnly'] ? $eShop['embedUrl'] : ShopUi::url($eShop);

					$h .= '<div class="website-widget-shop-order">';
						$h .= '<a href="'.encode($url).'">&gt;  '.s("Commander en ligne").'  &lt;</a>';
					$h .= '</div>';

				}

			} else {

				$h .= '<p>';
					$h .= s("Cette boutique n'est pas encore ouverte.");
				$h .= '</p>';

			}

		$h .= '</div>';

		return $h;

	}

}
?>
