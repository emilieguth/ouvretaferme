<?php
return new class extends \data\UpgradeLib {

	/*
	 * L'index de la visibilité de la fiche publique d'une structure, que lit le tirage au hasard de la communauté
	 * (`ProfileLib::getRandomPublic()`). Il se reconnaît à sa colonne et non à son nom : un index nommé par son
	 * rang dans le .yml ne porte pas le même nom selon l'histoire de chaque base. Il prend ici le nom que le cadriciel
	 * lui donne à la création de la table, d'après son rang dans le bloc INDEX, et se construit en place, sans bloquer
	 * les écritures.
	 */
	const COLUMNS = ['profileVisibility'];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'structure') === FALSE) {
				continue;
			}

			if(in_array(self::COLUMNS, \data\SchemaLib::getIndexes($base, 'structure'), TRUE) === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasTable($base, 'structure') === FALSE) {
				continue;
			}

			$indexes = \data\SchemaLib::getIndexes($base, 'structure');

			if(in_array(self::COLUMNS, $indexes, TRUE)) {
				continue;
			}

			// Un index qui porterait déjà ce nom sur d'autres colonnes ferait refuser l'ajout par MySQL : le refus se dit ici avec ses colonnes.
			if(array_key_exists('structure_index_1', $indexes)) {
				throw new \Exception('structure_index_1 existe déjà dans '.$base.' sur ('.implode(', ', $indexes['structure_index_1']).')');
			}

			// La table, l'index et sa colonne s'écrivent en clair : la porte du push ne reconnaît pas un nom qui vient d'une variable.
			\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`structure` ADD INDEX structure_index_1 (profileVisibility), ALGORITHM=INPLACE, LOCK=NONE');

		}

	}

};
?>
