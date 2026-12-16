<?php
namespace main;

/**
 * Le plafond des Chrome sans écran d'une instance coupée (`ChromeLib`), et la durée bornée d'un rendu.
 *
 * Sur la démo, chacun est connecté d'office et demande autant de PDF qu'il veut : sans plafond, quelques dizaines
 * de requêtes couchent le serveur, et une page qui ne finit pas tient son Chrome sans fin.
 *
 * Le verrou de l'instance ne se pose pas en dev : `ChromeLib::run()` n'y plafonne rien. Les cas appellent donc les
 * deux chemins qu'il choisit, `runVisitor()` et `runWaiting()`, avec leur plafond et leur durée en arguments. Un
 * rendu « en cours » est une fonction de lancement qui, depuis l'intérieur, en demande un autre. Les deux derniers
 * cas lancent vraiment `pdf.js` dans Chrome par `PdfLib::execute()`, le premier sous le verrou de l'instance posé
 * le temps du cas : il dure le temps d'un rendu borné, une minute.
 *
 * Les places et les compteurs vivent dans Redis : chaque cas part d'un état vide et l'efface en sortant. L'adresse IP
 * de la ligne de commande est remplacée par une adresse de test (TEST-NET-3).
 *
 * Lancement : dev/test package=main file=ChromeCap
 */
class ChromeCapTest extends \Test {

	const IP = '203.0.113.52';
	const IP_SECOND = '203.0.113.53';
	const IP_THIRD = '203.0.113.54';

	const MAX = 2;
	const TIMEOUT = 60;

	private array $serverInitial;

	public function init(): void {

		if(\Cache::isDisabled()) {
			throw new \Exception('Le cache est désactivé, le plafond ne peut pas se mesurer');
		}

	}

	public function setUp(): void {

		$this->serverInitial = $_SERVER;
		$_SERVER['REMOTE_ADDR'] = self::IP;

		$this->clearState();

	}

	public function tearDown(): void {

		$this->clearState();

		$_SERVER = $this->serverInitial;

	}

	private function clearState(): void {

		foreach([self::IP, self::IP_SECOND, self::IP_THIRD] as $ip) {
			ChromeLib::clear(self::MAX, $ip);
			\user\ThrottleLib::clear('chrome-ip', $ip);
		}

	}

	public function testPlacesAreTakenThenRefusedThenReleased(): void {

		$taken = [];
		$refused = NULL;

		$code = ChromeLib::runVisitor(function(int $timeout, int $limit) use(&$taken, &$refused): int {

			$taken[] = ChromeLib::countTaken(self::MAX);

			$_SERVER['REMOTE_ADDR'] = self::IP_SECOND;

			ChromeLib::runVisitor(function() use(&$taken, &$refused): int {

				$taken[] = ChromeLib::countTaken(self::MAX);

				$_SERVER['REMOTE_ADDR'] = self::IP_THIRD;

				try {
					ChromeLib::runVisitor(fn() => 0, self::MAX, self::TIMEOUT);
					$refused = FALSE;
				} catch(\FailAction $e) {
					$refused = TRUE;
				}

				$_SERVER['REMOTE_ADDR'] = self::IP_SECOND;

				return 0;

			}, self::MAX, self::TIMEOUT);

			$_SERVER['REMOTE_ADDR'] = self::IP;

			$this->assertEquals(self::TIMEOUT, $timeout, 'le lanceur reçoit la durée que le script s\'accorde');
			$this->assertEquals(self::TIMEOUT + ChromeLib::MARGIN, $limit, 'et celle, plus longue, au bout de laquelle timeout l\'arrête');

			return 7;

		}, self::MAX, self::TIMEOUT);

		$this->assertEquals(7, $code, 'le code de sortie du lanceur est rendu');
		$this->assertEquals([1, 2], $taken, 'chaque rendu tient une place');
		$this->assertTrue($refused, 'le rendu de trop est refusé');
		$this->assertEquals(0, ChromeLib::countTaken(self::MAX), 'les places sont rendues après les rendus');
		$this->assertEquals(0, \user\ThrottleLib::count('chrome-ip', self::IP_THIRD), 'un refus faute de place n\'entame pas le quota du poste');
		$this->assertEquals(1, \user\ThrottleLib::count('chrome-ip', self::IP), 'un rendu lancé compte au quota du poste');

	}

	public function testPlaceIsReleasedAfterFailure(): void {

		$thrown = FALSE;

		try {
			ChromeLib::runVisitor(fn() => throw new \Exception('rendu en échec'), self::MAX, self::TIMEOUT);
		} catch(\Exception $e) {
			$thrown = ($e->getMessage() === 'rendu en échec');
		}

		$this->assertTrue($thrown, 'l\'échec du lanceur remonte');
		$this->assertEquals(0, ChromeLib::countTaken(self::MAX), 'la place est rendue après un échec');

		$code = ChromeLib::runVisitor(fn() => 0, self::MAX, self::TIMEOUT);

		$this->assertEquals(0, $code, 'le poste peut relancer un rendu, sa propre place rendue aussi');

	}

