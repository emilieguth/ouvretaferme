<?php
namespace amap;

/**
 * Les ventes livrées restées à régler que la relance des impayés a rappelées : une ligne par vente,
 * écrite par la passe avant l'envoi. Une vente rattrapée après la relance de sa distribution part
 * ainsi à la passe suivante, et une vente déjà rappelée ne repart jamais, relivrée comprise.
 *
 * `Distribution.unpaidEmailedAt` reste la garde des factures et des échéances de la distribution,
 * que cette table, tenue par vente, ne couvre pas.
 */
class RemindUnpaidLib extends RemindUnpaidCrud {

	/** Sous `eq_range_index_dive_limit` (200 par défaut), MySQL sonde l'index des souscriptions au lieu de lire ses statistiques faussées. */
	const SUBSCRIPTIONS_PER_READ = 100;

	/**
	 * Les dates de boutique dont une vente reste à rappeler hors de la fenêtre de sa distribution :
	 * livrée au rattrapage, après la relance de la distribution ou après ses trente jours. Une ligne
	 * livrée de ces souscriptions, d'un contrat réglé à la distribution (`getPaymentMode()`), dont la
	 * vente n'a rien d'encaissé, a changé d'état depuis `$deliveredSince` (`statusAt`, que la livraison
	 * remet), porte une date tombée au plus tard le `$deliveryUntil` et n'a pas encore sa ligne ici.
	 *
	 * Les souscriptions sont lues par paquets de `SUBSCRIPTIONS_PER_READ` : `subscription` est vide sur
	 * presque toutes les lignes de `sellingItem`, ce qui fausse les statistiques de MySQL, et sur une
	 * liste plus longue il délaisse l'index des souscriptions pour balayer toute la table.
	 */
	public static function getUnpaidLateShopDates(\Collection $cSubscription, string $deliveredSince, string $deliveryUntil): \Collection {

		$cShopDate = new \Collection();

		foreach(array_chunk($cSubscription->getIds(), self::SUBSCRIPTIONS_PER_READ) as $subscriptions) {
			self::fillUnpaidLateShopDates($cShopDate, $subscriptions, $deliveredSince, $deliveryUntil);
		}

		return $cShopDate;

	}

	private static function fillUnpaidLateShopDates(\Collection $cShopDate, array $subscriptions, string $deliveredSince, string $deliveryUntil): void {

		$cItem = \selling\Item::model()
			->select([
				'shopDate',
				'sale' => ['paymentStatus', 'priceExcludingVat'],
				'subscription' => ['paymentMode', 'invoicing', 'contract' => ['paymentMode', 'invoicing']]
			])
			->whereSubscription('IN', $subscriptions)
			->whereShopDate('IN', new \shop\DateModel()
				->select('id')
				->whereDeliveryDate('<=', $deliveryUntil)
				->getSql())
			->whereSale('IN', new \selling\SaleModel()
				->select('id')
				->whereStatusAt('>=', $deliveredSince)
				->getSql())
			->whereIngredientOf(NULL)
			->whereStatus(\selling\Sale::DELIVERED)
			->where('NOT '.new RemindUnpaidModel()->whereSale(new \Sql('m1.sale'))->existsSql())
			->getCollection();

		foreach($cItem as $eItem) {

			if(
				SubscriptionLib::getPaymentMode($eItem['subscription'])[0] === Contract::SALE and
				SaleLib::isDue($eItem['sale'])
			) {
				$cShopDate[$eItem['shopDate']['id']] = $eItem['shopDate'];
			}

		}

	}

	/**
	 * La réservation d'une vente avant son rappel. Deux passes qui se croisent n'écrivent qu'une
	 * ligne : la seconde se heurte à `UNIQUE (sale)` et rend FALSE, et la vente sort de son e-mail.
	 */
	public static function reserve(\selling\Sale $eSale): bool {

		$eSale->expects(['id']);

		$eRemindUnpaid = new RemindUnpaid([
			'sale' => $eSale
		]);

		try {
			RemindUnpaid::model()->insert($eRemindUnpaid);
			return TRUE;
		} catch(\DuplicateException) {
			return FALSE;
		}

	}

}
?>
