<?php
namespace network;

/**
 * La fiche d'une personne suit son adhésion au réseau, son compte à la connexion et à la fermeture, et l'adresse que
 * le réseau lui corrige (`PersonLib`).
 *
 * Décor : le réseau G3 et le groupe de formation G2 (`\structure\FixtureLib`). Les comptes sont semés en
 * `example.org`, et tout se joue dans la transaction de `TransactionTest`.
 *
 * Lancement : dev/test package=network file=Person
 */
class PersonTest extends \dev\TransactionTest {

	private \structure\Structure $eStructureNetwork;
	private \structure\Structure $eStructureEducation;

	protected function getTransactionModel(): \ModuleModel {
		return Person::model();
	}

	public function init(): void {

		$this->eStructureNetwork = \structure\StructureLib::getById(\structure\FixtureLib::G3);
		$this->eStructureEducation = \structure\StructureLib::getById(\structure\FixtureLib::G2);

		// Le retrait d'un membre ouvre la base du réseau, migrée ici une fois, hors de toute transaction : la
		// recopie qui y pose ses tables est du DDL.
		\structure\FixtureLib::connect($this->eStructureNetwork, migrate: TRUE);

	}

	public function tearDown(): void {

		\session\SessionLib::clean();

		parent::tearDown();

	}

	private function createUser(string $name, bool $verified, ?string $email = NULL): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => $name,
			'email' => $email ?? 'zztest.network.'.uniqid().'@example.org',
			'visibility' => \user\User::PUBLIC,
			'roleCustomer' => FALSE,
			'roleProducer' => TRUE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		// Hors build() : le domaine réservé et uniqid() assurent ce que build() vérifierait de l'adresse.
		\user\UserLib::create($eUser, verifiedByDefault: $verified);

