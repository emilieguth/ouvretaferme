<?php
namespace structure;

/**
 * La publication nocturne de la démonstration : ce qui part, sous quels noms, par quelles commandes.
 *
 * Rien ne part vers le serveur de la démo depuis un poste : hors production, `DemoExportLib` imprime ses
 * commandes. Ce qui s'éprouve ici est donc ce qu'elle compose. Les chaînes que reçoit le compte de dépôt sont
 * figées, parce que ce compte n'en accepte aucune autre et que le serveur de la démo les recopie d'ici. La
 * commande de tar se joue pour de vrai sur un dossier du test, et celle de ssh sur un ssh de substitution placé
 * en tête du PATH : ce qui s'éprouve est ce que le processus reçoit, que la lecture du tableau ne prouve pas.
 *
 * Lancement : dev/test package=structure file=DemoExport
 */
class DemoExportTest extends \Test {

	const SERVER_EMPTY = ['user' => NULL, 'hostname' => NULL, 'identity' => NULL];

	// Des hash de la forme que le produit écrit : vingt caractères dont le dernier dit l'extension, puis la couleur et la version.
	const HASH_JPG = '629e610b2f8643618faj';
	const HASH_PNG = '693179196931cc95958p';
	const HASH_GIF = '6883e3d9f3e8223d1dbg';
	const HASH_PDF = '659ae1e34853868262cf';
	const HASH_BIN = '69617c306ada58df1e5b';

	private array $server;
	private string $directory;

	public function setUp(): void {

		$this->server = StructureSetting::$demoServer;

		$this->directory = sys_get_temp_dir().'/demo-export-'.bin2hex(random_bytes(8));
		mkdir($this->directory, 0700);

	}

	public function tearDown(): void {

		StructureSetting::$demoServer = $this->server;

		$this->removeDirectory($this->directory);

	}

	private function removeDirectory(string $directory): void {

		foreach(scandir($directory) as $name) {

			if($name === '.' or $name === '..') {
				continue;
			}

			$path = $directory.'/'.$name;

			if(is_dir($path) and is_link($path) === FALSE) {
				$this->removeDirectory($path);
			} else {
				unlink($path);
			}

		}

		rmdir($directory);

	}

	private function getIdentity(): string {

		$identity = $this->directory.'/identity';
		file_put_contents($identity, 'factice');

		return $identity;

	}

	public function testRemoteCommandsAreTheContract(): void {

		$directory = DemoExportLib::LOCAL_DIRECTORY;

		$this->assertEquals([
			['command' => 'rm -f manifest.json', 'file' => NULL],
			['command' => 'cat > demo_ouvretaferme.sql.gz.tmp', 'file' => $directory.'demo_ouvretaferme.sql.gz'],
			['command' => 'mv demo_ouvretaferme.sql.gz.tmp demo_ouvretaferme.sql.gz', 'file' => NULL],
			['command' => 'cat > demo_structure_1.sql.gz.tmp', 'file' => $directory.'demo_structure_1.sql.gz'],
			['command' => 'mv demo_structure_1.sql.gz.tmp demo_structure_1.sql.gz', 'file' => NULL],
			['command' => 'cat > images.tar.gz.tmp', 'file' => $directory.'images.tar.gz'],
			['command' => 'mv images.tar.gz.tmp images.tar.gz', 'file' => NULL],
			['command' => 'cat > manifest.json.tmp', 'file' => $directory.'manifest.json'],
			['command' => 'mv manifest.json.tmp manifest.json', 'file' => NULL],
		], DemoExportLib::getRemoteCommands(), 'le témoin est retiré d\'abord et posé en dernier, chaque fichier arrive sous un nom temporaire');

	}

