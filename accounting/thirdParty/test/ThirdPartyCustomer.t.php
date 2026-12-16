<?php
namespace thirdParty;

/**
 * Le tiers né avec le client (`ThirdPartyLib::getOrCreateByCustomer()`, chantier ticket-balance, lot
 * client-tiers) : celui que la fiche désigne, sinon celui de son SIREN, sinon celui de son nom, sinon un
 * tiers neuf portant son nom, son SIRET et son SIREN, auquel le client se rattache. Le tiers neuf retrouve
 * les justificatifs déjà lus de son SIREN par ce qu'ils portent en base : les clés de lecture sont vidées,
 * et aucune lecture n'est demandée à la file.
 *
 * Lancement : dev/test package=thirdParty file=ThirdPartyCustomer
 */
class ThirdPartyCustomerTest extends \proof\ProofFixtureTest {

	private int $thirdPartiesBefore = 0;

	public function setUp(): void {

		// Les clés de la dev sont facturées : sans modèle déclaré, tout appel qui partirait lève
		\help\LanguageModelLib::setModels([]);

		parent::setUp();

		$this->thirdPartiesBefore = ThirdParty::model()->count();

	}

	public function tearDown(): void {

		\help\LanguageModelLib::setModels(NULL);

		parent::tearDown();

	}

	public function testLinkedKeepsItsThirdParty(): void {

		$eThirdParty = $this->createThirdParty('Client rattaché '.uniqid(), $this->getSiren());
		$eCustomer = $this->createCustomer('Autre nom '.uniqid(), NULL, $eThirdParty);

		$this->assertTrue(ThirdPartyLib::getOrCreateByCustomer($eCustomer)->is($eThirdParty), 'le tiers de la fiche est rendu');
		$this->assertEquals(0, $this->countCreated(), 'aucun tiers ne naît');

	}

	public function testFoundBySiren(): void {

		$siren = $this->getSiren();

		$eThirdParty = $this->createThirdParty('Tiers du SIREN '.uniqid(), $siren);
		$eCustomer = $this->createCustomer('Nom du client '.uniqid(), $siren.'00017');

		$this->assertTrue(ThirdPartyLib::getOrCreateByCustomer($eCustomer)->is($eThirdParty), 'le tiers du SIREN est rendu malgré un autre nom');
		$this->assertTrue($this->getLinked($eCustomer)->is($eThirdParty), 'et le client y est rattaché');

	}

	public function testSeveralSirenDecidedBySiret(): void {

		$siren = $this->getSiren();

		$this->createThirdParty('Établissement A '.uniqid(), NULL, $siren.'00017');
		$eThirdPartySiret = $this->createThirdParty('Établissement B '.uniqid(), NULL, $siren.'00025');

		$eCustomer = $this->createCustomer('Nom du client '.uniqid(), $siren.'00025');

		$this->assertTrue(ThirdPartyLib::getOrCreateByCustomer($eCustomer)->is($eThirdPartySiret), 'plusieurs tiers du SIREN : celui du même SIRET');
		$this->assertTrue($this->getLinked($eCustomer)->is($eThirdPartySiret), 'et le client y est rattaché');

	}

	/** Le SIRET est unique parmi les tiers : celui qui le porte représente le client, même si sa colonne SIREN le contredit. */
	public function testFoundBySiretDespiteItsSiren(): void {

		$siren = $this->getSiren();

		$eThirdParty = $this->createThirdParty('Établissement '.uniqid(), $this->getSirenOther($siren), $siren.'00017');
		$eCustomer = $this->createCustomer('Nom du client '.uniqid(), $siren.'00017');

		$this->assertTrue(ThirdPartyLib::getOrCreateByCustomer($eCustomer)->is($eThirdParty), 'le tiers du même SIRET est rendu');
		$this->assertTrue($this->getLinked($eCustomer)->is($eThirdParty), 'et le client y est rattaché');

		$eCustomerCollision = $this->createCustomer('Autre nom '.uniqid(), $siren.'00017');

		$this->assertTrue(ThirdPartyLib::createByCustomer($eCustomerCollision)->is($eThirdParty), 'une création refusée sur le SIRET se rattache au tiers qui le porte');
		$this->assertEquals(0, $this->countCreated(), 'et aucun tiers ne naît');

	}

