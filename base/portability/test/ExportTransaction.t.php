<?php
namespace portability;

/**
 * L'export d'une structure en copie refuse de tourner dans la transaction de son appelant : il pose
 * lui-même son isolation, qu'une transaction déjà ouverte ne prendrait pas, et un refus en cours de lecture
 * annule toute la pile, donc celle de l'appelant avec. La transaction ouverte ici est celle de `TransactionTest`.
 *
 * Lancement : dev/test package=portability file=ExportTransaction
 */
class ExportTransactionTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return \structure\Structure::model();
	}

	/**
	 * Le refus tombe avant toute lecture : la structure nommée est celle qui partirait.
	 */
	public function testExportRefusesOpenTransaction(): void {

		$eStructure = new \structure\Structure([
			'id' => \structure\FixtureLib::F1,
			'type' => \structure\Structure::PRODUCER,
			'producerType' => \structure\Structure::TRAINING,
			'status' => \structure\Structure::ACTIVE,
		]);

		$parts = 0;
		$message = NULL;

		try {
			ExportLib::export($eStructure, 'test', function(string $part) use(&$parts) {
				$parts++;
			});
		} catch(\Exception $e) {
			$message = $e->getMessage();
		}

		$this->assertEquals('Export cannot run inside an open transaction', $message, 'l\'export refuse la transaction de son appelant');
		$this->assertEquals(0, $parts, 'aucune part n\'est remise');
		$this->assertTrue(\structure\Structure::model()->inTransaction(), 'la transaction de l\'appelant est restée ouverte');

	}

}
?>
