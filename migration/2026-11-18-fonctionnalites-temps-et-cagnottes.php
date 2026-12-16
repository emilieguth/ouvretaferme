<?php
return new class extends \data\UpgradeLib {

	/*
	 * La reprise s'écrit en SQL et non par le Lib : elle se joue avant le code qui déclare les colonnes, que le
	 * modèle de `structure\Feature` ne connait donc pas encore. Chaque valeur se recopie au moment où sa colonne
	 * se pose, et seulement là : rejouée après le déploiement, une recopie écraserait ce qu'une structure a
	 * réglé depuis sur la page Fonctionnalités.
	 *
	 * Les anciennes colonnes, `structureConfiguration.time` et `sellingConfiguration.walletMenu`, restent : elles
	 * se retirent dans une migration à part, après le code qui cesse de les lire.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'structureFeature', 'time') === FALSE or
				\data\SchemaLib::hasColumn($base, 'structureFeature', 'wallet') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'time') === FALSE) {

				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureFeature ADD COLUMN time tinyint(1) NOT NULL DEFAULT 1 AFTER production, ALGORITHM=INSTANT');

				if(\data\SchemaLib::hasColumn($base, 'structureConfiguration', 'time')) {
					\data\SchemaLib::exec('UPDATE '.$base.'.structureFeature f JOIN '.$base.'.structureConfiguration c ON c.structure = f.structure SET f.time = c.time');
				}

			}

			if(\data\SchemaLib::hasColumn($base, 'structureFeature', 'wallet') === FALSE) {

				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureFeature ADD COLUMN wallet tinyint(1) NOT NULL DEFAULT 0 AFTER time, ALGORITHM=INSTANT');

				if(\data\SchemaLib::hasColumn($base, 'sellingConfiguration', 'walletMenu')) {
					\data\SchemaLib::exec('UPDATE '.$base.'.structureFeature f JOIN '.$base.'.sellingConfiguration c ON c.structure = f.structure SET f.wallet = c.walletMenu');
				}

			}

		}

	}

};
?>
