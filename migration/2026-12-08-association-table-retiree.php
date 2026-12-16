<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le package de l'association est retiré (décidé le 2026-11-26) : depuis le déploiement de
	 * `2026-12-06-association-retiree`, le code ne déclare plus `association\History` ni le type de média
	 * `association-document`, et la base ne porte plus aucun média de ce type. Le script retire ce qui reste en
	 * base : la valeur de l'énumération `media.type`, puis la table `associationHistory`.
	 *
	 * Retirer une valeur d'un enum recopie la table (`ALGORITHM=COPY`) : les écritures sur `media`, donc tout
	 * téléversement, attendent la fin de la copie. La recopie se fait sous le mode strict, où MySQL refuse de changer
	 * une valeur que la liste neuve ne contient plus au lieu de la vider. La liste, le jeu de caractères et la collation
	 * changent d'une installation à l'autre : ils se relisent sur la colonne de chaque base.
	 */
	const IRREVERSIBLE = 'La table associationHistory, historique des adhésions et des dons à l\'association copié le 2026-12-02 sans ses références de paiement en ligne (onlineCheckoutId, onlinePaymentIntentId) ni le lien au reçu (document), qui se perdent avec elle, et la valeur association-document du type des médias, sur la base commune';

	private const TABLE = 'associationHistory';

	private const MEDIA_TYPE = 'association-document';

	/*
	 * L'attente du verrou de `media`, en secondes, le temps de l'`ALTER`. Une transaction longue sur la table ferait
	 * sinon attendre l'`ALTER`, et toutes les lectures de la table derrière lui : passé ce délai, MySQL renonce,
	 * `data/upgrade` s'arrête sur le script sans rien avoir changé au type, et il suffit de le relancer.
	 */
	const LOCK_WAIT = 5;

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, self::TABLE) or
				in_array(self::MEDIA_TYPE, $this->getMediaTypes($base), TRUE)
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un code qui déclare encore le module ou le type les lit ou les écrit : ils partent après lui.
		if(class_exists('association\HistoryModel')) {
			throw new \Exception('association still declares History, nothing is dropped');
		}

		if(in_array(self::MEDIA_TYPE, \media\MediaSetting::$images, TRUE)) {
			throw new \Exception('media still declares '.self::MEDIA_TYPE.', nothing is dropped');
		}

		$database = \structure\Structure::model()->pdo();

		// Un média du type qui reste n'a pas été exporté ni retiré par `2026-12-06-association-retiree` : il remonte à qui
		// tranche, et la recopie stricte le refuserait de toute façon.
		foreach($this->getBases() as $base) {

			if(in_array(self::MEDIA_TYPE, $this->getMediaTypes($base), TRUE)) {

				$left = (int)$database->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`media` WHERE type = '.$database->quote(self::MEDIA_TYPE));

				if($left > 0) {
					throw new \Exception($base.' still has '.$left.' media of type '.self::MEDIA_TYPE.', nothing is dropped');
				}

			}

		}

		$mode = (string)$database->selectUnique('SELECT @@SESSION.sql_mode');
		$wait = (int)$database->selectUnique('SELECT @@SESSION.lock_wait_timeout');

		\data\SchemaLib::exec('SET SESSION sql_mode = CONCAT_WS(\',\', NULLIF(@@SESSION.sql_mode, \'\'), \'STRICT_TRANS_TABLES\')');
		\data\SchemaLib::exec('SET SESSION lock_wait_timeout = '.self::LOCK_WAIT);

		try {

			foreach($this->getBases() as $base) {

				$types = $this->getMediaTypes($base);

				if(in_array(self::MEDIA_TYPE, $types, TRUE)) {

					$column = $database->select('SELECT CHARACTER_SET_NAME, COLLATION_NAME, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '.$database->quote($base).' AND TABLE_NAME = \'media\' AND COLUMN_NAME = \'type\'')->fetch(\PDO::FETCH_ASSOC);

					// Le `MODIFY` redéfinit la colonne entière : un défaut ou un commentaire qu'il ne reprend pas se perdrait.
					if($column['COLUMN_DEFAULT'] !== NULL or $column['COLUMN_COMMENT'] !== '') {
						throw new \Exception($base.'.media.type has a default or a comment that the change would drop, nothing is dropped');
					}

					$values = array_map(fn(string $type) => $database->quote($type), array_values(array_filter($types, fn(string $type) => $type !== self::MEDIA_TYPE)));

					$start = hrtime(TRUE);

					\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`media` MODIFY COLUMN type enum('.implode(',', $values).') CHARACTER SET '.$column['CHARACTER_SET_NAME'].' COLLATE '.$column['COLLATION_NAME'].($column['IS_NULLABLE'] === 'NO' ? ' NOT NULL' : ' NULL').', ALGORITHM=COPY');

					echo 'Dans '.$base.', media recopiée en '.(int)round((hrtime(TRUE) - $start) / 1000000).' ms'."\n";

				}

				if(\data\SchemaLib::hasTable($base, self::TABLE)) {
					\data\SchemaLib::exec('DROP TABLE `'.$base.'`.`'.self::TABLE.'`');
					echo 'Dans '.$base.', '.self::TABLE.' supprimée'."\n";
				}

			}

		} finally {
			\data\SchemaLib::exec('SET SESSION sql_mode = '.$database->quote($mode));
			\data\SchemaLib::exec('SET SESSION lock_wait_timeout = '.$wait);
		}

	}

	/**
	 * Les valeurs de l'énumération `media.type` telles que la base les porte, dans leur ordre, vide quand la colonne
	 * manque. La liste s'analyse et ne se découpe pas comme un texte : une valeur se retire par égalité, jamais par un
	 * remplacement qui toucherait une autre valeur qui la contient.
	 *
	 * @return string[]
	 */
	private function getMediaTypes(string $base): array {

		$type = \data\SchemaLib::getColumnType($base, 'media', 'type');

		if(preg_match('/^enum\((.*)\)$/s', $type, $match) !== 1) {
			return [];
		}

		return str_getcsv($match[1], ',', '\'', '');

	}

};
?>
