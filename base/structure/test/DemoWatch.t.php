<?php
namespace structure;

/**
 * La veille du matin sur la nuit de la démo : ce que la démo rend de sa nuit, et chaque écart que la production
 * sait nommer.
 *
 * Aucun appel ne part vers la démo : la lecture de sa route ne s'éprouve qu'à la recette du serveur. La route
 * elle-même se joue ici jusqu'à sa garde, `OTF_DEMO` étant fixée par l'installation. Ce qui
 * s'éprouve ici est la comparaison, sur des réponses écrites par le test, et le fait qu'aucune chaîne d'une
 * réponse n'entre dans le message.
 *
 * Lancement : dev/test package=structure file=DemoWatch
 */
class DemoWatchTest extends \Test {

	const TODAY = '2026-11-14';
	const BUILT_AT = '2026-11-14 04:12:00';
	const COMMIT = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
	const COMMIT_OTHER = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
	const COMMIT_HEAD = 'cccccccccccccccccccccccccccccccccccccccc';

	const PAGE = LIME_DIRECTORY.'/base/structure/page/remote/demo.p.php';
	const PATH = '/structure/remote/demo';
	const KEY_OTHER = 'demo-watch-other';

	const MANIFEST = ['version' => 1, 'builtAt' => self::BUILT_AT, 'commit' => self::COMMIT, 'files' => [], 'bases' => []];

	const NIGHT = [
		'builtAt' => self::BUILT_AT,
		'commit' => self::COMMIT,
		'importedAt' => '2026-11-14 04:20:00',
		'failure' => NULL,
		'blocked' => 0,
		'blockedAt' => NULL,
		'head' => self::COMMIT,
	];

	private string $file;

	public function setUp(): void {
		$this->file = sys_get_temp_dir().'/demo-watch-'.bin2hex(random_bytes(8)).'.json';
	}

	public function tearDown(): void {

		if(is_file($this->file)) {
			unlink($this->file);
		}

		if(is_dir($this->file.'.git')) {
			unlink($this->file.'.git/HEAD');
			rmdir($this->file.'.git');
		}

		// Les clés posées par un test ne valent que pour lui. Celle de la veille ne se relit pas pour être
		// remise : le processus des tests finit sans elle.
		StructureSetting::setDemoWatchKey('');
		\Lime::setRemoteKey(self::KEY_OTHER, NULL);

	}

	public function testAGoodNightSaysNothing(): void {

		$this->assertEquals([], DemoWatchLib::check(self::NIGHT, self::MANIFEST, self::TODAY));
		$this->assertEquals(NULL, DemoWatchLib::getMessage(TRUE, self::NIGHT, self::MANIFEST, self::TODAY), 'aucun message les bons matins');

	}

	public function testEachGapIsNamed(): void {

		$cases = [
			'nuit non importée' => [['importedAt' => NULL], ['La démo n\'a pas importé la dernière publication.']],
			'publication de la veille importée' => [['builtAt' => '2026-11-13 04:12:00'], ['La démo n\'a pas importé la dernière publication.']],
			'commit publié différent' => [['commit' => self::COMMIT_OTHER], ['La démo ne tourne pas sur le commit publié.']],
			'installation sur un autre commit' => [['head' => self::COMMIT_OTHER], ['La démo ne tourne pas sur le commit publié.']],
			'installation sans commit lisible' => [['head' => NULL], ['La démo ne tourne pas sur le commit publié.']],
			'étape en échec' => [['failure' => 'fingerprint'], ['La nuit de la démo s\'est arrêtée pendant le contrôle des empreintes.']],
			'étape inconnue' => [['failure' => 'reboot'], ['La nuit de la démo s\'est arrêtée à une étape que la production ne connait pas.']],
			'un appel bloqué' => [['blocked' => 1, 'blockedAt' => '2026-11-14 05:00:00'], ['Le pare-feu de la démo a bloqué 1 appel sortant.']],
			'plusieurs appels bloqués' => [['blocked' => 12, 'blockedAt' => '2026-11-14 05:00:00'], ['Le pare-feu de la démo a bloqué 12 appels sortants.']],
		];

		foreach($cases as $name => [$change, $expected]) {
			$this->assertEquals($expected, DemoWatchLib::check($change + self::NIGHT, self::MANIFEST, self::TODAY), $name);
		}

		$this->assertEquals(
			['La production n\'a rien publié cette nuit.'],
			DemoWatchLib::check(self::NIGHT, self::MANIFEST, '2026-11-15'),
			'un témoin de la veille dit que la production n\'a rien publié'
		);

		$this->assertEquals(
			['La production ne garde aucun témoin de publication.'],
			DemoWatchLib::check(self::NIGHT, NULL, self::TODAY),
			'sans témoin, rien ne se compare'
		);

	}

