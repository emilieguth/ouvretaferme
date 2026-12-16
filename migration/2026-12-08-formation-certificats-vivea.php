<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le mail de clôture d'une date de formation financée par VIVEA : le lien du replay, saisi dans son panneau
	 * (`learningDate.replayUrl`), et le PDF des certificats de réalisation reçu de VIVEA, gardé tel que déposé
	 * jusqu'à l'envoi (`certificateHash`, `certificateName`, `certificateUploadedAt`). Chaque page du PDF, celle
	 * d'un stagiaire, devient une ligne de la table neuve `learningDateCertificate`, et le dernier envoi se pose
	 * sur la place (`learningDateEnrollment.closingMailedAt`). Les fichiers se rangent sous un type de média neuf,
	 * `learning-date-certificate`, ajouté en fin de liste de `media.type`, ce que MySQL fait sans recopier la table.
	 *
	 * Les colonnes neuves sont nulles : aucune date n'a de replay ni de certificat au déploiement.
	 */

	private const MEDIA_TYPE = 'learning-date-certificate';

	private const COLUMNS = [
		'learningDate' => [
			'replayUrl' => 'text CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL',
			'certificateHash' => 'char(20) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL',
			'certificateName' => 'varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL',
			'certificateUploadedAt' => 'datetime DEFAULT NULL',
		],
		'learningDateEnrollment' => [
			'closingMailedAt' => 'datetime DEFAULT NULL',
		],
	];

	public function check(): bool {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as $table => $columns) {

				foreach(array_keys($columns) as $column) {

					if(\data\SchemaLib::hasColumn($base, $table, $column) === FALSE) {
						return FALSE;
					}

				}

			}

			if(
				str_contains(\data\SchemaLib::getColumnType($base, 'media', 'type'), "'".self::MEDIA_TYPE."'") === FALSE or
				\data\SchemaLib::hasTable($base, 'learningDateCertificate') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			foreach(self::COLUMNS as $table => $columns) {

				foreach($columns as $column => $definition) {

					if(\data\SchemaLib::hasColumn($base, $table, $column) === FALSE) {
						\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`'.$table.'` ADD COLUMN `'.$column.'` '.$definition.', ALGORITHM=INSTANT');
					}

				}

			}

			// La liste se lit en base plutôt que dans `MediaSetting::$images` : un MODIFY qui omettrait une valeur déjà en
			// base la retirerait, et l'ajout en fin de liste reste instantané.
			$type = \data\SchemaLib::getColumnType($base, 'media', 'type');

			if(str_contains($type, "'".self::MEDIA_TYPE."'") === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`media` MODIFY COLUMN type '.substr($type, 0, -1).",'".self::MEDIA_TYPE."') CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL, ALGORITHM=INSTANT");
			}

			if(\data\SchemaLib::hasTable($base, 'learningDateCertificate') === FALSE) {

				// `init()` vise la base de son modèle, toujours la base commune : la redirection le fait porter sur
				// chacune des bases de `getBases()`.
				$redirected = \ModuleModel::getRedirectedModules();
				\ModuleModel::redirectModules(['learning\\DateCertificate' => $base] + $redirected);

				try {
					new \ModuleAdministration('learning\\DateCertificate')->init();
				} finally {
					\ModuleModel::redirectModules($redirected);
				}

			}

		}

	}

};
?>
