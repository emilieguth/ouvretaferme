<?php
namespace taxReturn;

/**
 * Le calcul de la liasse fiscale 2139 (TaxReturnLib), depuis des soldes posés à la main.
 *
 * Fonction pure, aucune requête : compute() et getGaps() ne lisent que les soldes qu'on leur donne.
 * Le calcul a aussi été comparé, case par case, aux trois jeux mesurés pour la planche de
 * l'incrément 1 (une structure en 2025, une autre en 2024 et en 2025) : identique.
 *
 * Lancement : dev/test package=taxReturn file=TaxReturn
 */
class TaxReturnTest extends \Test {

	/** Le préfixe le plus long l'emporte (R5), et 481 n'entre dans aucune case (K5). */
	public function testLongestPrefix(): void {

		$this->assertEquals('EQ', TaxReturnLib::getCase('60110000', 10.0), '6011 est un approvisionnement');
		$this->assertEquals('ER', TaxReturnLib::getCase('60117000', 10.0), '60117 est un achat d\'animaux');
		$this->assertEquals('EA', TaxReturnLib::getCase('70110000', -10.0), '7011 va en produits végétaux');
		$this->assertEquals(TaxReturnLib::UNVENTILATED_SALES, TaxReturnLib::getCase('70900000', 10.0), '709 non subdivisé minore les ventes restées en 701');
		$this->assertEquals('EE', TaxReturnLib::getCase('70970000', 10.0), '7097 minore les marchandises, en autre production vendue');
		$this->assertEquals('EQ', TaxReturnLib::getCase('60900000', -10.0), '609 non subdivisé minore les approvisionnements');
		$this->assertEquals('ER', TaxReturnLib::getCase('60940000', -10.0), '6094 garde sa case');
		$this->assertEquals('ES', TaxReturnLib::getCase('60980000', -10.0), '6098 aussi');
		$this->assertEquals('EF', TaxReturnLib::getCase('71210000', -10.0), '7121 va en variation d\'inventaire des reproducteurs');
		$this->assertEquals('EG', TaxReturnLib::getCase('71330000', -10.0), '713 va en production stockée');
		$this->assertEquals(TaxReturnLib::UNVENTILATED_SALES, TaxReturnLib::getCase('70100000', -10.0), '701 n\'entre dans aucune case de EA à ED');
		$this->assertEquals(TaxReturnLib::UNVENTILATED_SALES, TaxReturnLib::getCase('70910000', -10.0), '7091 non plus');
		$this->assertEquals('AY', TaxReturnLib::getCase('30110000', 10.0), 'un stock tenu en 30, que le plan agricole garde et que les cabinets emploient, va en stocks');
		$this->assertEquals('BN', TaxReturnLib::getCase('48600000', 10.0), '486 va en charges constatées d\'avance');
		$this->assertEquals(NULL, TaxReturnLib::getCase('48100000', 10.0), '481 n\'est dans aucune case');
		$this->assertEquals(NULL, TaxReturnLib::getCase('90000000', 10.0), 'un compte hors plan n\'est dans aucune case');

	}

	/** Les classes 4 et 5 se rangent selon le sens du solde de chaque compte (R6). */
	public function testSense(): void {

		$this->assertEquals('BC', TaxReturnLib::getCase('41100000', 10.0), 'un client débiteur est une créance');
		$this->assertEquals('CL', TaxReturnLib::getCase('41100000', -10.0), 'un client créditeur est une autre dette');
		$this->assertEquals('BA', TaxReturnLib::getCase('40910000', 10.0), 'un acompte fournisseur débiteur est à l\'actif');
		$this->assertEquals('CK', TaxReturnLib::getCase('40910000', -10.0), 'un acompte fournisseur créditeur est une dette fournisseur');
		$this->assertEquals('BC', TaxReturnLib::getCase('41960000', 10.0), '4196 débiteur remonte à 419, qui le range en BC');
		$this->assertEquals('CL', TaxReturnLib::getCase('41960000', -10.0), '4196 créditeur va en autres dettes');
		$this->assertEquals('BJ', TaxReturnLib::getCase('51200000', 10.0), 'une banque débitrice est une disponibilité');
		$this->assertEquals('CR', TaxReturnLib::getCase('51200000', -10.0), 'une banque créditrice est un découvert');
		$this->assertEquals('CR', TaxReturnLib::getCase('51900000', 10.0), '519 est un concours bancaire dans les deux sens');
		$this->assertEquals('CK', TaxReturnLib::getCase('40000000', -10.0), 'le compte global 400 créditeur est une dette fournisseur');
		$this->assertEquals('CK', TaxReturnLib::getCase('40001000', -10.0), 'un auxiliaire de 400 aussi');
		$this->assertEquals('BE', TaxReturnLib::getCase('40000000', 10.0), '400 débiteur est une autre créance, comme 401');
		$this->assertEquals('BC', TaxReturnLib::getCase('41000000', 10.0), 'le compte global 410 débiteur est une créance client');
		$this->assertEquals('BC', TaxReturnLib::getCase('41008000', 10.0), 'un auxiliaire de 410 aussi');
		$this->assertEquals('CL', TaxReturnLib::getCase('41000000', -10.0), '410 créditeur est une autre dette, comme 411');

	}

