<?php
namespace journal;

/**
 * Le livre des recettes d'un exercice au livre des recettes : ses quatre sections, leurs totaux, et la
 * Synthèse qui lit la même définition (`CashReceiptsBookLib`).
 *
 * Une écriture se range par son compte, quel que soit son journal. Le décor de la structure porte déjà des
 * écritures : chaque cas compare le livre avant et après les siennes, et ne juge que l'écart.
 *
 * Le rattachement s'éprouve ici parce que la ligne de banque prend le journal du groupe, y compris un
 * journal sans onglet. Le test appelle le Lib et ne passe pas par la page : l'écran se juge dans Chrome.
 *
 * Lancement : dev/test package=journal file=CashReceiptsBook
 */
class CashReceiptsBookTest extends \bank\BankFixtureTest {

	private \financialYear\FinancialYear $eFinancialYear;

	public function setUp(): void {

		parent::setUp();

		$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

	}

	private function setRegime(string $accountingMode): void {

		$this->eFinancialYear = $this->getFinancialYear();

		// Sans build() : l'écran de l'exercice refuse de changer la tenue d'un exercice qui porte des écritures
		$values = [
			'accountingMode' => $accountingMode,
			'accountingType' => match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
				\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
			},
		];

		\financialYear\FinancialYear::model()
			->whereId($this->eFinancialYear['id'])
			->update($values);

		// L'élément mémorisé par getFinancialYear() suit : les rattachements le lisent
		$this->eFinancialYear['accountingMode'] = $values['accountingMode'];
		$this->eFinancialYear['accountingType'] = $values['accountingType'];

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Un taux de TVA ne s'écrit que sur une structure assujettie à la date de l'écriture (`Operation::vatRate.vat`) :
	 * le cas pose l'assujettissement et la date au lieu de les lire dans la base de dev, et la date tombe dans
	 * l'exercice du décor, où les écritures du cas s'écrivent.
	 */
	private function setVatPayer(): void {

		$this->setClock($this->eFinancialYear['startDate'].' 10:00:00');

		// Sans build() : l'assujettissement se choisit dans la configuration, le cas ne lit que le livre
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => TRUE]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Le journal voulu, créé dans la transaction si la structure du décor ne le porte pas. */
	private function journal(string $code): JournalCode {

		$eJournalCode = JournalCodeLib::askByCode($code);

		if($eJournalCode->notEmpty()) {
			return $eJournalCode;
		}

		JournalCodeLib::create(new JournalCode(['code' => $code, 'name' => 'Journal '.$code]));

		return JournalCodeLib::askByCode($code);

	}

	private function line(?string $journalCode, string $account, string $type = Operation::DEBIT, float $amount = 12.00, float $vatRate = 0.0, Operation $eOperationParent = new Operation(), string $hashLetter = JournalSetting::HASH_LETTER_WRITE): int {

		return OperationLib::createFromValues([
			'financialYear' => $this->eFinancialYear['id'],
			'date' => \Clock::date(),
			'accountNumber' => $account,
			'accountLabel' => \account\AccountLabelLib::pad($account),
			'journalCode' => ($journalCode === NULL) ? NULL : $this->journal($journalCode)['id'],
			'hash' => $eOperationParent->empty() ? OperationLib::generateHash($hashLetter) : $eOperationParent['hash'],
			'operation' => $eOperationParent->empty() ? NULL : $eOperationParent['id'],
			'description' => 'Écriture du livre des recettes (test)',
			'type' => $type,
			'amount' => $amount,
			'vatRate' => $vatRate,
		])['id'];

	}

	private function vatLine(int $operationParent, string $type, float $amount): int {
		return $this->line(NULL, '44571', $type, $amount, eOperationParent: OperationLib::getById($operationParent));
	}

	private function book(array $filters = []): array {

		$search = new \Search(['financialYear' => $this->eFinancialYear] + $filters);

		return CashReceiptsBookLib::getBook(
			$this->eFinancialYear['startDate'],
			$this->eFinancialYear['endDate'],
			new \Collection([$this->eFinancialYear['id'] => $this->eFinancialYear]),
			$search
		);

	}

