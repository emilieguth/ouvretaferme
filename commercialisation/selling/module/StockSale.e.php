<?php
namespace selling;

class StockSale extends StockSaleElement {

	public function canRead(): bool {
		return $this['structure']->canSelling();
	}

}
?>
