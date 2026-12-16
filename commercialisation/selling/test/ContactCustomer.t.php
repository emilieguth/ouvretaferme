<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Ce que la vente apporte aux contacts de base/mail, qui lisent et écrivent les clients par appel
 * direct entre code fermé.
 *
 * Ce qui s'y prouve :
 *
 * 1. le contact d'une adresse dit si elle appartient à un client actif, à des clients tous
 *    désactivés, ou à aucun client (`activeCustomer`), à la création du client comme à la création
 *    du contact, et suit le statut du client ;
 * 2. une adresse changée désactive l'ancien contact et en crée un pour la nouvelle ;
 * 3. un client supprimé désactive le contact de son adresse, sauf si un autre client la porte ;
 * 4. la recherche des contacts filtre par catégorie de client, et rend les clients de chaque adresse ;
 * 5. l'autocomplétion trouve un contact par le nom de son client.
 *
 * Tout se joue en transaction annulée par tearDown(), la base de dev étant partagée.
 *
 * Lancement : dev/test package=selling file=ContactCustomer
 */
class ContactCustomerTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	/** La structure de référence, F1 du décor, dont ce fichier n'exige que d'exister. */
	const STRUCTURE = \structure\FixtureLib::F1;

	protected \structure\Structure $eStructure;

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

	}

	public function setUp(): void {

		parent::setUp();

		$this->openStructure($this->eStructure);

	}

	protected function createCustomer(string $email, string $type = Customer::PRIVATE): Customer {

		// Monté sans build() : le formulaire vérifierait l'adresse de facturation et le pays, que ce
		// test ne lit pas.
		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => $type,
			'destination' => ($type === Customer::PRIVATE) ? Customer::INDIVIDUAL : NULL,
			'firstName' => ($type === Customer::PRIVATE) ? 'Contact' : NULL,
			'lastName' => ($type === Customer::PRIVATE) ? 'Zzcontact'.uniqid() : NULL,
			'commercialName' => ($type === Customer::PRO) ? 'Zzcontact'.uniqid() : NULL,
			'email' => $email,
			'invoiceCountry' => $this->eStructure['legalCountry'],
			'deliveryCountry' => $this->eStructure['legalCountry'],
			'user' => new \user\User()
		]);

		CustomerLib::create($eCustomer);

		return Customer::model()
			->select(Customer::getSelection())
			->whereId($eCustomer['id'])
			->get();

	}

	protected function getContact(string $email): \mail\Contact {
		return \mail\ContactLib::get($this->eStructure, $email);
	}

	protected function createEmail(): string {
		return 'zzcontact-'.uniqid().'@example.org';
	}

	public function testActiveCustomerFollowsTheCustomers(): void {

		if($this->assertDecorPresent($this->eStructure->notEmpty(), 'la structure F1 #'.self::STRUCTURE) === FALSE) {
			return;
		}

		$emailAlone = $this->createEmail();

		$this->assertEquals(NULL, \mail\ContactLib::autoCreate($this->eStructure, $emailAlone)['activeCustomer'], 'une adresse sans client ne dit rien');

		$email = $this->createEmail();
		$eCustomer = $this->createCustomer($email);

		$this->assertTrue($this->getContact($email)['activeCustomer'], 'le client créé rend son contact actif');

		$eCustomer['status'] = Customer::INACTIVE;
		CustomerLib::update($eCustomer, ['status']);

		$this->assertFalse($this->getContact($email)['activeCustomer'], 'le client désactivé désactive son contact');

		\mail\ContactLib::autoCreate($this->eStructure, $email);

		$this->assertFalse($this->getContact($email)['activeCustomer'], 'le contact recréé lit le client désactivé');

	}

	public function testEmailChangeMovesTheContact(): void {

		if($this->assertDecorPresent($this->eStructure->notEmpty(), 'la structure F1 #'.self::STRUCTURE) === FALSE) {
			return;
		}

		$emailOld = $this->createEmail();
		$emailNew = $this->createEmail();

		$eCustomer = $this->createCustomer($emailOld);

		$eCustomer['oldEmail'] = $emailOld;
		$eCustomer['email'] = $emailNew;
		CustomerLib::update($eCustomer, ['email']);

		$eContactOld = $this->getContact($emailOld);

		$this->assertFalse($eContactOld['active'], 'l\'ancienne adresse ne reçoit plus les campagnes');
		$this->assertEquals(NULL, $eContactOld['activeCustomer'], 'et n\'appartient plus à aucun client');
		$this->assertTrue($this->getContact($emailNew)['activeCustomer'], 'la nouvelle adresse a son contact');

	}

	public function testDeletedCustomerDeactivatesTheLastContact(): void {

		if($this->assertDecorPresent($this->eStructure->notEmpty(), 'la structure F1 #'.self::STRUCTURE) === FALSE) {
			return;
		}

		$email = $this->createEmail();

		$eCustomerFirst = $this->createCustomer($email);
		$eCustomerSecond = $this->createCustomer($email);

		CustomerLib::delete($eCustomerFirst);

		$this->assertTrue($this->getContact($email)['active'], 'un autre client porte encore l\'adresse');

		CustomerLib::delete($eCustomerSecond);

		$eContact = $this->getContact($email);

		$this->assertFalse($eContact['active'], 'le dernier client parti, le contact ne reçoit plus les campagnes');
		$this->assertEquals(NULL, $eContact['activeCustomer'], 'et n\'appartient plus à aucun client');

	}

	public function testSearchFiltersOnTheCustomerCategory(): void {

		if($this->assertDecorPresent($this->eStructure->notEmpty(), 'la structure F1 #'.self::STRUCTURE) === FALSE) {
			return;
		}

		$emailPrivate = $this->createEmail();
		$emailPro = $this->createEmail();

		$eCustomerPrivate = $this->createCustomer($emailPrivate);
		$this->createCustomer($emailPro, Customer::PRO);

		$search = \mail\ContactLib::getSearch($this->eStructure, ['category' => Customer::PRIVATE]);

		$this->assertTrue($search->get('shop')->empty(), 'la recherche porte le filtre de boutique de la vente');
		$this->assertTrue($search->get('cShop') instanceof \Collection, 'et les boutiques à proposer');

		$cContact = \mail\ContactLib::getByStructure($this->eStructure, withCustomer: TRUE, search: $search);

		$emails = $cContact->getColumn('email');

		$this->assertTrue(in_array($emailPrivate, $emails, TRUE), 'le contact du particulier est retenu');
		$this->assertFalse(in_array($emailPro, $emails, TRUE), 'celui du professionnel est écarté');

		$eContact = $cContact->find(fn(\mail\Contact $eContact) => $eContact['email'] === $emailPrivate)->first();

		$this->assertEquals([$eCustomerPrivate['id']], $eContact['cCustomer']->getIds(), 'le contact porte son client');

	}

	public function testQueryFindsTheContactByItsCustomer(): void {

		if($this->assertDecorPresent($this->eStructure->notEmpty(), 'la structure F1 #'.self::STRUCTURE) === FALSE) {
			return;
		}

		$email = $this->createEmail();
		$eCustomer = $this->createCustomer($email, Customer::PRO);

		$cContact = \mail\ContactLib::getFromQuery($eCustomer['name'], $this->eStructure);

		$this->assertEquals([$email], $cContact->getColumn('email'), 'le nom du client trouve son adresse');
		$this->assertEquals([$eCustomer['name']], $cContact->first()['cCustomer']->getColumn('name'), 'et le contact porte le nom du client');

	}

}
?>
