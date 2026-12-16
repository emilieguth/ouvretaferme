<?php
return new class extends \data\UpgradeLib {

	/*
	 * Un objet est à reprendre quand il porte un volet ou un onglet d'avant (`block-item` sous un Accordéon
	 * ou des Onglets), un Encadré qui porte encore son texte, ou un bloc de premier niveau après une
	 * Section sans variante (`BlockLib::getObjectsToConvert()`). Après la reprise, le code n'écrit plus aucune de ces
	 * trois formes : la liste reste vide.
	 *
	 * Seule la base commune porte des blocs : la démonstration ne les copie pas (`DemoLib`).
	 *
	 * Le texte d'un volet, d'un onglet ou d'un Encadré part dans son Texte sans `build()`, décidé le
	 * 2026-11-16 : la raison est écrite sur la ligne de `BlockLib::moveContentToText()`.
	 */
	public function check(): bool {
		return \block\BlockLib::getObjectsToConvert() === [];
	}

	public function run(): void {

		$objects = \block\BlockLib::getObjectsToConvert();

		foreach($objects as [$owner, $reference]) {
			\block\BlockLib::convertToContainers($owner, $reference);
		}

		echo 'Objets repris : '.count($objects)."\n";
		echo 'Concordance : '.((\block\BlockLib::getObjectsToConvert() === []) ? 'OK' : 'KO sur '.count(\block\BlockLib::getObjectsToConvert()).' objet(s)')."\n";

	}

};
?>
