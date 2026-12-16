<?php
namespace security;

/**
 * Le cron des événements d'accès lit le journal Nginx depuis son dernier passage, compte par heure,
 * écrit un événement au seuil et le met à jour ensuite, survit à la rotation, et ne prévient Discord
 * que pour ce qui le mérite.
 *
 * Le journal est un décor écrit dans un répertoire temporaire, au format de la production ; la base
 * est rendue par la transaction, le porteur des salons de l'équipe est retiré pour la durée du test.
 *
 * Lancement : dev/test package=security file=AccessEvent
 */
class AccessEventTest extends \Test {

	const SCANNER = '203.0.113.201';
	const FLOODER = '198.51.100.7';
	const VISITOR = '93.23.16.105';

	private string $directory;
	private string $log;
	private string $logRotated;
	private string $accessDirectorySaved;
	private string $accessLogSaved;
	private string $accessLogRotatedSaved;
	private ?\Closure $teamChannelSender;
	private array $thresholdsSaved;

	public function setUp(): void {

		$this->directory = sys_get_temp_dir().'/security-events-'.uniqid();
		mkdir($this->directory);

		$this->log = $this->directory.'/access.log';
		$this->logRotated = $this->directory.'/access.log.1';

		$this->accessDirectorySaved = SecuritySetting::$accessDirectory;
		$this->accessLogSaved = SecuritySetting::$accessLog;
		$this->accessLogRotatedSaved = SecuritySetting::$accessLogRotated;

		SecuritySetting::$accessDirectory = $this->directory;
		SecuritySetting::$accessLog = $this->log;
		SecuritySetting::$accessLogRotated = $this->logRotated;

		// Des seuils du test, et non ceux de la production : la copie publique reçoit les siens vides, et le test y joue
		// les mêmes cas. Seul testClosedThresholdsRecordNothing() éprouve la liste vide.
		$this->thresholdsSaved = SecuritySetting::$thresholds;
		SecuritySetting::$thresholds = ['scan' => 40, 'flood' => 30, 'error' => 6, 'grey' => 12, 'injection' => 3, 'sensitive' => 8, 'spread' => 6, 'scanner' => 2, 'api' => 60, 'apiSeries' => 8, 'bucketsByHour' => 50, 'ipsByBucket' => 30, 'pathsByBucket' => 300, 'idsByBucket' => 200];

		$this->teamChannelSender = \communication\TeamChannelLib::getSender();
		\communication\TeamChannelLib::setSender(NULL);

		AccessEvent::model()->beginTransaction();

		// Écriture directe sur le modèle : chaque cas compte les événements qu'il crée à partir d'une table vide, et
		// une base de dev rechargée depuis la production en porte déjà. Le Lib n'a rien à valider sur un vidage que le
		// tearDown annule.
		AccessEvent::model()->whereId('>', 0)->delete();

	}

	public function tearDown(): void {

		AccessEvent::model()->rollBack();

		\communication\TeamChannelLib::setSender($this->teamChannelSender);

		SecuritySetting::$accessDirectory = $this->accessDirectorySaved;
		SecuritySetting::$accessLog = $this->accessLogSaved;
		SecuritySetting::$accessLogRotated = $this->accessLogRotatedSaved;
		SecuritySetting::$thresholds = $this->thresholdsSaved;

		foreach(glob($this->directory.'/*') as $file) {
			unlink($file);
		}

		rmdir($this->directory);

	}

	public function testParse(): void {

		$hit = AccessEventLib::parse(self::line(self::VISITOR, '23/Sep/2026:04:12:07', 'www.ouvretaferme.org', 'GET /presentation/faq?onglet=2 HTTP/2.0', 200));

		$this->assertEquals(self::VISITOR, $hit['ip']);
		$this->assertEquals('2026-09-23 04:00:00', $hit['hour']);
		$this->assertEquals('www.ouvretaferme.org', $hit['host']);
		$this->assertEquals('/presentation/faq', $hit['path'], 'la query string ne fait pas partie du chemin');
		$this->assertEquals(200, $hit['status']);

		$this->assertEquals(NULL, AccessEventLib::parse('2001:db8::7 - - [23/Sep/2026:04:12:07 +0200] "www.ouvretaferme.org" "GET / HTTP/2.0" 200 12 "Mozilla/5.0" 0.001'."\n"), 'une adresse IPv6 est ignorée');
		$this->assertEquals(NULL, AccessEventLib::parse("pas une ligne de journal\n"));

		$hit = AccessEventLib::parse(self::line(self::SCANNER, '23/Sep/2026:04:12:07', 'www.ouvretaferme.org', '\x16\x03\x01\x02', 400));
		$this->assertEquals('\x16\x03\x01\x02', $hit['path'], 'une requête sans verbe ni protocole garde son texte pour chemin');

		$hit = AccessEventLib::parse(self::line(self::SCANNER, '23/Sep/2026:04:12:07', str_repeat('h', 150), 'GET /'.str_repeat('p', 300).' HTTP/1.1', 404));
		$this->assertEquals(AccessEventLib::HOST_LENGTH, mb_strlen($hit['host']));
		$this->assertEquals(AccessEventLib::PATH_LENGTH, mb_strlen($hit['path']));

	}

	public function testNotConfigured(): void {

		SecuritySetting::$accessDirectory = '';

		file_put_contents($this->log, self::scan(self::threshold(AccessEvent::SCAN), '04'));

		$this->assertEquals(NULL, AccessEventLib::collect());
		$this->assertEquals(0, $this->count());
		$this->assertFalse(is_file($this->directory.'/'.AccessEventLib::CURSOR));

	}

	public function testNoLog(): void {

		$this->assertEquals(0, AccessEventLib::collect());
		$this->assertEquals(0, $this->count());

	}

