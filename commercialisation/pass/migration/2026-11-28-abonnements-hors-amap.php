<?php
return new class extends \data\UpgradeLib {

	private const TABLES = ['pass\\Delivery' => 'passDelivery', 'pass\\Offer' => 'passOffer', 'pass\\OfferProduct' => 'passOfferProduct', 'pass\\Pass' => 'pass', 'pass\\PassProduct' => 'passPassProduct'];

	/** Les trois enums qui gagnent `pass` en fin de liste, avec la fin de leur définition telle que le cadriciel l'engendre. */
	private const PROFILES = [
		'sellingSale' => "CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'sale'",
		'sellingItem' => "CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'sale'",
		'product' => "CHARACTER SET ascii COLLATE ascii_bin NOT NULL",
	];

	/*
	 * Les cinq tables du package `pass`, la colonne `sellingSale.pass`, et la valeur `pass` en fin des enums de profil
	 * de la vente, de la ligne de vente et du produit. Aucune ligne existante ne change, aucune reprise.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::TABLES as $table) {
				if(\data\SchemaLib::hasTable($base, $table) === FALSE) {
					return FALSE;
				}
			}

			if(\data\SchemaLib::hasColumn($base, 'sellingSale', 'pass') === FALSE) {
				return FALSE;
			}

			foreach(array_keys(self::PROFILES) as $table) {
				if($this->hasPass($base, $table) === FALSE) {
					return FALSE;
				}
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			foreach(self::TABLES as $class => $table) {

				if(\data\SchemaLib::hasTable($base, $table)) {
					continue;
				}

				// `init()` crée la table dans la base de son modèle : la redirection la fait créer dans chacune des
				// bases de `getBases()`.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules([$class => $base] + $redirected);

				try {
					new \ModuleAdministration($class)->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

			if(\data\SchemaLib::hasColumn($base, 'sellingSale', 'pass') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.sellingSale ADD COLUMN pass int unsigned DEFAULT NULL AFTER invoice, ALGORITHM=INSTANT');
			}

			// La liste se relit sur la base et non dans le code : `product.profile` y garde des valeurs que le `.yml` n'a
			// plus, qu'une liste écrite ici retirerait. Une valeur ajoutée en fin de liste ne recopie pas la table.
			foreach(self::PROFILES as $table => $definition) {

				if($this->hasPass($base, $table)) {
					continue;
				}

				$type = \data\SchemaLib::getColumnType($base, $table, 'profile');

				\data\SchemaLib::exec('ALTER TABLE '.$base.'.'.$table.' MODIFY COLUMN profile '.substr($type, 0, -1).',\'pass\') '.$definition.', ALGORITHM=INSTANT');

			}

		}

	}

	private function hasPass(string $base, string $table): bool {
		return str_contains(\data\SchemaLib::getColumnType($base, $table, 'profile'), "'pass'");
	}

};
?>