	/** Le livre sous les critères tels que l'omnibox les poste, comme l'écran et son PDF le lisent. */
	private function bookFiltered(array $filters): array {

		[, $filters] = JournalUi::readOmniboxQuery($filters);

		return CashReceiptsBookLib::getBookByFinancialYear($this->eFinancialYear, CashReceiptsBookLib::buildSearch($this->eFinancialYear, $filters));

	}

	private function synthesis(): array {

		return CashReceiptsBookLib::getSynthesis(
			$this->eFinancialYear['startDate'],
			$this->eFinancialYear['endDate'],
			new \Collection([$this->eFinancialYear['id'] => $this->eFinancialYear])
		);

	}

	private function sectionOf(array $book, int $operation): ?string {

		foreach($book as $section => $content) {
			if($content['cOperation']->offsetExists($operation)) {
				return $section;
			}
		}

		return NULL;

	}

	private function delta(array $after, array $before, string $section, string $property): float {
		return round($after[$section]['total'][$property] - $before[$section]['total'][$property], 2);
	}

	public function testAccountsAreSorted(): void {

		$this->assertEquals(CashReceiptsBookLib::RECEIPTS, CashReceiptsBookLib::getSection('70100000'), 'une vente entre');
		$this->assertEquals(CashReceiptsBookLib::RECEIPTS, CashReceiptsBookLib::getSection('74000000'), 'une subvention entre');
		$this->assertEquals(CashReceiptsBookLib::PURCHASES, CashReceiptsBookLib::getSection('60600000'), 'un achat sort');
		$this->assertEquals(CashReceiptsBookLib::ASSETS, CashReceiptsBookLib::getSection('21540000'), 'un tracteur sort en investissement');
		$this->assertEquals(CashReceiptsBookLib::ASSETS, CashReceiptsBookLib::getSection('20500000'), 'un logiciel aussi');
		$this->assertEquals(CashReceiptsBookLib::ASSETS, CashReceiptsBookLib::getSection('23100000'), 'un bâtiment en cours aussi');
		$this->assertEquals(CashReceiptsBookLib::ASSETS, CashReceiptsBookLib::getSection('24100000'), 'un animal reproducteur aussi');
		$this->assertEquals(NULL, CashReceiptsBookLib::getSection('28154000'), 'un amortissement ne se paie pas');
		$this->assertEquals(NULL, CashReceiptsBookLib::getSection('29100000'), 'une dépréciation non plus');
		$this->assertEquals(NULL, CashReceiptsBookLib::getSection('51200000'), 'la trésorerie n\'est pas lue');
		$this->assertEquals(NULL, CashReceiptsBookLib::getSection('44571000'), 'la TVA n\'est pas une ligne du livre');
		$this->assertEquals(NULL, CashReceiptsBookLib::getSection('40100000'), 'un fournisseur non plus');

		foreach(['10800000', '45500000', '45510000'] as $account) {
			$this->assertEquals(CashReceiptsBookLib::OTHERS, CashReceiptsBookLib::getSection($account), $account.' est hors recettes et dépenses');
			$this->assertEquals(CashReceiptsBookLib::CONTRIBUTIONS, CashReceiptsBookLib::getOtherNature($account), $account.' est un apport');
		}

		$this->assertEquals(CashReceiptsBookLib::OTHERS, CashReceiptsBookLib::getSection('46700000'), 'le 467 est hors recettes et dépenses');
		$this->assertEquals(CashReceiptsBookLib::DEPOSITS, CashReceiptsBookLib::getOtherNature('46700000'), 'le 467 est une somme pour un tiers');

		foreach(['26100000', '27100000', '27500000'] as $account) {
			$this->assertEquals(CashReceiptsBookLib::OTHERS, CashReceiptsBookLib::getSection($account), $account.' est hors recettes et dépenses');
			$this->assertEquals(CashReceiptsBookLib::LOANS, CashReceiptsBookLib::getOtherNature($account), $account.' est une part, un prêt ou une caution');
		}

	}

