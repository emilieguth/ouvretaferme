<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les boutiques où une offre d'abonnement est en vente en ligne. Les offres existantes n'en ont aucune : elles
	 * restent vendues par le producteur seul, comme avant. La colonne garde le défaut que `run()` pose
	 * (`migration/2026-12-06-abonnement-boutique.md`).
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'passOffer', 'shops') === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Un défaut d'expression : l'ancien code crée une offre sans connaître la colonne. MySQL refuse INSTANT et
			// INPLACE pour lui.
			if(\data\SchemaLib::hasColumn($base, 'passOffer', 'shops') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.passOffer
					ADD COLUMN shops json NOT NULL DEFAULT (JSON_ARRAY()) AFTER paymentMode,
					ALGORITHM=COPY');
			}

		}

	}

};
?>
