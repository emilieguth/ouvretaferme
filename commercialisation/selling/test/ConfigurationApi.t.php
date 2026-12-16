<?php
namespace selling;

/**
 * Test bout-en-bout de l'API publique selling\Configuration
 * (commercialisation/selling/api/Configuration_0_1beta.a.php), qui a repris de la ressource
 * `configuration` de structure les réglages des ventes. Les réglages de la caisse s'y écrivent comme sur
 * la page Réglages de la caisse (`doUpdateMarket`).
 *
 * Lancement : dev/test package=selling file=ConfigurationApi
 */
class ConfigurationApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ConfigurationModel();
	}

	/** Exposés quel que soit le type de structure. */
	protected const COMMON = [
		'id',
		'defaultVat', 'defaultVatShipping',
		'defaultElectronicAddress',
		'documentTarget', 'invoiceSecondReminderDays',
	];

	/** Les réglages de la caisse, absents pour une AMAP (`Structure::acceptMarketSettings()`). */
	protected const MARKET = [
		'marketSaleClosing', 'marketSalePaymentMethod', 'marketSaleDefaultDecimal',
		'marketSaleGroup', 'marketReceiptRollSize', 'marketRound', 'marketRoundAuto'
	];

	protected function getConfiguration(): Configuration {

		return Configuration::model()
			->select(Configuration::getSelection())
			->whereStructure($this->eStructure)
			->get();

	}

	/** Les réglages de la caisse et deux réglages qu'elle ne porte pas, le moyen de paiement par son id, en base. */
	protected function getValues(): array {

		$eConfiguration = $this->getConfiguration();

		return ['marketSalePaymentMethod' => $eConfiguration['marketSalePaymentMethod']->empty() ? NULL : $eConfiguration['marketSalePaymentMethod']['id']] + $eConfiguration->extracts(['invoicePrefix', 'defaultVat', ...ConfigurationLib::PROPERTIES_MARKET]);

	}

	/**
	 * Bascule le type de la structure de référence, la transaction du test étant annulée derrière.
	 * \ApiData::authorized() relit la structure à chaque appel, le changement est donc pris en compte.
	 */
	protected function setStructureType(string $type): void {

		// Sans build() : le type d'une structure ne se change pas par formulaire, et le test ne vérifie que
		// ce que l'API rend pour chaque type.
		\structure\Structure::model()
			->whereId($this->eStructure)
			->update(['type' => $type]);

	}

	public function testRead(): void {

		$this->assertEquals(\structure\Structure::PRODUCER, $this->eStructure['type']);

		$response = $this->callApi('GET', 'sellingConfiguration');

		$eConfiguration = $this->getConfiguration();

		$this->assertEquals(200, $response['status']);
		$this->assertEquals($eConfiguration['id'], $response['body']['id']);
		$this->assertEquals($eConfiguration['defaultVat'], $response['body']['defaultVat']);
		$this->assertEquals($eConfiguration['marketSaleClosing'], $response['body']['marketSaleClosing']);

	}

	/**
	 * La table porte les mentions de facture, les numéros de compte et tout le paramétrage des
	 * cagnottes : rien de tout ça ne doit fuiter.
	 */
	public function testExposesNothingElse(): void {

		$response = $this->callApi('GET', 'sellingConfiguration');

		$this->assertEquals(
			array_merge(self::COMMON, self::MARKET),
			array_keys($response['body'])
		);

	}

	/** Une boutique ou un groupe règle sa caisse sur la page, comme un producteur : il lit donc ses réglages. */
	public function testShopAndCommunityReadMarket(): void {

		foreach([\structure\Structure::SHOP, \structure\Structure::COMMUNITY] as $type) {

			$this->setStructureType($type);

			$response = $this->callApi('GET', 'sellingConfiguration');

			$this->assertEquals(200, $response['status']);
			$this->assertEquals(array_merge(self::COMMON, self::MARKET), array_keys($response['body']), $type);

		}

	}

	/** Le corps complet des sept réglages de la caisse, que `$more` complète. */
	protected function getMarketBody(array $more = []): array {

		return $more + [
			'marketSalePaymentMethod' => \payment\MethodLib::getForMarket($this->eStructure, new Customer())->first()['id'],
			'marketSaleClosing' => 45,
			'marketSaleDefaultDecimal' => Configuration::NUMBER,
			'marketReceiptRollSize' => Configuration::SIZE_80,
			'marketRound' => TRUE,
			'marketRoundAuto' => TRUE,
			'marketSaleGroup' => NULL,
		];

	}

	public function testUpdateMarket(): void {

		$body = $this->getMarketBody();

		$response = $this->callApi('PUT', 'sellingConfiguration', $body);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));

		$eConfiguration = $this->getConfiguration();

		foreach($body as $property => $value) {
			$this->assertEquals($value, $response['body'][$property], 'rendu : '.$property);
		}

		$this->assertEquals(
			[$body['marketSalePaymentMethod'], 45, Configuration::NUMBER, Configuration::SIZE_80, TRUE, TRUE, NULL],
			[$eConfiguration['marketSalePaymentMethod']['id'], $eConfiguration['marketSaleClosing'], $eConfiguration['marketSaleDefaultDecimal'], $eConfiguration['marketReceiptRollSize'], $eConfiguration['marketRound'], $eConfiguration['marketRoundAuto'], $eConfiguration['marketSaleGroup']],
			'les sept réglages écrits en base'
		);

		$response = $this->callApi('PUT', 'sellingConfiguration', ['properties' => ['marketSaleClosing'], 'marketSaleClosing' => 60]);

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals([60, TRUE], [$this->getConfiguration()['marketSaleClosing'], $this->getConfiguration()['marketRound']], 'un seul réglage changé, les autres gardés');

	}

	/**
	 * Les autres réglages des ventes ont leur page, et l'API ne les écrit pas : nommé dans `properties`, un réglage
	 * hors de la caisse est refusé, et dans un corps complet, ignoré comme toute clé connue que la route n'écrit pas
	 * (`ModuleApi::validateBodyProperties()`). Les valeurs passent par build().
	 */
	public function testUpdateRefusesWhatThePageRefuses(): void {

		$valuesBefore = $this->getValues();

		$this->assertRefused('property_not_allowed', 400, $this->callApi('PUT', 'sellingConfiguration', ['properties' => ['invoicePrefix'], 'invoicePrefix' => 'ZZ']), 'le préfixe des factures n\'est pas un réglage de la caisse');
		$this->assertRefused('property_not_allowed', 400, $this->callApi('PUT', 'sellingConfiguration', ['properties' => ['defaultVat'], 'defaultVat' => 1]), 'ni la TVA par défaut');
		$this->assertRefused('property_unknown', 400, $this->callApi('PUT', 'sellingConfiguration', $this->getMarketBody(['marketSaleClosingDays' => 45])), 'une clé inconnue');

		$response = $this->callApi('PUT', 'sellingConfiguration', ['properties' => ['marketSaleClosing'], 'marketSaleClosing' => 2]);

		$this->assertEquals(['Configuration::marketSaleClosing.check'], array_column($response['body'], 'code'), 'une clôture hors des bornes du schéma');

		$eMethodForeign = \payment\Method::model()
			->select(['id'])
			->whereStructure('!=', $this->eStructure)
			->get();

		if($this->assertDecorPresent($eMethodForeign->notEmpty(), 'un moyen de paiement d\'une autre structure') === FALSE) {
			return;
		}

		$response = $this->callApi('PUT', 'sellingConfiguration', ['properties' => ['marketSalePaymentMethod'], 'marketSalePaymentMethod' => $eMethodForeign['id']]);

		$this->assertEquals(['Configuration::marketSalePaymentMethod.check'], array_column($response['body'], 'code'), 'un moyen que la caisse ne propose pas, d\'une autre structure');

		$this->assertEquals($valuesBefore, $this->getValues(), 'rien n\'est écrit');

		$response = $this->callApi('PUT', 'sellingConfiguration', $this->getMarketBody(['invoicePrefix' => 'ZZ']));

		$this->assertEquals(200, $response['status'], json_encode($response['body']));
		$this->assertEquals($valuesBefore['invoicePrefix'], $this->getValues()['invoicePrefix'], 'le préfixe envoyé avec le corps complet est ignoré');

	}

	/**
	 * La page refuse les réglages de la caisse à une AMAP (`Configuration::acceptUpdateMarketSettings()`), et l'API
	 * la refuse avant, à l'appel (`Structure::acceptApiAccess()`) : la route ne reprend pas la garde de la page. Une
	 * AMAP admise un jour par l'API fait rougir ce cas, et la garde est alors à écrire dans la route.
	 */
	public function testUpdateIsRefusedToAnAmap(): void {

		$valuesBefore = $this->getValues();

		$this->setStructureType(\structure\Structure::AMAP);

		$this->assertRefused('structure_not_allowed', 403, $this->callApi('PUT', 'sellingConfiguration', $this->getMarketBody()), 'une AMAP');
		$this->assertEquals($valuesBefore, $this->getValues(), 'rien n\'est écrit');

	}

	public function testUpdateIsRefusedOutsideAVerifiedCountry(): void {

		// Sans build() : la vérification du pays est un geste de l'administration, et le test n'éprouve que son refus
		\structure\Structure::model()
			->whereId($this->eStructure)
			->update(['verifiedCountry' => FALSE]);

		$this->assertRefused('Structure::notVerified', 400, $this->callApi('PUT', 'sellingConfiguration', $this->getMarketBody()), 'un pays non vérifié');

	}

	protected function assertRefused(string $code, int $status, array $response, string $message): void {

		$this->assertEquals([$status, $code], [$response['status'], $response['body'][0]['code'] ?? NULL], $message.' : '.json_encode($response['body']));

	}

	public function testOtherWriteRoutesAreNotExposed(): void {

		foreach(['POST', 'DELETE'] as $method) {

			$response = $this->callApi($method, 'sellingConfiguration');

			$this->assertEquals(405, $response['status']);
			$this->assertEquals('method_not_allowed', $response['body'][0]['code'] ?? NULL);

		}

	}

	/** Pas d'id dans la route : la configuration d'une autre structure n'est pas adressable. */
	public function testIsNotAddressableById(): void {

		$response = $this->callApi('GET', 'sellingConfiguration/{id}', get: ['id' => $this->getConfiguration()['id']]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('unknown_route', $response['body'][0]['code'] ?? NULL);

	}

}
?>