	public function testFoundByNameWithoutSiren(): void {

		$name = 'Magasin homonyme '.uniqid();

		$eThirdParty = $this->createThirdParty($name, NULL);
		$eCustomer = $this->createCustomer($name, $this->getSiren().'00017');

		$this->assertTrue(ThirdPartyLib::getOrCreateByCustomer($eCustomer)->is($eThirdParty), 'un tiers du même nom sans SIREN représente le client');
		$this->assertTrue($this->getLinked($eCustomer)->is($eThirdParty), 'et le client y est rattaché');

	}

	/** Le nom est unique : aucun tiers ne peut naître, et le tiers rendu garde l'écriture de l'import sans représenter le client. */
	public function testNameWithContrarySirenIsNotLinked(): void {

		$name = 'Magasin homonyme '.uniqid();
		$siren = $this->getSiren();

		$eThirdParty = $this->createThirdParty($name, $siren);
		$eCustomer = $this->createCustomer($name, $this->getSirenOther($siren).'00017');

		$this->assertTrue(ThirdPartyLib::getOrCreateByCustomer($eCustomer)->is($eThirdParty), 'l\'homonyme est rendu à l\'import');
		$this->assertTrue($this->getLinked($eCustomer)->empty(), 'mais le client au SIREN contraire n\'y est pas rattaché');
		$this->assertEquals(0, $this->countCreated(), 'et aucun tiers ne naît');

	}

	public function testCreatedWithItsIdentityMatchesTheReadProofs(): void {

		$siren = $this->getSiren();
		$name = 'Magasin neuf '.uniqid();

		$eProof = $this->depositRead('Nom lu sur la facture '.uniqid(), $siren);
		$eProofOther = $this->depositRead('Nom lu sur la facture '.uniqid(), $this->getSirenOther($siren));

		$readsBefore = $this->countReadTasks();

		$eCustomer = $this->createCustomer($name, $siren.'00017');

		$eThirdParty = ThirdPartyLib::getOrCreateByCustomer($eCustomer);

		$this->assertEquals(1, $this->countCreated(), 'un tiers naît');
		$this->assertEquals($name, $eThirdParty['name'], 'au nom du client');
		$this->assertEquals($siren.'00017', ThirdPartyLib::getById($eThirdParty['id'])['siret'], 'avec son SIRET');
		$this->assertEquals($siren, ThirdPartyLib::getById($eThirdParty['id'])['siren'], 'et son SIREN');
		$this->assertTrue($this->getLinked($eCustomer)->is($eThirdParty), 'le client y est rattaché');

		$this->assertTrue($this->reload($eProof)['thirdParty']->is($eThirdParty), 'le justificatif déjà lu du même SIREN le retrouve');
		$this->assertTrue($this->reload($eProofOther)['thirdParty']->empty(), 'pas celui d\'un autre SIREN');
		$this->assertEquals($readsBefore, $this->countReadTasks(), 'sans qu\'aucune lecture soit demandée');
		$this->assertEquals(\proof\Proof::READ, $this->reload($eProof)['reading'], 'ni rejouée');

	}

	public function testCreatedWithoutSiret(): void {

		$name = 'Client sans SIRET '.uniqid();

		$eThirdParty = ThirdPartyLib::getOrCreateByCustomer($this->createCustomer($name, NULL));

		$this->assertEquals($name, $eThirdParty['name'], 'le tiers naît au nom du client');
		$this->assertEquals(NULL, ThirdPartyLib::getById($eThirdParty['id'])['siren'], 'sans SIREN');

	}

	/** Le rattachement posé par un premier appel se voit au suivant, même sur l'élément d'avant. */
	public function testSecondCallFindsTheLink(): void {

		$eCustomer = $this->createCustomer('Client de deux règlements '.uniqid(), $this->getSiren().'00017');

		$eThirdPartyFirst = ThirdPartyLib::getOrCreateByCustomer($eCustomer);
		$eThirdPartySecond = ThirdPartyLib::getOrCreateByCustomer($eCustomer);

		$this->assertTrue($eThirdPartySecond->is($eThirdPartyFirst), 'le même tiers');
		$this->assertEquals(1, $this->countCreated(), 'né une seule fois');

	}

