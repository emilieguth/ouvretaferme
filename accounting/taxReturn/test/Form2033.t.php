<?php
namespace taxReturn;

/**
 * La correspondance de la 2033 (Form2033_2026Lib), depuis des soldes posés à la main, au plan agricole
 * comme au plan général. Fonction pure, aucune requête.
 *
 * Lancement : dev/test package=taxReturn file=Form2033
 */
class Form2033Test extends \Test {

	const FORM = Form2033_2026Lib::class;

	/** S33-1, S33-11, S33-12 : les cases du bilan que la 2033 range autrement que la 2139. */
	public function testBalanceSheet(): void {

		$this->assertEquals('010', TaxReturnLib::getCase('20700000', 10.0, self::FORM), 'le fonds commercial a sa ligne');
		$this->assertEquals('012', TaxReturnLib::getCase('28070000', -10.0, self::FORM), 'son amortissement aussi');
		$this->assertEquals('014', TaxReturnLib::getCase('20100000', 10.0, self::FORM), 'les frais d\'établissement vont en autres incorporelles');
		$this->assertEquals('014', TaxReturnLib::getCase('23200000', 10.0, self::FORM), 'une incorporelle en cours aussi');
		$this->assertEquals('016', TaxReturnLib::getCase('29320000', -10.0, self::FORM), 'et sa dépréciation');
		$this->assertEquals('028', TaxReturnLib::getCase('24100000', 10.0, self::FORM), 'un bien vivant est une immobilisation corporelle');
		$this->assertEquals('030', TaxReturnLib::getCase('28410000', -10.0, self::FORM), 'son amortissement aussi');
		$this->assertEquals('050', TaxReturnLib::getCase('35510000', 10.0, self::FORM), 'les produits finis vont avec les approvisionnements');
		$this->assertEquals('060', TaxReturnLib::getCase('37000000', 10.0, self::FORM), 'les marchandises ont leur ligne');
		$this->assertEquals('052', TaxReturnLib::getCase('39100000', -10.0, self::FORM), 'la dépréciation d\'un approvisionnement');
		$this->assertEquals('062', TaxReturnLib::getCase('39700000', -10.0, self::FORM), 'celle des marchandises');
		$this->assertEquals('092', TaxReturnLib::getCase('48100000', 10.0, self::FORM), '481 est une charge constatée d\'avance');
		$this->assertEquals('092', TaxReturnLib::getCase('48860000', 10.0, self::FORM), '4886, charges à répartir du plan général, aussi');
		$this->assertEquals('174', TaxReturnLib::getCase('48870000', -10.0, self::FORM), '4887, produits à répartir du plan général, est un produit constaté d\'avance');
		$this->assertEquals(NULL, TaxReturnLib::getCase('16900000', 10.0, self::FORM), '169 reste hors de toute case');

		$this->assertEquals('120', TaxReturnLib::getCase('10900000', 10.0, self::FORM), '109 se déduit du capital');
		$this->assertEquals('126', TaxReturnLib::getCase('10610000', -10.0, self::FORM), 'la réserve légale');
		$this->assertEquals('130', TaxReturnLib::getCase('10640000', -10.0, self::FORM), 'les réserves réglementées');
		$this->assertEquals('132', TaxReturnLib::getCase('10620000', -10.0, self::FORM), '1062 va en autres réserves');
		$this->assertEquals('132', TaxReturnLib::getCase('10680000', -10.0, self::FORM), '1068 aussi');
		$this->assertEquals('132', TaxReturnLib::getCase('10400000', -10.0, self::FORM), 'les primes liées au capital aussi');
		$this->assertEquals('132', TaxReturnLib::getCase('10600000', -10.0, self::FORM), '106 non subdivisé aussi');
		$this->assertEquals('134', TaxReturnLib::getCase('12090000', 10.0, self::FORM), 'les acomptes sur dividendes se déduisent du report à nouveau');
		$this->assertEquals('140', TaxReturnLib::getCase('14500000', -10.0, self::FORM), 'les amortissements dérogatoires sont des provisions réglementées');
		$this->assertEquals('154', TaxReturnLib::getCase('15100000', -10.0, self::FORM), 'les provisions pour risques');
		$this->assertEquals('156', TaxReturnLib::getCase('16400000', -10.0, self::FORM), 'un emprunt');
		$this->assertEquals('156', TaxReturnLib::getCase('51900000', 10.0, self::FORM), 'un concours bancaire');

	}

