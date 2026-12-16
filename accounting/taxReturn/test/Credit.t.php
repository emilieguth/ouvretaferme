<?php
namespace taxReturn;

/**
 * La 2079-BIO et la 2069-RCI (CreditLib), sur des saisies posées à la main : aucune requête.
 *
 * Les deux GAEC de q3.md (lot-rci-bio, 2026-11-02) éprouvent le plafond du II-3 de l'article 244
 * quater L, que l'imprimé 2026 écrit autrement pour un GAEC de quatre associés ou plus.
 *
 * Lancement : dev/test package=taxReturn file=Credit
 */
class CreditTest extends \Test {

	/** Le crédit s'ouvre à 40 % des recettes certifiées, que l'utilisateur déclare. */
	public function testShare(): void {

		$credit = $this->compute([]);
		$this->assertEquals(FALSE, $credit['isBio'], 'sans part saisie, pas de crédit');
		$this->assertEquals(FALSE, $credit['isClaimed'], 'ni rien à imprimer');
		$this->assertEquals(NULL, $credit['cases'][CreditLib::RCI_BIO]['value'], 'la 2069-RCI ne reporte rien');

		$credit = $this->compute([CreditLib::SHARE => 39]);
		$this->assertEquals(FALSE, $credit['isBio'], '39 % ne suffit pas');
		$this->assertEquals([], $credit['rows'], 'aucune ligne du cadre II');

		$credit = $this->compute([CreditLib::SHARE => 40]);
		$this->assertEquals(TRUE, $credit['isBio'], '40 % ouvre le crédit');
		$this->assertEquals(4500, $credit['bio'], '4 500 €');
		$this->assertEquals(4500, $credit['cases'][CreditLib::RCI_BIO]['value'], 'que reporte la 2069-RCI');

	}

	/** Le 1er cas d'une entreprise : 4 500 €, et la saisie des aides en tête, sans numéro. */
	public function testIndividual(): void {

		$credit = $this->compute([CreditLib::SHARE => 80]);

		$this->assertEquals(['', '4', '5', '6', '7', '8', '9a'], array_column($credit['rows'], 0), 'les lignes 4 à 9a');
		$this->assertEquals(CreditLib::AIDS, $credit['rows'][0][1], 'les aides se saisissent en tête');
		$this->assertEquals(CreditLib::MINIMIS, $credit['rows'][4][1], 'les minimis en ligne 7');
		$this->assertEquals(4500, $credit['cases'][CreditLib::line('4')]['value'], 'ligne 4');
		$this->assertEquals(NULL, $credit['cases'][CreditLib::line('5')]['value'], 'ligne 5 vide, sans participation');
		$this->assertEquals(4500, $credit['cases'][CreditLib::line('9a')]['value'], 'ligne 9a');
		$this->assertEquals(TRUE, $credit['isClaimed'], 'à imprimer');

	}

