<?php
namespace financialYear;

/**
 * Les points de registre du troisième lot de la clôture : les honoraires à déclarer, les comptes
 * exceptionnels que le règlement ANC 2022-06 retire du plan, les immobilisations à confirmer présentes,
 * les provisions pour risques et les provisions réglementées, et l'aide des tiers en retard.
 * ClosingLib::getChecksData() les lit sur le décor F1, dont l'exercice du jour ne porte aucune écriture :
 * les écritures et les fiches posées ici sont les seules que les points voient.
 *
 * Lancement : dev/test package=financialYear file=ClosingRegister3
 */
class ClosingRegister3Test extends \preaccounting\FecFixtureTest {

	/** L'assujettissement mémoïsé avant que setHasVat() le change, rendu en fin de cas. */
	private ?bool $hasVatSaved = NULL;

	public function tearDown(): void {

		if($this->hasVatSaved !== NULL) {
			\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVatSaved;
			$this->hasVatSaved = NULL;
		}

		parent::tearDown();

	}

	/**
	 * Le point compte, par le relevé de l'année civile, les bénéficiaires au-delà du seuil, toutes natures
	 * additionnées, 6227 compris : 2 400 € tout rond ne lèvent rien, 2 400,01 € d'honoraires et de frais d'actes
	 * lèvent le point. Les écritures sans tiers, qui passent le seuil avec le notaire, se signalent à part. Le point
	 * vaut dans les quatre régimes.
	 */
	public function testFeesAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eThirdPartyBelow = $this->createThirdParty('Notaire du décor');
		$eThirdPartyAbove = $this->createThirdParty('Avocat du décor');

		$this->createOperations([
			['6226', \journal\Operation::DEBIT, 2400.00, $eThirdPartyBelow],
			['6226', \journal\Operation::DEBIT, 1500.00, $eThirdPartyAbove],
			['6227', \journal\Operation::DEBIT, 900.01, $eThirdPartyAbove],
			['6228', \journal\Operation::DEBIT, 2500.00],
		]);

