<?php
namespace taxReturn;

/**
 * Le plafond annuel de la DEP (CGI 73 I-1, DeclarationLib::getDepCeiling()), sur des exercices posés à la main :
 * aucune requête.
 *
 * Les exemples du BOFIP (BOI-BA-BASE-30-45-20 du 2026-08-12, § 20, § 180 et § 190) se rejouent avec ses propres
 * montants, recopiés du BOFIP pour éprouver la formule. Le produit lit ceux du CGI, qui sont les mêmes depuis le
 * décret n° 2026-1063 du 17 novembre 2026 : testBofipExamples() le vérifie.
 *
 * Lancement : dev/test package=taxReturn file=DepCeiling
 */
class DepCeilingTest extends \Test {

	/** Les montants du § 10 et du tableau du § 180 du BOFIP, rangés comme DeclarationLib::DEP_CEILINGS. */
	const BOFIP_2026 = [
		[33234, 33234, 0.3],
		[61544, 41728, 0.2],
		[92317, 47881, 0.1],
		[123088, 50959, 0.0],
	];

	/** Chaque tranche de 73 I-1 et son bord, pour un exploitant individuel clos le 31/12/2026. */
	public function testTranches(): void {

		$eFinancialYear = $this->getFinancialYear(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, NULL);

		$this->assertEquals(0, DeclarationLib::getDepCeiling(0, $eFinancialYear), 'sans bénéfice');
		$this->assertEquals(30000, DeclarationLib::getDepCeiling(30000, $eFinancialYear), 'a : le bénéfice');
		$this->assertEquals(33233, DeclarationLib::getDepCeiling(33233, $eFinancialYear), 'a : juste sous 33 234 €');
		$this->assertEquals(33234, DeclarationLib::getDepCeiling(33234, $eFinancialYear), 'b : au bord, 33 234 €');
		$this->assertEquals(35264, DeclarationLib::getDepCeiling(40000, $eFinancialYear), 'b : 33 234 + 30 % de 6 766');
		$this->assertEquals(41727, DeclarationLib::getDepCeiling(61543, $eFinancialYear), 'b : juste sous 61 544 €');
		$this->assertEquals(41728, DeclarationLib::getDepCeiling(61544, $eFinancialYear), 'c : au bord, 41 728 €');
		$this->assertEquals(45419, DeclarationLib::getDepCeiling(80000, $eFinancialYear), 'c : 41 728 + 20 % de 18 456');
		$this->assertEquals(47881, DeclarationLib::getDepCeiling(92317, $eFinancialYear), 'd : au bord, 47 881 €');
		$this->assertEquals(48649, DeclarationLib::getDepCeiling(100000, $eFinancialYear), 'd : 47 881 + 10 % de 7 683');
		$this->assertEquals(50959, DeclarationLib::getDepCeiling(123088, $eFinancialYear), 'e : au bord, 50 959 €');
		$this->assertEquals(50959, DeclarationLib::getDepCeiling(300000, $eFinancialYear), 'e : 50 959 € au-delà');

	}

	/** Les montants suivent l'année de clôture (73 I-4), pas celle d'ouverture. */
	public function testYears(): void {

		$individual = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

		$this->assertEquals(35093, DeclarationLib::getDepCeiling(40000, $this->getFinancialYear($individual, NULL, '2025-01-01', '2025-12-31')), '2025 : 32 990 + 30 % de 7 010');
		$this->assertEquals(35264, DeclarationLib::getDepCeiling(40000, $this->getFinancialYear($individual, NULL, '2026-01-01', '2026-12-31')), '2026 : 33 234 + 30 % de 6 766');
		$this->assertEquals(35264, DeclarationLib::getDepCeiling(40000, $this->getFinancialYear($individual, NULL, '2025-07-01', '2026-06-30')), 'un exercice décalé clos en 2026 prend les montants de 2026');
		$this->assertEquals(NULL, DeclarationLib::getDepCeiling(40000, $this->getFinancialYear($individual, NULL, '2024-01-01', '2024-12-31')), 'une année absente de la table ne se calcule pas');

	}

	/** Un exercice qui ne fait pas douze mois ramène le plafond à sa durée (BOFIP § 20). */
	public function testProrata(): void {

		$individual = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

		$this->assertEquals(23509, DeclarationLib::getDepCeiling(40000, $this->getFinancialYear($individual, NULL, '2026-01-01', '2026-08-31')), 'huit mois : 35 263,80 × 8 / 12');
		$this->assertEquals(40000, DeclarationLib::getDepCeiling(40000, $this->getFinancialYear($individual, NULL, '2025-01-01', '2026-06-30')), 'dix-huit mois : jamais au-dessus du bénéfice');

	}

