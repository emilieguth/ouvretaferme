<?php
return new class extends \data\UpgradeLib {

	public function check(): bool {

		foreach($this->getBases() as $base) {
			if(
				\data\SchemaLib::hasColumn($base, 'communicationDiscordAccess', 'role') === FALSE or
				$this->hasUniqueByRole($base) === FALSE
			) {
				return FALSE;
			}
		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Une ligne d'accès existante a été ouverte par le lien de la Communauté, seul rôle qui existait : elle prend ce rôle par le défaut, retiré aussitôt.
			if(\data\SchemaLib::hasColumn($base, 'communicationDiscordAccess', 'role') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.communicationDiscordAccess ADD COLUMN role ENUM(\'community\', \'accounting\') CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'community\' AFTER structure');
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.communicationDiscordAccess ALTER COLUMN role DROP DEFAULT');
			}

			// Retrait et pose dans le même ALTER : la table n'est jamais sans contrainte d'unicité entre les deux.
			if($this->hasUniqueByRole($base) === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.communicationDiscordAccess DROP INDEX communicationDiscordAccess_unique_0, ADD UNIQUE INDEX communicationDiscordAccess_unique_0 (user, role)');
			}

		}

	}

	private function hasUniqueByRole(string $base): bool {

		$database = \structure\Structure::model()->pdo();

		return $database->select('SHOW INDEX FROM '.$database->api->field($base).'.communicationDiscordAccess WHERE Key_name = \'communicationDiscordAccess_unique_0\' AND Column_name = \'role\'')->fetch() !== FALSE;

	}

};
?>
