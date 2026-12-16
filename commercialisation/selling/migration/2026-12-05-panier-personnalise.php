<?php
return new class extends \data\UpgradeLib {

	/**
	 * Le panier personnalisé d'une vente : la colonne `customized` de `sellingItem`, éteinte sur toute ligne existante.
	 * Aucune reprise.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'sellingItem', 'customized') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'sellingItem', 'customized') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingItem ADD COLUMN customized tinyint(1) NOT NULL DEFAULT 0 AFTER ingredientOf, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
