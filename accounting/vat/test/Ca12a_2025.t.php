<?php
namespace vat;

/**
 * Formules du formulaire 3517-AGR-SD CA12A/CA12AE, millésime 2025 — régime simplifié de l'agriculture.
 *
 * Test purement unitaire : aucune connexion à la base n'est ouverte.
 *
 * Lancement : dev/test package=vat file=Ca12a_2025
 */
class Ca12a_2025Test extends \Test {

	private function context(array $sales = [], array $taxes = [], array $raw = [], float $previousCredit = 0, array $intracom = [], array $assetDisposal = []): array {

		$context = [
			'vatZone' => \product\ProductSetting::VAT_ZONE_FR,
			'sales' => [],
			'taxes' => [],
			'previousCredit' => $previousCredit,
			'cashLedgerSaleTax' => 0.0,
			'refundMinimum' => VatSetting::REFUND_MINIMUM_ANNUAL,
			'raw' => $raw + [
				'dutyFreePurchase' => 0.0,
				'exportations' => 0.0,
				'intracom' => 0.0,
				'otherNonTaxable' => 0.0,
				'nonTaxableSubsidies' => 0.0,
				'intracomAcquisition' => 0.0,
			],
			// Opérations autoliquidées, ventilées entre biens et prestations de services
			'intracom' => [
				'base' => ($intracom['base'] ?? []) + ['goods' => [], 'services' => []],
				'tax' => ($intracom['tax'] ?? []) + ['goods' => [], 'services' => []],
			],
			// Cessions d'immobilisations : base HT et TVA collectée par taux
			'assetDisposal' => $assetDisposal + ['base' => [], 'tax' => []],
			// Retraits passés au journal, puis apports et retraits que seule leur fiche porte (RawLib::assetInKindFromSheet())
			'assetWithdrawal' => ['base' => [], 'tax' => []],
			'selfConsumption' => ['base' => [], 'tax' => []],
			'assetInKindSheet' => [
				\asset\Asset::CONTRIBUTION => ['base' => [], 'tax' => []],
				\asset\Asset::WITHDRAWAL => ['base' => [], 'tax' => []],
			],
			// TVA antérieurement déduite à reverser, écrite par la pièce de sortie (RawLib::vatReversal())
			'vatReversal' => 0.0,
		];

		foreach($sales as $vatRate => $amount) {
			$context['sales'][(string)$vatRate] = ['amount' => $amount];
		}

		foreach($taxes as $account => $byRate) {
			foreach($byRate as $vatRate => $amount) {
				$context['taxes'][$account][(string)$vatRate] = ['amount' => $amount];
			}
		}

		return $context;

	}

	private function compute(array $context, array $input = [], int $precision = 0): array {

		return Ca12a_2025Lib::compute($context, $input, $precision);

	}

	public function testResolvesToTheRightForm(): void {

		$this->assertEquals(Ca12a_2025Lib::class, CerfaLib::resolve(Declaration::CA12A, 2025), 'millésime exact');
		$this->assertEquals(Ca12a_2026Lib::class, CerfaLib::resolve(Declaration::CA12A, 2031), 'millésime postérieur : dernier connu');
		$this->assertEquals(Declaration::CA12A, Ca12a_2025Lib::getType(), 'type du formulaire');

	}

	public function testBasesAndTaxesByRate(): void {

		$data = $this->compute($this->context(
			sales: ['20' => 1000, '10' => 500, '5.5' => 200, '2.1' => 100],
			taxes: ['44571' => ['20' => 200, '10' => 50, '5.5' => 11, '2.1' => 2.1]]
		));

		$this->assertEquals(1000.0, $data['0207-base'], 'ligne 04 - base 20 %');
		$this->assertEquals(200.0, $data['0207'], 'ligne 04 - taxe 20 %');
		$this->assertEquals(500.0, $data['0151-base'], 'ligne 5A - base 10 %');
		$this->assertEquals(200.0, $data['0105-base'], 'ligne 5C - base 5,5 %');
		$this->assertEquals(100.0, $data['0950-base'], 'ligne 09 - base à taux particulier');
		$this->assertEquals(263.0, $data['15-number'], 'ligne 15 - total de la TVA brute due');

	}

