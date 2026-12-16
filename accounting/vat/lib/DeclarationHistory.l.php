<?php
namespace vat;

/**
 * Ce qui est arrivé à une déclaration : déposée, payée, rouverte pour être corrigée. La déclaration ne garde que son
 * dernier dépôt, qu'une réouverture efface : c'est ici que les précédents se relisent.
 */
class DeclarationHistoryLib extends DeclarationHistoryCrud {

	public static function getByDeclaration(Declaration $eDeclaration): \Collection {

		return DeclarationHistory::model()
			->select(DeclarationHistory::getSelection() + [
				'doneBy' => \user\User::getSelection(),
			])
			->whereDeclaration($eDeclaration)
			->sort(['doneAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection();

	}

	public static function deleteByDeclaration(Declaration $eDeclaration): void {

		$cDeclarationHistory = DeclarationHistory::model()
			->select('id')
			->whereDeclaration($eDeclaration)
			->getCollection();

		foreach($cDeclarationHistory as $eDeclarationHistory) {
			self::delete($eDeclarationHistory);
		}

	}

}
?>
