<?php
namespace portability;

/**
 * Ce que le code envoyé par e-mail (`\user\MailCodeLib`, éprouvé par `\user\MailCodeTest`) doit à la demande
 * d'archive : il se lie à elle, une nouvelle demande le ferme, la purge l'efface, et les routes du téléchargement
 * jugent le droit sur la structure. Tout se joue sur le décor (`\structure\FixtureLib`), F1 et sa propriétaire,
 * dans une transaction annulée après chaque méthode.
 *
 * Le fichier ne part pas ici : la page vide les tampons de sortie avant `readfile()`, ce qu'un test ne peut pas
 * faire sans perdre sa propre sortie. Le test éprouve ce qui le précède.
 *
 * Lancement : dev/test package=portability file=Code
 */
class CodeTest extends \dev\TransactionTest {

	private string $directory = '';
	private ?string $directoryInitial = NULL;
	private ?\Closure $openInitial = NULL;
	private array $packages = [];

	protected function getTransactionModel(): \ModuleModel {
		return Request::model();
	}

	public function setUp(): void {

		// Avant ce qui peut lever : tearDown() rend ces valeurs au produit même quand setUp() s'interrompt.
		$this->packages = \Database::getPackages();
		$this->directoryInitial = PortabilitySetting::$directory;
		$this->openInitial = PortabilitySetting::$open;
		$this->directory = \structure\TemporaryDirectoryTest::create('otf-portability-code');

		parent::setUp();

		PortabilitySetting::$directory = $this->directory;
		PortabilitySetting::$open = fn(): bool => TRUE;

		\session\SessionLib::clean();

	}

	public function tearDown(): void {

		PortabilitySetting::$directory = $this->directoryInitial;
		PortabilitySetting::$open = $this->openInitial;

		\session\SessionLib::clean();
		\user\ConnectionLib::setOnline(new \user\User());
		\structure\StructureLib::disconnectDatabase($this->packages);

		parent::tearDown();

		\structure\TemporaryDirectoryTest::delete($this->directory);

	}

	public function testNewCodeAndNewRequestClose(): void {

		[$eRequest, $eUser] = $this->getReady();

		if($eRequest->empty()) {
			return;
		}

		$eMailCodeFirst = RequestLib::sendCode($eRequest, $eUser);
		$eMailCodeSecond = RequestLib::sendCode($eRequest, $eUser);

		$this->assertEquals($eRequest['id'], $this->reload($eMailCodeFirst)['reference'], 'le code se lie à la demande');
		$this->assertEquals(\user\MailCode::RESENT, $this->reload($eMailCodeFirst)['closedBy'], 'un nouveau code ferme le précédent');
		$this->assertTrue(RequestLib::getPendingCode($eRequest, $eUser)->is($eMailCodeSecond), 'la session suit le nouveau');

		RequestLib::request($eRequest['structure'], $eUser);

		$this->assertEquals(\user\MailCode::REQUESTED, $this->reload($eMailCodeSecond)['closedBy'], 'une nouvelle demande d\'archive ferme le code');
		$this->assertTrue(RequestLib::getPendingCode($eRequest, $eUser)->empty());

	}

	/**
	 * Le plafond se compte par compte et par usage, et non par demande : deux demandes d'archive du même compte
	 * comptent ensemble.
	 */
	public function testTwoRequestsCountTogether(): void {

		[$eRequest, $eUser] = $this->getReady();

		if($eRequest->empty()) {
			return;
		}

		// Le compte du décor sert aussi aux recettes dans Chrome : leurs codes de l'heure compteraient au plafond
		\user\MailCode::model()
			->whereUser($eUser)
			->delete();

		for($i = 1; $i < \user\MailCodeLib::LIMIT_MAIL; $i++) {
			RequestLib::sendCode($eRequest, $eUser);
		}

		\user\MailCodeLib::open($eUser, \user\MailCode::PORTABILITY, $eRequest['id'] + 1, NULL, fn(string $code): array => CodeUi::getMail($eRequest, $code));

		$fw = new \FailWatch();

		$this->assertTrue(RequestLib::sendCode($eRequest, $eUser)->empty(), 'le code d\'une autre demande compte au plafond');
		$this->assertTrue($fw->has('MailCode::mailThrottled'));

	}

	/**
	 * Une demande effacée pendant l'envoi : le verrou de sa ligne la trouve absente, et aucun code ne s'ouvre.
	 */
	public function testDeletedRequestOpensNothing(): void {

		[$eRequest, $eUser] = $this->getReady();

		if($eRequest->empty()) {
			return;
		}

		Request::model()->delete($eRequest);

		$this->assertTrue(RequestLib::sendCode($eRequest, $eUser)->empty(), 'aucun code pour une demande partie');
		$this->assertEquals(0, $this->countCodes($eRequest));

	}

	public function testPurge(): void {

		[$eRequest, $eUser] = $this->getReady();

		if($eRequest->empty()) {
			return;
		}

		$eMailCode = RequestLib::sendCode($eRequest, $eUser);

		$this->setClock(date('Y-m-d H:i:s', strtotime(\Clock::datetime().' + '.PortabilitySetting::DAYS.' days + 1 minute')));

		RequestLib::purge();

		$this->assertEquals(0, \user\MailCode::model()->whereId($eMailCode)->count(), 'la purge d\'une demande efface ses codes');

	}