	public function testManifestDescribesTheThreeDataFiles(): void {

		$files = [];

		foreach(DemoExportLib::getDataFiles() as $position => $name) {
			$files[$name] = ['sha256' => str_repeat((string)$position, 64), 'size' => 100 + $position];
		}

		$bases = ['demo_ouvretaferme' => 315, 'demo_structure_1' => 118];
		$commit = str_repeat('a', 40);

		$manifest = DemoExportLib::getManifest('2026-11-14 04:12:00', $commit, $files, $bases);

		$this->assertEquals(['version', 'builtAt', 'commit', 'files', 'bases'], array_keys($manifest), 'les cinq clés du témoin');
		$this->assertEquals(DemoExportLib::MANIFEST_VERSION, $manifest['version']);
		$this->assertEquals('2026-11-14 04:12:00', $manifest['builtAt']);
		$this->assertEquals($commit, $manifest['commit']);
		$this->assertEquals($bases, $manifest['bases']);
		$this->assertEquals([
			['name' => 'demo_ouvretaferme.sql.gz', 'sha256' => str_repeat('0', 64), 'size' => 100],
			['name' => 'demo_structure_1.sql.gz', 'sha256' => str_repeat('1', 64), 'size' => 101],
			['name' => 'images.tar.gz', 'sha256' => str_repeat('2', 64), 'size' => 102],
		], $manifest['files'], 'le témoin ne se décrit pas lui-même');

	}

	public function testImagePathsFollowTheStorage(): void {

		$paths = DemoExportLib::getImagePaths([
			'product-vignette' => [self::HASH_JPG.'#A9B958001'],
			'tool-vignette' => [self::HASH_PNG.'#839E42004'],
			'structure-banner' => [self::HASH_GIF],
		]);

		$this->assertEquals([
			'product-vignette/'.self::HASH_JPG.'.jpg',
			'product-vignette/'.self::HASH_JPG.'.jpg.txt',
			'product-vignette/64x64/'.self::HASH_JPG.'.jpg',
			'product-vignette/256x256/'.self::HASH_JPG.'.jpg',
			'product-vignette/512x512/'.self::HASH_JPG.'.jpg',
			'tool-vignette/'.self::HASH_PNG.'.png',
			'tool-vignette/'.self::HASH_PNG.'.png.txt',
			'tool-vignette/64/'.self::HASH_PNG.'.png',
			'tool-vignette/256/'.self::HASH_PNG.'.png',
			'tool-vignette/1024/'.self::HASH_PNG.'.png',
			'structure-banner/'.self::HASH_GIF.'.gif',
			'structure-banner/'.self::HASH_GIF.'.gif.txt',
			'structure-banner/1600x400/'.self::HASH_GIF.'.gif',
		], $paths, 'l\'original, ses réglages et ses formats, sous le nom de vingt caractères du disque');

	}

	public function testOnlyImagesOfTheListLeave(): void {

		$this->assertEquals([], DemoExportLib::getImagePaths([
			'product-vignette' => [
				self::HASH_PDF.'#A9B958001',
				self::HASH_BIN,
				NULL,
				'',
				'../../etc/passwd',
				substr(self::HASH_JPG, 0, 19),
				self::HASH_JPG.'/../x',
				self::HASH_JPG.'#A9B95800',
				'-'.substr(self::HASH_JPG, 1),
			],
		]), 'un PDF, un binaire, une valeur vide ou hors de la forme d\'un hash ne composent aucun chemin');

		$this->assertEquals([], DemoExportLib::getImagePaths([
			'user-vignette' => [self::HASH_JPG],
			'gallery' => [self::HASH_JPG],
			'editor' => [self::HASH_JPG],
			'proof-file' => [self::HASH_JPG],
		]), 'un type hors de la liste ne part pas, même avec un hash d\'image');

		$this->assertEquals(3, count(DemoExportLib::getImagePaths([
			'structure-banner' => [self::HASH_JPG, self::HASH_JPG.'#A9B958001'],
		])), 'la même image citée deux fois ne part qu\'une fois, en trois chemins');

	}

