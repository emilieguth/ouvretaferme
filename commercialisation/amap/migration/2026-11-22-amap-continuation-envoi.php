<?php
return new class extends \data\UpgradeLib {

	/*
	 * La date d'envoi de l'e-mail qui annonce la copie d'un contrat aux adhérents de l'original passe de
	 * `seasonEmailedAt` à `continuationEmailedAt`, et la recopie suit l'ajout.
	 *
	 * Entre ce script et le déploiement du code qui lit la colonne neuve, l'ancien code n'écrit que
	 * `seasonEmailedAt`, et ne la remet jamais à vide : la recopie ne prend donc que les lignes où elle
	 * est remplie et la colonne neuve vide, et rejouée après le déploiement elle rattrape les envois de
	 * l'intervalle sans rien réécrire d'autre. Une fois `seasonEmailedAt` retirée de la base, il ne
	 * reste rien à recopier.
	 */
	private const WHERE = 'continuationEmailedAt IS NULL AND seasonEmailedAt IS NOT NULL';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'continuationEmailedAt') === FALSE) {
				return FALSE;
			}

			if(
				\data\SchemaLib::hasColumn($base, 'amapContract', 'seasonEmailedAt') and
				(int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`amapContract` WHERE '.self::WHERE) > 0
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'continuationEmailedAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapContract ADD COLUMN continuationEmailedAt DATETIME DEFAULT NULL AFTER seasonEmailedAt, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'seasonEmailedAt')) {
				\data\SchemaLib::exec('UPDATE '.$base.'.amapContract SET continuationEmailedAt = seasonEmailedAt WHERE '.self::WHERE);
			}

		}

	}

};
?>
