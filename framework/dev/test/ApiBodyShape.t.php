<?php
namespace dev;

/**
 * Un corps JSON valide n'est pas forcément un objet : `5`, `"x"` ou `false` se décodent sans erreur
 * en scalaire, que l'affectation à la propriété typée `ApiInternalData::$body` refuse par une
 * TypeError, soit un 500 sans JSON.
 *
 * Un tableau JSON se décode lui aussi en tableau PHP : `[1,2]` passait pour un objet sans champ et
 * recevait les refus `*.missing` de chaque propriété. `null` se décode en NULL, que le socle prenait
 * pour une erreur de syntaxe. Relevé par les glaçons de l'API le 26/11 sur toutes les écritures.
 *
 * Lancement : dev/test package=dev file=ApiBodyShape
 */
class ApiBodyShapeTest extends ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new \api\LogModel();
	}

	public function testScalarBodyIsRefused(): void {

		foreach(['5', '"x"', 'false', 'true', '1.5'] as $body) {

			$response = $this->callApi('POST', 'gauge', $body);

			$this->assertEquals(400, $response['status'], $body);
			$this->assertEquals('body_not_object', $response['body'][0]['code'] ?? NULL, $body);

		}

	}

	public function testListAndNullBodyAreRefused(): void {

		foreach(['[1,2]', ' [1]', '[[]]', '[{"name":"x"}]', 'null', ' null '] as $body) {

			$response = $this->callApi('POST', 'gauge', $body);

			$this->assertEquals(400, $response['status'], $body);
			$this->assertEquals('body_not_object', $response['body'][0]['code'] ?? NULL, $body);

		}

	}

	/** Une syntaxe fausse garde son propre refus, qu'un corps `null` ne doit plus emprunter. */
	public function testInvalidJsonIsASyntaxError(): void {

		foreach(['{', 'nul', '[1,'] as $body) {

			$response = $this->callApi('POST', 'gauge', $body);

			$this->assertEquals(400, $response['status'], $body);
			$this->assertEquals('syntax_error', $response['body'][0]['code'] ?? NULL, $body);

		}

	}

	/**
	 * Contrôle du contrôle : un objet passe la garde et va jusqu'aux propriétés. Le tableau vide aussi,
	 * `json_encode([])` de PHP écrivant ainsi un corps sans champ.
	 */
	public function testObjectBodyGoesThrough(): void {

		foreach(['{}', ' { } ', '[]'] as $body) {

			$response = $this->callApi('POST', 'gauge', $body);

			$this->assertEquals(400, $response['status'], $body);
			$this->assertTrue(str_ends_with($response['body'][0]['code'] ?? '', '.missing'), $body.' : '.json_encode($response['body']));

		}

	}

}
?>
