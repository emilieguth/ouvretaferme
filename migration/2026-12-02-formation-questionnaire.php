<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le questionnaire de satisfaction d'une date de formation. Ses questions sont des `EnrollmentQuestion` d'un
	 * second usage (`kind`), dont deux types n'existent que là : les valeurs `long` et `scale` s'ajoutent en fin
	 * de liste de `type`, ce que MySQL fait sans recopier la table. Les colonnes neuves sont nulles ou portent
	 * leur défaut, et les lignes existantes restent des questions d'inscription.
	 *
	 * Les trois tables neuves portent la copie envoyée (`SurveyQuestion`) et les réponses, sans personne ni heure
	 * (`SurveyResponse`, `SurveyAnswer`).
	 */

	private const COLUMNS = [
		'structureCommunity' => [
			'learningSurveyIntro' => 'text CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL',
		],
		'learningDate' => [
			'surveyMailedAt' => 'datetime DEFAULT NULL',
			'surveyIntro' => 'text CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL',
		],
		'learningDateEnrollment' => [
			'surveyMailedAt' => 'datetime DEFAULT NULL',
			'surveyAnswered' => 'tinyint(1) NOT NULL DEFAULT 0',
		],
		'learningEnrollmentQuestion' => [
			'kind' => 'enum(\'enrollment\',\'survey\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'enrollment\'',
			'replaces' => 'int unsigned DEFAULT NULL',
			'scaleLow' => 'varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL',
			'scaleHigh' => 'varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL',
			'other' => 'tinyint(1) NOT NULL DEFAULT 0',
			'summary' => 'enum(\'satisfaction\',\'recommendation\') CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL',
		],
	];

	// Les tables neuves, dans l'ordre du `.yml` : aucune ne porte de contrainte vers une autre.
	private const MODULES = [
		'learning\\SurveyAnswer' => 'learningSurveyAnswer',
		'learning\\SurveyQuestion' => 'learningSurveyQuestion',
		'learning\\SurveyResponse' => 'learningSurveyResponse',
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
				str_contains(\data\SchemaLib::getColumnType($base, 'learningEnrollmentQuestion', 'type'), "'scale'") === FALSE or
				$this->hasReplacesIndex($base) === FALSE
			) {
				return FALSE;
			}

			foreach(self::MODULES as $table) {

				if(\data\SchemaLib::hasTable($base, $table) === FALSE) {
					return FALSE;
				}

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

			if(str_contains(\data\SchemaLib::getColumnType($base, 'learningEnrollmentQuestion', 'type'), "'scale'") === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`learningEnrollmentQuestion` MODIFY COLUMN type enum(\'text\',\'date\',\'single\',\'multiple\',\'yes-no\',\'check\',\'long\',\'scale\') NOT NULL, ALGORITHM=INSTANT');
			}

			if($this->hasReplacesIndex($base) === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE `'.$base.'`.`learningEnrollmentQuestion` ADD INDEX `learningEnrollmentQuestion_index_2` (`replaces`), ALGORITHM=INPLACE, LOCK=NONE');
			}

			// `init()` vise la base de son modèle, toujours la base commune : la redirection le fait porter sur
			// chacune des bases de `getBases()`.
			$redirected = \ModuleModel::getRedirectedModules();
			\ModuleModel::redirectModules(array_fill_keys(array_keys(self::MODULES), $base) + $redirected);

			try {

				foreach(self::MODULES as $module => $table) {

					if(\data\SchemaLib::hasTable($base, $table) === FALSE) {
						new \ModuleAdministration($module)->init();
					}

				}

			} finally {
				\ModuleModel::redirectModules($redirected);
			}

		}

	}

	// L'index se reconnait à ses colonnes : son nom dépend de l'histoire de chaque base.
	private function hasReplacesIndex(string $base): bool {
		return in_array(['replaces'], \data\SchemaLib::getIndexes($base, 'learningEnrollmentQuestion'), TRUE);
	}

};
?>
