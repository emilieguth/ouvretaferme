<?php
namespace thirdParty;

class ThirdParty_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'entries';

	public function __construct() {

		$this->list(
			'thirdPartyList',
			[
				'?name' => ThirdParty::getValidator('name'),
				'?siret' => ThirdParty::getValidator('siret'),
				'?siren' => ThirdParty::getValidator('siren'),
			]
		);

		$this->create('thirdParty');
		$this->read('thirdParty/{id}');
		$this->update('thirdParty/{id}');

		$this->delete('thirdParty/{id}');

		$this->element(
			'thirdParty\ThirdParty',
			fn() => [
				'id',
				'name', 'legalName', 'siret', 'siren', 'vatNumber', 'electronicAddresses',
				'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'country'
			]
		);

	}

	public function getList(\ApiData $data): ThirdPartyModel {

		return $this->getNewModel($data)
			->whereName('LIKE', fn() => '%'.$data->get('name').'%', if: $data->exists('name'))
			->whereSiret(fn() => ThirdParty::normalizeSiret($data->get('siret')), if: $data->exists('siret'))
			->whereSiren(fn() => $data->get('siren'), if: $data->exists('siren'));

	}

	public function getNewModel(\ApiData $data): ThirdPartyModel {
		return new ThirdPartyModel();
	}

	public function getNewElement(\ApiData $data): ThirdParty {
		return new ThirdParty();
	}

}
?>