	/** Le multiplicateur : GAEC et EARL seulement, quatre au plus, NULL pour un exercice enregistré sans nombre (D3, D4). */
	public function testAssociates(): void {

		$this->assertEquals(1, DeclarationLib::getDepAssociates($this->getFinancialYear(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, NULL)));
		$this->assertEquals(1, DeclarationLib::getDepAssociates($this->getFinancialYear(6597, 3)), 'une SCEA ne multiplie pas');
		$this->assertEquals(3, DeclarationLib::getDepAssociates($this->getFinancialYear(\structure\StructureSetting::CATEGORIE_GAEC, 3)));
		$this->assertEquals(4, DeclarationLib::getDepAssociates($this->getFinancialYear(\structure\StructureSetting::CATEGORIE_GAEC, 5)), 'un GAEC de cinq compte quatre');
		$this->assertEquals(1, DeclarationLib::getDepAssociates($this->getFinancialYear(6598, 1)));
		$this->assertEquals(NULL, DeclarationLib::getDepAssociates($this->getFinancialYear(6598, NULL)), 'une EARL enregistrée sans nombre');
		$this->assertEquals(NULL, DeclarationLib::getDepAssociates($this->getFinancialYear(6598, 0)));

		$this->assertEquals(203836, DeclarationLib::getDepCeiling(300000, $this->getFinancialYear(\structure\StructureSetting::CATEGORIE_GAEC, 5)), 'GAEC de cinq : 50 959 × 4');
		$this->assertEquals(97299, DeclarationLib::getDepCeiling(100000, $this->getFinancialYear(6598, 2)), 'EARL de deux : 2 × (47 881 + 10 % de 7 683)');
		$this->assertEquals(48649, DeclarationLib::getDepCeiling(100000, $this->getFinancialYear(6598, 1)), 'EARL d\'un associé exploitant : le barème seul');
		$this->assertEquals(NULL, DeclarationLib::getDepCeiling(100000, $this->getFinancialYear(6598, NULL)), 'EARL enregistrée sans nombre : pas de plafond');
		$this->assertEquals(50959, DeclarationLib::getDepCeiling(300000, $this->getFinancialYear(6597, 3)), 'SCEA de trois : le barème seul');

	}

	/**
	 * Le tableau du § 180 garde les seuils d'un exploitant et multiplie le montant entier : « 83 456 € + [40 %
	 * (Bénéfice - 61 544 €)] » pour deux associés, « Bénéfice » pour trois sur la même ligne. Le § 20 ramène
	 * (33 234 + [30 % x (55 000 - 33 234)]) à neuf mois, 29 823 €. Le § 190 retient 200 000 € pour une EARL de cinq
	 * associés qui fait 200 000 € de bénéfice, sous 203 836 €.
	 */
	public function testBofipExamples(): void {

		$this->assertEquals(97299, DeclarationLib::computeDepCeiling(100000, self::BOFIP_2026, 2, 12), '§ 180, deux associés : 95 762 + 20 % de 7 683');
		$this->assertEquals(101899, DeclarationLib::computeDepCeiling(123000, self::BOFIP_2026, 2, 12), '§ 180, deux associés, haut de la tranche d : 95 762 + 20 % de 30 683');
		$this->assertEquals(70000, DeclarationLib::computeDepCeiling(70000, self::BOFIP_2026, 2, 12), '§ 180, deux associés, tranche c : 83 456 + 40 % de 8 456 dépasse le bénéfice (§ 170)');
		$this->assertEquals(70000, DeclarationLib::computeDepCeiling(70000, self::BOFIP_2026, 3, 12), '§ 180, trois associés, tranche c : le bénéfice');
		$this->assertEquals(50000, DeclarationLib::computeDepCeiling(50000, self::BOFIP_2026, 2, 12), '§ 180, deux associés, tranche b : le bénéfice');
		$this->assertEquals(152877, DeclarationLib::computeDepCeiling(300000, self::BOFIP_2026, 3, 12), '§ 180, trois associés, tranche e');
		$this->assertEquals(203836, DeclarationLib::computeDepCeiling(300000, self::BOFIP_2026, 4, 12), '§ 180, quatre associés, tranche e');
		$this->assertEquals(29823, DeclarationLib::computeDepCeiling(55000, self::BOFIP_2026, 1, 9), '§ 20, neuf mois');
		$this->assertEquals(200000, DeclarationLib::computeDepCeiling(200000, self::BOFIP_2026, 4, 12), '§ 190, EARL de cinq associés');

		$cgi = DeclarationLib::DEP_CEILINGS[2026];

		$this->assertEquals(self::BOFIP_2026, $cgi, 'le décret n° 2026-1063 donne au CGI les montants du BOFIP');

		$this->assertEquals(97299, DeclarationLib::computeDepCeiling(100000, $cgi, 2, 12), 'CGI, deux associés : 2 × (47 881 + 10 % de 7 683)');
		$this->assertEquals(70000, DeclarationLib::computeDepCeiling(70000, $cgi, 3, 12), 'CGI, trois associés, tranche c : le bénéfice');
		$this->assertEquals(29823, DeclarationLib::computeDepCeiling(55000, $cgi, 1, 9), 'CGI, neuf mois : (33 234 + 30 % de 21 766) × 9 / 12');
		$this->assertEquals(200000, DeclarationLib::computeDepCeiling(200000, $cgi, 4, 12), 'CGI, EARL de cinq associés : 203 836 € ramenés au bénéfice');

	}

