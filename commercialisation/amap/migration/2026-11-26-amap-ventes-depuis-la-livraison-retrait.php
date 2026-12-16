<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Le nombre de jours avant l\'ouverture des commandes où naissaient les ventes de chaque contrat d\'AMAP, repris dans le délai compté depuis la livraison par 2026-11-25-amap-ventes-depuis-la-livraison';

	/*
	 * Les ventes d'une distribution naissent `saleDelay` jours avant la livraison depuis le déploiement qui
	 * a cessé de lire `saleDaysBefore`. Le script retire cette colonne et donne à `saleDelay` la forme que
	 * le `.yml` déclare, `NOT NULL DEFAULT 6`.
	 *
	 * Avant le retrait, il remplit les lignes vides par le calcul de 2026-11-25-amap-ventes-depuis-la-livraison,
	 * sur la même condition : ce sont les contrats que l'ancien code a créés après ce premier script, le
	 * code neuf écrivant toujours le délai. Le premier script, rejoué à la fin de la mise en production du
	 * code neuf, a dû les reprendre : le remplissage ne joue que sur une base où ce rejeu n'a pas eu lieu, et
	 * le premier script, rejoué après le retrait, n'a plus rien à remplir.
	 */
	private const WHERE = 'saleDelay IS NULL';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDaysBefore') or
				\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDelay') === FALSE or
				\data\SchemaLib::isNullable($base, 'amapContract', 'saleDelay')
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore la colonne l'écrit à chaque création d'un contrat.
		if(\amap\Contract::model()->hasProperty('saleDaysBefore')) {
			throw new \Exception('amap\Contract still declares saleDaysBefore, nothing is dropped');
		}

		foreach($this->getBases() as $base) {

			// Sans `saleDelay`, le retrait effacerait le délai de chaque contrat sans l'avoir repris.
			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDelay') === FALSE) {
				throw new \Exception('amapContract.saleDelay is missing on '.$base.', 2026-11-25-amap-ventes-depuis-la-livraison must be played first');
			}

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDaysBefore')) {
				// Le calcul et sa borne de 2026-11-25-amap-ventes-depuis-la-livraison, que le script garde à l'identique.
				\data\SchemaLib::exec('
					UPDATE `'.$base.'`.amapContract m1
					JOIN `'.$base.'`.amapProducer m2 ON m2.id = m1.producer
					LEFT JOIN `'.$base.'`.amapConfiguration m3 ON m3.amap = m2.amap
					SET m1.saleDelay = LEAST(255, m1.saleDaysBefore + COALESCE(m3.orderStartDays, 3))
					WHERE m1.'.self::WHERE
				);
			}

			if(\data\SchemaLib::isNullable($base, 'amapContract', 'saleDelay')) {
				$this->makeDelayRequired($base);
			}

			if(\data\SchemaLib::hasColumn($base, 'amapContract', 'saleDaysBefore')) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapContract` DROP COLUMN `saleDaysBefore`, ALGORITHM=INSTANT');
			}

		}

	}

	/*
	 * Rendre une colonne obligatoire sans recopier la table en bloquant les écritures (`ALGORITHM=INPLACE`)
	 * exige le mode strict, et la session hérite du réglage du serveur, qu'un script ne connait pas d'avance :
	 * sans lui, MySQL refuse (1846). Le mode est posé sur la seule session le temps de l'`ALTER`, sans toucher
	 * au réglage du serveur, puis rendu aux scripts qui suivent.
	 */
	private function makeDelayRequired(string $base): void {

		$database = \structure\Structure::model()->pdo();
		$mode = (string)$database->selectUnique('SELECT @@SESSION.sql_mode');

		\data\SchemaLib::exec('SET SESSION sql_mode = CONCAT_WS(\',\', NULLIF(@@SESSION.sql_mode, \'\'), \'STRICT_TRANS_TABLES\')');

		try {
			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapContract` MODIFY `saleDelay` TINYINT UNSIGNED NOT NULL DEFAULT 6, ALGORITHM=INPLACE, LOCK=NONE');
		} finally {
			\data\SchemaLib::exec('SET SESSION sql_mode = '.$database->quote($mode));
		}

	}

};
?>
