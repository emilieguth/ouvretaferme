<?php
namespace taxReturn;

/**
 * La correspondance de la 2143 (Form2143_2026Lib), depuis des soldes posés à la main. Fonction pure, aucune requête.
 *
 * Lancement : dev/test package=taxReturn file=Form2143
 */
class Form2143Test extends \Test {

	const FORM = Form2143_2026Lib::class;

	/** N43-1 à N43-13 : les cases du bilan que la 2143 détaille là où la 2139 regroupe. */
	public function testBalanceSheet(): void {

		$this->assertEquals('AA', TaxReturnLib::getCase('10900000', 10.0, self::FORM), '109 a sa ligne à l\'actif (N43-9)');
		$this->assertEquals('AT', TaxReturnLib::getCase('24100000', 10.0, self::FORM), 'un animal reproducteur est un bien vivant');
		$this->assertEquals('AU', TaxReturnLib::getCase('28410000', -10.0, self::FORM), 'son amortissement aussi');
		$this->assertEquals('AR', TaxReturnLib::getCase('22000000', 10.0, self::FORM), 'une immobilisation mise en concession va en autres immobilisations corporelles');
		$this->assertEquals('AS', TaxReturnLib::getCase('28100000', -10.0, self::FORM), 'un amortissement sans nature de bien aussi');
		$this->assertEquals('BL', TaxReturnLib::getCase('31110000', 10.0, self::FORM), 'les approvisionnements');
		$this->assertEquals('BN', TaxReturnLib::getCase('31120000', 10.0, self::FORM), 'les animaux du stock à cycle long');
		$this->assertEquals('BR', TaxReturnLib::getCase('31130000', 10.0, self::FORM), 'à cycle court');
		$this->assertEquals('BP', TaxReturnLib::getCase('33110000', 10.0, self::FORM), 'un en-cours de cycle long');
		$this->assertEquals('BT', TaxReturnLib::getCase('33120000', 10.0, self::FORM), 'un en-cours de cycle court');
		$this->assertEquals('BL', TaxReturnLib::getCase('31100000', 10.0, self::FORM), 'un stock qui ne dit pas son cycle va en approvisionnements');
		$this->assertEquals('IE', TaxReturnLib::getCase('48100000', 10.0, self::FORM), '481 a sa ligne');
		$this->assertEquals(NULL, TaxReturnLib::getCase('48110000', 10.0, self::FORM), 'sauf 4811, non classé');
		$this->assertEquals('CO', TaxReturnLib::getCase('47600000', 10.0, self::FORM), 'un écart de conversion actif');
		$this->assertEquals('EA', TaxReturnLib::getCase('47700000', -10.0, self::FORM), 'un écart de conversion passif');

		$this->assertEquals('DA', TaxReturnLib::getCase('10130000', -10.0, self::FORM), 'le capital');
		$this->assertEquals('DE', TaxReturnLib::getCase('10630000', -10.0, self::FORM), 'les réserves statutaires');
		$this->assertEquals('DG', TaxReturnLib::getCase('10680000', -10.0, self::FORM), 'les autres réserves');
		$this->assertEquals(Form2143_2026Lib::RESULT_ACCOUNTS, TaxReturnLib::getCase('12000000', -10.0, self::FORM), 'un compte 12 se compte dans le résultat du bilan (N43-11)');
		$this->assertEquals('DP', TaxReturnLib::getCase('16400000', -10.0, self::FORM), 'un emprunt');
		$this->assertEquals('EE', TaxReturnLib::getCase('16410000', -10.0, self::FORM), 'un emprunt foncier a sa ligne (N43-13)');

	}

