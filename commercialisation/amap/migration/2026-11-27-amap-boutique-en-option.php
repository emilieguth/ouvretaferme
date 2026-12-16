<?php
return new class extends \data\UpgradeLib {

	/**
	 * Ce script allumait la boutique en ligne des AMAP qui avaient un contrat en commande par date,
	 * ouvert ou en brouillon, quand la boutique éteinte fermait ce type de contrat. Depuis le
	 * 2026-11-28, la boutique en ligne est une option indépendante : la commande par date se compose
	 * par le contrat, boutique allumée ou non, et l'option ne règle plus que la boutique publique.
	 *
	 * Il ne fait donc plus rien, et `check()` le dit joué partout. `data/upgrade` rejoue tout script
	 * dont `check()` rend faux : laissé tel quel, il rallumerait à chaque déploiement la boutique de
	 * toute AMAP qui crée une commande par date sans elle, et défairait le choix de son bureau. Il
	 * reste dans le dépôt, comme tout script de migration, et garde son nom pour la fiche qui l'appelle.
	 */
	public function check(): bool {
		return TRUE;
	}

	public function run(): void {
	}

};
?>
