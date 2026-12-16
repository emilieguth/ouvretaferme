<?php
namespace asset;

/**
 * Pas de route propre (comme product\Stock) : une dotation n'a pas d'existence hors de son
 * immobilisation, elle sert uniquement à rendre asset\Amortization exportable en objet imbriqué
 * complet (via ApiData::exportCollection()) dans Asset.amortizations, cf Asset_0_1betaApi.
 */
class Amortization_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'asset';

	public function __construct() {

		$this->element(
			'asset\Amortization',
			fn() => [
				'id', 'financialYear', 'date', 'type', 'amount'
			]
		);

	}

	public function getNewModel(\ApiData $data): AmortizationModel {
		throw new \UnsupportedException();
	}

	public function getNewElement(\ApiData $data): Amortization {
		throw new \UnsupportedException();
	}

}
?>