	/** Le compte décide, pas le journal, et chaque montant se lit dans le sens de sa section. */
	public function testSectionsFollowTheAccount(): void {

		$before = $this->book();

		$sale = $this->line(JournalSetting::JOURNAL_CODE_BUY, '701', Operation::CREDIT, 100.00, 5.5);
		$saleVat = $this->vatLine($sale, Operation::CREDIT, 5.50);
		$refund = $this->line(JournalSetting::JOURNAL_CODE_CASH, '706', Operation::DEBIT, 30.00);
		$charge = $this->line(JournalSetting::JOURNAL_CODE_SELL, '606', Operation::DEBIT, 40.00, 20.0);
		$chargeVat = $this->vatLine($charge, Operation::DEBIT, 8.00);
		$tractor = $this->line(NULL, '2154', Operation::DEBIT, 1000.00, 20.0);
		$this->vatLine($tractor, Operation::DEBIT, 200.00);
		$amortization = $this->line(JournalSetting::JOURNAL_CODE_OD, '28154', Operation::CREDIT, 200.00);
		$contribution = $this->line(NULL, '455', Operation::CREDIT, 500.00);
		$withdrawal = $this->line(NULL, '108', Operation::DEBIT, 80.00);
		$deposit = $this->line(NULL, '467', Operation::CREDIT, 25.00);
		$share = $this->line(NULL, '261', Operation::DEBIT, 300.00);
		$livestock = $this->line(NULL, '241', Operation::DEBIT, 150.00);
		$bank = $this->line(JournalSetting::JOURNAL_CODE_SELL, '512', Operation::DEBIT, 105.50);

		// Un remboursement de TVA n'est rattaché à aucune écriture : il n'est la TVA de rien
		$orphanVat = $this->line(NULL, '44583', Operation::CREDIT, 7.00);

		$after = $this->book();

		$this->assertEquals(CashReceiptsBookLib::RECEIPTS, $this->sectionOf($after, $sale), 'une vente passée au journal d\'achat entre');
		$this->assertEquals(CashReceiptsBookLib::RECEIPTS, $this->sectionOf($after, $refund), 'un 706 au débit entre, en moins');
		$this->assertEquals(CashReceiptsBookLib::PURCHASES, $this->sectionOf($after, $charge), 'un achat passé au journal de vente sort');
		$this->assertEquals(CashReceiptsBookLib::ASSETS, $this->sectionOf($after, $tractor), 'un tracteur sort en investissement');
		$this->assertEquals(CashReceiptsBookLib::OTHERS, $this->sectionOf($after, $contribution), 'un apport est hors recettes et dépenses');
		$this->assertEquals(CashReceiptsBookLib::OTHERS, $this->sectionOf($after, $withdrawal), 'un prélèvement aussi');
		$this->assertEquals(CashReceiptsBookLib::OTHERS, $this->sectionOf($after, $deposit), 'un dépôt-vente aussi');
		$this->assertEquals(CashReceiptsBookLib::ASSETS, $this->sectionOf($after, $livestock), 'un animal reproducteur est un achat d\'investissement');
		$this->assertEquals(CashReceiptsBookLib::OTHERS, $this->sectionOf($after, $share), 'une part sociale aussi, et non un investissement');

		foreach([$saleVat, $chargeVat, $amortization, $bank, $orphanVat] as $operation) {
			$this->assertEquals(NULL, $this->sectionOf($after, $operation), 'l\'écriture #'.$operation.' n\'est pas une ligne du livre');
		}

		$this->assertEquals(-30.0, $after[CashReceiptsBookLib::RECEIPTS]['cOperation'][$refund]['amountExcludingVat'], 'le 706 au débit vient en moins');
		$this->assertEquals(5.5, $after[CashReceiptsBookLib::RECEIPTS]['cOperation'][$sale]['vatAmount'], 'la TVA est celle de la 445 rattachée');
		$this->assertEquals(105.5, $after[CashReceiptsBookLib::RECEIPTS]['cOperation'][$sale]['amountIncludingVat'], 'le TTC est HT plus TVA');
		$this->assertEquals(-80.0, $after[CashReceiptsBookLib::OTHERS]['cOperation'][$withdrawal]['amountExcludingVat'], 'un prélèvement sort');
		$this->assertEquals(CashReceiptsBookLib::CONTRIBUTIONS, $after[CashReceiptsBookLib::OTHERS]['cOperation'][$withdrawal]['nature'], 'un prélèvement est rangé avec les apports');
		$this->assertEquals(CashReceiptsBookLib::DEPOSITS, $after[CashReceiptsBookLib::OTHERS]['cOperation'][$deposit]['nature'], 'le 467 est rangé à part');
		$this->assertEquals(CashReceiptsBookLib::LOANS, $after[CashReceiptsBookLib::OTHERS]['cOperation'][$share]['nature'], 'le 261 aussi');

		$this->assertEquals(70.0, $this->delta($after, $before, CashReceiptsBookLib::RECEIPTS, 'amountExcludingVat'), 'recettes HT, 100 moins 30');
		$this->assertEquals(5.5, $this->delta($after, $before, CashReceiptsBookLib::RECEIPTS, 'vatAmount'), 'TVA des recettes, sans la 445 orpheline');
		$this->assertEquals(40.0, $this->delta($after, $before, CashReceiptsBookLib::PURCHASES, 'amountExcludingVat'), 'achats HT');
		$this->assertEquals(8.0, $this->delta($after, $before, CashReceiptsBookLib::PURCHASES, 'vatAmount'), 'TVA des achats');
		$this->assertEquals(1150.0, $this->delta($after, $before, CashReceiptsBookLib::ASSETS, 'amountExcludingVat'), 'investissements HT, tracteur et animal');
		$this->assertEquals(145.0, $this->delta($after, $before, CashReceiptsBookLib::OTHERS, 'amountExcludingVat'), 'hors recettes et dépenses, 500 moins 80 plus 25 moins 300');

	}

