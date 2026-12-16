<?php
namespace dev;

/**
 * Lancement : dev/test package=dev file=TestUpstream
 *
 * Le rejeu sans `rouge.py` se joue dans une copie jetable du dépôt qui ne le porte pas, et qui porte le
 * cadriciel de cet arbre, non commité compris.
 */
class TestUpstreamTest extends \Test {

	/**
	 * Un test rouge à l'amont sur une entrée du cliquet, à la façon d'une sentinelle. `%s` reçoit les
	 * entrées que le lot lui fait rendre.
	 */
	const RED = "<?php\nnamespace dev;\n\nclass TryRedTest extends \\Test {\n\n\tpublic function testRed(): void {\n\t\t\$this->assertEquals([], %s, 'règle du cliquet');\n\t}\n\n}\n?>\n";

	public function testKeys(): void {

		$this->assertEquals([
			'dev\\ATest::testRule() · lib/A.l.php (2 pour 1 déclarée(s))',
			'dev\\ATest::testRule() · lib/B.l.php (1 pour 0 déclarée(s))',
			'dev\\ATest::testOther() · échec à lib/A.l.php',
			'dev\\ATest::testOther() · échec à lib/A.l.php',
			'dev\\ATest::testDeclared() · lib/A.l.php',
			'dev\\ATest::testBare()',
			'dev\\ATest',
		], TestUpstreamLib::getKeys('dev\\ATest', [
			['method' => 'testRule', 'message' => 'règle : lib/A.l.php (2 pour 1 déclarée(s), lignes 12, 30)', 'entries' => ['lib/A.l.php (2 pour 1 déclarée(s), lignes 12, 30)', 'lib/B.l.php (1 pour 0 déclarée(s), lignes 7)']],
			['method' => 'testOther', 'message' => 'échec à lib/A.l.php:472', 'entries' => []],
			['method' => 'testOther', 'message' => 'échec à lib/A.l.php:480', 'entries' => []],
			['method' => 'testDeclared', 'message' => 'non déclarée', 'entries' => ['lib/A.l.php (ligne 12)']],
			['method' => 'testBare', 'message' => NULL, 'entries' => []],
			['method' => '', 'message' => NULL, 'entries' => []],
		]), 'une clé par entrée reçue, sinon par message, sans les numéros de ligne, un échec répété autant de fois qu\'il revient');

		$this->assertTrue(TestUpstreamLib::getKey('dev\\ATest', 'testRule', 'lib/A.l.php (2 pour 1 déclarée(s), lignes 12, 30)') !== TestUpstreamLib::getKey('dev\\ATest', 'testRule', 'lib/A.l.php (3 pour 1 déclarée(s), lignes 12, 30, 31)'), 'une occurrence de plus dans le même fichier fait une clé neuve');

	}

	public function testFailures(): void {

		$test = new TestUpstreamSubject();
		$test->setTestMethod('testRule');
		$test->play();

		$this->assertEquals([
			['method' => 'testRule', 'message' => 'règle', 'entries' => ['lib/B.l.php']],
			['method' => 'testRule', 'message' => 'rouge exprès', 'entries' => []],
			['method' => 'testRule', 'message' => 'compte', 'entries' => ['lib/A.l.php => 4', 'lib/B.l.php => 3']],
			['method' => 'testRule', 'message' => 'filtrée', 'entries' => ['lib/C.l.php:3']],
		], $test->getFailures(), 'les entrées reçues que le test n\'attendait pas, et le message seul hors d\'une comparaison de tableaux');

	}

	public function testCompare(): void {

		$upstream = ['dev\\ATest::testRule() · lib/A.l.php (1 pour 0 déclarée(s))'];

		$this->assertEquals(TestUpstreamLib::UPSTREAM, TestUpstreamLib::compare($upstream, $upstream, 'abc')[0], 'les mêmes échecs : rouge de l\'amont');
		$this->assertEquals([TestUpstreamLib::BATCH, 'rouge aussi sur abc, mais 1 échec(s) que l\'amont n\'a pas : dev\\ATest::testRule() · lib/B.l.php (1 pour 0 déclarée(s))'], TestUpstreamLib::compare([...$upstream, 'dev\\ATest::testRule() · lib/B.l.php (1 pour 0 déclarée(s))'], $upstream, 'abc'), 'un échec de plus dans un fichier déjà rouge : rouge du lot, qui nomme l\'échec');
		$this->assertEquals(TestUpstreamLib::BATCH, TestUpstreamLib::compare([...$upstream, ...$upstream], $upstream, 'abc')[0], 'le même échec une fois de plus, une entrée fichier:ligne de plus dans le même fichier : rouge du lot');
		$this->assertEquals(TestUpstreamLib::UPSTREAM, TestUpstreamLib::compare($upstream, [...$upstream, ...$upstream], 'abc')[0], 'une occurrence de moins que l\'amont : rouge de l\'amont');
		$this->assertEquals(TestUpstreamLib::INCONCLUSIVE, TestUpstreamLib::compare([], $upstream, 'abc')[0], 'un lot dont les échecs ne se sont pas relus ne se range pas à l\'amont');
		$this->assertEquals(TestUpstreamLib::INCONCLUSIVE, TestUpstreamLib::compare($upstream, NULL, 'abc')[0], 'un amont qui ne rend pas ses échecs ne tranche rien');

	}

