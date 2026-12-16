<?php
namespace structure;

/**
 * Test bout-en-bout de l'API publique structure\Invite (base/structure/api/Invite_0_1beta.a.php).
 *
 * Les adresses utilisées sont en .invalid : \main\MailLib::send() n'expédie en dev qu'aux adresses
 * de MailSetting::$devSendOnly, mais autant que ce soit vrai deux fois.
 *
 * Lancement : dev/test package=structure file=InviteApi
 */
class InviteApiTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new InviteModel();
	}

	protected function getEmail(): string {
		return 'api-test-'.uniqid().'@example.invalid';
	}

	/** Un rôle attribuable sans être administrateur. */
	protected function getRoleBasic(): Role {

		$eRole = RoleLib::getByStructure($this->eStructure, withAdmin: FALSE)->first();

		if($eRole === NULL) {
			throw new \Exception('La structure de référence n\'a aucun rôle public non admin');
		}

		return $eRole;

	}

	protected function getRoleAdmin(): Role {

		$eRole = RoleLib::getOne($this->eStructure, 'admin');

		if($eRole->empty()) {
			throw new \Exception('La structure de référence n\'a pas de rôle admin');
		}

		return $eRole;

	}

	protected function createInvite(array $body = []): array {

		return $this->callApi('POST', 'invite', body: $body + [
			'memberRole' => $this->getRoleBasic()['id'],
			'email' => $this->getEmail(),
			'limit' => NULL,
			'expiresAt' => NULL
		]);

	}

	/** Une invitation passée hors d'usage, comme la rendent InviteLib::accept() une fois acceptée une invitation nominative, ou InviteLib::clean() à expiration ou à limite atteinte. */
	protected function createInviteInvalid(): Invite {

		$create = $this->createInvite();

		$this->assertEquals(201, $create['status']);

		$eInvite = InviteLib::getById($create['body']['id']);
		$eInvite['status'] = Invite::INVALID;

		// Hors build() : `status` n'est construit par aucun formulaire ni par l'API, le produit le pose
		// lui-même (InviteLib::accept(), InviteLib::clean()), et build() n'aurait rien à en juger.
		InviteLib::update($eInvite, ['status']);

		return $eInvite;

	}

	/** Une invitation de client, que seul un selling\Customer sans compte peut recevoir. */
	protected function createInviteCustomer(): Invite {

		$eStructure = StructureLib::getById($this->eStructure['id']);

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		// Le formulaire « Ajouter un client », construit comme son doCreate (forme de amap/test/Customer).
		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => 'Invitation',
			'lastName' => 'API '.uniqid(),
			'email' => '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client refusé : '.json_encode($fw->get())));

		\selling\CustomerLib::create($eCustomer);

		// Hors build(), comme le produit la pose (CustomerLib, à la création d'une fiche avec
		// invitation) : structure, client et type viennent de la fiche, l'adresse aussi. Sans adresse,
		// InviteLib::create() n'envoie aucun e-mail.
		InviteLib::create(new Invite([
			'structure' => $eStructure,
			'eCustomer' => $eCustomer,
			'type' => Invite::CUSTOMER,
			'email' => NULL
		]));

		return \selling\CustomerInviteLib::getByCustomer($eCustomer);

	}

	public function testList(): void {

		$create = $this->createInvite();

		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('GET', 'inviteList', get: ['start' => 1, 'limit' => 100]);

		$this->assertEquals(200, $response['status']);
		$this->assertTrue(array_key_exists('count', $response['body']));
		$this->assertTrue($response['body']['count'] > 0);
		$this->assertTrue(in_array($create['body']['id'], array_column($response['body']['list'], 'id')), 'la liste rend l\'invitation créée');

	}

	public function testListFilteredByStatus(): void {

		$create = $this->createInvite();

		$this->assertEquals(201, $create['status']);

		$eInviteInvalid = $this->createInviteInvalid();

		$pending = $this->callApi('GET', 'inviteList', get: ['status' => Invite::PENDING, 'limit' => 500]);

		$this->assertEquals(200, $pending['status']);
		$this->assertEquals(TRUE, in_array($create['body']['id'], array_column($pending['body']['list'], 'id')));
		$this->assertEquals([Invite::PENDING], array_unique(array_column($pending['body']['list'], 'status')));

		$invalid = $this->callApi('GET', 'inviteList', get: ['status' => Invite::INVALID, 'limit' => 500]);

		$this->assertEquals(200, $invalid['status']);
		$this->assertEquals(FALSE, in_array($create['body']['id'], array_column($invalid['body']['list'], 'id')));
		$this->assertEquals(TRUE, in_array($eInviteInvalid['id'], array_column($invalid['body']['list'], 'id')));
		$this->assertEquals(FALSE, in_array($eInviteInvalid['id'], array_column($pending['body']['list'], 'id')));
		$this->assertEquals([Invite::INVALID], array_unique(array_column($invalid['body']['list'], 'status')));

		// Le filtre porte aussi sur le total, pas seulement sur la page rendue.
		$all = $this->callApi('GET', 'inviteList', get: ['limit' => 500]);

		$this->assertEquals($all['body']['count'], $pending['body']['count'] + $invalid['body']['count']);

	}

	public function testListRejectsUnknownStatus(): void {

		$response = $this->callApi('GET', 'inviteList', get: ['status' => 'archived']);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Invite::status.check', $response['body'][0]['code'] ?? NULL);

	}

	public function testCreateReadDelete(): void {

		$email = $this->getEmail();
		$eRole = $this->getRoleBasic();

		$create = $this->createInvite(['email' => $email, 'memberRole' => $eRole['id']]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals($email, $create['body']['email'] ?? NULL);
		$this->assertEquals($eRole['id'], $create['body']['memberRole'] ?? NULL);
		$this->assertEquals(Invite::PENDING, $create['body']['status'] ?? NULL);
		$this->assertEquals(0, $create['body']['used'] ?? NULL);

		$id = $create['body']['id'];

		$read = $this->callApi('GET', 'invite/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $read['status']);
		$this->assertEquals($email, $read['body']['email'] ?? NULL);

		$delete = $this->callApi('DELETE', 'invite/{id}', get: ['id' => $id]);

		$this->assertEquals(200, $delete['status']);

		$readAfterDelete = $this->callApi('GET', 'invite/{id}', get: ['id' => $id]);

		$this->assertEquals(404, $readAfterDelete['status']);

	}

	/**
	 * Une invitation créée par l'API n'envoie pas d'e-mail, l'appelant transmet le lien lui-même.
	 * L'envoi ne s'observe pas en dev sans en expédier un vrai (`SendLib::send()` n'écrit rien pour
	 * une adresse hors de `MailSetting::$devSendOnly`) : le test lit donc la consigne que l'API pose
	 * sur l'élément neuf, celle que `InviteLib::create()` suit.
	 */
	public function testCreateSendsNoMail(): void {

		$data = new \ApiData(['class' => Invite_0_1betaApi::class], new \api\AccessToken());
		$data->eStructure = $this->eStructure;

		$eInvite = new Invite_0_1betaApi()->getNewElement($data);

		$this->assertEquals(FALSE, $eInvite['sendMail']);

	}

	/** Une adresse envoyée avec des majuscules s'enregistre en minuscules, comme celle d'un compte. */
	public function testCreateLowercasesEmail(): void {

		$suffix = uniqid();

		$create = $this->createInvite(['email' => 'ZZtest.G151.Api-'.$suffix.'@Example.invalid']);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals('zztest.g151.api-'.$suffix.'@example.invalid', $create['body']['email'] ?? NULL, 'l\'API rend l\'adresse en minuscules');
		$this->assertEquals('zztest.g151.api-'.$suffix.'@example.invalid', InviteLib::getById($create['body']['id'], ['email'])['email'], 'et c\'est ainsi qu\'elle est enregistrée');

	}

	/** La clé d'invitation ne sort pas brute : c'est le lien à transmettre qui est utile. */
	public function testCreateExposesNothingElse(): void {

		$create = $this->createInvite();

		$this->assertEquals(201, $create['status']);
		$this->assertEquals([
			'id', 'email', 'memberRole',
			'limit', 'used', 'lastUsedAt', 'expiresAt',
			'status', 'link'
		], array_keys($create['body']));

		$this->assertTrue(str_contains($create['body']['link'], '/invitation?key='));

	}

	/** Une invitation nominative ne doit pas pouvoir circuler : limit.email la ramène à 1. */
	public function testEmailInviteIsSingleUse(): void {

		$create = $this->createInvite(['limit' => 5]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(1, $create['body']['limit']);

	}

	/** Sans adresse, l'invitation devient un lien partageable, avec son propre plafond d'usages. */
	public function testLinkInviteWithoutEmail(): void {

		$create = $this->createInvite(['email' => NULL, 'limit' => 5]);

		$this->assertEquals(201, $create['status']);
		$this->assertEquals(NULL, $create['body']['email']);
		$this->assertEquals(5, $create['body']['limit']);

	}

	/** Deux invitations en attente pour la même adresse rendraient la seconde inutilisable. */
	public function testDuplicateEmailIsRejected(): void {

		$email = $this->getEmail();

		$this->assertEquals(201, $this->createInvite(['email' => $email])['status']);

		$response = $this->createInvite(['email' => $email]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Invite::email.duplicate', $response['body'][0]['code'] ?? NULL);

	}

	/** Inviter quelqu'un qui est déjà dans l'équipe produirait une invitation inutilisable. */
	public function testExistingMemberIsRejected(): void {

		$eMember = Member::model()
			->select(Member::getSelection())
			->whereStructure($this->eStructure)
			->getCollection()
			->find(fn(Member $e) => (
				$e['role']->isGhost() === FALSE and
				$e['user']['email'] !== NULL
			))
			->first();

		if($eMember === NULL) {
			throw new \Exception('La structure de référence n\'a aucun membre avec une adresse e-mail');
		}

		$response = $this->createInvite(['email' => $eMember['user']['email']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Invite::email.duplicateMember', $response['body'][0]['code'] ?? NULL);

	}

	public function testPastExpirationIsRejected(): void {

		$response = $this->createInvite(['expiresAt' => date('Y-m-d', strtotime('-1 day'))]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Invite::expiresAt.past', $response['body'][0]['code'] ?? NULL);

	}

	/** Le rôle fantôme est privé : il n'est pas attribuable à quelqu'un qui rejoint l'équipe. */
	public function testPrivateRoleIsRejected(): void {

		$eRole = RoleLib::getOne($this->eStructure, 'ghost');

		$this->assertTrue($eRole->notEmpty());

		$response = $this->createInvite(['memberRole' => $eRole['id']]);

		$this->assertEquals(400, $response['status']);
		$this->assertEquals('Invite::memberRole.check', $response['body'][0]['code'] ?? NULL);

	}

	/** Les droits d'administrateur ne se donnent pas depuis l'API, avec ou sans adresse e-mail. */
	public function testAdminRoleIsRejected(): void {

		foreach([$this->getEmail(), NULL] as $email) {

			$response = $this->createInvite([
				'memberRole' => $this->getRoleAdmin()['id'],
				'email' => $email
			]);

			$this->assertEquals(400, $response['status']);
			$this->assertEquals('Invite::memberRole.check', $response['body'][0]['code'] ?? NULL);

		}

	}

	/** Les invitations de clients relèvent de la commercialisation et portent un selling\Customer. */
	public function testCustomerInviteIsNotExposed(): void {

		$eInvite = $this->createInviteCustomer();

		$this->assertTrue($eInvite->notEmpty(), 'le cas pose une invitation de client');

		$read = $this->callApi('GET', 'invite/{id}', get: ['id' => $eInvite['id']]);

		$this->assertEquals(404, $read['status']);

		$list = $this->callApi('GET', 'inviteList', get: ['start' => 1, 'limit' => 500]);

		$this->assertEquals(FALSE, in_array($eInvite['id'], array_column($list['body']['list'], 'id')));

	}

	public function testUpdateIsNotExposed(): void {

		$create = $this->createInvite();

		$this->assertEquals(201, $create['status']);

		$response = $this->callApi('PUT', 'invite/{id}', body: [
			'email' => $this->getEmail()
		], get: ['id' => $create['body']['id']]);

		$this->assertEquals(405, $response['status']);
		$this->assertEquals('method_not_allowed', $response['body'][0]['code'] ?? NULL);

	}

	public function testNotFound(): void {

		$response = $this->callApi('GET', 'invite/{id}', get: ['id' => 999999999]);

		$this->assertEquals(404, $response['status']);
		$this->assertEquals('not_found', $response['body'][0]['code'] ?? NULL);

	}

}
?>
