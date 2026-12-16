<?php
namespace learning;

/**
 * Les thématiques du catalogue. Elles sont communes à toutes les formations, celles de l'équipe
 * comme celles des groupes.
 */
class ThemeLib extends ThemeCrud {

	/**
	 * Le référentiel des thématiques, dans son ordre : chacune avec ses anciens noms, son icône
	 * (`Theme::ICONS`), la section dont elle prend la couleur (`Theme::COLORS`) et ses
	 * sous-thématiques. `ensureCatalog()` l'assure sur toute base, celle de la production comme celle
	 * d'une installation tirée de la copie publique, que le décor des tests monte.
	 */
	const CATALOG = [
		['Production végétale', ['Production et maraîchage'], 'leaf', 'production', ['Maraichage', 'Arboriculture', 'Viticulture', 'Grandes cultures', 'Plantes aromatiques et médicinales', 'Horticulture et pépinière', 'Semences et plants']],
		['Production animale', [], 'egg', 'production', ['Bovins', 'Ovins et caprins', 'Porcins', 'Volailles', 'Apiculture', 'Santé et bien-être animal']],
		['Agronomie et environnement', [], 'tree', 'production', ['Sols et fertilité', 'Eau et irrigation', 'Biodiversité', 'Agriculture biologique', 'Changement climatique', 'Certiphyto']],
		['Transformation et qualité', [], 'award', 'commercialisation', ['Transformation végétale', 'Transformation animale', 'Hygiène et sécurité alimentaire', 'Labels et certifications']],
		['Vente et commercialisation', [], 'basket3', 'commercialisation', ['Vente directe', 'Paniers et AMAP', 'Marchés', 'Vente en ligne', 'Restauration collective']],
		['Comptabilité et gestion', [], 'piggy-bank', 'accounting', ['Comptabilité', 'Fiscalité', 'Gestion financière', 'Aides et subventions']],
		['Stratégie de la ferme', [], 'compass', 'settings', ['Diagnostic', 'Diversification', 'Projet collectif']],
		['Installation et transmission', ['Installation'], 'signpost-2', 'settings', ['Parcours à l\'installation', 'Foncier', 'Statuts juridiques', 'Transmission']],
		['Accueil et territoire', [], 'house-door', 'commercialisation', ['Accueil du public', 'Tourisme', 'Pédagogie', 'Agriculture de service']],
		['Emploi et collectifs', [], 'people', 'accounting', ['Ressources humaines', 'Travail en collectif', 'Communication']],
		['Santé et sécurité au travail', [], 'heart-pulse', 'accounting', ['Prévention des risques', 'Ergonomie', 'Équilibre et charge de travail']],
		['Logiciel Ouvretaferme', [], 'laptop', 'settings', ['Production', 'Commercialisation', 'Comptabilité']],
	];

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'icon', 'color'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name', 'icon', 'color'];
	}

	/**
	 * Chaque thématique porte ses sous-thématiques dans l'ordre (`cSubtheme`, indexées par leur id) :
	 * le formulaire d'une formation, le filtre du catalogue et l'API les lisent avec elle.
	 */
	public static function getAll(): \Collection {

		return Theme::model()
			->select(Theme::getSelection() + [
				'cSubtheme' => Subtheme::model()
					->select(['id', 'name', 'theme', 'position'])
					->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
					->delegateCollection('theme', index: 'id')
			])
			->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Pose sur chaque thématique le nombre de formations qui la portent (`courses`), toutes
	 * formations confondues : c'est ce que la fusion et la suppression déplaceraient.
	 */
	public static function fillCourses(\Collection $cTheme): void {

		if($cTheme->empty()) {
			return;
		}

		$cCourseCount = Course::model()
			->select([
				'theme',
				'courses' => new \Sql('COUNT(*)', 'int')
			])
			->whereTheme('IN', $cTheme)
			->group('theme')
			->getCollection(index: 'theme');

		foreach($cTheme as $eTheme) {
			$eTheme['courses'] = $cCourseCount[$eTheme['id']]['courses'] ?? 0;
		}

	}

	public static function create(Theme $e): void {

		$e['position'] = Theme::model()->count();

		parent::create($e);

	}

	public static function updatePositions(array $ids): void {

		$cTheme = Theme::model()
			->select('id')
			->getCollection();

		$positions = array_flip(array_values($ids));

		if(
			count($ids) !== $cTheme->count() or
			count($positions) !== count($ids) or
			array_diff($ids, $cTheme->getIds()) !== []
		) {
			Theme::fail('positionsIncomplete');
			return;
		}

		Theme::model()->beginTransaction();

			foreach($cTheme as $eTheme) {

				$eTheme['position'] = $positions[$eTheme['id']];

				Theme::model()
					->select('position')
					->update($eTheme);

			}

		Theme::model()->commit();

	}

	/**
	 * Les formations de la thématique passent à celle qui la reçoit, puis elle disparaît avec ses
	 * sous-thématiques. Les formations déplacées perdent la leur, qui n'appartient pas à la
	 * thématique qui les reçoit (`CourseLib::update()`).
	 */
	public static function merge(Theme $e, Theme $eThemeTarget): void {

		if($eThemeTarget->empty()) {
			Theme::fail('mergeTargetMissing', wrapper: 'target');
			return;
		}

		if($e->is($eThemeTarget)) {
			Theme::fail('mergeSelf', wrapper: 'target');
			return;
		}

		Theme::model()->beginTransaction();

			$cCourse = Course::model()
				->select(['id'])
				->whereTheme($e)
				->getCollection();

			foreach($cCourse as $eCourse) {

				$eCourse['theme'] = $eThemeTarget;

				CourseLib::update($eCourse, ['theme']);

			}

			SubthemeLib::deleteByTheme($e);

			parent::delete($e);

			self::reorder();

		Theme::model()->commit();

	}

	/**
	 * Une thématique qui porte encore des formations ne se supprime pas : elle se fusionne. Ses
	 * sous-thématiques partent avec elle, aucune formation ne pouvant les porter.
	 */
	public static function delete(Theme $e): void {

		// Le refus se pose avant la transaction : un `return` sous une transaction ouverte laisse le
		// compteur à 1 et le COMMIT ne part jamais.
		if(Course::model()->whereTheme($e)->exists()) {
			Theme::fail('deleteUsed');
			return;
		}

		Theme::model()->beginTransaction();

			SubthemeLib::deleteByTheme($e);

			parent::delete($e);

			self::reorder();

		Theme::model()->commit();

	}

	/**
	 * Assure `CATALOG` sans rien écraser, et rend une ligne par écriture, aucune quand tout est là.
	 *
	 * Pour chaque thématique, dans l'ordre : elle existe déjà sous ce nom, ou sous un de ses anciens
	 * noms et elle est renommée, ou elle manque et elle est créée. Une thématique existante garde son
	 * icône et sa couleur. Pour chaque sous-thématique : elle existe déjà dans sa thématique, ou
	 * `SubthemeLib::create()` la crée à la suite des autres.
	 *
	 * Une thématique et une sous-thématique se reconnaissent à leur nom, sans égard à la casse, et une
	 * thématique aussi à la liste fermée de ses anciens noms. L'icône ne peut pas servir de repère :
	 * deux thématiques peuvent porter la même. Conséquence assumée : une thématique renommée depuis
	 * l'administration n'est plus reconnue et revient en double.
	 *
	 * Les places ne se reposent qu'au passage qui crée au moins une thématique : les douze prennent
	 * celles du référentiel, de zéro, et celles que l'équipe a ajoutées passent derrière, dans leur
	 * ordre. Rejouée, la méthode ne touche aucune place, ce qui respecte un ordre retouché depuis
	 * l'administration.
	 *
	 * Chaque nom passe par `build()`, comme depuis l'administration. Aucun DDL : la méthode se joue
	 * dans une transaction ouverte, celle d'un test comme celle du décor.
	 */
	public static function ensureCatalog(): array {

		$writes = [];

		Theme::model()->beginTransaction();

			$cTheme = Theme::model()
				->select(['id', 'name', 'position'])
				->sort(['position' => SORT_ASC, 'id' => SORT_ASC])
				->getCollection();

			$cThemeByName = self::indexByName($cTheme);

			$cThemeAssured = new \Collection();
			$subthemesCatalog = [];
			$created = 0;

			foreach(self::CATALOG as $position => [$name, $previousNames, $icon, $section, $subthemes]) {

				[$eTheme, $previousName] = self::findInCatalog($cThemeByName, $name, $previousNames);

				if($eTheme->empty()) {

					$eTheme = new Theme();

					$fw = new \FailWatch();

					$eTheme->build(['name', 'icon', 'color'], [
						'name' => $name,
						'icon' => $icon,
						'color' => Theme::COLORS[$section],
					]);

					$fw->validate();

					// La place est celle du référentiel, que `self::create()` remplacerait par la
					// suivante.
					$eTheme['position'] = $position;

					parent::create($eTheme);

					$created++;

					$writes[] = 'créée : '.$name;

				} else if($previousName !== NULL) {

					// Le nom d'avant est celui que la base porte, dans sa casse : c'est celui que
					// le journal cite.
					$nameBefore = $eTheme['name'];

					$fw = new \FailWatch();

					$eTheme->build(['name'], ['name' => $name]);

					$fw->validate();

					self::update($eTheme, ['name']);

					$writes[] = 'renommée : '.$nameBefore.' → '.$name;

				}

				$cThemeAssured[$eTheme['id']] = $eTheme;
				$subthemesCatalog[$eTheme['id']] = $subthemes;

			}

			if($created > 0) {

				$position = 0;

				foreach($cThemeAssured as $eTheme) {
					self::placeTheme($eTheme, $position++, $writes);
				}

				// Ce que l'équipe a ajouté depuis l'administration garde sa ligne, et passe derrière
				// les douze : c'est la contiguïté des places que `create()` suppose.
				foreach($cTheme as $eTheme) {

					if($cThemeAssured->offsetExists($eTheme['id']) === FALSE) {
						self::placeTheme($eTheme, $position++, $writes);
					}

				}

			}

			$subthemesExisting = self::getSubthemeNames($cThemeAssured);

			foreach($cThemeAssured as $eTheme) {

				foreach($subthemesCatalog[$eTheme['id']] as $name) {

					if(in_array(mb_strtolower($name), $subthemesExisting[$eTheme['id']], TRUE)) {
						continue;
					}

					// La thématique vient d'être lue ou écrite : seul le nom se construit.
					// `SubthemeLib::create()` pose la place qui suit celles de la thématique.
					$eSubtheme = new Subtheme(['theme' => $eTheme]);

					$fw = new \FailWatch();

					$eSubtheme->build(['name'], ['name' => $name]);

					$fw->validate();

					SubthemeLib::create($eSubtheme);

					$writes[] = 'sous-thématique créée : '.$eTheme['name'].' / '.$name;

				}

			}

		Theme::model()->commit();

		return $writes;

	}

	/** Pose la place de la thématique, si elle ne l'a pas déjà, et l'inscrit au journal. */
	private static function placeTheme(Theme $eTheme, int $position, array &$writes): void {

		if($eTheme['position'] === $position) {
			return;
		}

		$eTheme['position'] = $position;

		self::update($eTheme, ['position']);

		$writes[] = 'placée : '.$eTheme['name'].' en '.($position + 1);

	}

	/** Les thématiques sous leur nom en minuscules, la clé sous laquelle `CATALOG` les cherche. */
	private static function indexByName(\Collection $cTheme): \Collection {

		$cThemeByName = new \Collection();

		foreach($cTheme as $eTheme) {
			$cThemeByName[mb_strtolower($eTheme['name'])] = $eTheme;
		}

		return $cThemeByName;

	}

	/**
	 * La thématique d'une entrée de `CATALOG`, sous son nom ou, à défaut, sous le premier de ses
	 * anciens noms que la base porte, sans égard à la casse. Rend la thématique, vide si aucune, et
	 * l'ancien nom qui l'a trouvée, `NULL` si c'est son nom.
	 */
	private static function findInCatalog(\Collection $cThemeByName, string $name, array $previousNames): array {

		if($cThemeByName->offsetExists(mb_strtolower($name))) {
			return [$cThemeByName[mb_strtolower($name)], NULL];
		}

		foreach($previousNames as $previousName) {

			if($cThemeByName->offsetExists(mb_strtolower($previousName))) {
				return [$cThemeByName[mb_strtolower($previousName)], $previousName];
			}

		}

		return [new Theme(), NULL];

	}

	/** Les noms en minuscules des sous-thématiques de chaque thématique, sous son id. */
	private static function getSubthemeNames(\Collection $cTheme): array {

		$names = array_fill_keys($cTheme->getIds(), []);

		if($cTheme->empty()) {
			return $names;
		}

		$cSubtheme = Subtheme::model()
			->select(['theme', 'name'])
			->whereTheme('IN', $cTheme)
			->getCollection();

		foreach($cSubtheme as $eSubtheme) {
			$names[$eSubtheme['theme']['id']][] = mb_strtolower($eSubtheme['name']);
		}

		return $names;

	}

	/**
	 * Les positions renumérotées à partir de zéro, après un retrait. `create()` pose
	 * `position = Theme::model()->count()` : un trou laissé au milieu ferait naître la thématique
	 * suivante à égalité de position avec une autre.
	 */
	public static function reorder(): void {

		$position = 0;

		foreach(self::getAll() as $eTheme) {

			Theme::model()->update($eTheme, [
				'position' => $position++
			]);

		}

	}

}
?>
