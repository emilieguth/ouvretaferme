<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les ventes d'une distribution naissent N jours avant la livraison (`Contract.saleDelay`), et non
	 * plus `saleDaysBefore` jours avant l'ouverture des commandes de l'AMAP. Le script pose la colonne
	 * vide, puis la remplit par l'ancien calcul, `saleDaysBefore` plus l'avance de l'ouverture de l'AMAP
	 * du producteur (3 sans avance, le défaut de la fenêtre) : sur chaque date dont l'ouverture suit la
	 * configuration, les ventes naissent le même jour qu'avant.
	 *
	 * Le remplissage est écrit en SQL et non par `ContractLib` : le script lit et écrit deux colonnes
	 * qu'aucun état du `.yml` ne déclare ensemble, `saleDelay` avant le déploiement qui la déclare,
	 * `saleDaysBefore` après lui.
	 *
	 * Entre ce script et le déploiement du code qui lit la colonne, l'ancien code crée des contrats sans
	 * elle : le remplissage ne prend que les lignes vides, si bien que rejoué par le `data/upgrade` de ce
	 * déploiement il rattrape les contrats de l'intervalle, et rejoué après il ne réécrit jamais une
	 * valeur posée par le code neuf. Une fois `saleDaysBefore` retirée de la base, par le script qui suit
	 * ce déploiement, il ne reste rien à remplir.
	 */
	private const WHERE = 'saleDelay IS NULL';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDelay') === FALSE) {
				return FALSE;
			}

			if(
				\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDaysBefore') and
				(int)\structure\Structure::model()->pdo()->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`amapContract` WHERE '.self::WHERE) > 0
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDelay') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.amapContract ADD COLUMN saleDelay TINYINT UNSIGNED DEFAULT NULL AFTER changeDelay, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDaysBefore')) {
				// `saleDaysBefore` et `orderStartDays` vont chacun jusqu'à 255 (`int8(0, null)`), leur somme
				// jusqu'à 510, au-delà du `TINYINT UNSIGNED` : une avance de plus de 255 jours est ramenée à 255.
				\data\SchemaLib::exec('
					UPDATE '.$base.'.amapContract m1
					JOIN '.$base.'.amapProducer m2 ON m2.id = m1.producer
					LEFT JOIN '.$base.'.amapConfiguration m3 ON m3.amap = m2.amap
					SET m1.saleDelay = LEAST(255, m1.saleDaysBefore + COALESCE(m3.orderStartDays, 3))
					WHERE m1.'.self::WHERE
				);
			}

		}

	}

};
?>