	/**
	 * Notice du 3517-AGR (n° 5406), ligne 02 : les opérations exonérées « notamment les primes et
	 * aides diverses ». Les ventes exonérées et les aides s'additionnent sur la ligne.
	 */
	public function testSubsidiesAddToOtherNonTaxable(): void {

		$data = $this->compute($this->context(raw: ['otherNonTaxable' => 300.0, 'nonTaxableSubsidies' => 7000.0]));

		$this->assertEquals(7300.0, $data['0033'], 'ligne 02 - ventes exonérées et primes et aides');

	}

	/**
	 * Dans les DOM, le 8,5 % et le 2,1 % de CGI 296 ont leurs lignes 07 et 06, et le 1,75 % de CGI 296
	 * bis va seul en ligne 09 des taux particuliers.
	 */
	public function testDomRatesAreReportedOnTheirOwnLines(): void {

		$context = $this->context(
			sales: ['8.5' => 1000, '2.1' => 1000, '1.75' => 2000],
			taxes: ['44571' => ['8.5' => 85, '2.1' => 21, '1.75' => 35]]
		);
		$context['vatZone'] = \product\ProductSetting::VAT_ZONE_DOM;

		$data = $this->compute($context);

		$this->assertEquals(1000.0, $data['0201-base'], 'ligne 07 - base 8,5 %');
		$this->assertEquals(85.0, $data['0201'], 'ligne 07 - taxe 8,5 %');
		$this->assertEquals(1000.0, $data['0100-base'], 'ligne 06 - base 2,1 %');
		$this->assertEquals(21.0, $data['0100'], 'ligne 06 - taxe 2,1 %');
		$this->assertEquals(2000.0, $data['0950-base'], 'ligne 09 - le 1,75 % seul, sans le 2,1 %');
		$this->assertEquals(35.0, $data['0950'], 'ligne 09 - taxe 1,75 %');
		$this->assertEquals(141.0, $data['15-number'], 'ligne 15 - les trois taxes');

		foreach(['0207' => '04', '0151' => '5A', '0105' => '5C'] as $field => $line) {
			$this->assertEquals(0.0, (float)($data[$field.'-base'] ?? 0.0), 'ligne '.$line.' - vide dans les DOM');
		}

	}

	/**
	 * Différence structurante avec le 3517-S : les acquisitions intracommunautaires ont leur propre
	 * ligne taxée, base et taxe sur la même ligne. La taxe autoliquidée ne se dilue donc pas dans la
	 * ligne du taux, où elle serait incohérente avec la base déclarée.
	 */
	public function testIntracomAcquisitionsHaveTheirOwnLine(): void {

		$data = $this->compute($this->context(
			sales: ['20' => 1000],
			taxes: ['44571' => ['20' => 200], '445662' => ['20' => 120]],
			intracom: [
				'base' => ['goods' => ['20' => 600.0]],
				'tax' => ['goods' => ['20' => 120.0]],
			]
		));

		$this->assertEquals(600.0, $data['0031-base'], 'ligne 13 - base des acquisitions intracommunautaires');
		$this->assertEquals(120.0, $data['0031'], 'ligne 13 - taxe due correspondante');

		$this->assertEquals(1000.0, $data['0207-base'], 'ligne 04 - base inchangée');
		$this->assertEquals(200.0, $data['0207'], 'ligne 04 - taxe sans l\'autoliquidée');

		$this->assertEquals(320.0, $data['15-number'], 'ligne 15 - les deux lignes y entrent');
		$this->assertEquals(120.0, $data['0702'], 'ligne 18 - la taxe déductible intracom compense');
		$this->assertEquals(200.0, $data['8900'], 'ligne 23 - l\'autoliquidation reste neutre');

	}

