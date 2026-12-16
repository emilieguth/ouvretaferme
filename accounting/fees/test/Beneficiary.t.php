<?php
namespace fees;

/**
 * Le relevé des honoraires d'une année civile (`BeneficiaryLib::getByYear()`) : les sommes payées à chaque bénéficiaire,
 * TTC, à la date de leur paiement (BOI-BIC-DECLA-30-70-20-20250212 § 160).
 *
 * Le décor pose ses propres exercices, de 2031 à 2034, où la structure F1 n'en a aucun : le relevé lit tous les exercices
 * qui recoupent l'année, et une écriture du décor de la structure s'y mêlerait.
 *
 * Lancement : dev/test package=fees file=Beneficiary
 */
class BeneficiaryTest extends \account\AccountingTest {

	public function testAccountsAndPrefixesAreTheSameList(): void {

		$this->assertEquals(FeesSetting::PREFIXES, array_map(strval(...), array_keys(FeesSetting::ACCOUNTS)), 'la revue lit PREFIXES, le relevé ACCOUNTS : un préfixe oublié dans l\'une tomberait sans bruit');
		$this->assertTrue(array_map(strval(...), array_keys(FeesSetting::ACCOUNTS)) === FeesSetting::PREFIXES, 'égalité stricte, ordre compris');

	}

