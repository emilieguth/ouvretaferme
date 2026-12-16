<?php
namespace structure;

class Configuration_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'general';
	public string $scopeUsage = 'structure';

	public function __construct() {

		$this->read('configuration');

		/**
		 * Ouvrir la saison qui précède la première, ou celle qui suit la dernière, comme les boutons « Ajouter la
		 * saison » (`production/map/page/configuration.p.php`, `doSeasonFirst` et `doSeasonLast`). Le geste est celui
		 * du plan de culture, d'où l'usage des séries, que le scope du domaine de production ouvre aussi, et la page
		 * le réserve à qui gère la structure (`canWrite()` du réglage de production), droit que `ModuleApi` juge par
		 * `Configuration::canWrite()` sur le réglage de la structure, qui dit la même chose. Retirer
		 * une saison n'est pas exposé : l'écran ne le propose que sur une saison sans série, et cette règle ne vit que
		 * dans sa vue. La réponse ne rend que les deux saisons, le reste de la configuration relevant de
		 * `general.structure:read`.
		 */
		foreach(['seasonFirst', 'seasonLast'] as $property) {

			$this->requestPatch('configuration/'.$property, [], function(\ApiData $data) use ($property) {

				$eConfiguration = \map\ConfigurationLib::readByStructure($data->eStructure);

				if($eConfiguration->exists() === FALSE) {
					throw new \ApiException('Not found', 'not_found', 404);
				}

				$fw = new \FailWatch();

				match($property) {
					'seasonFirst' => \map\ConfigurationLib::updateSeasonFirst($eConfiguration, -1),
					'seasonLast' => \map\ConfigurationLib::updateSeasonLast($eConfiguration, 1)
				};

				$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

				$eConfiguration = \map\ConfigurationLib::getByStructure($data->eStructure);

				$data->push('seasonFirst', $eConfiguration['seasonFirst']);
				$data->push('seasonLast', $eConfiguration['seasonLast']);

			}, 'production.crops:write');

		}

		$this->element(
			'structure\Configuration',
			fn(\ApiData $data, Configuration $e) => array_merge(
				[
					'id',
					'hasVat', 'vatNumber', 'vatChargeability', 'vatDebitsOption',
					'stockNotes', 'stockNotesUpdatedAt', 'stockNotesUpdatedBy'
				],
				// Saisons et planches n'ont de sens que pour une structure qui produit : une boutique ou
				// une AMAP n'a pas de plan de culture. isProducer() plutôt
				// qu'une comparaison sur la propriété : ApiDocLib lit le source de cette closure et
				// prend tout littéral entre quotes pour un nom de champ, commentaires compris.
				$data->eStructure->isProducer() ? [
					'seasonFirst', 'seasonLast',
					'defaultBedLength', 'defaultBedWidth', 'defaultAlleyWidth',
					'organicCertifier',
				] : []
			)
		);

	}

	public function getNewModel(\ApiData $data): ConfigurationModel {

		return new \structure\ConfigurationModel()
			->whereStructure($data->eStructure);

	}

	/**
	 * Sans {id} dans la route, ModuleApi charge l'élément par getNewElement() et rend la réponse par
	 * getById() : les deux doivent désigner la ligne de la structure (cf. System_0_1beta).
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

		// Les saisons et les planches vivent dans le réglage de production du plan : la réponse les y lit, sous le même contrat
		$eConfigurationMap = \map\ConfigurationLib::getByStructure($data->eStructure);

		foreach(['seasonFirst', 'seasonLast', 'defaultBedLength', 'defaultBedWidth', 'defaultAlleyWidth'] as $property) {
			$eConfiguration[$property] = $eConfigurationMap[$property];
		}

		// Les notes de la page des stocks vivent dans le réglage des produits, de même
		$eConfigurationProduct = \product\ConfigurationLib::getByStructure($data->eStructure);

		foreach(['stockNotes', 'stockNotesUpdatedAt', 'stockNotesUpdatedBy'] as $property) {
			$eConfiguration[$property] = $eConfigurationProduct[$property];
		}

		return $eConfiguration;

	}

}
?>
