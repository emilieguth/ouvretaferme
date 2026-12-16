<?php
namespace data;

/**
 * Ce que `check=1` ajoute à un bloc `php controle` pour qu'il tourne en lecture seule, et ce qu'il lit
 * d'une erreur qui en sort. Aucun processus n'est lancé ici : la bascule elle-même s'éprouve sous le
 * compte qui la porte, dans `agent/test/MigrationReadOnly.t.php`.
 *
 * Lancement : dev/test package=data file=MigrationReadOnly
 */
class MigrationReadOnlyTest extends \Test {

	const CORPUS = __DIR__.'/migration-format';

	public function testCommandSwitchesBeforeTheBlock(): void {

		$code = 'echo "A JOUER\n";'."\n".'// fin';

		$this->assertEquals(['-e', 'prod', '-r', $code], MigrationPlayLib::getCommandPhp($code, 'prod'), 'sans lecture seule, le code part tel quel');

		$command = MigrationPlayLib::getCommandPhp($code, 'prod', TRUE);

		$this->assertTrue(str_starts_with($command[3], 'try { \data\MigrationPlayLib::readOnly(); echo "A JOUER\n";'), 'la bascule est la première instruction, sur la première ligne du bloc');
		$this->assertTrue(str_contains($command[3], '// fin'."\n".'} catch('), 'un commentaire en fin de bloc n\'avale pas la fermeture');

		$commands = [];
		$run = function(array $command) use (&$commands): array {
			$commands[] = $command[3];
			return ['code' => 0, 'output' => "DEJA JOUEE\n"];
		};

		$step = $this->getStep('echo "DEJA JOUEE\n";');

		MigrationPlayLib::control($step, 'x', 'dev', $run);
		MigrationPlayLib::control($step, 'x', 'dev', $run, readOnly: TRUE);
		MigrationPlayLib::play($step, 'x', 'dev', [], $run);

		$this->assertEquals([FALSE, TRUE, FALSE], array_map(fn(string $code) => str_contains($code, 'readOnly()'), $commands), 'seul le contrôle demandé en lecture seule bascule, play=1 garde le compte qui écrit');

	}

	public function testReadsTheCauseOfAnError(): void {

		$denied = function(int $code, string $message): \PDOException {
			$e = new \PDOException($message);
			$e->errorInfo = ['42000', $code, $message];
			return $e;
		};

		$this->assertEquals('ecriture', MigrationPlayLib::getReadOnlyCause(new \QueryDatabaseException('INSERT command denied to user \'agent\'@\'localhost\' for table \'x\' - Full SQL query: …', 1142)));
		$this->assertEquals('ecriture', MigrationPlayLib::getReadOnlyCause($denied(1142, 'ALTER command denied to user \'agent\'@\'localhost\' for table \'x\'')));
		$this->assertEquals('ecriture', MigrationPlayLib::getReadOnlyCause(new \ModuleException('SQL error: UPDATE command denied to user \'agent\'@\'localhost\' for table \'x\' - Full SQL query: …', 1142)), 'un refus repris par l\'ORM se lit aussi');
		$this->assertEquals('ecriture', MigrationPlayLib::getReadOnlyCause(new \Exception('enveloppe', 0, new \QueryDatabaseException('DROP command denied to user \'agent\'@\'localhost\' for table \'x\'', 1142))), 'la cause se lit sous une erreur qui l\'enveloppe');
		$this->assertEquals('ecriture', MigrationPlayLib::getReadOnlyCause($denied(1142, 'SELECT with locking clause command denied to user \'agent\'@\'localhost\' for table \'x\'')), 'un SELECT qui verrouille demande un droit d\'écriture');
		$this->assertEquals('droit', MigrationPlayLib::getReadOnlyCause(new \QueryDatabaseException('Access denied for user \'agent\'@\'localhost\' to database \'x\'', 1044)), '1044 ne dit pas si l\'instruction lisait');
		$this->assertEquals('base', MigrationPlayLib::getReadOnlyCause($denied(1142, 'SQLSTATE[42000]: Syntax error or access violation: 1142 SHOW VIEW command denied to user \'agent\'@\'localhost\' for table \'x\'')));
		$this->assertEquals('base', MigrationPlayLib::getReadOnlyCause($denied(1142, 'SELECT command denied to user \'agent\'@\'localhost\' for table \'x\'')));
		$this->assertEquals('base', MigrationPlayLib::getReadOnlyCause(new \Exception('Could not find server for database \'x\'')));
		$this->assertEquals('compte', MigrationPlayLib::getReadOnlyCause(new \Exception(MigrationPlayLib::READ_ONLY_MARK.' compte')));
		$this->assertEquals(NULL, MigrationPlayLib::getReadOnlyCause(new \QueryDatabaseException('Table \'x\' doesn\'t exist', 1146)), 'une erreur qui ne tient pas à la lecture seule reste une erreur du contrôle');
		$this->assertEquals(NULL, MigrationPlayLib::getReadOnlyCause(new \Exception('INSERT command denied')));

		$this->assertEquals(MigrationPlayLib::READ_ONLY_REFUSALS['ecriture'], MigrationPlayLib::getReadOnlyMessage("avant\n\n".MigrationPlayLib::READ_ONLY_MARK." ecriture\nPHP Fatal error: …\n"));
		$this->assertEquals(NULL, MigrationPlayLib::getReadOnlyMessage("DEJA JOUEE\n"));
		$this->assertEquals(NULL, MigrationPlayLib::getReadOnlyMessage(MigrationPlayLib::READ_ONLY_MARK." autre\n"));
		$this->assertEquals(MigrationPlayLib::READ_ONLY_REFUSALS['base'], MigrationPlayLib::getReadOnlyMessage(MigrationPlayLib::READ_ONLY_MARK." autre\n".MigrationPlayLib::READ_ONLY_MARK." base\n"), 'une ligne du bloc ne cache pas la marque');

		// Un bloc arrêté par la lecture seule ne rend pas le verdict qu'il a imprimé, même sorti en 0.
		$control = MigrationPlayLib::control($this->getStep('x'), 'x', 'dev', fn(array $command) => ['code' => 0, 'output' => MigrationPlayLib::READ_ONLY_MARK." ecriture\nDEJA JOUEE\n"], readOnly: TRUE);

		$this->assertEquals(['ILLISIBLE', MigrationPlayLib::READ_ONLY_REFUSALS['ecriture']], [$control['verdict'], $control['message']]);

	}

