<?php
namespace financialYear;

/**
 * Les charges et produits constatés d'avance que la clôture propose (bout 41) :
 * ClosingDeferralLib::getCandidates() sur le décor FEC, puis les lignes d'écriture qu'elles
 * donnent, et le report qui se propose de nouveau à la clôture suivante.
 *
 * L'exercice du décor est celui du jour ; les dates d'après la clôture tombent dans l'exercice
 * suivant, qui n'existe pas et n'a pas à exister : la lecture ne regarde que les dates. Le report
 * qui déborde demande deux exercices qui se suivent : ils se créent en 1930 et 1931, et partent avec
 * le test.
 *
 * Lancement : dev/test package=financialYear file=ClosingDeferral
 */
class ClosingDeferralTest extends \preaccounting\FecFixtureTest {

	const LEGAL_CATEGORY_GAEC = \structure\StructureSetting::CATEGORIE_GAEC;

	/**
	 * Les quatre régimes sur une facture reçue dans l'exercice pour une période qui finit après :
	 * la part des jours d'après à l'engagement, rien en trésorerie, le TTC en charge pour qui ne
	 * déduit pas la TVA.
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

			// 30 jours, dont 20 après la clôture
			$eInvoicing = $this->createInvoicingIn(120.00, 20.0, [
				'date' => $this->dayAfterEnd(-10),
				'periodStartDate' => $this->dayAfterEnd(-9),
				'periodEndDate' => $this->dayAfterEnd(20),
			]);

			$candidates = $this->getCandidates();

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $candidates, $label.' : rien à reporter en trésorerie');
				return;
			}

			$expected++;

			$this->assertEquals($expected, count($candidates), $label.' : la facture à cheval est proposée');

			$candidate = array_values(array_filter($candidates, fn($candidate) => $candidate['id'] === $eInvoicing['id']))[0];
			$amountTotal = $hasVat ? 100.00 : 120.00;
			$amountDeferred = round($amountTotal * 20 / 30, 2);

			$this->assertEquals([ClosingDeferralLib::FAMILY_CHARGE, ClosingDeferralLib::SOURCE_INVOICING, 'cca-invoicing-'.$eInvoicing['id']], [$candidate['family'], $candidate['source'], $candidate['key']], $label.' : en CCA, par la facture');
			$this->assertEquals([$eInvoicing['number'], $eInvoicing['date']], [$candidate['document'], $candidate['documentDate']], $label.' : sa pièce et sa date');
			$this->assertEquals([$eInvoicing['id'], TRUE, TRUE], [$candidate['eInvoicing']['id'], $candidate['eSale']->empty(), $candidate['eDeferral']->empty()], $label.' : la facture électronique portée, les deux autres sources vides');
			$this->assertEquals([20, 30], [$candidate['daysDeferred'], $candidate['daysTotal']], $label.' : 20 jours sur 30 après la clôture');
			$this->assertEquals([$amountTotal, $amountDeferred], [$candidate['amountTotal'], $candidate['amountExcludingVat']], $label.' : la charge vaut le HT pour qui déduit la TVA, le TTC sinon, et la part suit les jours');
			$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => $amountDeferred], $candidate['accounts'], $label.' : sur le compte de la ligne');
			$this->assertEquals([TRUE, FALSE], [$candidate['isChecked'], $candidate['isNew']], $label.' : cochée, pas neuve');

		});

	}

	/** Les bornes d'une facture reçue, une à une, puis une période entière après la clôture et un avoir. */
	public function testSupplierInvoiceBounds(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, [
			'date' => $this->dayAfterEnd(0),
			'periodStartDate' => $this->dayAfterEnd(-4),
			'periodEndDate' => $this->dayAfterEnd(5),
		]);

		$this->assertEquals([$eInvoicing['id']], array_column($this->getCandidates(), 'id'), 'datée du dernier jour, la facture est de l\'exercice, 5 jours sur 10 à reporter');
		$this->assertEquals([5, 10, 50.00], [$this->getCandidates()[0]['daysDeferred'], $this->getCandidates()[0]['daysTotal'], $this->getCandidates()[0]['amountExcludingVat']], 'la moitié');

