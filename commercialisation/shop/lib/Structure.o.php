<?php
namespace shop;

class StructureObserverLib {

	public static function getDemoModulesExclude(): array {

		return [
			// Comme selling\CustomerInvite, le lien pend à une invitation
			'shop\\ShopInvite',
		];

	}

	public static function closeStructure(\structure\Structure $eStructure) {

		// La boutique d'une AMAP porte ses distributions : fermée, l'AMAP sert encore les souscriptions
		// signées jusqu'au terme de leur contrat, et sa boutique est supprimée à sa fin
		// (`amap\CloseLib::finish()`).
		if($eStructure->isAmap()) {
			return;
		}

		ShopLib::deleteByStructure($eStructure);

	}

}
?>