	public function testScanBelowThenAtThreshold(): void {

		file_put_contents($this->log, self::scan(self::threshold(AccessEvent::SCAN) - 1, '04'));

		$this->assertEquals(self::threshold(AccessEvent::SCAN) - 1, AccessEventLib::collect());
		$this->assertEquals(0, $this->count(), 'sous le seuil, rien ne s\'écrit');

		file_put_contents($this->log, self::line(self::SCANNER, '23/Sep/2026:04:59:59', 'www.ouvretaferme.org', 'GET /wp-login.php HTTP/1.1', 404), FILE_APPEND);

		$this->assertEquals(1, AccessEventLib::collect(), 'le second passage ne lit que la ligne ajoutée');
		$this->assertEquals(1, $this->count());

		$e = $this->getOne();

		$this->assertEquals(AccessEvent::SCAN, $e['type']);
		$this->assertEquals(self::SCANNER, $e['ip']);
		$this->assertEquals('2026-09-23 04:00:00', $e['hour']);
		$this->assertEquals(self::threshold(AccessEvent::SCAN), $e['count']);
		$this->assertEquals('www.ouvretaferme.org', $e['host'], 'le dernier hôte vu');
		$this->assertEquals('/wp-login.php', $e['path'], 'le dernier chemin vu');
		$this->assertEquals(404, $e['status']);
		$this->assertEquals(2, $e['hosts'], 'les hôtes distincts sur l\'heure, dont celui de la dernière ligne');
		$this->assertEquals(self::threshold(AccessEvent::SCAN), $e['paths'], 'un chemin distinct par ligne');
		$this->assertEquals(0, $e['refused'], 'aucune réponse rendue par Nginx seul');

	}

	public function testRefusedByNginxIsStillAScan(): void {

		$lines = '';

		for($i = 0; $i < self::threshold(AccessEvent::SCAN); $i++) {
			$lines .= self::line(self::SCANNER, '23/Sep/2026:04:'.sprintf('%02d', $i % 60).':'.sprintf('%02d', $i % 60), 'www.ouvretaferme.org', 'GET /wp-admin/setup-config.php HTTP/1.1', 444);
		}

		file_put_contents($this->log, $lines);

		$this->assertEquals(self::threshold(AccessEvent::SCAN), AccessEventLib::collect());
		// Borné à l'adresse du décor, et non `count()` comme ses voisins : la table porte les
		// événements de la base de développement, qui est une copie de production
		$cAccessEvent = AccessEvent::model()
			->select(AccessEvent::getSelection())
			->whereIp(self::SCANNER)
			->whereHour('2026-09-23 04:00:00')
			->getCollection();

		$this->assertEquals(1, $cAccessEvent->count(), 'un chemin que scan.cfg refuse reste compté, Nginx journalisant son 444 et 444 étant un 4xx');

		$e = $cAccessEvent->first();

		$this->assertEquals(AccessEvent::SCAN, $e['type']);
		$this->assertEquals(444, $e['status'], 'le statut du refus, et non celui d\'une page d\'erreur que PHP n\'a pas rendue');
		$this->assertEquals('/wp-admin/setup-config.php', $e['path'], 'le chemin refusé reste visible sur l\'écran de surveillance');

		$this->assertEquals(self::threshold(AccessEvent::SCAN), AccessEventLib::readCursor()['buckets']['scan|2026-09-23 04:00:00|'.self::SCANNER]['refused'], 'le seau compte ses 444, que l\'alerte écarte');

	}

	/**
	 * Un seau mêlé ne compte comme refusé que ce que Nginx rend seul, le 444 et le 400 d'une requête
	 * illisible : un 404 a atteint PHP, un 400 sur un chemin aussi.
	 */
	public function testRefusedCountsWhatNginxAnswersAlone(): void {

		$lines = self::scan(3, '04');

		for($i = 0; $i < 2; $i++) {
			$lines .= self::line(self::SCANNER, '23/Sep/2026:04:30:0'.$i, 'www.ouvretaferme.org', 'GET /wordpress/ HTTP/1.1', 444);
		}

		$lines .= self::line(self::SCANNER, '23/Sep/2026:04:31:00', 'www.ouvretaferme.org', '-', 400);
		$lines .= self::line(self::SCANNER, '23/Sep/2026:04:31:01', 'www.ouvretaferme.org', 'GET /shop/?page=x HTTP/1.1', 400);

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$bucket = AccessEventLib::readCursor()['buckets']['scan|2026-09-23 04:00:00|'.self::SCANNER];

		$this->assertEquals(7, $bucket['count']);
		$this->assertEquals(3, $bucket['refused'], 'les deux 444 et le 400 sans requête lisible');

	}

	/**
	 * Un curseur écrit avant le compte des refus se relit sans lever : le seau ouvert reprend à zéro
	 * refus, et le passage suivant y ajoute les siens.
	 */
	public function testCursorWithoutRefusedIsRead(): void {

		file_put_contents($this->log, '');

		AccessEventLib::writeCursor([
			'inode' => fileinode($this->log),
			'offset' => 0,
			'latestHour' => '2026-09-23 04:00:00',
			'buckets' => [
				'scan|2026-09-23 04:00:00|'.self::SCANNER => ['type' => AccessEvent::SCAN, 'hour' => '2026-09-23 04:00:00', 'ip' => self::SCANNER, 'count' => 7, 'id' => NULL, 'notified' => FALSE, 'hosts' => [], 'paths' => []],
			],
		]);

		file_put_contents($this->log, self::line(self::SCANNER, '23/Sep/2026:04:40:00', 'www.ouvretaferme.org', 'GET /wordpress/ HTTP/1.1', 444));

		$this->assertEquals(1, AccessEventLib::collect());

		$bucket = AccessEventLib::readCursor()['buckets']['scan|2026-09-23 04:00:00|'.self::SCANNER];

		$this->assertEquals(8, $bucket['count']);
		$this->assertEquals(1, $bucket['refused']);

	}

	public function testScanUpdatesUntilTheHourEnds(): void {

		file_put_contents($this->log, self::scan(self::threshold(AccessEvent::SCAN), '04'));
		AccessEventLib::collect();

		file_put_contents($this->log, self::scan(50, '04', 1000), FILE_APPEND);
		AccessEventLib::collect();

		$this->assertEquals(1, $this->count(), 'le même seau met à jour l\'événement, il n\'en crée pas un second');
		$this->assertEquals(self::threshold(AccessEvent::SCAN) + 50, $this->getOne()['count']);

		file_put_contents($this->log, self::scan(self::threshold(AccessEvent::SCAN), '05'), FILE_APPEND);
		AccessEventLib::collect();

		$this->assertEquals(2, $this->count(), 'l\'heure suivante ouvre un nouvel événement');

	}

