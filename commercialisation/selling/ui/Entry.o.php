<?php
namespace selling;

class EntryObserverUi {

	public static function getIntentions(): array {

		return [
			'sale' => SaleIntentionUi::class,
		];

	}

}
?>
