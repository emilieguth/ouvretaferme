<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if($this->hasUniqueByUser($base) === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Retrait et pose dans le même ALTER : la table n'est jamais sans contrainte d'unicité entre les deux.
			// La clé neuve est plus large que l'ancienne, aucune ligne existante ne peut la violer.
			if($this->hasUniqueByUser($base) === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureTerms DROP INDEX structureTerms_unique_0, ADD UNIQUE INDEX structureTerms_unique_0 (structure, user, version), ALGORITHM=INPLACE, LOCK=NONE');
			}

		}

	}

	private function hasUniqueByUser(string $base): bool {

		$database = \structure\Structure::model()->pdo();

		return $database->select('SHOW INDEX FROM '.$database->api->field($base).'.structureTerms WHERE Key_name = \'structureTerms_unique_0\' AND Column_name = \'user\'')->fetch() !== FALSE;

	}

};
?>
