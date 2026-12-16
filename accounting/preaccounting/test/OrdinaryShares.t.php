<?php
namespace preaccounting;

/**
 * Ce que l'export écrit des pièces qui ne sont pas d'un abonnement, quand chaque article et chaque ligne de facture
 * électronique se répartit entre ses comptes (`\selling\Item::getAccountShares()`, `\invoicing\Line::getAccountShares()`) :
 * une seule part, au compte de l'élément, comme avant que l'abonnement ne partage les siens entre ses produits.
 *
 * Chaque pièce porte deux articles, 63,30 € TTC en 707 et 24,00 € TTC en 706, à 5,5 % et 20 % chez une structure
 * assujettie, tous deux à 0 % sinon : deux comptes sous un seul taux. Les pièces, dans chaque régime et chaque tenue :
 * - une vente réglée sans facture ;
 * - une facture d'acompte de 30,00 € sur une vente, puis sa finale, réglée du reste ;
 * - un avoir facturé de -21,10 € en 707 et -12,00 € en 706 ;
 * - les mêmes passées par la plateforme, lignes sans compte qui le lisent sur l'article (BT-126), l'acompte repris par
 *   sa finale (`FecLib::generateInvoicingDepositTakeover()`).
 *
 * Les écritures attendues sont celles que rendait l'export avant le partage par produit, relevées sur origin/main
 * c828c17054 le 2026-12-11 : le décor dit que ce partage ne change rien hors abonnement. Seuls les comptes de produit,
 * de TVA et d'acompte se relèvent, ceux de tiers et de trésorerie dépendant du décor de chaque lancement.
 *
 * Lancement : dev/test package=preaccounting file=OrdinaryShares
 */
class OrdinarySharesTest extends AssetPurchaseFixtureTest {

	private const ACCOUNT_NORMAL = '706';

	/** Les classes de compte relevées : produits, TVA, acomptes reçus. */
	private const CLASSES = ['7', '445', '419'];

	/** Par régime et tenue, puis par pièce, le solde signé de chaque compte relevé, dans l'ordre où l'export les écrit. */
	private const EXPECTED = [
		'accounting / accrual / TVA' => [
			'vente' => ['70700000' => -60.0, '44588000' => -7.3, '70600000' => -20.0],
			'acompte' => ['41910000' => -30.0, '44588000' => -2.5, '44587000' => 2.5],
			'finale' => ['70700000' => -60.68, '44588000' => -4.8, '70600000' => -19.32, '41910000' => 30.0, '44587000' => -2.5],
			'avoir' => ['70700000' => 20.0, '44588000' => 3.1, '70600000' => 10.0],
			'facture plateforme' => ['70700000' => -60.0, '44588000' => -7.3, '70600000' => -20.0],
			'acompte plateforme' => ['41910000' => -30.0, '44588000' => -2.5, '44587000' => 2.5],
			'finale plateforme' => ['70700000' => -61.81, '44588000' => -4.8, '70600000' => -18.19, '41910000' => 30.0, '44587000' => -2.5],
			'avoir plateforme' => ['70700000' => 20.0, '44588000' => 3.1, '70600000' => 10.0],
		],
		'accounting / cash / TVA' => [
			'vente' => ['70700000' => -60.0, '44571000' => -7.3, '70600000' => -20.0],
			'acompte' => ['41910000' => -30.0, '44571000' => -2.5, '44587000' => 2.5],
			'finale' => ['70700000' => -60.68, '44571000' => -4.8, '70600000' => -19.32, '41910000' => 30.0, '44587000' => -2.5],
			'avoir' => [],
			'facture plateforme' => [],
			'acompte plateforme' => ['41910000' => -30.0, '44571000' => -2.5, '44587000' => 2.5],
			'finale plateforme' => ['70700000' => -61.81, '44571000' => -4.8, '70600000' => -18.19, '41910000' => 30.0, '44587000' => -2.5],
			'avoir plateforme' => [],
		],
		'accounting / accrual / sans TVA' => [
			'vente' => ['70700000' => -63.3, '70600000' => -24.0],
			'acompte' => ['41910000' => -30.0],
			'finale' => ['70700000' => -63.3, '70600000' => -24.0, '41910000' => 30.0],
			'avoir' => ['70700000' => 21.1, '70600000' => 12.0],
			'facture plateforme' => ['70700000' => -63.3, '70600000' => -24.0],
			'acompte plateforme' => ['41910000' => -30.0],
			'finale plateforme' => ['70700000' => -63.3, '70600000' => -24.0, '41910000' => 30.0],
			'avoir plateforme' => ['70700000' => 21.1, '70600000' => 12.0],
		],
		'accounting / cash / sans TVA' => [
			'vente' => ['70700000' => -63.3, '70600000' => -24.0],
			'acompte' => ['41910000' => -30.0],
			'finale' => ['70700000' => -63.3, '70600000' => -24.0, '41910000' => 30.0],
			'avoir' => [],
			'facture plateforme' => [],
			'acompte plateforme' => ['41910000' => -30.0],
			'finale plateforme' => ['70700000' => -63.3, '70600000' => -24.0, '41910000' => 30.0],
			'avoir plateforme' => [],
		],
		'cash-receipts / cash / TVA' => [
			'vente' => ['70000000' => -80.0, '44571000' => -7.3],
			'acompte' => ['41910000' => -30.0, '44571000' => -2.5, '44587000' => 2.5],
			'finale' => ['70000000' => -80.0, '44571000' => -4.8, '41910000' => 30.0, '44587000' => -2.5],
			'avoir' => [],
			'facture plateforme' => [],
			'acompte plateforme' => ['41910000' => -30.0, '44571000' => -2.5, '44587000' => 2.5],
			'finale plateforme' => ['70000000' => -80.0, '44571000' => -4.8, '41910000' => 30.0, '44587000' => -2.5],
			'avoir plateforme' => [],
		],
		'cash-receipts / cash / sans TVA' => [
			'vente' => ['70000000' => -87.3],
			'acompte' => ['41910000' => -30.0],
			'finale' => ['70000000' => -87.3, '41910000' => 30.0],
			'avoir' => [],
			'facture plateforme' => [],
			'acompte plateforme' => ['41910000' => -30.0],
			'finale plateforme' => ['70000000' => -87.3, '41910000' => 30.0],
			'avoir plateforme' => [],
		],
	];

