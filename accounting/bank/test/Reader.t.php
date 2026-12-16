<?php
namespace bank;

/**
 * La façade de la lecture des relevés PDF (`ReaderLib`) : ce qu'une lecture doit déclarer, et ce que
 * deviennent le geste et le dépôt quand aucune ne l'est.
 *
 * Lancement : dev/test package=bank file=Reader
 */
class ReaderTest extends StatementReadFixtureTest {

	private function getReader(): array {
		return array_fill_keys(ReaderLib::OPERATIONS, fn() => NULL);
	}

	public function testCheckRefusesAnIncompleteDeclaration(): void {

		$reader = $this->getReader();

		$this->assertEquals($reader, ReaderLib::check([$reader]));
		$this->assertEquals([], ReaderLib::check([]), 'aucune lecture');

		$declarations = [
			'deux lectures' => [$reader, $reader],
			'une opération inconnue' => [['autre' => fn() => NULL] + $reader],
			'une opération manquante' => [array_diff_key($reader, ['read' => TRUE])],
			'une opération qui n\'est pas une closure' => [['read' => TRUE] + $reader],
		];

		foreach($declarations as $case => $declaration) {

			try {
				ReaderLib::check($declaration);
				$this->assertTrue(FALSE, $case);
			} catch(\Exception) {
				$this->assertTrue(TRUE, $case);
			}

		}

	}

	/**
	 * Sans lecture déclarée, le geste lève sous un code autre que 400, et le dépôt fait naître le relevé
	 * refusé pour lecture interrompue, sans tâche dans la file.
	 */
	public function testNoReaderDeclared(): void {

		self::getReaderProperty()->setValue(NULL, []);

		$this->assertFalse(ReaderLib::exists());

		try {
			ReaderLib::read(NULL, '%PDF-1.4', $this->eStructure, \Clock::timestamp() + 60, fn(array $reading) => NULL);
			$this->assertTrue(FALSE, 'la lecture lève');
		} catch(ReaderMissingException $exception) {
			$this->assertEquals(500, $exception->getCode(), 'une installation mal câblée, pas une donnée refusée');
		}

		$tasks = $this->countTasks();

		$eImport = $this->deposit();

		$this->assertEquals(Import::REFUSED, $eImport['status'], 'le relevé déposé est refusé');
		$this->assertEquals(Import::INTERRUPTED, $eImport['refusal'], 'pour lecture interrompue');
		$this->assertTrue($eImport['processedAt'] !== NULL, 'et conclu');
		$this->assertEquals(NULL, $eImport['startDate'], 'sans couvrir aucun jour');
		$this->assertEquals($tasks, $this->countTasks(), 'aucune lecture n\'attend dans la file');

	}

	/** La lecture déclarée par le décor (`StatementReadFixtureTest::setUp()`), sans dépendre du package qui déclare celle de l'installation. */
	public function testAReaderDeclared(): void {

		$this->assertTrue(ReaderLib::exists());

		$tasks = $this->countTasks();

		$this->assertEquals(Import::PROCESSING, $this->deposit()['status'], 'le relevé déposé attend sa lecture');
		$this->assertEquals($tasks + 1, $this->countTasks(), 'dans la file');

	}

	private function countTasks(): int {

		return \queue\Task::model()
			->whereReference($this->eStructure['id'])
			->whereAction(StatementReadLib::TREAT)
			->count();

	}

}
?>
