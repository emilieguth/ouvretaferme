<?php
namespace amap;

class ContractExclusion extends ContractExclusionElement {

	/**
	 * La condition d'une date que le contrat ne livre pas, sur les colonnes du contrat et de la
	 * distribution que la requête porte : la date n'est pas au calendrier du contrat quand une ligne
	 * l'écarte. À poser à côté de `DistributionHolder::getInContractSql()`, qui dit si le producteur la
	 * tient.
	 */
	public static function getNotExcludedSql(string $contract, string $distribution): \Sql {

		return new \Sql('NOT '.ContractExclusion::model()
			->where('s1.contract', new \Sql($contract))
			->where('s1.distribution', new \Sql($distribution))
			->existsSql());

	}

	public function canRead(): bool {

		$this->expects(['contract']);
		return $this['contract']->canRead();

	}

	/** Les dates se choisissent à la marche « La période », que `Contract::canPrepare()` ouvre. */
	public function canWrite(): bool {

		$this->expects(['contract']);
		return $this['contract']->canPrepare();

	}

	public static function properties(\PropertyList $l): void {

		// Le POST est contournable : rien dans le schéma ne dit que la date est tenue par le producteur
		// dans la période du contrat. La liste des dates tenues de la période construite le dit, et
		// c'est elle qui juge, pour qu'une date d'un autre producteur ou hors période ne s'écarte pas.
		$l->property('distribution')
			->addAfterCheck('held', function(Distribution $eDistribution): bool {

				$this->expects(['cDistributionHeld']);

				return $this['cDistributionHeld']->offsetExists($eDistribution['id']);

			});

	}

}
?>
