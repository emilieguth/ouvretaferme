<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le règlement en dehors de Ouvretaferme est devenu l'échéancier (2026-11-25-amap-echeancier-reprise), et
	 * les rythmes de facture à la fin du contrat et à chaque échéance sont devenus le rythme au mois
	 * (2026-11-26-amap-facture-reprise). Le modèle ne déclare plus `outside`, `at-end` ni `by-payment` depuis le
	 * déploiement qui a cessé de les lire, et le script les retire des types de `paymentMode` et `invoicing`, sur
	 * le contrat et sur la souscription. Chaque définition reprend le reste du type que le cadriciel engendre
	 * (`ascii_bin`, nullabilité, défaut), pour que seule la liste change.
	 *
	 * Rien ne se perd : le script refuse tant qu'une ligne porte une des trois valeurs, et la recopie se fait
	 * sous le mode strict, où MySQL refuse de changer une valeur que la liste neuve ne contient plus au lieu de
	 * la vider. Retirer une valeur d'un enum recopie la table (`ALGORITHM=COPY`), et les écritures sur elle
	 * attendent la fin de la copie : `run()` imprime la durée de chaque table, sans aucune donnée de ligne.
	 */
	const VALUES = ['outside', 'at-end', 'by-payment'];

	const DEFINITIONS = [
		'amapContract' => [
			'paymentMode' => 'enum(\'sale\',\'wallet\',\'invoice\',\'schedule\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'sale\'',
			'invoicing' => 'enum(\'monthly\',\'by-delivery\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'monthly\'',
		],
		'amapSubscription' => [
			'paymentMode' => 'enum(\'sale\',\'wallet\',\'invoice\',\'schedule\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL',
			'invoicing' => 'enum(\'monthly\',\'by-delivery\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL',
		],
	];

	/*
	 * L'attente du verrou de la table, en secondes, le temps de l'`ALTER`. Une transaction longue sur la table
	 * ferait sinon attendre l'`ALTER`, et toutes les lectures de la table derrière lui : passé ce délai, MySQL
	 * renonce, `data/upgrade` s'arrête sur le script sans rien avoir changé à la table, et il suffit de le relancer.
	 */
	const LOCK_WAIT = 5;

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::DEFINITIONS as $table => $definitions) {

				foreach(array_keys($definitions) as $column) {

					if($this->hasValueRemoved($base, $table, $column)) {
						return FALSE;
					}

				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore une valeur la laisse poser par un formulaire, que la base refuserait.
		foreach([\amap\Contract::model(), \amap\Subscription::model()] as $model) {

			foreach(['paymentMode', 'invoicing'] as $column) {

				$values = array_intersect(self::VALUES, $model->getPropertyEnum($column));

				if($values !== []) {
					throw new \Exception($model->getModule().' still declares '.implode(', ', $values).' for '.$column.', nothing is modified');
				}

			}

		}

		[$contracts, $subscriptions] = $this->countRows();

		// Une ligne restante remonte à qui tranche, sans écriture ciblée : le compte suffit à la chercher.
		if($contracts > 0 or $subscriptions > 0) {
			throw new \Exception($contracts.' contracts and '.$subscriptions.' subscriptions still carry '.implode(', ', self::VALUES).', nothing is modified');
		}

		$database = \structure\Structure::model()->pdo();
		$mode = (string)$database->selectUnique('SELECT @@SESSION.sql_mode');
		$wait = (int)$database->selectUnique('SELECT @@SESSION.lock_wait_timeout');

		/*
		 * La session hérite du mode du serveur, qu'un script ne connait pas d'avance : sans le mode strict, une
		 * valeur retirée deviendrait la chaine vide sans erreur. Le mode et l'attente sont posés sur la seule
		 * session le temps des `ALTER`, puis rendus aux scripts qui suivent.
		 */
		\data\SchemaLib::exec('SET SESSION sql_mode = CONCAT_WS(\',\', NULLIF(@@SESSION.sql_mode, \'\'), \'STRICT_TRANS_TABLES\')');
		\data\SchemaLib::exec('SET SESSION lock_wait_timeout = '.self::LOCK_WAIT);

		try {

			foreach($this->getBases() as $base) {

				foreach(self::DEFINITIONS as $table => $definitions) {

					$modifies = [];

					foreach($definitions as $column => $definition) {

						if($this->hasValueRemoved($base, $table, $column)) {
							$modifies[] = 'MODIFY COLUMN `'.$column.'` '.$definition;
						}

					}

					if($modifies === []) {
						continue;
					}

					$start = hrtime(TRUE);

					\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.$table.'` '.implode(', ', $modifies).', ALGORITHM=COPY');

					echo $table.' recopiée en '.(int)round((hrtime(TRUE) - $start) / 1000000).' ms'."\n";

				}

			}

		} finally {
			\data\SchemaLib::exec('SET SESSION sql_mode = '.$database->quote($mode));
			\data\SchemaLib::exec('SET SESSION lock_wait_timeout = '.$wait);
		}

	}

	/**
	 * Ce que le retrait trouve avant de recopier, sur une ligne : le nombre de contrats et de souscriptions qui
	 * portent encore une des trois valeurs, sommé sur les bases du script, ou `DEJA JOUEE` quand aucun type ne
	 * les contient plus. Ne rend que des comptes, et ne fait que lire.
	 */
	public function describe(): string {

		if($this->check()) {
			return 'DEJA JOUEE'."\n";
		}

		[$contracts, $subscriptions] = $this->countRows();

		return ($contracts + $subscriptions > 0 ? 'VALEURS A REPRENDRE' : 'AUCUNE VALEUR').', '.$contracts.' contrats, '.$subscriptions.' souscriptions'."\n";

	}

	/**
	 * Les contrats puis les souscriptions qui portent une valeur retirée, sur toutes les bases. Une table dont
	 * les types ne la contiennent plus n'en porte aucune, et ne se lit pas : elle peut manquer sur une base.
	 *
	 * @return int[]
	 */
	private function countRows(): array {

		$database = \structure\Structure::model()->pdo();
		$counts = array_fill_keys(array_keys(self::DEFINITIONS), 0);

		foreach($this->getBases() as $base) {

			foreach(self::DEFINITIONS as $table => $definitions) {

				if(
					$this->hasValueRemoved($base, $table, 'paymentMode') or
					$this->hasValueRemoved($base, $table, 'invoicing')
				) {
					$counts[$table] += (int)$database->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`'.$table.'` WHERE paymentMode = \'outside\' OR invoicing IN (\'at-end\', \'by-payment\')');
				}

			}

		}

		return [$counts['amapContract'], $counts['amapSubscription']];

	}

	private function hasValueRemoved(string $base, string $table, string $column): bool {

		$type = \data\SchemaLib::getColumnType($base, $table, $column);

		foreach(self::VALUES as $value) {

			if(str_contains($type, '\''.$value.'\'')) {
				return TRUE;
			}

		}

		return FALSE;

	}

};
?>
