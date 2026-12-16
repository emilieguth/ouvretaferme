<?php
return new class extends \data\UpgradeLib {

	/*
	 * Une Section sans variante est née avant son réglage de fond : elle reçoit la carte, sa forme
	 * d'avant (`BlockLib::fillSectionsVariant()`). Seule la base commune porte des blocs : la
	 * démonstration ne les copie pas (`DemoLib`).
	 */
	public function check(): bool {
		return \block\BlockLib::countSectionsWithoutVariant() === 0;
	}

	public function run(): void {
		echo 'Sections reprises : '.\block\BlockLib::fillSectionsVariant()."\n";
		echo 'Concordance : '.((\block\BlockLib::countSectionsWithoutVariant() === 0) ? 'OK' : 'KO')."\n";
	}

};
?>
