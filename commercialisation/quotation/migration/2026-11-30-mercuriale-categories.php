<?php
return new class extends \data\UpgradeLib {

	/*
	 * Un réseau range ses cotations sous ses propres catégories : la table `quotationCategory`, la colonne `category` de
	 * `quotation` et son index, et le type de média de la photo d'une catégorie, ajouté en fin de liste de `media.type`.
	 * La colonne est nullable et s'ajoute en place, sans recopie de la table : le code d'avant écrit encore ses lignes
	 * sans la connaître. L'index se pose sans bloquer les écritures.
	 *
	 * Aucune reprise : aucune cotation n'a de catégorie avant ce lot, et NULL est sa valeur.
	 *
	 * L'index se reconnait à ses colonnes et non à son nom, comme 2026-11-30-communaute-reponses : il prend le nom que
	 * le cadriciel lui donne d'après son rang dans le .yml, le troisième de `Quotation`.
	 */

	private const MEDIA_TYPE = 'quotation-category-vignette';

	public function check(): bool {

		foreach($this->getBases() as $base) {

			// Les catégories sont retirées depuis 2026-12-01-mercuriale-categories-retirees, qui efface la table, la
			// colonne et le type : rejoué après lui, le script reposerait ce que le code ne déclare plus.
			if(
				\data\SchemaLib::hasTable($base, 'quotationCategory') === FALSE and
				\data\SchemaLib::hasColumn($base, 'quotation', 'category') === FALSE
			) {
				continue;
			}

			if(
				str_contains(\data\SchemaLib::getColumnType($base, 'media', 'type'), "'".self::MEDIA_TYPE."'") === FALSE or
				\data\SchemaLib::hasTable($base, 'quotationCategory') === FALSE or
				\data\SchemaLib::hasColumn($base, 'quotation', 'category') === FALSE or
				in_array(['category'], \data\SchemaLib::getIndexes($base, 'quotation'), TRUE) === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// La liste se lit en base plutôt que dans `MediaSetting::$images` : un ajout fait par un autre script y est
			// à sa place, et l'ajout en fin de liste reste instantané.
			$type = \data\SchemaLib::getColumnType($base, 'media', 'type');

			if(str_contains($type, "'".self::MEDIA_TYPE."'") === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`media` MODIFY COLUMN type '.substr($type, 0, -1).",'".self::MEDIA_TYPE."') CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL, ALGORITHM=INSTANT");
			}

			if(\data\SchemaLib::hasTable($base, 'quotationCategory') === FALSE) {

				// `init()` vise la base de son modèle, toujours la base commune : la redirection le fait porter sur
				// chacune des bases de `getBases()`.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['quotation\\Category' => $base] + $redirected);

				try {
					new \ModuleAdministration('quotation\\Category')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

			if(\data\SchemaLib::hasColumn($base, 'quotation', 'category') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`quotation` ADD COLUMN category INT UNSIGNED NULL AFTER plant, ALGORITHM=INSTANT');
			}

			$indexes = \data\SchemaLib::getIndexes($base, 'quotation');

			if(in_array(['category'], $indexes, TRUE) === FALSE) {

				// Un index qui porterait déjà ce nom sur d'autres colonnes ferait refuser l'ajout par MySQL : la levée le dit avec ses colonnes.
				if(array_key_exists('quotation_index_2', $indexes)) {
					throw new \Exception('quotation_index_2 existe déjà dans '.$base.' sur ('.implode(', ', $indexes['quotation_index_2']).')');
				}

				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`quotation` ADD INDEX `quotation_index_2` (`category`), ALGORITHM=INPLACE, LOCK=NONE');

			}

		}

	}

};
?>
