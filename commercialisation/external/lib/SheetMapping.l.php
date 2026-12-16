<?php
namespace external;

/**
 * Le mode retenu pour l'AMAP d'une feuille AmapJ (`SheetLib::getMode()`), écrit au choix sur la feuille et
 * à son import.
 */
class SheetMappingLib extends SheetMappingCrud {

	// Une AMAP n'a qu'un mode retenu par logiciel : deux feuilles lues ensemble en créent un seul
	public static function save(SheetMapping $e): void {

		$e['updatedAt'] = new \Sql('NOW()');

		if($e->offsetExists('id') and $e['id'] !== NULL) {
			parent::update($e, ['sales', 'customer', 'updatedAt']);
			return;
		}

		SheetMapping::model()
			->option('add-replace')
			->insert($e);

	}

	/**
	 * Le client retenu pour une AMAP suit la fusion : la feuille suivante reçoit la fiche conservée. La base de
	 * la structure est ouverte par la fusion, avant sa transaction (`CustomerMergeLib::merge()`).
	 */
	public static function updateCustomer(\selling\Customer $eCustomerMerged, \selling\Customer $eCustomerKept): void {

		SheetMapping::model()
			->whereCustomer($eCustomerMerged)
			->update([
				'customer' => $eCustomerKept,
				'updatedAt' => new \Sql('NOW()'),
			]);

	}

}
?>