	public function testServerIsDormantUntilSet(): void {

		StructureSetting::$demoServer = self::SERVER_EMPTY;

		$this->assertEquals(NULL, DemoExportLib::getServer(), 'rien de posé, la publication dort');

		ob_start();
		$failures = DemoExportLib::export(['head' => str_repeat('a', 40), 'upstream' => str_repeat('a', 40)]);
		$output = ob_get_clean();

		$this->assertEquals([], $failures, 'une publication qui dort n\'a pas échoué');
		$this->assertTrue(str_contains($output, 'nothing is published'), 'et elle le dit sur sa sortie');
		$this->assertFalse(str_contains($output, 'ssh'), 'sans imprimer aucune commande');

	}

	public function testPartialServerThrows(): void {

		$identity = $this->getIdentity();

		$cases = [
			'compte seul' => ['user' => 'depot', 'hostname' => NULL, 'identity' => NULL],
			'sans clé' => ['user' => 'depot', 'hostname' => 'demo.example.org', 'identity' => NULL],
			'clé absente du disque' => ['user' => 'depot', 'hostname' => 'demo.example.org', 'identity' => $this->directory.'/absente'],
			'clé en chemin relatif' => ['user' => 'depot', 'hostname' => 'demo.example.org', 'identity' => 'identity'],
			'compte en option' => ['user' => '-oProxyCommand=x', 'hostname' => 'demo.example.org', 'identity' => $identity],
			'hôte en option' => ['user' => 'depot', 'hostname' => '-oProxyCommand=x', 'identity' => $identity],
			'hôte avec un compte' => ['user' => 'depot', 'hostname' => 'root@demo.example.org', 'identity' => $identity],
			'clés manquantes' => ['user' => 'depot'],
		];

		foreach($cases as $name => $server) {

			StructureSetting::$demoServer = $server;

			try {
				DemoExportLib::getServer();
				$this->assertFail($name.' : le réglage devait lever');
			} catch(\Exception $e) {
				$this->assertTrue(str_starts_with($e->getMessage(), 'demoServer must name'), $name.' lève avant toute commande');
			}

		}

		StructureSetting::$demoServer = ['user' => 'depot', 'hostname' => 'demo.example.org', 'identity' => $identity];

		$this->assertEquals(['user' => 'depot', 'hostname' => 'demo.example.org', 'identity' => $identity], DemoExportLib::getServer(), 'un réglage complet est rendu tel quel');

	}

