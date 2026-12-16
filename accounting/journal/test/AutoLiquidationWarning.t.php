<?php
namespace journal;

/**
 * Avertissement affiché sous la règle de TVA quand une écriture est autoliquidée.
 *
 * Une acquisition intracommunautaire de biens fait sortir du régime simplifié de déclaration
 * (BOI-TVA-DECLA-10-20, § 20) : l'écran le dit au moment où l'utilisateur fait le choix, et
 * nulle part ailleurs — un redevable qui déclare sur un formulaire capable de les accueillir
 * (CA3, ou 3517-AGR et sa ligne 13) n'a rien à savoir de cette règle.
 *
 * Lancement : dev/test package=journal file=AutoLiquidationWarning
 */
class AutoLiquidationWarningTest extends \Test {

	private function render(Operation $eOperation, bool $restrictsIntracomGoods): string {

		$method = new \ReflectionMethod(OperationWriteUi::class, 'getAutoLiquidationWarning');

		return $method->invoke(NULL, $eOperation, 0, $restrictsIntracomGoods, \financialYear\FinancialYear::GENERAL);

	}

	private function operation(?string $vatRule, string $accountLabel = ''): Operation {

		return new Operation(['vatRule' => $vatRule, 'accountLabel' => $accountLabel]);

	}

	public function testWarningOnlyForRestrictedForm(): void {

		$eOperation = $this->operation(Operation::VAT_AUTO_LIQUIDATION, '60100000');

		$this->assertEquals('', $this->render($eOperation, FALSE), 'formulaire capable de les accueillir : aucun avertissement');
		$this->assertDiffer('', $this->render($eOperation, TRUE), '3517-S : la règle est rappelée');

	}

	/**
	 * L'avertissement est posé masqué et révélé au choix de la règle ; une écriture déjà
	 * autoliquidée l'affiche d'emblée.
	 */
	public function testWarningVisibilityNeedsBothRuleAndAccount(): void {

		$visible = fn(Operation $e) => str_contains($this->render($e, TRUE), 'hide') === FALSE;

		$this->assertEquals(TRUE, $visible($this->operation(Operation::VAT_AUTO_LIQUIDATION, '60100000')), 'achat de biens autoliquidé : visible');
		$this->assertEquals(TRUE, $visible($this->operation(Operation::VAT_AUTO_LIQUIDATION, '21540000')), 'immobilisation autoliquidée : visible');

		$this->assertEquals(FALSE, $visible($this->operation(Operation::VAT_AUTO_LIQUIDATION, '62260000')), 'honoraires : prestation, donc masqué');
		$this->assertEquals(FALSE, $visible($this->operation(Operation::VAT_AUTO_LIQUIDATION, '60400000')), 'achats d\'études : prestation au plan général');
		$this->assertEquals(FALSE, $visible($this->operation(Operation::VAT_AUTO_LIQUIDATION)), 'compte pas encore choisi : masqué');
		$this->assertEquals(FALSE, $visible($this->operation(Operation::VAT_STD, '60100000')), 'autre règle de TVA : masqué');
		$this->assertEquals(FALSE, $visible($this->operation(NULL)), 'écriture neuve : masqué');

	}

	/**
	 * Le script réévalue l'affichage à chaque changement : les classes de comptes viennent du PHP,
	 * pour qu'il n'y ait qu'une source à la classification.
	 */
	public function testWarningCarriesAccountClasses(): void {

		$h = $this->render($this->operation(Operation::VAT_AUTO_LIQUIDATION, '60100000'), TRUE);

		$this->assertEquals(TRUE, str_contains($h, 'data-goods-classes="'), 'classes de biens transmises');
		$this->assertEquals(TRUE, str_contains($h, 'data-service-classes="'), 'classes de services transmises');

	}

}
?>
