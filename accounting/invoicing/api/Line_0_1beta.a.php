<?php
namespace invoicing;

/**
 * Pas de route propre (comme product\Stock) : une ligne n'a pas d'existence hors de sa facture, elle
 * sert uniquement à rendre invoicing\Line exportable en objet imbriqué complet (via
 * ApiData::exportCollection()) dans Invoicing.lines, cf Invoicing_0_1betaApi.
 */
class Line_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'invoicing';

	public function __construct() {

		$this->element(
			'invoicing\Line',
			fn() => [
				'id', 'identifier', 'subtype', 'nature',
				'name', 'description',
				'sellerIdentifier', 'buyerIdentifier', 'buyerOrderReference', 'buyerAccountingReference',
				'number', 'numberCode', 'unitCodeQuantity', 'packaging',
				'initialPriceExcludingVat', 'unitPriceExcludingVat', 'unitPriceDiscount',
				'netPriceExcludingVat', 'netPriceIncludingVat',
				'allowances', 'attributes',
				'vatRate', 'unitVatRate', 'vatCode', 'vatDueDateCode', 'vatAmount', 'vatExemptionReason',
				'accountNumber'
			]
		);

	}

	public function getNewModel(\ApiData $data): LineModel {
		throw new \UnsupportedException();
	}

	public function getNewElement(\ApiData $data): Line {
		throw new \UnsupportedException();
	}

}
?>