	/** Y3 : les comptes sans case du socle, rangés par l'arbitrage du 29/09/2026. */
	public function testAccountsWithoutCase(): void {

		foreach(['28000000', '28100000', '28400000', '29000000', '29100000', '29400000', '2810'] as $accountLabel) {
			$this->assertEquals('AR', TaxReturnLib::getCase($accountLabel, -10.0), $accountLabel.' non subdivisé va en AR');
		}

		$this->assertEquals('AD', TaxReturnLib::getCase('28050000', -10.0), '2805 reste en AD, avec 280');
		$this->assertEquals('AF', TaxReturnLib::getCase('28110000', -10.0), '2811 garde sa case');
		$this->assertEquals('BF', TaxReturnLib::getCase('49700000', -10.0), '497 va avec les dépréciations des autres créances');
		$this->assertEquals('FB', TaxReturnLib::getCase('69100000', 10.0), '691 va en autres charges');
		$this->assertEquals('AR', TaxReturnLib::getCase('28180000', -10.0), '2818 aussi');
		$this->assertEquals(NULL, TaxReturnLib::getCase('28100001', -10.0), 'un compte auxiliaire de 281 n\'est pas le compte nu');
		$this->assertEquals('BG', TaxReturnLib::getCase('52000000', 10.0), '52 débiteur va en valeurs mobilières');
		$this->assertEquals('CS', TaxReturnLib::getCase('52000000', -10.0), '52 créditeur va en emprunts et dettes assimilées');
		$this->assertEquals(NULL, TaxReturnLib::getCase('16900000', 10.0), '169 n\'entre dans aucune case');
		$this->assertEquals('CS', TaxReturnLib::getCase('16400000', -10.0), 'le reste de 16 reste en CS');
		$this->assertEquals('CS', TaxReturnLib::getCase('18100000', -10.0), '18 va en CS');
		$this->assertEquals(NULL, TaxReturnLib::getCase('69500000', 10.0), '695 n\'entre dans aucune case');

	}

	/**
	 * K11 : les fonds dédiés et les transferts de charges, rangés par l'arbitrage du 19/10/2026. 796 et 797
	 * restent en FE et FF sous le préfixe 79 en EN, parce que getCase() essaie le préfixe le plus long
	 * d'abord, quel que soit l'ordre des lignes de ACCOUNTS. Tout 79 qui porte un solde est nommé, avec sa
	 * case, au contrôle `chargeTransfer`.
	 */
	public function testFundsAndTransfers(): void {

		$this->assertEquals('EZ', TaxReturnLib::getCase('68900000', 10.0), '689 suit 681 en EZ');
		$this->assertEquals('EN', TaxReturnLib::getCase('78900000', -10.0), '789 suit 781 en EN');
		$this->assertEquals('EN', TaxReturnLib::getCase('79000000', -10.0), '79 non subdivisé va en EN');
		$this->assertEquals('EN', TaxReturnLib::getCase('79100000', -10.0), '791 reste en EN');
		$this->assertEquals('EN', TaxReturnLib::getCase('79400000', -10.0), 'un autre transfert de charges va en EN');
		$this->assertEquals('FE', TaxReturnLib::getCase('79600000', -10.0), '796 reste en produits financiers');
		$this->assertEquals('FF', TaxReturnLib::getCase('79700000', -10.0), '797 reste en produits exceptionnels');

		$taxReturn = TaxReturnLib::compute([
			'68900000' => 100.0,
			'78900000' => -40.0,
			'79100000' => -20.0,
			'79600000' => -30.0,
			'79700000' => -5.0,
		]);

		$this->assertEquals([], $taxReturn['unclassified'], 'aucun de ces comptes ne reste hors case');
		$this->assertEquals(100, $taxReturn['cases']['EZ']);
		$this->assertEquals(60, $taxReturn['cases']['EN']);
		$this->assertEquals(30, $taxReturn['cases']['FE']);
		$this->assertEquals(5, $taxReturn['cases']['FF']);

		$gaps = TaxReturnLib::getGaps(TaxReturnLib::compute([
			'79000000' => -15.0,
			'79100000' => -20.0,
			'79600000' => -30.0,
			'28100000' => -900.0,
		]), []);

		$this->assertEquals(['79000000' => 'EN', '79100000' => 'EN', '79600000' => 'FE'], $gaps['chargeTransfer'], 'chaque transfert de charges est nommé avec sa case, nu ou subdivisé');
		$this->assertEquals(['28100000' => 'AR'], $gaps['bare'], 'les amortissements nus gardent leur propre alerte');

	}

	/** Chaque case est arrondie à l'euro, les totaux additionnent les cases arrondies (R12). */
	public function testRounding(): void {

		$taxReturn = TaxReturnLib::compute([
			'60610000' => 0.6,
			'60620000' => 0.6,
			'60110000' => 0.5,
			'70110000' => -2.4,
			'51200000' => 0.7,
		]);

		$this->assertEquals(1.2, $taxReturn['amounts']['ES'], 'la case au centime additionne ses comptes');
		$this->assertEquals(1, $taxReturn['cases']['ES'], 'la case arrondit la somme de ses comptes, pas chaque compte');
		$this->assertEquals(1, $taxReturn['cases']['EQ'], 'un demi-euro s\'arrondit à l\'euro supérieur');
		$this->assertEquals(2, $taxReturn['cases']['FC'], 'le total additionne les cases arrondies');
		$this->assertEquals(1.7, $taxReturn['amounts']['FC'], 'le même total reste tenu au centime');
		$this->assertEquals(0, $taxReturn['cases']['EB'], 'une case sans compte vaut zéro');
		$this->assertEquals([], $taxReturn['accounts']['EB'], 'une case sans compte n\'a aucun compte');

	}

