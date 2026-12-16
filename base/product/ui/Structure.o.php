<?php
namespace product;

class StructureObserverUi {

	/**
	 * La base de saisie des prix pro, qu'une structure non redevable de la TVA n'a pas à choisir : elle n'a
	 * pas de toutes taxes comprises.
	 */
	public static function getVatForms(\structure\Structure $eStructure): array {

		if(new Configuration(['structure' => $eStructure])->acceptUpdateProPriceInput() === FALSE) {
			return [];
		}

		return [
			'product' => new ConfigurationUi()->updateProPriceInput($eStructure),
		];

	}

}
?>
