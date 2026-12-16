<?php
namespace series;
/**
 * La route qui enregistre les réglages de la console d'affichage de Séries (`/series/index:doUpdateColumns`), appelée par
 * seriesPlan.js après avoir basculé l'écran sur place : elle écrit les réglages allumés sur l'adhésion de la personne, une
 * liste vide les éteignant tous, et ne rend rien à redessiner. Une personne qui ne voit pas la production de la structure
 * n'écrit rien.
 *
 * Décor : `decor.f1.admin@example.org`, administratrice de la ferme F1, dont l'adhésion reçoit l'écriture, et
 * `decor.f1.comptable@example.org`, membre de F1 sans accès à la production, et `decor.sans.structure@example.org`, sans
 * adhésion.
 * Isolation : la transaction de `\dev\TransactionTest`, annulée après chaque méthode, couvre les adhésions.
 *
 * Lancement : dev/test package=series file=SeriesColumnsRoute
 */
class SeriesColumnsRouteTest extends \dev\TransactionTest {

	const EMAIL_MEMBER = 'decor.f1.admin@example.org';
	const EMAIL_OUTSIDER = 'decor.sans.structure@example.org';
	const EMAIL_ACCOUNTANT = 'decor.f1.comptable@example.org';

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

		$eMember = $this->getMember();

		if($this->assertDecorPresent($eMember->notEmpty(), 'l\'adhésion de '.self::EMAIL_MEMBER.' à F1') === FALSE) {
			return;
		}

		$this->assertEquals(\VoidAction::class, $this->post(self::EMAIL_MEMBER, 'sales,inconnue,area'), 'rien à redessiner');
		$this->assertEquals([\structure\Member::AREA, \structure\Member::SALES], $this->readColumns($eMember), 'filtré et rangé comme l\'écran');

		$this->assertEquals(\VoidAction::class, $this->post(self::EMAIL_MEMBER, ''), 'tout éteint');
		$this->assertEquals([], $this->readColumns($eMember), 'une liste vide est gardée');

	}

	public function testOutsider(): void {

		$eMember = $this->getMember();
		$eUserOutsider = \user\UserLib::getByEmail(self::EMAIL_OUTSIDER);

		if($this->assertDecorPresent($eMember->notEmpty() and $eUserOutsider->notEmpty(), 'l\'adhésion de '.self::EMAIL_MEMBER.' à F1 et le compte '.self::EMAIL_OUTSIDER) === FALSE) {
			return;
		}

		$before = $this->readColumns($eMember);

		$this->assertFalse($this->post(self::EMAIL_OUTSIDER, 'sales') === \VoidAction::class, 'refusé sans adhésion');
		$this->assertEquals($before, $this->readColumns($eMember), 'l\'adhésion de F1 n\'a pas bougé');

	}

	/**
	 * Une adhésion à F1 sans accès à la production : sans la garde de la route, setSeriesColumns() écrirait sur elle.
	 */
	public function testWithoutProduction(): void {

		$eMemberAccountant = $this->getMember(self::EMAIL_ACCOUNTANT);

		if($this->assertDecorPresent($eMemberAccountant->notEmpty(), 'l\'adhésion de '.self::EMAIL_ACCOUNTANT.' à F1') === FALSE) {
			return;
		}

		$before = $this->readColumns($eMemberAccountant);

		$this->assertEquals(\NotAllowedAction::class, $this->post(self::EMAIL_ACCOUNTANT, 'sales'), 'refusé sans la production');
		$this->assertEquals($before, $this->readColumns($eMemberAccountant), 'son adhésion n\'a pas bougé');

	}

	private function getMember(string $email = self::EMAIL_MEMBER): \structure\Member {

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

	private function readColumns(\structure\Member $eMember): ?array {

		return \structure\Member::model()
			->select('viewSeriesColumns')
			->whereId($eMember['id'])
			->getValue('viewSeriesColumns');

	}

	/**
	 * La route jouée comme par le navigateur, sous le compte `$email`, et la classe de ce qu'elle lève. Le modèle est
	 * `executePage()` de `base/structure/test/MemberVisitor.t.php`.
	 */
	private function post(string $email, string $columns): string {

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
		$_POST = ['id' => (string)\structure\FixtureLib::F1, 'columns' => $columns];
		$_REQUEST = $_POST;

		try {
			\Page::execute([['series/index', 'doUpdateColumns', [], NULL]], new \stdClass());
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