	public function testReplay(): void {

		$clone = TestCloneLib::create(TestUpstreamLib::resolve('HEAD') ?? '');

		if($this->assertDecorPresent($clone !== NULL, 'la copie de HEAD se fait') === FALSE) {
			return;
		}

		try {

			$patch = TestCloneLib::getFile('framework.patch');
			file_put_contents($patch, (string)SentinelLib::getGitOutput('diff', '--binary', '--no-renames', 'HEAD', '--', 'framework/'));

			if(filesize($patch) > 0) {
				$this->assertTrue(SentinelLib::getGitOutput('-C', $clone, 'apply', '--binary', $patch) !== NULL, 'le cadriciel de l\'arbre s\'applique sur la copie');
			}

			// Le rejeu sans `rouge.py`, celui de la copie publique, qui ne l'emporte pas
			if(is_file($clone.'/'.TestUpstreamLib::SCRIPT)) {
				unlink($clone.'/'.TestUpstreamLib::SCRIPT);
			}

			// Un test rouge à l'amont sur une entrée, que l'amont porte donc aussi.
			file_put_contents($clone.'/framework/dev/test/TryRed.t.php', sprintf(self::RED, "['a.php (1 pour 0 déclarée(s), lignes 3)']"));

			// Un test vert seulement si le rejeu lit l'amont par son sha : dans la copie, `origin/main` et
			// toute autre référence désignent les branches du dépôt d'où elle vient.
			file_put_contents($clone.'/framework/dev/test/TryUpstream.t.php', "<?php\nnamespace dev;\n\nclass TryUpstreamTest extends \\Test {\n\n\tpublic function testUpstream(): void {\n\t\t\$this->assertTrue(preg_match('/^[0-9a-f]{40,64}\$/', SentinelLib::getUpstream()) === 1, 'amont lu par son sha');\n\t}\n\n}\n?>\n");

			SentinelLib::getGitOutput('-C', $clone, 'add', '--all');
			SentinelLib::getGitOutput('-C', $clone, '-c', 'user.name=dev-try', '-c', 'user.email=dev-try@localhost', 'commit', '--quiet', '--no-verify', '--message', 'amont du test');

			$files = ['framework/dev/test/TryRed.t.php', 'framework/dev/test/Call.t.php', 'framework/dev/test/TryUpstream.t.php', 'framework/dev/test/TryAbsent.t.php'];

			// Le lot déplace l'entrée de l'amont d'une ligne : mêmes échecs.
			$failures = array_fill_keys($files, ['clé du lot']);
			$failures['framework/dev/test/TryRed.t.php'] = $this->getKeys($clone, "['a.php (1 pour 0 déclarée(s), lignes 4)']");

			$this->assertEquals([
				'framework/dev/test/TryRed.t.php' => TestUpstreamLib::UPSTREAM,
				'framework/dev/test/Call.t.php' => TestUpstreamLib::BATCH,
				'framework/dev/test/TryUpstream.t.php' => TestUpstreamLib::BATCH,
				'framework/dev/test/TryAbsent.t.php' => TestUpstreamLib::BATCH,
			], $this->getVerdicts($clone, 'HEAD', $failures), 'rouge sur l\'amont des mêmes échecs, vert sur l\'amont, amont passé par son sha, absent de l\'amont');

			// Le lot ajoute une entrée au même test, déjà rouge à l'amont : le cas de PhpStyleSentinel relevé le 13/12.
			$failures['framework/dev/test/TryRed.t.php'] = $this->getKeys($clone, "['a.php (1 pour 0 déclarée(s), lignes 4)', 'b.php (1 pour 0 déclarée(s), lignes 9)']");

			$this->assertEquals(TestUpstreamLib::BATCH, $this->getVerdicts($clone, 'HEAD', $failures)['framework/dev/test/TryRed.t.php'], 'un échec de plus dans un fichier rouge sur l\'amont refuse');

			$this->assertEquals(array_fill_keys($files, TestUpstreamLib::INCONCLUSIVE), $this->getVerdicts($clone, 'no-such-reference-for-dev-try', $failures), 'un amont qui ne se lit pas ne tranche rien');

			// La branche de `rouge.py` : un script qui rend le rouge de l'amont avec ses clés, puis sans elles.
			$upstream = ['dev\\TryRedTest::testRed() · a.php (1 pour 0 déclarée(s))'];
			$red = ['framework/dev/test/TryRed.t.php' => $upstream];

			$this->writeScript($clone, ['amont' => str_repeat('a', 40), 'verdicts' => ['framework/dev/test/TryRed.t.php' => TestUpstreamLib::UPSTREAM], 'raisons' => [], 'echecs' => $red]);

			$this->assertEquals(['framework/dev/test/TryRed.t.php' => TestUpstreamLib::UPSTREAM], $this->getVerdicts($clone, 'HEAD', $red), 'rouge.py : les mêmes échecs restent à l\'amont');
			$this->assertEquals(['framework/dev/test/TryRed.t.php' => TestUpstreamLib::BATCH], $this->getVerdicts($clone, 'HEAD', ['framework/dev/test/TryRed.t.php' => [...$upstream, 'dev\\TryRedTest::testRed() · b.php (1 pour 0 déclarée(s))']]), 'rouge.py : un échec de plus refuse, comme le rejeu sans lui');

			$this->writeScript($clone, ['amont' => str_repeat('a', 40), 'verdicts' => ['framework/dev/test/TryRed.t.php' => TestUpstreamLib::UPSTREAM], 'raisons' => []]);

			$this->assertEquals(['framework/dev/test/TryRed.t.php' => TestUpstreamLib::INCONCLUSIVE], $this->getVerdicts($clone, 'HEAD', $red), 'rouge.py : un rouge de l\'amont rendu sans ses clés ne tranche rien');

			unlink($clone.'/'.TestUpstreamLib::SCRIPT);

			// Un git qui répond partout sauf à ls-files : la copie de l'amont ne se fait pas, et aucune
			// sentinelle n'y tourne sur le système de fichiers, secret.c.php compris.
			$bin = TestCloneLib::getFile('bin');
			mkdir($bin, 0700);
			file_put_contents($bin.'/git', "#!/bin/sh\nfor argument in \"\$@\"; do\n\tif [ \"\$argument\" = ls-files ]; then exit 1; fi\ndone\nexec ".$this->getGit()." \"\$@\"\n");
			chmod($bin.'/git', 0700);

			$this->assertEquals(array_fill_keys($files, TestUpstreamLib::INCONCLUSIVE), $this->getVerdicts($clone, 'HEAD', $failures, ['PATH' => $bin.':'.getenv('PATH')]), 'une copie où git ne répond pas ne tranche rien');

		} finally {
			TestCloneLib::remove($clone);
		}

	}

