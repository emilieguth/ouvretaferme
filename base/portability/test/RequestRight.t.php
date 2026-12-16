<?php
namespace portability;

/**
 * Qui demande et qui télécharge l'archive, et ce que deviennent deux demandes, une demande échue et une demande
 * dont le demandeur n'est plus propriétaire. Tout se joue sur le décor (`\structure\FixtureLib`) dans une
 * transaction annulée après chaque méthode : F1 a pour propriétaire Alice, et Bruno y est membre sans l'être ;
 * Alice est membre de F2 sans en être propriétaire.
 *
 * Les fichiers s'écrivent dans un dossier jetable, rendu à la fin de chaque méthode.
 *
 * Lancement : dev/test package=portability file=RequestRight
 */
class RequestRightTest extends \dev\TransactionTest {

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
		$this->directory = \structure\TemporaryDirectoryTest::create('otf-portability-right');

		parent::setUp();

		PortabilitySetting::$directory = $this->directory;
		PortabilitySetting::$open = fn(): bool => TRUE;

	}

	public function tearDown(): void {

		PortabilitySetting::$directory = $this->directoryInitial;
		PortabilitySetting::$open = $this->openInitial;

		\user\ConnectionLib::setOnline(new \user\User());
		\structure\StructureLib::disconnectDatabase($this->packages);

		parent::tearDown();

		\structure\TemporaryDirectoryTest::delete($this->directory);

	}

	/**
	 * La closure par défaut ouvre toute structure en dev, où tournent les tests, comme en production. Son côté
	 * production ne se joue pas, `LIME_ENV` étant une constante du processus.
	 */
	public function testOpenByDefault(): void {

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if($this->assertDecorPresent($eStructureOther->notEmpty(), 'F1') === FALSE) {
			return;
		}

		$this->assertTrue(($this->openInitial)($eStructureOther), 'en dev, la closure par défaut ouvre une structure quelconque');

	}

	public function testRequestTwiceMakesOne(): void {

		[$eStructure, $eUserOwner] = $this->getOwned();

		if($eStructure->empty()) {
			return;
		}

		RequestLib::request($eStructure, $eUserOwner);

		$eRequest = RequestLib::getByStructure($eStructure);

		$this->assertEquals(Request::PREPARING, $eRequest['status'], 'une demande neuve est en préparation');
		$this->assertEquals(1, $this->countTasks($eStructure), 'sous une tâche de la file');

		$createdAt = $eRequest['createdAt'];

		$this->setClock(date('Y-m-d H:i:s', strtotime($createdAt.' + 1 hour')));

		RequestLib::request($eStructure, $eUserOwner);

		$eRequestSecond = RequestLib::getByStructure($eStructure);

		$this->assertTrue($eRequestSecond->is($eRequest), 'une seconde demande pendant la préparation garde la même ligne');
		$this->assertEquals($createdAt, $eRequestSecond['createdAt'], 'sans la remettre à neuf');
		$this->assertEquals(1, $this->countTasks($eStructure), 'ni ajouter de tâche');

	}

	public function testRequestReplacesReadyAndFailed(): void {

		[$eStructure, $eUserOwner] = $this->getOwned();

		if($eStructure->empty()) {
			return;
		}

		$eRequest = $this->getReady($eStructure, $eUserOwner);
		$file = RequestLib::getFile($eRequest);

		$this->assertEquals(Request::READY, RequestLib::getByStructure($eStructure)['status'], 'une archive écrite est prête');

		RequestLib::request($eStructure, $eUserOwner);

		$eRequestNew = RequestLib::getByStructure($eStructure);

		$this->assertTrue($eRequestNew->is($eRequest), 'une demande sur une archive prête reprend la ligne');
		$this->assertEquals(Request::PREPARING, $eRequestNew['status'], 'qui repart en préparation');
		$this->assertEquals(NULL, $eRequestNew['readyAt'], 'sans date de fin');
		$this->assertFalse(is_file($file), 'et l\'ancienne archive est effacée');

		// L'échec d'une tâche s'écrit par la file après cinq essais : le test pose l'état qu'elle laisse
		\queue\Task::model()
			->whereReference($eStructure['id'])
			->whereAction(PortabilitySetting::ARCHIVE)
			->update(['status' => \queue\Task::FAILED]);

		$this->assertEquals(Request::FAILED, RequestLib::getByStructure($eStructure)['status'], 'une tâche échouée dit l\'archive échouée');

		RequestLib::request($eStructure, $eUserOwner);

		$this->assertEquals(Request::PREPARING, RequestLib::getByStructure($eStructure)['status'], 'une demande sur un échec repart en préparation');

		\queue\TaskLib::deleteByReference($eStructure['id'], PortabilitySetting::ARCHIVE);

		$this->assertEquals(Request::FAILED, RequestLib::getByStructure($eStructure)['status'], 'une ligne sans date ni tâche est en échec');

	}

	/**
	 * La nuit que l'écran promet suit une demande qui attend encore : reprise après la fin du runner, elle est
	 * préparée la nuit suivante, jamais dans une nuit passée. Celle d'un échec reste la nuit de la demande.
	 */
	public function testNightFollowsPendingRequest(): void {

		[$eStructure, $eUserOwner] = $this->getOwned();

		if($eStructure->empty()) {
			return;
		}

		$this->setClock('2026-11-30 14:12:00');

		RequestLib::request($eStructure, $eUserOwner);

		$this->assertEquals(['from' => '2026-11-30', 'to' => '2026-12-01'], RequestLib::getByStructure($eStructure)['night'], 'une demande de l\'après-midi est préparée la nuit qui suit');

		$this->setClock('2026-12-01 09:00:00');

		$this->assertEquals(['from' => '2026-12-01', 'to' => '2026-12-02'], RequestLib::getByStructure($eStructure)['night'], 'toujours en attente le lendemain matin, elle est préparée la nuit suivante');

		\queue\TaskLib::deleteByReference($eStructure['id'], PortabilitySetting::ARCHIVE);

		$eRequest = RequestLib::getByStructure($eStructure);

		$this->assertEquals(Request::FAILED, $eRequest['status'], 'une ligne sans date ni tâche est en échec');
		$this->assertEquals(['from' => '2026-11-30', 'to' => '2026-12-01'], $eRequest['night'], 'dans la nuit qui suivait la demande');

	}

	public function testCreateRights(): void {

		[$eStructure, $eUserOwner] = $this->getOwned();

		if($eStructure->empty()) {
			return;
		}

		$eUserMember = \user\UserLib::getByEmail('decor.f1.planning@example.org');
		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);

		$this->assertTrue($this->runPage('doCreate', 'POST', $eUserMember, post: ['structure' => $eStructure['id']]) instanceof \NotAllowedAction, 'un membre qui n\'est pas propriétaire ne demande pas');
		$this->assertTrue($this->runPage('doCreate', 'POST', $eUserOwner, post: ['structure' => $eStructureOther['id']]) instanceof \NotAllowedAction, 'ni la propriétaire d\'une structure pour une autre où elle est membre');
		$this->open($eStructureOther);

		$this->assertTrue(RequestLib::getByStructure($eStructureOther)['status'] === Request::NONE, 'aucune ligne n\'est écrite pour l\'autre structure');

		PortabilitySetting::$open = fn(): bool => FALSE;

		$this->assertTrue($this->runPage('doCreate', 'POST', $eUserOwner, post: ['structure' => $eStructure['id']]) instanceof \NotExistsAction, 'drapeau fermé, la propriétaire ne demande pas');

		PortabilitySetting::$open = fn(): bool => TRUE;

		$this->assertTrue($this->runPage('doCreate', 'POST', $eUserOwner, post: ['structure' => $eStructure['id']]) instanceof \ReloadAction, 'la propriétaire demande');

		$this->open($eStructure);

		$this->assertEquals(Request::PREPARING, RequestLib::getByStructure($eStructure)['status'], 'et l\'archive se prépare');

	}

	public function testDownloadRights(): void {

		[$eStructure, $eUserOwner] = $this->getOwned();

		if($eStructure->empty()) {
			return;
		}

		$eUserMember = \user\UserLib::getByEmail('decor.f1.planning@example.org');
		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::F2);
		$eUserOwnerOther = \user\UserLib::getByEmail('decor.f2.admin@example.org');

		if($this->assertDecorPresent($eStructureOther->canManageBy($eUserOwnerOther), 'F2 et son administratrice') === FALSE) {
			return;
		}

		$eRequest = $this->getReady($eStructure, $eUserOwner);
		$eRequestOther = $this->getReady($eStructureOther, $eUserOwnerOther);

		$this->open($eStructure);

		$this->assertTrue(RequestLib::getReady($eStructure, $eRequest['id'])->is($eRequest), 'la propriétaire trouve son archive prête');
		$this->assertTrue($this->runPage('unlock', 'GET', $eUserMember, get: ['id' => $eRequest['id']]) instanceof \NotAllowedAction, 'un membre qui n\'est pas propriétaire ne voit pas la page de téléchargement');
		$this->assertTrue($this->runPage('unlock', 'GET', $eUserOwner, get: ['id' => $eRequestOther['id']]) instanceof \NotAllowedAction, 'l\'identifiant de l\'archive d\'une autre structure ne s\'ouvre pas à qui n\'en est pas propriétaire');
		$this->assertTrue($this->runPage('unlock', 'GET', $eUserOwner, get: ['id' => $eRequestOther['id'] + $eRequest['id'] + 1000]) instanceof \NotExistsAction, 'un identifiant inconnu ne s\'ouvre pas');
		$this->open($eStructure);

		$this->assertTrue(RequestLib::getReady($eStructure, $eRequestOther['id'])->empty(), 'la structure ouverte ne trouve pas l\'archive d\'une autre');

		PortabilitySetting::$open = fn(): bool => FALSE;

		$this->assertTrue($this->runPage('unlock', 'GET', $eUserOwner, get: ['id' => $eRequest['id']]) instanceof \NotExistsAction, 'drapeau fermé, la propriétaire ne voit pas la page de téléchargement');

		PortabilitySetting::$open = fn(): bool => TRUE;

		$this->setClock(date('Y-m-d H:i:s', strtotime($eRequest['readyAt'].' + '.PortabilitySetting::DAYS.' days + 1 minute')));

		$this->open($eStructure);

		$this->assertEquals(Request::NONE, RequestLib::getByStructure($eStructure)['status'], 'une archive échue ne se montre plus');
		$this->assertTrue($this->runPage('unlock', 'GET', $eUserOwner, get: ['id' => $eRequest['id']]) instanceof \NotExistsAction, 'ni ne mène à la page de téléchargement');

	}

	/**
	 * La tâche abandonne une demande dont le demandeur n'est plus propriétaire, ou dont le drapeau s'est fermé :
	 * la ligne s'efface, sans fichier ni e-mail.
	 */
	public function testTaskAbandons(): void {

		[$eStructure, $eUserOwner] = $this->getOwned();

		if($eStructure->empty()) {
			return;
		}

		$eUserMember = \user\UserLib::getByEmail('decor.f1.planning@example.org');

		foreach([
			'un demandeur qui n\'est plus propriétaire' => [$eUserMember, fn(): bool => TRUE],
			'un drapeau fermé depuis la demande' => [$eUserOwner, fn(): bool => FALSE],
		] as $case => [$eUser, $open]) {

			RequestLib::request($eStructure, $eUser);

			$eRequest = RequestLib::getByStructure($eStructure);
			$eTask = \queue\TaskLib::getByElements($eStructure['id'], PortabilitySetting::ARCHIVE, [$eRequest['id']])[$eRequest['id']];

			PortabilitySetting::$open = $open;

			$sent = count(\main\MailLib::getSent());

			RequestLib::buildByTask($eTask);

			PortabilitySetting::$open = fn(): bool => TRUE;

			$this->assertEquals(Request::NONE, RequestLib::getByStructure($eStructure)['status'], $case.' : la ligne est effacée');
			$this->assertFalse(is_file(RequestLib::getFile($eRequest)), $case.' : aucun fichier n\'est écrit');
			$this->assertEquals($sent, count(\main\MailLib::getSent()), $case.' : aucun e-mail ne part');

			\queue\TaskLib::deleteByReference($eStructure['id'], PortabilitySetting::ARCHIVE);

		}

	}

	public function testPurge(): void {

		[$eStructure, $eUserOwner] = $this->getOwned();

		if($eStructure->empty()) {
			return;
		}

		$eRequest = $this->getReady($eStructure, $eUserOwner);
		$file = RequestLib::getFile($eRequest);

		$work = dirname($file).'/'.$eRequest['id'].'-1-abc'.RequestLib::PART;
		mkdir($work);
		touch($work.'/structure.sql');
		touch($work, strtotime($eRequest['readyAt']));

		// Une tentative en cours, sous l'échéance de la file, garde son dossier
		$workLive = dirname($file).'/'.$eRequest['id'].'-2-def'.RequestLib::PART;
		mkdir($workLive);
		touch($workLive, strtotime($eRequest['readyAt'].' + 1 day') - \queue\QueueLib::EXPIRE);

		$this->setClock(date('Y-m-d H:i:s', strtotime($eRequest['readyAt'].' + 1 day')));

		PortabilitySetting::$open = fn(): bool => FALSE;

		$this->assertEquals(1, RequestLib::purge()['directories'], 'un jour après, la purge efface le dossier d\'essai abandonné, drapeau fermé ou non');
		$this->assertEquals(1, Request::model()->whereStructure($eStructure)->count(), 'et garde la demande');
		$this->assertTrue(is_file($file), 'l\'archive reste');
		$this->assertFalse(is_dir($work), 'le dossier d\'essai est effacé');
		$this->assertTrue(is_dir($workLive), 'celui d\'une tentative en cours reste');

		rmdir($workLive);

		$this->setClock(date('Y-m-d H:i:s', strtotime($eRequest['readyAt'].' + '.PortabilitySetting::DAYS.' days')));

		RequestLib::purge();

		$this->assertFalse(is_file($file), 'au septième jour, la purge efface l\'archive');
		$this->assertEquals(0, Request::model()->whereStructure($eStructure)->count(), 'et sa ligne');

		PortabilitySetting::$open = fn(): bool => TRUE;

		RequestLib::request($eStructure, $eUserOwner);
		\queue\TaskLib::deleteByReference($eStructure['id'], PortabilitySetting::ARCHIVE);

		$requestedAt = \Clock::datetime();

		$this->setClock(date('Y-m-d H:i:s', strtotime($requestedAt.' + '.PortabilitySetting::DAYS.' days - 1 minute')));

		RequestLib::purge();

		$this->assertEquals(1, Request::model()->whereStructure($eStructure)->count(), 'une demande restée sans archive reste avant le terme');

		$this->setClock(date('Y-m-d H:i:s', strtotime($requestedAt.' + '.PortabilitySetting::DAYS.' days')));

		RequestLib::purge();

		$this->assertEquals(0, Request::model()->whereStructure($eStructure)->count(), 'et s\'efface au même terme');

	}

	// Une structure à la fois, comme une requête du produit
	private function open(\structure\Structure $eStructure): void {

		\structure\StructureLib::disconnectDatabase($this->packages);
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

	}

	/** @return array{0: \structure\Structure, 1: \user\User} */
	private function getOwned(): array {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eUserOwner = \user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eStructure->canManageBy($eUserOwner), 'la structure F1 du décor et sa propriétaire') === FALSE) {
			return [new \structure\Structure(), new \user\User()];
		}

		$this->open($eStructure);

		return [$eStructure, $eUserOwner];

	}

	/**
	 * Une archive prête, telle que la tâche la laisse : la ligne datée et un fichier à son nom. La tâche écrit
	 * sa fin hors de `build()`, qui n'a pas d'entrée à valider : le test pose les deux mêmes colonnes.
	 */
	private function getReady(\structure\Structure $eStructure, \user\User $eUserOwner): Request {

		$this->open($eStructure);

		RequestLib::request($eStructure, $eUserOwner);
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

		return RequestLib::getByStructure($eStructure);

	}

	private function countTasks(\structure\Structure $eStructure): int {

		return \queue\Task::model()
			->whereReference($eStructure['id'])
			->whereAction(PortabilitySetting::ARCHIVE)
			->count();

	}

	private function runPage(string $action, string $requestMethod, \user\User $eUser, array $post = [], array $get = []): \Action {

		\user\ConnectionLib::setOnline($eUser);

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, $requestMethod);

		[$getBefore, $postBefore, $requestBefore] = [$_GET, $_POST, $_REQUEST];
		$_GET = array_map(strval(...), $get);
		$_POST = array_map(strval(...), $post);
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
		}

		throw new \Exception('portability/request:'.$action.' n\'a levé aucune action');

	}

}
?>