	public function testHoursAreSeparated(): void {

		file_put_contents($this->log, self::scan(self::threshold(AccessEvent::SCAN) - 1, '04').self::scan(self::threshold(AccessEvent::SCAN) - 1, '05'));
		AccessEventLib::collect();

		$this->assertEquals(0, $this->count(), 'deux heures sous le seuil ne s\'additionnent pas');

	}

	public function testFloodIsNotAScan(): void {

		$lines = '';

		for($i = 0; $i < self::threshold(AccessEvent::FLOOD); $i++) {
			$lines .= self::line(self::FLOODER, '23/Sep/2026:04:00:'.sprintf('%02d', $i % 60), 'www.ouvretaferme.org', 'GET /ferme/6436/vente HTTP/2.0', 429);
		}

		$lines .= self::scan(self::threshold(AccessEvent::SCAN) - 1, '04', 0, self::FLOODER);

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$this->assertEquals(1, $this->count(), 'les 429 ne comptent pas dans le balayage de la même adresse');

		$e = $this->getOne();

		$this->assertEquals(AccessEvent::FLOOD, $e['type']);
		$this->assertEquals(self::FLOODER, $e['ip']);
		$this->assertEquals(self::threshold(AccessEvent::FLOOD), $e['count']);
		$this->assertEquals(429, $e['status']);
		$this->assertEquals('/ferme/6436/vente', $e['path']);
		$this->assertEquals(NULL, $e['hosts']);
		$this->assertEquals(NULL, $e['paths']);

	}

	public function testErrorByHostAndPath(): void {

		$lines = '';

		for($i = 0; $i < self::threshold(AccessEvent::ERROR) - 1; $i++) {
			$lines .= self::line('93.23.16.'.($i + 1), '23/Sep/2026:09:0'.($i % 10).':00', 'demo.ouvretaferme.org', 'POST /ferme/6436/caisse HTTP/2.0', 502);
		}

		$lines .= self::line(self::VISITOR, '23/Sep/2026:09:30:00', 'demo.ouvretaferme.org', 'POST /ferme/6436/vente HTTP/2.0', 502);

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$this->assertEquals(0, $this->count(), 'un autre chemin du même hôte ne compte pas avec');

		file_put_contents($this->log, self::line(self::VISITOR, '23/Sep/2026:09:31:00', 'demo.ouvretaferme.org', 'POST /ferme/6436/caisse?x=1 HTTP/2.0', 500), FILE_APPEND);
		AccessEventLib::collect();

		$this->assertEquals(1, $this->count());

		$e = $this->getOne();

		$this->assertEquals(AccessEvent::ERROR, $e['type']);
		$this->assertEquals(NULL, $e['ip'], 'une route en erreur n\'a pas d\'adresse');
		$this->assertEquals('demo.ouvretaferme.org', $e['host']);
		$this->assertEquals('/ferme/6436/caisse', $e['path']);
		$this->assertEquals(500, $e['status'], 'le dernier statut vu');
		$this->assertEquals(self::threshold(AccessEvent::ERROR), $e['count']);

	}

	public function testIncompleteLastLineWaitsForTheNextPass(): void {

		$complete = self::scan(self::threshold(AccessEvent::SCAN) - 1, '04');
		$partial = rtrim(self::line(self::SCANNER, '23/Sep/2026:04:59:59', 'www.ouvretaferme.org', 'GET /wp-login.php HTTP/1.1', 404));

		file_put_contents($this->log, $complete.$partial);

		$this->assertEquals(self::threshold(AccessEvent::SCAN) - 1, AccessEventLib::collect(), 'la ligne en cours d\'écriture n\'est pas lue');
		$this->assertEquals(0, $this->count());

		file_put_contents($this->log, "\n", FILE_APPEND);

		$this->assertEquals(1, AccessEventLib::collect(), 'complétée, elle est lue une fois');
		$this->assertEquals(1, $this->count());

	}

	public function testRotation(): void {

		file_put_contents($this->log, self::scan(60, '04'));
		AccessEventLib::collect();

		file_put_contents($this->log, self::scan(20, '04', 100), FILE_APPEND);

		rename($this->log, $this->logRotated);
		file_put_contents($this->log, self::scan(20, '04', 200));

		$this->assertEquals(40, AccessEventLib::collect(), 'la fin du journal tourné puis le nouveau journal depuis le début');
		$this->assertEquals(1, $this->count());
		$this->assertEquals(100, $this->getOne()['count']);

		file_put_contents($this->log, self::scan(5, '04', 300), FILE_APPEND);

		$this->assertEquals(5, AccessEventLib::collect(), 'le curseur suit le nouveau journal');
		$this->assertEquals(105, $this->getOne()['count']);

	}

	public function testTruncatedLogIsReadFromTheStart(): void {

		file_put_contents($this->log, self::scan(60, '04'));
		AccessEventLib::collect();

		file_put_contents($this->log, self::scan(40, '04', 100));

		$this->assertEquals(40, AccessEventLib::collect(), 'un journal plus court que la position gardée est relu depuis le début');
		$this->assertEquals(1, $this->count());

	}

	public function testCursorIsAtomicAndPruned(): void {

		file_put_contents($this->log, self::scan(10, '04').self::scan(10, '06'));
		AccessEventLib::collect();

		$cursor = AccessEventLib::readCursor();

		$this->assertEquals(fileinode($this->log), $cursor['inode']);
		$this->assertEquals(filesize($this->log), $cursor['offset']);
		$this->assertEquals('2026-09-23 06:00:00', $cursor['latestHour']);
		$this->assertEquals(['2026-09-23 06:00:00'], array_values(array_unique(array_column($cursor['buckets'], 'hour'))), 'les seaux de plus d\'une heure avant la dernière ligne sont oubliés');
		$this->assertTrue(isset($cursor['buckets']['scan|2026-09-23 06:00:00|'.self::SCANNER]));
		$this->assertFalse(is_file(AccessEventLib::getCursorFile().'.new'));

	}

