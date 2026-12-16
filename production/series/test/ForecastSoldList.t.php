<?php
namespace series;

/**
 * Le tableau par espèce du Réalisé trié sans quitter la page (`series/forecastSold:list`) : il se lit sous le droit de
 * l'écran, ne retient que les colonnes qu'un intitulé trie, et ne change pas la saison de l'écran, que la page entière
 * retient pour le membre.
 *
 * Les routes se jouent sur la structure du décor (F1), dans la transaction du test.
 *
 * Lancement : dev/test package=series file=ForecastSoldList
 */
class ForecastSoldListTest extends SeriesFixtureTest {

	public function testList(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$action = $this->run(['season' => $this->getSeason(), 'sort' => 'sold-'], $this->getMember());

		if($this->assertTrue($action instanceof \ViewAction, 'le gérant lit le tableau trié')) {

			$data = $this->getData($action);

			$this->assertEquals('sold-', $data->search->getSort(), 'le tri demandé est retenu');
			$this->assertEquals([\plant\ForecastSoldLib::GOAL, \plant\ForecastSoldLib::WITHOUT], array_keys($data->sold['groups']), 'les deux groupes, dans leur ordre');

		}

		foreach([
			'un tri inconnu' => 'prices',
			'un tri posté en tableau' => ['sold'],
			'un tri absent' => NULL,
		] as $who => $sort) {

			$action = $this->run(['season' => $this->getSeason(), 'sort' => $sort], $this->getMember());

			if($this->assertTrue($action instanceof \ViewAction, $who.' rend le tableau')) {
				$this->assertEquals(NULL, $this->getData($action)->search->getSort(), $who.' rend l\'ordre de l\'écran, sans tri');
			}

		}

		foreach([
			'une saison hors de la structure' => 1800,
			'une saison absente' => NULL,
		] as $who => $season) {

			$action = $this->run(['season' => $season], $this->getMember());
			$this->assertTrue($action instanceof \NotExistsAction, $who.' n\'existe pas');

		}

		foreach([
			'sans compte' => new \user\User(),
			'le gérant d\'une autre structure' => $this->getUser('decor.f2.admin@example.org'),
			'un membre qui analyse la production sans analyser les ventes' => $this->getUser('decor.f1.observateur@example.org'),
		] as $who => $eUser) {

			$action = $this->run(['season' => $this->getSeason(), 'sort' => 'sold'], $eUser);
			$this->assertFalse($action instanceof \ViewAction, $who.', le tableau ne se lit pas');

		}

	}

	/** La page entière retient la saison affichée pour le membre ; le tableau trié d'une autre saison ne la change pas. */
	public function testSeasonUnchanged(): void {

		if($this->requireMember() === FALSE) {
			return;
		}

		$eConfiguration = $this->eStructure->conf(\map\Configuration::class);
		$viewSeason = fn() => \structure\Member::model()
			->select(['viewSeason'])
			->whereStructure($this->eStructure)
			->whereUser($this->getMember())
			->get()['viewSeason'];

		$before = $viewSeason();
		$season = ($before === $eConfiguration['seasonFirst']) ? $eConfiguration['seasonLast'] : $eConfiguration['seasonFirst'];

		if($this->assertTrue($season !== $before, 'la structure a une autre saison que celle de l\'écran') === FALSE) {
			return;
		}

		$action = $this->run(['season' => $season, 'sort' => 'plant'], $this->getMember());

		$this->assertTrue($action instanceof \ViewAction, 'le tableau d\'une autre saison se lit');
		$this->assertEquals($before, $viewSeason(), 'la saison de l\'écran ne change pas');

	}

	private function getUser(string $email): \user\User {

		return $this->once('user-'.$email, fn() => \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get());

	}

	private function getData(\Action $action): \stdClass {

		return new \ReflectionProperty($action, 'data')->getValue($action);

	}

	private function run(array $input, \user\User $eUser): \Action {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodBefore = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		[$getBefore, $requestBefore] = [$_GET, $_REQUEST];

		$_GET = $_REQUEST = ['id' => (string)$this->eStructure['id']] + $input;

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		try {
			\Page::execute([['series/forecastSold', 'list', [], NULL]], $data);
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_REQUEST] = [$getBefore, $requestBefore];
			$requestMethod->setValue(NULL, $requestMethodBefore);
			\user\ConnectionLib::setOnline($this->getMember());
			\structure\MemberLib::clearCache();
			\dev\ErrorPhpLib::resetHiddenParameters();
		}

		throw new \Exception('series/forecastSold:list n\'a levé aucune action');

	}

}
?>
