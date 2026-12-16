<?php
namespace shop;

/**
 * Ce que la boutique déclare à l'API : les types d'événements que ses commandes (`SaleLib::emitByStatus()`,
 * `SaleLib::emitByCustomerUpdate()`) et la fin des commandes de ses dates (`DateLib::emitOrdersClosed()`, depuis
 * `DateLib::end()`, et depuis amap pour une date d'AMAP) émettent vers les abonnements aux webhooks, chacun avec la
 * ressource que son message porte.
 */
class ApiObserverLib {

	const WEBHOOK_SALE_RECEIVED = 'shop.sale.received';
	const WEBHOOK_SALE_CANCELED = 'shop.sale.canceled';
	const WEBHOOK_SHARED_SALE_RECEIVED = 'shop.sharedSale.received';
	const WEBHOOK_SHARED_SALE_CANCELED = 'shop.sharedSale.canceled';
	const WEBHOOK_SALE_UPDATED = 'shop.sale.updated';
	const WEBHOOK_SHARED_SALE_UPDATED = 'shop.sharedSale.updated';
	const WEBHOOK_DATE_ORDERS_CLOSED = 'shop.date.ordersClosed';

	/**
	 * La vente d'un producteur se relit par `sale/{id}`, sous sa structure. La commande collective, qui
	 * réunit celles des producteurs d'une boutique collective, par `sharedSale/{id}`, sous la structure qui
	 * tient la boutique. La date de vente par `shopDate/{id}`, que lisent la structure qui tient la boutique et
	 * chaque producteur d'une boutique collective. L'ordre est celui où le panneau de souscription les propose.
	 *
	 * @return array<string, string>
	 */
	public static function getWebhookTypes(): array {

		return [
			self::WEBHOOK_SALE_RECEIVED => 'sale',
			self::WEBHOOK_SHARED_SALE_RECEIVED => 'sharedSale',
			self::WEBHOOK_SALE_UPDATED => 'sale',
			self::WEBHOOK_SHARED_SALE_UPDATED => 'sharedSale',
			self::WEBHOOK_SALE_CANCELED => 'sale',
			self::WEBHOOK_SHARED_SALE_CANCELED => 'sharedSale',
			self::WEBHOOK_DATE_ORDERS_CLOSED => 'shopDate',
		];

	}

}
?>
