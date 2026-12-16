<?php
namespace amap;

/**
 * L'adresse d'un adhérent sans adresse e-mail, écrite par le bureau dans la liste des adhérents,
 * l'adresse écrite sur la fiche (`customer:doUpdateEmail`),
 * et l'invitation en cours quand l'adresse change, sur cette route comme sur « Modifier ses
 * coordonnées » (`customer:doUpdate`).
 *
 * Ce qui s'y prouve :
 * 1. la route n'écrit que l'adresse : un prénom ou un statut posté avec elle reste tel quel, et la
 *    réponse compte de nouveau les adhérents sans adresse e-mail de la liste ;
 * 2. la ligne garde sa case, que la sortie de l'AMAP lui donne toujours, et seuls ses gestes changent ;
 * 3. changer l'adresse, par la liste comme par le panneau, efface l'invitation qui attend à une autre
 *    adresse (`selling\CustomerInviteLib::deleteByEmailChanged()`) ; celle qui attend à l'adresse
 *    écrite reste, et le reste des coordonnées s'enregistre sous la même adresse sans y toucher ;
 * 4. l'adresse d'un autre adhérent est refusée, `email.duplicate` pour un actif et `email.retired`
 *    pour un retiré ; dans une liste, une adresse vide aussi, `email.empty`, qui effacerait celle
 *    écrite depuis l'affichage de la page ;
 * 5. la route garde `canManage` et `acceptAmap` : un membre qui n'administre pas l'AMAP, le compte
 *    d'une autre structure, le client d'une structure qui n'est pas une AMAP et une fiche fusionnée
 *    sont refusés, et rien n'est écrit ;
 * 6. sur la fiche, la route n'écrit que l'adresse, vide comprise, qui l'efface avec l'invitation comme
 *    le panneau ; un envoi sans adresse est refusé. La page se recharge quand l'adresse parait ou
 *    disparait, ou qu'une invitation attendait, et seule la ligne change sinon.
 *
 * Les points 1, 2, 5 et 6 jouent la route entière, gardes comprises, comme `Customer.t.php`. La réponse
 * se lit sur les instructions de la vue, jamais sur son balisage : le rechargement, ou les gestes que
 * la case porte après l'écriture.
 *
 * Décor : l'AMAP semée par `AmapFixtureTest`, dont le compte `self::USER` est l'administrateur. Les
 * adhérents, l'invitation et les fonctionnalités de l'AMAP sont posés dans la transaction de chaque
 * méthode, en `example.org`.
 *
 * Lancement : dev/test package=amap file=CustomerUpdateEmail
 */
class CustomerUpdateEmailTest extends AmapFixtureTest {

	public function setUp(): void {

		$this->forgetSeed();

		parent::setUp();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	public function tearDown(): void {

		parent::tearDown();

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser(self::USER));

	}

	protected function getTransactionModel(): \ModuleModel {
		return \selling\Customer::model();
	}

	public function testWritesOnlyEmail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->setFeatures($eStructureAmap, []);

		$eCustomer = $this->createCustomer($eStructureAmap, 'Rosa', 'Sansadresse');

		$withoutBefore = CustomerLib::countWithout($eStructureAmap)['withoutEmail'];

		$data = new \stdClass();

		$action = $this->executePageAction('amap/customer:doUpdateEmail', [
			'id' => $eCustomer['id'],
			'email' => 'zztest.c.ecrite@example.org',
			'origin' => 'ailleurs',
			'firstName' => 'Détournée',
			'status' => \selling\Customer::INACTIVE
		], data: $data);

		$this->assertTrue($action instanceof \ViewAction, 'l\'adresse écrite dans la liste est enregistrée ('.$this->describe($action).')');

		$eCustomerAfter = $this->getCustomer($eCustomer['id']);

		$this->assertEquals(
			['zztest.c.ecrite@example.org', 'Rosa', \selling\Customer::ACTIVE],
			[$eCustomerAfter['email'], $eCustomerAfter['firstName'], $eCustomerAfter['status']],
			'seule l\'adresse est écrite, le prénom et le statut postés avec elle ne le sont pas'
		);

