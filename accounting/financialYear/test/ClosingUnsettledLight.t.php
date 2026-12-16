<?php
namespace financialYear;

/**
 * Les ventes et les factures encore dues au dernier jour, en trésorerie (`ClosingAccrualLib::getUnsettled()`), se
 * décident sur une première lecture qui ne porte que l'empreinte, le montant et l'identifiant de chaque pièce. Les
 * articles, le client et les ventes d'une facture ne se lisent ensuite que pour les pièces qui restent dues.
 *
 * - chaque cas du critère rend la même ligne qu'avant le découpage : non réglée, réglée avant le dernier jour, en
 *   partie, après le dernier jour par la banque ou hors banque, avoir, trop-perçu, importée au journal, finale dont
 *   l'acompte est réglé ; l'ordre est celui des dates ;
 * - les articles d'une pièce réglée ne sont jamais lus ;
 * - les requêtes ne croissent pas avec le nombre de pièces réglées.
 *
 * Seule la comptabilité complète tenue en trésorerie propose ces lignes : à l'engagement, la pièce est déjà entrée
 * par l'import, et le livre des recettes n'a pas le point.
 *
 * Lancement : dev/test package=financialYear file=ClosingUnsettledLight
 */
class ClosingUnsettledLightTest extends \preaccounting\FecFixtureTest {

	/** Les pièces réglées que le décor ajoute, autant de ventes que de factures. */
	const SETTLED_COUNT = 20;