	/** N43-8, N43-14 à N43-16 : les tiers, selon le sens du solde de chaque compte. */
	public function testSense(): void {

		$this->assertEquals('BZ', TaxReturnLib::getCase('41100000', 10.0, self::FORM), 'un client');
		$this->assertEquals('DS', TaxReturnLib::getCase('41910000', -10.0, self::FORM), 'un acompte reçu');
		$this->assertEquals('BX', TaxReturnLib::getCase('40910000', 10.0, self::FORM), 'un acompte versé');
		$this->assertEquals('DT', TaxReturnLib::getCase('40100000', -10.0, self::FORM), 'un fournisseur');
		$this->assertEquals('DW', TaxReturnLib::getCase('40400000', -10.0, self::FORM), 'un fournisseur d\'immobilisations');
		$this->assertEquals('DU', TaxReturnLib::getCase('40200000', -10.0, self::FORM), 'un fournisseur en convention de compte courant créditeur est une dette (Q7)');
		$this->assertEquals('CB', TaxReturnLib::getCase('40200000', 10.0, self::FORM), 'débiteur, une créance');
		$this->assertEquals('CB', TaxReturnLib::getCase('41200000', 10.0, self::FORM), 'un client en convention de compte courant débiteur est une créance');
		$this->assertEquals('DU', TaxReturnLib::getCase('41200000', -10.0, self::FORM), 'créditeur, une dette (Q7)');
		$this->assertEquals('DV', TaxReturnLib::getCase('44571000', -10.0, self::FORM), 'la TVA collectée est une dette fiscale');
		$this->assertEquals('CD', TaxReturnLib::getCase('44566000', 10.0, self::FORM), 'la TVA déductible est une autre créance');
		$this->assertEquals('DX', TaxReturnLib::getCase('45510000', -10.0, self::FORM), 'un compte courant d\'associé créditeur va en autres dettes');
		$this->assertEquals('DR', TaxReturnLib::getCase('45520000', -10.0, self::FORM), 'un compte bloqué en autres dettes financières (N43-15)');
		$this->assertEquals('CH', TaxReturnLib::getCase('51200000', 10.0, self::FORM), 'une banque débitrice');
		$this->assertEquals('DQ', TaxReturnLib::getCase('51200000', -10.0, self::FORM), 'une banque créditrice');

	}

	/** N43-17 à N43-26 : le compte de résultat. */
	public function testResult(): void {

		$this->assertEquals('FC', TaxReturnLib::getCase('70110000', -10.0, self::FORM), 'les ventes de produits végétaux');
		$this->assertEquals('FF', TaxReturnLib::getCase('70120000', -10.0, self::FORM), 'de produits animaux');
		$this->assertEquals('FI', TaxReturnLib::getCase('70130000', -10.0, self::FORM), 'de produits transformés');
		$this->assertEquals('FL', TaxReturnLib::getCase('70140000', -10.0, self::FORM), 'd\'animaux');
		$this->assertEquals(TaxReturnLib::UNVENTILATED_SALES, TaxReturnLib::getCase('70100000', -10.0, self::FORM), '701 non ventilé');
		$this->assertEquals('FO', TaxReturnLib::getCase('70700000', -10.0, self::FORM), 'les autres ventes');
		$this->assertEquals('FS', TaxReturnLib::getCase('71200000', -10.0, self::FORM), 'la variation des reproducteurs immobilisés');
		$this->assertEquals('GZ', TaxReturnLib::getCase('75500000', -10.0, self::FORM), 'la quote-part de bénéfice sur opérations faites en commun (N43-22)');
		$this->assertEquals('GB', TaxReturnLib::getCase('60410000', 10.0, self::FORM), 'les achats d\'animaux, reproducteurs compris (N43-20)');
		$this->assertEquals('GC', TaxReturnLib::getCase('61300000', 10.0, self::FORM), 'les locations vont en autres charges externes');
		$this->assertEquals('GF', TaxReturnLib::getCase('64600000', 10.0, self::FORM), 'les cotisations de l\'exploitant');
		$this->assertEquals(Form2143_2026Lib::OTHER_SOCIAL_CHARGES, TaxReturnLib::getCase('64500000', 10.0, self::FORM), 'les autres charges sociales');
		$this->assertEquals('HL', TaxReturnLib::getCase('69100000', 10.0, self::FORM), 'la participation des salariés a sa ligne (N43-24)');
		$this->assertEquals('GQ', TaxReturnLib::getCase('76710000', -10.0, self::FORM), '7671 est un produit financier (N43-25)');
		$this->assertEquals('GS', TaxReturnLib::getCase('76730000', -10.0, self::FORM), 'la cession de valeurs mobilières de placement');
		$this->assertEquals('GS', TaxReturnLib::getCase('76700000', -10.0, self::FORM), '767 non subdivisé aussi');
		$this->assertEquals('GV', TaxReturnLib::getCase('66710000', 10.0, self::FORM), '6671 est une charge financière');
		$this->assertEquals('GW', TaxReturnLib::getCase('66700000', 10.0, self::FORM), '667 non subdivisé va en cessions de valeurs mobilières');
		$this->assertEquals('HE', TaxReturnLib::getCase('77500000', -10.0, self::FORM), 'un produit exceptionnel');
		$this->assertEquals('HJ', TaxReturnLib::getCase('67500000', 10.0, self::FORM), 'une charge exceptionnelle');

	}

