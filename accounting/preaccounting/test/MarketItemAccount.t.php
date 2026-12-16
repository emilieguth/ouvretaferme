<?php
namespace preaccounting;

/**
 * Le compte posé sur l'article d'un marché vaut pour les articles de ses ventes de caisse, à leur création
 * comme après un changement, sauf pour une vente qui porte un compte à elle. L'utilisateur le pose sur le
 * marché pour ne pas le reposer vente par vente, et l'import du cahier écrit les articles des ventes, pas
 * celui du marché (`FecCashLib::generateMarketLines()`).
 *
 * Lancement : dev/test package=preaccounting file=MarketItemAccount
 */
class MarketItemAccountTest extends FecFixtureTest {

	/** Un compte de vente de la classe des produits, autre que celui du décor. */
	private const ACCOUNT_OTHER = '7071';

	/** Une vente de caisse créée après que le marché a reçu son compte le reprend. */
	public function testSaleCreatedAfterTakesTheMarketAccount(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		[$eSaleMarket, $eItemMarket] = $this->createMarketSelling();

		$this->updateAccountNumber($eItemMarket, self::ACCOUNT_SALE);

		$eItem = $this->createStandItem($eSaleMarket, $eItemMarket);

		$this->assertEquals(self::ACCOUNT_SALE, $eItem['accountNumber'], 'l\'article de la vente porte le compte du marché');

	}

	/**
	 * Un compte changé sur le marché suit dans ses ventes de caisse qui n'en portent pas à elles, celles
	 * sans compte comme celles qui portaient l'ancien du marché ; un compte posé sur la vente reste.
	 */
	public function testMarketAccountChangeFollowsInSalesWithoutTheirOwn(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		[$eSaleMarket, $eItemMarket] = $this->createMarketSelling();

		$eItemWithout = $this->createStandItem($eSaleMarket, $eItemMarket);

		$this->updateAccountNumber($eItemMarket, self::ACCOUNT_SALE);

		$eItemInherited = $this->createStandItem($eSaleMarket, $eItemMarket);
		$eItemOwn = $this->createStandItem($eSaleMarket, $eItemMarket);

		// Sans build(), qui refuse un compte absent du plan de F1 : c'est un compte posé sur la vente
		// elle-même que le cas éprouve, quel qu'il soit
		$eItemOwn['accountNumber'] = '70799999';
		\selling\Item::model()->update($eItemOwn, $eItemOwn->extracts(['accountNumber']));

		$this->assertEquals(self::ACCOUNT_SALE, $this->getAccountNumber($eItemWithout), 'la vente créée avant le compte du marché le prend');

		$this->updateAccountNumber(\selling\ItemLib::getById($eItemMarket['id']), self::ACCOUNT_OTHER);

		$this->assertEquals(self::ACCOUNT_OTHER, $this->getAccountNumber($eItemWithout), 'la vente qui tenait son compte du marché suit le changement');
		$this->assertEquals(self::ACCOUNT_OTHER, $this->getAccountNumber($eItemInherited), 'celle créée avec l\'ancien compte du marché aussi');
		$this->assertEquals('70799999', $this->getAccountNumber($eItemOwn), 'le compte posé sur la vente elle-même reste');

	}

	/**
	 * La ligne du cahier d'un marché dont une vente de caisse, réglée par le moyen du cahier, porte un
	 * article sans compte est à compléter, même quand l'article du marché en a un : l'import écrit les
	 * articles des ventes et refuserait la ligne que le bouton annoncerait.
	 */
	public function testMarketCashWithStandItemWithoutAccountIsIncomplete(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$date = substr(\Clock::date(), 0, 7);

		$incompleteBefore = $this->getCashSource($date)['incomplete']['operations'] ?? 0;

		[$eSaleMarket, $eItemMarket] = $this->createMarketSelling();

		$this->updateAccountNumber($eItemMarket, self::ACCOUNT_SALE);

		$eItem = $this->createStandItem($eSaleMarket, $eItemMarket);

		// Sans build(), qui refuse un compte vide sur un article qui en tient un : c'est l'article resté sans
		// compte, comme avant le correctif, que le cas éprouve
		$eItem['accountNumber'] = NULL;
		\selling\Item::model()->update($eItem, $eItem->extracts(['accountNumber']));

		// Sans SaleLib, qui ferme une vente de caisse avec le marché : seul compte ici qu'elle soit livrée et
		// réglée par le moyen du cahier, ce que l'import lit
		$eSale = $eItem['sale'];
		$eSale['preparationStatus'] = \selling\Sale::DELIVERED;
		\selling\Sale::model()->update($eSale, $eSale->extracts(['preparationStatus']));
		$this->createPayment(\selling\SaleLib::getById($eSale['id']), 4.00);

		// Au taux de l'article de la vente (`createItem()`), que l'import lit pour répartir la ligne
		$this->createCashSelling($eSaleMarket, $this->createPayment($eSaleMarket, 12.00), 12.00, 5.5);

		$this->assertEquals($incompleteBefore + 1, $this->getCashSource($date)['incomplete']['operations'] ?? 0, 'la ligne du marché est à compléter');

	}

