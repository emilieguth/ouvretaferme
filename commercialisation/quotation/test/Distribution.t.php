<?php
namespace quotation;

/**
 * Le seuil de l'histogramme des prix déclarés (`ReferenceLib::getDistribution()`).
 *
 * L'histogramme se comptait en prix pondérés : une ferme qui a vendu dans les trente
 * derniers jours y entre deux fois, si bien que dix prix pouvaient venir de cinq fermes.
 * Et le prix publié mêle ventes et catalogue, il passe donc son seuil sans que les
 * déclarations le passent. Depuis le 22/09/2026, la distribution n'est rendue qu'au
 * seuil de publication de la zone, compté en fermes déclarantes : c'est ce que promet
 * la page /presentation/data.
 *
 * ⚠️ Le détail s'écrit en direct, faute de Lib : `ReferenceDaily` est une sortie de
 * `computeDay()` (même raison que `CommunitySimulation`). Tout vit dans la transaction.
 *
 * Lancement : dev/test package=quotation file=Distribution
 */
class DistributionTest extends \Test {

	const DATE = '2020-01-15';
	const QUOTATION = 999950;

	private int $structureId;

	public function setUp(): void {

		$this->structureId = 990000;

		ReferenceDaily::model()->beginTransaction();

	}

	public function tearDown(): void {
		ReferenceDaily::model()->rollBack();
	}

	private function detail(int $structures, string $area, string $level): void {

		for($index = 0; $index < $structures; $index++) {

			$eReferenceDaily = new ReferenceDaily([
				'date' => self::DATE,
				'structure' => new \structure\Structure(['id' => $this->structureId++]),
				'quotation' => new Quotation(['id' => self::QUOTATION]),
				'type' => Reference::PRIVATE,
				'level' => $level,
				'area' => $area,
				'organic' => NULL,
				'active' => TRUE,
				'productPrice' => 2.00 + $index / 100,
			]);

			ReferenceDaily::model()->insert($eReferenceDaily);

		}

	}

	private function getDistribution(string $area): array {
		return ReferenceLib::getDistribution(new Quotation(['id' => self::QUOTATION]), self::DATE, $area, Reference::PRIVATE);
	}

	/**
	 * Une ferme sous le seuil national ne rend rien, alors que ses prix pondérés dépassent
	 * largement les dix que demande `ChartLib::getBins()`. Le second contrôle prouve que
	 * le premier ne rend pas vide pour une autre raison.
	 */
	public function testCountryCountsStructures(): void {

		$this->detail(ReferenceLib::MINIMUM - 1, QuotationSetting::COUNTRY_SPLIT, Reference::COUNTRY);

		$this->assertEquals([], $this->getDistribution(QuotationSetting::COUNTRY_SPLIT), 'une ferme de moins que le seuil national : aucune distribution');

		$this->detail(1, QuotationSetting::COUNTRY_SPLIT, Reference::COUNTRY);

		$this->assertEquals(ReferenceLib::MINIMUM * QuotationSetting::ACTIVITY_WEIGHT, count($this->getDistribution(QuotationSetting::COUNTRY_SPLIT)), 'au seuil : chaque ferme active compte double dans la distribution');

	}

	/**
	 * Une région suit son propre seuil, plus bas que le national.
	 */
	public function testRegionCountsStructures(): void {

		$this->detail(ReferenceLib::MINIMUM_LOCAL - 1, 'AUV', Reference::REGION);

		$this->assertEquals([], $this->getDistribution('AUV'), 'une ferme de moins que le seuil régional : aucune distribution');

		$this->detail(1, 'AUV', Reference::REGION);

		$this->assertEquals(ReferenceLib::MINIMUM_LOCAL * QuotationSetting::ACTIVITY_WEIGHT, count($this->getDistribution('AUV')), 'au seuil régional');

	}

}
?>
