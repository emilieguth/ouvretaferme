<?php
namespace dev;

/**
 * Ce que le journal des appels garde d'une réponse (`ApiInternalData::getLoggedOutput()`) : une valeur poussée par
 * `pushSecret()` y est masquée par sa clé, et non par sa valeur. Le journal est lu par tout administrateur de la
 * structure, le client reçoit la sortie entière.
 *
 * Lancement : dev/test package=dev file=ApiLoggedOutput
 */
class ApiLoggedOutputTest extends \Test {

	const SECRET = 'whsec_secret-de-test';

	/** Une clé réécrite après `pushSecret()` reste masquée : le masque ne compare pas les valeurs. */
	public function testRewrittenKeyStaysMasked(): void {

		$data = $this->getData();

		$data->pushSecret('secret', self::SECRET);
		$data->push('secret', 'valeur-réécrite');

		$this->assertEquals(\dev\ErrorPhpLib::HIDDEN_VALUE, $data->getLoggedOutput()['secret'], 'la clé retenue reste masquée au journal');
		$this->assertEquals('valeur-réécrite', $data->getOutput()['secret'], 'le client reçoit la dernière valeur');

	}

	/** La même valeur sous une autre clé n'est pas un secret poussé : le journal la garde. */
	public function testSameValueUnderAnotherKeyIsKept(): void {

		$data = $this->getData();

		$data->pushSecret('secret', self::SECRET);
		$data->push('echo', self::SECRET);

		$output = $data->getLoggedOutput();

		$this->assertEquals(\dev\ErrorPhpLib::HIDDEN_VALUE, $output['secret']);
		$this->assertEquals(self::SECRET, $output['echo'], 'une autre clé sort telle quelle');
		$this->assertEquals(self::SECRET, $data->getOutput()['secret'], 'le client reçoit le secret');

	}

	/** Sans route ni jeton : le constructeur instancie la ressource de la route, que ce test n'éprouve pas. */
	private function getData(): \ApiData {
		return new \ReflectionClass(\ApiData::class)->newInstanceWithoutConstructor();
	}

}
?>