	public function testGetIpById(): void {

		$lines = '';

		for($i = 0; $i < self::threshold(AccessEvent::FLOOD); $i++) {
			$lines .= self::line(self::FLOODER, '23/Sep/2026:04:00:'.sprintf('%02d', $i % 60), 'www.ouvretaferme.org', 'GET /ferme/6436/vente HTTP/2.0', 429);
		}

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$eAccessEvent = $this->getOne();

		$this->assertEquals(self::FLOODER, AccessEventLib::getIpById($eAccessEvent['id']), 'le lien de l\'alerte retrouve l\'adresse derrière l\'authentification');
		$this->assertEquals(NULL, AccessEventLib::getIpById(NULL), 'un écran ouvert sans identifiant ne filtre rien');
		$this->assertEquals(NULL, AccessEventLib::getIpById($eAccessEvent['id'] + 1000), 'un événement purgé non plus');

	}

	public function testGetAll(): void {

		$lines = self::scan(self::threshold(AccessEvent::SCAN), '04');

		for($i = 0; $i < self::threshold(AccessEvent::FLOOD); $i++) {
			$lines .= self::line(self::FLOODER, '23/Sep/2026:05:00:'.sprintf('%02d', $i % 60), 'www.ouvretaferme.org', 'GET /ferme/6436/vente HTTP/2.0', 429);
		}

		for($i = 0; $i < self::threshold(AccessEvent::ERROR); $i++) {
			$lines .= self::line(self::VISITOR, '23/Sep/2026:09:0'.($i % 10).':00', 'demo.ouvretaferme.org', 'POST /ferme/6436/caisse HTTP/2.0', 502);
		}

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		[$cAccessEvent, $nAccessEvent] = AccessEventLib::getAll(self::search([]), 0);
		$this->assertEquals(3, $nAccessEvent);
		$this->assertEquals([AccessEvent::ERROR, AccessEvent::FLOOD, AccessEvent::SCAN], array_values($cAccessEvent->getColumn('type')), 'du plus récent au plus ancien');

		[$cAccessEvent, $nAccessEvent] = AccessEventLib::getAll(self::search(['type' => AccessEvent::FLOOD]), 0);
		$this->assertEquals(1, $nAccessEvent);
		$this->assertEquals(self::FLOODER, $cAccessEvent->first()['ip']);

		[$cAccessEvent, $nAccessEvent] = AccessEventLib::getAll(self::search(['ip' => self::SCANNER]), 0);
		$this->assertEquals(1, $nAccessEvent);
		$this->assertEquals(AccessEvent::SCAN, $cAccessEvent->first()['type']);

		[$cAccessEvent, $nAccessEvent] = AccessEventLib::getAll(self::search(['host' => 'demo']), 0);
		$this->assertEquals(1, $nAccessEvent);
		$this->assertEquals(AccessEvent::ERROR, $cAccessEvent->first()['type']);

		[$cAccessEvent, $nAccessEvent] = AccessEventLib::getAll(self::search(['from' => '2026-09-24']), 0);
		$this->assertEquals(0, $nAccessEvent);

		[$cAccessEvent, $nAccessEvent] = AccessEventLib::getAll(self::search(['from' => '2026-09-23', 'to' => '2026-09-23']), 0);
		$this->assertEquals(3, $nAccessEvent, 'la borne « au » inclut la journée entière');

		[$cAccessEvent, $nAccessEvent] = AccessEventLib::getAll(self::search(['to' => '2026-09-22']), 0);
		$this->assertEquals(0, $nAccessEvent);

	}

	public function testClean(): void {

		$old = date('d/M/Y', strtotime('-'.(AccessEventLib::KEEP_DAYS + 1).' days'));
		$recent = date('d/M/Y', strtotime('-1 day'));

		$lines = '';

		for($i = 0; $i < self::threshold(AccessEvent::SCAN); $i++) {
			$lines .= self::line(self::SCANNER, $old.':04:00:00', 'www.ouvretaferme.org', 'GET /old-'.$i.' HTTP/1.1', 404);
		}

		for($i = 0; $i < self::threshold(AccessEvent::SCAN); $i++) {
			$lines .= self::line(self::SCANNER, $recent.':04:00:00', 'www.ouvretaferme.org', 'GET /recent-'.$i.' HTTP/1.1', 404);
		}

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$this->assertEquals(2, $this->count());

		AccessEventLib::clean();

		$this->assertEquals(1, $this->count(), 'l\'événement de plus de KEEP_DAYS jours est purgé');

	}

	/**
	 * La copie publique reçoit les seuils vides : aucun type n'y est relevé, et aucun seau ne s'ouvre.
	 */
	public function testClosedThresholdsRecordNothing(): void {

		SecuritySetting::$thresholds = [];

		file_put_contents($this->log, self::scan(500, '04').self::line(self::SCANNER, '23/Sep/2026:05:00:00', 'www.ouvretaferme.org', 'GET / HTTP/1.1', 200, 'sqlmap/1.7'));

		$this->assertEquals(501, AccessEventLib::collect());
		$this->assertEquals(0, $this->count());
		$this->assertEquals([], AccessEventLib::readCursor()['buckets']);

	}