	/** Le résultat descend de EP et FC jusqu'à FJ, puis remonte au passif en CE (R9). */
	public function testResult(): void {

		$taxReturn = TaxReturnLib::compute([
			'70110000' => -1000.0,
			'70100000' => -200.0,
			'60610000' => 300.0,
			'66110000' => 50.0,
			'76100000' => -20.0,
			'67100000' => 10.0,
		]);

		$cases = $taxReturn['cases'];

		$this->assertEquals(1200, $cases['EP'], 'les ventes restées en 701 comptent dans EP');
		$this->assertEquals(200, $cases[TaxReturnLib::UNVENTILATED_SALES], 'et restent visibles à part');
		$this->assertEquals(300, $cases['FC']);
		$this->assertEquals(900, $cases['FD'], 'FD = EP - FC');
		$this->assertEquals(860, $cases['FJ'], 'FJ = FD + FE + FF - FG - FH');
		$this->assertEquals(860, $cases['CE'], 'CE reprend FJ');
		$this->assertEquals(860, $cases['CG'], 'CE entre dans les capitaux propres');

	}

	/**
	 * L'activité annexe déclarée à part sort du 2139-B par numéro écrit, avec ses « dont », et CE reste le
	 * résultat de toute la structure : le bilan s'équilibre (chantier multi-activités, bout 8).
	 */
	public function testAncillaryDetached(): void {

		$balances = [
			'70110000' => -1000.0,
			'70880000' => -400.0,
			'60110000' => 300.0,
			'60117000' => 100.0,
			'64400000' => 200.0,
			'51200000' => 800.0,
		];

		$ancillary = [
			'70880000' => -400.0,
			'60117000' => 100.0,
			'64400000' => 200.0,
		];

		$taxReturn = TaxReturnLib::compute($balances, FALSE, $ancillary);
		$cases = $taxReturn['cases'];

		$this->assertEquals(0, $cases['EE'], 'les produits de l\'annexe sortent de leur case');
		$this->assertEquals([300, 0], [$cases['EQ'], $cases['ER']], 'le numéro écrit choisit la case : 60117 sort de ER, 601 reste en EQ');
		$this->assertEquals([0, 0], [$cases['EX'], $cases['EW']], 'une charge retirée baisse aussi son « dont »');
		$this->assertEquals(700, $cases['FJ'], 'FJ est le résultat de l\'activité agricole');
		$this->assertEquals(100, $cases[TaxReturnLib::ANCILLARY_RESULT], 'le résultat de l\'annexe reste à part');
		$this->assertEquals(800, $cases['CE'], 'CE reste le résultat de toute la structure');
		$this->assertEquals($taxReturn['net']['BR'], $cases['CP'], 'et le bilan s\'équilibre');
		$this->assertEquals($ancillary, $taxReturn['accounts'][TaxReturnLib::ANCILLARY_RESULT], 'les numéros retirés se détaillent sous la pseudo-case');

		$this->assertEquals(TaxReturnLib::compute($balances)['cases']['CE'], $cases['CE'], 'CE ne dépend pas de la déclaration de l\'annexe');

		$this->assertEquals(['70110000' => -1000.0, '60110000' => 300.0, '51200000' => 800.0], TaxReturnLib::withoutAncillary($balances, $ancillary), 'la section B lit les soldes sans l\'annexe');

	}

	/** Une case « dont » relit ses comptes sans les retirer de leur case (R11). */
	public function testParts(): void {

		$taxReturn = TaxReturnLib::compute([
			'64400000' => 800.0,
			'64100000' => 200.0,
			'11000000' => -150.0,
		]);

		$this->assertEquals(1000, $taxReturn['cases']['EX'], '644 reste dans EX');
		$this->assertEquals(800, $taxReturn['cases']['EW'], 'et se relit dans EW');
		$this->assertEquals(150, $taxReturn['cases']['CC'], 'le report à nouveau créditeur est positif en CC');
		$this->assertEquals(150, $taxReturn['cases']['CD'], 'et en CD');
		$this->assertEquals(1000, $taxReturn['cases']['FC'], 'une case « dont » n\'entre dans aucun total');

		$balances = ['74100000' => -5726.79];

		$this->assertEquals([5727, 5727], [TaxReturnLib::compute($balances)['cases']['EL'], TaxReturnLib::compute($balances)['cases']['EK']], 'sans TVA, le 741 est le remboursement forfaitaire, en EL et en EK');

		$taxReturn = TaxReturnLib::compute($balances, TRUE);

		$this->assertEquals([5727, 0, []], [$taxReturn['cases']['EL'], $taxReturn['cases']['EK'], $taxReturn['accounts']['EK']], 'un exercice assujetti ne touche pas de remboursement forfaitaire : le 741 reste en EL, EK est vide');

		// e9 : depuis l'ANC 2022-06, 7671 et 6671 portent les immobilisations financières cédées
		$taxReturn = TaxReturnLib::compute([
			'76730000' => -300.0,
			'76710000' => -1000.0,
			'66730000' => 40.0,
			'66710000' => 500.0,
		]);

		$this->assertEquals([1300, 300], [$taxReturn['cases']['FE'], $taxReturn['cases']['DJ']], 'DJ ne relit que 7673');
		$this->assertEquals([540, 40], [$taxReturn['cases']['FG'], $taxReturn['cases']['DK']], 'DK ne relit que 6673');

		$taxReturn = TaxReturnLib::compute([
			'76700000' => -250.0,
			'66700000' => 60.0,
		]);

		$this->assertEquals([250, 0, 60], [$taxReturn['cases']['DJ'], $taxReturn['cases']['DK'], $taxReturn['cases']['FG']], 'un 767 non subdivisé, que le plan agricole libelle encore en valeurs mobilières, garde l\'ancien sens ; un 667 reste en FG, hors du « dont »');

	}

