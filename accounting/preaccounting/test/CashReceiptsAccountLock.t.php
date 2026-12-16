<?php
namespace preaccounting;

/**
 * Au livre des recettes, toute vente va au compte 70 (`RatioTransactionLib::getAccountFromItem()`) : un
 * compte posé sur un produit ou sur un article n'y est lu par personne, et la fiche ne doit donc plus en
 * proposer (décidé le 21/10/2026, après une structure dont le 467 posé sur trois produits était ignoré sans
 * rien dire). Le compte déjà posé se garde, pour qu'un passage en comptabilité le retrouve : seul un
 * changement se refuse, par l'étape `cashReceipts` que l'API emprunte aussi.
 *
 * Sur F1, exercice 2026 passé au régime du cas.
 *
 * Lancement : dev/test package=preaccounting file=CashReceiptsAccountLock
 */
class CashReceiptsAccountLockTest extends \catalog\CatalogFixtureTest {

	const DATE = '2026-06-15';

	protected function getTransactionModel(): \ModuleModel {
		return new \product\ProductModel();
	}

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE.' 10:00:00');

	}

	public function tearDown(): void {

		parent::tearDown();

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	public function testProductAccount(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			$eProduct = $this->createProduct('Produit à compte '.$label, ['privateAccountNumber' => '70113']);

			$this->assertEquals($isCashReceipts === FALSE, $eProduct->acceptUpdateAccounting(), $label.', le compte du produit se modifie');

			$fw = new \FailWatch();
			$eProduct->build(['privateAccountNumber'], ['privateAccountNumber' => '7011'], new \PropertyList('update'));
			$this->assertEquals($isCashReceipts, $fw->has('Product::privateAccountNumber.cashReceipts'), $label.', un autre compte se refuse : '.json_encode($fw->get()));

			$eProduct = \product\ProductLib::getById($eProduct['id']);

			$fw = new \FailWatch();
			$eProduct->build(['privateAccountNumber'], ['privateAccountNumber' => '70113'], new \PropertyList('update'));
			$this->assertTrue($fw->ok(), $label.', le compte déjà posé repart tel quel : '.json_encode($fw->get()));

			$fw = new \FailWatch();
			$eProductNew = new \product\Product(['structure' => $this->eStructure, 'vat' => $this->getVat()]);
			$eProductNew->build(['privateAccountNumber'], ['privateAccountNumber' => '7011'], new \PropertyList('create'));
			$this->assertEquals($isCashReceipts, $fw->has('Product::privateAccountNumber.cashReceipts'), $label.', un produit neuf ne reçoit pas de compte');

			$properties = \product\ProductLib::getPropertiesUpdate()($eProduct);
			$this->assertEquals($isCashReceipts === FALSE, in_array('privateAccountNumber', $properties), $label.', le formulaire porte le compte');

			$properties = \product\ProductLib::getPropertiesUpdate('api')($eProduct);
			$this->assertTrue(in_array('privateAccountNumber', $properties), $label.', l\'API garde le compte dans sa liste, l\'étape cashReceipts juge le changement');

		});

	}

	public function testItemAccount(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');
			$isCashReceipts = ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS);

			$this->setRegime($accountingMode, $hasVat);

			$eProduct = $this->createProduct('Produit vendu '.$label, ['privateAccountNumber' => '70113']);

			$eSale = $this->createSale($this->getCustomer(), ['deliveredAt' => self::DATE]);
			$eItem = \selling\ItemLib::getById($this->createItem($eSale, $eProduct)->first()['id']);

			$this->assertEquals(NULL, $eItem['accountNumber'], $label.', l\'article naît sans compte propre');
			$this->assertEquals($isCashReceipts === FALSE, $eItem->acceptUpdateAccounting(), $label.', le compte de l\'article se modifie');

			$fw = new \FailWatch();
			$eItem->build(['accountNumber'], ['accountNumber' => '7011'], new \PropertyList('update'));
			$this->assertEquals($isCashReceipts, $fw->has('Item::accountNumber.cashReceipts'), $label.', un compte se refuse : '.json_encode($fw->get()));

			$eItem = \selling\ItemLib::getById($eItem['id']);

			$properties = \selling\ItemLib::getPropertiesUpdate()($eItem);
			$this->assertEquals($isCashReceipts === FALSE, in_array('accountNumber', $properties), $label.', le formulaire porte le compte');

			$properties = \selling\ItemLib::getPropertiesUpdate('api')($eItem);
			$this->assertTrue(in_array('accountNumber', $properties), $label.', l\'API garde le compte dans sa liste');

			if($hasVat === FALSE) {
				return;
			}

			// Changer le taux construit le compte que l'article prendrait, pour en contrôler la classe face au taux.
			// Au livre des recettes, l'étape cashReceipts y refusait le compte du produit, et le taux ne s'écrivait plus.
			$fw = new \FailWatch();
			$eItem->build(['vatRate'], ['vatRate' => 10.0], new \PropertyList('update'));
			\selling\ItemLib::update($eItem, ['vatRate']);
			$this->assertTrue($fw->ok(), $label.', le taux se modifie : '.json_encode($fw->get()));

			$eItem = \selling\ItemLib::getById($eItem['id']);
			$this->assertEquals(10.0, (float)$eItem['vatRate'], $label.', le taux est écrit');
			$this->assertEquals(NULL, $eItem['accountNumber'], $label.', le contrôle du compte n\'écrit rien sur l\'article');

		});

	}

	// Même parcours que \account\AccountingTest::eachRegime(), dont ce décor n'hérite pas
	private function eachRegime(\Closure $scenario): void {

		foreach([\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::CASH_RECEIPTS] as $accountingMode) {

			foreach([TRUE, FALSE] as $hasVat) {
				$scenario($accountingMode, $hasVat);
			}

		}

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()
			->where('startDate <= '.\financialYear\FinancialYear::model()->format(self::DATE))
			->where('endDate >= '.\financialYear\FinancialYear::model()->format(self::DATE))
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