	public function testScannerNamesItsTool(): void {

		$lines = self::line(self::SCANNER, '23/Sep/2026:04:00:00', 'www.ouvretaferme.org', 'GET /presentation HTTP/1.1', 200, 'sqlmap/1.7.2#stable (https://sqlmap.org)');
		$lines .= self::line(self::SCANNER, '23/Sep/2026:04:00:01', 'www.ouvretaferme.org', 'GET /presentation HTTP/1.1', 200, 'sqlmap/1.7.2#stable (https://sqlmap.org)');
		$lines .= self::line(self::VISITOR, '23/Sep/2026:04:00:01', 'api.ouvretaferme.org', 'GET /0.1beta/zoneList HTTP/1.1', 200, 'python-httpx/0.27.0');
		$lines .= self::line(self::VISITOR, '23/Sep/2026:04:00:02', 'api.ouvretaferme.org', 'GET /0.1beta/zoneList HTTP/1.1', 200, 'python-httpx/0.27.0');

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$cAccessEvent = $this->getByType(AccessEvent::SCANNER);

		$this->assertEquals(1, $cAccessEvent->count(), 'python-httpx, client de l\'API, n\'est pas un outil d\'attaque');

		$e = $cAccessEvent->first();

		$this->assertEquals(self::SCANNER, $e['ip']);
		$this->assertEquals('sqlmap', $e['tool'], 'le nom de la liste, jamais l\'agent');
		$this->assertEquals(200, $e['status'], 'tous les statuts comptent, un 200 compris');

	}

	public function testApiVolume(): void {

		$lines = '';

		for($i = 0; $i < self::threshold(AccessEvent::API) - 1; $i++) {
			$lines .= self::api(self::SCANNER, $i, 'GET /0.1beta/zoneList HTTP/1.1', 200);
		}

		$lines .= self::api(self::SCANNER, 900, 'GET /0.1beta/zoneList HTTP/1.1', 444);

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$this->assertEquals(0, $this->getByType(AccessEvent::API)->count(), 'un appel sous le seuil, et une ligne que Nginx a refusée seul ne compte pas');

		file_put_contents($this->log, self::api(self::SCANNER, 901, 'GET /0.1beta/zoneList HTTP/1.1', 429), FILE_APPEND);
		AccessEventLib::collect();

		$cAccessEvent = $this->getByType(AccessEvent::API);

		$this->assertEquals(1, $cAccessEvent->count(), 'un 429 de nginx compte dans le volume');
		$this->assertEquals(self::threshold(AccessEvent::API), $cAccessEvent->first()['count']);
		$this->assertEquals(NULL, $cAccessEvent->first()['paths'], 'un volume sans série ne porte pas d\'identifiants');

	}

	public function testApiSeries(): void {

		$series = self::threshold('apiSeries');

		// La moitié des identifiants en 404 : une série
		file_put_contents($this->log, self::series(self::SCANNER, $series, intdiv($series, 2), 404));
		AccessEventLib::collect();

		$cAccessEvent = $this->getByType(AccessEvent::API);

		$this->assertEquals(1, $cAccessEvent->count());

		$e = $cAccessEvent->first();

		$this->assertEquals($series, $e['count'], 'count dit les appels du seau, sous le seuil de volume');
		$this->assertEquals($series, $e['paths'], 'les identifiants distincts de la série');
		$this->assertEquals('sale', $e['path'], 'la ressource, jamais un identifiant');

		// Un de moins en 404, puis la moitié en 429 : ni l'un ni l'autre
		file_put_contents($this->log, self::series(self::FLOODER, $series, intdiv($series, 2) - 1, 404).self::series(self::VISITOR, $series, intdiv($series, 2), 429), FILE_APPEND);
		AccessEventLib::collect();

		$this->assertEquals(1, $this->getByType(AccessEvent::API)->count(), 'moins de la moitié en 4xx, ou des 429, ne font pas une série');

	}

	public function testInjection(): void {

		$lines = self::line(self::SCANNER, '23/Sep/2026:04:00:00', 'www.ouvretaferme.org', 'GET /shop?id=1%2527%2520union%2520select%25201 HTTP/1.1', 200);
		$lines .= self::line(self::SCANNER, '23/Sep/2026:04:00:01', 'www.ouvretaferme.org', 'GET /%2e%2e/%2e%2e/etc/passwd HTTP/1.1', 404);
		$lines .= self::line(self::SCANNER, '23/Sep/2026:04:00:03', 'www.ouvretaferme.org', 'GET /file.php%2500.jpg HTTP/1.1', 404);
		$lines .= self::line(self::VISITOR, '23/Sep/2026:04:00:02', 'www.ouvretaferme.org', 'GET /presentation/faq?onglet=2 HTTP/1.1', 200);

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$cAccessEvent = $this->getByType(AccessEvent::INJECTION);

		$this->assertEquals(1, $cAccessEvent->count());
		$this->assertEquals(self::SCANNER, $cAccessEvent->first()['ip']);
		$this->assertEquals(3, $cAccessEvent->first()['count'], 'une charge encodée deux fois se lit');
		$this->assertEquals(1, $cAccessEvent->first()['successes'], 'celle qui a reçu un 2xx');

	}

	/**
	 * Une suite de commentaires entre deux mots ne fait pas lever le motif, quelle que soit sa longueur : une ligne
	 * qu'il ne saurait pas lire jusqu'au bout ne doit pas cacher la charge qu'elle porte plus loin.
	 */
	public function testInjectionHostileInput(): void {

		$this->assertTrue(AccessEventLib::isInjection('/shop?q=union/**/select'));
		$this->assertTrue(AccessEventLib::isInjection('/shop?q=union'.str_repeat('/**/', 20).'x&f=../../etc/passwd'), 'vingt commentaires, puis une remontée de répertoires');
		$this->assertTrue(AccessEventLib::isInjection('/shop?q=union'.str_repeat('/**/', 1000).'select'), 'mille commentaires, puis select');
		$this->assertTrue(AccessEventLib::isInjection('/shop?q=union'.str_repeat('/**/', 1000).'x&f=../../etc/passwd'));
		$this->assertEquals(PREG_NO_ERROR, preg_last_error(), 'le motif lit la ligne jusqu\'au bout');
		$this->assertTrue(AccessEventLib::isInjection('/shop?q=1/**/or/*a*b*/1=1'), 'un commentaire qui porte des étoiles');
		$this->assertTrue(AccessEventLib::isInjection('/file.php%00.jpg'), 'l\'octet nul, une fois décodé');
		$this->assertTrue(AccessEventLib::isInjection('/file.php%2500.jpg'), 'l\'octet nul, décodé deux fois');
		$this->assertFalse(AccessEventLib::isInjection('/shop?q=union'.str_repeat('/**/', 1000).'x'), 'des commentaires sans charge');
		$this->assertFalse(AccessEventLib::isInjection('/presentation/faq?onglet=2'));

	}

