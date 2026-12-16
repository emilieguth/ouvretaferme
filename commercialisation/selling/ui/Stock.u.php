<?php
namespace selling;

/**
 * La liste des stocks, avec ce qui a été vendu et ce qui reste à livrer.
 */
class StockUi {

	public function __construct() {

		\Asset::css('product', 'stock.css');

	}

	// La vente qui a causé un mouvement, dans l'historique du stock d'un produit (StockSaleLib::fillSales()).
	public static function getHistorySale(\product\Stock $eStock): string {

		if($eStock['eSale']->empty()) {
			return '';
		}

		return '<a href="'.SaleUi::url($eStock['eSale']).'" class="btn btn-outline-number btn-sm">'.SaleUi::getName($eStock['eSale']).'</a>';

	}

	public function getList(\Collection $cProduct, \Collection $cStockBookmark, \Collection $ccItemPast, \Collection $cItemFuture, \Search $search): string {

		\Asset::css('product', 'product.css');

		$h = '';

		$h .= '<div class="util-overflow-sm stick-xs">';

		$h .= '<table class="stock-item-table tr-even">';

			$h .= '<thead>';

				$h .= '<tr>';

					$h .= '<th></th>';
					$h .= '<th>'.$search->linkSort('name', s("Produit")).'</th>';
					$h .= '<th class="text-center">'.s("Stock").'</th>';
					$h .= '<th></th>';
					$h .= '<th colspan="2">'.$search->linkSort('stockUpdatedAt', s("Mis à jour"), SORT_DESC).'</th>';
					if($ccItemPast->notEmpty()) {
						$h .= '<th class="text-end">'.s("Vendu<br/>aujourd'hui").'</th>';
						$h .= '<th class="text-end hide-sm-down">'.s("Vendu<br/>hier").'</th>';
					}
					if($cItemFuture->notEmpty()) {
						$h .= '<th class="text-end hide-sm-down">'.s("Ventes<br/>à venir").'</th>';
					}
					$h .= '<th></th>';
				$h .= '</tr>';

			$h .= '</thead>';

			// Les mêmes tbody que la liste des produits : product.css y dessine le cadre d'une famille,
			// la tête dans le sien et ses variantes ensemble dans le suivant.
			$inFamily = FALSE;

			foreach($cProduct as $eProduct) {

				if($inFamily and $eProduct['familyRole'] !== 'member') {
					$h .= '</tbody>';
					$inFamily = FALSE;
				}

				if($eProduct['familyRole'] === 'head') {
					$h .= '<tbody class="product-family tbody-group tbody-group-head">';
						$h .= $this->getRow($eProduct, $cStockBookmark, $ccItemPast, $cItemFuture);
					$h .= '</tbody>';
					$h .= '<tbody class="product-family-variants tbody-group-sub">';
					$inFamily = TRUE;
				} else if($inFamily) {
					$h .= $this->getRow($eProduct, $cStockBookmark, $ccItemPast, $cItemFuture);
				} else {
					$h .= '<tbody>';
						$h .= $this->getRow($eProduct, $cStockBookmark, $ccItemPast, $cItemFuture);
					$h .= '</tbody>';
				}

			}

			if($inFamily) {
				$h .= '</tbody>';
			}

		$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	protected function getRow(\product\Product $eProduct, \Collection $cStockBookmark, \Collection $ccItemPast, \Collection $cItemFuture): string {

		$today = \Clock::date();
		$yesterday = date('Y-m-d', \Clock::shift('yesterday'));

		$eUnit = $eProduct['unit'];

		$cItemPast = $ccItemPast[$eProduct['id']] ?? new \Collection();
		$bookmarks = $cStockBookmark->offsetExists($eProduct['id']) ? $cStockBookmark[$eProduct['id']]['number'] : 0;

		// Même convention que la liste des produits : la ligne de tête d'une famille et ses
		// variantes en dessous, posées par product\StockLib::getProductsByStructure().
		$class = match($eProduct['familyRole']) {
			'head' => 'tr-title',
			'member' => 'tr-sub',
			'alone' => ''
		};

		$h = '<tr class="'.$class.'">';

			$h .= '<td class="td-min-content">';
				// Pas de vignette sur une variante : elle répète celle de sa famille, juste
				// au-dessus, et la répétition n'apprend rien.
				if($eProduct['familyRole'] !== 'member') {
					$h .= \product\ProductUi::getVignette($eProduct, '2.5rem');
				}
			$h .= '</td>';

			$h .= '<td class="stock-item-name">';

				$h .= \product\ProductUi::getInfos($eProduct, includeQuality: FALSE);

				if($bookmarks > 0) {
					$h .= '  <a href="/product/stock:bookmarks?id='.$eProduct['id'].'" style="opacity: 0.33">'.\Asset::icon('star-fill').'</a>';
				}

			$h .= '</td>';

			// Une ligne de tête ne porte que le nom de la famille : elle rassemble, elle ne détient
			// rien. Toute autre colonne y afficherait une valeur du contenant sans rapport avec ce
			// que ses variantes détiennent — sa propre date de mise à jour, notamment.
			if($eProduct['familyRole'] === 'head') {

				$columns = 5 + ($ccItemPast->notEmpty() ? 2 : 0) + ($cItemFuture->notEmpty() ? 1 : 0);

				$h .= '<td colspan="'.$columns.'"></td>';
				$h .= '</tr>';

				return $h;

			}

			if($eProduct['stock'] === NULL) {

				$h .= '<td class="td-min-content t-highlight text-center">';
					$h .= '<a href="/product/stock:update?id='.$eProduct['id'].'" class="btn btn-outline-primary">'.\product\StockUi::value($eProduct, 0).'</a>';
				$h .= '</td>';

			} else {

				$h .= '<td class="td-min-content t-highlight">';

					$h .= '<div class="stock-value">';

						if($eProduct['stock'] > 0.0) {
							$h .= '<a href="/product/stock:decrement?id='.$eProduct['id'].'" class="stock-item-button">'.\Asset::icon('dash').'</a>';
						} else {
							$h .= '<div class="stock-item-button" style="visibility: hidden"></div>';
						}

						$h .= '<a href="/product/stock:update?id='.$eProduct['id'].'" class="btn btn-sm btn-outline-primary">';
							$h .= '<span class="font-lg"><b>'.\product\StockUi::value($eProduct, 0).'</b></span>';
						$h .= '</a>';

						$h .= '<a href="/product/stock:increment?id='.$eProduct['id'].'" class="stock-item-button">'.\Asset::icon('plus-lg').'</a>';

					$h .= '</div>';

				$h .= '</td>';

			}

			$h .= '<td class="td-min-content t-highlight stock-unit">';
				$h .= \product\UnitUi::getSingular($eUnit, short: TRUE);
			$h .= '</td>';

			$eStock = $eProduct['stockLast'];

			if($eStock->notEmpty()) {

				$h .= '<td class="td-min-content">';
					if($eStock['createdBy']->notEmpty()) {
						$h .= \user\UserUi::getVignette($eStock['createdBy'], '1.5rem');
					}
				$h .= '</td>';
				$h .= '<td class="stock-item-stock-updated">';

					$h .= '<a href="/product/stock:update?id='.$eProduct['id'].'" class="color-text">';

						$h .= \util\DateUi::smart($eStock['createdAt']);

						if($eStock['quantity'] !== 0.0 and $eStock['quantity'] !== NULL) {
							$h .= ', <b>'.($eStock['quantity'] > 0 ? '+' : '').$eStock['quantity'].'</b>';
						}

					$h .= '</a>';

					if($eProduct['stockExpired']) {
						$h .= '<div class="stock-item-stock-updated-comment">'.\Asset::icon('alarm').' '.s("Il y a plus d'une semaine").'</div>';
					} else {

						if($eStock['comment']) {
							$h .= '<div class="stock-item-stock-updated-comment">'.encode($eStock['comment']).'</div>';
						}

					}

				$h .= '</td>';

			} else {
				$h .= '<td colspan="2">';
					$h .= '/';
				$h .= '</td>';
			}

			if($ccItemPast->notEmpty()) {

				$h .= '<td class="text-end">';

					if($cItemPast->offsetExists($today)) {

						$value = round($cItemPast[$today]['quantity'], 4);

						if($value !== 0.0) {

							$h .= '<div class="stock-item-main">';
								$h .= \product\UnitUi::getValue($value, $eUnit, short: TRUE);
							$h .= '</div>';

						}

					}

					foreach($eProduct['cProductSiblings'] ?? new \Collection() as $eProductSibling) {
						$h .= $this->getProductQuantity($ccItemPast[$eProductSibling['id']][$today] ?? new Item(), $eProductSibling, 'sibling');
					}

				$h .= '</td>';

				$h .= '<td class="text-end hide-sm-down">';

					if($cItemPast->offsetExists($yesterday)) {

						$value = round($cItemPast[$yesterday]['quantity'], 4);

						if($value !== 0.0) {

							$h .= '<div class="stock-item-main">';
								$h .= \product\UnitUi::getValue($value, $eUnit, short: TRUE);
							$h .= '</div>';

						}
					}

					foreach($eProduct['cProductSiblings'] ?? new \Collection() as $eProductSibling) {
						$h .= $this->getProductQuantity($ccItemPast[$eProductSibling['id']][$yesterday] ?? new Item(), $eProductSibling, 'sibling');
					}

				$h .= '</td>';

			}

			if($cItemFuture->notEmpty()) {

				$h .= '<td class="t-highlight text-end hide-sm-down">';

					$h .= $this->getProductQuantity($cItemFuture[$eProduct['id']] ?? new Item(), $eProduct, 'main');

					foreach($eProduct['cProductSiblings'] ?? new \Collection() as $eProductSibling) {
						$h .= $this->getProductQuantity($cItemFuture[$eProductSibling['id']] ?? new Item(), $eProductSibling, 'sibling');
					}

				$h .= '</td>';

			}

			$h .= '<td class="stock-item-actions">';

				if($eProduct->canStock() and $eProduct->acceptStock()) {

					$items = '<a href="/product/stock:update?id='.$eProduct['id'].'" class="dropdown-item">'.s("Modifier le stock").'</a>';

					if($bookmarks) {
						$items .= '<a href="/product/stock:bookmarks?id='.$eProduct['id'].'" class="dropdown-item">'.s("Voir les récoltes en mémoire").'</a>';
					}

					if($eProduct->acceptDisableStock()) {
						$items .= '<div class="dropdown-divider"></div>';
						$items .= '<a data-ajax="/product/stock:doDisableStock" post-id="'.$eProduct['id'].'" class="dropdown-item" data-confirm="'.encode(s("Confirmer la désactivation du suivi de stock pour ce produit ?")).'">'.\Asset::icon('box').'  '.s("Désactiver le suivi du stock").'</a>';
					}

					$h .= \main\DesignUi::getGear($items, encode($eProduct->getName()));

				}

			$h .= '</td>';

		$h .= '</tr>';

		return $h;

	}

	protected function getProductQuantity(Item $eItem, \product\Product $eProduct, string $class): string {

		if($eItem->empty()) {
			return '';
		}

		return '<div class="stock-item-'.$class.'">'.\product\UnitUi::getValue($eItem['quantity'], $eProduct['unit'], short: TRUE).'</div>';

	}

}
?>