	/** Le net de l'actif se calcule sur les cases arrondies, brut moins amortissements. */
	public function testNet(): void {

		$taxReturn = TaxReturnLib::compute([
			'21540000' => 1000.4,
			'28154000' => -400.4,
		]);

		$this->assertEquals(1000, $taxReturn['cases']['AL']);
		$this->assertEquals(400, $taxReturn['cases']['AM'], 'l\'amortissement créditeur est positif');
		$this->assertEquals(600, $taxReturn['net']['AL']);
		$this->assertEquals(600, $taxReturn['net']['AW']);
		$this->assertEquals(600, $taxReturn['net']['BR']);

	}

	/**
	 * Un compte collectif dont les tiers se compensent dans son solde va dans deux cases, sur les trois
	 * formulaires, et l'actif comme le passif grandissent du même montant (R6, PCG art. 112-2).
	 */
	public function testThirdParties(): void {

		$balances = [
			'40100000' => -430.0,
			'40400000' => -170.0,
			'41100000' => 110.0,
			'51200000' => 490.0,
		];

		$thirdPartyBalances = [
			'40100000' => [70.0, -500.0],
			'40400000' => [30.0, -200.0],
			'41100000' => [150.0, -40.0],
		];

		$this->assertEquals(
			['BC' => 110, 'BE' => 0, 'BJ' => 490, 'CK' => 600, 'CL' => 0, 'BR' => 600, 'CP' => 600],
			$this->getCases($balances, [], Form2139_2026Lib::class, ['BC', 'BE', 'BJ', 'CK', 'CL', 'BR', 'CP']),
			'sans soldes par tiers, chaque compte va à la case de son solde'
		);

		$this->assertEquals(
			['BC' => 150, 'BE' => 100, 'BJ' => 490, 'CK' => 700, 'CL' => 40, 'BR' => 740, 'CP' => 740],
			$this->getCases($balances, $thirdPartyBalances, Form2139_2026Lib::class, ['BC', 'BE', 'BJ', 'CK', 'CL', 'BR', 'CP']),
			'la 2139'
		);

		$this->assertEquals(
			['BZ' => 150, 'CD' => 100, 'DT' => 500, 'DW' => 200, 'DX' => 40, 'CP' => 740, 'EB' => 740],
			$this->getCases($balances, $thirdPartyBalances, Form2143_2026Lib::class, ['BZ', 'CD', 'DT', 'DW', 'DX', 'CP', 'EB']),
			'la 2143'
		);

		$this->assertEquals(
			['068' => 150, '072' => 100, '166' => 500, '175' => 240, '110' => 740, '180' => 740],
			$this->getCases($balances, $thirdPartyBalances, Form2033_2026Lib::class, ['068', '072', '166', '175', '110', '180']),
			'la 2033'
		);

		$accounts = TaxReturnLib::compute($balances, thirdPartyBalances: $thirdPartyBalances)['accounts'];

		$this->assertEquals([[150.0], [-40.0]], [array_values($accounts['BC']), array_values($accounts['CL'])], 'le détail de chaque case porte le sens qu\'elle range, et non le solde du compte');

	}

	/** Un compte dont les tiers se compensent exactement n'a pas de solde, et garde sa créance et sa dette. */
	public function testThirdPartiesWithoutBalance(): void {

		$this->assertEquals(
			['BC' => 80, 'CL' => 80, 'BR' => 80, 'CP' => 80],
			$this->getCases([], ['41100000' => [80.0, -80.0]], Form2139_2026Lib::class, ['BC', 'CL', 'BR', 'CP'])
		);

	}

	/** La 2150 détaille les cases du bilan de la 2143, créances et dettes par tiers comprises. */
	public function testThirdPartiesDebts(): void {

		$taxReturn = TaxReturnLib::compute(
			['40100000' => -430.0, '40400000' => -170.0, '41100000' => 110.0, '51200000' => 490.0],
			formClass: Form2143_2026Lib::class,
			thirdPartyBalances: ['40100000' => [70.0, -500.0], '40400000' => [30.0, -200.0], '41100000' => [150.0, -40.0]]
		);

		$debts = Debt2143Lib::compute(
			Debt2143Lib::getAmounts($taxReturn['accounts'], [], []),
			array_fill_keys(array_merge(Form2143_2026Lib::RECEIVABLES_ENTRIES, Form2143_2026Lib::DEBTS_ENTRIES, Form2143_2026Lib::DEBTS_ASSOCIATES), NULL)
		)['cases'];

		$this->assertEquals(
			['6K' => 150, '6R' => 100, 'VF' => 500, 'VL' => 200, 'VN' => 40],
			array_intersect_key($debts, array_flip(['6K', '6R', 'VF', 'VL', 'VN']))
		);
		$this->assertEquals([250, 740], [$debts['6K'] + $debts['6R'], $debts['VF'] + $debts['VL'] + $debts['VN']], 'le brut des créances est BZ plus CD, celui des dettes DT plus DW plus DX');

	}

	private function getCases(array $balances, array $thirdPartyBalances, string $formClass, array $codes): array {

		$cases = TaxReturnLib::compute($balances, formClass: $formClass, thirdPartyBalances: $thirdPartyBalances)['cases'];

		return array_combine($codes, array_map(fn($code) => $cases[$code], $codes));

	}

	/** Le détail d'une case additionne séparément ses soldes débiteurs et créditeurs, comme la balance. */
	public function testSums(): void {

		$this->assertEquals(
			[\journal\Operation::DEBIT => 420.5, \journal\Operation::CREDIT => 500.0],
			TaxReturnLib::getSums(['44566000' => 120.0, '44571000' => -500.0, '44583000' => 300.5])
		);

		$this->assertEquals(
			[\journal\Operation::DEBIT => 0.0, \journal\Operation::CREDIT => 10.0],
			TaxReturnLib::getSums(['70110000' => -10.0])
		);

	}

