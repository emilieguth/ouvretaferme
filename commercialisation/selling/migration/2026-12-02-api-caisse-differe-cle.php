<?php
return new class extends \data\UpgradeLib {

	/*
	 * Une table neuve et vide, créée par le cadriciel depuis selling.yml : la clé d'envoi d'une vente en paiement
	 * différé, par laquelle un renvoi retrouve la vente du premier envoi. Aucune ligne n'est reprise, une vente
	 * envoyée avant n'ayant pas de clé.
	 */
	const TABLE = 'sellingMarketDeviceNotPaid';

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasTable($base, self::TABLE) === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, self::TABLE)) {
				continue;
			}

			// `init()` crée la table dans la base de son modèle, toujours la base commune : la redirection la
			// fait créer dans chacune des bases de `getBases()`, démonstration comprise.
			$redirected = \ModuleModel::getRedirectedModules();
			\ModuleModel::redirectModules(['selling\\MarketDeviceNotPaid' => $base] + $redirected);

			try {
				new \ModuleAdministration('selling\\MarketDeviceNotPaid')->init();
			} finally {
				\ModuleModel::redirectModules($redirected);
			}

		}

	}

};
?>
