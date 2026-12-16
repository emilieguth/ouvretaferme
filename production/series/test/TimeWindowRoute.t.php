<?php
namespace series;

/**
 * Les routes qui gardent la taille de la fenêtre de temps, celle du plan de culture
 * (`/structure/member:doUpdateSeriesMonths`, seriesPlan.js) et celle de l'assolement
 * (`/structure/member:doUpdateSoilMonths`, soilWindow.js) : chacune écrit son nombre de mois sur l'adhésion de la personne
 * connectée, sans toucher à l'autre, et ne rend rien à redessiner. Une personne n'écrit pas sur l'adhésion d'une autre, et
 * une taille hors de trois à trente-six mois est refusée. La fenêtre de l'assolement s'ouvre sur la taille gardée
 * (`PlaceUi::getSoilWindow()`).
 *
 * Décor : `decor.f1.admin@example.org` et `decor.f1.planning@example.org`, deux membres de la ferme F1.
 * Isolation : la transaction de `\dev\TransactionTest`, annulée après chaque méthode, couvre les adhésions.
 *
 * Lancement : dev/test package=series file=TimeWindowRoute
 */
class TimeWindowRouteTest extends \dev\TransactionTest {

	const EMAIL_MEMBER = 'decor.f1.admin@example.org';
	const EMAIL_OTHER = 'decor.f1.planning@example.org';

	const ROUTES = [
		'viewSeriesMonths' => 'doUpdateSeriesMonths',
		'viewSoilMonths' => 'doUpdateSoilMonths',
	];

	private \user\User $eUserInitial;

	protected function getTransactionModel(): \ModuleModel {
		return \structure\Member::model();
	}

	public function init(): void {
		$this->eUserInitial = \user\ConnectionLib::getOnline();
	}

	public function tearDown(): void {

		parent::tearDown();

		\user\ConnectionLib::setOnline($this->eUserInitial);
		\structure\MemberLib::clearCache();

	}

	public function testWrite(): void {

		$eMember = $this->getMember(self::EMAIL_MEMBER);

		if($this->assertDecorPresent($eMember->notEmpty(), 'l\'adhésion de '.self::EMAIL_MEMBER.' à F1') === FALSE) {
			return;
		}

		$this->reset($eMember);

		$this->assertEquals(\VoidAction::class, $this->post(self::EMAIL_MEMBER, $eMember, 'viewSeriesMonths', '3'), 'rien à redessiner');
		$this->assertEquals(['viewSeriesMonths' => 3, 'viewSoilMonths' => NULL], $this->read($eMember), 'le plan de culture garde sa taille, l\'assolement n\'en a pas');

		$this->assertEquals(\VoidAction::class, $this->post(self::EMAIL_MEMBER, $eMember, 'viewSoilMonths', '36'), 'rien à redessiner');
		$this->assertEquals(['viewSeriesMonths' => 3, 'viewSoilMonths' => 36], $this->read($eMember), 'l\'assolement garde la sienne, le plan de culture ne change pas');

	}

	public function testOutOfRange(): void {

		$eMember = $this->getMember(self::EMAIL_MEMBER);

		if($this->assertDecorPresent($eMember->notEmpty(), 'l\'adhésion de '.self::EMAIL_MEMBER.' à F1') === FALSE) {
			return;
		}

		$this->reset($eMember);

		foreach(array_keys(self::ROUTES) as $property) {

			foreach(['2', '37'] as $months) {

				$this->assertEquals(\FailAction::class, $this->post(self::EMAIL_MEMBER, $eMember, $property, $months), $property.' à '.$months.' mois');
				$this->assertEquals(['viewSeriesMonths' => NULL, 'viewSoilMonths' => NULL], $this->read($eMember), 'rien n\'est écrit');

			}

		}

	}

	public function testOtherMember(): void {

		$eMemberOther = $this->getMember(self::EMAIL_OTHER);

		if($this->assertDecorPresent($eMemberOther->notEmpty(), 'l\'adhésion de '.self::EMAIL_OTHER.' à F1') === FALSE) {
			return;
		}

		$this->reset($eMemberOther);

		foreach(array_keys(self::ROUTES) as $property) {

			$this->assertEquals(\NotAllowedAction::class, $this->post(self::EMAIL_MEMBER, $eMemberOther, $property, '6'), $property.' refusé sur l\'adhésion d\'une autre personne');
			$this->assertEquals(['viewSeriesMonths' => NULL, 'viewSoilMonths' => NULL], $this->read($eMemberOther), 'son adhésion n\'a pas bougé');

		}

	}

	public function testSoilWindow(): void {

		$eMember = $this->getMember(self::EMAIL_MEMBER);

		if($this->assertDecorPresent($eMember->notEmpty(), 'l\'adhésion de '.self::EMAIL_MEMBER.' à F1') === FALSE) {
			return;
		}

		$this->reset($eMember);
		$this->assertEquals([12, 12], $this->getSoilWindow(), 'sans choix, les douze mois de la saison');

		$this->post(self::EMAIL_MEMBER, $eMember, 'viewSoilMonths', '6');
		$this->assertEquals([12, 6], $this->getSoilWindow(), 'six mois depuis janvier de la saison');

		$this->post(self::EMAIL_MEMBER, $eMember, 'viewSoilMonths', '30');
		$this->assertEquals([6, 30], $this->getSoilWindow(), 'trente mois commencent avant janvier pour tenir sur l\'axe');

	}

	private function getSoilWindow(): array {

		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail(self::EMAIL_MEMBER));
		\structure\MemberLib::clearCache();

		return PlaceUi::getSoilWindow(\structure\StructureLib::getById(\structure\FixtureLib::F1));

	}

	private function getMember(string $email): \structure\Member {

		$eUser = \user\UserLib::getByEmail($email);

		if($eUser->empty()) {
			return new \structure\Member();
		}

		return \structure\Member::model()
			->select(['id'])
			->whereStructure(\structure\FixtureLib::F1)
			->whereUser($eUser)
			->get();

	}

	// Sans build() : le point de départ du cas, sans choix, quoi qu'une recette ait laissé sur l'adhésion du décor
	private function reset(\structure\Member $eMember): void {

		\structure\Member::model()->update($eMember, [
			'viewSeriesMonths' => NULL,
			'viewSoilMonths' => NULL,
		]);

	}

	private function read(\structure\Member $eMember): array {

		$eMemberRead = \structure\Member::model()
			->select(array_keys(self::ROUTES))
			->whereId($eMember['id'])
			->get();

		return [
			'viewSeriesMonths' => $eMemberRead['viewSeriesMonths'],
			'viewSoilMonths' => $eMemberRead['viewSoilMonths'],
		];

	}

	/**
	 * La route jouée comme par le navigateur, sous le compte `$email`, et la classe de ce qu'elle lève. Le modèle est
	 * `post()` de `SeriesAssistantRoute.t.php`.
	 */
	private function post(string $email, \structure\Member $eMember, string $property, string $months): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail($email));
		\structure\MemberLib::clearCache();

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$_GET = [];
		$_POST = ['id' => (string)$eMember['id'], $property => $months];
		$_REQUEST = $_POST;

		try {
			\Page::execute([['structure/member', self::ROUTES[$property], [], NULL]], new \stdClass());
		} catch(\Action $eAction) {
			return get_class($eAction);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
		}

		return 'aucune action';

	}

}
?>