	/** N43-25 : avant le règlement ANC 2022-06, la cession d'une immobilisation financière reste exceptionnelle. */
	public function testBeforeExceptionalClassesClosed(): void {

		$this->assertEquals('HE', TaxReturnLib::getCase('76710000', -10.0, self::FORM, hasExceptionalClassesClosed: FALSE), '7671 d\'un exercice ouvert avant 2025 est un produit exceptionnel');
		$this->assertEquals('HJ', TaxReturnLib::getCase('66710000', 10.0, self::FORM, hasExceptionalClassesClosed: FALSE), '6671 une charge exceptionnelle');
		$this->assertEquals('GS', TaxReturnLib::getCase('76730000', -10.0, self::FORM, hasExceptionalClassesClosed: FALSE), 'la cession de valeurs mobilières de placement reste financière');
		$this->assertEquals('GQ', TaxReturnLib::getCase('76800000', -10.0, self::FORM, hasExceptionalClassesClosed: FALSE), 'les autres produits financiers ne bougent pas');

		$balances = ['76710000' => -500.0, '66710000' => 300.0, '51200000' => -200.0];

		$before = TaxReturnLib::compute($balances, formClass: self::FORM, hasExceptionalClassesClosed: FALSE)['cases'];
		$after = TaxReturnLib::compute($balances, formClass: self::FORM)['cases'];

		$this->assertEquals([500, 300, 200, 0, 0], [$before['HE'], $before['HJ'], $before['HK'], $before['GQ'], $before['GV']], 'avant 2025, le résultat exceptionnel porte la cession');
		$this->assertEquals([0, 0, 500, 300], [$after['HE'], $after['HJ'], $after['GQ'], $after['GV']], 'depuis, le résultat financier');

		$this->assertEquals(FALSE, new \financialYear\FinancialYear(['startDate' => '2024-12-31'])->hasExceptionalClassesClosed(), 'un exercice ouvert la veille de la borne garde l\'ancien classement');
		$this->assertEquals(TRUE, new \financialYear\FinancialYear(['startDate' => \account\AccountSetting::EXCEPTIONAL_CLASSES_CLOSED_FROM])->hasExceptionalClassesClosed(), 'un exercice ouvert le jour de la borne prend le nouveau');

	}

