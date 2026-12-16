<?php
namespace work;

/**
 * La taille d'un plateau de semis : longueur et largeur en cm dans `routineValue` (`RoutineLib::checkTray()`),
 * les deux ensemble, 60 × 40 quand aucune n'est donnée, et la place qu'elles donnent dans la pépinière
 * (`Tool::getTrayArea()`).
 *
 * Lancement : dev/test package=work file=ToolTray
 */
class ToolTrayTest extends \Test {

	private function check(array $values): ?array {

		$fw = new \FailWatch();
		$checked = RoutineLib::checkTray($values);

		return $fw->ok() ? $checked : NULL;

	}

	public function testSizeHasADefault(): void {

		$default = ['value' => 77, 'length' => Tool::TRAY_LENGTH_DEFAULT, 'width' => Tool::TRAY_WIDTH_DEFAULT];

		$this->assertEquals($default, $this->check(['value' => '77']));
		$this->assertEquals($default, $this->check(['value' => '77', 'length' => '', 'width' => '']), 'le formulaire poste deux champs vides');

	}

	public function testSizeGoesTogether(): void {

		$this->assertEquals(['value' => 77, 'length' => 53, 'width' => 31], $this->check(['value' => '77', 'length' => '53', 'width' => '31']));
		$this->assertEquals(NULL, $this->check(['value' => '77', 'length' => '53', 'width' => '']), 'longueur sans largeur');
		$this->assertEquals(NULL, $this->check(['value' => '77', 'width' => '31']), 'largeur sans longueur');
		$this->assertEquals(NULL, $this->check(['value' => '77', 'length' => '0', 'width' => '31']), 'une longueur nulle');
		$this->assertEquals(NULL, $this->check(['value' => '77', 'length' => '53.5', 'width' => '31']), 'un demi-centimètre');
		$this->assertEquals(NULL, $this->check(['value' => '77', 'length' => '530', 'width' => '310']), 'une taille en millimètres');
		$this->assertEquals(NULL, $this->check(['length' => '53', 'width' => '31']), 'une taille sans mottes');

	}

	public function testOnlyKnownKeysAreKept(): void {

		$this->assertEquals(['value' => 77, 'length' => 53, 'width' => 31], $this->check(['value' => 77, 'length' => 53, 'width' => 31, 'color' => '<b>']));

	}

	public function testTrayArea(): void {

		$tool = fn(?string $routineName, ?array $routineValue) => new Tool(['routineName' => $routineName, 'routineValue' => $routineValue]);

		$this->assertEquals(0.1643, $tool('tray', ['value' => 77, 'length' => 53, 'width' => 31])->getTrayArea());
		$this->assertEquals(NULL, $tool(NULL, NULL)->getTrayArea());

	}

}
?>