	public function testOnePlaceAtATimeForOneIp(): void {

		$refused = NULL;

		ChromeLib::runVisitor(function() use(&$refused): int {

			try {
				ChromeLib::runVisitor(fn() => 0, self::MAX, self::TIMEOUT);
				$refused = FALSE;
			} catch(\FailAction $e) {
				$refused = TRUE;
			}

			return 0;

		}, self::MAX, self::TIMEOUT);

		$this->assertTrue($refused, 'un second rendu du même poste est refusé pendant le premier');
		$this->assertEquals(1, \user\ThrottleLib::count('chrome-ip', self::IP), 'et n\'entame pas son quota');

	}

	public function testHourlyQuotaForOneIp(): void {

		for($i = 1; $i <= \user\ThrottleLib::LIMIT_CHROME_IP; $i++) {
			$this->assertEquals(0, ChromeLib::runVisitor(fn() => 0, self::MAX, self::TIMEOUT), 'rendu '.$i.' lancé');
		}

		$launched = FALSE;
		$refused = FALSE;

		try {
			ChromeLib::runVisitor(function() use(&$launched): int {
				$launched = TRUE;
				return 0;
			}, self::MAX, self::TIMEOUT);
		} catch(\FailAction $e) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'le rendu au-delà du quota de l\'heure est refusé');
		$this->assertFalse($launched, 'sans rien lancer');
		$this->assertEquals(0, ChromeLib::countTaken(self::MAX), 'et sans tenir de place');

		$_SERVER['REMOTE_ADDR'] = self::IP_SECOND;