	/**
	 * Le panneau des comptes d'un cahier ouvre sur l'article d'une vente de caisse d'un marché lié à un
	 * produit sans compte. Les articles des ventes d'un marché se chargent à part
	 * (`FecCashLib::getMarketSales()`), et le panneau lit le statut de leur produit
	 * (`SaleAccountLib::getTargetsByCouples()`) : constat sur une structure le 01/11/2026, « Property status of
	 * Element product\Product is not set » à l'ouverture.
	 */
	public function testStandItemWithProductOpensTheAccountPanel(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		[$eSaleMarket, $eItemMarket] = $this->createMarketSelling();

		$this->updateAccountNumber($eItemMarket, self::ACCOUNT_SALE);

		$eItem = $this->createStandItem($eSaleMarket, $eItemMarket);
		$eProduct = $this->createProduct('Produit du décor sans compte', withAccount: FALSE);

		// Sans build(), qui refuse un compte vide sur un article qui en tient un et que le décor du marché
		// crée sans produit : c'est l'article d'un produit resté sans compte que le cas éprouve
		$eItem['product'] = $eProduct;
		$eItem['accountNumber'] = NULL;
		\selling\Item::model()->update($eItem, $eItem->extracts(['product', 'accountNumber']));

		// Sans SaleLib, qui ferme une vente de caisse avec le marché : seul compte ici qu'elle soit livrée et
		// réglée par le moyen du cahier, ce que l'import lit
		$eSale = $eItem['sale'];
		$eSale['preparationStatus'] = \selling\Sale::DELIVERED;
		\selling\Sale::model()->update($eSale, $eSale->extracts(['preparationStatus']));
		$this->createPayment(\selling\SaleLib::getById($eSale['id']), 4.00);

		$this->createCashSelling($eSaleMarket, $this->createPayment($eSaleMarket, 12.00), 12.00, 5.5);

		$cItem = SaleAccountLib::getCashItems($this->getStructureAccounting(), $this->getRegister(), substr(\Clock::date(), 0, 7).'-01', [$eItem['name']]);

		$this->assertTrue($cItem->offsetExists($eItem['id']), 'l\'article de la vente de caisse attend son compte');

		$targets = SaleAccountLib::getTargetsFromItems($cItem);

		$this->assertTrue(array_key_exists($eProduct['id'].'|'.$eItem['type'].'AccountNumber', $targets['products']), 'le compte se pose sur le produit');

	}

	/** Un marché ouvert à la vente, et son article sans compte, qui n'a pas de produit. */
	private function createMarketSelling(): array {

		$this->setAdminOnline();

		$eSaleMarket = new \selling\Sale([
			'structure' => $this->getStructureFull(),
			'profile' => \selling\Sale::MARKET,
			'customer' => $this->getCustomerCollective(),
			'type' => \selling\Customer::PRIVATE,
			'taxes' => \selling\Sale::INCLUDING,
			'deliveredAt' => \Clock::date(),
			'preparationStatus' => \selling\Sale::CONFIRMED,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		\selling\SaleLib::fillVat($eSaleMarket);
		\selling\SaleLib::create($eSaleMarket);

		$eItemMarket = $this->createItem($eSaleMarket, 12.00)->first();

		\selling\SaleLib::updatePreparationStatus(\selling\SaleLib::getById($eSaleMarket['id']), \selling\Sale::SELLING);

		return [\selling\SaleLib::getById($eSaleMarket['id']), \selling\ItemLib::getById($eItemMarket['id'])];

	}

	/** Une vente de caisse du marché, par la saisie d'une vente, qui désigne l'article du marché. */
	private function createStandItem(\selling\Sale $eSaleMarket, \selling\Item $eItemMarket): \selling\Item {

		$eSale = \selling\MarketLib::createFromMarket($eSaleMarket);

		$eItem = $this->createItem(\selling\SaleLib::getById($eSale['id']), 4.00, $eItemMarket)->first();

		return \selling\ItemLib::getById($eItem['id']);

	}

	/** Le geste de l'écran des comptes : build(), puis le Lib. */
	private function updateAccountNumber(\selling\Item $eItem, string $accountNumber): void {

		$fw = new \FailWatch();

		$eItem->build(['accountNumber'], ['accountNumber' => $accountNumber]);

		$this->assertTrue($fw->ok(), 'le compte '.$accountNumber.' se pose, lu : '.json_encode($fw->get()));

		\selling\ItemLib::update($eItem, ['accountNumber']);

	}

	/** La source du cahier du décor dans le mois, NULL tant qu'il n'a rien sur l'exercice. */
	private function getCashSource(string $date): ?array {

		$summary = ResumeLib::getImportSummary($this->getStructureAccounting(), $this->getFinancialYear());

		return array_find($summary['months'][$date]['sources'], fn($source) => $source['type'] === 'cash' and $source['eRegister']['id'] === $this->getRegister()['id']);

	}

	private function getAccountNumber(\selling\Item $eItem): ?string {

		return \selling\ItemLib::getById($eItem['id'])['accountNumber'];

	}

}
?>