		\invoicing\Invoicing::model()->update($eInvoicing, ['date' => $this->dayAfterEnd(1)]);
		$this->assertEquals([], $this->getCandidates(), 'datée après la clôture, elle n\'est pas entrée dans l\'exercice');

		\invoicing\Invoicing::model()->update($eInvoicing, ['date' => $this->dayBeforeStart(1)]);
		$this->assertEquals([], $this->getCandidates(), 'datée avant l\'exercice, sa part est affaire de la clôture précédente');

		\invoicing\Invoicing::model()->update($eInvoicing, ['date' => $this->dayAfterEnd(-2), 'periodEndDate' => $this->dayAfterEnd(0)]);
		$this->assertEquals([], $this->getCandidates(), 'une période finie avec l\'exercice n\'a rien à reporter');

		\invoicing\Invoicing::model()->update($eInvoicing, ['periodEndDate' => $this->dayAfterEnd(5), 'periodStartDate' => NULL]);
		$this->assertEquals([], $this->getCandidates(), 'sans début de période, rien ne dit la part');

		// Une période commencée après la clôture est entière à reporter
		\invoicing\Invoicing::model()->update($eInvoicing, ['periodStartDate' => $this->dayAfterEnd(3), 'periodEndDate' => $this->dayAfterEnd(12)]);
		$candidate = $this->getCandidates()[0];
		$this->assertEquals([10, 10, 100.00, 100.00], [$candidate['daysDeferred'], $candidate['daysTotal'], $candidate['amountTotal'], $candidate['amountExcludingVat']], 'la période entière après la clôture reporte tout le HT');

		// Une pièce importée reste une charge de l'exercice
		\invoicing\Invoicing::model()->update($eInvoicing, ['accountingHash' => 'abc']);
		$this->assertEquals([$eInvoicing['id']], array_column($this->getCandidates(), 'id'), 'importée, elle reste à reporter');

		// Un avoir, aux totaux positifs comme la norme l'écrit, vaut en négatif
		$eInvoicingCredit = $this->createInvoicingIn(60.00, 20.0, [
			'type' => 381,
			'date' => $this->dayAfterEnd(-1),
			'periodStartDate' => $this->dayAfterEnd(-1),
			'periodEndDate' => $this->dayAfterEnd(3),
		]);

		$candidates = $this->getCandidates();

		$this->assertEquals([$eInvoicing['id'], $eInvoicingCredit['id']], array_column($candidates, 'id'), 'deux pièces, dans l\'ordre des dates');
		$this->assertEquals([-50.00, -30.00, [\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => -30.00]], [$candidates[1]['amountTotal'], $candidates[1]['amountExcludingVat'], $candidates[1]['accounts']], 'l\'avoir en négatif, 3 jours sur 5, jusque sur le compte');