	/** Le total par taux additionne les écritures du taux, et la somme des taux est le total de la section. */
	public function testTotalsByRate(): void {

		$this->setVatPayer();

		$before = $this->book();

		$this->line(NULL, '701', Operation::CREDIT, 100.00, 5.5);
		$this->line(NULL, '701', Operation::CREDIT, 50.00, 5.5);
		$this->line(NULL, '7011', Operation::CREDIT, 20.00, 20.0);

		$after = $this->book();

		$receiptsBefore = $before[CashReceiptsBookLib::RECEIPTS]['byRate'];
		$receiptsAfter = $after[CashReceiptsBookLib::RECEIPTS]['byRate'];

		$this->assertEquals(150.0, round($receiptsAfter['5.5']['amountExcludingVat'] - ($receiptsBefore['5.5']['amountExcludingVat'] ?? 0.0), 2), 'le taux de 5,5 %');
		$this->assertEquals(20.0, round($receiptsAfter['20']['amountExcludingVat'] - ($receiptsBefore['20']['amountExcludingVat'] ?? 0.0), 2), 'le taux de 20 %');

		$this->assertEquals(
			$after[CashReceiptsBookLib::RECEIPTS]['total']['amountExcludingVat'],
			round(array_sum(array_column($receiptsAfter, 'amountExcludingVat')), 2),
			'la somme des taux est le total'
		);

		$rates = array_map(floatval(...), array_keys($receiptsAfter));
		$ratesSorted = $rates;
		rsort($ratesSorted);
		$this->assertEquals($ratesSorted, $rates, 'du taux le plus fort au plus faible');

		$this->assertTrue($after[CashReceiptsBookLib::RECEIPTS]['hasSeveralRates'], 'deux taux se détaillent');

		$receiptsOneRate = $this->book(['rate' => 20.0])[CashReceiptsBookLib::RECEIPTS];
		$this->assertEquals([20.0], array_map(floatval(...), array_keys($receiptsOneRate['byRate'])), 'la recherche ne garde que le taux de 20 %');
		$this->assertFalse($receiptsOneRate['hasSeveralRates'], 'un seul taux n\'a que le total');

	}

