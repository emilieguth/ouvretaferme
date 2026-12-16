<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'La colonne sellingConfiguration.documentReference est supprimée avec ses valeurs, reprises dans documentItemDetails par 2026-11-12-documents-coordonnees.';

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'sellingConfiguration', 'documentReference')) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'sellingConfiguration', 'documentReference')) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingConfiguration DROP COLUMN documentReference, ALGORITHM=INSTANT');
			}
		}

	}

};
?>
