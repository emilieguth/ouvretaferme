<?php
namespace bank;

/**
 * L'opération bancaire proposée dans un champ de recherche (`CashflowUi::getAutocomplete()`) : la liste reçoit son
 * libellé échappé, écrit par la banque ou par un tiers, le champ son texte tel quel, qu'il pose en valeur
 * (`AutocompleteField`, `framework/util/static/js/form.js`) sans le décoder.
 *
 * Aucune écriture en base.
 *
 * Lancement : dev/test package=bank file=CashflowAutocompleteEscape
 */
class CashflowAutocompleteEscapeTest extends \Test {

	const MEMO = 'PRLV L\'entretien <img src=x onerror=alert(1)>';

	public function testTheMemoIsEscapedOnlyInTheList(): void {

		foreach([TRUE, FALSE] as $isCashReceipts) {

			$result = CashflowUi::getAutocomplete(new Cashflow([
				'id' => 1,
				'date' => '2025-12-10',
				'amount' => -240.0,
				'memo' => self::MEMO,
				'name' => NULL,
			]), $isCashReceipts);

			$label = $isCashReceipts ? 'au livre des recettes' : 'en comptabilité complète';

			$this->assertTrue(str_contains($result['itemHtml'], encode(self::MEMO)), $label.' : le HTML de la liste porte le libellé échappé');
			$this->assertTrue(str_starts_with($result['itemText'], self::MEMO.' ('), $label.' : le texte du champ garde le libellé, apostrophe comprise');

		}

	}

}
?>
