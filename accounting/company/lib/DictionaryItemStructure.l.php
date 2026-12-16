<?php
namespace company;

class DictionaryItemStructureLib extends DictionaryItemStructureCrud {

	/**
	 * La nature que la structure retient pour l'article, qui remplace celle qu'elle avait retenue. Relue
	 * sous verrou dans la transaction de l'écriture de la ligne : deux gestes simultanés sur le même article
	 * ne créent pas deux lignes, et le premier choix garde sa date.
	 */
	public static function save(DictionaryItemStructure $e): void {

		$eDictionaryItemStructureExisting = DictionaryItemStructure::model()
			->select(['id', 'nature'])
			->whereItem($e['item'])
			->whereStructure($e['structure'])
			->option('for-update')
			->get();

		if($eDictionaryItemStructureExisting->empty()) {
			self::create($e);
			return;
		}

		$e['id'] = $eDictionaryItemStructureExisting['id'];
		$e['updatedAt'] = \Clock::datetime();

		self::update($e, ['nature', 'updatedAt']);

	}

	/**
	 * Lue d'abord, avec son id, puis retirée par le Lib : le geste retire une décision de la structure, il
	 * ne vide pas une table.
	 */
	public static function deleteByItem(\structure\Structure $eStructure, DictionaryItem $eDictionaryItem): void {

		$eDictionaryItemStructure = DictionaryItemStructure::model()
			->select(['id'])
			->whereItem($eDictionaryItem)
			->whereStructure($eStructure)
			->get();

		if($eDictionaryItemStructure->notEmpty()) {
			self::delete($eDictionaryItemStructure);
		}

	}

}
?>
