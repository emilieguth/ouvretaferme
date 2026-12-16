<?php
return new class extends \data\UpgradeLib {

	/*
	 * Le diagnostic de positionnement d'un réseau : la table qui garde chaque diagnostic
	 * (`learningDiagnostic`), la formation que chaque niveau recommande (`learningCourse.diagnostic`),
	 * le diagnostic attaché à l'inscription (`learningDateEnrollment.diagnostic`), et le réglage qui
	 * réserve l'inscription aux comptes (`structureCommunity.learningAccount`). Les colonnes s'ajoutent
	 * vides ou fausses : rien ne change pour un réseau tant qu'aucune formation ne porte de niveau.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'learningDiagnostic') === FALSE or
				\data\SchemaLib::hasColumn($base, 'learningCourse', 'diagnostic') === FALSE or
				\data\SchemaLib::hasColumn($base, 'learningDateEnrollment', 'diagnostic') === FALSE or
				\data\SchemaLib::hasColumn($base, 'structureCommunity', 'learningAccount') === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'learningCourse', 'diagnostic') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningCourse ADD COLUMN diagnostic ENUM(\'level-1\', \'level-2\') CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL AFTER level, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'learningDateEnrollment', 'diagnostic') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.learningDateEnrollment ADD COLUMN diagnostic INT UNSIGNED NULL DEFAULT NULL AFTER trainee, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasColumn($base, 'structureCommunity', 'learningAccount') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureCommunity ADD COLUMN learningAccount TINYINT(1) NOT NULL DEFAULT 0 AFTER learningConfirm, ALGORITHM=INSTANT');
			}

			if(\data\SchemaLib::hasTable($base, 'learningDiagnostic')) {
				continue;
			}

			// `init()` crée la table dans la base de son modèle, toujours la base commune : la
			// redirection la fait créer dans chacune des bases de `getBases()`, démonstration comprise.
			$redirected = \ModuleModel::getRedirectedModules();
			\ModuleModel::redirectModules(['learning\\Diagnostic' => $base] + $redirected);

			try {
				new \ModuleAdministration('learning\\Diagnostic')->init();
			} finally {
				\ModuleModel::redirectModules($redirected);
			}

		}

	}

};
?>
