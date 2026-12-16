<?php
namespace proof;

/**
 * Le justificatif en devise (chantier pieces-justificatives, lot devise) :
 * - il se convertit en euros au taux de référence de la BCE de sa date, TTC, bases et TVA au centime ;
 * - quand la ventilation lue fait le TTC, l'écart d'arrondi va sur la plus grosse base, et quand elle ne
 *   le fait pas, l'écart reste pour que `getFill()` le signale ;
 * - sans devise, en euros, sans date ou sans taux publié dans le délai, il se rend tel quel et ne propose
 *   rien ;
 * - le libellé porte le montant d'origine et le cours tel que la BCE l'écrit, cinq chiffres significatifs ;
 * - l'écriture proposée suit le régime : jamais au livre des recettes, HT et TVA pour une structure
 *   assujettie, TTC sans TVA sinon ;
 * - l'attribution d'une opération bancaire et celle d'une ligne de caisse reprennent la même conversion.
 *
 * Les taux sont posés dans la transaction sur XTS, code ISO 4217 réservé aux essais, que la BCE ne publie
 * pas.
 *
 * Lancement : dev/test package=proof file=WritingCurrency
 */
class WritingCurrencyTest extends ProofFixtureTest {

	const CURRENCY = 'XTS';

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testConvertDividesAndKeepsTheTotal(): void {

		$date = $this->setRates(['0.8346']);

		$eProof = WritingLib::convert($this->getProof(81.01, [
			['rate' => 5.5, 'base' => 61.37, 'amount' => 3.38],
			['rate' => 20, 'base' => 13.55, 'amount' => 2.71],
		], $date));

		$this->assertEquals(WritingLib::CURRENCY, $eProof['currency'], 'la copie est en euros');
		$this->assertEquals(97.06, $eProof['amount'], 'le TTC divisé par le taux, au centime');
		$this->assertEquals([
			['rate' => 5.5, 'base' => 73.52, 'amount' => 4.05],
			['rate' => 20, 'base' => 16.24, 'amount' => 3.25],
		], $eProof['vatByRate'], 'l\'écart d\'un centime va sur la plus grosse base');
		$this->assertEquals(81.01, $eProof['amountCurrency'], 'le montant d\'origine reste lisible');
		$this->assertEquals(0.8346, $eProof['eExchangeRate']['rate'], 'le cours qui a converti');

		$this->assertEquals(WritingLib::FULL, WritingLib::getFill($eProof, abs($eProof['amount']), WritingLib::getType($eProof)), 'la copie propose son écriture');

	}

	public function testConvertKeepsTheOriginal(): void {

		$date = $this->setRates(['1.1267']);

		$eProof = $this->getProof(120.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $date);
		$eProofConverted = WritingLib::convert($eProof);

		$this->assertEquals([self::CURRENCY, 120.0, 100.0], [$eProof['currency'], $eProof['amount'], $eProof['vatByRate'][0]['base']], 'le justificatif n\'est pas touché');
		$this->assertEquals([106.51, 88.76, 17.75], [$eProofConverted['amount'], $eProofConverted['vatByRate'][0]['base'], $eProofConverted['vatByRate'][0]['amount']], 'la copie fait encore son TTC');

		$eProofAgain = WritingLib::convert($eProofConverted);

		$this->assertEquals([106.51, 120.0], [$eProofAgain['amount'], $eProofAgain['amountCurrency']], 'une copie convertie ne se reconvertit pas');

	}

	public function testConvertCreditNote(): void {

		$date = $this->setRates(['1.1267']);

		$eProof = WritingLib::convert($this->getProof(-120.0, [['rate' => 20, 'base' => -100.0, 'amount' => -20.0]], $date));

		$this->assertEquals([-106.51, -88.76, -17.75], [$eProof['amount'], $eProof['vatByRate'][0]['base'], $eProof['vatByRate'][0]['amount']], 'un avoir se convertit en gardant son signe');

	}

	public function testConvertLeavesAVatGap(): void {

		$date = $this->setRates(['1.1267']);

		$eProof = WritingLib::convert($this->getProof(150.0, [['rate' => 20, 'base' => 100.0, 'amount' => 20.0]], $date));

		$this->assertEquals([133.13, 88.75], [$eProof['amount'], $eProof['vatByRate'][0]['base']], 'une ventilation qui ne fait pas le TTC n\'est pas redressée');
		$this->assertEquals(WritingLib::VAT_MISMATCH, WritingLib::getFill($eProof, abs($eProof['amount']), WritingLib::getType($eProof)), 'l\'écart se signale comme en euros');

		$eProof = WritingLib::convert($this->getProof(120.0, [['rate' => 20, 'base' => NULL, 'amount' => 20.0]], $date));

		$this->assertEquals([106.51, NULL, 17.75], [$eProof['amount'], $eProof['vatByRate'][0]['base'], $eProof['vatByRate'][0]['amount']], 'une base non lue reste non lue');

	}

