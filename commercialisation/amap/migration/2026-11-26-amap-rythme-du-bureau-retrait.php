<?php
return new class extends \data\UpgradeLib {

	const IRREVERSIBLE = 'Le rythme et les semaines que la configuration d\'une AMAP pouvait porter, qu\'aucun écran n\'écrivait et que plus rien ne lit';

	/*
	 * « Poser les dates » propose son rythme sans l'enregistrer : il s'ouvre sur celui des dates déjà
	 * posées (`DistributionLib::getCollectionFrequency()`). `amapConfiguration.frequency` et `weeks`, qu'aucun
	 * écran n'écrivait, ne sont plus déclarées par le modèle depuis le déploiement qui a cessé de les lire, et
	 * le script les retire. Rien n'est repris : aucune valeur n'a d'autre place où aller, et l'étape 1 du
	 * `.md` compte avant l'accord ce qui se perdrait (`describe()`).
	 */
	const COLUMNS = ['frequency', 'weeks'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', $column)) {
					return FALSE;
				}

			}

		}

		return TRUE;

	}

	public function run(): void {

		// Un modèle qui déclare encore une colonne la lit à chaque lecture d'une configuration.
		foreach(self::COLUMNS as $column) {

			if(\amap\Configuration::model()->hasProperty($column)) {
				throw new \Exception('amap\Configuration still declares '.$column.', nothing is dropped');
			}

		}

		foreach($this->getBases() as $base) {

			$drops = [];

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', $column)) {
					$drops[] = 'DROP COLUMN `'.$column.'`';
				}

			}

			if($drops !== []) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`amapConfiguration` '.implode(', ', $drops).', ALGORITHM=INSTANT');
			}

		}

	}

	/**
	 * Ce que le retrait effacerait, sur une ligne : le nombre de valeurs non NULL de chaque colonne encore en
	 * base, sommé sur les bases du script, une colonne déjà retirée dite absente, ou `DEJA JOUEE` quand aucune
	 * base ne porte plus aucune des deux. Ne fait que lire.
	 */
	public function describe(): string {

		$counts = array_fill_keys(self::COLUMNS, NULL);
		$database = \amap\Configuration::model()->pdo();

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as $column) {

				if(\data\SchemaLib::hasColumn($base, 'amapConfiguration', $column)) {
					$counts[$column] = (int)$counts[$column] + (int)$database->selectUnique('SELECT COUNT(*) FROM `'.$base.'`.`amapConfiguration` WHERE `'.$column.'` IS NOT NULL');
				}

			}

		}

		if(array_filter($counts, fn(?int $count) => $count !== NULL) === []) {
			return 'DEJA JOUEE'."\n";
		}

		$pieces = [];

		foreach($counts as $column => $count) {
			$pieces[] = ($count === NULL) ? $column.' absente' : $count.' '.$column;
		}

		return (array_sum($counts) > 0 ? 'VALEURS A PERDRE' : 'AUCUNE VALEUR').', '.implode(', ', $pieces)."\n";

	}

};
?>
