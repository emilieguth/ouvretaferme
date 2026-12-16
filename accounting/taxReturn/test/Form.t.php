<?php
namespace taxReturn;

/**
 * Le formulaire de la liasse (lot socle) : la table du régime et de l'impôt (R1), ce qui la laisse sans
 * formulaire (CL-01, CL-07), l'activité annexe qui fait passer à l'IS (CL-02), ce que la liasse sait
 * produire (R2, R3, la 2033 depuis le lot 2033), l'écran que la page en déduit et le formulaire qui reçoit un PDF. Tout est pur : les
 * exercices sont construits à la main, sans base.
 *
 * L'écran se teste ici et non par la page : la page de la liasse ne s'ouvre qu'aux structures de la bêta
 * (`FinancialYearSetting::TAX_RETURN_STRUCTURE_BETA`), une constante qui ne nomme aucune structure de test.
 *
 * Lancement : dev/test package=taxReturn file=Form
 */
class FormTest extends \Test {

	public function testFormFollowsTaxSystemAndIncomeTax(): void {

		$expected = [
			\financialYear\FinancialYear::BA_REEL_SIMPLIFIE => [\financialYear\FinancialYear::IR => TaxReturnLib::FORM_2139, \financialYear\FinancialYear::IS => TaxReturnLib::FORM_2065_2033],
			\financialYear\FinancialYear::BA_REEL_NORMAL => [\financialYear\FinancialYear::IR => TaxReturnLib::FORM_2143, \financialYear\FinancialYear::IS => TaxReturnLib::FORM_2065_2050],
			\financialYear\FinancialYear::MICRO_BA => [\financialYear\FinancialYear::IR => NULL, \financialYear\FinancialYear::IS => NULL],
			\financialYear\FinancialYear::MICRO_ENTREPRISE => [\financialYear\FinancialYear::IR => NULL, \financialYear\FinancialYear::IS => NULL],
			// Hors bénéfice agricole, l'impôt sur le revenu ne donne ni 2139 ni 2143 (SCI, société civile holding)
			\financialYear\FinancialYear::REEL_SIMPLIFIE_GENERAL => [\financialYear\FinancialYear::IR => NULL, \financialYear\FinancialYear::IS => TaxReturnLib::FORM_2065_2033],
			\financialYear\FinancialYear::REEL_NORMAL_GENERAL => [\financialYear\FinancialYear::IR => NULL, \financialYear\FinancialYear::IS => TaxReturnLib::FORM_2065_2050],
		];

		$this->assertEquals([], array_diff(\financialYear\FinancialYear::model()->getPropertyEnum('taxSystem'), array_keys($expected)), 'chaque régime de l\'enum a sa ligne');

		foreach($expected as $taxSystem => $forms) {

			foreach($forms as $incomeTax => $form) {
				$this->assertEquals($form, TaxReturnLib::getForm($this->financialYear($taxSystem, $incomeTax)), $taxSystem.' à l\'impôt '.$incomeTax);
			}

			$this->assertEquals(NULL, TaxReturnLib::getForm($this->financialYear($taxSystem, NULL)), $taxSystem.' sans impôt saisi (CL-01)');

		}

	}

	public function testCashReceiptsHasNoForm(): void {

		foreach([\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL] as $taxSystem) {

			foreach([\financialYear\FinancialYear::IR, \financialYear\FinancialYear::IS] as $incomeTax) {
				$this->assertEquals(NULL, TaxReturnLib::getForm($this->financialYear($taxSystem, $incomeTax, \financialYear\FinancialYear::CASH_RECEIPTS)), $taxSystem.' au livre des recettes, à l\'impôt '.$incomeTax.' (CL-07)');
			}

		}

	}

	public function testIncomeTaxPassedByCaller(): void {

		$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::BA_REEL_NORMAL, NULL);