	/** L'écart d'alerte, et le silence au-dessus du bénéfice, où l'écart bloquant parle seul. */
	public function testGap(): void {

		$eFinancialYearIndividual = $this->getFinancialYear(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, NULL);

		$this->assertEquals([], DeclarationLib::getDepCeilingGap(0, 40000, $eFinancialYearIndividual), 'sans DEP');
		$this->assertEquals([], DeclarationLib::getDepCeilingGap(35264, 40000, $eFinancialYearIndividual), 'au plafond');
		$this->assertEquals(['dep' => 35265, 'ceiling' => 35264, 'associates' => NULL, 'months' => 12], DeclarationLib::getDepCeilingGap(35265, 40000, $eFinancialYearIndividual), 'un euro au-dessus');
		$this->assertEquals([], DeclarationLib::getDepCeilingGap(40001, 40000, $eFinancialYearIndividual), 'au-dessus du bénéfice : seul l\'écart bloquant');
		$this->assertEquals(['dep' => 40000, 'ceiling' => 35264, 'associates' => NULL, 'months' => 12], DeclarationLib::getDepCeilingGap(40000, 40000, $eFinancialYearIndividual), 'égale au bénéfice : l\'alerte');

		$this->assertEquals(['dep' => 50000, 'ceiling' => 48649, 'associates' => 1, 'months' => 12], DeclarationLib::getDepCeilingGap(50000, 100000, $this->getFinancialYear(6598, 1)), 'EARL d\'un associé : le nombre est nommé');
		$this->assertEquals([], DeclarationLib::getDepCeilingGap(50000, 100000, $this->getFinancialYear(6598, NULL)), 'EARL enregistrée sans nombre : pas d\'écart');
		$this->assertEquals(['dep' => 100000, 'ceiling' => 97299, 'associates' => 2, 'months' => 12], DeclarationLib::getDepCeilingGap(100000, 100000, $this->getFinancialYear(6598, 2)));
		$this->assertEquals(['dep' => 99999, 'ceiling' => 50959, 'associates' => NULL, 'months' => 12], DeclarationLib::getDepCeilingGap(99999, 300000, $this->getFinancialYear(6597, 3)), 'SCEA : pas de nombre d\'associés');
		$this->assertEquals(['dep' => 30000, 'ceiling' => 23509, 'associates' => NULL, 'months' => 8], DeclarationLib::getDepCeilingGap(30000, 40000, $this->getFinancialYear(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, NULL, '2026-01-01', '2026-08-31')));
		$this->assertEquals([], DeclarationLib::getDepCeilingGap(39000, 40000, $this->getFinancialYear(\structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL, NULL, '2024-01-01', '2024-12-31')), 'année absente : pas d\'écart');

	}

	private function getFinancialYear(int $legalCategory, ?int $associates, string $startDate = '2026-01-01', string $endDate = '2026-12-31'): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			'legalCategory' => $legalCategory,
			'associates' => $associates,
			'startDate' => $startDate,
			'endDate' => $endDate,
		]);

	}

}
