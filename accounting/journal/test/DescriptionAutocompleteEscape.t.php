<?php
namespace journal;

/**
 * Le libellé proposé à la saisie d'une écriture (`/journal/operation:queryDescription`) reprend ceux
 * des écritures de la structure, dont le libellé d'un virement reçu, écrit par un tiers : il
 * n'atteint la liste qu'échappé, puisque le navigateur l'insère telle quelle (`itemHtml`,
 * `framework/util/static/js/form.js`).
 *
 * Aucune écriture en base.
 *
 * Lancement : dev/test package=journal file=DescriptionAutocompleteEscape
 */
class DescriptionAutocompleteEscapeTest extends \Test {

	const DESCRIPTION = 'VIR <img src=x onerror=alert(1)>';

	public function testTheDescriptionIsEscaped(): void {

		$result = OperationWriteUi::getAutocompleteDescriptions(self::DESCRIPTION);

		$this->assertEquals(encode(self::DESCRIPTION), $result['itemHtml'], 'le HTML de la liste porte le libellé échappé');
		$this->assertEquals(self::DESCRIPTION, $result['itemText'], 'le texte du champ garde le libellé');

	}

	/**
	 * L'écriture choisie pour un report de la clôture (`/journal/operation:queryForDeferral`) : la liste reçoit son
	 * libellé échappé, le champ son texte tel quel, qu'il pose en valeur (`AutocompleteField`, `form.js`) sans le décoder.
	 */
	public function testTheDeferralOperationIsEscapedOnlyInTheList(): void {

		$description = 'Contrats d\'entretien '.self::DESCRIPTION;

		$result = OperationWriteUi::getAutocompleteDeferral(new \structure\Structure(), new Operation([
			'id' => 1,
			'date' => '2025-12-10',
			'accountLabel' => '61560000',
			'description' => $description,
			'document' => 'ZZR-FX-ENTRETIEN',
			'type' => Operation::DEBIT,
			'amount' => 240.0,
			'thirdParty' => new \thirdParty\ThirdParty(),
		]));

		$this->assertTrue(str_contains($result['itemHtml'], encode($description)), 'le HTML de la liste porte le libellé échappé');
		$this->assertTrue(str_starts_with($result['itemText'], $description.' - '), 'le texte du champ garde le libellé, apostrophe comprise');

	}

}
?>
