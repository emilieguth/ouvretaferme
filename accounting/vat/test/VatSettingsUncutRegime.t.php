<?php
namespace vat;

/**
 * Le régime sous lequel le premier paramétrage d'un exercice éprouve les fréquences mensuelle et trimestrielle
 * (`VatLib::getVatSettingsUncut()`, chantier multi-activités, suites de BT-8) : celui de l'exercice, sinon celui
 * que son régime fiscal propose pour la fréquence (`FinancialYear::getVatSystemOrProposed()`), comme pour la
 * facture.
 *
 * L'épreuve ne compare que les bornes des périodes, que le régime ne change pas au mois ni au trimestre : le cas
 * intégré garde le résultat, il ne distingue pas le régime éprouvé.
 *
 * Les exercices, la structure et la déclaration déposée sont construits en mémoire : la fonction les reçoit et
 * ne lit en base que l'historique d'assujettissement de la structure, vide pour un id qu'aucune ne porte.
 *
 * Lancement : dev/test package=vat file=VatSettingsUncutRegime
 */
class VatSettingsUncutRegimeTest extends \Test {

	private const STRUCTURE = 999999904;

	public function testAnUndeclaredRegimeFollowsTheTaxSystem(): void {

		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, NULL);

		$this->assertEquals(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, $eFinancialYear->getVatSystemOrProposed(\financialYear\FinancialYear::MONTHLY), 'bénéfice agricole sans régime de TVA, au mois : le simplifié agricole');
		$this->assertEquals(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, $eFinancialYear->getVatSystemOrProposed(\financialYear\FinancialYear::QUARTERLY), 'au trimestre : le simplifié agricole');

		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::MICRO_ENTREPRISE, NULL);

		$this->assertEquals(\financialYear\FinancialYear::REEL_NORMAL, $eFinancialYear->getVatSystemOrProposed(\financialYear\FinancialYear::MONTHLY), 'micro-entreprise sans régime de TVA, au mois : le réel normal');
		$this->assertEquals(\financialYear\FinancialYear::REEL_NORMAL, $eFinancialYear->getVatSystemOrProposed(\financialYear\FinancialYear::QUARTERLY), 'au trimestre : le réel normal');

		$this->assertEquals(NULL, $this->financialYear(NULL, NULL)->getVatSystemOrProposed(\financialYear\FinancialYear::MONTHLY), 'aucun régime fiscal : aucun régime proposé, que getVatSettingsUncut() éprouve au réel normal');
		$this->assertEquals(\financialYear\FinancialYear::REEL_NORMAL, $this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::REEL_NORMAL)->getVatSystemOrProposed(\financialYear\FinancialYear::MONTHLY), 'un régime déclaré l\'emporte');

	}

	/**
	 * Deux mois déposés sur un exercice au bénéfice agricole sans régime de TVA : le mensuel les garde entiers,
	 * le trimestre qu'ils entament serait coupé.
	 */
	public function testTheDeclarationsJudgeTheAgriculturalCandidates(): void {

		$eStructure = new \structure\Structure(['id' => self::STRUCTURE, 'legalPostcode' => '35000', 'legalName' => 'Structure', 'siret' => '00000000000000']);
		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, NULL);
		$cDeclaration = new \Collection([new Declaration(['from' => '2025-10-01', 'to' => '2025-11-30'])]);

		$settings = VatLib::getVatSettingsUncut($eStructure, $eFinancialYear, new \Collection([$eFinancialYear['id'] => $eFinancialYear]), $cDeclaration);

		$this->assertTrue(in_array(\financialYear\FinancialYear::MONTHLY, $settings['frequencies'], TRUE), 'le mensuel garde les deux mois déposés');
		$this->assertFalse(in_array(\financialYear\FinancialYear::QUARTERLY, $settings['frequencies'], TRUE), 'le trimestre d\'octobre serait coupé');

	}

	private function financialYear(?string $taxSystem, ?string $vatSystem): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			// Sans identité figée : l'exercice est tenu par la structure du jour
			'siret' => NULL,
			'id' => 1,
			'startDate' => '2025-10-01',
			'endDate' => '2026-09-30',
			'status' => \financialYear\FinancialYear::OPEN,
			'closeDate' => NULL,
			'taxSystem' => $taxSystem,
			'plan' => \financialYear\FinancialYear::AGRICULTURAL,
			'accountingMode' => \financialYear\FinancialYear::ACCOUNTING,
			'vatSystem' => $vatSystem,
			'vatFrequency' => NULL,
			'vatOptionDate' => NULL,
			'vatOptionFinancialYear' => NULL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
		]);

	}

}
?>
