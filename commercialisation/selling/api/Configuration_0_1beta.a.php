<?php
namespace selling;

/**
 * Les réglages des ventes de la structure. Ils ont quitté la ressource `configuration` de structure
 * avec la configuration commerciale, qui vit dans ce package.
 *
 * Seuls les réglages de la caisse s'écrivent, comme sur la page Réglages de la caisse
 * (`doUpdateMarket`, commercialisation/selling/page/configuration.p.php) : la même liste
 * (`ConfigurationLib::PROPERTIES_MARKET`) et le pays vérifié. La garde `acceptUpdateMarketSettings()`
 * de la page écarte une AMAP, que l'API refuse dès l'appel (`Structure::acceptApiAccess()`).
 */
class Configuration_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'sales';

	public function __construct() {

		$this->read('sellingConfiguration');
		$this->update('sellingConfiguration');

		$this->element(
			'selling\Configuration',
			fn(\ApiData $data, Configuration $e) => array_merge(
				[
					'id',
					'defaultVat', 'defaultVatShipping',
					'defaultElectronicAddress',
					// Les deux réglages qui font refuser un document d'une vente et la seconde relance d'une facture
					'documentTarget', 'invoiceSecondReminderDays',
				],
				// Les réglages de la caisse se lisent là où ils s'écrivent, hors d'une AMAP. Une méthode plutôt
				// qu'une comparaison sur la propriété : ApiDocLib lit le source de cette closure et prend tout
				// littéral entre quotes pour un nom de champ, commentaires compris.
				$data->eStructure->acceptMarketSettings() ? [
					'marketSaleClosing', 'marketSalePaymentMethod', 'marketSaleDefaultDecimal',
					'marketSaleGroup', 'marketReceiptRollSize', 'marketRound', 'marketRoundAuto'
				] : []
			)
		);

	}

	/**
	 * Les réglages des ventes ne se lisent qu'à qui gère la structure (`Configuration::canRead()`), lecture que
	 * `ModuleApi` ne juge pas, et ne s'écrivent que par lui (`Configuration::canWrite()`). L'écriture demande en plus
	 * ce que la page exige, une structure au pays vérifié (`Structure::validateVerified()`), sous le refus et le
	 * message de la page. La route ne porte pas d'identifiant, et `ModuleApi` jugerait le geste après ce `load()` :
	 * il se juge ici d'abord, pour que le pays de la structure ne se dise qu'à qui gère.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		if($routeInfo['requestMethod'] === 'GET') {
			$data->validateManage();
		}

		parent::load($data, $routeInfo);

		if($routeInfo['requestMethod'] !== 'PUT') {
			return;
		}

		$this->validateGesture($data, $routeInfo);

		if($data->eStructure->isVerifiedCountry() === FALSE) {

			$fw = new \FailWatch();

			\structure\Structure::fail('notVerified');

			throw new \ResourceApiException($fw);

		}

	}

	public function getPropertiesUpdate(\ApiData $data): array {
		return ConfigurationLib::PROPERTIES_MARKET;
	}

	public function getNewModel(\ApiData $data): ConfigurationModel {

		return new ConfigurationModel()
			->whereStructure($data->eStructure);

	}

	/**
	 * Sans {id} dans la route, ModuleApi charge l'élément par getNewElement() et rend la réponse par
	 * getById() : les deux doivent désigner la ligne de la structure (cf. `structure\Configuration_0_1beta`).
	 */
	public function getNewElement(\ApiData $data): Configuration {
		return $this->getById($data);
	}

	public function getById(\ApiData $data): Configuration {

		$eConfiguration = $this->getNewModel($data)
			->select(Configuration::getSelection())
			->get();

		if($eConfiguration->empty()) {
			throw new \ApiException('Not found', 'not_found', 404);
		}

		// Les gardes et les étapes de la construction lisent la structure entière, son type et ses moyens de paiement
		$eConfiguration['structure'] = $data->eStructure;

		return $eConfiguration;

	}

}
?>
