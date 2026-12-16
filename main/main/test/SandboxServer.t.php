<?php
namespace main;

/**
 * Ce que le bac à sable ferme parce qu'il est un serveur public : aucun fichier ne s'y dépose
 * (`MainSetting::$uploadOpen`) et aucune page ne s'y indexe (`MainSetting::$indexed`, que la démo partage), décidé
 * le 2026-11-17.
 *
 * Les deux réglages découlent de l'environnement, que l'installation fixe : le test les ferme lui-même. Le refus
 * d'un dépôt se joue par la règle que `PageLib::common()` lit (`PageLib::acceptUpload()`), le robots.txt par sa route.
 *
 * Non joué ici : la balise `noindex` de l'en-tête des pages (main/main/view/Root.php), qui lit le même réglage, et
 * le démarrage sous l'environnement du bac à sable.
 *
 * Lancement : dev/test package=main file=SandboxServer
 */
class SandboxServerTest extends \Test {

	const FILE = ['name' => 'piece.pdf', 'type' => 'application/pdf', 'tmp_name' => '', 'error' => UPLOAD_ERR_OK, 'size' => 0];
	const FILE_EMPTY = ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0];

	private bool $uploadOpenInitial;
	private bool $indexedInitial;

	public function setUp(): void {

		$this->uploadOpenInitial = MainSetting::$uploadOpen;
		$this->indexedInitial = MainSetting::$indexed;

		parent::setUp();

	}

	public function tearDown(): void {

		parent::tearDown();

		MainSetting::$uploadOpen = $this->uploadOpenInitial;
		MainSetting::$indexed = $this->indexedInitial;

	}

	public function testDevKeepsBothOpen(): void {

		$this->assertEquals(ENV_DEV, LIME_ENV, 'le test tourne en dev');
		$this->assertEquals(TRUE, MainSetting::$uploadOpen, 'hors du bac à sable, un fichier se dépose');
		$this->assertEquals(TRUE, MainSetting::$indexed, 'hors de la démo et du bac à sable, le site s\'indexe');

	}

	public function testClosedUploadIsRefused(): void {

		$this->assertEquals(TRUE, PageLib::acceptUpload(['attachment' => self::FILE], 'http'), 'témoin : ouvert, un fichier reçu passe');

		MainSetting::$uploadOpen = FALSE;

		$this->assertEquals(FALSE, PageLib::acceptUpload(['attachment' => self::FILE], 'http'), 'fermé, un fichier reçu est refusé');
		$this->assertEquals(TRUE, PageLib::acceptUpload([], 'http'), 'une requête sans fichier passe');
		$this->assertEquals(TRUE, PageLib::acceptUpload(['attachment' => self::FILE_EMPTY], 'http'), 'un champ de fichier resté vide passe');
		$this->assertEquals(TRUE, PageLib::acceptUpload(['attachment' => self::FILE], 'remote'), 'une route distante, signée par le serveur, garde ses fichiers');

	}

	public function testClosedIndexForbidsEverything(): void {

		$this->assertEquals("User-agent: *\nDisallow: \n", $this->getRobots(), 'témoin : indexé, rien n\'est interdit, la communauté comprise');

		MainSetting::$indexed = FALSE;

		$this->assertEquals("User-agent: *\nDisallow: /\n", $this->getRobots(), 'non indexé, tout est interdit');

	}

	/** Le corps de /robots.txt, joué comme `HttpRoute` le résout. */
	private function getRobots(): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'robots.txt'), new \stdClass());
			return 'aucune action';
		} catch(\DataAction $action) {
			return new \ReflectionProperty(\DataAction::class, 'data')->getValue($action);
		} finally {
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

	}

}
?>
