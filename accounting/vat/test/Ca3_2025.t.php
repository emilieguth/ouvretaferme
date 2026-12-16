<?php
namespace vat;

/**
 * Formules du formulaire 3310-CA3-SD, millésime 2025, vérifiées contre la notice 3310-NOT-CA3-SD.
 *
 * Test purement unitaire : le calcul est pur, le contexte comptable est fabriqué en mémoire, aucune
 * connexion à la base n'est ouverte.
 *
 * Lancement : dev/test package=vat file=Ca3_2025
 */
class Ca3_2025Test extends \Test {

	/**
	 * @param array $sales Bases HT par taux, ex. ['20' => 1000]
	 * @param array $taxes Montants de TVA par compte puis par taux, ex. ['44571' => ['20' => 200]]
	 */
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

		return Ca3_2025Lib::compute($context, $input, $precision);

	}

	public function testResolvesToTheRightForm(): void {

		$this->assertEquals(Ca3_2025Lib::class, CerfaLib::resolve(Declaration::CA3, 2025), 'millésime exact');
		$this->assertEquals(Ca3_2027Lib::class, CerfaLib::resolve(Declaration::CA3, 2030), 'millésime postérieur : dernier connu');
		$this->assertEquals(Ca3_2025Lib::class, CerfaLib::resolve(Declaration::CA3, 2019), 'millésime antérieur : plus ancien connu');
		$this->assertEquals(2024, CerfaLib::getYearForPeriod('2024-10-01'), 'millésime déduit de la période');

	}

	public function testBasesAndTaxesAreSplitByRate(): void {

		$data = $this->compute($this->context(
			sales: ['20' => 1000, '5.5' => 500, '10' => 200],
			taxes: ['44571' => ['20' => 200, '5.5' => 27.5, '10' => 20]]
		));

		$this->assertEquals(1000.0, $data['0207-base'], 'ligne 08 - base 20 %');
		$this->assertEquals(200.0, $data['0207'], 'ligne 08 - taxe 20 %');
		$this->assertEquals(500.0, $data['0105-base'], 'ligne 09 - base 5,5 %');
		$this->assertEquals(28.0, $data['0105'], 'ligne 09 - taxe 5,5 % arrondie à l\'euro');
		$this->assertEquals(200.0, $data['0151-base'], 'ligne 9B - base 10 %');
		$this->assertEquals(1700.0, $data['0979'], 'ligne A1 - total des ventes taxables');

	}

	/**
	 * Une vente à un taux sans ligne au cadre B, en pratique le 0 % passé en TVA collectée, va en E2 avec les autres
	 * opérations non imposables : A1 ne peut pas dépasser le cadre B (contrôle 281, R-96).
	 */
	public function testSalesAtARateWithoutItsOwnLineGoToE2(): void {

		$data = $this->compute($this->context(
			sales: ['20' => 1000, '0' => 300],
			taxes: ['44571' => ['20' => 200]],
			raw: ['otherNonTaxable' => 50.0]
		));

		$this->assertEquals(1000.0, $data['0979'], 'ligne A1 - la base du cadre B');
		$this->assertEquals(350.0, $data['0033'], 'ligne E2 - la vente à 0 %, avec les ventes exonérées');
		$this->assertEquals(1000.0, $data['0207-base'], 'ligne 08 - le cadre B ne retient que son taux');
		$this->assertEquals(200.0, $data['16-number'], 'ligne 16 - aucune taxe supplémentaire');
		$this->assertEquals(0.0, $data['unlined-disposal'] + $data['unlined-in-kind'] + $data['unlined-intracom'], 'une vente ne lève aucune alerte');

	}

	/**
	 * A1 se déduit des bases arrondies du cadre B : l'arrondi par taux ne laisse aucun écart au contrôle 281.
	 */
	public function testSalesAreTheRoundedBasesOfFrameB(): void {

		$data = $this->compute($this->context(
			sales: ['20' => 1000.4, '5.5' => 2000.4, '10' => 0.4, '0' => -55.68],
			taxes: ['44571' => ['20' => 200.08, '5.5' => 110.02, '10' => 0.04]]
		));

		$this->assertEquals($data['0207-base'] + $data['0105-base'] + $data['0151-base'] + $data['1010-base'], $data['0979'], 'ligne A1 - somme des bases du cadre B');
		$this->assertEquals(3000.0, $data['0979'], 'ligne A1 - arrondie taux par taux');
		$this->assertEquals(0.0, $data['0033'], 'ligne E2 - aucun montant négatif ne se déclare');
		$this->assertEquals(56.0, $data['0039'], 'ligne F8 - l\'avoir à 0 %, en valeur absolue');

	}

	/**
	 * Une cession à un taux sans ligne sort de A1 sans entrer dans aucune ligne du cadre B : elle se signale, et A1 n'est
	 * pas corrigé d'office (R-96).
	 */
	public function testDisposalAtARateWithoutItsOwnLineIsReported(): void {

		$data = $this->compute($this->context(
			sales: ['20' => 1000, '0' => 400],
			taxes: ['44571' => ['20' => 200]],
			assetDisposal: ['base' => ['0' => 400], 'tax' => ['0' => 0]]
		));

		$this->assertEquals(400.0, $data['unlined-disposal'], 'la cession à 0 % est signalée');
		$this->assertEquals(400.0, $data['0981'], 'ligne A2 - la cession');
		$this->assertEquals(600.0, $data['0979'], 'ligne A1 - diminuée de la cession, que le cadre B ne porte pas');
		$this->assertEquals(0.0, $data['0033'], 'ligne E2 - une cession n\'est pas une vente');

		$context = $this->context(sales: ['20' => 1000, '0' => 100]);
		$context['assetWithdrawal']['base']['0'] = 100.0;
		$context['assetInKindSheet'][\asset\Asset::CONTRIBUTION]['base']['0'] = 30.0;
		$context['intracom']['base']['goods']['0'] = 20.0;

		$data = $this->compute($context);

		$this->assertEquals(130.0, $data['unlined-in-kind'], 'retrait du journal et apport de la fiche à 0 %');
		$this->assertEquals(20.0, $data['unlined-intracom'], 'acquisition intracommunautaire à 0 %');
		$this->assertEquals(0.0, $data['unlined-disposal'], 'aucune cession');

	}

	/**
	 * Le 2,1 % métropolitain relève de la ligne T6. Il était auparavant collecté puis perdu, aucune
	 * case ne le recevant.
	 */
	public function testRateOf21IsReportedOnLineT6(): void {

		$data = $this->compute($this->context(
			sales: ['2.1' => 1000],
			taxes: ['44571' => ['2.1' => 21]]
		));

		$this->assertEquals(1000.0, $data['1010-base'], 'ligne T6 - base 2,1 %');
		$this->assertEquals(21.0, $data['1010'], 'ligne T6 - taxe 2,1 %');
		$this->assertEquals(21.0, $data['16-number'], 'ligne 16 - le 2,1 % entre dans la TVA brute');

	}

	/**
	 * Dans les DOM, les taux de CGI 296 et 296 bis ont leurs lignes 10, 11 et T1 (notice 50449#28), et
	 * le 2,1 % n'y tombe pas en T6 comme en métropole.
	 */
	public function testDomRatesAreReportedOnTheirOwnLines(): void {

		$context = $this->context(
			sales: ['8.5' => 1000, '2.1' => 1000, '1.75' => 2000],
			taxes: ['44571' => ['8.5' => 85, '2.1' => 21, '1.75' => 35]]
		);
		$context['vatZone'] = \product\ProductSetting::VAT_ZONE_DOM;

		$data = $this->compute($context);

		$this->assertEquals(1000.0, $data['0201-base'], 'ligne 10 - base 8,5 %');
		$this->assertEquals(85.0, $data['0201'], 'ligne 10 - taxe 8,5 %');
		$this->assertEquals(1000.0, $data['0100-base'], 'ligne 11 - base 2,1 %');
		$this->assertEquals(21.0, $data['0100'], 'ligne 11 - taxe 2,1 %');
		$this->assertEquals(2000.0, $data['1120-base'], 'ligne T1 - base 1,75 %');
		$this->assertEquals(35.0, $data['1120'], 'ligne T1 - taxe 1,75 %');
		$this->assertEquals(4000.0, $data['0979'], 'ligne A1 - la somme des trois lignes');
		$this->assertEquals(141.0, $data['16-number'], 'ligne 16 - les trois taxes');

		foreach(['0207' => '08', '0105' => '09', '0151' => '9B', '1010' => 'T6'] as $field => $line) {
			$this->assertEquals(0.0, (float)($data[$field.'-base'] ?? 0.0), 'ligne '.$line.' - vide dans les DOM');
		}

	}

	/**
	 * Ligne 16 = lignes 08 à 5B : la TVA antérieurement déduite à reverser (ligne 15) et les sommes
	 * à ajouter (ligne 5B) en font partie.
	 */
	public function testGrossTaxIncludesReversalsAndAdditions(): void {

		$context = $this->context(taxes: ['44571' => ['20' => 200]]);

		$this->assertEquals(200.0, $this->compute($context)['16-number'], 'ligne 16 sans régularisation');

		$data = $this->compute($context, ['0600' => 50, '0602' => 30]);

		$this->assertEquals(280.0, $data['16-number'], 'ligne 16 - lignes 15 et 5B comprises');

	}

	public function testDeductibleTotal(): void {

		$data = $this->compute(
			$this->context(taxes: ['44562' => ['20' => 100], '44566' => ['20' => 50]], previousCredit: 40),
			['0059' => 10, '0603' => 5]
		);

		$this->assertEquals(100.0, $data['0703'], 'ligne 19 - TVA sur immobilisations');
		$this->assertEquals(50.0, $data['0702'], 'ligne 20 - TVA sur autres biens et services');
		$this->assertEquals(40.0, $data['8001'], 'ligne 22 - report du crédit précédent');
		$this->assertEquals(205.0, $data['23-number'], 'ligne 23 - total de la TVA déductible');

	}

	/**
	 * Les deux lignes de TVA déductible partitionnent la classe 4456 : les immobilisations d'un
	 * côté, tout le reste de l'autre.
	 *
	 * La collecte ramène les comptes par préfixe mais les indexe sous leur numéro exact. Les lire un
	 * par un — 44566 et 445662 nommément — faisait disparaître de la déclaration tout ce qu'un plan
	 * comptable subdivise : mesuré en base, un 44568 à 2 074 € que personne ne déclarait.
	 */
	public function testDeductibleTotalCoversSubAccounts(): void {

		$data = $this->compute($this->context(taxes: [
			'44562' => ['20' => 100],    // immobilisations, ligne 19
			'445621' => ['20' => 10],    // sous-compte d'immobilisations, ligne 19 aussi
			'44566' => ['20' => 50],     // autres biens et services, ligne 20
			'445662' => ['20' => 20],    // TVA intracommunautaire déductible, ligne 20
			'44566200' => ['20' => 7],   // sous-compte subdivisé, ligne 20
			'44568' => ['20' => 3],      // TVA sur factures non parvenues, ligne 20
		]));

		$this->assertEquals(110.0, $data['0703'], 'ligne 19 - les sous-comptes d\'immobilisations y remontent');
		$this->assertEquals(80.0, $data['0702'], 'ligne 20 - tout le reste du 4456, sous-comptes compris');

		// Rien ne se perd et rien n'est compté deux fois : les deux lignes couvrent la classe
		$this->assertEquals(190.0, round($data['0703'] + $data['0702'], 2), 'total de la TVA déductible collectée');

	}

	/**
	 * Les lignes du cadre B reprennent toute la TVA collectée du taux, sous-comptes compris.
	 *
	 * Même défaut que sur la TVA déductible, mais plus lourd de conséquence : ce qui n'est pas lu
	 * n'est pas déclaré, donc pas reversé. Mesuré en base : environ 10 844 € répartis sur six
	 * sous-comptes du 4457 qui n'entraient dans aucune ligne.
	 *
	 * Le taux vient de l'écriture de produit à laquelle la ligne de TVA est rattachée, jamais du
	 * numéro de compte : un sous-compte tombe donc dans la ligne du taux de ses opérations.
	 */
	public function testCollectedTaxCoversSubAccounts(): void {

		// En précision 2 : la ligne 09 tombe sur 32,50, que l'arrondi à l'euro masquerait
		$data = $this->compute($this->context(
			sales: ['20' => 1000, '5.5' => 500],
			taxes: ['44571' => ['20' => 200, '5.5' => 27.5], '445711' => ['20' => 15], '44573000' => ['5.5' => 5]]
		), precision: 2);

		$this->assertEquals(215.0, $data['0207'], 'ligne 08 - le sous-compte 445711 rejoint le taux normal');
		$this->assertEquals(32.5, $data['0105'], 'ligne 09 - le sous-compte 44573000 rejoint le taux de 5,5 %');
		$this->assertEquals(247.5, $data['16-number'], 'ligne 16 - total de la TVA brute due');

	}

	public function testVatDueWhenGrossExceedsDeductible(): void {

		$data = $this->compute($this->context(
			taxes: ['44571' => ['20' => 300], '44566' => ['20' => 100]]
		));

		$this->assertEquals(200.0, $data['8900'], 'ligne TD - TVA due');
		$this->assertEquals(0.0, $data['0705'], 'ligne 25 - pas de crédit');

	}

	public function testVatCreditWhenDeductibleExceedsGross(): void {

		$data = $this->compute($this->context(
			taxes: ['44571' => ['20' => 100], '44566' => ['20' => 300]]
		));

		$this->assertEquals(200.0, $data['0705'], 'ligne 25 - crédit de TVA');
		$this->assertEquals(0.0, $data['8900'], 'ligne TD - pas de TVA due');

	}

	/**
	 * Les deux lignes sont exclusives. Une valeur héritée d'un calcul précédent ne doit jamais
	 * subsister sur la ligne opposée quand la déclaration bascule.
	 */
	public function testOppositeLineIsResetOnSwitch(): void {

		$data = $this->compute(
			$this->context(taxes: ['44571' => ['20' => 100], '44566' => ['20' => 300]]),
			['8900' => 999, '0705' => 999]
		);

		$this->assertEquals(0.0, $data['8900'], 'ligne TD remise à zéro malgré la valeur postée');
		$this->assertEquals(200.0, $data['0705'], 'ligne 25 recalculée');

	}

	public function testCreditToCarryForward(): void {

		$context = $this->context(taxes: ['44566' => ['20' => 100]]);

		$this->assertEquals(100.0, $this->compute($context)['8003'], 'ligne 27 - crédit intégralement reporté');

		$data = $this->compute($context, ['8002' => 30]);

		$this->assertEquals(70.0, $data['8003'], 'ligne 27 - net du remboursement demandé');

	}

	/**
	 * Acquisition intracommunautaire autoliquidée : base en ligne B2, taxe due en ligne 08 et
	 * rappelée en ligne 17, taxe déductible en ligne 20 — l'opération est neutre.
	 */
	public function testIntracomAcquisition(): void {

		$data = $this->compute($this->context(
			taxes: ['445662' => ['20' => 200]],
			intracom: [
				'base' => ['goods' => ['20' => 1000.0]],
				'tax' => ['goods' => ['20' => 200.0]],
			]
		));

		$this->assertEquals(1000.0, $data['0031'], 'ligne B2 - base des acquisitions intracommunautaires');
		$this->assertEquals(200.0, $data['0035'], 'ligne 17 - dont TVA sur acquisitions intracommunautaires');
		$this->assertEquals(200.0, $data['0207'], 'ligne 08 - la TVA due intracommunautaire y est incluse');
		$this->assertEquals(1000.0, $data['0207-base'], 'ligne 08 - la base suit sa taxe');
		$this->assertEquals(0.0, $data['0979'], 'ligne A1 - un achat autoliquidé n\'est pas du chiffre d\'affaires');
		$this->assertEquals(200.0, $data['0702'], 'ligne 20 - TVA déductible intracommunautaire');
		$this->assertEquals(0.0, $data['8900'], 'autoliquidation neutre');
		$this->assertEquals(0.0, $data['0705'], 'autoliquidation neutre');

	}

	/**
	 * Les bases autoliquidées s'ajoutent aux ventes dans la ligne du taux, sans entrer en ligne A1 :
	 * le cadre B liquide la taxe de toutes les opérations imposables, le cadre A ne recense en A1
	 * que le chiffre d'affaires.
	 */
	public function testAutoLiquidationAddsToRateBaseButNotToTurnover(): void {

		$data = $this->compute($this->context(
			sales: ['20' => 5000],
			taxes: ['44571' => ['20' => 1000], '445662' => ['20' => 200]],
			intracom: [
				'base' => ['goods' => ['20' => 1000.0]],
				'tax' => ['goods' => ['20' => 200.0]],
			]
		));

		$this->assertEquals(6000.0, $data['0207-base'], 'ligne 08 - ventes et acquisitions autoliquidées');
		$this->assertEquals(1200.0, $data['0207'], 'ligne 08 - taxe correspondante');
		$this->assertEquals(5000.0, $data['0979'], 'ligne A1 - les seules ventes');
		$this->assertEquals(1000.0, $data['0031'], 'ligne B2 - base des acquisitions');

	}

	/**
	 * Une base autoliquidée à taux réduit rejoint la ligne de son propre taux, pas celle du taux
	 * normal.
	 */
	public function testAutoLiquidationFollowsItsOwnRate(): void {

		$data = $this->compute($this->context(
			intracom: [
				'base' => ['goods' => ['20' => 1000.0], 'services' => ['10' => 500.0]],
				'tax' => ['goods' => ['20' => 200.0], 'services' => ['10' => 50.0]],
			]
		));

		$this->assertEquals(1000.0, $data['0207-base'], 'ligne 08 - base au taux normal');
		$this->assertEquals(500.0, $data['0151-base'], 'ligne 9B - base au taux réduit de 10 %');
		$this->assertEquals(50.0, $data['0151'], 'ligne 9B - taxe au taux réduit de 10 %');

	}

	/**
	 * Le cadre A n'a pas de colonne « taxe » : seules les bases se séparent entre acquisitions
	 * intracommunautaires de biens (B2) et achats de prestations auprès d'un assujetti non établi
	 * en France (A3). Les deux taxes rejoignent la ligne du taux.
	 */
	public function testGoodsAndServicesSplitOnBasesOnly(): void {

		$data = $this->compute($this->context(
			taxes: ['445662' => ['20' => 200]],
			intracom: [
				'base' => ['goods' => ['20' => 600.0], 'services' => ['20' => 400.0]],
				'tax' => ['goods' => ['20' => 120.0], 'services' => ['20' => 80.0]],
			]
		));

		$this->assertEquals(600.0, $data['0031'], 'ligne B2 - base des acquisitions de biens');
		$this->assertEquals(400.0, $data['0044'], 'ligne A3 - base des prestations');

		$this->assertEquals(200.0, $data['0207'], 'ligne 08 - les deux taxes y sont réunies');
		$this->assertEquals(120.0, $data['0035'], 'ligne 17 - dont la seule taxe des acquisitions de biens');

		$this->assertEquals(200.0, $data['16-number'], 'ligne 16 - taxe comptée une seule fois');
		$this->assertEquals(0.0, $data['8900'], 'autoliquidation neutre');

	}

	/**
	 * Une cession d'immobilisation n'est pas une vente : le cadre A la range en A2 « autres
	 * opérations imposables », pas en A1. Elle reste en revanche dans la ligne du taux du cadre B,
	 * qui reventile les mêmes opérations par taux — la CA3 n'ayant pas de ligne de cession.
	 */
	public function testDisposalGoesToLineA2NotA1(): void {

		$data = $this->compute($this->context(
			sales: ['20' => 6500], // 5 000 de ventes + 1 500 de cession
			taxes: ['44571' => ['20' => 1300]],
			assetDisposal: ['base' => ['20' => 1500.0], 'tax' => ['20' => 300.0]]
		));

		$this->assertEquals(5000.0, $data['0979'], 'ligne A1 - ventes seules');
		$this->assertEquals(1500.0, $data['0981'], 'ligne A2 - cession d\'immobilisation');

		// Cadre B : la cession y reste, base et taxe, faute de ligne dédiée sur la CA3
		$this->assertEquals(6500.0, $data['0207-base'], 'ligne 08 - base totale au taux normal');
		$this->assertEquals(1300.0, $data['0207'], 'ligne 08 - taxe totale au taux normal');
		$this->assertEquals(1300.0, $data['16-number'], 'ligne 16 - TVA comptée une seule fois');

	}

	public function testNonTaxableOperations(): void {

		$data = $this->compute($this->context(raw: [
			'dutyFreePurchase' => 100.0,
			'exportations' => 200.0,
			'intracom' => 300.0,
			'otherNonTaxable' => 400.0,
		]));

		$this->assertEquals(100.0, $data['0037'], 'ligne F6 - achats en franchise');
		$this->assertEquals(200.0, $data['0032'], 'ligne E1 - exportations');
		$this->assertEquals(300.0, $data['0034'], 'ligne F2 - livraisons intracommunautaires');
		$this->assertEquals(400.0, $data['0033'], 'ligne E2 - autres opérations non imposables');
		$this->assertEquals(0.0, $data['0039'], 'ligne F8 - rien à régulariser');

	}

	public function testAnnexRatesAndUnitPrices(): void {

		$data = $this->compute($this->context(), [
			'4213-base' => 1000, // taxe sur certaines dépenses de publicité, 1 %
			'4206-number' => 3, // actes d'huissier, 14,89 € l'acte
			'4250-number' => 2, // agrément alimentation animale, 125 € l'établissement
		], precision: 2);

		$this->assertEquals(10.0, $data['4213'], 'ligne 47 - 1 % de la base');
		$this->assertEquals(44.67, $data['4206'], 'ligne 64 - 3 actes à 14,89 €');
		$this->assertEquals(250.0, $data['4250'], 'ligne 88 - 2 établissements à 125 €');

	}

	/**
	 * La taxe sur le chiffre d'affaires des exploitants agricoles est saisie : elle doit remonter au
	 * total de l'annexe puis au total à payer.
	 */
	public function testAnnexTotalIsReportedOnLine29(): void {

		$data = $this->compute(
			$this->context(taxes: ['44571' => ['20' => 500]]),
			['4220' => 90]
		);

		$this->assertEquals(90.0, $data['total-3310A'], 'total de l\'annexe 3310-A');
		$this->assertEquals(90.0, $data['9979'], 'ligne 29 - taxes assimilées');
		$this->assertEquals(500.0, $data['8901'], 'ligne 28 - TVA nette due');
		$this->assertEquals(590.0, $data['9992'], 'ligne 32 - total à payer, taxes assimilées comprises');

	}

	/**
	 * Une situation créditrice ne dispense pas du paiement des taxes assimilées.
	 */
	public function testAssimilatedTaxesAreDueEvenWhenCreditor(): void {

		$data = $this->compute(
			$this->context(taxes: ['44566' => ['20' => 300]]),
			['4220' => 90]
		);

		$this->assertEquals(300.0, $data['0705'], 'ligne 25 - crédit de TVA');
		$this->assertEquals(0.0, $data['8901'], 'ligne 28 - aucune TVA nette due');
		$this->assertEquals(90.0, $data['9992'], 'ligne 32 - les taxes assimilées restent dues');

	}

	public function testExcisesOnEnergy(): void {

		$data = $this->compute($this->context(), [
			'electricite' => 100, 'X1' => 40,
			'gaz' => 50, 'X2' => 20,
			'charbon' => 30, 'X3' => 10,
			'Z1' => 15,
		]);

		$this->assertEquals(60.0, $data['Y1'], 'reliquat de crédit sur l\'électricité');
		$this->assertEquals(30.0, $data['Y2'], 'reliquat de crédit sur le gaz');
		$this->assertEquals(20.0, $data['Y3'], 'reliquat de crédit sur les charbons');
		$this->assertEquals(180.0, $data['total'], 'total du crédit constaté');
		$this->assertEquals(70.0, $data['X4'], 'total du crédit imputé sur la TVA');
		$this->assertEquals(110.0, $data['Y4'], 'total du reliquat à rembourser');
		$this->assertEquals(15.0, $data['Z4'], 'total de l\'accise due');
		$this->assertEquals(70.0, $data['8103'], 'ligne X5 - crédit d\'accise imputé');
		$this->assertEquals(15.0, $data['8123'], 'ligne Z5 - accise due');

	}

	/**
	 * Le reliquat de crédit d'accise se demande en remboursement sur la ligne Y5, ou sur la ligne Y6
	 * pour un membre d'un groupe TVA consolidé — jamais sur les deux : « les lignes Y5 et Y6 sont
	 * exclusives l'une de l'autre. Le report en ligne Y5 ou Y6 [...] vaut demande de remboursement »
	 * (notice 3310-NOT-CA3-SD).
	 */
	public function testRefundOfExciseRemainderIsAskedOnce(): void {

		$data = $this->compute($this->context(), ['electricite' => 1000, 'X1' => 200]);

		$this->assertEquals(800.0, $data['Y4'], 'total du reliquat à rembourser');
		$this->assertEquals(800.0, $data['8113'], 'ligne Y5 - remboursement demandé');
		$this->assertEquals(0.0, $data['8114'] ?? 0.0, 'ligne Y6 - pas de demande en double');

	}

	/**
	 * Un groupe TVA transfère le reliquat à sa société tête de groupe : il sert la ligne Y6, et la
	 * ligne Y5 s'efface.
	 */
	public function testExciseRefundTransferredToTheGroupEmptiesLineY5(): void {

		$data = $this->compute($this->context(), ['electricite' => 1000, 'X1' => 200, '8114' => 800]);

		$this->assertEquals(800.0, $data['8114'], 'ligne Y6 - saisie, jamais recalculée');
		$this->assertEquals(0.0, $data['8113'], 'ligne Y5 - exclusive de la ligne Y6');

	}

	/**
	 * Le crédit d'accise s'impute sur la TVA due, dans la limite de celle-ci.
	 *
	 * La limite n'est pas appliquée d'office — la ligne X5 est un report pur de X4, la corriger
	 * ferait diverger l'écran du papier — mais le dépassement est calculé pour être signalé : sans
	 * ça, la TVA nette due tombait à zéro et l'excédent disparaissait, ni remboursé ni reporté.
	 */
	public function testExciseCreditIsCappedByVatDue(): void {

		$data = $this->compute(
			$this->context(taxes: ['44571' => ['20' => 50]]),
			['electricite' => 100, 'X1' => 80]
		);

		$this->assertEquals(50.0, $data['8900'], 'ligne TD - TVA due');
		$this->assertEquals(0.0, $data['8901'], 'ligne 28 - la TVA nette due ne peut pas être négative');
		$this->assertEquals(30.0, $data['excise-over-imputation'], '80 imputés sur 50 de TVA due : 30 se perdraient');

	}

	/**
	 * Une imputation qui tient dans la TVA due ne signale rien.
	 */
	public function testExciseCreditWithinTheCapIsSilent(): void {

		$data = $this->compute(
			$this->context(taxes: ['44571' => ['20' => 200]]),
			['electricite' => 100, 'X1' => 80]
		);

		$this->assertEquals(120.0, $data['8901'], 'ligne 28 - TVA nette due après imputation');
		$this->assertEquals(0.0, $data['excise-over-imputation'], 'rien ne dépasse');

	}

	/**
	 * Une case dérivée postée par le navigateur ne doit jamais être reprise telle quelle.
	 */
	public function testComputedFieldsAreNeverTakenFromInput(): void {

		$context = $this->context(taxes: ['44571' => ['20' => 200]]);

		$data = $this->compute($context, ['16-number' => 99999, '23-number' => 88888, '9992' => 77777]);

		$this->assertEquals(200.0, $data['16-number'], 'ligne 16 recalculée');
		$this->assertEquals(0.0, $data['23-number'], 'ligne 23 recalculée');
		$this->assertEquals(200.0, $data['9992'], 'ligne 32 recalculée');

	}

	/**
	 * À l'inverse, une case collectée reste corrigeable par l'utilisateur.
	 */
	public function testCollectedFieldsRemainEditable(): void {

		$data = $this->compute(
			$this->context(taxes: ['44571' => ['20' => 200]]),
			['0207' => 250]
		);

		$this->assertEquals(250.0, $data['0207'], 'ligne 08 corrigée par l\'utilisateur');
		$this->assertEquals(250.0, $data['16-number'], 'ligne 16 tient compte de la correction');

	}

	/**
	 * Les lignes ventilées par collectivité sont postées en série (4291-amount[0], [1]...) et
	 * remontent en tableau. Un cast direct en float donnerait 1 pour tout tableau non vide.
	 */
	public function testIndexedSeriesAreSummedNotCast(): void {

		$empty = $this->compute($this->context(), ['4291-amount' => ['', '', ''], '4293-amount' => ['', '']]);

		$this->assertEquals(0.0, $empty['4291'], 'ligne 121 - série vide');
		$this->assertEquals(0.0, $empty['4293'], 'ligne 128 - série vide');
		$this->assertEquals(0.0, $empty['9979'], 'ligne 29 - aucune taxe assimilée');

		$filled = $this->compute($this->context(), ['4291-amount' => [100, 50, ''], '4293-amount' => [30]]);

		$this->assertEquals(150.0, $filled['4291'], 'ligne 121 - somme des montants par collectivité');
		$this->assertEquals(30.0, $filled['4293'], 'ligne 128 - somme des montants par commune');
		$this->assertEquals(180.0, $filled['9979'], 'ligne 29 - les deux entrent dans les taxes assimilées');

	}

	/**
	 * Ligne 125 - le tarif à l'hectolitre est celui du millésime, l'annexe ne l'imprimant pas.
	 */
	public function testBeverageContributionUsesTheVersionPrice(): void {

		$data = $this->compute($this->context(), ['4296-number' => 100]);

		$this->assertEquals(
			round(100 * Ca3_2025Lib::NON_ALCOHOLIC_BEVERAGE_PRICE, 0),
			$data['4296'],
			'ligne 125 - quantité au tarif du millésime'
		);
		$this->assertEquals($data['4296'], $data['9979'], 'ligne 29 - la contribution entre dans les taxes assimilées');

	}

	/**
	 * Ligne 81 - le formulaire imprime un montant par parc éolien puis leur total : celui-ci se
	 * calcule, il ne se saisit pas. Il était laissé en saisie libre, de sorte qu'un tableau rempli
	 * pouvait déclarer une taxe nulle.
	 */
	public function testWindFarmTotalIsSummed(): void {

		$data = $this->compute($this->context(), ['4244-amount' => [1200, 800, '', '']]);

		$this->assertEquals(2000.0, $data['4244'], 'ligne 81 - somme des montants par parc');
		$this->assertEquals(2000.0, $data['9979'], 'ligne 29 - le total entre dans les taxes assimilées');

		// Case dérivée : ce que le navigateur poste pour elle n'est jamais retenu
		$overridden = $this->compute($this->context(), ['4244-amount' => [500], '4244' => 9999]);

		$this->assertEquals(500.0, $overridden['4244'], 'ligne 81 - la saisie ne prime pas sur le calcul');

	}

	/**
	 * Écart entre deux photos de la comptabilité : celle prise à l'enregistrement de la déclaration
	 * et celle du jour. Sert à signaler les écritures passées depuis.
	 */
	public function testAccountingChangesSinceSave(): void {

		$collected = Ca3_2025Lib::getCollected($this->context(
			sales: ['20' => 1000],
			taxes: ['44571' => ['20' => 200], '44566' => ['20' => 50]]
		));

		// Journal inchangé : aucun écart
		$this->assertEquals([], Ca3_2025Lib::getChangedFields($collected, $collected), 'comptabilité inchangée');

		// Une vente et un achat de plus sont passés depuis l'enregistrement
		$after = Ca3_2025Lib::getCollected($this->context(
			sales: ['20' => 1500],
			taxes: ['44571' => ['20' => 300], '44566' => ['20' => 80]]
		));

		$changes = Ca3_2025Lib::getChangedFields($collected, $after);

		// 0979 suit la base : c'est le total des ventes de la ligne A1
		$this->assertEquals(['0207-base', '0207', '0979', '0702'], array_keys($changes), 'les cases qui ont bougé');
		$this->assertEquals(1000.0, $changes['0207-base']['before'], 'base à l\'enregistrement');
		$this->assertEquals(1500.0, $changes['0207-base']['after'], 'base aujourd\'hui');
		$this->assertEquals(200.0, $changes['0207']['before'], 'taxe à l\'enregistrement');
		$this->assertEquals(300.0, $changes['0207']['after'], 'taxe aujourd\'hui');
		$this->assertEquals(50.0, $changes['0702']['before'], 'TVA déductible à l\'enregistrement');
		$this->assertEquals(80.0, $changes['0702']['after'], 'TVA déductible aujourd\'hui');

	}

	/**
	 * Une case corrigée à la main n'est pas un changement de la comptabilité : la référence reste
	 * la photo du journal, jamais ce que l'utilisateur a saisi.
	 */
	public function testManualCorrectionIsNotAnAccountingChange(): void {

		$context = $this->context(
			sales: ['20' => 1000],
			taxes: ['44571' => ['20' => 200], '44566' => ['20' => 50]]
		);

		$collected = Ca3_2025Lib::getCollected($context);

		// L'utilisateur corrige sa base, sa taxe et sa TVA déductible avant d'enregistrer
		$corrige = Ca3_2025Lib::compute($context, ['0207-base' => 1500, '0207' => 300, '0702' => 80]);

		$this->assertEquals([], Ca3_2025Lib::getChangedFields($collected, Ca3_2025Lib::getCollected($context)), 'la comptabilité, elle, n\'a pas bougé');
		$this->assertEquals(1500.0, $corrige['0207-base'], 'la valeur corrigée est bien celle enregistrée');

	}

	/**
	 * Les cases saisies (que la comptabilité n'alimente pas) ne sont jamais signalées.
	 */
	public function testEnteredFieldsAreNotAccountingChanges(): void {

		$context = $this->context(taxes: ['44571' => ['20' => 200]]);

		$collected = Ca3_2025Lib::getCollected($context);
		$data = Ca3_2025Lib::compute($context, ['4220' => 90, '0201' => 85]);

		$this->assertEquals([], Ca3_2025Lib::getChangedFields($collected, $data), 'aucune de ces cases ne vient de la comptabilité');

	}

	public function testRoundingToTheNearestEuro(): void {

		$data = $this->compute($this->context(
			sales: ['20' => 1000.49],
			taxes: ['44571' => ['20' => 200.50]]
		));

		$this->assertEquals(1000.0, $data['0207-base'], 'fraction inférieure à 0,50 négligée');
		$this->assertEquals(201.0, $data['0207'], 'fraction supérieure ou égale à 0,50 comptée pour 1');

	}

	/**
	 * Les quatre cases jadis nommées d'après leur numéro de ligne (58a, 58b, 60a, 60b) portent le
	 * code de télédéclaration, comme partout ailleurs et comme le 3517-S pour les mêmes taxes.
	 */
	public function testAudiovisualTaxesUseTheirOfficialCode(): void {

		$data = $this->compute($this->context(), [
			'4330-base' => 10000, // ligne 58A - vidéogrammes
			'4331-base' => 2000, // ligne 58B
			'4298-base' => 4000, // ligne 60A - publicité sur contenus audiovisuels à la demande
			'4299-base' => 1000, // ligne 60B
		]);

		$this->assertEquals(180.0, $data['4330'], 'ligne 58A - taux de 1,8025 %');
		$this->assertEquals(300.0, $data['4331'], 'ligne 58B - taux de 15 %');
		$this->assertEquals(206.0, $data['4298'], 'ligne 60A - taux de 5,15 %');
		$this->assertEquals(150.0, $data['4299'], 'ligne 60B - taux de 15 %');

		$this->assertEquals(836.0, $data['9979'], 'ligne 29 - les quatre entrent dans le total');

	}

	/**
	 * Lignes 59 et 60 : la taxe sur les services de contenus audiovisuels à la demande se calcule
	 * comme sur le 3517-S, dont elle reprend les taux.
	 */
	public function testAudiovisualServicesTax(): void {

		$data = $this->compute($this->context(), ['4229-base' => 10000, '4228-base' => 2000]);

		$this->assertEquals(515.0, $data['4229'], 'ligne 59 - taux de 5,15 %');
		$this->assertEquals(300.0, $data['4228'], 'ligne 60 - taux de 15 %');
		$this->assertEquals(815.0, $data['9979'], 'ligne 29 - report des deux lignes');

	}

	/**
	 * Ligne 90A : les produits phytopharmaceutiques se répartissent sur deux taux, comme sur les
	 * deux formulaires du régime simplifié.
	 */
	public function testPhytopharmaceuticalTax(): void {

		$data = $this->compute($this->context(), ['4321-a' => 100000, '4321-b' => 50000]);

		$this->assertEquals(950.0, $data['4321'], 'ligne 90A - a x 0,9 % + b x 0,1 %');
		$this->assertEquals(950.0, $data['9979'], 'ligne 29 - report de la ligne 90A');

	}

	/**
	 * Ligne 62 : les lignes (r) et (s) du tableau de la rente infra-marginale sont des sommes
	 * déductibles, pas des marges. Elles se retranchent du total, alors que les dix-sept premières
	 * n'y entrent que si elles sont positives.
	 *
	 * Les parcourir toutes de la même façon les faisait majorer la contribution au lieu de la
	 * minorer. La notice ne laisse pas de doute : « le total est égal à la somme des marges
	 * forfaitaires positives […], minorée des sommes déductibles. En tout état de cause, ce total
	 * est soit nul soit positif. »
	 */
	public function testInfraMarginalDeductiblesAreSubtracted(): void {

		$data = $this->compute($this->context(), [
			'p4a-margin' => 1000,
			'p4r-margin' => 200, // redevances hydrauliques
			'p4s-margin' => 100, // service public de traitement des déchets
		]);

		$this->assertEquals(700.0, $data['p4-total'], 'total minoré des sommes déductibles');
		$this->assertEquals(700.0, $data['4315'], 'ligne 62 - report du montant dû');

	}

	/**
	 * Une technologie déficitaire ne s'impute pas sur les autres, et le total ne descend jamais sous
	 * zéro, quelque déductible qu'on lui oppose.
	 */
	public function testInfraMarginalTotalStaysPositive(): void {

		$this->assertEquals(
			1000.0,
			$this->compute($this->context(), ['p4a-margin' => 1000, 'p4b-margin' => -400])['p4-total'],
			'marge négative écartée'
		);

		$this->assertEquals(
			0.0,
			$this->compute($this->context(), ['p4a-margin' => 100, 'p4r-margin' => 500])['p4-total'],
			'plancher à zéro'
		);

	}

	/**
	 * Ligne 129 : le formulaire n'imprime aucun taux pour la taxe sur les plateformes de transport.
	 * La case reste donc une saisie libre — la verrouiller la figerait à zéro.
	 */
	public function testTransportPlatformTaxIsEntered(): void {

		$this->assertEquals(
			FALSE,
			in_array('4322', Ca3_2025Lib::getComputedFields()),
			'ligne 129 - case saisie, non dérivée'
		);

		$data = $this->compute($this->context(), ['4322' => 250]);

		$this->assertEquals(250.0, $data['4322'], 'ligne 129 - la saisie est conservée');
		$this->assertEquals(250.0, $data['9979'], 'ligne 29 - report de la ligne 129');

	}

	/**
	 * Ligne 27 : le crédit à reporter n'est diminué que du remboursement demandé (ligne 26), comme
	 * l'imprime le formulaire — « (ligne 25 – ligne 26) ». Le crédit transféré à la société tête de
	 * groupe (ligne AA) n'entre pas dans le calcul, si tentant que ce soit de l'y voir.
	 */
	public function testCreditToCarryForwardFollowsTheFormOnly(): void {

		$context = $this->context(taxes: ['44566' => ['20' => 1000]]);

		$this->assertEquals(1000.0, $this->compute($context)['8003'], 'aucune imputation');

		$data = $this->compute($context, ['8002' => 300, '8005' => 200]);

		$this->assertEquals(1000.0, $data['0705'], 'ligne 25 - crédit de TVA');
		$this->assertEquals(700.0, $data['8003'], 'ligne 27 - net du seul remboursement demandé');

	}

	/**
	 * Le crédit à reporter ne devient jamais négatif, même si le remboursement demandé excède le
	 * crédit dégagé.
	 */
	public function testCreditToCarryForwardNeverGoesNegative(): void {

		$data = $this->compute(
			$this->context(taxes: ['44566' => ['20' => 100]]),
			['8002' => 300]
		);

		$this->assertEquals(0.0, $data['8003'], 'ligne 27 - plancher à zéro');

	}

	/**
	 * Des avoirs qui dépassent les ventes d'un taux : la ligne du taux revient à zéro, sa taxe va en ligne 21, sa base en
	 * B5 avec le détail HH. Le net à payer ne bouge pas, et l'autre taux garde sa ligne : aucune compensation entre taux.
	 */
	public function testCreditNotesOverSalesAreCarriedToLine21(): void {

		$data = $this->compute($this->context(
			sales: ['20' => -300, '10' => 1000],
			taxes: ['44571' => ['20' => -60, '10' => 100]]
		));

		$this->assertEquals(0.0, $data['0207-base'], 'ligne 08 - base 20 % ramenée à zéro');
		$this->assertEquals(0.0, $data['0207'], 'ligne 08 - taxe 20 % ramenée à zéro');
		$this->assertEquals(1000.0, $data['0151-base'], 'ligne 9B - base 10 % inchangée');
		$this->assertEquals(100.0, $data['0151'], 'ligne 9B - taxe 10 % inchangée');
		$this->assertEquals(60.0, $data['0059'], 'ligne 21 - taxe des avoirs en excès');
		$this->assertEquals(60.0, $data['0059-credit-notes'], 'repère de la liquidation');
		$this->assertEquals(60.0, $data['0059-other'], 'ligne 21 - dont autres régularisations (HH)');
		$this->assertEquals(300.0, $data['0036'], 'ligne B5 - base des avoirs en excès');
		$this->assertEquals(1000.0, $data['0979'], 'ligne A1 - égale au cadre B ramené à zéro (contrôle 281)');
		$this->assertEquals(100.0, $data['16-number'], 'ligne 16 - TVA brute sans ligne négative');
		$this->assertEquals(60.0, $data['23-number'], 'ligne 23 - la ligne 21 déduite');
		$this->assertEquals(40.0, $data['8900'], 'ligne TD - 100 - 60, comme avant le report');

		$credit = $this->compute($this->context(sales: ['20' => -300, '10' => 500], taxes: ['44571' => ['20' => -60, '10' => 50]]));

		$this->assertEquals(0.0, $credit['8900'], 'ligne TD - rien à payer');
		$this->assertEquals(10.0, $credit['0705'], 'ligne 25 - crédit de 60 - 50');
		$this->assertEquals(500.0, $credit['0979'], 'ligne A1 - le seul taux positif');

		$caughtUp = $this->compute($this->context(sales: ['20' => -300], taxes: ['44571' => ['20' => -60]]), ['0059' => 75]);

		$this->assertEquals(75.0, $caughtUp['0059'], 'ligne 21 - la saisie prime sur le pré-remplissage');

	}

	/** Un montant qui s'arrondit à -0 ne se reporte pas, à l'euro ; au centime, il se reporte. */
	public function testCreditNotesRoundedToZeroAreNotCarried(): void {

		$data = $this->compute($this->context(sales: ['20' => -0.4], taxes: ['44571' => ['20' => -0.08]]));

		$this->assertEquals(0.0, $data['0059'], 'ligne 21 - rien');
		$this->assertFalse(array_key_exists('0036', $data), 'ligne B5 - non servie');
		$this->assertFalse(array_key_exists('0059-other', $data), 'HH - non servie');

		$cents = $this->compute($this->context(sales: ['20' => -0.4], taxes: ['44571' => ['20' => -0.08]]), precision: 2);

		$this->assertEquals(0.08, $cents['0059'], 'ligne 21 au centime');
		$this->assertEquals(0.4, $cents['0036'], 'ligne B5 au centime');

	}

	/**
	 * Une taxe négative sur une base qui ne l'est pas (base arrondie à -0, ou écriture incohérente) va en ligne 21 seule :
	 * HH sans B5 est refusé par le contrôle 140. L'inverse, une base sans taxe, sert B5 seule, ce qui n'est qu'une alerte.
	 */
	public function testCarriedTaxWithoutBaseLeavesB5AndHhEmpty(): void {

		$taxOnly = $this->compute($this->context(sales: ['20' => -0.4], taxes: ['44571' => ['20' => -20]]));

		$this->assertEquals(20.0, $taxOnly['0059'], 'ligne 21 - la taxe reportée');
		$this->assertFalse(array_key_exists('0059-other', $taxOnly), 'HH - non servie sans B5');
		$this->assertFalse(array_key_exists('0036', $taxOnly), 'ligne B5 - non servie');

		$baseOnly = $this->compute($this->context(sales: ['20' => -3], taxes: ['44571' => ['20' => -0.4]]));

		$this->assertEquals(3.0, $baseOnly['0036'], 'ligne B5 - la base reportée');
		$this->assertFalse(array_key_exists('0059-other', $baseOnly), 'HH - rien à y porter');
		$this->assertEquals(0.0, $baseOnly['0059'], 'ligne 21 - rien');
		$this->assertEquals(0.0, $baseOnly['0207-base'], 'ligne 08 - base ramenée à zéro');

	}

	/**
	 * Deux taux reportés, l'un avec sa base, l'autre sans (un 4457 débiteur sur une base positive) : HH ne reçoit que la
	 * taxe du taux dont la base va en B5, la ligne 21 reçoit les deux.
	 */
	public function testHhTakesOnlyTaxOfCarriedBases(): void {

		$data = $this->compute($this->context(
			sales: ['20' => -300, '10' => 5],
			taxes: ['44571' => ['20' => -60, '10' => -2]]
		));

		$this->assertEquals(300.0, $data['0036'], 'ligne B5 - la base du 20 % seule');
		$this->assertEquals(60.0, $data['0059-other'], 'HH - la taxe du 20 % seule');
		$this->assertEquals(62.0, $data['0059'], 'ligne 21 - les deux taxes reportées');
		$this->assertEquals(5.0, $data['0151-base'], 'ligne 9B - base 10 % inchangée');
		$this->assertEquals(0.0, $data['0151'], 'ligne 9B - taxe 10 % ramenée à zéro');

	}

	/** Le relevé « ne correspond plus à votre comptabilité » nomme la ligne 21 et B5, et tait le repère de la liquidation. */
	public function testCarriedCreditNotesAreNamedInAccountingChanges(): void {

		$before = Ca3_2025Lib::getCollected($this->context(sales: ['20' => -300], taxes: ['44571' => ['20' => -60]]));
		$after = Ca3_2025Lib::getCollected($this->context(sales: ['20' => -400], taxes: ['44571' => ['20' => -80]]));

		$changes = Ca3_2025Lib::getChangedFields($before, $after);

		$this->assertEquals('21', $changes['0059']['line'], 'ligne 21 repérée');
		$this->assertEquals('B5', $changes['0036']['line'], 'ligne B5 repérée');
		$this->assertFalse(array_key_exists('0059-credit-notes', $changes), 'repère de la liquidation tu');

		// Une photo prise sans B5 ni HH, avant le report ou sans avoir en excès : leur arrivée est annoncée
		$photo = $after;
		unset($photo['0036'], $photo['0059-other']);

		$changes = Ca3_2025Lib::getChangedFields($photo, $after);

		$this->assertEquals(['before' => 0.0, 'after' => 400.0], array_intersect_key($changes['0036'], ['before' => 0, 'after' => 0]), 'ligne B5 parue');
		$this->assertEquals(['before' => 0.0, 'after' => 80.0], array_intersect_key($changes['0059-other'], ['before' => 0, 'after' => 0]), 'HH parue');

		// Des ventes qui couvrent l'avoir après l'enregistrement : B5 et HH de la photo sont annoncées périmées
		$covered = Ca3_2025Lib::getCollected($this->context(sales: ['20' => 200], taxes: ['44571' => ['20' => 40]]));

		$changes = Ca3_2025Lib::getChangedFields($before, $covered);

		$this->assertEquals(['before' => 300.0, 'after' => 0.0], array_intersect_key($changes['0036'], ['before' => 0, 'after' => 0]), 'ligne B5 disparue');
		$this->assertEquals(['before' => 60.0, 'after' => 0.0], array_intersect_key($changes['0059-other'], ['before' => 0, 'after' => 0]), 'HH disparue');

		$this->assertEquals([], Ca3_2025Lib::getChangedFields($covered, $covered), 'sans B5 ni HH de part et d\'autre, rien d\'annoncé');

	}

	/**
	 * Des avoirs qui dépassent les ventes à 20 %, et une acquisition intracommunautaire de biens au même taux : la seule
	 * taxe des ventes va en ligne 21 et leur base en B5. La taxe autoliquidée reste dans la ligne 08 avec sa base, où la
	 * ligne 17 la rappelle : la ligne 16 la couvre (contrôle 254) et A1 reste égal au cadre B moins B2 (contrôle 281).
	 */
	public function testCreditNotesOverSalesLeaveIntracomGoodsInTheRateLine(): void {

		$data = $this->compute($this->context(
			sales: ['20' => -302],
			taxes: ['44571' => ['20' => -60.40], '445662' => ['20' => 11.42]],
			intracom: [
				'base' => ['goods' => ['20' => 68.50]],
				'tax' => ['goods' => ['20' => 11.42]],
			]
		), precision: 2);

		$this->assertEquals(68.50, $data['0207-base'], 'ligne 08 - la base des acquisitions reste');
		$this->assertEquals(11.42, $data['0207'], 'ligne 08 - la taxe des acquisitions reste');
		$this->assertEquals(68.50, $data['0031'], 'ligne B2 - base des acquisitions');
		$this->assertEquals(11.42, $data['0035'], 'ligne 17 - taxe des acquisitions');
		$this->assertEquals(11.42, $data['16-number'], 'ligne 16 - au moins la ligne 17 (contrôle 254)');
		$this->assertEquals(0.0, $data['0979'], 'ligne A1 - cadre B moins B2, jamais négative');
		$this->assertEquals(60.40, $data['0059'], 'ligne 21 - la seule taxe des ventes');
		$this->assertEquals(60.40, $data['0059-credit-notes'], 'repère de la liquidation');
		$this->assertEquals(302.0, $data['0036'], 'ligne B5 - la seule base des ventes');
		$this->assertEquals(60.40, $data['0059-other'], 'HH - la taxe des ventes');

	}

	/** Même règle pour une prestation de l'article 283, 2 : sa taxe et sa base restent dans la ligne du taux, A3 garde sa base. */
	public function testCreditNotesOverSalesLeaveSelfAssessedServicesInTheRateLine(): void {

		$data = $this->compute($this->context(
			sales: ['20' => -500],
			taxes: ['44571' => ['20' => -100], '445662' => ['20' => 80]],
			intracom: [
				'base' => ['services' => ['20' => 400.0]],
				'tax' => ['services' => ['20' => 80.0]],
			]
		));

		$this->assertEquals(400.0, $data['0207-base'], 'ligne 08 - la base de la prestation reste');
		$this->assertEquals(80.0, $data['0207'], 'ligne 08 - la taxe de la prestation reste');
		$this->assertEquals(400.0, $data['0044'], 'ligne A3 - base de la prestation');
		$this->assertEquals(0.0, $data['0035'], 'ligne 17 - aucune acquisition de biens');
		$this->assertEquals(80.0, $data['16-number'], 'ligne 16 - la taxe de la prestation');
		$this->assertEquals(0.0, $data['0979'], 'ligne A1 - cadre B moins A3, jamais négative');
		$this->assertEquals(100.0, $data['0059'], 'ligne 21 - la seule taxe des ventes');
		$this->assertEquals(500.0, $data['0036'], 'ligne B5 - la seule base des ventes');
		$this->assertEquals(100.0, $data['0059-other'], 'HH - la taxe des ventes');

	}

	/**
	 * Le report suit le signe de la part des ventes, pas celui de la ligne : un 4457 de -5 sur -25 de base, à côté d'une
	 * acquisition de 11,42 sur 68,50, laisse une ligne entière positive (6,42 sur 43,50), et les 5 se reportent quand même.
	 */
	public function testNegativeSalesUnderAPositiveRateLineAreCarried(): void {

		$data = $this->compute($this->context(
			sales: ['20' => -25],
			taxes: ['44571' => ['20' => -5], '445662' => ['20' => 11.42]],
			intracom: [
				'base' => ['goods' => ['20' => 68.50]],
				'tax' => ['goods' => ['20' => 11.42]],
			]
		), precision: 2);

		$this->assertEquals(68.50, $data['0207-base'], 'ligne 08 - la base des acquisitions seule');
		$this->assertEquals(11.42, $data['0207'], 'ligne 08 - la taxe des acquisitions seule');
		$this->assertEquals(5.0, $data['0059'], 'ligne 21 - la taxe des ventes');
		$this->assertEquals(25.0, $data['0036'], 'ligne B5 - la base des ventes');
		$this->assertEquals(5.0, $data['0059-other'], 'HH - la taxe des ventes');
		$this->assertEquals(0.0, $data['0979'], 'ligne A1 - jamais négative');
		$this->assertEquals(11.42, $data['16-number'], 'ligne 16 - égale à la ligne 17');

	}

}
?>
