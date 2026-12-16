<?php
namespace vat;

/**
 * Formules du formulaire 3517-S-SD CA12/CA12E (n°11417*26), millésime 2024, vérifiées contre la
 * notice 3517-S-NOT-SD (n°51306#17).
 *
 * Test purement unitaire : aucune connexion à la base n'est ouverte.
 *
 * Lancement : dev/test package=vat file=Ca12_2024
 */
class Ca12_2024Test extends \Test {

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

		return Ca12_2024Lib::compute($context, $input, $precision);

	}

	/**
	 * Deux acomptes, exigibles en juillet et décembre, chacun avec un montant payé et un montant
	 * restant dû.
	 */
	private function deposits(float $firstPaid, float $secondPaid, float $firstNotPaid = 0, float $secondNotPaid = 0): array {

		return [
			'deposit' => [
				0 => ['paid' => $firstPaid, 'not-paid' => $firstNotPaid],
				1 => ['paid' => $secondPaid, 'not-paid' => $secondNotPaid],
			],
		];

	}

	public function testResolvesToTheRightForm(): void {

		$this->assertEquals(Ca12_2024Lib::class, CerfaLib::resolve(Declaration::CA12, 2024), 'millésime exact');
		$this->assertEquals(Ca12_2024Lib::class, CerfaLib::resolve(Declaration::CA12, 2020), 'millésime antérieur : plus ancien formulaire connu');

	}

	public function testRateOf21IsReportedOnLine09(): void {

		$data = $this->compute($this->context(
			sales: ['2.1' => 1000],
			taxes: ['44571' => ['2.1' => 21]]
		));

		$this->assertEquals(1000.0, $data['0950-base'], 'ligne 09 - base à taux particulier');
		$this->assertEquals(21.0, $data['0950'], 'ligne 09 - taxe à taux particulier');
		$this->assertEquals(21.0, $data['16-number'], 'ligne 16 - le 2,1 % entre dans la taxe due');

	}

	/**
	 * Dans les DOM, le 8,5 % et le 2,1 % de CGI 296 ont leurs lignes 07 et 08, et le 1,75 % de CGI 296
	 * bis va seul en ligne 09, où la notice 51306#17 le renvoie.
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
		$this->assertEquals(1000.0, $data['0100-base'], 'ligne 08 - base 2,1 %');
		$this->assertEquals(21.0, $data['0100'], 'ligne 08 - taxe 2,1 %');
		$this->assertEquals(2000.0, $data['0950-base'], 'ligne 09 - le 1,75 % seul, sans le 2,1 %');
		$this->assertEquals(35.0, $data['0950'], 'ligne 09 - taxe 1,75 %');
		$this->assertEquals(141.0, $data['16-number'], 'ligne 16 - les trois taxes');

		foreach(['0207' => '5A', '0105' => '06', '0151' => '6C'] as $field => $line) {
			$this->assertEquals(0.0, (float)($data[$field.'-base'] ?? 0.0), 'ligne '.$line.' - vide dans les DOM');
		}

	}

	public function testGrossVatDue(): void {

		$context = $this->context(taxes: ['44571' => ['20' => 200]]);

		$this->assertEquals(200.0, $this->compute($context)['19-number'], 'ligne 19 sans autre TVA due');

		$data = $this->compute($context, ['0983' => 40, '0600' => 30, '0602' => 10]);

		$this->assertEquals(200.0, $data['16-number'], 'ligne 16 - total de la taxe due');
		$this->assertEquals(280.0, $data['19-number'], 'ligne 19 - lignes 16 + 17 + 18 + AD');

	}

	/**
	 * Le 3517-S n'a pas de ligne pour les acquisitions intracommunautaires de biens : leur taxe
	 * rejoint la ligne du taux. Les prestations, elles, ont la ligne AC avec base et taxe — les y
	 * laisser ET les reporter dans la ligne du taux les compterait deux fois.
	 */
	public function testServicesUseLineACWithoutDoubleCounting(): void {

		$data = $this->compute($this->context(
			sales: ['20' => 1000],
			taxes: ['44571' => ['20' => 200], '445662' => ['20' => 200]],
			intracom: [
				'base' => ['goods' => ['20' => 600.0], 'services' => ['20' => 400.0]],
				'tax' => ['goods' => ['20' => 120.0], 'services' => ['20' => 80.0]],
			]
		));

		$this->assertEquals(320.0, $data['0207'], 'ligne 5A - TVA collectée et acquisitions de biens seulement');
		$this->assertEquals(400.0, $data['0044-base'], 'ligne AC - base des prestations');
		$this->assertEquals(80.0, $data['0044'], 'ligne AC - taxe des prestations');

		$this->assertEquals(400.0, $data['16-number'], 'ligne 16 - chaque taxe comptée une seule fois');
		$this->assertEquals(200.0, $data['8900'], 'ligne 28 - seule la TVA collectée reste due');

	}

	public function testDeductibleTotals(): void {

		$data = $this->compute(
			$this->context(taxes: ['44562' => ['20' => 100], '44566' => ['20' => 50]], previousCredit: 40),
			['0704' => 25, '0059' => 10, '0603' => 5]
		);

		$this->assertEquals(75.0, $data['22-number'], 'ligne 22 - déductions sur factures et forfaitaires');
		$this->assertEquals(100.0, $data['0703'], 'ligne 23 - TVA sur immobilisations');
		$this->assertEquals(40.0, $data['0058'], 'ligne 24 - crédit antérieur');
		$this->assertEquals(230.0, $data['26-number'], 'ligne 26 - total de la TVA déductible');

	}

	public function testVatDueAndCreditAreExclusive(): void {

		$due = $this->compute($this->context(taxes: ['44571' => ['20' => 300], '44566' => ['20' => 100]]));

		$this->assertEquals(200.0, $due['8900'], 'ligne 28 - TVA due');
		$this->assertEquals(0.0, $due['0705'], 'ligne 29 - pas de crédit');

		$credit = $this->compute($this->context(taxes: ['44571' => ['20' => 100], '44566' => ['20' => 300]]));

		$this->assertEquals(0.0, $credit['8900'], 'ligne 28 - pas de TVA due');
		$this->assertEquals(200.0, $credit['0705'], 'ligne 29 - crédit de TVA');

	}

	public function testInstalmentsAreTotalled(): void {

		$data = $this->compute($this->context(), $this->deposits(550, 400, 0, 100));

		$this->assertEquals(950.0, $data['deposit[total][paid]'], 'total 1 - acomptes effectivement payés');
		$this->assertEquals(100.0, $data['deposit[total][not-paid]'], 'total 2 - acomptes restant à payer');
		$this->assertEquals(1050.0, $data['0018'], 'ligne 30 - acomptes payés et restant dus');

	}

	public function testBalanceDueAfterInstalments(): void {

		$data = $this->compute(
			$this->context(taxes: ['44571' => ['20' => 1000]]),
			$this->deposits(300, 200)
		);

		$this->assertEquals(1000.0, $data['8900'], 'ligne 28 - TVA due');
		$this->assertEquals(500.0, $data['0018'], 'ligne 30 - acomptes');
		$this->assertEquals(500.0, $data['33-number'], 'ligne 33 - solde dû');
		$this->assertEquals(0.0, $data['34-number'], 'ligne 34 - pas d\'excédent');

	}

	/**
	 * La notice est explicite : « Si le solde dû est négatif, utilisez les lignes 34 et 35 (ne
	 * remplissez pas la ligne 33) ».
	 */
	public function testExcessPaymentWhenInstalmentsExceedVatDue(): void {

		$data = $this->compute(
			$this->context(taxes: ['44571' => ['20' => 400]]),
			$this->deposits(500, 300)
		);

		$this->assertEquals(400.0, $data['8900'], 'ligne 28 - TVA due');
		$this->assertEquals(0.0, $data['33-number'], 'ligne 33 non servie');
		$this->assertEquals(400.0, $data['34-number'], 'ligne 34 - excédent de versement');

	}

	/**
	 * Ligne 35 = lignes 29 + 34. C'est une somme, et non une différence : une structure qui dégage
	 * un crédit de TVA tout en ayant versé des acomptes récupère les deux.
	 */
	public function testExcessBalanceSumsCreditAndExcessPayment(): void {

		$data = $this->compute(
			$this->context(taxes: ['44566' => ['20' => 200]]),
			$this->deposits(300, 200)
		);

		$this->assertEquals(200.0, $data['0705'], 'ligne 29 - crédit de TVA');
		$this->assertEquals(500.0, $data['34-number'], 'ligne 34 - excédent de versement');
		$this->assertEquals(700.0, $data['0020'], 'ligne 35 - solde excédentaire = 29 + 34');
		$this->assertEquals(700.0, $data['49-number'], 'ligne 49 - report du solde excédentaire');

	}

	public function testCreditToCarryForwardDeductsRefundAndInstalmentCredit(): void {

		$context = $this->context(taxes: ['44566' => ['20' => 1000]]);

		$this->assertEquals(1000.0, $this->compute($context)['8003'], 'ligne 51 - crédit intégralement reporté');

		$data = $this->compute($context, ['reimburse-d' => 300, '8004' => 200]);

		$this->assertEquals(300.0, $data['8002'], 'ligne 50 - remboursement demandé');
		$this->assertEquals(500.0, $data['8003'], 'ligne 51 - net du remboursement et de l\'imputation sur acomptes');

	}

	public function testRefundBlock(): void {

		$data = $this->compute(
			$this->context(taxes: ['44566' => ['20' => 400]]),
			$this->deposits(100, 0) + ['reimburse-d' => 150]
		);

		$this->assertEquals(400.0, $data['reimburse-a'], 'cadre VII (a) - crédit dégagé');
		$this->assertEquals(100.0, $data['34-number'], 'cadre VII (b) - excédent de versement');
		$this->assertEquals(100.0, $data['reimburse-b'], 'cadre VII (b) - report de la ligne 34');
		$this->assertEquals(500.0, $data['reimburse-c'], 'cadre VII (c) - maximum remboursable');
		$this->assertEquals(350.0, $data['reimburse-e'], 'cadre VII (e) - crédit reportable = c - d');

	}

	/**
	 * La case (a) ne reçoit que le crédit remboursable, 150 € au moins sauf événement (R-94).
	 */
	public function testRefundableCreditOnlyAboveTheMinimum(): void {

		$context = $this->context(taxes: ['44566' => ['20' => 120]]);

		$this->assertEquals(0.0, $this->compute($context)['reimburse-a'], 'cadre VII (a) - crédit de 120 € sous le minimum');
		$this->assertEquals(120.0, $this->compute($context)['0020'], 'ligne 35 - le solde excédentaire le garde');

		$context['refundMinimum'] = 0;

		$this->assertEquals(120.0, $this->compute($context)['reimburse-a'], 'cadre VII (a) - crédit de 120 € avec un événement');

	}

	/**
	 * La case (b) du cadre VII reporte la ligne 34 : elle est calculée, jamais reprise du POST, sans
	 * quoi la valeur affichée pourrait différer de celle qui entre dans le maximum remboursable (c).
	 */
	public function testRefundExcessIsDerivedNotEntered(): void {

		$this->assertEquals(
			TRUE,
			in_array('reimburse-b', Ca12_2024Lib::getComputedFields()),
			'cadre VII (b) - case dérivée'
		);

		$data = $this->compute(
			$this->context(taxes: ['44566' => ['20' => 400]]),
			$this->deposits(100, 0) + ['reimburse-b' => 9999]
		);

		$this->assertEquals(100.0, $data['reimburse-b'], 'la saisie est ignorée au profit de la ligne 34');
		$this->assertEquals(500.0, $data['reimburse-c'], 'le maximum remboursable reste cohérent');

	}

	public function testNetVatDueAndTotalToPay(): void {

		$data = $this->compute(
			$this->context(taxes: ['44571' => ['20' => 1000]]),
			$this->deposits(200, 100) + ['4220' => 90]
		);

		$this->assertEquals(700.0, $data['33-number'], 'ligne 33 - solde dû');
		$this->assertEquals(700.0, $data['8901'], 'ligne 54 - TVA nette due');
		$this->assertEquals(90.0, $data['55-number'], 'ligne 55 - taxes assimilées');
		$this->assertEquals(790.0, $data['9992'], 'ligne 56 - total à payer');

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
			sales: ['20' => 1000],
			taxes: ['44571' => ['20' => 500]], // 200 sur les ventes + 300 sur la cession
			assetDisposal: ['base' => ['20' => 1500.0], 'tax' => ['20' => 300.0]]
		));

		$this->assertEquals(1500.0, $data['0970-base'], 'ligne 11 - base de la cession');
		$this->assertEquals(300.0, $data['0970'], 'ligne 11 - TVA sur la cession');
		$this->assertEquals(200.0, $data['0207'], 'ligne du taux - la TVA de cession en est retirée');
		$this->assertEquals(500.0, $data['16-number'], 'total de TVA brute - chaque part comptée une fois');

	}

	/**
	 * Sans cession, rien ne change dans la ligne du taux.
	 */
	public function testNoDisposalLeavesRateLineUntouched(): void {

		$data = $this->compute($this->context(taxes: ['44571' => ['20' => 500]]));

		$this->assertEquals(500.0, $data['0207'], 'ligne du taux inchangée');
		$this->assertEquals(0.0, $data['0970'], 'aucune cession');

	}

	/**
	 * Ligne 57 : la base des acomptes de l'exercice suivant retranche la TVA sur les cessions
	 * d'immobilisations et sur les livraisons à soi-même, qui sont exceptionnelles.
	 */
	public function testInstalmentBaseForNextYear(): void {

		$data = $this->compute(
			$this->context(
				taxes: ['44571' => ['20' => 1300], '44566' => ['20' => 200]],
				assetDisposal: ['base' => ['20' => 1500.0], 'tax' => ['20' => 300.0]]
			),
			['0980' => 100]
		);

		$this->assertEquals(300.0, $data['0970'], 'ligne 11 - TVA sur cessions d\'immobilisations');
		$this->assertEquals(200.0, $data['22-number'], 'ligne 22');
		$this->assertEquals(1400.0, $data['16-number'], 'ligne 16 - cessions et livraisons à soi-même comprises');
		$this->assertEquals(800.0, $data['57-number'], 'ligne 57 - base des acomptes');

	}

	public function testInstalmentBaseIsNeverNegative(): void {

		$data = $this->compute($this->context(taxes: ['44566' => ['20' => 500]]));

		$this->assertEquals(0.0, $data['57-number'], 'ligne 57 - jamais négative');

	}

	public function testAssimilatedTaxesAreDueEvenWhenCreditor(): void {

		$data = $this->compute(
			$this->context(taxes: ['44566' => ['20' => 300]]),
			['4220' => 90]
		);

		$this->assertEquals(300.0, $data['0705'], 'ligne 29 - crédit de TVA');
		$this->assertEquals(0.0, $data['8901'], 'ligne 54 - aucune TVA nette due');
		$this->assertEquals(90.0, $data['9992'], 'ligne 56 - les taxes assimilées restent dues');

	}

	public function testAnnexRatesAndPhytopharmaceuticals(): void {

		$data = $this->compute($this->context(), [
			'4215-base' => 1000, // cession de droits audiovisuels sportifs, 5 %
			'4321-a' => 10000, // produits phytopharmaceutiques, 0,9 %
			'4321-b' => 5000, // produits phytopharmaceutiques, 0,1 %
		], precision: 2);

		$this->assertEquals(50.0, $data['4215'], 'ligne 36 - 5 % de la base');
		$this->assertEquals(95.0, $data['4321'], 'ligne 66A - 0,9 % + 0,1 %');

	}

	public function testComputedFieldsAreNeverTakenFromInput(): void {

		$data = $this->compute(
			$this->context(taxes: ['44571' => ['20' => 200]]),
			['16-number' => 99999, '0020' => 88888, '57-number' => 77777]
		);

		$this->assertEquals(200.0, $data['16-number'], 'ligne 16 recalculée');
		$this->assertEquals(0.0, $data['0020'], 'ligne 35 recalculée');
		$this->assertEquals(200.0, $data['57-number'], 'ligne 57 recalculée');

	}

	/**
	 * Des avoirs qui dépassent les ventes d'un taux : la ligne du taux revient à zéro et sa taxe va en ligne 25. Le
	 * 3517-S n'a pas de ligne pour la base. Le net à payer ne bouge pas, l'autre taux garde sa ligne.
	 */
	public function testCreditNotesOverSalesAreCarriedToLine25(): void {

		$data = $this->compute($this->context(
			sales: ['20' => -300, '10' => 1000],
			taxes: ['44571' => ['20' => -60, '10' => 100]]
		));

		$this->assertEquals(0.0, $data['0207-base'], 'ligne 5A - base 20 % ramenée à zéro');
		$this->assertEquals(0.0, $data['0207'], 'ligne 5A - taxe 20 % ramenée à zéro');
		$this->assertEquals(100.0, $data['0151'], 'ligne 6C - taxe 10 % inchangée');
		$this->assertEquals(60.0, $data['0059'], 'ligne 25 - taxe des avoirs en excès');
		$this->assertEquals(60.0, $data['0059-credit-notes'], 'repère de la liquidation');
		$this->assertEquals(100.0, $data['19-number'], 'ligne 19 - TVA brute sans ligne négative');
		$this->assertEquals(60.0, $data['26-number'], 'ligne 26 - la ligne 25 déduite');
		$this->assertEquals(40.0, $data['8900'], 'ligne 28 - 100 - 60, comme avant le report');
		$this->assertFalse(array_key_exists('0036', $data), 'aucune base reportée');

		$rounded = $this->compute($this->context(sales: ['20' => -0.4], taxes: ['44571' => ['20' => -0.08]]));

		$this->assertEquals(0.0, $rounded['0059'], 'ligne 25 - un montant arrondi à -0 ne se reporte pas');

	}

	/**
	 * Le 3517-S n'a pas de ligne pour une acquisition intracommunautaire de biens : sa taxe et sa base restent dans la
	 * ligne du taux, seul endroit où elles paraissent, et seule la taxe des ventes va en ligne 25. Ce qui sort de la ligne
	 * est ce qui est reporté, à l'euro comme au centime.
	 */
	public function testCreditNotesOverSalesLeaveIntracomGoodsInTheRateLine(): void {

		$context = $this->context(
			sales: ['20' => -302],
			taxes: ['44571' => ['20' => -60.40], '445662' => ['20' => 11.42]],
			intracom: [
				'base' => ['goods' => ['20' => 68.50]],
				'tax' => ['goods' => ['20' => 11.42]],
			]
		);

		$cents = $this->compute($context, precision: 2);

		$this->assertEquals(68.50, $cents['0207-base'], 'ligne 5A - la base des acquisitions reste');
		$this->assertEquals(11.42, $cents['0207'], 'ligne 5A - la taxe des acquisitions reste');
		$this->assertEquals(60.40, $cents['0059'], 'ligne 25 - la seule taxe des ventes');
		$this->assertEquals(60.40, $cents['0059-credit-notes'], 'repère de la liquidation');
		$this->assertEquals(11.42, $cents['19-number'], 'ligne 19 - la taxe des acquisitions');

		$euros = $this->compute($context);

		$this->assertEquals(11.0, $euros['0207'], 'ligne 5A - 11,42 arrondi');
		$this->assertEquals(60.0, $euros['0059'], 'ligne 25 - -49 de ligne moins 11 d\'acquisitions');

	}

}
?>