	/**
	 * Chaque cas du critère, une vente et une facture quand les deux le connaissent, dans les quatre régimes. Les
	 * montants se posent à la main : 120 € TTC à 20 %, soit 100 € HT et 20 € de TVA pour qui la collecte, 120 € sans
	 * TVA sinon ; la part due d'une pièce réglée de 30 € avant le dernier jour en vaut les trois quarts.
	 */
	public function testRowsAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);
			$this->setVatChargeability(\structure\Configuration::DEBIT);

			$documents = $this->createDocuments($hasVat);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $this->getRows($documents), $label.' : le livre des recettes n\'a pas le point');
				return;
			}

			$this->assertEquals([], $this->getRows($documents), $label.' : à l\'engagement, la pièce est entrée par l\'import');

			$this->setAccountingType(FinancialYear::CASH);

			$vat = $hasVat ? 20.00 : 0.0;
			$vatPart = $hasVat ? 15.00 : 0.0;
			$vatCredit = $hasVat ? -10.00 : 0.0;
			$receivable = \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS);

			// Les factures avant les ventes (`getUnsettled()`), chacune dans l'ordre de ses dates et non de sa création
			$this->assertEquals([
				'invoice deposit' => [ClosingAccrualLib::SOURCE_INVOICE, 90.00 - $vatPart, $vatPart, 90.00, ClosingAccrualLib::SETTLEMENT_NONE, FALSE, $receivable],
				'invoice unpaid' => [ClosingAccrualLib::SOURCE_INVOICE, 120.00 - $vat, $vat, 120.00, ClosingAccrualLib::SETTLEMENT_NONE, FALSE, $receivable],
				'sale partial' => [ClosingAccrualLib::SOURCE_SALE, 90.00 - $vatPart, $vatPart, 90.00, ClosingAccrualLib::SETTLEMENT_NONE, FALSE, $receivable],
				'sale after bank' => [ClosingAccrualLib::SOURCE_SALE, 120.00 - $vat, $vat, 120.00, ClosingAccrualLib::SETTLEMENT_BANK, TRUE, $receivable],
				'sale after' => [ClosingAccrualLib::SOURCE_SALE, 120.00 - $vat, $vat, 120.00, ClosingAccrualLib::SETTLEMENT_LATE, FALSE, $receivable],
				'sale credit' => [ClosingAccrualLib::SOURCE_SALE, -60.00 - $vatCredit, $vatCredit, -60.00, ClosingAccrualLib::SETTLEMENT_NONE, FALSE, $receivable],
				'sale unpaid' => [ClosingAccrualLib::SOURCE_SALE, 120.00 - $vat, $vat, 120.00, ClosingAccrualLib::SETTLEMENT_NONE, FALSE, $receivable],
			], $this->getRows($documents), $label.' : les pièces encore dues, leur part, leur règlement et leur ordre ; ni la pièce réglée avant, ni le trop-perçu, ni la pièce importée');

			$rows = $this->getCandidatesOf($documents);

			$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_SALE) => ['amountExcludingVat' => 90.00 - $vatPart, 'vat' => $vatPart]], $rows['sale partial']['accounts'], $label.' : la part due jusque sur le compte de l\'article');
			$this->assertEquals($documents['sale unpaid']['id'], $rows['sale unpaid']['eSale']['id'], $label.' : la vente complète sous la ligne');
			$this->assertEquals([$documents['invoice unpaid']['number'], 1], [$rows['invoice unpaid']['document'], $rows['invoice unpaid']['eInvoice']['cSale']->count()], $label.' : la facture complète sous la ligne, avec sa vente');

			$eSaleInvoiced = $documents['invoice unpaid']['cSale']->first();
			$salesInvoiced = array_filter($this->getCandidates(), fn(array $candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_SALE and $candidate['id'] === $eSaleInvoiced['id']);

			$this->assertEquals([], array_values($salesInvoiced), $label.' : la vente d\'une facture n\'est pas sa propre pièce');

		});

	}

	/**
	 * Les articles se lisent pour les seules pièces encore dues. Le relevé des requêtes (`Database::getStatements()`) ne
	 * garde une requête qu'à sa seconde exécution : la lecture se joue deux fois. La requête des articles nomme la
	 * vente due et la vente de la facture due, ce qui prouve que le relevé sait les trouver, et aucune vente des pièces
	 * réglées.
	 */
	public function testItemsReadForRemainingOnly(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSaleUnpaid = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$eInvoiceUnpaid = $this->createInvoiceDated($this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-12)], withPayment: FALSE), -8);

		$saleIdsSettled = $this->createSettled();

		\Database::setServerTiming(TRUE);

		try {
			$this->getUnsettled();
			$this->getUnsettled();
		} finally {
			\Database::setServerTiming(FALSE);
		}

		$saleIdsRead = $this->getItemSaleIds();

		$this->assertEquals([TRUE, TRUE], [in_array($eSaleUnpaid['id'], $saleIdsRead, TRUE), in_array($eInvoiceUnpaid['cSale']->first()['id'], $saleIdsRead, TRUE)], 'les articles de la vente due et de la facture due sont lus');
		$this->assertEquals([[], []], [array_values(array_intersect($saleIdsSettled['sale'], $saleIdsRead)), array_values(array_intersect($saleIdsSettled['invoice'], $saleIdsRead))], 'aucun article d\'une vente réglée, ni d\'une facture réglée');

	}

	/** Les requêtes de la lecture, avant et après 20 ventes et 20 factures réglées de plus : autant. */
	public function testQueriesDoNotGrowWithSettled(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$this->createInvoiceDated($this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-12)], withPayment: FALSE), -8);

		// Une vente et une facture réglées dès la première mesure : sans aucun règlement, le cadriciel ne lit pas les
		// pièces qu'un règlement nomme, et l'écart mesurerait la forme des données, pas leur nombre
		$this->createSaleWithItems([[12.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)]);
		$this->createInvoiceDated($this->createSaleWithItems([[12.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-12)]), -8);

		// Une première lecture à vide remplit les caches que les deux mesures liraient sinon une fois de moins
		$this->getUnsettled();

		$before = $this->countQueries(fn() => $this->getUnsettled());

		$this->createSettled();

		$this->assertEquals($before, $this->countQueries(fn() => $this->getUnsettled()), 'autant de requêtes avec '.(2 * self::SETTLED_COUNT).' pièces réglées de plus');

	}

	/**
	 * Le décor de chaque cas du critère, une vente ou une facture par nom de cas. Les règlements se datent du jour par
	 * le décor, dans l'exercice ; ceux d'après le dernier jour sont reportés à la main.
	 */
	private function createDocuments(bool $hasVat): array {

		$documents = [];

		$documents['sale unpaid'] = $this->createSale120(-5, $hasVat);

		$documents['sale paid'] = $this->createSale120(-11, $hasVat);
		$this->createPayment($documents['sale paid'], 120.00);

		$documents['sale partial'] = $this->createSale120(-15, $hasVat);
		$this->createPayment($documents['sale partial'], 30.00);

		$documents['sale after bank'] = $this->createSale120(-14, $hasVat);
		$ePaymentAfterBank = $this->createPayment($documents['sale after bank'], 120.00);
		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 120.00, 'Règlement du décor', $this->dayAfterEnd(5));
		// Sans `build()` : le rapprochement d'un règlement à son mouvement ne passe par aucun formulaire de règlement,
		// et le décor ne veut que le lien qui date le règlement après le dernier jour.
		\payment\Payment::model()->update($ePaymentAfterBank, ['paidAt' => $this->dayAfterEnd(5), 'cashflow' => $eCashflow]);

		$documents['sale after'] = $this->createSale120(-13, $hasVat);
		$ePaymentAfter = $this->createPayment($documents['sale after'], 120.00);
		// Sans `build()` : un règlement se date au jour par le décor, et le cas éprouvé est sa date après le dernier jour
		\payment\Payment::model()->update($ePaymentAfter, ['paidAt' => $this->dayAfterEnd(5)]);

		$documents['sale credit'] = $this->createSaleWithItems([[-60.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-9), 'hasVat' => $hasVat], withPayment: FALSE);

		$documents['sale overpaid'] = $this->createSale120(-8, $hasVat);
		$this->createPayment($documents['sale overpaid'], 150.00);

		$documents['sale imported'] = $this->createSale120(-7, $hasVat);
		$this->setImported($documents['sale imported']);

		// La facture la plus tardive se crée la première : seul le tri par date la range après l'autre
		$documents['invoice unpaid'] = $this->createInvoiceDated($this->createSale120(-20, $hasVat), -3);

		$documents['invoice paid'] = $this->createInvoiceDated($this->createSale120(-20, $hasVat, withPayment: TRUE), -7);

		$eSaleDeposit = $this->createSale120(-20, $hasVat);
		$eInvoiceDeposit = $this->setInvoiceGenerated($this->createInvoiceDeposit($eSaleDeposit, $this->createPayment($eSaleDeposit, 30.00)));
		// Sans `build()` : l'acompte se date au jour de sa création, et le décor le veut avant le dernier jour
		\selling\Invoice::model()->update($eInvoiceDeposit, ['date' => $this->dayAfterEnd(-19)]);
		$documents['invoice deposit'] = $this->createInvoiceDated($eSaleDeposit, -4);

		return $documents;

	}

	private function createSale120(int $deliveredAt, bool $hasVat, bool $withPayment = FALSE): \selling\Sale {
		return $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd($deliveredAt), 'hasVat' => $hasVat], withPayment: $withPayment);
	}

	/** La facture finale de la vente, datée par rapport au dernier jour de l'exercice, relue avec sa vente. */
	private function createInvoiceDated(\selling\Sale $eSale, int $date): \selling\Invoice {

		$eInvoice = $this->createInvoice($eSale);

		// Sans `build()` : une facture se date au jour de sa création, ce qu'aucun formulaire ne laisse changer
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd($date)]);

		$eInvoice = \selling\InvoiceLib::getById($eInvoice['id']);
		$eInvoice['cSale'] = new \Collection([$eSale]);

		return $eInvoice;

	}

	/**
	 * La vente importée au journal dans l'exercice : son empreinte, et une ligne du journal qui la porte. L'écriture
	 * se pose sans l'import, qui n'est pas le geste éprouvé : `filterNotImported()` ne lit que l'empreinte et la date.
	 */
	private function setImported(\selling\Sale $eSale): void {

		$eFinancialYear = $this->getFinancialYear();
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		// Sans `build()` : l'empreinte n'est posée que par l'import
		\selling\Sale::model()->update($eSale, ['accountingHash' => $hash]);

		\journal\OperationLib::createCollection(new \Collection([new \journal\Operation([
			'financialYear' => $eFinancialYear,
			'hash' => $hash,
			'accountNumber' => self::ACCOUNT_SALE,
			'accountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_SALE),
			'thirdParty' => $this->getThirdParty(),
			'date' => $this->dayAfterEnd(-7),
			'paymentDate' => NULL,
			'description' => 'Vente importée du décor',
			'document' => 'IMP-'.uniqid(),
			'amount' => 120.00,
			'type' => \journal\Operation::CREDIT,
			'vatRate' => 0.0,
		])]));

	}

	/**
	 * Autant de ventes que de factures réglées avant le dernier jour, chacune avec son article.
	 *
	 * @return array{sale: list<int>, invoice: list<int>} Les ventes de chacune
	 */
	private function createSettled(): array {

		$saleIds = ['sale' => [], 'invoice' => []];

		foreach(range(1, self::SETTLED_COUNT) as $position) {

			$saleIds['sale'][] = $this->createSaleWithItems([[12.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)])['id'];

			$eSale = $this->createSaleWithItems([[12.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-12)]);
			$this->createInvoiceDated($eSale, -8);
			$saleIds['invoice'][] = $eSale['id'];

		}

		return $saleIds;

	}

	/** Les ventes que nomment les requêtes des articles relevées. */
	private function getItemSaleIds(): array {

		$saleIds = [];

		foreach(\Database::getStatements() as $statement) {

			if(str_contains($statement['statement'], 'sellingItem') === FALSE) {
				continue;
			}

			preg_match_all('/sale`? IN \(([0-9, ]+)\)/i', $statement['statement'], $matches);

			foreach($matches[1] as $list) {
				$saleIds = array_merge($saleIds, array_map(intval(...), explode(',', $list)));
			}

		}

		return array_values(array_unique($saleIds));

	}

	/**
	 * Les lignes des pièces du décor, par leur nom, dans l'ordre où la clôture les propose : source, HT, TVA, TTC,
	 * règlement, cochée, compte du client.
	 */
	private function getRows(array $documents): array {

		return array_map(fn(array $candidate) => [
			$candidate['source'], $candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat'],
			$candidate['settlement'], $candidate['isChecked'], $candidate['counterpartLabel'],
		], $this->getCandidatesOf($documents));

	}

	/** Les candidates des pièces du décor, par leur nom, dans l'ordre où la clôture les propose. */
	private function getCandidatesOf(array $documents): array {

		$names = [];

		foreach($documents as $name => $eDocument) {
			$source = ($eDocument instanceof \selling\Invoice) ? ClosingAccrualLib::SOURCE_INVOICE : ClosingAccrualLib::SOURCE_SALE;
			$names[$source.' '.$eDocument['id']] = $name;
		}

		$candidates = [];

		foreach($this->getCandidates() as $candidate) {

			$name = $names[$candidate['source'].' '.$candidate['id']] ?? NULL;

			if($name !== NULL) {
				$candidates[$name] = $candidate;
			}

		}

		return $candidates;

	}

	private function getCandidates(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		return ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear));

	}

	private function getUnsettled(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		return ClosingAccrualLib::getUnsettled($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear), $eFinancialYear['startDate']);

	}

	private function requireCashAccounting(): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		return TRUE;

	}

	/** Un jour compté depuis le dernier de l'exercice : 0 est ce dernier jour, 1 le premier de l'exercice suivant. */
	private function dayAfterEnd(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['endDate'].' +'.$days.' days'));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans `build()` : le décor bascule l'assujettissement pour chaque régime de la boucle, sans la date d'effet que
		// le formulaire de configuration exigerait et que le cas n'éprouve pas.
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