	/**
	 * Les cas communs aux quatre régimes, sur des exercices de trésorerie, où la charge est payée à sa date.
	 */
	public function testCommonCasesAcrossRegimes(): void {

		$year = 2031;

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use(&$year) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			// Une année à cheval sur deux exercices : du 1er juillet au 30 juin
			$eFinancialYearFirst = $this->createFinancialYear(($year - 1).'-07-01', $year.'-06-30', \financialYear\FinancialYear::CASH, $accountingMode);
			$eFinancialYearSecond = $this->createFinancialYear($year.'-07-01', ($year + 1).'-06-30', \financialYear\FinancialYear::CASH, $accountingMode);

			$eThirdPartyBelow = $this->createThirdParty('Notaire');
			$eThirdPartyAbove = $this->createThirdParty('Avocat');
			$eThirdPartyBoard = $this->createThirdParty('Administrateur');

			// 2 400,00 € tout rond, sur les deux exercices
			$this->createCharge($eFinancialYearFirst, $year.'-03-01', '62260000', 1400.00, $eThirdPartyBelow);
			$this->createCharge($eFinancialYearSecond, $year.'-09-01', '62260000', 1000.00, $eThirdPartyBelow);

			// 2 000 € d'honoraires et 400,01 € de commissions, avec 400 € de TVA déductible : 2 800,01 € TTC
			$this->createCharge($eFinancialYearFirst, $year.'-02-01', '62260000', 2000.00, $eThirdPartyAbove, vat: ['44566000' => 400.00, '445662' => 50.00]);
			$this->createCharge($eFinancialYearSecond, $year.'-10-01', '62210000', 0.01, $eThirdPartyAbove);

			// Un jeton de présence, sans nature proposée
			$this->createCharge($eFinancialYearSecond, $year.'-11-01', '65300000', 3000.00, $eThirdPartyBoard);

			// Sans tiers, et hors de l'année
			$this->createCharge($eFinancialYearSecond, $year.'-12-01', '62280000', 300.00);
			$this->createCharge($eFinancialYearSecond, ($year + 1).'-01-15', '62260000', 5000.00, $eThirdPartyBelow);

			$report = BeneficiaryLib::getByYear($year);

			$this->assertEquals(2400.00, $report['beneficiaries'][$eThirdPartyBelow['id']]['total'], $label.' : les deux exercices de l\'année, et pas l\'année suivante');
			$this->assertFalse($report['beneficiaries'][$eThirdPartyBelow['id']]['isRetained'], $label.' : 2 400 € tout rond ne se déclarent pas');

			$this->assertEquals([Amount::H => 2400.00, Amount::C => 0.01], $report['beneficiaries'][$eThirdPartyAbove['id']]['groups'], $label.' : la TVA déductible fait le TTC, pas la TVA autoliquidée');
			$this->assertTrue($report['beneficiaries'][$eThirdPartyAbove['id']]['isRetained'], $label.' : deux natures additionnées passent le seuil');

			$this->assertEquals([Amount::UNPROPOSED => 3000.00], $report['beneficiaries'][$eThirdPartyBoard['id']]['groups'], $label.' : le 653 attend sa nature');
			$this->assertTrue($report['beneficiaries'][$eThirdPartyBoard['id']]['isNatureMissing'], $label.' : nature à choisir');

			$this->assertEquals(300.00, $report['withoutThirdParty']['total'], $label.' : l\'écriture sans tiers est à part');
			$this->assertEquals(['type', 'legalStreet1', 'legalPostcode', 'legalCity', 'legalCityCode'], $report['beneficiaries'][$eThirdPartyAbove['id']]['missing'], $label.' : la fiche à compléter');

			$year += 2;

		});

	}

	/** Le 6225 n'est lu qu'au plan agricole, où il porte les honoraires vétérinaires. */
	public function testVeterinaryOnlyOnAgriculturalPlan(): void {

		$eFinancialYear = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::CASH, plan: \financialYear\FinancialYear::GENERAL);
		$eThirdParty = $this->createThirdParty('Affactureur');

		$this->createCharge($eFinancialYear, '2031-03-01', '62250000', 3000.00, $eThirdParty);

		$this->assertEquals([], BeneficiaryLib::getByYear(2031)['beneficiaries'], 'l\'affacturage du plan général n\'est pas un honoraire');

		\financialYear\FinancialYear::model()->update($eFinancialYear, ['plan' => \financialYear\FinancialYear::AGRICULTURAL]);

		$this->assertEquals(3000.00, BeneficiaryLib::getByYear(2031)['beneficiaries'][$eThirdParty['id']]['total'], 'le vétérinaire du plan agricole');

	}

	/** Les commissions d'un prestataire de paiement, que le cahier de caisse passe au 6222 sous son nom. */
	public function testPaymentProviderApart(): void {

		$eFinancialYear = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::CASH);
		$eThirdPartyStripe = \thirdParty\ThirdPartyLib::getOrCreateByName(\cash\CashSetting::getThirdPartyName(\cash\Transaction::STRIPE));

		$this->createCharge($eFinancialYear, '2031-03-01', '62220000', 2500.00, $eThirdPartyStripe);

		$report = BeneficiaryLib::getByYear(2031);

		$this->assertFalse(array_key_exists($eThirdPartyStripe['id'], $report['beneficiaries']), 'ni proposées d\'office');
		$this->assertEquals(2500.00, $report['paymentProvider']['total'], 'ni écartées sans le dire');

	}

	public function testAccrualPaidInYear(): void {

		$eFinancialYear = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Avocat');

		$this->createInvoice($eFinancialYear, '2031-03-15', '62260000', 1000.00, $eThirdParty, vat: 200.00, lettering: 'AA');
		$this->createPayment($eFinancialYear, '2031-04-10', 1200.00, $eThirdParty, 'AA');

		$this->assertEquals([Amount::H => 1200.00], BeneficiaryLib::getByYear(2031)['beneficiaries'][$eThirdParty['id']]['groups'], 'la facture réglée dans l\'année, TTC');

	}

	/** Deux charges d'une même pièce sont réglées ensemble, chacune pour sa part. */
	public function testAccrualTwoChargesInOnePiece(): void {

		$eFinancialYear = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Cabinet');

		$hash = $this->createInvoice($eFinancialYear, '2031-03-15', '62260000', 800.00, $eThirdParty, lettering: 'AB', supplier: 1500.00);
		$this->createLine($eFinancialYear, $hash, '2031-03-15', '62210000', \journal\Operation::DEBIT, 700.00, $eThirdParty);
		$this->createPayment($eFinancialYear, '2031-04-10', 1500.00, $eThirdParty, 'AB');

		$this->assertEquals([Amount::H => 800.00, Amount::C => 700.00], BeneficiaryLib::getByYear(2031)['beneficiaries'][$eThirdParty['id']]['groups'], 'les deux natures de la pièce');

	}

	public function testAccrualPaidNextYear(): void {

		$eFinancialYear = $this->createFinancialYear('2031-07-01', '2032-06-30', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Avocat');

		$this->createInvoice($eFinancialYear, '2031-12-20', '62260000', 1000.00, $eThirdParty, lettering: 'AC');
		$this->createPayment($eFinancialYear, '2032-01-05', 1000.00, $eThirdParty, 'AC');

		$report2031 = BeneficiaryLib::getByYear(2031);

		$this->assertFalse(array_key_exists($eThirdParty['id'], $report2031['beneficiaries']), 'absente de l\'année de la facture');
		$this->assertEquals([1000.00], array_column($report2031['unpaid'], 'amount'), 'non réglée au 31 décembre, montrée à part');
		$this->assertEquals(1000.00, BeneficiaryLib::getByYear(2032)['beneficiaries'][$eThirdParty['id']]['total'], 'présente l\'année du règlement');

	}

	public function testAccrualPaymentDateWithoutLettering(): void {

		$eFinancialYear = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Avocat');

		$this->createInvoice($eFinancialYear, '2031-03-15', '62260000', 1000.00, $eThirdParty, paymentDate: '2031-05-02');

		$this->assertEquals(1000.00, BeneficiaryLib::getByYear(2031)['beneficiaries'][$eThirdParty['id']]['total'], 'la date de règlement seule suffit');

	}

	public function testAccrualPartialPayment(): void {

		$eFinancialYear = $this->createFinancialYear('2031-07-01', '2032-06-30', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Architecte');

		$this->createInvoice($eFinancialYear, '2031-09-01', '62260000', 2500.00, $eThirdParty, vat: 500.00, lettering: 'AD');
		$this->createPayment($eFinancialYear, '2031-10-01', 1800.00, $eThirdParty, 'AD');
		$this->createPayment($eFinancialYear, '2032-02-01', 1200.00, $eThirdParty, 'AD');

		$report2031 = BeneficiaryLib::getByYear(2031);

		$this->assertEquals(1800.00, $report2031['beneficiaries'][$eThirdParty['id']]['total'], '1 800 € payés en 2031');
		$this->assertEquals(1200.00, round(array_sum(array_column($report2031['unpaid'], 'amount')), 2), 'le reste dû au 31 décembre');
		$this->assertEquals(1200.00, BeneficiaryLib::getByYear(2032)['beneficiaries'][$eThirdParty['id']]['total'], '1 200 € payés en 2032');

	}

	/** Une facture de l'exercice d'avant, reprise en à-nouveau et réglée dans l'année. */
	public function testAccrualOpeningSettled(): void {

		$eFinancialYearPrevious = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eFinancialYear = $this->createFinancialYear('2032-01-01', '2032-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Expert');

		$this->createInvoice($eFinancialYearPrevious, '2031-11-10', '62260000', 1000.00, $eThirdParty);

		$this->createLine($eFinancialYear, $this->hash(), '2032-01-01', '40100000', \journal\Operation::CREDIT, 1000.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'AE']);
		$this->createPayment($eFinancialYear, '2032-02-15', 1000.00, $eThirdParty, 'AE');

		$this->assertEquals([1000.00], array_column(BeneficiaryLib::getByYear(2031)['unpaid'], 'amount'), 'non réglée en 2031');
		$this->assertEquals([Amount::H => 1000.00], BeneficiaryLib::getByYear(2032)['beneficiaries'][$eThirdParty['id']]['groups'], 'comptée l\'année de son règlement, à sa nature');

	}

	/** Un à-nouveau réglé dont l'exercice d'avant n'est pas tenu dans le logiciel ne se rattache à aucune charge. */
	public function testAccrualOpeningWithoutPreviousYear(): void {

		$eFinancialYear = $this->createFinancialYear('2032-01-01', '2032-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Expert');

		$this->createCharge($eFinancialYear, '2032-03-01', '62260000', 500.00, $eThirdParty);

		$this->createLine($eFinancialYear, $this->hash(), '2032-01-01', '40100000', \journal\Operation::CREDIT, 1000.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'AF']);
		$this->createPayment($eFinancialYear, '2032-02-15', 1000.00, $eThirdParty, 'AF');

		$report = BeneficiaryLib::getByYear(2032);

		$this->assertEquals(500.00, $report['beneficiaries'][$eThirdParty['id']]['total'], 'le règlement de l\'à-nouveau n\'est pas compté');
		$this->assertEquals([['thirdParty' => $eThirdParty['id'], 'amount' => 1000.00]], $report['openingWithoutPrevious'], 'il se montre au Contrôle');

	}

	/** Les frais d'actes et de contentieux, montrés à part avec la nature H proposée, hors du total. */
	public function testDeedsApart(): void {

		$eFinancialYear = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::CASH);
		$eThirdParty = $this->createThirdParty('Huissier');

		$this->createCharge($eFinancialYear, '2031-03-01', '62270000', 3000.00, $eThirdParty);
		$this->createCharge($eFinancialYear, '2031-04-01', '62270000', 150.00);

		$report = BeneficiaryLib::getByYear(2031);

		$this->assertFalse(array_key_exists($eThirdParty['id'], $report['beneficiaries']), 'ni proposés d\'office');
		$this->assertEquals(3150.00, $report['deeds']['total'], 'ni écartés sans le dire, avec ou sans tiers');
		$this->assertEquals(0.0, $report['withoutThirdParty']['total'], 'un frais d\'acte sans tiers reste avec les frais d\'actes');
		$this->assertEquals([Amount::H, Amount::H], array_column($report['deeds']['operations'], 'group'), 'avec la nature H proposée, sans entrer au total');

	}

	/**
	 * La TVA d'une prestation passée au 44589 à la facture, puis reportée au 44566 au règlement, ne se compte qu'une
	 * fois : la TVA payée au bénéficiaire est celle de la facture (§ 160).
	 */
	public function testAccrualPendingVatCountedOnce(): void {

		$eFinancialYear = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Avocat');

		$hash = $this->hash();
		$eOperation = $this->createLine($eFinancialYear, $hash, '2031-03-15', '62260000', \journal\Operation::DEBIT, 1000.00, $eThirdParty);
		$this->createLine($eFinancialYear, $hash, '2031-03-15', '44589000', \journal\Operation::DEBIT, 200.00, new \thirdParty\ThirdParty(), ['operation' => $eOperation]);
		$this->createLine($eFinancialYear, $hash, '2031-03-15', '40100000', \journal\Operation::CREDIT, 1200.00, $eThirdParty, ['lettering' => 'AG']);

		// Le règlement, et le report de la TVA en attente au 44566, dans la même pièce
		$hashPayment = $this->hash();
		$this->createLine($eFinancialYear, $hashPayment, '2031-04-10', '40100000', \journal\Operation::DEBIT, 1200.00, $eThirdParty, ['lettering' => 'AG']);
		$this->createLine($eFinancialYear, $hashPayment, '2031-04-10', '51200000', \journal\Operation::CREDIT, 1200.00, new \thirdParty\ThirdParty());
		$this->createLine($eFinancialYear, $hashPayment, '2031-04-10', '44566000', \journal\Operation::DEBIT, 200.00, new \thirdParty\ThirdParty());
		$this->createLine($eFinancialYear, $hashPayment, '2031-04-10', '44589000', \journal\Operation::CREDIT, 200.00, new \thirdParty\ThirdParty());

		$this->assertEquals([Amount::H => 1200.00], BeneficiaryLib::getByYear(2031)['beneficiaries'][$eThirdParty['id']]['groups'], '1 000 € et 200 € de TVA, une seule fois');

	}

	/** Un avoir lettré avec sa facture et le règlement du reste : seul le net payé se déclare. */
	public function testAccrualCreditNote(): void {

		$eFinancialYear = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Avocat');

		$this->createInvoice($eFinancialYear, '2031-03-15', '62260000', 1000.00, $eThirdParty, lettering: 'ZA');

		$hash = $this->hash();
		$this->createLine($eFinancialYear, $hash, '2031-03-20', '62260000', \journal\Operation::CREDIT, 200.00, $eThirdParty);
		$this->createLine($eFinancialYear, $hash, '2031-03-20', '40100000', \journal\Operation::DEBIT, 200.00, $eThirdParty, ['lettering' => 'ZA']);

		$this->createPayment($eFinancialYear, '2031-04-10', 800.00, $eThirdParty, 'ZA');

		$report = BeneficiaryLib::getByYear(2031);

		$this->assertEquals(800.00, $report['beneficiaries'][$eThirdParty['id']]['total'], '1 000 € facturés, 200 € d\'avoir, 800 € payés');
		$this->assertEquals([], $report['unpaid'], 'ni la facture ni l\'avoir ne restent dus');

		// Réglée à moitié : l'avoir n'est pas un règlement, il réduit la dette
		$eFinancialYearPartial = $this->createFinancialYear('2033-01-01', '2033-12-31', \financialYear\FinancialYear::ACCRUAL);

		$this->createInvoice($eFinancialYearPartial, '2033-03-15', '62260000', 1000.00, $eThirdParty, lettering: 'ZD');

		$hash = $this->hash();
		$this->createLine($eFinancialYearPartial, $hash, '2033-03-20', '62260000', \journal\Operation::CREDIT, 200.00, $eThirdParty);
		$this->createLine($eFinancialYearPartial, $hash, '2033-03-20', '40100000', \journal\Operation::DEBIT, 200.00, $eThirdParty, ['lettering' => 'ZD']);

		$this->createPayment($eFinancialYearPartial, '2033-04-10', 400.00, $eThirdParty, 'ZD');

		$report = BeneficiaryLib::getByYear(2033);

		$this->assertEquals(400.00, $report['beneficiaries'][$eThirdParty['id']]['total'], '800 € dus après l\'avoir, 400 € payés');
		$this->assertEquals(400.00, round(array_sum(array_column($report['unpaid'], 'amount')), 2), 'le reste dû au 31 décembre');

	}

	/** Un règlement lettré avec l'ancien solde et une facture de l'année paie l'un et l'autre. */
	public function testAccrualOpeningAndInvoiceInOneGroup(): void {

		$eFinancialYearPrevious = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eFinancialYear = $this->createFinancialYear('2032-01-01', '2032-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Expert');

		$this->createInvoice($eFinancialYearPrevious, '2031-11-10', '62260000', 1000.00, $eThirdParty);

		$this->createLine($eFinancialYear, $this->hash(), '2032-01-01', '40100000', \journal\Operation::CREDIT, 1000.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'ZB']);
		$this->createInvoice($eFinancialYear, '2032-02-01', '62260000', 500.00, $eThirdParty, lettering: 'ZB');
		$this->createPayment($eFinancialYear, '2032-03-01', 1500.00, $eThirdParty, 'ZB');

		$report = BeneficiaryLib::getByYear(2032);

		$this->assertEquals(1500.00, $report['beneficiaries'][$eThirdParty['id']]['total'], 'l\'ancien solde et la facture de l\'année');
		$this->assertEquals([], $report['unpaid'], 'la facture de l\'année est réglée');
		$this->assertEquals(
			['2032-02-01' => FALSE, '2031-11-10' => TRUE],
			array_column(array_map(fn(array $operation) => [$operation['eOperation']['date'], $operation['fromOpening']], $report['beneficiaries'][$eThirdParty['id']]['operations']), 1, 0),
			'seule la facture de l\'exercice précédent est marquée réglée par un à-nouveau'
		);

	}

	/**
	 * Un règlement partiel d'un à-nouveau qui mêle honoraires et autres charges s'impute sur la dette la plus ancienne,
	 * au prorata entre les dettes du même jour (Code civil, art. 1342-10) : 3 000 € payés sur 1 000 € au 6226 et 3 000 €
	 * au 6061 restés dus.
	 */
	public function testAccrualOpeningImputedOldestFirst(): void {

		$year = 2031;

		foreach([
			'honoraires d\'abord' => ['-03-01', '-06-01', 1000.00],
			'fournitures d\'abord' => ['-06-01', '-03-01', 0.00],
			'même jour' => ['-03-01', '-03-01', 750.00],
		] as $case => [$dateFees, $dateSupplies, $expected]) {

			$eFinancialYearPrevious = $this->createFinancialYear($year.'-01-01', $year.'-12-31', \financialYear\FinancialYear::ACCRUAL);
			$eFinancialYear = $this->createFinancialYear(($year + 1).'-01-01', ($year + 1).'-12-31', \financialYear\FinancialYear::ACCRUAL);
			$eThirdParty = $this->createThirdParty('Cabinet');

			$this->createInvoice($eFinancialYearPrevious, $year.$dateFees, '62260000', 1000.00, $eThirdParty);
			$this->createInvoice($eFinancialYearPrevious, $year.$dateSupplies, '60610000', 3000.00, $eThirdParty);

			$this->createLine($eFinancialYear, $this->hash(), ($year + 1).'-01-01', '40100000', \journal\Operation::CREDIT, 4000.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'ZC']);
			$this->createPayment($eFinancialYear, ($year + 1).'-02-15', 3000.00, $eThirdParty, 'ZC');

			$beneficiaries = BeneficiaryLib::getByYear($year + 1)['beneficiaries'];

			$this->assertEquals($expected, round($beneficiaries[$eThirdParty['id']]['total'] ?? 0.0, 2), $case);

			$year += 2;

		}

	}

	/**
	 * Un avoir resté ouvert à la clôture de l'exercice d'avant réduit la dette que règle l'à-nouveau : 1 000 € au 6226,
	 * un avoir de 200 € au 6226 et 3 000 € au 6061, du même jour, réglés par 3 800 €.
	 */
	public function testAccrualOpeningWithCreditNote(): void {

		$eFinancialYearPrevious = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eFinancialYear = $this->createFinancialYear('2032-01-01', '2032-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Cabinet');

		$this->createInvoice($eFinancialYearPrevious, '2031-03-01', '62260000', 1000.00, $eThirdParty);
		$this->createInvoice($eFinancialYearPrevious, '2031-03-01', '60610000', 3000.00, $eThirdParty);

		$hash = $this->hash();
		$this->createLine($eFinancialYearPrevious, $hash, '2031-03-01', '62260000', \journal\Operation::CREDIT, 200.00, $eThirdParty);
		$this->createLine($eFinancialYearPrevious, $hash, '2031-03-01', '40100000', \journal\Operation::DEBIT, 200.00, $eThirdParty);

		$this->createLine($eFinancialYear, $this->hash(), '2032-01-01', '40100000', \journal\Operation::CREDIT, 3800.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'ZE']);
		$this->createPayment($eFinancialYear, '2032-02-15', 3800.00, $eThirdParty, 'ZE');

		$report = BeneficiaryLib::getByYear(2032);

		$this->assertEquals(800.00, round($report['beneficiaries'][$eThirdParty['id']]['total'], 2), '1 000 € facturés, 200 € d\'avoir');
		$this->assertEquals([], $report['openingUnallocated'], 'tout le règlement a trouvé sa pièce');
		$this->assertEquals([], $report['creditNoteOtherNature'], 'l\'avoir va d\'abord à la facture de sa nature, du même jour');

	}

	/**
	 * Un avoir resté ouvert se déduit d'une dette avant l'imputation du règlement, la plus ancienne d'abord (Code civil,
	 * art. 1347-4), et ne reçoit rien du règlement : aucune nature n'est négative sur une année. Exercice de 2034 à mi-2035,
	 * réglé de 1 000 € en 2034 puis du solde en 2035, sur 1 000 € au 6226, 3 000 € au 6061 et un avoir de 200 € au 6226.
	 */
	public function testAccrualOpeningCreditNoteBeforePayment(): void {

		$year = 2033;

		foreach([
			'honoraires d\'abord' => ['-03-10', '-06-10', NULL, 800.00, 0.00, []],
			'fournitures d\'abord' => ['-06-10', '-03-10', NULL, 0.00, 1000.00, [200.00]],
			'avoir lettré avec sa facture' => ['-06-10', '-03-10', 'ZH', 0.00, 800.00, []],
		] as $case => [$dateFees, $dateSupplies, $lettering, $expectedFirst, $expectedSecond, $otherNature]) {

			$eFinancialYearPrevious = $this->createFinancialYear($year.'-01-01', $year.'-12-31', \financialYear\FinancialYear::ACCRUAL);
			$eFinancialYear = $this->createFinancialYear(($year + 1).'-01-01', ($year + 2).'-06-30', \financialYear\FinancialYear::ACCRUAL);
			$eThirdParty = $this->createThirdParty('Cabinet');

			$this->createInvoice($eFinancialYearPrevious, $year.$dateFees, '62260000', 1000.00, $eThirdParty, lettering: $lettering);
			$this->createInvoice($eFinancialYearPrevious, $year.$dateSupplies, '60610000', 3000.00, $eThirdParty);

			$hash = $this->hash();
			$this->createLine($eFinancialYearPrevious, $hash, $year.'-11-10', '62260000', \journal\Operation::CREDIT, 200.00, $eThirdParty);
			$this->createLine($eFinancialYearPrevious, $hash, $year.'-11-10', '40100000', \journal\Operation::DEBIT, 200.00, $eThirdParty, ['lettering' => $lettering]);

			$this->createLine($eFinancialYear, $this->hash(), ($year + 1).'-01-01', '40100000', \journal\Operation::CREDIT, 3800.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'ZI']);
			$this->createPayment($eFinancialYear, ($year + 1).'-02-15', 1000.00, $eThirdParty, 'ZI');
			$this->createPayment($eFinancialYear, ($year + 2).'-02-15', 2800.00, $eThirdParty, 'ZI');

			foreach([$year + 1 => $expectedFirst, $year + 2 => $expectedSecond] as $yearRead => $expected) {

				$report = BeneficiaryLib::getByYear($yearRead);
				$groups = $report['beneficiaries'][$eThirdParty['id']]['groups'] ?? [];

				$this->assertEquals($expected, round($report['beneficiaries'][$eThirdParty['id']]['total'] ?? 0.0, 2), $case.', '.$yearRead);
				$this->assertEquals([], array_filter($groups, fn(float $amount) => $amount < 0.0), $case.', '.$yearRead.', aucune nature négative');
				$this->assertEquals(
					array_map(fn(float $amount) => ['thirdParty' => $eThirdParty['id'], 'amount' => $amount], $otherNature),
					$report['creditNoteOtherNature'],
					$case.', '.$yearRead.', avoir déduit d\'une autre nature'
				);

			}

			$year += 3;

		}

	}

	/**
	 * Un exercice d'avant qui recoupe l'année lue, du 1er juillet au 30 juin, et un avoir resté ouvert à sa clôture, daté
	 * dans l'année : la part de la facture que l'avoir éteint n'est pas impayée, et l'avoir éteint n'est pas une facture
	 * due. 1 000 € au 6226, 3 000 € au 6061 et un avoir de 200 € au 6226, sans lettrage.
	 */
	public function testAccrualOpeningCreditNoteNotUnpaid(): void {

		$year = 2034;

		foreach([
			'réglé en entier à l\'à-nouveau' => [3800.00, 800.00, []],
			'rien de réglé' => [0.00, 0.00, [800.00]],
		] as $case => [$payment, $expectedTotal, $expectedUnpaid]) {

			$eFinancialYearPrevious = $this->createFinancialYear(($year - 1).'-07-01', $year.'-06-30', \financialYear\FinancialYear::ACCRUAL);
			$eFinancialYear = $this->createFinancialYear($year.'-07-01', ($year + 1).'-06-30', \financialYear\FinancialYear::ACCRUAL);
			$eThirdParty = $this->createThirdParty('Cabinet');

			$this->createInvoice($eFinancialYearPrevious, $year.'-03-10', '62260000', 1000.00, $eThirdParty);
			$this->createInvoice($eFinancialYearPrevious, $year.'-03-10', '60610000', 3000.00, $eThirdParty);

			$hash = $this->hash();
			$this->createLine($eFinancialYearPrevious, $hash, $year.'-05-10', '62260000', \journal\Operation::CREDIT, 200.00, $eThirdParty);
			$this->createLine($eFinancialYearPrevious, $hash, $year.'-05-10', '40100000', \journal\Operation::DEBIT, 200.00, $eThirdParty);

			$this->createLine($eFinancialYear, $this->hash(), $year.'-07-01', '40100000', \journal\Operation::CREDIT, 3800.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'ZK']);

			if($payment > 0.0) {
				$this->createPayment($eFinancialYear, $year.'-09-15', $payment, $eThirdParty, 'ZK');
			}

			$report = BeneficiaryLib::getByYear($year);

			$this->assertEquals($expectedTotal, round($report['beneficiaries'][$eThirdParty['id']]['total'] ?? 0.0, 2), $case.', honoraires réglés');
			$this->assertEquals($expectedUnpaid, array_column($report['unpaid'], 'amount'), $case.', ni la part éteinte par l\'avoir ni l\'avoir parmi les factures non réglées');

			$year += 3;

		}

	}

	/**
	 * Un avoir désigne la facture de son groupe de lettrage, celui que `PaymentLib` lit : même code, même compte
	 * fournisseur. Le même code sur un autre sous-compte 401 ne désigne rien. 1 000 € au 6226 et un avoir de 200 € au
	 * 6226 lettrés ZJ au 401, 3 000 € au 6061 plus anciens lettrés ZJ au 4011, réglés par 3 800 €.
	 */
	public function testAccrualOpeningCreditNoteDesignatedBySupplierAccount(): void {

		$eFinancialYearPrevious = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eFinancialYear = $this->createFinancialYear('2032-01-01', '2032-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Cabinet');

		$this->createInvoice($eFinancialYearPrevious, '2031-06-10', '62260000', 1000.00, $eThirdParty, lettering: 'ZJ');

		$hash = $this->hash();
		$this->createLine($eFinancialYearPrevious, $hash, '2031-03-10', '60610000', \journal\Operation::DEBIT, 3000.00, $eThirdParty);
		$this->createLine($eFinancialYearPrevious, $hash, '2031-03-10', '40110000', \journal\Operation::CREDIT, 3000.00, $eThirdParty, ['lettering' => 'ZJ']);

		$hash = $this->hash();
		$this->createLine($eFinancialYearPrevious, $hash, '2031-11-10', '62260000', \journal\Operation::CREDIT, 200.00, $eThirdParty);
		$this->createLine($eFinancialYearPrevious, $hash, '2031-11-10', '40100000', \journal\Operation::DEBIT, 200.00, $eThirdParty, ['lettering' => 'ZJ']);

		$this->createLine($eFinancialYear, $this->hash(), '2032-01-01', '40100000', \journal\Operation::CREDIT, 3800.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'ZL']);
		$this->createPayment($eFinancialYear, '2032-02-15', 3800.00, $eThirdParty, 'ZL');

		$report = BeneficiaryLib::getByYear(2032);

		$this->assertEquals(800.00, round($report['beneficiaries'][$eThirdParty['id']]['total'], 2), 'l\'avoir se déduit de la facture d\'honoraires de son groupe, pas de l\'achat plus ancien au 4011');
		$this->assertEquals([], $report['creditNoteOtherNature'], 'l\'avoir désigne sa facture');

	}

	/**
	 * Un à-nouveau de 4 000 € dont l'exercice d'avant ne retrouve que 3 000 € de factures : la part versée au-delà ne se
	 * perd pas, elle va au Contrôle.
	 */
	public function testAccrualOpeningBeyondInvoices(): void {

		$eFinancialYearPrevious = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eFinancialYear = $this->createFinancialYear('2032-01-01', '2032-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Avocat');

		$this->createInvoice($eFinancialYearPrevious, '2031-11-10', '62260000', 3000.00, $eThirdParty);

		$this->createLine($eFinancialYear, $this->hash(), '2032-01-01', '40100000', \journal\Operation::CREDIT, 4000.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'ZF']);
		$this->createPayment($eFinancialYear, '2032-02-15', 4000.00, $eThirdParty, 'ZF');

		$report = BeneficiaryLib::getByYear(2032);

		$this->assertEquals(3000.00, round($report['beneficiaries'][$eThirdParty['id']]['total'], 2), 'la facture retrouvée');
		$this->assertEquals([['thirdParty' => $eThirdParty['id'], 'amount' => 1000.00]], $report['openingUnallocated'], 'le reste au Contrôle');

		// Lu depuis l'exercice d'avant, quand il recoupe l'année : un exercice du 1er juillet au 30 juin
		$eFinancialYearPrevious = $this->createFinancialYear('2033-07-01', '2034-06-30', \financialYear\FinancialYear::ACCRUAL);
		$eFinancialYear = $this->createFinancialYear('2034-07-01', '2035-06-30', \financialYear\FinancialYear::ACCRUAL);

		$this->createInvoice($eFinancialYearPrevious, '2034-03-10', '62260000', 3000.00, $eThirdParty);

		$this->createLine($eFinancialYear, $this->hash(), '2034-07-01', '40100000', \journal\Operation::CREDIT, 4000.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'ZG']);
		$this->createPayment($eFinancialYear, '2034-09-15', 4000.00, $eThirdParty, 'ZG');

		$report = BeneficiaryLib::getByYear(2034);

		$this->assertEquals(3000.00, round($report['beneficiaries'][$eThirdParty['id']]['total'], 2), 'la facture retrouvée, exercice à cheval');
		$this->assertEquals([['thirdParty' => $eThirdParty['id'], 'amount' => 1000.00]], $report['openingUnallocated'], 'le reste au Contrôle, exercice à cheval');

	}

	/**
	 * Un exercice à l'engagement suivi d'un exercice de trésorerie : rien ne date le règlement de ce qui restait dû,
	 * qui se montre au Contrôle l'année où le second commence.
	 */
	public function testAccrualThenCashOpenSignalled(): void {

		$eFinancialYearPrevious = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$this->createFinancialYear('2032-01-01', '2032-12-31', \financialYear\FinancialYear::CASH);
		$eThirdParty = $this->createThirdParty('Avocat');

		$this->createInvoice($eFinancialYearPrevious, '2031-11-10', '62260000', 1000.00, $eThirdParty, vat: 200.00);
		$this->createInvoice($eFinancialYearPrevious, '2031-11-20', '62260000', 500.00, $eThirdParty, paymentDate: '2031-12-01');

		$this->assertEquals([1200.00], array_column(BeneficiaryLib::getByYear(2032)['openFromAccrual'], 'amount'), 'la facture restée due, pas celle réglée');
		$this->assertEquals([], BeneficiaryLib::getByYear(2033)['openFromAccrual'], 'une seule fois, l\'année où la trésorerie commence');

	}

	public function testAccrualWithoutPaymentDate(): void {

		$eFinancialYear = $this->createFinancialYear('2031-01-01', '2031-12-31', \financialYear\FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Avocat');

		$this->createInvoice($eFinancialYear, '2031-03-15', '62260000', 3000.00, $eThirdParty);

		$report = BeneficiaryLib::getByYear(2031);

		$this->assertFalse(array_key_exists($eThirdParty['id'], $report['beneficiaries']), 'ni lettrage ni date de règlement, rien de payé');
		$this->assertEquals([3000.00], array_column($report['unpaid'], 'amount'), 'hors du total, à dater');

	}

	/**
	 * Un exercice du décor, du régime demandé. Hors `FinancialYearLib::create()` et hors `build()` : le Lib écrirait au
	 * journal de sécurité et sèmerait les trames que le relevé ne lit pas, et build() refuserait un exercice de plus de
	 * l'année en cours ; le régime fiscal et la catégorie sont recopiés du dernier exercice de la structure, qui a passé
	 * build().
	 */
	private function createFinancialYear(string $startDate, string $endDate, string $accountingType, string $accountingMode = \financialYear\FinancialYear::ACCOUNTING, string $plan = \financialYear\FinancialYear::AGRICULTURAL): \financialYear\FinancialYear {

		$eFinancialYearLast = \financialYear\FinancialYearLib::getLastFinancialYear();

		$eFinancialYear = new \financialYear\FinancialYear([
			'startDate' => $startDate,
			'endDate' => $endDate,
			'status' => \financialYear\FinancialYear::OPEN,
			'accountingType' => ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? \financialYear\FinancialYear::CASH : $accountingType,
			'accountingMode' => $accountingMode,
			'plan' => $plan,
		] + $eFinancialYearLast->extracts(['taxSystem', 'legalCategory']));

		\financialYear\FinancialYear::model()->insert($eFinancialYear);

		return \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => $name.' '.uniqid()]);

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return \thirdParty\ThirdPartyLib::getById($eThirdParty['id']);

	}

	private function hash(): string {
		return \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
	}

	/**
	 * Une charge payée à sa date, sans compte fournisseur, et sa TVA liée.
	 *
	 * @param array $vat [compte => montant]
	 */
	private function createCharge(\financialYear\FinancialYear $eFinancialYear, string $date, string $accountLabel, float $amount, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty(), array $vat = []): string {

		$hash = $this->hash();

		$eOperation = $this->createLine($eFinancialYear, $hash, $date, $accountLabel, \journal\Operation::DEBIT, $amount, $eThirdParty);

		foreach($vat as $accountLabelVat => $amountVat) {
			$this->createLine($eFinancialYear, $hash, $date, $accountLabelVat, \journal\Operation::DEBIT, $amountVat, new \thirdParty\ThirdParty(), ['operation' => $eOperation]);
		}

		$this->createLine($eFinancialYear, $hash, $date, '51200000', \journal\Operation::CREDIT, $amount + array_sum($vat), new \thirdParty\ThirdParty());

		return $hash;

	}

	/** Une facture à l'engagement : la charge, sa TVA, et le crédit du compte fournisseur, lettré ou daté. */
	private function createInvoice(\financialYear\FinancialYear $eFinancialYear, string $date, string $accountLabel, float $amount, \thirdParty\ThirdParty $eThirdParty, float $vat = 0.0, ?string $lettering = NULL, ?string $paymentDate = NULL, ?float $supplier = NULL): string {

		$hash = $this->hash();

		$eOperation = $this->createLine($eFinancialYear, $hash, $date, $accountLabel, \journal\Operation::DEBIT, $amount, $eThirdParty);

		if($vat > 0.0) {
			$this->createLine($eFinancialYear, $hash, $date, '44566000', \journal\Operation::DEBIT, $vat, new \thirdParty\ThirdParty(), ['operation' => $eOperation]);
		}

		$this->createLine($eFinancialYear, $hash, $date, '40100000', \journal\Operation::CREDIT, $supplier ?? ($amount + $vat), $eThirdParty, ['lettering' => $lettering, 'paymentDate' => $paymentDate]);

		return $hash;

	}

	private function createPayment(\financialYear\FinancialYear $eFinancialYear, string $date, float $amount, \thirdParty\ThirdParty $eThirdParty, string $lettering): void {

		$hash = $this->hash();

		$this->createLine($eFinancialYear, $hash, $date, '40100000', \journal\Operation::DEBIT, $amount, $eThirdParty, ['lettering' => $lettering]);
		$this->createLine($eFinancialYear, $hash, $date, '51200000', \journal\Operation::CREDIT, $amount, new \thirdParty\ThirdParty());

	}

	/**
	 * Une ligne d'écriture. Hors `OperationLib::create()` et hors `build()` : le relevé ne lit que le compte, le tiers,
	 * la date, le montant, le lettrage et le lien de TVA, et build() refuserait une date d'un exercice du décor qui n'est
	 * pas celui du jour, un à-nouveau et un lettrage posés à la main.
	 */
	private function createLine(\financialYear\FinancialYear $eFinancialYear, string $hash, string $date, string $accountLabel, string $type, float $amount, \thirdParty\ThirdParty $eThirdParty, array $values = []): \journal\Operation {

		$eOperation = new \journal\Operation($values + [
			'hash' => $hash,
			'financialYear' => $eFinancialYear,
			'accountNumber' => rtrim($accountLabel, '0'),
			'accountLabel' => $accountLabel,
			'thirdParty' => $eThirdParty->empty() ? NULL : $eThirdParty,
			'date' => $date,
			'description' => 'TEST '.$accountLabel,
			'amount' => round($amount, 2),
			'type' => $type,
			'isOpening' => FALSE,
			'operation' => NULL,
			'lettering' => NULL,
			'paymentDate' => NULL,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;

	}

}
?>
