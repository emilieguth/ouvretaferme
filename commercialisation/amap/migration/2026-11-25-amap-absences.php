<?php
return new class extends \data\UpgradeLib {

	/**
	 * L'engagement d'une saison de paniers se règle désormais en absences (`Contract.absencesMin`,
	 * `Contract.absencesMax`), et une souscription signée garde les dates offertes qu'elle n'a pas
	 * retenues (`Subscription.absencesSigned`) et les distributions d'avant son entrée
	 * (`Subscription.absencesBefore`). Le script pose les quatre colonnes, vides : le code qui les lit
	 * part après lui, et la reprise des contrats et des souscriptions d'avant le suit
	 * (`2026-11-25-amap-absences-reprise`).
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'amapContract', 'absencesMin') === FALSE or
				\data\SchemaLib::hasColumn($base, 'amapContract', 'absencesMax') === FALSE or
				\data\SchemaLib::hasColumn($base, 'amapSubscription', 'absencesSigned') === FALSE or
				\data\SchemaLib::hasColumn($base, 'amapSubscription', 'absencesBefore') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'absencesMin') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapContract ADD COLUMN absencesMin SMALLINT UNSIGNED DEFAULT NULL AFTER distributionsMax, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'absencesMax') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapContract ADD COLUMN absencesMax SMALLINT UNSIGNED DEFAULT NULL AFTER absencesMin, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapSubscription', 'absencesSigned') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscription ADD COLUMN absencesSigned SMALLINT UNSIGNED DEFAULT NULL AFTER paymentCount, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapSubscription', 'absencesBefore') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscription ADD COLUMN absencesBefore SMALLINT UNSIGNED DEFAULT NULL AFTER absencesSigned, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
