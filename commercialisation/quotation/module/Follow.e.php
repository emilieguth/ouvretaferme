<?php
namespace quotation;

class Follow extends FollowElement {

	public function canRead(): bool {
		return TRUE;
	}

	/**
	 * La filière qu'une ferme déclare suivre.
	 *
	 * Elle est relue ici et non castée depuis l'entrée : un identifiant coché se forge,
	 * et la colonne n'est plus un enum que MySQL contrôle mais un entier qui accepte
	 * n'importe quoi, y compris la filière d'un groupe étranger. Que la filière soit
	 * bien proposée à **cette** ferme se vérifie dans `FollowLib`, qui connaît ses
	 * groupes.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('sector')
			->addAfterCheck('exists', function(Sector $eSector): bool {

				return Sector::model()
					->select(Sector::getSelection())
					->get($eSector);

			});

	}

}
?>
