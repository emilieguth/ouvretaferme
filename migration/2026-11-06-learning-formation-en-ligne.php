<?php
return new class extends \data\UpgradeLib {

	/*
	 * Aucune reprise : une formation sans lien garde NULL, et se lit comme avant. L'index sert la remise
	 * à vide du lien quand on supprime la formation en ligne (`CourseLib::delete()`).
	 */
	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(
				\data\SchemaLib::hasColumn($base, 'learningCourse', 'courseOnline') === FALSE or
				\data\SchemaLib::hasIndex($base, 'learningCourse', 'learningCourse_index_7') === FALSE
			) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'courseOnline') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningCourse ADD COLUMN courseOnline INT UNSIGNED NULL DEFAULT NULL AFTER enrollmentPaused, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasIndex($base, 'learningCourse', 'learningCourse_index_7') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningCourse ADD INDEX learningCourse_index_7 (courseOnline), ALGORITHM=INPLACE, LOCK=NONE');
			}

		}

	}

};
?>
