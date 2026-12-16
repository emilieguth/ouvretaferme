<?php
return new class extends \data\UpgradeLib {

	/*
	 * La valeur `amap-selection` de `sellingCampaign.source` : une campagne qu'une AMAP écrit aux adhérents
	 * choisis dans sa liste. Une installation sans la table des campagnes n'a rien à jouer :
	 * `getColumnType()` y rend une chaîne vide.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			$type = \data\SchemaLib::getColumnType($base, 'sellingCampaign', 'source');

			if($type !== '' and str_contains($type, "'amap-selection'") === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			$type = \data\SchemaLib::getColumnType($base, 'sellingCampaign', 'source');

			if($type === '' or str_contains($type, "'amap-selection'")) {
				continue;
			}

			// Une valeur ajoutée en fin d'énumération ne change pas la taille stockée : MySQL l'écrit sur place,
			// sans recopier la table. Le jeu de caractères est celui de la colonne : omis, elle prendrait celui de la table.
			\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingCampaign MODIFY source ENUM(\'period\',\'shop\',\'group\',\'newsletter\',\'amap-member\',\'amap-contract\',\'amap-distribution\',\'amap-lapsed\',\'amap-point\',\'all\',\'amap-selection\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL, ALGORITHM=INSTANT');

		}

	}

};
?>
