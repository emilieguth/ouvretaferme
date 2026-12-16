<?php
namespace vat;

/**
 * Taxe sur le chiffre d'affaires des exploitants agricoles (CGI, art. 302 bis MB).
 *
 * Test purement unitaire : getTax() est pure, aucune connexion à la base n'est ouverte. Seule la
 * formule est couverte ici — l'assiette, elle, vient du journal et relève d'un test d'intégration.
 *
 * Lancement : dev/test package=vat file=Adar
 */
class AdarTest extends \Test {

	/**
	 * Un exploitant, chiffre d'affaires sous le seuil : forfait + première tranche.
	 */
	public function testBelowThreshold(): void {

		// 90 + 100 000 x 0,19 % = 90 + 190
		$this->assertEquals(280.0, AdarLib::getTax(100000), 'forfait et tranche basse');

	}

	/**
	 * Le seuil sépare deux tranches : seule la fraction au-delà relève du taux réduit, la part en
	 * dessous restant taxée à 0,19 %.
	 */
	public function testAboveThresholdSplitsIntoTwoBrackets(): void {

		// 90 + 370 000 x 0,19 % + 130 000 x 0,05 % = 90 + 703 + 65
		$this->assertEquals(858.0, AdarLib::getTax(500000), 'forfait, tranche basse plafonnée, tranche haute');

		// Juste au seuil : la tranche haute est vide
		$this->assertEquals(793.0, AdarLib::getTax(370000), 'au seuil exactement');

	}

	/**
	 * GAEC total : le forfait ET le seuil des tranches sont multipliés par le nombre d'associés
	 * (BOI-TCA-CAEA-20120912 § 140).
	 */
	public function testGaecMultipliesFixedPartAndThreshold(): void {

		$this->assertEquals(280.0, AdarLib::getTax(100000, 1), 'un exploitant');
		$this->assertEquals(460.0, AdarLib::getTax(100000, 3), 'trois exploitants : 3 x 90 + 190');

		// 500 000 € reste sous le seuil doublé (740 000 €) : tout est taxé en tranche basse
		// 2 x 90 + 500 000 x 0,19 % = 180 + 950
		$this->assertEquals(1130.0, AdarLib::getTax(500000, 2), 'le seuil suit le nombre d\'associés');

		// Le même CA pour un exploitant seul bascule en tranche haute, et coûte moins cher
		$this->assertEquals(858.0, AdarLib::getTax(500000, 1), 'un seul exploitant : seuil simple');

	}

	/**
	 * Exemple chiffré du BOFiP (§ 150), qui sert de vérification de bout en bout de la formule :
	 * un associé de GAEC partiel déclarant 400 000 € doit 808 €, un autre 550 000 € doit 883 €.
	 *
	 * Ils déclarent à titre individuel, donc avec un seul exploitant chacun.
	 */
	public function testBofipWorkedExample(): void {

		$this->assertEquals(808.0, AdarLib::getTax(400000, 1), 'associé A : 90 + 703 + 15');
		$this->assertEquals(883.0, AdarLib::getTax(550000, 1), 'associé B : 90 + 703 + 90');

	}

	/**
	 * Une structure dont le nombre d'associés n'est pas renseigné reste un exploitant : le champ
	 * n'est servi que pour les GAEC, et vaut NULL — donc 0 une fois casté — partout ailleurs.
	 */
	public function testFarmerCountNeverFallsBelowOne(): void {

		$this->assertEquals(280.0, AdarLib::getTax(100000, 0), 'aucun associé renseigné');

	}

	/**
	 * Sur un exercice incomplet, la partie forfaitaire et le seuil des tranches sont réduits au
	 * prorata du nombre de jours. Le chiffre d'affaires, lui, est pris tel quel.
	 */
	public function testIncompleteFinancialYearIsProrated(): void {

		// Exercice de 182 jours : forfait 90 x 182/365 = 44,88
		// seuil 370 000 x 182/365 = 184 493,15
		// 100 000 restant sous le seuil réduit : 100 000 x 0,19 % = 190
		$this->assertEquals(234.88, AdarLib::getTax(100000, 1, 182), 'forfait et seuil réduits');

		// Le seuil réduit fait basculer dans la tranche haute un CA qui, sur un exercice complet,
		// serait resté entièrement dans la tranche basse
		// 44,88 + 184 493,15 x 0,19 % + 115 506,85 x 0,05 % = 44,88 + 350,54 + 57,75
		$this->assertEquals(453.17, AdarLib::getTax(300000, 1, 182), 'le seuil réduit avance la seconde tranche');
		$this->assertEquals(660.0, AdarLib::getTax(300000, 1), 'sur un exercice complet, tout reste en tranche basse');

	}

	/**
	 * Un exercice complet ne subit aucun prorata, et un exercice long n'ouvre pas droit à une taxe
	 * majorée : le prorata ne joue qu'à la baisse.
	 */
	public function testProrataOnlyReducesTheTax(): void {

		$full = AdarLib::getTax(100000);

		$this->assertEquals($full, AdarLib::getTax(100000, 1, 365), 'exercice de 365 jours');
		$this->assertEquals($full, AdarLib::getTax(100000, 1, 366), 'année bissextile');
		$this->assertEquals($full, AdarLib::getTax(100000, 1, 550), 'exercice long, pas de majoration');

	}