	public function testWithoutRateNothingChanges(): void {

		$date = $this->setRates(['1.1267']);

		$cases = [
			'en euros' => $this->getProof(120.0, [], $date, 'EUR'),
			'sans devise' => $this->getProof(120.0, [], $date, NULL),
			'sans date' => $this->getProof(120.0, [], NULL),
			'sans taux pour la devise' => $this->getProof(120.0, [], $date, 'XAU'),
			'avant le premier taux' => $this->getProof(120.0, [], date('Y-m-d', strtotime($date.' -1 day'))),
			'au-delà du délai' => $this->getProof(120.0, [], date('Y-m-d', strtotime($date.' +'.\company\CompanySetting::EXCHANGE_RATE_DELAY.' days'))),
		];

		foreach($cases as $case => $eProof) {

			$eProofConverted = WritingLib::convert($eProof);

			$this->assertEquals([$eProof['currency'], 120.0], [$eProofConverted['currency'], $eProofConverted['amount']], $case.' : rien n\'est converti');
			$this->assertTrue($eProofConverted['eExchangeRate']->empty(), $case.' : aucun cours');

			if(in_array($eProof['currency'], [NULL, WritingLib::CURRENCY], TRUE) === FALSE) {
				$this->assertEquals(NULL, WritingLib::getFill($eProofConverted, 120.0, WritingLib::getType($eProofConverted)), $case.' : rien n\'est proposé');
			}

		}

	}

	/**
	 * La liste décide la saisie de chaque justificatif en devise comme la fiche (`WritingLib::fillWritable()`), sur les
	 * taux de toute la page lus ensemble : trois justificatifs à trois dates coûtent autant de requêtes qu'un seul, et
	 * celui dont la date n'a plus de taux dans le délai ne propose rien, sur la liste comme sur la fiche.
	 */
	public function testTheListConvertsWithoutReadingARateByRow(): void {

		$date = $this->setRates(['1.1267', '1.1301', '1.1288'], $this->getFinancialYear()['startDate']);

		$eStructure = \structure\Structure::getConnected();

		$dates = [$date, date('Y-m-d', strtotime($date.' +1 weekday')), date('Y-m-d', strtotime($date.' +2 weekdays'))];
		$cProofOne = $this->getWritableProofs([$date]);
		$cProofThree = $this->getWritableProofs($dates);
		$cProofLate = $this->getWritableProofs([date('Y-m-d', strtotime($dates[2].' +'.\company\CompanySetting::EXCHANGE_RATE_DELAY.' days'))]);

		// Ce que la première décision met en mémoire (exercices, plan comptable) ne se compte pas
		WritingLib::fillWritable($this->getWritableProofs([$date]));

		$queriesOne = $this->countQueries(fn() => WritingLib::fillWritable($cProofOne));
		$queriesThree = $this->countQueries(fn() => WritingLib::fillWritable($cProofThree));
		WritingLib::fillWritable($cProofLate);

		$this->assertEquals($queriesOne, $queriesThree, 'autant de requêtes pour trois justificatifs en devise que pour un');

		foreach($cProofThree->getArrayCopy() + $cProofLate->getArrayCopy() as $eProof) {

			$eProofRead = WritingLib::getProof($eProof['id']);

			$this->assertEquals(WritingLib::isWritable($eStructure, $eProofRead, WritingLib::getFinancialYearForJournal($eProofRead, $eStructure['eFinancialYear'])), $eProof['isWritable'], 'le '.$eProof['date'].', la liste décide comme la fiche');

		}

		$this->assertEquals(3, $cProofThree->find(fn(Proof $eProof) => $eProof['isWritable'])->count(), 'contrôle du décor : les trois proposent les écritures');
		$this->assertFalse($cProofLate->first()['isWritable'], 'au-delà du délai, aucun taux, aucune écriture');

		// Un justificatif rapproché ne se décide pas sur la liste : son taux ne se lit pas
		$cProofAttached = $this->getWritableProofs([$date]);
		$this->attachCashflow($cProofAttached->first(), $this->createBankCashflow(\bank\Cashflow::DEBIT, -128.39, 'WritingCurrency rapproché'))->validate();
		$cProofAttached = new \Collection([$this->reload($cProofAttached->first())]);

		$this->assertEquals(0, $this->countQueries(fn() => WritingLib::fillWritable($cProofAttached)), 'un justificatif rapproché en devise ne fait lire aucun taux');
		$this->assertFalse($cProofAttached->first()['isWritable'], 'et la liste ne le propose pas');

	}

