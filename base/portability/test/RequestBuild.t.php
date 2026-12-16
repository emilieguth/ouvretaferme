<?php
namespace portability;

/**
 * L'archive écrite par la tâche : son contenu, la forme de chaque valeur dans le SQL, et le chargement du SQL de
 * la structure dans une base jetable, qui rend les lignes envoyées.
 *
 * L'export refuse de lire dans une transaction : la classe n'en ouvre pas, et n'écrit qu'un dossier jetable et la
 * base `dev_portability_test`, qu'elle efface en sortant. Rien ne s'écrit sur la base du décor.
 *
 * Lancement : dev/test package=portability file=RequestBuild
 */
class RequestBuildTest extends \Test {

	const BASE = 'dev_portability_test';

	private string $directory = '';
	private ?string $directoryInitial = NULL;

	public function setUp(): void {

		$this->directoryInitial = PortabilitySetting::$directory;
		$this->directory = sys_get_temp_dir().'/otf-portability-test-'.getmypid();

		PortabilitySetting::$directory = $this->directory;

	}

	public function tearDown(): void {

		PortabilitySetting::$directory = $this->directoryInitial;

		if(is_dir($this->directory)) {

			$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

			foreach($files as $file) {
				if($file->isDir()) {
					rmdir($file->getPathname());
				} else {
					unlink($file->getPathname());
				}
			}

			rmdir($this->directory);

		}

	}

	/**
	 * Une valeur relue telle que MySQL la lit dans le fichier, sous l'échappement par défaut puis sans la barre
	 * oblique inverse : le fichier se charge à l'identique dans les deux.
	 */
	public function testValuesReadBackAsSent(): void {

		$pdo = \structure\Structure::model()->pdo();

		$text = "l'apostrophe \"guillemet\" \\ barre ; point-virgule \0 nul -- tiret é 🥕";

		$cases = [
			[['name', 'text16', \portability\ExportLib::ROLE_VALUE], $text, $text],
			[['name', 'text16', \portability\ExportLib::ROLE_VALUE], '', ''],
			[['data', 'json', \portability\ExportLib::ROLE_VALUE], '{"a": "\'"}', '{"a": "\'"}'],
			[['amount', 'decimal', \portability\ExportLib::ROLE_VALUE], '-12.50', '-12.50'],
			[['ratio', 'float32', \portability\ExportLib::ROLE_VALUE], '1.5e-7', '1.5E-7'],
			[['hash', 'binary32', \portability\ExportLib::ROLE_HEX], '00FF7A', "\x00\xFF\x7A"],
			[['hash', 'binary32', \portability\ExportLib::ROLE_HEX], '', ''],
		];

		$modes = $pdo->select('SELECT @@SESSION.sql_mode', \PDO::FETCH_NUM)->fetchColumn();

		try {

			foreach(['', ',NO_BACKSLASH_ESCAPES'] as $mode) {

				$pdo->exec('SET SESSION sql_mode = '.$pdo->api->quote($modes.$mode));

				foreach($cases as [$column, $value, $expected]) {

					$read = $pdo->select('SELECT '.SqlLib::getValue($column, $value), \PDO::FETCH_NUM)->fetchColumn();

					$this->assertEquals($expected, (string)$read, $column[1].' relu tel qu\'envoyé'.($mode === '' ? '' : ' sans barre oblique inverse'));

				}

			}

		} finally {
			$pdo->exec('SET SESSION sql_mode = '.$pdo->api->quote($modes));
		}

		$this->assertEquals('NULL', SqlLib::getValue(['name', 'text16', \portability\ExportLib::ROLE_VALUE], NULL), 'une valeur vide s\'écrit NULL');

		foreach([
			[['id', 'serial32', \portability\ExportLib::ROLE_ID], '1); DROP TABLE x; --'],
			[['amount', 'decimal', \portability\ExportLib::ROLE_VALUE], '0x41'],
			[['hash', 'binary32', \portability\ExportLib::ROLE_HEX], "41' OR '1"],
		] as [$column, $value]) {

			try {
				SqlLib::getValue($column, $value);
				$this->assertFail('une valeur de '.$column[1].' qui n\'a pas sa forme est refusée');
			} catch(\Exception) {
				$this->assertPass();
			}

		}

	}

