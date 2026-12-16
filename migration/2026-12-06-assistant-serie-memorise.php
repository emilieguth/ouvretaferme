<?php
return new class extends \data\UpgradeLib {

	/*
	 * L'assistant de la frise d'Ajouter une série s'ouvre allumé ou éteint, dans la dernière position que le membre a
	 * choisie (`viewSeriesAssistant`). La colonne a un défaut et s'ajoute en place, sans recopie de la table : le code
	 * d'avant écrit encore ses lignes sans la connaître, et chaque membre garde l'assistant éteint qu'il avait.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesAssistant') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewSeriesAssistant') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structureMember` ADD COLUMN viewSeriesAssistant TINYINT(1) NOT NULL DEFAULT 0 AFTER viewSeriesTables, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