	/** L'assujettissement de la structure avant le cas, que la transaction ne rend pas à sa mémoire. */
	private bool $hasVat;

	public function setUp(): void {

		parent::setUp();

		$this->hasVat = \structure\Structure::getConnected()->conf()['hasVat'];

	}

	public function tearDown(): void {

		parent::tearDown();

		\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVat;

	}

	public function testEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->openAccount(self::ACCOUNT_NORMAL, 'Prestations de services');

		$read = [];

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$read): void {

			$accountingTypes = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [\financialYear\FinancialYear::ACCRUAL, \financialYear\FinancialYear::CASH],
				\financialYear\FinancialYear::CASH_RECEIPTS => [\financialYear\FinancialYear::CASH],
			};

			foreach($accountingTypes as $accountingType) {

				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				foreach($this->createDocuments($hasVat) as $document => $fec) {
					$read[$label][$document] = $fec;
				}

			}

		});

		foreach(self::EXPECTED as $label => $documents) {
			foreach($documents as $document => $fec) {
				$this->assertEquals($fec, $read[$label][$document] ?? NULL, $label.' : '.$document);
			}
		}

		$this->assertEquals(array_keys(self::EXPECTED), array_keys($read), 'les six régimes et tenues relevés');

	}

	/**
	 * Les pièces du cas, chacune exportée seule et agrégée par compte relevé, en solde signé.
	 *
	 * @return array<string, array<string, float>>
	 */
	private function createDocuments(bool $hasVat): array {

		$items = [
			[63.30, $hasVat ? 5.5 : 0.0, new \product\Product(), self::ACCOUNT_SALE],
			[24.00, $hasVat ? 20.0 : 0.0, new \product\Product(), self::ACCOUNT_NORMAL],
		];

		$itemsCredit = [
			[-21.10, $hasVat ? 5.5 : 0.0, new \product\Product(), self::ACCOUNT_SALE],
			[-12.00, $hasVat ? 20.0 : 0.0, new \product\Product(), self::ACCOUNT_NORMAL],
		];

		$properties = ['hasVat' => $hasVat];

		$documents = [];

		// Une vente réglée sans facture
		$eSale = $this->createSaleWithItems($items, $properties);
		$documents['vente'] = $this->generateSale($this->getSaleForFec($eSale['id']));

		// Une facture d'acompte, puis la finale de la même vente, réglée du reste
		$eSaleDeposit = $this->createSaleWithItems($items, $properties, withPayment: FALSE);
		$eInvoiceDeposit = $this->setInvoiceGenerated($this->createInvoiceDeposit($eSaleDeposit, $this->createPayment($eSaleDeposit, 30.00)));
		$eInvoiceFinal = $this->createInvoice($eSaleDeposit);
		$this->createPayment($eInvoiceFinal, 57.30);

		$documents['acompte'] = $this->generateInvoice($this->getInvoiceForFec($eInvoiceDeposit['id']));
		$documents['finale'] = $this->generateInvoice($this->getInvoiceForFec($eInvoiceFinal['id']));

		// Un avoir facturé
		$eInvoiceCredit = $this->createInvoice($this->createSaleWithItems($itemsCredit, $properties, withPayment: FALSE));
		$documents['avoir'] = $this->generateInvoice($this->getInvoiceForFec($eInvoiceCredit['id']));

		// Les mêmes passées par la plateforme : une facture, un acompte repris par sa finale, un avoir
		$eSaleInvoicing = $this->createSaleWithItems($items, $properties, withPayment: FALSE);
		$eInvoicing = $this->createInvoicingByItems($this->createInvoice($eSaleInvoicing), $eSaleInvoicing, $hasVat);
		$documents['facture plateforme'] = $this->generate($this->getInvoicing($eInvoicing));

		$eInvoicingDeposit = $this->createInvoicing($eInvoiceDeposit);

		// Sans build() : la synchronisation écrit la pièce que rend la plateforme, un acompte (BT-3 à 386)
		\invoicing\Invoicing::model()->update($eInvoicingDeposit, ['profile' => \invoicing\Invoicing::DEPOSIT, 'type' => 386]);

		$eInvoicingFinal = $this->createInvoicingByItems($eInvoiceFinal, $eSaleDeposit, $hasVat);

		// Sans build() : la finale cite son acompte (BG-3), que la synchronisation relie
		\invoicing\Invoicing::model()->update($eInvoicingFinal, ['deposits' => [$eInvoicingDeposit['id']]]);

		$documents['acompte plateforme'] = $this->generate($this->getInvoicing($eInvoicingDeposit));
		$documents['finale plateforme'] = $this->generate($this->getInvoicing($eInvoicingFinal));

		$eInvoicingCredit = $this->createInvoicingByItems($eInvoiceCredit, \selling\SaleLib::getById($eInvoiceCredit['sales'][0]), $hasVat);

		// Sans build() : la plateforme rend l'avoir sous son type (BT-3 à 381)
		\invoicing\Invoicing::model()->update($eInvoicingCredit, ['type' => 381]);

		$documents['avoir plateforme'] = $this->generate($this->getInvoicing($eInvoicingCredit));

		return array_map(fn(array $fec) => array_filter(
			$this->aggregateFec($fec),
			fn(string $label) => array_any(self::CLASSES, fn(string $class) => str_starts_with($label, $class)),
			ARRAY_FILTER_USE_KEY
		), $documents);

	}

	/**
	 * La facture électronique d'une facture de vente, ses lignes remplacées par une ligne par article, sans compte : le
	 * compte se lit sur l'article que l'identifiant désigne (`\invoicing\Line::getItem()`).
	 */
	private function createInvoicingByItems(\selling\Invoice $eInvoice, \selling\Sale $eSale, bool $hasVat): \invoicing\Invoicing {

		$eInvoicing = $this->createInvoicing($eInvoice);

		// La plateforme rend la base hors taxes de chaque taux (BT-116), quand la facture d'un particulier garde son TTC
		\invoicing\Invoicing::model()->update($eInvoicing, ['vatByRate' => array_map(fn(array $vatByRate) => [
			'vatRate' => $vatByRate['vatRate'],
			'amount' => round($vatByRate['amount'] - $vatByRate['vat'], 2),
			'vat' => $vatByRate['vat'],
		], $eInvoice['vatByRate'])]);

		\invoicing\Line::model()->whereInvoicing($eInvoicing)->delete();

		foreach(\selling\ItemLib::getBySale($eSale) as $eItem) {

			// Sans build() : la synchronisation écrit la ligne que rend la plateforme, aucun formulaire ne la saisit
			\invoicing\LineLib::createIgnore(new \invoicing\Line([
				'invoicing' => $eInvoicing,
				'identifier' => (string)$eItem['id'],
				'name' => 'Ligne '.$eItem['id'],
				'description' => '',
				'netPriceExcludingVat' => $eItem['netPriceExcludingVat'],
				'netPriceIncludingVat' => $eItem['netPriceIncludingVat'],
				'vatRate' => $hasVat ? $eItem['vatRate'] : 0.0,
				'accountNumber' => NULL,
			]));

		}

		return $eInvoicing;

	}

	private function getInvoicing(\invoicing\Invoicing $eInvoicing): \invoicing\Invoicing {
		return InvoicingLib::getByIds([$eInvoicing['id']])->first();
	}


}
?>