	/**
	 * Deux confirmations simultanées : la seconde crée après que la première a créé. L'unicité du nom refuse
	 * l'écriture, et la seconde se rattache au tiers de la première ; la transaction reste équilibrée.
	 */
	public function testCreationCollisionLinksTheExisting(): void {

		$name = 'Magasin confirmé deux fois '.uniqid();
		$siren = $this->getSiren();

		$eThirdParty = $this->createThirdParty($name, $siren);
		$eCustomer = $this->createCustomer($name, $siren.'00017');

		$this->assertTrue(ThirdPartyLib::createByCustomer($eCustomer)->is($eThirdParty), 'le tiers déjà créé est rendu');
		$this->assertTrue($this->getLinked($eCustomer)->is($eThirdParty), 'et le client y est rattaché');
		$this->assertEquals(0, $this->countCreated(), 'aucun second tiers');

		$eCustomerContrary = $this->createCustomer('Autre magasin '.uniqid(), $this->getSirenOther($siren).'00017');
		$eCustomerContrary['name'] = $name;

		ThirdPartyLib::createByCustomer($eCustomerContrary);

		$this->assertTrue($this->getLinked($eCustomerContrary)->empty(), 'un homonyme au SIREN contraire ne se rattache pas');

		// Une écriture suivante passe : create() refusé n'a pas laissé de transaction ouverte en trop
		$this->assertTrue(ThirdPartyLib::getOrCreateByCustomer($this->createCustomer('Après la collision '.uniqid(), NULL))->notEmpty(), 'l\'écriture suivante aboutit');

	}

	/** Un particulier est une personne physique : son tiers neuf en prend la nature, le nom et le prénom. */
	public function testPrivateGivesNaturalPerson(): void {

		$eCustomer = $this->createCustomerPrivate('Morel'.uniqid(), 'Claire');

		$eThirdParty = ThirdPartyLib::getById(ThirdPartyLib::getOrCreateByCustomer($eCustomer)['id']);

		$this->assertEquals(ThirdParty::NATURAL, $eThirdParty['type'], 'le tiers d\'un particulier est une personne physique');
		$this->assertEquals($eCustomer['lastName'], $eThirdParty['lastName'], 'avec le nom de la fiche');
		$this->assertEquals('Claire', $eThirdParty['firstNames'], 'et son prénom');

	}

	/** Un point de vente est un particulier sans être une personne : son tiers reste sans nature. */
	public function testCollectiveLeavesTheNatureEmpty(): void {

		$eCustomer = $this->createCustomerPrivate('Marché '.uniqid(), NULL, \selling\Customer::COLLECTIVE);

		$eThirdParty = ThirdPartyLib::getOrCreateByCustomer($eCustomer);

		$this->assertEquals(NULL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'aucune nature posée');

	}

	/** Une nature déjà posée reste : le client ne contredit ni l'annuaire ni la saisie. */
	public function testPrivateKeepsTheNatureSet(): void {

		$name = 'Homonyme '.uniqid();

		$eThirdParty = $this->createThirdParty($name, NULL);
		ThirdPartyLib::update($eThirdParty->merge(['type' => ThirdParty::LEGAL]), ['type']);

		$eCustomer = $this->createCustomerPrivate($name, NULL);

		ThirdPartyLib::getOrCreateByCustomer($eCustomer);

		$this->assertEquals(ThirdParty::LEGAL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'la personne morale le reste');

	}

	/** Un tiers qu'un client professionnel désigne, ou qui porte un SIREN, est une entreprise : un particulier rattaché ne la change pas. */
	public function testPrivateLeavesACompanyWithoutNature(): void {

		$eThirdPartyPro = $this->createThirdParty('Magasin du particulier '.uniqid(), NULL);
		$this->createCustomer('Magasin '.uniqid(), NULL, $eThirdPartyPro);

		$eCustomer = $this->createCustomerPrivate('Faure'.uniqid(), 'Nina');
		$eCustomer['thirdParty'] = $eThirdPartyPro;
		\selling\CustomerLib::update($eCustomer, ['thirdParty']);

		$this->assertEquals(NULL, ThirdPartyLib::getById($eThirdPartyPro['id'])['type'], 'le tiers d\'un client professionnel reste sans nature');

		$eThirdPartySiren = $this->createThirdParty('Tiers au SIREN '.uniqid(), $this->getSiren());

		$eCustomer = $this->createCustomerPrivate('Durand'.uniqid(), 'Marc');
		$eCustomer['thirdParty'] = $eThirdPartySiren;
		\selling\CustomerLib::update($eCustomer, ['thirdParty']);

		$this->assertEquals(NULL, ThirdPartyLib::getById($eThirdPartySiren['id'])['type'], 'le tiers qui porte un SIREN attend l\'annuaire');

	}

