<?php
namespace cash;

/**
 * L'archive d'une structure qui a supprimé un cahier de caisse. `RegisterLib::delete()` efface le cahier et garde
 * ses lignes, marquées supprimées, qui renvoient alors à un cahier absent : l'archive part sans elles, et garde les
 * lignes des cahiers qui restent (`PortabilityObserverLib::getExportModulesFollow()`).
 *
 * L'export refuse de lire dans une transaction : le cahier et les deux lignes se posent dans la base de F1 le temps
 * du cas, puis se retirent.
 *
 * Lancement : dev/test package=cash file=ExportDeletedRegister
 */
class ExportDeletedRegisterTest extends \Test {

	public function testLinesOfADeletedRegisterStayOut(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);
		$eUserOwner = \user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR);

		if($this->assertDecorPresent($eStructure->notEmpty() and $eUserOwner->notEmpty(), 'la structure F1 du décor et son administratrice') === FALSE) {
			return;
		}

		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		$pdo = Cash::model()->pdo();
		$tableRegister = $pdo->api->field(Register::model()->getDatabase()).'.'.$pdo->api->field(Register::model()->getTable());
		$tableCash = $pdo->api->field(Cash::model()->getDatabase()).'.'.$pdo->api->field(Cash::model()->getTable());
		$tableMethod = $pdo->api->field(\payment\Method::model()->getDatabase()).'.'.$pdo->api->field(\payment\Method::model()->getTable());

		$method = (int)$pdo->selectUnique('SELECT MIN(`id`) FROM '.$tableMethod.' WHERE `structure` = '.(int)$eStructure['id']);
		$registerAbsent = (int)$pdo->selectUnique('SELECT COALESCE(MAX(`id`), 0) FROM '.$tableRegister) + 1000;

		$register = NULL;
		$ids = [];
		$parts = [];
		$message = NULL;

		try {

			// Écrits à la main : `build()` refuserait la ligne d'un cahier absent, l'état que laisse la suppression
			// d'un cahier et que le cas pose exprès.
			$pdo->exec('INSERT INTO '.$tableRegister.' (`paymentMethod`, `createdAt`) VALUES ('.$method.', NOW())');
			$register = (int)$pdo->lastInsertId();

			foreach([[$register, Cash::DRAFT], [$registerAbsent, Cash::DELETED]] as [$registerLine, $status]) {
				$pdo->exec('INSERT INTO '.$tableCash.' (`register`, `date`, `amountIncludingVat`, `type`, `source`, `status`, `createdAt`) VALUES ('.$registerLine.', \'1999-01-04\', 1, \''.Cash::CREDIT.'\', \''.Cash::OTHER.'\', \''.$status.'\', NOW())');
				$ids[] = (int)$pdo->lastInsertId();
			}

			$head = \portability\ExportLib::exportPortability($eStructure, $eUserOwner, function() {}, function(string $part) use(&$parts) {
				$parts[] = json_decode($part, TRUE, 512, JSON_THROW_ON_ERROR);
			});

		} catch(\Exception $e) {
			$message = $e->getMessage();
		} finally {

			if($ids !== []) {
				$pdo->exec('DELETE FROM '.$tableCash.' WHERE `id` IN ('.implode(', ', $ids).')');
			}

			if($register !== NULL) {
				$pdo->exec('DELETE FROM '.$tableRegister.' WHERE `id` = '.$register);
			}

		}

		$this->assertEquals(NULL, $message, 'la ligne d\'un cahier supprimé ne refuse pas l\'archive');

		if($message !== NULL) {
			return;
		}

		$columns = array_column($head['modules']['cash\Cash']['columns'], 0);
		$exported = [];

		foreach($parts as [$module, $lines]) {

			if($module === 'cash\Cash') {

				foreach($lines as $line) {
					$exported[] = (int)array_combine($columns, $line)['id'];
				}

			}

		}

		$this->assertTrue(in_array($ids[0], $exported, TRUE), 'la ligne d\'un cahier qui reste part');
		$this->assertFalse(in_array($ids[1], $exported, TRUE), 'la ligne supprimée d\'un cahier supprimé ne part pas');

	}

}
?>