	/**
	 * Les clés des échecs du test rouge de la copie, joué dans son arbre de travail avec les entrées
	 * `$entries`, comme le lot les ferait rendre.
	 *
	 * @return string[]
	 */
	private function getKeys(string $clone, string $entries): array {

		file_put_contents($clone.'/framework/dev/test/TryRed.t.php', sprintf(self::RED, $entries));

		[$counters] = TestUpstreamLib::play($clone, 'dev', 'TryRed', 120);

		return array_merge([], ...array_values($counters['failureKeys'] ?? []));

	}

	/**
	 * Un `rouge.py` de la copie qui rend `$result` quels que soient ses arguments. La copie publique n'emporte pas
	 * l'outillage de `.claude/push/` : son dossier se crée au besoin.
	 */
	private function writeScript(string $clone, array $result): void {

		if(is_dir(dirname($clone.'/'.TestUpstreamLib::SCRIPT)) === FALSE) {
			mkdir(dirname($clone.'/'.TestUpstreamLib::SCRIPT), 0700, TRUE);
		}

		file_put_contents($clone.'/'.TestUpstreamLib::SCRIPT, 'print('.var_export(json_encode($result), TRUE).')'."\n");
	}

	/**
	 * Le git du système, cherché dans le PATH.
	 */
	private function getGit(): string {

		foreach(explode(':', (string)getenv('PATH')) as $directory) {
			if(is_executable($directory.'/git')) {
				return $directory.'/git';
			}
		}

		return 'git';

	}

	/**
	 * @return array<string, string>
	 */
	private function getVerdicts(string $clone, string $upstream, array $failures, array $environment = []): array {

		$code = 'echo json_encode(array_map(fn($verdict) => $verdict[0], \dev\TestUpstreamLib::getVerdicts('.var_export($failures, TRUE).')[1]));';

		[, $output] = TryLib::execute([PHP_BINARY, $clone.'/framework/lime.php', '-e', LIME_ENV, '-r', $code], $clone, ['OTF_SENTINEL_AMONT' => $upstream] + $environment);

		$lines = explode("\n", trim($output));

		return json_decode(end($lines), TRUE) ?? ['sortie' => $output];

	}

}
/**
 * Une classe de test jouée par `testFailures()`, dont les échecs ne comptent pas dans ceux de ce
 * fichier. Nommée : `\Test::assert()` lit le nom de la classe, qu'une classe anonyme porte avec un
 * octet nul.
 */
class TestUpstreamSubject extends \Test {

	public function play(): void {
		$this->assertEquals(['lib/A.l.php'], ['lib/A.l.php', 'lib/B.l.php'], 'règle');
		$this->assertTrue(FALSE, 'rouge exprès');
		$this->assertEquals(['lib/A.l.php' => 3], ['lib/A.l.php' => 4, 'lib/B.l.php' => 3], 'compte');
		$this->assertEquals([], [2 => 'lib/C.l.php:3'], 'filtrée');
	}

}
?>