	/**
	 * L'archive de F1, lue par son administratrice : trois fichiers, et le SQL de la structure se charge dans une
	 * base vide avec chacune des lignes envoyées.
	 */
	public function testBuildsLoadableArchive(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eUser = \user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eUser->notEmpty(), 'la structure F1 du décor et son administratrice') === FALSE) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure);

		$file = $this->directory.'/'.$eStructure['id'].'/1.tar.gz';

		$size = RequestLib::build($eStructure, $eUser, $file);

		$this->assertEquals(filesize($file), $size, 'la taille rendue est celle du fichier');
		$this->assertEquals('640', substr(sprintf('%o', fileperms($file)), -3), 'le fichier ne se lit que par le compte et son groupe');
		$this->assertEquals('750', substr(sprintf('%o', fileperms(dirname($file))), -3), 'le dossier de la structure aussi');
		$this->assertEquals([basename($file)], array_values(array_diff(scandir(dirname($file)), ['.', '..'])), 'le dossier d\'essai est effacé');

		$extracted = $this->directory.'/extracted';
		mkdir($extracted);

		new \PharData($file)->extractTo($extracted);

		$this->assertEquals(['LISEZMOI.txt', 'commune.sql', 'structure.sql'], array_values(array_diff(scandir($extracted), ['.', '..'])), 'l\'archive porte trois fichiers');

		$common = file_get_contents($extracted.'/commune.sql');
		$this->assertFalse(str_contains($common, \structure\FixtureLib::AUTHOR) or str_contains($common, bin2hex(\structure\FixtureLib::AUTHOR)), 'aucune adresse e-mail de compte ne part');
		$this->assertFalse((bool)preg_match('/AUTO_INCREMENT=[0-9]/', $common), 'aucun compteur de la base commune ne part');

		$pdo = \structure\Structure::model()->pdo();
		$base = $pdo->api->field(self::BASE);

		$pdo->exec('DROP DATABASE IF EXISTS '.$base);
		$pdo->exec('CREATE DATABASE '.$base);

		try {

			$pdo->exec('USE '.$base);

			$inserted = 0;

			$statements = array_merge(
				explode(";\n\n", file_get_contents($extracted.'/commune.sql')),
				explode(";\n\n", file_get_contents($extracted.'/structure.sql'))
			);

			foreach($statements as $statement) {

				if(trim($statement) === '') {
					continue;
				}

				$pdo->exec($statement);

				if(str_starts_with($statement, 'INSERT INTO ')) {
					$inserted += substr_count($statement, "),\n(") + 1;
				}

			}

			$tables = (int)$pdo->select('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '.$pdo->api->quote(self::BASE), \PDO::FETCH_NUM)->fetchColumn();

			$this->assertTrue($tables > 0, 'les tables se créent');
			$this->assertTrue($inserted > 0, 'et reçoivent des lignes');

			$counted = 0;

			foreach($pdo->select('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '.$pdo->api->quote(self::BASE), \PDO::FETCH_NUM)->fetchAll() as [$table]) {
				$counted += (int)$pdo->select('SELECT COUNT(*) FROM '.$base.'.'.$pdo->api->field($table), \PDO::FETCH_NUM)->fetchColumn();
			}

			$this->assertEquals($inserted, $counted, 'chaque ligne envoyée est chargée');

		} finally {
			$pdo->exec('USE '.$pdo->api->field(\structure\Structure::model()->getDatabase()));
			$pdo->exec('DROP DATABASE IF EXISTS '.$base);
		}

	}

	/**
	 * La tâche écrit l'archive, date la ligne et prévient le demandeur, à son adresse seule. La ligne et la tâche
	 * s'écrivent hors transaction, l'export refusant d'en lire une : le test les retire en sortant. L'envoi ne
	 * s'observe pas en dev pour une adresse du décor, hors de `MailSetting::$devSendOnly` : le test lit le
	 * destinataire que la tâche choisit.
	 */
	public function testTaskBuildsOnce(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eUser = \user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eUser->notEmpty(), 'la structure F1 du décor et son administratrice') === FALSE) {
			return;
		}

		$openInitial = PortabilitySetting::$open;
		PortabilitySetting::$open = fn(): bool => TRUE;

		\structure\StructureLib::connectDatabase($eStructure);

		try {

			RequestLib::request($eStructure, $eUser);

			$eRequest = RequestLib::getByStructure($eStructure);
			$eTask = \queue\TaskLib::getByElements($eStructure['id'], PortabilitySetting::ARCHIVE, [$eRequest['id']])[$eRequest['id']];

			RequestLib::buildByTask($eTask);

			$eRequestReady = RequestLib::getByStructure($eStructure);

			$this->assertEquals(Request::READY, $eRequestReady['status'], 'la tâche laisse l\'archive prête');
			$this->assertEquals(filesize(RequestLib::getFile($eRequestReady)), $eRequestReady['size'], 'la ligne porte la taille du fichier');
			$this->assertEquals(\structure\FixtureLib::AUTHOR, RequestLib::getRecipient(\user\UserLib::getById($eRequestReady['user']['id'], ['email'])), 'le destinataire est l\'adresse du demandeur');

			$readyAt = $eRequestReady['readyAt'];
			$mtime = filemtime(RequestLib::getFile($eRequestReady));

			$this->setClock(date('Y-m-d H:i:s', strtotime($readyAt.' + 1 hour')));

			RequestLib::buildByTask($eTask);

			clearstatcache();

			$this->assertEquals($readyAt, RequestLib::getByStructure($eStructure)['readyAt'], 'une tâche servie deux fois ne réécrit pas la ligne');
			$this->assertEquals($mtime, filemtime(RequestLib::getFile($eRequestReady)), 'ni l\'archive');

		} finally {

			PortabilitySetting::$open = $openInitial;

			$eRequest = RequestLib::getByStructure($eStructure);

			// Une demande neuve, rendue quand aucune ligne n'existe, ne porte pas d'identifiant
			if($eRequest->offsetExists('id')) {
				RequestLib::delete($eRequest);
			}

			\queue\TaskLib::deleteByReference($eStructure['id'], PortabilitySetting::ARCHIVE);

		}

	}

	public function testTarHeader(): void {

		$header = TarLib::getHeader('structure.sql', 1234, 0);

		$this->assertEquals(TarLib::BLOCK, strlen($header), 'un en-tête fait un bloc');
		$this->assertEquals("ustar\0", substr($header, 257, 6), 'au format ustar');

		$sum = array_sum(array_map(ord(...), str_split(substr_replace($header, str_repeat(' ', 8), 148, 8))));
		$this->assertEquals($sum, octdec(trim(substr($header, 148, 7), "\0 ")), 'sa somme de contrôle est juste');

		foreach(['../commune.sql', '-rf', 'a/b.sql', ''] as $name) {

			try {
				TarLib::getHeader($name, 0, 0);
				$this->assertFail('le nom '.$name.' est refusé');
			} catch(\Exception) {
				$this->assertPass();
			}

		}

	}

}
?>