	/** R7 : les codes que le Cerfa donne deux fois s'impriment sans leur préfixe. */
	public function testDoubledCodes(): void {

		$this->assertEquals('CG', TaxReturnUi::getCode(Form2143_2026Lib::OTHER_SOCIAL_CHARGES), 'les autres charges sociales du 2146');
		$this->assertEquals('GZ', TaxReturnUi::getCode('2143-GZ2'), 'une cotisation de l\'exploitant');
		$this->assertEquals('HT', TaxReturnUi::getCode('2143-HT'), 'une case à renseigner');
		$this->assertEquals('6Y', TaxReturnUi::getCode('2143-6Y'), 'un renvoi de la 2150 à renseigner');
		$this->assertEquals('2143-6A3', TaxReturnUi::getCode('2143-6A3'), 'une part au-delà d\'un an de la 2150, sans code au Cerfa');
		$this->assertEquals('A5', TaxReturnUi::getCode('2143-A5'), 'une case de la 2151, une lettre puis un chiffre');
		$this->assertEquals('WT', TaxReturnUi::getCode('2143-WT'), 'une case de la 2151');
		$this->assertEquals('KB', TaxReturnUi::getCode('2143-KB1'), 'la zone franche DOM de la 2151, dont le code est pris au 2147');
		$this->assertEquals('CG', TaxReturnUi::getCode('CG'), 'la colonne du 2144 garde son code');
		$this->assertEquals('8E', TaxReturnUi::getCode('8E'), 'une case du 2148 garde sa lettre');
		$this->assertEquals('310', TaxReturnUi::getCode('310E'), 'une case du 2033 perd la sienne');

		// Les saisies facultatives précisent la comptabilité ou un détail écrit, elles ne remplacent aucune ligne
		foreach(array_diff(Form2143_2026Lib::TO_FILL, Form2143_2026Lib::OPTIONAL) as $code) {
			$this->assertEquals(TRUE, array_key_exists($code, Form2143_2026Lib::PART_LINES), $code.' est la partie d\'une ligne');
		}

	}

	/**
	 * Un exercice entier : les totaux, le résultat du bilan avec un compte 12, l'équilibre et les renvois calculés.
	 */
	public function testCompute(): void {

		$balances = [
			'21500000' => 1000.0,
			'28150000' => -300.0,
			'31110000' => 200.0,
			'31120000' => 150.0,
			'41100000' => 500.0,
			'44566000' => 50.0,
			'44571000' => -80.0,
			'45510000' => -400.0,
			'51200000' => 580.0,
			'10130000' => -1000.0,
			'12000000' => -30.0,
			'40100000' => -120.0,
			'70110000' => -2000.0,
			'70700000' => -900.0,
			'75500000' => -50.0,
			'60100000' => 2000.0,
			'60410000' => 300.0,
			'64600000' => 100.0,
		];

		$taxReturn = TaxReturnLib::compute($balances, formClass: self::FORM);
		$cases = $taxReturn['cases'];

		$this->assertEquals(1000, $cases['BJ'], 'l\'actif immobilisé brut');
		$this->assertEquals(300, $cases['BK'], 'ses amortissements');
		$this->assertEquals(1480, $cases['CL'], 'l\'actif circulant');
		$this->assertEquals(2480, $cases['CP'], 'le total général brut');
		$this->assertEquals(2180, $taxReturn['net']['CP'], 'le total général net');
		$this->assertEquals(2900, $cases['FR'], 'les ventes');
		$this->assertEquals(2950, $cases['FY'], 'les produits d\'exploitation, quote-part de bénéfice comprise');
		$this->assertEquals(50, $cases['HS'], 'dont la quote-part, qui n\'entre dans aucun total');
		$this->assertEquals(2400, $cases['GM'], 'les charges d\'exploitation');
		$this->assertEquals(550, $cases['GN'], 'le résultat d\'exploitation');
		$this->assertEquals(550, $cases['HO'], 'le résultat de l\'exercice');
		$this->assertEquals(580, $cases['DI'], 'le résultat du bilan compte le solde du compte 12');
		$this->assertEquals(1580, $cases['DL'], 'les capitaux propres');
		$this->assertEquals(600, $cases['DZ'], 'les dettes');
		$this->assertEquals(2180, $cases['EB'], 'le total général du passif égale l\'actif net');

		$gaps = TaxReturnLib::getGaps($taxReturn, [], self::FORM);

		$this->assertEquals([], $gaps['balance'], 'le bilan est équilibré');
		$this->assertEquals([], $gaps['bare'], 'aucun compte à ventiler');
		$this->assertEquals([], $gaps['unclassified'], 'aucun compte non classé');
		$this->assertEquals(0, $gaps['sales'], 'les ventes sont ventilées');

		$bare = TaxReturnLib::getGaps(TaxReturnLib::compute(['31100000' => 10.0, '10130000' => -10.0], formClass: self::FORM), [], self::FORM)['bare'];

		$this->assertEquals(['31100000' => 'BL'], $bare, 'un stock qui ne dit pas son cycle demande sa ventilation');

	}

}
?>