		// Arrivé sur une adresse que la structure ne synchronise pas, l'avoir n'est pas le sien
		\invoicing\Invoicing::model()->update($eInvoicingCredit, ['visible' => FALSE]);
		$this->assertEquals([$eInvoicing['id']], array_column($this->getCandidates(), 'id'), 'masqué, l\'avoir n\'est pas proposé');

	}

	/** Une vente facturée dans l'exercice et livrée après : le produit entier, la vente comme ligne et la facture comme pièce. */
	public function testInvoicedSale(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);
		$this->setHasVat(TRUE);

		$eSale = $this->createSaleWithItems([[110.00, 10.0]], ['deliveredAt' => $this->dayAfterEnd(10)], withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);

		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(-5)]);

		$candidates = $this->getCandidates();

		$this->assertEquals(1, count($candidates), 'la vente facturée avant la clôture et livrée après est proposée');

		$candidate = $candidates[0];

		$this->assertEquals([ClosingDeferralLib::FAMILY_PRODUCT, ClosingDeferralLib::SOURCE_SALE, $eSale['id']], [$candidate['family'], $candidate['source'], $candidate['id']], 'en PCA, par la vente');
		$this->assertEquals([$eInvoice['number'], $this->dayAfterEnd(-5), $this->dayAfterEnd(10)], [$candidate['document'], $candidate['documentDate'], $candidate['deliveredAt']], 'la facture comme pièce, la livraison comme date');
		$this->assertEquals([TRUE, $eSale['id'], TRUE], [$candidate['eInvoicing']->empty(), $candidate['eSale']['id'], $candidate['eDeferral']->empty()], 'la vente portée, les deux autres sources vides');
		$this->assertEquals([100.00, 100.00, NULL, NULL], [$candidate['amountTotal'], $candidate['amountExcludingVat'], $candidate['daysDeferred'], $candidate['daysTotal']], 'le HT entier, sans prorata');
		$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_SALE) => 100.00], $candidate['accounts'], 'sur le compte de l\'article');

		// Les bornes : livrée le dernier jour, la vente est acquise ; facturée après, elle n'est pas entrée
		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->dayAfterEnd(0)]);
		$this->assertEquals([], $this->getCandidates(), 'livrée dans l\'exercice, le produit est acquis');

		\selling\Sale::model()->update($eSale, ['deliveredAt' => $this->dayAfterEnd(10)]);
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(1)]);
		$this->assertEquals([], $this->getCandidates(), 'facturée après la clôture, elle n\'est pas entrée dans l\'exercice');

		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(-5), 'status' => \selling\Invoice::CANCELED]);
		$this->assertEquals([], $this->getCandidates(), 'une facture annulée n\'a rien fait entrer');

		\selling\Invoice::model()->update($eInvoice, ['status' => \selling\Invoice::CONFIRMED]);
		\selling\Sale::model()->update($eSale, ['accountingHash' => 'abc']);
		$this->assertEquals([$eSale['id']], array_column($this->getCandidates(), 'id'), 'importée, la vente reste à reporter : le produit est entré par sa facture');

	}

	/**
	 * Les lignes d'écriture : 486 au débit et la charge au crédit pour une CCA, le produit au débit et
	 * 487 au crédit pour une PCA, un avoir du côté opposé, une candidate sans compte écartée, une
	 * ligne à zéro jamais proposée.
	 */
	public function testEntryLines(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();
		$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

		$purchase = \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE);
		$sale = \account\AccountLabelLib::pad(self::ACCOUNT_SALE);
		$prepaid = \account\AccountLabelLib::pad(\account\AccountSetting::PREPAID_EXPENSE_CLASS);
		$accrued = \account\AccountLabelLib::pad(\account\AccountSetting::ACCRUED_EXPENSE_CLASS);

		$lines = ClosingDeferralLib::getEntryLines([
			$this->candidate(ClosingDeferralLib::FAMILY_CHARGE, 'F-0001', 60.00, [$purchase => 40.00, '60600000' => 20.00]),
			$this->candidate(ClosingDeferralLib::FAMILY_PRODUCT, 'FA-0002', 100.00, [$sale => 100.00], deliveredAt: $this->dayAfterEnd(3)),
			$this->candidate(ClosingDeferralLib::FAMILY_CHARGE, 'AV-0003', -30.00, [$purchase => -30.00]),
			$this->candidate(ClosingDeferralLib::FAMILY_CHARGE, 'F-0004', 10.00, ['' => 10.00]),
			$this->candidate(ClosingDeferralLib::FAMILY_CHARGE, 'F-0005', 0.00, [$purchase => 0.00]),
		], $cAccount, $eFinancialYear);

		$this->assertEquals([
			[$prepaid, \journal\Operation::DEBIT, 60.00],
			[$purchase, \journal\Operation::CREDIT, 40.00],
			['60600000', \journal\Operation::CREDIT, 20.00],
			[$sale, \journal\Operation::DEBIT, 100.00],
			[$accrued, \journal\Operation::CREDIT, 100.00],
			[$prepaid, \journal\Operation::CREDIT, 30.00],
			[$purchase, \journal\Operation::DEBIT, 30.00],
		], array_map(fn($line) => [$line['accountLabel'], $line['type'], $line['amount']], $lines), 'sept lignes : la CCA sur deux comptes, la PCA, l\'avoir renversé ; la candidate sans compte et celle à zéro écartées');

		$this->assertEquals('CCA F-0001, part après '.FinancialYearUi::getYear($eFinancialYear), $lines[0]['description'], 'le libellé d\'une CCA');
		$this->assertEquals('PCA FA-0002, livraison le '.\util\DateUi::numeric($this->dayAfterEnd(3), \util\DateUi::DATE), $lines[3]['description'], 'celui d\'une PCA sur une vente');
		$this->assertEquals(['F-0001', 'Coopérative du décor'], [$lines[0]['document'], $lines[0]['name']], 'la pièce et le tiers sur la ligne');
		$this->assertEquals(\account\AccountSetting::PREPAID_EXPENSE_CLASS, $lines[0]['eAccount']['class'], 'le compte 486 trouvé dans le plan');

	}

	/**
	 * Un report de la clôture précédente qui déborde encore : les lignes passées en 1930 pour une
	 * période qui court jusqu'en 1932, le report posé sur la ligne de charge, et la clôture de 1931
	 * qui propose la part de 1932.
	 */
	public function testRemainder(): void {

		$eUser = \user\User::model()
			->select(['id'])
			->whereId(\structure\Member::model()->select('user')->whereStructure($this->eStructure)->getValue('user'))
			->get();

		\user\ConnectionLib::setOnline($eUser);

		$cFinancialYear = new \Collection();

		foreach([1930, 1931] as $year) {

			$eFinancialYear = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $year.'-01-01',
				'endDate' => $year.'-12-31',
				'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
				'accountingMode' => FinancialYear::ACCOUNTING,
				'accountingType' => FinancialYear::ACCRUAL,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => self::LEGAL_CATEGORY_GAEC,
			], origin: 'onboarding');

			$cFinancialYear[$year] = FinancialYear::model()->select(FinancialYear::getSelection())->whereId($eFinancialYear['id'])->get();

		}

		$eStructure = $this->getStructureAccounting();
		$cAccount = \account\AccountLib::deferred($eStructure, $cFinancialYear[1930]);
		$purchase = \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE);

		// 731 jours du 1er juillet 1930 au 30 juin 1932, dont 547 après 1930 : 546 € reportés pour 408,57 €
		$candidate = $this->candidate(ClosingDeferralLib::FAMILY_CHARGE, 'F-1930-0007', 408.57, [$purchase => 408.57], amountTotal: 546.00, periodStartDate: '1930-07-01', periodEndDate: '1932-06-30', daysDeferred: 547, daysTotal: 731);

		$lines = ClosingDeferralLib::getEntryLines([$candidate], $cAccount, $cFinancialYear[1930]);

		$eJournalCode = \journal\JournalCodeLib::askReversable();
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ACCRUAL);

		$cOperation = ReconciliationLib::getOperations($cFinancialYear[1930], $lines, 'Clôture 1930', $hash, $eJournalCode);

		foreach($cOperation as $eOperation) {
			\journal\OperationLib::create($eOperation);
		}

		$eOperationCharge = \journal\Operation::model()
			->select(\journal\Operation::getSelection())
			->whereHash($hash)
			->whereAccountLabel($purchase)
			->get();

		$this->assertEquals([\journal\Operation::CREDIT, 408.57], [$eOperationCharge['type'], $eOperationCharge['amount']], 'la ligne de charge du groupe passé en 1930');

		// La mémoire du report telle que le point l'écrit : la période réelle de la pièce, la part reportée
		$eDeferral = new \journal\Deferral([
			'type' => \journal\Deferral::CHARGE,
			'operation' => $eOperationCharge,
			'startDate' => '1930-07-01',
			'endDate' => '1932-06-30',
			'amount' => 408.57,
			'financialYear' => $cFinancialYear[1930],
			'status' => \journal\Deferral::RECORDED,
		]);

		\journal\DeferralLib::create($eDeferral);

		$candidates = ClosingDeferralLib::getCandidates($eStructure, $cFinancialYear[1931], \account\AccountLib::deferred($eStructure, $cFinancialYear[1931]));

		$this->assertEquals(1, count($candidates), 'la clôture de 1931 propose le report');

		$remainder = $candidates[0];

		$this->assertEquals([ClosingDeferralLib::FAMILY_CHARGE, ClosingDeferralLib::SOURCE_DEFERRAL, $eDeferral['id']], [$remainder['family'], $remainder['source'], $remainder['id']], 'en CCA, par le report');
		$this->assertEquals([TRUE, TRUE, $eDeferral['id'], $eOperationCharge['id']], [$remainder['eInvoicing']->empty(), $remainder['eSale']->empty(), $remainder['eDeferral']['id'], $remainder['eDeferral']['operation']['id']], 'le report porté avec sa ligne, les deux autres sources vides');
		$this->assertEquals(['F-1930-0007', '1930-12-31', \thirdParty\ThirdPartyLib::getById($this->getThirdParty()['id'], ['id', 'name'])['name']], [$remainder['document'], $remainder['documentDate'], $remainder['name']], 'la pièce, la date et le tiers de la ligne passée, relu du tiers et non du nom affiché');
		$this->assertEquals([182, 547, 408.57, round(408.57 * 182 / 547, 2)], [$remainder['daysDeferred'], $remainder['daysTotal'], $remainder['amountTotal'], $remainder['amountExcludingVat']], '182 jours de 1932 sur les 547 que la part couvre depuis le premier jour de 1931');
		$this->assertEquals([$purchase => round(408.57 * 182 / 547, 2)], $remainder['accounts'], 'sur le compte de la ligne');

		// Les bornes : un report fini avec l'exercice n'a rien à reporter ; celui d'un autre exercice ne compte pas
		\journal\Deferral::model()->update($eDeferral, ['endDate' => '1931-12-31']);
		$this->assertEquals([], ClosingDeferralLib::getCandidates($eStructure, $cFinancialYear[1931], $cAccount), 'fini avec 1931, rien à reporter');

		\journal\Deferral::model()->update($eDeferral, ['endDate' => '1932-06-30', 'financialYear' => $cFinancialYear[1931]]);
		$this->assertEquals([], ClosingDeferralLib::getCandidates($eStructure, $cFinancialYear[1931], $cAccount), 'un report de 1931 ne se propose qu\'à la clôture de 1932');

		\journal\Deferral::model()->whereId($eDeferral['id'])->delete();
		\journal\Operation::model()->whereFinancialYear('IN', [$cFinancialYear[1930], $cFinancialYear[1931]])->delete();
		FinancialYear::model()->whereId('IN', [$cFinancialYear[1930], $cFinancialYear[1931]])->delete();

	}

	private function candidate(string $family, string $document, float $amountExcludingVat, array $accounts, ?string $deliveredAt = NULL, ?float $amountTotal = NULL, ?string $periodStartDate = NULL, ?string $periodEndDate = NULL, ?int $daysDeferred = NULL, ?int $daysTotal = NULL): array {

		$candidate = [
			'family' => $family,
			'source' => ($deliveredAt === NULL) ? ClosingDeferralLib::SOURCE_INVOICING : ClosingDeferralLib::SOURCE_SALE,
			'id' => 1,
			'eInvoicing' => ($deliveredAt === NULL) ? new \invoicing\Invoicing(['seller' => $this->getThirdParty()]) : new \invoicing\Invoicing(),
			'eSale' => ($deliveredAt === NULL) ? new \selling\Sale() : new \selling\Sale(['customer' => new \selling\Customer(['thirdParty' => $this->getThirdParty()])]),
			'eDeferral' => new \journal\Deferral(),
			'eOperation' => new \journal\Operation(),
			'name' => 'Coopérative du décor',
			'document' => $document,
			'documentDate' => $this->dayAfterEnd(-3),
			'deliveredAt' => $deliveredAt,
			'periodStartDate' => $periodStartDate,
			'periodEndDate' => $periodEndDate,
			'daysDeferred' => $daysDeferred,
			'daysTotal' => $daysTotal,
			'periods' => NULL,
			'amountTotal' => $amountTotal ?? $amountExcludingVat,
			'amountExcludingVat' => $amountExcludingVat,
			'accounts' => $accounts,
			'isChecked' => TRUE,
			'isNew' => FALSE,
		];

		$candidate['key'] = ClosingDeferralLib::getKey($candidate);

		return $candidate;

	}

	private function getCandidates(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		return ClosingDeferralLib::getCandidates($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear));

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
