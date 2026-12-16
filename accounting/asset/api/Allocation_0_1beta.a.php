<?php
namespace asset;

/**
 * Pas de route propre, comme asset\Amortization : une affectation n'a pas d'existence hors des deux
 * fiches qu'elle relie, elle sert à rendre asset\Allocation exportable en objet imbriqué dans une
 * immobilisation lue par son identifiant, cf Asset_0_1betaApi.
 *
 * Contrairement à une dotation ou à une dépréciation, une affectation ne se rattache à aucun
 * exercice : elle naît avec le financement, chaque exercice ne faisant qu'avancer amountRecovered
 * (AllocationLib::advance()), et reste soldée quand le bien est cédé. Il n'y a donc pas de champ
 * financialYear à publier ici.
 */
class Allocation_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'asset';

	public function __construct() {

		$this->element(
			'asset\Allocation',
			fn() => [
				'id', 'grant', 'asset', 'amount', 'amountRecovered'
			]
		);

	}

	public function getNewModel(\ApiData $data): AllocationModel {
		throw new \UnsupportedException();
	}

	public function getNewElement(\ApiData $data): Allocation {
		throw new \UnsupportedException();
	}

}
?>
