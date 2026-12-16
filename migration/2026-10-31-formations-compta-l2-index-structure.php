<?php
return new class extends \data\UpgradeLib {

	/*
	 * L'index se construit en place sans bloquer les écritures. Une base qui ne porte pas la table n'a pas
	 * d'inscription à lire et ne reçoit rien.
	 */
	// Le nom que le cadriciel donne au deuxième index de DateEnrollment dans learning.yml, compté depuis zéro.
	const INDEX = ['learningDateEnrollment', 'learningDateEnrollment_index_1', 'structure'];

	public function check(): bool {

		[$table, $index] = self::INDEX;

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasTable($base, $table) and \data\SchemaLib::hasIndex($base, $table, $index) === FALSE) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		[$table, $index, $column] = self::INDEX;

		foreach($this->getBases() as $base) {
			if(\data\SchemaLib::hasTable($base, $table) and \data\SchemaLib::hasIndex($base, $table, $index) === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.$table.'` ADD INDEX `'.$index.'` (`'.$column.'`), ALGORITHM=INPLACE, LOCK=NONE');
			}
		}

	}

};
?>