	/** Les natures d'écart présentes : une nature sans écart vaut zéro ou une liste vide */
	private function getNatures(array $gaps): array {
		return array_keys(array_filter($gaps, fn($gap) => $gap !== 0 and $gap !== []));
	}

	/** Les écarts de R19 se rangent un par nature, et l'arrondi se distingue d'un vrai déséquilibre. */
	public function testGaps(): void {

		// Actif à zéro une fois arrondi (0,40 + 0,40), passif à 1 (0,80) : l'écart ne vient que des arrondis
		$gaps = TaxReturnLib::getGaps(TaxReturnLib::compute([
			'51200000' => 0.4,
			'41100000' => 0.4,
			'10100000' => -0.8,
		]), []);

		$this->assertEquals(['assets' => 0, 'liabilities' => 1, 'difference' => 1, 'isRounding' => TRUE, 'accounts' => []], $gaps['balance']);
		$this->assertEquals(['balance'], $this->getNatures($gaps));

		// Deux comptes non classés qui déséquilibrent le bilan : l'écart se dit une fois, par balance qui les nomme
		$gaps = TaxReturnLib::getGaps(TaxReturnLib::compute([
			'48100000' => 100.0,
			'90000000' => 36.6,
			'10100000' => -136.6,
		]), [
			'215' => ['register' => 1000.0, 'journal' => 800.0, 'gap' => 200.0],
			'218' => ['register' => 0.0, 'journal' => 50.0, 'gap' => -50.0],
		]);

		$this->assertFalse($gaps['balance']['isRounding'], 'le passif porte 136,60 que l\'actif n\'a pas');
		$this->assertEquals(['48100000' => 100.0, '90000000' => 36.6], $gaps['balance']['accounts']);
		$this->assertEquals([], $gaps['unclassified']);
		$this->assertEquals(['classes' => ['215', '218'], 'amount' => 250.0, 'isEmpty' => FALSE, 'tab' => 'asset'], $gaps['register'], 'les écarts du registre s\'additionnent en valeur absolue');
		$this->assertEquals(['balance', 'register'], $this->getNatures($gaps), 'actif et passif avec les comptes non classés, registre');

		// Deux soldes opposés hors de toute case : le bilan s'équilibre, les comptes restent à l'alerte
		$gaps = TaxReturnLib::getGaps(TaxReturnLib::compute([
			'48100000' => 100.0,
			'90000000' => -100.0,
		]), []);

		$this->assertEquals(['48100000' => 100.0, '90000000' => -100.0], $gaps['unclassified']);
		$this->assertEquals(['unclassified'], $this->getNatures($gaps));

		// Un registre sans aucune fiche sur les comptes en écart, tel que getBrutDiscrepancies() le rend : des entiers à zéro
		$gaps = TaxReturnLib::getGaps(TaxReturnLib::compute([]), [
			'215' => ['register' => 0, 'journal' => 40816.73, 'gap' => -40816.73],
			'261' => ['register' => 0, 'journal' => 15, 'gap' => -15],
		]);

		$this->assertTrue($gaps['register']['isEmpty'], 'l\'écart est alors le brut entier');
		$this->assertEquals(40831.73, $gaps['register']['amount']);

		// L'onglet du registre suit les classes en écart : celui des immobilisations en cours quand elles seules diffèrent
		$gaps = TaxReturnLib::getGaps(TaxReturnLib::compute([]), [
			'231' => ['register' => 0, 'journal' => 5000, 'gap' => -5000],
			'238' => ['register' => 300, 'journal' => 0, 'gap' => 300],
		]);

		$this->assertEquals('inProgress', $gaps['register']['tab'], 'seules des immobilisations en cours diffèrent');

		$gaps = TaxReturnLib::getGaps(TaxReturnLib::compute([]), [
			'215' => ['register' => 1000, 'journal' => 800, 'gap' => 200],
			'231' => ['register' => 0, 'journal' => 5000, 'gap' => -5000],
		]);

		$this->assertEquals('asset', $gaps['register']['tab'], 'un bien amortissable diffère aussi');

		// Des ventes restées en 701
		$gaps = TaxReturnLib::getGaps(TaxReturnLib::compute([
			'70100000' => -500.0,
			'51200000' => 500.0,
		]), []);

		$this->assertEquals(500, $gaps['sales']);
		$this->assertEquals([], $gaps['balance'], 'CE reprend le résultat, le bilan est équilibré');
		$this->assertEquals(['sales'], $this->getNatures($gaps));

		// Un rabais resté en 709, sans aucune vente en 701 : l'écart vaut le rabais, négatif, comme EP le compte
		$gaps = TaxReturnLib::getGaps(TaxReturnLib::compute([
			'70900000' => 16.52,
			'51200000' => -16.52,
		]), []);

		$this->assertEquals(-17, $gaps['sales']);

		// Y3 et Y20 : 169 et l'impôt sur les bénéfices bloquent à part, les comptes nus et la liaison sont signalés
		$gaps = TaxReturnLib::getGaps(TaxReturnLib::compute([
			'16900000' => 120.0,
			'69500000' => 4500.0,
			'70000000' => 80.0,
			'28100000' => -900.0,
			'29400000' => -100.0,
			'18100000' => -300.0,
			'10100000' => -3400.0,
		]), []);

		$this->assertEquals(['70000000' => 80.0], $gaps['balance']['accounts'], 'balance ne nomme que le compte qu\'aucun contrôle bloquant ne nomme à part');
		$this->assertEquals([], $gaps['unclassified']);
		$this->assertEquals(['16900000' => 120.0], $gaps['bondPremium']);
		$this->assertEquals(['69500000' => 4500.0], $gaps['corporateTax']);
		$this->assertEquals(['28100000' => 'AR', '29400000' => 'AR'], $gaps['bare']);
		$this->assertEquals(['18100000' => -300.0], $gaps['liaison']);

		$gaps = TaxReturnLib::getGaps(TaxReturnLib::compute([
			'28180000' => -900.0,
			'16410000' => -300.0,
			'21800000' => 1200.0,
		]), []);

		$this->assertEquals([], $this->getNatures($gaps), 'un compte subdivisé et un emprunt ne se signalent pas');

	}

