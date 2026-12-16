<?php
return new class extends \data\UpgradeLib {

	/*
	 * La colonne seule dit si le script est joué : un compte qui retire ensuite tous ses favoris ne doit pas en
	 * retrouver un au prochain `data/upgrade`. La reprise ne se joue donc qu'avec l'ajout de la colonne.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'favorite') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'favorite')) {
				continue;
			}

			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ADD COLUMN favorite TINYINT(1) NOT NULL DEFAULT 0 AFTER viewNoteLinked, ALGORITHM=INSTANT');

			// La plus ancienne adhésion de chaque compte à une structure de producteur ouverte devient favorite.
			\data\SchemaLib::exec('
				UPDATE `'.$base.'`.`structureMember` m
				JOIN (
					SELECT MIN(m2.id) AS id
					FROM `'.$base.'`.`structureMember` m2
					JOIN `'.$base.'`.`structure` s ON s.id = m2.structure
					WHERE m2.status = \'in\' AND s.status = \'active\' AND s.type = \'producer\'
					GROUP BY m2.user
				) f ON f.id = m.id
				SET m.favorite = 1
			');

		}

	}

};
?>