	/** Le 2e cas : aides et crédit ne dépassent pas 5 000 € (II-2). */
	public function testAids(): void {

		$this->assertEquals(4500, $this->compute([CreditLib::SHARE => 100, CreditLib::AIDS => 0])['bio'], 'des aides à zéro');

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::AIDS => 500]);
		$this->assertEquals(['10', '11', '12', '13', '14', '15', '16', '17a'], array_column($credit['rows'], 0), 'les lignes 10 à 17a');
		$this->assertEquals(4500, $credit['bio'], '500 € d\'aides laissent 4 500 €');

		$this->assertEquals(4000, $this->compute([CreditLib::SHARE => 100, CreditLib::AIDS => 1000])['bio'], '1 000 € d\'aides laissent 4 000 €');
		$this->assertEquals(0, $this->compute([CreditLib::SHARE => 100, CreditLib::AIDS => 5000])['bio'], '5 000 € d\'aides ne laissent rien');
		$this->assertEquals(0, $this->compute([CreditLib::SHARE => 100, CreditLib::AIDS => 6000])['bio'], '6 000 € d\'aides ne laissent rien');

	}

	/** Le plafond de minimis de 50 000 € sur trois ans, par associé d'un GAEC. */
	public function testMinimis(): void {

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::MINIMIS => 48000]);
		$this->assertEquals(52500, $credit['cases'][CreditLib::line('8')]['value'], 'ligne 8');
		$this->assertEquals(2000, $credit['bio'], '48 000 € de minimis laissent 2 000 €');

		$this->assertEquals(0, $this->compute([CreditLib::SHARE => 100, CreditLib::MINIMIS => 50000])['bio'], 'le plafond atteint ne laisse rien');
		$this->assertEquals(2000, $this->compute([CreditLib::SHARE => 100, CreditLib::MINIMIS => 98000], TRUE, 2)['bio'], 'GAEC de deux, 100 000 € de plafond');

	}

	/** Seul le GAEC multiplie (II-3), quatre associés au plus ; une EARL compte pour un. */
	public function testForms(): void {

		$credit = $this->compute([CreditLib::SHARE => 100], TRUE, 5);
		$this->assertEquals(['', '18', '19', '20', '21', '22', '23', '24', '25a'], array_column($credit['rows'], 0), 'les lignes 18 à 25a');
		$this->assertEquals(5, $credit['cases'][CreditLib::line('19')]['value'], 'cinq associés en ligne 19');
		$this->assertEquals(18000, $credit['bio'], 'un GAEC de cinq, 4 500 € × 4');

		$this->assertEquals(9000, $this->compute([CreditLib::SHARE => 100], TRUE, 2)['bio'], 'un GAEC de deux');

		// 6598, l'EARL des catégories juridiques de StructureSetting, qui ne la nomme pas
		$earl = new \financialYear\FinancialYear(['legalCategory' => 6598, 'associates' => 3, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31']);
		$this->assertEquals(4500, TaxReturnLib::getCredit($earl, $this->entries([CreditLib::SHARE => 100]), new \Collection(), 0, [])['bio'], 'une EARL de trois associés exploitants, × 1');

		$gaec = new \financialYear\FinancialYear(['legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC, 'associates' => 3, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31']);
		$this->assertEquals(13500, TaxReturnLib::getCredit($gaec, $this->entries([CreditLib::SHARE => 100]), new \Collection(), 0, [])['bio'], 'un GAEC de trois lu sur l\'exercice');

		$credit = $this->compute([CreditLib::SHARE => 100], TRUE, NULL);
		$this->assertEquals(TRUE, $credit['isAssociatesMissing'], 'un GAEC sans nombre d\'associés ne se calcule pas');
		$this->assertEquals(0, $credit['bio'], 'et ne donne aucun crédit');

	}

	/** Les deux cas de q3.md : la ligne 30 suit le CGI, et l'écart avec l'imprimé se rend. */
	public function testGaecCeiling(): void {

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::AIDS => 10000], TRUE, 5);
		$this->assertEquals(['26', '27', '28', '29', '30', '31', '32', '33', '34', '35a'], array_column($credit['rows'], 0), 'les lignes 26 à 35a');
		$this->assertEquals(18000, $credit['cases'][CreditLib::line('28')]['value'], 'ligne 28, 18 000 €');
		$this->assertEquals(10000, $credit['cases'][CreditLib::line('30')]['value'], 'GAEC de cinq, 10 000 € d\'aides : 20 000 − 10 000');
		$this->assertEquals(18000, $credit['printed'], 'l\'imprimé, à 50 000 €, donnerait 18 000 €');
		$this->assertEquals(CreditLib::line('30'), CreditLib::PRINTED_LINE, 'la note se pose sur la ligne 30');

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::AIDS => 13000], TRUE, 3);
		$this->assertEquals(2000, $credit['bio'], 'GAEC de trois, 13 000 € d\'aides : 15 000 − 13 000');
		$this->assertEquals(NULL, $credit['printed'], 'sous quatre associés, l\'imprimé ne diverge pas');

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::AIDS => 2000], TRUE, 4);
		$this->assertEquals(18000, $credit['bio'], 'GAEC de quatre, 2 000 € d\'aides');
		$this->assertEquals(NULL, $credit['printed'], 'jusqu\'à 2 000 € d\'aides, l\'imprimé donne le même montant');

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::AIDS => 25000], TRUE, 6);
		$this->assertEquals(0, $credit['bio'], 'GAEC de six, 25 000 € d\'aides dépassent 20 000 €');
		$this->assertEquals(18000, $credit['printed'], 'l\'imprimé donnerait encore 18 000 €');

	}

	/** Le crédit HVE, 2 500 €, ramené au plafond commun de 5 000 € avec le crédit biologique. */
	public function testHve(): void {

		$credit = $this->compute([CreditLib::HVE => 1]);
		$this->assertEquals(2500, $credit['hve'], 'seul, 2 500 €');
		$this->assertEquals(2500, $credit['cases'][CreditLib::RCI_HVE]['value'], 'que reporte la 2069-RCI');
		$this->assertEquals(FALSE, $credit['isHveReduced'], 'entier');
		$this->assertEquals(TRUE, $credit['isClaimed'], 'à imprimer sans crédit biologique');

		$credit = $this->compute([CreditLib::HVE => 1, CreditLib::SHARE => 100]);
		$this->assertEquals(4500, $credit['bio'], 'le crédit biologique reste entier');
		$this->assertEquals(500, $credit['hve'], 'le crédit HVE diminue');
		$this->assertEquals(TRUE, $credit['isHveReduced'], 'et le dit');

		$this->assertEquals(2000, $this->compute([CreditLib::HVE => 1, CreditLib::SHARE => 100], TRUE, 5)['hve'], 'GAEC de cinq, 20 000 − 18 000');
		$this->assertEquals(2500, $this->compute([CreditLib::HVE => 1, CreditLib::SHARE => 100, CreditLib::AIDS => 6000])['hve'], 'un crédit biologique nul laisse le HVE entier');
		$this->assertEquals(NULL, $this->compute([CreditLib::HVE => 0])['cases'][CreditLib::RCI_HVE]['value'], 'décochée, rien');

	}

	/** Les aides publiques à la certification entrent dans le plafond commun de 5 000 € (art. 151, II-2). */
	public function testHveAids(): void {

		$credit = $this->compute([CreditLib::HVE => 1, CreditLib::SHARE => 100, CreditLib::HVE_AIDS => 300]);
		$this->assertEquals(4500, $credit['bio'], 'le crédit biologique reste entier');
		$this->assertEquals(200, $credit['hve'], '5 000 − 4 500 − 300');

		$this->assertEquals(2500, $this->compute([CreditLib::HVE => 1, CreditLib::HVE_AIDS => 300])['hve'], 'sans crédit biologique, 300 € d\'aides n\'atteignent pas le plafond');
		$this->assertEquals(1500, $this->compute([CreditLib::HVE => 1, CreditLib::HVE_AIDS => 3500])['hve'], '5 000 − 3 500');

	}

	/** Le crédit HVE est une aide de minimis (art. 151, VI), plafonnée avec le crédit biologique de l'exercice. */
	public function testHveMinimis(): void {

		$credit = $this->compute([CreditLib::HVE => 1, CreditLib::SHARE => 100, CreditLib::MINIMIS => 48000]);
		$this->assertEquals(2000, $credit['bio'], 'le crédit biologique prend les 2 000 € qui restent');
		$this->assertEquals(0, $credit['hve'], 'et ne laisse rien au HVE');
		$this->assertEquals(TRUE, $credit['isHveReduced'], 'qui le dit');

		$this->assertEquals(0, $this->compute([CreditLib::HVE => 1, CreditLib::MINIMIS => 50000])['hve'], 'seul, au plafond de minimis');
		$this->assertEquals(1000, $this->compute([CreditLib::HVE => 1, CreditLib::MINIMIS => 49000])['hve'], 'seul, 1 000 € sous le plafond');

		$this->assertEquals(2000, $this->compute([CreditLib::HVE => 1, CreditLib::MINIMIS => 248000], TRUE, 5)['hve'], 'GAEC de cinq, plafond de minimis × 5 sans la borne à quatre');

	}

	/** Le cadre IV d'une société, au prorata des droits dans les bénéfices. */
	public function testShares(): void {

		$cAssociate = new \Collection([
			1 => new Associate(['id' => 1, 'profitShare' => 60.0]),
			2 => new Associate(['id' => 2, 'profitShare' => 40.0]),
		]);

		$credit = CreditLib::compute($this->entries([CreditLib::SHARE => 100]), FALSE, NULL, $cAssociate, self::period());

		$this->assertEquals([2700, 1800], array_column($credit['shares'], 'amount'), '60 % et 40 % de 4 500 €');

		// Art. 151, III : le crédit HVE d'une société de personnes se répartit au même prorata
		$credit = CreditLib::compute($this->entries([CreditLib::HVE => 1]), FALSE, NULL, $cAssociate, self::period());
		$this->assertEquals([], $credit['shares'], 'sans crédit biologique, pas de cadre IV');
		$this->assertEquals([1500, 1000], array_column($credit['hveShares'], 'amount'), '60 % et 40 % de 2 500 €');

		// Ligne 37 : quand les droits font 100 %, le dernier associé porte l'écart des arrondis
		$cAssociateThird = new \Collection([
			1 => new Associate(['id' => 1, 'profitShare' => 33.33]),
			2 => new Associate(['id' => 2, 'profitShare' => 33.33]),
			3 => new Associate(['id' => 3, 'profitShare' => 33.34]),
		]);

		$credit = CreditLib::compute($this->entries([CreditLib::SHARE => 100, CreditLib::AIDS => 1000]), FALSE, NULL, $cAssociateThird, self::period());
		$this->assertEquals([1333, 1333, 1334], array_column($credit['shares'], 'amount'), 'un tiers chacun de 4 000 €');
		$this->assertEquals(4000, array_sum(array_column($credit['shares'], 'amount')), 'le total redonne le crédit');

		$cAssociateEighth = new \Collection([
			1 => new Associate(['id' => 1, 'profitShare' => 12.5]),
			2 => new Associate(['id' => 2, 'profitShare' => 12.5]),
			3 => new Associate(['id' => 3, 'profitShare' => 75]),
		]);

		$credit = CreditLib::compute($this->entries([CreditLib::SHARE => 100]), FALSE, NULL, $cAssociateEighth, self::period());
		$this->assertEquals([563, 563, 3374], array_column($credit['shares'], 'amount'), '562,50 € arrondis deux fois, le dernier reprend l\'écart');

		$cAssociatePartial = new \Collection([
			1 => new Associate(['id' => 1, 'profitShare' => 33.33]),
			2 => new Associate(['id' => 2, 'profitShare' => 33.33]),
		]);

		$credit = CreditLib::compute($this->entries([CreditLib::SHARE => 100, CreditLib::AIDS => 1000]), FALSE, NULL, $cAssociatePartial, self::period());
		$this->assertEquals([1333, 1333], array_column($credit['shares'], 'amount'), 'des droits qui ne font pas 100 % s\'arrondissent chacun');

		$individual = new \financialYear\FinancialYear(['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, 'associates' => NULL, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31']);
		$this->assertEquals([], TaxReturnLib::getCredit($individual, $this->entries([CreditLib::SHARE => 100]), $cAssociate, 0, [])['shares'], 'une entreprise individuelle ne répartit rien');

	}

	/** C1 : les montants de l'année du crédit, relus dans la loi et l'imprimé de cette année-là ; une année absente ne se prépare pas. */
	public function testYears(): void {

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::HVE => 1], period: self::period('2022-01-01', '2022-12-31'));
		$this->assertEquals(FALSE, $credit['isPrepared'], '2022 n\'est pas préparée');
		$this->assertEquals(FALSE, $credit['isBio'], 'ni le crédit biologique');
		$this->assertEquals(FALSE, $credit['isClaimed'], 'ni rien à imprimer');
		$this->assertEquals(NULL, $credit['cases'][CreditLib::RCI_HVE]['value'], 'ni le HVE reporté');

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::MINIMIS => 30000], period: self::period('2023-01-01', '2023-12-31'));
		$this->assertEquals(0, $credit['bio'], '2023 : 30 000 € de minimis dépassent le plafond de 20 000 €');
		$this->assertEquals(20000, $credit['minimisCeiling'], 'plafond de minimis du millésime 2024');

		$this->assertEquals(4500, $this->compute([CreditLib::SHARE => 100, CreditLib::MINIMIS => 30000])['bio'], '2025 : 50 000 € de plafond laissent 4 500 €');
		$this->assertEquals(4500, $this->compute([CreditLib::SHARE => 100], period: self::period('2026-01-01', '2026-12-31'))['bio'], '2026 suit la loi lue');

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::AIDS => 10000], TRUE, 5, self::period('2023-01-01', '2023-12-31'));
		$this->assertEquals(10000, $credit['bio'], '2023, GAEC de cinq : 20 000 − 10 000');
		$this->assertEquals(NULL, $credit['printed'], 'l\'imprimé 2024 écrit 20 000 €, il ne diverge pas');

	}

	/** C2 : le crédit se demande au titre de l'année du 31 décembre que contient l'exercice. */
	public function testPeriod(): void {

		$this->assertEquals(['startDate' => '2025-01-01', 'year' => 2025, 'decembers' => 1, 'isCalendar' => TRUE], self::period(), 'année civile');
		$this->assertEquals(['startDate' => '2024-07-01', 'year' => 2024, 'decembers' => 1, 'isCalendar' => FALSE], self::period('2024-07-01', '2025-06-30'), 'exercice décalé, le 31 décembre 2024');
		$this->assertEquals(['startDate' => '2025-01-01', 'year' => 2025, 'decembers' => 0, 'isCalendar' => FALSE], self::period('2025-01-01', '2025-06-30'), 'exercice court, aucun 31 décembre');
		$this->assertEquals(['startDate' => '2024-07-01', 'year' => 2025, 'decembers' => 2, 'isCalendar' => FALSE], self::period('2024-07-01', '2025-12-31'), 'exercice long, deux 31 décembre');

		$this->assertEquals([], $this->compute([CreditLib::SHARE => 100])['alerts']['bio'], 'rien à signaler sur une année civile');
		$this->assertEquals(['noDecember'], $this->compute([CreditLib::SHARE => 100], period: self::period('2025-01-01', '2025-06-30'))['alerts']['bio'], 'aucun 31 décembre');
		$this->assertEquals(['twoDecembers'], $this->compute([CreditLib::SHARE => 100], period: self::period('2024-07-01', '2025-12-31'))['alerts']['bio'], 'deux 31 décembre');
		$this->assertEquals([], $this->compute([CreditLib::SHARE => 30], period: self::period('2025-01-01', '2025-06-30'))['alerts']['bio'], 'sans crédit, rien à signaler');

		$history = [self::history('2025-01-01', '2025-06-30', [CreditLib::SHARE => 45])];
		$this->assertEquals(['sameYear'], $this->compute([CreditLib::SHARE => 100], period: self::period('2025-07-01', '2025-12-31'), history: $history)['alerts']['bio'], 'un autre exercice de 2025 atteint 40 %');

		$history = [self::history('2025-01-01', '2025-06-30', [CreditLib::SHARE => 39])];
		$this->assertEquals([], $this->compute([CreditLib::SHARE => 100], period: self::period('2025-07-01', '2025-12-31'), history: $history)['alerts']['bio'], 'à 39 %, rien');

		$history = [self::history('2024-01-01', '2024-12-31', [CreditLib::SHARE => 100])];
		$this->assertEquals([], $this->compute([CreditLib::SHARE => 100], history: $history)['alerts']['bio'], 'l\'année précédente ne compte pas');

	}

	/** C3 : le crédit HVE ne se demande qu'une fois. */
	public function testHveAgain(): void {

		$history = [self::history('2024-01-01', '2024-12-31', [CreditLib::HVE => 1])];
		$this->assertEquals(['hveAgain'], $this->compute([CreditLib::HVE => 1], history: $history)['alerts']['rci'], 'déjà cochée en 2024');

		$history = [self::history('2024-01-01', '2024-12-31', [CreditLib::HVE => 0])];
		$this->assertEquals([], $this->compute([CreditLib::HVE => 1], history: $history)['alerts']['rci'], 'décochée en 2024');

		$history = [self::history('2026-01-01', '2026-12-31', [CreditLib::HVE => 1])];
		$this->assertEquals([], $this->compute([CreditLib::HVE => 1], history: $history)['alerts']['rci'], 'un exercice suivant ne compte pas');

	}

	/** C6 : la ligne 9a reste calculée, et se dit réduite par le plafond de minimis. */
	public function testMinimisReduced(): void {

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::MINIMIS => 48000]);
		$this->assertEquals(TRUE, $credit['isMinimisReduced'], '48 000 € réduisent le crédit');
		$this->assertEquals(2000, $credit['cases'][CreditLib::line('9a')]['value'], 'ligne 9a gardée');

		$this->assertEquals(FALSE, $this->compute([CreditLib::SHARE => 100])['isMinimisReduced'], 'sans minimis, rien');

		$credit = $this->compute([CreditLib::HVE => 1, CreditLib::MINIMIS => 49000]);
		$this->assertEquals(TRUE, $credit['isHveMinimisReduced'], 'le HVE réduit par les minimis');

		$credit = $this->compute([CreditLib::HVE => 1, CreditLib::SHARE => 100]);
		$this->assertEquals(TRUE, $credit['isHveReduced'], 'le HVE réduit par le plafond commun');
		$this->assertEquals(FALSE, $credit['isHveMinimisReduced'], 'pas par les minimis');

	}

	/** C7 : les crédits calculés des trois années précédentes, à compter dans les aides de minimis. */
	public function testPrevious(): void {

		$history = [
			self::history('2022-01-01', '2022-12-31', [CreditLib::SHARE => 100]),
			self::history('2023-01-01', '2023-12-31', [CreditLib::SHARE => 100, CreditLib::RECEIPTS => 50000]),
			self::history('2024-01-01', '2024-12-31', [CreditLib::SHARE => 100, CreditLib::HVE => 1]),
		];

		$this->assertEquals(4500 + 4500 + 500, $this->compute([CreditLib::SHARE => 100], history: $history)['previous'], '2023 et 2024, 2022 n\'étant pas préparée');
		$this->assertEquals(NULL, $this->compute([CreditLib::SHARE => 100])['previous'], 'aucun exercice, rien');
		$this->assertEquals(NULL, $this->compute([CreditLib::SHARE => 100], history: [self::history('2025-01-01', '2025-06-30', [CreditLib::SHARE => 100])])['previous'], 'la même année du crédit ne compte pas');
		$this->assertEquals(NULL, $this->compute([CreditLib::SHARE => 100], history: [self::history('2021-01-01', '2021-12-31', [CreditLib::SHARE => 100])])['previous'], 'quatre ans avant non plus');
		$this->assertEquals(NULL, $this->compute([CreditLib::SHARE => 100], history: [self::history('2024-01-01', '2024-12-31', [CreditLib::SHARE => 20])])['previous'], 'aucun crédit, rien');

	}

	/** C8 et C9 : le PDF n'imprime la 2079-BIO qu'avec le crédit biologique, et la ligne 7 dans la limite du plafond. */
	public function testPrinted(): void {

		$credit = $this->compute([CreditLib::HVE => 1]);
		$this->assertEquals(FALSE, $credit['isBio'], 'HVE seul, pas de 2079-BIO');
		$this->assertEquals(TRUE, $credit['isClaimed'], 'mais la 2069-RCI');

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::MINIMIS => 100000]);
		$this->assertEquals(50000, $credit['minimisPrinted'], 'la ligne 7 s\'imprime à 50 000 €');
		$this->assertEquals(TRUE, $credit['isMinimisAbove'], 'et la saisie au-delà se signale');
		$this->assertEquals(54500, $credit['cases'][CreditLib::line('8')]['value'], 'la ligne 8 sur la ligne 7 imprimée');
		$this->assertEquals(0, $credit['bio'], 'aucun crédit');

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::MINIMIS => 120000], TRUE, 2);
		$this->assertEquals(100000, $credit['minimisPrinted'], 'GAEC de deux, 50 000 € × 2');

		$credit = $this->compute([CreditLib::SHARE => 100, CreditLib::MINIMIS => 30000]);
		$this->assertEquals(FALSE, $credit['isMinimisAbove'], 'sous le plafond, rien');

	}

	/** C10 : la ligne 1 part des recettes agricoles de la liasse, et une saisie la remplace. */
	public function testReceipts(): void {

		$cases2139 = ['EA' => 10000, 'EB' => 2000, 'EC' => 300, 'ED' => 40, 'EE' => 90000, TaxReturnLib::UNVENTILATED_SALES => 5];
		$this->assertEquals(12345, CreditLib::getReceipts($cases2139, Form2139_2026Lib::class), 'EA à ED et 701, sans EE');

		$cases2143 = ['FC' => 10000, 'FF' => 2000, 'FI' => 300, 'FL' => 40, 'FO' => 90000, TaxReturnLib::UNVENTILATED_SALES => 5];
		$this->assertEquals(12345, CreditLib::getReceipts($cases2143, Form2143_2026Lib::class), 'FC à FL et 701, sans FO');

		$credit = $this->compute([], receipts: 12345);
		$this->assertEquals(12345, $credit['cases'][CreditLib::RECEIPTS]['value'], 'pré-calculée');
		$this->assertEquals(FALSE, $credit['cases'][CreditLib::RECEIPTS]['isManual'], 'sans saisie');

		$credit = CreditLib::compute([CreditLib::RECEIPTS => ['value' => 20000, 'text' => NULL, 'computed' => 12345, 'computedText' => NULL]], FALSE, NULL, new \Collection(), self::period(), 12345);
		$this->assertEquals(20000, $credit['cases'][CreditLib::RECEIPTS]['value'], 'la saisie l\'emporte');
		$this->assertEquals(TRUE, $credit['cases'][CreditLib::RECEIPTS]['isManual'], 'et se dit forcée');

		// La saisie d'une case reprend les recettes du dernier chargement complet, propres à l'exercice
		CreditLib::keepReceipts(new \financialYear\FinancialYear(['id' => 999001]), 12345);
		$this->assertEquals(12345, CreditLib::getKeptReceipts(new \financialYear\FinancialYear(['id' => 999001])), 'gardées');
		$this->assertEquals(NULL, CreditLib::getKeptReceipts(new \financialYear\FinancialYear(['id' => 999002])), 'un autre exercice n\'en a pas');

	}

	/** Les sortes des cases : une case à cocher, un pourcentage, des montants positifs. */
	public function testValidation(): void {

		$this->assertRefused(['code' => CreditLib::HVE, 'value' => '7'], 'Entry::value.boolean', 'la certification HVE se coche');
		$this->assertAccepted(['code' => CreditLib::HVE, 'value' => '1'], 'cochée');
		$this->assertRefused(['code' => CreditLib::SHARE, 'value' => '101'], 'Entry::value.percent', 'un pourcentage au-delà de 100');
		$this->assertAccepted(['code' => CreditLib::SHARE, 'value' => '100'], '100 %');
		$this->assertRefused(['code' => CreditLib::SHARE, 'value' => '-1'], 'Entry::value.positive', 'un pourcentage négatif');
		$this->assertRefused(['code' => CreditLib::SHARE, 'value' => '40.5'], 'Entry::value.integer', 'des points entiers');
		$this->assertRefused(['code' => CreditLib::AIDS, 'value' => '-500'], 'Entry::value.positive', 'des aides négatives');
		$this->assertRefused(['code' => CreditLib::HVE_AIDS, 'value' => '-300'], 'Entry::value.positive', 'des aides à la certification négatives');
		$this->assertAccepted(['code' => CreditLib::HVE_AIDS, 'value' => '300'], 'des aides à la certification');
		$this->assertAccepted(['code' => CreditLib::AIDS, 'value' => '120000'], 'des aides au-delà de 100');
		$this->assertRefused(['code' => CreditLib::RCI_BIO, 'value' => '4500'], 'Entry::code.check', 'un montant calculé ne se saisit pas');

	}

	private function compute(array $values, bool $isGaec = FALSE, ?int $associates = NULL, array $period = [], array $history = [], ?int $receipts = NULL): array {
		return CreditLib::compute($this->entries($values), $isGaec, $associates, new \Collection(), ($period === []) ? self::period() : $period, $receipts, $history);
	}

	private static function period(string $startDate = '2025-01-01', string $endDate = '2025-12-31'): array {
		return CreditLib::getPeriod($startDate, $endDate);
	}

	private static function history(string $startDate, string $endDate, array $values, bool $isGaec = FALSE, ?int $associates = NULL): array {
		return [
			'endDate' => $endDate,
			'period' => self::period($startDate, $endDate),
			'isGaec' => $isGaec,
			'associates' => $associates,
			'entries' => array_map(fn(int $value) => ['value' => $value, 'text' => NULL, 'computed' => NULL, 'computedText' => NULL], $values),
		];
	}

	private function entries(array $values): array {
		return array_map(fn(int $value) => ['value' => $value], $values);
	}

	private function assertRefused(array $input, string $fail, string $message): void {

		$fw = new \FailWatch();
		new Entry()->build(['code', 'value'], $input);

		$this->assertEquals(TRUE, $fw->has($fail), $message);

	}

	private function assertAccepted(array $input, string $message): void {

		$fw = new \FailWatch();
		new Entry()->build(['code', 'value'], $input);

		$this->assertEquals(TRUE, $fw->ok(), $message);

	}

}
?>
