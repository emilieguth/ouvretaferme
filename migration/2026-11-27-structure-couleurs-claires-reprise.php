<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le choix « Couleurs claires » de l'assolement quitte le produit : chaque adhésion qui le porte passe aux couleurs
	 * des espèces, et la colonne prend ce choix pour défaut.
	 *
	 * Le défaut seul dit si le script est joué. Tant que le menu propose encore « Couleurs claires », un membre peut le
	 * choisir de nouveau, et un contrôle qui compterait les lignes reprendrait ce choix au jeu suivant sans qu'il le sache.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::getColumnDefault($base, 'structureMember', 'viewSoilColor') !== 'plant') {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::getColumnDefault($base, 'structureMember', 'viewSoilColor') === 'plant') {
				continue;
			}

			// En SQL et non par MemberLib : le script part avant le modèle qui change le défaut, et doit se jouer sans lui.
			\data\SchemaLib::exec('UPDATE `'.$base.'`.`structureMember` SET viewSoilColor = \'plant\' WHERE viewSoilColor = \'white\'');

			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ALTER COLUMN viewSoilColor SET DEFAULT \'plant\', ALGORITHM=INSTANT');

		}

	}

};
?>
