<?php
return new class extends \data\UpgradeLib {

	/*
	 * Un booléen à valeur par défaut s'ajoute sans copie, et le code d'avant, qui ne le connaît pas, insère toujours.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'hasTrial') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'hasTrial') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureFeature ADD COLUMN hasTrial tinyint(1) NOT NULL DEFAULT 0 AFTER hasAmap, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
