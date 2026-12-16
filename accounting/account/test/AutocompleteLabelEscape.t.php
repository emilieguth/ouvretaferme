<?php
namespace account;

/**
 * Le numéro de compte proposé à la saisie d'une écriture (`/account/:queryLabel`) vient des
 * écritures de la structure, et le texte tapé y est mis en gras : l'un et l'autre n'atteignent la
 * liste qu'échappés, puisque le navigateur l'insère telle quelle (`itemHtml`,
 * `framework/util/static/js/form.js`).
 *
 * Aucune écriture en base : la structure est construite en mémoire.
 *
 * Lancement : dev/test package=account file=AutocompleteLabelEscape
 */
class AutocompleteLabelEscapeTest extends \Test {

	const QUERY = '<img src=x onerror=alert(1)>';

	public function testTheTypedTextAndTheLabelAreEscaped(): void {

		$result = AccountUi::getAutocompleteLabel(self::QUERY, new \structure\Structure(['id' => 1]), '411'.self::QUERY);

		$this->assertFalse(str_contains($result['itemHtml'], self::QUERY), 'ni le texte tapé ni le numéro n\'atteignent la liste tels quels');
		$this->assertEquals('411<b>'.encode(self::QUERY).'</b>', $result['itemHtml'], 'le texte tapé reste en gras, échappé, dans le numéro échappé');

	}

	public function testALabelWithoutTheTypedTextIsEscaped(): void {

		$result = AccountUi::getAutocompleteLabel('512', new \structure\Structure(['id' => 1]), '411'.self::QUERY);

		$this->assertEquals('411'.encode(self::QUERY), $result['itemHtml'], 'le numéro est échappé même sans texte tapé à y trouver');

	}

	public function testTheFieldTextKeepsTheLabel(): void {

		// itemText est posé dans input.value (form.js), qui ne décode pas d'entité : échappé, « 411METS& » deviendrait « 411METS&amp; » dans le champ.
		$result = AccountUi::getAutocompleteLabel('411', new \structure\Structure(['id' => 1]), '411METS&');

		$this->assertEquals('411METS&', $result['itemText'], 'le champ reçoit le numéro tel quel');

	}

}
?>
