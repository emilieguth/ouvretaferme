<?php
namespace selling;

class DevObserverLib {

	public static function integrity(): \Generator {

		yield self::getVatByRate();
		yield self::getSilentVat();
		yield self::getGhostInvoice();

	}

	/**
	 * vatByRate ne doit pas être NULL
	 */
	public static function getVatByRate(): ?array {

		$count = Sale::model()
			->whereItems('>', 0)
			->whereVatByRate(NULL)
			->count();

		if($count > 0) {
			return [
				'vatByRate IS NULL avec items > 0',
				['count' => $count]
			];
		} else {
			return NULL;
		}

	}

	/**
	 * Les items de type SILENT (frais de port) ont toujours un taux de TVA qui a été calculé
	 */
	public static function getSilentVat(): ?array {

		$count = Item::model()
			->whereNature(Item::SILENT)
			->whereVatRate(NULL)
			->count();

		if($count > 0) {
			return [
				'Ventes avec SILENT sans taux de TVA renseigné',
				['count' => $count]
			];
		} else {
			return NULL;
		}

	}

	/**
	 * Les invoices au statut confirmed ne devraient pas exister
	 */
	public static function getGhostInvoice(): ?array {

		$count = Invoice::model()
			->whereStatus(Invoice::CONFIRMED)
			->count();

		if($count > 0) {
			return [
				'Factures au statut CONFIRMED',
				['count' => $count]
			];
		} else {
			return NULL;
		}

	}

}
?>
