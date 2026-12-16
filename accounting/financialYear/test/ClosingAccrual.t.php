<?php
namespace financialYear;

/**
 * Les FNP et FAE que la clôture propose (bout 39a) : ClosingAccrualLib::getCandidates() sur le décor
 * FEC, puis le point `accrual` du registre de clôture qui les porte.
 *
 * L'exercice du décor est celui du jour ; les pièces d'après la clôture sont datées dans l'exercice
 * suivant, qui n'existe pas et n'a pas à exister : la lecture ne regarde que les dates.
 *
 * Lancement : dev/test package=financialYear file=ClosingAccrual
 */
class ClosingAccrualTest extends \preaccounting\FecFixtureTest {

	/**
	 * Les quatre régimes sur une facture reçue après la clôture pour une période finie avant : entière
	 * à l'engagement, absente en trésorerie, sans TVA pour qui ne la déduit pas.
	 */
	public function testAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		// Les pièces des régimes précédents restent dans la transaction de la méthode : chaque tour en lit une de plus
		$expected = 0;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$expected) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			$eFinancialYear = $this->getFinancialYear();

			$eInvoicing = $this->createInvoicingIn(120.00, 20.0, [
				'date' => $this->dayAfterEnd(6),
				'periodStartDate' => $this->dayAfterEnd(-30),
				'periodEndDate' => $this->dayAfterEnd(-1),
			]);

			$candidates = $this->getCandidates();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $candidates, $label.' : rien à constater en trésorerie');
				return;
			}

			$expected++;

			$this->assertEquals($expected, count($candidates), $label.' : la facture reçue après la clôture est proposée');

			$candidate = array_values(array_filter($candidates, fn($candidate) => $candidate['id'] === $eInvoicing['id']))[0];
			$vat = $hasVat ? 20.00 : 0.0;

			$this->assertEquals(ClosingAccrualLib::FAMILY_SUPPLIER, $candidate['family'], $label.' : en FNP');
			$this->assertEquals($eInvoicing['id'], $candidate['id'], $label.' : la facture');
			$this->assertEquals($eInvoicing['number'], $candidate['document'], $label.' : sa pièce');
			$this->assertEquals([$eInvoicing['id'], TRUE, TRUE], [$candidate['eInvoicing']['id'], $candidate['eSale']->empty(), $candidate['eCash']->empty()], $label.' : la facture électronique portée, les deux autres pièces vides');
			$this->assertEquals([120.00 - $vat, $vat, 120.00], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], $label.' : la charge vaut le HT pour qui déduit la TVA, le TTC sinon');
			$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => ['amountExcludingVat' => 120.00 - $vat, 'vat' => $vat]], $candidate['accounts'], $label.' : sur le compte de la ligne');
			$this->assertEquals([30, 30], [$candidate['daysInYear'], $candidate['daysTotal']], $label.' : une période entière dans l\'exercice');

			$check = ClosingLib::getChecks($this->getStructureAccounting(), $eFinancialYear, ClosingLib::getChecksData($this->getStructureAccounting(), $eFinancialYear));
			$check = array_values(array_filter($check, fn($check) => $check['key'] === 'accrual'))[0];

			$this->assertEquals(array_column($candidates, 'id'), array_column($check['candidates'], 'id'), $label.' : le point de la clôture porte ce que la lecture a trouvé');
			$this->assertEquals(['total' => 120 * $expected, 'lines' => $expected], ClosingLib::getCheckSignature($check), $label.' : et sa signature suit le TTC');

		});

	}

	/**
	 * Une période à cheval sur la clôture ne charge l'exercice que de sa part en jours, sur chaque
	 * montant et sur le compte ; un avoir vaut en négatif. Puis les bornes, une à une.
	 */
	public function testSupplierInvoicePeriodAndBounds(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		// 31 jours du 16 décembre au 15 janvier, dont 16 dans l'exercice
		$eInvoicing = $this->createInvoicingIn(310.00, 20.0, [
			'date' => $this->dayAfterEnd(6),
			'periodStartDate' => $this->dayAfterEnd(-15),
			'periodEndDate' => $this->dayAfterEnd(15),
		]);

		$candidate = $this->getCandidates()[0];

		$this->assertEquals([16, 31], [$candidate['daysInYear'], $candidate['daysTotal']], '16 jours sur 31');
		$this->assertEquals([round(258.33 * 16 / 31, 2), round(51.67 * 16 / 31, 2)], [$candidate['amountExcludingVat'], $candidate['vat']], 'le HT et la TVA au prorata');
		$this->assertEquals(round($candidate['amountExcludingVat'] + $candidate['vat'], 2), $candidate['amountIncludingVat'], 'le TTC en est la somme');
		$this->assertEquals(['amountExcludingVat' => $candidate['amountExcludingVat'], 'vat' => $candidate['vat']], $candidate['accounts'][\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE)], 'et le compte porte la part');

		// Une période commencée avant l'exercice ne le charge que de ses propres jours
		$eInvoicingBefore = $this->createInvoicingIn(100.00, 0.0, [
			'date' => $this->dayAfterEnd(8),
			'periodStartDate' => $this->dayBeforeStart(9),
			'periodEndDate' => $this->dayAfterEnd(10),
		]);

		$eFinancialYear = $this->getFinancialYear();
		$daysOfYear = (int)round((strtotime($eFinancialYear['endDate']) - strtotime($eFinancialYear['startDate'])) / 86400) + 1;

		$candidates = $this->getCandidates();

		$this->assertEquals([$daysOfYear, $daysOfYear + 19], [$candidates[1]['daysInYear'], $candidates[1]['daysTotal']], 'les jours de l\'exercice sur ceux de la période');
		$this->assertEquals(round(100.00 * $daysOfYear / ($daysOfYear + 19), 2), $candidates[1]['amountExcludingVat'], 'et la part qui va avec');

		// Sortie du décor par la borne déjà connue, pour que la suite ne compte qu'elle
		\invoicing\Invoicing::model()->update($eInvoicingBefore, ['periodStartDate' => NULL]);

		// Un avoir, aux totaux positifs comme la norme l'écrit
		$eInvoicingCredit = $this->createInvoicingIn(60.00, 20.0, [
			'type' => 381,
			'date' => $this->dayAfterEnd(7),
			'periodStartDate' => $this->dayAfterEnd(-10),
			'periodEndDate' => $this->dayAfterEnd(-1),
		]);

		$candidates = $this->getCandidates();

		$this->assertEquals([$eInvoicing['id'], $eInvoicingCredit['id']], array_column($candidates, 'id'), 'deux pièces, dans l\'ordre des dates');
		$this->assertEquals([-50.00, -10.00, -60.00], [$candidates[1]['amountExcludingVat'], $candidates[1]['vat'], $candidates[1]['amountIncludingVat']], 'l\'avoir en négatif');
		$this->assertEquals(-50.00, $candidates[1]['accounts'][\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE)]['amountExcludingVat'], 'jusque sur le compte');

		// Les bornes : datée du dernier jour, la facture est de l'exercice ; une période commencée après ne le charge pas
		\invoicing\Invoicing::model()->update($eInvoicingCredit, ['date' => $this->dayAfterEnd(0)]);
		$this->assertEquals([$eInvoicing['id']], array_column($this->getCandidates(), 'id'), 'datée du dernier jour de l\'exercice, elle y est entrée');

		\invoicing\Invoicing::model()->update($eInvoicingCredit, ['date' => $this->dayAfterEnd(7), 'periodStartDate' => $this->dayAfterEnd(1)]);
		$this->assertEquals([$eInvoicing['id']], array_column($this->getCandidates(), 'id'), 'une période commencée après la clôture ne charge pas l\'exercice');

		\invoicing\Invoicing::model()->update($eInvoicingCredit, ['periodStartDate' => NULL]);
		$this->assertEquals([$eInvoicing['id']], array_column($this->getCandidates(), 'id'), 'sans période, rien ne dit l\'exercice');

		// Une pièce importée dans l'exercice suivant reste une charge de celui-ci
		\invoicing\Invoicing::model()->update($eInvoicing, ['accountingHash' => 'abc']);
		$this->assertEquals([$eInvoicing['id']], array_column($this->getCandidates(), 'id'), 'importée après, elle reste à constater');

		// Arrivée sur une adresse que la structure ne synchronise pas, la facture n'est pas la sienne
		\invoicing\Invoicing::model()->update($eInvoicing, ['visible' => FALSE]);
		$this->assertEquals([], $this->getCandidates(), 'masquée, elle n\'est pas proposée');

	}

	/** Une vente livrée dans l'exercice et facturée après : la vente est la ligne, la facture la pièce. */
	public function testInvoicedSale(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSale = $this->createSaleWithItems([[110.00, 10.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);

		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(7)]);

		$candidates = $this->getCandidates();

		$this->assertEquals(1, count($candidates), 'la vente facturée après la clôture est proposée');

		$candidate = $candidates[0];

		$this->assertEquals([ClosingAccrualLib::FAMILY_CUSTOMER, ClosingAccrualLib::SOURCE_SALE, $eSale['id']], [$candidate['family'], $candidate['source'], $candidate['id']], 'en FAE, par la vente');
		$this->assertEquals([$eInvoice['number'], $this->dayAfterEnd(7), $this->dayAfterEnd(-10)], [$candidate['document'], $candidate['documentDate'], $candidate['deliveredAt']], 'la facture comme pièce, la livraison comme date');
		$this->assertEquals([TRUE, $eSale['id'], TRUE], [$candidate['eInvoicing']->empty(), $candidate['eSale']['id'], $candidate['eCash']->empty()], 'la vente portée, les deux autres pièces vides');
		$this->assertEquals([100.00, 10.00, 110.00], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], 'les montants de la vente');
		$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_SALE) => ['amountExcludingVat' => 100.00, 'vat' => 10.00]], $candidate['accounts'], 'sur le compte de l\'article');

		// Les bornes : une facture datée dans l'exercice y est entrée ; une vente déjà en comptabilité n'est plus à constater
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(0)]);
		$this->assertEquals([], $this->getCandidates(), 'facturée dans l\'exercice, la vente y est entrée par sa facture');

		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(7)]);
		\selling\Sale::model()->update($eSale, ['accountingHash' => 'abc']);
		$this->assertEquals([], $this->getCandidates(), 'une vente qui porte une empreinte est entrée ailleurs');

	}

	/** Une vente livrée dans l'exercice et encaissée au cahier après (D7) : les montants de la ligne du cahier, les comptes de la vente. */
	public function testCashSale(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-3)], withPayment: FALSE);
		$ePayment = $this->createPayment($eSale, 120.00);

		// Une ligne datée après le jour reste en brouillon : validée jusqu'à sa date, comme le cahier le ferait ce jour-là
		$eCash = $this->createCashSelling($eSale, $ePayment, 120.00, 20.0, ['date' => $this->dayAfterEnd(3)]);
		\cash\CashLib::validateUntilDate(\cash\RegisterLib::getById($this->getRegister()['id']), $this->dayAfterEnd(3));

		$candidates = $this->getCandidates();

		$this->assertEquals(1, count($candidates), 'la vente encaissée au cahier après la clôture est proposée');

		$candidate = $candidates[0];

		$this->assertEquals([ClosingAccrualLib::FAMILY_CUSTOMER, ClosingAccrualLib::SOURCE_CASH, $eCash['id']], [$candidate['family'], $candidate['source'], $candidate['id']], 'en FAE, par la ligne du cahier');
		$this->assertEquals([NULL, $this->dayAfterEnd(3), $this->dayAfterEnd(-3)], [$candidate['document'], $candidate['documentDate'], $candidate['deliveredAt']], 'la journée du cahier comme pièce, sans numéro, la livraison comme date');
		$this->assertEquals([TRUE, TRUE, $eCash['id'], $this->getRegister()['id']], [$candidate['eInvoicing']->empty(), $candidate['eSale']->empty(), $candidate['eCash']['id'], $candidate['eCash']['register']['id']], 'la ligne du cahier portée avec son cahier, les deux autres pièces vides');
		$this->assertEquals([100.00, 20.00, 120.00], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], 'les montants de la ligne');
		$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_SALE) => ['amountExcludingVat' => 100.00, 'vat' => 20.00]], $candidate['accounts'], 'sur le compte de l\'article');

		// Les bornes : une ligne datée du dernier jour est de l'exercice ; une vente livrée avant lui n'en est pas
		\cash\Cash::model()->update($eCash, ['date' => $this->dayAfterEnd(0)]);
		$this->assertEquals([], $this->getCandidates(), 'encaissée dans l\'exercice, la vente y est entrée par le cahier');

		\cash\Cash::model()->update($eCash, ['date' => $this->dayAfterEnd(3)]);
		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->dayBeforeStart(1)]);
		$this->assertEquals([], $this->getCandidates(), 'livrée avant l\'exercice, elle n\'en est pas');

	}

	/**
	 * Un marché est une vente au comptant (`preaccounting\FecLib::isSpotSale()`) : livré dans l'exercice et
	 * passé au cahier après, il n'est pas une créance à constater, son produit entre avec sa ligne de caisse.
	 * La vente ordinaire du même état, elle, est proposée : c'est le témoin.
	 */
	public function testCashMarketIsNotProposed(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSaleMarket = $this->createMarket([20.00], $this->dayAfterEnd(-3), $this->getMethod());
		$this->setMarketItemsAccount($eSaleMarket);

		$this->createCashSelling($eSaleMarket, $this->getMarketPaymentGroup($eSaleMarket), 20.00, 5.5, ['date' => $this->dayAfterEnd(3)]);
		\cash\CashLib::validateUntilDate(\cash\RegisterLib::getById($this->getRegister()['id']), $this->dayAfterEnd(3));

		$this->assertEquals($this->dayAfterEnd(-3), \selling\SaleLib::getById($eSaleMarket['id'])['deliveredAt'], 'le marché du décor est livré dans l\'exercice');
		$this->assertEquals([], $this->getCandidates(), 'un marché passé au cahier après la clôture n\'est pas proposé');

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-3)], withPayment: FALSE);
		$eCash = $this->createCashSelling($eSale, $this->createPayment($eSale, 120.00), 120.00, 20.0, ['date' => $this->dayAfterEnd(3)]);
		\cash\CashLib::validateUntilDate(\cash\RegisterLib::getById($this->getRegister()['id']), $this->dayAfterEnd(3));

		$this->assertEquals([$eCash['id']], array_column($this->getCandidates(), 'id'), 'la vente ordinaire du même état l\'est, et elle seule');

	}

	/**
	 * Les fonds qu'un litige Stripe retient s'écrivent au 416 sur une ligne qui nomme la vente contestée, sans
	 * l'encaisser : passée au cahier après la clôture, elle n'est pas une créance à constater. La ligne de vente du
	 * même état est le témoin.
	 */
	public function testCashDisputeIsNotProposed(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-3)], withPayment: FALSE);

		$this->createCash(\cash\Cash::OTHER, \cash\Cash::DEBIT, 120.00, [
			'date' => $this->dayAfterEnd(3),
			'sale' => $eSale,
			'customer' => $eSale['customer'],
			'amountExcludingVat' => 120.00,
			'vat' => 0.0,
			'vatRate' => 0.0,
			'accountNumber' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DOUBTFUL_CLASS,
		]);
		\cash\CashLib::validateUntilDate(\cash\RegisterLib::getById($this->getRegister()['id']), $this->dayAfterEnd(3));

		$this->assertEquals([], $this->getCandidates(), 'les fonds retenus par un litige ne sont pas proposés');

		$eCash = $this->createCashSelling($eSale, $this->createPayment($eSale, 120.00), 120.00, 20.0, ['date' => $this->dayAfterEnd(3)]);
		\cash\CashLib::validateUntilDate(\cash\RegisterLib::getById($this->getRegister()['id']), $this->dayAfterEnd(3));

		$this->assertEquals([$eCash['id']], array_column($this->getCandidates(), 'id'), 'la ligne de vente de la même vente l\'est, et elle seule');

	}

	private function getCandidates(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		return ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear));

	}

	/** Un jour compté depuis le dernier de l'exercice : 0 est ce dernier jour, 1 le premier de l'exercice suivant. */
	private function dayAfterEnd(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['endDate'].' +'.$days.' days'));

	}

	private function dayBeforeStart(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['startDate'].' -'.$days.' days'));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