		$this->assertEquals(TaxReturnLib::FORM_2143, TaxReturnLib::getForm($eFinancialYear, incomeTax: \financialYear\FinancialYear::IR), 'l\'impôt proposé à l\'IR');
		$this->assertEquals(TaxReturnLib::FORM_2065_2050, TaxReturnLib::getForm($eFinancialYear, incomeTax: \financialYear\FinancialYear::IS), 'l\'impôt proposé à l\'IS');
		$this->assertEquals(TaxReturnLib::FORM_2065_2033, TaxReturnLib::getForm($this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::IR), incomeTax: \financialYear\FinancialYear::IS), 'l\'impôt passé l\'emporte sur l\'impôt saisi');

	}

	public function testAncillaryCorporateTaxForcesCorporateForm(): void {

		$corporate = ['state' => TaxReturnLib::ANCILLARY_CORPORATE_TAX];

		$this->assertEquals(TaxReturnLib::FORM_2065_2033, TaxReturnLib::getForm($this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::IR), $corporate), 'réel simplifié saisi à l\'IR (CL-02)');
		$this->assertEquals(TaxReturnLib::FORM_2065_2050, TaxReturnLib::getForm($this->financialYear(\financialYear\FinancialYear::BA_REEL_NORMAL, NULL), $corporate), 'réel normal sans impôt saisi (CL-02)');
		$this->assertEquals(TaxReturnLib::FORM_2065_2050, TaxReturnLib::getForm($this->financialYear(\financialYear\FinancialYear::BA_REEL_NORMAL, \financialYear\FinancialYear::IR), $corporate, \financialYear\FinancialYear::IR), 'l\'activité annexe l\'emporte sur l\'impôt passé');
		$this->assertEquals(NULL, TaxReturnLib::getForm($this->financialYear(\financialYear\FinancialYear::MICRO_BA, NULL), $corporate), 'pas de formulaire au micro, même à l\'IS');

		foreach([TaxReturnLib::ANCILLARY_NONE, TaxReturnLib::ANCILLARY_MISSING, TaxReturnLib::ANCILLARY_INCOMPLETE, TaxReturnLib::ANCILLARY_ATTACHED, TaxReturnLib::ANCILLARY_DETACHED] as $state) {
			$this->assertEquals(TaxReturnLib::FORM_2139, TaxReturnLib::getForm($this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::IR), ['state' => $state]), 'activité annexe '.$state.' : la 2139 reste');
		}

	}

	public function testProducedForms(): void {

		$produced = [
			TaxReturnLib::FORM_2139 => Form2139_2026Lib::class,
			TaxReturnLib::FORM_2065_2033 => Form2033_2026Lib::class,
			TaxReturnLib::FORM_2143 => Form2143_2026Lib::class,
		];

		foreach($produced as $form => $formClass) {
			$this->assertEquals(TRUE, TaxReturnLib::isProduced($form), $form);
			$this->assertEquals($formClass, TaxReturnLib::getFormClass($form), 'la correspondance de la '.$form);
			$this->assertEquals(TRUE, TaxReturnLib::getFormYear($form) >= 2026, 'la '.$form.' a un millésime');
		}

		foreach([TaxReturnLib::FORM_2065_2050, NULL] as $form) {
			$this->assertEquals(FALSE, TaxReturnLib::isProduced($form), 'non produit : '.var_export($form, TRUE));
		}

		$this->assertEquals(TRUE, TaxReturnLib::getPhotoVersion(TaxReturnLib::FORM_2139) >= 13, 'la 2139 a une version de photo');

	}

	public function testScreenOfTheSimplifiedRegime(): void {

		$cases = [
			['2139 complète', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_TAX_RETURN],
			['TVA au début de l\'exercice non renseignée', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, NULL, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_GATE],
			['activité annexe sans réponse', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_MISSING, NULL, TaxReturnLib::SCREEN_GATE],
			['activité annexe sans réponse, liasse déposée', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_MISSING, TaxReturnLib::FORM_2139, TaxReturnLib::SCREEN_TAX_RETURN],
			['2143 déposée avant le passage au réel simplifié, le dépôt fait foi', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_NONE, TaxReturnLib::FORM_2143, TaxReturnLib::SCREEN_FORM_2143],
			['activité annexe incomplète', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_INCOMPLETE, NULL, TaxReturnLib::SCREEN_ANCILLARY_INCOMPLETE],
			['activité annexe incomplète, liasse déposée', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_INCOMPLETE, TaxReturnLib::FORM_2139, TaxReturnLib::SCREEN_TAX_RETURN],
			['activité annexe à l\'IS (D1)', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_CORPORATE_TAX, NULL, TaxReturnLib::SCREEN_FORM_2033],
			['activité annexe à l\'IS, plan général', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::GENERAL, FALSE, TaxReturnLib::ANCILLARY_CORPORATE_TAX, NULL, TaxReturnLib::SCREEN_FORM_2033],
			['impôt sur les sociétés', \financialYear\FinancialYear::IS, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_FORM_2033],
			['impôt sur les sociétés, plan général', \financialYear\FinancialYear::IS, \financialYear\FinancialYear::GENERAL, TRUE, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_FORM_2033],
			['impôt sur les sociétés, activité annexe sans réponse', \financialYear\FinancialYear::IS, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_MISSING, NULL, TaxReturnLib::SCREEN_FORM_2033],
			['impôt sur les sociétés, TVA au début de l\'exercice non renseignée', \financialYear\FinancialYear::IS, \financialYear\FinancialYear::AGRICULTURAL, NULL, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_GATE],
			['impôt sur les sociétés, plan général, TVA non renseignée', \financialYear\FinancialYear::IS, \financialYear\FinancialYear::GENERAL, NULL, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_GATE],
			['plan général', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::GENERAL, FALSE, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_PLAN],
			['impôt non saisi', NULL, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_GATE],
			['impôt non saisi, plan général', NULL, \financialYear\FinancialYear::GENERAL, FALSE, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_PLAN],
		];

		foreach($cases as [$label, $incomeTax, $plan, $hasVat, $state, $depositedForm, $screen]) {
			$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, $incomeTax, plan: $plan);
			$this->assertEquals($screen, TaxReturnLib::getScreen($eFinancialYear, $hasVat, ['state' => $state], $depositedForm), 'réel simplifié, '.$label);
		}

	}

	public function testScreenOfTheNormalRegime(): void {

		$cases = [
			['2143 complète', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_FORM_2143],
			['2143 déposée', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_NONE, TaxReturnLib::FORM_2143, TaxReturnLib::SCREEN_FORM_2143],
			['2139 déposée avant le passage au réel normal, le dépôt fait foi', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_NONE, TaxReturnLib::FORM_2139, TaxReturnLib::SCREEN_TAX_RETURN],
			['TVA au début de l\'exercice non renseignée', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, NULL, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_GATE],
			['activité annexe sans réponse', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_MISSING, NULL, TaxReturnLib::SCREEN_GATE],
			['activité annexe sans réponse, liasse déposée', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_MISSING, TaxReturnLib::FORM_2143, TaxReturnLib::SCREEN_FORM_2143],
			['activité annexe incomplète', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_INCOMPLETE, NULL, TaxReturnLib::SCREEN_ANCILLARY_INCOMPLETE],
			['activité annexe à l\'IS', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_CORPORATE_TAX, NULL, TaxReturnLib::SCREEN_ANCILLARY_CORPORATE],
			['plan général', \financialYear\FinancialYear::IR, \financialYear\FinancialYear::GENERAL, FALSE, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_PLAN],
			['impôt sur les sociétés', \financialYear\FinancialYear::IS, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_NOT_PRODUCED],
			['impôt sur les sociétés, 2143 déposée avant', \financialYear\FinancialYear::IS, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_NONE, TaxReturnLib::FORM_2143, TaxReturnLib::SCREEN_FORM_2143],
			['impôt sur les sociétés, 2139 déposée avant', \financialYear\FinancialYear::IS, \financialYear\FinancialYear::AGRICULTURAL, FALSE, TaxReturnLib::ANCILLARY_NONE, TaxReturnLib::FORM_2139, TaxReturnLib::SCREEN_TAX_RETURN],
			['impôt sur les sociétés, plan général', \financialYear\FinancialYear::IS, \financialYear\FinancialYear::GENERAL, FALSE, TaxReturnLib::ANCILLARY_NONE, NULL, TaxReturnLib::SCREEN_NOT_PRODUCED],
			['impôt non saisi', NULL, \financialYear\FinancialYear::AGRICULTURAL, NULL, TaxReturnLib::ANCILLARY_MISSING, NULL, TaxReturnLib::SCREEN_GATE],
			['impôt non saisi, plan général', NULL, \financialYear\FinancialYear::GENERAL, NULL, TaxReturnLib::ANCILLARY_MISSING, NULL, TaxReturnLib::SCREEN_GATE],
		];

		foreach($cases as [$label, $incomeTax, $plan, $hasVat, $state, $depositedForm, $screen]) {
			$eFinancialYear = $this->financialYear(\financialYear\FinancialYear::BA_REEL_NORMAL, $incomeTax, plan: $plan);
			$this->assertEquals($screen, TaxReturnLib::getScreen($eFinancialYear, $hasVat, ['state' => $state], $depositedForm), 'réel normal, '.$label);
		}

	}

	/**
	 * Un réel hors bénéfice agricole : à l'impôt sur le revenu, la page dit qu'il n'a pas de liasse produite, quel que
	 * soit son plan ; à l'impôt sur les sociétés, le réel simplifié ouvre la 2033 et le réel normal dit la 2050 non
	 * produite, comme au réel agricole.
	 */
	public function testScreenOfTheGeneralRegimes(): void {

		$cases = [
			[\financialYear\FinancialYear::REEL_SIMPLIFIE_GENERAL, \financialYear\FinancialYear::IR, \financialYear\FinancialYear::GENERAL, FALSE, TaxReturnLib::SCREEN_NO_RETURN],
			[\financialYear\FinancialYear::REEL_SIMPLIFIE_GENERAL, \financialYear\FinancialYear::IR, \financialYear\FinancialYear::AGRICULTURAL, NULL, TaxReturnLib::SCREEN_NO_RETURN],
			[\financialYear\FinancialYear::REEL_NORMAL_GENERAL, \financialYear\FinancialYear::IR, \financialYear\FinancialYear::GENERAL, FALSE, TaxReturnLib::SCREEN_NO_RETURN],
			[\financialYear\FinancialYear::REEL_SIMPLIFIE_GENERAL, \financialYear\FinancialYear::IS, \financialYear\FinancialYear::GENERAL, FALSE, TaxReturnLib::SCREEN_FORM_2033],
			[\financialYear\FinancialYear::REEL_SIMPLIFIE_GENERAL, \financialYear\FinancialYear::IS, \financialYear\FinancialYear::GENERAL, NULL, TaxReturnLib::SCREEN_GATE],
			[\financialYear\FinancialYear::REEL_NORMAL_GENERAL, \financialYear\FinancialYear::IS, \financialYear\FinancialYear::GENERAL, FALSE, TaxReturnLib::SCREEN_NOT_PRODUCED],
		];

		foreach($cases as [$taxSystem, $incomeTax, $plan, $hasVat, $screen]) {
			$eFinancialYear = $this->financialYear($taxSystem, $incomeTax, plan: $plan, legalCategory: 5710);
			$this->assertEquals($screen, TaxReturnLib::getScreen($eFinancialYear, $hasVat, ['state' => TaxReturnLib::ANCILLARY_NONE], NULL), $taxSystem.' à l\'impôt '.$incomeTax.', plan '.$plan.', TVA '.var_export($hasVat, TRUE));
		}

	}

	/** CL-08 : une liasse déposée s'ouvre sur l'écran de son formulaire, même si l'impôt ou le régime ont changé depuis. */
	public function testDepositedFormChoosesTheScreen(): void {

		$eFinancialYearIr = $this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::IR);
		$eFinancialYearIs = $this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::IS);

		$this->assertEquals(TaxReturnLib::SCREEN_FORM_2033, TaxReturnLib::getScreen($eFinancialYearIs, FALSE, ['state' => TaxReturnLib::ANCILLARY_NONE], NULL), 'à l\'impôt sur les sociétés, la 2033');
		$this->assertEquals(TaxReturnLib::SCREEN_TAX_RETURN, TaxReturnLib::getScreen($eFinancialYearIs, FALSE, ['state' => TaxReturnLib::ANCILLARY_NONE], TaxReturnLib::FORM_2139), 'une 2139 déposée avant le passage à l\'impôt sur les sociétés reste lisible');
		$this->assertEquals(TaxReturnLib::SCREEN_FORM_2033, TaxReturnLib::getScreen($eFinancialYearIr, FALSE, ['state' => TaxReturnLib::ANCILLARY_NONE], TaxReturnLib::FORM_2065_2033), 'une 2033 déposée avant le retour à l\'impôt sur le revenu aussi');

	}

	public function testMicroAtCorporateTax(): void {

		foreach([\financialYear\FinancialYear::MICRO_BA, \financialYear\FinancialYear::MICRO_ENTREPRISE] as $taxSystem) {

			// Un micro ne porte jamais l'impôt : seule la catégorie juridique le dit (D7)
			$eFinancialYear = $this->financialYear($taxSystem, NULL, legalCategory: 5710);
			$this->assertEquals(TaxReturnLib::SCREEN_MICRO_CORPORATE, TaxReturnLib::getScreen($eFinancialYear, FALSE, ['state' => TaxReturnLib::ANCILLARY_NONE], NULL), $taxSystem.', SAS');
			$this->assertEquals(TaxReturnLib::SCREEN_MICRO_CORPORATE, TaxReturnLib::getScreen($eFinancialYear, NULL, ['state' => TaxReturnLib::ANCILLARY_MISSING], NULL), $taxSystem.', SAS, sans TVA ni activité annexe renseignées');

			$eFinancialYear = $this->financialYear($taxSystem, NULL, legalCategory: \structure\StructureSetting::CATEGORIE_GAEC);
			$this->assertEquals(FALSE, TaxReturnLib::getScreen($eFinancialYear, FALSE, ['state' => TaxReturnLib::ANCILLARY_NONE], NULL) === TaxReturnLib::SCREEN_MICRO_CORPORATE, $taxSystem.', GAEC à l\'IR');

		}

	}

	public function testOnlyThe2139And2143HaveAPdf(): void {

		$this->assertEquals(TaxReturnLib::FORM_2139, TaxReturnLib::getPdfForm($this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::IR)), 'réel simplifié à l\'IR');
		$this->assertEquals(NULL, TaxReturnLib::getPdfForm($this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::IR, plan: \financialYear\FinancialYear::GENERAL)), 'réel simplifié à l\'IR, plan général (Y5)');
		$this->assertEquals(TaxReturnLib::FORM_2143, TaxReturnLib::getPdfForm($this->financialYear(\financialYear\FinancialYear::BA_REEL_NORMAL, \financialYear\FinancialYear::IR)), 'réel normal à l\'IR');
		$this->assertEquals(NULL, TaxReturnLib::getPdfForm($this->financialYear(\financialYear\FinancialYear::BA_REEL_NORMAL, \financialYear\FinancialYear::IR, plan: \financialYear\FinancialYear::GENERAL)), 'réel normal à l\'IR, plan général');
		$this->assertEquals(NULL, TaxReturnLib::getPdfForm($this->financialYear(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, NULL)), 'impôt non saisi');

		foreach([\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL] as $taxSystem) {

			foreach([\financialYear\FinancialYear::IR, \financialYear\FinancialYear::IS] as $incomeTax) {

				$eFinancialYear = $this->financialYear($taxSystem, $incomeTax);

				if(in_array(TaxReturnLib::getForm($eFinancialYear), [TaxReturnLib::FORM_2139, TaxReturnLib::FORM_2143], TRUE) === FALSE) {
					$this->assertEquals(NULL, TaxReturnLib::getPdfForm($eFinancialYear), $taxSystem.' à l\'impôt '.$incomeTax.' : pas de PDF');
				}

			}

		}

	}

	private function financialYear(string $taxSystem, ?string $incomeTax, string $accountingMode = \financialYear\FinancialYear::ACCOUNTING, string $plan = \financialYear\FinancialYear::AGRICULTURAL, int $legalCategory = \structure\StructureSetting::CATEGORIE_GAEC): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			'taxSystem' => $taxSystem,
			'incomeTax' => $incomeTax,
			'accountingMode' => $accountingMode,
			'plan' => $plan,
			'legalCategory' => $legalCategory,
		]);

	}

}
