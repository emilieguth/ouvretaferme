<?php
namespace financialYear;

/**
 * La trace des pièces que la clôture constate au point des FNP et FAE (AccrualLib), posée par
 * ClosingAccrualLib::writeEntry() avec le groupe d'écritures et lue par lot de pièces.
 *
 * Le décor est celui de ClosingAccrualCash : l'exercice du jour, tenu en trésorerie, et les pièces
 * que chaque cas pose. Seules ces pièces sont cochées, par leur clé, pour que le groupe ne porte rien
 * de la structure de référence.
 *
 * Lancement : dev/test package=financialYear file=ClosingAccrualTrace
 */
class ClosingAccrualTraceTest extends \preaccounting\FecFixtureTest {

	/**
	 * Une vente réglée pour un quart avant la clôture et une facture reçue en avoir : la vente est
	 * tracée pour son reste, 90 € TTC sur 120 €, soit 75 € HT et 15 € de TVA à 20 %, l'avoir en
	 * négatif, 60 € TTC soit -50 € HT et -10 € de TVA. Réécrire le groupe sans la vente retire sa
	 * trace, tout décocher retire les deux.
	 */
	public function testWriteAndReplace(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$this->createPayment($eSale, 30.00);

		$eInvoicing = $this->createInvoicingIn(60.00, 20.0, [
			'type' => 381,
			'date' => $this->dayAfterEnd(-5),
		]);

		$keySale = ClosingAccrualLib::FAMILY_CUSTOMER.'-'.ClosingAccrualLib::SOURCE_SALE.'-'.$eSale['id'];
		$keyInvoicing = ClosingAccrualLib::FAMILY_SUPPLIER.'-'.ClosingAccrualLib::SOURCE_INVOICING.'-'.$eInvoicing['id'];

		$this->write([$keySale, $keyInvoicing]);

		$cAccrualSale = AccrualLib::getBySale([$eSale['id']]);
		$cAccrualInvoicing = AccrualLib::getByInvoicing([$eInvoicing['id']]);

		$this->assertEquals([[Accrual::CUSTOMER, 75.00, 15.00]], $this->summarize($cAccrualSale, $eSale['id']), 'la vente tracée pour la part encore due');
		$this->assertEquals([[Accrual::SUPPLIER, -50.00, -10.00]], $this->summarize($cAccrualInvoicing, $eInvoicing['id']), 'l\'avoir tracé en négatif');
		$this->assertEquals($this->getFinancialYear()['id'], $cAccrualSale[$eSale['id']]->first()['financialYear']['id'], 'sur l\'exercice clos');

		$this->write([$keyInvoicing]);

		$this->assertEquals([0, 1], [AccrualLib::getBySale([$eSale['id']])->count(), AccrualLib::getByInvoicing([$eInvoicing['id']])->count()], 'le groupe réécrit sans la vente retire sa trace');

		$this->write([]);

		$this->assertEquals([0, 0], [AccrualLib::getBySale([$eSale['id']])->count(), AccrualLib::getByInvoicing([$eInvoicing['id']])->count()], 'tout décoché, le groupe et les traces partent');

	}