	/**
	 * Sous `alone=1`, un contrôle que la lecture seule arrête, ou un compte de lecture absent, ne vaut
	 * jamais A JOUER : la commande de l'étape ne part pas.
	 */
	public function testNothingIsPlayedBehindAnUnreadableControl(): void {

		$step = $this->getStep('echo "A JOUER\n";');

		foreach(['compte', 'ecriture', 'base', 'droit', 'requete'] as $cause) {

			$commands = [];
			$run = function(array $command) use (&$commands, $cause): array {
				$commands[] = $command[3];
				return ['code' => 0, 'output' => MigrationPlayLib::READ_ONLY_MARK.' '.$cause."\nA JOUER\n"];
			};

			$played = MigrationPlayLib::play($step, 'x', 'dev', [], $run, TRUE);

			$this->assertEquals([MigrationPlayLib::STATE_FAILED, 'ILLISIBLE', FALSE], [$played['state'], $played['verdict'], $played['launched']], $cause);
			$this->assertEquals('Le contrôle ne répond pas, rien n\'a été joué. '.MigrationPlayLib::READ_ONLY_REFUSALS[$cause], $played['message'], $cause);
			$this->assertEquals(1, count($commands), 'seul le contrôle est parti, '.$cause);
			$this->assertTrue(str_contains($commands[0], 'readOnly()'), $cause);

		}

		// Le même contrôle, sans lecture seule, laisse jouer : la marque n'arrête que sous alone.
		$outputs = [['code' => 0, 'output' => "A JOUER\n"], ['code' => 0, 'output' => "pose\n"], ['code' => 0, 'output' => "DEJA JOUEE\n"]];
		$played = MigrationPlayLib::play($step, 'x', 'dev', [], function(array $command) use (&$outputs): array {
			return array_shift($outputs);
		});

		$this->assertEquals([MigrationPlayLib::STATE_PLAYED, TRUE], [$played['state'], $played['launched']]);

	}

	/**
	 * Une étape php de dev dont le contrôle est ce code.
	 */
	private function getStep(string $code): array {

		$reading = MigrationFormatLib::read(file_get_contents(self::CORPUS.'/jouable-en-dev.md'));

		$this->assertEquals([], $reading['refusals'], 'jouable-en-dev se lit sans refus');

		$step = $reading['steps'][0];

		foreach($step['blocks'] as $position => $block) {

			if($block['role'] === 'controle') {
				$step['blocks'][$position]['code'] = $code;
			}

		}

		return $step;

	}

}
?>