		$this->assertEquals(0, ChromeLib::runVisitor(fn() => 0, self::MAX, self::TIMEOUT), 'un autre poste lance encore');

	}

	/**
	 * Un rendu qui dépasse son échéance (un processus tué avant d'avoir rendu sa place) laisse sa place à un autre,
	 * et ne rend pas, en finissant, la place de celui qui l'a reprise.
	 */
	public function testExpiredPlaceIsRetakenAndNotErasedByItsFirstHolder(): void {

		$this->setClock('2001-01-01 12:00:00');

		$placeFirst = ChromeLib::take(ChromeLib::getPlaces(1), 100);

		$this->assertTrue($placeFirst !== NULL, 'la place est prise');
		$this->assertTrue(ChromeLib::take(ChromeLib::getPlaces(1), 100) === NULL, 'tenue, elle ne se reprend pas');

		$this->setClock('2001-01-01 12:01:41');

		$this->assertEquals(0, ChromeLib::countTaken(1), 'son échéance passée, elle ne compte plus');

		$placeSecond = ChromeLib::take(ChromeLib::getPlaces(1), 100);

		$this->assertTrue($placeSecond !== NULL, 'elle se reprend');
		$this->assertEquals($placeFirst[0], $placeSecond[0], 'c\'est la même place');

		ChromeLib::release($placeFirst);

		$this->assertEquals(1, ChromeLib::countTaken(1), 'le premier, en finissant, ne rend pas la place du second');

		ChromeLib::release($placeSecond);

		$this->assertEquals(0, ChromeLib::countTaken(1), 'le second rend la sienne');

	}

	/**
	 * Le verrou qui encadre la prise d'une place, laissé sans échéance par un processus mort entre sa pose et son
	 * expiration, s'efface au bout des essais, et la place se prend alors sous un verrou repris, pas sans lui.
	 */
	public function testDeadMutexIsErasedThenTakenAgain(): void {

		\Cache::redis()->set(ChromeLib::PREFIX.'mutex', 1);

		$start = microtime(TRUE);

		$place = ChromeLib::take(ChromeLib::getPlaces(1), 100);

		$this->assertTrue($place !== NULL, 'la place se prend malgré le verrou laissé');
		$this->assertTrue(microtime(TRUE) - $start >= ChromeLib::MUTEX_ATTEMPTS * ChromeLib::MUTEX_POLL / 1000000, 'après les essais, pas avant');
		$this->assertTrue(\Cache::redis()->get(ChromeLib::PREFIX.'mutex') === FALSE, 'et le verrou repris est rendu');

		ChromeLib::release($place);

	}

	/**
	 * Une tâche planifiée attend sa place au lieu d'être refusée : la place tenue ici se libère seule à son échéance.
	 */
	public function testCronWaitsForItsPlace(): void {

		$place = ChromeLib::take(ChromeLib::getPlaces(1), 2);

		$this->assertTrue($place !== NULL, 'la seule place est tenue pour deux secondes');

		$start = microtime(TRUE);

		$code = ChromeLib::runWaiting(fn() => 5, 1, self::TIMEOUT);

		$this->assertEquals(5, $code, 'la tâche a fini par lancer son rendu');
		$this->assertTrue(microtime(TRUE) - $start >= 1, 'après avoir attendu que la place se libère');
		$this->assertEquals(0, ChromeLib::countTaken(1), 'et rend sa place');

	}

	/**
	 * Une page qui ne finit pas de se charger, sur une instance coupée : `pdf.js` sort en erreur à la durée que
	 * `ChromeLib::run()` lui donne, et ne laisse aucun Chrome derrière lui. Le verrou de l'instance n'a pas de retour :
	 * sa propriété est posée puis remise par réflexion, ce que seul un test se permet. Le Chrome de ce rendu se
	 * reconnait au dossier de son profil, que puppeteer crée sous le dossier temporaire donné ici.
	 */
	public function testEndlessPageIsStoppedWithoutOrphanChrome(): void {

		if($this->assertDecorPresent(is_file('/usr/bin/google-chrome'), 'Chrome installé, que pdf.js lance') === FALSE) {
			return;
		}

		$directory = sys_get_temp_dir().'/zz-chrome-cap-'.random_int(100000, 999999);
		mkdir($directory);

		$file = $this->getDestination();
		$address = 'data:text/html;charset=utf-8,'.rawurlencode('<script>while(true) {}</script>');

		$property = new \ReflectionProperty(MainSetting::class, 'cutOff');
		$initial = $property->getValue();
		$directoryInitial = getenv('TMPDIR');

		$property->setValue(NULL, TRUE);
		putenv('TMPDIR='.$directory);

		$start = microtime(TRUE);

		try {
			$code = PdfLib::execute(['url' => $address, 'destination' => $file], $output);
		} finally {
			$property->setValue(NULL, $initial);
			putenv(($directoryInitial === FALSE) ? 'TMPDIR' : 'TMPDIR='.$directoryInitial);
		}

		$duration = microtime(TRUE) - $start;

		$this->assertEquals(1, $code, 'pdf.js sort en erreur : '.implode(' ', array_slice($output, 0, 3)));
		$this->assertTrue(str_contains(implode(' ', $output), 'stopped after '.MainSetting::CHROME_TIMEOUT.' s'), 'arrêté par son propre minuteur, à la durée de l\'instance');
		$this->assertTrue($duration >= MainSetting::CHROME_TIMEOUT and $duration < MainSetting::CHROME_TIMEOUT + ChromeLib::MARGIN, 'à cette durée, pas avant ni au-delà de ce que timeout lui laisse : '.round($duration, 1).' s');
		$this->assertFalse(is_file($file), 'aucun PDF n\'est écrit');

		$orphans = [];

		foreach(glob('/proc/[0-9]*/cmdline') as $path) {

			// Un processus qui finit entre la liste et la lecture ne se lit plus
			if(str_contains((string)@file_get_contents($path), $directory)) {
				$orphans[] = $path;
			}

		}

		$this->assertEquals([], $orphans, 'aucun Chrome de ce rendu ne reste');
		$this->assertEquals(0, ChromeLib::countTaken(MainSetting::CHROME_MAX), 'la place est rendue');

		$this->deleteDirectory($directory);

	}

	/**
	 * Sur une instance coupée, une page que le serveur refuse (un plafond atteint, une page absente) ne s'imprime
	 * pas : son PDF passerait pour le document demandé.
	 */
	public function testRefusedPageIsNotPrintedWhenCutOff(): void {

		if($this->assertDecorPresent(is_file('/usr/bin/google-chrome'), 'Chrome installé, que pdf.js lance') === FALSE) {
			return;
		}

		$address = \Lime::getUrl().'/zz-chrome-cap-page-absente';

		$headers = @get_headers($address);

		if($this->assertDecorPresent(is_array($headers) and str_contains($headers[0], '404'), 'le site de dev qui répond 404 à '.$address) === FALSE) {
			return;
		}

		$file = $this->getDestination();

		PdfLib::setCutOff(TRUE);

		try {
			$code = PdfLib::execute(['url' => $address, 'destination' => $file], $output);
		} finally {
			PdfLib::setCutOff(FALSE);
		}

		$this->assertEquals(1, $code, 'pdf.js sort en erreur : '.implode(' ', array_slice($output, 0, 3)));
		$this->assertTrue(str_contains(implode(' ', $output), 'status 404'), 'en nommant le statut reçu');
		$this->assertFalse(is_file($file), 'aucun PDF n\'est écrit');

	}

	/**
	 * Le dossier temporaire du cas, avec le profil que Chrome y laisse quand il est tué.
	 */
	private function deleteDirectory(string $directory): void {

		$entries = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach($entries as $entry) {

			if($entry->isDir() and $entry->isLink() === FALSE) {
				rmdir($entry->getPathname());
			} else {
				unlink($entry->getPathname());
			}

		}

		rmdir($directory);

	}

	/**
	 * Le nom que `tempnam()` réserve est un fichier vide sans extension, retiré ici pour ne rien laisser dans /tmp.
	 */
	private function getDestination(): string {

		$reserved = tempnam('/tmp', 'pdf-cap-');
		unlink($reserved);

		return $reserved.'.pdf';

	}

}
?>
