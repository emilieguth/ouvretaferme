<?php
namespace main;

/**
 * Sur la démo, on n'en sort que par la bande (décidé le 2026-11-28) : les boutons « Quitter la démo » de la barre
 * d'une structure et de la barre des pages de base sont partis avec elle. Le code qui les posait ne joue que sous
 * `OTF_DEMO`, que la dev ne pose pas : rien ne rappellerait à celui qui en remettrait un qu'un second bouton double
 * la bande.
 *
 * L'inventaire relève, hors tests, chaque citation de `MainSetting::DEMO_EXIT` et chaque chaîne qui porte
 * « Quitter la démo », et les confronte à `EXITS`, dans les deux sens.
 *
 * Ce qu'il ne voit pas : un bouton qui mènerait hors de la démo par une autre adresse que `DEMO_EXIT` sous un autre
 * libellé, et une citation par `static::` ou par une classe en variable.
 *
 * Lancement : dev/test package=main file=DemoExitSentinel
 */
class DemoExitSentinelTest extends \dev\SentinelTest {

	const LABEL = 'Quitter la démo';

	/** Ce qui fait sortir de la démo, `<fichier>:<ce qui est cité>`, et pourquoi. */
	const EXITS = [
		'main/main/view/Root.php:DEMO_EXIT' => 'le bouton de la bande de la démo, seule sortie',
		'main/main/view/Root.php:'.self::LABEL => 'le libellé de ce bouton',
	];

	public function init(): void {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_ends_with($file, '.t.php') or str_contains($file, '/test/')) {
				continue;
			}

			$code = file_get_contents($path);

			if(str_contains($code, 'DEMO_EXIT') === FALSE and str_contains($code, self::LABEL) === FALSE) {
				continue;
			}

			foreach(self::getExits($code) as $key => $line) {
				$this->addFoundKey('exit', $file, $key, $line);
			}

		}

	}

	public function testExitsAreDeclared(): void {

		$this->assertDeclared('exit', self::EXITS, 'sortie de la démo hors de la bande : la bande (RootTemplate::getDemoBand()) en fait déjà sortir, retirer le bouton, ou déclarer la sortie dans EXITS avec sa raison');

	}

	public function testDetector(): void {

		$code = '<?php $a = \main\MainSetting::DEMO_EXIT; $b = s("Quitter la démo"); $c = MainSetting::DEMO_EXIT; // \main\MainSetting::DEMO_EXIT
			$d = "Quitter la démo {x}"; const DEMO_EXIT = 1; $e = \main\MainSetting::DEMO_EXIT_OTHER; $f = s("Quitter le bac à sable");';

		$this->assertEquals([
			'DEMO_EXIT' => 1,
			self::LABEL => 1,
			'DEMO_EXIT #2' => 1,
			self::LABEL.' #2' => 2,
		], self::getExits($code), 'deux citations et deux libellés, sans le commentaire, la déclaration, une autre constante ni un autre libellé');

	}

	/**
	 * Les citations de `DEMO_EXIT` et les chaînes qui portent le libellé, numérotées dans leur fichier à partir de la
	 * deuxième, avec leur ligne.
	 *
	 * @return array<string, int>
	 */
	private static function getExits(string $code): array {

		$tokens = \dev\SentinelLib::getTokens($code);
		$found = [];
		$counts = [];

		foreach($tokens as $position => [$type, $text, $line]) {

			if(
				$type === T_STRING and
				$text === 'DEMO_EXIT' and
				($tokens[$position - 1][0] ?? NULL) === T_DOUBLE_COLON
			) {
				$name = 'DEMO_EXIT';
			} else if(
				($type === T_CONSTANT_ENCAPSED_STRING or $type === T_ENCAPSED_AND_WHITESPACE) and
				str_contains($text, self::LABEL)
			) {
				$name = self::LABEL;
			} else {
				continue;
			}

			$counts[$name] = ($counts[$name] ?? 0) + 1;
			$found[$counts[$name] === 1 ? $name : $name.' #'.$counts[$name]] = $line;

		}

		return $found;

	}

}
?>