	/**
	 * Une prestation achetée à un assujetti non établi en France ne se déclare pas sur la même ligne
	 * qu'une acquisition intracommunautaire de biens : ligne 9C et non ligne 13.
	 */
	public function testServicesGoOnTheirOwnLine(): void {

		$data = $this->compute($this->context(
			taxes: ['445662' => ['20' => 120]],
			intracom: [
				'base' => ['services' => ['20' => 600.0]],
				'tax' => ['services' => ['20' => 120.0]],
			]
		));

		$this->assertEquals(600.0, $data['0044-base'], 'ligne 9C - base des prestations');
		$this->assertEquals(120.0, $data['0044'], 'ligne 9C - taxe due sur les prestations');
		$this->assertEquals(0.0, $data['0031-base'], 'ligne 13 - aucune acquisition de biens');
		$this->assertEquals(0.0, $data['0031'], 'ligne 13 - aucune taxe');
		$this->assertEquals(120.0, $data['15-number'], 'ligne 15 - la ligne 9C y entre');
		$this->assertEquals(0.0, $data['8900'], 'autoliquidation neutre');

	}

	/**
	 * Les deux natures coexistent sans se mélanger.
	 */
	public function testGoodsAndServicesAreSplit(): void {

		$data = $this->compute($this->context(
			taxes: ['445662' => ['20' => 200]],
			intracom: [
				'base' => ['goods' => ['20' => 500.0], 'services' => ['20' => 500.0]],
				'tax' => ['goods' => ['20' => 100.0], 'services' => ['20' => 100.0]],
			]
		));

		$this->assertEquals(500.0, $data['0031-base'], 'ligne 13 - base des biens');
		$this->assertEquals(100.0, $data['0031'], 'ligne 13 - taxe des biens');
		$this->assertEquals(500.0, $data['0044-base'], 'ligne 9C - base des prestations');
		$this->assertEquals(100.0, $data['0044'], 'ligne 9C - taxe des prestations');
		$this->assertEquals(200.0, $data['15-number'], 'ligne 15 - les deux lignes');
		$this->assertEquals(0.0, $data['8900'], 'autoliquidation neutre');

	}

	/**
	 * La TVA d'une cession est isolée sur sa ligne dédiée : elle ne doit pas figurer en plus dans la
	 * ligne du taux, sans quoi elle serait comptée deux fois dans le total de TVA brute.
	 *
	 * Le produit de cession est saisi sur le compte 757 ; l'immobilisation n'est pas rattachée à
	 * cette écriture, c'est le compte qui l'identifie.
	 */
	public function testDisposalNotCountedTwice(): void {

		$data = $this->compute($this->context(
			sales: ['20' => 2500], // 1 000 de ventes + 1 500 de cession, le 757 étant un compte de produit
			taxes: ['44571' => ['20' => 500]], // 200 sur les ventes + 300 sur la cession
			assetDisposal: ['base' => ['20' => 1500.0], 'tax' => ['20' => 300.0]]
		));

		$this->assertEquals(1500.0, $data['0970-base'], 'ligne 10 - base de la cession');
		$this->assertEquals(300.0, $data['0970'], 'ligne 10 - TVA sur la cession');
		$this->assertEquals(200.0, $data['0207'], 'ligne du taux - la TVA de cession en est retirée');
		$this->assertEquals(500.0, $data['15-number'], 'total de TVA brute - chaque part comptée une fois');

	}

	/**
	 * Sans cession, rien ne change dans la ligne du taux.
	 */
	public function testNoDisposalLeavesRateLineUntouched(): void {

		$data = $this->compute($this->context(sales: ['20' => 2500], taxes: ['44571' => ['20' => 500]]));

		$this->assertEquals(500.0, $data['0207'], 'ligne du taux inchangée');
		$this->assertEquals(0.0, $data['0970'], 'aucune cession');

	}

