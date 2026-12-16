<?php
namespace help;

/**
 * Le relais vers la lecture déclarée (`LanguageModelLib::check()`, `getRelay()`) : ce qu'une lecture doit
 * déclarer, et ce que fait `setModels()` avec ou sans elle.
 *
 * Lancement : dev/test package=help file=LanguageModelRelay
 */
class LanguageModelRelayTest extends \Test {

	private function getRelay(): array {
		return array_fill_keys(LanguageModelLib::OPERATIONS, fn() => []);
	}

	public function testCheckRefusesAnIncompleteDeclaration(): void {

		$relay = $this->getRelay();

		$this->assertEquals($relay, LanguageModelLib::check([$relay]));
		$this->assertEquals([], LanguageModelLib::check([]), 'aucune lecture');

		$declarations = [
			'deux lectures' => [$relay, $relay],
			'une opération inconnue' => [['autre' => fn() => []] + $relay],
			'une opération manquante' => [array_diff_key($relay, ['setModels' => TRUE])],
			'une opération qui n\'est pas une closure' => [['setModels' => TRUE]],
		];

		foreach($declarations as $case => $declaration) {

			try {
				LanguageModelLib::check($declaration);
				$this->assertTrue(FALSE, $case);
			} catch(\Exception) {
				$this->assertTrue(TRUE, $case);
			}

		}

	}

	/** Sans lecture déclarée, `setModels()` n'a rien à remplacer et ne déclare rien. */
	public function testNoRelayDeclared(): void {

		$property = new \ReflectionProperty(LanguageModelLib::class, 'relay');
		$saved = $property->getValue();
		$property->setValue(NULL, []);

		try {

			$this->assertFalse(LanguageModelLib::exists());

			LanguageModelLib::setModels([]);
			LanguageModelLib::setModels(NULL);
			$this->assertFalse(LanguageModelLib::exists(), 'setModels() sans lecture ne déclare rien');

		} finally {
			$property->setValue(NULL, $saved);
		}

	}

	/** `setModels()` passe ses déclarations telles quelles à la lecture déclarée. */
	public function testRelayPassesItsArguments(): void {

		$property = new \ReflectionProperty(LanguageModelLib::class, 'relay');
		$saved = $property->getValue();

		$received = [];
		$relay = [
			'setModels' => function(...$arguments) use(&$received) {
				$received[] = $arguments;
			},
		];

		$property->setValue(NULL, LanguageModelLib::check([$relay]));

		try {

			LanguageModelLib::setModels([]);
			LanguageModelLib::setModels(NULL);
			$this->assertEquals([[[]], [NULL]], $received);

		} finally {
			$property->setValue(NULL, $saved);
		}

	}

}
?>