	/** La créance constatée à la clôture et son extourne à l'ouverture ne sont ni une recette ni une dépense. */
	public function testAccrualIsNotInTheBook(): void {

		$accrual = $this->line(NULL, '701', Operation::CREDIT, hashLetter: JournalSetting::HASH_LETTER_ACCRUAL);
		$reversal = $this->line(NULL, '701', Operation::DEBIT, hashLetter: JournalSetting::HASH_LETTER_ACCRUAL.JournalSetting::HASH_LETTER_RETAINED);
		$sale = $this->line(NULL, '701', Operation::CREDIT);

		$book = $this->book();

		$this->assertFalse($book[CashReceiptsBookLib::RECEIPTS]['cOperation']->offsetExists($accrual), 'la créance de clôture n\'est pas une recette');
		$this->assertFalse($book[CashReceiptsBookLib::RECEIPTS]['cOperation']->offsetExists($reversal), 'son extourne non plus');
		$this->assertTrue($book[CashReceiptsBookLib::RECEIPTS]['cOperation']->offsetExists($sale), 'une vente l\'est');

	}

	/**
	 * Le filtre d'opération bancaire de l'onglet Général joint OperationCashflow, qui porte aussi un hash :
	 * le livre doit se lire sous ce filtre sans colonne ambiguë, même si la page l'écarte.
	 */
	public function testTheBankFilterDoesNotBreakTheBook(): void {

		$sale = $this->line(NULL, '701', Operation::CREDIT);

		$book = $this->book(['cashflowFilter' => FALSE]);

		$this->assertTrue($book[CashReceiptsBookLib::RECEIPTS]['cOperation']->offsetExists($sale), 'une vente sans opération bancaire passe le filtre');

	}

	/** L'onglet se vise par sa section, ou par le code des journaux de vente et d'achat, et seulement au livre. */
	public function testSectionIsRead(): void {

		$this->assertEquals(CashReceiptsBookLib::RECEIPTS, CashReceiptsBookLib::readSection($this->eFinancialYear, CashReceiptsBookLib::RECEIPTS), 'une section');
		$this->assertEquals(CashReceiptsBookLib::RECEIPTS, CashReceiptsBookLib::readSection($this->eFinancialYear, JournalSetting::JOURNAL_CODE_SELL), 'le journal de vente');
		$this->assertEquals(CashReceiptsBookLib::PURCHASES, CashReceiptsBookLib::readSection($this->eFinancialYear, JournalSetting::JOURNAL_CODE_BUY), 'le journal d\'achat');
		$this->assertEquals(NULL, CashReceiptsBookLib::readSection($this->eFinancialYear, NULL), 'l\'onglet Général');
		$this->assertEquals(NULL, CashReceiptsBookLib::readSection($this->eFinancialYear, JournalSetting::JOURNAL_CODE_OD), 'un autre journal');
		$this->assertEquals(NULL, CashReceiptsBookLib::readSection($this->eFinancialYear, CashReceiptsBookLib::RECEIPTS, unbalanced: TRUE), 'les écritures déséquilibrées se cherchent dans Général');
		$this->assertEquals(CashReceiptsBookLib::SEARCH_ONLY, CashReceiptsBookLib::getSearchExcluded($this->eFinancialYear, CashReceiptsBookLib::RECEIPTS, TRUE), 'et la recherche est celle de Général');

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING);