	/**
	 * La ligne du taux se déclare en base × taux (CGI, art. 283, 3, décidé le 2026-11-15) : le 4457 de la
	 * comptabilité reste lisible à côté, et seul un écart d'au moins un euro est relevé, l'arrondi à l'euro du
	 * formulaire expliquant le reste.
	 */
	public function testRateLineIsBaseTimesRate(): void {

		$data = $this->compute($this->context(sales: ['20' => 1000], taxes: ['44571' => ['20' => 230]]), precision: 2);

		$this->assertEquals(200.0, $data['0207'], 'ligne 04 - base × taux');
		$this->assertEquals(230.0, $data['0207-accounted'], 'le 4457 de la comptabilité');
		$this->assertEquals(['0207' => 30.0], Ca12a_2025Lib::getRateTaxGaps($data), 'excédent relevé');
		$this->assertEquals(['0207' => 30.0], Ca12a_2025Lib::getRateTaxUndeclared($data, ['0207' => 200]), 'excédent non déclaré');
		$this->assertEquals([], Ca12a_2025Lib::getRateTaxUndeclared($data, ['0207' => 230]), 'excédent déclaré sur la ligne');
		$this->assertEquals(30.0, Ca12a_2025Lib::getRateTaxAccountedGap($data), 'écart soldé par la liquidation');

		$short = $this->compute($this->context(sales: ['20' => 1000], taxes: ['44571' => ['20' => 190]]), precision: 2);

		$this->assertEquals(['0207' => -10.0], Ca12a_2025Lib::getRateTaxGaps($short), 'manque relevé');
		$this->assertEquals([], Ca12a_2025Lib::getRateTaxUndeclared($short, ['0207' => 200]), 'un manque ne bloque rien');

		$rounded = $this->compute($this->context(sales: ['20' => 1000], taxes: ['44571' => ['20' => 200.6]]), precision: 2);

		$this->assertEquals([], Ca12a_2025Lib::getRateTaxGaps($rounded), 'un écart d\'arrondi n\'est pas relevé');

	}

	public function testGrossTotalIncludesReversalsAndAdditions(): void {

		$context = $this->context(sales: ['20' => 1000], taxes: ['44571' => ['20' => 200]]);

		$this->assertEquals(200.0, $this->compute($context)['15-number'], 'ligne 15 sans régularisation');

		$data = $this->compute($context, ['0600' => 50, '0602' => 30]);

		$this->assertEquals(280.0, $data['15-number'], 'ligne 15 - lignes 14 et 4B comprises');

	}

	public function testDeductibleTotal(): void {

		$data = $this->compute(
			$this->context(taxes: ['44562' => ['20' => 100], '44566' => ['20' => 50]], previousCredit: 40),
			['0059' => 10, '0603' => 5]
		);

		$this->assertEquals(100.0, $data['0703'], 'ligne 17 - immobilisations');
		$this->assertEquals(50.0, $data['0702'], 'ligne 18 - autres biens et services');
		$this->assertEquals(40.0, $data['0058'], 'ligne 19 - crédit antérieur');
		$this->assertEquals(205.0, $data['21-number'], 'ligne 21 - total de la TVA déductible');

	}

	public function testVatDueAndCreditAreExclusive(): void {

		$due = $this->compute($this->context(sales: ['20' => 1500], taxes: ['44571' => ['20' => 300], '44566' => ['20' => 100]]));

		$this->assertEquals(200.0, $due['8900'], 'ligne 23 - TVA due');
		$this->assertEquals(0.0, $due['0705'], 'ligne 24 - pas de crédit');

		$credit = $this->compute($this->context(sales: ['20' => 500], taxes: ['44571' => ['20' => 100], '44566' => ['20' => 300]]));

		$this->assertEquals(0.0, $credit['8900'], 'ligne 23 - pas de TVA due');
		$this->assertEquals(200.0, $credit['0705'], 'ligne 24 - crédit de TVA');

	}

	public function testBalanceDueAfterInstalments(): void {

		$data = $this->compute(
			$this->context(sales: ['20' => 5000], taxes: ['44571' => ['20' => 1000]]),
			['0018' => 400]
		);

		$this->assertEquals(1000.0, $data['8900'], 'ligne 23 - TVA due');
		$this->assertEquals(600.0, $data['28-number'], 'ligne 28 - solde dû après acomptes');
		$this->assertEquals(0.0, $data['29-number'], 'ligne 29 - pas d\'excédent');

	}

	public function testExcessPaymentWhenInstalmentsExceedVatDue(): void {

		$data = $this->compute(
			$this->context(sales: ['20' => 2000], taxes: ['44571' => ['20' => 400]]),
			['0018' => 700]
		);

		$this->assertEquals(0.0, $data['28-number'], 'ligne 28 non servie');
		$this->assertEquals(300.0, $data['29-number'], 'ligne 29 - excédent de versement');

	}

