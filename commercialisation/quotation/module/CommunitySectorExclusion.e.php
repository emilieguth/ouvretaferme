<?php
namespace quotation;

class CommunitySectorExclusion extends CommunitySectorExclusionElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * La filière qu'un groupe retire de ses écrans.
	 *
	 * Elle est relue ici et non castée depuis l'entrée : un identifiant se forge, et
	 * la colonne n'est plus un enum que MySQL contrôle mais un entier qui accepte
	 * n'importe quoi. Un groupe ne désactive qu'une filière de Ouvretaferme — la
	 * sienne se supprime.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('sector')
			->addAfterCheck('shared', function(Sector $eSector): bool {

				return Sector::model()
					->select(Sector::getSelection())
					->whereCommunity(NULL)
					->get($eSector);

			});

	}

}
?>
