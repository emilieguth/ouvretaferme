<?php
namespace series;

/**
 * La route qui garde la position de l'assistant d'Ajouter une série (`/structure/member:doUpdateSeriesAssistant`), appelée
 * par seriesWrite.js après avoir allumé ou éteint l'assistant sur place : elle écrit la position sur l'adhésion de la
 * personne connectée, que la frise suivante relit (`CultivationUi::getFrise()`), et ne rend rien à redessiner. Une
 * personne n'écrit pas sur l'adhésion d'une autre.
 *
 * Décor : `decor.f1.admin@example.org` et `decor.f1.planning@example.org`, deux membres de la ferme F1.
 * Isolation : la transaction de `\dev\TransactionTest`, annulée après chaque méthode, couvre les adhésions.
 *
 * Lancement : dev/test package=series file=SeriesAssistantRoute
 */
class SeriesAssistantRouteTest extends \dev\TransactionTest {

	const EMAIL_MEMBER = 'decor.f1.admin@example.org';
	const EMAIL_OTHER = 'decor.f1.planning@example.org';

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

		$this->assertEquals(\VoidAction::class, $this->post(self::EMAIL_MEMBER, $eMember, '1'), 'rien à redessiner');
		$this->assertTrue($this->readAssistant($eMember), 'l\'assistant allumé est gardé');

		$this->assertEquals(\VoidAction::class, $this->post(self::EMAIL_MEMBER, $eMember, '0'), 'rien à redessiner');
		$this->assertFalse($this->readAssistant($eMember), 'l\'assistant éteint est gardé');

	}

	public function testOtherMember(): void {

		$eMember = $this->getMember(self::EMAIL_MEMBER);
		$eMemberOther = $this->getMember(self::EMAIL_OTHER);

		if($this->assertDecorPresent($eMember->notEmpty() and $eMemberOther->notEmpty(), 'les adhésions de '.self::EMAIL_MEMBER.' et de '.self::EMAIL_OTHER.' à F1') === FALSE) {
			return;
		}

		$before = $this->readAssistant($eMemberOther);

		$this->assertEquals(\NotAllowedAction::class, $this->post(self::EMAIL_MEMBER, $eMemberOther, $before ? '0' : '1'), 'refusé sur l\'adhésion d\'une autre personne');
		$this->assertEquals($before, $this->readAssistant($eMemberOther), 'son adhésion n\'a pas bougé');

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

	private function readAssistant(\structure\Member $eMember): bool {

		return \structure\Member::model()
			->select('viewSeriesAssistant')
			->whereId($eMember['id'])
			->getValue('viewSeriesAssistant');

	}

	/**
	 * La route jouée comme par le navigateur, sous le compte `$email`, et la classe de ce qu'elle lève. Le modèle est
	 * `post()` de `SeriesColumnsRoute.t.php`.
	 */
	private function post(string $email, \structure\Member $eMember, string $assistant): string {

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
		$_POST = ['id' => (string)$eMember['id'], 'viewSeriesAssistant' => $assistant];
		$_REQUEST = $_POST;

		try {
			\Page::execute([['structure/member', 'doUpdateSeriesAssistant', [], NULL]], new \stdClass());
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
