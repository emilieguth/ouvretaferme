<?php
namespace mail;

/**
 * Le nom d'un client, saisi par la structure ou repris du compte d'un acheteur, n'atteint la liste
 * d'un champ de contacts qu'échappé, puisque le navigateur l'insère telle quelle (`itemHtml`,
 * `framework/util/static/js/form.js`).
 *
 * Aucune écriture en base : les éléments sont construits en mémoire.
 *
 * Lancement : dev/test package=mail file=ContactAutocompleteEscape
 */
class ContactAutocompleteEscapeTest extends \Test {

	const NAME = '<img src=x onerror=alert(1)>';

	public function testTheCustomerNameIsEscaped(): void {

		$eContact = new Contact([
			'email' => 'contact@example.com',
			'cCustomer' => new \Collection([new \selling\Customer(['id' => 1, 'name' => self::NAME])]),
		]);

		$result = ContactUi::getAutocomplete($eContact);

		$this->assertFalse(str_contains($result['itemHtml'], self::NAME), 'le nom n\'atteint pas la liste tel quel');
		$this->assertTrue(str_contains($result['itemHtml'], encode(self::NAME)), 'il y est échappé');

	}

}
?>