	/**
	 * Joue git sur le dépôt du test et rend ce qu'il écrit.
	 */
	private function git(array $arguments): string {

		$process = proc_open(
			['git', '-C', $this->directory.'/depot', '-c', 'user.name=test', '-c', 'user.email=test@example.org', '-c', 'commit.gpgsign=false', '-c', 'core.hooksPath=/dev/null', ...$arguments],
			[0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes
		);

		$output = trim(stream_get_contents($pipes[1]));
		fclose($pipes[1]);
		proc_close($process);

		return $output;

	}

	/**
	 * Un dépôt du test, de deux commits : l'arbre des tests n'en est pas toujours un, et le sien ne se prête pas.
	 */
	public function testOnlyACommitOfUpstreamIsContained(): void {

		$directory = $this->directory.'/depot';
		mkdir($directory, 0700);

		$this->git(['init', '--quiet']);
		$this->git(['commit', '--quiet', '--allow-empty', '--message', 'premier']);
		$parent = $this->git(['rev-parse', '--verify', 'HEAD']);
		$this->git(['commit', '--quiet', '--allow-empty', '--message', 'second']);
		$upstream = $this->git(['rev-parse', '--verify', 'HEAD']);

		if($this->assertDecorPresent(preg_match('/^[0-9a-f]{40}$/', $parent) === 1 and preg_match('/^[0-9a-f]{40}$/', $upstream) === 1 and $parent !== $upstream, 'un dépôt de deux commits monté par git') === FALSE) {
			return;
		}

		$unknown = str_repeat('a', 40);

		$this->assertEquals(TRUE, DemoExportLib::isContained(['head' => $upstream, 'upstream' => $upstream], $directory), 'la tête de l\'amont est contenue');
		$this->assertEquals(TRUE, DemoExportLib::isContained(['head' => $parent, 'upstream' => $upstream], $directory), 'un ancêtre de l\'amont est contenu : une installation arrêtée sur un palier publie');
		$this->assertEquals(FALSE, DemoExportLib::isContained(['head' => $upstream, 'upstream' => $parent], $directory), 'un commit en avance sur l\'amont n\'est pas contenu');
		$this->assertEquals(FALSE, DemoExportLib::isContained(['head' => $unknown, 'upstream' => $upstream], $directory), 'un commit inconnu est refusé');
		$this->assertEquals(FALSE, DemoExportLib::isContained(['head' => NULL, 'upstream' => $upstream], $directory), 'un commit illisible est refusé');
		$this->assertEquals(FALSE, DemoExportLib::isContained(['head' => $upstream, 'upstream' => NULL], $directory), 'un amont illisible est refusé');

		$this->assertEquals(TRUE, str_contains(DemoExportLib::findUncontained(['head' => $upstream, 'upstream' => $parent], $directory), 'n\'est pas contenu'), 'un commit en avance se nomme comme tel');
		$this->assertEquals(TRUE, str_contains(DemoExportLib::findUncontained(['head' => $parent, 'upstream' => $upstream], $this->directory.'/absent'), 'git n\'a pas su dire'), 'un dépôt illisible se nomme comme tel, pas comme un commit hors de l\'amont');

		$this->assertEquals(
			['git', '-c', 'safe.directory=/depot', '-C', '/depot', 'merge-base', '--is-ancestor', $parent, $upstream],
			DemoExportLib::getContainedCommand($parent, $upstream, '/depot'),
			'la question posée à git'
		);

		try {
			DemoExportLib::getContainedCommand('--exec=id', $upstream, '/depot');
			$this->assertFail('un commit qui n\'en a pas la forme n\'entre pas dans la commande');
		} catch(\Exception) {
			$this->assertPass();
		}

	}

	public function testAnUnreadableFileOrDirectoryWritesNoManifest(): void {

		$directory = $this->directory.'/export/';
		mkdir($directory, 0700);

		foreach(DemoExportLib::getDataFiles() as $name) {
			file_put_contents($directory.$name, 'contenu');
		}

		$fingerprint = new \ReflectionMethod(DemoExportLib::class, 'getFilesFingerprint');
		$write = new \ReflectionMethod(DemoExportLib::class, 'writeManifest');

		$files = $fingerprint->invoke(NULL, $directory);

		$this->assertEquals(hash('sha256', 'contenu'), $files[DemoExportLib::IMAGES_FILE]['sha256'], 'des fichiers lisibles rendent leur empreinte');

		chmod($directory.DemoExportLib::IMAGES_FILE, 0000);

		if($this->assertDecorPresent(is_readable($directory.DemoExportLib::IMAGES_FILE) === FALSE, 'un compte de test que les droits d\'un fichier arrêtent') === FALSE) {
			return;
		}

		try {
			$fingerprint->invoke(NULL, $directory);
			$this->assertFail('un fichier illisible devait lever avant le témoin');
		} catch(\Exception) {
			$this->assertPass();
		}

		unlink($directory.DemoExportLib::IMAGES_FILE);

		try {
			$fingerprint->invoke(NULL, $directory);
			$this->assertFail('un fichier absent devait lever avant le témoin');
		} catch(\Exception) {
			$this->assertPass();
		}

		$write->invoke(NULL, ['version' => 1], $directory);

		$this->assertEquals('{"version":1}', file_get_contents($directory.DemoExportLib::MANIFEST_FILE), 'dans un dossier inscriptible, le témoin s\'écrit');

		chmod($directory, 0500);

		try {
			$write->invoke(NULL, ['version' => 2], $directory);
			$this->assertFail('un dossier non inscriptible devait lever');
		} catch(\Exception) {
			$this->assertPass();
		} finally {
			chmod($directory, 0700);
		}

		$this->assertEquals('{"version":1}', file_get_contents($directory.DemoExportLib::MANIFEST_FILE), 'et le témoin précédent reste entier');

		// Le fichier d'images manque toujours : la publication du témoin rend l'échec au lieu de lever.
		$publish = new \ReflectionMethod(DemoExportLib::class, 'publishManifest');
		$commit = str_repeat('a', 40);

		$failures = $publish->invoke(NULL, $commit, [], $directory);

		$this->assertEquals(1, count($failures), 'un témoin qui ne peut pas s\'écrire rend un échec');
		$this->assertEquals('{"version":1}', file_get_contents($directory.DemoExportLib::MANIFEST_FILE), 'sans toucher au témoin en place');

		file_put_contents($directory.DemoExportLib::IMAGES_FILE, 'contenu');

		$this->assertEquals([], $publish->invoke(NULL, $commit, [], $directory), 'des fichiers lisibles dans un dossier inscriptible publient leur témoin');
		$this->assertEquals($commit, json_decode(file_get_contents($directory.DemoExportLib::MANIFEST_FILE), TRUE)['commit'], 'qui porte le commit de l\'installation');

	}

	public function testNoReadableImageStopsThePublication(): void {

		$root = \media\MediaSetting::$basePath;
		\media\MediaSetting::$basePath = $this->directory.'/storage-empty';
		mkdir(\media\MediaSetting::$basePath, 0700);

		$archive = new \ReflectionMethod(DemoExportLib::class, 'archiveImages');

		try {

			ob_start();
			$failuresMissing = $archive->invoke(NULL, ['product-vignette/'.self::HASH_JPG.'.jpg']);
			$outputMissing = ob_get_clean();

			ob_start();
			$failuresNone = $archive->invoke(NULL, []);
			ob_end_clean();

		} finally {
			\media\MediaSetting::$basePath = $root;
		}

		$this->assertEquals(['Aucune image de la démonstration n\'est lisible sur le stockage.'], $failuresMissing, 'des images annoncées et aucune lisible : la publication s\'arrête');
		$this->assertEquals('', $outputMissing, 'et aucune archive n\'est composée');
		$this->assertEquals([], $failuresNone, 'une démonstration sans image se publie');

	}

	public function testACommitAheadOfUpstreamIsNotPublished(): void {

		StructureSetting::$demoServer = ['user' => 'depot', 'hostname' => 'demo.example.org', 'identity' => $this->getIdentity()];

		foreach([
			'commit propre à l\'installation' => ['head' => str_repeat('a', 40), 'upstream' => str_repeat('b', 40)],
			'amont illisible' => ['head' => str_repeat('a', 40), 'upstream' => NULL],
		] as $name => $head) {

			ob_start();
			$failures = DemoExportLib::export($head);
			$output = ob_get_clean();

			$this->assertEquals(1, count($failures), $name.' : un échec rendu');
			$this->assertEquals('', $output, $name.' : aucune commande composée');

		}

	}

	public function testSendCommandReachesSshAsWritten(): void {

		$server = ['user' => 'depot', 'hostname' => 'demo.example.org', 'identity' => $this->getIdentity()];

		$command = DemoExportLib::getSendCommand($server, 'cat > images.tar.gz.tmp');

		$this->assertEquals([
			'timeout', '--kill-after=10', (string)DemoExportLib::SEND_TIMEOUT,
			'ssh', '-F', 'none', '-T',
			'-i', $server['identity'],
			'-o', 'IdentitiesOnly=yes',
			'-o', 'BatchMode=yes',
			'-o', 'StrictHostKeyChecking=yes',
			'-o', 'UpdateHostKeys=no',
			'-o', 'ForwardAgent=no',
			'-o', 'ConnectTimeout=20',
			'-o', 'ServerAliveInterval=30',
			'depot@demo.example.org',
			'cat > images.tar.gz.tmp',
		], $command);

		// Un ssh de substitution, seul ssh du PATH : il note ses arguments, un par ligne, et ce qu'il lit sur son entrée.
		file_put_contents($this->directory.'/ssh', "#!/bin/sh\nprintf '%s\\n' \"\$@\" > ".$this->directory."/arguments\ncat > ".$this->directory."/received\nexit 7\n");
		chmod($this->directory.'/ssh', 0755);
		file_put_contents($this->directory.'/sent', 'archive');

		$process = proc_open(
			$command,
			[0 => ['file', $this->directory.'/sent', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes,
			NULL,
			['PATH' => $this->directory.':/usr/bin:/bin']
		);

		$this->assertEquals(7, proc_close($process), 'le code de ssh remonte à travers timeout');
		$this->assertEquals(array_slice($command, 4), file($this->directory.'/arguments', FILE_IGNORE_NEW_LINES), 'ssh reçoit chaque argument tel quel, la commande distante en un seul');
		$this->assertEquals('archive', file_get_contents($this->directory.'/received'), 'et le fichier sur son entrée');

	}

	public function testArchiveTakesTheListAsNames(): void {

		$root = $this->directory.'/storage';

		mkdir($root.'/product-vignette/64x64', 0700, TRUE);
		file_put_contents($root.'/product-vignette/'.self::HASH_JPG.'.jpg', 'original');
		file_put_contents($root.'/product-vignette/64x64/'.self::HASH_JPG.'.jpg', 'format');
		file_put_contents($root.'/product-vignette/'.self::HASH_PNG.'.png', 'hors liste');
		file_put_contents($root.'/--checkpoint-action=exec=id', 'option');

		$archive = $this->directory.'/images.tar.gz';

		// Un dossier et un nom en forme d'option dans la liste : le premier n'emmène pas son contenu, le second reste un nom.
		$list = [
			'product-vignette/'.self::HASH_JPG.'.jpg',
			'product-vignette/64x64/'.self::HASH_JPG.'.jpg',
			'product-vignette',
			'--checkpoint-action=exec=id',
		];

		$process = proc_open(
			DemoExportLib::getArchiveCommand($archive, $root),
			[0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes
		);

		fwrite($pipes[0], implode("\0", $list));
		fclose($pipes[0]);

		$this->assertEquals(0, proc_close($process), 'tar réussit');

		$members = new \PharData($archive);
		$names = [];

		foreach(new \RecursiveIteratorIterator($members) as $member) {
			$names[] = substr($member->getPathname(), strlen('phar://'.$archive.'/'));
		}

		sort($names);

		$this->assertEquals([
			'--checkpoint-action=exec=id',
			'product-vignette/'.self::HASH_JPG.'.jpg',
			'product-vignette/64x64/'.self::HASH_JPG.'.jpg',
		], $names, 'l\'archive porte les fichiers listés, sans le reste du dossier, et un nom en forme d\'option est un fichier');

	}

	public function testNothingIsSentWhenCutOff(): void {

		// Le verrou ne se retire pas : il se pose dans un processus à lui.
		$code = '
			\main\MainSetting::cutOff();
			ob_start();
			try {
				new \ReflectionMethod(\structure\DemoExportLib::class, "send")->invoke(NULL, ["user" => "depot", "hostname" => "demo.example.org", "identity" => "/absent"], "rm -f manifest.json", NULL);
				$result = "lancé";
			} catch(\Exception $e) {
				$result = $e->getMessage();
			}
			ob_end_clean();
			echo "\n".json_encode(["result" => $result])."\n";
		';

		$process = proc_open(
			[PHP_BINARY, LIME_DIRECTORY.'/framework/lime.php', '-e', 'dev', '-r', $code],
			[0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes
		);

		$output = explode("\n", stream_get_contents($pipes[1]));
		fclose($pipes[1]);
		proc_close($process);

		$lines = array_values(array_filter($output, fn(string $line) => str_starts_with($line, '{"result":')));

		$this->assertEquals(
			['{"result":"The instance is cut off, nothing is sent to the demo server"}'],
			$lines,
			'sous verrou, l\'envoi lève avant sa commande au lieu de l\'imprimer'
		);

	}

}
?>
