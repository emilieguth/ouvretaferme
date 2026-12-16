<?php
namespace series;
/**
 * Les routes des trois vues du plan de culture : `/series/view:doHide`, qui masque Récoltes ou Temps de travail pour le
 * seul membre qui le demande, et `/series/index:doUpdateColumns`, qui garde les réglages de chacune des deux sur son
 * membre. Séries ne se masque pas, la colonne clé de chaque vue ne se règle pas, et aucune route ne crée, ne renomme ni
 * ne supprime de vue.
 *
 * Décor : la ferme F1, son administratrice `decor.f1.admin@example.org`, `decor.f1.planning@example.org` qui planifie
 * sans administrer, `decor.f1.comptable@example.org` sans la production.
 * Isolation : la transaction du cas couvre la base commune et la base de la structure.
 *
 * Lancement : dev/test package=series file=ViewRoute
 */
class ViewRouteTest extends SeriesFixtureTest {

	const EMAIL_ADMIN = 'decor.f1.admin@example.org';
	const EMAIL_PLANNING = 'decor.f1.planning@example.org';
	const EMAIL_ACCOUNTANT = 'decor.f1.comptable@example.org';

	public function setUp(): void {

		parent::setUp();

		\structure\MemberLib::clearCache();

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\MemberLib::clearCache();

	}

	public function testHideForMemberOnly(): void {

		$this->assertEquals(\RedirectAction::class, $this->execute(self::EMAIL_PLANNING, 'doHide', ['display' => \structure\Member::HARVESTING, 'hide' => '1']));
		$this->assertEquals([\structure\Member::HARVESTING], $this->readMemberValue(self::EMAIL_PLANNING, 'viewSeriesHidden'), 'masquée pour lui');
		$this->assertEquals(NULL, $this->readMemberValue(self::EMAIL_ADMIN, 'viewSeriesHidden'), 'pas pour l\'administratrice');

		$this->assertFalse($this->execute(self::EMAIL_ACCOUNTANT, 'doHide', ['display' => \structure\Member::HARVESTING, 'hide' => '1']) === \RedirectAction::class, 'refusé sans la production');
		$this->assertEquals(NULL, $this->readMemberValue(self::EMAIL_ACCOUNTANT, 'viewSeriesHidden'));

		$this->assertEquals(\RedirectAction::class, $this->execute(self::EMAIL_PLANNING, 'doHide', ['display' => \structure\Member::HARVESTING, 'hide' => '0']));
		$this->assertEquals([], $this->readMemberValue(self::EMAIL_PLANNING, 'viewSeriesHidden'), 'affichée de nouveau');

	}

	public function testHideKeepsSeries(): void {

		$this->assertEquals(\RedirectAction::class, $this->execute(self::EMAIL_PLANNING, 'doHide', ['display' => \structure\Member::AREA, 'hide' => '1']));
		$this->assertFalse(in_array(\structure\Member::AREA, $this->readMemberValue(self::EMAIL_PLANNING, 'viewSeriesHidden') ?? []), 'Séries ne se masque pas');

	}

	public function testRemovedRoutes(): void {

		foreach(['doCreate', 'doUpdate', 'doUpdateSettings', 'doDelete', 'doRename'] as $action) {
			$this->assertFalse($this->execute(self::EMAIL_ADMIN, $action, ['display' => \structure\Member::HARVESTING, 'name' => 'Cueillettes']) === \ReloadAction::class, $action.' n\'existe plus');
		}

	}

	/**
	 * Les tâches chronophages, colonne clé de Temps de travail, ne se règlent pas : une valeur postée pour elles tombe,
	 * comme une colonne que le tableau ne connaît pas.
	 */
	public function testTableColumnsRoute(): void {

		$this->assertEquals(\VoidAction::class, $this->execute(self::EMAIL_PLANNING, 'doUpdateColumns', ['id' => (string)\structure\FixtureLib::F1, 'display' => \structure\Member::WORKING_TIME, 'columns' => 'worked,tasks,sales'], 'series/index'));

		$this->assertEquals([\structure\Member::WORKING_TIME => [\structure\Member::WORKED]], $this->readMemberValue(self::EMAIL_PLANNING, 'viewSeriesTables'), 'les réglages de Temps de travail, filtrés, pour lui seul');
		$this->assertEquals(NULL, $this->readMemberValue(self::EMAIL_ADMIN, 'viewSeriesTables'));

		$this->assertEquals(\VoidAction::class, $this->execute(self::EMAIL_PLANNING, 'doUpdateColumns', ['id' => (string)\structure\FixtureLib::F1, 'display' => \structure\Member::HARVESTING, 'columns' => 'soil,total'], 'series/index'));

		$this->assertEquals([
			\structure\Member::HARVESTING => [\structure\Member::TOTAL],
			\structure\Member::WORKING_TIME => [\structure\Member::WORKED],
		], $this->readMemberValue(self::EMAIL_PLANNING, 'viewSeriesTables'), 'Récoltes s\'ajoute sans toucher Temps de travail');
		$this->assertEquals([\structure\Member::SOIL, \structure\Member::LENGTH], $this->readMemberValue(self::EMAIL_PLANNING, 'viewSeriesColumns'), 'l\'assolement va au détail des séries, commun aux trois écrans, le linéaire de Séries reste');

		// Un réglage gardé avant que les tâches chronophages ne quittent le panneau ne bloque pas l'écriture suivante
		$eMember = \structure\Member::model()
			->select('id')
			->whereStructure($this->eStructure)
			->whereUser(\user\UserLib::getByEmail(self::EMAIL_PLANNING))
			->get();
		// Écrit sans build() : le cas éprouve justement une valeur que la validation de la propriété refuse aujourd'hui
		\structure\Member::model()->update($eMember, ['viewSeriesTables' => [\structure\Member::WORKING_TIME => [\structure\Member::WORKED, 'tasks']]]);

		$this->assertEquals(\VoidAction::class, $this->execute(self::EMAIL_PLANNING, 'doUpdateColumns', ['id' => (string)\structure\FixtureLib::F1, 'display' => \structure\Member::HARVESTING, 'columns' => 'area'], 'series/index'));
		$this->assertEquals([
			\structure\Member::HARVESTING => [\structure\Member::AREA],
			\structure\Member::WORKING_TIME => [\structure\Member::WORKED],
		], $this->readMemberValue(self::EMAIL_PLANNING, 'viewSeriesTables'), 'les tâches tombent, Récoltes s\'écrit');

	}

	private function readMemberValue(string $email, string $property): mixed {

		return \structure\Member::model()
			->select($property)
			->whereStructure($this->eStructure)
			->whereUser(\user\UserLib::getByEmail($email))
			->getValue($property);

	}

	/**
	 * La route jouée en POST comme par le navigateur, sous le compte `$email`, et la classe de ce qu'elle lève. Le modèle
	 * est `post()` de `SeriesColumnsRoute.t.php`.
	 */
	private function execute(string $email, string $action, array $post, string $page = 'series/view', int $structure = \structure\FixtureLib::F1, string $method = 'POST'): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail($email));
		\structure\MemberLib::clearCache();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$input = array_map(fn($value) => (string)$value, ($page === 'series/view' ? ['structure' => $structure] : []) + $post);
		[$_GET, $_POST] = ($method === 'POST') ? [[], $input] : [$input, []];
		$_REQUEST = $input;

		try {
			\Page::execute([[$page, $action, [], NULL]], new \stdClass());
		} catch(\Action $eAction) {
			return get_class($eAction);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$requestMethod->setValue(NULL, $methodBefore);
		}

		return 'aucune action';

	}

}
?>