	/**
	 * Ligne 30 = lignes 24 + 29 : le crédit dégagé et l'excédent d'acomptes s'additionnent.
	 */
	public function testExcessBalanceSumsCreditAndExcessPayment(): void {

		$data = $this->compute(
			$this->context(taxes: ['44566' => ['20' => 200]]),
			['0018' => 500]
		);

		$this->assertEquals(200.0, $data['0705'], 'ligne 24 - crédit de TVA');
		$this->assertEquals(500.0, $data['29-number'], 'ligne 29 - excédent de versement');
		$this->assertEquals(700.0, $data['0020'], 'ligne 30 - solde excédentaire = 24 + 29');
		$this->assertEquals(700.0, $data['36-number'], 'ligne 36 - report du solde excédentaire');

	}

	/**
	 * Le 3517-AGR ne connaît pas l'imputation du crédit sur les acomptes : le crédit à reporter ne
	 * retranche que le remboursement demandé.
	 */
	public function testCreditToCarryForward(): void {

		$context = $this->context(taxes: ['44566' => ['20' => 1000]]);

		$this->assertEquals(1000.0, $this->compute($context)['8003'], 'ligne 38 - crédit intégralement reporté');

		$data = $this->compute($context, ['reimburse-d' => 300]);

		$this->assertEquals(300.0, $data['8002'], 'ligne 37 - remboursement demandé');
		$this->assertEquals(700.0, $data['8003'], 'ligne 38 - net du remboursement');

	}

	public function testRefundBlock(): void {

		$data = $this->compute(
			$this->context(taxes: ['44566' => ['20' => 400]]),
			['0018' => 100, 'reimburse-d' => 150]
		);

		$this->assertEquals(400.0, $data['reimburse-a'], 'ligne 42 - crédit dégagé');
		$this->assertEquals(100.0, $data['reimburse-b'], 'ligne 43 - excédent de versement');
		$this->assertEquals(500.0, $data['reimburse-c'], 'ligne 44 - maximum remboursable');
		$this->assertEquals(350.0, $data['reimburse-e'], 'ligne 46 - crédit reportable');

	}

	/**
	 * La ligne 42 ne reçoit que le crédit remboursable : 150 € au moins à l'euro arrondi, sauf événement, qui lève le
	 * minimum. En dessous, le crédit se reporte en ligne 38, et l'excédent de versement se rembourse seul (R-94).
	 */
	public function testRefundableCreditOnlyAboveTheMinimum(): void {

		foreach([[149.49, 0.0], [149.50, 149.50], [150.0, 150.0]] as [$credit, $expected]) {
			$data = $this->compute($this->context(taxes: ['44566' => ['20' => $credit]]), precision: 2);
			$this->assertEquals($expected, $data['reimburse-a'], 'ligne 42 - crédit de '.$credit.' €');
		}

		$context = $this->context(taxes: ['44566' => ['20' => 120]]);
		$data = $this->compute($context, ['0018' => 100]);

		$this->assertEquals(0.0, $data['reimburse-a'], 'ligne 42 - crédit de 120 € sous le minimum');
		$this->assertEquals(100.0, $data['reimburse-b'], 'ligne 43 - excédent de versement, sans minimum');
		$this->assertEquals(100.0, $data['reimburse-c'], 'ligne 44 - l\'excédent seul');
		$this->assertEquals(220.0, $data['0020'], 'ligne 30 - le solde excédentaire garde le crédit');
		$this->assertEquals(220.0, $data['8003'], 'ligne 38 - le solde excédentaire se reporte, aucun remboursement n\'étant demandé');

		// Un événement déclaré dans la demande lève le minimum
		$context['refundMinimum'] = 0;
		$data = $this->compute($context, ['0018' => 100, 'reimburse-d' => 220]);

		$this->assertEquals(120.0, $data['reimburse-a'], 'ligne 42 - crédit de 120 € avec un événement');
		$this->assertEquals(220.0, $data['reimburse-c'], 'ligne 44 - crédit et excédent');
		$this->assertEquals(0.0, $data['reimburse-e'], 'ligne 46 - rien à reporter');

	}

