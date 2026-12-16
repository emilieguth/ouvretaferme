<?php
namespace taxReturn;

/**
 * L'impôt sur les sociétés de la 2033 (CorporateTaxLib) : les deux taux, le plafond proratisé, les conditions du taux
 * réduit, ce qui empêche le calcul, le solde, sa date limite et les acomptes de l'exercice suivant, depuis des valeurs
 * posées à la main. Les acomptes versés se lisent dans les écritures (TaxReturnLib::getCorporateTaxPaid()), sur
 * l'exercice 2026 de F5 (`FixtureLib`), où chaque cas pose ses pièces dans la transaction d'AccountingTest : aucune
 * écriture de F5 ne porte le compte 444, ce que le test prouve avant de poser les siennes.
 *
 * Lancement : dev/test package=taxReturn file=CorporateTax
 */
class CorporateTaxTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** 15 % jusqu'au plafond, 25 % au-delà, puis le solde après acomptes et crédits. */
	public function testRates(): void {

		$corporateTax = $this->compute(100000, paid: 5000, credits: 1000);

		$this->assertEquals(TRUE, $corporateTax['isComputed'], 'calculé');
		$this->assertEquals(TRUE, $corporateTax['isReduced'], 'les trois conditions se lisent');
		$this->assertEquals([
			CorporateTaxLib::REDUCED_BASE => 42500,
			CorporateTaxLib::REDUCED => 6375,
			CorporateTaxLib::NORMAL_BASE => 57500,
			CorporateTaxLib::NORMAL => 14375,
			CorporateTaxLib::TOTAL => 20750,
			CorporateTaxLib::PAID => 5000,
			CorporateTaxLib::CREDITS => 1000,
			CorporateTaxLib::BALANCE => 14750,
			CorporateTaxLib::EXCESS => 0,
		], $corporateTax['cases'], '42 500 € à 15 %, le reste à 25 %, le solde après acomptes et crédits');

		$corporateTax = $this->compute(30000, paid: 6000);

		$this->assertEquals([30000, 4500, 0, 0], [$corporateTax['cases'][CorporateTaxLib::REDUCED_BASE], $corporateTax['cases'][CorporateTaxLib::REDUCED], $corporateTax['cases'][CorporateTaxLib::NORMAL_BASE], $corporateTax['cases'][CorporateTaxLib::NORMAL]], 'sous le plafond, tout à 15 %');
		$this->assertEquals([0, 1500], [$corporateTax['cases'][CorporateTaxLib::BALANCE], $corporateTax['cases'][CorporateTaxLib::EXCESS]], 'des acomptes plus grands que l\'impôt font un excédent, en positif, et aucun solde à payer');

		$corporateTax = $this->compute(30000, paid: 4000, credits: 500);

		$this->assertEquals([0, 0], [$corporateTax['cases'][CorporateTaxLib::BALANCE], $corporateTax['cases'][CorporateTaxLib::EXCESS]], 'des acomptes et des crédits égaux à l\'impôt ne laissent ni solde ni excédent');

		$corporateTax = $this->compute(1001);

		$this->assertEquals(150, $corporateTax['cases'][CorporateTaxLib::REDUCED], 'l\'impôt s\'arrondit à l\'euro le plus proche');

	}

	/** Une condition qui tombe fait passer tout le bénéfice à 25 %, et dit laquelle. */
	public function testConditions(): void {

		$this->assertEquals(TRUE, $this->compute(100000, turnover: 10000000)['isReduced'], '10 000 000 € de chiffre d\'affaires restent au taux réduit');

		$corporateTax = $this->compute(100000, turnover: 10000001);

		$this->assertEquals(['turnover' => FALSE, 'paidUp' => TRUE, 'natural' => TRUE], $corporateTax['conditions'], 'le chiffre d\'affaires tombe');
		$this->assertEquals([0, 0, 100000, 25000, 25000], [
			$corporateTax['cases'][CorporateTaxLib::REDUCED_BASE],
			$corporateTax['cases'][CorporateTaxLib::REDUCED],
			$corporateTax['cases'][CorporateTaxLib::NORMAL_BASE],
			$corporateTax['cases'][CorporateTaxLib::NORMAL],
			$corporateTax['cases'][CorporateTaxLib::TOTAL],
		], 'tout à 25 %');

		$corporateTax = $this->compute(100000, isPaidUp: FALSE);

		$this->assertEquals(['turnover' => TRUE, 'paidUp' => FALSE, 'natural' => TRUE], $corporateTax['conditions'], 'le capital non libéré tombe');
		$this->assertEquals(25000, $corporateTax['cases'][CorporateTaxLib::TOTAL], 'tout à 25 %');

		$corporateTax = $this->compute(100000, cAssociate: $this->associates([Associate::NATURAL, 70, 70], [Associate::LEGAL, 30, 30]));

		$this->assertEquals(['turnover' => TRUE, 'paidUp' => TRUE, 'natural' => FALSE], $corporateTax['conditions'], 'une société associée ne compte pas dans les 75 %');
		$this->assertEquals(TRUE, $corporateTax['isComputed'], 'des parts qui font 100 % donnent le taux');
		$this->assertEquals(25000, $corporateTax['cases'][CorporateTaxLib::TOTAL], 'tout à 25 %');

		$corporateTax = $this->compute(100000, cAssociate: $this->associates([Associate::NATURAL, 80, 60], [Associate::LEGAL, 20, 40]));

		$this->assertEquals(FALSE, $corporateTax['conditions']['natural'], 'les 75 % se lisent aussi en droits aux bénéfices');

		$corporateTax = $this->compute(100000, cAssociate: $this->associates([Associate::NATURAL, 50, 50], [Associate::NATURAL, 25, 25], [Associate::LEGAL, 25, 25]));

		$this->assertEquals(TRUE, $corporateTax['isReduced'], '75 % tout juste, en deux personnes physiques');

	}

	/** Le plafond se proratise au mois et au trentième de mois, à la baisse comme à la hausse. */
	public function testCeiling(): void {

		$this->assertEquals(42500, $this->compute(100000)['ceiling'], 'douze mois');
		$this->assertEquals(30104, $this->compute(100000, startDate: '2026-01-01', endDate: '2026-09-15')['ceiling'], 'du 1er janvier au 15 septembre, 8,5 mois (BOI-IS-LIQ-20-20 § 50)');
		$this->assertEquals(49583, $this->compute(100000, startDate: '2025-11-01', endDate: '2026-12-31')['ceiling'], 'quatorze mois après une clôture au 31 octobre');
		$this->assertEquals(49111, $this->compute(100000, startDate: '2024-11-06', endDate: '2025-12-31')['ceiling'], 'treize mois et vingt-six jours, commencés en cours de mois');

		$corporateTax = $this->compute(100000, startDate: '2026-01-01', endDate: '2026-09-15');

		$this->assertEquals([30104, 4516, 69896, 17474], [
			$corporateTax['cases'][CorporateTaxLib::REDUCED_BASE],
			$corporateTax['cases'][CorporateTaxLib::REDUCED],
			$corporateTax['cases'][CorporateTaxLib::NORMAL_BASE],
			$corporateTax['cases'][CorporateTaxLib::NORMAL],
		], 'le taux réduit s\'arrête au plafond proratisé');

	}

	/** Une année civile sans bilan coupe l'impôt au 31 décembre, ce que la comptabilité ne sait pas faire. */
	public function testSinglePeriod(): void {

		$this->assertEquals([CorporateTaxLib::CALENDAR_YEAR], $this->compute(100000, startDate: '2025-01-01', endDate: '2026-02-28')['reasons'], 'commencé un 1er janvier et fini l\'année suivante, 2025 n\'a peut-être pas de bilan');
		$this->assertEquals([CorporateTaxLib::CALENDAR_YEAR], $this->compute(100000, startDate: '2024-11-01', endDate: '2026-01-31')['reasons'], 'trois années civiles, celle du milieu sans bilan');
		$this->assertEquals([CorporateTaxLib::CALENDAR_YEAR], $this->compute(0, startDate: '2025-01-01', endDate: '2026-02-28')['reasons'], 'une période qui peut être bénéficiaire sous un exercice déficitaire');

		$corporateTax = $this->compute(100000, startDate: '2025-01-01', endDate: '2026-02-28');

		$this->assertEquals([FALSE, NULL, NULL], [$corporateTax['isComputed'], $corporateTax['cases'][CorporateTaxLib::TOTAL], $corporateTax['instalments']], 'ni impôt ni acomptes');

		$this->assertEquals([], $this->compute(100000, startDate: '2025-07-01', endDate: '2026-06-30')['reasons'], 'un exercice décalé suit la clôture de son précédent, la veille de son début');
		$this->assertEquals([], $this->compute(100000, startDate: '2024-11-06', endDate: '2025-12-31')['reasons'], 'une société existante a clos en 2024, une société nouvelle déclare en une seule période');

	}

	/** Sans associés, ou avec des parts qui ne disent pas les 75 %, le taux ne se connaît pas. */
	public function testAssociates(): void {

		$corporateTax = $this->compute(100000, cAssociate: new \Collection());

		$this->assertEquals([FALSE, [CorporateTaxLib::ASSOCIATES_MISSING]], [$corporateTax['isComputed'], $corporateTax['reasons']], 'sans associés');
		$this->assertEquals([5000, NULL], [$corporateTax['cases'][CorporateTaxLib::PAID], $corporateTax['cases'][CorporateTaxLib::BALANCE]], 'les acomptes se lisent, le solde ne se calcule pas');

		$corporateTax = $this->compute(0, cAssociate: new \Collection());

		$this->assertEquals([TRUE, 0], [$corporateTax['isComputed'], $corporateTax['cases'][CorporateTaxLib::TOTAL]], 'une base nulle n\'a pas besoin du taux');

		$this->assertEquals([CorporateTaxLib::SHARES_OVER], $this->compute(100000, cAssociate: $this->associates([Associate::NATURAL, 60, 50], [Associate::NATURAL, 50, 50]))['reasons'], 'un capital qui dépasse 100 %');
		$this->assertEquals([CorporateTaxLib::SHARES_OVER], $this->compute(100000, cAssociate: $this->associates([Associate::NATURAL, 50, 60], [Associate::NATURAL, 50, 50]))['reasons'], 'des droits aux bénéfices qui dépassent 100 %');
		$this->assertEquals([CorporateTaxLib::SHARES_INCOMPLETE], $this->compute(100000, cAssociate: $this->associates([Associate::NATURAL, 60, 60]))['reasons'], 'il manque 40 %, peut-être des personnes physiques');
		$this->assertEquals([CorporateTaxLib::SHARES_INCOMPLETE], $this->compute(100000, cAssociate: $this->associates([Associate::NATURAL, 100, 70]))['reasons'], 'il manque 30 % des droits aux bénéfices');

		$corporateTax = $this->compute(100000, cAssociate: $this->associates([Associate::NATURAL, 80, 80]));

		$this->assertEquals([TRUE, TRUE, TRUE], [$corporateTax['isComputed'], $corporateTax['isReduced'], $corporateTax['isSharesIncomplete']], 'il manque 20 %, mais les personnes physiques saisies atteignent déjà 75 %');

		$corporateTax = $this->compute(100000, cAssociate: $this->associates([Associate::NATURAL, 60, 60], [Associate::LEGAL, 40, 20]));

		$this->assertEquals([TRUE, FALSE, TRUE, 25000], [$corporateTax['isComputed'], $corporateTax['isReduced'], $corporateTax['isSharesIncomplete'], $corporateTax['cases'][CorporateTaxLib::TOTAL]], 'le capital complet en laisse 40 % à une société, le taux réduit est exclu quels que soient les droits aux bénéfices');

		$corporateTax = $this->compute(100000, cAssociate: $this->associates([Associate::NATURAL, 60, 80], [Associate::LEGAL, 20, 20]));

		$this->assertEquals([FALSE, [CorporateTaxLib::SHARES_INCOMPLETE]], [$corporateTax['isComputed'], $corporateTax['reasons']], 'le capital incomplet peut encore revenir à des personnes physiques, que les droits aux bénéfices complets laissent à 80 %');

		$this->assertEquals(FALSE, $this->compute(100000)['isSharesIncomplete'], 'des parts complètes');

	}

	/** L'entrepreneur individuel à l'IS tient lieu d'associé unique : sans associé saisi, seul le chiffre d'affaires se lit. */
	public function testIndividualEntrepreneur(): void {

		$corporateTax = $this->compute(100000, isPaidUp: FALSE, cAssociate: new \Collection(), isCompany: FALSE);

		$this->assertEquals([TRUE, [], FALSE], [$corporateTax['isComputed'], $corporateTax['reasons'], $corporateTax['isSharesIncomplete']], 'calculé sans associé');
		$this->assertEquals(['turnover' => TRUE, 'paidUp' => TRUE, 'natural' => TRUE], $corporateTax['conditions'], 'ni capital à libérer ni associé à compter');
		$this->assertEquals([42500, 6375, 57500, 14375, 20750], [
			$corporateTax['cases'][CorporateTaxLib::REDUCED_BASE],
			$corporateTax['cases'][CorporateTaxLib::REDUCED],
			$corporateTax['cases'][CorporateTaxLib::NORMAL_BASE],
			$corporateTax['cases'][CorporateTaxLib::NORMAL],
			$corporateTax['cases'][CorporateTaxLib::TOTAL],
		], '15 % jusqu\'au plafond, 25 % au-delà');

		$corporateTax = $this->compute(100000, turnover: 10000001, cAssociate: new \Collection(), isCompany: FALSE);

		$this->assertEquals([TRUE, ['turnover' => FALSE, 'paidUp' => TRUE, 'natural' => TRUE], 25000], [$corporateTax['isComputed'], $corporateTax['conditions'], $corporateTax['cases'][CorporateTaxLib::TOTAL]], 'le chiffre d\'affaires fait tout passer à 25 %');

	}

	/** Le solde se paie le 15 du quatrième mois qui suit la clôture, le 15 mai pour une clôture au 31 décembre. */
	public function testDeadline(): void {

		$this->assertEquals('2027-05-15', CorporateTaxLib::getDeadline('2026-12-31'), 'clôture au 31 décembre');
		$this->assertEquals('2027-01-15', CorporateTaxLib::getDeadline('2026-09-30'), 'clôture au 30 septembre');
		$this->assertEquals('2026-07-15', CorporateTaxLib::getDeadline('2026-03-31'), 'clôture au 31 mars');
		$this->assertEquals('2027-03-15', CorporateTaxLib::getDeadline('2026-11-30'), 'clôture au 30 novembre');

	}

	/** Quatre quarts de l'impôt ramené à douze mois, aux échéances que fixe la clôture. */
	public function testInstalments(): void {

		$instalments = $this->compute(100000)['instalments'];

		$this->assertEquals([TRUE, 5188, CorporateTaxLib::FIRST_UNKNOWN], [$instalments['isDue'], $instalments['quarter'], $instalments['first']], 'un quart de 20 750 €, et le premier avant la déclaration, sur un impôt précédent inconnu');
		$this->assertEquals([
			['date' => '2027-03-15', 'amount' => NULL],
			['date' => '2027-06-15', 'amount' => NULL],
			['date' => '2027-09-15', 'amount' => 5188],
			['date' => '2027-12-15', 'amount' => 5188],
		], $instalments['list'], 'sans l\'impôt de l\'exercice précédent, ni le premier acompte ni sa régularisation ne se connaissent');

		$this->assertEquals([3000, 7376, 5188, 5188], $this->getAmounts($this->compute(100000, annualPrevious: 12000)), 'le premier sur l\'exercice précédent, régularisé au deuxième');
		$this->assertEquals([0, 10376, 5188, 5188], $this->getAmounts($this->compute(100000, annualPrevious: 0)), 'après un exercice sans impôt, le premier se verse avec le deuxième (BOI-IS-DECLA-20-10 § 130)');
		$this->assertEquals([12500, 0, 3064, 5188], $this->getAmounts($this->compute(100000, annualPrevious: 50000)), 'un premier plus grand que la moitié se retranche aussi du troisième');
		$this->assertEquals([0, 10376, 5188, 5188], $this->getAmounts($this->compute(100000, annualPrevious: 3000)), 'un impôt précédent de 3 000 € dispense du premier, que le deuxième régularise (BOI-IS-DECLA-20-10 § 370)');
		$this->assertEquals([750, 9626, 5188, 5188], $this->getAmounts($this->compute(100000, annualPrevious: 3001)), 'à 3 001 €, le premier est dû');

		$corporateTax = $this->compute(100000, isPreviousIncomeTax: TRUE);

		$this->assertEquals(CorporateTaxLib::FIRST_INCOME_TAX, $corporateTax['instalments']['first'], 'après un exercice à l\'impôt sur le revenu');
		$this->assertEquals([0, 10376, 5188, 5188], $this->getAmounts($corporateTax), 'premier exercice à l\'impôt sur les sociétés : rien au premier acompte, la moitié au deuxième (BOI-IS-DECLA-20-30 § 10)');
		$this->assertEquals(CorporateTaxLib::FIRST_PREVIOUS, $this->compute(100000, annualPrevious: 12000)['instalments']['first'], 'sur l\'impôt de l\'exercice précédent');
		$this->assertEquals(NULL, $this->compute(100000, startDate: '2025-06-01', endDate: '2026-05-31', isPreviousIncomeTax: TRUE)['instalments']['first'], 'un premier acompte qui suit la déclaration se calcule sur l\'exercice, quel que soit le précédent');

		$instalments = $this->compute(100000, startDate: '2025-06-01', endDate: '2026-05-31', annualPrevious: 12000)['instalments'];

		$this->assertEquals(NULL, $instalments['first'], 'clôture au 31 mai : le premier acompte suit la déclaration, due le 31 août');
		$this->assertEquals([
			['date' => '2026-09-15', 'amount' => 5188],
			['date' => '2026-12-15', 'amount' => 5188],
			['date' => '2027-03-15', 'amount' => 5188],
			['date' => '2027-06-15', 'amount' => 5188],
		], $instalments['list'], 'clôture du 20 mai au 19 août, premier acompte au 15 septembre');

		$this->assertEquals(['2026-12-15', TRUE], $this->getFirst($this->compute(100000, startDate: '2025-10-01', endDate: '2026-09-30')), 'clôture au 30 septembre, premier au 15 décembre, avant la déclaration due le 31 décembre');
		$this->assertEquals(['2026-12-15', TRUE], $this->getFirst($this->compute(100000, startDate: '2025-11-20', endDate: '2026-11-19')), 'le 19 novembre ferme encore la tranche du 15 décembre');
		$this->assertEquals(['2027-03-15', FALSE], $this->getFirst($this->compute(100000, startDate: '2025-11-21', endDate: '2026-11-20')), 'le 20 novembre ouvre celle du 15 mars, après la déclaration due le 20 février');
		$this->assertEquals(['2026-03-15', TRUE], $this->getFirst($this->compute(100000, startDate: '2025-02-20', endDate: '2026-02-19')), 'le 19 février ferme encore la tranche du 15 mars, avant la déclaration due le 19 mai');
		$this->assertEquals(['2026-06-15', FALSE], $this->getFirst($this->compute(100000, startDate: '2025-02-21', endDate: '2026-02-20')), 'le 20 février ouvre celle du 15 juin, après la déclaration due le 20 mai');
		$this->assertEquals(['2026-06-15', TRUE], $this->getFirst($this->compute(100000, startDate: '2025-05-20', endDate: '2026-05-19')), 'le 19 mai ferme encore la tranche du 15 juin, avant la déclaration due le 19 août');
		$this->assertEquals(['2026-09-15', FALSE], $this->getFirst($this->compute(100000, startDate: '2025-05-21', endDate: '2026-05-20')), 'le 20 mai ouvre celle du 15 septembre, après la déclaration due le 20 août');
		$this->assertEquals(['2026-09-15', TRUE], $this->getFirst($this->compute(100000, startDate: '2025-08-20', endDate: '2026-08-19')), 'le 19 août ferme encore la tranche du 15 septembre, avant la déclaration due le 19 novembre');
		$this->assertEquals(['2026-12-15', FALSE], $this->getFirst($this->compute(100000, startDate: '2025-08-21', endDate: '2026-08-20')), 'le 20 août ouvre celle du 15 décembre, après la déclaration due le 20 novembre');
		$this->assertEquals(['2027-03-15', TRUE], $this->getFirst($this->compute(100000, startDate: '2025-12-16', endDate: '2026-12-15')), 'clôture au 15 décembre, premier le 15 mars, le jour même où expire le délai de déclaration : encore sur l\'exercice précédent');

		$instalments = $this->compute(100000, startDate: '2026-01-01', endDate: '2026-09-15')['instalments'];

		$this->assertEquals(7761, $instalments['quarter'], 'sur 8,5 mois, l\'impôt de 21 990 € ramené à douze mois fait 31 045 €');

	}

	/** Aucun acompte après un exercice sans bénéfice, ni quand l'impôt n'excède pas 3 000 €. */
	public function testNoInstalment(): void {

		$this->assertEquals(['isDue' => FALSE, 'reason' => CorporateTaxLib::NO_PROFIT], $this->compute(0, annualPrevious: 0)['instalments'], 'sans bénéfice, après un exercice sans impôt');
		$this->assertEquals(['isDue' => FALSE, 'reason' => CorporateTaxLib::BELOW_THRESHOLD], $this->compute(20000, annualPrevious: 3000)['instalments'], '3 000 € tout juste, après un impôt qui dispense aussi du premier');
		$this->assertEquals(['isDue' => FALSE, 'reason' => CorporateTaxLib::NO_PROFIT], $this->compute(0, isPreviousIncomeTax: TRUE)['instalments'], 'sans bénéfice, après un exercice à l\'impôt sur le revenu');
		$this->assertEquals(['isDue' => FALSE, 'reason' => CorporateTaxLib::NO_PROFIT], $this->compute(0, startDate: '2025-06-01', endDate: '2026-05-31', annualPrevious: 12000)['instalments'], 'sans bénéfice, le premier acompte suivant la déclaration');
		$this->assertEquals(TRUE, $this->compute(20004, annualPrevious: 0)['instalments']['isDue'], '3 001 €');

		$instalments = $this->compute(0, annualPrevious: 12000)['instalments'];

		$this->assertEquals([TRUE, CorporateTaxLib::NO_PROFIT, CorporateTaxLib::FIRST_PREVIOUS], [$instalments['isDue'], $instalments['reason'], $instalments['first']], 'sans bénéfice, le premier acompte reste dû sur l\'exercice précédent (article 359 de l\'annexe III au CGI)');
		$this->assertEquals([3000, 0, 0, 0], $this->getAmounts(['instalments' => $instalments]), 'et sa régularisation ne reprend rien');
		$instalments = $this->compute(20000, annualPrevious: 12000)['instalments'];

		$this->assertEquals([TRUE, CorporateTaxLib::BELOW_THRESHOLD], [$instalments['isDue'], $instalments['reason']], 'sous 3 000 €, le premier acompte reste dû et se déduira du solde, sans la dispense du déficit');
		$this->assertEquals([3000, 0, 0, 0], $this->getAmounts(['instalments' => $instalments]), 'de même sous 3 000 €');

		$instalments = $this->compute(0)['instalments'];

		$this->assertEquals([TRUE, CorporateTaxLib::FIRST_UNKNOWN], [$instalments['isDue'], $instalments['first']], 'sans bénéfice, un impôt précédent inconnu laisse le premier acompte possible');
		$this->assertEquals([NULL, 0, 0, 0], $this->getAmounts(['instalments' => $instalments]), 'seul le premier ne se connaît pas');

	}

	/** Un solde en 109, 1011, 1012, 1014 ou 4562 dit un capital non libéré, un 101 nu se signale. */
	public function testPaidUp(): void {

		$this->assertEquals(TRUE, CorporateTaxLib::isPaidUp(['10130000' => -10000.0, '512' => 10000.0]), 'capital appelé et versé');
		$this->assertEquals(FALSE, CorporateTaxLib::isPaidUp(['10120000' => -2000.0]), 'capital appelé non versé');
		$this->assertEquals(FALSE, CorporateTaxLib::isPaidUp(['10110000' => -2000.0]), 'capital non appelé');
		$this->assertEquals(FALSE, CorporateTaxLib::isPaidUp(['109' => 2000.0]), 'actionnaires, capital souscrit non appelé');
		$this->assertEquals(FALSE, CorporateTaxLib::isPaidUp(['10140000' => -2000.0]), 'capital appelé non versé du plan agricole');
		$this->assertEquals(FALSE, CorporateTaxLib::isPaidUp(['45620000' => 2000.0]), 'apporteurs, capital appelé non versé du plan général');
		$this->assertEquals(FALSE, CorporateTaxLib::isPaidUp(['45625000' => 2000.0]), 'et ses sous-comptes');

		$this->assertEquals(['10100000'], CorporateTaxLib::getCapitalUnsubdivided(['10100000' => -10000.0, '10130000' => -5000.0, '512' => 10000.0]), 'seul le 101 nu qui porte un solde');

	}

	/** L'écart avec le 695 se dit à partir d'un euro, et un 695 vide se tait. */
	public function testBookedGap(): void {

		$corporateTax = $this->compute(100000);

		$this->assertEquals([], CorporateTaxLib::getBookedGap(['69500000' => 20750.4], $corporateTax), 'l\'impôt comptabilisé');
		$this->assertEquals(['booked' => 20000, 'computed' => 20750], CorporateTaxLib::getBookedGap(['69500000' => 15000.0, '69510000' => 5000.0], $corporateTax), 'un 695 avec ses sous-comptes, qui s\'écarte');
		$this->assertEquals([], CorporateTaxLib::getBookedGap(['512' => 1000.0], $corporateTax), 'un 695 vide');
		$this->assertEquals([], CorporateTaxLib::getBookedGap(['69500000' => 15000.0], $this->compute(100000, cAssociate: new \Collection())), 'un impôt non calculé');

	}

	/** Les acomptes versés : les débits du 444 payés en trésorerie, moins la dette d'impôt d'ouverture. */
	public function testPaid(): void {

		$eFinancialYear = $this->financialYearByYear('2026');

		$this->assertEquals(0, TaxReturnLib::getCorporateTaxPaid($eFinancialYear), 'aucune écriture de F5 ne porte le compte 444');

		$this->createPiece([
			[\journal\Operation::DEBIT, '444', 3000.0],
			[\journal\Operation::CREDIT, '512', 3000.0],
		]);

		$this->assertEquals(3000, TaxReturnLib::getCorporateTaxPaid($eFinancialYear), 'un acompte payé par la banque');

		$this->createPiece([
			[\journal\Operation::DEBIT, '444', 500.0],
			[\journal\Operation::CREDIT, '699', 500.0],
		]);

		$this->createPiece([
			[\journal\Operation::DEBIT, '444', 200.0],
		], hasHash: FALSE);

		$this->assertEquals(3000, TaxReturnLib::getCorporateTaxPaid($eFinancialYear), 'ni un crédit d\'impôt imputé, ni une ligne sans pièce');

		$this->createPiece([
			[\journal\Operation::DEBIT, '512', 1000.0],
			[\journal\Operation::CREDIT, '444', 1000.0],
		], isOpening: TRUE);

		$this->assertEquals(2000, TaxReturnLib::getCorporateTaxPaid($eFinancialYear), 'le solde de l\'exercice précédent, réglé dans l\'exercice, n\'est pas un acompte');

		$this->createPiece([
			[\journal\Operation::DEBIT, '512', 5000.0],
			[\journal\Operation::CREDIT, '444', 5000.0],
		], isOpening: TRUE);

		$this->assertEquals(0, TaxReturnLib::getCorporateTaxPaid($eFinancialYear), 'une dette d\'ouverture plus grande que les versements : aucun acompte');

	}

	/**
	 * La note du premier acompte nomme l'exercice précédent : ses dates quand OTF le connaît, même court, douze mois
	 * qui finissent la veille sinon.
	 */
	public function testPrevious(): void {

		$this->assertEquals(['startDate' => '2025-01-01', 'endDate' => '2025-12-31'], $this->compute(100000)['previous'], 'douze mois quand OTF ne le connaît pas');
		$this->assertEquals(['startDate' => '2024-06-01', 'endDate' => '2025-05-31'], $this->compute(100000, startDate: '2025-06-01', endDate: '2026-05-31')['previous'], 'douze mois décalés');

		$previous = ['startDate' => '2025-07-01', 'endDate' => '2025-12-31'];
		$this->assertEquals($previous, $this->compute(100000, previous: $previous)['previous'], 'un exercice précédent court, connu de OTF');

	}

	/**
	 * L'exercice précédent à l'impôt sur le revenu se lit sur son impôt, l'EARL de F5 relevant de l'IR à défaut d'un
	 * choix saisi. F5 n'est pas en bêta de l'activité annexe : aucun de ses exercices ne peut en porter une.
	 */
	public function testPreviousIncomeTax(): void {

		$eFinancialYearPrevious = $this->financialYearByYear('2025');

		$this->assertEquals([FALSE, FALSE], [$eFinancialYearPrevious->isCorporateTax(), $eFinancialYearPrevious->acceptAncillaryResult()], 'l\'exercice 2025 de F5 est à l\'IR, sans activité annexe possible');
		$this->assertEquals(TRUE, $this->getData('2026')['isPreviousIncomeTax'], 'un exercice précédent à l\'IR');
		$this->assertEquals(FALSE, $this->getData('2025')['isPreviousIncomeTax'], 'un premier exercice dans OTF, dont le précédent ne se connaît pas');
		$this->assertEquals($eFinancialYearPrevious->extracts(['startDate', 'endDate']), $this->getData('2026')['corporateTax']['previous'], 'l\'exercice précédent connu de OTF, avec ses dates');

		// build() dirait si l'impôt se choisit encore sur cet exercice : le test veut seulement un exercice précédent à
		// l'IS, quel que soit l'état qui en aurait permis la saisie
		\financialYear\FinancialYear::model()->update($eFinancialYearPrevious, ['incomeTax' => \financialYear\FinancialYear::IS]);

		$this->assertEquals(FALSE, $this->getData('2026')['isPreviousIncomeTax'], 'un exercice précédent à l\'IS');

	}

	private function getData(string $year): array {

		$eFinancialYear = $this->financialYearByYear($year);

		// L'identité de la liasse lit le nom et le SIRET de la structure
		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get();

		return TaxReturnLib::getData2033($eStructure, $eFinancialYear, \structure\ConfigurationLib::getHasVatByDate($eStructure, $eFinancialYear['startDate']));

	}

	/**
	 * L'impôt d'un exercice de 2026 d'une société dont deux personnes physiques détiennent tout le capital, au
	 * capital libéré, avec 500 000 € de chiffre d'affaires et 5 000 € d'acomptes, sauf ce que le cas change.
	 */
	private function compute(int $profit, string $startDate = '2026-01-01', string $endDate = '2026-12-31', int $turnover = 500000, bool $isPaidUp = TRUE, ?\Collection $cAssociate = NULL, int $paid = 5000, int $credits = 0, ?int $annualPrevious = NULL, bool $isPreviousIncomeTax = FALSE, bool $isCompany = TRUE, ?array $previous = NULL): array {

		return CorporateTaxLib::compute(
			profit: $profit,
			startDate: $startDate,
			endDate: $endDate,
			turnover: $turnover,
			isCompany: $isCompany,
			isPaidUp: $isPaidUp,
			cAssociate: $cAssociate ?? $this->associates([Associate::NATURAL, 60, 60], [Associate::NATURAL, 40, 40]),
			paid: $paid,
			credits: $credits,
			annualPrevious: $annualPrevious,
			isPreviousIncomeTax: $isPreviousIncomeTax,
			previous: $previous
		);

	}

	/**
	 * Des associés par [type, part du capital, part des bénéfices].
	 */
	private function associates(array ...$associates): \Collection {

		$cAssociate = new \Collection();

		foreach($associates as [$type, $capitalShare, $profitShare]) {
			$cAssociate[] = new Associate([
				'type' => $type,
				'capitalShare' => (float)$capitalShare,
				'profitShare' => (float)$profitShare,
			]);
		}

		return $cAssociate;

	}

	private function getAmounts(array $corporateTax): array {
		return array_column($corporateTax['instalments']['list'], 'amount');
	}

	private function getFirst(array $corporateTax): array {
		return [$corporateTax['instalments']['list'][0]['date'], $corporateTax['instalments']['first'] !== NULL];
	}

	/**
	 * Une pièce sur l'exercice 2026 de F5, une ligne par [type, compte, montant]. Sans hash, la ligne n'appartient à
	 * aucune pièce.
	 */
	private function createPiece(array $lines, bool $hasHash = TRUE, bool $isOpening = FALSE): void {

		$hash = $hasHash ? \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE) : NULL;

		foreach($lines as [$type, $accountNumber, $amount]) {

			$eOperation = \journal\OperationLib::createFromValues([
				'financialYear' => $this->financialYearByYear('2026')['id'],
				'date' => $isOpening ? '2026-01-01' : '2026-06-15',
				'accountNumber' => $accountNumber,
				'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
				'hash' => $hash,
				'description' => 'Acompte d\'impôt sur les sociétés',
				'type' => $type,
				'amount' => $amount,
			]);

			// L'à-nouveau naît de la clôture de l'exercice précédent, qu'aucun geste du produit ne rejoue sur une pièce
			// isolée : le décor le marque par le modèle
			if($isOpening) {
				\journal\Operation::model()->update($eOperation, ['isOpening' => TRUE]);
			}

		}

	}

}
?>
