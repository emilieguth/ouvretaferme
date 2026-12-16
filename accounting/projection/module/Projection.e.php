<?php
namespace projection;

class Projection extends ProjectionElement {

	// Réservé aux administrateurs (C5, arbitrage du 2026-10-18) : les comptables viendront plus tard.
	public function canRead(): bool {
		return \structure\Structure::getConnected()->canManage();
	}

	/**
	 * Le régime et la fréquence se jugent ensemble, sur ce que `ProjectionLib::prepareVat()` a posé : une
	 * hypothèse laissée vide prend le calcul.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('vatFrequency')
			->addAfterCheck('frequency', function(?string $vatFrequency, \PropertyList $l): bool {

				$this->expects(['startDate', 'vat']);

				if($l->isBuilt('vatSystem') === FALSE) {
					return TRUE;
				}

				return ProjectionLib::acceptVatSystem(
					$this['vatSystem'] ?? $this['vat']['computedSystem'],
					$vatFrequency ?? $this['vat']['computedFrequency'],
					$this['startDate'],
					$this['vat']['simplifiedEnd']
				);

			});

	}

	/**
	 * Seules s'écrivent les deux périodes qu'on peut ouvrir, celle qui contient aujourd'hui et la
	 * suivante : une période passée ne se saisit plus, une période plus lointaine pas encore.
	 */
	public function acceptUpdate(): bool {

		$this->expects(['startDate']);

		$eStructure = \structure\Structure::getConnected();
		$cFinancialYear = $eStructure->hasAccounting() ? \financialYear\FinancialYearLib::getAll() : new \Collection();

		return (
			ProjectionSetting::isActive($eStructure) and
			array_key_exists($this['startDate'], ProjectionLib::getPeriods($cFinancialYear))
		);

	}

}
?>
