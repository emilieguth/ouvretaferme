<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(str_contains(\data\SchemaLib::getColumnType($base, 'quotationCommunityMail', 'type'), "'message'") === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Une valeur ajoutée en fin de liste ne recopie pas la table
			if(str_contains(\data\SchemaLib::getColumnType($base, 'quotationCommunityMail', 'type'), "'message'") === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.quotationCommunityMail MODIFY COLUMN type enum(\'request\',\'reminder\',\'report\',\'message\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
