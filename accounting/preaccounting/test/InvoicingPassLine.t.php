<?php
namespace preaccounting;

/**
 * Le compte de produit d'une finale d'abonnement passée par la plateforme, dont le XML porte une ligne par produit et
 * par livraison. L'identifiant de chacune (BT-126) est `<article>-<produit>-<position>`
 * (`\pass\PassLib::getInvoiceLines()`), et l'export y relit l'article de la vente, seul à porter le compte.
 *
 * L'abonnement du décor compte trois livraisons et deux taux, chacun à son compte, 63,30 € TTC à 5,5 % en 707 et
 * 24,00 € TTC à 20 % en 706. Les montants attendus, posés à la main :
 * - assujettie, 60,00 HT en 707 et 20,00 HT en 706, 3,30 + 4,00 = 7,30 de TVA ; les trois lignes de 20,00 HT font 6,67,
 *   6,66 et 6,67 ;
 * - non assujettie, 63,30 en 707 et 24,00 en 706 ;
 * - au livre des recettes, tout va au 70.
 *
 * L'avoir de la deuxième livraison annulée porte de même une ligne par produit, de cette livraison seule
 * (`\pass\PassLib::getCreditNoteLines()`), la plateforme le rendant en type 381 aux totaux positifs : 26,67 HT au
 * débit des produits et 1,10 + 1,33 = 2,43 de TVA, assujettie ; 29,10 sinon. Le partage entre les deux comptes suit les
 * produits que le décor fige, pas les taux, et la preuve est l'égalité des deux formes.
 *
 * Lancement : dev/test package=preaccounting file=InvoicingPassLine
 */
class InvoicingPassLineTest extends AssetPurchaseFixtureTest {

	private const ACCOUNT_REDUCED = self::ACCOUNT_SALE;
	private const ACCOUNT_NORMAL = '706';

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

	/** L'export d'une finale découpée par livraison est celui de la même finale à une ligne par taux. */
	public function testEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->openAccount(self::ACCOUNT_NORMAL, 'Prestations de services');

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			[$eInvoicing, $cItem] = $this->createPassInvoicing($hasVat);

			$this->setLines($eInvoicing, $this->getLinesByRate($cItem, $hasVat));
			$byRate = $this->aggregateFec($this->generate($this->getInvoicing($eInvoicing)));

			$this->setLines($eInvoicing, $this->getLinesByDelivery($cItem, $hasVat));
			$byDelivery = $this->aggregateFec($this->generate($this->getInvoicing($eInvoicing)));