	public function testDescription(): void {

		foreach([
			['1.1630', 'Fournisseur du décor 120,00 XTS à 1,1630'],
			['0.585274', 'Fournisseur du décor 120,00 XTS à 0,585274'],
			['178.3', 'Fournisseur du décor 120,00 XTS à 178,30'],
			['20425.83', 'Fournisseur du décor 120,00 XTS à 20425,83'],
			['1912400', 'Fournisseur du décor 120,00 XTS à 1912400'],
		] as [$rate, $expected]) {

			$eProof = $this->getProof(-120.0, [], '2026-01-02');
			$eProof['thirdPartyName'] = 'Fournisseur du décor';
			$eProof['eExchangeRate'] = new \company\ExchangeRate(['currency' => self::CURRENCY, 'date' => '2026-01-02', 'rate' => (float)$rate]);
			$eProof['amountCurrency'] = -120.0;

			$this->assertEquals($expected, WritingLib::getDescription($eProof), 'le cours '.$rate);

		}

		$eProof = $this->getProof(120.0, [], '2026-01-02', 'EUR');
		$eProof['thirdPartyName'] = 'Fournisseur du décor';
		$eProof['eExchangeRate'] = new \company\ExchangeRate();

		$this->assertEquals('Fournisseur du décor', WritingLib::getDescription($eProof), 'en euros, le tiers seul');

	}