	/** Un professionnel peut être une entreprise individuelle : la nature vient de son SIREN, pas du client. */
	public function testProLeavesTheNatureEmpty(): void {

		$eThirdParty = ThirdPartyLib::getOrCreateByCustomer($this->createCustomer('Magasin '.uniqid(), NULL));

		$this->assertEquals(NULL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'aucune nature posée');

	}

	/** Le rattachement à la main depuis la fiche du tiers passe par la modification du client. */
	public function testPrivateAttachedByHandGivesNaturalPerson(): void {

		$eThirdParty = $this->createThirdParty('Tiers sans nature '.uniqid(), NULL);
		$eCustomer = $this->createCustomerPrivate('Blanc'.uniqid(), 'Hugo');

		$eCustomer['thirdParty'] = $eThirdParty;
		\selling\CustomerLib::update($eCustomer, ['thirdParty']);

		$eThirdParty = ThirdPartyLib::getById($eThirdParty['id']);

		$this->assertEquals(ThirdParty::NATURAL, $eThirdParty['type'], 'le tiers rattaché devient une personne physique');
		$this->assertEquals('Hugo', $eThirdParty['firstNames'], 'avec le prénom du client');

	}

	private function countCreated(): int {
		return ThirdParty::model()->count() - $this->thirdPartiesBefore;
	}

	private function countReadTasks(): int {

		return \queue\Task::model()
			->whereReference(\structure\Structure::getConnected()['id'])
			->whereAction(\proof\ReadLib::TREAT)
			->count();

	}

	private function createThirdParty(string $name, ?string $siren, ?string $siret = NULL): ThirdParty {

		$eThirdParty = $this->createThirdPartyByName($name, $siren, $siret);

		// Le tiers du décor ne compte pas parmi ceux qui naissent avec un client
		$this->thirdPartiesBefore++;

		return ThirdPartyLib::getById($eThirdParty['id']);

	}

	private function createCustomer(string $name, ?string $siret, ThirdParty $eThirdParty = new ThirdParty()): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRO,
			'destination' => \selling\Customer::INDIVIDUAL,
			'commercialName' => $name,
			'email' => 'third-party-customer-'.uniqid().'@example.org',
			'siret' => $siret,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			'thirdParty' => $eThirdParty,
		]);

		// Sans build() : le formulaire client exige l'adresse et le contact, que le tiers ne lit pas
		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	private function createCustomerPrivate(string $lastName, ?string $firstName, string $destination = \selling\Customer::INDIVIDUAL): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $this->eStructure,
			'type' => \selling\Customer::PRIVATE,
			'destination' => $destination,
			// Un point de vente porte son nom tel quel, une personne le tire de son nom et de son prénom (fillName())
			'name' => ($destination === \selling\Customer::COLLECTIVE) ? $lastName : NULL,
			'firstName' => $firstName,
			'lastName' => $lastName,
			'email' => 'third-party-private-'.uniqid().'@example.org',
			'siret' => NULL,
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			'thirdParty' => new ThirdParty(),
		]);

		// Sans build() : le formulaire client exige l'adresse, que le tiers ne lit pas
		\selling\CustomerLib::create($eCustomer);

		return \selling\CustomerLib::getById($eCustomer['id']);

	}

	private function getLinked(\selling\Customer $eCustomer): ThirdParty {
		return \selling\CustomerLib::getById($eCustomer['id'])['thirdParty'];
	}

	/** Un autre SIREN à clé juste qu'aucun tiers ne porte. */
	private function getSirenOther(string $siren): string {

		do {
			$sirenOther = $this->getSiren();
		} while($sirenOther === $siren);

		return $sirenOther;

	}

	/** Un justificatif lu au nom et au SIREN donnés, sans tiers reconnu. */
	private function depositRead(string $name, string $siren): \proof\Proof {

		$eProof = $this->depositOk();

		// Sans build() : la lecture pose le nom et le SIREN lus, que le formulaire ne saisit pas
		\proof\Proof::model()->update($eProof, ['thirdPartyName' => $name, 'siren' => $siren, 'reading' => \proof\Proof::READ, 'thirdParty' => NULL]);

		return $this->reload($eProof);

	}

}
?>
