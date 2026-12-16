<?php
namespace vat;

/**
 * La date limite des déclarations mensuelles et trimestrielles (VatLib::getPeriodLimit()). Le simplifié agricole
 * trimestriel se dépose au plus tard le 5 du deuxième mois qui suit le trimestre (BOI-TVA-SECT-80-30-60-20 § 200), le mensuel
 * agricole le mois qui suit, au jour que fixe la structure (§ 130), comme le réel.
 *
 * La tenue ne change pas l'échéance, l'assujettissement décide s'il y a une période : les quatre régimes sont parcourus.
 * Les exercices sont montés à la main en 2033, que la structure de référence n'occupe pas, et ne sont jamais écrits.
 *
 * Lancement : dev/test package=vat file=PeriodLimit
 */
class PeriodLimitTest extends \account\AccountingTest {

	/** Les trimestres de l'année civile, échéance de chacun au 5 du deuxième mois, celui de décembre l'année suivante. */
	public function testAgriculturalQuarterIsDueOnTheFifthOfTheSecondMonth(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setHasVat($hasVat);

			$periods = $this->periods($accountingMode, '2033-01-01', '2033-12-31', \financialYear\FinancialYear::QUARTERLY);

			if($hasVat === FALSE) {
				$this->assertEquals([], $periods, $label.' : aucune période sans assujettissement');
				return;
			}

			$this->assertEquals([
				'2033-01-01>2033-03-31' => '2033-05-05',
				'2033-04-01>2033-06-30' => '2033-08-05',
				'2033-07-01>2033-09-30' => '2033-11-05',
				'2033-10-01>2033-12-31' => '2034-02-05',
			], $periods, $label.' : le 5 du deuxième mois, le quatrième trimestre en février de l\'année suivante');

		});

	}

	/** Le mensuel agricole garde son échéance du mois suivant, au jour de la structure. */
	public function testAgriculturalMonthIsDueTheFollowingMonth(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setHasVat($hasVat);

			$periods = $this->periods($accountingMode, '2033-01-01', '2033-12-31', \financialYear\FinancialYear::MONTHLY);

			if($hasVat === FALSE) {
				$this->assertEquals([], $periods, $label.' : aucune période sans assujettissement');
				return;
			}

			// Entrepreneur individuel hors Île-de-France dont le nom commence après la lettre h : le 19
			$this->assertEquals('2033-02-19', $periods['2033-01-01>2033-01-31'], $label.' : janvier en février');
			$this->assertEquals('2034-01-19', $periods['2033-12-01>2033-12-31'], $label.' : décembre en janvier de l\'année suivante');

		});

	}

	/** Le trimestriel du réel normal garde aussi le mois suivant. */
	public function testNormalQuarterIsDueTheFollowingMonth(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setHasVat($hasVat);

			$periods = $this->periods($accountingMode, '2033-01-01', '2033-12-31', \financialYear\FinancialYear::QUARTERLY, \financialYear\FinancialYear::REEL_NORMAL);

			if($hasVat === FALSE) {
				$this->assertEquals([], $periods, $label.' : aucune période sans assujettissement');
				return;
			}

			$this->assertEquals('2033-04-19', $periods['2033-01-01>2033-03-31'], $label.' : le mois qui suit');
			$this->assertEquals('2034-01-19', $periods['2033-10-01>2033-12-31'], $label.' : décembre en janvier');

		});

	}

	public function testLimitMonthRefusesAnnualReturns(): void {

		$this->assertEquals('2034-02', VatLib::getLimitMonth(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY, '2033-12-31'), 'trimestriel agricole');
		$this->assertEquals('2034-01', VatLib::getLimitMonth(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::MONTHLY, '2033-12-31'), 'mensuel agricole');

		try {
			VatLib::getLimitMonth(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::ANNUALLY, '2033-12-31');
			$this->assertFail('l\'échéance d\'une annuelle dépend de l\'exercice, getLimitMonth() doit la refuser');
		} catch(\Exception $e) {
			$this->assertException($e, 'An annual return limit depends on the financial year');
		}

	}

	/**
	 * Un exercice clos le 31 octobre : le trimestre de juillet à septembre, dû le 5 novembre, l'est après l'ouverture de
	 * l'exercice suivant, dont l'écran le compte aussi parmi les périodes encore dues (`$period['limit'] >= startDate`).
	 */
	public function testAQuarterDueAfterTheNextYearOpensIsStillDueThere(): void {

		$this->setHasVat(TRUE);

		$this->insertFinancialYear('2032-11-01', '2033-10-31');
		$eFinancialYearNext = $this->insertFinancialYear('2033-11-01', '2034-10-31');

		$periods = VatLib::getAllPeriodForDeclaration($this->structure(), $eFinancialYearNext);

		$this->assertTrue(array_key_exists('2033-07-01|2033-09-30', $periods), 'le troisième trimestre reste dû dans l\'exercice ouvert le 1er novembre');
		$this->assertEquals('2033-11-05', $periods['2033-07-01|2033-09-30']['limit'], 'au 5 novembre');
		$this->assertFalse(array_key_exists('2033-04-01|2033-06-30', $periods), 'le deuxième, dû le 5 août, ne l\'est plus');

	}

	/** Le mois limite de l'annuelle du simplifié agricole : mai de l'année suivante, ou le cinquième mois après la clôture sous option. */
	public function testAgriculturalAnnualLimitMonth(): void {

		$this->assertEquals('2034-05', VatLib::getAgriculturalAnnualLimitMonth('2033-12-31', FALSE), 'l\'année civile, en mai');
		$this->assertEquals('2033-11', VatLib::getAgriculturalAnnualLimitMonth('2033-06-30', TRUE), 'un exercice clos en juin, en novembre');
		$this->assertEquals('2034-02', VatLib::getAgriculturalAnnualLimitMonth('2033-09-30', TRUE), 'clos en septembre, en février');

	}

	/** Les mois des acomptes, d'après le tableau du § 40 de BOI-TVA-SECT-80-30-60-20, pour chaque mois d'ouverture. */
	public function testAgriculturalDepositMonths(): void {

		$this->assertEquals(['2033-05', '2033-08', '2033-11', '2034-02'], VatLib::getAgriculturalDepositMonths('2033-01-01', '2033-12-31'), 'l\'année civile, § 30');

		$expected = [
			1 => ['05', '08', '11', '02'],
			2 => ['05', '08', '11', '02'],
			3 => ['05', '08', '11', '02'],
			4 => ['08', '11', '02', '05'],
			5 => ['08', '11', '02', '05'],
			6 => ['08', '11', '02', '05'],
			7 => ['11', '02', '05', '08'],
			8 => ['11', '02', '05', '08'],
			9 => ['11', '02', '05', '08'],
			10 => ['02', '05', '08', '11'],
			11 => ['02', '05', '08', '11'],
			12 => ['02', '05', '08', '11'],
		];

		foreach($expected as $month => $depositMonths) {

			$from = sprintf('2033-%02d-01', $month);
			$to = date('Y-m-d', strtotime($from.' + 1 year - 1 day'));

			$this->assertEquals($depositMonths, array_map(fn(string $depositMonth) => substr($depositMonth, 5, 2), VatLib::getAgriculturalDepositMonths($from, $to)), 'un exercice ouvert le '.$from);

		}

		$this->assertEquals(['2033-05', '2033-08', '2033-11', '2034-02'], VatLib::getAgriculturalDepositMonths('2033-01-01', '2034-03-31'), 'un exercice de quinze mois n\'en verse que quatre');

	}

	/**
	 * Un cinquième de la TVA due, et la dispense sous 1 000 € de TVA avant déduction des immobilisations (CGI,
	 * art. 1693 bis). La base de 1 429 € passe le seuil, les 315 € dus après immobilisations font l'acompte.
	 */
	public function testAgriculturalDeposit(): void {

		$this->assertEquals(240.0, VatLib::getAgriculturalDeposit(1200.0, 1200.0), 'un cinquième');
		$this->assertEquals(63.0, VatLib::getAgriculturalDeposit(315.0, 1429.0), 'la dispense se juge avant immobilisations, l\'acompte après');
		$this->assertEquals(0.0, VatLib::getAgriculturalDeposit(999.0, 999.99), 'dispensée sous 1 000 €');
		$this->assertEquals(200.0, VatLib::getAgriculturalDeposit(1000.0, 1000.0), 'pas à 1 000 € tout juste');
		$this->assertEquals(0.0, VatLib::getAgriculturalDeposit(0.0, 1500.0), 'rien de dû, rien à verser');
		$this->assertEquals(0.0, VatLib::getAgriculturalDeposit(-300.0, 1500.0), 'une année en crédit non plus');

	}

	/** Le minimum d'un remboursement : 150 € à l'année, 760 € en cours d'année sur la CA3. */
	public function testRefundMinimum(): void {

		$this->assertEquals(150, VatLib::getRefundMinimum(Declaration::CA12A, '2033-12-31'), 'l\'annuelle agricole');
		$this->assertEquals(150, VatLib::getRefundMinimum(Declaration::CA12A, '2033-06-30'), 'même sous option');
		$this->assertEquals(150, VatLib::getRefundMinimum(Declaration::CA12, '2033-12-31'), 'la CA12');
		$this->assertEquals(150, VatLib::getRefundMinimum(Declaration::CA3, '2033-12-31'), 'la CA3 de décembre');
		$this->assertEquals(760, VatLib::getRefundMinimum(Declaration::CA3, '2033-09-30'), 'une CA3 en cours d\'année');

		$this->assertEquals(760, new Declaration(['cerfa' => Declaration::CA3, 'to' => '2033-09-30', 'refundEvent' => NULL])->getRefundMinimum(), 'la déclaration lit le même minimum');
		$this->assertEquals(150, new Declaration(['cerfa' => Declaration::CA12A, 'to' => '2033-12-31', 'refundEvent' => NULL])->getRefundMinimum(), 'à l\'année aussi');

	}

	private function insertFinancialYear(string $startDate, string $endDate): \financialYear\FinancialYear {

		$eFinancialYear = new \financialYear\FinancialYear([
			// Sans identité figée : l'exercice est tenu par la structure du jour
			'siret' => NULL,
			'startDate' => $startDate,
			'endDate' => $endDate,
			'status' => \financialYear\FinancialYear::OPEN,
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'accountingType' => \financialYear\FinancialYear::CASH,
			'vatSystem' => \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE,
			'vatFrequency' => \financialYear\FinancialYear::QUARTERLY,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

		// Hors build() et hors Lib : le cas veut deux exercices décalés voisins, sans le contrôle de chevauchement de
		// `build()` ni ce que `FinancialYearLib::create()` y ajoute (fonctionnalité de la structure, plan comptable), qu'il
		// ne lit pas. La transaction de la méthode l'emporte.
		\financialYear\FinancialYear::model()->insert($eFinancialYear);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		return $eFinancialYear;

	}

	/** Les périodes d'un exercice seul, par leurs bornes, avec leur date limite. */
	private function periods(string $accountingMode, string $startDate, string $endDate, string $vatFrequency, string $vatSystem = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE): array {

		$eFinancialYear = $this->financialYear(1, $accountingMode, $startDate, $endDate, $vatFrequency, $vatSystem);

		$periods = [];

		foreach(VatLib::getAllPeriodForFinancialYear($this->structure(), $eFinancialYear, new \Collection([1 => $eFinancialYear])) as $period) {
			$periods[$period['from'].'>'.$period['to']] = $period['limit'];
		}

		return $periods;

	}

	private function financialYear(int $id, string $accountingMode, string $startDate, string $endDate, string $vatFrequency, string $vatSystem = \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			// Sans identité figée : l'exercice est tenu par la structure du jour
			'siret' => NULL,
			'id' => $id,
			'startDate' => $startDate,
			'endDate' => $endDate,
			'accountingMode' => $accountingMode,
			'vatSystem' => $vatSystem,
			'vatFrequency' => $vatFrequency,
			'vatOptionDate' => NULL,
			'vatOptionFinancialYear' => NULL,
			'status' => \financialYear\FinancialYear::OPEN,
			'closeDate' => NULL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

	}

	/**
	 * La structure de référence, avec l'adresse et le nom qui fixent le jour du mois : le 19 pour un entrepreneur
	 * individuel hors Île-de-France dont le nom commence après la lettre h.
	 */
	private function structure(): \structure\Structure {

		return new \structure\Structure([
			'id' => $this->eStructure['id'],
			'type' => \structure\Structure::PRODUCER,
			'legalCountry' => \user\UserSetting::FR,
			'legalName' => 'Test',
			'legalPostcode' => '35000',
			'siret' => '12345678900010',
		]);

	}

	private function setHasVat(bool $hasVat): void {

		// Sans build(), qui demanderait le reste des réglages de TVA : seul l'assujettissement compte ici, dans la
		// transaction du cas
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
