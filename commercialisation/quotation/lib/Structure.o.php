<?php
namespace quotation;

/**
 * Ce que les relevés de prix écoutent du package structure.
 *
 * Le nom du fichier n'est pas suffixé `Ai`, pour la raison dite dans `User.o.php` : le mécanisme
 * d'observateurs déduit du basename le package qui émet et le nom de la classe.
 */
class StructureObserverLib {

	public static function createStructure(\structure\Structure $eStructure): void {
		ConfigurationLib::createForStructure($eStructure);
	}

}
?>