	public function testSensitive(): void {

		$lines = '';

		for($i = 0; $i < self::threshold(AccessEvent::SENSITIVE); $i++) {
			$lines .= self::line(self::SCANNER, '23/Sep/2026:04:00:'.sprintf('%02d', $i), 'www.ouvretaferme.org', 'POST /user/log:in HTTP/1.1', ($i % 2 === 0) ? 401 : 429);
		}

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$cAccessEvent = $this->getByType(AccessEvent::SENSITIVE);

		$this->assertEquals(1, $cAccessEvent->count(), 'des 4xx et des 429 sur la connexion');
		$this->assertEquals(self::threshold(AccessEvent::SENSITIVE), $cAccessEvent->first()['count']);

	}

	public function testSpread(): void {

		$lines = '';

		for($i = 0; $i < self::threshold(AccessEvent::SPREAD); $i++) {
			$lines .= self::line('198.51.100.'.($i + 1), '23/Sep/2026:04:00:'.sprintf('%02d', $i), 'www.ouvretaferme.org', 'GET /.env HTTP/1.1', 444);
		}

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$cAccessEvent = $this->getByType(AccessEvent::SPREAD);

		$this->assertEquals(1, $cAccessEvent->count());
		$this->assertEquals(NULL, $cAccessEvent->first()['ip'], 'un chemin balayé n\'a pas d\'adresse');
		$this->assertEquals(self::threshold(AccessEvent::SPREAD), $cAccessEvent->first()['ips']);
		$this->assertEquals('/.env', $cAccessEvent->first()['path']);

	}

	/**
	 * Un balayage resté sous le seuil s'écrit en zone grise à la clôture de son heure, une fois, et pas en dessous du
	 * seuil de la zone grise.
	 */
	public function testGreyIsWrittenWhenTheHourCloses(): void {

		file_put_contents($this->log, self::scan(self::threshold(AccessEvent::GREY), '04').self::scan(self::threshold(AccessEvent::GREY) - 1, '04', 0, self::FLOODER));
		AccessEventLib::collect();

		$this->assertEquals(0, $this->getByType(AccessEvent::GREY)->count(), 'l\'heure n\'est pas close');

		file_put_contents($this->log, self::line(self::VISITOR, '23/Sep/2026:06:00:00', 'www.ouvretaferme.org', 'GET / HTTP/1.1', 200), FILE_APPEND);
		AccessEventLib::collect();

		$cAccessEvent = $this->getByType(AccessEvent::GREY);

		$this->assertEquals(1, $cAccessEvent->count(), 'une adresse au seuil de la zone grise, l\'autre en dessous');
		$this->assertEquals(self::SCANNER, $cAccessEvent->first()['ip']);
		$this->assertEquals(self::threshold(AccessEvent::GREY), $cAccessEvent->first()['count']);

		file_put_contents($this->log, self::line(self::VISITOR, '23/Sep/2026:07:00:00', 'www.ouvretaferme.org', 'GET / HTTP/1.1', 200), FILE_APPEND);
		AccessEventLib::collect();

		$this->assertEquals(1, $this->getByType(AccessEvent::GREY)->count(), 'une seule fois');
		$this->assertEquals(0, $this->getByType(AccessEvent::SCAN)->count(), 'sous le seuil d\'un balayage');

	}

	/**
	 * Au-delà du plafond de seaux par heure, une adresse n'ouvre plus de seau `SCANNER` ni `API` : la ligne se compte
	 * dans le curseur, et le résumé le dit.
	 */
	public function testBucketsAreCappedByHour(): void {

		SecuritySetting::$thresholds['bucketsByHour'] = 2;

		$lines = '';

		foreach(['198.51.100.1', '198.51.100.2', '198.51.100.3'] as $ip) {
			$lines .= self::line($ip, '23/Sep/2026:04:00:00', 'www.ouvretaferme.org', 'GET / HTTP/1.1', 200, 'nuclei');
			$lines .= self::line($ip, '23/Sep/2026:04:00:02', 'www.ouvretaferme.org', 'GET / HTTP/1.1', 200, 'nuclei');
			$lines .= self::line($ip, '23/Sep/2026:04:00:01', 'api.ouvretaferme.org', 'GET /0.1beta/zoneList HTTP/1.1', 200);
		}

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$this->assertEquals(2, $this->getByType(AccessEvent::SCANNER)->count());
		$this->assertEquals(['2026-09-23' => [AccessEvent::SCANNER => 2, AccessEvent::API => 1]], AccessEventLib::readCursor()['capped']);

		$summary = AccessEventLib::getSummary('2026-09-23');

		$this->assertEquals([AccessEvent::SCANNER => 2, AccessEvent::API => 1], $summary['capped']);
		$this->assertTrue(str_contains(AccessEventLib::getSummaryMessage('2026-09-23', $summary), 'Le plafond de seaux a écarté des lignes, 2 sur les outils d\'attaque, 1 sur les requêtages inhabituels de l\'API.'));

	}