	public function testIsCase(): void {

		$this->assertTrue(TaxReturnLib::isCase('ES'), 'une case calculée');
		$this->assertTrue(TaxReturnLib::isCase('EW'), 'une case « dont »');
		$this->assertTrue(TaxReturnLib::isCase('AW'), 'une case totalisée');
		$this->assertTrue(TaxReturnLib::isCase(TaxReturnLib::UNVENTILATED_SALES), 'les ventes restées en 701');
		$this->assertFalse(TaxReturnLib::isCase('CO'), 'une case à renseigner n\'a rien à détailler');
		$this->assertFalse(TaxReturnLib::isCase('ZZ'));

	}

	public function testMonthsAndVersion(): void {

		$this->assertEquals(12, TaxReturnLib::getMonths($this->financialYear('2025-01-01', '2025-12-31')));
		$this->assertEquals(18, TaxReturnLib::getMonths($this->financialYear('2024-07-01', '2025-12-31')));
		$this->assertEquals(6, TaxReturnLib::getMonths($this->financialYear('2025-04-01', '2025-09-30')));

		$this->assertEquals(NULL, TaxReturnLib::getVersionGap($this->financialYear('2025-01-01', '2025-12-31'), TaxReturnLib::FORM_2139), 'un exercice clos en 2025 se déclare sur le formulaire de 2026');
		$this->assertEquals(NULL, TaxReturnLib::getVersionGap($this->financialYear('2024-10-01', '2025-09-30'), TaxReturnLib::FORM_2139));
		$this->assertEquals(TaxReturnLib::VERSION_BEHIND, TaxReturnLib::getVersionGap($this->financialYear('2024-01-01', '2024-12-31'), TaxReturnLib::FORM_2139));
		$this->assertEquals(TaxReturnLib::VERSION_AHEAD, TaxReturnLib::getVersionGap($this->financialYear('2026-01-01', '2026-12-31'), TaxReturnLib::FORM_2139));

		// La 2065 avec la 2033 suit le même millésime (audit du 08/12/2026, n° 11)
		$this->assertEquals(NULL, TaxReturnLib::getVersionGap($this->financialYear('2025-01-01', '2025-12-31'), TaxReturnLib::FORM_2065_2033), 'une 2033 close en 2025 se déclare sur le formulaire de 2026');
		$this->assertEquals(TaxReturnLib::VERSION_BEHIND, TaxReturnLib::getVersionGap($this->financialYear('2024-01-01', '2024-12-31'), TaxReturnLib::FORM_2065_2033));
		$this->assertEquals(TaxReturnLib::VERSION_AHEAD, TaxReturnLib::getVersionGap($this->financialYear('2026-03-01', '2026-12-31'), TaxReturnLib::FORM_2065_2033), 'un premier exercice court clos en 2026');

	}

	/**
	 * R123 : une liasse déposée se compare à la même liasse calculée aujourd'hui, case par case, sans
	 * rien signaler de ce que la comptabilité ne touche pas.
	 */
	public function testChanges(): void {

		$deposited = $this->changesData(['21540000' => 1000.0, '28154000' => -400.0], 100, NULL, 42, 'Ferme');

		$this->assertEquals(TaxReturnLib::NO_CHANGES, $this->getChanges($deposited, $deposited), 'une liasse comparée à elle-même n\'a rien changé');

		$today = $this->changesData(['21540000' => 1500.0, '28154000' => -400.0], 100, NULL, 42, 'Ferme');
		$changes = $this->getChanges($deposited, $today);

		$this->assertEquals(['deposited' => 1000, 'today' => 1500], $changes['cases']['AL'], 'la case brute qui a bougé');
		$this->assertEquals(['AL', 'AW', 'BR'], array_keys($changes['cases']), 'et les totaux qui la reprennent, rien d\'autre');
		$this->assertEquals(['AL' => 1100, 'AW' => 1100, 'BR' => 1100], $changes['net'], 'le net d\'aujourd\'hui des lignes qui ont bougé');

		$today = $this->changesData(['21540000' => 1500.0, '28154000' => -900.0], 100, NULL, 42, 'Ferme');
		$changes = $this->getChanges($deposited, $today);

		$this->assertEquals(['AL', 'AM', 'AW', 'AX', 'BR', 'BS'], array_keys($changes['cases']), 'brut et amortissement bougent tous les deux');
		$this->assertEquals([], $changes['net'], 'du même montant, le net ne bouge pas et ne se signale pas');

		$today = $this->changesData(['21540000' => 1000.0, '28154000' => -400.0], 250, 0, 42, 'Ferme');
		$changes = $this->getChanges($deposited, $today);

		$this->assertEquals(['FS' => ['deposited' => 100, 'today' => 250]], $changes['cases'], 'une case de la section B, et une case vide qui passe à zéro ne change rien (R14)');

		$today = $this->changesData(['21540000' => 1000.0, '28154000' => -400.0], 100, NULL, 43, 'Autre nom', 150);
		$changes = $this->getChanges($deposited, $today);

		$this->assertEquals([DeclarationLib::RESULT_PROFIT => ['deposited' => 42, 'today' => 43]], $changes['cases'], 'un montant de la page 1 se compare, un texte et une surface non');

	}

