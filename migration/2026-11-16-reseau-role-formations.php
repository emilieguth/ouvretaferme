<?php
return new class extends \data\UpgradeLib {

	/*
	 * Un rôle d'administrateur ou de conseiller écrit les formations de son réseau, aucun autre : la reprise ne
	 * fait que traduire ce partage, personne ne perd ni ne gagne de droit.
	 *
	 * Le contrôle compte aussi les rôles de conseiller restés sans le droit complet. Tant que
	 * `RoleLib::createForStructure()` ne pose pas la colonne, un réseau créé reçoit le défaut, et le script
	 * redevient à jouer : c'est ce qui le rattrape. Une fois ce code déployé, plus rien ne peut abaisser un
	 * conseiller, `Role::acceptUpdate()` refusant de modifier un rôle à `fqn`. Les administrateurs n'y sont pas
	 * comptés : leur rôle ouvre tous les droits quelle que soit la colonne, et chaque structure créée en ajoute un.
	 */

	/**
	 * Une base de démonstration peut exister sans porter le schéma commun, tant qu'elle n'a pas été
	 * reconstruite : elle n'a alors aucune table structureRole à compléter, et sa reconstruction la
	 * créera depuis le .yml, colonne comprise.
	 *
	 * @return string[]
	 */
	private function getBasesWithRole(): array {
		return array_values(array_filter($this->getBases(), fn(string $base) => \data\SchemaLib::hasTable($base, 'structureRole')));
	}

	public function check(): bool {

		foreach($this->getBasesWithRole() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureRole', 'learning') === FALSE) {
				return FALSE;
			}

			$missing = (int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`structureRole` WHERE fqn = \'advisor\' AND learning != \'full\'');

			if($missing > 0) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBasesWithRole() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureRole', 'learning') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureRole` ADD COLUMN learning enum(\'limited\',\'full\',\'denied\') NOT NULL DEFAULT \'denied\' AFTER accounting, ALGORITHM=INSTANT');
			}

			// En SQL et non par RoleLib : le script part avant le modèle qui déclare la colonne, et doit se jouer sans lui.
			\data\SchemaLib::exec('UPDATE `'.$base.'`.`structureRole` SET learning = \'full\' WHERE fqn IN (\'admin\', \'advisor\') AND learning != \'full\'');

		}

	}

};
?>
