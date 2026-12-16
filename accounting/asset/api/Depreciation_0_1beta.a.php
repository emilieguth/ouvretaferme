<?php
namespace asset;

/**
 * Pas de route propre (comme product\Stock) : une dépréciation n'a pas d'existence hors de son
 * immobilisation, elle sert uniquement à rendre asset\Depreciation exportable en objet imbriqué
 * complet (via ApiData::exportCollection()) dans Asset.depreciations, cf Asset_0_1betaApi.
 */
class Depreciation_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'asset';

	public function __construct() {

		$this->element(
			'asset\Depreciation',
			fn() => [
				'id', 'financialYear', 'date', 'type', 'way', 'amount', 'reason', 'recoverDate'
			]
		);

	}

	public function getNewModel(\ApiData $data): DepreciationModel {
		throw new \UnsupportedException();
	}

	public function getNewElement(\ApiData $data): Depreciation {
		throw new \UnsupportedException();
	}

}
?>
