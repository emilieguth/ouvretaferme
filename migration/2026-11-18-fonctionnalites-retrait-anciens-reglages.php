<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'les colonnes structureConfiguration.time et sellingConfiguration.walletMenu, recopiées dans structureFeature par 2026-11-18-fonctionnalites-temps-et-cagnottes';

	/*
	 * Le retrait suit le code qui cesse de lire les deux colonnes, et la recopie qui les a reprises dans
	 * `structureFeature`. Sans la recopie jouée, le script ne retire rien : les valeurs seraient perdues.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'structureConfiguration', 'time') or
				\data\SchemaLib::hasColumn($base, 'sellingConfiguration', 'walletMenu')
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'structureFeature', 'time') === FALSE or
				\data\SchemaLib::hasColumn($base, 'structureFeature', 'wallet') === FALSE
			) {
				throw new \Exception('2026-11-18-fonctionnalites-temps-et-cagnottes n\'est pas jouée sur '.$base);
			}

			if(\data\SchemaLib::hasColumn($base, 'structureConfiguration', 'time')) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureConfiguration DROP COLUMN time, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'sellingConfiguration', 'walletMenu')) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingConfiguration DROP COLUMN walletMenu, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
