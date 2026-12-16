<?php
return new class extends \data\UpgradeLib {

	// Le calendrier type des paniers, figé dans `internal/aggregate/lib/calendarData.php`, que la production a reçu
	// par un script de `page/configure/` et qu'une installation tirée de la copie publique ne reçoit pas : le
	// script n'est pas publié, et rien d'autre ne sème la table. Le contrôle compte les lignes au lieu de lire le
	// schéma, la table arrivant créée et vide avec l'archive. Aucune colonne n'est lue : un script plus récent peut
	// en changer sans gêner celui-ci.
	public function check(): bool {

		foreach($this->getBases() as $base) {

			if(
				\data\SchemaLib::hasTable($base, 'aggregateCalendar') === FALSE or
				\data\SchemaLib::countRows($base, 'aggregateCalendar') === 0
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	public function run(): void {

		foreach($this->getBases() as $base) {

			// `init()` et `seed()` visent la base de leur modèle, toujours la base commune : la redirection les fait
			// porter sur chacune des bases de `getBases()`.
			$redirected = \ModuleModel::getRedirectedModules();
			\ModuleModel::redirectModules(['aggregate\\Calendar' => $base] + $redirected);

			try {

				if(\data\SchemaLib::hasTable($base, 'aggregateCalendar') === FALSE) {
					new \ModuleAdministration('aggregate\\Calendar')->init();
				}

				// Une table qui porte des lignes a été semée ou projetée : `seed()` la réécrirait en entier.
				if(\data\SchemaLib::countRows($base, 'aggregateCalendar') > 0) {
					continue;
				}

				$counts = \aggregate\CalendarLib::seed(\aggregate\CalendarLib::getFrozen());

				if($counts['missing'] !== []) {
					throw new \Exception('Calendrier type non écrit, espèces absentes du référentiel partagé : '.implode(', ', $counts['missing']));
				}

			} finally {
				\ModuleModel::redirectModules($redirected);
			}

		}

	}

};
?>
