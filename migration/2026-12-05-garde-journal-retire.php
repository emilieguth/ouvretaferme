<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Le journal de la garde de lignes de l\'ORM, table securityRowGuardEvent et ses lignes, sur la base commune';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'securityRowGuardEvent')) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un code qui déclare encore le module tiendrait la table pour manquante : la supprimer sous lui casserait son schéma.
		if(isset(\data\SchemaLib::getCommonModels()['internal/security/module/RowGuardEvent.m.php'])) {
			throw new \Exception('security\RowGuardEvent is still declared, nothing is dropped');
		}

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'securityRowGuardEvent')) {
				\data\SchemaLib::exec('DROP TABLE `'.$base.'`.`securityRowGuardEvent`');
			}

		}

	}

};
?>