	/**
	 * Une pièce sans compte n'entre pas dans le groupe, donc pas dans la trace, même cochée par un
	 * appelant qui contournerait applySelection().
	 */
	public function testAccountMissingNotTraced(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[100.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$eSaleMissing = $this->createSaleWithItems([[66.24, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);

		// Sans `build()` : l'article sans compte est celui d'une vente saisie sans produit, que le
		// formulaire de vente ne laisse pas choisir.
		\selling\Item::model()->whereSale($eSaleMissing)->update(['accountNumber' => NULL]);

		$candidates = $this->select([ClosingAccrualLib::FAMILY_CUSTOMER.'-'.ClosingAccrualLib::SOURCE_SALE.'-'.$eSale['id']]);

		$missing = array_keys(array_filter($candidates, fn($candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_SALE and $candidate['id'] === $eSaleMissing['id']));

		if($this->assertDecorPresent(count($missing) === 1, 'la vente sans compte est proposée') === FALSE) {
			return;
		}

		$this->assertEquals(TRUE, $candidates[$missing[0]]['isAccountMissing'], 'la vente proposée est bien sans compte');

		$candidates[$missing[0]]['isChecked'] = TRUE;

		$this->writeCandidates($candidates);

		$this->assertEquals([1, 0], [AccrualLib::getBySale([$eSale['id']])->count(), AccrualLib::getBySale([$eSaleMissing['id']])->count()], 'la vente sans compte n\'est pas tracée');

	}

	/**
	 * Une vente passée au cahier après la clôture, sur deux lignes, une par taux (branche engagement,
	 * source `cash`) : chaque ligne est une candidate, et toutes deux tracent la vente, qui se relit
	 * avec ses deux traces. Les deux lignes sont posées à la main, sur la forme que getCashSales() rend :
	 * monter un cahier de caisse à l'engagement ne prouverait rien de plus sur la trace. Une autre vente,
	 * réelle et cochée, donne au groupe ses écritures, sans quoi rien ne s'écrit.
	 */
	public function testCashLinesTraceTheirSale(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[110.00, 10.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$eSaleGroup = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);

		$candidates = array_values(array_filter(
			$this->select([ClosingAccrualLib::FAMILY_CUSTOMER.'-'.ClosingAccrualLib::SOURCE_SALE.'-'.$eSaleGroup['id']]),
			fn($candidate) => ($candidate['source'] === ClosingAccrualLib::SOURCE_SALE and $candidate['id'] === $eSale['id']) === FALSE
		));

		foreach([[100.00, 10.00], [50.00, 2.75]] as $position => [$amountExcludingVat, $vat]) {

			$candidates[] = [
				'family' => ClosingAccrualLib::FAMILY_CUSTOMER,
				'source' => ClosingAccrualLib::SOURCE_CASH,
				'id' => 900000 + $position,
				'eCash' => new \cash\Cash(['sale' => $eSale]),
				'amountExcludingVat' => $amountExcludingVat,
				'vat' => $vat,
				'isChecked' => TRUE,
				'isAccountMissing' => FALSE,
			];

		}

		$this->writeCandidates($candidates);

		$cAccrual = AccrualLib::getBySale([$eSale['id']]);

		$this->assertEquals([[Accrual::CUSTOMER, 100.00, 10.00], [Accrual::CUSTOMER, 50.00, 2.75]], $this->summarize($cAccrual, $eSale['id']), 'les deux lignes de cahier, relues ensemble sur leur vente');
		$this->assertEquals(0, AccrualLib::getBySale([])->count(), 'un lot vide ne lit rien');

	}

	/**
	 * Une vente vit dans la base commune, où son id n'est unique que borné par la structure : la trace
	 * refuse celle d'une autre structure et accepte la sienne. La vente étrangère est empruntée à la dev,
	 * la monter demanderait une seconde structure entière pour une seule lecture.
	 */
	public function testSaleOfAnotherStructureRefused(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSaleOther = \selling\Sale::model()
			->select('id')
			->whereStructure('!=', $this->eStructure)
			->get();

		if($this->assertDecorPresent($eSaleOther->notEmpty(), 'une vente d\'une autre structure') === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);

		$this->assertEquals([FALSE, TRUE], [$this->isBuilt($eSaleOther), $this->isBuilt($eSale)], 'seule la vente de la structure se trace');

	}

	private function isBuilt(\selling\Sale $eSale): bool {

		$fw = new \FailWatch();

		new Accrual()->build(AccrualLib::getPropertiesCreate(), [
			'financialYear' => $this->getFinancialYear()['id'],
			'type' => Accrual::CUSTOMER,
			'sale' => $eSale['id'],
			'amountExcludingVat' => 100.00,
			'vat' => 20.00,
		]);

		return $fw->ok();

	}

	/** Les traces d'une pièce, type et montants, dans l'ordre de leur écriture. */
	private function summarize(\Collection $cAccrual, int $documentId): array {

		if($cAccrual->offsetExists($documentId) === FALSE) {
			return [];
		}

		$summary = [];

		foreach($cAccrual[$documentId] as $eAccrual) {
			$summary[] = [$eAccrual['type'], (float)$eAccrual['amountExcludingVat'], (float)$eAccrual['vat']];
		}

		return $summary;

	}

	/** Les candidates de l'exercice, cochées par les seules clés données, comme la page les reçoit. */
	private function select(array $keys): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		return ClosingAccrualLib::applySelection(ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear)), $keys);

	}

	private function write(array $keys): void {

		$this->writeCandidates($this->select($keys));

	}

	/** Le geste de la page : le groupe des candidates retenues, écrit par writeEntry(). */
	private function writeCandidates(array $candidates): void {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		$checkable = array_values(array_filter($candidates, fn($candidate) => $candidate['source'] !== ClosingAccrualLib::SOURCE_CASH));
		$entry = ClosingAccrualLib::getEntryData($checkable, [], new \Collection(), $cAccount, $eFinancialYear)['entry'];

		ClosingAccrualLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL),
			$candidates,
			$entry,
			'Constatation du décor'
		);

	}

	private function requireCashAccounting(): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat();
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		return TRUE;

	}

	/** Assujettie, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(): void {

		// Sans `build()` : le décor pose l'assujettissement sans la date d'effet que le formulaire de
		// configuration exigerait et que le cas n'éprouve pas.
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => TRUE]);

		\structure\Structure::getConnected()->conf()['hasVat'] = TRUE;

	}

	/** Un jour compté depuis le dernier de l'exercice : 0 est ce dernier jour, 1 le premier de l'exercice suivant. */
	private function dayAfterEnd(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['endDate'].' +'.$days.' days'));

	}

}
?>
