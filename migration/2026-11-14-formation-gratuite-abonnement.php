<?php
return new class extends \data\UpgradeLib {

	/*
	 * Aucune reprise : aucune formation n'est gratuite avec l'abonnement tant que son réseau ne coche pas la case, et une
	 * inscription déjà reçue garde le prix de son statut, la gratuité se reconnaissant le jour de l'inscription.
	 * subscriptionFree, posée ici à l'origine, n'y est plus : 2026-11-26-formation-case-de-gratuite-colonne-retiree la
	 * retire, et un script qui la reposerait la rendrait à chaque data/upgrade.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasColumn($base, 'learningDateEnrollment', 'subscribedAt') === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningDateEnrollment', 'subscribedAt') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningDateEnrollment ADD COLUMN subscribedAt DATE NULL DEFAULT NULL AFTER paymentMailedAt, ALGORITHM=INSTANT');
			}

		}

	}

};
?>
