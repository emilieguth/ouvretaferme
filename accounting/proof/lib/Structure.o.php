<?php
namespace proof;

class StructureObserverLib {

	// Le numéro de facture lu sur une pièce désigne, avec sa date et son montant, la pièce d'un fournisseur réel
	public static function getDemoPropertiesExclude(): array {

		return [
			'proof\\Proof' => ['number', 'numberKey'],
		];

	}

}
?>