	/**
	 * R123 sur les annexes (« Tout comparer », décidé le 2026-09-27) : 2139-Bis, 2139-E et cadre F, une
	 * ligne présente d'un seul côté se comparant à zéro.
	 */
	public function testChangesAnnexes(): void {

		$balances = ['21540000' => 1000.0, '28154000' => -400.0];
		$deposited = $this->changesData($balances, 100, NULL, 42, 'Ferme');

		$today = $this->changesData($balances, 100, NULL, 42, 'Ferme', annexes: [
			'fixedAssets' => $this->fixedAssets(5, ['2154' => [1000, 400, 150], '2182' => [8000, 0, 1600]]),
		]);
		$changes = $this->getChanges($deposited, $today);

		$this->assertEquals([
			'2154' => ['name' => '2154 Matériel', 'cases' => [8 => ['deposited' => 0, 'today' => 150]]],
			'2182' => ['name' => '2182 Matériel de transport', 'cases' => [5 => ['deposited' => 0, 'today' => 8000], 8 => ['deposited' => 0, 'today' => 1600]]],
			'total' => ['name' => NULL, 'cases' => [5 => ['deposited' => 1000, 'today' => 9000], 8 => ['deposited' => 0, 'today' => 1750]]],
		], $changes['fixedAssets'], 'cadre D : une dotation vide qui se remplit, et une acquisition postérieure au dépôt comparée à zéro, libellé du jour');

		$this->assertEquals([], $changes['disposals'] + $changes['provisions'] + $changes['excess'] + $changes['shares'], 'les autres annexes n\'ont pas bougé');

		$today = $this->changesData($balances, 100, NULL, 42, 'Ferme', annexes: [
			'fixedAssets' => $this->fixedAssets(3, ['2154' => [1000, 400, NULL]]),
		]);
		$changes = $this->getChanges($deposited, $today);

		$this->assertEquals([5 => ['deposited' => 1000, 'today' => 0], 3 => ['deposited' => 0, 'today' => 1000]], $changes['fixedAssets']['2154']['cases'], 'la valeur brute change de colonne quand l\'assujettissement change');

		$depositedDisposal = $this->changesData($balances, 100, NULL, 42, 'Ferme', annexes: [
			'disposals' => [['type' => 'asset', 'asset' => 12, 'accountLabel' => '2154', 'description' => 'Tracteur', 'price' => NULL, 'isClassified' => FALSE]],
			'disposalTotals' => ['price' => 0, 'cases' => [FixedAssetLib::SHORT_GAIN => 0, FixedAssetLib::LONG_GAIN => 0, FixedAssetLib::SHORT_LOSS => 0, FixedAssetLib::LONG_LOSS => 0]],
		]);
		$today = $this->changesData($balances, 100, NULL, 42, 'Ferme', annexes: [
			'disposals' => [['type' => 'asset', 'asset' => 12, 'accountLabel' => '2154', 'description' => 'Tracteur', 'price' => 2500.4, 'isClassified' => TRUE, 'cases' => [FixedAssetLib::SHORT_GAIN => 1900, FixedAssetLib::LONG_GAIN => 0, FixedAssetLib::SHORT_LOSS => 0, FixedAssetLib::LONG_LOSS => 0]]],
			'disposalTotals' => ['price' => 2500, 'cases' => [FixedAssetLib::SHORT_GAIN => 1900, FixedAssetLib::LONG_GAIN => 0, FixedAssetLib::SHORT_LOSS => 0, FixedAssetLib::LONG_LOSS => 0]],
		]);
		$changes = $this->getChanges($depositedDisposal, $today);

		$this->assertEquals([
			'asset-12' => ['name' => '2154 Tracteur', 'cases' => [11 => ['deposited' => 0, 'today' => 2500], 12 => ['deposited' => 0, 'today' => 1900]]],
			'total' => ['name' => NULL, 'cases' => [11 => ['deposited' => 0, 'today' => 2500], 12 => ['deposited' => 0, 'today' => 1900]]],
		], $changes['disposals'], 'cadre E : une cession à classer au dépôt, classée aujourd\'hui, par colonne de l\'imprimé');

		$today = $this->changesData($balances, 100, NULL, 42, 'Ferme', annexes: [
			'provisions' => ['lines' => [ProvisionLib::EXCESS => ['cases' => ['start' => 0, 'dotation' => 300, 'recovery' => 0, 'end' => 300]]], 'total' => ['start' => 0, 'dotation' => 300, 'recovery' => 0, 'end' => 300]],
			'excess' => ['categories' => [ProvisionLib::TECHNICAL => ['cases' => ['dotation' => 300, 'recovery' => 0]]], 'total' => ['dotation' => 300, 'recovery' => 0]],
		]);
		$changes = $this->getChanges($deposited, $today);

		$this->assertEquals([ProvisionLib::EXCESS, 'total'], array_keys($changes['provisions']), '2139-E, cadre A : la ligne et le total');
		$this->assertEquals(['dotation' => ['deposited' => 0, 'today' => 300], 'end' => ['deposited' => 0, 'today' => 300]], $changes['provisions'][ProvisionLib::EXCESS]['cases']);
		$this->assertEquals(['dotation' => ['deposited' => 0, 'today' => 300]], $changes['excess'][ProvisionLib::TECHNICAL]['cases'], '2139-E, cadre B');

		$today = $this->changesData($balances, 100, NULL, 42, 'Ferme', annexes: [
			'associates' => [1 => 60, 2 => 40],
		]);
		$changes = $this->getChanges($deposited, $today);

		$this->assertEquals([
			'1' => ['name' => 'Associé 1', 'cases' => [ShareLib::RESULT => ['deposited' => 100, 'today' => 60]]],
			'2' => ['name' => 'Associé 2', 'cases' => [ShareLib::RESULT => ['deposited' => 0, 'today' => 40]]],
		], $changes['shares'], 'cadre F : la part qui baisse, et l\'associé ajouté après le dépôt, nommé du jour ; le total ne bouge pas');

		// e7 : avec des signes opposés, le total net signé irait de 6 000 à 5 000 sous le bénéfice, qui n'a pas bougé
		$deposited = $this->changesData($balances, 100, NULL, 42, 'Ferme', annexes: ['associates' => [1 => 10000, 2 => -4000]]);
		$today = $this->changesData($balances, 100, NULL, 42, 'Ferme', annexes: ['associates' => [1 => 10000, 2 => -5000]]);
		$changes = $this->getChanges($deposited, $today);

		$this->assertEquals(
			['name' => NULL, 'cases' => [ShareLib::RESULT_TOTALS[ShareLib::DEFICIT] => ['deposited' => 4000, 'today' => 5000]]],
			$changes['shares']['total'],
			'cadre F : seul le total de la sous-colonne déficit a bougé'
		);

	}