	public function testAMalformedAnswerIsAGapOfItsOwn(): void {

		$cases = [
			'réponse' => 'texte',
			'builtAt' => ['builtAt' => '14/11/2026'] + self::NIGHT,
			'commit' => ['commit' => 'HEAD'] + self::NIGHT,
			'importedAt' => ['importedAt' => TRUE] + self::NIGHT,
			'failure' => ['failure' => ['fingerprint']] + self::NIGHT,
			'blocked' => ['blocked' => '3'] + self::NIGHT,
			'blockedAt' => ['blockedAt' => 'hier'] + self::NIGHT,
			'head' => array_diff_key(self::NIGHT, ['head' => NULL]),
		];

		foreach($cases as $field => $night) {

			$this->assertEquals(
				['La réponse de la démo n\'a pas la forme attendue ('.$field.').'],
				DemoWatchLib::check($night, self::MANIFEST, self::TODAY),
				'champ '.$field
			);

		}

		$this->assertEquals(
			['La réponse de la démo n\'a pas la forme attendue (blocked).'],
			DemoWatchLib::check(['blocked' => -1] + self::NIGHT, self::MANIFEST, self::TODAY),
			'un compte négatif n\'est pas un compte'
		);

	}

	public function testTheMessageCarriesNothingFromTheAnswer(): void {

		$marker = '@everyone https://exemple.test';

		$nights = [
			['failure' => $marker] + self::NIGHT,
			['builtAt' => $marker] + self::NIGHT,
			['commit' => $marker] + self::NIGHT,
			['blocked' => $marker] + self::NIGHT,
			$marker,
		];

		$this->assertEquals(NULL, DemoWatchLib::getMessage(TRUE, [$marker => $marker] + self::NIGHT, self::MANIFEST, self::TODAY), 'un champ en trop n\'est pas lu');

		foreach($nights as $position => $night) {

			$message = DemoWatchLib::getMessage(TRUE, $night, self::MANIFEST, self::TODAY);

			$this->assertTrue(is_string($message), 'cas '.$position.' : un écart est dit');
			$this->assertFalse(str_contains((string)$message, 'everyone') or str_contains((string)$message, 'exemple'), 'cas '.$position.' : sans rien reprendre de la réponse');

		}

	}

	public function testASilentDemoAndADormantPublicationAreSaid(): void {

		$this->assertEquals(
			"🌙 Démo, veille du 2026-11-14\nLa démo n'a pas répondu à la veille.",
			DemoWatchLib::getMessage(TRUE, NULL, self::MANIFEST, self::TODAY),
			'une route muette'
		);

		$this->assertEquals(
			"🌙 Démo, veille du 2026-11-14\nLa publication de la démo n'est pas configurée sur la production.",
			DemoWatchLib::getMessage(FALSE, self::NIGHT, self::MANIFEST, self::TODAY),
			'une veille allumée sans publication'
		);

	}

	/**
	 * Joue la route déclarée par la page, comme le serveur la jouerait pour cette requête.
	 */
	private function play(?string $name): string {

		\Page::includeFile(self::PAGE);

		$route = array_column(\Page::all()[self::PAGE], NULL, 'name')['index'];

		$getBefore = $_GET;
		$requestBefore = $_REQUEST;
		$serverBefore = $_SERVER;

		$_GET = [];
		$_REQUEST = [];
		$_SERVER['REQUEST_URI'] = self::PATH;
		$_SERVER['HTTP_AUTHORIZATION'] = ($name === NULL) ? '' : \Lime::signRemoteHeader($name, self::PATH);

		try {
			$route['create'](new \stdClass());
			return 'nothing';
		} catch(\NotAllowedAction) {
			return 'refused';
		} catch(\NotExistsAction) {
			return 'absent';
		} catch(\JsonAction) {
			return 'json';
		} finally {
			$_GET = $getBefore;
			$_REQUEST = $requestBefore;
			$_SERVER = $serverBefore;
		}

	}

	public function testRouteIsSignedAndAbsentOffDemo(): void {

		if($this->assertDecorPresent(OTF_DEMO === FALSE, 'une installation qui n\'est pas celle de la démo') === FALSE) {
			return;
		}

		StructureSetting::setDemoWatchKey(str_repeat('k', 64));
		\Lime::setRemoteKey(self::KEY_OTHER, str_repeat('z', 64));

		$this->assertEquals('refused', $this->play(NULL), 'sans signature, la route refuse');
		$this->assertEquals('refused', $this->play(self::KEY_OTHER), 'signée sous une autre clé, la route refuse');
		$this->assertEquals('absent', $this->play(DemoWatchLib::KEY), 'signée sous sa clé hors de la démo, la route n\'existe pas et ne rend rien de la nuit');

	}