	/**
	 * Un seau garde ses chemins, ses hôtes, ses adresses et ses identifiants jusqu'à un plafond : la ligne compte encore,
	 * la valeur neuve qu'elle n'ajoute pas se compte dans le curseur, et le résumé le dit. Le plafond des identifiants
	 * borne aussi les ressources de l'API, qu'un client nomme comme il veut.
	 */
	public function testBucketValuesAreCapped(): void {

		SecuritySetting::$thresholds['pathsByBucket'] = 3;
		SecuritySetting::$thresholds['ipsByBucket'] = 2;
		SecuritySetting::$thresholds['idsByBucket'] = 3;

		$lines = self::scan(5, '04');
		$lines .= self::line(self::SCANNER, '23/Sep/2026:04:20:00', 'tiers.exemple', 'GET /probe-0 HTTP/1.1', 404);
		$lines .= self::line(self::SCANNER, '23/Sep/2026:04:20:01', 'quart.exemple', 'GET /probe-0 HTTP/1.1', 404);

		foreach(['198.51.100.1', '198.51.100.2', '198.51.100.3', '198.51.100.4'] as $i => $ip) {
			$lines .= self::line($ip, '23/Sep/2026:04:10:0'.$i, 'www.ouvretaferme.org', 'GET /.env HTTP/1.1', 404);
		}

		for($i = 0; $i < 5; $i++) {
			$lines .= self::api(self::FLOODER, $i, 'GET /0.1beta/resource'.chr(97 + $i).'/1 HTTP/1.1', 404);
		}

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$cursor = AccessEventLib::readCursor();

		$scan = $cursor['buckets']['scan|2026-09-23 04:00:00|'.self::SCANNER];
		$this->assertEquals(7, $scan['count'], 'une ligne au-delà du plafond compte encore');
		$this->assertEquals(3, count($scan['paths']));
		$this->assertEquals(3, count($scan['hosts']), 'quatre hôtes, dont un au-delà du plafond');

		$spread = $cursor['buckets']['spread|2026-09-23 04:00:00|www.ouvretaferme.org|/.env'];
		$this->assertEquals(2, count($spread['ips']));

		$api = $cursor['buckets']['api|2026-09-23 04:00:00|'.self::FLOODER];
		$this->assertEquals(5, $api['count']);
		$this->assertEquals(3, count($api['resources']), 'une ressource neuve au-delà du plafond n\'ouvre pas d\'entrée');
		$this->assertEquals(3, $api['ids']);

		// Deux chemins de trop pour chaque balayage, celui du décor et celui des 404 de l'API, et un hôte de trop
		$this->assertEquals(['2026-09-23' => ['pathsByBucket' => 2 + 2 + 1, 'ipsByBucket' => 2, 'idsByBucket' => 2]], $cursor['capped']);

		$summary = AccessEventLib::getSummary('2026-09-23');

		$this->assertTrue(str_contains(AccessEventLib::getSummaryMessage('2026-09-23', $summary), 'Des seaux pleins ont écarté des valeurs neuves, 5 sur les chemins et les hôtes des balayages, 2 sur les adresses des chemins balayés, 2 sur les identifiants de l\'API.'));

	}

	/**
	 * Une série de l'API, une fois jugée, reste une série jusqu'à la clôture de son heure, même diluée ensuite par des
	 * appels qui réussissent, et l'événement suit le compte du seau.
	 */
	public function testApiSeriesIsKept(): void {

		$series = self::threshold('apiSeries');

		file_put_contents($this->log, self::series(self::SCANNER, $series, intdiv($series, 2), 404));
		AccessEventLib::collect();

		$lines = '';

		for($i = 0; $i < self::threshold(AccessEvent::API); $i++) {
			$lines .= self::api(self::SCANNER, 100 + $i, 'GET /0.1beta/sale/1000 HTTP/1.1', 200);
		}

		file_put_contents($this->log, $lines, FILE_APPEND);
		AccessEventLib::collect();

		$cAccessEvent = $this->getByType(AccessEvent::API);

		$this->assertEquals(1, $cAccessEvent->count());

		$e = $cAccessEvent->first();

		$this->assertEquals($series + self::threshold(AccessEvent::API), $e['count'], 'l\'événement suit le seau');
		$this->assertEquals('sale', $e['path'], 'la ressource de la série');
		$this->assertEquals($series, $e['paths'], 'les identifiants de la série, gardés');

	}

	/**
	 * Le résumé dit à part le volume de l'API et ses séries.
	 */
	public function testSummarySeparatesApiVolumeAndSeries(): void {

		$lines = self::series(self::SCANNER, self::threshold('apiSeries'), intdiv(self::threshold('apiSeries'), 2), 404);

		for($i = 0; $i < self::threshold(AccessEvent::API); $i++) {
			$lines .= self::api(self::FLOODER, $i, 'GET /0.1beta/zoneList HTTP/1.1', 200);
		}

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$summary = AccessEventLib::getSummary('2026-09-23');

		$this->assertEquals(2, $summary['events'][AccessEvent::API]);
		$this->assertEquals(1, $summary['apiSeries']);
		$this->assertTrue(str_contains(AccessEventLib::getSummaryMessage('2026-09-23', $summary), '1 requêtage inhabituel de l\'API, 1 série d\'identifiants lue sur l\'API'));

	}

	public function testSummary(): void {

		$lines = self::scan(self::threshold(AccessEvent::SCAN) + 5, '04');

		for($i = 0; $i < 5; $i++) {
			$lines .= self::line(self::SCANNER, '23/Sep/2026:04:59:'.sprintf('%02d', $i), 'www.ouvretaferme.org', 'GET /wordpress/ HTTP/1.1', 444);
		}

		$lines .= self::line(self::FLOODER, '23/Sep/2026:05:00:00', 'www.ouvretaferme.org', 'GET / HTTP/1.1', 200, 'nikto');
		$lines .= self::line(self::FLOODER, '23/Sep/2026:05:00:01', 'www.ouvretaferme.org', 'GET / HTTP/1.1', 200, 'nikto');
		$lines .= self::line(self::VISITOR, '24/Sep/2026:05:00:00', 'www.ouvretaferme.org', 'GET / HTTP/1.1', 200, 'nikto');
		$lines .= self::line(self::VISITOR, '24/Sep/2026:05:00:01', 'www.ouvretaferme.org', 'GET / HTTP/1.1', 200, 'nikto');

		file_put_contents($this->log, $lines);
		AccessEventLib::collect();

		$summary = AccessEventLib::getSummary('2026-09-23');

		$this->assertEquals(1, $summary['events'][AccessEvent::SCAN]);
		$this->assertEquals(1, $summary['events'][AccessEvent::SCANNER], 'le lendemain n\'est pas compté');
		$this->assertEquals(self::threshold(AccessEvent::SCAN) + 5, $summary['reached'], 'les réponses qui ont atteint PHP, sans les 444');

		$this->assertEquals('🛡️ Le 23/09, le journal d\'accès compte 1 balayage, 1 outil d\'attaque. Le plus gros balayage a envoyé '.(self::threshold(AccessEvent::SCAN) + 5).' réponses à PHP. '.\Lime::getUrl().'/security/admin/access?from=2026-09-23&to=2026-09-23', AccessEventLib::getSummaryMessage('2026-09-23', $summary));
		$this->assertEquals('🛡️ Le 22/09, le journal d\'accès ne compte aucun événement. '.\Lime::getUrl().'/security/admin/access?from=2026-09-22&to=2026-09-22', AccessEventLib::getSummaryMessage('2026-09-22', AccessEventLib::getSummary('2026-09-22')));

	}