	/**
	 * Un exercice déficitaire en ventes — plus d'avoirs que de factures — ne doit pas rendre la
	 * partie variable négative, ce qui viendrait en déduction du forfait.
	 */
	public function testNegativeTurnoverDoesNotEatTheFixedPart(): void {

		$this->assertEquals(90.0, AdarLib::getTax(-50000), 'seul le forfait reste dû');
		$this->assertEquals(90.0, AdarLib::getTax(0), 'chiffre d\'affaires nul');

	}

	/**
	 * Une entreprise est exonérée l'année de sa création (BOFiP § 200), et un GAEC partiel est
	 * dispensé du versement : ses associés déclarent chacun sur leur exploitation individuelle
	 * (§ 150). Une période qui ne porte aucune année ne la doit pas.
	 */
	public function testExemptions(): void {

		$this->assertFalse(AdarLib::isDue(2026, 2026), 'année de création');
		$this->assertTrue(AdarLib::isDue(2026, 2025), 'année suivant la création');

		// Année de création inconnue : on ne présume pas l'exonération
		$this->assertTrue(AdarLib::isDue(2026, NULL), 'création inconnue');

		$this->assertFalse(AdarLib::isDue(NULL, 2020), 'la période ne porte aucune année');

		$partial = new \financialYear\FinancialYear(['gaecFormat' => \financialYear\FinancialYear::PARTIAL, 'associates' => 2]);
		$total = new \financialYear\FinancialYear(['gaecFormat' => \financialYear\FinancialYear::TOTAL, 'associates' => 2]);

		$this->assertFalse(AdarLib::isDue(2026, 2020, $partial), 'GAEC partiel dispensé');
		$this->assertTrue(AdarLib::isDue(2026, 2020, $total), 'GAEC total redevable');

	}

	/**
	 * Le forfait et le seuil ne sont ramenés que sur une annuelle de moins d'un an (§ 190), et jamais l'année
	 * qui suit la création, qui acquitte le forfait entier (§ 200).
	 */
	public function testOnlyAShortAnnualIsProrated(): void {

		$period = fn(string $vatFrequency, string $from, string $to) => [
			'from' => $from,
			'to' => $to,
			'eFinancialYearGoverning' => new \financialYear\FinancialYear(['vatFrequency' => $vatFrequency]),
			'financialYear' => new \financialYear\FinancialYear(),
		];

		$annually = \financialYear\FinancialYear::ANNUALLY;

		$this->assertEquals(275, AdarLib::getProrataDays($period($annually, '2025-03-01', '2025-11-30'), 2026, 2020), 'annuelle de mars à novembre : 275 jours');
		$this->assertEquals(NULL, AdarLib::getProrataDays($period($annually, '2025-01-01', '2025-12-31'), 2026, 2020), 'année entière');
		$this->assertEquals(NULL, AdarLib::getProrataDays($period($annually, '2024-01-01', '2024-12-31'), 2025, 2020), 'année bissextile entière');
		$this->assertEquals(NULL, AdarLib::getProrataDays($period($annually, '2025-03-12', '2025-12-31'), 2026, 2025), 'l\'année qui suit la création : forfait entier');
		$this->assertEquals(295, AdarLib::getProrataDays($period($annually, '2025-03-12', '2025-12-31'), 2026, NULL), 'création inconnue : la durée de l\'annuelle');
		$this->assertEquals(NULL, AdarLib::getProrataDays($period(\financialYear\FinancialYear::QUARTERLY, '2026-01-01', '2026-03-31'), 2026, 2020), 'un trimestre ne réduit rien');

	}

	/**
	 * Le nombre d'exploitants ne dépasse un que pour un GAEC total.
	 */
	public function testFarmerCountComesFromGaecTotalOnly(): void {

		$year = fn(?string $format, ?int $associates) => AdarLib::getFarmers(
			new \financialYear\FinancialYear(['gaecFormat' => $format, 'associates' => $associates])
		);

		$this->assertEquals(3, $year(\financialYear\FinancialYear::TOTAL, 3), 'GAEC total : autant que d\'associés');
		$this->assertEquals(1, $year(\financialYear\FinancialYear::PARTIAL, 3), 'GAEC partiel : le groupement ne déclare pas pour ses associés');
		$this->assertEquals(1, $year(NULL, 3), 'hors GAEC, le champ associates ne veut rien dire');
		$this->assertEquals(1, $year(\financialYear\FinancialYear::TOTAL, NULL), 'GAEC total sans associés renseignés');

	}

	/**
	 * L'échéance de l'article de loi est annoncée à l'avance, puis rappelée tant qu'elle n'est pas
	 * traitée.
	 *
	 * Un article du CGI change sans que rien ne nous prévienne, et ses montants sont transcrits en
	 * dur ici : le cron de veille est le seul garde-fou.
	 */
	public function testExpiringRulesAreAnnouncedAhead(): void {

		$limit = AdarLib::RULES_VALID_UNTIL;
		$notice = date('Y-m-d', strtotime($limit.' - '.AdarLib::RULES_NOTICE_IN_MONTHS.' months'));

		$this->assertFalse(AdarLib::areRulesExpiring(date('Y-m-d', strtotime($notice.' - 1 day'))), 'la veille du préavis : rien');
		$this->assertTrue(AdarLib::areRulesExpiring($notice), 'au début du préavis : alerte');
		$this->assertTrue(AdarLib::areRulesExpiring($limit), 'à la fin de vigueur : alerte');
		$this->assertTrue(AdarLib::areRulesExpiring(date('Y-m-d', strtotime($limit.' + 2 years'))), 'longtemps après : toujours alerte');

	}

}
?>
