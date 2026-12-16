<?php
namespace selling;

/**
 * La liste des clients d'une structure qui n'en a encore aucun ouvre le formulaire de création sur place
 * (`selling/view/index.v.php`), sans passer par la page `selling/customer:create`. Le particulier y poste son pays de
 * facturation en champ caché, que `CustomerLib::getPropertiesDefault()` exige : le formulaire le prend sur le pays
 * légal de la structure, quel que soit le chemin qui l'ouvre.
 *
 * Lancement : dev/test package=selling file=CustomerCreateFirst
 */
class CustomerCreateFirstTest extends \catalog\CatalogFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	public function testFirstCustomerFormPostsTheInvoiceCountry(): void {

		// Le client tel que la liste vide le construit
		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'user' => new \user\User(),
			'invoiceStreet1' => NULL,
			'invoiceCity' => NULL,
			'nGroup' => 0
		]);

		$body = new CustomerUi()->create($eCustomer)->body;

		$country = (string)$this->eStructure['legalCountry']['id'];

		// Le point de vente et le particulier posent chacun le leur, la catégorie choisie décidant lequel part
		preg_match_all('/<input[^>]*name="invoiceCountry"[^>]*>/', $body, $inputs);

		$this->assertEquals(2, count($inputs[0]), 'témoin : les deux champs du pays de facturation');

		foreach($inputs[0] as $input) {
			$this->assertEquals(1, preg_match('/value="'.$country.'"/', $input), 'le pays de facturation part avec le formulaire : '.$input);
		}

	}

	/** `hasVat` est NULL tant que la structure n'a pas dit si elle est redevable de la TVA. */
	public function testFormOpensWithoutVatAnswer(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F3);

		$this->assertEquals(NULL, $eStructure->conf()['hasVat'], 'témoin : la structure n\'a pas répondu sur la TVA');

		$eCustomer = new Customer([
			'structure' => $eStructure,
			'user' => new \user\User(),
			'invoiceStreet1' => NULL,
			'invoiceCity' => NULL,
			'nGroup' => 0
		]);

		$body = new CustomerUi()->create($eCustomer)->body;

		// Non redevable tant qu'elle n'a pas dit oui : le régime de TVA du client part en champ caché
		$this->assertEquals(1, preg_match('/<input[^>]*type="hidden"[^>]*name="vatApplication"[^>]*>|<input[^>]*name="vatApplication"[^>]*type="hidden"[^>]*>/', $body), 'le formulaire s\'ouvre, sans demander le régime de TVA');

	}

}