		$this->assertEquals(['list', $withoutBefore - 1], [$data->origin, $data->without['withoutEmail']], 'une origine inconnue est la liste, dont la réponse recompte les adhérents sans adresse e-mail');

	}

	/** Sans adhésion à enregistrer, la ligne a déjà sa case, la sortie : l'adresse lui ajoute l'invitation. */
	public function testKeepsCheckboxWithoutMembership(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->setFeatures($eStructureAmap, []);

		$eCustomer = $this->createCustomer($eStructureAmap, 'Rosa', 'Sanscase');

		$action = $this->executePageAction('amap/customer:doUpdateEmail', [
			'id' => $eCustomer['id'],
			'email' => 'zztest.c.premiere@example.org',
			'origin' => 'list'
		]);

		$this->assertTrue($action instanceof \ViewAction, 'l\'adresse est enregistrée ('.$this->describe($action).')');
		$this->assertEquals(['reload' => FALSE, 'batch' => 'accept-retire accept-invite accept-email'], $this->readResponse($action), 'la ligne garde sa case, la sortie, et gagne l\'invitation et l\'e-mail');

	}

	public function testKeepsCheckboxWithMembershipToCreate(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->setFeatures($eStructureAmap, ['membership']);

		$eCustomer = $this->createCustomer($eStructureAmap, 'Rosa', 'Sansadhesion');

		$data = new \stdClass();

		$action = $this->executePageAction('amap/customer:doUpdateEmail', [
			'id' => $eCustomer['id'],
			'email' => 'zztest.c.sansadhesion@example.org',
			'origin' => 'list'
		], data: $data);

		$this->assertTrue($action instanceof \ViewAction, 'l\'adresse écrite sur la ligne d\'un adhérent sans adhésion est enregistrée ('.$this->describe($action).')');
		$this->assertEquals('zztest.c.sansadhesion@example.org', $this->getCustomer($eCustomer['id'])['email'], 'en base');
		$this->assertEquals(CustomerLib::countWithout($eStructureAmap)['withoutMembership'], $data->without['withoutMembership'], 'la réponse ne recompte pas les adhérents sans adhésion de la liste');

		$this->assertEquals(
			['reload' => FALSE, 'batch' => 'accept-retire accept-invite accept-create accept-email'],
			$this->readResponse($action),
			'la ligne avait déjà sa case, la sortie et l\'adhésion à enregistrer : elle la garde, et la case porte aussi l\'invitation et l\'e-mail'
		);

	}

	public function testEmailChangeDeletesInvite(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		// L'invitation part de la fiche, à l'adresse que le bureau écrit dans le panneau d'invitation.
		$invite = function(\selling\Customer $eCustomer, string $email): \structure\Invite {

			$action = $this->executePageAction('selling/customerInvite:doCreate', ['customer' => $eCustomer['id'], 'email' => $email]);

			$this->assertTrue($action instanceof \ReloadAction, 'décor : l\'invitation part de la fiche ('.$this->describe($action).')');

			return \selling\CustomerInviteLib::getByCustomer($eCustomer);

		};

		$isPending = fn(\selling\Customer $eCustomer, \structure\Invite $eInvite): bool => (
			\structure\Invite::model()->exists($eInvite) and
			\selling\CustomerInviteLib::getByCustomer($eCustomer)->is($eInvite)
		);

		// Dans la liste, le champ ne s'ouvre que sur une fiche sans adresse : l'invitation est partie à
		// l'adresse que le bureau a écrite dans le panneau d'invitation.
		$eCustomerList = $this->createCustomer($eStructureAmap, 'Olga', 'Liste');

		$eInvite = $invite($eCustomerList, 'zztest.c.liste@example.org');

		if($this->assertDecorPresent($eInvite->notEmpty() and $eInvite['email'] === 'zztest.c.liste@example.org', 'une invitation en attente à zztest.c.liste@example.org') === FALSE) {
			return;
		}

		$action = $this->executePageAction('amap/customer:doUpdateEmail', ['id' => $eCustomerList['id'], 'origin' => 'list', 'email' => 'zztest.c.liste.autre@example.org']);

		$this->assertTrue($action instanceof \ViewAction, 'par la liste, l\'adresse s\'écrit pendant que l\'invitation attend ('.$this->describe($action).')');
		$this->assertEquals(
			['zztest.c.liste.autre@example.org', FALSE],
			[$this->getCustomer($eCustomerList['id'])['email'], $isPending($eCustomerList, $eInvite)],
			'par la liste, l\'adresse est écrite et l\'invitation partie à une autre adresse est effacée'
		);

		// L'adresse écrite est celle de l'invitation : elle reste.
		$eCustomerSame = $this->createCustomer($eStructureAmap, 'Olga', 'Même');

		$eInvite = $invite($eCustomerSame, 'zztest.c.meme@example.org');

		if($this->assertDecorPresent($eInvite->notEmpty() and $eInvite['email'] === 'zztest.c.meme@example.org', 'une invitation en attente à zztest.c.meme@example.org') === FALSE) {
			return;
		}

		$action = $this->executePageAction('amap/customer:doUpdateEmail', ['id' => $eCustomerSame['id'], 'origin' => 'list', 'email' => 'ZZtest.c.Meme@example.org']);

		$this->assertTrue($action instanceof \ViewAction, 'par la liste, l\'adresse de l\'invitation s\'écrit ('.$this->describe($action).')');
		$this->assertEquals(
			['ZZtest.c.Meme@example.org', TRUE],
			[$this->getCustomer($eCustomerSame['id'])['email'], $isPending($eCustomerSame, $eInvite)],
			'l\'invitation partie à l\'adresse écrite, quelle que soit sa casse, reste'
		);

		// Le panneau « Modifier ses coordonnées » reposte toujours l'adresse.
		$eCustomerPanel = $this->createCustomer($eStructureAmap, 'Olga', 'Panneau', email: 'zztest.c.panneau@example.org');

		$eInvite = $invite($eCustomerPanel, 'zztest.c.panneau@example.org');

		if($this->assertDecorPresent($eInvite->notEmpty() and $eInvite['email'] === 'zztest.c.panneau@example.org', 'une invitation en attente à zztest.c.panneau@example.org') === FALSE) {
			return;
		}

		$contact = [
			'id' => $eCustomerPanel['id'],
			'firstName' => 'Olga',
			'lastName' => 'Panneau',
			'phone' => ''
		];

		$action = $this->executePageAction('amap/customer:doUpdate', ['email' => 'zztest.c.panneau@example.org', 'lastName' => 'Renommée'] + $contact);

		$this->assertTrue($action instanceof \ReloadAction, 'sous la même adresse, le reste des coordonnées s\'enregistre ('.$this->describe($action).')');
		$this->assertEquals(
			['Olga RENOMMÉE', 'zztest.c.panneau@example.org', TRUE],
			[$this->getCustomer($eCustomerPanel['id'])['name'], $this->getCustomer($eCustomerPanel['id'])['email'], $isPending($eCustomerPanel, $eInvite)],
			'le nom est écrit, l\'adresse et l\'invitation restent'
		);

		$action = $this->executePageAction('amap/customer:doUpdate', ['email' => 'zztest.c.panneau.autre@example.org'] + $contact);

		$this->assertTrue($action instanceof \ReloadAction, 'par le panneau, l\'adresse s\'écrit pendant que l\'invitation attend ('.$this->describe($action).')');
		$this->assertEquals(
			['zztest.c.panneau.autre@example.org', FALSE],
			[$this->getCustomer($eCustomerPanel['id'])['email'], $isPending($eCustomerPanel, $eInvite)],
			'par le panneau, l\'adresse est écrite et l\'invitation partie à l\'ancienne adresse est effacée'
		);

	}

	public function testFicheEmail(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$this->setFeatures($eStructureAmap, ['membership']);

		$post = fn(\selling\Customer $eCustomer, array $input) => $this->executePageAction('amap/customer:doUpdateEmail', ['id' => $eCustomer['id'], 'origin' => 'customer'] + $input);

		$invite = function(\selling\Customer $eCustomer, string $email): \structure\Invite {

			$action = $this->executePageAction('selling/customerInvite:doCreate', ['customer' => $eCustomer['id'], 'email' => $email]);

			$this->assertTrue($action instanceof \ReloadAction, 'décor : l\'invitation part de la fiche ('.$this->describe($action).')');

			return \selling\CustomerInviteLib::getByCustomer($eCustomer);

		};

		// Une fiche sans adresse en gagne une : le bloc « Pas d'adresse e-mail » s'en va.
		$eCustomerAdded = $this->createCustomer($eStructureAmap, 'Rosa', 'Fiche');

		$action = $post($eCustomerAdded, ['email' => 'zztest.e.ajoutee@example.org']);

		$this->assertTrue($action instanceof \ViewAction, 'l\'adresse ajoutée sur la fiche est enregistrée ('.$this->describe($action).')');
		$this->assertEquals('zztest.e.ajoutee@example.org', $this->getCustomer($eCustomerAdded['id'])['email'], 'en base');
		$this->assertEquals(['reload' => TRUE, 'batch' => NULL], $this->readResponse($action), 'l\'adresse parait : la page se recharge');

		// Une adresse changée sans invitation : la ligne seule.
		$eCustomerChanged = $this->createCustomer($eStructureAmap, 'Rosa', 'Changée', email: 'zztest.e.avant@example.org');

		$action = $post($eCustomerChanged, [
			'email' => 'zztest.e.apres@example.org',
			'firstName' => 'Détournée',
			'status' => \selling\Customer::INACTIVE
		]);

		$eCustomerAfter = $this->getCustomer($eCustomerChanged['id']);

		$this->assertTrue($action instanceof \ViewAction, 'l\'adresse changée sur la fiche est enregistrée ('.$this->describe($action).')');
		$this->assertEquals(
			['zztest.e.apres@example.org', 'Rosa', \selling\Customer::ACTIVE],
			[$eCustomerAfter['email'], $eCustomerAfter['firstName'], $eCustomerAfter['status']],
			'seule l\'adresse est écrite, le prénom et le statut postés avec elle ne le sont pas'
		);
		$this->assertEquals(['reload' => FALSE, 'batch' => NULL], $this->readResponse($action), 'sans invitation, seule la ligne de l\'adresse change');

		// L'adresse de l'invitation, reposée telle quelle : l'invitation reste.
		$eCustomerSame = $this->createCustomer($eStructureAmap, 'Rosa', 'Invitée', email: 'zztest.e.invitee@example.org');

		$eInvite = $invite($eCustomerSame, 'zztest.e.invitee@example.org');

		if($this->assertDecorPresent($eInvite->notEmpty(), 'une invitation en attente à zztest.e.invitee@example.org') === FALSE) {
			return;
		}

		$action = $post($eCustomerSame, ['email' => 'zztest.e.invitee@example.org']);

		$this->assertTrue($action instanceof \ViewAction, 'l\'adresse reposée est enregistrée ('.$this->describe($action).')');
		$this->assertTrue(\selling\CustomerInviteLib::getByCustomer($eCustomerSame)->is($eInvite), 'l\'invitation partie à la même adresse reste');

		// L'adresse changée sous une invitation à l'ancienne : l'invitation s'efface, la roue et la ligne
		// « Compte » changent.
		$action = $post($eCustomerSame, ['email' => 'zztest.e.invitee.autre@example.org']);

		$this->assertTrue($action instanceof \ViewAction, 'l\'adresse changée pendant que l\'invitation attend est enregistrée ('.$this->describe($action).')');
		$this->assertEquals(
			['zztest.e.invitee.autre@example.org', FALSE],
			[$this->getCustomer($eCustomerSame['id'])['email'], \structure\Invite::model()->exists($eInvite)],
			'l\'adresse est écrite et l\'invitation partie à l\'ancienne adresse est effacée'
		);
		$this->assertEquals(['reload' => TRUE, 'batch' => NULL], $this->readResponse($action), 'une invitation attendait : la page se recharge');

		// L'adresse vidée l'efface, avec l'invitation, comme le panneau.
		$eInvite = $invite($eCustomerSame, 'zztest.e.invitee.autre@example.org');

		if($this->assertDecorPresent($eInvite->notEmpty(), 'une invitation en attente à zztest.e.invitee.autre@example.org') === FALSE) {
			return;
		}

		$action = $post($eCustomerSame, ['email' => '']);

		$this->assertTrue($action instanceof \ViewAction, 'l\'adresse vidée sur la fiche est enregistrée ('.$this->describe($action).')');
		$this->assertEquals(
			[NULL, FALSE],
			[$this->getCustomer($eCustomerSame['id'])['email'], \structure\Invite::model()->exists($eInvite)],
			'l\'adresse est effacée, et l\'invitation avec elle'
		);
		$this->assertEquals(['reload' => TRUE, 'batch' => NULL], $this->readResponse($action), 'l\'adresse disparait : la page se recharge');

		// Un envoi sans adresse n'est le geste de personne.
		$fw = new \FailWatch();

		$action = $post($eCustomerChanged, []);

		$this->assertTrue($fw->has('Customer::email.empty'), 'un envoi sans adresse est refusé ('.$this->describe($action).')');
		$this->assertEquals('zztest.e.apres@example.org', $this->getCustomer($eCustomerChanged['id'])['email'], 'et l\'adresse reste');

	}

	public function testDuplicateRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomer = $this->createCustomer($eStructureAmap, 'Rosa', 'Doublon');
		$this->createCustomer($eStructureAmap, 'Jean', 'Actif', email: 'zztest.c.actif@example.org');
		$eCustomerRetired = $this->createCustomer($eStructureAmap, 'Jeanne', 'Retirée', email: 'zztest.c.retiree@example.org');

		$eCustomerRetired['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomerRetired, ['status']);

		foreach([
			'zztest.c.actif@example.org' => 'Customer::email.duplicate',
			'zztest.c.retiree@example.org' => 'Customer::email.retired'
		] as $email => $fail) {

			$fw = new \FailWatch();

			$action = $this->executePageAction('amap/customer:doUpdateEmail', ['id' => $eCustomer['id'], 'origin' => 'list', 'email' => $email]);

			$this->assertTrue($fw->has($fail), 'l\'adresse d\'un autre adhérent est refusée sous '.$fail.' ('.$this->describe($action).')');
			$this->assertFalse($fw->has('Customer::email.empty'), 'sans être prise pour une adresse vide');
			$this->assertEquals(NULL, $this->getCustomer($eCustomer['id'])['email'], 'et n\'est pas écrite');

		}

	}

	public function testEmptyRefused(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomer = $this->createCustomer($eStructureAmap, 'Rosa', 'Videe');

		// L'adresse écrite par un autre geste après l'affichage de la page : `build()` n'a rien à vérifier
		// sur une adresse fictive que le décor choisit.
		$eCustomer['oldEmail'] = NULL;
		$eCustomer['email'] = 'zztest.c.depuis@example.org';
		\selling\CustomerLib::update($eCustomer, ['email']);

		foreach([
			'adresse vide' => ['id' => $eCustomer['id'], 'origin' => 'list', 'email' => ''],
			'adresse absente' => ['id' => $eCustomer['id'], 'origin' => 'list']
		] as $where => $input) {

			$fw = new \FailWatch();

			$action = $this->executePageAction('amap/customer:doUpdateEmail', $input);

			$this->assertTrue($fw->has('Customer::email.empty'), $where.' : refusée ('.$this->describe($action).')');
			$this->assertEquals('zztest.c.depuis@example.org', $this->getCustomer($eCustomer['id'])['email'], $where.' : l\'adresse écrite depuis reste');

		}

	}

	public function testRouteGuards(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructureAmap = $this->getStructure($this->amap);

		$eCustomer = $this->createCustomer($eStructureAmap, 'Rosa', 'Gardée');
		$eCustomerMerged = $this->createCustomer($eStructureAmap, 'Rosa', 'Fusionnée');
		$eCustomerFarm = $this->createCustomer($this->getStructure($this->structureFirst), 'Rosa', 'Ferme');

		$eCustomerMerged['mergedTo'] = $eCustomer;
		\selling\CustomerLib::update($eCustomerMerged, ['mergedTo']);

		$post = fn(\selling\Customer $e) => $this->executePageAction('amap/customer:doUpdateEmail', ['id' => $e['id'], 'origin' => 'list', 'email' => 'zztest.c.garde.'.$e['id'].'@example.org']);

		$this->assertTrue($this->isRefusedOn($post($eCustomerMerged), \NotExpectedAction::class, 'acceptUpdate'), 'une fiche fusionnée est refusée');

		$this->joinAmap($this->userEmployee, 'producer');
		$this->connect($this->userEmployee);

		// La fiche ne s'ouvre qu'au bureau et à l'adhérent lui-même : pour les autres, elle est introuvable.
		$this->assertTrue($this->isRefusedOn($post($eCustomer), \NotExistsAction::class), 'un membre qui n\'administre pas l\'AMAP est refusé');

		$this->connect($this->userProducer);

		$this->assertTrue($this->isRefusedOn($post($eCustomer), \NotExistsAction::class), 'le compte d\'une autre structure est refusé');
		$this->assertTrue($this->isRefusedOn($post($eCustomerFarm), \NotExistsAction::class), 'le client d\'une structure qui n\'est pas une AMAP est refusé, même à son administrateur');

		// La fiche de la ferme est une ligne de la ferme, qui la relit
		$this->assertEquals(
			[NULL, NULL, NULL],
			[$this->getCustomer($eCustomer['id'])['email'], $this->getCustomer($eCustomerMerged['id'])['email'], $this->inStructure($eCustomerFarm['structure'], fn() => $this->getCustomer($eCustomerFarm['id']))['email']],
			'rien n\'est écrit'
		);

	}

	/**
	 * Ce que la réponse fait de la ligne, lu sur les instructions de la vue : le rechargement de la page,
	 * et les gestes que porte la case quand la réponse les réécrit (`NULL` sinon).
	 *
	 * @return array{reload: bool, batch: ?string}
	 */
	private function readResponse(\ViewAction $action): array {

		$view = $this->getView('amap/customer', 'doUpdateEmail');

		$template = new \AjaxTemplate();
		$template->setData(new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action));

		new \ReflectionProperty(\View::class, 'callback')->getValue($view)->call($view, $template->getData(), $template);

		$batch = NULL;

		foreach($template->formatInstructions() as $instruction) {
			foreach($instruction[2] ?? [] as [$name, $arguments]) {
				if($name === 'setAttribute' and $arguments[0] === 'data-batch') {
					$batch = $arguments[1];
				}
			}
		}

		return [
			'reload' => isset($template->getOutput()['__redirect']),
			'batch' => $batch
		];

	}

	private function setFeatures(\structure\Structure $eStructure, array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

		$this->forgetSeed();

	}

	private function createCustomer(\structure\Structure $eStructure, string $firstName, string $lastName, ?string $email = NULL): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User()
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => $firstName,
			'lastName' => $lastName,
			'email' => $email ?? '',
			'deliveryCountry' => $eStructure['legalCountry']['id'],
			'invoiceCountry' => $eStructure['legalCountry']['id']
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('client '.$firstName.' '.$lastName.' refusé : '.json_encode($fw->get())));

		// La fiche est une ligne de sa structure, qui l'écrit et la relit
		return $this->inStructure($eStructure, function() use($eCustomer) {

			\selling\CustomerLib::create($eCustomer);

			return $this->getCustomer($eCustomer['id']);

		});

	}

	private function getCustomer(int $id): \selling\Customer {

		return \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereId($id)
			->get();

	}

	private function joinAmap(int $user, string $role): void {

		$eStructureAmap = $this->getStructure($this->amap);

		\structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($user),
			'structure' => $eStructureAmap,
			'role' => \structure\RoleLib::getOne($eStructureAmap, $role),
			'status' => \structure\Member::IN
		]));

	}

	/** Les adhésions du connecté sont mémoïsées par processus : elles se relisent à chaque changement. */
	private function connect(int $user): void {

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($this->getUser($user));

	}

	private function isRefusedOn(?\Action $action, string $class, ?string $test = NULL): bool {

		if($action instanceof $class === FALSE) {
			return FALSE;
		}

		return ($test === NULL or str_contains((string)new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action), 'can not validate '.$test.')'));

	}

	private function describe(?\Action $action): string {

		if($action instanceof \NotAction) {
			preg_match('/can not validate [a-zA-Z]+/', (string)new \ReflectionProperty(\NotAction::class, 'wrong')->getValue($action), $match);
			return get_class($action).($match ? ' ('.$match[0].')' : '');
		}

		return ($action === NULL) ? 'aucune action' : get_class($action);

	}

}
?>
