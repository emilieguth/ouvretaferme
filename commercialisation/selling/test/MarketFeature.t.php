<?php
namespace selling;

/**
 * Le premier marché d'une structure allume `hasMarket` sur sa ligne de `structureFeature`, que
 * l'accueil lit pour ne plus proposer la caisse (`structure\DashboardLib::getStart()`).
 *
 * Lancement : dev/test package=selling file=MarketFeature
 */
class MarketFeatureTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function testTheFirstMarketLightsTheFlag(): void {

		$this->turnOff();

		$this->createMarket();

		$this->assertTrue($this->read(), 'le marché créé allume le drapeau');

	}

	public function testASaleLeavesTheFlagOff(): void {

		$this->turnOff();

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'profile' => Sale::SALE,
			'customer' => $this->getCustomerOther(),
			'type' => Customer::PRIVATE,
			'taxes' => Sale::INCLUDING,
			'preparationStatus' => Sale::DRAFT,
			'deliveredAt' => \Clock::date(),
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		SaleLib::fillVat($eSale);
		SaleLib::create($eSale);

		$this->assertFalse($this->read(), 'une vente ordinaire n\'est pas un marché');

	}

	/** Le drapeau éteint en base, d'où `SaleLib::create()` le relit : l'écriture oublie la ligne gardée en mémoire. */
	private function turnOff(): void {

		\structure\FeatureLib::updateFeature($this->eStructure, 'hasMarket', FALSE);

	}

	private function read(): bool {

		return \structure\Feature::model()
			->select(['hasMarket'])
			->whereStructure($this->eStructure)
			->get()['hasMarket'];

	}

}
?>