	public function testNetVatDueAndTotalToPay(): void {

		$data = $this->compute(
			$this->context(sales: ['20' => 5000], taxes: ['44571' => ['20' => 1000]]),
			['0018' => 300, '4220' => 90]
		);

		$this->assertEquals(700.0, $data['28-number'], 'ligne 28 - solde dû');
		$this->assertEquals(700.0, $data['8901'], 'ligne 39 - TVA nette due');
		$this->assertEquals(90.0, $data['40-number'], 'ligne 40 - taxes assimilées');
		$this->assertEquals(790.0, $data['9992'], 'ligne 41 - total à payer');

	}

	public function testAssimilatedTaxesAreDueEvenWhenCreditor(): void {

		$data = $this->compute(
			$this->context(taxes: ['44566' => ['20' => 300]]),
			['4220' => 90]
		);

		$this->assertEquals(300.0, $data['0705'], 'ligne 24 - crédit de TVA');
		$this->assertEquals(0.0, $data['8901'], 'ligne 39 - aucune TVA nette due');
		$this->assertEquals(90.0, $data['9992'], 'ligne 41 - les taxes assimilées restent dues');

	}

	/**
	 * Sans majoration servie, les totaux ne portent que les accises elles-mêmes.
	 */
	public function testExcisesWithoutSurcharges(): void {

		$data = $this->compute($this->context(), [
			'electricite' => 100, 'X1' => 40,
			'gaz' => 50, 'X2' => 20,
			'charbon' => 30, 'X3' => 10,
			'ZB' => 25, // gazole non routier agricole
		]);

		$this->assertEquals(60.0, $data['Y1'], 'reliquat sur l\'électricité');
		$this->assertEquals(30.0, $data['Y2'], 'reliquat sur le gaz');
		$this->assertEquals(20.0, $data['Y3'], 'reliquat sur les charbons');
		$this->assertEquals(70.0, $data['X4'], 'total du crédit imputé');
		$this->assertEquals(25.0, $data['Z4'], 'accise due, gazole non routier agricole compris');
		$this->assertEquals(70.0, $data['8103'], 'ligne X5');
		$this->assertEquals(25.0, $data['8123'], 'ligne Z5');

	}

	/**
	 * Les majorations d'accise (M1 à M9) entrent bien dans les trois totaux du cadre V :
	 * X4 = X1+X2+X3+XA+M1+M2+M3, Y4 = Y1+Y2+Y3+YA+M4+M5+M6, Z4 = Z1+Z2+Z3+ZB+M7+M8+M9.
	 *
	 * Elles s'appliquent aux tarifs pleins d'accise sur l'électricité, les gaz naturels et les
	 * charbons depuis le 1er août 2025 (CIBS, art. L. 312-37-1).
	 */
	public function testExcisesWithSurcharges(): void {

		$data = $this->compute($this->context(), [
			'electricite' => 100, 'X1' => 40,
			'gaz' => 50, 'X2' => 20,
			'charbon' => 30, 'X3' => 10,
			'electricite-majoration' => 18, 'M1' => 12,
			'gaz-majoration' => 10, 'M2' => 4,
			'charbon-majoration' => 6, 'M3' => 5,
			'ZB' => 25, 'M7' => 3, 'M8' => 2, 'M9' => 1,
		]);

		$this->assertEquals(6.0, $data['M4'], 'reliquat de majoration sur l\'électricité');
		$this->assertEquals(6.0, $data['M5'], 'reliquat de majoration sur le gaz');
		$this->assertEquals(1.0, $data['M6'], 'reliquat de majoration sur les charbons');

		$this->assertEquals(91.0, $data['X4'], 'ligne X4 - majorations imputées comprises');
		$this->assertEquals(123.0, $data['Y4'], 'ligne Y4 - reliquats de majoration compris');
		$this->assertEquals(31.0, $data['Z4'], 'ligne Z4 - versements de majoration compris');

		$this->assertEquals(91.0, $data['8103'], 'ligne X5');
		$this->assertEquals(123.0, $data['8113'], 'ligne Y5');
		$this->assertEquals(31.0, $data['8123'], 'ligne Z5');

	}

