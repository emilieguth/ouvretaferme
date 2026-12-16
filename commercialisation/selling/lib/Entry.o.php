<?php
namespace selling;

class EntryObserverLib {

	public static function getIntentions(): array {

		return [
			'sale' => SaleIntentionLib::class,
		];

	}

}
?>