	private function getChanges(array $deposited, array $today): array {
		return TaxReturnLib::getChanges($deposited, $deposited['descriptions'], $today, $today['descriptions']);
	}

	private function fixedAssets(int $column, array $rows): array {

		$cases = ['gross' => 0, 'previous' => 0, 'dotation' => 0];

		foreach($rows as $accountLabel => [$gross, $previous, $dotation]) {
			$rows[$accountLabel] = ['cases' => ['gross' => $gross, 'previous' => $previous, 'dotation' => $dotation]];
			$cases['gross'] += $gross;
			$cases['previous'] += (int)$previous;
			$cases['dotation'] += (int)$dotation;
		}

		return ['column' => $column, 'rows' => $rows, 'cases' => $cases];

	}

	/**
	 * Une liasse réduite à ce que lit getChanges(). Les annexes par défaut portent une immobilisation,
	 * des provisions nulles et un associé qui reçoit tout le résultat.
	 */
	private function changesData(array $balances, int $fs, ?int $fn, int $resultProfit, string $name, int $area = 100, array $annexes = []): array {

		$zeros = ['start' => 0, 'dotation' => 0, 'recovery' => 0, 'end' => 0];
		$shares = $annexes['associates'] ?? [1 => 100];

		$cAssociate = new \Collection();
		$associates = [];
		$resultTotals = [ShareLib::PROFIT => NULL, ShareLib::DEFICIT => NULL];

		foreach($shares as $associate => $result) {
			$column = ($result < 0) ? ShareLib::DEFICIT : ShareLib::PROFIT;
			$resultTotals[$column] = ($resultTotals[$column] ?? 0) + abs($result);
			$cAssociate[$associate] = new Associate(['id' => $associate, 'type' => Associate::LEGAL, 'legalName' => 'Associé '.$associate]);
			$associates[$associate] = [
				ShareLib::RESULT => ['value' => $result],
				ShareLib::INCOME => ['value' => 0],
				ShareLib::CREDIT => ['value' => NULL],
				ShareLib::LONG_GAIN => ['value' => 0],
			];
		}

		return $annexes + [
			'taxReturn' => TaxReturnLib::compute($balances),
			'result' => [
				'cases' => [
					'FS' => ['value' => $fs],
					'FN' => ['value' => $fn],
					'HB' => ['value' => $area],
				],
			],
			'declaration' => [
				'cases' => [
					DeclarationLib::NAME => ['value' => $name],
					DeclarationLib::RESULT_PROFIT => ['value' => $resultProfit],
				],
			],
			'fixedAssets' => $this->fixedAssets(5, ['2154' => [1000, 400, NULL]]),
			'disposals' => [],
			'disposalTotals' => ['price' => 0, 'cases' => [FixedAssetLib::SHORT_GAIN => 0, FixedAssetLib::LONG_GAIN => 0, FixedAssetLib::SHORT_LOSS => 0, FixedAssetLib::LONG_LOSS => 0]],
			'provisions' => ['lines' => [ProvisionLib::EXCESS => ['cases' => $zeros]], 'total' => $zeros],
			'excess' => ['categories' => [ProvisionLib::TECHNICAL => ['cases' => ['dotation' => 0, 'recovery' => 0]]], 'total' => ['dotation' => 0, 'recovery' => 0]],
			'shares' => [
				'associates' => $associates,
				'totals' => [ShareLib::RESULT => array_sum($shares), ShareLib::INCOME => 0, ShareLib::CREDIT => NULL, ShareLib::LONG_GAIN => 0],
				'resultColumns' => ['totals' => $resultTotals],
			],
			'cAssociate' => $cAssociate,
			'descriptions' => ['2154' => 'Matériel', '2182' => 'Matériel de transport'],
		];

	}

	private function financialYear(string $startDate, string $endDate): \financialYear\FinancialYear {
		return new \financialYear\FinancialYear(['startDate' => $startDate, 'endDate' => $endDate]);
	}

}
?>