	/**
	 * Discord n'est déclaré destinataire dans aucun des deux documents que l'article 13 du RGPD oblige à tenir, et son
	 * salon ne purge rien : aucune adresse ne traverse le résumé, même écrite là où un attaquant la met, dans un chemin
	 * ou un hôte, et aucune chaîne du journal non plus.
	 */
	public function testSummaryHasNoIp(): void {

		$ip = '203.0.113.77';

		foreach(AccessEvent::model()->getPropertyEnum('type') as $type) {

			// Écrit par le Lib, sans build() : le décor pose ce que le cron écrirait, une adresse dans chaque texte.
			AccessEventLib::create(new AccessEvent([
				'type' => $type,
				'ip' => $ip,
				'host' => $ip.'.@everyone',
				'path' => '/'.$ip.'/@everyone',
				'status' => 404,
				'hour' => '2026-09-23 04:00:00',
				'count' => 3,
				'paths' => 3,
				'tool' => 'sqlmap '.$ip,
			]));

		}

		$message = AccessEventLib::getSummaryMessage('2026-09-23', AccessEventLib::getSummary('2026-09-23'));

		$this->assertFalse(str_contains($message, $ip), 'aucune adresse dans le résumé');
		$this->assertFalse(str_contains($message, '@everyone'), 'aucune chaîne du journal');
		$this->assertFalse(str_contains($message, 'sqlmap'), 'aucun nom d\'outil');

		foreach(AccessEvent::model()->getPropertyEnum('type') as $type) {
			$this->assertEquals(1, AccessEventLib::getSummary('2026-09-23')['events'][$type], $type.' est compté');
		}

	}

	public function testDailyCountsAreNumbersOnly(): void {

		$this->setClock('2026-09-25 10:00:00');

		file_put_contents($this->log, self::scan(self::threshold(AccessEvent::SCAN), '04').self::line(self::FLOODER, '25/Sep/2026:05:00:00', 'www.ouvretaferme.org', 'GET / HTTP/1.1', 200, 'nikto'));
		AccessEventLib::collect();

		$counts = AccessEventLib::getDailyCounts(3);

		$this->assertEquals(['2026-09-22', '2026-09-23', '2026-09-24'], array_keys($counts), 'les trois jours qui précèdent, sans aujourd\'hui');
		$this->assertEquals(1, $counts['2026-09-23'][AccessEvent::SCAN]);
		$this->assertEquals(0, $counts['2026-09-24'][AccessEvent::SCANNER], 'l\'outil d\'aujourd\'hui n\'est pas encore compté');
		$this->assertFalse(str_contains(json_encode($counts), self::SCANNER), 'aucune adresse');

	}

	private static function search(array $values): \Search {

		return new \Search($values + ['type' => NULL, 'ip' => NULL, 'host' => NULL, 'from' => NULL, 'to' => NULL]);

	}

	/**
	 * La table est vide hors transaction : en dev, rien ne la remplit (`collect()` rend NULL sans
	 * répertoire configuré), et le test rend ses lignes
	 */
	private function count(): int {
		return AccessEvent::model()->count();
	}

	private function getOne(): AccessEvent {
		return AccessEvent::model()->select(AccessEvent::getSelection())->sort(['id' => SORT_DESC])->get();
	}

	/**
	 * Une ligne du journal au format de la production
	 */
	private static function line(string $ip, string $time, string $host, string $request, int $status, string $agent = 'Mozilla/5.0'): string {
		return $ip.' - - ['.$time.' +0200] "'.$host.'" "'.$request.'" '.$status.' 146 "'.$agent.'" 0.001'."\n";
	}

	/**
	 * Un appel de l'API à l'heure 04, `$i` donnant la seconde
	 */
	private static function api(string $ip, int $i, string $request, int $status): string {
		return self::line($ip, '23/Sep/2026:04:'.sprintf('%02d', intdiv($i, 60) % 60).':'.sprintf('%02d', $i % 60), 'api.ouvretaferme.org', $request, $status, 'python-httpx/0.27.0');
	}

	/**
	 * `$n` ventes lues une à une, les `$errors` premières répondues en `$status`
	 */
	private static function series(string $ip, int $n, int $errors, int $status): string {

		$lines = '';

		for($i = 0; $i < $n; $i++) {
			$lines .= self::api($ip, $i, 'GET /0.1beta/sale/'.(1000 + $i).' HTTP/1.1', ($i < $errors) ? $status : 200);
		}

		return $lines;

	}

	private static function threshold(string $name): int {
		return AccessEventLib::getThreshold($name);
	}

	private function getByType(string $type): \Collection {
		return AccessEvent::model()->select(AccessEvent::getSelection())->whereType($type)->getCollection();
	}

	/**
	 * Un balayage : `$n` réponses 404 de la même adresse sur l'heure, un chemin distinct par ligne,
	 * les hôtes alternant entre deux structures
	 */
	private static function scan(int $n, string $hour, int $offset = 0, string $ip = self::SCANNER): string {

		$lines = '';

		for($i = 0; $i < $n; $i++) {
			$host = ($i % 2 === 0) ? 'www.lesjardins.exemple' : 'www.ouvretaferme.org';
			$lines .= self::line($ip, '23/Sep/2026:'.$hour.':'.sprintf('%02d', intdiv($i, 60) % 60).':'.sprintf('%02d', $i % 60), $host, 'GET /probe-'.($offset + $i).' HTTP/1.1', 404);
		}

		return $lines;

	}

}
?>