		$this->assertEquals(NULL, CashReceiptsBookLib::readSection($this->eFinancialYear, CashReceiptsBookLib::RECEIPTS), 'en comptabilité, aucun livre');

	}

	/**
	 * Un critère de l'omnibox vaut pour le livre, posé sur l'écriture, et un critère de la comptabilité
	 * qu'un lien de l'onglet Général porte encore n'y change rien.
	 */
	public function testAFilterApplies(): void {

		$this->setVatPayer();

		$sought = $this->line(NULL, '701', Operation::CREDIT, 57.30, 5.5);
		$other = $this->line(NULL, '709', Operation::DEBIT, 12.00, 5.5);
		$otherRate = $this->line(NULL, '701', Operation::CREDIT, 57.30, 20.0);

		$receipts = fn(array $book) => $book[CashReceiptsBookLib::RECEIPTS]['cOperation'];

		$cOperation = $receipts($this->bookFiltered(['amount' => '57.3', 'type' => Operation::DEBIT]));
		$this->assertTrue($cOperation->offsetExists($sought), 'le montant cherché passe le filtre, au crédit malgré le sens posté');
		$this->assertFalse($cOperation->offsetExists($other), 'un autre montant ne le passe pas');

		$cOperation = $receipts($this->bookFiltered(['amount' => '57.30', 'rate' => '5.50']));
		$this->assertTrue($cOperation->offsetExists($sought), 'le taux cherché passe le filtre');
		$this->assertFalse($cOperation->offsetExists($otherRate), 'un autre taux ne le passe pas');

		$cOperation = $receipts($this->bookFiltered(['rate' => '0']));
		$this->assertFalse($cOperation->offsetExists($sought), 'sans TVA ne retient pas une écriture à 5,5 %');

	}

	/** L'écran et le PDF lisent le livre par l'exercice : il doit rester celui de ses bornes, section par section. */
	public function testTheBookByFinancialYearIsTheBook(): void {

		$this->line(NULL, '701', Operation::CREDIT, 57.30, 5.5);
		$this->line(NULL, '606', Operation::DEBIT, 12.00, 20.0);
		$this->line(NULL, '455', Operation::CREDIT, 40.00);

		$search = new \Search(['financialYear' => $this->eFinancialYear]);

		$bookByFinancialYear = CashReceiptsBookLib::getBookByFinancialYear($this->eFinancialYear, $search);
		$book = $this->book();

		$this->assertEquals(array_keys($book), array_keys($bookByFinancialYear), 'les mêmes sections');

		foreach($book as $section => $content) {
			$this->assertEquals($content['cOperation']->getIds(), $bookByFinancialYear[$section]['cOperation']->getIds(), 'les mêmes écritures en '.$section);
		}

	}

	/**
	 * Le tableur rend le livre : une feuille par section dans l'ordre des onglets, une ligne par écriture, et pour
	 * les trois premières le total du livre en dernière ligne, retrouvé par sa position. Ce qui n'est ni recette ni
	 * dépense n'a pas de total, comme à l'écran : ses deux colonnes rendent le solde de la section.
	 */
	public function testTheSpreadsheetIsTheBook(): void {

		$this->line(NULL, '701', Operation::CREDIT, 100.00, 5.5);
		$this->line(NULL, '7011', Operation::CREDIT, 20.00, 20.0);
		$this->line(NULL, '606', Operation::DEBIT, 40.00, 20.0);
		$this->line(NULL, '2154', Operation::DEBIT, 10.00);
		$this->line(NULL, '455', Operation::CREDIT, 1000.00);

		$book = $this->book();

		foreach([TRUE, FALSE] as $hasVat) {

			$label = $hasVat ? 'assujetti' : 'non assujetti';

			$sheets = array_values(new CashReceiptsBookUi()->getXlsx($book, $hasVat, FALSE));

			$this->assertEquals(count(CashReceiptsBookLib::SECTIONS), count($sheets), $label.' : une feuille par section');

			foreach(CashReceiptsBookLib::SECTIONS as $position => $section) {

				$rows = $sheets[$position]['rows'];
				$bookSection = $book[$section];

				if($section === CashReceiptsBookLib::OTHERS) {

					$this->assertEquals($bookSection['total']['count'] + 1, count($rows), $label.' : une ligne par écriture hors recettes et dépenses');
					$this->assertEquals(
						$bookSection['total']['amountIncludingVat'],
						round(array_sum(array_column(array_slice($rows, 1), 4)) - array_sum(array_column(array_slice($rows, 1), 5)), 2),
						$label.' : entré moins sorti, le solde de la section'
					);

					continue;

				}

				$rates = ($hasVat and $bookSection['hasSeveralRates']) ? count($bookSection['byRate']) : 0;
				$this->assertEquals($bookSection['total']['count'] + $rates + 3, count($rows), $label.' : en-tête, écritures, ligne vide, taux et total en '.$section);

				$total = $rows[array_key_last($rows)];
				$expected = $hasVat ?
					[5 => $bookSection['total']['amountExcludingVat'], 6 => $bookSection['total']['vatAmount'], 7 => $bookSection['total']['amountIncludingVat']] :
					[4 => $bookSection['total']['amountIncludingVat']];

				$this->assertEquals($expected, array_intersect_key($total, $expected), $label.' : le total du livre en '.$section);
				$this->assertEquals([0, array_key_last($rows)], $sheets[$position]['bold'], $label.' : en-tête et total en gras en '.$section);

				foreach(array_slice($rows, 1, $bookSection['total']['count']) as $row) {
					$this->assertTrue(is_float($row[$hasVat ? 7 : 4]), $label.' : un montant est un nombre en '.$section);
				}

			}

		}

	}

	/** Une section vide tient en une ligne sous l'en-tête, sans total : la dernière ligne n'est pas un montant. */
	public function testTheSpreadsheetOfAnEmptyBook(): void {

		$book = $this->bookFiltered(['description' => 'aucune écriture ne porte ce libellé']);

		foreach(new CashReceiptsBookUi()->getXlsx($book, TRUE, TRUE) as $name => $sheet) {
			$this->assertEquals(2, count($sheet['rows']), $name.' : en-tête et texte de la section vide');
			$this->assertEquals(1, count($sheet['rows'][1]), $name.' : une seule cellule, sans total');
		}

	}

	/** Les à-nouveaux reportent des soldes : ils ne sont ni une recette ni une dépense de l'exercice. */
	public function testOpeningIsNotInTheBook(): void {

		$opening = $this->line(NULL, '701', Operation::CREDIT);
		$sale = $this->line(NULL, '701', Operation::CREDIT);

		// Sans build() : un à-nouveau s'écrit à l'ouverture de l'exercice, que ce test ne rejoue pas
		Operation::model()
			->whereId($opening)
			->update(['isOpening' => TRUE]);

		$book = $this->book();

		$this->assertFalse($book[CashReceiptsBookLib::RECEIPTS]['cOperation']->offsetExists($opening), 'un à-nouveau n\'est pas une recette');
		$this->assertTrue($book[CashReceiptsBookLib::RECEIPTS]['cOperation']->offsetExists($sale), 'une vente l\'est');

	}

	/**
	 * La Synthèse lit le livre : ses recettes sont la section des recettes, ses dépenses les achats seuls, les
	 * investissements restant à part (décidé le 2026-11-09), et la somme des mois égale la carte. Le livre ne lit pas l'assujettissement : les deux cas
	 * d'un même régime rendent la même chose. Tenu en comptabilité, l'exercice n'a pas de livre.
	 */
	public function testSummaryAndMonthsAreTheBook(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime(\financialYear\FinancialYear::CASH_RECEIPTS);

			$this->line(NULL, '701', Operation::CREDIT, 100.00);
			$this->line(NULL, '606', Operation::DEBIT, 40.00);
			$this->line(NULL, '2154', Operation::DEBIT, 10.00);
			$this->line(NULL, '455', Operation::CREDIT, 1000.00);

			$this->setRegime($accountingMode);

			$book = $this->book();
			$synthesis = $this->synthesis();
			$summary = $synthesis['summary'];
			$monthly = $synthesis['monthly'];

			$label = $accountingMode.($hasVat ? ', assujetti' : ', non assujetti');

			if($accountingMode === \financialYear\FinancialYear::ACCOUNTING) {

				$this->assertEquals(0, array_sum(array_map(fn(array $section) => $section['total']['count'], $book)), $label.' : aucun livre');
				$this->assertEquals(0.0, $summary['receipts'], $label.' : aucune recette');
				$this->assertEquals([], $monthly, $label.' : aucun mois');
				return;

			}

			$this->assertEquals($book[CashReceiptsBookLib::RECEIPTS]['total']['amountExcludingVat'], $summary['receipts'], $label.' : les recettes de la carte');
			$this->assertEquals($book[CashReceiptsBookLib::PURCHASES]['total']['amountExcludingVat'], $summary['expenses'], $label.' : les dépenses de la carte, sans les investissements');
			$this->assertEquals($book[CashReceiptsBookLib::ASSETS]['total']['amountExcludingVat'], $summary['assets'], $label.' : les investissements à part');
			$this->assertTrue($summary['hasAssets'], $label.' : la carte sait qu\'il y a des investissements');
			$this->assertEquals(round($summary['receipts'] - $summary['expenses'], 2), $summary['result'], $label.' : la différence');
			$this->assertEquals($summary['receipts'], round(array_sum(array_column($monthly, 'income')), 2), $label.' : la somme des mois en recettes');
			$this->assertEquals($summary['expenses'], round(array_sum(array_column($monthly, 'expense')), 2), $label.' : la somme des mois en dépenses');

		});

	}

	private function attach(?string $journalCode): Operation {

		$operation = $this->line($journalCode, '606');

		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -12.00, 'Rattachement du livre des recettes');

		\bank\CashflowLib::attachOperations(new \Collection([$eCashflow]), [$operation], new \thirdParty\ThirdParty());

		// Lu après le geste : le premier rattachement change le hash du groupe
		$hash = OperationLib::getById($operation)['hash'];

		return Operation::model()
			->select(['journalCode', 'accountNumber'])
			->whereHash($hash)
			->whereAccountNumber('LIKE', \account\AccountSetting::BANK_ACCOUNT_CLASS.'%')
			->get();

	}

	/**
	 * Un avoir sans écriture de TVA porte une TVA de -0.0, l'opposé de la TVA nulle d'une recette
	 * (`CashReceiptsBookLib::getSignedAmount()`). Le PDF du livre, remis tel quel à un tiers, l'écrit « 0,00 » :
	 * un zéro signé s'y lirait comme une dette (décidé le 2026-12-14).
	 */
	public function testAZeroVatHasNoSignInThePdf(): void {

		$this->setVatPayer();

		$operation = $this->line(NULL, '701', Operation::DEBIT, 100.00, 5.5);

		$book = $this->book();
		$eOperation = $book[CashReceiptsBookLib::RECEIPTS]['cOperation'][$operation];

		if($this->assertDecorPresent($eOperation['vatAmount'] === 0.0 and fdiv(1, $eOperation['vatAmount']) < 0, 'un avoir dont la TVA vaut -0.0') === FALSE) {
			return;
		}

		$pdf = new CashReceiptsBookUi()->getPdf(
			\financialYear\FinancialYearLib::getIdentity($this->eStructure, $this->eFinancialYear),
			$this->eFinancialYear,
			[],
			new \thirdParty\ThirdParty(),
			[],
			$book,
			CashReceiptsBookLib::summarizeBook($book, TRUE),
			TRUE
		);

		$this->assertTrue(
			str_contains($pdf, '<td class="text-end">'.\util\TextUi::pc(5.5, 1).'</td><td class="text-end">'.\util\TextUi::number(-100.0, 2).'</td><td class="text-end">0,00</td>'),
			'la TVA de l\'avoir s\'écrit « 0,00 » sur sa ligne, après son taux et son montant hors taxes'
		);
		$this->assertEquals(0, preg_match('/>[-\x{2212}]0,00</u', $pdf), 'aucune cellule du PDF n\'écrit de zéro signé');

	}

	/** La ligne de banque prend le journal du groupe qu'elle règle, y compris un journal sans onglet. */
	public function testAttachWritesTheBankLineInTheGroupJournal(): void {

		if($this->requireAccount(\account\AccountSetting::BANK_ACCOUNT_CLASS) === FALSE) {
			return;
		}

		$eJournalCodeCash = $this->journal(JournalSetting::JOURNAL_CODE_CASH);

		$this->assertEquals($eJournalCodeCash['id'], $this->attach(JournalSetting::JOURNAL_CODE_CASH)['journalCode']['id'], 'la 512 est au journal de caisse');
		$this->assertTrue($this->attach(NULL)['journalCode']->empty(), 'un groupe sans journal garde une 512 sans journal');

	}

}
?>
