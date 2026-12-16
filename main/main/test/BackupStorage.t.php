<?php
namespace main;

/**
 * L'envoi nocturne du stockage, et le contrôle de la nuit suivante qui dit quelle archive manque.
 *
 * L'archive du stockage s'écrivait sur le disque du serveur par une ligne de la crontab système,
 * puis partait par scp. Elle pesait 24,8 Go pour 22 Go libres en novembre 2026 : la ligne a été
 * commentée, plus rien n'a fabriqué l'archive, et le scp de 4 h 15 a échoué en code 255 deux nuits
 * de suite sans que le contrôle de l'espace disque le voie, puisqu'il additionnait les dossiers et
 * que ceux des bases étaient pleins. L'archive part désormais par un tube, de tar au serveur de
 * sauvegarde, et chaque archive de la veille se cherche sous son nom.
 *
 * Le tube se joue pour de vrai, avec un tar et un ssh de substitution placés en tête du PATH : ce
 * qui s'éprouve est l'enchaînement des codes de sortie, que la seule lecture de la commande ne
 * prouve pas. Aucune connexion ne part.
 *
 * Lancement : dev/test package=main file=BackupStorage
 */
class BackupStorageTest extends \Test {

	const DAY = '2026-11-01';
	const DIRECTORY = '/srv/otf-backup/';
	const ARCHIVE = self::DIRECTORY.BackupLib::STORAGE_FOLDER.'/'.self::DAY.'.tar.gz';

	/**
	 * Joue la commande avec un tar qui sort en `$tar` et un ssh dont l'envoi sort en `$send`, et rend
	 * le code de la commande et les commandes que ssh a reçues pour le serveur, dans l'ordre.
	 */
	private function run(int $tar, int $send): array {

		$directory = sys_get_temp_dir().'/backup-storage-'.getmypid();
		$log = $directory.'/ssh.log';

		if(is_dir($directory) === FALSE) {
			mkdir($directory);
		}

		file_put_contents($directory.'/tar', "#!/bin/sh\necho archive\nexit \$TAR_CODE\n");
		file_put_contents($directory.'/ssh', "#!/bin/sh\necho \"\$2\" >> \"\$SSH_LOG\"\ncase \"\$2\" in \"cat >\"*) cat > /dev/null; exit \$SEND_CODE;; esac\nexit 0\n");
		chmod($directory.'/tar', 0755);
		chmod($directory.'/ssh', 0755);

		if(is_file($log)) {
			unlink($log);
		}

		$process = proc_open(
			['env', 'TAR_CODE='.$tar, 'SEND_CODE='.$send, 'SSH_LOG='.$log, 'PATH='.$directory.':/usr/bin:/bin', 'sh', '-c', BackupLib::getStorageCommand(self::DAY, 'ubuntu', 'backup.test', self::DIRECTORY)],
			[1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes
		);

		$code = proc_close($process);

		$remote = is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [];

		unlink($directory.'/tar');
		unlink($directory.'/ssh');

		if(is_file($log)) {
			unlink($log);
		}

		rmdir($directory);

		return [$code, $remote];

	}

	public function testArchiveIsRenamedAfterASuccessfulSend(): void {

		[$code, $remote] = $this->run(0, 0);

		$this->assertEquals(0, $code, 'tar et l\'envoi réussis');
		$this->assertEquals(['cat > '.self::ARCHIVE.'.tmp', 'mv '.self::ARCHIVE.'.tmp '.self::ARCHIVE], $remote, 'l\'archive arrive sous son nom temporaire, puis prend son nom définitif');

	}

	public function testAFileChangedDuringReadingDoesNotFail(): void {

		[$code, $remote] = $this->run(1, 0);

		$this->assertEquals(0, $code, 'le code 1 de tar, un fichier changé pendant sa lecture, ne fait pas échouer la sauvegarde');
		$this->assertEquals(2, count($remote), 'et l\'archive prend son nom définitif');

	}

	public function testAFailingTarKeepsTheTemporaryName(): void {

		[$code, $remote] = $this->run(2, 0);

		$this->assertEquals(2, $code, 'l\'échec de tar remonte avec son code');
		$this->assertEquals(['cat > '.self::ARCHIVE.'.tmp'], $remote, 'l\'archive tronquée garde son nom temporaire');

	}

	public function testAFailingSendKeepsTheTemporaryName(): void {

		[$code, $remote] = $this->run(0, 255);

		$this->assertEquals(255, $code, 'l\'échec de l\'envoi remonte avec le code de ssh');
		$this->assertEquals(['cat > '.self::ARCHIVE.'.tmp'], $remote, 'l\'archive incomplète garde son nom temporaire');

	}

	public function testEveryArchiveOfTheDayIsThere(): void {

		$lines = ['mysql/2026-10-31.tar.gz', 'mysql/2026-10-31-structure.tar.gz', 'storage/2026-10-31.tar.gz'];

		$this->assertEquals(NULL, BackupLib::getMissingBackupsMessage('2026-10-31', $lines), 'les trois archives sous leur nom définitif');

	}

	public function testAMissingArchiveIsNamed(): void {

		// La nuit du 31/10 en production : les bases sont sauvegardées, le stockage ne l'est pas
		$lines = ['mysql/2026-10-31.tar.gz', 'mysql/2026-10-31-structure.tar.gz'];

		$message = BackupLib::getMissingBackupsMessage('2026-10-31', $lines);

		$this->assertTrue($message !== NULL and str_contains($message, 'storage/2026-10-31.tar.gz'), 'l\'archive du stockage manque : '.$message);
		$this->assertFalse(str_contains($message, 'mysql/'), 'les archives présentes ne sont pas nommées');

	}

	public function testATemporaryNameIsNotABackup(): void {

		$lines = ['mysql/2026-10-31.tar.gz', 'mysql/2026-10-31-structure.tar.gz', 'storage/2026-10-31.tar.gz.tmp'];

		$this->assertTrue(str_contains((string)BackupLib::getMissingBackupsMessage('2026-10-31', $lines), 'storage/2026-10-31.tar.gz.'), 'une archive restée sous son nom temporaire manque');

	}

	public function testASilentServerMissesEverything(): void {

		$message = BackupLib::getMissingBackupsMessage('2026-10-31', []);

		foreach(BackupLib::getExpectedBackups('2026-10-31') as $archive) {
			$this->assertTrue(str_contains($message, $archive), $archive.' manque quand le serveur ne répond pas');
		}

	}

}
?>
