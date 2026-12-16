<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Une personne que la structure connaît par son adresse, puis qui crée son compte, garde sa fiche.
 *
 * Cherchée par le seul compte (`CustomerLib::getByUserAndStructure()`), la fiche sans compte n'est
 * plus trouvée, et `getOrAutocreateByStructure()` en crée une seconde pour la même personne : c'est
 * ce que fait l'AMAP chez le producteur dès qu'un adhérent accepte son invitation. Ce fichier prouve
 * que `getByUserOrEmailAndStructure()` la retrouve, que `getOrAttachByStructure()` lui donne le
 * compte au lieu d'en créer une, que l'adresse suffit, vérifiée ou non (décidé le
 * 2026-11-24), et que la borne de structure tient.
 *
 * Tout se joue dans la transaction annulée de `TransactionTest`, la base de dev étant partagée.
 *
 * Lancement : dev/test package=selling file=CustomerAttachUser
 */
class CustomerAttachUserTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const STRUCTURE = \structure\FixtureLib::F1;

	const STRUCTURE_OTHER = \structure\FixtureLib::F2;

	protected \structure\Structure $eStructure;
	protected \structure\Structure $eStructureOther;

	protected ?string $missing = NULL;

	public function init(): void {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		$this->eStructureOther = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE_OTHER)
			->get();

		if($this->eStructure->empty() or $this->eStructureOther->empty()) {
			$this->missing = 'les structures #'.self::STRUCTURE.' et #'.self::STRUCTURE_OTHER.' du décor sont introuvables : sème le décor par structure/configure/fixtureAi write=1';
		}

	}

	public function setUp(): void {

		parent::setUp();

		if($this->missing === NULL) {
			$this->openStructure($this->eStructure);
		}

	}

	protected function assertStructures(): bool {

		if($this->missing !== NULL) {
			return $this->assertFail($this->missing);
		}

		return TRUE;

	}

	protected function getTransactionModel(): \ModuleModel {
		return new CustomerModel();
	}

	protected function createUser(string $email, bool $verified): \user\User {

		$eUser = new \user\User([
			'type' => \user\User::PRIVATE,
			'firstName' => 'zzTest',
			'lastName' => 'Rattachement',
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		\user\UserLib::create($eUser, $verified);

		return \user\UserLib::getById($eUser['id'], \user\User::getSelection());

	}

	protected function createCustomer(string $email, \structure\Structure $eStructure = new \structure\Structure()): Customer {

		if($eStructure->empty()) {
			$eStructure = $this->eStructure;
		}

		$e = new Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$e->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => Customer::PRIVATE,
			'firstName' => 'zzTest',
			'lastName' => 'Rattachement'.uniqid(),
			'email' => $email,
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('fiche de décor refusée : '.json_encode($fw->get())));

		CustomerLib::create($e);

		return $e;

	}

	protected function countByEmail(string $email, \structure\Structure $eStructure): int {

		return Customer::model()
			->whereEmail($email)
			->whereStructure($eStructure)
			->count();

	}

	/** Le cas du défaut : la fiche sans compte est retrouvée, puis reçoit le compte, et aucune ne nait. */
	public function testVerifiedAccountTakesTheFicheWithoutUser(): void {

		if($this->assertStructures() === FALSE) {
			return;
		}

		$email = 'zztest.rattachement.'.uniqid().'@example.org';

		$eCustomer = $this->createCustomer($email);
		$eUser = $this->createUser($email, TRUE);

		$this->assertTrue(CustomerLib::getByUserAndStructure($eUser, $this->eStructure)->empty(), 'par le seul compte, la fiche n\'est pas trouvée');
		$this->assertEquals($eCustomer['id'], CustomerLib::getByUserOrEmailAndStructure($eUser, $this->eStructure)['id'], 'par le compte puis l\'adresse, elle l\'est');

		$eCustomerAttached = CustomerLib::getOrAttachByStructure($eUser, $this->eStructure);

		$this->assertEquals($eCustomer['id'], $eCustomerAttached['id'], 'la fiche rendue est celle qui existait');
		$this->assertEquals($eUser['id'], $eCustomerAttached['user']['id'], 'elle porte le compte');
		$this->assertEquals(1, $this->countByEmail($email, $this->eStructure), 'aucune seconde fiche');

		$this->assertEquals($eCustomer['id'], CustomerLib::getOrAttachByStructure($eUser, $this->eStructure)['id'], 'le second appel rend la même fiche');

	}

	/** Une adresse non vérifiée désigne aussi la fiche, et le compte la reçoit. */
	public function testUnverifiedAccountTakesTheFiche(): void {

		if($this->assertStructures() === FALSE) {
			return;
		}

		$email = 'zztest.rattachement.'.uniqid().'@example.org';

		$eCustomer = $this->createCustomer($email);
		$eUser = $this->createUser($email, FALSE);

		$this->assertEquals($eCustomer['id'], CustomerLib::getByUserOrEmailAndStructure($eUser, $this->eStructure)['id'], 'une adresse non vérifiée trouve la fiche');

		$eCustomerAttached = CustomerLib::getOrAttachByStructure($eUser, $this->eStructure);

		$this->assertEquals($eCustomer['id'], $eCustomerAttached['id'], 'la fiche rendue est celle qui existait');
		$this->assertEquals($eUser['id'], $eCustomerAttached['user']['id'], 'elle porte le compte');
		$this->assertEquals(1, $this->countByEmail($email, $this->eStructure), 'aucune seconde fiche');

	}

	/** La fiche d'une autre structure ne se rattache pas. */
	public function testFicheOfAnotherStructureIsIgnored(): void {

		if($this->assertStructures() === FALSE) {
			return;
		}

		$email = 'zztest.rattachement.'.uniqid().'@example.org';

		$this->inStructure($this->eStructureOther, fn() => $this->createCustomer($email, $this->eStructureOther));
		$eUser = $this->createUser($email, TRUE);

		$this->assertTrue(CustomerLib::getByUserOrEmailAndStructure($eUser, $this->eStructure)->empty(), 'une fiche ailleurs ne compte pas');

	}

	/** Le compte qui a déjà sa fiche la garde, même quand une fiche sans compte porte son adresse. */
	public function testFicheOfTheAccountWins(): void {

		if($this->assertStructures() === FALSE) {
			return;
		}

		$email = 'zztest.rattachement.'.uniqid().'@example.org';

		$eUser = $this->createUser($email, TRUE);
		$eCustomerUser = CustomerLib::getOrAutocreateByStructure($eUser, $this->eStructure);
		$eCustomer = $this->createCustomer($email);

		$this->assertEquals($eCustomerUser['id'], CustomerLib::getByUserOrEmailAndStructure($eUser, $this->eStructure)['id']);
		$this->assertEquals($eCustomerUser['id'], CustomerLib::getOrAttachByStructure($eUser, $this->eStructure)['id']);

		$eCustomerKept = Customer::model()
			->select('user')
			->whereId($eCustomer['id'])
			->get();

		$this->assertTrue($eCustomerKept['user']->empty(), 'la fiche sans compte reste sans compte');

	}

}
?>