		return \user\UserLib::getById($eUser, ['id', 'email', 'verified', 'visibility', 'firstName', 'lastName']);

	}

	private function join(\user\User $eUser, \structure\Structure $eStructure, ?string $inviteKey = NULL, string $role = 'member'): void {

		// Hors build(), comme le pose `InviteLib::acceptMember()`.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, $role),
			'status' => \structure\Member::IN,
			'inviteKey' => $inviteKey
		]));

	}

	private function remove(\user\User $eUser, \structure\Structure $eStructure): void {
		\structure\MemberLib::deleteInternal(\structure\MemberLib::getByUserAndStructure($eUser, $eStructure));
	}

	/**
	 * Une fiche sans compte, comme le réseau la saisit.
	 */
	private function createPerson(string $lastName, ?string $email, \structure\Structure $eStructure = new \structure\Structure()): Person {

		$ePerson = new Person([
			'community' => $eStructure->empty() ? $this->eStructureNetwork : $eStructure,
			'firstName' => 'Saisi',
			'lastName' => $lastName,
			'email' => $email,
			'user' => new \user\User(),
			'status' => Person::ACTIVE
		]);

		// Hors build() : le formulaire de la fiche arrive avec la mise en ligne 4, et le test veut ces valeurs exactes.
		PersonLib::create($ePerson);

		return $this->getPerson($ePerson['id']);

	}

	/**
	 * Une invitation par adresse, ou par lien sans adresse.
	 */
	private function createInvite(?string $email): string {

		$key = 'zztestnetwork'.uniqid();

		$eInvite = new \structure\Invite([
			'structure' => $this->eStructureNetwork,
			'email' => $email,
			'type' => \structure\Invite::MEMBER,
			'memberRole' => \structure\RoleLib::getOne($this->eStructureNetwork, 'member'),
			'key' => $key,
			'status' => \structure\Invite::INVALID
		]);

		// Hors Lib : `InviteLib::create()` envoie l'invitation, et le test ne veut que la ligne que l'acceptation relit.
		\structure\Invite::model()->insert($eInvite);

		return $key;

	}

	private function getUserByEmail(string $email): \user\User {

		return \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail($email)
			->get();

	}

	private function getPerson(int $id): Person {

		return Person::model()
			->select(Person::getSelection())
			->whereId($id)
			->get();

	}

	private function getByUser(\user\User $eUser, \structure\Structure $eStructure = new \structure\Structure()): Person {

		return Person::model()
			->select(Person::getSelection())
			->whereCommunity($eStructure->empty() ? $this->eStructureNetwork : $eStructure)
			->whereUser($eUser)
			->get();

	}

	public function testEntryCreates(): void {

		$eUser = $this->createUser('Nouveau', verified: TRUE);

		$this->join($eUser, $this->eStructureNetwork);

		$ePerson = $this->getByUser($eUser);

		$this->assertTrue($ePerson->notEmpty(), 'l\'entrée dans le réseau pose une fiche au compte');
		$this->assertEquals(Person::ACTIVE, $ePerson['status']);
		$this->assertEquals('Nouveau', $ePerson['lastName'], 'au nom du compte');
		$this->assertEquals(NULL, $ePerson['email'], 'sans l\'adresse du compte, que seul qui administre le réseau lit');

	}

	public function testEntryByInviteAddress(): void {

		$ePersonEntered = $this->createPerson('Saisie par le réseau', 'zztest.network.invite.'.uniqid().'@example.org');

		// Le compte n'a pas l'adresse de l'invitation : c'est elle qui désigne la fiche.
		$eUser = $this->createUser('Compte', verified: FALSE);

		$this->join($eUser, $this->eStructureNetwork, $this->createInvite($ePersonEntered['email']));

		$ePerson = $this->getPerson($ePersonEntered['id']);

		$this->assertTrue($ePerson['user']->is($eUser), 'la fiche à l\'adresse de l\'invitation prend le compte');
		$this->assertEquals('Saisie par le réseau', $ePerson['lastName'], 'sans réécrire le nom saisi');
		$this->assertEquals($ePersonEntered['email'], $ePerson['email'], 'ni l\'adresse');
		$this->assertEquals(1, Person::model()->whereCommunity($this->eStructureNetwork)->whereUser($eUser)->count(), 'aucune autre fiche ne naît');

	}

	public function testEntryByLinkAndVerifiedAddress(): void {

		$email = 'zztest.network.link.'.uniqid().'@example.org';

		$ePersonEntered = $this->createPerson('Saisie à l\'adresse du compte', $email);

		$eUser = $this->createUser('Compte vérifié', verified: TRUE, email: $email);

		$this->join($eUser, $this->eStructureNetwork, $this->createInvite(NULL));

		$this->assertTrue($this->getPerson($ePersonEntered['id'])['user']->is($eUser), 'un lien ne porte pas d\'adresse : la fiche à l\'adresse vérifiée du compte le prend');

	}

	public function testEntryUnverifiedAddress(): void {

		$email = 'zztest.network.unverified.'.uniqid().'@example.org';

		$ePersonEntered = $this->createPerson('Saisie', $email);

		$eUser = $this->createUser('Compte non vérifié', verified: FALSE, email: $email);

		$this->join($eUser, $this->eStructureNetwork);

		$this->assertTrue($this->getPerson($ePersonEntered['id'])['user']->empty(), 'une adresse non vérifiée ne rattache pas la fiche');
		$this->assertTrue($this->getByUser($eUser)->notEmpty(), 'le compte a sa propre fiche');

	}

	public function testExitAndReturn(): void {

		$eUser = $this->createUser('Partant', verified: TRUE);

		$this->join($eUser, $this->eStructureNetwork);

		$ePersonEntered = $this->getByUser($eUser);

		// Le nom du compte change pendant l'adhésion : la sortie le recopie.
		\user\User::model()->update($eUser, ['lastName' => 'Partant renommé']);

		$this->remove($eUser, $this->eStructureNetwork);

		$ePerson = $this->getPerson($ePersonEntered['id']);

		$this->assertEquals(Person::INACTIVE, $ePerson['status'], 'la sortie passe la fiche à INACTIVE');
		$this->assertTrue($ePerson['user']->is($eUser), 'elle garde le compte');
		$this->assertEquals('Partant renommé', $ePerson['lastName'], 'et recopie son nom');

		$this->join($eUser, $this->eStructureNetwork);

		$ePerson = $this->getByUser($eUser);

		$this->assertEquals($ePersonEntered['id'], $ePerson['id'], 'le retour reprend la même fiche');
		$this->assertEquals(Person::ACTIVE, $ePerson['status'], 'remise ACTIVE');

	}

	public function testLeave(): void {

		$eUser = $this->createUser('Parti de lui-même', verified: TRUE);

		$this->join($eUser, $this->eStructureNetwork);

		$eMember = \structure\MemberLib::getByUserAndStructure($eUser, $this->eStructureNetwork);

		\structure\MemberLib::leave($eMember);

		$this->assertEquals(Person::INACTIVE, $this->getByUser($eUser)['status'], 'quitter le réseau passe la fiche à INACTIVE');

	}

	public function testNotNetwork(): void {

		$eUser = $this->createUser('Membre d\'un groupe', verified: TRUE);

		$this->join($eUser, $this->eStructureEducation, role: 'student');

		$this->assertTrue(\structure\MemberLib::isMember($eUser, $this->eStructureEducation), 'le cas : le compte est membre du groupe de formation');
		$this->assertTrue($this->getByUser($eUser, $this->eStructureEducation)->empty(), 'un groupe de formation ne tient pas de fiche');

	}

	public function testAttachByUser(): void {

		$email = 'zztest.network.login.'.uniqid().'@example.org';

		$ePersonEntered = $this->createPerson('Saisie', $email);

		$eUser = $this->createUser('Connecté', verified: FALSE, email: $email);

		PersonLib::attachByUser($eUser);

		$this->assertTrue($this->getPerson($ePersonEntered['id'])['user']->empty(), 'un compte non vérifié ne prend aucune fiche');

		// Hors Lib : la vérification suit un lien reçu par e-mail, qu'un test ne suit pas.
		$eUser['verified'] = TRUE;
		\user\User::model()->update($eUser, ['verified' => TRUE]);

		PersonLib::attachByUser($eUser);

		$this->assertTrue($this->getPerson($ePersonEntered['id'])['user']->is($eUser), 'un compte vérifié prend la fiche sans compte à son adresse');

	}

	public function testAttachByUserAlreadyAttached(): void {

		$email = 'zztest.network.attached.'.uniqid().'@example.org';

		$eUser = $this->createUser('Déjà suivi', verified: TRUE, email: $email);

		$this->join($eUser, $this->eStructureNetwork);

		// Le réseau a saisi la même personne une seconde fois, à l'adresse du compte.
		$ePersonEntered = $this->createPerson('Saisie en double', $email);

		PersonLib::attachByUser($eUser);

		$this->assertTrue($this->getPerson($ePersonEntered['id'])['user']->empty(), 'le compte a déjà sa fiche dans ce réseau : la seconde ne le prend pas');

	}

	/**
	 * La connexion lit les fiches du compte dans tous les réseaux, sans structure ouverte : celle qu'un autre réseau a
	 * saisie à son adresse est prise, même quand le compte a déjà sa fiche dans le premier.
	 */
	public function testAttachByUserOtherNetwork(): void {

		$email = 'zztest.network.other.'.uniqid().'@example.org';

		$eUser = $this->createUser('Ailleurs', verified: TRUE, email: $email);

		// Une fiche du compte, dans le réseau ouvert par init(), et une autre à son adresse, sans compte, ailleurs
		$this->join($eUser, $this->eStructureNetwork);
		$ePersonEntered = $this->createPerson('Saisie ailleurs', $email, $this->eStructureEducation);

		$eStructureConnected = \structure\Structure::getConnected();

		\structure\Structure::resetConnected();

		try {
			PersonLib::attachByUser($eUser);
		} finally {
			\structure\Structure::setConnected($eStructureConnected);
		}

		$this->assertTrue($this->getPerson($ePersonEntered['id'])['user']->is($eUser), 'la connexion prend la fiche de l\'autre réseau');

	}

	public function testDetachByUser(): void {

		// Membre IN : la fiche garde le compte et perd l'adresse.
		$eUserMember = $this->createUser('Membre fermé', verified: TRUE);

		$this->join($eUserMember, $this->eStructureNetwork);

		$ePersonMember = $this->getByUser($eUserMember);
		$ePersonMember['email'] = 'zztest.network.member.'.uniqid().'@example.org';
		PersonLib::update($ePersonMember, ['email']);

		// Ancien membre : la fiche perd le compte et garde l'adresse.
		$eUserFormer = $this->createUser('Ancien fermé', verified: TRUE);

		$this->join($eUserFormer, $this->eStructureNetwork);
		$this->remove($eUserFormer, $this->eStructureNetwork);

		$ePersonFormer = $this->getByUser($eUserFormer);

		// Fiche rattachée à la connexion, sans adhésion.
		$email = 'zztest.network.attachedclosed.'.uniqid().'@example.org';
		$ePersonAttached = $this->createPerson('Rattachée', $email);
		$eUserAttached = $this->createUser('Rattaché fermé', verified: TRUE, email: $email);
		PersonLib::attachByUser($eUserAttached);

		\user\DropLib::closeNow($eUserMember);
		\user\DropLib::closeNow($eUserFormer);
		\user\DropLib::closeNow($eUserAttached);

		$ePerson = $this->getPerson($ePersonMember['id']);

		$this->assertTrue($ePerson['user']->is($eUserMember), 'la fiche d\'un membre garde le compte qui porte l\'adhésion');
		$this->assertEquals(NULL, $ePerson['email'], 'et perd l\'adresse');

		$ePerson = $this->getPerson($ePersonFormer['id']);

		$this->assertTrue($ePerson['user']->empty(), 'la fiche d\'un ancien membre perd le compte');
		$this->assertEquals('Ancien fermé', $ePerson['lastName'], 'et garde son nom');

		$ePerson = $this->getPerson($ePersonAttached['id']);

		$this->assertTrue($ePerson['user']->empty(), 'la fiche rattachée à la connexion perd le compte');
		$this->assertEquals($email, $ePerson['email'], 'et garde son adresse');

	}

	public function testUpdateEmail(): void {

		$email = 'zztest.network.corrected.'.uniqid().'@example.org';

		$ePersonEntered = $this->createPerson('Saisie', $email);
		$eUserAttached = $this->createUser('Rattaché', verified: TRUE, email: $email);
		PersonLib::attachByUser($eUserAttached);

		$ePerson = $this->getPerson($ePersonEntered['id']);
		PersonLib::update($ePerson, ['email']);

		$this->assertTrue($this->getPerson($ePersonEntered['id'])['user']->is($eUserAttached), 'la même adresse reposée ne change rien');

		$ePerson['email'] = mb_strtoupper($email);
		PersonLib::update($ePerson, ['email']);

		$this->assertTrue($this->getPerson($ePersonEntered['id'])['user']->is($eUserAttached), 'ni la même adresse en capitales');

		$ePerson['email'] = 'zztest.network.other.'.uniqid().'@example.org';
		PersonLib::update($ePerson, ['email']);

		$this->assertTrue($this->getPerson($ePersonEntered['id'])['user']->empty(), 'une adresse corrigée sans adhésion retire le compte');

		$eUserMember = $this->createUser('Membre', verified: TRUE);
		$this->join($eUserMember, $this->eStructureNetwork);

		$ePerson = $this->getByUser($eUserMember);
		$ePerson['email'] = 'zztest.network.membercorrected.'.uniqid().'@example.org';
		PersonLib::update($ePerson, ['email']);

		$this->assertTrue($this->getByUser($eUserMember)->notEmpty(), 'la fiche d\'un membre garde son compte');

	}

	public function testCanRead(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();

		\user\ConnectionLib::setOnline($this->getUserByEmail('decor.g3.conseiller@example.org'));

		$this->assertTrue(new Person(['community' => $this->eStructureNetwork])->canRead(), 'le conseiller du réseau lit ses fiches');

		\user\ConnectionLib::setOnline($this->getUserByEmail('decor.g2.enseignant@example.org'));

		$this->assertTrue($this->eStructureEducation->getMember()->isStaff(), 'le cas : l\'enseignant est de l\'équipe du groupe de formation');
		$this->assertFalse(new Person(['community' => $this->eStructureEducation])->canRead(), 'mais une fiche posée sous un groupe qui n\'est pas un réseau ne se lit pas');

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	public function testAcceptCreate(): void {

		$this->assertTrue(new Person(['community' => $this->eStructureNetwork])->acceptCreate(), 'une fiche neuve se crée dans un réseau ouvert, sans état à lire');

	}

	/**
	 * Le droit sur une fiche : le conseiller du réseau la lit, l'écrit et la retire sans pouvoir inviter, qui administre
	 * un réseau invite et ne lit pas les fiches d'un autre, et ni un membre producteur ni l'équipe d'un groupe de
	 * formation n'en lisent.
	 */
	public function testRights(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::G7);
		$eStructureEducation = \structure\StructureLib::getById(\structure\FixtureLib::G2);

		\user\ConnectionLib::setOnline($this->getUserByEmail('decor.g3.conseiller@example.org'));

		$ePerson = new Person(['community' => $this->eStructureNetwork]);

		$this->assertTrue($ePerson->canUpdate(), 'le conseiller écrit et retire les fiches de son réseau');
		$this->assertFalse($this->eStructureNetwork->canManage(), 'mais n\'invite pas');

		\user\ConnectionLib::setOnline($this->getUserByEmail('decor.f1.admin@example.org'));

		$this->assertTrue($this->eStructureNetwork->getMember()->notEmpty(), 'le cas : un producteur membre du réseau');
		$this->assertFalse($ePerson->canRead(), 'ne lit pas les fiches que tient l\'équipe');

		\user\ConnectionLib::setOnline($this->getUserByEmail('decor.g7.admin@example.org'));

		$this->assertTrue(new Person(['community' => $eStructureOther])->canUpdate() and $eStructureOther->canManage(), 'qui administre un réseau écrit ses fiches et invite');
		$this->assertFalse($ePerson->canRead(), 'et ne lit pas celles d\'un autre réseau');

		\user\ConnectionLib::setOnline($this->getUserByEmail('decor.g2.enseignant@example.org'));

		$this->assertTrue($eStructureEducation->getMember()->isStaff(), 'le cas : l\'enseignant est de l\'équipe du groupe de formation');
		$this->assertFalse(new Person(['community' => $eStructureEducation])->canRead(), 'un groupe de formation ne tient pas de fiche');

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	/**
	 * Un réseau fermé ne suit plus personne : aucune fiche ne s'y crée, ne s'y écrit, ne s'y invite ni n'en sort.
	 */
	public function testClosedNetwork(): void {

		$ePerson = $this->createPerson('Fermé', 'zztest.network.ferme.'.uniqid().'@example.org');

		$this->assertTrue($ePerson->acceptInvite(), 'le cas : la fiche s\'invite tant que le réseau est ouvert');

		$eStructureClosed = clone $this->eStructureNetwork;
		$eStructureClosed['status'] = \structure\Structure::CLOSED;

		$ePerson['community'] = $eStructureClosed;

		$this->assertFalse(new Person(['community' => $eStructureClosed])->acceptCreate(), 'aucune fiche ne se crée');
		$this->assertFalse($ePerson->acceptWrite(), 'aucune ne s\'écrit');
		$this->assertFalse($ePerson->acceptInvite(), 'aucune ne s\'invite');
		$this->assertFalse($ePerson->acceptUpdateStatus(), 'aucune ne sort');

	}

	/**
	 * Le formulaire « Ajouter une personne » : l'adresse s'écrit en minuscules, et une ferme saisie au seul nom naît
	 * dans le réseau, liée à la fiche.
	 */
	public function testCreateByForm(): void {

		$email = 'ZZTest.Network.Form.'.uniqid().'@Example.org';

		$fw = new \FailWatch();

		$ePerson = new Person(['id' => NULL, 'community' => $this->eStructureNetwork]);
		$ePerson->build(PersonLib::getPropertiesCreate(), [
			'firstName' => 'Saisi',
			'lastName' => 'Formulaire',
			'email' => $email,
			'producer' => 'new',
			'producerName' => 'zzTest Ferme saisie'
		], new \PropertyList('create'));

		$this->assertTrue($fw->ok(), 'le formulaire passe');

		PersonLib::create($ePerson);

		$this->assertEquals(mb_strtolower($email), $this->getPerson($ePerson['id'])['email'], 'l\'adresse s\'écrit en minuscules');

		$cProducerPerson = ProducerPerson::model()
			->select(['producer' => ['name', 'community', 'status']])
			->wherePerson($ePerson)
			->getCollection();

		$this->assertEquals(1, $cProducerPerson->count(), 'la ferme est liée à la fiche');
		$this->assertEquals('zzTest Ferme saisie', $cProducerPerson->first()['producer']['name'], 'sous le nom saisi');
		$this->assertTrue($cProducerPerson->first()['producer']['community']->is($this->eStructureNetwork), 'dans le réseau de la fiche');

	}

	/**
	 * Une fiche sans nom, sans prénom et sans adresse ne désigne personne.
	 */
	public function testCreateEmpty(): void {

		$fw = new \FailWatch();

		$ePerson = new Person(['id' => NULL, 'community' => $this->eStructureNetwork]);
		$ePerson->build(PersonLib::getPropertiesCreate(), [
			'firstName' => '',
			'lastName' => '',
			'email' => '',
			'producer' => ''
		], new \PropertyList('create'));

		PersonLib::create($ePerson);

		$this->assertTrue($fw->has('Person::empty'), 'refusée');
		$this->assertEquals(NULL, $ePerson['id'], 'et non écrite');

	}

	/**
	 * Le champ « Ferme » ne lie qu'une ferme active du réseau de la fiche : l'identifiant d'une ferme d'un autre réseau,
	 * ou d'une ancienne ferme, est refusé.
	 */
	public function testCreateProducerOtherNetwork(): void {

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::G7);

		$eProducerOther = new Producer([
			'community' => $eStructureOther,
			'name' => 'zzTest Ferme d\'un autre réseau'
		]);

		// Hors build() : le test veut une ferme d'un autre réseau, que le formulaire du réseau G3 ne saurait créer.
		ProducerLib::create($eProducerOther);

		$eProducerOld = new Producer([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest Ancienne ferme'
		]);

		// Hors build(), et la ferme part du réseau comme par « Retirer du réseau ».
		ProducerLib::create($eProducerOld);
		$eProducerOld['status'] = Producer::INACTIVE;
		ProducerLib::update($eProducerOld, ['status']);

		foreach([$eProducerOther, $eProducerOld] as $eProducer) {

			$fw = new \FailWatch();

			$ePerson = new Person(['id' => NULL, 'community' => $this->eStructureNetwork]);
			$ePerson->build(PersonLib::getPropertiesCreate(), [
				'firstName' => 'Saisi',
				'lastName' => 'Ailleurs',
				'email' => '',
				'producer' => (string)$eProducer['id']
			], new \PropertyList('create'));

			$this->assertTrue($fw->has('Person::producer.network'), 'refusée : '.$eProducer['name']);

		}

	}

	/**
	 * Une adresse est celle d'une seule personne active du réseau, sans la casse. Celle d'une personne partie fait
	 * revenir sa fiche, que la saisie ne réécrit pas.
	 */
	public function testCreateDuplicateAndReturn(): void {

		$email = 'zztest.network.retour.'.uniqid().'@example.org';

		$ePerson = $this->createPerson('Partie', $email);

		$build = function() use($email): array {

			$fw = new \FailWatch();

			$ePerson = new Person(['id' => NULL, 'community' => $this->eStructureNetwork]);
			$ePerson->build(PersonLib::getPropertiesCreate(), [
				'firstName' => 'Autre',
				'lastName' => 'Saisie',
				'email' => mb_strtoupper($email),
				'producer' => ''
			], new \PropertyList('create'));

			return [$ePerson, $fw];

		};

		[, $fw] = $build();
		$this->assertTrue($fw->has('Person::email.duplicate'), 'l\'adresse d\'une personne active, en capitales, est refusée');

		$ePerson['status'] = Person::INACTIVE;
		PersonLib::update($ePerson, ['status']);

		[$ePersonNew, $fw] = $build();
		$this->assertTrue($fw->ok(), 'celle d\'une personne partie passe');

		PersonLib::create($ePersonNew);

		$ePersonWritten = $this->getPerson($ePersonNew['id']);

		$this->assertTrue($ePersonNew['restored'], 'la fiche revient');
		$this->assertEquals($ePerson['id'], $ePersonNew['id'], 'la même fiche');
		$this->assertEquals(Person::ACTIVE, $ePersonWritten['status'], 'active');
		$this->assertEquals('Partie', $ePersonWritten['lastName'], 'avec son nom, que la saisie ne réécrit pas');

	}

	/**
	 * Une invitation à l'adresse d'une personne partie fait revenir sa fiche ; une invitation par lien ne désigne
	 * personne.
	 */
	public function testRestoreByInvite(): void {

		$email = 'zztest.network.invitee.'.uniqid().'@example.org';

		$ePerson = $this->createPerson('Invitée', $email);
		$ePerson['status'] = Person::INACTIVE;
		PersonLib::update($ePerson, ['status']);

		PersonLib::restoreByInvite(new \structure\Invite([
			'type' => \structure\Invite::MEMBER,
			'structure' => $this->eStructureNetwork,
			'email' => NULL
		]));

		$this->assertEquals(Person::INACTIVE, $this->getPerson($ePerson['id'])['status'], 'un lien ne fait revenir personne');

		PersonLib::restoreByInvite(new \structure\Invite([
			'type' => \structure\Invite::MEMBER,
			'structure' => $this->eStructureNetwork,
			'email' => $email
		]));

		$this->assertEquals(Person::ACTIVE, $this->getPerson($ePerson['id'])['status'], 'l\'adresse fait revenir la fiche');

	}

	/**
	 * Une invitation échue attend toujours : la fiche reste « Invitation envoyée », une seconde invitation à la même
	 * adresse étant refusée.
	 */
	public function testInvitedExpired(): void {

		$cPerson = new \Collection([
			new Person(['email' => 'Zztest.Echue@example.org']),
			new Person(['email' => 'zztest.autre@example.org']),
			new Person(['email' => NULL])
		]);

		$cInvite = new \Collection([
			new \structure\Invite(['email' => 'zztest.echue@example.org', 'expiresAt' => '2000-01-01']),
			new \structure\Invite(['email' => NULL, 'expiresAt' => NULL])
		]);

		PersonLib::fillInvited($cPerson, $cInvite);

		$this->assertTrue($cPerson[0]['invited'], 'le cas : l\'invitation échue marque la fiche, sans la casse');
		$this->assertFalse($cPerson[1]['invited'], 'pas une autre adresse');
		$this->assertFalse($cPerson[2]['invited'], 'ni une fiche sans adresse');

	}

	/**
	 * La fiche d'un membre ne sort pas seule : il quitte le réseau par son adhésion, que la fiche suit.
	 */
	public function testMemberNotRetired(): void {

		$eUser = $this->createUser('Membre', TRUE);
		$this->join($eUser, $this->eStructureNetwork);

		$ePerson = $this->getByUser($eUser);

		$this->assertTrue($ePerson->acceptWrite(), 'le cas : la fiche du membre s\'écrit');
		$this->assertFalse($ePerson->acceptUpdateStatus(), 'mais ne sort pas');
		$this->assertFalse($ePerson->acceptInvite(), 'ni ne s\'invite');

		$fw = new \FailWatch();

		$ePerson->build(['status'], ['status' => Person::ACTIVE]);

		$this->assertTrue($fw->has('Person::status.inactive'), 'une page n\'écrit que le départ');

	}

	/**
	 * La fiche d'un membre (`structure/member:show`) : le conseiller du réseau la lit avec sa fiche de personne, sans
	 * l'adresse du compte ni la clé d'invitation ; un producteur du réseau ne la lit pas ; qui administre le réseau
	 * lit l'une et l'autre.
	 */
	public function testMemberShow(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();

		$eUser = $this->createUser('Fiche', TRUE);
		$this->join($eUser, $this->eStructureNetwork, inviteKey: 'zztestfiche');

		$render = function(\structure\Structure $eStructure, \user\User $eUser): array {

			$eMember = \structure\MemberLib::getByUserAndStructure($eUser, $eStructure);
			$eMember['structure'] = $eStructure;
			$eMember['ePerson'] = PersonLib::getByUser($eStructure, $eUser);

			PersonLib::fillProducers($eStructure, new \Collection([$eMember['ePerson']['id'] => $eMember['ePerson']]));

			return [$eMember->canShow(), new \structure\MemberUi()->getUser($eStructure, $eMember), $eMember['ePerson']];

		};

		\user\ConnectionLib::setOnline($this->getUserByEmail('decor.g3.conseiller@example.org'));

		[$can, $record, $ePerson] = $render($this->eStructureNetwork, $eUser);

		$this->assertTrue($can, 'le conseiller lit la fiche d\'un membre de son réseau');
		$this->assertTrue($ePerson->notEmpty() and $ePerson->acceptWrite(), 'avec sa fiche de personne, dont il écrit les fermes');
		$this->assertFalse(str_contains($record, $eUser['email']), 'sans l\'adresse du compte');
		$this->assertFalse(str_contains($record, 'zztestfiche'), 'ni la clé d\'invitation');

		\user\ConnectionLib::setOnline($this->getUserByEmail('decor.f1.admin@example.org'));

		$this->assertFalse($render($this->eStructureNetwork, $eUser)[0], 'un producteur du réseau ne la lit pas');

		// Le décor ne donne pas d'administrateur à G3 : celui d'un réseau est pris dans G7.
		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::G7);

		$eUserOther = $this->createUser('Fiche', TRUE);
		$this->join($eUserOther, $eStructureOther, inviteKey: 'zztestfiche');

		\user\ConnectionLib::setOnline($this->getUserByEmail('decor.g7.admin@example.org'));

		[$can, $record] = $render($eStructureOther, $eUserOther);

		$this->assertTrue($can, 'qui administre le réseau la lit');
		$this->assertTrue(str_contains($record, $eUserOther['email']) and str_contains($record, 'zztestfiche'), 'avec l\'adresse et la clé d\'invitation');
		$this->assertFalse($render($this->eStructureNetwork, $eUser)[0], 'mais pas celle d\'un membre d\'un autre réseau');

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	/**
	 * Une ferme ajoutée depuis la fiche d'un membre se lit dans l'annuaire : il lit les fermes d'un membre sur sa
	 * fiche, comme la page de son adhésion (`structure/community.p.php`).
	 */
	public function testDirectoryMemberProducers(): void {

		$eUser = $this->createUser('Annuaire', TRUE);
		$this->join($eUser, $this->eStructureNetwork);

		$ePerson = $this->getByUser($eUser);

		$eProducer = new Producer([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest Ferme du membre',
			'postcode' => '12000'
		]);

		// Hors build(), comme `ProducerLib::synchronizeAffiliation()` : le formulaire est éprouvé dans ProducerTest.
		ProducerLib::create($eProducer);
		ProducerPersonLib::create(new ProducerPerson([
			'person' => $ePerson,
			'producer' => $eProducer
		]));

		$cPerson = PersonLib::getByCommunity($this->eStructureNetwork, Person::ACTIVE);

		if($this->assertTrue($cPerson->offsetExists($ePerson['id']) and $cPerson[$ePerson['id']]['member']->notEmpty(), 'le cas : la fiche du membre est lue, avec son adhésion') === FALSE) {
			return;
		}

		$this->assertTrue($cPerson[$ePerson['id']]['cProducer']->offsetExists($eProducer['id']), 'avec la ferme ajoutée');

		$ccMember = \structure\MemberLib::getByStructure($this->eStructureNetwork);

		PersonLib::fillMemberPersons($ccMember, $cPerson);

		$eMember = $ccMember->find(fn($eMember) => $eMember['user']->is($eUser), depth: 2)->first();

		$this->assertTrue($eMember['ePerson']->is($ePerson) and $eMember['ePerson']['cProducer']->offsetExists($eProducer['id']), 'que l\'annuaire lit sur l\'adhésion du membre');

	}

	/**
	 * Le conseiller retire du réseau une personne sans adhésion, par la route et par la roue de l'annuaire, sans pouvoir
	 * l'inviter. Une fiche de membre, une ancienne, un réseau fermé et un autre réseau restent fermés au retrait.
	 */
	public function testAdvisorRetire(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();

		$eUserAdvisor = $this->getUserByEmail('decor.g3.conseiller@example.org');

		$ePerson = $this->createPerson('Retirée', 'zztest.network.retrait.'.uniqid().'@example.org');

		$eUserMember = $this->createUser('Membre retiré', TRUE);
		$this->join($eUserMember, $this->eStructureNetwork);
		$ePersonMember = $this->getByUser($eUserMember);

		$ePersonOld = $this->createPerson('Ancienne', NULL);
		$ePersonOld['status'] = Person::INACTIVE;
		PersonLib::update($ePersonOld, ['status']);

		$eStructureOther = \structure\StructureLib::getById(\structure\FixtureLib::G7);
		$ePersonOther = $this->createPerson('Autre réseau', NULL, $eStructureOther);

		\user\ConnectionLib::setOnline($eUserAdvisor);

		$this->assertFalse($this->eStructureNetwork->canManage(), 'le cas : le conseiller n\'administre pas le réseau');

		$document = $this->renderDirectory([Person::ACTIVE => 1, Person::INACTIVE => 0]);
		$row = $this->getDirectoryRow($document, PersonUi::url($ePerson));

		$this->assertTrue($row?->querySelector('[data-ajax="/network/person:doUpdateStatus"][post-id="'.$ePerson['id'].'"]') !== NULL, 'la roue de l\'annuaire porte « Retirer du réseau » sous le conseiller');
		$this->assertEquals(NULL, $document->querySelector('a[href^="/structure/invite:createMember"]'), 'et aucun lien d\'invitation');

		\user\ConnectionLib::setOnline($eUserInitial);

		$this->assertEquals(\NotExpectedAction::class, $this->executeRetire($ePersonMember, $eUserAdvisor), 'la route refuse la fiche d\'un membre, qui part par son adhésion');
		$this->assertEquals(Person::ACTIVE, $this->getPerson($ePersonMember['id'])['status'], 'qui reste dans le réseau');

		$this->assertEquals(\RedirectAction::class, $this->executeRetire($ePerson, $eUserAdvisor), 'la route retire la fiche sous le conseiller');
		$this->assertEquals(Person::INACTIVE, $this->getPerson($ePerson['id'])['status'], 'qui passe parmi les anciens');

		\user\ConnectionLib::setOnline($eUserAdvisor);

		$eStructureClosed = clone $this->eStructureNetwork;
		$eStructureClosed['status'] = \structure\Structure::CLOSED;

		$ePersonClosed = $this->createPerson('Réseau fermé', NULL);
		$ePersonClosed['community'] = $eStructureClosed;

		$this->assertFalse($ePersonMember->acceptUpdateStatus(), 'refusé sur la fiche d\'un membre');
		$this->assertFalse($this->getPerson($ePersonOld['id'])->acceptUpdateStatus(), 'sur une ancienne fiche');
		$this->assertFalse($ePersonClosed->acceptUpdateStatus(), 'sous un réseau fermé');
		$this->assertFalse($ePersonOther->canUpdate(), 'et depuis un autre réseau');

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	/**
	 * Le filtre « Dans le réseau » et « Anciens » de l'annuaire se pose dès qu'une personne est partie. Sans ancien, pas de
	 * filtre ; dans un sous-groupe, qui ne range que des membres, pas de filtre non plus.
	 */
	public function testDirectoryFilter(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();

		\user\ConnectionLib::setOnline($this->getUserByEmail('decor.g3.conseiller@example.org'));

		$document = $this->renderDirectory([Person::ACTIVE => 9, Person::INACTIVE => 1]);

		$this->assertTrue($document->querySelector('.util-filter-options') !== NULL, 'avec un ancien, le filtre');

		$document = $this->renderDirectory([Person::ACTIVE => 9, Person::INACTIVE => 0]);

		$this->assertEquals(NULL, $document->querySelector('.util-filter-options'), 'sans ancien, aucun filtre');

		$document = $this->renderDirectory([Person::ACTIVE => 9, Person::INACTIVE => 1], eSection: new \structure\Section(['id' => 1]));

		$this->assertEquals(NULL, $document->querySelector('.util-filter-options'), 'dans un sous-groupe, pas de filtre, même avec un ancien');

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	/**
	 * Le logo suit le nom d'un membre, lu sur son adhésion, et jamais celui d'une fiche, même rattachée à un compte :
	 * il ne dit pas à l'équipe qu'une adresse saisie a un compte.
	 */
	public function testDirectoryLogo(): void {

		$eUserInitial = \user\ConnectionLib::getOnline();

		$eUserMember = $this->createUser('Logo', TRUE);
		$this->join($eUserMember, $this->eStructureNetwork);

		$email = 'zztest.network.logo.'.uniqid().'@example.org';

		$ePersonAttached = $this->createPerson('Rattachée', $email);

		$eUserAttached = $this->createUser('Rattachée', TRUE, $email);
		PersonLib::attachByUser($eUserAttached);

		$ePersonAttached = $this->getPerson($ePersonAttached['id']);

		$this->assertTrue($ePersonAttached['user']->is($eUserAttached) and $ePersonAttached->isMember() === FALSE, 'le cas : une fiche rattachée à un compte, sans adhésion');

		$eProducer = new Producer([
			'community' => $this->eStructureNetwork,
			'name' => 'zzTest Ferme au logo '.uniqid()
		]);

		// Hors build(), comme `ProducerLib::synchronizeAffiliation()` : le formulaire est éprouvé dans ProducerTest.
		ProducerLib::create($eProducer);
		ProducerPersonLib::create(new ProducerPerson(['person' => $ePersonAttached, 'producer' => $eProducer]));

		\user\ConnectionLib::setOnline($this->getUserByEmail('decor.g3.conseiller@example.org'));

		$document = $this->renderDirectory([Person::ACTIVE => 1, Person::INACTIVE => 0]);

		$eMember = \structure\MemberLib::getByUserAndStructure($eUserMember, $this->eStructureNetwork);
		$memberLink = $this->getDirectoryRow($document, '/structure/member:show?id='.$eMember['id'])?->querySelector('a.util-button');
		$attachedRow = $this->getDirectoryRow($document, PersonUi::url($ePersonAttached));

		$this->assertTrue($memberLink !== NULL and $attachedRow !== NULL, 'le cas : l\'annuaire liste le membre et la fiche');
		$this->assertTrue($memberLink !== NULL and self::hasLogo($memberLink->innerHTML), 'le nom d\'un membre porte le logo, joint à son dernier mot');
		$this->assertFalse($attachedRow !== NULL and self::hasLogo($attachedRow->innerHTML), 'pas celui d\'une fiche rattachée à un compte');

		$ePersonAttached['invited'] = FALSE;

		$this->assertFalse(self::hasLogo(new PersonUi()->getTitle($ePersonAttached)), 'ni sur sa fiche');

		$cProducer = ProducerLib::getForAutocomplete($this->eStructureNetwork, $eProducer['name'])['cProducer'];

		$this->assertEquals([$eProducer['id']], $cProducer->getIds(), 'le cas : l\'autocomplétion propose la ferme de la fiche');
		$this->assertFalse(self::hasLogo(ProducerUi::getAutocomplete($cProducer->first())['itemHtml']), 'dont l\'annotation nomme la fiche sans logo');

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	/**
	 * L'annuaire de G3 tel que `structure/community.p.php` le prépare sur « Dans le réseau », sous la personne en ligne,
	 * avec des comptes donnés : le filtre n'en lit que le nombre d'anciens.
	 */
	private function renderDirectory(array $counts, \structure\Section $eSection = new \structure\Section()): \Dom\HTMLDocument {

		$ccMember = \structure\MemberLib::getByStructure($this->eStructureNetwork);
		$cPerson = PersonLib::getByCommunity($this->eStructureNetwork, Person::ACTIVE);

		PersonLib::fillMemberPersons($ccMember, $cPerson);

		$cPerson = $cPerson->find(fn($ePerson) => $ePerson['member']->empty());

		PersonLib::fillInvited($cPerson, new \Collection());

		$html = new PersonUi()->getDirectory($this->eStructureNetwork, $ccMember, $cPerson, new \Collection(), new \Collection(), new \Collection(), $eSection, $counts, Person::ACTIVE);

		return \Dom\HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);

	}

	/**
	 * Le logo tel que le pose `\main\DesignUi::getOtfName()`, et non une icône du sprite, que porte aussi une ligne.
	 */
	public static function hasLogo(string $html): bool {

		return \Dom\HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR)->querySelector('.util-unit > .util-circle-inline > svg') !== NULL;

	}

	private function getDirectoryRow(\Dom\HTMLDocument $document, string $url): ?\Dom\Element {

		return $document->querySelector('a.util-button[href="'.$url.'"]')?->closest('tr');

	}

	/**
	 * « Retirer du réseau » posté comme le navigateur, sous `$eUser` : la route rend sa redirection, ou la classe de ce
	 * qu'elle lève. Modèle de `accounting/account/test/AncillaryRoute.t.php`.
	 */
	private function executeRetire(Person $ePerson, \user\User $eUser): string {

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($eUser);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		$_GET = [];
		$_POST = $_REQUEST = ['id' => (string)$ePerson['id'], 'status' => Person::INACTIVE];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'network/person:doUpdateStatus'), new \stdClass());
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

	public function testNeverDeleted(): void {

		$ePerson = $this->createPerson('Gardée', NULL);

		try {
			PersonLib::delete($ePerson);
			$this->assertFail('une fiche ne se supprime pas');
		} catch(\UnsupportedException) {
			$this->assertPass();
		}

	}

}
?>