		$financialYear = $this->getFinancialYear()['id'];

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eThirdPartyAbove, $financialYear) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[, $checks] = $this->getChecks();

			$accounts = $checks['fees']['years'][$this->getYear()]['accounts'] ?? [];

			$this->assertEquals(
				[ClosingLib::STATUS_WATCH, [$this->getYear() => ['beneficiaries' => 1, 'retained' => 1, 'total' => 2400.01, 'setAside' => 0.0, 'withoutThirdParty' => ['operations' => 1, 'total' => 2500.0, 'setAside' => 0.0, 'financialYears' => [[$financialYear, 1, ['6228' => 1]]]], 'paymentProviders' => [], 'deeds' => TRUE]]],
				[$checks['fees']['status'], array_map(fn(array $year) => array_diff_key($year, ['accounts' => TRUE]), $this->readFees($checks['fees']['years']))],
				$label.' : l\'avocat à 2 400,01 € avec son 6227, pas le notaire à 2 400 €, et les écritures sans tiers à part'
			);

			$this->assertEquals(
				[[$eThirdPartyAbove['id'], '62260000, 62270000', 2, 2400.01]],
				array_map(fn(array $line) => [$line['eThirdParty']['id'], $line['accountLabels'], $line['operations'], $line['total']], $accounts),
				$label.' : la ligne de l\'avocat, que le bouton « Voir » ouvre au grand livre'
			);

		});

	}

	/** Quand seules des écritures sans tiers lèvent le point, il demande de les rattacher. */
	public function testFeesWithoutThirdPartyOnly(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createOperations([
			['6226', \journal\Operation::DEBIT, 1500.00],
			['6226', \journal\Operation::DEBIT, 1000.00],
		]);

		[, $checks] = $this->getChecks();

		$this->assertEquals([$this->getYear() => ['beneficiaries' => 0, 'retained' => 0, 'total' => 0.0, 'setAside' => 0.0, 'accounts' => [], 'withoutThirdParty' => ['operations' => 2, 'total' => 2500.0, 'setAside' => 0.0, 'financialYears' => [[$this->getFinancialYear()['id'], 2, ['6226' => 2]]]], 'paymentProviders' => [], 'deeds' => FALSE]], $this->readFees($checks['fees']['years']), 'aucun bénéficiaire nommé, deux écritures sans tiers');
		$this->assertEquals("Rattacher 2 écritures d'honoraires, de commissions ou de frais d'actes à leur bénéficiaire", FinancialYearUi::getCheckTitle($checks['fees'], $this->getFinancialYear()), 'le titre de la planche, scène hon-b-5642, qui nomme ce que les comptes lus portent');

	}

	/**
	 * Les écritures sans tiers se comptent avec le bénéficiaire nommé le plus proche du seuil : 2 000 €
	 * nommés et 400 € sans tiers font 2 400 € tout rond et ne lèvent rien.
	 */
	public function testFeesSilentAtThreshold(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createOperations([
			['6226', \journal\Operation::DEBIT, 2000.00, $this->createThirdParty('Notaire du décor')],
			['6226', \journal\Operation::DEBIT, 1500.00, $this->createThirdParty('Huissier du décor')],
			['6226', \journal\Operation::DEBIT, 400.00],
		]);

		[, $checks] = $this->getChecks();

		$this->assertFalse(isset($checks['fees']), '2 000 € nommés et 400 € sans tiers restent au seuil');

	}

	/**
	 * 1 000 € sans tiers, qui ne passent pas le seuil seuls, le font passer au notaire à 2 000 € : ils
	 * pourraient être à lui.
	 */
	public function testFeesWithoutThirdPartyAddedToTheClosest(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createOperations([
			['6226', \journal\Operation::DEBIT, 2000.00, $this->createThirdParty('Notaire du décor')],
			['6226', \journal\Operation::DEBIT, 1000.00],
		]);

		[, $checks] = $this->getChecks();

		$this->assertEquals([$this->getYear() => ['beneficiaries' => 0, 'retained' => 0, 'total' => 0.0, 'setAside' => 0.0, 'accounts' => [], 'withoutThirdParty' => ['operations' => 1, 'total' => 1000.0, 'setAside' => 0.0, 'financialYears' => [[$this->getFinancialYear()['id'], 1, ['6226' => 1]]]], 'paymentProviders' => [], 'deeds' => FALSE]], $this->readFees($checks['fees']['years']), 'le notaire reste sous le seuil, les écritures sans tiers demandent leur bénéficiaire');

	}

	/** Une écriture sans tiers rattachée à son bénéficiaire change la signature, et la coche tombe. */
	public function testFeesSignatureFollowsTheLinesWithoutThirdParty(): void {

		$check = ['key' => 'fees', 'years' => [2026 => ['beneficiaries' => 1, 'total' => 3000.0, 'setAside' => 0.0, 'accounts' => [], 'withoutThirdParty' => ['operations' => 2, 'total' => 2500.0, 'setAside' => 0.0], 'paymentProviders' => []]]];
		$checkAttached = ['key' => 'fees', 'years' => [2026 => ['beneficiaries' => 1, 'total' => 3000.0, 'setAside' => 0.0, 'accounts' => [], 'withoutThirdParty' => ['operations' => 1, 'total' => 2450.0, 'setAside' => 0.0], 'paymentProviders' => []]]];
		$checkSetAside = ['key' => 'fees', 'years' => [2026 => ['beneficiaries' => 1, 'total' => 3000.0, 'setAside' => 800.0, 'accounts' => [], 'withoutThirdParty' => ['operations' => 2, 'total' => 2500.0, 'setAside' => 0.0], 'paymentProviders' => []]]];
		$checkWithoutThirdPartySettled = ['key' => 'fees', 'years' => [2026 => ['beneficiaries' => 1, 'total' => 3000.0, 'setAside' => 0.0, 'accounts' => [], 'withoutThirdParty' => ['operations' => 2, 'total' => 2000.0, 'setAside' => 500.0], 'paymentProviders' => []]]];
		$checkPaymentProvider = ['key' => 'fees', 'years' => [2026 => ['beneficiaries' => 1, 'total' => 3000.0, 'setAside' => 0.0, 'accounts' => [], 'withoutThirdParty' => ['operations' => 2, 'total' => 2500.0, 'setAside' => 0.0], 'paymentProviders' => [['eThirdParty' => new \thirdParty\ThirdParty(['id' => 30]), 'operations' => 12, 'total' => 2600.0]]]]];

		$this->assertEquals(['total' => 5500, 'lines' => 3, 'setAside' => 0, 'otherNature' => 0, 'paymentProvider' => 0], ClosingLib::getCheckSignature($check), 'le bénéficiaire et les deux écritures sans tiers');
		$this->assertTrue(ClosingLib::hasSignatureChanged(ClosingLib::getCheckSignature($check), ClosingLib::getCheckSignature($checkAttached)), 'une écriture rattachée rouvre le point');
		$this->assertTrue(ClosingLib::hasSignatureChanged(ClosingLib::getCheckSignature($check), ClosingLib::getCheckSignature($checkSetAside)), 'un montant mis de côté qui change rouvre le point');
		$this->assertTrue(ClosingLib::hasSignatureChanged(ClosingLib::getCheckSignature($check), ClosingLib::getCheckSignature($checkWithoutThirdPartySettled)), 'une écriture sans tiers qui passe du payé au mis de côté rouvre le point');
		$this->assertTrue(ClosingLib::hasSignatureChanged(ClosingLib::getCheckSignature($check), ClosingLib::getCheckSignature($checkPaymentProvider)), 'un prestataire de paiement au-delà du seuil rouvre le point');

	}

	/**
	 * Le cas de la 3994 : une facture de 3 050 € sans date de règlement, puis lettrée à son règlement. Le montant passe du
	 * mis de côté au payé sans changer leur somme ni le nombre de tiers, et le tiers passe au-delà du seuil : la coche
	 * posée sur « peut dépasser » tombe. Une part d'avoir d'une autre nature qui change la fait tomber aussi.
	 */
	public function testFeesSignatureFollowsTheSettlement(): void {

		$line = ['eThirdParty' => new \thirdParty\ThirdParty(['id' => 26]), 'accountLabels' => '62260000', 'operations' => 1, 'total' => 0.0, 'unpaid' => 3050.0, 'opening' => 0.0, 'otherNature' => 0.0];

		$checkUnpaid = ['key' => 'fees', 'years' => [2026 => ['beneficiaries' => 1, 'retained' => 0, 'total' => 0.0, 'setAside' => 3050.0, 'accounts' => [$line], 'withoutThirdParty' => NULL, 'paymentProviders' => []]]];
		$checkSettled = ['key' => 'fees', 'years' => [2026 => ['beneficiaries' => 1, 'retained' => 1, 'total' => 3050.0, 'setAside' => 0.0, 'accounts' => [['total' => 3050.0, 'unpaid' => 0.0] + $line], 'withoutThirdParty' => NULL, 'paymentProviders' => []]]];
		$checkOtherNature = ['key' => 'fees', 'years' => [2026 => ['beneficiaries' => 1, 'retained' => 0, 'total' => 0.0, 'setAside' => 3050.0, 'accounts' => [['otherNature' => 120.0] + $line], 'withoutThirdParty' => NULL, 'paymentProviders' => []]]];

		$this->assertTrue(ClosingLib::hasSignatureChanged(ClosingLib::getCheckSignature($checkUnpaid), ClosingLib::getCheckSignature($checkSettled)), 'la facture réglée rouvre le point');
		$this->assertTrue(ClosingLib::hasSignatureChanged(ClosingLib::getCheckSignature($checkUnpaid), ClosingLib::getCheckSignature($checkOtherNature)), 'une part d\'avoir d\'une autre nature qui change rouvre le point');

	}

	/**
	 * Une facture à l'engagement réglée en banque sans lettrage : le relevé ne la compte pas comme payée, et le point
	 * montre quand même le tiers, à 0 € payé et avec la facture sans date de règlement à part. Le cas mesuré sur la 3994
	 * le 01/12/2026 : 3 050 € au 6226 le 28/08, 300 € réglés le 04/09 sans lettrage.
	 */
	public function testFeesInvoiceSettledWithoutLettering(): void {

		$eFinancialYear = $this->createFeesFinancialYear('2031-01-01', '2031-12-31', FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Avocat du décor');

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2031-08-28', '62260000', \journal\Operation::DEBIT, 3050.00, $eThirdParty);
		$this->createFeesLine($eFinancialYear, $hash, '2031-08-28', '40100000', \journal\Operation::CREDIT, 3050.00, $eThirdParty);

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2031-09-04', '40100000', \journal\Operation::DEBIT, 300.00, $eThirdParty);
		$this->createFeesLine($eFinancialYear, $hash, '2031-09-04', '51200000', \journal\Operation::CREDIT, 300.00, new \thirdParty\ThirdParty());

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			[1, 0, 0.0, 3050.0, [[$eThirdParty['id'], 0.0, 3050.0, 0.0]]],
			[$fees[2031]['beneficiaries'] ?? NULL, $fees[2031]['retained'] ?? NULL, $fees[2031]['total'] ?? NULL, $fees[2031]['setAside'] ?? NULL, array_map(fn(array $line) => [$line['eThirdParty']['id'], $line['total'], $line['unpaid'], $line['opening']], $fees[2031]['accounts'] ?? [])],
			'le tiers est montré, rien de payé, la facture sans date de règlement à part'
		);

		$this->assertEquals("Vérifier un tiers dont les honoraires, commissions ou frais d'actes peuvent dépasser ".\util\TextUi::money(\fees\FeesSetting::THRESHOLD, precision: 0), FinancialYearUi::getCheckTitle(['key' => 'fees', 'status' => ClosingLib::STATUS_WATCH, 'years' => $fees], $eFinancialYear), 'le titre ne dit pas que le seuil est passé');

	}

	/**
	 * Un à-nouveau réglé dans l'année sans exercice d'avant tenu dans le logiciel : 500 € payés et 2 000 € réglés sur
	 * l'à-nouveau passent le seuil ensemble, et le point montre le tiers, les deux montants séparés.
	 */
	public function testFeesOpeningSettledWithoutPreviousYear(): void {

		$eFinancialYear = $this->createFeesFinancialYear('2032-01-01', '2032-12-31', FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Expert du décor');

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2032-03-01', '62260000', \journal\Operation::DEBIT, 500.00, $eThirdParty);
		$this->createFeesLine($eFinancialYear, $hash, '2032-03-01', '51200000', \journal\Operation::CREDIT, 500.00, new \thirdParty\ThirdParty());

		$this->createFeesLine($eFinancialYear, $this->createFeesHash(), '2032-01-01', '40100000', \journal\Operation::CREDIT, 2000.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'AF']);

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2032-02-15', '40100000', \journal\Operation::DEBIT, 2000.00, $eThirdParty, ['lettering' => 'AF']);
		$this->createFeesLine($eFinancialYear, $hash, '2032-02-15', '51200000', \journal\Operation::CREDIT, 2000.00, new \thirdParty\ThirdParty());

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			[[$eThirdParty['id'], 500.0, 0.0, 2000.0]],
			array_map(fn(array $line) => [$line['eThirdParty']['id'], $line['total'], $line['unpaid'], $line['opening']], $fees[2032]['accounts'] ?? []),
			'500 € payés et 2 000 € réglés sur l\'à-nouveau, montrés séparément'
		);

	}

	/**
	 * Un exercice à l'engagement suivi d'un exercice de trésorerie : la facture restée due à la clôture n'a pas de date
	 * de règlement, et elle fait passer le seuil au tiers payé de 100 € l'année suivante.
	 */
	public function testFeesAccrualThenCash(): void {

		$eFinancialYearPrevious = $this->createFeesFinancialYear('2031-01-01', '2031-12-31', FinancialYear::ACCRUAL);
		$eFinancialYear = $this->createFeesFinancialYear('2032-01-01', '2032-12-31', FinancialYear::CASH);
		$eThirdParty = $this->createThirdParty('Architecte du décor');

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYearPrevious, $hash, '2031-11-10', '62260000', \journal\Operation::DEBIT, 2000.00, $eThirdParty);
		$this->createFeesLine($eFinancialYearPrevious, $hash, '2031-11-10', '40100000', \journal\Operation::CREDIT, 2000.00, $eThirdParty);

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2032-04-01', '62260000', \journal\Operation::DEBIT, 450.00, $eThirdParty);
		$this->createFeesLine($eFinancialYear, $hash, '2032-04-01', '51200000', \journal\Operation::CREDIT, 450.00, new \thirdParty\ThirdParty());

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			[[$eThirdParty['id'], 450.0, 2000.0, 0.0]],
			array_map(fn(array $line) => [$line['eThirdParty']['id'], $line['total'], $line['unpaid'], $line['opening']], $fees[2032]['accounts'] ?? []),
			'450 € payés en 2032, la facture de 2031 restée due montrée à part'
		);

	}

	/**
	 * Une facture d'honoraires sans tiers, à l'engagement, que rien ne règle : le relevé la met de côté, et elle lève le
	 * bloc des écritures sans tiers, rien payé et son montant à part. Le cas mesuré sur la 368 le 01/12/2026 : 8 lignes
	 * au 6226 sans tiers, sans lettrage ni date de règlement, que le point taisait.
	 */
	public function testFeesWithoutThirdPartyUnpaid(): void {

		$eFinancialYear = $this->createFeesFinancialYear('2031-01-01', '2031-12-31', FinancialYear::ACCRUAL);

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2031-05-12', '62260000', \journal\Operation::DEBIT, 2600.00, new \thirdParty\ThirdParty());
		$this->createFeesLine($eFinancialYear, $hash, '2031-05-12', '40100000', \journal\Operation::CREDIT, 2600.00, new \thirdParty\ThirdParty());

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			['operations' => 1, 'total' => 0.0, 'setAside' => 2600.0, 'financialYears' => [[$eFinancialYear['id'], 1, ['6226' => 1]]]],
			$this->readFees($fees)[2031]['withoutThirdParty'] ?? NULL,
			'la facture sans tiers ni règlement lève le bloc, son montant à part du payé'
		);

		$this->assertEquals("Rattacher une écriture d'honoraires, de commissions ou de frais d'actes à son bénéficiaire", FinancialYearUi::getCheckTitle(['key' => 'fees', 'status' => ClosingLib::STATUS_WATCH, 'years' => $fees], $eFinancialYear), 'le titre demande de la rattacher');

	}

	/**
	 * Les commissions d'un prestataire de paiement au-delà du seuil sont montrées à part, sans entrer dans le tableau :
	 * aucun texte lu ne dit si elles relèvent de l'article 240. Un prestataire sous le seuil reste tu.
	 */
	public function testFeesPaymentProvider(): void {

		$eFinancialYear = $this->createFeesFinancialYear('2033-01-01', '2033-12-31', FinancialYear::CASH);

		$eThirdPartySumUp = \thirdParty\ThirdPartyLib::getOrCreateByName(\cash\CashSetting::getThirdPartyName(\cash\Transaction::SUMUP));
		$eThirdPartyStripe = \thirdParty\ThirdPartyLib::getOrCreateByName(\cash\CashSetting::getThirdPartyName(\cash\Transaction::STRIPE));

		foreach([[$eThirdPartySumUp, '2033-03-31', 1300.00], [$eThirdPartySumUp, '2033-06-30', 1200.00], [$eThirdPartyStripe, '2033-06-30', 900.00]] as [$eThirdParty, $date, $amount]) {
			$hash = $this->createFeesHash();
			$this->createFeesLine($eFinancialYear, $hash, $date, '62220000', \journal\Operation::DEBIT, $amount, $eThirdParty);
			$this->createFeesLine($eFinancialYear, $hash, $date, '51200000', \journal\Operation::CREDIT, $amount, new \thirdParty\ThirdParty());
		}

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			[0, NULL, [[$eThirdPartySumUp['id'], 2, 2500.0]]],
			[$fees[2033]['beneficiaries'] ?? NULL, $fees[2033]['withoutThirdParty'] ?? NULL, array_map(fn(array $line) => [$line['eThirdParty']['id'], $line['operations'], $line['total']], $fees[2033]['paymentProviders'] ?? [])],
			'SumUp à 2 500 € montré à part, Stripe à 900 € tu, aucun bénéficiaire'
		);

		$this->assertEquals("Vérifier les commissions d'un prestataire de paiement au-delà de ".\util\TextUi::money(\fees\FeesSetting::THRESHOLD, precision: 0), FinancialYearUi::getCheckTitle(['key' => 'fees', 'status' => ClosingLib::STATUS_WATCH, 'years' => $fees], $eFinancialYear), 'le titre ne dit pas qu\'il se déclare');

	}

	/**
	 * Un avoir d'achat resté ouvert, qui ne désigne pas sa facture, se déduit de la dette d'honoraires plus ancienne du
	 * même tiers et baisse ce qui lui est payé : 2 500 € d'honoraires, 200 € d'avoir sur des fournitures, 2 300 € réglés
	 * sur l'à-nouveau. Le payé seul (2 300 €) reste sous le seuil, la part d'avoir l'y fait passer : le tiers est montré,
	 * sans compter parmi ceux que le payé fait passer.
	 */
	public function testFeesCreditNoteOtherNatureShowsTheThirdParty(): void {

		$eFinancialYearPrevious = $this->createFeesFinancialYear('2035-01-01', '2035-12-31', FinancialYear::ACCRUAL);
		$eFinancialYear = $this->createFeesFinancialYear('2036-01-01', '2036-12-31', FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Cabinet du décor');

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYearPrevious, $hash, '2035-03-10', '62260000', \journal\Operation::DEBIT, 2500.00, $eThirdParty);
		$this->createFeesLine($eFinancialYearPrevious, $hash, '2035-03-10', '40100000', \journal\Operation::CREDIT, 2500.00, $eThirdParty);

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYearPrevious, $hash, '2035-11-10', '60610000', \journal\Operation::CREDIT, 200.00, $eThirdParty);
		$this->createFeesLine($eFinancialYearPrevious, $hash, '2035-11-10', '40100000', \journal\Operation::DEBIT, 200.00, $eThirdParty);

		$this->createFeesLine($eFinancialYear, $this->createFeesHash(), '2036-01-01', '40100000', \journal\Operation::CREDIT, 2300.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'ZI']);

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2036-02-15', '40100000', \journal\Operation::DEBIT, 2300.00, $eThirdParty, ['lettering' => 'ZI']);
		$this->createFeesLine($eFinancialYear, $hash, '2036-02-15', '51200000', \journal\Operation::CREDIT, 2300.00, new \thirdParty\ThirdParty());

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			[1, 0, [[$eThirdParty['id'], 2300.0, 0.0, 0.0, 200.0]]],
			[$fees[2036]['beneficiaries'] ?? NULL, $fees[2036]['retained'] ?? NULL, array_map(fn(array $line) => [$line['eThirdParty']['id'], $line['total'], $line['unpaid'], $line['opening'], $line['otherNature']], $fees[2036]['accounts'] ?? [])],
			'2 300 € payés et 200 € d\'avoir d\'une autre nature passent le seuil ensemble, le tiers est montré sans être retenu'
		);

	}

	/**
	 * Un avoir de fournitures sans désignation éteint à lui seul la dette d'honoraires : 2 500 € d'honoraires, 3 000 €
	 * de fournitures, 2 500 € d'avoir, 3 000 € réglés sur l'à-nouveau. Le relevé ne compte rien de payé au tiers et met
	 * les 2 500 € de côté : le tiers n'a que cette part, et le point le montre quand même, sans le retenir.
	 */
	public function testFeesCreditNoteOtherNatureAloneShowsTheThirdParty(): void {

		$eFinancialYearPrevious = $this->createFeesFinancialYear('2045-01-01', '2045-12-31', FinancialYear::ACCRUAL);
		$eFinancialYear = $this->createFeesFinancialYear('2046-01-01', '2046-12-31', FinancialYear::ACCRUAL);
		$eThirdParty = $this->createThirdParty('Conseil du décor');

		foreach([['2045-03-10', '62260000', 2500.00], ['2045-06-10', '60610000', 3000.00]] as [$date, $accountLabel, $amount]) {
			$hash = $this->createFeesHash();
			$this->createFeesLine($eFinancialYearPrevious, $hash, $date, $accountLabel, \journal\Operation::DEBIT, $amount, $eThirdParty);
			$this->createFeesLine($eFinancialYearPrevious, $hash, $date, '40100000', \journal\Operation::CREDIT, $amount, $eThirdParty);
		}

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYearPrevious, $hash, '2045-11-10', '60610000', \journal\Operation::CREDIT, 2500.00, $eThirdParty);
		$this->createFeesLine($eFinancialYearPrevious, $hash, '2045-11-10', '40100000', \journal\Operation::DEBIT, 2500.00, $eThirdParty);

		$this->createFeesLine($eFinancialYear, $this->createFeesHash(), '2046-01-01', '40100000', \journal\Operation::CREDIT, 3000.00, $eThirdParty, ['isOpening' => TRUE, 'lettering' => 'ZJ']);

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2046-02-15', '40100000', \journal\Operation::DEBIT, 3000.00, $eThirdParty, ['lettering' => 'ZJ']);
		$this->createFeesLine($eFinancialYear, $hash, '2046-02-15', '51200000', \journal\Operation::CREDIT, 3000.00, new \thirdParty\ThirdParty());

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			[1, 0, [[$eThirdParty['id'], 0.0, 0.0, 0.0, 2500.0]]],
			[$fees[2046]['beneficiaries'] ?? NULL, $fees[2046]['retained'] ?? NULL, array_map(fn(array $line) => [$line['eThirdParty']['id'], $line['total'], $line['unpaid'], $line['opening'], $line['otherNature']], $fees[2046]['accounts'] ?? [])],
			'2 500 € d\'avoir d\'une autre nature, sans rien de payé, montrent le tiers sans le retenir'
		);

	}

	/**
	 * Le cas de la 368 au 01/12/2026 : des factures au 6226 sans tiers, restées dues à la clôture d'un exercice à
	 * l'engagement suivi d'un exercice de trésorerie (`openFromAccrual`). Elles sont dans l'exercice d'avant, clos : le
	 * bloc le nomme, et le titre ne demande pas de les rattacher, ce qu'un exercice clos refuse.
	 */
	public function testFeesWithoutThirdPartyInAClosedYear(): void {

		$eFinancialYearPrevious = $this->createFeesFinancialYear('2037-01-01', '2037-12-31', FinancialYear::ACCRUAL, FinancialYear::CLOSE);
		$eFinancialYear = $this->createFeesFinancialYear('2038-01-01', '2038-12-31', FinancialYear::CASH);

		foreach(['2037-03-10' => 1300.00, '2037-09-10' => 1200.00] as $date => $amount) {
			$hash = $this->createFeesHash();
			$this->createFeesLine($eFinancialYearPrevious, $hash, $date, '62260000', \journal\Operation::DEBIT, $amount, new \thirdParty\ThirdParty());
			$this->createFeesLine($eFinancialYearPrevious, $hash, $date, '40100000', \journal\Operation::CREDIT, $amount, new \thirdParty\ThirdParty());
		}

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			['operations' => 2, 'total' => 0.0, 'setAside' => 2500.0, 'financialYears' => [[$eFinancialYearPrevious['id'], 2, ['6226' => 2]]]],
			$this->readFees($fees)[2038]['withoutThirdParty'] ?? NULL,
			'les deux factures sont dans l\'exercice 2037, que le bloc lie'
		);

		$this->assertFalse(($fees[2038]['withoutThirdParty']['financialYears'][0]['eFinancialYear'] ?? new FinancialYear())->acceptAdd(), 'l\'exercice qui les porte est clos');

		$this->assertEquals("Retrouver le bénéficiaire de 2 écritures d'honoraires, de commissions ou de frais d'actes", FinancialYearUi::getCheckTitle(['key' => 'fees', 'status' => ClosingLib::STATUS_WATCH, 'years' => $fees], $eFinancialYear), 'le titre ne demande pas de rattacher une écriture d\'un exercice clos');

	}

	/**
	 * Une facture sans tiers réglée en partie : le relevé range sa part payée et son reste mis de côté, et le point la
	 * compte une fois. 2 600 € au 6226, 1 000 € réglés par lettrage.
	 */
	public function testFeesWithoutThirdPartyPartlyPaidCountsOnce(): void {

		$eFinancialYear = $this->createFeesFinancialYear('2039-01-01', '2039-12-31', FinancialYear::ACCRUAL);

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2039-04-10', '62260000', \journal\Operation::DEBIT, 2600.00, new \thirdParty\ThirdParty());
		$this->createFeesLine($eFinancialYear, $hash, '2039-04-10', '40100000', \journal\Operation::CREDIT, 2600.00, new \thirdParty\ThirdParty(), ['lettering' => 'AB']);

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2039-05-10', '40100000', \journal\Operation::DEBIT, 1000.00, new \thirdParty\ThirdParty(), ['lettering' => 'AB']);
		$this->createFeesLine($eFinancialYear, $hash, '2039-05-10', '51200000', \journal\Operation::CREDIT, 1000.00, new \thirdParty\ThirdParty());

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			['operations' => 1, 'total' => 1000.0, 'setAside' => 1600.0, 'financialYears' => [[$eFinancialYear['id'], 1, ['6226' => 1]]]],
			$this->readFees($fees)[2039]['withoutThirdParty'] ?? NULL,
			'une écriture, sa part payée et son reste à part'
		);

		$this->assertEquals("Rattacher une écriture d'honoraires, de commissions ou de frais d'actes à son bénéficiaire", FinancialYearUi::getCheckTitle(['key' => 'fees', 'status' => ClosingLib::STATUS_WATCH, 'years' => $fees], $eFinancialYear), 'le titre compte une écriture');

	}

	/**
	 * À l'engagement, une commission de SumUp passée par un 401 que rien ne lettre n'a pas de date de règlement : elle va
	 * avec le prestataire, son montant à part du payé, et jamais au tableau des bénéficiaires.
	 */
	public function testFeesPaymentProviderUnpaidGoesWithTheProvider(): void {

		$eFinancialYear = $this->createFeesFinancialYear('2040-01-01', '2040-12-31', FinancialYear::ACCRUAL);

		$eThirdPartySumUp = \thirdParty\ThirdPartyLib::getOrCreateByName(\cash\CashSetting::getThirdPartyName(\cash\Transaction::SUMUP));

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2040-06-30', '62220000', \journal\Operation::DEBIT, 2500.00, $eThirdPartySumUp);
		$this->createFeesLine($eFinancialYear, $hash, '2040-06-30', '40100000', \journal\Operation::CREDIT, 2500.00, $eThirdPartySumUp);

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			[0, [], [[$eThirdPartySumUp['id'], 1, 0.0, 2500.0]]],
			[$fees[2040]['beneficiaries'] ?? NULL, $fees[2040]['accounts'] ?? NULL, array_map(fn(array $line) => [$line['eThirdParty']['id'], $line['operations'], $line['total'], $line['setAside']], $fees[2040]['paymentProviders'] ?? [])],
			'la commission sans date de règlement va avec SumUp, aucun bénéficiaire'
		);

	}

	/**
	 * Le cas de la 1835 au 01/12/2026 : une écriture au 6227 sans tiers, validée, dans un exercice ouvert. L'écran
	 * refuse de la modifier, donc le point ne demande pas de la rattacher. Trois factures au 6226 sans tiers restées
	 * dues, la première validée, puis les trois.
	 */
	public function testFeesWithoutThirdPartyValidatedInAnOpenYear(): void {

		$eFinancialYear = $this->createFeesFinancialYear('2041-01-01', '2041-12-31', FinancialYear::ACCRUAL);

		$operations = [];

		foreach(['2041-03-10' => 1000.00, '2041-05-10' => 900.00, '2041-09-10' => 800.00] as $date => $amount) {
			$hash = $this->createFeesHash();
			$operations[] = $this->createFeesLine($eFinancialYear, $hash, $date, '62260000', \journal\Operation::DEBIT, $amount, new \thirdParty\ThirdParty());
			$this->createFeesLine($eFinancialYear, $hash, $date, '40100000', \journal\Operation::CREDIT, $amount, new \thirdParty\ThirdParty());
		}

		[$eOperationFirst, $eOperationSecond, $eOperationThird] = $operations;

		// Hors OperationLib et hors build() : la validation numérote le journal entier, le point ne lit que le numéro
		\journal\Operation::model()->update($eOperationFirst, ['number' => 26]);

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			[$eOperationFirst['id'] => FALSE, $eOperationSecond['id'] => TRUE, $eOperationThird['id'] => TRUE],
			$fees[2041]['withoutThirdParty']['financialYears'][0]['operationsUpdatable'] ?? NULL,
			'la validée ne peut plus être rattachée, les deux autres le peuvent'
		);

		$this->assertEquals("Retrouver le bénéficiaire de 3 écritures d'honoraires, de commissions ou de frais d'actes et en rattacher 2", FinancialYearUi::getCheckTitle(['key' => 'fees', 'status' => ClosingLib::STATUS_WATCH, 'years' => $fees], $eFinancialYear), 'le titre ne demande de rattacher que les deux écritures modifiables');

		\journal\Operation::model()->update($eOperationSecond, ['number' => 27]);
		\journal\Operation::model()->update($eOperationThird, ['number' => 28]);

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals("Retrouver le bénéficiaire de 3 écritures d'honoraires, de commissions ou de frais d'actes", FinancialYearUi::getCheckTitle(['key' => 'fees', 'status' => ClosingLib::STATUS_WATCH, 'years' => $fees], $eFinancialYear), 'les trois validées, le titre ne demande aucun rattachement');

	}

	/**
	 * Un exercice à cheval sur deux années civiles : une facture sans tiers de 5 000 €, réglée de 2 500 € en décembre et
	 * de 2 500 € en janvier, est dans le relevé de chaque année. Le titre la compte une fois.
	 */
	public function testFeesWithoutThirdPartyPaidOverTwoYearsCountsOnce(): void {

		$eFinancialYear = $this->createFeesFinancialYear('2042-07-01', '2043-06-30', FinancialYear::ACCRUAL);

		$hash = $this->createFeesHash();
		$this->createFeesLine($eFinancialYear, $hash, '2042-08-10', '62260000', \journal\Operation::DEBIT, 5000.00, new \thirdParty\ThirdParty());
		$this->createFeesLine($eFinancialYear, $hash, '2042-08-10', '40100000', \journal\Operation::CREDIT, 5000.00, new \thirdParty\ThirdParty(), ['lettering' => 'AC']);

		foreach(['2042-12-10', '2043-01-10'] as $date) {
			$hash = $this->createFeesHash();
			$this->createFeesLine($eFinancialYear, $hash, $date, '40100000', \journal\Operation::DEBIT, 2500.00, new \thirdParty\ThirdParty(), ['lettering' => 'AC']);
			$this->createFeesLine($eFinancialYear, $hash, $date, '51200000', \journal\Operation::CREDIT, 2500.00, new \thirdParty\ThirdParty());
		}

		$fees = $this->getFees($eFinancialYear);

		$this->assertEquals(
			[1, 1],
			[$fees[2042]['withoutThirdParty']['operations'] ?? NULL, $fees[2043]['withoutThirdParty']['operations'] ?? NULL],
			'l\'écriture est dans le relevé de chaque année'
		);

		$this->assertEquals("Rattacher une écriture d'honoraires, de commissions ou de frais d'actes à son bénéficiaire", FinancialYearUi::getCheckTitle(['key' => 'fees', 'status' => ClosingLib::STATUS_WATCH, 'years' => $fees], $eFinancialYear), 'le titre compte l\'écriture une fois');

	}

	/** Le point des honoraires, les exercices des écritures sans tiers réduits à leur identifiant. */
	private function readFees(array $years): array {

		return array_map(function(array $year) {

			if($year['withoutThirdParty'] !== NULL) {
				$year['withoutThirdParty']['financialYears'] = array_map(fn(array $financialYear) => [$financialYear['eFinancialYear']['id'], $financialYear['operations'], $financialYear['accounts']], $year['withoutThirdParty']['financialYears']);
			}

			return $year;

		}, $years);

	}

	/** Le point des honoraires de l'exercice, tel que `ClosingLib::getChecksData()` le calcule. */
	private function getFees(FinancialYear $eFinancialYear): array {
		return new \ReflectionMethod(ClosingLib::class, 'getFees')->invoke(NULL, $eFinancialYear);
	}

	/**
	 * Un exercice du décor, de 2031 à 2032, où F1 n'en a aucun : le relevé lit tous les exercices qui recoupent l'année.
	 * Hors `FinancialYearLib::create()` et hors `build()` : le Lib sèmerait les trames et écrirait au journal de
	 * sécurité, et build() refuserait un exercice au-delà de l'année en cours ; le régime fiscal et la catégorie sont
	 * recopiés du dernier exercice de la structure, qui a passé build().
	 */
	private function createFeesFinancialYear(string $startDate, string $endDate, string $accountingType, string $status = FinancialYear::OPEN): FinancialYear {

		$eFinancialYear = new FinancialYear([
			'startDate' => $startDate,
			'endDate' => $endDate,
			'status' => $status,
			'closeDate' => ($status === FinancialYear::CLOSE) ? $endDate : NULL,
			'accountingType' => $accountingType,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'plan' => FinancialYear::AGRICULTURAL,
		] + FinancialYearLib::getLastFinancialYear()->extracts(['taxSystem', 'legalCategory']));

		FinancialYear::model()->insert($eFinancialYear);

		return FinancialYearLib::getById($eFinancialYear['id']);

	}

	private function createFeesHash(): string {
		return \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);
	}

	/**
	 * Une ligne d'écriture. Hors `OperationLib::create()` et hors `build()` : le relevé ne lit que le compte, le tiers,
	 * la date, le montant et le lettrage, et build() refuserait une date d'un exercice du décor qui n'est pas celui du
	 * jour, un à-nouveau et un lettrage posés à la main.
	 */
	private function createFeesLine(FinancialYear $eFinancialYear, string $hash, string $date, string $accountLabel, string $type, float $amount, \thirdParty\ThirdParty $eThirdParty, array $values = []): \journal\Operation {

		$eOperation = new \journal\Operation($values + [
			'hash' => $hash,
			'financialYear' => $eFinancialYear,
			'accountNumber' => rtrim($accountLabel, '0'),
			'accountLabel' => $accountLabel,
			'thirdParty' => $eThirdParty->empty() ? NULL : $eThirdParty,
			'date' => $date,
			'description' => 'TEST '.$accountLabel,
			'amount' => $amount,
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

	/** L'année civile des écritures du décor, que `createOperations()` date du premier jour de l'exercice. */
	private function getYear(): int {
		return (int)substr($this->getFinancialYear()['startDate'], 0, 4);
	}

	/**
	 * Sur un exercice ouvert depuis le 1er janvier 2025, 671, 675, 771, 775 et 777, sous-comptes compris,
	 * quittent les autres charges et produits pour leur propre point. 672 et 772 existent encore et
	 * restent où ils sont.
	 */
	public function testExceptionalResultFrom2025(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->createOperations([
			['6712', \journal\Operation::DEBIT, 45.00],
			['6721', \journal\Operation::DEBIT, 10.00],
			['658', \journal\Operation::DEBIT, 5.00],
			['7751', \journal\Operation::CREDIT, 100.00],
			['7771', \journal\Operation::CREDIT, 30.00],
		]);

		[, $checks] = $this->getChecks();

		$this->assertEquals(
			[ClosingLib::STATUS_WATCH, ['67120000', '77510000', '77710000'], ['65800000', '67210000']],
			[$checks['exceptionalResult']['status'], array_values($checks['exceptionalResult']['cOperationAccount']->getColumn('accountLabel')), array_values($checks['otherResult']['cOperationAccount']->getColumn('accountLabel'))],
			'les comptes retirés du plan d\'un côté, 658 et un sous-compte de 672 de l\'autre'
		);

		$this->assertEquals("Vérifier 3 comptes exceptionnels qui n'existent plus depuis 2025", FinancialYearUi::getCheckTitle($checks['exceptionalResult'], $this->getFinancialYear()), 'le titre de la planche, scène exc-2381');

		// Écrit hors build() : le décor veut un exercice ouvert avant 2025, que le produit refuse de faire
		// commencer avant le précédent. Seule sa date de début compte ici.
		FinancialYear::model()->update($this->getFinancialYear(), ['startDate' => '2024-12-31']);
		FinancialYearLib::deleteCache($this->eStructure);

		[, $checks] = $this->getChecks();

		$this->assertEquals(
			[FALSE, ['65800000', '67120000', '67210000', '77510000', '77710000']],
			[isset($checks['exceptionalResult']), array_values($checks['otherResult']['cOperationAccount']->getColumn('accountLabel'))],
			'ouvert le 31/12/2024, l\'exercice garde tous ses comptes dans les autres charges et produits'
		);

	}

	/**
	 * Toutes les fiches au registre, par date de mise en service : ni les immobilisations incorporelles,
	 * ni les subventions, ni les biens en cours, ni les titres et les prêts (26, 27), ni les biens sortis,
	 * ni ceux mis en service après la fin de l'exercice. Un terrain, qui ne s'amortit pas, est bien là.
	 * Rien au livre des recettes.
	 */
	public function testAssetOnRegister(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();

		$this->createAsset('Tracteur', '2154', \asset\Asset::ONGOING, '2020-01-01');
		$this->createAsset('Pressoir amorti', '2154', \asset\Asset::ENDED, '2015-06-01');
		$this->createAsset('Terrain', '211', \asset\Asset::ONGOING, '2018-03-01', withoutAmortization: TRUE);
		$this->createAsset('Logiciel', '2051', \asset\Asset::ONGOING, '2019-01-01');
		$this->createAsset('Hangar en cours', '231', \asset\Asset::ENDED, '2017-01-01');
		$this->createAsset('Parts sociales', '2620', \asset\Asset::ONGOING, '2016-01-01', withoutAmortization: TRUE);
		$this->createAsset('Dépôt de garantie', '275', \asset\Asset::ONGOING, '2016-01-01', withoutAmortization: TRUE);
		$this->createAsset('Remorque vendue', '2154', \asset\Asset::SOLD, '2016-01-01');
		$this->createAsset('Subvention', '131', \asset\Asset::ONGOING, '2016-01-01', isGrant: TRUE);
		$this->createAsset('Semoir livré après', '2154', \asset\Asset::ONGOING, date('Y-m-d', strtotime($eFinancialYear['endDate'].' +1 day')));

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			[, $checks] = $this->getChecks();

			if($accountingMode === FinancialYear::ACCOUNTING) {
				$this->assertEquals(
					[ClosingLib::STATUS_INFO, ['Pressoir amorti', 'Terrain', 'Tracteur']],
					[$checks['assetOnRegister']['status'], array_values($checks['assetOnRegister']['cAssetOnRegister']->getColumn('description'))],
					$label.' : les trois biens présents, par mise en service'
				);
			} else {
				$this->assertFalse(isset($checks['assetOnRegister']), $label.' : pas de registre au livre des recettes');
			}

		});

	}

	/**
	 * Les provisions se montrent quand elles ont une écriture : l'ouverture vient des à-nouveaux, le
	 * mouvement du reste, crédit moins débit. Les provisions réglementées seulement au réel.
	 */
	public function testProvisions(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		[, $checks] = $this->getChecks();

		$this->assertEquals([FALSE, FALSE], [isset($checks['provisionRisks']), isset($checks['provisionRegulated'])], 'sans écriture, aucun rappel');

		$this->createOperations([
			['151', \journal\Operation::CREDIT, 500.00, NULL, TRUE],
			['151', \journal\Operation::CREDIT, 200.00],
			['145', \journal\Operation::CREDIT, 1200.00],
		]);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);

			foreach([FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::MICRO_BA] as $taxSystem) {

				$this->setTaxSystem($taxSystem);

				[, $checks] = $this->getChecks();

				if($accountingMode === FinancialYear::CASH_RECEIPTS) {
					$this->assertEquals([FALSE, FALSE], [isset($checks['provisionRisks']), isset($checks['provisionRegulated'])], $label.' / '.$taxSystem.' : rien au livre des recettes');
					continue;
				}

				$this->assertEquals(
					[ClosingLib::STATUS_INFO, [['15100000', 500.0, 200.0, 700.0]]],
					[$checks['provisionRisks']['status'], array_map(fn(array $line) => [$line['accountLabel'], $line['opening'], $line['movement'], $line['total']], $checks['provisionRisks']['accounts'])],
					$label.' / '.$taxSystem.' : la provision pour risques, 500 € à l\'ouverture et 200 € dotés'
				);

				if($taxSystem === FinancialYear::MICRO_BA) {
					$this->assertFalse(isset($checks['provisionRegulated']), $label.' : pas de provision réglementée au micro');
				} else {
					$this->assertEquals([['14500000', 0.0, 1200.0, 1200.0]], array_map(fn(array $line) => [$line['accountLabel'], $line['opening'], $line['movement'], $line['total']], $checks['provisionRegulated']['accounts']), $label.' : le dérogatoire au réel');
				}

			}

		});

	}

	/**
	 * L'aide des tiers en retard parle des clients douteux quand un client est en retard, et des dettes
	 * non lettrées quand un fournisseur l'est.
	 */
	public function testOverdueHelpFollowsTheSides(): void {

		$check = fn(bool $customer, bool $supplier) => ['key' => 'overdueThirdParty', 'status' => ClosingLib::STATUS_INFO, 'hasOverdueCustomer' => $customer, 'hasOverdueSupplier' => $supplier];
		$eFinancialYear = new FinancialYear();

		$this->assertEquals(
			"Le retard se compte à partir de l'échéance de la facture, ou de sa date quand elle n'en a pas. Une dette ancienne a souvent été réglée sans que le règlement soit lettré.",
			FinancialYearUi::getCheckDetail($check(FALSE, TRUE), $eFinancialYear),
			'un fournisseur seul'
		);

		$detail = FinancialYearUi::getCheckDetail($check(TRUE, FALSE), $eFinancialYear);

		$this->assertEquals(
			[TRUE, TRUE, FALSE],
			[str_contains($detail, 'au compte n°416 des clients douteux'), str_contains($detail, 'au compte n°491 la part'), str_contains($detail, 'lettré')],
			'un client seul : 416 et 491, rien sur les dettes'
		);

	}

	private function getChecks(): array {

		$eFinancialYear = $this->getFinancialYear();

		$eStructure = $this->getStructureAccounting();
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$data = ClosingLib::getChecksData($eStructure, $eFinancialYear);
		$checks = [];

		foreach(ClosingLib::getChecks($eStructure, $eFinancialYear, $data) as $check) {
			$checks[$check['key']] = $check;
		}

		return [$data, $checks];

	}

	/** Une écriture d'OD par ligne, au premier jour de l'exercice, sur un compte ouvert au besoin. */
	private function createOperations(array $lines): void {

		$eFinancialYear = $this->getFinancialYear();

		foreach($lines as $line) {

			[$class, $type, $amount] = $line;
			$eThirdParty = $line[3] ?? new \thirdParty\ThirdParty();
			$isOpening = $line[4] ?? FALSE;

			$this->openAccount($class, 'Compte '.$class.' du décor');

			$eOperation = \journal\OperationLib::createFromValues([
				'financialYear' => $eFinancialYear['id'],
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'thirdParty' => $eThirdParty->empty() ? NULL : $eThirdParty['id'],
				'date' => $eFinancialYear['startDate'],
				'paymentDate' => NULL,
				'description' => 'TEST '.$class,
				'document' => 'TEST-'.$class,
				'amount' => $amount,
				'type' => $type,
				'vatRate' => 0,
			]);

			// Écrit hors build() : un à-nouveau naît de l'ouverture de l'exercice, que le décor ne rejoue
			// pas. Seul le drapeau distingue l'ouverture du mouvement.
			if($isOpening) {
				\journal\Operation::model()->update($eOperation, ['isOpening' => TRUE]);
			}

		}

	}

	private function createThirdParty(string $name): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => $name.' '.uniqid()]);

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	/** Une fiche telle que le registre la porte, mise en service à cette date. */
	private function createAsset(string $description, string $class, string $status, string $startDate, bool $withoutAmortization = FALSE, bool $isGrant = FALSE): void {

		// Écrit hors build() et hors AssetLib::create() : le décor veut des fiches dans des états que seuls
		// une cession, une acquisition ou des années d'amortissement fabriquent, et le point ne lit que
		// leur compte, leur état et leurs dates.
		$eAsset = new \asset\Asset([
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'value' => 1000.0,
			'residualValue' => 0.0,
			'description' => $description,
			'economicMode' => $withoutAmortization ? \asset\Asset::WITHOUT : \asset\Asset::LINEAR,
			'economicDuration' => $withoutAmortization ? NULL : 60,
			'fiscalMode' => $withoutAmortization ? \asset\Asset::WITHOUT : \asset\Asset::LINEAR,
			'fiscalDuration' => $withoutAmortization ? NULL : 60,
			'isExcess' => FALSE,
			'isGrant' => $isGrant,
			'acquisitionVat' => TRUE,
			'acquisitionDate' => $startDate,
			'startDate' => $startDate,
			'endDate' => $withoutAmortization ? NULL : date('Y-m-d', strtotime($startDate.' +5 years -1 day')),
			'status' => $status,
			'createdBy' => \asset\AssetFixtureTest::getUserByStructure($this->eStructure),
		]);

		\asset\Asset::model()->insert($eAsset);

	}

	/** Le régime fiscal de l'exercice du jour, écrit en base comme setAccountingMode(). */
	private function setTaxSystem(string $taxSystem): void {

		// Écrit hors build() : le décor parcourt le micro et le réel sur le même exercice, que l'écran des
		// réglages ne laisse plus changer une fois des écritures passées.
		FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['taxSystem' => $taxSystem]);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Écrit hors build() : il n'y vérifierait que la présence de la valeur (Configuration::properties(),
		// étape `required`), que le test pose toujours.
		$this->hasVatSaved ??= \structure\Structure::getConnected()->conf()['hasVat'];

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
