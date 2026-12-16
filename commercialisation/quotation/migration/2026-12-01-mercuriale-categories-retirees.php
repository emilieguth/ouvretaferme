<?php
return new class extends \data\UpgradeLib {

	/*
	 * Les catégories de cotations d'un réseau sont retirées du produit (décidé le 2026-12-01) : depuis le
	 * déploiement de `2026-12-01-mercuriale-categories-plus-lues`, le code ne déclare plus `quotation\Category`, ni la
	 * colonne `category` de `quotation`, ni le type de média `quotation-category-vignette`. Le script retire ce que
	 * `2026-11-30-mercuriale-categories` avait posé : les photos des catégories (lignes de `media` et fichiers), le
	 * type de média, l'index et la colonne de la cotation, puis la table des catégories.
	 *
	 * Une cotation rangée dans une catégorie n'a pas d'espèce (`Quotation::build()` refusait les deux ensemble) : elle
	 * reste une cotation du réseau sans espèce, sous son propre nom, comme avant le 2026-11-30, avec ses prix.
	 *
	 * Le nettoyage de nuit (`media/cron/clean`) ne réactive plus une photo dont le type a quitté le code, et la passe
	 * en DELETED : dix jours plus tard, son effacement lirait les formats d'un type que `MediaSetting::$types` ne
	 * connait plus. Le script efface donc lui-même chaque fichier et chaque ligne, avec les trois formats de la
	 * vignette (`MediaSetting::getVignetteFormat()`), quel que soit leur statut.
	 *
	 * Retirer une valeur d'un enum recopie la table (`ALGORITHM=COPY`) : les écritures sur `media` attendent la fin
	 * de la copie. La recopie se fait sous le mode strict, où MySQL refuse de changer une valeur que la liste neuve
	 * ne contient plus au lieu de la vider. L'index se reconnait à ses colonnes et non à son nom, comme à la pose.
	 */
	const IRREVERSIBLE = 'Les catégories de cotations des réseaux (nom et photo), le rangement de chaque cotation sous sa catégorie, et les photos des catégories, lignes de media et fichiers, sur la base commune';

	private const MEDIA_TYPE = 'quotation-category-vignette';

	private const MEDIA_FORMATS = ['64x64', '256x256', '512x512'];

	/*
	 * L'attente du verrou de `media`, en secondes, le temps de l'`ALTER`. Une transaction longue sur la table ferait
	 * sinon attendre l'`ALTER`, et toutes les lectures de la table derrière lui : passé ce délai, MySQL renonce,
	 * `data/upgrade` s'arrête sur le script sans rien avoir changé au type, et il suffit de le relancer.
	 */
	const LOCK_WAIT = 5;

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'quotationCategory') or
				\data\SchemaLib::hasColumn($base, 'quotation', 'category') or
				$this->hasMediaType($base)
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un code qui déclare encore l'entité, la colonne ou le type les lit ou les écrit : ils partent après lui.
		if(class_exists('quotation\CategoryModel')) {
			throw new \Exception('quotation still declares Category, nothing is dropped');
		}

		if(\quotation\Quotation::model()->hasProperty('category')) {
			throw new \Exception('quotation\Quotation still declares category, nothing is dropped');
		}

		if(in_array(self::MEDIA_TYPE, \media\MediaSetting::$images, TRUE)) {
			throw new \Exception('media still declares '.self::MEDIA_TYPE.', nothing is dropped');
		}

		echo $this->describe();

		$database = \structure\Structure::model()->pdo();
		$mode = (string)$database->selectUnique('SELECT @@SESSION.sql_mode');
		$wait = (int)$database->selectUnique('SELECT @@SESSION.lock_wait_timeout');

		\data\SchemaLib::exec('SET SESSION sql_mode = CONCAT_WS(\',\', NULLIF(@@SESSION.sql_mode, \'\'), \'STRICT_TRANS_TABLES\')');
		\data\SchemaLib::exec('SET SESSION lock_wait_timeout = '.self::LOCK_WAIT);

		try {

			foreach($this->getBases() as $base) {

				if($this->hasMediaType($base)) {

					$this->deleteMedias($base);

					$type = \data\SchemaLib::getColumnType($base, 'media', 'type');

					$start = hrtime(TRUE);

					\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`media` MODIFY COLUMN type '.str_replace(",'".self::MEDIA_TYPE."'", '', $type).' CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL, ALGORITHM=COPY');

					echo 'media recopiée en '.(int)round((hrtime(TRUE) - $start) / 1000000).' ms'."\n";

				}

				foreach(\data\SchemaLib::getIndexes($base, 'quotation') as $name => $columns) {

					if($columns === ['category']) {
						\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`quotation` DROP INDEX `'.$name.'`, ALGORITHM=INPLACE, LOCK=NONE');
					}

				}

				if(\data\SchemaLib::hasColumn($base, 'quotation', 'category')) {
					\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`quotation` DROP COLUMN `category`, ALGORITHM=INSTANT');
				}

				if(\data\SchemaLib::hasTable($base, 'quotationCategory')) {
					\data\SchemaLib::exec('DROP TABLE `'.$base.'`.`quotationCategory`');
				}

			}

		} finally {
			\data\SchemaLib::exec('SET SESSION sql_mode = '.$database->quote($mode));
			\data\SchemaLib::exec('SET SESSION lock_wait_timeout = '.$wait);
		}

	}

	/**
	 * Ce que le retrait trouve, sur une ligne : les catégories, les cotations rangées sous l'une d'elles et les photos
	 * de catégorie, sommées sur les bases du script, ou `DEJA JOUEE` quand tout est retiré. Ne fait que lire.
	 */
	public function describe(): string {

		if($this->check()) {
			return 'DEJA JOUEE'."\n";
		}

		$database = \structure\Structure::model()->pdo();

		$categories = 0;
		$quotations = 0;
		$medias = 0;

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'quotationCategory')) {
				$categories += \data\SchemaLib::countRows($base, 'quotationCategory');
			}

			if(\data\SchemaLib::hasColumn($base, 'quotation', 'category')) {
				$quotations += (int)$database->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`quotation` WHERE category IS NOT NULL');
			}

			if($this->hasMediaType($base)) {
				$medias += (int)$database->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`media` WHERE type = '.$database->quote(self::MEDIA_TYPE));
			}

		}

		return 'A RETIRER, '.$categories.' categories, '.$quotations.' cotations rangees, '.$medias.' photos'."\n";

	}

	private function hasMediaType(string $base): bool {
		return str_contains(\data\SchemaLib::getColumnType($base, 'media', 'type'), "'".self::MEDIA_TYPE."'");
	}

	/**
	 * Chaque photo de catégorie, son fichier et ses trois formats d'abord, sa ligne ensuite : un effacement arrêté en
	 * route laisse la ligne, que la relance retrouve.
	 */
	private function deleteMedias(string $base): void {

		$database = \structure\Structure::model()->pdo();

		$rows = $database->select('SELECT id, hash FROM `'.$base.'`.`media` WHERE type = '.$database->quote(self::MEDIA_TYPE).' ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);

		foreach($rows as $row) {

			$file = $row['hash'].'.'.\media\MediaUi::getExtension($row['hash']);

			foreach(self::MEDIA_FORMATS as $format) {
				\media\MediaSetting::$mediaDriver->delete(self::MEDIA_TYPE.'/'.$format.'/'.$file);
			}

			\media\MediaSetting::$mediaDriver->delete(self::MEDIA_TYPE.'/'.$file);
			\media\MediaSetting::$mediaDriver->delete(self::MEDIA_TYPE.'/'.$file.'.txt');

			\data\SchemaLib::exec('DELETE FROM `'.$base.'`.`media` WHERE id = '.(int)$row['id']);

		}

		echo 'Dans '.$base.', '.count($rows).' photo(s) de catégorie effacée(s)'."\n";

	}

};
?>