	/** L'écriture proposée dans les quatre régimes, depuis le justificatif lu en base. */
	public function testJournalFollowsTheRegime(): void {

		if($this->requireAccount('606') === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$eProof = $this->createReadProof();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $eProof) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eFinancialYearRegime = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);
			$eProofRead = WritingLib::getProof($eProof['id']);

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertFalse(WritingLib::isWritable($this->getStructureFull(), $eProofRead, $eFinancialYearRegime), $regime.' : le livre des recettes ne propose pas d\'écriture');
				return;
			}

			$this->assertTrue(WritingLib::isWritable($this->getStructureFull(), $eProofRead, $eFinancialYearRegime), $regime.' : le justificatif converti propose son écriture');

			$proofWriting = WritingLib::prepareJournal($eProofRead, $eFinancialYearRegime);
			$cOperationCharge = $proofWriting['cOperationCharge'];

			$this->assertEquals(WritingLib::FULL, $proofWriting['fill'], $regime.' : tout est repris');
			$this->assertEquals(128.39, round($cOperationCharge->sum('amountIncludingVAT'), 2), $regime.' : la charge fait le TTC converti');

			if($hasVat) {
				$this->assertEquals([106.99, 21.40], [round($cOperationCharge->sum('amount'), 2), round($cOperationCharge->sum('vatAmount'), 2)], $regime.' : HT et TVA convertis');
			} else {
				$this->assertEquals([128.39, 0.0], [round($cOperationCharge->sum('amount'), 2), round($cOperationCharge->sum('vatAmount'), 2)], $regime.' : la charge porte le TTC, sans TVA');
			}

			$this->assertEquals('Fournisseur du décor 144,66 XTS à 1,1267', $cOperationCharge->first()['description'], $regime.' : le libellé dit la devise et le cours');

			$this->assertEquals(144.66, WritingLib::getProof($eProof['id'])['amount'], $regime.' : le justificatif garde son montant en devise');

		});

	}

	/** Un retrait ou une remise d'espèces justifie un mouvement entre la banque et la caisse : aucune charge à écrire, dans aucun régime. */
	public function testACashMovementIsNeverWritable(): void {

		if($this->requireAccount('606') === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$eProof = $this->createReadProof();
		$eProof['currency'] = 'EUR';
		$eProof['thirdPartyName'] = NULL;
		$eProof['vatByRate'] = [];
		ProofLib::update($eProof, ['currency', 'thirdPartyName', 'vatByRate']);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $eProof) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eFinancialYearRegime = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

			foreach([Proof::CASH_WITHDRAWAL, Proof::CASH_DEPOSIT] as $nature) {

				$eProof['nature'] = $nature;
				ProofLib::update($eProof, ['nature']);

				$this->assertFalse(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $eFinancialYearRegime), $regime.', '.$nature.' : pas d\'écriture proposée');

			}

			if($accountingMode !== \financialYear\FinancialYear::CASH_RECEIPTS) {

				$eProof['nature'] = Proof::RECEIPT;
				ProofLib::update($eProof, ['nature']);

				$this->assertTrue(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $eFinancialYearRegime), $regime.' : contrôle du décor, le même justificatif en ticket propose son écriture');

			}

		});

	}

	/**
	 * Un avis de versement est une recette dont le compte, aide, subvention ou remboursement, ne se lit pas sur
	 * la pièce : « Créer les écritures » ne se propose dans aucun régime. Le rapprochement bancaire n'en tire
	 * pas d'écriture non plus (`BankHistory.t.php`).
	 */
	public function testAPaymentNoticeIsNeverWritable(): void {

		if($this->requireAccount('606') === FALSE) {
			return;
		}

		$eFinancialYear = $this->getFinancialYear();
		$eProof = $this->createReadProof();
		$eProof['currency'] = 'EUR';
		$eProof['vatByRate'] = [];
		ProofLib::update($eProof, ['currency', 'vatByRate']);

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eFinancialYear, $eProof) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$eFinancialYearRegime = \financialYear\FinancialYearLib::getById($eFinancialYear['id']);

			// Sans build() : build() vérifierait la nature dans l'enum et que la correction est ouverte, ce que
			// Complete éprouve ; ce test ne juge que ce que isWritable() fait de la nature posée
			$eProof['nature'] = Proof::PAYMENT_NOTICE;
			ProofLib::update($eProof, ['nature']);

			$eProofRead = WritingLib::getProof($eProof['id']);

			$this->assertEquals(Proof::OUT, $eProofRead['direction'], $regime.' : une recette');
			$this->assertFalse(WritingLib::isWritable($this->getStructureFull(), $eProofRead, $eFinancialYearRegime), $regime.' : pas d\'écriture proposée');

			if($accountingMode !== \financialYear\FinancialYear::CASH_RECEIPTS) {

				// Sans build() : le sens d'un avis ne revient pas avec une autre nature, et build() refuserait le sens
				// tant que la nature lue est celle de l'avis ; le décor le rend à la main
				$eProof['nature'] = Proof::RECEIPT;
				$eProof['direction'] = Proof::IN;
				ProofLib::update($eProof, ['nature', 'direction']);

				$this->assertTrue(WritingLib::isWritable($this->getStructureFull(), WritingLib::getProof($eProof['id']), $eFinancialYearRegime), $regime.' : contrôle du décor, le même justificatif en ticket d\'achat propose son écriture');

			}

		});

	}

	/** L'attribution d'une opération bancaire reprend le justificatif converti, comme la saisie depuis le journal. */
	public function testCashflowTakesTheConvertedProof(): void {

		if($this->requireAccount('606') === FALSE) {
			return;
		}

		$eProof = $this->createReadProof();
		$eCashflow = $this->createBankCashflow(\bank\Cashflow::DEBIT, -128.39, 'Paiement en devise du décor');

		$this->assertTrue($this->attachCashflow($eProof, $eCashflow)->ok(), 'le justificatif se rattache à l\'opération');

		$proofWriting = WritingLib::prepareCashflow($eCashflow, new \Collection([$eCashflow]), 128.39, TRUE, \financialYear\FinancialYearLib::getByDate($eCashflow['date']));

		$this->assertEquals(WritingLib::FULL, $proofWriting['fill'], 'l\'opération du montant converti reprend tout');
		$this->assertEquals([106.99, 21.40], [$proofWriting['readBase'], $proofWriting['readVat']], 'HT et TVA convertis');
		$this->assertEquals(1.1267, $proofWriting['cProof']->first()['eExchangeRate']['rate'], 'le panneau reçoit le cours qui a converti');

		$proofWriting = WritingLib::prepareCashflow($eCashflow, new \Collection([$eCashflow]), 128.00, TRUE, \financialYear\FinancialYearLib::getByDate($eCashflow['date']));

		$this->assertEquals(WritingLib::AMOUNT_MISMATCH, $proofWriting['fill'], 'une opération qui ne fait pas le montant converti ne reprend que le taux, comme en euros');

	}

	/** L'attribution d'une ligne de caisse aussi. */
	public function testCashTakesTheConvertedProof(): void {

		if($this->requireAccount('606') === FALSE) {
			return;
		}

		$eProof = $this->createReadProof();
		$eCash = $this->createCashForProof($this->createRegisterOpen(500.0), \cash\Cash::BUY_MANUAL, 128.39);

		$this->assertTrue($this->attachCash($eProof, $eCash)->ok(), 'le justificatif se rattache à la ligne de caisse');

		$proofWriting = WritingLib::prepareCash($eCash, TRUE);

		$this->assertEquals(WritingLib::FULL, $proofWriting['fill'], 'la ligne du montant converti reprend tout');
		$this->assertEquals([106.99, 21.40, 20.0], [$proofWriting['readBase'], $proofWriting['readVat'], (float)$proofWriting['rateKept']], 'HT, TVA et taux convertis');
		$this->assertEquals(1.1267, $proofWriting['cProof']->first()['eExchangeRate']['rate'], 'le panneau reçoit le cours qui a converti');

	}

	/**
	 * Un ticket de 144,66 XTS TTC à 20 % tel que la lecture le laisse, posé par `ProofLib::update()` comme
	 * `ReadLib::write()` écrit ce qu'elle a relevé, avec le cours de 1,1267 au jour de sa date : 128,39 €,
	 * dont 106,99 € de HT et 21,40 € de TVA.
	 */
	private function createReadProof(): Proof {

		$date = $this->setRates(['1.1267'], $this->getFinancialYear()['startDate']);

		$eProof = $this->depositOk();
		$eProof['reading'] = Proof::READ;
		$eProof['date'] = $date;
		$eProof['amount'] = 144.66;
		$eProof['vatByRate'] = [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]];
		$eProof['currency'] = self::CURRENCY;
		$eProof['thirdPartyName'] = 'Fournisseur du décor';

		ProofLib::update($eProof, ['reading', 'date', 'amount', 'vatByRate', 'currency', 'thirdPartyName']);

		return $eProof;

	}

	/**
	 * Des tickets d'achat lus en XTS, un par date, tels que la liste les lit (`ProofLib::fillLinks()`), dont la
	 * ventilation fait le TTC : convertis, la fiche en propose les écritures.
	 */
	private function getWritableProofs(array $dates): \Collection {

		$cProof = new \Collection();

		foreach($dates as $date) {

			$eProof = $this->depositOk();
			$eProof['reading'] = Proof::READ;
			$eProof['nature'] = Proof::RECEIPT;
			$eProof['date'] = $date;
			$eProof['amount'] = 144.66;
			$eProof['vatByRate'] = [['rate' => 20, 'base' => 120.55, 'amount' => 24.11]];
			$eProof['currency'] = self::CURRENCY;

			ProofLib::update($eProof, ['reading', 'nature', 'date', 'amount', 'vatByRate', 'currency']);

			$eProof = $this->reload($eProof);
			$cProof[$eProof['id']] = $eProof;

		}

		return $cProof;

	}

	/**
	 * Les taux de la BCE posés sur XTS, par `ExchangeRateLib::save()` comme le cron, un par jour ouvré à
	 * partir de `$date`. Rend le premier jour.
	 */
	private function setRates(array $rates, string $date = '2026-01-05'): string {

		$rows = [];
		$day = $date;

		foreach($rates as $rate) {
			$rows[] = ['currency' => self::CURRENCY, 'date' => $day, 'rate' => $rate];
			$day = date('Y-m-d', strtotime($day.' +1 weekday'));
		}

		$report = \company\ExchangeRateLib::getReport();
		\company\ExchangeRateLib::save($rows, $report);

		$this->assertEquals(count($rates), $report['created'] + $report['existing'], 'les taux du décor sont posés');

		return $date;

	}

	/** Un justificatif d'achat lu, en mémoire : `convert()` ne lit que ses valeurs. */
	private function getProof(float $amount, array $vatByRate, ?string $date, ?string $currency = self::CURRENCY): Proof {

		return new Proof([
			'reading' => Proof::READ,
			'edited' => new \Set(0),
			'direction' => Proof::IN,
			'nature' => NULL,
			'currency' => $currency,
			'date' => $date,
			'amount' => $amount,
			'vatByRate' => $vatByRate,
			'thirdParty' => new \thirdParty\ThirdParty(),
			'thirdPartyName' => NULL,
		]);

	}

	/** La tenue de l'exercice et l'assujettissement, pour la durée de la transaction. */
	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? \financialYear\FinancialYear::CASH : \financialYear\FinancialYear::ACCRUAL,
		]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, $eFinancialYear['startDate']);

	}

}
?>