	/** S33-8, S33-9, S33-10 : les tiers, selon le sens du solde de chaque compte. */
	public function testSense(): void {

		$this->assertEquals('173', TaxReturnLib::getCase('45510000', -10.0, self::FORM), 'un compte courant d\'associé créditeur');
		$this->assertEquals('173', TaxReturnLib::getCase('45520000', -10.0, self::FORM), 'un compte bloqué aussi');
		$this->assertEquals('072', TaxReturnLib::getCase('45510000', 10.0, self::FORM), 'un compte courant débiteur est une autre créance');
		$this->assertEquals('072', TaxReturnLib::getCase('45620000', 10.0, self::FORM), 'le capital appelé non versé aussi');
		$this->assertEquals('172', TaxReturnLib::getCase('44400000', -10.0, self::FORM), 'l\'impôt sur les sociétés dû est une dette fiscale');
		$this->assertEquals('072', TaxReturnLib::getCase('44400000', 10.0, self::FORM), 'l\'impôt versé en trop est une créance');
		$this->assertEquals('172', TaxReturnLib::getCase('44571000', -10.0, self::FORM), 'la TVA collectée est une dette fiscale');
		$this->assertEquals('166', TaxReturnLib::getCase('40100000', -10.0, self::FORM), 'un fournisseur');
		$this->assertEquals('175', TaxReturnLib::getCase('40400000', -10.0, self::FORM), 'un fournisseur d\'immobilisations va en autres dettes');
		$this->assertEquals('175', TaxReturnLib::getCase('40840000', -10.0, self::FORM), 'sa facture non parvenue aussi');
		$this->assertEquals('166', TaxReturnLib::getCase('40810000', -10.0, self::FORM), 'une facture non parvenue d\'exploitation reste un fournisseur');
		$this->assertEquals('064', TaxReturnLib::getCase('40910000', 10.0, self::FORM), 'un acompte versé');
		$this->assertEquals('068', TaxReturnLib::getCase('41100000', 10.0, self::FORM), 'un client');
		$this->assertEquals('164', TaxReturnLib::getCase('41910000', -10.0, self::FORM), 'un acompte reçu');
		$this->assertEquals('084', TaxReturnLib::getCase('51200000', 10.0, self::FORM), 'une banque débitrice');
		$this->assertEquals('156', TaxReturnLib::getCase('51200000', -10.0, self::FORM), 'une banque créditrice');

	}

	/** S33-2 à S33-8, S33-15, S33-16 : le compte de résultat, au plan agricole. */
	public function testResult(): void {

		$this->assertEquals('210', TaxReturnLib::getCase('70700000', -10.0, self::FORM), 'les ventes de marchandises');
		$this->assertEquals('210', TaxReturnLib::getCase('70970000', 10.0, self::FORM), 'et leurs rabais');
		$this->assertEquals('214', TaxReturnLib::getCase('70110000', -10.0, self::FORM), 'les produits végétaux sont une production vendue de biens');
		$this->assertEquals('214', TaxReturnLib::getCase('70900000', 10.0, self::FORM), '709 non subdivisé aussi');
		$this->assertEquals('218', TaxReturnLib::getCase('70420000', -10.0, self::FORM), 'un contrat d\'intégration est un service');
		$this->assertEquals('218', TaxReturnLib::getCase('70800000', -10.0, self::FORM), 'les activités annexes aussi');
		$this->assertEquals('222', TaxReturnLib::getCase('71330000', -10.0, self::FORM), 'la production stockée');
		$this->assertEquals('224', TaxReturnLib::getCase('71210000', -10.0, self::FORM), 'la variation des reproducteurs immobilisés va en production immobilisée');
		$this->assertEquals('226', TaxReturnLib::getCase('74700000', -10.0, self::FORM), 'la quote-part de subvention d\'investissement est une subvention d\'exploitation');
		$this->assertEquals('230', TaxReturnLib::getCase('73000000', -10.0, self::FORM), 'l\'autoconsommation est un autre produit');
		$this->assertEquals('234', TaxReturnLib::getCase('60700000', 10.0, self::FORM), 'les achats de marchandises');
		$this->assertEquals('236', TaxReturnLib::getCase('60362000', 10.0, self::FORM), 'la variation des animaux achetés pour la revente');
		$this->assertEquals('236', TaxReturnLib::getCase('60361000', 10.0, self::FORM), 'la variation des marchandises à revendre du plan agricole');
		$this->assertEquals('236', TaxReturnLib::getCase('60360000', 10.0, self::FORM), '6036 non subdivisé, dont les deux sous-comptes sont des marchandises');
		$this->assertEquals('240', TaxReturnLib::getCase('60310000', 10.0, self::FORM), 'la variation des approvisionnements');
		$this->assertEquals('238', TaxReturnLib::getCase('60117000', 10.0, self::FORM), '60117 est un approvisionnement');
		$this->assertEquals('242', TaxReturnLib::getCase('60610000', 10.0, self::FORM), 'l\'énergie est une charge externe');
		$this->assertEquals('250', TaxReturnLib::getCase('64400000', 10.0, self::FORM), 'la rémunération du dirigeant');
		$this->assertEquals('252', TaxReturnLib::getCase('64600000', 10.0, self::FORM), 'ses cotisations');
		$this->assertEquals('254', TaxReturnLib::getCase('68112000', 10.0, self::FORM), 'une dotation aux amortissements');
		$this->assertEquals('254', TaxReturnLib::getCase('68100000', 10.0, self::FORM), '681 non subdivisé aussi');
		$this->assertEquals('256', TaxReturnLib::getCase('68170000', 10.0, self::FORM), 'une dotation aux dépréciations');
		$this->assertEquals('256', TaxReturnLib::getCase('68900000', 10.0, self::FORM), 'les engagements à réaliser aussi');
		$this->assertEquals('262', TaxReturnLib::getCase('69100000', 10.0, self::FORM), 'la participation des salariés');
		$this->assertEquals('306', TaxReturnLib::getCase('69510000', 10.0, self::FORM), 'l\'impôt sur les sociétés');
		$this->assertEquals('306', TaxReturnLib::getCase('69900000', -10.0, self::FORM), 'le report en arrière du déficit le minore');

	}

