<?php
namespace cash;

/**
 * L'API cash\Register ne connaît pas les modes reçus d'un cahier « Carte bancaire » (chantier caisse, lot cb-multiples,
 * décidé le 2026-12-08) : seul le panneau du cahier les règle. Une modification par l'API ne les touche pas, n'en
 * montre aucun, et ne désactive pas le cahier, `status` n'étant pas une propriété qu'elle écrit.
 *
 * Lancement : dev/test package=cash file=RegisterMethodReceivedApi
 */
class RegisterMethodReceivedApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new RegisterModel();
	}

	/** Les modes reçus et les modes de la structure sont mémoïsés dans le processus : le rollback défait la base, pas la mémoire. */
	public function tearDown(): void {

		parent::tearDown();

		RegisterMethodLib::deleteCache();
		\payment\MethodLib::deleteCache($this->eStructure);

	}

	private function createRegisterReceiving(): array {

		$eMethodCard = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CARD);

		$this->assertTrue($eMethodCard->notEmpty(), 'la structure '.static::STRUCTURE.' porte un mode « Carte bancaire »');

		if($eMethodCard['status'] !== \payment\Method::ACTIVE) {
			$eMethodCard['status'] = \payment\Method::ACTIVE;
			\payment\MethodLib::update($eMethodCard, ['status']);
		}

		$eMethod = new \payment\Method([
			'structure' => $this->eStructure,
			'fqn' => NULL,
			'name' => 'Mode du décor de l\'API '.uniqid(),
			'online' => FALSE,
			'cardProvider' => \payment\Method::OTHER,
			'status' => \payment\Method::ACTIVE,
		]);

		\payment\MethodLib::create($eMethod);

		$eRegister = new Register([
			'paymentMethod' => $eMethodCard,
			'hasAccounts' => FALSE,
			'accountNumber' => NULL,
			'bankAccountNumber' => NULL,
		]);

		RegisterLib::create($eRegister);

		$fw = new \FailWatch();

		$eRegister = RegisterLib::getById($eRegister['id']);
		$eRegister->build(['paymentMethodsReceived'], ['paymentMethodsReceived' => ['', (string)$eMethod['id']]]);
		RegisterLib::update($eRegister, ['paymentMethodsReceived']);

		$this->assertTrue($fw->ok(), 'le décor coche le mode par le chemin du panneau');

		return [$eRegister, $eMethod];

	}

	public function testApiIgnoresReceivedMethods(): void {

		[$eRegister, $eMethod] = $this->createRegisterReceiving();

		$read = $this->callApi('GET', 'register/{id}', get: ['id' => $eRegister['id']]);

		$this->assertEquals(200, $read['status']);
		$this->assertFalse(array_key_exists('paymentMethodsReceived', $read['body']), 'la ressource ne montre pas les modes reçus');

		$body = [
			'color' => '#123456',
			'hasAccounts' => FALSE,
			'accountNumber' => NULL,
			'bankAccountNumber' => NULL,
		];

		$refused = $this->callApi('PUT', 'register/{id}', body: $body + ['status' => Register::INACTIVE], get: ['id' => $eRegister['id']]);

		$this->assertEquals(400, $refused['status'], 'l\'API ne désactive pas un cahier');
		$this->assertEquals('property_not_written', $refused['body'][0]['code'] ?? NULL);

		$this->callApi('PUT', 'register/{id}', body: $body + ['paymentMethodsReceived' => []], get: ['id' => $eRegister['id']]);

		$this->assertEquals('#123456', $this->callApi('GET', 'register/{id}', get: ['id' => $eRegister['id']])['body']['color'] ?? NULL, 'une modification qui nomme les modes reçus écrit le reste, sans eux');

		RegisterMethodLib::deleteCache();

		$this->assertEquals([$eMethod['id']], RegisterMethodLib::getByRegister($eRegister), 'le mode reçu reste coché');
		$this->assertEquals(Register::ACTIVE, RegisterLib::getById($eRegister['id'])['status'], 'et le cahier reste actif');

	}

}
?>