	/**
	 * Le crédit de majoration s'impute sur la TVA au même titre que celui d'accise : la TVA nette
	 * due (ligne 39) est diminuée de la ligne X5, majorations comprises.
	 */
	public function testSurchargeCreditReducesNetVatDue(): void {

		$data = $this->compute(
			$this->context(sales: ['20' => 5000], taxes: ['44571' => ['20' => 1000]]),
			['X1' => 100, 'M1' => 50]
		);

		$this->assertEquals(150.0, $data['8103'], 'ligne X5 - crédit d\'accise imputé');
		$this->assertEquals(850.0, $data['8901'], 'ligne 39 - TVA nette due');

	}

	public function testAgriculturalAssimilatedTaxes(): void {

		$data = $this->compute($this->context(), [
			'4220' => 90, // taxe sur le chiffre d'affaires des exploitants agricoles
			'4321-a' => 10000, // produits phytopharmaceutiques, 0,9 %
			'4321-b' => 5000, // produits phytopharmaceutiques, 0,1 %
			'4250-number' => 2, // agrément alimentation animale
			'4253' => 40, // redevance sanitaire d'abattage
		], precision: 2);

		$this->assertEquals(95.0, $data['4321'], 'ligne 56A - produits phytopharmaceutiques');
		$this->assertEquals(250.0, $data['4250'], 'ligne 54 - 2 établissements à 125 €');
		$this->assertEquals(475.0, $data['40-number'], 'ligne 40 - total des taxes assimilées');

	}

	public function testComputedFieldsAreNeverTakenFromInput(): void {

		$data = $this->compute(
			$this->context(sales: ['20' => 1000], taxes: ['44571' => ['20' => 200]]),
			['15-number' => 99999, '0020' => 88888, '9992' => 77777]
		);

		$this->assertEquals(200.0, $data['15-number'], 'ligne 15 recalculée');
		$this->assertEquals(0.0, $data['0020'], 'ligne 30 recalculée');
		$this->assertEquals(200.0, $data['9992'], 'ligne 41 recalculée');

	}

	/**
	 * Les cases que VatLib::generateOperationsFromDeclaration() lit pour proposer les écritures de
	 * liquidation.
	 *
	 * Le 3517-AGR ne porte pas les mêmes numéros de ligne que le 3517-S — total de TVA brute en 15 et
	 * non en 19, acomptes en 25 et non en 30 : un aiguillage qui ne connaîtrait que la CA3 et la CA12
	 * lirait des cases absentes, et proposerait des écritures fausses sans rien signaler.
	 */
	public function testFieldsReadByTheAccountingProposal(): void {

		$data = $this->compute($this->context(sales: ['20' => 1000], taxes: ['44571' => ['20' => 200]]));

		foreach(['15-number', '0058', '0703', '0702', '8002', '8003', '8901'] as $field) {
			$this->assertEquals(TRUE, array_key_exists($field, $data), 'case '.$field.' lue par les écritures de liquidation');
		}

		$this->assertEquals(FALSE, array_key_exists('19-number', $data), 'le total de TVA brute du 3517-S n\'existe pas ici');

	}

