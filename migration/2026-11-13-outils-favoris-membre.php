<?php
return new class extends \data\UpgradeLib {

	/*
	 * La reprise s'écrit en SQL et non par le Lib du membre : elle se joue avant le code qui déclare la
	 * colonne, que le modèle de `structure\Member` ne connait donc pas encore. Les valeurs recopiées sont
	 * celles de l'enum `toolboxFavorite.tool`, que la base a déjà contrôlées.
	 *
	 * Elle n'écrit que sur un membre dont la colonne est encore nulle : un membre qui a épinglé ou retiré
	 * un outil avec le code du lot porte une liste, même vide, et garde la sienne.
	 */

	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewToolboxFavorites') === FALSE) {
				return FALSE;
			}

			if($this->getToolsLeft($base) !== []) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// Chaque membre existant part sans liste, ce que le menu lit comme aucun outil épinglé.
			if(\data\SchemaLib::hasColumn($base, 'structureMember', 'viewToolboxFavorites') === FALSE) {
				\data\SchemaLib::exec('ALTER TABLE '.$base.'.structureMember ADD COLUMN viewToolboxFavorites json DEFAULT NULL AFTER viewNoteLinked, ALGORITHM=INSTANT');
			}

			foreach($this->getToolsLeft($base) as $member => $tools) {
				\data\SchemaLib::exec('UPDATE '.$base.'.structureMember SET viewToolboxFavorites = \''.json_encode($tools).'\' WHERE id = '.$member.' AND viewToolboxFavorites IS NULL');
			}

		}

	}

	/**
	 * Les outils épinglés des membres que la reprise n'a pas encore servis, par id de membre, dans l'ordre
	 * où chacun les a épinglés. Vide une fois la table des favoris retirée.
	 *
	 * @return array<int, string[]>
	 */
	private function getToolsLeft(string $base): array {

		if(\data\SchemaLib::hasTable($base, 'toolboxFavorite') === FALSE) {
			return [];
		}

		$rows = \structure\Structure::model()->pdo()->select('
			SELECT m.id AS member, f.tool AS tool
			FROM '.$base.'.toolboxFavorite f
			JOIN '.$base.'.structureMember m ON m.user = f.user AND m.structure = f.structure
			WHERE m.viewToolboxFavorites IS NULL
			ORDER BY m.id, f.id
		');

		$tools = [];

		foreach($rows as $row) {
			$tools[(int)$row['member']][] = $row['tool'];
		}

		return $tools;

	}

};
?>