	/** S33-2 : 604 et 6094 changent de case avec le plan comptable, et seulement eux. */
	public function testPlan(): void {

		foreach(['60400000', '60410000', '60940000'] as $accountLabel) {
			$this->assertEquals('238', TaxReturnLib::getCase($accountLabel, 10.0, self::FORM, TRUE), $accountLabel.' est un approvisionnement au plan agricole');
			$this->assertEquals('242', TaxReturnLib::getCase($accountLabel, 10.0, self::FORM, FALSE), $accountLabel.' est une charge externe au plan général');
		}

		$this->assertEquals('238', TaxReturnLib::getCase('60117000', 10.0, self::FORM, FALSE), '60117 reste un approvisionnement au plan général');
		$this->assertEquals('ER', TaxReturnLib::getCase('60400000', 10.0), 'la 2139 garde sa case');

	}

	/**
	 * Un exercice entier : les totaux, l'équilibre du bilan, les « dont » d'un seul sens et celui qui
	 * dépend du plan.
	 */
	public function testCompute(): void {

		$balances = [
			'21500000' => 1000.0,
			'28150000' => -300.0,
			'37000000' => 200.0,
			'41100000' => 500.0,
			'44566000' => 50.0,
			'44571000' => -80.0,
			'45510000' => -400.0,
			'45580000' => 20.0,
			'51200000' => 600.0,
			'10130000' => -1000.0,
			'10610000' => -100.0,
			'10600000' => -50.0,
			'40400000' => -120.0,
			'70700000' => -900.0,
			'70110000' => -2000.0,
			'60100000' => 2165.0,
			'60400000' => 300.0,
			'62810000' => 40.0,
			'62840000' => 10.0,
			'69500000' => 100.0,
			'71210000' => -20.0,
			'73000000' => -15.0,
		];

		$agricultural = TaxReturnLib::compute($balances, formClass: self::FORM, isAgriculturalPlan: TRUE);
		$cases = $agricultural['cases'];

		$this->assertEquals(2370, $cases['110'], 'l\'actif brut');
		$this->assertEquals(300, $cases['112'], 'ses amortissements');
		$this->assertEquals(70, $cases['072'], 'les autres créances portent la TVA déductible et le compte courant débiteur');
		$this->assertEquals(2935, $cases['232'], 'les produits d\'exploitation');
		$this->assertEquals(2465, $cases['238'], 'les approvisionnements, 604 compris');
		$this->assertEquals(50, $cases['242'], 'les charges externes');
		$this->assertEquals(420, $cases['270'], 'le résultat d\'exploitation');
		$this->assertEquals(320, $cases['310'], 'le bénéfice, après l\'impôt sur les sociétés');
		$this->assertEquals(320, $cases['136'], 'le résultat du bilan est celui du compte de résultat');
		$this->assertEquals(1470, $cases['142'], 'les capitaux propres');
		$this->assertEquals(600, $cases['176'], 'les dettes');
		$this->assertEquals(2070, $cases['180'], 'le passif');
		$this->assertEquals(2070, $agricultural['net']['110'], 'l\'actif net égale le passif');
		$this->assertEquals(80, $cases['169'], '169 ne lit que la TVA créditrice');
		$this->assertEquals(20, $cases['199'], '199 ne lit que le compte courant débiteur');
		$this->assertEquals(50, $cases['260'], '6281 et 6284 sont des cotisations au plan agricole');

		$gaps = TaxReturnLib::getGaps($agricultural, [], self::FORM);

		$this->assertEquals([], $gaps['balance'], 'le bilan est équilibré');
		$this->assertEquals(['10600000' => '132'], $gaps['bare'], '106 non subdivisé demande sa ventilation');
		$this->assertEquals([], $gaps['corporateTax'], 'l\'impôt sur les sociétés ne bloque pas');
		$this->assertEquals([], $gaps['unclassified'], 'aucun compte non classé');
		$this->assertEquals(0, $gaps['sales'], 'la 2033 ne ventile pas les ventes');

		$general = TaxReturnLib::compute($balances, formClass: self::FORM, isAgriculturalPlan: FALSE)['cases'];

		$this->assertEquals(2165, $general['238'], 'au plan général, 604 quitte les approvisionnements');
		$this->assertEquals(350, $general['242'], 'pour les charges externes');
		$this->assertEquals(2515, $general['264'], 'sans changer les charges d\'exploitation');
		$this->assertEquals(40, $general['260'], '6284 n\'est pas une cotisation au plan général');

	}

}
?>