	/**
	 * Des avoirs qui dépassent les ventes d'un taux : la ligne du taux revient à zéro et sa taxe, base × taux, va en
	 * ligne 20. Le 4457 du taux reste lu tel quel : l'écart se mesure sur la ligne d'avant le report, que le report ne
	 * crée ni n'efface. La base de dispense des acomptes et la TVA due ne bougent pas.
	 */
	public function testCreditNotesOverSalesAreCarriedToLine20(): void {

		$context = $this->context(sales: ['20' => -300, '10' => 1000], taxes: ['44571' => ['20' => -60, '10' => 100]]);
		$data = $this->compute($context, precision: 2);

		$this->assertEquals(0.0, $data['0207-base'], 'ligne 04 - base 20 % ramenée à zéro');
		$this->assertEquals(0.0, $data['0207'], 'ligne 04 - taxe 20 % ramenée à zéro');
		$this->assertEquals(-60.0, $data['0207-accounted'], 'le 4457 du taux, tel quel');
		$this->assertEquals(60.0, $data['0207-credit-notes'], 'la part du taux reportée');
		$this->assertEquals(100.0, $data['0151'], 'ligne 5A - taxe 10 % inchangée');
		$this->assertEquals(60.0, $data['0059'], 'ligne 20 - taxe des avoirs en excès');
		$this->assertEquals(60.0, $data['0059-credit-notes'], 'repère de la liquidation');
		$this->assertEquals(100.0, $data['15-number'], 'ligne 15 - TVA brute sans ligne négative');
		$this->assertEquals(40.0, $data['8900'], 'ligne 23 - 100 - 60, comme avant le report');
		$this->assertEquals([], Ca12a_2025Lib::getRateTaxGaps($data), 'aucun écart créé par le report');
		$this->assertEquals(0.0, Ca12a_2025Lib::getRateTaxAccountedGap($data), 'rien à solder en plus par la liquidation');
		$this->assertEquals(['due' => 40.0, 'dueBeforeAssets' => 40.0], Ca12a_2025Lib::getDepositBases($data), 'acomptes : base de dispense 100 - 60, comme avant le report');
		$this->assertEquals(['due' => 40.0, 'dueBeforeAssets' => 40.0], Ca12a_2025Lib::getDepositBases(['8900' => 40, '15-number' => 40, '0702' => 0]), 'déclaration enregistrée avant le report, ligne négative comprise : lue sans la clé');

		// Un 4457 qui porte 10 de moins que base × taux : l'écart reste relevé, de la même valeur qu'avant le report
		$gap = $this->compute($this->context(sales: ['20' => -300], taxes: ['44571' => ['20' => -50]]), precision: 2);

		$this->assertEquals(['0207' => 10.0], Ca12a_2025Lib::getRateTaxGaps($gap), 'écart d\'avant le report');
		$this->assertEquals(['0207' => 10.0], Ca12a_2025Lib::getRateTaxUndeclared($gap, ['0207' => 0]), 'le 4457 dépasse la ligne d\'avant le report');
		$this->assertEquals(['0207' => 10.0], Ca12a_2025Lib::getRateTaxUndeclared($gap, ['0207' => -60]), 'déclaration enregistrée avant le report, ligne négative telle quelle : même excès');
		$this->assertEquals([], Ca12a_2025Lib::getRateTaxUndeclared($gap, ['0207' => -50]), 'déclaration enregistrée avant le report qui déclare le 4457 : rien de non déclaré, la liquidation passe');
		$this->assertEquals(10.0, Ca12a_2025Lib::getRateTaxAccountedGap($gap), 'écart soldé par la liquidation');

	}

	/**
	 * Une base reportée de 2 à 20 % donne une taxe de 0,40, arrondie à -0 à l'euro : rien ne se reporte, et la ligne vaut
	 * 0 et non -0, comme E2 sur la CA3. L'égalité de deux flottants ne distingue pas -0 de 0, leur écriture le fait.
	 */
	public function testRateLineRoundedToMinusZeroIsZero(): void {

		$data = $this->compute($this->context(sales: ['20' => -2], taxes: ['44571' => ['20' => -0.4]]));

		$this->assertEquals('0', (string)$data['0207'], 'ligne 04 - taxe à 0, pas à -0');
		$this->assertEquals('0', (string)$data['0207-base'], 'ligne 04 - base reportée');
		$this->assertFalse(array_key_exists('0207-credit-notes', $data), 'aucune taxe reportée pour le taux');
		$this->assertEquals('0', (string)$data['0059'], 'ligne 20 - rien');

		$base = $this->compute($this->context(sales: ['20' => -0.4], taxes: ['44571' => ['20' => -0.08]]));

		$this->assertEquals('0', (string)$base['0207-base'], 'ligne 04 - base de -0,40 à 0, pas à -0');
		$this->assertEquals('0', (string)$base['0207'], 'ligne 04 - taxe à 0, pas à -0');

	}

}
?>
