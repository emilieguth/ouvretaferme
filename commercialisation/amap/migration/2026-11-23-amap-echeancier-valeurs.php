<?php
return new class extends \data\UpgradeLib {

	/*
	 * Premier temps : la base accepte `schedule` en fin de liste de `paymentMode`, que le lot refonte-L1 déclarera
	 * dans `amap.yml`, et `by-delivery` en fin de liste de `invoicing`, que déclarera le lot refonte-L2, sur le
	 * contrat et sur la souscription. Chaque définition reprend le reste du type que le cadriciel engendre
	 * (`ascii_bin`, nullabilité, défaut), pour que seule la liste change : un `MODIFY` qui l'omettrait passerait
	 * aussi en `INSTANT` et changerait la colonne sans rien dire. Le code d'avant n'écrit aucune des valeurs neuves.
	 * Aucune reprise.
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				$this->hasValue($base, 'amapContract', 'paymentMode', 'schedule') === FALSE or
				$this->hasValue($base, 'amapContract', 'invoicing', 'by-delivery') === FALSE or
				$this->hasValue($base, 'amapSubscription', 'paymentMode', 'schedule') === FALSE or
				$this->hasValue($base, 'amapSubscription', 'invoicing', 'by-delivery') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Une valeur ajoutée en fin de liste ne recopie pas la table
			if($this->hasValue($base, 'amapContract', 'paymentMode', 'schedule') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapContract
					MODIFY COLUMN paymentMode enum(\'sale\',\'wallet\',\'invoice\',\'outside\',\'schedule\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'sale\',
					ALGORITHM=INSTANT');
			}

			if($this->hasValue($base, 'amapContract', 'invoicing', 'by-delivery') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapContract
					MODIFY COLUMN invoicing enum(\'by-payment\',\'monthly\',\'at-end\',\'by-delivery\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'monthly\',
					ALGORITHM=INSTANT');
			}

			if($this->hasValue($base, 'amapSubscription', 'paymentMode', 'schedule') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscription
					MODIFY COLUMN paymentMode enum(\'sale\',\'wallet\',\'invoice\',\'outside\',\'schedule\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
					ALGORITHM=INSTANT');
			}

			if($this->hasValue($base, 'amapSubscription', 'invoicing', 'by-delivery') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapSubscription
					MODIFY COLUMN invoicing enum(\'by-payment\',\'monthly\',\'at-end\',\'by-delivery\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
					ALGORITHM=INSTANT');
			}

		}

	}

	private function hasValue(string $base, string $table, string $column, string $value): bool {
		return str_contains(\data\SchemaLib::getColumnType($base, $table, $column), "'".$value."'");
	}

};
?>
