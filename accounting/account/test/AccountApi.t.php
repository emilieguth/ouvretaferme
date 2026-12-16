<?php
namespace account;

/**
 * Test bout-en-bout de l'API publique account\Account (accounting/account/api/Account_0_1beta.a.php),
 * via \ApiRoute::run() (cf \dev\ApiTest pour le principe : bypass OAuth + mock php://input).
 *
 * Lancement : dev/test package=account file=AccountApi
 */
class AccountApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new AccountModel();
	}

	/**
	 * Cherche une classe de compte à 6 chiffres inutilisée sur l'exercice de référence
	 * (préfixe "70" : ni dans [0,8,9] en 1er chiffre, ni dans [19,39,55,56,57] en 2 chiffres,
	 * cf AccountLabelLib::isValid()).
	 */
	private function getUnusedClass(\financialYear\FinancialYear $eFinancialYear): string {

		for($i = 0; $i < 1000; $i++) {

			$class = sprintf('70%04d', $i);

			if(Account::model()->whereClass($class)->whereFinancialYear($eFinancialYear)->exists() === FALSE) {
				return $class;
			}

		}

		throw new \Exception('Aucune classe de compte libre trouvée pour le test');

	}

	public function testList(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		$response = $this->callApi('GET', 'accountList', get: ['financialYear' => $eFinancialYear['id'], 'start' => 1, 'limit' => 20]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue(array_key_exists('list', $response['body']));

	}

	public function testListMissingFinancialYear(): void {

		// financialYear est un argument requis de accountList
		$response = $this->callApi('GET', 'accountList', get: ['start' => 1, 'limit' => 20]);

		$this->assertEquals(400, $response['status']);

	}

	public function testCreateReadUpdateDelete(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();
		$class = $this->getUnusedClass($eFinancialYear);

		$create = $this->callApi('POST', 'account', body: [
			'financialYear' => $eFinancialYear['id'],
			'class' => $class,
			'description' => 'Compte de test API',
			'vatClass' => NULL,
			'vatRate' => NULL,
			'thirdParty' => NULL
		]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($class, $create['body']['class'] ?? NULL);
		$this->assertEquals('Compte de test API', $create['body']['description'] ?? NULL);
		$this->assertEquals($eFinancialYear['id'], $create['body']['financialYear'] ?? NULL);
		$this->assertTrue(($create['body']['id'] ?? NULL) > 0);
		$this->assertFalse(array_key_exists('createdAt', $create['body']));
		$this->assertFalse(array_key_exists('createdBy', $create['body']));

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'account/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($class, $read['body']['class'] ?? NULL);

		// Seuls thirdParty/status/journalCode/description/vatRate/vatClass sont modifiables
		// (cf AccountLib::getPropertiesUpdate(), le compte créé est 'custom' et 'visible').
		// class n'en fait plus partie : le numéro d'un compte est immuable après création.
		$classRefusee = $this->getUnusedClass($eFinancialYear);

		$updateBody = [
			'thirdParty' => NULL,
			'status' => 'active',
			'journalCode' => NULL,
			'class' => $classRefusee,
			'description' => 'Compte de test API modifié',
			'vatRate' => NULL,
			'vatClass' => NULL
		];

		// Le numéro n'est plus construit, donc jamais écrit : un autre numéro est refusé depuis le 05/12, au
		// lieu d'être ignoré. Poster la classe existante ferait passer ce contrôle quoi qu'il arrive, d'où une
		// classe différente.
		$this->assertDiffer($class, $classRefusee, 'le contrôle poste bien un autre numéro');

		$refused = $this->callApi('PUT', 'account/{id}', body: $updateBody, get: ['id' => $id]);

		$this->assertEquals([400, 'property_not_written'], [$refused['status'], $refused['body'][0]['code'] ?? NULL], 'le numéro posté est refusé');

		// Le numéro relu passe
		$update = $this->callApi('PUT', 'account/{id}', body: ['class' => $class] + $updateBody, get: ['id' => $id]);

		$this->assertEquals(200, $update['status']);
		$this->assertEquals('Compte de test API modifié', $update['body']['description'] ?? NULL);
		$this->assertEquals($class, $update['body']['class'] ?? NULL, 'le numéro n\'est pas écrit');
		$this->assertEquals($class, Account::model()->whereId($id)->getValue('class'), 'ni en base');

		$delete = $this->callApi('DELETE', 'account/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$readAfterDelete = $this->callApi('GET', 'account/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $readAfterDelete['status']);
		$this->assertEquals('not_found', $readAfterDelete['body'][0]['code'] ?? NULL);

	}

	public function testAncillaryCategoryIsNotRequired(): void {

		$eConfiguration = \structure\Structure::getConnected()->conf(Configuration::class);
		$hasAncillaryActivity = $eConfiguration['hasAncillaryActivity'];

		// La case n'est posée qu'en mémoire : la structure du test reste connectée d'un appel à l'autre
		$eConfiguration['hasAncillaryActivity'] = TRUE;
		$this->assertTrue(Account::isAncillaryWritable(), 'la catégorie est ouverte, sinon le reste ne mesure rien');

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();
		$class = $this->getUnusedClass($eFinancialYear);

		$create = $this->callApi('POST', 'account', body: [
			'financialYear' => $eFinancialYear['id'],
			'class' => $class,
			'description' => 'Compte de test API',
			'vatClass' => NULL,
			'vatRate' => NULL,
			'thirdParty' => NULL
		]);

		$this->assertEquals(201, $create['status'], 'création sans la catégorie');

		$eAccount = AccountLib::getById($create['body']['id']);
		AccountLib::fillOperationClosed(new \Collection([$eAccount]));
		$this->assertTrue($eAccount->acceptUpdateIncomeCategory(), 'la catégorie serait modifiable par l\'écran');

		$update = $this->callApi('PUT', 'account/{id}', body: [
			'thirdParty' => NULL,
			'status' => 'active',
			'journalCode' => NULL,
			'description' => 'Compte de test API modifié',
			'vatRate' => NULL,
			'vatClass' => NULL
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(200, $update['status'], 'modification sans la catégorie');

		$eConfiguration['hasAncillaryActivity'] = $hasAncillaryActivity;

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'account/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('api_error', $response['body'][0]['type'] ?? NULL);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

	/**
	 * Le taux de TVA d'un compte se lit comme un taux, celui que la lecture rend, et non comme la place du taux dans
	 * la grille que poste le formulaire (glaçon G1, gestion#C3) : 5,5 reste 5,5, et un taux hors de la grille se
	 * refuse. Les taux attendus sont ceux de la grille métropolitaine (`ProductSetting::getVatRatesByZone()`).
	 */
	public function testVatRateIsARate(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		if($this->assertDecorPresent(AccountLib::askByClass('44571', $eFinancialYear)->notEmpty(), 'le compte 44571 au plan de l\'exercice ouvert') === FALSE) {
			return;
		}

		// Des paires et non des clés : une clé de tableau PHP ne garde pas la partie décimale
		foreach([[5.5, 201], [20.0, 201], [2.1, 201], [0.0, 201], [1.0, 400], [3.0, 400], [2.9, 400]] as [$vatRate, $status]) {

			$response = $this->callApi('POST', 'account', body: [
				'financialYear' => $eFinancialYear['id'],
				'class' => $this->getUnusedClass($eFinancialYear),
				'description' => 'Compte à '.$vatRate.' %',
				'vatClass' => '44571',
				'vatRate' => $vatRate,
				'thirdParty' => NULL
			]);

			$this->assertEquals($status, $response['status'], 'taux '.$vatRate);

			if($status === 201) {
				$this->assertEquals($vatRate, (float)($response['body']['vatRate'] ?? -1), 'taux '.$vatRate.' rendu tel qu\'il est envoyé');
			} else {
				$this->assertEquals('Account::vatRate.known', $response['body'][0]['code'] ?? NULL, 'taux '.$vatRate.' refusé par son nom');
			}

		}

	}

	/** Un compte sans taux ne se juge pas sur la grille des taux. */
	public function testVatRateMayBeNull(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		$response = $this->callApi('POST', 'account', body: [
			'financialYear' => $eFinancialYear['id'],
			'class' => $this->getUnusedClass($eFinancialYear),
			'description' => 'Compte sans taux',
			'vatClass' => NULL,
			'vatRate' => NULL,
			'thirdParty' => NULL
		]);

		$this->assertEquals(201, $response['status'], 'compte sans taux');
		$this->assertEquals(NULL, $response['body']['vatRate'], 'rendu sans taux');

	}

	/** Un numéro de compte est fait de chiffres seuls (glaçon G1, gestion#R5). */
	public function testClassIsDigitsOnly(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		foreach(['7011.1', '7011e2'] as $class) {

			$response = $this->callApi('POST', 'account', body: [
				'financialYear' => $eFinancialYear['id'],
				'class' => $class,
				'description' => 'Compte '.$class,
				'vatClass' => NULL,
				'vatRate' => NULL,
				'thirdParty' => NULL
			]);

			$this->assertEquals(400, $response['status'], '« '.$class.' »');

		}

		$this->assertEquals(0, Account::model()->whereClass('IN', ['7011.1', '7011e2'])->count(), 'aucun compte écrit');

	}

	/** Un tiers qui n'existe pas se refuse au lieu d'être rattaché au compte (glaçon G1, gestion#C6). */
	public function testUnknownThirdPartyIsRefused(): void {

		$eFinancialYear = \financialYear\FinancialYearLib::getLastOpen();

		$response = $this->callApi('POST', 'account', body: [
			'financialYear' => $eFinancialYear['id'],
			'class' => $this->getUnusedClass($eFinancialYear),
			'description' => 'Compte à un tiers inconnu',
			'vatClass' => NULL,
			'vatRate' => NULL,
			'thirdParty' => 999999999
		]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Account::thirdParty.unknown', $response['body'][0]['code'] ?? NULL);

	}

}
?>
