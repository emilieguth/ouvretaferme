<?php
namespace asset;

/**
 * Pas de suppression : AssetLib::delete() détruit les écritures comptables rattachées à l'immobilisation
 * et, quand elle vient d'une immobilisation en cours, rouvre celle-ci en supprimant ses écritures de
 * solde. De la comptabilité ne se réécrit pas sur un appel HTTP.
 */
class Asset_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'asset';

	public function __construct() {

		$this->list(
			'assetList',
			[
				'?status' => Asset::getValidator('status'),
				'?accountNumber' => Asset::getValidator('accountNumber'),
			]
		);

		$this->create('asset');

		$this->read('asset/{id}');

		$this->update('asset/{id}', function(\ApiData $data, array $properties) {

			if($data->e->acceptUpdateAll() === FALSE) {
				throw new \ApiException('Can not update an asset which is already amortized or depreciated on a closed financial year', 'accept_update_all', 412);
			}

			// Les amortissements déduits avant le réputé ne se saisissent pas par l'API, qui ne rejugerait donc pas leurs
			// bornes quand la valeur ou la mise en service change : une fiche qui en déclare se modifie à l'écran
			if($data->e['fiscalAmortizationBefore'] !== NULL) {
				throw new \ApiException('Can not update an asset which declares fiscal amortization before its reputed period', 'fiscal_amortization_before', 412);
			}

			$l = new \PropertyList('update', 'api');

			$data->e->build($properties, $this->convertProperties($data, $properties, $l), $l);

		});

		/**
		 * Le plan d'amortissement ne sort que sur les routes qui désignent une immobilisation par son
		 * id : une ligne de tableau n'a pas de sens seule, et la liste des immobilisations n'a pas à
		 * traîner les dotations de chacune.
		 */
		$this->element(
			'asset\Asset',
			fn(\ApiData $data) => [
				'id',
				'accountNumber', 'accountLabel', 'description',
				'value', 'residualValue', 'amountSold', 'vatRate', 'disposedValue',
				'economicMode', 'economicDuration', 'economicAmortization',
				'fiscalMode', 'fiscalDuration',
				'isExcess', 'excessAmortization', 'excessRecovery',
				'acquisitionDate', 'acquisitionVat', 'resumeDate', 'startDate', 'endDate', 'endedDate',
				'disposalReason', 'thirdParty',
				'assetInProgress', 'splitFrom', 'isGrant', 'status',
				...($data->routeInfo['id'] ? ['amortizations', 'depreciations', 'revisions', 'allocations', 'grants'] : [])
			],
			[
				'amortizations' => fn(\ApiData $data, Asset $e) => $data->exportCollection($e['cAmortization']),
				'depreciations' => fn(\ApiData $data, Asset $e) => $data->exportCollection($e['cDepreciation']),
				'revisions' => fn(\ApiData $data, Asset $e) => $data->exportCollection($e['cRevision']),
				// Les deux sens d'une affectation de subvention : ce que cette fiche finance quand
				// elle est la subvention, ce qui la finance quand elle est le bien.
				'allocations' => fn(\ApiData $data, Asset $e) => $data->exportCollection($e['cAllocation']),
				'grants' => fn(\ApiData $data, Asset $e) => $data->exportCollection($e['cAllocationFunding']),
			]
		);

	}

	public function getStandalonePropertiesUpdate(\ApiData $data): array {

		return [
			'group' => [
				// startDate.resumeObsolete juge les quatre ensemble et ne se lève que sur la mise en service :
				// une date ou un mode modifié seul échapperait au contrôle.
				['acquisitionDate', 'economicMode', 'fiscalMode', 'startDate'],
			]
		] + parent::getStandalonePropertiesUpdate($data);

	}

	/**
	 * cRevision est déjà dans Asset::getSelection() ; les deux collections d'affectations n'y sont
	 * pas, l'écran ne chargeant que le sens subvention et le faisant depuis sa page. Les poser ici
	 * les réserve à la route asset/{id}, comme le fait ItemLib pour une vente.
	 *
	 * new AllocationModel() et non Allocation::model() : le singleton est celui de la requête
	 * appelante, le réutiliser dans une sélection imbriquée l'effacerait.
	 */
	public function getSelection(\ModuleModel $m): array {

		return parent::getSelection($m) + [
			'cAllocation' => new AllocationModel()
				->select(Allocation::getSelection())
				->sort(['id' => SORT_ASC])
				->delegateCollection('grant'),
			'cAllocationFunding' => new AllocationModel()
				->select(Allocation::getSelection())
				->sort(['id' => SORT_ASC])
				->delegateCollection('asset'),
		];

	}

	/**
	 * Les durées sont exprimées en mois côté API, comme en base : le formulaire web laisse le choix
	 * de l'unité et pose l'échelle que lit l'étape addAfterCast('months') de la durée, l'API la fixe.
	 */
	public function convertProperties(\ApiData $data, array $properties, \PropertyList $l): array {

		$data->body['economicDurationScale'] = 'month';
		$data->body['fiscalDurationScale'] = 'month';

		return parent::convertProperties($data, $properties, $l);

	}

	public function getList(\ApiData $data): AssetModel {

		return $this->getNewModel($data)
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'))
			->whereAccountNumber(fn() => $data->get('accountNumber'), if: $data->exists('accountNumber'));

	}

	public function getNewModel(\ApiData $data): AssetModel {
		return new AssetModel();
	}

	public function getNewElement(\ApiData $data): Asset {
		return new Asset();
	}

}
?>
