<?php
namespace learning;

/**
 * Les niveaux du catalogue. Leur ordre est un sens, du plus simple au plus avancé : le catalogue
 * et ses filtres le suivent.
 */
class LevelLib extends LevelCrud {

	/**
	 * Le référentiel des niveaux, dans leur ordre, chacun avec les noms sous lesquels il a pu être
	 * semé avant le 2026-09-20. `ensureCatalog()` l'assure sur toute base.
	 */
	const CATALOG = [
		['Porteur de projet', []],
		['Découverte', []],
		['Intermédiaire', ['Pratique']],
		['Expert', ['Approfondissement']],
	];

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name'];
	}

	public static function getAll(): \Collection {

		return Level::model()
			->select(Level::getSelection())
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	public static function fillCourses(\Collection $cLevel): void {

		if($cLevel->empty()) {
			return;
		}

		$cCourseCount = Course::model()
			->select([
				'level',
				'courses' => new \Sql('COUNT(*)', 'int')
			])
			->whereLevel('IN', $cLevel)
			->group('level')
			->getCollection(index: 'level');

		foreach($cLevel as $eLevel) {
			$eLevel['courses'] = $cCourseCount[$eLevel['id']]['courses'] ?? 0;
		}

	}

	public static function create(Level $e): void {

		$e['position'] = Level::model()->count();

		parent::create($e);

	}

	public static function updatePositions(array $ids): void {

		$cLevel = Level::model()
			->select('id')
			->getCollection();

		$positions = array_flip(array_values($ids));

		if(
			count($ids) !== $cLevel->count() or
			count($positions) !== count($ids) or
			array_diff($ids, $cLevel->getIds()) !== []
		) {
			Level::fail('positionsIncomplete');
			return;
		}

		Level::model()->beginTransaction();

			foreach($cLevel as $eLevel) {

				$eLevel['position'] = $positions[$eLevel['id']];

				Level::model()
					->select('position')
					->update($eLevel);

			}

		Level::model()->commit();

	}

	/**
	 * Les formations du niveau passent à celui qui le reçoit, puis il disparaît.
	 */
	public static function merge(Level $e, Level $eLevelTarget): void {

		if($eLevelTarget->empty()) {
			Level::fail('mergeTargetMissing', wrapper: 'target');
			return;
		}

		if($e->is($eLevelTarget)) {
			Level::fail('mergeSelf', wrapper: 'target');
			return;
		}

		Level::model()->beginTransaction();

			$cCourse = Course::model()
				->select(['id'])
				->whereLevel($e)
				->getCollection();

			foreach($cCourse as $eCourse) {

				$eCourse['level'] = $eLevelTarget;

				CourseLib::update($eCourse, ['level']);

			}

			parent::delete($e);

			self::reorder();

		Level::model()->commit();

	}

	public static function delete(Level $e): void {

		// Le refus se pose avant la transaction : un `return` sous une transaction ouverte laisse le
		// compteur à 1 et le COMMIT ne part jamais.
		if(Course::model()->whereLevel($e)->exists()) {
			Level::fail('deleteUsed');
			return;
		}

		Level::model()->beginTransaction();

			parent::delete($e);

			self::reorder();

		Level::model()->commit();

	}

	/**
	 * Assure `CATALOG` sans en supposer l'état de départ, et rend une ligne par écriture, aucune
	 * quand tout est là. Pour chaque nom, dans l'ordre : le niveau existe déjà sous ce nom, ou sous
	 * l'un de ses anciens noms et il est renommé, ou il manque et il est créé. Les quatre prennent les
	 * places 0 à 3, et un niveau ajouté depuis l'administration garde sa ligne et passe après eux.
	 *
	 * Les places se réécrivent toutes, et pas seulement celle d'un niveau inséré : `create()` pose
	 * `position = Level::model()->count()`, donc il suppose des places contiguës à partir de zéro.
	 * Seule une place qui change s'écrit.
	 *
	 * Chaque nom passe par `build()`, comme depuis l'administration. Aucun DDL : la méthode se joue
	 * dans une transaction ouverte.
	 */
	public static function ensureCatalog(): array {

		$writes = [];

		Level::model()->beginTransaction();

			$cLevel = Level::model()
				->select(['id', 'name', 'position'])
				->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
				->getCollection(index: 'name');

			$assured = [];

			foreach(self::CATALOG as $position => [$name, $previousNames]) {

				[$eLevel, $previousName] = self::findInCatalog($cLevel, $name, $previousNames);

				if($eLevel->empty()) {

					$eLevel = new Level();

					$fw = new \FailWatch();

					$eLevel->build(['name'], ['name' => $name]);

					$fw->validate();

					// La place est celle du référentiel, que `self::create()` remplacerait par la
					// suivante.
					$eLevel['position'] = $position;

					parent::create($eLevel);

					$writes[] = 'créé : '.$name;

				} else if($previousName !== NULL) {

					$fw = new \FailWatch();

					$eLevel->build(['name'], ['name' => $name]);

					$fw->validate();

					self::update($eLevel, ['name']);

					$writes[] = 'renommé : '.$previousName.' → '.$name;

				}

				self::placeLevel($eLevel, $position, $writes);

				$assured[] = $eLevel['id'];

			}

			// Ce que l'équipe a ajouté depuis l'administration garde sa ligne, et passe derrière les
			// quatre : c'est la contiguïté des places que `create()` suppose.
			$position = count(self::CATALOG);

			foreach($cLevel as $eLevel) {

				if(in_array($eLevel['id'], $assured, TRUE) === FALSE) {
					self::placeLevel($eLevel, $position++, $writes);
				}

			}

		Level::model()->commit();

		return $writes;

	}

	/**
	 * Le niveau d'une entrée de `CATALOG`, sous son nom ou, à défaut, sous le premier de ses anciens
	 * noms que la base porte, à la lettre près. Rend le niveau, vide si aucun, et l'ancien nom qui l'a
	 * trouvé, `NULL` si c'est son nom.
	 */
	private static function findInCatalog(\Collection $cLevel, string $name, array $previousNames): array {

		if($cLevel->offsetExists($name)) {
			return [$cLevel[$name], NULL];
		}

		foreach($previousNames as $previousName) {

			if($cLevel->offsetExists($previousName)) {
				return [$cLevel[$previousName], $previousName];
			}

		}

		return [new Level(), NULL];

	}

	/** Pose la place du niveau, s'il ne l'a pas déjà, et l'inscrit au journal. */
	private static function placeLevel(Level $eLevel, int $position, array &$writes): void {

		if($eLevel['position'] === $position) {
			return;
		}

		$eLevel['position'] = $position;

		self::update($eLevel, ['position']);

		$writes[] = 'placé : '.$eLevel['name'].' en '.($position + 1);

	}

	/**
	 * Les positions renumérotées à partir de zéro, après un retrait. `create()` pose
	 * `position = Level::model()->count()` : un trou laissé au milieu ferait naître le niveau
	 * suivant à égalité de position avec un autre.
	 */
	public static function reorder(): void {

		$position = 0;

		foreach(self::getAll() as $eLevel) {

			Level::model()->update($eLevel, [
				'position' => $position++
			]);

		}

	}

}
?>
