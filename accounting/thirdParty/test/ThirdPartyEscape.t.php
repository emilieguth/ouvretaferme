<?php
namespace thirdParty;

/**
 * Le nom d'un tiers est saisi par la structure, ou repris d'un import et d'une facture reçue : il
 * n'atteint la page qu'échappé, dans le panneau de rattachement d'un client comme dans la liste
 * d'un champ de tiers, que le navigateur insère telle quelle (`itemHtml`, `form.js`).
 *
 * Lancement : dev/test package=thirdParty file=ThirdPartyEscape
 */
class ThirdPartyEscapeTest extends \account\AccountingTest {

	const NAME = '<img src=x onerror=alert(1)>';

	public function testTheAttachPanelEscapesTheName(): void {

		$eThirdParty = $this->createThirdParty();

		$eCustomer = new \selling\Customer(['structure' => $this->eStructure, 'user' => new \user\User(), 'thirdParty' => new ThirdParty()]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'commercialName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => 'TEST',
			'lastName' => 'Client rattaché',
			'commercialName' => '',
			'email' => '',
			'deliveryCountry' => $this->eStructure['legalCountry']['id'],
			'invoiceCountry' => $this->eStructure['legalCountry']['id'],
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'contrôle du décor : le client se crée');

		\selling\CustomerLib::create($eCustomer);
		\selling\CustomerLib::associateThirdParty($eCustomer, $eThirdParty);

		$eThirdParty = ThirdPartyLib::getById($eThirdParty['id']);
		$eThirdParty['cCustomer'] = ThirdPartyLib::getCustomersByThirdParty($eThirdParty);

		$this->assertEquals(1, $eThirdParty['cCustomer']->count(), 'contrôle du décor : le client est rattaché au tiers');

		$body = new ThirdPartyUi()->attachCustomer(\structure\Structure::getConnected(), $eThirdParty)->body;

		$this->assertFalse(str_contains($body, self::NAME), 'le nom n\'atteint jamais le panneau tel quel');
		$this->assertTrue(str_contains($body, encode(self::NAME)), 'il y est échappé');

	}

	public function testTheAutocompleteEscapesTheName(): void {

		$eThirdParty = $this->createThirdParty();

		$result = ThirdPartyUi::getAutocomplete($this->eStructure, $eThirdParty);

		$this->assertEquals(encode(self::NAME), $result['itemHtml'], 'le HTML de la liste porte le nom échappé');
		$this->assertEquals(self::NAME, $result['itemText'], 'le texte du champ garde le nom saisi');

	}

	private function createThirdParty(): ThirdParty {

		$fw = new \FailWatch();

		$eThirdParty = new ThirdParty();
		$eThirdParty->build(['name'], ['name' => self::NAME], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'contrôle du décor : un nom qui porte du HTML se saisit');

		ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

}
?>
