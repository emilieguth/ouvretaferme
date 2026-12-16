<?php
return new class extends \data\UpgradeLib {

	/*
	 * Une Section née avant la forme de son surtitre n'a pas la clé `kickerStyle` : elle reçoit le
	 * texte, sa forme d'avant (`BlockLib::fillSectionsKickerStyle()`). Seule la base commune porte des
	 * blocs : la démonstration ne les copie pas (`DemoLib`).
	 */
	public function check(): bool {
		return \block\BlockLib::countSectionsWithoutKickerStyle() === 0;
	}

	public function run(): void {
		echo 'Sections reprises : '.\block\BlockLib::fillSectionsKickerStyle()."\n";
		echo 'Concordance : '.((\block\BlockLib::countSectionsWithoutKickerStyle() === 0) ? 'OK' : 'KO')."\n";
	}

};
?>