	/**
	 * Les trois routes du code jugent le droit sur la structure de la demande, comme le téléchargement.
	 */
	public function testPageRights(): void {

		[$eRequest, $eUser] = $this->getReady();

		if($eRequest->empty()) {
			return;
		}

		$eUserMember = \user\UserLib::getByEmail('decor.f1.planning@example.org');

		foreach([['unlock', 'GET'], ['doSendCode', 'POST'], ['doDownload', 'POST']] as [$action, $method]) {
			$this->assertTrue($this->runPage($action, $method, $eUserMember, ['id' => $eRequest['id']]) instanceof \NotAllowedAction, $action.' : un membre qui n\'administre pas la structure est refusé');
		}

		$this->assertTrue($this->runPage('unlock', 'GET', $eUser, ['id' => $eRequest['id']]) instanceof \ViewAction, 'la propriétaire voit la page');
		$this->assertEquals(0, $this->countCodes($eRequest), 'que la lecture n\'écrit rien');

		$action = $this->runPage('doDownload', 'POST', $eUser, ['id' => $eRequest['id'], 'code' => '000000']);

		$this->assertTrue($action instanceof \FailAction, 'sans code envoyé, le téléchargement est refusé');

		$this->assertTrue($this->runPage('doSendCode', 'POST', $eUser, ['id' => $eRequest['id']]) instanceof \ReloadLayerAction, 'l\'envoi recharge le panneau');
		$this->assertEquals(1, $this->countCodes($eRequest), 'avec un code ouvert');

		$eMailCode = \user\MailCode::model()->select(\user\MailCode::getSelection())->wherePurpose(\user\MailCode::PORTABILITY)->whereReference($eRequest['id'])->get();

		$action = $this->runPage('doDownload', 'POST', $eUser, ['id' => $eRequest['id'], 'code' => '']);

		$this->assertTrue($action instanceof \FailAction, 'un code vide est refusé');
		$this->assertEquals(1, $this->reload($eMailCode)['failures'], 'et compte un essai');

		PortabilitySetting::$open = fn(): bool => FALSE;

		$this->assertTrue($this->runPage('doSendCode', 'POST', $eUser, ['id' => $eRequest['id']]) instanceof \NotExistsAction, 'drapeau fermé, aucun code ne part');

		PortabilitySetting::$open = fn(): bool => TRUE;

	}

	private function countCodes(Request $eRequest): int {

		return \user\MailCode::model()
			->wherePurpose(\user\MailCode::PORTABILITY)
			->whereReference($eRequest['id'])
			->count();

	}

	private function reload(\user\MailCode $eMailCode): \user\MailCode {

		return \user\MailCode::model()
			->select(\user\MailCode::getSelection())
			->whereId($eMailCode)
			->get();

	}

	// Une structure à la fois, comme une requête du produit
	private function open(\structure\Structure $eStructure): void {

		\structure\StructureLib::disconnectDatabase($this->packages);
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

	}

	/**
	 * Une archive prête de F1, demandée par sa propriétaire, telle que la tâche la laisse (`RequestRightTest`).
	 *
	 * @return array{0: Request, 1: \user\User}
	 */
	private function getReady(): array {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eUser = \user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure->canManageBy($eUser), 'la structure F1 du décor et sa propriétaire') === FALSE) {
			return [new Request(), new \user\User()];
		}

		$this->open($eStructure);

		RequestLib::request($eStructure, $eUser);
		\queue\TaskLib::deleteByReference($eStructure['id'], PortabilitySetting::ARCHIVE);

		$eRequest = RequestLib::getByStructure($eStructure);
		$eRequest['size'] = 4;
		$eRequest['readyAt'] = \Clock::datetime();

		Request::model()
			->select(['size', 'readyAt'])
			->update($eRequest);

		$file = RequestLib::getFile($eRequest);

		if(is_dir(dirname($file)) === FALSE) {
			mkdir(dirname($file), 0750, TRUE);
		}

		file_put_contents($file, 'test');

		$eRequest = RequestLib::getReady($eStructure, $eRequest['id']);
		$eRequest['structure'] = $eStructure;

		return [$eRequest, $eUser];

	}

	private function runPage(string $action, string $requestMethod, \user\User $eUser, array $parameters): \Action {

		\user\ConnectionLib::setOnline($eUser);

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, $requestMethod);

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$_GET = ($requestMethod === 'GET') ? array_map(strval(...), $parameters) : [];
		$_POST = ($requestMethod === 'POST') ? array_map(strval(...), $parameters) : [];
		$_REQUEST = $_GET + $_POST;

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		try {
			\Page::execute([['portability/request', $action, [], NULL]], $data);
		} catch(\Action $action) {
			return $action;
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getBefore, $postBefore, $requestBefore];
			$method->setValue(NULL, $methodBefore);
			\dev\ErrorPhpLib::resetHiddenParameters();
			\structure\StructureLib::disconnectDatabase($this->packages);
			$this->open(\structure\StructureLib::getById(\structure\FixtureLib::F1));
		}

		throw new \Exception('portability/request:'.$action.' n\'a levé aucune action');

	}

}
?>
