<?php
namespace projection;

/**
 * Les investissements prévus d'un prévisionnel (R32) : un achat de matériel, son mois et son taux de TVA. Ils
 * sortent en trésorerie et leur TVA se déduit, sans dotation (Q4).
 */
class ProjectionInvestmentLib extends ProjectionInvestmentCrud {

	/**
	 * Le taux ne se saisit que quand le prévisionnel calcule la TVA (une CA3 ou une CA12A) : ailleurs, aucune
	 * TVA ne se calcule sur l'achat, et le taux posé à la création reste.
	 */
	public static function getPropertiesCreate(?string $origin = NULL): \Closure {
		return fn(ProjectionInvestment $e) => $e['projection']['vat']['isComputed'] ? ['name', 'amount', 'month', 'vatRate'] : ['name', 'amount', 'month'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {
		return self::getPropertiesCreate($origin);
	}

	/**
	 * Un investissement neuf du prévisionnel préparé, au taux normal de la zone de TVA de la structure : le plus
	 * haut de ses taux, et non la clé 4 de `ProductSetting::getVatRatesByZone()`, que la Belgique et les zones
	 * exonérées n'ont pas.
	 */
	public static function getNew(Projection $eProjection): ProjectionInvestment {

		$eProjection->expects(['vatRates']);

		return new ProjectionInvestment([
			'id' => NULL,
			'projection' => $eProjection,
			'name' => NULL,
			'amount' => NULL,
			'month' => NULL,
			'vatRate' => max($eProjection['vatRates']),
		]);

	}

	/** Les investissements d'un prévisionnel enregistré, dans l'ordre de leurs mois. */
	public static function getByProjection(Projection $eProjection): \Collection {

		return ProjectionInvestment::model()
			->select(ProjectionInvestment::getSelection())
			->whereProjection($eProjection)
			->sort(['month' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Le prévisionnel naît au premier investissement comme à la première ligne saisie, relu sous verrou
	 * (`ProjectionLib::getOrCreate()`), dans la même transaction que l'achat.
	 */
	public static function create(ProjectionInvestment $e): void {

		$e->expects(['projection', 'vatRate']);

		ProjectionInvestment::model()->beginTransaction();

			$e['projection'] = ProjectionLib::getOrCreate($e['projection']);

			parent::create($e);

		ProjectionInvestment::model()->commit();

	}

}
?>