	public function testPlaceholderKeyOpensNothing(): void {

		$watch = StructureSetting::$demoWatch;
		$server = StructureSetting::$demoServer;

		StructureSetting::$demoWatch = TRUE;
		StructureSetting::$demoServer = ['user' => NULL, 'hostname' => NULL, 'identity' => NULL];

		try {

			StructureSetting::setDemoWatchKey('[KEY]');

			$this->assertEquals(FALSE, StructureSetting::hasDemoWatchKey(), 'une valeur de remplissage [KEY] ne pose aucune clé');
			$this->assertEquals(FALSE, DemoWatchLib::isRouteOpen(TRUE), 'sur la démo, la route n\'existe pas sous une valeur de remplissage [KEY]');
			$this->assertEquals(1, count(DemoWatchLib::getMisconfigurations()), 'la veille allumée sans clé se dit mal configurée');

			StructureSetting::setDemoWatchKey(str_repeat('k', 64));

			$this->assertEquals(TRUE, DemoWatchLib::isRouteOpen(TRUE), 'sur la démo, la route s\'ouvre sous une clé posée');
			$this->assertEquals(FALSE, DemoWatchLib::isRouteOpen(FALSE), 'hors de la démo, elle n\'existe pas, clé posée ou non');
			$this->assertEquals([], DemoWatchLib::getMisconfigurations(), 'une clé posée et un compte de dépôt absent ne sont pas un réglage à moitié');

			StructureSetting::$demoServer = ['user' => 'depot', 'hostname' => NULL, 'identity' => NULL];

			$messages = DemoWatchLib::getMisconfigurations();

			$this->assertEquals(1, count($messages), 'un compte de dépôt posé à moitié se dit, au lieu de lever');

			StructureSetting::$demoWatch = FALSE;

			$this->assertEquals($messages, DemoWatchLib::getMisconfigurations(), 'et se dit même veille éteinte');

			$message = DemoWatchLib::getMisconfigurationMessage($messages, self::TODAY);

			$this->assertEquals(TRUE, str_contains($message, 'mal configurée'), 'le message au salon nomme une publication mal configurée');
			$this->assertEquals(FALSE, str_contains($message, 'depot'), 'et ne reprend aucune valeur du réglage');

		} finally {
			StructureSetting::$demoWatch = $watch;
			StructureSetting::$demoServer = $server;
		}

	}

	public function testNightKeepsOnlyKnownFields(): void {

		// Un dépôt du test, réduit à ce que la lecture ouvre : l'arbre des tests n'en est pas toujours un.
		$git = $this->file.'.git';
		mkdir($git, 0700);
		file_put_contents($git.'/HEAD', self::COMMIT_HEAD."\n");

		$head = self::COMMIT_HEAD;

		$this->assertEquals(
			['builtAt' => NULL, 'commit' => NULL, 'importedAt' => NULL, 'failure' => NULL, 'blocked' => 0, 'blockedAt' => NULL, 'head' => $head],
			DemoWatchLib::getNight($this->file, $git),
			'sans fichier de nuit, des champs vides, un compteur à zéro et le commit de l\'installation'
		);

		$manifest = ['builtAt' => '2026-11-14 03:10:00', 'commit' => $head];

		$this->assertEquals(
			['La démo n\'a pas importé la dernière publication.', 'La démo ne tourne pas sur le commit publié.'],
			DemoWatchLib::check(DemoWatchLib::getNight($this->file, $git), $manifest, '2026-11-14'),
			'sans fichier de nuit, la veille dit une nuit qui n\'a pas eu lieu, pas une réponse mal formée'
		);

		file_put_contents($this->file, 'pas du json');

		$this->assertEquals(NULL, DemoWatchLib::getNight($this->file, $git)['builtAt'], 'un fichier illisible vaut un fichier absent');

		file_put_contents($this->file, json_encode(['head' => self::COMMIT_OTHER, 'secret' => 'x'] + self::NIGHT));

		$this->assertEquals(array_replace(self::NIGHT, ['head' => $head]), DemoWatchLib::getNight($this->file, $git), 'les champs connus seuls, et le commit lu sur place plutôt que dans le fichier');

		$this->assertEquals([], array_diff(array_keys(self::NIGHT), DemoWatchLib::FIELDS), 'les champs de la nuit sont ceux de FIELDS');

	}

	public function testManifestIsReadOrAbsent(): void {

		$this->assertEquals(NULL, DemoWatchLib::readManifest($this->file), 'aucun fichier');

		file_put_contents($this->file, json_encode(['builtAt' => 'hier', 'commit' => self::COMMIT]));
		$this->assertEquals(NULL, DemoWatchLib::readManifest($this->file), 'un témoin sans date lisible ne se compare pas');

		file_put_contents($this->file, json_encode(self::MANIFEST));
		$this->assertEquals(self::MANIFEST, DemoWatchLib::readManifest($this->file));

		$this->assertEquals(
			DemoExportLib::getManifest(self::BUILT_AT, self::COMMIT, array_fill_keys(DemoExportLib::getDataFiles(), ['sha256' => '', 'size' => 0]), [])['builtAt'],
			DemoWatchLib::readManifest($this->file)['builtAt'],
			'la veille lit le témoin sous les clés que la publication écrit'
		);

	}

	public function testTheWatchSleepsUntilSet(): void {

		$this->assertFalse(StructureSetting::$demoWatch, 'la veille est éteinte par défaut, la dev ne joint pas la démo');
		$this->assertTrue(DemoWatchLib::watch(), 'éteinte, elle n\'a rien à dire et n\'a pas échoué');

	}

}
?>
