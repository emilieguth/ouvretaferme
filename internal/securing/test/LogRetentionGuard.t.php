<?php
namespace securing;

/**
 * La purge du journal (`LogLib::clean()`) sur une base qui ne sait pas encore dire si un justificatif existe : une
 * base que la migration n'a pas reprise, où `securingLog` n'a pas la colonne `proof`, et une base sans comptabilité,
 * qui a la colonne sans la table des justificatifs. Le cron purge sans migrer : aucune des deux ne lève, la trace
 * d'un justificatif y reste et le reste de la purge part comme ailleurs.
 *
 * Le cas crée sa base et la supprime à la fin, sans transaction (`CREATE DATABASE` la validerait, ce que
 * `TransactionTest` refuse), d'où ce fichier à côté de `LogRetention.t.php`. Il se reconnecte ensuite à la F1 :
 * `connectDatabase()` porte tous les packages de structure sur la base ouverte pour la suite du lancement.
 *
 * Lancement : dev/test package=securing file=LogRetentionGuard
 */
class LogRetentionGuardTest extends \Test {

	// Hors des identifiants de la base de dev, comme ceux de SandboxTestStructure.t.php
	const STRUCTURE_GUARD = 99999103;

	public function testWithoutProofColumn(): void {

		// La table des justificatifs est là : seule la colonne manque
		$this->runOnBase(function(\PDO $pdo, string $table, string $base, string $baseF1) {
			$pdo->exec('ALTER TABLE '.$table.' DROP COLUMN proof');
			$pdo->exec('CREATE TABLE '.$base.'.'.$pdo->api->field(\proof\Proof::model()->getTable()).' LIKE '.$baseF1.'.'.$pdo->api->field(\proof\Proof::model()->getTable()));
		}, 'sans la colonne proof');

	}

	public function testWithoutProofTable(): void {

		$this->runOnBase(function(\PDO $pdo, string $table, string $base, string $baseF1) {
		}, 'avec la colonne proof, sans table de justificatifs');

	}

	/**
	 * Une base qui porte `securingLog` à la forme de celle de la F1, retouchée par `$prepare`. Deux traces
	 * de 731 jours : un rapprochement de justificatif, qui reste, et la création d'un compte, qui part à la durée par
	 * défaut.
	 */
	private function runOnBase(\Closure $prepare, string $case): void {

		$eStructureF1 = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(\structure\FixtureLib::F1)
			->get();

		if($this->assertDecorPresent($eStructureF1->notEmpty(), 'la structure #'.\structure\FixtureLib::F1.' du décor') === FALSE) {
			return;
		}

		// La F1 migrée porte la colonne `proof`, que la base du cas copie
		\structure\StructureLib::connectDatabase($eStructureF1, migrate: TRUE);

		$eStructure = new \structure\Structure(['id' => self::STRUCTURE_GUARD]);

		$pdo = \structure\Structure::model()->pdo();
		$base = $pdo->api->field(\structure\StructureSetting::getDatabaseName($eStructure));
		$baseF1 = $pdo->api->field(\structure\StructureSetting::getDatabaseName($eStructureF1));
		$table = $base.'.'.$pdo->api->field(Log::model()->getTable());

		$pdo->exec('CREATE DATABASE '.$base);

		try {

			$pdo->exec('CREATE TABLE '.$table.' LIKE '.$baseF1.'.'.$pdo->api->field(Log::model()->getTable()));

			$prepare($pdo, $table, $base, $baseF1);

			// Sans LogLib : la base n'a pas toujours la colonne `proof`, que l'élément écrirait
			foreach([LogSetting::EVENT_PROOF_ATTACH, LogSetting::EVENT_ACCOUNT_CREATE] as $event) {
				$pdo->exec('INSERT INTO '.$table.' (module, event, data, level, channel, doneAt) VALUES ('.$pdo->quote(LogSetting::EVENTS[$event][0]).', '.$pdo->quote($event).', '.$pdo->quote('{}').', '.$pdo->quote(LogSetting::EVENTS[$event][1]).', '.$pdo->quote(Log::WEB).', NOW() - INTERVAL 731 DAY)');
			}

			\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

			$raised = 'rien';

			try {
				LogLib::clean();
			} catch(\Throwable $e) {
				$raised = $e::class.' '.$e->getMessage();
			}

			$this->assertEquals('rien', $raised, 'la purge ne lève pas ('.$case.')');

			$remaining = $pdo->query('SELECT event FROM '.$table.' ORDER BY event')->fetchAll(\PDO::FETCH_COLUMN);

			$this->assertEquals([LogSetting::EVENT_PROOF_ATTACH], $remaining, 'la trace du justificatif reste, la création du compte part ('.$case.')');

		} finally {

			$pdo->exec('DROP DATABASE '.$base);

			\structure\StructureLib::connectDatabase($eStructureF1, migrate: FALSE);

		}

	}

}
?>
