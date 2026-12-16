<?php
namespace aggregate;

/**
 * Reconstruit chaque nuit la table des plantations de la communauté, la semaine en cours et la précédente, depuis les
 * interventions de mise en place cochées faites dans la base de chaque ferme.
 *
 * Même bascule que CultivationProjectionLib : la nouvelle version s'écrit hors ligne et ne prend la place de
 * l'ancienne qu'une fois complète, dans une transaction, si bien que la carte ne sert jamais une table à moitié faite.
 */
class PlantingProjectionLib {

	public const ACTIONS = [ACTION_PLANTATION, ACTION_SEMIS_DIRECT, ACTION_SEMIS_PEPINIERE];

	public static function project(): int {

		// Reliquat d'un passage interrompu, que personne n'a jamais servi.
		PlantingLib::deleteOffline();

		$weeks = self::getWeeks();

		$cPlanting = new \Collection();

		foreach(self::read(self::getStructures(), fn(\structure\Structure $eStructure) => self::getByStructure($eStructure, $weeks)) as $rows) {
			foreach($rows as $row) {
				$cPlanting[] = new Planting($row + ['online' => FALSE]);
			}
		}

		PlantingLib::createOffline($cPlanting);

		Planting::model()->beginTransaction();

			PlantingLib::deleteOnline();
			PlantingLib::publish();

		Planting::model()->commit();

		return $cPlanting->count();

	}

	/**
	 * Les deux semaines gardées : celle du jour et la précédente, que la carte montre le lundi.
	 */
	public static function getWeeks(): array {

		return [toWeek(\Clock::shift('-7 days')), \Clock::week()];

	}

	/**
	 * Les fermes des deux cartes, plantations et récoltes, lues par une seule sélection : actives, installées,
	 * consentantes (`StructureLib::getConsenting()`), créées il y a `PlantingSetting::FARM_DAYS` jours au moins, et
	 * situées dans un département d'une région ouverte. Chacune porte son département, `department`.
	 */
	public static function getStructures(): \Collection {

		$cStructureConsenting = \structure\StructureLib::getConsenting();

		if($cStructureConsenting->empty()) {
			return new \Collection();
		}

		$cStructure = \structure\Structure::model()
			->select(['id'])
			->whereId('IN', $cStructureConsenting)
			->where('createdAt', '<=', PlantingSetting::getFarmCreatedBefore())
			->getCollection(index: 'id');

		if($cStructure->empty()) {
			return new \Collection();
		}

		$departments = array_merge(...array_values(PlantingSetting::getDepartmentsByRegion()));

		$cSystem = \structure\System::model()
			->select(['structure', 'placeDepartment'])
			->whereStructure('IN', $cStructure)
			->wherePlaceDepartment('IN', $departments)
			->getCollection();

		$cStructureSituated = new \Collection();

		foreach($cSystem as $eSystem) {

			$eStructure = $cStructure[$eSystem['structure']['id']];
			$eStructure['department'] = $eSystem['placeDepartment'];

			$cStructureSituated[$eStructure['id']] = $eStructure;

		}

		return $cStructureSituated;

	}

	/**
	 * Lit chaque base de ferme par `$callback`, et dépose le département de la ferme sur chaque ligne rendue. Une base
	 * qui ne se lit pas, en retard sur une migration, n'arrête pas les autres : ses lignes manquent jusqu'à la nuit
	 * suivante.
	 */
	public static function read(\Collection $cStructure, \Closure $callback): array {

		if($cStructure->empty()) {
			return [];
		}

		// La dev n'a la base que d'une partie des structures.
		$cStructureReadable = $cStructure->find(fn(\structure\Structure $eStructure) => \data\SchemaLib::hasDatabase(\structure\StructureSetting::getDatabaseName($eStructure)));

		return \structure\StructureLib::runByStructures($cStructureReadable, function(\structure\Structure $eStructure) use($callback) {

			try {

				return array_map(fn(array $row) => $row + [
					'structure' => $eStructure,
					'department' => $eStructure['department']
				], $callback($eStructure));

			} catch(\Throwable $e) {

				trigger_error('Carte non lue pour la structure #'.$eStructure['id'].' : '.$e->getMessage(), E_USER_WARNING);

				return [];

			}

		});

	}

	/**
	 * La seule définition d'une plantation de la semaine : une intervention de plantation, de semis direct ou de semis
	 * en pépinière cochée faite, sur une espèce rattachée au référentiel, datée de son jour (`doneDate`), sinon du
	 * dimanche de sa semaine (`doneWeek`), jamais avant. Une ligne par espèce et par jour, `[['plant', 'date', 'week']]`,
	 * lue dans la base de la ferme, à laquelle la page qui l'appelle doit être connectée.
	 */
	public static function getByStructure(\structure\Structure $eStructure, array $weeks): array {

		$cAction = \work\ActionLib::getByStructure($eStructure, fqn: self::ACTIONS);

		if($cAction->empty()) {
			return [];
		}

		$cTask = \series\Task::model()
			->select(['plant', 'doneWeek', 'doneDate'])
			->whereStructure($eStructure)
			->whereStatus(\series\Task::DONE)
			->whereDoneWeek('IN', $weeks)
			->whereAction('IN', $cAction)
			->wherePlant('!=', NULL)
			->getCollection();

		return self::getRows($eStructure, $cTask, fn(\series\Task $eTask) => $eTask['doneDate'] ?? week_date_day($eTask['doneWeek'], 7), $weeks);

	}

	/**
	 * Une ligne par espèce de référence et par jour, depuis des lignes de la base de la ferme qui portent `plant`
	 * (`plant\Plant`) ; `$date` dit le jour de chacune. Une plante de la ferme sans référence n'entre pas.
	 */
	public static function getRows(\structure\Structure $eStructure, \Collection $cSource, \Closure $date, array $weeks): array {

		if($cSource->empty()) {
			return [];
		}

		$cPlant = \plant\Plant::model()
			->select(['id', 'reference'])
			->whereStructure($eStructure)
			->whereId('IN', $cSource->getColumnCollection('plant')->getIds())
			->whereReference('!=', NULL)
			->getCollection(index: 'id');

		$rows = [];

		foreach($cSource as $eSource) {

			$plant = $eSource['plant']['id'];

			if($cPlant->offsetExists($plant) === FALSE) {
				continue;
			}

			$day = $date($eSource);
			$week = toWeek($day);

			// Une date saisie hors de la semaine cochée ne déplace pas la ligne dans une semaine qui n'est pas lue.
			if(in_array($week, $weeks, TRUE) === FALSE) {
				continue;
			}

			$reference = $cPlant[$plant]['reference']['id'];

			$rows[$reference.' '.$day] = [
				'plant' => new \reference\Plant(['id' => $reference]),
				'date' => $day,
				'week' => $week
			];

		}

		return array_values($rows);

	}

}
?>