			$this->assertEquals($byRate, $byDelivery, $label.' : le découpage par livraison ne change aucune écriture');

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals($hasVat ? -80.00 : -87.30, $this->sumFromClass($byDelivery, '70'), $label.' : toute la vente au 70');
			} else {
				$this->assertEquals($hasVat ? -60.00 : -63.30, $this->sumFromClass($byDelivery, self::ACCOUNT_REDUCED), $label.' : le compte de l\'article à 5,5 %');
				$this->assertEquals($hasVat ? -20.00 : -24.00, $this->sumFromClass($byDelivery, self::ACCOUNT_NORMAL), $label.' : le compte de l\'article à 20 %');
			}

			$this->assertEquals($hasVat ? -7.30 : 0.0, $this->sumFromClass($byDelivery, '445'), $label.' : la TVA de la facture');

		});

	}

	/** L'export de l'avoir d'une livraison découpé par produit est celui du même avoir à une ligne par taux. */
	public function testCreditNoteEachRegime(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->openAccount(self::ACCOUNT_NORMAL, 'Prestations de services');

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' '.($hasVat ? 'assujettie' : 'non assujettie');

			[$eInvoicing, $cItem] = $this->createPassCreditNoteInvoicing($hasVat);

			[$itemReduced, $itemNormal] = $cItem->getIds();

			$amounts = [$hasVat ? 20.00 : 21.10, $hasVat ? 6.67 : 8.00];
			$vatRates = $hasVat ? [5.5, 20.0] : [0.0, 0.0];

			$this->setLines($eInvoicing, [[(string)$itemReduced, $amounts[0], $vatRates[0]], [(string)$itemNormal, $amounts[1], $vatRates[1]]]);
			$byRate = $this->aggregateFec($this->generate($this->getInvoicing($eInvoicing)));

			$this->setLines($eInvoicing, [[$itemReduced.'-1-2', $amounts[0], $vatRates[0]], [$itemNormal.'-2-2', $amounts[1], $vatRates[1]]]);
			$byProduct = $this->aggregateFec($this->generate($this->getInvoicing($eInvoicing)));

			$this->assertEquals($byRate, $byProduct, $label.' : le découpage par produit ne change aucune écriture');

			$this->assertEquals($hasVat ? 26.67 : 29.10, $this->sumFromClass($byProduct, '70'), $label.' : l\'avoir au débit des produits');

			$this->assertEquals($hasVat ? 2.43 : 0.0, $this->sumFromClass($byProduct, '445'), $label.' : la TVA de l\'avoir');

		});

	}

	/** Les deux lectures de l'article, en lot pour l'export et une à une sans lui, rendent le même. */
	public function testItem(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		[$eInvoicing, $cItem] = $this->createPassInvoicing(TRUE);

		$this->setLines($eInvoicing, $this->getLinesByDelivery($cItem, TRUE));

		$items = [];
		foreach($cItem as $eItem) {
			array_push($items, $eItem['id'], $eItem['id'], $eItem['id']);
		}

		$eInvoicing = $this->getInvoicing($eInvoicing);

		$alone = [];
		foreach($eInvoicing['cLine'] as $eLine) {
			$eLine['invoicing'] = $eInvoicing;
			$alone[] = $eLine->getItem()['id'] ?? NULL;
		}

		$this->assertEquals($items, $alone, 'sans lecture en lot');

		InvoicingLib::attachItemsToLines(new \Collection([$eInvoicing]));

		$batch = [];
		foreach($eInvoicing['cLine'] as $eLine) {
			$batch[] = $eLine['item']['id'] ?? NULL;
		}

		$this->assertEquals($items, $batch, 'en lot');

	}

	/** Une facture reçue numérote ses lignes comme son émetteur le veut, et n'a aucun article derrière elles. */
	public function testPurchaseHasNoItem(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		[, $cItem] = $this->createPassInvoicing(TRUE);

		$eInvoicing = $this->createInvoicingIn(87.30, 5.5);
		$this->setLines($eInvoicing, $this->getLinesByDelivery($cItem, TRUE));

		$eInvoicing = $this->getInvoicing($eInvoicing);
		InvoicingLib::attachItemsToLines(new \Collection([$eInvoicing]));

		$this->assertEquals(6, $eInvoicing['cLine']->count(), 'les six lignes de la facture');

		foreach($eInvoicing['cLine'] as $eLine) {
			$this->assertTrue($eLine['item']->empty(), 'la ligne '.$eLine['identifier'].' ne prend pas l\'article de la vente');
			$this->assertEquals(NULL, $eLine->getAccountNumber(), 'ni son compte');
		}

	}

	/**
	 * L'article d'une autre vente de la structure n'est jamais pris, ni celui d'une autre structure, même quand les ventes
	 * de la facture la nommeraient par une donnée abîmée : les deux gardes de la lecture tiennent chacune seule.
	 */
	public function testItemOfAnotherSaleOrStructure(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		[$eInvoicing, $cItem] = $this->createPassInvoicing(TRUE);

		$eItemOther = \selling\ItemLib::getBySale($this->createSaleWithItems([[12.00, 5.5]], withPayment: FALSE))->first();

		$eItemForeign = $this->createItemForeign();

		foreach([
			'autre vente' => [$eItemOther, []],
			'autre structure' => [$eItemForeign, [$eItemForeign['sale']['id']]],
		] as $case => [$eItem, $salesMore]) {

			$this->setLines($eInvoicing, [[$eItem['id'].'-1-1', 10.0, 5.5], [(string)$eItem['id'], 1.0, 5.5]]);

			$eInvoicingRead = $this->getInvoicing($eInvoicing);
			$eInvoicingRead['invoice']['sales'] = array_merge($eInvoicingRead['invoice']['sales'], $salesMore);

			foreach($eInvoicingRead['cLine'] as $eLine) {
				$eLine['invoicing'] = $eInvoicingRead;
				$this->assertTrue($eLine->getItem()->empty(), $case.', '.$eLine['identifier'].' : aucun article sans lecture en lot');
			}

			InvoicingLib::attachItemsToLines(new \Collection([$eInvoicingRead]));

			foreach($eInvoicingRead['cLine'] as $eLine) {
				$this->assertTrue($eLine['item']->empty(), $case.', '.$eLine['identifier'].' : aucun article en lot');
			}

		}

		// Seule la forme à trois nombres se découpe : un identifiant qui commence par l'article sans la suivre ne le désigne pas
		$this->setLines($eInvoicing, [[$cItem->first()['id'].'-1', 10.0, 5.5], [$cItem->first()['id'].'-1-1-1', 1.0, 5.5]]);

		$eInvoicingRead = $this->getInvoicing($eInvoicing);
		InvoicingLib::attachItemsToLines(new \Collection([$eInvoicingRead]));

		foreach($eInvoicingRead['cLine'] as $eLine) {
			$this->assertTrue($eLine['item']->empty(), $eLine['identifier'].' : aucun article en lot');
		}


	}

	/**
	 * Un article d'une vente d'une autre structure du décor que celle du test, posé dans la transaction de la méthode :
	 * une installation neuve n'en porte pas. Par le modèle, sans `SaleLib` ni `ItemLib` ni `build()` : la lecture ne
	 * prend de l'article que son identifiant, sa vente et sa structure, et les Lib ouvriraient la base de cette structure.
	 */
	private function createItemForeign(): \selling\Item {

		$eStructureForeign = new \structure\Structure(['id' => current(array_diff([\structure\FixtureLib::F1, \structure\FixtureLib::F2], [$this->eStructure['id']]))]);

		$eSale = new \selling\Sale([
			'structure' => $eStructureForeign,
			'profile' => \selling\Sale::SALE,
			'taxes' => \selling\Sale::INCLUDING,
			'type' => \selling\Customer::PRIVATE,
			'hasVat' => TRUE,
			'priceExcludingVat' => 10.0,
			'priceIncludingVat' => 10.55,
			'preparationStatus' => \selling\Sale::DELIVERED,
			'deliveredAt' => \Clock::date(),
		]);

		\selling\Sale::model()->insert($eSale);

		$eItem = new \selling\Item([
			'name' => 'Article d\'une autre structure',
			'sale' => $eSale,
			'structure' => $eStructureForeign,
			'type' => \selling\Item::PRIVATE,
			'profile' => \selling\Item::SALE,
			'nature' => \selling\Item::GOOD,
			'organic' => \selling\Item::NO,
			'qualities' => new \Set(),
			'unitPrice' => 10.55,
			'locked' => \selling\Item::PRICE,
			'status' => \selling\Sale::DELIVERED,
			'deliveredAt' => \Clock::date(),
		]);

		\selling\Item::model()->insert($eItem);

		return $eItem;

	}

	/**
	 * La finale de l'abonnement et la pièce de la plateforme qui lui répond, réglée par un virement du jour.
	 *
	 * @return array{0: \invoicing\Invoicing, 1: \Collection} La pièce et les articles de la vente, celui à 5,5 % d'abord
	 */
	private function createPassInvoicing(bool $hasVat): array {

		$eSale = $this->createPassSale(3, 1, $hasVat, [[63.30, 5.5], [24.00, 20.0]]);

		$cItem = \selling\ItemLib::getBySale($eSale);
		$cItem->sort(['id' => SORT_ASC]);

		foreach([self::ACCOUNT_REDUCED, self::ACCOUNT_NORMAL] as $position => $accountNumber) {

			$eItem = $cItem->slice($position, 1)->first();
			$eItem['sale'] = $eSale;
			$eItem['accountNumber'] = $accountNumber;

			\selling\ItemLib::update($eItem, ['accountNumber']);

		}

		$eInvoicing = $this->createInvoicing($this->createInvoice($eSale));

		// La plateforme rend la base HT de chaque taux (BT-116), quand la facture d'un particulier garde son TTC
		if($hasVat) {
			\invoicing\Invoicing::model()->update($eInvoicing, ['vatByRate' => [
				['vatRate' => 5.5, 'amount' => 60.00, 'vat' => 3.30],
				['vatRate' => 20.0, 'amount' => 20.00, 'vat' => 4.00],
			]]);
		}

		$this->createPaymentOnInvoicing($eInvoicing, 87.30, $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 87.30, 'Virement du client du décor'));

		return [$eInvoicing, $cItem];

	}

	/**
	 * L'avoir de la deuxième livraison de l'abonnement de `createPassInvoicing()`, et la pièce de la plateforme qui lui
	 * répond en type 381, aux totaux positifs, remboursée par un virement du jour.
	 *
	 * @return array{0: \invoicing\Invoicing, 1: \Collection} La pièce et les articles de l'avoir, celui à 5,5 % d'abord
	 */
	private function createPassCreditNoteInvoicing(bool $hasVat): array {

		[, $cItemSubscription] = $this->createPassInvoicing($hasVat);

		$eSale = \selling\SaleLib::getById($cItemSubscription->first()['sale']['id']);

		$eSaleCredit = $this->createSaleWithItems([[-21.10, $hasVat ? 5.5 : 0.0], [-8.00, $hasVat ? 20.0 : 0.0]], ['deliveredAt' => \Clock::date(), 'hasVat' => $hasVat], withPayment: FALSE);

		$cItem = \selling\ItemLib::getBySale($eSaleCredit);
		$cItem->sort(['id' => SORT_ASC]);

		// Sans build() : l'avoir d'une livraison annulée naît de `PassLib::refund()`, qui exige une structure ouverte aux
		// abonnements ; ses lignes portent le produit de l'offre et le compte de leur taux, comme celles de la souscription
		foreach([self::ACCOUNT_REDUCED, self::ACCOUNT_NORMAL] as $position => $accountNumber) {
			\selling\Item::model()->update($cItem->slice($position, 1)->first(), [
				'product' => $cItemSubscription->first()['product'],
				'accountNumber' => $accountNumber,
			]);
		}

		\selling\Sale::model()->update($eSaleCredit, [
			'duplicateOf' => $eSale,
			'pass' => $eSale['pass'],
		]);

		// Sans DeliveryLib::cancel() : le cas pose la livraison annulée par l'avoir
		\pass\Delivery::model()
			->wherePass($eSale['pass'])
			->wherePosition(2)
			->update(['status' => \pass\Delivery::CANCELED, 'creditNote' => $eSaleCredit]);

		\pass\PassLib::updateCreditNoteVat(\selling\SaleLib::getById($eSaleCredit['id']));
		\pass\PassLib::clearCache();

		$eInvoice = $this->createInvoice($eSaleCredit);
		$eInvoicing = $this->createInvoicing($eInvoice);

		// La plateforme rend l'avoir en type 381, aux totaux positifs
		\invoicing\Invoicing::model()->update($eInvoicing, [
			'type' => 381,
			'priceExcludingVat' => abs($eInvoice['priceExcludingVat']),
			'priceIncludingVat' => abs($eInvoice['priceIncludingVat']),
			'netPriceIncludingVat' => abs($eInvoice['netPriceIncludingVat']),
			'vat' => abs($eInvoice['vat']),
			'vatByRate' => array_map(fn(array $vatByRate) => ['vatRate' => (float)$vatByRate['vatRate'], 'amount' => abs($vatByRate['amount']), 'vat' => abs($vatByRate['vat'])], $eInvoice['vatByRate']),
		]);

		$this->createPaymentOnInvoicing($eInvoicing, 29.10, $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 29.10, 'Remboursement du client du décor'));

		return [$eInvoicing, $cItem];

	}

	private function getInvoicing(\invoicing\Invoicing $eInvoicing): \invoicing\Invoicing {
		return InvoicingLib::getByIds([$eInvoicing['id']])->first();
	}

	/** La forme d'avant le découpage : une ligne par article, dont l'identifiant est celui de l'article. */
	private function getLinesByRate(\Collection $cItem, bool $hasVat): array {

		[$itemReduced, $itemNormal] = $cItem->getIds();

		return [
			[(string)$itemReduced, $hasVat ? 60.00 : 63.30, $hasVat ? 5.5 : 0.0],
			[(string)$itemNormal, $hasVat ? 20.00 : 24.00, $hasVat ? 20.0 : 0.0],
		];

	}

	private function getLinesByDelivery(\Collection $cItem, bool $hasVat): array {

		[$itemReduced, $itemNormal] = $cItem->getIds();

		$lines = [];

		foreach($hasVat ? [20.00, 20.00, 20.00] : [21.10, 21.10, 21.10] as $delivery => $amount) {
			$lines[] = [$itemReduced.'-1-'.($delivery + 1), $amount, $hasVat ? 5.5 : 0.0];
		}

		foreach($hasVat ? [6.67, 6.66, 6.67] : [8.00, 8.00, 8.00] as $delivery => $amount) {
			$lines[] = [$itemNormal.'-2-'.($delivery + 1), $amount, $hasVat ? 20.0 : 0.0];
		}

		return $lines;

	}

	/** Les lignes de la pièce, remplacées par celles données en `[identifiant, HT, taux]`, sans compte choisi. */
	private function setLines(\invoicing\Invoicing $eInvoicing, array $lines): void {

		\invoicing\Line::model()->whereInvoicing($eInvoicing)->delete();

		foreach($lines as [$identifier, $amount, $vatRate]) {

			// Sans build() : la synchronisation écrit la ligne que rend la plateforme, aucun formulaire ne la saisit
			\invoicing\LineLib::createIgnore(new \invoicing\Line([
				'invoicing' => $eInvoicing,
				'identifier' => $identifier,
				'name' => 'Ligne '.$identifier,
				'description' => '',
				'netPriceExcludingVat' => $amount,
				'netPriceIncludingVat' => round($amount * (1 + $vatRate / 100), 2),
				'vatRate' => $vatRate,
				'accountNumber' => NULL,
			]));

		}

	}

}
?>
